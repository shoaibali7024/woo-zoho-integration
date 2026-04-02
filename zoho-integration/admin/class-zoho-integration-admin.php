<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://codingkart.com
 * @since      1.0.0
 *
 * @package    Zoho_Integration
 * @subpackage Zoho_Integration/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Zoho_Integration
 * @subpackage Zoho_Integration/admin
 * @author     Codingkart <shoaib.codingkart@gmail.com>
 */

class Zoho_Integration_Admin
{

	private static $instance = null;

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;
	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;
	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	private $namespace = 'zoho-inventory-items/v1';

	public static function get_instance($plugin_name, $version)
	{
		if (!self::$instance) {
			self::$instance = new self($plugin_name, $version);
		}
		return self::$instance;
	}

	public function __construct($plugin_name, $version)
	{
		$this->plugin_name = $plugin_name;
		$this->version = $version;
		$this->include_files();
		$this->hooks();
	}

	public function include_files()
	{
		include_once 'zoho-config/class_zoho_config.php';
		include_once 'zoho-config/brand_compatibility/class_brand_compatibility.php';
		include_once 'update-product-equipment-brands/class_prd_equipment_brand.php';
		include_once 'update-product-specifications/class-update-product-specifications.php';
	}
	public function hooks()
	{
		add_action('rest_api_init', [$this, 'register_routes']);
		add_action('post_submitbox_misc_actions', [$this, 'add_regenerate_thumbnails_button']);
		add_action('admin_init', [$this, 'handle_regenerate_thumbnails_request']);
		add_action('admin_notices', [$this, 'show_regenerate_thumbnails_success_notice']);
		// Add a submenu page for regenerating thumbnails by category
		add_action('admin_menu', [$this, 'add_regenerate_thumbnails_ajax_page']);
		add_action('wp_ajax_regenerate_thumbnails_by_category', [$this, 'handle_regenerate_thumbnails_by_category']);
		add_action('woocommerce_new_order', [$this, 'maybe_run_custom_function_for_admin_orders'], 20);
		add_action('woocommerce_order_status_processing', [$this, 'maybe_run_custom_function_for_admin_orders'], 20);

		add_filter('woocommerce_order_is_vat_exempt', [$this, 'avoid_tax_from_pending_order_if_not_there_in_crm_invoice'], 10, 2);

	}

	function avoid_tax_from_pending_order_if_not_there_in_crm_invoice($is_vat_exempt, $order)
	{
		$tax_amt = $order->get_meta('_total_tax_in_zoho_invoice', true);
		if (!$tax_amt) {
			return true;
		}
		return $is_vat_exempt;
	}

	function maybe_run_custom_function_for_admin_orders($order_id)
	{
		$log_arr = [];
		$log_arr['pending_order_shipment_initiated'] = 1;
		$order = wc_get_order($order_id);
		if (!$order || !$order->get_meta('_zoho_crm_invoice_id')) {
			$log_arr['pending_order_zoho_crm_invoice_id'] = $order->get_meta('_zoho_crm_invoice_id');
			update_post_meta($order_id, '_shipment_flow_log_arr', $log_arr);
			return; // Only run for admin-created pending orders
		}
		$origin_zip = get_option('woocommerce_store_postcode');
		$destination_zip = $order->get_shipping_postcode();
		$is_lift_gate = false; // Modify if lift gate logic applies
		$is_limited_delivery = false; // Modify if limited delivery logic applies
		foreach ($order->get_items() as $item_id => $item) {
			$_product = $item->get_product();
			$quantity = $item->get_quantity();
			$shipping_quote_id = $item->get_meta('_item_shipping_quote_id', true);
			if ($_product && !$shipping_quote_id && $quantity > 0) {
				$log_arr['pending_order_item_' . $item_id] = $_product->get_sku();
				$response = $this->fetch_priority1_response($order, $origin_zip, $destination_zip, $_product, $quantity, $is_lift_gate, $is_limited_delivery, $log_arr);
				// $rate_quotes = $response['body']['id'] ?? [];
				$rate_quotes = $response['body']['rateQuotes'] ?? [];
				$best_shipping = $this->get_best_shipping_option($rate_quotes);
				$log_arr['pending_order_item_priority1_rate_best_shipping'] = $best_shipping;
				$quote_id = $best_shipping['id'] ?? '';
				$carrierName = $best_shipping['carrierName'] ?? [];
				$shipping_rate = $best_shipping['rateQuoteDetail']['total'] ?? [];
				$deliveryDate = $best_shipping['deliveryDate'] ?? [];
				$deliveryDate = $deliveryDate ? date('Y-m-d', strtotime($deliveryDate . ' +1 day')) : '';
				// Update item meta
				wc_update_order_item_meta($item_id, '_item_shipping_quote_id', $quote_id);
				wc_update_order_item_meta($item_id, '_item_shipping_quote_id_for_jma_only', $quote_id);
				wc_update_order_item_meta($item_id, '_carrier_name_for_jma_only', $carrierName);
				wc_update_order_item_meta($item_id, '_carrier_cost_for_jma_only', $shipping_rate);
				wc_update_order_item_meta($item_id, '_estimated_delivery_by_for_jma_only', $deliveryDate);
			}
		}
		update_post_meta($order_id, '_shipment_flow_log_arr', $log_arr);
	}

	function fetch_priority1_response($order, $origin_zip, $destination_zip, $_product, $quantity, $is_lift_gate = false, $is_limited_delivery = false, &$log_arr = [])
	{
		$product_id = $_product->get_id(); // Get the product ID
		$lift_gate = 'no';
		if ($is_lift_gate) {
			$lift_gate = 'yes';
		}
		$is_limited = 'no';
		if ($is_limited_delivery) {
			$is_limited = 'yes';
		}
		$item_key = $origin_zip . '_' . $destination_zip . '_' . $product_id . '_' . $quantity . '_' . $lift_gate . '_' . $is_limited;
		// Check for cached rates
		// $cached_response = WC()->session->get('shipping_rates_' . $item_key);

		if (WC()->session && method_exists(WC()->session, 'get')) {
			$cached_response = WC()->session->get('shipping_rates_' . $item_key);
		} else {
			$cached_response = null;
		}

		// If cached rates are available, return them
		if ($cached_response) {
			return $cached_response;
		}
		// No valid cache found, call the API
		$api_url = jma_cart_shipping_obj()->api_url;
		$api_key = jma_cart_shipping_obj()->api_key;
		// Category IDs
		$crate_category_ids = [
			HAMMERS_CATEGORY,
			THUMBS_CATEGORY,
			QUICK_COUPLERS_TYPE,
			PALLET_FORKS_CATEGORY,
			PLATE_COMPACTOR_CATEGORY,
			COMPACTION_WHEELS_CATEGORY,
			AUX_HYDRAULIC_PIPING_KITS,
		];
		$pallet_category_ids = [
			BUCKETS_CATEGORY,
			GRAPPLES_CATEGORY,
			RAKES_CATEGORY,
			HYDRAULIC_SHEAR_CATEGORY,
			RIPPER_TOOTH_WEAR_PARTS,
			HAMMER_CHISEL_BITS_CATEGORY,
			AUGER_BITS_CATEGORY,
			BUCKET_PIN_CATEGORY,
		];
		$skid_category_ids = [
			SKID_STEER_BROOMS_CATEGORY,
			AUGER_DRIVE_BUNDLES_CATEGORY,
			FOUR_IN_ONE_BUCKETS,
		];
		// Get product details
		$weight = $_product->get_weight() ?: 10;
		$length = $_product->get_length() ?: 48;
		$width = $_product->get_width() ?: 40;
		$height = $_product->get_height() ?: 40;
		$product_category_ids = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
		// Determine packaging type
		if (array_intersect($product_category_ids, $crate_category_ids)) {
			$packagingType = 'Crate';
		} elseif (array_intersect($product_category_ids, $pallet_category_ids)) {
			$packagingType = 'Pallet';
		} elseif (array_intersect($product_category_ids, $skid_category_ids)) {
			$packagingType = 'Skid';
		} else {
			$packagingType = 'Pallet'; // Default
		}
		// Liftgate and additional services
		$accessorialServices = [["code" => "RESDEL"]];
		if ($weight >= 2000) {
			$accessorialServices[] = ["code" => "LGPU"];
		}
		if ($is_lift_gate) {
			$accessorialServices[] = ["code" => "LGDEL"];
		}
		if ($is_limited_delivery) {
			$accessorialServices[] = ["code" => "LTDDEL"];
		}
		// Prepare API request body
		$freight_class = jma_cart_shipping_obj()->get_suggested_freight_class($_product);
		$log_arr['pending_order_item_freight_class'] = $freight_class;

		$pickup_date = new DateTime();
		$day_of_week = $pickup_date->format('N'); // 1 (Mon) to 7 (Sun)

		if ($day_of_week == 6) {
			// Saturday: add 2 days
			$pickup_date->modify('+2 days');
		} elseif ($day_of_week == 7) {
			// Sunday: add 1 day
			$pickup_date->modify('+1 day');
		}

		$pickup_date = $pickup_date->format("Y-m-d") . "T00:00:00";

		$request_body = [
			"originZipCode" => $origin_zip,
			"destinationZipCode" => $destination_zip,
			"pickupDate" => $pickup_date,
			"items" => [
				[
					"freightClass" => $freight_class,
					"packagingType" => $packagingType,
					"units" => $quantity,
					"pieces" => $quantity,
					"totalWeight" => $weight,
					"length" => $length,
					"width" => $width,
					"height" => $height,
					"isStackable" => false,
					"isHazardous" => false,
					"isUsed" => false,
					"isMachinery" => false
				]
			],
			"accessorialServices" => $accessorialServices
		];
		$store_city = get_option('woocommerce_store_city');
		$store_state = get_option('woocommerce_store_state');
		$store_country_code = get_option('woocommerce_default_country');
		// Example: "US:NY" => split if needed
		// Split country and state if default country is combined
		if (false !== strpos($store_country_code, ':')) {
			list($country_code, $state_code) = explode(':', $store_country_code);
		} else {
			$country_code = $store_country_code;
			$state_code = $store_state;
		}
		$request_body['originCity'] = $store_city;
		$request_body['originStateAbbreviation'] = $state_code;
		$request_body['originCountryCode'] = $country_code;
		$base_country = WC()->countries->get_base_country() ?? 'US';
		$billing_city = $order->get_billing_city();
		$billing_state = $order->get_billing_state();
		$request_body['destinationCity'] = $billing_city;
		$request_body['destinationStateAbbreviation'] = $billing_state;
		$request_body['destinationCountryCode'] = $base_country;
		$args = [
			'method' => 'POST',
			'timeout' => 45,
			'headers' => [
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
				'X-API-KEY' => $api_key
			],
			'body' => json_encode($request_body),
		];
		$response = wp_remote_post($api_url, $args);
		$log_arr['pending_order_item_priority1_rate_payload'] = $request_body;
		$log_arr['pending_order_item_priority1_rate_response'] = $response;
		if (is_wp_error($response)) {
			$log_arr['pending_order_item_priority1_rate_quote_error'] = $response->get_error_message();
			return [
				'is_error' => true,
				'error' => ['error' => 'Network error: ' . $response->get_error_message()]
			];
		}
		$status_code = wp_remote_retrieve_response_code($response);
		$body = json_decode(wp_remote_retrieve_body($response), true);
		$log_arr['pending_order_item_priority1_rate_status_code'] = $status_code;
		$log_arr['pending_order_item_priority1_rate_response_body'] = $body;

		// Handle response codes
		if ($status_code !== 200 || empty($body['rateQuotes'])) {
			$error_message = $this->format_error_message($body);
			return [
				'is_error' => true,
				'error' => ['error' => $error_message]
			];
		}

		// Cache the valid response in the session
		$cached_response = [
			'is_error' => false,
			'body' => $body
		];

		if (WC()->session && method_exists(WC()->session, 'set')) {
			WC()->session->set('shipping_rates_' . $item_key, $cached_response);
		}

		return $cached_response;
	}

	function format_error_message($error_array)
	{
		if (!isset($error_array['errors']) || !is_array($error_array['errors'])) {
			return 'An unknown error occurred.';
		}
		$messages = [];
		foreach ($error_array['errors'] as $field => $errors) {
			if (is_array($errors)) {
				foreach ($errors as $msg) {
					$messages[] = ucfirst($field) . ': ' . $msg;
				}
			} else {
				$messages[] = ucfirst($field) . ': ' . $errors;
			}
		}
		return implode(' | ', $messages);
	}

	function get_best_shipping_option($rate_quotes)
	{
		if (empty($rate_quotes))
			return null;
		usort($rate_quotes, function ($a, $b) {
			// Sort by transitDays, then by total rate
			$days_a = $a['transitDays'];
			$days_b = $b['transitDays'];
			$total_a = $a['rateQuoteDetail']['total'];
			$total_b = $b['rateQuoteDetail']['total'];
			if ($days_a === $days_b) {
				return $total_a <=> $total_b;
			}
			return $days_a <=> $days_b;
		});
		return $rate_quotes[0]; // Closest + lowest cost
	}

	function get_zoho_crm_invoice_by_id($invoice_id)
	{
		$access_token = ck_zoho_api_integration()->get_access_token();
		$url = "https://www.zohoapis.com/crm/v8/Invoices/{$invoice_id}";
		$response = wp_remote_get($url, [
			'headers' => [
				'Authorization' => "Zoho-oauthtoken {$access_token}",
				'Content-Type' => 'application/json',
			],
			'timeout' => 15,
		]);
		if (is_wp_error($response)) {
			return [
				'error' => true,
				'message' => 'Request failed',
				'details' => $response->get_error_message()
			];
		}
		$code = wp_remote_retrieve_response_code($response);
		$body = wp_remote_retrieve_body($response);
		$data = json_decode($body, true);
		if ($code !== 200 || empty($data['data'][0])) {
			return [
				'error' => true,
				'status_code' => $code,
				'message' => 'Invoice not found or API error',
				'raw_response' => $body
			];
		}
		return [
			'error' => false,
			'invoice_detail' => $data['data'][0]
		];
	}

	function get_estimated_delivery_date($days_to_add)
	{
		$date = new WC_DateTime();
		$added_days = 0;

		while ($added_days < $days_to_add) {
			$date->modify('+1 day');
			$weekday = $date->format('N'); // 1 (Mon) to 7 (Sun)

			if ($weekday < 6) { // skip Saturday (6) and Sunday (7)
				$added_days++;
			}
		}

		return $date->format('Y-m-d');
	}

	public function jma_create_wc_order($invoice)
	{
		$full_name = $invoice['Contact_Name']['name'] ?? '';
		$invoice_id = $invoice['id'];
		if (!$full_name) {
			error_log('No Customer Name in Zoho Invoice ' . $invoice_id);
			return new WP_Error('no_full_name', 'No Customer Name in Zoho Invoice');
		}

		$items = $invoice['Invoiced_Items'] ?? [];
		if (empty($items)) {
			error_log('No line-items in Zoho Invoice ' . $invoice_id);
			return new WP_Error('no_items', 'No line-items in Zoho Invoice');
		}

		$existing_order = null;

		if (!empty($invoice['Web_Invoice_Id']) && ($order = wc_get_order($invoice['Web_Invoice_Id']))) {
			$existing_order = $order;
		} else {
			$orders = wc_get_orders([
				'limit' => 1,
				'meta_key' => '_zoho_crm_invoice_id',
				'meta_value' => $invoice_id,
				'orderby' => 'date',
				'order' => 'DESC',
			]);
			$existing_order = !empty($orders) ? $orders[0] : null;
		}

		$payment_method = $invoice['Payment_Method'] ?? ''; // value can be 'Wire Transfer','Cheque'
		$payment_terms = $invoice['Payment_Terms'] ?? ''; // value can be 'Before Shipment','Net 15', 'Net 30', etc.

		if ($existing_order) {
			if ($existing_order->is_paid()) {
				// ✅ Check if this order already has the same Zoho invoice ID stored
				$existing_invoice_id = $existing_order->get_meta('_zoho_crm_invoice_id');

				if (!empty($existing_invoice_id) && $existing_invoice_id === $invoice['id']) {
					$existing_order->update_meta_data('_zoho_invoice_updated', 1);
					$existing_order->update_meta_data('_zoho_invoice_response_new', $invoice);
					$existing_order->add_order_note('Zoho invoice has been updated, but this order is already paid. Review manually.');
					$existing_order->save();
				} else {
					$existing_order->add_order_note('Invoice in the ZOHO CRM has been created for this order. Invoice ID : #' . $invoice['id']);
					$existing_order->save();
				}
				return $existing_order->get_id();
			} else {
				// Clear all existing data
				foreach ($existing_order->get_items() as $item_id => $item) {
					$existing_order->remove_item($item_id);
				}
				foreach ($existing_order->get_items('shipping') as $item_id => $item) {
					$existing_order->remove_item($item_id);
				}
				foreach ($existing_order->get_items('fee') as $item_id => $item) {
					$existing_order->remove_item($item_id);
				}
				$existing_order->delete_meta_data('_zoho_invoice_response');
				$wc_order = $existing_order;
				$order_id = $wc_order->get_id();
			}
		} else {
			$wc_order = wc_create_order([
				'status' => 'pending',
				'customer_id' => 0,
			]);
			if (is_wp_error($wc_order)) {
				return $wc_order;
			}
			$order_id = $wc_order->get_id();
		}

		$name_parts = explode(' ', $full_name, 2);
		$billing_first_name = $name_parts[0] ?? '';
		$billing_last_name = $name_parts[1] ?? '';
		$total_modification_charge = 0;
		$free_shipping_amt = 0;
		$free_modification_amt = 0;
		$total_shipping = 0;
		$total_discount = 0;

		foreach ($items as $item) {
			$qty = intval($item['Quantity']);
			$shipping_cost = $item['Shipping'];
			$modification = $item['Modification'];
			$discount = $item['Discount'];
			$shipping_quote_id = $item['Shipping_Id'];
			$total_discount += $discount;
			$total = floatval($item['Total']);

			// $total = floatval($item['Total_After_Discount']);
			$is_free_shipping = $item['Free_Shipping'];
			$is_free_modification = $item['Free_Modification'];
			$total_modification_charge += floatval($modification);
			$total_shipping += floatval($shipping_cost);
			$sub = floatval($item['Product_Name']['Unit_Price']) * $qty;
			$sku = $item['SKU_1'];
			$hasPickup = $item['Pickup'];
			$method = $hasPickup ? SHIPPING_METHODS['1'] : SHIPPING_METHODS['2'];
			$carrier_name = $item['Carrier_Name'];

			$product_id = wc_get_product_id_by_sku($sku);
			$product = wc_get_product($product_id);
			if (!$product || !$product_id)
				continue;

			$order_item = new WC_Order_Item_Product();
			$order_item->set_product($product);
			$order_item->set_quantity($qty);
			$order_item->set_subtotal($sub);
			$order_item->set_total($total);

			if ($modification)
				$order_item->update_meta_data('_modification_amount', $modification);
			if ($discount)
				$order_item->update_meta_data('_discount', $discount);

			$order_item->update_meta_data('_jma_shipping_method', $method);
			$order_item->update_meta_data('_is_free_shipping', $is_free_shipping);
			$order_item->update_meta_data('_item_shipping_quote_id', $shipping_quote_id);
			$order_item->update_meta_data('_is_free_modification', $is_free_modification);

			if ($is_free_shipping) {
				$free_shipping_amt += $item['Shipping'];
			}

			if ($is_free_modification) {
				$free_modification_amt += $item['Modification'];
			}

			$transit_days = intval($item['Transit_Days'] ?? 0);
			// $estimated = (new WC_DateTime())->modify("+" . ($transit_days + 2) . " days")->format('Y-m-d');

			$estimated_delivery = $this->get_estimated_delivery_date($transit_days);
			$order_item->update_meta_data('_transit_days', $transit_days);
			$order_item->update_meta_data('_estimated_delivery_by', $estimated_delivery);
			$order_item->update_meta_data('_carrier_cost', $shipping_cost);
			$order_item->update_meta_data('_carrier_name', $carrier_name);

			$wc_order->add_item($order_item);
		}

		$total_discount += floatval($invoice['Discount']);

		$carrier_cost = floatval($invoice['Product_total_shipping_charges'] ?? 0); // earlier we had this then we used total_shipping variable because in case of free shipping from zoho crm it was causing issue.
		$hasPickup = !empty($invoice['Invoiced_Items'][0]['Pickup']);
		$method = $hasPickup ? SHIPPING_METHODS['1'] : SHIPPING_METHODS['2'];
		if ($total_shipping > 0) {
			$rate = new WC_Shipping_Rate('flat_rate', ucfirst($method), $total_shipping, [], 'flat_rate');
			$wc_order->add_shipping($rate);
		}

		$billing_state = $this->get_state_abbreviation($invoice['Billing_State1'] ?? '') ?? ($invoice['Billing_State1'] ?? '');
		$billing = [
			'first_name' => $billing_first_name,
			'last_name' => $billing_last_name,
			'email' => $invoice['Email'] ?? '',
			'phone' => $invoice['Phone_1'] ?? '',
			'address_1' => $invoice['Billing_Street'] ?? '',
			'city' => $invoice['Billing_City'] ?? '',
			'state' => $billing_state,
			'postcode' => $invoice['Billing_Code'] ?? '',
			'country' => 'US',
		];
		$wc_order->set_address($billing, 'billing');

		$shipping_state = $this->get_state_abbreviation($invoice['Shipping_State1'] ?? '') ?? ($invoice['Shipping_State1'] ?? '');
		$shipping = [
			'first_name' => $billing_first_name,
			'last_name' => $billing_last_name,
			'phone' => $invoice['Phone_1'] ?? '',
			'address_1' => $invoice['Shipping_Street'] ?? $billing['address_1'],
			'city' => $invoice['Shipping_City'] ?? $billing['city'],
			'state' => $shipping_state,
			'postcode' => $invoice['Shipping_Code'] ?? $billing['postcode'],
			'country' => 'US',
		];
		$wc_order->set_address($shipping, 'shipping');

		// $user = get_user_by('email', $invoice['Email']);
		// if ($user) {
		// 	$wc_order->set_customer_id($user->ID);
		// }

		$created_by = $invoice['Created_By'] ?? [];
		if (is_array($created_by) && !empty($created_by)) {
			$wc_order->update_meta_data('_zoho_crm_invoice_created_by', $created_by);
		}

		$wc_order->update_meta_data('_total_tax_in_zoho_invoice', $invoice['Tax']);
		$wc_order->update_meta_data('_zoho_crm_due_date', $invoice['Due_Date']);
		$wc_order->update_meta_data('_zoho_crm_invoice_id', $invoice['id']);
		$wc_order->update_meta_data('_zoho_crm_invoice_number', $invoice['Invoice_Number']);
		$wc_order->update_meta_data('_zoho_crm_invoice_po_number', $invoice['PO_Number']);
		$wc_order->update_meta_data('_zoho_crm_invoice_account_name', $invoice['Account_Name']['name'] ?? '');
		$wc_order->update_meta_data('_zoho_crm_invoice_owner_name', $invoice['Owner']['name'] ?? '');
		$wc_order->update_meta_data('_zoho_invoice_response', $invoice);
		$wc_order->update_meta_data('_zoho_invoice_payment_method', $payment_method);
		$wc_order->update_meta_data('_zoho_invoice_payment_terms', $payment_terms);
		$wc_order->update_meta_data('_zoho_crm_invoice_status', $invoice['Status']);

		$order_note = $invoice['Order_Note'] ?? '';
		if ($order_note) {
			// Simple order note (private, visible only to admins)
			$wc_order->add_order_note($order_note);

			// 2. Save it as Metadata so we can pull it for the Payment Page and Klaviyo
    		$wc_order->update_meta_data('_zoho_customer_order_note', sanitize_textarea_field($order_note));
		}

		if ($total_modification_charge > 0) {
			$fee = new WC_Order_Item_Fee();
			$fee->set_name('Modification Charges');
			$fee->set_amount($total_modification_charge);
			$fee->set_total($total_modification_charge);
			$fee->add_meta_data('_source', 'Zoho CRM Invoice');
			$wc_order->add_item($fee);
		}
 
		$adjustment = floatval($invoice['Adjustment'] ?? 0);
		if ($adjustment > 0) {
			$adjustment_fee = new WC_Order_Item_Fee();
			$adjustment_fee->set_name('Adjustment');
			$adjustment_fee->set_amount(abs($adjustment));
			$adjustment_fee->set_total($adjustment); // this can be negative
			$adjustment_fee->add_meta_data('_source', 'Zoho CRM Invoice');
			$wc_order->add_item($adjustment_fee);
		}

		if ($total_discount > 0) {
			$total_discount_fee = new WC_Order_Item_Fee();
			$total_discount_fee->set_name('Discount');
			$total_discount_fee->set_amount(abs($total_discount)); // Displayed fee amount
			$total_discount_fee->set_total(-1 * abs($total_discount)); // Total can be negative for discounts

			$total_discount_fee->set_total_tax(-7); // Fee tax amount
			$total_discount_fee->set_taxes(['total' => [1 => -7]]); // Assuming tax rate ID 1
			$total_discount_fee->set_tax_class('');
			$total_discount_fee->set_tax_status('taxable');
			$total_discount_fee->add_meta_data('_source', 'Zoho CRM Invoice');
			$wc_order->add_item($total_discount_fee); // ✅ Add the fee item, not just the amount
		}

		if ($free_shipping_amt > 0) {
			$free_shipping_fee = new WC_Order_Item_Fee();
			$free_shipping_fee->set_name('Free Shipping');
			$free_shipping_fee->set_amount(abs($free_shipping_amt)); // Displayed fee amount
			$free_shipping_fee->set_total(-1 * abs($free_shipping_amt)); // Total can be negative for discounts

			$free_shipping_fee->set_total_tax(-7); // Fee tax amount
			$free_shipping_fee->set_taxes(['total' => [1 => -7]]); // Assuming tax rate ID 1
			$free_shipping_fee->set_tax_class('');
			$free_shipping_fee->set_tax_status('taxable');
			$free_shipping_fee->add_meta_data('_source', 'Zoho CRM Invoice');
			$wc_order->add_item($free_shipping_fee); // ✅ Add the fee item, not just the amount
		}

		if ($free_modification_amt > 0) {
			$free_modification_fee = new WC_Order_Item_Fee();
			$free_modification_fee->set_name('Free Modification');
			$free_modification_fee->set_amount(abs($free_modification_amt)); // Displayed fee amount
			$free_modification_fee->set_total(-1 * abs($free_modification_amt)); // Total can be negative for discounts
			$free_modification_fee->set_tax_class('');
			$free_modification_fee->set_tax_status('taxable');
			$free_modification_fee->add_meta_data('_source', 'Zoho CRM Invoice');
			$wc_order->add_item($free_modification_fee); // ✅ Add the fee item, not just the amount
		}

		$wc_order->calculate_totals(); // recalculate totals after fee
		$wc_order->save();

		$contact_information['email'] = $invoice['Email'] ?? '';
		$contact_information['phone'] = $invoice['Phone_1'] ?? '';
		$contact_information['brand'] = $invoice['Machine_Brand'] ?? '';
		$contact_information['model'] = $invoice['Machine_Model'] ?? '';
		$contact_information['has_coupler'] = $invoice['Quick_Coupler1'] ?? '';
		$contact_information['coupler_type'] = $invoice['Quick_Coupler'] ?? '';
		$wc_order->update_meta_data('_customer_contact_detail', $contact_information);

		$contact_id = $invoice['Contact_Name']['id'] ?? '';
		if ($contact_id) {
			$last_touch = $this->get_visit_log_from_zoho($contact_id);
			if ($last_touch) {
				$utm_data = [
					'utm_term' => $last_touch['UTM_Term'] ?? '',
					'utm_source' => $last_touch['UTM_Source'] ?? '',
					'utm_medium' => $last_touch['UTM_Medium'] ?? '',
					'utm_content' => $last_touch['UTM_Content'] ?? '',
					'utm_campaign' => $last_touch['UTM_Campaign'] ?? '',
					'website_session' => $last_touch['Website_Session_ID'] ?? '',
					'gclid' => $last_touch['Google_Click_ID'] ?? '',
					'fbclid' => $last_touch['FBCLID'] ?? '',
					'msclid' => $last_touch['MSCLID'] ?? '',
				];
				
				$wc_order->update_meta_data('_zoho_contact_utm_data', $utm_data);
				$wc_order->save();
			} else {
				$contact = $this->get_contact_from_zoho($contact_id);
				if ($contact) {
					$utm_data = [
						'utm_term' => $contact['UTM_Term'] ?? '',
						'utm_source' => $contact['UTM_Source'] ?? '',
						'utm_medium' => $contact['UTM_Medium'] ?? '',
						'utm_content' => $contact['UTM_Content'] ?? '',
						'utm_campaign' => $contact['UTM_Campaign'] ?? '',
						'website_session' => $contact['Website_Session_ID'] ?? '',
						'gclid' => $contact['Google_Click_ID'] ?? '',
						'fbclid' => $contact['FBCLID'] ?? '',
						'msclid' => $contact['MSCLID'] ?? '',
					];

					$wc_order->update_meta_data('_zoho_contact_utm_data', $utm_data);
					$wc_order->save();
				}
			}
		}

		$wc_order->calculate_totals();
		// $wc_order->update_status('pending', 'Created or updated from Zoho CRM Invoice.', true);

		// ✅ --- Update WooCommerce order status based on Zoho Invoice status ---
		$zoho_status = $invoice['Status'] ?? '';
		$to_be_order_status = 'pending';

		$zoho_operational_status = strtolower(trim($zoho_status ?? ''));
		if(in_array($zoho_status, ['Awaiting Payment']) && in_array($payment_method, ['Credit Card','Cash']) && in_array($payment_terms, ['Before Shipment'])) {
			$zoho_operational_status = 'created';
		}

		if(in_array($zoho_status, ['Awaiting Payment']) && in_array($payment_method, ['Check','Wire Transfer','Credit Card','Cash']) && !in_array($payment_terms, ['Before Shipment'])) {
			$zoho_operational_status = 'awaiting payment';
			// $zoho_operational_status = 'paid';
		}

		switch ($zoho_operational_status) {
			case 'created':
				$to_be_order_status = 'pending';
				break;
			case 'awaiting payment':
				$to_be_order_status = 'on-hold';
				break;
			case 'paid':
				$to_be_order_status = 'processing';
				break;
			case 'cancelled':
				$to_be_order_status = 'cancelled';
				break;
			case 'completed':
				$to_be_order_status = 'completed';
				break;
			default:
				$to_be_order_status = 'pending';
				break;
		}

		// Only update if status changed
		if ($wc_order->get_status() !== $to_be_order_status) {
			$wc_order->update_status($to_be_order_status, "Zoho Invoice status: {$zoho_status}. Synced from Zoho CRM.", true);
		} else {
			$wc_order->add_order_note("Zoho Invoice status '{$zoho_status}' confirmed. No change in WooCommerce order status in zoho.");
		}

		$wc_order->save();

		$order_status = $wc_order->get_status();
		do_action('order_created_from_invoice', $order_id, $order_status, $invoice);


		$this->store_array_with_order_id($order_id, $invoice);

		return $order_id;
	}

	public function get_visit_log_from_zoho($contact_id)
	{
		if (empty($contact_id)) {
			return null;
		}

		$criteria = urlencode("(Contacts:equals:$contact_id)");
		$url = ZOHO_CRM_API_BASE_URL . "/DialPad_Logs/search?criteria={$criteria}&sort_by=Created_Time&sort_order=desc&per_page=1";

		$token = ck_zoho_api_integration()->get_access_token();

		$response = wp_remote_get($url, [
			'headers' => [
				'Authorization' => "Zoho-oauthtoken {$token}",
			],
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			error_log('Zoho DialPad log fetch error: ' . $response->get_error_message());
			return null;
		}

		$code = wp_remote_retrieve_response_code($response);
		if ($code !== 200) {
			error_log('Zoho API HTTP error: ' . $code);
			error_log(wp_remote_retrieve_body($response));
			return null;
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);

		if (empty($data['data']) || !is_array($data['data'])) {
			return null;
		}

		return $data['data'][0];
	}

	private function get_contact_from_zoho($contact_id)
	{
		if (!$contact_id)
			return null;

		$url = "https://www.zohoapis.com/crm/v2/Contacts/{$contact_id}";
		$token = ck_zoho_api_integration()->get_access_token(); // however you're storing/retrieving it

		$response = wp_remote_get($url, [
			'headers' => [
				'Authorization' => "Zoho-oauthtoken {$token}",
			],
			'timeout' => 30,
		]);

		$data = json_decode(wp_remote_retrieve_body($response), true);

		if (is_wp_error($response)) {
			error_log('Zoho contact fetch error: ' . $response->get_error_message());
			return null;
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		return $data['data'][0] ?? null;
	}


	function store_array_with_order_id($order_id, $new_data)
	{
		// Option name in the wp_options table
		$option_name = 'custom_order_data_array';

		// Get existing data
		$existing_data = get_option($option_name, []);

		// Ensure it's an array
		if (!is_array($existing_data)) {
			$existing_data = [];
		}

		// Add new data under the order ID
		if (!isset($existing_data[$order_id])) {
			$existing_data[$order_id] = [];
		}

		// Merge new data with existing data for that order
		$existing_data[$order_id] = array_merge($existing_data[$order_id], $new_data);

		// Save back to the database
		update_option($option_name, $existing_data);
	}


	function get_state_abbreviation($state_name)
	{
		$states = [
			'Alabama' => 'AL',
			'Alaska' => 'AK',
			'Arizona' => 'AZ',
			'Arkansas' => 'AR',
			'California' => 'CA',
			'Colorado' => 'CO',
			'Connecticut' => 'CT',
			'Delaware' => 'DE',
			'Florida' => 'FL',
			'Georgia' => 'GA',
			'Hawaii' => 'HI',
			'Idaho' => 'ID',
			'Illinois' => 'IL',
			'Indiana' => 'IN',
			'Iowa' => 'IA',
			'Kansas' => 'KS',
			'Kentucky' => 'KY',
			'Louisiana' => 'LA',
			'Maine' => 'ME',
			'Maryland' => 'MD',
			'Massachusetts' => 'MA',
			'Michigan' => 'MI',
			'Minnesota' => 'MN',
			'Mississippi' => 'MS',
			'Missouri' => 'MO',
			'Montana' => 'MT',
			'Nebraska' => 'NE',
			'Nevada' => 'NV',
			'New Hampshire' => 'NH',
			'New Jersey' => 'NJ',
			'New Mexico' => 'NM',
			'New York' => 'NY',
			'North Carolina' => 'NC',
			'North Dakota' => 'ND',
			'Ohio' => 'OH',
			'Oklahoma' => 'OK',
			'Oregon' => 'OR',
			'Pennsylvania' => 'PA',
			'Rhode Island' => 'RI',
			'South Carolina' => 'SC',
			'South Dakota' => 'SD',
			'Tennessee' => 'TN',
			'Texas' => 'TX',
			'Utah' => 'UT',
			'Vermont' => 'VT',
			'Virginia' => 'VA',
			'Washington' => 'WA',
			'West Virginia' => 'WV',
			'Wisconsin' => 'WI',
			'Wyoming' => 'WY'
		];
		$normalized = ucwords(strtolower(trim($state_name)));
		return $states[$normalized] ?? $state_name;
	}

	function add_regenerate_thumbnails_ajax_page()
	{
		add_submenu_page(
			'tools.php',                                // Parent menu (Tools)
			'Regenerate Thumbnails by Category',        // Page title
			'Regenerate Thumbnails (AJAX)',             // Menu title
			'manage_options',                           // Capability
			'regenerate-thumbnails-ajax',               // Menu slug
			[$this, 'render_regenerate_thumbnails_ajax_page']    // Callback function
		);
	}
	function render_regenerate_thumbnails_ajax_page()
	{
		// Fetch product categories
		$categories = get_terms([
			'taxonomy' => 'product_cat',
			'hide_empty' => true,
			'order' => 'ASC',
			'orderby' => 'name',
			'parent' => 0,
		]);
?>
		<div class="wrap">
			<h1>Regenerate Thumbnails by Category</h1>
			<p>Select a category and click "Regenerate Thumbnails" to start processing products in that category.</p>
			<select id="product-category">
				<option value="">Select Category</option>
				<?php foreach ($categories as $category): ?>
					<option value="<?php echo esc_attr($category->term_id); ?>">
						<?php echo esc_html($category->name); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button id="start-regeneration" class="button button-primary">Regenerate Thumbnails</button>
			<div id="progress-status" style="margin-top: 20px;">
				<p>Status: <span id="status-text">Idle</span></p>
				<p>Processed: <span id="processed-count">0</span></p>
			</div>
			<script>
				(function($) {
					let isProcessing = false;
					let offset = 0;
					const batchSize = 20;
					$('#start-regeneration').on('click', function() {
						if (isProcessing) return;
						const categoryId = $('#product-category').val();
						if (!categoryId) {
							alert('Please select a category.');
							return;
						}
						isProcessing = true;
						offset = 0;
						$('#status-text').text('Processing...');
						$('#processed-count').text('0');

						function processBatch() {
							$.ajax({
								url: ajaxurl,
								method: 'POST',
								data: {
									action: 'regenerate_thumbnails_by_category',
									category_id: categoryId,
									offset: offset,
									batch_size: batchSize,
								},
								success: function(response) {
									if (response.success) {
										offset += batchSize;
										$('#processed-count').text(offset);
										if (response.data.has_more) {
											processBatch(); // Trigger next batch
										} else {
											$('#status-text').text('Completed!');
											isProcessing = false;
										}
									} else {
										$('#status-text').text('Error: ' + response.data.message);
										isProcessing = false;
									}
								},
								error: function() {
									$('#status-text').text('An unexpected error occurred.');
									isProcessing = false;
								}
							});
						}
						processBatch();
					});
				})(jQuery);
			</script>
		</div>
<?php
	}
	function handle_regenerate_thumbnails_by_category()
	{
		// Get AJAX parameters
		$category_id = intval($_POST['category_id']);
		$offset = intval($_POST['offset']);
		$batch_size = intval($_POST['batch_size']);
		if (!$category_id || !$batch_size) {
			wp_send_json_error(['message' => 'Invalid parameters.']);
		}
		// Query products in the selected category
		$args = [
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => $batch_size,
			'offset' => $offset,
			'tax_query' => [
				[
					'taxonomy' => 'product_cat',
					'field' => 'term_id',
					'terms' => $category_id,
				],
			],
		];
		$products = new WP_Query($args);
		if ($products->have_posts()) {
			while ($products->have_posts()) {
				$products->the_post();
				$product_id = get_the_ID();
				// Collect product images
				$attachment_ids = [];
				$featured_image_id = get_post_thumbnail_id($product_id);
				if ($featured_image_id) {
					$attachment_ids[] = $featured_image_id;
				}
				$gallery_images = get_post_meta($product_id, '_product_image_gallery', true);
				if ($gallery_images) {
					$attachment_ids = array_merge($attachment_ids, explode(',', $gallery_images));
				}
				// Regenerate thumbnails for each image
				foreach ($attachment_ids as $attachment_id) {
					$file_path = get_attached_file($attachment_id);
					$metadata = wp_generate_attachment_metadata($attachment_id, $file_path);
					if (!is_wp_error($metadata)) {
						wp_update_attachment_metadata($attachment_id, $metadata);
					}
				}
			}
			wp_reset_postdata();
			// Check if there are more products to process
			$total_products = $products->found_posts;
			$has_more = ($offset + $batch_size < $total_products);
			wp_send_json_success(['has_more' => $has_more]);
		} else {
			wp_send_json_error(['message' => 'No products found for this category.']);
		}
	}

	// Add a "Regenerate Thumbnails" button in the product edit screen
	function add_regenerate_thumbnails_button()
	{
		global $post;
		if ($post->post_type === 'product') {
			$url = add_query_arg(
				[
					'regenerate_thumbnails' => 1,
					'post_id' => $post->ID,
				],
				admin_url()
			);
			echo '<div class="misc-pub-section">
					<a href="' . esc_url($url) . '" class="button button-primary">Regenerate Thumbnails</a>
				</div>';
		}
	}
	// Regenerate thumbnails for the product's images
	function handle_regenerate_thumbnails_request()
	{
		if (isset($_GET['regenerate_thumbnails']) && isset($_GET['post_id'])) {
			$product_id = intval($_GET['post_id']);
			if (get_post_type($product_id) === 'product') {
				// Get the product's featured image and gallery images
				$attachment_ids = [];
				$featured_image_id = get_post_thumbnail_id($product_id);
				if ($featured_image_id) {
					$attachment_ids[] = $featured_image_id;
				}
				$gallery_images = get_post_meta($product_id, '_product_image_gallery', true);
				if ($gallery_images) {
					$attachment_ids = array_merge($attachment_ids, explode(',', $gallery_images));
				}
				// Regenerate thumbnails for each attachment
				foreach ($attachment_ids as $attachment_id) {
					$file_path = get_attached_file($attachment_id);
					$metadata = wp_generate_attachment_metadata($attachment_id, $file_path);
					if (!is_wp_error($metadata)) {
						wp_update_attachment_metadata($attachment_id, $metadata);
					}
				}
				// Redirect back to the edit product screen with a success message
				wp_redirect(add_query_arg(['regenerate_success' => 1], get_edit_post_link($product_id, 'url')));
				exit;
			}
		}
	}
	// Display success message after regeneration
	function show_regenerate_thumbnails_success_notice()
	{
		if (isset($_GET['regenerate_success'])) {
			echo '<div class="notice notice-success is-dismissible">
					<p>Thumbnails regenerated successfully for this product.</p>
				</div>';
		}
	}

	// Get the WooCommerce Category id from the Zoho Category Id.
	function get_or_create_wc_category($zoho_category_id, $category_name)
	{
		// Try to get the category by name
		$existing_category = get_term_by('name', $category_name, 'product_cat');
		if ($existing_category) {
			// If found by name, return the category
			return [
				'id' => $existing_category->term_id,
				'name' => $existing_category->name,
			];
		}
		// If not found by name, try to get the category by Zoho category ID
		$args = array(
			'taxonomy' => 'product_cat',
			'meta_query' => array(
				array(
					'key' => '_zoho_category_id',
					'value' => $zoho_category_id,
					'compare' => '='
				)
			),
			'hide_empty' => false,
		);
		$terms = get_terms($args);
		if (!is_wp_error($terms) && !empty($terms)) {
			$category = $terms[0]; // Get the first matching category
			// Check if the name needs to be updated
			if ($category->name !== $category_name) {
				wp_update_term($category->term_id, 'product_cat', array('name' => $category_name));
			}
			return [
				'id' => $category->term_id,
				'name' => $category_name, // Return the modified or existing name
			];
		}
		// If still not found, create a new category
		$new_category = wp_insert_term($category_name, 'product_cat');
		if (!is_wp_error($new_category)) {
			// Set the Zoho ID in the term meta
			update_term_meta($new_category['term_id'], '_zoho_category_id', $zoho_category_id);
			return [
				'id' => $new_category['term_id'],
				'name' => $category_name,
			];
		}
		return []; // Return an empty array if something goes wrong
	}

	public function add_or_update_item($product_info, $selected_category_id, $source = "Webhook Sync")
	{
		$existing_products_arr = []; // No use here, but we are passing because some function use it somewhere else.
		$item_id = $product_info['item_id'];

		if (is_array($product_info) && $product_info['status']) {
			if (empty($product_info['sku'])) {
				$message = "Item does not contain SKU.";
				$status = "Skipped - $source";
				add_zoho_sync_log($item_id, $message, $product_info, $status);
				return false;
			}

			if (empty($selected_category_id)) {
				$existing_product_id = wc_get_product_id_by_sku($product_info['sku']);
				if ($existing_product_id) {
					// Delete the existing product
					// wp_delete_post($existing_product_id, true);
					wp_trash_post($existing_product_id);

					$message = "Item moved to trash because item does not have any category.";
					$status = "Trashed - $source";
					add_zoho_sync_log($item_id, $message, $product_info, $status);
				} else {

					$message = "Item does not have category on zoho and not found on the website as well.";
					$status = "Skipped - $source";
					add_zoho_sync_log($item_id, $message, $product_info, $status);
				}
				return false;
			}

			// Check the status of the product
			if (isset($product_info['status']) && $product_info['status'] !== 'active') {
				// $inactive_products = get_option('_zoho_inactive_items');
				// $inactive_products[] = array(
				// 	'item_id' => $product_info['item_id'],
				// 	'status' => $product_info['status']
				// );
				// update_option('_zoho_inactive_items', $inactive_products);
				$existing_product_id = wc_get_product_id_by_sku($product_info['sku']);
				if ($existing_product_id) {
					// Delete the existing product
					// wp_delete_post($existing_product_id, true);
					wp_trash_post($existing_product_id);

					$message = "Item moved to trash because item is not active.";
					$status = "Trashed - $source";
					add_zoho_sync_log($item_id, $message, $product_info, $status);
				} else {

					$message = "Item is not active on zoho and not found on the website as well.";
					$status = "Skipped - $source";
					add_zoho_sync_log($item_id, $message, $product_info, $status);
				}
				return false;
			}
			// Check if the SKU already exists
			// $existing_product_id = wc_get_product_id_by_sku($product_info['sku']);
			// if ($existing_product_id) {
			//     // Delete the existing product
			//     wp_delete_post($existing_product_id, true);
			// }
			// Create new product.
			$product = ck_zoho_api_integration()->ck_create_product($item_id, $product_info, $existing_products_arr);
			$product_id = $product->get_id();
			if (isset($product_info['category_name']) && !empty($product_info['category_name'])) {
				// Assign product category.
				ck_zoho_api_integration()->set_product_category($product_id, $product_info['category_name'], $product_info['category_id']);
			}
			// Manage product stock.
			if (isset($product_info['actual_available_for_sale_stock'])) {
				ck_zoho_api_integration()->manage_product_stock($product_id, $product_info['actual_available_for_sale_stock']);
			}
			// Assign brand
			$brand = 'JMA'; //$product_info['brand'];
			$taxonomy_name = 'brand';
			ck_zoho_api_integration()->assign_taxonomy_to_product($product_id, $brand, $taxonomy_name);

			$product_category_name = '';
			// Set category as product attributes.
			if (isset($product_info['category_name']) && !empty($product_info['category_name'])) {
				$product_category_name = $product_info['category_name'];
				$category_attr_name = ck_zoho_api_integration()->get_category_attribute_name($selected_category_id);
				if (!empty($category_attr_name)) {
					// Set category as product attributes.
					ck_zoho_api_integration()->set_category_as_product_attribute($category_attr_name, $product_id, $product_info['category_name']);
				}
			}
			// update all meta for woocommerce product from the zoho item.
			ck_zoho_api_integration()->update_product_meta($product_id, $product_info);
			// Set the product as free shipping as it passes the criteria
			ck_zoho_api_integration()->set_as_free_shipment_if_the_item_is_freeshipping($product_id);
			// Set the product as Freight shipping as it passes the criteria
			ck_zoho_api_integration()->set_as_freight_shipment_if_the_item_is_non_free_ltl($product_id);
			// Set product dimensions.
			if (isset($product_info['package_details']) && !empty($product_info['package_details'])) {
				$dimensions = $product_info['package_details'];
				ck_zoho_api_integration()->set_product_dimensions($product_id, $dimensions);
			}
			$coupler_head_type = '';
			$is_website_title = false;
			if (isset($product_info['custom_fields']) && !empty($product_info['custom_fields'])) {
				foreach ($product_info['custom_fields'] as $custom_field) {


					/**---- This Condition has been disregarded on client demand at 10th Dec 2025 -----**/
					/*
					// update product review.
					if ($custom_field['field_id'] == '5113832000002004092' && $custom_field['value'] == 'Discontinued') {
			
						wp_trash_post($product_id);

						$message = "Item moved to trash because item discontinued.";
						$status = "Trashed - $source";
						add_zoho_sync_log($item_id, $message, $product_info, $status);

						return false;
					}
					*/

					// Set Website title as a product title.
					if ($custom_field['field_id'] == '5113832000000187251') {
						$is_website_title = true;
						$product->set_name($custom_field['value']);
					}

					// Set Rear Pin Size.
					if ($custom_field['field_id'] == '5113832000001416033') {
						$rear_pin_attr_id = ck_zoho_api_integration()->add_product_attribute('Rear Pin Size (mm)', 'Rear Pin Size (mm)');
						ck_zoho_api_integration()->add_terms_to_attribute($rear_pin_attr_id, array($custom_field['value']));
						ck_zoho_api_integration()->assign_attribute_to_product($product_id, $rear_pin_attr_id, array($custom_field['value']));
					}

					// Set Website Subtitle Bullet Points Only.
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
						if (!empty($custom_field['value']) && is_array($custom_field['value'])) {
							if (in_array('Mini Excavator Attachment', $custom_field['value']) && !in_array('Excavator Attachment', $custom_field['value'])) {
								// Add 'Excavator Attachment' to the product in case if there is Mini Excavator, because we need to treat Mini Excavator as Excavator also as per the requirement.
								$custom_field['value'][] = 'Excavator Attachment';
							}
						}
						$coupler_head_type_attr_id = ck_zoho_api_integration()->add_product_attribute('Machine Type', 'Machine Type');
						ck_zoho_api_integration()->add_terms_to_attribute($coupler_head_type_attr_id, array($custom_field['value']));
						ck_zoho_api_integration()->assign_attribute_to_product($product_id, $coupler_head_type_attr_id, $custom_field['value']);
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
							$coupler_head_type_attr_id = ck_zoho_api_integration()->add_product_attribute('Coupler Head Type', 'Coupler Head Type');
							ck_zoho_api_integration()->add_terms_to_attribute($coupler_head_type_attr_id, array($custom_field['value']));
							ck_zoho_api_integration()->assign_attribute_to_product($product_id, $coupler_head_type_attr_id, array($custom_field['value']));
							ck_zoho_api_integration()->assign_the_coupler_type($product_id); // Assign the coupler type attribute on the basis of coupler head type.
						}
						$coupler_head_type = $custom_field['value'];
						$taxonomy_name = 'coupler-head-type';
						ck_zoho_api_integration()->assign_taxonomy_to_product($product_id, $coupler_head_type, $taxonomy_name);
					}

					// Product width as an attribute for Concrete Pulverizers Category.
					if ($custom_field['field_id'] == '5113832000001434484') {
						if (isset($custom_field['value']) && !empty($custom_field['value'])) {
							$product_width_attr_id = ck_zoho_api_integration()->add_product_attribute('Product Width (in)', 'Product Width (in)');
							ck_zoho_api_integration()->add_terms_to_attribute($product_width_attr_id, array($custom_field['value']));
							ck_zoho_api_integration()->assign_attribute_to_product($product_id, $product_width_attr_id, array($custom_field['value']));
						}
					}
				}
			}

			if (!$is_website_title) {
				wp_trash_post($product_id);
				$message = "Item moved to trash because of Website title absence.";
				$status = "Trashed - $source";
				add_zoho_sync_log($item_id, $message, $product_info, $status);
			} else {
				$message = "Item synced successfully.";
				$status = "Success - $source";
				add_zoho_sync_log($item_id, $message, $product_info, $status);
			}

			$fist_to_excluded = [];
			// Add product attributes from zoho.
			ck_zoho_api_integration()->add_product_attibutes_from_zoho($product_id, $product_info, $fist_to_excluded, $coupler_head_type);
			$product_id = $product->save();
			return $product_id;
		} else {
			$message = "Item does not contain status or proper information.";
			$status = "Skipped - $source";
			add_zoho_sync_log($item_id, $message, $product_info, $status);
			return false;
		}
	}



	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles()
	{
		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Zoho_Integration_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Zoho_Integration_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */
		wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/zoho-integration-admin.css', array(), $this->version, 'all');
	}
	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts()
	{
		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Zoho_Integration_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Zoho_Integration_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */
		wp_enqueue_script($this->plugin_name, plugin_dir_url(__FILE__) . 'js/zoho-integration-admin.js', array('jquery'), $this->version, false);
		// subscription box global variable initialization
		wp_localize_script($this->plugin_name, 'ajax_data', array(
			'adminurl' => admin_url() . 'admin-ajax.php',
			'loggedIn' => (is_user_logged_in()) ? 1 : 0,
			'baseUrl' => site_url(),
		));
	}

	/**
	 * Register the API routes
	 */
	public function register_routes()
	{
		register_rest_route($this->namespace, '/update-item/', array(
			'methods' => 'POST',
			'callback' => array($this, 'create_item'),
			'permission_callback' => '__return_true', //array($this, 'check_permissions'),
		));
		register_rest_route($this->namespace, '/update-item-stock/', array(
			'methods' => 'POST',
			'callback' => array($this, 'update_item_stock'),
			'permission_callback' => '__return_true', //array($this, 'check_permissions'),
		));
		register_rest_route($this->namespace, '/update-package/', array(
			'methods' => 'POST',
			'callback' => array($this, 'update_order_item_on_package_update'),
			'permission_callback' => '__return_true', //array($this, 'check_permissions'),
		));

		register_rest_route('zoho-inventory-items/v1', '/delete-item', [
			'methods' => 'DELETE',
			'callback' => [$this, 'delete_item'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('zoho-crm-invoices/v1', '/create-invoice', [
			'methods' => 'POST',
			'callback' => [$this, 'create_pending_order'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('zoho-crm-invoices/v1', '/create-quote', [
			'methods' => 'POST',
			'callback' => [zoho_quotes_object(), 'create_quotes'], // function exists in zoho-quotes/class_zoho_quotes.php
			'permission_callback' => '__return_true',
		]);

		register_rest_route('jma/v1', '/product-by-sku/(?P<sku>[a-zA-Z0-9-_]+)/', [
			'methods' => 'GET',
			'callback' => [$this, 'jma_get_product_by_sku'], // function exists in zoho-quotes/class_zoho_quotes.php
			'permission_callback' => '__return_true',
		]);

		register_rest_route('crm/v1', '/invoices', array(
			'methods'             => 'POST',
			'callback'            => 'handle_crm_invoices_request',
			'permission_callback' => '__return_true',
		));
	}

	function handle_crm_invoices_request($request)
	{
		// Get the raw JSON body from the request
    	$invoice = $request->get_json_params();
		echo '<pre>'; print_r($invoice); echo '</pre>'; exit;
		$wc_order_id = $this->jma_create_wc_order($invoice);
	}

	/**
	 * Retrieve WooCommerce product details by SKU (used by Zoho CRM).
	 *
	 * This API is intended for integration with Zoho CRM to fetch key product pricing information,
	 * including regular price and sale price (used for calculating discounts).
	 *
	 * Route: POST /wp-json/jma/v1/product-by-sku/
	 * Expected Body: { "sku": "YOUR_SKU" }
	 *
	 * @param WP_REST_Request $request The REST request containing 'sku'.
	 * @return array|WP_REST_Response Returns minimal product data or error if not found.
	 */
	function jma_get_product_by_sku($request) {
		$sku = sanitize_text_field($request['sku']);

		$product_id = wc_get_product_id_by_sku($sku);

		if (!$product_id) {
			return new WP_REST_Response([
				'success' => false,
				'message' => 'Product not found for SKU: ' . $sku
			], 404);
		}

		$product = wc_get_product($product_id);

		return [
			'success' => true,
			'product' => [
				'id'             => $product->get_id(),
				'sku'            => $product->get_sku(),
				'title'          => $product->get_name(),
				'regular_price'  => $product->get_regular_price(),
				'sale_price'     => $product->get_sale_price(),
			],
		];
	}

	/*********************** Update order item on package update (start) *************************/
	public function update_order_item_on_package_update($request)
	{
		$shipmentorder = $request->get_json_params();

		$is_item_picked_up = false;
		if ($shipmentorder['shipmentorder']['custom_field_hash']['cf_pickup'] == 'true' || $shipmentorder['carrier'] == 'Pick Up') {
			$is_item_picked_up = true;
		}

		if (isset($shipmentorder['shipmentorder']['packages']) && !empty($shipmentorder['shipmentorder']['packages']) && $shipmentorder['shipmentorder']['shipment_status'] == 'shipped') {
			foreach ($shipmentorder['shipmentorder']['packages'] as $package) {
				$package = ck_zoho_inventory_orders_object()->get_zoho_package_by_id($package['package_id']);
				$sales_order_response = ck_zoho_inventory_orders_object()->get_sales_order_detail($package['salesorder_id']);
				if ($sales_order_response['code'] == '0' && $sales_order_response['message'] == 'success') {
					$wc_order_id = $sales_order_response['salesorder']['custom_field_hash']['cf_wc_order_id'];
					if (!empty($wc_order_id)) {
						$order = wc_get_order($wc_order_id);

						// Add logs for the package creation..
						$this->log_package_creation_for_wc_items($wc_order_id, $package);

						$order_meta_log_key = 'shipment_created_per_item';
						update_post_meta($wc_order_id, '_zoho_shipment_order_webhook_response', $shipmentorder);

						foreach ($package['line_items'] as $line_item_id => $line_item) {
							$wc_item = $this->get_order_item_by_so_line_item_id($wc_order_id, $line_item['so_line_item_id']);


							$wc_item_id = $wc_item->get_id();
							$shipment_id = $shipmentorder['shipmentorder']['shipment_id'];
							$message = 'Shipment #' . $shipment_id . ' created successfully for item ' . $wc_item_id;
							ck_zoho_inventory_orders_object()->update_zoho_sync_status($wc_order_id, $order_meta_log_key, 'success', $message, $wc_item_id);

							wc_update_order_item_meta($wc_item_id, '_zoho_shipment_id', $shipmentorder['shipmentorder']['shipment_id']);
							wc_update_order_item_meta($wc_item_id, '_zoho_shipment_number', $shipmentorder['shipmentorder']['shipment_number']);
							wc_update_order_item_meta($wc_item_id, '_zoho_shipmentorder_response', $shipmentorder);

							if ($is_item_picked_up) {
								do_action('jma_order_item_picked_up', $order, $wc_item);
							} else {
								do_action('jma_order_item_shipped', $order, $wc_item);
							}
						}

						/**
						 * ✅ NEW LOGIC BELOW:
						 * Check if ALL items in this WooCommerce order are shipped.
						 * If yes, mark the entire order as COMPLETED.
						 */
						$all_shipped = true;
						foreach ($order->get_items() as $item_id => $item) {
							$shipment_id = wc_get_order_item_meta($item_id, '_zoho_shipment_id', true);
							if (empty($shipment_id)) {
								$all_shipped = false;
								break;
							}
						}

						if ($all_shipped) {
							$order->update_status('completed', 'All items have been shipped from Zoho Inventory.');
							$order->add_order_note('✅ All items shipped. Order automatically marked as completed.');
							do_action('jma_order_fully_shipped', $order);
						}
					} // end if success
				} // end foreach package
			}
		} else {
			error_log('Shipment order Invalid: ' . $shipmentorder['shipmentorder']['shipment_status']);
			return new WP_REST_Response(['error' => 'Invalid data format.'], 200);
		}
		return new WP_REST_Response(['sucess' => 'Successfully triggered to the site.'], 200);
	}


	public function log_package_creation_for_wc_items($wc_order_id, $package)
	{
		$order_meta_log_key_package = 'package_created_per_item';
		foreach ($package['line_items'] as $line_item) {
			$wc_item = $this->get_order_item_by_so_line_item_id($wc_order_id, $line_item['so_line_item_id']);
			if (!$wc_item) continue;

			$wc_item_id = $wc_item->get_id();
			$product_id = $wc_item->get_product_id();
			$zoho_item_id = get_post_meta($product_id, '_zoho_item_id', true);

			// Ensure match between WooCommerce and Zoho line item
			if ($zoho_item_id == $line_item['item_id']) {
				$message = 'Package #' . $package['package_id'] . ' created successfully for item ' . $wc_item_id;
				ck_zoho_inventory_orders_object()->update_zoho_sync_status($wc_order_id, $order_meta_log_key_package, 'success', $message, $wc_item_id);
				wc_update_order_item_meta($wc_item_id, '_zoho_salesorder_package_id', $package['package_id']);
			}
		}
	}


	function get_order_item_by_so_line_item_id($order_id, $so_line_item_id)
	{
		$order = wc_get_order($order_id);
		if (!$order)
			return false;
		foreach ($order->get_items() as $item_id => $item) {
			$meta_so_id = wc_get_order_item_meta($item_id, '_zoho_salesorder_item_id', true);
			if ($meta_so_id == $so_line_item_id) {
				return $item;
			}
		}
		return false;
	}

	/*********************** Update order item on package update (end) ***************************/
	public function create_pending_order($request)
	{
		$invoice_response = $request->get_json_params();
		$invoice_id = $invoice_response['invoice_id'];
		$invoice = $this->get_zoho_crm_invoice_by_id($invoice_id);
		if (!$invoice['error']) {
			$invoice_detail = $invoice['invoice_detail'];
			$wc_order_id = $this->jma_create_wc_order($invoice_detail);
			return new WP_REST_Response(["Website Order Number #$wc_order_id"], 200);
		} else {
			return new WP_REST_Response([$invoice['message']], 400);
		}
	}

	/**
	 * Check if the user has the right permissions
	 */
	public function check_permissions()
	{
		return current_user_can('manage_woocommerce');
	}

	public function update_item_stock($request)
	{
		$params = $request->get_json_params();

		if (
			!isset($params['inventory_adjustment']['inventory_adjustment_id']) ||
			!isset($params['inventory_adjustment']['line_items']) ||
			!is_array($params['inventory_adjustment']['line_items'])
		) {
			return new WP_REST_Response(['error' => 'Invalid data format.'], 400);
		}
		$adjustment_id = sanitize_text_field($params['inventory_adjustment']['inventory_adjustment_id']);
		$response = [];
		foreach ($params['inventory_adjustment']['line_items'] as $item) {
			if (!isset($item['sku']) || !isset($item['quantity_adjusted'])) {
				$response[] = ['status' => 'error', 'message' => 'SKU or quantity_adjusted missing.'];
				continue;
			}

			$sku = sanitize_text_field($item['sku']);
			$quantity_adjusted = intval($item['quantity_adjusted']);
			$product_id = wc_get_product_id_by_sku($sku);
			if (!$product_id) {
				$response[] = ['sku' => $sku, 'status' => 'error', 'message' => 'Product not found.'];
				continue;
			}

			$item_full_detail = ck_zoho_api_integration()->ck_get_the_item_detail($item['item_id']); //5113832000000216019
			$new_stock = $item_full_detail['detail']['actual_available_for_sale_stock'] ?? 0;

			$product = wc_get_product($product_id);
			if (!$product->managing_stock()) {
				$product->set_manage_stock(true);
			}

			$current_stock = $product->get_stock_quantity();

			// Unique meta key per adjustment
			$meta_key = '_zoho_adjustment_' . $adjustment_id;

			$product->set_stock_quantity($new_stock);
			$product->save();

			// Update the applied quantity for this adjustment
			update_post_meta($product_id, $meta_key, $quantity_adjusted);
			$response[] = [
				'sku' => $sku,
				'status' => 'success',
				'old_stock' => $current_stock,
				'new_stock' => $new_stock
			];
		}
		return new WP_REST_Response($response, 200);
	}

	/**
	 * Create a new WooCommerce product
	 */
	public function create_item($request)
	{
		$item_detail = $request->get_json_params();

		if (isset($item_detail['item']) && !empty($item_detail['item'])) {
			// update_option('zoho_webhook_ck', $item_detail);
			$product_info = $item_detail['item'];
			$category = $this->get_or_create_wc_category($product_info['category_id'], $product_info['category_name']);
			$selected_category_id = isset($category['id']) ? $category['id'] : null;
			$product_id = $this->add_or_update_item($product_info, $selected_category_id);

			if ($product_id) {
				return new WP_REST_Response(array('success' => true, 'product_id' => $product_id), 200);
			} else {
				// return new WP_Error('product_creation_failed', 'Could not create product', array('status' => 500));
				return new WP_REST_Response([
					'status' => 'skipped',
					'message' => 'SKU not found. Item skipped.'
				], 200);
			}
		}
	}

	/**
	 * Delete a WooCommerce product based on the SKU from Zoho.
	 */
	public function delete_item($request)
	{
		$item_sku = $request->get_param('item_sku');
		if (empty($item_sku)) {
			return new WP_Error('invalid_data', 'Missing SKU for deletion', ['status' => 400]);
		}
		$product_id = wc_get_product_id_by_sku($item_sku);
		if (!$product_id) {
			return new WP_Error('not_found', 'Product not found', ['status' => 404]);
		}
		wp_trash_post($product_id);
		// return rest_ensure_response(['status' => 'success', 'product_id' => $product_id]);
		return new WP_REST_Response(array('success' => true, 'product_id' => $product_id), 200);
	}
}



function zoho_integration_admin_object()
{
	if (defined('ZOHO_INTEGRATION_VERSION')) {
		$version = ZOHO_INTEGRATION_VERSION;
	} else {
		$version = '1.0.0';
	}
	$plugin_name = 'zoho-integration';

	return Zoho_Integration_Admin::get_instance($plugin_name, $version);
}

zoho_integration_admin_object();
