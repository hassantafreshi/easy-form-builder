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
 *    efb_form_deleted), with its entries (also a bulk seed of 20,000), its statistics, its notification jobs and its
 *    submit records (efb_op_* whose result is that form or one of its entries), only while it still has the name it was
 *    made with. Not for the whole e2e run (efb_e2e_scaffold_is_runner()): its scenarios build a throw-away site.
 *
 * QA r20 T1 (decision 23): only what the helper call ITSELF inserted is recorded: the id its own INSERT got (wpdb's
 * insert_id right after the statement, read in this process), never "every id above the highest one at the start of
 * the call" (a form the owner saved, or a visitor's entry, while a long call ran was taken for the test's and deleted
 * with it). The same for
 *  - entries a helper call inserts one by one (f13-seed, f14-seed, …; option efb_e2e_made_entry_<id>): removed with
 *    their history and notification jobs while they are still on the same form with the same tracking code, also when
 *    that form is not the test's;
 *  - pages and posts a helper call inserts (ctl.php page, f12-page-multi, …; option efb_e2e_made_page_<id>): removed by
 *    their id while they still have their title, never "a page with the form's shortcode made after the form";
 *  - a test form the run deleted itself: what was left of it (its notification jobs queued since it was made, its
 *    submit records) goes when the run is gone, only while no form of that id exists again.
 *
 * efb_e2e_scaffold_track( $owner, $sweep ): from now on records for the test run $owner (default: the test process
 *   that started this helper call); first takes away what runs that are gone left ($sweep). $self: the test itself, one
 *   that loads WordPress in its own process (tests/run-mark.php).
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
		$r['start'] = efb_e2e_site_run_start( $owner );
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
		@file_put_contents( $dir . '/' . basename( (string) $file ) . '.json', wp_json_encode( array( 'file' => basename( (string) $file ), 'kind' => 'scaffold', 'pid' => $owner, 'start' => efb_e2e_site_run_start( $owner ), 't' => microtime( true ), 'sha1' => (string) $src_sha1 ) ) );
	}

	/**
	 * Whether the test process $pid is the whole e2e run (tests/e2e-wp/run.js without scenario names, or with the
	 * fresh-install scenario 1), which builds a throw-away site on purpose. QA r21 T4: scenarios run on their own are guests
	 * like every other test: what they make is recorded and goes.
	 */
	function efb_e2e_scaffold_is_runner( $pid ) {
		$c = is_dir( '/proc/self' ) ? (string) @file_get_contents( '/proc/' . (int) $pid . '/cmdline' ) : '';
		if ( ! preg_match( '#e2e-wp/run\.js\x00(.*)$#s', str_replace( '\\', '/', $c ), $m ) ) return false;
		$ids = array_filter( explode( "\0", $m[1] ), 'strlen' );
		return ! $ids || in_array( '1', $ids, true );
	}

	function efb_e2e_scaffold_form_record( $id ) {
		return 'efb_e2e_made_form_' . (int) $id;
	}

	/**
	 * QA r20 T1: the next query of this process reads what the INSERT before it got (wpdb keeps insert_id, rows_affected
	 * and last_error of the last statement until the next one starts), so only a row this process itself inserted is
	 * recorded. A multi-row INSERT (the bulk seed) records nothing by itself: its rows go with their test form.
	 */
	function efb_e2e_scaffold_on_query( $q ) {
		if ( ! empty( $GLOBALS['efb_e2e_scaffold_busy'] ) ) return $q;
		efb_e2e_scaffold_take();
		global $wpdb;
		if ( preg_match( '/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+`?' . preg_quote( $wpdb->prefix, '/' ) . '(emsfb_form|emsfb_msg_)`?\s*\(/i', (string) $q, $m ) ) {
			$GLOBALS['efb_e2e_scaffold_pending'] = array( 'kind' => strtolower( $m[1] ), 'q' => (string) $q );
		}
		return $q;
	}

	/** Records form $id for the calling run (or with $base, a record's id, process and time); false when there is none. */
	function efb_e2e_scaffold_note_form( $id, array $base = array() ) {
		global $wpdb;
		$owner = efb_e2e_scaffold_owner();
		$f     = $wpdb->get_row( $wpdb->prepare( "SELECT form_name, form_create_date FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $f || ( ! $base && ! $owner ) ) return false;
		$base += array( 'id' => (int) $id, 'pid' => $owner, 'start' => efb_e2e_site_run_start( $owner ), 't' => microtime( true ) );
		update_option( efb_e2e_scaffold_form_record( $id ), $base + array( 'name' => (string) $f['form_name'], 'born' => (string) $f['form_create_date'] ), false );
		return true;
	}

	/** Records the row the INSERT just before got (see efb_e2e_scaffold_on_query()). */
	function efb_e2e_scaffold_take() {
		global $wpdb;
		$p = $GLOBALS['efb_e2e_scaffold_pending'] ?? null;
		if ( ! is_array( $p ) ) return;
		// A query wpdb runs inside the INSERT's own query() (its charset check) comes before the INSERT has run.
		if ( (string) $wpdb->last_query !== $p['q'] ) return;
		$GLOBALS['efb_e2e_scaffold_pending'] = null;
		$kind = $p['kind'];
		$id   = function_exists( 'efb_e2e_guest_insert_id' ) ? efb_e2e_guest_insert_id() : (int) $wpdb->insert_id; // else: the site still has an older guard
		if ( $id < 1 || '' !== (string) $wpdb->last_error || 1 !== (int) $wpdb->rows_affected ) return;
		$owner = efb_e2e_scaffold_owner();
		if ( ! $owner ) return;
		efb_e2e_scaffold_quiet( static function () use ( $wpdb, $kind, $id, $owner ) {
			$base = array( 'id' => $id, 'pid' => $owner, 'start' => efb_e2e_site_run_start( $owner ), 't' => microtime( true ) );
			if ( 'emsfb_form' === $kind ) {
				efb_e2e_scaffold_note_form( $id, $base );
			} else {
				$e = $wpdb->get_row( $wpdb->prepare( "SELECT form_id, track FROM `{$wpdb->prefix}emsfb_msg_` WHERE msg_id = %d", $id ), ARRAY_A ); // phpcs:ignore
				if ( $e ) update_option( 'efb_e2e_made_entry_' . $id, $base + array( 'form' => (int) $e['form_id'], 'track' => (string) $e['track'] ), false );
			}
		} );
	}

	/**
	 * Runs $fn (a record write) between two statements of the helper call without changing what wpdb says about the
	 * last one: the call may still read $wpdb->insert_id of its INSERT after another query.
	 */
	function efb_e2e_scaffold_quiet( callable $fn ) {
		global $wpdb;
		$keep = array();
		foreach ( array( 'insert_id', 'rows_affected', 'num_rows', 'last_result', 'last_error', 'last_query', 'func_call' ) as $k ) $keep[ $k ] = $wpdb->$k ?? null;
		$GLOBALS['efb_e2e_scaffold_busy'] = true;
		try { $fn(); } catch ( \Throwable $x ) { /* the site is gone */ }
		$GLOBALS['efb_e2e_scaffold_busy'] = false;
		foreach ( $keep as $k => $v ) $wpdb->$k = $v;
	}

	/** QA r20 T1: a page or post this helper call inserted (its id, as wp_insert_post() returned it). */
	function efb_e2e_scaffold_on_post( $id, $post = null, $update = false ) {
		if ( $update || ! is_object( $post ) || ! in_array( (string) $post->post_type, array( 'page', 'post', 'attachment' ), true ) ) return;
		$owner = efb_e2e_scaffold_owner();
		if ( ! $owner || ! empty( $GLOBALS['efb_e2e_scaffold_busy'] ) ) return;
		efb_e2e_scaffold_take();
		efb_e2e_scaffold_quiet( static function () use ( $id, $post, $owner ) {
			update_option( 'efb_e2e_made_page_' . (int) $id, array( 'id' => (int) $id, 'title' => (string) $post->post_title, 'type' => (string) $post->post_type, 'pid' => $owner, 'start' => efb_e2e_site_run_start( $owner ), 't' => microtime( true ) ), false );
		} );
	}

	function efb_e2e_scaffold_track( $owner = 0, $sweep = true, $self = false ) {
		if ( ! empty( $GLOBALS['efb_e2e_scaffold_tracking'] ) ) return array();
		$GLOBALS['efb_e2e_scaffold_tracking'] = true;
		$lines = $sweep ? efb_e2e_scaffold_sweep() : array();
		if ( ! $owner ) {
			require_once __DIR__ . '/nq-park.php';
			$owner = efb_e2e_nq_owner_pid();
		}
		$owner = (int) $owner;
		if ( $owner < 1 || ( $owner === (int) getmypid() && ! $self ) ) return $lines; // not started by a test process
		$GLOBALS['efb_e2e_scaffold_owner'] = $owner;
		if ( efb_e2e_scaffold_is_runner( $owner ) ) return $lines;
		// QA r20 T1: what this call itself inserts, recorded as it happens (a kill right after an INSERT can leave that
		// one row unrecorded: then it stays on the site, it is never someone else's row that goes).
		add_filter( 'query', 'efb_e2e_scaffold_on_query', PHP_INT_MAX );
		add_action( 'wp_insert_post', 'efb_e2e_scaffold_on_post', 10, 3 );
		add_action( 'add_attachment', static function ( $id ) { efb_e2e_scaffold_on_post( $id, get_post( $id ) ); } ); // QA r21 T4: `wp media import`, a file kept in the Media Library
		register_shutdown_function( static function () { try { efb_e2e_scaffold_take(); } catch ( \Throwable $e ) { /* the site is gone */ } } );
		return $lines;
	}

	/** Whether the notification queue table is there (QA r20 T1). */
	function efb_e2e_scaffold_has_queue() {
		global $wpdb;
		$t = $wpdb->prefix . 'emsfb_notify_q';
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t;
	}

	/**
	 * Removes test form $fid (recorded at $since) with its entries, statistics and notification jobs; returns a summary
	 * with the tracking codes of its entries (their submit records go in efb_e2e_scaffold_ops_remove()). QA r20 T1: its
	 * pages are no longer looked up by shortcode and date: a page the run made is recorded by its id
	 * (efb_e2e_made_page_<id>) and goes on its own.
	 */
	function efb_e2e_scaffold_form_remove( $fid, $since ) {
		global $wpdb;
		$fid    = (int) $fid;
		$p      = $wpdb->prefix;
		$tracks = array_flip( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT track FROM `{$p}emsfb_msg_` WHERE form_id = %d", $fid ) ) ) ); // phpcs:ignore
		$n      = count( $tracks );
		// QA r20 T5: the payments of the framework gateways on this form (a fake provider's), with their events and refunds; first,
		// as deleting the entries takes the form's id off them.
		$has = function ( $x ) use ( $wpdb, $p ) { return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $x ) ) === $p . $x; };
		if ( $fid > 0 && $has( 'emsfb_pmt_' ) ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$p}emsfb_pmt_` WHERE form_id = %d", $fid ) ) as $pid ) { // phpcs:ignore
				foreach ( array( 'emsfb_pmt_evt_', 'emsfb_pmt_rfd_' ) as $x ) if ( $has( $x ) ) $wpdb->delete( $p . $x, array( 'payment_id' => (int) $pid ) );
				$wpdb->delete( $p . 'emsfb_pmt_', array( 'id' => (int) $pid ) );
			}
		}
		if ( $n > 2000 || ! class_exists( '\Emsfb\Privacy' ) ) {
			// A bulk seed (no files): at once, as ctl.php f14-clear does, with what the test's list operations wrote about them.
			foreach ( array( 'emsfb_msg_log_', 'emsfb_msg_notes_', 'emsfb_rsp_' ) as $x ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $x ) ) === $p . $x ) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$p}{$x}` WHERE msg_id IN (SELECT msg_id FROM `{$p}emsfb_msg_` WHERE form_id = %d)", $fid ) ); // phpcs:ignore
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$p}emsfb_msg_` WHERE form_id = %d", $fid ) ); // phpcs:ignore
		} else {
			\Emsfb\Privacy::delete_form_entries( $fid ); // with their history, notes and files
		}
		$wpdb->delete( $p . 'emsfb_form', array( 'form_id' => $fid ) );
		do_action( 'efb_form_deleted', $fid ); // as the plugin's own Delete: its revisions, unique-value claims, places, drafts
		$wpdb->delete( $p . 'emsfb_stts_', array( 'fid' => $fid ) );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'emsfb_stats_' ) ) ) $wpdb->delete( $p . 'emsfb_stats_', array( 'form_id' => $fid ) );
		efb_e2e_scaffold_addon_rows_remove( $fid );
		// QA r20 T5: the payments of its entries in the Stripe / PayPal add-ons' list.
		if ( $tracks && $n <= 2000 && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'emsfb_pay_' ) ) === $p . 'emsfb_pay_' ) foreach ( array_keys( $tracks ) as $tr ) if ( '' !== (string) $tr ) $wpdb->delete( $p . 'emsfb_pay_', array( 'track' => (string) $tr ) );
		$jobs = efb_e2e_scaffold_jobs_remove( $fid, null, $since );
		// QA r20 T1: the audit lines about the whole form (an API read of its list: msg_id 0, "form:<id>").
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'emsfb_msg_log_' ) ) === $p . 'emsfb_msg_log_' ) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$p}emsfb_msg_log_` WHERE msg_id = 0 AND field_id = %s", 'form:' . $fid ) ); // phpcs:ignore
		wp_cache_flush();
		return array( 'entries' => $n, 'jobs' => $jobs, 'tracks' => $tracks );
	}

	/** QA r20 T3: what the SMS add-on stores about test form $fid (its texts and numbers; the add-on keeps them on a delete). */
	function efb_e2e_scaffold_addon_rows_remove( $fid ) {
		global $wpdb;
		$t = $wpdb->prefix . 'emsfb_sms_contact';
		if ( (int) $fid > 0 && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) $wpdb->delete( $t, array( 'form_id' => (int) $fid ) );
	}

	/**
	 * QA r20 T1: the notification jobs of a test form (or of one of its entries, $track) queued since the form or entry
	 * was made ($since): jobs of a form id only exist for forms of that id, and the form was the run's from $since on.
	 */
	function efb_e2e_scaffold_jobs_remove( $fid, $track, $since ) {
		global $wpdb;
		if ( ! efb_e2e_scaffold_has_queue() ) return 0;
		$q = "DELETE FROM `{$wpdb->prefix}emsfb_notify_q` WHERE form_id = %d AND created >= %d";
		$a = array( (int) $fid, (int) floor( (float) $since ) - 2 );
		if ( null !== $track ) { $q .= ' AND track = %s'; $a[] = (string) $track; }
		return (int) $wpdb->query( $wpdb->prepare( $q, $a ) ); // phpcs:ignore
	}

	/** The submit records (Form_Runtime, efb_op_*) whose result is one of the forms $fids or of the entries $tracks. */
	function efb_e2e_scaffold_ops_remove( array $fids, array $tracks ) {
		global $wpdb;
		if ( ! $fids && ! $tracks ) return 0;
		$ops = 0;
		foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_op\\_%'", ARRAY_A ) as $o ) { // phpcs:ignore
			$v = maybe_unserialize( $o['option_value'] );
			$r = is_array( $v ) && isset( $v['result'] ) && is_array( $v['result'] ) ? $v['result'] : null;
			if ( ! $r ) continue;
			if ( ( isset( $r['ID'] ) && isset( $fids[ (int) $r['ID'] ] ) ) || ( isset( $r['track'] ) && isset( $tracks[ (string) $r['track'] ] ) ) ) {
				delete_option( $o['option_name'] );
				$ops++;
			}
		}
		return $ops;
	}

	function efb_e2e_scaffold_sweep( $only = 0 ) {
		global $wpdb;
		$lines = array();
		$gone  = function ( array $r ) use ( $only ) {
			if ( $only ) return (int) ( $r['pid'] ?? 0 ) === (int) $only;
			return efb_e2e_site_stale( $r ) && ! efb_e2e_site_inflight_busy( (int) ( $r['pid'] ?? 0 ), true, 0 );
		};
		$why = $only ? 'which has ended' : 'which has stopped';
		// QA r20 T5: the tables a test made for itself alone (site-private.php) and left when it was killed.
		if ( empty( $GLOBALS['efb_e2e_site_scratch'] ) ) {
			require_once __DIR__ . '/site-private.php';
			efb_e2e_site_scratch_drop( $wpdb->prefix );
		}
		// QA r20 T5: the links (the site's plugin folder on an older core) of a killed run; at the end of this request, which
		// still runs from there.
		require_once __DIR__ . '/made-links.php';
		$links = $only ? array() : efb_e2e_links_sweep( efb_e2e_site_made_dir(), 0, true );
		if ( $links ) {
			$lines = array_merge( $lines, $links );
			register_shutdown_function( 'efb_e2e_links_sweep', efb_e2e_site_made_dir() );
		}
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
		$op_fids   = array();
		$op_tracks = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_form\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( ! is_array( $r ) || empty( $r['id'] ) ) { delete_option( $n ); continue; }
			if ( ! $gone( $r ) ) continue;
			$fid  = (int) $r['id'];
			$f    = $wpdb->get_row( $wpdb->prepare( "SELECT form_name, form_create_date FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", $fid ), ARRAY_A ); // phpcs:ignore
			$name = $f ? $f['form_name'] : null;
			if ( null !== $name ) {
				// QA r20 T4: a test that renames its own form (a save in the builder) takes it away at its end: the same id
				// and the same moment it was made. After a kill a renamed form stays: the owner may have taken it over.
				$same = (string) $name === (string) ( $r['name'] ?? '' ) || ( $only && isset( $r['born'] ) && (string) $r['born'] === (string) $f['form_create_date'] );
				if ( ! $same ) {
					$lines[] = 'site-keep: note: form ' . $fid . ' was made by a test run (process ' . (int) ( $r['pid'] ?? 0 ) . ') but is now called "' . $name . '"; it is left in place.';
				} else {
					$x = efb_e2e_scaffold_form_remove( $fid, (float) ( $r['t'] ?? 0 ) );
					$op_fids[ $fid ] = true;
					$op_tracks      += $x['tracks'];
					$lines[] = 'site-keep: removed the test form "' . $name . '" (' . $fid . ') that a test run made (process ' . (int) ( $r['pid'] ?? 0 ) . ', ' . $why . '), with its ' . $x['entries'] . ' test entr' . ( 1 === $x['entries'] ? 'y' : 'ies' ) . ( $x['jobs'] ? ' and ' . $x['jobs'] . ' notification job(s)' : '' ) . '.';
				}
			} else {
				// QA r20 T1: the run removed its form itself; what is left of it (no form of that id exists again).
				$jobs = efb_e2e_scaffold_jobs_remove( $fid, null, (float) ( $r['t'] ?? 0 ) );
				$op_fids[ $fid ] = true;
				if ( $jobs ) $lines[] = 'site-keep: removed ' . $jobs . ' notification job(s) of the test form ' . $fid . ' that a test run made and removed (process ' . (int) ( $r['pid'] ?? 0 ) . ', ' . $why . ').';
			}
			delete_option( $n );
		}
		// QA r20 T1: entries a helper call of the run inserted one by one (also on a form that is not the test's).
		$ents = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_entry\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( ! is_array( $r ) || empty( $r['id'] ) ) { delete_option( $n ); continue; }
			if ( ! $gone( $r ) ) continue;
			$e = $wpdb->get_row( $wpdb->prepare( "SELECT form_id, track FROM `{$wpdb->prefix}emsfb_msg_` WHERE msg_id = %d", (int) $r['id'] ), ARRAY_A ); // phpcs:ignore
			if ( $e && (int) $e['form_id'] === (int) ( $r['form'] ?? -1 ) && (string) $e['track'] === (string) ( $r['track'] ?? '' ) ) {
				$ents[ (int) $r['id'] ] = $r;
			} elseif ( $e ) {
				$lines[] = 'site-keep: note: entry ' . (int) $r['id'] . ' was recorded as made by a test run (process ' . (int) ( $r['pid'] ?? 0 ) . '), but it is not the one that run made; it is left in place.';
			}
			delete_option( $n );
		}
		if ( $ents ) {
			if ( class_exists( '\Emsfb\Privacy' ) ) \Emsfb\Privacy::delete_entries( array_keys( $ents ) ); // with their history, notes, replies and files
			else foreach ( array_keys( $ents ) as $id ) $wpdb->delete( $wpdb->prefix . 'emsfb_msg_', array( 'msg_id' => $id ) );
			$jobs = 0;
			foreach ( $ents as $r ) {
				$jobs += efb_e2e_scaffold_jobs_remove( (int) $r['form'], (string) $r['track'], (float) ( $r['t'] ?? 0 ) );
				$op_tracks[ (string) $r['track'] ] = true;
			}
			$pids    = array_unique( array_map( function ( $r ) { return (int) ( $r['pid'] ?? 0 ); }, $ents ) );
			$lines[] = 'site-keep: removed ' . count( $ents ) . ' test entr' . ( 1 === count( $ents ) ? 'y' : 'ies' ) . ' that a test run seeded (process ' . implode( ', ', $pids ) . ', ' . $why . ')' . ( $jobs ? ' and ' . $jobs . ' notification job(s)' : '' ) . '.';
		}
		$ops = efb_e2e_scaffold_ops_remove( $op_fids, $op_tracks );
		if ( $ops ) $lines[] = 'site-keep: removed ' . $ops . ' submit record(s) of those test forms and entries.';
		// QA r20 T1: pages and posts a helper call of the run inserted, by their id.
		$pages = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'efb\\_e2e\\_made\\_page\\_%' ORDER BY option_id" ) as $n ) { // phpcs:ignore
			wp_cache_delete( $n, 'options' );
			$r = get_option( $n, null );
			if ( ! is_array( $r ) || empty( $r['id'] ) ) { delete_option( $n ); continue; }
			if ( ! $gone( $r ) ) continue;
			$pg = get_post( (int) $r['id'] );
			if ( $pg && (string) $pg->post_type === (string) ( $r['type'] ?? '' ) && (string) $pg->post_title === (string) ( $r['title'] ?? '' ) ) {
				wp_delete_post( (int) $r['id'], true );
				$pages[] = '"' . $pg->post_title . '" (' . (int) $r['id'] . ')';
			} elseif ( $pg && 'revision' !== $pg->post_type ) {
				$lines[] = 'site-keep: note: page ' . (int) $r['id'] . ' was made by a test run (process ' . (int) ( $r['pid'] ?? 0 ) . ') but is now called "' . $pg->post_title . '"; it is left in place.';
			}
			delete_option( $n );
		}
		if ( $pages ) $lines[] = 'site-keep: removed the test page(s) ' . implode( ', ', array_slice( $pages, 0, 6 ) ) . ( count( $pages ) > 6 ? ' and ' . ( count( $pages ) - 6 ) . ' more' : '' ) . ' that a test run made (' . $why . ').';
		if ( $ents || $pages || $ops ) wp_cache_flush();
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
