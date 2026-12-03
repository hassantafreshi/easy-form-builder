<?php
/**
 * F22 (Access List add-on, AdnACL): the matching rules of vendor/access-list/class-acl-match.php, with no WordPress.
 *  - identifiers: Persian / Arabic digits, direction marks, case, e-mail, mobile (+E.164 with a default country
 *    code), national / member id, date of birth;
 *  - lookup key: HMAC with the pepper (another pepper, another key; the identifier is not in it);
 *  - passwords: plain, sha256 and bcrypt columns; constant-time compares; nothing of the password kept in clear;
 *  - the second factor (date of birth, last 4 digits, a column, a password);
 *  - expiry (end of day in the site's zone; a cell that is not a date counts as ended; R20: day or month first,
 *    Unix times);
 *  - CSV (comma, semicolon, tab, quotes, BOM, CRLF, duplicate and empty headers, encoding);
 *  - the cache record of a row for every mode (only the mapped cells are kept);
 *  - the webhook answer (2xx JSON with allow only) and its signature; the masked identifier of the log.
 *
 * Run: php tests/test-access-list-match.php (EFB_ACL_DIR = the add-on folder, default vendor/access-list).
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
require_once $dir . '/class-acl-match.php';
use Emsfb\Acl_Match as M;

$pep = str_repeat('ab', 32);
$tz = new DateTimeZone('Asia/Tehran');

/* identifiers */
t('ascii: Persian and Arabic digits, direction marks', M::ascii("۰۹۱۲\u{200F}٣٤٥"), '0912345');
t('text: trim, spaces, lower case (Unicode)', M::text("  Ab  CD\u{00A0}Éé "), 'ab cd éé');
t('email: lower case, spaces removed', M::email(' Sara@Example.COM '), 'sara@example.com');
t('email: not an address → empty', M::email('sara@'), '');
t('phone: +98… kept', M::phone('+98 912 345 6789'), '+989123456789');
t('phone: 0098… → +98…', M::phone('0098 912 345 6789'), '+989123456789');
t('phone: 0912… with cc 98 → +98912…', M::phone('۰۹۱۲ ۳۴۵ ۶۷۸۹', '98'), '+989123456789');
t('phone: 98912… with cc 98 (no plus) → +98912…', M::phone('989123456789', '98'), '+989123456789');
t('phone: no plus and no cc → empty', M::phone('09123456789'), '');
t('phone: too short → empty', M::phone('+98 12'), '');
t('id: digits only when made of digits', M::id('۰۰۱-۲۳۴ ۵۶۷'), '001234567');
t('id: letters kept (lower case)', M::id(' M-102 '), 'm-102');
t('dob: 2001-2-3, 2001/02/03 and 03/02/2001', array(M::dob('2001-2-3'), M::dob('۲۰۰۱/۰۲/۰۳'), M::dob('03/02/2001')), array('2001-02-03', '2001-02-03', '2001-02-03'));
t('dob: not a date → empty', array(M::dob('2001-02-30'), M::dob('yesterday')), array('', ''));
t('ident per mode', array(M::ident('email_otp', 'A@B.co'), M::ident('custom', ' Ticket 7 '), M::ident('user_pw', 'Ali'), M::ident('sms_otp', '0912 345 6789', '98'), M::ident('id_second', '12-34')), array('a@b.co', 'ticket 7', 'ali', '+989123456789', '1234'));
t('ident pw_row: the SHA-256 of the password (not the password)', M::ident('pw_row', 'secret-1'), hash('sha256', 'secret-1'));
t('ident: an unknown mode → empty', M::ident('nope', 'x'), '');

/* keys */
$k1 = M::key($pep, 'email_otp', 'a@b.co');
t('key: 64 hex', (bool) preg_match('/^[a-f0-9]{64}$/', $k1), true);
t('key: another pepper, another key; another mode, another key', array($k1 === M::key(str_repeat('cd', 32), 'email_otp', 'a@b.co'), $k1 === M::key($pep, 'custom', 'a@b.co')), array(false, false));
t('key: the identifier is not in it', strpos($k1, 'a@b.co'), false);

/* passwords */
$plain = M::pw_store('plain', 'Pa ss-1', $pep);
$sha = M::pw_store('sha256', strtoupper(hash('sha256', 'Pa ss-1')), $pep);
$bc = M::pw_store('bcrypt', password_hash('Pa ss-1', PASSWORD_BCRYPT, array('cost' => 4)), $pep);
t('plain and sha256 columns keep the same salted hash (s:), never the password', array(substr($plain, 0, 2), $plain === $sha, strpos($plain, 'Pa ss-1')), array('s:', true, false));
t('bcrypt column kept as it is (b:)', substr($bc, 0, 4), 'b:$2');
t('pw_check: right password for the three formats', array(M::pw_check($plain, 'Pa ss-1', $pep), M::pw_check($sha, 'Pa ss-1', $pep), M::pw_check($bc, 'Pa ss-1', $pep)), array(true, true, true));
t('pw_check: wrong password, other case, empty, too long', array(M::pw_check($plain, 'pa ss-1', $pep), M::pw_check($bc, 'x', $pep), M::pw_check($plain, '', $pep), M::pw_check($plain, str_repeat('a', 201), $pep)), array(false, false, false, false));
t('pw_check: another pepper fails', M::pw_check($plain, 'Pa ss-1', str_repeat('cd', 32)), false);
t('pw_store: a sha256 cell that is not 64 hex, a bcrypt cell that is not bcrypt, an empty cell → empty', array(M::pw_store('sha256', 'abc', $pep), M::pw_store('bcrypt', 'plain', $pep), M::pw_store('plain', '', $pep)), array('', '', ''));
$src = file_get_contents($dir . '/class-acl-match.php');
t('compares use hash_equals / password_verify (constant time), never == on a secret', array(preg_match_all('/return [^;]*hash_equals\(/', $src), preg_match_all('/return password_verify\(/', $src), preg_match('/\$stored\s*===?\s*\$|\$input\s*===?\s*\$stored/', $src)), array(2, 1, 0));

/* second factor */
$dob = M::second_store('dob', '1380/1/1', $pep);
t('dob stored only as a salted hash; checked in any written form', array(strpos($dob, '1380'), M::second_check('dob', $dob, '۱۳۸۰-۰۱-۰۱', $pep), M::second_check('dob', $dob, '1380-01-02', $pep)), array(false, true, false));
$p4 = M::second_store('phone4', '+98 912 345 6789', $pep);
t('phone4: the last 4 digits of the number', array(M::second_check('phone4', $p4, '۶۷۸۹', $pep), M::second_check('phone4', $p4, '6788', $pep)), array(true, false));
$col = M::second_store('col', 'Blue Team', $pep);
t('col: case and spaces ignored', array(M::second_check('col', $col, ' blue  team ', $pep), M::second_check('col', $col, 'red', $pep)), array(true, false));
t('pw as second factor: the password rules', M::second_check('pw', M::second_store('pw', 'k3y', $pep, 'plain'), 'k3y', $pep), true);

/* expiry */
$x = M::expiry('2026-12-31', $tz);
t('expiry: a day ends at 23:59:59 in the site zone', gmdate('Y-m-d H:i:s', $x), '2026-12-31 20:29:59');
t('expiry: with a time', gmdate('Y-m-d H:i', M::expiry('۲۰۲۶/۰۱/۰۲ 08:30', $tz)), '2026-01-02 05:00');
t('expiry: empty → 0 (never), not a date → -1', array(M::expiry('', $tz), M::expiry('soon', $tz), M::expiry('2026-02-30', $tz)), array(0, -1, -1));
// P2 review R20: day or month first, Unix times.
t('R20 expiry: 31/12/2026 and 12/31/2026 are the same day (the part above 12 is the day)', array(M::expiry('31/12/2026', $tz), M::expiry('12/31/2026', $tz)), array($x, $x));
t('R20 expiry: 03/02/2026 is 3 February by default, 2 March with month first; a time is kept', array(gmdate('m-d', M::expiry('03/02/2026', $tz)), gmdate('m-d', M::expiry('03/02/2026', $tz, 'mdy')), gmdate('Y-m-d H:i', M::expiry('12/31/2026 18:00', $tz))), array('02-03', '03-02', '2026-12-31 14:30'));
t('R20 expiry: a Unix time in seconds or milliseconds (a webhook)', array(M::expiry('1798675200', $tz), M::expiry('1798675200000', $tz)), array(1798675200, 1798675200));
t('R20 expiry: still -1 for what is not a date (13/13/2026)', M::expiry('13/13/2026', $tz), -1);
t('R20 dob: 12/31/2001 (month first, clear), 31/12/2001; 02/03/2001 by the order', array(M::dob('12/31/2001'), M::dob('31/12/2001'), M::dob('02/03/2001'), M::dob('02/03/2001', 'mdy')), array('2001-12-31', '2001-12-31', '2001-03-02', '2001-02-03'));
t('expired(): past, future, never, not a date', array(M::expired($x, $x + 1), M::expired($x, $x - 1), M::expired(0, PHP_INT_MAX), M::expired(-1, 0)), array(true, false, false, true));

/* CSV */
$c = M::csv("\xEF\xBB\xBFemail;name;\"note; with ;\"\r\nA@B.co;Ali;\"x \"\"y\"\"\"\r\n\r\nc@d.co;Sara;z\r\n");
t('csv: BOM, semicolons, quotes, CRLF, empty lines', array($c['header'], $c['rows'], $c['error']), array(array('email', 'name', 'note; with ;'), array(array('A@B.co', 'Ali', 'x "y"'), array('c@d.co', 'Sara', 'z')), ''));
$c = M::csv("id\tcode\n1\t۱۲۳\n");
t('csv: tabs', $c['rows'], array(array('1', '۱۲۳')));
$c = M::csv("a,,a\n1,2,3\n");
t('csv: an empty header becomes Column N, a duplicate gets (2)', $c['header'], array('a', 'Column 2', 'a (2)'));
t('csv: empty, not UTF-8', array(M::csv(" \n ")['error'], M::csv("a,b\n\xff\xfe,1")['error']), array('empty', 'encoding'));
t('csv: at most max_rows rows', count(M::csv("h\n1\n2\n3\n", 2)['rows']), 2);
t('col(): by header name, case and spaces ignored', array(M::col(array('E-mail', 'Full  Name'), 'full name'), M::col(array('a'), 'b'), M::col(array('a'), '')), array(1, -1, -1));

/* records */
$header = array('Email', 'Name', 'Member', 'Ends', 'Pass', 'Phone', 'DOB', 'City');
$row = array('Sara@Example.com', 'Sara', 'M-102', '2026-12-31', 'pw1', '0912 345 6789', '1990-05-06', 'Tabriz');
$cfg = array('mode' => 'email_otp', 'map' => array('key' => 'email', 'pw' => '', 'second' => '', 'aid' => 'member', 'name' => 'name', 'exp' => 'ends'), 'pw_format' => 'plain', 'second' => 'dob', 'cc' => '98', 'prefill' => array('f_city' => 'City', 'f_x' => 'Missing'));
list($k, $d) = M::record($cfg, $header, $row, $pep, $tz, 2);
t('record email_otp: key of the e-mail; id, name, expiry, prefill (only mapped cells)', array($k === M::key($pep, 'email_otp', 'sara@example.com'), $d['i'], $d['n'], $d['x'] === M::expiry('2026-12-31', $tz), $d['f'], isset($d['p'])), array(true, 'M-102', 'Sara', true, array('f_city' => 'Tabriz'), false));
t('record: nothing else of the row is kept', strpos(json_encode($d), '0912'), false);
$cfg2 = array_merge($cfg, array('mode' => 'user_pw', 'map' => array('key' => 'Member', 'pw' => 'Pass', 'second' => '', 'aid' => '', 'name' => '', 'exp' => '')));
list($k, $d) = M::record($cfg2, $header, $row, $pep, $tz, 2);
t('record user_pw: id = the username as written; the password as a salted hash', array($d['i'], M::pw_check($d['p'], 'pw1', $pep), strpos(json_encode($d), 'pw1'), $k === M::key($pep, 'user_pw', 'm-102')), array('M-102', true, false, true));
$cfg3 = array_merge($cfg, array('mode' => 'pw_row', 'map' => array('key' => '', 'pw' => 'Pass', 'second' => '', 'aid' => '', 'name' => 'Name', 'exp' => '')));
list($k, $d) = M::record($cfg3, $header, $row, $pep, $tz, 7);
t('record pw_row: the password finds the row; id row-<line>', array($k === M::key($pep, 'pw_row', M::ident('pw_row', 'pw1')), $d['i']), array(true, 'row-7'));
$cfg4 = array_merge($cfg, array('mode' => 'sms_otp', 'map' => array('key' => 'Phone', 'pw' => '', 'second' => '', 'aid' => '', 'name' => '', 'exp' => '')));
list($k, $d) = M::record($cfg4, $header, $row, $pep, $tz, 2);
t('record sms_otp: the number with the default country code; id = +E.164', array($k === M::key($pep, 'sms_otp', '+989123456789'), $d['i']), array(true, '+989123456789'));
$cfg5 = array_merge($cfg, array('mode' => 'id_second', 'second' => 'dob', 'map' => array('key' => 'Member', 'pw' => '', 'second' => 'DOB', 'aid' => '', 'name' => '', 'exp' => '')));
list($k, $d) = M::record($cfg5, $header, $row, $pep, $tz, 2);
t('record id_second (dob): checked against the row', array(M::second_check('dob', $d['s'], '06/05/1990', $pep), M::second_check('dob', $d['s'], '1990-05-07', $pep)), array(true, false));
t('record: no identifier, bad bcrypt cell → skipped', array(M::record($cfg, $header, array('', 'x'), $pep, $tz), M::record(array_merge($cfg2, array('pw_format' => 'bcrypt')), $header, $row, $pep, $tz)), array(null, null));
$cfg6 = array_merge($cfg, array('map' => array_merge($cfg['map'], array('exp' => 'ends'))));
list(, $d) = M::record($cfg6, $header, array('a@b.co', '', '', 'later'), $pep, $tz);
t('record: an end that is not a date is kept as -1 (ended)', $d['x'], -1);

/* columns not chosen yet (the first upload, before step 3): nothing is imported */
$none = array('key' => '', 'pw' => '', 'second' => '', 'aid' => '', 'name' => '', 'exp' => '');
t('unmapped: per mode, which needed columns are still empty', array(
	M::unmapped(array('mode' => 'email_otp', 'map' => $none)), M::unmapped(array('mode' => 'user_pw', 'map' => array_merge($none, array('key' => 'User')))),
	M::unmapped(array('mode' => 'pw_row', 'map' => $none)), M::unmapped(array('mode' => 'id_second', 'map' => array_merge($none, array('key' => 'ID', 'second' => 'DOB')))),
	M::unmapped(array('mode' => 'pw_shared', 'map' => $none))),
	array(array('key'), array('pw'), array('pw'), array(), array()));

/* webhook */
$r = M::hook_response(200, '{"allow":true,"id":"M-1","name":"Sara","expires":"2026-12-31","prefill":{"f_city":"Tabriz","bad key":"x","f_obj":{"a":1}},"message":""}');
t('hook: 200 JSON allow', array($r['allow'], $r['id'], $r['name'], $r['prefill']), array(true, 'M-1', 'Sara', array('f_city' => 'Tabriz')));
t('hook: allow false, "1", missing allow, not JSON, 302, 500', array(M::hook_response(200, '{"allow":false}')['allow'], M::hook_response(200, '{"allow":"1"}')['allow'], M::hook_response(200, '{"id":"x"}'), M::hook_response(200, '<html>'), M::hook_response(302, '{"allow":true}'), M::hook_response(500, '{"allow":true}')), array(false, true, null, null, null, null));
t('hook signature: sha256=HMAC(secret, ts.body)', M::sign('s3', 1700000000, '{"a":1}'), 'sha256=' . hash_hmac('sha256', '1700000000.{"a":1}', 's3'));

/* log mask */
t('mask: e-mail, id, short value, password modes', array(M::mask('email_otp', 'sara@example.com'), M::mask('id_second', '0012345678'), M::mask('custom', 'ab'), M::mask('pw_row', 'secret'), M::mask('pw_shared', '')), array('sa***@example.com', '001*****78', '**', '—', '—'));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
