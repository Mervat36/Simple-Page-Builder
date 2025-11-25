<?php
/*
Plugin Name: Simple Page Builder
Description: REST API-based page builder for WebOps take-home assessment (API keys, rate limits, webhooks, JWT).
Version: 1.0.0
Author: Mervat Habib
*/
// Simple Page Builder

if (!defined('ABSPATH')) {
    exit;
}

define('SPB_PLUGIN_VERSION', '1.0.0');
define('SPB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SPB_PLUGIN_URL', plugin_dir_url(__FILE__));

function spb_get_settings()
{
    $defaults = array(
        'enabled' => 1,
        'rate_limit_per_hour' => 100,
        'webhook_url' => '',
        'webhook_secret' => '',
        'default_key_expiry_days' => 0,
        'jwt_secret' => '',
        'jwt_expiry_minutes' => 60,
    );

    $saved = get_option('spb_settings', array());

    return wp_parse_args($saved, $defaults);
}

register_activation_hook(__FILE__, 'spb_activate');

function spb_activate()
{
    global $wpdb;

    $charset_collate = $wpdb->get_charset_collate();

    $keys_table = $wpdb->prefix . 'spb_api_keys';
    $logs_table = $wpdb->prefix . 'spb_api_logs';
    $pages_table = $wpdb->prefix . 'spb_created_pages';

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql_keys = "CREATE TABLE $keys_table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        key_name VARCHAR(191) NOT NULL,
        api_key_hash VARCHAR(255) NOT NULL,
        api_secret_hash VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        permissions TEXT NULL,
        created_at DATETIME NOT NULL,
        expires_at DATETIME NULL,
        last_used_at DATETIME NULL,
        request_total BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        rate_window_start DATETIME NULL,
        rate_window_count INT(11) UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY status (status),
        KEY created_at (created_at)
    ) $charset_collate;";

    $sql_logs = "CREATE TABLE $logs_table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        type VARCHAR(20) NOT NULL DEFAULT 'api',
        api_key_id BIGINT(20) UNSIGNED NULL,
        request_time DATETIME NOT NULL,
        endpoint VARCHAR(191) NOT NULL,
        status_code INT(11) NOT NULL,
        success TINYINT(1) NOT NULL DEFAULT 0,
        message TEXT NULL,
        ip_address VARCHAR(100) NULL,
        user_agent TEXT NULL,
        pages_created INT(11) NOT NULL DEFAULT 0,
        duration_ms INT(11) UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        KEY api_key_id (api_key_id),
        KEY request_time (request_time),
        KEY type (type)
    ) $charset_collate;";

    $sql_pages = "CREATE TABLE $pages_table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        api_key_id BIGINT(20) UNSIGNED NULL,
        page_id BIGINT(20) UNSIGNED NOT NULL,
        page_title VARCHAR(191) NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY api_key_id (api_key_id),
        KEY page_id (page_id)
    ) $charset_collate;";

    dbDelta($sql_keys);
    dbDelta($sql_logs);
    dbDelta($sql_pages);

    if (get_option('spb_settings') === false) {
        add_option('spb_settings', spb_get_settings());
    }
}

function spb_log_event($type, $api_key_id, $endpoint, $status_code, $success, $message = '', $pages_created = 0, $duration_ms = 0)
{
    global $wpdb;

    $logs_table = $wpdb->prefix . 'spb_api_logs';

    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_textarea_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 500) : '';

    $wpdb->insert(
        $logs_table,
        array(
            'type' => $type,
            'api_key_id' => $api_key_id,
            'request_time' => current_time('mysql', 1),
            'endpoint' => $endpoint,
            'status_code' => (int) $status_code,
            'success' => $success ? 1 : 0,
            'message' => $message,
            'ip_address' => $ip,
            'user_agent' => $ua,
            'pages_created' => (int) $pages_created,
            'duration_ms' => (int) $duration_ms,
        ),
        array(
            '%s',
            '%d',
            '%s',
            '%s',
            '%d',
            '%d',
            '%s',
            '%s',
            '%s',
            '%d',
            '%d',
        )
    );
}

add_action('admin_menu', 'spb_register_admin_menu');

function spb_register_admin_menu()
{
    add_menu_page(
        'Simple Page Builder',
        'Page Builder',
        'manage_options',
        'spb-page-builder',
        'spb_render_admin_page',
        'dashicons-media-document',
        80
    );
}

function spb_render_admin_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'keys';

    echo '<div class="wrap">';
    echo '<h1>Simple Page Builder</h1>';

    echo '<h2 class="nav-tab-wrapper">';
    printf(
        '<a href="%s" class="nav-tab %s">API Keys</a>',
        esc_url(admin_url('admin.php?page=spb-page-builder&tab=keys')),
        $tab === 'keys' ? 'nav-tab-active' : ''
    );
    printf(
        '<a href="%s" class="nav-tab %s">Activity Log</a>',
        esc_url(admin_url('admin.php?page=spb-page-builder&tab=log')),
        $tab === 'log' ? 'nav-tab-active' : ''
    );
    printf(
        '<a href="%s" class="nav-tab %s">Created Pages</a>',
        esc_url(admin_url('admin.php?page=spb-page-builder&tab=pages')),
        $tab === 'pages' ? 'nav-tab-active' : ''
    );
    printf(
        '<a href="%s" class="nav-tab %s">Settings</a>',
        esc_url(admin_url('admin.php?page=spb-page-builder&tab=settings')),
        $tab === 'settings' ? 'nav-tab-active' : ''
    );
    printf(
        '<a href="%s" class="nav-tab %s">API Docs</a>',
        esc_url(admin_url('admin.php?page=spb-page-builder&tab=docs')),
        $tab === 'docs' ? 'nav-tab-active' : ''
    );
    echo '</h2>';

    switch ($tab) {
        case 'log':
            spb_render_tab_log();
            break;
        case 'pages':
            spb_render_tab_pages();
            break;
        case 'settings':
            spb_render_tab_settings();
            break;
        case 'docs':
            spb_render_tab_docs();
            break;
        case 'keys':
        default:
            spb_render_tab_keys();
            break;
    }

    echo '</div>';
}

function spb_render_tab_keys()
{
    global $wpdb;

    $keys_table = $wpdb->prefix . 'spb_api_keys';
    $generated = null;
    $settings = spb_get_settings();

    if (isset($_GET['spb_action'], $_GET['key_id']) && $_GET['spb_action'] === 'revoke_key') {
        $key_id = (int) $_GET['key_id'];
        check_admin_referer('spb_revoke_key_' . $key_id);

        $wpdb->update(
            $keys_table,
            array('status' => 'revoked'),
            array('id' => $key_id),
            array('%s'),
            array('%d')
        );

        echo '<div class="notice notice-success"><p>API key revoked.</p></div>';
    }

    if (isset($_POST['spb_action']) && $_POST['spb_action'] === 'create_key') {
        check_admin_referer('spb_create_key');

        $key_name = isset($_POST['key_name']) ? sanitize_text_field(wp_unslash($_POST['key_name'])) : '';
        $expiry_days = isset($_POST['expiry_days']) ? (int) $_POST['expiry_days'] : 0;

        if ($key_name === '') {
            echo '<div class="notice notice-error"><p>Please enter a name for the API key.</p></div>';
        } else {
            $generated = spb_create_api_key($key_name, $expiry_days);
            if ($generated) {
                echo '<div class="notice notice-success"><p>New API key created. Copy it now – you won\'t see it again.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Failed to create API key.</p></div>';
            }
        }
    }

    if ($generated) {
        echo '<div class="notice notice-warning"><p><strong>Important:</strong> This is the only time you can see the full credentials. Copy them now.</p>';
        echo '<p><strong>API Key:</strong> <code>' . esc_html($generated['api_key']) . '</code></p>';
        echo '<p><strong>API Secret:</strong> <code>' . esc_html($generated['api_secret']) . '</code></p>';
        echo '</div>';
    }
    ?>
    <h2>Create API Key</h2>
    <form method="post">
        <?php wp_nonce_field('spb_create_key'); ?>
        <input type="hidden" name="spb_action" value="create_key" />

        <table class="form-table">
            <tr>
                <th scope="row"><label for="spb_key_name">Key name</label></th>
                <td>
                    <input name="key_name" id="spb_key_name" type="text" class="regular-text" required />
                    <p class="description">For example: "WebOps Builder", "Mobile App", etc.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_expiry_days">Expiry (days)</label></th>
                <td>
                    <input name="expiry_days" id="spb_expiry_days" type="number" min="0" step="1"
                        value="<?php echo (int) $settings['default_key_expiry_days']; ?>" />
                    <p class="description">0 = never expires.</p>
                </td>
            </tr>
        </table>

        <?php submit_button('Generate API Key'); ?>
    </form>

    <hr />

    <h2>Existing API Keys</h2>
    <?php
    $keys = $wpdb->get_results("SELECT * FROM $keys_table ORDER BY created_at DESC");

    if (!$keys) {
        echo '<p>No API keys created yet.</p>';
        return;
    }

    echo '<table class="widefat striped">';
    echo '<thead><tr>
        <th>ID</th>
        <th>Name</th>
        <th>Status</th>
        <th>Created</th>
        <th>Expires</th>
        <th>Last used</th>
        <th>Total requests</th>
        <th>Actions</th>
    </tr></thead><tbody>';

    foreach ($keys as $key) {
        $revoke_url = wp_nonce_url(
            add_query_arg(
                array(
                    'page' => 'spb-page-builder',
                    'tab' => 'keys',
                    'spb_action' => 'revoke_key',
                    'key_id' => $key->id,
                ),
                admin_url('admin.php')
            ),
            'spb_revoke_key_' . $key->id
        );

        echo '<tr>';
        echo '<td>' . (int) $key->id . '</td>';
        echo '<td>' . esc_html($key->key_name) . '</td>';
        echo '<td>' . esc_html(ucfirst($key->status)) . '</td>';
        echo '<td>' . esc_html($key->created_at) . '</td>';
        echo '<td>' . ($key->expires_at ? esc_html($key->expires_at) : '&mdash;') . '</td>';
        echo '<td>' . ($key->last_used_at ? esc_html($key->last_used_at) : '&mdash;') . '</td>';
        echo '<td>' . (int) $key->request_total . '</td>';
        echo '<td>';
        if ($key->status === 'active') {
            echo '<a href="' . esc_url($revoke_url) . '">Revoke</a>';
        } else {
            echo '&mdash;';
        }
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}

function spb_create_api_key($key_name, $expiry_days = 0)
{
    global $wpdb;

    $keys_table = $wpdb->prefix . 'spb_api_keys';

    $api_key = wp_generate_password(40, false, false);
    $api_secret = wp_generate_password(64, false, false);

    $api_key_hash = wp_hash_password($api_key);
    $api_secret_hash = wp_hash_password($api_secret);

    $created_at = current_time('mysql', 1);
    $expires_at = null;

    if ($expiry_days > 0) {
        $expires_at = gmdate('Y-m-d H:i:s', time() + ($expiry_days * DAY_IN_SECONDS));
    }

    $inserted = $wpdb->insert(
        $keys_table,
        array(
            'key_name' => $key_name,
            'api_key_hash' => $api_key_hash,
            'api_secret_hash' => $api_secret_hash,
            'status' => 'active',
            'permissions' => wp_json_encode(array('create_pages' => true)),
            'created_at' => $created_at,
            'expires_at' => $expires_at,
            'last_used_at' => null,
            'request_total' => 0,
            'rate_window_start' => null,
            'rate_window_count' => 0,
        ),
        array(
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%d',
            '%s',
            '%d',
        )
    );

    if (!$inserted) {
        return false;
    }

    return array(
        'api_key' => $api_key,
        'api_secret' => $api_secret,
    );
}

function spb_render_tab_settings()
{
    if (isset($_POST['spb_action']) && $_POST['spb_action'] === 'save_settings') {
        check_admin_referer('spb_save_settings');

        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $rate_limit_per_hour = isset($_POST['rate_limit_per_hour']) ? (int) $_POST['rate_limit_per_hour'] : 0;
        $webhook_url = isset($_POST['webhook_url']) ? esc_url_raw(wp_unslash($_POST['webhook_url'])) : '';
        $webhook_secret = isset($_POST['webhook_secret']) ? sanitize_text_field(wp_unslash($_POST['webhook_secret'])) : '';
        $default_expiry = isset($_POST['default_key_expiry_days']) ? (int) $_POST['default_key_expiry_days'] : 0;
        $jwt_secret = isset($_POST['jwt_secret']) ? sanitize_text_field(wp_unslash($_POST['jwt_secret'])) : '';
        $jwt_expiry = isset($_POST['jwt_expiry_minutes']) ? (int) $_POST['jwt_expiry_minutes'] : 60;

        $settings = array(
            'enabled' => $enabled,
            'rate_limit_per_hour' => $rate_limit_per_hour,
            'webhook_url' => $webhook_url,
            'webhook_secret' => $webhook_secret,
            'default_key_expiry_days' => $default_expiry,
            'jwt_secret' => $jwt_secret,
            'jwt_expiry_minutes' => $jwt_expiry,
        );

        update_option('spb_settings', $settings);

        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }

    $settings = spb_get_settings();
    ?>
    <form method="post">
        <?php wp_nonce_field('spb_save_settings'); ?>
        <input type="hidden" name="spb_action" value="save_settings" />

        <table class="form-table">
            <tr>
                <th scope="row">Enable API</th>
                <td>
                    <label>
                        <input type="checkbox" name="enabled" value="1" <?php checked($settings['enabled'], 1); ?> />
                        Enable Simple Page Builder API
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_rate_limit_per_hour">Rate limit (requests/hour per key)</label></th>
                <td>
                    <input name="rate_limit_per_hour" id="spb_rate_limit_per_hour" type="number" min="0" step="1"
                        value="<?php echo (int) $settings['rate_limit_per_hour']; ?>" />
                    <p class="description">0 = unlimited.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_default_key_expiry_days">Default key expiry (days)</label></th>
                <td>
                    <input name="default_key_expiry_days" id="spb_default_key_expiry_days" type="number" min="0" step="1"
                        value="<?php echo (int) $settings['default_key_expiry_days']; ?>" />
                    <p class="description">Used as a default suggestion when generating new keys. 0 = never expires.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_webhook_url">Webhook URL</label></th>
                <td>
                    <input name="webhook_url" id="spb_webhook_url" type="url" class="regular-text"
                        value="<?php echo esc_attr($settings['webhook_url']); ?>" />
                    <p class="description">If set, a webhook will be POSTed after pages are created.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_webhook_secret">Webhook secret</label></th>
                <td>
                    <input name="webhook_secret" id="spb_webhook_secret" type="text" class="regular-text"
                        value="<?php echo esc_attr($settings['webhook_secret']); ?>" />
                    <p class="description">Used to sign payloads with <code>X-Webhook-Signature</code> (HMAC-SHA256).</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_jwt_secret">JWT secret</label></th>
                <td>
                    <input name="jwt_secret" id="spb_jwt_secret" type="text" class="regular-text"
                        value="<?php echo esc_attr($settings['jwt_secret']); ?>" />
                    <p class="description">Use a long random string. This is used to sign JWT tokens.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="spb_jwt_expiry_minutes">JWT expiry (minutes)</label></th>
                <td>
                    <input name="jwt_expiry_minutes" id="spb_jwt_expiry_minutes" type="number" min="1" step="1"
                        value="<?php echo (int) $settings['jwt_expiry_minutes']; ?>" />
                    <p class="description">How long JWT access tokens remain valid (default 60 minutes).</p>
                </td>
            </tr>
        </table>

        <?php submit_button('Save settings'); ?>
    </form>
    <?php
}

function spb_render_tab_log()
{
    global $wpdb;

    $logs_table = $wpdb->prefix . 'spb_api_logs';
    $keys_table = $wpdb->prefix . 'spb_api_keys';

    $status_filter = isset($_GET['spb_status']) ? sanitize_text_field(wp_unslash($_GET['spb_status'])) : '';
    $key_filter = isset($_GET['spb_key']) ? (int) $_GET['spb_key'] : 0;
    $date_from = isset($_GET['spb_from']) ? sanitize_text_field(wp_unslash($_GET['spb_from'])) : '';
    $date_to = isset($_GET['spb_to']) ? sanitize_text_field(wp_unslash($_GET['spb_to'])) : '';

    $where = array();
    $params = array();

    if ($status_filter === 'success') {
        $where[] = 'l.success = %d';
        $params[] = 1;
    } elseif ($status_filter === 'error') {
        $where[] = 'l.success = %d';
        $params[] = 0;
    }

    if ($key_filter > 0) {
        $where[] = 'l.api_key_id = %d';
        $params[] = $key_filter;
    }

    if ($date_from !== '') {
        $from_dt = $date_from . ' 00:00:00';
        $where[] = 'l.request_time >= %s';
        $params[] = $from_dt;
    }

    if ($date_to !== '') {
        $to_dt = $date_to . ' 23:59:59';
        $where[] = 'l.request_time <= %s';
        $params[] = $to_dt;
    }

    $sql = "SELECT l.*, k.key_name FROM $logs_table l LEFT JOIN $keys_table k ON l.api_key_id = k.id";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY l.request_time DESC LIMIT 200';

    if ($params) {
        $logs = $wpdb->get_results($wpdb->prepare($sql, $params));
    } else {
        $logs = $wpdb->get_results($sql);
    }

    if (isset($_GET['spb_export']) && $_GET['spb_export'] === 'csv') {
        if (!current_user_can('manage_options')) {
            return;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="spb-logs-' . gmdate('Ymd-His') . '.csv"');

        $output = fopen('php://output', 'w');
        if ($output) {
            fputcsv($output, array('Time (UTC)', 'Type', 'API Key', 'Endpoint', 'Status', 'Success', 'Pages created', 'Duration (ms)', 'IP Address', 'User Agent', 'Message'));

            if ($logs) {
                foreach ($logs as $log) {
                    $api_key_label = '';
                    if ($log->api_key_id) {
                        if (!empty($log->key_name)) {
                            $api_key_label = $log->key_name . ' (#' . $log->api_key_id . ')';
                        } else {
                            $api_key_label = 'Key #' . $log->api_key_id;
                        }
                    }

                    fputcsv($output, array(
                        $log->request_time,
                        $log->type,
                        $api_key_label,
                        $log->endpoint,
                        $log->status_code,
                        $log->success ? 'success' : 'error',
                        $log->pages_created,
                        $log->duration_ms,
                        $log->ip_address,
                        $log->user_agent,
                        $log->message,
                    ));
                }
            }

            fclose($output);
        }

        exit;
    }

    $keys = $wpdb->get_results("SELECT id, key_name FROM $keys_table ORDER BY created_at DESC");

    echo '<form method="get" style="margin-bottom:1em;">';
    echo '<input type="hidden" name="page" value="spb-page-builder" />';
    echo '<input type="hidden" name="tab" value="log" />';

    echo '<label for="spb_status">Status: </label>';
    echo '<select name="spb_status" id="spb_status">';
    echo '<option value="">All statuses</option>';
    echo '<option value="success"' . selected($status_filter, 'success', false) . '>Success</option>';
    echo '<option value="error"' . selected($status_filter, 'error', false) . '>Error</option>';
    echo '</select> ';

    echo '<label for="spb_key">API Key: </label>';
    echo '<select name="spb_key" id="spb_key">';
    echo '<option value="0">All keys</option>';
    if ($keys) {
        foreach ($keys as $key) {
            echo '<option value="' . (int) $key->id . '"' . selected($key_filter, (int) $key->id, false) . '>' . esc_html($key->key_name ? $key->key_name : ('Key #' . $key->id)) . '</option>';
        }
    }
    echo '</select> ';

    echo '<label for="spb_from">From: </label>';
    echo '<input type="date" name="spb_from" id="spb_from" value="' . esc_attr($date_from) . '" /> ';

    echo '<label for="spb_to">To: </label>';
    echo '<input type="date" name="spb_to" id="spb_to" value="' . esc_attr($date_to) . '" /> ';

    submit_button('Filter', 'secondary', '', false);
    echo ' ';
    echo '<button type="submit" name="spb_export" value="csv" class="button">Export CSV</button>';

    echo '</form>';

    if (!$logs) {
        echo '<p>No log entries yet.</p>';
        return;
    }

    echo '<p>Showing latest ' . count($logs) . ' events.</p>';
    echo '<table class="widefat striped">';
    echo '<thead><tr>
        <th>Time (UTC)</th>
        <th>Type</th>
        <th>API Key</th>
        <th>Endpoint</th>
        <th>Status</th>
        <th>Success</th>
        <th>Pages created</th>
        <th>Duration (ms)</th>
        <th>IP Address</th>
        <th>Message</th>
    </tr></thead><tbody>';

    foreach ($logs as $log) {
        $api_key_label = '&mdash;';
        if ($log->api_key_id) {
            if (!empty($log->key_name)) {
                $api_key_label = esc_html($log->key_name) . ' (#' . (int) $log->api_key_id . ')';
            } else {
                $api_key_label = 'Key #' . (int) $log->api_key_id;
            }
        }

        echo '<tr>';
        echo '<td>' . esc_html($log->request_time) . '</td>';
        echo '<td>' . esc_html($log->type) . '</td>';
        echo '<td>' . $api_key_label . '</td>';
        echo '<td>' . esc_html($log->endpoint) . '</td>';
        echo '<td>' . (int) $log->status_code . '</td>';
        echo '<td>' . ($log->success ? 'Yes' : 'No') . '</td>';
        echo '<td>' . (int) $log->pages_created . '</td>';
        echo '<td>' . (int) $log->duration_ms . '</td>';
        echo '<td>' . esc_html($log->ip_address) . '</td>';
        echo '<td>' . esc_html(wp_trim_words($log->message, 12, '…')) . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}

function spb_render_tab_pages()
{
    global $wpdb;

    $pages_table = $wpdb->prefix . 'spb_created_pages';
    $keys_table = $wpdb->prefix . 'spb_api_keys';

    $rows = $wpdb->get_results("SELECT p.*, k.key_name FROM $pages_table p LEFT JOIN $keys_table k ON p.api_key_id = k.id ORDER BY p.created_at DESC LIMIT 50");

    if (!$rows) {
        echo '<p>No pages created via API yet.</p>';
        return;
    }

    echo '<p>Latest 50 pages created via API.</p>';
    echo '<table class="widefat striped">';
    echo '<thead><tr>
        <th>Created at (UTC)</th>
        <th>Created By</th>
        <th>Page ID</th>
        <th>Title</th>
        <th>View</th>
    </tr></thead><tbody>';

    foreach ($rows as $row) {
        $link = get_permalink($row->page_id);
        $created_by = '&mdash;';
        if ($row->api_key_id) {
            if (!empty($row->key_name)) {
                $created_by = esc_html($row->key_name) . ' (#' . (int) $row->api_key_id . ')';
            } else {
                $created_by = 'Key #' . (int) $row->api_key_id;
            }
        }

        echo '<tr>';
        echo '<td>' . esc_html($row->created_at) . '</td>';
        echo '<td>' . $created_by . '</td>';
        echo '<td>' . (int) $row->page_id . '</td>';
        echo '<td>' . esc_html($row->page_title) . '</td>';
        echo '<td>' . ($link ? '<a href="' . esc_url($link) . '" target="_blank">View</a>' : '&mdash;') . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}

function spb_render_tab_docs()
{
    ?>
    <h2>API Endpoints</h2>
    <p><code>POST /wp-json/pagebuilder/v1/create-pages</code></p>
    <p><code>POST /wp-json/pagebuilder/v1/token</code> (optional JWT token)</p>

    <h3>Headers (API key auth)</h3>
    <ul>
        <li><code>X-SPB-API-KEY: &lt;your api key&gt;</code></li>
        <li><code>X-SPB-API-SECRET: &lt;your api secret&gt;</code></li>
        <li><code>Content-Type: application/json</code></li>
    </ul>

    <h3>JWT auth</h3>
    <p>1. Call <code>/wp-json/pagebuilder/v1/token</code> with <code>api_key</code> and <code>api_secret</code> in the JSON
        body.</p>
    <p>2. Use <code>Authorization: Bearer &lt;token&gt;</code> header when calling <code>/create-pages</code>.</p>

    <h3>Request body example</h3>
    <pre>{
      "pages": [
        {
          "title": "About Us",
          "content": "&lt;p&gt;Lorem ipsum...&lt;/p&gt;",
          "slug": "about-us",
          "status": "publish"
        },
        {
          "title": "Contact",
          "content": "Contact form here",
          "slug": "contact"
        }
      ]
    }</pre>

    <h3>Response example</h3>
    <pre>{
      "success": true,
      "request_id": "spb_123456789",
      "total_pages": 2,
      "pages": [
        {
          "id": 123,
          "title": "About Us",
          "slug": "about-us",
          "url": "https://example.com/about-us"
        }
      ]
    }</pre>

    <h3>Example cURL (API key auth)</h3>
    <pre>curl -X POST "https://your-site.com/wp-json/pagebuilder/v1/create-pages" \
      -H "X-SPB-API-KEY: YOUR_KEY" \
      -H "X-SPB-API-SECRET: YOUR_SECRET" \
      -H "Content-Type: application/json" \
      -d '{
        "pages": [
          { "title": "About", "content": "About content" }
        ]
      }'</pre>
    <?php
}

function spb_apply_api_key_limits($key_row, $settings)
{
    global $wpdb;

    $keys_table = $wpdb->prefix . 'spb_api_keys';

    if (!empty($key_row->expires_at)) {
        $now_ts = current_time('timestamp', 1);
        $exp_ts = strtotime($key_row->expires_at);
        if ($exp_ts && $now_ts > $exp_ts) {
            return new WP_Error(
                'spb_key_expired',
                'API key has expired.',
                array('status' => 403)
            );
        }
    }

    $limit = isset($settings['rate_limit_per_hour']) ? (int) $settings['rate_limit_per_hour'] : 0;

    if ($limit > 0) {
        $now_ts = current_time('timestamp', 1);
        $window_ts = $key_row->rate_window_start ? strtotime($key_row->rate_window_start) : 0;

        if ($window_ts && ($now_ts - $window_ts) < HOUR_IN_SECONDS) {
            if ((int) $key_row->rate_window_count >= $limit) {
                return new WP_Error(
                    'spb_rate_limited',
                    'Rate limit exceeded for this API key.',
                    array('status' => 429)
                );
            }

            $key_row->rate_window_count = (int) $key_row->rate_window_count + 1;
        } else {
            $key_row->rate_window_start = gmdate('Y-m-d H:i:s', $now_ts);
            $key_row->rate_window_count = 1;
        }

        $key_row->request_total = (int) $key_row->request_total + 1;
        $key_row->last_used_at = gmdate('Y-m-d H:i:s', $now_ts);

        $wpdb->update(
            $keys_table,
            array(
                'rate_window_start' => $key_row->rate_window_start,
                'rate_window_count' => $key_row->rate_window_count,
                'request_total' => $key_row->request_total,
                'last_used_at' => $key_row->last_used_at,
            ),
            array('id' => $key_row->id),
            array('%s', '%d', '%d', '%s'),
            array('%d')
        );
    }

    return $key_row;
}

function spb_authenticate_api_key($raw_key, $raw_secret)
{
    global $wpdb;

    $keys_table = $wpdb->prefix . 'spb_api_keys';
    $settings = spb_get_settings();

    if (empty($raw_key) || empty($raw_secret)) {
        return new WP_Error(
            'spb_missing_credentials',
            'Missing API credentials.',
            array('status' => 401)
        );
    }

    $rows = $wpdb->get_results("SELECT * FROM $keys_table WHERE status = 'active'");

    if (!$rows) {
        return new WP_Error(
            'spb_no_keys',
            'No active API keys configured.',
            array('status' => 401)
        );
    }

    $matched = null;
    foreach ($rows as $row) {
        if (wp_check_password($raw_key, $row->api_key_hash) && wp_check_password($raw_secret, $row->api_secret_hash)) {
            $matched = $row;
            break;
        }
    }

    if (!$matched) {
        return new WP_Error(
            'spb_invalid_credentials',
            'Invalid API key or secret.',
            array('status' => 401)
        );
    }

    $limited = spb_apply_api_key_limits($matched, $settings);
    if (is_wp_error($limited)) {
        return $limited;
    }

    return $limited;
}

function spb_send_webhook($api_key_id, $payload)
{
    $settings = spb_get_settings();

    if (empty($settings['webhook_url'])) {
        return;
    }

    $url = $settings['webhook_url'];
    $secret = $settings['webhook_secret'];
    $body = wp_json_encode($payload);

    if (!$body) {
        return;
    }

    $headers = array(
        'Content-Type' => 'application/json',
    );

    if (!empty($secret)) {
        $signature = hash_hmac('sha256', $body, $secret);
        $headers['X-Webhook-Signature'] = $signature;
    }

    $args = array(
        'method' => 'POST',
        'timeout' => 10,
        'body' => $body,
        'headers' => $headers,
    );

    $endpoint = $url;
    $attempts = 0;
    $max_attempts = 3;
    $success = false;
    $status = 0;
    $message = '';

    while ($attempts < $max_attempts && !$success) {
        $attempts++;

        $start = microtime(true);
        $resp = wp_remote_post($url, $args);
        $dur = (int) ((microtime(true) - $start) * 1000);

        if (is_wp_error($resp)) {
            $message = $resp->get_error_message();
            $status = 0;
        } else {
            $status = wp_remote_retrieve_response_code($resp);
            if ($status >= 200 && $status < 300) {
                $success = true;
                $message = 'Webhook delivered.';
            } else {
                $message = 'HTTP ' . $status;
            }
        }

        spb_log_event(
            'webhook',
            $api_key_id,
            $endpoint,
            $status,
            $success,
            $message,
            0,
            $dur
        );

        if ($success) {
            break;
        }

        if ($attempts < $max_attempts) {
            sleep(pow(2, $attempts));
        }
    }
}

function spb_get_jwt_secret()
{
    $settings = spb_get_settings();
    return !empty($settings['jwt_secret']) ? $settings['jwt_secret'] : null;
}

function spb_get_jwt_expiry_ts()
{
    $settings = spb_get_settings();
    $minutes = !empty($settings['jwt_expiry_minutes']) ? (int) $settings['jwt_expiry_minutes'] : 60;
    if ($minutes < 1) {
        $minutes = 60;
    }
    return time() + ($minutes * 60);
}

function spb_base64url_encode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function spb_base64url_decode($data)
{
    return base64_decode(strtr($data, '-_', '+/'));
}

function spb_generate_jwt($api_key_row)
{
    $secret = spb_get_jwt_secret();

    if (!$secret) {
        return new WP_Error(
            'spb_jwt_not_configured',
            'JWT secret is not configured.',
            array('status' => 500)
        );
    }

    $header = array(
        'alg' => 'HS256',
        'typ' => 'JWT',
    );

    $now = time();
    $exp = spb_get_jwt_expiry_ts();

    $payload = array(
        'iss' => get_site_url(),
        'iat' => $now,
        'exp' => $exp,
        'sub' => (int) $api_key_row->id,
    );

    $segments = array();
    $segments[] = spb_base64url_encode(wp_json_encode($header));
    $segments[] = spb_base64url_encode(wp_json_encode($payload));

    $signing_input = implode('.', $segments);
    $signature = hash_hmac('sha256', $signing_input, $secret, true);

    $segments[] = spb_base64url_encode($signature);

    return array(
        'token' => implode('.', $segments),
        'expires_at' => gmdate('c', $exp),
    );
}

function spb_verify_jwt($token)
{
    global $wpdb;

    $secret = spb_get_jwt_secret();
    $settings = spb_get_settings();

    if (!$secret) {
        return new WP_Error(
            'spb_jwt_not_configured',
            'JWT secret is not configured.',
            array('status' => 500)
        );
    }

    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return new WP_Error(
            'spb_invalid_token',
            'Invalid token format.',
            array('status' => 401)
        );
    }

    list($headb64, $bodyb64, $sigb64) = $parts;

    $header = json_decode(spb_base64url_decode($headb64), true);
    $payload = json_decode(spb_base64url_decode($bodyb64), true);
    $sig = spb_base64url_decode($sigb64);

    if (!$header || !$payload) {
        return new WP_Error('spb_invalid_token', 'Invalid token payload.', array('status' => 401));
    }

    if (empty($header['alg']) || 'HS256' !== $header['alg']) {
        return new WP_Error('spb_invalid_token', 'Unsupported token algorithm.', array('status' => 401));
    }

    $signing_input = $headb64 . '.' . $bodyb64;
    $expected = hash_hmac('sha256', $signing_input, $secret, true);

    if (!hash_equals($expected, $sig)) {
        return new WP_Error('spb_invalid_token', 'Invalid token signature.', array('status' => 401));
    }

    if (empty($payload['exp']) || time() > (int) $payload['exp']) {
        return new WP_Error('spb_token_expired', 'Token has expired.', array('status' => 401));
    }

    if (empty($payload['sub'])) {
        return new WP_Error('spb_invalid_token', 'Token has no subject.', array('status' => 401));
    }

    $keys_table = $wpdb->prefix . 'spb_api_keys';
    $key_id = (int) $payload['sub'];

    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM $keys_table WHERE id = %d AND status = 'active'", $key_id)
    );

    if (!$row) {
        return new WP_Error(
            'spb_invalid_token',
            'API key for this token does not exist or is revoked.',
            array('status' => 401)
        );
    }

    $limited = spb_apply_api_key_limits($row, $settings);
    if (is_wp_error($limited)) {
        return $limited;
    }

    return $limited;
}

add_action('rest_api_init', 'spb_register_rest_routes');

function spb_register_rest_routes()
{
    register_rest_route(
        'pagebuilder/v1',
        '/token',
        array(
            'methods' => 'POST',
            'callback' => 'spb_handle_token',
            'permission_callback' => '__return_true',
        )
    );

    register_rest_route(
        'pagebuilder/v1',
        '/create-pages',
        array(
            'methods' => 'POST',
            'callback' => 'spb_handle_create_pages',
            'permission_callback' => '__return_true',
        )
    );
}

function spb_handle_token(WP_REST_Request $request)
{
    $settings = spb_get_settings();
    $endpoint = '/pagebuilder/v1/token';
    $start = microtime(true);

    if (!$settings['enabled']) {
        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event('api', null, $endpoint, 503, false, 'API disabled.', 0, $dur);

        return new WP_Error(
            'spb_api_disabled',
            'Simple Page Builder API is disabled.',
            array('status' => 503)
        );
    }

    $api_key = $request->get_param('api_key');
    $api_secret = $request->get_param('api_secret');

    $auth = spb_authenticate_api_key($api_key, $api_secret);

    if (is_wp_error($auth)) {
        $data = $auth->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 401;

        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event('api', null, $endpoint, $status, false, $auth->get_error_message(), 0, $dur);

        return $auth;
    }

    $api_key_row = $auth;
    $jwt = spb_generate_jwt($api_key_row);

    if (is_wp_error($jwt)) {
        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event('api', $api_key_row->id, $endpoint, 500, false, $jwt->get_error_message(), 0, $dur);

        return $jwt;
    }

    $dur = (int) ((microtime(true) - $start) * 1000);
    spb_log_event('api', $api_key_row->id, $endpoint, 200, true, 'JWT issued.', 0, $dur);

    return new WP_REST_Response(
        array(
            'success' => true,
            'token_type' => 'Bearer',
            'token' => $jwt['token'],
            'expires_at' => $jwt['expires_at'],
        ),
        200
    );
}

function spb_handle_create_pages(WP_REST_Request $request)
{
    $settings = spb_get_settings();

    $endpoint = '/pagebuilder/v1/create-pages';
    $start = microtime(true);

    if (!$settings['enabled']) {
        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event('api', null, $endpoint, 503, false, 'API disabled.', 0, $dur);

        return new WP_Error(
            'spb_api_disabled',
            'Simple Page Builder API is disabled.',
            array('status' => 503)
        );
    }

    $auth = null;
    $auth_via = 'apikey';

    $auth_header = $request->get_header('authorization');

    if ($auth_header && stripos($auth_header, 'Bearer ') === 0) {
        $token = trim(substr($auth_header, 7));
        $auth = spb_verify_jwt($token);
        $auth_via = 'jwt';
    } else {
        $raw_key = $request->get_header('x-spb-api-key');
        $raw_secret = $request->get_header('x-spb-api-secret');
        $auth = spb_authenticate_api_key($raw_key, $raw_secret);
        $auth_via = 'apikey';
    }

    if (is_wp_error($auth)) {
        $data = $auth->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 401;

        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event(
            'api',
            null,
            $endpoint,
            $status,
            false,
            $auth->get_error_message() . ' (auth via: ' . $auth_via . ')',
            0,
            $dur
        );

        return $auth;
    }

    $api_key_row = $auth;

    $perms = array();
    if (!empty($api_key_row->permissions)) {
        $decoded = json_decode($api_key_row->permissions, true);
        if (is_array($decoded)) {
            $perms = $decoded;
        }
    }

    if (empty($perms['create_pages'])) {
        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event('api', $api_key_row->id, $endpoint, 403, false, 'API key not allowed to create pages.', 0, $dur);

        return new WP_Error(
            'spb_forbidden',
            'This API key is not allowed to create pages.',
            array('status' => 403)
        );
    }

    $pages = $request->get_param('pages');

    if (!is_array($pages) || empty($pages)) {
        $dur = (int) ((microtime(true) - $start) * 1000);
        spb_log_event('api', $api_key_row->id, $endpoint, 400, false, 'Missing or invalid "pages" array.', 0, $dur);

        return new WP_Error(
            'spb_invalid_body',
            'Request body must contain a non-empty "pages" array.',
            array('status' => 400)
        );
    }

    $created_pages = array();
    $pages_table = $GLOBALS['wpdb']->prefix . 'spb_created_pages';
    $total_created = 0;

    foreach ($pages as $page) {
        $title = isset($page['title']) ? sanitize_text_field($page['title']) : '';
        $content = isset($page['content']) ? wp_kses_post($page['content']) : '';
        $slug = isset($page['slug']) ? sanitize_title($page['slug']) : '';
        $status = isset($page['status']) ? sanitize_key($page['status']) : 'publish';

        if ($title === '') {
            continue;
        }

        $post_arr = array(
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => $status,
            'post_type' => 'page',
        );

        if ($slug !== '') {
            $post_arr['post_name'] = $slug;
        }

        $post_id = wp_insert_post($post_arr, true);

        if (is_wp_error($post_id) || !$post_id) {
            continue;
        }

        $total_created++;

        $GLOBALS['wpdb']->insert(
            $pages_table,
            array(
                'api_key_id' => $api_key_row->id,
                'page_id' => $post_id,
                'page_title' => $title,
                'created_at' => current_time('mysql', 1),
            ),
            array('%d', '%d', '%s', '%s')
        );

        $created_pages[] = array(
            'id' => $post_id,
            'title' => $title,
            'slug' => get_post_field('post_name', $post_id),
            'url' => get_permalink($post_id),
        );
    }

    $duration_ms = (int) ((microtime(true) - $start) * 1000);

    if ($total_created === 0) {
        spb_log_event('api', $api_key_row->id, $endpoint, 400, false, 'No pages were created (check titles).', 0, $duration_ms);

        return new WP_Error(
            'spb_no_pages_created',
            'No pages were created. Make sure each page has a "title".',
            array('status' => 400)
        );
    }

    $request_id = 'spb_' . time() . '_' . wp_generate_password(6, false, false);
    $payload = array(
        'event' => 'pages.created',
        'request_id' => $request_id,
        'timestamp' => gmdate('c'),
        'api_key_id' => (int) $api_key_row->id,
        'total_pages' => $total_created,
        'pages' => $created_pages,
    );

    spb_send_webhook($api_key_row->id, $payload);

    spb_log_event('api', $api_key_row->id, $endpoint, 200, true, 'Pages created.', $total_created, $duration_ms);

    return new WP_REST_Response(
        array(
            'success' => true,
            'request_id' => $request_id,
            'total_pages' => $total_created,
            'pages' => $created_pages,
        ),
        200
    );
}
