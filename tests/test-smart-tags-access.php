<?php
/**
 * F08 / F22 (phase 2): the e-mail smart tags of the Access List, {access_id} and {access_name}, through the tag
 * registry (Smart_Tags::registry(), filter efb_smart_tags_registry):
 *  - {access_id} is the identity that opened the form (the entry's access_id row, never a password); {access_name}
 *    the list row's display name, empty when the row has none; {access_name|fallback};
 *  - in the form's e-mails and the global e-mail template (admin and visitor); not in a thank-you message, a hidden
 *    field, a label or a redirect (the fallback there);
 *  - they win over a legacy {field_id} token and are not "unknown" to the SitePilot validator;
 *  - the registry takes more tags ({name:arg|fallback}); a bad name is refused;
 *  - class-Emsfb-public.php puts the entry's access rows in the e-mail context (Smart_Tags::entry_of()).
 *
 * Run: php tests/test-smart-tags-access.php
 */
if (PHP_SAPI !== 'cli') exit(2);
define('ABSPATH', __DIR__ . '/');
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
function get_bloginfo() { return 'Site'; }
function home_url($p = '') { return 'https://site.test' . $p; }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
// What an add-on would register (P2-VERIFY-ADDR's {name:…} shape), and a name the registry refuses.
function apply_filters($h, $v) {
	if ($h === 'efb_smart_tags_registry') {
		$v['tname'] = array('places' => array('email_admin'), 'value' => function ($arg, $ctx) { return $arg === 'first' ? 'Sara' : null; });
		$v['Bad-Name'] = array('places' => array('email_admin'), 'value' => function () { return 'x'; });
		$v['user'] = array('places' => array('email_admin'), 'value' => function () { return 'hijack'; });
	}
	return $v;
}
require __DIR__ . '/../includes/class-Emsfb-smart-tags.php';
$pass = 0; $fail = 0;
function t($label, $got, $want) { global $pass, $fail; $ok = $got === $want; $ok ? $pass++ : $fail++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . ($ok ? '' : "\n  got:  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n  want: " . json_encode($want, JSON_UNESCAPED_UNICODE)) . "\n"; }
$S = '\\Emsfb\\Smart_Tags';

$rows = array(
	array('id_' => 'k1', 'type' => 'text', 'name' => 'Name', 'value' => 'Ali'),
	array('id_' => 'pw', 'type' => 'password', 'name' => 'Password', 'value' => 'secret-123'),
	array('id_' => 'access_id', 'type' => 'text', 'name' => 'Access ID', 'value' => 'EMP-0042'),
	array('id_' => 'access_name', 'type' => 'text', 'name' => 'Name on the list', 'value' => 'Sara <b>Ahmadi</b>'),
);
$entry = method_exists($S, 'entry_of') ? $S::entry_of($rows, 'TRK123') : array('track' => 'TRK123');
t('the e-mail context\'s entry: the confirmation code and the access rows, nothing else (no password)', $entry, array('track' => 'TRK123', 'access_id' => 'EMP-0042', 'access_name' => 'Sara <b>Ahmadi</b>'));
$ctx = array('fields' => array('k1' => array('type' => 'text')), 'values' => array('k1' => 'Ali'), 'entry' => $entry, 'site' => array('name' => 'Site', 'url' => 'https://site.test'));
$tag = $S::tags('{access_id}');
t('{access_id} is a tag of its own, not a legacy field token', isset($tag[0]) ? array($tag[0]['ns'], $tag[0]['legacy']) : null, array('access_id', false));
t('admin e-mail: {access_id} and {access_name} (escaped in HTML)', $S::resolve('<p>{access_id} / {access_name}</p>', $ctx, 'html', 'email_admin', array('raw_static' => true)), '<p>EMP-0042 / Sara &lt;b&gt;Ahmadi&lt;/b&gt;</p>');
t('visitor e-mail: the same', $S::resolve('ID {access_id}', $ctx, 'text', 'email_visitor'), 'ID EMP-0042');
t('subject: one line', $S::resolve('Entry of {access_id}', $ctx, 'subject', 'email_admin'), 'Entry of EMP-0042');
$noacl = $ctx; $noacl['entry'] = $S::entry_of(array($rows[0]), 'T2');
t('a form without an access list: both are empty, a fallback is used', array($S::resolve('[{access_id}][{access_name}]', $noacl, 'text', 'email_admin'), $S::resolve('{access_name|Guest}', $noacl, 'text', 'email_admin')), array('[][]', 'Guest'));
$noname = $ctx; unset($noname['entry']['access_name']);
t('a list row without a display name: {access_name} is empty', $S::resolve('Hi {access_name}!', $noname, 'text', 'email_visitor'), 'Hi !');
foreach (array('message', 'hidden', 'label', 'redirect', 'placeholder') as $w) t("not in \"{$w}\" (the fallback)", $S::resolve('{access_id|-}', $ctx, 'text', $w), '-');
t('a field whose id is access_id does not change {access_id} (the tag wins)', $S::resolve('{access_id}', $ctx + array('fields' => array('access_id' => array('type' => 'text'))), 'text', 'email_admin'), 'EMP-0042');
$S::$mail_ctx = $ctx;
$maps = $S::mail_template_maps('<a href="https://x.test/?id={access_id}">{access_name}</a>', 'email_admin');
$S::$mail_ctx = null;
t('the global e-mail template: the HTML and the link values', array($maps[0]['{access_name}'] ?? null, $maps[1]['{access_id}'] ?? null), array('Sara &lt;b&gt;Ahmadi&lt;/b&gt;', 'EMP-0042'));
$v = $S::validate_rows(array(array('formName' => 'x'), array('id_' => 'h', 'type' => 'text', 'message' => '{tname:first} {nosuch:x}')));
t('the validator knows a registered tag with an argument; an unknown namespace is still refused', array_column($v['errors'], 'tag'), array('{nosuch:x}'));
t('the registry takes a tag with an argument and a fallback ({tname:first}, {tname:last|none})', array($S::resolve('{tname:first}', $ctx, 'text', 'email_admin'), $S::resolve('{tname:last|none}', $ctx, 'text', 'email_admin'), $S::resolve('{tname:first|-}', $ctx, 'text', 'email_visitor')), array('Sara', 'none', '-'));
$reg = $S::registry();
t('the registry refuses a bad name and a core namespace (user)', array(isset($reg['Bad-Name']), isset($reg['user']), $S::resolve('{user:id|0}', $ctx, 'text', 'email_admin')), array(false, false, '0'));
$pub = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('class-Emsfb-public.php gives the e-mails the entry\'s access rows (Smart_Tags::entry_of())', strpos($pub, "\$this->smart_ctx_efb['entry'] = \\Emsfb\\Smart_Tags::entry_of(\$validated_items, \$track);") !== false, true);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
