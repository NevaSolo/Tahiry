#!/bin/bash
# Exécuté une seule fois, au premier démarrage du conteneur MySQL (volume vide).
# Crée les bases listées dans MYSQL_EXTRA_DATABASES et les accorde à MYSQL_USER.
set -e

for base in ${MYSQL_EXTRA_DATABASES}; do
  echo "Création de la base ${base} pour ${MYSQL_USER}"
  mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<-EOSQL
    CREATE DATABASE IF NOT EXISTS \`${base}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    GRANT ALL PRIVILEGES ON \`${base}\`.* TO '${MYSQL_USER}'@'%';
EOSQL
done

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" -e "FLUSH PRIVILEGES;"
