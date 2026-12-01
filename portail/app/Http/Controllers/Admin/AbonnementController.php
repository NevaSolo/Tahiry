<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Abonnements\GererAbonnements;
use App\Actions\Demandes\SuiviDemandes;
use App\Models\DemandeAbonnement;
use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\Offre;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Abonnements depuis la fiche d'une organisation (F-61). */
class AbonnementController extends Controller
{
    public const DUREES_MOIS = [1, 3, 6, 12, 24, 36];

    public function store(Request $requete, Organisation $organisation, GererAbonnements $abonnements, SuiviDemandes $suivi): RedirectResponse
    {
        $donnees = $requete->validate([
            'offre_id' => ['required', Rule::exists('offres', 'id')->where('est_active', true)],
            'debut_le' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->subYear()->toDateString()],
            'duree_mois' => ['required', 'integer', Rule::in(self::DUREES_MOIS)],
            'max_utilisateurs' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'jours_grace' => ['required', 'integer', 'min:0', 'max:60'],
            'remplacer' => ['boolean'],
            'facturer' => ['boolean'],
            // Abonnement enregistré pour répondre à une demande du client : elle sera close
            'demande_id' => ['nullable', Rule::exists('demandes_abonnement', 'id')->where('organisation_id', $organisation->id)],
        ], [
            'offre_id.required' => 'Choisissez une offre.',
            'offre_id.exists' => 'Cette offre n’est pas proposée.',
            'debut_le.after_or_equal' => 'La date de début ne peut pas remonter à plus d’un an.',
        ]);

        $resultat = $abonnements->attribuer($organisation, $donnees, $requete->user());
        $a = $resultat['abonnement'];

        if ($donnees['demande_id'] ?? null) {
            $suivi->cloturerParAbonnement(DemandeAbonnement::findOrFail($donnees['demande_id']), $a, $requete->user());
        }

        $message = "Abonnement {$a->offre->nom} enregistré du {$a->debut_le->format('d/m/Y')} au {$a->fin_le->format('d/m/Y')}.";
        if ($resultat['remplace']) {
            $message .= " L'abonnement {$resultat['remplace']->offre->nom} s'arrête le {$resultat['remplace']->fin_le->format('d/m/Y')}.";
        }
        if ($resultat['facture']) {
            $message .= " Facture {$resultat['facture']->numero} émise.";
        }
        if ($donnees['demande_id'] ?? null) {
            $message .= ' La demande du client est close et il en est prévenu.';
        }

        $retour = back()->with('succes', $message);

        if ($resultat['facturesARevoir']) {
            $retour->with('erreur', 'À revoir : '.implode(', ', $resultat['facturesARevoir'])
                .' couvre(nt) encore des jours de l’ancien abonnement. Annulez-la(les), puis relancez la facturation du mois (écran Factures).');
        }

        return $retour;
    }

    public function suspendre(Request $requete, Abonnement $abonnement, GererAbonnements $abonnements): RedirectResponse
    {
        $motif = $requete->validate(['motif' => ['required', 'string', 'min:3', 'max:255']], ['motif.required' => 'Indiquez le motif de la suspension.'])['motif'];
        $abonnements->suspendre($abonnement, $motif, $requete->user());

        return back()->with('succes', "Abonnement {$abonnement->offre->nom} suspendu : les outils sont fermés pour {$abonnement->organisation->nom}.");
    }

    public function reactiver(Request $requete, Abonnement $abonnement, GererAbonnements $abonnements): RedirectResponse
    {
        $abonnements->reactiver($abonnement, $requete->user());

        return back()->with('succes', "Abonnement {$abonnement->offre->nom} réactivé.");
    }

    public function annuler(Request $requete, Abonnement $abonnement, GererAbonnements $abonnements): RedirectResponse
    {
        $abonnements->annuler($abonnement, $requete->user());

        return back()->with('succes', "Abonnement {$abonnement->offre->nom} annulé.");
    }

    /** Offres proposées dans le formulaire. */
    public static function offres(): array
    {
        return Offre::where('est_active', true)->with('outils:id,nom')->orderByDesc('prix_mensuel')->get()
            ->map(fn (Offre $o) => [
                'id' => $o->id, 'nom' => $o->nom, 'prixMensuel' => $o->prix_mensuel, 'cycle' => $o->cycle_facturation,
                'maxUtilisateurs' => $o->max_utilisateurs, 'outils' => $o->outils->pluck('nom')->all(),
            ])->all();
    }
}
