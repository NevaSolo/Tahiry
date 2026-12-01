<?php

namespace App\Services;

use App\Models\Outil;
use App\Models\Utilisateur;

/**
 * Calcule, pour un utilisateur, l'état de chaque outil du catalogue.
 * Utilisé par le lanceur (page d'accueil) et par l'API /api/me/apps.
 *
 * États :
 * - actif        : outil inclus dans l'abonnement en vigueur ET accès attribué à l'utilisateur ;
 * - sans_acces   : outil souscrit par l'organisation, mais pas attribué à cet utilisateur ;
 * - non_souscrit : outil absent de l'abonnement (affiché grisé, avec sa fiche commerciale).
 *
 * Un outil « actif » n'est ouvrable que si son statut catalogue le permet (actif ou bêta).
 */
class OutilsUtilisateur
{
    public const STATUTS_OUVRABLES = ['actif', 'beta'];

    /** @return array<int, array<string, mixed>> */
    public function lister(Utilisateur $utilisateur): array
    {
        $utilisateur->loadMissing('organisation.abonnementEnVigueur.offre.outils', 'outils');

        $outilsSouscrits = $utilisateur->organisation->abonnementEnVigueur?->offre->outils->pluck('id')->all() ?? [];
        $acces = $utilisateur->outils->keyBy('id');

        return Outil::visibles()->get()->map(function (Outil $outil) use ($outilsSouscrits, $acces) {
            $souscrit = in_array($outil->id, $outilsSouscrits, true);
            $role = $acces->get($outil->id)?->pivot->role;

            $etat = match (true) {
                ! $souscrit => 'non_souscrit',
                $role === null => 'sans_acces',
                default => 'actif',
            };

            return [
                'code' => $outil->code,
                'sigle' => $outil->sigle,
                'nom' => $outil->nom,
                'description' => $outil->description,
                'presentation' => $outil->presentation,
                'prixIndicatif' => $outil->prix_indicatif,
                'couleur' => $outil->couleur,
                'statutCatalogue' => $outil->statut,
                'etat' => $etat,
                'role' => $etat === 'actif' ? $role : null,
                'ouvrable' => $etat === 'actif' && in_array($outil->statut, self::STATUTS_OUVRABLES, true),
                // Ouverture via le portail (journal d'audit), puis redirection vers l'outil
                'urlOuverture' => route('outils.ouvrir', $outil->code),
                'url' => $outil->url,
            ];
        })->values()->all();
    }

    /**
     * Format du sélecteur d'applications (<tahiry-selecteur>) et de GET /api/me/apps.
     * Outil ouvrable : ouverture via le portail (journal d'audit), qui redirige vers l'outil.
     * Sinon : fiche de l'outil dans le portail.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pourSelecteur(Utilisateur $utilisateur): array
    {
        return collect($this->lister($utilisateur))->map(fn (array $o) => [
            'code' => $o['code'],
            'sigle' => $o['sigle'],
            'nom' => $o['nom'],
            'couleur' => $o['couleur'],
            'etat' => $o['etat'],
            'ouvrable' => $o['ouvrable'],
            'role' => $o['role'],
            'url' => $o['ouvrable'] ? $o['urlOuverture'] : route('accueil', ['outil' => $o['code']]),
        ])->values()->all();
    }

    /** Vérifie si l'utilisateur peut ouvrir un outil donné. */
    public function peutOuvrir(Utilisateur $utilisateur, Outil $outil): bool
    {
        $ligne = collect($this->lister($utilisateur))->firstWhere('code', $outil->code);

        return (bool) ($ligne['ouvrable'] ?? false);
    }
}
