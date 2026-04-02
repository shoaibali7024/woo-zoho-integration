<?php

/**
 * @class    Zoho_api_integration
 * @category Class
 * @author   Ganesh pawar
 * */
class Zoho_api_integration
{
    protected static $_instance = null;
    public $glSettings = array();
    public $organization_id, $api_domain, $account_domain, $client_id, $client_secret, $redirect_uri;
    public $grant_token, $access_token, $refresh_token, $ck_zoho_config;
    public $bucket_category_id, $hammer_category_id, $auger_bits_category_id, $auger_drive_bundles_category_id;
    public $concrete_pulverizer, $hammer_chisel_bits, $plate_compactor_category_id, $quick_coupler_category_id, $ripper_tooth_category_id, $pallet_forks_category_id, $rakes_category_id, $thumbs_category_id;
    public $aux_hydraulic_piping_kits, $grapples_category_id, $shear_category, $compaction_wheels, $skid_steer_brooms, $skid_steer_brush_cutters, $vibratory_roller, $skid_steer_trencher;
    public $bucket_wear_parts, $ripper_tooth_wear_parts;
    public $coupler_head_type_mapping_rule;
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
        $this->set_category_ids();
        $this->api_domain = 'https://www.zohoapis.com';
        $this->account_domain = 'https://accounts.zoho.com';
        $this->redirect_uri = 'https://inventory.zoho.com/api/v1/items';
        // $this->access_token = '1000.0f2516bf9aa6b3034d492ce47fc3e710.d4fbdd0bbffc8f457038fb007adc8338';
        // $this->refresh_token = '1000.85ea79b67be745358517bf285e97814c.adc5a81166fdb1ab7a6cd95b66370509'; //get_option('zoho_refresh_token');
        $this->ck_zoho_config  = $this->get_zoho_credentials();
        $this->client_id =  $this->ck_zoho_config['client_id'];
        $this->client_secret =  $this->ck_zoho_config['client_secret'];
        $this->grant_token = $this->ck_zoho_config['grant_token'];
        $this->organization_id = $this->ck_zoho_config['organization_id'];
        $this->coupler_head_type_mapping_rule = [
            'Pin On Style' => ['Pin On Coupler', 'No Quick Coupler'],
            'Backhoe Pin On Style' => ['Pin On Coupler', 'No Quick Coupler'],
            'John Deere Style' => ['Deere Wedge Lock Coupler'],
            'Bobcat Style' => ['Bobcat X-Change Coupler'],
            'Kubota Style' => ['Kubota Wedge Lock Coupler'],
            'Skid Steere Style' => [], // No mapping
            'Wheel Loader Style' => [], // No mapping
        ];

        $this->include_files();
    }

    public function include_files()
    {
        include_once 'class-zoho-crm-api-integration.php';
        include_once 'class-zoho.inventory-orders.php';
    }

    public function set_category_ids()
    {
        $this->bucket_category_id = 986;
        $this->hammer_category_id = 1132;
        $this->auger_bits_category_id = 13850;
        $this->grapples_category_id = 13853;
        $this->auger_drive_bundles_category_id = 13876;
        $this->concrete_pulverizer = 13863;
        $this->hammer_chisel_bits = 13886;
        $this->plate_compactor_category_id = 13892;
        $this->quick_coupler_category_id = 13864;
        $this->ripper_tooth_category_id = 13849;
        $this->rakes_category_id = 13882;
        $this->thumbs_category_id = 13856;
        $this->aux_hydraulic_piping_kits = 13862;
        $this->shear_category = 13872;
        $this->compaction_wheels = 13874;
        $this->pallet_forks_category_id = 13875;
        $this->skid_steer_brooms = 13877;
        $this->skid_steer_brush_cutters = 13885;
        $this->vibratory_roller = 13889;
        $this->skid_steer_trencher = 13890;
        $this->bucket_wear_parts = 13893;
        $this->ripper_tooth_wear_parts = 13902;
    }

    public function hooks()
    {
        add_action('wp_ajax_sync_zoho_products', [$this, 'handle_sync_zoho_products']);
        
        // add_action('wp', [$this, 'sync_categories_from_zoho_with_removal']);
        // add_action('wp', [$this, 'fetch_and_create_all_categories_from_zoho']);
        // add_action('wp', [$this, 'delete_all_terms_from_equipment_brand_taxonomy']);
        // add_action('wp', [$this, 'add_terms_to_equipment_brand_taxonomy']);
        // add_action('wp', [$this, 'ck_test']);
        // add_action('admin_init', [$this, 'update_product_descriptions_from_meta']);
        // Hook to run this function, for example, when an admin page loads
        // add_action('admin_init',  [$this, 'update_coupler_type_for_products']);

        // Hook the function to run on a specific action or manually trigger it
        // add_action('wp', [$this, 'update_category_meta_based_on_product_meta']);
        // add_action('wp', [$this, 'list_products']);

        /** Commented on 24-04-2025 */
        // add_action('woocommerce_order_status_completed', [$this, 'update_zoho_inventory_on_woocommerce_events']);
        // add_action('woocommerce_order_status_cancelled', [$this, 'update_zoho_inventory_on_woocommerce_events']);
        // add_action('woocommerce_order_refunded', [$this, 'update_zoho_inventory_on_woocommerce_events']);
        // add_action('woocommerce_reduce_order_stock', [$this, 'update_zoho_inventory_on_woocommerce_events']);
        // add_action('woocommerce_product_set_stock', [$this, 'sync_stock_to_zoho'], 10, 1);
        /** Commented on 24-04-2025 */

        // add_action('wp', [$this, 'ck_test2']);

        /*----------------------------- Schedule weekly Zoho Sync Hooks (Start)------------------------ */
        // register_activation_hook(__FILE__, [$this, 'schedule_weekly_sync']);
        // register_deactivation_hook(__FILE__, [$this, 'clear_scheduled_sync']);
        // add_action('ck_weekly_zoho_sync_event', [$this, 'run_weekly_sync']);
        /*----------------------------- Schedule weekly Zoho Sync Hooks (End)------------------------ */
    }


    /*----------------------------- Schedule weekly Zoho Sync (Start)------------------------ */

    // public function schedule_weekly_sync()
    // {
    //     if (!as_next_scheduled_action('ck_weekly_zoho_sync_event')) {
    //         $timestamp = strtotime('next saturday 2am', current_time('timestamp'));
    //         as_schedule_recurring_action($timestamp, WEEK_IN_SECONDS, 'ck_weekly_zoho_sync_event');
    //     }
    // }

    // public function clear_scheduled_sync()
    // {
    //     as_unschedule_all_actions('ck_weekly_zoho_sync_event');
    // }

    // public function run_weekly_sync()
    // {
    //     $default_category_id = 123; // Replace with your category ID
    //     $page = 1;
    //     $per_page = 100;

    //     $_POST['category'] = $default_category_id;
    //     $_POST['page_num'] = $page;
    //     $_POST['per_page'] = $per_page;

    //     // $this-get_all_the_zoho_items($page_num, $per_page);


    //     // ck_zoho_api_integration()->fetch_and_import_zoho_products();
    // }

    /*----------------------------- Schedule weekly Zoho Sync (End)------------------------ */

    function ck_test2()
    {
        // if ($_SERVER['REMOTE_ADDR'] == '2409:4081:9302:7bac:e985:f49e:392c:ed63') {
        if (!isset($_GET['zoho-dev'])) {
            return;
        }

        $item_id = '5113832000006185003';
        $item_full_detail = $this->ck_get_the_item_detail($item_id);
        echo '<pre>';
        print_r($item_full_detail);
        echo '</pre>';
        die();
?>
        <!-- <div>
            <?php
            $product_id = 7467;
            $updated_stock = 2;
            // $this->create_zoho_sales_order_from_wc($order_id);
            $this->ck_update_item_stock_on_zoho($product_id, $updated_stock);
            ?>
        </div> -->
<?php
        // die();
    }

    function sync_stock_to_zoho($product)
    {
        // Get product data
        $product_id = $product->get_id();
        $updated_stock = $product->get_stock_quantity();
        // Call the Zoho API update function with SKU and updated stock
        $this->ck_update_item_stock_on_zoho($product_id, $updated_stock);
    }

    // Update the zoho inventory on woocommerce event.
    function update_zoho_inventory_on_woocommerce_events($order_id)
    {
        // Retrieve the WooCommerce order
        $order = wc_get_order($order_id);
        // Loop through each item in the order to get product details
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            // Get the current stock quantity in WooCommerce
            $updated_stock = $product->get_stock_quantity();
            // Call the Zoho API update function with SKU and updated stock
            $this->ck_update_item_stock_on_zoho($product->get_id(), $updated_stock);
        }
    }

    function list_products()
    {
        $products_without_attributes = $this->get_products_without_attributes();
        $arr = [];
        if (!empty($products_without_attributes)) {
            foreach ($products_without_attributes as $product_id) {
                $product = wc_get_product($product_id);
                $parent_category_name = $this->get_parent_category_name($product_id);
                $arr[$parent_category_name][] = [
                    'product_id' => $product_id,
                    'sku' => $product->get_sku(),
                    'name' => $product->get_name(),
                ];
                // echo $parent_category_name . '->' . $product_id . '<br>'; // Output the product name
            }
            echo '<pre>';
            print_r($arr);
            echo '</pre>';
            die();
        } else {
            echo 'No products found without the required attributes.';
        }
        die('listed..above');
    }
    function get_parent_category_name($product_id)
    {
        // Get product categories
        $categories = wp_get_post_terms($product_id, 'product_cat');
        if (!empty($categories)) {
            // Loop through the categories to find the parent category
            foreach ($categories as $category) {
                if ($category->parent == 0) { // Check if it's a parent category
                    return $category->name;
                }
            }
        }
        return 'No parent category'; // Return this if no parent category is found
    }
    function get_products_without_attributes()
    {
        // Arguments for WP_Query to fetch products
        $args = array(
            'post_type'      => 'product',
            'posts_per_page' => -1,
            // 'meta_query'     => array(
            //     'relation' => 'OR',
            //     array(
            //         'key'     => '_product_attributes',
            //         'value'   => 'pa_coupler-head-type',
            //         'compare' => 'NOT LIKE'
            //     ),
            //     array(
            //         'key'     => '_product_attributes',
            //         'value'   => 'pa_pin-size',
            //         'compare' => 'NOT LIKE'
            //     ),
            // ),
        );
        $query = new WP_Query($args);
        // Check if products are found
        if ($query->have_posts()) {
            $products = array();
            // Loop through the products
            while ($query->have_posts()) {
                $query->the_post();
                $product_id = get_the_ID();
                // Get product attributes
                $product_attributes = get_post_meta($product_id, '_product_attributes', true);
                // Check if neither pa_coupler-head-type nor pa_pin-size exists
                if (
                    isset($product_attributes['pa_coupler-head-type']) &&
                    !isset($product_attributes['pa_pin-size'])
                ) {
                    $products[] = $product_id;
                }
            }
            // Restore original Post Data
            wp_reset_postdata();
            return $products; // Returns an array of product IDs
        } else {
            return array(); // No products found
        }
    }

    function update_category_meta_based_on_product_meta()
    {
        // update_term_meta('986', '_zoho_compatibility_feature', 1);
        // echo '<pre>';
        // print_r('helooo');
        // echo '</pre>';
        // die();
        $category_id = get_queried_object_id();
        if (12182 == $category_id) {
            // Get all products (adjust query as needed)
            $args = array(
                'post_type'      => 'product',
                'posts_per_page' => -1, // Get all products
                // 'meta_key'       => '_zoho_compatibility_feature',
                // 'meta_value'     => array('true', 'false'), // Match products with true/false values
            );
            $products = new WP_Query($args);
            $arr = [];
            if ($products->have_posts()) {
                while ($products->have_posts()) {
                    $products->the_post();
                    $product_id = get_the_ID();
                    // Get the product meta value
                    $zoho_compatibility = get_post_meta($product_id, '_zoho_compatibility_feature', true);
                    // Get product categories
                    $categories = wp_get_post_terms($product_id, 'product_cat');
                    $categories_arr = [];
                    // Loop through each category and update the category meta
                    if (!empty($categories)) {
                        foreach ($categories as $category) {
                            $category_id = $category->term_id;
                            $categories_arr[] = $category->name;
                            // if (13902 == $category_id) {
                            // if (13902 == $category_id) {
                            //     echo '<pre>';
                            //     print_r($zoho_compatibility);
                            //     echo '</pre>';
                            // }
                            if ($zoho_compatibility) {
                                // Update the category meta with the same key and value
                                $is_updated = update_term_meta("$category_id", '_zoho_compatibility_feature', "$zoho_compatibility");
                                $arr[$category->name] = [$category_id, get_the_ID(), get_the_title(), $zoho_compatibility, $is_updated];
                            } else {
                                // delete_term_meta($category_id, '_zoho_compatibility_feature');
                            }
                            // }
                        }
                    }
                }
            }
            // Reset post data after custom query
            wp_reset_postdata();
            echo 'update zoho';
            echo '<pre>';
            print_r($arr);
            echo '</pre>';
            echo '<pre>';
            print_r(count($arr));
            echo '</pre>';
            die();
        }
    }
    function update_coupler_type_for_products()
    {

        if (!isset($_GET['jma-dev'])) {
            return;
        }

        // Get all products
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => -1,
        );
        $products = get_posts($args);
        foreach ($products as $product) {
            $product_id = $product->ID;
            $this->assign_the_coupler_type($product_id);
        }
        die('done with coupler type..');
    }
    function assign_the_coupler_type($product_id)
    {
        // Mapping rules for coupler types
        $mapping_rules = $this->coupler_head_type_mapping_rule;
        // Get the 'coupler-head-type' attribute for the product
        $coupler_head_type = wc_get_product_terms($product_id, 'pa_coupler-head-type', ['fields' => 'names']);
        $coupler_type_attr_id = $this->add_product_attribute('Coupler Type', 'Coupler Type');
        if (!empty($coupler_head_type)) {
            // Assign terms
            foreach ($coupler_head_type as $term) {
                if (isset($mapping_rules[$term])) {
                    foreach ($mapping_rules[$term] as $key => $coupler_type_term) {
                        // Check if Coupler Type term exists, if not create it
                        $this->add_terms_to_attribute($coupler_type_attr_id, array($coupler_type_term));
                        $this->assign_attribute_to_product($product_id, $coupler_type_attr_id, array("$coupler_type_term"), true);
                    }
                }
            }
        }
    }

    function update_product_descriptions_from_meta()
    {
        $paged = 14;
        $per_page = 40;
        // Arguments for WP_Query to get all products
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => $per_page,
            'post_status' => 'publish',
            'paged' => $paged,
        );
        // Get all products
        $products = new WP_Query($args);
        $arr = [];
        if ($products->have_posts()) {
            while ($products->have_posts()) {
                $products->the_post();
                $product_id = get_the_ID();
                $arr[] = $product_id;
                $zoho_product_overview = get_post_meta($product_id, '_zoho_product_overview', true);
                if ($zoho_product_overview) {
                    // Get the product object
                    $product = wc_get_product($product_id);
                    // Set the new description
                    $product->set_description($zoho_product_overview);
                    // Save the product
                    $product->save();
                }
            }
        }
        // Reset post data
        wp_reset_postdata();
        // Mark the update as done
        update_option('update_product_descriptions_done', 2);
        echo '<pre>';
        print_r($paged);
        echo '</pre>';
        echo '<pre>';
        print_r($arr);
        echo '</pre>';
        die();
    }
    function delete_all_terms_from_equipment_brand_taxonomy()
    {
        $this->delete_all_terms_from_taxonomy_cb('equipment-brand');
    }
    function add_terms_to_equipment_brand_taxonomy()
    {
        $page_number = 3; // Page number
        $per_page = 20; // Number of results per page
        $pageNum = get_option('equipment_brands_page_num');
        //  update_option('equipment_brands_page_num',0);
        //  echo '<pre>';
        //  print_r($pageNum);
        //  echo '</pre>';
        //  die();
        if ($page_number != $pageNum) {
            $brands_n_models = $this->get_brand_details_grouped_by_brand_name($per_page, $page_number);
            $res = [];
            $models_arr = [];
            if ($brands_n_models) {
                foreach ($brands_n_models as $equipment_brand => $models) {
                    if (is_array($models)) {
                        $equipment_brand_slug = 'equipment-brand';
                        // $equipment_brand_updated_name = $equipment_brand;
                        $response = $this->createOrGetTerm($equipment_brand, $equipment_brand_slug);
                        $equipment_brand_parent_id = $response;
                        // Update the ACF field 'original_name'
                        update_field('original_name', $equipment_brand, 'equipment-brand_' . $equipment_brand_parent_id);
                        // $res[$equipment_brand_parent_id][] = $equipment_brand_parent_id;
                        $models_arr[] = $equipment_brand;
                        foreach ($models as $model) {
                            $models_arr[] = $model;
                            // $response = $this->assign_taxonomy_to_product($product_id, $model, $equipment_brand_slug, $equipment_brand_parent_id);
                            $response = $this->createOrGetTerm($model, $equipment_brand_slug, $equipment_brand_parent_id);
                            $res[$equipment_brand_parent_id][] = $response;
                        }
                    }
                }
                update_option('equipment_brands_page_num', $page_number);
            } else {
                echo '<pre>';
                print_r('No results found...');
                echo '</pre>';
                die();
            }
            echo '<pre>';
            print_r($res);
            echo '</pre>';
            echo '<pre>';
            print_r($models_arr);
            echo '</pre>';
            echo '<pre>';
            print_r($brands_n_models);
            echo '</pre>';
            die();
        } else {
            echo '<pre>';
            print_r('Already updated these equipment brands!');
            echo '</pre>';
            die();
        }
    }

    function delete_all_terms_from_taxonomy_cb($taxonomy_name = 'equipment-brand')
    {
        // Get all terms in the specified taxonomy
        $terms = get_terms(array(
            'taxonomy' => $taxonomy_name,
            'hide_empty' => false, // Include terms even if they are not assigned to any products
        ));
        if (!is_wp_error($terms) && !empty($terms)) {
            foreach ($terms as $term) {
                // Delete each term
                wp_delete_term($term->term_id, $taxonomy_name);
            }
        }
        die('died here...' . $taxonomy_name);
    }

    function get_brand_details_grouped_by_brand_name($per_page = 10, $page_number = 1)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'brand_compatibility';
        // Calculate the offset based on pagination parameters
        $offset = ($page_number - 1) * $per_page;
        // Fetch rows from the table with pagination
        $query = $wpdb->prepare("SELECT brand_name, GROUP_CONCAT(model_name) AS models 
                                FROM $table_name 
                                 GROUP BY brand_name 
                                 ORDER BY brand_name 
                                 LIMIT %d OFFSET %d", $per_page, $offset);
        $results = $wpdb->get_results($query, ARRAY_A);
        // Initialize an empty array to hold the grouped data
        $grouped_data = array();
        // Loop through the results and format the grouped data
        foreach ($results as $row) {
            $brand_name = $row['brand_name'];
            $models = explode(',', $row['models']); // Convert comma-separated string to array
            // Assign models to brand_name key
            $grouped_data[$brand_name] = $models;
        }
        return $grouped_data;
    }

    /**
     * Retrieve WooCommerce products by category ID.
     *
     * @param int $category_id Category ID to fetch products from.
     * @return array Array of product objects or empty array if no products found.
     */
    function get_products_by_category_id($category_id)
    {
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => -1,
            'tax_query' => array(
                array(
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $category_id,
                    'operator' => 'IN',
                ),
            ),
        );
        $products_query = new WP_Query($args);
        $products = array();
        if ($products_query->have_posts()) {
            while ($products_query->have_posts()) {
                $products_query->the_post();
                global $product;
                $products[] = $product;
            }
        }
        wp_reset_postdata();
        return $products;
    }

    /**
     * Helper function to fetch attribute values from WC_Product_Attribute
     *
     * @param WC_Product_Attribute $attribute The attribute object.
     * @param int $product_id The product ID.
     * @return array Array of attribute values.
     */
    function get_attribute_value($attribute, $product_id)
    {
        if ($attribute->is_taxonomy()) {
            // For taxonomy attributes (global attributes)
            return wc_get_product_terms($product_id, $attribute->get_name(), array('fields' => 'names'));
        } else {
            // For custom attributes (non-taxonomy)
            return $attribute->get_options();
        }
    }

    function ck_test()
    {
        $product_id = '9831';
        $product = wc_get_product($product_id);
        $attrs = $product->get_attributes();
        $selected_attrs = [];
        foreach ($attrs as $attribute) {
            if ($attribute->get_name() == 'pa_coupler-head-type') {
                $head_type = $this->get_attribute_value($attribute, $product_id)[0];
            }
            if ($attribute->get_name() == 'pa_pin-size') {
                $pin_size = $this->get_attribute_value($attribute, $product_id)[0];
            }
            if ($attribute->get_name() == 'pa_carrier-weight-class') {
                $carrier_weight_class = $this->get_attribute_value($attribute, $product_id)[0];
            }
        }

        $res = $this->get_brand_and_model_by_pin_and_weight($carrier_weight_class, $pin_size, $head_type);
        echo '<pre>';
        print_r($res);
        echo '</pre>';
        die();
    }
    private function createOrGetTerm($term, $equipment_brand_slug, $parent = 0)
    {
        // Check if the term already exists
        $existing_term = term_exists($term, $equipment_brand_slug);
        if ($existing_term !== 0 && $existing_term !== null) {
            $term_id = is_array($existing_term) ? $existing_term['term_id'] : $existing_term;
            // Update the parent if it is different from the specified parent
            if ($parent !== 0) {
                $term_parent = get_term($term_id, $equipment_brand_slug)->parent;
                if ($term_parent != $parent) {
                    wp_update_term($term_id, $equipment_brand_slug, array('parent' => $parent));
                }
            }
            return $term_id;
        }
        // Insert the term if it doesn't exist and set the parent if provided
        $args = array();
        if ($parent !== 0) {
            $args['parent'] = $parent;
        }
        $term_data = wp_insert_term(
            $term,
            $equipment_brand_slug,
            $args
        );
        if (is_wp_error($term_data)) {
            // If there's an error, return the error message
            return $term_data->get_error_message();
        }
        $term_id = $term_data['term_id'];
        return $term_id;
    }
    function get_child_terms($parent_term_id, $taxonomy)
    {
        // Fetch the child terms of the given parent term ID
        $child_terms = get_terms(array(
            'taxonomy' => $taxonomy,
            'parent' => $parent_term_id,
            'hide_empty' => false, // Set to true if you want to hide empty terms
        ));
        // Check if any child terms are found
        if (is_wp_error($child_terms) || empty($child_terms)) {
            return array(); // Return an empty array if no child terms are found
        }
        // Initialize an array to store all child terms
        $all_child_terms = array();
        // Loop through each child term
        foreach ($child_terms as $child_term) {
            // Add the child term to the array
            $all_child_terms[] = $child_term;
            // Recursively fetch and add child terms of the current child term
            $grandchild_terms = $this->get_child_terms($child_term->term_id, $taxonomy);
            if (!empty($grandchild_terms)) {
                $all_child_terms = array_merge($all_child_terms, $grandchild_terms);
            }
        }
        return $all_child_terms;
    }

    function sync_categories_from_zoho_with_removal()
    {
        $page_number = 1; // Start with the first page
        $categories = json_decode($this->get_all_zoho_categories($page_number), true); // Replace with your actual API call

        if (!isset($categories['code']) || $categories['code'] != 0 || empty($categories['categories'])) {
            return; // Stop if API response is invalid
        }

        // Step 1: Fetch all Zoho categories and store their IDs
        $zoho_category_ids = [];
        foreach ($categories['categories'] as $category) {
            $zoho_category_ids[] = $category['category_id'];
        }

        // Step 2: Fetch all existing WordPress product categories with Zoho IDs
        $existing_categories = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'meta_query' => [
                [
                    'key'     => '_zoho_category_id',
                    'compare' => 'EXISTS', // Only fetch categories with Zoho IDs
                ],
            ],
        ]);

        // Step 3: Find categories to remove
        $categories_to_remove = [];
        foreach ($existing_categories as $existing_category) {
            $zoho_id = get_term_meta($existing_category->term_id, '_zoho_category_id', true);
            if (!in_array($zoho_id, $zoho_category_ids)) {
                $categories_to_remove[] = $existing_category->term_id;
            }
        }

        // Step 4: Remove the categories that are no longer in Zoho
        foreach ($categories_to_remove as $term_id) {
            wp_delete_term($term_id, 'product_cat'); // Delete the category
        }

        // Step 5: Sync existing or create new categories as in the earlier function
        foreach ($categories['categories'] as $category) {
            // Check if the category exists by its `_zoho_category_id`
            $existing_category = get_terms([
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'meta_query' => [
                    [
                        'key'   => '_zoho_category_id',
                        'value' => $category['category_id'],
                    ],
                ],
            ]);

            $parent_id = 0; // Default parent is root level
            if ($category['parent_category_id'] != -1) {
                // Fetch parent category by `_zoho_category_id`
                $parent_category = get_terms([
                    'taxonomy'   => 'product_cat',
                    'hide_empty' => false,
                    'meta_query' => [
                        [
                            'key'   => '_zoho_category_id',
                            'value' => $category['parent_category_id'],
                        ],
                    ],
                ]);

                if (!empty($parent_category) && !is_wp_error($parent_category)) {
                    $parent_id = $parent_category[0]->term_id;
                }
            }

            if (!empty($existing_category) && !is_wp_error($existing_category)) {
                // If the category exists, check for updates
                $existing_term_id = $existing_category[0]->term_id;

                // Update name if it has changed
                if ($existing_category[0]->name !== $category['name']) {
                    wp_update_term($existing_term_id, 'product_cat', [
                        'name' => $category['name'],
                    ]);
                }

                // Update parent if it has changed
                $current_parent_id = get_term($existing_term_id, 'product_cat')->parent;
                if ($current_parent_id != $parent_id) {
                    wp_update_term($existing_term_id, 'product_cat', [
                        'parent' => $parent_id,
                    ]);
                }
            } else {
                // If the category does not exist, create a new one
                $new_category = wp_insert_term($category['name'], 'product_cat', [
                    'slug'   => sanitize_title($category['name']),
                    'parent' => $parent_id,
                ]);

                if (!is_wp_error($new_category)) {
                    $new_term_id = $new_category['term_id'];

                    // Add Zoho meta data to the new category
                    update_term_meta($new_term_id, '_zoho_category_id', $category['category_id']);
                    update_term_meta($new_term_id, 'order', $category['sibling_order']);
                }
            }
        }
    }

    // function fetch_and_create_all_categories_from_zoho()
    // {
    //     $arr = [];
    //     $page_number = 1;
    //     $categories = json_decode($this->get_all_zoho_categories($page_number), true);
    //     echo '<pre>';
    //     print_r($categories);
    //     echo '</pre>';
    //     die();
    //     $cat_arr = [];
    //     if (isset($categories['code']) && $categories['code'] == 0) {
    //         foreach ($categories['categories'] as $category) {
    //             $category_name = $category['name'];
    //             $cat_arr[] = $category_name;
    //             $category_id = $this->create_category_if_not_found($category_name);
    //             $arr[] = $category_id;
    //             update_term_meta($category_id, 'order', $category['sibling_order']);
    //             update_term_meta($category_id, '_zoho_category_id', $category['category_id']);
    //             if ($category['parent_category_id'] != -1) {
    //                 $parent_category_id = $this->get_the_parent_taxonomy($category['parent_category_id']);
    //                 if ($parent_category_id) {
    //                     $update_parent = wp_update_term(
    //                         $category_id, // Child Category ID
    //                         'product_cat', // Taxonomy
    //                         array(
    //                             'parent' => $parent_category_id, // Assign new parent category ID
    //                         )
    //                     );
    //                     update_term_meta($category_id, '_zoho_parent_category_id', $category['category_id']);
    //                 }
    //             }
    //             // }
    //         }
    //     }
    // }

    function get_the_parent_taxonomy($zoho_item_id)
    {
        $args = array(
            'taxonomy' => 'product_cat', // Taxonomy name for product categories
            'hide_empty' => false,
            'meta_query' => array(
                array(
                    'key' => '_zoho_category_id', // Replace 'category_meta_key' with the actual meta key for the category
                    'value' => $zoho_item_id, // Replace 'category_meta_value' with the actual meta value for the category
                ),
            ),
        );
        $categories = get_terms($args);
        if (!empty($categories) && !is_wp_error($categories)) {
            return $categories[0]->term_id;
        }
        return false;
    }
    // Get all categories from the zoho inventory.
    function get_all_zoho_categories($page_number = 1)
    {
        $access_token = $this->get_access_token();
        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => 'https://www.zohoapis.com/inventory/v1/categories?organization_id=' . $this->organization_id . '&page=' . $page_number,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => array(
                'Authorization: Zoho-oauthtoken ' . $access_token
            ),
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        return $response;
    }

    // Sync zoho products to the woocommerce store.
    function handle_sync_zoho_products()
    {
        check_ajax_referer('sync_zoho_nonce', 'nonce');
        $response = $this->fetch_and_import_zoho_products();
        wp_send_json($response);
    }

    public function get_all_the_zoho_items($page_num, $per_page, $category_id = null)
    {
        $access_token = $this->get_access_token();
        $api_endpoint = 'https://www.zohoapis.com/inventory/v1/items';
        $args = [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 20,
        ];

        $url = add_query_arg([
            'organization_id' => $this->organization_id,
            'page'            => $page_num,
            'per_page'        => $per_page,
        ], $api_endpoint);

        if (!empty($category_id)) {
            $query_args['category_id'] = $category_id;
        }

        $response = wp_remote_get($url, $args);
        if (is_wp_error($response)) {
            error_log('Zoho API Error: ' . $response->get_error_message());
            return json_encode([
                'message' => 'error',
                'error'   => $response->get_error_message(),
            ]);
        }

        return wp_remote_retrieve_body($response);
    }

    // Fetch sub categories.
    function fetch_subcategories($parent_category_id)
    {
        // Get all child categories of the selected parent category
        $child_categories = get_terms([
            'taxonomy' => 'product_cat',
            'parent'   => $parent_category_id,
            'hide_empty' => false,
        ]);
        $zoho_item_ids[] = get_term_meta($parent_category_id, '_zoho_category_id', true);
        if (!empty($child_categories)) {
            foreach ($child_categories as $child_category) {
                $zoho_item_ids[] = get_term_meta($child_category->term_id, '_zoho_category_id', true);
            }
        }
        return $zoho_item_ids;
    }
    
    function ck_create_product($item_id, $product_info, &$existing_products_arr)
    {
        global $wpdb;

        // ✅ Check if the SKU already exists in any status (including Trash)
        $existing_product_id = $wpdb->get_var($wpdb->prepare("
        SELECT post_id FROM {$wpdb->postmeta} AS pm
        INNER JOIN {$wpdb->posts} AS p ON pm.post_id = p.ID
        WHERE pm.meta_key = '_sku'
        AND pm.meta_value = %s
        AND p.post_type = 'product'
    ", $product_info['sku']));

        // ✅ If product is found but is in the Trash, restore it
        if ($existing_product_id) {
            $existing_product = get_post($existing_product_id);

            if ($existing_product->post_status === 'trash') {
                // Restore product from Trash
                wp_update_post([
                    'ID'          => $existing_product_id,
                    'post_status' => 'publish'
                ]);
            }

            // Load existing product
            $product = wc_get_product($existing_product_id);
            $existing_products_arr[] = $existing_product_id;
        } else {
            // Create a new product if not found
            $product = new WC_Product();
        }

        // ✅ Update product details
        $price = isset($product_info['sales_rate']) ? $product_info['sales_rate'] : $product_info['rate'];
        $product->set_regular_price($price);

        if ($product_info['sku']) {
            $product->set_sku($product_info['sku']);
        }

        // ✅ Ensure the product gets the correct title and slug
        $title = array_reduce($product_info['custom_fields'] ?? [], function ($carry, $field) {
            return $field['field_id'] === '5113832000000187251' ? $field['value'] : $carry;
        }, '');

        $slug = sanitize_title($title);
        $unique_slug = wp_unique_post_slug($slug, $product->get_id(), 'publish', 'product', 0);

        if ($product->get_slug() !== $unique_slug) {
            $product->set_slug($unique_slug);
        }

        // ✅ Save product
        $product_id = $product->save();

        // ✅ Fetch item image from Zoho if it's a new product
        // if (!$existing_product_id) {
        //     $this->get_zoho_item_image_and_insert($item_id, $product->get_id());
        // }

        // ✅ Hide product if status is not "active"
        if (isset($product_info['status']) && $product_info['status'] !== 'active') {
            $product->set_catalog_visibility('hidden');
        } else {
            $visibility = $product->get_catalog_visibility();
            if ($visibility == 'hidden') {
                $product->set_catalog_visibility('visible');
            }
        }

        return $product;
    }

    function set_product_category($product_id, $category_name, $category_zoho_id)
    {
        // Assign category.
        $category_id = $this->create_category_if_not_found($category_name);
        // Get existing categories assigned to the product
        $existing_categories = [];
        // Add the new category to the existing categories array
        $new_categories = array_merge($existing_categories, array($category_id));
        wp_set_post_terms($product_id, $new_categories, 'product_cat');
        update_term_meta($category_id, '_zoho_category_id', $category_zoho_id);
        $parent_category_id = $this->get_parent_category_if_exists($category_id);
        if ($parent_category_id) {
            // Add the parent category to the new categories array
            $new_categories = array_merge($new_categories, array($parent_category_id));
            wp_set_post_terms($product_id, $new_categories, 'product_cat');
        }
    }

    function set_category_as_product_attribute($attr_name, $product_id, $category_name)
    {
        //Add category as product attribute also.
        $attr_id = $this->add_product_attribute($attr_name, $attr_name);
        $this->add_terms_to_attribute($attr_id, array($category_name));
        $this->assign_attribute_to_product($product_id, $attr_id, array($category_name));
    }

    // Manage product stock.
    function manage_product_stock($product_id, $available_for_sale_stock)
    {
        update_post_meta($product_id, '_manage_stock', 'yes'); // Ensure stock management is enabled
        if ($available_for_sale_stock > 0) {
            update_post_meta($product_id, '_stock_status', 'instock');
            // Update the stock quantity
            update_post_meta($product_id, '_stock', $available_for_sale_stock);
            // Optionally, you may want to update other related stock meta fields as well
        } else {
            update_post_meta($product_id, '_stock_status', 'outofstock');
            update_post_meta($product_id, '_stock', 0); // Explicitly set stock to 0
        }

        // Force WooCommerce to recalculate stock status
        // wc_delete_product_transients($product_id);
        // wc_update_product_stock_status($product_id);
    }

    function update_product_meta($product_id, $product_info)
    {
        update_post_meta($product_id, '_zoho_item_full_detail', $product_info);
        update_post_meta($product_id, '_zoho_item_id', $product_info['item_id']);
        // update_post_meta($product_id, '_zoho_group_id', $product_info['group_id']);
        // update_post_meta($product_id, '_zoho_group_name', $product_info['group_name']);
        update_post_meta($product_id, '_zoho_brand', $product_info['brand']);
        update_post_meta($product_id, '_zoho_item_type', $product_info['item_type']);
        update_post_meta($product_id, '_zoho_purchase_description', $product_info['purchase_description']);
        update_post_meta($product_id, '_zoho_purchase_rate', $product_info['purchase_rate']);
        update_post_meta($product_id, '_zoho_product_type', $product_info['product_type']);
        update_post_meta($product_id, '_zoho_is_taxable', $product_info['is_taxable']);
        update_post_meta($product_id, '_zoho_stock_on_hand', $product_info['stock_on_hand']);
        // update_post_meta($product_id, '_zoho_pin_size', $product_info['attribute_option_name2']);
        // update_post_meta($product_id, '_zoho_carrier_weight_class', $product_info['attribute_option_name3']);
    }

    // Set woocommerce product dimensions.
    function set_product_dimensions($product_id, $dimensions)
    {
        $weight = $dimensions['weight'];
        $length = $dimensions['length'];
        $width = $dimensions['width'];
        $height = $dimensions['height'];
        // Update product weight
        update_post_meta($product_id, '_weight', $weight);
        // Update product dimensions
        update_post_meta($product_id, '_length', $length);
        update_post_meta($product_id, '_width', $width);
        update_post_meta($product_id, '_height', $height);
    }

    // Add product attributes from zoho.
    function add_product_attibutes_from_zoho($product_id, $product_info, &$fist_to_excluded, $coupler_head_type)
    {
        $pin_size = '';
        $carrier_weight_class = '';
        $zoho_attr_array = ['Pin size', 'Carrier Weight Class', 'Carrier Weight Class ', 'Fork Size', 'Energy Class', 'Hammer Type:', 'Compaction Width', 'Auger Bit Size', 'Broom Size', 'Rake Size', 'Brush Size', 'Chisel Bit Size', 'size', 'Saw Length', 'Impulse Force', 'Pin Diameter', 'Pin Length', 'Part Number', 'Style', 'Side', 'Bucket Size', 'Tooth Number', 'Serie', 'Tooth Style', 'Tooth Pin Number', 'Tooth Pin Style', 'Pin Number'];
        for ($i = 1; $i < 4; $i++) {
            if (isset($product_info['attribute_option_name' . $i]) && !empty($product_info['attribute_option_name' . $i])) {
                if (!empty($product_info['attribute_name' . $i]) && in_array($product_info['attribute_name' . $i], $zoho_attr_array)) {
                    $attrName = $product_info['attribute_name' . $i];
                    $attrName = ($attrName == 'Hammer Type:') ? 'Hammer Type' : $attrName;
                    $attrName = ($attrName == 'Carrier Weight Class ') ? 'Carrier Weight Class' : $attrName;
                    //Set product attribute like 'Pin size', Carrier Weight and Fork size.
                    $attr_id = $this->add_product_attribute($attrName, $attrName);
                    $this->add_terms_to_attribute($attr_id, array($product_info['attribute_option_name' . $i]));
                    $this->assign_attribute_to_product($product_id, $attr_id, array($product_info['attribute_option_name' . $i]));
                    if ($attrName == 'Pin size') {
                        $pin_size = $product_info['attribute_option_name' . $i];
                    }
                    if ($attrName == 'Carrier Weight Class' || $attrName == 'Carrier Weight Class ') {
                        $carrier_weight_class = $product_info['attribute_option_name' . $i];
                    }
                }
            }
        }
        if ($carrier_weight_class) {
            $product = wc_get_product($product_id);
            $attrs = $product->get_attributes();
            $machine_types = [];
            if ($attrs) {
                foreach ($attrs as $attribute) {
                    if ($attribute->get_name() == 'pa_machine-type') {
                        $machine_types = $this->get_attribute_value($attribute, $product_id);
                    }
                }
            }
            if ($machine_types) {
                $brands_n_models = $this->get_brand_and_model_by_pin_and_weight($product);
                if ($brands_n_models) {
                    update_post_meta($product_id, '_fits_to_brands_n_models', $brands_n_models);
                } else {
                    $fist_to_excluded[$product_id] = $carrier_weight_class;
                }
            }
        }
    }

    // Fetch and import products from zoho.
    function fetch_and_import_zoho_products()
    {
        $response = [];
        $result = [];
        $total_synced_item = 0;
        $page_number = $_POST['page_num'];
        $per_page = $_POST['per_page'];
        $selected_category_id = intval($_POST['category']);
        $zoho_category_ids = $this->fetch_subcategories($selected_category_id);
        $has_more_pages = 1;
        $cat_arr = [];
        $items_group = json_decode($this->get_all_the_zoho_items($page_number, $per_page), true);
        // $items_group = json_decode($this->get_all_the_zoho_items($zoho_category_ids[1], $page_number, $per_page), true);
        // echo '<pre>';
        // print_r($zoho_category_ids);
        // echo '</pre>';
        // echo '<pre>';
        // print_r(count($items_group['items']));
        // echo '</pre>';
        // echo '<pre>'; //5113832000001152358
        // print_r($items_group['items']);
        // echo '</pre>';
        // die();
        $existing_products_arr  = [];
        $fist_to_excluded  = [];
        if (isset($items_group['message']) && $items_group['message'] == 'success') {
            if (isset($items_group['items']) && !empty($items_group['items'])) {
                foreach ($items_group['items'] as $item) {
                    $cat_arr[] = $item['category_id'];
                    if (isset($item['category_id']) && in_array($item['category_id'], $zoho_category_ids)) {  //  Heavy Duty Bucket bucket products only.

                        $item_id = $item['item_id'];
                        $item_full_detail = $this->ck_get_the_item_detail($item_id); //5113832000000216019
                        $sku_or_item_id = isset($item_full_detail['detail']['sku']) ? $item_full_detail['detail']['sku'] : $item_id;

                        if (!isset($item_full_detail['detail']['sku']) || empty($item_full_detail['detail']['sku'])) {

                            $message = "Item moved to trash because item is not active.";
                            $status = "Skipped - Manual Sync";
                            add_zoho_sync_log($item_id, $message, $item_full_detail, $status);
                            continue;
                        }

                        if (is_array($item_full_detail) && $item_full_detail['status']) {
                            $product_info = $item_full_detail['detail'];
                            // Check the status of the product
                            if (isset($product_info['status']) && $product_info['status'] !== 'active') {
                                // $inactive_products = get_option('_zoho_inactive_items');
                                // $inactive_products[] = array(
                                //     'item_id' => $product_info['item_id'],
                                //     'status' => $product_info['status']
                                // );
                                // update_option('_zoho_inactive_items', $inactive_products);
                                $existing_product_id = wc_get_product_id_by_sku($product_info['sku']);
                                if ($existing_product_id) {
                                    // Delete the existing product
                                    // wp_delete_post($existing_product_id, true);
                                    wp_trash_post($existing_product_id);

                                    $message = "Item moved to trash because item is not active.";
                                    $status = "Trashed - Manual Sync";
                                    add_zoho_sync_log($item_id, $message, $product_info, $status);
                                } else {

                                    $message = "Item is not active on zoho and not found on the website as well.";
                                    $status = "Skipped - Manual Sync";
                                    add_zoho_sync_log($item_id, $message, $product_info, $status);
                                }
                                continue;
                            }

                            // Create new product.
                            $product = $this->ck_create_product($item_id, $product_info, $existing_products_arr);
                            $product_id = $product->get_id();
                            $product_category_name = '';
                            if (isset($product_info['category_name']) && !empty($product_info['category_name'])) {
                                // Assign product category.
                                $this->set_product_category($product_id, $product_info['category_name'], $product_info['category_id']);
                                $product_category_name = $product_info['category_name'];
                            }

                            // Manage product stock.
                            if (isset($product_info['actual_available_for_sale_stock'])) {
                                $this->manage_product_stock($product_id, $product_info['actual_available_for_sale_stock']);
                            }

                            // Assign brand
                            $brand = 'JMA'; //$product_info['brand'];
                            $taxonomy_name = 'brand';
                            $this->assign_taxonomy_to_product($product_id, $brand, $taxonomy_name);
                            // Set category as product attributes.
                            if (isset($product_info['category_name']) && !empty($product_info['category_name'])) {
                                $category_attr_name = $this->get_category_attribute_name($selected_category_id);
                                if (!empty($category_attr_name)) {
                                    // Set category as product attributes.
                                    $this->set_category_as_product_attribute($category_attr_name, $product_id, $product_info['category_name']);
                                }
                            }
                            // update all meta for woocommerce product from the zoho item.
                            $this->update_product_meta($product_id, $product_info);

                            // Set the product as free shipping as it passes the criteria
                            $this->set_as_free_shipment_if_the_item_is_freeshipping($product_id);

                            // Set the product as Freight shipping as it passes the criteria
                            $this->set_as_freight_shipment_if_the_item_is_non_free_ltl($product_id);

                            // Set product dimensions.
                            if (isset($product_info['package_details']) && !empty($product_info['package_details'])) {
                                $dimensions = $product_info['package_details'];
                                $this->set_product_dimensions($product_id, $dimensions);
                            }
                            $coupler_head_type = '';
                            $product_overview = '';
                            $is_website_title = false;
                            if (isset($product_info['custom_fields']) && !empty($product_info['custom_fields'])) {
                                foreach ($product_info['custom_fields'] as $custom_field) {
                                    // update product review.



                                    /**---- This Condition has been disregarded on client demand at 10th Dec 2025 -----**/
                                    /* 
                                    if ($custom_field['field_id'] == '5113832000002004092' && $custom_field['value'] == 'Discontinued') {
                                        wp_trash_post($product_id);

                                        $message = "Item moved to trash because item discontinued.";
                                        $status = "Trashed - Manual Sync";
                                        add_zoho_sync_log($item_id, $message, $product_info, $status);

                                        continue;
                                    } 
                                     */


                                    // Set Website title as a product title.
                                    if ($custom_field['field_id'] == '5113832000000187251') {
                                        $is_website_title = true;
                                        $product->set_name($custom_field['value']);
                                    }
                                    // Set Rear Pin Size.
                                    if ($custom_field['field_id'] == '5113832000001416033') {
                                        $rear_pin_attr_id = $this->add_product_attribute('Rear Pin Size (mm)', 'Rear Pin Size (mm)');
                                        $this->add_terms_to_attribute($rear_pin_attr_id, array($custom_field['value']));
                                        $this->assign_attribute_to_product($product_id, $rear_pin_attr_id, array($custom_field['value']));
                                    }

                                    // Set Website Subtitle Only.
                                    if ($custom_field['field_id'] == '5113832000000187263') {
                                        update_post_meta($product_id, '_zoho_website_subtitle', $custom_field['value']);
                                    }
                                    // update product review.
                                    if ($custom_field['field_id'] == '5113832000000123011') {
                                        update_post_meta($product_id, '_zoho_product_overview', $custom_field['value']);
                                        $product->set_description($custom_field['value']);
                                    }
                                    // update Fit to.
                                    if ($custom_field['field_id'] == '5113832000001317001') {
                                        update_post_meta($product_id, '_zoho_compatibility_feature', $custom_field['value']);
                                        // Update the category meta with the same key and value
                                        // update_term_meta($category_id, '_zoho_compatibility_feature', $zoho_compatibility);
                                    }
                                    // update Fit to.
                                    if ($custom_field['field_id'] == '5113832000000114090') {
                                        update_post_meta($product_id, '_zoho_fits_to', $custom_field['value']);
                                    }
                                    // Assign tag "Attachment Type" to the product.
                                    if ($custom_field['field_id'] == '5113832000001095009') {
                                        update_post_meta($product_id, '_zoho_attachment_type', $custom_field['value_formatted']);
                                        // $tag_name = $custom_field['value_formatted'];
                                        /*if (!empty($custom_field['value']) && is_array($custom_field['value'])) {
                                            if (in_array('Mini Excavator Attachment', $custom_field['value']) && !in_array('Excavator Attachment', $custom_field['value'])) {
                                                // Add 'Excavator Attachment' to the product in case if there is Mini Excavator, because we need to treat Mini Excavator as Excavator also as per the requirement.
                                                $custom_field['value'][] = 'Excavator Attachment';
                                            }
                                        }*/
                                        $coupler_head_type_attr_id = $this->add_product_attribute('Machine Type', 'Machine Type');
                                        $this->add_terms_to_attribute($coupler_head_type_attr_id, array($custom_field['value']));
                                        $this->assign_attribute_to_product($product_id, $coupler_head_type_attr_id, $custom_field['value']);
                                        if (!empty($custom_field['value']) && is_array($custom_field['value'])) {
                                            $all_attachment_term_ids = [];
                                            $all_machine_type_ids = []; 
                                            foreach ($custom_field['value'] as $machine_type_name) {
                                                // ck_zoho_api_integration()->assign_taxonomy_to_product($product_id, $machine_type_name, 'machine-type');

                                                // 1. Get/Create the Machine Type ID
                                                $m_type_id = ck_zoho_api_integration()->get_or_create_term_id($machine_type_name, 'machine-type');
                                                if ($m_type_id) {
                                                    $all_machine_type_ids[] = (int)$m_type_id;
                                                }

                                                // Collect attachment-category terms
                                                $term_ids = ck_zoho_api_integration()->get_attachment_category_term_ids(
                                                    $machine_type_name,
                                                    $product_category_name
                                                );

                                                $all_attachment_term_ids = array_merge($all_attachment_term_ids, $term_ids);
                                            }

                                            // --- SYNC MACHINE TYPES ---
                                            // Using 'false' as the last parameter tells WordPress to OVERWRITE, not append.
                                            wp_set_object_terms(
                                                $product_id,
                                                array_unique($all_machine_type_ids),
                                                'machine-type',
                                                false 
                                            );

                                            // Remove duplicates
                                            $all_attachment_term_ids = array_unique($all_attachment_term_ids);
                
                                            // 🔥 Assign ONCE — replace all previous attachment-category terms
                                            wp_set_object_terms(
                                                $product_id,
                                                $all_attachment_term_ids,
                                                'attachment-category',
                                                false
                                            );
                                        }
                                    }
                                    // Add "View Manual" to the product.
                                    if ($custom_field['field_id'] == '5113832000001095739') {
                                        update_post_meta($product_id, '_zoho_view_manual', $custom_field['value_formatted']);
                                        update_post_meta($product_id, '_zoho_view_manual_id', $custom_field['value']);
                                    }
                                    // Coupler head type as an attribute.
                                    if ($custom_field['field_id'] == '5113832000001228861') {
                                        if (isset($custom_field['value']) && !empty($custom_field['value'])) {
                                            $coupler_head_type_attr_id = $this->add_product_attribute('Coupler Head Type', 'Coupler Head Type');
                                            $this->add_terms_to_attribute($coupler_head_type_attr_id, array($custom_field['value']));
                                            $this->assign_attribute_to_product($product_id, $coupler_head_type_attr_id, array($custom_field['value']));
                                            $this->assign_the_coupler_type($product_id); // Assign the coupler type attribute on the basis of coupler head type.
                                        }
                                        $coupler_head_type = $custom_field['value'];
                                        $taxonomy_name = 'coupler-head-type';
                                        $this->assign_taxonomy_to_product($product_id, $coupler_head_type, $taxonomy_name);
                                    }
                                    // Product width as an attribute for Concrete Pulverizers Category.
                                    if ($custom_field['field_id'] == '5113832000001434484') {
                                        if (isset($custom_field['value']) && !empty($custom_field['value'])) {
                                            $product_width_attr_id = $this->add_product_attribute('Product Width (in)', 'Product Width (in)');
                                            $this->add_terms_to_attribute($product_width_attr_id, array($custom_field['value']));
                                            $this->assign_attribute_to_product($product_id, $product_width_attr_id, array($custom_field['value']));
                                        }
                                    }
                                }
                            }

                            if (!$is_website_title) {
                                error_log('No Website Title for the Zoho Item ' . $sku_or_item_id);
                                wp_trash_post($product_id);

                                $message = "Item moved to trash because of Website title absence.";
                                $status = "Trashed - Manual Sync";
                                add_zoho_sync_log($item_id, $message, $product_info, $status);
                                continue;
                            }

                            // Add product attributes from zoho.
                            $this->add_product_attibutes_from_zoho($product_id, $product_info, $fist_to_excluded, $coupler_head_type);
                            $product_id = $product->save();
                            // $total_products = get_option('total_zoho_item_synced_for_' . $selected_category_id);
                            // if (is_array($total_products)) {
                            //     $total_products[] = $product_id;
                            //     update_option('total_zoho_item_synced_for_' . $selected_category_id, $total_products);
                            // } else {
                            //     $total_products = [$product_id];
                            //     update_option('total_zoho_item_synced_for_' . $selected_category_id, 1);
                            // }

                            $message = "Item synced successfully.";
                            $status = "Success - Manual Sync";
                            add_zoho_sync_log($item_id, $message, $product_info, $status);

                            $total_synced_item = $total_synced_item + 1;
                        } else {
                            $message = "Item does not contain status or proper information #$item_id (Item or Sku $sku_or_item_id).";
                            $status = "Skipped - Manual Sync";
                            add_zoho_sync_log($item_id, $message, $item_full_detail, $status);
                        }
                    }
                }
            }
            $existing_products_arr_count = count($existing_products_arr);
            if ($items_group['page_context']['has_more_page']) {
                $response['data'] =  array(
                    'code' => $items_group['code'],
                    'items_synced' => $total_synced_item,
                    'total_updated_items' => $existing_products_arr,
                    'fist_to_excluded' => $fist_to_excluded,
                    'total_updated_items_count' => $existing_products_arr_count,
                    'total_synced_item' => $total_synced_item,
                    'has_more_page' => $has_more_pages,
                    'cat_arr' => $cat_arr,
                    'result' => $result,
                    'zoho_category_ids' => $zoho_category_ids,
                    'page_context' => array('has_more_page' => $items_group['page_context']),
                );
                $response['success'] =  true;
            } else if ($items_group['code'] == 0 && !$items_group['page_context']['has_more_page']) {
                $response['data'] =  array(
                    'error_code' => $items_group['code'],
                    'message' => 'No product synced, detail : ' . $items_group['message'],
                    'total_updated_items' => $existing_products_arr,
                    'fist_to_excluded' => $fist_to_excluded,
                    'total_updated_items_count' => $existing_products_arr_count,
                    'total_synced_item' => $total_synced_item,
                    'items_synced' => $total_synced_item,
                    'cat_arr' => $cat_arr,
                    'result' => $result,
                    'zoho_category_ids' => $zoho_category_ids,
                    'page_context' => array('has_more_page' => $items_group['page_context']),
                );
                $response['success'] =  true;
            } else {
                $response['data'] =  array(
                    'error_code' => $items_group['code'],
                    'message' => 'No product synced, detail : ' . $items_group['message'],
                    'fist_to_excluded' => $fist_to_excluded,
                    'total_updated_items' => $existing_products_arr,
                    'total_updated_items_count' => $existing_products_arr_count,
                    'total_synced_item' => $total_synced_item,
                    'items_synced' => $total_synced_item,
                    'cat_arr' => $cat_arr,
                    'result' => $result,
                    'zoho_category_ids' => $zoho_category_ids,
                    'page_context' => array('has_more_page' => $items_group['page_context']),
                );
                $response['success'] =  false;
            }
        } else {
            $response['data'] =  array(
                'error_code' => $items_group['code'],
                'message' => 'No product synced, detail : ' . $items_group['message'],
                'total_synced_item' => $total_synced_item,
                'error_out' => 'yes',
                'cat_arr' => $cat_arr,
                'result' => $result,
                'zoho_category_ids' => $zoho_category_ids,
            );
            $response['success'] =  false;
        }
        return  $response;
    }

    function get_attachment_category_term_ids($machine_type_name, $product_category_name)
    {
        $term_ids = [];

        // Step 1: Look up machine type & product category
        $machine_type = get_term_by('name', $machine_type_name, 'machine-type');
        $product_category = get_term_by('name', $product_category_name, 'product_cat');

        if (!$machine_type || !$product_category) {
            return [];
        }

        $machine_type_name_clean = str_replace(' Attachment', '', $machine_type->name);

        // Step 2: Resolve parent product category
        if ($product_category->parent) {
            $parent_category = get_term($product_category->parent, 'product_cat');
        } else {
            $parent_category = $product_category;
        }

        // Step 3: Parent attachment-category term
        $parent_term_name = "{$machine_type_name_clean} {$parent_category->name}";
        $parent_term_slug = sanitize_title($parent_term_name);

        $parent_attachment_term = get_term_by('name', $parent_term_name, 'attachment-category');

        if (!$parent_attachment_term) {
            $new_parent = wp_insert_term($parent_term_name, 'attachment-category', [
                'slug' => $parent_term_slug,
            ]);

            if (is_wp_error($new_parent)) {
                return [];
            }

            $parent_term_id = $new_parent['term_id'];

            update_term_meta($parent_term_id, 'origin_machine_type_id', $machine_type->term_id);
            update_term_meta($parent_term_id, 'origin_product_category_id', $parent_category->term_id);
            update_term_meta($parent_term_id, 'origin_machine_type', $machine_type->name);
            update_term_meta($parent_term_id, 'origin_product_category', $parent_category->name);
        } else {
            $parent_term_id = $parent_attachment_term->term_id;
        }

        $term_ids[] = $parent_term_id;

        // Step 4: Child term (if applicable)
        if ($product_category->parent) {
            $child_term_name = "{$machine_type_name_clean} {$product_category->name}";
            $child_term_slug = sanitize_title($child_term_name);

            $child_attachment_term = get_term_by('name', $child_term_name, 'attachment-category');

            if (!$child_attachment_term) {
                $new_child = wp_insert_term($child_term_name, 'attachment-category', [
                    'slug'   => $child_term_slug,
                    'parent' => $parent_term_id,
                ]);

                if (is_wp_error($new_child)) {
                    return $term_ids;
                }

                $child_term_id = $new_child['term_id'];

                update_term_meta($child_term_id, 'origin_machine_type_id', $machine_type->term_id);
                update_term_meta($child_term_id, 'origin_product_category_id', $product_category->term_id);
                update_term_meta($child_term_id, 'origin_machine_type', $machine_type->name);
                update_term_meta($child_term_id, 'origin_product_category', $product_category->name);
            } else {
                $child_term_id = $child_attachment_term->term_id;
            }

            $term_ids[] = $child_term_id;
        }

        return $term_ids;
    }

    // Assign custom taxonomy i.e. attachment-category to the product.
    function assign_attachment_category_to_product($product_id, $machine_type_name, $product_category_name)
    {
        // Step 1: Look up the machine type and product category terms
        $machine_type = get_term_by('name', $machine_type_name, 'machine-type');
        $product_category = get_term_by('name', $product_category_name, 'product_cat');

        if (!$machine_type || !$product_category) {
            return new WP_Error('term_lookup_failed', 'Machine type or product category not found.');
        }

        $machine_type_name_clean = str_replace(' Attachment', '', $machine_type->name);

        // Step 2: Create/get parent attachment-category term
        if ($product_category->parent) {
            $parent_category = get_term($product_category->parent, 'product_cat');
        } else {
            $parent_category = $product_category;
        }

        $parent_term_name = "{$machine_type_name_clean} {$parent_category->name}";
        $parent_term_slug = sanitize_title($parent_term_name);

        $parent_attachment_term = get_term_by('name', $parent_term_name, 'attachment-category');

        if (!$parent_attachment_term) {
            $new_parent = wp_insert_term($parent_term_name, 'attachment-category', [
                'slug' => $parent_term_slug,
            ]);

            if (is_wp_error($new_parent)) {
                return $new_parent;
            }

            $parent_term_id = $new_parent['term_id'];

            // Save meta
            update_term_meta($parent_term_id, 'origin_machine_type_id', $machine_type->term_id);
            update_term_meta($parent_term_id, 'origin_product_category_id', $parent_category->term_id);
            update_term_meta($parent_term_id, 'origin_machine_type', $machine_type->name);
            update_term_meta($parent_term_id, 'origin_product_category', $parent_category->name);
        } else {
            $parent_term_id = $parent_attachment_term->term_id;
        }

        // Step 3: Create/get child term (if it's a child category)
        $term_ids = [$parent_term_id];

        if ($product_category->parent) {
            $child_term_name = "{$machine_type_name_clean} {$product_category->name}";
            $child_term_slug = sanitize_title($child_term_name);

            $child_attachment_term = get_term_by('name', $child_term_name, 'attachment-category');

            if (!$child_attachment_term) {
                $new_child = wp_insert_term($child_term_name, 'attachment-category', [
                    'slug' => $child_term_slug,
                    'parent' => $parent_term_id,
                ]);

                if (is_wp_error($new_child)) {
                    return $new_child;
                }

                $child_term_id = $new_child['term_id'];

                update_term_meta($child_term_id, 'origin_machine_type_id', $machine_type->term_id);
                update_term_meta($child_term_id, 'origin_product_category_id', $product_category->term_id);
                update_term_meta($child_term_id, 'origin_machine_type', $machine_type->name);
                update_term_meta($child_term_id, 'origin_product_category', $product_category->name);
            } else {
                $child_term_id = $child_attachment_term->term_id;
            }

            $term_ids[] = $child_term_id;
        }

        // Step 4: Assign both terms (parent and possibly child) to the product
        wp_set_object_terms($product_id, $term_ids, 'attachment-category', true);

        return true;
    }

    // Check if the item is free shipping item & set it as free shipping.
    function set_as_free_shipment_if_the_item_is_freeshipping($product_id)
    {
        // Check if the product is Ground
        $is_ground = $this->is_ground_shipping_item($product_id); // Replace with your actual function
        // Check if the product is Free
        $is_free = $this->is_free_shipment_item($product_id); // Replace with your actual function

        // If product is NOT Ground and IS Free, set shipping class to "free-ltl"
        if (!$is_ground && $is_free) {
            wp_set_object_terms($product_id, 'free-ltl', 'product_shipping_class');
        }
    }

    // Check if the item is freight shipping item & set it as freight shipping.
    function set_as_freight_shipment_if_the_item_is_non_free_ltl($product_id)
    {
        // Check if the product is Freight
        if (!$this->is_free_shipment_item($product_id)) {
            if (!$this->is_ground_shipping_item($product_id)) {
                wp_set_object_terms($product_id, 'freight-shipping-item', 'product_shipping_class', false);
            }
        }
    }

    /**
     * Check if the item belongs to the free shipping class.
     *
     * @param int $product_id The ID of the product to check.
     * @return bool True if the product qualifies for free shipping, false otherwise.
     */
    public function is_free_shipment_item($product_id, &$is_exist_in_LTL_skus = false)
    {
        $product = wc_get_product($product_id);
        $direct_free_skus = ['7037301', '7697267', '7637261', '7237419', '7217417', '7187414', '7257124', '7227121', '7677265', '7617259', '7567254', '7417437', '7717269', '7267125', '7247123', '7727270', '7657263', '7587256', '7397435', '7577255', '7987495', '7987498', '7207218', '7607159', '7907189', '7757174', '7597158', '7747173', '7777275', '7857283', '7747272', '7887286', '7817279', '7877285', '7787276', '7727468', '7277423', '7337429', '7707268', '7047499', '7867185', '7557154', '7977295', '7037300'];
        if (in_array($product->get_sku(), $direct_free_skus)) {
            return true;
        }

        // Some below wear part products that will be considered in LTL Freight Shipping.
        $product_LTL_skus = ['7477047', '7467046', '7457045', '7397039', '7437043', '7447044', '7417041', '7427042', '7407040'];

        if (in_array($product->get_sku(), $product_LTL_skus)) {
            $is_exist_in_LTL_skus = true;
            return false;
        }

        // Category IDs
        $wear_parts_cat = [RIPPER_TOOTH_WEAR_PARTS, BUCKET_WEAR_PARTS_CATEGORY];

        // IDs for specific bucket subcategories
        $free_ship_bucket_subcategory = [
            '987', // digging-buckets
            '990', // trenching-buckets
            '997'  // banana-bucket
        ];

        $bucket_pins = [BUCKET_PIN_CATEGORY]; // ID for Bucket Pins

        $hammer_categories = [HAMMERS_CATEGORY]; // IDs for hammer categories

        $quick_couplers = [QUICK_COUPLERS_TYPE]; // ID for Quick Couplers

        $ripper_tooth = [RIPPER_TOOTH_CATEGORY]; // ID for Ripper Tooth

        $hammer_chisel_bits = [HAMMER_CHISEL_BITS_CATEGORY]; // ID for Hammer Chisel Bits

        // Get the product categories and machine-type terms associated with the product
        $product_categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
        $machine_types = get_the_terms($product_id, 'machine-type');

        // Initialize machine type flags
        $is_mini_excavator_attachment_product = false;
        $is_skid_steer_attachment_product = false;
        $is_backhoe_loader_attachment_product = false;

        // Check the machine-type terms
        if (!empty($machine_types) && !is_wp_error($machine_types)) {
            foreach ($machine_types as $machine_type) {
                if ($machine_type->slug === 'mini-excavator-attachment') {
                    $is_mini_excavator_attachment_product = true;
                    break;
                }

                if ($machine_type->slug === 'skid-steer-attachment') {
                    $is_skid_steer_attachment_product = true;
                    break;
                }

                if ($machine_type->slug === 'backhoe-loader-attachment') {
                    $is_backhoe_loader_attachment_product = true;
                    break;
                }
            }
        }

        // Rule 1: Backhoe Loader Attachments always qualify for free shipping
        if ($is_backhoe_loader_attachment_product) {
            return true;
        }

        // Rule 2: Mini Excavator Attachments with specific bucket subcategories
        if ($is_mini_excavator_attachment_product && array_intersect($product_categories, $free_ship_bucket_subcategory)) {
            return true;
        }

        // Rule 3: Wear Parts Categories (excluding Bucket Pins)
        if (array_intersect($product_categories, $wear_parts_cat)) {
            return true;
        }

        // Rule 4: Skid Steer Attachments excluding Hammer Categories
        if ($is_skid_steer_attachment_product && !array_intersect($product_categories, $hammer_categories)) {
            return true;
        }

        // Rule 5: Mini Excavator Attachments excluding Quick Couplers
        if ($is_mini_excavator_attachment_product && !array_intersect($product_categories, $quick_couplers)) {
            return true;
        }

        // Rule 6: Mini Excavator Attachments excluding Ripper Tooth
        if ($is_mini_excavator_attachment_product && !array_intersect($product_categories, $ripper_tooth)) {

            return true;
        }

        // SKUs eligible for free shipping when in Hammer Chisel Bits category
        $free_ship_skus = ['7357233', '7487246', '7347232', '7477245'];

        // Rule 7: Specific Hammer Chisel Bits SKUs
        if (array_intersect($product_categories, $hammer_chisel_bits)) {
            if (in_array($product->get_sku(), $free_ship_skus)) {
                return true;
            }
        }

        // If no conditions are met, return false
        return false;
    }

    public function is_ground_shipping_item($product_id)
    {

        $product = wc_get_product($product_id);
        $product_categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));

        // Some below wear part products that will be considered in LTL Freight Shipping.
        $product_LTL_skus = ['7477047', '7467046', '7457045', '7397039', '7437043', '7447044', '7417041', '7427042', '7407040'];
        if (in_array($product->get_sku(), $product_LTL_skus)) {
            return false;
        }

        // Don't check the categories of these product, they are always free.
        // $direct_free_skus = ['7037301'];
        // if (in_array($product->get_sku(), $direct_free_skus)) {
        //     return true;
        // }

        // Category IDs
        $wear_parts_cat = [RIPPER_TOOTH_WEAR_PARTS, BUCKET_WEAR_PARTS_CATEGORY];
        if (array_intersect($product_categories, $wear_parts_cat)) {
            return true;
        }
        return false;
    }

    function remove_product_tags($product_id)
    {
        // Get all tags associated with the product
        $tags = wp_get_object_terms($product_id, 'product_tag', array('fields' => 'ids'));
        // Remove all tags from the product
        if (!empty($tags) && !is_wp_error($tags)) {
            wp_remove_object_terms($product_id, $tags, 'product_tag');
        }
    }
    public function get_category_attribute_name($selected_category_id)
    {
        $category_attr_name = '';
        // Hammer category.
        if ($selected_category_id == $this->hammer_category_id) {
            $category_attr_name = 'Hammer Type';
        }
        // Bucket Type category.
        if ($selected_category_id == $this->bucket_category_id) {
            $category_attr_name = 'Bucket Type';
        }
        // Auger bits category.
        if ($selected_category_id == $this->auger_bits_category_id) {
            $category_attr_name = 'Auger Type';
        }
        // Grapples category.
        if ($selected_category_id == $this->grapples_category_id) {
            $category_attr_name = 'Grapples Type';
        }
        // Thumbs category.
        if ($selected_category_id == $this->thumbs_category_id) {
            $category_attr_name = 'Thumbs Type';
        }
        // Hammers Chisel Bits category.
        if ($selected_category_id == $this->hammer_chisel_bits) {
            $category_attr_name = 'Chisel Bit Type';
        }
        // Quick Couplers Bits category.
        if ($selected_category_id == $this->quick_coupler_category_id) {
            $category_attr_name = 'Quick Coupler Type';
        }
        // Skeed Steer Brooms category.
        if ($selected_category_id == $this->skid_steer_brooms) {
            $category_attr_name = 'Broom Type';
        }
        // Bucket Wear Parts category.
        if ($selected_category_id == $this->bucket_wear_parts) {
            $category_attr_name = 'Bucket Wear Part';
        }
        // Ripper Tooth Wear Parts category.
        if ($selected_category_id == $this->ripper_tooth_wear_parts) {
            $category_attr_name = 'Ripper Wear Part';
        }
        // Rakes category.
        if ($selected_category_id == $this->rakes_category_id) {
            $category_attr_name = 'Rake Type';
        }
        return $category_attr_name;
    }
    function get_width_range($weight_class)
    {
        // Use regex to extract the numbers from the string
        if (preg_match('/(\d+\.?\d*)-(\d+\.?\d*)\s*t[oO][nN][sS]?/i', $weight_class, $matches)) {
            return array(
                'min_width' => (float)$matches[1],
                'max_width' => (float)$matches[2]
            );
        }
        return null;
    }
    function get_attributes($product)
    {
        $selected_attrs = [];
        $selected_attrs['pin_size'] = '';
        $selected_attrs['rear_pin_size'] = '';
        $selected_attrs['head_type'] = '';
        $selected_attrs['coupler_type'] = '';
        $product_id = $product->get_id();
        $attrs = $product->get_attributes();
        foreach ($attrs as $attribute) {
            if ($attribute->get_name() == 'pa_coupler-head-type') {
                $selected_attrs['head_type'] = $this->get_attribute_value($attribute, $product_id);
            }
            if ($attribute->get_name() == 'pa_pin-size') {
                $selected_attrs['pin_size'] = $this->get_attribute_value($attribute, $product_id);
            }
            if ($attribute->get_name() == 'pa_rear-pin-size-mm') {
                $selected_attrs['rear_pin_size'] = $this->get_attribute_value($attribute, $product_id);
            }

            if ($attribute->get_name() == 'pa_carrier-weight-class') {
                $selected_attrs['carrier_weight_class'] = $this->get_attribute_value($attribute, $product_id);
            }

            if ($attribute->get_name() == 'pa_machine-type') {
                $selected_attrs['machine_type'] = $this->get_attribute_value($attribute, $product_id);
            }
        }
        return $selected_attrs;
    }

    function get_brand_and_model_by_pin_and_weight($product)
    {
        global $wpdb;

        $attributes = $this->get_attributes($product);
        // $front_pin_size = $attributes['front_pin_size'][0];
        $carrier_weight_class = !empty($attributes['carrier_weight_class']) ? $attributes['carrier_weight_class'][0] : "";
        $pin_size = !empty($attributes['pin_size']) ? $attributes['pin_size'][0] : "";
        $rear_pin_size = !empty($attributes['rear_pin_size']) ? $attributes['rear_pin_size'][0] : "";
        $coupler_head_type = !empty($attributes['head_type']) ? $attributes['head_type'][0] : "";
        $machineTypes = !empty($attributes['machine_type']) ? $attributes['machine_type'] : [];
        $cat_ids = $product->get_category_ids();
        $is_thumb =  (is_array($cat_ids) && in_array(THUMBS_CATEGORY, $cat_ids));

        if (empty($pin_size) && empty($coupler_head_type) && !$is_thumb) {
            return [];
        }

        // Machine type mapping
        $machineType_mapping = [
            'Backhoe Loader Attachment' => 'Backhoe Loader',
            'Excavator Attachment' => 'Excavator',
            'Mini Excavator Attachment' => 'Mini Excavator',
        ];

        // Convert the input machine types to their database values
        $dbMachineTypes = [];
        foreach ($machineTypes as $machineType) {
            if (isset($machineType_mapping[$machineType])) {
                $dbMachineTypes[] = $machineType_mapping[$machineType];
            }
        }

        // Ensure we have valid machine types
        if (empty($dbMachineTypes)) {
            return [];
        }

        $table_name = $wpdb->prefix . 'brand_compatibility';

        $carrier_weight_class = $this->remove_spaces_around_hyphen($carrier_weight_class);
        $pin_size = $this->remove_mm_unit($pin_size);

        // Parse the weight class to get min and max carrier weight
        $width_range = $this->get_width_range($carrier_weight_class);
        if (!$width_range) {
            return [];
        }

        $min_width = $width_range['min_width'];
        $max_width = $width_range['max_width'];

        $sql = "
            SELECT brand_name, model_name
            FROM $table_name
            WHERE (carrier_weight_class_min <= %f AND carrier_weight_class_max >= %f)
        ";

        $query_args = [$max_width, $min_width];


        // Add OR conditions for each machine type
        $sql .= " AND (";
        $machineTypeConditions = [];
        foreach ($dbMachineTypes as $type) {
            $machineTypeConditions[] = "attachment_types = %s";
            $query_args[] = $type;
        }
        $sql .= implode(" OR ", $machineTypeConditions) . ")";

        // Check if any machine type is "Backhoe Loader" to include `rear_pin` in the query
        $is_backhoe_loader = ($coupler_head_type == 'Backhoe Pin On Style') ? true : false; //in_array('Backhoe Loader', $dbMachineTypes);

        // Modify the query based on the machine type
        if ($is_backhoe_loader  && !$is_thumb) {
            // Include both `front_pin` and `rear_pin` for Backhoe Loader
            if (!empty($pin_size)) {
                $sql .= " AND front_pin = %f AND rear_pin = %f";
                $query_args[] = $pin_size;
                $query_args[] = $rear_pin_size; // Assuming rear_pin is the same as front_pin for simplicity, adjust as needed
            }
        } else {
            // Only include `front_pin` for other machine types
            if (!empty($pin_size)) {
                $sql .= " AND front_pin = %f";
                $query_args[] = $pin_size;
            }
        }

        // Add coupler type conditions
        $coupler_style_mapping = [
            'Bobcat X-Change Coupler' => 'bobcat_head_style',
            'Pin On Coupler' => 'pin_on_head_style',
            'Deere Wedge Lock Coupler' => 'jd_head_style',
        ];

        if ($is_thumb) {
            // Don't Match the head type style in case of Thumbs.
        } else {
            if (isset($this->coupler_head_type_mapping_rule[$coupler_head_type])) {
                $coupler_types = $this->coupler_head_type_mapping_rule[$coupler_head_type];
                if (is_array($coupler_types) && !empty($coupler_types)) {
                    $coupler_type = $coupler_types[0];

                    if (!isset($coupler_style_mapping[$coupler_type])) {
                        error_log("Invalid coupler type: $coupler_type for head type: $coupler_head_type");
                        return [];
                    }

                    $coupler_style_column = $coupler_style_mapping[$coupler_type];
                    $sql .= " AND $coupler_style_column = 1";
                } else {
                    error_log("Invalid or empty coupler types for head type: $coupler_head_type");
                    return [];
                }
            } else {
                error_log("Coupler head type mapping rule not found for: $coupler_head_type");
                return [];
            }
        }

        // Order the results by brand name
        $sql .= " ORDER BY brand_name";

        // Prepare and execute the SQL query
        $query = $wpdb->prepare($sql, ...$query_args);
        $results = $wpdb->get_results($query, ARRAY_A);

        $response = [];
        if ($results) {
            foreach ($results as $result) {
                $response[$result['brand_name']][] = $result['model_name'];
            }
        }

        return $response;
    }

    // Remove unit i.e. 'mm' from the pin size and return the integer value.
    function remove_mm_unit($value)
    {
        // Replace "mm" with an empty string
        $cleaned_value = str_replace('mm', '', $value);
        // Return the cleaned value
        return $cleaned_value;
    }

    /**
     * Remove spaces around the hyphen in a range string.
     *
     * @param string $value The input string with a range.
     * @return string The string with spaces removed around the hyphen.
     */
    function remove_spaces_around_hyphen($value)
    {
        // Use a regular expression to find and replace the pattern
        $pattern = '/(\d+)\s*-\s*(\d+)/';
        $replacement = '$1-$2';
        // Replace the pattern in the input string
        $cleaned_value = preg_replace($pattern, $replacement, $value);
        return $cleaned_value;
    }

    // Reusable recursive delete helper
    function jma_recursive_delete_dir($dir_path)
    {
        if (!is_dir($dir_path)) return;

        $files = array_diff(scandir($dir_path), ['.', '..']);
        foreach ($files as $file) {
            $full_path = $dir_path . DIRECTORY_SEPARATOR . $file;
            if (is_dir($full_path)) {
                $this->jma_recursive_delete_dir($full_path);
            } else {
                unlink($full_path);
            }
        }
        rmdir($dir_path);
    }

    // Get item image from the Zoho via API using item ID.
    function get_zoho_item_image_and_insert($item_id, $product_id)
    {
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/jma-zoho-image-sync-logs';
        wp_mkdir_p($log_dir);
        $log_file = $log_dir . '/image-sync-debug.log';

        $log = function ($msg) use ($log_file) {
            file_put_contents($log_file, '[' . current_time('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
        };

        $zip_path     = $upload_dir['basedir'] . "/zoho-item-images/zoho_images_{$item_id}.zip";
        $extract_path = $upload_dir['basedir'] . "/zoho-item-images/zoho_images_extracted_{$item_id}";

        $api_endpoint = $this->api_domain . '/inventory/v1/items/' . $item_id . '/images?organization_id=' . $this->organization_id;
        $access_token = $this->get_access_token();

        $log("START item={$item_id} product={$product_id}");

        $response = wp_remote_get($api_endpoint, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
            ],
            'timeout' => 180, // optional, in seconds
        ]);

        if (is_wp_error($response)) {
            $log("❌ Error: WP HTTP API error: " . $response->get_error_message());
            $log(print_r($response, true));
            return 'failed';
        }

        $response_body = wp_remote_retrieve_body($response);

        if (!$response_body) {
            $log("❌ Error: Empty response body from Zoho");
            $log(print_r($response, true));
            return 'failed';
        }

        $json = json_decode($response_body, true);
        if (!empty($json['code']) && $json['code'] == 43) {
            $log("❌ Error: Zoho API Rate limit hit error for item $item_id: See the response in next line.");
            $log(print_r($json, true));
            return 'rate_limit';
        }

        file_put_contents($zip_path, $response_body);
        if (!file_exists($extract_path)) mkdir($extract_path, 0755, true);

        $zip = new ZipArchive;
        if ($zip->open($zip_path) !== TRUE) {
            $log("❌ Error: ZIP open failed, See the api response in the next line.");
            $log(print_r($response, true));
            return 'failed';
        }

        $zip->extractTo($extract_path);
        $zip->close();

        $images = glob($extract_path . "/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}", GLOB_BRACE);
        if (empty($images)) {
            $log("⚠ Error: No images inside ZIP");
            return 'no_attachments';
        }

        $attachment_ids = [];
        foreach ($images as $img) {
            $file_name = basename($img);
            $upload = wp_upload_bits($file_name, null, file_get_contents($img));

            if ($upload['error']) {
                $log("❌ Error: Upload error {$file_name}: {$upload['error']}");
                continue;
            }

            $attach_id = wp_insert_attachment([
                'post_mime_type' => mime_content_type($upload['file']),
                'post_title'     => sanitize_file_name($file_name),
                'post_status'    => 'inherit',
                'post_parent'    => $product_id
            ], $upload['file']);

            if (!$attach_id || is_wp_error($attach_id)) {
                $log("❌ Error: Attachment insert failed for {$file_name}");
                continue;
            }

            require_once ABSPATH . 'wp-admin/includes/image.php';
            $meta = wp_generate_attachment_metadata($attach_id, $upload['file']);
            wp_update_attachment_metadata($attach_id, $meta);

            $attachment_ids[] = $attach_id;
        }

        // ✅ Log grouped success line
        if (!empty($attachment_ids)) {
            $log("✔ Attachments created: " . implode(', ', $attachment_ids));
        } else {
            $log("❌ Error: No valid attachments created");
            return 'failed';
        }

        set_post_thumbnail($product_id, $attachment_ids[0]);
        update_post_meta($product_id, '_product_image_gallery', implode(',', array_slice($attachment_ids, 1)));

        $log("✔ Product {$product_id} updated with images: " . implode(',', $attachment_ids));

        @unlink($zip_path);
        $this->jma_recursive_delete_dir($extract_path);

        return 'success';
    }



    /**
     * Get the parent category ID by child category name in WooCommerce.
     *
     * @param string $child_category_name The name of the child category.
     * @return int|null The ID of the parent category, or null if not found.
     */
    function get_parent_category_id_by_name($child_category_name)
    {
        // Get the term object for the child category by name
        $child_category = get_term_by('name', $child_category_name, 'product_cat');
        if (!$child_category || is_wp_error($child_category)) {
            return null; // Return null if the category does not exist or there's an error
        }
        // Get the parent ID
        $parent_id = $child_category->parent;
        return $parent_id ? $parent_id : null; // Return the parent ID or null if it's a top-level category
    }

    /**
     * Get the parent category ID by child category ID in WooCommerce.
     *
     * @param int $child_category_id The ID of the child category.
     * @return int|null The ID of the parent category, or null if not found.
     */
    function get_parent_category_if_exists($child_category_id)
    {
        // Get the term object for the child category
        $child_category = get_term($child_category_id, 'product_cat');
        if (!$child_category || is_wp_error($child_category)) {
            return null; // Return null if the category does not exist or there's an error
        }
        // Get the parent ID
        $parent_id = $child_category->parent;
        return $parent_id ? $parent_id : null; // Return the parent ID or null if it's a top-level category
    }
    
    // Function to assign a taxonomy term to a product
    function assign_taxonomy_to_product($product_id, $term_value, $taxonomy_name, $parent_term_id = 0)
    {
        $response = [];
        $taxonomy = $taxonomy_name; //'brand';
        $term = term_exists($term_value, $taxonomy);
        // If the term doesn't exist, create it
        if ($term === 0 || $term === null) {
            $term = wp_insert_term($term_value, $taxonomy, array('parent' => $parent_term_id));
        }
        // Get the term ID
        if (!is_wp_error($term)) {
            $term_id = is_array($term) ? $term['term_id'] : $term->term_id;
        } else {
            // Handle error
            return;
        }
        // Get the current terms of the product for the given taxonomy
        $current_terms = wp_get_object_terms($product_id, $taxonomy, array('fields' => 'slugs'));
        // Add the new term to the list of current terms
        $current_terms[] = $term_value;
        // Assign all terms to the product
        $response['result'] = wp_set_object_terms($product_id, $current_terms, $taxonomy, false);
        $response['term_id'] = $term_id;
        return $response;
    }

    // Modified to just ensure the term exists and return the ID
    function get_or_create_term_id($term_value, $taxonomy_name, $parent_term_id = 0)
    {
        $term = term_exists($term_value, $taxonomy_name);
        
        // If the term doesn't exist, create it
        if ($term === 0 || $term === null) {
            $term = wp_insert_term($term_value, $taxonomy_name, array('parent' => $parent_term_id));
        }
        
        if (!is_wp_error($term)) {
            return is_array($term) ? $term['term_id'] : $term->term_id;
        }
        
        return false;
    }

    // Assign "Attachment type" as a tag.
    function assign_tag_to_product($product_id, $tags)
    {
        $taxonomy = 'product_tag';
        $tags = is_array($tags) ? $tags : array($tags);
        if (!empty($tags)) {
            foreach ($tags as $tag_name) {
                // Check if the term exists and get the term ID
                $term = term_exists($tag_name, $taxonomy);
                if ($term === 0 || $term === null) {
                    // If the term doesn't exist, create it
                    $term = wp_insert_term($tag_name, $taxonomy);
                }
                // Get the term ID
                if (!is_wp_error($term)) {
                    $term_id = is_array($term) ? $term['term_id'] : $term->term_id;
                } else {
                    // Handle error
                    return;
                }
                // Assign the term to the product
                wp_set_object_terms($product_id, $tag_name, $taxonomy);
            }
        }
    }

    function add_product_attribute($name, $slug)
    {
        $taxonomy_name = wc_attribute_taxonomy_name($slug);
        if (taxonomy_exists($taxonomy_name)) {
            return wc_attribute_taxonomy_id_by_name($slug);
        }
        //logg("Creating a new Taxonomy! `".$taxonomy_name."` with name/label `".$name."` and slug `".$slug.'`');
        $attribute_id = wc_create_attribute(array(
            'name'         => $name,
            'slug'         => $slug,
            'type'         => 'select',
            'order_by'     => 'menu_order',
            'has_archives' => false,
        ));
        //Register it as a wordpress taxonomy for just this session. Later on this will be loaded from the woocommerce taxonomy table.
        register_taxonomy(
            $taxonomy_name,
            apply_filters('woocommerce_taxonomy_objects_' . $taxonomy_name, array('product')),
            apply_filters('woocommerce_taxonomy_args_' . $taxonomy_name, array(
                'labels'       => array(
                    'name' => $name,
                ),
                'hierarchical' => true,
                'show_ui'      => false,
                'query_var'    => true,
                'rewrite'      => false,
            ))
        );
        //Clear caches
        delete_transient('wc_attribute_taxonomies');
        return $attribute_id;
    }

    function add_terms_to_attribute($attribute_id, $terms)
    {
        $taxonomy_name = wc_attribute_taxonomy_name_by_id($attribute_id);
        foreach ($terms as $termArray) {
            if (is_array($termArray)) {
                foreach ($termArray as $key => $term) {
                    if (!term_exists($term, $taxonomy_name)) {
                        wp_insert_term($term, $taxonomy_name);
                    }
                }
            } else {
                if (!term_exists($termArray, $taxonomy_name)) {
                    $result = wp_insert_term($termArray, $taxonomy_name);
                }
            }
        }
    }
    function assign_attribute_to_product($product_id, $attribute_id, $terms, $is_true = false)
    {
        $taxonomy_name_by_id = wc_attribute_taxonomy_name_by_id($attribute_id);
        $product = wc_get_product($product_id);
        if ($product) {
            // $attributes = $product->get_attributes();
            $attributes_data = get_post_meta($product_id, '_product_attributes', true);
            $attributes_data = is_array($attributes_data) ? $attributes_data : array();
            $attributes_data[$taxonomy_name_by_id] = array(
                'name'         => $taxonomy_name_by_id,
                'value'        => '',
                'position'     => 0,
                'is_visible'   => 1,
                'is_variation' => 0,
                'is_taxonomy'  => 1,
            );
            wp_set_object_terms($product_id, $terms, $taxonomy_name_by_id, $is_true);
            update_post_meta($product_id, '_product_attributes', $attributes_data);
        }
    }

    public function create_category_if_not_found($category_name)
    {
        // Check if the category exists
        $category = get_term_by('name', $category_name, 'product_cat');
        if ($category === false) {
            // Category not found, create it
            $category_args = array(
                'cat_name' => $category_name,
                'category_description' => '',
                'category_nicename' => sanitize_title($category_name),
                'category_parent' => '',
                'taxonomy' => 'product_cat',
            );
            $category = wp_insert_term(
                $category_name,
                'product_cat',
                $category_args
            );
            if (is_wp_error($category)) {
                // Error occurred while creating the category
                echo 'Error creating category: ' . $category->get_error_message();
            } else {
                // Category created successfully, get the category ID
                $category_id = $category['term_id'];
            }
        } else {
            // Category already exists, get the category ID
            $category_id = $category->term_id;
        }
        return $category_id;
    }

    // Update the item stock on the zoho inventory.
    public function ck_update_item_stock_on_zoho($product_id, $updated_stock)
    {
        $item_id = get_post_meta($product_id, '_zoho_item_id', true);
        $item_full_detail = $this->ck_get_the_item_detail($item_id); //5113832000000216019

        if ($item_full_detail['status']) {
            $item_info = $item_full_detail['detail'];
            $purchase_rate = $item_info['purchase_rate'];
        } else {
            $purchase_rate = get_post_meta($product_id, '_zoho_purchase_rate', true);
        }

        $curl = curl_init();
        // $opening_rate = floatval(10 * $updated_stock);
        $post_data = [
            'initial_stock' => (int)$updated_stock,
            'initial_stock_rate' => $purchase_rate,
        ];
        // Encode with additional options to ensure compatibility
        $json_postdata = json_encode($post_data, JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);
        $access_token = $this->get_access_token();
        curl_setopt_array($curl, array(
            CURLOPT_URL => 'https://www.zohoapis.com/inventory/v1/items/' . $item_id . '?organization_id=' . $this->organization_id,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => $json_postdata,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Zoho-oauthtoken ' . $access_token,
                'Content-Type: application/json'
            ),
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        update_post_meta($product_id, '_updated_stock_response', $response);
    }

    public function ck_get_the_item_detail($item_id)
    {
        $curl = curl_init();
        $result = [];
        $access_token = $this->get_access_token();
        curl_setopt_array($curl, array(
            CURLOPT_URL => $this->api_domain . '/inventory/v1/items/' . $item_id . '?organization_id=' . $this->organization_id,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => array(
                'Authorization: Zoho-oauthtoken ' . $access_token
            ),
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        if ($response) {
            // update_option('_zoho_items_response', $response);
            $decoded_response = json_decode($response, true);
            if ($decoded_response['message'] == 'success') {
                $result['status'] = true;
                $result['detail'] = $decoded_response['item'];
            } else {
                $result['status'] = false;
                $result['status'] = $response;
                $result['detail'] = $decoded_response['message'];
            }
        } else {
            $result['status'] = false;
            $result['response'] = $response;
            $result['detail'] = 'Error in Curl operation.';
        }
        return $result;
    }

    public function ck_list_all_the_items_group($page_num = 1, $per_page = 10)
    {
        $curl = curl_init();
        $access_token = $this->get_access_token();
        // $api_endpoint = $this->api_domain . '/inventory/v1/itemgroups?organization_id=' . $this->organization_id . '&page=' . $page_num . '&per_page=' . $per_page;
        $api_endpoint = $this->api_domain . '/inventory/v1/itemgroups?organization_id=' . $this->organization_id . '&page=' . $page_num;
        curl_setopt_array($curl, array(
            CURLOPT_URL => $api_endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => array(
                'Authorization: Zoho-oauthtoken ' . $access_token
            ),
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        return $response;
    }

    public function generate_new_access_token()
    {
        $curl = curl_init();
        $post_fields =  array(
            'client_id' => "$this->client_id",
            'client_secret' => "$this->client_secret",
            'redirect_uri' => "$this->redirect_uri",
            'code' => "$this->grant_token",
            'grant_type' => 'authorization_code'
        );
        curl_setopt_array($curl, array(
            CURLOPT_URL => $this->account_domain . '/oauth/v2/token',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => $post_fields,
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        return $response;
    }

    public function get_access_token()
    {
        $zoho_token_detail = get_option('zoho_api_token_detail');
        if (is_array($zoho_token_detail) && !empty($zoho_token_detail)) {
            $current_time = time();
            $token_creation_time = $zoho_token_detail['created_time'];
            $expiry_time = $zoho_token_detail['expires_in'];
            if (($current_time - $token_creation_time) > $expiry_time) {
                $this->refresh_token = $zoho_token_detail['refresh_token'];
                $curl = curl_init();
                curl_setopt_array($curl, array(
                    CURLOPT_URL => $this->account_domain . '/oauth/v2/token',
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_ENCODING => '',
                    CURLOPT_MAXREDIRS => 10,
                    CURLOPT_TIMEOUT => 0,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                    CURLOPT_CUSTOMREQUEST => 'POST',
                    CURLOPT_POSTFIELDS => array(
                        'client_id' => $this->client_id,
                        'client_secret' => $this->client_secret,
                        'refresh_token' => $this->refresh_token,
                        'grant_type' => 'refresh_token'
                    ),
                ));
                $response = curl_exec($curl);
                curl_close($curl);
                $token_detail = json_decode($response, true);
                $zoho_token_detail['access_token'] = $token_detail['access_token'];
                $zoho_token_detail['created_time'] = time();
                $zoho_token_detail['expires_in'] = $token_detail['expires_in'];
                update_option('zoho_api_token_detail', $zoho_token_detail);
                $access_token = $token_detail['access_token'];
            } else {
                $access_token = $zoho_token_detail['access_token'];
            }
        } else {
            $access_token_detail = json_decode($this->generate_new_access_token(), true);
            if (isset($access_token_detail['access_token'])) {
                $access_token = $access_token_detail['access_token'];
                $access_token_detail['created_time'] = time();
                update_option('zoho_api_token_detail', $access_token_detail);
            }
        }
        return $access_token;
    }
    public function ck_list_all_the_items()
    {
        $curl = curl_init();
        $access_token = $this->get_access_token();
        curl_setopt_array($curl, array(
            CURLOPT_URL => $this->api_domain . '/inventory/v1/items?organization_id=' . $this->organization_id,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => array(
                'Authorization: Zoho-oauthtoken ' . $access_token
            ),
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        // update_option('last_list_all_the_items_group', $response);
        return $response;
    }
    // Function to get Zoho Integration settings
    function get_zoho_credentials()
    {
        $organization_id = get_option('zoho_organization_id');
        $crm_organization_id = get_option('zoho_crm_organization_id');
        $client_id = get_option('zoho_client_id');
        $client_secret = get_option('zoho_client_secret');
        $grant_token = get_option('zoho_grant_token');
        return array(
            'client_id' => $client_id,
            'organization_id' => $organization_id,
            'crm_organization_id' => $crm_organization_id,
            'client_secret' => $client_secret,
            'grant_token' => $grant_token
        );
    }
} // Class ends

function ck_zoho_api_integration()
{
    return Zoho_api_integration::get_instance();
}
ck_zoho_api_integration();
