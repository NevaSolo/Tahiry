@use('App\Support\Format')
@php
    $c = $contenu;
    $url = rtrim(config('app.url'), '/');
@endphp
{{ __('Bonjour :nom,', ['nom' => $agent->nom]) }}

{{ __('Voici les échéances de vos prêts pour aujourd’hui, :date.', ['date' => Format::date(today())]) }}
@foreach ([[__('Aujourd’hui : à encaisser'), $c['aujourdhui']], [__('Dans les :n prochains jours : prévenir le client', ['n' => $c['jours']]), $c['aVenir']], [__('En retard'), $c['enRetard']]] as [$titre, $liste])
@continue($liste->isEmpty())

{{ mb_strtoupper($titre) }} ({{ $liste->count() }})
@foreach ($liste->take(\App\Services\RecapitulatifEcheances::LIGNES_MAX) as $e)
- {{ Format::date($e->date_echeance) }} · {{ $e->dossier->debiteur->nom }} · {{ __('Prêt :pret', ['pret' => $e->dossier->numero_pret]) }} · {{ Format::ariary($e->reste()) }}@if ($e->dossier->debiteur->telephone) · {{ $e->dossier->debiteur->telephone }}@endif

@endforeach
@if ($liste->count() > \App\Services\RecapitulatifEcheances::LIGNES_MAX)
{{ __('… et :n autres.', ['n' => $liste->count() - \App\Services\RecapitulatifEcheances::LIGNES_MAX]) }}
@endif
@endforeach

{{ __('Ma file du jour') }} : {{ $url }}/file
{{ __('Toutes mes échéances') }} : {{ $url }}/echeances

{{ __('E-mail envoyé chaque matin par Tahiry Recouvrement quand vous avez des échéances à suivre.') }}
