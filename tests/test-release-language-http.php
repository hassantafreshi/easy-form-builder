<?php
/**
 * What goes out when an entry comes back ("Not spam", Restore), on the real WordPress (efb_entries_bulk_Emsfb):
 *
 *  - in the site's language, whatever language the owner's profile has: the visitor gets these e-mails too;
 *  - an entry held only for being sent fast that went from Spam to the trash: Restore sends what its held send skipped,
 *    once, as "Not spam" does (its places too); an entry that was not waiting sends nothing;
 *  - a reply whose entry number is not a plain number gets a normal answer (forms/response/add).
 *
 * Run (the e2e site, under the e2e lock): php tests/test-release-language-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!glob($H->site . '/wp-content/languages/admin-fa_IR.mo')) { echo "[SKIP] fa_IR is not installed\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG', 'usermeta:locale'));
$profile = function ($l) use ($H) {
	shell_exec(implode(' ', array_map('escapeshellarg', array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', dirname(__DIR__) . '/tests/e2e-wp/ctl-l10n.php', 'admin-locale', $l, '--path=' . $H->site, '--allow-root')))) . ' 2>/dev/null');
};

$LOG = sys_get_temp_dir() . '/efb-release-language-' . getmypid() . '.log';
register_shutdown_function(function () use ($LOG) { @unlink($LOG); });
file_put_contents($LOG, '');
@chmod($LOG, 0666);
// Each e-mail is written down instead of sent: who, the letters of the subject, the direction of the page.
$H->temp_mu('efb-release-language-' . getmypid() . '.php', '<?php
add_filter("pre_wp_mail", function ($p, $a) { foreach ((array) $a["to"] as $to) file_put_contents(' . var_export($LOG, true) . ', strtolower($to) . (preg_match("/[\x{0600}-\x{06FF}]/u", $a["subject"]) ? " fa" : " en") . (preg_match("/dir=.rtl|direction:\s*rtl/i", $a["message"]) ? " rtl" : " ltr") . "\n", FILE_APPEND | LOCK_EX); return true; }, PHP_INT_MAX, 2);
');

$H->ctl('plan', '3');
$H->ctlb('rl-reset');
$H->ctl('locale', '');
$support = 'support-rl@example.test';
$H->ctl('f12-setting', 'scaptcha=&spam_min_time=0&reply_rl_track=100&reply_rl_ip=0&emailSupporter=' . rawurlencode($support));
$OWNER = 'owner-rl@example.test';
$VIS = 'visitor-rl@example.test';
$F = $H->ctl('f03-form', 'Release language', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'), array('key' => 'em', 'type' => 'email', 'name' => 'E-mail'))), 'sendEmail=1&email=' . rawurlencode($OWNER));
$fid = (int) $F['form_id'];
$H->ctl('f14-form-key', (string) $fid, 'email_to', json_encode($F['ids']['em']));
$seed = function ($st, $held = false) use ($H, $F, $fid, $VIS) {
	$E = $H->ctl('f14-seed', (string) $fid, json_encode(array(
		array('id_' => $F['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'A person'),
		array('id_' => $F['ids']['em'], 'name' => 'E-mail', 'type' => 'email', 'value' => $VIS))), "entry_status={$st}&read_=1");
	if ($held) $H->ctl('spam-hold', (string) $E['msg_id']);
	return $E;
};
$sent = function ($wait = 0) use ($LOG) {
	for ($i = 0; $i < 40; $i++) { $l = array_values(array_filter(explode("\n", (string) file_get_contents($LOG)), 'strlen')); if (count($l) >= $wait) break; usleep(250000); }
	usleep(700000);
	$l = array_values(array_filter(explode("\n", (string) file_get_contents($LOG)), 'strlen'));
	file_put_contents($LOG, '');
	sort($l);
	return $l;
};
$all = function ($k) use ($OWNER, $support, $VIS) { return array("{$OWNER} {$k}", "{$support} {$k}", "{$VIS} {$k}"); };

$H->fresh_jar();
$p = $H->prepare(0);
$S = (array) $p['json'];
$post = function ($E, $id = null) use ($H, $S) {
	$msg = json_encode(array(array('id_' => 'message', 'name' => 'message', 'type' => 'text', 'amount' => 0, 'value' => 'Reply ' . bin2hex(random_bytes(3)), 'by' => '', 'session' => '')));
	return $H->http('POST', '/wp-json/Emsfb/v1/forms/response/add', array('id' => $id === null ? (string) $E['msg_id'] : $id, 'track' => $E['track'], 'message' => $msg, 'sid' => $S['sid'] ?? '', 'user_type' => 'user', 'sc' => '', 'page_id' => 0, 'valid' => '', 'efb_hp' => '', 'type' => 'form',
		'request_id' => EfbF11Http::uuid(), 'runtime_token' => $S['runtime_token'] ?? ''), array('X-WP-Nonce' => $S['nonce'] ?? '', 'sid' => $S['sid'] ?? '', 'form-id' => '0'));
};
$reply = function ($E) use ($post) { return !empty(EfbF11Http::answer($post($E))['success']); };

$adm = new EfbF12bHttp();
$adm->auto = false;
$nonce = $adm->admin();
$bulk = function ($op, ...$E) use ($adm, $nonce, $fid) {
	$r = $adm->ajax(array('action' => 'efb_entries_bulk_Emsfb', 'nonce' => $nonce, 'op' => $op, 'form_id' => $fid, 'ids' => json_encode(array_map(function ($e) { return (int) $e['msg_id']; }, $E))));
	return (array) ($r['json']['data'] ?? array());
};

echo "--- an English site, the owner's profile in Persian ---\n";
$N = $seed(0);
t('a reply to a normal entry, as a visitor sends it', array($reply($N), $sent(3)), array(true, $all('en ltr')));
$profile('fa_IR');
foreach (array(array(1, 'unspam'), array(2, 'restore')) as $c) {
	$E = $seed($c[0]);
	$reply($E);
	t("{$c[1]}: the waiting reply is told in the site's language", array($sent(), $bulk($c[1], $E)['done'] ?? 0, $sent(3)), array(array(), 1, $all('en ltr')));
}
$E = $seed(1, true);
t('"Not spam" on an entry sent too fast: in the site\'s language', array($bulk('unspam', $E)['done'] ?? 0, $sent(3)), array(1, $all('en ltr')));
$H->ctl('f14-form-key', (string) $fid, 'lim_total', '1');
$E = $seed(1, true);
$d = $bulk('unspam', $E);
t('the form is full: the owner reads why, nothing is sent', array(count($d['release_notes'] ?? array()), $sent()), array(1, array()));
$H->ctl('f14-form-key', (string) $fid, 'lim_total', 'null');

echo "--- a Persian site, the owner's profile in English ---\n";
$H->ctl('locale', 'fa_IR');
$profile('en_US');
$E = $seed(1, true);
$reply($E);
$sent();
$bulk('unspam', $E);
$g = $sent(6);
$w = array_merge($all('fa rtl'), $all('fa rtl'));
sort($w);
t('the entry and its waiting reply: both in Persian, each once', $g, $w);
$H->ctl('locale', '');
$profile('-');

echo "--- held for being fast, from Spam to the trash, then restored ---\n";
$E = $seed(1, true);
$bulk('trash', $E);
t('moved to the trash: nobody is told', $sent(), array());
$bulk('restore', $E);
t('restored: everybody is told, once', $sent(3), $all('en ltr'));
$bulk('trash', $E);
$bulk('restore', $E);
$bulk('spam', $E);
$bulk('trash', $E);
$bulk('restore', $E);
t('away and back again: nothing more', $sent(), array());
$E = $seed(0);
$bulk('trash', $E);
$bulk('restore', $E);
$bulk('spam', $E);
$bulk('trash', $E);
$bulk('restore', $E);
t('an entry that was not waiting: nothing is sent', $sent(), array());
$H->ctl('f14-form-key', (string) $fid, 'lim_total', '1');
$E = $seed(1, true);
$bulk('trash', $E);
$d = $bulk('restore', $E);
t('restored into a full form: kept, the owner reads why, nothing is sent', array((int) ($d['done'] ?? 0), count($d['release_notes'] ?? array()), $sent()), array(1, 1, array()));
$H->ctl('f14-form-key', (string) $fid, 'lim_total', 'null');

echo "--- the entry number of a reply ---\n";
$E = $seed(0);
$ans = array();
foreach (array('x', '0,0', '-1') as $id) { $r = $post($E, $id); $ans[] = array($r['status'], (EfbF11Http::answer($r))['success'] ?? null); }
t('not an entry number: a normal answer that says no', $ans, array_fill(0, 3, array(200, false)));
$r = $post($E, $E['msg_id'] . ',0');
t('a number with a comma after it: a normal answer', array($r['status'], is_bool(EfbF11Http::answer($r)['success'] ?? null)), array(200, true));
$sent();

$H->ctl('f14-clear', (string) $fid);
$H->ctl('f12-delete-form', (string) $fid);
efb_done();
