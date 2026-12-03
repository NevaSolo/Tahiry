@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')

@section('titre', $debiteur->nom)

@push('styles')
<style>
    .entete-client { display: flex; gap: 14px; align-items: center; }
    .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
    .kpi { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 12px 14px; }
    .kpi strong { display: block; font-size: 19px; color: var(--encre); margin-top: 2px; font-variant-numeric: tabular-nums; }
    .kpi span { font-size: 12px; color: var(--secondaire); }
    .colonnes { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; align-items: start; }
    .colonnes > div { display: flex; flex-direction: column; gap: 16px; }
    .coordonnees dt { font-size: 12px; color: var(--secondaire); margin-top: 10px; }
    .coordonnees dt:first-child { margin-top: 0; }
    .coordonnees dd { margin: 2px 0 0; color: var(--encre); }
    .historique { list-style: none; margin: 0; padding: 0; }
    .historique li { position: relative; padding: 0 0 16px 24px; border-left: 2px solid var(--bordure); margin-left: 6px; }
    .historique li:last-child { border-left-color: transparent; padding-bottom: 0; }
    .historique .point { position: absolute; left: -7px; top: 2px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #fff; }
    .historique .titre { color: var(--encre); font-weight: 600; }
    .historique .annule .titre { text-decoration: line-through; color: var(--secondaire); }
    .historique p { margin: 3px 0 0; }
    @media (max-width: 1000px) { .colonnes { grid-template-columns: 1fr; } .kpis { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 860px) { .kpi strong { font-size: 16px; } .tableau td { padding: 10px 8px; } }
</style>
@endpush

@section('contenu')
    @php
        $telephone = $debiteur->telephone ? preg_replace('/[^0-9+]/', '', $debiteur->telephone) : null;
        $couleurs = ['relance' => '#0f766e', 'paiement' => '#16a34a', 'lettre' => '#b45309'];
        $nbEnCours = $prets->filter->estEnCours()->count();
    @endphp

    <div class="titre-page">
        <div>
            <p class="discret" style="margin:0 0 4px"><a href="{{ route('clients') }}">← Clients</a></p>
            <div class="entete-client">
                @if ($debiteur->photo)
                    <a href="{{ route('pieces.show', $debiteur->photo) }}" target="_blank" rel="noopener" title="Ouvrir la photo d'identité"><x-photo :debiteur="$debiteur" :taille="56" /></a>
                @else
                    <x-photo :debiteur="$debiteur" :taille="56" />
                @endif
                <h1>{{ $debiteur->nom }}</h1>
                @if ($telephone)
                    <a class="bouton-appel seul-mobile" href="tel:{{ $telephone }}" aria-label="Appeler le client">✆</a>
                @endif
            </div>
            <p class="sous-titre">
                Client {{ $debiteur->numero_client }}
                @if ($nbEnCours > 0)
                    <span class="badge orange">{{ $nbEnCours }} prêt{{ $nbEnCours > 1 ? 's' : '' }} en impayé</span>
                @else
                    <span class="badge vert">À jour</span>
                @endif
            </p>
        </div>
        @if ($contexte->peutAgir())
            <div class="actions"><a class="bouton outil" href="{{ route('prets.create', ['client' => $debiteur->id]) }}">+ Nouveau prêt pour ce client</a></div>
        @endif
    </div>

    <div class="kpis">
        <div class="kpi"><span>Impayé en cours</span><strong>{{ Format::ariary($impaye) }}</strong></div>
        <div class="kpi"><span>Plus grand retard</span><strong>{{ $retardMax === null ? '—' : $retardMax.' j' }}</strong></div>
        <div class="kpi"><span>Prêts suivis</span><strong>{{ $prets->count() }}</strong></div>
        <div class="kpi"><span>Total payé (enregistré)</span><strong>{{ Format::ariary($totalPaye) }}</strong></div>
    </div>

    <div class="colonnes">
        <div>
            <section class="carte" style="padding:0;overflow-x:auto">
                <h2 style="padding:16px 20px 0">Prêts</h2>
                <table class="tableau">
                    <thead>
                    <tr>
                        <th>Prêt</th>
                        <th class="cache-mobile">Agence</th>
                        <th class="cache-mobile">Agent</th>
                        <th class="nombre">Impayé</th>
                        <th>Situation</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($prets as $p)
                        <tr>
                            <td>
                                <a href="{{ route('dossiers.show', $p) }}"><strong>{{ $p->numero_pret }}</strong></a>
                                @if ($p->produit)<span class="discret" style="display:block">{{ $p->produit }}</span>@endif
                            </td>
                            <td class="cache-mobile">{{ $p->agence }}</td>
                            <td class="cache-mobile">{!! $p->agent_nom ? e($p->agent_nom) : '<span class="discret">Non affecté</span>' !!}</td>
                            <td class="nombre"><strong style="color:var(--encre)">{{ Format::ariary((int) $p->montant_impaye) }}</strong></td>
                            <td>
                                @if ($p->statut === Dossier::A_JOUR)
                                    <span class="badge vert">À jour</span>
                                    @if ($p->mensualite)<span class="discret" style="display:block">{{ Format::ariary((int) $p->mensualite) }} / mois</span>@endif
                                @elseif ($p->estEnCours())
                                    @php [$libelleTranche, $couleur] = Dossier::libelleTranche($p->joursRetard()); @endphp
                                    <span class="badge" title="{{ $libelleTranche }}"><i class="pastille" style="background:{{ $couleur }}"></i>{{ $p->joursRetard() }} j</span>
                                    @if ($p->promesse_en_cours)<span class="badge vert">Promesse</span>@endif
                                @else
                                    <span class="badge vert">{{ $p->libelleStatut() }} le {{ Format::date($p->regularise_le) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>

            <section class="carte">
                <h2>Dernières actions</h2>
                @if ($actions->isEmpty())
                    <p class="discret" style="margin:0">Aucune relance, aucun paiement ni aucune lettre pour l’instant.</p>
                @else
                    <ul class="historique">
                        @foreach ($actions as $a)
                            <li @class(['annule' => $a['annule'] ?? false])>
                                <span class="point" style="background:{{ $couleurs[$a['genre']] }}"></span>
                                <span class="titre">{{ $a['titre'] }}</span>
                                <p class="discret">
                                    {{ Format::dateHeure($a['le']) }} · {{ $a['auteur'] }} ·
                                    <a href="{{ route('dossiers.show', $a['dossier_id']) }}">prêt {{ $numeros[$a['dossier_id']] }}</a>
                                </p>
                                @if ($a['detail'])<p>{{ $a['detail'] }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div>
            <section class="carte">
                <h2>Coordonnées</h2>
                <dl class="coordonnees" style="margin:0">
                    <dt>Téléphone</dt>
                    <dd>@if ($telephone)<a href="tel:{{ $telephone }}">{{ $debiteur->telephone }}</a>@else<span class="discret">Non renseigné</span>@endif</dd>
                    <dt>Adresse</dt>
                    <dd>{!! $debiteur->adresse ? e($debiteur->adresse) : '<span class="discret">Non renseignée</span>' !!}</dd>
                    <dt>Numéro client</dt>
                    <dd>{{ $debiteur->numero_client }}</dd>
                </dl>
                <p class="discret" style="margin:12px 0 0">Coordonnées reprises de l’état des impayés ou du dossier saisi à la main.</p>
            </section>

            @if ($promesses->isNotEmpty())
                <section class="carte">
                    <h2>Promesses en cours</h2>
                    @foreach ($promesses as $pr)
                        <p style="margin:0 0 8px">
                            <strong style="color:var(--encre)">{{ Format::ariary((int) $pr->montant) }}</strong> le {{ Format::date($pr->echeance) }}
                            <span class="discret">· {{ $pr->etat() }} · <a href="{{ route('dossiers.show', $pr->dossier_id) }}">prêt {{ $numeros[$pr->dossier_id] }}</a></span>
                        </p>
                    @endforeach
                </section>
            @endif
        </div>
    </div>
@endsection
