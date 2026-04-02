<?php

/**
 * @class    CallRail Phone Clicks Tracking
 * @category Class
 * @author   SHOAIB ALI
 * */
class CallRailPohneClicksTrack
{
    protected static $_instance = null;
    public static function get_instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct()
    {
        // add_action('wp', [$this, 'create_phone_click_logs_table']);
        add_action('wp_ajax_log_callrail_click', [$this, 'handle_callrail_click']);
        add_action('wp_ajax_nopriv_log_callrail_click', [$this, 'handle_callrail_click']);
    }


    function handle_callrail_click()
    {
        global $wpdb;

        $table = $wpdb->prefix . 'phone_click_logs';

        // Sanitize incoming data
        $phone_text        = isset($_POST['phone_text'])        ? sanitize_text_field($_POST['phone_text'])       : '';
        $phone_href        = isset($_POST['phone_href'])        ? esc_url_raw($_POST['phone_href'])               : '';
        $callrail_status   = isset($_POST['callrail_status'])   ? sanitize_text_field($_POST['callrail_status'])  : '';
        $page_url          = isset($_POST['page_url'])          ? esc_url_raw($_POST['page_url'])                  : '';
        $landing_page_url  = isset($_POST['landing_page_url'])  ? esc_url_raw($_POST['landing_page_url'])          : '';
        $wp_analytics_session   = isset($_POST['wp_analytics_session']) ? $_POST['wp_analytics_session'] : '';

        if (empty($phone_text) || empty($phone_href)) {
            wp_send_json_error('Missing phone_text or phone_href');
            return;
        }

        $inserted = $wpdb->insert(
            $table,
            [
                'phone_text'       => $phone_text,
                'phone_href'       => $phone_href,
                'callrail_status'  => $callrail_status,
                'page_url'         => $page_url,
                'landing_page_url' => $landing_page_url,
                'wp_analytics_session'    => $wp_analytics_session
            ],
            [
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s'
            ]
        );

        if (false === $inserted) {
            wp_send_json_error('DB insert failed');
            return;
        }

        // Send email notification when entries reach threshold
        $count = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        if ($count >= 20000) {
            wp_mail(
                get_option('admin_email'),
                'Phone Click Logs Alert',
                "Phone click log entries have reached {$count}."
            );
        }

        wp_send_json_success('Phone click logged');
    }

    function create_phone_click_logs_table()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phone_click_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
        id INT NOT NULL AUTO_INCREMENT,
        phone_text VARCHAR(50),
        phone_href VARCHAR(100),
        callrail_status VARCHAR(20),
        page_url TEXT,
        landing_page_url TEXT,
        wp_analytics_session TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }
} // Class ends

function ck_callrail_phone_clicks_object()
{
    return CallRailPohneClicksTrack::get_instance();
}
ck_callrail_phone_clicks_object();
