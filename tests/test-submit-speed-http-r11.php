<?php
/**
 * QA r11 (owner: a text form is sent and confirmed in under 3 seconds), on the real WordPress over HTTP
 * (tests/f11-http-lib.php, the e2e site). A test mu-plugin makes every wp_mail() take 2.5 s (a slow SMTP host) and
 * records it instead of sending.
 *
 *  - a text-only form (3 fields) with the form's own address and the site's support address: the visitor's answer
 *    arrives before any e-mail is handed to the mailer (under 1.5 s while the two e-mails take 5 s), the entry is
 *    stored, and both e-mails still go out after the answer (none lost);
 *  - the same with 10 text fields;
 *  - a password recovery request: it sent its e-mail before answering, so the visitor waited for the SMTP host
 *    (and an address with an account answered measurably slower than one without). Now it answers first and the
 *    e-mail goes out after the answer, still exactly one;
 *  - an address without an account: the same answer, no e-mail.
 *
 * The answer time is the full HTTP answer as a browser gets it (the body is complete per Content-Length). On a host
 * that holds the whole output until the script ends (php-cgi behind mod_fcgid or IIS, some proxies), the visitor still
 * waits for the e-mails: the test site (PHP's built-in server) releases the answer as PHP-FPM and LiteSpeed do.
 *
 * Run (the e2e site, under the e2e lock): php tests/test-submit-speed-http-r11.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$GLOBALS['efb_pass'] = 0; $GLOBALS['efb_fail'] = 0;

$H->keep_site(); // QA r17 T4 (decision 23 on test sites): the settings row it saves is put back, byte for byte, when it ends, also after a kill
$mu_dir = rtrim($H->site, '/') . '/wp-content/mu-plugins';
$mu = $mu_dir . '/efb-t-slowmail-r11-' . getmypid() . '.php';
@mkdir($mu_dir, 0777, true);
$H->temp_mu($mu, '<?php
// QA r11 test only (tests/test-submit-speed-http-r11.php): every wp_mail() takes efb_t_slowmail_ms and is recorded, not sent.
add_filter("pre_wp_mail", function ($pre, $atts) {
	$ms = (int) get_option("efb_t_slowmail_ms", 0);
	if ($ms <= 0) return $pre;
	$start = microtime(true);
	usleep($ms * 1000);
	global $wpdb;
	$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", "efb_t_r11mail_" . str_replace(".", "", uniqid("", true)), wp_json_encode(array("to" => $atts["to"], "subject" => (string) $atts["subject"], "start" => $start, "end" => microtime(true))), "off"));
	return true;
}, 0, 2);
');
// The recorded e-mails (one option each, so parallel requests never overwrite each other).
$read_mails = function () use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', 'global $wpdb; echo wp_json_encode(array_map(function ($v) { return json_decode($v, true); }, $wpdb->get_col("SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_t\\\\_r11mail\\\\_%\' ORDER BY option_id")));', '--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$lines = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	$j = json_decode($lines ? end($lines) : '[]', true);
	return is_array($j) ? $j : array();
};
$clear_mails = function () use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_t\\\\_r11mail\\\\_%\'");', '--path=' . $H->site, '--allow-root'));
	shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
};
$wait_mails = function ($n, $secs = 20) use ($read_mails) {
	$end = microtime(true) + $secs;
	do { $m = $read_mails(); if (count($m) >= $n) return $m; usleep(250000); } while (microtime(true) < $end);
	return $read_mails();
};
$timed = function ($fn) { $t = microtime(true); $r = $fn(); return array($r, (int) round((microtime(true) - $t) * 1000)); };

$H->ctl('plan', '3');
$was = $H->ctl('f12-setting', '');
$H->ctl('f12-setting', 'spam_min_time=0&spam_honeypot=1');
$clear_mails();
$H->ctl('set-option', 'efb_t_slowmail_ms', '2500');
$forms = array();
try {
	foreach (array(3, 10) as $n) {
		$fields = array();
		for ($i = 1; $i <= $n; $i++) $fields[] = array('key' => 'f' . $i, 'type' => $i === $n ? 'textarea' : 'text', 'name' => 'Field ' . $i);
		$F = $H->ctl('f03-form', "R11 speed {$n}", json_encode($fields), 'email=owner-r11%40example.test');
		$fid = (int) $F['form_id'];
		$forms[] = $fid;
		$rows = array();
		foreach ($F['ids'] as $k => $id) $rows[] = array('id_' => $id, 'name' => $k, 'type' => $k === 'f' . $n ? 'textarea' : 'text', 'value' => 'Answer ' . $k);
		$prep = $H->prepare($fid);
		$clear_mails();
		list($r, $ms) = $timed(function () use ($H, $fid, $rows, $prep) { return $H->submit($fid, $rows, array('efb_hp' => ''), $prep); });
		$a = EfbF11Http::answer($r);
		$at_answer = count($read_mails());
		t("{$n} text fields: the visitor's answer is a success with a confirmation code", array(!empty($a['success']), isset($a['track']) && $a['track'] !== ''), array(true, true));
		t("{$n} text fields: answered in under 1.5 s while the e-mails take 2.5 s each ({$ms} ms)", $ms < 1500, true);
		t("{$n} text fields: no e-mail was finished before the answer", $at_answer, 0);
		$e = $H->ctl('f14-entries', (string) $fid);
		t("{$n} text fields: the entry is stored", is_array($e) && count($e) === 1 && (int) $e[0]['entry_status'] === 0, true);
		$m = $wait_mails(2);
		$to = array();
		foreach ($m as $x) foreach ((array) $x['to'] as $addr) $to[] = $addr;
		sort($to);
		t("{$n} text fields: after the answer both e-mails still go out (the form's address and the site's support address), none lost", in_array('owner-r11@example.test', $to, true) && count($m) >= 2, true);
	}

	// QA r17 T4: the entries' last e-mails (2.5 s each, one after another) can still be on their way; wait until no new
	// one has come for 3 s, so none of them is counted as the recovery e-mail.
	$settle_end = microtime(true) + 20; $settle_n = -1; $settle_at = microtime(true);
	while (microtime(true) < $settle_end) { $c = count($read_mails()); if ($c !== $settle_n) { $settle_n = $c; $settle_at = microtime(true); } elseif (microtime(true) - $settle_at >= 3) break; usleep(250000); }
	echo "--- password recovery ---\n";
	$H->ctlb('rl-reset', 'rcvr');
	$U = $H->ctlb('user', 'efb_r11_recover');
	$um = $U['login'] . '@example.test'; // QA r20 T2: the account the helper used
	$L = $H->ctlb('auth-form', 'login', 'captcha=');
	$forms[] = (int) $L['form_id'];
	$rec = function ($email) use ($H, $L) {
		$H->fresh_jar();
		return EfbF11Http::answer($H->submit((int) $L['form_id'], array(array('value' => $email)), array('type' => 'recovery', 'efb_hp' => '', 'value' => json_encode(array('email' => $email)))));
	};
	$clear_mails();
	list($a, $ms) = $timed(function () use ($rec, $um) { return $rec($um); });
	$at_answer = count($read_mails());
	t('recovery for an address with an account: the usual answer', !empty($a['success']), true);
	t("recovery: answered in under 1.5 s while the e-mail takes 2.5 s ({$ms} ms)", $ms < 1500, true);
	t('recovery: the e-mail was not sent before the answer', $at_answer, 0);
	$m = $wait_mails(1);
	t('recovery: after the answer exactly one e-mail goes out, to that address', array(count($m), isset($m[0]['to']) ? (array) $m[0]['to'] : array()), array(1, array($um)));
	$clear_mails();
	list($b, $ms2) = $timed(function () use ($rec) { return $rec('nobody-r11@example.invalid'); });
	usleep(3000000);
	t('recovery for an address without an account: the same answer, no e-mail', array(!empty($b['success']), $b['m'] ?? '', array_map(function ($x) { return array((array) $x['to'], $x['subject']); }, $read_mails())), array(true, $a['m'] ?? '', array()));
	t("…and the two answers take about as long (within 1 s: {$ms} ms / {$ms2} ms)", abs($ms - $ms2) < 1000, true);
	$H->ctlb('user-del', $U['login']);
	$H->ctlb('rl-reset', 'rcvr');
} finally {
	$H->ctl('set-option', 'efb_t_slowmail_ms', 'del');
	@unlink($mu);
	$clear_mails();
	$H->ctl('f12-setting', 'spam_min_time=' . rawurlencode((string) ($was['spam_min_time'] ?? 'del')) . '&spam_honeypot=' . rawurlencode((string) ($was['spam_honeypot'] ?? 'del')));
	foreach ($forms as $fid) $H->ctl('f12-delete-form', (string) $fid);
}
efb_done();
