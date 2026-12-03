<?php
/**
 * F17 phase 2 (P2-2): the smart tag {name:…} in the notification e-mails, registered through Smart_Tags::registry()
 * (filter efb_smart_tags_registry) with its data from efb_smart_tags_entry (the name groups only).
 *  - {name:<group>} the whole name in the format's order; {name:<group>:first|last|middle|prefix|father|family|full};
 *  - Japanese, Chinese, Korean, Hungarian, Vietnamese: the family name first in the whole name;
 *  - Arabic four-part names (first, father, grandfather, family) in their order;
 *  - an empty part, an unknown group or part → the tag's fallback; a group of another kind (address) → nothing;
 *  - e-mails only (admin and visitor, subject and text), not hidden fields, messages or redirects;
 *  - HTML-escaped in an HTML e-mail; the answer of a field whose id is "name" still fills an old {name} token;
 *  - the entry carries the name groups only (no other answer).
 *
 * Run: php tests/test-smart-tag-name.php
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['efb_filters'] = array();
$GLOBALS['tl_locale'] = 'en_US';
function apply_filters($h, $v) { $a = func_get_args(); if (isset($GLOBALS['efb_filters'][$h])) foreach ($GLOBALS['efb_filters'][$h] as $cb) $a[1] = call_user_func_array($cb, array_slice($a, 1)); return $a[1]; }
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['efb_filters'][$h][] = $cb; return true; }
function add_action() { return true; }
function did_action($h) { return 0; } // not cached: each check reads the filters again
function determine_locale() { return $GLOBALS['tl_locale']; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
require __DIR__ . '/../includes/class-Emsfb-smart-tags.php';
require __DIR__ . '/../includes/class-Emsfb-address-schemes.php';
use Emsfb\Smart_Tags as ST;
use Emsfb\Address_Schemes as A;

$pass = 0; $fail = 0;
function t($label, $got, $want) { global $pass, $fail; $ok = $got === $want; $ok ? $pass++ : $fail++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . ($ok ? '' : "\n  got:  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n  want: " . json_encode($want, JSON_UNESCAPED_UNICODE)) . "\n"; }

A::register();
$row = function ($id, $grp, $part, $value, $set = 'pfl', $cmp = 'name') { return array('id_' => $id, 'type' => $part === 'prefix' ? 'select' : 'text', 'name' => $part, 'value' => $value, 'grp' => $grp, 'part' => $part, 'cmp' => $cmp, 'sch' => $set); };
$rows = array(
	$row('g1', 'g1', 'prefix', 'Dr.'), $row('g1b', 'g1', 'first', 'Sara'), $row('g1c', 'g1', 'last', 'Ahmadi'),
	$row('a1', 'a1', 'first', 'محمد', 'ar4'), $row('a2', 'a1', 'father', 'علي', 'ar4'), $row('a3', 'a1', 'grandfather', 'حسن', 'ar4'), $row('a4', 'a1', 'family', 'العتيبي', 'ar4'),
	$row('h1', 'h1', 'first', 'Ali', 'fml'), $row('h2', 'h1', 'middle', '', 'fml'), $row('h3', 'h1', 'last', '<b>Rezaei</b>', 'fml'),
	$row('ad1', 'ad1', 'street', 'Valiasr St', 'ir', 'address'),
	array('id_' => 'pw', 'type' => 'password', 'name' => 'Password', 'value' => 'secret-1'),
);
$entry = ST::entry_of($rows, 'TRK1');
t('the entry carries the name groups only (no address, no password)', array(array_keys($entry['names']), strpos(json_encode($entry), 'secret') === false, strpos(json_encode($entry), 'Valiasr') === false), array(array('g1', 'a1', 'h1'), true, true));
$ctx = array('entry' => $entry, 'fields' => array(), 'values' => array());
$r = function ($tpl, $where = 'email_admin', $mode = 'text') use (&$ctx) { return ST::resolve($tpl, $ctx, $mode, $where); };

t('{name:g1}: the whole name in the format\'s order', $r('Hello {name:g1}'), 'Hello Dr. Sara Ahmadi');
t('{name:g1:first} / :last / :prefix', array($r('{name:g1:first}'), $r('{name:g1:last}'), $r('{name:g1:prefix}')), array('Sara', 'Ahmadi', 'Dr.'));
t('{name:g1:full} = the whole name', $r('{name:g1:full}'), 'Dr. Sara Ahmadi');
t('Arabic four parts in order', $r('{name:a1}'), 'محمد علي حسن العتيبي');
t('{name:a1:father} / :grandfather / :family', array($r('{name:a1:father}'), $r('{name:a1:grandfather}'), $r('{name:a1:family}')), array('علي', 'حسن', 'العتيبي'));
t('an empty part → the fallback', $r('{name:h1:middle|-}'), '-');
t('an empty middle is left out of the whole name', $r('{name:h1}'), 'Ali <b>Rezaei</b>');
t('HTML e-mail: the value is escaped', ST::resolve('<p>{name:h1}</p>', $ctx, 'html', 'email_admin', array('raw_static' => true)), '<p>Ali &lt;b&gt;Rezaei&lt;/b&gt;</p>');
t('an unknown group → the fallback', $r('{name:zz|Friend}'), 'Friend');
t('an unknown part → the fallback', $r('{name:g1:nickname|Friend}'), 'Friend');
t('an address group is not a name', $r('{name:ad1|-}'), '-');
t('the visitor e-mail and the subject', array($r('Dear {name:g1:first}', 'email_visitor'), $r('From {name:g1}', 'email_admin', 'subject')), array('Dear Sara', 'From Dr. Sara Ahmadi'));
t('not in a hidden field, a thanks message or a redirect', array(ST::allowed('hidden', 'name', 'g1'), ST::allowed('message', 'name', 'g1'), ST::allowed('redirect', 'name', 'g1')), array(false, false, false));
foreach (array('ja' => 'ja', 'zh_CN' => 'zh', 'ko_KR' => 'ko', 'hu_HU' => 'hu', 'vi' => 'vi') as $loc => $l) {
	$GLOBALS['tl_locale'] = $loc;
	t("$loc: the family name first", $r('{name:g1}'), 'Dr. Ahmadi Sara');
}
$GLOBALS['tl_locale'] = 'ja';
t('ja: one part is the part itself; a one-box name stays as it is', array($r('{name:g1:first}'), A::name_local(array('full' => '山田太郎'), 'full', 'ja')), array('Sara', '山田太郎'));
$GLOBALS['tl_locale'] = 'fa_IR';
t('fa_IR: the format\'s order', $r('{name:g1}'), 'Dr. Sara Ahmadi');
// A form with a field whose id is "name" (an old {name} token in its e-mail).
$old = array('entry' => ST::entry_of(array(), 'T'), 'fields' => array('name' => array('type' => 'text')), 'values' => array('name' => 'Reza'));
t('an old {name} field token still gives that field\'s answer', ST::resolve('Hi {name}', $old, 'text', 'email_admin'), 'Hi Reza');
t('a form without name groups: {name:x} gives its fallback', ST::resolve('{name:x|there}', $old, 'text', 'email_admin'), 'there');

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
