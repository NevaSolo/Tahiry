@use('App\Support\Format')
{{-- Onglet « Échéancier » de la fiche d'un prêt géré avec échéancier --}}
@php
    $totaux = [
        'capital' => $echeances->sum('capital'), 'interet' => $echeances->sum('interet'), 'montant' => $echeances->sum('montant'),
        'penalite' => $echeances->sum('penalite'), 'paye' => $echeances->sum(fn ($e) => $e->payeTotal()), 'reste' => $echeances->sum(fn ($e) => max(0, $e->reste())),
    ];
@endphp
<div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
    <p class="discret" style="margin:0">
        Débloqué le {{ Format::date($dossier->date_deblocage) }} · {{ Format::ariary((int) $dossier->montant_prete) }} ·
        {{ $dossier->duree_mois }} mois · {{ str_replace('.', ',', (string) (float) $dossier->taux_annuel) }} % par an ·
        {{ explode(' (', \App\Models\Dossier::METHODES[$dossier->methode_interets] ?? '')[0] }}
    </p>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
        <a class="bouton secondaire petit" href="{{ route('prets.echeancier-pdf', $dossier) }}" target="_blank" rel="noopener" title="Échéancier à remettre au client, avec signatures">Imprimer pour le client</a>
        @if (in_array('mg', config('recouvrement.langues'), true))
            <a class="bouton secondaire petit" href="{{ route('prets.echeancier-pdf', [$dossier, 'langue' => 'mg']) }}" target="_blank" rel="noopener" title="Le même document en malagasy">En malagasy</a>
        @endif
        @if ($contexte->peutAgir())
            <a class="bouton secondaire petit" href="{{ route('prets.edit', $dossier) }}">Modifier le prêt</a>
        @endif
    </div>
</div>
<style>
    .tableau-echeancier { font-size: 13px; }
    .tableau-echeancier th, .tableau-echeancier td { padding: 9px 7px; white-space: nowrap; }
    .tableau-echeancier th:first-child, .tableau-echeancier td:first-child { padding-left: 20px; }
</style>
<div style="overflow-x:auto;margin:0 -20px">
    <table class="tableau tableau-echeancier">
        <thead>
        <tr>
            <th>N°</th>
            <th>Date</th>
            <th class="nombre">Capital</th>
            <th class="nombre">Intérêts</th>
            <th class="nombre">Mensualité</th>
            <th class="nombre">Pénalités</th>
            <th class="nombre">Payé</th>
            <th class="nombre">Reste</th>
            <th>État</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($echeances as $e)
            @php [$etat, $fond, $texte] = $e->etat(); @endphp
            <tr>
                <td>{{ $e->numero }}</td>
                <td>{{ Format::date($e->date_echeance) }}</td>
                <td class="nombre">{{ Format::ariary((int) $e->capital) }}</td>
                <td class="nombre">{{ Format::ariary((int) $e->interet) }}</td>
                <td class="nombre"><strong style="color:var(--encre)">{{ Format::ariary((int) $e->montant) }}</strong></td>
                <td class="nombre">{!! $e->penalite > 0 ? e(Format::ariary((int) $e->penalite)) : '<span class="discret">—</span>' !!}</td>
                <td class="nombre">{!! $e->payeTotal() > 0 ? e(Format::ariary($e->payeTotal())) : '<span class="discret">—</span>' !!}</td>
                <td class="nombre">{{ Format::ariary(max(0, $e->reste())) }}</td>
                <td><span class="badge" style="background:{{ $fond }};color:{{ $texte }}" @if ($e->soldee_le) title="Soldée le {{ Format::date($e->soldee_le) }}" @endif>{{ $etat }}</span></td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr style="font-weight:700;color:var(--encre)">
            <td colspan="2">Total</td>
            <td class="nombre">{{ Format::ariary($totaux['capital']) }}</td>
            <td class="nombre">{{ Format::ariary($totaux['interet']) }}</td>
            <td class="nombre">{{ Format::ariary($totaux['montant']) }}</td>
            <td class="nombre">{{ Format::ariary($totaux['penalite']) }}</td>
            <td class="nombre">{{ Format::ariary($totaux['paye']) }}</td>
            <td class="nombre">{{ Format::ariary($totaux['reste']) }}</td>
            <td></td>
        </tr>
        </tfoot>
    </table>
</div>
<p class="discret" style="margin:12px 0 0">
    Pénalités : {{ str_replace('.', ',', (string) (float) $dossier->taux_penalite) }} % par mois de retard, calculées au jour près sur ce qui reste dû de chaque échéance en retard
    @if ($contexte->parametre('echeancier_jours_grace') > 0)(après {{ $contexte->parametre('echeancier_jours_grace') }} jours de grâce)@endif,
    recalculées à chaque paiement et chaque matin.
</p>
