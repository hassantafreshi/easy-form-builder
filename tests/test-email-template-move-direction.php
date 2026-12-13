<?php
/**
 * QA fix g1 (bugs 4 and 5): the global e-mail template on the real EmsfbEmailHandler, without WordPress.
 *  4. after a domain change the logo kept the old address: the designer's data (EFBDATA) is URL-encoded JSON with
 *     escaped slashes (http%3A%5C%2F%5C%2F…), which neither the update's remap nor the sender matched. Both forms (and
 *     the JSON-escaped plain one) are mapped; the sender maps them when it builds the e-mail, the stored text untouched;
 *  5. a template saved by an older version with direction "ltr" and the message block aligned "left" made every
 *     fa_IR / ar e-mail left-to-right and left aligned. A stored "ltr" without the designer's marker (dirSet, written
 *     only when the owner picks a direction in this version) follows the site language; the message block follows
 *     the direction ("start"); title and text blocks carry dir="auto".
 *
 * Run: php tests/test-email-template-move-direction.php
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

$root = dirname(__DIR__);
$src = (string) file_get_contents($root . '/includes/class-Emsfb.php');
preg_match('/public static function email_template_placeholder_efb\(\$t\) \{.*?\n    \}\n/s', $src, $m1);
preg_match('/public static function email_template_absolute_efb\(\$t\) \{.*?\n    \}\n/s', $src, $m2);
eval('class G1_Tpl { ' . ($m1[0] ?? '') . ($m2[0] ?? '') . ' }');

/* ------------------------------------------------------------------ 4. the logo after a domain change */
$oldLogo = 'http://old.example/wp-content/plugins/easy-form-builder/public/assets/images/email_template1.png';
$stored = rawurlencode(json_encode(array('src' => $oldLogo)));   // "src":"http:\/\/old.example\/…" URL-encoded
t('setup: the stored form is the escaped one the QA found (http%3A%5C%2F%5C%2F)', strpos($stored, 'http%3A%5C%2F%5C%2Fold.example') !== false, $stored);
$ph = G1_Tpl::email_template_placeholder_efb($stored);
t('URL-encoded with escaped slashes: becomes the placeholder', strpos($ph, 'old.example') === false && strpos($ph, '%7Befb_plugin_url%7Dpublic%5C%2Fassets') !== false, $ph);
$abs = G1_Tpl::email_template_absolute_efb($stored);
$dec = json_decode(rawurldecode($abs), true);
t('... and the update\'s absolute form decodes to this site\'s logo', is_array($dec) && $dec['src'] === EMSFB_PLUGIN_URL . 'public/assets/images/email_template1.png', $dec);
$jsonPlain = json_encode(array('src' => $oldLogo));
$abs2 = G1_Tpl::email_template_absolute_efb($jsonPlain);
t('JSON-escaped plain (http:\/\/…): this site\'s address, still valid JSON', (json_decode($abs2, true)['src'] ?? '') === EMSFB_PLUGIN_URL . 'public/assets/images/email_template1.png', $abs2);
t('another site\'s address stays as it was (escaped form)', G1_Tpl::email_template_placeholder_efb(rawurlencode(json_encode(array('src' => 'http://cdn.example/x/logo.png')))) === rawurlencode(json_encode(array('src' => 'http://cdn.example/x/logo.png'))));
$tpl = designer_tpl(array('blocks' => array(
	array('type' => 'header', 'data' => array('bgColor' => '#667eea'), 'children' => array(array('type' => 'logo', 'data' => array('src' => $oldLogo, 'width' => '120')))),
	array('type' => 'message', 'data' => array()),
), 'globalSettings' => array('direction' => 'ltr')));
$out = render_tpl($tpl);
t('the sender: the logo of the old address is sent with this site\'s address', strpos($out, 'src="' . EMSFB_PLUGIN_URL . 'public/assets/images/email_template1.png"') !== false && strpos($out, 'old.example') === false, $out);
t('... a {efb_plugin_url} in the designer data too', strpos(render_tpl(designer_tpl(array('blocks' => array(array('type' => 'logo', 'data' => array('src' => '{efb_plugin_url}public/a.png'))), 'globalSettings' => array()))), 'src="' . EMSFB_PLUGIN_URL . 'public/a.png"') !== false);

/* ------------------------------------------------------------------ 5. direction */
$old = array('blocks' => array(
	array('type' => 'title', 'data' => array('text' => 'پیام جدید (Easy Form Builder)', 'align' => 'center')),
	array('type' => 'text', 'data' => array('text' => 'کد: 123456.', 'align' => 'center')),
	array('type' => 'message', 'data' => array('align' => 'left')),
), 'globalSettings' => array('direction' => 'ltr'));
$GLOBALS['RTL'] = true;
$o = render_tpl(designer_tpl($old));
t('fa_IR, a template an older version stored with "ltr": the e-mail is right-to-left', strpos($o, '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" dir="rtl">') !== false && strpos($o, '<body dir="rtl"') !== false, substr($o, 0, 400));
t('... its message block (stored "left") starts on the right', preg_match('/<td align="right" style="color: #333333; font-size: 16px; line-height: 1.6; text-align: right;/', $o) === 1, $o);
t('... title and text blocks carry dir="auto" (mixed English and punctuation keep their place)', strpos($o, '<h1 dir="auto"') !== false && strpos($o, '<p dir="auto"') !== false);
$GLOBALS['RTL'] = false;
$o = render_tpl(designer_tpl($old));
t('en_US, the same template: left-to-right, the message on the left', strpos($o, '<body dir="ltr"') !== false && preg_match('/<td align="left" style="color: #333333;/', $o) === 1);
$GLOBALS['RTL'] = true;
$chosen = $old; $chosen['globalSettings']['dirSet'] = 1;
$o = render_tpl(designer_tpl($chosen));
t('LTR chosen by the owner in this version (dirSet): kept, also on fa_IR', strpos($o, '<body dir="ltr"') !== false && preg_match('/<td align="left" style="color: #333333;/', $o) === 1);
$o = render_tpl(designer_tpl(array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'start'))), 'globalSettings' => array('direction' => 'auto'))));
t('"start" message alignment on fa_IR: right', strpos($o, '<body dir="rtl"') !== false && preg_match('/<td align="right" style="color: #333333;/', $o) === 1);
$o = render_tpl(designer_tpl(array('blocks' => array(array('type' => 'message', 'data' => array('align' => 'left', 'alignSet' => 1))), 'globalSettings' => array('direction' => 'auto'))));
t('a left the owner picked for the message in this version (alignSet): kept on fa_IR', strpos($o, '<body dir="rtl"') !== false && preg_match('/<td align="left" style="color: #333333;/', $o) === 1);
$GLOBALS['RTL'] = false;

preg_match('/    public static function get_default_email_template_efb\(\) \{.*?\n    \}\n/s', $src, $m3);
preg_match('/    public static function normalize_email_template_quotes_efb\(\$html\) \{.*?\n    \}\n/s', $src, $m4);
eval('class G1_Default { ' . ($m4[0] ?? '') . ($m3[0] ?? '') . ' }');
preg_match('/<!-- EFBDATA:(\S+) -->/', G1_Default::get_default_email_template_efb(), $dm);
$dd = json_decode(urldecode($dm[1] ?? ''), true);
$msg = array_values(array_filter($dd['blocks'] ?? array(), function ($b) { return ($b['type'] ?? '') === 'message'; }));
t('a new default template follows the site language (direction auto, message "start")', ($dd['globalSettings']['direction'] ?? '') === 'auto' && ($msg[0]['data']['align'] ?? '') === 'start', $dd['globalSettings'] ?? null);

$js = (string) file_get_contents($root . '/includes/admin/assets/js/email-template-builder-efb.js');
t('the designer marks a direction the owner picks (dirSet) and starts the message block at "start"', strpos($js, "if (e.target.dataset.gs === 'direction') builderState_efb.globalSettings.dirSet = 1;") !== false && strpos($js, "align: 'start'") !== false && strpos($js, "if (prop === 'align' && b.type === 'message') b.data.alignSet = 1;") !== false);
t('the designer opens an older "ltr" template as Automatic (what the sender does), without saving it', strpos($js, "if (gs.direction === 'ltr') gs.direction = 'auto';") !== false && substr_count($js, 'olderDirection_efb();') === 2);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
