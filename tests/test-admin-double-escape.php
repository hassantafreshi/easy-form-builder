<?php
/**
 * P2 final-escape: admin strings are escaped exactly once (PHP side).
 *
 * A translation with an apostrophe or an ampersand ("l'x&y") must reach the admin as l'x&y, never as l&#039;x or
 * l&amp;#039;x. Before the fix:
 *   - the admin bar Sandbox item ran esc_html() over esc_html__() (label "Sandbox: Off l&amp;#039;x" in the markup,
 *     shown as "l&#039;x"), passed esc_attr__() to meta['title'] which WP_Admin_Bar escapes again, and localized
 *     esc_html__() labels the script writes with textContent;
 *   - the Google Sheets add-on read its esc_html__() phrases with tx() and printed them with esc_html()/esc_attr()
 *     ("Drag &amp;amp; drop" in the markup, "&#039;" on screen in French or Italian).
 *
 * Plain PHP with small WordPress stubs (gettext adds " l'x&y\"z" to every phrase, the way a French translation
 * brings an apostrophe). The Google Sheets part needs the add-on source (EFB_GOOGLESHEET_DIR, else vendor/googlesheet;
 * see tests/addon-source-lib.php: the installed files) and is skipped without it.
 *
 * Run: php tests/test-admin-double-escape.php
 */

namespace {
define('ABSPATH', sys_get_temp_dir() . '/');
define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__) . '/');
define('EMSFB_PLUGIN_URL', 'https://example.test/wp-content/plugins/easy-form-builder/');
define('EMSFB_PLUGIN_VERSION', '0-test');

$GLOBALS['efb_t_pass'] = 0;
$GLOBALS['efb_t_fail'] = 0;
function efb_t_check($label, $ok, $detail = '') {
	if ($ok) { $GLOBALS['efb_t_pass']++; echo "[PASS] $label\n"; }
	else { $GLOBALS['efb_t_fail']++; echo "[FAIL] $label" . ($detail !== '' ? ' ' . $detail : '') . "\n"; }
}

const EFB_T_SUFFIX = " l'x&y\"z";
function __($s, $d = 'default') { return $s . EFB_T_SUFFIX; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8', false); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8', false); }
function esc_url($s) { return (string) $s; }
function esc_html__($s, $d = 'default') { return esc_html(__($s, $d)); }
function esc_attr__($s, $d = 'default') { return esc_attr(__($s, $d)); }
function wp_specialchars_decode($s, $q = ENT_NOQUOTES) { return htmlspecialchars_decode((string) $s, ENT_QUOTES); }
function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; }
function get_option($k, $d = false) { return $d; }
function add_action() {}
function add_filter() {}
function current_user_can() { return true; }
function is_user_logged_in() { return true; }
function is_admin_bar_showing() { return true; }
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function wp_create_nonce() { return 'nonce'; }
$GLOBALS['efb_t_localized'] = array();
function wp_localize_script($h, $n, $d) { $GLOBALS['efb_t_localized'][$n] = $d; return true; }
$GLOBALS['efb_t_json'] = null;
function wp_send_json_success($d = null) { $GLOBALS['efb_t_json'] = $d; throw new \RuntimeException('json'); }
function wp_send_json_error($d = null) { $GLOBALS['efb_t_json'] = $d; throw new \RuntimeException('json'); }
function check_ajax_referer() { return true; }
function update_option() { return true; }

/** WP_Admin_Bar prints meta['title'] with esc_attr() and the node title as it is (core behaviour). */
class Efb_T_Admin_Bar {
	public $nodes = array();
	public function add_node($n) { $this->nodes[$n['id']] = $n; }
	public function tooltip_html($id) { return ' title="' . esc_attr($this->nodes[$id]['meta']['title']) . '"'; }
}

require EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-addon-compatibility.php';
$src = file_get_contents(EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-admin-bar.php');
preg_match('/^\s*(?:final\s+)?class\s+(\w+)/m', $src, $m);
$ns = preg_match('/^namespace\s+([^;]+);/m', $src, $nm) ? $nm[1] . '\\' : '';
require EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-admin-bar.php';
$cls = $ns . $m[1];
$rc = new \ReflectionClass($cls);
$bar = $rc->newInstanceWithoutConstructor();

/* 1. The toolbar item: the label once escaped in the markup, the tooltip raw for WP_Admin_Bar to escape. */
$wpab = new Efb_T_Admin_Bar();
$bar->add_node($wpab);
$node = $wpab->nodes['efb-development-mode'];
efb_t_check('admin bar: label escaped once in the markup', strpos($node['title'], 'Sandbox: Off l&#039;x&amp;y&quot;z') !== false, $node['title']);
efb_t_check('admin bar: label never escaped twice', strpos($node['title'], '&amp;#039;') === false && strpos($node['title'], '&amp;amp;') === false, $node['title']);
efb_t_check('admin bar: tooltip escaped once by WP_Admin_Bar', $wpab->tooltip_html('efb-development-mode') === ' title="Development Mode is off. Click to turn it on. l&#039;x&amp;y&quot;z"', $wpab->tooltip_html('efb-development-mode'));

/* 2. The labels the script writes with textContent: plain text (JSON keeps them inert). */
$bar->enqueue_assets('');
$l = isset($GLOBALS['efb_t_localized']['efbAdminBarDevMode']['labels']) ? $GLOBALS['efb_t_localized']['efbAdminBarDevMode']['labels'] : array();
efb_t_check('admin bar: localized labels are plain text', isset($l['off']) && $l['off'] === 'Sandbox: Off' . EFB_T_SUFFIX, json_encode($l));
efb_t_check('admin bar: no entity in any localized label', !preg_grep('/&(#0*39|amp|quot|lt|gt);/', $l), json_encode($l));
efb_t_check('admin bar: &hellip; still resolved for textContent', isset($l['updating']) && strpos($l['updating'], '…') !== false && strpos($l['updating'], '&hellip;') === false, isset($l['updating']) ? $l['updating'] : '');

/* 3. The toggle's message (shown with textContent). */
try { $bar->toggle_development_mode(); } catch (\RuntimeException $e) {}
$msg = is_array($GLOBALS['efb_t_json']) && isset($GLOBALS['efb_t_json']['message']) ? $GLOBALS['efb_t_json']['message'] : '';
efb_t_check('admin bar: toggle message is plain text', $msg !== '' && strpos($msg, EFB_T_SUFFIX) !== false && strpos($msg, '&#039;') === false, $msg);

/* 3b. Settings › Verification › Send a test code: the message goes over as plain text (the script writes it with
   textContent / esc()); Verification::t() is text_efb() = esc_html__() output, so it was shown as l&#039;x. */
if (!function_exists('wp_unslash')) { function wp_unslash($v) { return $v; } }
if (!function_exists('sanitize_key')) { function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)); } }
class Efb_T_Fn { public function text_efb($keys) { $o = array(); foreach ((array) $keys as $k) $o[$k] = esc_html__($k); return $o; } }
function get_efbFunction() { return new Efb_T_Fn(); }
require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-verification.php';
$_POST = array('channel' => 'sms', 'to' => 'not a number', 'nonce' => 'n');
$GLOBALS['efb_t_json'] = null;
try { \Emsfb\Verification::ajax_test_send(); } catch (\RuntimeException $e) {}
$vm = is_array($GLOBALS['efb_t_json']) && isset($GLOBALS['efb_t_json']['m']) ? $GLOBALS['efb_t_json']['m'] : '';
efb_t_check('verification: test-send message is plain text', $vm === 'vrfDestination' . EFB_T_SUFFIX, $vm);
$_POST = array();
}

/* 4. Google Sheets add-on: tx() gives the plain phrase, so esc_html(tx()) escapes it once. */
namespace Emsfb {
function efb_get_addon_phrases($k, $ac = null, $s = false) {
	return array('gs_dropzoneTitle' => esc_html__('Drag & drop service account JSON file(s) here'), 'gs_noSaYet' => esc_html__('No service account connected yet'));
}
}

namespace {
function efb_get_addon_phrases($k, $ac = null, $s = false) { return \Emsfb\efb_get_addon_phrases($k, $ac, $s); }
function get_setting_Emsfb() { return null; }
/* EFB_GOOGLESHEET_DIR, else the installed vendor/googlesheet (what ships from that checkout); a checkout behind its
   upstream is named in a [WARN] line, EFB_ADDON_REF=<ref> tests a git ref instead (tests/addon-source-lib.php). */
require_once __DIR__ . '/addon-source-lib.php';
$gssrc = efb_t_addon_source('googlesheet', 'EFB_GOOGLESHEET_DIR', 'class-Emsfb-googlesheet.php');
if ($gssrc === null) {
	echo "[SKIP] Google Sheets add-on source not found (set EFB_GOOGLESHEET_DIR)\n";
} else {
	echo "[INFO] Google Sheets add-on source: {$gssrc['from']}\n";
	if ($gssrc['warn'] !== '') echo "[WARN] {$gssrc['warn']}\n";
	if (!function_exists('emsfb_json_decode_efb')) { function emsfb_json_decode_efb($s, $a = false) { return json_decode($s, $a); } }
	require $gssrc['path'];
	$gs = (new \ReflectionClass('Emsfb\\GoogleSheetAddon'))->newInstanceWithoutConstructor();
	$tx = new \ReflectionMethod('Emsfb\\GoogleSheetAddon', 'tx');
	$tx->setAccessible(true);
	$v = $tx->invoke($gs, 'gs_dropzoneTitle', 'x');
	efb_t_check('googlesheet: tx() is the plain phrase', $v === 'Drag & drop service account JSON file(s) here' . EFB_T_SUFFIX, $v);
	efb_t_check('googlesheet: esc_html(tx()) escaped once', esc_html($tx->invoke($gs, 'gs_noSaYet', 'x')) === 'No service account connected yet l&#039;x&amp;y&quot;z', esc_html($tx->invoke($gs, 'gs_noSaYet', 'x')));
	efb_t_check('googlesheet: fallback stays as given', $tx->invoke($gs, 'gs_missing', "It's") === "It's");
}

echo "RESULTS: {$GLOBALS['efb_t_pass']} passed, {$GLOBALS['efb_t_fail']} failed\n";
exit($GLOBALS['efb_t_fail'] ? 1 : 0);
}
