<?php

/**
 * @class    Zoho CRM
 * @category Class
 * @author   RAKESHH PAWAR
 * */
class ZohoCrm
{
    protected static $_instance = null;
    public $organization_id, $api_domain, $account_domain, $client_id, $client_secret, $redirect_uri;
    public $grant_token, $access_token, $refresh_token, $ck_zoho_config, $zoho_object, $santiago_leon_owner_id, $utm_to_zoho_source, $log_file;
    public static function get_instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct()
    {
         // Log file location - match existing logs structure
        $this->log_file = WP_CONTENT_DIR . '/logs/api/zoho-inventory/item-sync.log';

        $this->ck_zoho_config = ck_zoho_api_integration()->ck_zoho_config;
        $this->client_id = $this->ck_zoho_config['client_id'];
        $this->client_secret = $this->ck_zoho_config['client_secret'];
        $this->grant_token = $this->ck_zoho_config['grant_token'];
        $this->organization_id = $this->ck_zoho_config['crm_organization_id'];
        $this->santiago_leon_owner_id = '6171402000003444001';
        // $this->organization_id = '849184445'; //$this->ck_zoho_config['organization_id'];
        $this->hooks();
        $this->zoho_object = ck_zoho_api_integration();
    }

    function hooks()
    {

        // ✅ Schedule the action if not already scheduled
        add_action('init', [$this, 'schedule_tasks']);


        // add_action('jma_woocommerce_thankyou', [$this, 'jma_delete_contact_info'], 10, 1);

        register_activation_hook(__FILE__, [$this, 'jma_alter_abandoned_checkout_table']);

        add_action('woocommerce_payment_complete', [$this, 'update_zoho_invoice_status_paid'], 20, 1);
        add_filter('manage_woocommerce_page_wc-orders_columns', [$this, 'add_wc_order_list_custom_column']);
        add_action('manage_woocommerce_page_wc-orders_custom_column', [$this, 'display_wc_order_list_custom_column_content'], 10, 2);
        add_action('order_created_from_invoice', [$this, 'update_payment_link_to_crm_invoice'], 10, 3);

        // add_filter('woocommerce_admin_orders_list_table_columns', [$this, 'jma_add_custom_column_to_hpos']);
        // add_filter('woocommerce_admin_orders_table_custom_column', [$this, 'jma_render_custom_column_content'], 10, 2);

        // add_filter('manage_edit-shop_order_columns', [$this, 'jma_add_custom_order_column']);
        // add_action('manage_shop_order_posts_custom_column', [$this, 'jma_show_custom_order_column'], 10, 2);
        // add_filter('manage_edit-shop_order_sortable_columns', [$this, 'jma_sortable_order_column']);

        // add_action('wp', [$this, 'process_abandoned_checkouts']);
        // Schedule cron if not already
        // if (!wp_next_scheduled('jma_abandoned_checkout_cron')) {
        //     wp_schedule_event(time(), 'hourly', 'jma_abandoned_checkout_cron');
        // }

        add_filter('jma_zoho_inventory_sales_order_custom_fields', [$this, 'jma_zoho_inventory_sales_order_custom_field_callback'], 10, 2);



        /*--------------- Trafic Source Analytics (Start) --------------*/
        // add_action('init', [$this, 'jma_log_traffic_source_in_db']);

        /**
         * AJAX Handler for Traffic Logging
         * This works even on cached pages.
         */
        add_action('wp_ajax_log_traffic_touchpoint', [$this, 'jma_ajax_log_traffic_source']);
        add_action('wp_ajax_nopriv_log_traffic_touchpoint', [$this, 'jma_ajax_log_traffic_source']);

        // add_action('wp', [$this, 'jma_create_traffic_sources_table']); // Run once to Create table 
        /*--------------- Trafic Source Analytics (End) ----------------*/
        // add_action('wp', [$this, 'create_zoho_lead_logs_table']);

        /** ZOHO CRM Leads/Contacts & Visit Logs handling refactored version (start) */
        add_action('gform_after_submission_6', [$this, 'send_to_zoho_crm'], 10, 2);  // create lead/contact & visit logs on contact us form submission.
        add_action('jma_request_a_quote_submitted', [$this, 'send_lead_to_zoho_raq'], 10);  // create lead/contact & visit logs on request a quote submission.

        // Hook into cron
        add_action('jma_abandoned_checkout_action', [$this, 'process_abandoned_checkouts']); // create lead/contact & visit logs on abandoned checkout.

        add_action('zoho_api_error_occured', [$this,'handle_zoho_api_error_alert'], 10, 2);

        /** ZOHO CRM Leads/Contacts & Visit Logs handling refactored version (end) */
    }

    function jma_ajax_log_traffic_source() {
        global $wpdb;
        $table = $wpdb->prefix . 'ck_traffic_sources';

        // Basic security check (Optional: add nonce if needed)
        $data = isset($_POST['traffic_data']) ? $_POST['traffic_data'] : null;
        if (!$data) {
            wp_send_json_error('No data provided');
        }

        $wpdb->insert($table, [
            'user_id'      => sanitize_text_field($data['current_user_id'] ?? ''),
            'session_id'   => sanitize_text_field($data['session_id'] ?? ''),
            'utm_source'   => sanitize_text_field($data['utm_source'] ?? 'direct'),
            'utm_medium'   => sanitize_text_field($data['utm_medium'] ?? 'none'),
            'utm_campaign' => sanitize_text_field($data['utm_campaign'] ?? ''),
            'landing_page' => esc_url_raw($data['landing_page'] ?? ''),
            'referrer'     => sanitize_text_field($data['referrer'] ?? ''),
            'created_at'   => current_time('mysql'),
        ]);

        wp_send_json_success('Touchpoint logged');
    }

    // Send email notification to developer and admin for an error.
    function handle_zoho_api_error_alert($zoho_data, $body_resp) {
        $to = [
            'shoaib.codingkart@gmail.com',
            'sali@jmaattachments.com',
            get_option('admin_email'), // default WP admin
        ];

        $subject = '⚠️ Zoho API Error Occurred';
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $message = '<h2>Zoho API Error Alert</h2>';
        $message .= '<p><strong>Timestamp:</strong> ' . current_time('Y-m-d H:i:s') . '</p>';
        $message .= '<h3>Payload Sent:</h3><pre>' . print_r($zoho_data, true) . '</pre>';
        $message .= '<h3>Response:</h3><pre>' . print_r($body_resp, true) . '</pre>';

        wp_mail($to, $subject, $message, $headers);
    }

     
    /**
     * Write log entry to file
     */
    private function write_zoho_log($log_entry) {
        
        // Write to log file - match other logs pattern
        @file_put_contents($this->log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Create the custom table for tracking traffic sources (multi-touch).
     */
    function jma_create_traffic_sources_table()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'ck_traffic_sources';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT(20) UNSIGNED NULL,
        session_id VARCHAR(64) NOT NULL,
        utm_source VARCHAR(100) DEFAULT NULL,
        utm_medium VARCHAR(100) DEFAULT NULL,
        utm_campaign VARCHAR(100) DEFAULT NULL,
        landing_page TEXT DEFAULT NULL,
        cookies TEXT DEFAULT NULL,
        referrer TEXT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        KEY user_id (user_id),
        KEY session_id (session_id),
        KEY utm_campaign (utm_campaign)
    ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /* 
    function jma_log_traffic_source_in_db()
    {
        $hasUtmSource = isset($_GET['utm_source']);
        $isAutoTag = isset($_GET['gclid']) || isset($_GET['gbraid']) || isset($_GET['gad_source']);

        if (!$hasUtmSource && !$isAutoTag) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ck_traffic_sources';

        $session_id = $_COOKIE['wp_analytics_session'] ?? wp_generate_uuid4();
        setcookie('wp_analytics_session', $session_id, time() + (30 * DAY_IN_SECONDS), '/');

        $utm_source = sanitize_text_field($_GET['utm_source'] ?? ($isAutoTag ? 'Google Ads (Auto)' : ''));
        $utm_medium = sanitize_text_field($_GET['utm_medium'] ?? ($isAutoTag ? 'paid' : ''));
        $utm_campaign = sanitize_text_field($_GET['utm_campaign'] ?? '');

        $res = $wpdb->insert($table, [
            'user_id' => get_current_user_id() ?: null,
            'session_id' => $session_id,
            'utm_source' => $utm_source,
            'utm_medium' => $utm_medium,
            'utm_campaign' => $utm_campaign,
            'landing_page' => esc_url_raw(home_url($_SERVER['REQUEST_URI'])),
            'referrer' => $_SERVER['HTTP_REFERER'] ?? '',
            'created_at' => current_time('mysql'),
        ]);
    }
    */


    function jma_zoho_inventory_sales_order_custom_field_callback($custom_fields, $wc_order)
    {
        $crm_invoice_id = $wc_order->get_meta('_zoho_crm_invoice_id');
        $custom_fields[] = [
            'customfield_id' => 5113832000007118192,  // CRM Invoice ID
            'value' => $crm_invoice_id,
        ];

        return $custom_fields;
    }

    function add_wc_order_list_custom_column($columns)
    {
        $reordered_columns = array();
        // Inserting columns to a specific location
        foreach ($columns as $key => $column) {
            $reordered_columns[$key] = $column;
            if ($key === 'order_number') {
                // Inserting after "Status" column
                $reordered_columns['_zoho_crm_invoice_number'] = __('Zoho CRM Invoice', 'theme_domain');
            }
        }
        return $reordered_columns;
    }

    function display_wc_order_list_custom_column_content($column, $order)
    {
        switch ($column) {
            case '_zoho_crm_invoice_number':
                // Get custom order metadata
                $value = $order->get_meta('_zoho_crm_invoice_number');
                if (!empty($value)) {
                    echo '<strong>#' . $value . '</strong>';
                }
                // For testing (to be removed) - Empty value case
                else {
                    echo '<small>(<em>no value</em>)</small>';
                }
                break;
        }
    }

    function update_payment_link_to_crm_invoice($order_id, $order_status, $invoice)
    {

        if ($order_status != 'pending' || !empty($invoice['Payment_Link'])) {
            return;
        }

        $order = wc_get_order($order_id);
        $zoho_invoice_id = $order->get_meta('_zoho_crm_invoice_id');
        if (!$zoho_invoice_id) {
            return;
        }

        $payment_link = $order->get_checkout_payment_url();
        $utm_data = $order->get_meta('_zoho_contact_utm_data');
        if (!empty($utm_data) && is_array($utm_data)) {
            $query_args = array_filter($utm_data); // remove empty values
            $payment_link = add_query_arg($query_args, $payment_link);
        }

        $access_token = $this->zoho_object->get_access_token(); // Custom function to get valid token
        $url = ZOHO_CRM_API_BASE_URL . "/Invoices/{$zoho_invoice_id}";
        $data = [
            "data" => [
                [
                    "Payment_Link" => $payment_link
                ]
            ]
        ];

        $response = wp_remote_request($url, [
            'method' => 'PUT',
            'headers' => [
                'Authorization' => "Zoho-oauthtoken {$access_token}",
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data),
        ]);

        $order->update_meta_data('_zoho_invoice_payment_link_update_raw_response', $response);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $order->update_meta_data('_zoho_invoice_payment_link_updated', 'error');
            $order->update_meta_data('_zoho_invoice_payment_link_updated_error', $error_message);
        } else {
            $body = wp_remote_retrieve_body($response);
            $parsed = json_decode($body, true);
            if (!empty($parsed['data'][0])) {
                $status = $parsed['data'][0]['status'] ?? '';
                $message = $parsed['data'][0]['message'] ?? '';
                $order->update_meta_data('_zoho_invoice_payment_link_updated', $status);
                $order->update_meta_data('_zoho_invoice_payment_link_updated_message', $message);
                $order->save();
            }
        }
    }

    function update_zoho_invoice_status_paid($order_id)
    {
        $order = wc_get_order($order_id);
        $zoho_invoice_id = $order->get_meta('_zoho_crm_invoice_id');
        if (!$zoho_invoice_id) {
            return;
        }
        $access_token = $this->zoho_object->get_access_token(); // Custom function to get valid token
        $url = ZOHO_CRM_API_BASE_URL . "/Invoices/{$zoho_invoice_id}";
        $data = [
            "data" => [
                [
                    "Status" => CRM_INV_PAID
                ]
            ]
        ];
        $response = wp_remote_request($url, [
            'method' => 'PUT',
            'headers' => [
                'Authorization' => "Zoho-oauthtoken {$access_token}",
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data),
        ]);
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $order->update_meta_data('_zoho_invoice_update_status', 'error');
            $order->update_meta_data('_zoho_invoice_update_message', $error_message);
        } else {
            $body = wp_remote_retrieve_body($response);
            $parsed = json_decode($body, true);
            if (!empty($parsed['data'][0])) {
                $status = $parsed['data'][0]['status'] ?? '';
                $message = $parsed['data'][0]['message'] ?? '';
                $order->update_meta_data('_zoho_invoice_update_status', $status);
                $order->update_meta_data('_zoho_crm_invoice_status', CRM_INV_PAID);
                $order->update_meta_data('_zoho_invoice_update_message', $message);
                $order->save();
            }
        }
    }

    public function log_dialpad_entry_to_zoho($payload, $lead_id = null, $contact_id = null)
    {
        $log_data = $payload;

        $access_token = $this->zoho_object->get_access_token();

        $module_name = '';
        $record_id = 'Unknown';
        // Attach Lead/Contact references if available
        if (!empty($lead_id)) {
            $log_data['Lead'] = ['id' => $lead_id];
            $module_name = 'Lead';
            $record_id = $lead_id;
        }

        if (!empty($contact_id)) {
            $log_data['Contacts'] = ['id' => $contact_id];
            $module_name = 'Contact';
            $record_id = $contact_id;
        }

        // Validate Landing Page URL if present
        if (!empty($log_data['Landing_Page_URL'])) {
            $log_data['Landing_Page_URL'] = preg_replace('/\s+/', '', $log_data['Landing_Page_URL']);
            if (!filter_var($log_data['Landing_Page_URL'], FILTER_VALIDATE_URL)) {
                error_log("Invalid Landing_Page_URL for Lead/Contact ID " . $lead_id . ": " . $log_data['Landing_Page_URL']);
                unset($log_data['Landing_Page_URL']);
            }
        }

        $endpoint = ZOHO_CRM_API_BASE_URL . "/DialPad_Logs";

        // Post to Zoho
        $res = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type'  => 'application/json'
            ],
            'body' => json_encode(['data' => [$log_data]])
        ]);

        $email = $log_data['Email'] ?? '';
        $phone = $log_data['Phone'] ?? '';
        $log_from = $log_data['Web_Source'] ?? '';
        $message = 'Visit log created for the '.$module_name.' : '.$record_id;

        $this->insert_zoho_lead_log($log_data, $res, $log_from, $email, $phone, $message, 'visit_log_generation');

        return $res;
    }

    function schedule_tasks()
    {
        if (!as_next_scheduled_action('jma_abandoned_checkout_action')) {
            as_schedule_recurring_action(time(), HOUR_IN_SECONDS, 'jma_abandoned_checkout_action');
        }
    }

    function jma_alter_abandoned_checkout_table()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'custom_contact_information';

        // Check if table exists first
        $table_exists = $wpdb->get_var($wpdb->prepare(
            "SHOW TABLES LIKE %s",
            $table_name
        ));

        if (!$table_exists) {
            return; // Don't attempt to alter a non-existent table
        }

        // Add zoho_lead_created_at if not exists
        $column1 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'zoho_lead_created_at'");
        if (!$column1) {
            $wpdb->query("ALTER TABLE $table_name ADD `zoho_lead_created_at` DATETIME NULL AFTER `created_at`");
        }

        // Add lead_id if not exists
        $column2 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'lead_id'");
        if (!$column2) {
            $wpdb->query("ALTER TABLE $table_name ADD `lead_id` VARCHAR(50) NULL AFTER `zoho_lead_created_at`");
        }

        // Add lead_id if not exists
        $column3 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'utm_source'");
        if (!$column3) {
            $wpdb->query("ALTER TABLE $table_name ADD `utm_source` VARCHAR(50) NULL AFTER `status`");
        }

        // Add lead_id if not exists
        $column4 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'utm_medium'");
        if (!$column4) {
            $wpdb->query("ALTER TABLE $table_name ADD `utm_medium` VARCHAR(50) NULL AFTER `utm_source`");
        }

        // Add lead_id if not exists
        $column5 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'utm_campaign'");
        if (!$column5) {
            $wpdb->query("ALTER TABLE $table_name ADD `utm_campaign` VARCHAR(50) NULL AFTER `utm_medium`");
        }

        // Add lead_id if not exists
        $column6 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'utm_content'");
        if (!$column6) {
            $wpdb->query("ALTER TABLE $table_name ADD `utm_content` VARCHAR(50) NULL AFTER `utm_campaign`");
        }

        // Add lead_id if not exists
        $column7 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'utm_term'");
        if (!$column7) {
            $wpdb->query("ALTER TABLE $table_name ADD `utm_term` VARCHAR(50) NULL AFTER `utm_content`");
        }

        // Add lead_id if not exists
        $column8 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'gclid'");
        if (!$column8) {
            $wpdb->query("ALTER TABLE $table_name ADD `gclid` VARCHAR(50) NULL AFTER `utm_term`");
        }

        // Add lead_id if not exists
        $column9 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'fbclid'");
        if (!$column9) {
            $wpdb->query("ALTER TABLE $table_name ADD `fbclid` VARCHAR(50) NULL AFTER `gclid`");
        }

        // Add lead_id if not exists
        $column10 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'landing_page_url'");
        if (!$column10) {
            $wpdb->query("ALTER TABLE $table_name ADD `landing_page_url` TEXT NULL AFTER `fbclid`");
        }

        // Add lead_id if not exists
        $column10 = $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'wp_analytics_session'");
        if (!$column10) {
            $wpdb->query("ALTER TABLE $table_name ADD `wp_analytics_session` VARCHAR(50) NULL AFTER `landing_page_url`");
        }
    }


    public function process_abandoned_checkouts()
    {
        global $wpdb;
        // $cutoff = date('Y-m-d H:i:s', strtotime('-1 hour'));
        $cutoff = current_time('mysql', 1); // true for GMT
        $cutoff = date('Y-m-d H:i:s', strtotime('-1 hour', strtotime($cutoff)));

        $table_name = $wpdb->prefix . 'custom_contact_information';
        $entries = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_name} 
             WHERE zoho_lead_created_at IS NULL 
             AND created_at <= %s",
            $cutoff
        ));

        if (!empty($entries)) {
            foreach ($entries as $entry) {
                $this->send_lead_to_zoho($entry);
            }
        }
    }

    public function get_latest_dialpad_utm($record_type, $record_id)
    {
        $related_field = $record_type === 'lead' ? 'Lead.id' : 'Contacts.id';
        $query_url = ZOHO_CRM_API_BASE_URL . "/DialPad_Logs/search?criteria=(" . rawurlencode($related_field) . ":equals:" . $record_id . ")&sort_by=Created_Time&sort_order=desc&per_page=1";
        $response = wp_remote_get($query_url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token()
            ]
        ]);

        if (!is_wp_error($response)) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (!empty($body['data'][0]['UTM_Source'])) {
                return $body['data'][0]['UTM_Source'];
            }
        }

        return null;
    }

    public function send_lead_to_zoho_raq($entry)
    {
        global $wpdb;
        $utm_source = $_COOKIE['utm_source'] ?? '';
        $fbclid = $_COOKIE['fbclid'] ?? '';
        $access_token = $this->zoho_object->get_access_token();
        $email        = $entry->email;
        $phone        = $entry->phone_number; 
        $lead_from    = 'Web - Request a Quote';

        $full_name = trim($entry->first_name . ' ' . $entry->last_name);

        $owner_id = jma_get_owner_id($utm_source, $fbclid);
        $created_date = jma_get_created_date();
        
        // Common visit log payload
        $visitLogPayload = [
            'Name'                => $full_name,
            'Email'               => $email,
            'Phone'               => $phone,
            'Website_Session_ID'  => $_COOKIE['wp_analytics_session'] ?? '',
            'Created_Date'        => $created_date,
            'UTM_Journey'         => stripslashes($_COOKIE['utm_journey'] ?? ''),
            'Web_Source'          => $lead_from,
            'Owner'               => ["id" => $owner_id]
        ];

        // STEP 1: Check Contact by email
        $contact = $this->searchZohoRecord('Contacts', 'email', $email, $access_token);

        // 2️⃣ If not found, try phone
        if (empty($contact) && !empty($phone)) {
            $contact = $this->searchZohoRecord('Contacts', 'phone', $phone, $access_token);
        }

        /*---------------------------------------------------------------------------------*/

        // Construct Lead_Source as "utm_source / utm_medium"
        
        $utm_medium = $_COOKIE['utm_medium'] ?? '';

        $lead_source = $utm_source;

        // Fetch the journey
        $journey = $this->getUtmJourneyFromCookie();

        // Safety: Check if it's a valid array and not empty before using end()
        if (is_array($journey) && !empty($journey)) {
            $lastTouch = end($journey);
            $lastTouchSource = $lastTouch['utm_source'] ?? '';
            $lastTouchMedium = $lastTouch['utm_medium'] ?? '';
            $last_lead_source = trim($lastTouchSource . ' ' . $lastTouchMedium);
        } else {
            $last_lead_source = $lead_source;
        }
        
        /*----------------------------------------------------------------------------------*/

        if (!empty($contact)) {
            $contact_id = $contact['id'] ?? null;
            if ($contact_id) {
                // 1. Update existing contact's Last_Touch_Source
                $this->updateLastTouchSource('Contacts', $contact_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
                
                $this->createVisitLogsFromJourney($contact_id, 'contact', $visitLogPayload, $lead_from, true);
            }
            return;
        }

        // STEP 2: Check Lead by email/phone
        $leadInfo = $this->findLeadByEmailOrPhone($email, $phone, $access_token);
        if ($leadInfo['found']) {
            $lead_id = $leadInfo['id'];
            
            // ✅ ADDED THIS: Update source for existing Lead as well
            if(!empty($last_lead_source)) {
                $this->updateLastTouchSource('Leads', $lead_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
            }

            $this->createVisitLogsFromJourney($lead_id, 'lead', $visitLogPayload, $lead_from, true);
            return;
        }

        // STEP 3: New Lead

        if (!empty($utm_source) && !empty($utm_medium)) {
            $lead_source = $utm_source . '  ' . $utm_medium;
        } elseif (empty($utm_medium)) {
            $lead_source = $utm_source; // Fallback to source only if medium is empty
        }

        $leadPayload = [
            'First_Name'     => $entry->first_name,
            'Last_Name'      => $entry->last_name,
            'Phone'          => $phone,
            'Email'          => $email,
            'Company'        => '',
            'Lead_Status'    => 'Not Contacted',
            'Web_Source'     => $lead_from,
            'Lead_Source'    => $lead_source,
            'Last_Touch_Source' => $last_lead_source,
            'Utm_Source'     => $_COOKIE['utm_source'] ?? '',
            'Utm_Campaign'   => $_COOKIE['utm_campaign'] ?? '',
            'Utm_Medium'     => $_COOKIE['utm_medium'] ?? '',
            'Utm_Term'       => $_COOKIE['utm_term'] ?? '',
            'Google_Click_Identifier' => $_COOKIE['gclid'] ?? '',
            'GBRAID'       => $_COOKIE['gbraid'] ?? '',
            'WBRAID'       => $_COOKIE['wbraid'] ?? '',
            'msclkid'      => $_COOKIE['msclkid'] ?? '',
            'Website_Session_ID'      => $_COOKIE['wp_analytics_session'] ?? '',
            'Fbclid'         => $_COOKIE['fbclid'] ?? '',
            'Landing_Page_URL_1'     => $_COOKIE['landing_page'] ?? '',
            'Utm_Content'    => $_COOKIE['utm_content'] ?? '',
            'Description'    => $entry->cart_items ? 'Cart: ' . $entry->cart_items : '',
            'Which_Attachments_Are_you_Interested_In' => $entry->product_interest,
            'Machine_Brand'  => $entry->machine_brand,
            'Machine_Model'  => $entry->machine_model,
            'Quick_Coupler'  => $entry->quick_coupler,
            'Type_of_Quick_Coupler' => $entry->quick_coupler_type,
            'Which_Best_Describes_You' => $entry->application,
            'Special_Configurations' => $entry->special_config,
            'Created_Date'   => $created_date,
            'Owner'          => ["id" => $owner_id]
        ];

        // Push to Zoho
        $response = wp_remote_post(ZOHO_CRM_API_BASE_URL . "/Leads", [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type'  => 'application/json'
            ],
            'body'    => wp_json_encode(['data' => [$leadPayload]])
        ]);

        $message = '';

        if (!is_wp_error($response)) {
            $resp_body = json_decode(wp_remote_retrieve_body($response), true);
            $lead_id = $resp_body['data'][0]['details']['id'] ?? null;

            if (isset($resp_body['data'][0]['status']) && $resp_body['data'][0]['status'] === 'error') {
                $error_msg = $resp_body['data'][0]['message'];
                $field_name = $resp_body['data'][0]['details']['api_name'] ?? 'Unknown';
                
                // Log this to your WordPress debug.log so you can see it
                error_log("Zoho API Error: $error_msg on field $field_name");

                do_action('zoho_api_error_occured', $leadPayload, $resp_body); // Sent alert email

            } else {
                if ($lead_id) {
                    $message = "Lead created successfully! Lead ID: $lead_id";

                    // Log full utm_journey for new lead
                    $this->createVisitLogsFromJourney($lead_id, 'lead', $visitLogPayload, $lead_from, false);

                    // Update local table if exists
                    $table_name = $wpdb->prefix . 'custom_contact_information';
                    $wpdb->update(
                        $table_name,
                        [
                            'zoho_lead_created_at' => current_time('mysql'),
                            'lead_id'              => $lead_id
                        ],
                        ['id' => $entry->id]
                    );
                } else {
                    $message = $resp_body['message'] ?? "Lead created but ID missing";
                }
            }

        } else {
            $message = $response->get_error_message();
        }

        $this->insert_zoho_lead_log(
            $leadPayload,
            $response,
            $lead_from,
            $email,
            $phone,
            $message,
            'lead_generation'
        );
    }

    /**
     * Updates the Last_Touch_Source for any module and logs errors with specific context.
     */
    private function updateLastTouchSource($module, $record_id, $new_source, $access_token, $lead_from = 'Web Source', $email = 'N/A', $phone = 'N/A') {
        if (empty($new_source) || empty($record_id)) return;

        $updatePayload = [
            'data' => [
                [
                    'id'                => $record_id,
                    'Last_Touch_Source' => $new_source
                ]
            ]
        ];

        $response = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/{$module}", [
            'method'  => 'PUT',
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type'  => 'application/json'
            ],
            'body'    => wp_json_encode($updatePayload)
        ]);

        // Error Handling
        $is_error = false;
        $message  = "Last_Touch_Source updated successfully for {$module}";

        if (is_wp_error($response)) {
            $is_error = true;
            $message  = "WP Error: " . $response->get_error_message();
        } else {
            $resp_body = json_decode(wp_remote_retrieve_body($response), true);
            if (isset($resp_body['data'][0]['status']) && $resp_body['data'][0]['status'] === 'error') {
                $is_error = true;
                $message  = "Zoho Error: " . ($resp_body['data'][0]['message'] ?? 'Update failed');
            }
        }

        // Agar update fail hua toh log table mein entry karein
        if ($is_error) {
            $this->insert_zoho_lead_log(
                $updatePayload,
                $response,
                $lead_from . " (Update)",
                $email,
                $phone,
                $message,
                'update_source_failure'
            );
        }
    }

    public function createVisitLogsFromAbandonedCheckout($record_id, $record_type = 'lead', $entry, $commonPayload = [], $is_existing_record = false)
    {
        // 1. Validate Journey Data
        // Ensure we have a journey to process
        if (empty($entry->utm_journey)) {
            return;
        }

        $created_date = jma_get_created_date();
        
        // 2. Decode and Clean
        // Using stripslashes to handle any magic_quotes or DB escaping
        $journey = json_decode(stripslashes($entry->utm_journey), true);
        $log_from = $commonPayload['Web_Source'] ?? 'Abandoned Checkout';

        if (empty($journey) || !is_array($journey)) {
            return;
        }

        // 3. Prevent Duplicates
        // Fetch the very last source logged in Zoho for this specific Lead/Contact
        $last_logged_source = $this->get_latest_dialpad_utm($record_type, $record_id) ?? '';

        /*
        |--------------------------------------------------------------------------
        | RULE: Handle Existing vs New Records
        |--------------------------------------------------------------------------
        | New Record      => Process ALL journey entries (Full History)
        | Existing Record => Process ONLY the last entry (Last Touch)
        */
        $touches_to_log = [];

        if ($is_existing_record) {
            // Isolate the final element of the array
            $last_touch = end($journey);
            if ($last_touch) {
                $touches_to_log[] = $last_touch;
            }
        } else {
            // Use the entire array
            $touches_to_log = $journey;
        }

        // 4. Iterate and Transmit to Zoho
        foreach ($touches_to_log as $touch) {
            if (!is_array($touch)) continue;

            $source = $touch['utm_source'] ?? '';
            
            // Safety: Skip if the source is empty or identical to the most recent Zoho entry
            if (!$source || $source === $last_logged_source) {
                continue;
            }

            // 5. Build Final Visit Log Payload
            $log_payload = array_merge($commonPayload, [
                'Lead_Source'        => $source,
                'UTM_Source'         => $source,
                'UTM_Medium'         => $touch['utm_medium'] ?? '',
                'UTM_Campaign'       => $touch['utm_campaign'] ?? '',
                'UTM_Term'           => $touch['utm_term'] ?? '',
                'UTM_Content'        => $touch['utm_content'] ?? '',
                'FBclid'             => $touch['fbclid'] ?? '',
                'G_clid'             => $touch['gclid'] ?? '',
                'GBRAID'             => $touch['gbraid'] ?? '',
                'WBRAID'             => $touch['wbraid'] ?? '',
                'msclkid'             => $touch['msclkid'] ?? '',
                'Created_Date'       => $created_date,
                'Landing_Page_URL_1' => $touch['landing_page'] ?? '', 
            ]);

            // 6. Execute Zoho API Call
            if ($record_type === 'contact') {
                $log_response = $this->log_dialpad_entry_to_zoho($log_payload, null, $record_id);
            } else {
                $log_response = $this->log_dialpad_entry_to_zoho($log_payload, $record_id);
            }
            
            // Update the pointer to prevent duplicates if processing full journey
            $last_logged_source = $source;

            // 7. Internal Audit Logging
            $this->insert_zoho_lead_log(
                ['payload' => $log_payload],
                $log_response,
                $log_from,
                $commonPayload['Email'] ?? '',
                $commonPayload['Phone'] ?? '',
                "Visit Log Created ($record_type): $source",
                'checkout_attribution'
            );
        }
    }

    function create_zoho_lead_logs_table()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zoho_lead_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            log_type VARCHAR(50) NOT NULL DEFAULT 'lead_generation',
            email VARCHAR(255) NOT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            payload LONGTEXT NOT NULL,
            response LONGTEXT NOT NULL,
            lead_source VARCHAR(255) NOT NULL,
            message TEXT,
            created_time DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }


    /* ------------------ //  Lead Creation/Update & visit log generation (start) //------------------------ */

    // Lead/Contact handling from Contact Us.
    public function send_to_zoho_crm($entry, $form)
    {
        $access_token = $this->zoho_object->get_access_token();
        $email = rgar($entry, '3');
        $phone = rgar($entry, '4');
        $lead_from = 'Website Contact Form';
        $full_name = trim(rgar($entry, '1.3') . ' ' . rgar($entry, '1.6'));
        
        $utm_source = $_COOKIE['utm_source'] ?? '';
        $fbclid = $_COOKIE['fbclid'] ?? '';
        $owner_id = jma_get_owner_id($utm_source, $fbclid);
        $created_date = jma_get_created_date();
        
        // Common payloads of visit logs same user.
        $visitLogPayload = [
            'Name' => $full_name,
            'Email' => $email,
            'Phone' => $phone,
            'Website_Session_ID' => $_COOKIE['wp_analytics_session'] ?? '',
            'Created_Date' => $created_date,
            'UTM_Journey' => stripslashes($_COOKIE['utm_journey'] ?? ''),
            'Web_Source' => $lead_from,
            'Owner' => ["id" => $owner_id] 
        ];

        // Construct Lead_Source as "utm_source / utm_medium"
        $utm_medium = $_COOKIE['utm_medium'] ?? '';

        $lead_source = $utm_source;
        if (!empty($utm_source) && !empty($utm_medium)) {
            $lead_source = $utm_source . '  ' . $utm_medium;
        } elseif (empty($utm_medium)) {
            $lead_source = $utm_source; // Fallback to source only if medium is empty
        }

        // Fetch the journey
        $journey = $this->getUtmJourneyFromCookie();

        // Safety: Check if it's a valid array and not empty before using end()
        if (is_array($journey) && !empty($journey)) {
            $lastTouch = end($journey);
            $lastTouchSource = $lastTouch['utm_source'] ?? '';
            $lastTouchMedium = $lastTouch['utm_medium'] ?? '';
            $last_lead_source = trim($lastTouchSource . ' ' . $lastTouchMedium);
        } else {
            $last_lead_source = $lead_source;
        }

        // Step 1: Contact exists?
        $contact = $this->searchZohoRecord('Contacts', 'email', $email, $access_token);

        // 2️⃣ If not found, try phone
        if (empty($contact) && !empty($phone)) {
            $contact = $this->searchZohoRecord('Contacts', 'phone', $phone, $access_token);
        }

        if (!empty($contact)) {
            $contact_id = $contact['id'];
            
            // ✅ Update Last Touch Source
            if(!empty($last_lead_source)) {
                $this->updateLastTouchSource('Contacts', $contact_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
            }

            $this->createVisitLogsFromJourney($contact_id, 'contact', $visitLogPayload, $lead_from, true);
            return;
        }

        // Step 2: Lead exists?
        $leadInfo = $this->findLeadByEmailOrPhone($email, $phone, $access_token);
        if ($leadInfo['found']) {
            $lead_id = $leadInfo['id'];
            
            // ✅ Update Last Touch Source
            if(!empty($last_lead_source)) {
                $this->updateLastTouchSource('Leads', $lead_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
            }

            $this->createVisitLogsFromJourney($lead_id, 'lead', $visitLogPayload, $lead_from, true);
            return;
        }

        // Step 3: Create new lead
        $this->createNewLeadFromForm($entry, $visitLogPayload, $email, $phone, $access_token, $lead_source, $last_lead_source);

    }

    // Check if contact exists.
    public function contactExists($email, $access_token)
    {
        if (empty($email)) {
            return false;
        }

        $endpoint = ZOHO_CRM_API_BASE_URL . "/Contacts/search?email=" . urlencode($email);
        $response = wp_remote_get($endpoint, [
            'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token]
        ]);

        $body = !is_wp_error($response) ? json_decode(wp_remote_retrieve_body($response), true) : [];

        return !empty($body['data'][0]);
    }

    // check if lead exists using phone or email.
    public function findLeadByEmailOrPhone($email, $phone, $access_token)
    {
        $leadFound = false;
        $leadId = null;
        $existingUtm = '';

        // Email Search
        if (!empty($email)) {
            $lead = $this->searchZohoRecord('Leads', 'email', $email, $access_token);
            if ($lead) {
                $leadFound = true;
                $leadId = $lead['id'];
                $existingUtm = $lead['Utm_Source'] ?? '';
            }
        }

        // Phone Search if not found
        if (!$leadFound && !empty($phone)) {
            $lead = $this->searchZohoRecord('Leads', 'phone', $phone, $access_token);
            if ($lead) {
                $leadFound = true;
                $leadId = $lead['id'];
                $existingUtm = $lead['Utm_Source'] ?? '';
            }
        }

        return [
            'found' => $leadFound,
            'id' => $leadId,
            'existing_utm' => $existingUtm
        ];
    }

    // Search ZOHO Record.
    public function searchZohoRecord($module, $field, $value, $access_token)
    {
        $endpoint = ZOHO_CRM_API_BASE_URL . "/{$module}/search?{$field}=" . urlencode($value);
        $response = wp_remote_get($endpoint, [
            'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token]
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return $body['data'][0] ?? null;
    }
    
    public function handleExistingLead($leadId, $existingUtm, $logPayload)
    {
        $incomingUtm = $_COOKIE['utm_source'] ?? '';
        $lastTouch = end($this->getUtmJourneyFromCookie());
        $created_date = jma_get_created_date();

        // Exit if no last touch or utm_source is same
        if (empty($lastTouch) || !is_array($lastTouch)) {
            return;
        }

        $lastTouchSource = $lastTouch['utm_source'] ?? '';
        if (!$lastTouchSource || $lastTouchSource === $existingUtm) {
            return; // Don't log if no UTM change
        }

        // Build merged log
        $visitLogPayload = array_merge($logPayload, [
            'Lead_Source' => $lastTouchSource,
            'UTM_Source' => $lastTouchSource,
            'UTM_Medium' => $lastTouch['utm_medium'] ?? '',
            'UTM_Campaign' => $lastTouch['utm_campaign'] ?? '',
            'UTM_Term' => $lastTouch['utm_term'] ?? '',
            'UTM_Content' => $lastTouch['utm_content'] ?? '',
            'FBclid' => $lastTouch['fbclid'] ?? '',
            'G_clid' => $lastTouch['gclid'] ?? '',
            'GBRAID'       => $lastTouch['gbraid'] ?? '',
            'WBRAID'       => $lastTouch['wbraid'] ?? '',
            'msclkid'      => $lastTouch['msclkid'] ?? '',
            'Created_Date' => $created_date,
        ]);

        // Log visit
        $this->log_dialpad_entry_to_zoho($visitLogPayload, $leadId);

        // Save log summary
        $this->insert_zoho_lead_log(
            ['utm_journey_last_touch' => $lastTouch],
            null,
            'Website Contact Form',
            $logPayload['Email'],
            $logPayload['Phone'],
            "Lead found (UTM changed → Last Touch logged). ID: $leadId",
            'lead_generation'
        );
    }

    private function createNewLeadFromForm($entry, $visit_log_payload, $email, $phone, $access_token,$lead_source, $last_lead_source = '')
    {
        $lead_from = 'Website Contact Form';

        $utm_source = $_COOKIE['utm_source'] ?? '';
        $fbclid = $_COOKIE['fbclid'] ?? '';
        $owner_id = jma_get_owner_id($utm_source, $fbclid);
        $created_date = jma_get_created_date();

        // Agar $last_lead_source pass nahi hua (fallback), toh yahan calculate kar lein
        if (empty($last_lead_source)) {
            $utm_source = $_COOKIE['utm_source'] ?? '';
            $utm_medium = $_COOKIE['utm_medium'] ?? '';
            $journey = $this->getUtmJourneyFromCookie();

            if (is_array($journey) && !empty($journey)) {
                $lastTouch = end($journey);
                $last_lead_source = trim(($lastTouch['utm_source'] ?? '') . ' ' . ($lastTouch['utm_medium'] ?? ''));
            } else {
                $last_lead_source = trim($utm_source . ' ' . $utm_medium);
            }
        }

        $leadPayload = [
            'First_Name' => rgar($entry, '1.3'),
            'Last_Name' => rgar($entry, '1.6'),
            'Email' => $email,
            'Phone' => $phone,
            'Company' => rgar($entry, '5'),
            'Description' => rgar($entry, '11'),
            'Web_Source' => 'Website Contact Form',
            'Lead_Source' => $lead_source,
            'Last_Touch_Source' => $last_lead_source,
            'Utm_Source' => $_COOKIE['utm_source'] ?? '',
            'Utm_Campaign' => $_COOKIE['utm_campaign'] ?? '',
            'Utm_Medium' => $_COOKIE['utm_medium'] ?? '',
            'Utm_Term' => $_COOKIE['utm_term'] ?? '',
            'Google_Click_Identifier' => $_COOKIE['gclid'] ?? '',
            'GBRAID'       => $_COOKIE['gbraid'] ?? '',
            'WBRAID'       => $_COOKIE['wbraid'] ?? '',
            'msclkid'      => $_COOKIE['msclkid'] ?? '',
            'Website_Session_ID' => $_COOKIE['wp_analytics_session'] ?? '',
            'Fbclid' => $_COOKIE['fbclid'] ?? '',
            'Landing_Page_URL_1' => $_COOKIE['landing_page'] ?? '',
            'Utm_Content' => $_COOKIE['utm_content'] ?? '',
            'Created_Date' => $created_date,
            'Lead_Status' => 'Not Contacted',
            'Owner' => ["id" => $owner_id]
        ];

        $response = wp_remote_post(ZOHO_CRM_API_BASE_URL . "/Leads", [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode(['data' => [$leadPayload]])
        ]);

        if (!is_wp_error($response)) {
            $resp_body = json_decode(wp_remote_retrieve_body($response), true);
            
            if (isset($resp_body['data'][0]['status']) && $resp_body['data'][0]['status'] === 'error') {
                $error_msg = $resp_body['data'][0]['message'];
                $field_name = $resp_body['data'][0]['details']['api_name'] ?? 'Unknown';
                
                // Log this to your WordPress debug.log so you can see it
                error_log("Zoho API Error: $error_msg on field $field_name");
                
                do_action('zoho_api_error_occured', $leadPayload, $resp_body); // Sent alert email
                
            } else {
                
                $lead_id = $resp_body['data'][0]['details']['id'] ?? null;
                $message = $lead_id
                ? "Lead created successfully! Lead ID: $lead_id"
                : "Lead created but no ID returned";
                
                // Create visit logs in the ZOHO CRM for the lead.
                $this->createVisitLogsFromJourney($lead_id, 'lead', $visit_log_payload, $lead_from);
            }

                
        } else {
            $message = $response->get_error_message();
        }
            
        $this->insert_zoho_lead_log(
            $leadPayload,
            $response,
            $lead_from,
            $email,
            $phone,
            $message,
            'lead_generation'
        );
    }

     public function getUtmJourneyFromCookie(): array
    {
        if (empty($_COOKIE['utm_journey'])) {
            return [];
        }

        // 1. Get the raw cookie
        $raw = $_COOKIE['utm_journey'];

        // 2. IMPORTANT: Do not use stripslashes() first. 
        // Try to decode exactly as it is.
        $journey = json_decode($raw, true);

        // 3. If that fails, it's likely a slash/encoding mismatch.
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Try decoding after one round of stripslashes
            $journey = json_decode(stripslashes($raw), true);
        }

        // 4. Final safety check: if still nothing, try cleaning the URL-encoded leftovers
        if (json_last_error() !== JSON_ERROR_NONE) {
            $journey = json_decode(urldecode($raw), true);
        }

        return is_array($journey) ? $journey : [];
    }

    public function createVisitLogsFromJourney($record_id, $record_type = 'lead', $commonVisitLogPayload = [],$log_from = '', $is_existing_record = false) {

        $email = $commonVisitLogPayload['Email'] ?? '';
        $phone = $commonVisitLogPayload['Phone'] ?? '';
        $journey = $this->getUtmJourneyFromCookie();
        $created_date = jma_get_created_date();
        
        if (empty($journey)) {
            $payload = ['record_id' => $record_id, 'record_type' => $record_type, 'utm_journey' => $journey, 'cookies' => $_COOKIE,'commonVisitLogPayload' => $commonVisitLogPayload];
            $message = 'utm_journey is empty, see the total cookies captured in payload for more details!';
            $this->insert_zoho_lead_log($payload, $response, $log_from, $email, $phone, $message, 'lead_generation');
            return;
        }

        // Get last logged UTM source from Zoho (string)
        $last_logged_source = $this->get_latest_dialpad_utm($record_type, $record_id) ?? '';

        /*
        |--------------------------------------------------------------------------
        | CASE 1: EXISTING LEAD / CONTACT
        | → Log ONLY last touch if different
        |--------------------------------------------------------------------------
        */
        if ($is_existing_record) {
            $last_touch = end($journey);
            if (!is_array($last_touch)) {
                return;
            }

            $source = $last_touch['utm_source'] ?? '';
            if (!$source || $source === $last_logged_source) {
                $message = "skipped visit log creation because last recorded visit log was either same with current last touch in cookie or last_touch in cookie is empty, see the payload for more detail.";
                $payload = ['record_id' => $record_id, 'record_type' => $record_type, 'last_logged_source' => $last_logged_source, 'utm_journey' => $journey, 'commonVisitLogPayload' => $commonVisitLogPayload];
                $response = [];
                $this->insert_zoho_lead_log($payload, $response, $log_from, $email, $phone, $message, 'lead_generation');
                return; // Same UTM → no log
            }

            $log_payload = array_merge($commonVisitLogPayload, [
                'Lead_Source'  => $source,
                'UTM_Source'   => $source,
                'Landing_Page_URL_1' => $last_touch['landing_page'] ?? '',
                'UTM_Medium'   => $last_touch['utm_medium'] ?? '',
                'UTM_Campaign' => $last_touch['utm_campaign'] ?? '',
                'UTM_Term'     => $last_touch['utm_term'] ?? '',
                'UTM_Content'  => $last_touch['utm_content'] ?? '',
                'FBclid'       => $last_touch['fbclid'] ?? '',
                'G_clid'       => $last_touch['gclid'] ?? '',
                'GBRAID'       => $last_touch['gbraid'] ?? '',
                'WBRAID'       => $last_touch['wbraid'] ?? '',
                'msclkid'      => $last_touch['msclkid'] ?? '',
                'Created_Date' => $created_date,
            ]);

            if ($record_type === 'contact') {
                $log_response = $this->log_dialpad_entry_to_zoho($log_payload, null, $record_id);
            } else {
                $log_response = $this->log_dialpad_entry_to_zoho($log_payload, $record_id);
            }

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | CASE 2: NEW LEAD / CONTACT
        | → Log FULL journey
        |--------------------------------------------------------------------------
        */
        foreach ($journey as $touch) {
            $source = $touch['utm_source'] ?? '';
            if (!$source || $source === $last_logged_source) {
                continue;
            }

            $log_payload = array_merge($commonVisitLogPayload, [
                'Lead_Source'  => $source,
                'UTM_Source'   => $source,
                'Landing_Page_URL_1' => $touch['landing_page'] ?? '',
                'UTM_Medium'   => $touch['utm_medium'] ?? '',
                'UTM_Campaign' => $touch['utm_campaign'] ?? '',
                'UTM_Term'     => $touch['utm_term'] ?? '',
                'UTM_Content'  => $touch['utm_content'] ?? '',
                'FBclid'       => $touch['fbclid'] ?? '',
                'GBRAID'       => $touch['gbraid'] ?? '',
                'WBRAID'       => $touch['wbraid'] ?? '',
                'msclkid'      => $touch['msclkid'] ?? '',
                'G_clid'       => $touch['gclid'] ?? '',
                'Created_Date' => $created_date,
            ]);

            if ($record_type === 'contact') {
                $log_response = $this->log_dialpad_entry_to_zoho($log_payload, null, $record_id);
            } else {
                $log_response = $this->log_dialpad_entry_to_zoho($log_payload, $record_id);
            }

            $last_logged_source = $source;
        }
    }

    public function jma_convert_the_lead_to_contact_on_zoho_crm($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $access_token = $this->zoho_object->get_access_token();
        $email        = $order->get_billing_email();
        $phone        = $order->get_billing_phone();
        $lead_from    = 'Website Purchase';

        $utm_source = $_COOKIE['utm_source'] ?? '';
        $fbclid = $_COOKIE['fbclid'] ?? '';
        $owner_id = jma_get_owner_id($utm_source, $fbclid);
        $created_date = jma_get_created_date();

        // Prepare common visit log base
        $visitLogPayload = [
            'Name'               => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
            'Email'              => $email,
            'Phone'              => $phone,
            'Website_Session_ID' => $_COOKIE['wp_analytics_session'] ?? '',
            'Created_Date'       => $created_date,
            'UTM_Journey'        => stripslashes($_COOKIE['utm_journey'] ?? ''),
            'Web_Source'         => $lead_from,
            'Owner'              => ["id" => $owner_id]
        ];

        $incomingUtm = $_COOKIE['utm_source'] ?? '';

        /*----- Calculate Last Touch Source (Start) -----*/
        $utm_source = $_COOKIE['utm_source'] ?? '';
        $utm_medium = $_COOKIE['utm_medium'] ?? '';
        $journey = $this->getUtmJourneyFromCookie();

        if (is_array($journey) && !empty($journey)) {
            $lastTouch = end($journey);
            $last_lead_source = trim(($lastTouch['utm_source'] ?? '') . ' ' . ($lastTouch['utm_medium'] ?? ''));
        } else {
            $last_lead_source = trim($utm_source . ' ' . $utm_medium);
        }
        /*----- Calculate Last Touch Source (End) -----*/
        
        /**
         * STEP 1: Existing Contact?
         */
        $contact = $this->searchZohoRecord('Contacts', 'email', $email, $access_token);


        // 2️⃣ If not found, try phone
        if (empty($contact) && !empty($phone)) {
            $contact = $this->searchZohoRecord('Contacts', 'phone', $phone, $access_token);
        }

        if (!empty($contact)) {
            
            $contact_id = $contact['id'] ?? null;

            if ($contact_id) {

                // ✅ Update source for existing contact
                if(!empty($last_lead_source)) {
                    $this->updateLastTouchSource('Contacts', $contact_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
                }

                // Log only the last touch if it’s different
                $this->createVisitLogsFromJourney($contact_id, 'contact', $visitLogPayload, $lead_from, true);
            }

            return;
        }

        /**
         * STEP 2 & 3: Find existing Lead (email or phone)
         */
        $leadInfo = $this->findLeadByEmailOrPhone($email, $phone, $access_token);
        if ($leadInfo['found'] && !empty($leadInfo['id'])) 
        {
            $lead_id = $leadInfo['id'];

            // ✅ IMPORTANT: Update Lead's Last Touch Source BEFORE conversion
            if(!empty($last_lead_source)) {
                $this->updateLastTouchSource('Leads', $lead_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
            }

            update_post_meta($order_id, '_zoho_lead_id', $lead_id);

            // Convert Lead → Contact
            $convert_payload = [
                'data' => [[
                    'overwrite'                 => true,
                    'notify_lead_owner'         => false,
                    'notify_new_entity_owner'   => false,
                ]]
            ];

            $endpoint = ZOHO_CRM_API_BASE_URL . "/Leads/{$lead_id}/actions/convert";
            $convert_response = wp_remote_post($endpoint, [
                'headers' => [
                    'Authorization' => "Zoho-oauthtoken {$access_token}",
                    'Content-Type'  => 'application/json'
                ],
                'body' => json_encode($convert_payload)
            ]);

            if (!is_wp_error($convert_response)) {
                $convert_body = json_decode(wp_remote_retrieve_body($convert_response), true);

                $contact_id = $convert_body['data'][0]['details']['Contacts']['id'] ?? null;
                if ($contact_id) {
                    update_post_meta($order_id, '_zoho_contact_id', $contact_id);

                    // Update Contact with order address info
                    $this->updateConvertedContactWithOrder($contact_id, $order, $lead_from, $email, $phone, $leadInfo);

                    // Log last touch visit if changed
                    $this->createVisitLogsFromJourney($contact_id, 'contact', $visitLogPayload, $lead_from, true);

                    // Audit log
                    $this->insert_zoho_lead_log(
                        $convert_payload,
                        $convert_response,
                        $lead_from,
                        $email,
                        $phone,
                        "Lead converted to Contact",
                        'lead_conversion'
                    );
                    return;
                }
            }
        }

        /**
         * STEP 4: No Lead found — Create Contact directly
         */
        $this->create_the_contact_on_zoho_crm($order);
    }

    public function updateConvertedContactWithOrder($contact_id, $order, $lead_from, $email, $phone, $leadData)
    {
        $access_token = $this->zoho_object->get_access_token();

        $update_contact_data = [
            'id'                => $contact_id,
            'Mailing_Street'    => $order->get_shipping_address_1(),
            'Account_Name'      => $order->get_shipping_company(),
            'Mailing_City'      => $order->get_shipping_city(),
            'Mailing_State'     => $order->get_shipping_state(),
            'Mailing_Zip'       => $order->get_shipping_postcode(),
            'Mailing_Country'   => $order->get_shipping_country(),
            'Other_Street'      => $order->get_billing_address_1(),
            'Other_City'        => $order->get_billing_city(),
            'Other_State'       => $order->get_billing_state(),
            'Other_Zip'         => $order->get_billing_postcode(),
            'Other_Country'     => $order->get_billing_country()
        ];

        // Only update fields if missing
        if (empty($leadData['First_Name']) && $order->get_billing_first_name()) {
            $update_contact_data['First_Name'] = $order->get_billing_first_name();
        }
        if (empty($leadData['Last_Name']) && $order->get_billing_last_name()) {
            $update_contact_data['Last_Name'] = $order->get_billing_last_name();
        }
        if (empty($leadData['Email']) && $email) {
            $update_contact_data['Email'] = $email;
        }
        if (empty($leadData['Phone']) && $phone) {
            $update_contact_data['Phone'] = $phone;
        }

        $contact_update_payload = ['data' => [$update_contact_data]];
        $endpoint = ZOHO_CRM_API_BASE_URL . "/Contacts";
        $contact_update_response = wp_remote_request($endpoint, [
            'method'  => 'PUT',
            'headers' => [
                'Authorization' => "Zoho-oauthtoken {$access_token}",
                'Content-Type'  => 'application/json'
            ],
            'body' => wp_json_encode($contact_update_payload)
        ]);

        $this->insert_zoho_lead_log(
            $contact_update_payload,
            $contact_update_response,
            'Website Purchase',
            $email,
            $phone,
            "Contact updated after conversion",
            'contact_updated'
        );
    }

    public function create_the_contact_on_zoho_crm($order)
    {
        $order_id    = $order->get_id();
        $lead_from   = 'Website Purchase';
        $email       = $order->get_billing_email();
        $first_name  = $order->get_billing_first_name();
        $last_name   = $order->get_billing_last_name();
        $phone       = $order->get_billing_phone();
        $access_token = $this->zoho_object->get_access_token();

        /*----- Calculate Lead Source & Last Touch (Start) -----*/
        $utm_source = $_COOKIE['utm_source'] ?? '';
        $utm_medium = $_COOKIE['utm_medium'] ?? '';
        
        // Construct Lead_Source
        $lead_source = trim($utm_source . ' ' . $utm_medium);
        $created_date = jma_get_created_date();
        $owner_id = jma_get_owner_id($utm_source, $_COOKIE['fbclid'] ?? '');

        $journey = $this->getUtmJourneyFromCookie();
        if (is_array($journey) && !empty($journey)) {
            $lastTouch = end($journey);
            $last_lead_source = trim(($lastTouch['utm_source'] ?? '') . ' ' . ($lastTouch['utm_medium'] ?? ''));
        } else {
            $last_lead_source = $lead_source;
        }
        /*----- Calculate Lead Source & Last Touch (End) -----*/

        $existing_contact_id = get_post_meta($order_id, '_zoho_contact_id', true);
        if ($existing_contact_id) {

            // ✅ Update Last Touch Source for existing contact
            if(!empty($last_lead_source)) {
                $this->updateLastTouchSource('Contacts', $existing_contact_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
            }

            // Log last touch if changed
            $this->createVisitLogsFromJourney($existing_contact_id, 'contact', [
                'Name' => trim("$first_name $last_name"),
                'Email'=> $email,
                'Phone'=> $phone,
                'Website_Session_ID'=> $_COOKIE['wp_analytics_session'] ?? '',
                'Created_Date'=> $created_date,
                'UTM_Journey'=> stripslashes($_COOKIE['utm_journey'] ?? ''),
                'Web_Source'=> $lead_from,
                'Owner'=> ["id" => $owner_id]
            ], $lead_from, true);

            return;
        }

        // Construct Lead_Source as "utm_source / utm_medium"
        $utm_source = $_COOKIE['utm_source'] ?? '';
        $utm_medium = $_COOKIE['utm_medium'] ?? '';

        $lead_source = $utm_source;
        if (!empty($utm_source) && !empty($utm_medium)) {
            $lead_source = $utm_source . '  ' . $utm_medium;
        } elseif (empty($utm_medium)) {
            $lead_source = $utm_source; // Fallback to source only if medium is empty
        }

        // Fetch the journey
        $journey = $this->getUtmJourneyFromCookie();

        // Safety: Check if it's a valid array and not empty before using end()
        if (is_array($journey) && !empty($journey)) {
            $lastTouch = end($journey);
            $lastTouchSource = $lastTouch['utm_source'] ?? '';
            $lastTouchMedium = $lastTouch['utm_medium'] ?? '';
            $last_lead_source = trim($lastTouchSource . ' ' . $lastTouchMedium);
        } else {
            $last_lead_source = $lead_source;
        }

        $zoho_data = [
            'First_Name' => $first_name,
            'Last_Name'  => $last_name,
            'Email'      => $email,
            'Phone'      => $phone,
            'Mailing_Street' => $order->get_shipping_address_1(),
            'Mailing_City'   => $order->get_shipping_city(),
            'Mailing_State'  => $order->get_shipping_state(),
            'Mailing_Zip'    => $order->get_shipping_postcode(),
            'Mailing_Country'=> $order->get_shipping_country(),
            'Shipping_Street'=> $order->get_billing_address_1(),
            'Shipping_City'  => $order->get_billing_city(),
            'Shipping_State' => $order->get_billing_state(),
            'Shipping_Zip_Code' => $order->get_billing_postcode(),
            'Shipping_Country'  => $order->get_billing_country(),
            'Web_Source' => $lead_from,
            'Lead_Source'=> $lead_source,
            'Last_Touch_Source' => $last_lead_source,
            'UTM_Source'=> $_COOKIE['utm_source'] ?? '',
            'UTM_Campaign'=> $_COOKIE['utm_campaign'] ?? '',
            'Utm_Medium'=> $_COOKIE['utm_medium'] ?? '',
            'Utm_Term'=> $_COOKIE['utm_term'] ?? '',
            'Google_Click_ID' => $_COOKIE['gclid'] ?? '',
            'FBCLID'=> $_COOKIE['fbclid'] ?? '',
            'GBRAID'       => $_COOKIE['gbraid'] ?? '',
            'WBRAID'       => $_COOKIE['wbraid'] ?? '',
            'msclkid'      => $_COOKIE['msclkid'] ?? '',
            'Landing_Page_URL_1'=> $_COOKIE['landing_page'] ?? '',
            'Utm_Content'=> $_COOKIE['utm_content'] ?? '',
            'Website_Session_ID'=> $_COOKIE['wp_analytics_session'] ?? '',
            'Created_Date'=> $created_date,
            'Owner'=> ['id'=>$owner_id]
        ];

        $endpoint = ZOHO_CRM_API_BASE_URL . "/Contacts";
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => "Zoho-oauthtoken {$access_token}",
                'Content-Type'  => 'application/json'
            ],
            'body' => wp_json_encode(['data'=>[$zoho_data]])
        ]);

        if (!is_wp_error($response)) {
            $body_resp = json_decode(wp_remote_retrieve_body($response), true);
          
            if (isset($body_resp['data'][0]['status']) && $body_resp['data'][0]['status'] === 'error') {
                $message = $body_resp['data'][0]['message'];
                $field_name = $body_resp['data'][0]['details']['api_name'] ?? 'Unknown';
                
                // Log this to your WordPress debug.log so you can see it
                error_log("Zoho API Error: $message on field $field_name");
                
                do_action('zoho_api_error_occured', $zoho_data, $body_resp); // Send alert email
                
            } else {
                $contact_id = $body_resp['data'][0]['details']['id'] ?? null;
                if ($contact_id) {
                    update_post_meta($order_id, '_zoho_contact_id', $contact_id);

                    // Log full utm_journey for new contact
                    $this->createVisitLogsFromJourney($contact_id, 'contact', [
                        'Name'=> trim("$first_name $last_name"),
                        'Email'=> $email,
                        'Phone'=> $phone,
                        'Website_Session_ID'=> $_COOKIE['wp_analytics_session'] ?? '',
                        'UTM_Journey'=> stripslashes($_COOKIE['utm_journey'] ?? ''),
                        'Web_Source'=> $lead_from,
                        'Owner'=> ["id"=>$owner_id]
                    ], $lead_from, false);
                }
            }
        }

        $this->insert_zoho_lead_log(
            $zoho_data,
            $response,
            $lead_from,
            $email,
            $phone,
            $contact_id ? "New contact created" : "Contact creation failed",
            'contact_creation'
        );
    }

    public function send_lead_to_zoho($entry)
    {
        global $wpdb;
        $lead_from = 'Abandoned Checkout';
        $email     = $entry->email;
        $phone     = $entry->phone_number;

        $utm_source = $entry->utm_source ?? '';
        $fbclid = $entry->fbclid ?? '';
        $created_date = jma_get_created_date();
        $owner_id = jma_get_owner_id($utm_source, $fbclid);

        $full_name = trim($entry->first_name . ' ' . $entry->last_name);
        $visitLogPayload = [
            'Name'                => $full_name,
            'Email'               => $email,
            'Phone'               => $phone,
            'Website_Session_ID'  => $entry->wp_analytics_session ?? '',
            'Created_Date'        => $created_date,
            'UTM_Journey'         => isset($entry->utm_journey) ? stripslashes($entry->utm_journey) : '',
            'Web_Source'          => $lead_from,
            'Owner'               => ["id" => $owner_id],
        ];

        $access_token = $this->zoho_object->get_access_token();

        /*----- Lead Source & last touch source (start) ------*/

         // Construct Lead_Source as "utm_source / utm_medium"
        $utm_medium = $entry->utm_medium ?? ''; 

        $lead_source = $utm_source;
        if (!empty($utm_source) && !empty($utm_medium)) {
            $lead_source = $utm_source . '  ' . $utm_medium;
        } elseif (empty($utm_medium)) {
            $lead_source = $utm_source; // Fallback to source only if medium is empty
        }

        $journey = [];
        if (!empty($entry->utm_journey)) {
            // Using stripslashes to handle any magic_quotes or DB escaping
            $journey = json_decode(stripslashes($entry->utm_journey), true);
        }

        // Safety: Check if it's a valid array and not empty before using end()
        if (is_array($journey) && !empty($journey)) {
            $lastTouch = end($journey);
            $lastTouchSource = $lastTouch['utm_source'] ?? '';
            $lastTouchMedium = $lastTouch['utm_medium'] ?? '';
            $last_lead_source = trim($lastTouchSource . ' ' . $lastTouchMedium);
        } else {
            $last_lead_source = $lead_source;
        }

        /*----- Lead Source & last touch source (end) ------*/

        // STEP 1: Contact exists?
        $contact = $this->searchZohoRecord('Contacts', 'email', $email, $access_token);

        // 2️⃣ If not found, try phone
        if (empty($contact) && !empty($phone)) {
            $contact = $this->searchZohoRecord('Contacts', 'phone', $phone, $access_token);
        }

        if (!empty($contact)) {
            $contact_id = $contact['id'] ?? null;
            if ($contact_id) {

                // ✅ Update Last Touch Source for existing Contact
                if(!empty($last_lead_source)) {
                    $this->updateLastTouchSource('Contacts', $contact_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
                }

                $this->createVisitLogsFromAbandonedCheckout($contact_id, 'contact', $entry ,$visitLogPayload, true);

                // Update local table if exists
                $table_name = $wpdb->prefix . 'custom_contact_information';
                $wpdb->update(
                    $table_name,
                    [
                        'zoho_lead_created_at' => current_time('mysql'),
                        'lead_id'              => $contact_id
                    ],
                    ['id' => $entry->id]
                );
            }

            return; // Contact handled
        }

        // STEP 2: Lead exists?
        $leadInfo = $this->findLeadByEmailOrPhone($email, $phone, $access_token);

        if ($leadInfo['found']) {
            $lead_id = $leadInfo['id'];

            // ✅ Update Last Touch Source for existing Lead
            if(!empty($last_lead_source)) {
                $this->updateLastTouchSource('Leads', $lead_id, $last_lead_source, $access_token, $lead_from, $email, $phone);
            }

            $this->createVisitLogsFromAbandonedCheckout($lead_id, 'lead', $entry ,$visitLogPayload, true);

            // Update local table if exists
            $table_name = $wpdb->prefix . 'custom_contact_information';
            $wpdb->update(
                $table_name,
                [
                    'zoho_lead_created_at' => current_time('mysql'),
                    'lead_id'              => $lead_id
                ],
                ['id' => $entry->id]
            );

            return; // Lead handled
        }

        // STEP 3: New Lead
        $leadPayload = [
            'First_Name'   => $entry->first_name,
            'Last_Name'    => $entry->last_name,
            'Phone'        => $phone,
            'Email'        => $email,
            'Lead_Status'  => 'Not Contacted',
            'Web_Source'   => $lead_from,
            'Lead_Source'  => $lead_source ?? '',
            'Last_Touch_Source' => $last_lead_source,
            'Utm_Source'   => $entry->utm_source ?? '',
            'Utm_Campaign' => $entry->utm_campaign ?? '',
            'Utm_Medium'   => $entry->utm_medium ?? '',
            'Utm_Term'     => $entry->utm_term ?? '',
            'Google_Click_Identifier' => $entry->gclid ?? '',
            'GBRAID'       => $entry->gbraid ?? '',
            'WBRAID'       => $entry->wbraid ?? '',
            'msclkid'      => $entry->msclkid ?? '',
            'Fbclid'       => $entry->fbclid ?? '',
            'Landing_Page_URL_1' => $entry->landing_page ?? '',
            'Utm_Content'  => $entry->utm_content ?? '',
            'Website_Session_ID' => $entry->wp_analytics_session ?? '',
            'Description'  => $entry->cart_items ? 'Cart: ' . $entry->cart_items : '',
            'Created_Date' => $created_date,
            'Owner'        => ["id" => $owner_id],
        ];

        $response = wp_remote_post(ZOHO_CRM_API_BASE_URL . "/Leads", [
            'headers' => [
                'Authorization' => "Zoho-oauthtoken $access_token",
                'Content-Type'  => 'application/json',
            ],
            'body' => wp_json_encode(['data' => [$leadPayload]])
        ]);

        $message = '';
        $new_lead_id = null;

        if (!is_wp_error($response)) {
            $body_resp = json_decode(wp_remote_retrieve_body($response), true);
            $new_lead_id = $body_resp['data'][0]['details']['id'] ?? null;

            if (isset($body_resp['data'][0]['status']) && $body_resp['data'][0]['status'] === 'error') {
                $message = $body_resp['data'][0]['message'];
                $field_name = $body_resp['data'][0]['details']['api_name'] ?? 'Unknown';
                
                // Log this to your WordPress debug.log so you can see it
                error_log("Zoho API Error: $message on field $field_name");

                do_action('zoho_api_error_occured', $leadPayload, $body_resp); // Sent alert email
                
            } else {

                if ($new_lead_id) {
                    $message = "Lead created successfully! Lead ID: $new_lead_id";

                    // Log full utm_journey for new lead
                    $this->createVisitLogsFromAbandonedCheckout($new_lead_id, 'lead', $entry ,$visitLogPayload);

                    // Update local table
                    $wpdb->update(
                        $wpdb->prefix . 'custom_contact_information',
                        [
                            'zoho_lead_created_at' => current_time('mysql'),
                            'lead_id'              => $new_lead_id
                        ],
                        ['id' => $entry->id]
                    );
                } else {
                    $message = "Lead created but no ID returned";
                }
            }
            
        } else {
            $message = $response->get_error_message();
        }

        // Save audit log
        $this->insert_zoho_lead_log(
            ['lead_payload' => $leadPayload, 'visitLogPayload' => $visitLogPayload],
            $response,
            $lead_from,
            $email,
            $phone,
            $message,
            'lead_generation'
        );
    }

    /* -------------------- // Lead Creation/Update & visit log generation (End) //--------------------------- */



    function insert_zoho_lead_log($payload, $response, $lead_source, $email = '', $phone = '', $message = '', $log_type = 'lead_generation')
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zoho_lead_logs';

        $wpdb->insert(
            $table_name,
            [
                'log_type' => sanitize_text_field($log_type),
                'email' => sanitize_email($email),
                'phone' => sanitize_text_field($phone),
                'payload' => wp_json_encode($payload),
                'response' => wp_json_encode($response),
                'lead_source' => sanitize_text_field($lead_source),
                'message' => sanitize_textarea_field($message),
                'created_time' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
    }
} // Class ends
function ck_zoho_crm_object()
{
    return ZohoCrm::get_instance();
}
ck_zoho_crm_object();
