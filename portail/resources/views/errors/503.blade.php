@include('errors.cadre', [
    'code' => 503,
    'titre' => __('Maintenance en cours'),
    'texte' => __('Le portail Tahiry est en cours de mise à jour. Il sera de nouveau disponible dans quelques minutes.'),
    'actions' => ['recharger'],
    'aide' => true,
])
