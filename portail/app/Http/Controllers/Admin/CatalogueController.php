<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\LivrerWebhook;
use App\Models\Abonnement;
use App\Models\EnvoiWebhook;
use App\Models\JournalAudit;
use App\Models\Offre;
use App\Models\Outil;
use App\Services\KeycloakAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Catalogue (F-65) : outils et offres.
 *
 * - Le code d'un outil ou d'une offre ne change plus après création (groupes Keycloak, jetons, factures).
 * - Chaque rôle d'outil correspond au groupe Keycloak /outils/<code>/<rôle> : créé avec le rôle.
 * - Un rôle encore attribué à des utilisateurs ne peut pas être retiré.
 * - Le secret de webhook est généré par le portail et affiché une seule fois.
 */
class CatalogueController extends Controller
{
    public const STATUTS_OUTIL = ['actif', 'beta', 'bientot', 'maintenance', 'inactif'];

    public function index(): Response
    {
        $depuis = now()->subDays(30);
        $statsWebhooks = EnvoiWebhook::where('cree_le', '>=', $depuis)->where('evenement', '!=', 'ping')
            ->selectRaw('outil_id, statut, count(*) as nombre')->groupBy('outil_id', 'statut')->get()->groupBy('outil_id');
        $enVigueur = Abonnement::enVigueur()->selectRaw('offre_id, count(*) as nombre')->groupBy('offre_id')->pluck('nombre', 'offre_id');

        return Inertia::render('Admin/Catalogue/Index', [
            'outils' => Outil::withCount('utilisateurs')->with('offres:id,nom')->orderBy('ordre')->orderBy('nom')->get()
                ->map(fn (Outil $o) => [
                    'id' => $o->id, 'code' => $o->code, 'sigle' => $o->sigle, 'nom' => $o->nom, 'description' => $o->description,
                    'presentation' => $o->presentation, 'prixIndicatif' => $o->prix_indicatif, 'url' => $o->url, 'couleur' => $o->couleur,
                    'roles' => $o->roles_json ?? [], 'clientOidcId' => $o->client_oidc_id, 'urlSante' => $o->url_sante,
                    'urlWebhook' => $o->url_webhook, 'secretConfigure' => filled($o->secret_webhook), 'ordre' => $o->ordre, 'statut' => $o->statut,
                    'offres' => $o->offres->pluck('nom')->all(), 'utilisateurs' => $o->utilisateurs_count,
                    'webhooks' => [
                        'livres' => (int) $statsWebhooks->get($o->id)?->firstWhere('statut', 'livre')?->nombre,
                        'enEchec' => (int) $statsWebhooks->get($o->id)?->firstWhere('statut', 'abandonne')?->nombre,
                    ],
                ]),
            'offres' => Offre::with('outils:id')->orderByDesc('est_active')->orderBy('prix_mensuel')->get()
                ->map(fn (Offre $o) => [
                    'id' => $o->id, 'code' => $o->code, 'nom' => $o->nom, 'prixMensuel' => $o->prix_mensuel, 'cycle' => $o->cycle_facturation,
                    'maxUtilisateurs' => $o->max_utilisateurs, 'active' => $o->est_active, 'outils' => $o->outils->pluck('id')->all(),
                    'abonnementsEnVigueur' => (int) ($enVigueur[$o->id] ?? 0),
                ]),
            'statutsOutil' => self::STATUTS_OUTIL,
            'secretGenere' => session('secretWebhook'), // affiché une seule fois
        ]);
    }

    // --- Outils ---

    public function storeOutil(Request $requete, KeycloakAdmin $keycloak): RedirectResponse
    {
        $donnees = $this->validerOutil($requete, null);
        $this->creerGroupesRoles($keycloak, $donnees['code'], $donnees['roles']);

        $outil = Outil::create($this->colonnesOutil($donnees) + ['code' => $donnees['code']]);
        JournalAudit::consigner('outil_cree', $requete->user(), $outil, apres: ['code' => $outil->code, 'nom' => $outil->nom]);

        return back()->with('succes', "Outil « {$outil->nom} » ajouté au catalogue, avec ses groupes de rôles dans Keycloak. "
            .'Reste à déclarer son client de connexion dans Keycloak et, si besoin, à générer son secret de webhook.');
    }

    public function updateOutil(Request $requete, Outil $outil, KeycloakAdmin $keycloak): RedirectResponse
    {
        $donnees = $this->validerOutil($requete, $outil);
        $anciens = $outil->roles_json ?? [];

        // Un rôle retiré ne doit plus être porté par personne
        $retires = array_values(array_diff($anciens, $donnees['roles']));
        if ($retires) {
            $utilises = DB::table('acces_outils')->where('outil_id', $outil->id)->whereIn('role', $retires)
                ->selectRaw('role, count(*) as nombre')->groupBy('role')->pluck('nombre', 'role');

            if ($utilises->isNotEmpty()) {
                throw ValidationException::withMessages(['roles' => 'Rôle(s) encore attribué(s) : '
                    .$utilises->map(fn ($n, $r) => "{$r} ({$n} utilisateur(s))")->join(', ').'. Changez d’abord le rôle de ces utilisateurs.']);
            }
        }

        $this->creerGroupesRoles($keycloak, $outil->code, array_diff($donnees['roles'], $anciens));

        $colonnes = $this->colonnesOutil($donnees);
        $avant = $outil->only(array_keys($colonnes));
        $outil->update($colonnes);
        $apres = $outil->only(array_keys($colonnes));
        $modifies = array_keys(array_filter($apres, fn ($v, $k) => $v !== $avant[$k], ARRAY_FILTER_USE_BOTH));

        if ($modifies) {
            JournalAudit::consigner('outil_modifie', $requete->user(), $outil, array_intersect_key($avant, array_flip($modifies)), array_intersect_key($apres, array_flip($modifies)));
        }

        return back()->with('succes', "Outil « {$outil->nom} » mis à jour.");
    }

    /** Génère un nouveau secret de signature : à recopier côté outil (TAHIRY_WEBHOOK_SECRET). */
    public function secretOutil(Request $requete, Outil $outil): RedirectResponse
    {
        $secret = Str::random(48);
        $outil->update(['secret_webhook' => $secret]);
        JournalAudit::consigner('secret_webhook_renouvele', $requete->user(), $outil, apres: ['outil' => $outil->code]);

        return back()
            ->with('secretWebhook', ['outil' => $outil->nom, 'valeur' => $secret])
            ->with('succes', "Nouveau secret de webhook pour « {$outil->nom} » : copiez-le maintenant, il ne sera plus affiché. L’ancien ne fonctionne plus.");
    }

    /** Envoi immédiat d'un webhook « ping » signé, pour vérifier l'adresse et le secret. */
    public function testerOutil(Request $requete, Outil $outil): RedirectResponse
    {
        if (! $outil->url_webhook || ! filled($outil->secret_webhook)) {
            return back()->with('erreur', "Renseignez l’adresse du webhook et générez un secret avant de tester « {$outil->nom} ».");
        }

        $envoi = EnvoiWebhook::create([
            'identifiant' => (string) Str::uuid(),
            'outil_id' => $outil->id,
            'evenement' => 'ping',
            'donnees_json' => ['message' => 'Test depuis le back-office Tahiry', 'outil' => $outil->code],
        ]);

        try {
            (new LivrerWebhook($envoi->id))->handle();
        } catch (Throwable) {
            $envoi->update(['statut' => 'abandonne']);
        }

        $envoi->refresh();
        JournalAudit::consigner('webhook_teste', $requete->user(), $outil, apres: ['outil' => $outil->code, 'resultat' => $envoi->statut, 'code_http' => $envoi->dernier_code_http]);

        return $envoi->statut === 'livre'
            ? back()->with('succes', "Webhook reçu par « {$outil->nom} » (HTTP {$envoi->dernier_code_http}) : adresse et secret corrects.")
            : back()->with('erreur', "Échec du test vers « {$outil->nom} » : "
                .($envoi->dernier_code_http
                    ? "HTTP {$envoi->dernier_code_http}".($envoi->derniere_erreur ? ' · '.Str::limit($envoi->derniere_erreur, 160) : '')
                    : 'outil injoignable (adresse incorrecte, outil arrêté ou délai dépassé)').'. Détail dans l’écran Webhooks.');
    }

    // --- Offres ---

    public function storeOffre(Request $requete): RedirectResponse
    {
        $donnees = $this->validerOffre($requete, null);

        $offre = DB::transaction(function () use ($donnees) {
            $offre = Offre::create($this->colonnesOffre($donnees) + ['code' => $donnees['code']]);
            $offre->outils()->sync($donnees['outils']);

            return $offre;
        });
        JournalAudit::consigner('offre_creee', $requete->user(), $offre, apres: ['code' => $offre->code, 'nom' => $offre->nom, 'prix_mensuel' => $offre->prix_mensuel]);

        return back()->with('succes', "Offre « {$offre->nom} » créée.");
    }

    public function updateOffre(Request $requete, Offre $offre): RedirectResponse
    {
        $donnees = $this->validerOffre($requete, $offre);
        $avant = $offre->only(['nom', 'prix_mensuel', 'cycle_facturation', 'max_utilisateurs', 'est_active']) + ['outils' => $offre->outils()->pluck('outils.id')->sort()->values()->all()];

        DB::transaction(function () use ($offre, $donnees) {
            $offre->update($this->colonnesOffre($donnees));
            $offre->outils()->sync($donnees['outils']);
        });

        $apres = $offre->only(['nom', 'prix_mensuel', 'cycle_facturation', 'max_utilisateurs', 'est_active']) + ['outils' => collect($donnees['outils'])->map(fn ($id) => (int) $id)->sort()->values()->all()];
        JournalAudit::consigner('offre_modifiee', $requete->user(), $offre, $avant, $apres);

        $message = "Offre « {$offre->nom} » mise à jour.";
        if ($avant['prix_mensuel'] !== $offre->prix_mensuel) {
            $message .= ' Nouveau prix appliqué aux prochaines factures des abonnements en cours (les factures émises ne changent pas).';
        }

        return back()->with('succes', $message);
    }

    // --- Validation ---

    private function validerOutil(Request $requete, ?Outil $outil): array
    {
        $regles = [
            'sigle' => ['required', 'string', 'regex:/^[A-Z0-9]{1,4}$/'],
            'nom' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:255'],
            'presentation' => ['nullable', 'string', 'max:5000'],
            'prix_indicatif' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'url' => ['required', 'url:http,https', 'max:255'],
            'couleur' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'roles' => ['required', 'array', 'min:1', 'max:12'],
            'roles.*' => ['required', 'string', 'distinct', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'client_oidc_id' => ['nullable', 'string', 'max:80'],
            'url_sante' => ['nullable', 'url:http,https', 'max:255'],
            'url_webhook' => ['nullable', 'url:http,https', 'max:255'],
            'ordre' => ['required', 'integer', 'min:0', 'max:999'],
            'statut' => ['required', Rule::in(self::STATUTS_OUTIL)],
        ];

        if (! $outil) {
            $regles['code'] = ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('outils', 'code')];
        }

        return $requete->validate($regles, [
            'code.regex' => 'Code : minuscules, chiffres et tirets (ex. gestion-stock).',
            'code.unique' => 'Ce code est déjà utilisé.',
            'sigle.regex' => 'Sigle : 1 à 4 majuscules ou chiffres (ex. RC).',
            'couleur.regex' => 'Couleur au format #RRGGBB.',
            'roles.required' => 'Au moins un rôle (ex. administrateur, agent).',
            'roles.*.regex' => 'Rôle : minuscules, chiffres et _ (ex. gestionnaire_paie).',
            'roles.*.distinct' => 'Rôle en double.',
            'url' => 'Adresse invalide (http ou https).',
        ]);
    }

    private function colonnesOutil(array $d): array
    {
        return [
            'sigle' => $d['sigle'], 'nom' => $d['nom'], 'description' => $d['description'], 'presentation' => $d['presentation'] ?? null,
            'prix_indicatif' => $d['prix_indicatif'] ?? null, 'url' => $d['url'], 'couleur' => strtolower($d['couleur']),
            'roles_json' => array_values($d['roles']), 'client_oidc_id' => $d['client_oidc_id'] ?? null, 'url_sante' => $d['url_sante'] ?? null,
            'url_webhook' => $d['url_webhook'] ?? null, 'ordre' => (int) $d['ordre'], 'statut' => $d['statut'],
        ];
    }

    private function creerGroupesRoles(KeycloakAdmin $keycloak, string $code, array $roles): void
    {
        try {
            foreach ($roles as $role) {
                $keycloak->assurerGroupe("/outils/{$code}/{$role}");
            }
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['roles' => 'Le service de connexion ne répond pas : groupes de rôles non créés, rien n’a été enregistré. Réessayez.']);
        }
    }

    private function validerOffre(Request $requete, ?Offre $offre): array
    {
        $regles = [
            'nom' => ['required', 'string', 'max:80'],
            'prix_mensuel' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'cycle_facturation' => ['required', Rule::in(['mensuel', 'annuel'])],
            'max_utilisateurs' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'est_active' => ['boolean'],
            'outils' => ['required', 'array', 'min:1'],
            'outils.*' => ['integer', Rule::exists('outils', 'id')],
        ];

        if (! $offre) {
            $regles['code'] = ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('offres', 'code')];
        }

        return $requete->validate($regles, [
            'code.regex' => 'Code : minuscules, chiffres et tirets (ex. pack-ecole).',
            'code.unique' => 'Ce code est déjà utilisé.',
            'outils.required' => 'Une offre inclut au moins un outil.',
        ]);
    }

    private function colonnesOffre(array $d): array
    {
        return [
            'nom' => $d['nom'], 'prix_mensuel' => (int) $d['prix_mensuel'], 'cycle_facturation' => $d['cycle_facturation'],
            'max_utilisateurs' => $d['max_utilisateurs'] ?? null, 'est_active' => (bool) ($d['est_active'] ?? true),
        ];
    }
}
