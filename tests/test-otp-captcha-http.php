<?php
/**
 * F12b scenario row 19 on the real WordPress: the F02 send-code request (Emsfb/v1/verify/send) of a form protected by
 * an invisible CAPTCHA carries its token for the action efb_otp, checked before any SMS is sent. The SMS path itself
 * is untouched (the WP SMS stand-in records what it was asked to send).
 *
 *  - reCAPTCHA v3: no token → efb_captcha_missing, nothing sent; a token for another action (efb_submit) →
 *    efb_captcha_action; a low score → efb_captcha_low_score (never "spam" here); a good efb_otp token → the code is
 *    sent; the same token again from another request → efb_captcha_replay;
 *  - reCAPTCHA v2 invisible: no token → refused; a token → sent;
 *  - a visible widget (v2 checkbox), F02 phase 2: asked for before any SMS too (no token → efb_captcha_missing); a
 *    solved token → sent with a pass (captcha_pass); the pass covers the next code request of the session and the
 *    form's final submit once (efb_captcha_pre_verify), never another session's submit;
 *  - CAPTCHA off on the form: not asked; the hidden field still refuses as before.
 *
 * Run (the e2e site, under the e2e lock): php tests/test-otp-captcha-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG')); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.

$plan0 = (string) ($H->ctl('state')['emsfb_pro'] ?? '3');
$H->ctl('plan', '3');
$H->ctlb('mu');
$H->ctlb('mock', '1');
$H->ctlb('rl-reset');
$H->ctl('f02-mu');
$H->ctl('set-option', 'efb_e2e_f02_plan', '1');
$H->ctl('addon-flag', 'AdnSS', '1');
$H->ctl('f02-wpsms', '1', 'ok');
$H->ctl('f02-settings', json_encode(array('sms' => array('allowed_countries' => array('ir')))));
$H->ctl('f12-setting', 'siteKey=e2e-v2-site-placeholder&secretKey=e2e-v2-secret-placeholder&rciSiteKey=e2e-v2i-site-placeholder&rciSecretKey=e2e-v2i-secret-placeholder&rc3SiteKey=e2e-v3-site-placeholder&rc3SecretKey=e2e-v3-secret-placeholder&rc3Threshold=0.5&spam_min_time=0&spam_honeypot=1&captcha_provider=recaptcha_v2');
$mob = array(array('key' => 'mb', 'type' => 'mobile', 'name' => 'Mobile', 'otp_enabled' => '1', 'otp_channel' => 'sms', 'otp_required_when' => 'always'), array('key' => 'nm', 'type' => 'text', 'name' => 'Name'));
$F = array(
	'v3' => $H->ctl('f03-form', 'F12b otp v3', json_encode($mob), 'captcha=1&captcha_provider=recaptcha_v3'),
	'v2i' => $H->ctl('f03-form', 'F12b otp v2i', json_encode($mob), 'captcha=1&captcha_provider=recaptcha_v2i'),
	'v2' => $H->ctl('f03-form', 'F12b otp v2', json_encode($mob), 'captcha=1&captcha_provider=recaptcha_v2'),
	'v2f' => $H->ctl('f03-form', 'F02 otp v2 filled', json_encode(array(array_merge($mob[0], array('otp_required_when' => 'filled')), $mob[1])), 'captcha=1&captcha_provider=recaptcha_v2'),
	'off' => $H->ctl('f03-form', 'F12b otp off', json_encode($mob), ''),
);
$sent = function () use ($H) { $l = $H->ctl('f02-sms'); return is_array($l) ? count($l) : -1; };
$send = function ($k, $extra = array()) use ($H, $F) {
	$fid = (int) $F[$k]['form_id'];
	$H->ctl('f02-rows', (string) $fid, 'reset');
	$H->fresh_jar();
	$p = $H->prepare($fid);
	$body = array_merge(array('form_id' => $fid, 'field_id' => $F[$k]['ids']['mb'], 'runtime_token' => $p['json']['runtime_token'], 'destination' => '+98912' . random_int(1000000, 9999999), 'channel' => 'sms', 'efb_hp' => ''), $extra);
	$r = $H->http('POST', '/wp-json/Emsfb/v1/verify/send', $body, array('X-WP-Nonce' => $p['json']['nonce'], 'sid' => $p['json']['sid']));
	return is_array($r['json']) ? $r['json'] : array();
};
$tok = function ($ans = array()) { return EfbF12bHttp::tok($ans); };
$H->ctl('f02-sms', 'clear');

echo "--- reCAPTCHA v3 ---\n";
$a = $send('v3');
t('no token: efb_captcha_missing, no SMS sent', array($a['success'] ?? null, $a['code'] ?? '', $sent()), array(false, 'efb_captcha_missing', 0));
$a = $send('v3', array('captcha' => $tok(array('score' => 0.9, 'action' => 'efb_submit'))));
t('a token of the form\'s own action (efb_submit): efb_captcha_action, nothing sent', array($a['code'] ?? '', $sent()), array('efb_captcha_action', 0));
$a = $send('v3', array('captcha' => $tok(array('score' => 0.1, 'action' => 'efb_otp'))));
t('a low score: efb_captcha_low_score (refused, never "spam"), nothing sent', array($a['code'] ?? '', $sent()), array('efb_captcha_low_score', 0));
$good = $tok(array('score' => 0.9, 'action' => 'efb_otp'));
$a = $send('v3', array('captcha' => $good, 'request_id' => EfbF11Http::uuid()));
t('a good efb_otp token: the code is sent (one SMS through the WP SMS bridge)', array($a['success'] ?? null, $sent()), array(true, 1));
$a = $send('v3', array('captcha' => $good, 'request_id' => EfbF11Http::uuid()));
t('the same token from another request: efb_captcha_replay', array($a['code'] ?? '', $sent()), array('efb_captcha_replay', 1));
$calls = $H->ctlb('calls');
$last = is_array($calls) && $calls ? end($calls) : array();
t('siteverify was asked on Google (keys only, never a secret value in the log)', array(strpos((string) ($last['url'] ?? ''), 'google.com/recaptcha/api/siteverify') !== false, in_array('secret', (array) ($last['keys'] ?? array()), true)), array(true, true));

echo "--- reCAPTCHA v2 invisible ---\n";
$a = $send('v2i');
t('no token: refused (efb_captcha_missing)', array($a['code'] ?? '', $sent()), array('efb_captcha_missing', 1));
$a = $send('v2i', array('captcha' => $tok()));
t('a token: sent', array($a['success'] ?? null, $sent()), array(true, 2));

echo "--- visible widget (F02 phase 2: one solve for the code and the submit) / CAPTCHA off ---\n";
$a = $send('v2');
t('a visible v2 checkbox without a token: efb_captcha_missing with the friendly text, no SMS', array($a['code'] ?? '', $a['message'] ?? '', $sent()), array('efb_captcha_missing', 'Complete the security check first, then we will send your code.', 2));
$fid2 = (int) $F['v2']['form_id'];
$H->ctl('f02-rows', (string) $fid2, 'reset');
$H->fresh_jar();
$p2 = $H->prepare($fid2);
$hdr = array('X-WP-Nonce' => $p2['json']['nonce'], 'sid' => $p2['json']['sid']);
$body = function ($extra) use ($fid2, $F, $p2) { return array_merge(array('form_id' => $fid2, 'field_id' => $F['v2']['ids']['mb'], 'runtime_token' => $p2['json']['runtime_token'], 'destination' => '+98912' . random_int(1000000, 9999999), 'channel' => 'sms', 'efb_hp' => ''), $extra); };
$a = $H->http('POST', '/wp-json/Emsfb/v1/verify/send', $body(array('captcha' => $tok(), 'request_id' => EfbF11Http::uuid())), $hdr)['json'];
$pass = is_array($a) ? (string) ($a['captcha_pass'] ?? '') : '';
t('a solved v2 token: sent, a signed pass back (efbvp1.…, 1200 s)', array($a['success'] ?? null, $sent(), strpos($pass, 'efbvp1.') === 0, $a['captcha_pass_ttl'] ?? 0), array(true, 3, true, 1200));
$b2 = $body(array('captcha_pass' => $pass));
$a = $H->http('POST', '/wp-json/Emsfb/v1/verify/send', $b2, $hdr)['json'];
t('the pass on the next code request of the session (another number): sent without a new solve', array($a['success'] ?? null, $sent()), array(true, 4));
// The final submit: a form whose mobile field is optional ("when filled"), so only the CAPTCHA decides.
$fx = (int) $F['v2f']['form_id'];
$H->fresh_jar();
$pa = $H->prepare($fx);
$ha = array('X-WP-Nonce' => $pa['json']['nonce'], 'sid' => $pa['json']['sid']);
$a = $H->http('POST', '/wp-json/Emsfb/v1/verify/send', array('form_id' => $fx, 'field_id' => $F['v2f']['ids']['mb'], 'runtime_token' => $pa['json']['runtime_token'], 'destination' => '+98912' . random_int(1000000, 9999999), 'channel' => 'sms', 'efb_hp' => '', 'captcha' => $tok(), 'request_id' => EfbF11Http::uuid()), $ha)['json'];
$px = is_array($a) ? (string) ($a['captcha_pass'] ?? '') : '';
$rows = array(array('id_' => $F['v2f']['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'Visitor'));
$jarA = $H->jar;
$H->jar = sys_get_temp_dir() . '/efb-f11-jar-b-' . getmypid();
$other = EfbF11Http::answer($H->submit($fx, $rows, array('valid' => $px)));
@unlink($H->jar);
$H->jar = $jarA;
t('the pass in another session\'s submit: refused by the CAPTCHA check (efb_captcha_expired, "complete it again")', array($other['success'] ?? null, $other['code'] ?? ''), array(false, 'efb_captcha_expired'));
$H->fresh_jar();
$pa = $H->prepare($fx);
$ha = array('X-WP-Nonce' => $pa['json']['nonce'], 'sid' => $pa['json']['sid']);
$a = $H->http('POST', '/wp-json/Emsfb/v1/verify/send', array('form_id' => $fx, 'field_id' => $F['v2f']['ids']['mb'], 'runtime_token' => $pa['json']['runtime_token'], 'destination' => '+98912' . random_int(1000000, 9999999), 'channel' => 'sms', 'efb_hp' => '', 'captcha' => $tok(), 'request_id' => EfbF11Http::uuid()), $ha)['json'];
$px = is_array($a) ? (string) ($a['captcha_pass'] ?? '') : '';
$ans = EfbF11Http::answer($H->submit($fx, $rows, array('valid' => $px), $pa));
t('the final submit of the same session with the pass in place of the widget token: stored (one solve for the code and the submit)', array($ans['success'] ?? null, strpos($px, 'efbvp1.') === 0), array(true, true));
$a = $send('off');
t('CAPTCHA off: sent', array($a['success'] ?? null, $sent()), array(true, 7));
$a = $send('off', array('efb_hp' => 'http://bot.example'));
t('the hidden field filled still refuses (efb_spam_rejected)', array($a['code'] ?? '', $sent()), array('efb_spam_rejected', 7));

foreach ($F as $f) $H->ctl('f12-delete-form', (string) $f['form_id']);
$H->ctl('f02-wpsms', '0');
$H->ctl('set-option', 'efb_e2e_f02_plan', 'del');
$H->ctl('addon-flag', 'AdnSS', '0');
$H->ctlb('mock', '0');
$H->ctl('f12-setting', 'siteKey=del&secretKey=del&rciSiteKey=del&rciSecretKey=del&rc3SiteKey=del&rc3SecretKey=del&rc3Threshold=del&captcha_provider=del');
$H->ctl('plan', $plan0 !== '' ? $plan0 : '3');
efb_done();
