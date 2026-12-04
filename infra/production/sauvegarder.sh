#!/usr/bin/env bash
# Sauvegarde de nuit (lancée par /etc/cron.d/tahiry) : bases MySQL du portail et de l'outil, base Postgres de Keycloak,
# fichiers privés (pièces jointes, photos, logos). Gardées 14 jours dans /var/backups/tahiry.
# Identifiants MySQL lus dans /root/.my.cnf ([client] user=… password=…), jamais en clair ici.
# À copier aussi hors du serveur (rsync, stockage objet) : une sauvegarde sur le même disque ne protège pas d'une panne.
set -euo pipefail

DESTINATION=/var/backups/tahiry/$(date +%F)
mkdir -p "$DESTINATION"
chmod 700 /var/backups/tahiry

for base in tahiry_portail tahiry_recouvrement; do
    mysqldump --single-transaction --routines --triggers "$base" | gzip > "$DESTINATION/$base.sql.gz"
done

docker exec tahiry-auth-postgres-1 pg_dump -U keycloak keycloak | gzip > "$DESTINATION/keycloak.sql.gz"

tar -czf "$DESTINATION/fichiers.tar.gz" -C /var/www/tahiry portail/storage/app app-recouvrement/storage/app

find /var/backups/tahiry -mindepth 1 -maxdepth 1 -type d -mtime +14 -exec rm -rf {} +
echo "$(date '+%F %T') sauvegarde terminée : $(du -sh "$DESTINATION" | cut -f1)"
