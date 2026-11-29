<?php get_header(); ?>
<main id="main" class="container inner-main">
    <?php while (have_posts()) : the_post(); ?>
        <nav class="breadcrumbs" aria-label="Хлебные крошки"><a href="<?php echo esc_url(home_url('/')); ?>">Главная</a><span>/</span><?php if (wp_get_post_parent_id(get_the_ID())) : ?><a href="<?php echo esc_url(get_permalink(wp_get_post_parent_id(get_the_ID()))); ?>"><?php echo esc_html(get_the_title(wp_get_post_parent_id(get_the_ID()))); ?></a><span>/</span><?php endif; ?><span><?php the_title(); ?></span></nav>
        <header class="page-heading"><p class="eyebrow">ЗНАКОМСТВО С ПРОЕКТОМ</p><h1><?php the_title(); ?><span class="green-dot">.</span></h1><?php if (has_excerpt()) : ?><p><?php echo esc_html(get_the_excerpt()); ?></p><?php endif; ?></header>
        <div class="content-layout"><article <?php post_class('content-prose'); ?>><?php the_content(); ?></article><?php get_sidebar(); ?></div>
    <?php endwhile; ?>
</main>
<?php get_footer(); ?>
