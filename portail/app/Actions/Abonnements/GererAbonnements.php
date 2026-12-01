<?php

namespace App\Actions\Abonnements;

use App\Models\Abonnement;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Offre;
use App\Models\Organisation;
use App\Models\Utilisateur;
use App\Services\Facturation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Abonnements gérés par l'éditeur (F-61) : attribution, renouvellement, changement d'offre, suspension, annulation.
 *
 * Règle centrale : deux abonnements actifs d'une même organisation ne se chevauchent jamais.
 * Un changement d'offre en cours de période raccourcit l'abonnement en cours (fin la veille du nouveau).
 */
class GererAbonnements
{
    public function __construct(private readonly Facturation $facturation) {}

    /**
     * @param  array{offre_id: int, debut_le: string, duree_mois: int, max_utilisateurs?: ?int, jours_grace: int, remplacer?: bool, facturer?: bool}  $donnees
     * @return array{abonnement: Abonnement, remplace: ?Abonnement, facture: ?Facture, facturesARevoir: array<string>}
     */
    public function attribuer(Organisation $organisation, array $donnees, Utilisateur $acteur): array
    {
        $offre = Offre::findOrFail($donnees['offre_id']);
        $debut = Carbon::parse($donnees['debut_le'])->startOfDay();
        $fin = $debut->copy()->addMonthsNoOverflow((int) $donnees['duree_mois'])->subDay();

        return DB::transaction(function () use ($organisation, $donnees, $acteur, $offre, $debut, $fin) {
            $remplace = null;
            $chevauchements = $this->chevauchements($organisation, $debut, $fin);

            if ($chevauchements->isNotEmpty()) {
                $courant = $chevauchements->first();
                $remplacable = ! empty($donnees['remplacer']) && $chevauchements->count() === 1 && $courant->debut_le->lt($debut);

                if (! $remplacable) {
                    throw ValidationException::withMessages([
                        'debut_le' => "Cette période chevauche l'abonnement {$courant->offre->nom} du {$courant->debut_le->format('d/m/Y')} au {$courant->fin_le->format('d/m/Y')}."
                            .($courant->debut_le->lt($debut) ? ' Cochez « Remplacer l’abonnement en cours » pour changer d’offre à cette date.' : ''),
                    ]);
                }

                $avant = ['fin_le' => $courant->fin_le->toDateString()];
                $courant->update(['fin_le' => $debut->copy()->subDay()]);
                JournalAudit::consigner('abonnement_raccourci', $acteur, $courant, $avant, ['fin_le' => $courant->fin_le->toDateString(), 'offre' => $courant->offre->nom]);
                $remplace = $courant;
            }

            $abonnement = Abonnement::create([
                'organisation_id' => $organisation->id,
                'offre_id' => $offre->id,
                'debut_le' => $debut,
                'fin_le' => $fin,
                'jours_grace' => (int) $donnees['jours_grace'],
                'max_utilisateurs' => $donnees['max_utilisateurs'] ?? null,
                'statut' => 'actif',
            ]);
            JournalAudit::consigner('abonnement_attribue', $acteur, $abonnement, apres: [
                'offre' => $offre->nom, 'debut_le' => $debut->toDateString(), 'fin_le' => $fin->toDateString(),
            ]);

            // Première facture tout de suite si la période a commencé (sinon : génération automatique le 1er du mois)
            $facture = ! empty($donnees['facturer']) && $debut->lte(Carbon::today())
                ? $this->facturation->facturerMois($abonnement, $debut->copy())
                : null;

            return [
                'abonnement' => $abonnement,
                'remplace' => $remplace,
                'facture' => $facture,
                'facturesARevoir' => $remplace ? $this->facturesDepassant($remplace) : [],
            ];
        });
    }

    /** Suspension (impayé, litige) : les outils se ferment aussitôt, l'abonnement n'est plus « en vigueur ». */
    public function suspendre(Abonnement $abonnement, string $motif, Utilisateur $acteur): void
    {
        if ($abonnement->statut !== 'actif') {
            throw ValidationException::withMessages(['abonnement' => 'Seul un abonnement actif peut être suspendu.']);
        }

        $abonnement->update(['statut' => 'suspendu']);
        JournalAudit::consigner('abonnement_suspendu', $acteur, $abonnement, apres: ['offre' => $abonnement->offre->nom, 'motif' => $motif]);
    }

    public function reactiver(Abonnement $abonnement, Utilisateur $acteur): void
    {
        if ($abonnement->statut !== 'suspendu') {
            throw ValidationException::withMessages(['abonnement' => 'Seul un abonnement suspendu peut être réactivé.']);
        }

        $autre = $this->chevauchements($abonnement->organisation, $abonnement->debut_le, $abonnement->fin_le)->first();

        if ($autre) {
            throw ValidationException::withMessages(['abonnement' => "Impossible : l'abonnement {$autre->offre->nom} couvre déjà une partie de cette période."]);
        }

        $abonnement->update(['statut' => 'actif']);
        JournalAudit::consigner('abonnement_reactive', $acteur, $abonnement, apres: ['offre' => $abonnement->offre->nom]);
    }

    /** Annulation d'un abonnement saisi par erreur : seulement s'il n'a encore aucune facture valable. */
    public function annuler(Abonnement $abonnement, Utilisateur $acteur): void
    {
        $factures = Facture::where('abonnement_id', $abonnement->id)->where('statut', '!=', 'annulee')->pluck('numero');

        if ($factures->isNotEmpty()) {
            throw ValidationException::withMessages(['abonnement' => 'Annulez d’abord les factures de cet abonnement : '.$factures->join(', ').'.']);
        }

        $abonnement->update(['statut' => 'annule']);
        JournalAudit::consigner('abonnement_annule', $acteur, $abonnement, apres: ['offre' => $abonnement->offre->nom]);
    }

    /** Date de début proposée pour un renouvellement : le lendemain du dernier abonnement actif. */
    public static function prochainDebut(Organisation $organisation): string
    {
        $derniere = $organisation->abonnements()->where('statut', 'actif')->max('fin_le');

        return $derniere ? Carbon::parse($derniere)->addDay()->toDateString() : Carbon::today()->toDateString();
    }

    private function chevauchements(Organisation $organisation, Carbon $debut, Carbon $fin)
    {
        return $organisation->abonnements()->with('offre')
            ->where('statut', 'actif')
            ->whereDate('debut_le', '<=', $fin->toDateString())
            ->whereDate('fin_le', '>=', $debut->toDateString())
            ->orderBy('debut_le')
            ->get();
    }

    /** Factures de l'abonnement raccourci qui couvrent des jours après sa nouvelle fin (à annuler puis réémettre). */
    private function facturesDepassant(Abonnement $abonnement): array
    {
        return Facture::where('abonnement_id', $abonnement->id)
            ->where('statut', '!=', 'annulee')
            ->whereDate('periode_fin', '>', $abonnement->fin_le->toDateString())
            ->pluck('numero')
            ->all();
    }
}
