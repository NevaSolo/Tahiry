@include('errors.cadre', [
    'code' => 503,
    'titre' => 'Maintenance en cours',
    'texte' => 'L’outil Recouvrement est en cours de mise à jour. Il sera de nouveau disponible dans quelques minutes. Les autres outils restent accessibles depuis le portail.',
    'actions' => ['recharger', 'portail'],
])
