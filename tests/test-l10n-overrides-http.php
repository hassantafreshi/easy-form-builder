<?php
/**
 * L10N-1 (phase 2) on the real WordPress of tests/e2e-wp (skips without it): Settings › Localization keeps only the
 * phrases the admin changed.
 *  - The move (one request after the update): a whole phrase object saved by the old screen keeps only the real
 *    changes. Defaults (as the old save stored them, quotes and all), the 4.3.1 wording of phrases reworded since (for a
 *    row saved by 4.3.2 or earlier) and the phrases the old code always showed with their defaults are dropped; a phrase
 *    of an add-on that is not active is kept. A row of an unknown version keeps the 4.3.1 wording. A row saved in an
 *    administrator's language (Persian, on an English site) keeps only the changes; Persian text on an English site
 *    whose administrators do not use Persian is a change (visitors saw it) and is kept.
 *  - The runtime merge: a changed phrase shows in every language; every other phrase is the current default (the new
 *    wording, the site's language).
 *  - The save: only the changed phrases are stored (also from an older screen that sends every phrase), with the
 *    phrases of an add-on that is not active; nothing changed is an empty object; the switch off clears them. A phrase
 *    the old code forced to its default can now be changed.
 *  - The Settings screen gets the defaults of the changed phrases (efb_var.l10n) and the list script.
 * The site's own row, mark and profile language are put back at the end.
 *
 * Run (under your site's e2e lock): source the e2e env; php tests/test-l10n-overrides-http.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . substr(json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 700) : '') . "\n"; $failed++; } }
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$C = function ($cmd, ...$a) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/ctl-l10n.php', $cmd), array_map('strval', $a), array('--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$l = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};
$visit = function () use ($H) { $H->fresh_jar(); return $H->http('GET', '/', null, array(), false)['status']; };

if (!($C('backup')['ok'] ?? false)) { echo "[SKIP] the site has no settings row\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
register_shutdown_function(function () use ($C) { $C('restore'); });
// QA r20 (decision 23 on test sites): kept here, before the helper's first change and not at the test's first login: the
// run's end put the test's own phrases over the owner's.
$H->keep_site(array('WPLANG', 'usermeta:locale', 'emsfb_l10n_diff', 'emsfb_l10n_backup'));
$H->ctl('locale', 'en_US'); // an English site, whatever language this one has
$C('admin-locale', '-');

$keys = array('create', 'edit', 'trackNo', 'no', 'offlineMSend', 'checkedBoxIANotRobot', 'priceyr', 'pcPreview');
$en = $C('defaults', 'en_US', json_encode($keys));
$fa = $C('defaults', 'fa_IR', json_encode($keys));
t('the defaults of a language can be built (en_US, fa_IR)', ($en['ok'] ?? false) && ($fa['ok'] ?? false) && $fa['phrases']['create'] !== $en['phrases']['create'], array($en, $fa));
$en = $en['phrases'] ?? array(); $fa = $fa['phrases'] ?? array();

$old431 = array(
	'no' => 'NO',
	'offlineMSend' => 'Your internet connection has been lost, but do not worry, we have saved the information you entered on this form. Once you are reconnected to the internet, you can easily send your information by clicking the submit button.',
	'checkedBoxIANotRobot' => 'Please check the box of I am Not robot',
	'priceyr' => '$NN/year',
);
$real = array('create' => 'Build', 'trackNo' => 'Ticket number', 'zzAddonPhrase' => 'Keep me');
$seed = $old431 + $real + array('pcPreview' => 'My preview');

/* 1. A row saved by 4.3.1 (every phrase), moved by the next request. */
$s = $C('seed', '4.3.1', json_encode($seed));
t('seeded as the old screen saved it: every phrase (' . ($s['phrases'] ?? 0) . '), not moved', ($s['ok'] ?? false) && $s['phrases'] > 1000 && $s['mark'] === null, $s);
$st0 = $visit();
$st = $C('state');
t('after one request the site is marked moved (emsfb_l10n_diff = 1)', $st0 === 200 && $st['mark'] === '1', array($st0, $st['mark'] ?? null));
$got = is_array($st['text']) ? $st['text'] : array();
ksort($got); $want = $real; ksort($want);
t('only the real changes are kept: the defaults, the 4.3.1 wording and the forced phrases are dropped; an inactive add-on\'s phrase is kept', $got === $want && $st['text_is_object'], $got);
t('… the switch stays on and the version is still the one that saved it (the move ran first)', $st['act_local_efb'] === true && $st['efb_version'] === '4.3.1', $st);

/* 1b. Decision 23: the original is kept (not autoloaded, once), a second run changes nothing, and it can be restored. */
$bk = $st['bk'] ?? null;
t('L10N-1 backup: the phrase object as it was saved is kept before the move (every phrase, version 4.3.1, a date, not autoloaded)', is_array($bk) && count((array) ($bk['text'] ?? array())) > 1000 && ($bk['text']['create'] ?? '') === 'Build' && ($bk['text']['no'] ?? '') === 'NO' && $bk['version'] === '4.3.1' && preg_match('/^\d{4}-\d\d-\d\d /', (string) $bk['date']) && in_array($st['bk_autoload'], array('no', 'off', 'auto-off'), true), array(is_array($bk) ? array_diff_key($bk, array('text' => 1)) : $bk, $st['bk_autoload'] ?? null));
$visit();
$s1 = $C('state');
$C('migrate');
$s2 = $C('state');
t('L10N-1 backup: a second run changes nothing (the same changes, the backup not overwritten)', $s1['text'] === $s2['text'] && $s1['bk'] === $s2['bk'] && is_array($s1['text']) && count($s1['text']) === 3, array(is_array($s1['text']) ? count($s1['text']) : $s1['text'], $s1['bk'] === $s2['bk']));
$s1['text'] = array('create' => 'Changed after the update');
$nonce = $H->admin();
$pg = $H->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false);
t('L10N-1 backup: the Settings screen knows a backup exists (efb_var.l10n.bk is its date)', (bool) preg_match('/"l10n":\{"o":\{[^}]*\},"bk":"\d{4}-/', $pg['body']), substr((string) strstr($pg['body'], '"l10n"'), 0, 160));
$r = $H->ajax(array('action' => 'efb_l10n_restore', 'nonce' => 'bad'));
t('L10N-1 restore: refused without the nonce (403)', $r['status'] === 403, $r['status']);
$r = $H->ajax(array('action' => 'efb_l10n_restore', 'nonce' => $nonce));
$s3 = $C('state');
$want = $bk['text'];
foreach (array('copyAndPasteBelowShortCodeTrackingCodeFinder', 'checkedBoxIANotRobot', 'proUnlockMsg', 'beforeUsingYourEmailServers', 'pcPreview', 'activateProVersion', 'fieldAvailableInProversion', 'enterAdminEmailReceiveNoti', 'howToAddGoogleMap', 'browseFile', 'freefeatureNotiEmail') as $k) unset($want[$k]);
t('L10N-1 restore: "Restore the phrases saved before the update" puts back every saved phrase (the backup is kept)', !empty(json_decode($r['body'], true)['success']) && $s3['text'] === $want && $s3['bk'] === $s1['bk'] && $s3['mark'] === '1', array($r['status'], substr($r['body'], 0, 120), is_array($s3['text']) ? count($s3['text']) : $s3['text'], count($want)));
$p = $C('phrases', 'en_US', json_encode(array('create', 'no')))['phrases'] ?? array();
t('L10N-1 restore: the pages show the restored phrases again ("Build", "NO")', ($p['create'] ?? '') === 'Build' && ($p['no'] ?? '') === 'NO', $p);
$visit();
t('L10N-1 restore: a later request does not move them again (the mark stays)', $C('state')['text'] === $want, null);
$C('seed', '4.3.1', json_encode($seed));
$visit();

/* 2. The runtime merge. */
$p = $C('phrases', 'en_US', json_encode($keys))['phrases'] ?? array();
t('English: the changes show; the reworded phrases show their new wording ("No", the new offline message, "%s/year")', $p['create'] === 'Build' && $p['trackNo'] === 'Ticket number' && $p['no'] === $en['no'] && $p['offlineMSend'] === $en['offlineMSend'] && $p['priceyr'] === $en['priceyr'] && $p['edit'] === $en['edit'], array($p, $en));
$p = $C('phrases', 'fa_IR', json_encode($keys))['phrases'] ?? array();
t('Persian: the changes show; every other phrase is the Persian default', $p['create'] === 'Build' && $p['edit'] === $fa['edit'] && $p['no'] === $fa['no'] && $p['offlineMSend'] === $fa['offlineMSend'], array($p, $fa));

/* 3. A row of an unknown version keeps the 4.3.1 wording (it may be the admin's). */
$C('seed', '-', json_encode($seed));
$visit();
$st = $C('state');
$got = is_array($st['text']) ? $st['text'] : array();
ksort($got); $want = $real + array('no' => 'NO', 'offlineMSend' => $old431['offlineMSend'], 'priceyr' => '$NN/year'); ksort($want);
t('unknown version: only the current defaults (and the forced phrases) are dropped', $st['mark'] === '1' && $got === $want, $got);

/* 4. Saved in an administrator's language. */
$C('admin-locale', 'fa_IR');
$C('seed', '4.3.2', json_encode(array('create' => 'ساختن فرم')), 'fa_IR');
$visit();
$st = $C('state');
t('a row saved in the administrator\'s language (Persian on an English site): only the change is kept', $st['mark'] === '1' && $st['text'] === array('create' => 'ساختن فرم'), $st['text']);
$C('admin-locale', '-');
$C('seed', '4.3.2', json_encode(array('create' => 'ساختن فرم')), 'fa_IR');
$visit();
$st = $C('state');
t('Persian text on an English site where no administrator uses Persian is a change (visitors saw it): kept', $st['mark'] === '1' && is_array($st['text']) && count($st['text']) > 1000 && ($st['text']['edit'] ?? '') === $fa['edit'], is_array($st['text']) ? count($st['text']) : $st['text']);

/* 5. The save. */
$C('seed', '4.3.1', json_encode($seed));
$visit();
$nonce = $H->admin();
$m = (array) $H->ctlb('settings-redacted');
$save = function (array $text) use ($H, $nonce, $m) {
	$m['act_local_efb'] = true;
	$m['text'] = $text;
	return $H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($m)));
};
$r = $save(array('create' => 'Build2', 'trackNo' => $en['trackNo'], 'edit' => $en['edit'], 'pcPreview' => 'My preview'));
$st = $C('state');
$got = is_array($st['text']) ? $st['text'] : array(); ksort($got);
t('the save stores only the changed phrases, with the stored phrase of an add-on that is not active', !empty($r['json']['data']['success']) && $got === array('create' => 'Build2', 'pcPreview' => 'My preview', 'zzAddonPhrase' => 'Keep me'), array($r['json']['data'] ?? $r['status'], $got));
$p = $C('phrases', 'en_US', json_encode(array('pcPreview', 'create')))['phrases'] ?? array();
t('a phrase the old code always showed with its default can be changed now', $p['pcPreview'] === 'My preview' && $p['create'] === 'Build2', $p);
$whole = array('create' => 'Build3');
foreach (array('edit', 'trackNo', 'no', 'offlineMSend', 'priceyr') as $k) $whole[$k] = $en[$k];
$r = $save($whole);
$st = $C('state');
$got = is_array($st['text']) ? $st['text'] : array(); ksort($got);
t('a save from an older screen (every phrase sent): still only the change', $got === array('create' => 'Build3', 'zzAddonPhrase' => 'Keep me'), $got);
$r = $save(array());
$st = $C('state');
t('nothing changed ("Reset all", then Save): an empty object (the add-on\'s phrase stays)', $st['text_is_object'] && $st['text'] === array('zzAddonPhrase' => 'Keep me'), $st);
$m2 = $m; $m2['act_local_efb'] = false; $m2['text'] = '';
$H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($m2)));
$st = $C('state');
t('the switch off clears the saved phrases (as before)', $st['text'] === '', $st['text']);

/* 6. The Settings screen. */
$save(array('create' => 'Build4'));
$pg = $H->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false);
t('the Settings screen gets the default of each changed phrase (efb_var.l10n.o) and loads l10n-settings-efb.js', $pg['status'] === 200 && preg_match('/"l10n":\{"o":\{"create":"' . preg_quote($en['create'], '/') . '"\},"bk":"[^"]*"\}/', $pg['body']) && strpos($pg['body'], 'l10n-settings-efb.js') !== false && strpos($pg['body'], 'l10n-settings-efb.css') !== false, substr((string) strstr($pg['body'], '"l10n"'), 0, 120));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
