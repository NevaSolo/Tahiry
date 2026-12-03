@extends('layouts.outil')
@use('App\Services\Parametres')
@use('App\Services\ServiceLettres')
@use('App\Http\Controllers\ParametresController')
@use('App\Support\Format')

@section('titre', 'Paramètres')

@push('styles')
<style>
    .onglets-param { display: flex; gap: 20px; border-bottom: 1px solid var(--bordure); margin: 0 0 18px; }
    .onglets-param a { padding: 8px 0; color: var(--texte); font-weight: 500; }
    .onglets-param a.actif { color: var(--primaire); font-weight: 600; box-shadow: inset 0 -2px 0 var(--primaire); }
    .onglets-param a:hover { text-decoration: none; }
    .parametres { max-width: 980px; }
    .parametres .carte { margin-bottom: 16px; }
    .parametres h2 { margin: 0 0 4px; font-size: 16px; }
    .parametres .intro { margin: 0 0 14px; }
    .unite { display: flex; align-items: center; gap: 8px; }
    .unite input { max-width: 110px; }
    .unite span { font-size: 13px; color: var(--secondaire); white-space: nowrap; }
    .bornes { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; margin-bottom: 12px; }
    .bornes .champ input { width: 90px; }
    .apercu-tranches { display: flex; flex-wrap: wrap; gap: 6px; }
    .apercu-tranches span { padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .escalade td { vertical-align: middle; }
    .escalade input { width: 80px; }
    .modeles-lettres { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
    .modeles-lettres a { padding: 6px 12px; border: 1px solid var(--bordure); border-radius: 999px; font-size: 13px; color: var(--texte); background: #fff; }
    .modeles-lettres a.actif { border-color: var(--primaire); background: var(--primaire-clair); color: #134e4a; font-weight: 600; }
    .modeles-lettres a:hover { text-decoration: none; }
    .editeur { display: grid; grid-template-columns: 1fr 250px; gap: 18px; }
    .editeur textarea { min-height: 330px; line-height: 1.5; font-size: 13px; }
    .champs-lettre { font-size: 12px; }
    .champs-lettre button { display: block; width: 100%; text-align: left; padding: 5px 8px; margin-bottom: 4px; border: 1px solid var(--bordure); border-radius: 6px; background: #fff; font: inherit; cursor: pointer; }
    .champs-lettre button:hover { border-color: var(--primaire); background: #f0fdfa; }
    .champs-lettre code { color: var(--outil-fonce); font-weight: 600; }
    .actions-form { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    .pastille-perso { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; background: var(--outil-clair); color: var(--outil-fonce); font-size: 11px; font-weight: 600; }
    @media (max-width: 860px) { .editeur { grid-template-columns: 1fr; } .escalade .qui { display: none; } }
</style>
@endpush

@section('contenu')
    <div class="titre-page">
        <div>
            <h1>Paramètres</h1>
            <p class="sous-titre">
                Règles du recouvrement et modèles de lettres de {{ $organisation }}, appliqués à toute l’organisation.
                @if ($derniere?->modifie_le)
                    Dernière modification par {{ $derniere->modifie_par_nom }} le {{ Format::dateHeure(\Carbon\CarbonImmutable::parse($derniere->modifie_le)) }}.
                @endif
            </p>
        </div>
    </div>

    <nav class="onglets-param" aria-label="Paramètres">
        <a href="{{ route('parametres') }}" @class(['actif' => $onglet === 'regles'])>Règles du recouvrement</a>
        <a href="{{ route('parametres', ['onglet' => 'lettres']) }}" @class(['actif' => $onglet === 'lettres'])>Modèles de lettres</a>
    </nav>

    @if ($errors->any())
        <div class="alerte erreur" role="alert">
            @foreach (array_unique($errors->all()) as $message) {{ $message }}<br> @endforeach
        </div>
    @endif

    @if ($onglet === 'regles')
        <form method="POST" action="{{ route('parametres.regles') }}" class="parametres" novalidate>
            @csrf
            @method('PUT')

            <section class="carte">
                <h2>Délais</h2>
                <p class="discret intro">Valeurs proposées par Tahiry, à adapter à vos pratiques.</p>
                <div class="grille g2">
                    @foreach (Parametres::REGLAGES as $cle => [$libelle, $min, $max, $unite, $aide])
                        @php $valeur = old($cle, Parametres::estDecimal($cle) ? str_replace('.', ',', (string) (float) $reglages[$cle]) : $reglages[$cle]); @endphp
                        <div class="champ">
                            <label for="{{ $cle }}">{{ $libelle }}</label>
                            <div class="unite">
                                <input type="text" id="{{ $cle }}" name="{{ $cle }}" value="{{ $valeur }}" inputmode="{{ Parametres::estDecimal($cle) ? 'decimal' : 'numeric' }}" @class(['invalide' => $errors->has($cle)])>
                                <span>{{ $unite }}</span>
                            </div>
                            <span class="aide">{{ $aide }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="carte">
                <h2>Tranches de retard</h2>
                <p class="discret intro">Elles colorent les dossiers et découpent le tableau de bord, la liste des impayés et les rapports.</p>
                <div class="bornes">
                    @foreach ($tranches as $i => $borne)
                        <div class="champ">
                            <label for="tranche-{{ $i }}">Tranche {{ $i + 1 }} jusqu’à</label>
                            <div class="unite"><input type="text" inputmode="numeric" id="tranche-{{ $i }}" name="tranches[{{ $i }}]" value="{{ old('tranches.'.$i, $borne) }}" data-borne @class(['invalide' => $errors->has('tranches') || $errors->has('tranches.'.$i)])><span>j</span></div>
                        </div>
                    @endforeach
                </div>
                <div class="apercu-tranches" id="apercu-tranches" aria-live="polite"></div>
            </section>

            <section class="carte">
                <h2>Escalade : action proposée selon le retard</h2>
                <p class="discret intro">Affichée sur la fiche de chaque dossier et dans la file du jour de l’agent, avec un bouton vers la bonne lettre.</p>
                <div style="overflow-x:auto;margin:0 -20px">
                    <table class="tableau escalade">
                        <thead><tr><th style="padding-left:20px">À partir de</th><th>Action proposée</th><th class="qui">Qui</th></tr></thead>
                        <tbody>
                        @foreach ($escalade as $code => $etape)
                            <tr>
                                <td style="padding-left:20px">
                                    <div class="unite"><input type="text" inputmode="numeric" name="escalade[{{ $code }}]" value="{{ old('escalade.'.$code, $etape['jours']) }}" aria-label="Seuil en jours : {{ $etape['action'] }}" @class(['invalide' => $errors->has('escalade') || $errors->has('escalade.'.$code)])><span>j de retard</span></div>
                                </td>
                                <td><strong style="color:var(--encre)">{{ $etape['action'] }}</strong></td>
                                <td class="qui discret">{{ $etape['qui'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="actions-form">
                <button type="submit" class="bouton outil">Enregistrer les règles</button>
                <span class="discret">Une valeur remise à la valeur proposée par Tahiry suit ensuite ses mises à jour.</span>
            </div>
        </form>

        <script>
            (() => {
                const couleurs = @json(Parametres::COULEURS_TRANCHES);
                const champs = [...document.querySelectorAll('[data-borne]')];
                const zone = document.getElementById('apercu-tranches');
                const dessiner = () => {
                    const bornes = champs.map(c => parseInt(c.value, 10));
                    zone.replaceChildren();
                    if (bornes.some(b => !(b > 0)) || bornes.some((b, i) => i && b <= bornes[i - 1])) {
                        zone.textContent = 'Les limites doivent aller en augmentant.';
                        zone.className = 'apercu-tranches discret';
                        return;
                    }
                    zone.className = 'apercu-tranches';
                    let min = 1;
                    [...bornes, null].forEach((b, i) => {
                        const s = document.createElement('span');
                        s.textContent = b === null ? `Plus de ${bornes[3]} j` : `${min} à ${b} j`;
                        s.style.background = couleurs[i];
                        s.style.color = i >= 2 ? '#fff' : '#0f172a';
                        zone.append(s);
                        if (b !== null) min = b + 1;
                    });
                };
                champs.forEach(c => c.addEventListener('input', dessiner));
                dessiner();
            })();
        </script>
    @else
        @php $m = $modeles[$lettre]; @endphp
        <div class="parametres">
            <div class="modeles-lettres" role="tablist">
                @foreach ($modeles as $code => $modele)
                    <a href="{{ route('parametres', ['onglet' => 'lettres', 'lettre' => $code]) }}" @class(['actif' => $code === $lettre])>
                        {{ $modele['libelle'] }}@if ($modele['personnalise'])<span class="pastille-perso">modifié</span>@endif
                    </a>
                @endforeach
            </div>

            <section class="carte">
                <form method="POST" action="{{ route('parametres.lettre', $lettre) }}" id="form-lettre" novalidate>
                    @csrf
                    @method('PUT')
                    <div class="editeur">
                        <div class="grille" style="gap:12px">
                            <x-champ nom="objet" libelle="Objet" :valeur="old('objet', $m['objet'])" maxlength="200" />
                            <div class="champ">
                                <label for="paragraphes">Texte de la lettre</label>
                                <textarea id="paragraphes" name="paragraphes" @class(['invalide' => $errors->has('paragraphes')])>{{ old('paragraphes', implode("\n\n", $m['paragraphes'])) }}</textarea>
                                <span class="aide">Laissez une ligne vide entre deux paragraphes. « Madame, Monsieur, », le détail des montants, la signature et la décharge sont ajoutés automatiquement.</span>
                            </div>
                            <x-champ nom="formule" libelle="Formule de politesse" :valeur="old('formule', $m['formule'])" maxlength="300" />
                        </div>
                        <aside class="champs-lettre">
                            <p class="etiquette" style="margin:0 0 6px">Champs remplacés à l’impression</p>
                            <p class="discret" style="margin:0 0 8px">Cliquez pour l’insérer à l’endroit du curseur.</p>
                            @foreach (ParametresController::CHAMPS_LETTRES as $champ => $description)
                                <button type="button" data-champ="{{ $champ }}"><code>{{ $champ }}</code><br><span class="discret">{{ $description }}</span></button>
                            @endforeach
                            @if ($m['mention'])
                                <p class="discret" style="margin:10px 0 0">Mention ajoutée en bas de page : « {{ $m['mention'] }} »</p>
                            @endif
                        </aside>
                    </div>
                    <div class="actions-form" style="margin-top:16px">
                        <button type="submit" class="bouton outil">Enregistrer le modèle</button>
                        <a class="bouton secondaire" href="{{ route('parametres.lettre.apercu', $lettre) }}" target="_blank" rel="noopener">Aperçu PDF</a>
                        <span class="discret">L’aperçu montre le modèle enregistré, avec un client fictif.</span>
                    </div>
                </form>
                @if ($m['personnalise'])
                    <form method="POST" action="{{ route('parametres.lettre.reinitialiser', $lettre) }}" style="margin-top:12px"
                          onsubmit="return confirm('Rétablir le texte proposé par Tahiry pour ce modèle ? Votre texte sera perdu.')">
                        @csrf
                        <button type="submit" class="bouton-lien">Rétablir le texte proposé par Tahiry</button>
                    </form>
                @endif
            </section>
        </div>

        <script>
            (() => {
                let cible = document.getElementById('paragraphes');
                document.querySelectorAll('#form-lettre input[type=text], #form-lettre textarea').forEach(c => c.addEventListener('focus', () => { cible = c; }));
                document.querySelectorAll('[data-champ]').forEach(b => b.addEventListener('click', () => {
                    const texte = b.dataset.champ;
                    const debut = cible.selectionStart ?? cible.value.length, fin = cible.selectionEnd ?? debut;
                    cible.setRangeText(texte, debut, fin, 'end');
                    cible.focus();
                }));
            })();
        </script>
    @endif
@endsection
