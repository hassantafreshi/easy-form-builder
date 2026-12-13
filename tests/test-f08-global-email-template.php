<?php
/**
 * F08-1 (phase 2): smart tags in the GLOBAL e-mail template (Settings > Email template), resolved for each entry, on the
 * real EmsfbEmailHandler and Smart_Tags without WordPress:
 *  - the same tags, places and fallbacks as the form's own e-mail: the owner's copy may use every tag, the visitor's
 *    not ip / cookie; a tag with no value gives its fallback; an e-mail of no entry has the site and the time only;
 *  - values are escaped for HTML; inside an href / src they are rawurlencoded (no attribute break, no scheme or host
 *    chosen by a visitor); a value is never read as a shortcode, and a tag a visitor typed in an answer
 *    (shortcode_message) is never resolved;
 *  - the template's CSS braces, {efb_plugin_url} and a {name} that is not a field of the form stay as they were;
 *  - regression: a template without a tag (the default designer template, a hand-written HTML template with CSS,
 *    @efb@ addresses and the shortcode_* tokens, a designer template with every block) renders byte for byte as before
 *    this change: sha256 of the output of the code before it (54b32bb1), and, when that commit is in this checkout,
 *    the old class itself side by side.
 *
 * Run: php tests/test-f08-global-email-template.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_URL', 'https://site.test/wp-content/plugins/easy-form-builder/');
define('EMSFB_PLUGIN_DIRECTORY', '/nonexistent-efb/');
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_url($u) { $u = (string) $u; if ($u === '') return ''; if (preg_match('#^\s*(javascript|data|vbscript):#i', $u)) return ''; return str_replace(array('"', "'", '<', '>', ' '), array('%22', '%27', '%3C', '%3E', '%20'), $u); }
function esc_url_raw($u) { return esc_url($u); }
function is_rtl() { return false; }
function __($s) { return $s; }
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
function t($label, $ok, $d = null) { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $label\n"; return; } $fail++; echo "[FAIL] $label" . ($d !== null ? "\n  " . substr(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 900) : '') . "\n"; }

$root = dirname(__DIR__);
$V = json_decode(file_get_contents($root . '/docs/feature-gaps/reference/smart-tag-vectors.json'), true);
$ctx = $V['ctx'];
$ctx['entry'] = array('track' => 'TRK42');

/** apply_custom_template() of a handler class, for the owner's (0) or the visitor's (1) copy. */
function render_tpl($class, $tpl, $state, $copy = null, $message = '<h3>Msg {site:name} shortcode_title</h3>', $disclaimer = 'Auto') {
	$h = new $class();
	if ($copy !== null && property_exists($h, 'st_where_efb')) {
		$p = new ReflectionProperty($h, 'st_where_efb'); $p->setAccessible(true); $p->setValue($h, $copy === 0 ? 'email_admin' : 'email_visitor');
	}
	$m = new ReflectionMethod($h, 'apply_custom_template'); $m->setAccessible(true);
	$args = array($tpl, $message, 'New Message', 'My Site', 'https://site.test', 'admin@site.test', '<a href="https://site.test">Sent by My Site</a>', $disclaimer);
	if ($m->getNumberOfParameters() > 8) $args[] = $state;
	return $m->invokeArgs($h, $args);
}

/* ------------------------------------------------------------------ templates of the regression */
$src = (string) file_get_contents($root . '/includes/class-Emsfb.php');
preg_match('/    public static function normalize_email_template_quotes_efb\(\$html\) \{.*?\n    \}\n/s', $src, $m1);
preg_match('/    public static function get_default_email_template_efb\(\) \{.*?\n    \}\n/s', $src, $m2);
t('the default template builder is found in class-Emsfb.php', !empty($m1[0]) && !empty($m2[0]));
eval('class F081_Default { ' . ($m1[0] ?? '') . ($m2[0] ?? '') . ' }');
$default = F081_Default::get_default_email_template_efb();
$default_html = preg_replace('/\n?<!-- EFBDATA:.*? -->/', '', $default);
$hand = '<html><head><style>body { margin: 0; } .x{color:#333} @media (max-width:600px){ .y { padding:0 } }</style></head>'
	. '<body><img src="{efb_plugin_url}public@efb@assets@efb@images@efb@email_template1.png"> <h1>shortcode_title</h1>'
	. '<div>shortcode_message</div><p>shortcode_website_name - <a href="http:@efb@@efb@site.test@efb@x">shortcode_website_url</a> shortcode_admin_email</p>'
	. '<p>{k8x2a9q1} {nofield} {مهم} {note: x} { not a tag } [confirmation_code] {</p></body></html>';
$blocks = array('blocks' => array(
	array('type' => 'header', 'data' => array('bgColor' => '#202a8d'), 'children' => array(array('type' => 'logo', 'data' => array('src' => EMSFB_PLUGIN_URL . 'a.png')), array('type' => 'title', 'data' => array('text' => 'shortcode_title')))),
	array('type' => 'title', 'data' => array('text' => 'Hello shortcode_website_name')),
	array('type' => 'text', 'data' => array('text' => '<b>Text</b> shortcode_admin_email {k8x2a9q1}')),
	array('type' => 'message', 'data' => array()),
	array('type' => 'button', 'data' => array('text' => 'Open', 'url' => 'shortcode_website_url/?a=1&b=2')),
	array('type' => 'divider', 'data' => array()),
	array('type' => 'spacer', 'data' => array('height' => '10px')),
	array('type' => 'image', 'data' => array('src' => 'https://site.test/i.png', 'link' => 'https://site.test/l')),
	array('type' => 'columns', 'data' => array('leftContent' => '<a href="https://site.test/a">L</a>', 'rightContent' => 'R shortcode_title')),
	array('type' => 'social', 'data' => array('links' => array(array('icon' => 'efb-no-such-icon', 'url' => 'https://x.test/me')))),
	array('type' => 'footer', 'data' => array('text' => 'Footer shortcode_website_name')),
	array('type' => 'htmlBlock', 'data' => array('html' => '<p style="a:b">HTML {x} <a href="https://site.test/h">h</a></p>')),
), 'globalSettings' => array('bgColor' => '#eeeeee'));
$designer = '<div class="efb-email-container">x</div>' . "\n<!-- EFBDATA:" . rawurlencode(json_encode($blocks)) . ' -->';

$cases = array(
	'default designer template, owner copy' => array($default, 'newMessage', 0, 'Auto'),
	'default designer template, visitor copy, no disclaimer' => array($default, 'notiToUserFormFilled_TrackingCode', 1, ''),
	'default template as plain HTML (no designer data)' => array($default_html, 'newMessage', 0, 'Auto'),
	'hand-written HTML with CSS, @efb@ and the shortcode_* tokens' => array($hand, 'newMessage', 0, 'Auto'),
	'hand-written HTML, visitor copy, no disclaimer' => array($hand, 'notiToUserFormFilled', 1, ''),
	'designer template with every block' => array($designer, 'newMessage', 0, 'Auto'),
);
// sha256 of the output of the code before this change (commit 54b32bb1), same stubs.
$golden = json_decode((string) @file_get_contents(__DIR__ . '/fixtures/f08-global-email-template-golden.json'), true);
t('the golden hashes of the code before this change are there', is_array($golden) && count($golden) === count($cases));
$old_src = null;
if (is_dir($root . '/.git') || is_file($root . '/.git')) {
	$o = shell_exec('git -C ' . escapeshellarg($root) . ' show 54b32bb1:includes/class-email-handler.php 2>/dev/null');
	if (is_string($o) && strpos($o, 'class EmsfbEmailHandler') !== false) $old_src = $o;
}
if ($old_src !== null) eval('?>' . str_replace('class EmsfbEmailHandler {', 'class EmsfbEmailHandlerBefore {', $old_src));
// 3488d15 changed the default template itself ("auto" / "start"; the sender reads an older one the same way): the class
// before is given the default template of its own commit, so the side by side compares the senders, not the templates.
$default_before = null;
if ($old_src !== null) {
	$o = (string) shell_exec('git -C ' . escapeshellarg($root) . ' show 54b32bb1:includes/class-Emsfb.php 2>/dev/null');
	preg_match('/    public static function normalize_email_template_quotes_efb\(\$html\) \{.*?\n    \}\n/s', $o, $b1);
	preg_match('/    public static function get_default_email_template_efb\(\) \{.*?\n    \}\n/s', $o, $b2);
	if (!empty($b1[0]) && !empty($b2[0])) {
		eval('class F081_DefaultBefore { ' . $b1[0] . $b2[0] . ' }');
		$default_before = F081_DefaultBefore::get_default_email_template_efb();
	}
}
foreach (array(null, $ctx) as $round => $c) {
	\Emsfb\Smart_Tags::$mail_ctx = $c;
	foreach ($cases as $label => $k) {
		$new = render_tpl('EmsfbEmailHandler', $k[0], $k[1], $k[2], '<h3>Msg {site:name} shortcode_title {field:name1}</h3>', $k[3]);
		// QA g1-5 adds dir="auto" to the title and text blocks on purpose (mixed RTL text); the rest stays byte for byte.
		$new = str_replace(array('<h1 dir="auto" ', '<p dir="auto" '), array('<h1 ', '<p '), $new);
		$tag = $label . ($round ? ' (an entry being sent)' : ' (no entry)');
		t('byte-identical: ' . $tag . ' (sha256 of before)', is_array($golden) && isset($golden[$label]) && hash('sha256', $new) === $golden[$label], array(hash('sha256', $new), substr($new, 0, 300)));
		$tpl_before = ($k[0] === $default && $default_before !== null) ? $default_before : $k[0];
		if ($old_src !== null) t('byte-identical: ' . $tag . ' (the class before, side by side)', $new === render_tpl('EmsfbEmailHandlerBefore', $tpl_before, $k[1], null, '<h3>Msg {site:name} shortcode_title {field:name1}</h3>', $k[3]));
	}
}
if ($old_src === null) echo "[SKIP] commit 54b32bb1 not in this checkout: compared with the golden hashes only\n";
if (getenv('EFB_F081_WRITE_GOLDEN') && $old_src !== null) {
	$g = array(); \Emsfb\Smart_Tags::$mail_ctx = null;
	foreach ($cases as $label => $k) $g[$label] = hash('sha256', render_tpl('EmsfbEmailHandlerBefore', $k[0], $k[1], null, '<h3>Msg {site:name} shortcode_title {field:name1}</h3>', $k[3]));
	@mkdir(__DIR__ . '/fixtures');
	file_put_contents(__DIR__ . '/fixtures/f08-global-email-template-golden.json', json_encode($g, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
	echo "golden written\n";
}

/* ------------------------------------------------------------------ tags in a hand-written template */
\Emsfb\Smart_Tags::$mail_ctx = $ctx;
$tpl = '<html><head><style>body { margin:0 }</style></head><body><h1>shortcode_title</h1>'
	. '<p id="a">Hi {field:name1|friend}, {field:color} on {site:name}: {entry:track}</p>'
	. '<p id="b">ip={ip|-} cookie={cookie:campaign|-} mail={user:email|-}</p>'
	. '<p id="c">{field:empty1|nothing} {field:missing|<b>fb</b>} {get:q} {date:Y@efb@m@efb@d}</p>'
	. '<p id="d">{name1} {nofield}</p>'
	. '<a id="e" href="https://site.test/r?n={field:name1}&q={get:q}">r</a><a id="f" href=\'{get:next}\'>n</a><img id="g" src="{efb_plugin_url}x.png">'
	. '<div>shortcode_message</div><p id="h">{get:sc|shortcode_message}</p></body></html>';
$out = render_tpl('EmsfbEmailHandler', $tpl, 'newMessage', 0, '<h3>Visitor typed {site:name} {ip}</h3>');
$p = function ($id) use (&$out) { return preg_match('/<p id="' . $id . '">(.*?)<\/p>/s', $out, $m) ? $m[1] : null; };
t('answers, choice labels, the site and the confirmation code, escaped for HTML', $p('a') === 'Hi &lt;img src=x onerror=alert(1)&gt;, Red on My Site: TRK42', $p('a'));
t('the owner\'s copy may use ip and cookie, and user tags', $p('b') === 'ip=203.0.113.9 cookie=spring mail=ana@example.test', $p('b'));
t('fallbacks (an empty answer, a field the form does not have), escaped; get; a {date:…} stored with @efb@ for "/"', $p('c') === 'nothing &lt;b&gt;fb&lt;/b&gt; a&amp;b #c=d 2026/01/01', $p('c'));
t('the old {name} token of a field of the form; a {name} that is not a field stays as written', $p('d') === '&lt;img src=x onerror=alert(1)&gt; {nofield}', $p('d'));
t('in an href the values are rawurlencoded (the attribute cannot be broken, the query stays one value)', strpos($out, '<a id="e" href="https://site.test/r?n=%3Cimg%20src%3Dx%20onerror%3Dalert%281%29%3E&q=a%26b%20%23c%3Dd">') !== false, substr($out, strpos($out, 'id="e"') - 3, 160));
t('a visitor\'s address cannot become the link (no scheme or host from a tag)', strpos($out, "href='https%3A%2F%2Fevil.test%2F'") !== false);
t('{efb_plugin_url} is still the plugin\'s address; CSS braces untouched', strpos($out, 'src="' . EMSFB_PLUGIN_URL . 'x.png"') !== false && strpos($out, 'body { margin:0 }') !== false);
t('a tag a visitor typed in an answer (the message) is never resolved', strpos($out, '<h3>Visitor typed {site:name} {ip}</h3>') !== false);
t('a value is never read as a shortcode (one pass)', $p('h') === 'shortcode_message', $p('h'));
$vis = render_tpl('EmsfbEmailHandler', $tpl, 'notiToUserFormFilled', 1);
$pv = preg_match('/<p id="b">(.*?)<\/p>/s', $vis, $mm) ? $mm[1] : null;
t('the visitor\'s copy never shows ip or cookie (their fallbacks)', $pv === 'ip=- cookie=- mail=ana@example.test', $pv);
$single = render_tpl('EmsfbEmailHandler', $tpl, 'notiToUserFormFilled', null);
t('a single e-mail (no pair) of a visitor\'s state is a visitor copy; of newMessage an owner copy', strpos($single, 'ip=- cookie=-') !== false && strpos(render_tpl('EmsfbEmailHandler', $tpl, 'newMessage', null), 'ip=203.0.113.9') !== false);

\Emsfb\Smart_Tags::$mail_ctx = null;
$none = render_tpl('EmsfbEmailHandler', '<body><p id="n">{site:name} {field:name1|you} {entry:track|-} {ip|?} {name1}</p>shortcode_message</body>', 'testMailServer', null);
t('an e-mail of no entry: the site, fallbacks, never a raw tag; an old {name} token stays', preg_match('/<p id="n">My Site you - \? \{name1\}<\/p>/', $none) === 1, $none);

/* ------------------------------------------------------------------ tags in a designer (EFBDATA) template */
\Emsfb\Smart_Tags::$mail_ctx = $ctx;
$b2 = array('blocks' => array(
	array('type' => 'title', 'data' => array('text' => 'Order {entry:track}')),
	array('type' => 'text', 'data' => array('text' => '<b>{field:name1|x}</b> chose {field:color.value}')),
	array('type' => 'message', 'data' => array()),
	array('type' => 'button', 'data' => array('text' => 'See {field:plan}', 'url' => 'https://site.test/o?p={field:plan}&n={get:next}')),
	array('type' => 'htmlBlock', 'data' => array('html' => '<a href="https://site.test/h?q={get:q}">{get:q}</a>')),
	array('type' => 'footer', 'data' => array('text' => '{site:name} {ip|-}')),
), 'globalSettings' => array());
$d2 = '<div class="efb-email-container"></div>' . "\n<!-- EFBDATA:" . rawurlencode(json_encode($blocks = $b2)) . ' -->';
$o2 = render_tpl('EmsfbEmailHandler', $d2, 'notiToUserFormFilled', 1, '<h3>typed {field:name1}</h3>');
t('designer: title and text blocks resolved and escaped', strpos($o2, 'Order TRK42') !== false && strpos($o2, '<b>&lt;img src=x onerror=alert(1)&gt;</b> chose r') !== false);
t('designer: the button text escaped, its link with rawurlencoded values', strpos($o2, 'See Pro &amp; Co') !== false && strpos($o2, 'https://site.test/o?p=Pro%20%26%20Co&n=https%3A%2F%2Fevil.test%2F') !== false, substr($o2, strpos($o2, 'site.test/o?') - 10, 120));
t('designer: an HTML block\'s link rawurlencoded, its text escaped', strpos($o2, '<a href="https://site.test/h?q=a%26b%20%23c%3Dd">a&amp;b #c=d</a>') !== false);
t('designer: the visitor\'s copy without ip; the message as typed', strpos($o2, 'My Site -') !== false && strpos($o2, '<h3>typed {field:name1}</h3>') !== false);

/* ------------------------------------------------------------------ wiring */
$h_src = (string) file_get_contents($root . '/includes/class-email-handler.php');
$pub = (string) file_get_contents($root . '/includes/class-Emsfb-public.php');
t('the pair of copies: the owner\'s is email_admin, the visitor\'s email_visitor', strpos($h_src, "\$this->st_where_efb = 0 === \$i ? 'email_admin' : 'email_visitor';") !== false);
t('the submission gives the e-mails its entry and takes it back after the send', (bool) preg_match('/Smart_Tags::\$mail_ctx = \$this->smart_ctx_efb;\n    \$check = \$this->efbFunction->send_email_state_new\(.*?\);\n    if \(\$st_on_efb\) \\\\Emsfb\\\\Smart_Tags::\$mail_ctx = null;/s', $pub));
\Emsfb\Smart_Tags::$mail_ctx = null;

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
