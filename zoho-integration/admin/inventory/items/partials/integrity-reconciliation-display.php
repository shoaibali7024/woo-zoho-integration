<?php
/**
 * View for the Detailed Inventory Reconciliation Page
 * Updated with Data Freshness Notice
 */
if (!defined('ABSPATH')) exit;

$target_category = isset($_GET['category']) ? sanitize_text_field($_GET['category']) : 'Global';
$last_run        = get_option('jma_integrity_last_run', 'Never'); 

// ... [Keep existing SKU array logic here] ...
$sku_map = get_option('jma_integrity_sku_map', []);
$zoho_skus = ($target_category === 'Global') ? get_option('jma_integrity_master_zoho_skus', []) : ($sku_map[$target_category] ?? []);

$args = ['post_type' => 'product', 'posts_per_page' => -1, 'fields' => 'ids'];
if ($target_category !== 'Global') {
    $args['tax_query'] = [['taxonomy' => 'attachment-category', 'field' => 'name', 'terms' => $target_category]];
}
$product_ids = get_posts($args);
$woo_skus = array_map(function($id){ return trim(get_post_meta($id, '_sku', true)); }, $product_ids);

$extra_in_zoho = array_diff($zoho_skus, $woo_skus);
$missing_in_woo = array_diff($woo_skus, $zoho_skus);
?>

<div class="wrap">
    <h1 class="wp-heading-inline">Inventory Reconciliation: <?php echo esc_html($target_category); ?></h1>
    <hr class="wp-header-end">

    <div class="notice notice-info" style="margin-top: 20px; border-left-color: #2271b1; padding: 15px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span class="dashicons dashicons-clock" style="color: #2271b1;"></span>
            <div>
                <p style="margin: 0; font-weight: 600;">Data Last Captured: <span style="color: #2271b1;"><?php echo esc_html($last_run); ?></span></p>
                <p style="margin: 4px 0 0 0; font-size: 12px; color: #666;">
                    <strong>Note:</strong> This page shows a snapshot from the last scheduled audit. If you recently updated Zoho or WooCommerce, the changes will not appear here until the next 2:00 AM sync or a manual trigger if the audit system is enabled.
                </p>
            </div>
        </div>
    </div>

    <div style="display: flex; gap: 20px; margin-top: 20px;">
        <div style="flex: 1; background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-top: 4px solid #d63638; border-radius: 4px;">
            <h3 style="margin-top:0;">Extra in Zoho (<?php echo count($extra_in_zoho); ?>)</h3>
            <p style="font-size: 11px; color: #777;">Active in Zoho but missing/draft on Website.</p>
            <div style="max-height: 400px; overflow-y: auto; background: #f9f9f9; padding: 10px; font-family: monospace; border: 1px solid #eee;">
                <?php echo !empty($extra_in_zoho) ? implode('<br>', array_map('esc_html', $extra_in_zoho)) : 'No extras found.'; ?>
            </div>
        </div>

        <div style="flex: 1; background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-top: 4px solid #dba617; border-radius: 4px;">
            <h3 style="margin-top:0;">Missing in Zoho (<?php echo count($missing_in_woo); ?>)</h3>
            <p style="font-size: 11px; color: #777;">Published on Website but Inactive/Missing in Zoho.</p>
            <div style="max-height: 400px; overflow-y: auto; background: #f9f9f9; padding: 10px; font-family: monospace; border: 1px solid #eee;">
                <?php echo !empty($missing_in_woo) ? implode('<br>', array_map('esc_html', $missing_in_woo)) : 'No missing items.'; ?>
            </div>
        </div>
    </div>

    <div style="margin-top: 20px;">
        <a href="<?php echo admin_url('index.php'); ?>" class="button button-large">Back to Dashboard</a>
    </div>
</div>