<?php
/**
 * Plugin Name: Portfolio Site Utilities
 * Description: Map with explicit loading and local CLI download configuration.
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
}
if (defined('WP_CLI') && WP_CLI) {
    add_filter('http_request_args', function ($args, $url) {
        if (preg_match('/(^|\.)wordpress\.org$/', (string) wp_parse_url($url, PHP_URL_HOST))) {
            $args['user-agent'] = 'Portfolio-Setup/1.0 (WP-CLI)';
        }
        return $args;
    }, 20, 2);
}
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_script('portfolio-map', plugin_dir_url(__FILE__) . 'portfolio/map.js', [], '1.0.0', true);
});
add_shortcode('portfolio_map', function () {
    $lon = max(-180, min(180, (float) get_option('portfolio_map_longitude', '129.732565')));
    $lat = max(-90, min(90, (float) get_option('portfolio_map_latitude', '62.027222')));
    $coordinates = $lon . ',' . $lat;
    $source = add_query_arg(['ll' => $coordinates, 'z' => 15, 'pt' => $coordinates . ',pm2gnm', 'lang' => 'ru_RU'], 'https://yandex.ru/map-widget/v1/');
    $external = add_query_arg(['ll' => $coordinates, 'z' => 15, 'pt' => $coordinates], 'https://yandex.ru/maps/');
    return '<div class="lab-map"><div class="map-shell" data-map-src="' . esc_url($source) . '"><div class="map-placeholder"><span class="map-pin" aria-hidden="true"><span>●</span></span><strong>Место для новых идей</strong><small>Яндекс.Карты загрузятся только после нажатия.</small><button type="button" class="map-load">Показать интерактивную карту ↗</button></div></div><a class="map-fallback" href="' . esc_url($external) . '" target="_blank" rel="noopener noreferrer">Открыть отдельно в Яндекс.Картах</a></div>';
});
