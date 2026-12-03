<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Services\Contexte;
use App\Services\ServiceLettres;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Impression des lettres de relance (lot 3) : depuis la fiche d'un dossier, ou par lot depuis la liste des impayés. */
class LettreController extends Controller
{
    public const LOT_MAX = 200;

    public function __construct(private readonly ServiceLettres $lettres) {}

    public function imprimer(Request $requete, Dossier $dossier, Contexte $contexte): Response|RedirectResponse
    {
        $contexte->verifierPortee($dossier);
        $modele = $this->modele($requete, $contexte);

        if (! $dossier->estEnCours()) {
            return back()->with('erreur', 'Ce dossier est régularisé : aucune lettre de relance à envoyer.');
        }

        return $this->lettres->imprimer(collect([$dossier]), $modele, $contexte, $requete->session()->get('keycloak.access_token'));
    }

    public function lot(Request $requete, Contexte $contexte): Response|RedirectResponse
    {
        $modele = $this->modele($requete, $contexte);
        $ids = $requete->validate([
            'dossiers' => ['required', 'array', 'max:'.self::LOT_MAX],
            'dossiers.*' => ['integer'],
        ], [
            'dossiers.required' => 'Cochez au moins un dossier.',
            'dossiers.max' => 'Au plus '.self::LOT_MAX.' lettres à la fois.',
        ])['dossiers'];

        // Seuls les dossiers en cours de la portée de la personne : un identifiant hors portée est ignoré
        $dossiers = $contexte->dossiers()->whereIn('dossiers.id', $ids)->where('dossiers.statut', Dossier::EN_COURS)
            ->orderBy('dossiers.agence')->orderBy('dossiers.numero_pret')->get();

        if ($dossiers->isEmpty()) {
            return back()->with('erreur', 'Aucun dossier en cours parmi ceux cochés.');
        }

        return $this->lettres->imprimer($dossiers, $modele, $contexte, $requete->session()->get('keycloak.access_token'));
    }

    /** Modèle demandé, s'il est permis à cette personne (mise en demeure : superviseurs et administrateurs). */
    private function modele(Request $requete, Contexte $contexte): string
    {
        abort_unless($contexte->peutAgir(), 403, 'Votre accès est en lecture seule.');
        $modele = $requete->validate(['modele' => ['required', Rule::in(array_keys(ServiceLettres::MODELES))]])['modele'];
        abort_unless(array_key_exists($modele, ServiceLettres::modelesPermis($contexte)), 403, 'La mise en demeure est réservée aux superviseurs et aux administrateurs.');

        return $modele;
    }
}
