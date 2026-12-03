@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Import')

@php
    $r = $import->resume ?? [];
    $erreurs = $import->erreursBloquantes();
    $avertissements = $import->avertissements();
    $apercu = $import->statut === Import::APERCU;
@endphp

@section('titre', 'Import '.$import->nom_fichier)

@push('styles')
<style>
    .chiffres { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
    .chiffre { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 12px 14px; }
    .chiffre strong { display: block; font-size: 20px; color: var(--encre); font-variant-numeric: tabular-nums; }
    .chiffre span { font-size: 12px; color: var(--secondaire); }
    @media (max-width: 860px) { .chiffres { grid-template-columns: 1fr 1fr; } }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <p class="discret" style="margin:0 0 4px"><a href="{{ route('imports.index') }}">← Imports</a></p>
            <h1>{{ $apercu ? 'Aperçu de l\'import' : 'Import '.($import->statut === Import::VALIDE ? 'validé' : 'abandonné') }}</h1>
            <p class="sous-titre">{{ $import->nom_fichier }} · {{ Format::nombre($import->lignes_total) }} lignes · envoyé par {{ $import->auteur_nom }} le {{ Format::dateHeure($import->cree_le) }}
                @if ($import->valide_le) · validé le {{ Format::dateHeure($import->valide_le) }}@endif</p>
        </div>
        @if ($apercu)
            <div class="actions">
                <form method="POST" action="{{ route('imports.annuler', $import) }}">@csrf<button class="bouton secondaire" type="submit">Abandonner</button></form>
                <form method="POST" action="{{ route('imports.valider', $import) }}"
                      @if ($r['regularises'] ?? 0) onsubmit="return confirm('{{ $r['regularises'] }} dossier(s) absent(s) du fichier seront marqués comme régularisés. Continuer ?')" @endif>
                    @csrf
                    <button class="bouton outil" type="submit" @disabled($import->lignes_total === $import->lignes_erreur)>Valider l'import</button>
                </form>
            </div>
        @endif
    </div>

    @if ($apercu)
        <div class="alerte info">Rien n'a encore été modifié. Vérifiez les chiffres ci-dessous, puis validez.
            @if ($erreurs) Les {{ $import->lignes_erreur }} lignes en erreur seront ignorées : corrigez-les dans le fichier et réimportez-le plus tard si besoin.@endif
        </div>
    @endif

    <div class="chiffres">
        <div class="chiffre"><span>Nouveaux dossiers</span><strong>{{ Format::nombre($r['nouveaux'] ?? 0) }}</strong></div>
        <div class="chiffre"><span>Dossiers mis à jour</span><strong>{{ Format::nombre($r['mis_a_jour'] ?? 0) }}</strong>
            @if ($r['rouverts'] ?? 0)<span>dont {{ $r['rouverts'] }} de nouveau en impayé</span>@endif
            @if ($r['repris'] ?? 0)<span>dont {{ $r['repris'] }} créés à la main, repris par l'import</span>@endif</div>
        <div class="chiffre"><span>Paiements constatés</span><strong>{{ Format::nombre($r['paiements_constates'] ?? 0) }}</strong>
            @if ($r['montant_constate'] ?? 0)<span>{{ Format::ariary($r['montant_constate']) }}</span>@endif</div>
        <div class="chiffre"><span>Régularisés (absents du fichier)</span><strong>{{ Format::nombre($r['regularises'] ?? 0) }}</strong></div>
        <div class="chiffre"><span>Montant impayé du fichier</span><strong>{{ Format::ariary($r['montant_total'] ?? 0) }}</strong></div>
        <div class="chiffre"><span>Lignes en erreur (ignorées)</span><strong @if ($erreurs) style="color:var(--danger)" @endif>{{ Format::nombre($import->lignes_erreur) }}</strong></div>
        <div class="chiffre"><span>Avertissements</span><strong>{{ Format::nombre(count($avertissements)) }}</strong></div>
    </div>

    @if ($erreurs || $avertissements)
        <section class="carte" style="padding:0;margin-bottom:16px">
            <div style="display:flex;justify-content:space-between;align-items:center;padding:16px 20px">
                <h2 style="margin:0">Lignes à vérifier</h2>
                <a class="bouton secondaire petit" href="{{ route('imports.erreurs', $import) }}">Télécharger le rapport (CSV)</a>
            </div>
            <table class="tableau">
                <thead><tr><th>Ligne</th><th>N° de prêt</th><th>Problème</th></tr></thead>
                <tbody>
                @foreach (array_slice(array_merge($erreurs, $avertissements), 0, 50) as $e)
                    <tr>
                        <td>{{ $e['ligne'] }}</td>
                        <td>{{ $e['numero_pret'] ?? '—' }}</td>
                        <td>
                            @if ($e['niveau'] === 'erreur')<span class="badge" style="background:var(--danger-clair);color:#991b1b">Erreur</span>@else<span class="badge" style="background:var(--attention-clair);color:#92400e">Avertissement</span>@endif
                            {{ $e['message'] }}
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if (count($erreurs) + count($avertissements) > 50)
                <p class="discret" style="padding:0 20px 14px">Les 50 premières seulement : le rapport CSV contient toutes les lignes.</p>
            @endif
        </section>
    @endif

    @if ($apercu && count($lignes = array_slice($import->lignesAnalysees(), 0, 10)))
        <section class="carte" style="padding:0;overflow-x:auto">
            <h2 style="padding:16px 20px 0">Premières lignes lues</h2>
            <table class="tableau">
                <thead><tr><th>N° de prêt</th><th>Client</th><th>Agence</th><th class="nombre">Impayé</th><th>Premier impayé</th><th>Agent</th></tr></thead>
                <tbody>
                @foreach ($lignes as $l)
                    <tr>
                        <td>{{ $l['numero_pret'] }}</td>
                        <td>{{ $l['nom'] }} <span class="discret">{{ $l['numero_client'] }}</span></td>
                        <td>{{ $l['agence'] }}</td>
                        <td class="nombre">{{ Format::ariary($l['montant_impaye']) }}</td>
                        <td>{{ Format::date(\Carbon\CarbonImmutable::parse($l['date_premier_impaye'])) }}</td>
                        <td>{{ $l['agent']['nom'] ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
@endsection
