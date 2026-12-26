<?php
/**
 * QA r20 T4 (decision 23 on test sites): while a test run keeps the site, tells what the run changes from what the owner
 * changes meanwhile (a Save in wp-admin, a WP-CLI command). The run's release and the clean-up after a kill put the
 * run's changes back; before, the owner's Save made during a run was put back with them.
 *
 *  - Whose a process is (efb_e2e_site_is_run()): the run's when it carries the run's mark, decided at its start: WP-CLI
 *    started by the run (EFB_E2E_KEEP_PID), a request with X-EFB-E2E-Run of a run that is alive (the test libraries
 *    and the browsers they start send it). QA r21 T2: when that cannot be told, the owner's or a visitor's.
 *  - What the owner changed: only what the owner's own process wrote, statement by statement (the keys of the settings
 *    row before and after its write, the options and user meta of its update hooks), never "what differs now". The record
 *    (option efb_e2e_site_owner_<run>_<id>) is laid over the run's snapshot before anything is put back
 *    (efb_e2e_site_owner_apply()), so the owner's value stays also when the run writes the item again.
 *  - Not the owner's: the plan and licence options that a page load itself writes when it meets a test's plan
 *    (Setting_Secrets::restore_pro(), is_efb_pro()), unless the owner's write changed the plan or the code too. Page
 *    loads do that also after a run was killed, until the next start puts its plan back: efb_e2e_site_after_end().
 *  - Not the owner's either (QA r21 T3): what the plugin's own upkeep writes in the owner's request before its own work
 *    starts (efb_e2e_site_upkeep(): the version, a gateway's keys moved to the add-on's entry with emsfb_pay_*_moved).
 *    It follows from what the run had put there (its test keys, its core version), and is done again from the owner's
 *    values after the put-back. In a request after a kill it is noted for the next start (efb_e2e_site_after_note()).
 *  - Settings rows the run's processes insert (a site with fewer than three rows gets a new one at every settings write)
 *    are recorded (efb_e2e_made_setrow_<id>) and folded by efb_e2e_site_rows_sweep() (site-keep.php).
 *  - A test helper's settings write keeps the row's e-mail, edit_by and date (efb_e2e_site_row_hold()): the plugin's
 *    set_setting_Emsfb() writes the address it is given and the signed-in user, for a helper '' and 0.
 *  - The rows the run's processes add to efb_email_log are taken out again (the owner's and the visitors' stay, also
 *    those the run pushed out of its 200).
 *
 * Loaded by site-keep.php (in the watcher mu-plugin of a kept run, ctl.php). Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_site_owner_watch' ) ) {

	/** Runs $fn between two statements of a request without changing what wpdb says about the last one. */
	function efb_e2e_site_quiet( callable $fn ) {
		global $wpdb;
		$keep = array();
		foreach ( array( 'insert_id', 'rows_affected', 'num_rows', 'last_result', 'last_error', 'last_query', 'func_call' ) as $k ) $keep[ $k ] = $wpdb->$k ?? null;
		$was = ! empty( $GLOBALS['efb_e2e_site_busy'] );
		$GLOBALS['efb_e2e_site_busy'] = true;
		try { $r = $fn(); } catch ( \Throwable $x ) { $r = null; } // the site is gone
		$GLOBALS['efb_e2e_site_busy'] = $was;
		foreach ( $keep as $k => $v ) $wpdb->$k = $v;
		return $r;
	}

	/**
	 * Whether this process works for run $run. QA r21 T2: decided at the start of the process from the mark it carries
	 * itself (mu-plugins/efb-e2e-0guard.php: EFB_E2E_KEEP_PID for a command line process, X-EFB-E2E-Run of a run that is
	 * alive for a request), never from process numbers, sockets, the browser's name or timing. A process that cannot be
	 * told is the owner's or a visitor's: before, "cannot tell" was the run's, so a kept run took the visitors' rows out
	 * of the e-mail log (the mail goes out after the answer, the socket is closed) and put back an owner's Save that came
	 * through a web server in another process namespace.
	 */
	function efb_e2e_site_is_run( $run ) {
		$run = (int) $run;
		if ( $run < 1 ) return false;
		if ( function_exists( 'efb_e2e_guest_run' ) ) return efb_e2e_guest_run() === $run;
		return $run === ( 'cli' === PHP_SAPI ? (int) getenv( 'EFB_E2E_KEEP_PID' ) : (int) ( $_SERVER['HTTP_X_EFB_E2E_RUN'] ?? 0 ) );
	}

	/**
	 * QA r21 T4: what the pages opened by a run of e2e scenarios insert themselves (a form saved in the builder, an entry
	 * sent, a page made with WP-CLI, an account) is recorded for the run as a helper call's is, by the id its own INSERT
	 * got, and goes when the run ends or by the next start (made-scaffold.php, made-users.php).
	 */
	function efb_e2e_site_made_watch( $run ) {
		$rec = efb_e2e_site_is_run( $run ) && function_exists( 'efb_e2e_guest_rec' ) ? efb_e2e_guest_rec( $run ) : null;
		if ( empty( $rec['rec'] ) || ( 'cli' === PHP_SAPI && in_array( 'eval-file', (array) ( $_SERVER['argv'] ?? array() ), true ) ) ) return; // a helper file records its own
		require_once __DIR__ . '/made-users.php';
		require_once __DIR__ . '/made-scaffold.php';
		efb_e2e_users_track( (int) $run, false );
		efb_e2e_scaffold_track( (int) $run, false );
	}

	/** When run $run began, as its record says (a web server in another process namespace cannot read its process). */
	function efb_e2e_site_run_start( $run ) {
		$s = function_exists( 'efb_e2e_guest_start' ) ? efb_e2e_guest_start( $run ) : null;
		return null === $s ? efb_e2e_site_pid_start( $run ) : $s;
	}

	/** The items of the newest settings row ('row:<key>', 'settingcol:<column>'), its id and its bytes. */
	function efb_e2e_site_row_now() {
		$s = efb_e2e_site_snap( array() );
		return array( 'items' => efb_e2e_site_items( $s ), 'id' => (int) ( $s['row']['id'] ?? 0 ), 'setting' => (string) ( $s['row']['setting'] ?? '' ) );
	}

	/** A setting's value whatever its form: true, 1, "1" and "true" are one value (an own save of the plugin mixes them). */
	function efb_e2e_site_plain( $v ) {
		if ( is_array( $v ) ) return array_map( 'efb_e2e_site_plain', $v );
		if ( null === $v ) return '';
		if ( is_bool( $v ) ) return $v ? '1' : '0';
		$s = (string) $v;
		return 'true' === $s ? '1' : ( 'false' === $s ? '0' : $s );
	}

	/** Whether the plugin's own upkeep is at work now (its upgrade and key moves, at the start of any request), not what the request was sent for. */
	function efb_e2e_site_upkeep() {
		foreach ( array( 'plugins_loaded', 'after_setup_theme', 'init', 'wp_loaded', 'rest_api_init', 'admin_menu' ) as $h ) if ( doing_action( $h ) ) return true;
		$own = array( 'migrate', 'maybe_migrate', 'setting_version_efb_update', 'run_upgrade_tasks_efb', 'check_version_and_upgrade_efb', 'enable_email_sending_after_upgrade_efb' );
		return (bool) array_intersect( $own, array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 ), 'function' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
	}

	/** Notes the options this process writes and, statement by statement, its changes to the settings row. */
	function efb_e2e_site_owner_listen() {
		$opt = static function ( $n ) {
			if ( efb_e2e_site_upkeep() ) efb_e2e_site_after_note( array( 'option:' . $n ) );
			else $GLOBALS['efb_e2e_site_owner']['opts'][ (string) $n ] = true;
		};
		foreach ( array( 'updated_option', 'added_option', 'deleted_option' ) as $h ) add_action( $h, $opt, 10, 1 );
		add_filter( 'query', 'efb_e2e_site_owner_on_query', PHP_INT_MAX );
	}

	/**
	 * Whether this process ($o: what it wrote) means to change option $n (efb_e2e_site_follows()) itself: it changed the
	 * plan or the code in the settings row (for the language packs: the site's language), or it is a WP-CLI command that
	 * names the option or runs a script of the owner. Otherwise it only wrote what follows from the plan it found.
	 */
	function efb_e2e_site_owner_means( array $o, $n ) {
		if ( 0 === strpos( (string) $n, 'emsfb_language_packs_' ) ) {
			if ( isset( $o['opts']['WPLANG'] ) ) return true;
		} elseif ( isset( $o['row']['row:package_type'] ) || isset( $o['row']['row:activeCode'] ) ) return true;
		if ( 'cli' !== PHP_SAPI ) return false;
		$argv = implode( ' ', array_map( 'strval', (array) ( $_SERVER['argv'] ?? array() ) ) );
		if ( preg_match( '/(?<![\w])' . preg_quote( $n, '/' ) . '(?![\w])/', $argv ) ) return true;
		return (bool) preg_match( '/\beval-file\b/', $argv ) && false === strpos( $argv, 'tests/e2e-wp/' );
	}

	/** Notes each licence option a request writes: what the site had there just before, and what is there after it (efb_e2e_site_late()). */
	function efb_e2e_site_lic_listen() {
		if ( 'cli' === PHP_SAPI ) return;
		$is  = static function ( $n ) { return empty( $GLOBALS['efb_e2e_site_busy'] ) && efb_e2e_site_follows( $n ); };
		$pre = static function ( $n ) use ( $is ) {
			if ( ! $is( $n ) ) return;
			$l   = $GLOBALS['efb_e2e_site_lic'][ $n ] ?? null;
			$now = efb_e2e_site_raw_row( $n );
			if ( null === $l || $l['now'] !== $now ) $GLOBALS['efb_e2e_site_lic'][ $n ] = array( 'was' => $now, 'now' => $now );
		};
		$post = static function ( $n ) use ( $is ) {
			if ( $is( $n ) && isset( $GLOBALS['efb_e2e_site_lic'][ $n ] ) ) $GLOBALS['efb_e2e_site_lic'][ $n ]['now'] = efb_e2e_site_raw_row( $n );
		};
		foreach ( array( 'update_option', 'add_option', 'delete_option' ) as $h ) add_action( $h, $pre, 10, 1 );
		foreach ( array( 'updated_option', 'added_option', 'deleted_option' ) as $h ) add_action( $h, $post, 10, 1 );
	}

	/** Option $n as it is stored now (value, autoload), or null; not from this process's cache. */
	function efb_e2e_site_raw_row( $n ) {
		return efb_e2e_site_quiet( static function () use ( $n ) {
			global $wpdb;
			return $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", (string) $n ), ARRAY_A ); // phpcs:ignore
		} );
	}

	/**
	 * QA r21 T3: at the end of a page load that began while run $run had its plan on and that is slower than the wait of the
	 * put-back (a busy server): a licence option it wrote from that plan after the site was put back (the lapse cause,
	 * ...) is again what it was before that write. Not a time limit: whoever comes last tidies up its own write.
	 */
	function efb_e2e_site_late( $run ) {
		global $wpdb;
		// QA r21 T5: this request logged a mail, and the run has ended meanwhile: the note about it is not left behind.
		if ( ! empty( $GLOBALS['efb_e2e_site_mails'][ $run ] ) && ! efb_e2e_site_is_kept( $run ) ) efb_e2e_site_mail_sweep( static function ( $r ) use ( $run ) { return (int) ( $r['pid'] ?? 0 ) === (int) $run; } );
		if ( empty( $GLOBALS['efb_e2e_site_lic'] ) ) return;
		$o = (array) ( $GLOBALS['efb_e2e_site_owner'] ?? array() );
		if ( efb_e2e_site_is_kept( $run ) ) return; // not put back yet: it will be
		foreach ( $GLOBALS['efb_e2e_site_lic'] as $n => $l ) {
			if ( $l['was'] === $l['now'] || efb_e2e_site_owner_means( $o, $n ) || efb_e2e_site_raw_row( $n ) !== $l['now'] ) continue;
			efb_e2e_site_quiet( static function () use ( $wpdb, $n, $l ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => $n ) );
				if ( null !== $l['was'] ) $wpdb->insert( $wpdb->options, array( 'option_name' => $n ) + $l['was'] );
			} );
			foreach ( array( $n, 'alloptions', 'notoptions' ) as $c ) wp_cache_delete( $c, 'options' );
		}
	}

	/** Whether run $run still keeps the site (alive, or stopped and not put back yet). */
	function efb_e2e_site_is_kept( $run ) {
		$keeps = efb_e2e_site_raw_row( 'efb_e2e_site_keeps' );
		return in_array( (int) $run, array_map( static function ( $k ) { return (int) ( $k['pid'] ?? 0 ); }, (array) ( null === $keeps ? array() : maybe_unserialize( $keeps['option_value'] ) ) ), true );
	}

	/** Called by the watcher of run $run for a process that starts after the run has stopped, before it is put back. */
	function efb_e2e_site_after_watch( $run ) {
		if ( isset( $GLOBALS['efb_e2e_site_owner'] ) ) return; // another run is alive: its watch listens already
		$GLOBALS['efb_e2e_site_owner'] = array( 'runs' => array(), 'after' => (int) $run, 'opts' => array(), 'um' => array(), 'row' => array(), 'new' => array(), 'pending' => null );
		efb_e2e_site_lic_listen();
		efb_e2e_site_owner_listen();
	}

	/**
	 * QA r21 T3: in a process that starts after run $run was stopped and before it is put back, the plugin's upkeep wrote the
	 * items $keys: noted with the values they have now, so the next start puts them back with what they follow from.
	 * $was: the settings row before the write; when a value in it is not the one the run left, the owner has saved
	 * since, and what the upkeep makes of it is the owner's.
	 */
	function efb_e2e_site_after_note( array $keys, $was = null ) {
		$run = (int) ( $GLOBALS['efb_e2e_site_owner']['after'] ?? 0 );
		if ( ! $run || ! $keys || ! empty( $GLOBALS['efb_e2e_site_busy'] ) ) return;
		efb_e2e_site_quiet( static function () use ( $run, $keys, $was ) {
			$name = efb_e2e_site_seen_name( $run );
			wp_cache_delete( $name, 'options' );
			$s = get_option( $name, null );
			if ( ! is_array( $s ) || ! isset( $s['seen'] ) ) return;
			foreach ( (array) $was as $k => $v ) if ( ! in_array( efb_e2e_site_hash( $v ), array( $s['seen'][ $k ] ?? efb_e2e_site_hash( null ), $s['after'][ $k ] ?? '' ), true ) ) return;
			$opts = array_map( static function ( $k ) { return substr( $k, 7 ); }, preg_grep( '/^option:/', $keys ) );
			$now  = efb_e2e_site_items( efb_e2e_site_snap( $opts ) );
			foreach ( $keys as $k ) $s['after'][ $k ] = efb_e2e_site_hash( $now[ $k ] ?? null );
			update_option( $name, $s, false );
		} );
	}

	/** At the end of such a process: the licence options it wrote from the plan the run had left are noted for the next start. */
	function efb_e2e_site_after_end( $run, $file ) {
		global $wpdb;
		try {
			efb_e2e_view_settle();
			efb_e2e_site_owner_take();
			efb_e2e_site_late( $run );
			$o   = (array) ( $GLOBALS['efb_e2e_site_owner'] ?? array() );
			$lic = array();
			foreach ( array_map( 'strval', array_keys( (array) ( $o['opts'] ?? array() ) ) ) as $n ) if ( efb_e2e_site_follows( $n ) && ! efb_e2e_site_owner_means( $o, $n ) ) $lic[] = $n;
			$kept = static function () use ( $wpdb, $run ) {
				$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'efb_e2e_site_keeps' ) ); // phpcs:ignore
				foreach ( (array) ( null === $raw ? array() : maybe_unserialize( $raw ) ) as $k ) if ( (int) ( $k['pid'] ?? 0 ) === (int) $run ) return $k;
				return null;
			};
			$k = $lic ? $kept() : null;
			if ( is_array( $k ) ) {
				$name = efb_e2e_site_seen_name( $run );
				wp_cache_delete( $name, 'options' );
				$s = get_option( $name, array() );
				$s = is_array( $s ) && isset( $s['seen'] ) ? $s : array( 'seen' => $k['seen'] ?? array(), 't' => microtime( true ) );
				foreach ( efb_e2e_site_items( efb_e2e_site_snap( $lic, false ) ) as $key => $v ) $s['after'][ $key ] = efb_e2e_site_hash( $v );
				efb_e2e_site_quiet( static function () use ( $name, $s ) { update_option( $name, $s, false ); } );
				if ( null === $kept() ) { $wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); wp_cache_delete( $name, 'options' ); } // put back meanwhile
			}
		} catch ( \Throwable $e ) { /* the site is gone */ }
		if ( $file ) @unlink( $file );
		efb_e2e_site_inflight_rmdir();
	}

	/** Called by the watcher of run $run for a process that starts while the run is alive. */
	function efb_e2e_site_owner_watch( $run ) {
		efb_e2e_site_made_watch( $run );
		if ( ! empty( $GLOBALS['efb_e2e_site_owner']['runs'] ) ) { $GLOBALS['efb_e2e_site_owner']['runs'][] = (int) $run; return; }
		$GLOBALS['efb_e2e_site_owner'] = array( 'runs' => array( (int) $run ), 'opts' => array(), 'um' => array(), 'row' => array(), 'new' => array(), 'pending' => null );
		efb_e2e_site_lic_listen();
		// A line added to the e-mail log: the run's is taken out again.
		add_filter( 'pre_update_option_efb_email_log', 'efb_e2e_site_mail_log_add', PHP_INT_MAX - 1, 2 );
		add_action( 'updated_option', static function ( $n, $old = null, $new = null ) { if ( 'efb_email_log' === $n ) efb_e2e_site_mail_logged( $old, $new ); }, 10, 3 );
		add_action( 'added_option', static function ( $n, $new = null ) { if ( 'efb_email_log' === $n ) efb_e2e_site_mail_logged( array(), $new ); }, 10, 2 );
		$health = static function ( $n ) { if ( 'emsfb_request_health_v1' === $n ) $GLOBALS['efb_e2e_site_owner']['health'] = true; };
		foreach ( array( 'updated_option', 'added_option' ) as $h ) add_action( $h, $health, 10, 1 );
		// QA r21 T5: a page the run opens is listened to whatever it is: the plugin's own moves at its start can add a settings
		// row (a site with fewer than three), which stayed after the run.
		if ( 'cli' !== PHP_SAPI && ! efb_e2e_site_is_run( $run ) ) {
			if ( in_array( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) return;
			$in = false;
			foreach ( array_keys( $_COOKIE ) as $c ) $in = $in || 0 === strpos( (string) $c, 'wordpress_logged_in_' ) || 0 === strpos( (string) $c, 'wordpress_sec_' );
			if ( ! $in ) return; // a visitor's send, WP-Cron: neither is a change of the owner's settings
		}
		$um = static function ( $id, $user, $key ) { $GLOBALS['efb_e2e_site_owner']['um'][ (string) $key ][ (int) $user ] = true; };
		foreach ( array( 'updated_user_meta', 'added_user_meta', 'deleted_user_meta' ) as $h ) add_action( $h, $um, 10, 3 );
		if ( ! has_filter( 'query', 'efb_e2e_site_owner_on_query' ) ) efb_e2e_site_owner_listen();
	}

	/** The verb of a statement that writes to the settings table, else ''. */
	function efb_e2e_site_row_write( $q ) {
		global $wpdb;
		return preg_match( '/^\s*(UPDATE|INSERT|REPLACE|DELETE)\b[^(]{0,60}?\b' . preg_quote( $wpdb->prefix, '/' ) . 'emsfb_setting\b/i', (string) $q, $m ) ? strtoupper( $m[1] ) : '';
	}

	/** A write to the settings row by this process: what the row was before it is read now, after it at the next statement. */
	function efb_e2e_site_owner_on_query( $q ) {
		if ( ! empty( $GLOBALS['efb_e2e_site_busy'] ) ) return $q;
		efb_e2e_site_owner_take();
		$verb = efb_e2e_site_row_write( $q );
		if ( $verb ) {
			$GLOBALS['efb_e2e_site_owner']['pending'] = array( 'up' => efb_e2e_site_upkeep(), 'q' => (string) $q, 'verb' => $verb, 'was' => efb_e2e_site_quiet( 'efb_e2e_site_row_now' ) );
		}
		return $q;
	}

	function efb_e2e_site_owner_take() {
		global $wpdb;
		$p = $GLOBALS['efb_e2e_site_owner']['pending'] ?? null;
		// A query wpdb runs inside the write's own query() (its charset check) comes before the write has run.
		if ( ! is_array( $p ) || (string) $wpdb->last_query !== $p['q'] ) return;
		$GLOBALS['efb_e2e_site_owner']['pending'] = null;
		$id  = 'INSERT' === $p['verb'] && '' === (string) $wpdb->last_error ? ( function_exists( 'efb_e2e_guest_insert_id' ) ? efb_e2e_guest_insert_id() : (int) $wpdb->insert_id ) : 0;
		$now = efb_e2e_site_quiet( 'efb_e2e_site_row_now' );
		if ( ! is_array( $now ) || ! is_array( $p['was'] ) ) return;
		$o = &$GLOBALS['efb_e2e_site_owner'];
		if ( $id ) $o[ $p['up'] ? 'upnew' : 'new' ][] = $id;
		$up = array();
		$was = $p['was']['items'];
		if ( isset( $GLOBALS['efb_e2e_view']['row'] ) ) { // what he changed is told from what he was shown (site-view.php)
			$was = efb_e2e_site_items( array( 'row' => array( 'setting' => base64_encode( $GLOBALS['efb_e2e_view']['row'] ) ) ) ) + array_filter( $was, static function ( $k ) { return 0 === strpos( $k, 'settingcol:' ); }, ARRAY_FILTER_USE_KEY );
		}
		foreach ( array_unique( array_merge( array_keys( $was ), array_keys( $now['items'] ) ) ) as $k ) {
			// The Save stores every setting of the page, some in another form ("1" for true, 3 for "3"): not a change.
			if ( efb_e2e_site_hash( efb_e2e_site_plain( $was[ $k ] ?? null ) ) === efb_e2e_site_hash( efb_e2e_site_plain( $now['items'][ $k ] ?? null ) ) ) continue;
			if ( $p['up'] && ! isset( $o['row'][ $k ] ) ) { $up[] = $k; continue; } // QA r21 T3
			$o['row'][ $k ] = array( 'has' => array_key_exists( $k, $now['items'] ), 'v' => $now['items'][ $k ] ?? null );
		}
		$o['bytes'] = $now['setting'];
		if ( $up ) efb_e2e_site_after_note( $up, $p['was']['items'] );
	}

	/** At the end of a watched process: writes down what it changed for the owner, or the settings rows it added for the run. */
	function efb_e2e_site_owner_end( $run ) {
		global $wpdb;
		$o = $GLOBALS['efb_e2e_site_owner'] ?? null;
		if ( ! is_array( $o ) ) return;
		efb_e2e_site_owner_take();
		efb_e2e_site_late( $run );
		$o = $GLOBALS['efb_e2e_site_owner'];
		if ( ! empty( $o['health'] ) && ! efb_e2e_site_is_run( $run ) ) {
			// A request of a visitor or the owner went wrong: the diagnostics stay as they are, whole.
			efb_e2e_site_raw_option( 'efb_e2e_site_owner_' . (int) $run . '_' . substr( md5( uniqid( '', true ) . getmypid() ), 0, 12 ), array( 'run' => (int) $run, 't' => microtime( true ), 'items' => array( 'option:emsfb_request_health_v1' => array( 'stay' => true ) ) ) );
		}
		foreach ( (array) ( $o['upnew'] ?? array() ) as $id ) efb_e2e_site_raw_option( 'efb_e2e_made_setrow_' . $id, array( 'id' => $id, 'pid' => (int) $run, 'start' => efb_e2e_site_run_start( $run ), 't' => microtime( true ) ) );
		if ( ! $o['row'] && ! $o['opts'] && ! $o['um'] && ! $o['new'] ) return;
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'efb_e2e_site_keeps' ) ); // phpcs:ignore
		$names = array();
		foreach ( (array) ( null === $raw ? array() : maybe_unserialize( $raw ) ) as $k ) if ( (int) ( $k['pid'] ?? 0 ) === (int) $run ) $names = array_merge( $names, (array) ( $k['names'] ?? array() ) );
		if ( ! $names ) return;
		$match = static function ( $n ) use ( $names ) {
			foreach ( $names as $p ) if ( $p === $n || ( false !== strpos( $p, '%' ) && 0 !== strpos( $p, 'usermeta:' ) && efb_e2e_site_like( $n, $p ) ) ) return true;
			return false;
		};
		$items = $o['row'];
		foreach ( array_keys( $o['opts'] ) as $n ) {
			// The copy of the row follows the row; the helpers' own options are never the owner's.
			if ( 'emsfb_settings' === $n || 'emsfb_request_health_v1' === $n || 0 === strpos( $n, 'efb_e2e_' ) || ! $match( $n ) ) continue;
			if ( efb_e2e_site_follows( $n ) && ! efb_e2e_site_owner_means( $o, $n ) ) continue;
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $n ), ARRAY_A ); // phpcs:ignore
			$items[ 'option:' . $n ] = array( 'has' => (bool) $r, 'v' => $r ? array( 'v' => base64_encode( (string) $r['option_value'] ), 'a' => (string) $r['autoload'] ) : null );
		}
		foreach ( $o['um'] as $n => $uids ) {
			if ( ! $match( 'usermeta:' . $n ) ) continue;
			// Only of the users it wrote: another user's value may be the run's at the moment.
			$by = efb_e2e_site_um_by( efb_e2e_site_snap( array( 'usermeta:' . $n ), false )['usermeta'][ $n ] ?? array() );
			$items[ 'usermeta:' . $n ] = array( 'has' => true, 'um' => array_map( static function ( $u ) use ( $by ) { return array( $u, $by[ $u ] ?? array() ); }, array_keys( $uids ) ) );
		}
		if ( ! $items && ! $o['new'] ) return;
		$is = efb_e2e_site_is_run( $run );
		if ( ! $is && 'cli' !== PHP_SAPI && ! ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) ) return;
		if ( $is ) {
			foreach ( $o['new'] as $id ) efb_e2e_site_raw_option( 'efb_e2e_made_setrow_' . $id, array( 'id' => $id, 'pid' => (int) $run, 'start' => efb_e2e_site_run_start( $run ), 't' => microtime( true ) ) );
			return;
		}
		if ( ! $items ) return;
		$copy = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'emsfb_settings'" ); // phpcs:ignore
		efb_e2e_site_raw_option( 'efb_e2e_site_owner_' . (int) $run . '_' . substr( md5( uniqid( '', true ) . getmypid() ), 0, 12 ), array(
			'run' => (int) $run, 't' => microtime( true ), 'items' => $items, 'new' => $o['new'] ? max( $o['new'] ) : 0,
			'bytes' => $o['row'] ? (string) ( $o['bytes'] ?? '' ) : '', 'copy' => $o['row'] && null !== $copy ? base64_encode( (string) $copy ) : '',
			'what' => 'cli' === PHP_SAPI ? 'WP-CLI' : (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) . ' ' . substr( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 0, 80 ),
		) );
	}

	/**
	 * For a helper process of a test (ctl*.php, wp-env.js wpEval): right after each of its writes to the settings row, the
	 * row's e-mail, edit_by and date columns are again the ones it had. They say who saved the settings last and when: a
	 * test's plan switch is not the owner's Save.
	 */
	function efb_e2e_site_row_hold() {
		if ( ! empty( $GLOBALS['efb_e2e_site_row_holds'] ) ) return;
		$GLOBALS['efb_e2e_site_row_holds'] = true;
		$cols = static function () {
			global $wpdb;
			return $wpdb->get_row( "SELECT * FROM `{$wpdb->prefix}emsfb_setting` ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		};
		$held = null; // array( the write's SQL, the row before it )
		$put  = static function () use ( &$held, $cols ) {
			global $wpdb;
			if ( null === $held || (string) $wpdb->last_query !== $held[0] ) return;
			$was  = $held[1];
			$held = null;
			efb_e2e_site_quiet( static function () use ( $was, $cols, $wpdb ) {
				$now = $cols();
				if ( ! is_array( $was ) || ! is_array( $now ) ) return;
				$set = array_diff_assoc( array_intersect_key( $was, array_flip( efb_e2e_site_row_cols() ) ), $now );
				if ( $set ) $wpdb->update( $wpdb->prefix . 'emsfb_setting', $set, array( 'id' => (int) $now['id'] ) );
			} );
		};
		add_filter( 'query', static function ( $q ) use ( &$held, $put, $cols ) {
			global $wpdb;
			if ( ! empty( $GLOBALS['efb_e2e_site_busy'] ) ) return $q;
			$put();
			if ( preg_match( '/^\s*(UPDATE|INSERT|REPLACE)\b[^(]{0,60}?\b' . preg_quote( $wpdb->prefix, '/' ) . 'emsfb_setting\b/i', (string) $q ) ) $held = array( (string) $q, efb_e2e_site_quiet( $cols ) );
			return $q;
		}, PHP_INT_MAX - 1 );
		register_shutdown_function( static function () use ( $put ) { try { $put(); } catch ( \Throwable $e ) { /* the site is gone */ } } );
	}

	/** Writes a record option (autoload off) without the hooks a request may listen to. */
	function efb_e2e_site_raw_option( $name, array $v ) {
		global $wpdb;
		efb_e2e_site_quiet( static function () use ( $wpdb, $name, $v ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
			$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => serialize( $v ), 'autoload' => 'off' ) );
		} );
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** The records (options $prefix%) whose run $of() is true for, oldest first. */
	function efb_e2e_site_records( $prefix, callable $of ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A ) as $o ) { // phpcs:ignore
			$r = maybe_unserialize( $o['option_value'] );
			if ( is_array( $r ) && $of( $r ) ) $out[ $o['option_name'] ] = $r;
		}
		uasort( $out, static function ( $a, $b ) { return ( $a['t'] ?? 0 ) <=> ( $b['t'] ?? 0 ); } );
		return $out;
	}

	/** The rows of a kept user meta key with those of the users in $own ([ user id, its values ] each) in place of theirs. */
	function efb_e2e_site_um_lay( array $rows, array $own ) {
		$by = efb_e2e_site_um_by( $rows );
		foreach ( $own as $o ) $by[ (int) $o[0] ] = (array) $o[1];
		ksort( $by );
		$out = array();
		foreach ( $by as $u => $vals ) foreach ( $vals as $v ) $out[] = array( $u, $v );
		return $out;
	}

	/** Snapshot $snap of run $run (kept at $t) with what the owner changed since laid over it. */
	function efb_e2e_site_owner_apply( array $snap, $run, $t ) {
		$recs = efb_e2e_site_records( 'efb_e2e_site_owner_' . (int) $run . '_', static function ( $r ) use ( $t ) { return ( $r['t'] ?? 0 ) >= (float) $t; } );
		foreach ( $recs as $r ) {
			$row = array();
			foreach ( (array) ( $r['items'] ?? array() ) as $key => $i ) {
				if ( ! empty( $i['stay'] ) ) $snap['options'][ substr( $key, 7 ) ] = efb_e2e_site_snap( array( substr( $key, 7 ) ), false )['options'][ substr( $key, 7 ) ];
				elseif ( 0 === strpos( $key, 'option:' ) ) $snap['options'][ substr( $key, 7 ) ] = $i['v'];
				elseif ( 0 === strpos( $key, 'usermeta:' ) && isset( $snap['usermeta'][ substr( $key, 9 ) ] ) ) $snap['usermeta'][ substr( $key, 9 ) ] = efb_e2e_site_um_lay( (array) $snap['usermeta'][ substr( $key, 9 ) ], (array) ( $i['um'] ?? array() ) );
				elseif ( empty( $snap['row'] ) ) continue;
				elseif ( 0 === strpos( $key, 'settingcol:' ) ) $snap['row']['cols'][ substr( $key, 11 ) ] = $i['v'];
				elseif ( 'row' === $key ) $snap['row']['setting'] = (string) $i['v'];
				elseif ( 0 === strpos( $key, 'row:' ) ) $row[ substr( $key, 4 ) ] = $i;
			}
			if ( ! empty( $r['new'] ) && ! empty( $snap['row'] ) ) $snap['row']['id'] = (int) $r['new']; // the owner's Save added a row: it is the site's now
			if ( ! $row || empty( $snap['row'] ) ) continue;
			$lay = static function ( $b64, $own64, $from_own ) use ( $row ) {
				$d = efb_e2e_site_row_value( $b64 );
				if ( ! is_array( $d ) ) return $own64;
				$own = efb_e2e_site_row_value( $own64 );
				foreach ( $row as $k => $i ) {
					if ( ! $i['has'] ) unset( $d[ $k ] );
					else $d[ $k ] = $from_own && is_array( $own ) && array_key_exists( $k, $own ) ? $own[ $k ] : $i['v'];
				}
				// Nothing but the owner's changes differs: the owner's own bytes.
				if ( is_array( $own ) ) { $a = $d; $b = $own; ksort( $a ); ksort( $b ); if ( $a === $b ) return $own64; }
				return base64_encode( (string) wp_json_encode( $d, JSON_UNESCAPED_UNICODE ) );
			};
			$snap['row']['setting'] = $lay( $snap['row']['setting'], (string) ( $r['bytes'] ?? '' ), false );
			if ( ! empty( $snap['options']['emsfb_settings']['v'] ) && ! empty( $r['copy'] ) ) $snap['options']['emsfb_settings']['v'] = $lay( $snap['options']['emsfb_settings']['v'], (string) $r['copy'], true );
		}
		return $snap;
	}

	/** Forgets the owner records of run $run (its snapshot is put back). */
	function efb_e2e_site_owner_forget( $run ) {
		foreach ( array_keys( efb_e2e_site_records( 'efb_e2e_site_owner_' . (int) $run . '_', '__return_true' ) ) as $n ) delete_option( $n );
	}

	/**
	 * Writes efb_email_log as $make( its rows in the database now ) gives it, in one step: when another process logged a
	 * mail in between, it is read again. Two processes that read it, add a row and write it back lose one of the rows, and
	 * that must not be a visitor's because a test is running. Returns the rows before and after.
	 */
	function efb_e2e_site_mail_log_write( callable $make ) {
		global $wpdb;
		$old = $new = array();
		efb_e2e_site_quiet( static function () use ( $wpdb, $make, &$old, &$new ) { for ( $i = 0; $i < 200; $i++ ) {
			$raw = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'efb_email_log'" ); // phpcs:ignore
			$old = null === $raw ? array() : maybe_unserialize( $raw );
			$old = is_array( $old ) ? array_values( $old ) : array();
			$new = array_values( $make( $old ) );
			if ( $new === $old ) break;
			$is = serialize( $new );
			if ( null === $raw ) $n = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('efb_email_log', %s, 'off')", $is ) ); // phpcs:ignore
			elseif ( $new ) $n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = 'efb_email_log' AND option_value = %s", $is, $raw ) ); // phpcs:ignore
			else $n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = 'efb_email_log' AND option_value = %s", $raw ) ); // phpcs:ignore
			if ( $n ) break;
			usleep( 10000 );
		} } );
		wp_cache_delete( 'efb_email_log', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return array( $old, $new );
	}

	/** A process of the run logs a mail: its row goes behind the rows the log has now, not behind those it read earlier. */
	function efb_e2e_site_mail_log_add( $new, $old = null ) {
		if ( ! empty( $GLOBALS['efb_e2e_site_busy'] ) || ! is_array( $new ) || ! $new ) return $new;
		if ( ! array_filter( (array) ( $GLOBALS['efb_e2e_site_owner']['runs'] ?? array() ), 'efb_e2e_site_is_run' ) ) return $new;
		$rows = array_slice( array_values( $new ), 0, -1 );
		if ( $rows != array_slice( is_array( $old ) ? array_values( $old ) : array(), count( $rows ) ? -count( $rows ) : PHP_INT_MAX ) ) return $new; // not one more row
		$row = end( $new );
		list( $was, $is ) = efb_e2e_site_mail_log_write( static function ( $log ) use ( $row ) { return array_slice( array_merge( $log, array( $row ) ), -200 ); } );
		efb_e2e_site_mail_logged( $was, $is );
		return $old; // written
	}

	/**
	 * A row was added to efb_email_log: the run's is recorded, with the rows it pushed out of the log. Of a row that is not
	 * the run's only what it pushed out is recorded: it would still be there without the run's rows in the full log.
	 */
	function efb_e2e_site_mail_logged( $old, $new ) {
		if ( ! is_array( $new ) || ! $new || ! empty( $GLOBALS['efb_e2e_site_busy'] ) ) return;
		$old = is_array( $old ) ? array_values( $old ) : array();
		$new = array_values( $new );
		foreach ( (array) ( $GLOBALS['efb_e2e_site_owner']['runs'] ?? array() ) as $run ) {
			$drop = count( $old ) >= count( $new ) ? array_slice( $old, 0, count( $old ) - count( $new ) + 1 ) : array();
			$is   = efb_e2e_site_is_run( $run );
			if ( ! $is && ! $drop ) continue;
			$GLOBALS['efb_e2e_site_mails'][ $run ] = true;
			efb_e2e_site_raw_option( 'efb_e2e_made_mail_' . substr( md5( uniqid( '', true ) . getmypid() ), 0, 12 ), array( 'pid' => $run, 'start' => efb_e2e_site_run_start( $run ), 't' => microtime( true ), 'row' => $is ? end( $new ) : null, 'drop' => $drop ) );
			if ( $is ) return;
		}
	}

	/** Takes the rows of the runs $gone() is true for out of efb_email_log again; returns how many. */
	function efb_e2e_site_mail_sweep( callable $gone ) {
		$recs = efb_e2e_site_records( 'efb_e2e_made_mail_', $gone );
		if ( ! $recs ) return 0;
		if ( ! array_filter( array_column( $recs, 'row' ) ) ) { // no row of a run: the log is as the site itself left it
			foreach ( array_keys( $recs ) as $o ) delete_option( $o );
			return 0;
		}
		$n = 0;
		efb_e2e_site_mail_log_write( static function ( $log ) use ( $recs, &$n ) {
			$n   = 0;
			$out = array();
			foreach ( array_reverse( $recs ) as $r ) {
				for ( $i = empty( $r['row'] ) ? -1 : count( $log ) - 1; $i >= 0; $i-- ) {
					if ( $log[ $i ] != ( $r['row'] ?? null ) ) continue;
					array_splice( $log, $i, 1 );
					$n++;
					break;
				}
				$out = array_merge( (array) ( $r['drop'] ?? array() ), $out ); // the oldest first
			}
			// What the run pushed out of the log comes back in front, but never a row of a run itself.
			$own = array_values( array_filter( array_column( $recs, 'row' ) ) );
			$out = array_values( array_filter( $out, static function ( $x ) use ( $own ) { return ! in_array( $x, $own ); } ) );
			return array_slice( array_merge( $out, $log ), -200 );
		} );
		foreach ( array_keys( $recs ) as $o ) delete_option( $o );
		return $n;
	}
}
