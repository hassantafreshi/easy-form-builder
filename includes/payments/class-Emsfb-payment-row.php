<?php
/**
 * QA r20 M1: the money of one stored payment row (type "payment" inside an entry), read the same way everywhere it is
 * shown (e-mail, entry, exports, portal). Stored rows are never changed.
 *
 * The rows an entry can hold:
 *  - Stripe / PayPal: paymentAmount, total, paymentcurrency (Stripe in lower case) and value "25.50 USD";
 *  - the older Persia Pay field: total and paymentcurrency IRR (it always charges rials, on a Toman form too);
 *  - a gateway of the payment framework: pay_uid, paymentAmount ("12.50", in the gateway's own decimals), paymentcurrency;
 *  - older rows with fewer keys. A row with only a total is Persia Pay's: every other gateway also wrote the amount.
 *
 * Twin for the viewer: efbPayRowMoneyEfb() in includes/admin/assets/js/response-viewer-efb.js.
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

	/** '25.50', 25.5, '۱۲۵۰۰۰', '125,000' → a plain decimal string; anything that is not an amount → null. */
	private static function decimal( $v ) {
		if ( is_float( $v ) ) return is_finite( $v ) ? rtrim( rtrim( sprintf( '%.10F', $v ), '0' ), '.' ) : null;
		if ( ! is_int( $v ) && ! is_string( $v ) ) return null;
		$s = trim( (string) $v );
		if ( class_exists( __NAMESPACE__ . '\\Payments\\Money' ) ) $s = Payments\Money::latin_digits( $s );
		if ( preg_match( '/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s ) ) $s = str_replace( ',', '', $s );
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

	/** text(), or the word for an amount the row does not hold. */
	public static function label( $row, $locale = '' ) {
		$t = self::text( $row, $locale );
		return $t !== '' ? $t : __( 'Unknown', 'easy-form-builder' );
	}

	/** For a file or another program: "25.5 USD", '' when the amount is not known. */
	public static function plain( $row ) {
		$m = self::money( $row );
		return $m['amount'] === null ? '' : trim( $m['amount'] . ' ' . $m['currency'] );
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
