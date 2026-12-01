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

### Rôles portés par des groupes

Les rôles ne sont **jamais attribués directement** aux comptes : ils viennent de groupes qui les portent.

| Groupe | Porte | Sert à |
|---|---|---|
| `/organisations/<code>` | — | Organisation de l'utilisateur |
| `/roles-portail/<rôle>` | rôle de realm du même nom | Rôle portail |
| `/outils/<code outil>/<rôle>` | rôle du client de l'outil (ex. `app-recouvrement` → `agent`) | Rôle dans un outil |

Le **portail est la seule source de vérité** : à chaque modification (rôle, accès, désactivation, invitation) et à
chaque connexion, il recopie l'état de l'utilisateur dans Keycloak en ajoutant ou retirant le compte dans ces groupes
(tâche en file d'attente `SynchroniserUtilisateurKeycloak`). Un compte désactivé dans le portail est désactivé dans
Keycloak et ses sessions sont fermées. Resynchronisation manuelle : `php artisan tahiry:synchroniser-keycloak --tous`.

**Pour brancher un nouvel outil :** créer son client, ses rôles, puis les groupes `/outils/<code>/<rôle>` portant ces
rôles (dans ce fichier et dans Keycloak). Tant que les groupes n'existent pas, la synchronisation les signale sans bloquer.

Le jeton contient la revendication **`groupes`** (chemins complets). Les applications n'en retiennent comme
organisation que les chemins `/organisations/<code>`.

**Clients OIDC :**

| Client | Application | Adresse | Rôles propres |
|---|---|---|---|
| `portail` | Portail Tahiry | http://localhost:8100 | — |
| `app-recouvrement` | Outil Recouvrement | http://localhost:8101 | `administrateur`, `superviseur`, `agent`, `lecture` |
| `portail-admin` | Compte technique du portail (sans connexion) | — | Droits `realm-management` : `manage-users`, `view-users`, `query-users`, `query-groups` uniquement |

Les clients `portail` et `app-recouvrement` sont confidentiels (secret), avec PKCE (S256) et déconnexion globale par
le canal du navigateur (`/auth/deconnexion-sso` sur chaque application). `portail-admin` n'a ni connexion
utilisateur ni accès à la configuration des applications (volontairement pas de `view-clients`, qui exposerait leurs secrets).

## Double authentification (F-03)

- **Obligatoire** pour les rôles `admin_organisation` et `super_admin` : ils incluent le rôle technique
  `double_authentification_obligatoire`. À la première connexion sans application d'authentification, Keycloak
  impose sa configuration (Google Authenticator, Microsoft Authenticator, FreeOTP… : code TOTP à 6 chiffres, 30 s).
- **Facultative** pour les autres : demandée seulement si l'utilisateur l'a activée (portail → avatar → Sécurité du compte).
- Appliquée par le parcours de connexion **`navigateur-tahiry`** (copie du parcours `browser`) :
  - branche « code si configuré » : utilisateurs **sans** le rôle technique ;
  - branche « 2FA obligatoire » : utilisateurs **avec** le rôle technique (configuration imposée si absente).
- Le portail affiche l'état, permet de remplacer ou retirer son appareil (si facultative), et à un administrateur de
  **réinitialiser** la 2FA d'un collègue (téléphone perdu). Il ne voit jamais la clé secrète.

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

Le dossier [themes/tahiry/email](themes/tahiry/email) habille les e-mails **d'invitation** (« Activez votre accès à
Tahiry », lien valable 72 h) et **de mot de passe oublié** (lien valable 30 min), activé par `"emailTheme": "tahiry"`.
Mise en page en tableaux et styles en ligne (seule présentation fiable dans les messageries), version texte incluse.

Non disponible pour l'instant : connexion par code SMS (extension et fournisseur SMS à prévoir) et langue malgache
(traduction des textes Keycloak à faire).

## Comptes de test (développement uniquement)

Mot de passe commun : `Tahiry2026!`

| Identifiant | Nom | Organisation | Rôle portail | Rôle Recouvrement |
|---|---|---|---|---|
| `superadmin` | Super Admin | tahiry | super_admin | — |
| `hery` | Hery Rakoto | imf-fanilo | admin_organisation | administrateur |
| `rado` | Rado Andriana | imf-fanilo | utilisateur | agent |
| `fara` | Fara Rasoa | imf-fanilo | utilisateur | superviseur |
| `nirina` | Nirina Ravelo | imf-fanilo | facturation | — |
| `mamy` | Mamy Randria | imf-fanilo | utilisateur (compte désactivé) | — |

> Les secrets des clients et les mots de passe ci-dessus sont des valeurs de développement, à remplacer en recette et en production.

> `hery` et `superadmin` sont administrateurs : **la double authentification leur est imposée**. À la première
> connexion, il faut scanner le code QR avec une application d'authentification sur son téléphone, puis saisir le code.
