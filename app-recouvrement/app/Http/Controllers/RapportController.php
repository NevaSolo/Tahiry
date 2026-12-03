<?php

namespace App\Http\Controllers;

use App\Services\Contexte;
use App\Services\Rapports;
use App\Support\ClasseurXlsx;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Écran « Rapports » et export Excel (lot 3, cahier des charges section 4.7, maquette 11). */
class RapportController extends Controller
{
    /** Raccourcis de période proposés au-dessus des filtres. */
    public const PERIODES = [
        'mois' => 'Ce mois-ci',
        'mois_precedent' => 'Mois dernier',
        'trimestre' => '3 derniers mois',
        'annee' => 'Cette année',
    ];

    public function index(Request $requete, Contexte $contexte, Rapports $rapports): View
    {
        [$du, $au, $agence, $periode] = $this->filtres($requete, $contexte);

        return view('rapports.index', [
            'donnees' => $rapports->calculer($contexte, $du, $au, $agence),
            'periode' => $periode,
            'periodes' => self::PERIODES,
        ]);
    }

    public function export(Request $requete, Contexte $contexte, Rapports $rapports): BinaryFileResponse
    {
        [$du, $au, $agence] = $this->filtres($requete, $contexte);
        $d = $rapports->calculer($contexte, $du, $au, $agence);
        $t = $d['total'];
        $perimetre = $agence ?: ($contexte->estSuperviseur() && $contexte->agence ? $contexte->agence : 'Toutes les agences');
        $pct = fn (?float $v) => $v === null ? null : ['valeur' => $v, 'format' => 'pourcent'];
        $montant = fn (int $v) => ['valeur' => $v, 'format' => 'montant'];

        $classeur = (new ClasseurXlsx)
            ->feuille('Synthèse', ['Indicateur', 'Valeur'], [
                ['Organisation', $contexte->nomOrganisation],
                ['Périmètre', $perimetre],
                ['Période du', ['valeur' => $du, 'format' => 'date']],
                ['au', ['valeur' => $au, 'format' => 'date']],
                ['Récupéré (total)', ['valeur' => $t['recupere'], 'format' => 'montant', 'gras' => true]],
                ['dont paiements', $montant($t['paiements'])],
                ['Nombre de paiements', $t['nombrePaiements']],
                ['dont prêts sortis de l’état des impayés', $montant($t['sortis'])],
                ['Nombre de prêts sortis', $t['nombreSortis']],
                ['Relances enregistrées', $t['relances']],
                ['Lettres imprimées', $t['lettres']],
                ['Promesses tenues', $t['tenues']],
                ['Promesses tenues en partie', $t['partielles']],
                ['Promesses rompues', $t['rompues']],
                ['Taux de promesses tenues', $pct($t['taux'])],
                ['Dossiers en cours (aujourd’hui)', $t['nombre']],
                ['Impayé en cours (aujourd’hui)', $montant($t['montant'])],
                ['PAR 30 (aujourd’hui)', $pct($t['par30'])],
                ['PAR 90 (aujourd’hui)', $pct($t['par90'])],
                ['Édité le', Format::dateHeure(now()).' par '.$contexte->nom],
            ], largeurs: [42, 30])
            ->feuille('Par agent', array_replace(self::ENTETES_LIGNES, [0 => 'Agent']), $this->lignesExport($d['parAgent']), self::FORMATS_LIGNES, self::LARGEURS_LIGNES)
            ->feuille('Par agence', array_replace(self::ENTETES_LIGNES, [0 => 'Agence']), $this->lignesExport($d['parAgence']), self::FORMATS_LIGNES, self::LARGEURS_LIGNES)
            ->feuille('Évolution du PAR',
                ['Import du', 'Fichier', 'Dossiers', 'Impayé', 'Impayé à plus de 30 j', 'PAR 30', 'Impayé à plus de 90 j', 'PAR 90'],
                array_map(fn ($e) => [$e['le'], $e['fichier'], $e['nombre'], $e['montant'], $e['plus30'], $e['par30'], $e['plus90'], $e['par90']], $d['evolutionPar']),
                ['date', 'texte', 'nombre', 'montant', 'montant', 'pourcent', 'montant', 'pourcent'],
                [14, 36, 11, 16, 20, 10, 20, 10]);

        $nom = 'rapport-recouvrement-'.$contexte->organisation.($agence ? '-'.Str::slug($agence) : '').'-'.$du->format('Y-m-d').'-au-'.$au->format('Y-m-d').'.xlsx';

        return $classeur->telecharger($nom);
    }

    private const ENTETES_LIGNES = ['', 'Récupéré', 'dont paiements', 'Nb paiements', 'dont prêts sortis', 'Nb prêts sortis', 'Relances', 'Lettres',
        'Promesses tenues', 'Tenues en partie', 'Rompues', 'Taux tenues', 'Dossiers en cours', 'Impayé en cours', 'PAR 30', 'PAR 90'];

    private const FORMATS_LIGNES = ['texte', 'montant', 'montant', 'nombre', 'montant', 'nombre', 'nombre', 'nombre',
        'nombre', 'nombre', 'nombre', 'pourcent', 'nombre', 'montant', 'pourcent', 'pourcent'];

    private const LARGEURS_LIGNES = [28, 15, 15, 12, 16, 14, 10, 10, 15, 15, 10, 12, 16, 16, 10, 10];

    private function lignesExport(array $lignes): array
    {
        return array_map(fn (array $l) => [
            $l['nom'], $l['recupere'], $l['paiements'], $l['nombrePaiements'], $l['sortis'], $l['nombreSortis'], $l['relances'], $l['lettres'],
            $l['tenues'], $l['partielles'], $l['rompues'], $l['taux'], $l['nombre'], $l['montant'], $l['par30'], $l['par90'],
        ], $lignes);
    }

    /** @return array{CarbonImmutable, CarbonImmutable, ?string, ?string} */
    private function filtres(Request $requete, Contexte $contexte): array
    {
        abort_unless($contexte->peutVoirRapports(), 403, 'Les rapports sont réservés aux administrateurs, superviseurs et au rôle Lecture.');

        $valides = $requete->validate([
            'periode' => ['nullable', 'in:'.implode(',', array_keys(self::PERIODES))],
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d'],
            'agence' => ['nullable', 'string', 'max:255'],
        ]);
        if (! empty($valides['du']) && ! empty($valides['au']) && $valides['au'] < $valides['du']) {
            throw ValidationException::withMessages(['au' => 'La fin de la période doit être après son début.']);
        }

        $aujourdhui = CarbonImmutable::today();
        $periode = $valides['periode'] ?? (empty($valides['du']) && empty($valides['au']) ? 'mois' : null);
        [$du, $au] = match ($periode) {
            'mois' => [$aujourdhui->startOfMonth(), $aujourdhui],
            'mois_precedent' => [$aujourdhui->subMonthNoOverflow()->startOfMonth(), $aujourdhui->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'trimestre' => [$aujourdhui->subMonthsNoOverflow(2)->startOfMonth(), $aujourdhui],
            'annee' => [$aujourdhui->startOfYear(), $aujourdhui],
            default => [
                isset($valides['du']) ? CarbonImmutable::createFromFormat('!Y-m-d', $valides['du']) : $aujourdhui->startOfMonth(),
                isset($valides['au']) ? CarbonImmutable::createFromFormat('!Y-m-d', $valides['au']) : $aujourdhui,
            ],
        };

        // Agence : seulement parmi celles que la personne peut voir (un superviseur reste dans la sienne)
        $agence = $valides['agence'] ?? null;
        if ($agence !== null && ! in_array($agence, $contexte->agencesVisibles(), true)) {
            $agence = null;
        }

        return [$du, $au, $agence, $periode];
    }
}
