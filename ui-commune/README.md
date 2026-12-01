# Interface commune

**Rôle :** composants web partagés par le portail et tous les outils. Aujourd'hui : le **sélecteur d'applications**
`<tahiry-selecteur>` (cahier des charges F-72, maquette 6).

**Technologie :** JavaScript sans dépendance ni compilation (Custom Element + Shadow DOM). Le style est isolé :
le composant s'affiche de la même façon dans une page React, Blade, Vue…

## Publication

Le fichier `src/tahiry-selecteur.js` est copié dans `portail/public/ui/` par `node scripts/publier.mjs`.
C'est fait automatiquement par `npm run build` et `npm run dev` du portail. Le portail le sert ensuite à l'adresse
`http://localhost:8100/ui/tahiry-selecteur.js` (en production : `cdn.tahiry.mg`).

## Utilisation dans un outil

```html
<script src="http://localhost:8100/ui/tahiry-selecteur.js?v=1" defer></script>

<!-- Mode 1 : l'outil a déjà la liste (GET /api/me/apps appelé côté serveur) -->
<tahiry-selecteur outil="recouvrement" organisation="IMF Fanilo" portail="http://localhost:8100/"
                  donnees='[{"code":"recouvrement","sigle":"RC","nom":"Recouvrement","couleur":"#ea580c","ouvrable":true,"url":"…"}]'>
</tahiry-selecteur>
```

```js
// Mode 2 : application 100 % navigateur, le composant appelle l'API du portail lui-même
const s = document.querySelector('tahiry-selecteur');
s.setAttribute('api', 'http://localhost:8100/api/me/apps');
s.jeton = jetonAccesKeycloak; // propriété JavaScript uniquement, jamais un attribut HTML
```

| Attribut | Rôle |
|---|---|
| `outil` | Code de l'outil courant (mis en évidence) |
| `organisation` | Nom affiché en haut du panneau |
| `portail` | Adresse du lien « Ouvrir le portail » |
| `donnees` | Liste des outils au format de `GET /api/me/apps` (`donnees`) |
| `api` | Adresse de `GET /api/me/apps` (mode 2, avec la propriété `jeton`) |

Accessibilité : bouton annoncé « Vos outils Tahiry », Échap pour fermer, flèches pour se déplacer dans la grille,
clic en dehors pour fermer. Les adresses et couleurs reçues sont contrôlées (http(s) et `#RRGGBB` uniquement).
