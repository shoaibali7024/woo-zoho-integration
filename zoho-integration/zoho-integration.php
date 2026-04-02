<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://codingkart.com
 * @since             14.0.1
 * @package           Zoho_Integration
 *
 * @wordpress-plugin
 * Plugin Name:       Zoho Integration
 * Plugin URI:        https://codingkart.com
 * Description:       This plugin provides functionality to synchronize zoho products to the woocommerce store.
 * Version:           14.0.1
 * Author:            Codingkart
 * Author URI:        https://codingkart.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       zoho-integration
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'ZOHO_INTEGRATION_VERSION', '14.0.1' );
define( 'CRM_INV_PAID', 'Paid' ); // ZOHO CRM Invoice Status Paid
define( 'CRM_DELAYED_PAYMENT_METHOD', ['Card','Cash','Check','Wire Transfer'] ); // ZOHO CRM Payment Methods that can takes time to be clear

define('ZOHO_CRM_API_BASE_URL', 'https://www.zohoapis.com/crm/v8');
define( 'SANTIAGO_LEON_OWNER_ID', '6171402000003444001' ); // CRM owner ID for Santiago Leon for non-facebook leads
define( 'RUBEN_OWNER_ID', '6171402000009700001' ); // CRM Ruben owner ID in Zoho CRM for Facebook leads

function jma_get_owner_id($source,$fbclid = null){
	$owner_id = SANTIAGO_LEON_OWNER_ID; // Default owner ID
	if (stripos($source, 'facebook') !== false || !empty($fbclid)) {
		$owner_id = RUBEN_OWNER_ID;
	}

	return $owner_id;
}

function jma_get_created_date(){
	$created_date = current_time('c');
	return $created_date;
}

// This function checks if the payment method used for the order is a non-website payment method like Check, Cash, Wire Transfer, etc.
function is_non_website_payment($order_id){
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return false; // Order not found
	}

	$crm_payment_method = $order->get_meta('_zoho_invoice_payment_method', true) ?? '';
	return in_array( $crm_payment_method, CRM_DELAYED_PAYMENT_METHOD );
}


// This function checks if the payment method used for the order is a non-website payment method like Check, Cash, Wire Transfer, etc.
function is_order_paid_after_shipped($order_id){
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return false; // Order not found
	}

	$crm_payment_terms = $order->get_meta('_zoho_invoice_payment_terms', true);
    $crm_invoice_status = $order->get_meta('_zoho_crm_invoice_status', true);

	return ($crm_payment_terms !== 'Before Shipment' && $crm_invoice_status === CRM_INV_PAID);
}

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-zoho-integration-activator.php
 */
function activate_zoho_integration() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-zoho-integration-activator.php';
	Zoho_Integration_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-zoho-integration-deactivator.php
 */
function deactivate_zoho_integration() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-zoho-integration-deactivator.php';
	Zoho_Integration_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_zoho_integration' );
register_deactivation_hook( __FILE__, 'deactivate_zoho_integration' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-zoho-integration.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_zoho_integration() {

	$plugin = new Zoho_Integration();
	$plugin->run();

}
run_zoho_integration();
