<?php
/**
 * PAY00 §8.2: amounts as integers of the smallest ISO 4217 unit, converted from and to decimal
 * strings without floating point. A gateway converts to its own wire format
 * (Gateway::format_amount()); everything inside EFB is minor units.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Currency {

	/** ISO 4217 currencies whose minor unit is not 2. */
	const EXPONENTS = array(
		// 0 decimals
		'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0, 'JPY' => 0, 'KMF' => 0, 'KRW' => 0, 'PYG' => 0,
		'RWF' => 0, 'UGX' => 0, 'UYI' => 0, 'VND' => 0, 'VUV' => 0, 'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
		// 3 decimals
		'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
		// 4 decimals
		'CLF' => 4, 'UYW' => 4,
	);

	/** A 3-letter code (upper case), or '' when it is not one. */
	public static function code( $iso ) {
		$iso = strtoupper( trim( (string) $iso ) );
		return preg_match( '/^[A-Z]{3}$/', $iso ) ? $iso : '';
	}

	/** Digits after the decimal point; filter efb_currency_exponent for a gateway's exception. */
	public static function exponent( $iso, $gateway = '' ) {
		$iso = self::code( $iso );
		$e = isset( self::EXPONENTS[ $iso ] ) ? self::EXPONENTS[ $iso ] : 2;
		if ( function_exists( 'apply_filters' ) ) {
			$f = apply_filters( 'efb_currency_exponent', $e, $iso, (string) $gateway );
			if ( is_int( $f ) && $f >= 0 && $f <= 4 ) $e = $f;
		}
		return $e;
	}

	/**
	 * P2 review R0: the smallest amount, in minor units at exponent($iso, $gateway), the gateway can charge (1 = every
	 * minor unit). A gateway that takes a currency in whole units only (for example HUF, TWD or IDR at some providers) answers
	 * filter efb_currency_charge_exponent with 0, and Pricing::adjust() rounds the discount, tax and fee to that step,
	 * so a whole price stays whole (twin: step() in payment-core-efb.js, from the gateway's "steps").
	 */
	public static function step( $iso, $gateway = '' ) {
		$e = self::exponent( $iso, $gateway );
		if ( (string) $gateway === '' || ! function_exists( 'apply_filters' ) ) return 1;
		$c = apply_filters( 'efb_currency_charge_exponent', $e, self::code( $iso ), (string) $gateway );
		return is_int( $c ) && $c >= 0 && $c < $e ? (int) pow( 10, $e - $c ) : 1;
	}
}

class Money {

	/**
	 * '12.5' (or 12.5) in KWD → 12500. Rounds half up at the currency's exponent.
	 * Accepts a string or number with an optional leading '-', digits and one '.'; Persian and
	 * Arabic digits and a ',' decimal separator are normalized. Anything else → null.
	 *
	 * @return int|null
	 */
	public static function from_decimal( $value, $currency, $gateway = '' ) {
		if ( is_bool( $value ) || $value === null ) return null;
		if ( is_int( $value ) ) {
			$s = (string) $value;
		} elseif ( is_float( $value ) ) {
			if ( ! is_finite( $value ) ) return null;
			$s = rtrim( rtrim( sprintf( '%.10F', $value ), '0' ), '.' );
		} elseif ( is_string( $value ) ) {
			$s = self::latin_digits( trim( $value ) );
			if ( strpos( $s, ',' ) !== false && strpos( $s, '.' ) === false ) $s = str_replace( ',', '.', $s );
		} else {
			return null;
		}
		if ( ! preg_match( '/^(-?)(\d{1,15})(?:\.(\d{0,12}))?$/', $s, $m ) ) {
			if ( preg_match( '/^(-?)\.(\d{1,12})$/', $s, $m2 ) ) { $m = array( $s, $m2[1], '0', $m2[2] ); } else { return null; }
		}
		$neg = $m[1] === '-';
		$int = ltrim( $m[2], '0' );
		$frac = isset( $m[3] ) ? $m[3] : '';
		$e = Currency::exponent( $currency, $gateway );
		$keep = substr( str_pad( $frac, $e, '0' ), 0, $e );
		$next = strlen( $frac ) > $e ? (int) $frac[ $e ] : 0;
		$digits = ( $int === '' ? '0' : $int ) . $keep;
		$n = (int) ltrim( $digits, '0' );
		if ( $next >= 5 ) $n++;
		return $neg ? -$n : $n;
	}

	/** 12500 in KWD → '12.500'; 1250 in EUR → '12.50'; 500 in JPY → '500'. */
	public static function to_decimal_string( $minor, $currency, $gateway = '' ) {
		$minor = (int) $minor;
		$e = Currency::exponent( $currency, $gateway );
		$neg = $minor < 0;
		$s = (string) abs( $minor );
		if ( $e > 0 ) {
			$s = str_pad( $s, $e + 1, '0', STR_PAD_LEFT );
			$s = substr( $s, 0, -$e ) . '.' . substr( $s, -$e );
		}
		return ( $neg ? '-' : '' ) . $s;
	}

	/**
	 * Display text: "€12.50" style, through intl when present, else code + amount. $gateway: the payment's gateway, whose
	 * own exponent (efb_currency_exponent) its amounts are counted in (BUGS-FOUND 214: a gateway that takes IDR without decimals).
	 */
	public static function format( $minor, $currency, $locale = '', $gateway = '' ) {
		$cur = Currency::code( $currency );
		$dec = self::to_decimal_string( $minor, $cur, $gateway );
		if ( class_exists( '\NumberFormatter' ) && $cur !== '' ) {
			$loc = $locale !== '' ? $locale : 'en_US';
			$e = Currency::exponent( $cur, $gateway );
			// QA r6 G1-1 (twin of format() in JS): no decimals for a whole IRR / IRT amount (the stored exponent is
			// unchanged), Persian and Arabic digits named whatever the ICU default, and Toman as its phrase.
			if ( ( $cur === 'IRR' || $cur === 'IRT' ) && abs( (int) $minor ) % (int) pow( 10, $e ) === 0 ) $e = 0;
			$num = preg_match( '/^(ar|ary|arq|arz)([-_@]|$)/i', $loc ) ? 'arab' : ( preg_match( '/^(fa|ckb|ps|ur)([-_@]|$)/i', $loc ) ? 'arabext' : '' );
			$f = new \NumberFormatter( $num !== '' && strpos( $loc, '@' ) === false ? $loc . '@numbers=' . $num : $loc, $cur === 'IRT' ? \NumberFormatter::DECIMAL : \NumberFormatter::CURRENCY );
			// QA r19 U3 (twin of format() in JS): in Arabic the rial reads with its CLDR name, "٤٥٠٬٠٠٠ ريال إيراني"
			// (CLDR's sign "ر.إ." is not one an Arabic reader knows); the amount and its digits are unchanged.
			if ( $cur === 'IRR' && preg_match( '/^ar([-_@]|$)/i', $loc ) ) $f->setPattern( '#,##0 ¤¤¤' );
			$f->setAttribute( \NumberFormatter::FRACTION_DIGITS, $e );
			if ( $cur === 'IRT' ) {
				$out = $f->format( (float) $dec );
				// R7 C6: a negative amount starts with ICU's LRM, which made a translated right-to-left line read left to right:
				// the number is isolated and an RLM opens the line when the phrase is right-to-left.
				/* translators: %s: an amount in Iranian toman */
				$p = function_exists( '__' ) ? __( '%s Toman', 'easy-form-builder' ) : '%s Toman';
				if ( function_exists( 'emsfb_toman_phrase_efb' ) ) $p = emsfb_toman_phrase_efb( $p ); // QA r19 U2: as the runtime's (Payment_Frontend)
				if ( (float) $dec < 0 ) $out = "\u{2068}" . $out . "\u{2069}";
				if ( is_string( $out ) && $out !== '' ) return ( (float) $dec < 0 && preg_match( '/[\x{0590}-\x{08FF}]/u', $p ) ? "\u{200F}" : '' ) . sprintf( $p, $out );
			} else {
				$out = $f->formatCurrency( (float) $dec, $cur );
				if ( is_string( $out ) && $out !== '' ) return self::isolate_sign( $out, $cur, $loc );
			}
		}
		return trim( $dec . ' ' . $cur );
	}

	/** QA3-013: right to left, the currency sign isolated (U+2068 … U+2069) keeps its order ("US$"); twin of isolate() in JS. */
	public static function isolate_sign( $text, $cur, $locale ) {
		if ( ! preg_match( '/^(ar|arq|ary|arz|azb|ckb|dv|fa|haz|he|ku|ps|sd|ug|ur|yi)([-_@]|$)/i', (string) $locale ) || strpos( $text, "\u{2068}" ) !== false ) return $text;
		$g = new \NumberFormatter( preg_replace( '/@.*$/', '', (string) $locale ) . '@currency=' . $cur, \NumberFormatter::CURRENCY );
		$sign = (string) $g->getSymbol( \NumberFormatter::CURRENCY_SYMBOL );
		$at = $sign !== '' ? strpos( $text, $sign ) : false;
		return $at === false ? $text : substr_replace( $text, "\u{2068}" . $sign . "\u{2069}", $at, strlen( $sign ) );
	}

	public static function latin_digits( $s ) {
		return strtr( (string) $s, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			'٫' => '.', '٬' => '',
		) );
	}
}
