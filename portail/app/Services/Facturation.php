<?php

namespace App\Services;

use App\Models\Abonnement;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Émission et suivi des factures d'abonnement (F-32).
 *
 * - Offre mensuelle : une facture par mois, datée du 1er, au prorata des jours couverts par l'abonnement.
 * - Offre annuelle : une facture par an, le mois anniversaire du début de l'abonnement (12 × prix mensuel).
 * - Idempotent : relancer la génération d'un mois ne crée pas de doublon.
 */
class Facturation
{
    /** Délai de paiement : échéance = émission + 15 jours. */
    public const DELAI_PAIEMENT_JOURS = 15;

    /** Facture d'un abonnement pour le mois donné, créée si besoin. Null si le mois n'est pas facturable. */
    public function facturerMois(Abonnement $abonnement, Carbon $mois): ?Facture
    {
        $abonnement->loadMissing('offre.outils', 'organisation');
        $debutMois = $mois->copy()->startOfMonth()->startOfDay();

        if ($abonnement->statut !== 'actif') {
            return null;
        }

        [$debut, $fin, $montantHt, $libellePeriode] = $abonnement->offre->cycle_facturation === 'annuel'
            ? $this->periodeAnnuelle($abonnement, $debutMois)
            : $this->periodeMensuelle($abonnement, $debutMois);

        if ($debut === null) {
            return null;
        }

        $existante = Facture::where('abonnement_id', $abonnement->id)
            ->whereDate('periode_debut', $debut)
            ->where('statut', '!=', 'annulee')
            ->first();

        if ($existante) {
            return $existante;
        }

        $tauxTva = (float) config('tahiry.taux_tva');
        $montantTva = (int) round($montantHt * $tauxTva / 100);

        $facture = DB::transaction(fn () => Facture::create([
            'numero' => $this->prochainNumero((int) $debutMois->year),
            'organisation_id' => $abonnement->organisation_id,
            'abonnement_id' => $abonnement->id,
            'periode_debut' => $debut,
            'periode_fin' => $fin,
            'lignes_json' => [[
                'libelle' => "Abonnement {$abonnement->offre->nom} : {$libellePeriode}",
                'detail' => 'Outils inclus : '.$abonnement->offre->outils->sortBy('ordre')->pluck('nom')->join(', '),
                'quantite' => 1,
                'prix_unitaire_ht' => $montantHt,
                'montant_ht' => $montantHt,
            ]],
            'montant_ht' => $montantHt,
            'taux_tva' => $tauxTva,
            'montant_tva' => $montantTva,
            'montant_ttc' => $montantHt + $montantTva,
            'editeur_json' => config('tahiry.editeur'),
            'client_json' => [
                'nom' => $abonnement->organisation->nom,
                'nif' => $abonnement->organisation->nif,
                'stat' => $abonnement->organisation->stat,
                'adresse' => $abonnement->organisation->adresse,
                'email' => $abonnement->organisation->email,
            ],
            'emise_le' => $debutMois->toDateString(),
            'echeance_le' => $debutMois->copy()->addDays(self::DELAI_PAIEMENT_JOURS)->toDateString(),
        ]));

        $this->prevenir($facture);

        return $facture;
    }

    /** Cloche des administrateurs et de la facturation de l'organisation (F-40). */
    private function prevenir(Facture $facture): void
    {
        $destinataires = Utilisateur::where('organisation_id', $facture->organisation_id)->where('statut', 'actif')
            ->whereIn('role_portail', [Utilisateur::ROLE_ADMIN_ORGANISATION, Utilisateur::ROLE_FACTURATION])->get();

        if ($destinataires->isNotEmpty()) {
            \Illuminate\Support\Facades\Notification::send($destinataires, new \App\Notifications\FactureEmise($facture));
        }
    }

    /** Factures du mois pour tous les abonnements actifs. */
    public function facturerTous(Carbon $mois): array
    {
        $resultat = ['creees' => [], 'existantes' => 0];

        Abonnement::with('offre.outils', 'organisation')->where('statut', 'actif')->get()
            ->each(function (Abonnement $a) use ($mois, &$resultat) {
                $facture = $this->facturerMois($a, $mois);

                if ($facture?->wasRecentlyCreated) {
                    $resultat['creees'][] = $facture;
                } elseif ($facture) {
                    $resultat['existantes']++;
                }
            });

        return $resultat;
    }

    /** Enregistre le paiement d'une facture (saisi par l'éditeur à réception du virement ou du mobile money). */
    public function marquerPayee(Facture $facture, string $moyen, ?string $reference = null, ?Carbon $date = null, ?Utilisateur $acteur = null): void
    {
        if ($facture->statut === 'annulee') {
            throw ValidationException::withMessages(['facture' => "La facture {$facture->numero} est annulée."]);
        }

        if (! in_array($moyen, Facture::MOYENS_PAIEMENT, true)) {
            throw ValidationException::withMessages(['moyen' => 'Moyen de paiement inconnu : '.$moyen]);
        }

        $facture->update([
            'statut' => 'payee',
            'payee_le' => ($date ?? Carbon::today())->toDateString(),
            'moyen_paiement' => $moyen,
            'reference_paiement' => $reference,
        ]);

        JournalAudit::consigner('facture_payee', $acteur, $facture, apres: ['numero' => $facture->numero, 'moyen' => $moyen, 'reference' => $reference]);
    }

    /** Annule une facture (erreur de facturation). Le numéro reste attribué : la numérotation ne doit pas avoir de trou. */
    public function annuler(Facture $facture, string $motif, ?Utilisateur $acteur = null): void
    {
        if ($facture->statut === 'payee') {
            throw ValidationException::withMessages(['facture' => "La facture {$facture->numero} est payée : un avoir sera nécessaire (non disponible)."]);
        }

        $facture->update(['statut' => 'annulee', 'motif_annulation' => $motif]);

        JournalAudit::consigner('facture_annulee', $acteur, $facture, apres: ['numero' => $facture->numero, 'motif' => $motif]);
    }

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: int, 3: string} */
    private function periodeMensuelle(Abonnement $a, Carbon $debutMois): array
    {
        $finMois = $debutMois->copy()->endOfMonth()->startOfDay();
        $debut = $a->debut_le->max($debutMois);
        $fin = $a->fin_le->min($finMois);

        if ($debut->gt($fin)) {
            return [null, null, 0, ''];
        }

        $jours = (int) $debut->diffInDays($fin) + 1;
        $joursMois = $debutMois->daysInMonth;
        $montant = (int) round($a->offre->prix_mensuel * $jours / $joursMois);

        $libelle = $jours === $joursMois
            ? 'mois de '.$debutMois->locale('fr')->translatedFormat('F Y')
            : "du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')} ({$jours} jours sur {$joursMois})";

        return [$debut, $fin, $montant, $libelle];
    }

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: int, 3: string} */
    private function periodeAnnuelle(Abonnement $a, Carbon $debutMois): array
    {
        if ($debutMois->month !== $a->debut_le->month || $debutMois->lt($a->debut_le->copy()->startOfMonth()) || $debutMois->gt($a->fin_le)) {
            return [null, null, 0, ''];
        }

        $debut = $a->debut_le->max($debutMois);
        $fin = $a->fin_le->min($debutMois->copy()->addYear()->subDay());

        return [$debut, $fin, $a->offre->prix_mensuel * 12, "du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')} (annuel)"];
    }

    /** Numéro suivant de l'année, sous verrou : continu et sans doublon même en cas de générations simultanées. */
    private function prochainNumero(int $annee): string
    {
        DB::table('compteurs_factures')->insertOrIgnore(['annee' => $annee, 'dernier_numero' => 0]);

        $dernier = DB::table('compteurs_factures')->where('annee', $annee)->lockForUpdate()->value('dernier_numero');
        $numero = $dernier + 1;
        DB::table('compteurs_factures')->where('annee', $annee)->update(['dernier_numero' => $numero]);

        return sprintf('FAC-%d-%04d', $annee, $numero);
    }
}
