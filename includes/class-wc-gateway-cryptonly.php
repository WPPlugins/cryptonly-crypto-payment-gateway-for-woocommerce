<?php
/**
 * Cryptonly WooCommerce payment gateway.
 *
 * @package Cryptonly_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_Gateway_Cryptonly class.
 */
class WC_Gateway_Cryptonly extends WC_Payment_Gateway {

	/**
	 * Webhook endpoint URL.
	 *
	 * @var string
	 */
	public $webhook_url;

	/**
	 * API key.
	 *
	 * @var string
	 */
	public $api_key;

	/**
	 * Account ID.
	 *
	 * @var string
	 */
	public $account_id;

	/**
	 * Webhook signing secret.
	 *
	 * @var string
	 */
	public $webhook_secret;

	/**
	 * Sandbox mode flag.
	 *
	 * @var bool
	 */
	public $sandbox;

	/**
	 * Order ID prefix.
	 *
	 * @var string
	 */
	public $order_id_prefix;

	/**
	 * Simple total compatibility mode.
	 *
	 * @var bool
	 */
	public $simple_total;

	/**
	 * Debug logging flag.
	 *
	 * @var bool
	 */
	public $debug_log;

	/**
	 * Checkout / thank-you / email instructions.
	 *
	 * @var string
	 */
	public $instructions;

	/**
	 * Resume payment button label (thank-you, order details, emails).
	 *
	 * @var string
	 */
	public $resume_payment_button_label;

	/**
	 * Optional public HTTPS base URL for Cryptonly webhook/return URLs.
	 *
	 * @var string
	 */
	public $public_site_url;

	/**
	 * WC Logger.
	 *
	 * @var WC_Logger
	 */
	private $logger;

	/**
	 * API client.
	 *
	 * @var Cryptonly_Api_Client|null
	 */
	private $api_client;

	/**
	 * Webhook handler.
	 *
	 * @var Cryptonly_Webhook|null
	 */
	private $webhook_handler;

	/**
	 * Terminal Cryptonly invoice statuses.
	 *
	 * @var string[]
	 */
	private $terminal_statuses = array(
		'paid',
		'partially_paid',
		'overpaid',
		'expired',
		'cancelled',
		'failed',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'cryptonly';
		$this->icon                = apply_filters(
			'cryptonly_wc_gateway_icon',
			CRYPTONLY_WC_PLUGIN_URL . 'assets/img/cryptonly.png'
		);
		$this->has_fields          = false;
		$this->method_title        = __( 'Cryptonly', 'cryptonly-crypto-payment-gateway-for-woocommerce' );
		$this->method_description  = __( 'Accept Bitcoin, Ethereum, USDT and other cryptocurrencies in WooCommerce using Cryptonly Crypto Payment Gateway', 'cryptonly-crypto-payment-gateway-for-woocommerce' );
		$this->supports            = array( 'products' );
		$this->logger              = wc_get_logger();

		$this->init_form_fields();
		$this->init_settings();

		$this->title            = $this->get_option( 'title' );
		$this->description      = $this->get_option( 'description' );
		$this->instructions     = $this->get_option( 'instructions', $this->description );
		$this->resume_payment_button_label = $this->get_option(
			'resume_payment_button_label',
			__( 'Complete payment', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
		);
		$this->api_key          = $this->get_option( 'api_key' );
		$this->account_id       = $this->get_option( 'account_id' );
		$this->webhook_secret   = $this->get_option( 'webhook_secret' );
		$this->public_site_url  = $this->get_option( 'public_site_url', '' );
		$this->sandbox          = 'yes' === $this->get_option( 'sandbox' );
		$this->order_id_prefix  = $this->get_option( 'order_id_prefix', 'WC-' );
		$this->simple_total     = 'yes' === $this->get_option( 'simple_total' );
		$this->debug_log        = 'yes' === $this->get_option( 'debug_log' );
		$this->enabled          = $this->get_option( 'enabled' );
		$this->webhook_url      = $this->get_webhook_url();

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_order_details_before_order_table', array( $this, 'order_details_resume_payment_link' ), 9 );
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 3 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'maybe_cancel_cryptonly_invoice' ) );

		if ( is_admin() ) {
			add_action( 'admin_notices', array( $this, 'maybe_render_currency_notice' ) );
		}

		if ( ! $this->is_valid_for_use() ) {
			$this->enabled = 'no';
		}
	}

	/**
	 * Initialise settings form fields.
	 */
	public function init_form_fields() {
		require_once CRYPTONLY_WC_PLUGIN_DIR . 'includes/settings-fields.php';
	}

	/**
	 * Check gateway availability.
	 *
	 * Credentials-only check. The supported-currency check is intentionally not
	 * performed here to avoid a blocking remote request during gateway
	 * construction (which runs on most front-end and admin requests).
	 *
	 * @return bool
	 */
	public function is_valid_for_use() {
		return ! empty( $this->api_key ) && ! empty( $this->account_id ) && ! empty( $this->webhook_secret );
	}

	/**
	 * Render an admin notice when the store currency is not supported by Cryptonly.
	 *
	 * Only runs on the gateway settings screen so the remote lookup never
	 * affects front-end checkout performance.
	 */
	public function maybe_render_currency_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! $this->is_valid_for_use() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_settings_screen = $screen && 'woocommerce_page_wc-settings' === $screen->id;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$section = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

		if ( ! $is_settings_screen || 'cryptonly' !== $section ) {
			return;
		}

		$supported = $this->get_supported_fiat_currencies();

		if ( is_wp_error( $supported ) || empty( $supported ) ) {
			return;
		}

		$store_currency = get_woocommerce_currency();

		foreach ( $supported as $currency ) {
			$code = is_array( $currency ) && isset( $currency['code'] ) ? $currency['code'] : $currency;
			if ( strtoupper( (string) $code ) === strtoupper( $store_currency ) ) {
				return;
			}
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: store currency code */
					__( 'Cryptonly does not list your store currency (%s) as a supported fiat currency. Invoices may be rejected at checkout.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
					$store_currency
				)
			)
		);
	}

	/**
	 * Get supported fiat currencies (cached).
	 *
	 * @return array|WP_Error
	 */
	private function get_supported_fiat_currencies() {
		$cache_key = 'cryptonly_wc_fiat_' . md5( $this->api_key . ( $this->sandbox ? 'sandbox' : 'prod' ) );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$client = $this->get_api_client();
		if ( ! $client ) {
			return new WP_Error( 'cryptonly_missing_credentials', 'Missing API credentials.' );
		}

		$result = $client->list_fiat_currencies();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$currencies = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : $result;

		if ( ! is_array( $currencies ) ) {
			$currencies = array();
		}

		set_transient( $cache_key, $currencies, HOUR_IN_SECONDS );

		return $currencies;
	}

	/**
	 * Validate order ID prefix.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Field value.
	 * @return mixed
	 */
	public function validate_order_id_prefix_field( $key, $value ) {
		if ( isset( $value ) && preg_match( '/\d$/', (string) $value ) ) {
			WC_Admin_Settings::add_error(
				esc_html__( 'Order ID prefix must not end with a digit.', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
			);

			return $this->get_option( 'order_id_prefix', 'WC-' );
		}

		return $value;
	}

	/**
	 * Validate optional public site URL override.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Field value.
	 * @return mixed
	 */
	public function validate_public_site_url_field( $key, $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		if ( ! $this->is_valid_cryptonly_url( $value ) ) {
			WC_Admin_Settings::add_error(
				esc_html__(
					'Public site URL must be a valid HTTPS URL with a public domain.',
					'cryptonly-crypto-payment-gateway-for-woocommerce'
				)
			);

			return $this->get_option( 'public_site_url', '' );
		}

		return $value;
	}

	/**
	 * Whether a URL satisfies Cryptonly merchant API rules (HTTPS + TLD).
	 *
	 * @param string $url URL to validate.
	 * @return bool
	 */
	public function is_valid_cryptonly_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return false;
		}

		$parts = wp_parse_url( $url );

		if ( false === $parts || empty( $parts['host'] ) ) {
			return false;
		}

		if ( empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}

		$host = strtolower( $parts['host'] );

		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return false;
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		if ( ! preg_match( '/\.[a-z]{2,}$/i', $host ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether a Cryptonly hosted payment page URL is from an allowed host.
	 *
	 * @param string $url Payment page URL.
	 * @return bool
	 */
	public function is_allowed_payment_page_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return false;
		}

		$parts = wp_parse_url( $url );

		if ( false === $parts || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}

		if ( 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}

		$host = strtolower( $parts['host'] );

		/**
		 * Allowed host suffixes for Cryptonly hosted payment pages.
		 *
		 * @param string[] $suffixes Host suffixes (e.g. cryptonly.net).
		 */
		$allowed_suffixes = apply_filters(
			'cryptonly_allowed_payment_page_host_suffixes',
			array( 'cryptonly.net' )
		);

		foreach ( $allowed_suffixes as $suffix ) {
			$suffix = strtolower( (string) $suffix );

			if ( '' === $suffix ) {
				continue;
			}

			if ( $host === $suffix ) {
				return true;
			}

			$suffix_with_dot = '.' . $suffix;
			$suffix_length   = strlen( $suffix_with_dot );

			if ( strlen( $host ) > $suffix_length && substr( $host, -$suffix_length ) === $suffix_with_dot ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Base URL used for Cryptonly webhook and return URLs.
	 *
	 * @return string
	 */
	public function get_public_base_url() {
		$override = trim( (string) $this->get_option( 'public_site_url', '' ) );

		if ( '' !== $override ) {
			return untrailingslashit( $override );
		}

		return untrailingslashit( home_url() );
	}

	/**
	 * Webhook URL sent on invoice create.
	 *
	 * @return string
	 */
	public function get_webhook_url() {
		return add_query_arg(
			'wc-api',
			'WC_Gateway_Cryptonly',
			trailingslashit( $this->get_public_base_url() )
		);
	}

	/**
	 * Rewrite a store URL onto the configured public base when it differs from home_url().
	 *
	 * @param string $url Absolute store URL.
	 * @return string
	 */
	public function rewrite_url_with_public_base( $url ) {
		$url         = (string) $url;
		$public_base = $this->get_public_base_url();
		$site_base   = untrailingslashit( home_url() );

		if ( $public_base === $site_base ) {
			return $url;
		}

		if ( 0 === strpos( $url, $site_base ) ) {
			return $public_base . substr( $url, strlen( $site_base ) );
		}

		$path  = wp_parse_url( $url, PHP_URL_PATH );
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		$out   = $public_base . ( $path ? $path : '' );

		if ( $query ) {
			$out .= '?' . $query;
		}

		return $out;
	}

	/**
	 * Return URL for Cryptonly invoice create (`created` / `cancelled` / `expired` CTA).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function get_return_url_for_invoice( WC_Order $order ) {
		return $this->rewrite_url_with_public_base( $this->get_return_url( $order ) );
	}

	/**
	 * Success URL for Cryptonly invoice create (`paid` / `overpaid` CTA).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function get_success_url_for_invoice( WC_Order $order ) {
		return $this->rewrite_url_with_public_base( $this->get_return_url( $order ) );
	}

	/**
	 * Failed URL for Cryptonly invoice create (`failed` / `suspended` / `partially_paid` CTA).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function get_failed_url_for_invoice( WC_Order $order ) {
		return $this->rewrite_url_with_public_base( $order->get_checkout_payment_url() );
	}

	/**
	 * Validate webhook and merchant return URLs before invoice create.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	private function validate_invoice_urls( WC_Order $order ) {
		$webhook_url = $this->get_webhook_url();
		$return_url  = $this->get_return_url_for_invoice( $order );
		$success_url = $this->get_success_url_for_invoice( $order );
		$failed_url  = $this->get_failed_url_for_invoice( $order );

		if (
			$this->is_valid_cryptonly_url( $webhook_url )
			&& $this->is_valid_cryptonly_url( $return_url )
			&& $this->is_valid_cryptonly_url( $success_url )
			&& $this->is_valid_cryptonly_url( $failed_url )
		) {
			return true;
		}

		return new WP_Error(
			'cryptonly_invalid_urls',
			__(
				'Cryptonly requires public HTTPS URLs for webhooks and return links. Set Public site URL to your public HTTPS domain, or update the WordPress site URL.',
				'cryptonly-crypto-payment-gateway-for-woocommerce'
			)
		);
	}

	/**
	 * Get webhook signing secret.
	 *
	 * @return string
	 */
	public function get_webhook_secret() {
		return (string) $this->webhook_secret;
	}

	/**
	 * Get API client instance.
	 *
	 * @return Cryptonly_Api_Client|null
	 */
	private function get_api_client() {
		if ( empty( $this->api_key ) ) {
			return null;
		}

		if ( null === $this->api_client ) {
			$this->api_client = new Cryptonly_Api_Client(
				$this->api_key,
				$this->sandbox,
				$this->debug_log,
				$this->logger
			);
		}

		return $this->api_client;
	}

	/**
	 * Get webhook handler.
	 *
	 * @return Cryptonly_Webhook
	 */
	private function get_webhook_handler() {
		if ( null === $this->webhook_handler ) {
			$this->webhook_handler = new Cryptonly_Webhook( $this );
		}

		return $this->webhook_handler;
	}

	/**
	 * Process payment and redirect to Cryptonly hosted page.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wc_add_notice( __( 'Order not found.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$client = $this->get_api_client();

		if ( ! $client ) {
			wc_add_notice( __( 'Cryptonly is not configured.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$external_order_id = $this->build_external_order_id( $order );
		$stored_url        = $order->get_meta( '_cryptonly_payment_page_url' );
		$stored_status     = $order->get_meta( '_cryptonly_invoice_status' );

		if ( $stored_url && $this->invoice_allows_payment( $stored_status ) ) {
			return $this->redirect_to_payment_page( $order, $stored_url );
		}

		if ( ! $this->is_store_currency_supported() ) {
			return array( 'result' => 'failure' );
		}

		$url_validation = $this->validate_invoice_urls( $order );
		if ( is_wp_error( $url_validation ) ) {
			wc_add_notice( $url_validation->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		$payload = $this->build_invoice_payload( $order, $external_order_id );
		$payload = apply_filters( 'cryptonly_invoice_create_args', $payload, $order, $this );

		$result = $client->create_invoice( $payload );

		if ( is_wp_error( $result ) ) {
			$error_data = $result->get_error_data();
			$status     = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 0;

			if ( 409 === $status ) {
				return $this->handle_existing_invoice( $order, $external_order_id, $stored_url );
			}

			$this->log( 'Invoice create failed: ' . $result->get_error_message(), 'error' );
			wc_add_notice(
				__( 'Unable to start Cryptonly payment. Please try again or choose another payment method.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}

		if ( empty( $result['paymentPageUrl'] ) ) {
			$this->log( 'Invoice create response missing paymentPageUrl', 'error' );
			wc_add_notice(
				__( 'Unable to start Cryptonly payment. Please try again.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}

		$this->persist_invoice_meta( $order, $result, $external_order_id );

		return $this->redirect_to_payment_page( $order, $result['paymentPageUrl'] );
	}

	/**
	 * Handle duplicate orderId (409) by reusing existing invoice when possible.
	 *
	 * @param WC_Order $order             Order.
	 * @param string   $external_order_id External order id.
	 * @param string   $stored_url        Stored payment page URL.
	 * @return array
	 */
	private function handle_existing_invoice( WC_Order $order, $external_order_id, $stored_url ) {
		$client = $this->get_api_client();

		if ( ! $client ) {
			wc_add_notice( __( 'Cryptonly is not configured.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$existing = $client->get_invoice( $this->account_id, $external_order_id );

		if ( is_wp_error( $existing ) ) {
			$this->log( 'Failed to fetch existing invoice: ' . $existing->get_error_message(), 'error' );
			$order->add_order_note(
				__( 'Existing Cryptonly hosted invoice could not be retrieved.', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
			);
			wc_add_notice(
				__( 'A Cryptonly payment link already exists for this order but could not be loaded. Please contact support.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}

		$status = isset( $existing['status'] ) ? $existing['status'] : '';

		$this->persist_invoice_meta( $order, $existing, $external_order_id );

		$url = ! empty( $existing['paymentPageUrl'] ) ? $existing['paymentPageUrl'] : $stored_url;

		if ( $url && $this->invoice_allows_payment( $status ) ) {
			return $this->redirect_to_payment_page( $order, $url );
		}

		if ( $this->is_terminal_status( $status ) ) {
			wc_add_notice(
				__( 'This order already has a finalized Cryptonly hosted invoice.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}

		wc_add_notice(
			__( 'A Cryptonly hosted invoice already exists for this order, but the payment link is unavailable. Please contact support.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			'error'
		);
		return array( 'result' => 'failure' );
	}

	/**
	 * Build invoice create payload from WooCommerce order.
	 *
	 * @param WC_Order $order             Order.
	 * @param string   $external_order_id External order id.
	 * @return array
	 */
	private function build_invoice_payload( WC_Order $order, $external_order_id ) {
		$payload = array(
			'accountId'        => $this->account_id,
			'fiatCurrencyCode' => $order->get_currency(),
			'orderId'          => $external_order_id,
			'number'           => $external_order_id,
			'returnUrl'        => $this->get_return_url_for_invoice( $order ),
			'successUrl'       => $this->get_success_url_for_invoice( $order ),
			'failedUrl'        => $this->get_failed_url_for_invoice( $order ),
			'webhookUrl'       => $this->get_webhook_url(),
			'customPayload'    => cryptonly_wc_json_encode(
				array(
					'wc_order_id' => $order->get_id(),
				)
			),
		);

		$customer_id = $order->get_customer_id();
		if ( $customer_id > 0 ) {
			$payload['customerId'] = (string) $customer_id;
		}

		if ( $this->simple_total ) {
			$payload['amount'] = (float) $order->get_total();
			return $payload;
		}

		$items = $this->build_line_items( $order );

		if ( ! empty( $items ) && $this->line_items_total_matches_order( $order, $items ) ) {
			$payload['items'] = $items;
		} else {
			$payload['amount'] = (float) $order->get_total();
		}

		return $payload;
	}

	/**
	 * Build invoice line items from order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private function build_line_items( WC_Order $order ) {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$quantity = (float) $item->get_quantity();
			if ( $quantity <= 0 ) {
				continue;
			}

			$line_total = (float) $item->get_total();
			$unit_cost  = $quantity > 0 ? round( $line_total / $quantity, 2 ) : $line_total;

			$items[] = array(
				'name'     => $item->get_name(),
				'quantity' => $quantity,
				'cost'     => $unit_cost,
			);
		}

		$shipping_total = (float) $order->get_shipping_total();
		if ( $shipping_total > 0 ) {
			$items[] = array(
				'name'     => __( 'Shipping', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'quantity' => 1,
				'cost'     => $shipping_total,
			);
		}

		$fee_total = 0.0;
		foreach ( $order->get_fees() as $fee ) {
			$fee_total += (float) $fee->get_total();
		}

		if ( $fee_total > 0 ) {
			$items[] = array(
				'name'     => __( 'Fees', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'quantity' => 1,
				'cost'     => round( $fee_total, 2 ),
			);
		}

		$tax_total = (float) $order->get_total_tax();
		if ( $tax_total > 0 ) {
			$items[] = array(
				'name'     => __( 'Tax', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'quantity' => 1,
				'cost'     => $tax_total,
			);
		}

		return $items;
	}

	/**
	 * Check whether line items sum to order total.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $items Line items.
	 * @return bool
	 */
	private function line_items_total_matches_order( WC_Order $order, array $items ) {
		$sum = 0.0;

		foreach ( $items as $item ) {
			$sum += (float) $item['cost'] * (float) $item['quantity'];
		}

		return abs( $sum - (float) $order->get_total() ) < 0.02;
	}

	/**
	 * Persist invoice metadata on the order.
	 *
	 * @param WC_Order $order             Order.
	 * @param array    $invoice           Invoice data.
	 * @param string   $external_order_id External order id.
	 */
	private function persist_invoice_meta( WC_Order $order, array $invoice, $external_order_id ) {
		if ( ! empty( $invoice['id'] ) ) {
			$order->update_meta_data( '_cryptonly_invoice_id', $invoice['id'] );
		}

		$order->update_meta_data( '_cryptonly_order_id', $external_order_id );

		if ( ! empty( $invoice['paymentPageUrl'] ) && $this->is_allowed_payment_page_url( $invoice['paymentPageUrl'] ) ) {
			$order->update_meta_data( '_cryptonly_payment_page_url', $invoice['paymentPageUrl'] );
		}

		if ( ! empty( $invoice['status'] ) ) {
			$order->update_meta_data( '_cryptonly_invoice_status', $invoice['status'] );
		}

		$order->save();
	}

	/**
	 * Redirect customer to payment page and update order status.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $url   Payment page URL.
	 * @return array
	 */
	private function redirect_to_payment_page( WC_Order $order, $url ) {
		if ( ! $this->is_allowed_payment_page_url( $url ) ) {
			$this->log( 'Rejected payment page redirect to disallowed host: ' . $url, 'error' );
			wc_add_notice(
				__( 'Unable to start Cryptonly payment. Please try again or choose another payment method.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				'error'
			);

			return array( 'result' => 'failure' );
		}

		if ( ! in_array( $order->get_status(), array( 'pending', 'on-hold', 'failed' ), true ) ) {
			$order->update_status( 'pending', __( 'Customer redirected to Cryptonly.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ) );
		} else {
			$order->add_order_note( __( 'Customer redirected to Cryptonly.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ) );
		}

		$order->save();

		return array(
			'result'   => 'success',
			'redirect' => esc_url_raw( $url ),
		);
	}

	/**
	 * Build external Cryptonly order id.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function build_external_order_id( WC_Order $order ) {
		return $this->order_id_prefix . $order->get_order_number();
	}

	/**
	 * Find order by external Cryptonly order id.
	 *
	 * @param string $external_order_id External order id.
	 * @return WC_Order|false
	 */
	public function find_order_by_external_id( $external_order_id ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				// Webhook-only lookup; single row, limit 1.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query' => array(
					array(
						'key'   => '_cryptonly_order_id',
						'value' => $external_order_id,
					),
				),
			)
		);

		if ( ! empty( $orders ) ) {
			return $orders[0];
		}

		$prefix = $this->order_id_prefix;

		if ( 0 === strpos( $external_order_id, $prefix ) ) {
			$order_number = substr( $external_order_id, strlen( $prefix ) );
			if ( '' !== $order_number && ctype_digit( $order_number ) ) {
				$order = wc_get_order( (int) $order_number );
				if ( $order && $this->build_external_order_id( $order ) === $external_order_id ) {
					return $order;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a Cryptonly invoice status still allows opening the payment page.
	 *
	 * @param string $invoice_status Cryptonly invoice status.
	 * @return bool
	 */
	public function invoice_allows_payment( $invoice_status ) {
		if ( '' === (string) $invoice_status ) {
			return true;
		}

		return ! $this->is_terminal_status( $invoice_status );
	}

	/**
	 * Whether debug logging is enabled.
	 *
	 * @return bool
	 */
	public function is_debug_log_enabled() {
		return (bool) $this->debug_log;
	}

	/**
	 * Whether the store currency is supported (no checkout notice).
	 *
	 * Fails open when the currency list cannot be loaded.
	 *
	 * @return bool
	 */
	public function is_store_currency_supported_silent() {
		$supported = $this->get_supported_fiat_currencies();

		if ( is_wp_error( $supported ) || empty( $supported ) ) {
			return true;
		}

		$store_currency = get_woocommerce_currency();

		foreach ( $supported as $currency ) {
			$code = is_array( $currency ) && isset( $currency['code'] ) ? $currency['code'] : $currency;
			if ( strtoupper( (string) $code ) === strtoupper( $store_currency ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the store currency is supported by Cryptonly (cached fiat list).
	 *
	 * Fails open when the currency list cannot be loaded.
	 *
	 * @return bool
	 */
	private function is_store_currency_supported() {
		if ( $this->is_store_currency_supported_silent() ) {
			return true;
		}

		$store_currency = get_woocommerce_currency();

		wc_add_notice(
			sprintf(
				/* translators: %s: store currency code */
				__( 'Cryptonly does not support your store currency (%s). Please choose another payment method.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				$store_currency
			),
			'error'
		);

		return false;
	}

	/**
	 * Cancel Cryptonly invoice when a WooCommerce order is cancelled.
	 *
	 * @param int $order_id Order ID.
	 */
	public function maybe_cancel_cryptonly_invoice( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || 'cryptonly' !== $order->get_payment_method() ) {
			return;
		}

		$invoice_status = (string) $order->get_meta( '_cryptonly_invoice_status' );

		if ( '' !== $invoice_status && $this->is_terminal_status( $invoice_status ) ) {
			return;
		}

		$client = $this->get_api_client();

		if ( ! $client ) {
			return;
		}

		$external_order_id = $order->get_meta( '_cryptonly_order_id' );
		$invoice_id        = $order->get_meta( '_cryptonly_invoice_id' );

		if ( empty( $external_order_id ) ) {
			$external_order_id = $this->build_external_order_id( $order );
		}

		if ( empty( $external_order_id ) && empty( $invoice_id ) ) {
			return;
		}

		$result = $client->cancel_invoice(
			$this->account_id,
			$external_order_id ? $external_order_id : null,
			$invoice_id ? $invoice_id : null
		);

		if ( is_wp_error( $result ) ) {
			$this->log( 'Invoice cancel failed: ' . $result->get_error_message(), 'error' );
			$order->add_order_note(
				__( 'Cryptonly invoice could not be cancelled automatically.', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
			);
			$order->save();
			return;
		}

		$order->add_order_note( __( 'Cryptonly invoice cancelled.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ) );
		$order->save();
	}

	/**
	 * Whether invoice status is terminal.
	 *
	 * @param string $status Invoice status.
	 * @return bool
	 */
	private function is_terminal_status( $status ) {
		return in_array( $status, $this->terminal_statuses, true );
	}

	/**
	 * Handle webhook request.
	 */
	public function handle_webhook() {
		$this->get_webhook_handler()->handle();
	}

	/**
	 * Thank-you page output.
	 *
	 * @param int $order_id Order ID.
	 */
	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || ! $this->instructions ) {
			return;
		}

		if ( ! in_array( $order->get_status(), array( 'pending', 'on-hold' ), true ) ) {
			return;
		}

		echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) );
	}

	/**
	 * Show resume-payment button on order details (thank-you and My Account view order).
	 *
	 * @param WC_Order|int $order Order object or ID.
	 */
	public function order_details_resume_payment_link( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return;
		}

		$this->render_resume_payment_link( $order );
	}

	/**
	 * Email instructions and payment link for unpaid orders.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Sent to admin.
	 * @param bool     $plain_text    Plain text email.
	 */
	public function email_instructions( $order, $sent_to_admin, $plain_text = false ) {
		if ( ! $order instanceof WC_Order || $sent_to_admin || 'cryptonly' !== $order->get_payment_method() ) {
			return;
		}

		if ( ! in_array( $order->get_status(), array( 'on-hold', 'pending' ), true ) ) {
			return;
		}

		$payment_url = $this->get_resume_payment_url( $order );

		if ( $payment_url ) {
			$label = $this->get_resume_payment_button_label( $order );

			if ( $plain_text ) {
				echo esc_html( $label ) . ': ' . esc_url( $payment_url ) . PHP_EOL . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				printf(
					'<p class="cryptonly-continue-payment"><a class="button alt cryptonly-resume-payment-button" href="%s">%s</a></p>',
					esc_url( $payment_url ),
					esc_html( $label )
				);
			}
		}

		if ( $this->instructions ) {
			if ( $plain_text ) {
				echo wp_strip_all_tags( wpautop( wptexturize( $this->instructions ) ) ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) . PHP_EOL );
			}
		}
	}

	/**
	 * Whether the customer can open the stored Cryptonly payment page for this order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public function can_resume_payment( WC_Order $order ) {
		if ( 'cryptonly' !== $order->get_payment_method() ) {
			return false;
		}

		if ( ! in_array( $order->get_status(), array( 'pending', 'on-hold', 'failed' ), true ) ) {
			return false;
		}

		$payment_url = $order->get_meta( '_cryptonly_payment_page_url' );

		if ( empty( $payment_url ) ) {
			return false;
		}

		$invoice_status = (string) $order->get_meta( '_cryptonly_invoice_status' );

		if ( ! $this->invoice_allows_payment( $invoice_status ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Stored Cryptonly payment page URL when payment can still be completed.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function get_resume_payment_url( WC_Order $order ) {
		if ( ! $this->can_resume_payment( $order ) ) {
			return '';
		}

		return (string) $order->get_meta( '_cryptonly_payment_page_url' );
	}

	/**
	 * Button label for resuming Cryptonly payment.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function get_resume_payment_button_label( WC_Order $order ) {
		$label = trim( (string) $this->resume_payment_button_label );

		if ( '' === $label ) {
			$label = __( 'Complete payment', 'cryptonly-crypto-payment-gateway-for-woocommerce' );
		}

		return apply_filters( 'cryptonly_resume_payment_button_label', $label, $order );
	}

	/**
	 * Output a resume-payment button linking to the Cryptonly hosted page.
	 *
	 * @param WC_Order $order Order.
	 */
	public function render_resume_payment_link( WC_Order $order ) {
		$payment_url = $this->get_resume_payment_url( $order );

		if ( '' === $payment_url ) {
			return;
		}

		printf(
			'<p class="cryptonly-continue-payment"><a class="button alt cryptonly-resume-payment-button" href="%s">%s</a></p>',
			esc_url( $payment_url ),
			esc_html( $this->get_resume_payment_button_label( $order ) )
		);
	}

	/**
	 * Log a message when debug logging is enabled.
	 *
	 * @param string $message Message.
	 * @param string $level   Log level.
	 */
	public function log( $message, $level = 'debug' ) {
		if ( ! $this->debug_log ) {
			return;
		}

		$this->logger->log( $level, $message, array( 'source' => 'cryptonly' ) );
	}
}
