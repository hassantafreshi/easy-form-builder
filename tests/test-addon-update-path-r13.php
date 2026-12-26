<?php
/**
 * QA r13 A1-A3: the add-on update path.
 *
 * A1  After a core update with add-on folders missing, "Finish updating" must be able to restore every add-on of the
 *     catalogue (download_all_addons_efb() listed 15 keys by hand, so 21 add-ons could never come back), name them in
 *     words the owner reads (not AdnACL, AdnFIB), and let the owner go on without an add-on the server cannot give,
 *     keeping its settings (decisions 22 and 23).
 * A2  An installed add-on older than the version this core knows is offered "Update" (replaced in place, settings
 *     kept); a failed update never turns the add-on off.
 * A3  Add-on scripts and styles that core loads carry the file's own version, so a browser fetches the new file after
 *     an add-on update.
 *
 * Every scenario runs in its own PHP process. Run: php tests/test-addon-update-path-r13.php
 */

$efb_scenarios = array( 'recovery_list', 'labels', 'block_screen', 'skip', 'versions', 'update_wiring', 'asset_versions' );

if ( empty( $argv[1] ) ) {
	$passed = 0;
	$failed = 0;
	foreach ( $efb_scenarios as $efb_scenario ) {
		$output = array();
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $efb_scenario ) . ' 2>&1', $output );
		$finished = false;
		foreach ( $output as $line ) {
			if ( '[DONE]' === trim( $line ) ) {
				$finished = true;
				continue;
			}
			echo $line, "\n";
			if ( 0 === strpos( $line, '[PASS]' ) ) {
				$passed++;
			} elseif ( 0 === strpos( $line, '[FAIL]' ) ) {
				$failed++;
			}
		}
		if ( ! $finished ) {
			echo "[FAIL] {$efb_scenario}: the scenario did not finish\n";
			$failed++;
		}
	}
	echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
	exit( $failed > 0 ? 1 : 0 );
}

$scenario = $argv[1];

define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.4.0' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$test_options    = array();
$test_transients = array();
$test_settings   = (object) array( 'emailSupporter' => 'owner@example.test' );
$test_json       = null;

function get_option( $key, $default = false ) {
	global $test_options;
	return array_key_exists( $key, $test_options ) ? $test_options[ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	global $test_options;
	$test_options[ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	global $test_options;
	unset( $test_options[ $key ] );
	return true;
}
function get_transient( $key ) {
	global $test_transients;
	return array_key_exists( $key, $test_transients ) ? $test_transients[ $key ] : false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	global $test_transients;
	$test_transients[ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	global $test_transients;
	unset( $test_transients[ $key ] );
	return true;
}
function get_setting_Emsfb( $mode = 'decoded' ) { return $GLOBALS['test_settings']; }
function emsfb_is_email_sending_enabled_efb( $settings = null ) { return false; }
function current_user_can( $capability ) { return true; }
function wp_create_nonce( $action = -1 ) { return 'nonce'; }
function check_ajax_referer( $action = -1, $arg = false, $die = true ) { return true; }
function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options ); }
function esc_html__( $text, $domain = '' ) { return $text; }
function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return $url; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_strip_all_tags( $text ) { return strip_tags( (string) $text ); }
function wp_kses( $text, $allowed ) { return strip_tags( (string) $text, '<' . implode( '><', array_keys( $allowed ) ) . '>' ); }
function current_time( $type ) { return '2026-12-19 12:00:00'; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function get_bloginfo( $what = 'name' ) { return 'Test'; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return is_string( $value ) ? trim( strip_tags( $value ) ) : ''; }
class Efb_Test_Json_Exit extends Exception {}
function wp_send_json_success( $data = null, $code = null ) { $GLOBALS['test_json'] = array( true, $data ); throw new Efb_Test_Json_Exit(); }
function wp_send_json_error( $data = null, $code = null ) { $GLOBALS['test_json'] = array( false, $data ); throw new Efb_Test_Json_Exit(); }

require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php';

class Efb_Update_Path_Test extends efbFunction {
	public $missing = array();
	public $requests = array();
	public $delivers = array();
	public function __construct() {}
	public function get_addon_local_health_efb( $settings = null, $scope = 'runtime' ) {
		return array( 'missing' => $this->missing, 'checked' => array_keys( $this->missing ) );
	}
	/** As the real one: a key with no files of its own (AdnATC) is never "installed locally". */
	public function is_addon_installed_locally_efb( $addon_key ) { return isset( \Emsfb\Addon_Catalog::required_files()[ $addon_key ] ) && ! isset( $this->missing[ $addon_key ] ); }
	public function addon_scope_files_present_efb( $addon_key ) { return ! isset( $this->missing[ $addon_key ] ); }
	public function addon_add_efb( $value ) {
		$this->requests[] = $value;
		if ( in_array( $value, $this->delivers, true ) ) {
			unset( $this->missing[ $value ] );
			return array( 'status' => true );
		}
		return array( 'status' => false, 'message' => 'addon_not_found' );
	}
	public function user_permission_efb_admin_dashboard() { return true; }
}

function check( $label, $condition, $detail = '' ) {
	echo ( $condition ? '[PASS] ' : '[FAIL] ' ) . $label . ( ! $condition && $detail !== '' ? "\n       " . $detail : '' ) . "\n";
}

/** Catalogue add-ons that are real packages (they have files that prove they are installed). */
$with_files = array_keys( \Emsfb\Addon_Catalog::required_files() );
$src        = function ( $rel ) { return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel ); };

switch ( $scenario ) {
	case 'recovery_list':
		$fn = new Efb_Update_Path_Test();
		foreach ( $with_files as $code ) {
			$test_settings->$code = 1;
			$fn->missing[ $code ] = array( 'vendor/x' );
		}
		$fn->delivers = $with_files;
		$fn->suppress_addon_report_efb = true;
		$fn->addon_recovery_budget_efb = 0;
		$details = $fn->download_all_addons_efb( true );
		$not_tried = array_values( array_diff( $with_files, $fn->requests ) );
		check( 'Recover asks the add-on server for every catalogue add-on that is missing (' . count( $with_files ) . ')', array() === $not_tried, 'never asked for: ' . implode( ', ', $not_tried ) );
		check( '... the Access List and Fill in the Blanks among them', in_array( 'AdnACL', $fn->requests, true ) && in_array( 'AdnFIB', $fn->requests, true ) );
		check( '... and each of them once', count( $fn->requests ) === count( array_unique( $fn->requests ) ) );
		check( 'with the server giving them all, the recovery succeeds and nothing is left missing', true === $details && array() === $fn->missing, json_encode( $details ) );
		// An add-on that is switched off is not downloaded; old flags without a package (AdnATC) are asked as before.
		$fn2 = new Efb_Update_Path_Test();
		$test_settings = (object) array( 'emailSupporter' => 'owner@example.test', 'AdnFIB' => 0, 'AdnACL' => 1, 'AdnATC' => 1 );
		$fn2->missing = array( 'AdnACL' => array( 'x' ), 'AdnFIB' => array( 'x' ) );
		$fn2->addon_recovery_budget_efb = 0;
		$fn2->suppress_addon_report_efb = true;
		$fn2->download_all_addons_efb( true );
		check( 'an add-on that is off is not downloaded', ! in_array( 'AdnFIB', $fn2->requests, true ) );
		check( 'the older flag AdnATC is still handled as before', in_array( 'AdnATC', $fn2->requests, true ) && in_array( 'AdnACL', $fn2->requests, true ) );
		check( 'a recovery download never switches an add-on off first (a failed one keeps it on)', false === strpos( $src( 'includes/functions.php' ), "\$name_space = 'emsfb_addon_' . \$value;\n\t\tdelete_option(\$name_space);" ) );
		check( 'the recovery list is the catalogue (no hand-written list of 15 keys)', 0 === preg_match( '/\$addons\[\'AdnACL\'\]|\$addons\[\'AdnSPF\'\]\s*=/', $src( 'includes/functions.php' ) ) );
		break;

	case 'labels':
		$fn  = new Efb_Update_Path_Test();
		$raw = array();
		foreach ( $with_files as $code ) {
			$l = $fn->get_addon_recovery_label_efb( $code );
			if ( $l === $code || preg_match( '/^Adn[A-Za-z]+$/', $l ) ) $raw[] = $code;
		}
		check( 'every catalogue add-on has a readable name on the recovery screen', array() === $raw, 'shown as a code: ' . implode( ', ', $raw ) );
		// The phrases the Add-ons page cards use, so the translations the owner already has apply.
		check( 'Access List is named with the phrase of its card', 'Access List' === $fn->get_addon_recovery_label_efb( 'AdnACL' ) );
		check( 'Fill in the Blanks is named with the phrase of its card', 'Fill in the Blanks' === $fn->get_addon_recovery_label_efb( 'AdnFIB' ) );
		check( 'a payment gateway is named with the phrase of its card', 'Mollie payments' === $fn->get_addon_recovery_label_efb( 'AdnMOL' ) );
		check( 'a CAPTCHA add-on is named by its product name', 'Cloudflare Turnstile' === $fn->get_addon_recovery_label_efb( 'AdnCTS' ) );
		check( 'the names that were right before stay', 'Persia Payment' === $fn->get_addon_recovery_label_efb( 'AdnPPF' ) && 'Conditional Logic' === $fn->get_addon_recovery_label_efb( 'AdnSMF' ) );
		$phr = $src( 'includes/functions.php' );
		check( 'those names are the very phrases of the Add-ons page cards (one translation for both)', false !== strpos( $phr, "\"TAdnACL\" => \$state && isset(\$ac->text->TAdnACL) ? \$ac->text->TAdnACL : esc_html__('Access List'" ) && false !== strpos( $phr, "esc_html__('Mollie payments'" ) );
		break;

	case 'block_screen':
		$fn = new Efb_Update_Path_Test();
		$fn->missing = array( 'AdnACL' => array( 'vendor/access-list/routes-efb.php' ), 'AdnFIB' => array( 'vendor/fill-blanks/routes-efb.php' ) );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		check( 'the "Finish updating" screen names the add-ons, not their codes', false !== strpos( $html, 'Access List, Fill in the Blanks' ) && false === strpos( $html, 'AdnACL, AdnFIB' ) );
		check( 'it offers a way on without the add-ons (a real button)', (bool) preg_match( '/<button[^>]*id="efb-recover-skip"/', $html ) );
		check( '... and says the settings are kept', false !== stripos( $html, 'settings' ) && false !== stripos( $html, 'kept' ) );
		check( 'the inline banner has no such button (the page is open already)', false === strpos( $fn->render_addon_recovery_ui_efb( 'inline', 'admin' ), 'id="efb-recover-skip"' ) );
		break;

	case 'skip':
		$fn = new Efb_Update_Path_Test();
		$test_settings = (object) array( 'emailSupporter' => 'owner@example.test', 'AdnACL' => 1, 'AdnFIB' => 1 );
		$before_settings = json_encode( $test_settings );
		$fn->missing = array( 'AdnFIB' => array( 'vendor/fill-blanks/routes-efb.php' ) );
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		update_option( 'emsfb_addon_AdnFIB', 1 );
		check( 'before: the panel is blocked', 'block' === $fn->addon_recovery_state_efb( null, 'admin' ) );
		check( 'the skip action exists', method_exists( $fn, 'ajax_skip_addon_recovery_efb' ) );
		if ( method_exists( $fn, 'ajax_skip_addon_recovery_efb' ) ) {
			try { $fn->ajax_skip_addon_recovery_efb(); } catch ( Efb_Test_Json_Exit $e ) {}
			check( 'it answers success', is_array( $test_json ) && true === $test_json[0] );
		}
		check( 'after: the panel opens with the recovery banner (inline), not the block', 'inline' === $fn->addon_recovery_state_efb( null, 'admin' ) );
		check( 'the add-on stays on and its settings are untouched', $before_settings === json_encode( $test_settings ) && 1 === get_option( 'emsfb_addon_AdnFIB' ) );
		check( 'the skip is wired to admin-ajax', false !== strpos( $src( 'includes/class-Emsfb.php' ), "'wp_ajax_emsfb_skip_addon_recovery'" ) );
		break;

	case 'versions':
		$tmp = sys_get_temp_dir() . '/efb-r13-ver-' . getmypid() . '/';
		@mkdir( $tmp . 'vendor/access-list', 0777, true );
		@mkdir( $tmp . 'vendor/persiapay', 0777, true );
		// The files that prove Access List and Persia Pay are installed (Fill in the Blanks stays missing).
		foreach ( array( 'AdnACL', 'AdnPPF' ) as $c ) foreach ( \Emsfb\Addon_Catalog::get( $c )['files'] as $f ) file_put_contents( $tmp . $f, "<?php\n" );
		$cat = \Emsfb\Addon_Catalog::class;
		check( 'the catalogue knows the version of Access List', method_exists( $cat, 'latest_version' ) && '' !== (string) \Emsfb\Addon_Catalog::latest_version( 'AdnACL' ) );
		if ( ! method_exists( $cat, 'latest_version' ) || ! method_exists( $cat, 'update_available' ) ) {
			check( 'installed versions are compared with the catalogue', false );
			break;
		}
		$latest = \Emsfb\Addon_Catalog::latest_version( 'AdnACL' );
		$e = \Emsfb\Addon_Catalog::get( 'AdnACL' );
		file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '1.0.2'; }\n" );
		check( 'the installed version is read from the add-on (1.0.2)', '1.0.2' === \Emsfb\Addon_Catalog::installed_version( 'AdnACL', $tmp ) );
		check( 'an older installed version is offered Update', true === \Emsfb\Addon_Catalog::update_available( 'AdnACL', $tmp ) );
		file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '" . $latest . "'; }\n" );
		check( 'the current version is not', false === \Emsfb\Addon_Catalog::update_available( 'AdnACL', $tmp ) );
		file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '9.0.0'; }\n" );
		check( 'a newer one (a development copy) is not', false === \Emsfb\Addon_Catalog::update_available( 'AdnACL', $tmp ) );
		$p = \Emsfb\Addon_Catalog::get( 'AdnPPF' );
		file_put_contents( $tmp . $p['version_file'], "<?php\nclass Y { }\n" );
		check( 'Persia Pay from before it declared a version counts as older', true === \Emsfb\Addon_Catalog::update_available( 'AdnPPF', $tmp ) );
		// The server gave the same old version again: Update is not offered in a loop for this catalogue version.
		file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '1.0.2'; }\n" );
		update_option( 'emsfb_addon_update_tried', array( 'AdnACL' => array( 'latest' => $latest, 'got' => '1.0.2' ) ) );
		check( 'after an update that brought no newer version, Update is not offered again', false === \Emsfb\Addon_Catalog::update_available( 'AdnACL', $tmp ) );
		update_option( 'emsfb_addon_update_tried', array( 'AdnACL' => array( 'latest' => '0.0.1', 'got' => '1.0.2' ) ) );
		check( '... until this core knows a newer version again', true === \Emsfb\Addon_Catalog::update_available( 'AdnACL', $tmp ) );
		check( 'an add-on whose files are not there is not "update" (it is missing)', false === \Emsfb\Addon_Catalog::update_available( 'AdnFIB', $tmp ) );
		// The versions the catalogue knows are the versions the add-ons declare: EFB_ADDONS_REPO when set, else the
		// add-ons in vendor/ next to this core (tests/addon-source-lib.php's rule; no machine path hard-coded).
		$repo  = (string) getenv( 'EFB_ADDONS_REPO' );
		$drift = array();
		$seen  = 0;
		foreach ( \Emsfb\Addon_Catalog::all() as $code => $ce ) {
			if ( empty( $ce['version'] ) ) continue;
			$rel  = substr( $ce['version_file'], strlen( 'vendor/' ) );
			$file = $repo !== '' ? rtrim( $repo, '/' ) . '/' . $rel : dirname( __DIR__ ) . '/' . $ce['version_file'];
			if ( ! is_readable( $file ) ) continue;
			$seen++;
			$v = preg_match( \Emsfb\Addon_Catalog::VERSION_PATTERN, (string) file_get_contents( $file ), $m ) ? ( isset( $m[2] ) && $m[2] !== '' ? $m[2] : $m[1] ) : '';
			if ( $v !== $ce['version'] ) $drift[] = "$code catalogue {$ce['version']}, add-on '$v'";
		}
		if ( $seen ) {
			check( "the catalogue versions match the add-ons ({$seen} found, " . ( $repo !== '' ? 'EFB_ADDONS_REPO' : 'vendor/' ) . ')', array() === $drift, implode( '; ', $drift ) );
		} else {
			echo "[SKIP] no add-on sources to compare the catalogue versions with (set EFB_ADDONS_REPO or link vendor/)\n";
		}
		exec( 'rm -rf ' . escapeshellarg( rtrim( $tmp, '/' ) ) );
		break;

	case 'update_wiring':
		$cat = $src( 'includes/class-Emsfb-addon-catalog.php' );
		check( 'the Add-ons page mirror marks an older add-on "update"', (bool) preg_match( '/update_available\(\$code\)[^;]*\'update\'/', $cat ) );
		$admin = $src( 'includes/admin/class-Emsfb-admin.php' );
		check( 'an install no longer switches an add-on off before its download (a failed update keeps it on)', false === strpos( $admin, "        delete_option(\$name_space);\n        \$vwp" ) );
		check( 'a finished update records what the server gave (no Update loop)', false !== strpos( $admin, 'emsfb_addon_update_tried' ) );
		$js = $src( 'includes/admin/assets/js/admin-efb.js' );
		check( 'the card of an older add-on keeps Remove next to Update', false !== strpos( $js, 'efb-addon-remove-also' ) );
		check( 'no Update the plan cannot download (it would only open the plan dialog)', false !== strpos( $js, "(addonState === 'update' && (!versionOnly || canInstallAddon))" ) );
		check( 'the card says which version is ready', false !== strpos( $js, 'addonNewVersionT' ) && false !== strpos( $src( 'includes/functions.php' ), '"addonNewVersionT" =>' ) );
		break;

	case 'asset_versions':
		$bad = array();
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( substr( $f->getFilename(), -4 ) !== '.php' ) continue;
			foreach ( file( $f->getPathname() ) as $i => $line ) {
				if ( preg_match( '/wp_(enqueue|register)_(script|style)\s*\([^;]*[\'"]vendor\/[^;]*,\s*EMSFB_PLUGIN_VERSION\s*(,[^;]*)?\)\s*;/', $line ) ) {
					$bad[] = str_replace( dirname( __DIR__ ) . '/', '', $f->getPathname() ) . ':' . ( $i + 1 );
				}
			}
		}
		check( 'no add-on asset that core loads carries only the plugin version', array() === $bad, implode( ', ', $bad ) );
		break;
}
echo "[DONE]\n";
