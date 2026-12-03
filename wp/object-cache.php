<?php
/**
 * Object Cache: MongoDB
 *
 * Постоянный объектный кэш WordPress на MongoDB.
 * Drop-in: wp-content/object-cache.php (загружается ядром WordPress автоматически).
 *
 * Требования:
 *   - PHP-расширение mongodb (PECL)  — установлено в Dockerfile;
 *   - библиотека mongodb/mongodb     — установлена в /opt/mongodb-phplib (Dockerfile);
 *   - сервер MongoDB                 — контейнер "mongodb" из docker-compose.yml.
 *
 * Настройка (в порядке приоритета):
 *   1) константы wp-config.php:  WP_MONGO_URI, WP_MONGO_DB, WP_MONGO_COLLECTION;
 *   2) переменные окружения:     WP_MONGO_URI, WP_MONGO_DB, WP_MONGO_COLLECTION.
 *
 * Схема хранения (коллекция object_cache):
 *   { _id: "b:<blog>:<group>:<key>",  t: "s", v: Binary(serialize(data)), e: UTCDateTime }
 *   { _id: "g:<group>:<key>",         t: "n", n: 12345,                 e: UTCDateTime }
 *   Поле e (дата истечения) + TTL-индекс: MongoDB сама удаляет просроченные записи.
 *
 * Отказоустойчивость: если MongoDB недоступна, кэш автоматически работает
 * в памяти текущего запроса (сайт не падает), состояние видно в админке и `wp mongodb status`.
 *
 * Version: 1.0.1
 * Requires PHP: 8.1
 * Совместимо с линиями 1.x и 2.x драйвера ext-mongodb и библиотеки mongodb/mongodb.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Высокоуровневая библиотека mongodb/mongodb (класс MongoDB\Client).
if ( file_exists( '/opt/mongodb-phplib/vendor/autoload.php' ) ) {
	require_once '/opt/mongodb-phplib/vendor/autoload.php';
}

if ( ! defined( 'WP_MONGO_URI' ) ) {
	$_env_uri = getenv( 'WP_MONGO_URI' );
	define( 'WP_MONGO_URI', $_env_uri ? $_env_uri : 'mongodb://mongodb:27017/wordpress' );
}
unset( $_env_uri );

if ( ! defined( 'WP_MONGO_DB' ) ) {
	$_env_db = getenv( 'WP_MONGO_DB' );
	define( 'WP_MONGO_DB', $_env_db ? $_env_db : 'wordpress' );
}
unset( $_env_db );

if ( ! defined( 'WP_MONGO_COLLECTION' ) ) {
	$_env_coll = getenv( 'WP_MONGO_COLLECTION' );
	define( 'WP_MONGO_COLLECTION', $_env_coll ? $_env_coll : 'object_cache' );
}
unset( $_env_coll );

final class WP_Object_Cache {

	/** Драйвер и библиотека найдены? */
	private bool $driver_available = false;

	/** @var \MongoDB\Client|null */
	private $client = null;

	/** @var \MongoDB\Collection|null */
	private $collection = null;

	/** MongoDB недоступна — до конца запроса не пытаемся reconnect'иться. */
	private bool $mongo_failed = false;

	/** L1-кэш текущего запроса (память) + резерв при недоступности MongoDB. */
	private array $memory = array();

	/** Группы, общие для всех сайтов сети (без префикса блога). */
	private array $global_groups = array(
		'users', 'userlogins', 'usermeta', 'user_meta', 'site-transient',
		'site-options', 'site-lookup', 'blog-lookup', 'blog-details',
		'rss', 'global-posts', 'blog-id-cache', 'networks', 'sites',
		'site-details', 'user_email', 'user_slugs', 'network-lookup',
	);

	/** Группы, которые не нужно сохранять постоянно. */
	private array $non_persistent_groups = array();

	private string $blog_prefix = '';
	private bool $multisite     = false;

	public int $cache_hits   = 0;
	public int $cache_misses = 0;

	public function __construct() {
		$this->driver_available = class_exists( '\MongoDB\Client' );
		$this->multisite        = function_exists( 'is_multisite' ) && is_multisite();
		if ( $this->multisite ) {
			$this->blog_prefix = (int) get_current_blog_id() . ':';
		}
	}

	/* ---------------------------------------------------------------------
	 * Подключение
	 * ------------------------------------------------------------------- */

	private function connect(): bool {
		if ( ! $this->driver_available || $this->mongo_failed ) {
			return false;
		}
		if ( $this->collection instanceof \MongoDB\Collection ) {
			return true;
		}
		try {
			$this->client = new \MongoDB\Client(
				WP_MONGO_URI,
				array(
					'serverSelectionTimeoutMS' => 2000,
					'connectTimeoutMS'         => 2000,
					'socketTimeoutMS'          => 5000,
				)
			);
			$db                = $this->client->selectDatabase( WP_MONGO_DB );
			$this->collection  = $db->selectCollection( WP_MONGO_COLLECTION );
			$db->command( array( 'ping' => 1 ) ); // форсирует выбор сервера.

			static $index_created = false;
			if ( ! $index_created ) {
				// TTL-индекс: MongoDB удаляет документы, у которых поле e в прошлом.
				$this->collection->createIndex(
					array( 'e' => 1 ),
					array( 'expireAfterSeconds' => 0, 'name' => 'wp_mongo_cache_ttl' )
				);
				$index_created = true;
			}
			return true;
		} catch ( \Throwable $e ) {
			$this->mark_failed( $e );
			return false;
		}
	}

	private function mark_failed( ?\Throwable $e = null ): void {
		$this->mongo_failed = true;
		$this->collection   = null;
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log(
				'[MongoDB Object Cache] MongoDB недоступна, использую резервный кэш в памяти.'
				. ( $e ? ' Причина: ' . $e->getMessage() : '' )
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Служебные методы
	 * ------------------------------------------------------------------- */

	private function full_key( string $key, string $group ): string {
		if ( in_array( $group, $this->global_groups, true ) ) {
			return 'g:' . $group . ':' . $key;
		}
		return 'b:' . $this->blog_prefix . $group . ':' . $key;
	}

	private function full_prefix( string $group ): string {
		if ( in_array( $group, $this->global_groups, true ) ) {
			return 'g:' . $group . ':';
		}
		return 'b:' . $this->blog_prefix . $group . ':';
	}

	/** Поле e для документа: дата истечения либо null (без TTL). */
	private function expiry( int $expire ): ?\MongoDB\BSON\UTCDateTime {
		if ( $expire <= 0 ) {
			return null;
		}
		return new \MongoDB\BSON\UTCDateTime( ( time() + $expire ) * 1000 );
	}

	/** Документ со значением: числа храним как BSON-числа, остальное — serialize()+Binary. */
	private function value_doc( $data, int $expire ): array {
		$doc = array();
		if ( is_int( $data ) || is_float( $data ) ) {
			$doc['t'] = 'n';
			$doc['n'] = $data;
		} else {
			$doc['t'] = 's';
			$doc['v'] = new \MongoDB\BSON\Binary(
				serialize( $data ),
				\MongoDB\BSON\Binary::TYPE_GENERIC
			);
		}
		$e = $this->expiry( $expire );
		if ( $e instanceof \MongoDB\BSON\UTCDateTime ) {
			$doc['e'] = $e;
		}
		return $doc;
	}

	/** Просрочен ли документ (TTL-индекс чистит фон — на чтении проверяем сами). */
	private function is_expired( array $doc ): bool {
		if ( ! isset( $doc['e'] ) || ! ( $doc['e'] instanceof \MongoDB\BSON\UTCDateTime ) ) {
			return false;
		}
		return $doc['e']->toDateTime()->getTimestamp() < time();
	}

	/** Распаковка документа. */
	private function doc_value( array $doc ) {
		return ( isset( $doc['t'] ) && 'n' === $doc['t'] )
			? $doc['n']
			: unserialize( $doc['v']->getData() );
	}

	/* ---------------------------------------------------------------------
	 * L1-кэш в памяти
	 * ------------------------------------------------------------------- */

	private function memory_key( string $key, string $group ): string {
		return $group . ':' . $key;
	}

	private function memory_set( string $key, $value, string $group, int $expire = 0 ): bool {
		$this->memory[ $this->memory_key( $key, $group ) ] = array(
			'found'   => true,
			'value'   => $value,
			'expires' => $expire > 0 ? microtime( true ) + $expire : 0,
		);
		return true;
	}

	private function memory_add( string $key, $value, string $group, int $expire = 0 ): bool {
		$mk = $this->memory_key( $key, $group );
		if ( isset( $this->memory[ $mk ] )
			&& ( 0 === $this->memory[ $mk ]['expires'] || $this->memory[ $mk ]['expires'] > microtime( true ) )
		) {
			return false; // уже есть.
		}
		unset( $this->memory[ $mk ] );
		return $this->memory_set( $key, $value, $group, $expire );
	}

	private function memory_replace( string $key, $value, string $group, int $expire = 0 ): bool {
		$mk = $this->memory_key( $key, $group );
		if ( ! isset( $this->memory[ $mk ] ) ) {
			return false;
		}
		if ( 0 !== $this->memory[ $mk ]['expires'] && $this->memory[ $mk ]['expires'] <= microtime( true ) ) {
			unset( $this->memory[ $mk ] );
			return false;
		}
		return $this->memory_set( $key, $value, $group, $expire );
	}

	private function memory_delete( string $key, string $group ): bool {
		unset( $this->memory[ $this->memory_key( $key, $group ) ] );
		return true;
	}

	private function memory_bump( string $key, int $offset, string $group ) {
		$mk = $this->memory_key( $key, $group );
		if ( ! isset( $this->memory[ $mk ] ) || ! is_numeric( $this->memory[ $mk ]['value'] ) ) {
			return false;
		}
		$this->memory[ $mk ]['value'] += $offset;
		return $this->memory[ $mk ]['value'];
	}

	/* ---------------------------------------------------------------------
	 * Основной API: get / set / add / replace / delete
	 * ------------------------------------------------------------------- */

	public function get( string $key, string $group = 'default', bool $force = false, &$found = null ) {
		$group = $group ? $group : 'default';
		$mk    = $this->memory_key( $key, $group );

		// L1 — память (force требует свежего чтения из MongoDB).
		if ( ! $force && array_key_exists( $mk, $this->memory ) ) {
			$slot = $this->memory[ $mk ];
			if ( 0 === $slot['expires'] || $slot['expires'] > microtime( true ) ) {
				$this->cache_hits++;
				$found = true;
				return $slot['value'];
			}
			unset( $this->memory[ $mk ] );
		}

		$non_persistent = in_array( $group, $this->non_persistent_groups, true );

		if ( ! $non_persistent && $this->connect() ) {
			try {
				$doc = $this->collection->findOne(
					array( '_id' => $this->full_key( $key, $group ) )
				);
				if ( $doc && ! $this->is_expired( $doc ) ) {
					$value     = $this->doc_value( $doc );
					$expires_at = isset( $doc['e'] )
						? (int) $doc['e']->toDateTime()->format( 'U' )
						: 0;
					$this->memory[ $mk ] = array(
						'found'   => true,
						'value'   => $value,
						'expires' => $expires_at,
					);
					$this->cache_hits++;
					$found = true;
					return $value;
				}
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}

		$this->cache_misses++;
		$found = false;
		return false;
	}

	public function get_multiple( $keys, string $group = 'default', bool $force = false ): array {
		$values = array();
		foreach ( (array) $keys as $key ) {
			$found          = null;
			$values[ $key ] = $this->get( (string) $key, $group, $force, $found );
		}
		return $values;
	}

	public function set( string $key, $data, string $group = 'default', int $expire = 0 ): bool {
		$group = $group ? $group : 'default';
		$this->memory_set( $key, $data, $group, $expire );

		if ( ! in_array( $group, $this->non_persistent_groups, true ) && $this->connect() ) {
			try {
				$doc  = array( '_id' => $this->full_key( $key, $group ) );
				$doc += $this->value_doc( $data, $expire );
				$this->collection->replaceOne(
					array( '_id' => $doc['_id'] ),
					$doc,
					array( 'upsert' => true )
				);
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return true; // для текущего запроса значение уже в памяти.
	}

	public function set_multiple( array $data, string $group = 'default', int $expire = 0 ): bool {
		foreach ( $data as $key => $value ) {
			$this->set( (string) $key, $value, $group, $expire );
		}
		return true;
	}

	public function add( string $key, $data, string $group = 'default', int $expire = 0 ): bool {
		$group = $group ? $group : 'default';
		if ( function_exists( 'wp_suspend_cache_addition' ) && wp_suspend_cache_addition() ) {
			return false;
		}
		if ( ! $this->memory_add( $key, $data, $group, $expire ) ) {
			return false;
		}
		if ( ! in_array( $group, $this->non_persistent_groups, true ) && $this->connect() ) {
			try {
				$doc  = array( '_id' => $this->full_key( $key, $group ) );
				$doc += $this->value_doc( $data, $expire );
				$this->collection->insertOne( $doc );
				return true;
			} catch ( \MongoDB\Driver\Exception\ServerException $e ) {
				// Дубликат ключа: insertOne бросает BulkWriteException с кодом
				// ошибки 11000 (отдельного класса DuplicateKeyException в
				// драйвере mongodb нет). Это значит, что ключ уже есть в
				// MongoDB — например, его записал параллельный запрос.
				if ( 11000 === $e->getCode() || str_contains( $e->getMessage(), 'E11000' ) ) {
					$this->memory_delete( $key, $group );
					return false;
				}
				$this->mark_failed( $e );
				return false;
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return true;
	}

	public function add_multiple( array $data, string $group = 'default', int $expire = 0 ): bool {
		foreach ( $data as $key => $value ) {
			$this->add( (string) $key, $value, $group, $expire );
		}
		return true;
	}

	public function replace( string $key, $data, string $group = 'default', int $expire = 0 ): bool {
		$group = $group ? $group : 'default';
		if ( in_array( $group, $this->non_persistent_groups, true ) ) {
			return $this->memory_replace( $key, $data, $group, $expire );
		}
		if ( $this->connect() ) {
			try {
				$doc  = array( '_id' => $this->full_key( $key, $group ) );
				$doc += $this->value_doc( $data, $expire );
				$res  = $this->collection->replaceOne( array( '_id' => $doc['_id'] ), $doc );
				if ( $res->getMatchedCount() > 0 ) {
					$this->memory_set( $key, $data, $group, $expire );
					return true;
				}
				return false;
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return $this->memory_replace( $key, $data, $group, $expire );
	}

	public function delete( string $key, string $group = 'default' ): bool {
		$group = $group ? $group : 'default';
		$this->memory_delete( $key, $group );
		if ( ! in_array( $group, $this->non_persistent_groups, true ) && $this->connect() ) {
			try {
				$this->collection->deleteOne(
					array( '_id' => $this->full_key( $key, $group ) )
				);
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return true;
	}

	public function delete_multiple( array $keys, string $group = 'default' ): bool {
		foreach ( (array) $keys as $key ) {
			$this->delete( (string) $key, $group );
		}
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Счётчики / очистка
	 * ------------------------------------------------------------------- */

	private function bump( string $key, int $offset, string $group ) {
		$group = $group ? $group : 'default';
		if ( in_array( $group, $this->non_persistent_groups, true ) ) {
			return $this->memory_bump( $key, $offset, $group );
		}
		if ( $this->connect() ) {
			try {
				$doc = $this->collection->findOneAndUpdate(
					array( '_id' => $this->full_key( $key, $group ), 't' => 'n' ),
					array( '$inc' => array( 'n' => $offset ) ),
					array(
						'returnDocument' => \MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER,
					)
				);
				if ( $doc ) {
					$new                 = $doc['n'];
					$this->memory[ $this->memory_key( $key, $group ) ] = array(
						'found'   => true,
						'value'   => $new,
						'expires' => 0,
					);
					return $new;
				}
				return false;
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return $this->memory_bump( $key, $offset, $group );
	}

	public function incr( string $key, int $offset = 1, string $group = 'default' ) {
		return $this->bump( $key, $offset, $group );
	}

	public function decr( string $key, int $offset = 1, string $group = 'default' ) {
		return $this->bump( $key, -$offset, $group );
	}

	public function flush(): bool {
		$this->flush_runtime();
		if ( $this->connect() ) {
			try {
				$this->collection->deleteMany( array() );
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return true;
	}

	public function flush_runtime(): bool {
		$this->memory = array();
		return true;
	}

	public function flush_group( string $group ): bool {
		$group = $group ? $group : 'default';
		foreach ( array_keys( $this->memory ) as $mk ) {
			if ( 0 === strpos( $mk, $group . ':' ) ) {
				unset( $this->memory[ $mk ] );
			}
		}
		if ( ! in_array( $group, $this->non_persistent_groups, true ) && $this->connect() ) {
			try {
				$this->collection->deleteMany(
					array( '_id' => new \MongoDB\BSON\Regex( '^' . preg_quote( $this->full_prefix( $group ), '/' ) ) )
				);
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
			}
		}
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Группы / мультисайт
	 * ------------------------------------------------------------------- */

	public function add_global_groups( $groups ): void {
		foreach ( (array) $groups as $group ) {
			if ( ! in_array( $group, $this->global_groups, true ) ) {
				$this->global_groups[] = $group;
			}
		}
	}

	public function add_non_persistent_groups( $groups ): void {
		foreach ( (array) $groups as $group ) {
			if ( ! in_array( $group, $this->non_persistent_groups, true ) ) {
				$this->non_persistent_groups[] = $group;
			}
		}
	}

	public function switch_to_blog( $blog_id ): bool {
		$this->blog_prefix = $this->multisite ? (int) $blog_id . ':' : '';
		return true;
	}

	public function reset(): bool {
		return $this->switch_to_blog( function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1 );
	}

	/* ---------------------------------------------------------------------
	 * Статус (используется MU-плагином и `wp mongodb status`)
	 * ------------------------------------------------------------------- */

	public function get_stats(): array {
		$stats = array(
			'driver_available' => $this->driver_available,
			'connected'        => false,
			'database'         => WP_MONGO_DB,
			'collection'       => WP_MONGO_COLLECTION,
			'hits'             => $this->cache_hits,
			'misses'           => $this->cache_misses,
			'documents'        => null,
		);
		if ( $this->connect() ) {
			try {
				$stats['connected'] = true;
				$stats['documents'] = $this->collection->countDocuments( array() );
			} catch ( \Throwable $e ) {
				$this->mark_failed( $e );
				$stats['connected'] = false;
			}
		}
		return $stats;
	}

	public function supports( string $feature ): bool {
		return in_array(
			$feature,
			array( 'add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple', 'flush_runtime', 'flush_group', 'incr', 'decr' ),
			true
		);
	}
}

// WordPress ожидает глобальный объект кэша и drop-in «внешнего» хранилища.
$GLOBALS['wp_object_cache']             = new WP_Object_Cache();
$GLOBALS['_wp_using_ext_object_cache']  = true;

/* ---------------------------------------------------------------------
 * Функции wp_cache_* — официальный API объектного кэша WordPress.
 * ------------------------------------------------------------------- */

function wp_cache_add( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->add( $key, $data, $group ? $group : 'default', $expire );
}

function wp_cache_add_multiple( array $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->add_multiple( $data, $group ? $group : 'default', $expire );
}

function wp_cache_set( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->set( $key, $data, $group ? $group : 'default', $expire );
}

function wp_cache_set_multiple( array $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->set_multiple( $data, $group ? $group : 'default', $expire );
}

function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	global $wp_object_cache;
	return $wp_object_cache->get( $key, $group ? $group : 'default', $force, $found );
}

function wp_cache_get_multiple( $keys, $group = '', $force = false ) {
	global $wp_object_cache;
	return $wp_object_cache->get_multiple( $keys, $group ? $group : 'default', $force );
}

function wp_cache_delete( $key, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->delete( $key, $group ? $group : 'default' );
}

function wp_cache_delete_multiple( array $keys, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->delete_multiple( $keys, $group ? $group : 'default' );
}

function wp_cache_replace( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->replace( $key, $data, $group ? $group : 'default', $expire );
}

function wp_cache_incr( $key, $offset = 1, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->incr( $key, (int) $offset, $group ? $group : 'default' );
}

function wp_cache_decr( $key, $offset = 1, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->decr( $key, (int) $offset, $group ? $group : 'default' );
}

function wp_cache_flush() {
	global $wp_object_cache;
	return $wp_object_cache->flush();
}

function wp_cache_flush_runtime() {
	global $wp_object_cache;
	return $wp_object_cache->flush_runtime();
}

function wp_cache_flush_group( $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->flush_group( $group ? $group : 'default' );
}

function wp_cache_add_global_groups( $groups ) {
	global $wp_object_cache;
	$wp_object_cache->add_global_groups( $groups );
}

function wp_cache_add_non_persistent_groups( $groups ) {
	global $wp_object_cache;
	$wp_object_cache->add_non_persistent_groups( $groups );
}

function wp_cache_switch_to_blog( $blog_id ) {
	global $wp_object_cache;
	return $wp_object_cache->switch_to_blog( $blog_id );
}

function wp_cache_reset() {
	global $wp_object_cache;
	return $wp_object_cache->reset();
}

function wp_cache_close() {
	return true;
}

function wp_cache_supports( $feature ) {
	global $wp_object_cache;
	return $wp_object_cache->supports( $feature );
}
