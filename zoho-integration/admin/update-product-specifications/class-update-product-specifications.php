<?php

if (!class_exists('Update_Product_Specifications')) {
    class Update_Product_Specifications
    {
        public $specs_arr;
        public function __construct()
        {
            $this->define_specs_arr();
            add_action('admin_menu', [$this, 'add_admin_menu']);
            add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
            add_action('wp_ajax_upload_product_specs_csv', [$this, 'handle_csv_upload']);
        }

        function define_specs_arr()
        {
            $this->specs_arr = [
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
                'Tines (ct.)' => 'Tines (ct.)',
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
        }

        public function add_admin_menu()
        {
            add_submenu_page(
                'woocommerce',
                'Update Product Specs',
                'Product Specs Uploader',
                'manage_woocommerce',
                'update-product-specs',
                [$this, 'render_admin_page']
            );
        }

        public function enqueue_scripts($hook)
        {
            if (strpos($hook, 'update-product-specs') === false) return;

            wp_enqueue_script(
                'update-product-specs-script',
                plugin_dir_url(__FILE__) . 'js/script.js',
                ['jquery'],
                null,
                true
            );

            wp_localize_script('update-product-specs-script', 'ajax_obj', [
                'ajax_url' => admin_url('admin-ajax.php')
            ]);
        }

        public function render_admin_page()
        {
?> <div id="csv-upload-overlay" style="display:none;">
                <div class="csv-upload-spinner"></div>
            </div>
            <div class="wrap">
                <h1>Upload Product Specifications CSV</h1>
                <form id="csv-upload-form" enctype="multipart/form-data">
                    <input type="file" name="csv_file" accept=".csv" required />
                    <button type="submit" class="button button-primary">Upload & Update Specs</button>
                </form>
                <div id="csv-upload-result" style="margin-top:15px;"></div>
            </div>
            <style>
                #csv-upload-overlay {
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(255, 255, 255, 0.7);
                    z-index: 9999;
                    display: flex;
                    justify-content: center;
                    align-items: center;
                }

                .csv-upload-spinner {
                    border: 8px solid #f3f3f3;
                    border-top: 8px solid #007cba;
                    /* WordPress Blue */
                    border-radius: 50%;
                    width: 60px;
                    height: 60px;
                    animation: spin 1s linear infinite;
                }

                @keyframes spin {
                    0% {
                        transform: rotate(0deg);
                    }

                    100% {
                        transform: rotate(360deg);
                    }
                }
            </style>

<?php
        }

        // Add this helper inside your class:
        private function decode_u00_sequences(string $s): string
        {
            // Handles both "u00b3" and "\u00b3"
            return preg_replace_callback('/\\\\?u00([0-9a-fA-F]{2})/', function ($m) {
                // Build a full codepoint U+00XX and decode it
                $hex = '00' . strtoupper($m[1]); // e.g. "00B3"
                return html_entity_decode('&#x' . $hex . ';', ENT_NOQUOTES, 'UTF-8');
            }, $s);
        }

        public function handle_csv_upload()
        {

            if (!current_user_can('manage_woocommerce') || empty($_FILES['csv_file']['tmp_name'])) {
                wp_send_json_error(['message' => 'Unauthorized or missing file']);
            }

            $csv_data = array_map('str_getcsv', file($_FILES['csv_file']['tmp_name']));
            $headers = array_map('trim', array_shift($csv_data));
            $headers    = array_map([$this, 'decode_u00_sequences'], $headers); // <-- decode header text
            $headers_lower = array_map('strtolower', $headers);

            $sku_index = array_search('sku', $headers_lower);
            if ($sku_index === false) {
                wp_send_json_error(['message' => 'SKU column is missing']);
            }

            $updated = 0;

            foreach ($csv_data as $row_num => $row) {
                $row = array_map('trim', $row);
                $row = array_map([$this, 'decode_u00_sequences'], $row); // <-- decode row values

                $sku = $row[$sku_index];
                if (!$sku) continue;

                $product_id = wc_get_product_id_by_sku($sku);
                if (!$product_id) {
                    error_log("Row $row_num: SKU '$sku' not found.");
                    continue;
                }

                $meta = [];
                $filter_specs = [];

                foreach ($headers as $i => $key) {
                    if ($i == $sku_index) continue;

                    $value = $row[$i] ?? '';
                    $key_trimmed = trim($key);

                    // Skip empty or - NA fields
                    if ($value === '' || str_ends_with($key_trimmed, '/NA')) {
                        continue;
                    }

                    // Handle Meta Title & Description separately
                    if ($key_trimmed === 'Meta Title') {
                        update_post_meta($product_id, '_yoast_wpseo_title', $value);
                        continue;
                    }

                    if ($key_trimmed === 'Meta Description') {
                        update_post_meta($product_id, '_yoast_wpseo_metadesc', $value);
                        continue;
                    }


                    // Remove "/Filter" from key if present
                    // $clean_key = str_ends_with($key_trimmed, '/Filter')
                    //     ? trim(substr($key_trimmed, 0, -8))
                    //     : $key_trimmed;

                    if (str_ends_with(strtolower($key_trimmed), '/filter')) {
                        $clean_key = trim(substr($key_trimmed, 0, -7));
                    } else {
                        $clean_key = $key_trimmed;
                    }

                    // Store in meta
                    // $meta[$clean_key] = $value;
                    $meta[$clean_key] = str_replace('"', '\"', $value);

                    // If originally a filter field, store in filter_specs
                    if (str_ends_with(strtolower($key_trimmed), '/filter')) {
                        // $clean_attribute = trim(preg_replace('/\s*\(.*$/', '', $clean_key));
                        // $filter_specs[$clean_attribute] = $value;
                        // $this->add_filter_attributes_to_the_products($product_id, $clean_attribute, $value);

                        $filter_specs[$clean_key] = $value;
                        $this->add_filter_attributes_to_the_products($product_id, $clean_key, $value);
                    }
                }

                if (!empty($meta)) {
                    $encoded_specs = wp_json_encode($meta);
                    // delete_post_meta($product_id, '_custom_product_specs_data');
                    update_post_meta($product_id, '_custom_product_specs_data', $encoded_specs);
                    $updated++;
                }
            }

            wp_send_json_success(['message' => "$updated products updated successfully."]);
        }

        public function add_filter_attributes_to_the_products($product_id, $filter_attr, $filter_value)
        {
            $specs_arr = $this->specs_arr;
            $attribute_name = $filter_attr;
            if (isset($specs_arr[$filter_attr])) {
                $attribute_name = $specs_arr[$filter_attr];
            }

            $attribute_slug = $attribute_name;
            $coupler_head_type_attr_id = ck_zoho_api_integration()->add_product_attribute($attribute_name, $attribute_slug);
            ck_zoho_api_integration()->add_terms_to_attribute($coupler_head_type_attr_id, array($filter_value));
            ck_zoho_api_integration()->assign_attribute_to_product($product_id, $coupler_head_type_attr_id, array("$filter_value"));

            if ($filter_attr == 'Tamping Force (ft⋅lbs)') {
                $tamping_force = $this->extract_tamping_force($filter_value);
                update_post_meta($product_id, '_min_tamping_force', $tamping_force['min_tamping_force']);
                update_post_meta($product_id, '_max_tamping_force', $tamping_force['max_tamping_force']);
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
    }

    new Update_Product_Specifications();
}
