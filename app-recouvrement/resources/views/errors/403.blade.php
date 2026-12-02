@php
    // Motif précis seulement s'il vient de l'outil (abort(403, '…')), jamais le texte anglais par défaut de Laravel
    $message = $exception?->getMessage();
    $precision = $message && ! str_starts_with($message, 'This action') && $message !== 'Forbidden' ? $message : null;
@endphp
@include('errors.cadre', [
    'code' => 403,
    'titre' => 'Accès refusé',
    'texte' => 'Vous n’avez pas les droits nécessaires pour ouvrir cette page de l’outil Recouvrement. Si vous pensez que c’est une erreur, demandez à l’administrateur de votre organisation.',
    'precision' => $precision,
])
