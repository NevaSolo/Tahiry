@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')

@section('titre', __('Ma file du jour'))

@push('styles')
<style>
    .file { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; max-width: 720px; }
    .element { display: flex; align-items: center; gap: 12px; background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 10px 12px; }
    .element.urgent { border-left: 4px solid var(--danger); }
    .element .infos { flex: 1; min-width: 0; color: var(--texte); font-weight: 400; }
    .element .infos:hover { text-decoration: none; }
    .element .nom { color: var(--encre); font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
    .element .ligne2 { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 13px; margin-top: 2px; }
    .raison { font-size: 12px; font-weight: 600; margin-top: 3px; display: block; }
    .raison.r0 { color: var(--danger); } .raison.r1 { color: #b45309; } .raison.r2, .raison.r3 { color: var(--secondaire); }
    .propose { font-size: 12px; color: var(--primaire); display: block; margin-top: 2px; }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>{{ __('Ma file du jour') }}</h1>
            <p class="sous-titre">
                {{ trans_choice(':count dossier à traiter|:count dossiers à traiter', $file->count()) }}
                · {{ trans_choice(':count promesse aujourd’hui|:count promesses aujourd’hui', $promessesDuJour) }}
                @if ($echeances->isNotEmpty()) · {{ trans_choice(':count échéance dans les :jours jours|:count échéances dans les :jours jours', $echeances->count(), ['jours' => $rappel + 1]) }} @endif
                @if ($traites->isNotEmpty()) · {{ trans_choice(':count déjà traité|:count déjà traités', $traites->count()) }}@endif
            </p>
        </div>
        <a class="bouton secondaire cache-mobile" href="{{ route('impayes') }}">{{ __('Tous mes dossiers (:n)', ['n' => $total]) }}</a>
    </div>

    @if ($echeances->isNotEmpty())
        <section style="max-width:720px;margin-bottom:20px">
            <h2 style="display:flex;justify-content:space-between;align-items:baseline;gap:10px">
                <span>{{ __('Échéances à encaisser ou à rappeler') }}</span>
                <a class="discret" href="{{ route('echeances', ['onglet' => 'semaine']) }}" style="font-size:12px">{{ __('Toutes les échéances') }}</a>
            </h2>
            <ol class="file">
                @foreach ($echeances as $e)
                    @php $jours = (int) today()->diffInDays($e->date_echeance, false); @endphp
                    <li class="element">
                        <x-photo :debiteur="$e->dossier->debiteur" :taille="44" />
                        <a class="infos" href="{{ route('dossiers.show', [$e->dossier, 'onglet' => 'echeancier']) }}">
                            <span class="nom">{{ $e->dossier->debiteur->nom }}</span>
                            <span class="ligne2">
                                <strong style="color:var(--encre)">{{ Format::ariary($e->reste()) }}</strong>
                                <span class="discret">{{ __('échéance :numero/:total', ['numero' => $e->numero, 'total' => $e->dossier->duree_mois]) }} · {{ Format::date($e->date_echeance) }}</span>
                            </span>
                            <span class="raison {{ $jours === 0 ? 'r1' : 'r2' }}">{{ $jours === 0 ? __('À encaisser aujourd’hui') : ($jours === 1 ? __('Demain : prévenir le client') : __('Dans :n jours : prévenir le client', ['n' => $jours])) }}</span>
                        </a>
                        @if ($e->dossier->debiteur->telephone)
                            <a class="bouton-appel" href="tel:{{ preg_replace('/[^0-9+]/', '', $e->dossier->debiteur->telephone) }}" aria-label="{{ __('Appeler :nom', ['nom' => $e->dossier->debiteur->nom]) }}" title="{{ $e->dossier->debiteur->telephone }}">✆</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
        @if ($file->isNotEmpty())<h2 style="max-width:720px">{{ __('Dossiers en retard') }}</h2>@endif
    @endif

    @if ($file->isEmpty() && $echeances->isEmpty())
        <div class="carte" style="max-width:720px;text-align:center;padding:36px">
            @if ($total === 0)
                <p style="margin:0">{{ __('Aucun dossier ne vous est affecté pour l’instant.') }}</p>
            @else
                <p style="margin:0 0 4px;color:var(--encre);font-weight:600">{{ __('Rien d’urgent aujourd’hui.') }}</p>
                <p class="discret" style="margin:0">{{ __('Promesses à jour, chaque dossier relancé depuis moins de :n jours.', ['n' => $contexte->parametre('file_sans_action_jours')]) }}</p>
            @endif
        </div>
    @elseif ($file->isNotEmpty())
        <ol class="file">
            @foreach ($file as $d)
                @php [$libelleTranche, $couleur] = Dossier::libelleTranche($d->joursRetard()); @endphp
                <li class="element @if ($d->rang === 0) urgent @endif">
                    <x-photo :debiteur="$d->debiteur" :taille="44" />
                    <a class="infos" href="{{ route('dossiers.show', $d) }}">
                        <span class="nom">{{ $d->debiteur->nom }}</span>
                        <span class="ligne2">
                            <strong style="color:var(--encre)">{{ Format::ariary($d->montant_impaye) }}</strong>
                            <span class="badge"><i class="pastille" style="background:{{ $couleur }}"></i>{{ __(':n j', ['n' => $d->joursRetard()]) }}</span>
                            <span class="discret cache-mobile">{{ $d->numero_pret }}</span>
                        </span>
                        <span class="raison r{{ $d->rang }}">{{ __($d->raison, $d->raison_params ?? []) }}</span>
                        @php $ap = app(\App\Services\Parametres::class)->actionPour($d); @endphp
                        @if ($ap && ! $ap['faite'])
                            <span class="propose">{{ __('Proposé : :action', ['action' => mb_strtolower(__($ap['action']))]) }}</span>
                        @endif
                    </a>
                    @if ($d->debiteur->telephone)
                        <a class="bouton-appel" href="tel:{{ preg_replace('/[^0-9+]/', '', $d->debiteur->telephone) }}" aria-label="{{ __('Appeler :nom', ['nom' => $d->debiteur->nom]) }}" title="{{ $d->debiteur->telephone }}">✆</a>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @if ($traites->isNotEmpty())
        <details style="max-width:720px;margin-top:20px">
            <summary class="discret" style="cursor:pointer">{{ __('Déjà traités aujourd’hui (:n)', ['n' => $traites->count()]) }}</summary>
            <ul class="file" style="margin-top:8px;opacity:.75">
                @foreach ($traites as $d)
                    <li class="element">
                        <x-photo :debiteur="$d->debiteur" :taille="32" />
                        <a class="infos" href="{{ route('dossiers.show', $d) }}"><span class="nom">{{ $d->debiteur->nom }}</span>
                            <span class="discret">{{ Format::ariary($d->montant_impaye) }} · {{ __('action à :heure', ['heure' => $d->derniere_action_le->format('H:i')]) }}</span></a>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
@endsection
