@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Promesse')
@use('App\Http\Controllers\PromessesController')

@php
    $nb = fn (string $s) => (int) ($decidees[$s]->nombre ?? 0);
    $totalDecidees = $nb(Promesse::TENUE) + $nb(Promesse::TENUE_PARTIE) + $nb(Promesse::ROMPUE);
    $taux = $totalDecidees ? (int) round(100 * $nb(Promesse::TENUE) / $totalDecidees) : null;
    $promis = (int) $decidees->sum('promis');
    $paye = (int) $decidees->sum('paye');
@endphp

@section('titre', 'Promesses')

@push('styles')
<style>
    .onglets-page { display: flex; gap: 20px; border-bottom: 1px solid var(--bordure); margin-bottom: 14px; overflow-x: auto; }
    .onglets-page a { padding: 10px 0; color: var(--texte); font-weight: 500; white-space: nowrap; }
    .onglets-page a:hover { text-decoration: none; color: var(--encre); }
    .onglets-page a.actif { color: var(--primaire); font-weight: 600; box-shadow: inset 0 -2px 0 var(--primaire); }
    .onglets-page .compte { color: var(--secondaire); font-weight: 400; margin-left: 4px; }
    .disposition { display: grid; grid-template-columns: minmax(0, 1fr) 260px; gap: 16px; align-items: start; }
    .promesse { display: flex; align-items: center; gap: 12px; background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 10px 14px; margin-bottom: 8px; }
    .promesse .qui { flex: 1; min-width: 0; }
    .promesse .qui a { color: var(--encre); }
    .jauge { height: 8px; border-radius: 4px; background: #fee2e2; overflow: hidden; margin: 10px 0 6px; }
    .jauge span { display: block; height: 100%; background: var(--succes); }
    @media (max-width: 860px) { .disposition { grid-template-columns: 1fr; } .promesse { flex-wrap: wrap; } }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>Promesses de paiement</h1>
            <p class="sous-titre">Une promesse est tenue si le montant promis est payé au plus tard {{ $tolerance }} jours après la date promise. Statuts mis à jour à chaque paiement, à chaque import et chaque matin.</p>
        </div>
    </div>

    <nav class="onglets-page" aria-label="Promesses">
        @foreach (PromessesController::ONGLETS as $code => $libelle)
            <a href="{{ route('promesses', ['onglet' => $code]) }}" @class(['actif' => $onglet === $code])>{{ $libelle }}<span class="compte">{{ $compteurs[$code] }}</span></a>
        @endforeach
    </nav>

    <div class="disposition">
        <div>
            @forelse ($promesses as $p)
                @php [$fond, $texte] = $p->couleurs(); $d = $p->dossier; @endphp
                <div class="promesse">
                    <div class="qui">
                        <a href="{{ route('dossiers.show', $d) }}"><strong>{{ $d->debiteur->nom }}</strong></a>
                        <div class="discret">Prêt {{ $d->numero_pret }} · {{ $d->agence }}@if ($d->agent_nom) · agent {{ $d->agent_nom }}@endif</div>
                    </div>
                    <div class="nombre" style="min-width:110px">
                        <strong style="color:var(--encre)">{{ Format::ariary($p->montant) }}</strong>
                        @if ($p->montant_paye > 0 && $p->statut !== Promesse::TENUE)
                            <div class="discret">payé {{ Format::ariary((int) $p->montant_paye) }}</div>
                        @endif
                    </div>
                    <div style="min-width:90px">le {{ Format::date($p->echeance) }}</div>
                    <span class="badge" style="background:{{ $fond }};color:{{ $texte }}">{{ $p->etat() }}</span>
                </div>
            @empty
                <div class="carte" style="text-align:center;padding:32px">
                    <p style="margin:0" class="discret">
                        @switch($onglet)
                            @case('aujourdhui') Aucune promesse n'arrive à échéance aujourd'hui. @break
                            @case('a_venir') Aucune promesse à venir. @break
                            @case('en_retard') Aucune promesse en retard : leur délai de {{ $tolerance }} jours court encore ou elles sont réglées. @break
                            @case('tenues') Aucune promesse tenue pour l'instant. @break
                            @default Aucune promesse rompue.
                        @endswitch
                    </p>
                </div>
            @endforelse

            @if ($promesses->hasPages())
                <div class="pagination">
                    @if ($promesses->previousPageUrl())<a class="bouton secondaire petit" href="{{ $promesses->previousPageUrl() }}">← Précédentes</a>@endif
                    @if ($promesses->nextPageUrl())<a class="bouton secondaire petit" href="{{ $promesses->nextPageUrl() }}">Suivantes →</a>@endif
                </div>
            @endif
        </div>

        <aside class="carte">
            <h2>Promesses de {{ $mois->translatedFormat('F') }}</h2>
            @if ($totalDecidees === 0)
                <p class="discret" style="margin:0">Aucune promesse arrivée à son terme ce mois-ci.</p>
            @else
                <div style="font-size:30px;font-weight:700;color:var(--encre)">{{ $taux }} %</div>
                <div class="discret">de promesses tenues</div>
                <div class="jauge" role="img" aria-label="{{ $taux }} % de promesses tenues"><span style="width:{{ $taux }}%"></span></div>
                <dl style="display:grid;grid-template-columns:1fr auto;gap:6px;margin:12px 0 0">
                    <dt class="discret">Tenues</dt><dd style="margin:0;text-align:right">{{ $nb(Promesse::TENUE) }}</dd>
                    <dt class="discret">Tenues en partie</dt><dd style="margin:0;text-align:right">{{ $nb(Promesse::TENUE_PARTIE) }}</dd>
                    <dt class="discret">Rompues</dt><dd style="margin:0;text-align:right">{{ $nb(Promesse::ROMPUE) }}</dd>
                    <dt class="discret">Montant promis</dt><dd style="margin:0;text-align:right">{{ Format::ariary($promis) }}</dd>
                    <dt class="discret">Montant payé</dt><dd style="margin:0;text-align:right;color:var(--succes)">{{ Format::ariary($paye) }}</dd>
                </dl>
            @endif
        </aside>
    </div>
@endsection
