<?php
/**
 * SEC-05 / F12-1 (phase 2) on the real WordPress of tests/e2e-wp (skips without it): a site updated from 4.3.1, whose
 * settings row, transient and e-mail key option hold the secrets in plain text (made-up values here), is moved on its
 * next request:
 *  - the row's reCAPTCHA secrets and e-mail link key, and the option emsfb_email_key, are stored encrypted, read back as
 *    they were (get_setting_Emsfb() decoded and raw, get_option()), and no copy at rest holds them in plain text (row,
 *    transient, the option copy emsfb_settings); the site is marked moved;
 *  - reCAPTCHA still verifies: siteverify receives the secret in plain text, never the encrypted text;
 *  - no secret, plain or encrypted, reaches an admin screen (efb_var, the settings data) or a public form page; the
 *    settings screen gets the reCAPTCHA secret as {"set":true} (write-only);
 *  - the settings save keeps a secret it is not given and stores a new one encrypted; the e-mail link key stays the
 *    server's.
 * The site's own row and options are put back as they were at the end.
 *
 * Run (under your site's e2e lock): source the e2e env; php tests/test-sec05-secrets-at-rest-http.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . substr(json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; $failed++; } }
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$S = function ($cmd, ...$a) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/ctl-sec05.php', $cmd), array_map('strval', $a), array('--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$l = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};

$rnd = bin2hex(random_bytes(4));
$M = array(
	'secretKey' => "efbx-sec05-rc2-{$rnd}-0123456789", 'rciSecretKey' => "efbx-sec05-rci-{$rnd}-0123456789", 'rc3SecretKey' => "efbx-sec05-rc3-{$rnd}-0123456789",
	'email_key' => "efbxsec05mk{$rnd}", 'emsfb_email_key' => "efbxsec05ok{$rnd}",
);
$markers = array_values($M);
$hits = function ($text) use ($markers) { $h = array(); foreach ($markers as $m) if (strpos($text, $m) !== false) $h[] = substr($m, 0, 16); return $h; };

if (!($S('backup')['ok'] ?? false)) { echo "[SKIP] the site has no settings row\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
register_shutdown_function(function () use ($S) { $S('restore'); });
// QA r20 (decision 23 on test sites): kept here, before the helper's first change and not at the test's first login: the
// run's end put the test's own keys over the owner's.
$H->keep_site(array('WPLANG', 'usermeta:locale', 'emsfb_pro_activeCode', 'emsfb_email_key', 'emsfb_secrets_at_rest'));

$seed = array_merge($M, array('siteKey' => "efbx-sec05-site-{$rnd}-public"));
$sd = $S('seed431', json_encode($seed));
t('seeded as 4.3.1 left it: the secrets in plain text in the row, the transient and the option, no mark', ($sd['ok'] ?? false) && $sd['mark'] === null && count($sd['plain_at_rest']) >= 9, $sd);

// The next request (a visitor's page) moves them.
$H->fresh_jar();
$g = $H->http('GET', '/', null, array(), false);
$st = $S('state', json_encode($M));
t('after one request: the site is marked moved (emsfb_secrets_at_rest = 2, the version of the move)', $g['status'] === 200 && $st['mark'] === '2', array($g['status'], $st['mark']));
$enc = true; $back = true; foreach ($st['keys'] as $k => $v) { $enc = $enc && $v['encrypted']; $back = $back && $v['reads_back']; }
t('the reCAPTCHA secrets and the e-mail link key (row) and emsfb_email_key (option) are stored encrypted', $enc, $st['keys']);
t('… and read back as they were (get_setting_Emsfb(), get_option())', $back, $st['keys']);
t('… get_setting_Emsfb("raw") (what older code and add-ons decode) gives them in plain text', $st['raw_mode_plain'] === true);
t('no copy at rest holds a secret in plain text (row, transient, option copy, options)', $st['plain_at_rest'] === array(), $st['plain_at_rest']);

$v = $S('verify', 'efbx-sec05-token-' . $rnd . str_repeat('t', 22), $M['secretKey']);
t('reCAPTCHA still verifies: siteverify gets the secret in plain text, not the encrypted text', ($v['called'] ?? false) && ($v['secret_is_expected'] ?? false) && !($v['secret_encrypted'] ?? true) && ($v['ok'] ?? false), $v);

// Admin screens: nothing of a secret, plain or encrypted.
$nonce = $H->admin();
$leak = array();
foreach (array('Emsfb', 'Emsfb_create', 'Emsfb_addon') as $p) {
	$r = $H->http('GET', '/wp-admin/admin.php?page=' . $p, null, array(), false);
	$h = $hits($r['body']);
	if ($h || strpos($r['body'], 'enc:v1:') !== false) $leak[$p] = array('plain' => $h, 'cipher' => strpos($r['body'], 'enc:v1:') !== false);
	if ($p === 'Emsfb') $panel = $r['body'];
}
t('the Panel, Create and Add-ons screens (efb_var, the settings data) hold no secret, plain or encrypted', $leak === array() && strlen($panel) > 1000, $leak);
t('the settings data gives the reCAPTCHA secret as {"set":true} (write-only), the site key as it is', (bool) preg_match('/\\\\?"secretKey\\\\?":\{\\\\?"set\\\\?":true/', $panel) && strpos($panel, $seed['siteKey']) !== false);

// A public form page.
$F = $H->ctl('f03-form', 'SEC05 page', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'))), '');
$H->fresh_jar();
$pg = $H->http('GET', $H->page((int) $F['form_id']), null, array(), false);
t('a public form page holds no secret, plain or encrypted', $pg['status'] === 200 && !$hits($pg['body']) && strpos($pg['body'], 'enc:v1:') === false, $hits($pg['body']));

// The settings save (the Settings window).
$nonce = $H->admin();
$m = (array) $H->ctlb('settings-redacted');
$m['spam_retention_days'] = '31';
$m['email_key'] = 'efbx-sec05-from-the-browser';
$r = $H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($m)));
$st = $S('state', json_encode($M));
$ok = true; foreach ($st['keys'] as $k => $x) $ok = $ok && $x['encrypted'] && $x['reads_back'];
t('a save without the secrets ({"set":true} sent back): success, every secret kept, encrypted; the e-mail link key is the server\'s', !empty($r['json']['data']['success']) && $ok, array($r['json']['data'] ?? $r['status'], $st['keys']));
$m['secretKey'] = "efbx-sec05-rc2-{$rnd}-NEW-98765";
$H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($m)));
$st = $S('state', json_encode(array('secretKey' => $m['secretKey'])));
t('a save with a new reCAPTCHA secret: stored encrypted, reads back, not in plain text at rest', $st['keys']['secretKey']['encrypted'] && $st['keys']['secretKey']['reads_back'] && $st['plain_at_rest'] === array(), $st);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
