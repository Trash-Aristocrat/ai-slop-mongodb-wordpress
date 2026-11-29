<?php
/** Theme setup and small presentation helpers. */
if (!defined('ABSPATH')) {
    exit;
}

add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('responsive-embeds');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('editor-styles');
    add_editor_style('style.css');
    register_nav_menus(['primary' => 'Главное меню']);
    add_image_size('studyfolio-card', 840, 540, true);
});

add_action('wp_enqueue_scripts', function () {
    $version = wp_get_theme()->get('Version');
    wp_enqueue_style('studyfolio-fonts', get_template_directory_uri() . '/assets/fonts/fonts.css', [], $version);
    wp_enqueue_style('studyfolio', get_stylesheet_uri(), ['studyfolio-fonts'], $version);
    wp_enqueue_script('studyfolio', get_template_directory_uri() . '/assets/site.js', [], $version, true);
});

add_action('widgets_init', function () {
    register_sidebar([
        'name' => 'Боковая колонка',
        'id' => 'lab-sidebar',
        'description' => 'Форма Contact Form 7 и навигация по рубрикам.',
        'before_widget' => '<section id="%1$s" class="sidebar-widget %2$s">',
        'after_widget' => '</section>',
        'before_title' => '<h3 class="widget-title">',
        'after_title' => '</h3>',
    ]);
});
add_filter('widget_text_content', 'do_shortcode', 11);
add_filter('excerpt_length', function () { return 18; });
add_filter('excerpt_more', function () { return '…'; });

function studyfolio_icon($name = 'arrow', $class = '') {
    $paths = [
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'diagonal' => '<path d="M6 18 18 6M6 6h12v12"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'spark' => '<path d="M12 2v20M2 12h20M5 5l14 14M5 19 19 5"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'code' => '<path d="m8 7-5 5 5 5m8-10 5 5-5 5M14 4l-4 16"/>',
    ];
    return '<svg class="icon ' . esc_attr($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['arrow']) . '</svg>';
}

class Studyfolio_Menu_Walker extends Walker_Nav_Menu {
    public function start_el(&$output, $data_object, $depth = 0, $args = null, $current_object_id = 0) {
        parent::start_el($output, $data_object, $depth, $args, $current_object_id);
        if (in_array('menu-item-has-children', (array) $data_object->classes, true)) {
            $output .= '<button class="submenu-toggle" type="button" aria-expanded="false" aria-label="' . esc_attr('Подменю «' . $data_object->title . '»') . '">' . studyfolio_icon('chevron') . '</button>';
        }
    }
}

// A same-page anchor is not a second active page in the main navigation.
add_filter('nav_menu_css_class', function ($classes, $item) {
    if ($item->type === 'custom' && str_contains($item->url, '#')) {
        $classes = array_diff($classes, ['current-menu-item', 'current_page_item']);
    }
    return $classes;
}, 10, 2);
add_filter('nav_menu_link_attributes', function ($attributes, $item) {
    if ($item->type === 'custom' && str_contains($item->url, '#')) {
        unset($attributes['aria-current']);
    }
    return $attributes;
}, 10, 2);

function studyfolio_attachment($key) {
    $assets = get_option('lab_assets', []);
    return isset($assets[$key]) ? (int) $assets[$key] : 0;
}

function studyfolio_category_label() {
    $categories = get_the_category();
    return $categories ? $categories[0]->name : 'Заметки';
}
