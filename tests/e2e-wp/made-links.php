<?php
/**
 * QA r20 T5 (decision 23 on test sites): the links a test run changes (tests/payout-mixed-lib.php: the site's plugin
 * folder, the working copy's vendor/<add-on>). What each link was is written down before it is changed
 * (<site>/wp-content/efb-e2e-made/links-<pid>.json: process, its start time, path => target before, targets set by the
 * run); it goes back when the run ends or, after a kill, at the next helper call. A link somebody changed since (its
 * target is none of those the run set) stays as it is.
 *
 * Before, the run linked its own tree at the end, whatever the site had used, and a killed one left the site on the OLD
 * core. Needs no WordPress. Local test site only.
 */

if ( ! function_exists( 'efb_e2e_links_note' ) ) {
	/** Start time of process $pid ('' = gone or a zombie, null = cannot be told). */
	function efb_e2e_links_start( $pid ) {
		if ( ! is_dir( '/proc/self' ) ) return null;
		$s = @file_get_contents( '/proc/' . (int) $pid . '/stat' );
		if ( false === $s ) return '';
		$f = explode( ' ', substr( $s, strrpos( $s, ')' ) + 2 ) );
		return in_array( $f[0], array( 'Z', 'X', 'x' ), true ) ? '' : ( isset( $f[19] ) ? (string) $f[19] : null );
	}

	function efb_e2e_links_set( $path, $target ) {
		if ( is_link( $path ) && readlink( $path ) === $target ) return true;
		$tmp = $path . '.efbtmp';
		@unlink( $tmp );
		return @symlink( $target, $tmp ) && @rename( $tmp, $path ); // never a moment without the link
	}

	/** Run $pid is about to point $path at $target: what it is now is recorded (once), and the new target. */
	function efb_e2e_links_note( $dir, $pid, $path, $target ) {
		$rec = $dir . '/links-' . (int) $pid . '.json';
		$r   = json_decode( (string) @file_get_contents( $rec ), true );
		if ( ! is_array( $r ) ) $r = array( 'kind' => 'links', 'pid' => (int) $pid, 'start' => efb_e2e_links_start( $pid ), 't' => microtime( true ), 'links' => array() );
		if ( ! isset( $r['links'][ $path ] ) ) $r['links'][ $path ] = array( 'before' => is_link( $path ) ? readlink( $path ) : null, 'set' => array() );
		if ( null === $r['links'][ $path ]['before'] && file_exists( $path ) && ! is_link( $path ) ) return false; // a real folder is never replaced
		$r['links'][ $path ]['set'] = array_values( array_unique( array_merge( $r['links'][ $path ]['set'], array( $target ) ) ) );
		// QA r21 T4: a request of the site that ends right now removes this folder when it is empty (site-keep.php): once more.
		for ( $i = 0; $i < 5; $i++ ) {
			if ( ! is_dir( $dir ) ) @mkdir( $dir, 0777, true );
			if ( false !== @file_put_contents( $rec . '.tmp', json_encode( $r ) ) && @rename( $rec . '.tmp', $rec ) ) return true;
		}
		return false;
	}

	/** Puts back the links of run $only, or of every run that is gone. $dry: only the report lines. */
	function efb_e2e_links_sweep( $dir, $only = 0, $dry = false ) {
		$lines = array();
		foreach ( (array) glob( $dir . '/links-*.json' ) as $rec ) {
			$r = json_decode( (string) @file_get_contents( $rec ), true );
			if ( ! is_array( $r ) || empty( $r['pid'] ) ) continue;
			if ( $only ) {
				if ( (int) $r['pid'] !== (int) $only ) continue;
			} else {
				$now = efb_e2e_links_start( $r['pid'] );
				if ( null === $now || null === $r['start'] ? microtime( true ) - (float) $r['t'] <= 6 * 3600 : $now === $r['start'] ) continue;
			}
			$ok = true;
			foreach ( $r['links'] as $path => $l ) {
				$at = is_link( $path ) ? readlink( $path ) : null;
				if ( $at === $l['before'] || ( null === $at && file_exists( $path ) ) ) continue;
				if ( ! in_array( $at, $l['set'], true ) ) { $lines[] = "site-keep: note: {$path} was changed by a test run and again since; it is left as it is."; continue; }
				$lines[] = "site-keep: put back the link {$path} that a test run changed (process " . (int) $r['pid'] . ').';
				if ( ! $dry ) $ok = ( null === $l['before'] ? @unlink( $path ) : efb_e2e_links_set( $path, $l['before'] ) ) && $ok;
			}
			if ( ! $dry && $ok ) @unlink( $rec );
		}
		if ( ! $dry && is_dir( $dir ) && ! glob( $dir . '/*' ) ) @rmdir( $dir );
		return $lines;
	}
}
