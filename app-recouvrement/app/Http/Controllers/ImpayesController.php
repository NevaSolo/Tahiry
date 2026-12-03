<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Dossier;
use App\Services\Contexte;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Écran « Impayés » : dossiers de la portée de la personne, triés par priorité (cahier des charges, section 4.3). */
class ImpayesController extends Controller
{
    public const TRIS = [
        'priorite' => 'Priorité (retard × montant)',
        'retard' => 'Retard le plus ancien',
        'montant' => 'Montant le plus élevé',
        'nom' => 'Nom du client',
        'action' => 'Sans action depuis le plus longtemps',
    ];

    public function index(Request $requete, Contexte $contexte): View
    {
        $filtres = $this->filtres($requete);
        $dossiers = $this->requete($filtres, $contexte)->paginate(25)->withQueryString();

        // Indicateurs : dossiers en cours de la portée, sans les filtres
        $enCours = $contexte->dossiers()->where('statut', Dossier::EN_COURS);
        $totaux = (clone $enCours)->selectRaw('COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant')->first();
        $parTranche = [];
        foreach (Dossier::TRANCHES as $code => $tranche) {
            $parTranche[$code] = (clone $enCours)->tranche($code)->count();
        }

        return view('impayes.index', [
            'dossiers' => $dossiers,
            'filtres' => $filtres,
            'totaux' => $totaux,
            'parTranche' => $parTranche,
            'agents' => $contexte->estAgent() ? collect() : Agent::affectables($contexte)->get(),
            'tris' => self::TRIS,
            'filtreActif' => collect($filtres)->except(['tri', 'statut'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty() || $filtres['statut'] !== Dossier::EN_COURS,
        ]);
    }

    /** Export des dossiers filtrés : CSV au séparateur « ; » (s'ouvre directement dans Excel). */
    public function export(Request $requete, Contexte $contexte): StreamedResponse
    {
        $filtres = $this->filtres($requete);
        $requeteDossiers = $this->requete($filtres, $contexte);
        $nom = 'impayes-'.$contexte->organisation.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($requeteDossiers) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, ['N° de prêt', 'N° client', 'Nom du client', 'Téléphone', 'Agence', 'Agent', 'Produit', 'Capital impayé',
                'Intérêts impayés', 'Pénalités', 'Total impayé', 'Date du premier impayé', 'Jours de retard', 'Tranche', 'Statut',
                'Dernière action', 'Origine'], ';', '"', '');
            $requeteDossiers->chunk(500, function ($dossiers) use ($sortie) {
                foreach ($dossiers as $d) {
                    fputcsv($sortie, [
                        $d->numero_pret, $d->debiteur->numero_client, $d->debiteur->nom, $d->debiteur->telephone, $d->agence, $d->agent_nom,
                        $d->produit, $d->impaye_capital, $d->impaye_interets, $d->impaye_penalites, $d->montant_impaye,
                        Format::date($d->date_premier_impaye), $d->joursRetard(), Dossier::TRANCHES[$d->tranche()][0],
                        $d->estEnCours() ? 'En cours' : 'Régularisé', Format::date($d->derniere_action_le),
                        $d->origine === Dossier::ORIGINE_MANUELLE ? 'Saisie manuelle' : 'Import',
                    ], ';', '"', '');
                }
            });
            fclose($sortie);
        }, $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtres(Request $requete): array
    {
        $valides = $requete->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tranche' => ['nullable', 'in:'.implode(',', array_keys(Dossier::TRANCHES))],
            'agence' => ['nullable', 'string', 'max:255'],
            'agent' => ['nullable', 'string', 'max:64'],
            'sans_action' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'promesse' => ['nullable', 'in:1'],
            'statut' => ['nullable', 'in:en_cours,regularise,tous'],
            'tri' => ['nullable', 'in:'.implode(',', array_keys(self::TRIS))],
        ]);

        return $valides + ['q' => null, 'tranche' => null, 'agence' => null, 'agent' => null, 'sans_action' => null,
            'promesse' => null, 'statut' => $valides['statut'] ?? Dossier::EN_COURS, 'tri' => $valides['tri'] ?? 'priorite'];
    }

    private function requete(array $f, Contexte $contexte): Builder
    {
        $requete = $contexte->dossiers()
            ->select('dossiers.*')
            ->join('debiteurs', 'debiteurs.id', '=', 'dossiers.debiteur_id')
            ->with('debiteur.photo')
            ->withExists(['promesses as promesse_en_cours' => fn ($q) => $q->where('statut', 'en_cours')]);

        if ($f['statut'] !== 'tous') {
            $requete->where('dossiers.statut', $f['statut']);
        }
        if ($f['q']) {
            $terme = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
            $requete->where(fn (Builder $q) => $q->where('debiteurs.nom', 'like', $terme)
                ->orWhere('dossiers.numero_pret', 'like', $terme)
                ->orWhere('debiteurs.numero_client', 'like', $terme)
                ->orWhere('debiteurs.telephone', 'like', $terme));
        }
        if ($f['tranche']) {
            $requete->tranche($f['tranche']);
        }
        if ($f['agence']) {
            $requete->where('dossiers.agence', $f['agence']);
        }
        if ($f['agent'] === 'aucun') {
            $requete->whereNull('dossiers.agent_identifiant');
        } elseif ($f['agent']) {
            $requete->where('dossiers.agent_identifiant', $f['agent']);
        }
        if ($f['sans_action']) {
            $limite = CarbonImmutable::now()->subDays((int) $f['sans_action']);
            $requete->where(fn (Builder $q) => $q->whereNull('dossiers.derniere_action_le')->orWhere('dossiers.derniere_action_le', '<', $limite));
        }
        if ($f['promesse']) {
            $requete->whereHas('promesses', fn ($q) => $q->where('statut', 'en_cours'));
        }

        match ($f['tri']) {
            'retard' => $requete->orderBy('dossiers.date_premier_impaye'),
            'montant' => $requete->orderByDesc('dossiers.montant_impaye'),
            'nom' => $requete->orderBy('debiteurs.nom'),
            'action' => $requete->orderByRaw('dossiers.derniere_action_le IS NOT NULL')->orderBy('dossiers.derniere_action_le'),
            default => $requete->orderByRaw(Dossier::sqlPriorite().' DESC'),
        };

        return $requete->orderBy('dossiers.id');
    }
}
