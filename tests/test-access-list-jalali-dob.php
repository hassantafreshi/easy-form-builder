<?php
/**
 * QA r6 G3-8 (Access List add-on): a date of birth written in the solar (Jalali) calendar.
 *  - a year 1200-1499 is a solar year: 1370/05/31 is 1991-08-22, in Persian or Latin digits, with / - . or a space,
 *    day first (31/05/1370) or as 8 digits (13700531, what a numeric keypad can type);
 *  - list cells and what the visitor types are both turned into the Gregorian date;
 *  - lists imported before (a solar cell kept as the literal 1370-05-31) still match, whatever the visitor types:
 *    the solar date, the Gregorian date or the date picker's value; nothing is rewritten;
 *  - on a Persian site the field is a text field (placeholder ۱۳۷۰/۰۵/۳۱, numeric keypad, autocomplete bday);
 *    elsewhere it stays the date picker;
 *  - core's lock screen prints the field's placeholder.
 *
 * Run: php tests/test-access-list-jalali-dob.php (EFB_ACL_DIR = the add-on folder, default vendor/access-list).
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
$dir = getenv('EFB_ACL_DIR') ?: __DIR__ . '/../vendor/access-list';
if (!is_readable($dir . '/class-acl-match.php')) { echo "[SKIP] the Access List add-on is not in vendor/access-list\n"; exit(0); }
require_once __DIR__ . '/../includes/class-Emsfb-calendar.php';
require_once $dir . '/class-acl-match.php';
use Emsfb\Acl_Match as M;

$pep = str_repeat('ab', 32);

/* solar → Gregorian (known pairs) */
$pairs = array('1370/05/31' => '1991-08-22', '1399/12/30' => '2021-03-20', '1403/01/01' => '2024-03-20', '1300/01/01' => '1921-03-21', '1357/11/22' => '1979-02-11', '1380/1/1' => '2001-03-21');
foreach ($pairs as $j => $g) t("solar {$j} → {$g}", M::dob($j), $g);
t('Persian digits', M::dob('۱۳۷۰/۰۵/۳۱'), '1991-08-22');
t('Arabic digits and dashes', M::dob('١٣٧٠-٠٥-٣١'), '1991-08-22');
t('day first (31/05/1370) and with spaces', array(M::dob('31/05/1370'), M::dob('۱۳۷۰ ۵ ۳۱')), array('1991-08-22', '1991-08-22'));
t('8 digits (numeric keypad): 13700531 and 19910822', array(M::dob('۱۳۷۰۰۵۳۱'), M::dob('19910822')), array('1991-08-22', '1991-08-22'));
t('not a solar date → empty (1370/07/31, 1401/12/30, 1370/13/01)', array(M::dob('1370/07/31'), M::dob('1401/12/30'), M::dob('1370/13/01')), array('', '', ''));
t('Gregorian dates unchanged', array(M::dob('1991-08-22'), M::dob('22/08/1991'), M::dob('2001-02-30')), array('1991-08-22', '1991-08-22', ''));
t('back from Gregorian: 1991-08-22 → 1370-05-31', M::solar('1991-08-22'), '1370-05-31');

/* new lists: a solar cell matches every way of writing the date */
$s = M::second_store('dob', '۱۳۷۰/۰۵/۳۱', $pep);
t('new list: solar cell kept as the Gregorian date (hash)', $s, 's:' . hash_hmac('sha256', 'second|1991-08-22', $pep));
t('new list: solar input, Gregorian input, date picker, day first', array(M::second_check('dob', $s, '1370/5/31', $pep), M::second_check('dob', $s, '1991-08-22', $pep), M::second_check('dob', $s, '22/08/1991', $pep), M::second_check('dob', $s, '31/05/1370', $pep)), array(true, true, true, true));
t('new list: another day does not match', array(M::second_check('dob', $s, '1370/05/30', $pep), M::second_check('dob', $s, '1991-08-23', $pep)), array(false, false));
$g = M::second_store('dob', '1991-08-22', $pep);
t('Gregorian cell: the visitor may type the solar date', array(M::second_check('dob', $g, '۱۳۷۰/۰۵/۳۱', $pep), M::second_check('dob', $g, '1991-08-22', $pep)), array(true, true));

/* lists imported before this change: kept as they are, still matched */
$old = 's:' . hash_hmac('sha256', 'second|1370-05-31', $pep);
t('old list (solar cell kept literally): solar input matches', M::second_check('dob', $old, '۱۳۷۰/۰۵/۳۱', $pep), true);
t('old list: the date picker / Gregorian input matches too', array(M::second_check('dob', $old, '1991-08-22', $pep), M::second_check('dob', $old, '22/08/1991', $pep)), array(true, true));
t('old list: another day does not match', array(M::second_check('dob', $old, '1370/05/30', $pep), M::second_check('dob', $old, '1991-08-21', $pep)), array(false, false));
$oldg = 's:' . hash_hmac('sha256', 'second|2001-02-03', $pep);
t('old Gregorian hash: unchanged behaviour', array(M::second_check('dob', $oldg, '2001-02-03', $pep), M::second_check('dob', $oldg, '03/02/2001', $pep), M::second_check('dob', $oldg, '2001-02-04', $pep)), array(true, true, false));
t('other second factors untouched', array(M::second_check('phone4', M::second_store('phone4', '0912 345 6789', $pep), '۶۷۸۹', $pep), M::second_check('col', M::second_store('col', 'Blue', $pep), 'blue', $pep)), array(true, true));

/* the field the visitor sees */
$fa = M::dob_field('fa_IR', 'Date of birth');
t('fa_IR: a text field, placeholder ۱۳۷۰/۰۵/۳۱, numeric keypad, bday', array($fa['type'], $fa['placeholder'] ?? '', $fa['inputmode'] ?? '', $fa['autocomplete']), array('text', '۱۳۷۰/۰۵/۳۱', 'numeric', 'bday'));
t('fa (no region) too', M::dob_field('fa', 'x')['type'], 'text');
$en = M::dob_field('en_US', 'Date of birth');
t('en_US and ar: the date picker', array($en['type'], M::dob_field('ar', 'x')['type'], isset($en['placeholder'])), array('date', 'date', false));
t('the label is kept', array($fa['label'], $fa['name']), array('Date of birth', 'second'));

/* core's lock screen prints the placeholder */
$fa_src = (string) file_get_contents(__DIR__ . '/../includes/class-Emsfb-form-access.php');
t('core lock screen prints a field placeholder', (bool) preg_match("/\\\$f\\['placeholder'\\]/", $fa_src), true);
$pv = (string) file_get_contents($dir . '/class-acl-provider.php');
t('the provider asks dob_field() for the date of birth', strpos($pv, 'Acl_Match::dob_field(') !== false, true);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
