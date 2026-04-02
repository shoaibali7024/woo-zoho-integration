<?php
add_action('init', ['JMA_Product_Exporter', 'init']);

class JMA_Product_Exporter
{
    private static $instance;

    public static function init()
    {
        if (!self::$instance) {
            self::$instance = new self();
        }
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'register_export_page']);
        add_action('admin_init', [$this, 'maybe_export_csv']);
    }

    public function register_export_page()
    {
        add_submenu_page(
            'woocommerce',
            'Export Products',
            'Export Products',
            'manage_woocommerce',
            'jma-export-products',
            [$this, 'render_export_page']
        );
    }

    public function render_export_page()
    {
        $categories = get_terms('product_cat', [
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ]);
?>
        <div class="wrap">
            <h1>Export Products as CSV</h1>
            <form method="get">
                <input type="hidden" name="page" value="jma-export-products">
                <input type="hidden" name="export_csv" value="1">
                <table class="form-table">
                    <tr>
                        <th>Category</th>
                        <td>
                            <select name="category">
                                <option value="">—All Categories—</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo esc_attr($cat->slug); ?>">
                                        <?php echo esc_html($cat->name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Custom Meta Keys (comma-separated)</th>
                        <td>
                            <?php
                            $meta_keys = ['_custom_product_specs_data'];

                            $selected_meta_keys = $_GET['meta_keys'] ?? [];
                            ?>
                            <select name="meta_keys[]" multiple size="5">
                                <option value="">—Select Meta Keys—</option>
                                <?php foreach ($meta_keys as $meta_key): ?>
                                    <option value="<?php echo esc_attr($meta_key); ?>"
                                        <?php selected(in_array($meta_key, $selected_meta_keys)); ?>>
                                        <?php echo esc_html($meta_key); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <!-- <textarea name="meta_keys" rows="2" cols="50">
                                <?php echo esc_textarea($_GET['meta_keys'] ?? ''); ?>
                            </textarea> -->
                        </td>
                    </tr>
                </table>
                <?php submit_button('Export CSV'); ?>
            </form>
        </div>
<?php
    }

    public function maybe_export_csv()
    {
        // echo '<pre>';
        // print_r($_GET);
        // echo '</pre>';
        // die();
        if (!isset($_GET['export_csv']) || $_GET['export_csv'] != 1) {
            return;
        }

        // Prevent any output before headers
        ob_clean();

        $category_slug = sanitize_text_field($_GET['category'] ?? '');
        // $meta_keys_csv = sanitize_text_field($_GET['meta_keys'] ?? '');
        $meta_keys = isset($_GET['meta_keys']) && is_array($_GET['meta_keys'])
            ? array_map('sanitize_text_field', $_GET['meta_keys'])
            : [];

        $this->generate_csv($category_slug, $meta_keys);
        exit;
    }

    private function generate_csv($category_slug, $meta_keys_csv)
    {
        $meta_keys = $meta_keys_csv; //array_filter(array_map('trim', explode(',', $meta_keys_csv)));

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="products-export-' . ($category_slug ?: 'all') . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        $columns = ['sku', 'title', 'slug', 'description', 'categories', 'attributes'];
        foreach ($meta_keys as $key) {
            $columns[] = 'meta' . $key;
        }
        fputcsv($output, $columns);

        $products = get_posts([
            'post_type'      => 'product',
            'posts_per_page' => -1,
            'product_cat'    => $category_slug ? $category_slug : '',
        ]);

        foreach ($products as $post) {
            $prod = wc_get_product($post->ID);
            if (!$prod) continue;

            $row = [
                $prod->get_sku(),
                $prod->get_name(),
                $prod->get_slug(),
                strip_tags($prod->get_description()),
                implode('|', wp_get_post_terms($post->ID, 'product_cat', ['fields' => 'names'])),
                implode(';', array_map(function ($attr) use ($post) {
                    $name = $attr->get_name();
                    $values = $attr->is_taxonomy()
                        ? implode('|', wc_get_product_terms($post->ID, $name, ['fields' => 'names']))
                        : implode('|', $attr->get_options());
                    return "{$name}:{$values}";
                }, $prod->get_attributes())),
            ];

            foreach ($meta_keys as $key) {
                $row[] = maybe_serialize(get_post_meta($post->ID, $key, true));
            }

            fputcsv($output, $row);
        }

        fclose($output);
    }
}
