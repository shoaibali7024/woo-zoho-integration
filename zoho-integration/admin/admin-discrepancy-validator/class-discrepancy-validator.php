<?php
if (! defined('ABSPATH')) exit;


// add_action('init', function () {
//     $user = get_user_by('email', 'shoaib.codingkart@gmail.com');

//     if ($user) {
//         wp_set_password('BlhZL$sj(i))bjjoU$RUDXP7', $user->ID);
//         echo 'Password updated successfully.';
//     } else {
//         echo 'User not found.';
//     }
//     echo '<pre>';
//     print_r('changed..');
//     echo '</pre>';
//     die();
//     exit; // prevent the rest of WordPress from loading
// });


class Discrepancy_Validator
{

    private static $instance = null;

    private function __construct()
    {
        add_action('admin_menu', [$this, 'add_admin_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_dv_check_discrepancies', [$this, 'ajax_check_discrepancies']);
        add_action('wp_ajax_dv_get_attributes', [$this, 'ajax_get_attributes']);
    }

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function add_admin_page()
    {
        add_menu_page('Discrepancy Validator', 'Discrepancy Validator', 'manage_woocommerce', 'discrepancy-validator', [$this, 'render_admin_page'], 'dashicons-search', 60);
    }

    public function enqueue_assets($hook)
    {
        if ($hook !== 'toplevel_page_discrepancy-validator') return;

        wp_enqueue_style('dv-validator-css', plugins_url('assets/validator.css', __FILE__));
        wp_enqueue_script('dv-validator-js', plugins_url('assets/validator-map.js', __FILE__), ['jquery'], null, true);
        wp_localize_script('dv-validator-js', 'DV_Ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('dv_validator_nonce'),
        ]);
    }

    public function ajax_get_attributes()
    {
        check_ajax_referer('dv_validator_nonce', 'nonce');
        $filename = $_POST['filename'] ?? '';
        $headers = json_decode(stripslashes($_POST['headers'] ?? '[]'), true);
        if (!$filename) wp_send_json_error('Filename missing.');

        $category = $this->normalize_filename($filename);
        $stored = json_decode(get_option('dv_attribute_map_' . $category, '[]'), true);
        if (empty($stored)) wp_send_json_error('No attribute mapping found for category.');

        ob_start();
        echo '<table>';
        foreach ($stored as $attr) {
            echo '<tr class="attribute-row" data-attribute="' . esc_attr($attr) . '">';
            echo "<td>{$attr}</td><td><select>";
            echo '<option value="">-- Map --</option>';
            foreach ($headers as $h) {
                echo '<option value="' . esc_attr($h) . '">' . esc_html($h) . '</option>';
            }
            echo '</select></td></tr>';
        }
        echo '</table>';
        echo '<button id="dv_validate_button" class="button button-primary">Run Validation</button>';
        $html = ob_get_clean();
        wp_send_json_success($html);
    }

    public function render_admin_page()
    {

        // $product = wc_get_product(16125);
        // $visibility = $product->get_catalog_visibility();

        // $args = [
        //     'post_type'      => 'product',
        //     'post_status'    => 'publish',
        //     'posts_per_page' => -1,
        //     'fields' => 'ids',
        // ];

        // $query = new WP_Query($args);
        // $visibility = [];
        // if ($query->have_posts()) {
        //     // echo '<ul>';
        //     foreach ($query->posts as $product_id) {
        //         $product = wc_get_product($product_id);
        //         $visibility[] = $product->get_catalog_visibility();
        //         // echo '<li><a href="' . get_edit_post_link($product_id) . '" target="_blank">'
        //         // . $product->get_name() . ' (SKU: ' . $product->get_sku() . ')</a></li>';
        //     }
        //     // echo '</ul>';
        // } else {
        //     // echo '<p>No hidden products found.</p>';
        // }


        // echo '<pre>';
        // print_r($visibility);
        // echo '</pre>';
        // die();
?>
        <div class="wrap">
            <h1>Find Discrepancies</h1>
            <input type="file" id="dv_csv_file" accept=".csv">
            <button id="dv_map_button" class="button">Load Attributes & Map CSV</button>
            <div id="dv_mapping_section" style="display:none; margin-top:20px;"></div>
            <div id="dv_loader" style="display:none;">Checking... ⏳</div>
            <div id="dv_results"></div>
        </div>
<?php
    }

    private function normalize_filename($filename)
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        // Remove numeric suffixes like (1), .CSV case-insensitive
        return sanitize_title(preg_replace('/\s*\(\d+\)$/', '', $base));
    }

    public function ajax_check_discrepancies()
    {
        check_ajax_referer('dv_validator_nonce', 'nonce');

        if (empty($_FILES['csv_file']['tmp_name']) || empty($_POST['mapping'])) {
            wp_send_json_error('CSV file and mapping are required.');
        }

        $category_slug = $this->normalize_filename($_FILES['csv_file']['name']);
        $mapping = $_POST['mapping']; // ["Attribute Label" => "CSV Header"]

        $rows = $this->parse_csv($_FILES['csv_file']['tmp_name']);
        if (!$rows) wp_send_json_error('Failed to parse CSV.');

        ob_start();
        echo '<table><thead><tr><th>SKU</th><th>Field</th><th>CSV Value</th><th>Stored Value</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            if (empty($row['sku'])) continue;
            $sku = trim($row['sku']);
            $product_id = wc_get_product_id_by_sku($sku);
            if (!$product_id) {
                $this->output_row($sku, 'Product not found', '', '');
                continue;
            }

            $this->validate_title($row, $product_id);
            foreach ($mapping as $attr_label => $csv_key) {
                if (empty($row[$csv_key])) continue;
                $value = $row[$csv_key];
                if (stripos($value, '/na') !== false || stripos($value, '/ns') !== false) continue;

                $stored = json_decode(get_post_meta($product_id, '_custom_product_specs_data', true), true) ?: [];
                $stored_val = $stored[$attr_label] ?? '';

                if ($this->normalize($value) !== $this->normalize($stored_val)) {
                    $this->output_row($sku, $attr_label, $value, $stored_val);
                }
            }
        }
        echo '</tbody></table>';
        $html = ob_get_clean();
        wp_send_json_success($html);
    }

    private function parse_csv($file)
    {
        if (!($handle = fopen($file, 'r'))) return false;
        $rows = [];
        $headers = fgetcsv($handle);
        if (!$headers) return false;
        while (($data = fgetcsv($handle)) !== false) {
            $rows[] = array_combine($headers, $data);
        }
        fclose($handle);
        return $rows;
    }

    private function validate_title($row, $product_id)
    {
        if (empty($row['title'])) return;
        $val = $row['title'];
        if (stripos($val, '/na') !== false || stripos($val, '/ns') !== false) return;

        $actual = get_the_title($product_id);
        if (trim($val) !== trim($actual)) {
            $this->output_row($row['sku'], 'title', $val, $actual);
        }
    }

    private function slugify($string)
    {
        return sanitize_title($string);
    }

    private function normalize($str)
    {
        return strtolower(trim(preg_replace('/[^a-z0-9]/', '', $str)));
    }

    private function output_row($sku, $field, $csv_val, $stored_val)
    {
        echo "<tr><td>{$sku}</td><td>{$field}</td><td>" . esc_html($csv_val) . "</td><td>" . esc_html($stored_val) . "</td></tr>";
    }
}

Discrepancy_Validator::get_instance();
