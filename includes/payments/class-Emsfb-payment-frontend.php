<?php
/**
 * PAY00: the payment field on the public page (markup, per-form CSS, assets) and the REST routes.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Frontend {

	/**
	 * The default texts of the field, filled with the gateway's name (the field's own texts win).
	 * $gateway_texts: the gateway's own defaults (Gateway::field_defaults()['texts'], checked by
	 * Registry::field_defaults()), e.g. a button text for a QR payment.
	 */
	public static function default_texts( $gateway_label, array $gateway_texts = array() ) {
		$out = self::core_texts( $gateway_label );
		// "%s Toman" that the pack does not translate yet, with the existing "Amount in Toman" (Persian visitors).
		if ( function_exists( 'emsfb_toman_phrase_efb' ) ) $out['toman'] = emsfb_toman_phrase_efb( $out['toman'] );
		foreach ( $gateway_texts as $k => $v ) {
			if ( isset( $out[ $k ] ) && $k !== 'test' && is_string( $v ) && $v !== '' ) $out[ $k ] = str_replace( '%s', $gateway_label, $v );
		}
		return $out;
	}

	private static function core_texts( $gateway_label ) {
		return array(
			'btn'      => str_replace( '%s', '%amount%', /* translators: %s: the amount with its currency */ __( 'Pay %s', 'easy-form-builder' ) ),
			'secure'   => sprintf( /* translators: %s: the payment service's name, such as Stripe */ __( 'Payments are processed securely by %s. Your card details never reach this website.', 'easy-form-builder' ), $gateway_label ),
			'summary'  => __( 'Order summary', 'easy-form-builder' ),
			'methods'  => __( 'Choose a payment method', 'easy-form-builder' ),
			'pending'  => __( 'We are waiting for the payment confirmation. You can keep this page open; we will update it automatically.', 'easy-form-builder' ),
			'success'  => __( 'Payment received. Thank you!', 'easy-form-builder' ),
			'fail'     => __( 'The payment was not completed. You have not been charged. You can try again.', 'easy-form-builder' ),
			'redirect' => __( 'Taking you to the secure payment page…', 'easy-form-builder' ),
			'test'     => __( 'Test mode: no real payment will be taken.', 'easy-form-builder' ),
			'amount'   => __( 'Amount', 'easy-form-builder' ),
			'other'    => __( 'Other amount', 'easy-form-builder' ),
			'total'    => __( 'Total', 'easy-form-builder' ),
			'toman'    => /* translators: %s: an amount in Iranian toman, e.g. 450,000 */ __( '%s Toman', 'easy-form-builder' ),
		);
	}

	/** Texts the runtime needs besides the field's own. */
	public static function runtime_texts() {
		// "Your card may have been charged, … Do not pay again. …" for a language pack without the newer sentences.
		$sure = array( Service::not_sure(), array( __( 'It will be tried again automatically.', 'easy-form-builder' ), 'It will be tried again automatically.' ) );
		return array(
			'tryAgain'   => __( 'Try again', 'easy-form-builder' ),
			'expired'    => __( 'The payment time ran out. Please try again.', 'easy-form-builder' ),
			'checking'   => self::said( __( 'Checking the payment…', 'easy-form-builder' ), 'Checking the payment…', array( array( __( 'Please Wait', 'easy-form-builder' ), 'Please Wait' ) ), '%1$s' ),
			// The first answer about a returned payment is missing (payment-runtime-efb.js, answer()).
			'noAnswer'   => Service::newer( __( 'We could not check your payment yet. Please do not pay again: we will check again automatically and show the result here.', 'easy-form-builder' ), $sure, '%1$s %2$s' ),
			'askNow'     => __( 'Check again', 'easy-form-builder' ),
			// "Payment: Not finished – Start fresh" until the pack has it.
			'notPaid'    => Service::newer( __( 'I have not paid, start again', 'easy-form-builder' ), array( __( 'Payment', 'easy-form-builder' ), array( __( 'Not finished', 'easy-form-builder' ), 'Not finished' ), array( __( 'Start fresh', 'easy-form-builder' ), 'Start fresh' ) ), '%1$s: %2$s – %3$s' ),
			// Back at the page and the payment is still open; the server could not be asked to close it; the visitor's second press.
			'notSure'    => Service::newer( __( 'We are waiting for the payment confirmation. If you have paid, please do not pay again: the result will be shown here. If you have not paid, you can start again.', 'easy-form-builder' ), $sure, '%1$s %2$s' ),
			'unsure'     => Service::message( 'pay_wait' ),
			'goOn'       => Service::newer( __( 'The earlier payment was not confirmed. You can pay again now; if it arrives after all, it is shown here and the site owner is told.', 'easy-form-builder' ) ),
			'noPayment'  => __( 'We could not find an open payment for this form. If you have already paid, please do not pay again: contact the site owner with your payment receipt.', 'easy-form-builder' ),
			'invalidAmt' => __( 'Please choose a valid amount.', 'easy-form-builder' ),
			'noAmount'   => __( 'There is nothing to pay yet. Please choose an amount.', 'easy-form-builder' ),
			/* translators: a visitor of a payment form pressed Pay with a free choice (total 0); the form cannot be sent without a payment */
			'zeroTotal'  => Service::newer( __( 'There is nothing to pay for these answers, and this form can only be sent with a payment. Please choose something with a price, or ask the site owner.', 'easy-form-builder' ), array( __( 'There is nothing to pay yet. Please choose an amount.', 'easy-form-builder' ) ), '%1$s' ),
			'titleOk'    => __( 'Payment successful', 'easy-form-builder' ),
			'titleFail'  => __( 'Payment not completed', 'easy-form-builder' ),
			'noScript'   => __( 'This form cannot take payments at the moment. Please contact the site owner.', 'easy-form-builder' ),
			'tryLater'   => __( 'Something went wrong. Please try again in a moment.', 'easy-form-builder' ),
			'min'        => /* translators: %s: the amount with its currency */ __( 'The amount must be at least %s.', 'easy-form-builder' ),
			'max'        => /* translators: %s: the amount with its currency */ __( 'The amount must be at most %s.', 'easy-form-builder' ),
			/* translators: %1$s: payment method, %2$s: amount with currency */
			'methodMin'  => __( '%1$s accepts amounts from %2$s. Please choose another payment method.', 'easy-form-builder' ),
			/* translators: %1$s: payment method, %2$s: amount with currency */
			'methodMax'  => __( '%1$s accepts amounts up to %2$s. Please choose another payment method.', 'easy-form-builder' ),
			'newAttempt' => __( 'Preparing a new payment…', 'easy-form-builder' ),
			/* translators: %1$s: name of the form field (e.g. Mobile), %2$s: payment method */
			'payerMissingFor' => __( 'Please fill in "%1$s": it is needed to pay with %2$s.', 'easy-form-builder' ),
			/* translators: %s: name of the form field (e.g. Email) */
			'payerMissing' => __( 'Please fill in "%s": it is needed for the payment.', 'easy-form-builder' ),
			/* translators: %s: name of the form field (e.g. Email) */
			'payerEmail' => __( 'Please enter a valid e-mail address in "%s".', 'easy-form-builder' ),
			/* translators: %s: name of the form field (e.g. Mobile) */
			'payerPhone' => __( 'Please enter a valid phone number in "%s".', 'easy-form-builder' ),
			/* translators: %s: name of the form field (e.g. Mobile) */
			'payerPhoneIntl' => __( 'Please enter the phone number in "%s" with its country code, starting with + (for example +33 6 12 34 56 78).', 'easy-form-builder' ),
			/* translators: %s: name of the form field (e.g. Country) */
			'payerCountry' => __( 'Please choose a country in "%s".', 'easy-form-builder' ),
			/* translators: %s: name of the form field (e.g. Country) */
			'payerCountryNo' => __( 'Payments with this method are not available for the country in "%s". Please check it or choose another payment method.', 'easy-form-builder' ),
			/* translators: %1$s: characters (e.g. +), %2$s: name of the form field (e.g. Email) */
			'payerChars' => __( 'This payment method does not accept %1$s in "%2$s". Please enter it without %1$s, or choose another payment method.', 'easy-form-builder' ),
			'neededForPay' => __( 'Needed for the payment', 'easy-form-builder' ),
			'network' => __( 'We could not reach the site. Check your internet connection and try again. You will not be charged twice.', 'easy-form-builder' ),
			'returnedCancel' => Service::message( 'returned_cancel' ),
			'rateLimited' => __( 'Too many payment attempts. Please wait a minute and try again.', 'easy-form-builder' ),
			// A recurring form's summary.
			'per_day'    => __( '/ day', 'easy-form-builder' ),
			'per_week'   => __( '/ week', 'easy-form-builder' ),
			'per_month'  => __( '/ month', 'easy-form-builder' ),
			'per_year'   => __( '/ year', 'easy-form-builder' ),
			'recurToday' => __( 'Due today', 'easy-form-builder' ),
			'recurTrial1' => __( 'Free for the first day', 'easy-form-builder' ),
			/* translators: %s: a number of days (2 or more) */
			'recurTrial' => __( 'Free for the first %s days', 'easy-form-builder' ),
			/* translators: %s: the amount of each renewal with its interval, e.g. "€10.00 / month" */
			'recurThen'  => __( 'Then %s', 'easy-form-builder' ),
			/* translators: %s: a number of payments (2 or more) */
			'recurCount' => __( '%s payments in all', 'easy-form-builder' ),
			'recurUntil' => __( 'Until you cancel. You can cancel at any time from the link in your receipt.', 'easy-form-builder' ),
			// Phase 2: the discount code box, the summary's extra lines and the receipt link.
			'cpnEmpty'   => __( 'Please enter a discount code.', 'easy-form-builder' ),
			'cpnChecking' => __( 'Checking the code…', 'easy-form-builder' ),
			/* translators: %1$s: the discount code, %2$s: what it gives, e.g. 10% or €5.00 */
			'cpnApplied' => __( 'Code %1$s applied: %2$s off.', 'easy-form-builder' ),
			'cpnRemoved' => __( 'The code was removed.', 'easy-form-builder' ),
			/* translators: after "Code X applied: 10% off." when the code could not be checked yet for a newly typed e-mail address */
			'cpnRecheckPay' => __( 'It will be checked again for the new e-mail address when you pay.', 'easy-form-builder' ),
			'subtotal'   => __( 'Subtotal', 'easy-form-builder' ),
			/* translators: %s: the discount code, e.g. SPRING10 */
			'discount'   => __( 'Discount (%s)', 'easy-form-builder' ),
			'tax'        => __( 'Tax', 'easy-form-builder' ),
			'fee'        => __( 'Fee', 'easy-form-builder' ),
			/* translators: %s: the tax name with its rate, e.g. VAT 9% */
			'taxIncl'    => __( 'Includes %s', 'easy-form-builder' ),
			'receipt'    => __( 'View and print the receipt', 'easy-form-builder' ),
			/* translators: %s: the minimum amount with its currency, e.g. $50.00 */
			'cpnMin'     => __( 'This code needs an order of at least %s.', 'easy-form-builder' ),
			'cpnAll'     => __( 'This code covers the whole amount, which cannot be paid online. Please contact the site owner.', 'easy-form-builder' ),
		);
	}

	/** A phrase newer than the language pack: said with existing translated ones until the pack has it. */
	private static function said( $text, $en, array $parts, $format ) {
		return function_exists( 'emsfb_phrase_or_existing_efb' ) ? emsfb_phrase_or_existing_efb( $text, $en, $parts, $format ) : $text;
	}

	public static function locale() {
		return function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : 'en_US' );
	}

	/** Whether the plan opens the mobile overrides (Pro, setting:mobile_layout). */
	public static function mobile_ok() {
		return function_exists( 'efb_plan_at_least_efb' ) ? (bool) efb_plan_at_least_efb( 'pro' ) : false;
	}

	/**
	 * The field's markup for visitors, or the "not ready" notice (Readiness): the field is never shown half-working, and
	 * the server refuses anyway (pay_not_ready). A user who can fix the form also reads the issues.
	 *
	 * @param object|array $row   The gateway field row.
	 * @param object|array $form0 Row 0.
	 * @param array|null   $rows  Every row of the form; null = only the gateway's own state is checked.
	 */
	public static function field_markup( $row, $form0, $form_id, $rows = null ) {
		$type = (string) Field::get( $row, 'type' );
		$info = Registry::public_info( $type, self::info_ctx( $form0 ) );
		$id = (string) Field::get( $row, 'id_' );
		if ( is_array( $rows ) ) {
			$ready = Readiness::of_form( $rows, (int) $form_id );
		} else {
			$ok = $info && Service::plan_ok() && ! empty( $info['configured'][ $info['mode'] ] );
			$ready = array( 'has_payment' => true, 'ready' => $ok, 'issues' => array() );
			if ( ! $ok ) $ready['issues'][] = array( 'code' => 'pay_not_configured', 'level' => 'error', 'field_id' => $id, 'gateway' => $type, 'm' => self::builder_labels()['notConfigured'], 'fix' => Readiness::fix_of( array( 'code' => 'pay_not_configured' ) ) );
		}
		// §25.4: a gateway the visitor cannot choose in a several-gateway form is left out (the others take the payment).
		$choice = isset( $ready['gateways'] ) && count( self::gateway_rows( $rows ) ) > 1 ? $ready['gateways'] : array();
		if ( $info && $ready['ready'] && $choice && ! in_array( $id, $choice, true ) ) return '';
		if ( ! $info || ! $ready['ready'] ) return Readiness::public_notice( $ready, $id, $form_id );
		$r = Field::resolve( $row, $form0, array( 'methods' => $info['methods'], 'logos' => $info['logos'], 'mobile' => self::mobile_ok(), 'defaults' => $info['defaults']['pf'] ) );
		$t = Field::texts( $row, self::locale(), self::default_texts( $info['label'], $info['defaults']['texts'] ) );
		$f0 = json_decode( (string) wp_json_encode( $form0 ), true );
		$f0 = is_array( $f0 ) ? $f0 : array();
		$coupon = class_exists( __NAMESPACE__ . '\\Coupons' ) && Coupons::enabled( $f0 );
		$adj = $coupon || Field::sanitize_key( 'pay_tax_rate', isset( $f0['pay_tax_rate'] ) ? $f0['pay_tax_rate'] : '' ) !== ''
			|| Field::sanitize_key( 'pay_fee_fixed', isset( $f0['pay_fee_fixed'] ) ? $f0['pay_fee_fixed'] : '' ) !== ''
			|| Field::sanitize_key( 'pay_fee_pct', isset( $f0['pay_fee_pct'] ) ? $f0['pay_fee_pct'] : '' ) !== '';
		$html = Field::html( $r, $t, array(
			'id'      => $id,
			'gateway' => $type,
			'form_id' => (string) $form_id,
			'label'   => (string) Field::get( $row, 'name' ),
			'test'    => $info['mode'] !== 'live',
			'adj'     => $adj,
			'coupon'  => $coupon ? self::coupon_texts() : null,
		) );
		if ( count( $choice ) < 2 ) return $html;
		$first = $choice[0] === $id;
		return ( $first ? self::chooser( $rows, $choice, $form_id, $form0 ) : '' )
			. '<div class="efb efb-pf-gwbox" data-pf-gwbox="' . esc_attr( $id ) . '" data-formid="' . esc_attr( (string) $form_id ) . '"' . ( $first ? '' : ' hidden' ) . '>' . $html . '</div>';
	}

	/** The discount code box's texts (Field::coupon_html()). */
	public static function coupon_texts() {
		return array(
			'label'  => __( 'Discount code', 'easy-form-builder' ),
			'apply'  => __( 'Apply', 'easy-form-builder' ),
			'remove' => __( 'Remove', 'easy-form-builder' ),
		);
	}

	/**
	 * §25.4: the visitor's choice of gateway (radio cards with the gateway's name and marks), at the first gateway
	 * field the visitor can choose. Native radios: arrow keys move, the label is the whole card (44 px and more).
	 */
	public static function chooser( $rows, array $choice, $form_id, $form0 ) {
		$cur = (string) Field::get( $form0, 'currency' );
		$name = 'efb_pf_gw_' . (int) $form_id;
		$choose = __( 'Choose how to pay', 'easy-form-builder' );
		if ( function_exists( 'emsfb_phrase_or_existing_efb' ) ) $choose = emsfb_phrase_or_existing_efb( $choose, 'Choose how to pay', array( array( __( 'Method payment', 'easy-form-builder' ), 'Method payment' ) ), '%s' );
		$h = '<fieldset class="efb efb-pf-choose" data-pf-choose data-formid="' . esc_attr( (string) $form_id ) . '"><legend class="efb efb-pf-sum-title">' . esc_html( $choose ) . '</legend><div class="efb efb-pf-choose-list">';
		$n = 0;
		foreach ( self::gateway_rows( $rows ) as $r ) {
			$fid = (string) Field::get( $r, 'id_' );
			if ( ! in_array( $fid, $choice, true ) ) continue;
			$info = Registry::public_info( (string) Field::get( $r, 'type' ), self::info_ctx( $form0 ) );
			if ( ! $info ) continue;
			$logos = '';
			foreach ( array_slice( (array) $info['logos'], 0, 3 ) as $l ) {
				if ( is_array( $l ) && isset( $l[0] ) && is_string( $l[0] ) && $l[0] !== '' ) $logos .= '<img class="efb efb-pf-gw-logo" src="' . esc_url( $l[0] ) . '" alt="" aria-hidden="true" loading="lazy" decoding="async">';
			}
			$h .= '<label class="efb efb-pf-gw"><input type="radio" class="efb efb-pf-gw-in" name="' . esc_attr( $name ) . '" value="' . esc_attr( $fid ) . '" data-pf-gw-choice' . ( $n === 0 ? ' checked' : '' ) . '>'
				. '<span class="efb efb-pf-gw-name">' . esc_html( Field::text( (string) $info['label'], 80 ) ) . '</span>' . ( $logos !== '' ? '<span class="efb efb-pf-gw-logos">' . $logos . '</span>' : '' ) . '</label>';
			$n++;
		}
		return $h . '</div></fieldset>';
	}

	/**
	 * Registry::public_info()'s $ctx for a form: its currency and, for a recurring form, the flags that
	 * keep the methods list to those that can start a subscription (zero_first: nothing is paid today).
	 */
	public static function info_ctx( $form0 ) {
		$ctx = array( 'currency' => (string) Field::get( $form0, 'currency' ) );
		$rec = Field::recurring_of( is_object( $form0 ) ? (array) $form0 : $form0 );
		if ( $rec ) $ctx += array( 'recurring' => true, 'zero_first' => $rec['trial_days'] > 0 && $rec['setup_fee'] === '' );
		return $ctx;
	}

	/** The gateway field rows of a form (objects or arrays). */
	public static function gateway_rows( $rows ) {
		$out = array();
		$is = array();
		foreach ( (array) $rows as $i => $r ) {
			if ( $i === 0 ) continue;
			$type = Field::get( $r, 'type' );
			if ( ! is_string( $type ) ) continue;
			if ( ! isset( $is[ $type ] ) ) $is[ $type ] = Registry::is_field_type( $type );
			if ( $is[ $type ] ) $out[] = $r;
		}
		return $out;
	}

	/** '' for a form without a framework gateway field. */
	public static function form_css( $rows, $form_id ) {
		$css = '';
		$form0 = isset( $rows[0] ) ? $rows[0] : array();
		foreach ( self::gateway_rows( $rows ) as $r ) {
			$info = Registry::public_info( (string) Field::get( $r, 'type' ), self::info_ctx( $form0 ) );
			$res = Field::resolve( $r, $form0, array( 'methods' => $info ? $info['methods'] : array(), 'logos' => $info ? $info['logos'] : array(), 'mobile' => self::mobile_ok(), 'defaults' => $info ? $info['defaults']['pf'] : array() ) );
			$css .= Field::css( $res, (string) Field::get( $r, 'id_' ) );
		}
		return $css;
	}

	/** Whether the raw form JSON names a registered gateway type. */
	public static function json_has_gateway( $json ) {
		if ( ! is_string( $json ) || $json === '' ) return false;
		foreach ( Registry::slugs() as $slug ) {
			if ( preg_match( '/type\\\\?"\s*:\s*\\\\?"' . preg_quote( $slug, '/' ) . '\\\\?"/', $json ) ) return true;
		}
		return false;
	}

	/** Styles and scripts of the field; the gateways' own adapters only for gateways on the page. */
	public static function enqueue( $json = '' ) {
		$ver = function ( $rel ) {
			$p = EMSFB_PLUGIN_DIRECTORY . $rel;
			return EMSFB_PLUGIN_VERSION . '.' . ( is_readable( $p ) ? (string) filemtime( $p ) : '0' );
		};
		wp_enqueue_style( 'efb-payment-field', EMSFB_PLUGIN_URL . 'public/assets/css/payment-field-efb.css', array(), $ver( 'public/assets/css/payment-field-efb.css' ) );
		wp_enqueue_script( 'efb-payment-core', EMSFB_PLUGIN_URL . 'public/assets/js/payment-core-efb.js', array(), $ver( 'public/assets/js/payment-core-efb.js' ), true );
		wp_enqueue_script( 'efb-payment-runtime', EMSFB_PLUGIN_URL . 'public/assets/js/payment-runtime-efb.js', array( 'efb-payment-core', 'Emsfb-core_js' ), $ver( 'public/assets/js/payment-runtime-efb.js' ), true );
		$gateways = array();
		foreach ( Registry::all() as $slug => $g ) {
			if ( $json !== '' && ! self::json_has_gateway_slug( $json, $slug ) ) continue;
			$info = Registry::public_info( $slug );
			// Each method's own limits (Gateway::methods() extras), so the page can name the method that does not fit.
			$limits = array();
			foreach ( $info['methods'] as $m ) {
				if ( isset( $m[2] ) && ( isset( $m[2]['min_minor'] ) || isset( $m[2]['max_minor'] ) ) ) {
					$limits[ $m[0] ] = array( 'label' => $m[1], 'min_minor' => isset( $m[2]['min_minor'] ) ? $m[2]['min_minor'] : array(), 'max_minor' => isset( $m[2]['max_minor'] ) ? $m[2]['max_minor'] : array() );
				}
			}
			// The payer values the gateway requires (field options of type "field": required, or required_for
			// some methods): the page stops Pay at the empty field with this message.
			$requires = array();
			foreach ( $info['field_schema'] as $d ) {
				if ( $d['type'] === 'field' && ( $d['required'] || $d['required_for'] ) ) $requires[] = array( 'key' => $d['key'], 'label' => $d['label'], 'required' => $d['required'] && ! $d['required_for'], 'required_for' => $d['required_for'], 'visitor_message' => $d['visitor_message'], 'format' => $d['format'], 'countries' => $d['countries'], 'invalid_message' => $d['invalid_message'], 'reject' => $d['reject'] );
			}
			$messages = array();
			try { $own = $g->messages(); } catch ( \Throwable $e ) { $own = array(); }
			foreach ( is_array( $own ) ? $own : array() as $code => $text ) {
				if ( is_string( $code ) && preg_match( '/^[a-z0-9_]{1,40}$/', $code ) && is_string( $text ) && Field::text( $text, 300 ) !== '' ) $messages[ $code ] = Field::text( $text, 300 );
			}
			$gateways[ $slug ] = array( 'exponents' => $info['exponents'], 'steps' => $info['steps'], 'label' => $info['label'], 'mode' => $info['mode'], 'flows' => $info['supports']['flows'], 'min_minor' => $info['supports']['min_minor'], 'max_minor' => $info['supports']['max_minor'], 'currencies' => $info['currencies'], 'method_limits' => $limits, 'requires' => $requires, 'messages' => $messages, 'method_labels' => (object) array_column( array_map( function ( $m ) { return array( $m[0], Field::text( $m[1], 80 ) ); }, $info['methods'] ), 1, 0 ) );
			$assets = (array) $g->public_assets();
			foreach ( isset( $assets['js'] ) ? (array) $assets['js'] : array() as $i => $src ) {
				if ( is_string( $src ) && $src !== '' ) wp_enqueue_script( 'efb-pay-' . $slug . '-' . $i, $src, array( 'efb-payment-runtime' ), EMSFB_PLUGIN_VERSION, true );
			}
			foreach ( isset( $assets['css'] ) ? (array) $assets['css'] : array() as $i => $src ) {
				if ( is_string( $src ) && $src !== '' ) wp_enqueue_style( 'efb-pay-' . $slug . '-' . $i, $src, array( 'efb-payment-field' ), EMSFB_PLUGIN_VERSION );
			}
		}
		wp_localize_script( 'efb-payment-runtime', 'efb_pay_vars', array(
			'rest'     => esc_url_raw( rest_url( 'Emsfb/v1/payments/' ) ),
			'locale'   => self::locale(),
			'gateways' => $gateways,
			'text'     => array_merge( self::default_texts( '%s' ), self::runtime_texts() ),
		) );
	}

	private static function json_has_gateway_slug( $json, $slug ) {
		return (bool) preg_match( '/type\\\\?"\s*:\s*\\\\?"' . preg_quote( $slug, '/' ) . '\\\\?"/', $json );
	}

	/** The labels of the builder's settings panel (payment-field-efb.js L()). */
	public static function builder_labels() {
		return array(
			'slot' => __( 'The payment page or card fields of the gateway open here.', 'easy-form-builder' ),
			'notConfigured' => __( 'This gateway has no keys yet. Visitors read that online payment is not available until it is set up.', 'easy-form-builder' ),
			'reset' => __( 'Default', 'easy-form-builder' ),
			'contrastOk' => /* translators: %s is a number or %amount% stays as written */ __( 'Contrast %s:1, readable.', 'easy-form-builder' ),
			'contrastLow' => /* translators: %s is a number or %amount% stays as written */ __( 'The button text may be hard to read: contrast %s:1, at least 4.5:1 is needed.', 'easy-form-builder' ),
			'elSummary' => __( 'Order summary', 'easy-form-builder' ),
			'elAmount' => __( 'Amount (donation)', 'easy-form-builder' ),
			'elMethods' => __( 'Payment methods', 'easy-form-builder' ),
			'elFields' => __( 'Card / QR area', 'easy-form-builder' ),
			'elButton' => __( 'Pay button', 'easy-form-builder' ),
			'elSecure' => __( 'Security note', 'easy-form-builder' ),
			'elLogos' => __( 'Logos', 'easy-form-builder' ),
			'order' => __( 'Order of the parts', 'easy-form-builder' ),
			'show' => __( 'Show', 'easy-form-builder' ),
			'up' => __( 'Move up', 'easy-form-builder' ),
			'down' => __( 'Move down', 'easy-form-builder' ),
			'tBtn' => /* translators: %s is a number or %amount% stays as written */ __( 'Button text (%amount% = amount)', 'easy-form-builder' ),
			'tSecure' => __( 'Security note', 'easy-form-builder' ),
			'tSummary' => __( 'Summary title', 'easy-form-builder' ),
			'tMethods' => __( 'Methods title', 'easy-form-builder' ),
			'tAmount' => __( 'Amount title', 'easy-form-builder' ),
			'tOther' => __( 'Other amount', 'easy-form-builder' ),
			'tPending' => __( 'Waiting message', 'easy-form-builder' ),
			'tSuccess' => __( 'Success message', 'easy-form-builder' ),
			'tFail' => __( 'Failure message', 'easy-form-builder' ),
			'language' => __( 'Language', 'easy-form-builder' ),
			'addLanguage' => __( 'Add a language (locale, e.g. de_DE)', 'easy-form-builder' ),
			'add' => __( 'Add', 'easy-form-builder' ),
			'resetTexts' => __( 'Back to the default translation', 'easy-form-builder' ),
			'stLive' => __( 'Live: connected', 'easy-form-builder' ),
			'stTest' => __( 'Test mode only (no real payments)', 'easy-form-builder' ),
			'stNoKeys' => __( 'No keys yet', 'easy-form-builder' ),
			'settings' => __( 'Gateway settings and keys', 'easy-form-builder' ),
			'label' => __( 'Label', 'easy-form-builder' ),
			'currency' => __( 'Currency', 'easy-form-builder' ),
			'fixed' => __( 'Fixed amount (added to the total)', 'easy-form-builder' ),
			'fixedLabel' => __( 'Name of the fixed amount', 'easy-form-builder' ),
			'donation' => __( 'Donation: the visitor chooses the amount', 'easy-form-builder' ),
			'presets' => __( 'Suggested amounts (comma separated, up to 8)', 'easy-form-builder' ),
			'other' => __( 'Allow another amount', 'easy-form-builder' ),
			'min' => __( 'Minimum', 'easy-form-builder' ),
			'max' => __( 'Maximum', 'easy-form-builder' ),
			'default' => __( 'Preselected amount', 'easy-form-builder' ),
			'amountHelp' => __( 'The total also counts the priced choices and price fields of the form. The server computes the amount; the browser only shows it.', 'easy-form-builder' ),
			'btnText' => /* translators: %s is a number or %amount% stays as written */ __( 'Button text (%amount% = amount)', 'easy-form-builder' ),
			'btnBg' => __( 'Button colour', 'easy-form-builder' ),
			'btnFg' => __( 'Text colour', 'easy-form-builder' ),
			'auto' => __( 'Automatic (readable)', 'easy-form-builder' ),
			'custom' => __( 'Custom', 'easy-form-builder' ),
			'btnHover' => __( 'Colour on hover', 'easy-form-builder' ),
			'radius' => __( 'Corner radius (px)', 'easy-form-builder' ),
			'size' => __( 'Size', 'easy-form-builder' ),
			'small' => __( 'Small', 'easy-form-builder' ),
			'medium' => __( 'Medium', 'easy-form-builder' ),
			'large' => __( 'Large', 'easy-form-builder' ),
			'width' => __( 'Width', 'easy-form-builder' ),
			'full' => __( 'Full width', 'easy-form-builder' ),
			'fit' => __( 'Fit the text', 'easy-form-builder' ),
			'icon' => __( 'Icon', 'easy-form-builder' ),
			'none' => __( 'None', 'easy-form-builder' ),
			'iconPos' => __( 'Icon position', 'easy-form-builder' ),
			'start' => __( 'Before the text', 'easy-form-builder' ),
			'end' => __( 'After the text', 'easy-form-builder' ),
			'layout' => __( 'Layout', 'easy-form-builder' ),
			'stack' => __( 'One column', 'easy-form-builder' ),
			'split' => __( 'Summary beside (wide screens)', 'easy-form-builder' ),
			'methodsStyle' => __( 'Methods', 'easy-form-builder' ),
			'list' => __( 'List', 'easy-form-builder' ),
			'grid' => __( 'Grid', 'easy-form-builder' ),
			'tabs' => __( 'Tabs', 'easy-form-builder' ),
			'select' => __( 'Drop-down', 'easy-form-builder' ),
			'summary' => __( 'Summary', 'easy-form-builder' ),
			'lines' => __( 'Every item', 'easy-form-builder' ),
			'totalOnly' => __( 'Total only', 'easy-form-builder' ),
			'labelPos' => __( 'Label', 'easy-form-builder' ),
			'top' => __( 'Above', 'easy-form-builder' ),
			'beside' => __( 'Beside', 'easy-form-builder' ),
			'hidden' => __( 'Hidden (screen readers only)', 'easy-form-builder' ),
			'cardBg' => __( 'Background', 'easy-form-builder' ),
			'cardBorder' => __( 'Border', 'easy-form-builder' ),
			'cardRadius' => __( 'Box corner radius (px)', 'easy-form-builder' ),
			'accent' => __( 'Accent and focus colour', 'easy-form-builder' ),
			'logoSize' => __( 'Logo size', 'easy-form-builder' ),
			'digits' => __( 'Digits', 'easy-form-builder' ),
			'localeDigits' => __( 'Digits of the language', 'easy-form-builder' ),
			/* translators: builder, payment field, Digits: the default choice (Persian or Arabic digits on such a site, else 0-9) */
			'digitsSite' => __( 'As the site language', 'easy-form-builder' ),
			'actAdmin' => __( 'E-mail to the owner', 'easy-form-builder' ),
			'actUser' => __( 'E-mail to the payer', 'easy-form-builder' ),
			'actSms' => __( 'SMS', 'easy-form-builder' ),
			'actWh' => __( 'Webhooks', 'easy-form-builder' ),
			'whenPaid' => __( 'After payment', 'easy-form-builder' ),
			'whenSubmit' => __( 'When the form is sent (before payment)', 'easy-form-builder' ),
			'whenBoth' => __( 'Both', 'easy-form-builder' ),
			'actHelp' => __( 'An unpaid entry stays "pending payment". Choose when each notification goes out.', 'easy-form-builder' ),
			'failNotify' => __( 'E-mail the owner when a payment fails or expires', 'easy-form-builder' ),
			'asDesktop' => __( 'As on wide screens', 'easy-form-builder' ),
			'mobileHide' => __( 'Hide on phones (comma separated: summary, secure, logos, methods, amount)', 'easy-form-builder' ),
			'mobilePro' => __( 'Phone layout of the field is part of Pro.', 'easy-form-builder' ),
			'secGateway' => __( 'Gateway', 'easy-form-builder' ),
			'secAmount' => __( 'Amount', 'easy-form-builder' ),
			'secButton' => __( 'Button', 'easy-form-builder' ),
			'secLayout' => __( 'Layout', 'easy-form-builder' ),
			'secTexts' => __( 'Texts and languages', 'easy-form-builder' ),
			'secNotify' => __( 'Notifications', 'easy-form-builder' ),
			'secMobile' => __( 'Phones', 'easy-form-builder' ),
			'secOptions' => __( 'Payer details and gateway options', 'easy-form-builder' ),
			'methodsPick' => __( 'Payment methods (order and choice)', 'easy-form-builder' ),
			'methodsHelp' => __( 'Unticked methods are not offered on this form. The gateway still checks every payment.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: currency codes, %3$s: the form's currency */
			'wCurrency' => __( '%1$s only accepts %2$s. This form uses %3$s, so visitors cannot pay. Change the currency in the payment field.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: what is needed (option name, e.g. Payer e-mail), %3$s: kind of field (e.g. an Email field) */
			'wRequired' => __( '%1$s requires "%2$s". Add %3$s to the form and select it in the payment field\'s "%2$s" option.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: what is needed (option name, e.g. Payer e-mail), %3$s: payment methods, %4$s: kind of field (e.g. an Email field) */
			'wRequiredFor' => __( '%1$s requires "%2$s" to pay with %3$s. Add %4$s to the form and select it in the payment field\'s "%2$s" option.', 'easy-form-builder' ),
			'kindEmail' => __( 'an Email field', 'easy-form-builder' ),
			'kindPhone' => __( 'a phone number field', 'easy-form-builder' ),
			'kindAny' => __( 'a field for it', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: name of an option of the payment field */
			'wMissing' => __( '%1$s: the field chosen for "%2$s" is no longer in the form. Choose another one.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: name of an option of the payment field */
			'wType' => __( '%1$s: the field chosen for "%2$s" is not the right kind of field.', 'easy-form-builder' ),
			/* translators: %1$s: name of a form field (e.g. Mobile), %2$s: gateway name */
			'wNotRequired' => __( '"%1$s" is needed by %2$s for the payment but is not marked Required. Visitors are asked for it when they press Pay; mark it Required so they see it earlier.', 'easy-form-builder' ),
			/* translators: %s: gateway name */
			'wNoKeysLive' => __( '%s has no keys for Live mode yet, so visitors cannot pay. Add them in Payments → Gateways.', 'easy-form-builder' ),
			/* translators: %s: gateway name */
			'wNoKeysTest' => __( '%s has no keys for Test mode yet, so the form cannot be tried. Add them in Payments → Gateways.', 'easy-form-builder' ),
			/* translators: %s: gateway name */
			'wTestMode' => __( '%s is in Test mode: no real payments are taken. Switch it to Live in Payments → Gateways when you are ready.', 'easy-form-builder' ),
			/* translators: %s: gateway name */
			'wLocal' => __( 'This site cannot be reached from the internet, so %s cannot send payment confirmations to it. Payments are confirmed when the visitor comes back and by the regular check.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: the gateway's maximum, %3$s: the form's fixed amount */
			'wFixedMax' => __( '%1$s accepts payments up to %2$s. The fixed amount of this form is %3$s, so visitors cannot pay.', 'easy-form-builder' ),
			/* translators: R7 C7: %1$s: gateway name, %2$s: the gateway's minimum, %3$s: a choice of the form (e.g. Small), %4$s: its price */
			'wOptMin' => __( '%1$s accepts payments from %2$s. The choice "%3$s" costs %4$s: a visitor who chooses only it cannot pay. Raise its price or choose another gateway.', 'easy-form-builder' ),
			/* translators: %s: a choice of a payment form with the price 0 (e.g. Free ticket) */
			'wZeroChoice' => __( 'The choice "%s" costs nothing. This form can only be sent with a payment, so a visitor whose total is 0 cannot send it. A rule that hides the payment field for this choice lets them send it without paying.', 'easy-form-builder' ),
			'wZeroOptional' => __( 'Every priced field of this form is optional. The form can only be sent with a payment, so a visitor who chooses nothing with a price cannot send it. Mark one of them Required if everyone has to pay.', 'easy-form-builder' ),
			/* translators: QA r9 A4: builder, settings of the older Persia Pay field on a Toman form. %1$s: a choice's price in Toman as visitors see it, %2$s: what ZarinPal takes for it (in Rial, and in Toman in brackets) */
			'wLegacyToman' => __( 'This older field charges rials, a tenth of the Toman price shown: %1$s is charged as %2$s. The new ZarinPal field charges the prices shown.', 'easy-form-builder' ),
			/* translators: QA r9 A4: button under that warning: moves this form to the new ZarinPal field, keeping its Toman prices */
			'wLegacyTomanBtn' => __( 'Switch to the new ZarinPal field', 'easy-form-builder' ),
			/* translators: QA r9 A4: confirmation of that button */
			'wLegacyTomanAsk' => __( 'Switch this form to the new ZarinPal field? Visitors then pay the Toman prices shown, ten times what this field charges now. The saved form is switched and the builder reloads, so save your other changes first. You can move it back in Settings > Payments.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: the gateway's minimum, %3$s: the form's fixed amount */
			'wFixedMin' => __( '%1$s accepts payments from %2$s. The fixed amount of this form is %3$s; visitors can only pay when other choices raise the total.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: the gateway's maximum, %3$s: the donation maximum of the form */
			'wDonMax' => __( '%1$s accepts payments up to %2$s. The largest donation of this form (%3$s) is above it.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: the gateway's minimum, %3$s: the donation minimum of the form */
			'wDonMin' => __( '%1$s accepts payments from %2$s. The smallest donation of this form (%3$s) is below it.', 'easy-form-builder' ),
			/* translators: %1$s: gateway name, %2$s: payment methods, %3$s: the form's currency */
			'wMethodCur' => __( '%1$s: %2$s cannot take %3$s, so it is not offered on this form. Choose other methods or change the currency.', 'easy-form-builder' ),
			'wMultiInfo' => __( 'This form has several payment fields: visitors choose how to pay. Give each one a different gateway.', 'easy-form-builder' ),
			'secAdjust' => __( 'Discount, tax and fees', 'easy-form-builder' ),
			'coupon' => __( 'Show a discount code box', 'easy-form-builder' ),
			'couponHelp' => __( 'Create the codes in Payments → Discount codes. The server checks every code.', 'easy-form-builder' ),
			'couponOpen' => __( 'Open discount codes', 'easy-form-builder' ),
			'couponPro' => __( 'Discount codes are part of Pro.', 'easy-form-builder' ),
			'taxRate' => __( 'Tax rate (%)', 'easy-form-builder' ),
			/* translators: label of a choice: whether the form's prices already include the tax */
			'taxMode' => __( 'The prices', 'easy-form-builder' ),
			'taxExcl' => __( 'Do not include the tax: it is added', 'easy-form-builder' ),
			'taxIncl' => __( 'Already include the tax: it is only shown', 'easy-form-builder' ),
			'taxLabel' => __( 'Name of the tax', 'easy-form-builder' ),
			/* translators: default name of the tax line in the payment summary */
			'taxDefault' => __( 'Tax', 'easy-form-builder' ),
			'feeFixed' => __( 'Fixed fee', 'easy-form-builder' ),
			'feePct' => __( 'Fee (% of the total, up to 20)', 'easy-form-builder' ),
			'feeLabel' => __( 'Name of the fee', 'easy-form-builder' ),
			/* translators: default name of the fee line in the payment summary */
			'feeDefault' => __( 'Fee', 'easy-form-builder' ),
			'adjHelp' => __( 'Order: the discount comes off the items, the tax is worked out on what is left, and the fee is added last (it is not taxed). The summary, the server and the gateway show the same total.', 'easy-form-builder' ),
			'feeEu' => __( 'In the EU and the UK a fee for paying by consumer card is not allowed. Use a fee only where your local rules allow it.', 'easy-form-builder' ),
			'secReceipt' => __( 'Receipt', 'easy-form-builder' ),
			'receipt' => __( 'E-mail a receipt when the payment is made', 'easy-form-builder' ),
			'receiptHelp' => __( 'It goes to the e-mail field chosen for the confirmation e-mail, or else to the payer\'s e-mail, with a link to a printable receipt.', 'easy-form-builder' ),
			'receiptSub' => __( 'Subject', 'easy-form-builder' ),
			'receiptSubDef' => class_exists( __NAMESPACE__ . '\\Receipt' ) ? Receipt::default_subject() : '',
			'receiptMsg' => __( 'Message', 'easy-form-builder' ),
			'receiptMsgDef' => class_exists( __NAMESPACE__ . '\\Receipt' ) ? Receipt::default_message() : '',
			/* translators: followed by a list of tags such as {payment_amount} */
			'receiptTags' => __( 'Tags you can use:', 'easy-form-builder' ),
			'wMultiple' => __( 'This form has more than one payment field. A form can take one payment: remove the others.', 'easy-form-builder' ),
			// One-time or recurring.
			'secRecur'   => __( 'One-time or recurring', 'easy-form-builder' ),
			'recurType'  => __( 'Payment type', 'easy-form-builder' ),
			'recurOnce'  => __( 'One-time payment', 'easy-form-builder' ),
			'recurDay'   => __( 'Every day', 'easy-form-builder' ),
			'recurWeek'  => __( 'Every week', 'easy-form-builder' ),
			'recurMonth' => __( 'Every month', 'easy-form-builder' ),
			'recurYear'  => __( 'Every year', 'easy-form-builder' ),
			'recurNa'    => __( 'not available', 'easy-form-builder' ),
			'recurPro'   => __( 'Recurring payments (subscriptions) are part of Pro.', 'easy-form-builder' ),
			/* translators: %s: gateway name */
			'recurNone'  => __( '%s cannot take recurring payments. Choose a gateway that supports subscriptions to offer them.', 'easy-form-builder' ),
			'recurCount' => __( 'Number of payments (empty = until canceled)', 'easy-form-builder' ),
			/* translators: %s: gateway name */
			'recurCountEfb' => __( '%s cannot end a subscription by itself after a set number of payments, so this subscription runs until it is canceled.', 'easy-form-builder' ),
			'recurTrial' => __( 'Free trial (days)', 'easy-form-builder' ),
			'recurSetup' => __( 'Setup fee (paid once, with the first payment)', 'easy-form-builder' ),
			'recurCoupon' => __( 'A discount code applies to', 'easy-form-builder' ),
			'recurCpnFirst' => __( 'The first payment only', 'easy-form-builder' ),
			'recurCpnAll' => __( 'Every payment', 'easy-form-builder' ),
			'recurHelp'  => __( 'The tax is added to every payment; a fee is charged with the first payment only. The visitor sees what is paid today and what each renewal costs. Renewals and cancellations are listed in Payments.', 'easy-form-builder' ),
			'wRecurPlan' => Registry::warning_text( array( 'code' => 'pay_recurring_plan', 'gateway' => '' ), array( 'label' => '' ) ),
			'wRecur'     => self::recurring_warning_texts(),
			/* translators: %s: the form's type (e.g. survey) */
			'wFormType' => __( 'A payment field only works in a payment form. This form is a "%s" form: create a payment form or remove the payment field.', 'easy-form-builder' ),
		);
	}

	/** The recurring warnings by reason, with %s for the gateway's name (the builder fills it in). */
	private static function recurring_warning_texts() {
		$out = array();
		foreach ( array( 'recurring_unsupported', 'recurring_interval', 'recurring_trial', 'recurring_setup_fee', 'recurring_coupon_every', 'recurring_count', 'recurring_count_efb', 'recurring_zero_first' ) as $why ) {
			$out[ $why ] = Registry::recurring_text( '%s', array( 'why' => $why ) );
		}
		return $out;
	}

	/** efb_var.pay on the builder screens: every gateway, without any secret. */
	public static function builder_vars() {
		$g = array();
		foreach ( Registry::slugs() as $slug ) $g[ $slug ] = Registry::public_info( $slug );
		return array(
			'gateways' => $g,
			// P2 review B16: every gateway field type, the catalogue's too (an add-on that is off), for "My fields".
			'field_types' => array_values( array_unique( array_merge( Registry::slugs(), array_values( Registry::addons() ) ) ) ),
			'plan_ok'  => Service::plan_ok(),
			'mobile'   => self::mobile_ok(),
			'settings' => admin_url( 'admin.php?page=Emsfb_payments&tab=gateways' ),
			'text'     => self::default_texts( '%s' ),
			'labels'   => self::builder_labels(),
			'locale'   => self::locale(),
			'site_local' => Service::site_is_local(),
			'multi'    => Service::multi_ok(),
			'coupons'  => class_exists( __NAMESPACE__ . '\Coupons' ) && Coupons::plan_ok(),
			'coupons_url' => admin_url( 'admin.php?page=Emsfb_payments&tab=coupons' ),
			'receipt_tags' => class_exists( __NAMESPACE__ . '\Receipt' ) ? Receipt::TAGS : array(),
			'recurring_plan' => class_exists( __NAMESPACE__ . '\Subscriptions' ) && Subscriptions::plan_ok(),
		);
	}

	/** efb_admin_localize_vars: efb_var.pay (only when a gateway is registered). */
	public static function localize_vars( $vars, $context = '' ) {
		if ( is_array( $vars ) && Registry::all() ) $vars['pay'] = self::builder_vars();
		return $vars;
	}
}

class Routes {

	/**
	 * The ?efb_pay_webhook=<gateway> request as a WP_REST_Request for Service::handle_webhook():
	 * the raw body, the headers, the query parameters (gateways that sign their own webhook address
	 * read them), the form-encoded fields, and the gateway. Same verification as the REST route.
	 */
	public static function fallback_request( $slug, array $get, array $server, $body ) {
		$r = new \WP_REST_Request( 'POST', '/Emsfb/v1/payments/webhook/' . $slug );
		$r->set_body( (string) $body );
		foreach ( $server as $k => $v ) {
			if ( ! is_string( $k ) || ! is_scalar( $v ) ) continue;
			if ( strpos( $k, 'HTTP_' ) === 0 ) $r->set_header( strtolower( substr( $k, 5 ) ), (string) $v );
			elseif ( in_array( $k, array( 'CONTENT_TYPE', 'CONTENT_LENGTH' ), true ) ) $r->set_header( strtolower( $k ), (string) $v );
		}
		$ct = isset( $server['CONTENT_TYPE'] ) ? strtolower( (string) $server['CONTENT_TYPE'] ) : '';
		if ( strpos( $ct, 'application/x-www-form-urlencoded' ) !== false && strlen( (string) $body ) <= 262144 ) {
			$f = array();
			parse_str( (string) $body, $f );
			foreach ( $f as $k => $v ) {
				if ( is_string( $k ) && is_scalar( $v ) ) $r->set_param( $k, (string) $v );
			}
		}
		foreach ( $get as $k => $v ) {
			if ( is_string( $k ) && $k !== 'efb_pay_webhook' && is_scalar( $v ) ) $r->set_param( $k, (string) $v );
		}
		$r->set_param( 'gateway', $slug );
		return $r;
	}

	/** parse_request: answers POST /?efb_pay_webhook=<gateway> with the webhook handler, then stops. */
	public static function fallback_webhook() {
		// phpcs:disable WordPress.Security.NonceVerification -- a provider's webhook; verified by the gateway
		if ( ! isset( $_GET['efb_pay_webhook'] ) || ! is_string( $_GET['efb_pay_webhook'] ) ) return;
		$slug = (string) wp_unslash( $_GET['efb_pay_webhook'] );
		if ( ! preg_match( '/^[a-z][a-z0-9]{1,19}$/', $slug ) || ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '' ) !== 'POST' ) return;
		$body = file_get_contents( 'php://input', false, null, 0, 262145 );
		$res = Service::handle_webhook( self::fallback_request( $slug, wp_unslash( $_GET ), $_SERVER, is_string( $body ) ? $body : '' ) );
		// phpcs:enable
		$code = $res instanceof \WP_REST_Response ? (int) $res->get_status() : 200;
		if ( ! headers_sent() ) {
			status_header( $code );
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Cache-Control: no-store' );
		}
		echo wp_json_encode( $res instanceof \WP_REST_Response ? $res->get_data() : null );
		exit;
	}

	/** Called from _Public's rest_api_init next to efb_register_payment_rest_routes. */
	public static function register( $public ) {
		// Read-only, for the builder and AutoPilot: also without an active gateway add-on (a form may
		// still hold the payment field of an add-on that was switched off).
		register_rest_route( 'Emsfb/v1', 'payments/readiness', array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => array( Readiness::class, 'rest' ),
			'permission_callback' => array( Readiness::class, 'rest_can' ),
		) );
		if ( ! Registry::all() ) return;
		$slug = '(?P<gateway>[a-z][a-z0-9]{1,19})';
		register_rest_route( 'Emsfb/v1', 'payments/create', array(
			'methods'             => 'POST',
			'callback'            => array( $public, 'payment_create_api_efb' ),
			'permission_callback' => array( $public, 'check_nonce_permission_efb' ),
		) );
		// The amount for the review page (the same checks as create, nothing stored or charged).
		register_rest_route( 'Emsfb/v1', 'payments/quote', array(
			'methods'             => 'POST',
			'callback'            => array( $public, 'payment_quote_api_efb' ),
			'permission_callback' => array( $public, 'check_nonce_permission_efb' ),
		) );
		register_rest_route( 'Emsfb/v1', 'payments/webhook/' . $slug, array(
			'methods'             => 'POST',
			'callback'            => array( Service::class, 'handle_webhook' ),
			'permission_callback' => '__return_true', // verified inside the gateway (signature, token or refetch)
		) );
		register_rest_route( 'Emsfb/v1', 'payments/return/' . $slug, array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => array( Service::class, 'handle_return' ),
			'permission_callback' => '__return_true', // the HMAC signature s is checked in the handler
		) );
		register_rest_route( 'Emsfb/v1', 'payments/status', array(
			'methods'             => 'GET',
			'callback'            => array( Service::class, 'handle_status' ),
			'permission_callback' => '__return_true', // the HMAC signature s is checked in the handler
		) );
		register_rest_route( 'Emsfb/v1', 'payments/retry', array(
			'methods'             => 'POST',
			'callback'            => array( Service::class, 'handle_retry' ),
			'permission_callback' => array( $public, 'check_nonce_permission_efb' ),
		) );
		register_rest_route( 'Emsfb/v1', 'payments/poll', array(
			'methods'             => 'POST',
			'callback'            => array( Service::class, 'handle_poll' ),
			'permission_callback' => array( $public, 'check_nonce_permission_efb' ),
		) );
		// PAY00 phase 2: what a discount code gives (§8.7), and the printable receipt (§12.2).
		register_rest_route( 'Emsfb/v1', 'payments/coupon', array(
			'methods'             => 'POST',
			'callback'            => array( Coupons::class, 'rest' ),
			'permission_callback' => array( $public, 'check_nonce_permission_efb' ),
		) );
		register_rest_route( 'Emsfb/v1', 'payments/receipt', array(
			'methods'             => 'GET',
			'callback'            => array( Receipt::class, 'rest' ),
			'permission_callback' => '__return_true', // the HMAC signature s is checked in the handler
		) );
		// The payer's subscription page (status, payments, cancel), linked from the receipt.
		register_rest_route( 'Emsfb/v1', 'payments/subscription', array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => array( Subscriptions::class, 'rest' ),
			'permission_callback' => '__return_true', // the HMAC signature s is checked in the handler
		) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'pay_extras' ), 10, 3 );
	}

	/**
	 * payments/create and payments/quote: the phase-2 parts of the request's pay object (coupon_code) for
	 * Service, read here so the submit handler stays as it is. Only shapes are checked; Service checks the rest.
	 */
	public static function pay_extras( $response, $handler, $request ) {
		if ( $request instanceof \WP_REST_Request && preg_match( '#^/Emsfb/v1/payments/(create|quote)$#', (string) $request->get_route() ) ) {
			$j = $request->get_json_params();
			$pay = is_array( $j ) && isset( $j['pay'] ) && is_array( $j['pay'] ) ? $j['pay'] : array();
			Service::$request_coupon = isset( $pay['coupon_code'] ) ? Coupons::code( $pay['coupon_code'] ) : '';
			Service::$request_prev = isset( $pay['prev'] ) && is_array( $pay['prev'] ) ? $pay['prev'] : null;
		}
		return $response;
	}
}
