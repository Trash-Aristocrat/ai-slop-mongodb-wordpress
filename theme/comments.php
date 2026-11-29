<?php if (post_password_required()) { return; } ?>
<section class="comments-area">
    <?php if (have_comments()) : ?><h2>Обсуждение</h2><ol class="comment-list"><?php wp_list_comments(['style' => 'ol', 'short_ping' => true]); ?></ol><?php the_comments_navigation(); endif; ?>
    <?php comment_form(['title_reply' => 'Добавить комментарий']); ?>
</section>
