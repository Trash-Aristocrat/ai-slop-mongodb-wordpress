// Выполняется ОДИН раз — при первой инициализации тома MongoDB
// (docker-entrypoint-initdb.d запускает скрипт от имени root-пользователя).
//
// Создаёт отдельного пользователя для WordPress и коллекцию кэша с TTL-индексом.

const wpDb   = (typeof process !== 'undefined' && process.env.MONGO_WP_DB)   || 'wordpress';
const wpUser = (typeof process !== 'undefined' && process.env.MONGO_WP_USER) || 'wordpress';
const wpPass = (typeof process !== 'undefined' && process.env.MONGO_WP_PASSWORD) || 'wp_mongo_pass';

db = db.getSiblingDB(wpDb);

db.createUser({
  user: wpUser,
  pwd: wpPass,
  roles: [{ role: 'readWrite', db: wpDb }],
});
print('Создан пользователь "' + wpUser + '" для базы "' + wpDb + '"');

// Коллекция объектного кэша WordPress.
// Индекс по полю e (дата истечения) с expireAfterSeconds: 0 —
// MongoDB сама удаляет просроченные записи кэша в фоне.
db.object_cache.createIndex({ e: 1 }, { expireAfterSeconds: 0, name: 'wp_mongo_cache_ttl' });
print('Коллекция "object_cache" готова (TTL-индекс создан)');
