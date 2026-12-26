<?php
/**
 * The global e-mail template's Settings save and the designer's data in it (the EFBDATA comment, URL-encoded JSON):
 * the designer's own data comes back byte for byte, text that is not such data goes through the template's cleaning,
 * and someone who may not post unfiltered HTML stores the blocks' HTML and own icons cleaned (data PHP cannot read is
 * not stored), while a template that is stored already stays as it is. A save that changes another setting gives the
 * stored template back byte for byte, and an edited one keeps its fonts (&#039; in a style) however often it is saved.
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
$admins = array_values(array_filter(get_users(array('role' => 'administrator', 'fields' => 'ID')), function ($id) { return user_can((int) $id, 'unfiltered_html'); }));
if (!$admins) { echo "[SKIP] No administrator account with unfiltered_html.\n"; exit(0); }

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
/** Puts a template into the settings as another version or an administrator stored it. */
function put_tpl($tpl) { $s = get_setting_Emsfb('decoded'); $s->emailTemp = str_replace('/', '@efb@', $tpl); get_efbFunction()->set_setting_Emsfb($s, isset($s->emailSupporter) ? $s->emailSupporter : ''); stored_tpl(); }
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
$bad['blocks'][1]['data']['html'] = '<!--[if mso]><table width="600"><tr><td><![endif]--><p onclick="x()">Own <strong>HTML</strong></p><script>x()</script><iframe src="https://example.test"></iframe>';
$bad['blocks'][2]['data']['links'][0]['customSvg'] = '<svg viewBox="0 0 24 24" onload="x()"><script>x()</script><path d="M2 2h20v20z"/></svg>';
try {
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . $own . ' -->');
	t("the designer's own data comes back byte for byte", $ok && token_of($s) === $own, $s);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:--><svg/onload=x()> -->');
	t('text that is not the designer\'s data is cleaned like the rest of the template', $ok && stripos($s, 'onload') === false && stripos($s, '<svg') === false && strpos($s, 'shortcode_message') !== false, $s);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	t('an administrator who may post unfiltered HTML keeps the own HTML as typed', $ok && token_of($s) === enc($bad), $s);

	// The template's own text: kept when it is not edited, and its fonts when it is.
	$font = "<table><tr><td style='font-family: &#039;Segoe UI&#039;,Arial; color: #112233'>shortcode_message a &amp; b</td></tr></table>";
	put_tpl("<!DOCTYPE html>\n<html><body>\t" . $font . "</body></html>");
	$raw = stored_tpl();
	list($ok, $s) = save_tpl($raw);
	t('a template that was not edited comes back byte for byte', $ok && stored_tpl() === $raw, stored_tpl());
	list($ok, $s) = save_tpl(preg_replace('/[\r\n\t]+/', '', $raw));
	t('... also from a page that sends it without its line breaks', $ok && stored_tpl() === $raw, stored_tpl());
	list($ok, $s) = save_tpl($font . '<p>1</p>');
	list($ok, $s) = save_tpl(str_replace('<p>1</p>', '<p>2</p>', $s));
	t('an edited one keeps its fonts and colours at every save', $ok && strpos($s, "font-family: &#039;Segoe UI&#039;,Arial; color: #112233'") !== false && strpos($s, '<p>2</p>') !== false && strpos($s, 'a &amp; b') !== false, $s);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . $own . ' -->');
	list($ok, $s2) = save_tpl(str_replace('<table ', '<table role=\'presentation\' ', $s));
	t('... and one line break before the designer\'s data, not one more at each save', $ok && $s2 !== $s && preg_match("/[^\n]\n<!-- EFBDATA:/", $s2) === 1, $s2);
	$h = get_efbFunction()->sanitize_full_html_efb("<p title=\" style='color: red x=1'\" style='color: blue'>t</p>");
	// WordPress 7.2 writes a tag's attributes in its own order and quotes: the values count.
	$p = new DOMDocument();
	$p = $p->loadHTML($h) ? $p->getElementsByTagName('p')->item(0) : null;
	t('text that looks like a style inside another attribute stays there', $p && $p->attributes->length === 2 && $p->getAttribute('title') === " style='color: red x=1'" && $p->getAttribute('style') === 'color: blue' && $p->textContent === 't', $h);

	put_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	add_filter('map_meta_cap', $no_html, 10, 2);
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	t('without that right, a template that is stored already stays as it is', $ok && token_of($s) === enc($bad), $s);
	$bad['globalSettings']['contentWidth'] = '640';
	list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . enc($bad) . ' -->');
	$json = urldecode(token_of($s));
	$d = json_decode($json, true);
	t('... a changed one stores its HTML block without script, handler or frame', $ok && is_array($d) && !preg_match('/<script|<iframe|onclick/i', $json) && strpos($d['blocks'][1]['data']['html'], '<strong>HTML</strong>') !== false, $json);
	t('... and no markup of an Outlook comment as text', is_array($d) && stripos($d['blocks'][1]['data']['html'], '&lt;') === false && stripos($d['blocks'][1]['data']['html'], '<table') === false, $json);
	t('... and its own icon without them, still drawn', is_array($d) && !preg_match('/onload|<script/i', $d['blocks'][2]['data']['links'][0]['customSvg']) && strpos($d['blocks'][2]['data']['links'][0]['customSvg'], 'viewBox="0 0 24 24"') !== false && strpos($d['blocks'][2]['data']['links'][0]['customSvg'], 'M2 2h20v20z') !== false, $json);
	t('... everything else in it unchanged', is_array($d) && $d['blocks'][0] === $data['blocks'][0] && strpos($json, '"data":{}') !== false && $d['globalSettings']['contentWidth'] === '640', $json);
	// Data the server cannot read, or more than one comment: not stored for them; the template itself is.
	$json = json_encode($bad, JSON_UNESCAPED_SLASHES);
	$e = function ($j) { return rawurlencode($j); };
	$shapes = array(
		'deeper than PHP reads' => $e(substr($json, 0, -1) . ',"x":' . str_repeat('[', 600) . str_repeat(']', 600) . '}'),
		'half a character' => $e(substr($json, 0, -1) . ',"x":"\\ud800"}'),
		'a key PHP refuses' => $e(substr($json, 0, -1) . ',"\\u0000k":1}'),
		'white space inside' => substr($e($json), 0, -9) . ' ' . substr($e($json), -9),
		'a second comment' => $e('{"blocks":[]}') . ' --><!-- EFBDATA:' . str_replace('%20', ' ', $e($json)),
		'a comment in a comment' => 'x --><!-- EFB<!-- EFBDATA:x -->DATA:' . $e($json),
		'a plus sign' => str_replace('%20', '+', $e($json)),
	);
	foreach ($shapes as $n => $x) {
		list($ok, $s) = save_tpl($body . '<!-- EFBDATA:' . $x . ' -->');
		t("... designer's data with {$n}: no script or handler is stored, the template is", $ok && !preg_match('/<script|<iframe|onclick|onload/i', urldecode($s)) && strpos($s, 'shortcode_message') !== false, urldecode($s));
	}
	put_tpl($body . '<!-- EFBDATA:' . $shapes['white space inside'] . ' -->');
	$raw = stored_tpl();
	list($ok, $s) = save_tpl($raw);
	t('... a template with such data that is stored already stays as it is', $ok && stored_tpl() === $raw, $s);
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
