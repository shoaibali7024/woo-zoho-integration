<?php

/**
 * @class    Zoho_Items_Image_Sync
 * @category Class
 * @author   Ganesh pawar
 * */

class Zoho_Items_Image_Sync
{
    protected static $_instance = null;
    public $glSettings = array();

    public static function get_instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct()
    {
        $this->hooks();
    }

    public function hooks()
    {

        add_action('admin_enqueue_scripts', [$this, 'enqueue_sync_zoho_script']);

        add_action('jma_show_item_image_sync_tab', [$this, 'zoho_image_sync_tab_content']);

        add_action('wp_ajax_sync_zoho_images_batch', [$this, 'sync_zoho_images_batch']);
        add_action('wp_ajax_prepare_zoho_sync_list', [$this, 'ajax_collect_broken_image_products_json']);
        add_action('post_submitbox_misc_actions', [$this, 'jma_add_sync_button_product']);
        add_action('wp_ajax_jma_sync_single_zoho_image', [$this, 'jma_sync_single_zoho_image']);
    }



    function jma_sync_single_zoho_image()
    {
        check_ajax_referer('sync_zoho_nonce', 'nonce');

        $product_id = intval($_POST['product_id']);
        if (!$product_id) {
            wp_send_json_error(['message' => 'Invalid product ID']);
        }

        $item_id = get_post_meta($product_id, '_zoho_item_id', true);
        $sku = get_post_meta($product_id, '_sku', true);

        if (!$item_id) {
            wp_send_json_error(['message' => "Product $sku has no Zoho item ID."]);
        }

        $result = ck_zoho_api_integration()->get_zoho_item_image_and_insert($item_id, $product_id);
        if ($result === 'no_attachments') {
            wp_send_json_error(['message' => "Product SKU:$sku has no attachments in Zoho."]);
        } elseif ($result) {
            wp_send_json_success(['message' => "✅ Images synced successfully for product SKU: $sku."]);
        } else {
            wp_send_json_error(['message' => "❌ Failed to sync images for product - SKU: $sku."]);
        }
    }

    // Sync button in the product edit page..
    function jma_add_sync_button_product($post)
    {
        if ($post->post_type !== 'product') return;
?>
        <div class="misc-pub-section">
            <button type="button" class="button button-primary" id="jma-sync-zoho-single" data-product-id="<?php echo esc_attr($post->ID); ?>">
                🔄 Sync Images from Zoho
                <span class="spinner" style="float:none; margin-left:5px; visibility:hidden;"></span>
            </button>
        </div>
    <?php
    }

    // Sync images in batch...
    function sync_zoho_images_batch()
    {
        check_ajax_referer('sync_zoho_nonce', 'nonce');

        $page       = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
        $force      = isset($_POST['force_refresh']) && $_POST['force_refresh'] == 1;
        $batch_size = isset($_POST['batch_size']) ? intval($_POST['batch_size']) : 8;

        $updated = 0;
        $synced  = [];
        $log_summary = [];

        if ($force) {
            $query = new WP_Query([
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => $batch_size,
                'paged'          => $page,
                'fields'         => 'ids',
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'meta_query'     => [
                    ['key' => '_zoho_item_id', 'compare' => 'EXISTS']
                ]
            ]);

            $products  = $query->posts;
            $max_pages = $query->max_num_pages;
        } else {
            $file_path = wp_upload_dir()['basedir'] . '/jma-zoho-images/zoho-products-to-sync.json';
            if (!file_exists($file_path)) wp_send_json_error(['message' => 'No sync list found.']);

            $product_ids = json_decode(file_get_contents($file_path), true);
            if (empty($product_ids)) {
                wp_send_json_success(['completed' => true, 'message' => 'All synced']);
            }

            $offset    = ($page - 1) * $batch_size;
            $products  = array_slice($product_ids, $offset, $batch_size);
            $max_pages = ceil(count($product_ids) / $batch_size);
        }

        // 🔥 RESET STATS ON FIRST PAGE
        if ($page == 1) {
            update_option('jma_last_zoho_sync_total_synced', 0);
            update_option('jma_last_zoho_sync_total_failed', 0);
            update_option('jma_last_zoho_sync_time', current_time('mysql'));
            update_option('jma_last_zoho_failed_skus', []);
            update_option('jma_last_zoho_no_image_skus', []);
        }

        $failed_skus   = get_option('jma_last_zoho_failed_skus', []);
        $no_image_skus = get_option('jma_last_zoho_no_image_skus', []);

        foreach ($products as $product_id) {
            $item_id = get_post_meta($product_id, '_zoho_item_id', true);
            $sku     = get_post_meta($product_id, '_sku', true);
            if (!$item_id || !$sku) continue;

            $result = ck_zoho_api_integration()->get_zoho_item_image_and_insert($item_id, $product_id);

            switch ($result) {

                case 'success':
                    $updated++;
                    $synced[] = $product_id;
                    $log_summary[$sku] = 'success';
                    break;

                case 'no_attachments':
                    $no_image_skus[]  = $sku;
                    $log_summary[$sku] = 'no_attachments';
                    break;

                case 'rate_limit':
                    $failed_skus[] = $sku;
                    wp_send_json_error(['code' => 43, 'message' => 'Zoho rate limit hit']);

                default:
                    $failed_skus[] = $sku;
                    $log_summary[$sku] = 'failed';
            }
        }

        // Update cumulative stats
        $failed_count = 0;
        foreach ($log_summary as $status) {
            if ($status === 'Failed') {
                $failed_count++;
            }
        }

        $total_synced = intval(get_option('jma_last_zoho_sync_total_synced', 0));
        $total_failed = intval(get_option('jma_last_zoho_sync_total_failed', 0));

        update_option('jma_last_zoho_sync_total_synced', $total_synced + $updated);
        update_option('jma_last_zoho_sync_total_failed', $total_failed + $failed_count);

        // ✅ Save failed and no-image SKUs list back to options
        update_option('jma_last_zoho_failed_skus', array_unique($failed_skus));
        update_option('jma_last_zoho_no_image_skus', array_unique($no_image_skus));

        // ✅ Save last processed page for resume functionality
        update_option('jma_last_zoho_sync_last_page', $page);

        $log_dir = wp_upload_dir()['basedir'] . '/jma-zoho-image-sync-logs';
        wp_mkdir_p($log_dir);

        $log_file = "{$log_dir}/image-sync-latest-log.json";
        $logs = file_exists($log_file) ? json_decode(file_get_contents($log_file), true) : [];

        foreach ($log_summary as $sku => $status) {
            $logs[$sku] = [
                'status' => $status,
                'time'   => current_time('mysql')
            ];
        }

        file_put_contents($log_file, wp_json_encode($logs, JSON_PRETTY_PRINT));

        wp_send_json_success([
            'message' => "Synced {$updated} product(s) on page {$page}",
            'updated_count' => $updated,
            'no_attachments_count' => count($no_image_skus),
            'completed' => ($page >= $max_pages),
            'next_page' => ($page >= $max_pages) ? null : $page + 1
        ]);
    }

    function needs_image_sync($product_id)
    {
        // Check featured image
        if (has_post_thumbnail($product_id)) {
            $thumb_id = get_post_thumbnail_id($product_id);
            $thumb_path = get_attached_file($thumb_id);

            if (!file_exists($thumb_path) || filesize($thumb_path) < 1000) {
                // 🗑 Delete corrupted featured image
                wp_delete_attachment($thumb_id, true);
                delete_post_thumbnail($product_id);
                return true;
            }
        } else {
            return true;
        }

        // Check gallery images
        $gallery_ids = explode(',', get_post_meta($product_id, '_product_image_gallery', true));
        $clean_gallery = [];

        foreach ($gallery_ids as $img_id) {
            $img_path = get_attached_file($img_id);
            if (!file_exists($img_path) || filesize($img_path) < 1000) {
                wp_delete_attachment($img_id, true);
                continue; // do not add to clean_gallery
            }
            $clean_gallery[] = $img_id;
        }

        // If gallery was altered, update it
        if (count($clean_gallery) < count($gallery_ids)) {
            update_post_meta($product_id, '_product_image_gallery', implode(',', $clean_gallery));
            return true;
        }

        return false;
    }


    function ajax_collect_broken_image_products_json()
    {
        check_ajax_referer('sync_zoho_nonce', 'nonce');

        $product_ids = [];
        $query = new WP_Query([
            'post_type'      => 'product',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'fields'         => 'ids',
        ]);

        foreach ($query->posts as $product_id) {
            // ✅ Skip products that have a valid featured image
            if (has_post_thumbnail($product_id)) {
                $thumb_id = get_post_thumbnail_id($product_id);
                $thumb_path = get_attached_file($thumb_id);
                if (file_exists($thumb_path) && @getimagesize($thumb_path)) {
                    continue; // Skip, image is good
                }
            }

            if ($this->needs_image_sync($product_id)) {
                $product_ids[] = $product_id;
            }
        }

        $upload_dir = wp_upload_dir();
        $dir_path = $upload_dir['basedir'] . '/jma-zoho-images';
        $file_path = $dir_path . '/zoho-products-to-sync.json';

        if (!file_exists($dir_path)) {
            wp_mkdir_p($dir_path);
        }

        file_put_contents($file_path, json_encode($product_ids));

        wp_send_json_success([
            'message' => count($product_ids) . ' products added to sync queue.',
            'path' => $file_path,
        ]);
    }


    function zoho_image_sync_tab_content()
    {
    ?>
        <table class="form-table">

            <?php
            $synced = get_option('jma_last_zoho_sync_total_synced', 0);
            $failed = get_option('jma_last_zoho_sync_total_failed', 0);
            $last_sync_time = get_option('jma_last_zoho_sync_time', 'Never');
            $no_image_skus = get_option('jma_last_zoho_no_image_skus', []);
            $failed_skus = get_option('jma_last_zoho_failed_skus', []);
            $last_page = get_option('jma_last_zoho_sync_last_page', 1);
            ?>
            <tr valign="top">
                <th scope="row"><?php _e('Last Sync Stats', 'your-textdomain'); ?></th>
                <td>
                    <p style="margin: 5px 0;"><strong>✅ Last Synced:</strong> <?php echo intval($synced); ?> item(s)</p>
                    <p style="margin: 5px 0;">
                        <strong>❌ Last Failed:</strong> <?php echo intval($failed); ?> item(s)
                        <?php if (!empty($failed_skus)) : ?>
                            <a href="#" id="view-failed-skus" style="margin-left:10px;">View</a>
                        <?php endif; ?>
                    </p>
                    <p>
                        <strong>🚫 No Image Products:</strong> <?php echo count($no_image_skus); ?> item(s)
                        <?php if (!empty($no_image_skus)) : ?>
                            <a href="#" id="view-no-image-skus" style="margin-left:10px;">View</a>
                        <?php endif; ?>
                    </p>
                    <p style="margin: 5px 0;"><strong>🕓 Last Sync Time:</strong> <?php echo esc_html($last_sync_time); ?></p>
                </td>
            </tr>

            <tr valign="top">
                <th scope="row"><?php _e('Force Refresh', 'your-textdomain'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="force-refresh-images" checked>
                        <?php _e('Refresh all product images (ignore existing)', 'your-textdomain'); ?>
                    </label>
                </td>
            </tr>

            <!-- 🔢 Start From Page Input -->
            <tr valign="top">
                <th scope="row"><?php _e('Start from Batch #', 'your-textdomain'); ?></th>
                <td>
                    <input type="number" id="start-batch-number" value="<?php echo intval($last_page); ?>" min="1" style="width: 80px;" />
                    <p class="description">Start syncing from this batch/page number.</p>
                </td>
            </tr>

            <!-- 📦 Batch Size Input -->
            <tr valign="top">
                <th scope="row"><?php _e('Batch Size', 'your-textdomain'); ?></th>
                <td>
                    <input type="number" id="batch-size" value="10" min="1" style="width: 80px;" />
                    <p class="description">Number of products to sync per batch.</p>
                </td>
            </tr>

            <tr valign="top">
                <th scope="row"><?php _e('Prepare Sync List No image products', 'your-textdomain'); ?></th>
                <td>
                    <button type="button" id="prepare-sync-list" class="button button-secondary">
                        <span class="dashicons dashicons-list-view" style="vertical-align: middle;"></span>
                        Collect No Image Products to Sync
                    </button>
                    <p class="description" style="margin-top: 5px;">
                        Scans all products and saves products needing image sync into a JSON file.
                    </p>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row"></th>
                <td>
                    <button type="button" id="sync-zoho-images" class="button button-primary">
                        <span class="dashicons dashicons-update" style="vertical-align: middle;"></span> Sync Images from Zoho
                    </button>
                    <p id="zoho-sync-status" style="margin-top:10px;"></p>
                </td>
            </tr>
        </table>

        <!-- Hidden Modal -->
        <div id="failed-skus-modal" style="display:none;">
            <h2>❌ Failed SKUs</h2>
            <textarea rows="10" style="width:100%;"><?php echo esc_textarea(implode(', ', $failed_skus)); ?></textarea>
        </div>


        <div id="no-image-skus-modal" style="display:none;">
            <h2>🚫 No Image Products (SKUs)</h2>
            <textarea rows="10" style="width:100%;"><?php echo esc_textarea(implode(', ', $no_image_skus)); ?></textarea>
        </div>
<?php
    }


    /**
     * Enqueue WordPress Media Uploader only on the pa_coupler-type term pages.
     */
    function enqueue_sync_zoho_script($hook)
    {
        $screen = get_current_screen();
        if ($screen->id === 'woocommerce_page_wc-settings' && isset($_GET['tab']) && $_GET['tab'] === 'zoho_integration') {

            wp_enqueue_script('jquery-ui-dialog');
            wp_enqueue_style('wp-jquery-ui-dialog');

            wp_enqueue_script('sync-zoho-product-images', plugin_dir_url(__FILE__) . 'js/image-sync.js', array('jquery'), rand(), true);
            wp_localize_script('sync-zoho-product-images', 'syncZoho', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('sync_zoho_nonce')
            ));
        }

        if ($screen->id === 'product') {
            wp_enqueue_script('sync-zoho-single-product-images', plugin_dir_url(__FILE__) . 'js/zoho-image-sync-single.js', array('jquery'), rand(), true);
            wp_localize_script('sync-zoho-single-product-images', 'jmaZohoSingle', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('sync_zoho_nonce')
            ));
        }
    }
} // Class ends

function ck_zoho_item_image_sync()
{
    return Zoho_Items_Image_Sync::get_instance();
}
ck_zoho_item_image_sync();
