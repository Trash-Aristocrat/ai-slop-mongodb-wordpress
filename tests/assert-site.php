<?php
if (!defined('WP_CLI') || !WP_CLI) { exit; }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$passed = 0;
$failures = [];
$check = function ($condition, $message) use (&$passed, &$failures) {
    if ($condition) { $passed++; WP_CLI::log('PASS ' . $message); }
    else { $failures[] = $message; WP_CLI::warning('FAIL ' . $message); }
};
$check((int) get_option('portfolio_seed_version') === 1, 'Инициализация завершена');
$check((int) wp_count_posts('page')->publish === 4, '4 страницы, включая политику обработки заявок');
$check((int) wp_count_posts('post')->publish === 6, '6 публикаций');
$categories = get_terms(['taxonomy' => 'category', 'hide_empty' => false]);
$check(!is_wp_error($categories) && count($categories) === 2, '2 рубрики');
foreach (['projects', 'notes'] as $slug) {
    $term = get_term_by('slug', $slug, 'category');
    $check($term && (int) $term->count === 3, '3 записи в рубрике ' . $slug);
}
$check(wp_get_post_parent_id((int) get_option('portfolio_approach_page')) === (int) get_option('lab_portfolio_page'), 'Вложенная страница «Мой подход»');
$check(get_option('show_on_front') === 'page', 'Статическая главная');
$check(get_locale() === 'ru_RU', 'Русский интерфейс');
$check(get_option('timezone_string') === 'Asia/Yakutsk', 'Часовой пояс UTC+9');
$check(get_stylesheet() === 'studyfolio', 'Тема активна');
$check(is_plugin_active('contact-form-7/wp-contact-form-7.php'), 'Contact Form 7 активен');
$check(is_plugin_active('shortcodes-ultimate/shortcodes-ultimate.php'), 'Shortcodes Ultimate активен');
$page = get_post((int) get_option('lab_portfolio_page'));
$check(has_shortcode($page->post_content, 'su_note') && has_shortcode($page->post_content, 'su_spoiler'), 'Два элемента плагина шорткодов');
$check(shortcode_exists('portfolio_map'), 'Карта зарегистрирована');
$form = WPCF7_ContactForm::get_instance((int) get_option('portfolio_form_id'));
$check($form && str_contains($form->prop('form'), 'your-message'), 'Форма проекта содержит поле сообщения');
$sidebar = wp_get_sidebars_widgets();
$check(in_array('text-7', $sidebar['lab-sidebar'] ?? [], true), 'Контактная форма в боковой колонке');
$locations = get_nav_menu_locations();
$items = wp_get_nav_menu_items($locations['primary'] ?? 0) ?: [];
$check(count($items) === 4 && count(array_filter($items, fn($item) => (int) $item->menu_item_parent > 0)) === 1, 'Выпадающее главное меню');
$assets = get_option('lab_assets', []);
$check(count($assets) === 6, '6 локальных медиафайлов');
foreach ($assets as $key => $id) {
    $check(is_file(get_attached_file($id)) && get_post($id)->post_content !== '', 'Файл и описание: ' . $key);
    if (wp_attachment_is_image($id)) { $check(get_post_meta($id, '_wp_attachment_image_alt', true) !== '', 'Alt: ' . $key); }
}
$check(extension_loaded('mongodb'), 'PHP-драйвер MongoDB загружен');
try {
    Portfolio_Mongo::ping();
    $check(true, 'MongoDB доступна под пользователем приложения');
    $result = Portfolio_Mongo::manager()->executeCommand(Portfolio_Mongo::database(), new MongoDB\Driver\Command(['connectionStatus' => 1]))->toArray();
    $roles = $result[0]->authInfo->authenticatedUserRoles ?? [];
    $check(count($roles) === 1 && $roles[0]->role === 'readWrite' && $roles[0]->db === Portfolio_Mongo::database(), 'Приложение использует readWrite только своей MongoDB-базы');
    $indexes = Portfolio_Mongo::manager()->executeCommand(Portfolio_Mongo::database(), new MongoDB\Driver\Command(['listIndexes' => 'inquiries']))->toArray();
    $check(count(array_filter($indexes, fn($index) => isset($index->expireAfterSeconds) && (int) $index->expireAfterSeconds === 0)) === 1, 'TTL-индекс удаления просроченных заявок');
    $check(Portfolio_Mongo::count() >= 0, 'Коллекция inquiries доступна для чтения');
    $invalidRejected = false;
    try { Portfolio_Mongo::insert([]); } catch (InvalidArgumentException $error) { $invalidRejected = true; }
    $check($invalidRejected, 'Пустые заявки отвергаются до записи');
} catch (Throwable $error) {
    $check(false, 'MongoDB: ' . get_class($error));
}
if ($failures) { WP_CLI::error('Не пройдено проверок: ' . count($failures)); }
WP_CLI::success('Пройдено проверок: ' . $passed);
