<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ea580c">
    <title>@yield('titre', 'Recouvrement') · Tahiry</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="{{ config('services.portail.url') }}/ui/tahiry-selecteur.js?v=1" defer></script>
    <style>
        :root { --outil: #ea580c; --outil-fonce: #c2410c; --outil-clair: #ffedd5; --primaire: #0f766e; --primaire-clair: #ccfbf1;
                --encre: #0f172a; --texte: #334155; --secondaire: #64748b; --bordure: #e2e8f0; --fond: #f8fafc;
                --succes: #16a34a; --succes-clair: #dcfce7; --danger: #dc2626; --danger-clair: #fee2e2; --attention-clair: #fef3c7; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Inter', 'Segoe UI', Roboto, sans-serif; font-size: 14px; color: var(--texte); background: var(--fond); -webkit-font-smoothing: antialiased; }
        a { color: var(--primaire); font-weight: 600; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .entete { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 16px; height: 60px; padding: 0 20px; background: #fff; border-bottom: 1px solid var(--bordure); }
        .icone { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; color: #fff; font-weight: 700; }
        .nom-outil { line-height: 1.15; }
        .nom-outil strong { display: block; color: var(--encre); font-size: 15px; }
        .nom-outil span { font-size: 11px; color: var(--secondaire); }
        .onglets { display: flex; gap: 22px; margin-left: 24px; font-size: 14px; }
        .onglets a { color: var(--texte); font-weight: 500; padding: 19px 0; }
        .onglets a:hover { color: var(--encre); text-decoration: none; }
        .onglets .actif { color: var(--outil); font-weight: 600; box-shadow: inset 0 -2px 0 var(--outil); }
        .onglets .compte-onglet { display: inline-block; min-width: 18px; margin-left: 4px; padding: 0 5px; border-radius: 999px; background: var(--outil); color: #fff; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; }
        .droite { margin-left: auto; display: flex; align-items: center; gap: 14px; }
        .avatar { width: 34px; height: 34px; border-radius: 50%; background: var(--primaire); font-size: 12px; }
        .bouton-lien { border: 0; background: none; padding: 0; font: inherit; font-size: 13px; font-weight: 600; color: var(--secondaire); cursor: pointer; }
        .bouton-lien:hover { color: var(--encre); }
        main { max-width: 1200px; margin: 0 auto; padding: 28px 20px 60px; }
        .carte { background: #fff; border: 1px solid var(--bordure); border-radius: 10px; padding: 20px; }
        h1 { margin: 0; color: var(--encre); font-size: 22px; }
        h2 { margin: 0 0 14px; color: var(--encre); font-size: 15px; }
        .sous-titre { margin: 4px 0 0; color: var(--secondaire); }
        .titre-page { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }

        .bouton { display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 14px; border: 1px solid transparent; border-radius: 6px;
                  font: inherit; font-weight: 600; font-size: 13px; cursor: pointer; background: var(--primaire); color: #fff; white-space: nowrap; }
        .bouton:hover { text-decoration: none; filter: brightness(.95); }
        .bouton.outil { background: var(--outil); }
        .bouton.secondaire { background: #fff; color: var(--encre); border-color: var(--bordure); }
        .bouton.danger { background: #fff; color: var(--danger); border-color: #fecaca; }
        .bouton.petit { height: 30px; padding: 0 10px; font-size: 12px; }

        .champ { display: flex; flex-direction: column; gap: 5px; }
        .champ label, .etiquette { font-size: 12px; font-weight: 600; color: var(--encre); }
        .champ .aide { font-size: 12px; color: var(--secondaire); }
        input[type=text], input[type=date], input[type=number], input[type=search], input[type=tel], input[type=file], select, textarea {
            width: 100%; height: 36px; padding: 0 10px; border: 1px solid #cbd5e1; border-radius: 6px; font: inherit; color: var(--encre); background: #fff; }
        textarea { height: auto; min-height: 70px; padding: 8px 10px; resize: vertical; }
        input[type=file] { padding: 6px; height: auto; }
        input:focus, select:focus, textarea:focus { outline: 2px solid var(--primaire-clair); border-color: var(--primaire); }
        .invalide { border-color: var(--danger) !important; }
        .message-erreur { font-size: 12px; color: var(--danger); }
        .grille { display: grid; gap: 14px; }
        .g2 { grid-template-columns: repeat(2, 1fr); } .g3 { grid-template-columns: repeat(3, 1fr); } .g4 { grid-template-columns: repeat(4, 1fr); }

        .alerte { padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; border: 1px solid; }
        .alerte.succes { background: var(--succes-clair); border-color: #bbf7d0; color: #14532d; }
        .alerte.erreur { background: var(--danger-clair); border-color: #fecaca; color: #7f1d1d; }
        .alerte.info { background: #f1f5f9; border-color: var(--bordure); color: var(--texte); }
        .alerte.attention { background: var(--attention-clair); border-color: #fde68a; color: #78350f; }

        table.tableau { width: 100%; border-collapse: collapse; }
        .tableau th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--secondaire); font-weight: 600; padding: 10px 12px; border-bottom: 1px solid var(--bordure); background: #f8fafc; }
        .tableau td { padding: 11px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .tableau tr:hover td { background: #fafafa; }
        .nombre { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .discret { color: var(--secondaire); font-size: 12px; }
        .badge { display: inline-flex; align-items: center; gap: 5px; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; background: #f1f5f9; color: var(--texte); white-space: nowrap; }
        .badge.vert { background: var(--succes-clair); color: #166534; }
        .badge.orange { background: var(--outil-clair); color: var(--outil-fonce); }
        .pastille { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
        .pagination { display: flex; gap: 6px; justify-content: flex-end; margin-top: 14px; }
        .photo { border-radius: 50%; object-fit: cover; background: #e2e8f0; color: #475569; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; }
        .bouton-appel { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; background: var(--succes); color: #fff; font-size: 18px; flex-shrink: 0; }
        .bouton-appel:hover { text-decoration: none; filter: brightness(.95); }
        .pastilles { display: flex; flex-wrap: wrap; gap: 6px; }
        .pastilles label { cursor: pointer; }
        .pastilles input { position: absolute; opacity: 0; pointer-events: none; }
        .pastilles span { display: inline-block; padding: 7px 12px; border: 1px solid var(--bordure); border-radius: 999px; background: #fff; font-size: 13px; }
        .pastilles input:checked + span { border-color: var(--primaire); background: var(--primaire-clair); color: #134e4a; font-weight: 600; }
        .pastilles input:focus-visible + span { outline: 2px solid var(--primaire); }

        /* Téléphone (agents sur le terrain, écran de 360 px) */
        @media (max-width: 860px) {
            .entete { flex-wrap: wrap; height: auto; padding: 10px 14px 0; gap: 10px; }
            .nom-outil span, .droite .bouton-lien { display: none; }
            .onglets { order: 3; width: 100%; margin: 0; gap: 18px; overflow-x: auto; scrollbar-width: none; }
            .onglets a { padding: 10px 0 12px; white-space: nowrap; }
            main { padding: 16px 12px 40px; }
            .g2, .g3, .g4 { grid-template-columns: 1fr; }
            h1 { font-size: 19px; }
            .titre-page { margin-bottom: 14px; }
            .carte { padding: 14px; }
            input, select, textarea, .bouton { font-size: 16px; } /* pas de zoom automatique sur iPhone */
            .bouton { height: 42px; }
            .cache-mobile { display: none !important; }
        }
        @media (min-width: 861px) { .seul-mobile { display: none !important; } }
    </style>
    @stack('styles')
</head>
<body>
@php
    $u = session('utilisateur');
    $initiales = $u ? collect(explode(' ', $u['nom'] ?? ''))->map(fn ($m) => mb_substr($m, 0, 1))->take(2)->join('') : '';
    $portail = config('services.portail.url');
@endphp

<header class="entete">
    <a href="{{ route('accueil') }}" class="icone" style="width:30px;height:30px;border-radius:8px;background:var(--outil);font-size:12px;color:#fff" aria-label="{{ __('Recouvrement : accueil') }}">RC</a>
    <div class="nom-outil"><strong>{{ __('Recouvrement') }}</strong><span>{{ __('par Tahiry') }}</span></div>

    @isset($contexte)
        <nav class="onglets" aria-label="{{ __('Sections de l’outil') }}">
            <a href="{{ route('accueil') }}" @class(['actif' => request()->routeIs('accueil')])>{{ __('Tableau de bord') }}</a>
            @if ($contexte->aUneFile())
                <a href="{{ route('file') }}" @class(['actif' => request()->routeIs('file')])>{{ __('Ma file') }}</a>
            @endif
            <a href="{{ route('impayes') }}" @class(['actif' => request()->routeIs('impayes', 'dossiers.*')])>{{ __('Impayés') }}</a>
            <a href="{{ route('clients') }}" @class(['actif' => request()->routeIs('clients', 'clients.*')])>{{ __('Clients') }}</a>
            @if (\App\Services\ServiceEcheancier::organisationConcernee($contexte->organisation))
                {{-- Pastille : échéances à encaisser aujourd'hui dans la portée de la personne --}}
                @php $echeancesDuJour = \App\Services\ServiceEcheancier::echeances($contexte, today()->toImmutable(), today()->toImmutable())->count(); @endphp
                <a href="{{ route('echeances') }}" @class(['actif' => request()->routeIs('echeances')]) @if ($echeancesDuJour) title="{{ __(':n échéance(s) à encaisser aujourd’hui', ['n' => $echeancesDuJour]) }}" @endif>{{ __('Échéances') }} @if ($echeancesDuJour)<span class="compte-onglet">{{ $echeancesDuJour }}</span>@endif</a>
            @endif
            <a href="{{ route('promesses') }}" @class(['actif' => request()->routeIs('promesses')])>{{ __('Promesses') }}</a>
            @if ($contexte->peutVoirRapports())
                <a href="{{ route('rapports') }}" @class(['actif' => request()->routeIs('rapports')])>{{ __('Rapports') }}</a>
            @endif
            @if ($contexte->peutImporter())
                <a href="{{ route('imports.index') }}" @class(['actif' => request()->routeIs('imports.*')])>{{ __('Imports') }}</a>
            @endif
            @if ($contexte->estAdministrateur())
                <a href="{{ route('parametres') }}" @class(['actif' => request()->routeIs('parametres*')])>{{ __('Paramètres') }}</a>
            @endif
        </nav>
    @endisset

    <div class="droite">
        @isset($outils)
            {{-- Sélecteur d'applications commun (ui-commune), servi par le portail --}}
            <tahiry-selecteur
                outil="{{ config('services.portail.code_outil') }}"
                organisation="{{ $organisation ?? implode(', ', $u['organisations'] ?? []) }}"
                portail="{{ $portail }}/"
                donnees="{{ json_encode($outils) }}"></tahiry-selecteur>
        @endisset

        @if ($u)
            <form method="POST" action="{{ route('deconnexion') }}">
                @csrf
                <button type="submit" class="bouton-lien">{{ __('Se déconnecter') }}</button>
            </form>
            <span class="icone avatar" title="{{ $u['nom'] }}@isset($contexte) · {{ __($contexte->libelleRole()) }}@if ($contexte->agence) · {{ $contexte->agence }}@endif @endisset">{{ $initiales }}</span>
        @endif
    </div>
</header>

<main>
    @if (session('succes'))
        <div class="alerte succes" role="status">{{ session('succes') }}</div>
    @endif
    @if (session('erreur'))
        <div class="alerte erreur" role="alert">{{ session('erreur') }}</div>
    @endif

    @yield('contenu')
</main>

<script>
    // Photos prises au téléphone : réduites à 1 600 px avant l'envoi (une photo de 4 Mo passe à ~300 Ko, utile en 3G)
    document.querySelectorAll('input[type=file][data-reduire]').forEach((champ) => {
        champ.addEventListener('change', async () => {
            const fichier = champ.files[0];
            if (!fichier || !/^image\/(jpeg|png|webp)$/.test(fichier.type) || !window.createImageBitmap || !window.DataTransfer) return;
            const bouton = champ.form?.querySelector('[type=submit]');
            if (bouton) bouton.disabled = true;
            try {
                const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
                const ratio = Math.min(1, 1600 / Math.max(image.width, image.height));
                if (ratio < 1 || fichier.size > 1024 * 1024) {
                    const toile = document.createElement('canvas');
                    toile.width = Math.round(image.width * ratio);
                    toile.height = Math.round(image.height * ratio);
                    toile.getContext('2d').drawImage(image, 0, 0, toile.width, toile.height);
                    const blob = await new Promise((ok) => toile.toBlob(ok, 'image/jpeg', 0.85));
                    if (blob && blob.size < fichier.size) {
                        const transfert = new DataTransfer();
                        transfert.items.add(new File([blob], fichier.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
                        champ.files = transfert.files;
                    }
                }
            } catch (e) { /* on envoie le fichier tel quel */ }
            if (bouton) bouton.disabled = false;
        });
    });
</script>
@stack('scripts')
</body>
</html>
