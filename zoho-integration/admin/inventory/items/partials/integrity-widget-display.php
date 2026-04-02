<?php
/**
 * View for the Inventory Integrity Dashboard Widget
 */

if (isset($_POST['jma_save_audit_day']) && check_admin_referer('jma_audit_day_nonce')) {
    $new_day = sanitize_text_field($_POST['audit_day']);
    update_option('jma_integrity_audit_day', $new_day);
    as_unschedule_all_actions('jma_bi_daily_deep_integrity_sync'); 
    echo '<div class="updated notice is-dismissible"><p>Weekly audit set to <strong>' . esc_html($new_day) . '</strong>.</p></div>';
}

$zoho_global_count = (int) get_option('jma_integrity_global_zoho', 0);
$woo_global_count  = (int) wp_count_posts('product')->publish;
$last_run          = get_option('jma_integrity_last_run', 'Never'); 
$audit_status      = get_option('jma_integrity_deep_audit_enabled', 'no');
$current_audit_day = get_option('jma_integrity_audit_day', 'Sunday');
$is_live           = (strpos(get_site_url(), 'https://jmattachments.com') !== false);
$terms             = get_terms(['taxonomy' => 'attachment-category', 'hide_empty' => false]);
$total_mismatches  = 0;
$days_of_week      = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
?>

<style>
    .jma-tooltip { position: relative; display: inline-block; cursor: pointer; margin-left: 5px; }
    .jma-tooltip .jma-tooltiptext {
        visibility: hidden; width: 220px; background-color: #32373c; color: #fff; text-align: center;
        border-radius: 4px; padding: 8px; position: absolute; z-index: 100; bottom: 125%; left: 50%;
        margin-left: -110px; opacity: 0; transition: opacity 0.3s; font-size: 11px; font-weight: normal;
    }
    .jma-tooltip:hover .jma-tooltiptext { visibility: visible; opacity: 1; }
    .jma-tooltip .jma-tooltiptext::after {
        content: ""; position: absolute; top: 100%; left: 50%; margin-left: -5px;
        border-width: 5px; border-style: solid; border-color: #32373c transparent transparent transparent;
    }
    .jma-sticky-container { max-height: 250px; overflow-y: auto; border: 1px solid #eee; margin-bottom: 15px; }
    .jma-sticky-table thead th { position: sticky; top: 0; background: #f8f9fa; z-index: 10; box-shadow: inset 0 -1px 0 #ccd0d4; }
</style>

<div class="jma-integrity-widget">
    <div style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 12px; margin-bottom: 15px; border-radius: 4px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start;">
            <div style="padding-right: 10px;">
                <h5 style="margin: 0 0 5px 0; color: #856404; font-size: 13px;">API Quota Protection</h5>
                <p style="margin: 0; font-size: 11px; color: #856404;">Deep Audits restricted on local environments.</p>
                <p style="margin: 8px 0 0 0; font-size: 10px; font-weight: 600;">
                    <?php echo $is_live ? '<span style="color: #1e733a;">[LIVE] Persistent</span>' : '<span style="color: #d63638;">[LOCAL] Auto-disables</span>'; ?>
                </p>
            </div>
            <form method="post">
                <?php wp_nonce_field('jma_integrity_nonce'); ?>
                <button type="submit" name="jma_toggle_audit" value="<?php echo $audit_status === 'yes' ? 'disable' : 'enable'; ?>" class="button button-small <?php echo $audit_status !== 'yes' ? 'button-primary' : ''; ?>">
                    <?php echo $audit_status === 'yes' ? 'Disable' : 'Enable'; ?>
                </button>
            </form>
        </div>
    </div>

    <div style="background: #f8f9fa; border: 1px solid #ccd0d4; padding: 12px; margin-bottom: 15px; border-radius: 4px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
            <div style="display: flex; align-items: center;">
                <h5 style="margin: 0;">Audit Control</h5>
                <div class="jma-tooltip">
                    <span class="dashicons dashicons-editor-help" style="font-size: 16px; color: #2271b1;"></span>
                    <span class="jma-tooltiptext"><strong>Deep Audit:</strong> Reconciles every Zoho SKU against website categories. Use for full accuracy.</span>
                </div>
            </div>
            <form method="post" action="admin-post.php">
                <input type="hidden" name="action" value="jma_manual_deep_audit">
                <?php wp_nonce_field('jma_manual_audit_action'); ?>
                <button type="submit" class="button button-primary button-small">Run Deep Audit Now</button>
            </form>
        </div>
        <form method="post" style="display: flex; align-items: center; justify-content: space-between;">
            <?php wp_nonce_field('jma_audit_day_nonce'); ?>
            <span style="font-size: 11px;">Weekly Audit on:</span>
            <select name="audit_day" style="height: 26px; font-size: 11px;">
                <?php foreach ($days_of_week as $day) : ?>
                    <option value="<?php echo $day; ?>" <?php selected($current_audit_day, $day); ?>><?php echo $day; ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="jma_save_audit_day" class="button button-small">Set Day</button>
        </form>
    </div>

    <div style="margin-bottom: 20px; padding-bottom: 10px; border-bottom: 1px solid #eee;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h4 style="margin: 0;">Global Alignment (Tier 1)</h4>
            <a href="<?php echo admin_url('edit.php?post_type=product&page=zoho-reconciliation&category=Global'); ?>" class="button button-small">View Discrepancy</a>
        </div>
        <div style="display: flex; gap: 20px; margin-top: 10px;">
            <span><strong>Zoho:</strong> <?php echo $zoho_global_count; ?></span>
            <span><strong>Woo:</strong> <?php echo $woo_global_count; ?></span>
            <span class="dashicons dashicons-<?php echo ($zoho_global_count === $woo_global_count) ? 'yes-alt' : 'warning'; ?>" style="color: <?php echo ($zoho_global_count === $woo_global_count) ? '#46b450' : '#dc3232'; ?>;"></span>
        </div>
        <small style="color: #888;">Last Full Audit: <?php echo esc_html($last_run); ?></small>
    </div>

    <h4 style="margin: 0 0 10px 0;">Composite Taxonomy Alignment (Tier 4)</h4>
    <div class="jma-sticky-container">
        <table class="widefat fixed striped jma-sticky-table">
            <thead>
                <tr>
                    <th>Category</th>
                    <th style="width: 45px;">Zoho</th>
                    <th style="width: 45px;">Woo</th>
                    <th style="width: 35px;"></th>
                </tr>
            </thead>
            <tbody>
               <?php foreach ($terms as $term) : 
                    $zoho_count = (int) get_term_meta($term->term_id, '_zoho_integrity_count', true);
                    $woo_count  = (int) $term->count;
                    if ($zoho_count !== $woo_count) $total_mismatches++;
                ?>
                    <tr>
                        <td><small><?php echo esc_html($term->name); ?></small></td>
                        <td><?php echo $zoho_count; ?></td>
                        <td><?php echo $woo_count; ?></td>
                        <td><a href="<?php echo admin_url('edit.php?post_type=product&page=zoho-reconciliation&category=' . urlencode($term->name)); ?>"><span class="dashicons dashicons-<?php echo ($zoho_count === $woo_count) ? 'yes' : 'search'; ?>" style="color: <?php echo ($zoho_count === $woo_count) ? '#46b450' : '#2271b1'; ?>;"></span></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="background: #fdfdfd; padding: 12px; border: 1px solid #eee; border-radius: 4px; margin-bottom: 15px;">
        <h5 style="margin: 0 0 10px 0; font-size: 11px; text-transform: uppercase; color: #666;">Monitoring Progress</h5>
        <?php $last_page_info = get_option('jma_integrity_last_processed_page', []); if (!empty($last_page_info)) : ?>
            <p style="margin: 0; font-size: 11px; color: #444;"><strong>Last Batch (50 items):</strong> Page <?php echo esc_html($last_page_info['last_processed_page'] ?? 'N/A'); ?> (<?php echo esc_html($last_page_info['timestamp'] ?? 'N/A'); ?>)</p>
        <?php endif; ?>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #eee; padding-top: 10px;">
        <a href="<?php echo admin_url('tools.php?page=zoho_sync_logs'); ?>" class="button button-secondary">View Sync Logs</a>
        <strong style="color: <?php echo $total_mismatches > 0 ? '#dc3232' : '#46b450'; ?>;"><?php echo $total_mismatches; ?> Mismatches</strong>
    </div>
</div>