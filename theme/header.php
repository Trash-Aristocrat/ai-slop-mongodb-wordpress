<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#244b3e">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main">Перейти к содержимому</a>
<div id="top"></div>
<header class="site-header"><div class="container header-inner">
    <a class="brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php echo esc_attr(get_bloginfo('name') . ' — главная'); ?>"><span class="brand-mark"><?php echo studyfolio_icon('spark'); ?></span><span><?php bloginfo('name'); ?><span class="brand-dot">.</span></span></a>
    <button class="nav-toggle" type="button" aria-controls="primary-nav" aria-expanded="false" aria-label="Открыть меню"><span></span><span></span></button>
    <nav id="primary-nav" class="primary-nav" aria-label="Главное меню"><?php wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'menu_class' => 'main-menu', 'fallback_cb' => false, 'walker' => new Studyfolio_Menu_Walker()]); ?></nav>
    <a class="button button-outline header-contact" href="<?php echo esc_url(home_url('/#contact')); ?>">Обсудить проект <?php echo studyfolio_icon('diagonal'); ?></a>
</div></header>
