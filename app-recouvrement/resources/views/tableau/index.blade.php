@extends('layouts.outil')
@use('App\Support\Format')

@section('titre', 'Tableau de bord')

@push('styles')
<style>
    .tdb-kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
    .tdb-kpi { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 14px 16px; color: var(--texte); font-weight: 400; display: block; }
    a.tdb-kpi:hover { border-color: #cbd5e1; text-decoration: none; }
    .tdb-kpi .libelle { font-size: 12px; color: var(--secondaire); }
    .tdb-kpi .valeur { display: block; margin-top: 4px; font-size: 22px; font-weight: 700; color: var(--encre); font-variant-numeric: tabular-nums; }
    .tdb-kpi .detail { display: block; margin-top: 2px; font-size: 12px; color: var(--secondaire); }
    .tdb-kpi.alerte-par { border-color: #fecaca; background: #fff7f7; }
    .tdb-kpi.alerte-par .valeur { color: var(--danger); }
    .tdb-grille { display: grid; grid-template-columns: 3fr 2fr; gap: 16px; margin-bottom: 16px; }
    .tranche { display: grid; grid-template-columns: 120px 1fr 130px; gap: 12px; align-items: center; padding: 7px 0; color: var(--texte); font-weight: 400; }
    a.tranche:hover { text-decoration: none; background: #fafafa; }
    .tranche .nom { display: flex; align-items: center; gap: 8px; font-size: 13px; }
    .barre { height: 12px; border-radius: 6px; background: #f1f5f9; overflow: hidden; }
    .barre i { display: block; height: 100%; border-radius: 6px; }
    .tranche .chiffres { text-align: right; font-variant-numeric: tabular-nums; font-size: 13px; color: var(--encre); }
    .tranche .chiffres small { display: block; color: var(--secondaire); font-size: 11px; }
    .a-faire { list-style: none; margin: 0; padding: 0; }
    .a-faire li + li { border-top: 1px solid #f1f5f9; }
    .a-faire a, .a-faire span.vide { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 2px; color: var(--texte); font-weight: 400; }
    .a-faire a:hover { text-decoration: none; color: var(--encre); }
    .a-faire .compte { min-width: 34px; text-align: center; padding: 2px 9px; border-radius: 999px; font-weight: 700; font-size: 12px; background: var(--outil-clair); color: var(--outil-fonce); font-variant-numeric: tabular-nums; }
    .a-faire .compte.zero { background: #f1f5f9; color: var(--secondaire); }
    .a-faire .compte.urgent { background: var(--danger-clair); color: var(--danger); }
    .note { margin-top: 10px; font-size: 12px; color: var(--secondaire); }
    @media (max-width: 1000px) { .tdb-kpis { grid-template-columns: repeat(2, 1fr); } .tdb-grille { grid-template-columns: 1fr; } }
    @media (max-width: 560px) {
        .tdb-kpi .valeur { font-size: 18px; }
        .tranche { grid-template-columns: 84px 1fr auto; gap: 8px; }
        .tranche .nom { font-size: 12px; white-space: nowrap; }
        .tranche .chiffres small { white-space: nowrap; }
    }
</style>
@endpush

@section('contenu')
    @php
        $d = $donnees;
        $import = $d['dernierImport'];
        $importAncien = $import && $import['le']->lt(now()->subDays(7));
        $recupere = $d['recupere']['paiements'] + $d['recupere']['sortis'];
        $lignesAFaire = [
            'promesses_jour' => ['Promesses à vérifier aujourd’hui', route('promesses', ['onglet' => 'aujourdhui']), false],
            'promesses_retard' => ['Promesses dont la date est passée', route('promesses', ['onglet' => 'en_retard']), true],
            'echeances_jour' => ['Échéances à encaisser aujourd’hui', route('echeances'), false],
            'echeances_semaine' => ['Échéances des 7 prochains jours : prévenir les clients', route('echeances', ['onglet' => 'semaine']), false],
            'jamais_relances' => ['Dossiers jamais relancés', route('impayes', ['jamais_relance' => 1]), false],
            'sans_action' => ['Sans action depuis '.$contexte->parametre('file_sans_action_jours').' jours', route('impayes', ['sans_action' => $contexte->parametre('file_sans_action_jours'), 'tri' => 'action']), false],
            'non_affectes' => ['Dossiers sans agent', route('impayes', ['agent' => 'aucun']), false],
            'a_signaler' => ['Plus de '.\App\Services\TableauDeBord::SEUIL_SIGNALEMENT.' jours de retard : '.($contexte->estAgent() ? 'à signaler à votre superviseur' : 'décision du superviseur'), route('impayes', ['jours_min' => \App\Services\TableauDeBord::SEUIL_SIGNALEMENT, 'tri' => 'retard']), true],
        ];
    @endphp

    <div class="titre-page">
        <div>
            <h1>Tableau de bord</h1>
            <p class="sous-titre">
                @if ($contexte->estAgent())
                    Vos dossiers
                @elseif ($contexte->estSuperviseur() && $contexte->agence)
                    Agence {{ $contexte->agence }}
                @else
                    Dossiers de {{ $contexte->nomOrganisation }}
                @endif
                · {{ Format::date(now()) }}
            </p>
        </div>
        <p class="discret" style="margin:0">
            @if ($import)
                Dernier import : {{ Format::dateHeure($import['le']) }}
            @elseif ($contexte->peutImporter())
                <a href="{{ route('imports.index') }}">Importer l’état des impayés</a>
            @endif
        </p>
    </div>

    @if ($importAncien)
        <div class="alerte attention">
            Le dernier import date du {{ Format::date($import['le']) }} : les montants et les jours de retard ne reflètent peut-être plus la situation.
            @if ($contexte->peutImporter()) <a href="{{ route('imports.index') }}">Importer l’état du jour</a> @endif
        </div>
    @elseif (! $import && $d['encours']['nombre'] === 0)
        <div class="alerte info">
            Aucun dossier pour l’instant.
            @if ($contexte->peutImporter())
                Importez l’état des impayés de votre logiciel bancaire pour commencer.
            @else
                Les dossiers apparaîtront après le premier import de l’état des impayés.
            @endif
        </div>
    @endif

    <div class="tdb-kpis">
        <a class="tdb-kpi" href="{{ route('impayes') }}">
            <span class="libelle">Impayé en cours</span>
            <span class="valeur">{{ Format::ariary($d['encours']['montant']) }}</span>
            <span class="detail">{{ Format::nombre($d['encours']['nombre']) }} dossier{{ $d['encours']['nombre'] > 1 ? 's' : '' }}</span>
        </a>
        @foreach ([30 => $d['par30'], 90 => $d['par90']] as $jours => $par)
            <a @class(['tdb-kpi', 'alerte-par' => $par !== null && $par >= ($jours === 30 ? 50 : 25)]) href="{{ route('impayes', ['jours_min' => $jours, 'tri' => 'retard']) }}"
               title="Part de l’impayé en retard de plus de {{ $jours }} jours">
                <span class="libelle">PAR {{ $jours }}</span>
                <span class="valeur">{{ $par === null ? '—' : str_replace('.', ',', (string) $par).' %' }}</span>
                <span class="detail">impayé à plus de {{ $jours }} jours</span>
            </a>
        @endforeach
        <div class="tdb-kpi">
            <span class="libelle">Récupéré ce mois-ci</span>
            <span class="valeur">{{ Format::ariary($recupere) }}</span>
            <span class="detail">
                {{ Format::nombre($d['recupere']['nombrePaiements']) }} paiement{{ $d['recupere']['nombrePaiements'] > 1 ? 's' : '' }}
                @if ($d['recupere']['nombreSortis'] > 0)
                    · {{ Format::nombre($d['recupere']['nombreSortis']) }} prêt{{ $d['recupere']['nombreSortis'] > 1 ? 's' : '' }} régularisé{{ $d['recupere']['nombreSortis'] > 1 ? 's' : '' }} ({{ Format::ariary($d['recupere']['sortis']) }})
                @endif
            </span>
        </div>
    </div>

    <div class="tdb-grille">
        <section class="carte">
            <h2>Répartition par tranche de retard</h2>
            @if ($d['encours']['nombre'] === 0)
                <p class="discret">Aucun dossier en cours.</p>
            @else
                @foreach ($d['tranches'] as $code => $t)
                    <a class="tranche" href="{{ route('impayes', ['tranche' => $code]) }}" title="Voir les dossiers : {{ $t['libelle'] }}">
                        <span class="nom"><i class="pastille" style="background:{{ $t['couleur'] }}"></i>{{ $t['libelle'] }}</span>
                        <span class="barre" role="img" aria-label="{{ str_replace('.', ',', (string) $t['part']) }} % de l’impayé"><i style="width:{{ max($t['part'], $t['nombre'] ? 1 : 0) }}%;background:{{ $t['couleur'] }}"></i></span>
                        <span class="chiffres">{{ Format::ariary($t['montant']) }}<small>{{ Format::nombre($t['nombre']) }} dossier{{ $t['nombre'] > 1 ? 's' : '' }} · {{ str_replace('.', ',', (string) $t['part']) }} %</small></span>
                    </a>
                @endforeach
            @endif
            <p class="note">PAR calculé sur l’impayé : l’outil reçoit l’état des impayés, pas tout le portefeuille de prêts.</p>
        </section>

        <section class="carte">
            <h2>À faire aujourd’hui</h2>
            <ul class="a-faire">
                @foreach ($lignesAFaire as $code => [$libelle, $lien, $urgent])
                    @continue(! array_key_exists($code, $d['aFaire']))
                    @php $n = $d['aFaire'][$code]; @endphp
                    <li>
                        @if ($n > 0)
                            <a href="{{ $lien }}"><span>{{ $libelle }}</span><span @class(['compte', 'urgent' => $urgent])>{{ Format::nombre($n) }}</span></a>
                        @else
                            <span class="vide"><span class="discret" style="font-size:14px">{{ $libelle }}</span><span class="compte zero">0</span></span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @php $p = $d['promesses']; @endphp
            <p class="note">
                Promesses ce mois-ci :
                @if ($p['taux'] === null)
                    aucune arrivée à échéance.
                @else
                    <strong style="color:var(--encre)">{{ $p['taux'] }} % tenues</strong>
                    ({{ $p['tenues'] }} tenue{{ $p['tenues'] > 1 ? 's' : '' }}, {{ $p['partielles'] }} en partie, {{ $p['rompues'] }} rompue{{ $p['rompues'] > 1 ? 's' : '' }}).
                @endif
            </p>
        </section>
    </div>

    @if (count($d['parAgence']) > 1)
        <section class="carte" style="padding:0">
            <h2 style="padding:16px 20px 0">Par agence</h2>
            <table class="tableau">
                <thead><tr><th>Agence</th><th class="nombre">Dossiers</th><th class="nombre">Impayé</th><th class="nombre">PAR 30</th></tr></thead>
                <tbody>
                    @foreach ($d['parAgence'] as $a)
                        <tr>
                            <td><a href="{{ route('impayes', ['agence' => $a['agence']]) }}">{{ $a['agence'] }}</a></td>
                            <td class="nombre">{{ Format::nombre($a['nombre']) }}</td>
                            <td class="nombre">{{ Format::ariary($a['montant']) }}</td>
                            <td class="nombre">{{ str_replace('.', ',', (string) $a['par30']) }} %</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
@endsection
