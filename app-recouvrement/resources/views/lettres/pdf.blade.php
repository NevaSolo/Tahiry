@use('App\Support\Format')
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $modele['libelle'] }} — {{ $organisation }}</title>
<style>
    @page { margin: 14mm 18mm 20mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1e293b; line-height: 1.3; }
    .page { page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    table { border-collapse: collapse; width: 100%; }
    .entete td { vertical-align: top; }
    .logo { max-height: 44px; max-width: 150px; }
    .organisation { font-size: 12pt; font-weight: bold; color: #0f172a; }
    .coordonnees { font-size: 8pt; color: #475569; line-height: 1.3; }
    .reference { text-align: right; font-size: 8.5pt; color: #475569; line-height: 1.4; }
    .destinataire { margin: 14px 0 14px 52%; padding: 7px 12px; line-height: 1.35; border: 1px solid #cbd5e1; border-radius: 4px; }
    .destinataire strong { font-size: 11pt; color: #0f172a; }
    .objet { font-weight: bold; color: #0f172a; margin: 0 0 10px; }
    .mise-en-demeure { text-transform: uppercase; letter-spacing: 1px; font-size: 12pt; font-weight: bold; text-align: center; margin: 0 0 8px; color: #991b1b; }
    p { margin: 0 0 7px; text-align: justify; }
    .montants { width: 58%; margin: 2px 0 9px; font-size: 9pt; }
    .montants td { padding: 1px 8px; border-bottom: 1px solid #e2e8f0; line-height: 1.25; }
    .montants td.nombre { text-align: right; white-space: nowrap; }
    .montants tr.total td { font-weight: bold; border-top: 1.5px solid #0f172a; border-bottom: 0; color: #0f172a; }
    .signature { margin: 12px 0 0 52%; }
    .signature .nom { margin-top: 30px; font-weight: bold; }
    .decharge { margin-top: 16px; padding: 7px 12px; border: 1px dashed #94a3b8; font-size: 8.5pt; color: #475569; }
    .mention { margin-top: 10px; font-size: 8pt; font-style: italic; color: #64748b; }
    .pied { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
</style>
</head>
<body>
    @php
        $c = $coordonnees;
        $ligneIdentite = collect([$organisation, ! empty($c['nif']) ? 'NIF '.$c['nif'] : null, ! empty($c['stat']) ? 'STAT '.$c['stat'] : null])->filter()->join(' · ');
        $ligneContact = collect([$c['adresse'] ?? null, $c['telephone'] ?? null, $c['email'] ?? null])->filter()->join(' · ');
    @endphp
    <div class="pied">{{ $ligneIdentite }}@if ($ligneContact) — {{ $ligneContact }}@endif</div>

    @foreach ($pages as $page)
        @php $d = $page['dossier']; $client = $d->debiteur; @endphp
        <div class="page">
            <table class="entete">
                <tr>
                    <td style="width:62%">
                        @if ($logo)
                            <img class="logo" src="{{ $logo }}" alt=""><br>
                        @endif
                        <span class="organisation">{{ $organisation }}</span><br>
                        <span class="coordonnees">
                            @if (! empty($c['adresse'])){{ $c['adresse'] }}<br>@endif
                            @if (! empty($c['telephone']))Tél. {{ $c['telephone'] }}@endif
                            @if (! empty($c['email'])) · {{ $c['email'] }}@endif
                        </span>
                    </td>
                    <td class="reference">
                        Le {{ $page['date'] }}<br>
                        Réf. : {{ $page['reference'] }}<br>
                        Prêt n° {{ $d->numero_pret }}<br>
                        Agence : {{ $d->agence }}
                    </td>
                </tr>
            </table>

            <div class="destinataire">
                <strong>{{ $client->nom }}</strong><br>
                Client n° {{ $client->numero_client }}<br>
                @if ($client->adresse){{ $client->adresse }}<br>@endif
                @if ($client->telephone)Tél. {{ $client->telephone }}@endif
            </div>

            @if ($modele['libelle'] === 'Mise en demeure')
                <p class="mise-en-demeure">Mise en demeure</p>
            @endif
            <p class="objet">Objet : {{ $page['objet'] }}</p>

            <p>Madame, Monsieur,</p>
            @foreach ($page['paragraphes'] as $i => $paragraphe)
                <p>{{ $paragraphe }}</p>
                @if ($i === 0 && ($d->impaye_capital || $d->impaye_interets || $d->impaye_penalites))
                    <table class="montants">
                        @if ($d->impaye_capital)<tr><td>Capital impayé</td><td class="nombre">{{ Format::ariary((int) $d->impaye_capital) }}</td></tr>@endif
                        @if ($d->impaye_interets)<tr><td>Intérêts impayés</td><td class="nombre">{{ Format::ariary((int) $d->impaye_interets) }}</td></tr>@endif
                        @if ($d->impaye_penalites)<tr><td>Pénalités de retard</td><td class="nombre">{{ Format::ariary((int) $d->impaye_penalites) }}</td></tr>@endif
                        <tr class="total"><td>Total dû à ce jour</td><td class="nombre">{{ Format::ariary((int) $d->montant_impaye) }}</td></tr>
                    </table>
                @endif
            @endforeach
            <p>{{ $modele['formule'] }}</p>

            <div class="signature">
                Pour {{ $organisation }},<br>
                <div class="nom">{{ $page['signataire'] }}</div>
                {{ $page['qualite'] }}@unless (str_contains(mb_strtolower($page['qualite']), 'recouvrement')) — service du recouvrement @endunless
            </div>

            <div class="decharge">
                Reçu en main propre le ____ / ____ / ________ &nbsp;&nbsp; Nom et signature du client :
            </div>
            @if ($modele['mention'])
                <p class="mention">{{ $modele['mention'] }}</p>
            @endif
        </div>
    @endforeach
</body>
</html>
