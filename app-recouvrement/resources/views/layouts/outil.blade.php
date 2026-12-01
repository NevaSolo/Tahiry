<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ea580c">
    <title>@yield('titre', 'Recouvrement') · Tahiry</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --outil: #ea580c; --primaire: #0f766e; --primaire-clair: #ccfbf1; --encre: #0f172a; --texte: #334155;
                --secondaire: #64748b; --bordure: #e2e8f0; --fond: #f8fafc; --succes: #16a34a; --succes-clair: #dcfce7; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Inter', 'Segoe UI', Roboto, sans-serif; color: var(--texte); background: var(--fond); -webkit-font-smoothing: antialiased; }
        a { color: var(--primaire); font-weight: 600; text-decoration: none; }
        .entete { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 16px; height: 60px; padding: 0 20px; background: #fff; border-bottom: 1px solid var(--bordure); }
        .icone { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; color: #fff; font-weight: 700; }
        .nom-outil { line-height: 1.15; }
        .nom-outil strong { display: block; color: var(--encre); font-size: 15px; }
        .nom-outil span { font-size: 11px; color: var(--secondaire); }
        .onglets { display: flex; gap: 22px; margin-left: 24px; font-size: 14px; }
        .onglets span { color: var(--texte); padding: 19px 0; }
        .onglets .actif { color: var(--outil); font-weight: 600; box-shadow: inset 0 -2px 0 var(--outil); }
        .droite { margin-left: auto; display: flex; align-items: center; gap: 14px; }
        /* Sélecteur d'applications (maquette 6) */
        .selecteur { position: relative; }
        .selecteur summary { list-style: none; display: flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 50%; cursor: pointer; }
        .selecteur summary::-webkit-details-marker { display: none; }
        .selecteur summary:hover, .selecteur[open] summary { background: var(--primaire-clair); }
        .grille { display: grid; grid-template-columns: repeat(3, 4px); gap: 3px; }
        .grille i { width: 4px; height: 4px; border-radius: 1px; background: #115e59; }
        .panneau { position: absolute; right: 0; top: 46px; width: 300px; padding: 14px; background: #fff; border: 1px solid var(--bordure); border-radius: 10px; box-shadow: 0 12px 32px rgba(15, 23, 42, .14); }
        .panneau-titre { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px; }
        .panneau-titre strong { color: var(--encre); font-size: 14px; }
        .panneau-titre span { font-size: 12px; color: var(--secondaire); }
        .outils { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; }
        .outils a { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 10px 4px; border-radius: 8px; color: var(--encre); font-size: 11px; font-weight: 600; text-align: center; }
        .outils a:hover, .outils a.courant { background: var(--fond); }
        .outils a.verrouille { color: var(--secondaire); font-weight: 500; }
        .outils a.verrouille .icone { opacity: .4; }
        .panneau-pied { display: flex; justify-content: space-between; margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--bordure); font-size: 13px; }
        .avatar { width: 34px; height: 34px; border-radius: 50%; background: var(--primaire); font-size: 12px; }
        .bouton-lien { border: 0; background: none; padding: 0; font: inherit; font-size: 13px; font-weight: 600; color: var(--secondaire); cursor: pointer; }
        .bouton-lien:hover { color: var(--encre); }
        main { max-width: 960px; margin: 0 auto; padding: 32px 20px; }
        .carte { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 24px; }
        h1 { margin: 0 0 6px; color: var(--encre); font-size: 24px; }
        @media (max-width: 720px) { .onglets { display: none; } .panneau { width: 270px; } }
    </style>
</head>
<body>
@php
    $u = session('utilisateur');
    $initiales = $u ? collect(explode(' ', $u['nom'] ?? ''))->map(fn ($m) => mb_substr($m, 0, 1))->take(2)->join('') : '';
    $portail = config('services.portail.url');
@endphp

<header class="entete">
    <span class="icone" style="width:30px;height:30px;border-radius:8px;background:var(--outil);font-size:12px">RC</span>
    <div class="nom-outil"><strong>Recouvrement</strong><span>par Tahiry</span></div>

    <nav class="onglets" aria-label="Sections de l'outil">
        <span class="actif">Impayés</span><span>Relances</span><span>Promesses</span><span>Rapports</span>
    </nav>

    <div class="droite">
        @isset($outils)
            <details class="selecteur">
                <summary aria-label="Vos outils Tahiry" title="Vos outils Tahiry">
                    <span class="grille" aria-hidden="true">@for ($i = 0; $i < 9; $i++)<i></i>@endfor</span>
                </summary>
                <div class="panneau">
                    <div class="panneau-titre">
                        <strong>Vos outils Tahiry</strong>
                        <span>{{ implode(', ', $u['organisations'] ?? []) }}</span>
                    </div>
                    <div class="outils">
                        @foreach ($outils as $o)
                            <a href="{{ $o['url'] }}"
                               class="{{ $o['code'] === config('services.portail.code_outil') ? 'courant' : '' }} {{ $o['ouvrable'] ? '' : 'verrouille' }}"
                               title="{{ $o['ouvrable'] ? 'Ouvrir' : 'Voir la fiche dans le portail' }}">
                                <span class="icone" style="width:32px;height:32px;border-radius:9px;background:{{ $o['couleur'] }};font-size:12px">{{ $o['sigle'] }}</span>
                                {{ $o['nom'] }}
                            </a>
                        @endforeach
                    </div>
                    <div class="panneau-pied">
                        <a href="{{ $portail }}/">Ouvrir le portail →</a>
                    </div>
                </div>
            </details>
        @endisset

        @if ($u)
            <form method="POST" action="{{ route('deconnexion') }}">
                @csrf
                <button type="submit" class="bouton-lien">Se déconnecter</button>
            </form>
            <span class="icone avatar" title="{{ $u['nom'] }}">{{ $initiales }}</span>
        @endif
    </div>
</header>

<main>
    @yield('contenu')
</main>
</body>
</html>
