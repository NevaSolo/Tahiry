@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Dossier')

@php
    $modification = $dossier !== null;
    $verrouille = $modification && $dossier->paiements()->whereNull('annule_le')->exists();
    $v = fn (string $champ, $defaut = null) => old($champ, $defaut);
    $taux = fn ($t) => $t === null ? null : str_replace('.', ',', (string) (float) $t);
    $deblocage = $v('date_deblocage', $dossier?->date_deblocage?->toDateString() ?? now()->toDateString());
@endphp

@section('titre', $modification ? 'Modifier le prêt' : 'Nouveau prêt')

@push('styles')
<style>
    .formulaire { max-width: 980px; }
    .formulaire .carte { margin-bottom: 16px; }
    .formulaire h2 { display: flex; align-items: center; gap: 8px; }
    .numero { width: 22px; height: 22px; border-radius: 50%; background: var(--outil-clair); color: var(--outil-fonce); font-size: 12px; display: inline-flex; align-items: center; justify-content: center; }
    .durees { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .durees button { padding: 4px 10px; border: 1px solid var(--bordure); border-radius: 999px; background: #fff; font: inherit; font-size: 12px; cursor: pointer; }
    .durees button.actif { border-color: var(--primaire); background: var(--primaire-clair); color: #134e4a; font-weight: 600; }
    .resume { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 12px; }
    .resume div { background: var(--fond); border-radius: 8px; padding: 10px 12px; }
    .resume span { display: block; font-size: 12px; color: var(--secondaire); }
    .resume strong { font-size: 17px; color: var(--encre); font-variant-numeric: tabular-nums; }
    .resume .principal { background: var(--outil-clair); }
    .resume .principal strong { color: var(--outil-fonce); }
    .tableau-echeances { max-height: 360px; overflow: auto; border: 1px solid var(--bordure); border-radius: 8px; }
    .tableau-echeances th { position: sticky; top: 0; }
    .methodes label { display: flex; gap: 8px; align-items: flex-start; padding: 8px 10px; border: 1px solid var(--bordure); border-radius: 8px; cursor: pointer; font-size: 13px; }
    .methodes label:has(input:checked) { border-color: var(--primaire); background: #f0fdfa; }
    .methodes { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    @media (max-width: 860px) { .resume, .methodes { grid-template-columns: 1fr 1fr; } }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <p class="discret" style="margin:0 0 4px">
                @if ($modification)
                    <a href="{{ route('dossiers.show', [$dossier, 'onglet' => 'echeancier']) }}">← Retour au prêt</a>
                @elseif ($client)
                    <a href="{{ route('clients.show', $client) }}">← {{ $client->nom }}</a>
                @else
                    <a href="{{ route('clients') }}">← Clients</a>
                @endif
            </p>
            <h1>{{ $modification ? 'Modifier le prêt '.$dossier->numero_pret : 'Nouveau prêt' }}</h1>
            <p class="sous-titre">
                @if ($verrouille)
                    Des paiements sont enregistrés : les conditions du prêt ne peuvent plus changer (seuls le client, l'agence et le produit se modifient).
                @elseif ($modification)
                    Aucun paiement n'est encore enregistré : modifier les conditions recalcule l'échéancier.
                @else
                    L'outil calcule les mensualités, puis suit chaque échéance : paiements, retards et pénalités.
                @endif
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alerte erreur" role="alert">Vérifiez les champs signalés : {{ $errors->count() }} {{ $errors->count() > 1 ? 'erreurs' : 'erreur' }}.</div>
    @endif

    <form method="POST" action="{{ $modification ? route('prets.update', $dossier) : route('prets.store') }}" class="formulaire" id="form-pret" novalidate>
        @csrf
        @if ($modification) @method('PUT') @endif

        <section class="carte">
            <h2><span class="numero">1</span> Client</h2>
            <div class="grille g2">
                <x-champ nom="nom" libelle="Nom du client *" :valeur="$v('nom', $client?->nom)" />
                @if ($modification)
                    <div class="champ"><span class="etiquette">N° client</span><span>{{ $client->numero_client }}</span></div>
                @elseif ($client)
                    <div class="champ"><span class="etiquette">N° client</span><span>{{ $client->numero_client }}</span></div>
                    <input type="hidden" name="numero_client" value="{{ $client->numero_client }}">
                @else
                    <x-champ nom="numero_client" libelle="N° client" :valeur="$v('numero_client')" aide="Facultatif : si le client existe déjà, le prêt lui est rattaché. Sinon un numéro M-… est attribué." />
                @endif
                <x-champ nom="telephone" type="tel" libelle="Téléphone" :valeur="$v('telephone', $client?->telephone)" placeholder="034 12 345 67" />
                <x-champ nom="adresse" libelle="Adresse" :valeur="$v('adresse', $client?->adresse)" />
            </div>
        </section>

        <section class="carte">
            <h2><span class="numero">2</span> Prêt</h2>
            <div class="grille g3">
                @if ($modification)
                    <div class="champ"><span class="etiquette">N° de prêt</span><span>{{ $dossier->numero_pret }}</span></div>
                @else
                    <x-champ nom="numero_pret" libelle="N° de prêt" :valeur="$v('numero_pret')" aide="Facultatif : sinon PR-{{ now()->year }}-… est attribué." />
                @endif
                <div class="champ">
                    <label for="agence">Agence *</label>
                    <select id="agence" name="agence" @class(['invalide' => $errors->has('agence')])>
                        @if (count($contexte->agencesVisibles()) !== 1)<option value="">Choisir…</option>@endif
                        @foreach ($contexte->agencesVisibles() as $agence)
                            <option @selected($v('agence', $dossier?->agence ?? $contexte->agence) === $agence)>{{ $agence }}</option>
                        @endforeach
                    </select>
                    @error('agence')<span class="message-erreur">{{ $message }}</span>@enderror
                </div>
                <x-champ nom="produit" libelle="Produit" :valeur="$v('produit', $dossier?->produit)" placeholder="Crédit commerce" />
            </div>
        </section>

        <fieldset class="carte" style="border:1px solid var(--bordure);margin:0 0 16px" @disabled($verrouille)>
            <h2><span class="numero">3</span> Conditions et échéancier</h2>
            <div class="grille g3">
                <x-champ nom="montant_prete" libelle="Montant prêté (Ar) *" :valeur="$v('montant_prete', $dossier ? Format::nombre((int) $dossier->montant_prete) : null)" inputmode="numeric" placeholder="1 500 000" />
                <x-champ nom="date_deblocage" type="date" libelle="Date de déblocage *" :valeur="$deblocage" :max="now()->toDateString()" />
                <x-champ nom="date_premiere_echeance" type="date" libelle="Première échéance *" :valeur="$v('date_premiere_echeance', $dossier?->date_premiere_echeance?->toDateString() ?? \Carbon\CarbonImmutable::parse($deblocage)->addMonthNoOverflow()->toDateString())" aide="Puis le même jour chaque mois." />
                <div class="champ">
                    <x-champ nom="duree_mois" type="number" libelle="Durée (mois) *" :valeur="$v('duree_mois', $dossier?->duree_mois ?? 12)" min="1" max="120" />
                    <div class="durees" role="group" aria-label="Durées courantes">
                        @foreach (config('recouvrement.echeancier_durees') as $mois)
                            <button type="button" data-duree="{{ $mois }}">{{ $mois }} mois</button>
                        @endforeach
                    </div>
                </div>
                <x-champ nom="taux_annuel" libelle="Taux d’intérêt annuel (%) *" :valeur="$v('taux_annuel', $taux($dossier?->taux_annuel))" inputmode="decimal" placeholder="24" aide="Par an ; divisé par 12 pour chaque mois." />
                <x-champ nom="taux_penalite" libelle="Pénalité de retard (% par mois) *" :valeur="$v('taux_penalite', $taux($dossier?->taux_penalite ?? $contexte->parametre('echeancier_penalite_defaut')))" inputmode="decimal"
                         aide="Calculée au jour près sur ce qui reste dû de chaque échéance en retard." />
            </div>
            <div class="champ" style="margin-top:14px">
                <span class="etiquette">Calcul des intérêts *</span>
                <div class="methodes">
                    @foreach (Dossier::METHODES as $code => $libelle)
                        @php [$titre, $explication] = explode(' (', rtrim($libelle, ')'), 2); @endphp
                        <label><input type="radio" name="methode_interets" value="{{ $code }}" @checked($v('methode_interets', $dossier?->methode_interets ?? 'degressif') === $code)>
                            <span><strong style="color:var(--encre)">{{ $titre }}</strong><br><span class="discret">{{ ucfirst($explication) }}</span></span></label>
                    @endforeach
                </div>
                @error('methode_interets')<span class="message-erreur">{{ $message }}</span>@enderror
            </div>

            <div id="apercu" style="margin-top:16px" aria-live="polite">
                <div class="resume">
                    <div class="principal"><span>Mensualité</span><strong data-r="mensualite">—</strong></div>
                    <div><span>Total des intérêts</span><strong data-r="interets">—</strong></div>
                    <div><span>Total à rembourser</span><strong data-r="total">—</strong></div>
                    <div><span>Dernière échéance</span><strong data-r="fin">—</strong></div>
                </div>
                <p class="discret" data-r="message" style="margin:0 0 8px">Saisissez le montant, la durée et le taux pour voir l’échéancier.</p>
                <div class="tableau-echeances" hidden>
                    <table class="tableau">
                        <thead><tr><th>N°</th><th>Date</th><th class="nombre">Capital</th><th class="nombre">Intérêts</th><th class="nombre">Mensualité</th><th class="nombre">Capital restant</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </fieldset>

        @if (! $modification && ! $contexte->estAgent())
            <section class="carte">
                <h2><span class="numero">4</span> Agent</h2>
                <div class="grille g2">
                    <div class="champ">
                        <label for="agent">Affecter à</label>
                        <select id="agent" name="agent">
                            <option value="">Personne pour l'instant</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->identifiant }}" @selected($v('agent') === $agent->identifiant)>{{ $agent->nom }}@if ($agent->agence) · {{ $agent->agence }}@endif</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </section>
        @elseif (! $modification)
            <p class="alerte info">Le prêt vous sera affecté.</p>
        @endif

        <div class="actions">
            <button type="submit" class="bouton outil">{{ $modification ? 'Enregistrer les modifications' : 'Enregistrer le prêt' }}</button>
            <a class="bouton secondaire" href="{{ $modification ? route('dossiers.show', $dossier) : ($client ? route('clients.show', $client) : route('clients')) }}">Annuler</a>
        </div>
    </form>

    <script>
        // Aperçu de l'échéancier : calculé par le serveur (même calcul qu'à l'enregistrement)
        (() => {
            const form = document.getElementById('form-pret');
            const apercu = document.getElementById('apercu');
            const r = (cle) => apercu.querySelector(`[data-r="${cle}"]`);
            const ar = (n) => new Intl.NumberFormat('fr-FR').format(n).replace(/\s/g, ' ') + ' Ar';
            const duree = form.querySelector('[name=duree_mois]');
            const majDurees = () => form.querySelectorAll('[data-duree]').forEach((b) => b.classList.toggle('actif', b.dataset.duree === duree.value));
            form.querySelectorAll('[data-duree]').forEach((b) => b.addEventListener('click', () => { duree.value = b.dataset.duree; majDurees(); calculer(); }));
            let minuteur, demande = 0;
            async function calculer() {
                const champs = ['montant_prete', 'duree_mois', 'taux_annuel', 'date_premiere_echeance'];
                // Pas de calcul tant qu'un champ manque (évite des requêtes refusées pendant la saisie)
                if (champs.some((c) => !form.querySelector(`[name=${c}]`).value.trim())) {
                    ++demande;
                    ['mensualite', 'interets', 'total', 'fin'].forEach((c) => { r(c).textContent = '—'; });
                    r('message').hidden = false;
                    apercu.querySelector('.tableau-echeances').hidden = true;
                    return;
                }
                const donnees = new FormData();
                champs.forEach((c) => donnees.append(c, form.querySelector(`[name=${c}]`).value));
                donnees.append('methode_interets', form.querySelector('[name=methode_interets]:checked')?.value ?? 'degressif');
                donnees.append('_token', form.querySelector('[name=_token]').value);
                const numero = ++demande;
                const reponse = await fetch(@json(route('prets.apercu')), { method: 'POST', body: donnees, headers: { Accept: 'application/json' } }).catch(() => null);
                if (numero !== demande) return;
                const table = apercu.querySelector('.tableau-echeances');
                if (!reponse || !reponse.ok) {
                    ['mensualite', 'interets', 'total', 'fin'].forEach((c) => { r(c).textContent = '—'; });
                    r('message').hidden = false;
                    table.hidden = true;
                    return;
                }
                const d = await reponse.json();
                const premiere = d.lignes[0];
                const derniere = d.lignes[d.lignes.length - 1];
                r('mensualite').textContent = ar(premiere.montant);
                r('interets').textContent = ar(d.interets);
                r('total').textContent = ar(d.total);
                r('fin').textContent = derniere.date;
                r('message').hidden = true;
                table.hidden = false;
                table.querySelector('tbody').innerHTML = d.lignes.map((l) => `<tr><td>${l.numero}</td><td>${l.date}</td><td class="nombre">${ar(l.capital)}</td><td class="nombre">${ar(l.interet)}</td><td class="nombre"><strong>${ar(l.montant)}</strong></td><td class="nombre">${ar(l.capital_restant)}</td></tr>`).join('');
            }
            const programmer = () => { clearTimeout(minuteur); minuteur = setTimeout(calculer, 300); };
            form.addEventListener('input', (e) => { if (e.target.name === 'duree_mois') majDurees(); programmer(); });
            form.addEventListener('change', programmer);
            // Première échéance proposée un mois après le déblocage (tant qu'on ne l'a pas choisie soi-même)
            const deblocage = form.querySelector('[name=date_deblocage]');
            const premiere = form.querySelector('[name=date_premiere_echeance]');
            let premiereChoisie = @json($modification || old('date_premiere_echeance') !== null);
            premiere.addEventListener('input', () => { premiereChoisie = true; });
            deblocage.addEventListener('change', () => {
                if (premiereChoisie || !deblocage.value) return;
                const d = new Date(deblocage.value + 'T00:00:00');
                const jour = d.getDate();
                d.setDate(1); d.setMonth(d.getMonth() + 1);
                d.setDate(Math.min(jour, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()));
                premiere.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
            });
            majDurees();
            calculer();
        })();
    </script>
@endsection
