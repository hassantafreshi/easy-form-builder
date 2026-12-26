<?php
/**
 * PAY00 §21: the reference / test gateway "efbmock". Not part of the shipped plugin: it lives in
 * tests/ and is registered by the unit tests (tests/pay-test-db.php) and by the e2e site's
 * mu-plugin (tests/e2e-wp/mu-plugins/efb-e2e.php, through tests/payments-mock/mock-efb.php) with
 * the normal efb_register_payment_gateways hook, exactly like a gateway add-on.
 *
 * It is written exactly like a gateway add-on (it only uses the public contract: Gateway,
 * Settings, $this->request()), so it proves an add-on can plug in through the registry. Its
 * "provider" is Mock_Provider: a pre_http_request handler for https://mock.efb.invalid that keeps
 * payments in an option, plus a hosted checkout page at Emsfb/v1/payments/mock/checkout with
 * "Pay" and "Fail" buttons. No request ever leaves the machine.
 *
 * Webhooks: JSON {id, type, data:{id}} signed with X-Mock-Signature = hex(HMAC-SHA256(body,
 * webhook_secret)). The gateway verifies the signature and then asks the provider (refetch).
 *
 * P2-PAY-B: native subscriptions. create() with Checkout_Context::$recurring also creates a subscription at the
 * provider (POST /v1/subscriptions: first payment = the payment row's amount, then renewal_minor every interval);
 * the provider starts it when the first payment is paid. Tests add renewals (Mock_Provider::renew()), end or cancel
 * it, and send webhooks {id, type, data:{id: charge, subscription: msub_…}}. Option efb_mock_recur_opts narrows
 * recurring_options() (tests of a gateway that cannot do a setting).
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mock_Gateway extends Gateway {

	const HOST = 'mock.efb.invalid';

	/** The last Checkout_Context create() received (tests read it; nothing is written anywhere). */
	public static $last_ctx = null;

	public function slug() { return 'efbmock'; }
	public function addon_key() { return ''; }
	public function label() { return __( 'Test gateway', 'easy-form-builder' ); }

	public function supports() {
		return array(
			'flows'          => array( 'redirect' ),
			'refund'         => true,
			'partial_refund' => true,
			'recurring'      => 'native',
			'authorize'      => false,
			'currencies'     => array(),
			'countries'      => array(),
			'min_minor'      => array( 'EUR' => 30, 'USD' => 50 ),
			'max_minor'      => array( 'EUR' => 2000000 ),
			'webhook_auth'   => 'signature',
		);
	}

	public function settings_schema() {
		return array(
			array( 'key' => 'api_key', 'type' => 'secret', 'per_mode' => true, 'required' => true, 'label' => __( 'API key', 'easy-form-builder' ), 'pattern' => '^mock_(test|live)_[A-Za-z0-9]{6,}$', 'help' => 'mock_test_… / mock_live_…' ),
			array( 'key' => 'webhook_secret', 'type' => 'secret', 'per_mode' => true, 'required' => true, 'label' => __( 'Webhook signing secret', 'easy-form-builder' ) ),
		);
	}

	public function api_hosts() { return array( self::HOST ); }

	public function methods( Settings $s ) {
		return array( array( 'card', __( 'Card', 'easy-form-builder' ) ), array( 'ideal', 'iDEAL' ) );
	}

	private function auth( Settings $s, $mode = null ) {
		return array( 'Authorization' => 'Bearer ' . (string) $s->secret( 'api_key', $mode ) );
	}

	public function test_connection( Settings $s, $mode ) {
		$key = (string) $s->secret( 'api_key', $mode );
		if ( $key !== '' && strpos( $key, 'mock_' . $mode . '_' ) !== 0 ) {
			return Result::fail( 'wrong_mode', sprintf( __( 'This key is not a %s key.', 'easy-form-builder' ), $mode === 'live' ? 'Live' : 'Test' ) );
		}
		$r = $this->request( 'GET', 'https://' . self::HOST . '/v1/ping', array( 'headers' => $this->auth( $s, $mode ), 'timeout' => 8 ) );
		return $r['ok'] ? Result::ok( 'Connected: the mock provider answered (' . $mode . ').' ) : Result::fail( $r['error'] );
	}

	/** Notices and an extra button on the settings card (PAY00 optional hooks). */
	public function settings_notices( Settings $s ) {
		return array( array( 'level' => 'info', 'm' => 'Test gateway: no real money moves.' ) );
	}

	public function settings_actions( Settings $s ) {
		return array( array( 'id' => 'ping', 'label' => 'Ping the mock provider' ) );
	}

	public function run_settings_action( $action, Settings $s, $mode ) {
		return $action === 'ping' ? $this->test_connection( $s, $mode ) : Result::unsupported();
	}

	public function cancel( Payment $p, Settings $s ) {
		if ( $p->gateway_ref === '' ) return Result::fail( 'no_ref' );
		if ( get_option( 'efb_mock_no_cancel' ) ) return Result::unsupported(); // a provider without a way to close an open payment
		if ( get_option( 'efb_mock_provider_down' ) ) return Result::fail( 'network' );
		$all = Mock_Provider::all();
		$at = isset( $all[ $p->gateway_ref ] ) ? $all[ $p->gateway_ref ]['status'] : '';
		// As the real ones: only an order nobody has paid can be closed.
		if ( ! in_array( $at, array( 'open', 'canceled' ), true ) ) return Result::fail( 'not_open' );
		if ( $at === 'open' ) Mock_Provider::set_status( $p->gateway_ref, 'canceled' );
		return Result::ok();
	}

	public function create( Payment $p, Settings $s, Checkout_Context $ctx ) {
		self::$last_ctx = $ctx;
		if ( $ctx->client_token === 'tok_declined' ) return Create_Result::fail( 'card_declined', 'mock: declined token' )->for_visitor( 'The test card was declined.' );
		$r = $this->request( 'POST', 'https://' . self::HOST . '/v1/payments', array(
			'headers' => array_merge( $this->auth( $s ), array( 'Idempotency-Key' => $p->idem_key ) ),
			'body'    => array(
				'cardToken'   => $ctx->client_token,
				'payer'       => array( 'email' => isset( $ctx->payer['email'] ) ? $ctx->payer['email'] : '', 'name' => isset( $ctx->payer['name'] ) ? $ctx->payer['name'] : '' ),
				'amount'      => array( 'value' => $this->format_amount( $p->amount_minor, $p->currency ), 'currency' => $p->currency ),
				'description' => $ctx->description,
				'redirectUrl' => $ctx->return_url,
				'webhookUrl'  => $ctx->webhook_url,
				'method'      => $ctx->method,
				'metadata'    => $ctx->metadata,
			),
		) );
		if ( ! $r['ok'] || ! is_array( $r['json'] ) || empty( $r['json']['id'] ) ) return Create_Result::fail( $r['error'] ?: 'bad_response' );
		$res = Create_Result::redirect( $r['json']['id'], (string) $r['json']['checkoutUrl'] );
		$res->status = 'pending';
		if ( is_array( $ctx->recurring ) ) {
			$rc = $ctx->recurring;
			$sr = $this->request( 'POST', 'https://' . self::HOST . '/v1/subscriptions', array(
				'headers' => array_merge( $this->auth( $s ), array( 'Idempotency-Key' => 'sub-' . $p->idem_key ) ),
				'body'    => array( 'first_payment' => $r['json']['id'], 'interval' => $rc['interval'], 'count' => (int) $rc['count'], 'trial_days' => (int) $rc['trial_days'],
					'first' => array( 'value' => $this->format_amount( $p->amount_minor, $p->currency ), 'currency' => $p->currency ),
					'renewal' => array( 'value' => $this->format_amount( (int) $rc['renewal_minor'], $p->currency ), 'currency' => $p->currency ),
					'setup_fee_minor' => (int) $rc['setup_fee_minor'], 'label' => (string) $rc['label'], 'metadata' => $ctx->metadata ),
			) );
			if ( ! $sr['ok'] || ! is_array( $sr['json'] ) || empty( $sr['json']['id'] ) ) return Create_Result::fail( $sr['error'] ?: 'bad_response' );
			$res->sub_ref = (string) $sr['json']['id'];
		}
		return $res;
	}

	public function fetch( Payment $p, Settings $s ) {
		$r = $this->request( 'GET', 'https://' . self::HOST . '/v1/payments/' . rawurlencode( $p->gateway_ref ), array( 'headers' => $this->auth( $s ), 'timeout' => 8 ) );
		if ( ! $r['ok'] || ! is_array( $r['json'] ) ) return Remote_State::error( $r['error'] ?: 'bad_response' );
		$j = $r['json'];
		// The answer must be this payment's: another payment's or another mode's is never applied.
		if ( isset( $j['metadata']['efb_uid'] ) && (string) $j['metadata']['efb_uid'] !== $p->uid ) return Remote_State::mismatch( 'mismatch_uid' );
		if ( isset( $j['mode'] ) && $j['mode'] !== $p->mode ) return Remote_State::mismatch( 'mismatch_mode' );
		$map = array( 'open' => 'pending', 'pending' => 'pending', 'processing' => 'pending', 'authorized' => 'authorized', 'paid' => 'paid', 'failed' => 'failed', 'canceled' => 'canceled', 'expired' => 'expired', 'refunded' => 'refunded' );
		$status = isset( $j['status'], $map[ $j['status'] ] ) ? $map[ $j['status'] ] : 'pending';
		$cur = isset( $j['amount']['currency'] ) ? (string) $j['amount']['currency'] : '';
		$amount = isset( $j['amount']['value'] ) ? Money::from_decimal( (string) $j['amount']['value'], $cur ) : null;
		$refunds = array();
		$refunded = 0;
		foreach ( isset( $j['refunds'] ) && is_array( $j['refunds'] ) ? $j['refunds'] : array() as $rf ) {
			$refunds[] = array( 'ref' => (string) $rf['id'], 'status' => (string) $rf['status'], 'amount_minor' => (int) $rf['amount_minor'] );
			if ( $rf['status'] === 'refunded' ) $refunded += (int) $rf['amount_minor'];
		}
		if ( $status === 'paid' && $refunded > 0 && $amount ) $status = $refunded >= $amount ? 'refunded' : 'partially_refunded';
		return Remote_State::of( $status, $amount, $cur, array( 'processing' => isset( $j['status'] ) && $j['status'] === 'processing', 'sub_ref' => isset( $j['subscription'] ) ? (string) $j['subscription'] : '', 'paid_at' => isset( $j['paidAt'] ) ? $j['paidAt'] : null, 'method' => isset( $j['method'] ) ? (string) $j['method'] : '', 'refunded_minor' => $refunded, 'refunds' => $refunds, 'raw' => Redactor::redact( $j ) ) );
	}

	public function parse_webhook( \WP_REST_Request $r, Settings $s ) {
		$body = (string) $r->get_body();
		$j = json_decode( $body, true );
		if ( ! is_array( $j ) || empty( $j['data']['id'] ) ) return null;
		$sig = (string) $r->get_header( 'x_mock_signature' );
		$ok = false;
		foreach ( array( 'test', 'live' ) as $mode ) {
			$secret = (string) $s->secret( 'webhook_secret', $mode );
			if ( $secret !== '' && $sig !== '' && hash_equals( hash_hmac( 'sha256', $body, $secret ), $sig ) ) { $ok = true; break; }
		}
		if ( ! $ok ) return Webhook_Event::rejected( array( 'id' => isset( $j['id'] ) ? (string) $j['id'] : '' ) );
		return new Webhook_Event( array(
			'verified'      => true,
			'gateway_ref'   => (string) $j['data']['id'],
			'event_id'      => isset( $j['id'] ) ? (string) $j['id'] : '',
			'type'          => isset( $j['type'] ) ? (string) $j['type'] : '',
			'sub_ref'       => isset( $j['data']['subscription'] ) ? (string) $j['data']['subscription'] : '',
			'needs_refetch' => true,
			'payload'       => Redactor::redact( $j ),
		) );
	}

	public function refund( Payment $p, $amount_minor, $reason, Settings $s ) {
		$r = $this->request( 'POST', 'https://' . self::HOST . '/v1/refunds', array(
			'headers' => array_merge( $this->auth( $s ), array( 'Idempotency-Key' => hash( 'sha256', $p->uid . '|' . $amount_minor . '|' . $p->refunded_minor ) ) ),
			'body'    => array( 'payment' => $p->gateway_ref, 'amount' => array( 'value' => $this->format_amount( $amount_minor, $p->currency ), 'currency' => $p->currency ) ),
		) );
		if ( ! $r['ok'] || ! is_array( $r['json'] ) ) return Refund_Result::fail( $r['error'] ?: 'bad_response' );
		$res = Refund_Result::ok();
		$res->status = (string) $r['json']['status'] === 'pending' ? 'pending' : 'refunded';
		$res->gateway_ref = (string) $r['json']['id'];
		return $res;
	}

	public function dashboard_url( Payment $p ) {
		return '';
	}

	/* ---- P2-PAY-B: subscriptions ---- */

	public function recurring_options( Settings $s ) {
		$o = array( 'intervals' => array( 'day', 'week', 'month', 'year' ), 'trial' => true, 'setup_fee' => true, 'coupon_every' => true, 'zero_first' => true, 'count' => 'end_after', 'max_count' => 0, 'portal' => false );
		$x = get_option( 'efb_mock_recur_opts' );
		return is_array( $x ) ? array_merge( $o, $x ) : $o;
	}

	public function fetch_subscription( Payment $p, Settings $s ) {
		if ( $p->gateway_sub_ref === '' ) return Subscription_State::error( 'no_ref' );
		$r = $this->request( 'GET', 'https://' . self::HOST . '/v1/subscriptions/' . rawurlencode( $p->gateway_sub_ref ), array( 'headers' => $this->auth( $s, $p->mode ), 'timeout' => 8 ) );
		if ( ! $r['ok'] || ! is_array( $r['json'] ) ) return Subscription_State::error( $r['error'] ?: 'bad_response' );
		$j = $r['json'];
		if ( isset( $j['metadata']['efb_uid'] ) && (string) $j['metadata']['efb_uid'] !== $p->uid ) return Subscription_State::mismatch( 'mismatch_uid' );
		$map = array( 'incomplete' => 'pending', 'trialing' => 'trialing', 'active' => 'active', 'past_due' => 'past_due', 'canceled' => 'canceled' );
		$charges = array();
		foreach ( (array) $j['charges'] as $c ) {
			$charges[] = array( 'ref' => (string) $c['id'], 'status' => (string) $c['status'], 'amount_minor' => (int) Money::from_decimal( (string) $c['amount']['value'], (string) $c['amount']['currency'] ),
				'currency' => (string) $c['amount']['currency'], 'paid_at' => isset( $c['paidAt'] ) ? strtotime( $c['paidAt'] ) : null, 'first' => ! empty( $c['first'] ) );
		}
		return Subscription_State::of( isset( $map[ $j['status'] ] ) ? $map[ $j['status'] ] : 'pending', array( 'next_at' => isset( $j['next_at'] ) ? (int) $j['next_at'] : null,
			'canceled_at' => isset( $j['canceled_at'] ) ? (int) $j['canceled_at'] : null, 'cancel_at_period_end' => ! empty( $j['cancel_at_period_end'] ), 'charges' => $charges, 'customer_ref' => 'mcus_1',
			'ends_at' => ! empty( $j['ends_at'] ) ? (int) $j['ends_at'] : null ) );
	}

	/** P2 review 2 S9: the provider ends the subscription by itself after $plan['count'] payments. */
	public function end_after( Payment $p, Settings $s, array $plan ) {
		$r = $this->request( 'POST', 'https://' . self::HOST . '/v1/subscriptions/' . rawurlencode( $p->gateway_sub_ref ) . '/end', array( 'headers' => $this->auth( $s, $p->mode ), 'body' => array( 'count' => (int) $plan['count'] ) ) );
		return $r['ok'] ? Result::ok() : Result::fail( $r['error'] ?: 'bad_response' );
	}

	public function cancel_subscription( Payment $p, Settings $s, $at_period_end = false ) {
		$r = $this->request( 'POST', 'https://' . self::HOST . '/v1/subscriptions/' . rawurlencode( $p->gateway_sub_ref ) . '/cancel', array( 'headers' => $this->auth( $s, $p->mode ), 'body' => array( 'at_period_end' => (bool) $at_period_end ) ) );
		return $r['ok'] ? Result::ok() : Result::fail( $r['error'] ?: 'bad_response' );
	}
}

/**
 * The fake provider behind https://mock.efb.invalid (pre_http_request). Payments live in the
 * option efb_mock_provider. The option efb_mock_provider_down = 1 answers every call with a
 * network error (tests of 503 / retry).
 */
class Mock_Provider {

	const OPTION = 'efb_mock_provider';

	public static function register() {
		add_filter( 'pre_http_request', array( __CLASS__, 'http' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function all() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function save( array $all ) {
		update_option( self::OPTION, $all, false );
	}

	/** Sets the status of a refund at the provider (tests: a pending refund confirmed or declined later). */
	public static function set_refund( $payment_id, $refund_id, $status ) {
		$all = self::all();
		if ( ! isset( $all[ $payment_id ]['refunds'] ) ) return false;
		foreach ( $all[ $payment_id ]['refunds'] as $i => $rf ) {
			if ( $rf['id'] === $refund_id ) $all[ $payment_id ]['refunds'][ $i ]['status'] = $status;
		}
		self::save( $all );
		return true;
	}

	/** Sets the provider-side state (the checkout page and the tests use it). */
	public static function set_status( $id, $status, $amount = null ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) return false;
		$all[ $id ]['status'] = $status;
		if ( $status === 'paid' ) $all[ $id ]['paidAt'] = gmdate( 'c' );
		if ( $amount !== null ) $all[ $id ]['amount']['value'] = (string) $amount;
		self::save( $all );
		if ( $status === 'paid' ) self::start_sub( $id );
		return true;
	}

	const SUBS = 'efb_mock_provider_subs';

	public static function subs() {
		$v = get_option( self::SUBS, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function save_subs( array $subs ) {
		update_option( self::SUBS, $subs, false );
	}

	private static function period( $iv ) {
		return array( 'day' => 86400, 'week' => 7 * 86400, 'month' => 30 * 86400, 'year' => 365 * 86400 )[ $iv ];
	}

	/** The first payment was paid: the subscription starts (trialing with a trial, else active). */
	private static function start_sub( $payment_id ) {
		$subs = self::subs();
		foreach ( $subs as $id => $sb ) {
			if ( $sb['first_payment'] !== $payment_id || $sb['status'] !== 'incomplete' ) continue;
			$now = Store::time();
			$subs[ $id ]['status'] = $sb['trial_days'] > 0 ? 'trialing' : 'active';
			$subs[ $id ]['next_at'] = $now + ( $sb['trial_days'] > 0 ? $sb['trial_days'] * 86400 : self::period( $sb['interval'] ) );
			$subs[ $id ]['charges'][] = array( 'id' => $payment_id, 'status' => 'paid', 'amount' => $sb['first'], 'paidAt' => gmdate( 'c', $now ), 'first' => true );
		}
		self::save_subs( $subs );
	}

	/** Tests: the provider charges a renewal ($status paid | failed | pending); returns the charge id. */
	public static function renew( $sub_id, $status = 'paid', $amount = null ) {
		$subs = self::subs();
		if ( ! isset( $subs[ $sub_id ] ) ) return '';
		$sb = $subs[ $sub_id ];
		$id = 'mch_' . substr( bin2hex( random_bytes( 6 ) ), 0, 10 );
		$amt = $sb['renewal'];
		if ( $amount !== null ) $amt['value'] = (string) $amount;
		array_unshift( $subs[ $sub_id ]['charges'], array( 'id' => $id, 'status' => $status, 'amount' => $amt, 'paidAt' => $status === 'paid' ? gmdate( 'c', Store::time() ) : null ) );
		if ( $status === 'paid' ) { $subs[ $sub_id ]['status'] = 'active'; $subs[ $sub_id ]['next_at'] = (int) $sb['next_at'] + self::period( $sb['interval'] ); }
		if ( $status === 'failed' ) $subs[ $sub_id ]['status'] = 'past_due';
		self::save_subs( $subs );
		return $id;
	}

	/** Tests: a charge's status changes later (pending → paid, paid → refunded). */
	public static function set_charge( $sub_id, $charge_id, $status ) {
		$subs = self::subs();
		foreach ( $subs[ $sub_id ]['charges'] as $i => $c ) {
			if ( $c['id'] === $charge_id ) { $subs[ $sub_id ]['charges'][ $i ]['status'] = $status; if ( $status === 'paid' ) $subs[ $sub_id ]['charges'][ $i ]['paidAt'] = gmdate( 'c', Store::time() ); }
		}
		self::save_subs( $subs );
	}

	/** Tests: the provider's own state (e.g. canceled in its dashboard, or the period ended after a cancel at period end). */
	public static function set_sub( $sub_id, array $fields ) {
		$subs = self::subs();
		if ( ! isset( $subs[ $sub_id ] ) ) return false;
		$subs[ $sub_id ] = array_merge( $subs[ $sub_id ], $fields );
		self::save_subs( $subs );
		return true;
	}

	/** Tests: a signed webhook about a subscription's charge. */
	public static function sub_webhook( $sub_id, $charge_id, $event_id, $type = 'subscription.updated', $secret = 'whs_unit_test_secret' ) {
		$body = json_encode( array( 'id' => $event_id, 'type' => $type, 'data' => array( 'id' => $charge_id !== '' ? $charge_id : $sub_id, 'subscription' => $sub_id ) ) );
		$r = new \WP_REST_Request( 'POST' );
		$r->set_param( 'gateway', 'efbmock' );
		$r->set_body( $body );
		$r->set_header( 'X-Mock-Signature', hash_hmac( 'sha256', $body, $secret ) );
		return $r;
	}

	private static function answer( $code, $body ) {
		return array( 'headers' => array(), 'body' => json_encode( $body ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	}

	public static function http( $pre, $args, $url ) {
		$host = parse_url( (string) $url, PHP_URL_HOST );
		if ( $host !== Mock_Gateway::HOST ) return $pre;
		if ( get_option( 'efb_mock_provider_down' ) ) return new \WP_Error( 'http_request_failed', 'mock provider down' );
		$path = (string) parse_url( (string) $url, PHP_URL_PATH );
		$method = isset( $args['method'] ) ? strtoupper( $args['method'] ) : 'GET';
		$h = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		$key = isset( $h['Authorization'] ) ? substr( (string) $h['Authorization'], 7 ) : '';
		if ( ! preg_match( '/^mock_(test|live)_[A-Za-z0-9]{6,}$/', $key ) ) return self::answer( 401, array( 'error' => 'unauthorized' ) );
		$mode = strpos( $key, 'mock_live_' ) === 0 ? 'live' : 'test';
		$body = isset( $args['body'] ) && is_string( $args['body'] ) ? json_decode( $args['body'], true ) : array();
		$all = self::all();
		if ( $path === '/v1/ping' ) return self::answer( 200, array( 'ok' => true, 'mode' => $mode ) );
		if ( $method === 'POST' && $path === '/v1/payments' ) {
			$slow = (int) get_option( 'efb_mock_slow' ); // ms a slow provider needs to open an order
			if ( $slow > 0 ) { usleep( min( 5000, $slow ) * 1000 ); wp_cache_delete( 'alloptions', 'options' ); wp_cache_delete( self::OPTION, 'options' ); $all = self::all(); }
			$idem = isset( $h['Idempotency-Key'] ) ? (string) $h['Idempotency-Key'] : '';
			foreach ( $all as $p ) {
				if ( $idem !== '' && $p['idem'] === $idem ) return self::answer( 201, $p );
			}
			$id = 'mck_' . substr( bin2hex( random_bytes( 8 ) ), 0, 12 );
			$p = array(
				'id'          => $id,
				'status'      => 'open',
				'mode'        => $mode,
				'amount'      => isset( $body['amount'] ) ? $body['amount'] : array(),
				'description' => isset( $body['description'] ) ? (string) $body['description'] : '',
				'redirectUrl' => isset( $body['redirectUrl'] ) ? (string) $body['redirectUrl'] : '',
				'webhookUrl'  => isset( $body['webhookUrl'] ) ? (string) $body['webhookUrl'] : '',
				'method'      => isset( $body['method'] ) ? (string) $body['method'] : '',
				'metadata'    => isset( $body['metadata'] ) ? $body['metadata'] : array(),
				// Like a real provider: the card token is used, never kept; only proof that it arrived.
				'token_hash'  => isset( $body['cardToken'] ) && $body['cardToken'] !== '' ? hash( 'sha256', (string) $body['cardToken'] ) : '',
				'payer'       => isset( $body['payer'] ) ? $body['payer'] : array(),
				'refunds'     => array(),
				'idem'        => $idem,
				'checkoutUrl' => add_query_arg( 'id', $id, rest_url( 'Emsfb/v1/payments/mock/checkout' ) ),
			);
			$all[ $id ] = $p;
			self::save( $all );
			return self::answer( 201, $p );
		}
		if ( $method === 'POST' && $path === '/v1/subscriptions' ) {
			$subs = self::subs();
			$idem = isset( $h['Idempotency-Key'] ) ? (string) $h['Idempotency-Key'] : '';
			foreach ( $subs as $sb ) {
				if ( $idem !== '' && $sb['idem'] === $idem ) return self::answer( 201, $sb );
			}
			$id = 'msub_' . substr( bin2hex( random_bytes( 8 ) ), 0, 12 );
			$sb = array( 'id' => $id, 'status' => 'incomplete', 'mode' => $mode, 'idem' => $idem, 'charges' => array(), 'next_at' => null, 'canceled_at' => null, 'cancel_at_period_end' => false ) + (array) $body;
			$subs[ $id ] = $sb;
			self::save_subs( $subs );
			if ( isset( $all[ $sb['first_payment'] ] ) ) { $all[ $sb['first_payment'] ]['subscription'] = $id; self::save( $all ); }
			return self::answer( 201, $sb );
		}
		if ( preg_match( '#^/v1/subscriptions/(msub_[a-f0-9]+)(/cancel|/end)?$#', $path, $m ) ) {
			$subs = self::subs();
			if ( ! isset( $subs[ $m[1] ] ) ) return self::answer( 404, array( 'error' => 'not_found' ) );
			if ( $method === 'POST' && isset( $m[2] ) && $m[2] === '/end' ) {
				if ( get_option( 'efb_mock_end_down' ) ) return self::answer( 503, array( 'error' => 'unavailable' ) );
				$subs[ $m[1] ]['ends_at'] = Store::time() + max( 1, (int) ( $body['count'] ?? 1 ) ) * self::period( (string) ( $subs[ $m[1] ]['interval'] ?? 'month' ) );
				$subs[ $m[1] ]['end_calls'] = (int) ( $subs[ $m[1] ]['end_calls'] ?? 0 ) + 1;
				self::save_subs( $subs );
			} elseif ( $method === 'POST' && ! empty( $m[2] ) ) {
				if ( ! empty( $body['at_period_end'] ) ) $subs[ $m[1] ]['cancel_at_period_end'] = true;
				else { $subs[ $m[1] ]['status'] = 'canceled'; $subs[ $m[1] ]['canceled_at'] = Store::time(); $subs[ $m[1] ]['next_at'] = null; }
				self::save_subs( $subs );
			}
			return self::answer( 200, $subs[ $m[1] ] );
		}
		if ( $method === 'GET' && preg_match( '#^/v1/payments/(mck_[a-f0-9]+)$#', $path, $m ) ) {
			$slow = (int) get_option( 'efb_mock_slow_ask' ); // ms a slow provider needs to say how an order stands
			if ( $slow > 0 ) { usleep( min( 5000, $slow ) * 1000 ); wp_cache_delete( 'alloptions', 'options' ); wp_cache_delete( self::OPTION, 'options' ); $all = self::all(); }
			return isset( $all[ $m[1] ] ) ? self::answer( 200, $all[ $m[1] ] ) : self::answer( 404, array( 'error' => 'not_found' ) );
		}
		if ( $method === 'POST' && $path === '/v1/refunds' ) {
			$pid = isset( $body['payment'] ) ? (string) $body['payment'] : '';
			if ( ! isset( $all[ $pid ] ) || $all[ $pid ]['status'] !== 'paid' && $all[ $pid ]['status'] !== 'refunded' ) return self::answer( 422, array( 'error' => 'not_refundable' ) );
			// Option efb_mock_refund_status = pending: the provider accepts the refund and settles it later.
			$st = get_option( 'efb_mock_refund_status' ) === 'pending' ? 'pending' : 'refunded';
			$rf = array( 'id' => 're_' . substr( bin2hex( random_bytes( 6 ) ), 0, 10 ), 'status' => $st, 'amount_minor' => isset( $body['amount']['value'] ) ? (int) Money::from_decimal( (string) $body['amount']['value'], (string) $body['amount']['currency'] ) : 0 );
			$all[ $pid ]['refunds'][] = $rf;
			self::save( $all );
			return self::answer( 201, $rf );
		}
		return self::answer( 404, array( 'error' => 'not_found' ) );
	}

	public static function routes() {
		register_rest_route( 'Emsfb/v1', 'payments/mock/checkout', array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => array( __CLASS__, 'checkout' ),
			'permission_callback' => '__return_true',
		) );
	}

	private static function token( $id ) {
		return substr( hash_hmac( 'sha256', 'mock-checkout|' . $id, wp_salt( 'nonce' ) ), 0, 24 );
	}

	/** The hosted payment page of the fake provider. */
	public static function checkout( \WP_REST_Request $r ) {
		$id = (string) $r->get_param( 'id' );
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) return new \WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		$p = $all[ $id ];
		$closed = in_array( $p['status'], array( 'canceled', 'expired' ), true ); // as the real ones: a closed order takes no payment
		if ( $r->get_method() === 'POST' ) {
			if ( ! hash_equals( self::token( $id ), (string) $r->get_param( 't' ) ) ) return new \WP_REST_Response( array( 'error' => 'bad_token' ), 403 );
			if ( $closed ) return new \WP_REST_Response( array( 'error' => 'order_closed' ), 410 );
			$outcome = (string) $r->get_param( 'outcome' );
			if ( in_array( $outcome, array( 'paid', 'failed', 'canceled' ), true ) ) self::set_status( $id, $outcome );
			$res = new \WP_REST_Response( null, 303 );
			$res->header( 'Location', $outcome === 'canceled' ? add_query_arg( 'c', '1', $p['redirectUrl'] ) : $p['redirectUrl'] );
			return $res;
		}
		$amount = esc_html( ( isset( $p['amount']['value'] ) ? $p['amount']['value'] : '' ) . ' ' . ( isset( $p['amount']['currency'] ) ? $p['amount']['currency'] : '' ) );
		$action = esc_url( rest_url( 'Emsfb/v1/payments/mock/checkout' ) );
		$t = esc_attr( self::token( $id ) );
		$html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mock checkout</title>'
			. '<style>body{font:16px system-ui,sans-serif;max-width:28rem;margin:3rem auto;padding:0 1rem}button{font:inherit;padding:.7rem 1.2rem;margin:.3rem .3rem 0 0;border-radius:.5rem;border:1px solid #555;cursor:pointer}#pay{background:#14532d;color:#fff}</style></head><body>'
			. '<h1>Mock provider checkout</h1><p>' . ( $p['mode'] === 'test' ? 'TEST MODE. ' : '' ) . 'Amount: <strong id="amount">' . $amount . '</strong></p>'
			. '<p id="desc">' . esc_html( $p['description'] ) . '</p>'
			. ( $closed ? '<p id="closed">This order was closed. Nothing was charged.</p></body></html>' : '<form method="post" action="' . $action . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><input type="hidden" name="t" value="' . $t . '">'
			. '<button id="pay" name="outcome" value="paid">Pay (test)</button><button id="fail" name="outcome" value="failed">Fail (test)</button><button id="cancel" name="outcome" value="canceled">Cancel</button></form></body></html>' );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above
		exit;
	}
}
