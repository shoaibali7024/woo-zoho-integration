<?php

/**
 * @class    Brand_compatibility
 * @category Class
 * @author   Ganesh pawar
 * */

class Brand_compatibility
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
        // Hook the function to run on theme activation
        // add_action('wp', array($this, 'ck_create_brand_compatibility_table'));

        // add_action('wp', array($this, 'ck_import_brand_compatiblity_data'));

        // add_action('wp', array($this, 'ck_import_attributes'));
        // add_action('wp', array($this, 'ck_import_brand_organization_data'));
    }

    public function ck_import_attributes()
    {
        $csvFile = plugin_dir_path(__FILE__) . 'sheet/jma-related-items-sheet.csv';

        // Check if the file exists
        if (!file_exists($csvFile)) {
            die("File not found. Please check the file path.");
        }

        // Open the CSV file for reading
        if (($handle = fopen($csvFile, 'r')) !== FALSE) {
            // Get the headers
            $headers = fgetcsv($handle, 1000, ',');

            // Initialize an empty array to hold the CSV data
            $merged_array = [];

            // Loop through the file line by line
            while (($row = fgetcsv($handle, 1000, ',')) !== FALSE) {
                // Combine the row data with the headers
                $row_data = array_combine($headers, $row);
                $attachments = explode(',', $row_data['Attachment Type']);

                // Merge the arrays
                $merged_array = array_merge($merged_array, $attachments);
                $merged_array = array_filter($merged_array);
                $merged_array = array_unique($merged_array);
                // echo '<pre>';
                // print_r(explode(',', $row_data['Attachment Type']));
                // echo '</pre>';
            }

            // Close the file handle
            fclose($handle);
        } else {
            die("Error opening the file.");
        }
    }

    // function get_width_range($weight_class) {
    //     // Use regex to extract the numbers from the string
    //     if (preg_match('/(\d+\.?\d*)\s*-\s*(\d+\.?\d*)\s*[tT][oO][nN][sS]?/', $weight_class, $matches)) {
    //         return array(
    //             'min_width' => (float)$matches[1],
    //             'max_width' => (float)$matches[2]
    //         );
    //     }
    //     return null;
    // }

    // function get_width_range($weight_class)
    // {
    //     // Use regex to extract the numbers from the string
    //     if (preg_match('/(\d+\.?\d*)-(\d+\.?\d*)\s*t[oO][nN][sS]?/i', $weight_class, $matches)) {
    //         return array(
    //             'min_width' => (float)$matches[1],
    //             'max_width' => (float)$matches[2]
    //         );
    //     }
    //     return null;
    // }

    function get_width_range($weight_class)
    {
        // Use regex to extract the numbers from the string
        if (preg_match('/(\d+\.?\d*)\s*-\s*(\d+\.?\d*)\s*[tT][oO][nN][sS]?/', $weight_class, $matches)) {
            return array(
                'min_width' => (float)$matches[1],
                'max_width' => (float)$matches[2]
            );
        }
        return null;
    }

    public function ck_import_brand_organization_data()
    {
        global $wpdb;
        $csv_file_path = plugin_dir_path(__FILE__) . 'sheet/Machine Selection Organization - Sheet1.csv';
        $taxonomy = 'equipment-brand';

        // Open CSV file
        if (($handle = fopen($csv_file_path, "r")) !== FALSE) {
            $header = fgetcsv($handle); // Read the first row (brand names)

            if (!$header) {
                fclose($handle);
                return "Invalid CSV file";
            }

            $data = []; // Initialize an empty array

            // Open CSV file
            if (($handle = fopen($csv_file_path, "r")) !== FALSE) {
                $headers = fgetcsv($handle); // Read the first row (column headers)

                // Initialize an empty array for each header
                foreach ($headers as $header) {
                    $data[$header] = [];
                }

                // Read each row and assign values to the correct header
                while (($row = fgetcsv($handle)) !== FALSE) {
                    foreach ($headers as $index => $header) {
                        if (!empty($row[$index])) { // Ignore empty values
                            $data[$header][] = trim($row[$index]);
                        }
                    }
                }
                fclose($handle);
            }

            $updated_brands = [];
            foreach ($data as $brand_name => $model_keywords) {

                // Get the term ID for the brand
                // $brand_term = get_term_by('name', $brand_name, $taxonomy);
                $brand_term = $this->get_equipment_brand_by_original_name($brand_name);
                if ($brand_term) {
                    $brand_id = $brand_term->term_id;
                    $updated_brands[$brand_id] = $brand_name;
                    // Get existing keywords from term meta
                    update_term_meta($brand_id, '_model_filter_keywords', $model_keywords);
                }
            }

            echo '<pre>';
            print_r('Total updated brands :- ' . count($updated_brands));
            echo '</pre>';
            echo '<pre>';
            print_r('Total brands in sheet :- ' . count($data));
            echo '</pre>';
            echo 'updated Brands :---';
            echo '<pre>';
            print_r($updated_brands);
            echo '</pre>';
            echo 'Total sheet brands :-';
            echo '<pre>';
            print_r($updated_brands);
            echo '</pre>';
            die();
        }

        return "Equipment brand keywords updated successfully!";
    }

    function get_equipment_brand_by_original_name($original_name)
    {
        global $wpdb;

        // Sanitize the input
        $original_name = sanitize_text_field($original_name);

        // Query to fetch the term ID based on meta key-value pair
        $term_id = $wpdb->get_var($wpdb->prepare("
            SELECT term_id FROM {$wpdb->termmeta} 
            WHERE meta_key = 'original_name' 
            AND meta_value = %s 
            LIMIT 1
        ", $original_name));

        // If a matching term is found, fetch its details
        if ($term_id) {
            $term = get_term($term_id, 'equipment-brand');
            return $term;
        }

        return null; // Return null if no match is found
    }

    public function ck_import_brand_compatiblity_data()
    {
        $is_updated_once = get_option('is_brand_compatiblity_data_imported');
        $arr = [];
        if ($is_updated_once == '2') {
            global $wpdb;
            $table_name = $wpdb->prefix . 'brand_compatibility';
            // $csvFile = plugin_dir_path(__FILE__) . 'sheet/brand_compatibility_04_oct_2025.csv';
            $csvFile = plugin_dir_path(__FILE__) . 'sheet/Brand Compatibility Done-11-02-25.csv';
            // $csvFile = plugin_dir_path(__FILE__) . 'sheet/Copy of Sadhana Brand Compatibility Done 29-10-24.xlsx - Main #1.csv';
            // $csvFile = plugin_dir_path(__FILE__) . 'sheet/Brand-compatibility-22-10-2024 - Sheet1.csv';
            // $csvFile =   plugin_dir_path(__FILE__) . 'sheet/model-brand-compatibility-new.csv'; // commented on 08-10-2024
            // $csvFile =   plugin_dir_path(__FILE__) . 'sheet/brand-compatibility-new.csv';
            // $csvFile =   plugin_dir_path(__FILE__) . 'sheet/john-deer-compatibility-sheet-head-type2.csv';

            // Check if the file exists
            if (!file_exists($csvFile)) {
                die("File not found. Please check the file path.");
            }

            // Open the CSV file for reading
            if (($handle = fopen($csvFile, 'r')) !== FALSE) {
                // Get the headers
                $headers = fgetcsv($handle, 1000, ',');

                // Initialize an empty array to hold the CSV data
                $data = [];
                $existing_models = [];
                $new_models = [];
                $total_entries = 0;

                // Loop through the file line by line
                while (($row = fgetcsv($handle, 1000, ',')) !== FALSE) {
                    // Combine the row data with the headers
                    $data = array_combine($headers, $row);
                    $total_entries++;
                    // echo '<pre>';
                    // print_r($data);
                    // echo '</pre>';
                    // die();
                    // if (isset($data['Head Type'])) {
                    // if (in_array($data['Brand Name'], $arr)) {
                    // Check if model_name exists in the table
                    $existing_entry = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM $table_name WHERE brand_name = %s AND model_name = %s AND front_pin = %d",
                        $data['Brand Name'],
                        $data['Model Name'],
                        $data['Front Pin']
                    ));

                    $center_to_center = isset($data['Center to Center']) ? $data['Center to Center'] : '';
                    $carrier_weight_class = isset($data['Carrier Weight Class']) ? $data['Carrier Weight Class'] : '';
                    // $pin_size = isset($data['Pin Size']) ? $data['Pin Size'] : '';
                    $front_pin = isset($data['Front Pin']) ? $data['Front Pin'] : '';
                    $rear_pin = isset($data['Rear Pin']) ? $data['Rear Pin'] : '';
                    $front_ear_to_ear = isset($data['Front Ear to Ear']) ? $data['Front Ear to Ear'] : '';
                    $back_ear_to_ear = isset($data['Back Ear to Ear']) ? $data['Back Ear to Ear'] : '';

                    $min_width = '';
                    $max_width = '';
                    if ($carrier_weight_class) {
                        $width_range = $this->get_width_range($carrier_weight_class);
                        if ($width_range) {
                            $min_width = $width_range['min_width'];
                            $max_width = $width_range['max_width'];
                        }
                    }

                    $head_type = isset($data['Head Type']) ? $data['Head Type'] : '';

                    $jd_head_style = isset($data['JD Head Style']) ? $data['JD Head Style'] : 0;
                    $pin_on_head_style = isset($data['Pin-on Head Style']) ? $data['Pin-on Head Style'] : 0;
                    $bobcat_head_style = isset($data['Bobcat Head Style']) ? $data['Bobcat Head Style'] : 0;

                    $coupler_style = [];

                    if (isset($data['JD Head Style']) && $data['JD Head Style'] == 1) {
                        $coupler_style[] = 'JD Head Style';
                    }

                    if (isset($data['Bobcat Head Style']) && $data['Bobcat Head Style'] == 1) {
                        $coupler_style[] = 'Bobcat Head Style';
                    }

                    if (isset($data['Pin-on Head Style']) && $data['Pin-on Head Style'] == 1) {
                        $coupler_style[] = 'Pin-on Head Style';
                    }

                    if (!empty($coupler_style)) {
                        $coupler_style = implode(',', $coupler_style);
                    }
                    // echo '<pre>';
                    // print_r($coupler_style);
                    // echo '</pre>';
                    // die();

                    if ($existing_entry) {

                        // Update the existing entry
                        $wpdb->update(
                            $table_name,
                            array(
                                // 'brand_name' => $data['Brand Name'],
                                // 'center_to_center' => $center_to_center,
                                'front_pin' => $front_pin,
                                'rear_pin' => $rear_pin,
                                'front_ear_to_ear' => $front_ear_to_ear,
                                'back_ear_to_ear' => $back_ear_to_ear,
                                'coupler_style' => $coupler_style,
                                'ear_to_ear' => $data['Ear to Ear'],
                                'carrier_weight_class' => $carrier_weight_class,
                                'carrier_weight_class_min' => $min_width,
                                'carrier_weight_class_max' => $max_width,
                                'attachment_types' => $data['Attachment Types'],
                                'head_type' => $head_type,
                                'attachment_types' => $data['Attachment Types'],
                                'head_type' => $head_type,
                                'coupler_style' => $coupler_style,
                                'pin_on_head_style' => $pin_on_head_style,
                                'jd_head_style' => $jd_head_style,
                                'bobcat_head_style' => $bobcat_head_style,
                            ),
                            array('model_name' => $data['Model Name'])
                        );

                        $existing_models[] = $data['Model Name'];
                    } else {

                        // Insert new entry
                        $wpdb->insert(
                            $table_name,
                            array(
                                'brand_name' => $data['Brand Name'],
                                'model_name' => $data['Model Name'],
                                'center_to_center' => $center_to_center,
                                'pin_size' => $front_pin, // In the old sheet it was pin size
                                'front_pin' => $front_pin,
                                'rear_pin' => $rear_pin,
                                'ear_to_ear' => $front_ear_to_ear, // In the old sheet it was ear to ear
                                'front_ear_to_ear' => $front_ear_to_ear,
                                'back_ear_to_ear' => $back_ear_to_ear,
                                'carrier_weight_class' => $carrier_weight_class,
                                'carrier_weight_class_min' => $min_width,
                                'carrier_weight_class_max' => $max_width,
                                'attachment_types' => $data['Attachment Types'],
                                'head_type' => $head_type,
                                'coupler_style' => $coupler_style,
                                'pin_on_head_style' => $pin_on_head_style,
                                'jd_head_style' => $jd_head_style,
                                'bobcat_head_style' => $bobcat_head_style,
                            )
                        );

                        $new_models[] = $data['Model Name'];
                    }
                }


                // Close the file handle
                fclose($handle);
            } else {
                die("Error opening the file.");
            }
            update_option('is_brand_compatiblity_data_imported', 3);
            echo 'Data imported Succesfully!';
        } else {
            echo 'Data already imported!';
        }
        echo '<pre>';
        print_r($is_updated_once);
        echo '</pre>';
        echo 'Total entries :- ' . $total_entries;
        echo '<pre>';
        echo '</pre>';
        echo 'Updated entry :- ' . count($existing_models);
        echo '<pre>';
        print_r(implode(',', $existing_models));
        echo '</pre>';
        echo 'New entry :- ' . count($new_models);
        echo '<pre>';
        print_r(implode(',', $new_models));
        echo '</pre>';
        die();
    }


    // public function ck_import_brand_compatiblity_data()
    // {
    //     $is_updated_once = get_option('is_brand_compatiblity_data_imported');
    //     $arr = ['Caterpillar', 'Hitachi', 'Terex', 'New Holland', 'Volvo', 'Nagano', 'Komatsu', 'Sany'];

    //     if (!$is_updated_once) {
    //         global $wpdb;
    //         $table_name = $wpdb->prefix . 'brand_compatibility';
    //         // $csvFile =   plugin_dir_path(__FILE__) . 'sheet/brand-compatibility-new.csv';
    //         $csvFile =   plugin_dir_path(__FILE__) . 'sheet/model-brand-compatibility-new.csv';

    //         // Check if the file exists
    //         if (!file_exists($csvFile)) {
    //             die("File not found. Please check the file path.");
    //         }

    //         // Open the CSV file for reading
    //         if (($handle = fopen($csvFile, 'r')) !== FALSE) {
    //             // Get the headers
    //             $headers = fgetcsv($handle, 1000, ',');

    //             // Initialize an empty array to hold the CSV data
    //             $data = [];

    //             // Loop through the file line by line
    //             while (($row = fgetcsv($handle, 1000, ',')) !== FALSE) {
    //                 // Combine the row data with the headers
    //                 $data = array_combine($headers, $row);

    //                 // if (in_array($data['Brand Name'], $arr)) {
    //                     // Check if model_name exists in the table
    //                     $existing_entry = $wpdb->get_row($wpdb->prepare(
    //                         "SELECT * FROM $table_name WHERE model_name = %s",
    //                         $data['Model Name']
    //                     ));

    //                     $width_range = $this->get_width_range($data['Carrier Weight Class']);
    //                     $min_width = '';
    //                     $max_width = '';
    //                     if ($width_range) {
    //                         $min_width = $width_range['min_width'];
    //                         $max_width = $width_range['max_width'];
    //                     }

    //                     if ($existing_entry) {
    //                         // Update the existing entry
    //                         $wpdb->update(
    //                             $table_name,
    //                             array(
    //                                 'brand_name' => $data['Brand Name'],
    //                                 'center_to_center' => $data['Center to Center'],
    //                                 'pin_size' => $data['Pin Size'],
    //                                 'ear_to_ear' => $data['Ear to Ear'],
    //                                 'carrier_weight_class' => $data['Carrier Weight Class'],
    //                                 'carrier_weight_class_min' => $min_width,
    //                                 'carrier_weight_class_max' => $max_width,
    //                                 'attachment_types' => $data['Attachment Types']
    //                             ),
    //                             array('model_name' => $data['Model Name'])
    //                         );
    //                     } else {
    //                         // Insert new entry
    //                         $wpdb->insert(
    //                             $table_name,
    //                             array(
    //                                 'brand_name' => $data['Brand Name'],
    //                                 'model_name' => $data['Model Name'],
    //                                 'center_to_center' => $data['Center to Center'],
    //                                 'pin_size' => $data['Pin Size'],
    //                                 'ear_to_ear' => $data['Ear to Ear'],
    //                                 'carrier_weight_class' => $data['Carrier Weight Class'],
    //                                 'carrier_weight_class_min' => $min_width,
    //                                 'carrier_weight_class_max' => $max_width,
    //                                 'attachment_types' => $data['Attachment Types']
    //                             )
    //                         );
    //                     }
    //                 // }
    //             }


    //             // Close the file handle
    //             fclose($handle);
    //         } else {
    //             die("Error opening the file.");
    //         }
    //         update_option('is_brand_compatiblity_data_imported', 1);
    //         echo 'Data imported Succesfully!';
    //     } else {
    //         echo 'Data already imported!';
    //     }
    //     echo '<pre>';
    //     print_r($is_updated_once);
    //     echo '</pre>';
    //     die();
    // }

    function ck_create_brand_compatibility_table()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'brand_compatibility';

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        brand_name varchar(255) NOT NULL,
        model_name varchar(255) NOT NULL,
        center_to_center varchar(255) NOT NULL,
        pin_size varchar(255) NOT NULL,
        ear_to_ear varchar(255) NOT NULL,
        carrier_weight_class varchar(255) NOT NULL,
        attachment_types varchar(255) NOT NULL,
        head_type VARCHAR(255),
        coupler_style VARCHAR(255),
        PRIMARY KEY  (id)
    ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
}

function ck_brand_compatibility()
{
    return Brand_compatibility::get_instance();
}
ck_brand_compatibility();
