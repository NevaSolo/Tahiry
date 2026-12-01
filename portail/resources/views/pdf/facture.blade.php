@php
    /** @var \App\Models\Facture $facture */
    $e = $facture->editeur_json;
    $c = $facture->client_json;
    $ar = fn (int $n) => number_format($n, 0, ',', ' ').' Ar';
    $moyens = ['virement' => 'Virement bancaire', 'mvola' => 'MVola', 'orange_money' => 'Orange Money', 'especes' => 'Espèces', 'cheque' => 'Chèque'];
    $enLettres = \App\Support\NombreEnLettres::convertir($facture->montant_ttc);
    $tva = rtrim(rtrim(number_format($facture->taux_tva, 2, ',', ''), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Facture {{ $facture->numero }}</title>
    <style>
        @page { margin: 26mm 16mm 24mm 16mm; }
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { color: #334155; font-size: 9.5pt; line-height: 1.45; }
        table { width: 100%; border-collapse: collapse; }
        .encre { color: #0f172a; }
        .discret { color: #64748b; }
        .petit { font-size: 8pt; }
        .droite { text-align: right; }
        .gras { font-weight: bold; }
        .logo { width: 30px; height: 30px; background: #0f766e; color: #fff; font-size: 16pt; font-weight: bold; text-align: center; line-height: 30px; border-radius: 7px; }
        .marque { font-size: 17pt; font-weight: bold; color: #0f172a; padding-left: 8px; }
        .titre { font-size: 22pt; font-weight: bold; color: #0f766e; letter-spacing: 1px; }
        .cadre { border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px; vertical-align: top; }
        .etiquette { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .5px; color: #64748b; margin-bottom: 4px; }
        .lignes th { background: #f1f5f9; color: #475569; font-size: 8pt; text-transform: uppercase; letter-spacing: .4px; padding: 7px 8px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        .lignes td { padding: 9px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .totaux td { padding: 5px 8px; }
        .total-ttc td { background: #0f766e; color: #fff; font-weight: bold; font-size: 11pt; padding: 8px; }
        .tampon { border: 2px solid; border-radius: 6px; padding: 8px 12px; font-weight: bold; font-size: 10.5pt; }
        .payee { color: #16a34a; border-color: #16a34a; background: #f0fdf4; }
        .annulee { color: #dc2626; border-color: #dc2626; background: #fef2f2; }
        .filigrane { position: fixed; top: 178mm; left: -62mm; width: 290mm; text-align: center; transform: rotate(-30deg);
                     font-size: 26pt; font-weight: bold; color: #e07a2e; opacity: .12; white-space: nowrap; }
        .pied { position: fixed; bottom: -16mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 5px; }
    </style>
</head>
<body>

@if (! empty($e['fictif']))
    <div class="filigrane">DOCUMENT DE DÉMONSTRATION</div>
@endif

<div class="pied">
    {{ $e['raison_sociale'] }} · NIF {{ $e['nif'] }} · STAT {{ $e['stat'] }} · {{ $e['rcs'] }} · {{ $e['adresse'] }}
    @if (! empty($e['fictif']))<br><strong>Coordonnées fictives : ce document ne vaut pas facture.</strong>@endif
</div>

{{-- En-tête : éditeur et identification de la facture --}}
<table>
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <table style="width: auto;">
                <tr>
                    <td><div class="logo">T</div></td>
                    <td class="marque">Tahiry</td>
                </tr>
            </table>
            <div style="margin-top: 8px;" class="petit">
                <span class="gras encre">{{ $e['raison_sociale'] }}</span><br>
                {{ $e['adresse'] }}<br>
                {{ $e['telephone'] }} · {{ $e['email'] }}
            </div>
        </td>
        <td class="droite" style="vertical-align: top;">
            <div class="titre">FACTURE</div>
            <div class="encre gras" style="font-size: 11pt;">N° {{ $facture->numero }}</div>
            <div class="petit" style="margin-top: 6px;">
                Date d'émission : <span class="encre">{{ $facture->emise_le->format('d/m/Y') }}</span><br>
                Date d'échéance : <span class="encre">{{ $facture->echeance_le->format('d/m/Y') }}</span>
            </div>
        </td>
    </tr>
</table>

{{-- Émetteur et client --}}
<table style="margin-top: 18px;">
    <tr>
        <td class="cadre" style="width: 48%;">
            <div class="etiquette">Émetteur</div>
            <div class="gras encre">{{ $e['raison_sociale'] }}</div>
            <div class="petit">NIF : {{ $e['nif'] }}<br>STAT : {{ $e['stat'] }}<br>{{ $e['rcs'] }}</div>
        </td>
        <td style="width: 4%;"></td>
        <td class="cadre" style="width: 48%;">
            <div class="etiquette">Facturé à</div>
            <div class="gras encre">{{ $c['nom'] }}</div>
            <div class="petit">
                @if (! empty($c['adresse'])){{ $c['adresse'] }}<br>@endif
                NIF : {{ $c['nif'] ?: 'non renseigné' }}<br>
                STAT : {{ $c['stat'] ?: 'non renseigné' }}
                @if (! empty($c['email']))<br>{{ $c['email'] }}@endif
            </div>
        </td>
    </tr>
</table>

<p class="petit" style="margin: 16px 0 8px;">
    Période facturée : <span class="encre gras">du {{ $facture->periode_debut->format('d/m/Y') }} au {{ $facture->periode_fin->format('d/m/Y') }}</span>
</p>

{{-- Lignes --}}
<table class="lignes">
    <thead>
        <tr>
            <th>Désignation</th>
            <th class="droite" style="width: 9%;">Qté</th>
            <th class="droite" style="width: 19%;">P.U. HT</th>
            <th class="droite" style="width: 19%;">Montant HT</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($facture->lignes_json as $ligne)
            <tr>
                <td>
                    <span class="encre">{{ $ligne['libelle'] }}</span>
                    @if (! empty($ligne['detail']))<br><span class="petit discret">{{ $ligne['detail'] }}</span>@endif
                </td>
                <td class="droite">{{ $ligne['quantite'] }}</td>
                <td class="droite">{{ $ar($ligne['prix_unitaire_ht']) }}</td>
                <td class="droite encre">{{ $ar($ligne['montant_ht']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Totaux --}}
<table style="margin-top: 10px;">
    <tr>
        <td style="width: 52%;"></td>
        <td>
            <table class="totaux">
                <tr><td>Total HT</td><td class="droite encre">{{ $ar($facture->montant_ht) }}</td></tr>
                <tr><td>TVA ({{ $tva }} %)</td><td class="droite encre">{{ $ar($facture->montant_tva) }}</td></tr>
                <tr class="total-ttc"><td>Total TTC</td><td class="droite">{{ $ar($facture->montant_ttc) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<p style="margin-top: 14px;">
    Arrêtée la présente facture à la somme de : <span class="encre gras">{{ ucfirst($enLettres) }} ariary</span>
    ({{ $ar($facture->montant_ttc) }} TTC).
</p>

{{-- Statut et règlement --}}
<div style="margin-top: 16px;">
    @if ($facture->statut === 'payee')
        <div class="tampon payee">
            PAYÉE le {{ $facture->payee_le->format('d/m/Y') }}
            @if ($facture->moyen_paiement) · {{ $moyens[$facture->moyen_paiement] ?? $facture->moyen_paiement }}@endif
            @if ($facture->reference_paiement) · réf. {{ $facture->reference_paiement }}@endif
        </div>
    @elseif ($facture->statut === 'annulee')
        <div class="tampon annulee">
            FACTURE ANNULÉE @if ($facture->motif_annulation) : {{ $facture->motif_annulation }}@endif
        </div>
    @else
        <div class="cadre">
            <div class="etiquette">Règlement</div>
            À régler avant le <span class="encre gras">{{ $facture->echeance_le->format('d/m/Y') }}</span>, en indiquant le numéro
            <span class="encre gras">{{ $facture->numero }}</span> :
            <table class="petit" style="margin-top: 6px;">
                <tr>
                    <td style="width: 33%; vertical-align: top;"><span class="gras encre">Virement</span><br>{{ $paiement['virement']['banque'] }}<br>RIB {{ $paiement['virement']['rib'] }}</td>
                    <td style="width: 33%; vertical-align: top;"><span class="gras encre">MVola</span><br>{{ $paiement['mvola'] }}</td>
                    <td style="vertical-align: top;"><span class="gras encre">Orange Money</span><br>{{ $paiement['orange_money'] }}</td>
                </tr>
            </table>
        </div>
    @endif
</div>

</body>
</html>
