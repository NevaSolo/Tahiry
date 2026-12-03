<?php

namespace App\Http\Controllers;

use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\Lettre;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use App\Services\Contexte;
use App\Services\ServiceLettres;
use App\Support\ClasseurXlsx;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Écran « Clients » : les débiteurs connus de l'outil (au moins un prêt en impayé aujourd'hui ou par le passé),
 * avec tous leurs prêts. L'outil reçoit l'état des impayés, pas tout le portefeuille : un client qui n'a jamais été
 * en retard n'y figure pas (décision du 03/12/2026).
 *
 * Portée : un client se voit si l'un de ses prêts est dans la portée de la personne ; seuls ces prêts sont comptés
 * et affichés (un agent ne voit que ses dossiers, un superviseur ceux de son agence).
 */
class ClientController extends Controller
{
    public const TRIS = [
        'nom' => 'Nom',
        'impaye' => 'Impayé le plus élevé',
        'retard' => 'Retard le plus ancien',
        'prets' => 'Nombre de prêts',
    ];

    public const SITUATIONS = [
        'tous' => 'Tous les clients',
        'en_retard' => 'Avec un impayé en cours',
        'regularises' => 'Sans impayé en cours',
    ];

    public function index(Request $requete, Contexte $contexte): View
    {
        app(\App\Services\ServiceEcheancier::class)->rattraper($contexte->organisation);
        $filtres = $this->filtres($requete, $contexte);
        $clients = $this->requete($filtres, $contexte)->paginate(25)->withQueryString();

        // Indicateurs de la portée, sans les filtres
        $agg = $this->agregats($contexte, null);
        $totaux = Debiteur::query()->joinSub($agg, 'agg', 'agg.debiteur_id', '=', 'debiteurs.id')
            ->selectRaw('COUNT(*) AS clients, COALESCE(SUM(CASE WHEN agg.en_cours > 0 THEN 1 ELSE 0 END), 0) AS en_retard, COALESCE(SUM(agg.impaye), 0) AS impaye')
            ->first();

        return view('clients.index', [
            'clients' => $clients,
            'filtres' => $filtres,
            'totaux' => $totaux,
            'tris' => self::TRIS,
            'situations' => self::SITUATIONS,
            'filtreActif' => $filtres['q'] || $filtres['agence'] || $filtres['situation'] !== 'tous',
        ]);
    }

    public function export(Request $requete, Contexte $contexte): BinaryFileResponse
    {
        $requeteClients = $this->requete($this->filtres($requete, $contexte), $contexte);

        $lignes = (function () use ($requeteClients) {
            foreach ($requeteClients->lazy(500) as $c) {
                yield [
                    $c->numero_client, $c->nom, $c->telephone, $c->adresse, (int) $c->prets, (int) $c->en_cours, (int) $c->regularises,
                    (int) $c->impaye, $c->plus_ancien ? self::jours($c->plus_ancien) : null,
                    $c->plus_ancien ? CarbonImmutable::parse($c->plus_ancien) : null,
                    $c->derniere_action ? CarbonImmutable::parse($c->derniere_action) : null,
                ];
            }
        })();

        return (new ClasseurXlsx)->feuille('Clients',
            ['N° client', 'Nom du client', 'Téléphone', 'Adresse', 'Prêts', 'En cours', 'Régularisés', 'Impayé en cours', 'Plus grand retard (j)', 'Premier impayé', 'Dernière action'],
            $lignes,
            ['texte', 'texte', 'texte', 'texte', 'nombre', 'nombre', 'nombre', 'montant', 'nombre', 'date', 'date'],
            [13, 30, 15, 30, 8, 9, 11, 15, 12, 13, 13],
        )->telecharger('clients-'.$contexte->organisation.'-'.now()->format('Y-m-d').'.xlsx');
    }

    public function show(Debiteur $debiteur, Contexte $contexte): View
    {
        abort_if($debiteur->organisation !== $contexte->organisation, 404);
        $prets = $contexte->dossiers()->where('dossiers.debiteur_id', $debiteur->id)
            ->withExists(['promesses as promesse_en_cours' => fn ($q) => $q->where('statut', Promesse::EN_COURS)])
            ->orderByRaw("CASE dossiers.statut WHEN 'en_cours' THEN 0 WHEN 'a_jour' THEN 1 ELSE 2 END")->orderBy('date_premier_impaye')->get();
        abort_if($prets->isEmpty(), 404); // client hors de la portée : on ne révèle pas qu'il existe
        $debiteur->load('photo');

        $ids = $prets->pluck('id');
        $numeros = $prets->pluck('numero_pret', 'id');
        $enCours = $prets->filter->estEnCours();

        // Dernières actions sur ses prêts : relances, paiements, lettres
        $actions = collect()
            ->concat(Relance::whereIn('dossier_id', $ids)->latest('cree_le')->limit(20)->get()->map(fn (Relance $r) => [
                'le' => $r->cree_le, 'dossier_id' => $r->dossier_id, 'genre' => 'relance',
                'titre' => (Relance::TYPES[$r->type] ?? $r->type).' · '.(Relance::RESULTATS[$r->resultat] ?? $r->resultat),
                'detail' => $r->commentaire, 'auteur' => $r->auteur_nom,
            ]))
            ->concat(Paiement::whereIn('dossier_id', $ids)->latest('date_paiement')->latest('id')->limit(20)->get()->map(fn (Paiement $p) => [
                'le' => $p->cree_le ?? $p->date_paiement, 'dossier_id' => $p->dossier_id, 'genre' => 'paiement',
                'titre' => ($p->source === 'import' ? 'Paiement constaté' : 'Paiement').' de '.\App\Support\Format::ariary((int) $p->montant).' le '.\App\Support\Format::date($p->date_paiement),
                'detail' => $p->estAnnule() ? 'Annulé : '.$p->motif_annulation : null, 'auteur' => $p->auteur_nom ?? 'Import',
                'annule' => $p->estAnnule(),
            ]))
            ->concat(Lettre::whereIn('dossier_id', $ids)->latest('cree_le')->limit(20)->get()->map(fn (Lettre $l) => [
                'le' => $l->cree_le, 'dossier_id' => $l->dossier_id, 'genre' => 'lettre',
                'titre' => 'Lettre imprimée : '.(ServiceLettres::MODELES[$l->modele]['libelle'] ?? $l->modele),
                'detail' => $l->reference, 'auteur' => $l->auteur_nom,
            ]))
            ->sortByDesc(fn ($a) => $a['le']?->getTimestamp() ?? 0)->take(20)->values();

        return view('clients.fiche', [
            'debiteur' => $debiteur,
            'prets' => $prets,
            'numeros' => $numeros,
            'actions' => $actions,
            'impaye' => (int) $enCours->sum('montant_impaye'),
            'retardMax' => $enCours->map->joursRetard()->max(),
            'totalPaye' => (int) Paiement::whereIn('dossier_id', $ids)->whereNull('annule_le')->sum('montant'),
            'promesses' => Promesse::whereIn('dossier_id', $ids)->where('statut', Promesse::EN_COURS)->orderBy('echeance')->get(),
        ]);
    }

    /** Jours de retard depuis la date du premier impayé (même calcul que Dossier::joursRetard). */
    public static function jours(string $date): int
    {
        return max(0, (int) CarbonImmutable::parse($date)->startOfDay()->diffInDays(CarbonImmutable::today(), false));
    }

    private function filtres(Request $requete, Contexte $contexte): array
    {
        $v = $requete->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'agence' => ['nullable', 'string', 'max:255'],
            'situation' => ['nullable', 'in:'.implode(',', array_keys(self::SITUATIONS))],
            'tri' => ['nullable', 'in:'.implode(',', array_keys(self::TRIS))],
        ]);
        $agence = $v['agence'] ?? null;

        return [
            'q' => $v['q'] ?? null,
            'agence' => $agence !== null && in_array($agence, $contexte->agencesVisibles(), true) ? $agence : null,
            'situation' => $v['situation'] ?? 'tous',
            'tri' => $v['tri'] ?? 'nom',
        ];
    }

    /** Une ligne par client : ses prêts dans la portée (et dans l'agence choisie), en cours ou régularisés. */
    private function agregats(Contexte $contexte, ?string $agence): Builder
    {
        return $contexte->dossiers()
            ->when($agence, fn (Builder $q) => $q->where('dossiers.agence', $agence))
            ->selectRaw('dossiers.debiteur_id, COUNT(*) AS prets')
            ->selectRaw("SUM(CASE WHEN dossiers.statut = 'en_cours' THEN 1 ELSE 0 END) AS en_cours")
            ->selectRaw("SUM(CASE WHEN dossiers.statut = 'regularise' THEN 1 ELSE 0 END) AS regularises")
            ->selectRaw("SUM(CASE WHEN dossiers.statut = 'a_jour' THEN 1 ELSE 0 END) AS a_jour")
            ->selectRaw("COALESCE(SUM(CASE WHEN dossiers.statut = 'en_cours' THEN dossiers.montant_impaye ELSE 0 END), 0) AS impaye")
            ->selectRaw("MIN(CASE WHEN dossiers.statut = 'en_cours' THEN dossiers.date_premier_impaye END) AS plus_ancien")
            ->selectRaw('MAX(dossiers.derniere_action_le) AS derniere_action')
            ->groupBy('dossiers.debiteur_id');
    }

    private function requete(array $f, Contexte $contexte): Builder
    {
        $requete = Debiteur::query()
            ->joinSub($this->agregats($contexte, $f['agence']), 'agg', 'agg.debiteur_id', '=', 'debiteurs.id')
            ->select('debiteurs.*', 'agg.prets', 'agg.en_cours', 'agg.regularises', 'agg.a_jour', 'agg.impaye', 'agg.plus_ancien', 'agg.derniere_action')
            ->with('photo');

        if ($f['q']) {
            $terme = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
            $requete->where(fn (Builder $q) => $q->where('debiteurs.nom', 'like', $terme)
                ->orWhere('debiteurs.numero_client', 'like', $terme)
                ->orWhere('debiteurs.telephone', 'like', $terme)
                // N° de prêt : seulement parmi les prêts visibles
                ->orWhereIn('debiteurs.id', $contexte->dossiers()->where('dossiers.numero_pret', 'like', $terme)->select('dossiers.debiteur_id')));
        }
        match ($f['situation']) {
            'en_retard' => $requete->where('agg.en_cours', '>', 0),
            'regularises' => $requete->where('agg.en_cours', 0),
            default => null,
        };
        match ($f['tri']) {
            'impaye' => $requete->orderByDesc('agg.impaye'),
            'retard' => $requete->orderByRaw('agg.plus_ancien IS NULL')->orderBy('agg.plus_ancien'),
            'prets' => $requete->orderByDesc('agg.prets'),
            default => null,
        };

        return $requete->orderBy('debiteurs.nom')->orderBy('debiteurs.id');
    }
}
