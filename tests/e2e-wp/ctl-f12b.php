<?php
/**
 * Site control for the F12b tests (CAPTCHA providers; tests/test-*-captcha*.php, tests/test-secret-redaction.php,
 * tests/test-reply-captcha-http.php, tests/e2e-wp/scenario-f12b.js):
 *
 *   wp eval-file tests/e2e-wp/ctl-f12b.php <command> [args]
 *
 *   mu                         copy mu-plugins/efb-e2e-f12.php and efb-e2e-f12b.php into the site's mu-plugins
 *   mock <0|1>                 the F12b siteverify stand-in (efb_e2e_f12b_mock) and its call log cleared
 *   calls                      the recorded siteverify calls (URL, body keys, header names; never a secret)
 *   auth-form <login|register> [row-0 k=v&…]   a login or registration form (fields emaillogin / passwordlogin or
 *                              usernameRegisterEFB / emailRegisterEFB / passwordRegisterEFB), saved through the sanitizer
 *   user <login>               a subscriber made for the run (or reset): {login, password}; use those, on a site with its own
 *                              account of that name the test gets another one; user-del <login>; user-exists <login>
 *   user-note <login>          the site's registration form will make this account for the test: recorded first
 *   cpv <id> <public JSON> <secret JSON>   an add-on provider's settings through Admin::save() (the screen's path)
 *   cpv-raw <id>               what the add-on's key captcha_<id> of the settings row holds (F12b-L): public values,
 *                              which secrets are set, whether they are encrypted; whether the old option is still there
 *   cpv-legacy <id> <public JSON> <secret JSON>   an F12b site: the old option emsfb_cpv_<id> (secrets encrypted), the
 *                              key removed from the row (null) and the "moved" mark dropped, so the migration runs again
 *   cpv-migrate                Admin::migrate() now (what init does once); cpv-uninstall <id>  Admin::remove(<id>)
 *   row-keys                   the settings row's top-level keys, each captcha_<id> with its shape (no value of a secret)
 *   row-set <k> <JSON>         a top-level key of the settings row through set_setting_Emsfb() (JSON null = null)
 *   rl-reset [scope …]         drop the counters of these Rate_Limit scopes (default rply rplt cptk cpch)
 *   providers                  the registry (id, addon, state, ready) and its registration errors
 *   notice-reset               remove every user's "spam notice dismissed" mark (D2)
 *   msg-uid <msg_id> <login>   the signed-in sender of an entry; cap <login> <cap> [role]; rpcp  seconds left of the reply passes
 *   effective <form_id>        Registry::effective_for() of a stored form
 *   settings-redacted          the settings row as an EFB screen gets it; secret <key> [expected] → {set, equals}
 *
 * Every command prints one JSON document on its last line. Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI\n" );
	exit( 1 );
}

$efb_b_args = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$efb_b_cmd  = isset( $efb_b_args[0] ) ? $efb_b_args[0] : 'providers';
$efb_b_rest = array_slice( $efb_b_args, 1 );

require_once __DIR__ . '/helper-track.php'; // QA r20 T1/T4: what this command makes is recorded for the calling test run

function efb_b_out( $d ) {
	echo "\n" . wp_json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ) . "\n";
	exit( 0 );
}

global $wpdb;

switch ( $efb_b_cmd ) {
	case 'mu':
		$dir = WPMU_PLUGIN_DIR;
		if ( ! is_dir( $dir ) ) wp_mkdir_p( $dir );
		$ok = true;
		foreach ( array( 'efb-e2e-f12.php', 'efb-e2e-f12b.php' ) as $f ) $ok = efb_e2e_site_copy( __DIR__ . '/mu-plugins/' . $f, $dir . '/' . $f ) && $ok;
		efb_b_out( array( 'ok' => $ok ) );
		break;

	case 'mock':
		$on = isset( $efb_b_rest[0] ) && '1' === $efb_b_rest[0];
		if ( $on ) update_option( 'efb_e2e_f12b_mock', 1, false ); else delete_option( 'efb_e2e_f12b_mock' );
		delete_option( 'efb_e2e_f12b_calls' );
		efb_b_out( array( 'ok' => true, 'mock' => $on ) );
		break;

	case 'calls':
		efb_b_out( get_option( 'efb_e2e_f12b_calls', array() ) );
		break;

	case 'auth-form':
		wp_set_current_user( 1 );
		$type = isset( $efb_b_rest[0] ) && 'register' === $efb_b_rest[0] ? 'register' : 'login';
		$f = function ( $id, $t ) { return array( 'id_' => $id, 'dataId' => $id . '-id', 'type' => $t, 'id' => '', 'name' => $id, 'required' => 1, 'amount' => 2, 'step' => 1, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '', 'size' => 100 ); };
		$row0 = array( 'type' => $type, 'steps' => 1, 'formName' => 'F12b ' . $type, 'email' => 'owner@example.test', 'EfbVersion' => 2, 'button_single_text' => ucfirst( $type ), 'button_state' => 'single', 'captcha' => '1', 'thank_you' => 'msg', 'thank_you_message' => array( 'thankYou' => 'ok', 'done' => 'ok' ), 'show_icon' => '1', 'icon' => 'bi-person', 'button_color' => 'btn-darkb', 'dShowBg' => '1', 'btns_align' => 'justify-content-center' );
		if ( isset( $efb_b_rest[1] ) && '' !== $efb_b_rest[1] ) {
			foreach ( explode( '&', $efb_b_rest[1] ) as $kv ) { list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' ); $row0[ $k ] = urldecode( $v ); }
		}
		// label_align (row-0 key here) is the fields' own, as the builder writes it (txt-right on a right-to-left site).
		$align = isset( $row0['label_align'] ) && in_array( $row0['label_align'], array( 'txt-left', 'txt-right', 'txt-center' ), true ) ? $row0['label_align'] : 'txt-left';
		unset( $row0['label_align'] );
		$rows = array( $row0, array( 'id_' => '1', 'type' => 'step', 'dataId' => '1', 'id' => '1', 'name' => 'Step 1', 'step' => 1, 'amount' => 1, 'visible' => 1, 'icon' => 'bi-person', 'EfbVersion' => 2 ) );
		if ( 'login' === $type ) { $rows[] = $f( 'emaillogin', 'text' ); $rows[] = $f( 'passwordlogin', 'password' ); }
		else { $rows[] = $f( 'usernameRegisterEFB', 'text' ); $rows[] = $f( 'emailRegisterEFB', 'email' ); $rows[] = $f( 'passwordRegisterEFB', 'password' ); }
		foreach ( $rows as $i => $r ) if ( $i > 1 ) $rows[ $i ]['label_align'] = $align;
		$clean = get_efbFunction()->sanitize_obj_msg_efb( $rows );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => 'F12b ' . $type, 'form_structer' => $json, 'form_email' => '', 'form_type' => $type, 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time( 'mysql' ), 'status' => 1 ) );
		efb_b_out( array( 'form_id' => (int) $wpdb->insert_id, 'rows' => $clean ) );
		break;

	case 'user':
		$asked = sanitize_user( isset( $efb_b_rest[0] ) ? $efb_b_rest[0] : 'efb_f12b_user' );
		$login = efb_e2e_users_login( $asked ); // QA r19 T3: the owner's account of that name is never changed
		if ( '' === $login ) efb_b_out( array( 'error' => 'no free name for a test account like ' . $asked ) );
		$uid = username_exists( $login );
		if ( ! $uid ) $uid = wp_insert_user( array( 'user_login' => $login, 'user_pass' => $login . '-pass-123', 'user_email' => $login . '@example.test', 'role' => 'subscriber' ) );
		else wp_set_password( $login . '-pass-123', $uid );
		efb_b_out( array( 'id' => (int) $uid, 'login' => $login, 'password' => $login . '-pass-123', 'asked' => $asked ) );
		break;

	case 'user-note':
		// QA r20 T2: the test is about to register this account through the site's own form: recorded first, only when there
		// is no account of that name (so user-del and the run's end may remove it, never the owner's).
		$login = sanitize_user( isset( $efb_b_rest[0] ) ? $efb_b_rest[0] : '' );
		$free  = '' !== $login && ! username_exists( $login );
		if ( $free ) efb_e2e_users_note( $login, 0, efb_e2e_nq_owner_pid(), true );
		efb_b_out( array( 'ok' => $free ) );
		break;

	case 'user-exists':
		efb_b_out( (bool) username_exists( isset( $efb_b_rest[0] ) ? $efb_b_rest[0] : '' ) );
		break;

	case 'user-del':
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$kept = array();
		foreach ( $efb_b_rest as $login ) {
			$u = get_user_by( 'login', $login );
			if ( $u && ! efb_e2e_users_ours( $u->ID, $login ) ) { $kept[] = $login; continue; } // QA r19 T3: never the owner's account
			if ( $u ) wp_delete_user( $u->ID );
		}
		efb_b_out( $kept ? array( 'ok' => true, 'kept' => $kept ) : array( 'ok' => true ) );
		break;

	case 'cpv':
		$id = isset( $efb_b_rest[0] ) ? sanitize_key( $efb_b_rest[0] ) : '';
		$pub = isset( $efb_b_rest[1] ) ? json_decode( $efb_b_rest[1], true ) : array();
		$sec = isset( $efb_b_rest[2] ) ? json_decode( $efb_b_rest[2], true ) : array();
		efb_b_out( \Emsfb\Captcha\Admin::save( $id, is_array( $pub ) ? $pub : array(), is_array( $sec ) ? $sec : array() ) );
		break;

	case 'cpv-raw':
		$id = isset( $efb_b_rest[0] ) ? sanitize_key( $efb_b_rest[0] ) : '';
		\Emsfb\Captcha\Registry::forget( $id );
		$row = get_setting_Emsfb( 'decoded' );
		$k = 'captcha_' . $id;
		$raw = is_object( $row ) && isset( $row->$k ) ? json_decode( wp_json_encode( $row->$k ), true ) : null;
		$out = array( 'exists' => is_array( $raw ), 'in_row' => is_object( $row ) && property_exists( $row, $k ), 'public' => is_array( $raw ) ? ( $raw['public'] ?? array() ) : null, 'secret' => array() );
		if ( is_array( $raw ) ) foreach ( (array) ( $raw['secret'] ?? array() ) as $sk => $v ) $out['secret'][ $sk ] = array( 'set' => '' !== $v, 'encrypted' => is_string( $v ) && 0 === strpos( $v, 'enc:v1:' ) );
		$out['legacy_option'] = null !== get_option( \Emsfb\Captcha\Registry::option( $id ), null );
		$out['autoload_public'] = get_option( 'emsfb_cpv_public', null );
		$out['moved'] = (int) get_option( 'emsfb_cpv_moved', 0 );
		efb_b_out( $out );
		break;

	case 'cpv-legacy':
		$id = isset( $efb_b_rest[0] ) ? sanitize_key( $efb_b_rest[0] ) : '';
		$pub = isset( $efb_b_rest[1] ) ? json_decode( $efb_b_rest[1], true ) : array();
		$sec = array();
		foreach ( (array) ( isset( $efb_b_rest[2] ) ? json_decode( $efb_b_rest[2], true ) : array() ) as $sk => $v ) $sec[ $sk ] = \Emsfb\Payments\Secrets::encrypt( (string) $v );
		update_option( \Emsfb\Captcha\Registry::option( $id ), array( 'v' => 1, 'public' => is_array( $pub ) ? $pub : array(), 'secret' => $sec, 'updated_at' => time() ), false );
		update_option( 'emsfb_cpv_public', array( $id => is_array( $pub ) ? $pub : array() ), true );
		get_efbFunction()->set_setting_Emsfb( (object) array( 'captcha_' . $id => null ) );
		delete_option( 'emsfb_cpv_moved' );
		\Emsfb\Captcha\Registry::forget( $id );
		$row = get_setting_Emsfb( 'decoded' );
		$k = 'captcha_' . $id;
		// The state right now (any later request, a WP-CLI call included, runs the move on init).
		efb_b_out( array( 'ok' => true, 'legacy_option' => is_array( get_option( \Emsfb\Captcha\Registry::option( $id ), null ) ), 'exists' => is_object( $row ) && isset( $row->$k ) && is_object( $row->$k ), 'moved' => (int) get_option( 'emsfb_cpv_moved', 0 ) ) );
		break;

	case 'cpv-migrate':
		efb_b_out( array( 'done' => \Emsfb\Captcha\Admin::migrate() ) );
		break;

	case 'cpv-uninstall':
		efb_b_out( array( 'ok' => \Emsfb\Captcha\Admin::remove( isset( $efb_b_rest[0] ) ? sanitize_key( $efb_b_rest[0] ) : '' ) ) );
		break;

	case 'row-keys':
		$row = get_setting_Emsfb( 'decoded' );
		$out = array();
		foreach ( is_object( $row ) ? get_object_vars( $row ) : array() as $k => $v ) {
			if ( 0 !== strpos( $k, 'captcha_' ) ) { $out[ $k ] = is_scalar( $v ) ? 'scalar' : gettype( $v ); continue; }
			$a = json_decode( wp_json_encode( $v ), true );
			$out[ $k ] = is_array( $a ) && isset( $a['public'] ) ? array( 'public' => $a['public'], 'secrets' => array_keys( (array) ( $a['secret'] ?? array() ) ), 'encrypted' => ! array_filter( (array) ( $a['secret'] ?? array() ), static function ( $x ) { return ! is_string( $x ) || 0 !== strpos( $x, 'enc:v1:' ); } ) ) : ( is_scalar( $v ) ? $v : $a );
		}
		efb_b_out( $out );
		break;

	case 'row-set':
		$k = isset( $efb_b_rest[0] ) ? (string) $efb_b_rest[0] : '';
		$v = isset( $efb_b_rest[1] ) ? json_decode( $efb_b_rest[1] ) : null;
		efb_b_out( array( 'ok' => '' !== $k && get_efbFunction()->set_setting_Emsfb( (object) array( $k => $v ) ) ) );
		break;

	case 'rl-reset':
		$scopes = $efb_b_rest ? $efb_b_rest : array( 'rply', 'rplt', 'cptk', 'cpch' );
		if ( class_exists( '\Emsfb\Rate_Limit' ) ) \Emsfb\Rate_Limit::reset_scopes( $scopes );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_efb\\_cptk\\_%' OR option_name LIKE '\\_transient\\_timeout\\_efb\\_cptk\\_%' OR option_name LIKE '\\_transient\\_efb\\_rpcp\\_%' OR option_name LIKE '\\_transient\\_timeout\\_efb\\_rpcp\\_%'" ); // phpcs:ignore
		efb_b_out( array( 'ok' => true, 'scopes' => $scopes ) );
		break;

	case 'providers':
		$out = array();
		foreach ( \Emsfb\Captcha\Registry::all() as $id => $p ) $out[ $id ] = array( 'addon' => $p->addon_key(), 'state' => \Emsfb\Captcha\Registry::state( $p ), 'ready' => $p->ready(), 'kind' => $p->kind() );
		efb_b_out( array( 'providers' => $out, 'errors' => \Emsfb\Captcha\Registry::errors() ) );
		break;

	case 'msg-uid':
		// The signed-in sender of an entry: <msg_id> <user login> (emsfb_msg_.uid).
		$u = get_user_by( 'login', isset( $efb_b_rest[1] ) ? $efb_b_rest[1] : '' );
		$wpdb->update( $wpdb->prefix . 'emsfb_msg_', array( 'uid' => $u ? (int) $u->ID : 0 ), array( 'msg_id' => (int) ( $efb_b_rest[0] ?? 0 ) ) );
		efb_b_out( array( 'ok' => (bool) $u, 'uid' => $u ? (int) $u->ID : 0 ) );
		break;

	case 'cap':
		// A capability for a user: <login> <cap> [role] (e.g. an editor who answers entries: Emsfb).
		$u = get_user_by( 'login', isset( $efb_b_rest[0] ) ? $efb_b_rest[0] : '' );
		if ( $u && ! empty( $efb_b_rest[2] ) ) $u->set_role( sanitize_key( $efb_b_rest[2] ) );
		if ( $u && ! empty( $efb_b_rest[1] ) ) $u->add_cap( (string) $efb_b_rest[1] );
		efb_b_out( array( 'ok' => (bool) $u ) );
		break;

	case 'rpcp':
		// The reply passes (D3): seconds left of each (never the session or the code).
		$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_efb\\_rpcp\\_%'", ARRAY_A ); // phpcs:ignore
		efb_b_out( array_map( static function ( $r ) { return (int) $r['option_value'] - time(); }, (array) $rows ) );
		break;

	case 'notice-reset':
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", 'emsfb_spam_notice_dismissed' ) ); // phpcs:ignore
		efb_b_out( array( 'ok' => true ) );
		break;

	case 'settings-redacted':
		// What an EFB screen receives of the settings row (Admin::redact_settings()).
		efb_b_out( \Emsfb\Captcha\Admin::redact_settings( get_setting_Emsfb( 'decoded' ) ) );
		break;

	case 'secret':
		// The stored value of a secret key, for the save tests only: <key> → {set, value_is <expected>} (never printed).
		$s = get_setting_Emsfb( 'decoded' );
		$k = isset( $efb_b_rest[0] ) ? $efb_b_rest[0] : '';
		$v = is_object( $s ) && isset( $s->$k ) && is_scalar( $s->$k ) ? (string) $s->$k : '';
		efb_b_out( array( 'set' => '' !== $v, 'equals' => isset( $efb_b_rest[1] ) ? hash_equals( $v, (string) $efb_b_rest[1] ) : null ) );
		break;

	case 'effective':
		$rows = \Emsfb\Spam::form_rows( isset( $efb_b_rest[0] ) ? (int) $efb_b_rest[0] : 0 );
		$e = $rows ? \Emsfb\Captcha\Registry::effective_for( $rows[0] ) : null;
		efb_b_out( $e ? array( 'want' => $e['want'], 'id' => $e['id'], 'fallback' => $e['fallback'], 'why' => $e['why'], 'cfg' => \Emsfb\Spam::cfg( $rows[0] ) ) : null );
		break;

	default:
		efb_b_out( array( 'error' => 'unknown command ' . $efb_b_cmd ) );
}
