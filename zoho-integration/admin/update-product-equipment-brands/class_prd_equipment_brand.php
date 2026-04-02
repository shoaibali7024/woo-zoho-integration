<?php
class Assign_Brands_Models
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_custom_woocommerce_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('wp_ajax_update_brands_and_models_to_product_meta', [$this, 'update_brands_and_models_to_product_meta_callback']);
        add_action('wp_ajax_assign_brands_models', [$this, 'assign_brands_models_callback']);

        // Run function on Admin Init
        add_action('admin_init', [$this, 'ck_delete_unnecessary_brands_and_models']);


        // add_action('wp', array($this, 'ck_test_eq'));
        // add_action('admin_init', array($this, 'ck_test'));
        // add_action('wp', array($this, 'update_brand_and_models_to_every_product_meta'));
        // add_action('wp', array($this, 'remove_brand_and_models_from_every_product'));
        // add_action('wp', array($this, 'remove_coupler_type_from_all_products'));
        // add_action('wp', array($this, 'assign_rear_pin_to_every_product'));
        // add_action('wp', array($this, 'list_products_with_slug_pattern'));
        // add_action('wp', array($this, 'move_products_without_sku_to_trash_batch'));

    }
    function move_products_without_sku_to_trash_batch()
    {
        $batch_size = 20;
        global $wpdb;
        // Query to get product IDs with no SKU
        $product_ids = $wpdb->get_col("
            SELECT p.ID FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_sku'
            WHERE p.post_type = 'product'
            AND p.post_status = 'publish'
            AND (pm.meta_value IS NULL OR pm.meta_value = '')
            LIMIT $batch_size
        ");
        if (empty($product_ids)) {
            return "No products without SKU found.";
        }
        $count = count($product_ids);
        // Move products to trash
        foreach ($product_ids as $product_id) {
            wp_trash_post($product_id);
        }
        return "Moved {$count} products without SKU to trash.";
    }
    // function move_products_without_sku_to_trash()
    // {
    //     // Set args to find products with no SKU
    //     $args = [
    //         'post_type'      => 'product',
    //         'posts_per_page' => -1, // Get all products
    //         'meta_query'     => [
    //             [
    //                 'key'     => '_sku',
    //                 'value'   => '',
    //                 'compare' => '=' // Find products where SKU is empty
    //             ]
    //         ]
    //     ];
    //     $query = new WP_Query($args);
    //     $count = 0;
    //     if ($query->have_posts()) {
    //         while ($query->have_posts()) {
    //             $query->the_post();
    //             $product_id = get_the_ID();
    //             wp_trash_post($product_id); // Move product to trash
    //             $count++;
    //         }
    //         wp_reset_postdata();
    //     }
    //     echo "Moved {$count} products without SKU to trash.";
    // }

    function update_brands_and_models_to_product_meta_callback()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'update_brands_models_meta')) {
            wp_send_json_error(['message' => 'Invalid nonce.']);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized access.']);
        }
        $category_id = isset($_POST['category_id']) ? intval($_POST['category_id']) : 0;
        $paged = isset($_POST['paged']) ? intval($_POST['paged']) : 1;
        $batch_size = 20;
        if (!$category_id) {
            wp_send_json_error(['message' => 'Invalid category ID.']);
        }
        $args = [
            'post_type' => 'product',
            'posts_per_page' => $batch_size,
            'paged' => $paged,
            'tax_query' => [
                [
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $category_id,
                ],
            ],
        ];
        $query = new WP_Query($args);
        $batch_updated = 0;
        $loop_count = 0;
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $product_id = get_the_ID();
                $product = wc_get_product($product_id);
                if ($product) {
                    $brands_n_models = ck_zoho_api_integration()->get_brand_and_model_by_pin_and_weight($product);
                    if ($brands_n_models) {
                        update_post_meta($product_id, '_fits_to_brands_n_models', $brands_n_models);
                        $batch_updated++;
                    }
                    $loop_count++;
                }
            }
            wp_reset_postdata();
        }
        if ($loop_count > 0) {
            wp_send_json_success([
                'updated_count' => $batch_updated, // Only return batch count
                'message' => "Batch updated: {$batch_updated} products.",
                'has_more' => $query->max_num_pages > $paged
            ]);
        } else {
            wp_send_json_success([
                'updated_count' => 0,
                'message' => "No more products to update.",
                'has_more' => false
            ]);
        }
    }

    function ck_delete_unnecessary_brands_and_models()
    {
        if (isset($_GET['delete_empty_brands'])) {
            echo $this->delete_empty_equipment_brands();
            exit;
        }
    }

    function delete_empty_equipment_brands()
    {
        global $wpdb;
        $taxonomy = 'equipment-brand';

        // 🔍 Step 1: Get All Terms in `equipment-brand`
        $empty_terms = $wpdb->get_results($wpdb->prepare("
            SELECT t.term_id FROM {$wpdb->terms} t
            INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
            WHERE tt.taxonomy = %s
            AND tt.count = 0
        ", $taxonomy));

        // 🔥 Step 2: Delete Terms with Count = 0
        if (!empty($empty_terms)) {
            foreach ($empty_terms as $term) {
                wp_delete_term($term->term_id, $taxonomy);
            }
        }

        return count($empty_terms) . " empty terms deleted from '$taxonomy' ✅";
    }

    function list_products_with_slug_pattern()
    {
        global $wpdb;

        // Query to get posts with slugs starting with 'product-'
        $query = "
            SELECT p.ID, p.post_title, pm.meta_value as sku
            FROM {$wpdb->posts} AS p
            LEFT JOIN {$wpdb->postmeta} AS pm ON (p.ID = pm.post_id AND pm.meta_key = '_sku')
            WHERE p.post_type = 'product'
            AND p.post_status = 'publish'
            AND p.post_name LIKE 'product-%'
        ";

        $products = $wpdb->get_results($query);

        // Output the results
        if (!empty($products)) {
            echo '<ul>';
            foreach ($products as $product) {
                $permalink = get_permalink($product->ID);
                $name = $product->post_title;
                $sku = $product->sku ? $product->sku : 'No SKU';


                $product_id = $product->ID;
                $product_title = $product->post_title;

                // Generate a slug from the product title
                $new_slug = sanitize_title($product_title);

                // Update the product slug
                $wpdb->update(
                    $wpdb->posts,
                    ['post_name' => $new_slug],
                    ['ID' => $product_id],
                    ['%s'],
                    ['%d']
                );

                echo "<li>'{$permalink}' - SKU: {$sku} - product ID {$product_id} - New slug - {$new_slug}</li>";

                // echo "Updated product ID {$product_id} slug to {$new_slug}<br>";
                // die();

            }
            echo '</ul>';
        } else {
            echo 'No products found with slug pattern "product-".';
        }
        die();
    }

    function remove_coupler_type_from_all_products()
    {
        // Get all products
        $args = [
            'post_type' => 'product',
            'posts_per_page' => -1,
            'post_status' => 'publish',
        ];
        $products = get_posts($args);

        foreach ($products as $product) {
            $product_id = $product->ID;

            // Remove the 'pa_coupler-type' terms from the product
            wp_set_post_terms($product_id, [], 'pa_coupler-type');
        }

        die('coupler-type removed from all products.');
    }

    function assign_brand_and_models_to_the_product($product_id)
    {
        $product = wc_get_product($product_id);
        $brands_n_models = ck_zoho_api_integration()->get_brand_and_model_by_pin_and_weight($product);
        update_post_meta($product_id, '_fits_to_brands_n_models', $brands_n_models);
        return $brands_n_models;
    }

    function assign_the_rear_pin_attr($product_id, $full_response, &$excluded_items)
    {
        $excluded_item = true;
        if (is_array($full_response)) {
            $custom_fields = $full_response['custom_fields'];
            if ($custom_fields) {
                foreach ($custom_fields as $key => $value) {

                    if ($value['label'] == 'Rear Pin Size (mm)') {
                        $excluded_item = false;
                        //Set product attribute like 'Pin size', Carrier Weight and Fork size.
                        $attr_id = ck_zoho_api_integration()->add_product_attribute('Rear Pin Size (mm)', 'Rear Pin Size (mm)');
                        ck_zoho_api_integration()->add_terms_to_attribute($attr_id, array($value['value']));
                        ck_zoho_api_integration()->assign_attribute_to_product($product_id, $attr_id, array($value['value']));
                    }
                }
            }
        }
        if ($excluded_item) {
            $excluded_items[] = $product_id;
        }
        // custom_fields
    }

    function assign_rear_pin_to_every_product()
    {
        $paged = 7;
        $excluded_items = [];
        // Arguments for WP_Query to fetch products
        $args = array(
            'post_type'      => 'product',
            'posts_per_page' => -1,
            // 'paged' => $paged,
        );

        $query = new WP_Query($args);
        $brands_n_models_arr = [];
        $count = 0;

        // Check if products are found
        if ($query->have_posts()) {

            // Loop through the products
            while ($query->have_posts()) {
                $count++;
                $query->the_post();
                $product_id = get_the_ID();
                $full_response = get_post_meta($product_id, '_zoho_item_full_detail', true);
                $this->assign_the_rear_pin_attr($product_id, $full_response, $excluded_items);
            }

            echo '<pre>';
            print_r($count);
            echo '</pre>';

            echo '<pre>';
            print_r(count($excluded_items));
            echo '</pre>';

            echo '<pre>';
            print_r($excluded_items);
            echo '</pre>';
            die();

            // Restore original Post Data
            wp_reset_postdata();
        } else {
            echo 'No products found..';
        }
        die('paged ->' . $paged);
    }

    function update_brand_and_models_to_every_product_meta()
    {
        $paged = 9;
        // Arguments for WP_Query to fetch products
        $args = array(
            'post_type'      => 'product',
            'posts_per_page' => -1,
            // 'paged' => $paged,
        );

        $query = new WP_Query($args);
        $brands_n_models_arr = [];

        // Check if products are found
        if ($query->have_posts()) {

            // Loop through the products
            while ($query->have_posts()) {
                $query->the_post();
                $product_id = get_the_ID();
                $brands_n_models = $this->assign_brand_and_models_to_the_product($product_id);
                $brands_n_models_arr[$product_id] = $brands_n_models;
            }

            // Restore original Post Data
            wp_reset_postdata();

            echo 'paged ->' . $paged;
            echo '<pre>';
            print_r(count($brands_n_models_arr));
            echo '</pre>';
            echo '<pre>';
            print_r($brands_n_models_arr);
            echo '</pre>';
            die();
        } else {
            echo 'No products found..';
        }
        die('paged ->' . $paged);
    }

    function remove_brand_and_models_from_every_product()
    {
        $paged = 9;
        // Arguments for WP_Query to fetch products
        $args = array(
            'post_type'      => 'product',
            'posts_per_page' => -1,
            // 'paged' => $paged,
        );

        $query = new WP_Query($args);
        $brands_n_models_arr = [];
        $equipment_brand_slug = 'equipment-brand';

        // Check if products are found
        if ($query->have_posts()) {

            // Loop through the products
            while ($query->have_posts()) {
                $query->the_post();
                $product_id = get_the_ID();
                // Remove all existing terms for the product in the given taxonomy
                $existing_terms = wp_get_object_terms($product_id, $equipment_brand_slug, array('fields' => 'ids'));
                if (!is_wp_error($existing_terms)) {
                    wp_remove_object_terms($product_id, $existing_terms, $equipment_brand_slug);
                }
            }

            // Restore original Post Data
            wp_reset_postdata();

            echo 'paged ->' . $paged;
            echo '<pre>';
            print_r(count($brands_n_models_arr));
            echo '</pre>';
            echo '<pre>';
            print_r($brands_n_models_arr);
            echo '</pre>';
            die();
        } else {
            echo 'No products found..';
        }
        die('paged ->' . $paged);
    }

    function ck_test_eq()
    {
        $brands_n_models = get_post_meta(9884, '_fits_to_brands_n_models', true);
        $equipment_brand_slug = 'equipment-brand';
        // echo '<pre>';
        // print_r($brands_n_models);
        // echo '</pre>';
        // die();
        // foreach ($brands_n_models as $equipment_brand => $models) {
        //     if (is_array($models)) {
        //         // $term_id = $this->createOrGetTerm($equipment_brand, $equipment_brand_slug);
        //         $term_id = $this->get_term_by_meta($equipment_brand, $equipment_brand_slug, $equipment_brand);
        //     }
        // }

        $product_id = 9884;
        foreach ($brands_n_models as $equipment_brand => $models) {
            if (is_array($models)) {
                // $term_id = $this->createOrGetTerm($equipment_brand, $equipment_brand_slug);
                $term = $this->get_term_by_meta($equipment_brand, $equipment_brand_slug, $equipment_brand);
                $term_id = $term->term_id;
                $equipment_brand_parent_id = $term_id;
                $terms_arr[] = $term->name;
                foreach ($models as $model) {
                    $term_id = $this->createOrGetTerm($model, $equipment_brand_slug, $equipment_brand_parent_id);
                    $terms_arr[] = $model;
                }
                $product_arr[$product_id][$equipment_brand] = $models;
            }
        }

        // Remove all existing terms for the product in the given taxonomy
        $existing_terms = wp_get_object_terms($product_id, $equipment_brand_slug, array('fields' => 'ids'));
        //   if (!is_wp_error($existing_terms)) {
        //       wp_remove_object_terms($product_id, $existing_terms, $equipment_brand_slug);
        //   }

        // Add the new term to the list of current terms
        $current_terms = array_merge($existing_terms, $terms_arr);

        // Assign all terms to the product
        $response[] = wp_set_object_terms($product_id, $current_terms, $equipment_brand_slug);

        echo '<pre>';
        print_r($equipment_brand_parent_id);
        echo '</pre>';
        echo '<pre>';
        print_r($terms_arr);
        echo '</pre>';
        echo '<pre>';
        print_r($product_arr);
        echo '</pre>';
        die();

        $equipment_brand = 'Yanmar';
        $equipment_brand = 'Yanmar';
        $resut = $this->get_term_by_meta($equipment_brand, $equipment_brand_slug, $equipment_brand);
        echo 'resut';
        echo '<pre>';
        print_r($resut);
        echo '</pre>';
        die();
        $product_id = 8045;
        $brands_n_models = get_post_meta($product_id, '_fits_to_brands_n_models', true);
        if ($brands_n_models) {
            $equipment_brand_slug = 'equipment-brand';
            $terms_arr = [];
            foreach ($brands_n_models as $equipment_brand => $models) {
                // $equipment_brand_attr_id = $this->add_product_attribute($equipment_brand, $equipment_brand);
                // $this->add_terms_to_attribute($equipment_brand_attr_id, $models);
                // $this->assign_attribute_to_product($product_id, $equipment_brand_attr_id, $models);
                $arr = [];
                if (is_array($models)) {
                    $term_id = $this->createOrGetTerm($equipment_brand, $equipment_brand_slug);
                    $equipment_brand_parent_id = $term_id;
                    $terms_arr[] = $equipment_brand;
                    foreach ($models as $model) {
                        $term_id = $this->createOrGetTerm($model, $equipment_brand_slug, $equipment_brand_parent_id);
                        $terms_arr[] = $model;
                    }
                    // $this->process_models_in_batches($product_id, $models, $equipment_brand_slug, $equipment_brand_parent_id);
                    $product_arr[$product_id][$equipment_brand] = $models;

                    // foreach ($models as $model) {
                    //     $term_id = $this->assign_taxonomy_to_product($product_id, $model, $equipment_brand_slug, $equipment_brand_parent_id);
                    // }
                }
            }

            // Get the current terms of the product for the given taxonomy
            $current_terms1 = wp_get_object_terms($product_id, $equipment_brand_slug, array('fields' => 'slug'));

            // // Add the new term to the list of current terms
            $current_terms = array_merge($current_terms1, $terms_arr);

            // Assign all terms to the product
            $response[] = wp_set_object_terms($product_id, $current_terms, $equipment_brand_slug);
        }
        echo '<pre>';
        print_r($current_terms);
        echo '</pre>';
        echo '<pre>';
        print_r($current_terms1);
        echo '</pre>';
        echo '<pre>';
        print_r($response);
        echo '</pre>';
        die();
    }

    public function add_custom_woocommerce_menu()
    {
        add_submenu_page(
            'woocommerce',
            'Assign Equipment Brands & Models',
            'Assign Equipment Brands and Models',
            'manage_options',
            'assign-brands-models',
            [$this, 'render_assign_brands_models_page']
        );
    }

    public function render_assign_brands_models_page()
    {
?>
        <div class="wrap">

            <h3>Update Product Meta for Brands & Models</h3>
            <div id="update-meta-section">
                <form id="update-meta-form">
                    <label for="update_product_category">Select Product Category:</label>
                    <?php
                    wp_dropdown_categories([
                        'taxonomy' => 'product_cat',
                        'hide_empty' => false,
                        'parent' => 0,
                        'name' => 'update_product_category',
                        'id' => 'update_product_category',
                        'show_option_none' => 'Select a Category',
                        'order' => 'ASC',
                        'orderby' => 'name',
                    ]);
                    ?>
                    <button type="submit" class="button button-primary">Update Meta</button>
                </form>
                <div id="update-meta-loader" style="display: none; margin-top: 10px;">
                    <img src="<?php echo plugin_dir_url(__FILE__) . 'images/animated-loader.gif'; ?>" alt="Loading...">
                </div>
                <div id="update-meta-result"></div>
            </div>
            <hr>
            <h3>Assign Brands and Models to Products</h3>
            <form id="assign-brands-models-form">
                <label for="product_category">Select Product Category:</label>
                <?php
                wp_dropdown_categories([
                    'taxonomy' => 'product_cat',
                    'hide_empty' => false,
                    'parent' => 0,
                    'name' => 'product_category',
                    'id' => 'product_category',
                    'show_option_none' => 'Select a Category',
                    'order' => 'ASC',
                    'orderby' => 'name',
                ]);
                ?>
                <button type="submit" class="button button-primary">Assign Brands and Models</button>
            </form>

            <div id="assign-brand-loader" style="display: none; margin-top: 10px;">
                <img src="<?php echo plugin_dir_url(__FILE__) . 'images/animated-loader.gif'; ?>" alt="Loading...">
            </div>
            <div id="result"></div>
        </div>
<?php
    }

    public function enqueue_admin_scripts()
    {
        $screen = get_current_screen();
        if ($screen->id === 'woocommerce_page_assign-brands-models' && isset($_GET['page']) && $_GET['page'] === 'assign-brands-models') {
            wp_enqueue_script('assign-brands-models-js', plugin_dir_url(__FILE__) . 'js/script.js', array('jquery'), rand(), true);

            wp_localize_script('assign-brands-models-js', 'ajax_object', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('assign_brands_models_to_products'),
                'update_meta_nonce' => wp_create_nonce('update_brands_models_meta')
            ));
        }
    }

    function extract_tamping_force($force_string)
    {
        // Remove any commas, white spaces, or other characters
        $clean_string = preg_replace('/[^\d\.\-]/', '', $force_string);

        // Split the string by the dash ( - ) that separates the min and max values
        $forces = explode('-', $clean_string);

        // Make sure there are two values and trim any excess spaces
        if (count($forces) == 2) {
            $min_force = trim($forces[0]);
            $max_force = trim($forces[1]);

            // Convert them to floats to handle decimal values
            $min_force = (float)$min_force;
            $max_force = (float)$max_force;

            // Return the result as an associative array
            return [
                'min_tamping_force' => $min_force,
                'max_tamping_force' => $max_force
            ];
        }

        // Return null if the format is incorrect
        return null;
    }

    public function assign_brands_models_callback()
    {
        $is_brand_n_models = true;
        $category_id = intval($_POST['category_id']);
        $batch_size = 20; // Process 20 products at a time
        $paged = intval($_POST['paged']);

        if ($category_id == '986') {
            $batch_size = 3;
        }

        $args = [
            'post_type' => 'product',
            'posts_per_page' => $batch_size,
            'paged' => $paged,
            'tax_query' => [
                [
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $category_id,
                ],
            ],
        ];

        $query = new WP_Query($args);
        $product_arr = [];

        if ($query->have_posts()) {

            if (!$is_brand_n_models) {
                $specs_arr = [
                    'Front Pin Diameter (mm)' => 'Front Pin Diameter',
                    'Rear Pin Diameter (mm)' => 'Rear Pin Diameter',
                    'Front Ear to Ear Distance (mm)' => 'Front Ear to Ear',
                    'Rear Ear to Ear Distance (mm)' => 'Rear Ear to Ear Distance',
                    'Center to Center Distance (mm)' => 'Center to Center',
                    'Capacity (yd³)' => 'Capacity',
                    'Inner Bucket Height (mm)' => 'Inner Height',
                    'Inner Wheel Dimension (mm)' => 'Inner Wheel Dimension',
                    'Outer Wheel Dimension (mm)' => 'Outer Wheel Dimension',
                    'Moving Jaw Width (mm)' => 'Moving Jaw Width',
                    'Fixed Jaw Width (mm)' => 'Fixed Jaw Width',
                    'Max Jaw Opening (mm)' => 'Max Jaw Opening',
                    'Jaw Configuration' => 'Jaw Configuration',
                    'Grapple Width (in)' => 'Grapple Width (in)',
                    'Operating Pressure (lbs/ft²)' => 'Operating Pressure (lbs/ft²)',
                    'Oil Flow (GPM)' => 'Oil Flow (GPM)',
                    'Tool Chisel Bit Diameter (mm)' => 'Tool Chisel Bit Diameter (mm)',
                    'Tool Chisel Bit Length (mm)' => 'Tool Chisel Bit Length (mm)',
                    'Working Weight (kg)' => 'Working Weight (kg)',
                    'Tamping Force (ft⋅lbs)' => 'Tamping Force (ft⋅lbs)',
                    'Hydraulic Flow (GPM)' => 'Hydraulic Flow (GPM)',
                    'Revolutions Per Minute (max)' => 'Revolutions Per Minute (max)',
                    ' Tines (ct.)' => 'Tines (ct.)',
                    'Tines Thickness (mm)' => 'Tines Thickness (mm)',
                    'Tines Spacing (mm)' => 'Tines Spacing (mm)',
                    'Penetration (mm)' => 'Penetration (mm)',
                    'Main Pin Diameter (mm)' => 'Main Pin Diameter (mm)',
                    'Hydraulic Cylinder Length Retracted (mm)' => 'Cylinder Retracted (mm)',
                    'Hydraulic Cylinder Length Extended (mm)' => 'Cylinder Extended (mm)',
                    'Product Width (mm)' => 'Product Width (mm)',
                    'Product Length (mm)' => 'Product Length (mm)',
                    'Lip Thickness (in)' => 'Lip Thickness (in)',
                    'Adapter Style' => 'Adapter Style',
                    'Product Height (in)' => 'Product Height (in)',
                    'Product Weight (lbs)' => 'Product Weight (lbs)',
                    'Interior Diameter (mm)' => 'Interior Diameter (mm)',
                    'Outer Diameter (mm)' => 'Outer Diameter (mm)',
                    'Impact Frequency (bpm)' => 'Impact Frequency (bpm)',
                ];

                $arr = [
                    'Front Pin Diameter (mm)',
                    'Rear Pin Diameter (mm)',
                    'Front Ear to Ear Distance (mm)',
                    'Rear Ear to Ear Distance (mm)',
                    'Center to Center Distance (mm)',
                    'Capacity (yd³)',
                    'Inner Bucket Height (mm)',
                    'Inner Wheel Dimension (mm)',
                    'Outer Wheel Dimension (mm)',
                    'Moving Jaw Width (mm)',
                    'Fixed Jaw Width (mm)',
                    'Max Jaw Opening (mm)',
                    'Jaw Configuration',
                    'Grapple Width (in)',
                    'Operating Pressure (lbs/ft²)',
                    'Oil Flow (GPM)',
                    'Tool Chisel Bit Diameter (mm)',
                    'Tool Chisel Bit Length (mm)',
                    'Working Weight (kg)',
                    'Tamping Force (ft⋅lbs)',
                    'Hydraulic Flow (GPM)',
                    'Revolutions Per Minute (max)',
                    ' Tines (ct.)',
                    'Tines Thickness (mm)',
                    'Tines Spacing (mm)',
                    'Penetration (mm)',
                    'Main Pin Diameter (mm)',
                    'Hydraulic Cylinder Length Retracted (mm)',
                    'Hydraulic Cylinder Length Extended (mm)',
                    'Product Width (mm)',
                    'Product Length (mm)',
                    'Lip Thickness (in)',
                    'Adapter Style',
                    'Product Height (in)',
                    'Product Weight (lbs)',
                    'Interior Diameter (mm)',
                    'Outer Diameter (mm)',
                    'Impact Frequency (bpm)',
                ];
            }

            while ($query->have_posts()) {
                $query->the_post();
                $product_id = get_the_ID();
                if ($is_brand_n_models) {
                    $response[] = $this->assign_equipment_brand_to_the_product($product_id);
                } else {
                    $specs_data = json_decode(get_post_meta($product_id, '_custom_product_specs_data', true), true);
                    foreach ($specs_data as $key => $val) {
                        if (in_array($key, $arr)) {
                            $coupler_head_type_attr_id = ck_zoho_api_integration()->add_product_attribute($specs_arr[$key], $specs_arr[$key]);
                            ck_zoho_api_integration()->add_terms_to_attribute($coupler_head_type_attr_id, array($val));
                            ck_zoho_api_integration()->assign_attribute_to_product($product_id, $coupler_head_type_attr_id, array("$val"));

                            if ($key == 'Tamping Force (ft⋅lbs)') {
                                $tamping_force = $this->extract_tamping_force($specs_arr[$key]);
                                update_post_meta($product_id, '_min_tamping_force', $tamping_force['min_tamping_force']);
                                update_post_meta($product_id, '_max_tamping_force', $tamping_force['max_tamping_force']);
                            }
                        }
                    }

                    $product = wc_get_product($product_id);
                    $weight_class = $product->get_attribute('pa_carrier-weight-class');
                    if (!empty($weight_class)) {
                        $carrier_weight_range = get_carrier_weight_range($weight_class);
                        if ($carrier_weight_range) {
                            $min = $carrier_weight_range['min'];
                            $max = $carrier_weight_range['max'];
                            update_post_meta($product_id, '_min_carrier_weight', $min);
                            update_post_meta($product_id, '_max_carrier_weight', $max);
                        }
                    }
                }
            }
            wp_reset_postdata();
            $remaining_products = $query->found_posts - ($paged * $batch_size);
            echo json_encode(['remaining_products' => $remaining_products, 'processed_count' => $paged * $batch_size, 'completed_products' => $product_arr]);
        } else {
            echo json_encode(['remaining_products' => 0, 'processed_count' => $paged * $batch_size]);
        }

        wp_die();
    }

    // Assign the attribute equipment-brand to the product.
    public function assign_equipment_brand_to_the_product($product_id)
    {
        $brands_n_models = get_post_meta($product_id, '_fits_to_brands_n_models', true);
        $response = [];
        if ($brands_n_models) {
            $taxonomy_slug = 'equipment-brand';
            $terms_arr = [];
            foreach ($brands_n_models as $equipment_brand => $models) {
                if (is_array($models)) {
                    // $term_id = $this->createOrGetTerm($equipment_brand, $taxonomy_slug);
                    $term = $this->get_term_by_meta($equipment_brand, $taxonomy_slug, $equipment_brand);
                    $term_id = $term->term_id;
                    $equipment_brand_parent_id = $term_id;
                    $terms_arr[] = $term->name;
                    foreach ($models as $model) {
                        $term_id = $this->createOrGetTerm($model, $taxonomy_slug, $equipment_brand_parent_id, $equipment_brand);
                        $terms_arr[] = $model;
                    }
                    $product_arr[$product_id][$equipment_brand] = $models;
                }
            }

            // Remove all existing terms for the product in the given taxonomy
            // $existing_terms = wp_get_object_terms($product_id, $taxonomy_slug, array('fields' => 'ids'));
            // if (!is_wp_error($existing_terms)) {
            //     wp_remove_object_terms($product_id, $existing_terms, $taxonomy_slug);
            // }

            // Add the new term to the list of current terms
            // $current_terms = array_merge($existing_terms, $terms_arr);

            // Assign all terms to the product
            $response = wp_set_object_terms($product_id, $terms_arr, $taxonomy_slug, false);
        }
        return $response;
    }

    // Get term by meta if not found then create it and return Term ID.
    private function get_term_by_meta($term, $equipment_brand_slug, $meta_value = '', $meta_key = 'original_name', $parent = 0,)
    {
        $term_id = null;

        // Check if the term exists based on term meta
        if (!empty($meta_key) && !empty($meta_value)) {
            $terms = get_terms(array(
                'taxonomy' => $equipment_brand_slug,
                'hide_empty' => false,
                'meta_query' => array(
                    array(
                        'key' => $meta_key,
                        'value' => $meta_value,
                        'compare' => '='
                    )
                )
            ));

            if (!empty($terms) && !is_wp_error($terms)) {
                $term_id = $terms[0]->term_id; // Get the first matching term
            }
        }

        // If term doesn't exist by meta, check by name
        if (!$term_id) {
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
            }
        }

        // If term still doesn't exist, create it
        if (!$term_id) {
            $args = array();
            if ($parent !== 0) {
                $args['parent'] = $parent;
            } else {
                $term_name = $this->slugify($term);
                $args['slug'] = sanitize_title($term_name . '-attachments');
            }

            $term_data = wp_insert_term(
                $term,
                $equipment_brand_slug,
                $args
            );

            if (is_wp_error($term_data)) {
                return $term_data->get_error_message();
            }

            $term_id = $term_data['term_id'];

            // Optionally, add term meta if it was specified
            if (!empty($meta_key) && !empty($meta_value)) {
                update_term_meta($term_id, $meta_key, $meta_value);
            }
        }

        return get_term($term_id);
    }

    function slugify($string)
    {
        // Replace spaces and multiple hyphens with a single hyphen
        $slug = preg_replace('/\s+/', '-', $string);

        // Remove any special characters, keeping alphanumeric characters, hyphens, and underscores
        $slug = preg_replace('/[^a-zA-Z0-9-_]/', '', $slug);

        // Trim hyphens from both ends
        $slug = trim($slug, '-');

        // Convert the slug to lowercase
        $slug = strtolower($slug);

        return $slug;
    }

    private function createOrGetTerm($term, $equipment_brand_slug, $parent = 0, $parent_name = 0)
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
            if ($parent_name !== 0) {
                $parent_name_in_slug = $this->slugify($parent_name);
                $args['slug'] = sanitize_title($parent_name_in_slug . '-' . $term . '-attachments');
            }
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

        return $term_data['term_id'];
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
        return $term_id;


        // // Get the current terms of the product for the given taxonomy
        // $current_terms = wp_get_object_terms($product_id, $taxonomy, array('fields' => 'slugs'));

        // // Add the new term to the list of current terms
        // $current_terms[] = $term_value;

        // // Assign all terms to the product
        // $response['result'] = wp_set_object_terms($product_id, $current_terms, $taxonomy);
        // $response['term_id'] = $term_id;
        // return $response;
    }

    private function process_models_in_batches($product_id, $models, $equipment_brand_slug, $equipment_brand_parent_id)
    {
        $model_batch_size = 20;
        $total_models = count($models);
        for ($i = 0; $i < $total_models; $i += $model_batch_size) {
            $model_batch = array_slice($models, $i, $model_batch_size);
            foreach ($model_batch as $model) {
                $this->assign_taxonomy_to_product($product_id, $model, $equipment_brand_slug, $equipment_brand_parent_id);
            }
        }
    }
}

new Assign_Brands_Models();
?>