@extends('layouts.outil')
@use('App\Support\Format')

@php
    $modification = $dossier !== null;
    $v = fn (string $champ, $defaut = null) => old($champ, $defaut);
    $montant = fn (string $champ) => old($champ, $modification && $dossier->{$champ} !== null ? Format::nombre((int) $dossier->{$champ}) : null);
@endphp

@section('titre', $modification ? 'Modifier le dossier' : 'Nouveau dossier')

@push('styles')
<style>
    .formulaire { max-width: 900px; }
    .formulaire .carte { margin-bottom: 16px; }
    .formulaire h2 { display: flex; align-items: center; gap: 8px; }
    .numero { width: 22px; height: 22px; border-radius: 50%; background: var(--outil-clair); color: var(--outil-fonce); font-size: 12px; display: inline-flex; align-items: center; justify-content: center; }
    .total-impaye { margin-top: 12px; padding: 10px 12px; background: var(--fond); border-radius: 6px; display: flex; justify-content: space-between; }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <p class="discret" style="margin:0 0 4px">
                <a href="{{ $modification ? route('dossiers.show', $dossier) : route('accueil') }}">← {{ $modification ? 'Retour au dossier' : 'Impayés' }}</a>
            </p>
            <h1>{{ $modification ? 'Modifier le dossier '.$dossier->numero_pret : 'Nouveau dossier' }}</h1>
            <p class="sous-titre">
                @if ($modification)
                    Chaque modification est enregistrée dans l'historique du dossier (ancienne et nouvelle valeur).
                @else
                    Pour un prêt absent de l'état des impayés importé. S'il y figure plus tard, l'import reprendra le dossier.
                @endif
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alerte erreur" role="alert">Vérifiez les champs signalés : {{ $errors->count() }} {{ $errors->count() > 1 ? 'erreurs' : 'erreur' }}.</div>
    @endif

    <form method="POST" action="{{ $modification ? route('dossiers.update', $dossier) : route('dossiers.store') }}" class="formulaire" novalidate>
        @csrf
        @if ($modification) @method('PUT') @endif

        <section class="carte">
            <h2><span class="numero">1</span> Client</h2>
            <div class="grille g2">
                <x-champ nom="nom" libelle="Nom du client *" :valeur="$v('nom', $dossier?->debiteur->nom)" />
                @if ($modification)
                    <div class="champ"><span class="etiquette">N° client</span><span>{{ $dossier->debiteur->numero_client }}</span></div>
                @else
                    <x-champ nom="numero_client" libelle="N° client" :valeur="$v('numero_client')" aide="Facultatif : si le client existe déjà, le prêt lui est rattaché. Sinon un numéro M-… est attribué." />
                @endif
                <x-champ nom="telephone" type="tel" libelle="Téléphone" :valeur="$v('telephone', $dossier?->debiteur->telephone)" placeholder="034 12 345 67" />
                <x-champ nom="adresse" libelle="Adresse" :valeur="$v('adresse', $dossier?->debiteur->adresse)" />
            </div>
        </section>

        <section class="carte">
            <h2><span class="numero">2</span> Prêt</h2>
            <div class="grille g3">
                @if ($modification)
                    <div class="champ"><span class="etiquette">N° de prêt</span><span>{{ $dossier->numero_pret }}</span></div>
                @else
                    <x-champ nom="numero_pret" libelle="N° de prêt *" :valeur="$v('numero_pret')" />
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
                <x-champ nom="date_deblocage" type="date" libelle="Date de déblocage" :valeur="$v('date_deblocage', $dossier?->date_deblocage?->toDateString())" />
                <x-champ nom="montant_prete" libelle="Montant prêté (Ar)" :valeur="$montant('montant_prete')" inputmode="numeric" />
                <x-champ nom="capital_restant_du" libelle="Capital restant dû (Ar)" :valeur="$montant('capital_restant_du')" inputmode="numeric" />
            </div>
        </section>

        <section class="carte">
            <h2><span class="numero">3</span> Impayé</h2>
            <div class="grille g4">
                <x-champ nom="impaye_capital" libelle="Capital (Ar)" :valeur="$montant('impaye_capital')" inputmode="numeric" />
                <x-champ nom="impaye_interets" libelle="Intérêts (Ar)" :valeur="$montant('impaye_interets')" inputmode="numeric" />
                <x-champ nom="impaye_penalites" libelle="Pénalités (Ar)" :valeur="$montant('impaye_penalites')" inputmode="numeric" />
                <x-champ nom="date_premier_impaye" type="date" libelle="Date du premier impayé *" :valeur="$v('date_premier_impaye', $dossier?->date_premier_impaye->toDateString())" :max="now()->toDateString()" />
            </div>
            <div class="grille g4" style="margin-top:14px">
                <x-champ nom="montant_impaye" libelle="Ou total seulement (Ar)" :valeur="$montant('montant_impaye')" inputmode="numeric" aide="Utilisé si le détail n'est pas connu." />
            </div>
        </section>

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
                        <span class="aide">Un agent apparaît dans la liste après sa première connexion à l'outil.</span>
                    </div>
                </div>
            </section>
        @elseif (! $modification)
            <p class="alerte info">Le dossier vous sera affecté.</p>
        @endif

        <div class="actions">
            <button type="submit" class="bouton outil">{{ $modification ? 'Enregistrer les modifications' : 'Créer le dossier' }}</button>
            <a class="bouton secondaire" href="{{ $modification ? route('dossiers.show', $dossier) : route('accueil') }}">Annuler</a>
        </div>
    </form>
@endsection
