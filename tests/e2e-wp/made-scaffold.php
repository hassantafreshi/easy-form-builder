<?php
/**
 * QA r19 T3 (decision 23 on test sites): what a test run sets up on the site for itself is recorded for that run and
 * taken away again when the run has ended (its keep release) or was stopped (the next helper call or keep start), so a
 * killed or forgetful run leaves nothing behind:
 *
 *  - plan-gate switches: an efb_e2e_*_plan / efb_e2e_*_nobypass option set through ctl.php set-option (or restrict-plan)
 *    opens the plan gates of the site for the test's mu-plugins (efb_choices_plan "pro" → "free_plus"). The value
 *    from before the run is recorded before the first change (option efb_e2e_made_switch_<md5 of the name>) and put
 *    back, only when the option is still what the run last set (a later change is the owner's: kept, reported);
 *  - the mu-plugins of those gates (ctl.php f04-mu, f05-mu, f06-mu, f07-mu, f09-mu, f10-mu): one the run copied
 *    where there was none is recorded in wp-content/efb-e2e-made/ (kind "scaffold") and removed like a mail capture,
 *    only when it is still exactly what was copied; one that was there before is never touched;
 *  - test forms: a form a helper call of the run makes (f03-form, f12-form, pay-form, …) is recorded (option
 *    efb_e2e_made_form_<id>: its name, the run, when) and removed as the plugin's own Delete removes a form (with
 *    efb_form_deleted), with its entries (also a bulk seed of 20,000), its statistics, its pages and its submit records (efb_op_* whose result is that form or one of its entries), only
 *    while it still has the name it was made with. Not for the e2e runner (tests/e2e-wp/run.js): its scenarios build
 *    the site the later scenarios use.
 *
 * efb_e2e_scaffold_track( $owner, $sweep ): from now on records for the test run $owner (default: the test process
 *   that started this helper call); first takes away what runs that are gone left ($sweep).
 * efb_e2e_scaffold_sweep( $only ): takes away what runs that are gone left (or, with $only, what run $only set up: its
 *   keep release). Returns report lines.
 *
 * Loaded inside WordPress (tests/e2e-wp/ctl.php, site-keep.php). Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_scaffold_track' ) ) {
	require_once __DIR__ . '/site-keep.php';

	/** Whether $name is a switch that opens a plan gate of the site (read by a test mu-plugin). */
	function efb_e2e_scaffold_is_switch( $name ) {
		return (bool) preg_match( '/^efb_e2e_[a-z0-9_]+_(plan|nobypass)$/', (string) $name );
	}

	function efb_e2e_scaffold_switch_record( $name ) {
		return 'efb_e2e_made_switch_' . md5( (string) $name );
	}

	/** An option as stored (array( v, a )), or null when it does not exist. */
	function efb_e2e_scaffold_raw( $name ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", (string) $name ), ARRAY_A ); // phpcs:ignore
		return $r ? array( 'v' => base64_encode( (string) $r['option_value'] ), 'a' => (string) $r['autoload'] ) : null;
	}

	/** The run this process works for (set by efb_e2e_scaffold_track()). */
	function efb_e2e_scaffold_owner() {
		return (int) ( $GLOBALS['efb_e2e_scaffold_owner'] ?? 0 );
	}

	/** Before a helper call changes switch $name: the value from before the run is recorded (once). */
	function efb_e2e_scaffold_switch_before( $name ) {
		$owner = efb_e2e_scaffold_owner();
		if ( ! $owner || ! efb_e2e_scaffold_is_switch( $name ) ) return;
		$n = efb_e2e_scaffold_switch_record( $name );
		wp_cache_delete( $n, 'options' );
		$r = get_option( $n, null );
		if ( ! is_array( $r ) ) $r = array( 'name' => (string) $name, 'before' => efb_e2e_scaffold_raw( $name ) );
		$r['pid']   = $owner;
		$r['start'] = efb_e2e_site_pid_start( $owner );
		$r['t']     = microtime( true );
		$r['after'] = '?'; // being changed: a kill now still leaves the record (the value is then put back as it was)
		update_option( $n, $r, false );
	}

	/** After the change: what the run left it as. */
	function efb_e2e_scaffold_switch_after( $name ) {
		if ( ! efb_e2e_scaffold_owner() || ! efb_e2e_scaffold_is_switch( $name ) ) return;
		$n = efb_e2e_scaffold_switch_record( $name );
		wp_cache_delete( $n, 'options' );
		$r = get_option( $n, null );
		if ( ! is_array( $r ) ) return;
		$r['after'] = efb_e2e_scaffold_raw( $name );
		update_option( $n, $r, false );
	}

	/** After ctl.php copied mu-plugin $file where there was none: recorded for the run (removed like a mail capture). */
	function efb_e2e_scaffold_mu_made( $file, $src_sha1 ) {
		$owner = efb_e2e_scaffold_owner();
		if ( ! $owner ) return;
		$dir = efb_e2e_site_made_dir();
		if ( ! is_dir( $dir ) ) @mkdir( $dir, 0777, true );
		@file_put_contents( $dir . '/' . basename( (string) $file ) . '.json', wp_json_encode( array( 'file' => basename( (string) $file ), 'kind' => 'scaffold', 'pid' => $owner, 'start' => efb_e2e_site_pid_start( $owner ), 't' => microtime( true ), 'sha1' => (string) $src_sha1 ) ) );
	}

	/** Whether the test process $pid is the e2e runner (tests/e2e-wp/run.js), whose scenarios build the site on purpose. */
	function efb_e2e_scaffold_is_runner( $pid ) {
		$c = is_dir( '/proc/self' ) ? (string) @file_get_contents( '/proc/' . (int) $pid . '/cmdline' ) : '';
		return false !== strpos( str_replace( '\\', '/', $c ), 'e2e-wp/run.js' );
	}

	function efb_e2e_scaffold_form_record( $id ) {
		return 'efb_e2e_made_form_' . (int) $id;
	}

	function efb_e2e_scaffold_track( $owner = 0, $sweep = true ) {
		if ( ! empty( $GLOBALS['efb_e2e_scaffold_tracking'] ) ) return array();
		$GLOBALS['efb_e2e_scaffold_tracking'] = true;
		$lines = $sweep ? efb_e2e_scaffold_sweep() : array();
		if ( ! $owner ) {
			require_once __DIR__ . '/nq-park.php';
			$owner = efb_e2e_nq_owner_pid();
		}
		$owner = (int) $owner;
		if ( $owner < 1 || $owner === (int) getmypid() ) return $lines; // not started by a test process
		$GLOBALS['efb_e2e_scaffold_owner'] = $owner;
		if ( efb_e2e_scaffold_is_runner( $owner ) ) return $lines;
		global $wpdb;
		$t   = $wpdb->prefix . 'emsfb_form';
		$max = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ? (int) $wpdb->get_var( "SELECT MAX(form_id) FROM `{$t}`" ) : -1; // phpcs:ignore
		if ( $max < 0 ) return $lines;
		// The forms this call made are recorded when it ends (efb_e2e_out() exits; a shutdown function still runs).
		register_shutdown_function( static function () use ( $owner, $max, $t ) {
			global $wpdb;
			try {
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT form_id, form_name FROM `{$t}` WHERE form_id > %d ORDER BY form_id", $max ), ARRAY_A ) as $f ) { // phpcs:ignore
					$n = efb_e2e_scaffold_form_record( $f['form_id'] );
					if ( null !== get_option( $n, null ) ) continue;
					update_option( $n, array( 'id' => (int) $f['form_id'], 'name' => (string) $f['form_name'], 'pid' => $owner, 'start' => efb_e2e_site_pid_start( $owner ), 't' => microtime( true ) ), false );
				}
			} catch ( \Throwable $e ) { /* the site is gone */ }
		} );
		return $lines;
	}

	/** Removes test form $fid with its entries, statistics, pages (made since $since) and submit records; returns a summary. */
	function efb_e2e_scaffold_form_remove( $fid, $since ) {
		global $wpdb;
		$fid    = (int) $fid;
		$p      = $wpdb->prefix;
		$tracks = array_flip( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT track FROM `{$p}emsfb_msg_` WHERE form_id = %d", $fid ) ) ) ); // phpcs:ignore
		$n      = count( $tracks );
		if ( $n > 2000 || ! class_exists( '\Emsfb\Privacy' ) ) {
			// A bulk seed (no files, notes or history): at once, as ctl.php f14-clear does.
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$p}emsfb_msg_` WHERE form_id = %d", $fid ) ); // phpcs:ignore
		} else {
			\Emsfb\Privacy::delete_form_entries( $fid ); // with their history, notes and files
		}
		$wpdb->delete( $p . 'emsfb_form', array( 'form_id' => $fid ) );
		do_action( 'efb_form_deleted', $fid ); // as the plugin's own Delete: its revisions, unique-value claims, places, drafts
		$wpdb->delete( $p . 'emsfb_stts_', array( 'fid' => $fid ) );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'emsfb_stats_' ) ) ) $wpdb->delete( $p . 'emsfb_stats_', array( 'form_id' => $fid ) );
		$pages = 0;
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => 50, 's' => 'EMS_Form_Builder id=' . $fid ) ) as $pg ) {
			if ( preg_match( '/\bid=' . $fid . '\b/', (string) $pg->post_content ) && strtotime( $pg->post_date_gmt . ' UTC' ) >= floor( (float) $since ) - 2 ) {
				wp_delete_post( $pg->ID, true );
				$pages++;
			}
		}
		// The submit records (Form_Runtime, efb_op_*) of this form and of its entries' replies.
		$ops = 0;
		foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_op\\_%'", ARRAY_A ) as $o ) { // phpcs:ignore
			$v = maybe_unserialize( $o['option_value'] );
			$r = is_array( $v ) && isset( $v['result'] ) && is_array( $v['result'] ) ? $v['result'] : null;
			if ( ! $r ) continue;
			if ( ( isset( $r['ID'] ) && (int) $r['ID'] === $fid ) || ( isset( $r['track'] ) && isset( $tracks[ (string) $r['track'] ] ) ) ) {
				delete_option( $o['option_name'] );
				$ops++;
			}
		}
		wp_cache_flush();
		return array( 'entries' => $n, 'pages' => $pages, 'ops' => $ops );
	}

	function efb_e2e_scaffold_sweep( $only = 0 ) {
		global $wpdb;
		$lines = array();
		$gone  = function ( array $r ) use ( $only ) {
			if ( $only ) return (int) ( $r['pid'] ?? 0 ) === (int) $only;
			return efb_e2e_site_stale( $r ) && ! efb_e2e_site_inflight_busy( (int) ( $r['pid'] ?? 0 ) );
		};
		$why = $only ? 'which has ended' : 'which has stopped';
		// Plan-gate switches.
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_switch\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( ! is_array( $r ) || empty( $r['name'] ) ) { delete_option( $n ); continue; }
			if ( ! $gone( $r ) ) continue;
			$name = (string) $r['name'];
			$now  = efb_e2e_scaffold_raw( $name );
			if ( $now != ( $r['before'] ?? null ) ) {
				if ( '?' === ( $r['after'] ?? null ) || $now == ( $r['after'] ?? null ) ) {
					$b = $r['before'] ?? null;
					if ( null === $b ) {
						$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
					} elseif ( null === $now ) {
						$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => base64_decode( $b['v'] ), 'autoload' => $b['a'] ) );
					} else {
						$wpdb->update( $wpdb->options, array( 'option_value' => base64_decode( $b['v'] ), 'autoload' => $b['a'] ), array( 'option_name' => $name ) );
					}
					wp_cache_delete( $name, 'options' );
					wp_cache_delete( 'alloptions', 'options' );
					wp_cache_delete( 'notoptions', 'options' );
					$lines[] = 'site-keep: put back the plan-gate switch ' . $name . ' that a test run set (process ' . (int) ( $r['pid'] ?? 0 ) . ', ' . $why . ').';
				} else {
					$lines[] = 'site-keep: note: the plan-gate switch ' . $name . ' was set by a test run (process ' . (int) ( $r['pid'] ?? 0 ) . ') and changed again after that; it is left as it is.';
				}
			}
			delete_option( $n );
		}
		// Test forms.
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_form\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( ! is_array( $r ) || empty( $r['id'] ) ) { delete_option( $n ); continue; }
			if ( ! $gone( $r ) ) continue;
			$name = $wpdb->get_var( $wpdb->prepare( "SELECT form_name FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", (int) $r['id'] ) ); // phpcs:ignore
			if ( null !== $name ) {
				if ( (string) $name !== (string) ( $r['name'] ?? '' ) ) {
					$lines[] = 'site-keep: note: form ' . (int) $r['id'] . ' was made by a test run (process ' . (int) ( $r['pid'] ?? 0 ) . ') but is now called "' . $name . '"; it is left in place.';
				} else {
					$x = efb_e2e_scaffold_form_remove( (int) $r['id'], (float) ( $r['t'] ?? 0 ) );
					$lines[] = 'site-keep: removed the test form "' . $name . '" (' . (int) $r['id'] . ') that a test run made (process ' . (int) ( $r['pid'] ?? 0 ) . ', ' . $why . '), with its ' . $x['entries'] . ' test entr' . ( 1 === $x['entries'] ? 'y' : 'ies' ) . ( $x['pages'] ? ', ' . $x['pages'] . ' page(s)' : '' ) . ( $x['ops'] ? ' and ' . $x['ops'] . ' submit record(s)' : '' ) . '.';
				}
			}
			delete_option( $n );
		}
		// The run's own gate mu-plugins at its release (a stopped run's go through efb_e2e_site_mu_sweep()).
		if ( $only ) {
			$mu = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
			foreach ( (array) glob( efb_e2e_site_made_dir() . '/*.json' ) as $rec ) {
				$r = json_decode( (string) @file_get_contents( $rec ), true );
				if ( ! is_array( $r ) || 'scaffold' !== ( $r['kind'] ?? '' ) || (int) ( $r['pid'] ?? 0 ) !== (int) $only ) continue;
				$file = $mu . '/' . basename( (string) ( $r['file'] ?? '' ) );
				if ( is_file( $file ) && isset( $r['sha1'] ) && sha1_file( $file ) === (string) $r['sha1'] ) @unlink( $file );
				if ( ! is_file( $file ) ) @unlink( $rec );
			}
			$dir = efb_e2e_site_made_dir();
			if ( is_dir( $dir ) && ! glob( $dir . '/*' ) ) @rmdir( $dir );
		}
		return $lines;
	}
}
