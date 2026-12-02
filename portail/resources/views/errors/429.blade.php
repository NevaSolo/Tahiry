@include('errors.cadre', [
    'code' => 429,
    'titre' => __('Trop de demandes'),
    'texte' => __('Vous avez fait beaucoup de demandes en peu de temps. Patientez une minute puis réessayez.'),
    'actions' => ['recharger', 'accueil'],
])
