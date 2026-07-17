<?php
/**
 * Cryptonly merchant API client.
 *
 * @package Cryptonly_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for the Cryptonly merchant API.
 */
class Cryptonly_Api_Client {

	/**
	 * Tenant API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Whether debug logging is enabled.
	 *
	 * @var bool
	 */
	private $debug;

	/**
	 * WC logger instance.
	 *
	 * @var WC_Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param string      $api_key  Tenant API key.
	 * @param bool        $sandbox  Use sandbox API host.
	 * @param bool        $debug    Enable debug logging.
	 * @param WC_Logger|null $logger Logger instance.
	 */
	public function __construct( $api_key, $sandbox = false, $debug = false, $logger = null ) {
		$this->api_key  = $api_key;
		$this->base_url = $sandbox ? CRYPTONLY_WC_API_SANDBOX : CRYPTONLY_WC_API_PRODUCTION;
		$this->debug    = (bool) $debug;
		$this->logger   = $logger;
	}

	/**
	 * Create an invoice.
	 *
	 * @param array $payload Invoice create body.
	 * @return array|WP_Error Invoice data including paymentPageUrl.
	 */
	public function create_invoice( array $payload ) {
		return $this->request( 'POST', '/invoice', $payload );
	}

	/**
	 * Get invoice by order id or invoice id.
	 *
	 * @param string      $account_id Account UUID.
	 * @param string|null $order_id   Merchant order id.
	 * @param string|null $invoice_id Invoice UUID.
	 * @return array|WP_Error Invoice data.
	 */
	public function get_invoice( $account_id, $order_id = null, $invoice_id = null ) {
		$query = array( 'accountId' => $account_id );

		if ( $invoice_id ) {
			$query['id'] = $invoice_id;
		}

		if ( $order_id ) {
			$query['orderId'] = $order_id;
		}

		return $this->request( 'GET', '/invoice', null, $query );
	}

	/**
	 * Cancel an invoice.
	 *
	 * @param string      $account_id Account UUID.
	 * @param string|null $order_id   Merchant order id.
	 * @param string|null $invoice_id Invoice UUID.
	 * @return true|WP_Error
	 */
	public function cancel_invoice( $account_id, $order_id = null, $invoice_id = null ) {
		$query = array( 'accountId' => $account_id );

		if ( $invoice_id ) {
			$query['id'] = $invoice_id;
		}

		if ( $order_id ) {
			$query['orderId'] = $order_id;
		}

		$result = $this->request( 'POST', '/invoice/cancel', null, $query, true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * List supported fiat currencies.
	 *
	 * @return array|WP_Error
	 */
	public function list_fiat_currencies() {
		return $this->request( 'GET', '/currencies/fiat' );
	}

	/**
	 * Perform an HTTP request.
	 *
	 * @param string     $method       HTTP method.
	 * @param string     $path         API path.
	 * @param array|null $body         JSON body.
	 * @param array      $query        Query parameters.
	 * @param bool       $empty_response Whether an empty body is valid.
	 * @return array|WP_Error
	 */
	private function request( $method, $path, $body = null, $query = array(), $empty_response = false ) {
		$url = trailingslashit( $this->base_url ) . ltrim( $path, '/' );

		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => $method,
			'timeout' => (int) apply_filters( 'cryptonly_api_request_timeout', 20, $method, $path ),
			'headers' => array(
				'Content-Type'      => 'application/json',
				'x-tenant-api-key'  => $this->api_key,
			),
		);

		if ( null !== $body ) {
			$args['body'] = cryptonly_wc_json_encode( $body );
		}

		$this->log( sprintf( '%s %s', $method, $url ) );

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->log( 'HTTP error: ' . $response->get_error_message(), 'error' );
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );

		if ( $empty_response && ( 204 === $status_code || '' === $raw_body ) ) {
			return array();
		}

		$decoded = json_decode( $raw_body, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error(
				'cryptonly_invalid_json',
				__( 'Invalid response from Cryptonly API.', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
			);
		}

		if ( $status_code >= 400 ) {
			$message = $this->extract_error_message( $decoded, $status_code );
			$this->log( sprintf( 'API error %d: %s', $status_code, $message ), 'error' );

			return new WP_Error(
				'cryptonly_api_error',
				$message,
				array(
					'status'   => $status_code,
					'response' => $decoded,
				)
			);
		}

		if ( isset( $decoded['data'] ) ) {
			return $decoded['data'];
		}

		return $decoded;
	}

	/**
	 * Extract a human-readable error message from an API response.
	 *
	 * @param array|null $decoded    Decoded response.
	 * @param int        $status_code HTTP status.
	 * @return string
	 */
	private function extract_error_message( $decoded, $status_code ) {
		if ( is_array( $decoded ) ) {
			if ( ! empty( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				return $decoded['message'];
			}

			if ( ! empty( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
				return $decoded['error']['message'];
			}
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'Cryptonly API request failed (HTTP %d).', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
			$status_code
		);
	}

	/**
	 * Write to the WooCommerce log.
	 *
	 * @param string $message Log message.
	 * @param string $level   Log level.
	 */
	private function log( $message, $level = 'debug' ) {
		if ( ! $this->debug || ! $this->logger ) {
			return;
		}

		$this->logger->log( $level, $message, array( 'source' => 'cryptonly' ) );
	}
}
