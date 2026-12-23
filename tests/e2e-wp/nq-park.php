<?php
/**
 * QA r13 N5: a site test that records e-mails (or works the notification queue itself) on a used site must not see
 * the retries of OTHER entries' notifications (QA r12 S4: a mail that failed in an earlier test, when that site had no
 * mail server, is tried again by WP-Cron 5 min later, in the middle of the next test's recording).
 *
 * efb_e2e_nq_park(): every job of the queue (emsfb_notify_q) that is still to be sent or still shown to the owner
 * (queued, sending, failed) is set aside ("parked") and remembered in the option efb_e2e_nq_parked;
 * efb_e2e_nq_unpark(): each of them gets its state and next try back, as it was. Nothing is sent, deleted or
 * changed otherwise. A park after a run that died first restores that run's parking (no job is parked for good).
 *
 * QA r17 T1 (decision 23: never lose a notification): a run killed with SIGKILL (or a suite timeout) never reaches its
 * nq-unpark, and until some later test parked again every owner notification stayed parked. Each park now records the
 * run that made it (efb_e2e_nq_parked_by: the test's process and its start time, written before any job is parked);
 * efb_e2e_nq_sweep() puts the jobs back as soon as that run is gone. It runs at every ctl.php call and at every
 * site-keep start (tests/e2e-wp/site-keep.php), so the next test, or any helper call, queues them again and WP-Cron
 * sends each of them once. A park whose run is still alive is left alone.
 *
 * Loaded inside WordPress (tests/e2e-wp/ctl.php nq-park | nq-unpark, or a test that runs in WordPress). Local test
 * site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_nq_table' ) ) {
	function efb_e2e_nq_table() {
		global $wpdb;
		$t = $wpdb->prefix . 'emsfb_notify_q';
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ? $t : '';
	}

	/** The start time of a process ('' when it is not running, null when it cannot be told); see site-keep.php. */
	function efb_e2e_nq_pid_start( $pid ) {
		$pid = (int) $pid;
		if ( $pid < 1 ) return '';
		if ( is_dir( '/proc/self' ) ) {
			$s = @file_get_contents( "/proc/{$pid}/stat" );
			if ( false === $s ) return '';
			$f = explode( ' ', substr( $s, strrpos( $s, ')' ) + 2 ) );
			if ( isset( $f[0] ) && in_array( $f[0], array( 'Z', 'X', 'x' ), true ) ) return ''; // QA r18 T1: a zombie (killed, not collected yet) has stopped
			return isset( $f[19] ) ? (string) $f[19] : null;
		}
		if ( function_exists( 'posix_kill' ) ) return @posix_kill( $pid, 0 ) ? null : '';
		return null;
	}

	/**
	 * The test run a ctl.php call works for: the nearest parent process that is not a shell or a wrapper (the node or
	 * php process of the test; `wp eval-file` and `php -r` are started by it, directly or through `sh -c`). Without
	 * /proc (Windows) this process itself.
	 */
	function efb_e2e_nq_owner_pid() {
		$pid = getmypid();
		if ( ! is_dir( '/proc/self' ) ) return (int) $pid;
		$wrap = array( 'sh', 'bash', 'dash', 'zsh', 'ash', 'ksh', 'busybox', 'env', 'timeout', 'nice', 'nohup', 'stdbuf', 'xargs', 'sudo', 'setsid', 'flock' );
		for ( $i = 0; $i < 8; $i++ ) {
			$s = @file_get_contents( "/proc/{$pid}/stat" );
			if ( false === $s ) break;
			$f   = explode( ' ', substr( $s, strrpos( $s, ')' ) + 2 ) );
			$ppid = isset( $f[1] ) ? (int) $f[1] : 0;
			if ( $ppid <= 1 ) break;
			$exe  = @readlink( "/proc/{$ppid}/exe" );
			$name = $exe ? basename( (string) $exe ) : trim( (string) @file_get_contents( "/proc/{$ppid}/comm" ) );
			if ( ! in_array( preg_replace( '/[0-9.]+$/', '', $name ), $wrap, true ) ) return $ppid;
			$pid = $ppid;
		}
		return (int) getmypid();
	}

	/** Whether the run that made the park is gone (no record: a park of an older helper, whose run cannot be told). */
	function efb_e2e_nq_park_stale( $by ) {
		if ( ! is_array( $by ) || empty( $by['pid'] ) ) return true;
		$now = efb_e2e_nq_pid_start( $by['pid'] );
		if ( '' === $now ) return true;
		if ( null === $now || null === ( $by['start'] ?? null ) ) return microtime( true ) - (float) ( $by['t'] ?? 0 ) > 6 * 3600;
		return (string) $now !== (string) $by['start']; // the number was taken by another process
	}

	/**
	 * QA r17 T1: puts back the jobs a run that is gone had set aside (a SIGKILL, a suite timeout); returns a report
	 * line, or '' when nothing was parked or the run that parked them is still running.
	 */
	function efb_e2e_nq_sweep() {
		global $wpdb;
		if ( function_exists( 'wp_cache_delete' ) ) { wp_cache_delete( 'efb_e2e_nq_parked', 'options' ); wp_cache_delete( 'efb_e2e_nq_parked_by', 'options' ); wp_cache_delete( 'notoptions', 'options' ); }
		$parked = get_option( 'efb_e2e_nq_parked', null );
		if ( null === $parked ) {
			if ( null !== get_option( 'efb_e2e_nq_parked_by', null ) && efb_e2e_nq_park_stale( get_option( 'efb_e2e_nq_parked_by' ) ) ) delete_option( 'efb_e2e_nq_parked_by' ); // killed before it parked anything
			return '';
		}
		$by = get_option( 'efb_e2e_nq_parked_by', null );
		if ( ! efb_e2e_nq_park_stale( $by ) ) return '';
		$n = efb_e2e_nq_unpark();
		return 'site-keep: a test run that was stopped (process ' . ( is_array( $by ) ? (int) ( $by['pid'] ?? 0 ) : '?' ) . ') had set aside ' . (int) $n . ' notification job(s) of the site (nq-park); each is back as it was (queued again, or failed and shown to the owner), so WP-Cron sends the queued ones.';
	}

	/** Puts back what an earlier park set aside; returns how many jobs. */
	function efb_e2e_nq_unpark() {
		global $wpdb;
		$parked = get_option( 'efb_e2e_nq_parked', array() );
		$t      = efb_e2e_nq_table();
		$n      = 0;
		if ( $t !== '' && is_array( $parked ) ) {
			foreach ( $parked as $id => $was ) {
				$n += (int) $wpdb->update( $t, array( 'state' => (string) $was[0], 'next_at' => (int) $was[1] ), array( 'id' => (int) $id, 'state' => 'parked' ) );
			}
		}
		delete_option( 'efb_e2e_nq_parked' );
		delete_option( 'efb_e2e_nq_parked_by' );
		// A test may have cleared the retry event meanwhile: the jobs put back keep one (as Notify_Queue::run() does).
		if ( $n && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'emsfb_notify_retry' ) ) {
			$next = (int) $wpdb->get_var( "SELECT MIN(next_at) FROM `{$t}` WHERE state = 'queued'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $next ) wp_schedule_single_event( max( time() + 1, $next ), 'emsfb_notify_retry' );
		}
		return $n;
	}

	/**
	 * Sets aside every job still to be sent or shown; returns how many. $owner: the process of the test run it is for
	 * (ctl.php passes efb_e2e_nq_owner_pid()); a test that calls this inside its own PHP process is that run itself.
	 */
	function efb_e2e_nq_park( $owner = 0 ) {
		global $wpdb;
		efb_e2e_nq_unpark();
		$t = efb_e2e_nq_table();
		if ( $t === '' ) return 0;
		$rows = $wpdb->get_results( "SELECT id, state, next_at FROM `{$t}` WHERE state IN ('queued', 'sending', 'failed')", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$keep = array();
		foreach ( (array) $rows as $r ) $keep[ (int) $r['id'] ] = array( (string) $r['state'], (int) $r['next_at'] );
		if ( ! $keep ) return 0;
		// QA r17 T1: who parked them, before anything is parked, so a sweep can put them back once that run is gone.
		$owner = (int) $owner > 0 ? (int) $owner : (int) getmypid();
		update_option( 'efb_e2e_nq_parked_by', array( 'pid' => $owner, 'start' => efb_e2e_nq_pid_start( $owner ), 't' => microtime( true ) ), false );
		update_option( 'efb_e2e_nq_parked', $keep, false ); // first, so an unpark always knows them
		foreach ( $keep as $id => $was ) $wpdb->update( $t, array( 'state' => 'parked' ), array( 'id' => (int) $id, 'state' => $was[0] ) );
		return count( $keep );
	}
}
