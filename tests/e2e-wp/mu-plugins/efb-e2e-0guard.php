<?php
/**
 * Plugin Name: EFB e2e guard (local test site only)
 * Description: QA r21 T1 / T2 (decision 23): a test run is a guest on the site. The switches, mocks, fake providers
 *              and recorders of the test helpers (the other efb-e2e*.php mu-plugins and their options) are there only
 *              for the run's own processes. For the owner and for every visitor the site behaves as without a test:
 *              a send is stored, a mail really goes out, a payment speaks to the real provider.
 *
 * Whose a process is, is decided once, at its start, from what the process itself carries:
 *   - a request: the header X-EFB-E2E-Run with the number of a run that keeps the site (the test libraries send it:
 *     tests/f11-http-lib.php, tests/e2e-wp/run-mark.js for Node; the browsers it starts carry it as the cookie
 *     efb_e2e_run, which goes to this site only; a request the site sends
 *     to itself while it works for a run carries it on, but WP-Cron, which a page load starts for the whole site, does
 *     not), while that run's record (option efb_e2e_run_<n>: written when
 *     the run keeps the site, renewed by its helper calls and requests) has not run out;
 *   - a command line process: EFB_E2E_KEEP_PID, which the run's helper calls inherit.
 * Everything else is the owner's or a visitor's. Never a guess from process numbers, sockets, the browser's name or
 * timing: "cannot tell" is the owner's or a visitor's.
 *
 * For them (efb_e2e_guest_free() false) every option of the helpers (efb_e2e_guest_switch()) reads as if it did not
 * exist, and the helper mu-plugins return at their first line. One the owner sets himself is his: it stays. So a
 * switch a killed run left (efb_e2e_f11_fail_insert, efb_e2e_capture_mail, a mock …) stops by itself the moment the
 * run's requests stop; the record runs out efb_e2e_guest_ttl() seconds after the run's last sign of life; and the
 * next helper start puts every switch the run changed back as it was before (efb_e2e_guest_close(): recorded by name
 * in efb_e2e_run_<n>_sw_<md5>, with the value from before the run's first change).
 *
 * A run's process, and a request that names a run which is over, never speaks to a real payment, captcha, SMS or mail
 * provider (efb_e2e_guest_stay_in()): the run's stand-in answers it, or it is refused with a message that says so.
 *
 * A notification that waits in the queue belongs to whoever wrote it (a run's job: efb_e2e_run_<n>_nq_<id>): a run's
 * process never sends (or "captures") a visitor's waiting notification, and the site's own WP-Cron leaves a run's alone.
 * So with the one-off WP-Cron jobs a run puts on the calendar for a form or an entry (efb_e2e_guest_cron()).
 *
 * Copied into wp-content/mu-plugins by every helper call (tests/e2e-wp/helper-track.php efb_e2e_guest_install());
 * its name sorts before the other helpers', so it is loaded first. Needs WordPress 6.1 (the pre_option filter).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_guest_run' ) ) {

	/** How long a run's record holds after its last sign of life, in seconds. */
	function efb_e2e_guest_ttl() {
		return 900;
	}

	/** Whether option $name is a switch or a recorder of the test helpers (not their bookkeeping of what to put back). */
	function efb_e2e_guest_switch( $name ) {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'efb_e2e_' ) ) {
			foreach ( array( 'efb_e2e_site_', 'efb_e2e_made_', 'efb_e2e_nq_', 'efb_e2e_run_' ) as $own ) if ( 0 === strpos( $name, $own ) ) return false;
			return true;
		}
		return (bool) preg_match( '/^efb_(test_payout_fake|r13n|mock_)/', $name );
	}

	/** The process namespace of this process ('' where that cannot be read): /proc tells about a run only inside the same one. */
	function efb_e2e_guest_ns() {
		static $ns = null;
		if ( null === $ns ) $ns = (string) @readlink( '/proc/self/ns/pid' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $ns;
	}

	/** The start time of process $pid: '' when it is not running (or is a zombie), null when that cannot be read. */
	function efb_e2e_guest_pid_start( $pid ) {
		$pid = (int) $pid;
		if ( $pid < 1 ) return '';
		if ( ! is_dir( '/proc/self' ) ) return null;
		$s = @file_get_contents( "/proc/{$pid}/stat" ); // phpcs:ignore
		if ( false === $s ) return '';
		$f = explode( ' ', substr( $s, strrpos( $s, ')' ) + 2 ) );
		if ( isset( $f[0] ) && in_array( $f[0], array( 'Z', 'X', 'x' ), true ) ) return '';
		return isset( $f[19] ) ? (string) $f[19] : null;
	}

	function efb_e2e_guest_name( $run ) {
		return 'efb_e2e_run_' . (int) $run;
	}

	/** The record of run $run as stored now (never from a cache), or null. */
	function efb_e2e_guest_rec( $run ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || empty( $wpdb->options ) ) return null;
		$was = $wpdb->suppress_errors( true );
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", efb_e2e_guest_name( $run ) ) ); // phpcs:ignore
		$wpdb->suppress_errors( $was );
		$r = null === $raw ? null : maybe_unserialize( $raw );
		return is_array( $r ) ? $r : null;
	}

	/** Writes the record of run $run (autoload off, no hooks); with $only_renew only when it is still there. */
	function efb_e2e_guest_write( $run, array $r, $only_renew = false ) {
		global $wpdb;
		$name = efb_e2e_guest_name( $run );
		$was  = $wpdb->suppress_errors( true );
		if ( $only_renew ) {
			$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $r ) ), array( 'option_name' => $name ) ); // phpcs:ignore
		} else {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
			$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => serialize( $r ), 'autoload' => 'off' ) ); // phpcs:ignore
		}
		$wpdb->suppress_errors( $was );
	}

	/** A run starts to keep the site: its record (the run's process, when it began, until when its mark counts). */
	function efb_e2e_guest_open( $run, array $more = array() ) {
		$run = (int) $run;
		$now = microtime( true );
		$r   = efb_e2e_guest_rec( $run );
		$s   = efb_e2e_guest_pid_start( $run );
		if ( null === $r || (string) ( $r['start'] ?? '' ) !== (string) $s ) $r = array( 'pid' => $run, 'start' => $s, 't' => $now );
		efb_e2e_guest_write( $run, array( 'until' => $now + efb_e2e_guest_ttl(), 'ns' => efb_e2e_guest_ns() ) + $more + $r );
	}

	/** A sign of life of run $run (a helper call, a request): its record holds on. At most one write a minute. */
	function efb_e2e_guest_beat( $run, $r = null ) {
		$r   = is_array( $r ) ? $r : efb_e2e_guest_rec( $run );
		$now = microtime( true );
		if ( null === $r || (float) ( $r['until'] ?? 0 ) - $now > efb_e2e_guest_ttl() - 60 ) return;
		efb_e2e_guest_write( $run, array( 'until' => $now + efb_e2e_guest_ttl() ) + $r, true );
	}

	/**
	 * Whether run $run is alive as far as this process can tell: its record is there and, in the same process namespace
	 * (the usual case), its process still runs. From another machine or container only the record tells: a run stopped
	 * there counts until its record runs out.
	 */
	function efb_e2e_guest_live( $run, $beat = true ) {
		$r = efb_e2e_guest_rec( $run );
		if ( null === $r ) return false;
		$s = '' !== (string) ( $r['ns'] ?? '' ) && (string) $r['ns'] === efb_e2e_guest_ns() ? efb_e2e_guest_pid_start( $run ) : null;
		if ( null !== $s && null !== ( $r['start'] ?? null ) ) $on = '' !== $s && (string) $s === (string) $r['start'];
		else $on = (float) ( $r['until'] ?? 0 ) >= microtime( true );
		if ( $on && $beat ) efb_e2e_guest_beat( $run, $r );
		return $on;
	}

	/** When run $run began, as its own record says ('' or null as efb_e2e_guest_pid_start(); null without a record). */
	function efb_e2e_guest_start( $run ) {
		$r = efb_e2e_guest_rec( $run );
		return null === $r ? null : ( $r['start'] ?? null );
	}

	/** The number of the run this request says it belongs to (header, or a run's browser's cookie); 0: it says nothing. */
	function efb_e2e_guest_claim() {
		return max( 0, (int) ( $_SERVER['HTTP_X_EFB_E2E_RUN'] ?? $_COOKIE['efb_e2e_run'] ?? 0 ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/** The test run this process works for, decided once at its start (see the head of this file); 0: the owner's or a visitor's. */
	function efb_e2e_guest_run() {
		static $run = null;
		if ( null !== $run ) return $run;
		if ( 'cli' === PHP_SAPI ) return $run = max( 0, (int) getenv( 'EFB_E2E_KEEP_PID' ) );
		$id = efb_e2e_guest_claim();
		return $run = ( $id > 0 && efb_e2e_guest_live( $id ) ) ? $id : 0;
	}

	/**
	 * Whether the helpers' switches are there for this process: a run's process, or a test's own command line process (one
	 * a test library started: EFB_E2E_HELPER; or one that runs a file of tests/). Never a request without a run's mark.
	 */
	function efb_e2e_guest_free() {
		static $free = null;
		if ( null !== $free ) return $free;
		if ( efb_e2e_guest_run() ) return $free = true;
		if ( 'cli' !== PHP_SAPI ) return $free = false;
		if ( getenv( 'EFB_E2E_HELPER' ) ) return $free = true;
		$argv = implode( ' ', array_map( 'strval', (array) ( $_SERVER['argv'] ?? array() ) ) ) . ' ' . (string) @realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ); // phpcs:ignore
		return $free = (bool) preg_match( '#(^|[\s/\\\\=])tests[/\\\\]#', $argv );
	}

	/** Before run $run changes switch $name for the first time: the value it had ($was: array( value ), or null for none). */
	function efb_e2e_guest_note( $run, $name, $was ) {
		global $wpdb;
		if ( ! empty( $GLOBALS['efb_e2e_guest_closing'] ) ) return;
		$rec  = efb_e2e_guest_name( $run ) . '_sw_' . md5( (string) $name );
		$keep = array( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows );
		$err  = $wpdb->suppress_errors( true );
		if ( null === $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $rec ) ) ) { // phpcs:ignore
			$wpdb->insert( $wpdb->options, array( 'option_name' => $rec, 'option_value' => serialize( array( 'n' => (string) $name, 'was' => $was, 'pid' => (int) $run, 't' => microtime( true ) ) ), 'autoload' => 'off' ) ); // phpcs:ignore
		}
		$wpdb->suppress_errors( $err );
		list( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows ) = $keep;
	}

	/**
	 * The id the INSERT of this process that ran last got, or 0. wpdb::insert() sets $wpdb->insert_id to 0 before its own
	 * statement, so the first of two inserts in a row was never recorded (QA r21 T5): its id is read from the connection
	 * by the first query filter after it (efb_e2e_guest_note_id()).
	 */
	function efb_e2e_guest_insert_id() {
		global $wpdb;
		$n = $GLOBALS['efb_e2e_guest_last_id'] ?? array( '', 0 );
		return (int) $wpdb->insert_id ? (int) $wpdb->insert_id : ( $n[0] === (string) $wpdb->last_query ? $n[1] : 0 );
	}

	/** Before anything else runs on the connection: the id of the row that an INSERT into one of the recorded tables just got. */
	function efb_e2e_guest_note_id( $q ) {
		global $wpdb;
		$l = (string) $wpdb->last_query;
		if ( $wpdb->insert_id || '' !== (string) $wpdb->last_error || 1 !== (int) $wpdb->rows_affected || $l === ( $GLOBALS['efb_e2e_guest_last_id'][0] ?? '' ) ) return $q;
		if ( ! preg_match( '/^\s*INSERT\s[^(]{0,60}emsfb_(form|msg_|setting|notify_q)\b/i', $l ) ) return $q;
		$d  = $wpdb->dbh;
		$id = $d instanceof mysqli ? mysqli_insert_id( $d ) : 0;
		foreach ( array( 'lastInsertId', 'get_insert_id' ) as $f ) if ( ! $id && is_object( $d ) && method_exists( $d, $f ) ) $id = $d->$f(); // the SQLite drop-in, by its version
		$GLOBALS['efb_e2e_guest_last_id'] = array( $l, (int) $id );
		return $q;
	}

	/** The ids of the waiting notifications (emsfb_notify_q) that run $run wrote; null: that any run wrote. */
	function efb_e2e_guest_jobs( $run = null ) {
		global $wpdb;
		$like = null === $run ? 'efb\\_e2e\\_run\\_%\\_nq\\_%' : $wpdb->esc_like( efb_e2e_guest_name( $run ) . '_nq_' ) . '%';
		$out  = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ) as $n ) $out[] = (int) substr( strrchr( (string) $n, '_' ), 1 ); // phpcs:ignore
		return $out;
	}

	/**
	 * The query filter of the notification queue: what a run's process writes into it is recorded as the run's, and the
	 * list of due jobs a queue runner reads (Notify_Queue::run()) holds only the jobs of its own side. QA r21 T5: a run whose
	 * process creates the index table of the entries' owners, or the add-ons' payments table where there was none, is
	 * recorded as well (efb_e2e_guest_close()).
	 */
	function efb_e2e_guest_queue( $q ) {
		static $busy = false, $ins = null, $mine = array();
		global $wpdb;
		$own = is_string( $q ) && preg_match( '/^\s*CREATE\s+TABLE\s[^(]*emsfb_(msg_own|pay)_\b/i', $q, $m ) && efb_e2e_guest_run() ? strtolower( $m[1] ) : '';
		if ( $busy || ! is_string( $q ) || ( ! $own && null === $ins && false === strpos( $q, 'emsfb_notify_q' ) ) ) return $q;
		$busy = true;
		$got  = efb_e2e_guest_insert_id();
		$keep = array( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows );
		$err  = $wpdb->suppress_errors( true );
		$t = $wpdb->prefix . 'emsfb_' . $own . '_';
		if ( $own && ( 'pay' !== $own || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) ) $wpdb->insert( $wpdb->options, array( 'option_name' => efb_e2e_guest_name( efb_e2e_guest_run() ) . ( 'pay' === $own ? '_pay' : '_own' ), 'option_value' => '1', 'autoload' => 'off' ) ); // phpcs:ignore
		if ( null !== $ins && (string) $keep[2] === $ins ) {
			$ins    = null;
			$mine[] = $id = $got;
			if ( $id && efb_e2e_guest_run() ) $wpdb->insert( $wpdb->options, array( 'option_name' => efb_e2e_guest_name( efb_e2e_guest_run() ) . '_nq_' . $id, 'option_value' => '1', 'autoload' => 'off' ) ); // phpcs:ignore
		}
		if ( efb_e2e_guest_free() && preg_match( '/^\s*INSERT\s+INTO\s+`?\w*emsfb_notify_q`?\s/i', $q ) ) {
			$ins = $q;
		} elseif ( preg_match( "/^\s*SELECT id FROM `?\w*emsfb_notify_q`? WHERE (?=state = 'queued' AND next_at <= )/", $q, $m ) ) {
			$ids = efb_e2e_guest_free() ? array_merge( $mine, efb_e2e_guest_jobs( efb_e2e_guest_run() ? efb_e2e_guest_run() : null ) ) : efb_e2e_guest_jobs();
			$q   = $m[0] . 'id ' . ( efb_e2e_guest_free() ? '' : 'NOT ' ) . 'IN (' . implode( ',', array_map( 'intval', array_merge( array( 0 ), $ids ) ) ) . ') AND ' . substr( $q, strlen( $m[0] ) );
		}
		$wpdb->suppress_errors( $err );
		list( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows ) = $keep;
		$busy = false;
		return $q;
	}

	/** The end of the name of the record of a one-off WP-Cron job. */
	function efb_e2e_guest_event( $hook, $args ) {
		return '_ev_' . md5( $hook . serialize( array_values( (array) $args ) ) );
	}

	/**
	 * The due WP-Cron jobs without the one-off jobs a live run put on the calendar for one thing (they have arguments: a
	 * form, an entry): the site's WP-Cron does not see the run's stand-ins, so such a job would ask the real provider, or
	 * be spent before the run's own helper call runs it. After the run what is left of them is the site's.
	 */
	function efb_e2e_guest_cron( $pre ) {
		global $wpdb;
		if ( null !== $pre ) return $pre;
		$due = array();
		$ask = false;
		$now = microtime( true );
		foreach ( (array) _get_cron_array() as $t => $hooks ) {
			if ( $t > $now ) break;
			$due[ $t ] = $hooks;
			foreach ( (array) $hooks as $jobs ) foreach ( (array) $jobs as $j ) if ( ! empty( $j['args'] ) && empty( $j['schedule'] ) ) $ask = true;
		}
		if ( ! $ask ) return $due;
		$his = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_run\\_%\\_ev\\_%'" ) as $n ) if ( preg_match( '/^efb_e2e_run_(\d+)(_ev_\w+)$/', (string) $n, $m ) && efb_e2e_guest_live( (int) $m[1], false ) ) $his[ $m[2] ] = true; // phpcs:ignore
		if ( $his ) foreach ( $due as $t => $hooks ) {
			foreach ( $hooks as $h => $jobs ) {
				foreach ( $jobs as $k => $j ) if ( ! empty( $j['args'] ) && isset( $his[ efb_e2e_guest_event( $h, $j['args'] ) ] ) ) unset( $due[ $t ][ $h ][ $k ] );
				if ( ! $due[ $t ][ $h ] ) unset( $due[ $t ][ $h ] );
			}
			if ( ! $due[ $t ] ) unset( $due[ $t ] );
		}
		return $due;
	}

	/** Puts every switch run $run changed back as it was before the run, drops its waiting notifications and forgets the run. Returns the names. */
	function efb_e2e_guest_close( $run ) {
		global $wpdb;
		$run  = (int) $run;
		$out  = array();
		$busy = ! empty( $GLOBALS['efb_e2e_guest_closing'] );
		$GLOBALS['efb_e2e_guest_closing'] = true;
		$like = $wpdb->esc_like( efb_e2e_guest_name( $run ) . '_sw_' ) . '%';
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id", $like ), ARRAY_A ) as $o ) { // phpcs:ignore
			$r = maybe_unserialize( $o['option_value'] );
			if ( is_array( $r ) && isset( $r['n'] ) && efb_e2e_guest_switch( $r['n'] ) ) {
				wp_cache_delete( (string) $r['n'], 'options' );
				if ( is_array( $r['was'] ?? null ) && array_key_exists( 0, $r['was'] ) ) update_option( (string) $r['n'], $r['was'][0], false );
				else delete_option( (string) $r['n'] );
				$out[] = (string) $r['n'];
			}
			$wpdb->delete( $wpdb->options, array( 'option_name' => $o['option_name'] ) );
		}
		$was = $wpdb->suppress_errors( true );
		foreach ( efb_e2e_guest_jobs( $run ) as $id ) {
			$wpdb->delete( $wpdb->prefix . 'emsfb_notify_q', array( 'id' => $id ) );
			$wpdb->delete( $wpdb->options, array( 'option_name' => efb_e2e_guest_name( $run ) . '_nq_' . $id ) );
		}
		$wpdb->suppress_errors( $was );
		foreach ( array_keys( efb_e2e_guest_refused( $run ) ) as $n ) $wpdb->delete( $wpdb->options, array( 'option_name' => $n ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( efb_e2e_guest_name( $run ) . '_ev_' ) . '%' ) ); // phpcs:ignore
		// The index of the entries' owners (Owner_Index: made from the entries, nothing of its own) that this run had made
		// on a site without it goes, unless the owner has it on by now.
		if ( $wpdb->delete( $wpdb->options, array( 'option_name' => efb_e2e_guest_name( $run ) . '_own' ) ) && 1 !== (int) get_option( 'emsfb_own_on', 0 ) ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}emsfb_msg_own_" ); // phpcs:ignore
		}
		// The list of payments of the Stripe and PayPal add-ons that this run had made on a site without it: only while it is
		// empty and neither add-on is on (they make it again at their first request).
		if ( $wpdb->delete( $wpdb->options, array( 'option_name' => efb_e2e_guest_name( $run ) . '_pay' ) ) ) {
			$set = json_decode( (string) $wpdb->get_var( "SELECT setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1" ), true ); // phpcs:ignore
			if ( empty( $set['AdnSPF'] ) && empty( $set['AdnPAP'] ) && '0' === (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_pay_" ) ) { // phpcs:ignore
				$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}emsfb_pay_" ); // phpcs:ignore
				delete_option( 'emsfb_pay_table_version' );
			}
		}
		$wpdb->delete( $wpdb->options, array( 'option_name' => efb_e2e_guest_name( $run ) ) );
		wp_cache_delete( 'notoptions', 'options' );
		$GLOBALS['efb_e2e_guest_closing'] = $busy;
		return $out;
	}

	/** The records of the runs that keep or kept the site (array( 'pid', 'start', 't', 'until', 'ns' ) each). */
	function efb_e2e_guest_runs() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_run\\_%'", ARRAY_A ) as $o ) { // phpcs:ignore
			if ( ! preg_match( '/^efb_e2e_run_(\d+)$/', (string) $o['option_name'], $m ) ) continue;
			$r = maybe_unserialize( $o['option_value'] );
			if ( is_array( $r ) ) $out[] = array( 'pid' => (int) $m[1] ) + $r;
		}
		return $out;
	}

	/** The host of $url when a run's process has no business there, else ''. EFB_E2E_OUTSIDE names hosts a test speaks to on purpose. */
	function efb_e2e_guest_outside( $url ) {
		$h = strtolower( trim( (string) wp_parse_url( (string) $url, PHP_URL_HOST ), '[]' ) );
		// No outside host: this machine, a name without a dot, the names nobody can own (RFC 2606); WordPress' and the plugin's own servers.
		if ( false === strpos( $h, '.' ) || preg_match( '/^127\.|(^|\.)(localhost|test|example|invalid|wordpress\.org|w\.org|whitestudio\.team)$/', $h ) ) return '';
		foreach ( array( home_url(), site_url() ) as $own ) if ( $h === strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) ) ) return '';
		return in_array( $h, explode( ',', (string) getenv( 'EFB_E2E_OUTSIDE' ) ), true ) ? '' : $h;
	}

	/** What was refused to run $run: option name => host (or "mail"). */
	function efb_e2e_guest_refused( $run ) {
		global $wpdb;
		return array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( efb_e2e_guest_name( $run ) . '_out_' ) . '%' ), ARRAY_A ), 'option_value', 'option_name' ); // phpcs:ignore
	}

	/** Refuses $what (a provider's host, or "mail") to this run's process: noted for the end of the run and in the error log; returns the message. */
	function efb_e2e_guest_refuse( $what ) {
		global $wpdb;
		$m    = 'mail' === $what ? 'a mail of this test run was not sent: the mail capture is off (efb_e2e_capture_mail)' : 'this test run may not speak to ' . $what . ': no stand-in answered for it (it is off, or this request is not covered by it)';
		$keep = array( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows );
		$err  = $wpdb->suppress_errors( true );
		$n    = efb_e2e_guest_name( efb_e2e_guest_run() ) . '_out_' . md5( $what );
		if ( efb_e2e_guest_run() && null === $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $n ) ) ) $wpdb->insert( $wpdb->options, array( 'option_name' => $n, 'option_value' => $what, 'autoload' => 'off' ) ); // phpcs:ignore
		$wpdb->suppress_errors( $err );
		list( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows ) = $keep;
		if ( ini_get( 'log_errors' ) && ini_get( 'error_log' ) ) error_log( 'efb-e2e: ' . $m ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		return 'efb-e2e: ' . $m;
	}

	/** This process is a test's: what no stand-in answers does not leave the machine (HTTP API, cURL used directly, mail). */
	function efb_e2e_guest_stay_in() {
		add_filter( 'pre_http_request', static function ( $pre, $args = array(), $url = '' ) {
			$h = false === $pre ? efb_e2e_guest_outside( $url ) : '';
			return '' === $h ? $pre : new WP_Error( 'efb_e2e_outside', efb_e2e_guest_refuse( $h ) );
		}, PHP_INT_MAX, 3 );
		// Code that uses cURL itself (the Stripe library, the older Persia Pay): cURL reads its proxy from this process's
		// environment, so such a request ends at a closed port whose name says why. Not where threads share the environment.
		if ( ! getenv( 'EFB_E2E_OUTSIDE' ) && ( ! PHP_ZTS || 'cli' === PHP_SAPI ) && false === strpos( (string) getenv( 'https_proxy' ), '127.0.0.1:9' ) ) {
			$own = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			foreach ( array( 'http_proxy', 'https_proxy' ) as $v ) putenv( $v . '=http://efb-e2e-stand-in-is-off.localhost:9' ); // phpcs:ignore
			putenv( 'no_proxy=127.0.0.1,::1,localhost,.test,.example,.invalid,wordpress.org,w.org,whitestudio.team,' . $own ); // phpcs:ignore
		}
		add_action( 'phpmailer_init', static function ( $m ) {
			if ( ! in_array( get_class( $m ), array( 'WP_PHPMailer', 'PHPMailer\\PHPMailer\\PHPMailer' ), true ) ) return; // a recorder of the helpers
			if ( 'smtp' === $m->Mailer && '' === efb_e2e_guest_outside( 'smtp://' . preg_replace( '#^\w+://#', '', (string) $m->Host ) ) ) return;
			efb_e2e_guest_refuse( 'mail' );
			$m->Mailer   = 'sendmail';
			$m->Sendmail = 'efb-e2e-mail-capture-is-off'; // no such command: PHPMailer's error names it
		}, PHP_INT_MAX );
	}

	add_filter( 'query', 'efb_e2e_guest_note_id', PHP_INT_MIN );
	add_filter( 'query', 'efb_e2e_guest_queue' );
	if ( efb_e2e_guest_free() || efb_e2e_guest_claim() ) efb_e2e_guest_stay_in();
	if ( ! efb_e2e_guest_free() ) {
		// The owner's or a visitor's process: the helpers' switches and recorders are not there.
		add_filter( 'pre_option', static function ( $pre, $name = '', $default = false ) {
			return efb_e2e_guest_switch( $name ) ? ( false === $default ? null : $default ) : $pre;
		}, PHP_INT_MAX, 3 );
		// One the owner sets himself (WP-CLI) is his from then on: no run puts it back (decision 23).
		$efb_e2e_guest_his = static function ( $n ) {
			global $wpdb;
			if ( ! efb_e2e_guest_switch( $n ) ) return;
			$keep = array( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", 'efb\\_e2e\\_run\\_%\\_sw\\_' . md5( (string) $n ) ) ); // phpcs:ignore
			list( $wpdb->insert_id, $wpdb->rows_affected, $wpdb->last_query, $wpdb->last_error, $wpdb->last_result, $wpdb->num_rows ) = $keep;
		};
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $h ) add_action( $h, $efb_e2e_guest_his, 1, 1 );
		unset( $efb_e2e_guest_his, $h );
		add_filter( 'pre_get_ready_cron_jobs', 'efb_e2e_guest_cron', PHP_INT_MAX );
		// A visitor or the owner needs the same job, and the run put it on the calendar first: it is the site's from now on.
		add_filter( 'wp_next_scheduled', static function ( $t, $e = null, $hook = '', $args = array() ) {
			global $wpdb;
			if ( $t && $args ) foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", 'efb\\_e2e\\_run\\_%' . $wpdb->esc_like( efb_e2e_guest_event( $hook, $args ) ) ) ) as $n ) $wpdb->delete( $wpdb->options, array( 'option_name' => $n ) ); // phpcs:ignore
			return $t;
		}, 10, 4 );
	} elseif ( efb_e2e_guest_run() ) {
		// A request the site sends to itself while it works for the run (a loopback) is the run's too; WP-Cron is the site's:
		// it also runs what the owner and the visitors wait for.
		add_filter( 'http_request_args', static function ( $args, $url = '' ) {
			$h = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
			$p = (int) wp_parse_url( (string) $url, PHP_URL_PORT );
			if ( preg_match( '#/wp-cron\.php$#', (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ) ) return $args;
			foreach ( array( home_url(), site_url() ) as $own ) {
				if ( $h !== strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) ) || $p !== (int) wp_parse_url( $own, PHP_URL_PORT ) ) continue;
				if ( ! is_array( $args['headers'] ?? null ) ) $args['headers'] = array();
				$args['headers']['X-EFB-E2E-Run'] = (string) efb_e2e_guest_run();
				break;
			}
			return $args;
		}, PHP_INT_MAX, 2 );
		// A run that does not keep the site (tests/run-mark.php) adds nothing to its e-mail log: nobody would take it out again.
		add_filter( 'pre_update_option_efb_email_log', static function ( $v, $old = null ) {
			return empty( efb_e2e_guest_rec( efb_e2e_guest_run() )['nolog'] ) ? $v : $old;
		}, PHP_INT_MAX, 2 );
		// The one-off jobs it puts on the calendar for one thing wait for the run's own calls (efb_e2e_guest_cron()).
		add_filter( 'schedule_event', static function ( $e ) {
			global $wpdb;
			if ( is_object( $e ) && ! empty( $e->args ) && empty( $e->schedule ) && null !== efb_e2e_guest_rec( efb_e2e_guest_run() ) ) {
				$n = efb_e2e_guest_name( efb_e2e_guest_run() ) . efb_e2e_guest_event( $e->hook, $e->args );
				$wpdb->delete( $wpdb->options, array( 'option_name' => $n ) );
				$wpdb->insert( $wpdb->options, array( 'option_name' => $n, 'option_value' => '1', 'autoload' => 'off' ) );
			}
			return $e;
		}, PHP_INT_MAX );
		// What the run changes of the helpers' switches is recorded, with the value from before its first change.
		$efb_e2e_guest_once = static function ( $name, $was ) {
			static $done = array();
			$name = (string) $name;
			if ( isset( $done[ $name ] ) || ! efb_e2e_guest_switch( $name ) || ! empty( $GLOBALS['efb_e2e_guest_closing'] ) ) return; // closing: put back, not a change of the run
			$done[ $name ] = true;
			efb_e2e_guest_note( efb_e2e_guest_run(), $name, $was );
		};
		add_action( 'added_option', static function ( $n ) use ( $efb_e2e_guest_once ) { $efb_e2e_guest_once( $n, null ); }, 1, 1 );
		add_action( 'update_option', static function ( $n, $old = null ) use ( $efb_e2e_guest_once ) { $efb_e2e_guest_once( $n, array( $old ) ); }, 1, 2 );
		add_action( 'delete_option', static function ( $n ) use ( $efb_e2e_guest_once ) {
			if ( ! efb_e2e_guest_switch( $n ) ) return;
			$v = get_option( (string) $n, null );
			if ( null !== $v ) $efb_e2e_guest_once( $n, array( $v ) );
		}, 1, 1 );
		unset( $efb_e2e_guest_once );
	}
}
