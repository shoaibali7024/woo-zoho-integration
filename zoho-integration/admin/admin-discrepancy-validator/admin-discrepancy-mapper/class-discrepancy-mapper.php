<?php
if (!defined('ABSPATH')) exit;

class Discrepancy_Mapper
{

    private static $instance = null;

    private function __construct()
    {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
    }

    public static function get_instance()
    {
        return self::$instance ?? self::$instance = new self();
    }

    public function add_settings_page()
    {
        add_submenu_page(
            'discrepancy-validator',
            'Attribute Mapper',
            'Attribute Mapper',
            'manage_woocommerce',
            'discrepancy-mapper',
            [$this, 'settings_page_html']
        );
    }

    public function register_settings()
    {
        register_setting('dv_mapper_settings', 'dv_mapper_settings');
    }

    public function settings_page_html()
    {
        $options = get_option('dv_mapper_settings', []);
        $cats = get_terms('product_cat', ['hide_empty' => false]);
?>
        <div class="wrap">
            <h1>Discrepancy Attribute Mapper</h1>
            <form method="post" action="options.php">
                <?php settings_fields('dv_mapper_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th>Category</th>
                        <td>
                            <select id="dv_cat_select" name="dv_mapper_settings[category]">
                                <?php foreach ($cats as $cat): ?>
                                    <option value="<?= esc_attr($cat->slug) ?>" <?= selected($options['category'] ?? '', $cat->slug, false) ?>>
                                        <?= esc_html($cat->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Attributes</th>
                        <td id="dv_attr_list">
                            <?php $this->render_attributes_checkboxes($options['category'] ?? '', $options['attributes'] ?? []); ?>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Save Mapping'); ?>
            </form>
        </div>
<?php
    }

    private function render_attributes_checkboxes($category, $saved_attrs)
    {
        $attrs = $this->get_attributes_for_category($category);
        if (empty($attrs)) {
            echo '<em>Select a category to load attributes.</em>';
            return;
        }
        foreach ($attrs as $attr) {
            $checked = in_array($attr, $saved_attrs) ? 'checked' : '';
            echo "<label><input type='checkbox' name='dv_mapper_settings[attributes][]' value='" . esc_attr($attr) . "' {$checked}> " . esc_html($attr) . "</label><br>";
        }
    }

    private function get_attributes_for_category($slug)
    {
        if (!$slug) return [];
        $products = wc_get_products(['limit' => 20, 'category' => [$slug]]);
        $attrs = [];
        foreach ($products as $prod) {
            $stored = json_decode($prod->get_meta('_custom_product_specs_data') ?: '[]', true);
            if (is_array($stored)) {
                $attrs = array_merge($attrs, array_keys($stored));
            }
        }
        return array_unique($attrs);
    }
}

Discrepancy_Mapper::get_instance();
