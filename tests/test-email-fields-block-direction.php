<?php
/**
 * QA round 2 (g1-B): the submitted-fields block of fa_IR / ar admin mails was still left aligned.
 * extract_message_block_styles() passed the message block's stored "left" (an older version's default, never chosen)
 * straight to the block around the field table, and a new template's "start" came out as text-align:start, which
 * some mail clients ignore. It now follows the same rule as the message block (template_direction_efb() /
 * message_align_efb()) and always resolves to a real side (right / left). Without a template the block follows the
 * e-mail's language (was always left).
 *
 * Run: php tests/test-email-fields-block-direction.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_URL', 'https://site.test/wp-content/plugins/easy-form-builder/');
define('EMSFB_PLUGIN_DIRECTORY', '/nonexistent-efb/');
$GLOBALS['RTL'] = false;
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_url($u) { $u = (string) $u; if ($u === '') return ''; if (preg_match('#^\s*(javascript|data|vbscript):#i', $u)) return ''; return str_replace(array('"', "'", '<', '>', ' '), array('%22', '%27', '%3C', '%3E', '%20'), $u); }
function esc_url_raw($u) { return esc_url($u); }
function is_rtl() { return $GLOBALS['RTL']; }
function __($s, $d = '') { return $s; }
function apply_filters($h, $v) { return $v; }
function get_bloginfo() { return 'My Site'; }
function home_url($p = '') { return 'https://site.test' . $p; }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function sanitize_hex_color($c) { return preg_match('/^#[0-9a-f]{3,6}$/i', (string) $c) ? $c : ''; }
function sanitize_file_name($n) { return preg_replace('/[^A-Za-z0-9_.-]/', '', (string) $n); }
function wp_upload_dir() { return array('basedir' => '/nonexistent-efb', 'baseurl' => 'https://site.test/u'); }
require __DIR__ . '/../includes/class-Emsfb-smart-tags.php';
require __DIR__ . '/../includes/class-email-handler.php';

$pass = 0; $fail = 0;
function t($label, $ok, $d = null) { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $label\n"; return; } $fail++; echo "[FAIL] $label" . ($d !== null ? "\n  " . substr(is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 700) : '') . "\n"; }
function render_tpl($tpl, $message = '<p>سلام، این پیام شماست.</p>') {
	$h = new EmsfbEmailHandler();
	$m = new ReflectionMethod($h, 'apply_custom_template'); $m->setAccessible(true);
	$args = array($tpl, $message, 'New Message', 'My Site', 'https://site.test', 'admin@site.test', 'Sent by My Site', 'Auto');
	if ($m->getNumberOfParameters() > 8) $args[] = 'newMessage';
	return $m->invokeArgs($h, $args);
}
/** A designer template as older versions stored it: json_encode() (escaped slashes), URL-encoded, in an EFBDATA comment. */
function designer_tpl(array $data, $html = '<div class="efb-email-container">x</div>') { return $html . "\n<!-- EFBDATA:" . rawurlencode(json_encode($data)) . ' -->'; }
function call_efb($name, array $args) {
	$h = new EmsfbEmailHandler();
	$m = new ReflectionMethod($h, $name); $m->setAccessible(true);
	return $m->invokeArgs($h, $args);
}
/** The block around the submitted fields of an admin "message + link" mail, as sent with the stored template. */
function fields_div_efb($tpl) {
	$styles = $tpl === null ? null : call_efb('extract_message_block_styles', array($tpl));
	$lang = array('newMessageReceived' => 'New message', 'WeRecivedUrM' => 'We received', 'trackingCode' => 'Code');
	$html = call_efb('generate_message_link_content', array(array('ABC123', '<table><tr><td>نام</td><td>علی</td></tr></table>'), $lang, 'https://site.test/x', '', 'newMessage', $styles));
	return preg_match('/<div style="(text-align:[^;"]*);/', $html, $m) ? $m[1] : 'no div: ' . $html;
}
$older = array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'left'))), 'globalSettings' => array('direction' => 'ltr'));

$GLOBALS['RTL'] = true;
t('fa_IR, an older template (ltr, message "left", never chosen): the fields block is right aligned', fields_div_efb(designer_tpl($older)) === 'text-align:right', fields_div_efb(designer_tpl($older)));
$new = array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'start'))), 'globalSettings' => array('direction' => 'auto'));
t('fa_IR, a new template ("start"): a real side (right), not text-align:start', fields_div_efb(designer_tpl($new)) === 'text-align:right', fields_div_efb(designer_tpl($new)));
$noAlign = array('blocks' => array(array('type' => 'message', 'data' => array())), 'globalSettings' => array('direction' => 'auto'));
t('fa_IR, a message block without a stored side: right', fields_div_efb(designer_tpl($noAlign)) === 'text-align:right', fields_div_efb(designer_tpl($noAlign)));
t('fa_IR, no designer template at all: right (was always left)', fields_div_efb(null) === 'text-align:right', fields_div_efb(null));
$chosenL = array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'left', 'alignSet' => 1))), 'globalSettings' => array('direction' => 'auto'));
t('fa_IR, a left the owner picked in this version (alignSet): kept', fields_div_efb(designer_tpl($chosenL)) === 'text-align:left', fields_div_efb(designer_tpl($chosenL)));
$chosenLtr = $older; $chosenLtr['globalSettings']['dirSet'] = 1;
t('fa_IR, LTR picked by the owner (dirSet) with its left: kept', fields_div_efb(designer_tpl($chosenLtr)) === 'text-align:left', fields_div_efb(designer_tpl($chosenLtr)));
$rtlStored = array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'start'))), 'globalSettings' => array('direction' => 'rtl'));
$GLOBALS['RTL'] = false;
t('en site, a template set to RTL ("start"): right', fields_div_efb(designer_tpl($rtlStored)) === 'text-align:right', fields_div_efb(designer_tpl($rtlStored)));
t('en site, the older template: left', fields_div_efb(designer_tpl($older)) === 'text-align:left', fields_div_efb(designer_tpl($older)));
t('en site, a new template ("start"): left, not start', fields_div_efb(designer_tpl($new)) === 'text-align:left', fields_div_efb(designer_tpl($new)));
$center = array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'center'))), 'globalSettings' => array('direction' => 'auto'));
$GLOBALS['RTL'] = true;
t('centre stays centre', fields_div_efb(designer_tpl($center)) === 'text-align:center', fields_div_efb(designer_tpl($center)));
// The message block and the fields block agree (one rule).
$o = render_tpl(designer_tpl($older));
t('fa_IR, the same older template: the message block is right aligned as well', preg_match('/<td align="right" style="color: #333333;/', $o) === 1);
$GLOBALS['RTL'] = false;

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
