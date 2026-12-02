@include('errors.cadre', [
    'code' => 429,
    'titre' => 'Trop de demandes',
    'texte' => 'Vous avez fait beaucoup de demandes en peu de temps. Patientez une minute puis réessayez.',
    'actions' => ['recharger', 'portail'],
])
