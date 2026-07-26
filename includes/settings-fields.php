<?php
/**
 * Gateway settings form fields.
 *
 * @package Cryptonly_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

$this->form_fields = apply_filters(
	'cryptonly_wc_form_fields',
	array(
		'enabled'          => array(
			'title'   => __( 'Enable/Disable', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'    => 'checkbox',
			'label'   => __( 'Enable Cryptonly payments', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default' => 'no',
		),
		'connection_section' => array(
			'title' => __( 'Connection', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'  => 'title',
		),
		'api_key'          => array(
			'title'       => __( 'API Key', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'password',
			'description' => __( 'Your Cryptonly account API key (Settings → Security → API keys).', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => '',
		),
		'account_id'       => array(
			'title'       => __( 'Account ID', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'Cryptonly account UUID (Accounts → select account → copy icon).', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => '',
		),
		'webhook_secret'   => array(
			'title'       => __( 'Webhook Signing Key', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'password',
			'description' => __( 'Used to verify incoming Cryptonly webhooks (Settings → Security).', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => '',
		),
		'public_site_url'  => array(
			'title'       => __( 'Public site URL', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'Optional public HTTPS base URL used for generated webhook and merchant return URLs (return, success, and failed CTAs). Leave empty on public HTTPS stores; set it when the WordPress site URL is local or private.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'placeholder' => 'https://your-public-domain.example',
			'desc_tip'    => true,
		),
		'webhook_url_info' => array(
			'title'       => __( 'Webhook URL', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'title',
			'description' => sprintf(
				/* translators: %s: webhook endpoint URL */
				__( 'Preview of the webhook URL sent with each Cryptonly invoice. It must be public HTTPS in production: %s', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'<code>' . esc_html( $this->get_webhook_url() ) . '</code>'
			),
		),
		'sandbox'          => array(
			'title'       => __( 'Sandbox Mode', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'checkbox',
			'label'       => __( 'Use Cryptonly sandbox API: https://sandbox-merchant.cryptonly.net', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => 'no',
			'description' => __( 'When enabled, invoice requests use the Cryptonly sandbox API at sandbox-api-merchant.cryptonly.net.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
		),
		'customization_section' => array(
			'title' => __( 'Customization', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'  => 'title',
		),
		'title'            => array(
			'title'       => __( 'Title', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'Payment method name shown at checkout.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => __( 'Pay with Cryptonly', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'desc_tip'    => true,
		),
		'description'      => array(
			'title'       => __( 'Description', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'textarea',
			'description' => __( 'Payment method description shown at checkout.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => __( 'Pay securely with cryptocurrency via Cryptonly.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
		),
		'instructions'     => array(
			'title'       => __( 'Instructions', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'textarea',
			'description' => __( 'Optional text shown with the payment link on the thank-you page and in customer emails for pending or on-hold orders.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => '',
			'desc_tip'    => true,
		),
		'resume_payment_button_label' => array(
			'title'       => __( 'Resume payment button', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'Button text for returning customers to the Cryptonly payment page from the thank-you page, order details, and emails. Leave empty to use the default.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => __( 'Complete payment', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'desc_tip'    => true,
		),
		'advanced_section' => array(
			'title' => __( 'Advanced', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'  => 'title',
		),
		'order_id_prefix'  => array(
			'title'       => __( 'Order ID Prefix', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'Prefix for Cryptonly orderId (e.g. WC-1042). Must not end with a digit. Use a unique prefix per store.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => 'WC-',
			'desc_tip'    => true,
		),
		'simple_total'     => array(
			'title'       => __( 'Compatibility Mode', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'checkbox',
			'label'       => __( 'Send order total only (skip line items)', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => 'no',
			'description' => __( 'If enabled, order items will not be displayed on the Cryptonly checkout page.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
		),
		'debug_log'        => array(
			'title'       => __( 'Debug Log', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'type'        => 'checkbox',
			'label'       => __( 'Log Cryptonly events to WooCommerce → Status → Logs', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'default'     => 'no',
		),
	)
);
