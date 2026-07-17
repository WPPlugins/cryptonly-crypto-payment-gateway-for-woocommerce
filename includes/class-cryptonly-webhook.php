<?php
/**
 * Cryptonly webhook handler.
 *
 * @package Cryptonly_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles invoice.statusChanged webhooks from Cryptonly.
 */
class Cryptonly_Webhook {

	/**
	 * Gateway instance.
	 *
	 * @var WC_Gateway_Cryptonly
	 */
	private $gateway;

	/**
	 * Constructor.
	 *
	 * @param WC_Gateway_Cryptonly $gateway Gateway instance.
	 */
	public function __construct( WC_Gateway_Cryptonly $gateway ) {
		$this->gateway = $gateway;
	}

	/**
	 * Write a webhook event to WooCommerce logs (always, not gated on debug_log).
	 *
	 * @param string $message Message.
	 * @param string $level   Log level.
	 */
	private function log_webhook( $message, $level = 'info' ) {
		if ( ! $this->gateway->is_debug_log_enabled() ) {
			return;
		}

		wc_get_logger()->log( $level, $message, array( 'source' => 'cryptonly' ) );
	}

	/**
	 * Handle incoming webhook request.
	 */
	public function handle() {
		$this->log_webhook(
			sprintf( 'Webhook received for event %s', CRYPTONLY_WC_EVENT_INVOICE_STATUS_CHANGED ),
			'info'
		);

		$raw_body = file_get_contents( 'php://input' );

		if ( false === $raw_body ) {
			$raw_body = '';
		}

		$signature = $this->get_signature_header();

		$verification = $this->verify_webhook( $raw_body, $signature, $this->gateway->get_webhook_secret() );

		if ( ! $verification['ok'] ) {
			$this->log_webhook(
				sprintf( 'Webhook verification failed: %s', $verification['reason'] ),
				'error'
			);
			status_header( 400 );
			exit;
		}

		$envelope = $verification['envelope'];
		$invoice  = isset( $envelope['data'] ) && is_array( $envelope['data'] ) ? $envelope['data'] : array();

		$order = $this->find_order_for_invoice( $invoice );

		if ( ! $order ) {
			$this->log_webhook(
				sprintf(
					'Webhook received for unknown order (orderId: %s, customPayload: %s, invoiceId: %s)',
					isset( $invoice['orderId'] ) ? $invoice['orderId'] : 'n/a',
					isset( $invoice['customPayload'] ) ? $invoice['customPayload'] : 'n/a',
					isset( $invoice['id'] ) ? $invoice['id'] : 'n/a'
				),
				'warning'
			);
			status_header( 404 );
			exit;
		}

		$this->apply_invoice_status( $order, $invoice );

		status_header( 200 );
		exit;
	}

	/**
	 * Verify webhook signature and event type.
	 *
	 * @param string $raw_body          Raw request body.
	 * @param string $signature_header  x-webhook-signature header value.
	 * @param string $secret            Webhook signing key.
	 * @return array{ok:bool,reason?:string,envelope?:array}
	 */
	public function verify_webhook( $raw_body, $signature_header, $secret ) {
		if ( '' === trim( (string) $signature_header ) ) {
			return array(
				'ok'     => false,
				'reason' => 'missing_signature',
			);
		}

		if ( '' === trim( (string) $secret ) ) {
			return array(
				'ok'     => false,
				'reason' => 'missing_secret',
			);
		}

		$expected = hash_hmac( 'sha256', $raw_body, $secret );

		if ( ! hash_equals( strtolower( $expected ), strtolower( trim( (string) $signature_header ) ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'invalid_signature',
			);
		}

		$parsed = json_decode( $raw_body, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $parsed ) ) {
			return array(
				'ok'     => false,
				'reason' => 'invalid_json',
			);
		}

		if ( ! isset( $parsed['event'] ) || CRYPTONLY_WC_EVENT_INVOICE_STATUS_CHANGED !== $parsed['event'] ) {
			return array(
				'ok'     => false,
				'reason' => 'wrong_event',
			);
		}

		return array(
			'ok'       => true,
			'envelope' => $parsed,
		);
	}

	/**
	 * Read x-webhook-signature header.
	 *
	 * @return string
	 */
	private function get_signature_header() {
		if ( isset( $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ) );
		}

		if ( function_exists( 'getallheaders' ) ) {
			$headers = getallheaders();
			foreach ( $headers as $name => $value ) {
				if ( 'x-webhook-signature' === strtolower( $name ) ) {
					return sanitize_text_field( $value );
				}
			}
		}

		return '';
	}

	/**
	 * Find WooCommerce order for invoice webhook data.
	 *
	 * @param array $invoice Invoice payload from webhook.
	 * @return WC_Order|false
	 */
	private function find_order_for_invoice( array $invoice ) {
		if ( ! empty( $invoice['customPayload'] ) ) {
			$custom = json_decode( $invoice['customPayload'], true );
			if ( is_array( $custom ) && ! empty( $custom['wc_order_id'] ) ) {
				$order = wc_get_order( (int) $custom['wc_order_id'] );
				if ( $order ) {
					return $order;
				}
			}
		}

		if ( ! empty( $invoice['orderId'] ) ) {
			$order = $this->gateway->find_order_by_external_id( $invoice['orderId'] );
			if ( $order ) {
				return $order;
			}
		}

		if ( ! empty( $invoice['id'] ) ) {
			// Webhook-only fallback lookup; single row, limit 1.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			$orders = wc_get_orders(
				array(
					'limit'      => 1,
					'meta_key'   => '_cryptonly_invoice_id',
					'meta_value' => $invoice['id'],
				)
			);

			if ( ! empty( $orders ) ) {
				return $orders[0];
			}
		}

		return false;
	}

	/**
	 * Apply invoice status to WooCommerce order.
	 *
	 * @param WC_Order $order   WooCommerce order.
	 * @param array    $invoice Invoice data from webhook.
	 */
	private function apply_invoice_status( WC_Order $order, array $invoice ) {
		$status = isset( $invoice['status'] ) ? sanitize_text_field( (string) $invoice['status'] ) : '';

		if ( '' === $status ) {
			return;
		}

		$last_status = $order->get_meta( '_cryptonly_last_webhook_status' );

		if ( $last_status === $status ) {
			$this->gateway->log( sprintf( 'Skipping duplicate webhook status %s for order %d', $status, $order->get_id() ) );
			return;
		}

		$order->update_meta_data( '_cryptonly_invoice_id', isset( $invoice['id'] ) ? sanitize_text_field( (string) $invoice['id'] ) : '' );
		$order->update_meta_data( '_cryptonly_invoice_status', $status );
		$order->update_meta_data( '_cryptonly_last_webhook_status', $status );
		$order->update_meta_data( '_cryptonly_last_webhook_at', gmdate( 'c' ) );

		if ( isset( $invoice['orderId'] ) ) {
			$order->update_meta_data( '_cryptonly_order_id', sanitize_text_field( (string) $invoice['orderId'] ) );
		}

		if ( ! empty( $invoice['cryptoCurrencyCode'] ) ) {
			$order->update_meta_data( '_cryptonly_crypto_currency', sanitize_text_field( (string) $invoice['cryptoCurrencyCode'] ) );
		}

		if ( isset( $invoice['cryptoAmountReceived'] ) ) {
			$order->update_meta_data( '_cryptonly_crypto_amount_received', sanitize_text_field( (string) $invoice['cryptoAmountReceived'] ) );
		}

		if ( ! empty( $invoice['txHash'] ) ) {
			$order->update_meta_data( '_cryptonly_tx_hash', sanitize_text_field( (string) $invoice['txHash'] ) );
		}

		$note = $this->build_order_note( $invoice );
		$order->add_order_note( $note );

		$wc_status = $this->map_invoice_status_to_wc( $status );

		if ( null === $wc_status ) {
			$order->save();
			return;
		}

		$payment_received = array( 'paid', 'overpaid', 'partially_paid' );

		// Never let a late / out-of-order non-settling webhook downgrade an
		// order that has already been paid or completed.
		if ( $order->is_paid() && ! in_array( $status, $payment_received, true ) ) {
			$this->gateway->log(
				sprintf(
					'Ignoring "%s" webhook for already-paid order %d to avoid status downgrade.',
					$status,
					$order->get_id()
				)
			);
			$order->save();
			return;
		}

		if ( in_array( $status, array( 'paid', 'overpaid' ), true ) ) {
			if ( ! $this->validate_settled_invoice( $order, $invoice ) ) {
				$order->update_status(
					'on-hold',
					__( 'Cryptonly payment received but amount/currency validation failed. Please review.', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
				);
				$order->save();
				return;
			}

			if ( ! $order->is_paid() ) {
				$order->payment_complete( isset( $invoice['id'] ) ? $invoice['id'] : '' );
			}

			if ( 'completed' !== $order->get_status() ) {
				$order->update_status(
					'completed',
					__( 'Cryptonly payment completed.', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
				);
			}
		} elseif ( 'partially_paid' === $status ) {
			if ( 'on-hold' !== $order->get_status() && 'completed' !== $order->get_status() ) {
				$order->update_status( 'on-hold', __( 'Cryptonly invoice partially paid.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ) );
			}
		} else {
			if ( $order->get_status() !== $wc_status ) {
				$order->update_status( $wc_status, __( 'Cryptonly invoice status updated.', 'cryptonly-crypto-payment-gateway-for-woocommerce' ) );
			}
		}

		$order->save();

		do_action( 'cryptonly_webhook_processed', $order, $invoice, $status );
	}

	/**
	 * Validate settled invoice against order totals.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $invoice Invoice data.
	 * @return bool
	 */
	private function validate_settled_invoice( WC_Order $order, array $invoice ) {
		if ( empty( $invoice['fiatCurrencyCode'] ) || empty( $invoice['amount'] ) ) {
			return true;
		}

		$order_currency = $order->get_currency();
		$order_total    = (float) $order->get_total();
		$invoice_amount = (float) $invoice['amount'];

		if ( strtoupper( $invoice['fiatCurrencyCode'] ) !== strtoupper( $order_currency ) ) {
			$this->gateway->log(
				sprintf(
					'Currency mismatch for order %d: expected %s, got %s',
					$order->get_id(),
					$order_currency,
					$invoice['fiatCurrencyCode']
				),
				'error'
			);
			return false;
		}

		if ( $invoice_amount + 0.0001 < $order_total ) {
			$this->gateway->log(
				sprintf(
					'Amount mismatch for order %d: order total %s, invoice amount %s',
					$order->get_id(),
					$order_total,
					$invoice_amount
				),
				'error'
			);
			return false;
		}

		return true;
	}

	/**
	 * Map Cryptonly invoice status to WooCommerce order status.
	 *
	 * @param string $invoice_status Cryptonly status.
	 * @return string|null WooCommerce status or null to only update meta/notes.
	 */
	private function map_invoice_status_to_wc( $invoice_status ) {
		$map = array(
			'created'         => 'pending',
			'processing'      => 'on-hold',
			'suspended'       => 'on-hold',
			'paid'            => 'completed',
			'overpaid'        => 'completed',
			'partially_paid'  => 'on-hold',
			'expired'         => 'failed',
			'cancelled'       => 'cancelled',
			'failed'          => 'failed',
		);

		$map = apply_filters( 'cryptonly_webhook_order_status_map', $map, $invoice_status );

		return isset( $map[ $invoice_status ] ) ? $map[ $invoice_status ] : null;
	}

	/**
	 * Build an order note from invoice webhook data.
	 *
	 * @param array $invoice Invoice data.
	 * @return string
	 */
	private function build_order_note( array $invoice ) {
		$parts = array(
			sprintf(
				/* translators: %s: invoice status */
				__( 'Cryptonly invoice status: %s', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				isset( $invoice['status'] ) ? sanitize_text_field( (string) $invoice['status'] ) : 'unknown'
			),
		);

		if ( ! empty( $invoice['cryptoCurrencyCode'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: cryptocurrency code */
				__( 'Crypto: %s', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				sanitize_text_field( (string) $invoice['cryptoCurrencyCode'] )
			);
		}

		if ( isset( $invoice['cryptoAmountReceived'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: crypto amount received */
				__( 'Received: %s', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				sanitize_text_field( (string) $invoice['cryptoAmountReceived'] )
			);
		}

		if ( ! empty( $invoice['txHash'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: transaction hash */
				__( 'Tx: %s', 'cryptonly-crypto-payment-gateway-for-woocommerce' ),
				sanitize_text_field( (string) $invoice['txHash'] )
			);
		}

		return implode( ' | ', $parts );
	}
}
