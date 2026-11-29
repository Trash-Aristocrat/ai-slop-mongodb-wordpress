<?php get_header(); ?>
<main id="main" class="container inner-main archive-main">
    <nav class="breadcrumbs" aria-label="Хлебные крошки"><a href="<?php echo esc_url(home_url('/')); ?>">Главная</a><span>/</span><span>Журнал</span></nav>
    <header class="page-heading"><p class="eyebrow">ПРОЕКТЫ И ЗАМЕТКИ</p><h1><?php if (is_category()) { single_cat_title(); } elseif (is_tag()) { single_tag_title(); } elseif (is_search()) { echo 'Результаты поиска'; } else { echo 'Проекты и заметки'; } ?><span class="green-dot">.</span></h1><?php if (get_the_archive_description()) : ?><div><?php the_archive_description(); ?></div><?php endif; ?></header>
    <div class="project-grid archive-grid">
        <?php if (have_posts()) : while (have_posts()) : the_post(); ?>
            <article class="project-card"><a class="project-image" href="<?php the_permalink(); ?>"><?php the_post_thumbnail('studyfolio-card'); ?><span class="image-link-icon"><?php echo studyfolio_icon('diagonal'); ?></span></a><div class="card-meta"><span><?php echo esc_html(studyfolio_category_label()); ?></span><time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date()); ?></time></div><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><p><?php echo esc_html(get_the_excerpt()); ?></p><a class="read-more" href="<?php the_permalink(); ?>">Читать дальше <?php echo studyfolio_icon('arrow'); ?></a></article>
        <?php endwhile; else : ?><p>Здесь пока нет записей. Новые материалы скоро появятся.</p><?php endif; ?>
    </div>
    <?php the_posts_pagination(['prev_text' => '← Назад', 'next_text' => 'Далее →']); ?>
</main>
<?php get_footer(); ?>
