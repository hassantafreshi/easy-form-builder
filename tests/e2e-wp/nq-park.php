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
		// A test may have cleared the retry event meanwhile: the jobs put back keep one (as Notify_Queue::run() does).
		if ( $n && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'emsfb_notify_retry' ) ) {
			$next = (int) $wpdb->get_var( "SELECT MIN(next_at) FROM `{$t}` WHERE state = 'queued'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $next ) wp_schedule_single_event( max( time() + 1, $next ), 'emsfb_notify_retry' );
		}
		return $n;
	}

	/** Sets aside every job still to be sent or shown; returns how many. */
	function efb_e2e_nq_park() {
		global $wpdb;
		efb_e2e_nq_unpark();
		$t = efb_e2e_nq_table();
		if ( $t === '' ) return 0;
		$rows = $wpdb->get_results( "SELECT id, state, next_at FROM `{$t}` WHERE state IN ('queued', 'sending', 'failed')", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$keep = array();
		foreach ( (array) $rows as $r ) $keep[ (int) $r['id'] ] = array( (string) $r['state'], (int) $r['next_at'] );
		if ( ! $keep ) return 0;
		update_option( 'efb_e2e_nq_parked', $keep, false ); // first, so an unpark always knows them
		foreach ( $keep as $id => $was ) $wpdb->update( $t, array( 'state' => 'parked' ), array( 'id' => (int) $id, 'state' => $was[0] ) );
		return count( $keep );
	}
}
