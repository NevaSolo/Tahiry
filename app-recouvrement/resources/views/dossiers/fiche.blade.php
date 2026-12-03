@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')
@use('App\Models\Relance')
@use('App\Models\Paiement')
@use('App\Models\Piece')

@php
    [$libelleTranche, $couleur] = Dossier::libelleTranche($dossier->joursRetard());
    $peutAgir = $contexte->peutAgir();
    $enCours = $dossier->estEnCours();
    $peutRegulariser = $peutAgir && $enCours && ! $dossier->avec_echeancier && ! ($contexte->estAgent() && $dossier->origine === Dossier::ORIGINE_IMPORT);
    $couleurs = ['relance' => '#ea580c', 'paiement' => '#16a34a', 'modification' => '#64748b', 'affectation' => '#0f766e', 'import' => '#94a3b8',
        'creation' => '#94a3b8', 'piece' => '#7c3aed', 'promesse' => '#0284c7', 'lettre' => '#b45309'];
    $telephone = $dossier->debiteur->telephone ? preg_replace('/[^0-9+]/', '', $dossier->debiteur->telephone) : null;
    $resultatChoisi = old('resultat', 'joint');
    // Prêt avec échéancier : paiement possible tant qu'il n'est pas soldé (y compris par avance)
    $echeancier = $dossier->avec_echeancier;
    $peutPayer = $echeancier ? $dossier->statut !== Dossier::REGULARISE : $enCours;
    $resteAPayer = $echeancier ? $echeances->sum(fn ($e) => max(0, $e->reste())) : null;
    $prochaine = $echeancier ? $echeances->first(fn ($e) => $e->reste() > 0 && ! $e->estEnRetard()) : null;
    $payees = $echeancier ? $echeances->filter(fn ($e) => $e->reste() <= 0)->count() : 0;
@endphp

@section('titre', $dossier->debiteur->nom)

@push('styles')
<style>
    .colonnes { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 16px; align-items: start; }
    .colonnes > div { display: flex; flex-direction: column; gap: 16px; }
    .impaye { display: flex; gap: 24px; align-items: center; flex-wrap: wrap; }
    .impaye .total { font-size: 28px; font-weight: 700; color: var(--encre); font-variant-numeric: tabular-nums; }
    .detail { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--bordure); }
    .detail span, dl dt { font-size: 12px; color: var(--secondaire); }
    .detail strong { display: block; color: var(--encre); font-variant-numeric: tabular-nums; }
    dl { margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 8px 14px; }
    dl dd { margin: 0; color: var(--encre); text-align: right; word-break: break-word; }
    details.action { border: 1px solid var(--bordure); border-radius: 10px; background: #fff; }
    details.action > summary { list-style: none; cursor: pointer; padding: 14px 20px; font-weight: 600; color: var(--encre); display: flex; justify-content: space-between; }
    details.action > summary::after { content: '+'; color: var(--secondaire); font-size: 18px; line-height: 1; }
    details.action[open] > summary::after { content: '–'; }
    details.action > form { padding: 0 20px 20px; }
    .historique { list-style: none; margin: 0; padding: 0; }
    .historique li { position: relative; padding: 0 0 18px 24px; border-left: 2px solid var(--bordure); margin-left: 6px; }
    .historique li:last-child { border-left-color: transparent; padding-bottom: 0; }
    .historique .point { position: absolute; left: -7px; top: 2px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #fff; }
    .historique .titre { color: var(--encre); font-weight: 600; }
    .historique .annule .titre { text-decoration: line-through; color: var(--secondaire); }
    .historique p { margin: 3px 0 0; }
    .tel { font-size: 16px; }
    .entete-dossier { display: flex; gap: 14px; align-items: center; }
    .onglets-fiche { display: flex; gap: 20px; border-bottom: 1px solid var(--bordure); margin: -4px 0 16px; }
    .onglets-fiche a { padding: 8px 0; color: var(--texte); font-weight: 500; }
    .onglets-fiche a.actif { color: var(--primaire); font-weight: 600; box-shadow: inset 0 -2px 0 var(--primaire); }
    .onglets-fiche a:hover { text-decoration: none; }
    .pieces { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; }
    .piece { border: 1px solid var(--bordure); border-radius: 8px; overflow: hidden; background: #fff; display: flex; flex-direction: column; }
    .piece .apercu { height: 110px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; color: var(--secondaire); font-weight: 700; }
    .piece .apercu img { width: 100%; height: 100%; object-fit: cover; }
    .piece .texte { padding: 8px 10px; font-size: 12px; flex: 1; }
    .piece .texte strong { display: block; color: var(--encre); font-size: 13px; }
    .vignette-historique { margin-top: 6px; width: 72px; height: 72px; border-radius: 6px; object-fit: cover; border: 1px solid var(--bordure); }
    @media (max-width: 860px) {
        .colonnes { grid-template-columns: 1fr; }
        .impaye { gap: 14px; }
        .impaye .total { font-size: 24px; }
        details.action > summary { padding: 14px; }
        details.action > form { padding: 0 14px 14px; }
    }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <p class="discret" style="margin:0 0 4px">
                @if ($contexte->aUneFile() && $dossier->agent_identifiant === $contexte->identifiant)
                    <a href="{{ route('file') }}">← Ma file</a> · <a href="{{ route('impayes') }}">Impayés</a>
                @else
                    <a href="{{ route('impayes') }}">← Impayés</a>
                @endif
            </p>
            <div class="entete-dossier">
                @if ($dossier->debiteur->photo)
                    <a href="{{ route('pieces.show', $dossier->debiteur->photo) }}" target="_blank" rel="noopener" title="Ouvrir la photo d'identité"><x-photo :debiteur="$dossier->debiteur" :taille="56" /></a>
                @else
                    <x-photo :debiteur="$dossier->debiteur" :taille="56" />
                @endif
                <h1>{{ $dossier->debiteur->nom }}</h1>
                @if ($telephone)
                    <a class="bouton-appel seul-mobile" href="tel:{{ $telephone }}" aria-label="Appeler le client">✆</a>
                @endif
            </div>
            <p class="sous-titre">
                Prêt {{ $dossier->numero_pret }} · <a href="{{ route('clients.show', $dossier->debiteur) }}" title="Fiche du client : tous ses prêts">Client {{ $dossier->debiteur->numero_client }}</a> · {{ $dossier->agence }}
                @if ($enCours)
                    <span class="badge orange">{{ $echeancier ? 'Échéance en retard' : 'En cours' }}</span>
                @elseif ($dossier->statut === Dossier::A_JOUR)
                    <span class="badge vert">À jour</span>
                @else
                    <span class="badge vert">{{ $echeancier ? 'Soldé' : 'Régularisé' }} le {{ Format::date($dossier->regularise_le) }}</span>
                @endif
                <span class="badge">{{ $echeancier ? 'Prêt avec échéancier' : ($dossier->origine === Dossier::ORIGINE_MANUELLE ? 'Saisi à la main' : 'Importé') }}</span>
                @if ($promesse && $promesse->statut !== 'tenue')
                    @php [$fond, $texteBadge] = $promesse->couleurs(); @endphp
                    <span class="badge" style="background:{{ $fond }};color:{{ $texteBadge }}">Promesse {{ mb_strtolower($promesse->etat()) }} · {{ Format::ariary($promesse->montant) }} le {{ Format::date($promesse->echeance) }}</span>
                @endif
            </p>
        </div>
        <div class="actions">
            @if ($contexte->peutModifier($dossier))
                <a class="bouton secondaire" href="{{ route('dossiers.edit', $dossier) }}">Modifier</a>
            @endif
            @if ($peutRegulariser)
                <form method="POST" action="{{ route('dossiers.regulariser', $dossier) }}" onsubmit="return confirm('Marquer ce dossier comme régularisé ? Il sortira de la liste des impayés en cours.')">
                    @csrf
                    <button class="bouton secondaire" type="submit">Marquer comme régularisé</button>
                </form>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alerte erreur" role="alert">
            @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
        </div>
    @endif

    <div class="colonnes">
        <div>
            @if ($echeancier)
                <section class="carte">
                    <div class="impaye">
                        <div>
                            <span class="discret">Mensualité</span>
                            <div class="total">{{ Format::ariary((int) $dossier->mensualite) }}</div>
                        </div>
                        <div>
                            <span class="discret">Échéances payées</span>
                            <div style="color:var(--encre);font-weight:600">{{ $payees }} sur {{ $echeances->count() }}</div>
                        </div>
                        <div>
                            <span class="discret">Prochaine échéance</span>
                            <div style="color:var(--encre);font-weight:600">{{ $prochaine ? Format::date($prochaine->date_echeance).' · '.Format::ariary($prochaine->reste()) : '—' }}</div>
                        </div>
                        <div>
                            <span class="discret">Reste à payer</span>
                            <div style="color:var(--encre);font-weight:600">{{ Format::ariary((int) $resteAPayer) }}</div>
                        </div>
                    </div>
                    <p class="discret" style="margin:10px 0 0">
                        {{ Format::ariary((int) $dossier->montant_prete) }} sur {{ $dossier->duree_mois }} mois à {{ str_replace('.', ',', (string) (float) $dossier->taux_annuel) }} % par an
                        ({{ mb_strtolower(explode(' (', Dossier::METHODES[$dossier->methode_interets] ?? '')[0]) }}) · pénalité {{ str_replace('.', ',', (string) (float) $dossier->taux_penalite) }} % par mois de retard ·
                        <a href="{{ route('dossiers.show', [$dossier, 'onglet' => 'echeancier']) }}">Voir l’échéancier</a> ·
                        <a href="{{ route('prets.echeancier-pdf', $dossier) }}" target="_blank" rel="noopener">Imprimer pour le client (PDF)</a>
                    </p>
                </section>
            @endif

            @if (! $echeancier || $enCours)
            <section class="carte">
                <div class="impaye">
                    <div>
                        <span class="discret">{{ $echeancier ? 'Échéances en retard' : 'Montant impayé' }}</span>
                        <div class="total">{{ Format::ariary($dossier->montant_impaye) }}</div>
                    </div>
                    <div>
                        <span class="discret">Retard</span>
                        <div><span class="badge" style="font-size:13px"><i class="pastille" style="background:{{ $couleur }}"></i>{{ $dossier->joursRetard() }} jours · {{ $libelleTranche }}</span></div>
                    </div>
                    <div>
                        <span class="discret">Premier impayé</span>
                        <div style="color:var(--encre);font-weight:600">{{ Format::date($dossier->date_premier_impaye) }}</div>
                    </div>
                    @if ($totalPaye > 0)
                        <div>
                            <span class="discret">Déjà payé</span>
                            <div style="color:var(--succes);font-weight:600">{{ Format::ariary((int) $totalPaye) }}</div>
                        </div>
                    @endif
                </div>
                @if ($dossier->impaye_capital + $dossier->impaye_interets + $dossier->impaye_penalites > 0)
                    <div class="detail">
                        <div><span>Capital</span><strong>{{ Format::ariary($dossier->impaye_capital) }}</strong></div>
                        <div><span>Intérêts</span><strong>{{ Format::ariary($dossier->impaye_interets) }}</strong></div>
                        <div><span>Pénalités</span><strong>{{ Format::ariary($dossier->impaye_penalites) }}</strong></div>
                    </div>
                @endif
            </section>
            @endif

            @if ($peutAgir)
                <details class="action" @if (old('type') || ($enCours && ! old('moyen') && $onglet === 'historique')) open @endif>
                    <summary>Enregistrer une relance</summary>
                    <form method="POST" action="{{ route('dossiers.relance', $dossier) }}" enctype="multipart/form-data">
                        @csrf
                        <fieldset style="border:0;padding:0;margin:0 0 12px">
                            <legend class="etiquette" style="margin-bottom:6px">Type</legend>
                            <div class="pastilles">
                                @foreach (Relance::TYPES as $code => $libelle)
                                    <label><input type="radio" name="type" value="{{ $code }}" @checked(old('type', 'appel') === $code) required><span>{{ $libelle }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset style="border:0;padding:0;margin:0">
                            <legend class="etiquette" style="margin-bottom:6px">Résultat</legend>
                            <div class="pastilles">
                                @foreach (Relance::RESULTATS as $code => $libelle)
                                    <label><input type="radio" name="resultat" value="{{ $code }}" @checked($resultatChoisi === $code) required><span>{{ $libelle }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="grille g2" id="bloc-promesse" style="margin-top:12px" @if ($resultatChoisi !== 'promesse') hidden @endif>
                            <x-champ nom="montant_promis" libelle="Montant promis (Ar)" :valeur="old('montant_promis')" inputmode="numeric" />
                            <x-champ nom="date_promise" type="date" libelle="Date promise" :valeur="old('date_promise')" :min="now()->toDateString()" />
                        </div>
                        <div class="champ" style="margin-top:12px">
                            <label for="commentaire">Commentaire</label>
                            <textarea id="commentaire" name="commentaire" maxlength="2000" placeholder="Ce que le client a dit, prochaine étape…">{{ old('commentaire') }}</textarea>
                        </div>
                        <div class="champ" style="margin-top:12px">
                            <label for="photo">Photo (facultatif) : visite, document remis…</label>
                            <input type="file" id="photo" name="photo" accept="image/*,application/pdf" capture="environment" data-reduire @class(['invalide' => $errors->has('photo')])>
                        </div>
                        <p class="discret">La date et votre nom sont enregistrés automatiquement. Une relance ne peut plus être modifiée ensuite.</p>
                        <button class="bouton outil" type="submit">Enregistrer la relance</button>
                    </form>
                </details>

                @if ($peutPayer)
                    <details class="action" @if (old('moyen')) open @endif>
                        <summary>Enregistrer un paiement</summary>
                        <form method="POST" action="{{ route('dossiers.paiement', $dossier) }}" enctype="multipart/form-data">
                            @csrf
                            <div class="grille g2">
                                <x-champ nom="montant" libelle="Montant (Ar)" :valeur="old('montant')" inputmode="numeric" :aide="$echeancier ? 'En retard : '.Format::ariary($dossier->montant_impaye).' · reste à payer : '.Format::ariary((int) $resteAPayer) : 'Impayé actuel : '.Format::ariary($dossier->montant_impaye)" />
                                <x-champ nom="date_paiement" type="date" libelle="Date du paiement" :valeur="old('date_paiement', now()->toDateString())" :max="now()->toDateString()" />
                                <div class="champ">
                                    <label for="moyen">Moyen</label>
                                    <select id="moyen" name="moyen" required>
                                        @foreach (Paiement::MOYENS as $code => $libelle)
                                            <option value="{{ $code }}" @selected(old('moyen') === $code)>{{ $libelle }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <x-champ nom="reference" libelle="Référence (facultatif)" :valeur="old('reference')" placeholder="N° de transaction, de chèque…" />
                                <div class="champ">
                                    <label for="recu">Reçu ou capture (facultatif)</label>
                                    <input type="file" id="recu" name="recu" accept="image/*,application/pdf" data-reduire @class(['invalide' => $errors->has('recu')])>
                                </div>
                            </div>
                            <p class="discret">
                                @if ($echeancier)
                                    Le paiement règle d’abord les échéances en retard, de la plus ancienne à la plus récente (pénalités, intérêts, puis capital), puis les suivantes par avance.
                                @else
                                    Le paiement est déduit des pénalités, puis des intérêts, puis du capital.
                                @endif
                                Une erreur se corrige par une annulation motivée.
                            </p>
                            <button class="bouton" type="submit">Enregistrer le paiement</button>
                        </form>
                    </details>
                @endif
            @endif

            <section class="carte">
                <nav class="onglets-fiche" aria-label="Contenu du dossier">
                    <a href="{{ route('dossiers.show', $dossier) }}" @class(['actif' => $onglet === 'historique'])>Historique</a>
                    @if ($echeancier)
                        <a href="{{ route('dossiers.show', [$dossier, 'onglet' => 'echeancier']) }}" @class(['actif' => $onglet === 'echeancier'])>Échéancier ({{ $echeances->count() }})</a>
                    @endif
                    <a href="{{ route('dossiers.show', [$dossier, 'onglet' => 'pieces']) }}" @class(['actif' => $onglet === 'pieces'])>Pièces jointes ({{ $pieces->count() }})</a>
                </nav>

                @if ($onglet === 'pieces')
                    @include('dossiers.pieces')
                @elseif ($onglet === 'echeancier')
                    @include('dossiers.echeancier')
                @else
                <ul class="historique">
                    @foreach ($historique as $e)
                        @php $annule = isset($e['paiement']) && $e['paiement']->estAnnule(); @endphp
                        <li @class(['annule' => $annule])>
                            <span class="point" style="background:{{ $couleurs[$e['genre']] }}"></span>
                            <div class="titre">{{ $e['titre'] }}</div>
                            @if (! empty($e['texte']))<p>{{ $e['texte'] }}</p>@endif
                            @if (! empty($e['detail']))<p class="discret">{{ $e['detail'] }}</p>@endif
                            @if (isset($e['piece']) && ! $e['piece']->estSupprimee())
                                <a href="{{ route('pieces.show', $e['piece']) }}" target="_blank" rel="noopener">
                                    @if ($e['piece']->miniature)<img class="vignette-historique" src="{{ route('pieces.miniature', $e['piece']) }}" alt="{{ $e['piece']->libelle() }}" loading="lazy">@else Ouvrir le document @endif
                                </a>
                            @endif
                            <p class="discret">{{ Format::dateHeure($e['le']) }}@if ($e['auteur']) · {{ $e['auteur'] }}@endif</p>
                            @if ($annule)
                                <p class="discret" style="color:var(--danger)">Annulé le {{ Format::dateHeure($e['paiement']->annule_le) }} par {{ $e['paiement']->annule_par_nom }} : {{ $e['paiement']->motif_annulation }}</p>
                            @elseif (isset($e['paiement']) && $e['paiement']->source === 'manuel' && $peutAgir
                                && (! $contexte->estAgent() || $e['paiement']->auteur_identifiant === $contexte->identifiant))
                                <details style="margin-top:6px">
                                    <summary class="discret" style="cursor:pointer">Annuler ce paiement</summary>
                                    <form method="POST" action="{{ route('paiements.annuler', $e['paiement']) }}" style="display:flex;gap:8px;margin-top:6px">
                                        @csrf
                                        <input type="text" name="motif" required minlength="5" maxlength="255" placeholder="Motif (ex. : saisi en double)" aria-label="Motif de l'annulation">
                                        <button class="bouton danger petit" type="submit">Annuler</button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @endif
            </section>
        </div>

        <div>
            @if ($actionProposee)
                @php
                    $ap = $actionProposee;
                    $lettrePermise = $ap['modele'] && array_key_exists($ap['modele'], $modelesLettres);
                @endphp
                <section class="carte action-proposee">
                    <p class="discret" style="margin:0 0 4px">Action proposée · {{ $dossier->joursRetard() }} j de retard</p>
                    <p style="margin:0 0 4px;font-size:15px;font-weight:700;color:var(--encre)">{{ $ap['action'] }}</p>
                    <p class="discret" style="margin:0 0 10px">À partir de {{ $ap['jours'] }} j · {{ $ap['qui'] }}</p>
                    @if ($ap['faite'])
                        <p style="margin:0 0 8px;color:#166534;font-size:13px">✓ Lettre déjà imprimée le {{ Format::date($ap['faite']->cree_le) }} par {{ $ap['faite']->auteur_nom }}.</p>
                    @elseif ($lettrePermise)
                        <form method="POST" action="{{ route('lettres.imprimer', $dossier) }}" target="_blank" style="margin:0 0 8px">
                            @csrf
                            <input type="hidden" name="modele" value="{{ $ap['modele'] }}">
                            <button class="bouton outil" type="submit" style="width:100%;justify-content:center">Imprimer : {{ mb_strtolower($modelesLettres[$ap['modele']]['libelle']) }}</button>
                        </form>
                    @elseif ($ap['modele'] && $peutAgir)
                        <p class="discret" style="margin:0 0 8px">Lettre à demander à votre superviseur.</p>
                    @elseif ($ap['code'] === 'appel' && $telephone && $peutAgir)
                        <a class="bouton outil" href="tel:{{ $telephone }}" style="width:100%;justify-content:center;margin-bottom:8px">Appeler le client</a>
                    @endif
                    @if ($ap['suivante'])
                        <p class="discret" style="margin:0;font-size:12px">Ensuite, à {{ $ap['suivante']['jours'] }} j : {{ mb_strtolower($ap['suivante']['action']) }}.</p>
                    @endif
                </section>
            @endif
            <section class="carte">
                <h2>Client</h2>
                @if ($dossier->debiteur->telephone)
                    <p style="margin:0 0 12px"><a class="tel" href="tel:{{ preg_replace('/[^0-9+]/', '', $dossier->debiteur->telephone) }}">📞 {{ $dossier->debiteur->telephone }}</a></p>
                @endif
                <dl>
                    <dt>N° client</dt><dd>{{ $dossier->debiteur->numero_client }}</dd>
                    <dt>Adresse</dt><dd>{{ $dossier->debiteur->adresse ?: '—' }}</dd>
                </dl>
            </section>

            <section class="carte">
                <h2>Prêt</h2>
                <dl>
                    <dt>Produit</dt><dd>{{ $dossier->produit ?: '—' }}</dd>
                    <dt>Déblocage</dt><dd>{{ Format::date($dossier->date_deblocage) }}</dd>
                    <dt>Montant prêté</dt><dd>{{ Format::ariary($dossier->montant_prete) }}</dd>
                    <dt>Capital restant dû</dt><dd>{{ Format::ariary($dossier->capital_restant_du) }}</dd>
                    <dt>Agence</dt><dd>{{ $dossier->agence }}</dd>
                </dl>
            </section>

            <section class="carte">
                <h2>Agent</h2>
                <p style="margin:0 0 10px;color:var(--encre)">{{ $dossier->agent_nom ?? 'Non affecté' }}</p>
                @if ($contexte->peutAffecter())
                    <form method="POST" action="{{ route('dossiers.affecter', $dossier) }}" style="display:flex;gap:8px">
                        @csrf
                        <select name="agent" aria-label="Affecter à">
                            <option value="">Personne</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->identifiant }}" @selected($dossier->agent_identifiant === $agent->identifiant)>{{ $agent->nom }}@if ($agent->estEnAttente()) (pas encore connecté)@endif</option>
                            @endforeach
                        </select>
                        <button class="bouton secondaire" type="submit">Affecter</button>
                    </form>
                @endif
            </section>

            @if ($modelesLettres && $dossier->estEnCours())
                @php
                    // Modèle conseillé : celui de l'étape d'escalade atteinte (paramètres de l'organisation)
                    $jours = $dossier->joursRetard();
                    $conseille = $actionProposee['modele'] ?? null;
                @endphp
                <section class="carte">
                    <h2>Lettres de relance</h2>
                    <div style="display:flex;flex-direction:column;gap:8px">
                        @foreach ($modelesLettres as $code => $m)
                            <form method="POST" action="{{ route('lettres.imprimer', $dossier) }}" target="_blank">
                                @csrf
                                <input type="hidden" name="modele" value="{{ $code }}">
                                <button @class(['bouton', 'secondaire' => $code !== $conseille]) type="submit" style="width:100%;justify-content:space-between">
                                    <span>Imprimer : {{ mb_strtolower($m['libelle']) }}</span>
                                    @if ($code === $conseille)<span style="font-size:11px;font-weight:500">conseillé · {{ $jours }} j</span>@endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                    @if (! array_key_exists('mise_en_demeure', $modelesLettres) && $conseille === 'mise_en_demeure')
                        <p class="discret" style="margin:8px 0 0">Mise en demeure : à demander à votre superviseur.</p>
                    @endif
                    @if ($lettres->isNotEmpty())
                        <p class="discret" style="margin:12px 0 4px">Déjà imprimées :</p>
                        <ul style="margin:0;padding-left:16px" class="discret">
                            @foreach ($lettres as $l)
                                <li>{{ \App\Services\ServiceLettres::MODELES[$l->modele]['libelle'] ?? $l->modele }} · {{ Format::date($l->cree_le) }} · {{ $l->auteur_nom }}</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            @if ($autresPrets->isNotEmpty())
                <section class="carte">
                    <h2>Autres prêts du client</h2>
                    @foreach ($autresPrets as $autre)
                        <p style="margin:0 0 8px"><a href="{{ route('dossiers.show', $autre) }}">{{ $autre->numero_pret }}</a>
                            <span class="discret">· {{ Format::ariary($autre->montant_impaye) }} · {{ $autre->estEnCours() ? 'en cours' : 'régularisé' }}</span></p>
                    @endforeach
                    <p style="margin:4px 0 0"><a href="{{ route('clients.show', $dossier->debiteur) }}">Voir la fiche du client →</a></p>
                </section>
            @endif
        </div>
    </div>

    <script>
        // Montant et date promis : seulement pour le résultat « promesse »
        document.querySelectorAll('input[name=resultat]').forEach((choix) => choix.addEventListener('change', () => {
            document.getElementById('bloc-promesse').hidden = choix.value !== 'promesse';
        }));
    </script>
@endsection
