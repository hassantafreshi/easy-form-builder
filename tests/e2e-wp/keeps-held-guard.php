<?php
/**
 * QA r19 T2 (decision 23 on test sites): the keep guards (tests/test-tests-keep-site-r16/r17/r18.php) tidied up by
 * deleting every efb_e2e_site_* option, which also deleted efb_e2e_site_keeps_held: the keep sweep's own report of the
 * values from before a killed run that the owner had changed again (tests/e2e-wp/site-keep.php). That record is the
 * owner's: a guard keeps it as it was and passes with it there.
 *
 * efb_e2e_held_begin( $H ): what the record is now; when the site has none, a marked one is added for the run, so a
 *   guard always proves it keeps one. efb_e2e_held_reset( $H, $st ): puts the record back as it was at the begin (after a
 *   step of the guard that adds its own report to it on purpose). efb_e2e_held_same( $H, $st ): true when it is still as
 *   at the begin. efb_e2e_held_end( $H, $st ): puts back what the site had before the guard (nothing, when it had none)
 *   and returns whether the record was still as at the begin.
 *
 * $H is an EfbF11Http / EfbF12bHttp (tests/f11-http-lib.php). Used by test processes, not inside WordPress.
 */

const EFB_E2E_HELD = 'efb_e2e_site_keeps_held';

/** The record as stored (array( v => base64 value, a => autoload )), or null when there is none. */
function efb_e2e_held_get( $H ) {
	$s = $H->ctl( 'site-snap', '!only,' . EFB_E2E_HELD );
	if ( ! is_array( $s ) || ! array_key_exists( 'options', $s ) ) throw new RuntimeException( 'site-snap failed' );
	return $s['options'][ EFB_E2E_HELD ] ?? null;
}

/** Stores the record byte for byte (null: removes it); true when it is then as wanted. */
function efb_e2e_held_put( $H, $o ) {
	return $H->restore_site( array( 'row' => null, 'only' => true, 'options' => array( EFB_E2E_HELD => $o ) ) );
}

function efb_e2e_held_begin( $H ) {
	$orig = efb_e2e_held_get( $H );
	if ( null === $orig ) {
		$rec = array( array( 'pids' => 'guard ' . getmypid(), 't' => microtime( true ), 'kept' => array( 'option:efb_e2e_held_probe' => null ), 'note' => 'added by ' . basename( $_SERVER['SCRIPT_NAME'] ?? 'a keep guard' ) . ' for its run' ) );
		efb_e2e_held_put( $H, array( 'v' => base64_encode( serialize( $rec ) ), 'a' => 'off' ) );
	}
	return array( 'orig' => $orig, 'now' => efb_e2e_held_get( $H ) );
}

function efb_e2e_held_same( $H, array $st ) {
	return efb_e2e_held_get( $H ) == $st['now'];
}

function efb_e2e_held_reset( $H, array $st ) {
	return efb_e2e_held_same( $H, $st ) || efb_e2e_held_put( $H, $st['now'] );
}

function efb_e2e_held_end( $H, array $st ) {
	$same = efb_e2e_held_same( $H, $st );
	efb_e2e_held_put( $H, $st['orig'] );
	return $same;
}
