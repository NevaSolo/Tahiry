<?php

namespace App\Http\Controllers;

use App\Actions\Demandes\SuiviDemandes;
use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\JournalAudit;
use App\Models\Offre;
use App\Models\Outil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Demande d'évolution d'abonnement (F-34) : renouvellement, ajout d'outil, changement d'offre, utilisateurs. */
class DemandeAbonnementController extends Controller
{
    /** Complément de « Votre demande … » (préposition comprise, pour une phrase correcte). */
    /** Messages par type de demande : [déjà en cours, envoyée] (phrases entières, pour la traduction). */
    private const MESSAGES = [
        'renouvellement' => [
            'Une demande de renouvellement est déjà en cours de traitement. Un conseiller vous recontacte.',
            'Votre demande de renouvellement est envoyée. Un conseiller Tahiry vous recontacte sous 24 h ouvrées.',
        ],
        'ajout_outil' => [
            "Une demande d'ajout d'outil est déjà en cours de traitement. Un conseiller vous recontacte.",
            "Votre demande d'ajout d'outil est envoyée. Un conseiller Tahiry vous recontacte sous 24 h ouvrées.",
        ],
        'changement_offre' => [
            "Une demande de changement d'offre est déjà en cours de traitement. Un conseiller vous recontacte.",
            "Votre demande de changement d'offre est envoyée. Un conseiller Tahiry vous recontacte sous 24 h ouvrées.",
        ],
        'utilisateurs_supplementaires' => [
            "Une demande d'ajout d'utilisateurs est déjà en cours de traitement. Un conseiller vous recontacte.",
            "Votre demande d'ajout d'utilisateurs est envoyée. Un conseiller Tahiry vous recontacte sous 24 h ouvrées.",
        ],
    ];

    public function store(Request $requete): RedirectResponse
    {
        Gate::authorize('create', Abonnement::class);

        $donnees = $requete->validate([
            'type' => ['required', Rule::in(DemandeAbonnement::TYPES)],
            'outil' => ['required_if:type,ajout_outil', 'nullable', 'string', Rule::exists('outils', 'code')],
            'offre' => ['required_if:type,changement_offre', 'nullable', 'string', Rule::exists('offres', 'code')->where('est_active', true)],
            'nombre_utilisateurs' => ['required_if:type,utilisateurs_supplementaires', 'nullable', 'integer', 'min:1', 'max:500'],
            'message' => ['nullable', 'string', 'max:1000'],
        ], [
            'type.in' => __('Type de demande inconnu.'),
            'outil.required_if' => __("Choisissez l'outil à ajouter."),
            'offre.required_if' => __("Choisissez l'offre souhaitée."),
            'nombre_utilisateurs.required_if' => __("Indiquez le nombre d'utilisateurs supplémentaires."),
            'nombre_utilisateurs.min' => __('Au moins 1 utilisateur.'),
            'nombre_utilisateurs.max' => __('Au-delà de 500 utilisateurs, contactez directement Tahiry.'),
        ]);

        $acteur = $requete->user();
        $organisation = $acteur->organisation;
        $outil = $donnees['type'] === 'ajout_outil' ? Outil::where('code', $donnees['outil'])->first() : null;
        $offre = $donnees['type'] === 'changement_offre' ? Offre::where('code', $donnees['offre'])->first() : null;

        if ($outil && OutilsSouscrits::pour($organisation)->contains('id', $outil->id)) {
            throw ValidationException::withMessages(['outil' => __("L'outil :outil est déjà inclus dans votre abonnement.", ['outil' => $outil->nom])]);
        }

        if ($offre && $organisation->abonnementEnVigueur?->offre_id === $offre->id) {
            throw ValidationException::withMessages(['offre' => __("L'offre :offre est déjà votre offre actuelle.", ['offre' => $offre->nom])]);
        }

        $dejaEnCours = DemandeAbonnement::where('organisation_id', $organisation->id)
            ->ouvertes()
            ->where('type', $donnees['type'])
            ->when($outil, fn ($q) => $q->where('outil_id', $outil->id))
            ->when($offre, fn ($q) => $q->where('offre_id', $offre->id))
            ->exists();

        if ($dejaEnCours) {
            return back()->with('succes', __(self::MESSAGES[$donnees['type']][0]));
        }

        $demande = DemandeAbonnement::create([
            'organisation_id' => $organisation->id,
            'utilisateur_id' => $acteur->id,
            'type' => $donnees['type'],
            'outil_id' => $outil?->id,
            'offre_id' => $offre?->id,
            'nombre_utilisateurs' => $donnees['type'] === 'utilisateurs_supplementaires' ? $donnees['nombre_utilisateurs'] : null,
            'message' => $donnees['message'] ?? null,
        ]);

        JournalAudit::consigner('demande_abonnement', $acteur, $demande, apres: ['type' => $demande->type]);
        SuiviDemandes::signaler($demande);

        return back()->with('succes', __(self::MESSAGES[$donnees['type']][1]));
    }
}
