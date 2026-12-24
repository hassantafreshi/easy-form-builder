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
}
