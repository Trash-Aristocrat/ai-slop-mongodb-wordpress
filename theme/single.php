<?php get_header(); ?>
<main id="main" class="container inner-main">
    <?php while (have_posts()) : the_post(); ?>
        <nav class="breadcrumbs" aria-label="Хлебные крошки"><a href="<?php echo esc_url(home_url('/')); ?>">Главная</a><span>/</span><a href="<?php echo esc_url(get_category_link(get_the_category()[0]->term_id)); ?>"><?php echo esc_html(studyfolio_category_label()); ?></a><span>/</span><span>Запись</span></nav>
        <header class="page-heading"><p class="eyebrow"><?php echo esc_html(studyfolio_category_label()); ?></p><h1><?php the_title(); ?></h1><p class="post-date"><time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date()); ?></time><span>·</span><span>4 минуты на чтение</span></p></header>
        <div class="content-layout"><article <?php post_class('content-prose'); ?>><?php the_content(); ?><div class="post-tags"><?php the_tags('Темы: ', ' · '); ?></div><?php the_post_navigation(['prev_text' => '← %title', 'next_text' => '%title →']); ?><?php if (comments_open() || get_comments_number()) { comments_template(); } ?></article><?php get_sidebar(); ?></div>
    <?php endwhile; ?>
</main>
<?php get_footer(); ?>
