<?php 

class Zoho_Inventory_Integrity_Checker {

    public $zoho_object;
    public $organization_id;
    private $alert_emails = ['shoaib.codingkart@gmail.com', 'sali@jmaattachment.com', 'abhinav@codingkart.com'];

    public function __construct() {
        $this->zoho_object = ck_zoho_api_integration();
        $this->organization_id = $this->zoho_object->organization_id;
        $this->hooks();
    }   

    public function hooks() {
        add_action('wp_dashboard_setup', [$this, 'jma_zoho_integrity_dashboard_widget']);
        add_action('admin_init', [$this, 'setup_midnight_schedules']);
        add_action('admin_menu', [$this, 'register_reconciliation_page']);

        add_action('jma_daily_global_count_sync', [$this, 'run_global_count_audit']);
        add_action('jma_bi_daily_deep_integrity_sync', [$this, 'run_deep_integrity_audit']);
        add_action('jma_process_integrity_item_batch', [$this, 'process_item_batch'], 10, 1);

        add_action('admin_post_jma_manual_deep_audit', [$this, 'handle_manual_deep_audit']);
    }

    public function handle_manual_deep_audit() {
        if (!current_user_can('manage_options')) return;
        check_admin_referer('jma_manual_audit_action');
        $this->execute_deep_audit_start();
        wp_redirect(admin_url('index.php?jma_audit_started=1'));
        exit;
    }

    private function execute_deep_audit_start() {
        try {
            $terms = get_terms(['taxonomy' => 'attachment-category', 'hide_empty' => false]);
            foreach($terms as $term) { update_term_meta($term->term_id, '_zoho_integrity_count', 0); }
            delete_option('jma_integrity_sku_map');
            delete_option('jma_integrity_master_zoho_skus');
            as_schedule_single_action(time(), 'jma_process_integrity_item_batch', ['page' => 1], 'zoho-integrity');
        } catch (Exception $e) { 
            $this->send_error_alert('execute_deep_audit_start', $e->getMessage()); 
        }
    }

    private function send_error_alert($function_name, $error_message) {
        $subject = "[Technical Error] Zoho Integrity Audit Failed";
        $body = "An exception occurred during the audit.\n\nFunction: $function_name\nError: $error_message\nSite: " . get_site_url();
        wp_mail($this->alert_emails, $subject, $body);
    }

    public function register_reconciliation_page() {
        add_submenu_page('edit.php?post_type=product', 'Inventory Reconciliation', 'Inventory Reconciliation', 'manage_options', 'zoho-reconciliation', [$this, 'render_reconciliation_page']);
    }

    public function setup_midnight_schedules() {
        if (!function_exists('as_next_scheduled_action')) return;
        if (!as_next_scheduled_action('jma_daily_global_count_sync')) {
            as_schedule_recurring_action(strtotime('tomorrow 2:00 am'), DAY_IN_SECONDS, 'jma_daily_global_count_sync', [], 'zoho-integrity');
        }
        $chosen_day = get_option('jma_integrity_audit_day', 'Sunday'); 
        if (!as_next_scheduled_action('jma_bi_daily_deep_integrity_sync')) {
            $next_run = strtotime("next $chosen_day 2:05 am");
            as_schedule_recurring_action($next_run, WEEK_IN_SECONDS, 'jma_bi_daily_deep_integrity_sync', [], 'zoho-integrity');
        }
    }

    public function run_global_count_audit() {
        try {
            $all_items = $this->get_zoho_count_by_view(5113832000009723003); 
            $no_cat    = $this->get_zoho_count_by_view(5113832000009723011); 
            $zoho_total = $all_items - $no_cat;
            update_option('jma_integrity_global_zoho', $zoho_total);
            update_option('jma_integrity_last_run', current_time('mysql'));
        } catch (Exception $e) { $this->send_error_alert('run_global_count_audit', $e->getMessage()); }
    }

    public function run_deep_integrity_audit() {
        if (get_option('jma_integrity_deep_audit_enabled', 'no') !== 'yes') return;
        $this->execute_deep_audit_start();
    }

    public function process_item_batch($page = 1) {
        try {
            @set_time_limit(300);
            $access_token = $this->zoho_object->get_access_token();
            $url = add_query_arg(['organization_id' => $this->organization_id, 'customview_id' => 5113832000009723003, 'page' => $page, 'per_page' => 50], 'https://www.zohoapis.com/inventory/v1/items');
            $response = wp_remote_get($url, ['headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token], 'timeout' => 30]);

            if (is_wp_error($response)) throw new Exception($response->get_error_message());
            $data = json_decode(wp_remote_retrieve_body($response), true);
            $items = $data['items'] ?? [];

            if (!empty($items)) {
                $sku_map = get_option('jma_integrity_sku_map', []);
                $master_skus = get_option('jma_integrity_master_zoho_skus', []);

                foreach ($items as $batch_item) {
                    $sku = isset($batch_item['sku']) ? trim($batch_item['sku']) : '';
                    if (empty($sku)) continue;
                    $full_resp = $this->zoho_object->ck_get_the_item_detail($batch_item['item_id']);
                    usleep(50000); 

                    if (!$full_resp['status']) continue;
                    $item = $full_resp['detail'];
                    $cat_name = $item['category_name'] ?? '';

                    if (empty($cat_name)) continue;
                    if (!in_array($sku, $master_skus)) $master_skus[] = $sku;

                    $attachment_types = [];
                    if (!empty($item['custom_fields'])) {
                        foreach ($item['custom_fields'] as $cf) {
                            if ($cf['api_name'] === 'cf_attachment_types') { $attachment_types = (array)$cf['value']; break; }
                        }
                    }

                    foreach ($attachment_types as $type) {
                        $type_clean = str_replace(' Attachment', '', $type);
                        $composite_name = $type_clean . ' ' . $cat_name;
                        $term = get_term_by('name', $composite_name, 'attachment-category');
                        if ($term) {
                            $this->increment_term_and_parents($term->term_id);
                            if (!isset($sku_map[$composite_name])) $sku_map[$composite_name] = [];
                            if (!in_array($sku, $sku_map[$composite_name])) $sku_map[$composite_name][] = $sku;
                        }
                    }
                }
                update_option('jma_integrity_master_zoho_skus', array_values(array_unique(array_filter($master_skus))));
                update_option('jma_integrity_sku_map', $sku_map);
                update_option('jma_integrity_last_processed_page', ['last_processed_page' => $page, 'timestamp' => current_time('mysql')]);

                if ($data['page_context']['has_more_page'] ?? false) {
                    as_schedule_single_action(time() + 5, 'jma_process_integrity_item_batch', ['page' => $page + 1], 'zoho-integrity');
                } else { $this->finalize_tier4_audit(); }
            }
        } catch (Exception $e) { $this->send_error_alert("process_item_batch P$page", $e->getMessage()); }
    }

    private function increment_term_and_parents($term_id) {
        $current = (int) get_term_meta($term_id, '_zoho_integrity_count', true);
        update_term_meta($term_id, '_zoho_integrity_count', $current + 1);
        $term = get_term($term_id, 'attachment-category');
        if ($term && $term->parent != 0) $this->increment_term_and_parents($term->parent);
    }

    private function finalize_tier4_audit() {
        if (strpos(get_site_url(), 'https://jmattachments.com') === false) update_option('jma_integrity_deep_audit_enabled', 'no');
    }

    public function get_zoho_count_by_view($view_id) {
        $access_token = $this->zoho_object->get_access_token();
        $url = add_query_arg(['organization_id' => $this->organization_id, 'customview_id' => $view_id, 'response_option' => 2], 'https://www.zohoapis.com/inventory/v1/items');
        $res = wp_remote_get($url, ['headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token]]);
        if (is_wp_error($res)) throw new Exception("Count fetch failed");
        $body = json_decode(wp_remote_retrieve_body($res), true);
        return $body['page_context']['total'] ?? 0;
    }

    public function render_reconciliation_page() {
        $target_category = isset($_GET['category']) ? sanitize_text_field($_GET['category']) : 'Global';
        $sku_map = get_option('jma_integrity_sku_map', []);
        $zoho_skus = ($target_category === 'Global') ? get_option('jma_integrity_master_zoho_skus', []) : ($sku_map[$target_category] ?? []);
        $args = ['post_type' => 'product', 'posts_per_page' => -1, 'fields' => 'ids'];
        if ($target_category !== 'Global') $args['tax_query'] = [['taxonomy' => 'attachment-category', 'field' => 'name', 'terms' => $target_category]]; 
        $product_ids = get_posts($args);
        $woo_skus = array_map(function($id){ return trim(get_post_meta($id, '_sku', true)); }, $product_ids);
        $extra_in_zoho = array_diff($zoho_skus, $woo_skus);
        $missing_in_woo = array_diff($woo_skus, $zoho_skus);
        include_once 'partials/integrity-reconciliation-display.php';
    }

    public function jma_zoho_integrity_dashboard_widget() { 
        wp_add_dashboard_widget('jma_zoho_integrity_checker', 'Inventory Integrity Monitor', [$this, 'render_integrity_widget_content']); 
    }
    public function render_integrity_widget_content() { include_once 'partials/integrity-widget-display.php'; }
}

function ck_zoho_inventory_integrity_checker() {
    static $instance = null;
    if (null === $instance) $instance = new Zoho_Inventory_Integrity_Checker();
    return $instance;
}
ck_zoho_inventory_integrity_checker();