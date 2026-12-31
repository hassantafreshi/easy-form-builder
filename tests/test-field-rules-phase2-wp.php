<?php
/**
 * F03 phase 2 on a real WordPress (the e2e site; tests/f11-http-lib.php), over HTTP as a browser:
 *
 *  1. unique_case "cs": Ali and ali are two values, Ali twice is refused; switched to "ci" (a save): the
 *     stored answers are hashed again and ALI is refused; "fold": علي and علی are one value.
 *  2. A unique e-mail answers "This email address has already been used.", the owner's msg_unique still wins.
 *  3. J4 deny_empty: only the untouched default (or spaces) is refused with PleaseFillForm or the owner's
 *     message, nothing stored; a real answer is saved; the same form without the switch saves the default.
 *  4. J3 name_attr: the page prints name="crm_mail" on the input; a submit whose row carries another name is
 *     stored under the field id and the field label (the mapping never uses the name attribute).
 *  5. J5 datalist and J1: the page has list= with the datalist and the typo hint's live region.
 *
 * Run (under the site's lock): source the e2e env; php tests/test-field-rules-phase2-wp.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$H->ctl('plan', '3');
$H->ctl('f11-mu');
$H->ctl('f12-setting', 'spam_min_time=0'); // the submits come at once: as spam (a fresh site waits) they would not count
$entries = function ($fid) use ($H) { return (array) $H->ctl('entries', (string) $fid); };
$form = function ($name, $fields, $row0 = '') use ($H) { return $H->ctl('f03-form', $name, json_encode($fields), $row0); };
$sub = function ($F, $key, $v, $extra = array()) use ($H) {
	return EfbF11Http::answer($H->submit($F['form_id'], array(array_merge(array('id_' => $F['ids'][$key], 'name' => $key, 'type' => $extra['type'] ?? 'text', 'value' => $v), $extra))));
};

/* 1 unique_case */
$F = $form('P2 unique cs', array(array('key' => 'code', 'type' => 'text', 'name' => 'Code', 'required' => 1, 'unique' => '1', 'unique_case' => 'cs')));
$fid = $F['form_id'];
$H->ctl('f03-uniq', (string) $fid, 'reset');
t('1 cs: Ali saved, ali saved (two values)', array($sub($F, 'code', 'Ali')['success'] ?? null, $sub($F, 'code', 'ali')['success'] ?? null), array(true, true));
$a = $sub($F, 'code', 'Ali');
t('1 cs: Ali again refused efb_field_unique at the field', array($a['code'] ?? '', $a['field_id'] ?? ''), array('efb_field_unique', $F['ids']['code']));
$s = $H->ctl('f03-field', (string) $fid, $F['ids']['code'], 'unique_case=ci');
t('1 switched to ci: the backfill state has the plain id and is done', array($s['backfill']['fields'] ?? null, $s['backfill']['done'] ?? null), array(array($F['ids']['code']), true));
t('1 ci: ALI refused, Bob saved', array($sub($F, 'code', 'ALI')['code'] ?? '', $sub($F, 'code', 'Bob')['success'] ?? null), array('efb_field_unique', true));
$H->ctl('f03-field', (string) $fid, $F['ids']['code'], 'unique_case=fold');
t('1 fold: علی saved, then علي (Arabic yeh) refused', array($sub($F, 'code', 'علی')['success'] ?? null, $sub($F, 'code', 'علي')['code'] ?? ''), array(true, 'efb_field_unique'));
t('1 nothing stored for refusals', count($entries($fid)), 4);

/* 2 e-mail sentence */
$E = $form('P2 unique email', array(array('key' => 'mail', 'type' => 'email', 'name' => 'Email', 'unique' => '1')));
$H->ctl('f03-uniq', (string) $E['form_id'], 'reset');
$sub($E, 'mail', 'p2@example.test', array('type' => 'email'));
$a = $sub($E, 'mail', 'P2@Example.test', array('type' => 'email'));
t('2 a unique e-mail: the e-mail sentence', $a['m'] ?? '', 'This email address has already been used.');
// a site language that has not translated the e-mail sentence yet: its general sentence, never English beside it
$H->ctl('locale', 'fa_IR');
try {
	$a = $sub($E, 'mail', 'p2@example.test', array('type' => 'email'));
} finally { $H->ctl('locale', ''); }
t('2 fa_IR without the e-mail sentence translated: the general sentence of that language', $a['m'] ?? '', 'This value has already been used.');
$H->ctl('f03-field', (string) $E['form_id'], $E['ids']['mail'], 'msg_unique=' . rawurlencode('You are already on the list.'));
t('2 the owner\'s message wins', $sub($E, 'mail', 'p2@example.test', array('type' => 'email'))['m'] ?? '', 'You are already on the list.');

/* 3 J4 */
$J = $form('P2 deny empty', array(array('key' => 'who', 'type' => 'text', 'name' => 'Who', 'value' => 'Guest'), array('key' => 'note', 'type' => 'text', 'name' => 'Note')), 'deny_empty=1');
$a = $sub($J, 'who', 'Guest');
t('3 only the untouched default: refused with PleaseFillForm', array($a['success'] ?? null, $a['m'] ?? ''), array(false, 'Please complete the form.'));
$a = EfbF11Http::answer($H->submit($J['form_id'], array(array('id_' => $J['ids']['who'], 'name' => 'Who', 'type' => 'text', 'value' => 'Guest'), array('id_' => $J['ids']['note'], 'name' => 'Note', 'type' => 'text', 'value' => '   '))));
t('3 the default and spaces: refused', $a['success'] ?? null, false);
$H->ctl('f11-set', (string) $J['form_id'], 'deny_empty_msg=' . rawurlencode('Tell us <b>something</b> first.'));
t('3 the owner\'s message (tags are never stored)', $sub($J, 'who', 'Guest')['m'] ?? '', 'Tell us something first.');
t('3 nothing stored', count($entries($J['form_id'])), 0);
t('3 a real answer is saved', $sub($J, 'note', 'Hello')['success'] ?? null, true);
$H->ctl('f11-set', (string) $J['form_id'], 'deny_empty=0');
t('3 without the switch the default alone is saved (as before)', $sub($J, 'who', 'Guest')['success'] ?? null, true);

/* 4 J3 */
$N = $form('P2 name attr', array(array('key' => 'mail', 'type' => 'email', 'name' => 'Email', 'name_attr' => 'crm_mail', 'email_suggest' => '1', 'datalist' => "a@example.test\nb@example.test"), array('key' => 'city', 'type' => 'text', 'name' => 'City', 'datalist' => "Tehran\nShiraz")));
$html = $H->http('GET', $H->page($N['form_id']))['body'];
t('4 the page prints the name attribute on the e-mail input', (bool) preg_match('/<input [^>]*id="' . $N['ids']['mail'] . '_"[^>]* name="crm_mail"/', $html), true);
$a = EfbF11Http::answer($H->submit($N['form_id'], array(array('id_' => $N['ids']['mail'], 'name' => 'crm_mail', 'type' => 'email', 'value' => 'x@example.test'))));
$e = $entries($N['form_id']);
$row = isset($e[0]['content'][0]) ? $e[0]['content'][0] : array();
t('4 stored under the field id and the field label', array($a['success'] ?? null, $row['id_'] ?? '', $row['name'] ?? '', $row['value'] ?? ''), array(true, $N['ids']['mail'], 'Email', 'x@example.test'));

/* 5 J5, J1 */
t('5 datalist on the city input with its options', (bool) (preg_match('/<input [^>]*id="' . $N['ids']['city'] . '_"[^>]* list="' . $N['ids']['city'] . '_-dl"/', $html) && strpos($html, '<datalist id="' . $N['ids']['city'] . '_-dl"><option value="Tehran"></option><option value="Shiraz"></option></datalist>') !== false), true);
t('5 the typo hint region and the field-rule script are on the page', array(strpos($html, 'id="' . $N['ids']['mail'] . '_-suggest" aria-live="polite"') !== false, strpos($html, 'field-rules-efb.js') !== false), array(true, true));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
