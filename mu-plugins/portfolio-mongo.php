<?php
/**
 * Plugin Name: Portfolio — MongoDB Inquiries
 * Description: Contact Form 7 → MongoDB. Private administrator inbox, retention and deletion.
 * Version: 1.0.0
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) {
    exit;
}

final class Portfolio_Mongo {
    private static $manager;

    public static function database(): string {
        $name = getenv('MONGO_DB_NAME') ?: 'portfolio';
        if (!preg_match('/^[a-zA-Z0-9_-]{1,60}$/', $name)) {
            throw new RuntimeException('Invalid MongoDB database name.');
        }
        return $name;
    }

    public static function manager(): MongoDB\Driver\Manager {
        if (!extension_loaded('mongodb')) {
            throw new RuntimeException('PHP mongodb extension is missing. Rebuild the Docker image.');
        }
        if (!self::$manager) {
            $user = getenv('MONGO_USER');
            $password = getenv('MONGO_PASSWORD');
            if (!$user || !$password || $password === 'CHANGE_ME') {
                throw new RuntimeException('MongoDB application credentials are not configured.');
            }
            $host = getenv('MONGO_HOST') ?: 'mongo:27017';
            $uri = 'mongodb://' . rawurlencode($user) . ':' . rawurlencode($password) . '@' . $host;
            self::$manager = new MongoDB\Driver\Manager($uri, [
                'authSource' => self::database(),
                'serverSelectionTimeoutMS' => 3000,
                'connectTimeoutMS' => 3000,
                'socketTimeoutMS' => 5000,
                'retryWrites' => false,
            ]);
        }
        return self::$manager;
    }

    public static function ping(): void {
        $result = self::manager()->executeCommand(self::database(), new MongoDB\Driver\Command(['ping' => 1]))->toArray();
        if (empty($result[0]->ok)) {
            throw new RuntimeException('MongoDB ping failed.');
        }
    }

    public static function retention(): int {
        return max(1, min(365, (int) (getenv('INQUIRY_RETENTION_DAYS') ?: 30)));
    }

    private static function field($value, bool $multiline = false): string {
        if (is_array($value)) {
            $value = reset($value);
        }
        if (!is_scalar($value)) {
            return '';
        }
        return $multiline ? sanitize_textarea_field((string) $value) : sanitize_text_field((string) $value);
    }

    public static function insert(array $data): string {
        $name = self::field($data['your-name'] ?? '');
        $email = sanitize_email(self::field($data['your-email'] ?? ''));
        $topic = self::field($data['your-topic'] ?? '');
        $message = self::field($data['your-message'] ?? '', true);
        $consent = self::field($data['privacy-consent'] ?? '') === '1';
        $topics = ['Новый сайт', 'Доработка сайта', 'Поддержка и контент'];
        if ($name === '' || mb_strlen($name) > 120 || !is_email($email) || strlen($email) > 254 || !in_array($topic, $topics, true) || $message === '' || mb_strlen($message) > 3000 || !$consent) {
            throw new InvalidArgumentException('Invalid inquiry fields.');
        }
        $id = wp_generate_uuid4();
        $now = time();
        $bulk = new MongoDB\Driver\BulkWrite();
        $bulk->insert([
            'submission_id' => $id,
            'name' => $name,
            'email' => $email,
            'topic' => $topic,
            'message' => $message,
            'consent' => true,
            'created_at' => new MongoDB\BSON\UTCDateTime($now * 1000),
            'expires_at' => new MongoDB\BSON\UTCDateTime(($now + self::retention() * DAY_IN_SECONDS) * 1000),
        ]);
        $write = self::manager()->executeBulkWrite(self::database() . '.inquiries', $bulk, ['writeConcern' => new MongoDB\Driver\WriteConcern(1, 5000)]);
        if ($write->getInsertedCount() !== 1) {
            throw new RuntimeException('MongoDB did not acknowledge the inquiry.');
        }
        return $id;
    }

    public static function count(array $filter = []): int {
        $result = self::manager()->executeCommand(self::database(), new MongoDB\Driver\Command(['count' => 'inquiries', 'query' => (object) $filter]))->toArray();
        return (int) ($result[0]->n ?? 0);
    }

    public static function recent(int $page = 1): array {
        $page = max(1, min(500, $page));
        $query = new MongoDB\Driver\Query([], ['sort' => ['created_at' => -1], 'limit' => 20, 'skip' => ($page - 1) * 20]);
        return self::manager()->executeQuery(self::database() . '.inquiries', $query)->toArray();
    }

    public static function delete(string $id): void {
        if (!preg_match('/^[a-f0-9]{24}$/', $id)) {
            throw new InvalidArgumentException('Invalid inquiry ID.');
        }
        $bulk = new MongoDB\Driver\BulkWrite();
        $bulk->delete(['_id' => new MongoDB\BSON\ObjectId($id)], ['limit' => 1]);
        self::manager()->executeBulkWrite(self::database() . '.inquiries', $bulk, ['writeConcern' => new MongoDB\Driver\WriteConcern(1, 5000)]);
    }
}

function portfolio_is_inquiry_form($form): bool {
    return $form && (int) $form->id() === (int) get_option('portfolio_form_id');
}

add_action('wpcf7_before_send_mail', function ($form, &$abort, $submission) {
    if (!portfolio_is_inquiry_form($form)) {
        return;
    }
    try {
        Portfolio_Mongo::insert($submission->get_posted_data());
    } catch (Throwable $error) {
        $abort = true;
        $submission->set_response('Не удалось сохранить заявку. Попробуйте позже — сейчас сообщение не принято.');
        // Never log names, emails, message text, credentials or connection URIs.
        error_log('[portfolio-mongo] Inquiry not stored: ' . get_class($error));
    }
}, 10, 3);

// For this specific form, successful storage replaces email delivery.
// CF7's internal status is mail_sent, but the visible message says "saved".
add_filter('wpcf7_skip_mail', function ($skip, $form) {
    return portfolio_is_inquiry_form($form) ? true : $skip;
}, 10, 2);

add_action('admin_menu', function () {
    add_menu_page('Заявки MongoDB', 'Заявки MongoDB', 'manage_options', 'portfolio-inquiries', 'portfolio_inquiries_admin', 'dashicons-email-alt', 26);
});

function portfolio_inquiries_admin(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    echo '<div class="wrap"><h1>Заявки · MongoDB</h1><p>Данные контактной формы хранятся в MongoDB, а не в таблицах WordPress. Доступ есть только у администратора.</p>';
    echo '<p>Срок хранения новых заявок: ' . esc_html((string) Portfolio_Mongo::retention()) . ' дней. Автоматическая очистка TTL выполняется MongoDB с небольшой задержкой.</p>';
    try {
        $page = max(1, min(500, absint($_GET['paged'] ?? 1)));
        $total = Portfolio_Mongo::count();
        $items = Portfolio_Mongo::recent($page);
        echo '<p><strong>Всего заявок: ' . esc_html((string) $total) . '</strong></p>';
        echo '<table class="widefat striped"><thead><tr><th>Дата / срок хранения</th><th>Контакт</th><th>Тема и сообщение</th><th>Действие</th></tr></thead><tbody>';
        if (!$items) {
            echo '<tr><td colspan="4">Пока нет заявок. Отправьте сообщение через форму на сайте.</td></tr>';
        }
        foreach ($items as $item) {
            $id = (string) $item->_id;
            echo '<tr data-inquiry-id="' . esc_attr($id) . '"><td>' . esc_html(wp_date('d.m.Y H:i', $item->created_at->toDateTime()->getTimestamp())) . '<br><small>До ' . esc_html(wp_date('d.m.Y', $item->expires_at->toDateTime()->getTimestamp())) . '</small></td>';
            echo '<td><strong>' . esc_html($item->name) . '</strong><br><a href="' . esc_url('mailto:' . $item->email) . '">' . esc_html($item->email) . '</a></td>';
            echo '<td><strong>' . esc_html($item->topic) . '</strong><p style="white-space:pre-wrap;max-width:600px;overflow-wrap:anywhere">' . esc_html($item->message) . '</p><small>ID: ' . esc_html($item->submission_id) . '</small></td>';
            echo '<td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Удалить эту заявку безвозвратно?\')"><input type="hidden" name="action" value="portfolio_delete_inquiry"><input type="hidden" name="inquiry_id" value="' . esc_attr($id) . '">';
            wp_nonce_field('portfolio_delete_' . $id);
            echo '<button class="button" type="submit">Удалить</button></form></td></tr>';
        }
        echo '</tbody></table><div class="tablenav"><div class="tablenav-pages">';
        if ($page > 1) {
            echo '<a class="button" href="' . esc_url(add_query_arg(['page' => 'portfolio-inquiries', 'paged' => $page - 1], admin_url('admin.php'))) . '">← Назад</a> ';
        }
        if ($total > $page * 20 && $page < 500) {
            echo '<a class="button" href="' . esc_url(add_query_arg(['page' => 'portfolio-inquiries', 'paged' => $page + 1], admin_url('admin.php'))) . '">Далее →</a>';
        }
        echo '</div></div>';
    } catch (Throwable $error) {
        echo '<div class="notice notice-error"><p>MongoDB недоступна. Проверьте контейнер mongo и параметры приложения в .env.</p></div>';
    }
    echo '</div>';
}

add_action('admin_post_portfolio_delete_inquiry', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    $id = sanitize_text_field(wp_unslash($_POST['inquiry_id'] ?? ''));
    check_admin_referer('portfolio_delete_' . $id);
    try {
        Portfolio_Mongo::delete($id);
    } catch (Throwable $error) {
        wp_die('Не удалось удалить заявку. Проверьте MongoDB и повторите попытку.');
    }
    wp_safe_redirect(admin_url('admin.php?page=portfolio-inquiries'));
    exit;
});
