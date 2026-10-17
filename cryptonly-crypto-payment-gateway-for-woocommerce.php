<?php
/**
 * Plugin Name:       Cryptonly - Crypto Payment Gateway for WooCommerce
 * Plugin URI:        https://cryptonly.net/docs/integration/cms-plugins/woocommerce
 * Description:       Accept Bitcoin, Ethereum, USDT and other cryptocurrencies in WooCommerce using Cryptonly Crypto Payment Gateway
 * Version:           1.2.0
 * Author:            Cryptonly
 * Author URI:        https://cryptonly.net
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cryptonly-crypto-payment-gateway-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.1
 * WC tested up to:   10.9
 *
 * @package Cryptonly_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="error"><p>';
			echo esc_html__(
				'Cryptonly for WooCommerce requires PHP 7.4 or higher.',
				'cryptonly-crypto-payment-gateway-for-woocommerce'
			);
			echo '</p></div>';
		}
	);
	return;
}

/**
 * Recursively normalize floats for stable JSON encoding.
 *
 * @param mixed $data Data to normalize.
 * @return mixed
 */
function cryptonly_wc_normalize_json_floats( $data ) {
	if ( is_array( $data ) ) {
		foreach ( $data as $key => $value ) {
			$data[ $key ] = cryptonly_wc_normalize_json_floats( $value );
		}

		return $data;
	}

	if ( is_float( $data ) ) {
		return (float) sprintf( '%.14G', $data );
	}

	return $data;
}

/**
 * JSON-encode invoice payloads with stable float precision.
 *
 * @param mixed $data Data to encode.
 * @return string|false
 */
function cryptonly_wc_json_encode( $data ) {
	return wp_json_encode( cryptonly_wc_normalize_json_floats( $data ) );
}

define( 'CRYPTONLY_WC_VERSION', '1.2.0' );
define( 'CRYPTONLY_WC_PLUGIN_FILE', __FILE__ );
define( 'CRYPTONLY_WC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRYPTONLY_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

define( 'CRYPTONLY_WC_API_PRODUCTION', 'https://api-merchant.cryptonly.net' );
define( 'CRYPTONLY_WC_API_SANDBOX', 'https://sandbox-api-merchant.cryptonly.net' );

define( 'CRYPTONLY_WC_EVENT_INVOICE_STATUS_CHANGED', 'invoice.statusChanged' );

require_once CRYPTONLY_WC_PLUGIN_DIR . 'includes/class-cryptonly-api-client.php';
require_once CRYPTONLY_WC_PLUGIN_DIR . 'includes/class-cryptonly-webhook.php';

/**
 * Load the gateway class once WooCommerce (and WC_Payment_Gateway) is available.
 *
 * Deferred to plugins_loaded:11 because this plugin can load before WooCommerce,
 * and the gateway extends WC_Payment_Gateway.
 */
function cryptonly_wc_load_gateway_class() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	require_once CRYPTONLY_WC_PLUGIN_DIR . 'includes/class-wc-gateway-cryptonly.php';
}
add_action( 'plugins_loaded', 'cryptonly_wc_load_gateway_class', 11 );

/**
 * Enqueue checkout styles for the payment method icon (classic shortcode checkout).
 */
function cryptonly_wc_enqueue_checkout_styles() {
	$load = false;

	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		$load = true;
	} elseif ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' ) ) {
		$load = true;
	}

	if ( ! $load ) {
		return;
	}

	wp_enqueue_style(
		'cryptonly-wc-checkout',
		CRYPTONLY_WC_PLUGIN_URL . 'assets/css/checkout.css',
		array(),
		CRYPTONLY_WC_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'cryptonly_wc_enqueue_checkout_styles' );

/**
 * Register the gateway with WooCommerce.
 *
 * @param array $gateways Registered gateways.
 * @return array
 */
function cryptonly_wc_add_gateway( $gateways ) {
	$gateways[] = 'WC_Gateway_Cryptonly';
	return $gateways;
}
add_filter( 'woocommerce_payment_gateways', 'cryptonly_wc_add_gateway' );

/**
 * Handle Cryptonly wc-api webhooks without relying on gateway constructor timing.
 *
 * WC_API and WC_Payment_Gateways both run on init:0; if the API handler runs first,
 * the gateway constructor has not registered woocommerce_api_* yet.
 */
add_action( 'woocommerce_api_wc_gateway_cryptonly', 'cryptonly_wc_handle_webhook_request' );

/**
 * Bootstrap webhook handling: force gateway load, then delegate.
 */
function cryptonly_wc_handle_webhook_request() {
	if ( ! function_exists( 'WC' ) ) {
		status_header( 503 );
		exit;
	}

	cryptonly_wc_load_gateway_class();

	$gateways = WC()->payment_gateways()->payment_gateways();

	if ( empty( $gateways['cryptonly'] ) || ! $gateways['cryptonly'] instanceof WC_Gateway_Cryptonly ) {
		status_header( 503 );
		exit;
	}

	$gateways['cryptonly']->handle_webhook();
}

/**
 * Register the WooCommerce Blocks (Cart/Checkout block) integration.
 */
add_action(
	'woocommerce_blocks_loaded',
	static function () {
		if ( ! class_exists( \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class ) ) {
			return;
		}

		require_once CRYPTONLY_WC_PLUGIN_DIR . 'includes/class-cryptonly-blocks-support.php';

		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( $registry ) {
				$registry->register( new Cryptonly_Blocks_Support() );
			}
		);
	}
);

/**
 * Plugin action links.
 *
 * @param array $links Plugin links.
 * @return array
 */
function cryptonly_wc_plugin_links( $links ) {
	$plugin_links = array(
		'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cryptonly' ) ) . '">' .
		esc_html__( 'Configure', 'cryptonly-crypto-payment-gateway-for-woocommerce' ) . '</a>',
	);
	return array_merge( $plugin_links, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'cryptonly_wc_plugin_links' );

/**
 * Declare HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				CRYPTONLY_WC_PLUGIN_FILE,
				true
			);
		}
	}
);
