<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Abonnements\GererAbonnements;
use App\Actions\Utilisateurs\GererInvitations;
use App\Actions\Utilisateurs\ModifierUtilisateur;
use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Http\Controllers\Controller;
use App\Http\Requests\InviterUtilisateurRequest;
use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\KeycloakAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Organisations clientes (F-60) : liste, création, fiche, modification, suspension, invitation du premier administrateur. */
class OrganisationController extends Controller
{
    public const TYPES = ['imf', 'banque', 'pme', 'cabinet', 'ecole', 'editeur'];

    public function index(Request $requete): Response
    {
        $filtres = $requete->only('recherche', 'type', 'statut');

        $organisations = Organisation::query()
            ->with('abonnementEnVigueur.offre:id,nom')
            ->withCount(['utilisateurs as utilisateurs_actifs' => fn ($q) => $q->where('statut', 'actif')])
            ->when($filtres['recherche'] ?? null, fn ($q, $t) => $q->where(fn ($q) => $q->where('nom', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%")))
            ->when($filtres['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filtres['statut'] ?? null, fn ($q, $s) => $q->where('statut', $s))
            ->orderBy('nom')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Organisation $o) => [
                'id' => $o->id,
                'code' => $o->code,
                'nom' => $o->nom,
                'type' => $o->type,
                'statut' => $o->statut,
                'utilisateurs' => $o->utilisateurs_actifs,
                'offre' => $o->abonnementEnVigueur?->offre->nom,
                'finLe' => $o->abonnementEnVigueur?->fin_le->toDateString(),
                'joursRestants' => $o->abonnementEnVigueur?->joursRestants(),
            ]);

        return Inertia::render('Admin/Organisations/Index', [
            'organisations' => $organisations,
            'filtres' => $filtres,
            'types' => self::TYPES,
        ]);
    }

    public function store(Request $requete, KeycloakAdmin $keycloak): RedirectResponse
    {
        $donnees = $this->valider($requete, creation: true);

        // Le groupe Keycloak d'abord : sans lui, aucun utilisateur de l'organisation ne pourrait se connecter
        try {
            $keycloak->creerGroupeOrganisation($donnees['code']);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['code' => 'Le service de connexion ne répond pas : organisation non créée. Réessayez.']);
        }

        $organisation = Organisation::create($donnees + ['statut' => 'actif']);
        JournalAudit::consigner('organisation_creee', $requete->user(), $organisation, apres: ['code' => $organisation->code, 'nom' => $organisation->nom]);

        return redirect()->route('admin.organisations.show', $organisation)
            ->with('succes', "Organisation « {$organisation->nom} » créée. Prochaine étape : lui attribuer un abonnement et inviter son administrateur.");
    }

    public function show(Request $requete, Organisation $organisation): Response
    {
        $organisation->load(['abonnementEnVigueur.offre', 'agences']);
        $enVigueur = $organisation->abonnementEnVigueur;

        return Inertia::render('Admin/Organisations/Show', [
            'organisation' => [
                'id' => $organisation->id,
                'code' => $organisation->code,
                'nom' => $organisation->nom,
                'type' => $organisation->type,
                'statut' => $organisation->statut,
                'nif' => $organisation->nif,
                'stat' => $organisation->stat,
                'adresse' => $organisation->adresse,
                'telephone' => $organisation->telephone,
                'email' => $organisation->email,
                'creeLe' => $organisation->cree_le?->toIso8601String(),
            ],
            'abonnement' => $enVigueur ? [
                'offre' => $enVigueur->offre->nom,
                'debutLe' => $enVigueur->debut_le->toDateString(),
                'finLe' => $enVigueur->fin_le->toDateString(),
                'joursRestants' => $enVigueur->joursRestants(),
                'utilisateursMax' => $enVigueur->limiteUtilisateurs(),
            ] : null,
            'historique' => $organisation->abonnements()->with('offre:id,nom,max_utilisateurs')->withCount(['factures as factures_valables' => fn ($q) => $q->where('statut', '!=', 'annulee')])
                ->orderByDesc('debut_le')->get()->map(fn (Abonnement $a) => [
                    'id' => $a->id, 'offre' => $a->offre->nom, 'debutLe' => $a->debut_le->toDateString(), 'finLe' => $a->fin_le->toDateString(),
                    'etat' => $a->etat(), 'statut' => $a->statut, 'joursGrace' => $a->jours_grace, 'utilisateursMax' => $a->limiteUtilisateurs(),
                    'factures' => $a->factures_valables,
                ]),
            'factures' => Facture::with('organisation:id,nom')->where('organisation_id', $organisation->id)->orderByDesc('emise_le')->orderByDesc('numero')->limit(12)->get()
                ->map(fn (Facture $f) => FactureController::resume($f)),
            // Formulaire d'abonnement
            'offres' => AbonnementController::offres(),
            'durees' => AbonnementController::DUREES_MOIS,
            'prochainDebut' => GererAbonnements::prochainDebut($organisation),
            'moyensPaiement' => Facture::MOYENS_PAIEMENT,
            'aTraiter' => $this->preremplissage($requete, $organisation),
            'utilisateurs' => $organisation->utilisateurs()->orderByRaw("CASE statut WHEN 'actif' THEN 0 WHEN 'invite' THEN 1 ELSE 2 END")->orderBy('prenom')->get()
                ->map(fn (Utilisateur $u) => [
                    'id' => $u->id, 'nomComplet' => $u->nom_complet, 'email' => $u->email, 'rolePortail' => $u->role_portail,
                    'statut' => $u->statut, 'derniereConnexion' => $u->derniere_connexion_le?->toIso8601String(),
                ]),
            'synthese' => [
                'facturesARegler' => Facture::where('organisation_id', $organisation->id)->where('statut', 'en_attente')->count(),
                'aReglerTtc' => (int) Facture::where('organisation_id', $organisation->id)->where('statut', 'en_attente')->sum('montant_ttc'),
                'demandesOuvertes' => DemandeDemo::where('organisation_id', $organisation->id)->whereIn('statut', DemandeDemo::STATUTS_OUVERTS)->count()
                    + DemandeAbonnement::where('organisation_id', $organisation->id)->ouvertes()->count(),
            ],
            // Formulaire d'invitation dans CETTE organisation
            'outilsSouscrits' => OutilsSouscrits::pour($organisation)->map(fn (Outil $o) => [
                'code' => $o->code, 'sigle' => $o->sigle, 'nom' => $o->nom, 'couleur' => $o->couleur, 'roles' => $o->roles_json,
            ])->values(),
            'agences' => $organisation->agences->sortBy('nom')->values()->map(fn ($a) => ['id' => $a->id, 'nom' => $a->nom]),
            'rolesPortail' => ModifierUtilisateur::ROLES_ATTRIBUABLES,
            'types' => self::TYPES,
        ]);
    }

    public function update(Request $requete, Organisation $organisation): RedirectResponse
    {
        $donnees = $this->valider($requete, creation: false);
        $avant = $organisation->only(array_keys($donnees));

        $organisation->update($donnees);
        JournalAudit::consigner('organisation_modifiee', $requete->user(), $organisation, $avant, $organisation->only(array_keys($donnees)));

        return back()->with('succes', 'Organisation mise à jour.');
    }

    /** Suspension : plus aucun accès au portail ni aux outils pour ses utilisateurs (données conservées). */
    public function suspendre(Request $requete, Organisation $organisation): RedirectResponse
    {
        if ($organisation->type === 'editeur') {
            throw ValidationException::withMessages(['statut' => 'L’organisation de l’éditeur ne peut pas être suspendue.']);
        }

        $organisation->update(['statut' => 'suspendu']);
        JournalAudit::consigner('organisation_suspendue', $requete->user(), $organisation);

        return back()->with('succes', "« {$organisation->nom} » est suspendue : ses utilisateurs n’ont plus accès au portail ni aux outils.");
    }

    public function reactiver(Request $requete, Organisation $organisation): RedirectResponse
    {
        $organisation->update(['statut' => 'actif']);
        JournalAudit::consigner('organisation_reactivee', $requete->user(), $organisation);

        return back()->with('succes', "« {$organisation->nom} » est réactivée.");
    }

    /** Invitation d'un utilisateur (typiquement le premier administrateur) dans cette organisation. */
    public function inviter(InviterUtilisateurRequest $requete, Organisation $organisation, GererInvitations $invitations): RedirectResponse
    {
        $invite = $invitations->inviter($requete->user(), $requete->validated(), $organisation);

        return back()->with('succes', "Invitation envoyée à {$invite->email} ({$organisation->nom}). Le lien est valable 72 heures.");
    }

    /**
     * Formulaire d'abonnement prérempli pour répondre à une demande d'évolution (lien depuis l'écran Demandes).
     * Ajout d'utilisateurs ou d'outil, changement d'offre : nouvel abonnement dès aujourd'hui qui remplace l'actuel.
     */
    private function preremplissage(Request $requete, Organisation $organisation): ?array
    {
        $demande = $requete->integer('demande')
            ? DemandeAbonnement::where('organisation_id', $organisation->id)->ouvertes()->with('outil:id,nom')->find($requete->integer('demande'))
            : null;

        if (! $demande) {
            return null;
        }

        $courant = $organisation->abonnementEnVigueur;
        $aujourdhui = now()->toDateString();

        return [
            'demande_id' => $demande->id,
            'rappel' => DemandeAbonnement::LIBELLES_TYPES[$demande->type]
                .($demande->outil ? " : {$demande->outil->nom}" : '')
                .($demande->nombre_utilisateurs ? " : +{$demande->nombre_utilisateurs} utilisateurs" : '')
                .($demande->message ? " · « {$demande->message} »" : ''),
            'offre_id' => $demande->type === 'changement_offre' && $demande->offre_id ? $demande->offre_id : $courant?->offre_id,
            'debut_le' => $demande->type === 'renouvellement' || ! $courant ? GererAbonnements::prochainDebut($organisation) : $aujourdhui,
            'remplacer' => $demande->type !== 'renouvellement' && $courant !== null,
            'max_utilisateurs' => $demande->type === 'utilisateurs_supplementaires' && $courant?->limiteUtilisateurs()
                ? $courant->limiteUtilisateurs() + $demande->nombre_utilisateurs
                : null,
        ];
    }

    private function valider(Request $requete, bool $creation): array
    {
        $regles = [
            'nom' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_diff(self::TYPES, ['editeur']))],
            'nif' => ['nullable', 'string', 'max:30'],
            'stat' => ['nullable', 'string', 'max:30'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
        ];

        if ($creation) {
            // Le code devient le nom du groupe Keycloak et apparaît dans les jetons : il ne change plus ensuite
            $regles['code'] = ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('organisations', 'code')];
        }

        return $requete->validate($regles, [
            'code.regex' => 'Le code ne contient que des minuscules, des chiffres et des tirets (ex. imf-fanilo).',
            'code.unique' => 'Ce code est déjà utilisé par une autre organisation.',
            'nom.required' => 'Indiquez le nom de l’organisation.',
            'type.in' => 'Type d’organisation inconnu.',
            'email.email' => 'Adresse e-mail invalide.',
        ]);
    }
}
