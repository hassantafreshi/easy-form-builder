<?php
/**
 * The global e-mail template's Settings save and the designer's data in it (the EFBDATA comment, URL-encoded JSON):
 * the designer's own data comes back byte for byte, text that is not such data goes through the template's cleaning,
 * and someone who may not post unfiltered HTML stores the blocks' HTML and own icons cleaned, while a template that is
 * stored already stays as it is.
 *
 * The handler is called as admin-ajax would call it; the stored template is put back, also on failure.
 * Run: php tests/test-email-designer-data-save.php        (needs WordPress: tests/wp-env.php)
 */

require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n"; exit(0); }
if (!defined('DOING_AJAX')) define('DOING_AJAX', true);
if (!defined('WP_ADMIN')) define('WP_ADMIN', true);
require_once $wp_load;
if (!defined('EMSFB_PLUGIN_DIRECTORY') || !function_exists('get_efbFunction')) { echo "[SKIP] Easy Form Builder is not active in this WordPress installation.\n"; exit(0); }
if (!class_exists('\\Emsfb\\Admin')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-admin.php';
$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
if (!$admins) { echo "[SKIP] No administrator account.\n"; exit(0); }

$passed = 0; $failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++; echo "[FAIL] {$name} -- " . substr((string) $detail, 0, 500) . "\n";
}
function stored_tpl() { \Emsfb::get_setting_Emsfb('_clear_cache'); $s = get_setting_Emsfb('decoded'); return is_object($s) && isset($s->emailTemp) ? $s->emailTemp : null; }
function save_tpl($tpl) {
	$admin = (new ReflectionClass('\\Emsfb\\Admin'))->newInstanceWithoutConstructor();
	$_POST = $_REQUEST = array('action' => 'set_settings_Emsfb', 'nonce' => wp_create_nonce('wp_rest'), 'message' => wp_slash(wp_json_encode(array('emailTemp' => $tpl), JSON_UNESCAPED_UNICODE)));
	ob_start();
	try { $admin->set_settings_Emsfb(); } catch (Exception $e) { /* wp_die() */ }
	$r = json_decode(ob_get_clean(), true);
	return array(!empty($r['data']['success']), str_replace('@efb@', '/', (string) stored_tpl()));
}
function token_of($t) { return preg_match('/<!-- EFBDATA:(\S+) -->/', $t, $m) ? $m[1] : ''; }
/** encodeURIComponent() of the browser: ! ' ( ) * stay. */
function enc($d) { return strtr(rawurlencode(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('%21' => '!', '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*')); }

$die = function () { return function () { throw new Exception('wp_die'); }; };
$offline = function () { return new WP_Error('efb_test_offline', 'offline (test)'); };
$no_html = function ($caps, $cap) { return $cap === 'unfiltered_html' ? array('do_not_allow') : $caps; };
add_filter('wp_die_ajax_handler', $die); add_filter('wp_die_handler', $die); add_filter('pre_http_request', $offline, 1);
$was = get_current_user_id();
wp_set_current_user((int) $admins[0]);
$before = stored_tpl();
$body = "<table class='efb-email-container'><tr><td>shortcode_message</td></tr></table>\n";
$svg = '<svg viewBox="0 0 24 24"><path d="M2 2h20v20z"/></svg>';
$data = array('blocks' => array(
	array('id' => 'b1', 'type' => 'title', 'data' => array('text' => "پیام (1) it's 100% & A < B!", 'fontFamily' => "'Segoe UI', Tahoma")),
	array('id' => 'b2', 'type' => 'htmlBlock', 'data' => array('html' => '<!--[if mso]><p>x</p><![endif]--><p style="color:#112233">Own <strong>HTML</strong></p>')),
	array('id' => 'b3', 'type' => 'social', 'data' => array('links' => array(array('icon' => 'custom', 'customSvg' => $svg, 'url' => 'https://example.test/?a=1&b=2')))),
	array('id' => 'b4', 'type' => 'message', 'data' => new stdClass()),
), 'globalSettings' => array('direction' => 'auto', 'contentWidth' => '600'));
$own = enc($data);
$bad = $data;
$bad['blocks'][1]['data']['html'] = '<p onclick="x()">Own <strong>HTML</strong></p><script>x()</script><iframe src="https://example.test"></iframe>';
$bad['blocks'][2]['data']['links'][0]['customSvg'] = '<svg viewBox="0 0 24 24" onload="x()"><script>x()</script><path d="M2 2h20v20z"/></svg>';
try {
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . $own . ' -->');
	t("the designer's own data comes back byte for byte", $ok && token_of($s) === $own, $s);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:--><svg/onload=x()> -->');
	t('text that is not the designer\'s data is cleaned like the rest of the template', $ok && stripos($s, 'onload') === false && stripos($s, '<svg') === false && strpos($s, 'shortcode_message') !== false, $s);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	t('an administrator who may post unfiltered HTML keeps the own HTML as typed', $ok && token_of($s) === enc($bad), $s);

	add_filter('map_meta_cap', $no_html, 10, 2);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	t('without that right, a template that is stored already stays as it is', $ok && token_of($s) === enc($bad), $s);
	$bad['globalSettings']['contentWidth'] = '640';
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	$json = urldecode(token_of($s));
	$d = json_decode($json, true);
	t('... a changed one stores its HTML block without script, handler or frame', $ok && is_array($d) && !preg_match('/<script|<iframe|onclick/i', $json) && strpos($d['blocks'][1]['data']['html'], '<strong>HTML</strong>') !== false, $json);
	t('... and its own icon without them, still drawn', is_array($d) && !preg_match('/onload|<script/i', $d['blocks'][2]['data']['links'][0]['customSvg']) && strpos($d['blocks'][2]['data']['links'][0]['customSvg'], 'viewBox="0 0 24 24"') !== false && strpos($d['blocks'][2]['data']['links'][0]['customSvg'], 'M2 2h20v20z') !== false, $json);
	t('... everything else in it unchanged', is_array($d) && $d['blocks'][0] === $data['blocks'][0] && strpos($json, '"data":{}') !== false && $d['globalSettings']['contentWidth'] === '640', $json);
	$plain = $data; unset($plain['blocks'][1]);
	$plain['blocks'] = array_values($plain['blocks']);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($plain) . ' -->');
	$d = json_decode(urldecode(token_of($s)), true);
	t('... an ordinary template of theirs: its texts and its icon as they were made', $ok && is_array($d) && $d['blocks'][0] === $data['blocks'][0] && strpos($d['blocks'][1]['data']['links'][0]['customSvg'], 'M2 2h20v20z') !== false, $s);
} catch (Throwable $e) {
	t('no error', false, get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getLine());
} finally {
	remove_filter('map_meta_cap', $no_html, 10);
	if (stored_tpl() !== $before) {
		$s = get_setting_Emsfb('decoded');
		$s->emailTemp = $before; // null: the key was not there; set_setting_Emsfb() leaves a null key out
		get_efbFunction()->set_setting_Emsfb($s, isset($s->emailSupporter) ? $s->emailSupporter : '');
	}
	t('the stored template is put back', stored_tpl() === $before, stored_tpl());
	remove_filter('wp_die_ajax_handler', $die); remove_filter('wp_die_handler', $die); remove_filter('pre_http_request', $offline, 1);
	wp_set_current_user($was);
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
