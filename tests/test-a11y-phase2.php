<?php
/**
 * F16 phase 2 (includes/a11y-functions-efb.php) with WordPress stubs:
 *  - the old link buttons: off by default, the setting legacy_link_buttons turns them on, the filter
 *    efb_legacy_link_buttons decides last and gets the form id; Formbuilder::nav_tag_efb follows it;
 *  - J, the admin's high contrast: the body class and the style sheet only on the plugin's screens of a user who
 *    turned it on; admin-ajax efb_admin_hc_Emsfb checks the nonce and the permission before it stores the user meta;
 *    uninstall with "delete data" removes the meta (Lifecycle::USER_META); the colours of admin-hc-efb.css reach 7:1.
 *
 * Run: php tests/test-a11y-phase2.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
$GLOBALS['hooks'] = array(); $GLOBALS['meta'] = array(); $GLOBALS['setting'] = (object) array(); $GLOBALS['filter'] = null;
$GLOBALS['nonce_ok'] = true; $GLOBALS['can'] = true; $GLOBALS['styles'] = array();
function add_action($h, $f, $p = 10) { $GLOBALS['hooks'][$h] = $f; }
function add_filter($h, $f, $p = 10) { $GLOBALS['hooks'][$h] = $f; }
function apply_filters($h, $v, $id = 0) { if ($h === 'efb_legacy_link_buttons' && is_callable($GLOBALS['filter'])) return call_user_func($GLOBALS['filter'], $v, $id); return $v; }
function get_setting_Emsfb($m = '') { return $GLOBALS['setting']; }
function get_current_user_id() { return 3; }
function get_user_meta($u, $k, $s) { return isset($GLOBALS['meta'][$k]) ? $GLOBALS['meta'][$k] : ''; }
function update_user_meta($u, $k, $v) { $GLOBALS['meta'][$k] = $v; return true; }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $s)); }
function wp_unslash($s) { return $s; }
function check_ajax_referer($a, $q, $die) { return $GLOBALS['nonce_ok']; }
function current_user_can($c) { return $GLOBALS['can']; }
class HcPerm { public function user_permission_efb_admin_dashboard() { return $GLOBALS['can']; } }
function get_efbFunction() { return new HcPerm(); }
function wp_enqueue_style($h, $src = '', $d = array(), $v = '') { $GLOBALS['styles'][] = $h; }
class HcOut extends Exception { public $data; }
function wp_send_json_success($d, $s = null) { $e = new HcOut('out'); $e->data = $d; throw $e; }
define('EMSFB_PLUGIN_URL', 'https://site.test/wp-content/plugins/easy-form-builder/');
define('EMSFB_PLUGIN_DIRECTORY', __DIR__ . '/../');
define('EMSFB_PLUGIN_VERSION', '4.0.0');
require __DIR__ . '/../includes/a11y-functions-efb.php';
function hc_ajax($post) { $_POST = $post; try { efb_admin_hc_ajax_efb(); } catch (HcOut $e) { return $e->data; } return null; }

/* legacy link buttons */
t('legacy: off by default', efb_legacy_link_buttons_efb(5), false);
$GLOBALS['setting'] = (object) array('legacy_link_buttons' => '1');
t('legacy: the setting turns it on', efb_legacy_link_buttons_efb(5), true);
$seen = null;
$GLOBALS['filter'] = function ($on, $id) use (&$seen) { $seen = $id; return $id === 9 ? false : $on; };
t('legacy: the filter decides last, per form (gets the id)', array(efb_legacy_link_buttons_efb(9), $seen, efb_legacy_link_buttons_efb(5)), array(false, 9, true));
$GLOBALS['filter'] = function ($on) { return 'yes'; };
t('legacy: a filter answer is read as a boolean', efb_legacy_link_buttons_efb(1), true);
$GLOBALS['filter'] = null; $GLOBALS['setting'] = (object) array('legacy_link_buttons' => '0');
$fb = file_get_contents(__DIR__ . '/../includes/class-Emsfb-formbuilder.php');
t('renderer: Next / Previous / Send use nav_tag_efb (no literal <a> left)', array(substr_count($fb, '$nav_open . \' id="btn_send_efb"'), substr_count($fb, '$nav_open . \' id="next_efb"'), substr_count($fb, '$nav_open . \' id="prev_efb"'), (bool) preg_match('/<a role="button" tabindex="0" id="(next|prev|btn_send)_efb"/', $fb)), array(1, 1, 1, false));
t('renderer: button type="button" by default, the link with the switch', (bool) preg_match('/\?\s*array\(\'<a role="button" tabindex="0"\', \'<\/a>\'\)\s*:\s*array\(\'<button type="button" tabindex="0"\', \'<\/button>\'\)/', $fb), true);
$nj = file_get_contents(__DIR__ . '/../includes/admin/assets/js/new-efb.js');
t('builder preview (new-efb.js) follows efb_var.legacy_btn', (bool) preg_match('/legacy_btn\) === 1 \? \[\'<a role="button" tabindex="0"\', \'<\/a>\'\] : \[\'<button type="button" tabindex="0"\', \'<\/button>\'\]/', $nj), true);

/* J: high contrast */
$_GET = array('page' => 'Emsfb_create');
$body = $GLOBALS['hooks']['admin_body_class'];
t('hc: off → no class', $body('x'), 'x');
$GLOBALS['meta']['efb_admin_hc'] = '1';
t('hc: on, a plugin screen → efb-hc', $body('x'), 'x efb-hc');
$_GET = array('page' => 'woocommerce');
t('hc: another plugin\'s screen → nothing', $body('x'), 'x');
efb_admin_hc_enqueue_efb();
t('hc: no style sheet on other screens', $GLOBALS['styles'], array());
$_GET = array('page' => 'Emsfb');
efb_admin_hc_enqueue_efb();
t('hc: the style sheet on the plugin\'s screens', $GLOBALS['styles'], array('efb-admin-hc-css'));
$GLOBALS['meta'] = array();
$GLOBALS['nonce_ok'] = false;
t('hc ajax: a bad nonce is refused, nothing stored', array(hc_ajax(array('on' => '1')), isset($GLOBALS['meta']['efb_admin_hc'])), array(array('success' => false, 'code' => 'forbidden'), false));
$GLOBALS['nonce_ok'] = true; $GLOBALS['can'] = false;
t('hc ajax: no permission → refused', hc_ajax(array('on' => '1'))['code'], 'forbidden');
$GLOBALS['can'] = true;
t('hc ajax: on', array(hc_ajax(array('on' => '1')), $GLOBALS['meta']['efb_admin_hc']), array(array('success' => true, 'on' => true), '1'));
t('hc ajax: off', array(hc_ajax(array('on' => '0'))['on'], $GLOBALS['meta']['efb_admin_hc']), array(false, '0'));
t('hc ajax: registered for signed-in users only', array(isset($GLOBALS['hooks']['wp_ajax_efb_admin_hc_Emsfb']), isset($GLOBALS['hooks']['wp_ajax_nopriv_efb_admin_hc_Emsfb'])), array(true, false));
t('hc: uninstall with "delete data" removes the user meta', (bool) preg_match("/USER_META\s*=\s*array\([^)]*'efb_admin_hc'/s", file_get_contents(__DIR__ . '/../includes/class-Emsfb-lifecycle.php')), true);

/* the colours of admin-hc-efb.css */
$css = file_get_contents(__DIR__ . '/../includes/admin/assets/css/admin-hc-efb.css');
preg_match_all('/--efb-hc-(\w+):\s*(#[0-9a-f]{3,6})/i', $css, $m);
$v = array_combine($m[1], $m[2]);
function lum($h) { $h = ltrim($h, '#'); if (strlen($h) === 3) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2]; $c = array_map(function ($x) { $x = hexdec($x) / 255; return $x <= 0.03928 ? $x / 12.92 : pow(($x + 0.055) / 1.055, 2.4); }, str_split($h, 2)); return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; }
function ratio($a, $b) { $x = lum($a); $y = lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }
t('hc css: text, muted text and links at least 7:1, the focus ring at least 3:1', array(ratio($v['fg'], $v['bg']) >= 7, ratio($v['muted'], $v['bg']) >= 7, ratio($v['link'], $v['bg']) >= 7, ratio($v['focus'], $v['bg']) >= 3), array(true, true, true, true));
t('hc css: scoped to body.efb-hc only', (bool) preg_match_all('/^(?!\s*(body\.efb-hc|\/\*|\s|\}|@media|[a-z-]+:|$)).+\{/mi', $css), false);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
