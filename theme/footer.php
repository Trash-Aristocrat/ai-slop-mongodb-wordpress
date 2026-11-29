<footer class="site-footer">
    <div class="container footer-top"><a class="brand footer-brand" href="<?php echo esc_url(home_url('/')); ?>"><span class="brand-mark"><?php echo studyfolio_icon('spark'); ?></span><span>Создадим что-то хорошее.</span></a><p>Понятные идеи. Внимание к деталям. Работающие сайты.</p><a class="back-top" href="#top" aria-label="Вернуться наверх"><?php echo studyfolio_icon('arrow'); ?></a></div>
    <div class="container footer-bottom"><span>© <?php echo esc_html(wp_date('Y')); ?> <?php bloginfo('name'); ?></span><span>WordPress + MongoDB · Сделано с вниманием</span><a href="<?php echo esc_url(get_permalink((int) get_option('portfolio_privacy_page'))); ?>">Обработка заявок <?php echo studyfolio_icon('diagonal'); ?></a></div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
