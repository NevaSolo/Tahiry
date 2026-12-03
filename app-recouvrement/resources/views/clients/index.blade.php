@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')
@use('App\Http\Controllers\ClientController')

@section('titre', 'Clients')

@push('styles')
<style>
    .kpis { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 16px; }
    .kpi { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 12px 14px; color: var(--texte); font-weight: 400; }
    .kpi strong { display: block; font-size: 19px; color: var(--encre); margin-top: 2px; font-variant-numeric: tabular-nums; }
    .kpi span { font-size: 12px; color: var(--secondaire); }
    a.kpi:hover { border-color: #cbd5e1; text-decoration: none; }
    a.kpi.choisi { border-color: var(--outil); box-shadow: 0 0 0 1px var(--outil); }
    .filtres { display: grid; grid-template-columns: 2fr repeat(3, 1fr) auto; gap: 10px; align-items: end; padding: 14px; margin-bottom: 14px; }
    .client strong { color: var(--encre); display: block; }
    .client .discret { display: block; }
    .client-ligne { display: flex; gap: 10px; align-items: center; }
    .note { margin-top: 12px; font-size: 12px; color: var(--secondaire); }
    @media (max-width: 1000px) { .filtres { grid-template-columns: 1fr 1fr; } }
    @media (max-width: 860px) {
        .kpis { grid-template-columns: 1fr 1fr; gap: 8px; }
        .kpi strong { font-size: 16px; }
        .filtres { grid-template-columns: 1fr; }
        .tableau td { padding: 10px 8px; }
    }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>Clients</h1>
            <p class="sous-titre">
                @if ($contexte->estAgent())
                    Les clients de vos dossiers.
                @elseif ($contexte->estSuperviseur() && $contexte->agence)
                    Clients de l'agence {{ $contexte->agence }}.
                @else
                    Clients de {{ $contexte->nomOrganisation }}.
                @endif
            </p>
        </div>
        <div class="actions">
            <a class="bouton secondaire" href="{{ route('clients.export', request()->query()) }}">Exporter (Excel)</a>
            @if ($contexte->peutAgir())
                <a class="bouton outil" href="{{ route('prets.create') }}">+ Nouveau prêt</a>
            @endif
        </div>
    </div>

    <div class="kpis">
        <a class="kpi @if ($filtres['situation'] === 'tous') choisi @endif" href="{{ route('clients', request()->except(['situation', 'page'])) }}">
            <span>Clients</span><strong>{{ Format::nombre((int) $totaux->clients) }}</strong>
        </a>
        <a class="kpi @if ($filtres['situation'] === 'en_retard') choisi @endif" href="{{ route('clients', array_merge(request()->except('page'), ['situation' => 'en_retard'])) }}">
            <span>Avec un impayé en cours</span><strong>{{ Format::nombre((int) $totaux->en_retard) }}</strong>
        </a>
        <div class="kpi"><span>Impayé en cours</span><strong>{{ Format::ariary((int) $totaux->impaye) }}</strong></div>
    </div>

    <form method="GET" action="{{ route('clients') }}" class="carte filtres" role="search">
        <div class="champ">
            <label for="q">Rechercher</label>
            <input type="search" id="q" name="q" value="{{ $filtres['q'] }}" placeholder="Nom, n° client, téléphone, n° de prêt">
        </div>
        <div class="champ">
            <label for="situation">Situation</label>
            <select id="situation" name="situation">
                @foreach ($situations as $code => $libelle)
                    <option value="{{ $code }}" @selected($filtres['situation'] === $code)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="champ">
            <label for="agence">Agence</label>
            <select id="agence" name="agence" @disabled(count($contexte->agencesVisibles()) < 2)>
                <option value="">Toutes</option>
                @foreach ($contexte->agencesVisibles() as $agence)
                    <option @selected($filtres['agence'] === $agence)>{{ $agence }}</option>
                @endforeach
            </select>
        </div>
        <div class="champ">
            <label for="tri">Trier par</label>
            <select id="tri" name="tri">
                @foreach ($tris as $code => $libelle)
                    <option value="{{ $code }}" @selected($filtres['tri'] === $code)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <button class="bouton" type="submit">Filtrer</button>
        @if ($filtreActif)
            <div style="grid-column:1/-1;font-size:13px"><a href="{{ route('clients') }}">Effacer les filtres</a></div>
        @endif
    </form>

    <div class="carte" style="padding:0;overflow-x:auto">
        @if ($clients->isEmpty())
            <div style="padding:40px;text-align:center">
                <p style="margin:0">{{ $filtreActif ? 'Aucun client ne correspond à ces filtres.' : 'Aucun client pour l’instant : les clients apparaissent avec leurs prêts, après l’import de l’état des impayés ou la saisie d’un dossier.' }}</p>
            </div>
        @else
            <table class="tableau">
                <thead>
                <tr>
                    <th>Client</th>
                    <th class="nombre cache-mobile">Prêts</th>
                    <th class="nombre" title="Impayé en cours, tous prêts confondus">Impayé</th>
                    <th title="Plus grand retard parmi ses prêts en cours">Retard</th>
                    <th class="cache-mobile">Dernière action</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($clients as $c)
                    <tr>
                        <td class="client"><div class="client-ligne"><x-photo :debiteur="$c" :taille="32" /><div>
                            <a href="{{ route('clients.show', $c) }}"><strong>{{ $c->nom }}</strong></a>
                            <span class="discret">Client {{ $c->numero_client }}@if ($c->telephone) · {{ $c->telephone }}@endif</span>
                            <span class="discret seul-mobile">{{ $c->prets }} prêt{{ $c->prets > 1 ? 's' : '' }}@if ($c->regularises > 0) · {{ $c->regularises }} régularisé{{ $c->regularises > 1 ? 's' : '' }}@endif</span>
                        </div></div></td>
                        <td class="nombre cache-mobile">
                            {{ $c->prets }}
                            <span class="discret" style="display:block">
                                @if ($c->en_cours > 0){{ $c->en_cours }} en cours @endif
                                @if ($c->en_cours > 0 && $c->a_jour > 0)· @endif
                                @if ($c->a_jour > 0){{ $c->a_jour }} à jour @endif
                                @if (($c->en_cours > 0 || $c->a_jour > 0) && $c->regularises > 0)· @endif
                                @if ($c->regularises > 0){{ $c->regularises }} terminé{{ $c->regularises > 1 ? 's' : '' }}@endif
                            </span>
                        </td>
                        <td class="nombre">
                            @if ($c->en_cours > 0)
                                <strong style="color:var(--encre)">{{ Format::ariary((int) $c->impaye) }}</strong>
                            @else
                                <span class="badge vert">À jour</span>
                            @endif
                        </td>
                        <td>
                            @if ($c->plus_ancien)
                                @php $j = ClientController::jours($c->plus_ancien); [$libelleTranche, $couleur] = Dossier::libelleTranche($j); @endphp
                                <span class="badge" title="{{ $libelleTranche }}"><i class="pastille" style="background:{{ $couleur }}"></i>{{ $j }} j</span>
                            @else
                                <span class="discret">—</span>
                            @endif
                        </td>
                        <td class="discret cache-mobile">{{ $c->derniere_action ? \Carbon\CarbonImmutable::parse($c->derniere_action)->diffForHumans() : 'Aucune' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @if ($clients->hasPages())
        <div class="pagination">
            <span class="discret" style="margin-right:auto;align-self:center">{{ $clients->firstItem() }}–{{ $clients->lastItem() }} sur {{ Format::nombre($clients->total()) }}</span>
            @if ($clients->previousPageUrl())<a class="bouton secondaire petit" href="{{ $clients->previousPageUrl() }}">← Précédents</a>@endif
            @if ($clients->nextPageUrl())<a class="bouton secondaire petit" href="{{ $clients->nextPageUrl() }}">Suivants →</a>@endif
        </div>
    @endif

    <p class="note">L’outil reçoit l’état des impayés de la banque : un client y figure dès qu’il a eu un prêt en retard (ou un dossier saisi à la main). Ses prêts régularisés restent visibles ici, comme les prêts enregistrés avec un échéancier, même à jour.</p>
@endsection
