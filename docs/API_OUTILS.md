# API du portail pour les outils (F-70, F-71)

Toutes les routes attendent un **jeton d'accès Keycloak** du realm `tahiry` : `Authorization: Bearer <jeton>`.
Le portail vérifie la signature, l'expiration, l'émetteur et l'application émettrice (le portail ou un outil du
catalogue). Réponses en JSON, erreurs au format `{ "message": "…" }`.

| Route | Jeton | Usage |
|---|---|---|
| `GET /api/me` | utilisateur | Profil : prénom, nom, e-mail, rôle portail, organisation (code, nom, fuseau horaire, liste des agences, adresse, téléphone, e-mail, NIF, STAT, `logo` : vrai si un logo existe), agence de l'utilisateur |
| `GET /api/me/organisation/logo` | utilisateur | Logo de l'organisation (PNG, JPEG ou WebP), pour l'en-tête des documents ; `404` sans logo |
| `GET /api/me/apps` | utilisateur | Outils du catalogue et leur état pour cet utilisateur (sélecteur d'applications) |
| `GET /api/organizations/{code}/entitlements` | utilisateur **ou** compte de service de l'outil | Droits de l'organisation (ci-dessous) |

## Droits d'une organisation

`GET /api/organizations/imf-fanilo/entitlements`

Le code de l'organisation se lit dans le jeton de l'utilisateur (claim `groupes`, chemin `/organisations/<code>`).

**Qui peut appeler :**

- **Un utilisateur** (jeton obtenu par l'outil à la connexion) : uniquement sa propre organisation, avec tous les
  outils qu'elle a souscrits. Une autre organisation répond `404`, comme une organisation inexistante.
- **Le compte de service de l'outil** (flux `client_credentials` avec l'identifiant et le secret du client Keycloak
  de l'outil) : toute organisation, mais la réponse ne porte **que sur cet outil**. C'est le mode conseillé pour une
  vérification côté serveur, par exemple au démarrage d'une session ou dans une tâche planifiée.

```bash
curl -s -X POST https://auth.tahiry.mg/realms/tahiry/protocol/openid-connect/token \
  -d grant_type=client_credentials -d client_id=app-recouvrement -d client_secret=…
```

**Réponse :**

```json
{
  "donnees": {
    "organisation": { "code": "imf-fanilo", "nom": "IMF Fanilo", "statut": "actif", "fuseau_horaire": "Indian/Antananarivo" },
    "acces_ouvert": true,
    "abonnement": {
      "offre": { "code": "pack-institution", "nom": "Pack Institution" },
      "debut_le": "2026-01-01", "fin_le": "2026-12-24", "fin_acces": "2026-12-31",
      "jours_restants": 22, "en_delai_de_grace": false
    },
    "limites": { "utilisateurs_max": 25, "utilisateurs_occupes": 5, "utilisateurs_disponibles": 20 },
    "outils": [
      { "code": "recouvrement", "nom": "Recouvrement", "souscrit": true, "statut_catalogue": "actif",
        "acces_ouvert": true, "roles": ["administrateur", "superviseur", "agent", "lecture"] }
    ]
  },
  "genere_le": "2026-12-02T11:10:10+03:00"
}
```

- `acces_ouvert` est la réponse courte : **laisser entrer ou non**. Il vaut `false` si l'organisation est suspendue,
  si elle n'a pas d'abonnement en vigueur (délai de grâce compris) ou si l'outil n'est pas inclus dans son offre.
- `abonnement` vaut `null` sans abonnement en vigueur ; `utilisateurs_max` vaut `null` si l'offre est illimitée.
- `utilisateurs_occupes` compte les comptes actifs et les invitations en attente.
- La réponse peut être gardée **une minute** (`Cache-Control: private, max-age=60`). Pour une coupure immédiate,
  s'appuyer sur les webhooks ([WEBHOOKS.md](WEBHOOKS.md)).

**Codes de réponse :** `200` ; `401` jeton absent, invalide ou expiré (ou utilisateur désactivé) ; `403` compte de
service d'un client qui n'est associé à aucun outil ; `404` organisation introuvable ou hors de portée ; `429` trop de
requêtes (300 par minute).
