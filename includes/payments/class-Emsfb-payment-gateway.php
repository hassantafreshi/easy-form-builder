<?php
/**
 * PAY00 §5: the contract a gateway add-on implements, and the value objects it exchanges with core.
 *
 * An add-on (vendor/<dir>/routes-efb.php, loaded when its flag is on) does only this:
 *
 *     add_action( 'efb_register_payment_gateways', function ( $registry ) {
 *         $registry->register( new My_Gateway() );   // My_Gateway extends \Emsfb\Payments\Gateway
 *     } );
 *
 * Core owns the tables, the REST routes (create through the form submit, webhook, return, status,
 * poll), the amount (Pricing), the state machine, finalize (once), the reconcile job, the
 * encrypted settings and the payment field. A gateway never sees a browser amount: it charges
 * $p->amount_minor in $p->currency, and it reaches the network only through $this->request()
 * (Http::request with api_hosts() as the allow-list), so tests answer it with pre_http_request.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Gateway {

	/** Framework API version this class was written for (see Registry::register()). */
	const API = 1;

	/** [a-z][a-z0-9]{1,19}: the field type, the settings option suffix and the webhook path part. */
	abstract public function slug();

	/** The add-on key from the add-on catalogue (Registry::ADDONS); '' for a gateway outside the catalogue (e.g. the tests' gateway). */
	abstract public function addon_key();

	/** Translated display name (the add-on's own text domain). */
	abstract public function label();

	/** What the gateway can do; core shows options and checks limits from it. */
	public function supports() {
		return array(
			'flows'          => array( 'redirect' ), // redirect | embedded | qr
			'refund'         => false,
			'partial_refund' => false,
			'recurring'      => false,               // false | 'native' | 'mit' (P2-PAY-B: native = recurring_options() and the hooks below)
			'authorize'      => false,
			'currencies'     => array(),             // empty = any
			'countries'      => array(),
			'min_minor'      => array(),             // array( 'EUR' => 30 )
			'max_minor'      => array(),
			'webhook_auth'   => 'refetch',           // signature | token | refetch
			'line_items'     => false,               // P2-PAY-A: the request lists the items (Pricing::lines()), else one total
		);
	}

	/**
	 * Settings form: list of fields.
	 * key ([a-z0-9_]{1,40}), type (secret | text | select | checkbox), label, help, per_mode (bool: one
	 * value for test and one for live), required (bool), pattern (regex without delimiters), options (select).
	 * Secrets are stored encrypted (Secrets) in the option emsfb_pgw_<slug>, never in the form JSON.
	 */
	abstract public function settings_schema();

	/** A light request that proves the keys of $mode work ("Test connection"). @return Result */
	abstract public function test_connection( Settings $s, $mode );

	/** Creates the payment at the provider. Must use $p->amount_minor and $p->currency. @return Create_Result */
	abstract public function create( Payment $p, Settings $s, Checkout_Context $ctx );

	/** The provider's truth about a payment. @return Remote_State */
	abstract public function fetch( Payment $p, Settings $s );

	/**
	 * Verifies and reads a webhook. null = not ours / nothing to do (answered 200, no outbound call);
	 * an event with auth_failed = true is answered 401. needs_refetch = true makes core call fetch().
	 *
	 * @return Webhook_Event|null
	 */
	abstract public function parse_webhook( \WP_REST_Request $r, Settings $s );

	/** Browser return parameters → the gateway reference to check. Never a status. */
	public function parse_return( array $query, Payment $p ) {
		return $p->gateway_ref;
	}

	/** @return Refund_Result */
	public function refund( Payment $p, $amount_minor, $reason, Settings $s ) {
		return Refund_Result::unsupported();
	}

	/**
	 * Closes an unpaid payment at the provider. ok only when the provider confirmed that nobody can pay it any more: a
	 * new attempt then starts at once and the visitor reads "cancelled"; else he has to say twice that he has not paid.
	 *
	 * @return Result
	 */
	public function cancel( Payment $p, Settings $s ) {
		return Result::unsupported();
	}

	/** Minor units → the provider's amount format (default: decimal string "12.50"). */
	public function format_amount( $minor, $currency ) {
		return Money::to_decimal_string( $minor, $currency, $this->slug() );
	}

	/**
	 * QA3-009 (optional): an amount this gateway can never take, checked before anything is stored: null, or a
	 * Result::fail() whose message is the owner's (->because( 'config' ) alerts the owner; the visitor never reads it).
	 */
	public function amount_problem( $amount_minor, $currency, Settings $s ) {
		return null;
	}

	/** Seconds after creation when an unpaid payment counts as expired. */
	public function pending_ttl( Payment $p ) {
		return DAY_IN_SECONDS;
	}

	/** Public scripts/styles of the visitor-side adapter, enqueued only on pages with this field. */
	public function public_assets() {
		return array( 'js' => array(), 'css' => array(), 'external' => array() );
	}

	/**
	 * Payment methods offered by the account: array( array( id, label ), … ). An entry may carry a
	 * third element, an array of extras: logo (https URL of the method's mark, shown in its tile),
	 * currencies (the method only takes these), min_minor / max_minor (array CUR => minor units:
	 * the method's own limits, checked by core before create() with a specific message).
	 */
	public function methods( Settings $s ) {
		return array();
	}

	/* ------------------------------------------------------------------ optional hooks (API 1, all with a safe default) */

	/**
	 * Methods for one form: $ctx = array( 'currency' => 'EUR', 'amount_minor' => int|null ). Default:
	 * methods(). Core drops a method whose extras name other currencies, so a gateway only needs
	 * this when the account's list itself depends on the currency or the amount.
	 */
	public function methods_for( Settings $s, array $ctx ) {
		return $this->methods( $s );
	}

	/**
	 * Options of this gateway on its payment field (flat keys on the field row, each one sanitized by
	 * core from this schema, drawn in the builder's payment panel, listed for AutoPilot). A list of:
	 *   key   pgw_[a-z0-9_]{1,40}
	 *   type  field (a field of the same form; field_types: allowed types, e.g. ['email']),
	 *         select (options: value => label), text (max ≤ 200), code ([A-Za-z0-9_.-], max ≤ 60),
	 *         checkbox ('1' or '')
	 *   label, help, required (bool: a save-time warning when empty), default (select/text/code)
	 * The standard payer keys (Field::PAYER_KEYS: pgw_map_name, pgw_map_first, pgw_map_last,
	 * pgw_map_email, pgw_map_phone, pgw_map_address, pgw_map_postcode, pgw_map_city,
	 * pgw_map_state, pgw_map_country) fill Checkout_Context::$payer.
	 */
	public function field_schema() {
		return array();
	}

	/**
	 * Defaults of the payment field for this gateway (the field's own values win):
	 *   texts  array: btn, secure, summary, methods, pending, success, fail, redirect, amount, other
	 *          (plain text in the add-on's text domain; btn may hold %amount%)
	 *   pf     array of style keys (Field::DEFAULTABLE), e.g. array( 'pf_methods_style' => 'grid',
	 *          'pf_btn_icon' => 'bi-qr-code' )
	 */
	public function field_defaults() {
		return array();
	}

	/**
	 * Warnings for a form that holds this gateway's field (shown in the builder after Save and
	 * returned to AutoPilot): a list of array( 'code' => [a-z0-9_], 'm' => translated text ). Core
	 * already warns about a currency outside supports()['currencies'] and an empty required
	 * field_schema() option; this is for anything else.
	 *
	 * @param array $form  The saved form rows.
	 * @param array $field The gateway field row.
	 */
	public function form_warnings( array $form, array $field, Settings $s ) {
		return array();
	}

	/**
	 * The gateway's own visitor messages for core's error codes, or for its own: array( code => text )
	 * (plain text in the add-on's text domain). Core uses them instead of its generic text, e.g.
	 * 'payer_missing' => "Enter your mobile number: it is needed to pay with a mobile wallet.",
	 * 'gateway_error' => "…". Codes: see Service::message() (filter efb_payment_message too).
	 */
	public function messages() {
		return array();
	}

	/** Notices on the gateway's settings card: array( array( 'level' => info|warning|error, 'm' => text ) ). */
	public function settings_notices( Settings $s ) {
		return array();
	}

	/** Extra buttons on the settings card: array( array( 'id' => [a-z0-9_]{1,30}, 'label' => text ) ). */
	public function settings_actions( Settings $s ) {
		return array();
	}

	/** Runs one of settings_actions() (admin, nonce and capability checked by core). @return Result (message shown) */
	public function run_settings_action( $action, Settings $s, $mode ) {
		return Result::unsupported();
	}

	/** Logos served from the add-on's own folder: array( array( url, alt ), … ). */
	public function logos() {
		return array();
	}

	/** Hosts $this->request() may reach (SSRF guard). */
	public function api_hosts() {
		return array();
	}

	/**
	 * The gateway's own small page for the browser's return (e.g. a frame that only tells its
	 * parent page to continue): a full HTML document, or '' for core's 303 to the form page.
	 * $continue is the form page address core would redirect to (signed). Never a status decision:
	 * core has already asked the provider.
	 */
	public function return_page( Payment $p, array $query, $continue ) {
		return '';
	}

	/** Link to the payment in the provider's dashboard ('' when there is none). */
	public function dashboard_url( Payment $p ) {
		return '';
	}

	/* ------------------------------------------------------------------ recurring (P2-PAY-B, PAY00 §26; API 1, optional) */

	/**
	 * What this gateway's own subscriptions can do (only read when supports()['recurring'] = 'native'):
	 *   intervals    subset of day | week | month | year (one interval each, e.g. every 1 month)
	 *   trial        free days before the first period
	 *   setup_fee    a one-time amount with the first payment
	 *   coupon_every a discount on every renewal (a lower renewal amount)
	 *   zero_first   a first payment of 0 (trial without setup fee, or a coupon that pays the first period)
	 *   count        'native' (the provider's plan stops after N payments) | 'end_after' (the provider stops by itself on a
	 *                date core asks for through end_after(), P2 review 2 S9) | 'efb' (only core's cancel after the N-th:
	 *                it depends on a timely read, so core does not offer a set number of payments on such a gateway)
	 *   max_count    the provider's own limit on N (0 = none)
	 *   portal       the provider has a page where the payer manages the subscription (manage_url())
	 * Core never offers a setting the gateway cannot do: the builder hides it and create() refuses it.
	 */
	public function recurring_options( Settings $s ) {
		return array( 'intervals' => array(), 'trial' => false, 'setup_fee' => false, 'coupon_every' => false, 'zero_first' => false,
			'count' => 'efb', 'max_count' => 0, 'portal' => false );
	}

	/**
	 * After the first payment of a subscription is paid (finalized), for a gateway whose create() only takes the
	 * first payment and saves the method (a first payment that saves a mandate, then a subscription on it).
	 * $ctx->recurring holds the plan (Pricing quote 'recurring'). @return Result with sub_ref; unsupported = nothing to do.
	 */
	public function start_subscription( Payment $p, Settings $s, Checkout_Context $ctx ) {
		return Result::unsupported();
	}

	/**
	 * P2 review 2 S9 (recurring_options() count 'end_after'): ask the provider to end the subscription of $p by itself
	 * after the plan's number of payments ($plan: the stored quote's 'recurring', count > 0), so the payer is never
	 * charged again even when no webhook or daily check comes in time. Core calls it whenever a read shows no end yet
	 * (Subscription_State::$ends_at null), so an end removed at the provider is set again. @return Result
	 */
	public function end_after( Payment $p, Settings $s, array $plan ) {
		return Result::unsupported();
	}

	/** The provider's truth about the subscription of $p (gateway_sub_ref) and its charges. @return Subscription_State */
	public function fetch_subscription( Payment $p, Settings $s ) {
		return Subscription_State::error( 'unsupported' );
	}

	/** Stops the subscription at the provider: now, or at the end of the paid period ($at_period_end). @return Result */
	public function cancel_subscription( Payment $p, Settings $s, $at_period_end = false ) {
		return Result::unsupported();
	}

	/** The provider's own page where the payer manages the subscription ('' = none: core's cancel page is used). */
	public function manage_url( Payment $p, Settings $s, $return_url ) {
		return '';
	}

	/**
	 * A webhook about a charge core does not know (a renewal): the subscription reference it belongs to, or ''.
	 * Only needed when parse_webhook() cannot set Webhook_Event::$sub_ref itself (e.g. a provider that posts only an id).
	 */
	public function webhook_sub_ref( Webhook_Event $ev, Settings $s ) {
		return '';
	}

	/** Whether the keys of $mode are present and readable. */
	public function is_configured( Settings $s, $mode ) {
		foreach ( (array) $this->settings_schema() as $f ) {
			if ( empty( $f['required'] ) ) continue;
			$v = ( isset( $f['type'] ) && $f['type'] === 'secret' ) ? $s->secret( $f['key'], $mode ) : $s->get( $f['key'], $mode );
			if ( $v === null || $v === '' ) return false;
		}
		return true;
	}

	/** The only network access a gateway should use. */
	protected function request( $method, $url, array $args = array() ) {
		return Http::request( $method, $url, $args, $this->api_hosts() );
	}
}

/** A payment row as the gateway sees it (read only by convention). */
class Payment {
	public $id = 0;
	public $uid = '';
	public $form_id = 0;
	public $field_id = '';
	public $msg_id = 0;
	public $track = '';
	public $gateway = '';
	public $mode = 'test';
	public $status = 'created';
	public $amount_minor = 0;
	public $currency = '';
	public $refunded_minor = 0;
	public $gateway_ref = '';
	public $method = '';
	public $payer_email = '';
	public $payer_name = '';
	public $locale = '';
	public $idem_key = '';
	public $attempt_key = '';
	public $created_at = '';
	public $expires_at = null;
	public $quote = array();
	/** P2-PAY-B: one_time | subscription | renewal; the subscription's reference at the provider; the first payment's row id of a renewal. */
	public $kind = 'one_time';
	public $gateway_sub_ref = '';
	public $parent_id = 0;

	public function __construct( array $row = array() ) {
		foreach ( $row as $k => $v ) {
			if ( ! property_exists( $this, $k ) ) continue;
			if ( $k === 'quote' ) {
				$d = is_string( $v ) ? json_decode( $v, true ) : $v;
				$this->quote = is_array( $d ) ? $d : array();
				continue;
			}
			$this->$k = $v;
		}
		foreach ( array( 'id', 'form_id', 'msg_id', 'amount_minor', 'refunded_minor', 'parent_id' ) as $k ) $this->$k = (int) $this->$k;
	}

	public function amount_decimal() {
		return Money::to_decimal_string( $this->amount_minor, $this->currency, $this->gateway );
	}

	public function is_test() {
		return $this->mode !== 'live';
	}
}

/** What core hands to Gateway::create(). */
class Checkout_Context {
	public $return_url = '';
	public $cancel_url = '';
	public $webhook_url = '';
	public $locale = '';
	public $method = '';
	public $description = '';
	public $payer_email = '';
	public $metadata = array();
	/**
	 * The payer as core resolved it from the field's pgw_map_* options (and the form's e-mail
	 * field): name, first_name, last_name, email, phone, address, postcode, city, state, country.
	 * Every value is plain text ('' when unknown).
	 */
	public $payer = array();
	/** The submitted rows of this entry (read only; values as typed, without the payment row). */
	public $rows = array();
	/** The gateway field's options: pf_methods and every pgw_* key of field_schema(), sanitized. */
	public $field = array();
	/**
	 * Opaque, short-lived token from the gateway's browser adapter (EFBPay adapter prepare()), e.g. a
	 * card token of the provider's hosted fields. At most 4096 printable ASCII characters; never
	 * stored or logged by core. '' when the adapter has no prepare().
	 */
	public $client_token = '';
	/** Small public data from prepare() (flat, scalar values, at most 2 KB as JSON). */
	public $client_data = array();
	/**
	 * P2-PAY-B: null for a one-time payment; for a subscription the plan from Pricing (quote 'recurring'):
	 * interval, count (0 = until canceled), trial_days, setup_fee_minor, renewal_minor (every renewal),
	 * first_period_minor, coupon_mode, period_items …, plus label (the plan's name) and start_at (unix seconds).
	 * The first payment is Payment::$amount_minor (today: may be 0 with a trial).
	 */
	public $recurring = null;

	public function __construct( array $a = array() ) {
		foreach ( $a as $k => $v ) {
			if ( property_exists( $this, $k ) ) $this->$k = $v;
		}
	}
}

class Result {
	public $ok = false;
	public $error = '';
	public $message = '';
	public $unsupported = false;
	/** A message the visitor may see instead of core's generic one (plain text, at most 200 characters). */
	public $visitor_message = '';
	/**
	 * Why it failed, in core's words (Reasons::CODES: declined, insufficient_funds, card_invalid,
	 * auth_failed, fraud_blocked, limit_exceeded, canceled, expired, provider_unavailable,
	 * rate_limited, method_unavailable, payer_invalid, config): core shows the matching visitor
	 * text (or the gateway's messages()[reason]) and, for config, alerts the owner. '' = derived from
	 * $error by Reasons::of_error().
	 */
	public $reason = '';
	/** With reason payer_invalid: the field option (pgw_map_*) whose value the provider refused. */
	public $payer_key = '';

	/** P2-PAY-B: the subscription's reference at the provider (start_subscription(), Create_Result). */
	public $sub_ref = '';

	/** Fluent: Create_Result::fail( 'card_declined', 'log' )->because( 'insufficient_funds' ), ->because( 'payer_invalid', 'pgw_map_phone' ). */
	public function because( $reason, $payer_key = '' ) {
		$this->reason = (string) $reason;
		$this->payer_key = (string) $payer_key;
		return $this;
	}

	/** Fluent: $res = Create_Result::fail( 'oney_range', 'log text' )->for_visitor( __( '…', 'efb-x' ) ). */
	public function for_visitor( $m ) {
		$this->visitor_message = (string) $m;
		return $this;
	}

	public static function ok( $message = '' ) {
		$r = new static();
		$r->ok = true;
		$r->message = (string) $message;
		return $r;
	}

	public static function fail( $error, $message = '' ) {
		$r = new static();
		$r->error = (string) $error;
		$r->message = (string) $message;
		return $r;
	}

	public static function unsupported() {
		$r = new static();
		$r->error = 'unsupported';
		$r->unsupported = true;
		return $r;
	}
}

class Refund_Result extends Result {
	public $status = 'pending'; // pending | refunded | failed
	public $gateway_ref = '';
}

class Create_Result extends Result {
	public $gateway_ref = '';
	/** created | pending | authorized | paid (paid still needs a fetch() to be trusted) */
	public $status = 'pending';
	/** array( 'type' => redirect|embedded|qr|none, 'url' => …, 'client' => array (public data only), 'expires_at' => … ) */
	public $next = array( 'type' => 'none' );
	public $method = '';
	public $expires_at = null;

	public static function redirect( $gateway_ref, $url, $extra = array() ) {
		$r = new static();
		$r->ok = true;
		$r->gateway_ref = (string) $gateway_ref;
		$r->next = array_merge( array( 'type' => 'redirect', 'url' => (string) $url ), $extra );
		return $r;
	}
}

class Remote_State {
	public $ok = false;
	public $error = '';
	/**
	 * true when the provider's answer proves it is about another payment, site or mode: core logs
	 * it, answers a webhook 200 (no retries) and never applies it.
	 */
	public $mismatch = false;
	/**
	 * Refunds the provider reports for this payment: array( array( 'ref' => provider refund id,
	 * 'status' => refunded|failed|pending, 'amount_minor' => int ) ). Core settles its pending
	 * refunds with it (refunded_minor only counts confirmed refunds).
	 */
	public $refunds = array();
	/**
	 * Text the visitor's status page shows while the payment is still pending (plain text, ≤ 300),
	 * e.g. "Your payment is being reviewed" or a kiosk reference to pay with. '' = core's text.
	 */
	public $visitor_message = '';
	/** A note for the owner (event log; e-mailed when $notify_owner): e.g. "held for fraud review". */
	public $note = '';
	public $notify_owner = false;
	/**
	 * Why a failed / canceled / expired payment ended (Reasons::CODES, e.g. insufficient_funds,
	 * auth_failed): the status page shows the matching safe text. '' = core's text for the status.
	 */
	public $reason = '';
	/** One of Store::STATUSES. */
	public $status = '';
	public $amount_minor = null;
	public $currency = '';
	public $paid_at = null;
	public $method = '';
	public $refunded_minor = 0;
	/** true with a pending status: the payer has done his part and the provider is still working on it (no other payment meanwhile). */
	public $processing = false;
	public $raw = array();
	/** P2-PAY-B: the subscription this first payment started at the provider, and the provider's customer ('' = none). */
	public $sub_ref = '';
	public $customer_ref = '';

	public static function of( $status, $amount_minor, $currency, array $extra = array() ) {
		$s = new static();
		$s->ok = true;
		$s->status = (string) $status;
		$s->amount_minor = $amount_minor === null ? null : (int) $amount_minor;
		$s->currency = strtoupper( (string) $currency );
		foreach ( $extra as $k => $v ) {
			if ( property_exists( $s, $k ) ) $s->$k = $v;
		}
		return $s;
	}

	public static function error( $code ) {
		$s = new static();
		$s->error = (string) $code;
		return $s;
	}

	/** The answer is about another payment (id, metadata uid) or mode: never applied, never retried. */
	public static function mismatch( $code ) {
		$s = static::error( $code );
		$s->mismatch = true;
		return $s;
	}
}

/**
 * The small set of failure reasons a visitor may be told about (no provider jargon). A gateway sets
 * one on Result::because() / Remote_State 'reason'; from_text() turns a provider's code or message
 * into one of them, of_error() derives one from an error code core already knows.
 */
class Reasons {

	const CODES = array( 'declined', 'insufficient_funds', 'card_invalid', 'auth_failed', 'fraud_blocked', 'limit_exceeded', 'canceled', 'expired',
		'provider_unavailable', 'rate_limited', 'method_unavailable', 'payer_invalid', 'config' );

	/** A known reason, else ''. */
	public static function clean( $r ) {
		return is_string( $r ) && in_array( $r, self::CODES, true ) ? $r : '';
	}

	/**
	 * A provider's decline code or message (any language the provider answers in English) → a
	 * reason; '' when nothing matches. Order matters: the most specific words first.
	 */
	public static function from_text( $t ) {
		if ( ! is_scalar( $t ) ) return '';
		$t = strtolower( str_replace( array( '_', '-' ), ' ', (string) $t ) );
		if ( trim( $t ) === '' ) return '';
		$rules = array(
			'rate_limited'         => '/rate limit|too many requests|\b429\b/',
			'insufficient_funds'   => '/insufficient|not enough (funds|balance)|\bnsf\b|low balance|insufficient balance/',
			'auth_failed'          => '/3\s*d\s*s|3\s*d secure|3ds|authenticat|\\botp\\b|verification failed/',
			'fraud_blocked'        => '/fraud|risk|restricted|blocked|suspect|blacklist|stolen|lost card|pick up/',
			'limit_exceeded'       => '/limit|exceed|too large|maximum amount/',
			'card_invalid'         => '/expired card|card expired|card (is )?expired|invalid card|incorrect (card )?number|invalid (card )?number|invalid (cvv|cvc)|cvv|cvc|card number|expiry|invalid card holder/',
			'canceled'             => '/cancel|abandon|abort|user declined|declined by (the )?user|voided/',
			'expired'              => '/timed? ?out|expired|expiry time/',
			'provider_unavailable' => '/unavailable|service down|maintenance|\b50[0-4]\b|network|connection/',
			'declined'             => '/declin|refus|reject|do not honou?r|not honou?red|not permitted|failed|failure|not approved/',
		);
		foreach ( $rules as $code => $re ) {
			if ( preg_match( $re, $t ) ) return $code;
		}
		return '';
	}

	/** A reason from an error code core or the HTTP layer uses (network_*, http_429, http_5xx, no_key …); '' = none. */
	public static function of_error( $e ) {
		$e = strtolower( (string) $e );
		if ( $e === '' ) return '';
		if ( strpos( $e, 'network' ) === 0 || strpos( $e, 'timeout' ) !== false || preg_match( '/^http_5\d\d$/', $e ) || $e === 'unreachable' ) return 'provider_unavailable';
		if ( $e === 'http_429' || $e === 'rate_limited' || $e === 'too_many_requests' ) return 'rate_limited';
		if ( in_array( $e, array( 'no_key', 'wrong_mode', 'auth', 'authentication', 'authentication_failure', 'not_configured', 'http_401', 'http_403', 'no_region', 'no_integration', 'profile', 'mode_mismatch', 'unreadable' ), true ) ) return 'config';
		if ( in_array( $e, array( 'currency_unsupported', 'method_currency', 'no_method', 'method_not_enabled', 'amount_out_of_range' ), true ) ) return 'method_unavailable';
		return '';
	}
}

class Webhook_Event {
	public $verified = false;
	public $auth_failed = false;
	public $gateway_ref = '';
	public $event_id = '';
	public $type = '';
	public $needs_refetch = true;
	/** Remote_State when the verified event carries the state itself (needs_refetch = false). */
	public $state = null;
	/** P2-PAY-B: the subscription the event is about (core then reads it again with fetch_subscription()). */
	public $sub_ref = '';
	public $payload = array();

	public function __construct( array $a = array() ) {
		foreach ( $a as $k => $v ) {
			if ( property_exists( $this, $k ) ) $this->$k = $v;
		}
	}

	public static function rejected( $payload = array() ) {
		return new static( array( 'auth_failed' => true, 'payload' => $payload ) );
	}
}

/**
 * P2-PAY-B (PAY00 §26.4): the provider's truth about a subscription, from Gateway::fetch_subscription(). Core keeps
 * nothing it did not read here: every webhook and the daily check read the whole subscription again, so an event
 * that comes twice or late changes nothing.
 */
class Subscription_State {
	const STATUSES = array( 'pending', 'trialing', 'active', 'past_due', 'canceled', 'completed', 'failed' );

	public $ok = false;
	public $error = '';
	/** true: the answer is about another subscription, site or mode (logged, never applied). */
	public $mismatch = false;
	/** One of STATUSES. */
	public $status = '';
	/** The next charge (unix seconds), or null. */
	public $next_at = null;
	/** When it was canceled / ended at the provider (unix seconds), or null. */
	public $canceled_at = null;
	/** Set when the provider will stop at the end of the period (a cancel already asked). */
	public $cancel_at_period_end = false;
	/** P2 review 2 S9: a later date the provider already ends the subscription on by itself (unix seconds), or null. */
	public $ends_at = null;
	/**
	 * The subscription's charges, newest first or in any order: array( array( 'ref' => provider id of the charge,
	 * 'status' => paid|failed|pending|refunded|partially_refunded, 'amount_minor' => int, 'currency' => 'EUR',
	 * 'paid_at' => unix seconds|null, 'first' => bool (the first payment: already EFB's subscription row),
	 * 'refunded_minor' => int ) ). Core records each one once as a renewal of the subscription.
	 */
	public $charges = array();
	public $customer_ref = '';
	/** A note for the owner (event log). */
	public $note = '';

	public static function of( $status, array $extra = array() ) {
		$s = new static();
		$s->ok = true;
		$s->status = (string) $status;
		foreach ( $extra as $k => $v ) {
			if ( property_exists( $s, $k ) ) $s->$k = $v;
		}
		return $s;
	}

	public static function error( $code ) {
		$s = new static();
		$s->error = (string) $code;
		return $s;
	}

	public static function mismatch( $code ) {
		$s = static::error( $code );
		$s->mismatch = true;
		return $s;
	}
}
