<?php
/**
 * P2 review (batch P2-FIX-W1), the access fixes of core on a real WordPress (the e2e site; tests/f11-http-lib.php),
 * over HTTP as a browser. BUGS-FOUND "P2 review".
 *
 *  R7   ?efb_pay=1 / ?Authority=… on the page of a password-locked form: the lock screen, not the form, never cached.
 *  R6   a timed form sent without its start (no timer cookie) is refused with efb_time_none; with it, stored.
 *  R18  a planted access session id is not kept by the unlock (Set-Cookie carries a new one).
 *  R11  "Duplicate" of a password-locked form: the copy opens with the same password.
 *  R12  a guest's sealed draft is found by WordPress' privacy exporter / eraser and by the customer portal's lookup.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-p2r-access-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$fx = function ($cmd, ...$args) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/ctl-fxw1.php', $cmd), array_map('strval', $args), array('--path=' . $H->site, '--allow-root'));
	$lines = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
$H->ctl('f11-mu');
$H->ctl('plan', '3');
$H->ctl('set-option', 'efb_e2e_f11_plan', '1');
$RUN_IP = '198.51.' . mt_rand(1, 250) . '.' . mt_rand(1, 250);
$api = function ($route, $body, $headers = array()) use ($H, $RUN_IP) {
	return $H->http('POST', '/wp-json/Emsfb/v1/' . $route, $body, array_merge(array('X-Forwarded-For' => $RUN_IP), $headers));
};

/* ------------------------------------------------------------ R7 */
$P = $H->ctl('f11-form', 'P2R locked page', 'acc_lock=password&acc_pw=open-r7&acc_scope=view_fill');
$path = $H->page($P['form_id']);
$sep = strpos($path, '?') === false ? '?' : '&';
foreach (array('efb_pay=1', 'Authority=A0000000000000000000000000000012345') as $q) {
	$H->fresh_jar();
	$r = $H->http('GET', $path . $sep . $q, null, array(), false);
	$lockScreen = strpos($r['body'], 'efb-acc-card') !== false;
	$formShown = strpos($r['body'], 'id="' . $P['email'] . '_"') !== false || strpos($r['body'], "id='" . $P['email'] . "_'") !== false || strpos($r['body'], $P['email'] . '_') !== false;
	t("R7: ?{$q} on a password-locked form shows the lock screen, not the form", array($r['status'], $lockScreen, $formShown), array(200, true, false));
	t("R7: ?{$q}: the page is not cached (no-store / no-cache)", (bool) preg_match('/^cache-control:.*(no-store|no-cache)/im', $r['headers']), true);
}
$H->fresh_jar();
$r = $H->http('GET', $path, null, array(), false);
t('R7: (without the query: the lock screen, as before)', strpos($r['body'], 'efb-acc-card') !== false, true);

/* ------------------------------------------------------------ R18 */
$H->fresh_jar();
$planted = str_repeat('ab', 16);
$u = $api('forms/access/unlock', array('form_id' => $P['form_id'], 'step' => 'password', 'input' => array('password' => 'open-r7')), array('Cookie' => 'efb_acc_' . $P['form_id'] . '=' . $planted));
preg_match('/^set-cookie:\s*efb_acc_' . $P['form_id'] . '=([a-f0-9]{32})/im', $u['headers'], $m);
t('R18: the unlock answers ok and sets a new session id, not the planted one', array($u['json']['ok'] ?? null, isset($m[1]), ($m[1] ?? $planted) !== $planted), array(true, true, true));
$H->fresh_jar();
$me = $api('forms/access/me', array('form_id' => $P['form_id']), array('Cookie' => 'efb_acc_' . $P['form_id'] . '=' . $planted));
t('R18: whoever holds the planted id is not unlocked', $me['json']['unlocked'] ?? null, false);

/* ------------------------------------------------------------ R11 */
$H->fresh_jar();
$nonce = $H->admin();
$d = $H->ajax(array('action' => 'dup_efb', 'nonce' => $nonce, 'id' => $P['form_id'], 'type' => 'form'));
$dj = json_decode($d['body'], true);
$copy = (int) ($dj['data']['form_id'] ?? 0);
t('R11: the form is duplicated', $copy > $P['form_id'], true);
t('R11: the copy has its password (the hash is copied)', $fx('secret', $copy)['secret'] ?? null, true);
$H->fresh_jar();
$u = $api('forms/access/unlock', array('form_id' => $copy, 'step' => 'password', 'input' => array('password' => 'open-r7')));
t('R11: a visitor opens the copy with the same password (not "not available")', array($u['json']['ok'] ?? null, $u['json']['code'] ?? ''), array(true, ''));

/* ------------------------------------------------------------ R6 */
$T = $H->ctl('f11-form', 'P2R timed', 'time_limit=5&time_mode=block');
$H->fresh_jar();
$rows = array(array('id_' => $T['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'timed.r6@example.test'));
$a = EfbF11Http::answer($H->submit($T['form_id'], $rows));
t('R6: a timed form sent with no timer cookie is refused: efb_time_none, with "reload the page"', array(!empty($a['success']), (bool) preg_match('/reload the page/i', json_encode($a))), array(false, true));
$s = $api('forms/access/start', array('form_id' => $T['form_id']));
t('R6: forms/access/start records the start (signed cookie)', array($s['json']['ok'] ?? null, (bool) preg_match('/^set-cookie:\s*efb_tl_' . $T['form_id'] . '=/im', $s['headers'])), array(true, true));
$a = EfbF11Http::answer($H->submit($T['form_id'], $rows));
t('R6: with its start, the answer is stored', !empty($a['success']), true);

/* ------------------------------------------------------------ R12 */
$D = $H->ctl('f11-form', 'P2R drafts', 'draft_on=1&draft_days=30', '2');
$H->fresh_jar();
$em = 'sealed.r12.' . mt_rand(1000, 9999) . '@example.test';
$prep = $H->prepare($D['form_id']);
$p = (array) $prep['json'];
$sv = $H->http('POST', '/wp-json/Emsfb/v1/forms/draft/save', array('form_id' => $D['form_id'], 'runtime_token' => $p['runtime_token'] ?? '', 'rows' => array(array('id_' => $D['email'], 'name' => 'Email', 'type' => 'email', 'value' => $em), array('id_' => $D['name'], 'name' => 'Name', 'type' => 'text', 'value' => 'Sealed Guest')), 'step' => 1, 'url' => $H->base . '/p2r/'), array('X-WP-Nonce' => $p['nonce'] ?? '', 'sid' => $p['sid'] ?? '', 'X-Forwarded-For' => $RUN_IP));
$rows = (array) $H->ctl('f11-drafts', (string) $D['form_id']);
$sealed = $rows && strpos((string) $rows[0]['content'], 'efbenc') === 0;
t('R12: set-up — a guest\'s draft is saved, sealed, its address not readable in the row', array($sv['status'], $sealed, strpos(json_encode($rows), $em)), array(200, true, false));
$f = $fx('drafts-find', $em);
t('R12: WordPress\' privacy tools find the sealed draft by the address (metadata only)', array(count($f['find'] ?? array()), $f['find'][0]['sealed'] ?? null, $f['find'][0]['rows'] ?? null), array(1, true, 0));
t('R12: the customer portal\'s lookup finds it too', in_array((int) ($rows[0]['id'] ?? 0), (array) ($f['portal'] ?? array()), true), true);
$x = $H->ctl('f11-drafts-op', 'export', $em);
t('R12: the exporter lists it (group efb-drafts)', array(count($x['data'] ?? array()), $x['data'][0]['group_id'] ?? ''), array(1, 'efb-drafts'));
t('R12: another address does not find it', count($fx('drafts-find', 'someone.else@example.test')['find'] ?? array(1)), 0);
$p = (array) $H->prepare($D['form_id'])['json'];
$ld = $H->http('POST', '/wp-json/Emsfb/v1/forms/draft/load', array('form_id' => $D['form_id'], 'resume_token' => $sv['json']['resume_token'] ?? ''), array('X-WP-Nonce' => $p['nonce'] ?? '', 'sid' => $p['sid'] ?? '', 'X-Forwarded-For' => $RUN_IP));
t('R12: the resume link still opens the draft (the tag does not spoil the sealed content)', array($ld['status'], $ld['json']['rows'][0]['value'] ?? ''), array(200, $em));
$er = $H->ctl('f11-drafts-op', 'erase', $em);
t('R12: the eraser removes it', array(!empty($er['items_removed']), count((array) $H->ctl('f11-drafts', (string) $D['form_id']))), array(true, 0));

efb_done();
