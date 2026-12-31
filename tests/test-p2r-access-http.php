<?php
/**
 * P2 review (batch P2-FIX-W1), the access fixes of core on a real WordPress (the e2e site; tests/f11-http-lib.php),
 * over HTTP as a browser. BUGS-FOUND "P2 review".
 *
 *  R7   ?efb_pay=1 / ?Authority=… on the page of a password-locked form: the lock screen, not the form, never cached.
 *  R6   (review 2 S25) a timed form sent without its start is stored with an owner's note "Start time unknown"; the
 *       signed token of forms/access/start, sent with the submit, works without any cookie.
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
$H->ctl('f12-setting', 'spam_min_time=0'); // the submits come at once: as spam (a fresh site waits) they would not count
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
$H->ctl('form-note', (string) $copy); // the site made it for this test: it goes with the run
t('R11: the form is duplicated', $copy > $P['form_id'], true);
t('R11: the copy has its password (the hash is copied)', $fx('secret', $copy)['secret'] ?? null, true);
$H->fresh_jar();
$u = $api('forms/access/unlock', array('form_id' => $copy, 'step' => 'password', 'input' => array('password' => 'open-r7')));
t('R11: a visitor opens the copy with the same password (not "not available")', array($u['json']['ok'] ?? null, $u['json']['code'] ?? ''), array(true, ''));

/* ------------------------------------------------------------ R6 */
$T = $H->ctl('f11-form', 'P2R timed', 'time_limit=5&time_mode=block');
$H->fresh_jar();
$rows = array(array('id_' => $T['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'timed.r6@example.test'));
$wpe = function ($php) use ($H) { $parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php, '--path=' . $H->site, '--allow-root')); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')); };
$last_note = function ($fid) use ($wpe) { return $wpe('global $wpdb; $m = (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(msg_id) FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d", ' . (int) $fid . ')); echo (string) $wpdb->get_var($wpdb->prepare("SELECT note FROM {$wpdb->prefix}emsfb_msg_notes_ WHERE msg_id = %d ORDER BY note_id DESC LIMIT 1", $m));'); };
$a = EfbF11Http::answer($H->submit($T['form_id'], $rows));
t('S25: a timed form sent with no start known (no cookie, no token: an older page) is stored, never refused', !empty($a['success']), true);
t('S25: the entry carries a note for the owner: start time unknown', (bool) preg_match('/^Start time unknown/', $last_note($T['form_id'])), true);
$s = $api('forms/access/start', array('form_id' => $T['form_id']));
$tok = (string) ($s['json']['tl'] ?? '');
t('R6/S25: forms/access/start records the start (signed cookie) and answers the signed token', array($s['json']['ok'] ?? null, (bool) preg_match('/^set-cookie:\s*efb_tl_' . $T['form_id'] . '=/im', $s['headers']), (bool) preg_match('/^\d{9,11}\.[a-f0-9]{16}\.[a-f0-9]{32}$/', $tok)), array(true, true, true));
$a = EfbF11Http::answer($H->submit($T['form_id'], $rows));
t('R6: with its start, the answer is stored', !empty($a['success']), true);
$H->fresh_jar();   // the cookie is blocked (a cross-site iframe): only the page's token is left
$s = $api('forms/access/start', array('form_id' => $T['form_id']));
$tok = (string) ($s['json']['tl'] ?? '');
$H->fresh_jar();
$r2 = $api('forms/access/start', array('form_id' => $T['form_id'], 'tl' => $tok));
t('S25: a reload without the cookie keeps the token\'s start', array($r2['json']['started'] ?? null, $r2['json']['tl'] ?? null), array($s['json']['started'] ?? 0, $tok));
$H->fresh_jar();
$a = EfbF11Http::answer($H->submit($T['form_id'], $rows, array('tl_token' => $tok)));
t('S25: the submit with the token and no cookie is stored, with no "start time unknown" note', array(!empty($a['success']), $last_note($T['form_id'])), array(true, ''));

// S25: a saved draft keeps the start token (a resumed timed form keeps its start, on another device too).
$TD = $H->ctl('f11-form', 'P2R timed draft', 'time_limit=5&time_mode=block&draft_on=1&draft_days=30', '2');
$H->fresh_jar();
$s = $api('forms/access/start', array('form_id' => $TD['form_id']));
$tok = (string) ($s['json']['tl'] ?? '');
$prep = $H->prepare($TD['form_id']);
$p = (array) $prep['json'];
$sv = $H->http('POST', '/wp-json/Emsfb/v1/forms/draft/save', array('form_id' => $TD['form_id'], 'runtime_token' => $p['runtime_token'] ?? '', 'rows' => array(array('id_' => $TD['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'tl.draft@example.test')), 'step' => 1, 'url' => $H->base . '/p2r/', 'tl' => $tok), array('X-WP-Nonce' => $p['nonce'] ?? '', 'sid' => $p['sid'] ?? '', 'X-Forwarded-For' => $RUN_IP));
$rt = (string) ($sv['json']['resume_token'] ?? '');
$H->fresh_jar();
$prep = $H->prepare($TD['form_id']);
$p = (array) $prep['json'];
$ld = $H->http('POST', '/wp-json/Emsfb/v1/forms/draft/load', array('form_id' => $TD['form_id'], 'resume_token' => $rt), array('X-WP-Nonce' => $p['nonce'] ?? '', 'sid' => $p['sid'] ?? '', 'X-Forwarded-For' => $RUN_IP));
t('S25: the draft gives back the start token; the answers come back without it', array($ld['json']['tl_token'] ?? null, count((array) ($ld['json']['rows'] ?? array())), strpos(json_encode($ld['json']['rows'] ?? array()), 'efb_tl')), array($tok, 1, false));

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
