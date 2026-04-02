<?php


class Handle_Zoho_Quotes
{

    private static $instance = null;

    public static function get_instance()
    {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('init', [$this, 'register_quote_post_type']);
        add_action('add_meta_boxes', [$this, 'add_quote_metaboxes']);

        add_filter('manage_quote_posts_columns', [$this, 'modify_quote_columns']);
        add_action('manage_quote_posts_custom_column', [$this, 'render_quote_columns'], 10, 2);

        // add_action('wp', [$this, 'ck_test']);
    }

    function ck_test()
    {
        if (!isset($_GET['jma-dev-klv'])) {
            return;
        }

        $quotes = get_post_meta(26840, '_quotes_data', true);
        $quote_id = $this->insert_new_quote($quotes);
        echo '<pre>';
        print_r($quote_id);
        echo '</pre>';
        echo '<pre>';
        print_r($quotes);
        echo '</pre>';
        die();
    }

    public function register_quote_post_type()
    {
        register_post_type('quote', [
            'labels' => [
                'name' => 'Quotes',
                'singular_name' => 'Quote',
            ],
            'public' => false,
            'show_ui' => true,
            'has_archive' => false,
            'supports' => ['title', 'custom-fields'],
            'menu_icon' => 'dashicons-media-document',
        ]);
    }


    public function add_quote_metaboxes()
    {
        add_meta_box(
            'quote_details_box',
            'Quote Details',
            [$this, 'render_quote_metabox'],
            'quote',
            'normal',
            'default'
        );
    }

    public function render_quote_metabox($post)
    {
        // General Info
        $meta_fields = [
            'quote_number'   => 'Quote Number',
            'contact_name'   => 'Contact Name',
            'account_name'   => 'Account Name',
            'owner_name'     => 'Owner',
            'billing_street' => 'Billing Street',
            'billing_city'   => 'Billing City',
            'billing_state'  => 'Billing State',
            'billing_code'   => 'Billing Postcode',
            'billing_country' => 'Billing Country',
            'shipping_city'  => 'Shipping City',
            'shipping_state' => 'Shipping State',
            'shipping_code'  => 'Shipping Postcode',
            'shipping_country' => 'Shipping Country',
            'phone'          => 'Phone',
            'email'          => 'Email',
            'subtotal'       => 'Subtotal',
            'discount'       => 'Discount',
            'modification'   => 'Modification',
            'total_shipping' => 'Total Shipping',
            'tax_total'      => 'Tax Total',
            'free_modification' => 'Free Modification',
            'free_shipping'     => 'Free Shipping',
            'grand_total'       => 'Grand Total',
        ];

        echo '<h4>General Info</h4><table class="widefat"><tbody>';
        foreach ($meta_fields as $key => $label) {
            $value = get_post_meta($post->ID, $key, true);
            // Add currency for price fields
            if (in_array($key, ['subtotal', 'discount', 'modification', 'free_shipping', 'free_modification', 'total_shipping', 'tax_total', 'grand_total'])) {
                $value = '$' . number_format((float)$value, 2);
            }
            if (in_array($key, ['free_modification', 'free_shipping']) && !$value) {
            } else {
                echo "<tr><th style='width:200px'>{$label}</th><td>{$value}</td></tr>";
            }
        }
        echo '</tbody></table>';

        // Line Items
        $items = get_post_meta($post->ID, 'quoted_items', true);
        if (!empty($items) && is_array($items)) {
            echo '<h4 style="margin-top:30px;">Line Items</h4>
        <table class="widefat">
        <thead><tr>
            <th>Name</th><th>SKU</th><th>Qty</th><th>Price</th>
            <th>Total</th><th>Shipping</th><th>Discount</th><th>Modification</th>
            <th>Carrier</th><th>Free Shipping</th><th>Free Modification</th>
            <th>Pickup</th><th>Transit Days</th>
        </tr></thead><tbody>';

            foreach ($items as $item) {
                echo '<tr>';
                echo '<td>' . esc_html($item['name'] ?? '') . '</td>';
                echo '<td>' . esc_html($item['sku'] ?? '') . '</td>';
                echo '<td>' . esc_html($item['qty'] ?? '') . '</td>';
                echo '<td>$' . number_format((float)($item['list_price'] ?? 0), 2) . '</td>';
                echo '<td>$' . number_format((float)($item['net_total'] ?? 0), 2) . '</td>';
                echo '<td>$' . number_format((float)($item['shipping'] ?? 0), 2) . '</td>';
                echo '<td>$' . number_format((float)($item['discount'] ?? 0), 2) . '</td>';
                echo '<td>$' . number_format((float)($item['modification'] ?? 0), 2) . '</td>';
                echo '<td>' . esc_html($item['carrier_name'] ?? '') . '</td>';
                echo '<td>' . (!empty($item['free_shipping']) ? 'Yes' : 'No') . '</td>';
                echo '<td>' . (!empty($item['free_modification']) ? 'Yes' : 'No') . '</td>';
                echo '<td>' . (!empty($item['pickup']) ? 'Yes' : 'No') . '</td>';
                echo '<td>' . esc_html($item['transit_days'] ?? '') . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        }

        // Taxes
        $taxes = get_post_meta($post->ID, 'line_tax', true);
        if (!empty($taxes) && is_array($taxes)) {
            echo '<h4 style="margin-top:30px;">Taxes</h4>
        <table class="widefat">
        <thead><tr>
            <th>Name</th><th>Percentage</th><th>Value</th>
        </tr></thead><tbody>';

            foreach ($taxes as $tax) {
                $val = '$' . number_format((float)($tax['value'] ?? 0), 2);
                echo '<tr>';
                echo '<td>' . esc_html($tax['name'] ?? '') . '</td>';
                echo '<td>' . esc_html($tax['percentage'] ?? '') . '%</td>';
                echo '<td>' . $val . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        }
    }

    public function modify_quote_columns($columns)
    {
        $columns['quote_number'] = 'Quote #';
        $columns['total'] = 'Total';
        return $columns;
    }

    public function render_quote_columns($column, $post_id)
    {
        if ($column === 'quote_number') {
            echo esc_html(get_post_meta($post_id, 'quote_number', true));
        }
        if ($column === 'total') {
            echo wc_price(get_post_meta($post_id, 'grand_total', true));
        }
    }

    public function create_quotes(\WP_REST_Request $request)
    {
        $data = $request->get_json_params();

        if (empty($data['Quote_Number'])) {
            return new WP_Error('missing_quote_number', 'Quote_Number is required', ['status' => 400]);
        }

        $quote_id = $this->insert_new_quote($data);

        return rest_ensure_response([
            'success'   => true,
            'quote_id'  => $quote_id,
            'post_title' => get_the_title($quote_id),
        ]);
    }

    /**
     * Normalize number (float) from mixed input
     */
    private function num($val, $default = 0.0)
    {
        if ($val === '' || $val === null) return (float)$default;
        if (is_bool($val)) return $val ? 1.0 : 0.0;
        if (is_numeric($val)) return (float)$val;
        return (float)$default;
    }

    /**
     * Truthy to strict bool
     */
    private function bool($val)
    {
        return !empty($val) && $val !== '0' && $val !== 0;
    }

    /**
     * Main writer: always makes WP a replica of Zoho payload.
     */
    public function insert_new_quote($data)
    {
        $quote_number = sanitize_text_field($data['Quote_Number']);
        $contact_name = isset($data['Contact_Name']['name']) ? sanitize_text_field($data['Contact_Name']['name']) : '';
        $account_name = isset($data['Account_Name']['name']) ? sanitize_text_field($data['Account_Name']['name']) : '';
        $owner_name   = isset($data['Owner']['name'])       ? sanitize_text_field($data['Owner']['name'])       : '';

        $klaviyo_container = []; // This will contain the data to be triggered to the (klaviyo) email.
        $klaviyo_container['quote_number'] = $quote_number;
        $klaviyo_container['contact_name'] = $contact_name;
        $klaviyo_container['email'] = isset($data['Email_1']) ? sanitize_text_field($data['Email_1']) : '';
        $klaviyo_container['account_name'] = $account_name;

        // Find existing by quote_number
        $existing = get_posts([
            'post_type'   => 'quote',
            'meta_key'    => 'quote_number',
            'meta_value'  => $quote_number,
            'post_status' => 'any',
            'numberposts' => 1,
            'fields'      => 'ids',
        ]);

        if (!empty($existing)) {
            $quote_id = (int)$existing[0];
            wp_update_post([
                'ID'         => $quote_id,
                'post_title' => $contact_name !== '' ? "{$contact_name}" : "Quote {$quote_number}",
            ]);
        } else {
            $quote_id = wp_insert_post([
                'post_type'   => 'quote',
                'post_title'  => $contact_name !== '' ? "{$contact_name}" : "Quote {$quote_number}",
                'post_status' => 'publish',
            ]);
            update_post_meta($quote_id, 'quote_number', $quote_number);
        }

        $klaviyo_container['wp_quote_id'] = $quote_id;

        /**
         * ITEMS — replace fully so removals are reflected.
         */
        $line_items = [];
        $free_modification_total = 0.0;
        $free_shipping_total = 0.0;
        $discount = $this->num($data['Discount'] ?? 0);

        if (!empty($data['Quoted_Items']) && is_array($data['Quoted_Items'])) {
            foreach ($data['Quoted_Items'] as $item) {
                $name  = isset($item['Product_Name']['name']) ? sanitize_text_field($item['Product_Name']['name']) : '';
                $sku   = isset($item['SKU_1']) ? sanitize_text_field($item['SKU_1']) : '';
                $product_id = wc_get_product_id_by_sku($sku);
                $image_url = get_the_post_thumbnail_url($product_id, 'woocommerce_gallery_thumbnail');

                // Fallback to placeholder if no image
                if (!$image_url) {
                    $image_url = wc_placeholder_img_src('woocommerce_gallery_thumbnail');
                }

                $qty   = $this->num($item['Quantity'] ?? 1, 1);
                $list  = $this->num($item['List_Price'] ?? 0);
                $net   = $this->num($item['Net_Total'] ?? 0);
                $mod   = $this->num($item['Modification'] ?? 0);
                $ship  = $this->num($item['Shipping'] ?? 0);
                $disc  = $this->num($item['Discount'] ?? 0);
                $carrier = isset($item['Carrier_Name']) ? sanitize_text_field($item['Carrier_Name']) : '';
                $free_ship = $this->bool($item['Free_Shipping'] ?? false);
                $free_mod  = $this->bool($item['Free_Modification'] ?? false);
                $pickup    = $this->bool($item['Pickup'] ?? false);
                $transit   = isset($item['Transit_Days']) ? sanitize_text_field($item['Transit_Days']) : '';

                if ($free_mod) {
                    $free_modification_total += $mod;
                }

                if ($free_ship) {
                    $free_shipping_total     += $ship;
                }

                if ($disc) {
                    $discount += $disc;
                }

                $line_items[] = [
                    'name'                 => $name,
                    'img_url'              => $image_url,
                    'sku'                  => $sku,
                    'qty'                  => $qty,
                    'list_price'           => $list,
                    'list_price_formatted' => wc_price($list),
                    'net_total'            => $net,
                    'net_total_formatted'  => wc_price($net),
                    'modification'         => $mod,
                    'shipping'             => $ship,
                    'discount'             => $disc,
                    'carrier_name'         => $carrier,
                    'free_shipping'        => $free_ship,
                    'free_modification'    => $free_mod,
                    'pickup'               => $pickup,
                    'transit_days'         => $transit,
                ];
            }
        }

        $klaviyo_container['line_items'] = $line_items;

        // Overwrite items meta (removal reflected by saving empty array)
        update_post_meta($quote_id, 'quoted_items', $line_items);

        /**
         * CORE FIELDS — set to Zoho values, defaulting to 0/'' if omitted
         * so removals/clears in Zoho reflect here.
         */
        $text_map = [
            'billing_state'      => 'Billing_State1',
            'billing_city'       => 'Billing_City',
            'billing_code'       => 'Billing_Code',
            'billing_street'     => 'Billing_Street',
            'billing_country'    => 'Billing_Country1',
            'shipping_country'   => 'Shipping_Country1',
            'shipping_state'     => 'Shipping_State1',
            'shipping_code'      => 'Shipping_Code',
            'shipping_city'      => 'Shipping_City',
            'phone'              => 'Phone_1',
            'email'              => 'Email_1',
            'description'        => 'Description',
        ];
        foreach ($text_map as $meta_key => $json_key) {
            $val = isset($data[$json_key]) ? sanitize_text_field($data[$json_key]) : '';
            update_post_meta($quote_id, $meta_key, $val);
        }

        $billing_detail['billing_street'] = isset($data['Billing_Street']) ? sanitize_text_field($data['Billing_Street']) : '';
        $billing_detail['billing_city'] = isset($data['Billing_City']) ? sanitize_text_field($data['Billing_City']) : '';
        $billing_detail['billing_code'] = isset($data['Billing_Code']) ? sanitize_text_field($data['Billing_Code']) : '';
        $billing_detail['billing_state'] = isset($data['Billing_State1']) ? sanitize_text_field($data['Billing_State1']) : '';
        $billing_detail['billing_country'] = isset($data['Billing_Country1']) ? sanitize_text_field($data['Billing_Country1']) : 'US';

        $klaviyo_container['billing_detail'] = $billing_detail; // Store Billing Detail..

        // $shipping_detail['shipping_street'] = isset($data['Shipping_Street']) ? sanitize_text_field($data['Billing_Street']) : '';
        $shipping_detail['shipping_city'] = isset($data['Shipping_City']) ? sanitize_text_field($data['Shipping_City']) : '';
        $shipping_detail['shipping_code'] = isset($data['Shipping_Code']) ? sanitize_text_field($data['Shipping_Code']) : '';
        $shipping_detail['shipping_state'] = isset($data['Shipping_State1']) ? sanitize_text_field($data['Shipping_State1']) : '';
        $shipping_detail['shipping_country'] = isset($data['Shipping_Country1']) ? sanitize_text_field($data['Shipping_Country1']) : 'US';

        $klaviyo_container['shipping_detail'] = $shipping_detail; // Store Shipping Detail..

        // Numbers default to 0 if missing
        $num_map = [
            'subtotal'        => 'Sub_Total',
            'total_shipping'  => 'Product_Total_Shipping',
            'tax_total'       => 'Tax',
            'discount'        => 'Discount',
            'modification'    => 'Modification',
            'grand_total'     => 'Grand_Total',
        ];

        foreach ($num_map as $meta_key => $json_key) {
            $val = $this->num($data[$json_key] ?? 0);
            update_post_meta($quote_id, $meta_key, $val);
        }

        if ($data['Modification'] > 0) {
            $quote_charges['Modification'] = wc_price($this->num($data['Modification'] ?? 0));
        }

        if ($free_modification_total > 0) {
            $quote_charges['Free Modification'] = wc_price('-' . $free_modification_total);
        }

        if ($free_shipping_total > 0) {
            $quote_charges['Free Shipping'] =  wc_price('-' . $free_shipping_total);
        }

        if ($discount > 0) {
            $quote_charges['Discount'] = wc_price('-' . $discount);
        }

        $klaviyo_container['quote_charges'] = $quote_charges; // Store Quote charges..
        $klaviyo_container['subtotal'] = wc_price($this->num($data['Sub_Total']));
        $klaviyo_container['total'] = wc_price($this->num($data['Grand_Total']));
        $klaviyo_container['shipping_total'] = $this->num($data['Product_Total_Shipping']);
        $klaviyo_container['shipping_total_formatted'] = wc_price($this->num($data['Product_Total_Shipping']));

        // Derived totals from items (always recomputed)
        update_post_meta($quote_id, 'free_modification', $free_modification_total);
        update_post_meta($quote_id, 'free_shipping', $free_shipping_total);
        update_post_meta($quote_id, 'discount', $discount);

        // Contact / account / owner
        update_post_meta($quote_id, 'contact_name', $contact_name);
        update_post_meta($quote_id, 'account_name', $account_name);
        update_post_meta($quote_id, 'owner_name',   $owner_name);

        /**
         * TAXES — replicate exactly.
         * If Zoho sends no $line_tax, clear it and zero tax_total.
         */
        if (!empty($data['$line_tax']) && is_array($data['$line_tax'])) {
            // Normalize numeric parts inside taxes for consistency
            $line_tax = array_map(function ($t) {
                return [
                    'name'       => isset($t['name']) ? sanitize_text_field($t['name']) : '',
                    'percentage' => $this->num($t['percentage'] ?? 0),
                    'id'         => isset($t['id']) ? sanitize_text_field($t['id']) : '',
                    'value'      => $this->num($t['value'] ?? 0),
                ];
            }, $data['$line_tax']);

            $klaviyo_container['line_tax'] = $line_tax; // Store Quote line tax..
            $klaviyo_container['tax'] = $data['Tax']; // Store Quote tax..
            $klaviyo_container['tax_formatted'] = wc_price($data['Tax']); // Store Quote tax..


            update_post_meta($quote_id, 'line_tax', $line_tax);

            // If Zoho sends Tax total, we've already stored it above; if not, recompute to be safe:
            if (!isset($data['Tax'])) {
                $sum = 0.0;
                foreach ($line_tax as $t) {
                    $sum += $t['value'];
                }
                update_post_meta($quote_id, 'tax_total', $sum);
            }
        } else {
            // Explicitly clear taxes to match Zoho removal
            delete_post_meta($quote_id, 'line_tax');
            update_post_meta($quote_id, 'tax_total', 0);
        }

        // Keep raw payload for debugging/trace
        update_post_meta($quote_id, '_quotes_data', $data);

        $klaviyo_container['download_pdf_url'] = home_url() . '?quote-pdf-download=' . base64_encode($quote_id);
        do_action('quote_created_after', $quote_id, $klaviyo_container);

        return $quote_id;
    }
} // Class Ends 



function zoho_quotes_object()
{
    $object = Handle_Zoho_Quotes::get_instance();
    return $object;
}

zoho_quotes_object();
