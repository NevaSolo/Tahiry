@use('App\Support\Format')
@php
    // Document remis au client : en français ou en malagasy (?langue=mg), quelle que soit la langue de l'agent
    $t = fn (string $texte, array $p = []) => __($texte, $p, $langue);
    $d = $dossier;
    $client = $d->debiteur;
    $c = $coordonnees;
    $taux = fn ($v) => str_replace('.', ',', (string) (float) $v);
    $totaux = [
        'capital' => $echeances->sum('capital'), 'interet' => $echeances->sum('interet'), 'montant' => $echeances->sum('montant'),
        'penalite' => $echeances->sum('penalite'), 'paye' => $echeances->sum(fn ($e) => $e->payeTotal()), 'reste' => $echeances->sum(fn ($e) => max(0, $e->reste())),
    ];
    $payees = $echeances->filter(fn ($e) => $e->reste() <= 0)->count();
    $enRetard = $echeances->filter(fn ($e) => $e->estEnRetard());
    $prochaine = $echeances->first(fn ($e) => $e->reste() > 0 && ! $e->estEnRetard());
    $methode = $d->methode_interets === 'lineaire' ? $t('linéaire (intérêts calculés sur le montant prêté)') : $t('dégressif (intérêts calculés sur le capital restant dû)');
    $etat = function ($e) use ($t) {
        if ($e->reste() <= 0) return [$t('Payée'), '#166534'];
        if ($e->estEnRetard()) return [$t('En retard'), '#991b1b'];
        if ($e->payeTotal() > 0) return [$t('Payée en partie'), '#92400e'];
        return [$t('À venir'), '#475569'];
    };
    $ligneIdentite = collect([$organisation, ! empty($c['nif']) ? 'NIF '.$c['nif'] : null, ! empty($c['stat']) ? 'STAT '.$c['stat'] : null])->filter()->join(' · ');
@endphp
<!DOCTYPE html>
<html lang="{{ $langue }}">
<head>
<meta charset="utf-8">
<title>{{ $t('Échéancier de remboursement') }} — {{ $d->numero_pret }}</title>
<style>
    @page { margin: 14mm 14mm 18mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; color: #1e293b; line-height: 1.3; }
    table { border-collapse: collapse; width: 100%; }
    .entete td { vertical-align: top; }
    .logo { max-height: 42px; max-width: 150px; }
    .organisation { font-size: 11.5pt; font-weight: bold; color: #0f172a; }
    .coordonnees { font-size: 7.6pt; color: #475569; }
    .droite { text-align: right; }
    h1 { font-size: 14pt; color: #0f172a; margin: 12px 0 2px; }
    .sous-titre { color: #475569; margin: 0 0 10px; }
    .blocs td { vertical-align: top; width: 50%; padding: 0; }
    .bloc { border: 1px solid #cbd5e1; border-radius: 4px; padding: 7px 10px; }
    .bloc h2 { font-size: 8pt; text-transform: uppercase; letter-spacing: .5px; color: #64748b; margin: 0 0 5px; }
    .bloc table td { padding: 1.5px 0; }
    .bloc table td.v { text-align: right; font-weight: bold; color: #0f172a; }
    .grand { font-size: 11pt; }
    .amortissement { margin-top: 10px; font-size: 8pt; }
    .amortissement th { background: #f1f5f9; color: #334155; font-weight: bold; padding: 4px 5px; border-bottom: 1px solid #94a3b8; text-align: left; }
    .amortissement td { padding: 3.2px 5px; border-bottom: 1px solid #e2e8f0; }
    .amortissement .n { text-align: right; white-space: nowrap; }
    .amortissement tfoot td { font-weight: bold; color: #0f172a; border-top: 1.5px solid #0f172a; border-bottom: 0; }
    .amortissement tr.retard td { background: #fef2f2; }
    .situation { margin-top: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 7px 10px; }
    .situation td { padding: 1px 6px 1px 0; }
    .note { margin-top: 8px; font-size: 7.6pt; color: #475569; text-align: justify; }
    .signatures { margin-top: 16px; page-break-inside: avoid; }
    .signatures td { width: 50%; vertical-align: top; padding: 0 10px 0 0; }
    .signatures .case { height: 58px; border: 1px dashed #94a3b8; border-radius: 4px; margin-top: 4px; }
    .pied { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 7pt; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 3px; }
    .pied td { padding-right: 62px; } /* place du numéro de page */
    .bloc table td:first-child { white-space: nowrap; padding-right: 8px; }
</style>
</head>
<body>
    <div class="pied">
        <table><tr>
            <td>{{ $ligneIdentite }} — {{ $t('Prêt n° :pret', ['pret' => $d->numero_pret]) }} — {{ $t('Imprimé le :date par :nom', ['date' => Format::date(now()).' '.now()->format('H:i'), 'nom' => $imprimePar]) }}</td>
        </tr></table>
    </div>

    <table class="entete">
        <tr>
            <td style="width:60%">
                @if ($logo)<img class="logo" src="{{ $logo }}" alt=""><br>@endif
                <span class="organisation">{{ $organisation }}</span><br>
                <span class="coordonnees">
                    @if (! empty($c['adresse'])){{ $c['adresse'] }}<br>@endif
                    @if (! empty($c['telephone'])){{ $t('Tél.') }} {{ $c['telephone'] }}@endif
                    @if (! empty($c['email'])) · {{ $c['email'] }}@endif
                </span>
            </td>
            <td class="droite coordonnees">
                {{ $t('Agence') }} : {{ $d->agence }}<br>
                {{ $t('Situation au :date', ['date' => Format::date(now())]) }}
            </td>
        </tr>
    </table>

    <h1>{{ $t('Échéancier de remboursement') }}</h1>
    <p class="sous-titre">{{ $t('Prêt n° :pret', ['pret' => $d->numero_pret]) }}@if ($d->produit) · {{ $d->produit }}@endif</p>

    <table class="blocs">
        <tr>
            <td style="padding-right:6px">
                <div class="bloc">
                    <h2>{{ $t('Emprunteur') }}</h2>
                    <strong class="grand">{{ $client->nom }}</strong><br>
                    {{ $t('Client n° :numero', ['numero' => $client->numero_client]) }}<br>
                    @if ($client->adresse){{ $client->adresse }}<br>@endif
                    @if ($client->telephone){{ $t('Tél.') }} {{ $client->telephone }}@endif
                </div>
            </td>
            <td style="padding-left:6px">
                <div class="bloc">
                    <h2>{{ $t('Conditions du prêt') }}</h2>
                    <table>
                        <tr><td>{{ $t('Montant prêté') }}</td><td class="v">{{ Format::ariary((int) $d->montant_prete) }}</td></tr>
                        <tr><td>{{ $t('Date de déblocage') }}</td><td class="v">{{ Format::date($d->date_deblocage) }}</td></tr>
                        <tr><td>{{ $t('Durée') }}</td><td class="v">{{ $t(':n mois', ['n' => $d->duree_mois]) }}</td></tr>
                        <tr><td>{{ $t('Taux d’intérêt annuel') }}</td><td class="v">{{ $taux($d->taux_annuel) }} %</td></tr>
                        <tr><td colspan="2" style="color:#475569;font-size:7.6pt">{{ $t('Calcul') }} : {{ $methode }}</td></tr>
                        <tr><td>{{ $t('Mensualité') }}</td><td class="v grand">{{ Format::ariary((int) $d->mensualite) }}</td></tr>
                        <tr><td>{{ $t('Total des intérêts') }}</td><td class="v">{{ Format::ariary((int) $totaux['interet']) }}</td></tr>
                        <tr><td>{{ $t('Total à rembourser') }}</td><td class="v">{{ Format::ariary((int) $totaux['montant']) }}</td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <table class="amortissement">
        <thead>
        <tr>
            <th>{{ $t('N°') }}</th>
            <th>{{ $t('Date') }}</th>
            <th class="n">{{ $t('Capital') }}</th>
            <th class="n">{{ $t('Intérêts') }}</th>
            <th class="n">{{ $t('Mensualité') }}</th>
            <th class="n">{{ $t('Capital restant dû') }}</th>
            <th class="n">{{ $t('Payé') }}</th>
            <th>{{ $t('État') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($echeances as $e)
            @php [$libelle, $couleurEtat] = $etat($e); @endphp
            <tr @if ($e->estEnRetard()) class="retard" @endif>
                <td>{{ $e->numero }}</td>
                <td>{{ Format::date($e->date_echeance) }}</td>
                <td class="n">{{ Format::nombre((int) $e->capital) }}</td>
                <td class="n">{{ Format::nombre((int) $e->interet) }}</td>
                <td class="n"><strong>{{ Format::nombre((int) $e->montant) }}</strong></td>
                <td class="n">{{ Format::nombre((int) $e->capital_restant) }}</td>
                <td class="n">{{ $e->payeTotal() > 0 ? Format::nombre($e->payeTotal()) : '—' }}</td>
                <td style="color:{{ $couleurEtat }}">{{ $libelle }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <td colspan="2">{{ $t('Total (Ar)') }}</td>
            <td class="n">{{ Format::nombre($totaux['capital']) }}</td>
            <td class="n">{{ Format::nombre($totaux['interet']) }}</td>
            <td class="n">{{ Format::nombre($totaux['montant']) }}</td>
            <td></td>
            <td class="n">{{ Format::nombre($totaux['paye']) }}</td>
            <td></td>
        </tr>
        </tfoot>
    </table>

    <div class="situation">
        <table style="width:auto">
            <tr>
                <td>{{ $t('Échéances payées') }} : <strong>{{ $payees }} / {{ $echeances->count() }}</strong></td>
                <td>· {{ $t('Déjà payé') }} : <strong>{{ Format::ariary($totaux['paye']) }}</strong></td>
                <td>· {{ $t('Reste à payer') }} : <strong>{{ Format::ariary($totaux['reste']) }}</strong>@if ($totaux['penalite'] > 0) ({{ $t('dont pénalités') }} {{ Format::ariary($totaux['penalite']) }})@endif</td>
            </tr>
            @if ($enRetard->isNotEmpty())
                <tr><td colspan="3" style="color:#991b1b;padding-top:3px"><strong>{{ $t(':n échéance(s) en retard, à régulariser au plus vite : :montant.', ['n' => $enRetard->count(), 'montant' => Format::ariary($enRetard->sum(fn ($e) => $e->reste()))]) }}</strong></td></tr>
            @elseif ($prochaine)
                <tr><td colspan="3" style="padding-top:3px">{{ $t('Prochaine échéance : :date, :montant.', ['date' => Format::date($prochaine->date_echeance), 'montant' => Format::ariary($prochaine->reste())]) }}</td></tr>
            @endif
        </table>
    </div>

    <p class="note">
        {{ $t('Chaque mensualité est à payer au plus tard à sa date, auprès de votre agence.') }}
        @if ((float) $d->taux_penalite > 0)
            {{ $t('Après la date d’échéance:grace, une pénalité de :taux % par mois de retard est calculée chaque jour sur le montant restant dû.', ['taux' => $taux($d->taux_penalite), 'grace' => $joursGrace > 0 ? $t(' et un délai de grâce de :n jours', ['n' => $joursGrace]) : '']) }}
        @endif
        {{ $t('Un paiement s’impute d’abord sur les pénalités, puis sur les intérêts et le capital des échéances les plus anciennes. Gardez vos reçus.') }}
    </p>

    <table class="signatures">
        <tr>
            <td>
                <strong>{{ $t('L’emprunteur') }}</strong><br>
                <span class="coordonnees">{{ $t('« Lu et approuvé », date et signature') }}</span>
                <div class="case"></div>
            </td>
            <td>
                <strong>{{ $t('Pour :organisation', ['organisation' => $organisation]) }}</strong><br>
                <span class="coordonnees">{{ $t('Nom, signature et cachet') }}</span>
                <div class="case"></div>
            </td>
        </tr>
    </table>
</body>
</html>
