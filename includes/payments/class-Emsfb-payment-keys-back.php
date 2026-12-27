<?php
/**
 * The payment keys of the older Stripe, PayPal and Persia Pay fields when a site goes back to an older version and
 * updates again. Each add-on keeps its keys in the settings row (pay_<type>, encrypted); an older version reads
 * stripePKey, stripeSKey, paypalPKey, paypalSKey and payToken as plain text. In core, so it works without the add-on:
 *  - "Prepare to go back" (Setting_Secrets, or EFB_SECRETS_PLAINTEXT): the keys are written under the older names, read
 *    back, and only then is pay_<type> emptied. A gateway key changed since the move is the newer one.
 *  - after the next update a key changed in the older version wins: over pay_<type>, and in emsfb_pgw_<slug> where that
 *    still holds the key it replaced. The add-on then moves the keys as on a first update.
 * One request at a time (the settings lock): two at once could each empty the copy the other one relies on. A request
 * that finds the lock taken leaves the keys as they are. Older names that hold the add-on's own keys are a move that was
 * not finished: pay_<type> stays, the add-on only has to empty the older names. Every replaced key is kept encrypted in
 * emsfb_pay_keys_replaced; no key is ever shown or logged.
 */
namespace Emsfb\Payments;

use Emsfb\Setting_Secrets as S;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Keys_Back {

	/** Encrypted copy of the keys as "Prepare to go back" left them: {type: {key: enc}}. */
	const LAST = 'emsfb_pay_keys_back';
	/** The replaced keys, newest last: [{type, key, enc, at}]. */
	const REPLACED = 'emsfb_pay_keys_replaced';

	/** type => gateway, {key of pay_<type> => older name, secret, the gateway's key ('' = it has none)}. */
	const MAP = array(
		'stripe'    => array( 'stripecheckout', array( 'pkey' => array( 'stripePKey', false, '' ), 'skey' => array( 'stripeSKey', true, 'secret_key' ) ) ),
		'paypal'    => array( 'paypalcheckout', array( 'client_id' => array( 'paypalPKey', false, 'client_id' ), 'secret' => array( 'paypalSKey', true, 'secret' ) ) ),
		'persiapay' => array( 'zarinpalgate', array( 'merchant' => array( 'payToken', true, 'merchant_id' ) ) ),
	);

	/** type => the add-on's class whose migrate() (init, 4) moves the keys. */
	const MOVERS = array( 'stripe' => 'Emsfb\Stripe_Keys_Efb', 'paypal' => 'Emsfb\Paypal_Keys_Efb', 'persiapay' => 'Emsfb\PersiaPay_Keys_Efb' );

	/** Whether this request holds the settings lock until the add-ons' moves are done (free()). */
	private static $held = false;

	/** While the keys are written under the older names: Setting_Secrets leaves them in plain text for the add-on's move. */
	public static $writing = false;

	public static function register() {
		add_action( 'init', array( __CLASS__, 'sync' ), 3 ); // before the add-ons' own move (4)
		add_action( 'init', array( __CLASS__, 'free' ), 5 );
		foreach ( array_keys( self::MAP ) as $type ) {
			add_filter( 'pre_option_' . self::mark( $type ), static function ( $v ) { return S::plaintext_mode() ? 1 : $v; } );
		}
	}

	private static function mark( $type ) {
		return 'emsfb_pay_' . $type . '_moved';
	}

	/** The add-on's keys of a settings row (array), without empty ones; array() when there are none. */
	private static function own( $row, $type ) {
		$p = is_object( $row ) ? ( $row->{'pay_' . $type} ?? null ) : ( $row[ 'pay_' . $type ] ?? null );
		$p = json_decode( (string) wp_json_encode( $p ), true );
		if ( ! is_array( $p ) ) return array();
		foreach ( array( 'public', 'secret' ) as $g ) $p[ $g ] = isset( $p[ $g ] ) && is_array( $p[ $g ] ) ? array_filter( $p[ $g ], static function ( $v ) { return is_string( $v ) && $v !== ''; } ) : array();
		return $p['public'] || $p['secret'] ? $p : array();
	}

	/** A key under its older name, as the add-ons read it (the settings screen's "not read" marker is none). */
	private static function older( $row, $name ) {
		$v = is_object( $row ) ? ( $row->$name ?? '' ) : ( $row[ $name ] ?? '' );
		$v = is_string( $v ) ? trim( (string) S::open_value( $v, $name ) ) : '';
		return strlen( $v ) > 5 && ! in_array( $v, array( 'null', 'NotFoundEl', '••••••' ), true ) ? $v : '';
	}

	private static function plain( $enc ) {
		return is_string( $enc ) ? (string) Secrets::decrypt( $enc ) : '';
	}

	/** The option LAST in plain text: {type: {key: value}}, without empty ones. */
	private static function last( $o ) {
		$out = array();
		foreach ( (array) $o as $type => $e ) if ( is_array( $e ) ) $out[ $type ] = array_filter( array_map( array( __CLASS__, 'plain' ), $e ) );
		return array_filter( $out );
	}

	/** Whether the row has keys an older version cannot read. */
	public static function held() {
		$s = function_exists( 'get_setting_Emsfb' ) ? get_setting_Emsfb( 'decoded' ) : null;
		foreach ( is_object( $s ) ? array_keys( self::MAP ) : array() as $type ) if ( self::own( $s, $type ) ) return true;
		return false;
	}

	/** The settings lock, without waiting, until free(). */
	private static function hold() {
		if ( ! self::$held && \efbFunction::settings_lock_efb( true, 0 ) ) {
			self::$held = true;
			register_shutdown_function( array( __CLASS__, 'free' ) );
		}
		return self::$held;
	}

	public static function free() {
		if ( self::$held ) \efbFunction::settings_lock_efb( false );
		self::$held = false;
	}

	/**
	 * init: an add-on's first move waits for its turn (any request); on the admin's screens and on every request that sends
	 * something: is there anything to write?
	 */
	public static function sync() {
		foreach ( class_exists( '\efbFunction' ) ? self::MOVERS : array() as $type => $c ) {
			if ( has_action( 'init', array( $c, 'migrate' ) ) && (int) get_option( self::mark( $type ), 0 ) < 1 && ! self::hold() ) remove_action( 'init', array( $c, 'migrate' ), 4 ); // the next request
		}
		if ( ! is_admin() && ( ! isset( $_SERVER['REQUEST_METHOD'] ) || $_SERVER['REQUEST_METHOD'] === 'GET' ) ) return;
		$s = function_exists( 'get_setting_Emsfb' ) ? get_setting_Emsfb( 'decoded' ) : null;
		if ( ! is_object( $s ) || ! S::key_ready() || ! S::crypto() ) return;
		$back = S::plaintext_mode();
		$last = null;
		foreach ( self::MAP as $type => $m ) {
			$own = (bool) self::own( $s, $type );
			$cur = array();
			foreach ( $m[1] as $k => $f ) $cur[ $k ] = self::older( $s, $f[0] );
			if ( ! $back && ! array_filter( $cur ) ) continue;
			if ( ! $own ) {
				if ( $last === null ) $last = self::last( get_option( self::LAST, array() ) );
				if ( $back ? array_filter( $cur ) == ( $last[ $type ] ?? array() ) : ! isset( $last[ $type ] ) && (int) get_option( self::mark( $type ), 0 ) < 1 ) continue; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the same keys in any order
			}
			if ( self::hold() ) self::run();
			return;
		}
	}

	/**
	 * Writes the keys under the older names (see the top). Idempotent; a failed write changes nothing.
	 * @return bool false when something was not written or a key cannot be read (the site's security keys changed)
	 */
	public static function run() {
		if ( ! S::crypto() || ! S::key_ready() || ! class_exists( '\efbFunction' ) || ! \efbFunction::settings_lock_efb( true ) ) return false;
		try { return self::write(); } finally { \efbFunction::settings_lock_efb( false ); }
	}

	private static function write() {
		$row = S::table_row();
		if ( ! $row ) return false;
		$back = S::plaintext_mode();
		$last = (array) get_option( self::LAST, array() );
		$known = self::last( $last );
		$ok = true;
		$set = $keep = $done = $follow = $gone = array();
		foreach ( self::MAP as $type => $m ) {
			$own = self::own( $row, $type );
			if ( ! $back && $own && ! array_filter( array_map( static function ( $f ) use ( $row ) { return self::older( $row, $f[0] ); }, $m[1] ) ) ) continue; // moved meanwhile
			$newer = $back && $own ? self::gateway_newer( $type, $own ) : array();
			$vals = $from = $to = $old = array();
			$same = ! $back && $own; // whether the older names hold nothing but the add-on's own keys
			foreach ( $m[1] as $k => $f ) {
				$cur = self::older( $row, $f[0] );
				$enc = $own[ $f[1] ? 'secret' : 'public' ][ $k ] ?? '';
				$mine = $f[1] ? self::plain( $enc ) : $enc;
				if ( $mine === '' && $enc !== '' ) {
					if ( $cur === '' ) { $ok = false; continue 2; } // unreadable and nothing newer: left as it is
					$old[] = array( $k, $enc );
				}
				if ( $cur !== '' && $cur !== $mine ) $same = false;
				$was = $mine !== '' ? $mine : ( $known[ $type ][ $k ] ?? '' );
				$v = $back && $mine !== '' ? ( $newer[ $k ] ?? $mine ) : ( $cur !== '' ? $cur : $mine );
				foreach ( array_unique( array( $was, $cur ) ) as $x ) if ( $x !== '' && $x !== $v ) $old[] = array( $k, Secrets::encrypt( $x ) );
				$vals[ $k ] = $v;
				if ( $f[2] !== '' ) { $from[ $f[2] ] = $was; $to[ $f[2] ] = $v; }
				if ( $v !== '' && ( $row[ $f[0] ] ?? '' ) !== $v ) $set[ $f[0] ] = $v;
			}
			if ( $same ) $set = array_diff_key( $set, array_flip( array_column( $m[1], 0 ) ) ); elseif ( $own ) $set[ 'pay_' . $type ] = null;
			foreach ( $old as $o ) $gone[] = array( 'type' => $type, 'key' => $o[0], 'enc' => $o[1], 'at' => time() );
			if ( ! ( $back && $own ) && $from !== $to && ! in_array( '', array_merge( $from, $to ), true ) ) $follow[ $type ] = array( $from, $to );
			if ( array_filter( $vals ) ) $done[] = $type;
			$keep[ $type ] = array_filter( $vals );
		}
		if ( $set ) {
			self::$writing = true;
			$w = \efbFunction::set_setting_Emsfb( (object) $set, isset( $row['emailSupporter'] ) && is_string( $row['emailSupporter'] ) ? $row['emailSupporter'] : '' );
			self::$writing = false;
			$now = $w ? (array) S::table_row() : array();
			foreach ( $set as $k => $v ) if ( ! $now || ( $now[ $k ] ?? null ) !== $v ) return false;
		}
		if ( $gone ) update_option( self::REPLACED, array_slice( array_merge( (array) get_option( self::REPLACED, array() ), $gone ), -30 ), false );
		foreach ( $done as $type ) delete_option( self::mark( $type ) );
		$enc = static function ( $x ) { return array_map( array( '\Emsfb\Payments\Secrets', 'encrypt' ), $x ); };
		if ( ! $back ) delete_option( self::LAST );
		elseif ( array_filter( $keep ) != $known ) update_option( self::LAST, array_map( $enc, $keep ) + $last, false ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the same keys in any order
		foreach ( $follow as $type => $f ) self::gateway_follow( $type, $f[0], $f[1] );
		return $ok;
	}

	/** The new payment field's keys when they were changed since the add-on's keys were copied to it, else array(). */
	private static function gateway_newer( $type, array $own ) {
		if ( empty( $own['moved_at'] ) || (int) ( $own['updated_at'] ?? 0 ) > (int) $own['moved_at'] ) return array(); // changed on the add-on's screen
		$s = Settings::load( self::MAP[ $type ][0] );
		// Stripe's two keys belong to one mode; the older PayPal and Persia Pay fields are live outside Development Mode.
		$mode = $type === 'stripe' ? $s->mode() : ( defined( 'EMSFB_DEV_MODE' ) && EMSFB_DEV_MODE ? 'test' : 'live' );
		if ( $type === 'stripe' && strpos( $own['public']['pkey'] ?? '', 'pk_' . $mode . '_' ) !== 0 ) return array();
		$out = array();
		foreach ( self::MAP[ $type ][1] as $k => $f ) {
			if ( $f[2] === '' ) continue;
			$out[ $k ] = self::gateway_key( $s, $f, $mode );
			if ( $out[ $k ] === '' ) return array();
		}
		// A secret key of another Stripe account would not work with this publishable key: the older pair stays (stripe_differs()).
		return $type === 'stripe' && ! self::same_account( $own['public']['pkey'], $out['skey'] ) ? array() : $out;
	}

	/** Whether two Stripe keys name the same account (5 + the account's id after the mode; keys of old accounts name none). */
	private static function same_account( $a, $b ) {
		return (bool) preg_match( '/^[psr]k_(?:test|live)_(51\w{15})\w*\n[psr]k_(?:test|live)_\1/', $a . "\n" . $b );
	}

	/** While prepared to go back: whether the new payment field uses another Stripe secret key than the one written back. */
	public static function stripe_differs() {
		$s = function_exists( 'get_setting_Emsfb' ) ? get_setting_Emsfb( 'decoded' ) : null;
		$old = is_object( $s ) ? self::older( $s, 'stripeSKey' ) : '';
		$g = $old !== '' ? Settings::load( 'stripecheckout' ) : null;
		$new = $g ? (string) $g->secret( 'secret_key', $g->mode() ) : '';
		return $new !== '' && $new !== $old;
	}

	private static function gateway_key( Settings $s, array $f, $mode ) {
		return (string) ( $f[1] ? $s->secret( $f[2], $mode ) : $s->get( $f[2], $mode ) );
	}

	/** The new payment field's keys follow a change made in the older version, where they are still the replaced ones. */
	private static function gateway_follow( $type, array $from, array $to ) {
		list( $slug, $fields ) = self::MAP[ $type ];
		$s = Settings::load( $slug );
		$d = $s->raw();
		foreach ( array( 'test', 'live' ) as $mode ) {
			foreach ( $fields as $f ) if ( $f[2] !== '' && self::gateway_key( $s, $f, $mode ) !== $from[ $f[2] ] ) continue 2;
			$new = $mode;
			if ( $type === 'stripe' ) {
				if ( ! preg_match( '/^(?:sk|rk)_(test|live)_/', $to['secret_key'], $x ) ) return;
				$new = $x[1];
				if ( $new !== $mode && ! empty( $d['secret'][ $new ]['secret_key'] ) ) return; // the owner's own keys of that mode
			}
			foreach ( $fields as $f ) {
				if ( $f[2] === '' ) continue;
				if ( $f[1] ) $d['secret'][ $new ][ $f[2] ] = Secrets::encrypt( $to[ $f[2] ] ); else $d['public'][ $new ][ $f[2] ] = $to[ $f[2] ];
			}
			if ( $s->mode() === $mode ) $d['mode'] = $new;
			unset( $d['cache'] );
			$d['updated_at'] = gmdate( 'c' );
			update_option( Settings::option_name( $slug ), $d, false );
			return;
		}
	}
}
