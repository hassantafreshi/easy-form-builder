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
 * Loaded inside WordPress (tests/e2e-wp/ctl.php site-snap | site-restore | site-keep | site-release). Local test site
 * only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_site_snap' ) ) {
	/** The settings and options a test may change (the owner's plan, settings, the test mail recorder). */
	function efb_e2e_site_names( array $extra ) {
		$base = array( 'emsfb_settings', 'emsfb_pro', 'emsfb_pro_activeCode', 'efb_e2e_capture_mail', 'efb_e2e_mails', 'efb_e2e_mail_bodies' );
		if ( in_array( '!only', $extra, true ) ) $base = array(); // QA r17 T4: only the named items (efb_e2e_site_keep() with $with_row false)
		$extra = array_diff( $extra, array( '!only' ) );
		return array_values( array_unique( array_filter( array_map( 'trim', array_merge( $base, $extra ) ), 'strlen' ) ) );
	}

	/** $with_row false (QA r17 T4, a keep of only the named items): the settings row is not part of the snapshot. */
	function efb_e2e_site_snap( array $names, $with_row = true ) {
		global $wpdb;
		$row = $with_row ? $wpdb->get_row( "SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A ) : null; // phpcs:ignore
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
			if ( substr( $n, -1 ) === '%' ) {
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
		if ( ! $with_row ) $snap['only'] = true;
		if ( $pat ) $snap['patterns'] = $pat;
		if ( $um ) $snap['usermeta'] = $um;
		return $snap;
	}

	function efb_e2e_site_put( array $want ) {
		global $wpdb;
		if ( ! isset( $want['options'] ) || ! is_array( $want['options'] ) ) return false;
		if ( ! empty( $want['row']['id'] ) ) {
			$wpdb->update( $wpdb->prefix . 'emsfb_setting', array( 'setting' => base64_decode( $want['row']['setting'] ) ), array( 'id' => (int) $want['row']['id'] ) );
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
		foreach ( isset( $want['usermeta'] ) ? (array) $want['usermeta'] : array() as $key => $rows ) {
			$now = efb_e2e_site_snap( array( 'usermeta:' . $key ) );
			if ( ( $now['usermeta'][ $key ] ?? array() ) == $rows ) continue;
			$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => (string) $key ) );
			foreach ( (array) $rows as $r ) $wpdb->insert( $wpdb->usermeta, array( 'user_id' => (int) $r[0], 'meta_key' => (string) $key, 'meta_value' => base64_decode( $r[1] ) ) );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		delete_transient( 'emsfb_settings_transient' );
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		if ( function_exists( 'get_setting_Emsfb' ) ) get_setting_Emsfb( '_clear_cache' );
		$um_names = array_map( function ( $k ) { return 'usermeta:' . $k; }, array_keys( isset( $want['usermeta'] ) ? (array) $want['usermeta'] : array() ) );
		$now = efb_e2e_site_snap( array_merge( array_keys( $want['options'] ), isset( $want['patterns'] ) ? (array) $want['patterns'] : array(), $um_names ), empty( $want['only'] ) );
		if ( ( $now['usermeta'] ?? array() ) != ( $want['usermeta'] ?? array() ) ) return false;
		$row_ok = null === $want['row'] || ( $now['row'] && (int) $now['row']['id'] === (int) $want['row']['id'] && $now['row']['setting'] === $want['row']['setting'] );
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
			return isset( $f[19] ) ? (string) $f[19] : null;
		}
		if ( function_exists( 'posix_kill' ) ) return @posix_kill( $pid, 0 ) ? null : '';
		return null;
	}

	/** Whether a kept snapshot's process is gone (or, when that cannot be told, the snapshot is over 6 hours old). */
	function efb_e2e_site_stale( array $k ) {
		$now = efb_e2e_site_pid_start( $k['pid'] ?? 0 );
		if ( '' === $now ) return true;
		if ( null === $now || null === ( $k['start'] ?? null ) ) return microtime( true ) - (float) ( $k['t'] ?? 0 ) > 6 * 3600;
		return (string) $now !== (string) $k['start']; // the number was taken by another process
	}

	/** The items of a snapshot: 'row:<key>' per top-level settings key (or 'row' when the row is not JSON), 'option:<name>', 'usermeta:<key>'. */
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
		foreach ( (array) ( $snap['options'] ?? array() ) as $n => $v ) $i[ 'option:' . $n ] = $v;
		foreach ( (array) ( $snap['usermeta'] ?? array() ) as $k => $v ) $i[ 'usermeta:' . $k ] = $v;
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

	/** Records how process $pid's kept items look now: what it has left so far (QA r16 T4). */
	function efb_e2e_site_touch( $pid ) {
		global $wpdb;
		// Read fresh: another process (a request, a ctl call) may have changed them since this one started.
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'efb_e2e_site_keeps' ) ); // phpcs:ignore
		$keeps = null === $raw ? array() : maybe_unserialize( $raw );
		if ( ! is_array( $keeps ) || ! $keeps ) return false;
		$names = array();
		$row   = false;
		foreach ( $keeps as $k ) {
			if ( (int) ( $k['pid'] ?? 0 ) !== (int) $pid || ! isset( $k['names'] ) || efb_e2e_site_stale( $k ) ) continue;
			$names = array_merge( $names, (array) $k['names'] );
			$row   = $row || empty( $k['snap']['only'] );
		}
		if ( ! $names ) return false;
		$fp   = efb_e2e_site_fingerprint( array_values( array_unique( $names ) ), $row );
		$name = efb_e2e_site_seen_name( $pid );
		wp_cache_delete( $name, 'options' );
		$was = get_option( $name, array() );
		if ( is_array( $was ) && isset( $was['seen'] ) && $was['seen'] === $fp ) return true;
		update_option( $name, array( 'seen' => $fp, 't' => microtime( true ) ), false );
		return true;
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
		$src  = "<?php\n/* TEST ONLY (tests/e2e-wp/site-keep.php, QA r17 T2): while test run " . (int) $pid . " keeps this site, each request records how it left\n"
			. " * the kept settings, so the run's own changes are put back if it is stopped. Removed when the run ends (or by the next run). */\n"
			. "add_action( 'shutdown', static function () {\n"
			. "\t\$f = " . var_export( __FILE__, true ) . ";\n"
			. "\tif ( ! is_readable( \$f ) ) return;\n"
			. "\trequire_once \$f;\n"
			. "\ttry { if ( function_exists( 'efb_e2e_site_touch' ) ) efb_e2e_site_touch( " . (int) $pid . " ); } catch ( \\Throwable \$e ) { /* the site is gone */ }\n"
			. "}, PHP_INT_MAX );\n";
		$dir = efb_e2e_site_made_dir();
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0777, true ) ) return false;
		if ( ! is_dir( $mu ) && ! @mkdir( $mu, 0777, true ) ) return false;
		// Recorded before it is written, so a kill between the two never leaves an unrecorded file.
		$rec = array( 'file' => $file, 'kind' => 'keep-watch', 'pid' => (int) $pid, 'start' => efb_e2e_site_pid_start( $pid ), 't' => microtime( true ), 'sha1' => sha1( $src ) );
		if ( false === @file_put_contents( $dir . '/' . $file . '.json', wp_json_encode( $rec ) ) ) return false;
		return false !== @file_put_contents( $mu . '/' . $file, $src );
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
		register_shutdown_function( function () use ( $pid ) { try { efb_e2e_site_touch( $pid ); } catch ( \Throwable $e ) { /* the site is gone */ } } );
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
	 * Puts back the snapshots of runs that were stopped, item by item: an item is put back (to the oldest stopped
	 * run's value) only when it is still as a stopped run left it; otherwise it stays as it is now, is reported, and
	 * the run's start value is kept in efb_e2e_site_keeps_held. Returns array( count, report lines ).
	 */
	function efb_e2e_site_sweep_report() {
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		if ( ! is_array( $keeps ) || ! $keeps ) return array( 0, array() );
		$stale = array_values( array_filter( $keeps, 'efb_e2e_site_stale' ) );
		if ( ! $stale ) return array( 0, array() );
		usort( $stale, function ( $a, $b ) { return ( $a['t'] ?? 0 ) <=> ( $b['t'] ?? 0 ); } ); // oldest first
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
			$keys = array_unique( array_merge( array_keys( $wI ), array_keys( (array) $seen ) ) );
			foreach ( $keys as $key ) {
				if ( ! array_key_exists( $key, $want ) ) $want[ $key ] = $wI[ $key ] ?? null;
				if ( is_array( $seen ) ) $left[ $key ][] = $seen[ $key ] ?? efb_e2e_site_hash( null ); // not in it: the run had removed it
				if ( $j > 0 ) $left[ $key ][] = efb_e2e_site_hash( $wI[ $key ] ?? null ); // a later run's start: an earlier stopped run's change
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
			else $kept[ $key ] = $w;
		}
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
		// emsfb_settings is the plugin's copy of the settings row: when the row is put back whole, so is its copy.
		if ( $rowPut && ! $rowKept && array_key_exists( 'option:emsfb_settings', $kept ) ) {
			$put['option:emsfb_settings'] = $kept['option:emsfb_settings'];
			unset( $kept['option:emsfb_settings'] );
		}
		foreach ( $put as $key => $w ) {
			if ( 0 === strpos( $key, 'option:' ) ) $part['options'][ substr( $key, 7 ) ] = $w;
			if ( 0 === strpos( $key, 'usermeta:' ) ) $part['usermeta'][ substr( $key, 9 ) ] = null === $w ? array() : $w;
		}
		if ( $put || $rowBytes ) efb_e2e_site_put( $part );
		$label = function ( $key ) {
			if ( 'row' === $key ) return 'the settings row';
			if ( 0 === strpos( $key, 'row:' ) ) return substr( $key, 4 ) . ' (settings)';
			if ( 0 === strpos( $key, 'option:' ) ) return substr( $key, 7 );
			return 'user meta ' . substr( $key, 9 );
		};
		$pids  = implode( ', ', array_map( function ( $k ) { return (string) ( $k['pid'] ?? '?' ); }, $stale ) );
		$lines = array();
		if ( $put ) $lines[] = 'site-keep: a test run that was stopped (process ' . $pids . ') had changed the site; put back as it was before that run: ' . implode( ', ', array_map( $label, array_keys( $put ) ) ) . '.';
		if ( $rowBytes ) $lines[] = 'site-keep: a test run that was stopped (process ' . $pids . ') had stored the settings row again with the same values in another form (for example "/" for "\\/"); its original bytes are put back.';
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
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$rest  = array_values( array_filter( is_array( $keeps ) ? $keeps : array(), function ( $k ) { return ! efb_e2e_site_stale( $k ); } ) );
		if ( $rest ) update_option( 'efb_e2e_site_keeps', $rest, false );
		else delete_option( 'efb_e2e_site_keeps' );
		return array( count( $stale ), $lines );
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
		foreach ( is_dir( $dir ) ? (array) glob( $dir . '/*.json' ) : array() as $rec ) {
			$r = json_decode( (string) @file_get_contents( $rec ), true );
			if ( ! is_array( $r ) || empty( $r['file'] ) ) continue;
			$file = $mu . '/' . basename( (string) $r['file'] ); // only in mu-plugins, never elsewhere
			$known[ basename( $file ) ] = true;
			if ( ! efb_e2e_site_stale( $r ) ) continue;
			if ( is_file( $file ) ) {
				if ( ! isset( $r['sha1'] ) || sha1_file( $file ) !== (string) $r['sha1'] ) {
					$lines[] = 'site-keep: ' . basename( $file ) . ' was written by a test run that was stopped, but it was changed since; it is left in place. Remove it by hand if it is not wanted' . ( in_array( $r['kind'] ?? '', array( 'keep-watch', 'temp' ), true ) ? '.' : ' (while it is there the site\'s mail may be diverted).' );
					continue; // its record stays: reported again next time
				}
				@unlink( $file );
				if ( 'keep-watch' === ( $r['kind'] ?? '' ) ) {
					$lines[] = 'site-keep: removed the watcher ' . basename( $file ) . ' left by a test run that was stopped (process ' . (int) ( $r['pid'] ?? 0 ) . ').';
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

	/** $with_row false (QA r17 T4): keep only the named items (a run that only switches the language), not the settings row. */
	function efb_e2e_site_keep( $pid, array $names, $with_row = true ) {
		$mu    = efb_e2e_site_mu_sweep();
		$swept = efb_e2e_site_sweep_report();
		// QA r17 T1: the notifications a stopped run had parked are queued again.
		require_once __DIR__ . '/nq-park.php';
		$nq = efb_e2e_nq_sweep();
		if ( '' !== $nq ) $swept[1][] = $nq;
		$snap  = efb_e2e_site_snap( $names, $with_row );
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$keeps = is_array( $keeps ) ? $keeps : array();
		$keeps[] = array( 'pid' => (int) $pid, 'start' => efb_e2e_site_pid_start( $pid ), 't' => microtime( true ), 'names' => array_values( $names ), 'seen' => array_map( 'efb_e2e_site_hash', efb_e2e_site_items( $snap ) ), 'snap' => $snap );
		update_option( 'efb_e2e_site_keeps', $keeps, false ); // before the test changes anything
		if ( ! efb_e2e_site_watch( $pid ) ) $swept[1][] = 'site-keep: note: the watcher mu-plugin could not be written; a change this run makes only through HTTP is treated as the owner\'s if the run is killed.';
		$snap['stale_restored'] = $swept[0];
		$snap['report']         = array_merge( $mu, $swept[1] );
		return $snap;
	}

	/** Puts back what process $pid kept (its first snapshot) and forgets it. */
	function efb_e2e_site_release( $pid ) {
		$keeps = get_option( 'efb_e2e_site_keeps', array() );
		$keeps = is_array( $keeps ) ? $keeps : array();
		$mine  = array_values( array_filter( $keeps, function ( $k ) use ( $pid ) { return (int) ( $k['pid'] ?? 0 ) === (int) $pid; } ) );
		if ( ! $mine ) { efb_e2e_site_unwatch( $pid ); return array( 'same' => false, 'error' => 'nothing kept for this process' ); }
		usort( $mine, function ( $a, $b ) { return ( $b['t'] ?? 0 ) <=> ( $a['t'] ?? 0 ); } );
		$same = true;
		foreach ( $mine as $k ) $same = efb_e2e_site_put( $k['snap'] );
		$left = array_values( array_filter( $keeps, function ( $k ) use ( $pid ) { return (int) ( $k['pid'] ?? 0 ) !== (int) $pid; } ) );
		if ( $left ) update_option( 'efb_e2e_site_keeps', $left, false );
		else delete_option( 'efb_e2e_site_keeps' );
		delete_option( efb_e2e_site_seen_name( $pid ) );
		efb_e2e_site_unwatch( $pid ); // QA r17 T2 B
		return array( 'same' => $same );
	}
}
