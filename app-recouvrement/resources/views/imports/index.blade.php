@extends('layouts.outil')
@use('App\Support\Format')
@use('App\Models\Import')

@section('titre', 'Imports')

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>Importer l'état des impayés</h1>
            <p class="sous-titre">Le fichier extrait de votre système bancaire, chaque semaine ou chaque mois. Vous verrez un aperçu avant toute modification.</p>
        </div>
        <a class="bouton secondaire" href="{{ route('imports.modele') }}">Télécharger le modèle</a>
    </div>

    <div class="colonnes" style="display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:16px;align-items:start">
        <div style="display:flex;flex-direction:column;gap:16px">
            <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="carte">
                @csrf
                <div class="champ">
                    <label for="fichier">Fichier CSV ou Excel (.xlsx), 10 Mo au maximum</label>
                    <input type="file" id="fichier" name="fichier" accept=".csv,.txt,.xlsx" required @class(['invalide' => $errors->has('fichier')])>
                    @error('fichier')<span class="message-erreur">{{ $message }}</span>@enderror
                </div>
                <p class="discret">Séparateur « ; » ou « , ». Les noms de colonnes peuvent varier : « N° de prêt », « Num prêt », « Contrat »… sont reconnus.</p>
                <button class="bouton outil" type="submit">Analyser le fichier</button>
            </form>

            <section class="carte" style="padding:0">
                <h2 style="padding:16px 20px 0">Derniers imports</h2>
                @if ($imports->isEmpty())
                    <p class="discret" style="padding:0 20px 16px">Aucun import pour l'instant.</p>
                @else
                    <table class="tableau">
                        <thead><tr><th>Fichier</th><th>Par</th><th class="nombre">Lignes</th><th>Statut</th></tr></thead>
                        <tbody>
                        @foreach ($imports as $import)
                            <tr>
                                <td><a href="{{ route('imports.show', $import) }}">{{ $import->nom_fichier }}</a><br><span class="discret">{{ Format::dateHeure($import->cree_le) }}</span></td>
                                <td>{{ $import->auteur_nom }}</td>
                                <td class="nombre">{{ Format::nombre($import->lignes_total) }}@if ($import->lignes_erreur)<br><span class="discret" style="color:var(--danger)">{{ $import->lignes_erreur }} en erreur</span>@endif</td>
                                <td>
                                    @switch($import->statut)
                                        @case(Import::VALIDE)<span class="badge vert">Validé</span>@break
                                        @case(Import::ANNULE)<span class="badge">Abandonné</span>@break
                                        @default<span class="badge orange">Aperçu à valider</span>
                                    @endswitch
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>

        <section class="carte">
            <h2>Colonnes du fichier</h2>
            <p class="discret" style="margin-top:0">Obligatoires : n° de prêt, n° client, nom, agence (telle que déclarée dans le portail), montant impayé (total, ou capital, intérêts et pénalités) et date du premier impayé (ou nombre de jours de retard).</p>
            <table class="tableau">
                <thead><tr><th>Colonne</th><th>Aussi reconnue sous</th></tr></thead>
                <tbody>
                @foreach ($colonnes as $champ => $libelle)
                    <tr>
                        <td style="white-space:nowrap;color:var(--encre)">{{ $libelle }}</td>
                        <td class="discret">{{ collect($synonymes[$champ])->take(4)->join(', ') }}…</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="discret">Un prêt absent du nouveau fichier est considéré comme régularisé. Un impayé en baisse est enregistré comme « paiement constaté ».</p>
        </section>
    </div>
@endsection
