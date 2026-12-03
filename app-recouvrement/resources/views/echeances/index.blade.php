@extends('layouts.outil')
@use('App\Support\Format')

@section('titre', __('Échéances'))

@push('styles')
<style>
    .onglets-ech { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
    .onglets-ech a { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 12px 14px; color: var(--texte); font-weight: 400; }
    .onglets-ech a:hover { text-decoration: none; border-color: #cbd5e1; }
    .onglets-ech a.actif { border-color: var(--outil); box-shadow: 0 0 0 1px var(--outil); }
    .onglets-ech a.retard strong { color: var(--danger); }
    .onglets-ech span { display: block; font-size: 12px; color: var(--secondaire); }
    .onglets-ech strong { display: block; font-size: 19px; color: var(--encre); margin-top: 2px; font-variant-numeric: tabular-nums; }
    .filtres { display: flex; gap: 10px; align-items: end; flex-wrap: wrap; padding: 12px 14px; margin-bottom: 14px; }
    .filtres .champ { min-width: 200px; }
    .client-ligne { display: flex; gap: 10px; align-items: center; }
    .client-ligne strong { color: var(--encre); display: block; }
    .quand { font-weight: 600; color: var(--encre); white-space: nowrap; }
    @media (max-width: 860px) {
        .onglets-ech { grid-template-columns: 1fr 1fr; gap: 8px; }
        .onglets-ech strong { font-size: 16px; }
        .tableau td { padding: 10px 8px; }
        .filtres .champ { min-width: 0; flex: 1; }
    }
</style>
@endpush

@section('contenu')
    @php
        $aujourdhui = \Carbon\CarbonImmutable::today();
        $quand = function ($date) use ($aujourdhui) {
            $jours = (int) $aujourdhui->diffInDays($date, false);
            return match (true) {
                $jours === 0 => __('Aujourd’hui'),
                $jours === 1 => __('Demain'),
                $jours > 1 => __('Dans :n jours', ['n' => $jours]),
                default => __('Retard de :n j', ['n' => -$jours]),
            };
        };
    @endphp

    <div class="titre-page">
        <div>
            <h1>{{ __('Échéances') }}</h1>
            <p class="sous-titre">
                {{ $contexte->estAgent()
                    ? __('Mensualités des prêts avec échéancier qui vous sont affectés : prévenez le client avant la date et suivez les encaissements du jour.')
                    : __('Mensualités des prêts avec échéancier : prévenez le client avant la date et suivez les encaissements du jour.') }}
            </p>
        </div>
        @if ($contexte->peutAgir())
            <div class="actions"><a class="bouton outil" href="{{ route('prets.create') }}">{{ __('+ Nouveau prêt') }}</a></div>
        @endif
    </div>

    <nav class="onglets-ech" aria-label="{{ __('Période') }}">
        @foreach ($onglets as $code => $libelle)
            <a href="{{ route('echeances', array_filter(['onglet' => $code] + $filtres)) }}" @class(['actif' => $onglet === $code, 'retard' => $code === 'retard' && $comptes[$code] > 0])>
                <span>{{ __($libelle) }}</span>
                <strong>{{ Format::nombre($comptes[$code]) }}</strong>
                <span>{{ Format::ariary($montants[$code]) }}</span>
            </a>
        @endforeach
    </nav>

    @if (! $contexte->estAgent())
        <form method="GET" action="{{ route('echeances') }}" class="carte filtres">
            <input type="hidden" name="onglet" value="{{ $onglet }}">
            <div class="champ">
                <label for="agent">{{ __('Agent') }}</label>
                <select id="agent" name="agent">
                    <option value="">{{ __('Tous') }}</option>
                    <option value="aucun" @selected($filtres['agent'] === 'aucun')>{{ __('Non affectés') }}</option>
                    @foreach ($agents as $a)
                        <option value="{{ $a->identifiant }}" @selected($filtres['agent'] === $a->identifiant)>{{ $a->nom }}</option>
                    @endforeach
                </select>
            </div>
            <div class="champ">
                <label for="agence">{{ __('Agence') }}</label>
                <select id="agence" name="agence" @disabled(count($contexte->agencesVisibles()) < 2)>
                    <option value="">{{ __('Toutes') }}</option>
                    @foreach ($contexte->agencesVisibles() as $ag)
                        <option @selected($filtres['agence'] === $ag)>{{ $ag }}</option>
                    @endforeach
                </select>
            </div>
            <button class="bouton" type="submit">{{ __('Filtrer') }}</button>
        </form>
    @endif

    <div class="carte" style="padding:0;overflow-x:auto">
        @if ($lignes->isEmpty())
            <div style="padding:40px;text-align:center">
                @if (! $concernee)
                    <p style="margin:0 0 6px;color:var(--encre);font-weight:600">{{ __('Aucun prêt avec échéancier pour l’instant.') }}</p>
                    <p class="discret" style="margin:0">{{ __('Les échéances apparaissent ici dès qu’un prêt est enregistré avec « + Nouveau prêt ».') }}</p>
                @else
                    <p style="margin:0">
                        {{ match ($onglet) {
                            'aujourdhui' => __('Aucune échéance à encaisser aujourd’hui.'),
                            'retard' => __('Aucune échéance en retard.'),
                            default => __('Aucune échéance sur cette période.'),
                        } }}
                    </p>
                @endif
            </div>
        @else
            <table class="tableau">
                <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Client') }}</th>
                    <th class="nombre">{{ __('À payer') }}</th>
                    <th class="cache-mobile">{{ __('Agent') }}</th>
                    <th class="cache-mobile">{{ __('Dernière action') }}</th>
                    <th style="width:48px"></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($lignes as $e)
                    @php $d = $e->dossier; [$etat, $fond, $texte] = $e->etat(); @endphp
                    <tr>
                        <td>
                            <span class="quand">{{ $quand($e->date_echeance) }}</span>
                            <span class="discret" style="display:block">{{ Format::date($e->date_echeance) }} · {{ __('n° :numero/:total', ['numero' => $e->numero, 'total' => $d->duree_mois]) }}</span>
                        </td>
                        <td><div class="client-ligne"><x-photo :debiteur="$d->debiteur" :taille="32" /><div>
                            <a href="{{ route('dossiers.show', [$d, 'onglet' => 'echeancier']) }}"><strong>{{ $d->debiteur->nom }}</strong></a>
                            <span class="discret">{{ __('Prêt :pret', ['pret' => $d->numero_pret]) }}@if ($d->debiteur->telephone) · {{ $d->debiteur->telephone }}@endif</span>
                        </div></div></td>
                        <td class="nombre">
                            <strong style="color:var(--encre)">{{ Format::ariary($e->reste()) }}</strong>
                            @if ($e->payeTotal() > 0 || $e->penalite > 0)
                                <span class="discret" style="display:block">
                                    @if ($e->payeTotal() > 0){{ __('déjà payé :montant', ['montant' => Format::ariary($e->payeTotal())]) }}@endif
                                    @if ($e->penalite > 0) · {{ __('pénalités :montant', ['montant' => Format::ariary((int) $e->penalite)]) }}@endif
                                </span>
                            @endif
                        </td>
                        <td class="cache-mobile">{!! $d->agent_nom ? e($d->agent_nom) : '<span class="discret">'.e(__('Non affecté')).'</span>' !!}</td>
                        <td class="discret cache-mobile">{{ $d->derniere_action_le ? $d->derniere_action_le->diffForHumans() : __('Aucune') }}</td>
                        <td>
                            @if ($d->debiteur->telephone)
                                <a class="bouton-appel" href="tel:{{ preg_replace('/[^0-9+]/', '', $d->debiteur->telephone) }}" aria-label="{{ __('Appeler :nom', ['nom' => $d->debiteur->nom]) }}" title="{{ $d->debiteur->telephone }}">✆</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @if ($lignes->hasPages())
        <div class="pagination">
            <span class="discret" style="margin-right:auto;align-self:center">{{ __(':debut–:fin sur :total', ['debut' => $lignes->firstItem(), 'fin' => $lignes->lastItem(), 'total' => Format::nombre($lignes->total())]) }}</span>
            @if ($lignes->previousPageUrl())<a class="bouton secondaire petit" href="{{ $lignes->previousPageUrl() }}">{{ __('← Précédentes') }}</a>@endif
            @if ($lignes->nextPageUrl())<a class="bouton secondaire petit" href="{{ $lignes->nextPageUrl() }}">{{ __('Suivantes →') }}</a>@endif
        </div>
    @endif

    <p class="discret" style="margin-top:12px">{{ __('Après l’appel, notez-le dans le prêt (« Enregistrer une relance ») : il compte comme une action, et une promesse peut y être enregistrée.') }}</p>
@endsection
