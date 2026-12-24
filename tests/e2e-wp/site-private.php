<?php
/**
 * QA r20 T4 (decision 23 on test sites): a private copy of the site's options and settings for a test that loads
 * WordPress in its own process and only looks at what the plugin's code answers (no HTTP request, no browser).
 *
 * Such a test set a live plan ("emsfb_pro" 0, another activation code) and put it back at the end. Meanwhile every real
 * page load of the site met that plan: Setting_Secrets::restore_pro() and efbFunction::is_efb_pro() wrote a lapse cause,
 * a last check or another plan (once the owner's Free Plus became Pro), after the test had looked at what to put back.
 *
 * efb_e2e_site_private( $tables ): from now on this process reads and writes temporary copies (CREATE TEMPORARY TABLE:
 * only this database connection sees them, and the database drops them when it ends, also after a kill) of the options
 * table (options and transients) and of $tables. The site never sees what the test sets, so nothing is put back.
 * Returns true, or a sentence why it cannot (the test then says [SKIP]).
 *
 * efb_e2e_site_scratch( $with_rows ) (QA r20 T5): the same for a test that drops, alters or creates one of the plugin's
 * tables: this process gets its own tables under a prefix of its own ({prefix}efbscr<pid>x<start>_, $wpdb->prefix of this
 * process only): each table of the plugin on the site, empty, those named in $with_rows with their rows. SHOW, DESCRIBE,
 * ALTER and DROP work on them as on any table, and the owner's payments, links or form versions are never touched. They
 * are dropped when the process ends; those of a killed one by the next call (only names with a gone process in them).
 *
 * Loaded inside WordPress. Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_site_private' ) ) {

	function efb_e2e_site_private( array $tables = array( 'emsfb_setting' ) ) {
		global $wpdb;
		if ( ! empty( $GLOBALS['efb_e2e_site_private'] ) ) return true;
		// A persistent object cache is shared with the site's requests: an option set here would be read there.
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) return 'the site has a persistent object cache, which this process shares with it';
		$map = array();
		foreach ( array_merge( array( 'options' ), $tables ) as $t ) {
			$src = $wpdb->prefix . $t;
			$dst = $wpdb->prefix . 'efbtmp_' . $t;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $src ) ) !== $src ) continue;
			$c   = $wpdb->get_row( "SHOW CREATE TABLE `{$src}`", ARRAY_N ); // phpcs:ignore
			$sql = is_array( $c ) && isset( $c[1] ) ? preg_replace( '/^\s*CREATE TABLE\s+`[^`]+`/i', "CREATE TEMPORARY TABLE `{$dst}`", (string) $c[1], 1, $n ) : '';
			if ( '' === $sql || 1 !== $n || false === $wpdb->query( $sql ) || false === $wpdb->query( "INSERT INTO `{$dst}` SELECT * FROM `{$src}`" ) ) return 'a temporary copy of ' . $src . ' could not be made: ' . $wpdb->last_error; // phpcs:ignore
			$map[ $src ] = $dst;
		}
		if ( ! isset( $map[ $wpdb->prefix . 'options' ] ) ) return 'the options table was not found';
		$GLOBALS['efb_e2e_site_private'] = $map;
		// Every statement of this process that names one of the tables goes to its copy, also a plugin's own SQL.
		add_filter( 'query', static function ( $q ) use ( $map ) {
			if ( ! empty( $GLOBALS['efb_e2e_site_private_off'] ) || preg_match( '/^\s*(SHOW|DESCRIBE|DESC)\b/i', (string) $q ) ) return $q; // whether a table is there, and its columns: the site's
			foreach ( $map as $src => $dst ) {
				if ( false !== strpos( (string) $q, $src ) ) $q = preg_replace( '/(?<![A-Za-z0-9_])' . preg_quote( $src, '/' ) . '(?![A-Za-z0-9_])/', $dst, (string) $q );
			}
			return $q;
		}, PHP_INT_MAX );
		wp_cache_flush();
		if ( function_exists( 'get_setting_Emsfb' ) ) get_setting_Emsfb( '_clear_cache' );
		return true;
	}

	/** efb_e2e_site_private(), or this test ends with [SKIP] and the reason (never on the site's own rows). */
	function efb_e2e_site_private_or_skip( array $tables = array( 'emsfb_setting' ) ) {
		$why = efb_e2e_site_private( $tables );
		if ( true === $why ) return;
		echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n";
		exit( 0 );
	}

	/** The site's own value of option $name (past the private copy), or null. */
	function efb_e2e_site_real_option( $name ) {
		global $wpdb;
		$GLOBALS['efb_e2e_site_private_off'] = true;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->prefix}options` WHERE option_name = %s", (string) $name ) ); // phpcs:ignore
		$GLOBALS['efb_e2e_site_private_off'] = false;
		return $v;
	}

	/** Drops the scratch tables of processes that are gone, or with $own those of prefix $own (this process's). */
	function efb_e2e_site_scratch_drop( $base, $own = '' ) {
		global $wpdb;
		require_once __DIR__ . '/site-keep.php';
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $base . 'efbscr' ) . '%' ) ) as $t ) {
			if ( ! preg_match( '/^' . preg_quote( $base, '/' ) . 'efbscr(\d+)x(\d+)_/', (string) $t, $m ) ) continue;
			$gone = '' !== $own ? $m[0] === $own : (string) efb_e2e_site_pid_start( (int) $m[1] ) !== $m[2];
			if ( $gone ) $wpdb->query( "DROP TABLE IF EXISTS `{$t}`" ); // phpcs:ignore -- a table one of these processes made
		}
	}

	function efb_e2e_site_scratch( array $with_rows = array() ) {
		global $wpdb;
		if ( ! empty( $GLOBALS['efb_e2e_site_scratch'] ) ) return true;
		$why = efb_e2e_site_private( array() );
		if ( true !== $why ) return $why;
		$base = $wpdb->prefix;
		efb_e2e_site_scratch_drop( $base );
		$pre = $base . 'efbscr' . getmypid() . 'x' . (int) efb_e2e_site_pid_start( getmypid() ) . '_';
		$GLOBALS['efb_e2e_site_scratch'] = array( 'base' => $base, 'prefix' => $pre );
		register_shutdown_function( static function () use ( $base, $pre, $wpdb ) {
			$wpdb->prefix = $base;
			efb_e2e_site_scratch_drop( $base, $pre );
		} );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $base . 'emsfb_' ) . '%' ) ) as $src ) {
			$short = substr( (string) $src, strlen( $base ) );
			$c     = $wpdb->get_row( "SHOW CREATE TABLE `{$src}`", ARRAY_N ); // phpcs:ignore
			$sql   = is_array( $c ) && isset( $c[1] ) ? preg_replace( '/^\s*CREATE TABLE\s+`[^`]+`/i', "CREATE TABLE `{$pre}{$short}`", (string) $c[1], 1, $n ) : '';
			if ( '' === $sql || 1 !== $n || false === $wpdb->query( $sql ) ) return 'a copy of ' . $src . ' could not be made: ' . $wpdb->last_error; // phpcs:ignore
			if ( in_array( $short, $with_rows, true ) && false === $wpdb->query( "INSERT INTO `{$pre}{$short}` SELECT * FROM `{$src}`" ) ) return 'the rows of ' . $src . ' could not be copied: ' . $wpdb->last_error; // phpcs:ignore
		}
		$wpdb->prefix = $pre;
		wp_cache_flush();
		if ( function_exists( 'get_setting_Emsfb' ) ) get_setting_Emsfb( '_clear_cache' );
		return true;
	}

	/** efb_e2e_site_scratch(), or this test ends with [SKIP] and the reason (never on the site's own tables). */
	function efb_e2e_site_scratch_or_skip( array $with_rows = array() ) {
		$why = efb_e2e_site_scratch( $with_rows );
		if ( true === $why ) return;
		echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n";
		exit( 0 );
	}
}
