<?php
/**
 * QA r20 T2 (decision 23 on test sites): an account is a test's only when a test helper recorded it.
 *
 *  d1. An owner's account whose address is <login>@example.test was taken for a test's: ctl user gave it another password
 *      and role, user-del removed it. Only a record says an account is a test's.
 *  d2. Tests asked the helper for an account and then logged in with the name they had asked for. On a site whose owner has
 *      an account of that name the helper makes another one, so the login failed and the checks that follow ran signed out
 *      ("a subscriber cannot read the list" passed for a visitor). Every test logs in with the name and password the helper
 *      gives back and checks that it worked.
 *
 * Needs the e2e site (tests/e2e-wp/README.md) for d1 and the run of d2; the source check runs anywhere.
 *   php tests/test-tests-logins-r20.php
 */
require __DIR__ . '/f12b-http-lib.php';
$passed = 0;
$failed = 0;
function ok($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}

/* d2, in the sources: no test logs in with a name and password it wrote down itself, or drops what the helper gives back. */
$bad = array();
foreach (array_merge((array) glob(__DIR__ . '/test-*.php'), (array) glob(__DIR__ . '/test-*.js'), (array) glob(__DIR__ . '/e2e-wp/*.js')) as $f) {
	if (basename($f) === basename(__FILE__) || strpos(basename($f), 'test-tests-keep-') === 0) continue; // the keep guards play the owner and look at the accounts themselves
	foreach (file($f) as $n => $l) {
		$l = preg_replace('~^\s*(?://|\*|/\*).*~', '', $l);
		if (preg_match('/(?:login|adminPage)\(.*-pass-123/', $l) && !preg_match('/EFB_E2E_PASS/', $l)) $bad[] = basename($f) . ':' . ($n + 1) . ' (a password of its own)';
		if (preg_match('/^\s*(?:\$H->|this\.)?(?:ctlb?|ctl12b)\(\s*[\'"]user[\'"]/', $l)) $bad[] = basename($f) . ':' . ($n + 1) . ' (the answer of the helper is not used)';
	}
}
ok('every test logs in with the name and the password that the helper gave it', !$bad, implode(', ', array_slice($bad, 0, 20)) . (count($bad) > 20 ? ' and ' . (count($bad) - 20) . ' more' : ''));

$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$wp = function ($code) use ($cli, $site) {
	return trim((string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; ' . $code) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null'));
};
$names = array('efb_r20_owner', 'efb_r20_owner2', 'efb_f11_sub2');
$look = function () use ($wp, $names) {
	return json_decode($wp('$o = array(); foreach (' . var_export($names, true) . ' as $l) { $u = get_user_by("login", $l); $o[$l] = $u ? array("id" => $u->ID, "mail" => $u->user_email, "roles" => array_values($u->roles), "pass" => md5($u->user_pass)) : null; } $o["n"] = count_users()["total_users"]; echo wp_json_encode($o);'), true);
};
$before = $look();
if (array_filter(array_intersect_key((array) $before, array_flip($names)))) { echo "[SKIP] this site has an account called " . implode(' or ', array_keys(array_filter(array_intersect_key($before, array_flip($names))))) . " of its own\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
/* The owner's accounts, two of them with the address a test helper would use. */
$wp('foreach (array("efb_r20_owner" => "author", "efb_r20_owner2" => "author", "efb_f11_sub2" => "author") as $l => $r) wp_insert_user(array("user_login" => $l, "user_pass" => wp_generate_password(24), "user_email" => $l . "@example.test", "role" => $r)); echo 1;');
$own = $look();
$made = array();
$clean = function () use (&$own, $wp, $names) {
	$ids = array();
	foreach ($names as $l) if (!empty($own[$l]['id'])) $ids[] = (int) $own[$l]['id'];
	if ($ids) $wp('require_once ABSPATH . "wp-admin/includes/user.php"; foreach (' . var_export($ids, true) . ' as $i) wp_delete_user($i); echo 1;'); // the accounts this guard itself made, by their ids
	$own = array();
};
register_shutdown_function($clean);
ok('(the owner has three accounts of those names, with addresses <login>@example.test)', count(array_filter(array_intersect_key($own, array_flip($names)))) === 3, json_encode($own));

$a = $H->ctl('user', 'efb_r20_owner', 'editor');
$b = $H->ctlb('user', 'efb_r20_owner2');
$d = $H->ctlb('user-del', 'efb_r20_owner2');
$now = $look();
ok('d1. ctl user: the owner\'s account keeps its password and role, the test gets another account', $now['efb_r20_owner'] === $own['efb_r20_owner'] && !empty($a['login']) && $a['login'] !== 'efb_r20_owner', json_encode(array($a['login'] ?? null, $now['efb_r20_owner'], $own['efb_r20_owner'])));
ok('d1. ctl-f12b user and user-del: the owner\'s account is neither changed nor removed', $now['efb_r20_owner2'] === $own['efb_r20_owner2'] && !empty($b['login']) && $b['login'] !== 'efb_r20_owner2' && ($d['kept'] ?? null) === array('efb_r20_owner2'), json_encode(array($b['login'] ?? null, $now['efb_r20_owner2'], $d)));
$H->fresh_jar();
ok('the account the helper gives back can log in', $H->login($a['login'] ?? '', $a['password'] ?? '') && $H->login($b['login'] ?? '', $b['password'] ?? ''));

/* d2, on this site: a test that uses a subscriber of a name the owner has. */
$out = (string) shell_exec('env -u EFB_E2E_KEEP_PID ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-partial-entries-http.php') . ' 2>&1');
$now = $look();
ok('d2. a test whose account name the owner has: signed in as its own subscriber, all its checks pass', preg_match('/\[PASS\] \(the subscriber logs in\)/', $out) && preg_match('/RESULTS: \d+ passed, 0 failed/', $out), substr(implode(' | ', preg_grep('/FAIL|logs in|RESULTS/', explode("\n", $out))), 0, 500));
ok('d2. …and the owner\'s account of that name is as it was', $now['efb_f11_sub2'] === $own['efb_f11_sub2'], json_encode(array($now['efb_f11_sub2'], $own['efb_f11_sub2'])));
$clean();
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
