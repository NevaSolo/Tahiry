{{--
    Cadre commun des pages d'erreur de l'outil (403, 404, 419, 429, 500, 503), aux couleurs de Recouvrement.
    Autonome : n'utilise ni la session ni le portail (il peut être injoignable), pour toujours s'afficher.
    Variables : $code, $titre, $texte, $actions (portail | retour | recharger), $precision (facultatif).
--}}
@php
    $actions ??= ['portail', 'retour'];
    $portail = config('services.portail.url');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ea580c">
    <title>{{ $titre }} · Recouvrement · Tahiry</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; flex-direction: column;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #f8fafc; color: #334155; line-height: 1.5;
        }
        header { height: 60px; display: flex; align-items: center; gap: 12px; padding: 0 20px; background: #fff; border-bottom: 1px solid #e2e8f0; }
        .icone { width: 30px; height: 30px; border-radius: 8px; background: #ea580c; color: #fff; display: grid; place-items: center; font-weight: 700; font-size: 12px; }
        .nom { line-height: 1.15; }
        .nom strong { display: block; color: #0f172a; font-size: 15px; }
        .nom span { font-size: 11px; color: #64748b; }
        main { flex: 1; display: grid; place-items: center; padding: 32px 16px; }
        .carte { width: 100%; max-width: 520px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 40px 32px; text-align: center; }
        .code { display: inline-block; padding: 4px 12px; border-radius: 999px; background: #ffedd5; color: #9a3412; font-size: 13px; font-weight: 600; }
        h1 { margin: 16px 0 8px; font-size: 24px; color: #0f172a; }
        p { margin: 0; font-size: 15px; }
        .precision { margin-top: 12px; padding: 10px 14px; border-radius: 8px; background: #f8fafc; font-size: 14px; color: #0f172a; }
        .actions { margin-top: 28px; display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
        .bouton { display: inline-block; padding: 10px 18px; border-radius: 6px; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid transparent; font-family: inherit; }
        .principal { background: #0f766e; color: #fff; }
        .principal:hover { background: #115e59; }
        .secondaire { background: #fff; color: #0f172a; border-color: #e2e8f0; }
        .secondaire:hover { background: #f8fafc; }
        .bouton:focus-visible { outline: 3px solid #ccfbf1; outline-offset: 2px; }
        footer { padding: 16px; text-align: center; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
    <header>
        <span class="icone" aria-hidden="true">RC</span>
        <div class="nom"><strong>Recouvrement</strong><span>par Tahiry</span></div>
    </header>
    <main>
        <section class="carte">
            <span class="code">Erreur {{ $code }}</span>
            <h1>{{ $titre }}</h1>
            <p>{{ $texte }}</p>
            @if (! empty($precision))
                <p class="precision">{{ $precision }}</p>
            @endif

            <div class="actions">
                @foreach ($actions as $action)
                    @php($classe = $loop->first ? 'principal' : 'secondaire')
                    @if ($action === 'portail')
                        <a href="{{ $portail }}/" class="bouton {{ $classe }}">Retour au portail</a>
                    @elseif ($action === 'recharger')
                        <a href="{{ url()->current() }}" class="bouton {{ $classe }}">Réessayer</a>
                    @elseif ($action === 'retour')
                        <button type="button" onclick="history.length > 1 ? history.back() : location.assign('{{ $portail }}/')" class="bouton {{ $classe }}">Page précédente</button>
                    @endif
                @endforeach
            </div>
        </section>
    </main>
    <footer>Tahiry</footer>
</body>
</html>
