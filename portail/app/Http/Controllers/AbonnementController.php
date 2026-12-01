<?php

namespace App\Http\Controllers;

use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\Facture;
use App\Models\Offre;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Écran Abonnements (maquette 5, exigences F-30 et F-34). */
class AbonnementController extends Controller
{
    public function index(Request $requete): Response
    {
        Gate::authorize('viewAny', Abonnement::class);

        /** @var Utilisateur $acteur */
        $acteur = $requete->user();
        $organisation = $acteur->organisation;
        $enVigueur = $organisation->abonnementEnVigueur?->loadMissing('offre.outils');
        $tauxTva = config('tahiry.taux_tva');
        $outilsSouscrits = OutilsSouscrits::pour($organisation);

        $occupes = Utilisateur::where('organisation_id', $organisation->id)->whereIn('statut', ['actif', 'invite'])->count();

        return Inertia::render('Abonnements/Index', [
            'abonnement' => $enVigueur ? [
                'id' => $enVigueur->id,
                'offre' => $enVigueur->offre->nom,
                'cycle' => $enVigueur->offre->cycle_facturation,
                'prixHt' => $enVigueur->offre->prix_mensuel,
                'prixTtc' => (int) round($enVigueur->offre->prix_mensuel * (1 + $tauxTva / 100)),
                'debutLe' => $enVigueur->debut_le->toDateString(),
                'finLe' => $enVigueur->fin_le->toDateString(),
                'finAcces' => $enVigueur->finAcces()->toDateString(),
                'joursGrace' => $enVigueur->jours_grace,
                'joursRestants' => $enVigueur->joursRestants(),
                'enDelaiDeGrace' => $enVigueur->estEnDelaiDeGrace(),
                'progression' => $enVigueur->progression(),
                'utilisateursOccupes' => $occupes,
                'utilisateursMax' => $enVigueur->limiteUtilisateurs(),
                'outils' => $outilsSouscrits->map(fn (Outil $o) => [
                    'code' => $o->code, 'sigle' => $o->sigle, 'nom' => $o->nom, 'couleur' => $o->couleur, 'description' => $o->description,
                ])->values(),
            ] : null,

            'historique' => $organisation->abonnements()->with('offre:id,nom')->orderByDesc('debut_le')->get()
                ->map(fn (Abonnement $a) => [
                    'id' => $a->id,
                    'offre' => $a->offre->nom,
                    'debutLe' => $a->debut_le->toDateString(),
                    'finLe' => $a->fin_le->toDateString(),
                    'etat' => $a->etat(),
                ]),

            'demandes' => DemandeAbonnement::where('organisation_id', $organisation->id)
                ->with(['outil:id,nom', 'offre:id,nom', 'utilisateur:id,prenom,nom'])
                ->latest('cree_le')->latest('id')->limit(10)->get()
                ->map(fn (DemandeAbonnement $d) => [
                    'id' => $d->id,
                    'type' => $d->type,
                    'outil' => $d->outil?->nom,
                    'offre' => $d->offre?->nom,
                    'nombreUtilisateurs' => $d->nombre_utilisateurs,
                    'statut' => $d->statut,
                    'reponse' => $d->reponse, // la note interne de l'équipe n'est jamais transmise
                    'auteur' => $d->utilisateur?->nom_complet,
                    'creeLe' => $d->cree_le?->toIso8601String(),
                ]),

            // Choix proposés dans le formulaire de demande
            'outilsNonSouscrits' => Outil::visibles()->whereNotIn('id', $outilsSouscrits->pluck('id'))->get(['code', 'nom', 'sigle', 'couleur', 'prix_indicatif'])
                ->map(fn (Outil $o) => ['code' => $o->code, 'nom' => $o->nom, 'sigle' => $o->sigle, 'couleur' => $o->couleur, 'prixIndicatif' => $o->prix_indicatif]),
            'offres' => Offre::where('est_active', true)->with('outils:id,nom')->orderBy('prix_mensuel')->get()
                ->map(fn (Offre $o) => [
                    'code' => $o->code, 'nom' => $o->nom, 'prixHt' => $o->prix_mensuel, 'utilisateursMax' => $o->max_utilisateurs,
                    'outils' => $o->outils->pluck('nom'), 'actuelle' => $enVigueur?->offre_id === $o->id,
                ]),

            // 5 dernières factures (la liste complète est sur l'écran Facturation)
            'factures' => Facture::where('organisation_id', $organisation->id)
                ->orderByDesc('emise_le')->orderByDesc('numero')->limit(5)->get()
                ->map(fn (Facture $f) => FactureController::resume($f)),

            'paiement' => [
                'virement' => config('tahiry.paiement.virement'),
                'mvola' => config('tahiry.paiement.mvola'),
                'orangeMoney' => config('tahiry.paiement.orange_money'),
                'fictif' => config('tahiry.editeur.fictif'),
            ],
            'tauxTva' => $tauxTva,
        ]);
    }
}
