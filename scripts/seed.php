<?php
/** Seed only this project's new WordPress installation, never a third-party site. */
if (!defined('WP_CLI') || !WP_CLI) { exit; }
if ((int) get_option('portfolio_managed_install') !== 1) { WP_CLI::error('Нужна установка этого проекта.'); }
if ((int) get_option('portfolio_seed_version') === 1) { return; }
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

function site_result($result) {
    if (is_wp_error($result)) { WP_CLI::error($result->get_error_message()); }
    return $result;
}
function site_asset($key, $file, $title, $alt, $description) {
    $found = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_portfolio_asset', 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids']);
    if ($found) { return (int) $found[0]; }
    $source = '/opt/portfolio/assets/' . $file;
    $temp = wp_tempnam($file);
    if (!is_file($source) || !$temp || !copy($source, $temp)) { WP_CLI::error('Не найден медиафайл ' . $file); }
    $id = site_result(media_handle_sideload(['name' => $file, 'tmp_name' => $temp], 0, null, ['post_title' => $title, 'post_content' => $description, 'post_excerpt' => $description]));
    update_post_meta($id, '_portfolio_asset', $key);
    if ($alt !== '') { update_post_meta($id, '_wp_attachment_image_alt', $alt); }
    return (int) $id;
}
function site_image($id, $caption = '') {
    return '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large","linkDestination":"none"} --><figure class="wp-block-image size-large"><img src="' . esc_url(wp_make_link_relative(wp_get_attachment_url($id))) . '" alt="' . esc_attr(get_post_meta($id, '_wp_attachment_image_alt', true)) . '" class="wp-image-' . $id . '"/><figcaption class="wp-element-caption">' . esc_html($caption) . '</figcaption></figure><!-- /wp:image -->';
}
function site_heading($text, $level = 2) {
    return '<!-- wp:heading {"level":' . (int) $level . '} --><h' . (int) $level . ' class="wp-block-heading">' . esc_html($text) . '</h' . (int) $level . '><!-- /wp:heading -->';
}
function site_p($text) { return '<!-- wp:paragraph --><p>' . wp_kses_post($text) . '</p><!-- /wp:paragraph -->'; }
function site_table($rows) {
    $html = '<!-- wp:table --><figure class="wp-block-table"><table><thead><tr><th>Задача</th><th>Решение</th></tr></thead><tbody>';
    foreach ($rows as $row) { $html .= '<tr><td>' . esc_html($row[0]) . '</td><td>' . esc_html($row[1]) . '</td></tr>'; }
    return $html . '</tbody></table></figure><!-- /wp:table -->';
}
function site_video($assets) {
    return '<!-- wp:video {"id":' . $assets['video'] . '} --><figure class="wp-block-video"><video controls preload="none" poster="' . esc_url(wp_make_link_relative(wp_get_attachment_url($assets['workflow']))) . '" src="' . esc_url(wp_make_link_relative(wp_get_attachment_url($assets['video']))) . '"></video><figcaption class="wp-element-caption">Как WordPress отдаёт контент: браузер → CMS → SQL-база → ответ. Заявки контактной формы отдельно хранятся в MongoDB. Анимация без звука, 8 секунд.</figcaption></figure><!-- /wp:video -->';
}
function site_entry($key, $fields) {
    $found = get_posts(['post_type' => $fields['post_type'], 'post_status' => 'any', 'meta_key' => '_portfolio_seed', 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids']);
    if ($found) { return (int) $found[0]; }
    $author = get_user_by('login', getenv('WP_ADMIN_USER'));
    $fields += ['post_status' => 'publish', 'post_author' => $author ? $author->ID : 1, 'comment_status' => 'closed', 'ping_status' => 'closed'];
    $fields['meta_input']['_portfolio_seed'] = $key;
    return (int) site_result(wp_insert_post(wp_slash($fields), true));
}
function site_category($name, $slug, $description) {
    $term = get_term_by('slug', $slug, 'category');
    if ($term) { return $term->term_id; }
    return (int) site_result(wp_insert_term($name, 'category', ['slug' => $slug, 'description' => $description]))['term_id'];
}
foreach ([
    'blogdescription' => 'Продумываю. Создаю. Делюсь опытом.',
    'timezone_string' => 'Asia/Yakutsk', 'gmt_offset' => 9, 'date_format' => 'd.m.Y', 'time_format' => 'H:i',
    'start_of_week' => 1, 'blog_public' => getenv('WP_BLOG_PUBLIC') === '1' ? 1 : 0,
    'users_can_register' => 0, 'default_comment_status' => 'closed', 'default_ping_status' => 'closed',
    'comment_moderation' => 1, 'posts_per_page' => 6, 'permalink_structure' => '/%postname%/',
] as $key => $value) { update_option($key, $value); }
$assets = [
    'workspace' => site_asset('workspace', 'workspace.jpg', 'Рабочее пространство', 'Ноутбук с макетом сайта, блокнот и чашка на светлом столе', 'Иллюстративное рабочее пространство. Изображение сгенерировано для демонстрационного портфолио.'),
    'design' => site_asset('design', 'design-card.png', 'Дизайн страницы', 'Макет веб-страницы на зелёном фоне', 'Оригинальная схема страницы с меню, заголовком и карточками.'),
    'containers' => site_asset('containers', 'container-card.png', 'Сервисы приложения', 'Схема изолированных сервисов', 'Иллюстрация разделения ответственности между компонентами приложения; не полная схема текущего Compose.'),
    'notes' => site_asset('notes', 'notes-card.png', 'Навигация и содержание', 'Вложенное меню и фрагмент разметки на тёплом фоне', 'Оригинальная иллюстрация структуры сайта.'),
    'workflow' => site_asset('workflow', 'workflow.png', 'Путь запроса к CMS', 'Браузер, WordPress и MariaDB связаны в цепочку', 'Схема выдачи контента CMS. Контактная форма использует дополнительное хранилище MongoDB.'),
    'video' => site_asset('video', 'workflow.mp4', 'Как работает CMS', '', 'Восьмисекундная авторская анимация без звука: браузер, WordPress, база, ответ.'),
];
update_option('lab_assets', $assets);
foreach (['hello-world', 'sample-page', 'privacy-policy'] as $slug) {
    foreach (['page', 'post'] as $type) {
        $sample = get_page_by_path($slug, OBJECT, $type);
        if ($sample && !get_post_meta($sample->ID, '_portfolio_seed', true)) { wp_delete_post($sample->ID, true); }
    }
}
$projects = site_category('Проекты', 'projects', 'Демонстрационные концепции сайтов и цифровых продуктов. Не вымышленные клиентские кейсы.');
$notes = site_category('Заметки', 'notes', 'О структуре, дизайне, инструментах и бережной работе с контентом.');
$old_default = (int) get_option('default_category');
update_option('default_category', $projects);
$default_term = get_term($old_default, 'category');
if ($default_term && !is_wp_error($default_term) && $default_term->slug === 'uncategorized' && (int) $default_term->count === 0) { wp_delete_term($old_default, 'category'); }
update_option('lab_web_category', $projects);
update_option('lab_notes_category', $notes);

$home = site_entry('home', ['post_type' => 'page', 'post_title' => 'Главная', 'post_name' => 'home', 'post_content' =>
    site_heading('В основе хорошего сайта — ясная идея') . site_p('Сначала задача и аудитория, затем структура и дизайн. Такой порядок помогает сделать сайт, в котором легко разобраться и который удобно развивать.')
    . site_image($assets['workspace'], 'Рабочее пространство для новых идей.') . site_heading('Что важно в работе', 3)
    . site_table([['Понятная структура', 'Посетителю легко найти нужный раздел'], ['Управляемый контент', 'Тексты и изображения редактируются в WordPress'], ['Надёжная обратная связь', 'Заявки сохраняются в MongoDB и доступны администратору']])
    . site_heading('Немного о технологии', 3) . site_video($assets)]);
$portfolio = site_entry('portfolio', ['post_type' => 'page', 'post_title' => 'Портфолио', 'post_name' => 'portfolio', 'post_excerpt' => 'Идеи, прототипы и решения, с которых начинается хороший сайт.', 'post_content' =>
    site_image($assets['design'], 'Понятная композиция, спокойный ритм, внимание к деталям.') . site_heading('Дизайн с понятной задачей')
    . site_p('Здесь собраны демонстрационные концепции: сайт для личного бренда, компактная цифровая мастерская и журнал с продуманной навигацией. Это примеры возможностей шаблона, а не заявления о реальных клиентах или результатах продаж.')
    . site_heading('От структуры к работающей странице', 3)
    . site_table([['Личный сайт', 'Собрать проекты, опыт и контакты в одном месте'], ['Сайт услуги', 'Понятно рассказать о предложении и принять заявку'], ['Авторский журнал', 'Организовать заметки и сделать чтение удобным']])
    . '<!-- wp:shortcode -->[su_note note_color="#eef1e8" text_color="#36523c" radius="8"]Хороший сайт не обязан быть сложным. Важнее, чтобы каждая деталь помогала решить задачу посетителя.[/su_note]<!-- /wp:shortcode -->'
    . '<!-- wp:shortcode -->[su_spoiler title="С чего начать новый проект?" open="no" icon="plus"]Опишите аудиторию, основную цель сайта и материалы, которые уже есть. Не нужно составлять идеальное техническое задание — начнём с понятного разговора.[/su_spoiler]<!-- /wp:shortcode -->'
    . site_heading('Как устроена техническая часть', 3) . site_video($assets)
    . site_p('<a href="' . esc_url(wp_make_link_relative(home_url('/portfolio/approach/'))) . '">Посмотреть мой подход →</a>')]);
$approach = site_entry('approach', ['post_type' => 'page', 'post_title' => 'Мой подход', 'post_name' => 'approach', 'post_parent' => $portfolio, 'post_excerpt' => 'Спокойный процесс: от первого вопроса до работающего решения.', 'post_content' =>
    site_image($assets['notes'], 'Сначала логика — затем оформление.') . site_heading('Сначала понять, затем создавать')
    . site_p('Проект начинается с вопросов: кто придёт на сайт, зачем и какой следующий шаг будет полезен. После этого появляются структура, прототип и визуальное решение.')
    . site_heading('Пять шагов к результату', 3)
    . site_table([['01 · Обсуждение', 'Задача, аудитория, ограничения'], ['02 · Структура', 'Страницы, навигация, приоритеты'], ['03 · Прототип', 'Проверка идеи на простом макете'], ['04 · Реализация', 'Адаптивный интерфейс и система управления'], ['05 · Проверка', 'Формы, ссылки, мобильная версия, передача проекта']])
    . site_heading('Понятная технология вместо магии', 3) . site_video($assets)
    . site_p('Исходники можно хранить в Git, сайт разворачивается через Docker Compose, а контент редактируется в WordPress. Это упрощает дальнейшее развитие и перенос на другой сервер.')]);
$retention = Portfolio_Mongo::retention();
$privacy = site_entry('privacy', ['post_type' => 'page', 'post_title' => 'Обработка заявок', 'post_name' => 'privacy', 'post_content' =>
    site_heading('Шаблон информации об обработке данных')
    . site_p('<strong>Перед публичным сбором реальных данных владелец сайта должен указать свои реквизиты, контакт для обращений, применимые основания обработки и привести этот текст в соответствие своей работе. Пока это не сделано, используйте форму только с вымышленными тестовыми данными.</strong>')
    . site_heading('Что сохраняет форма', 3) . site_p('Имя, email, выбранное направление, текст сообщения, отметку согласия, время создания, срок хранения и случайный идентификатор заявки. Сведения сохраняются в MongoDB этого сервера, не публикуются на сайте и доступны администратору. Пароль и файлы не запрашиваются; IP и User-Agent этим модулем в MongoDB не записываются.')
    . site_heading('Для чего и на какой срок', 3) . site_p('Назначение — обработать обращение и подготовить ответ. Срок хранения новых заявок: ' . $retention . ' дней. По истечении срока MongoDB удаляет их автоматически с небольшой задержкой; администратор может удалить заявку раньше. Старые резервные копии нужно очищать отдельно.')
    . site_heading('Почта и внешние сервисы', 3) . site_p('Эта форма сохраняет обращение, но автоматически не отправляет email и не создаёт пользователя WordPress. Яндекс.Карты подключаются только после нажатия соответствующей кнопки; при этом браузер обращается к стороннему сервису. Веб-сервер и провайдер хостинга могут вести собственные технические журналы.')]);
update_option('wp_page_for_privacy_policy', $privacy);
update_option('portfolio_privacy_page', $privacy);
foreach ([$home => 'workspace', $portfolio => 'design', $approach => 'notes'] as $id => $asset) { set_post_thumbnail($id, $assets[$asset]); }
update_option('show_on_front', 'page');
update_option('page_on_front', $home);
update_option('lab_portfolio_page', $portfolio);
update_option('portfolio_approach_page', $approach);

$posts = [
    ['personal-brand', 'Личный сайт, который знакомит', $projects, 'design', ['WordPress', 'Дизайн'], 'Концепция портфолио: работы, понятный рассказ о подходе и один удобный способ связаться.', 'Хорошее знакомство начинается с простого', 'Главная страница отвечает на три вопроса: чем занимается автор, что можно посмотреть и как начать разговор. Демонстрационная концепция помогает организовать эти ответы без лишнего визуального шума.', [['Знакомство', 'Короткий заголовок и ясное описание'], ['Доверие', 'Работы с контекстом, а не случайная галерея'], ['Следующий шаг', 'Контактная форма без лишних полей']]],
    ['digital-workshop', 'Цифровая мастерская', $projects, 'containers', ['Docker', 'MongoDB'], 'Концепция небольшого сайта услуг с настоящей формой и аккуратным хранением обращений.', 'Красивой картинки недостаточно', 'За интерфейсом есть рабочий процесс: форма проверяет поля, сохраняет обращение в MongoDB и подтверждает успех только после записи. Администратор читает заявки в закрытом разделе WordPress.', [['Содержимое', 'WordPress и его обязательная SQL-база'], ['Обращения', 'Отдельная коллекция MongoDB'], ['Доступ', 'Личный раздел администратора вместо публичного API']]],
    ['readable-journal', 'Журнал, в котором хочется остаться', $projects, 'notes', ['Контент', 'Навигация'], 'Концепция авторского блога: понятные рубрики, спокойная типографика и удобное чтение.', 'Навигация — часть содержания', 'Журнал выигрывает от простой структуры. Рубрики помогают ориентироваться в теме, а метки связывают близкие материалы. Многоуровневое меню раскрывается мышью, с клавиатуры и на телефоне.', [['Рубрики', 'Несколько осмысленных направлений'], ['Текст', 'Подзаголовки, примеры и короткие абзацы'], ['Телефон', 'Читаемые размеры и доступное меню']]],
    ['content-first', 'Сначала содержание, потом дизайн', $notes, 'workspace', ['Контент', 'Доступность'], 'Почему заголовки, alt-тексты и хорошая структура важнее декоративных эффектов.', 'Смысл задаёт форму', 'До выбора цветов полезно собрать содержание. Заголовки описывают структуру, а не только размер шрифта. Альтернативный текст передаёт смысл иллюстрации тем, кто не видит картинку.', [['Изображение', 'Описание и осмысленный alt'], ['Таблица', 'Заголовки столбцов и прокрутка на телефоне'], ['Видео', 'Управление воспроизведением и текстовое пояснение']]],
    ['two-databases', 'Один сайт — разные задачи для данных', $notes, 'containers', ['WordPress', 'MongoDB'], 'Почему WordPress остаётся на SQL, а обращения удобно хранить отдельными документами.', 'Инструмент выбирается под задачу', 'WordPress не становится MongoDB-приложением от замены названия образа в Compose. Его ядро и плагины работают с MySQL/MariaDB. В этом проекте MongoDB решает отдельную задачу — хранение структурированных заявок.', [['MariaDB', 'Страницы, публикации, пользователи и настройки CMS'], ['MongoDB', 'Документы контактной формы и срок их хранения'], ['Docker', 'Изолированные сервисы без внешних портов баз данных']]],
    ['clean-deployment', 'Чистый репозиторий — спокойный запуск', $notes, 'notes', ['Git', 'Debian'], 'Исходники в публичном GitHub, пароли на сервере, повторяемое окружение в контейнерах.', 'Публиковать код, а не секреты', 'В публичный репозиторий попадают Dockerfile, Compose, исходники и пример настроек. Настоящие пароли создаются уже на Debian. После клонирования важно указать адрес сервера, а не оставить localhost.', [['GitHub', 'Код, документация и пример .env'], ['Debian', 'Локальный .env с уникальными паролями'], ['Порт сайта', '8090 по умолчанию; 8080 не используется']]],
];
foreach ($posts as $index => [$slug, $title, $category, $image, $tags, $excerpt, $heading, $text, $rows]) {
    $content = site_image($assets[$image], $title) . site_heading($heading) . site_p($text) . site_heading('На что обратить внимание', 3) . site_table($rows) . site_heading('Как CMS отдаёт страницу', 3) . site_video($assets);
    $date = (new DateTimeImmutable('now', wp_timezone()))->modify('-' . (5 - $index) . ' days');
    $id = site_entry($slug, ['post_type' => 'post', 'post_name' => $slug, 'post_title' => $title, 'post_excerpt' => $excerpt, 'post_content' => $content, 'post_category' => [$category], 'post_date' => $date->format('Y-m-d H:i:s')]);
    set_post_thumbnail($id, $assets[$image]);
    site_result(wp_set_post_terms($id, $tags, 'post_tag'));
}

$form_id = (int) get_option('portfolio_form_id');
$form = $form_id ? WPCF7_ContactForm::get_instance($form_id) : null;
if (!$form) {
    $form = WPCF7_ContactForm::get_template(['locale' => 'ru_RU']);
    $form->set_title('Обсудить проект — MongoDB');
    $properties = $form->get_properties();
    $privacy_url = esc_url(wp_make_link_relative(get_permalink($privacy)));
    $properties['form'] = '<label>Как к вам обращаться? [text* your-name maxlength:120 autocomplete:name placeholder "Ваше имя"]</label>' . "\n"
        . '<label>Электронная почта [email* your-email maxlength:254 autocomplete:email placeholder "name@example.com"]</label>' . "\n"
        . '<label>С чем помочь? [select* your-topic first_as_label "Выберите направление" "Новый сайт" "Доработка сайта" "Поддержка и контент"]</label>' . "\n"
        . '<label>Несколько слов о задаче [textarea* your-message 40x4 maxlength:3000 placeholder "Что вы хотите создать или улучшить?"]</label>' . "\n"
        . '[acceptance privacy-consent]Принимаю <a href="' . $privacy_url . '">условия обработки заявки</a>.[/acceptance]' . "\n"
        . '[submit "Обсудить проект ↗"]';
    $properties['mail'] = ['subject' => 'Заявка от [your-name]', 'sender' => 'Portfolio <wordpress@example.test>', 'recipient' => get_option('admin_email'), 'body' => '[your-message]', 'additional_headers' => 'Reply-To: [your-email]', 'attachments' => '', 'use_html' => false, 'exclude_blank' => false];
    $properties['mail_2']['active'] = false;
    $properties['messages']['mail_sent_ok'] = 'Спасибо! Заявка сохранена. Её можно просмотреть в разделе администратора «Заявки MongoDB».';
    $properties['messages']['mail_sent_ng'] = 'Не удалось сохранить заявку. Пожалуйста, попробуйте позже.';
    $properties['messages']['validation_error'] = 'Пожалуйста, проверьте поля формы.';
    $properties['messages']['invalid_required'] = 'Заполните это поле.';
    $properties['messages']['invalid_email'] = 'Укажите корректный email.';
    $properties['messages']['accept_terms'] = 'Необходимо согласие на обработку заявки.';
    $form->set_properties($properties);
    $form_id = $form->save();
    if (!$form_id) { WP_CLI::error('Не удалось создать контактную форму.'); }
    update_option('portfolio_form_id', $form_id);
}
$text_widgets = get_option('widget_text', []);
$text_widgets[7] = ['title' => 'Начнём с разговора?', 'text' => '<p>Расскажите немного о вашей идее. Хороший проект начинается с понятной задачи.</p>' . $form->shortcode() . '<p class="sidebar-note">Демонстрационная форма: до настройки владельцем используйте тестовые данные. Заявка сохраняется на сервере, email автоматически не отправляется.</p>', 'filter' => true, 'visual' => true];
$text_widgets['_multiwidget'] = 1;
update_option('widget_text', $text_widgets);
update_option('widget_categories', [2 => ['title' => 'Разделы журнала', 'count' => 1, 'hierarchical' => 0, 'dropdown' => 0], '_multiwidget' => 1]);
update_option('sidebars_widgets', ['wp_inactive_widgets' => [], 'lab-sidebar' => ['text-7', 'categories-2'], 'array_version' => 3]);

$existing_menu = wp_get_nav_menu_object('Главное меню');
$menu = $existing_menu ? $existing_menu->term_id : site_result(wp_create_nav_menu('Главное меню'));
function site_menu($menu, $key, $fields) {
    foreach (wp_get_nav_menu_items($menu) ?: [] as $item) {
        if (get_post_meta($item->ID, '_portfolio_menu_key', true) === $key) { return $item->ID; }
    }
    $id = site_result(wp_update_nav_menu_item($menu, 0, $fields + ['menu-item-status' => 'publish']));
    update_post_meta($id, '_portfolio_menu_key', $key);
    return $id;
}
site_menu($menu, 'home', ['menu-item-title' => 'Главная', 'menu-item-object-id' => $home, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-position' => 1]);
$parent = site_menu($menu, 'portfolio', ['menu-item-title' => 'Портфолио', 'menu-item-object-id' => $portfolio, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-position' => 2]);
site_menu($menu, 'approach', ['menu-item-title' => 'Мой подход', 'menu-item-object-id' => $approach, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-parent-id' => $parent, 'menu-item-position' => 3]);
site_menu($menu, 'journal', ['menu-item-title' => 'Журнал', 'menu-item-url' => home_url('/#journal'), 'menu-item-type' => 'custom', 'menu-item-position' => 4]);
set_theme_mod('nav_menu_locations', ['primary' => $menu]);
WP_CLI::success('Созданы портфолио, подход, журнал, политика обработки заявок, форма MongoDB и меню.');
