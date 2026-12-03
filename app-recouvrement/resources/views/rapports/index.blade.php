@extends('layouts.outil')
@use('App\Support\Format')

@section('titre', 'Rapports')

@push('styles')
<style>
    .rp-periodes { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
    .rp-periodes a { padding: 6px 12px; border: 1px solid var(--bordure); border-radius: 999px; background: #fff; font-size: 13px; font-weight: 500; color: var(--texte); }
    .rp-periodes a:hover { text-decoration: none; border-color: #cbd5e1; }
    .rp-periodes a.actif { border-color: var(--primaire); background: var(--primaire-clair); color: #134e4a; font-weight: 600; }
    .rp-filtres { display: grid; grid-template-columns: repeat(3, minmax(0, 200px)) auto; gap: 10px; align-items: end; padding: 14px; margin-bottom: 16px; }
    .rp-kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
    .rp-kpi { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 14px 16px; }
    .rp-kpi .libelle { font-size: 12px; color: var(--secondaire); }
    .rp-kpi .valeur { display: block; margin-top: 4px; font-size: 22px; font-weight: 700; color: var(--encre); font-variant-numeric: tabular-nums; }
    .rp-kpi .detail { display: block; margin-top: 2px; font-size: 12px; color: var(--secondaire); }
    .rp-grille { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
    .rp-barre { display: grid; grid-template-columns: 130px 1fr auto; gap: 4px 12px; align-items: center; padding: 6px 0; }
    .rp-barre .nom { font-size: 13px; font-weight: 600; color: var(--encre); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .rp-barre .piste { height: 12px; border-radius: 6px; background: #f1f5f9; overflow: hidden; }
    .rp-barre .piste i { display: block; height: 100%; border-radius: 6px; background: var(--primaire); }
    .rp-barre .montant { font-size: 13px; font-weight: 600; color: var(--encre); text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .rp-barre .sous { grid-column: 2 / -1; font-size: 11px; color: var(--secondaire); margin-top: -2px; }
    .rp-graphe svg { width: 100%; height: auto; display: block; }
    .rp-graphe .axe { font-size: 10px; fill: #64748b; }
    .rp-legende { display: flex; gap: 16px; font-size: 12px; margin-top: 6px; }
    .rp-legende span { display: inline-flex; align-items: center; gap: 6px; }
    .rp-defile { overflow-x: auto; }
    .rp-defile .tableau td, .rp-defile .tableau th { white-space: nowrap; }
    .rp-defile tfoot td { font-weight: 700; color: var(--encre); border-top: 1px solid var(--bordure); background: #f8fafc; }
    .note { margin-top: 10px; font-size: 12px; color: var(--secondaire); }
    details.chiffres { margin-top: 10px; font-size: 13px; }
    details.chiffres summary { cursor: pointer; color: var(--primaire); font-weight: 600; font-size: 12px; }
    details.chiffres table { margin-top: 8px; }
    @media (max-width: 1000px) { .rp-kpis { grid-template-columns: repeat(2, 1fr); } .rp-grille { grid-template-columns: 1fr; } }
    @media (max-width: 860px) {
        .rp-filtres { grid-template-columns: 1fr 1fr; }
        .rp-filtres .bouton { grid-column: 1 / -1; justify-content: center; }
        .rp-kpi .valeur { font-size: 18px; }
        .rp-barre { grid-template-columns: 90px 1fr auto; }
    }
</style>
@endpush

@section('contenu')
    @php
        $d = $donnees;
        $t = $d['total'];
        $pct = fn ($v) => $v === null ? '—' : str_replace('.', ',', (string) $v).' %';
        $pluriel = fn (int $n, string $mot) => Format::nombre($n).' '.$mot.($n > 1 ? 's' : '');
        $parametres = array_filter(['periode' => $periode, 'du' => $periode ? null : $d['du']->format('Y-m-d'), 'au' => $periode ? null : $d['au']->format('Y-m-d'), 'agence' => $d['agence']]);
        $agences = $contexte->agencesVisibles();
        $perimetre = $d['agence'] ?: ($contexte->estSuperviseur() && $contexte->agence ? 'agence '.$contexte->agence : 'toutes les agences');
        $agentsRecupere = array_values(array_filter($d['parAgent'], fn ($l) => $l['recupere'] > 0));
        $maxRecupere = max([1, ...array_column($agentsRecupere, 'recupere')]);
    @endphp

    <div class="titre-page">
        <div>
            <h1>Rapports</h1>
            <p class="sous-titre">Période du {{ Format::date($d['du']) }} au {{ Format::date($d['au']) }} · {{ $perimetre }}</p>
        </div>
        <div class="actions">
            <a class="bouton secondaire" href="{{ route('rapports.export', $parametres) }}">Exporter (Excel)</a>
        </div>
    </div>

    <nav class="rp-periodes" aria-label="Période">
        @foreach ($periodes as $code => $libelle)
            <a href="{{ route('rapports', array_filter(['periode' => $code, 'agence' => $d['agence']])) }}" @class(['actif' => $periode === $code])>{{ $libelle }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('rapports') }}" class="carte rp-filtres">
        <div class="champ">
            <label for="du">Du</label>
            <input type="date" id="du" name="du" value="{{ $d['du']->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
        </div>
        <div class="champ">
            <label for="au">Au</label>
            <input type="date" id="au" name="au" value="{{ $d['au']->format('Y-m-d') }}" required @class(['invalide' => $errors->has('au')])>
            @error('au')<span class="message-erreur">{{ $message }}</span>@enderror
        </div>
        <div class="champ">
            <label for="agence">Agence</label>
            <select id="agence" name="agence" @disabled(count($agences) < 2)>
                <option value="">Toutes</option>
                @foreach ($agences as $agence)
                    <option @selected($d['agence'] === $agence)>{{ $agence }}</option>
                @endforeach
            </select>
        </div>
        <button class="bouton" type="submit">Afficher</button>
    </form>

    <div class="rp-kpis">
        <div class="rp-kpi">
            <span class="libelle">Récupéré sur la période</span>
            <span class="valeur">{{ Format::ariary($t['recupere']) }}</span>
            <span class="detail">
                {{ $pluriel($t['nombrePaiements'], 'paiement') }} ({{ Format::ariary($t['paiements']) }})
                @if ($t['nombreSortis'] > 0) · {{ $pluriel($t['nombreSortis'], 'prêt') }} sorti{{ $t['nombreSortis'] > 1 ? 's' : '' }} ({{ Format::ariary($t['sortis']) }}) @endif
            </span>
        </div>
        <div class="rp-kpi">
            <span class="libelle">Relances</span>
            <span class="valeur">{{ Format::nombre($t['relances']) }}</span>
            <span class="detail">{{ $pluriel($t['lettres'], 'lettre') }} imprimée{{ $t['lettres'] > 1 ? 's' : '' }}</span>
        </div>
        <div class="rp-kpi">
            <span class="libelle">Promesses tenues</span>
            <span class="valeur">{{ $t['taux'] === null ? '—' : $t['taux'].' %' }}</span>
            <span class="detail">
                @if ($t['taux'] === null)
                    aucune promesse arrivée à échéance
                @else
                    {{ $t['tenues'] }} tenue{{ $t['tenues'] > 1 ? 's' : '' }}, {{ $t['partielles'] }} en partie, {{ $t['rompues'] }} rompue{{ $t['rompues'] > 1 ? 's' : '' }}
                @endif
            </span>
        </div>
        <div class="rp-kpi">
            <span class="libelle">PAR 30 aujourd’hui</span>
            <span class="valeur">{{ $pct($t['par30']) }}</span>
            <span class="detail">PAR 90 : {{ $pct($t['par90']) }} · impayé {{ Format::ariary($t['montant']) }}</span>
        </div>
    </div>

    <div class="rp-grille">
        <section class="carte">
            <h2>Montant récupéré par agent</h2>
            @forelse (array_slice($agentsRecupere, 0, 8) as $a)
                <div class="rp-barre">
                    <span class="nom" title="{{ $a['nom'] }}">{{ $a['nom'] }}</span>
                    <span class="piste" role="img" aria-label="{{ Format::ariary($a['recupere']) }}"><i style="width:{{ max(2, round($a['recupere'] / $maxRecupere * 100)) }}%"></i></span>
                    <span class="montant">{{ Format::ariary($a['recupere']) }}</span>
                    <span class="sous">{{ $pluriel($a['relances'], 'relance') }} · {{ $a['taux'] === null ? 'aucune promesse échue' : $a['taux'].' % de promesses tenues' }}</span>
                </div>
            @empty
                <p class="discret">Aucun montant récupéré sur la période.</p>
            @endforelse
            @if (count($agentsRecupere) > 8)
                <p class="note">Les {{ count($agentsRecupere) }} personnes figurent dans le tableau ci-dessous.</p>
            @endif
        </section>

        <section class="carte rp-graphe">
            <h2>Évolution du PAR 30 et du PAR 90</h2>
            @php $points = array_values(array_filter($d['evolutionPar'], fn ($e) => $e['par30'] !== null)); @endphp
            @if (count($points) === 0)
                <p class="discret">Pas encore d’import validé : l’évolution apparaîtra après le premier import de l’état des impayés.</p>
            @else
                @php
                    $L = 560; $H = 220; $g = 40; $dr = 14; $h = 16; $b = 30;
                    $maxPar = max(20, (int) ceil(max(array_column($points, 'par30')) / 20) * 20); // paliers de 5 %
                    $n = count($points);
                    $x = fn (int $i) => $n === 1 ? ($g + $L - $dr) / 2 : $g + $i * ($L - $g - $dr) / ($n - 1);
                    $y = fn (float $v) => $h + ($H - $h - $b) * (1 - $v / $maxPar);
                    $ligne = fn (string $cle) => collect($points)->map(fn ($p, $i) => round($x($i), 1).','.round($y($p[$cle]), 1))->join(' ');
                    $pas = max(1, (int) ceil($n / 6));
                @endphp
                <svg viewBox="0 0 {{ $L }} {{ $H }}" role="img" aria-label="Évolution du PAR 30 et du PAR 90 sur les {{ $n }} derniers imports">
                    @for ($k = 0; $k <= 4; $k++)
                        @php $v = $maxPar * $k / 4; @endphp
                        <line x1="{{ $g }}" x2="{{ $L - $dr }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}" stroke="#e2e8f0" stroke-width="1"/>
                        <text class="axe" x="{{ $g - 6 }}" y="{{ $y($v) + 3 }}" text-anchor="end">{{ str_replace('.', ',', (string) round($v, 1)) }} %</text>
                    @endfor
                    @foreach ($points as $i => $p)
                        @if ($i % $pas === 0 || $i === $n - 1)
                            <text class="axe" x="{{ $x($i) }}" y="{{ $H - 10 }}" text-anchor="middle">{{ $p['le']->format('d/m') }}</text>
                        @endif
                    @endforeach
                    @foreach (['par30' => '#f59e0b', 'par90' => '#dc2626'] as $cle => $couleur)
                        @if ($n > 1)
                            <polyline points="{{ $ligne($cle) }}" fill="none" stroke="{{ $couleur }}" stroke-width="2.2" stroke-linejoin="round"/>
                        @endif
                        @foreach ($points as $i => $p)
                            <circle cx="{{ round($x($i), 1) }}" cy="{{ round($y($p[$cle]), 1) }}" r="3.5" fill="{{ $couleur }}"><title>{{ strtoupper(str_replace('par', 'PAR ', $cle)) }} au {{ Format::date($p['le']) }} : {{ $pct($p[$cle]) }}</title></circle>
                        @endforeach
                    @endforeach
                </svg>
                <div class="rp-legende">
                    <span><i class="pastille" style="background:#f59e0b"></i>PAR 30</span>
                    <span><i class="pastille" style="background:#dc2626"></i>PAR 90</span>
                </div>
                <details class="chiffres">
                    <summary>Voir les chiffres</summary>
                    <table class="tableau">
                        <thead><tr><th>Import du</th><th class="nombre">Impayé</th><th class="nombre">PAR 30</th><th class="nombre">PAR 90</th></tr></thead>
                        <tbody>
                            @foreach (array_reverse($points) as $p)
                                <tr>
                                    <td title="{{ $p['fichier'] }}">{{ Format::date($p['le']) }}</td>
                                    <td class="nombre">{{ Format::ariary($p['montant']) }}</td>
                                    <td class="nombre">{{ $pct($p['par30']) }}</td>
                                    <td class="nombre">{{ $pct($p['par90']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
                <p class="note">Situation des dossiers importés à chaque import validé ({{ \App\Services\Rapports::IMPORTS_PAR }} derniers jusqu’à la fin de la période), calculée sur l’impayé.</p>
            @endif
        </section>
    </div>

    @foreach (['parAgent' => ['Par agent', 'Agent'], 'parAgence' => ['Par agence', 'Agence']] as $cle => [$titre, $colonne])
        @continue($cle === 'parAgence' && count($d['parAgence']) < 2)
        <section class="carte" style="padding:0;margin-bottom:16px">
            <h2 style="padding:16px 20px 0">{{ $titre }}</h2>
            @if (count($d[$cle]) === 0)
                <p class="discret" style="padding:0 20px 16px">Aucune activité sur la période.</p>
            @else
                <div class="rp-defile">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>{{ $colonne }}</th>
                                <th class="nombre">Récupéré</th>
                                <th class="nombre">Relances</th>
                                <th class="nombre">Lettres</th>
                                <th class="nombre">Promesses tenues</th>
                                <th class="nombre">Dossiers en cours</th>
                                <th class="nombre">Impayé en cours</th>
                                <th class="nombre">PAR 30</th>
                                <th class="nombre">PAR 90</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($d[$cle] as $l)
                                @php
                                    $filtre = $cle === 'parAgent' ? ['agent' => $l['identifiant'] ?? 'aucun'] : ['agence' => $l['nom']];
                                @endphp
                                <tr>
                                    <td>
                                        @if ($l['nombre'] > 0)
                                            <a href="{{ route('impayes', $filtre) }}">{{ $l['nom'] }}</a>
                                        @else
                                            {{ $l['nom'] }}
                                        @endif
                                    </td>
                                    <td class="nombre" title="{{ $pluriel($l['nombrePaiements'], 'paiement') }}, {{ $pluriel($l['nombreSortis'], 'prêt') }} sorti{{ $l['nombreSortis'] > 1 ? 's' : '' }}">{{ Format::ariary($l['recupere']) }}</td>
                                    <td class="nombre">{{ Format::nombre($l['relances']) }}</td>
                                    <td class="nombre">{{ Format::nombre($l['lettres']) }}</td>
                                    <td class="nombre" title="{{ $l['tenues'] }} tenue(s), {{ $l['partielles'] }} en partie, {{ $l['rompues'] }} rompue(s)">
                                        {{ $l['taux'] === null ? '—' : $l['taux'].' %' }}
                                        @if ($l['taux'] !== null)<span class="discret">({{ $l['tenues'] + $l['partielles'] }}/{{ $l['tenues'] + $l['partielles'] + $l['rompues'] }})</span>@endif
                                    </td>
                                    <td class="nombre">{{ Format::nombre($l['nombre']) }}</td>
                                    <td class="nombre">{{ Format::ariary($l['montant']) }}</td>
                                    <td class="nombre">{{ $pct($l['par30']) }}</td>
                                    <td class="nombre">{{ $pct($l['par90']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total</td>
                                <td class="nombre">{{ Format::ariary($t['recupere']) }}</td>
                                <td class="nombre">{{ Format::nombre($t['relances']) }}</td>
                                <td class="nombre">{{ Format::nombre($t['lettres']) }}</td>
                                <td class="nombre">{{ $t['taux'] === null ? '—' : $t['taux'].' %' }}</td>
                                <td class="nombre">{{ Format::nombre($t['nombre']) }}</td>
                                <td class="nombre">{{ Format::ariary($t['montant']) }}</td>
                                <td class="nombre">{{ $pct($t['par30']) }}</td>
                                <td class="nombre">{{ $pct($t['par90']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </section>
    @endforeach

    <p class="note">
        Récupéré : paiements de la période (saisis ou constatés à l’import, hors paiements annulés) et impayé des prêts sortis de l’état des impayés.
        Relances et lettres sont comptées pour la personne qui les a faites ; récupéré, promesses et dossiers, pour l’agent responsable du dossier.
        Une promesse tenue en partie compte pour moitié. Dossiers, impayé et PAR : situation d’aujourd’hui.
    </p>
@endsection
