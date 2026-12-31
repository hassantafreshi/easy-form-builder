<?php
/**
 * PAY00 §8: the amount a framework gateway charges. Always computed here, from the stored form;
 * a price the browser sends is never read. Pure: no output, no HTTP, errors as codes.
 *
 * Sources of the amount (all in the smallest unit of the form's currency):
 *  - priced choices: payRadio, paySelect, payCheckbox, payMultiselect (price of the saved option);
 *  - price fields (prcfld): a typed amount within the field's Min/Max, or the B7 server result
 *    while a logic rule writes it (Builder_Api::apply_server_prices());
 *  - the payment field itself: a fixed amount (pf_fixed) and/or a donation (pf_amount = donation:
 *    a preset from pf_presets, or any amount in [pf_min, pf_max] when pf_other = 1);
 *  - F04-G: calc fields with calc_as_price (Pro), computed by Calc::price_items() from the answers.
 * Phase 2 (§8.6): a coupon ($ctx['coupon'], already checked by Coupons::check()), then the form's fee and tax
 * (row 0: pay_fee_*, pay_tax_*), all in integer minor units rounded half up; see adjust().
 *
 * The browser has a twin for display only (efbPayCoreEfb.quote() in payment-core-efb.js).
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pricing {

	const PAY_TYPES = array( 'payRadio', 'paySelect', 'payCheckbox', 'payMultiselect', 'prcfld' );

	/**
	 * The calc amounts of a form ({ok, items} / {ok:false, error}), or null when the form has no calc field
	 * used as the amount. Read without the calculation add-on (efb_form_calc_price_fields()); the add-on computes them.
	 */
	public static function computed_items( array $form, array $rows ) {
		if ( function_exists( 'efb_payment_computed_items' ) ) {
			if ( ! efb_form_calc_price_fields( $form ) ) return null;
			return efb_payment_computed_items( $form, $rows );
		}
		// A core without the SPLIT contracts file: the engine in core, as before.
		return class_exists( '\Emsfb\Calc' ) ? \Emsfb\Calc::price_items( $form, $rows ) : null;
	}

	/**
	 * @param array $form  Stored form rows (associative arrays; row 0 = settings).
	 * @param array $rows  Submitted (ideally already validated) rows.
	 * @param array $ctx   field_id (the payment field), gateway (slug), supports (Gateway::supports()),
	 *                     server_prices (bool, default true: run B7), zero (bool: an order that costs nothing is an answer,
	 *                     total 0, unless zero_problem()), skip (ids of fields the form's rules hide).
	 * @return array Quote, or ['ok' => false, 'error' => code, 'field_id' => id?]
	 */
	public static function quote( array $form, array $rows, array $ctx = array() ) {
		$form0 = isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array();
		$currency = Currency::code( isset( $form0['currency'] ) ? $form0['currency'] : '' );
		if ( $currency === '' ) return self::err( 'currency_unsupported' );
		$supports = isset( $ctx['supports'] ) && is_array( $ctx['supports'] ) ? $ctx['supports'] : array();
		if ( ! empty( $supports['currencies'] ) && ! in_array( $currency, array_map( 'strtoupper', (array) $supports['currencies'] ), true ) ) {
			return self::err( 'currency_unsupported' );
		}
		$gateway = isset( $ctx['gateway'] ) ? (string) $ctx['gateway'] : '';

		$rows = array_values( array_filter( $rows, 'is_array' ) );
		if ( ( ! isset( $ctx['server_prices'] ) || $ctx['server_prices'] ) && class_exists( '\Emsfb\Builder_Api' ) ) {
			list( $rows, $error, $ruled ) = \Emsfb\Builder_Api::apply_server_prices( $rows, $form );
			if ( $error !== null ) return self::err( 'price_not_computable', $ruled ? $ruled[0] : '' );
			$ctx['ruled'] = $ruled;
		}

		$fields = array();
		foreach ( $form as $i => $r ) {
			if ( $i > 0 && is_array( $r ) && isset( $r['id_'] ) ) $fields[ (string) $r['id_'] ] = $r;
		}
		$items = array();
		$seen = array();
		$near = ''; // the first field whose price is above 0 but rounds to 0 in this currency
		foreach ( $rows as $row ) {
			$id = isset( $row['id_'] ) && is_scalar( $row['id_'] ) ? (string) $row['id_'] : '';
			if ( $id === '' || ! isset( $fields[ $id ] ) ) continue;
			$field = $fields[ $id ];
			$ftype = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( ! in_array( $ftype, self::PAY_TYPES, true ) ) continue;
			$ob = isset( $row['id_ob'] ) && is_scalar( $row['id_ob'] ) ? (string) $row['id_ob'] : '';
			// The "Other" answer of a priced choice field has no price, whatever the row says (spec §4.4).
			if ( $ob === $id . '_oth' ) continue;
			$key = $id . '|' . ( $ftype === 'payCheckbox' ? $ob : '' );
			if ( isset( $seen[ $key ] ) ) continue;
			$seen[ $key ] = true;
			$label = isset( $field['name'] ) ? (string) $field['name'] : '';
			switch ( $ftype ) {
				case 'payRadio':
				case 'payCheckbox':
					$opt = $ob !== '' && isset( $fields[ $ob ] ) ? $fields[ $ob ] : null;
					if ( ! $opt || ( $opt['type'] ?? '' ) !== 'option' || (string) ( $opt['parent'] ?? '' ) !== $id ) return self::err( 'invalid_selection', $id );
					$minor = self::price_minor( $opt, $currency, $gateway, $near );
					if ( $minor === null ) return self::err( 'invalid_selection', $id );
					$items[] = self::item( $id . ( $ftype === 'payCheckbox' ? '|' . $ob : '' ), $label . ': ' . (string) ( $opt['value'] ?? '' ), $minor, 'option' );
					break;
				case 'paySelect':
					$opt = self::option_by( $fields, $id, $ob, isset( $row['value'] ) ? $row['value'] : null );
					if ( ! $opt ) return self::err( 'invalid_selection', $id );
					$minor = self::price_minor( $opt, $currency, $gateway, $near );
					if ( $minor === null ) return self::err( 'invalid_selection', $id );
					$items[] = self::item( $id, $label . ': ' . (string) ( $opt['value'] ?? '' ), $minor, 'option' );
					break;
				case 'payMultiselect':
					$texts = isset( $row['value'] ) && is_string( $row['value'] ) ? array_filter( explode( '@efb!', $row['value'] ), 'strlen' ) : array();
					$ids = isset( $row['ids'] ) && is_string( $row['ids'] ) ? array_filter( explode( ',', $row['ids'] ), 'strlen' ) : array();
					$picked = array();
					foreach ( $ids as $oid ) {
						if ( isset( $fields[ $oid ] ) && (string) ( $fields[ $oid ]['parent'] ?? '' ) === $id ) $picked[ $oid ] = $fields[ $oid ];
					}
					foreach ( $texts as $txt ) {
						$opt = self::option_by( $fields, $id, '', $txt );
						if ( $opt ) $picked[ (string) $opt['id_'] ] = $opt;
					}
					if ( empty( $picked ) && ( $texts || $ids ) ) return self::err( 'invalid_selection', $id );
					foreach ( $picked as $oid => $opt ) {
						$minor = self::price_minor( $opt, $currency, $gateway, $near );
						if ( $minor === null ) return self::err( 'invalid_selection', $id );
						$items[] = self::item( $id . '|' . $oid, $label . ': ' . (string) ( $opt['value'] ?? '' ), $minor, 'option' );
					}
					break;
				case 'prcfld':
					$v = isset( $row['value'] ) && is_scalar( $row['value'] ) && (string) $row['value'] !== '' ? $row['value'] : ( isset( $row['price'] ) ? $row['price'] : '' );
					if ( $v === '' ) break;
					$minor = self::rounded( $v, $currency, $gateway, $id, $near );
					if ( $minor === null || $minor < 0 ) return self::err( 'invalid_selection', $id );
					$min = isset( $field['milen'] ) && is_numeric( $field['milen'] ) ? Money::from_decimal( (string) $field['milen'], $currency, $gateway ) : null;
					$max = isset( $field['mlen'] ) && is_numeric( $field['mlen'] ) && (float) $field['mlen'] > 0 ? Money::from_decimal( (string) $field['mlen'], $currency, $gateway ) : null;
					if ( ( $min !== null && $minor < $min ) || ( $max !== null && $minor > $max ) ) return self::err( 'pwyw_out_of_range', $id );
					if ( $minor > 0 ) $items[] = self::item( $id, $label, $minor, 'price' );
					break;
			}
		}

		// F04-G (Pro): a calc field used as the amount (calc_as_price): the server's own result from the answers;
		// a calc row or price in the request is never read. A negative amount or a formula that fails is refused.
		// The calculation add-on computes it (efb_payment_computed_items); a form that uses one while no
		// add-on can compute it is refused as a whole (pay_calc_unavailable), never charged without that part.
		$cp = self::computed_items( $form, $rows );
		if ( $cp !== null ) {
			if ( empty( $cp['ok'] ) ) return self::err( $cp['error'], isset( $cp['field_id'] ) ? $cp['field_id'] : '' );
			foreach ( $cp['items'] as $ci ) {
				$minor = self::rounded( $ci['value'], $currency, $gateway, $ci['id'], $near );
				if ( $minor === null || $minor < 0 ) return self::err( 'invalid_selection', $ci['id'] );
				if ( $minor > 0 ) $items[] = self::item( $ci['id'], $ci['label'], $minor, 'calc' );
			}
		}

		// The payment field's own amounts.
		$fid = isset( $ctx['field_id'] ) ? (string) $ctx['field_id'] : '';
		$pf = $fid !== '' && isset( $fields[ $fid ] ) ? $fields[ $fid ] : null;
		if ( $pf ) {
			$fixed = Field::sanitize_key( 'pf_fixed', isset( $pf['pf_fixed'] ) ? $pf['pf_fixed'] : '' );
			if ( $fixed !== '' ) {
				$m = Money::from_decimal( $fixed, $currency, $gateway );
				if ( $m !== null && $m > 0 ) {
					$fl = Field::sanitize_key( 'pf_fixed_label', isset( $pf['pf_fixed_label'] ) ? $pf['pf_fixed_label'] : '' );
					$items[] = self::item( $fid . '|fixed', $fl !== '' ? $fl : (string) ( $pf['name'] ?? '' ), $m, 'fixed' );
				}
			}
			if ( Field::sanitize_key( 'pf_amount', isset( $pf['pf_amount'] ) ? $pf['pf_amount'] : '' ) === 'donation' ) {
				$given = null;
				foreach ( $rows as $row ) {
					if ( isset( $row['id_'] ) && (string) $row['id_'] === $fid && isset( $row['value'] ) && is_scalar( $row['value'] ) && (string) $row['value'] !== '' ) { $given = (string) $row['value']; break; }
				}
				$d = self::donation_minor( $pf, $given, $currency, $gateway );
				if ( is_string( $d ) ) return self::err( $d, $fid );
				if ( $d > 0 ) {
					$dl = Field::sanitize_key( 'pf_t_amount', isset( $pf['pf_t_amount'] ) ? $pf['pf_t_amount'] : '' );
					$items[] = self::item( $fid . '|donation', $dl !== '' ? $dl : (string) ( $pf['name'] ?? '' ), $d, 'donation' );
				}
			}
		}

		$subtotal = 0;
		foreach ( $items as $it ) $subtotal += $it['total_minor'];
		$rec = Field::recurring_of( $form0 );
		if ( $rec !== null ) {
			if ( array_key_exists( 'recurring', $supports ) && $supports['recurring'] !== 'native' ) return self::err( 'recurring_unsupported' );
			return self::recurring_quote( $rec, $items, $subtotal, $currency, $form0, $form, $rows, $ctx, $supports, $gateway );
		}
		$q = array(
			'ok'                  => true,
			'currency'            => $currency,
			'items'               => $items,
			'subtotal_minor'      => $subtotal,
			'discount_minor'      => 0,
			'coupon'              => null,
			'fee_minor'           => 0,
			'tax_minor'           => 0,
			'tax_inclusive_minor' => 0,
			'total_minor'         => $subtotal,
			'recurring'           => null,
		);
		$zero = ! empty( $ctx['zero'] );
		if ( $q['total_minor'] <= 0 && ( $near !== '' || ! $zero ) ) return self::err( 'no_amount', $near );
		// Nothing priced at all: no fee, and a code is neither needed nor used.
		if ( $q['total_minor'] > 0 ) $q = self::adjust( $q, $form0, isset( $ctx['coupon'] ) && is_array( $ctx['coupon'] ) ? $ctx['coupon'] : null, $gateway, array( 'free' => $zero ) );
		if ( empty( $q['ok'] ) ) return $q;
		$min_minor = isset( $supports['min_minor'][ $currency ] ) ? (int) $supports['min_minor'][ $currency ] : null;
		$max_minor = isset( $supports['max_minor'][ $currency ] ) ? (int) $supports['max_minor'][ $currency ] : null;
		if ( $min_minor !== null && $q['total_minor'] > 0 && $q['total_minor'] < $min_minor ) return self::err( 'below_min' ) + array( 'limit_minor' => $min_minor, 'currency' => $currency );
		if ( $max_minor !== null && $q['total_minor'] > $max_minor ) return self::err( 'above_max' ) + array( 'limit_minor' => $max_minor, 'currency' => $currency );
		if ( function_exists( 'apply_filters' ) ) {
			$f = apply_filters( 'efb_payment_quote', $q, $form, $rows, $ctx );
			if ( is_array( $f ) && isset( $f['total_minor'] ) && is_int( $f['total_minor'] ) ) $q = $f;
		}
		if ( $zero && $q['total_minor'] <= 0 ) {
			$bad = $q['total_minor'] < 0 ? array( 'no_amount', '' ) : self::zero_problem( $form, $rows, $ctx, $items, $cp['items'] ?? array() );
			if ( $bad ) return self::err( $bad[0], $bad[1] );
		}
		$q['hash'] = self::hash( $q );
		return $q;
	}

	/** Why a total of 0 is not a free order, array( code, field id ), or null: a price that is not known, an empty required amount, nothing priced. */
	private static function zero_problem( array $form, array $rows, array $ctx, array $items, array $calc = array() ) {
		$on = function ( $f, $k ) { return in_array( $f[ $k ] ?? '', array( true, 1, '1', 'true' ), true ); };
		$pf = (string) ( $ctx['field_id'] ?? '' );
		$rules = array();
		foreach ( (array) ( $form[0]['logic_rules'] ?? array() ) as $ru ) {
			if ( ! is_array( $ru ) || ( array_key_exists( 'enabled', $ru ) && empty( $ru['enabled'] ) ) ) continue;
			foreach ( (array) ( $ru['actions'] ?? array() ) as $a ) if ( is_array( $a ) && in_array( $a['type'] ?? '', array( 'calculate', 'set_value', 'copy_value' ), true ) ) $rules[ (string) ( $a['target'] ?? '' ) ][] = $a['type'] === 'calculate' ? (string) ( $a['value'] ?? '' ) : '';
		}
		$ids = array_column( array_slice( $form, 1 ), null, 'id_' );
		$skip = array_map( 'strval', $ctx['skip'] ?? array() );
		$said = array();
		foreach ( $rows as $r ) if ( is_scalar( $r['id_'] ?? null ) && (string) ( $r['value'] ?? '' ) !== '' ) $said[ (string) $r['id_'] ] = true;
		// The first typed answer a formula reads that is not there, '' when it has them all (a choice may be left out).
		$open = function ( $src, $deep = 0 ) use ( &$open, $ids, $skip, $said ) {
			preg_match_all( '/\{(?:field:)?([\w-]+)(?:\.([\w-]+))?/', $src, $m, PREG_SET_ORDER );
			foreach ( $m as $t ) {
				$x = $t[1];
				// A field in the rows of a repeater, which has at least one row; the group may be hidden.
				if ( isset( $t[2], $ids[ $t[2] ] ) && ( $ids[ $x ]['type'] ?? '' ) === 'repeater' && ! in_array( $x, $skip, true ) && (string) ( $ids[ $x ]['min_rows'] ?? '1' ) !== '0' ) $x = $t[2];
				$ty = $ids[ $x ]['type'] ?? '';
				if ( $ty === 'calc' && $deep < 9 ) $x = $open( (string) ( $ids[ $x ]['formula'] ?? '' ), $deep + 1 );
				elseif ( $ty === '' || isset( $said[ $x ] ) || in_array( $x, $skip, true ) || preg_match( '/^(repeater|switch|yesNo|(pay|img|chl)?(radio|checkbox|select|multiselect))$/i', $ty ) ) $x = '';
				if ( $x !== '' ) return $x;
			}
			return '';
		};
		$any = false;
		foreach ( $form as $i => $f ) {
			if ( $i < 1 || ! is_array( $f ) || ! isset( $f['id_'], $f['type'] ) || ! is_scalar( $f['id_'] ) ) continue;
			$id = (string) $f['id_'];
			$ty = $f['type'];
			if ( $id === $pf && Field::sanitize_key( 'pf_amount', $f['pf_amount'] ?? '' ) === 'donation' ) {
				if ( ! in_array( 'donation', array_column( $items, 'kind' ), true ) ) return array( 'no_amount', $id );
				$any = true;
			}
			if ( ! in_array( $ty, self::PAY_TYPES, true ) && ! ( $ty === 'calc' && $on( $f, 'calc_as_price' ) ) ) continue;
			$any = true;
			if ( in_array( $id, $skip, true ) ) continue;
			$ruled = $ty === 'prcfld' && isset( $rules[ $id ] );
			if ( ! empty( $ctx[ $ruled ? 'no_rules' : 'no_calc' ] ) && ( $ruled || $ty === 'calc' ) ) return array( 'price_not_computable', $id );
			$ruled = $ruled && ( ! isset( $ctx['ruled'] ) || in_array( $id, $ctx['ruled'], true ) ); // a rule that does not apply leaves the field as it is
			$no = $ty === 'calc' ? $open( (string) ( $f['formula'] ?? '' ) ) : ( $ruled && isset( $said[ $id ] ) ? $open( implode( ' ', $rules[ $id ] ) ) : '' );
			if ( $no === '' && $ty === 'calc' && ! in_array( $id, array_map( 'strval', array_column( $calc, 'id' ) ), true ) ) $no = $id; // no result ("blank")
			if ( $no !== '' ) return array( 'no_amount', $no );
			if ( $ty === 'calc' ) continue;
			$mine = array_values( array_filter( $rows, function ( $r ) use ( $id ) { return (string) ( $r['id_'] ?? '' ) === $id; } ) );
			$shut = $on( $f, 'disabled' ) || $on( $f, 'hidden' );
			// What the owner put in a field the visitor cannot change is part of every order.
			if ( ! $ruled && ( ( $shut && ! $mine && array_filter( (array) ( $f['value'] ?? '' ) ) ) || ( isset( $mine[1] ) && $ty !== 'payCheckbox' ) ) ) return array( 'invalid_selection', $id );
			if ( $on( $f, 'required' ) && ( $ruled || ! $shut ) ) {
				$v = (string) ( $mine[0]['value'] ?? '' );
				if ( ! $mine || ( $ty === 'prcfld' && ! $ruled && (float) Money::latin_digits( $v !== '' ? $v : (string) ( $mine[0]['price'] ?? '' ) ) <= 0 ) ) return array( 'no_amount', $id );
			}
			$texts = array( '' );
			if ( $ty === 'payMultiselect' ) foreach ( $form as $o ) if ( is_array( $o ) && (string) ( $o['parent'] ?? '' ) === $id ) $texts[] = html_entity_decode( (string) ( $o['value'] ?? '' ), ENT_QUOTES, 'UTF-8' );
			// "Other", or a text that is not in the list: no price is known for it.
			foreach ( $mine as $r ) {
				if ( ( $r['id_ob'] ?? '' ) === $id . '_oth' || ( isset( $texts[1] ) && array_diff( array_map( function ( $x ) { return html_entity_decode( $x, ENT_QUOTES, 'UTF-8' ); }, explode( '@efb!', (string) ( $r['value'] ?? '' ) ) ), $texts ) ) ) return array( 'invalid_selection', $id );
			}
		}
		return $any ? null : array( 'no_amount', '' );
	}

	/** The form without the framework's fee, tax, code and recurring settings: the older gateway fields do not know them. */
	public static function plain_form( array $form ) {
		$form[0] = array( 'paymentmethod' => 'charge' ) + array_filter( isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array(), function ( $k ) { return strpos( (string) $k, 'pay_' ) !== 0; }, ARRAY_FILTER_USE_KEY );
		return $form;
	}

	/**
	 * The final submit of an older gateway field: whether $paid (in the form's currency) covers the priced answers sent
	 * with it. The fees, tax and coupons of the framework are not part of those payments. One unit and one percent are
	 * left for the providers' rounding. Answers that cannot be priced count as covered (the add-on priced them before the
	 * payment, and the entry keeps the choices saved then), except an amount its price field does not allow.
	 */
	public static function covers( array $form, array $rows, $paid ) {
		$form = self::plain_form( $form );
		$price = array();
		foreach ( $form as $f ) {
			if ( is_array( $f ) && ( $f['type'] ?? '' ) === 'prcfld' && isset( $f['id_'] ) ) $price[ (string) $f['id_'] ] = null;
		}
		// A price field answered more than once counts with its highest amount.
		foreach ( $rows as $i => $row ) {
			$id = is_array( $row ) && isset( $row['id_'] ) && is_scalar( $row['id_'] ) ? (string) $row['id_'] : '';
			if ( ! array_key_exists( $id, $price ) ) continue;
			if ( $price[ $id ] === null ) { $price[ $id ] = $i; continue; }
			$at = $price[ $id ];
			if ( is_numeric( $row['value'] ?? null ) && (float) $row['value'] > (float) ( $rows[ $at ]['value'] ?? 0 ) ) $rows[ $at ]['value'] = $row['value'];
			unset( $rows[ $i ] );
		}
		$q = self::quote( $form, $rows );
		if ( empty( $q['ok'] ) ) return ! isset( $price[ (string) ( $q['field_id'] ?? '' ) ] );
		$p = Money::from_decimal( $paid, $q['currency'] );
		return $p !== null && $p + 1 + intdiv( $q['subtotal_minor'], 100 ) >= $q['subtotal_minor'];
	}

	/**
	 * P2-PAY-B: the quote of a recurring form. The top-level amounts are the payment of today (the first
	 * period unless there is a trial, plus the setup fee); 'recurring' describes every renewal:
	 *  - renewal = the period's items, the coupon only when pay_recur_coupon = all, the tax; never the fee;
	 *  - today   = (trial ? 0 : the period's items) + setup fee; the coupon on that (first-only mode) or the renewal's
	 *              own discount (every-payment mode); the tax on it; the fee when something is charged today.
	 * Today may be 0 (a trial without setup fee, or a coupon that pays the whole first period): the gateway then
	 * only saves the payment method. A first-only coupon with nothing to reduce today is refused (coupon_trial).
	 */
	private static function recurring_quote( array $rec, array $items, $period, $currency, array $form0, array $form, array $rows, array $ctx, array $supports, $gateway ) {
		if ( $period <= 0 ) return self::err( 'no_amount' );
		$coupon = isset( $ctx['coupon'] ) && is_array( $ctx['coupon'] ) ? $ctx['coupon'] : null;
		$every = $rec['coupon'] === 'all';
		$blank = array( 'ok' => true, 'currency' => $currency, 'discount_minor' => 0, 'coupon' => null, 'fee_minor' => 0, 'tax_minor' => 0,
			'tax_inclusive_minor' => 0, 'recurring' => null );
		$renew = self::adjust( $blank + array( 'items' => $items, 'subtotal_minor' => $period, 'total_minor' => $period ), $form0, $every ? $coupon : null, $gateway, array( 'fee' => false ) );
		if ( empty( $renew['ok'] ) ) return $renew;
		$setup = $rec['setup_fee'] !== '' ? (int) Money::from_decimal( $rec['setup_fee'], $currency, $gateway ) : 0;
		$trial = $rec['trial_days'] > 0;
		$first = $trial ? array() : $items;
		if ( $setup > 0 ) {
			/* translators: P2-PAY-B: the line of a recurring payment's one-time setup fee */
			$first[] = self::item( 'setup', function_exists( '__' ) ? __( 'Setup fee', 'easy-form-builder' ) : 'Setup fee', $setup, 'setup' );
		}
		$base = ( $trial ? 0 : $period ) + $setup;
		if ( $coupon && ! $every && $base <= 0 ) return self::err( 'coupon_trial' );
		$q = $blank + array( 'items' => $first, 'subtotal_minor' => $base, 'total_minor' => $base );
		$opts = array( 'zero_ok' => true );
		if ( $every && $coupon ) $opts['discount'] = $trial ? 0 : (int) $renew['discount_minor'];
		$q = self::adjust( $q, $form0, $coupon, $gateway, $opts );
		if ( empty( $q['ok'] ) ) return $q;
		$q['recurring'] = array(
			'interval'                    => $rec['interval'],
			'count'                       => $rec['count'],
			'trial_days'                  => $rec['trial_days'],
			'coupon_mode'                 => $every ? 'all' : 'first',
			'setup_fee_minor'             => $setup,
			'period_subtotal_minor'       => $period,
			'period_items'                => $items,
			'renewal_minor'               => (int) $renew['total_minor'],
			'renewal_discount_minor'      => (int) $renew['discount_minor'],
			'renewal_tax_minor'           => (int) $renew['tax_minor'],
			'renewal_tax_inclusive_minor' => (int) $renew['tax_inclusive_minor'],
			'first_period_minor'          => $trial ? 0 : (int) $renew['total_minor'],
		);
		$min_minor = isset( $supports['min_minor'][ $currency ] ) ? (int) $supports['min_minor'][ $currency ] : null;
		$max_minor = isset( $supports['max_minor'][ $currency ] ) ? (int) $supports['max_minor'][ $currency ] : null;
		foreach ( array( $q['total_minor'], $renew['total_minor'] ) as $i => $m ) {
			if ( $i === 0 && $m === 0 ) continue;
			if ( $min_minor !== null && $m < $min_minor ) return self::err( 'below_min' ) + array( 'limit_minor' => $min_minor, 'currency' => $currency );
			if ( $max_minor !== null && $m > $max_minor ) return self::err( 'above_max' ) + array( 'limit_minor' => $max_minor, 'currency' => $currency );
		}
		if ( function_exists( 'apply_filters' ) ) {
			$f = apply_filters( 'efb_payment_quote', $q, $form, $rows, $ctx );
			if ( is_array( $f ) && isset( $f['total_minor'] ) && is_int( $f['total_minor'] ) ) $q = $f;
		}
		$q['hash'] = self::hash( $q );
		return $q;
	}

	/**
	 * PAY00 §8.6: discount, fee and tax on a quote with a positive subtotal. Order, the same on every gateway:
	 *  1. discount = the coupon on the subtotal (percent, rounded half up; or a fixed amount), at most the subtotal;
	 *  2. base = subtotal - discount;
	 *  3. tax: exclusive → round(base × rate) is added; inclusive → round(base × rate / (1 + rate)) is the part of
	 *     base that is tax (shown, not added);
	 *  4. fee = fixed + round((base + exclusive tax) × percent), added and not taxed;
	 *  5. total = base + exclusive tax + fee.
	 * $coupon: code, kind (percent|fixed), pct (1/100 of a percent, 1..10000) or amount_minor (in this currency),
	 * min_minor (optional). Twin: adjust() in payment-core-efb.js.
	 */
	public static function adjust( array $q, array $form0, $coupon = null, $gateway = '', array $opts = array() ) {
		$cur = $q['currency'];
		$sub = (int) $q['subtotal_minor'];
		$discount = 0;
		// $opts fee (false: no fee, a renewal), discount (the coupon's amount already known: every-payment
		// mode on the first payment), zero_ok (a recurring first payment may be 0; then no fee either),
		// free (a code that covers everything is an answer: the total is 0).
		if ( is_array( $coupon ) && isset( $coupon['code'] ) && isset( $opts['discount'] ) ) {
			$discount = min( max( 0, (int) $opts['discount'] ), $sub );
			$q['coupon'] = array( 'code' => (string) $coupon['code'], 'kind' => ( $coupon['kind'] ?? '' ) === 'fixed' ? 'fixed' : 'percent' );
			if ( $q['coupon']['kind'] === 'percent' ) $q['coupon']['pct'] = (int) $coupon['pct'];
		} elseif ( is_array( $coupon ) && isset( $coupon['code'] ) ) {
			// A coupon's amounts are kept at the currency's own exponent; a gateway may count it with another (BUGS-FOUND 214).
			$min = isset( $coupon['min_minor'] ) ? self::rescale( (int) $coupon['min_minor'], $cur, $gateway ) : 0;
			if ( $min > 0 && $sub < $min ) return self::err( 'coupon_min_total' ) + array( 'limit_minor' => $min, 'currency' => $cur );
			if ( ( $coupon['kind'] ?? '' ) === 'fixed' ) {
				$discount = max( 0, self::rescale( (int) ( $coupon['amount_minor'] ?? 0 ), $cur, $gateway ) );
			} else {
				$discount = self::part( $sub, max( 0, min( 10000, (int) ( $coupon['pct'] ?? 0 ) ) ), 10000 );
			}
			$discount = min( $discount, $sub );
			$q['coupon'] = array( 'code' => (string) $coupon['code'], 'kind' => ( $coupon['kind'] ?? '' ) === 'fixed' ? 'fixed' : 'percent' );
			if ( $q['coupon']['kind'] === 'percent' ) $q['coupon']['pct'] = (int) $coupon['pct'];
		}
		// Discount, added tax and fee in the gateway's chargeable step (whole units for a gateway that
		// takes that currency without decimals), so a whole price stays chargeable. 1 = every minor unit (no change).
		$step = Currency::step( $cur, $gateway );
		$discount = min( self::snap( $discount, $step ), $sub );
		$base = $sub - $discount;
		$rate = Field::scaled( Field::sanitize_key( 'pay_tax_rate', $form0['pay_tax_rate'] ?? '' ), 3 );
		$incl = Field::sanitize_key( 'pay_tax_mode', $form0['pay_tax_mode'] ?? '' ) === 'inclusive';
		$tax = 0; $tax_in = 0;
		if ( $rate ) {
			if ( $incl ) $tax_in = self::part( $base, $rate, 100000 + $rate );
			else $tax = self::snap( self::part( $base, $rate, 100000 ), $step );
			$q['tax_rate'] = Field::sanitize_key( 'pay_tax_rate', $form0['pay_tax_rate'] );
			$q['tax_mode'] = $incl ? 'inclusive' : 'exclusive';
			$q['tax_label'] = Field::sanitize_key( 'pay_tax_label', $form0['pay_tax_label'] ?? '' );
		}
		$fee = 0;
		$ff = Field::sanitize_key( 'pay_fee_fixed', $form0['pay_fee_fixed'] ?? '' );
		$fp = Field::scaled( Field::sanitize_key( 'pay_fee_pct', $form0['pay_fee_pct'] ?? '' ), 2 );
		if ( isset( $opts['fee'] ) && ! $opts['fee'] || ! empty( $opts['zero_ok'] ) && $base + $tax <= 0 ) { $ff = ''; $fp = 0; }
		if ( $ff !== '' ) $fee += (int) Money::from_decimal( $ff, $cur, $gateway );
		if ( $fp ) $fee += self::part( $base + $tax, $fp, 10000 );
		$fee = self::snap( $fee, $step );
		if ( $ff !== '' || $fp ) $q['fee_label'] = Field::sanitize_key( 'pay_fee_label', $form0['pay_fee_label'] ?? '' );
		$q['discount_minor'] = $discount;
		$q['tax_minor'] = $tax;
		$q['tax_inclusive_minor'] = $tax_in;
		$q['fee_minor'] = $fee;
		$q['total_minor'] = $base + $tax + $fee;
		if ( $q['total_minor'] <= 0 && empty( $opts['zero_ok'] ) && ( empty( $opts['free'] ) || $discount <= 0 ) ) return self::err( $discount > 0 ? 'coupon_covers_all' : 'no_amount' );
		return $q;
	}

	/**
	 * P2-PAY-A: the lines of a stored quote for a gateway that takes line items (supports()['line_items']):
	 * items: the priced items (label, qty, unit_minor, total_minor; zero-priced ones left out); item_total_minor,
	 * discount_minor, tax_minor (added tax only; an included tax is already in the items), tax_inclusive_minor,
	 * fee_minor and their labels; flat: the items plus a tax line and a fee line, all positive, for an API without
	 * a discount (null when there is a discount). null when the quote has no items or its parts do not add up to
	 * $total_minor (the gateway then sends the single total).
	 *
	 * @return array|null
	 */
	public static function lines( $quote, $total_minor ) {
		if ( ! is_array( $quote ) || empty( $quote['items'] ) || ! is_array( $quote['items'] ) ) return null;
		$items = array();
		$sum = 0;
		foreach ( $quote['items'] as $it ) {
			if ( ! is_array( $it ) || ! isset( $it['total_minor'] ) || ! is_numeric( $it['total_minor'] ) || (int) $it['total_minor'] < 0 ) return null;
			$m = (int) $it['total_minor'];
			if ( $m === 0 ) continue;
			$qty = isset( $it['qty'] ) && (int) $it['qty'] > 0 ? (int) $it['qty'] : 1;
			$unit = isset( $it['unit_minor'] ) ? (int) $it['unit_minor'] : $m;
			if ( $unit * $qty !== $m ) { $qty = 1; $unit = $m; }
			$label = trim( preg_replace( '/[\x00-\x1F<>]/u', ' ', str_replace( '@efb@dq#', '"', (string) ( $it['label'] ?? '' ) ) ) );
			$items[] = array( 'label' => $label !== '' ? $label : 'Item', 'qty' => $qty, 'unit_minor' => $unit, 'total_minor' => $m );
			$sum += $m;
		}
		if ( ! $items ) return null;
		$n = function ( $k ) use ( $quote ) { return isset( $quote[ $k ] ) && is_numeric( $quote[ $k ] ) ? max( 0, (int) $quote[ $k ] ) : 0; };
		$out = array( 'items' => $items, 'item_total_minor' => $sum, 'discount_minor' => $n( 'discount_minor' ), 'tax_minor' => $n( 'tax_minor' ),
			'tax_inclusive_minor' => $n( 'tax_inclusive_minor' ), 'fee_minor' => $n( 'fee_minor' ), 'flat' => null );
		if ( $sum - $out['discount_minor'] + $out['tax_minor'] + $out['fee_minor'] !== (int) $total_minor ) return null;
		$wp = function_exists( '__' );
		/* translators: P2-PAY-A: name of the tax line sent to a payment gateway when the form gives no tax name */
		$tl = isset( $quote['tax_label'] ) && trim( (string) $quote['tax_label'] ) !== '' ? trim( (string) $quote['tax_label'] ) : ( $wp ? __( 'Tax', 'easy-form-builder' ) : 'Tax' );
		if ( isset( $quote['tax_rate'] ) && (string) $quote['tax_rate'] !== '' ) $tl .= ' ' . $quote['tax_rate'] . '%';
		$out['tax_label'] = $tl;
		/* translators: P2-PAY-A: name of the fee line sent to a payment gateway when the form gives no fee name */
		$out['fee_label'] = isset( $quote['fee_label'] ) && trim( (string) $quote['fee_label'] ) !== '' ? trim( (string) $quote['fee_label'] ) : ( $wp ? __( 'Fee', 'easy-form-builder' ) : 'Fee' );
		if ( $out['discount_minor'] === 0 ) {
			$flat = $items;
			if ( $out['tax_minor'] > 0 ) $flat[] = array( 'label' => $tl, 'qty' => 1, 'unit_minor' => $out['tax_minor'], 'total_minor' => $out['tax_minor'] );
			if ( $out['fee_minor'] > 0 ) $flat[] = array( 'label' => $out['fee_label'], 'qty' => 1, 'unit_minor' => $out['fee_minor'], 'total_minor' => $out['fee_minor'] );
			$out['flat'] = $flat;
		}
		return $out;
	}

	/** Minor units at the currency's own exponent → at the gateway's (twin: rescale() in JS). */
	public static function rescale( $m, $cur, $gateway = '' ) {
		if ( (string) $gateway === '' || Currency::exponent( $cur, $gateway ) === Currency::exponent( $cur ) ) return (int) $m;
		$r = Money::from_decimal( Money::to_decimal_string( (int) $m, $cur ), $cur, $gateway );
		return $r === null ? 0 : (int) $r;
	}

	/** $m rounded half up to a multiple of $step (twin: snap() in JS). */
	public static function snap( $m, $step ) {
		$m = (int) $m; $step = (int) $step;
		return $m <= 0 || $step <= 1 ? max( 0, $m ) : intdiv( $m + intdiv( $step, 2 ), $step ) * $step;
	}

	/** round($m × $num / $den) half up, for $m >= 0, without overflow (twin: part() in JS, exact below 2^53). */
	public static function part( $m, $num, $den ) {
		$m = (int) $m; $num = (int) $num; $den = (int) $den;
		if ( $m <= 0 || $num <= 0 || $den <= 0 ) return 0;
		$q = intdiv( $m, $den );
		$r = $m % $den;
		return $q * $num + intdiv( 2 * $r * $num + $den, 2 * $den );
	}

	/** The donation in minor units, or an error code. */
	public static function donation_minor( array $pf, $given, $currency, $gateway = '' ) {
		$presets = array();
		foreach ( Field::presets( isset( $pf['pf_presets'] ) && is_string( $pf['pf_presets'] ) ? $pf['pf_presets'] : '' ) as $p ) {
			$m = Money::from_decimal( $p, $currency, $gateway );
			if ( $m !== null && $m > 0 ) $presets[] = $m;
		}
		$other = Field::sanitize_key( 'pf_other', isset( $pf['pf_other'] ) ? $pf['pf_other'] : '' ) === '1';
		$min_s = Field::sanitize_key( 'pf_min', isset( $pf['pf_min'] ) ? $pf['pf_min'] : '' );
		$max_s = Field::sanitize_key( 'pf_max', isset( $pf['pf_max'] ) ? $pf['pf_max'] : '' );
		$min = $min_s !== '' ? Money::from_decimal( $min_s, $currency, $gateway ) : null;
		$max = $max_s !== '' ? Money::from_decimal( $max_s, $currency, $gateway ) : null;
		if ( $given === null ) {
			$def = Field::sanitize_key( 'pf_default', isset( $pf['pf_default'] ) ? $pf['pf_default'] : '' );
			if ( $def === '' ) return 0;
			$given = $def;
		}
		$m = Money::from_decimal( $given, $currency, $gateway );
		if ( $m === null || $m <= 0 ) return 'pwyw_out_of_range';
		if ( in_array( $m, $presets, true ) ) return $m;
		if ( ! $other && ! empty( $presets ) ) return 'pwyw_out_of_range';
		if ( ( $min !== null && $m < $min ) || ( $max !== null && $m > $max ) ) return 'pwyw_out_of_range';
		return $m;
	}

	private static function option_by( array $fields, $parent, $ob, $text ) {
		if ( $ob !== '' && isset( $fields[ $ob ] ) && (string) ( $fields[ $ob ]['parent'] ?? '' ) === $parent && ( $fields[ $ob ]['type'] ?? '' ) === 'option' ) return $fields[ $ob ];
		if ( ! is_scalar( $text ) ) return null;
		$t = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		foreach ( $fields as $f ) {
			if ( ( $f['type'] ?? '' ) === 'option' && (string) ( $f['parent'] ?? '' ) === $parent && isset( $f['value'] ) && html_entity_decode( (string) $f['value'], ENT_QUOTES, 'UTF-8' ) === $t ) return $f;
		}
		return null;
	}

	private static function price_minor( array $opt, $currency, $gateway, &$near ) {
		if ( ! isset( $opt['price'] ) || ( is_string( $opt['price'] ) && trim( $opt['price'] ) === '' ) ) return 0;
		$m = self::rounded( is_string( $opt['price'] ) ? trim( $opt['price'] ) : $opt['price'], $currency, $gateway, (string) ( $opt['parent'] ?? '' ), $near );
		return $m === null || $m < 0 ? null : $m;
	}

	/** Money::from_decimal(); $near = the first field whose amount is above 0 but too small for the currency (0.001 EUR, 0.4 JPY): 0 is not its price. */
	private static function rounded( $v, $currency, $gateway, $id, &$near ) {
		$m = Money::from_decimal( $v, $currency, $gateway );
		if ( $m === 0 && $near === '' && preg_match( '/[1-9]/', Money::latin_digits( (string) $v ) ) ) $near = $id;
		return $m;
	}

	private static function item( $id, $label, $minor, $kind ) {
		return array( 'id' => (string) $id, 'label' => (string) $label, 'qty' => 1, 'unit_minor' => (int) $minor, 'total_minor' => (int) $minor, 'kind' => $kind );
	}

	private static function err( $code, $field_id = '' ) {
		$e = array( 'ok' => false, 'error' => $code );
		if ( $field_id !== '' ) $e['field_id'] = $field_id;
		return $e;
	}

	/** sha256 of the quote's JSON with sorted keys (stored with the payment, shown to the admin). */
	public static function hash( array $q ) {
		unset( $q['hash'] );
		$sort = function ( $v ) use ( &$sort ) {
			if ( ! is_array( $v ) ) return $v;
			$assoc = array_keys( $v ) !== range( 0, count( $v ) - 1 );
			if ( $assoc ) ksort( $v );
			foreach ( $v as $k => $x ) $v[ $k ] = $sort( $x );
			return $v;
		};
		return hash( 'sha256', (string) json_encode( $sort( $q ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}
}
