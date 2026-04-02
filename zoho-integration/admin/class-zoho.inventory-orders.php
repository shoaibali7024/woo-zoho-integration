<?php

/**
 * @class    ZohoInventoryOrders
 * Journey of the Order :- Create/Get Customer ->Create Sales Order -> Create Invoice -> Record Payment for Invoice -> Create Package
 * @category Integration
 * @author   Shoaib Ali
 */
class ZohoInventoryOrders
{
    protected static $_instance = null;
    public $organization_id, $client_id, $client_secret, $grant_token, $refresh_token, $ck_zoho_config;
    public $zoho_object, $salesperson_id, $salesperson_name, $zoho_field_id_for_bol, $zoho_field_id_for_shipping_method, $zoho_field_id_for_shipping_cost, $zoho_field_id_for_shipping_carrier_name, $inv_individual_shipping_charges_field_id, $so_individual_shipping_charges_field_id, $so_individual_modification_charges_field_id, $inv_individual_modification_charges_field_id, $inv_paid_date_field_id, $so_individual_customer_review_link, $so_delivery_date_and_shipping_id, $so_carrier_and_transit_days_field_id, $santiago_leon_owner_id_inventory,$inv_machine_info_field_id;
    public $is_create_zoho_shipment = 0;
    protected $base_url = 'https://www.zohoapis.com/inventory/v1';

    public static function get_instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct()
    {
        $this->ck_zoho_config = ck_zoho_api_integration()->ck_zoho_config;
        $this->client_id = $this->ck_zoho_config['client_id'];
        $this->client_secret = $this->ck_zoho_config['client_secret'];
        $this->grant_token = $this->ck_zoho_config['grant_token'];
        $this->organization_id = $this->ck_zoho_config['organization_id'];
        $this->zoho_object = ck_zoho_api_integration();
        $this->salesperson_id = '5113832000001434808';
        $this->salesperson_name = 'Eduardo Mora';
        $this->zoho_field_id_for_bol = 5113832000006452001;
        $this->zoho_field_id_for_shipping_method = 5113832000006456001;
        $this->zoho_field_id_for_shipping_cost = 5113832000006456074;
        $this->zoho_field_id_for_shipping_carrier_name = 5113832000006456078;

        $this->inv_individual_shipping_charges_field_id = 5113832000007113180; // Individual Shipping Charges for the Invoice module
        $this->inv_individual_modification_charges_field_id = 5113832000007303520; // Individual Modification Charges for the Invoice module
        $this->inv_paid_date_field_id = 5113832000008299242; // Invoice Paid Date
        $this->so_individual_shipping_charges_field_id = 5113832000007303512; // Individual Shipping Charges for the Sales Order module
        $this->so_delivery_date_and_shipping_id = 5113832000008756027; // Delivery date and shipping id of the item in sales order.
        $this->so_carrier_and_transit_days_field_id = 5113832000008756013; // Carrier Name and Transit days of the item in sales order.
        $this->so_individual_modification_charges_field_id = 5113832000007303516; // Individual Modification Charges for the Sales Order module
        $this->so_individual_customer_review_link = 5113832000008716001; // Individual Customer Review Links field.
        $this->santiago_leon_owner_id_inventory = 5113832000003891003; // Santiago Leon Zoho Inventory Owner ID
        $this->inv_machine_info_field_id = 5113832000009847029; // Machine Brand , Model Info and Coupler Type(captured from Checkout) Field ID for Invoice Module
        $this->hooks();
    }

    public function hooks()
    {

        add_action('woocommerce_order_status_changed', [$this, 'on_wc_order_status_changed'], 10, 3);

        add_action('woocommerce_payment_complete', [$this, 'jma_create_package_and_shipment'], 30, 1);
        add_action('woocommerce_thankyou', [$this, 'jma_create_package_and_shipment'], 10, 1);

        // Create package and shipment if the Invoice order is having sales order id and package id in the meta.
        add_action('order_created_from_invoice', [$this, 'jma_create_package_and_shipment'], 10, 1);

        add_action('woocommerce_order_fully_refunded', [$this, 'trigger_fn_on_refund'], 10, 1);
        add_action('woocommerce_order_partially_refunded', [$this, 'trigger_fn_on_refund'], 10, 1);

        add_action('add_meta_boxes', [$this, 'zoho_sync_tracker']);
        add_action('admin_footer', [$this, 'add_the_ajax_js']);
        add_action('wp_ajax_zoho_retry_step', [$this, 'handle_an_ajax_request_to_retry_sync_process']);

        // add_action('woocommerce_order_refunded', [$this, 'jma_order_refund'], 10, 2);
        add_action('woocommerce_refund_created', [$this, 'jma_order_refund'], 10, 2);
        add_action('jma_updated_bill_of_lading_number', [$this, 'ck_update_tracking_number_on_zoho_package'], 10, 3);

    }

    function ck_update_tracking_number_on_zoho_package($item_id, $bol_number, $order_id)
    {
        $customfield_id = $this->zoho_field_id_for_bol;
        $order = wc_get_order($order_id);
        $package_id = wc_get_order_item_meta($item_id, '_zoho_salesorder_package_id', true);
        if ($package_id) {
            $this->zoho_update_package_bol($package_id, $bol_number, $customfield_id, $item_id, $order);
        } else {
            error_log("Bol Number(Tracking) #{$bol_number} could not be updated in the Package for the item {$item_id}");
            $order->add_order_note("BOL number {$bol_number} was updated for item ID {$item_id} and synced to Zoho Inventory.");
        }
    }

    function zoho_update_package_bol($package_id, $bol_value, $customfield_id, $item_id, $order)
    {
        $org_id = $this->organization_id;
        $oauth_token = $this->zoho_object->get_access_token();
        $url = "{$this->base_url}/packages/{$package_id}?organization_id={$org_id}";
        $body = [
            'custom_fields' => [
                [
                    'customfield_id' => (string) $customfield_id,
                    'value' => (string) $bol_value,
                ],
            ],
        ];
        $args = [
            'headers' => [
                'Authorization' => "Zoho-oauthtoken {$oauth_token}",
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($body),
            'timeout' => 15,
        ];

        $response = wp_remote_request($url, array_merge(['method' => 'PUT'], $args));
        wc_update_order_item_meta($item_id, '_zoho_bol_update_package_response', $response);

        if (is_wp_error($response)) {
            $order->add_order_note("ZOHO Inventory Package Response for tracking number #{$bol_value} update : {$response->get_error_message()}");

            return ['success' => false, 'error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code == 200) {
            $order_note = $data['message'];
        } else {
            $error_message = $data['message'] ?? $response->get_error_message();
            $order_note = $error_message ?? 'Error while updating tracking number on zoho inventory package.';
        }

        $order->add_order_note("ZOHO Inventory Package Response for tracking number #{$bol_value} update : {$order_note}");
    }


    public function get_zoho_package_by_id($package_id)
    {
        if (empty($package_id)) {
            return false;
        }

        $url = "{$this->base_url}/packages/{$package_id}?organization_id={$this->organization_id}";

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ]
        ]);

        if (is_wp_error($response)) {
            error_log("Failed to fetch Zoho package {$package_id}: " . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!isset($body['code']) || $body['code'] != 0) {
            error_log("Error retrieving Zoho package {$package_id}: " . ($body['message'] ?? 'Unknown error'));
            return false;
        }

        // Return either single package or the full response
        return $body['package'] ?? $body;
    }

    public function jma_order_refund($refund_id, $args)
    {
        $order_id = $args['order_id'];
        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);
        $order = wc_get_order($order_id);
        $refund = wc_get_order($refund_id);

        $invoice_id = get_post_meta($order_id, '_zoho_invoice_id', true);
        $customer_id = get_post_meta($order_id, '_zoho_customer_id', true);

        if (!$invoice_id || !$customer_id)
            return;

        $line_items = [];
        $refunded_total = 0;
        $has_quantity_refund = false;

        foreach ($refund->get_items() as $item) {
            $item_id = $item->get_id();
            $product_id = $item->get_product_id();
            $quantity = abs($item->get_quantity());
            $total = abs($item->get_total());
            $refunded_total += $total;
            if ($quantity > 0) {
                $has_quantity_refund = true;
                $zoho_item_id = get_post_meta($product_id, '_zoho_item_id', true);
                $order_item_id = wc_get_order_item_meta($item_id, '_refunded_item_id', true);
                $zoho_salesorder_item_id = wc_get_order_item_meta($order_item_id, '_zoho_salesorder_item_id', true);

                if (!$zoho_salesorder_item_id)
                    continue;

                $rate = $quantity > 0 ? $total / $quantity : $total;

                $line_items[] = [
                    'item_id' => $zoho_item_id,
                    'salesorder_item_id' => $zoho_salesorder_item_id,
                    'quantity' => $quantity,
                    'rate' => $rate,
                ];
            }
        }

        // 🎯 If quantity-based: use sales return
        if ($has_quantity_refund && !empty($line_items)) {
            $result = $this->create_sales_return($invoice_id, $order_id, $line_items);

            if (!empty($line_items)) {
                unset($line_items['rate']);
                update_post_meta($order_id, '_zoho_partial_refund_amount', $refunded_total);
                $this->create_credit_notes($order_id, $line_items);
            }

            if ($result['success']) {
                update_post_meta($order_id, '_zoho_sales_return_id', $result['data']['salesreturn_id']);
            } else {
                error_log('Zoho Sales Return failed: ' . $result['message']);
            }
        }

        // 💰 If only monetary refund (no quantity): create credit note
        if (!$has_quantity_refund && $refunded_total > 0) {
            update_post_meta($order_id, '_zoho_partial_refund_amount', $refunded_total);
            // $result = $this->retry_partial_refund($order_id);

            if (!empty($line_items)) {
                $this->create_credit_notes($order_id, $line_items);
            }

            if ($result === true) {
                // success - ID stored in retry function
            } elseif (is_string($result)) {
                error_log('Zoho Credit Note failed: ' . $result);
            }
        }
    }

    public function create_credit_notes($order_id, $line_items)
    {
        $invoice_id = get_post_meta($order_id, '_zoho_invoice_id', true);
        $customer_id = get_post_meta($order_id, '_zoho_customer_id', true);
        $refund_amount = get_post_meta($order_id, '_zoho_partial_refund_amount', true);

        if (!$invoice_id || !$customer_id || !$refund_amount) {
            return 'Missing Zoho invoice, customer ID, or refund amount.';
        }

        $url = "{$this->base_url}/creditnotes?organization_id={$this->organization_id}";

        $data = [
            'customer_id' => $customer_id,
            'date' => date('Y-m-d'),
            'reason' => 'Partial refund from WooCommerce',
            'description' => 'Partial monetary refund issued via WooCommerce',
            'line_items' => $line_items,
            'invoices' => [
                [
                    'invoice_id' => $invoice_id,
                    'amount_applied' => (float) $refund_amount,
                ]
            ]
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($data),
        ]);

        if (is_wp_error($response)) {
            return $response->get_error_message();
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($body['code']) && $body['code'] !== 0) {
            return $body['message'] ?? 'Failed to create credit note.';
        }

        $credit_note_response = get_post_meta($order_id, '_zoho_creditnote_responses', true);

        if (is_array($credit_note_response)) {
            $credit_note_response[] = $body;
        } else {
            $credit_note_response = [];
            $credit_note_response[] = $body;
        }

        update_post_meta($order_id, '_zoho_creditnote_responses', $body);

        // Store the credit note ID for reference
        if (!empty($body['creditnote']['creditnote_id'])) {
            $credit_note_ids = get_post_meta($order_id, '_zoho_creditnote_ids', $body['creditnote']['creditnote_id']);
            if (is_array($credit_note_ids)) {
                $credit_note_ids[] = $body['creditnote']['creditnote_id'];
            } else {
                $credit_note_ids = [];
                $credit_note_ids[] = $body['creditnote']['creditnote_id'];
            }

            update_post_meta($order_id, '_zoho_creditnote_ids', $body['creditnote']['creditnote_id']);
        }

        return true;
    }

    // Create a Sales Return in Zoho Inventory
    public function create_sales_return($invoice_id, $order_id, $line_items = [], $date = null)
    {

        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);

        // if (empty($salesorder_id)) {
        //     return ['success' => false, 'message' => 'Missing or invalid Zoho Sales Order ID.'];
        // }

        $url = "{$this->base_url}/salesreturns?salesorder_id={$salesorder_id}&organization_id={$this->organization_id}";

        $data = [
            'invoice_id' => $invoice_id,
            // 'salesorder_id'  => $salesorder_id,
            'date' => $date ?: date('Y-m-d'),
            'line_items' => $line_items
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($data),
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'message' => $response->get_error_message()];
        }

        $salesreturn_responses = get_post_meta($order_id, '_zoho_sales_return_response', true);

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (is_array($salesreturn_responses)) {
            $salesreturn_responses[] = $body;
        } else {
            $salesreturn_responses = [];
            $salesreturn_responses[] = $body;
        }

        update_post_meta($order_id, '_zoho_sales_return_response', $salesreturn_responses);

        if (!empty($body['code']) && $body['code'] !== 0) {
            return ['success' => false, 'message' => $body['message']];
        }

        $salesreturn_ids = get_post_meta($order_id, '_zoho_sales_return_ids', true);

        if (is_array($salesreturn_ids)) {
            $salesreturn_ids[] = $body['salesreturn']['salesreturn_id'];
        } else {
            $salesreturn_ids = [];
            $salesreturn_ids[] = $body['salesreturn']['salesreturn_id'];
        }

        update_post_meta($order_id, '_zoho_sales_return_ids', $salesreturn_ids);

        return ['success' => true, 'data' => $body['salesreturn']];
    }

    public function zoho_sync_tracker()
    {
        $screen_id = wc_get_page_screen_id('shop-order');
        add_meta_box(
            'zoho_sync_tracker',
            'Zoho Sync Tracker',
            [$this, 'render_zoho_sync_tracker'],
            $screen_id,
            'side',
            'high'
        );
    }

    function render_zoho_sync_tracker($order)
    {
        $order_id = $order->get_id();
        $status = get_post_meta($order_id, '_zoho_sync_status', true);

        // Map: order item id -> SKU, and collect all item ids (expected items)
        $item_skus = [];
        $all_item_ids = [];
        foreach ($order->get_items() as $order_item_id => $order_item) {
            $all_item_ids[] = $order_item_id;
            $product = $order_item->get_product();
            if ($product) {
                $item_skus[$order_item_id] = $product->get_sku() ?: '(no SKU)';
            } else {
                $item_skus[$order_item_id] = '(unknown)';
            }
        }

        $steps = [
            'customer_created' => 'Customer Created',
            'sales_order_created' => 'Sales Order Created',
            'invoice_created' => 'Invoice Created',
            // 'sales_order_voided' => 'Sales Order Voided',
            'payment_recorded' => 'Customer Payment Recorded',
            'package_created_per_item' => 'Package Created (Per Item)',
            // keep legacy overall step if you still use it:
            'shipment_created_per_item' => 'Shipment Created (Per Item)',
            // 'shipment_created'          => 'Shipment Created',
        ];

        foreach ($steps as $key => $label) {
            $step_data = isset($status[$key]) ? $status[$key] : null;
            $is_per_item = is_array($step_data) && !isset($step_data['status']);

            // ---- Aggregate status (failed > pending > success) ----
            if ($is_per_item) {
                $has_failed = $has_pending = false;
                foreach ($all_item_ids as $iid) {
                    $s = strtolower($step_data[$iid]['status'] ?? 'pending'); // missing -> pending
                    if ($s === 'failed') {
                        $has_failed = true;
                    }
                    if ($s === 'pending') {
                        $has_pending = true;
                    }
                }
                $step_status = $has_failed ? 'failed' : ($has_pending ? 'pending' : 'success');
            } else {
                $step_status = strtolower($step_data['status'] ?? 'pending');
            }

            $color = $step_status === 'success' ? 'green' : ($step_status === 'failed' ? 'red' : 'gray');

            echo "<div style='border-left:4px solid {$color}; padding-left:10px; margin-bottom:12px;'>";
            echo "<strong>{$label}</strong><br>";
            echo ucfirst($step_status);

            if ($is_per_item) {
                echo "<div style='margin-top:6px;'>";
                foreach ($all_item_ids as $item_id) {
                    $sku = $item_skus[$item_id] ?? $item_id;
                    $item_row = $step_data[$item_id] ?? ['status' => 'pending', 'message' => ''];
                    $i_status = strtolower($item_row['status'] ?? 'pending');
                    $i_message = $item_row['message'] ?? '';

                    // Pretty up the message: replace "...for item 4013" -> "...for SKU ABC123"
                    // if ($i_message) {
                    //     $pattern = '/for\s+item\s+' . preg_quote((string) $item_id, '/') . '\b/i';
                    //     $i_message = preg_replace($pattern, 'for SKU ' . $sku, $i_message);
                    // }

                    $i_color = $i_status === 'success' ? 'green' : ($i_status === 'failed' ? 'red' : 'gray');

                    echo "<div style='display:flex; align-items:center; gap:8px; margin:3px 0;'>";
                    echo "<span style='width:8px; height:8px; background:{$i_color}; border-radius:50%; display:inline-block;'></span>";
                    echo "<span>SKU: <code>{$sku}</code> — " . ucfirst($i_status) . "</span>";

                    if ($i_message) {
                        $msg_color = $i_status === 'failed' ? 'red' : '#555';
                        echo "<div style='color:{$msg_color}; font-size:12px; margin-left:8px;'>{$i_message}</div>";
                    } elseif ($i_status === 'pending') {
                        echo "<div style='color:#555; font-size:12px; margin-left:8px;'>Not created yet</div>";
                    }

                    // Retry per item if not successful
                    if (in_array($i_status, ['failed', 'pending'], true) && !in_array($key, ['shipment_created_per_item', 'package_created_per_item'])) {
                        echo "<form method='post' style='margin-left:auto;'>";
                        echo "<input type='hidden' name='retry_zoho_step' value='{$key}'>";
                        echo "<input type='hidden' name='retry_item_id' value='{$item_id}'>";
                        echo "<input type='hidden' name='order_id' value='{$order_id}'>";
                        echo "<button type='button' class='button zoho-retry-btn' data-order-id='{$order_id}' data-step='{$key}' data-item-id='{$item_id}'>Retry</button>";
                        echo "<div class='zoho-retry-msg' style='margin-top:5px; font-size:12px;'></div>";
                        echo "</form>";
                    }

                    echo "</div>";
                }

                echo "</div>";
            } else {

                if ($step_status === 'failed' && !empty($step_data['message'])) {
                    echo "<br><span style='color:red; font-size:12px;'>{$step_data['message']}</span>";
                }

                if (in_array($step_status, ['failed', 'pending'], true) && $key != 'package_created_per_item') {
                    echo "<form method='post' style='margin-top:6px;'>";
                    echo "<input type='hidden' name='retry_zoho_step' value='{$key}'>";
                    echo "<input type='hidden' name='order_id' value='{$order_id}'>";
                    echo "<button type='button' class='button zoho-retry-btn' data-order-id='{$order_id}' data-step='{$key}'>Retry</button>";
                    echo "<div class='zoho-retry-msg' style='margin-top:5px; font-size:12px;'></div>";
                    echo "</form>";
                }
            }

            echo "</div>";

            // Stop at first incomplete step
            if (in_array($step_status, ['failed', 'pending'], true)) {
                break;
            }
        }
    }

    function add_the_ajax_js()
    {
?>
        <script>
            jQuery(document).ready(function($) {
                $('.zoho-retry-btn').on('click', function() {
                    const btn = $(this);
                    const orderId = btn.data('order-id');
                    const step = btn.data('step');
                    const msgBox = btn.next('.zoho-retry-msg');

                    btn.prop('disabled', true).text('Processing...');

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: {
                            action: 'zoho_retry_step',
                            order_id: orderId,
                            step: step,
                            _wpnonce: '<?php echo wp_create_nonce('zoho_retry_nonce'); ?>'
                        },
                        success: function(response) {
                            location.reload();
                            // if (response.success) {
                            //     msgBox.css('color', 'green').text('✅ ' + response.data.message);
                            //     btn.hide();
                            // } else {
                            //     msgBox.css('color', 'red').text('❌ ' + response.data.message);
                            //     btn.prop('disabled', false).text('Retry');
                            // }
                        },
                        error: function() {
                            msgBox.css('color', 'red').text('❌ AJAX failed');
                            btn.prop('disabled', false).text('Retry');
                        }
                    });
                });
            });
        </script>
<?php
    }

    // Retry the Sync Process
    function handle_an_ajax_request_to_retry_sync_process()
    {
        check_ajax_referer('zoho_retry_nonce');

        $order_id = absint($_POST['order_id']);
        $step = sanitize_text_field($_POST['step']);

        if (!$order_id || !$step) {
            wp_send_json_error(['message' => 'Invalid data']);
        }

        // Example: just simulate success for now
        // Replace this with your actual retry logic
        $method = 'retry_' . $step;
        // $method = 'retry_package_created';

        if (method_exists($this, $method)) {
            $result = call_user_func([$this, $method], $order_id);
            if ($result === true) {
                // update_zoho_sync_status($order_id, $step, 'success');
                wp_send_json_success(['message' => ucfirst(str_replace('_', ' ', $step)) . ' synced successfully.']);
            } elseif (is_string($result)) {
                // update_zoho_sync_status($order_id, $step, 'failed', $result);
                wp_send_json_error(['message' => $result]);
            } else {
                // update_zoho_sync_status($order_id, $step, 'failed', 'Unknown retry response.');
                wp_send_json_error(['message' => 'Unknown retry response.']);
            }
        } else {
            wp_send_json_error(['message' => "Retry function '{$method}' not implemented."]);
        }
    }


    /************************** Retry Functions for events (Start)***********************/

    function retry_customer_created($order_id)
    {
        $order = wc_get_order($order_id);
        $sales_order_id = $this->create_zoho_sales_order_from_wc($order);
        if ($sales_order_id) {
            update_post_meta($order_id, '_zoho_sales_order_id', $sales_order_id);
        }
        return $sales_order_id;
    }

    function retry_sales_order_created($order_id)
    {
        $order = wc_get_order($order_id);
        $sales_order_id = $this->create_zoho_sales_order_from_wc($order);
        if ($sales_order_id) {
            update_post_meta($order_id, '_zoho_sales_order_id', $sales_order_id);
        }
    }

    function retry_invoice_created($order_id)
    {
        $this->jma_create_package_and_shipment($order_id);
    }

    function retry_payment_recorded($wc_order_id)
    {
        $salesorder_id = get_post_meta($wc_order_id, '_zoho_sales_order_id', true);
        $invoice_id = get_post_meta($wc_order_id, '_zoho_invoice_id', true);
        $invoice_body = get_post_meta($wc_order_id, '_zoho_invoices_response', true);

        if (!$invoice_body) {
            $invoice_body = $this->get_invoice_by_salesorder_id($invoice_id, $wc_order_id);
        }

        $wc_order = wc_get_order($wc_order_id);
        $sales_order = $this->get_sales_order_detail($salesorder_id);
        $sales_order_data = $sales_order['salesorder'];
        if ($salesorder_id && $invoice_body) {
            // Get customer ID and total from WooCommerce order
            $customer_id = $sales_order_data['customer_id'];
            $payment_method = $wc_order->get_payment_method_title();

            $invoice_id = $invoice_body['invoice']['invoice_id'] ?? false;
            if ($invoice_id) {
                // Get customer ID and total from WooCommerce order
                $customer_id = $sales_order_data['customer_id'];
                $payment_method = $wc_order->get_payment_method_title();
                $amount_paid = $invoice_body['invoice']['balance'];

                $inv_crm_status = $wc_order->get_meta('_zoho_crm_invoice_status', true);  // CRM Invoice Status set in the WooCommerce Order
                $inv_payment_method = $wc_order->get_meta('_zoho_invoice_payment_method', true); // Payment Method set in the CRM Invoice
                $inv_payment_terms = $wc_order->get_meta('_zoho_invoice_payment_terms', true); // Payment Terms set in the CRM Invoice

                // Record payment
                $payment_id = $this->record_payment_for_invoice($invoice_id, $customer_id, $amount_paid, $payment_method, $wc_order_id);
                if ($payment_id) {
                    update_post_meta($wc_order_id, '_zoho_payment_id', $payment_id);
                }
            }
        }
    }

    function retry_package_created($order_id)
    {
        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);
        if ($salesorder_id) {
            // $package_id = $this->create_package_from_salesorder($salesorder_id, $order_id);
            // return $package_id;
            // $this->create_package_and_ship($salesorder_id, $order_id);
        }
    }

    function retry_shipment_created($order_id)
    {
        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);
        $package_id = get_post_meta($order_id, '_zoho_package_id', true);
        if ($salesorder_id && $package_id) {
            $shipment_order_id = $this->create_shipment_from_package($salesorder_id, $order_id, $package_id);
            return $shipment_order_id;
        }
    }

    public function get_invoice_by_salesorder_id($invoice_id, $order_id)
    {
        $url = "{$this->base_url}/invoices/{$invoice_id}?organization_id={$this->organization_id}";

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ]
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => $response->get_error_message()
            ];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        update_post_meta($order_id, '_zoho_invoices_response', $body);

        if (!empty($body['code']) && $body['code'] != 0) {
            return [
                'success' => false,
                'message' => $body['message'] ?? 'Failed to fetch invoice.'
            ];
        }

        if (!empty($body['invoice'])) {
            return [
                'success' => true,
                'invoice' => $body['invoice'], // Return the first (or all if needed)
            ];
        }

        return [
            'success' => false,
            'message' => 'No invoice found for this sales order.'
        ];
    }


    /************************** Retry Functions for events (End) ************************/


    // Keep track the log for the ZOHO Syncing.
    function update_zoho_sync_status($order_id, $step_key, $status = 'success', $message = '', $wc_item_id = null)
    {
        $log = get_post_meta($order_id, '_zoho_sync_status', true);
        if (!is_array($log)) {
            $log = [];
        }

        if ($wc_item_id) {
            $log[$step_key][$wc_item_id] = ['message' => $message, 'status' => $status];
            // $log[$step_key][] = [$wc_item_id => ['status' => $status]];
        } else {
            // If no wc_item_id, just update the step key
            $log[$step_key] = [
                'status' => $status
            ];

            if (!empty($message)) {
                $log[$step_key]['message'] = $message;
            }
        }


        update_post_meta($order_id, '_zoho_sync_status', $log);
    }


    public function on_wc_order_status_changed($order_id, $old_status, $new_status)
    {
        $order = wc_get_order($order_id);
        if (!$order)
            return;

        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);

        // Create sales order if not already done
        if (in_array($new_status, ['processing', 'completed','on-hold'])) {
            if (!$salesorder_id) {
                // Convert the lead to contact on ZOHO CRM..
                ck_zoho_crm_object()->jma_convert_the_lead_to_contact_on_zoho_crm($order_id);

                $sales_order_id = $this->create_zoho_sales_order_from_wc($order);

                if ($sales_order_id) {
                    update_post_meta($order_id, '_zoho_sales_order_id', $sales_order_id);

                    // Marke the sales order as confirmed when it is on-hold (& Awaiting Clearance on CRM Invoice)
                    if($new_status === 'on-hold'){
                        $this->update_sales_order_status($sales_order_id, $order_id);
                    }
                }
            }else{
                // $invoice_id = get_post_meta($order_id, '_zoho_invoice_id', $invoice_id);
                $payment_id = get_post_meta($order_id, '_zoho_payment_id', $payment_id);
                if(!$payment_id){
                    $this->retry_payment_recorded($order_id);
                }
            }

        }



        //    $crm_status = $wc_order->get_meta('_zoho_crm_invoice_status', true);
        //    $payment_method = $wc_order->get_meta('_zoho_invoice_payment_method', true);
        //    $crm_status = $wc_order->get_meta('_zoho_crm_invoice_status', true);

        // // Marke the sales order as confirmed when it is on-hold (& Awaiting Payment on CRM Invoice)
        // if($new_status === 'on-hold' && $crm_status === 'Awaiting Payment'){
        //     $this->update_sales_order_status($sales_order_id, $order_id);
        // }

        if ($new_status === 'cancelled') {
            $this->void_sales_order($order_id);
        }

        // On completed, create invoice, package & mark as shipped
        // if ($old_status === 'processing' && $new_status === 'completed') {
        // $this->create_package_and_ship($salesorder_id, $order_id);
        // }

        /* if ($new_status === 'completed') {
            $this->on_wc_order_completed($order_id);
        } */
    }

    function trigger_fn_on_refund($order_id)
    {
        $invoice_id = get_post_meta($order_id, '_zoho_invoice_id', true);
        if ($invoice_id) {
            $this->create_credit_note_for_refund($order_id, $invoice_id);
        }
    }

    function jma_create_package_and_shipment($order_id)
    {
        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);
        $invoice_id = get_post_meta($order_id, '_zoho_invoice_id', true);

        if ($salesorder_id && !$invoice_id) {
            $invoice_id = $this->create_invoice_from_salesorder($salesorder_id, $order_id);
            update_post_meta($order_id, '_zoho_invoice_id', $invoice_id);
            // $this->create_package_and_ship($salesorder_id, $order_id);
        }
    }

    public function create_package_and_ship($salesorder_id, $order_id)
    {
        // Create package
        $package_id = $this->create_package_from_salesorder($salesorder_id, $order_id);
        if ($package_id) {
            update_post_meta($order_id, '_zoho_package_id', $package_id);
            // Mark as shipped
            if ($this->is_create_zoho_shipment) {
                $shipment_order_id = $this->create_shipment_from_package($salesorder_id, $order_id, $package_id);
                update_post_meta($order_id, '_zoho_shipmentorder_id', $shipment_order_id);
            }
        }
    }


    public function get_or_create_zoho_customer_from_order($order)
    {
        $order_meta_log_key = 'customer_created';
        $order_id = $order->get_id();
        $email = $order->get_billing_email();
        $fname = $order->get_billing_first_name();
        $lname = $order->get_billing_last_name();
        $name = $fname . ' ' . $lname;
        $phone = $order->get_billing_phone();
        $user_id = $order->get_customer_id();

        if ($user_id) {
            $stored = get_user_meta($user_id, '_zoho_customer_id', true);
            $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'success'); // Keep track of Zoho sync
            if ($stored)
                return $stored;
        }

        // Try to find existing contact by email
        $url = "{$this->base_url}/contacts?organization_id={$this->organization_id}&email_contains=" . urlencode($email);
        $res = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token()
            ]
        ]);
        
        $body = json_decode(wp_remote_retrieve_body($res), true);

        if (!empty($body['contacts'][0]['contact_id'])) {
            $existing_id = $body['contacts'][0]['contact_id'];
            if ($user_id)
                update_user_meta($user_id, '_zoho_customer_id', $existing_id);
            $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'success'); // Keep track of Zoho sync
            return $existing_id;
        }

        // Prepare billing address
        $billing_address = [
            'address' => $order->get_billing_address_1() . ' ' . $order->get_billing_address_2(),
            'city' => $order->get_billing_city(),
            'state' => $order->get_billing_state(),
            'zip' => $order->get_billing_postcode(),
            'country' => $order->get_billing_country(),
            'phone' => $order->get_billing_phone(),
        ];

        // Prepare shipping address
        $shipping_address = [
            'address' => $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2(),
            'city' => $order->get_shipping_city(),
            'state' => $order->get_shipping_state(),
            'zip' => $order->get_shipping_postcode(),
            'country' => $order->get_shipping_country(),
            'phone' => $order->get_shipping_phone(), // Might not be available
        ];

        // If shipping address is empty, use billing address
        if (empty(trim($shipping_address['address']))) {
            $shipping_address = $billing_address;
        }

        // Retry logic if needed
        $base_contact_name = $name;
        $max_attempts = 5;
        $attempt = 0;
        $contact_person_detail = [
            [
                'salutation' => '',
                'first_name' => $fname,
                'last_name' => $lname,
                'email' => $email,
                'phone' => $phone,
                'mobile' => '',
            ]
        ];

        do {
            $contact_name = $base_contact_name . ($attempt > 0 ? '_' . rand(100, 999) : '');
            $contact_data = [
                'contact_name' => $contact_name,
                'company_name' => $base_contact_name,
                'email' => $email,
                'phone' => $phone,
                'contact_type' => 'customer',
                'billing_address' => $billing_address,
                'shipping_address' => $shipping_address,
                'contact_persons' => $contact_person_detail,
            ];

            $res = wp_remote_post("{$this->base_url}/contacts?organization_id={$this->organization_id}", [
                'headers' => [
                    'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                    'Content-Type' => 'application/json'
                ],
                'body' => json_encode($contact_data)
            ]);

            $body = json_decode(wp_remote_retrieve_body($res), true);

            if (!empty($body['contact']['contact_id'])) {
                $new_id = $body['contact']['contact_id'];
                $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'success'); // Keep track of Zoho sync

                if ($user_id)
                    update_user_meta($user_id, '_zoho_customer_id', $new_id);
                return $new_id;
            }

            if (!empty($body['code']) && $body['code'] == 45) { // API Rate Limit expired.
                $message = $body['message'];
                $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
                return false;
            }

            if (!empty($body['code']) && $body['code'] == 3062) { // Name conflict
                $attempt++;
            } else {
                break;
            }
        } while ($attempt < $max_attempts);

        $message = "Zoho contact creation failed or exceeded max retries for order {$order->get_id()}.";
        $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync

        error_log("Zoho contact creation failed or exceeded max retries for order {$order->get_id()}.");
        return false;
    }

    function jma_get_salesorder_prefix()
    {
        $host = parse_url(home_url(), PHP_URL_HOST);

        // Check for stagingXX.jmattachments.com
        if (preg_match('/^staging(\d+)\.jmattachments\.com$/', $host, $matches)) {
            $stagingNumber = strtoupper($matches[1]);
            return 'WC-STG' . $stagingNumber . '-SO-';
        }

        // Check for live site
        if ($host === 'jmattachments.com') {
            return 'WC-JMA-SO-';
        }

        // Fallback
        return 'WC-UNKNOWN-SO-';
    }

    public function create_zoho_sales_order_from_wc($order)
    {
        $order_meta_log_key = 'sales_order_created';
        $order_id = $order->get_id();
        $customer_id = $this->get_or_create_zoho_customer_from_order($order);

        if (!$customer_id)
            return false;
        update_post_meta($order_id, '_zoho_customer_id', $customer_id);

        $line_items = [];
        $formatted_modification_charges = [];
        $formatted_shipping_charges = [];
        $products_write_a_review_link = [];
        $delivery_dates_shipping_ids = [];

        // Group items by SKU to track total quantity needed per product
        $items_by_sku = [];

        foreach ($order->get_items() as $wc_item_id => $item) {
            $product = $item->get_product();
            $zoho_item_id = get_post_meta($product->get_id(), '_zoho_item_id', true);

            if (!$zoho_item_id) {
                error_log("Missing Zoho Item ID for product {$product->get_id()}");
                continue;
            }

            $sku = $product->get_sku();

            // Initialize SKU group if not exists
            if (!isset($items_by_sku[$sku])) {
                $items_by_sku[$sku] = [
                    'zoho_item_id' => $zoho_item_id,
                    'product_name' => $product->get_name(),
                    'items' => [],
                    'warehouses' => null
                ];
            }

            // Store each line item
            $items_by_sku[$sku]['items'][] = [
                'wc_item_id' => $wc_item_id,
                'item' => $item,
                'rate' => $item->get_subtotal() / $item->get_quantity(),
                'quantity' => $item->get_quantity(),
                'discount' => $item->get_meta('_discount') ?? '',
                'shipping_method' => $item->get_meta('_jma_shipping_method') ?? '',
                'shipping_quote_id' => $item->get_meta('_item_shipping_quote_id') ?? '',
                'transit_days' => $item->get_meta('_transit_days') ?? '',
                'delivery_date' => $item->get_meta('_estimated_delivery_by') ?? '',
                'carrier_name' => $item->get_meta('_carrier_name') ?? '',
                'shipping_cost' => $item->get_meta('_carrier_cost') ?: ($item->get_meta('_ground_carrier_cost') ?? ''),
                'is_free_shipping' => $item->get_meta('_is_free_shipping') ?? '',
                'modification_amt' => $item->get_meta('_modification_amount') ?? '',
                'is_free_modification' => $item->get_meta('_is_free_modification') ?? '',
            ];
        }

        $i = 0;
        // Now process each SKU group and assign warehouses
        foreach ($items_by_sku as $sku => $sku_data) {

            // Get item details with warehouse information
            $item_full_detail = ck_zoho_api_integration()->ck_get_the_item_detail($sku_data['zoho_item_id']);

            if (!isset($item_full_detail['detail']['warehouses'])) {
                error_log("No warehouse data found for item {$sku_data['zoho_item_id']}");
                continue;
            }

            $warehouses = $item_full_detail['detail']['warehouses'];

            // Sort warehouses: primary first, then by available stock descending
            usort($warehouses, function ($a, $b) {
                if ($a['is_primary'] != $b['is_primary']) {
                    return $b['is_primary'] - $a['is_primary']; // Primary first
                }
                return $b['warehouse_available_for_sale_stock'] - $a['warehouse_available_for_sale_stock']; // Then by stock
            });

            $i = 0;
            // Process each line item for this SKU
            foreach ($sku_data['items'] as $item_data) {
                $i++;
                $remaining_qty = $item_data['quantity'];
                $assigned_warehouse = null;
                $final_stock_level = null;

                // Find warehouse with sufficient stock
                foreach ($warehouses as &$warehouse) {
                    if ($warehouse['warehouse_available_for_sale_stock'] >= $remaining_qty) {
                        $assigned_warehouse = $warehouse['warehouse_id'];
                        $warehouse['warehouse_available_for_sale_stock'] -= $remaining_qty; // Reduce for next iteration
                        $final_stock_level = $warehouse['warehouse_available_for_sale_stock'];
                        break;
                    }
                }
                unset($warehouse); // Break reference

                // If no single warehouse has enough, take from the one with highest available stock
                if (!$assigned_warehouse) {
                    foreach ($warehouses as &$warehouse) {
                        if ($warehouse['warehouse_available_for_sale_stock'] > 0) {
                            $assigned_warehouse = $warehouse['warehouse_id'];
                            $warehouse['warehouse_available_for_sale_stock'] -= $remaining_qty; // This might go negative, but we still assign
                            $final_stock_level = $warehouse['warehouse_available_for_sale_stock'];
                            break;
                        }
                    }
                    unset($warehouse);
                }

                // Check for low/negative stock and send alert
                if ($assigned_warehouse && $final_stock_level !== null && $final_stock_level <= 0) {
                    $this->send_stock_alert_email(
                        $sku_data['product_name'],
                        $sku,
                        $assigned_warehouse,
                        $final_stock_level,
                        $order_id
                    );
                }

                // Build line item with warehouse
                $line_item = [
                    'item_id' => (int) $sku_data['zoho_item_id'],
                    'name' => $sku_data['product_name'],
                    'description' => 'Order Item',
                    'rate' => $item_data['rate'],
                    'quantity' => $item_data['quantity'],
                    'unit' => 'qty',
                    'item_total' => $item_data['item']->get_total(),
                    'discount' => $item_data['discount'],
                ];

                // Add warehouse if assigned
                if ($assigned_warehouse) {
                    $line_item['warehouse_id'] = $assigned_warehouse;
                }

                $line_items[] = $line_item;

                // Handle modification charges
                if ($item_data['modification_amt']) {
                    $formatted_modification_charges[] = [
                        "sku" => $sku,
                        "amt" => $item_data['modification_amt'],
                        "is_free_modification" => $item_data['is_free_modification'],
                    ];
                }

                $products_write_a_review_link[] = [
                    "sku" => $sku,
                    "link" => $product->get_permalink() . '#productReviews',
                ];

                // Handle shipping charges
                if ($item_data['shipping_method'] == 'delivery') { 

                // --- START DATE NORMALIZATION ---
                $raw_date = $item_data['delivery_date'];
                $formatted_delivery_date = '';

                if (!empty($raw_date)) {
                    // 1. Check if the date is already in YYYY-MM-DD format
                    // This regex looks for 4 digits, a dash, 2 digits, a dash, and 2 digits
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_date)) {
                        $formatted_delivery_date = $raw_date;
                    } else {
                        try {
                            // 1. Get the year and month from the WooCommerce Order
                            $order_date_obj = $order->get_date_created(); // Returns WC_DateTime
                            $order_year     = (int)$order_date_obj->format('Y');
                            $order_month    = (int)$order_date_obj->format('n'); // 1 through 12

                            // 2. Parse the delivery string (e.g., "Wednesday, February 18")
                            $delivery_obj = new DateTime($raw_date);
                            $delivery_month = (int)$delivery_obj->format('n');

                            /**
                             * YEAR-FLIP LOGIC:
                             * If the order was placed in December (12) and the delivery month is January (1),
                             * we increment the order year by 1.
                             */
                            $final_year = $order_year;
                            if ($order_month === 12 && $delivery_month === 1) {
                                $final_year++;
                            }

                            // 3. Reconstruct the date using the correct Year, Month, and Day
                            $delivery_obj->setDate($final_year, $delivery_month, (int)$delivery_obj->format('j'));
                            $formatted_delivery_date = $delivery_obj->format('Y-m-d');

                        } catch (Exception $e) {
                            error_log("Zoho Integration Date Error: " . $e->getMessage() . " for input: " . $raw_date);
                            // Fallback to raw if parsing fails to avoid losing data entirely
                            $formatted_delivery_date = $raw_date; 
                        }
                    }
                }

                // --- END DATE NORMALIZATION ---

                    $formatted_shipping_charges[] = [
                        "sku" => $sku,
                        "amt" => $item_data['shipping_cost'],
                        "is_free_shipping" => $item_data['is_free_shipping'],
                    ];

                    $delivery_dates_shipping_ids[] = [
                        "sku" => $sku,
                        "Delivery" => $formatted_delivery_date,
                        "Shipping_Id" => $item_data['shipping_quote_id'],
                    ];

                    $carrier_and_transit_days[] = [
                        "sku" => $sku,
                        "Carrier" => $item_data['carrier_name'],
                        "Transit" => $item_data['transit_days'],
                    ];
                } elseif ($item_data['shipping_method'] == 'pickup') {
                    $formatted_shipping_charges[] = [
                        "sku" => $sku,
                        "amt" => 0,
                        "is_free_shipping" => 0,
                    ];
                }
            }
        }

        // Calculate total tax
        $tax_total = (float) $order->get_total_tax();
        $tax_id = $tax_total > 0 ? 5113832000005261001 : 5113832000000291039;
        $so_prefix = $this->jma_get_salesorder_prefix();

        // --- START ADJUSTMENT HANDLING (FOR FREE SHIPPING) ---
        $total_adjustment = 0;
        $total_modification = 0;
        $total_free_modification = 0;
        $discounted_shipping = 0;
        $adjustment_labels = [];
        if($order->get_fees()){
            foreach ($order->get_fees() as $fee) {
                $fee_amount = (float)$fee->get_total();
                if ($fee_amount != 0 && strtolower($fee->get_name()) == 'free shipping') {
                    // $discounted_shipping += $fee_amount;
                    $discounted_shipping += $fee_amount; // Already Negative value 
                }

                if ($fee_amount != 0 && strtolower($fee->get_name()) == 'modification charges') {
                    $total_modification += $fee_amount;
                }

                if ($fee_amount != 0 && strtolower($fee->get_name()) == 'free modification') {
                    $total_free_modification += $fee_amount; // Already Negative value
                }
            }
        }

        $total_shipping = (float) $order->get_shipping_total() + $discounted_shipping;

        $data = [
            'customer_id' => $customer_id,
            'salesorder_number' => $so_prefix . $order_id,
            'reference_number' => 'WC-' . $order_id,
            'date' => date('Y-m-d'),
            'shipping_charge' => (float) $total_shipping,
            'line_items' => $line_items,
            'tax_id' => $tax_id,
        ];

        $total_adjustment = $total_modification + $total_free_modification;
        if ($total_adjustment != 0) {
            $data['adjustment'] = $total_adjustment;
            $adjustment_labels[] = 'Total Modification';
            $data['adjustment_description'] = implode(', ', $adjustment_labels);
        }
        // --- END ADJUSTMENT HANDLING ---

        $shipping_address_id = $this->get_or_create_zoho_shipping_address_id($customer_id, [
            'address' => $order->get_shipping_address_1(),
            'city' => $order->get_shipping_city(),
            'state' => $order->get_shipping_state(),
            'zip' => $order->get_shipping_postcode(),
            'country' => $order->get_shipping_country(),
            'phone' => $order->get_billing_phone(),
        ]);

        if ($shipping_address_id) {
            $data['shipping_address_id'] = $shipping_address_id;
        }

        $billing_address_id = $this->get_or_create_zoho_shipping_address_id($customer_id, [
            'address' => $order->get_billing_address_1(),
            'city' => $order->get_billing_city(),
            'state' => $order->get_billing_state(),
            'zip' => $order->get_billing_postcode(),
            'country' => $order->get_billing_country(),
            'phone' => $order->get_billing_phone(),
        ]);

        if ($billing_address_id) {
            $data['billing_address_id'] = $billing_address_id;
        }

        // Optional entity-level discount
        $discount_total = (float) $order->get_discount_total();
        $subtotal = (float) $order->get_subtotal();
        if ($subtotal > 0 && $discount_total > 0) {
            $data['discount'] = round(($discount_total / $subtotal) * 100, 2);
            $data['discount_type'] = 'entity_level';
        }

        $data['custom_fields'] = apply_filters('jma_zoho_inventory_sales_order_custom_fields', [
            [
                'customfield_id' => '5113832000006374163',
                'value' => (int) $order_id,
            ],
        ], $order);

        if ($formatted_modification_charges) {
            $result = json_encode($formatted_modification_charges);
            $data['custom_fields'][] = [
                'customfield_id' => $this->so_individual_modification_charges_field_id,
                'value' => $result,
            ];
        }

        if ($products_write_a_review_link) {
            $result = json_encode($products_write_a_review_link, JSON_UNESCAPED_SLASHES);
            $data['custom_fields'][] = [
                'customfield_id' => $this->so_individual_customer_review_link,
                'value' => $result,
            ];
        }

        if ($formatted_shipping_charges) {
            $result = json_encode($formatted_shipping_charges);
            $data['custom_fields'][] = [
                'customfield_id' => $this->so_individual_shipping_charges_field_id,
                'value' => $result,
            ];
        }

        if ($delivery_dates_shipping_ids) {
            $result = json_encode($delivery_dates_shipping_ids);
            $data['custom_fields'][] = [
                'customfield_id' => $this->so_delivery_date_and_shipping_id,
                'value' => $result,
            ];
        }

        if ($carrier_and_transit_days) {
            $result = json_encode($carrier_and_transit_days);
            $data['custom_fields'][] = [
                'customfield_id' => $this->so_carrier_and_transit_days_field_id,
                'value' => $result,
            ];
        }

        $sales_person_name = $order->get_meta('_zoho_crm_invoice_owner_name');
        $data['salesperson_name'] = !empty($sales_person_name) ? $sales_person_name :'Santiago Leon';
        // $data['salesperson_id'] = $this->santiago_leon_owner_id_inventory;

        $res = wp_remote_post("{$this->base_url}/salesorders?organization_id={$this->organization_id}&ignore_auto_number_generation=true", [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data)
        ]);

        $body = json_decode(wp_remote_retrieve_body($res), true);
        update_post_meta($order_id, '_zoho_sales_order_response', $res);

        // Update sales order item ids to the order item meta
        $this->update_salesorder_item_ids_to_order_meta($order_id, $body);

        $sales_order_id = $body['salesorder']['salesorder_id'] ?? false;
        if (!$sales_order_id) {
            $message = $body['message'] ?? 'Error Occured while creating sales order. See the API Response on the order meta key _zoho_sales_order_response';
            $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'failed', $message);
        } else {
            $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'success');
        }

        return $sales_order_id;
    }

    /**
     * Send email alert when stock is low or negative
     */
    private function send_stock_alert_email($product_name, $sku, $warehouse_id, $current_stock, $order_id)
    {
        $admin_email = 'shoaib.codingkart@gmail.com';
        $subject = 'Stock Alert: Low/Negative Inventory - ' . $sku;
        $email = get_option('admin_email');

        $stock_status = $current_stock <= 0 ? 'OUT OF STOCK' : 'LOW STOCK';
        $status_color = $current_stock < 0 ? '#dc3545' : '#ffc107';

        $message = sprintf(
            '<html><body style="font-family: Arial, sans-serif;">
        <div style="max-width: 600px; margin: 0 auto; padding: 20px; border: 2px solid %s; border-radius: 8px;">
            <h2 style="color: %s; margin-top: 0;">⚠️ %s</h2>
            <p><strong>Product:</strong> %s</p>
            <p><strong>SKU:</strong> %s</p>
            <p><strong>Warehouse ID:</strong> %s</p>
            <p><strong>Current Stock:</strong> <span style="color: %s; font-weight: bold; font-size: 18px;">%s units</span></p>
            <p><strong>Triggered by Order:</strong> #%s</p>
            <hr style="border: none; border-top: 1px solid #ddd; margin: 20px 0;">
            <p style="color: #666; font-size: 14px;">
                <strong>Action Required:</strong><br>
                %s
            </p>
            <p style="color: #999; font-size: 12px; margin-top: 30px;">
                This is an automated alert from your WooCommerce-Zoho integration plugin. ' . $email . '
            </p>
        </div>
        </body></html>',
            $status_color,
            $status_color,
            $stock_status,
            esc_html($product_name),
            esc_html($sku),
            esc_html($warehouse_id),
            $status_color,
            $current_stock,
            $order_id,
            $current_stock < 0
                ? 'Stock has gone negative. Please replenish inventory immediately and review order fulfillment.'
                : 'Stock level is at zero. Please replenish inventory to avoid order fulfillment issues.'
        );

        $headers = ['Content-Type: text/html; charset=UTF-8'];

        // Allow filtering of recipient email
        $recipient = apply_filters('jma_stock_alert_email_recipient', $admin_email, $sku, $warehouse_id);

        wp_mail($recipient, $subject, $message, $headers);

        // Log the alert
        error_log(sprintf(
            'Stock Alert: %s (SKU: %s) in warehouse %s has %d units. Order #%s',
            $product_name,
            $sku,
            $warehouse_id,
            $current_stock,
            $order_id
        ));
    }


    function get_order_item_id_by_meta($order_id, $meta_key, $meta_value)
    {
        $order = wc_get_order($order_id);

        if (!$order)
            return false;

        foreach ($order->get_items() as $item_id => $item) {
            $value = wc_get_order_item_meta($item_id, $meta_key, true);
            if ($value == $meta_value) {
                return $item_id;
            }
        }

        return false; // Not found
    }


    public function update_salesorder_item_ids_to_order_meta($order_id, $zoho_salesorder_data)
    {
        if (empty($zoho_salesorder_data['salesorder']['line_items']))
            return;

        $order = wc_get_order($order_id);
        if (!$order)
            return;

        // Step 1: Build array of WooCommerce items grouped by Zoho item ID
        $item_map = []; // zoho_item_id => array of wc_item_ids
        foreach ($order->get_items() as $item_id => $item) {
            $product_id = $item->get_product_id();
            $zoho_item_id = get_post_meta($product_id, '_zoho_item_id', true);
            if ($zoho_item_id) {
                $item_map[$zoho_item_id][] = $item_id;
            }
        }

        // Step 2: Loop through Zoho line items and match with WC items
        foreach ($zoho_salesorder_data['salesorder']['line_items'] as $zoho_item) {
            $zoho_item_id = $zoho_item['item_id'] ?? null;
            $zoho_line_id = $zoho_item['line_item_id'] ?? null;

            if ($zoho_item_id && $zoho_line_id && !empty($item_map[$zoho_item_id])) {
                // Pop one Woo item ID for this Zoho item ID
                $wc_item_id = array_shift($item_map[$zoho_item_id]);
                wc_update_order_item_meta($wc_item_id, '_zoho_salesorder_item_id', $zoho_line_id);
            }
        }
    }

    public function get_or_create_zoho_shipping_address_id($contact_id, $shipping_address)
    {
        $url = "{$this->base_url}/contacts/{$contact_id}/address?organization_id={$this->organization_id}";

        // Fetch all addresses of the contact
        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token()
            ]
        ]);

        if (is_wp_error($response)) {
            error_log('Error fetching contact addresses: ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $existing_addresses = $body['addresses'] ?? [];

        // Normalize input address for comparison
        $input_address = strtolower($shipping_address['address'] . $shipping_address['city'] . $shipping_address['state'] . $shipping_address['zip']);

        foreach ($existing_addresses as $address) {
            $existing = strtolower($address['address'] . $address['city'] . $address['state'] . $address['zip']);
            if ($existing === $input_address) {
                return $address['address_id']; // Address already exists
            }
        }

        // Address not found, so create new
        $create_url = "{$this->base_url}/contacts/{$contact_id}/address?organization_id={$this->organization_id}";
        $payload = [
            'address' => substr($shipping_address['address'], 0, 99),
            'city' => $shipping_address['city'],
            'state' => $shipping_address['state'],
            'zip' => $shipping_address['zip'],
            'country' => $shipping_address['country'],
            'phone' => $shipping_address['phone'] ?? '',
        ];

        $create_response = wp_remote_post($create_url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($payload)
        ]);

        if (is_wp_error($create_response)) {
            error_log('Error creating new shipping address: ' . $create_response->get_error_message());
            return false;
        }

        $create_body = json_decode(wp_remote_retrieve_body($create_response), true);
        return $create_body['address_info']['address_id'] ?? false;
    }

    public function update_sales_order_status($salesorder_id, $wc_order_id)
    {
        $order = wc_get_order($wc_order_id);
        $status = $order->get_status();

        $map = [
            'processing' => 'confirmed',
            'on-hold' => 'confirmed',
            'cancelled' => 'void',
            'failed' => 'void',
        ];

        if (!isset($map[$status]))
            return false;

        $endpoint = "/salesorders/{$salesorder_id}/status/{$map[$status]}";
        $url = "{$this->base_url}{$endpoint}?organization_id={$this->organization_id}";

        $res = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ]
        ]);

        return !is_wp_error($res) && json_decode(wp_remote_retrieve_body($res), true)['code'] === 0;
    }


    function get_sales_order_detail($salesorder_id)
    {
        // Retrieve sales order details
        $sales_order_response = wp_remote_get("{$this->base_url}/salesorders/{$salesorder_id}?organization_id={$this->organization_id}", [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ]
        ]);

        if (is_wp_error($sales_order_response)) {
            error_log('Failed to retrieve sales order: ' . $sales_order_response->get_error_message());
            return false;
        }

        $sales_order = json_decode(wp_remote_retrieve_body($sales_order_response), true);
        return $sales_order;
    }

    public function create_invoice_from_salesorder($salesorder_id, $wc_order_id)
    {
        $order_meta_log_key = 'invoice_created';
        $order = wc_get_order($wc_order_id);
        $wc_order = $order;
        $status = $order->get_status();
        if(!in_array($status, ['processing', 'completed'])){
            $message = 'Order status is not processing or completed. It is '.$status.', So Invoice creation skipped.';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
            return false;
        }

        $sales_order = $this->get_sales_order_detail($salesorder_id);

        if (empty($sales_order['salesorder'])) {
            error_log('Sales order not found.');
            return false;
        }

        $url = "{$this->base_url}/invoices?organization_id={$this->organization_id}";
        $sales_order_data = $sales_order['salesorder'];
        $shipping_charge = $sales_order['salesorder']['shipping_charge'] ?? '';
        $adjustment = $sales_order['salesorder']['adjustment'] ?? '';
        $adjustment_description = $sales_order['salesorder']['adjustment_description'] ?? '';

        // Calculate total tax
        $tax_total = (float) $order->get_total_tax();

        // Now conditionally set is_inclusive_tax
        $tax_id = $tax_total > 0 ? 5113832000005261001 : 5113832000000291039;

        $invoice = $order->get_meta('_zoho_invoice_response', true);

        $sales_person_name = $order->get_meta('_zoho_crm_invoice_owner_name');
        $invoice_salesperson_name = !empty($sales_person_name) ? $sales_person_name : 'Santiago Leon';

        // Prepare invoice data
        $invoice_data = [
            'customer_id' => $sales_order_data['customer_id'],
            'salesorder_id' => $salesorder_id,
            // 'salesperson_id' => $this->salesperson_id,
            'salesperson_name' => $invoice_salesperson_name,
            'date' => $invoice['Invoice_Date'] ?? current_time('Y-m-d'),
            'payment_terms' => 0,
            'payment_terms_label' => 'Payment by ' . $order->get_payment_method_title(),
            'due_date' => $invoice['Due_Date'] ?? current_time('Y-m-d'),
            'shipping_charge' => $shipping_charge,
            'adjustment' => $adjustment,
            'adjustment_description' => $adjustment_description,
            'tax_id' => $tax_id,
            // 'is_inclusive_tax' => $is_inclusive_tax,
            'line_items' => [],
        ];

        // Map line items from sales order
        foreach ($sales_order_data['line_items'] as $item) {
            $invoice_data['line_items'][] = [
                'item_id' => $item['item_id'],
                'name' => $item['name'],
                'rate' => $item['rate'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'discount' => $item['discount'],
                'tax_id' => $item['tax_id'] ?? null,
                'salesorder_item_id' => $item['line_item_id']
            ];
        }

        $formatted_shipping_charges = [];
        $formatted_modification_charges = [];
        
        foreach ($order->get_items() as $wc_item_id => $wc_item) {
            $shipping_method = $wc_item->get_meta('_jma_shipping_method') ?? '';
            $shipping_cost = $wc_item->get_meta('_carrier_cost') ?? '';
            $modification_amt = $wc_item->get_meta('_modification_amount') ?? '';
            $is_free_shipping = $wc_item->get_meta('_is_free_shipping') ?? '';
            $is_free_modification = $wc_item->get_meta('_is_free_modification') ?? '';

            $product = $wc_item->get_product(); // Get the product object
            
            if ($product) {
                $sku = $product->get_sku(); // Get the SKU

                if ($modification_amt) {
                    $formatted_modification_charges[] = [
                        "sku" => $sku,
                        "amt" => $modification_amt,
                        "is_free_modification" => $is_free_modification
                    ];
                }

                if ($shipping_method == 'delivery') {
                    $shipping_method = 'Shipping';
                    $formatted_shipping_charges[] = [
                        "sku" => $sku,
                        "amt" => $shipping_cost,
                        "is_free_shipping" => $is_free_shipping
                    ];
                }

                if ($shipping_method == 'pickup') {
                    $formatted_shipping_charges[] = [
                        "sku" => $sku,
                        "amt" => 0,
                        "is_free_shipping" => 0
                    ];
                }
            }

            // $carrier_name = $wc_item->get_meta('_carrier_name') ?? '';
        }

        $invoice_data['custom_fields'] = apply_filters('jma_zoho_invoice_custom_fields', [  // This filter hook will be used by class-zoho-crm-api-integration.php file to pass ZOHO CRM Invoice ID if exists..
            [
                'customfield_id' => '5113832000008012019', // Custom Field Web Order Number
                'value' => (int) $wc_order_id,
            ],
        ], $order); // Pass $order or $order_id if needed

        if ($formatted_shipping_charges) {
            $result = json_encode($formatted_shipping_charges);
            $invoice_data['custom_fields'][] = [
                'customfield_id' => $this->inv_individual_shipping_charges_field_id, // Individual Shipping Charges
                'value' => $result,
            ];
        }

        $paid_date = $this->get_order_paid_datetime_for_zoho_inventory($wc_order_id);
        $invoice_data['custom_fields'][] = [
            'customfield_id' => $this->inv_paid_date_field_id, // Invoice Paid Date
            'value' => $paid_date,
        ];

        if ($formatted_modification_charges) {
            $result = json_encode($formatted_modification_charges);
            $invoice_data['custom_fields'][] = [
                'customfield_id' => $this->inv_individual_modification_charges_field_id, // Individual Shipping Charges
                'value' => $result,
            ];
        }

        $machine_info = maybe_unserialize($wc_order->get_meta('_customer_contact_detail'));
        if (!is_array($machine_info)) $machine_info = [];
        
        if ($machine_info) {
            
            // Remove email and phone before encoding to JSON
            unset($machine_info['email']);
            unset($machine_info['phone']);
            unset($machine_info['my_orders_services_appointments']);

            // Clean any potential whitespace or empty values if necessary
            $machine_info = array_filter($machine_info);

            $result = json_encode($machine_info);
            $invoice_data['custom_fields'][] = [
                'customfield_id' => $this->inv_machine_info_field_id, // Machine Brand and Model Info with Coupler Type
                'value' => $result,
            ];
        }

        // Create invoice
        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($invoice_data)
        ]);

        update_post_meta($wc_order_id,'_create_inventory_invoice_payload',$invoice_data);

        update_post_meta($wc_order_id,'_create_inventory_invoice_response',$response);

        if (is_wp_error($response)) {
            error_log('Invoice creation failed: ' . $response->get_error_message());
            $message = $response->get_error_message();
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        update_post_meta($wc_order_id, '_zoho_invoices_response', $body);

        if (isset($body['code']) && $body['code'] != 0) {
            $message = $body['message'] ?? 'Error Occured while creating Invoice. See the API Response on the order meta key _zoho_invoices_response';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
            return false;
        }

        $invoice_id = $body['invoice']['invoice_id'] ?? false;
        if ($invoice_id) {
            // Get customer ID and total from WooCommerce order
            $customer_id = $sales_order_data['customer_id'];
            $payment_method = $order->get_payment_method_title();
            $amount_paid = $body['invoice']['balance'];

            // $is_order_created_from_invoice = $wc_order->get_meta('_is_order_created_from_invoice');
            // $is_paid = $wc_order->get_meta('_zoho_crm_invoice_status');
            // if($is_order_created_from_invoice && !$is_paid){
            //     update_post_meta($wc_order_id, '_zoho_invoice_created_from_order', $is_order_created_from_invoice);
            // }

            // Record payment
            $payment_id = $this->record_payment_for_invoice($invoice_id, $customer_id, $amount_paid, $payment_method, $wc_order_id);
            if ($payment_id) {
                update_post_meta($wc_order_id, '_zoho_payment_id', $payment_id);
            }
        }

        if (!$invoice_id) {
            $message = $body['message'] ?? 'Error Occured while creating Invoice. See the API Response on the order meta key _zoho_invoices_response';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
        } else {
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'success');
        }

        return $invoice_id;
    }

    /**
     * Return the WooCommerce order's paid datetime formatted for
     * Zoho Inventory custom Date&Time field: "Y-m-d H:i:s"
     * (no timezone, no "T").
     */
    function get_order_paid_datetime_for_zoho_inventory($wc_order_id)
    {
        $order = wc_get_order($wc_order_id);
        if (! $order) {
            return '';
        }

        // Prefer the actual paid date; fall back to order created date
        $dt = $order->get_date_paid() ?: $order->get_date_created();
        if (! $dt) {
            return '';
        }

        // IMPORTANT: format without timezone or "T"
        return $dt->format('Y-m-d H:i:s');
    }

    public function record_payment_for_invoice($invoice_id, $customer_id, $amount, $payment_method = 'Online', $wc_order_id = '')
    {

        $wc_order = wc_get_order($wc_order_id);
        if (!$wc_order) {
            error_log("WooCommerce order not found: {$wc_order_id}");
            return false;
        }

        $inv_crm_status = $wc_order->get_meta('_zoho_crm_invoice_status', true);  // CRM Invoice Status set in the WooCommerce Order
        $inv_payment_method = $wc_order->get_meta('_zoho_invoice_payment_method', true); // Payment Method set in the CRM Invoice
        $inv_payment_terms = $wc_order->get_meta('_zoho_invoice_payment_terms', true); // Payment Terms set in the CRM Invoice

        $create_invoice = false;
        if($inv_crm_status){
            if($inv_crm_status == CRM_INV_PAID){
                $create_invoice = true;
            }
        } else {
           $create_invoice = true;
        }

        // Only record payment if the invoice is marked as paid in CRM or if it is regular order from the checkout.
        if(!$create_invoice){
            return false;
        }
        
        $order_meta_log_key = 'payment_recorded';
        $url = "{$this->base_url}/customerpayments?organization_id={$this->organization_id}";

        $payment_data = [
            'customer_id' => $customer_id,
            'amount' => (float) $amount,
            'date' => date('Y-m-d'),
            'payment_mode' => $payment_method,
            'invoices' => [
                [
                    'invoice_id' => $invoice_id,
                    'amount_applied' => (float) $amount
                ]
            ]
        ];

        $payment_data['custom_fields'] = [
            [
                'label' => 'Web Order Number',
                'value' => $wc_order_id,
            ],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($payment_data)
        ]);

        if (is_wp_error($response)) {
            error_log('Zoho Payment API failed: ' . $response->get_error_message());
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $response->get_error_message()); // Keep track of Zoho sync
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!empty($body['code']) && $body['code'] != 0) {
            error_log('Zoho Payment creation error: ' . $body['message']);
            $message = $body['message'] ?? 'Error Occured while creating Payment record. See the API Response on the order meta key _zoho_package_response';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
            return false;
        }

        $payment_id = $body['payment']['payment_id'] ?? false;
        if (!$payment_id) {
            $message = $body['message'] ?? 'Error Occured while creating Payment record. See the API Response on the order meta key _zoho_package_response';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
        } else {
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'success');
        }

        return $payment_id;
    }


    public function create_package_from_salesorder($salesorder_id, $order_id = null)
    {
        $order_meta_log_key = 'package_created_per_item';
        $url_base = "{$this->base_url}/packages?organization_id={$this->organization_id}&salesorder_id={$salesorder_id}";

        // Step 2: Get each line item and create individual packages
        $created_packages = [];

        $order = wc_get_order($order_id);
        foreach ($order->get_items() as $wc_item_id => $item) {
            $sales_order_line_id = $item->get_meta('_zoho_salesorder_item_id');
            $bol_number = $item->get_meta('_shipment_bill_of_lading');
            if (!$bol_number) {
                $bol_number = $item->get_meta('_shipment_bol_number');
            }

            $shipping_method = $item->get_meta('_jma_shipping_method') ?? '';
            $shipping_cost = $item->get_meta('_carrier_cost') ?? '';
            $carrier_name = $item->get_meta('_carrier_name') ?? '';

            if ($shipping_method == 'delivery') {
                $shipping_method = 'Shipping';
            }

            if ($shipping_method == 'pickup') {
                $shipping_method = 'Pickup';
            }

            $data = [
                'date' => date('Y-m-d'),
                'line_items' => [
                    [
                        'so_line_item_id' => $sales_order_line_id,
                        'quantity' => $item->get_quantity()
                    ]
                ],
                'custom_fields' => [
                    [
                        'customfield_id' => $this->zoho_field_id_for_bol,
                        'value' => $bol_number,
                    ],
                    [
                        'customfield_id' => $this->zoho_field_id_for_shipping_method,
                        'value' => $shipping_method,
                    ],
                    [
                        'customfield_id' => $this->zoho_field_id_for_shipping_cost,
                        'value' => $shipping_cost,
                    ],
                    [
                        'customfield_id' => $this->zoho_field_id_for_shipping_carrier_name,
                        'value' => $carrier_name,
                    ],
                    [
                        'customfield_id' => "5113832000008138646", // Web Order Number
                        'value' => $order_id,
                    ]
                ],
                'notes' => 'Auto-created from WooCommerce per line item'
            ];

            $response = wp_remote_post($url_base, [
                'headers' => [
                    'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                    'Content-Type' => 'application/json'
                ],
                'body' => json_encode($data)
            ]);

            wc_update_order_item_meta($wc_item_id, '_zoho_package_response', $response);

            if (is_wp_error($response)) {
                $message = "Zoho Package creation failed for item {$wc_item_id}: " . $response->get_error_message();
                error_log($message);
                $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'failed', $message, $wc_item_id);
                continue;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (!empty($body['code']) && $body['code'] != 0) {
                $message = "Zoho Package API error for item {$wc_item_id}: " . $body['message'];
                error_log($message);
                $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'failed', $message, $wc_item_id);
                continue;
            }

            $package_id = $body['package']['package_id'] ?? false;
            wc_update_order_item_meta($wc_item_id, '_zoho_salesorder_package_id', $package_id);

            if ($package_id) {
                $message = 'Package #' . $package_id . ' created successfully for item ' . $wc_item_id;
                $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'success', $message, $wc_item_id); // Keep track of Zoho sync
                $created_packages[] = $package_id;
            }
        }

        // Optional: Save all package IDs to meta
        if (!is_null($order_id) && !empty($created_packages)) {
            update_post_meta($order_id, '_zoho_package_ids', $created_packages);
            // $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'success');
        } else {
            // $this->update_zoho_sync_status($order_id, $order_meta_log_key, 'failed', 'No packages created');
        }

        return $created_packages;
    }

    public function create_shipment_from_package($salesorder_id, $wc_order_id, $package_id, $tracking_number = '', $carrier = 'Courier', $delivery_method = 'Standard Shipping')
    {
        // Fetch Sales Order from Zoho first to get its date
        $salesorder_response = get_post_meta($wc_order_id, '_zoho_sales_order_response', true);

        if (isset($salesorder_response['code']) && $salesorder_response['code'] != '0') {
            $sales_order = $this->get_sales_order_detail($salesorder_id); // you need to implement this
            if ($sales_order['code'] != '0') {
                $today = date('Y-m-d');
                $sales_order_date = date('Y-m-d', strtotime($today . ' +1 day'));
            } else {
                $sales_order_date = $sales_order['salesorder']['date']; // assuming this is in 'Y-m-d' format
            }
        } else {
            $sales_order_date = $salesorder_response['salesorder']['date']; // assuming this is in 'Y-m-d' format
        }

        // Ensure shipment date is not before sales order date
        $today = date('Y-m-d');
        $shipment_date = (strtotime($today) < strtotime($sales_order_date)) ? $sales_order_date : $today;

        $order_meta_log_key = 'shipment_created';
        $url = "{$this->base_url}/shipmentorders?organization_id={$this->organization_id}&package_ids={$package_id}&salesorder_id={$salesorder_id}";
        $shipment_data = [
            'shipment_date' => $shipment_date,
            'carrier' => $carrier,
            'tracking_number' => $tracking_number,
            'delivery_method' => $delivery_method
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($shipment_data)
        ]);

        update_post_meta($wc_order_id, '_zoho_shipment_order_response', $response);

        if (is_wp_error($response)) {
            error_log('Shipment creation failed: ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($body['code']) && $body['code'] != 0) {
            error_log('Zoho Shipment API error: ' . $body['message']);
            $message = $body['message'] ?? 'Error Occured while creating Shipment. See the API Response on the order meta key _zoho_package_response';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
            return false;
        }

        $shipmentorder_id = $body['shipmentorder']['shipment_id'] ?? false;
        if (!$shipmentorder_id) {
            $message = $body['message'] ?? 'Error Occured while creating Shipment. See the API Response on the order meta key _zoho_package_response';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
        } else {
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'success');
        }

        return $shipmentorder_id;
    }

    public function create_credit_note_for_refund($order_id, $invoice_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            error_log('Order not found for refund creation.');
            return false;
        }

        $refunded_amount = (float) $order->get_total_refunded();

        if ($refunded_amount <= 0) {
            error_log('No refund amount found.');
            return false;
        }

        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);
        if (!$salesorder_id) {
            error_log('No Sales Order ID found for refund.');
            return false;
        }

        $sales_order = $this->get_sales_order_detail($salesorder_id);
        if (empty($sales_order['salesorder']['line_items'])) {
            error_log('No line items found in sales order for refund.');
            return false;
        }

        // Build line items for credit note
        $line_items = [];
        foreach ($sales_order['salesorder']['line_items'] as $item) {
            $line_items[] = [
                'item_id' => $item['item_id'],
                'name' => $item['name'],
                'rate' => $item['rate'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'is_returnable' => true, // Important to return to stock
                'return_reason' => 'Refund from WooCommerce',
            ];
        }

        $tax_total = (float) $order->get_total_tax();

        // Now conditionally set is_inclusive_tax
        $tax_id = $tax_total > 0 ? 5113832000005261001 : 5113832000000291039;

        // Prepare Credit Note data
        $credit_note_data = [
            'customer_id' => $sales_order['salesorder']['customer_id'],
            'invoice_id' => $invoice_id,
            'date' => date('Y-m-d'),
            'refund_amount' => $refunded_amount,
            'shipping_charge' => $sales_order['salesorder']['shipping_charge'],
            'reason' => 'Refund issued via WooCommerce',
            'line_items' => $line_items,
            'tax_id' => $tax_id
        ];

        $url = "{$this->base_url}/creditnotes?organization_id={$this->organization_id}";

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($credit_note_data)
        ]);

        if (is_wp_error($response)) {
            error_log('Credit Note API failed: ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['code']) && $body['code'] != 0) {
            error_log('Credit Note creation error: ' . $body['message']);
            return false;
        }

        // Success
        return $body['creditnote']['creditnote_id'] ?? false;
    }

    public function void_sales_order($order_id)
    {
        $salesorder_id = get_post_meta($order_id, '_zoho_sales_order_id', true);
        $order = wc_get_order($order_id);

        if (!$salesorder_id || !$order)
            return false;

        $url = "{$this->base_url}/salesorders/{$salesorder_id}/status/void?organization_id={$this->organization_id}";

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type' => 'application/json'
            ]
        ]);

        $body = json_decode(wp_remote_retrieve_body($response), true);


        $is_voided = !is_wp_error($response) && isset($body['code']) && $body['code'] === 0;

        if ($is_voided) {
            $order_meta_log_key = 'invoice_created';
            $status = $order->get_status();
            if($status != 'processing' || $status != 'completed'){
                $message = 'Invoice creation skipped.';
                $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'success', $message); // Keep track of Zoho sync
            }
            
            $order_meta_log_key = 'sales_order_voided';
            $message = 'Sales Order Voided.';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'success', $message); // Keep track of Zoho sync
        }else{
            $message = $body['code'] . ' :- ' . $body['message'];
            $order_meta_log_key = 'sales_order_voided';
            $this->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'failed', $message); // Keep track of Zoho sync
            return false;
        }
        
        return $is_voided;
    }
}

function ck_zoho_inventory_orders_object()
{
    return ZohoInventoryOrders::get_instance();
}
ck_zoho_inventory_orders_object();
