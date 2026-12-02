@include('errors.cadre', [
    'code' => 419,
    'titre' => __('Page expirée'),
    'texte' => __('La page est restée ouverte trop longtemps. Rechargez-la puis recommencez votre action.'),
    'actions' => ['recharger', 'accueil'],
])
