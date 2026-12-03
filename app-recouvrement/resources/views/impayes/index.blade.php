@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')

@section('titre', 'Impayés')

@push('styles')
<style>
    .kpis { display: grid; grid-template-columns: 1.3fr 1.3fr repeat(5, 1fr); gap: 10px; margin-bottom: 16px; }
    .kpi { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 12px 14px; color: var(--texte); font-weight: 400; }
    .kpi strong { display: block; font-size: 19px; color: var(--encre); margin-top: 2px; font-variant-numeric: tabular-nums; }
    .kpi span { font-size: 12px; color: var(--secondaire); display: flex; align-items: center; gap: 6px; }
    a.kpi:hover { border-color: #cbd5e1; text-decoration: none; }
    a.kpi.choisi { border-color: var(--outil); box-shadow: 0 0 0 1px var(--outil); }
    .filtres { display: grid; grid-template-columns: 2fr repeat(4, 1fr) auto; gap: 10px; align-items: end; padding: 14px; margin-bottom: 14px; }
    .filtres-bas { display: flex; gap: 16px; align-items: center; flex-wrap: wrap; grid-column: 1 / -1; font-size: 13px; }
    .filtres-bas label { display: inline-flex; gap: 6px; align-items: center; }
    .filtres-bas input[type=number] { width: 70px; height: 30px; }
    .filtres-bas select { width: auto; height: 30px; }
    .client strong { color: var(--encre); display: block; }
    .ligne-lien { cursor: pointer; }
    .barre-lot { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 10px 12px; border-bottom: 1px solid var(--bordure); background: #f8fafc; }
    .barre-lot select { width: auto; min-width: 200px; height: 32px; }
    .client-ligne { display: flex; gap: 10px; align-items: center; }
    @media (max-width: 1000px) { .kpis { grid-template-columns: repeat(2, 1fr); } .filtres { grid-template-columns: 1fr 1fr; } }
    @media (max-width: 860px) {
        .kpis { grid-template-columns: 1fr 1fr; gap: 8px; }
        .kpi strong { font-size: 16px; }
        .filtres { grid-template-columns: 1fr; }
        .tableau td { padding: 10px 8px; }
    }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>Impayés</h1>
            <p class="sous-titre">
                @if ($contexte->estAgent())
                    Vos dossiers, les plus urgents d'abord.
                @elseif ($contexte->estSuperviseur() && $contexte->agence)
                    Dossiers de l'agence {{ $contexte->agence }}.
                @else
                    Dossiers de {{ $contexte->nomOrganisation }}.
                @endif
            </p>
        </div>
        <div class="actions">
            <a class="bouton secondaire" href="{{ route('impayes.export', request()->query()) }}">Exporter (Excel)</a>
            @if ($contexte->peutAgir())
                <a class="bouton secondaire" href="{{ route('dossiers.create') }}" title="Impayé d'un prêt absent de l'état importé">+ Dossier d'impayé</a>
                <a class="bouton outil" href="{{ route('prets.create') }}" title="Prêt avec échéancier calculé par l'outil">+ Nouveau prêt</a>
            @endif
        </div>
    </div>

    <div class="kpis">
        <div class="kpi"><span>Dossiers en cours</span><strong>{{ Format::nombre((int) $totaux->nombre) }}</strong></div>
        <div class="kpi"><span>Montant impayé</span><strong>{{ Format::ariary((int) $totaux->montant) }}</strong></div>
        @foreach (Dossier::tranches() as $code => [$libelle, , , $couleur])
            <a href="{{ route('impayes', array_merge(request()->except(['tranche', 'page']), $filtres['tranche'] === $code ? [] : ['tranche' => $code])) }}"
               @class(['kpi', 'choisi' => $filtres['tranche'] === $code]) title="Filtrer : retard de {{ $libelle }}">
                <span><i class="pastille" style="background:{{ $couleur }}"></i>{{ $libelle }}</span>
                <strong>{{ Format::nombre($parTranche[$code]) }}</strong>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('impayes') }}" class="carte filtres" role="search">
        <div class="champ">
            <label for="q">Rechercher</label>
            <input type="search" id="q" name="q" value="{{ $filtres['q'] }}" placeholder="Nom, n° de prêt, n° client, téléphone">
        </div>
        <div class="champ">
            <label for="tranche">Retard</label>
            <select id="tranche" name="tranche">
                <option value="">Tous</option>
                @foreach (Dossier::tranches() as $code => [$libelle])
                    <option value="{{ $code }}" @selected($filtres['tranche'] === $code)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="champ">
            <label for="agence">Agence</label>
            <select id="agence" name="agence" @disabled(count($contexte->agencesVisibles()) < 2)>
                <option value="">Toutes</option>
                @foreach ($contexte->agencesVisibles() as $agence)
                    <option @selected($filtres['agence'] === $agence)>{{ $agence }}</option>
                @endforeach
            </select>
        </div>
        <div class="champ">
            <label for="agent">Agent</label>
            <select id="agent" name="agent" @disabled($contexte->estAgent())>
                <option value="">Tous</option>
                <option value="aucun" @selected($filtres['agent'] === 'aucun')>Non affectés</option>
                @foreach ($agents as $agent)
                    <option value="{{ $agent->identifiant }}" @selected($filtres['agent'] === $agent->identifiant)>{{ $agent->nom }}</option>
                @endforeach
            </select>
        </div>
        <div class="champ">
            <label for="tri">Trier par</label>
            <select id="tri" name="tri">
                @foreach ($tris as $code => $libelle)
                    <option value="{{ $code }}" @selected($filtres['tri'] === $code)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <button class="bouton" type="submit">Filtrer</button>
        <div class="filtres-bas">
            <label>Sans action depuis <input type="number" name="sans_action" min="1" max="3650" value="{{ $filtres['sans_action'] }}"> jours</label>
            <label>Retard de plus de <input type="number" name="jours_min" min="1" max="3650" value="{{ $filtres['jours_min'] }}"> jours</label>
            <label><input type="checkbox" name="promesse" value="1" @checked($filtres['promesse'])> Avec promesse en cours</label>
            <label><input type="checkbox" name="jamais_relance" value="1" @checked($filtres['jamais_relance'])> Jamais relancé</label>
            <label>Statut
                <select name="statut">
                    <option value="en_cours" @selected($filtres['statut'] === 'en_cours')>En cours</option>
                    <option value="a_jour" @selected($filtres['statut'] === 'a_jour')>À jour (prêts avec échéancier)</option>
                    <option value="regularise" @selected($filtres['statut'] === 'regularise')>Régularisés ou soldés</option>
                    <option value="tous" @selected($filtres['statut'] === 'tous')>Tous</option>
                </select>
            </label>
            @if ($filtreActif)
                <a href="{{ route('impayes') }}">Effacer les filtres</a>
            @endif
        </div>
    </form>

    @php
        // Sélection de dossiers : affectation par lot (superviseur, administrateur) et lettres de relance par lot (lot 3)
        $parLot = ($contexte->peutAffecter() || $modelesLettres) && $dossiers->isNotEmpty();
        $formLot = $contexte->peutAffecter() ? 'form-lot' : 'form-lettres';
    @endphp
    @if ($parLot)
        <form method="POST" action="{{ $contexte->peutAffecter() ? route('dossiers.affecter-lot') : route('lettres.lot') }}" id="{{ $formLot }}" @unless ($contexte->peutAffecter()) target="_blank" @endunless>@csrf</form>
    @endif
    @error('dossiers')<div class="alerte erreur">{{ $message }}</div>@enderror
    @error('agent')<div class="alerte erreur">{{ $message }}</div>@enderror

    <div class="carte" style="padding:0;overflow-x:auto">
        @if ($parLot)
            <div class="barre-lot">
                <span class="discret" id="compte-lot">Cochez des dossiers</span>
                @if ($contexte->peutAffecter())
                    <select name="agent" form="form-lot" aria-label="Agent à qui affecter les dossiers cochés">
                        <option value="">Retirer l'affectation</option>
                        @foreach ($agents as $agent)
                            <option value="{{ $agent->identifiant }}">{{ $agent->nom }}@if ($agent->agence) · {{ $agent->agence }}@endif</option>
                        @endforeach
                    </select>
                    <button class="bouton petit bouton-selection" type="submit" form="form-lot" id="bouton-lot" disabled>Affecter</button>
                @endif
                @if ($modelesLettres)
                    <span style="margin-left:auto;display:inline-flex;gap:8px;align-items:center">
                        <select name="modele" form="{{ $formLot }}" aria-label="Modèle de lettre à imprimer pour les dossiers cochés">
                            @foreach ($modelesLettres as $code => $m)
                                <option value="{{ $code }}">{{ $m['libelle'] }}</option>
                            @endforeach
                        </select>
                        <button class="bouton petit secondaire bouton-selection" type="submit" form="{{ $formLot }}" formaction="{{ route('lettres.lot') }}" formtarget="_blank" id="bouton-lettres" disabled>Imprimer les lettres (PDF)</button>
                    </span>
                @endif
            </div>
        @endif
        @if ($dossiers->isEmpty())
            <div style="padding:40px;text-align:center">
                @if ($filtreActif)
                    <p>Aucun dossier ne correspond à ces filtres.</p>
                @elseif ($contexte->estAgent())
                    <p>Aucun dossier ne vous est affecté pour l'instant.</p>
                @else
                    <p style="margin:0 0 6px;color:var(--encre);font-weight:600">Aucun dossier en impayé.</p>
                    <p class="discret" style="margin:0">
                        @if ($contexte->peutImporter())
                            Importez l'état des impayés de votre système bancaire (<a href="{{ route('imports.index') }}">Imports</a>) ou créez un dossier à la main.
                        @else
                            Les dossiers apparaissent après l'import de l'état des impayés par un administrateur.
                        @endif
                    </p>
                @endif
            </div>
        @else
            <table class="tableau">
                <thead>
                <tr>
                    @if ($parLot)<th style="width:32px"><input type="checkbox" id="tout-cocher" aria-label="Cocher tous les dossiers de la page"></th>@endif
                    <th>Client</th>
                    <th class="cache-mobile">Agence</th>
                    <th class="cache-mobile">Agent</th>
                    <th class="nombre">Impayé</th>
                    <th>Retard</th>
                    <th class="cache-mobile">Dernière action</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($dossiers as $d)
                    @php [$libelleTranche, $couleur] = Dossier::libelleTranche($d->joursRetard()); @endphp
                    <tr>
                        @if ($parLot)<td><input type="checkbox" name="dossiers[]" value="{{ $d->id }}" form="{{ $formLot }}" class="case-lot" aria-label="Cocher {{ $d->debiteur->nom }}"></td>@endif
                        <td class="client"><div class="client-ligne"><x-photo :debiteur="$d->debiteur" :taille="32" /><div>
                            <a href="{{ route('dossiers.show', $d) }}"><strong>{{ $d->debiteur->nom }}</strong></a>
                            <span class="discret">Prêt {{ $d->numero_pret }}@if ($d->debiteur->telephone) · {{ $d->debiteur->telephone }}@endif</span>
                            @if ($d->promesse_en_cours)<span class="badge vert" style="margin-left:4px">Promesse</span>@endif
                            @unless ($d->estEnCours())<span class="badge" style="margin-left:4px">{{ $d->libelleStatut() }}</span>@endunless
                        </div></div></td>
                        <td class="cache-mobile">{{ $d->agence }}</td>
                        <td class="cache-mobile">{!! $d->agent_nom ? e($d->agent_nom) : '<span class="discret">Non affecté</span>' !!}</td>
                        <td class="nombre"><strong style="color:var(--encre)">{{ Format::ariary($d->montant_impaye) }}</strong></td>
                        <td><span class="badge" title="{{ $libelleTranche }}"><i class="pastille" style="background:{{ $couleur }}"></i>{{ $d->joursRetard() }} j</span></td>
                        <td class="discret cache-mobile">{{ $d->derniere_action_le ? $d->derniere_action_le->diffForHumans() : 'Aucune' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($dossiers->hasPages())
        <div class="pagination">
            <span class="discret" style="margin-right:auto;align-self:center">{{ $dossiers->firstItem() }}–{{ $dossiers->lastItem() }} sur {{ Format::nombre($dossiers->total()) }}</span>
            @if ($dossiers->previousPageUrl())<a class="bouton secondaire petit" href="{{ $dossiers->previousPageUrl() }}">← Précédents</a>@endif
            @if ($dossiers->nextPageUrl())<a class="bouton secondaire petit" href="{{ $dossiers->nextPageUrl() }}">Suivants →</a>@endif
        </div>
    @endif

    @if ($parLot)
        <script>
            // Sélection par lot (affectation, lettres) : compteur et boutons actifs dès qu'un dossier est coché
            const cases = [...document.querySelectorAll('.case-lot')];
            const majLot = () => {
                const n = cases.filter((c) => c.checked).length;
                document.querySelectorAll('.bouton-selection').forEach((b) => { b.disabled = n === 0; });
                document.getElementById('compte-lot').textContent = n ? n + ' dossier' + (n > 1 ? 's' : '') + ' coché' + (n > 1 ? 's' : '') : 'Cochez des dossiers';
            };
            cases.forEach((c) => c.addEventListener('change', majLot));
            document.getElementById('tout-cocher').addEventListener('change', (e) => { cases.forEach((c) => { c.checked = e.target.checked; }); majLot(); });
        </script>
    @endif
@endsection
