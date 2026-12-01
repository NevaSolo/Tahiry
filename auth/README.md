# Authentification (SSO)

**Rôle :** serveur d'identité Keycloak de la plateforme : connexion unique, mots de passe, double authentification, jetons OIDC pour le portail et chaque outil.

**Adresse en développement :** http://localhost:8180 (console d'administration : utilisateur et mot de passe définis dans `infra/.env`)

## Fonctionnement

Le fichier [realms/tahiry-realm.json](realms/tahiry-realm.json) est importé automatiquement au démarrage de Keycloak
(`start-dev --import-realm`) **si le realm n'existe pas encore**. Après une modification du fichier, il faut supprimer le
realm dans la console (ou repartir d'une base vide) pour qu'il soit réimporté.

## Contenu du realm `tahiry`

| Élément | Valeur |
|---|---|
| Langue | Français par défaut (anglais disponible) |
| Mots de passe | 10 caractères minimum, différent de l'identifiant et de l'e-mail |
| Protection | Blocage temporaire après 5 échecs |
| Jeton d'accès | 5 minutes (renouvelé automatiquement) |
| Session | 2 h d'inactivité, 10 h maximum (7 jours si « Se souvenir de moi ») |
| E-mails | Envoyés vers Mailpit (http://localhost:8025) |

**Rôles du realm (rôles portail) :** `super_admin`, `admin_organisation`, `facturation`, `utilisateur`

**Organisations :** groupes `/organisations/<code>`, transmis dans le jeton sous la clé `organisations`.

**Clients OIDC :**

| Client | Application | Adresse | Rôles propres |
|---|---|---|---|
| `portail` | Portail Tahiry | http://localhost:8100 | — |
| `app-recouvrement` | Outil Recouvrement | http://localhost:8101 | `administrateur`, `superviseur`, `agent`, `lecture` |

Les deux clients sont confidentiels (secret), avec PKCE (S256) et déconnexion globale par le canal du navigateur
(`/auth/deconnexion-sso` sur chaque application).

## Thème de connexion « tahiry »

Le dossier [themes/tahiry/login](themes/tahiry/login) habille toutes les pages Keycloak (connexion, mot de passe oublié,
erreurs) selon la maquette 1 du cahier des charges. Il est monté dans le conteneur et activé par `"loginTheme": "tahiry"`.

| Fichier | Rôle |
|---|---|
| `theme.properties` | Hérite des gabarits `base` de Keycloak ; `lienAide` = lien d'assistance (ex. WhatsApp), vide par défaut |
| `template.ftl` | Mise en page commune : panneau vert, carte du formulaire, langues, aide |
| `login.ftl` | Formulaire de connexion (identifiants HTML `username`, `password`, `kc-login` conservés) |
| `resources/css/tahiry.css` | Charte graphique, version mobile |
| `messages/messages_fr.properties`, `messages_en.properties` | Textes. Accents en `\uXXXX`, apostrophe typographique `’` (l'apostrophe droite est un caractère spécial pour Keycloak) |

En développement, le cache des thèmes est désactivé : une modification est visible en rechargeant la page.

Non disponible pour l'instant : connexion par code SMS (extension et fournisseur SMS à prévoir) et langue malgache
(traduction des textes Keycloak à faire).

## Comptes de test (développement uniquement)

Mot de passe commun : `Tahiry2026!`

| Identifiant | Nom | Organisation | Rôle portail | Rôle Recouvrement |
|---|---|---|---|---|
| `superadmin` | Super Admin | tahiry | super_admin | — |
| `hery` | Hery Rakoto | imf-fanilo | admin_organisation | administrateur |
| `rado` | Rado Andriana | imf-fanilo | utilisateur | agent |

> Les secrets des clients et les mots de passe ci-dessus sont des valeurs de développement, à remplacer en recette et en production.
