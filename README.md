# Plateforme Tahiry (nom de travail)

Suite d'outils métier pour les institutions financières et les entreprises à Madagascar, regroupés derrière un
**portail commun** avec **connexion unique** (SSO Keycloak). Chaque outil est un projet indépendant.

Cahier des charges : [docs/CDC_Portail_Tahiry.pdf](docs/CDC_Portail_Tahiry.pdf) · Tâches à venir : [docs/A_FAIRE.md](docs/A_FAIRE.md)

## Démarrage rapide

**Prérequis :** Docker Desktop, PHP 8.2+ (extensions `pdo_mysql`, `redis`, `intl`), Composer 2, Node 20+.

### Première installation

```bash
# 1. Services (MySQL, Keycloak, Redis, Mailpit, Adminer)
cd infra
cp .env.example .env
docker compose up -d          # premier démarrage de Keycloak : plusieurs minutes

# 2. Portail
cd ../portail
cp .env.example .env          # puis renseigner DB_PASSWORD et KEYCLOAK_CLIENT_SECRET (valeurs de infra/.env et du realm)
composer install
npm install
php artisan key:generate
php artisan migrate --seed    # tables + catalogue + données de démo
npm run build                 # publie aussi les composants de ui-commune dans public/ui

# 3. Outil Recouvrement
cd ../app-recouvrement
cp .env.example .env          # puis renseigner DB_PASSWORD et KEYCLOAK_CLIENT_SECRET (secret du client app-recouvrement dans le realm)
composer install
php artisan key:generate
php artisan migrate --seed    # tables du recouvrement + 24 dossiers de démonstration pour IMF Fanilo
```

### Au quotidien

Trois terminaux :

| Terminal | Commande | Adresse |
|---|---|---|
| 1 | `cd infra && docker compose up -d` | — |
| 2 | `cd portail && composer dev` | http://localhost:8100 |
| 3 | `cd app-recouvrement && composer dev` | http://localhost:8101 |

Puis ouvrir **http://localhost:8100** et se connecter avec un compte de test.

## Comptes de test (développement uniquement)

Mot de passe commun : `Tahiry2026!`

| Identifiant | Profil | Ce qu'on voit |
|---|---|---|
| `hery` | Administrateur, IMF Fanilo | 3 outils souscrits (Recouvrement ouvrable), bandeau d'abonnement, activité de l'organisation |
| `rado` | Agent, IMF Fanilo | Recouvrement seulement, sans détail d'abonnement ; dans l'outil, ses 8 dossiers de démonstration |
| `superadmin` | Éditeur Tahiry | Aucun abonnement : tous les outils grisés, accès refusé à Recouvrement |

## Adresses et ports

| Service | Adresse | Identifiants |
|---|---|---|
| Portail | http://localhost:8100 | comptes de test |
| Outil Recouvrement | http://localhost:8101 | comptes de test |
| Keycloak (console) | http://localhost:8180 | `infra/.env` : `KEYCLOAK_ADMIN_USER` / `KEYCLOAK_ADMIN_PASSWORD` |
| Adminer (bases) | http://localhost:8081 | serveur `mysql`, utilisateur et mot de passe de `infra/.env` |
| Mailpit (e-mails) | http://localhost:8025 | — |
| MySQL | `localhost:3310` | `infra/.env` |
| PostgreSQL (Keycloak) | `localhost:5433` | `infra/.env` |
| Redis | `localhost:6379` | — |

Les ports 3306, 3307, 8000 et 8080 sont évités car souvent occupés (WAMP, autres projets). Tous sont modifiables dans `infra/.env`.

## Organisation du dépôt

| Dossier | Contenu | État |
|---|---|---|
| [docs/](docs/) | Cahier des charges (PDF) et script de génération, tâches à venir | ✅ |
| [infra/](infra/) | `docker-compose.yml` de développement, initialisation MySQL | ✅ |
| [auth/](auth/) | Realm Keycloak `tahiry` (clients, rôles, comptes de test) et thème de connexion | ✅ |
| [portail/](portail/) | Portail : Laravel 12 + Inertia + React + Tailwind | ✅ connexion SSO, lanceur, API `/api/me/apps` |
| [app-recouvrement/](app-recouvrement/) | Outil Recouvrement : Laravel 12 + Blade ([cahier des charges](docs/CDC_Recouvrement_Tahiry.pdf)) | ✅ lots 1 et 2 : import de l'état des impayés, dossiers, relances, paiements, promesses, file du jour, pièces jointes, version téléphone |
| [ui-commune/](ui-commune/) | Sélecteur d'applications commun `<tahiry-selecteur>` (Web Component), publié par le portail sous `/ui/` | ✅ |
| `app-credit/`, `app-rapprochement/`, `app-kyc/`, `app-reclamations/`, `app-paie/`, `app-saisie/` | Autres outils | ⏳ à faire |

## Comment fonctionne la connexion unique

1. Le portail et chaque outil délèguent la connexion à **Keycloak** (OpenID Connect + PKCE) : aucun ne manipule les mots de passe.
2. Le **portail** est la référence pour les organisations, abonnements et accès aux outils (base `tahiry_portail`).
3. Un outil reçoit un jeton Keycloak, puis demande au portail (`GET /api/me/apps`) si l'utilisateur a droit à l'outil.
4. La déconnexion depuis le portail ou depuis un outil ferme la session partout (déconnexion par le canal du navigateur).
5. Le portail prévient les outils par **webhooks signés** (compte désactivé, accès retiré, abonnement expiré) : voir [docs/WEBHOOKS.md](docs/WEBHOOKS.md).

## Conventions

- Tables et colonnes **en français**, sans accents, en snake_case (`organisations`, `cree_le`, `organisation_id`) :
  voir le cahier des charges, section 9.1. Les routes d'API restent en anglais.
- Interface en français, fuseau `Indian/Antananarivo`, montants en Ariary (entiers).
- Secrets uniquement dans les fichiers `.env` (jamais versionnés). Les valeurs du realm et des `.env.example`
  marquées `_dev_a_changer` sont réservées au développement.

## Commandes utiles

```bash
# Tests (portail : 322, outil Recouvrement : 127 ; ici : php artisan test --testsuite=Feature)
cd portail && php artisan test
cd app-recouvrement && php artisan test

# Réinitialiser la base du portail avec les données de démo
cd portail && php artisan migrate:fresh --seed

# Recouvrement : recréer les dossiers de démonstration (prêts DEMO-…, les autres dossiers ne sont pas touchés)
cd app-recouvrement && php artisan db:seed

# Recouvrement : promesses dont le délai est passé → rompues (planifié chaque matin à 5 h 30 ; en production,
# une tâche cron « php artisan schedule:run » chaque minute). Les écrans Promesses et Ma file le font aussi à l'affichage.
cd app-recouvrement && php artisan recouvrement:promesses

# Factures : émettre celles du mois (planifié le 1er) et enregistrer un paiement
cd portail && php artisan tahiry:generer-factures 2026-12
cd portail && php artisan tahiry:facture-payee FAC-2026-0011 --moyen=mvola --reference=MP123

# Alertes d'échéance des abonnements (planifiées chaque matin à 7 h, sans doublon)
cd portail && php artisan tahiry:alertes-echeance

# Réimporter le realm Keycloak après modification de auth/realms/tahiry-realm.json
# (l'import ne se fait que si le realm n'existe pas : supprimer le realm dans la console, puis)
cd infra && docker compose restart keycloak
```

## Problèmes fréquents

| Symptôme | Cause et solution |
|---|---|
| `Accès refusé pour l'utilisateur 'tahiry'` (message en français) | Un autre MySQL (WAMP) répond sur le port. Vérifier `DB_PORT=3310` dans le `.env` du projet. |
| La page de connexion ne répond pas juste après `docker compose up` | Keycloak démarre encore (jusqu'à plusieurs minutes la première fois) : `docker compose logs -f keycloak`. |
| Une modification du thème Keycloak n'apparaît pas | Recharger la page sans cache (Ctrl+F5). Le cache des thèmes est désactivé en développement. |
| Erreur 419 au moment de se déconnecter | Cookies `localhost` partagés entre applications : vider les cookies de `localhost` et se reconnecter. |
| Aucun SMS n'arrive sur un téléphone | Normal en développement : pilote `SMS_PILOTE=journal`, les SMS sont écrits dans `portail/storage/logs/sms.log` (et partent par la file d'attente : `composer dev`). |
| `composer install` s'arrête sur « Could not scan for classes inside …/vendor/… » | 7-Zip ne fonctionne pas sur la machine (Composer l'utilise en priorité). Réinstaller 7-Zip, ou en attendant : `php -d disable_functions=proc_open chemin/vers/composer.phar install --no-scripts` puis `php artisan package:discover`. |
| `php artisan pail` échoue | Non pris en charge sous Windows : utiliser `storage/logs/laravel.log`. |
