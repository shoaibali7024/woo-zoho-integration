<?php

/**
 * @class    Zoho_config
 * @category Class
 * @author   Ganesh pawar
 * */

class Zoho_config
{
    protected static $_instance = null;
    public $glSettings = array();
    public $organization_id, $api_domain, $account_domain, $client_id, $client_secret, $redirect_uri;
    public $grant_token, $access_token, $refresh_token, $ck_zoho_config;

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

        add_filter('woocommerce_settings_tabs_array', [$this, 'add_zoho_integration_tab'], 50);

        add_action('woocommerce_settings_zoho_integration', [$this, 'zoho_integration_settings']);

        add_action('woocommerce_update_options_zoho_integration', [$this, 'save_zoho_integration_settings']);

        // Create custom taxonomies for products.
        add_action('init', [$this, 'register_custom_taxonomies']);


        /***************************** Coupler type image custom field (start) ********************************/

        add_action('pa_coupler-type_add_form_fields', [$this, 'add_custom_image_field_to_pa_coupler_type'], 10, 2);
        add_action('pa_coupler-type_edit_form_fields', [$this, 'edit_custom_image_field_pa_coupler_type'], 10, 2);

        add_action('edited_pa_coupler-type', [$this, 'save_custom_image_field_pa_coupler_type'], 10, 2);
        add_action('created_pa_coupler-type', [$this, 'save_custom_image_field_pa_coupler_type'], 10, 2);

        add_filter('manage_edit-pa_coupler-type_columns', [$this, 'add_custom_image_column_pa_coupler_type']);
        add_filter('manage_pa_coupler-type_custom_column', [$this, 'display_custom_image_column_pa_coupler_type'], 10, 3);

        add_action('admin_enqueue_scripts', [$this, 'enqueue_media_uploader_for_pa_coupler_type']);

        /*********************************** Coupler type image custom field (end) *****************************/


        // add_action('wp', array($this, 'ck_list_all_the_items'));
        // add_action('wp', array($this, 'ck_list_all_the_items_group'));

        // add_action('init', array($this, 'migrate_machine_type_terms'));

        // This function should be run once, so consider removing or commenting out after execution.
        // add_action('init', array($this, 'assign_products_to_new_taxonomy'));
        // add_action('wp', array($this, 'ck_testing_sync'));
    }

    function ck_testing_sync()
    {

        $upload_dir = wp_upload_dir();
        $item_id = '5113832000000148522';
        // $old_zip_path = $upload_dir['basedir'] . "/zoho_images_{$item_id}.zip";
        $old_extract_path = $upload_dir['basedir'] . "/zoho_images_extracted_{$item_id}";

        // Clean up files and folders
        // if (file_exists($old_zip_path)) unlink($old_zip_path);
        if (file_exists($old_extract_path)) {
            $is_removed_imgs = array_map('unlink', glob("$old_extract_path/*.*"));
            $is_removed_dirs = rmdir($old_extract_path);
        }

        echo '<pre>';
        print_r($is_removed_imgs);
        echo '</pre>';

        echo '<pre>';
        print_r($is_removed_dirs);
        echo '</pre>';
        die();

        // $item_id = '5113832000000207228';
        // $product_id = '7295';
        // $result = ck_zoho_api_integration()->get_zoho_item_image_and_insert($item_id, $product_id);
        // echo '<pre>';
        // print_r($result);
        // echo '</pre>';
        die();
    }

    function assign_products_to_new_taxonomy()
    {
        // Get all terms from the old attribute taxonomy
        $terms = get_terms(array(
            'taxonomy'   => 'pa_machine-type', // Old attribute taxonomy slug
            'hide_empty' => false,
        ));

        if (!empty($terms) && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                // Get all products in the old term
                $product_ids = get_objects_in_term($term->term_id, 'pa_machine-type');
                $machine_type = get_term_by('slug', $term->slug, 'machine-type');

                foreach ($product_ids as $product_id) {
                    // Check if the category exists
                    // Assign product to the new custom taxonomy
                    $result[] =  wp_set_post_terms($product_id, array($machine_type->term_id), 'machine-type', true);
                }
            }
        }

        echo '<pre>';
        print_r($result);
        echo '</pre>';
        die();
    }


    function migrate_machine_type_terms()
    {
        // Get all terms from the old attribute taxonomy
        $terms = get_terms(array(
            'taxonomy'   => 'pa_machine-type', // Old attribute taxonomy slug
            'hide_empty' => false,
        ));

        $arr = [];
        if (!empty($terms) && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                // Add each term to the new custom taxonomy
                if (!term_exists($term->name, 'machine-type')) {
                    $arr[] = wp_insert_term(
                        $term->name,       // Term name
                        'machine-type',    // Custom taxonomy
                        array(
                            'description' => $term->description,
                            'slug'        => $term->slug,
                        )
                    );
                }
            }
        }
    }

    function register_custom_taxonomies()
    {
        $this->register_coupler_head_type_taxonomy();
        $this->register_brand_taxonomy();
        $this->register_equipment_brand_taxonomy();
        $this->register_machine_type_taxonomy();
        $this->register_attachment_category_taxonomy();
    }

    // Add Zoho Integration Tab
    function add_zoho_integration_tab($settings_tabs)
    {
        $settings_tabs['zoho_integration'] = __('Zoho Integration', 'your-textdomain');
        return $settings_tabs;
    }

    // Output Zoho Integration Settings
    function zoho_integration_settings()
    {
        $active_sub_tab = $_GET['sub_tab'] ?? 'general';

        // Render tab nav
        echo '<h2 class="nav-tab-wrapper">';
        echo '<a href="?page=wc-settings&tab=zoho_integration&sub_tab=general" class="nav-tab ' . ($active_sub_tab === 'general' ? 'nav-tab-active' : '') . '">General</a>';
        echo '<a href="?page=wc-settings&tab=zoho_integration&sub_tab=image_sync" class="nav-tab ' . ($active_sub_tab === 'image_sync' ? 'nav-tab-active' : '') . '">Image Sync</a>';
        echo '</h2>';

        // Load tab content
        if ($active_sub_tab === 'image_sync') {
            // ck_zoho_item_image_sync()->zoho_image_sync_tab_content();
            do_action('jma_show_item_image_sync_tab'); // The hook is being used item-images-sync/class_items_images_sync.php
        } else {
            woocommerce_admin_fields($this->get_zoho_integration_settings());

            // Show sync products button if credentials are set
            $credentials = ck_zoho_api_integration()->get_zoho_credentials();
            if ($credentials['client_id'] && $credentials['client_secret'] && $credentials['grant_token']) {
                echo '<tr valign="top">
                        <th scope="row" class="titledesc"></th>
                        <td class="forminp">
                            <button type="button" id="sync-zoho-products" class="button action">
                                <span class="dashicons dashicons-update" style="vertical-align: middle;"></span> Sync Zoho Products
                            </button>
                        </td>
                      </tr>';
            }
        }
    }


    function get_zoho_integration_settings()
    {
        // Exclude categories by name or ID
        $excluded_categories = array('Uncategorized', 1131); // Replace with actual IDs to exclude

        // Fetch all parent categories excluding the specified ones
        $args = array(
            'taxonomy'   => 'product_cat',
            'orderby'    => 'name',
            'order'      => 'ASC',
            'hide_empty' => false,
            'parent'     => 0,
            'exclude'    => $excluded_categories,
        );
        $parent_categories = get_terms($args);

        // Create an array of options for the dropdown
        $parent_category_options = [];
        $parent_category_options[''] = 'Select Category';
        if (!empty($parent_categories)) {
            foreach ($parent_categories as $parent_category) {
                $parent_category_options[$parent_category->term_id] = $parent_category->name;
            }
        }

        $settings = array(
            'section_title' => array(
                'name' => __('Zoho Integration Settings', 'your-textdomain'),
                'type' => 'title',
                'desc' => '',
                'id' => 'zoho_integration_section_title'
            ),
            'organization_id' => array(
                'name' => __('Inventory Organization ID', 'your-textdomain'),
                'type' => 'text',
                'desc' => __('Enter your Zoho Inventory Organization ID.', 'your-textdomain'),
                'id' => 'zoho_organization_id'
            ),
            'crm_organization_id' => array(
                'name' => __('CRM Organization ID', 'your-textdomain'),
                'type' => 'text',
                'desc' => __('Enter your Zoho CRM Organization ID.', 'your-textdomain'),
                'id' => 'zoho_crm_organization_id'
            ),
            'client_id' => array(
                'name' => __('Client ID', 'your-textdomain'),
                'type' => 'text',
                'desc' => __('Enter your Zoho Client ID.', 'your-textdomain'),
                'id' => 'zoho_client_id'
            ),
            'client_secret' => array(
                'name' => __('Client Secret', 'your-textdomain'),
                'type' => 'password',
                'desc' => __('Enter your Zoho Client Secret.', 'your-textdomain'),
                'id' => 'zoho_client_secret'
            ),
            'grant_token' => array(
                'name' => __('Grant Token', 'your-textdomain'),
                'type' => 'text',
                'desc' => __('Enter your Zoho Grant Token.', 'your-textdomain'),
                'id' => 'zoho_grant_token'
            ),
            'parent_category' => array(
                'name' => __('Product Category', 'your-textdomain'),
                'type' => 'select',
                'id' => 'zoho_parent_category',
                'options' => $parent_category_options
            ),
            'section_end' => array(
                'type' => 'sectionend',
                'id' => 'zoho_integration_section_end'
            )
        );

        return apply_filters('zoho_integration_settings', $settings);
    }

    function add_zoho_integration_settings()
    {
        woocommerce_admin_fields($this->get_zoho_integration_settings());
    }

    // Save Zoho Integration Settings
    function save_zoho_integration_settings()
    {
        // $previous_grant_token = get_option('zoho_grant_token');
        woocommerce_update_options($this->get_zoho_integration_settings());
        // $this->generate_and_save_access_token(null, $previous_grant_token);
    }


    function enqueue_sync_zoho_script()
    {
        $screen = get_current_screen();
        if ($screen->id === 'woocommerce_page_wc-settings' && isset($_GET['tab']) && $_GET['tab'] === 'zoho_integration') {
            wp_enqueue_script('sync-zoho-products', plugin_dir_url(__FILE__) . 'js/script.js', array('jquery'), rand(), true);
            wp_localize_script('sync-zoho-products', 'syncZoho', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('sync_zoho_nonce')
            ));
        }
    }

    // Create Coupler Head Type as a taxonomy.
    function register_coupler_head_type_taxonomy()
    {
        $singular_name = 'Coupler Head Type';
        $plural_name = 'Couple Head Types';
        $slug = 'coupler-head-type';

        $this->register_custom_taxonomy($singular_name, $plural_name, $slug);
    }

    // Create Brand as a taxonomy.
    function register_machine_type_taxonomy()
    {
        $singular_name = 'Machine Type';
        $plural_name = 'Machine Types';
        $slug = 'machine-type';

        $this->register_custom_taxonomy($singular_name, $plural_name, $slug);
    }

    function register_attachment_category_taxonomy()
    {
        $singular_name = 'Attachment Category';
        $plural_name = 'Attachment Categories';
        $slug = 'attachment-category';
        $this->register_custom_taxonomy($singular_name, $plural_name, $slug);
    }

    // Create Brand as a taxonomy.
    function register_equipment_brand_taxonomy()
    {
        $singular_name = 'Equipment Brand';
        $plural_name = 'Equipment Brands';
        $slug = 'equipment-brand';

        $this->register_custom_taxonomy($singular_name, $plural_name, $slug);
    }

    // Create Brand as a taxonomy.
    function register_brand_taxonomy()
    {
        $singular_name = 'Brand';
        $plural_name = 'Brands';
        $slug = 'brand';

        $this->register_custom_taxonomy($singular_name, $plural_name, $slug);
    }

    // Register new taxonomies.
    function register_custom_taxonomy($singular_name, $plural_name, $slug)
    {
        $labels = array(
            'name'              => _x($plural_name, 'taxonomy general name', 'textdomain'),
            'singular_name'     => _x($singular_name, 'taxonomy singular name', 'textdomain'),
            'search_items'      => __('Search ' . $plural_name, 'textdomain'),
            'all_items'         => __('All ' . $plural_name, 'textdomain'),
            'parent_item'       => __('Parent ' . $singular_name, 'textdomain'),
            'parent_item_colon' => __('Parent ' . $singular_name . ':', 'textdomain'),
            'edit_item'         => __('Edit ' . $singular_name, 'textdomain'),
            'update_item'       => __('Update ' . $singular_name, 'textdomain'),
            'add_new_item'      => __('Add New ' . $singular_name, 'textdomain'),
            'new_item_name'     => __('New ' . $singular_name . ' Name', 'textdomain'),
            'menu_name'         => __($singular_name, 'textdomain'),
        );

        $args = array(
            'hierarchical'      => true,
            'labels'            => $labels,
            'show_ui'           => true,
            'show_admin_column' => true,
            'query_var'         => true,
            'rewrite'           => array('slug' => $slug),
        );

        register_taxonomy($slug, array('product'), $args);
    }

    /**
     * Add custom image field to 'pa_coupler-type' taxonomy terms.
     */

    // 1. Add the custom image field to the term add form
    function add_custom_image_field_to_pa_coupler_type()
    {
?>
        <div class="form-field term-image-wrap">
            <label for="term-image-id">Custom Image</label>
            <input type="hidden" id="term-image-id" name="term-image-id" value="" />
            <div id="term-image-preview" style="margin-bottom: 10px;"></div>
            <button type="button" class="button upload-image-button">Upload Image</button>
            <button type="button" class="button remove-image-button" style="display:none;">Remove Image</button>
        </div>
        <script>
            jQuery(document).ready(function($) {
                // Media uploader for adding image
                var mediaUploader;
                $('.upload-image-button').click(function(e) {
                    e.preventDefault();
                    if (mediaUploader) {
                        mediaUploader.open();
                        return;
                    }
                    mediaUploader = wp.media.frames.file_frame = wp.media({
                        title: 'Select Image',
                        button: {
                            text: 'Use this image'
                        },
                        multiple: false
                    });
                    mediaUploader.on('select', function() {
                        var attachment = mediaUploader.state().get('selection').first().toJSON();
                        $('#term-image-id').val(attachment.id);
                        $('#term-image-preview').html('<img src="' + attachment.url + '" style="max-width:100px;height:auto;" />');
                        $('.remove-image-button').show();
                    });
                    mediaUploader.open();
                });

                // Remove image
                $('.remove-image-button').click(function() {
                    $('#term-image-id').val('');
                    $('#term-image-preview').html('');
                    $(this).hide();
                });
            });
        </script>
    <?php
    }

    // 2. Add the custom image field to the term edit form
    function edit_custom_image_field_pa_coupler_type($term)
    {
        $image_id = get_term_meta($term->term_id, '_ck_image_id', true);
        $image_url = $image_id ? wp_get_attachment_url($image_id) : '';
    ?>
        <tr class="form-field term-image-wrap">
            <th scope="row"><label for="term-image-id">Custom Image</label></th>
            <td>
                <input type="hidden" id="term-image-id" name="term-image-id" value="<?php echo esc_attr($image_id); ?>" />
                <div id="term-image-preview" style="margin-bottom: 10px;">
                    <?php if ($image_url) : ?>
                        <img src="<?php echo esc_url($image_url); ?>" style="max-width:100px;height:auto;" />
                    <?php endif; ?>
                </div>
                <button type="button" class="button upload-image-button">Upload Image</button>
                <button type="button" class="button remove-image-button" style="<?php echo $image_url ? '' : 'display:none;'; ?>">Remove Image</button>
            </td>
        </tr>
        <script>
            jQuery(document).ready(function($) {
                var mediaUploader;
                $('.upload-image-button').click(function(e) {
                    e.preventDefault();
                    if (mediaUploader) {
                        mediaUploader.open();
                        return;
                    }
                    mediaUploader = wp.media.frames.file_frame = wp.media({
                        title: 'Select Image',
                        button: {
                            text: 'Use this image'
                        },
                        multiple: false
                    });
                    mediaUploader.on('select', function() {
                        var attachment = mediaUploader.state().get('selection').first().toJSON();
                        $('#term-image-id').val(attachment.id);
                        $('#term-image-preview').html('<img src="' + attachment.url + '" style="max-width:100px;height:auto;" />');
                        $('.remove-image-button').show();
                    });
                    mediaUploader.open();
                });

                $('.remove-image-button').click(function() {
                    $('#term-image-id').val('');
                    $('#term-image-preview').html('');
                    $(this).hide();
                });
            });
        </script>
<?php
    }

    // 3. Save the custom image field data
    function save_custom_image_field_pa_coupler_type($term_id)
    {
        if (isset($_POST['term-image-id']) && !empty($_POST['term-image-id'])) {
            update_term_meta($term_id, '_ck_image_id', absint($_POST['term-image-id']));
        } else {
            delete_term_meta($term_id, '_ck_image_id');
        }
    }

    // 4. Display the image in the admin term list table
    function add_custom_image_column_pa_coupler_type($columns)
    {
        $columns['custom_image'] = 'Custom Image';
        return $columns;
    }

    function display_custom_image_column_pa_coupler_type($content, $column_name, $term_id)
    {
        if ($column_name === 'custom_image') {
            $image_id = get_term_meta($term_id, '_ck_image_id', true);
            $image_url = $image_id ? wp_get_attachment_url($image_id) : '';
            if ($image_url) {
                $content = '<img src="' . esc_url($image_url) . '" style="max-width:50px;height:auto;" />';
            } else {
                $content = '—';
            }
        }
        return $content;
    }

    /**
     * Enqueue WordPress Media Uploader only on the pa_coupler-type term pages.
     */
    function enqueue_media_uploader_for_pa_coupler_type($hook)
    {
        // Load only on term add/edit pages for 'pa_coupler-type'
        if (isset($_GET['taxonomy']) && $_GET['taxonomy'] === 'pa_coupler-type') {
            wp_enqueue_media();
            wp_enqueue_script('custom-term-image-script', get_template_directory_uri() . '/js/custom-term-image.js', ['jquery'], '1.0', true);
        }
    }
} // Class ends..


function ck_zoho_config()
{
    return Zoho_config::get_instance();
}
ck_zoho_config();
