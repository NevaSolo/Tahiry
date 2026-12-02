<?php

namespace App\Http\Controllers;

use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Services\LectureJournal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Écran Journal d'audit de l'organisation, avec filtres et export CSV (F-50). */
class JournalAuditController extends Controller
{
    /** Au-delà, l'export est refusé : il faut affiner les filtres. */
    private const LIMITE_EXPORT = 50000;

    public function __construct(private readonly LectureJournal $lecture) {}

    public function index(Request $requete): Response
    {
        Gate::authorize('viewAny', JournalAudit::class);
        $filtres = $this->filtres($requete);
        $organisationId = $requete->user()->organisation_id;

        $page = $this->requete($organisationId, $filtres)
            ->with('utilisateur:id,prenom,nom,email')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('Journal/Index', [
            'lignes' => [
                'data' => $this->lecture->presenter($page->getCollection()),
                'links' => $page->linkCollection()->toArray(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
            'filtres' => $filtres,
            'actions' => collect(LectureJournal::ACTIONS)->map(fn ($a, $code) => ['code' => $code, 'libelle' => $a[0], 'categorie' => $a[1]])->values(),
            'personnes' => Utilisateur::where('organisation_id', $organisationId)->orderBy('prenom')->orderBy('nom')
                ->get(['id', 'prenom', 'nom'])->map(fn ($u) => ['id' => $u->id, 'nom' => $u->nom_complet]),
            'conservationMois' => 12,
        ]);
    }

    /** Export CSV des lignes filtrées (séparateur « ; » et BOM UTF-8 : s'ouvre correctement dans Excel en français). */
    public function exporter(Request $requete): StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        Gate::authorize('viewAny', JournalAudit::class);
        $filtres = $this->filtres($requete);
        $acteur = $requete->user();
        $requeteJournal = $this->requete($acteur->organisation_id, $filtres);
        $nombre = (clone $requeteJournal)->count();

        if ($nombre > self::LIMITE_EXPORT) {
            return back()->with('erreur', __("L'export est limité à :limite lignes (:nombre trouvées) : affinez les filtres (période, personne, action).", ['limite' => number_format(self::LIMITE_EXPORT, 0, ',', ' '), 'nombre' => $nombre]));
        }

        // Contenu figé au moment de la demande : l'export contient exactement les $nombre lignes annoncées,
        // sans la trace de l'export lui-même (qui figurera dans les exports suivants)
        $requeteJournal->where('id', '<=', (int) JournalAudit::max('id'));
        JournalAudit::consigner('journal_exporte', $acteur, apres: ['lignes' => $nombre, 'filtres' => array_filter($filtres)]);

        $nomFichier = 'journal-audit-'.Carbon::now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($requeteJournal) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
            fputcsv($sortie, ['Date', 'Heure', 'Auteur', 'E-mail', 'Action', 'Cible', 'Détail', 'Adresse IP', 'Navigateur'], ';');

            $requeteJournal->with('utilisateur:id,prenom,nom,email')->chunk(1000, function ($lot) use ($sortie) {
                foreach ($this->lecture->presenter($lot) as $l) {
                    $date = Carbon::parse($l['date'])->timezone(config('app.timezone'));
                    fputcsv($sortie, [
                        $date->format('d/m/Y'), $date->format('H:i:s'), $l['auteur'], $l['auteurEmail'], $l['libelle'],
                        $l['cible'], $l['detail'], $l['ip'], $l['navigateur'],
                    ], ';');
                }
            });

            fclose($sortie);
        }, $nomFichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{personne: ?int, action: ?string, du: ?string, au: ?string} */
    private function filtres(Request $requete): array
    {
        $valides = $requete->validate([
            'personne' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', Rule::in(array_keys(LectureJournal::ACTIONS))],
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:du'],
        ], [
            'au.after_or_equal' => __('La date de fin doit être postérieure à la date de début.'),
        ]);

        return [
            'personne' => isset($valides['personne']) ? (int) $valides['personne'] : null,
            'action' => $valides['action'] ?? null,
            'du' => $valides['du'] ?? null,
            'au' => $valides['au'] ?? null,
        ];
    }

    /** Lignes de l'organisation, filtrées, de la plus récente à la plus ancienne. */
    private function requete(int $organisationId, array $filtres): Builder
    {
        return JournalAudit::query()
            ->where('organisation_id', $organisationId)
            ->when($filtres['personne'], fn ($q, $id) => $q->where('utilisateur_id', $id))
            ->when($filtres['action'], fn ($q, $action) => $q->where('action', $action))
            ->when($filtres['du'], fn ($q, $du) => $q->where('cree_le', '>=', Carbon::parse($du, config('app.timezone'))->startOfDay()))
            ->when($filtres['au'], fn ($q, $au) => $q->where('cree_le', '<=', Carbon::parse($au, config('app.timezone'))->endOfDay()))
            ->orderByDesc('cree_le')
            ->orderByDesc('id');
    }
}
