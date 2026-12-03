@use('App\Support\Format')
@php
    $c = $contenu;
    $url = rtrim(config('app.url'), '/');
    $total = fn ($liste) => $liste->sum(fn ($e) => max(0, $e->reste()));
    $rubriques = [
        [__('Aujourd’hui : à encaisser'), $c['aujourdhui'], '#c2410c', 'aujourdhui'],
        [__('Dans les :n prochains jours : prévenir le client', ['n' => $c['jours']]), $c['aVenir'], '#0f766e', 'semaine'],
        [__('En retard'), $c['enRetard'], '#b91c1c', 'retard'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('Vos échéances du :date', ['date' => Format::date(today())]) }}</title>
</head>
<body style="margin:0;padding:0;background:#f8fafc;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#334155">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;padding:24px 12px">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px">
            <tr><td style="padding:20px 24px;border-bottom:1px solid #e2e8f0">
                <span style="display:inline-block;width:28px;height:28px;border-radius:7px;background:#ea580c;color:#fff;font-weight:700;font-size:12px;line-height:28px;text-align:center;vertical-align:middle">RC</span>
                <span style="font-weight:700;color:#0f172a;font-size:15px;vertical-align:middle;margin-left:8px">{{ __('Recouvrement') }}</span>
                <span style="color:#64748b;font-size:12px;vertical-align:middle"> {{ __('par Tahiry') }}</span>
            </td></tr>
            <tr><td style="padding:20px 24px 4px">
                <p style="margin:0 0 6px;font-size:16px;color:#0f172a">{{ __('Bonjour :nom,', ['nom' => $agent->nom]) }}</p>
                <p style="margin:0;font-size:14px;line-height:1.5">{{ __('Voici les échéances de vos prêts pour aujourd’hui, :date.', ['date' => Format::date(today())]) }}</p>
            </td></tr>

            @foreach ($rubriques as [$titre, $liste, $couleur, $onglet])
                @continue($liste->isEmpty())
                <tr><td style="padding:18px 24px 0">
                    <p style="margin:0 0 8px;font-size:14px;font-weight:700;color:{{ $couleur }}">
                        {{ $titre }} · {{ trans_choice(':count échéance|:count échéances', $liste->count()) }} · {{ Format::ariary($total($liste)) }}
                    </p>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13px">
                        @foreach ($liste->take(\App\Services\RecapitulatifEcheances::LIGNES_MAX) as $e)
                            @php $d = $e->dossier; @endphp
                            <tr>
                                <td style="padding:8px 0;border-top:1px solid #f1f5f9">
                                    <a href="{{ $url }}/dossiers/{{ $d->id }}?onglet=echeancier" style="color:#0f172a;font-weight:600;text-decoration:none">{{ $d->debiteur->nom }}</a><br>
                                    <span style="color:#64748b">
                                        @if ($onglet !== 'aujourdhui'){{ Format::date($e->date_echeance) }} · @endif
                                        {{ __('Prêt :pret', ['pret' => $d->numero_pret]) }} · {{ __('échéance :numero/:total', ['numero' => $e->numero, 'total' => $d->duree_mois]) }}
                                        @if ($d->debiteur->telephone) · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $d->debiteur->telephone) }}" style="color:#0f766e;text-decoration:none">{{ $d->debiteur->telephone }}</a>@endif
                                    </span>
                                </td>
                                <td align="right" style="padding:8px 0;border-top:1px solid #f1f5f9;white-space:nowrap;font-weight:700;color:#0f172a;vertical-align:top">{{ Format::ariary($e->reste()) }}</td>
                            </tr>
                        @endforeach
                    </table>
                    @if ($liste->count() > \App\Services\RecapitulatifEcheances::LIGNES_MAX)
                        <p style="margin:6px 0 0;font-size:12px;color:#64748b">{{ __('… et :n autres :', ['n' => $liste->count() - \App\Services\RecapitulatifEcheances::LIGNES_MAX]) }} <a href="{{ $url }}/echeances?onglet={{ $onglet }}" style="color:#0f766e">{{ __('voir la liste complète') }}</a>.</p>
                    @endif
                </td></tr>
            @endforeach

            <tr><td style="padding:22px 24px">
                <a href="{{ $url }}/file" style="display:inline-block;background:#ea580c;color:#ffffff;font-weight:600;font-size:14px;text-decoration:none;padding:10px 18px;border-radius:6px">{{ __('Ouvrir ma file du jour') }}</a>
                <a href="{{ $url }}/echeances" style="display:inline-block;margin-left:8px;color:#0f766e;font-weight:600;font-size:14px;text-decoration:none;padding:10px 4px">{{ __('Toutes mes échéances') }}</a>
            </td></tr>
            <tr><td style="padding:14px 24px;border-top:1px solid #e2e8f0;font-size:12px;color:#94a3b8;line-height:1.5">
                {{ __('Après chaque appel ou visite, enregistrez-le dans le prêt : il compte comme une action et peut porter une promesse de paiement.') }}<br>
                {{ __('E-mail envoyé chaque matin par Tahiry Recouvrement quand vous avez des échéances à suivre.') }}
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
