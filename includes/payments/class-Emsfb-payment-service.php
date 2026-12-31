<?php
/**
 * PAY00 §7, §9: the coordinator. Creates payments from a validated form submission, applies the
 * provider's truth (webhook, return, poll, cron, admin), finalizes exactly once, refunds.
 *
 * A payment becomes "paid" only from Gateway::fetch() or a webhook the gateway verified, with the stored row's amount
 * and currency; finalize() runs behind Store::claim_finalize(), so the entry is completed one time.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Service {

	const SITE_SECRET_OPTION = 'emsfb_pmt_site_secret';

	/* --- helpers */

	/** The plan the framework needs (proposed default: Free Plus; filter efb_payments_required_plan). */
	public static function plan_ok() {
		$need = function_exists( 'apply_filters' ) ? apply_filters( 'efb_payments_required_plan', 'free_plus' ) : 'free_plus';
		if ( function_exists( 'efb_plan_at_least_efb' ) ) return (bool) efb_plan_at_least_efb( $need );
		if ( class_exists( '\Emsfb\Builder_Api' ) ) return \Emsfb\Builder_Api::plan_at_least( $need );
		return true;
	}

	/** §25.4: several gateway fields on one form (the visitor chooses): Pro (setting:pay_multi_gateway). */
	public static function multi_ok() {
		if ( function_exists( 'efb_plan_at_least_efb' ) ) return (bool) efb_plan_at_least_efb( 'pro' );
		return class_exists( '\Emsfb\Builder_Api' ) ? \Emsfb\Builder_Api::plan_at_least( 'pro' ) : false;
	}

	private static function site_secret() {
		$s = function_exists( 'get_option' ) ? get_option( self::SITE_SECRET_OPTION, '' ) : '';
		if ( ! is_string( $s ) || strlen( $s ) < 32 ) {
			$s = bin2hex( random_bytes( 32 ) );
			if ( function_exists( 'add_option' ) && ! add_option( self::SITE_SECRET_OPTION, $s, '', 'no' ) ) {
				$s = (string) get_option( self::SITE_SECRET_OPTION, $s );
			}
		}
		return $s;
	}

	/** The signature in return / status URLs: HMAC(uid|gateway), 32 hex characters. */
	public static function sign( $uid, $gateway ) {
		return substr( hash_hmac( 'sha256', $uid . '|' . $gateway, self::site_secret() ), 0, 32 );
	}

	public static function verify_sig( $uid, $gateway, $sig ) {
		return is_string( $sig ) && strlen( $sig ) === 32 && hash_equals( self::sign( $uid, $gateway ), $sig );
	}

	public static function webhook_url( $slug ) {
		return rest_url( 'Emsfb/v1/payments/webhook/' . $slug );
	}

	/**
	 * The same webhook through the site's front door, for hosts that block the REST API for
	 * visitors: home_url('/?efb_pay_webhook=<gateway>') → Routes::fallback_webhook() → handle_webhook().
	 */
	public static function webhook_fallback_url( $slug ) {
		return add_query_arg( 'efb_pay_webhook', $slug, home_url( '/' ) );
	}

	public static function return_url( $p ) {
		return add_query_arg( array( 'p' => $p['uid'], 's' => self::sign( $p['uid'], $p['gateway'] ) ), rest_url( 'Emsfb/v1/payments/return/' . $p['gateway'] ) );
	}

	/**
	 * Whether this site cannot be reached from the internet (a provider's webhook cannot arrive):
	 * localhost, *.local / *.test / *.localhost / *.invalid, a loopback or private address.
	 * Filter efb_payment_site_is_local.
	 */
	public static function site_is_local( $url = null ) {
		$u = $url === null ? ( function_exists( 'home_url' ) ? home_url( '/' ) : '' ) : (string) $url;
		$h = strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) );
		$local = $h === '' || $h === 'localhost' || (bool) preg_match( '/\.(local|test|localhost|invalid|example|internal|lan)$/', $h );
		if ( ! $local && filter_var( $h, FILTER_VALIDATE_IP ) ) $local = ! filter_var( $h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		if ( ! $local && strpos( $h, '.' ) === false ) $local = true;
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'efb_payment_site_is_local', $local, $u ) : $local;
	}

	/** Per-IP, per-minute counter. */
	public static function rate_ok( $bucket, $limit ) {
		$ip = class_exists( '\Emsfb\Privacy' ) ? \Emsfb\Privacy::client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' );
		if ( class_exists( '\Emsfb\Privacy' ) ) $ip = \Emsfb\Privacy::limit_addr( $ip );
		return self::minute_ok( $bucket . '|' . $ip, $limit );
	}

	/**
	 * One more on this counter of the current minute, when there is room. Rate_Limit counts with one conditional UPDATE,
	 * so requests at the same moment cannot share the last place; a transient only while its table is missing.
	 */
	private static function minute_ok( $key, $limit ) {
		$limit = (int) $limit;
		if ( $limit <= 0 ) return false;
		$slot = (int) floor( Store::time() / 60 );
		if ( class_exists( '\Emsfb\Rate_Limit' ) && \Emsfb\Rate_Limit::ready() ) return \Emsfb\Rate_Limit::reserve( 'pmt', $key, (string) $slot, gmdate( 'Y-m-d H:i:s', ( $slot + 2 ) * 60 ), $limit );
		$key = 'efb_pmt_rl_' . md5( $key . '|' . $slot );
		$n = (int) get_transient( $key );
		if ( $n >= $limit ) return false;
		set_transient( $key, $n + 1, 70 );
		return true;
	}

	/** Nobody knows yet whether these are paid. */
	const OPEN = array( 'created', 'pending', 'authorized' );

	/**
	 * The visitor's message for an error code: the gateway's own (Gateway::messages()), else core's;
	 * then the filter efb_payment_message( $text, $code, $extra, $gateway_slug ). $extra may name the
	 * gateway ('gateway' => slug) and carry the values a text uses (amount, method, label).
	 */
	/** The discount code of this payments/create or payments/quote request (Frontend::pay_extras()). */
	public static $request_coupon = '';

	/** The gateway of the create / retry this request serves (for its own messages). */
	private static $gw_slug = '';

	public static function message( $code, $extra = array() ) {
		$slug = isset( $extra['gateway'] ) && is_string( $extra['gateway'] ) ? $extra['gateway'] : self::$gw_slug;
		$own = '';
		$g = $slug !== '' ? Registry::get( $slug ) : null;
		if ( $g ) {
			try { $map = $g->messages(); } catch ( \Throwable $e ) { $map = array(); }
			if ( is_array( $map ) && isset( $map[ $code ] ) && is_string( $map[ $code ] ) ) {
				$own = Field::text( strtr( $map[ $code ], array( '%amount%' => isset( $extra['amount'] ) ? (string) $extra['amount'] : '', '%method%' => isset( $extra['method'] ) ? (string) $extra['method'] : '', '%field%' => isset( $extra['label'] ) ? (string) $extra['label'] : '' ) ), 300 );
			}
		}
		$m = $own !== '' ? $own : self::core_message( $code, $extra );
		return function_exists( 'apply_filters' ) ? (string) apply_filters( 'efb_payment_message', $m, $code, $extra, $slug ) : $m;
	}

	/** Money may have moved, nobody knows yet: a sentence every language pack has. */
	public static function not_sure() {
		return __( 'Your card may have been charged, but the payment status could not be confirmed. Do not pay again. Keep this page open and contact the site administrator.', 'easy-form-builder' );
	}

	/**
	 * A payment sentence newer than the language pack (still English: it says "payment" or "paid"), said with the pack's
	 * own ones until it has it (emsfb_phrase_or_existing_efb()); $parts: the default is its "not completed" sentence.
	 */
	public static function newer( $m, array $parts = array(), $format = '%1$s' ) {
		$en = function ( $x ) { return preg_match( '/\b(payment|paid)\b/i', $x ) ? $x : ''; };
		if ( $en( $m ) === '' || ! function_exists( 'emsfb_phrase_or_existing_efb' ) ) return $m;
		if ( ! $parts ) $parts = array( __( 'Your payment has not been completed. Please pay before sending the form.', 'easy-form-builder' ) );
		foreach ( $parts as $i => $x ) $parts[ $i ] = is_array( $x ) ? $x : array( $x, $en( $x ) );
		return emsfb_phrase_or_existing_efb( $m, $m, $parts, $format );
	}

	private static function core_message( $code, $extra ) {
		switch ( $code ) {
			case 'payer_missing':
				if ( isset( $extra['visitor'] ) && $extra['visitor'] !== '' ) return $extra['visitor'];
				return ! empty( $extra['method'] )
					/* translators: %1$s: name of the form field (e.g. Mobile), %2$s: payment method */
					? sprintf( __( 'Please fill in "%1$s": it is needed to pay with %2$s.', 'easy-form-builder' ), isset( $extra['label'] ) ? $extra['label'] : '', $extra['method'] )
					/* translators: %s: name of the form field (e.g. Email) */
					: sprintf( __( 'Please fill in "%s": it is needed for the payment.', 'easy-form-builder' ), isset( $extra['label'] ) ? $extra['label'] : '' );
			case 'payer_invalid':
				if ( isset( $extra['visitor'] ) && $extra['visitor'] !== '' ) return $extra['visitor'];
				$lab = isset( $extra['label'] ) ? $extra['label'] : '';
				switch ( isset( $extra['format'] ) ? $extra['format'] : '' ) {
					case 'email':
						/* translators: %s: name of the form field (e.g. Email) */
						return sprintf( __( 'Please enter a valid e-mail address in "%s".', 'easy-form-builder' ), $lab );
					case 'phone':
						/* translators: %s: name of the form field (e.g. Mobile) */
						return sprintf( __( 'Please enter a valid phone number in "%s".', 'easy-form-builder' ), $lab );
					case 'phone_e164':
						/* translators: %s: name of the form field (e.g. Mobile) */
						return sprintf( __( 'Please enter the phone number in "%s" with its country code, starting with + (for example +33 6 12 34 56 78).', 'easy-form-builder' ), $lab );
					case 'country':
						/* translators: %s: name of the form field (e.g. Country) */
						return sprintf( __( 'Please choose a country in "%s".', 'easy-form-builder' ), $lab );
					case 'chars':
						/* translators: %1$s: characters (e.g. +), %2$s: name of the form field (e.g. Email) */
						return sprintf( __( 'This payment method does not accept %1$s in "%2$s". Please enter it without %1$s, or choose another payment method.', 'easy-form-builder' ), isset( $extra['chars'] ) ? implode( ' ', preg_split( '//u', (string) $extra['chars'], -1, PREG_SPLIT_NO_EMPTY ) ) : '', $lab );
					case 'country_not_allowed':
						/* translators: %s: name of the form field (e.g. Country) */
						return sprintf( __( 'Payments with this method are not available for the country in "%s". Please check it or choose another payment method.', 'easy-form-builder' ), $lab );
				}
				/* translators: %s: name of the form field */
				return sprintf( __( 'The payment provider did not accept the value of "%s". Please check it and press Pay again.', 'easy-form-builder' ), $lab );
			case 'declined':
				return __( 'Your payment was declined. You have not been charged. Please try another card or payment method.', 'easy-form-builder' );
			case 'insufficient_funds':
				return __( 'The payment was declined because there were not enough funds. You have not been charged. Please use another card or payment method.', 'easy-form-builder' );
			case 'card_invalid':
				return __( 'The card details were not accepted. You have not been charged. Please check the card number, expiry date and security code, or use another card.', 'easy-form-builder' );
			case 'auth_failed':
				return __( 'The card security check (3-D Secure) was not completed. You have not been charged. Please try again or use another card.', 'easy-form-builder' );
			case 'fraud_blocked':
				return __( 'The payment provider could not accept this payment. You have not been charged. Please use another payment method or contact the site.', 'easy-form-builder' );
			case 'limit_exceeded':
				return __( 'The payment is above the limit of your card or account. You have not been charged. Please use another card or payment method.', 'easy-form-builder' );
			case 'canceled':
				return self::newer( __( 'The payment was cancelled. You have not been charged. You can try again when you are ready.', 'easy-form-builder' ) );
			case 'expired':
				return __( 'The payment time ran out. You have not been charged. Please try again.', 'easy-form-builder' );
			case 'returned_cancel':
				return self::newer( __( 'You left the payment page before paying. You have not been charged. You can try again.', 'easy-form-builder' ) );
			case 'pay_wait':
				return self::newer( __( 'We could not make sure that the earlier payment was stopped. If you have paid, please do not pay again: the result will be shown here. If you have not paid, press the button again.', 'easy-form-builder' ), array( self::not_sure() ) );
			case 'pay_busy':
				return __( 'We are waiting for the payment confirmation. You can keep this page open; we will update it automatically.', 'easy-form-builder' );
			case 'provider_unavailable':
				return __( 'The payment service is not responding right now. You have not been charged. Please try again in a few minutes.', 'easy-form-builder' );
			case 'rate_limited':
			case 'efb_rate_limited':
				return __( 'Too many payment attempts. Please wait a minute and try again.', 'easy-form-builder' );
			case 'method_unavailable':
				return __( 'This payment method is not available for this payment right now. Please choose another payment method.', 'easy-form-builder' );
			case 'quote_changed':
				return sprintf( /* translators: %s: the amount with its currency */ __( 'The amount was updated to %s. Please check and press Pay again.', 'easy-form-builder' ), isset( $extra['amount'] ) ? $extra['amount'] : '' );
			case 'below_min':
				return sprintf( /* translators: %s: the amount with its currency */ __( 'The amount must be at least %s.', 'easy-form-builder' ), isset( $extra['amount'] ) ? $extra['amount'] : '' );
			case 'above_max':
				return sprintf( /* translators: %s: the amount with its currency */ __( 'The amount must be at most %s.', 'easy-form-builder' ), isset( $extra['amount'] ) ? $extra['amount'] : '' );
			case 'pwyw_out_of_range':
				return __( 'Please choose a valid amount.', 'easy-form-builder' );
			case 'pay_needed':
				return __( 'Your payment has not been completed. Please pay before sending the form.', 'easy-form-builder' );
			case 'pay_free':
			case 'no_amount':
				return __( 'There is nothing to pay yet. Please choose an amount.', 'easy-form-builder' );
			case 'invalid_selection':
			case 'price_not_computable':
				return ( isset( $extra['label'] ) && $extra['label'] !== '' ? $extra['label'] . ': ' : '' ) . __( 'Invalid payment selection. Please review your choices and try again. If the problem persists, contact the site administrator.', 'easy-form-builder' );
			case 'gateway_error':
				return __( 'The payment could not be started. You have not been charged. Please try again in a moment.', 'easy-form-builder' );
			case 'attempt_used':
				return __( 'This payment attempt has already been used. Please reload the page and try again.', 'easy-form-builder' );
			case 'in_progress':
				return self::newer( __( 'Your payment is already being prepared. Please wait a moment.', 'easy-form-builder' ), array( array( __( 'Still checking — please wait a moment…', 'easy-form-builder' ), 'Still checking — please wait a moment…' ) ) );
			case 'method_below_min':
				/* translators: %1$s: payment method, %2$s: amount with currency */
				return sprintf( __( '%1$s accepts amounts from %2$s. Please choose another payment method.', 'easy-form-builder' ), isset( $extra['method'] ) ? $extra['method'] : '', isset( $extra['amount'] ) ? $extra['amount'] : '' );
			case 'method_above_max':
				/* translators: %1$s: payment method, %2$s: amount with currency */
				return sprintf( __( '%1$s accepts amounts up to %2$s. Please choose another payment method.', 'easy-form-builder' ), isset( $extra['method'] ) ? $extra['method'] : '', isset( $extra['amount'] ) ? $extra['amount'] : '' );
			case 'gateway_declined':
				return isset( $extra['visitor'] ) && $extra['visitor'] !== '' ? $extra['visitor'] : __( 'The payment could not be started. You have not been charged. Please try again in a moment.', 'easy-form-builder' );
			case 'retry_unavailable':
				return __( 'This payment can no longer be started again here. Please reload the page and send the form again.', 'easy-form-builder' );
			case 'pay_not_ready':
			case 'pay_calc_unavailable': // The amount needs the calculation add-on
				return Readiness::visitor_text();
			// F11 form gate on payments/create and payments/retry: the gate's own sentence (closed, full, …).
			case 'efb_form_pending':
			case 'efb_form_closed':
			case 'efb_form_full':
			case 'efb_limit_reached':
			case 'efb_role_denied':
			case 'efb_field_unique': // "Try again" of an entry whose value another entry took meanwhile
				if ( isset( $extra['visitor'] ) && $extra['visitor'] !== '' ) return $extra['visitor'];
				return __( 'This form does not accept answers at the moment.', 'easy-form-builder' );
			case 'currency_unsupported':
			case 'pay_unavailable':
			default:
				if ( strpos( (string) $code, 'coupon_' ) === 0 && class_exists( __NAMESPACE__ . '\\Coupons' ) ) {
					$cm = Coupons::message( $code, $extra );
					if ( $cm !== '' ) return $cm;
				}
				return __( 'This form cannot take payments at the moment. Please contact the site owner.', 'easy-form-builder' );
		}
	}

	private static function fail( $code, $extra = array() ) {
		return array_merge( array( 'success' => false, 'code' => $code, 'm' => self::message( $code, $extra ) ), isset( $extra['field_id'] ) ? array( 'field_id' => $extra['field_id'] ) : array() );
	}

	/** The stored form (associative rows) or null. */
	public static function form_rows( $form_id ) {
		global $wpdb;
		$t = $wpdb->prefix . 'emsfb_form';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM `{$t}` WHERE form_id = %d", (int) $form_id ) );
		if ( ! is_string( $raw ) || $raw === '' ) return null;
		$json = function_exists( 'emsfb_json_normalize_efb' ) ? emsfb_json_normalize_efb( $raw ) : str_replace( '\\"', '"', $raw );
		$rows = function_exists( 'emsfb_json_decode_efb' ) ? emsfb_json_decode_efb( $json, true ) : json_decode( $json, true );
		return is_array( $rows ) ? $rows : null;
	}

	/** Public part of a create answer (never anything secret: Gateway::create() puts only public data in next). */
	private static function public_next( $next ) {
		$out = array( 'type' => 'none' );
		if ( ! is_array( $next ) ) return $out;
		if ( isset( $next['type'] ) && in_array( $next['type'], array( 'redirect', 'embedded', 'qr', 'none' ), true ) ) $out['type'] = $next['type'];
		if ( isset( $next['url'] ) && is_string( $next['url'] ) && preg_match( '#^https://#i', $next['url'] ) ) $out['url'] = $next['url'];
		if ( isset( $next['url'] ) && is_string( $next['url'] ) && strpos( $next['url'], rest_url() ) === 0 ) $out['url'] = $next['url'];
		if ( isset( $next['client'] ) && is_array( $next['client'] ) ) $out['client'] = $next['client'];
		if ( isset( $next['expires_at'] ) && is_scalar( $next['expires_at'] ) ) $out['expires_at'] = (string) $next['expires_at'];
		return $out;
	}

	private static function pay_answer( array $p, array $next ) {
		$test = $p['mode'] !== 'live';
		return array(
			'success' => true,
			'pay'     => array(
				'uid'         => $p['uid'],
				'sig'         => self::sign( $p['uid'], $p['gateway'] ),
				'gateway'     => $p['gateway'],
				'status'      => $p['status'],
				'next'        => self::public_next( $next ),
				'test_mode'   => $test,
				'total_minor' => (int) $p['amount_minor'],
				'currency'    => $p['currency'],
				'amount_text' => Money::format( (int) $p['amount_minor'], $p['currency'], $p['locale'], $p['gateway'] ),
				'poll_until'  => self::poll_until( $p ),
			),
		);
	}

	/* --- quote (F10 review page) */

	/**
	 * The amount payments/create would ask for these answers, for the review page: the same readiness,
	 * gateway, plan and Pricing::quote() checks as create(), nothing stored, no provider call, no attempt used.
	 *
	 * @param array $a form_id, form (stored rows), rows (validated rows), field_id, locale.
	 * @return array {success, quote: {total_minor, currency, amount}} or a fail() answer (code, m).
	 */
	public static function quote( array $a ) {
		$form = isset( $a['form'] ) && is_array( $a['form'] ) ? $a['form'] : array();
		$fid = isset( $a['field_id'] ) ? (string) $a['field_id'] : '';
		$field = null;
		foreach ( $form as $i => $r ) {
			if ( $i > 0 && is_array( $r ) && isset( $r['id_'], $r['type'] ) && Readiness::is_payment_type( (string) $r['type'] ) && ( $fid === '' || (string) $r['id_'] === $fid ) ) { $field = $r; break; }
		}
		$ready = Readiness::of_form( $form, isset( $a['form_id'] ) ? (int) $a['form_id'] : 0 );
		if ( $ready['has_payment'] && ! $ready['ready'] ) return self::fail( 'pay_not_ready' );
		$gw = $field ? Registry::get( (string) $field['type'] ) : null;
		if ( ! $gw ) return self::fail( 'pay_unavailable' );
		self::$gw_slug = $gw->slug();
		if ( ! self::plan_ok() ) return self::fail( 'pay_unavailable' );
		$sup = array_merge( ( new Gateway_Defaults() )->supports(), (array) $gw->supports() );
		$locale = isset( $a['locale'] ) && is_string( $a['locale'] ) && preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $a['locale'] ) ? $a['locale'] : ( function_exists( 'determine_locale' ) ? determine_locale() : '' );
		$coupon = self::coupon_of( $a, $form );
		if ( isset( $coupon['error'] ) ) return self::fail( $coupon['error'] );
		$quote = Pricing::quote( $form, isset( $a['rows'] ) && is_array( $a['rows'] ) ? $a['rows'] : array(), array( 'field_id' => (string) $field['id_'], 'gateway' => $gw->slug(), 'supports' => $sup, 'coupon' => $coupon ) );
		if ( empty( $quote['ok'] ) ) return self::quote_fail( $quote, $locale, $gw->slug(), $form );
		$out = array( 'total_minor' => (int) $quote['total_minor'], 'currency' => $quote['currency'], 'amount' => Money::format( (int) $quote['total_minor'], $quote['currency'], $locale, $gw->slug() ) );
		foreach ( array( 'subtotal_minor', 'discount_minor', 'fee_minor', 'tax_minor', 'tax_inclusive_minor' ) as $k ) $out[ $k ] = (int) $quote[ $k ];
		if ( ! empty( $quote['recurring'] ) ) {
			$bad = self::recurring_problem( $gw, Settings::load( $gw->slug() ), $quote );
			if ( $bad ) return $bad;
			$rc = $quote['recurring'];
			$out['recurring'] = array( 'interval' => $rc['interval'], 'count' => (int) $rc['count'], 'trial_days' => (int) $rc['trial_days'], 'renewal_minor' => (int) $rc['renewal_minor'],
				'setup_fee_minor' => (int) $rc['setup_fee_minor'], 'renewal' => Money::format( (int) $rc['renewal_minor'], $quote['currency'], $locale, $gw->slug() ) );
		}
		return array( 'success' => true, 'quote' => $out );
	}

	/**
	 * PAY00 §8.6: the parts of the amount kept on the entry's payment row (viewer, e-mails, CSV, receipt), in the
	 * gateway's decimals; only the parts the quote has.
	 */
	public static function breakdown( array $quote, $slug = '' ) {
		$cur = (string) $quote['currency'];
		$d = function ( $m ) use ( $cur, $slug ) { return Money::to_decimal_string( (int) $m, $cur, $slug ); };
		$out = array();
		if ( ! empty( $quote['discount_minor'] ) || ! empty( $quote['fee_minor'] ) || ! empty( $quote['tax_minor'] ) || ! empty( $quote['tax_inclusive_minor'] ) ) $out['pay_subtotal'] = $d( $quote['subtotal_minor'] );
		if ( ! empty( $quote['coupon']['code'] ) ) {
			$out['pay_coupon'] = (string) $quote['coupon']['code'];
			$out['pay_discount'] = $d( $quote['discount_minor'] );
		}
		if ( ! empty( $quote['tax_minor'] ) || ! empty( $quote['tax_inclusive_minor'] ) ) {
			$out['pay_tax'] = $d( ! empty( $quote['tax_minor'] ) ? $quote['tax_minor'] : $quote['tax_inclusive_minor'] );
			$out['pay_tax_mode'] = ! empty( $quote['tax_minor'] ) ? 'exclusive' : 'inclusive';
			$out['pay_tax_label'] = isset( $quote['tax_label'] ) ? (string) $quote['tax_label'] : '';
			$out['pay_tax_rate'] = isset( $quote['tax_rate'] ) ? (string) $quote['tax_rate'] : '';
		}
		if ( ! empty( $quote['fee_minor'] ) ) {
			$out['pay_fee'] = $d( $quote['fee_minor'] );
			$out['pay_fee_label'] = isset( $quote['fee_label'] ) ? (string) $quote['fee_label'] : '';
		}
		return $out;
	}

	/** A failed Pricing::quote() as an answer (a limit's amount, the name of the field in the text). */
	private static function quote_fail( array $quote, $locale, $slug, array $form = array() ) {
		$extra = isset( $quote['field_id'] ) ? array( 'field_id' => $quote['field_id'] ) : array();
		foreach ( $form as $f ) if ( isset( $extra['field_id'] ) && is_array( $f ) && (string) ( $f['id_'] ?? '' ) === $extra['field_id'] && is_scalar( $f['name'] ?? null ) ) $extra['label'] = Field::text( $f['name'], 60 );
		if ( isset( $quote['limit_minor'] ) ) $extra['amount'] = Money::format( $quote['limit_minor'], $quote['currency'], $locale, $slug );
		return self::fail( $quote['error'], $extra );
	}

	/** The page showed another amount (a price was changed meanwhile), or nothing to pay: what it costs now, for the page to show. */
	private static function repriced( $code, array $q, $locale, $slug ) {
		return array( 'm' => self::message( 'quote_changed', array( 'amount' => Money::format( $q['total_minor'], $q['currency'], $locale ?: ( function_exists( 'determine_locale' ) ? determine_locale() : '' ), $slug ) ) ),
			'total_minor' => $q['total_minor'], 'currency' => $q['currency'] ) + self::fail( $code );
	}

	/**
	 * PAY00 §8.7: the coupon of a quote / create request (coupon_code), checked on the stored form: null without a
	 * code, ['error' => code] when it cannot be used, else the Pricing ctx coupon (with its id).
	 */
	private static function coupon_of( array $a, array $form, $email = '' ) {
		$code = isset( $a['coupon_code'] ) && is_scalar( $a['coupon_code'] ) ? trim( (string) $a['coupon_code'] ) : self::$request_coupon;
		if ( $code === '' || ! class_exists( __NAMESPACE__ . '\\Coupons' ) ) return null;
		$c = Coupons::check( $code, $form, isset( $a['form_id'] ) ? (int) $a['form_id'] : 0, $email );
		return empty( $c['ok'] ) ? array( 'error' => $c['error'] ) : $c['coupon'];
	}

	/**
	 * A sent order that costs nothing is an ordinary entry, no payment. Decided here alone, from the stored form and the checked
	 * answers, for every payment field the form's rules do not hide; what the page says about the amount is not read.
	 *
	 * @param array $a form, rows (validated), skip (ids the rules hide), payer_email.
	 * @return array ['row' => the entry's payment row (status free), 'coupon' => id or 0, 'email'], or the refusal (fail()).
	 */
	public static function free( array $a ) {
		$form = $a['form'];
		$skip = array_map( 'strval', $a['skip'] );
		if ( Field::recurring_of( $form[0] ?? null ) !== null ) return self::fail( 'pay_needed' );
		$rows = array_values( array_filter( $a['rows'], function ( $r ) { return is_array( $r ) && ! in_array( $r['type'] ?? '', array( 'w_link', 'payment' ), true ); } ) );
		$best = $coupon = null;
		foreach ( $form as $i => $f ) {
			if ( $i < 1 || ! is_string( $f['type'] ?? null ) || ! isset( $f['id_'] ) || in_array( (string) $f['id_'], $skip, true ) ) continue;
			$old = in_array( strtolower( $f['type'] ), array( 'stripe', 'paypal', 'persiapay', 'zarinpal' ), true );
			if ( ! $old && ! Readiness::is_payment_type( $f['type'] ) ) continue;
			$gw = $old ? null : Registry::get( $f['type'] );
			self::$gw_slug = $slug = $gw ? $gw->slug() : '';
			$c = array( 'field_id' => (string) $f['id_'], 'gateway' => $slug, 'zero' => true, 'skip' => $skip, 'no_calc' => class_exists( '\Emsfb\Calc' ) && ! \Emsfb\Calc::plan_ok( 'calc_price' ), 'no_rules' => ! class_exists( '\Emsfb\Builder_Api' ) || \Emsfb\Builder_Api::logic_validator() === null );
			if ( $gw ) $c['supports'] = array_merge( ( new Gateway_Defaults() )->supports(), (array) $gw->supports() );
			$q = Pricing::quote( $old ? Pricing::plain_form( $form ) : $form, $rows, $c );
			$used = null;
			// A code only where there is something it can take off.
			if ( ! $old && ( empty( $q['ok'] ) ? in_array( $q['error'], array( 'below_min', 'above_max' ), true ) : $q['total_minor'] > 0 ) ) {
				$used = self::coupon_of( $a, $form );
				if ( isset( $used['error'] ) ) return self::fail( $used['error'] );
				if ( $used ) $q = Pricing::quote( $form, $rows, array( 'coupon' => $used ) + $c );
			}
			if ( empty( $q['ok'] ) ) return self::quote_fail( $q, '', $slug, $form );
			if ( $q['total_minor'] > 0 ) return self::repriced( 'pay_needed', $q, '', $slug );
			if ( ! $best || $used ) $best = array( $q, $f, $gw, $slug );
			if ( $used ) $coupon = $used;
		}
		if ( ! $best ) return self::fail( 'pay_needed' );
		list( $q, $f, $gw, $slug ) = $best;
		try { $schema = $gw ? $gw->field_schema() : array(); } catch ( \Throwable $e ) { $schema = array(); }
		$payer = Field::payer( $rows, Field::gateway_options( $f, $schema ), $a['payer_email'], $form );
		return array( 'coupon' => $coupon ? (int) $coupon['id'] : 0, 'email' => strtolower( $payer['email'] ), 'row' => array(
			'id_' => 'payment', 'name' => 'payment', 'amount' => 0, 'type' => 'payment', 'status' => 'free',
			'paymentAmount' => Money::to_decimal_string( 0, $q['currency'], $slug ), 'paymentcurrency' => $q['currency'],
		) + self::breakdown( $q, $slug ) );
	}

	/** The payment this visit started before an order that costs nothing (pay.prev): asked about and closed first, as in create(). null: go on. */
	public static function free_after( $form_id ) {
		$p = self::signed( self::$request_prev );
		if ( ! $p || (int) $p['form_id'] !== (int) $form_id ) return null;
		$was = self::earlier( $p, ! empty( self::$request_prev['sure'] ) );
		if ( ! $was ) self::closed_now();
		return $was;
	}

	/* --- create */

	/**
	 * Called by the form submit handler once every row passed the normal validation.
	 *
	 * @param array $a form_id, form (stored rows), rows (validated), field_id, attempt_key, method, expected_minor (what the
	 *                 visitor saw, or null), page_url, locale, ip, payer_email, description,
	 *                 store_entry (callable(array $rows): array{track,msg_id}|null)
	 * @return array Answer for the browser.
	 */
	public static function create( array $a ) {
		$form = $a['form'];
		$fid = (string) $a['field_id'];
		$field = null;
		foreach ( $form as $i => $r ) {
			if ( $i > 0 && is_array( $r ) && isset( $r['id_'] ) && (string) $r['id_'] === $fid ) { $field = $r; break; }
		}
		// PAY00 readiness: a form that can never take this payment as it is now (keys, add-on, plan,
		// currency, payer fields, …) is refused before anything is stored, whatever the browser sent.
		$ready = Readiness::of_form( $form, isset( $a['form_id'] ) ? (int) $a['form_id'] : 0 );
		if ( $ready['has_payment'] && ! $ready['ready'] ) return self::fail( 'pay_not_ready', array( 'issues' => array_column( $ready['issues'], 'code' ) ) );
		$gw = $field ? Registry::get( isset( $field['type'] ) ? (string) $field['type'] : '' ) : null;
		if ( ! $gw ) return self::fail( 'pay_unavailable' );
		// §25.4: the chosen gateway must be one the visitor could choose (enabled on the form and ready).
		if ( $ready['has_payment'] && isset( $ready['gateways'] ) && ! in_array( $fid, $ready['gateways'], true ) ) return self::fail( 'pay_unavailable' );
		self::$gw_slug = $gw->slug();
		if ( ! self::plan_ok() ) return self::fail( 'pay_unavailable' );
		if ( ! Store::ready() ) return self::fail( 'pay_unavailable' );
		$slug = $gw->slug();
		$settings = Settings::load( $slug );
		$mode = $settings->mode();
		if ( ! $gw->is_configured( $settings, $mode ) ) return self::fail( 'pay_unavailable' );
		$form_id = (int) $a['form_id'];
		$attempt = isset( $a['attempt_key'] ) ? (string) $a['attempt_key'] : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $attempt ) ) return self::fail( 'attempt_used' );

		// A known key: the page got no answer to the last request, or a double click. The same answers get the stored order.
		// With others (a corrected e-mail, another choice) that order is an earlier one, and the next key is this order's.
		$sent = self::sent( $a );
		$known = null;
		for ( $i = 0; $i < 20 && ( $p = Store::find_by_attempt( $form_id, $attempt ) ); $i++ ) {
			$known = $p;
			$attempt = self::next_key( $attempt );
		}
		if ( $known && ( $i > 19 || self::same_order( $known, $sent, $a ) ) ) return $i > 19 ? self::fail( 'attempt_used' ) : self::replay( $known );
		if ( $known && self::opening( $known ) ) return self::fail( 'in_progress' );
		$prev = self::signed( self::$request_prev );
		if ( $prev && (int) $prev['form_id'] !== $form_id ) $prev = null;
		if ( $prev ) {
			$was = self::earlier( $prev, ! empty( self::$request_prev['sure'] ) );
			if ( $was ) return $was;
			self::closed_now();
		}
		// The page does not know this one: nobody was sent to its provider, so there is nothing to ask the visitor (sure).
		if ( $known && ( ! $prev || ( $known['id'] !== $prev['id'] && ( ! $known['msg_id'] || $known['msg_id'] !== $prev['msg_id'] ) ) ) ) {
			$was = self::earlier( $known, true );
			if ( $was ) return $was;
			self::closed_now( 'other answers were sent' );
		}

		$sup = array_merge( ( new Gateway_Defaults() )->supports(), (array) $gw->supports() );
		$coupon = self::coupon_of( $a, $form );
		if ( isset( $coupon['error'] ) ) return self::fail( $coupon['error'] );
		$quote = Pricing::quote( $form, $a['rows'], array( 'field_id' => $fid, 'gateway' => $slug, 'supports' => $sup, 'coupon' => $coupon ) );
		if ( empty( $quote['ok'] ) ) return self::quote_fail( $quote, isset( $a['locale'] ) ? $a['locale'] : '', $slug, $form );
		$locale = isset( $a['locale'] ) && is_string( $a['locale'] ) && preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $a['locale'] ) ? $a['locale'] : ( function_exists( 'determine_locale' ) ? determine_locale() : '' );
		$method = isset( $a['method'] ) && is_string( $a['method'] ) && preg_match( '/^[a-z0-9_]{1,30}$/', $a['method'] ) ? $a['method'] : '';
		// A recurring form needs Pro and a gateway that can run its setting; a first payment of 0 (trial) is
		// checked against the limits with the renewal's amount.
		$recurring = ! empty( $quote['recurring'] );
		if ( $recurring ) {
			$bad = self::recurring_problem( $gw, $settings, $quote );
			if ( $bad ) return $bad;
		}
		$check_minor = $recurring && (int) $quote['total_minor'] === 0 ? (int) $quote['recurring']['renewal_minor'] : (int) $quote['total_minor'];
		$mctx = $recurring ? array( 'recurring' => true, 'zero_first' => (int) $quote['total_minor'] === 0 ) : array();
		$limit = self::method_limit( $gw, $settings, $method, $check_minor, $quote['currency'], $locale, $mctx );
		if ( $limit ) return $limit;
		// A recurring form's renewal is checked too (not only today's amount), so a renewal the
		// gateway cannot write is refused before anything is stored, with the owner's alert.
		foreach ( array_unique( $recurring ? array( (int) $quote['total_minor'], (int) $quote['recurring']['renewal_minor'] ) : array( $check_minor ) ) as $amt ) {
			if ( $amt <= 0 ) continue;
			$bad = self::amount_problem( $gw, $settings, $mode, $amt, $quote['currency'], array( $form_id, isset( $form[0]['formName'] ) && is_string( $form[0]['formName'] ) ? str_replace( '@efb@dq#', '"', $form[0]['formName'] ) : '' ) );
			if ( $bad ) return $bad;
		}
		if ( isset( $a['expected_minor'] ) && $a['expected_minor'] !== null && $a['expected_minor'] !== '' && (int) $a['expected_minor'] !== (int) $quote['total_minor'] ) {
			return self::repriced( 'quote_changed', $quote, $locale, $slug );
		}

		$uid = Store::new_uid();
		$form0 = is_array( $form[0] ) ? $form[0] : array();
		$pay_row = array(
			'id_'             => 'payment',
			'name'            => 'payment',
			'amount'          => 0,
			'type'            => 'payment',
			'paymentGateway'  => $slug,
			'paymentIntent'   => '',
			'paymentAmount'   => Money::to_decimal_string( $quote['total_minor'], $quote['currency'], $slug ),
			'paymentcurrency' => $quote['currency'],
			'paymentmethod'   => isset( $form0['paymentmethod'] ) && is_string( $form0['paymentmethod'] ) ? $form0['paymentmethod'] : 'charge',
			'paymentCreated'  => function_exists( 'wp_date' ) ? wp_date( 'Y/m/d H:i' ) : gmdate( 'Y/m/d H:i' ),
			'status'          => 'pending',
			'mode'            => $mode,
			'pay_uid'         => $uid,
		);
		$pay_row += self::breakdown( $quote, $slug );
		// The payer values the gateway needs (empty or in the wrong format): a field-level answer
		// before anything is stored, so a visitor who corrects the field leaves no half entry behind.
		$plain_rows = array();
		foreach ( $a['rows'] as $r ) {
			if ( is_array( $r ) && ! in_array( $r['type'] ?? '', array( 'w_link', 'payment' ), true ) ) $plain_rows[] = $r;
		}
		try { $schema = $gw->field_schema(); } catch ( \Throwable $e ) { $schema = array(); }
		$missing = self::payer_check( $gw, $settings, $form, $field, $schema, $plain_rows, $method, isset( $a['payer_email'] ) ? (string) $a['payer_email'] : '' );
		if ( $missing ) return $missing;
		// The checkout context core builds for the gateway: the field's options, the payer from the
		// mapped fields, the submitted rows (read only), the browser adapter's token (never stored).
		$options = Field::gateway_options( $field, $schema );
		$payer = Field::payer( $plain_rows, $options, isset( $a['payer_email'] ) ? (string) $a['payer_email'] : '', $form );
		// §8.7: the per-e-mail limit once the payer is known, then one use held before anything is stored (race-safe).
		if ( $coupon ) {
			$again = Coupons::check( $coupon['code'], $form, $form_id, strtolower( $payer['email'] ) );
			if ( empty( $again['ok'] ) ) return self::fail( $again['error'] );
			if ( ! empty( $again['per_email'] ) && $payer['email'] === '' ) return self::fail( 'coupon_email_needed' );
		}
		// Everything about this attempt is in order: only now it counts on the form's limit.
		if ( ! self::form_place( $form_id ) ) return self::fail( 'efb_rate_limited' );
		if ( $coupon && ! Coupons::hold( $coupon['id'] ) ) {
			self::form_place( $form_id, true );
			return self::fail( Coupons::$refused );
		}
		// Given back when no payment is stored, also when store_entry answers the visitor itself and ends the request.
		$open = true;
		$undo = function () use ( &$open, $coupon, $form_id ) {
			if ( ! $open ) return;
			$open = false;
			if ( $coupon ) Coupons::unhold( $coupon['id'] );
			self::form_place( $form_id, true );
		};
		register_shutdown_function( $undo );

		$rows = array();
		foreach ( $a['rows'] as $r ) {
			if ( is_array( $r ) && ( $r['type'] ?? '' ) === 'w_link' ) continue;
			$rows[] = $r;
		}
		$rows[] = $pay_row;
		foreach ( $a['rows'] as $r ) {
			if ( is_array( $r ) && ( $r['type'] ?? '' ) === 'w_link' ) $rows[] = $r;
		}
		$entry = call_user_func( $a['store_entry'], $rows );
		if ( ! is_array( $entry ) || empty( $entry['track'] ) ) {
			$undo();
			return self::fail( 'gateway_error' );
		}

		$return_to = '';
		if ( ! empty( $a['page_url'] ) && is_string( $a['page_url'] ) ) {
			$u = remove_query_arg( array( 'efb_pay', 'efb_ps' ), $a['page_url'] );
			if ( class_exists( '\\Emsfb\\Notify_Queue' ) ) $u = \Emsfb\Notify_Queue::back( $u );
			$return_to = (string) wp_validate_redirect( $u, '' );
		}
		$p = Store::insert( array(
			'uid'          => $uid,
			'form_id'      => $form_id,
			'field_id'     => $fid,
			'msg_id'       => isset( $entry['msg_id'] ) ? (int) $entry['msg_id'] : 0,
			'track'        => (string) $entry['track'],
			'gateway'      => $slug,
			'mode'         => $mode,
			'amount_minor' => (int) $quote['total_minor'],
			'currency'     => $quote['currency'],
			'kind'         => $recurring ? 'subscription' : 'one_time',
			'quote'        => wp_json_encode_efb_pay( $quote + array( 'sent' => $sent ) ),
			'coupon_code'  => $coupon ? (string) $coupon['code'] : '',
			'attempt_key'  => $attempt,
			'payer_email'  => substr( $payer['email'], 0, 190 ),
			'payer_name'   => substr( $payer['name'], 0, 190 ),
			'return_to'    => substr( $return_to, 0, 500 ),
			'locale'       => $locale,
			'ip'           => isset( $a['ip'] ) ? substr( (string) $a['ip'], 0, 45 ) : '',
		) );
		if ( ! $p ) {
			$undo();
			$prev = Store::find_by_attempt( $form_id, $attempt );
			if ( $prev && ! self::same_order( $prev, $sent, $a ) ) return self::fail( 'in_progress' );
			return $prev ? self::replay( $prev ) : self::fail( 'gateway_error' );
		}
		$open = false;
		if ( $coupon ) Coupons::bind( $p['id'] );
		Store::log_event( $p['id'], $slug, 'api', array( 'type' => 'create', 'to_status' => 'created', 'note' => 'quote ' . $quote['hash'] ) );
		// Two payments sent at once by one e-mail both passed the per-e-mail check; counted again now
		// that this row is stored, only the earlier ones keep the code.
		if ( $coupon && ! empty( $again['per_email'] ) && Coupons::uses_by( $coupon['code'], $payer['email'], $p['id'] ) > (int) $again['per_email'] ) {
			Store::transition( $p['id'], 'failed' );
			Coupons::release( $p );
			Store::log_event( $p['id'], $slug, 'api', array( 'type' => 'create_failed', 'from_status' => 'created', 'to_status' => 'failed', 'note' => 'coupon_email_used' ) );
			return self::fail( 'coupon_email_used' );
		}

		// The description is the stored form's name (server truth); the browser's copy only when it has none.
		$desc = isset( $form0['formName'] ) && is_string( $form0['formName'] ) && trim( $form0['formName'] ) !== '' ? $form0['formName'] : ( isset( $a['description'] ) ? (string) $a['description'] : '' );
		$ctx = new Checkout_Context( array(
			'description'  => substr( Field::text( str_replace( '@efb@dq#', '"', $desc ), 120 ), 0, 360 ),
			'rows'         => $plain_rows,
			'field'        => $options,
			'payer'        => $payer,
		) );
		if ( $recurring ) $ctx->recurring = Subscriptions::context_plan( $p, $quote['recurring'] );
		return self::start( $gw, $settings, $p, $ctx, $method, $locale, $a, $quote );
	}

	/**
	 * Hands a stored payment to Gateway::create() and records the answer (create and retry).
	 * $ctx already holds rows, field and payer; the addresses, method and token are added here.
	 */
	private static function start( Gateway $gw, Settings $settings, array $p, Checkout_Context $ctx, $method, $locale, array $a, array $quote ) {
		$slug = $gw->slug();
		$ctx->return_url = self::return_url( $p );
		$ctx->cancel_url = add_query_arg( 'c', '1', self::return_url( $p ) );
		$ctx->webhook_url = self::webhook_url( $slug );
		$ctx->locale = $locale;
		$ctx->method = $method;
		$ctx->payer_email = $p['payer_email'];
		$ctx->metadata = array( 'efb_uid' => $p['uid'], 'form_id' => (int) $p['form_id'], 'track' => $p['track'] );
		$ctx->client_token = self::client_token( isset( $a['client_token'] ) ? $a['client_token'] : '' );
		$ctx->client_data = self::client_data( isset( $a['client_data'] ) ? $a['client_data'] : array() );
		if ( function_exists( 'apply_filters' ) ) {
			$f = apply_filters( 'efb_payment_create_args', $ctx, $p, $quote );
			if ( $f instanceof Checkout_Context ) $ctx = $f;
		}
		try {
			$res = $gw->create( new Payment( $p ), $settings, $ctx );
		} catch ( \Throwable $e ) {
			$res = Create_Result::fail( 'exception', Redactor::redact_string( $e->getMessage() ) );
		}
		$ctx->client_token = ''; // never kept past the call
		if ( ! $res instanceof Create_Result || ! $res->ok || $res->gateway_ref === '' ) {
			$err = $res instanceof Result ? $res->error . ' ' . $res->message : 'bad_result';
			Store::transition( $p['id'], 'failed' );
			if ( ! empty( $p['coupon_code'] ) && class_exists( __NAMESPACE__ . '\\Coupons' ) ) Coupons::release( $p );
			$out = self::create_failure( $gw, $settings, $p, $res, $ctx );
			// The record keeps what the visitor was told (code and sentence) beside the provider's error.
			Store::log_event( $p['id'], $slug, 'api', array( 'type' => 'create_failed', 'from_status' => 'created', 'to_status' => 'failed', 'note' => Redactor::redact_string( $err ), 'payload' => array( 'visitor_code' => $out['code'], 'visitor' => $out['m'] ) ) );
			return $out;
		}
		self::clear_owner_alert( $slug, $p['mode'], (int) $p['form_id'] );
		$next = self::public_next( $res->next );
		$got = array(
			'gateway_ref' => substr( $res->gateway_ref, 0, 100 ),
			'method'      => substr( (string) ( $res->method !== '' ? $res->method : $ctx->method ), 0, 40 ),
			'expires_at'  => $res->expires_at ? gmdate( 'Y-m-d H:i:s', is_numeric( $res->expires_at ) ? (int) $res->expires_at : strtotime( $res->expires_at ) ) : null,
			'next_json'   => wp_json_encode_efb_pay( $next ),
		);
		$moved = Store::transition( $p['id'], 'pending', $got );
		if ( ! $moved ) Store::update( $p['id'], $got ); // moved meanwhile: money that comes in is found by the reference
		if ( (string) $res->sub_ref !== '' ) Store::update( $p['id'], array( 'gateway_sub_ref' => substr( (string) $res->sub_ref, 0, 100 ) ) );
		Store::log_event( $p['id'], $slug, 'api', array( 'type' => 'created', 'from_status' => 'created', 'to_status' => 'pending', 'note' => 'ref ' . $res->gateway_ref ) );
		$p = Store::get( $p['id'] );
		// A provider that says "paid" already is checked against its API, never taken from create().
		if ( in_array( $res->status, array( 'paid', 'authorized' ), true ) ) {
			self::refresh( $p, 'api' );
			$p = Store::get( $p['id'] );
		}
		// Ended here, or the entry paid with another attempt, while the provider opened this one: nobody is sent there.
		$paid = Store::finalized_sibling( (int) $p['msg_id'], (int) $p['id'] );
		if ( $paid || ( ! $moved && in_array( $p['status'], array( 'failed', 'canceled', 'expired' ), true ) ) ) {
			if ( self::close_remote( $p ) ) self::move( $p, 'canceled', array(), 'api', 'not needed any more' );
			return $paid ? self::paid_answer( $paid ) : self::fail( 'gateway_error' );
		}
		if ( function_exists( 'wp_schedule_single_event' ) ) wp_schedule_single_event( Store::time() + 600, 'emsfb_pmt_reconcile' );
		$out = self::pay_answer( $p, $next );
		$out['track'] = $p['track'];
		$out['msg_id'] = (int) $p['msg_id'];
		return $out;
	}

	/**
	 * The visitor's answer for a create() that did not start a payment: the gateway's own visitor text, else a safe message
	 * for the reason; a refused payer value → payer_invalid at its field. Reason config also alerts the owner.
	 */
	private static function create_failure( Gateway $gw, Settings $settings, array $p, $res, Checkout_Context $ctx ) {
		$err = $res instanceof Result ? (string) $res->error : 'bad_result';
		$reason = $res instanceof Result ? Reasons::clean( $res->reason ) : '';
		if ( $reason === '' ) $reason = Reasons::of_error( $err );
		if ( $reason === 'config' ) self::owner_alert( $gw, $p['mode'], $err, $res instanceof Result ? Field::text( (string) $res->message, 300 ) : '' );
		$visitor = $res instanceof Result ? Field::text( (string) $res->visitor_message, 200 ) : '';
		if ( $reason === 'payer_invalid' && $res instanceof Result && preg_match( '/^pgw_[a-z0-9_]{1,40}$/', (string) $res->payer_key ) ) {
			$fid = Field::field_id( isset( $ctx->field[ $res->payer_key ] ) ? $ctx->field[ $res->payer_key ] : '' );
			$form = self::form_rows( $p['form_id'] );
			if ( $fid === '' && $res->payer_key === 'pgw_map_email' && is_array( $form ) ) $fid = Field::confirmation_email_field( $form );
			$d = null;
			try { foreach ( Field::clean_schema( $gw->field_schema() ) as $e ) { if ( $e['key'] === $res->payer_key ) $d = $e; } } catch ( \Throwable $e ) { $d = null; }
			if ( $fid !== '' ) {
				$label = self::field_name( is_array( $form ) ? $form : array(), $fid, $d ? $d['label'] : '' );
				return self::fail( 'payer_invalid', array( 'gateway' => $gw->slug(), 'field_id' => $fid, 'label' => $label, 'format' => $d && $d['format'] !== '' ? $d['format'] : 'value', 'visitor' => $visitor !== '' ? $visitor : ( $d ? $d['invalid_message'] : '' ) ) );
			}
		}
		if ( $visitor !== '' ) return self::fail( 'gateway_declined', array( 'visitor' => $visitor, 'reason' => $reason ) );
		if ( $reason === 'config' || $reason === 'payer_invalid' ) return self::fail( 'pay_unavailable' );
		if ( $reason !== '' ) return self::fail( $reason );
		return self::fail( 'gateway_error' );
	}

	/** QA3-009: Gateway::amount_problem() before anything is stored; reason config alerts the owner. */
	private static function amount_problem( Gateway $gw, Settings $s, $mode, $total, $currency, $form = array( 0, '' ) ) {
		if ( ! method_exists( $gw, 'amount_problem' ) ) return null;
		try { $r = $gw->amount_problem( (int) $total, (string) $currency, $s ); } catch ( \Throwable $e ) { $r = null; }
		if ( ! $r instanceof Result || $r->ok ) return null;
		$reason = Reasons::clean( $r->reason );
		if ( $reason === '' ) $reason = Reasons::of_error( (string) $r->error );
		Store::log_event( null, $gw->slug(), 'api', array( 'type' => 'amount_refused', 'note' => Redactor::redact_string( $r->error . ' ' . $total . ' ' . $currency ) ) );
		if ( $reason === 'config' ) self::owner_alert( $gw, $mode, (string) $r->error, Field::text( (string) $r->message, 300 ), true, $form ); // the form's total: that form's alert
		$visitor = Field::text( (string) $r->visitor_message, 200 );
		if ( $visitor !== '' ) return self::fail( 'gateway_declined', array( 'visitor' => $visitor, 'reason' => $reason ) );
		return self::fail( 'pay_unavailable' );
	}

	/**
	 * A visitor could not pay because of the gateway's setup (keys refused, wrong mode, currency …): a notice on its settings
	 * card and, at most once a day per gateway, an e-mail. Cleared by the next payment that starts in that
	 * mode; a problem of one form's total ($form = array( id, name )) only by a payment of that form. The option keeps the
	 * latest alert at its top, with 'gw' and 'forms' (form id => alert) beside it.
	 */
	public static function owner_alert( Gateway $gw, $mode, $error, $message, $own = false, $form = array( 0, '' ) ) {
		$slug = $gw->slug();
		$a = array( 'at' => Store::time(), 'mode' => $mode === 'live' ? 'live' : 'test', 'error' => substr( preg_replace( '/[^a-z0-9_.-]/i', '', (string) $error ), 0, 60 ), 'm' => Field::text( Redactor::redact_string( (string) $message ), 300 ), 'own' => $own && trim( (string) $message ) !== '' ? 1 : 0, 'form' => (int) $form[0], 'fname' => Field::text( (string) $form[1], 120 ) );
		list( $g, $forms ) = self::alerts( $slug );
		if ( $a['form'] ) $forms[ $a['form'] ] = $a; else $g = $a;
		update_option( 'emsfb_pmt_alert_' . $slug, $a + array( 'gw' => $g, 'forms' => $forms ), false );
		Store::log_event( null, $slug, 'api', array( 'type' => 'config_failed', 'note' => $a['mode'] . ' ' . $a['error'] ) );
		if ( function_exists( 'wp_mail' ) && ! get_transient( 'emsfb_pmt_alert_mail_' . $slug ) ) {
			set_transient( 'emsfb_pmt_alert_mail_' . $slug, 1, DAY_IN_SECONDS );
			$site = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : '';
			/* translators: %s: gateway name */
			$subject = sprintf( __( 'Visitors cannot pay with %s', 'easy-form-builder' ), $gw->label() ) . ' [' . $site . ']';
			wp_mail( get_option( 'admin_email' ), $subject, self::owner_alert_text( $gw, $a ) . "\n\n" . ( function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=Emsfb_payments&tab=gateways' ) : '' ) . "\n" );
		}
	}

	/** The owner's words for a stored alert (settings card, e-mail). */
	public static function owner_alert_text( Gateway $gw, array $a ) {
		$when = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', (int) $a['at'] ) : gmdate( 'Y-m-d H:i', (int) $a['at'] );
		$mode = $a['mode'] === 'live' ? __( 'Live', 'easy-form-builder' ) : __( 'Test', 'easy-form-builder' );
		if ( ! empty( $a['own'] ) && $a['m'] !== '' ) {
			/* translators: %1$s: date and time, %2$s: gateway name, %3$s: Live or Test, %4$s: the gateway's own explanation */
			$t = sprintf( __( 'On %1$s a visitor could not pay with %2$s (%3$s mode). %4$s', 'easy-form-builder' ), $when, $gw->label(), $mode, $a['m'] );
		} else {
			/* translators: %1$s: date and time, %2$s: gateway name, %3$s: Live or Test, %4$s: error code */
			$t = sprintf( __( 'On %1$s a visitor could not pay because %2$s refused the payment set-up of %3$s mode (%4$s). Check the keys and the account (currencies, payment methods), then press Test connection.', 'easy-form-builder' ), $when, $gw->label(), $mode, $a['error'] !== '' ? $a['error'] : '-' );
			if ( $a['m'] !== '' ) $t .= ' ' . $a['m'];
		}
		/* translators: %1$s: form name, %2$d: form id */
		return ! empty( $a['form'] ) ? $t . ' ' . sprintf( __( 'Form: %1$s (#%2$d).', 'easy-form-builder' ), (string) ( $a['fname'] ?? '' ), (int) $a['form'] ) : $t;
	}

	/** The open alerts of a gateway: array( the gateway's or null, form id => alert ); an earlier version's alert is the gateway's. */
	public static function alerts( $slug ) {
		$o = function_exists( 'get_option' ) ? get_option( 'emsfb_pmt_alert_' . $slug ) : null;
		if ( ! is_array( $o ) || ! isset( $o['at'] ) ) return array( null, array() );
		$forms = isset( $o['forms'] ) && is_array( $o['forms'] ) ? array_filter( $o['forms'], 'is_array' ) : array();
		return array( array_key_exists( 'gw', $o ) ? ( is_array( $o['gw'] ) ? $o['gw'] : null ) : ( empty( $o['form'] ) ? $o : null ), $forms );
	}

	/** A payment started in this mode: the keys work (the gateway's alert goes) and this form's total was taken. */
	public static function clear_owner_alert( $slug, $mode, $form_id = 0 ) {
		$mode = $mode === 'live' ? 'live' : 'test';
		list( $g, $forms ) = self::alerts( $slug );
		if ( ! $g && ! $forms ) return;
		if ( $g && $g['mode'] === $mode ) $g = null;
		if ( isset( $forms[ $form_id ] ) && $forms[ $form_id ]['mode'] === $mode ) unset( $forms[ $form_id ] );
		$left = array_merge( $g ? array( $g ) : array(), array_values( $forms ) );
		if ( ! $left ) {
			delete_option( 'emsfb_pmt_alert_' . $slug );
			return;
		}
		usort( $left, function ( $x, $y ) { return (int) $y['at'] - (int) $x['at']; } );
		update_option( 'emsfb_pmt_alert_' . $slug, array_diff_key( $left[0], array( 'gw' => 1, 'forms' => 1 ) ) + array( 'gw' => $g, 'forms' => $forms ), false );
	}

	/**
	 * The payer values the gateway needs (field_schema: required / required_for, format, countries): payer_missing or
	 * payer_invalid with the field_id, so the page shows it at the field; null when everything fits. An option that is not
	 * mapped to a field is not checked (the owner is warned at Save); the payer e-mail falls back like Field::payer().
	 */
	private static function payer_check( Gateway $gw, Settings $s, array $form, array $field, $schema, array $rows, $method, $conf_email = '' ) {
		try { $list = Registry::normalize_methods( $gw->methods( $s ) ); } catch ( \Throwable $e ) { $list = array(); }
		$offered = Field::offered_methods( $field, array( 'methods' => $list ) );
		$chosen = $method !== '' ? array( $method ) : ( is_array( $offered ) && count( $offered ) === 1 ? $offered : array() );
		$labels = array();
		foreach ( $list as $m ) $labels[ $m[0] ] = $m[1];
		$conf = Field::confirmation_email_field( $form );
		foreach ( Field::clean_schema( $schema ) as $d ) {
			if ( $d['type'] !== 'field' ) continue;
			$need = $d['required'] && ! $d['required_for'];
			$for = '';
			if ( ! $need && $d['required_for'] && $chosen && array_intersect( $chosen, $d['required_for'] ) ) { $need = true; $for = isset( $labels[ $chosen[0] ] ) ? $labels[ $chosen[0] ] : $chosen[0]; }
			$fid = Field::field_id( isset( $field[ $d['key'] ] ) ? $field[ $d['key'] ] : '' );
			if ( $fid === '' && $d['key'] === 'pgw_map_email' ) $fid = $conf;
			// Only what this payment needs is checked (a value the chosen method does not need is passed on as typed).
			if ( $fid === '' || ! $need ) continue;
			$val = '';
			foreach ( $rows as $r ) {
				if ( is_array( $r ) && isset( $r['id_'] ) && (string) $r['id_'] === $fid && isset( $r['value'] ) && is_scalar( $r['value'] ) ) { $val = trim( str_replace( '@efb@dq#', '"', (string) $r['value'] ) ); break; }
			}
			$name = self::field_name( $form, $fid, $d['label'] );
			if ( $val === '' ) return self::fail( 'payer_missing', array( 'gateway' => $gw->slug(), 'field_id' => $fid, 'label' => $name, 'method' => $for, 'visitor' => $d['visitor_message'] ) );
			$problem = Field::payer_problem( $d, $val, $d['format'] === 'country' ? Field::country_iso( $form, $fid, $val ) : '' );
			if ( $problem !== '' ) return self::fail( 'payer_invalid', array( 'gateway' => $gw->slug(), 'field_id' => $fid, 'label' => $name, 'format' => $problem === 'country' ? 'country_not_allowed' : ( $problem === 'chars' ? 'chars' : $d['format'] ), 'chars' => $d['reject'], 'method' => $for, 'visitor' => $problem === 'chars' ? '' : $d['invalid_message'] ) );
		}
		return null;
	}

	/** The form's own name of a field ($fallback when it has none). */
	private static function field_name( array $form, $fid, $fallback ) {
		foreach ( $form as $i => $f ) {
			if ( $i > 0 && is_array( $f ) && isset( $f['id_'], $f['name'] ) && (string) $f['id_'] === (string) $fid && is_string( $f['name'] ) && $f['name'] !== '' ) return Field::text( str_replace( '@efb@dq#', '"', $f['name'] ), 80 );
		}
		return $fallback;
	}

	/** The browser adapter's opaque token: printable ASCII, at most 4096 characters, else ''. */
	public static function client_token( $t ) {
		return is_string( $t ) && strlen( $t ) <= 4096 && preg_match( '/^[\x21-\x7E]{1,4096}$/', $t ) ? $t : '';
	}

	/** The adapter's small public data: flat, keys [a-z0-9_], scalar values of at most 200 characters, 2 KB in all. */
	public static function client_data( $d ) {
		$out = array();
		if ( ! is_array( $d ) ) return $out;
		foreach ( $d as $k => $v ) {
			if ( count( $out ) >= 20 || ! is_string( $k ) || ! preg_match( '/^[a-z0-9_]{1,40}$/', $k ) ) continue;
			if ( is_bool( $v ) || is_int( $v ) ) $out[ $k ] = $v;
			elseif ( is_string( $v ) ) $out[ $k ] = Field::text( $v, 200 );
		}
		$j = wp_json_encode_efb_pay( $out );
		return strlen( $j ) <= 2048 ? $out : array();
	}

	/**
	 * The chosen method's own limits (Gateway::methods() extras min_minor / max_minor): a specific
	 * answer instead of the provider's generic refusal. null when the amount fits or there is no limit.
	 */
	private static function method_limit( Gateway $gw, Settings $s, $method, $total, $currency, $locale, array $extra = array() ) {
		if ( $method === '' ) return null;
		try { $list = Registry::normalize_methods( $gw->methods_for( $s, array( 'currency' => $currency, 'amount_minor' => $total ) + $extra ), '' ); } catch ( \Throwable $e ) { return null; }
		foreach ( $list as $m ) {
			if ( $m[0] !== $method || ! isset( $m[2] ) ) continue;
			$min = isset( $m[2]['min_minor'][ $currency ] ) ? (int) $m[2]['min_minor'][ $currency ] : null;
			$max = isset( $m[2]['max_minor'][ $currency ] ) ? (int) $m[2]['max_minor'][ $currency ] : null;
			if ( $min !== null && $total < $min ) return self::fail( 'method_below_min', array( 'method' => Field::text( $m[1], 60 ), 'amount' => Money::format( $min, $currency, $locale, $gw->slug() ) ) );
			if ( $max !== null && $total > $max ) return self::fail( 'method_above_max', array( 'method' => Field::text( $m[1], 60 ), 'amount' => Money::format( $max, $currency, $locale, $gw->slug() ) ) );
		}
		return null;
	}

	/* --- retry */

	/**
	 * "Try again" / "Get a new QR code": a new attempt for the SAME pending entry (stored rows, amount and quote), once
	 * earlier() has asked the provider about those it already has. A repeated attempt key gives the first answer again.
	 *
	 * @param array $a uid, sig (of the previous attempt), attempt_key, sure, method, client_token, client_data, locale
	 */
	public static function retry( array $a ) {
		$uid = isset( $a['uid'] ) ? (string) $a['uid'] : '';
		$prev = Store::ready() ? Store::find_by_uid( $uid ) : null;
		if ( ! $prev || ! self::verify_sig( $uid, $prev['gateway'], isset( $a['sig'] ) ? (string) $a['sig'] : '' ) ) return self::fail( 'retry_unavailable' );
		$attempt = isset( $a['attempt_key'] ) ? (string) $a['attempt_key'] : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $attempt ) ) return self::fail( 'attempt_used' );
		$again = Store::find_by_attempt( (int) $prev['form_id'], $attempt );
		if ( $again ) return self::replay( $again );
		$was = self::earlier( $prev, ! empty( $a['sure'] ) );
		if ( $was ) return $was;
		$prev = Store::get( $prev['id'] );
		if ( ! in_array( $prev['status'], array( 'created', 'pending', 'failed', 'canceled', 'expired' ), true ) || ! empty( $prev['finalized_at'] ) || empty( $prev['msg_id'] ) ) return self::fail( 'retry_unavailable' );
		$paid = Store::finalized_sibling( (int) $prev['msg_id'], 0 );
		if ( $paid && $paid['status'] !== 'refunded' ) return self::paid_answer( $paid );
		if ( $paid || Store::count_by_msg( (int) $prev['msg_id'] ) >= 10 ) return self::fail( 'retry_unavailable' );
		$gw = Registry::get( $prev['gateway'] );
		if ( ! $gw || ! self::plan_ok() ) return self::fail( 'pay_unavailable' );
		self::$gw_slug = $gw->slug();
		$settings = Settings::load( $prev['gateway'] );
		if ( ! $gw->is_configured( $settings, $settings->mode() ) ) return self::fail( 'pay_unavailable' );
		$form = self::form_rows( $prev['form_id'] );
		$field = null;
		foreach ( is_array( $form ) ? $form : array() as $i => $r ) {
			if ( $i > 0 && is_array( $r ) && isset( $r['id_'] ) && (string) $r['id_'] === (string) $prev['field_id'] && ( $r['type'] ?? '' ) === $prev['gateway'] ) { $field = $r; break; }
		}
		$entry = self::entry_of( $prev );
		if ( ! $field || ! $entry || (string) $entry['read_'] !== '2' ) return self::fail( 'retry_unavailable' );
		$locale = isset( $a['locale'] ) && is_string( $a['locale'] ) && preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $a['locale'] ) ? $a['locale'] : (string) $prev['locale'];
		$method = isset( $a['method'] ) && is_string( $a['method'] ) && preg_match( '/^[a-z0-9_]{1,30}$/', $a['method'] ) ? $a['method'] : '';
		$limit = self::method_limit( $gw, $settings, $method, (int) $prev['amount_minor'], $prev['currency'], $locale );
		if ( $limit ) return $limit;
		$other = self::take_turn( (int) $prev['msg_id'] );
		if ( $other ) return $other;
		try {
			if ( ! self::form_place( $prev['form_id'] ) ) return self::fail( 'efb_rate_limited' );
			// An entry whose place was given back takes it again, or is refused (full, closed) before anything is stored.
			if ( function_exists( 'apply_filters' ) ) {
				$gate = apply_filters( 'efb_payment_retry_gate', null, $prev );
				if ( is_array( $gate ) && ! empty( $gate['code'] ) && self::form_place( $prev['form_id'], true ) ) return self::fail( (string) $gate['code'], array( 'visitor' => isset( $gate['m'] ) ? (string) $gate['m'] : '' ) );
			}
			// §8.7: the code's use goes with the new attempt (taken over, or held again).
			$carried = empty( $prev['coupon_code'] ) ? 1 : Coupons::carry( $prev );
			if ( $carried === 0 && self::form_place( $prev['form_id'], true ) ) return self::fail( Coupons::$refused );

			$other = self::begun( (int) $prev['msg_id'] ); // this request slept for so long that another one had its turn
			$p = $other ? null : Store::insert( array(
				'uid'          => Store::new_uid(),
				'form_id'      => (int) $prev['form_id'],
				'field_id'     => (string) $prev['field_id'],
				'msg_id'       => (int) $prev['msg_id'],
				'track'        => (string) $prev['track'],
				'gateway'      => (string) $prev['gateway'],
				'mode'         => $settings->mode(),
				'amount_minor' => (int) $prev['amount_minor'],
				'currency'     => (string) $prev['currency'],
				'kind'         => (string) $prev['kind'],
				'quote'        => (string) $prev['quote'],
				'coupon_code'  => (string) $prev['coupon_code'],
				'attempt_key'  => $attempt,
				'payer_email'  => (string) $prev['payer_email'],
				'payer_name'   => (string) $prev['payer_name'],
				'return_to'    => (string) $prev['return_to'],
				'locale'       => $locale,
				'ip'           => (string) $prev['ip'],
			) );
			if ( ! $p ) {
				if ( $carried < 0 ) Coupons::unhold( -$carried );
				// The hold taken over from $prev goes back too.
				if ( $carried === 1 && ! empty( $prev['coupon_code'] ) ) {
					$c = Coupons::find( $prev['coupon_code'] );
					if ( $c ) Coupons::unhold( $c['id'] );
				}
				self::form_place( $prev['form_id'], true );
				if ( $other ) return self::begun_answer( $other );
				$again = Store::find_by_attempt( (int) $prev['form_id'], $attempt );
				return $again ? self::replay( $again ) : self::fail( 'gateway_error' );
			}
			if ( $prev['coupon_code'] !== '' ) Coupons::bind( $p['id'], $carried === 1 ? $prev['id'] : 0 );
		} finally {
			self::turn_over( (int) $prev['msg_id'] );
		}
		Store::log_event( $p['id'], $p['gateway'], 'api', array( 'type' => 'create', 'to_status' => 'created', 'note' => 'retry of ' . $prev['uid'] ) );
		self::closed_now( 'replaced by ' . $p['uid'] );
		self::update_entry( $p, array( 'pay_uid' => $p['uid'], 'status' => 'pending', 'mode' => $p['mode'] ), false, true );
		$rows = array();
		foreach ( self::decode_content( $entry['content'] ) ?: array() as $r ) {
			if ( is_array( $r ) && ! in_array( $r['type'] ?? '', array( 'w_link', 'payment' ), true ) ) $rows[] = $r;
		}
		try { $schema = $gw->field_schema(); } catch ( \Throwable $e ) { $schema = array(); }
		$options = Field::gateway_options( $field, $schema );
		$ctx = new Checkout_Context( array(
			'description' => isset( $form[0]['formName'] ) && is_string( $form[0]['formName'] ) ? Field::text( str_replace( '@efb@dq#', '"', $form[0]['formName'] ), 120 ) : '',
			'rows'        => $rows,
			'field'       => $options,
			'payer'       => Field::payer( $rows, $options, (string) $prev['payer_email'] ),
		) );
		$quote = json_decode( (string) $prev['quote'], true );
		if ( $prev['kind'] === 'subscription' ) $ctx->recurring = Subscriptions::context_plan( $p, is_array( $quote ) && isset( $quote['recurring'] ) ? $quote['recurring'] : null );
		$out = self::start( $gw, $settings, $p, $ctx, $method, $locale, $a, is_array( $quote ) ? $quote : array() );
		unset( $out['track'], $out['msg_id'] );
		return $out;
	}

	/** pay.prev of a payments/create request {uid, sig, sure}: the payment this visit started before (Routes::pay_extras()). */
	public static $request_prev = null;

	/** earlier(): attempts the provider closed for a new one, not written down yet (closed_now()); the newest it asked about. */
	private static $closed = array(), $seen = 0;

	/** The payment of a signed reference {uid, sig}, or null. */
	private static function signed( $a ) {
		$uid = is_array( $a ) && isset( $a['uid'] ) && is_string( $a['uid'] ) ? $a['uid'] : '';
		$p = $uid !== '' && Store::ready() ? Store::find_by_uid( $uid ) : null;
		return $p && self::verify_sig( $uid, $p['gateway'], isset( $a['sig'] ) && is_string( $a['sig'] ) ? $a['sig'] : '' ) ? $p : null;
	}

	/** Gateway::cancel(): true when the provider confirmed that nobody can pay this attempt any more. */
	private static function close_remote( array $p ) {
		$gw = Registry::get( $p['gateway'] );
		try { $r = $gw ? $gw->cancel( new Payment( $p ), Settings::load( $p['gateway'] ) ) : null; } catch ( \Throwable $e ) { $r = null; }
		return $r instanceof Result && $r->ok;
	}

	/** Writes down what earlier() had closed (after the new attempt is stored: the entry keeps its place, stock and code). */
	private static function closed_now( $note = 'closed by the visitor' ) {
		foreach ( self::$closed as $p ) self::move( $p, 'canceled', array(), 'api', $note );
		self::$closed = array();
	}

	/**
	 * What became of the attempts this entry already has, asked at the provider now: another one starts only when none is
	 * paid or under way and the provider closed those still open. $sure: the visitor said twice that he has not paid $prev: it
	 * and older ones may stay open (a late payment is taken as always), a newer one not.
	 *
	 * @return array|null null: go on; else pay_paid (state: status_answer()) or pay_wait (sure: a second step may go on; busy: the
	 *                    money is under way; ref, state: the attempt that is open, which the page follows from now on).
	 */
	private static function earlier( array $prev, $sure ) {
		self::$closed = array();
		$wait = null; $busy = null; $new = null;
		$all = $prev['msg_id'] ? Store::of_msg( $prev['msg_id'] ) : array( $prev );
		foreach ( $all as $p ) {
			$r = array( 'ok' => true );
			if ( in_array( $p['status'], self::OPEN, true ) && $p['gateway_ref'] !== '' ) {
				$r = self::refresh( $p, 'api' );
				$p = Store::get( $p['id'] );
			}
			$open = in_array( $p['status'], self::OPEN, true );
			if ( self::opening( $p ) ) {
				$new = $p;
				continue;
			}
			if ( $open && $r['ok'] && empty( $r['busy'] ) ) {
				if ( $p['gateway_ref'] === '' || self::close_remote( $p ) ) { self::$closed[] = $p; continue; }
				$r = self::refresh( $p, 'api' ); // not closed: perhaps paid at this moment
				$p = Store::get( $p['id'] );
				$open = in_array( $p['status'], self::OPEN, true );
			}
			if ( in_array( $p['status'], array( 'paid', 'partially_refunded' ), true ) ) return self::paid_answer( $p );
			if ( $open && ( ! $sure || $p['id'] > $prev['id'] ) ) $wait = $p;
			if ( ( $open && ! empty( $r['busy'] ) ) || self::other_amount( $p ) ) $busy = $p;
		}
		self::$seen = $all ? (int) end( $all )['id'] : 0;
		if ( ! $busy && ! $new && ! $wait ) return null;
		return self::wait_answer( $busy ?: ( $new ?: $wait ), ! $new, (bool) $busy );
	}

	/** Another request opens it at the provider right now (after two minutes nothing will come of it). */
	private static function opening( array $p ) {
		return in_array( $p['status'], self::OPEN, true ) && $p['gateway_ref'] === '' && Store::time() - strtotime( $p['created_at'] . ' UTC' ) < 120;
	}

	private static function wait_answer( array $p, $sure, $busy = false ) {
		$out = self::fail( $busy ? 'pay_busy' : ( self::opening( $p ) ? 'in_progress' : 'pay_wait' ) );
		$out['code'] = 'pay_wait';
		$out['sure'] = $sure && ! $busy;
		$out['busy'] = $busy;
		$out['ref'] = array( 'uid' => $p['uid'], 'sig' => self::sign( $p['uid'], $p['gateway'] ) );
		$out['state'] = self::status_answer( Store::get( $p['id'] ), 'api' );
		if ( $busy && ! empty( $out['state']['unsure'] ) ) $out['m'] = $out['state']['message'];
		return $out;
	}

	/** One start at a time per entry, until turn_over() (its attempt is stored). null: go on; else the word about one begun since earlier(). */
	private static function take_turn( $msg_id ) {
		for ( $i = 0; class_exists( '\Emsfb\Rate_Limit' ) && ! \Emsfb\Rate_Limit::lock( 'pst', $msg_id, 120 ); $i++ ) {
			if ( $i > 19 ) return self::fail( 'in_progress' );
			usleep( 50000 );
		}
		$p = self::begun( $msg_id );
		if ( ! $p ) return null;
		self::turn_over( $msg_id );
		return self::begun_answer( $p );
	}

	/** An attempt of this entry that was begun since earlier() and is open or paid, or null. */
	private static function begun( $msg_id ) {
		foreach ( Store::of_msg( $msg_id ) as $p ) {
			if ( $p['id'] > self::$seen && ( self::other_amount( $p ) || ! in_array( $p['status'], array( 'failed', 'canceled', 'expired' ), true ) ) ) return $p;
		}
		return null;
	}

	private static function begun_answer( array $p ) {
		$odd = self::other_amount( $p );
		return $odd || in_array( $p['status'], self::OPEN, true ) ? self::wait_answer( $p, false, $odd ) : self::paid_answer( $p );
	}

	private static function turn_over( $msg_id ) {
		if ( class_exists( '\Emsfb\Rate_Limit' ) ) \Emsfb\Rate_Limit::unlock( 'pst', $msg_id );
	}

	/** Instead of a new attempt: this one was paid. */
	private static function paid_answer( array $p ) {
		$st = self::status_answer( $p, 'api' );
		return array( 'success' => false, 'code' => 'pay_paid', 'm' => $st['message'], 'state' => $st );
	}

	/** The provider took another amount than the order's (apply_remote_state()): failed here, but money has moved. */
	private static function other_amount( array $p ) {
		return $p['status'] === 'failed' && is_string( $p['next_json'] ) && strpos( $p['next_json'], '"other_amount":1' ) !== false;
	}

	/** "I have not paid, start again" (payments/retry {close: 1}): earlier() for the page; the attempt is closed, nothing is started yet. */
	private static function close_earlier( array $a ) {
		$p = self::signed( $a );
		if ( ! $p ) return self::fail( 'retry_unavailable' );
		$out = self::earlier( $p, ! empty( $a['sure'] ) );
		if ( $out ) return $out;
		self::closed_now();
		$st = self::status_answer( Store::get( $p['id'] ), 'api' );
		return array( 'success' => true, 'closed' => $st['state'] === 'failed', 'state' => $st );
	}

	/** The entry row (content, read_) of a payment, or null. */
	private static function entry_of( array $p ) {
		global $wpdb;
		if ( empty( $p['msg_id'] ) ) return null;
		$t = $wpdb->prefix . 'emsfb_msg_';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$e = $wpdb->get_row( $wpdb->prepare( "SELECT content, read_ FROM `{$t}` WHERE msg_id = %d", (int) $p['msg_id'] ), ARRAY_A );
		return $e ? $e : null;
	}

	/** Per-form, per-minute counter (with rate_ok() per IP: the card-testing guard of create and retry). */
	public static function form_rate_ok( $form_id, $limit ) {
		return self::minute_ok( 'pcf' . (int) $form_id, $limit );
	}

	/** The place of an attempt that is about to reach a provider on its form's minute (create and retry); $back: not started after all (true). */
	private static function form_place( $form_id, $back = false ) {
		$form_id = (int) $form_id;
		if ( ! $back ) return self::form_rate_ok( $form_id, function_exists( 'apply_filters' ) ? (int) apply_filters( 'efb_payment_form_per_minute', 60, $form_id ) : 60 );
		if ( class_exists( '\Emsfb\Rate_Limit' ) ) \Emsfb\Rate_Limit::release( 'pmt', 'pcf' . $form_id, (string) (int) floor( Store::time() / 60 ) );
		return true;
	}

	/** POST payments/retry {uid, sig, attempt_key, sure, close, method, client_token, client_data, locale} (nonce; same limits as create). */
	public static function handle_retry( \WP_REST_Request $r ) {
		$j = $r->get_json_params();
		$j = is_array( $j ) ? $j : array();
		$sc = function ( $k ) use ( $j ) { return isset( $j[ $k ] ) && is_scalar( $j[ $k ] ) ? (string) $j[ $k ] : ''; };
		$busy = self::fail( 'efb_rate_limited' );
		$per_ip = function_exists( 'apply_filters' ) ? (int) apply_filters( 'efb_payment_create_per_minute', 10 ) : 10;
		$ref = array( 'uid' => $sc( 'uid' ), 'sig' => $sc( 'sig' ), 'sure' => $sc( 'sure' ) );
		$out = ! self::rate_ok( 'pc', $per_ip ) ? $busy : ( $sc( 'close' ) ? self::close_earlier( $ref ) : self::retry( $ref + array(
			'attempt_key'  => strtolower( $sc( 'attempt_key' ) ),
			'method'       => strtolower( $sc( 'method' ) ),
			'locale'       => $sc( 'locale' ),
			'client_token' => $sc( 'client_token' ),
			'client_data'  => isset( $j['client_data'] ) && is_array( $j['client_data'] ) ? $j['client_data'] : array(),
		) ) );
		return self::rest( array( 'success' => true, 'data' => $out ), ( $out['code'] ?? '' ) === $busy['code'] ? 429 : 200, true );
	}

	/** The mark of what a create request sends (answers, field, method, code), kept in the attempt's quote: keyed, nothing can be read from it. */
	private static function sent( array $a ) {
		$rows = array();
		foreach ( $a['rows'] as $r ) if ( is_array( $r ) && ( $r['type'] ?? '' ) !== 'w_link' ) $rows[] = $r;
		$all = array( $rows, (string) $a['field_id'], $a['method'] ?? '', $a['coupon_code'] ?? self::$request_coupon, $a['payer_email'] ?? '' );
		return substr( hash_hmac( 'sha256', (string) wp_json_encode_efb_pay( $all ), self::site_secret() ), 0, 32 );
	}

	/** Is this stored attempt the order of the request (its answers, and the amount the visitor saw)? */
	private static function same_order( array $p, $sent, array $a ) {
		$q = json_decode( (string) $p['quote'], true );
		$seen = $a['expected_minor'] ?? '';
		return ( empty( $q['sent'] ) || $q['sent'] === $sent ) && ( $seen === '' || (int) $seen === (int) $p['amount_minor'] );
	}

	/** The key of the order after the one with this key, when the page sent both with one: always the same, so that it can be repeated too. */
	private static function next_key( $key ) {
		return implode( '-', sscanf( hash( 'sha256', 'efb|' . $key ), '%8s%4s%4s%4s%12s' ) );
	}

	/** A repeated attempt (double click, lost answer): the first answer again. */
	private static function replay( array $p ) {
		if ( in_array( $p['status'], array( 'pending', 'authorized', 'paid' ), true ) ) {
			$next = is_string( $p['next_json'] ) ? json_decode( $p['next_json'], true ) : array();
			$r = self::pay_answer( $p, is_array( $next ) ? $next : array() );
			$r['replay'] = true;
			return $r;
		}
		return self::fail( $p['status'] === 'created' ? 'in_progress' : 'attempt_used' );
	}

	/* --- state */

	/**
	 * Applies the provider's state to a payment (one conditional UPDATE per step) and finalizes it
	 * when it became paid. Never lowers paid; checks amount and currency before paid.
	 *
	 * @return string The status after the call.
	 */
	public static function apply_remote_state( array $p, $st, $source ) {
		if ( ! $st instanceof Remote_State || ! $st->ok || ! in_array( $st->status, Store::STATUSES, true ) ) return $p['status'];
		// The subscription the provider started with this first payment.
		if ( ( $p['kind'] ?? '' ) === 'subscription' && (string) $st->sub_ref !== '' && (string) $p['gateway_sub_ref'] === '' ) {
			Store::update( $p['id'], array( 'gateway_sub_ref' => substr( (string) $st->sub_ref, 0, 100 ) ) );
			$p = Store::get( $p['id'] );
		}
		$to = $st->status;
		$from = $p['status'];
		$open = in_array( $from, self::OPEN, true );
		if ( ! $open && in_array( $to, self::OPEN, true ) ) return $from; // closed here, still open there: only money changes it
		// The provider refunded part of a payment EFB never saw paid: it was paid first (finalize
		// runs once, the entry is completed), then the partial refund is applied.
		if ( $to === 'partially_refunded' && $open ) {
			$paid = Remote_State::of( 'paid', $st->amount_minor, $st->currency, array( 'paid_at' => $st->paid_at, 'method' => $st->method ) );
			self::apply_remote_state( $p, $paid, $source );
			$p = Store::get( $p['id'] );
			$from = $p['status'];
			$open = false;
		}
		if ( in_array( $to, array( 'paid', 'authorized' ), true ) || ( $to === 'refunded' && $open ) ) {
			$cur_ok = $st->currency === '' || strtoupper( $st->currency ) === strtoupper( $p['currency'] );
			$amt_ok = $st->amount_minor === null || (int) $st->amount_minor >= (int) $p['amount_minor'];
			if ( ! $cur_ok || ! $amt_ok ) {
				$note = 'amount_mismatch: provider ' . ( $st->amount_minor === null ? '?' : (int) $st->amount_minor ) . ' ' . $st->currency . ', expected ' . (int) $p['amount_minor'] . ' ' . $p['currency'];
				$next = json_decode( (string) $p['next_json'], true );
				self::move( $p, 'failed', array( 'next_json' => wp_json_encode_efb_pay( array( 'other_amount' => 1 ) + ( is_array( $next ) ? $next : array() ) ) ), $source, $note );
				self::mail_admin( 'mismatch', Store::get( $p['id'] ), $note );
				return Store::get( $p['id'] )['status'];
			}
		}
		$fields = array();
		if ( $to === 'paid' ) {
			$fields['paid_at'] = $st->paid_at ? gmdate( 'Y-m-d H:i:s', is_numeric( $st->paid_at ) ? (int) $st->paid_at : strtotime( (string) $st->paid_at ) ) : Store::now();
		}
		if ( $st->method !== '' ) $fields['method'] = substr( (string) $st->method, 0, 40 );
		if ( in_array( $to, array( 'refunded', 'partially_refunded' ), true ) ) {
			$fields['refunded_minor'] = $st->refunded_minor ? min( (int) $p['amount_minor'], (int) $st->refunded_minor ) : ( $to === 'refunded' ? (int) $p['amount_minor'] : (int) $p['refunded_minor'] );
		}
		if ( $to !== $from ) {
			$moved = self::move( $p, $to, $fields, $source, ( $to === 'refunded' && $open ) ? 'refunded at the provider before EFB saw it paid' : '' );
			if ( $moved && $to === 'refunded' && $open ) {
				// Completed (no longer "pending payment") but never finalized: the payment was taken back.
				self::update_entry( Store::get( $p['id'] ), array( 'status' => 'refunded', 'paymentIntent' => $p['gateway_ref'], 'method' => isset( $fields['method'] ) ? $fields['method'] : $p['method'] ), true );
				if ( function_exists( 'do_action' ) ) do_action( 'efb_payment_refunded', Store::get( $p['id'] ), (int) $fields['refunded_minor'] );
			} elseif ( $moved && in_array( $to, array( 'refunded', 'partially_refunded' ), true ) ) {
				self::update_entry( Store::get( $p['id'] ), array( 'status' => $to ) );
			}
		} else {
			// Same status: still keep what the provider adds (the method of a pending payment, a larger refunded amount).
			$keep = array();
			if ( isset( $fields['method'] ) && $fields['method'] !== (string) $p['method'] ) $keep['method'] = $fields['method'];
			if ( isset( $fields['refunded_minor'] ) && $fields['refunded_minor'] > (int) $p['refunded_minor'] ) $keep['refunded_minor'] = $fields['refunded_minor'];
			if ( $keep ) {
				Store::update( $p['id'], $keep );
				Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'updated', 'verified' => 1, 'note' => implode( ', ', array_map( function ( $k, $v ) { return $k . ' ' . $v; }, array_keys( $keep ), $keep ) ) ) );
			}
		}
		self::settle_refunds_from( Store::get( $p['id'] ), $st, $source );
		self::keep_status_text( Store::get( $p['id'] ), $st, $source );
		$now = Store::get( $p['id'] );
		if ( $now && $now['status'] === 'paid' && empty( $now['finalized_at'] ) ) self::finalize( $now );
		if ( $now && in_array( $now['status'], array( 'failed', 'expired', 'canceled' ), true ) && $now['status'] !== $from ) {
			if ( function_exists( 'do_action' ) ) do_action( 'efb_payment_failed', $now, $source );
			if ( ! Store::finalized_sibling( (int) $now['msg_id'], (int) $now['id'] ) ) self::notify_failure( $now ); // paid with another attempt: nothing is missing
		}
		return $now ? $now['status'] : $from;
	}

	/**
	 * Remote_State::$visitor_message (shown on the status page while pending) and $note (event log,
	 * e-mail to the owner when asked), kept in the payment's next_json under "status_text".
	 */
	private static function keep_status_text( $p, Remote_State $st, $source ) {
		if ( ! $p ) return;
		$msg = Field::text( (string) $st->visitor_message, 300 );
		$next = is_string( $p['next_json'] ) && $p['next_json'] !== '' ? json_decode( $p['next_json'], true ) : array();
		$next = is_array( $next ) ? $next : array();
		$old = isset( $next['status_text'] ) ? (string) $next['status_text'] : '';
		if ( $msg !== $old ) {
			if ( $msg === '' ) unset( $next['status_text'] ); else $next['status_text'] = $msg;
			Store::update( $p['id'], array( 'next_json' => wp_json_encode_efb_pay( $next ) ) );
		}
		// Why a payment ended (Remote_State::$reason): the status page words it (Reasons::CODES).
		$reason = Reasons::clean( $st->reason );
		if ( $reason !== '' && in_array( $p['status'], array( 'failed', 'canceled', 'expired' ), true ) ) {
			$now = Store::get( $p['id'] );
			$next = $now && is_string( $now['next_json'] ) && $now['next_json'] !== '' ? json_decode( $now['next_json'], true ) : array();
			$next = is_array( $next ) ? $next : array();
			if ( ! isset( $next['fail_reason'] ) || $next['fail_reason'] !== $reason ) {
				$next['fail_reason'] = $reason;
				Store::update( $p['id'], array( 'next_json' => wp_json_encode_efb_pay( $next ) ) );
				Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'note', 'note' => 'reason ' . $reason ) );
			}
		}
		$note = Field::text( (string) $st->note, 200 );
		if ( $note !== '' && ! self::has_note( $p['id'], $note ) ) {
			Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'note', 'note' => $note ) );
			if ( $st->notify_owner ) self::mail_admin( 'note', $p, $note );
		}
	}

	private static function has_note( $payment_id, $note ) {
		foreach ( Store::events( $payment_id ) as $e ) {
			if ( $e['type'] === 'note' && $e['note'] === $note ) return true;
		}
		return false;
	}

	/**
	 * Settles EFB's pending refunds from what the provider reports: by reference
	 * (Remote_State::$refunds), else oldest first while the provider's refunded amount covers them.
	 */
	private static function settle_refunds_from( $p, Remote_State $st, $source ) {
		if ( ! $p ) return;
		$pending = array_values( array_filter( Store::refunds( $p['id'] ), function ( $r ) { return $r['status'] === 'pending'; } ) );
		if ( ! $pending ) return;
		$by_ref = array();
		foreach ( (array) $st->refunds as $r ) {
			if ( is_array( $r ) && isset( $r['ref'], $r['status'] ) && is_string( $r['ref'] ) && $r['ref'] !== '' && in_array( $r['status'], array( 'refunded', 'failed', 'canceled' ), true ) ) $by_ref[ $r['ref'] ] = $r['status'];
		}
		$covered = (int) $st->refunded_minor - Store::refunded_total( $p['id'] );
		// The provider's refunded amount was already written by apply_remote_state() when it reports a refunded status.
		$counted = in_array( $st->status, array( 'refunded', 'partially_refunded' ), true ) && (int) $st->refunded_minor > 0;
		foreach ( $pending as $r ) {
			if ( $r['gateway_ref'] !== '' && isset( $by_ref[ $r['gateway_ref'] ] ) ) {
				self::settle_refund( Store::get( $p['id'] ), (int) $r['id'], $by_ref[ $r['gateway_ref'] ], $source, 0, $counted );
			} elseif ( ! $by_ref && $covered >= (int) $r['amount_minor'] && in_array( $st->status, array( 'refunded', 'partially_refunded' ), true ) ) {
				$covered -= (int) $r['amount_minor'];
				self::settle_refund( Store::get( $p['id'] ), (int) $r['id'], 'refunded', $source, 0, true );
			}
		}
	}

	/**
	 * A pending refund is confirmed (refunded) or turned down (failed / canceled), by the provider
	 * (webhook, fetch) or by the owner. Only a confirmed refund counts in refunded_minor.
	 *
	 * @param bool $counted true when the provider's refunded amount was already written (fetch).
	 * @return bool
	 */
	public static function settle_refund( $p, $refund_id, $to, $source, $user_id = 0, $counted = false ) {
		if ( ! is_array( $p ) ) return false;
		$r = Store::get_refund( $refund_id );
		if ( ! $r || (int) $r['payment_id'] !== (int) $p['id'] || ! Store::settle_refund( $refund_id, $to ) ) return false;
		Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => $to === 'refunded' ? 'refund_confirmed' : 'refund_declined', 'note' => 'refund #' . (int) $refund_id . ' ' . Money::to_decimal_string( (int) $r['amount_minor'], $p['currency'], $p['gateway'] ) . ( $user_id ? ' by user ' . (int) $user_id : '' ) ) );
		if ( $to !== 'refunded' ) return true;
		$total = $counted ? max( (int) $p['refunded_minor'], Store::refunded_total( $p['id'] ) ) : min( (int) $p['amount_minor'], (int) $p['refunded_minor'] + (int) $r['amount_minor'] );
		$status = $total >= (int) $p['amount_minor'] ? 'refunded' : 'partially_refunded';
		if ( $status !== $p['status'] ) self::move( $p, $status, array( 'refunded_minor' => $total ), $source, 'refund #' . (int) $refund_id );
		elseif ( $total !== (int) $p['refunded_minor'] ) Store::update( $p['id'], array( 'refunded_minor' => $total ) );
		$after = Store::get( $p['id'] );
		self::update_entry( $after, array( 'status' => $after['status'] ) );
		if ( function_exists( 'do_action' ) ) do_action( 'efb_payment_refunded', $after, (int) $r['amount_minor'] );
		return true;
	}

	/** One or two transitions (created → pending → target). */
	private static function move( array $p, $to, array $fields, $source, $note = '' ) {
		$from = $p['status'];
		if ( $from === 'created' && $to !== 'pending' && $to !== 'failed' ) {
			if ( Store::transition( $p['id'], 'pending' ) ) {
				Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'transition', 'from_status' => 'created', 'to_status' => 'pending' ) );
				$from = 'pending';
			}
		}
		$ok = Store::transition( $p['id'], $to, $fields );
		Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => $ok ? 'transition' : 'transition_skipped', 'from_status' => $from, 'to_status' => $to, 'verified' => 1, 'note' => $note ) );
		if ( $ok && function_exists( 'do_action' ) ) do_action( 'efb_payment_status_changed', Store::get( $p['id'] ), $from, $to, $source );
		return $ok;
	}

	/**
	 * Asks the provider (Gateway::fetch()) and applies the answer. An unpaid payment past its
	 * pending_ttl() becomes expired (and is canceled at the provider when it can be).
	 *
	 * @return array{ok:bool,status:string,error:string,busy?:bool} busy: open, and the money is under way.
	 */
	public static function refresh( array $p, $source ) {
		$gw = Registry::get( $p['gateway'] );
		if ( ! $gw ) {
			Store::touch_checked( $p['id'], false ); // its add-on is off: the job looks at the others first
			return array( 'ok' => false, 'status' => $p['status'], 'error' => 'no_gateway' );
		}
		$s = Settings::load( $p['gateway'] );
		try {
			$st = $gw->fetch( new Payment( $p ), $s );
		} catch ( \Throwable $e ) {
			$st = Remote_State::error( 'exception' );
		}
		Store::touch_checked( $p['id'], $source === 'cron' ); // What an open page asks does not make the job wait longer
		if ( $st instanceof Remote_State && ! $st->ok && $st->mismatch ) {
			// The provider's answer is about another payment, site or mode: logged, never applied.
			Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'mismatch', 'note' => Redactor::redact_string( (string) $st->error ) ) );
			$status = $p['status'];
			if ( in_array( $status, self::OPEN, true ) && self::past_ttl( $gw, $p ) ) {
				self::apply_remote_state( $p, Remote_State::of( 'expired', null, '' ), $source );
				$status = Store::get( $p['id'] )['status'];
			}
			return array( 'ok' => false, 'status' => $status, 'error' => (string) $st->error, 'mismatch' => true );
		}
		if ( ! $st instanceof Remote_State || ! $st->ok ) {
			Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'fetch_failed', 'note' => $st instanceof Remote_State ? $st->error : 'bad_result' ) );
			return array( 'ok' => false, 'status' => $p['status'], 'error' => $st instanceof Remote_State ? $st->error : 'bad_result', 'mismatch' => false );
		}
		$status = self::apply_remote_state( $p, $st, $source );
		if ( in_array( $status, self::OPEN, true ) ) {
			if ( self::past_ttl( $gw, Store::get( $p['id'] ) ) ) {
				try { $gw->cancel( new Payment( $p ), $s ); } catch ( \Throwable $e ) {} // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
				self::apply_remote_state( Store::get( $p['id'] ), Remote_State::of( 'expired', null, '' ), $source );
				$status = Store::get( $p['id'] )['status'];
			}
		}
		return array( 'ok' => true, 'status' => $status, 'error' => '', 'mismatch' => false, 'busy' => $status === 'authorized' || $st->processing );
	}

	/** Seconds after creation when the gateway counts an unpaid payment as expired (Gateway::pending_ttl()). */
	public static function ttl_of( $gw, array $p ) {
		if ( ! $gw instanceof Gateway ) return DAY_IN_SECONDS;
		try { return (int) $gw->pending_ttl( new Payment( $p ) ); } catch ( \Throwable $e ) { return DAY_IN_SECONDS; }
	}

	private static function past_ttl( $gw, $p ) {
		if ( ! is_array( $p ) ) return false;
		$ttl = self::ttl_of( $gw, $p );
		return $ttl > 0 && Store::time() - strtotime( $p['created_at'] . ' UTC' ) > $ttl;
	}

	/**
	 * Until when the page keeps asking (unix seconds): the payment's pending_ttl() from its creation,
	 * at least 15 minutes from now and at most 24 hours from now.
	 */
	public static function poll_until( array $p ) {
		$end = strtotime( $p['created_at'] . ' UTC' ) + self::ttl_of( Registry::get( $p['gateway'] ), $p );
		return (int) max( Store::time() + 15 * 60, min( Store::time() + DAY_IN_SECONDS, $end ) );
	}

	/* --- finalize */

	/**
	 * Completes the entry of a paid payment exactly once: a normal entry (read_ 0) with its payment row "paid", then the
	 * channels set to run on payment (pay_act_*, efb_payment_run_actions), then efb_payment_paid.
	 */
	public static function finalize( array $p ) {
		if ( ! Store::claim_finalize( $p['id'] ) ) return false;
		$p = Store::get( $p['id'] );
		$twin = Store::finalized_sibling( (int) $p['msg_id'], (int) $p['id'] );
		if ( $twin ) {
			// Another attempt of the same entry (Try again / a new QR) was paid and finalized first:
			// the entry and its notifications stay as they are; the owner is told (refund one of them).
			$note = 'second payment for the entry of ' . $twin['uid'] . ' (' . $twin['gateway_ref'] . ')';
			Store::log_event( $p['id'], $p['gateway'], 'api', array( 'type' => 'duplicate_payment', 'to_status' => 'paid', 'note' => $note ) );
			self::mail_admin( 'duplicate', $p, $note );
			return true;
		}
		$rows = self::update_entry( $p, array( 'status' => 'paid', 'paymentIntent' => $p['gateway_ref'], 'method' => $p['method'], 'paid_at' => $p['paid_at'], 'pay_uid' => $p['uid'] ), true );
		Store::log_event( $p['id'], $p['gateway'], 'api', array( 'type' => 'finalized', 'to_status' => 'paid' ) );
		$form = self::form_rows( $p['form_id'] );
		if ( function_exists( 'do_action' ) ) {
			do_action( 'efb_payment_run_actions', $p, 'paid', is_array( $rows ) ? $rows : array(), is_array( $form ) ? $form : array() );
			do_action( 'efb_payment_paid', $p, array( 'rows' => $rows, 'form' => $form ) );
		}
		foreach ( Store::of_msg( (int) $p['msg_id'] ) as $o ) {
			// Another attempt of this entry is still open: closed at the provider when it can be, so nobody pays twice. Last: the
			// entry and its mails never wait for a provider.
			if ( $o['id'] !== $p['id'] && in_array( $o['status'], self::OPEN, true ) && $o['gateway_ref'] !== '' && self::close_remote( $o ) ) self::move( $o, 'canceled', array(), 'api', 'paid with ' . $p['uid'] );
		}
		return true;
	}

	public static function finalize_by_id( $id ) {
		$p = Store::get( (int) $id );
		if ( $p && $p['status'] === 'paid' ) self::finalize( $p );
	}

	/**
	 * Updates the payment row inside the entry (emsfb_msg_.content) and, when $mark_new, turns the
	 * pending entry (read_ 2) into a new one (read_ 0).
	 *
	 * @return array|null The entry's rows after the change.
	 */
	public static function update_entry( array $p, array $fields, $mark_new = false, $takeover = false ) {
		global $wpdb;
		if ( empty( $p['msg_id'] ) ) return null;
		$t = $wpdb->prefix . 'emsfb_msg_';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$e = $wpdb->get_row( $wpdb->prepare( "SELECT content, read_ FROM `{$t}` WHERE msg_id = %d", (int) $p['msg_id'] ), ARRAY_A );
		if ( ! $e ) return null;
		$rows = self::decode_content( $e['content'] );
		if ( ! is_array( $rows ) ) return null;
		$found = false;
		foreach ( $rows as $i => $r ) {
			// An entry holds one payment row. Finalize ($mark_new) may take it over from a newer attempt
			// of the same entry (an older QR or page that was paid after all).
			if ( is_array( $r ) && ( $r['type'] ?? '' ) === 'payment' && ( ! isset( $r['pay_uid'] ) || $r['pay_uid'] === $p['uid'] || $mark_new || $takeover ) ) {
				foreach ( $fields as $k => $v ) {
					if ( $v === null || $v === '' ) continue;
					$rows[ $i ][ $k ] = is_string( $v ) ? str_replace( '"', '@efb@dq#', $v ) : $v;
				}
				$found = true;
			}
		}
		if ( ! $found ) return $rows;
		$data = array( 'content' => self::encode_content( $rows ) );
		if ( $mark_new && (string) $e['read_'] === '2' ) {
			$data['read_'] = 0;
			$data['read_date'] = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s' ) : gmdate( 'Y-m-d H:i:s' );
		}
		$wpdb->update( $t, $data, array( 'msg_id' => (int) $p['msg_id'] ) );
		return $rows;
	}

	public static function decode_content( $raw ) {
		if ( class_exists( '\Emsfb\Privacy' ) ) return \Emsfb\Privacy::decode_content( $raw );
		$rows = json_decode( str_replace( '\\"', '"', (string) $raw ), true );
		return is_array( $rows ) ? $rows : null;
	}

	/** Same storage format as _Public::efb_encode_rows_for_storage_efb() (quotes in values are @efb@dq#). */
	public static function encode_content( array $rows ) {
		$json = json_encode( array_values( $rows ), JSON_UNESCAPED_UNICODE );
		return str_replace( '"', '\\"', is_string( $json ) ? $json : '[]' );
	}

	/* --- webhook / return / status */

	public static function handle_webhook( \WP_REST_Request $r ) {
		$slug = (string) $r['gateway'];
		$gw = Registry::get( $slug );
		// Unknown gateway: 200 and nothing else (no information, no outbound call).
		if ( ! $gw || ! Store::ready() ) return self::rest( null, 200 );
		if ( ! self::rate_ok( 'wh', 120 ) ) return self::rest( null, 429 );
		$body = (string) $r->get_body();
		if ( strlen( $body ) > 262144 ) return self::rest( null, 413 );
		$s = Settings::load( $slug );
		try {
			$ev = $gw->parse_webhook( $r, $s );
		} catch ( \Throwable $e ) {
			$ev = null;
		}
		if ( ! $ev instanceof Webhook_Event ) return self::rest( null, 200 );
		if ( $ev->auth_failed ) {
			Store::log_event( null, $slug, 'webhook', array( 'type' => 'auth_failed', 'http_code' => 401, 'payload' => $body === '' ? '' : Redactor::redact_string( substr( $body, 0, 2000 ) ) ) );
			return self::rest( null, 401 );
		}
		$key = hash( 'sha256', $slug . '|' . ( $ev->event_id !== '' ? 'id:' . $ev->event_id : 'body:' . $body ) );
		$p = $ev->gateway_ref !== '' ? Store::find_by_ref( $slug, $ev->gateway_ref ) : null;
		if ( ! $p && isset( $ev->payload['efb_uid'] ) ) {
			// Fallback for a payment whose provider reference was never stored (lost create answer).
			// A payment that already has a different reference is not this event's payment: its
			// state must not be applied to it, whatever metadata the event carries.
			$p = Store::find_by_uid( (string) $ev->payload['efb_uid'] );
			if ( $p && (string) $p['gateway_ref'] !== '' && $ev->gateway_ref !== '' && ! hash_equals( (string) $p['gateway_ref'], (string) $ev->gateway_ref ) ) {
				$p = null;
			}
		}
		if ( $p && $p['gateway'] !== $slug ) $p = null;
		// An event about a subscription (a renewal, a cancel at the provider) is routed by its reference.
		$sub_ref = isset( $ev->sub_ref ) ? (string) $ev->sub_ref : '';
		if ( $sub_ref === '' && ! $p && $ev->gateway_ref !== '' && method_exists( $gw, 'webhook_sub_ref' ) ) {
			try { $sub_ref = (string) $gw->webhook_sub_ref( $ev, $s ); } catch ( \Throwable $e ) { $sub_ref = ''; }
		}
		if ( $sub_ref === '' && $p && in_array( $p['kind'] ?? '', array( 'subscription', 'renewal' ), true ) ) $sub_ref = (string) $p['gateway_sub_ref']; // a renewal already stored (a later refund, a status change)
		if ( ! Store::claim_event( $slug, $key, array( 'payment_id' => $p ? $p['id'] : null, 'source' => 'webhook', 'type' => (string) $ev->type, 'verified' => $ev->verified ? 1 : 0, 'payload' => $ev->payload, 'http_code' => 200 ) ) ) {
			return self::rest( null, 200 ); // duplicate delivery
		}
		if ( $p && ( $p['kind'] ?? '' ) === 'renewal' ) $p = null; // a renewal is only ever read through its subscription
		if ( ! $p && $sub_ref !== '' ) {
			$r = Subscriptions::on_webhook( $slug, $sub_ref );
			if ( $r === 'retry' ) {
				Store::release_event( $slug, $key );
				return self::rest( null, 503 );
			}
			return self::rest( null, 200 );
		}
		if ( ! $p ) return self::rest( null, 200 ); // not one of ours: no outbound call
		$was_final = ! empty( $p['finalized_at'] );
		if ( $ev->needs_refetch || ! $ev->verified || ! $ev->state instanceof Remote_State ) {
			$res = self::refresh( $p, 'webhook' );
			if ( ! $res['ok'] && ! empty( $res['mismatch'] ) ) {
				// Proven to be about another payment or mode: logged by refresh(), answered 200 so the
				// provider stops sending it again; nothing is applied.
				return self::rest( null, 200 );
			}
			if ( ! $res['ok'] ) {
				// The provider was not reachable: let it deliver again (and the cron checks too).
				Store::release_event( $slug, $key );
				return self::rest( null, 503 );
			}
		} else {
			self::apply_remote_state( $p, $ev->state, 'webhook' );
		}
		// The first payment of a subscription: the subscription is read too (status, next charge).
		$p = Store::get( $p['id'] );
		if ( $was_final && ( $p['kind'] ?? '' ) === 'subscription' && (string) $p['gateway_sub_ref'] !== '' ) Subscriptions::on_webhook( $slug, (string) $p['gateway_sub_ref'] );
		return self::rest( null, 200 );
	}

	/**
	 * A recurring quote the gateway (or the plan) cannot run: null when it can, else an answer. The form's
	 * readiness already warns the owner; this refuses it before anything is stored, never charging it one-time.
	 */
	private static function recurring_problem( Gateway $gw, Settings $s, array $quote ) {
		if ( ! Subscriptions::plan_ok() ) return self::fail( 'pay_unavailable' );
		$form_rec = array( 'interval' => $quote['recurring']['interval'], 'count' => (int) $quote['recurring']['count'], 'trial_days' => (int) $quote['recurring']['trial_days'],
			'setup_fee' => (int) $quote['recurring']['setup_fee_minor'] > 0 ? '1' : '', 'coupon' => ! empty( $quote['coupon'] ) && $quote['recurring']['coupon_mode'] === 'all' ? 'all' : 'first' );
		$why = Subscriptions::misfit( $gw, $form_rec, (int) $quote['total_minor'] === 0, $s );
		if ( $why === '' ) return null;
		Store::log_event( null, $gw->slug(), 'api', array( 'type' => 'recurring_refused', 'note' => $why ) );
		return self::fail( 'pay_unavailable' );
	}

	public static function handle_return( \WP_REST_Request $r ) {
		$uid = (string) $r->get_param( 'p' );
		$sig = (string) $r->get_param( 's' );
		$slug = (string) $r['gateway'];
		$p = Store::ready() ? Store::find_by_uid( $uid ) : null;
		if ( ! $p || $p['gateway'] !== $slug || ! self::verify_sig( $uid, $slug, $sig ) ) {
			return self::redirect( home_url( '/' ) );
		}
		$gw = Registry::get( $slug );
		$c = (string) $r->get_param( 'c' ) === '1';
		$got = array();
		// Also an attempt that was closed here: the visitor may have paid it after all.
		if ( $gw && ! in_array( $p['status'], array( 'paid', 'refunded', 'partially_refunded' ), true ) ) {
			// The query and, for a provider that comes back with a POST (signed fields), the body fields.
			$q = $r->get_query_params();
			$q = is_array( $q ) ? $q : array();
			if ( method_exists( $r, 'get_body_params' ) && is_array( $r->get_body_params() ) ) {
				foreach ( $r->get_body_params() as $k => $v ) {
					if ( is_string( $k ) && ! isset( $q[ $k ] ) && ( is_scalar( $v ) || is_array( $v ) ) ) $q[ $k ] = $v;
				}
			}
			$ref = $gw->parse_return( $q, new Payment( $p ) );
			if ( is_string( $ref ) && $ref !== '' && $ref === $p['gateway_ref'] || ( $c && $p['gateway_ref'] !== '' ) ) $got = self::refresh( $p, 'return' );
		}
		$to = $p['return_to'] !== '' ? $p['return_to'] : home_url( '/' );
		$back = array( 'efb_pay' => $p['uid'], 'efb_ps' => self::sign( $p['uid'], $p['gateway'] ) );
		// Back through the provider's cancel link while the provider, asked just now, says that nothing was paid: the page
		// says "you left before paying" and offers Try again (wording only; the state is the server's).
		$now = Store::get( $p['id'] );
		if ( $c && ! empty( $got['ok'] ) && empty( $got['busy'] ) && $now && in_array( $now['status'], self::OPEN, true ) ) $back['efb_pc'] = '1';
		$to = add_query_arg( $back, $to );
		$to = (string) wp_validate_redirect( $to, home_url( '/' ) );
		// The gateway's own small return page (e.g. a frame that tells its parent page to continue).
		if ( $gw ) {
			$q = $r->get_query_params();
			try { $html = $gw->return_page( new Payment( Store::get( $p['id'] ) ), is_array( $q ) ? $q : array(), $to ); } catch ( \Throwable $e ) { $html = ''; }
			if ( is_string( $html ) && $html !== '' ) return self::html_page( $html );
		}
		return self::redirect( $to );
	}

	/** GET payments/status?p&s (no nonce; the signature and a rate limit protect it). */
	public static function handle_status( \WP_REST_Request $r ) {
		if ( ! self::rate_ok( 'st', 60 ) ) return self::rest( array( 'state' => 'unknown', 'retry_after' => 30 ), 429, true );
		$uid = (string) $r->get_param( 'p' );
		$p = Store::ready() ? Store::find_by_uid( $uid ) : null;
		if ( ! $p || ! self::verify_sig( $uid, $p['gateway'], (string) $r->get_param( 's' ) ) ) return self::rest( array( 'state' => 'unknown' ), 404, true );
		return self::rest( self::status_answer( $p, 'status' ), 200, true );
	}

	/** POST payments/poll {uid, attempt_key} (nonce; from the page that created the payment). */
	public static function handle_poll( \WP_REST_Request $r ) {
		if ( ! self::rate_ok( 'po', 60 ) ) return self::rest( array( 'state' => 'unknown', 'retry_after' => 30 ), 429, true );
		$p = Store::ready() ? Store::find_by_uid( (string) $r->get_param( 'uid' ) ) : null;
		if ( ! $p || ! hash_equals( (string) $p['attempt_key'], (string) $r->get_param( 'attempt_key' ) ) ) return self::rest( array( 'state' => 'unknown' ), 404, true );
		return self::rest( self::status_answer( $p, 'poll' ), 200, true );
	}

	/** What the page shows. At most one provider check per 10 seconds per payment. */
	public static function status_answer( array $p, $source ) {
		if ( in_array( $p['status'], self::OPEN, true ) && $p['gateway_ref'] !== '' ) {
			$last = $p['last_checked_at'] ? strtotime( $p['last_checked_at'] . ' UTC' ) : 0;
			if ( Store::time() - $last >= 10 ) {
				$busy = self::refresh( $p, $source );
				$p = Store::get( $p['id'] );
			}
		}
		// Another attempt of the same entry was paid (Try again, a second tab): that is the result.
		$twin = in_array( $p['status'], array( 'paid', 'refunded', 'partially_refunded' ), true ) ? null : Store::finalized_sibling( (int) $p['msg_id'], (int) $p['id'] );
		if ( $twin ) $p = $twin;
		$state = $p['status'];
		$kind = in_array( $state, array( 'paid', 'partially_refunded', 'refunded' ), true ) ? 'paid'
			: ( in_array( $state, array( 'failed', 'canceled', 'expired' ), true ) ? 'failed' : 'pending' );
		$out = array( 'state' => $kind, 'status' => $state, 'form_id' => (int) $p['form_id'], 'field_id' => (string) $p['field_id'], 'test_mode' => $p['mode'] !== 'live', 'can_retry' => $kind === 'failed', 'total_minor' => (int) $p['amount_minor'], 'currency' => (string) $p['currency'] );
		if ( $kind === 'pending' ) $out['poll_until'] = self::poll_until( $p );
		if ( $kind === 'pending' && ( $state === 'authorized' || ! empty( $busy['busy'] ) ) ) $out['busy'] = true;
		$next = is_string( $p['next_json'] ) && $p['next_json'] !== '' ? json_decode( $p['next_json'], true ) : null;
		$own = $kind === 'pending' && is_array( $next ) && isset( $next['status_text'] ) ? Field::text( (string) $next['status_text'], 300 ) : '';
		if ( $kind === 'failed' ) {
			// Why it ended, in safe words (the gateway's Remote_State reason, else the status); "Try again" follows.
			$reason = is_array( $next ) && isset( $next['fail_reason'] ) ? Reasons::clean( $next['fail_reason'] ) : '';
			if ( $reason === '' && in_array( $state, array( 'canceled', 'expired' ), true ) ) $reason = $state;
			if ( in_array( $reason, array( 'config', 'payer_invalid', 'rate_limited' ), true ) ) $reason = '';
			if ( $reason !== '' ) $out['reason'] = $reason;
			$own = $reason !== '' ? self::message( $reason, array( 'gateway' => $p['gateway'] ) ) : '';
		}
		$out['message'] = $own !== '' ? $own : ( $kind === 'paid' ? __( 'Payment received. Thank you!', 'easy-form-builder' )
			: ( $kind === 'failed' ? ( $state === 'expired' ? __( 'The payment time ran out. Please try again.', 'easy-form-builder' ) : __( 'The payment was not completed. You have not been charged. You can try again.', 'easy-form-builder' ) )
			: __( 'We are waiting for the payment confirmation. You can keep this page open; we will update it automatically.', 'easy-form-builder' ) ) );
		if ( self::opening( $p ) ) {
			$out['opening'] = true;
			$out['message'] = self::message( 'in_progress' );
		}
		if ( self::other_amount( $p ) ) {
			$out['message'] = self::not_sure();
			$out['can_retry'] = false;
			$out['unsure'] = true;
		}
		if ( $kind === 'paid' ) {
			$form = self::form_rows( $p['form_id'] );
			$f0 = is_array( $form ) && isset( $form[0] ) ? $form[0] : array();
			if ( isset( $f0['trackingCode'] ) && in_array( $f0['trackingCode'], array( true, 1, '1', 'true' ), true ) ) $out['track'] = $p['track'];
			// §12.2: the printable receipt, linked from the thank-you message.
			if ( class_exists( __NAMESPACE__ . '\\Receipt' ) && Receipt::on( $f0 ) ) $out['receipt'] = Receipt::url( $p );
			if ( isset( $f0['thank_you'], $f0['rePage'] ) && $f0['thank_you'] === 'rdrct' && is_string( $f0['rePage'] ) && $f0['rePage'] !== '' ) {
				$url = str_replace( '@efb@', '/', $f0['rePage'] );
				$url = function_exists( 'esc_url_raw' ) ? esc_url_raw( $url ) : $url;
				if ( $url !== '' ) $out['redirect'] = $url;
			}
		}
		return $out;
	}

	private static function rest( $data, $code, $no_store = false ) {
		$res = new \WP_REST_Response( $data, $code );
		if ( $no_store ) $res->header( 'Cache-Control', 'no-store, max-age=0' );
		return $res;
	}

	/** How a gateway's own return page is sent (tests replace it). */
	public static $emit_html = null;

	private static function html_page( $html ) {
		if ( is_callable( self::$emit_html ) ) return call_user_func( self::$emit_html, $html );
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Cache-Control: no-store, max-age=0' );
			header( 'X-Content-Type-Options: nosniff' );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the gateway add-on's own page (it escapes its values)
		exit;
	}

	private static function redirect( $url ) {
		$res = new \WP_REST_Response( null, 303 );
		$res->header( 'Location', $url );
		$res->header( 'Cache-Control', 'no-store, max-age=0' );
		return $res;
	}

	/* --- reconcile */

	/**
	 * emsfb_pmt_reconcile (WP-Cron, the daily job, `wp efb payments reconcile`): checks open payments with back-off, at most
	 * 25 and 60 seconds per run, one run at a time; a gateway is left after its first network / auth / rate-limit error.
	 *
	 * @return array{checked:int,stopped:array}
	 */
	public static function reconcile( $limit = 25, $budget = 60 ) {
		$out = array( 'checked' => 0, 'stopped' => array() );
		if ( ! Store::ready() ) return $out;
		if ( get_transient( 'emsfb_pmt_reconcile_lock' ) ) {
			self::plan_reconcile();
			return $out;
		}
		set_transient( 'emsfb_pmt_reconcile_lock', 1, 120 );
		$start = microtime( true );
		try {
			foreach ( Store::due_for_reconcile( $limit, self::reconcile_days() ) as $p ) {
				if ( microtime( true ) - $start > $budget ) break;
				if ( isset( $out['stopped'][ $p['gateway'] ] ) ) continue;
				$res = self::refresh( $p, 'cron' );
				$out['checked']++;
				if ( ! $res['ok'] && ( strpos( $res['error'], 'network' ) === 0 || in_array( $res['error'], array( 'http_401', 'http_403', 'http_429', 'exception' ), true ) ) ) {
					$out['stopped'][ $p['gateway'] ] = $res['error'];
				}
			}
		} finally {
			delete_transient( 'emsfb_pmt_reconcile_lock' );
		}
		update_option( 'emsfb_pmt_reconcile_last', Store::time(), false );
		self::plan_reconcile();
		return $out;
	}

	/**
	 * The job's next run, as long as a payment is open, at the time one is due.
	 */
	private static function plan_reconcile() {
		$at = Store::next_reconcile( self::reconcile_days() );
		if ( ! $at || ! function_exists( 'wp_schedule_single_event' ) || ! function_exists( 'wp_next_scheduled' ) ) return;
		$now = Store::time();
		$at = $at > $now ? max( $now + 60, $at ) : $now + 900; // due already: what this run left (its limit, a gateway that does not answer)
		$next = wp_next_scheduled( 'emsfb_pmt_reconcile' );
		if ( ! $next || $next > $at + 600 ) wp_schedule_single_event( $at, 'emsfb_pmt_reconcile' );
	}

	/**
	 * How far back the reconcile job looks (days, 31): a gateway may keep a payment open for weeks (pending_ttl(), e.g. a bank
	 * transfer). Filter efb_payment_reconcile_days (1 … 120).
	 */
	public static function reconcile_days() {
		$d = function_exists( 'apply_filters' ) ? (int) apply_filters( 'efb_payment_reconcile_days', 31 ) : 31;
		return max( 1, min( 120, $d ) );
	}

	/* --- refund */

	/**
	 * Full or partial refund through the gateway, once per (payment, amount, n-th refund): the
	 * idem key is UNIQUE in emsfb_pmt_rfd_, so a double click refunds once.
	 *
	 * @return array{ok:bool,error:string,message:string}
	 */
	public static function refund( array $p, $amount_minor, $reason, $user_id ) {
		$gw = Registry::get( $p['gateway'] );
		$amount_minor = (int) $amount_minor;
		$left = (int) $p['amount_minor'] - (int) $p['refunded_minor'] - self::pending_refunds( $p['id'] );
		if ( ! $gw ) return array( 'ok' => false, 'error' => 'no_gateway', 'message' => '' );
		$sup = array_merge( ( new Gateway_Defaults() )->supports(), (array) $gw->supports() );
		if ( empty( $sup['refund'] ) ) return array( 'ok' => false, 'error' => 'unsupported', 'message' => '' );
		if ( ! in_array( $p['status'], array( 'paid', 'partially_refunded' ), true ) || $amount_minor <= 0 || $amount_minor > $left ) return array( 'ok' => false, 'error' => 'bad_amount', 'message' => '' );
		if ( $amount_minor < $left && empty( $sup['partial_refund'] ) ) return array( 'ok' => false, 'error' => 'unsupported_partial', 'message' => '' );
		$n = count( Store::refunds( $p['id'] ) );
		$idem = hash( 'sha256', $p['uid'] . '|refund|' . $n . '|' . $amount_minor );
		$rid = Store::insert_refund( array( 'payment_id' => $p['id'], 'amount_minor' => $amount_minor, 'currency' => $p['currency'], 'reason' => substr( (string) $reason, 0, 255 ), 'idem_key' => $idem, 'created_by' => (int) $user_id ) );
		if ( ! $rid ) return array( 'ok' => false, 'error' => 'duplicate', 'message' => '' );
		try {
			$res = $gw->refund( new Payment( $p ), $amount_minor, (string) $reason, Settings::load( $p['gateway'] ) );
		} catch ( \Throwable $e ) {
			$res = Refund_Result::fail( 'exception', Redactor::redact_string( $e->getMessage() ) );
		}
		if ( ! $res instanceof Refund_Result || ! $res->ok ) {
			Store::update_refund( $rid, array( 'status' => 'failed' ) );
			Store::log_event( $p['id'], $p['gateway'], 'admin', array( 'type' => 'refund_failed', 'note' => $res instanceof Result ? $res->error . ' ' . $res->message : '' ) );
			return array( 'ok' => false, 'error' => $res instanceof Result ? $res->error : 'bad_result', 'message' => $res instanceof Result ? $res->message : '' );
		}
		if ( $res->status === 'pending' ) {
			// Asked, not yet done: it counts once the provider (webhook, fetch) or the owner confirms it.
			Store::update_refund( $rid, array( 'gateway_ref' => substr( (string) $res->gateway_ref, 0, 100 ) ) );
			Store::log_event( $p['id'], $p['gateway'], 'admin', array( 'type' => 'refund_pending', 'note' => 'refund #' . $rid . ' ' . $amount_minor . ' by user ' . (int) $user_id ) );
			return array( 'ok' => true, 'error' => '', 'message' => '', 'pending' => true );
		}
		Store::update_refund( $rid, array( 'status' => 'refunded', 'gateway_ref' => substr( (string) $res->gateway_ref, 0, 100 ) ) );
		$total = (int) $p['refunded_minor'] + $amount_minor;
		$to = $total >= (int) $p['amount_minor'] ? 'refunded' : 'partially_refunded';
		self::move( $p, $to, array( 'refunded_minor' => $total ), 'admin', 'refund ' . $amount_minor . ' by user ' . (int) $user_id );
		$after = Store::get( $p['id'] );
		self::update_entry( $after, array( 'status' => $to ) );
		if ( function_exists( 'do_action' ) ) do_action( 'efb_payment_refunded', $after, $amount_minor );
		return array( 'ok' => true, 'error' => '', 'message' => '', 'pending' => false );
	}

	/**
	 * The owner's words for a refund answer: what is wrong and what to do, with the gateway's own reason (admin only, redacted).
	 */
	public static function refund_message( array $r, array $p ) {
		$left = max( 0, (int) $p['amount_minor'] - (int) $p['refunded_minor'] - self::pending_refunds( $p['id'] ) );
		$left_t = Money::format( $left, $p['currency'], '', $p['gateway'] );
		$why = isset( $r['message'] ) ? Field::text( (string) $r['message'], 300 ) : '';
		switch ( isset( $r['error'] ) ? $r['error'] : '' ) {
			case 'unsupported':
				return __( 'This gateway cannot refund through Easy Form Builder. Refund it in the gateway\'s dashboard, then use "Mark as refunded outside EFB".', 'easy-form-builder' );
			case 'unsupported_partial':
				/* translators: %s: the amount left to refund */
				return sprintf( __( 'This gateway can only refund the full remaining amount (%s).', 'easy-form-builder' ), $left_t );
			case 'bad_amount':
				if ( ! in_array( $p['status'], array( 'paid', 'partially_refunded' ), true ) ) return __( 'Only a paid payment can be refunded.', 'easy-form-builder' );
				/* translators: %s: the amount left to refund */
				return sprintf( __( 'The refund amount must be more than 0 and at most %s (what is left after earlier and pending refunds).', 'easy-form-builder' ), $left_t );
			case 'duplicate':
				return __( 'This refund was already requested.', 'easy-form-builder' );
			case 'no_gateway':
				return __( 'The add-on of this gateway is not active, so it cannot refund. Activate it, or refund in the gateway\'s dashboard and use "Mark as refunded outside EFB".', 'easy-form-builder' );
			case 'reason_required':
				return __( 'Please write why (for example: refunded in the gateway dashboard).', 'easy-form-builder' );
		}
		return $why !== ''
			/* translators: %s: the gateway's reason */
			? sprintf( __( 'The gateway refused the refund: %s Nothing was refunded.', 'easy-form-builder' ), rtrim( $why, '.' ) . '.' )
			/* translators: %s: error code */
			: sprintf( __( 'The gateway refused the refund (%s). Nothing was refunded. Try again later or refund it in the gateway\'s dashboard.', 'easy-form-builder' ), isset( $r['error'] ) ? $r['error'] : '' );
	}

	/** The amount of a payment's refunds still waiting for the provider (they are not counted, but not refundable again). */
	public static function pending_refunds( $payment_id ) {
		$n = 0;
		foreach ( Store::refunds( $payment_id ) as $r ) {
			if ( $r['status'] === 'pending' ) $n += (int) $r['amount_minor'];
		}
		return $n;
	}

	/**
	 * "Mark as refunded outside EFB" (the provider's dashboard, the bank): no call to the provider; a refund row and an
	 * audit event.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function record_external_refund( array $p, $amount_minor, $reason, $user_id ) {
		$amount_minor = (int) $amount_minor;
		$left = (int) $p['amount_minor'] - (int) $p['refunded_minor'] - self::pending_refunds( $p['id'] );
		$reason = Field::text( (string) $reason, 200 );
		if ( ! in_array( $p['status'], array( 'paid', 'partially_refunded' ), true ) || $amount_minor <= 0 || $amount_minor > $left ) return array( 'ok' => false, 'error' => 'bad_amount' );
		if ( $reason === '' ) return array( 'ok' => false, 'error' => 'reason_required' );
		$n = count( Store::refunds( $p['id'] ) );
		$rid = Store::insert_refund( array( 'payment_id' => $p['id'], 'amount_minor' => $amount_minor, 'currency' => $p['currency'], 'status' => 'refunded',
			'reason' => substr( 'outside EFB: ' . $reason, 0, 255 ), 'idem_key' => hash( 'sha256', $p['uid'] . '|external|' . $n . '|' . $amount_minor ), 'created_by' => (int) $user_id ) );
		if ( ! $rid ) return array( 'ok' => false, 'error' => 'duplicate' );
		$total = (int) $p['refunded_minor'] + $amount_minor;
		$to = $total >= (int) $p['amount_minor'] ? 'refunded' : 'partially_refunded';
		self::move( $p, $to, array( 'refunded_minor' => $total ), 'admin', 'refunded outside EFB by user ' . (int) $user_id );
		Store::log_event( $p['id'], $p['gateway'], 'admin', array( 'type' => 'refund_external', 'note' => 'refund #' . $rid . ' ' . Money::to_decimal_string( $amount_minor, $p['currency'], $p['gateway'] ) . ' ' . $p['currency'] . ' by user ' . (int) $user_id . ': ' . $reason ) );
		$after = Store::get( $p['id'] );
		self::update_entry( $after, array( 'status' => $to ) );
		if ( function_exists( 'do_action' ) ) do_action( 'efb_payment_refunded', $after, $amount_minor );
		return array( 'ok' => true, 'error' => '' );
	}

	/* --- mail */

	private static function notify_failure( array $p ) {
		$form = self::form_rows( $p['form_id'] );
		$f0 = is_array( $form ) && isset( $form[0] ) ? $form[0] : array();
		if ( Field::sanitize_key( 'pay_fail_notify', isset( $f0['pay_fail_notify'] ) ? $f0['pay_fail_notify'] : '' ) === 'admin' ) {
			self::mail_admin( 'failed', $p, $p['status'] );
		}
	}

	/**
	 * The payment row of an older gateway field on the final submit. When what was paid does not cover the priced
	 * answers of this submit, the entry is kept, the row reads "pending" and the owner is told.
	 */
	public static function legacy_covered( $form, $rows, array $pay, $paid, $track ) {
		if ( ! is_array( $form ) || Pricing::covers( $form, (array) $rows, $paid ) ) return $pay;
		$pay['status'] = 'pending';
		$cur = Currency::code( (string) ( $form[0]['currency'] ?? '' ) );
		self::mail_admin( 'mismatch', array( 'mode' => 'live', 'track' => $track, 'gateway' => (string) ( $pay['paymentGateway'] ?? '' ), 'gateway_ref' => (string) ( $pay['paymentIntent'] ?? '' ), 'amount_minor' => Money::from_decimal( $paid, $cur ), 'currency' => $cur, 'status' => 'pending' ), '' );
		return $pay;
	}

	private static function mail_admin( $kind, $p, $note ) {
		if ( ! function_exists( 'wp_mail' ) || ! $p ) return;
		$to = get_option( 'admin_email' );
		$prefix = $p['mode'] !== 'live' ? '[TEST] ' : '';
		$subject = $prefix . ( $kind === 'mismatch'
			? __( 'Payment amount does not match', 'easy-form-builder' )
			: ( $kind === 'duplicate' ? __( 'An entry was paid twice', 'easy-form-builder' ) : ( $kind === 'note' ? __( 'A payment needs your attention', 'easy-form-builder' ) : __( 'A payment was not completed', 'easy-form-builder' ) ) ) ) . ' [' . ( function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : '' ) . ']';
		$body = sprintf( "%s\n\n%s: %s\n%s: %s\n%s: %s %s\n%s: %s\n", $subject,
			__( 'Confirmation Code', 'easy-form-builder' ), $p['track'],
			__( 'Gateway', 'easy-form-builder' ), $p['gateway'] . ' ' . $p['gateway_ref'],
			__( 'Amount', 'easy-form-builder' ), Money::to_decimal_string( $p['amount_minor'], $p['currency'], $p['gateway'] ), $p['currency'],
			__( 'Status', 'easy-form-builder' ), $p['status'] . ( $note !== '' ? ' (' . $note . ')' : '' ) );
		wp_mail( $to, $subject, $body );
	}
}
