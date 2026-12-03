<?php
/**
 * Plugin Name: MongoDB Cache Status (MU)
 * Description: Виджет на консоли WordPress и команда WP-CLI `wp mongodb status` — показывают состояние объектного кэша на MongoDB.
 * Version:     1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_MONGO_EXPRESS_URL' ) ) {
	$_env_me = getenv( 'WP_MONGO_EXPRESS_URL' );
	define( 'WP_MONGO_EXPRESS_URL', $_env_me ? $_env_me : 'http://localhost:8081' );
}
unset( $_env_me );

/** HTML-блок со статусом (используется и виджетом, и WP-CLI). */
function wp_mongodb_status_data(): array {
	global $wp_object_cache;

	if ( ! $wp_object_cache instanceof WP_Object_Cache ) {
		return array( 'ok' => false, 'reason' => 'Drop-in object-cache.php не загружен.' );
	}
	$stats             = $wp_object_cache->get_stats();
	$stats['ok']       = true;
	$stats['failover'] = ! $stats['connected'];
	return $stats;
}

/** Виджет на главной консоли WordPress. */
function wp_mongodb_status_widget() {
	$s = wp_mongodb_status_data();

	if ( ! $s['ok'] ) {
		echo '<p>' . esc_html( $s['reason'] ) . '</p>';
		return;
	}

	if ( $s['failover'] ) {
		echo '<p><strong>🟠 ' . esc_html__( 'MongoDB недоступна — кэш работает в памяти (fallback).', 'default' ) . '</strong></p>';
	} else {
		echo '<p><strong>🟢 ' . esc_html__( 'WordPress работает с MongoDB', 'default' ) . '</strong></p>';
	}

	echo '<ul style="margin:6px 0 0 18px; line-height:1.7">';
	echo '<li>' . esc_html__( 'База данных', 'default' ) . ': <code>' . esc_html( $s['database'] ) . '</code></li>';
	echo '<li>' . esc_html__( 'Коллекция', 'default' ) . ': <code>' . esc_html( $s['collection'] ) . '</code></li>';
	if ( null !== $s['documents'] ) {
		echo '<li>' . esc_html__( 'Документов в кэше', 'default' ) . ': <strong>' . (int) $s['documents'] . '</strong></li>';
	}
	echo '<li>' . esc_html__( 'Попаданий / промахов', 'default' ) . ': ' . (int) $s['hits'] . ' / ' . (int) $s['misses'] . '</li>';
	echo '</ul>';

	if ( ! $s['failover'] ) {
		echo '<p style="margin-top:8px"><a href="' . esc_url( WP_MONGO_EXPRESS_URL ) . '" target="_blank" rel="noopener">' .
			esc_html__( 'Открыть mongo-express (веб-интерфейс MongoDB) →', 'default' ) . '</a></p>';
	}
}

add_action(
	'wp_dashboard_setup',
	function () {
		wp_add_dashboard_widget( 'wp_mongodb_status_widget', 'MongoDB Object Cache', 'wp_mongodb_status_widget' );
	}
);

/* ------------------------------- WP-CLI -------------------------------- */

if ( defined( 'WP_CLI' ) && WP_CLI ) {

	class WP_Mongo_CLI extends WP_CLI_Command {

		/**
		 * Статус MongoDB-кэша WordPress.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mongodb status
		 */
		public function status( $args, $assoc_args ) {
			$s = wp_mongodb_status_data();

			if ( ! $s['ok'] ) {
				WP_CLI::error( $s['reason'] );
			}

			WP_CLI::line( 'Драйвер PHP:      ' . ( $s['driver_available'] ? 'mongodb (PECL) + mongodb/mongodb' : 'НЕ НАЙДЕН' ) );
			WP_CLI::line( 'MongoDB:          ' . ( $s['connected'] ? 'подключена' : 'НЕ подключена — fallback: память' ) );
			WP_CLI::line( 'База данных:      ' . $s['database'] );
			WP_CLI::line( 'Коллекция:        ' . $s['collection'] );
			if ( null !== $s['documents'] ) {
				WP_CLI::line( 'Документов:       ' . $s['documents'] );
			}
			WP_CLI::line( 'Хиты / промахи:   ' . $s['hits'] . ' / ' . $s['misses'] );

			if ( $s['failover'] ) {
				WP_CLI::warning( 'MongoDB недоступна — кэш временно работает в памяти текущего запроса.' );
			} else {
				WP_CLI::success( 'WordPress активно работает с MongoDB.' );
			}
		}
	}

	WP_CLI::add_command( 'mongodb', 'WP_Mongo_CLI' );
}
