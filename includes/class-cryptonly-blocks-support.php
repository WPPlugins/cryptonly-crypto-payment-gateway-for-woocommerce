<?php
/**
 * WooCommerce Blocks (Cart/Checkout block) integration.
 *
 * @package Cryptonly_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registers the Cryptonly gateway with the WooCommerce checkout block.
 */
final class Cryptonly_Blocks_Support extends AbstractPaymentMethodType {

	/**
	 * Payment method name (matches the gateway id).
	 *
	 * @var string
	 */
	protected $name = 'cryptonly';

	/**
	 * Gateway settings.
	 *
	 * @var array
	 */
	private $gateway_settings;

	/**
	 * Initialize settings.
	 */
	public function initialize() {
		$this->gateway_settings = get_option( 'woocommerce_cryptonly_settings', array() );
	}

	/**
	 * Whether the payment method is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		$gateways = WC()->payment_gateways()->payment_gateways();

		if ( isset( $gateways['cryptonly'] ) ) {
			return 'yes' === $gateways['cryptonly']->enabled;
		}

		return ! empty( $this->gateway_settings['enabled'] ) && 'yes' === $this->gateway_settings['enabled'];
	}

	/**
	 * Register and return script handles for the block integration.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		$handle = 'cryptonly-wc-blocks';
		$path   = 'assets/js/blocks.js';
		$asset  = array(
			'dependencies' => array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			'version'      => CRYPTONLY_WC_VERSION,
		);

		wp_register_style(
			'cryptonly-wc-checkout',
			CRYPTONLY_WC_PLUGIN_URL . 'assets/css/checkout.css',
			array(),
			CRYPTONLY_WC_VERSION
		);
		wp_enqueue_style( 'cryptonly-wc-checkout' );

		wp_register_script(
			$handle,
			CRYPTONLY_WC_PLUGIN_URL . $path,
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( $handle, 'cryptonly-crypto-payment-gateway-for-woocommerce', CRYPTONLY_WC_PLUGIN_DIR . 'languages' );
		}

		return array( $handle );
	}

	/**
	 * Data passed to the client script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = isset( $gateways['cryptonly'] ) ? $gateways['cryptonly'] : null;

		$title       = $gateway ? $gateway->get_option( 'title' ) : ( $this->gateway_settings['title'] ?? 'Pay with Cryptonly' );
		$description = $gateway ? $gateway->get_option( 'description' ) : ( $this->gateway_settings['description'] ?? '' );
		$icon        = $gateway ? $gateway->icon : ( CRYPTONLY_WC_PLUGIN_URL . 'assets/img/cryptonly.png' );

		return array(
			'title'              => $title,
			'description'        => $description,
			'icon'               => $icon,
			'currencySupported'  => $gateway ? $gateway->is_store_currency_supported_silent() : true,
			'supports'           => $gateway ? array_filter( $gateway->supports, array( $gateway, 'supports' ) ) : array( 'products' ),
		);
	}
}
