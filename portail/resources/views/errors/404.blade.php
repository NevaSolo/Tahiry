@include('errors.cadre', [
    'code' => 404,
    'titre' => __('Page introuvable'),
    'texte' => __('Cette page n’existe pas ou n’est plus disponible. Le lien est peut-être incomplet, ou l’élément a été supprimé.'),
])
