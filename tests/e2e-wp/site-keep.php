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
 * QA r16 T4: a stopped run's snapshot is put back only where the site is still as that run left it. Each kept run
 *   records a fingerprint per item (each top-level key of the settings row, each option, each user meta key) when it
 *   keeps and after every ctl.php / wp-env.js wpEval call it makes (efb_e2e_site_touch(), through the environment
 *   variable EFB_E2E_KEEP_PID). An item that differs from that fingerprint was changed after the run stopped (by the
 *   owner): it stays as it is, is reported, and the run's start value is kept in efb_e2e_site_keeps_held.
 * QA r16 T3: every mu-plugin the test helpers write (wp-env.js captureMail) is recorded in wp-content/efb-e2e-made/
 *   <file>.json (process, start time, sha1). At the next start the ones whose run is gone are removed, only when the
 *   file is still exactly what the helper wrote; the messages they caught stay. Files not recorded are never touched.
 *
 * QA r17 T2: (A) a settings row whose values are all as before but whose bytes are not (a re-encode turned "\/" into
 *   "/") gets its original bytes back, and the report says so; (B) a change a run makes through HTTP (the browser,
 *   admin-ajax) after its last ctl call is the run's: while a run keeps the site, a small recorded mu-plugin
 *   (efb-e2e-keep-watch-<pid>.php, removed at release or by the next start like a mail capture) records at the end of
 *   every request how the site was left (efb_e2e_site_seen_<pid>), so every change made while the run was alive counts
 *   as the run's and is put back; only what changed after it stopped is the owner's.
 * QA r17 T1: the start also queues again the notifications a stopped run had parked (tests/e2e-wp/nq-park.php).
 * QA r17 T4: the temporary mu-plugins a test writes through f11-http-lib.php temp_mu() / wp-env.js tempMu() are recorded
 *   the same way (kind "temp") and removed like a mail capture once their run is gone.
 *
 * QA r18 T1 (two back-to-back SIGKILLs left a run's changes and accounts on the site):
 *   - a killed run that nobody has collected yet is a zombie for a while; it counted as alive, so the next run's start
 *     skipped it and then kept its changes as the owner's. A zombie is now a stopped run;
 *   - the next start waits (at most 60 s) until a stopped run's work is done: its helper processes (they carry
 *     EFB_E2E_KEEP_PID) and its requests (the watcher marks each one in efb-e2e-made/inflight/ while it runs), then
 *     waits a short quiet moment, so a change that work finishes late is still the run's and is put back;
 *   - a request that carries the mark of a run that has stopped (X-EFB-E2E-Run, or its browser's cookie efb_e2e_run) is refused,
 *     and a helper call of a run that has stopped and was already put back does nothing (ctl.php);
 *   - the accounts a test makes are recorded and removed once their run is gone (tests/e2e-wp/made-users.php).
 * QA r18 T2: an efb_e2e_site_seen_<pid> option nobody keeps any more (a request that ended after its run released)
 *   is removed by the next start.
 * QA r19 T3: what a run set up for itself (plan-gate switches, their mu-plugins, test forms with their entries) is
 *   taken away at its release and by the next start after a kill (tests/e2e-wp/made-scaffold.php).
 * QA r20 T4:
 *   - the keep also holds the settings row's e-mail, edit_by and date columns and the whole plan and licence state
 *     (efb_e2e_site_licence_names()), which a page load writes when it meets a test's plan;
 *   - what the owner changes while the run is alive stays, at the run's release and after a kill
 *     (tests/e2e-wp/site-owner.php); so do the owner's and the visitors' rows of the e-mail log;
 *   - the release looks at the site again once the requests that began before it have ended;
 *   - a settings row a run added (a site with fewer than three rows) is taken away again.
 *
 * QA r21 T1 / T2 (a test run is a guest on the site):
 *   - a run that keeps the site has a record (efb_e2e_run_<pid>, mu-plugins/efb-e2e-0guard.php): the helpers' switches,
 *     mocks and mail capture are there only for the processes that carry its mark, a switch it changed is put back at
 *     its release and by the next start after a kill, and whether it is alive is what that record says (its process
 *     tells only inside the same process namespace: a web server in a container sees no process of the run);
 *   - whose a process is, is decided at its start from its mark alone (efb_e2e_guest_run()); "cannot tell" is the
 *     owner's or a visitor's.
 *
 * Loaded inside WordPress (tests/e2e-wp/ctl.php site-snap | site-restore | site-keep | site-release). Local test site
 * only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_site_snap' ) ) {
	/**
	 * QA r21 T1: writes a file of the site's mu-plugins folder in one step: a visitor's request that starts at that moment
	 * loads the old file or the new one, never half of it (a PHP error on the owner's site).
	 */
	function efb_e2e_site_put_file( $dst, $bytes ) {
		$t = $dst . '.' . getmypid() . '.tmp';
		if ( strlen( $bytes ) === @file_put_contents( $t, $bytes ) && @rename( $t, $dst ) ) return true;
		@unlink( $t );
		return false;
	}

	/** The same for a helper mu-plugin of tests/e2e-wp/mu-plugins. */
	function efb_e2e_site_copy( $src, $dst ) {
		$b = @file_get_contents( $src );
		return false !== $b && efb_e2e_site_put_file( $dst, $b );
	}

	/** The settings and options a test may change (the owner's plan, settings, the test mail recorder). */
	function efb_e2e_site_names( array $extra ) {
		// QA r18 T2: also the verification settings, which the Settings screen's Save stores next to the row.
		// QA r20 T4: and the rest of the licence state: a page load that meets a test's plan or code writes the lapse cause
		// and the last check (Setting_Secrets::restore_pro(), efbFunction::is_efb_pro()). The request diagnostics: the
		// refused requests of a test are no news for the owner (a visitor's stay: efb_e2e_site_owner_end()).
		// QA r21 T5: the roles, with the emsfb_*_cap_added marks: an add-on a test switches on gives the administrators its
		// own capability once (Emsfb_stripe_payment, ...), which stayed on a site that never had the add-on.
		$base = array_merge( array( 'emsfb_settings', 'emsfb_verify_settings', 'efb_e2e_capture_mail', 'efb_e2e_mails', 'efb_e2e_mail_bodies', 'emsfb_request_health_v1', 'emsfb_pgw_efbmock', 'efb_dyn_keys', 'emsfb_%_cap_added', 'emsfb_own_%', $GLOBALS['wpdb']->prefix . 'user_roles' ), efb_e2e_site_licence_names() );
		if ( in_array( '!only', $extra, true ) ) $base = array(); // QA r17 T4: only the named items (efb_e2e_site_keep() with $with_row false)
		if ( in_array( 'WPLANG', $extra, true ) ) $base[] = 'emsfb_language_packs_%'; // QA r21 T4: what the plugin noted about the packs of the languages a test switched to
		$extra = array_diff( $extra, array( '!only' ) );
		return array_values( array_unique( array_filter( array_map( 'trim', array_merge( $base, $extra ) ), 'strlen' ) ) );
	}

	/** QA r20 T4: the options that hold the site's plan and licence state. */
	function efb_e2e_site_licence_names() {
		return array( 'emsfb_pro', 'emsfb_pro_activeCode', 'emsfb_pro_ac_date', 'emsfb_pro_confirmed', 'emsfb_pro_confirm', 'emsfb_license_info', 'emsfb_license_lapse_cause', 'emsfb_license_failed_since', 'emsfb_license_fail_reason' );
	}

	/**
	 * Whether option $n follows from another setting of the site and is written by any page load that meets it: the licence
	 * state from the plan and the code (QA r20 T4), what the plugin noted about the language packs from the site's language
	 * (QA r21 T3). What is written so from a test's plan or language is not the owner's change.
	 */
	function efb_e2e_site_follows( $n ) {
		return in_array( (string) $n, efb_e2e_site_licence_names(), true ) || 0 === strpos( (string) $n, 'emsfb_language_packs_' );
	}

	/** QA r20 T4: the columns of the settings row besides its id and setting. */
	function efb_e2e_site_row_cols() {
		return array( 'email', 'edit_by', 'date' );
	}

	/** $with_row false (QA r17 T4, a keep of only the named items): the settings row is not part of the snapshot. */
	function efb_e2e_site_snap( array $names, $with_row = true ) {
		global $wpdb;
		$busy = $GLOBALS['efb_e2e_site_busy'] ?? false;
		$GLOBALS['efb_e2e_site_busy'] = true; // the row as it is stored, not as the owner is shown it (site-view.php)
		$row  = $with_row ? $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A ) : null; // phpcs:ignore
		$GLOBALS['efb_e2e_site_busy'] = $busy;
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
			if ( false !== strpos( $n, '%' ) ) {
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
		// QA r20 T4: the row's other columns, which every settings write sets (set_setting_Emsfb(): the e-mail it was
		// given, the user who saved, the time). A helper's write left the owner's e-mail empty and edit_by 0.
		if ( $row ) {
			foreach ( efb_e2e_site_row_cols() as $c ) if ( array_key_exists( $c, $row ) ) $snap['row']['cols'][ $c ] = null === $row[ $c ] ? null : base64_encode( (string) $row[ $c ] );
		}
		if ( ! $with_row ) $snap['only'] = true;
		if ( $pat ) $snap['patterns'] = $pat;
		if ( $um ) $snap['usermeta'] = $um;
		return $snap;
	}

	/**
	 * QA r20 T4: a settings write (set_setting_Emsfb()) adds a row while the site has fewer than three, and the site reads
	 * the newest one: the snapshot went back into the owner's row while the row a test had added stayed the newest, so
	 * the test's settings stayed on. The rows $ids (each inserted by a test run itself: efb_e2e_made_setrow_<id>,
	 * made-scaffold.php) are taken away; what the newest of them holds goes into the row that was the newest before it,
	 * so nothing saved meanwhile is lost and the snapshot is then put back into the owner's own row.
	 */
	function efb_e2e_site_rows_fold( array $ids ) {
		global $wpdb;
		$t   = $wpdb->prefix . 'emsfb_setting';
		$ids = array_map( 'intval', $ids );
		$all = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM `{$t}` ORDER BY id" ) ); // phpcs:ignore
		$ids = array_values( array_intersect( $all, $ids ) );
		$own = array_values( array_diff( $all, $ids ) );
		if ( ! $ids || ! $own || min( $ids ) < min( $own ) ) return false; // a site with no row of its own keeps them
		$new = max( $all );
		return (bool) efb_e2e_site_quiet( static function () use ( $wpdb, $t, $ids, $own, $new ) {
			if ( in_array( $new, $ids, true ) ) {
				$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $new ), ARRAY_A ); // phpcs:ignore
				unset( $r['id'] );
				if ( false === $wpdb->update( $t, $r, array( 'id' => max( $own ) ) ) ) return false;
			}
			foreach ( $ids as $id ) $wpdb->delete( $t, array( 'id' => $id ) );
			return true;
		} );
	}

	/** QA r20 T4: folds the settings rows recorded for the runs $gone() is true for (see efb_e2e_site_rows_fold()). */
	function efb_e2e_site_rows_sweep( callable $gone ) {
		global $wpdb;
		$ids = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_setrow\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( is_array( $r ) && ! $gone( $r ) ) continue;
			if ( is_array( $r ) && ! empty( $r['id'] ) ) $ids[] = (int) $r['id'];
			delete_option( $n );
		}
		if ( ! $ids || ! efb_e2e_site_rows_fold( $ids ) ) return false;
		efb_e2e_site_settings_forget();
		return true;
	}

	/** Every cached copy of the settings goes (the row was written past the plugin). */
	function efb_e2e_site_settings_forget() {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		delete_transient( 'emsfb_settings_transient' );
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		if ( function_exists( 'get_setting_Emsfb' ) ) get_setting_Emsfb( '_clear_cache' );
	}

	function efb_e2e_site_put( array $want ) {
		global $wpdb;
		if ( ! isset( $want['options'] ) || ! is_array( $want['options'] ) ) return false;
		// The plugin's own settings lock: a Save of the owner reads and writes the row either before this or after it.
		$lock = ! empty( $want['row']['id'] ) && class_exists( 'efbFunction' ) && method_exists( 'efbFunction', 'settings_lock_efb' );
		if ( $lock ) \efbFunction::settings_lock_efb( true );
		$busy = ! empty( $GLOBALS['efb_e2e_site_busy'] );
		$GLOBALS['efb_e2e_site_busy'] = true; // this process' own watching (site-owner.php) is not about what is put back here
		if ( ! empty( $want['row']['id'] ) ) {
			$set = array();
			if ( isset( $want['row']['setting'] ) ) $set['setting'] = base64_decode( $want['row']['setting'] );
			foreach ( (array) ( $want['row']['cols'] ?? array() ) as $c => $v ) {
				if ( in_array( $c, efb_e2e_site_row_cols(), true ) ) $set[ $c ] = null === $v ? null : base64_decode( (string) $v ); // QA r20 T4
			}
			if ( $set ) {
				$wpdb->update( $wpdb->prefix . 'emsfb_setting', $set, array( 'id' => (int) $want['row']['id'] ) );
				// QA r20 T4: a newer row nobody recorded (a Save in the test's browser on a site with fewer than three rows)
				// is what the site reads: it says the same.
				$new = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}emsfb_setting" ); // phpcs:ignore
				if ( $new > (int) $want['row']['id'] ) $wpdb->update( $wpdb->prefix . 'emsfb_setting', $set, array( 'id' => $new ) );
			}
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
		$um = isset( $want['usermeta_of'] ) ? (array) $want['usermeta_of'] : array(); // of the named users only (the keep sweep)
		foreach ( isset( $want['usermeta'] ) ? (array) $want['usermeta'] : array() as $key => $rows ) $um[ $key ] = efb_e2e_site_um_diff( $key, (array) $rows, $want['t'] ?? 0 );
		foreach ( $um as $key => $users ) foreach ( (array) $users as $uid => $vals ) efb_e2e_site_um_put( (string) $key, (int) $uid, $vals );
		$GLOBALS['efb_e2e_site_busy'] = $busy;
		if ( $lock ) \efbFunction::settings_lock_efb( false );
		efb_e2e_site_settings_forget();
		return efb_e2e_site_is( $want );
	}

	/** The rows of a kept user meta key, [ user id, value ] each, as user id => its values. */
	function efb_e2e_site_um_by( array $rows ) {
		$o = array();
		foreach ( $rows as $r ) $o[ (int) $r[0] ][] = (string) $r[1];
		return $o;
	}

	/**
	 * QA r20 T4: the users whose value of user meta key $key differs from the snapshot's $rows: user id => its values in the
	 * snapshot (null: none). Not an account that is gone, nor one made since $t (the owner's, a visitor's or a test's own,
	 * which goes as a whole): the snapshot cannot know it, so its value is never the run's to take away.
	 */
	function efb_e2e_site_um_diff( $key, array $rows, $t = 0 ) {
		$now  = efb_e2e_site_um_by( efb_e2e_site_snap( array( 'usermeta:' . $key ), false )['usermeta'][ $key ] );
		$want = efb_e2e_site_um_by( $rows );
		$d    = array();
		foreach ( array_keys( $now + $want ) as $uid ) {
			if ( ( $now[ $uid ] ?? null ) === ( $want[ $uid ] ?? null ) ) continue;
			if ( efb_e2e_site_um_user( $uid, isset( $want[ $uid ] ) ? 0 : $t ) ) $d[ $uid ] = $want[ $uid ] ?? null;
		}
		return $d;
	}

	/** Whether user $uid is there and, with $t, was there before $t. */
	function efb_e2e_site_um_user( $uid, $t = 0 ) {
		global $wpdb;
		$reg = $wpdb->get_var( $wpdb->prepare( "SELECT user_registered FROM {$wpdb->users} WHERE ID = %d", $uid ) );
		return null !== $reg && ( ! $t || (int) strtotime( $reg . ' UTC' ) < (int) $t - 2 );
	}

	/** User $uid's values of $key as in a snapshot (null: none), in the rows that are there where it can. */
	function efb_e2e_site_um_put( $key, $uid, $vals ) {
		global $wpdb;
		if ( ! efb_e2e_site_um_user( $uid ) ) return;
		$vals = (array) $vals;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT umeta_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id", $uid, $key ) ) as $id ) {
			if ( $vals ) $wpdb->update( $wpdb->usermeta, array( 'meta_value' => base64_decode( array_shift( $vals ) ) ), array( 'umeta_id' => (int) $id ) );
			else $wpdb->delete( $wpdb->usermeta, array( 'umeta_id' => (int) $id ) );
		}
		foreach ( $vals as $v ) $wpdb->insert( $wpdb->usermeta, array( 'user_id' => $uid, 'meta_key' => $key, 'meta_value' => base64_decode( $v ) ) );
		wp_cache_delete( $uid, 'user_meta' );
	}

	/** Whether the site is as snapshot $want says (its row, columns, options and user meta). */
	function efb_e2e_site_is( array $want ) {
		$um_names = array_map( function ( $k ) { return 'usermeta:' . $k; }, array_keys( isset( $want['usermeta'] ) ? (array) $want['usermeta'] : array() ) );
		$now = efb_e2e_site_snap( array_merge( array_keys( $want['options'] ), isset( $want['patterns'] ) ? (array) $want['patterns'] : array(), $um_names ), empty( $want['only'] ) );
		foreach ( (array) ( $want['usermeta'] ?? array() ) as $k => $rows ) if ( efb_e2e_site_um_diff( $k, (array) $rows, $want['t'] ?? 0 ) ) return false;
		$row_ok = null === ( $want['row'] ?? null ) || ( $now['row'] && ( ! isset( $want['row']['setting'] ) || $now['row']['setting'] === $want['row']['setting'] ) );
		foreach ( (array) ( $want['row']['cols'] ?? array() ) as $c => $v ) $row_ok = $row_ok && ( $now['row']['cols'][ $c ] ?? null ) === $v;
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
			// QA r18 T1: a zombie (killed, not collected yet: `timeout -s KILL` leaves one for seconds) has stopped.
			if ( isset( $f[0] ) && in_array( $f[0], array( 'Z', 'X', 'x' ), true ) ) return '';
			return isset( $f[19] ) ? (string) $f[19] : null;
		}
		if ( function_exists( 'posix_kill' ) ) return @posix_kill( $pid, 0 ) ? null : '';
		return null;
	}

	/** Whether a kept snapshot's process is gone (or, when that cannot be told, the snapshot is over 6 hours old). */
	function efb_e2e_site_stale( array $k ) {
		// QA r21 T2: a run's own record tells it also in a web server's process namespace, where its process is not seen.
		$rec = function_exists( 'efb_e2e_guest_rec' ) ? efb_e2e_guest_rec( $k['pid'] ?? 0 ) : null;
		if ( null !== $rec && (string) ( $rec['start'] ?? '' ) === (string) ( $k['start'] ?? '' ) ) return ! efb_e2e_guest_live( $k['pid'], false );
		$now = efb_e2e_site_pid_start( $k['pid'] ?? 0 );
		if ( '' === $now ) return true;
		if ( null === $now || null === ( $k['start'] ?? null ) ) return microtime( true ) - (float) ( $k['t'] ?? 0 ) > 6 * 3600;
		return (string) $now !== (string) $k['start']; // the number was taken by another process
	}

	/** The items of a snapshot: 'row:<key>' per top-level settings key (or 'row' when the row is not JSON), 'option:<name>', 'usermeta:<key>#<user id>'. */
	function efb_e2e_site_items( array $snap ) {
		$i = array();
		if ( ! empty( $snap['row'] ) ) {
			$d = json_decode( base64_decode( (string) $snap['row']['setting'] ), true );
			if ( is_array( $d ) && $d && array_keys( $d ) !== range( 0, count( $d ) - 1 ) ) {
				foreach ( $d as $k => $v ) $i[ 'row:' . $k ] = $v;
			} else {
				$i['row'] = $snap['row']['setting'];
			}
		}
		foreach ( (array) ( $snap['row']['cols'] ?? array() ) as $c => $v ) $i[ 'settingcol:' . $c ] = $v; // QA r20 T4
		foreach ( (array) ( $snap['options'] ?? array() ) as $n => $v ) $i[ 'option:' . $n ] = $v;
		foreach ( (array) ( $snap['usermeta'] ?? array() ) as $k => $v ) foreach ( efb_e2e_site_um_by( (array) $v ) as $u => $vals ) $i[ 'usermeta:' . $k . '#' . $u ] = $vals; // QA r20 T4: user by user
		return $i;
	}

	function efb_e2e_site_hash( $v ) {
		return md5( (string) wp_json_encode( $v ) );
	}

	/** The fingerprint of each item of the site as it is now (for the names a run keeps). */
	function efb_e2e_site_fingerprint( array $names, $with_row = true ) {
		return array_map( 'efb_e2e_site_hash', efb_e2e_site_items( efb_e2e_site_snap( $names, $with_row ) ) );
	}

	/** The option that holds how process $pid left its kept items (QA r17: its own row, never a rewrite of the keeps list). */
	function efb_e2e_site_seen_name( $pid ) {
		return 'efb_e2e_site_seen_' . (int) $pid;
	}

	/**
	 * Records how process $pid's kept items look now: what it has left so far (QA r16 T4). $force (QA r18 T1): also when
	 * the run has just stopped, for its own helper call or request that was still running then (its change is the run's).
	 */
	function efb_e2e_site_touch( $pid, $force = false ) {
		global $wpdb;
		// Read fresh: another process (a request, a ctl call) may have changed them since this one started.
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'efb_e2e_site_keeps' ) ); // phpcs:ignore
		$keeps = null === $raw ? array() : maybe_unserialize( $raw );
		if ( ! is_array( $keeps ) || ! $keeps ) return false;
		$names = array();
		$row   = false;
		foreach ( $keeps as $k ) {
			if ( (int) ( $k['pid'] ?? 0 ) !== (int) $pid || ! isset( $k['names'] ) || ( ! $force && efb_e2e_site_stale( $k ) ) ) continue;
			$names = array_merge( $names, (array) $k['names'] );
			$row   = $row || empty( $k['snap']['only'] );
		}
		if ( ! $names ) return false;
		$fp   = efb_e2e_site_fingerprint( array_values( array_unique( $names ) ), $row );
		$name = efb_e2e_site_seen_name( $pid );
		wp_cache_delete( $name, 'options' );
		$was = get_option( $name, array() );
		if ( is_array( $was ) && isset( $was['seen'] ) && $was['seen'] === $fp ) return true;
		update_option( $name, array( 'seen' => $fp, 't' => microtime( true ) ) + ( isset( $was['after'] ) ? array( 'after' => $was['after'] ) : array() ), false );
		// QA r20 T4: the run released between the read above and this write: nobody would remove the record.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'efb_e2e_site_keeps' ) ); // phpcs:ignore
		foreach ( (array) ( null === $raw ? array() : maybe_unserialize( $raw ) ) as $k ) if ( (int) ( $k['pid'] ?? 0 ) === (int) $pid ) return true;
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
		wp_cache_delete( $name, 'options' );
		return false;
	}

	/** What process $pid's kept items looked like when it last recorded them (its own option, else the keeps list). */
	function efb_e2e_site_seen( array $k ) {
		$s = get_option( efb_e2e_site_seen_name( $k['pid'] ?? 0 ), null );
		if ( is_array( $s ) && isset( $s['seen'] ) && is_array( $s['seen'] ) ) return $s['seen'];
		return isset( $k['seen'] ) && is_array( $k['seen'] ) ? $k['seen'] : null;
	}

	/** The file name of the watcher mu-plugin of process $pid (QA r17 T2 B). */
	function efb_e2e_site_watch_file( $pid ) {
		return 'efb-e2e-keep-watch-' . (int) $pid . '.php';
	}

	/**
	 * QA r17 T2 B: writes the watcher mu-plugin of a kept run: at the end of every request (the browser, admin-ajax,
	 * REST, WP-Cron, a ctl call) it records how the run's kept items were left, so a change made while the run was
	 * alive is the run's. Recorded in efb-e2e-made/ like a mail capture (efb_e2e_site_mu_sweep() removes it once the run
	 * is gone, only when it is still exactly what was written). Returns false when it could not be written.
	 */
	function efb_e2e_site_watch( $pid ) {
		$mu   = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
		$file = efb_e2e_site_watch_file( $pid );
		// QA r18 T1: each request and helper process of the run is marked while it runs (efb_e2e_site_inflight_begin()), so a
		// stopped run's next start waits for it; it records how it left the site after everything else of the request
		// (a shutdown function added last); a request in the name of the run after the run stopped is refused.
		$src  = "<?php\n/* TEST ONLY (tests/e2e-wp/site-keep.php, QA r17 T2 / r18 T1 / r20 T4): while test run " . (int) $pid . " keeps this site, each request records how it left\n"
			. " * the kept settings, so the run's own changes are put back if it is stopped. Removed when the run ends (or by the next run). */\n"
			. "( static function () {\n"
			. "\t\$f = " . var_export( __FILE__, true ) . ";\n"
			. "\tif ( ! is_readable( \$f ) ) return;\n"
			. "\trequire_once \$f;\n"
			. "\tif ( ! function_exists( 'efb_e2e_site_inflight_begin' ) ) return;\n"
			. "\t\$m = efb_e2e_site_inflight_begin( " . (int) $pid . ", " . var_export( efb_e2e_site_pid_start( $pid ), true ) . " );\n"
			. "\tif ( false === \$m ) { if ( ! headers_sent() ) { status_header( 503 ); header( 'Content-Type: text/plain; charset=utf-8' ); } echo 'This test run has stopped; its request is not run.'; exit; }\n"
			. "\tif ( function_exists( 'efb_e2e_view_start' ) ) efb_e2e_view_start();\n"
			. "\tif ( '' === \$m ) return;\n"
			. "\t\$after = 0 === strpos( \$m, 'after:' );\n"
			. "\tif ( \$after ) { \$m = substr( \$m, 6 ); efb_e2e_site_after_watch( " . (int) $pid . " ); }\n"
			. "\telse efb_e2e_site_owner_watch( " . (int) $pid . " );\n"
			. "\tadd_action( 'shutdown', static function () use ( \$m, \$after ) {\n"
			. "\t\tregister_shutdown_function( static function () use ( \$m, \$after ) { try { if ( \$after ) efb_e2e_site_after_end( " . (int) $pid . ", \$m ); else efb_e2e_site_inflight_end( " . (int) $pid . ", \$m ); } catch ( \\Throwable \$e ) { /* the site is gone */ } } );\n"
			. "\t}, PHP_INT_MAX );\n"
			. "} )();\n";
		$dir = efb_e2e_site_made_dir();
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0777, true ) ) return false;
		if ( ! is_dir( $mu ) && ! @mkdir( $mu, 0777, true ) ) return false;
		// Recorded before it is written, so a kill between the two never leaves an unrecorded file.
		$rec = array( 'file' => $file, 'kind' => 'keep-watch', 'pid' => (int) $pid, 'start' => efb_e2e_site_pid_start( $pid ), 't' => microtime( true ), 'sha1' => sha1( $src ) );
		if ( false === @file_put_contents( $dir . '/' . $file . '.json', wp_json_encode( $rec ) ) ) return false;
		return efb_e2e_site_put_file( $mu . '/' . $file, $src );
	}

	/** Removes the watcher of process $pid when it is still what was written (its run ended). */
	function efb_e2e_site_unwatch( $pid ) {
		$mu   = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
		$file = efb_e2e_site_watch_file( $pid );
		$rec  = efb_e2e_site_made_dir() . '/' . $file . '.json';
		$r    = is_file( $rec ) ? json_decode( (string) @file_get_contents( $rec ), true ) : null;
		if ( is_file( $mu . '/' . $file ) && is_array( $r ) && isset( $r['sha1'] ) && sha1_file( $mu . '/' . $file ) === (string) $r['sha1'] ) @unlink( $mu . '/' . $file );
		if ( ! is_file( $mu . '/' . $file ) ) @unlink( $rec );
		$dir = efb_e2e_site_made_dir();
		if ( is_dir( $dir ) && ! glob( $dir . '/*' ) ) @rmdir( $dir );
	}

	/** Touches the run named by EFB_E2E_KEEP_PID when this PHP process ends (once per process). */
	function efb_e2e_site_touch_at_end() {
		$pid = (int) getenv( 'EFB_E2E_KEEP_PID' );
		if ( $pid < 1 || ! empty( $GLOBALS['efb_e2e_site_touch_hooked'] ) ) return;
		$GLOBALS['efb_e2e_site_touch_hooked'] = true;
		if ( function_exists( 'efb_e2e_guest_beat' ) ) efb_e2e_guest_beat( $pid ); // QA r21 T1: a sign of life of the run
		register_shutdown_function( function () use ( $pid ) { try { efb_e2e_site_touch( $pid, true ); } catch ( \Throwable $e ) { /* the site is gone */ } } ); // QA r18 T1: a helper call of the run is the run's
	}

	/** QA r18 T1: the folder of the marks of a kept run's requests and helper processes that are still running. */
	function efb_e2e_site_inflight_dir() {
		return efb_e2e_site_made_dir() . '/inflight';
	}

	/** The process namespace of this process ('' where that cannot be told). */
	function efb_e2e_site_ns() {
		static $ns = null;
		if ( null === $ns ) $ns = (string) @readlink( '/proc/self/ns/pid' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $ns;
	}

	/**
	 * Writes this process's mark. QA r21 T2: with a lock on it for as long as the process runs (the system lets go of it
	 * when the process ends or is killed): a process number says nothing in another process namespace. The mark gets its
	 * name when it is complete and locked, so nobody reads half of one.
	 */
	function efb_e2e_site_mark_put( $file, array $r ) {
		$h = @fopen( $file . '.tmp', 'w' ); // phpcs:ignore
		if ( ! $h ) return false;
		if ( flock( $h, LOCK_SH | LOCK_NB ) ) $r['ns'] = efb_e2e_site_ns();
		if ( ! fwrite( $h, json_encode( $r ) ) || ! fflush( $h ) || ! @rename( $file . '.tmp', $file ) ) { // phpcs:ignore
			fclose( $h );
			@unlink( $file . '.tmp' );
			return false;
		}
		$GLOBALS['efb_e2e_site_marks'][ $file ] = $h; // held until this process ends
		return true;
	}

	/** Whether the process of the mark $r (read from $file) is still running. */
	function efb_e2e_site_mark_runs( $file, array $r ) {
		if ( '' !== (string) ( $r['ns'] ?? '' ) && $r['ns'] !== efb_e2e_site_ns() ) {
			$h = @fopen( $file, 'r' ); // phpcs:ignore
			if ( ! $h ) return false; // its process took it away
			$free = flock( $h, LOCK_EX | LOCK_NB );
			fclose( $h );
			return ! $free;
		}
		$now = efb_e2e_site_pid_start( (int) ( $r['pid'] ?? 0 ) );
		return '' !== $now && ( null === $now || null === ( $r['start'] ?? null ) || (string) $now === (string) $r['start'] );
	}

	/** Whether the mark $r is this process's own or one of its parents'. */
	function efb_e2e_site_mark_mine( array $r, array $mine ) {
		return in_array( (string) ( $r['ns'] ?? '' ), array( '', efb_e2e_site_ns() ), true ) && in_array( (int) ( $r['pid'] ?? 0 ), $mine, true );
	}

	/**
	 * Removes the inflight folder (and efb-e2e-made) when they are empty. QA r21 T5: a mark whose process was killed after
	 * its run had been put back belongs to no run that would drop it: it goes here, when no start can wait for it any more.
	 */
	function efb_e2e_site_inflight_rmdir() {
		$dir = efb_e2e_site_inflight_dir();
		foreach ( (array) glob( $dir . '/*.json' ) as $f ) {
			$r = json_decode( (string) @file_get_contents( $f ), true );
			if ( ! is_array( $r ) || microtime( true ) - (float) ( $r['t'] ?? 0 ) < 60 ) continue;
			if ( ! efb_e2e_site_mark_runs( $f, $r ) ) @unlink( $f );
		}
		foreach ( (array) glob( $dir . '/*.json.tmp' ) as $f ) if ( time() - (int) @filemtime( $f ) > 60 ) @unlink( $f ); // killed while it wrote its mark
		if ( is_dir( $dir ) && ! glob( $dir . '/*' ) ) @rmdir( $dir );
		$made = efb_e2e_site_made_dir();
		if ( is_dir( $made ) && ! glob( $made . '/*' ) ) @rmdir( $made );
	}

	/**
	 * QA r18 T1: called by run $pid's watcher when a request or a WordPress process starts. Returns the mark of this
	 * process when it works for the run (a helper process of the run, which carries EFB_E2E_KEEP_PID; a request that
	 * starts while the run is alive), '' when it does not, and false for a request in the name of the run (X-EFB-E2E-Run)
	 * after the run stopped: nobody waits for it, so it is refused before it changes anything.
	 */
	function efb_e2e_site_inflight_begin( $pid, $start ) {
		$pid = (int) $pid;
		$dir = efb_e2e_site_inflight_dir();
		if ( ! is_dir( $dir ) ) @mkdir( $dir, 0777, true );
		$me   = (int) getmypid();
		$what = PHP_SAPI === 'cli' ? 'a helper process' : 'a request ' . ( isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : '' ) . ' ' . substr( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 0, 80 );
		$file = $dir . '/' . $pid . '-' . $me . '-' . substr( md5( uniqid( '', true ) ), 0, 10 ) . '.json';
		// The mark first, then the check: a start that saw the run gone and found no mark has nothing to miss here.
		$mark  = array( 'run' => $pid, 'pid' => $me, 'start' => efb_e2e_site_pid_start( $me ), 't' => microtime( true ), 'what' => $what,
			// The run's own by the mark it carries (its helper calls, its requests), or somebody else's that runs beside it.
			'own' => (int) getenv( 'EFB_E2E_KEEP_PID' ) === $pid || $pid === ( function_exists( 'efb_e2e_guest_claim' ) ? efb_e2e_guest_claim() : (int) ( $_SERVER['HTTP_X_EFB_E2E_RUN'] ?? 0 ) ) );
		$ok    = efb_e2e_site_mark_put( $file, $mark );
		$now   = efb_e2e_site_pid_start( $pid );
		$alive = '' !== $now && ( null === $now || null === $start || (string) $now === (string) $start );
		// QA r21 T2: the run's record tells (a web server in another process namespace sees no process of the run: every
		// request was then taken for one after the run, and the owner's Save made during the run was put back with it).
		if ( function_exists( 'efb_e2e_guest_live' ) && null !== efb_e2e_guest_rec( $pid ) ) $alive = efb_e2e_guest_live( $pid, false );
		if ( (int) getenv( 'EFB_E2E_KEEP_PID' ) === $pid || $alive ) {
			// A run killed while its request runs drops the connection: without this the request would be cut off at its
			// next output, before it records how it left the site (its change would then look like the owner's).
			if ( function_exists( 'ignore_user_abort' ) ) @ignore_user_abort( true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $ok ? $file : '';
		}
		if ( $pid === ( function_exists( 'efb_e2e_guest_claim' ) ? efb_e2e_guest_claim() : (int) ( $_SERVER['HTTP_X_EFB_E2E_RUN'] ?? 0 ) ) ) {
			if ( $ok ) @unlink( $file );
			efb_e2e_site_inflight_rmdir();
			return false;
		}
		// QA r20 T4: the run has stopped, its plan and settings are still on the site: what follows from them is not the
		// owner's change (efb_e2e_site_after_end()). The mark says so: no start waits for this one as for the run's work.
		if ( $ok ) efb_e2e_site_mark_put( $file, array( 't' => microtime( true ), 'after' => true ) + $mark );
		return 'after:' . ( $ok ? $file : '' );
	}

	/** QA r18 T1: the end of a marked request or process: records how it left the site for the run, then drops its mark. */
	function efb_e2e_site_inflight_end( $pid, $file ) {
		try { efb_e2e_view_settle(); } catch ( \Throwable $e ) { /* the site is gone */ }
		try { efb_e2e_site_owner_end( $pid ); } catch ( \Throwable $e ) { /* the site is gone */ } // QA r20 T4: what the owner changed is the owner's
		try { efb_e2e_site_touch( $pid, true ); } catch ( \Throwable $e ) { /* the site is gone */ }
		if ( $file ) @unlink( $file );
		efb_e2e_site_inflight_rmdir();
	}

	/** This process and its parents (never waited for: a start the stopped run itself began, a nested run). */
	function efb_e2e_site_inflight_mine() {
		$l   = array( (int) getmypid() );
		$pid = (int) getmypid();
		for ( $i = 0; $i < 16 && is_dir( '/proc/self' ); $i++ ) {
			$s = @file_get_contents( "/proc/{$pid}/stat" );
			if ( false === $s ) break;
			$f   = explode( ' ', substr( $s, strrpos( $s, ')' ) + 2 ) );
			$pid = isset( $f[1] ) ? (int) $f[1] : 0;
			if ( $pid <= 1 ) break;
			$l[] = $pid;
		}
		return $l;
	}

	/**
	 * QA r18 T1: what of run $pid is still running: its marked requests and WordPress processes (marks whose process is
	 * gone are dropped) and, with $env, any process that carries EFB_E2E_KEEP_PID=<pid> (a helper call the run started:
	 * its shell, wp-cli before WordPress loads). Never this process or its parents. Returns readable descriptions.
	 * QA r21 T2: with $since, not a visitor's or the owner's request that began after it: a web server in another process
	 * namespace takes the run for alive for a while, and on a site with visitors some request is always running.
	 */
	function efb_e2e_site_inflight_busy( $pid, $env = true, $since = null ) {
		$pid  = (int) $pid;
		$skip = efb_e2e_site_inflight_mine();
		$busy = array();
		foreach ( (array) glob( efb_e2e_site_inflight_dir() . '/' . $pid . '-*.json' ) as $f ) {
			$r = json_decode( (string) @file_get_contents( $f ), true );
			$p = is_array( $r ) ? (int) ( $r['pid'] ?? 0 ) : 0;
			if ( is_array( $r ) && efb_e2e_site_mark_mine( $r, $skip ) ) continue;
			if ( ! is_array( $r ) || ! efb_e2e_site_mark_runs( $f, $r ) ) {
				@unlink( $f ); // its process was killed
				continue;
			}
			if ( ! empty( $r['after'] ) ) continue; // QA r20 T4: a page load of the site itself, after the run stopped
			if ( null !== $since && false === ( $r['own'] ?? null ) && (float) ( $r['t'] ?? 0 ) > $since ) continue;
			$busy[ $p . ( $r['what'] ?? '' ) ] = (string) ( $r['what'] ?? 'a process' ) . ' (process ' . $p . ')';
		}
		if ( $env && is_dir( '/proc/self' ) ) {
			foreach ( (array) glob( '/proc/[0-9]*', GLOB_ONLYDIR ) as $d ) {
				$p = (int) basename( $d );
				if ( $p === $pid || in_array( $p, $skip, true ) || isset( $busy[ $p ] ) ) continue;
				$e = @file_get_contents( $d . '/environ' );
				if ( false === $e || false === strpos( $e, 'EFB_E2E_KEEP_PID=' . $pid ) || ! in_array( 'EFB_E2E_KEEP_PID=' . $pid, explode( "\0", $e ), true ) ) continue;
				if ( '' === efb_e2e_site_pid_start( $p ) ) continue; // a zombie
				$cmd = trim( str_replace( "\0", ' ', (string) @file_get_contents( $d . '/cmdline' ) ) );
				$busy[ $p ] = 'a helper process (process ' . $p . ': ' . ( strlen( $cmd ) > 70 ? substr( $cmd, 0, 67 ) . '...' : $cmd ) . ')';
			}
		}
		return array_values( $busy );
	}

	/**
	 * QA r18 T1: waits until nothing of the stopped runs $pids is still running, then (with $quiet) a short quiet moment
	 * (a request that was just starting), at most $cap seconds; returns report lines.
	 */
	function efb_e2e_site_inflight_wait( array $pids, $cap = 60, $env = true, $quiet_wait = true ) {
		$pids = array_values( array_unique( array_filter( array_map( 'intval', $pids ) ) ) );
		if ( ! $pids ) return array();
		$t0    = microtime( true );
		$quiet = ! $quiet_wait;
		$seen  = array();
		while ( true ) {
			$busy = array();
			foreach ( $pids as $p ) $busy = array_merge( $busy, efb_e2e_site_inflight_busy( $p, $env, $t0 ) );
			if ( $busy ) {
				$seen  = array_unique( array_merge( $seen, $busy ) );
				$quiet = ! $quiet_wait;
				if ( microtime( true ) - $t0 >= $cap ) {
					efb_e2e_site_inflight_rmdir();
					return array( 'site-keep: note: work of a test run that was stopped (process ' . implode( ', ', $pids ) . ') is still running after ' . (int) $cap . ' s: ' . implode( '; ', $busy ) . '. The site is put back now; a change it makes later counts as the owner\'s.' );
				}
				usleep( 200000 );
				continue;
			}
			if ( $quiet ) break;
			$quiet = true;
			usleep( 500000 );
		}
		efb_e2e_site_inflight_rmdir();
		if ( ! $seen ) return array();
		return array( sprintf( 'site-keep: waited %.1f s for the work a stopped test run (process %s) still had running (%s), so what it changed is put back too.', microtime( true ) - $t0, implode( ', ', $pids ), implode( '; ', array_slice( $seen, 0, 3 ) ) ) );
	}

	/**
	 * QA r20 T4: waits until the marked requests and processes of run $pid that started before $t have ended, at most $cap
	 * seconds. Not for later ones: on a site with visitors some request is always running.
	 */
	function efb_e2e_site_inflight_before( $pid, $t, $cap ) {
		$skip = efb_e2e_site_inflight_mine();
		$end  = microtime( true ) + $cap;
		do {
			$busy = false;
			foreach ( (array) glob( efb_e2e_site_inflight_dir() . '/' . (int) $pid . '-*.json' ) as $f ) {
				$r = json_decode( (string) @file_get_contents( $f ), true );
				if ( ! is_array( $r ) || (int) ( $r['pid'] ?? 0 ) < 1 || (float) ( $r['t'] ?? 0 ) > $t || efb_e2e_site_mark_mine( $r, $skip ) ) continue;
				if ( ! efb_e2e_site_mark_runs( $f, $r ) ) continue; // killed
				$busy = true;
				break;
			}
			if ( ! $busy ) return true;
			usleep( 30000 );
		} while ( microtime( true ) < $end );
		return false;
	}

	/** QA r18 T1: the processes of the kept runs that have stopped. */
	function efb_e2e_site_stale_pids() {
		wp_cache_delete( 'efb_e2e_site_keeps', 'options' );
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$out   = array();
		foreach ( is_array( $keeps ) ? $keeps : array() as $k ) if ( efb_e2e_site_stale( $k ) ) $out[] = (int) ( $k['pid'] ?? 0 );
		return $out;
	}

	/** QA r18 T1: whether run $pid has stopped and nothing of it is kept any more (its helper calls have nothing to do). */
	function efb_e2e_site_run_done( $pid ) {
		$pid = (int) $pid;
		if ( $pid < 1 || '' !== efb_e2e_site_pid_start( $pid ) ) return false;
		wp_cache_delete( 'efb_e2e_site_keeps', 'options' );
		foreach ( (array) get_option( 'efb_e2e_site_keeps', array() ) as $k ) if ( is_array( $k ) && (int) ( $k['pid'] ?? 0 ) === $pid ) return false;
		return true;
	}

	/** QA r18 T2: removes the efb_e2e_site_seen_<pid> options of runs nobody keeps any more (a request ended after its run released). */
	function efb_e2e_site_seen_tidy() {
		global $wpdb;
		wp_cache_delete( 'efb_e2e_site_keeps', 'options' );
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$kept  = array();
		foreach ( is_array( $keeps ) ? $keeps : array() as $k ) $kept[] = (int) ( $k['pid'] ?? 0 );
		$n = 0;
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_site\\_seen\\_%'" ) as $o ) { // phpcs:ignore
			if ( in_array( (int) substr( (string) $o, strlen( 'efb_e2e_site_seen_' ) ), $kept, true ) ) continue;
			delete_option( (string) $o );
			$n++;
		}
		foreach ( array_keys( efb_e2e_site_records( 'efb_e2e_site_owner_', static function ( $r ) use ( $kept ) { return ! in_array( (int) ( $r['run'] ?? 0 ), $kept, true ); } ) ) as $o ) delete_option( $o ); // QA r20 T4
		return $n;
	}

	/** A short readable form of an item's value for the report. */
	function efb_e2e_site_show( $v ) {
		if ( null === $v ) return '(none)';
		if ( is_array( $v ) && isset( $v['v'] ) && array_key_exists( 'a', $v ) ) $v = base64_decode( (string) $v['v'] );
		$s = is_string( $v ) ? $v : (string) wp_json_encode( $v );
		$s = function_exists( 'mb_substr' ) ? ( mb_strlen( $s, 'UTF-8' ) > 60 ? mb_substr( $s, 0, 57, 'UTF-8' ) . '...' : $s ) : ( strlen( $s ) > 60 ? substr( $s, 0, 57 ) . '...' : $s );
		return function_exists( 'wp_check_invalid_utf8' ) ? wp_check_invalid_utf8( $s, true ) : $s; // the report is JSON: never a cut character
	}

	function efb_e2e_site_row_has( array $snap, $key ) {
		$d = empty( $snap['row'] ) ? null : json_decode( base64_decode( (string) $snap['row']['setting'] ), true );
		return is_array( $d ) && array_key_exists( $key, $d );
	}

	/** The decoded values of a stored settings row (base64), or its bytes when it is not JSON (QA r17 T2 A). */
	function efb_e2e_site_row_value( $b64 ) {
		$raw = base64_decode( (string) $b64 );
		$d   = json_decode( $raw, true );
		if ( null === $d ) $d = json_decode( str_replace( '\\"', '"', $raw ), true ); // the plugin's escaped-quote form
		return null === $d ? $raw : $d;
	}

	/** SQL LIKE for an option name (% and _). */
	function efb_e2e_site_like( $name, $pattern ) {
		$re = '/^' . strtr( preg_quote( (string) $pattern, '/' ), array( '%' => '.*', '_' => '.' ) ) . '$/s';
		return (bool) preg_match( $re, (string) $name );
	}

	/**
	 * What the next start puts back for the stopped runs $stale (oldest first): part (for efb_e2e_site_put()), the items it
	 * puts back and those it leaves (each with its value from before the run), and the items as they are now.
	 */
	function efb_e2e_site_sweep_plan( array $stale ) {
		// QA r20 T4: what the owner changed while a run was alive is what goes back, not the value from before it.
		foreach ( $stale as $j => $k ) foreach ( $stale as $x ) $stale[ $j ]['snap'] = efb_e2e_site_owner_apply( (array) $stale[ $j ]['snap'], $x['pid'] ?? 0, $k['t'] ?? 0 );
		$names = array();
		foreach ( $stale as $k ) {
			$names = array_merge( $names, isset( $k['names'] ) ? (array) $k['names'] : array_keys( (array) ( $k['snap']['options'] ?? array() ) ) );
			foreach ( (array) ( $k['snap']['patterns'] ?? array() ) as $p ) $names[] = $p;
			foreach ( array_keys( (array) ( $k['snap']['usermeta'] ?? array() ) ) as $u ) $names[] = 'usermeta:' . $u;
		}
		$now  = efb_e2e_site_snap( array_values( array_unique( $names ) ) );
		$nowI = efb_e2e_site_items( $now );
		$want = array(); // item => the oldest stopped run's start value
		$left = array(); // item => what the stopped runs left it as (fingerprints)
		foreach ( $stale as $j => $k ) {
			$wI   = efb_e2e_site_items( (array) $k['snap'] );
			$seen = efb_e2e_site_seen( $k ); // QA r17 T2 B: the last record, also of a request the run made through HTTP
			// QA r21 T3: what the plugin's own upkeep wrote after the run stopped, from what the run had left (a gateway's test
			// keys moved to the add-on's own entry, the version), is the run's too (site-owner.php efb_e2e_site_after_note()).
			$rec  = get_option( efb_e2e_site_seen_name( $k['pid'] ?? 0 ), null );
			$up   = is_array( $rec ) && isset( $rec['after'] ) ? array_diff_key( (array) $rec['after'], array_flip( array_map( static function ( $n ) { return 'option:' . $n; }, efb_e2e_site_licence_names() ) ) ) : array();
			$keys = array_unique( array_merge( array_keys( $wI ), array_keys( (array) $seen ), array_keys( $up ) ) );
			foreach ( $keys as $key ) {
				if ( 0 === strpos( $key, 'settingcol:' ) && ! array_key_exists( $key, $wI ) ) continue; // a run of an older helper did not keep them
				if ( ! array_key_exists( $key, $want ) ) $want[ $key ] = $wI[ $key ] ?? null;
				if ( is_array( $seen ) ) $left[ $key ][] = $seen[ $key ] ?? efb_e2e_site_hash( null ); // not in it: the run had removed it
				if ( isset( $up[ $key ] ) ) $left[ $key ][] = $up[ $key ];
				if ( $j > 0 ) $left[ $key ][] = efb_e2e_site_hash( $wI[ $key ] ?? null ); // a later run's start: an earlier stopped run's change
			}
			// QA r20 T4: user meta of an account made after the run started is not the run's change of a kept value (a test's
			// account goes as a whole); of one that was there before, without a value then: it came after the run started.
			foreach ( array_unique( array_merge( $keys, array_keys( $nowI ) ) ) as $key ) {
				if ( 0 !== strpos( $key, 'usermeta:' ) || array_key_exists( $key, $wI ) ) continue;
				list( $mk, $mu ) = array_pad( explode( '#', substr( $key, 9 ), 2 ), 2, '' );
				if ( ! isset( $k['snap']['usermeta'][ $mk ] ) ) continue;
				if ( ! efb_e2e_site_um_user( (int) $mu, (float) ( $k['t'] ?? 0 ) ) ) { if ( ! isset( $want[ $key ] ) ) unset( $want[ $key ], $left[ $key ] ); }
				elseif ( ! array_key_exists( $key, $want ) ) $want[ $key ] = null;
			}
			// An option a kept pattern matches now that the run never had: it came after the run started.
			foreach ( (array) ( $k['snap']['patterns'] ?? array() ) as $p ) {
				foreach ( array_keys( $nowI ) as $key ) {
					if ( 0 === strpos( $key, 'option:' ) && ! array_key_exists( $key, $want ) && efb_e2e_site_like( substr( $key, 7 ), $p ) ) $want[ $key ] = null;
				}
			}
		}
		$put  = array();
		$kept = array();
		foreach ( $want as $key => $w ) {
			$hn = efb_e2e_site_hash( $nowI[ $key ] ?? null );
			if ( $hn === efb_e2e_site_hash( $w ) ) continue;
			if ( in_array( $hn, (array) ( $left[ $key ] ?? array() ), true ) ) $put[ $key ] = $w;
			elseif ( 0 !== strpos( $key, 'settingcol:' ) ) $kept[ $key ] = $w; // who saved the row last, and when, goes with the owner's later save
		}
		// QA r20 T4: licence options that page loads wrote after the run stopped, from the plan it had left (its lapse
		// cause, ...), follow the run's plan: they go back with it, unless the owner has changed the plan or the code since.
		if ( ! isset( $kept['row:package_type'] ) && ! isset( $kept['row:activeCode'] ) ) {
			foreach ( $stale as $k ) {
				$s = get_option( efb_e2e_site_seen_name( $k['pid'] ?? 0 ), null );
				foreach ( is_array( $s ) && isset( $s['after'] ) ? (array) $s['after'] : array() as $key => $h ) {
					if ( ! array_key_exists( $key, $kept ) || efb_e2e_site_hash( $nowI[ $key ] ?? null ) !== $h ) continue;
					$put[ $key ] = $kept[ $key ];
					unset( $kept[ $key ] );
				}
			}
		}
		// The owner has chosen another site language since: what the plugin noted about its packs goes with it.
		if ( array_key_exists( 'option:WPLANG', $kept ) ) foreach ( array_keys( $put ) as $key ) if ( 0 === strpos( $key, 'option:emsfb_language_packs_' ) ) unset( $put[ $key ] );
		$part    = array( 'row' => null, 'options' => array() );
		$rowPut  = array_values( array_filter( array_keys( $put ), function ( $k ) { return 0 === strpos( $k, 'row' ); } ) );
		$rowKept = array_values( array_filter( array_keys( $kept ), function ( $k ) { return 0 === strpos( $k, 'row' ); } ) );
		$oldest  = (array) $stale[0]['snap'];
		if ( $rowPut && ! empty( $now['row'] ) ) {
			if ( ! $rowKept && ! empty( $oldest['row'] ) ) {
				$part['row'] = array( 'id' => (int) $now['row']['id'], 'setting' => $oldest['row']['setting'] ); // byte for byte
			} elseif ( array_key_exists( 'row', $put ) ) {
				$part['row'] = array( 'id' => (int) $now['row']['id'], 'setting' => (string) $put['row'] );
			} else {
				$cur = json_decode( base64_decode( (string) $now['row']['setting'] ), true );
				if ( is_array( $cur ) ) {
					foreach ( $rowPut as $key ) {
						$sk = substr( $key, 4 );
						if ( null === $put[ $key ] && ! efb_e2e_site_row_has( $oldest, $sk ) ) unset( $cur[ $sk ] );
						else $cur[ $sk ] = $put[ $key ];
					}
					$part['row'] = array( 'id' => (int) $now['row']['id'], 'setting' => base64_encode( (string) wp_json_encode( $cur, JSON_UNESCAPED_UNICODE ) ) );
				}
			}
		}
		// QA r17 T2 A: every value of the row is as before the run, but its bytes are not (a re-encode turned "\/" into
		// "/"): the original bytes go back. The values are the same, so this changes nothing an owner could have set.
		$rowBytes = false;
		if ( ! $rowPut && ! $rowKept && ! empty( $now['row'] ) && ! empty( $oldest['row'] ) && (string) $now['row']['setting'] !== (string) $oldest['row']['setting']
			&& efb_e2e_site_row_value( $now['row']['setting'] ) === efb_e2e_site_row_value( $oldest['row']['setting'] ) ) {
			$part['row'] = array( 'id' => (int) $now['row']['id'], 'setting' => $oldest['row']['setting'] );
			$rowBytes    = true;
		}
		// QA r20 T4: the row's e-mail, edit_by and date columns, each put back like a key of the row.
		foreach ( $put as $key => $w ) {
			if ( 0 !== strpos( $key, 'settingcol:' ) || empty( $now['row'] ) ) continue;
			if ( null === $part['row'] ) $part['row'] = array( 'id' => (int) $now['row']['id'] );
			$part['row']['cols'][ substr( $key, 11 ) ] = $w;
		}
		// emsfb_settings is the plugin's copy of the settings row: when the row is put back whole, so is its copy.
		if ( $rowPut && ! $rowKept && array_key_exists( 'option:emsfb_settings', $kept ) ) {
			$put['option:emsfb_settings'] = $kept['option:emsfb_settings'];
			unset( $kept['option:emsfb_settings'] );
		}
		foreach ( $put as $key => $w ) {
			if ( 0 === strpos( $key, 'option:' ) ) $part['options'][ substr( $key, 7 ) ] = $w;
			if ( 0 === strpos( $key, 'usermeta:' ) ) { list( $mk, $mu ) = array_pad( explode( '#', substr( $key, 9 ), 2 ), 2, 0 ); $part['usermeta_of'][ $mk ][ (int) $mu ] = $w; }
		}
		return compact( 'part', 'put', 'kept', 'nowI', 'rowBytes' );
	}

	/**
	 * Puts back the snapshots of runs that were stopped, item by item: an item is put back (to the oldest stopped
	 * run's value) only when it is still as a stopped run left it; otherwise it stays as it is now, is reported, and
	 * the run's start value is kept in efb_e2e_site_keeps_held. Returns array( count, report lines ).
	 */
	function efb_e2e_site_sweep_report( $final = true ) {
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		if ( ! is_array( $keeps ) || ! $keeps ) return array( 0, array() );
		$stale = array_values( array_filter( $keeps, 'efb_e2e_site_stale' ) );
		if ( ! $stale ) return array( 0, array() );
		usort( $stale, function ( $a, $b ) { return ( $a['t'] ?? 0 ) <=> ( $b['t'] ?? 0 ); } ); // oldest first
		list( 'part' => $part, 'put' => $put, 'kept' => $kept, 'nowI' => $nowI, 'rowBytes' => $rowBytes ) = efb_e2e_site_sweep_plan( $stale );
		if ( $put || $rowBytes ) efb_e2e_site_put( $part );
		$label = function ( $key ) {
			if ( 'row' === $key ) return 'the settings row';
			if ( 0 === strpos( $key, 'settingcol:' ) ) return 'the settings row\'s ' . substr( $key, 11 ) . ' column';
			if ( 0 === strpos( $key, 'row:' ) ) return substr( $key, 4 ) . ' (settings)';
			if ( 0 === strpos( $key, 'option:' ) ) return substr( $key, 7 );
			return 'user meta ' . str_replace( '#', ' of user ', substr( $key, 9 ) );
		};
		$pids  = implode( ', ', array_map( function ( $k ) { return (string) ( $k['pid'] ?? '?' ); }, $stale ) );
		$lines = array();
		if ( $put ) $lines[] = 'site-keep: a test run that was stopped (process ' . $pids . ') had changed the site; put back as it was before that run: ' . implode( ', ', array_map( $label, array_keys( $put ) ) ) . '.';
		if ( $rowBytes ) $lines[] = 'site-keep: a test run that was stopped (process ' . $pids . ') had stored the settings row again with the same values in another form (for example "/" for "\\/"); its original bytes are put back.';
		if ( ! $final ) return array( count( $stale ), $lines );
		if ( $kept ) {
			$lines[] = 'site-keep: changed again after that run stopped, so kept as it is now (not put back): '
				. implode( '; ', array_map( function ( $key ) use ( $kept, $label, $nowI ) { return $label( $key ) . ' = ' . efb_e2e_site_show( $nowI[ $key ] ?? null ) . ' (before the run: ' . efb_e2e_site_show( $kept[ $key ] ) . ')'; }, array_keys( $kept ) ) )
				. '. The values from before the run are kept in the option efb_e2e_site_keeps_held.';
			$held   = get_option( 'efb_e2e_site_keeps_held', array() );
			$held   = is_array( $held ) ? $held : array();
			$held[] = array( 'pids' => $pids, 't' => microtime( true ), 'kept' => $kept );
			update_option( 'efb_e2e_site_keeps_held', array_slice( $held, -20 ), false );
		}
		foreach ( $stale as $k ) delete_option( efb_e2e_site_seen_name( $k['pid'] ?? 0 ) );
		foreach ( $stale as $k ) efb_e2e_site_owner_forget( $k['pid'] ?? 0 );
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$rest  = array_values( array_filter( is_array( $keeps ) ? $keeps : array(), function ( $k ) { return ! efb_e2e_site_stale( $k ); } ) );
		if ( $rest ) update_option( 'efb_e2e_site_keeps', $rest, false );
		else delete_option( 'efb_e2e_site_keeps' );
		return array( count( $stale ), $lines );
	}

	/**
	 * QA r20 T4: the stopped runs' changes are put back, then looked at again once the page loads that began before that
	 * have ended (one of them may still write what follows from a run's plan). Returns what efb_e2e_site_sweep_report() does.
	 */
	function efb_e2e_site_sweep_twice() {
		$pids = efb_e2e_site_stale_pids();
		if ( ! $pids ) return array( 0, array() );
		$first = efb_e2e_site_sweep_report( false );
		$t     = microtime( true );
		foreach ( $pids as $p ) efb_e2e_site_inflight_before( $p, $t, 10 );
		wp_cache_flush();
		$r    = efb_e2e_site_sweep_report();
		$r[1] = array_merge( $first[1], array_values( array_diff( $r[1], $first[1] ) ) );
		return $r;
	}

	/** Puts back the snapshots of runs that were stopped (see efb_e2e_site_sweep_report()); returns how many. */
	function efb_e2e_site_sweep() {
		$r = efb_e2e_site_sweep_report();
		return $r[0];
	}

	/** The folder of the records of the mu-plugins the test helpers wrote (QA r16 T3). */
	function efb_e2e_site_made_dir() {
		return WP_CONTENT_DIR . '/efb-e2e-made';
	}

	/**
	 * Removes the mu-plugins a test helper wrote for a run that is gone (a SIGKILL left them), only when the file is
	 * still exactly what the helper wrote; the folder of caught mail stays. Returns report lines.
	 */
	function efb_e2e_site_mu_sweep() {
		$lines = array();
		$dir   = efb_e2e_site_made_dir();
		$mu    = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
		$known = array();
		$kept  = efb_e2e_site_stale_pids();
		foreach ( is_dir( $dir ) ? (array) glob( $dir . '/*.json' ) : array() as $rec ) {
			$r = json_decode( (string) @file_get_contents( $rec ), true );
			if ( ! is_array( $r ) || empty( $r['file'] ) ) continue;
			$file = $mu . '/' . basename( (string) $r['file'] ); // only in mu-plugins, never elsewhere
			$known[ basename( $file ) ] = true;
			if ( ! efb_e2e_site_stale( $r ) ) continue;
			if ( 'keep-watch' === ( $r['kind'] ?? '' ) && in_array( (int) ( $r['pid'] ?? 0 ), $kept, true ) ) continue; // QA r20 T4: still needed until its run's changes are put back
			if ( is_file( $file ) ) {
				if ( ! isset( $r['sha1'] ) || sha1_file( $file ) !== (string) $r['sha1'] ) {
					$lines[] = 'site-keep: ' . basename( $file ) . ' was written by a test run that was stopped, but it was changed since; it is left in place. Remove it by hand if it is not wanted' . ( in_array( $r['kind'] ?? '', array( 'keep-watch', 'temp', 'scaffold' ), true ) ? '.' : ' (while it is there the site\'s mail may be diverted).' );
					continue; // its record stays: reported again next time
				}
				@unlink( $file );
				if ( 'keep-watch' === ( $r['kind'] ?? '' ) ) {
					$lines[] = 'site-keep: removed the watcher ' . basename( $file ) . ' left by a test run that was stopped (process ' . (int) ( $r['pid'] ?? 0 ) . ').';
				} elseif ( 'scaffold' === ( $r['kind'] ?? '' ) ) {
					$lines[] = 'site-keep: removed the test mu-plugin ' . basename( $file ) . ' that a test run copied (process ' . (int) ( $r['pid'] ?? 0 ) . ', which has stopped or ended).';
				} elseif ( 'temp' === ( $r['kind'] ?? '' ) ) {
					$lines[] = 'site-keep: removed the temporary mu-plugin ' . basename( $file ) . ' left by a test run that was stopped (process ' . (int) ( $r['pid'] ?? 0 ) . ').';
				} else {
					$lines[] = 'site-keep: removed the mail capture ' . basename( $file ) . ' left by a test run that was stopped (process ' . (int) ( $r['pid'] ?? 0 ) . '), so the site sends its mail again.'
						. ( ! empty( $r['dir'] ) && is_dir( (string) $r['dir'] ) ? ' The messages it caught are kept in ' . $r['dir'] . '.' : '' );
				}
			}
			@unlink( $rec );
		}
		if ( is_dir( $dir ) && ! glob( $dir . '/*' ) ) @rmdir( $dir );
		foreach ( is_dir( $mu ) ? (array) glob( $mu . '/efb-test-mail-capture-*.php' ) : array() as $f ) {
			if ( empty( $known[ basename( $f ) ] ) ) $lines[] = 'site-keep: note: ' . basename( $f ) . ' in mu-plugins was not written by this helper (or by an older one); left as it is. While it is there the site\'s mail may be diverted.';
		}
		return $lines;
	}

	/**
	 * QA r21 T1: the guard (mu-plugins/efb-e2e-0guard.php) is on the site and is today's, and so is every helper
	 * mu-plugin that is there in a form from before r21 (it would act for the owner and visitors too); the suite's own
	 * efb-e2e.php, which a site has from its set-up, is kept current. Command line only.
	 */
	function efb_e2e_guest_install() {
		$src = __DIR__ . '/mu-plugins/efb-e2e-0guard.php';
		$mu  = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
		if ( ! is_readable( $src ) ) return;
		if ( ! function_exists( 'efb_e2e_guest_run' ) ) require_once $src;
		if ( 'cli' !== PHP_SAPI || ( ! is_dir( $mu ) && ! @mkdir( $mu, 0777, true ) ) ) return;
		$dst = $mu . '/efb-e2e-0guard.php';
		if ( ! is_file( $dst ) || sha1_file( $dst ) !== sha1_file( $src ) ) efb_e2e_site_copy( $src, $dst );
		foreach ( (array) glob( __DIR__ . '/mu-plugins/efb-e2e*.php' ) as $f ) {
			$dst = $mu . '/' . basename( $f );
			if ( ! is_file( $dst ) ) continue;
			if ( 'efb-e2e.php' === basename( $f ) ? sha1_file( $dst ) !== sha1_file( $f ) : false === strpos( (string) @file_get_contents( $dst ), 'efb_e2e_guest_' ) ) efb_e2e_site_copy( $f, $dst );
		}
	}

	/**
	 * QA r21 T1: a stand-in (a fake provider, a mock, the mail capture) is there for a marked run's requests only. A helper
	 * call that turns one on for nobody ends here and says so: the requests after it would go to the real provider.
	 */
	function efb_e2e_guest_need_run() {
		if ( 'cli' !== PHP_SAPI || ( efb_e2e_guest_run() && null !== efb_e2e_guest_rec( efb_e2e_guest_run() ) ) ) return;
		$no = static function ( $n, $v ) {
			if ( ! $v || ! efb_e2e_guest_switch( $n ) || ! preg_match( '/fake|mock|capture|mailer/', (string) $n ) ) return;
			$m = 'REFUSED: ' . $n . ' is there only for the requests of a test run, and this call belongs to none: what you send next would reach the real provider. '
				. 'Start it from a run that keeps the site (tests/e2e-wp/README.md, "A test run is a guest").';
			fwrite( STDERR, $m . "\n" );
			echo "\n" . wp_json_encode( array( 'error' => $m ) ) . "\n";
			exit( 1 );
		};
		add_action( 'add_option', $no, 1, 2 );
		add_action( 'update_option', static function ( $n, $old, $v ) use ( $no ) { $no( $n, $v ); }, 1, 3 );
	}

	/** QA r21 T1: what a run asked of a real provider while no stand-in answered (efb_e2e_guest_refuse()), one line each. */
	function efb_e2e_guest_refusals( $run ) {
		$o = array();
		foreach ( function_exists( 'efb_e2e_guest_refused' ) ? efb_e2e_guest_refused( $run ) : array() as $h ) $o[] = 'mail' === $h
			? 'REFUSED: a mail of this run was not sent: the mail capture was off.'
			: 'REFUSED: this run asked ' . $h . ' for something and no stand-in answered; nothing was sent.';
		return $o;
	}

	/** QA r21 T1: puts back the helpers' switches of the runs that have stopped (their records: efb_e2e_guest_runs()); report lines. */
	function efb_e2e_guest_sweep() {
		if ( ! function_exists( 'efb_e2e_guest_runs' ) ) return array();
		$lines = array();
		$kept  = array();
		$GLOBALS['efb_e2e_guest_closing'] = true;
		foreach ( (array) get_option( 'efb_e2e_site_keeps', array() ) as $k ) if ( is_array( $k ) ) $kept[] = (int) ( $k['pid'] ?? 0 );
		foreach ( efb_e2e_guest_runs() as $r ) {
			if ( in_array( (int) $r['pid'], $kept, true ) || ! efb_e2e_site_stale( $r ) ) continue;
			$sw = efb_e2e_guest_close( $r['pid'] );
			if ( $sw ) $lines[] = 'site-keep: a test run that was stopped (process ' . (int) $r['pid'] . ') had left test switches on; put back as before that run: ' . implode( ', ', $sw ) . '. They had stopped by themselves: only that run\'s own requests saw them.';
		}
		$GLOBALS['efb_e2e_guest_closing'] = false;
		return $lines;
	}

	/**
	 * QA r21 T1: what the helpers' recorders of an earlier run (or of the helpers from before r21, which caught every
	 * visitor's mail) still hold, addresses and texts, is not kept; while another run is alive its recorders stay.
	 * Returns a line about the switches that are on without a run.
	 */
	function efb_e2e_guest_recorders() {
		if ( ! function_exists( 'efb_e2e_guest_runs' ) || get_option( 'efb_e2e_site_keeps', array() ) || efb_e2e_guest_runs() ) return array();
		$was = ! empty( $GLOBALS['efb_e2e_guest_closing'] );
		$GLOBALS['efb_e2e_guest_closing'] = true;
		foreach ( array( 'mails', 'mail_bodies', 'f07_mails', 'f21_mails', 'sms', 'acl_hook_log', 'f12_http', 'f20_events' ) as $n ) delete_option( 'efb_e2e_' . $n );
		$GLOBALS['efb_e2e_guest_closing'] = $was;
		// A switch that is on without a run: set by hand, or left by the helpers from before r21, which kept no record of it.
		// Nobody can tell which, so it stays; but the tests would answer differently, so it is said.
		$on = array();
		foreach ( (array) $GLOBALS['wpdb']->get_results( "SELECT option_name, option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'efb\\_%'", ARRAY_A ) as $o ) if ( efb_e2e_guest_switch( $o['option_name'] ) && in_array( $o['option_value'], array( '1', 'yes', 'on' ), true ) ) $on[] = $o['option_name']; // phpcs:ignore
		return $on ? array( 'site-keep: note: test switches are on that no test run has recorded: ' . implode( ', ', $on ) . '. Visitors do not see them, the tests do. If you did not set them: wp option delete ' . implode( ' ', $on ) ) : array();
	}

	/** $with_row false (QA r17 T4): keep only the named items (a run that only switches the language), not the settings row. */
	function efb_e2e_site_keep( $pid, array $names, $with_row = true ) {
		// QA r18 T1: first the stopped runs' helper calls and requests that are still running finish, so what they change
		// is theirs (put back below), not the owner's.
		efb_e2e_guest_install(); // QA r21 T1: the helpers' switches are there for the runs' own processes only
		$wait  = efb_e2e_site_inflight_wait( efb_e2e_site_stale_pids() );
		efb_e2e_site_rows_sweep( 'efb_e2e_site_stale' ); // QA r20 T4: the settings rows a stopped run added
		$swept = efb_e2e_site_sweep_twice();
		$mu    = efb_e2e_site_mu_sweep(); // after it: the watcher tells what page loads still wrote from the run's plan
		$mails = efb_e2e_site_mail_sweep( 'efb_e2e_site_stale' );
		if ( $mails ) $swept[1][] = 'site-keep: took ' . $mails . ' row(s) that a stopped test run had added out of the e-mail log.';
		// QA r17 T1: the notifications a stopped run had parked are queued again.
		require_once __DIR__ . '/nq-park.php';
		$nq = efb_e2e_nq_sweep();
		if ( '' !== $nq ) $swept[1][] = $nq;
		// QA r18 T1: the accounts that stopped runs made; QA r18 T2: bookkeeping nobody keeps any more.
		require_once __DIR__ . '/made-users.php';
		$swept[1] = array_merge( $swept[1], efb_e2e_users_sweep() );
		// QA r19 T3: the plan-gate switches and test forms of stopped runs.
		require_once __DIR__ . '/made-scaffold.php';
		$swept[1] = array_merge( $swept[1], efb_e2e_scaffold_sweep() );
		// QA r21 T1: the switches a stopped run had changed (efb_e2e_f11_fail_insert, a mock, the mail capture with what
		// it caught) go back as they were before it. They had stopped by themselves: only its own requests saw them.
		$swept[1] = array_merge( $swept[1], efb_e2e_guest_sweep() );
		$swept[1] = array_merge( $swept[1], efb_e2e_guest_recorders() );
		delete_option( efb_e2e_site_seen_name( $pid ) );
		efb_e2e_site_seen_tidy();
		if ( function_exists( 'efb_e2e_guest_open' ) ) efb_e2e_guest_open( $pid ); // before the snapshot: from now on this run's mark counts
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$keeps = is_array( $keeps ) ? $keeps : array();
		$n     = count( $keeps );
		$t     = microtime( true );
		$put   = function () use ( &$keeps, $n, $pid, $names, $with_row, $t ) {
			$snap        = efb_e2e_site_snap( $names, $with_row );
			$keeps[ $n ] = array( 'pid' => (int) $pid, 'start' => efb_e2e_site_pid_start( $pid ), 't' => $t, 'names' => array_values( $names ), 'seen' => array_map( 'efb_e2e_site_hash', efb_e2e_site_items( $snap ) ), 'snap' => $snap );
			update_option( 'efb_e2e_site_keeps', $keeps, false ); // before the test changes anything
			return $snap;
		};
		$snap  = $put();
		$watch = efb_e2e_site_watch( $pid );
		// QA r20 T4: an owner's Save that began before the watcher was there is not seen by it. The test changes nothing
		// before this call returns, so what differs a moment later is the owner's: the snapshot is taken again.
		usleep( 250000 );
		wp_cache_flush();
		if ( ! efb_e2e_site_is( $snap ) ) $snap = $put();
		if ( ! $watch ) $swept[1][] = 'site-keep: note: the watcher mu-plugin could not be written; a change this run makes only through HTTP is treated as the owner\'s if the run is killed.';
		$snap['stale_restored'] = $swept[0];
		$snap['report']         = array_merge( $wait, $mu, $swept[1] );
		return $snap;
	}

	/** What goes back for the kept snapshots $mine (oldest first): the oldest value of every item, with what the owner changed since laid over it. */
	function efb_e2e_site_want( array $mine ) {
		$w = null;
		foreach ( $mine as $k ) {
			$s = efb_e2e_site_owner_apply( (array) $k['snap'], $k['pid'] ?? 0, $k['t'] ?? 0 );
			if ( null === $w ) { $w = $s; $w['t'] = (float) ( $k['t'] ?? 0 ); continue; } // t: accounts made since are not in it
			$w['options'] += (array) $s['options'];
			if ( ! empty( $s['usermeta'] ) ) $w['usermeta'] = (array) ( $w['usermeta'] ?? array() ) + $s['usermeta'];
			if ( ! empty( $s['patterns'] ) ) $w['patterns'] = array_values( array_unique( array_merge( (array) ( $w['patterns'] ?? array() ), $s['patterns'] ) ) );
			if ( empty( $w['row'] ) && ! empty( $s['row'] ) ) $w['row'] = $s['row'];
			if ( empty( $s['only'] ) ) unset( $w['only'] );
		}
		return $w;
	}

	/** Puts back what process $pid kept (its first snapshot) and forgets it. */
	function efb_e2e_site_release( $pid ) {
		$GLOBALS['efb_e2e_guest_closing'] = true; // QA r21 T1: what is put back from here on is no change of the run
		// QA r18 T1/T2: a request of this run that is still running (a browser page) ends first (at most 10 s), so it
		// neither changes the site after it is put back nor leaves its bookkeeping behind. QA r20 T4: only the requests
		// that started before now; on a site with visitors some request is always running.
		efb_e2e_site_inflight_before( $pid, microtime( true ), 10 );
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$keeps = is_array( $keeps ) ? $keeps : array();
		$mine  = array_values( array_filter( $keeps, function ( $k ) use ( $pid ) { return (int) ( $k['pid'] ?? 0 ) === (int) $pid; } ) );
		if ( ! $mine ) { efb_e2e_site_unwatch( $pid ); return array( 'same' => false, 'error' => 'nothing kept for this process' ); }
		usort( $mine, function ( $a, $b ) { return ( $a['t'] ?? 0 ) <=> ( $b['t'] ?? 0 ); } ); // the oldest first
		$is_mine = function ( $r ) use ( $pid ) { return (int) ( $r['pid'] ?? 0 ) === (int) $pid; };
		// QA r20 T4: a page load that began while the test's plan or settings were on may still write what follows from
		// them (a lapse cause, another plan) after they are put back, and an owner's Save may be under way: once those
		// requests have ended, the site is looked at again.
		for ( $i = 0; $i < 4; $i++ ) {
			efb_e2e_site_rows_sweep( $is_mine );
			$same = efb_e2e_site_put( efb_e2e_site_want( $mine ) );
			efb_e2e_site_inflight_before( $pid, microtime( true ), 10 );
			wp_cache_flush();
			if ( $same && efb_e2e_site_is( efb_e2e_site_want( $mine ) ) ) break;
		}
		$left = array_values( array_filter( $keeps, function ( $k ) use ( $pid ) { return (int) ( $k['pid'] ?? 0 ) !== (int) $pid; } ) );
		if ( $left ) update_option( 'efb_e2e_site_keeps', $left, false );
		else delete_option( 'efb_e2e_site_keeps' );
		delete_option( efb_e2e_site_seen_name( $pid ) );
		efb_e2e_site_owner_forget( $pid ); // QA r20 T4
		efb_e2e_site_mail_sweep( $is_mine );
		efb_e2e_site_unwatch( $pid ); // QA r17 T2 B
		// QA r18 T1: the accounts this run made go with it.
		require_once __DIR__ . '/made-users.php';
		$gone = efb_e2e_users_sweep( $pid );
		// QA r19 T3: and what it set up for itself (plan-gate switches, their mu-plugins, test forms with their entries).
		require_once __DIR__ . '/made-scaffold.php';
		$gone = array_merge( $gone, efb_e2e_scaffold_sweep( $pid ) );
		// QA r21 T1: the helpers' switches this run changed are again what they were, and its mark counts no longer.
		$refused = efb_e2e_guest_refusals( $pid );
		if ( function_exists( 'efb_e2e_guest_close' ) ) efb_e2e_guest_close( $pid );
		// QA r20: the mark of a request whose server process was killed (test-notify-kill-r13.php) goes too.
		efb_e2e_site_inflight_busy( $pid, false );
		efb_e2e_site_inflight_rmdir();
		return ( $gone ? array( 'same' => $same, 'report' => $gone ) : array( 'same' => $same ) ) + ( $refused ? array( 'refused' => $refused ) : array() );
	}
}

require_once __DIR__ . '/site-owner.php'; // QA r20 T4: what the owner changes while a run keeps the site stays
require_once __DIR__ . '/site-view.php'; // QA r21: the owner and the visitors are shown the site as it will be put back
if ( ! function_exists( 'efb_e2e_guest_run' ) && is_readable( __DIR__ . '/mu-plugins/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/mu-plugins/efb-e2e-0guard.php'; // QA r21 T1
