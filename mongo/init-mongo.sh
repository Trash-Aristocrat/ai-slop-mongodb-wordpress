#!/bin/bash
# Выполняется ОДИН раз — при первой инициализации тома MongoDB
# (docker-entrypoint-initdb.d запускает .sh-файлы от имени bash при
# запущенном без --auth временном mongod, поэтому createUser работает).
#
# Создаёт пользователя WordPress и TTL-индекс коллекции кэша.
# Работает и в mongo:4.4 (клиент "mongo"), и в mongo 5.0+ (клиент "mongosh").

set -eu

CLIENT="mongo"
command -v mongosh >/dev/null 2>&1 && CLIENT="mongosh"

WPDB="${MONGO_WP_DB:-${MONGO_INITDB_DATABASE:-wordpress}}"
WPUSER="${MONGO_WP_USER:-wordpress}"
WPPASS="${MONGO_WP_PASSWORD:-wp_mongo_pass}"

"$CLIENT" --quiet "$WPDB" <<EOS
if (db.getUser('$WPUSER')) {
  print('MongoDB init: пользователь $WPUSER уже существует');
} else {
  db.createUser({ user: '$WPUSER', pwd: '$WPPASS', roles: [{ role: 'readWrite', db: '$WPDB' }] });
  print('MongoDB init: создан пользователь $WPUSER для базы $WPDB');
}
db.object_cache.createIndex({ e: 1 }, { expireAfterSeconds: 0, name: 'wp_mongo_cache_ttl' });
print('MongoDB init: коллекция object_cache и TTL-индекс готовы');
EOS
