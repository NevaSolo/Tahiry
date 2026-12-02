{{--
    Cadre commun des pages d'erreur (403, 404, 419, 429, 500, 503).
    Autonome : ni Vite ni React, pour s'afficher même si le JavaScript ou la base de données sont en panne.
    Variables : $code, $titre, $texte, $actions (accueil | retour | recharger), $aide (afficher le contact du support).
--}}
@php
    $actions ??= ['accueil', 'retour'];
    $aide ??= false;
    $support = config('tahiry.support');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0f766e">
    <title>{{ $titre }} · Tahiry</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; flex-direction: column;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #f8fafc; color: #334155; line-height: 1.5;
        }
        header { height: 64px; display: flex; align-items: center; padding: 0 24px; background: #fff; border-bottom: 1px solid #e2e8f0; }
        .marque { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .marque span:first-child {
            width: 32px; height: 32px; border-radius: 8px; background: #0f766e; color: #fff;
            display: grid; place-items: center; font-weight: 700; font-size: 16px;
        }
        .marque span:last-child { font-size: 18px; font-weight: 700; color: #0f172a; }
        main { flex: 1; display: grid; place-items: center; padding: 32px 16px; }
        .carte { width: 100%; max-width: 520px; background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 40px 32px; text-align: center; }
        .code { display: inline-block; padding: 4px 12px; border-radius: 999px; background: #fdebdc; color: #9a4a12; font-size: 13px; font-weight: 600; }
        h1 { margin: 16px 0 8px; font-size: 24px; color: #0f172a; }
        p { margin: 0; font-size: 15px; }
        .precision { margin-top: 12px; padding: 10px 14px; border-radius: 8px; background: #f8fafc; font-size: 14px; color: #0f172a; }
        .actions { margin-top: 28px; display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
        .bouton { display: inline-block; padding: 10px 18px; border-radius: 8px; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid transparent; font-family: inherit; }
        .principal { background: #0f766e; color: #fff; }
        .principal:hover { background: #115e59; }
        .secondaire { background: #fff; color: #0f172a; border-color: #e2e8f0; }
        .secondaire:hover { background: #f8fafc; }
        .bouton:focus-visible { outline: 3px solid #ccfbf1; outline-offset: 2px; }
        .aide { margin-top: 28px; padding-top: 20px; border-top: 1px solid #e2e8f0; font-size: 13px; color: #64748b; }
        .aide a { color: #0f766e; font-weight: 600; text-decoration: none; }
        footer { padding: 16px; text-align: center; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
    <header>
        <a href="/" class="marque" aria-label="{{ __('Tahiry, accueil') }}"><span aria-hidden="true">T</span><span>Tahiry</span></a>
    </header>
    <main>
        <section class="carte">
            <span class="code">{{ __('Erreur :code', ['code' => $code]) }}</span>
            <h1>{{ $titre }}</h1>
            <p>{{ $texte }}</p>
            @isset($precision)
                <p class="precision">{{ $precision }}</p>
            @endisset

            <div class="actions">
                @foreach ($actions as $action)
                    @if ($action === 'accueil')
                        <a href="/" class="bouton {{ $loop->first ? 'principal' : 'secondaire' }}">{{ __('Retour à l’accueil') }}</a>
                    @elseif ($action === 'recharger')
                        <a href="{{ url()->current() }}" class="bouton {{ $loop->first ? 'principal' : 'secondaire' }}">{{ __('Réessayer') }}</a>
                    @elseif ($action === 'retour')
                        <button type="button" onclick="history.length > 1 ? history.back() : location.assign('/')" class="bouton {{ $loop->first ? 'principal' : 'secondaire' }}">{{ __('Page précédente') }}</button>
                    @endif
                @endforeach
            </div>

            @if ($aide && ($support['email'] ?? null))
                <div class="aide">
                    {{ __('Le problème persiste ? Contactez le support :') }}
                    <a href="mailto:{{ $support['email'] }}">{{ $support['email'] }}</a>
                    @if ($support['telephone'] ?? null)
                        · <a href="tel:{{ preg_replace('/\s/', '', $support['telephone']) }}">{{ $support['telephone'] }}</a>
                    @endif
                </div>
            @endif
        </section>
    </main>
    <footer>Tahiry</footer>
</body>
</html>
