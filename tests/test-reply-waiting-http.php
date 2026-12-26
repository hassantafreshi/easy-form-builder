<?php
/**
 * A visitor's reply to an entry that waits in Spam or in the trash, on the real WordPress (forms/response/add):
 *
 *  - the visitor gets the same answer as always and the reply is stored with its entry (text and file rows), but nobody
 *    is notified on any channel while the entry waits: e-mail (form's address, support address, visitor), SMS, Telegram,
 *    Google Sheets, webhooks and the add-ons that listen to them;
 *  - the list of the tab says there is a new reply (read_ 3), the entry's history too;
 *  - "Not spam" / Restore: the skipped notifications go out once, however many replies wait; a second time: nothing;
 *  - at most 20 replies wait with one entry; the answer says there are too many, nothing is stored;
 *  - staff reply to a waiting entry as before; a reply to a normal entry notifies everybody at once, as before;
 *  - "Not spam" on an entry whose places are full sends nothing (as for the entry itself), its reply stays unread.
 *
 * Run (the e2e site, under the e2e lock): php tests/test-reply-waiting-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG'));
$sms = is_file(dirname(__DIR__) . '/vendor/smssended/smsefb.php');

$LOG = sys_get_temp_dir() . '/efb-reply-waiting-' . getmypid() . '.log';
register_shutdown_function(function () use ($LOG) { @unlink($LOG); });
file_put_contents($LOG, '');
@chmod($LOG, 0666);
// Every channel of a reply, written down instead of sent. The SMS add-on's own table is answered from here.
$H->temp_mu('efb-reply-waiting-' . getmypid() . '.php', '<?php
$efb_rw = function ($l) { file_put_contents(' . var_export($LOG, true) . ', $l . "\n", FILE_APPEND | LOCK_EX); };
add_filter("pre_wp_mail", function ($p, $a) use ($efb_rw) { foreach ((array) $a["to"] as $to) $efb_rw("mail " . strtolower($to)); return true; }, PHP_INT_MAX, 2);
foreach (array("efb_3rd_party_telegram_notify" => "telegram", "efb_3rd_party_google_sheet_sync" => "sheet", "efb_after_form_integration" => "webhook") as $h => $n) add_action($h, function ($c) use ($efb_rw, $n) { $efb_rw($n . " " . $c["event_type"]); });
// The listeners above stand in for the Google Sheets and Telegram add-ons: an installed add-on has no link for this form.
add_filter("efb_shield_side_effect_has_work", function () { return true; }, 99);
' . ($sms ? 'add_filter("pre_option_emsfb_addon_AdnSS", function () { return 2; });
add_filter("query", function ($q) { return strpos($q, "emsfb_sms_contact WHERE form_id") === false ? $q : "SELECT 1 AS id, \'+15005550006\' AS admin_numbers, \'got it\' AS recived_message_noti_user, \'new\' AS new_message_noti_user, \'\' AS new_message_noti_admin, \'reply\' AS new_response_noti"; });
add_filter("efb_shield_allow_side_effect", function ($ok, $c = array()) use ($efb_rw) { if (($c["channel"] ?? "") !== "sms") return $ok; $efb_rw("sms " . $c["event"]); return false; }, PHP_INT_MAX, 2);' : ''));

$H->ctl('plan', '3');
$H->ctlb('rl-reset');
$support = 'support-rw@example.test';
$H->ctl('f12-setting', 'scaptcha=&spam_min_time=0&dsupfile=1&reply_rl_track=100&reply_rl_ip=0&sms_config=wpsms&emailSupporter=' . rawurlencode($support));
$OWNER = 'owner-rw@example.test';
$VIS = 'visitor-rw@example.test';
$F = $H->ctl('f03-form', 'Reply waiting', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'), array('key' => 'em', 'type' => 'email', 'name' => 'E-mail'))), 'sendEmail=1&smsnoti=1&email=' . rawurlencode($OWNER));
$fid = (int) $F['form_id'];
$H->ctl('f14-form-key', (string) $fid, 'email_to', json_encode($F['ids']['em']));
if ($sms) $H->ctl('f14-form-key', (string) $fid, 'smsnoti', '1');
$seed = function ($st, $read = 1) use ($H, $F, $VIS) {
	return $H->ctl('f14-seed', (string) $F['form_id'], json_encode(array(
		array('id_' => $F['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'A person'),
		array('id_' => $F['ids']['em'], 'name' => 'E-mail', 'type' => 'email', 'value' => $VIS))), "entry_status={$st}&read_={$read}");
};
$row = function ($E) use ($H, $fid) { foreach ((array) $H->ctl('f14-entries', (string) $fid) as $r) if ((int) $r['msg_id'] === (int) $E['msg_id']) return $r; return array(); };
$count = function ($E) use ($H) { return count((array) $H->ctl('replies', (string) $E['msg_id'])); };
$waits = function ($E) use ($H) { return count(array_filter((array) $H->ctl('f14-log', (string) $E['msg_id']), function ($l) { return $l['action'] === 'reply'; })); };
$sent = function ($wait = 0) use ($LOG) {
	for ($i = 0; $i < 40; $i++) { $l = array_values(array_filter(explode("\n", (string) file_get_contents($LOG)), 'strlen')); if (count($l) >= $wait) break; usleep(250000); }
	if ($wait) { usleep(700000); $l = array_values(array_filter(explode("\n", (string) file_get_contents($LOG)), 'strlen')); }
	file_put_contents($LOG, '');
	sort($l);
	return $l;
};
$ALL = array('mail ' . $OWNER, 'mail ' . $support, 'mail ' . $VIS, 'sheet received_reply', 'telegram received_reply', 'webhook received_reply');
if ($sms) $ALL[] = 'sms resppa';
sort($ALL);

$session = function () use ($H) { $H->fresh_jar(); $p = $H->prepare(0); return (array) $p['json']; };
$reply = function ($S, $E, $extra = array()) use ($H) {
	$msg = json_encode(array(array('id_' => 'message', 'name' => 'message', 'type' => 'text', 'amount' => 0, 'value' => 'Reply ' . bin2hex(random_bytes(3)), 'by' => '', 'session' => '')));
	return EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/response/add', array_merge(array('id' => (string) $E['msg_id'], 'track' => $E['track'], 'message' => $msg, 'sid' => $S['sid'] ?? '', 'user_type' => 'user', 'sc' => '', 'page_id' => 0, 'valid' => '', 'efb_hp' => '', 'type' => 'form',
		'request_id' => EfbF11Http::uuid(), 'runtime_token' => $S['runtime_token'] ?? ''), $extra), array('X-WP-Nonce' => $S['nonce'] ?? '', 'sid' => $S['sid'] ?? '', 'form-id' => '0')));
};
/** The keys and texts of an answer, without what differs for each entry. */
$shape = function ($a) { unset($a['track'], $a['nonce_msg']); if (!empty($a['date'])) $a['date'] = 'a date'; // the minute may change
	 ksort($a); return $a; };

echo "--- a normal entry: everybody is told at once, as before ---\n";
$S = $session();
$N = $seed(0);
$ok = $reply($S, $N);
t('the reply is stored', array(!empty($ok['success']), $count($N)), array(true, 1));
t('every channel once' . ($sms ? '' : ' (SMS add-on not linked: not checked)'), $sent(count($ALL)), $ALL);
t('the entry has a new reply; nothing waits', array((int) $row($N)['read_'], $waits($N)), array(3, 0));

$adm = new EfbF12bHttp();
$adm->auto = false;
$adm->admin();
$p = $adm->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false);
$nonce = preg_match('/efb_var\s*=\s*\{[^;]*?"nonce":"([a-f0-9]+)"/', $p['body'], $m) ? $m[1] : '';
$bulk = function ($op, $E) use ($adm, $nonce, $fid) {
	$r = $adm->ajax(array('action' => 'efb_entries_bulk_Emsfb', 'nonce' => $nonce, 'op' => $op, 'form_id' => $fid, 'ids' => json_encode(array((int) $E['msg_id']))));
	return (array) ($r['json']['data'] ?? array());
};

foreach (array(array(1, 'Spam', 'unspam', 'spam'), array(2, 'the trash', 'restore', 'trash')) as $c) {
	list($st, $where, $back, $again) = $c;
	foreach (array(1, 0, 4) as $rd) {
		if ($rd !== 1 && $st === 2) continue;
		echo "--- an entry in {$where} (read_ {$rd}) ---\n";
		$E = $seed($st, $rd);
		$a = $reply($S, $E);
		t('the visitor gets the same answer as on a normal entry', $shape($a), $shape($ok));
		$reply($S, $E);
		usleep(500000);
		t('both replies are stored with the entry, which stays where it is', array($count($E), (int) $row($E)['entry_status']), array(2, $st));
		t('nobody is notified, on no channel', $sent(), array());
		t('the list says there is a new reply; the history has both', array((int) $row($E)['read_'], $waits($E)), array(3, 2));
		$d = $bulk($back, $E);
		t('it goes back to the entries', array((int) ($d['done'] ?? 0), (int) $row($E)['entry_status'], (int) $row($E)['read_']), array(1, 0, 3));
		t('now everybody is told, once for the waiting replies', $sent(count($ALL)), $ALL);
		$bulk($again, $E);
		$bulk($back, $E);
		sleep(1);
		t('away and back once more: nothing more is sent', $sent(), array());
		$reply($S, $E);
		t('the next reply is a normal one', $sent(count($ALL)), $ALL);
	}
}

echo "--- from Spam to the trash and back ---\n";
$E = $seed(1);
$reply($S, $E);
$bulk('trash', $E);
sleep(1);
t('moved to the trash: still nobody is told', $sent(), array());
$bulk('restore', $E);
t('restored: everybody once', $sent(count($ALL)), $ALL);

echo "--- how many may wait ---\n";
$E = $seed(1);
$codes = array();
for ($i = 0; $i < 21; $i++) { $a = $reply($S, $E); $codes[] = !empty($a['success']) ? 'ok' : (string) ($a['code'] ?? '?'); }
t('20 wait with the entry; the 21st: "too many", not stored', array(array_count_values($codes), end($codes), trim((string) ($a['m'] ?? '')) !== '', $count($E)), array(array('ok' => 20, 'efb_reply_rate' => 1), 'efb_reply_rate', true, 20));
t('nobody was told', $sent(), array());
$bulk('unspam', $E);
t('"Not spam": everybody once, not 20 times', $sent(count($ALL)), $ALL);
t('then the visitor can reply again', !empty($reply($S, $E)['success']), true);
$sent(count($ALL));

echo "--- a reply with a file, the entry moved to the trash while the visitor writes ---\n";
$E = $seed(0);
$S = $session();
$g = EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/response/get', array('value' => $E['track'], 'valid' => '', 'sid' => $S['sid'] ?? '', 'name' => 'tracker', 'id' => 0), array('X-WP-Nonce' => $S['nonce'] ?? '', 'sid' => $S['sid'] ?? '')));
$bulk('trash', $E);
$png = tempnam(sys_get_temp_dir(), 'efb-rw-');
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$u = EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/file/upload', array('async-upload' => new CURLFile($png, 'image/png', 'note.png'), 'pl' => 'resp', 'id' => 'resp_file_efb', 'fid' => '0', 'sid' => $S['sid'] ?? '', 'response_id' => (string) $E['msg_id'], 'response_track' => $E['track'], 'response_token' => (string) ($g['response_upload_token'] ?? '')), array('X-WP-Nonce' => $S['nonce'] ?? '', 'sid' => $S['sid'] ?? ''), false));
@unlink($png);
$url = (string) ($u['file']['url'] ?? ($u['url'] ?? ''));
$a = $reply($S, $E, array('message' => json_encode(array(
	array('id_' => 'message', 'name' => 'message', 'type' => 'text', 'amount' => 0, 'value' => 'With a file', 'by' => '', 'session' => ''),
	array('id_' => 'resp_file_efb', 'name' => 'file', 'type' => 'allformat', 'amount' => 0, 'value' => '@file@', 'url' => $url, 'session' => '')))));
$r = (array) $H->ctl('replies', (string) $E['msg_id']);
t('the reply and its file are stored', array(!empty($a['success']), count($r), $url !== '' && strpos(str_replace('\\', '', (string) ($r[0]['content'] ?? '')), basename($url)) !== false), array(true, 1, true));
if ($url === '') echo '  (upload: ' . json_encode(array($g, $u)) . ")\n";
t('nobody is told', $sent(), array());
$bulk('restore', $E);
t('restored: everybody once', $sent(count($ALL)), $ALL);

echo "--- \"Not spam\" that finds the form full ---\n";
$H->ctl('f14-form-key', (string) $fid, 'lim_total', '1');
$E = $seed(1);
$H->ctl('spam-hold', (string) $E['msg_id']);
$reply($S, $E);
$d = $bulk('unspam', $E);
sleep(1);
t('nothing is sent, as the note to the owner says; the entry shows the new reply', array(count($d['release_notes'] ?? array()), $sent(), (int) $row($E)['read_']), array(1, array(), 3));
$H->ctl('f14-form-key', (string) $fid, 'lim_total', 'null');

echo "--- staff ---\n";
$E = $seed(1);
$an = $adm->http('GET', '/wp-admin/admin-ajax.php?action=rest-nonce', null, array(), false);
$a = EfbF11Http::answer($adm->http('POST', '/wp-json/Emsfb/v1/forms/response/add', array('id' => (string) $E['msg_id'], 'track' => $E['track'], 'message' => json_encode(array(array('id_' => 'message', 'name' => 'message', 'type' => 'text', 'amount' => 0, 'value' => 'Hello', 'by' => '', 'session' => ''))), 'user_type' => 'admin', 'sc' => '', 'type' => 'form'), array('X-WP-Nonce' => trim($an['body']))));
$g = $sent(4);
t('a reply of staff to a waiting entry reaches the visitor, as before', array(!empty($a['success']), in_array('mail ' . $VIS, $g, true), in_array('telegram admin_reply', $g, true), $waits($E)), array(true, true, true, 0));

$H->ctl('f14-clear', (string) $fid);
$H->ctl('f12-delete-form', (string) $fid);
efb_done();
