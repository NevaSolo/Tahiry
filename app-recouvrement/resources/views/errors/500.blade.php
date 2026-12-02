@include('errors.cadre', [
    'code' => 500,
    'titre' => 'Une erreur est survenue',
    'texte' => 'L’outil Recouvrement a rencontré un problème inattendu. Réessayez dans quelques instants ; si le problème persiste, signalez-le depuis la page Support du portail Tahiry.',
    'actions' => ['recharger', 'portail'],
])
