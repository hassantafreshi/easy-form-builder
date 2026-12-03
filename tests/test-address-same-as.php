<?php
/**
 * F17 phase 2 (P2-3): "Same as previous address" — core's contract (addr_copy_from, efb_addr_prepare_form,
 * efb_addr_finish_rows, the na_same_src mark in check_row) and the Address & Postal add-on's Address_Same
 * (vendor/address/class-Emsfb-address-same.php), on the server:
 *  - pairs(): only a target whose source is an address group above it, with the same scheme, neither in a repeater;
 *  - prepare: only a ticked pair the stored form holds (na_same[T] === addr_copy_from): T's parts not required and
 *    marked; a forged pair, another scheme, a repeater, a group below: nothing changes;
 *  - check_row(): what the browser sent for a marked part is not read (a forged, invalid value does not fail);
 *  - finish: T's rows are the source's checked rows (ids and labels of T), the first with same_as; the display line
 *    of T is built from them; a hidden (absent) or empty source → na_same_empty on T's first part;
 *  - the box on the page: first in the fieldset, a real label "Same as <bdi>heading</bdi>", 44 px, its hint;
 *    nothing below Free Plus or for a pair the form does not hold;
 *  - without the add-on (no filter) a form with addr_copy_from is checked as before;
 *  - core's key: sanitize_key('addr_copy_from') keeps an id only; the builder JS offers only earlier groups of the
 *    same scheme outside repeaters (efbNaSameSources, read through node).
 *
 * Run: php tests/test-address-same-as.php
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['F'] = array(); $GLOBALS['PLAN'] = true;
function apply_filters($h, $v) { $a = func_get_args(); if (isset($GLOBALS['F'][$h])) foreach ($GLOBALS['F'][$h] as $cb) $a[1] = call_user_func_array($cb, array_slice($a, 1)); return $a[1]; }
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['F'][$h][] = $cb; return true; }
function add_action() { return true; }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function determine_locale() { return 'en_US'; }
function efb_plan_at_least_efb($p) { return $GLOBALS['PLAN']; }
function emsfb_json_normalize_efb($s) { return stripslashes((string) $s); }
class WP_Error { private $c; private $m; private $d; public function __construct($c = '', $m = '', $d = null) { $this->c = $c; $this->m = $m; $this->d = $d; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } public function get_error_data() { return $this->d; } }
class EfbSaDb { public $prefix = 'wp_'; public $forms = array(); public function prepare($q, $id) { return (int) $id; } public function get_var($id) { return $this->forms[$id] ?? null; } }
$GLOBALS['wpdb'] = new EfbSaDb();
require __DIR__ . '/../includes/class-Emsfb-address-schemes.php';
use Emsfb\Address_Schemes as A;

$pass = 0; $fail = 0;
function t($name, $got, $want) { global $pass, $fail; $ok = $got === $want; $ok ? $pass++ : $fail++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($ok ? '' : "\n  got:  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n  want: " . json_encode($want, JSON_UNESCAPED_UNICODE)) . "\n"; }

// Two Iranian addresses (billing b*, shipping s*), a Saudi one (k*), a repeater with an address inside (r*).
$part = function ($id, $grp, $p, $type = 'address_line', $extra = array()) { return array_merge(array('id_' => $id, 'type' => $type, 'name' => ucfirst($p) . ' ' . $grp, 'cmp_grp' => $grp, 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_part' => $p, 'required' => 1, 'step' => 1), $extra); };
$fields = array(
	array('type' => 'form'),
	array('id_' => 'h1', 'type' => 'heading', 'value' => '<b>Billing address</b>'),
	$part('b1', 'b1', 'street'), $part('b2', 'b1', 'plaque'), $part('b3', 'b1', 'postal', 'postalcode'),
	array('id_' => 'h2', 'type' => 'heading', 'value' => 'Shipping address'),
	$part('s1', 's1', 'street', 'address_line', array('addr_copy_from' => 'b1')), $part('s2', 's1', 'plaque'), $part('s3', 's1', 'postal', 'postalcode'),
	$part('k1', 'k1', 'street', 'address_line', array('addr_scheme' => 'sa', 'addr_copy_from' => 'b1', 'required' => 0)),
	array('id_' => 'rp', 'type' => 'repeater'),
	$part('r1', 'r1', 'street', 'address_line', array('group' => 'rp', 'addr_copy_from' => 'b1', 'required' => 0)),
	$part('x1', 'x1', 'street', 'address_line', array('addr_copy_from' => 'r1', 'required' => 0)),
	$part('u1', 'u1', 'street', 'address_line', array('addr_copy_from' => 'z9', 'required' => 0)),
);
$sent = array(
	array('id_' => 'b1', 'value' => 'Valiasr St'), array('id_' => 'b2', 'value' => '12'), array('id_' => 'b3', 'value' => '1234567890'),
	array('id_' => 's1', 'value' => '<forged>'), array('id_' => 's2', 'value' => 'abc'), array('id_' => 's3', 'value' => '1'),
);
$lan = array();
/** The field loop of the submit, as far as F17 goes: each part's check_row, then finish_rows. */
$run = function ($fields, $sent) use ($lan) {
	$rows = array(); $err = null;
	foreach ($fields as $i => $f) {
		if ($i < 1 || empty($f['cmp_grp'])) continue;
		$item = null;
		foreach ($sent as $s) if ($s['id_'] === $f['id_']) $item = $s;
		if ($item === null) { if (!empty($f['required'])) $err = $err ?: 'required:' . $f['id_']; continue; }
		$r = A::check_row($f, $item, $fields, $lan);
		if (!$r['ok']) { $err = $err ?: 'row:' . $f['id_'] . ':' . $r['code']; continue; }
		$rows[] = $r['item'];
	}
	if ($err) return array('err' => $err);
	$fin = A::finish_rows($fields, $rows, $lan, 'en_US');
	return $fin['ok'] ? array('rows' => $fin['rows']) : array('err' => $fin['code'] . '@' . $fin['field_id'], 'm' => $fin['m']);
};

/* ---- without the add-on: no filter, a form with addr_copy_from is checked as before ---- */
t('core: sanitize_key addr_copy_from keeps a group id only', array(A::sanitize_key('addr_copy_from', 'b1'), A::sanitize_key('addr_copy_from', 'b 1"'), A::sanitize_key('addr_copy_from', array('b1'))), array('b1', '', ''));
t('core: addr_copy_from is a group key', in_array('addr_copy_from', A::KEYS, true), true);
$req = array('na_same' => array('s1' => 'b1'));
$f0 = A::prepare_form($fields, $sent, $req);
t('without the add-on: prepare_form changes nothing (na_same is not read by core)', $f0 === $fields, true);
t('without the add-on: the forged shipping values are refused as before', $run($f0, $sent)['err'] ?? null, 'row:s2:na_format');

/* ---- the add-on ---- */
$dir = __DIR__ . '/../vendor/address';
if (!is_readable($dir . '/class-Emsfb-address-same.php')) { echo "[SKIP] the Address & Postal add-on is not in vendor/address\n\nRESULTS: {$pass} passed, {$fail} failed\n"; exit($fail ? 1 : 0); }
require $dir . '/class-Emsfb-address-same.php';
use Emsfb\Address_Same as S;
S::register();

t('pairs(): shipping ← billing only (another scheme, a repeater, a source in a repeater, an unknown group: none)', S::pairs($fields), array('s1' => 'b1'));
$below = $fields; $below[2]['addr_copy_from'] = 's1';
t('pairs(): a source below the target is not a pair', isset(S::pairs($below)['b1']), false);

$f1 = A::prepare_form($fields, $sent, $req);
$marked = array(); foreach ($f1 as $f) if (!empty($f['na_same_src'])) $marked[$f['id_']] = array($f['na_same_src'], $f['required']);
t('prepare: the ticked pair\'s parts are not required and marked with the source', $marked, array('s1' => array('b1', 0), 's2' => array('b1', 0), 's3' => array('b1', 0)));
t('prepare: a forged pair (shipping ← a Saudi group), a repeater, an unknown group: nothing marked', A::prepare_form($fields, $sent, array('na_same' => array('s1' => 'k1', 'r1' => 'b1', 'k1' => 'b1', 'u1' => 'z9'))) === $fields, true);
t('prepare: na_same not an object, or not ticked: nothing', array(A::prepare_form($fields, $sent, array('na_same' => 'b1')) === $fields, A::prepare_form($fields, $sent, array()) === $fields), array(true, true));

$out = $run($f1, $sent);
$ship = array(); $same = null; $full = null;
foreach ($out['rows'] ?? array() as $r) if (($r['grp'] ?? '') === 's1') { $ship[$r['id_']] = $r['value']; if (isset($r['same_as'])) $same = array($r['id_'], $r['same_as']); if (isset($r['na_full'])) $full = $r['na_full']; }
t('the forged shipping values are not read: the entry is accepted', isset($out['err']) ? $out['err'] : 'ok', 'ok');
t('finish: the shipping rows are the billing values under the shipping ids', $ship, array('s1' => 'Valiasr St', 's2' => '12', 's3' => '1234567890'));
t('finish: the first shipping row says same_as billing', $same, array('s1', 'b1'));
t('finish: the shipping display line is built from the copied parts', $full !== null && strpos($full, 'Valiasr St') !== false && strpos($full, '1234567890') !== false, true);
$names = array(); foreach ($out['rows'] ?? array() as $r) if (($r['grp'] ?? '') === 's1') $names[] = $r['name'] ?? '';
t('finish: the rows keep the shipping labels', $names, array('Street s1', 'Plaque s1', 'Postal s1'));
$order = array_map(function ($r) { return $r['id_']; }, $out['rows'] ?? array());
t('finish: the rows stay in the form\'s order', $order, array('b1', 'b2', 'b3', 's1', 's2', 's3'));

// The source hidden by conditional logic (its rows are not sent / ignored) or left empty.
$hidden = array(array('id_' => 's1', 'value' => 'x'));
$f2 = $fields; foreach ($f2 as $i => $f) if (($f['cmp_grp'] ?? '') === 'b1') $f2[$i]['required'] = 0;
$out = $run(A::prepare_form($f2, $hidden, $req), $hidden);
t('a hidden or empty source: na_same_empty on the shipping group\'s first part', $out['err'] ?? null, 'na_same_empty@s1');
t('… with the add-on\'s sentence', strpos($out['m'] ?? '', 'There is no address to copy') === 0, true);
// Review 2 S16: conditional logic hid the target group too (core passes the hidden ids as $ignored): no error.
$prep = A::prepare_form($f2, $hidden, $req);
$fin = A::finish_rows($prep, array(), $lan, 'en_US', array('s1' => true, 's2' => true, 's3' => true));
t('S16: the target hidden by conditional logic is left alone: no na_same_empty', array($fin['ok'] ?? null, (string) ($fin['code'] ?? '')), array(true, ''));
$fin = A::finish_rows($prep, array(), $lan, 'en_US', array('s1' => true));
t('S16: only part of the target hidden: the error stays', $fin['code'] ?? null, 'na_same_empty');
$fin = A::finish_rows($prep, array(), $lan, 'en_US');
t('S16: nothing hidden (an older core): the error stays', $fin['code'] ?? null, 'na_same_empty');

/* ---- the box on the page ---- */
$GLOBALS['wpdb']->forms[7] = addslashes(json_encode($fields));
$h = S::group_extra('', $fields[6], 7, array());
t('the box: first in the fieldset, a real label "Same as <bdi>heading</bdi>", the hint tied to it', strpos($h, '<div class="efb efb-addr-same') === 0 && strpos($h, 'data-grp="s1" data-src="b1"') !== false && strpos($h, '<label class="efb form-check-label" for="efb-same-s1"') !== false && strpos($h, 'Same as <bdi>Billing address</bdi>') !== false && strpos($h, 'aria-describedby="efb-same-s1-h"') !== false && strpos($h, 'id="efb-same-s1-h"') !== false, true);
t('… 44 px, unticked by default', strpos($h, 'min-height:44px') !== false && strpos($h, 'checked') === false, true);
t('… before what another add-on adds (the search block)', strpos(S::group_extra('<div class="efb efb-addr-lookup"></div>', $fields[6], 7, array()), '<div class="efb efb-addr-same') === 0, true);
t('no box for a pair the form does not hold (another scheme, a repeater)', array(S::group_extra('', $fields[9], 7, array()), S::group_extra('', $fields[11], 7, array())), array('', ''));
$nohead = $fields; $nohead[1] = array('id_' => 'p1', 'type' => 'text');
t('no heading above the source: "the address above"', S::source_name($nohead, 'b1'), 'the address above');
$GLOBALS['PLAN'] = false;
t('below Free Plus: no box, prepare does nothing', array(S::group_extra('', $fields[6], 8, array()), A::prepare_form($fields, $sent, $req) === $fields), array('', true));
$GLOBALS['PLAN'] = true;
$cap = S::capabilities(A::capabilities(array('features' => array())));
t('registry: setting:addr_copy_from, Free Plus, AdnADR, the request key', array($cap['features']['setting:addr_copy_from']['package'] ?? '', $cap['features']['setting:addr_copy_from']['addon'] ?? '', $cap['features']['setting:addr_copy_from']['request_key'] ?? ''), array('free_plus', 'AdnADR', 'na_same {target group: source group}'));

/* ---- the builder offers only earlier groups of the same scheme, outside repeaters ---- */
$js = 'global.window = global; global.efb_var = {text: {}, name_address: {schemes: {}, name_formats: {}}}; const m = require(' . json_encode(realpath(__DIR__ . '/../includes/admin/assets/js/name-address-builder-efb.js')) . ');'
	. 'const rows = ' . json_encode($fields) . '; const at = (id) => rows.find((r) => r && r.id_ === id);'
	. 'console.log(JSON.stringify([m.efbNaSameSources(at("s1"), rows), m.efbNaSameSources(at("k1"), rows), m.efbNaSameSources(at("r1"), rows), m.efbNaSameSources(at("b1"), rows), m.efbNaClean("addr_copy_from", "b1"), m.efbNaClean("addr_copy_from", "<x>")]));';
$o = json_decode((string) shell_exec('node -e ' . escapeshellarg($js) . ' 2>&1'), true);
t('builder: shipping is offered billing (named by its heading); the Saudi group, the repeater\'s and the first group nothing', $o, array(array(array('grp' => 'b1', 'label' => 'Billing address')), array(), array(), array(), 'b1', ''));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
