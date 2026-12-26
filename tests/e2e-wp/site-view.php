<?php
/**
 * QA r21 (decision 23 on test sites): while a run keeps the site, and after it was killed until the next start puts the
 * site back, the owner and the visitors are shown the site as it will be put back, not what the run has set for its own
 * requests: the site's language, the plugin's settings with the owner's payment keys, the plan, the gateways' own entries, the theme
 * (efb_e2e_view_shows()). Before, a Persian site was English for its visitors while a scenario ran, their payment page
 * carried a test's fake key, and an owner who opened Settings then and saved later stored the empty keys he was shown.
 *
 *  - Who: every process that is not a test's (mu-plugins/efb-e2e-0guard.php efb_e2e_guest_free()).
 *  - What: a live run: its snapshot with what the owner changed since laid over it; a stopped run: what the next start
 *    would put back (site-keep.php efb_e2e_site_want(), efb_e2e_site_sweep_plan()).
 *  - The stored values stay the run's, and so do the shared copies of the settings row. When the owner saves, only what he
 *    changed of what he was shown goes into the stored row; for the rest of his request he sees what he saved.
 *  - Not covered: files (a scenario that puts an older core or add-on in place does so for everybody) and the plugin's
 *    version mark, which goes with them; the pages and forms of the run are on the site until it ends.
 *
 * Started by the watcher mu-plugin of a kept run. Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_view_start' ) ) {

	/** Whether option $n is one of those shown as the owner has them. */
	function efb_e2e_view_shows( $n ) {
		return in_array( (string) $n, efb_e2e_site_licence_names(), true ) || (bool) preg_match( '/^(WPLANG|emsfb_(settings|verify_settings|human_shield_settings|googlesheet_settings|dev_mode|pgw_.+|pay_\w+_moved)|template|stylesheet|current_theme|theme_switched|theme_mods_.+|sidebars_widgets)$/', (string) $n );
	}

	/** What the owner and the visitors are shown now: array( row: the settings row's bytes or null, options, um ), or null when no run keeps the site. */
	function efb_e2e_view_want() {
		$raw   = efb_e2e_site_raw_row( 'efb_e2e_site_keeps' );
		$keeps = array_filter( (array) ( $raw ? maybe_unserialize( $raw['option_value'] ) : array() ), 'is_array' );
		if ( ! $keeps ) return null;
		usort( $keeps, static function ( $a, $b ) { return ( $a['t'] ?? 0 ) <=> ( $b['t'] ?? 0 ); } ); // the oldest first
		$live = array_values( array_filter( $keeps, static function ( $k ) { return ! efb_e2e_site_stale( $k ); } ) );
		if ( $live ) {
			$w  = efb_e2e_site_want( $live );
			$um = array();
			foreach ( (array) ( $w['usermeta'] ?? array() ) as $k => $rows ) if ( 'locale' === $k ) $um[ $k ] = efb_e2e_site_um_diff( $k, (array) $rows, $w['t'] );
			foreach ( array_keys( efb_e2e_site_snap( (array) ( $w['patterns'] ?? array() ), false )['options'] ) as $n ) $w['options'] += array( $n => null ); // came with the run
		} else {
			$w  = efb_e2e_site_sweep_plan( $keeps )['part'];
			$um = array_intersect_key( (array) ( $w['usermeta_of'] ?? array() ), array( 'locale' => 1 ) );
		}
		$o = array();
		foreach ( $w['options'] as $n => $v ) if ( efb_e2e_view_shows( $n ) ) $o[ (string) $n ] = null === $v ? null : maybe_unserialize( base64_decode( (string) $v['v'] ) );
		return array( 'row' => isset( $w['row']['setting'] ) ? base64_decode( (string) $w['row']['setting'] ) : null, 'options' => $o, 'um' => $um, 'own' => array(), 'saved' => false, 'pending' => null );
	}

	function efb_e2e_view_start() {
		static $on = false;
		if ( $on ) return;
		$on = true;
		// The plugin's settings in a shared object cache: a run's process and a visitor's must not read each other's.
		if ( function_exists( 'wp_cache_add_non_persistent_groups' ) ) wp_cache_add_non_persistent_groups( array( 'emsfb' ) );
		if ( ! function_exists( 'efb_e2e_guest_free' ) || efb_e2e_guest_free() ) return;
		$v = efb_e2e_site_quiet( 'efb_e2e_view_want' );
		if ( ! is_array( $v ) ) return;
		$GLOBALS['efb_e2e_view'] = &$v;
		foreach ( array_keys( $v['options'] ) as $n ) {
			add_filter( 'pre_option_' . $n, static function ( $pre, $name = '', $default = false ) use ( &$v, $n ) {
				if ( isset( $v['own'][ $n ] ) ) return $pre;
				if ( 'emsfb_settings' === $n && $v['saved'] ) return $v['row'];
				return null !== $v['options'][ $n ] ? $v['options'][ $n ] : ( false === $default ? $pre : $default );
			}, PHP_INT_MAX, 3 );
			if ( null === $v['options'][ $n ] ) add_filter( 'option_' . $n, static function ( $x ) use ( &$v, $n ) { return isset( $v['own'][ $n ] ) ? $x : false; }, PHP_INT_MAX );
		}
		// One that this process writes itself is from then on what it wrote.
		add_action( 'update_option', static function ( $n ) use ( &$v ) {
			global $wpdb;
			if ( ! isset( $v['options'][ $n ] ) || isset( $v['own'][ $n ] ) || null !== efb_e2e_site_raw_row( $n ) ) return;
			efb_e2e_site_quiet( static function () use ( $wpdb, $n ) { $wpdb->insert( $wpdb->options, array( 'option_name' => $n, 'option_value' => '', 'autoload' => 'on' ) ); } ); // the run had taken it away: a row to write to
		}, PHP_INT_MAX, 1 );
		foreach ( array( 'updated_option', 'added_option', 'deleted_option' ) as $h ) add_action( $h, static function ( $n ) use ( &$v ) { if ( 'emsfb_settings' !== $n ) $v['own'][ (string) $n ] = true; }, 1, 1 );
		if ( $v['um'] ) {
			add_filter( 'get_user_metadata', static function ( $pre, $uid, $key, $single = false ) use ( &$v ) {
				if ( isset( $v['own'][ 'um:' . $key . $uid ] ) || ! array_key_exists( (int) $uid, (array) ( $v['um'][ $key ] ?? array() ) ) ) return $pre;
				$l = array_map( static function ( $x ) { return maybe_unserialize( base64_decode( $x ) ); }, (array) $v['um'][ $key ][ (int) $uid ] );
				return $single && ! $l ? '' : $l;
			}, PHP_INT_MAX, 4 );
			foreach ( array( 'updated_user_meta', 'added_user_meta', 'deleted_user_meta' ) as $h ) add_action( $h, static function ( $id, $uid, $key ) use ( &$v ) { $v['own'][ 'um:' . $key . $uid ] = true; }, 1, 3 );
		}
		if ( null === $v['row'] ) return;
		add_filter( 'query', 'efb_e2e_view_on_query', PHP_INT_MAX );
		add_filter( 'pre_transient_emsfb_settings_transient', static function () use ( &$v ) { efb_e2e_view_settle(); return $v['row']; }, PHP_INT_MAX );
		// The shared copies hold what the stored row holds.
		$stored = static function ( $x ) {
			efb_e2e_view_settle();
			$r = efb_e2e_site_quiet( 'efb_e2e_site_row_now' );
			return is_array( $r ) && '' !== $r['setting'] ? base64_decode( $r['setting'] ) : $x;
		};
		add_filter( 'pre_set_transient_emsfb_settings_transient', $stored, PHP_INT_MAX );
		add_filter( 'pre_update_option_emsfb_settings', $stored, PHP_INT_MAX );
	}

	/** Reads of the settings table: its newest row with the owner's settings; a write is looked at once it has run. */
	function efb_e2e_view_on_query( $q ) {
		global $wpdb;
		if ( ! empty( $GLOBALS['efb_e2e_site_busy'] ) || false === strpos( (string) $q, 'emsfb_setting' ) && empty( $GLOBALS['efb_e2e_view']['pending'] ) ) return $q;
		efb_e2e_view_settle();
		if ( efb_e2e_site_row_write( $q ) ) {
			$GLOBALS['efb_e2e_view']['pending'] = array( 'q' => (string) $q, 'was' => efb_e2e_site_quiet( 'efb_e2e_site_row_now' ) );
			return $q;
		}
		$t = $wpdb->prefix . 'emsfb_setting';
		if ( ! preg_match( '/^\s*SELECT\b/i', (string) $q ) ) return $q;
		return preg_replace_callback( '/\bFROM\s+`?' . preg_quote( $t, '/' ) . '`?(?![\w`])/i', static function () use ( $wpdb, $t ) {
			$row = $wpdb->remove_placeholder_escape( $wpdb->_real_escape( $GLOBALS['efb_e2e_view']['row'] ) );
			return "FROM (SELECT id, CASE WHEN id = (SELECT MAX(id) FROM `{$t}`) THEN '{$row}' ELSE setting END AS setting, date, edit_by, email FROM `{$t}`) AS `{$t}`";
		}, (string) $q, 1 );
	}

	/** After a write of this process to the settings row: what it changed of what it was shown is stored, the rest of the row stays the run's. */
	function efb_e2e_view_settle() {
		global $wpdb;
		$p = $GLOBALS['efb_e2e_view']['pending'] ?? null;
		if ( ! is_array( $p ) || (string) $wpdb->last_query !== $p['q'] ) return;
		if ( isset( $GLOBALS['efb_e2e_site_owner'] ) ) efb_e2e_site_owner_take(); // first: it compares what was written with what was shown
		$v            = &$GLOBALS['efb_e2e_view'];
		$v['pending'] = null;
		$now          = efb_e2e_site_quiet( 'efb_e2e_site_row_now' );
		if ( ! is_array( $now ) || '' === $now['setting'] || ! is_array( $p['was'] ) || $now['id'] === $p['was']['id'] && $now['setting'] === $p['was']['setting'] ) return;
		$new        = efb_e2e_site_row_value( $now['setting'] );
		$shown      = efb_e2e_site_row_value( base64_encode( $v['row'] ) );
		$run        = efb_e2e_site_row_value( $p['was']['setting'] );
		$v['row']   = base64_decode( $now['setting'] );
		$v['saved'] = true;
		if ( ! is_array( $new ) || ! is_array( $shown ) || ! is_array( $run ) ) return;
		foreach ( $new + $shown as $k => $x ) {
			if ( efb_e2e_site_plain( $new[ $k ] ?? null ) === efb_e2e_site_plain( $shown[ $k ] ?? null ) ) continue;
			if ( array_key_exists( $k, $new ) ) $run[ $k ] = $new[ $k ];
			else unset( $run[ $k ] );
		}
		efb_e2e_site_quiet( static function () use ( $wpdb, $run, $now ) { $wpdb->update( $wpdb->prefix . 'emsfb_setting', array( 'setting' => wp_json_encode( $run, JSON_UNESCAPED_UNICODE ) ), array( 'id' => $now['id'] ) ); } );
	}
}
