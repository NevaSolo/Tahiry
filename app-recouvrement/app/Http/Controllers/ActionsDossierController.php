<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Dossier;
use App\Models\Paiement;
use App\Models\Relance;
use App\Services\Contexte;
use App\Services\ServiceDossiers;
use App\Services\ServicePieces;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Relances, paiements, régularisation et affectation d'un dossier. */
class ActionsDossierController extends Controller
{
    public function __construct(private readonly ServiceDossiers $service, private readonly ServicePieces $pieces) {}

    public function relance(Request $requete, Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($dossier, $contexte);
        $this->lireMontants($requete, ['montant_promis']);

        $donnees = $requete->validate([
            'type' => ['required', Rule::in(array_keys(Relance::TYPES))],
            'resultat' => ['required', Rule::in(array_keys(Relance::RESULTATS))],
            'commentaire' => ['nullable', 'string', 'max:2000'],
            'montant_promis' => ['exclude_unless:resultat,promesse', 'required', 'integer', 'min:1'],
            'date_promise' => ['exclude_unless:resultat,promesse', 'required', 'date', 'after_or_equal:today'],
            'photo' => ['nullable', ...PieceController::regleFichier()],
        ], PieceController::messagesFichier('photo') + [
            'montant_promis.required' => 'Indiquez le montant promis.',
            'date_promise.required' => 'Indiquez la date promise.',
            'date_promise.after_or_equal' => 'La date promise ne peut pas être passée.',
            'montant_promis.integer' => 'Montant illisible : saisissez un nombre en Ariary.',
        ], ['type' => 'type de relance', 'resultat' => 'résultat']);

        DB::transaction(function () use ($requete, $dossier, $donnees, $contexte) {
            $relance = $this->service->enregistrerRelance($dossier, $donnees + ['commentaire' => null], $contexte);
            // Photo jointe (preuve de visite, document remis…) : visible aussi dans les pièces jointes
            if ($requete->hasFile('photo')) {
                $this->pieces->ajouter($requete->file('photo'), $dossier, $donnees['type'] === 'visite' ? 'visite' : 'autre', $contexte, relanceId: $relance->id);
            }
        });

        return back()->with('succes', 'Relance enregistrée.');
    }

    public function paiement(Request $requete, Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($dossier, $contexte);
        // Prêt avec échéancier : paiement possible tant qu'il n'est pas soldé (y compris par avance), jusqu'au reste à payer
        $plafond = $dossier->avec_echeancier ? \App\Services\ServiceEcheancier::resteAPayer($dossier) : (int) $dossier->montant_impaye;
        abort_unless($dossier->avec_echeancier ? $dossier->statut !== Dossier::REGULARISE : $dossier->estEnCours(), 422,
            $dossier->avec_echeancier ? 'Ce prêt est entièrement remboursé.' : 'Ce dossier est régularisé.');
        $this->lireMontants($requete, ['montant']);

        $donnees = $requete->validate([
            'montant' => ['required', 'integer', 'min:1', 'max:'.$plafond],
            'date_paiement' => ['required', 'date', 'before_or_equal:today'],
            'moyen' => ['required', Rule::in(array_keys(Paiement::MOYENS))],
            'reference' => ['nullable', 'string', 'max:60'],
            'recu' => ['nullable', ...PieceController::regleFichier()],
        ], PieceController::messagesFichier('recu') + [
            'montant.max' => $dossier->avec_echeancier
                ? 'Le montant dépasse le reste à payer sur le prêt ('.Format::ariary($plafond).').'
                : 'Le montant dépasse l\'impayé du dossier ('.Format::ariary($dossier->montant_impaye).').',
            'montant.integer' => 'Montant illisible : saisissez un nombre en Ariary.',
            'date_paiement.before_or_equal' => 'La date de paiement ne peut pas être dans le futur.',
        ], ['date_paiement' => 'date du paiement', 'moyen' => 'moyen de paiement']);

        DB::transaction(function () use ($requete, $dossier, $donnees, $contexte) {
            $paiement = $this->service->enregistrerPaiement($dossier, $donnees + ['reference' => null], $contexte);
            if ($requete->hasFile('recu')) {
                $this->pieces->ajouter($requete->file('recu'), $dossier, 'recu', $contexte, paiementId: $paiement->id);
            }
        });

        return back()->with('succes', 'Paiement de '.Format::ariary($donnees['montant']).' enregistré.');
    }

    public function annulerPaiement(Request $requete, Paiement $paiement, Contexte $contexte): RedirectResponse
    {
        $dossier = Dossier::findOrFail($paiement->dossier_id);
        $this->autoriser($dossier, $contexte);
        // Un agent n'annule que ses propres saisies ; superviseur et administrateur toutes
        abort_if($contexte->estAgent() && $paiement->auteur_identifiant !== $contexte->identifiant, 403, 'Seul l\'auteur du paiement ou un superviseur peut l\'annuler.');

        $donnees = $requete->validate(['motif' => ['required', 'string', 'min:5', 'max:255']], [
            'motif.required' => 'Indiquez le motif de l\'annulation.',
            'motif.min' => 'Précisez le motif de l\'annulation.',
        ]);
        $this->service->annulerPaiement($paiement, $donnees['motif'], $contexte);

        return back()->with('succes', 'Paiement annulé.');
    }

    public function regulariser(Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($dossier, $contexte);
        abort_unless($dossier->estEnCours(), 422, 'Ce dossier est déjà régularisé.');
        abort_if($dossier->avec_echeancier, 422, 'Un prêt avec échéancier se solde par ses paiements : son statut est calculé.');
        abort_if($contexte->estAgent() && $dossier->origine === Dossier::ORIGINE_IMPORT, 403,
            'Un dossier importé est régularisé par le prochain import, ou par un superviseur.');

        $this->service->regulariser($dossier, $contexte);

        return back()->with('succes', 'Dossier marqué comme régularisé.');
    }

    public function affecter(Request $requete, Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $contexte->verifierPortee($dossier);
        abort_unless($contexte->peutAffecter(), 403, 'Seuls les superviseurs et les administrateurs affectent les dossiers.');

        $donnees = $requete->validate(['agent' => ['nullable', 'string', 'max:64']]);
        $agent = null;
        if ($donnees['agent'] ?? null) {
            $agent = Agent::affectables($contexte)->where('identifiant', $donnees['agent'])->first();
            if (! $agent) {
                return back()->withErrors(['agent' => 'Cet agent n\'est pas dans votre périmètre.']);
            }
        }
        $this->service->affecter($dossier, $agent, $contexte);

        return back()->with('succes', $agent ? "Dossier affecté à {$agent->nom}." : 'Le dossier n\'est plus affecté.');
    }

    /** Affectation par lot depuis la liste des impayés (cases à cocher). */
    public function affecterLot(Request $requete, Contexte $contexte): RedirectResponse
    {
        abort_unless($contexte->peutAffecter(), 403, 'Seuls les superviseurs et les administrateurs affectent les dossiers.');
        $donnees = $requete->validate([
            'dossiers' => ['required', 'array', 'max:200'],
            'dossiers.*' => ['integer'],
            'agent' => ['nullable', 'string', 'max:64'],
        ], ['dossiers.required' => 'Cochez au moins un dossier.']);

        $agent = null;
        if ($donnees['agent'] ?? null) {
            $agent = Agent::affectables($contexte)->where('identifiant', $donnees['agent'])->first();
            if (! $agent) {
                return back()->withErrors(['agent' => "Cet agent n'est pas dans votre périmètre."]);
            }
        }

        // Seuls les dossiers de la portée sont pris en compte
        $dossiers = $contexte->dossiers()->whereIn('dossiers.id', $donnees['dossiers'])->get();
        $changes = 0;
        foreach ($dossiers as $dossier) {
            if ($dossier->agent_identifiant !== $agent?->identifiant) {
                $this->service->affecter($dossier, $agent, $contexte);
                $changes++;
            }
        }

        $cible = $agent ? 'affecté(s) à '.$agent->nom : 'désaffecté(s)';

        return back()->with('succes', $changes.' dossier(s) '.$cible.'.');
    }

    private function autoriser(Dossier $dossier, Contexte $contexte): void
    {
        $contexte->verifierPortee($dossier);
        abort_unless($contexte->peutAgir(), 403, 'Votre accès est en lecture seule.');
    }
}
