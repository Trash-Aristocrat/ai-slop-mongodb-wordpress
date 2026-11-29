#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
umask 077
folder="backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$folder"
printf 'Не редактируйте сайт и не принимайте новые заявки во время согласованного резервного копирования.\n'
docker compose exec -T db sh -c 'exec mariadb-dump --single-transaction --skip-lock-tables --user="$MARIADB_USER" --password="$MARIADB_PASSWORD" "$MARIADB_DATABASE"' | gzip > "$folder/wordpress.sql.gz"
docker compose exec -T mongo sh -c 'exec mongodump --quiet --host 127.0.0.1 --username "$MONGO_APP_USER" --password "$MONGO_APP_PASSWORD" --authenticationDatabase "$MONGO_INITDB_DATABASE" --db "$MONGO_INITDB_DATABASE" --archive --gzip' > "$folder/mongodb.archive.gz"
docker compose exec -T wordpress tar -czf - -C /var/www/html wp-content > "$folder/wp-content.tar.gz"
printf 'Сохранено: %s (WordPress SQL, MongoDB, wp-content).\n' "$folder"
printf 'Копии содержат персональные данные. Не публикуйте их; настройте отдельный срок хранения.\n'
