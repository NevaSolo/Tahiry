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
    private const LIBELLES = [
        'renouvellement' => 'de renouvellement',
        'ajout_outil' => "d'ajout d'outil",
        'changement_offre' => "de changement d'offre",
        'utilisateurs_supplementaires' => "d'ajout d'utilisateurs",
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
            'type.in' => 'Type de demande inconnu.',
            'outil.required_if' => "Choisissez l'outil à ajouter.",
            'offre.required_if' => "Choisissez l'offre souhaitée.",
            'nombre_utilisateurs.required_if' => "Indiquez le nombre d'utilisateurs supplémentaires.",
            'nombre_utilisateurs.min' => 'Au moins 1 utilisateur.',
            'nombre_utilisateurs.max' => 'Au-delà de 500 utilisateurs, contactez directement Tahiry.',
        ]);

        $acteur = $requete->user();
        $organisation = $acteur->organisation;
        $outil = $donnees['type'] === 'ajout_outil' ? Outil::where('code', $donnees['outil'])->first() : null;
        $offre = $donnees['type'] === 'changement_offre' ? Offre::where('code', $donnees['offre'])->first() : null;

        if ($outil && OutilsSouscrits::pour($organisation)->contains('id', $outil->id)) {
            throw ValidationException::withMessages(['outil' => "L'outil {$outil->nom} est déjà inclus dans votre abonnement."]);
        }

        if ($offre && $organisation->abonnementEnVigueur?->offre_id === $offre->id) {
            throw ValidationException::withMessages(['offre' => "L'offre {$offre->nom} est déjà votre offre actuelle."]);
        }

        $dejaEnCours = DemandeAbonnement::where('organisation_id', $organisation->id)
            ->ouvertes()
            ->where('type', $donnees['type'])
            ->when($outil, fn ($q) => $q->where('outil_id', $outil->id))
            ->when($offre, fn ($q) => $q->where('offre_id', $offre->id))
            ->exists();

        if ($dejaEnCours) {
            return back()->with('succes', 'Une demande '.self::LIBELLES[$donnees['type']].' est déjà en cours de traitement. Un conseiller vous recontacte.');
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

        return back()->with('succes', 'Votre demande '.self::LIBELLES[$donnees['type']].' est envoyée. Un conseiller Tahiry vous recontacte sous 24 h ouvrées.');
    }
}
