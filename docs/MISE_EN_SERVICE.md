# Mise en service de Tahiry sur un serveur Linux

Procédure pour installer le portail, l'outil Recouvrement et Keycloak sur un serveur (VPS) Ubuntu 24.04, avec l'envoi des e-mails par Gmail. Compter une demi-journée la première fois.

Les modèles de fichiers sont dans [infra/production/](../infra/production/). Dans tous les exemples, `tahiry.example` est à remplacer par le vrai domaine.

| Adresse | Rôle |
|---|---|
| `https://portail.tahiry.example` | Portail (lanceur, back-office) |
| `https://recouvrement.tahiry.example` | Outil Recouvrement |
| `https://auth.tahiry.example` | Keycloak (connexion unique) |

## 0. Avant de commencer

- **Serveur** : 2 vCPU, 4 Go de RAM (Keycloak en prend 1 Go à lui seul), 40 Go de disque, Ubuntu 24.04.
- **Domaine** : créer trois enregistrements DNS de type A (`portail`, `recouvrement`, `auth`) vers l'adresse IP du serveur, au moins une heure avant l'étape 6 (HTTPS).
- **Compte Gmail dédié** à l'envoi des e-mails (par exemple `tahiry.notifications@gmail.com`), voir § 4. Ne pas utiliser une boîte personnelle.
- **Accès SSH** au serveur avec une clé. L'accès par mot de passe est à désactiver.

## 1. Préparer le serveur

```bash
sudo timedatectl set-timezone Indian/Antananarivo
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server redis-server supervisor git unzip curl certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-redis php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip \
  php8.3-gd php8.3-intl php8.3-bcmath
# Composer
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer
# Node 20 (construction des pages du portail)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash - && sudo apt install -y nodejs
# Docker (Keycloak)
curl -fsSL https://get.docker.com | sudo sh
# Pare-feu : SSH et web uniquement
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

Dans `/etc/php/8.3/fpm/php.ini` : `upload_max_filesize = 10M`, `post_max_size = 12M`, `date.timezone = Indian/Antananarivo`. Puis `sudo systemctl restart php8.3-fpm`.

## 2. Bases de données

```bash
sudo mysql_secure_installation
sudo mysql
```

```sql
CREATE DATABASE tahiry_portail CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE tahiry_recouvrement CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tahiry'@'127.0.0.1' IDENTIFIED BY 'un-mot-de-passe-long';
GRANT ALL ON tahiry_portail.* TO 'tahiry'@'127.0.0.1';
GRANT ALL ON tahiry_recouvrement.* TO 'tahiry'@'127.0.0.1';
```

Pour les sauvegardes, créer `/root/.my.cnf` (droits 600) :

```ini
[client]
user=tahiry
password=un-mot-de-passe-long
host=127.0.0.1
```

## 3. Code source

```bash
sudo mkdir -p /var/www && cd /var/www
sudo git clone https://github.com/<compte>/<depot>.git tahiry
sudo chown -R www-data:www-data /var/www/tahiry
sudo chmod +x tahiry/infra/production/*.sh
```

## 4. Compte Gmail d'envoi

Gmail n'accepte plus le mot de passe du compte pour l'envoi par SMTP : il faut un **mot de passe d'application**.

1. Se connecter au compte Gmail dédié, puis ouvrir *Gérer votre compte Google > Sécurité*.
2. Activer la **validation en deux étapes**.
3. Ouvrir *Mots de passe des applications* (recherche « mots de passe des applications » dans le compte). Créer un mot de passe nommé « Tahiry ».
4. Noter les 16 lettres affichées. Elles ne seront plus montrées.

Réglages communs au portail, à l'outil et à Keycloak : `smtp.gmail.com`, port 587, STARTTLS. L'identifiant est l'adresse Gmail, l'expéditeur aussi : Gmail remplace toute autre adresse d'expéditeur, sauf un alias validé dans *Paramètres > Comptes > Envoyer des e-mails en tant que*.

**Limites** : environ 500 e-mails par jour pour un compte Gmail gratuit, 2 000 avec Google Workspace. C'est suffisant pour une ou deux IMF (invitations, mots de passe oubliés, e-mail du matin aux agents, alertes de facturation). Au-delà, passer à un service d'envoi dédié (Brevo, Mailgun, Amazon SES) : il suffit de changer les variables `MAIL_*`.

## 5. Keycloak

```bash
cd /var/www/tahiry/infra/production/keycloak
sudo tee .env > /dev/null <<'EOF'
KC_DOMAINE=tahiry.example
KEYCLOAK_ADMIN_USER=admin-tahiry
KEYCLOAK_ADMIN_PASSWORD=un-mot-de-passe-long
POSTGRES_PASSWORD=un-autre-mot-de-passe-long
EOF
sudo chmod 600 .env
```

**Préparer le realm.** Le realm versionné (`auth/realms/tahiry-realm.json`) contient des comptes de démo, leurs mots de passe et des secrets de développement : il ne doit jamais être importé tel quel. Le script en produit une copie de production :

```bash
sudo python3 preparer-realm.py --domaine tahiry.example --gmail tahiry.notifications@gmail.com
```

Le script demande le mot de passe d'application Gmail. Il :

- retire les comptes de démo ;
- remplace les adresses localhost par les adresses publiques ;
- tire de nouveaux secrets pour les clients `portail`, `portail-admin` et `app-recouvrement` ;
- règle l'envoi d'e-mails sur Gmail.

Il affiche les trois nouveaux secrets : les garder pour l'étape 7.

```bash
sudo docker compose up -d
sudo docker compose logs -f keycloak    # attendre « Listening on: http://0.0.0.0:8080 », puis Ctrl+C
sudo rm import/tahiry-realm.json        # le realm est importé : le fichier (secrets, mot de passe Gmail) ne sert plus
```

La console d'administration n'est pas publiée sur Internet (Nginx renvoie 403 sur `/admin`). Pour y accéder depuis son poste :

```bash
ssh -L 8180:127.0.0.1:8180 utilisateur@serveur
# puis ouvrir http://localhost:8180/admin dans le navigateur
```

Dans la console, vérifier *Realm settings > Email > Test connection*, qui envoie un e-mail de test à l'adresse du compte admin.

## 6. Nginx et HTTPS

```bash
sudo cp /var/www/tahiry/infra/production/nginx/tahiry.conf /etc/nginx/sites-available/tahiry.conf
sudo sed -i 's/tahiry\.example/vrai-domaine.mg/g' /etc/nginx/sites-available/tahiry.conf
sudo ln -s /etc/nginx/sites-available/tahiry.conf /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d portail.vrai-domaine.mg -d recouvrement.vrai-domaine.mg -d auth.vrai-domaine.mg
```

Certbot ajoute HTTPS et la redirection depuis HTTP, et renouvelle seul les certificats.

## 7. Configuration des deux applications

```bash
cd /var/www/tahiry
sudo -u www-data cp infra/production/env/portail.env portail/.env
sudo -u www-data cp infra/production/env/recouvrement.env app-recouvrement/.env
sudo -u www-data chmod 600 portail/.env app-recouvrement/.env
```

Remplir chaque `.env` (`sudo -u www-data nano portail/.env`) :

- les lignes marquées `⟨…⟩` : mot de passe MySQL, compte Gmail et mot de passe d'application, secrets Keycloak de l'étape 5 ;
- les adresses : remplacer `tahiry.example` ;
- `TAHIRY_WEBHOOK_SECRET` de l'outil : laisser vide pour l'instant, il est renseigné à l'étape 9.

## 8. Première installation

```bash
cd /var/www/tahiry
for app in portail app-recouvrement; do
  (cd $app && sudo -u www-data composer install --no-dev --optimize-autoloader && sudo -u www-data php artisan key:generate --force)
done
(cd portail && sudo -u www-data npm ci && sudo -u www-data npm run build)
(cd portail && sudo -u www-data php artisan migrate --force && sudo -u www-data php artisan db:seed --force)
(cd app-recouvrement && sudo -u www-data php artisan migrate --force)
```

`db:seed` charge le catalogue et l'aide en ligne. Les données de démo ne sont jamais chargées en production. Ne pas relancer `db:seed` plus tard : les adresses du catalogue réglées à l'étape 9 seraient remises à localhost.

**Tâches planifiées et file d'attente :**

```bash
sudo cp infra/production/cron/tahiry /etc/cron.d/tahiry && sudo chmod 644 /etc/cron.d/tahiry
sudo cp infra/production/supervisor/tahiry-portail-file.conf /etc/supervisor/conf.d/
sudo supervisorctl reread && sudo supervisorctl update
```

Le cron lance chaque minute le planificateur des deux applications. Côté outil Recouvrement :

| Heure | Tâche |
|---|---|
| 04:30 | Purge des pièces des dossiers régularisés |
| 05:15 | Recalcul des échéanciers |
| 05:30 | Promesses échues |
| 06:30 | E-mail du matin aux agents |

Côté portail : alertes d'échéance, factures du mois, santé des outils, annonces. Il sauvegarde aussi chaque nuit à 02:00 (§ 11).

**Premier compte (super-admin de l'équipe Tahiry) :**

```bash
cd /var/www/tahiry/portail
sudo -u www-data php artisan tahiry:creer-super-admin prenom.nom@exemple.mg --prenom=Prénom --nom=Nom
```

La commande crée l'organisation éditeur et envoie l'e-mail « choisir mon mot de passe » (valable 72 h). À la première connexion, Keycloak impose la double authentification.

## 9. Catalogue : relier l'outil Recouvrement au portail

Connecté en super-admin, *Back-office > Catalogue*, ligne Recouvrement, **Modifier** :

| Champ | Valeur |
|---|---|
| Adresse de l'outil | `https://recouvrement.tahiry.example` |
| Adresse de santé | `https://recouvrement.tahiry.example/up` |
| Adresse du webhook | `https://recouvrement.tahiry.example/api/webhooks/tahiry` |
| Statut | Actif |

Enregistrer, puis cliquer **Générer le secret** dans la liste. Le secret n'est affiché qu'une fois : le recopier dans `app-recouvrement/.env` (`TAHIRY_WEBHOOK_SECRET=…`). Puis :

```bash
cd /var/www/tahiry/app-recouvrement && sudo -u www-data php artisan config:cache
```

Le bouton **Tester** doit répondre « Webhook reçu par « Recouvrement » ».

## 10. Contrôle

```bash
cd /var/www/tahiry
(cd portail && sudo -u www-data php artisan tahiry:verifier-installation --email=votre-adresse@exemple.mg)
(cd app-recouvrement && sudo -u www-data php artisan recouvrement:verifier-installation --email=votre-adresse@exemple.mg)
```

Chaque commande passe en revue la configuration (mode production, HTTPS, fuseau, secrets), la base, les migrations, Redis, Keycloak, le portail, le planificateur, la file d'attente et l'envoi d'e-mails. Avec `--email`, elle envoie un vrai e-mail de test. Elle s'arrête avec un code d'erreur s'il reste un point bloquant.

Le planificateur et la file d'attente laissent une trace toutes les minutes et toutes les 5 minutes. Juste après l'installation, attendre 5 minutes avant de lancer le contrôle.

## 11. Sauvegardes

Le script [sauvegarder.sh](../infra/production/sauvegarder.sh), lancé chaque nuit par le cron, enregistre dans `/var/backups/tahiry/<date>/` :

- les deux bases MySQL ;
- la base Keycloak ;
- les fichiers privés : pièces jointes, photos de visite, logos.

Il garde 14 jours.

**À faire en plus** : copier ce dossier hors du serveur chaque jour (rsync vers une autre machine, ou un stockage objet). Une sauvegarde sur le même disque ne protège ni d'une panne ni d'une erreur chez l'hébergeur.

**Tester une restauration** avant d'ouvrir à l'IMF pilote, sur une base temporaire :

```bash
zcat tahiry_recouvrement.sql.gz | mysql tahiry_restauration_test
```

## 12. Mises à jour

```bash
cd /var/www/tahiry && sudo -u www-data infra/production/deployer.sh
```

Le script :

1. récupère le code ;
2. met chaque application en maintenance quelques secondes ;
3. installe les dépendances et construit les pages ;
4. applique les migrations et remet les caches à jour ;
5. relance la file d'attente ;
6. lance les deux contrôles.

## Langues

L'interface est en français seul (décision du 04/12/2026 : le public visé parle français). La traduction malagasy de l'outil Recouvrement existe toujours. Pour la réactiver : `TAHIRY_LANGUES=fr,mg` et `RECOUVREMENT_LANGUES=fr,mg` dans les `.env`, ajouter `mg` aux langues du realm (*Realm settings > Localization*), puis `php artisan config:cache`.

## En cas de problème

| Symptôme | Où regarder |
|---|---|
| Erreur 500 | `portail/storage/logs/laravel-<date>.log` ou `app-recouvrement/storage/logs/` |
| Invitations non reçues | `supervisorctl status`, `portail/storage/logs/file-attente.log`, puis *Keycloak > Realm settings > Email > Test connection* |
| Pas d'e-mail du matin | `crontab` : `cat /etc/cron.d/tahiry`, puis `php artisan schedule:list` dans `app-recouvrement` |
| « Le service de connexion ne répond pas » | `docker compose ps` et `docker compose logs keycloak` dans `infra/production/keycloak` |
| Gmail refuse l'envoi (535) | Mot de passe d'application révoqué ou validation en deux étapes désactivée : en recréer un (§ 4) |
