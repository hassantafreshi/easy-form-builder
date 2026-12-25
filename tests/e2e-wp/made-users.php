<?php
/**
 * QA r18 T1 (decision 23 on test sites): the accounts a test makes (ctl.php user, ctl-f12b.php user, a test that runs
 * in WordPress) are recorded, so none stays on the site when its run is killed or forgets to remove it: an
 * administrator with a password from this repository must never stay on an owner's site.
 *
 * efb_e2e_users_track( $owner ): from now on, every account this process makes is recorded for the test run $owner
 *   (default: the test process that started this helper call, as for nq-park), before it is made (the login), then
 *   with its ID (option efb_e2e_made_user_<md5 of the login>: run, its start time, when). An account that was there
 *   already (the helper only resets its password) is never recorded. An account the test removes drops its record. It
 *   first removes the accounts of runs that are gone (efb_e2e_users_sweep()).
 * efb_e2e_users_sweep( $only ): removes the recorded accounts whose run is gone and has nothing still running (or, with
 *   $only, those of run $only: its keep release), only when the account is still the one the run made (same ID and login,
 *   made after the record); anything it wrote goes to the site's first administrator. Returns report lines.
 *
 * QA r19 T3, QA r20 T2: efb_e2e_users_ours( $uid, $login ): whether an account was made by a test helper: only a record
 *   says so, never its address (an owner may have an account <login>@example.test too; one that an older helper left
 *   without a record counts as the owner's). ctl.php / ctl-f12b.php "user" never change the role or the password of
 *   any other account of the same name (the owner's): they make a new account with a name of their own for the run
 *   (efb_e2e_users_login()) and answer with its name and password; "user-del" never removes one.
 *
 * Loaded inside WordPress (tests/e2e-wp/ctl.php, ctl-f12b.php, site-keep.php, or a test that runs in WordPress). Local
 * test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_users_track' ) ) {
	require_once __DIR__ . '/site-keep.php';

	function efb_e2e_users_record_name( $login ) {
		return 'efb_e2e_made_user_' . md5( strtolower( (string) $login ) );
	}

	/**
	 * Records (or completes) the record of an account made for run $owner. Without $id: before the account is made; with
	 * $later (QA r20 T2) by the site itself, when the test sends its registration form.
	 */
	function efb_e2e_users_note( $login, $id, $owner, $later = false ) {
		$n = efb_e2e_users_record_name( $login );
		wp_cache_delete( $n, 'options' );
		$r = get_option( $n, null );
		if ( ! is_array( $r ) ) $r = array( 'login' => (string) $login, 'id' => 0, 'pid' => (int) $owner, 'start' => efb_e2e_site_run_start( $owner ), 't' => microtime( true ) );
		if ( $id ) $r['id'] = (int) $id;
		elseif ( $later ) $r['later'] = true;
		update_option( $n, $r, false );
	}

	/**
	 * QA r20 T2: whether account $u is the one record $r is about: the recorded id and login; or, for a record without an
	 * id (a kill while the account was made, or one the site makes from a registration), the login and an account made
	 * right after the record: an account of that name the owner makes later is the owner's.
	 */
	function efb_e2e_users_is( array $r, $u ) {
		if ( strtolower( $u->user_login ) !== strtolower( (string) ( $r['login'] ?? '' ) ) ) return false;
		$born = strtotime( $u->user_registered . ' UTC' );
		$t    = floor( (float) ( $r['t'] ?? 0 ) );
		if ( $born && $born < $t - 2 ) return false;
		if ( ! empty( $r['id'] ) ) return (int) $r['id'] === (int) $u->ID;
		return $born && $born <= $t + ( empty( $r['later'] ) ? 10 : 600 );
	}

	/** QA r19 T3: whether account $uid ($login) was made by a test helper, so a helper may reset or remove it. */
	function efb_e2e_users_ours( $uid, $login ) {
		$u = get_user_by( 'id', (int) $uid );
		if ( ! $u ) return false;
		wp_cache_delete( efb_e2e_users_record_name( $u->user_login ), 'options' );
		$r = get_option( efb_e2e_users_record_name( $u->user_login ), null );
		return is_array( $r ) && efb_e2e_users_is( $r, $u );
	}

	/**
	 * QA r19 T3: the name a helper uses for the test account $login: $login itself when there is no such account or a
	 * helper made it; otherwise (the owner's account of that name) a new name of the run's own, never the owner's account.
	 */
	function efb_e2e_users_login( $login ) {
		$uid = username_exists( $login );
		if ( ! $uid || efb_e2e_users_ours( $uid, $login ) ) return (string) $login;
		for ( $i = 0; $i < 20; $i++ ) {
			$alt = sanitize_user( substr( (string) $login, 0, 50 ) . '_' . substr( md5( uniqid( (string) $login, true ) ), 0, 6 ) );
			if ( ! username_exists( $alt ) ) {
				if ( defined( 'STDERR' ) ) fwrite( STDERR, 'site-keep: note: this site has its own account ' . $login . '; it is left as it is, and the test uses a new account ' . $alt . " (removed when the test run ends).\n" );
				return $alt;
			}
		}
		return '';
	}

	/** $sweep false: only record (a keep start sweeps itself, after the stopped runs' work has ended). */
	function efb_e2e_users_track( $owner = 0, $sweep = true ) {
		if ( ! empty( $GLOBALS['efb_e2e_users_tracking'] ) ) return array();
		$GLOBALS['efb_e2e_users_tracking'] = true;
		$lines = $sweep ? efb_e2e_users_sweep() : array();
		if ( ! $owner ) {
			require_once __DIR__ . '/nq-park.php';
			$owner = efb_e2e_nq_owner_pid();
		}
		$owner = (int) $owner;
		// Before the account is made (a kill in between still leaves a record), only when it is a new one.
		add_filter( 'pre_user_login', static function ( $login ) use ( $owner ) {
			if ( '' !== (string) $login && ! username_exists( $login ) ) efb_e2e_users_note( $login, 0, $owner );
			return $login;
		}, PHP_INT_MAX );
		add_action( 'user_register', static function ( $id ) use ( $owner ) {
			$u = get_userdata( $id );
			if ( $u ) efb_e2e_users_note( $u->user_login, (int) $id, $owner );
		}, 0 );
		add_action( 'deleted_user', static function ( $id, $reassign = null, $user = null ) {
			global $wpdb;
			$login = is_object( $user ) && isset( $user->user_login ) ? strtolower( (string) $user->user_login ) : '';
			foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_user\\_%'" ) as $n ) { // phpcs:ignore
				$r = get_option( $n, null );
				// By id, or by name when the account was made by another process (a request) and its id never recorded.
				if ( is_array( $r ) && ( (int) ( $r['id'] ?? 0 ) === (int) $id || ( '' !== $login && empty( $r['id'] ) && strtolower( (string) ( $r['login'] ?? '' ) ) === $login ) ) ) delete_option( $n );
			}
		}, 10, 3 );
		return $lines;
	}

	/** The administrator who gets what a removed test account wrote: the first one that is not a recorded test account. */
	function efb_e2e_users_heir( $not ) {
		foreach ( get_users( array( 'role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC' ) ) as $a ) {
			if ( (int) $a->ID === (int) $not || null !== get_option( efb_e2e_users_record_name( $a->user_login ), null ) ) continue;
			return (int) $a->ID;
		}
		return 0;
	}

	function efb_e2e_users_sweep( $only = 0 ) {
		global $wpdb;
		$lines = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_user\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( ! is_array( $r ) || empty( $r['login'] ) ) { delete_option( $n ); continue; }
			if ( $only ? (int) ( $r['pid'] ?? 0 ) !== (int) $only : ( ! efb_e2e_site_stale( $r ) || efb_e2e_site_inflight_busy( (int) ( $r['pid'] ?? 0 ), true, 0 ) ) ) continue;
			$u = ! empty( $r['id'] ) ? get_user_by( 'id', (int) $r['id'] ) : get_user_by( 'login', (string) $r['login'] );
			if ( ! $u ) { delete_option( $n ); continue; } // never made, or already removed
			if ( ! efb_e2e_users_is( $r, $u ) ) {
				$lines[] = 'site-keep: note: the account ' . $u->user_login . ' was recorded as made by a test run (process ' . (int) ( $r['pid'] ?? 0 ) . '), but it is not the one that run made; it is left in place.';
				delete_option( $n );
				continue;
			}
			$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d", $u->ID ) ); // phpcs:ignore
			$heir  = efb_e2e_users_heir( $u->ID );
			if ( $posts && ! $heir ) {
				$lines[] = 'site-keep: note: the test account ' . $u->user_login . ' wrote ' . $posts . ' post(s) and the site has no other administrator to give them to; it is left in place.';
				delete_option( $n );
				continue;
			}
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$roles = implode( ', ', (array) $u->roles );
			wp_delete_user( $u->ID, $heir ? $heir : null );
			delete_option( $n );
			$lines[] = 'site-keep: removed the test account ' . $u->user_login . ( '' !== $roles ? ' (' . $roles . ')' : '' ) . ' that a test run made (process ' . (int) ( $r['pid'] ?? 0 ) . ( $only ? ', which has ended' : ', which has stopped' ) . ')'
				. ( $posts ? '; its ' . $posts . ' post(s) now belong to user ' . $heir : '' ) . '.';
		}
		return $lines;
	}
}
