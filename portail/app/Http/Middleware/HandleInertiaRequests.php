<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'application' => [
                'nom' => config('app.name'),
                'langue' => app()->getLocale(),
                'langues' => config('tahiry.langues'),
            ],
            // Utilisateur connecté, disponible dans toutes les pages (usePage().props.auth.utilisateur)
            // Dictionnaire de la langue courante pour t() côté React (lang/<code>.json) ; vide en français, la langue source
            'traductions' => fn () => app()->getLocale() === config('app.fallback_locale')
                ? (object) []
                : (object) app('translator')->getLoader()->load(app()->getLocale(), '*', '*'),
            'auth' => [
                'utilisateur' => function () use ($request) {
                    $u = $request->user()?->loadMissing('organisation', 'agence');

                    return $u ? [
                        'id' => $u->id,
                        'prenom' => $u->prenom,
                        'nom' => $u->nom,
                        'nomComplet' => $u->nom_complet,
                        'initiales' => $u->initiales,
                        'email' => $u->email,
                        'rolePortail' => $u->role_portail,
                        'estAdminOrganisation' => $u->estAdminOrganisation(),
                        'estSuperAdmin' => $u->estSuperAdmin(),
                        'organisation' => [
                            'code' => $u->organisation->code,
                            'nom' => $u->organisation->nom,
                            'logo' => $u->organisation->chemin_logo ? route('organisation.logo', ['v' => $u->organisation->modifie_le?->timestamp]) : null,
                        ],
                        'agence' => $u->agence?->nom,
                    ] : null;
                },
            ],
            // Outils pour le sélecteur d'applications commun (<tahiry-selecteur>) de l'en-tête
            'selecteur' => fn () => $request->user() ? [
                'organisation' => $request->user()->organisation->nom,
                'outils' => app(\App\Services\OutilsUtilisateur::class)->pourSelecteur($request->user()),
            ] : null,
            // Cloche : nombre de notifications non lues (F-40)
            'notificationsNonLues' => fn () => $request->user()
                ? \App\Models\NotificationUtilisateur::where('utilisateur_id', $request->user()->id)->whereNull('lue_le')->count()
                : 0,
            // Équipe Tahiry : demandes nouvelles (pastille du menu du back-office)
            'backOffice' => fn () => $request->user()?->estSuperAdmin() ? [
                'demandesNouvelles' => \App\Models\DemandeDemo::where('statut', 'nouvelle')->count()
                    + \App\Models\DemandeAbonnement::where('statut', 'nouvelle')->count(),
                'supportEnAttente' => \App\Models\TicketSupport::where('statut', 'ouvert')->count(),
            ] : null,
            // Messages flash affichés par l'interface (succès, erreur…)
            'flash' => [
                'succes' => fn () => $request->session()->get('succes'),
                'erreur' => fn () => $request->session()->get('erreur'),
            ],
        ];
    }
}
