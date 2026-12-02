@php
    // Message précis seulement s'il vient du portail (abort(403, '…')), jamais le texte anglais par défaut de Laravel
    $message = $exception?->getMessage();
    $precision = $message && ! str_starts_with($message, 'This action') && $message !== 'Forbidden' ? __($message) : null;
@endphp
@include('errors.cadre', [
    'code' => 403,
    'titre' => __('Accès refusé'),
    'texte' => __('Vous n’avez pas les droits nécessaires pour ouvrir cette page. Si vous pensez que c’est une erreur, demandez à l’administrateur de votre organisation.'),
    'precision' => $precision,
])
