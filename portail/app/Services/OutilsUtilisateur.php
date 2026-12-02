<?php

namespace App\Services;

use App\Models\EtatOutil;
use App\Models\Outil;
use App\Models\PreferenceOutil;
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
 * Un outil « actif » n'est ouvrable que si son statut catalogue le permet (actif ou bêta)
 * et qu'aucune maintenance planifiée n'est en cours (F-14).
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
        $etats = EtatOutil::all()->keyBy('outil_id');
        $maintenances = app(SanteOutils::class)->maintenancesParOutil();
        $preferences = PreferenceOutil::where('utilisateur_id', $utilisateur->id)->get()->keyBy('outil_id');

        $liste = Outil::visibles()->get()->values()->map(function (Outil $outil, int $rang) use ($outilsSouscrits, $acces, $etats, $maintenances, $preferences) {
            $souscrit = in_array($outil->id, $outilsSouscrits, true);
            $role = $acces->get($outil->id)?->pivot->role;

            $etat = match (true) {
                ! $souscrit => 'non_souscrit',
                $role === null => 'sans_acces',
                default => 'actif',
            };

            $maintenance = $maintenances->get($outil->id);
            $sante = SanteOutils::etatAffiche($outil, $etats->get($outil->id), $maintenance);
            $preference = $preferences->get($outil->id);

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
                'ouvrable' => $etat === 'actif' && in_array($outil->statut, self::STATUTS_OUVRABLES, true) && ! $maintenance?->estEnCours(),
                // État technique (F-14) : en_ligne, hors_ligne, maintenance ou inconnu (pas de contrôle de santé)
                'sante' => $sante,
                // Maintenance planifiée en cours, ou à venir dans les 72 heures
                'maintenance' => $maintenance && $maintenance->debut_le->lte(now()->addHours(72)) ? $maintenance->resume() : null,
                // Ouverture via le portail (journal d'audit), puis redirection vers l'outil
                'urlOuverture' => route('outils.ouvrir', $outil->code),
                'url' => $outil->url,
                // Favori (seulement pour un outil utilisable) et rang d'affichage (F-13)
                'epingle' => $etat === 'actif' && (bool) $preference?->epingle,
                '_rang' => [$preference?->position ?? 10000 + $rang],
            ];
        });

        // Favoris d'abord, puis l'ordre choisi par l'utilisateur, à défaut celui du catalogue
        return $liste->sortBy([fn ($a, $b) => $b['epingle'] <=> $a['epingle'], fn ($a, $b) => $a['_rang'] <=> $b['_rang']])
            ->map(fn ($o) => \Illuminate\Support\Arr::except($o, '_rang'))
            ->values()->all();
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
            'epingle' => $o['epingle'],
            'sante' => $o['sante'],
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
