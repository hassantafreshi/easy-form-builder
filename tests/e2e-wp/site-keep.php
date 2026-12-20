<?php
/**
 * QA r14 T3 / r15 T3 (decision 23 on test sites): a site test that changes the site owner's settings puts them back
 * exactly, also when it is stopped part way.
 *
 * efb_e2e_site_snap( $names ): the owner's settings as stored: the newest emsfb_setting row and the named options, raw
 *   (option_value base64 and autoload; null for an option that does not exist). A name ending in "%" is a pattern
 *   (SQL LIKE): every option it matches now is kept, and one it matches later that was not there is removed again.
 *   "usermeta:<key>" keeps every user's value of that user meta key (a notice the owner dismissed).
 * efb_e2e_site_put( $snap ): puts a snapshot back byte for byte; true when the stored values are again the same.
 * efb_e2e_site_keep( $pid, $names ): first puts back the snapshot of every earlier run whose process is gone (Ctrl-C,
 *   a kill -9, a suite timeout), newest first so the oldest state wins; then takes a snapshot for process $pid and
 *   keeps it in the option efb_e2e_site_keeps until efb_e2e_site_release( $pid ) puts it back.
 *
 * Loaded inside WordPress (tests/e2e-wp/ctl.php site-snap | site-restore | site-keep | site-release). Local test site
 * only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_site_snap' ) ) {
	/** The settings and options a test may change (the owner's plan, settings, the test mail recorder). */
	function efb_e2e_site_names( array $extra ) {
		$base = array( 'emsfb_settings', 'emsfb_pro', 'emsfb_pro_activeCode', 'efb_e2e_capture_mail', 'efb_e2e_mails', 'efb_e2e_mail_bodies' );
		return array_values( array_unique( array_filter( array_map( 'trim', array_merge( $base, $extra ) ), 'strlen' ) ) );
	}

	function efb_e2e_site_snap( array $names ) {
		global $wpdb;
		$row = $wpdb->get_row( "SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		$o   = array();
		$pat = array();
		$um  = array();
		foreach ( $names as $n ) {
			$n = (string) $n;
			if ( strpos( $n, 'usermeta:' ) === 0 ) {
				$key = substr( $n, 9 );
				$rs  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s ORDER BY user_id, umeta_id", $key ), ARRAY_A ); // phpcs:ignore
				$um[ $key ] = array_map( function ( $r ) { return array( (int) $r['user_id'], base64_encode( (string) $r['meta_value'] ) ); }, $rs );
				continue;
			}
			if ( substr( $n, -1 ) === '%' ) {
				$pat[] = $n;
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $n ) ) as $m ) $o[ (string) $m ] = null; // phpcs:ignore
				continue;
			}
			$o[ $n ] = null;
		}
		foreach ( array_keys( $o ) as $n ) {
			$r       = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $n ), ARRAY_A ); // phpcs:ignore
			$o[ $n ] = $r ? array( 'v' => base64_encode( (string) $r['option_value'] ), 'a' => (string) $r['autoload'] ) : null;
		}
		ksort( $o );
		$snap = array( 'row' => $row ? array( 'id' => (int) $row['id'], 'setting' => base64_encode( (string) $row['setting'] ) ) : null, 'options' => $o );
		if ( $pat ) $snap['patterns'] = $pat;
		if ( $um ) $snap['usermeta'] = $um;
		return $snap;
	}

	function efb_e2e_site_put( array $want ) {
		global $wpdb;
		if ( ! isset( $want['options'] ) || ! is_array( $want['options'] ) ) return false;
		if ( ! empty( $want['row']['id'] ) ) {
			$wpdb->update( $wpdb->prefix . 'emsfb_setting', array( 'setting' => base64_decode( $want['row']['setting'] ) ), array( 'id' => (int) $want['row']['id'] ) );
		}
		$opts = $want['options'];
		// An option a pattern matches now that was not there: the test made it, so it goes again.
		foreach ( isset( $want['patterns'] ) ? (array) $want['patterns'] : array() as $p ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", (string) $p ) ) as $m ) { // phpcs:ignore
				if ( ! array_key_exists( (string) $m, $opts ) ) $opts[ (string) $m ] = null;
			}
		}
		foreach ( $opts as $n => $o ) {
			$n   = (string) $n;
			$has = null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $n ) ); // phpcs:ignore
			if ( null === $o ) {
				if ( $has ) $wpdb->delete( $wpdb->options, array( 'option_name' => $n ) );
			} elseif ( $has ) {
				$wpdb->update( $wpdb->options, array( 'option_value' => base64_decode( $o['v'] ), 'autoload' => $o['a'] ), array( 'option_name' => $n ) );
			} else {
				$wpdb->insert( $wpdb->options, array( 'option_name' => $n, 'option_value' => base64_decode( $o['v'] ), 'autoload' => $o['a'] ) );
			}
			wp_cache_delete( $n, 'options' );
		}
		foreach ( isset( $want['usermeta'] ) ? (array) $want['usermeta'] : array() as $key => $rows ) {
			$now = efb_e2e_site_snap( array( 'usermeta:' . $key ) );
			if ( ( $now['usermeta'][ $key ] ?? array() ) == $rows ) continue;
			$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => (string) $key ) );
			foreach ( (array) $rows as $r ) $wpdb->insert( $wpdb->usermeta, array( 'user_id' => (int) $r[0], 'meta_key' => (string) $key, 'meta_value' => base64_decode( $r[1] ) ) );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		delete_transient( 'emsfb_settings_transient' );
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		if ( function_exists( 'get_setting_Emsfb' ) ) get_setting_Emsfb( '_clear_cache' );
		$um_names = array_map( function ( $k ) { return 'usermeta:' . $k; }, array_keys( isset( $want['usermeta'] ) ? (array) $want['usermeta'] : array() ) );
		$now = efb_e2e_site_snap( array_merge( array_keys( $want['options'] ), isset( $want['patterns'] ) ? (array) $want['patterns'] : array(), $um_names ) );
		if ( ( $now['usermeta'] ?? array() ) != ( $want['usermeta'] ?? array() ) ) return false;
		$row_ok = null === $want['row'] || ( $now['row'] && (int) $now['row']['id'] === (int) $want['row']['id'] && $now['row']['setting'] === $want['row']['setting'] );
		$w = $want['options'];
		ksort( $w );
		return $row_ok && $now['options'] == $w;
	}

	/** The start time of a process (field 22 of /proc/<pid>/stat), '' when it is not running, null when unknown. */
	function efb_e2e_site_pid_start( $pid ) {
		$pid = (int) $pid;
		if ( $pid < 1 ) return '';
		if ( is_dir( '/proc/self' ) ) {
			$s = @file_get_contents( "/proc/{$pid}/stat" );
			if ( false === $s ) return '';
			$f = explode( ' ', substr( $s, strrpos( $s, ')' ) + 2 ) );
			return isset( $f[19] ) ? (string) $f[19] : null;
		}
		if ( function_exists( 'posix_kill' ) ) return @posix_kill( $pid, 0 ) ? null : '';
		return null;
	}

	/** Whether a kept snapshot's process is gone (or, when that cannot be told, the snapshot is over 6 hours old). */
	function efb_e2e_site_stale( array $k ) {
		$now = efb_e2e_site_pid_start( $k['pid'] ?? 0 );
		if ( '' === $now ) return true;
		if ( null === $now || null === ( $k['start'] ?? null ) ) return microtime( true ) - (float) ( $k['t'] ?? 0 ) > 6 * 3600;
		return (string) $now !== (string) $k['start']; // the number was taken by another process
	}

	/** Puts back the snapshots of runs that were stopped (newest first, so the oldest state wins); returns how many. */
	function efb_e2e_site_sweep() {
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		if ( ! is_array( $keeps ) || ! $keeps ) return 0;
		$stale = array_filter( $keeps, 'efb_e2e_site_stale' );
		if ( ! $stale ) return 0;
		usort( $stale, function ( $a, $b ) { return ( $b['t'] ?? 0 ) <=> ( $a['t'] ?? 0 ); } );
		foreach ( $stale as $k ) efb_e2e_site_put( $k['snap'] );
		$left = array_values( array_filter( $keeps, function ( $k ) { return ! efb_e2e_site_stale( $k ); } ) );
		if ( $left ) update_option( 'efb_e2e_site_keeps', $left, false );
		else delete_option( 'efb_e2e_site_keeps' );
		return count( $stale );
	}

	function efb_e2e_site_keep( $pid, array $names ) {
		$swept = efb_e2e_site_sweep();
		$snap  = efb_e2e_site_snap( $names );
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$keeps = is_array( $keeps ) ? $keeps : array();
		$keeps[] = array( 'pid' => (int) $pid, 'start' => efb_e2e_site_pid_start( $pid ), 't' => microtime( true ), 'snap' => $snap );
		update_option( 'efb_e2e_site_keeps', $keeps, false ); // before the test changes anything
		$snap['stale_restored'] = $swept;
		return $snap;
	}

	/** Puts back what process $pid kept (its first snapshot) and forgets it. */
	function efb_e2e_site_release( $pid ) {
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$keeps = is_array( $keeps ) ? $keeps : array();
		$mine  = array_values( array_filter( $keeps, function ( $k ) use ( $pid ) { return (int) ( $k['pid'] ?? 0 ) === (int) $pid; } ) );
		if ( ! $mine ) return array( 'same' => false, 'error' => 'nothing kept for this process' );
		usort( $mine, function ( $a, $b ) { return ( $b['t'] ?? 0 ) <=> ( $a['t'] ?? 0 ); } );
		$same = true;
		foreach ( $mine as $k ) $same = efb_e2e_site_put( $k['snap'] );
		$left = array_values( array_filter( $keeps, function ( $k ) use ( $pid ) { return (int) ( $k['pid'] ?? 0 ) !== (int) $pid; } ) );
		if ( $left ) update_option( 'efb_e2e_site_keeps', $left, false );
		else delete_option( 'efb_e2e_site_keeps' );
		return array( 'same' => $same );
	}
}
