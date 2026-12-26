<?php
/**
 * Not a test. PAY-OUT step 5: fake api.stripe.com (Checkout Sessions), api-m(.sandbox).paypal.com (Orders v2) and
 * (sandbox|payment).zarinpal.com (Payment Gateway v4) for the framework gateways of the Stripe, PayPal and Persia Pay
 * add-ons (stripecheckout, paypalcheckout, zarinpalgate), answering through pre_http_request: nothing leaves the
 * machine and no real key is used (the keys the tests use are assembled from obviously fake parts and only their shape
 * is checked). The answers follow the shapes of each provider's API reference:
 *   Stripe   POST /v1/checkout/sessions (Idempotency-Key: the same key = the same session), GET /v1/checkout/sessions/{id}
 *            (expand payment_intent.latest_charge), GET /v1/balance (401 for a key that is not sk_/rk_ + test|live),
 *            POST /v1/refunds (amount ≤ what is left)            https://docs.stripe.com/api
 *            P2-PAY-B: Checkout mode=subscription (recurring price_data lines, trial_period_days, discounts[0][coupon]:
 *            amount_total = the first invoice), POST /v1/coupons, GET|POST|DELETE /v1/subscriptions/{id}, GET
 *            /v1/invoices?subscription= (expand data.charge), POST /v1/billing_portal/sessions; stripe_pay() completes a
 *            session (and starts its subscription), stripe_renew() adds a renewal invoice
 *   PayPal   POST /v1/oauth2/token (Basic), POST /v2/checkout/orders (PayPal-Request-Id), GET /v2/checkout/orders/{id},
 *            POST …/capture (APPROVED → COMPLETED once; "decline" → 422 INSTRUMENT_DECLINED), POST
 *            /v2/payments/captures/{id}/refund                    https://developer.paypal.com/docs/api/orders/v2/
 *            P2-PAY-B: POST /v1/catalogs/products, POST /v1/billing/plans (billing_cycles, payment_preferences.setup_fee),
 *            POST /v1/billing/subscriptions (APPROVAL_PENDING + approve link), GET …/{id}, GET …/{id}/transactions,
 *            POST …/{id}/cancel; paypal_renew() adds a renewal (COMPLETED or DECLINED)
 *                                                    https://developer.paypal.com/docs/api/subscriptions/v1/
 *   ZarinPal POST /pg/v4/payment/request.json, inquiry.json (IN_BANK, PAID, VERIFIED, FAILED, REVERSED), verify.json
 *            (100, then 101; -50 another amount; -51 not paid)  https://www.zarinpal.com/docs/paymentGateway/
 * A "down" switch answers 503 for one provider.
 *
 * State: the option efb_test_payout_fake (unit tests: the test database's options; the e2e site: wp_options), and on the
 * e2e site a hosted page per provider (REST efb-e2e/v1/payout-checkout?gw=&id=) with Pay / Fail / Cancel buttons that
 * set the fake's state and send the visitor back as the provider does.
 */

class Efb_Test_Payout_Fake {

	const OPTION = 'efb_test_payout_fake';

	public static function register() {
		add_filter( 'pre_http_request', array( __CLASS__, 'http' ), 10, 3 );
	}

	public static function state() {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return $s + array( 'stripe' => array(), 'paypal' => array(), 'zarinpal' => array(), 'idem' => array(), 'down' => array(), 'log' => array(), 'base' => '', 'stripe_sub' => array(), 'stripe_inv' => array(), 'stripe_cpn' => array(), 'no_portal' => 0, 'pp_obj' => array() );
	}

	public static function save( array $s ) { update_option( self::OPTION, $s, false ); }

	public static function reset( array $extra = array() ) { self::save( array_merge( array( 'stripe' => array(), 'paypal' => array(), 'zarinpal' => array(), 'idem' => array(), 'down' => array(), 'log' => array(), 'base' => '' ), $extra ) ); }

	/** Keys of the right shape, assembled here (never a real key). */
	public static function stripe_key( $mode = 'test' ) { return 'sk_' . ( $mode === 'live' ? 'live' : 'test' ) . '_' . str_repeat( 'EfbFake', 4 ); }
	public static function paypal_id() { return 'AEfbFake' . str_repeat( 'Client', 3 ); }
	public static function paypal_secret() { return 'EEfbFake' . str_repeat( 'Secret', 3 ); }
	public static function zarinpal_merchant() { return '00000000-efbf-4ake-8000-' . str_repeat( '0', 12 ); }

	/** Sets a fake payment's state: stripe {status, payment_status, pi_status}, paypal {status, capture, decline}, zarinpal {status, paid_amount}. */
	public static function update( $gw, $id, array $fields ) {
		$s = self::state();
		if ( ! isset( $s[ $gw ][ $id ] ) ) return false;
		foreach ( $fields as $k => $v ) $s[ $gw ][ $id ][ $k ] = $v;
		self::save( $s );
		return true;
	}

	public static function get( $gw, $id ) { $s = self::state(); return isset( $s[ $gw ][ $id ] ) ? $s[ $gw ][ $id ] : null; }

	/** P2-PAY-B: the payer pays a Stripe Checkout session; a subscription session starts its subscription and first invoice. */
	public static function stripe_pay( $id ) {
		$s = self::state();
		if ( ! isset( $s['stripe'][ $id ] ) || $s['stripe'][ $id ]['status'] !== 'open' ) return false; // as at Stripe: an expired session takes no payment
		$c = $s['stripe'][ $id ];
		$c['status'] = 'complete';
		$c['payment_status'] = $c['amount'] === 0 ? 'no_payment_required' : 'paid';
		$c['pi_status'] = 'succeeded';
		if ( ( $c['mode'] ?? 'payment' ) === 'subscription' && empty( $c['sub'] ) ) {
			$sid = self::id( 'sub_', 24 );
			$now = time();
			$rq = $c['request'];
			$trial = (int) ( $rq['subscription_data']['trial_period_days'] ?? 0 );
			$c['sub'] = $sid;
			$c['customer'] = self::id( 'cus_', 14 );
			$s['stripe_sub'][ $sid ] = array( 'id' => $sid, 'livemode' => $c['livemode'], 'status' => $trial > 0 ? 'trialing' : 'active', 'customer' => $c['customer'], 'metadata' => (array) ( $rq['subscription_data']['metadata'] ?? array() ),
				'interval' => $c['interval'], 'renewal' => $c['renewal'], 'currency' => $c['currency'], 'trial_end' => $trial > 0 ? $now + $trial * 86400 : null,
				'current_period_end' => $trial > 0 ? $now + $trial * 86400 : self::period_end( $now, $c['interval'], 1 ), 'cancel_at_period_end' => false, 'canceled_at' => null, 'ended_at' => null,
				// P2 review 2 S9: the first paid period's start (the trial's end with a trial), Stripe's billing_cycle_anchor.
				'billing_cycle_anchor' => $trial > 0 ? $now + $trial * 86400 : $now, 'periods' => $trial > 0 ? 0 : 1, 'cancel_at' => null );
			self::save( $s );
			self::stripe_invoice( $sid, 'paid', $c['amount'], 'subscription_create' );
			$s = self::state();
		}
		$s['stripe'][ $id ] = $c;
		self::save( $s );
		return true;
	}

	/** P2-PAY-B: Stripe charges the subscription again (paid) or tries and fails (an open, attempted invoice). @return string the invoice id */
	public static function stripe_renew( $sid, $status = 'paid' ) {
		$s = self::state();
		if ( ! isset( $s['stripe_sub'][ $sid ] ) || $s['stripe_sub'][ $sid ]['status'] === 'canceled' ) return '';
		$sub = $s['stripe_sub'][ $sid ];
		// P2 review 2 S9: like Stripe, a subscription whose cancel_at has come is canceled instead of charged again.
		if ( ! empty( $sub['cancel_at'] ) && (int) $sub['cancel_at'] <= (int) $sub['current_period_end'] ) {
			$s['stripe_sub'][ $sid ] = array_merge( $sub, array( 'status' => 'canceled', 'canceled_at' => (int) $sub['cancel_at'], 'ended_at' => (int) $sub['cancel_at'] ) );
			self::save( $s );
			return '';
		}
		$sub['status'] = $status === 'paid' ? 'active' : 'past_due';
		$sub['trial_end'] = $status === 'paid' ? null : $sub['trial_end'];
		if ( $status === 'paid' ) {
			$sub['periods'] = (int) ( $sub['periods'] ?? 0 ) + 1;
			$sub['current_period_end'] = isset( $sub['billing_cycle_anchor'] ) ? self::period_end( (int) $sub['billing_cycle_anchor'], $sub['interval'], $sub['periods'] ) : max( time(), (int) $sub['current_period_end'] ) + self::period( $sub['interval'] );
		}
		$s['stripe_sub'][ $sid ] = $sub;
		self::save( $s );
		return self::stripe_invoice( $sid, $status, (int) $sub['renewal'], 'subscription_cycle' );
	}

	/** Sets fields of a fake Stripe subscription or invoice (e.g. status canceled, amount refunded). */
	public static function stripe_set( $what, $id, array $fields ) {
		$s = self::state();
		$k = $what === 'invoice' ? 'stripe_inv' : 'stripe_sub';
		if ( ! isset( $s[ $k ][ $id ] ) ) return false;
		$s[ $k ][ $id ] = array_merge( $s[ $k ][ $id ], $fields );
		self::save( $s );
		return true;
	}

	private static function stripe_invoice( $sid, $status, $amount, $reason ) {
		$s = self::state();
		$sub = $s['stripe_sub'][ $sid ];
		$iid = self::id( 'in_', 24 );
		$s['stripe_inv'][ $iid ] = array( 'id' => $iid, 'subscription' => $sid, 'livemode' => $sub['livemode'], 'status' => $status === 'paid' ? 'paid' : 'open', 'attempted' => true, 'billing_reason' => $reason,
			'amount_due' => $amount, 'amount_paid' => $status === 'paid' ? $amount : 0, 'currency' => $sub['currency'], 'paid_at' => $status === 'paid' ? time() : null, 'charge' => $amount > 0 ? self::id( 'ch_', 24 ) : null, 'refunded' => 0, 'n' => count( $s['stripe_inv'] ) );
		self::save( $s );
		return $iid;
	}

	/** Calendar periods as Stripe bills them (the add-on's own rule when it is loaded). */
	private static function period_end( $anchor, $iv, $n ) {
		if ( class_exists( '\\Emsfb\\Payments\\Stripe_Checkout_Gateway' ) && method_exists( '\\Emsfb\\Payments\\Stripe_Checkout_Gateway', 'period_end' ) ) return \Emsfb\Payments\Stripe_Checkout_Gateway::period_end( $anchor, $iv, $n );
		return (int) $anchor + (int) $n * self::period( $iv );
	}

	private static function period( $iv ) {
		return array( 'day' => 86400, 'week' => 7 * 86400, 'month' => 30 * 86400, 'year' => 365 * 86400 )[ $iv ] ?? 30 * 86400;
	}

	public static function last_id( $gw ) { $s = self::state(); $k = array_keys( $s[ $gw ] ); return $k ? end( $k ) : ''; }

	public static function count( $gw, $method, $part ) {
		return count( array_filter( self::state()['log'], function ( $l ) use ( $gw, $method, $part ) { return $l['gw'] === $gw && $l['method'] === $method && strpos( $l['path'], $part ) !== false; } ) );
	}

	private static function answer( $code, $body ) {
		return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => is_string( $body ) ? $body : json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	}

	private static function id( $prefix, $n, $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789' ) {
		$o = $prefix;
		for ( $i = 0; $i < $n; $i++ ) $o .= $chars[ mt_rand( 0, strlen( $chars ) - 1 ) ];
		return $o;
	}

	private static function page( $gw, $id ) {
		$base = self::state()['base'];
		if ( $base === '' ) return array( 'stripe' => 'https://checkout.stripe.com/c/pay/' . $id, 'paypal' => 'https://www.sandbox.paypal.com/checkoutnow?token=' . $id, 'zarinpal' => 'https://sandbox.zarinpal.com/pg/StartPay/' . $id )[ $gw ];
		return $base . ( strpos( $base, '?' ) === false ? '?' : '&' ) . 'gw=' . $gw . '&id=' . rawurlencode( $id );
	}

	public static function http( $pre, $args, $url ) {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
		$gw = $host === 'api.stripe.com' ? 'stripe' : ( in_array( $host, array( 'api-m.paypal.com', 'api-m.sandbox.paypal.com' ), true ) ? 'paypal' : ( in_array( $host, array( 'payment.zarinpal.com', 'sandbox.zarinpal.com' ), true ) ? 'zarinpal' : '' ) );
		if ( $gw === '' ) return $pre;
		$s = self::state();
		$method = strtoupper( isset( $args['method'] ) ? $args['method'] : 'GET' );
		$path = (string) parse_url( $url, PHP_URL_PATH );
		$h = array_change_key_case( isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array(), CASE_LOWER );
		$raw = isset( $args['body'] ) && is_string( $args['body'] ) ? $args['body'] : '';
		$s['log'][] = array( 'gw' => $gw, 'method' => $method, 'path' => $path, 'host' => $host, 'idem' => (string) ( $h['idempotency-key'] ?? $h['paypal-request-id'] ?? '' ), 'raw' => $raw, 'query' => (string) parse_url( $url, PHP_URL_QUERY ) );
		$s['log'] = array_slice( $s['log'], -80 );
		self::save( $s );
		if ( ! empty( $s['down'][ $gw ] ) ) return self::answer( 503, array( 'error' => array( 'message' => 'Service unavailable (fake)' ) ) );
		$fn = 'http_' . $gw;
		return self::$fn( $method, $path, $h, $raw, $url );
	}

	/* ------------------------------------------------------------------ Stripe */

	private static function http_stripe( $method, $path, $h, $raw, $url ) {
		$auth = preg_replace( '/^Bearer\s+/', '', (string) ( $h['authorization'] ?? '' ) );
		if ( ! preg_match( '/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $auth, $km ) || strpos( $auth, 'REVOKED' ) !== false ) return self::answer( 401, array( 'error' => array( 'type' => 'invalid_request_error', 'message' => 'Invalid API Key provided: ' . substr( $auth, 0, 8 ) . '****' ) ) );
		$live = $km[2] === 'live';
		$s = self::state();
		if ( $method === 'GET' && $path === '/v1/balance' ) return self::answer( 200, array( 'object' => 'balance', 'livemode' => $live, 'available' => array() ) );
		if ( $method === 'POST' && $path === '/v1/checkout/sessions' ) {
			parse_str( $raw, $p );
			$ik = (string) ( $h['idempotency-key'] ?? '' );
			if ( $ik !== '' && isset( $s['idem'][ 'stripe|' . $ik ] ) ) return self::answer( 200, self::stripe_session( $s['stripe'][ $s['idem'][ 'stripe|' . $ik ] ] ) );
			$li = $p['line_items'][0] ?? array();
			if ( ( $p['mode'] ?? '' ) === 'subscription' ) return self::stripe_sub_session( $p, $ik, $live );
			// P2-PAY-A: line_items as the Create Checkout Session reference describes them (payment mode: 1 to 100 lines,
			// unit_amount a non-negative integer, quantity ≥ 1, a product name, one currency); amount_total is their sum.
			$total = 0;
			$lis = (array) ( $p['line_items'] ?? array() );
			if ( ! $lis || count( $lis ) > 100 ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'line_items', 'message' => 'line_items: 1 to 100 in payment mode' ) ) );
			foreach ( $lis as $k => $l ) {
				$ua = (string) ( $l['price_data']['unit_amount'] ?? '' );
				$q = (string) ( $l['quantity'] ?? '' );
				if ( ! ctype_digit( $ua ) || ! ctype_digit( $q ) || (int) $q < 1 || trim( (string) ( $l['price_data']['product_data']['name'] ?? '' ) ) === '' || (string) ( $l['price_data']['currency'] ?? '' ) !== (string) ( $li['price_data']['currency'] ?? '' ) ) {
					return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'line_items[' . $k . ']', 'message' => 'Invalid line item' ) ) );
				}
				$total += (int) $ua * (int) $q;
			}
			$id = self::id( 'cs_' . ( $live ? 'live' : 'test' ) . '_', 24 );
			$s['stripe'][ $id ] = array( 'id' => $id, 'livemode' => $live, 'amount' => $total, 'currency' => (string) ( $li['price_data']['currency'] ?? '' ), 'name' => (string) ( $li['price_data']['product_data']['name'] ?? '' ),
				'metadata' => (array) ( $p['metadata'] ?? array() ), 'status' => 'open', 'payment_status' => 'unpaid', 'pi' => self::id( 'pi_', 24 ), 'pi_status' => 'requires_payment_method', 'refunded' => 0,
				'success_url' => (string) ( $p['success_url'] ?? '' ), 'cancel_url' => (string) ( $p['cancel_url'] ?? '' ), 'email' => (string) ( $p['customer_email'] ?? '' ), 'request' => $p );
			if ( $ik !== '' ) $s['idem'][ 'stripe|' . $ik ] = $id;
			self::save( $s );
			return self::answer( 200, self::stripe_session( $s['stripe'][ $id ] ) );
		}
		if ( $method === 'GET' && preg_match( '#^/v1/checkout/sessions/(cs_[A-Za-z0-9_]+)$#', $path, $m ) ) {
			if ( ! isset( $s['stripe'][ $m[1] ] ) ) return self::answer( 404, array( 'error' => array( 'type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such checkout.session' ) ) );
			$expand = strpos( rawurldecode( (string) parse_url( $url, PHP_URL_QUERY ) ), 'payment_intent.latest_charge' ) !== false;
			return self::answer( 200, self::stripe_session( $s['stripe'][ $m[1] ], $expand ) );
		}
		if ( $method === 'POST' && preg_match( '#^/v1/checkout/sessions/(cs_[A-Za-z0-9_]+)/expire$#', $path, $m ) ) { // only an open session
			if ( ( $s['stripe'][ $m[1] ]['status'] ?? '' ) !== 'open' ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'message' => 'Only Checkout Sessions with a status in ["open"] can be expired.' ) ) );
			$s['stripe'][ $m[1] ]['status'] = 'expired';
			self::save( $s );
			return self::answer( 200, self::stripe_session( $s['stripe'][ $m[1] ] ) );
		}
		if ( $method === 'POST' && $path === '/v1/coupons' ) {
			parse_str( $raw, $p );
			$ik = (string) ( $h['idempotency-key'] ?? '' );
			if ( $ik !== '' && isset( $s['idem'][ 'stripe|' . $ik ] ) ) return self::answer( 200, $s['stripe_cpn'][ $s['idem'][ 'stripe|' . $ik ] ] );
			$off = (string) ( $p['amount_off'] ?? '' );
			if ( ! ctype_digit( $off ) || (int) $off < 1 || ( $p['currency'] ?? '' ) === '' || ! in_array( $p['duration'] ?? '', array( 'once', 'forever', 'repeating' ), true ) ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'amount_off', 'message' => 'Invalid coupon' ) ) );
			$cid = self::id( '', 8 );
			$s['stripe_cpn'][ $cid ] = array( 'id' => $cid, 'object' => 'coupon', 'amount_off' => (int) $off, 'currency' => $p['currency'], 'duration' => $p['duration'], 'max_redemptions' => (int) ( $p['max_redemptions'] ?? 0 ), 'livemode' => $live );
			if ( $ik !== '' ) $s['idem'][ 'stripe|' . $ik ] = $cid;
			self::save( $s );
			return self::answer( 200, $s['stripe_cpn'][ $cid ] );
		}
		if ( preg_match( '#^/v1/subscriptions/(sub_[A-Za-z0-9]+)$#', $path, $m ) ) {
			if ( ! isset( $s['stripe_sub'][ $m[1] ] ) ) return self::answer( 404, array( 'error' => array( 'type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such subscription' ) ) );
			$sub = $s['stripe_sub'][ $m[1] ];
			if ( $method === 'DELETE' ) {
				if ( $sub['status'] === 'canceled' ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'message' => 'This subscription is already canceled' ) ) );
				$sub = array_merge( $sub, array( 'status' => 'canceled', 'canceled_at' => time(), 'ended_at' => time() ) );
			} elseif ( $method === 'POST' ) {
				parse_str( $raw, $p );
				if ( isset( $p['cancel_at_period_end'] ) ) {
					$sub['cancel_at_period_end'] = $p['cancel_at_period_end'] === 'true';
					$sub['cancel_at'] = $sub['cancel_at_period_end'] ? $sub['current_period_end'] : null; // Stripe: the end moves to the period's end, or goes
				}
				if ( isset( $p['cancel_at'] ) ) {
					if ( ! empty( $s['refuse_cancel_at'] ) ) return self::answer( 503, array( 'error' => array( 'message' => 'Service unavailable (fake)' ) ) );
					$sub['cancel_at'] = $p['cancel_at'] === '' ? null : (int) $p['cancel_at'];
					$sub['cancel_at_period_end'] = false;
				}
			}
			$s['stripe_sub'][ $m[1] ] = $sub;
			self::save( $s );
			return self::answer( 200, self::stripe_subscription( $sub ) );
		}
		if ( $method === 'GET' && $path === '/v1/invoices' ) {
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
			$expand = in_array( 'data.charge', (array) ( $q['expand'] ?? array() ), true );
			$out = array();
			foreach ( array_reverse( $s['stripe_inv'] ) as $in ) {
				if ( $in['subscription'] !== ( $q['subscription'] ?? '' ) ) continue;
				$ch = $in['charge'] === null ? null : ( $expand ? array( 'id' => $in['charge'], 'object' => 'charge', 'amount' => $in['amount_paid'], 'amount_refunded' => $in['refunded'] ) : $in['charge'] );
				$out[] = array( 'id' => $in['id'], 'object' => 'invoice', 'livemode' => $in['livemode'], 'subscription' => $in['subscription'], 'status' => $in['status'], 'attempted' => $in['attempted'], 'billing_reason' => $in['billing_reason'],
					'amount_due' => $in['amount_due'], 'amount_paid' => $in['amount_paid'], 'currency' => $in['currency'], 'status_transitions' => array( 'paid_at' => $in['paid_at'] ), 'charge' => $ch );
			}
			return self::answer( 200, array( 'object' => 'list', 'data' => array_slice( $out, 0, (int) ( $q['limit'] ?? 10 ) ), 'has_more' => count( $out ) > (int) ( $q['limit'] ?? 10 ) ) );
		}
		if ( $method === 'POST' && $path === '/v1/billing_portal/sessions' ) {
			parse_str( $raw, $p );
			if ( ! empty( $s['no_portal'] ) ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'message' => 'No configuration provided and your test mode default configuration has not been created.' ) ) );
			if ( ! preg_match( '/^cus_/', (string) ( $p['customer'] ?? '' ) ) ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'customer', 'message' => 'No such customer' ) ) );
			return self::answer( 200, array( 'id' => self::id( 'bps_', 24 ), 'object' => 'billing_portal.session', 'customer' => $p['customer'], 'return_url' => (string) ( $p['return_url'] ?? '' ), 'url' => 'https://billing.stripe.com/p/session/test_' . self::id( '', 24 ) ) );
		}
		if ( $method === 'POST' && $path === '/v1/refunds' ) {
			parse_str( $raw, $p );
			foreach ( $s['stripe'] as $id => $c ) {
				if ( $c['pi'] !== ( $p['payment_intent'] ?? '' ) ) continue;
				$amt = (int) ( $p['amount'] ?? ( $c['amount'] - $c['refunded'] ) );
				if ( $c['payment_status'] !== 'paid' || $amt <= 0 || $amt > $c['amount'] - $c['refunded'] ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'code' => 'charge_already_refunded', 'message' => 'Refund amount is greater than the unrefunded amount' ) ) );
				$s['stripe'][ $id ]['refunded'] += $amt;
				self::save( $s );
				return self::answer( 200, array( 'id' => self::id( 're_', 24 ), 'object' => 'refund', 'amount' => $amt, 'payment_intent' => $c['pi'], 'status' => 'succeeded' ) );
			}
			return self::answer( 404, array( 'error' => array( 'type' => 'invalid_request_error', 'message' => 'No such payment_intent' ) ) );
		}
		return self::answer( 404, array( 'error' => array( 'message' => 'Unrecognized request URL (fake)' ) ) );
	}

	/**
	 * P2-PAY-B: a subscription Checkout. Lines: at least one recurring (one interval for all), one-time lines allowed;
	 * the first invoice = one-time lines + recurring lines unless there is a trial, minus the coupon (not below 0).
	 */
	private static function stripe_sub_session( array $p, $ik, $live ) {
		$s = self::state();
		if ( $ik !== '' && isset( $s['idem'][ 'stripe|' . $ik ] ) ) return self::answer( 200, self::stripe_session( $s['stripe'][ $s['idem'][ 'stripe|' . $ik ] ] ) );
		if ( isset( $p['payment_intent_data'] ) ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'payment_intent_data', 'message' => 'You can not pass `payment_intent_data` in `subscription` mode.' ) ) );
		$lis = (array) ( $p['line_items'] ?? array() );
		$cur = (string) ( $lis[0]['price_data']['currency'] ?? '' );
		$trial = (int) ( $p['subscription_data']['trial_period_days'] ?? 0 );
		$first = 0; $renewal = 0; $iv = '';
		foreach ( $lis as $k => $l ) {
			$ua = (string) ( $l['price_data']['unit_amount'] ?? '' );
			$rec = $l['price_data']['recurring'] ?? null;
			if ( ! ctype_digit( $ua ) || (string) ( $l['price_data']['currency'] ?? '' ) !== $cur || trim( (string) ( $l['price_data']['product_data']['name'] ?? '' ) ) === '' ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'line_items[' . $k . ']', 'message' => 'Invalid line item' ) ) );
			if ( is_array( $rec ) ) {
				if ( ! in_array( $rec['interval'] ?? '', array( 'day', 'week', 'month', 'year' ), true ) || ( $iv !== '' && $iv !== $rec['interval'] ) ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'line_items[' . $k . '][price_data][recurring][interval]', 'message' => 'Invalid interval' ) ) );
				$iv = $rec['interval'];
				$renewal += (int) $ua * (int) ( $l['quantity'] ?? 1 );
				if ( $trial === 0 ) $first += (int) $ua * (int) ( $l['quantity'] ?? 1 );
			} else {
				$first += (int) $ua * (int) ( $l['quantity'] ?? 1 );
			}
		}
		if ( $iv === '' ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'line_items', 'message' => 'You must provide at least one recurring price in `subscription` mode.' ) ) );
		$cid = (string) ( $p['discounts'][0]['coupon'] ?? '' );
		if ( $cid !== '' ) {
			if ( ! isset( $s['stripe_cpn'][ $cid ] ) || $s['stripe_cpn'][ $cid ]['currency'] !== $cur ) return self::answer( 400, array( 'error' => array( 'type' => 'invalid_request_error', 'param' => 'discounts', 'message' => 'No such coupon' ) ) );
			$first = max( 0, $first - $s['stripe_cpn'][ $cid ]['amount_off'] );
		}
		$id = self::id( 'cs_' . ( $live ? 'live' : 'test' ) . '_', 24 );
		$s['stripe'][ $id ] = array( 'id' => $id, 'mode' => 'subscription', 'livemode' => $live, 'amount' => $first, 'renewal' => $renewal, 'interval' => $iv, 'currency' => $cur, 'name' => (string) ( $lis[0]['price_data']['product_data']['name'] ?? '' ),
			'metadata' => (array) ( $p['metadata'] ?? array() ), 'status' => 'open', 'payment_status' => 'unpaid', 'pi' => '', 'pi_status' => '', 'refunded' => 0, 'sub' => '', 'customer' => '',
			'success_url' => (string) ( $p['success_url'] ?? '' ), 'cancel_url' => (string) ( $p['cancel_url'] ?? '' ), 'email' => (string) ( $p['customer_email'] ?? '' ), 'request' => $p );
		if ( $ik !== '' ) $s['idem'][ 'stripe|' . $ik ] = $id;
		self::save( $s );
		return self::answer( 200, self::stripe_session( $s['stripe'][ $id ] ) );
	}

	private static function stripe_subscription( array $sub ) {
		return array( 'id' => $sub['id'], 'object' => 'subscription', 'livemode' => $sub['livemode'], 'status' => $sub['status'], 'customer' => $sub['customer'], 'metadata' => $sub['metadata'],
			'current_period_end' => $sub['current_period_end'], 'trial_end' => $sub['trial_end'], 'cancel_at_period_end' => $sub['cancel_at_period_end'],
			'billing_cycle_anchor' => $sub['billing_cycle_anchor'] ?? null, 'cancel_at' => $sub['cancel_at'] ?? null, 'canceled_at' => $sub['canceled_at'], 'ended_at' => $sub['ended_at'],
			'items' => array( 'data' => array( array( 'price' => array( 'unit_amount' => $sub['renewal'], 'currency' => $sub['currency'], 'recurring' => array( 'interval' => $sub['interval'], 'interval_count' => 1 ) ) ) ) ) );
	}

	private static function stripe_session( array $c, $expand = false ) {
		if ( ( $c['mode'] ?? 'payment' ) === 'subscription' ) {
			return array( 'id' => $c['id'], 'object' => 'checkout.session', 'livemode' => $c['livemode'], 'mode' => 'subscription', 'amount_total' => $c['amount'], 'currency' => $c['currency'], 'status' => $c['status'], 'payment_status' => $c['payment_status'],
				'metadata' => $c['metadata'], 'client_reference_id' => $c['metadata']['efb_uid'] ?? null, 'url' => $c['status'] === 'open' ? self::page( 'stripe', $c['id'] ) : null, 'payment_method_types' => array( 'card' ),
				'payment_intent' => null, 'subscription' => $c['sub'] !== '' ? $c['sub'] : null, 'customer' => $c['customer'] !== '' ? $c['customer'] : null );
		}
		$pi = array( 'id' => $c['pi'], 'object' => 'payment_intent', 'status' => $c['pi_status'], 'amount' => $c['amount'],
			'latest_charge' => $c['payment_status'] === 'paid' ? array( 'id' => 'ch_' . substr( $c['pi'], 3 ), 'object' => 'charge', 'amount' => $c['amount'], 'amount_refunded' => $c['refunded'], 'created' => 1795000000 ) : null );
		if ( $c['pi_status'] === 'requires_payment_method' && $c['payment_status'] === 'unpaid' && $c['status'] === 'complete' ) $pi['last_payment_error'] = array( 'code' => 'card_declined', 'message' => 'Your card was declined.' );
		return array( 'id' => $c['id'], 'object' => 'checkout.session', 'livemode' => $c['livemode'], 'mode' => 'payment', 'amount_total' => $c['amount'], 'currency' => $c['currency'], 'status' => $c['status'], 'payment_status' => $c['payment_status'],
			'metadata' => $c['metadata'], 'client_reference_id' => $c['metadata']['efb_uid'] ?? null, 'url' => $c['status'] === 'open' ? self::page( 'stripe', $c['id'] ) : null, 'payment_method_types' => array( 'card' ),
			'payment_intent' => $expand ? $pi : $c['pi'] );
	}

	/* ------------------------------------------------------------------ PayPal */

	private static function http_paypal( $method, $path, $h, $raw, $url ) {
		$s = self::state();
		if ( $method === 'POST' && $path === '/v1/oauth2/token' ) {
			$basic = base64_decode( preg_replace( '/^Basic\s+/', '', (string) ( $h['authorization'] ?? '' ) ) );
			if ( $basic !== self::paypal_id() . ':' . self::paypal_secret() ) return self::answer( 401, array( 'error' => 'invalid_client', 'error_description' => 'Client Authentication failed' ) );
			return self::answer( 200, array( 'access_token' => 'A21EfbFakeToken' . md5( $basic ), 'token_type' => 'Bearer', 'expires_in' => 32400 ) );
		}
		if ( strpos( (string) ( $h['authorization'] ?? '' ), 'Bearer A21EfbFakeToken' ) !== 0 ) return self::answer( 401, array( 'name' => 'AUTHENTICATION_FAILURE', 'message' => 'Authentication failed due to invalid authentication credentials or a missing Authorization header.' ) );
		if ( strpos( $path, '/v1/catalogs/' ) === 0 || strpos( $path, '/v1/billing/' ) === 0 ) return self::http_paypal_subs( $method, $path, $h, $raw, $url );
		if ( $method === 'POST' && $path === '/v2/checkout/orders' ) {
			$b = json_decode( $raw, true );
			$rid = (string) ( $h['paypal-request-id'] ?? '' );
			if ( $rid !== '' && isset( $s['idem'][ 'paypal|' . $rid ] ) ) return self::answer( 200, self::paypal_order( $s['paypal'][ $s['idem'][ 'paypal|' . $rid ] ] ) );
			$pu = $b['purchase_units'][0] ?? array();
			// P2-PAY-A: amount.breakdown and items as the Orders v2 reference describes them: value = item_total + tax_total
			// + shipping + handling + insurance − shipping_discount − discount; item_total = Σ unit_amount × quantity.
			$cur = (string) ( $pu['amount']['currency_code'] ?? '' );
			$mm = function ( $a ) use ( $cur ) { return is_array( $a ) && ( $a['currency_code'] ?? '' ) === $cur && is_string( $a['value'] ?? null ) && preg_match( '/^\d+(\.\d+)?$/', $a['value'] ) ? \Emsfb\Payments\Money::from_decimal( $a['value'], $cur, 'paypalcheckout' ) : null; };
			$bad = function ( $issue ) { return self::answer( 422, array( 'name' => 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => $issue ) ), 'message' => 'The requested action could not be performed.' ) ); };
			if ( isset( $pu['amount']['breakdown'] ) ) {
				$bd = $pu['amount']['breakdown'];
				$v = function ( $k ) use ( $bd, $mm ) { return isset( $bd[ $k ] ) ? $mm( $bd[ $k ] ) : 0; };
				foreach ( array( 'item_total', 'tax_total', 'shipping', 'handling', 'insurance', 'shipping_discount', 'discount' ) as $k ) if ( $v( $k ) === null ) return $bad( 'INVALID_PARAMETER_VALUE' );
				if ( $v( 'item_total' ) + $v( 'tax_total' ) + $v( 'shipping' ) + $v( 'handling' ) + $v( 'insurance' ) - $v( 'shipping_discount' ) - $v( 'discount' ) !== $mm( $pu['amount'] ) ) return $bad( 'AMOUNT_MISMATCH' );
				if ( isset( $pu['items'] ) ) {
					$it = 0;
					$tx = 0;
					foreach ( (array) $pu['items'] as $i ) {
						$u = $mm( $i['unit_amount'] ?? null );
						if ( $u === null || ! preg_match( '/^[1-9][0-9]{0,9}$/', (string) ( $i['quantity'] ?? '' ) ) || trim( (string) ( $i['name'] ?? '' ) ) === '' ) return $bad( 'INVALID_PARAMETER_VALUE' );
						$it += $u * (int) $i['quantity'];
						if ( isset( $i['tax'] ) ) $tx += $mm( $i['tax'] ) * (int) $i['quantity'];
					}
					if ( $it !== $v( 'item_total' ) ) return $bad( 'ITEM_TOTAL_MISMATCH' );
					if ( $tx !== $v( 'tax_total' ) ) return $bad( 'TAX_TOTAL_MISMATCH' );
				}
			} elseif ( isset( $pu['items'] ) ) {
				return $bad( 'ITEM_TOTAL_REQUIRED' );
			}
			$id = self::id( '', 17, 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789' );
			$s['paypal'][ $id ] = array( 'id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'custom_id' => (string) ( $pu['custom_id'] ?? '' ), 'amount' => (array) ( $pu['amount'] ?? array() ), 'capture' => '', 'capture_id' => '', 'refunds' => array(), 'decline' => 0,
				'return_url' => (string) ( $b['payment_source']['paypal']['experience_context']['return_url'] ?? '' ), 'cancel_url' => (string) ( $b['payment_source']['paypal']['experience_context']['cancel_url'] ?? '' ), 'request' => $b, 'live' => strpos( $url, 'sandbox' ) === false );
			if ( $rid !== '' ) $s['idem'][ 'paypal|' . $rid ] = $id;
			self::save( $s );
			return self::answer( 200, self::paypal_order( $s['paypal'][ $id ] ) );
		}
		if ( preg_match( '#^/v2/checkout/orders/([A-Z0-9]+)(/capture)?$#', $path, $m ) ) {
			if ( ! isset( $s['paypal'][ $m[1] ] ) ) return self::answer( 404, array( 'name' => 'RESOURCE_NOT_FOUND', 'details' => array( array( 'issue' => 'INVALID_RESOURCE_ID' ) ) ) );
			$o = $s['paypal'][ $m[1] ];
			if ( $method === 'POST' && ! empty( $m[2] ) ) {
				if ( $o['status'] === 'COMPLETED' ) return self::answer( 422, array( 'name' => 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => 'ORDER_ALREADY_CAPTURED' ) ) ) );
				if ( $o['status'] !== 'APPROVED' ) return self::answer( 422, array( 'name' => 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => 'ORDER_NOT_APPROVED' ) ) ) );
				if ( ! empty( $o['decline'] ) ) return self::answer( 422, array( 'name' => 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => 'INSTRUMENT_DECLINED', 'description' => 'The instrument presented was declined.' ) ) ) );
				$o['status'] = 'COMPLETED'; $o['capture'] = 'COMPLETED'; $o['capture_id'] = self::id( '', 17, 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789' );
				$s['paypal'][ $m[1] ] = $o;
				self::save( $s );
				return self::answer( 201, self::paypal_order( $o ) );
			}
			return self::answer( 200, self::paypal_order( $o ) );
		}
		if ( $method === 'POST' && preg_match( '#^/v2/payments/captures/([A-Z0-9]+)/refund$#', $path, $m ) ) {
			foreach ( $s['paypal'] as $id => $o ) {
				if ( $o['capture_id'] !== $m[1] ) continue;
				$b = json_decode( $raw, true );
				$v = (string) ( $b['amount']['value'] ?? $o['amount']['value'] );
				$done = array_sum( array_map( function ( $x ) { return (float) $x['amount']['value']; }, $o['refunds'] ) );
				if ( (float) $v + $done > (float) $o['amount']['value'] + 0.0001 ) return self::answer( 422, array( 'name' => 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => 'REFUND_AMOUNT_EXCEEDED' ) ) ) );
				$rf = array( 'id' => self::id( '', 17, 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789' ), 'status' => 'COMPLETED', 'amount' => array( 'value' => $v, 'currency_code' => $o['amount']['currency_code'] ) );
				$s['paypal'][ $id ]['refunds'][] = $rf;
				$s['paypal'][ $id ]['capture'] = (float) $v + $done >= (float) $o['amount']['value'] - 0.0001 ? 'REFUNDED' : 'PARTIALLY_REFUNDED';
				self::save( $s );
				return self::answer( 201, $rf );
			}
			return self::answer( 404, array( 'name' => 'RESOURCE_NOT_FOUND' ) );
		}
		return self::answer( 404, array( 'name' => 'NOT_FOUND' ) );
	}

	/* ------------------------------------------------------------------ PayPal subscriptions (P2-PAY-B) */

	private static function http_paypal_subs( $method, $path, $h, $raw, $url ) {
		$s = self::state();
		$b = json_decode( $raw, true );
		$rid = (string) ( $h['paypal-request-id'] ?? '' );
		$bad = function ( $issue, $code = 422 ) { return self::answer( $code, array( 'name' => $code === 400 ? 'INVALID_REQUEST' : 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => $issue ) ), 'message' => 'Request is not well-formed, syntactically incorrect, or violates schema.' ) ); };
		$up = 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789';
		if ( $method === 'POST' && $path === '/v1/catalogs/products' ) {
			if ( $rid !== '' && isset( $s['idem'][ 'pp|' . $rid ] ) ) return self::answer( 200, $s['pp_obj'][ $s['idem'][ 'pp|' . $rid ] ] );
			if ( trim( (string) ( $b['name'] ?? '' ) ) === '' || ! in_array( $b['type'] ?? '', array( 'PHYSICAL', 'DIGITAL', 'SERVICE' ), true ) ) return $bad( 'MISSING_REQUIRED_PARAMETER', 400 );
			$id = self::id( 'PROD-', 17, $up );
			$s['pp_obj'][ $id ] = array( 'id' => $id, 'name' => $b['name'], 'type' => $b['type'] );
			if ( $rid !== '' ) $s['idem'][ 'pp|' . $rid ] = $id;
			self::save( $s );
			return self::answer( 201, $s['pp_obj'][ $id ] );
		}
		if ( $method === 'POST' && $path === '/v1/billing/plans' ) {
			if ( $rid !== '' && isset( $s['idem'][ 'pp|' . $rid ] ) ) return self::answer( 200, array( 'id' => $s['idem'][ 'pp|' . $rid ], 'status' => 'ACTIVE' ) );
			if ( ! isset( $s['pp_obj'][ (string) ( $b['product_id'] ?? '' ) ] ) ) return $bad( 'INVALID_PARAMETER_VALUE' );
			$cy = (array) ( $b['billing_cycles'] ?? array() );
			$cur = '';
			foreach ( $cy as $i => $c ) {
				$tt = $c['tenure_type'] ?? '';
				$tc = (int) ( $c['total_cycles'] ?? -1 );
				if ( (int) ( $c['sequence'] ?? 0 ) !== $i + 1 || ! in_array( $c['frequency']['interval_unit'] ?? '', array( 'DAY', 'WEEK', 'MONTH', 'YEAR' ), true ) || (int) ( $c['frequency']['interval_count'] ?? 0 ) < 1 ) return $bad( 'INVALID_PARAMETER_VALUE' );
				if ( $tt === 'TRIAL' ? ( $tc < 1 || $tc > 999 || $i === count( $cy ) - 1 ) : ( $tt !== 'REGULAR' || $tc < 0 || $tc > 999 || ! isset( $c['pricing_scheme']['fixed_price'] ) ) ) return $bad( 'INVALID_PARAMETER_VALUE' );
				if ( isset( $c['pricing_scheme']['fixed_price'] ) ) {
					$fp = $c['pricing_scheme']['fixed_price'];
					if ( ! preg_match( '/^\d+(\.\d{1,2})?$/', (string) ( $fp['value'] ?? '' ) ) || ( $cur !== '' && $cur !== ( $fp['currency_code'] ?? '' ) ) ) return $bad( 'CURRENCY_MISMATCH' );
					$cur = (string) $fp['currency_code'];
				}
			}
			if ( ! $cy ) return $bad( 'MISSING_REQUIRED_PARAMETER', 400 );
			$sf = $b['payment_preferences']['setup_fee'] ?? null;
			if ( $sf !== null && ( ( $sf['currency_code'] ?? '' ) !== $cur || ! preg_match( '/^\d+(\.\d{1,2})?$/', (string) ( $sf['value'] ?? '' ) ) ) ) return $bad( 'CURRENCY_MISMATCH' );
			$id = self::id( 'P-', 24, $up );
			$s['pp_obj'][ $id ] = array( 'id' => $id, 'product_id' => $b['product_id'], 'name' => (string) ( $b['name'] ?? '' ), 'status' => 'ACTIVE', 'billing_cycles' => $cy, 'payment_preferences' => (array) ( $b['payment_preferences'] ?? array() ), 'currency' => $cur );
			if ( $rid !== '' ) $s['idem'][ 'pp|' . $rid ] = $id;
			self::save( $s );
			return self::answer( 201, array( 'id' => $id, 'status' => 'ACTIVE' ) );
		}
		if ( $method === 'POST' && $path === '/v1/billing/subscriptions' ) {
			if ( $rid !== '' && isset( $s['idem'][ 'pp|' . $rid ] ) ) return self::answer( 200, self::paypal_sub( $s['paypal'][ $s['idem'][ 'pp|' . $rid ] ] ) );
			$plan = $s['pp_obj'][ (string) ( $b['plan_id'] ?? '' ) ] ?? null;
			if ( ! $plan || ! isset( $plan['billing_cycles'] ) ) return $bad( 'INVALID_PARAMETER_VALUE' );
			$cy = $plan['billing_cycles'];
			// What the payer pays at the start: the setup fee and the first cycle when it has a price.
			$first = (float) ( $plan['payment_preferences']['setup_fee']['value'] ?? 0 ) + (float) ( $cy[0]['pricing_scheme']['fixed_price']['value'] ?? 0 );
			$id = self::id( 'I-', 12, $up );
			$s['paypal'][ $id ] = array( 'id' => $id, 'kind' => 'sub', 'status' => 'APPROVAL_PENDING', 'custom_id' => (string) ( $b['custom_id'] ?? '' ), 'plan' => $plan, 'tx' => array(), 'cycle' => 0, 'done' => array(), 'failed' => 0, 'outstanding' => 0,
				'amount' => array( 'value' => number_format( $first, 2, '.', '' ), 'currency_code' => $plan['currency'] ), 'create_time' => time(), 'next' => null, 'updated' => time(), 'capture_id' => '', 'payer' => 'EFBFAKEPAYER',
				'return_url' => (string) ( $b['application_context']['return_url'] ?? '' ), 'cancel_url' => (string) ( $b['application_context']['cancel_url'] ?? '' ), 'request' => $b );
			if ( $rid !== '' ) $s['idem'][ 'pp|' . $rid ] = $id;
			self::save( $s );
			return self::answer( 201, self::paypal_sub( $s['paypal'][ $id ] ) );
		}
		if ( preg_match( '#^/v1/billing/subscriptions/(I-[A-Z0-9]+)(/transactions|/cancel)?$#', $path, $m ) ) {
			$o = $s['paypal'][ $m[1] ] ?? null;
			if ( ! $o || ( $o['kind'] ?? '' ) !== 'sub' ) return self::answer( 404, array( 'name' => 'RESOURCE_NOT_FOUND', 'details' => array( array( 'issue' => 'INVALID_RESOURCE_ID' ) ) ) );
			$tail = $m[2] ?? '';
			if ( $method === 'GET' && $tail === '' ) return self::answer( 200, self::paypal_sub( $o ) );
			if ( $method === 'GET' && $tail === '/transactions' ) {
				parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
				if ( empty( $q['start_time'] ) || empty( $q['end_time'] ) ) return $bad( 'MISSING_REQUIRED_PARAMETER', 400 );
				$a = strtotime( $q['start_time'] ); $z = strtotime( $q['end_time'] );
				$tx = array_values( array_filter( $o['tx'], function ( $t ) use ( $a, $z ) { $w = strtotime( $t['time'] ); return $w >= $a && $w <= $z; } ) );
				return self::answer( 200, array( 'transactions' => $tx, 'total_items' => count( $tx ), 'total_pages' => 1 ) );
			}
			if ( $method === 'POST' && $tail === '/cancel' ) {
				if ( in_array( $o['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ) return $bad( 'SUBSCRIPTION_STATUS_INVALID' );
				$o['status'] = 'CANCELLED'; $o['updated'] = time(); $o['next'] = null;
				$s['paypal'][ $m[1] ] = $o;
				self::save( $s );
				return self::answer( 204, '' );
			}
		}
		return self::answer( 404, array( 'name' => 'NOT_FOUND' ) );
	}

	private static function pp_period( array $c ) {
		return array( 'DAY' => 86400, 'WEEK' => 7 * 86400, 'MONTH' => 30 * 86400, 'YEAR' => 365 * 86400 )[ $c['frequency']['interval_unit'] ] * (int) $c['frequency']['interval_count'];
	}

	/** The payer approves (the fake hosted page): the subscription starts and takes its setup fee and first cycle. */
	public static function paypal_sub_pay( $id, $decline = false ) {
		$s = self::state();
		$o = $s['paypal'][ $id ] ?? null;
		if ( ! $o || ( $o['kind'] ?? '' ) !== 'sub' || $o['status'] !== 'APPROVAL_PENDING' ) return false;
		$cy = $o['plan']['billing_cycles'];
		$cur = $o['plan']['currency'];
		$now = time() - 2 * 86400; // approved two days ago, so the renewals made now are well after the first payment
		$o['create_time'] = $now - 60;
		$sf = $o['plan']['payment_preferences']['setup_fee']['value'] ?? null;
		if ( $sf !== null && (float) $sf > 0 ) $o['tx'][] = self::pp_tx( $decline ? 'DECLINED' : 'COMPLETED', $sf, $cur, $now );
		if ( $decline && $sf !== null ) { $o['status'] = 'CANCELLED'; $s['paypal'][ $id ] = $o; self::save( $s ); return true; }
		$o['status'] = 'ACTIVE';
		$o['done'] = array_fill( 0, count( $cy ), 0 );
		$p0 = $cy[0]['pricing_scheme']['fixed_price']['value'] ?? null;
		if ( $p0 !== null ) $o['tx'][] = self::pp_tx( 'COMPLETED', $p0, $cur, $now + 5 );
		$o['done'][0] = $p0 !== null ? 1 : 0;
		$o['next'] = $now + self::pp_period( $cy[0] );
		$o['updated'] = $now;
		$s['paypal'][ $id ] = $o;
		self::save( $s );
		return true;
	}

	/** The next cycle is charged (COMPLETED) or the charge is declined. @return string the transaction id */
	public static function paypal_renew( $id, $status = 'paid' ) {
		$s = self::state();
		$o = $s['paypal'][ $id ] ?? null;
		if ( ! $o || ( $o['kind'] ?? '' ) !== 'sub' || $o['status'] !== 'ACTIVE' ) return '';
		$cy = $o['plan']['billing_cycles'];
		$k = 0;
		foreach ( $cy as $i => $c ) { $k = $i; if ( (int) $c['total_cycles'] === 0 || $o['done'][ $i ] < (int) $c['total_cycles'] ) break; }
		// A free trial cycle passes without a charge.
		if ( ! isset( $cy[ $k ]['pricing_scheme'] ) ) { $o['done'][ $k ]++; $k++; }
		$c = $cy[ $k ];
		$at = max( time(), (int) $o['next'] ) - 60;
		$at = min( $at, time() );
		$tx = self::pp_tx( $status === 'paid' ? 'COMPLETED' : 'DECLINED', $c['pricing_scheme']['fixed_price']['value'], $o['plan']['currency'], $at );
		$o['tx'][] = $tx;
		if ( $status === 'paid' ) {
			$o['done'][ $k ]++; $o['failed'] = 0; $o['outstanding'] = 0;
			$o['next'] = (int) $o['next'] + self::pp_period( $c );
			$last = count( $cy ) - 1;
			if ( (int) $cy[ $last ]['total_cycles'] > 0 && $o['done'][ $last ] >= (int) $cy[ $last ]['total_cycles'] ) { $o['status'] = 'EXPIRED'; $o['next'] = null; $o['updated'] = time(); }
		} else {
			$o['failed']++; $o['outstanding'] = (float) $c['pricing_scheme']['fixed_price']['value'];
			if ( $o['failed'] >= (int) ( $o['plan']['payment_preferences']['payment_failure_threshold'] ?? 0 ) && (int) ( $o['plan']['payment_preferences']['payment_failure_threshold'] ?? 0 ) > 0 ) $o['status'] = 'SUSPENDED';
		}
		$s['paypal'][ $id ] = $o;
		self::save( $s );
		return $tx['id'];
	}

	private static function pp_tx( $status, $value, $cur, $at ) {
		return array( 'id' => self::id( '', 17, 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789' ), 'status' => $status, 'time' => gmdate( 'Y-m-d\TH:i:s\Z', $at ),
			'amount_with_breakdown' => array( 'gross_amount' => array( 'currency_code' => $cur, 'value' => (string) $value ), 'net_amount' => array( 'currency_code' => $cur, 'value' => (string) $value ) ), 'payer_email' => 'payer@example.test' );
	}

	private static function paypal_sub( array $o ) {
		$ce = array();
		foreach ( $o['plan']['billing_cycles'] as $i => $c ) {
			$done = (int) ( $o['done'][ $i ] ?? 0 );
			$ce[] = array( 'tenure_type' => $c['tenure_type'], 'sequence' => $c['sequence'], 'cycles_completed' => $done, 'cycles_remaining' => (int) $c['total_cycles'] === 0 ? 0 : max( 0, (int) $c['total_cycles'] - $done ), 'total_cycles' => (int) $c['total_cycles'] );
		}
		$a = array( 'id' => $o['id'], 'plan_id' => $o['plan']['id'], 'status' => $o['status'], 'custom_id' => $o['custom_id'], 'create_time' => gmdate( 'Y-m-d\TH:i:s\Z', $o['create_time'] ), 'status_update_time' => gmdate( 'Y-m-d\TH:i:s\Z', $o['updated'] ),
			'subscriber' => array( 'email_address' => 'payer@example.test', 'payer_id' => $o['payer'] ) );
		if ( $o['status'] === 'APPROVAL_PENDING' ) $a['links'] = array( array( 'rel' => 'approve', 'href' => self::page( 'paypal', $o['id'] ), 'method' => 'GET' ), array( 'rel' => 'self', 'href' => 'https://api-m.sandbox.paypal.com/v1/billing/subscriptions/' . $o['id'], 'method' => 'GET' ) );
		else $a['billing_info'] = array( 'cycle_executions' => $ce, 'failed_payments_count' => (int) $o['failed'], 'outstanding_balance' => array( 'currency_code' => $o['plan']['currency'], 'value' => number_format( (float) $o['outstanding'], 2, '.', '' ) ),
			'next_billing_time' => $o['next'] ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $o['next'] ) : null );
		return $a;
	}

	private static function paypal_order( array $o ) {
		$pu = array( 'reference_id' => $o['custom_id'], 'custom_id' => $o['custom_id'], 'amount' => $o['amount'] );
		if ( $o['capture_id'] !== '' ) $pu['payments'] = array( 'captures' => array( array( 'id' => $o['capture_id'], 'status' => $o['capture'], 'amount' => $o['amount'], 'create_time' => '2026-11-18T10:00:00Z' ) ), 'refunds' => $o['refunds'] );
		return array( 'id' => $o['id'], 'status' => $o['status'], 'intent' => 'CAPTURE', 'purchase_units' => array( $pu ),
			'links' => array( array( 'href' => 'https://api-m.sandbox.paypal.com/v2/checkout/orders/' . $o['id'], 'rel' => 'self', 'method' => 'GET' ), array( 'href' => self::page( 'paypal', $o['id'] ), 'rel' => 'payer-action', 'method' => 'GET' ) ) );
	}

	/* ------------------------------------------------------------------ ZarinPal */

	private static function http_zarinpal( $method, $path, $h, $raw, $url ) {
		$b = json_decode( $raw, true );
		$b = is_array( $b ) ? $b : array();
		$s = self::state();
		if ( (string) ( $b['merchant_id'] ?? '' ) !== self::zarinpal_merchant() ) return self::answer( 200, array( 'data' => array(), 'errors' => array( 'code' => -11, 'message' => 'Terminal is not valid, please check merchant_id or ip address.', 'validations' => array() ) ) );
		if ( $path === '/pg/v4/payment/request.json' ) {
			// v4 takes currency IRR (default) or IRT; the floor is 1,000 rials = 100 toman (QA r6 G1-4).
			$cur = strtoupper( (string) ( $b['currency'] ?? 'IRR' ) );
			if ( ! in_array( $cur, array( 'IRR', 'IRT' ), true ) ) return self::answer( 200, array( 'data' => array(), 'errors' => array( 'code' => -9, 'message' => 'The input params invalid, validation error.', 'validations' => array( array( 'currency' => 'The selected currency is invalid.' ) ) ) ) );
			$floor = $cur === 'IRT' ? 100 : 1000;
			if ( (int) ( $b['amount'] ?? 0 ) < $floor ) return self::answer( 200, array( 'data' => array(), 'errors' => array( 'code' => -9, 'message' => 'The input params invalid, validation error.', 'validations' => array( array( 'amount' => 'The amount must be at least ' . $floor . '.' ) ) ) ) );
			$id = self::id( 'A', 35, '0123456789' );
			$s['zarinpal'][ $id ] = array( 'id' => $id, 'amount' => (int) $b['amount'], 'status' => 'IN_BANK', 'verified' => 0, 'callback' => (string) ( $b['callback_url'] ?? '' ), 'request' => $b, 'live' => strpos( $url, 'sandbox' ) === false );
			self::save( $s );
			return self::answer( 200, array( 'data' => array( 'code' => 100, 'message' => 'Success', 'authority' => $id, 'fee_type' => 'Merchant', 'fee' => 100 ), 'errors' => array() ) );
		}
		$a = (string) ( $b['authority'] ?? '' );
		if ( ! isset( $s['zarinpal'][ $a ] ) ) return self::answer( 200, array( 'data' => array(), 'errors' => array( 'code' => -54, 'message' => 'Invalid authority.', 'validations' => array() ) ) );
		$z = $s['zarinpal'][ $a ];
		if ( $path === '/pg/v4/payment/inquiry.json' ) return self::answer( 200, array( 'data' => array( 'status' => $z['verified'] && $z['status'] === 'PAID' ? 'VERIFIED' : $z['status'], 'code' => 100, 'message' => 'Success' ), 'errors' => array() ) );
		if ( $path === '/pg/v4/payment/verify.json' ) {
			if ( ! in_array( $z['status'], array( 'PAID' ), true ) ) return self::answer( 200, array( 'data' => array(), 'errors' => array( 'code' => -51, 'message' => 'Session is not valid, session is not active paid try.', 'validations' => array() ) ) );
			if ( (int) ( $b['amount'] ?? 0 ) !== $z['amount'] ) return self::answer( 200, array( 'data' => array(), 'errors' => array( 'code' => -50, 'message' => 'Session is not valid, amounts values is not the same.', 'validations' => array() ) ) );
			$code = $z['verified'] ? 101 : 100;
			$s['zarinpal'][ $a ]['verified'] = 1;
			self::save( $s );
			return self::answer( 200, array( 'data' => array( 'code' => $code, 'message' => $code === 100 ? 'Paid' : 'Verified', 'card_hash' => md5( $a ), 'card_pan' => '502229******5995', 'ref_id' => 201 + crc32( $a ) % 100000, 'fee_type' => 'Merchant', 'fee' => 100 ), 'errors' => array() ) );
		}
		return self::answer( 404, array( 'errors' => array( 'code' => -1, 'message' => 'not found (fake)' ) ) );
	}

	/* ------------------------------------------------------------------ e2e: the hosted pages */

	public static function routes() {
		register_rest_route( 'efb-e2e/v1', 'payout-checkout', array( 'methods' => array( 'GET', 'POST' ), 'callback' => array( __CLASS__, 'checkout' ), 'permission_callback' => '__return_true' ) );
	}

	/** Pay / Fail / Cancel, then back to the site the way each provider sends the visitor back. */
	public static function checkout( $r ) {
		$gw = (string) $r->get_param( 'gw' );
		$id = (string) $r->get_param( 'id' );
		$c = in_array( $gw, array( 'stripe', 'paypal', 'zarinpal' ), true ) ? self::get( $gw, $id ) : null;
		if ( ! $c ) return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		if ( $r->get_method() === 'POST' ) {
			$out = (string) $r->get_param( 'outcome' );
			$to = '';
			if ( $gw === 'stripe' ) {
				if ( $c['status'] === 'expired' && $out !== 'cancel' ) return new WP_REST_Response( array( 'error' => 'This Checkout Session has expired.' ), 410 );
				if ( $out === 'pay' ) self::stripe_pay( $id );
				// A declined payment ends the session unpaid (as an async method that failed: checkout.session.async_payment_failed).
				if ( $out === 'fail' ) self::update( 'stripe', $id, array( 'status' => 'complete', 'payment_status' => 'unpaid', 'pi_status' => 'requires_payment_method', 'last_error' => 'card_declined' ) );
				$to = $out === 'cancel' ? $c['cancel_url'] : str_replace( '{CHECKOUT_SESSION_ID}', $id, $c['success_url'] );
			} elseif ( $gw === 'paypal' ) {
				if ( ( $c['kind'] ?? '' ) === 'sub' ) {
					if ( $out !== 'cancel' ) self::paypal_sub_pay( $id, $out === 'fail' );
					$to = $out === 'cancel' ? $c['cancel_url'] : add_query_arg( array( 'subscription_id' => $id, 'ba_token' => 'BA-EFBFAKE', 'token' => 'EFBFAKETOKEN' ), $c['return_url'] );
				} else {
				if ( $out === 'pay' ) self::update( 'paypal', $id, array( 'status' => 'APPROVED', 'decline' => 0 ) );
				if ( $out === 'fail' ) self::update( 'paypal', $id, array( 'status' => 'APPROVED', 'decline' => 1 ) );
				$to = $out === 'cancel' ? $c['cancel_url'] : add_query_arg( array( 'token' => $id, 'PayerID' => 'EFBFAKEPAYER' ), $c['return_url'] );
				}
			} else {
				if ( $out === 'pay' ) self::update( 'zarinpal', $id, array( 'status' => 'PAID' ) );
				if ( $out === 'fail' || $out === 'cancel' ) self::update( 'zarinpal', $id, array( 'status' => 'FAILED' ) );
				$to = add_query_arg( array( 'Authority' => $id, 'Status' => $out === 'pay' ? 'OK' : 'NOK' ), $c['callback'] );
			}
			$res = new WP_REST_Response( null, 303 );
			$res->header( 'Location', $to );
			return $res;
		}
		$amount = $gw === 'stripe' ? ( $c['amount'] . ' ' . strtoupper( $c['currency'] ) . ' (minor)' ) : ( $gw === 'paypal' ? $c['amount']['value'] . ' ' . $c['amount']['currency_code'] : $c['amount'] . ' ' . ( $c['request']['currency'] ?? 'IRR' ) );
		$names = array( 'stripe' => 'Stripe Checkout', 'paypal' => 'PayPal', 'zarinpal' => 'ZarinPal' );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Fake ' . esc_html( $names[ $gw ] ) . '</title></head><body>'
			. '<h1>Fake ' . esc_html( $names[ $gw ] ) . '</h1><p>Amount: <strong id="amount">' . esc_html( $amount ) . '</strong></p>'
			. '<form method="post" action="' . esc_url( rest_url( 'efb-e2e/v1/payout-checkout' ) ) . '"><input type="hidden" name="gw" value="' . esc_attr( $gw ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">'
			. '<button id="pay" name="outcome" value="pay">Pay</button> <button id="fail" name="outcome" value="fail">Fail</button> <button id="cancel" name="outcome" value="cancel">Cancel</button></form></body></html>';
		exit;
	}
}
