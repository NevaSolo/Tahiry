@include('errors.cadre', [
    'code' => 500,
    'titre' => __('Une erreur est survenue'),
    'texte' => __('Le portail a rencontré un problème inattendu. L’équipe Tahiry est prévenue. Réessayez dans quelques instants.'),
    'actions' => ['recharger', 'accueil'],
    'aide' => true,
])
