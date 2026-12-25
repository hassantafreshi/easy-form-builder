<?php
/**
 * Plugin Name: EFB e2e F06 helpers (local test site only)
 * Description: For tests/test-advdate-submission-http.php and the e2e scenario "f06": (1) the plan the
 *              calendar rules follow (efb_calendar_plan_rank) from the option efb_e2e_f06_plan, because a
 *              Pro plan without a licence falls back to Free Plus on this site; (2) a stand-in of the
 *              future Booking add-on on the documented hooks: efb_date_availability says "full" for the
 *              dates in efb_e2e_f06_full, efb_date_before_commit takes one place per date (dates in
 *              efb_e2e_f06_taken are refused), efb_date_after_commit / efb_date_commit_failed are
 *              recorded in efb_e2e_f06_log. Copied by `ctl.php f06-mu`.
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
add_filter(
	'efb_calendar_plan_rank',
	static function ( $rank ) {
		$p = get_option( 'efb_e2e_f06_plan', '' );
		return '' === $p ? $rank : (int) $p;
	}
);
add_filter(
	'efb_date_availability',
	static function ( $status, $iso ) {
		$full = (array) get_option( 'efb_e2e_f06_full', array() );
		return in_array( $iso, $full, true ) ? array( 'available' => false, 'code' => 'full' ) : $status;
	},
	10,
	2
);
add_filter(
	'efb_date_before_commit',
	static function ( $ok, $rows, $form_id ) {
		if ( ! get_option( 'efb_e2e_f06_booking' ) ) {
			return $ok;
		}
		$taken = (array) get_option( 'efb_e2e_f06_taken', array() );
		// A value is one date, a stay "a/b" or a list "a,b"; each date takes a place.
		$dates = static function ( $v ) {
			return array_map( static function ( $p ) { return explode( 'T', $p )[0]; }, preg_split( '#[/,]#', (string) $v ) );
		};
		foreach ( $rows as $r ) {
			if ( array_intersect( $dates( $r['value'] ), $taken ) ) {
				return new WP_Error( 'full', 'This date was just booked by someone else.', array( 'field_id' => $r['id_'] ) );
			}
		}
		foreach ( $rows as $r ) {
			$taken = array_merge( $taken, $dates( $r['value'] ) );
		}
		update_option( 'efb_e2e_f06_taken', array_values( array_unique( $taken ) ), false );
		return $ok;
	},
	10,
	3
);
add_action(
	'efb_date_after_commit',
	static function ( $rows, $form_id, $track ) {
		$log   = (array) get_option( 'efb_e2e_f06_log', array() );
		$log[] = array( 'after', (int) $form_id, (string) $track, count( $rows ) );
		update_option( 'efb_e2e_f06_log', array_slice( $log, -20 ), false );
	},
	10,
	3
);
add_action(
	'efb_date_commit_failed',
	static function ( $rows, $form_id ) {
		$log   = (array) get_option( 'efb_e2e_f06_log', array() );
		$log[] = array( 'failed', (int) $form_id, '', count( $rows ) );
		update_option( 'efb_e2e_f06_log', array_slice( $log, -20 ), false );
	},
	10,
	2
);
/* (3) A low rate limit for the REST test (efb_calendar_rest_per_minute) while efb_e2e_f06_rate is set. */
add_filter(
	'efb_calendar_rest_per_minute',
	static function ( $n ) {
		$v = get_option( 'efb_e2e_f06_rate', '' );
		return '' === $v ? $n : (int) $v;
	}
);
