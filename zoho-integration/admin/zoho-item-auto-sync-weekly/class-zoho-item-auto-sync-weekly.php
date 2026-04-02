<?php

class Zoho_Weekly_Sync_Logger_Scheduler
{
    private static $instance = null;
    private $log_table;

    public static function get_instance()
    {
        if (!self::$instance) {
            self::$instance = new self();
            self::$instance->init();
        }
        return self::$instance;
    }

    private function __construct()
    {
        global $wpdb;
        $this->log_table = $wpdb->prefix . 'zoho_sync_logs';
        $this->include_files();
    }

    private function include_files()
    {
        require_once 'class-zoho-sync-logs-table.php';
    }

    public function init()
    {
        // add_action('wp', [$this, 'setup_scheduler']);
        // add_action('woocommerce_init', [$this, 'create_log_table']); // Run only once

        add_action('ck_weekly_zoho_sync_event', [$this, 'trigger_weekly_sync_batches']);
        add_action('ck_weekly_zoho_sync_batch', [$this, 'process_sync_batch']);

        // add_action('ck_weekly_zoho_sync_event', [$this, 'process_sync_iteration']);
        add_action('admin_menu', [$this, 'add_log_admin_page']);
        add_action('admin_notices', [$this, 'maybe_show_log_notice']);

    }

    public function create_log_table()
    {
        global $wpdb;
        $sql = "
            CREATE TABLE IF NOT EXISTS {$this->log_table} (
                log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                item_id VARCHAR(100),
                status VARCHAR(50),
                message TEXT,
                raw_payload LONGTEXT,
                logged_at DATETIME
            ) {$wpdb->get_charset_collate()};
        ";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public function maybe_show_log_notice()
    {
        $count = $this->get_log_count();
        if ($count > 50000) {
            echo '<div class="notice notice-warning"><p>';
            echo '<strong>Zoho Sync Logs:</strong> You have more than 50,000 entries. ';
            echo 'Please <a href="' . admin_url('tools.php?page=zoho_sync_logs') . '">review and delete</a> unnecessary logs.';
            echo '</p></div>';
        }
    }

    public function trigger_weekly_sync_batches()
    {
        // Reset syncing from page 1
        update_option('zoho_sync_last_page', 1);
        as_schedule_single_action(time(), 'ck_weekly_zoho_sync_batch');
    }

    // public function setup_scheduler()
    // {
    //     if (!as_next_scheduled_action('ck_weekly_zoho_sync_event')) {
    //         $timestamp = strtotime('next saturday 2am', current_time('timestamp'));
    //         $is_scheduled = as_schedule_recurring_action($timestamp, WEEK_IN_SECONDS, 'ck_weekly_zoho_sync_event');
    //     }
    // }

    public function setup_scheduler()
    {
        // Schedule main weekly event if not already scheduled
        if (!as_next_scheduled_action('ck_weekly_zoho_sync_event')) {
            $timestamp = strtotime('next saturday 2am', current_time('timestamp'));
            as_schedule_recurring_action($timestamp, WEEK_IN_SECONDS, 'ck_weekly_zoho_sync_event');
        }
    }

    public function clear_scheduler()
    {
        as_unschedule_all_actions('ck_weekly_zoho_sync_event');
    }

    public function process_sync_batch()
    {
        $page = get_option('zoho_sync_last_page', 1);
        $per_page = 10;

        $response = json_decode(ck_zoho_api_integration()->get_all_the_zoho_items($page, $per_page), true);

        if ($response['code'] == 0 && !empty($response['items'])) {
            foreach ($response['items'] as $item) {
                $item_id = $item['item_id'];
                $product_info = ck_zoho_api_integration()->ck_get_the_item_detail($item_id);
                if ($product_info['status']) {
                    $item = $product_info['detail'];
                    $category = zoho_integration_admin_object()->get_or_create_wc_category($item['category_id'], $item['category_name']);
                    $selected_category_id = isset($category['id']) ? $category['id'] : null;
                    $source = "Auto Weekly Sync";
                    zoho_integration_admin_object()->add_or_update_item($item, $selected_category_id, $source);
                } else {
                    $status = "API Issue - Auto Weekly Sync";
                    $message = "Error fetching item detail.";
                    add_zoho_sync_log($item_id, $message, $product_info, $status);
                }
            }

            $next_page = $page + 1;
            update_option('zoho_sync_last_page', $next_page);

            if ($response['page_context']['has_more_page'] == 1) {
                as_schedule_single_action(time() + 30, 'ck_weekly_zoho_sync_batch');
            } else {
                delete_option('zoho_sync_last_page');
            }
        } else {
            $status = "API Failure - Auto Weekly Sync";
            $message = "Failed to fetch items. API Code: " . $response['code'];
            add_zoho_sync_log('N/A', $message, $response, $status);
            delete_option('zoho_sync_last_page');
        }

        // Check log threshold
        $count = $this->get_log_count();
        if ($count > 50000) {
            $this->notify_admin_log_threshold($count);
        }
    }

    /*
    public function process_sync_iteration()
    {
        $page = get_option('zoho_sync_last_page', 1);
        $per_page = 10;
        // Fetch items for the page
        $response = json_decode(ck_zoho_api_integration()->get_all_the_zoho_items($page, $per_page), true);
        if ($response['code'] == 0) {
            if ($response['items']) {
                foreach ($response['items'] as $item) {
                    $item_id = $item['item_id'];
                    $product_info = ck_zoho_api_integration()->ck_get_the_item_detail($item_id); //5113832000000216019
                    if ($product_info['status']) {
                        $category = zoho_integration_admin_object()->get_or_create_wc_category($product_info['category_id'], $product_info['category_name']);
                        $selected_category_id = isset($category['id']) ? $category['id'] : null;
                        $source = "Auto Weekly Sync";
                        $product_id = zoho_integration_admin_object()->add_or_update_item($product_info['detail'], $selected_category_id, $source);
                    } else {
                        $source = "Auto Weekly Sync";
                        $message = "Something went wrong when fetching the particular item detail.";
                        $status = "API Issue - $source";
                        add_zoho_sync_log($item_id, $message, $product_info, $status);
                    }
                }
                update_option('zoho_sync_last_page', $page + 1);

                if ($response['page_context']['has_more_page'] == 1) {
                    // Trigger next batch in 30 seconds
                    as_schedule_single_action(
                        time() + 30,
                        'ck_weekly_zoho_sync_event'
                    );
                } else {
                    delete_option('zoho_sync_last_page'); // Sync completed, reset
                }
            } else {
                delete_option('zoho_sync_last_page'); // Sync completed, reset
            }
        } else {
            $item_id = "N/A";
            $source = "Auto Weekly Sync";
            $api_status_code = $response['code'];
            $message = "There was an error in the response of ZOHO Items fetch API, See the status code $api_status_code or full response";
            $status = "API Issue - $source";
            add_zoho_sync_log($item_id, $message, $response, $status);
        }

        // Check threshold
        $count = $this->get_log_count();
        if ($count > 50000) {
            $this->notify_admin_log_threshold($count);
        }
    }
 */
    public function insert_log_entry($entry)
    {
        global $wpdb;
        $wpdb->insert(
            $this->log_table,
            [
                'item_id' => $entry['item_id'],
                'status' => $entry['status'],
                'message' => $entry['message'],
                'raw_payload' => json_encode($entry['raw_payload']),
                'logged_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s']
        );
    }

    private function get_log_count()
    {
        global $wpdb;
        return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->log_table}");
    }

    public function notify_admin_log_threshold($count)
    {
        add_action('admin_notices', function () use ($count) {
            echo '<div class="notice notice-warning"><p>';
            echo sprintf('Zoho Sync log has %d entries. Consider purging old logs.', $count);
            echo '</p></div>';
        });

        // Also send email once (to avoid spam, maybe flag by option)
        if (!get_option('zoho_sync_log_notified')) {
            wp_mail(get_option('admin_email'), 'Zoho Sync Log Overflow', "Log has reached $count entries. Please review and delete.");
            update_option('zoho_sync_log_notified', 1);
        }
    }

    public function add_log_admin_page()
    {
        // add_submenu_page('tools.php', 'Zoho Sync Logs', 'Zoho Sync Logs', 'manage_options', 'zoho_sync_logs', [$this, 'render_logs_page']);
        if (method_exists($this, 'render_logs_page')) {
            add_submenu_page(
                'tools.php',
                'Zoho Sync Logs',
                'Zoho Sync Logs',
                'manage_options',
                'zoho_sync_logs',
                [$this, 'render_logs_page']
            );
        }


        // Add hidden page for viewing a single log entry
        add_submenu_page(null, 'View Log Entry', 'View Log Entry', 'manage_options', 'zoho_view_log_entry', [$this, 'render_single_log_entry']);
    }

    /* public function render_logs_page()
    {
        global $wpdb;
        // Handle form actions
        // ✅ Handle deletion FIRST, before output
        if (!empty($_GET['delete_log'])) {
            $log_id = intval($_GET['delete_log']);
            if (isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'zoho_delete_log_' . $log_id)) {
                $wpdb->delete($this->log_table, ['log_id' => $log_id], ['%d']);
                wp_safe_redirect(admin_url('tools.php?page=zoho_sync_logs&log_deleted=1'));
                exit;
            } else {
                wp_die('Invalid or expired nonce.');
            }
        }

        // ✅ Handle purge logs before HTML
        if (!empty($_POST['purge_logs']) && check_admin_referer('zoho_purge_logs')) {
            $wpdb->query("TRUNCATE TABLE {$this->log_table}");
            echo '<div class="notice notice-success"><p>All logs purged!</p></div>';
        }

        // ✅ Show delete success message
        if (!empty($_GET['log_deleted'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Log deleted!</p></div>';
        }

        $logs = $wpdb->get_results("SELECT * FROM {$this->log_table} ORDER BY logged_at DESC LIMIT 100");

?>
        <div class="wrap">
            <h1>Zoho Sync Logs</h1>
            <form method="post">
                <?php wp_nonce_field('zoho_purge_logs'); ?>
                <input type="submit" name="purge_logs" class="button button-danger" value="Purge All Logs">
            </form>
            <table class="widefat fixed">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ZOHO Item ID</th>
                        <th>Status</th>
                        <th>Message</th>
                        <th>Logged At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($logs) : ?>
                        <?php
                        foreach ($logs as $log):
                            $view_url = admin_url('tools.php?page=zoho_view_log_entry&log_id=' . $log->log_id);
                            $formatted_date = date_i18n('d M Y H:i:s', strtotime($log->logged_at));
                        ?>
                            <tr>
                                <td><?php echo esc_html($log->log_id); ?></td>
                                <td><?php echo esc_html($log->item_id); ?></td>
                                <td><?php echo esc_html($log->status); ?></td>
                                <td><?php echo esc_html($log->message); ?></td>
                                <td><?php echo esc_html($formatted_date); ?></td>
                                <td>
                                    <?php
                                    $delete_url = wp_nonce_url(
                                        add_query_arg(['delete_log' => $log->log_id]),
                                        'zoho_delete_log_' . $log->log_id
                                    );
                                    ?>
                                    <a href="<?php echo esc_url($view_url); ?>">View</a> |
                                    <a href="<?php echo esc_url($delete_url); ?>" onclick="return confirm('Are you sure you want to delete this log entry?');">Delete</a>

                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="6" align="center"><em>No logs available.</em></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php

    } */

    public function render_logs_page()
    {
        $log_table = new Zoho_Sync_Logs_Table();

        if ($log_table->current_action() === 'delete') {
            $log_table->process_bulk_action();
            echo '<div class="notice notice-success is-dismissible"><p>Selected contacts deleted successfully.</p></div>';
        }

        $log_table->prepare_items();  // ✅ Must come before search_box()

        echo '<div class="wrap"><h1>Zoho Sync Logs</h1>';
        echo '<form method="post">';
        echo '<input type="hidden" name="page" value="zoho_sync_logs">';

        $log_table->search_box('Search Logs', 'log-search');  // ✅ After prepare_items()

        // Add a hidden nonce for bulk security
        // wp_nonce_field('bulk_actions');

        $log_table->display();
        echo '</form></div>';
    }

    public function render_single_log_entry()
    {
        global $wpdb;

        $log_id = isset($_GET['log_id']) ? intval($_GET['log_id']) : 0;

        if (!$log_id) {
            echo '<div class="notice notice-error"><p>Invalid log ID.</p></div>';
            return;
        }

        $log = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->log_table} WHERE log_id = %d", $log_id));

        if (!$log) {
            echo '<div class="notice notice-error"><p>Log not found.</p></div>';
            return;
        }

        $raw_data = json_decode($log->raw_payload, true);
?>
        <div class="wrap">
            <h1>Zoho Sync Log Entry #<?php echo esc_html($log->log_id); ?></h1>
            <table class="widefat fixed">
                <tbody>
                    <tr>
                        <th>Item ID</th>
                        <td><?php echo esc_html($log->item_id); ?></td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td><?php echo esc_html($log->status); ?></td>
                    </tr>
                    <tr>
                        <th>Message</th>
                        <td><?php echo esc_html($log->message); ?></td>
                    </tr>
                    <tr>
                        <th>Logged At</th>
                        <?php $formatted_date = date_i18n('d M Y H:i:s', strtotime($log->logged_at)); ?>
                        <td><?php echo esc_html($formatted_date); ?></td>
                    </tr>
                    <tr>
                        <th>Raw Payload</th>
                        <td style="background-color:antiquewhite;">
                            <pre style="max-height: 500px; overflow: auto;"><?php echo esc_html(print_r($raw_data, true)); ?></pre>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p><a href="<?php echo esc_url(admin_url('tools.php?page=zoho_sync_logs')); ?>" class="button">Back to Logs</a></p>
        </div>
<?php
    }
}

function zoho_weekly_sync_object()
{
    return Zoho_Weekly_Sync_Logger_Scheduler::get_instance();
}

zoho_weekly_sync_object();

function add_zoho_sync_log($zoho_item_id, $message, $item_detail, $status)
{
    $entry = [];
    $entry['item_id'] = $zoho_item_id;
    $entry['status'] = $status ?? '';
    $entry['message'] = $message ?? '';
    $entry['raw_payload'] = $item_detail ?? '';
    zoho_weekly_sync_object()->insert_log_entry($entry);
}
