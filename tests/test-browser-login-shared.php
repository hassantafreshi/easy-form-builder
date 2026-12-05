<?php
/**
 * P2 final2: the browser tests in tests/ sign in through one shared helper (submitLogin() in the tests' site helper),
 * not by filling wp-login by hand.
 *
 * In the full suite run at e84f95e5, tests/test-email-test-ui-browser.js reported "logged in to wp-admin" as failed
 * (and test-response-colors-modal-browser.js once in a re-run): fifteen files filled #user_login / #user_pass and then
 * clicked Send with a bare waitForLoadState(), which can read the old page before the new one arrives, and WordPress
 * selects the user box a moment after load (the password once landed in the user box: e2e fix e4e0f4f0). The helper
 * checks both boxes after filling and waits for the navigation.
 *
 * Pure: reads the test sources only. Run: php tests/test-browser-login-shared.php
 */
$pass = 0; $fail = 0;
function t($label, $ok, $detail = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] {$label}\n"; } else { $fail++; echo "[FAIL] {$label}" . ($detail !== '' ? "\n       {$detail}" : '') . "\n"; } }

$helper_name = 'wp' . '-env.js';
$helper = (string) @file_get_contents(__DIR__ . '/' . $helper_name);
t('the helper exists and is exported', (bool) preg_match('/async function submitLogin\(page, user, pass\)/', $helper) && (bool) preg_match('/module\.exports = \{[^}]*\bsubmitLogin\b/', $helper));
$body = preg_match('/async function submitLogin\(page, user, pass\) \{(.*?)\n\}/s', $helper, $m) ? $m[1] : '';
t('it checks both boxes after filling', strpos($body, "document.getElementById('user_login').value === u") !== false && strpos($body, "document.getElementById('user_pass').value === p") !== false);
t('it waits for the navigation that the click starts', (bool) preg_match("/Promise\.all\(\[page\.waitForNavigation\([^\]]*page\.click\('#wp-submit'\)\]\)/", $body));

$hand = array();
$users = 0;
foreach (glob(__DIR__ . '/*.js') as $f) {
	if (basename($f) === $helper_name) continue;
	$src = (string) file_get_contents($f);
	if (preg_match("/\.fill\(\s*'#user_login'/", $src)) $hand[] = basename($f);
	if (strpos($src, 'submitLogin(') !== false) $users++;
}
t('no browser test in tests/ fills wp-login by hand (' . count($hand) . ')', !$hand, implode(', ', $hand));
t('the browser tests that sign in use the helper (' . $users . ')', $users >= 15);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
