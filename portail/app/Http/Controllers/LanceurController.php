<?php

namespace App\Http\Controllers;

use App\Actions\Demandes\SuiviDemandes;
use App\Models\DemandeDemo;
use App\Models\JournalAudit;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\OutilsUtilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as ReponseHttp;

/** Lanceur d'outils (page d'accueil du portail, maquette 2). */
class LanceurController extends Controller
{
    /** Actions du journal affichées dans « Activité récente ». */
    private const ACTIONS_ACTIVITE = ['connexion', 'ouverture_outil', 'demande_demo'];

    public function __construct(private readonly OutilsUtilisateur $outils) {}

    public function index(Request $requete): Response
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $requete->user();
        $abonnement = $utilisateur->organisation->abonnementEnVigueur;

        return Inertia::render('Lanceur', [
            'outils' => $this->outils->lister($utilisateur),
            // Annonces de l'équipe Tahiry (F-15) : importantes d'abord, 3 au plus
            'annonces' => \App\Models\Annonce::visiblesPar($utilisateur)
                ->orderByRaw("CASE niveau WHEN 'important' THEN 0 WHEN 'nouveaute' THEN 1 ELSE 2 END")->latest('debut_le')->limit(3)->get()
                ->map->resume()->values(),
            // Le détail de l'abonnement n'est montré qu'aux administrateurs et à la facturation
            'abonnement' => $abonnement && $utilisateur->gereAbonnement() ? [
                'offre' => $abonnement->offre->nom,
                'finLe' => $abonnement->fin_le->toDateString(),
                'joursRestants' => $abonnement->joursRestants(),
                'enDelaiDeGrace' => $abonnement->estEnDelaiDeGrace(),
            ] : null,
            // Délai de grâce écoulé (F-33) : explique à tous pourquoi les outils sont fermés
            'abonnementExpire' => $abonnement ? null : $this->dernierAbonnementExpire($utilisateur),
            'activite' => $this->activiteRecente($utilisateur),
            // Fiche à ouvrir directement (lien depuis le sélecteur d'applications d'un outil)
            'outilDemande' => $requete->query('outil'),
        ]);
    }

    /** Ouverture d'un outil : contrôle d'accès, journal, puis redirection vers l'outil. */
    public function ouvrir(Request $requete, Outil $outil): ReponseHttp
    {
        $utilisateur = $requete->user();

        if (! $this->outils->peutOuvrir($utilisateur, $outil)) {
            $maintenance = \App\Models\Maintenance::where('outil_id', $outil->id)->whereNull('annulee_le')
                ->where('debut_le', '<=', now())->where('fin_le', '>', now())->first();
            if ($maintenance) {
                return redirect()->route('accueil')->with('erreur', trim(__('« :outil » est en maintenance jusqu’au :date.', ['outil' => $outil->nom, 'date' => $maintenance->fin_le->format('d/m/Y à H\hi')]).' '.$maintenance->message));
            }

            return redirect()->route('accueil')
                ->with('erreur', __("Vous n'avez pas accès à l'outil « :outil ».", ['outil' => $outil->nom]));
        }

        JournalAudit::consigner('ouverture_outil', $utilisateur, $outil);

        return redirect()->away($outil->url);
    }

    /** Masque une annonce pour cet utilisateur (F-15). */
    public function fermerAnnonce(Request $requete, \App\Models\Annonce $annonce): RedirectResponse
    {
        \App\Models\AnnonceFermee::firstOrCreate(['annonce_id' => $annonce->id, 'utilisateur_id' => $requete->user()->id]);

        return back();
    }

    /** Demande de démonstration d'un outil non souscrit. */
    public function demanderDemo(Request $requete, Outil $outil): RedirectResponse
    {
        $donnees = $requete->validate([
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $utilisateur = $requete->user();

        $dejaEnCours = DemandeDemo::where('organisation_id', $utilisateur->organisation_id)
            ->where('outil_id', $outil->id)
            ->whereIn('statut', DemandeDemo::STATUTS_OUVERTS)
            ->exists();

        if ($dejaEnCours) {
            return back()->with('succes', __('Une demande de démonstration pour « :outil » est déjà en cours. Un conseiller vous recontacte.', ['outil' => $outil->nom]));
        }

        $demande = DemandeDemo::create([
            'organisation_id' => $utilisateur->organisation_id,
            'utilisateur_id' => $utilisateur->id,
            'outil_id' => $outil->id,
            'message' => $donnees['message'] ?? null,
        ]);

        JournalAudit::consigner('demande_demo', $utilisateur, $demande, apres: ['outil' => $outil->code]);
        SuiviDemandes::signaler($demande);

        return back()->with('succes', __('Merci ! Un conseiller Tahiry vous recontacte sous 24 h ouvrées pour une démonstration de « :outil ».', ['outil' => $outil->nom]));
    }

    /** Dernier abonnement terminé (délai de grâce compris), s'il n'y a plus d'abonnement en vigueur. */
    private function dernierAbonnementExpire(Utilisateur $utilisateur): ?array
    {
        $dernier = $utilisateur->organisation->abonnements()
            ->with('offre:id,nom')
            ->where('statut', 'actif')
            ->whereDate('fin_le', '<', now()->toDateString())
            ->orderByDesc('fin_le')
            ->first();

        if (! $dernier || $dernier->finAcces()->gte(now()->startOfDay())) {
            return null;
        }

        return [
            'offre' => $dernier->offre->nom,
            'finLe' => $dernier->fin_le->toDateString(),
            'finAcces' => $dernier->finAcces()->toDateString(),
            'peutRenouveler' => $utilisateur->gereAbonnement(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function activiteRecente(Utilisateur $utilisateur): array
    {
        $requete = JournalAudit::with('utilisateur:id,prenom,nom')
            ->whereIn('action', self::ACTIONS_ACTIVITE)
            ->latest('cree_le')
            ->latest('id')
            ->limit(5);

        // Un administrateur voit l'activité de son organisation, un utilisateur seulement la sienne
        $utilisateur->estAdminOrganisation()
            ? $requete->where('organisation_id', $utilisateur->organisation_id)
            : $requete->where('utilisateur_id', $utilisateur->id);

        $nomsOutils = Outil::pluck('nom', 'id');

        return $requete->get()->map(fn (JournalAudit $ligne) => [
            'id' => $ligne->id,
            'auteur' => $ligne->utilisateur
                ? $ligne->utilisateur->prenom.' '.mb_substr($ligne->utilisateur->nom, 0, 1).'.'
                : 'Utilisateur supprimé',
            'texte' => match ($ligne->action) {
                'connexion' => 's\'est connecté au portail',
                'ouverture_outil' => 'a ouvert '.($nomsOutils[$ligne->entite_id] ?? 'un outil'),
                'demande_demo' => 'a demandé une démonstration',
                default => $ligne->action,
            },
            'date' => $ligne->cree_le?->toIso8601String(),
        ])->all();
    }
}
