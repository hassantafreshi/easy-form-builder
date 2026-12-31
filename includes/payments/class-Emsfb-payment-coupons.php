<?php
/**
 * PAY00 §8.7 (Pro): discount codes of one-time payments.
 *
 * The server is the only judge: payments/coupon tells the browser what a code gives, payments/create checks it again,
 * prices with it (Pricing::adjust()) and holds one use before the payment row exists. A use is counted on paid only:
 *   create            held + 1 (atomic: refused when used + held reached the limit)
 *   paid              used + 1, held - 1
 *   failed / canceled / expired (never paid)   held - 1
 *   refunded (whole)  used - 1
 * Each step runs once per payment (Store::claim_event()), whatever the order or number of webhooks; a late "paid" after
 * an expiry still counts, even over the limit.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Coupons {

	const ERRORS = array( 'coupon_invalid', 'coupon_expired', 'coupon_not_started', 'coupon_used_up', 'coupon_min_total', 'coupon_currency', 'coupon_email_used', 'coupon_email_needed', 'coupon_covers_all', 'coupon_off', 'coupon_open' );

	/** Why the last hold() was refused: the code ran out, or this visitor's address holds its share of it already. */
	public static $refused = 'coupon_used_up';

	/** The visitor's counter the last hold() used, until bind() keeps it with the payment. */
	private static $mine = '';

	public static function register() {
		if ( function_exists( 'add_action' ) ) add_action( 'efb_payment_status_changed', array( __CLASS__, 'on_status' ), 5, 4 );
	}

	public static function table() {
		return Store::table( 'emsfb_coupon_' );
	}

	/** Upper case A-Z 0-9 _ - (Persian/Arabic digits read), 1–40 characters; '' when it is not a code. */
	public static function code( $v ) {
		if ( ! is_scalar( $v ) ) return '';
		$v = strtoupper( Money::latin_digits( trim( (string) $v ) ) );
		return preg_match( '/^[A-Z0-9_-]{1,40}$/', $v ) ? $v : '';
	}

	/** The coupon feature on this form: the form's switch (row 0 pay_coupon) and the Pro plan. */
	public static function enabled( array $form0 ) {
		if ( Field::sanitize_key( 'pay_coupon', isset( $form0['pay_coupon'] ) ? $form0['pay_coupon'] : '' ) !== '1' ) return false;
		return self::plan_ok();
	}

	public static function plan_ok() {
		if ( function_exists( 'efb_plan_at_least_efb' ) ) return (bool) efb_plan_at_least_efb( 'pro' );
		if ( class_exists( '\Emsfb\Builder_Api' ) ) return \Emsfb\Builder_Api::plan_at_least( 'pro' );
		return false;
	}

	/* --- rows */

	public static function find( $code ) {
		global $wpdb;
		$code = self::code( $code );
		if ( $code === '' ) return null;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE code = %s", $code ), ARRAY_A );
		return $r ? self::cast( $r ) : null;
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", (int) $id ), ARRAY_A );
		return $r ? self::cast( $r ) : null;
	}

	/** Every coupon, newest first (the admin list; a site has tens, not thousands). */
	public static function all() {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$rows = $wpdb->get_results( "SELECT * FROM `{$t}` ORDER BY id DESC LIMIT 500", ARRAY_A );
		return array_map( array( __CLASS__, 'cast' ), is_array( $rows ) ? $rows : array() );
	}

	private static function cast( array $r ) {
		foreach ( array( 'id', 'value', 'min_total', 'max_uses', 'used', 'per_email', 'active', 'held' ) as $k ) {
			if ( isset( $r[ $k ] ) ) $r[ $k ] = (int) $r[ $k ];
		}
		$r['held'] = isset( $r['held'] ) ? (int) $r['held'] : 0;
		foreach ( array( 'amounts', 'min_amounts' ) as $k ) {
			$d = isset( $r[ $k ] ) && is_string( $r[ $k ] ) && $r[ $k ] !== '' ? json_decode( $r[ $k ], true ) : array();
			$r[ $k ] = is_array( $d ) ? $d : array();
		}
		// A row stored before DB 1.14 (one currency in value / currency / min_total).
		if ( $r['kind'] === 'fixed' && ! $r['amounts'] && ! empty( $r['currency'] ) ) $r['amounts'] = array( $r['currency'] => (int) $r['value'] );
		if ( ! $r['min_amounts'] && ! empty( $r['min_total'] ) && ! empty( $r['currency'] ) ) $r['min_amounts'] = array( $r['currency'] => (int) $r['min_total'] );
		return $r;
	}

	/**
	 * The admin's input as a row, or ['error' => key] ('amount' with 'at' => 'min_amounts:EUR': the box that is no clear
	 * amount; a code never works without the smallest order its owner typed). In: code, kind (percent|fixed), percent ('12.5'), amounts
	 * {CUR: '10.00'}, min_amounts {CUR: '50'}, starts / ends ('Y-m-d', site time; ends is the last valid day),
	 * max_uses, per_email, forms ('1,4'), active, note.
	 */
	public static function sanitize( array $in ) {
		$code = self::code( isset( $in['code'] ) ? $in['code'] : '' );
		if ( $code === '' ) return array( 'error' => 'code' );
		$kind = isset( $in['kind'] ) && $in['kind'] === 'fixed' ? 'fixed' : 'percent';
		$row = array( 'code' => $code, 'kind' => $kind, 'value' => 0, 'currency' => '', 'min_total' => 0 );
		$at = '';
		$money = function ( $k ) use ( $in, &$at ) {
			$out = array();
			$list = isset( $in[ $k ] ) ? $in[ $k ] : array();
			if ( ! is_array( $list ) ) return $out;
			foreach ( $list as $cur => $v ) {
				$d = Money::typed( $v, $cur );
				if ( $d === '' ) continue;
				$c = Currency::code( $cur );
				if ( $d === null || $c === '' ) { if ( $at === '' ) $at = $k . ':' . $c; continue; }
				$m = Money::from_decimal( $d, $c );
				if ( $m > 0 ) $out[ $c ] = $m;
				if ( count( $out ) >= 20 ) break;
			}
			return $out;
		};
		if ( $kind === 'percent' ) {
			$p = Field::scaled( Money::typed( isset( $in['percent'] ) ? $in['percent'] : '', '' ), 2 );
			if ( ! $p || $p > 10000 ) return array( 'error' => 'percent' );
			$row['value'] = $p;
			$row['amounts'] = '';
		} else {
			$a = $money( 'amounts' );
			if ( $at !== '' ) return array( 'error' => 'amount', 'at' => $at );
			if ( ! $a ) return array( 'error' => 'amounts' );
			$row['amounts'] = wp_json_encode_efb_pay( $a );
			$row['currency'] = (string) key( $a );
			$row['value'] = (int) reset( $a );
		}
		$mins = $money( 'min_amounts' );
		if ( $at !== '' ) return array( 'error' => 'amount', 'at' => $at );
		$row['min_amounts'] = $mins ? wp_json_encode_efb_pay( $mins ) : '';
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		foreach ( array( 'starts' => array( 'starts_at', '00:00:00' ), 'ends' => array( 'ends_at', '23:59:59' ) ) as $k => $spec ) {
			$v = isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? Money::latin_digits( trim( $in[ $k ] ) ) : '';
			$row[ $spec[0] ] = null;
			if ( $v === '' ) continue;
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) || ! checkdate( (int) substr( $v, 5, 2 ), (int) substr( $v, 8, 2 ), (int) substr( $v, 0, 4 ) ) ) return array( 'error' => $k );
			$d = new \DateTime( $v . ' ' . $spec[1], $tz );
			$d->setTimezone( new \DateTimeZone( 'UTC' ) );
			$row[ $spec[0] ] = $d->format( 'Y-m-d H:i:s' );
		}
		if ( $row['starts_at'] && $row['ends_at'] && $row['ends_at'] < $row['starts_at'] ) return array( 'error' => 'ends' );
		$row['max_uses'] = max( 0, min( 1000000, (int) Field::int( isset( $in['max_uses'] ) ? $in['max_uses'] : '0', 0, 1000000 ) ) );
		$row['per_email'] = max( 0, min( 100, (int) Field::int( isset( $in['per_email'] ) ? $in['per_email'] : '0', 0, 100 ) ) );
		$forms = array();
		foreach ( explode( ',', isset( $in['forms'] ) && is_scalar( $in['forms'] ) ? (string) $in['forms'] : '' ) as $f ) {
			$f = (int) trim( $f );
			if ( $f > 0 && ! in_array( $f, $forms, true ) ) $forms[] = $f;
			if ( count( $forms ) >= 60 ) break;
		}
		$row['forms'] = implode( ',', $forms );
		$row['active'] = isset( $in['active'] ) && in_array( $in['active'], array( 1, '1', true ), true ) ? 1 : 0;
		$row['note'] = Field::text( isset( $in['note'] ) ? $in['note'] : '', 190 );
		return $row;
	}

	/** Insert ($id 0) or update; ['ok'=>true,'id'] or ['ok'=>false,'error'=>key] ('exists': the code is taken). */
	public static function save( array $in, $id = 0 ) {
		global $wpdb;
		$row = self::sanitize( $in );
		if ( isset( $row['error'] ) ) return array( 'ok' => false ) + $row;
		$other = self::find( $row['code'] );
		if ( $other && (int) $other['id'] !== (int) $id ) return array( 'ok' => false, 'error' => 'exists' );
		$row['updated_at'] = Store::now();
		if ( $id ) {
			$was = self::get( $id );
			if ( ! $was ) return array( 'ok' => false, 'error' => 'missing' );
			// P2 review R1/R4: payments know a code by its text; once one used it or holds it, the text stays.
			if ( $was['code'] !== $row['code'] && ( (int) $was['used'] > 0 || (int) $was['held'] > 0 ) ) return array( 'ok' => false, 'error' => 'code_used' );
			$ok = $wpdb->update( self::table(), $row, array( 'id' => (int) $id ) );
			return $ok === false ? array( 'ok' => false, 'error' => 'db' ) : array( 'ok' => true, 'id' => (int) $id );
		}
		$row['created_at'] = $row['updated_at'];
		$row['used'] = 0;
		$row['held'] = 0;
		$ok = $wpdb->insert( self::table(), $row );
		return $ok === false || ! $wpdb->insert_id ? array( 'ok' => false, 'error' => 'db' ) : array( 'ok' => true, 'id' => (int) $wpdb->insert_id );
	}

	/** Not while payments that hold it are open (their outcome would be lost, or counted on a new code of that name). */
	public static function delete( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( $c && (int) $c['held'] > 0 ) return false;
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/* --- check */

	/**
	 * Whether a code can be used now on this form in this currency (by this e-mail, when given).
	 * Unknown, switched off and "not for this form" give the same answer (coupon_invalid): a code is not confirmed.
	 *
	 * @return array ['ok'=>true,'coupon'=>(Pricing ctx coupon + id)] or ['ok'=>false,'error'=>code]
	 */
	public static function check( $code, array $form, $form_id, $email = '' ) {
		$form0 = isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array();
		if ( ! self::enabled( $form0 ) ) return self::err( 'coupon_off' );
		$c = self::find( $code );
		if ( ! $c || ! $c['active'] ) return self::err( 'coupon_invalid' );
		if ( $c['forms'] !== '' && ! in_array( (string) (int) $form_id, explode( ',', $c['forms'] ), true ) ) return self::err( 'coupon_invalid' );
		$now = gmdate( 'Y-m-d H:i:s', Store::time() );
		if ( ! empty( $c['starts_at'] ) && $now < $c['starts_at'] ) return self::err( 'coupon_not_started' );
		if ( ! empty( $c['ends_at'] ) && $now > $c['ends_at'] ) return self::err( 'coupon_expired' );
		if ( $c['max_uses'] > 0 && $c['used'] + $c['held'] >= $c['max_uses'] ) return self::err( 'coupon_used_up' );
		$cur = Currency::code( isset( $form0['currency'] ) ? $form0['currency'] : '' );
		$out = array( 'id' => $c['id'], 'code' => $c['code'], 'kind' => $c['kind'] );
		if ( $c['kind'] === 'fixed' ) {
			if ( ! isset( $c['amounts'][ $cur ] ) ) return self::err( 'coupon_currency' );
			$out['amount_minor'] = (int) $c['amounts'][ $cur ];
		} else {
			$out['pct'] = (int) $c['value'];
		}
		if ( isset( $c['min_amounts'][ $cur ] ) ) $out['min_minor'] = (int) $c['min_amounts'][ $cur ];
		if ( $email !== '' && $c['per_email'] > 0 && self::uses_by( $c['code'], $email ) >= $c['per_email'] ) return self::err( 'coupon_email_used' );
		return array( 'ok' => true, 'coupon' => $out, 'per_email' => $c['per_email'] );
	}

	/** Payments of this e-mail with this code that are paid or still on their way. */
	public static function uses_by( $code, $email, $upto_id = 0 ) {
		global $wpdb;
		$t = Store::table( 'emsfb_pmt_' );
		// $upto_id counts only the rows stored up to that payment (the re-check after insert).
		$and = (int) $upto_id > 0 ? $wpdb->prepare( ' AND id <= %d', (int) $upto_id ) : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, $and prepared
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE coupon_code = %s AND LOWER(payer_email) = %s AND status IN ('created','pending','authorized','paid','partially_refunded')", $code, strtolower( trim( (string) $email ) ) ) . $and );
		$e = Store::table( 'emsfb_pmt_evt_' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		return $n + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$e}` WHERE gateway = 'coupon' AND event_key LIKE %s", self::free_key( $code, $email ) . '%' ) );
	}

	/** The event of a use in an order that cost nothing: code and address as a hash (60 characters), then the number of the use (4). */
	private static function free_key( $code, $email ) {
		return substr( hash( 'sha256', 'free|' . $code . '|' . strtolower( trim( (string) $email ) ) ), 0, 60 );
	}

	/**
	 * A code that covers a whole order is used at once: one use, and one of the address' own, each in one step (two orders at
	 * the same moment cannot share the last one). '' or an error code. Given back at the end unless kept() was called.
	 */
	public static function spend( $id, $email = '' ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) return 'coupon_invalid';
		if ( $c['per_email'] > 0 ) {
			if ( $email === '' ) return 'coupon_email_needed';
			$left = $c['per_email'] - self::uses_by( $c['code'], $email );
			for ( $i = 0; $left > 0 && $i < $c['per_email'] && ! self::$spent; $i++ ) {
				$k = self::free_key( $c['code'], $email ) . sprintf( '%04d', $i );
				if ( Store::claim_event( 'coupon', $k, array( 'source' => 'api', 'type' => 'coupon_use', 'note' => $c['code'] ) ) ) self::$spent = array( 0, $k );
			}
			if ( ! self::$spent ) return 'coupon_email_used';
		}
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		if ( (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET used = used + 1 WHERE id = %d AND active = 1 AND (max_uses = 0 OR used + held < max_uses)", (int) $id ) ) !== 1 ) {
			self::kept( false );
			return 'coupon_used_up';
		}
		self::$spent = array( (int) $id, self::$spent ? self::$spent[1] : '' );
		register_shutdown_function( array( __CLASS__, 'kept' ), false );
		return '';
	}

	private static $spent = null;

	/** The entry of spend() is stored ($yes), or was not after all: the use is given back. */
	public static function kept( $yes = true ) {
		global $wpdb;
		$s = self::$spent;
		self::$spent = null;
		if ( $yes || ! $s ) return;
		if ( $s[0] ) self::bump( $s[0], 'used', -1 );
		if ( $s[1] !== '' ) $wpdb->delete( Store::table( 'emsfb_pmt_evt_' ), array( 'gateway' => 'coupon', 'event_key' => $s[1] ) );
	}

	/**
	 * One use held for a payment about to be stored: false when the limit is reached meanwhile (race), or when the unpaid
	 * payments started from this visitor's address hold their share already (a quarter of the uses, at least 2, never all).
	 */
	public static function hold( $id ) {
		global $wpdb;
		$t = self::table();
		self::$refused = 'coupon_used_up';
		self::$mine = '';
		$max = (int) ( self::get( $id )['max_uses'] ?? 0 );
		if ( $max > 1 && class_exists( '\Emsfb\Rate_Limit' ) && class_exists( '\Emsfb\Privacy' ) && \Emsfb\Rate_Limit::ready() ) {
			$b = \Emsfb\Rate_Limit::bucket( 'cph', (int) $id . '|' . \Emsfb\Privacy::limit_addr( \Emsfb\Privacy::client_ip() ), 'open' );
			if ( ! \Emsfb\Rate_Limit::reserve_bucket( $b, 'cph', gmdate( 'Y-m-d H:i:s', Store::time() + self::KEEP ), min( $max - 1, max( 2, (int) ceil( $max / 4 ) ) ) ) ) {
				self::$refused = 'coupon_open';
				return false;
			}
			self::$mine = $b;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		if ( (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET held = held + 1 WHERE id = %d AND active = 1 AND (max_uses = 0 OR used + held < max_uses)", (int) $id ) ) === 1 ) return true;
		self::let_go( self::$mine );
		return false;
	}

	const KEEP = 172800; // seconds a visitor's open holds are counted (two days: most unpaid payments end after one)

	/** The payment of the last hold() was stored: its visitor's counter goes down when the hold is given back. $from: the attempt whose hold it took over. */
	public static function bind( $payment_id, $from = 0 ) {
		$b = $from ? (string) get_transient( 'efb_cph_' . (int) $from ) : self::$mine;
		self::$mine = '';
		if ( $from ) delete_transient( 'efb_cph_' . (int) $from );
		if ( $b !== '' ) set_transient( 'efb_cph_' . (int) $payment_id, $b, self::KEEP );
	}

	private static function let_go( $bucket ) {
		self::$mine = '';
		if ( is_string( $bucket ) && $bucket !== '' ) \Emsfb\Rate_Limit::release_bucket( $bucket );
	}

	/** One held use of a payment given back, once per payment. */
	private static function drop( array $p, $id ) {
		if ( ! self::once( $p, 'release' ) ) return;
		self::bump( $id, 'held', -1 );
		self::let_go( get_transient( 'efb_cph_' . (int) $p['id'] ) );
		delete_transient( 'efb_cph_' . (int) $p['id'] );
	}

	/** Gives back a hold taken by hold() when no payment row was stored after all. */
	public static function unhold( $id ) {
		self::bump( (int) $id, 'held', -1 );
		self::let_go( self::$mine );
	}

	private static function bump( $id, $col, $by ) {
		global $wpdb;
		$t = self::table();
		$col = $col === 'used' ? 'used' : 'held';
		$sql = $by > 0 ? "UPDATE `{$t}` SET {$col} = {$col} + 1 WHERE id = %d" : "UPDATE `{$t}` SET {$col} = {$col} - 1 WHERE id = %d AND {$col} > 0";
		// phpcs:ignore WordPress.DB.PreparedSQL -- table from $wpdb->prefix, column from an allow-list
		$wpdb->query( $wpdb->prepare( $sql, $id ) );
	}

	/** Once per payment and step (claim_event is INSERT IGNORE on a unique key). */
	private static function once( array $p, $step ) {
		return Store::claim_event( 'coupon', hash( 'sha256', 'coupon|' . $step . '|' . (int) $p['id'] ), array( 'payment_id' => (int) $p['id'], 'source' => 'api', 'type' => 'coupon_' . $step, 'note' => (string) $p['coupon_code'] ) );
	}

	private static function was( array $p, $step ) {
		global $wpdb;
		$t = Store::table( 'emsfb_pmt_evt_' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE gateway = 'coupon' AND event_key = %s", hash( 'sha256', 'coupon|' . $step . '|' . (int) $p['id'] ) ) );
	}

	/**
	 * efb_payment_status_changed: hold → use / release; refunded → use given back. A subscription's first
	 * payment (kind subscription) holds the code like a one-time payment, so it is counted the same way; a renewal
	 * that repeats the discount (coupon on every payment) never held one and is not counted again.
	 */
	public static function on_status( $p, $from = '', $to = '', $source = '' ) {
		if ( ! is_array( $p ) || empty( $p['coupon_code'] ) || empty( $p['id'] ) || ! in_array( $p['kind'] ?? 'one_time', array( 'one_time', 'subscription' ), true ) ) return;
		$c = self::find( $p['coupon_code'] );
		if ( ! $c ) return;
		if ( $to === 'paid' ) {
			if ( self::once( $p, 'use' ) ) self::bump( $c['id'], 'used', 1 );
			self::drop( $p, $c['id'] );
		} elseif ( in_array( $to, array( 'failed', 'canceled', 'expired' ), true ) ) {
			self::drop( $p, $c['id'] );
		} elseif ( $to === 'refunded' ) {
			if ( self::was( $p, 'use' ) && self::once( $p, 'unuse' ) ) self::bump( $c['id'], 'used', -1 );
			self::drop( $p, $c['id'] );
		}
	}

	/** A payment that failed before the status machine ran (Service::start()): its hold is given back. */
	public static function release( array $p ) {
		if ( empty( $p['coupon_code'] ) ) return;
		$c = self::find( $p['coupon_code'] );
		if ( $c ) self::drop( $p, $c['id'] );
	}

	/**
	 * Service::retry(): the new attempt of a payment with a code takes over the hold of the attempt it replaces
	 * while that one is still open (its later cancel then releases nothing), else holds a use of its own.
	 * Returns 1 (taken over), -id of the coupon for a new hold (give it back with
	 * unhold() when no row is stored), 0 when the code ran out or was deleted meanwhile (no new attempt is made).
	 */
	public static function carry( array $prev ) {
		self::$refused = 'coupon_used_up';
		$c = self::find( $prev['coupon_code'] );
		if ( ! $c ) return 0;
		if ( in_array( $prev['status'], array( 'created', 'pending' ), true ) && self::once( $prev, 'release' ) ) return 1;
		return self::hold( $c['id'] ) ? -(int) $c['id'] : 0;
	}

	/**
	 * POST payments/coupon {form_id, code, email} (nonce, 10 a minute per visitor): what the code gives on this form, for
	 * the summary. Nothing is held or counted; payments/create checks it again.
	 */
	public static function rest( \WP_REST_Request $r ) {
		$j = $r->get_json_params();
		$j = is_array( $j ) ? $j : array();
		$send = function ( $data, $status = 200 ) {
			$res = new \WP_REST_Response( $data, $status );
			$res->header( 'Cache-Control', 'no-store, max-age=0' );
			return $res;
		};
		if ( ! Service::rate_ok( 'cp', function_exists( 'apply_filters' ) ? (int) apply_filters( 'efb_payment_coupon_per_minute', 10 ) : 10 ) ) {
			return $send( array( 'ok' => false, 'code' => 'efb_rate_limited', 'm' => Service::message( 'rate_limited' ) ), 429 );
		}
		$form_id = isset( $j['form_id'] ) && is_scalar( $j['form_id'] ) ? (int) $j['form_id'] : 0;
		$form = $form_id > 0 ? Service::form_rows( $form_id ) : null;
		// The payer e-mail the page has, so a "once per e-mail" code is refused at Apply, not at Pay.
		$email = isset( $j['email'] ) && is_string( $j['email'] ) && filter_var( trim( $j['email'] ), FILTER_VALIDATE_EMAIL ) ? trim( $j['email'] ) : '';
		$c = is_array( $form ) ? self::check( isset( $j['code'] ) ? $j['code'] : '', $form, $form_id, $email ) : self::err( 'coupon_invalid' );
		if ( empty( $c['ok'] ) ) return $send( array( 'ok' => false, 'code' => $c['error'], 'm' => self::message( $c['error'] ) ) );
		$out = $c['coupon'];
		unset( $out['id'] );
		$res = array( 'ok' => true, 'coupon' => $out, 'per_email' => ! empty( $c['per_email'] ) );
		if ( $res['per_email'] && $email === '' ) $res['note'] = self::message( 'coupon_email_needed' );
		return $send( $res );
	}

	private static function err( $code ) {
		return array( 'ok' => false, 'error' => $code );
	}

	/** The visitor's text of a coupon error code ('' for another code). */
	public static function message( $code, $extra = array() ) {
		switch ( $code ) {
			case 'coupon_invalid':
			case 'coupon_off':
				return __( 'This code is not valid.', 'easy-form-builder' );
			case 'coupon_expired':
				return __( 'This code has expired.', 'easy-form-builder' );
			case 'coupon_not_started':
				return __( 'This code is not active yet.', 'easy-form-builder' );
			case 'coupon_used_up':
				return __( 'This code has reached its usage limit.', 'easy-form-builder' );
			case 'coupon_open':
				/* translators: "code" is a discount code */
				return __( 'This code is already in use in a payment that was started from your connection and is not paid yet. Please finish that payment, or try again later.', 'easy-form-builder' );
			case 'coupon_email_used':
				return __( 'This code has already been used with your e-mail address.', 'easy-form-builder' );
			case 'coupon_email_needed':
				return __( 'Please enter your e-mail address to use this code.', 'easy-form-builder' );
			case 'coupon_currency':
				return __( 'This code cannot be used with this currency.', 'easy-form-builder' );
			case 'coupon_min_total':
				/* translators: %s: the minimum amount with its currency, e.g. $50.00 */
				return sprintf( __( 'This code needs an order of at least %s.', 'easy-form-builder' ), isset( $extra['amount'] ) ? $extra['amount'] : '' );
			case 'coupon_covers_all':
				return __( 'This code covers the whole amount, which cannot be paid online. Please contact the site owner.', 'easy-form-builder' );
		}
		return '';
	}
}
