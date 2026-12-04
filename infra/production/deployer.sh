#!/usr/bin/env bash
# Déploiement (première installation et mises à jour) du portail et de l'outil Recouvrement.
# À lancer sur le serveur, depuis /var/www/tahiry : sudo -u www-data infra/production/deployer.sh
# Chaque application est mise en maintenance le temps des migrations, puis contrôlée.
set -euo pipefail

RACINE=/var/www/tahiry
cd "$RACINE"
echo "== Récupération du code"
git pull --ff-only

deployer_laravel() {
    local dossier=$1
    echo "== $dossier"
    cd "$RACINE/$dossier"
    php artisan down --retry=30 || true
    composer install --no-dev --optimize-autoloader --no-interaction
    if [ -f package.json ] && grep -q '"build"' package.json; then
        npm ci --no-audit --no-fund
        npm run build
    fi
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    php artisan up
}

deployer_laravel portail
deployer_laravel app-recouvrement

echo "== Relance de la file d'attente du portail (Supervisor la redémarre avec le nouveau code)"
cd "$RACINE/portail" && php artisan queue:restart

echo "== Contrôles"
cd "$RACINE/portail" && php artisan tahiry:verifier-installation || echo "!! Portail : voir les erreurs ci-dessus"
cd "$RACINE/app-recouvrement" && php artisan recouvrement:verifier-installation || echo "!! Recouvrement : voir les erreurs ci-dessus"
