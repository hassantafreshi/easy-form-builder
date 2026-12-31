<?php
/**
 * The money of one stored payment row (type "payment" inside an entry), read the same way everywhere it is shown (e-mail,
 * entry, exports, portal). Stored rows are never changed. The rows an entry can hold:
 *  - Stripe / PayPal: paymentAmount, total, paymentcurrency (Stripe in lower case) and value "25.50 USD";
 *  - the older Persia Pay field: total and paymentcurrency IRR (it always charges rials, on a Toman form too);
 *  - the payment framework: pay_uid, paymentAmount ("12.50", in the gateway's own decimals), paymentcurrency;
 *  - older rows with fewer keys. A row with only a total is Persia Pay's.
 *  - an order that cost nothing: status "free", paymentAmount 0, paymentcurrency; no gateway.
 * Twin for the viewer: efbPayRowMoneyEfb() in response-viewer-efb.js.
 */
namespace Emsfb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The formatter of the payment summary and the receipt; core loads it with functions.php.
if ( ! class_exists( __NAMESPACE__ . '\\Payments\\Money' ) && is_readable( __DIR__ . '/class-Emsfb-payment-money.php' ) ) {
	require_once __DIR__ . '/class-Emsfb-payment-money.php';
}

class Payment_Row {

	const LEGACY_RIAL = array( 'persiapay', 'zarinpal' );

	/** Ways to pay as they are written: "id,id=Name"; without a name: the id with a capital. Some gateways keep a card's brand. */
	const METHODS = 'visa|mastercard|maestro|discover|bancontact|klarna|link|sofort|satispay|scalapay|wero|trustly|affirm|alipay|swish|bizum|belfius|multibanco|meeza|tabby|tamara|ideal=iDEAL|paypal=PayPal|applepay,apple_pay=Apple Pay|googlepay,google_pay=Google Pay|amex,american_express=American Express|directdebit,sepa_debit=SEPA Direct Debit|us_bank_account=ACH Direct Debit|banktransfer=Bank transfer|unionpay=UnionPay|jcb=JCB|diners=Diners Club|mada=mada|knet=KNET|benefit=BENEFIT|omannet=OmanNet|stcpay,stc_pay=STC Pay|mybank=MyBank|eps=EPS|blik=BLIK|twint=TWINT|kbc=KBC/CBC|p24,przelewy24=Przelewy24|cashapp=Cash App Pay|afterpay_clearpay=Afterpay / Clearpay|wechat_pay=WeChat Pay|amazon_pay=Amazon Pay|oney_x3_with_fees,oney_x3_without_fees=3x Oney|oney_x4_with_fees,oney_x4_without_fees=4x Oney';

	/** '25.50', 25.5, '۱۲۵۰۰۰', '125,000', '۱۲۵٬۰۰۰', '٢٥٫٥' → a plain decimal string; anything that is not an amount → null. */
	private static function decimal( $v ) {
		$fix = function ( $f ) { return rtrim( rtrim( sprintf( '%.10F', $f ), '0' ), '.' ); };
		if ( is_float( $v ) ) $v = is_finite( $v ) ? $fix( $v ) : null;
		if ( ! is_int( $v ) && ! is_string( $v ) ) return null;
		$s = trim( (string) $v );
		if ( class_exists( __NAMESPACE__ . '\\Payments\\Money' ) ) $s = Payments\Money::latin_digits( $s );
		if ( preg_match( '/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s ) ) $s = str_replace( ',', '', $s );
		if ( preg_match( '/^-?\d{1,15}\.\d{13,}$/', $s ) ) $s = $fix( (float) $s ); // A result kept with all its decimals
		return preg_match( '/^-?\d{1,15}(\.\d{1,12})?$/', $s ) ? $s : null;
	}

	private static function code( $v ) {
		$v = is_string( $v ) ? strtoupper( trim( $v ) ) : '';
		return preg_match( '/^[A-Z]{3}$/', $v ) ? $v : '';
	}

	/** @return array{amount:?string,currency:string,gateway:string} amount null: not known; currency '': not known. */
	public static function money( $row ) {
		$row = is_object( $row ) ? (array) $row : ( is_array( $row ) ? $row : array() );
		$value = isset( $row['value'] ) && ( is_int( $row['value'] ) || is_float( $row['value'] ) || is_string( $row['value'] ) ) ? $row['value'] : null;
		$vcur = '';
		if ( is_string( $value ) && preg_match( '/^\s*(\S+)\s+([A-Za-z]{3})\s*$/', $value, $m ) ) {
			$value = $m[1];
			$vcur = self::code( $m[2] );
		}
		$amount = null;
		foreach ( array( $row['paymentAmount'] ?? null, $row['total'] ?? null, $value ) as $v ) {
			$d = self::decimal( $v );
			if ( $d === null ) continue;
			if ( $amount === null ) $amount = $d;
			if ( (float) $d == 0 ) continue; // a zero beside a real figure is not what was paid
			$amount = $d;
			break;
		}
		$currency = self::code( $row['paymentcurrency'] ?? '' );
		if ( $currency === '' ) $currency = self::code( $row['currency'] ?? '' );
		if ( $currency === '' ) $currency = $vcur;
		$gw = isset( $row['paymentGateway'] ) && is_string( $row['paymentGateway'] ) ? $row['paymentGateway'] : '';
		$new = ! empty( $row['pay_uid'] );
		if ( $currency === '' && ! $new && ( in_array( strtolower( $gw ), self::LEGACY_RIAL, true )
			|| ( in_array( strtolower( $gw ), array( '', 'null' ), true ) && isset( $row['total'] ) && ! isset( $row['paymentAmount'] ) && $value === null ) ) ) {
			$currency = 'IRR';
		}
		return array( 'amount' => $amount, 'currency' => $currency, 'gateway' => $new ? $gw : '' );
	}

	/** The amount as the reader's language writes it ("€12.50"); '' when it is not known (never a zero). */
	public static function text( $row, $locale = '' ) {
		$m = self::money( $row );
		if ( $m['amount'] === null ) return '';
		if ( $locale === '' && function_exists( 'get_locale' ) ) $locale = (string) get_locale();
		if ( $m['currency'] !== '' && class_exists( '\NumberFormatter' ) && class_exists( __NAMESPACE__ . '\\Payments\\Money' ) ) {
			$minor = Payments\Money::from_decimal( $m['amount'], $m['currency'], $m['gateway'] );
			if ( $minor !== null ) return Payments\Money::format( $minor, $m['currency'], $locale, $m['gateway'] );
		}
		if ( $m['currency'] !== '' && $m['currency'] !== 'IRT' && class_exists( __NAMESPACE__ . '\\Formbuilder' ) ) return Formbuilder::formatPrice_efb( $m['amount'], $m['currency'] );
		$n = max( 0, strlen( (string) strrchr( $m['amount'], '.' ) ) - 1 );
		$num = function_exists( 'number_format_i18n' ) ? number_format_i18n( (float) $m['amount'], $n ) : $m['amount'];
		if ( $m['currency'] === '' && class_exists( '\NumberFormatter' ) ) { // no currency kept: the number alone, in the page's digits
			$num_sys = preg_match( '/^(ar|ary|arq|arz)([-_]|$)/i', $locale ) ? 'arab' : ( preg_match( '/^(fa|ckb|ps|ur)([-_]|$)/i', $locale ) ? 'arabext' : 'latn' );
			$f = new \NumberFormatter( ( $locale !== '' ? $locale : 'en_US' ) . '@numbers=' . $num_sys, \NumberFormatter::DECIMAL );
			$f->setAttribute( \NumberFormatter::FRACTION_DIGITS, $n );
			$out = $f->format( (float) $m['amount'] );
			if ( is_string( $out ) && $out !== '' ) $num = $out;
		}
		return trim( $num . ' ' . $m['currency'] );
	}

	/** An order that cost nothing (Payments\Service::free()): there was no payment. */
	public static function is_free( $row ) {
		$row = (array) $row;
		return ( $row['type'] ?? '' ) === 'payment' && ( $row['status'] ?? '' ) === 'free';
	}

	/** text(), or the word for an amount the row does not hold; an order that cost nothing says so, with the code that covered it. */
	public static function label( $row, $locale = '' ) {
		$t = self::text( $row, $locale );
		if ( self::is_free( $row ) ) return implode( ' · ', array_filter( array( $t, self::map()['s']['free'], ( (array) $row )['pay_coupon'] ?? '' ), 'strlen' ) );
		return $t !== '' ? $t : __( 'Unknown', 'easy-form-builder' );
	}

	/** For a file or another program: "25.5 USD", '' when the amount is not known. */
	public static function plain( $row ) {
		$m = self::money( $row );
		return $m['amount'] === null ? '' : trim( $m['amount'] . ' ' . $m['currency'] );
	}

	/**
	 * The names a reader sees in the box of a gateway row (pay_uid): g gateways and m their methods as the
	 * add-on calls them (an add-on that is off: its name in the add-on list; m['']: common methods), s the statuses in the page's language
	 * with the words of the Payments list ("Paid": the pack's "Success payment" until it has it), t and p the box's
	 * labels. The viewer gets it as efb_pay_names_efb (payments-efb.php); its twin of names(): efbPayRowNamesEfb().
	 */
	public static function names_map() {
		$g = array();
		$m = array();
		if ( class_exists( __NAMESPACE__ . '\\Payments\\Readiness' ) ) {
			foreach ( Payments\Readiness::catalogue_types() as $t ) $g[ $t ] = (string) Payments\Readiness::addon_name( $t );
			foreach ( Payments\Registry::all() as $slug => $gw ) {
				$list = array();
				try {
					$g[ $slug ] = (string) $gw->label();
					foreach ( array( 'method_labels', 'method_names' ) as $f ) if ( ! $list && method_exists( $gw, $f ) && is_callable( array( $gw, $f ) ) ) $list = (array) $gw->$f(); // also the methods that are not offered now
				} catch ( \Throwable $e ) {}
				try {
					foreach ( Payments\Registry::normalize_methods( $gw->methods( Payments\Settings::load( $slug ) ) ) as $x ) $list[ $x[0] ] = $x[1];
				} catch ( \Throwable $e ) {}
				foreach ( $list as $id => $l ) {
					if ( $id !== 'all' && is_string( $l ) && $l !== '' && preg_match( '/^[a-z0-9_]{1,30}$/', (string) $id ) ) $m[ $slug ][ $id ] = $l;
				}
			}
		}
		// '': common methods, for a gateway that does not name the one an entry keeps (Stripe's "card", an account that is not connected any more).
		/* translators: a way to pay: a credit or debit card. */
		$card = __( 'Card', 'easy-form-builder' );
		$m[''] = array( 'card' => $card, 'creditcard' => $card, 'credit_card' => $card, 'promptpay' => 'PromptPay' );
		foreach ( explode( '|', self::METHODS ) as $x ) {
			$x = explode( '=', $x );
			foreach ( explode( ',', $x[0] ) as $id ) $m[''][ $id ] = $x[1] ?? ucfirst( $id );
		}
		$s = array();
		foreach ( array( 'created' => __( 'Created', 'easy-form-builder' ), 'pending' => __( 'Pending', 'easy-form-builder' ), 'authorized' => __( 'Authorized', 'easy-form-builder' ), 'paid' => __( 'Paid', 'easy-form-builder' ),
			'failed' => __( 'Failed', 'easy-form-builder' ), 'canceled' => __( 'Canceled', 'easy-form-builder' ), 'expired' => __( 'Expired', 'easy-form-builder' ), 'refunded' => __( 'Refunded', 'easy-form-builder' ),
			'partially_refunded' => __( 'Partially refunded', 'easy-form-builder' ) ) as $k => $v ) $s[ $k ] = html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' );
		$s['free'] = __( 'Nothing to pay', 'easy-form-builder' );
		if ( function_exists( 'emsfb_phrase_or_existing_efb' ) ) {
			$s['free'] = emsfb_phrase_or_existing_efb( $s['free'], 'Nothing to pay', array( array( __( 'Free', 'easy-form-builder' ), 'Free' ) ), '%s' );
			$s['paid'] = emsfb_phrase_or_existing_efb( $s['paid'], 'Paid', array( array( __( 'Success payment', 'easy-form-builder' ), 'Success payment' ) ), '%s' );
			if ( function_exists( 'emsfb_wp_phrase_efb' ) ) $s['pending'] = emsfb_phrase_or_existing_efb( $s['pending'], 'Pending', array( self::pending_word() ), '%s' );
		}
		return array( 'g' => $g, 'm' => $m, 's' => $s, 't' => __( 'Status', 'easy-form-builder' ), 'p' => __( 'Payment Gateway', 'easy-form-builder' ) );
	}

	/**
	 * WordPress' word for "Pending". In some languages it has only the one for a post ("awaiting review", the same as
	 * "Pending Review"): then its "Waiting for confirmation", from its admin pack (a visitor's page has not loaded that).
	 */
	private static function pending_word() {
		$w = emsfb_wp_phrase_efb( 'Pending' );
		if ( $w[0] !== emsfb_wp_phrase_efb( 'Pending Review' )[0] ) return $w;
		$w = array( $e = 'Waiting for confirmation', $e );
		if ( defined( 'WP_LANG_DIR' ) && load_textdomain( 'efb-wp-admin', WP_LANG_DIR . '/admin-' . determine_locale() . '.mo' ) ) {
			$w[0] = (string) get_translations_for_domain( 'efb-wp-admin' )->translate( $e );
			unload_textdomain( 'efb-wp-admin' );
		}
		return $w;
	}

	/** names_map() of this request, once per language. */
	private static function map() {
		static $c = array();
		$l = function_exists( 'determine_locale' ) ? determine_locale() : '';
		return $c[ $l ] = $c[ $l ] ?? self::names_map();
	}

	/** The name of a payment method for the Payments screens; '' for "all", the choice on the form of a payment not made yet. */
	public static function method( $gw, $me ) {
		$n = self::map();
		return in_array( $me, array( 'all', 'any' ), true ) ? '' : (string) ( $n['m'][ $gw ][ $me ] ?? $n['m'][''][ $me ] ?? $me );
	}

	/** The names of one row as text: array( gateway, method, status ); what $map (names_map()) does not name stays as stored. */
	public static function names( $row, $map = null ) {
		$row = is_object( $row ) ? (array) $row : ( is_array( $row ) ? $row : array() );
		$n = is_array( $map ) ? $map : self::map();
		$v = function ( $k ) use ( $row ) { return isset( $row[ $k ] ) && is_string( $row[ $k ] ) ? $row[ $k ] : ''; };
		$of = function ( $list, $k ) { return is_array( $list ) && isset( $list[ $k ] ) && is_string( $list[ $k ] ) && $list[ $k ] !== '' ? $list[ $k ] : $k; };
		$gw = $v( 'paymentGateway' );
		$g = $of( $n['g'] ?? null, $gw );
		$me = $v( 'method' );
		$m = $of( $n['m'][ $gw ] ?? null, $me );
		if ( $m === $me ) $m = $of( $n['m'][''] ?? null, $me );
		if ( $me === 'all' || $me === 'any' || strtolower( $m ) === strtolower( $g ) || ( $me !== '' && strpos( $gw, strtolower( $me ) ) === 0 ) ) $m = ''; // "PayPal · paypal"
		return array( 'gateway' => $g, 'method' => $m, 'status' => $of( $n['s'] ?? null, $v( 'status' ) ) );
	}

	/** The currency an entry was paid in: the prices beside its payment row are in it. '' when there is none. */
	public static function currency_of( $rows ) {
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ! is_array( $r ) || ( $r['type'] ?? '' ) !== 'payment' ) continue;
			$c = self::money( $r )['currency'];
			if ( $c !== '' ) return $c;
		}
		return '';
	}
}
