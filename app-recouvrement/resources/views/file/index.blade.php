@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')

@section('titre', 'Ma file du jour')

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
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>Ma file du jour</h1>
            <p class="sous-titre">
                {{ $file->count() }} {{ $file->count() > 1 ? 'dossiers' : 'dossier' }} à traiter
                · {{ $promessesDuJour }} {{ $promessesDuJour > 1 ? 'promesses' : 'promesse' }} aujourd'hui
                @if ($traites->isNotEmpty()) · {{ $traites->count() }} déjà {{ $traites->count() > 1 ? 'traités' : 'traité' }}@endif
            </p>
        </div>
        <a class="bouton secondaire cache-mobile" href="{{ route('accueil') }}">Tous mes dossiers ({{ $total }})</a>
    </div>

    @if ($file->isEmpty())
        <div class="carte" style="max-width:720px;text-align:center;padding:36px">
            @if ($total === 0)
                <p style="margin:0">Aucun dossier ne vous est affecté pour l'instant.</p>
            @else
                <p style="margin:0 0 4px;color:var(--encre);font-weight:600">Rien d'urgent aujourd'hui.</p>
                <p class="discret" style="margin:0">Promesses à jour, chaque dossier relancé depuis moins de {{ config('recouvrement.file_sans_action_jours') }} jours.</p>
            @endif
        </div>
    @else
        <ol class="file">
            @foreach ($file as $d)
                @php [$libelleTranche, , , $couleur] = Dossier::TRANCHES[$d->tranche()]; @endphp
                <li class="element @if ($d->rang === 0) urgent @endif">
                    <x-photo :debiteur="$d->debiteur" :taille="44" />
                    <a class="infos" href="{{ route('dossiers.show', $d) }}">
                        <span class="nom">{{ $d->debiteur->nom }}</span>
                        <span class="ligne2">
                            <strong style="color:var(--encre)">{{ Format::ariary($d->montant_impaye) }}</strong>
                            <span class="badge"><i class="pastille" style="background:{{ $couleur }}"></i>{{ $d->joursRetard() }} j</span>
                            <span class="discret cache-mobile">{{ $d->numero_pret }}</span>
                        </span>
                        <span class="raison r{{ $d->rang }}">{{ $d->raison }}</span>
                    </a>
                    @if ($d->debiteur->telephone)
                        <a class="bouton-appel" href="tel:{{ preg_replace('/[^0-9+]/', '', $d->debiteur->telephone) }}" aria-label="Appeler {{ $d->debiteur->nom }}" title="{{ $d->debiteur->telephone }}">✆</a>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @if ($traites->isNotEmpty())
        <details style="max-width:720px;margin-top:20px">
            <summary class="discret" style="cursor:pointer">Déjà traités aujourd'hui ({{ $traites->count() }})</summary>
            <ul class="file" style="margin-top:8px;opacity:.75">
                @foreach ($traites as $d)
                    <li class="element">
                        <x-photo :debiteur="$d->debiteur" :taille="32" />
                        <a class="infos" href="{{ route('dossiers.show', $d) }}"><span class="nom">{{ $d->debiteur->nom }}</span>
                            <span class="discret">{{ Format::ariary($d->montant_impaye) }} · action à {{ $d->derniere_action_le->format('H:i') }}</span></a>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
@endsection
