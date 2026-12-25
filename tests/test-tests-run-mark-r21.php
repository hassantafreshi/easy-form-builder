<?php
/**
 * QA r21 T1 (decision 23 on test sites): a test run's requests are marked, and what no stand-in answers stays here.
 *
 *  a. A test that loads WordPress itself and posts to the site with wp_remote_post() sent requests without the run's
 *     mark: the site took them for a visitor's, so its switches and its mail capture were off for it (45 / 5 in
 *     test-upload-multi-submit-http.php). Every such file uses tests/run-mark.php (or the http libraries' mark).
 *  b. tests/run-mark.php: the process's own requests see its switches, nobody else's do; at its end, and by the next
 *     start after a kill, the switches and its record are gone.
 *  c. With the stand-in off, a run's request to a real payment provider is refused with a message that says why, through
 *     the HTTP API and with cURL used directly; so is a mail nobody captures; the end of the run says so.
 *  d. A helper call that turns a stand-in on without a run is refused (the payments after it went to the real host).
 *  e. A script that uses tests/e2e-wp/lib.js by itself is a run from its first helper call on.
 *  f. The site's e-mail log: a run and a visitor whose mails were logged at the same moment overwrote each other's row (the
 *     log is one option, read and written back), and so did the clean-up of a run. The visitor's row stays now, the run's
 *     goes with it; a run of tests/run-mark.php adds none.
 *  g. A one-off WP-Cron job of a run for one form (acl-sheet: read the sheet again) was run by the site's WP-Cron, without
 *     the run's stand-in. It waits for the run now; a job the site needs itself does not; after the run it is the site's.
 *
 * a is static; the rest needs the e2e site (tests/e2e-wp/README.md), [SKIP] otherwise. Under the e2e lock:
 *   php tests/test-tests-run-mark-r21.php
 */
$pass = 0; $fail = 0;
function t($l, $ok, $why = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $l\n"; } else { $fail++; echo "[FAIL] $l" . ($why !== '' ? ': ' . substr(is_string($why) ? $why : json_encode($why), 0, 700) : '') . "\n"; } }
function done() { global $pass, $fail; echo "\nRESULTS: {$pass} passed, {$fail} failed\n"; exit($fail ? 1 : 0); }

/* ---------------------------------------------------------------- a: static. */
$bad = array();
$n = 0;
foreach (glob(__DIR__ . '/test-*.php') as $f) {
	if ($f === __FILE__) continue;
	$c = '';
	foreach (token_get_all((string) file_get_contents($f)) as $k) $c .= is_array($k) ? (in_array($k[0], array(T_COMMENT, T_DOC_COMMENT), true) ? ' ' : $k[1]) : $k;
	if (!preg_match('/efb_(e2e_(?!site_|made_|users_|scaffold_|nq_|guest_|run_|held_|baseline)[a-z0-9_]+|test_payout_fake|mock_\w+)|mu-plugins\/efb-e2e/', $c)) continue; // names a switch or a helper mu-plugin
	$http = preg_match('/\bwp_(?:safe_)?remote_(?:get|post|request|head)\s*\(\s*(?:rest_url|home_url|site_url|admin_url|get_permalink|add_query_arg|\$)/', $c) && preg_match('/wp-load\.php|efb_test_wp_load/', $c);
	$curl = preg_match_all('/(?<!function )\bcurl_init\s*\(/', $c);
	if (!$http && !$curl) continue;
	$n++;
	if (strpos($c, 'run-mark.php') === false && ($http || $curl > substr_count($c, 'EfbF11Http::mark()'))) $bad[] = basename($f);
}
t("a. every test that sends its own requests and uses a switch, a stand-in or the mail capture marks them ($n such files)", $n >= 8 && !$bad, $bad);

/* ---------------------------------------------------------------- the site. */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard is no run itself: the runs are other processes
if ($why = $H->unavailable()) { echo "[SKIP] b - e: {$why}\n"; done(); }
putenv('EFB_E2E_KEEP_PID');
putenv('EFB_E2E_HELPER');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$id = 'rm21' . getmypid();
$tmp = sys_get_temp_dir() . '/efb-' . $id;
@mkdir($tmp, 0777, true);
register_shutdown_function(function () use ($tmp) { foreach ((array) glob("$tmp/*") as $x) @unlink($x); @rmdir($tmp); });
/** The helper records and the two switches of this guard that are on the site, as the owner's WP-CLI reads the table. */
$left = function () use ($cli, $H) {
	$o = array_values(array_filter(explode("\n", (string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; echo json_encode($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_e2e\\\\_run\\\\_%\' OR option_name IN (\'efb_e2e_capture_mail\',\'efb_e2e_f12b_mock\') ORDER BY option_name"));') . ' --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null')), 'strlen'));
	return json_decode($o ? end($o) : '', true);
};
/* What a request meets on the site: whose it is, whether it sees the mail capture and, with &ask (only for a request the
 * site counts as a run's: a visitor's would go out), what the provider's answer and a mail come to. */
$probe = '/?probe-' . $id . '=1';
$H->temp_mu("efb-guard-$id.php", "<?php\n/* TEST ONLY (tests/test-tests-run-mark-r21.php), for everybody (no efb_e2e_guest_free()). */\nadd_action('init', static function () {\n\tif (!isset(\$_GET['probe-$id'])) return;\n"
	. "\t\$o = array('run' => function_exists('efb_e2e_guest_run') ? efb_e2e_guest_run() : 0, 'capture' => get_option('efb_e2e_capture_mail', 'none'), 'in' => (string) getenv('https_proxy'));\n"
	. "\tif (isset(\$_GET['ask']) && \$o['run'] && efb_e2e_guest_free()) {\n\t\t\$r = wp_remote_post('https://api.stripe.com/v1/payment_intents', array('timeout' => 5));\n\t\t\$o['api'] = is_wp_error(\$r) ? \$r->get_error_message() : 'ANSWERED';\n"
	. "\t\t\$c = curl_init('https://payment.zarinpal.com/pg/v4/payment/request.json'); curl_setopt_array(\$c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5)); \$b = curl_exec(\$c); \$o['curl'] = false === \$b ? curl_error(\$c) : 'ANSWERED';\n"
	. "\t\tadd_action('wp_mail_failed', static function (\$e) use (&\$o) { \$o['mail'] = \$e->get_error_message(); });\n\t\tremove_all_filters('pre_wp_mail'); \$o['sent'] = wp_mail('nobody@example.org', 'guard $id', 'x');\n\t}\n"
	. "\twp_send_json(\$o);\n}, 1);\n");
sleep(3); // a web server with an opcode cache sees the new file
$visitor = function () use ($H, $probe) { for ($i = 0; $i < 3; $i++) { $V = new EfbF12bHttp(); $V->auto = false; $r = $V->http('GET', $probe . '&ask=1', null, array(), false)['json']; if (is_array($r)) break; sleep(3); } return $r; }; // a busy server may need a second try
$v = $visitor();
t('(a visitor\'s request answers the probe and is not a run\'s)', is_array($v) && 0 === $v['run'] && !isset($v['api']), $v);

/* ---------------------------------------------------------------- b, c: run-mark.php in a process that loads WordPress. */
file_put_contents("$tmp/run.php", '<?php require ' . var_export(__DIR__ . '/run-mark.php', true) . '; require ' . var_export(rtrim($H->site, '/') . '/wp-load.php', true) . '; update_option("efb_e2e_capture_mail", 1, false);'
	. ' $o = array(); foreach (array("", "&ask=1") as $q) { if ($q) delete_option("efb_e2e_capture_mail"); $o[] = json_decode(wp_remote_retrieve_body(wp_remote_get(home_url(' . var_export($probe, true) . ' . $q), array("timeout" => 40))), true); }'
	. ' $c = curl_init(home_url(' . var_export($probe, true) . ')); curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array(efb_run_mark()))); $o[] = json_decode(curl_exec($c), true);'
	. ' update_option("efb_e2e_capture_mail", 1, false); update_option("efb_e2e_f12b_mock", 1, false); if (!class_exists("EmsfbEmailHandler")) require_once EMSFB_PLUGIN_DIRECTORY . "includes/class-email-handler.php"; EmsfbEmailHandler::log_email_failure("mark-' . $id . '@example.test", "guard"); wp_clear_scheduled_hook("guard_' . $id . '", array(7)); wp_clear_scheduled_hook("guard_' . $id . '", array(8)); foreach (array(7, 8) as $n) wp_schedule_single_event(time() - 5, "guard_' . $id . '", array($n)); file_put_contents($argv[1], json_encode(array(getmypid(), $o))); while (!is_file($argv[2])) { usleep(100000); clearstatcache(); }');
$before = $left();
$start = function ($i) use ($tmp) {
	$p = proc_open(array(PHP_BINARY, "$tmp/run.php", "$tmp/ready$i", "$tmp/go$i"), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/out$i", 'w'), 2 => array('file', "$tmp/out$i", 'a')), $x);
	$end = microtime(true) + 90;
	while (!is_file("$tmp/ready$i") && microtime(true) < $end && proc_get_status($p)['running']) { usleep(100000); clearstatcache(); }
	usleep(100000);
	return array($p, json_decode((string) @file_get_contents("$tmp/ready$i"), true));
};
list($p, $r) = $start(1);
$pid = (int) ($r[0] ?? 0);
t('b. a request of the process (HTTP API, or its own cURL handle with efb_run_mark()) is the run\'s and sees its switch', $pid > 0 && $r[1][0]['run'] === $pid && (string) $r[1][0]['capture'] === '1' && $r[1][2]['run'] === $pid, $r ?: @file_get_contents("$tmp/out1"));
$v = $visitor();
t('b. a visitor meets the site as without the run', is_array($v) && 0 === $v['run'] && $v['capture'] === 'none' && $v['in'] === (string) getenv('https_proxy'), $v);
$a = (array) ($r[1][1] ?? array());
t('c. the HTTP API: a real provider is not asked, the answer says that no stand-in answered', strpos((string) ($a['api'] ?? ''), 'may not speak to api.stripe.com') !== false, $a);
t('c. cURL used directly ends at a closed port of this machine', strpos((string) ($a['curl'] ?? ''), getenv('https_proxy') ? '127.0.0.1' : 'efb-e2e-stand-in-is-off') !== false, $a);
t('c. a mail nobody captures is not sent, the error names the capture', ($a['sent'] ?? null) === false && strpos((string) ($a['mail'] ?? ''), 'efb-e2e-mail-capture-is-off') !== false, $a);
/* Of the two jobs of the run: which the site's WP-Cron would run now (wp-cron.php asks wp_get_ready_cron_jobs()), and which
 * are still on the calendar (a page load on this site can start the real WP-Cron at any time). */
$due = function ($first = '') use ($cli, $H, $id) {
	$o = array_values(array_filter(explode("\n", (string) shell_exec($cli . ' eval ' . escapeshellarg($first . ' $o = array(array(), array()); foreach (array(wp_get_ready_cron_jobs(), _get_cron_array()) as $i => $all) foreach ((array) $all as $t => $hooks) foreach (is_array($hooks) ? ($hooks["guard_' . $id . '"] ?? array()) : array() as $j) $o[$i][] = $j["args"][0]; echo json_encode($o);') . ' --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null')), 'strlen'));
	return json_decode($o ? end($o) : '', true);
};
$d = array($due(), $due('wp_next_scheduled("guard_' . $id . '", array(8));'));
t('g. the site\'s WP-Cron leaves the run\'s one-off jobs, but for one the site asked for itself', $d[0] === array(array(), array(7, 8)) && $d[1] === array(array(8), array(7, 8)), $d);
touch("$tmp/go1");
proc_close($p);
$d = $due();
t('g. after the run they are the site\'s', is_array($d) && (in_array(7, $d[0], true) || !in_array(7, $d[1], true)), $d);
$out = (string) file_get_contents("$tmp/out1");
t('c. the end of the run says what it asked for', strpos($out, 'REFUSED: this run asked api.stripe.com') !== false && strpos($out, 'REFUSED: a mail of this run was not sent') !== false, $out);
t('b. after the run its switches and its record are gone', $left() === $before, $left());
if (function_exists('posix_kill') && $pid) {
	list($p, $r) = $start(2);
	if (($r[0] ?? 0) > 0) posix_kill((int) $r[0], 9); // never 0: that is this test's own process group
	else proc_terminate($p, 9);
	proc_close($p);
	$v = $visitor();
	t('b. after a kill a visitor does not see the switches', is_array($v) && $v['capture'] === 'none', $v);
	list($p) = $start(3);
	touch("$tmp/go3");
	proc_close($p);
	t('b. the next start says what the killed run left and clears it', strpos((string) file_get_contents("$tmp/out3"), 'had left test switches on') !== false && $left() === $before, array($left(), file_get_contents("$tmp/out3")));
}

/* ---------------------------------------------------------------- d: a stand-in for nobody. */
$x = $H->ctl('set-option', 'efb_e2e_f12b_mock', '1');
t('d. a helper call that turns a stand-in on without a run is refused, the switch stays off', strpos((string) ($x['error'] ?? ''), 'REFUSED: efb_e2e_f12b_mock') === 0 && $left() === $before, array($x, $left()));

/* ---------------------------------------------------------------- e: lib.js on its own. */
if (is_dir(dirname(__DIR__) . '/node_modules/playwright') || trim((string) shell_exec('node -e "try{require(\'playwright\');console.log(1)}catch(e){}" 2>/dev/null')) === '1') {
	$js = 'const L = require(' . json_encode(__DIR__ . '/e2e-wp/lib.js') . '); (async () => { L.ctl("set-option", "efb_e2e_f12b_mock", "1"); const r = await (await fetch(L.CFG.base + ' . json_encode($probe) . ')).json(); console.log("GOT " + JSON.stringify([process.pid, r])); })();';
	$o = (string) shell_exec('cd ' . escapeshellarg(__DIR__) . ' && node -e ' . escapeshellarg($js) . ' 2>&1');
	$g = preg_match('/^GOT (.*)$/m', $o, $m) ? json_decode($m[1], true) : null;
	t('e. a script that loads lib.js by itself is a run: its requests are marked, and it is put back at its end', $g && $g[1]['run'] === $g[0] && $left() === $before, array($o, $left()));
	/* A page of a run and a payment provider: a name nobody has below the provider's domain, so nothing is asked of it. */
	foreach (array('wp-env.js', 'e2e-wp/lib.js') as $f) {
		$js = 'const L = require(' . json_encode(__DIR__ . '/' . $f) . '); (async () => { const b = await L.launch(); const c = await b.newContext(); const p = await c.newPage(); const e = {}; p.on("requestfailed", (r) => { e[new URL(r.url()).hostname.split(".")[0]] = r.failure().errorText; });'
			. ' await c.route("https://efb-standin.stripe.com/**", (r) => r.fulfill({ contentType: "text/javascript", body: "window.standin = 1" })); await p.setContent("<script src=https://efb-standin.stripe.com/v3/></" + "script><script src=https://efb-nobody.stripe.com/v3/></" + "script>", { waitUntil: "load" });'
			. ' console.log("GOT " + JSON.stringify([await p.evaluate(() => window.standin || 0), e])); await b.close(); process.exit(0); })();';
		$o = (string) shell_exec('cd ' . escapeshellarg(__DIR__) . ' && env -u https_proxy -u HTTPS_PROXY -u http_proxy -u HTTP_PROXY node -e ' . escapeshellarg($js) . ' 2>&1');
		$g = preg_match('/^GOT (.*)$/m', $o, $m) ? json_decode($m[1], true) : null;
		t("i. a page of a run never reaches a payment provider: what the test's own route() does not answer is refused and said ($f)", $g && 1 === $g[0] && array('efb-nobody' => 'net::ERR_PROXY_CONNECTION_FAILED') === $g[1] && strpos($o, 'REFUSED: a page of this run asked efb-nobody.stripe.com') !== false, $o);
	}
} else {
	echo "[SKIP] e: Playwright is not installed\n";
}

/* ---------------------------------------------------------------- h: a temporary mu-plugin with a namespace of its own. */
$ns = "<?php\nnamespace Emsfb { \\add_action('init', static function () { if (isset(\$_GET['probe-$id'], \$_GET['ns'])) \\wp_send_json(array('ns' => __NAMESPACE__)); }, 0); }\nnamespace { function efb_guard_ns_$id() {} }\n";
$H->temp_mu("efb-guard-ns-$id.php", $ns); // the test's lines that keep it from visitors go first: a namespace may not come after them
sleep(3);
$v = $visitor();
t('h. a temporary mu-plugin with a namespace of its own does not stop the site for visitors', is_array($v) && 0 === $v['run'], $v);
file_put_contents("$tmp/ns.php", '<?php require ' . var_export(__DIR__ . '/f12b-http-lib.php', true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "GOT ", json_encode($H->http("GET", ' . var_export($probe . '&ns=1', true) . ', null, array(), false)["json"]), "\n";');
$o = (string) shell_exec('env -u EFB_E2E_KEEP_PID -u EFB_E2E_HELPER ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/ns.php") . ' 2>&1');
t('h. … and the run has it', strpos($o, 'GOT {"ns":"Emsfb"}') !== false, $o);
$env = (string) file_get_contents(__DIR__ . '/wp-env.js');
$o = preg_match('/^function guestOnly\(src\) \{.*?^\}/ms', $env, $m) ? (string) shell_exec('node -e ' . escapeshellarg($m[0] . '; process.stdout.write(guestOnly(' . json_encode($ns) . '));') . ' 2>&1') : '';
file_put_contents("$tmp/ns-js.php", $o);
t('h. the same through tests/wp-env.js: PHP accepts the file', strpos($o, 'efb_e2e_guest_free') !== false && strpos((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg("$tmp/ns-js.php") . ' 2>&1'), 'No syntax errors') !== false, $o);

/* ---------------------------------------------------------------- f: the e-mail log. */
$handler = 'if (!class_exists("EmsfbEmailHandler")) require_once EMSFB_PLUGIN_DIRECTORY . "includes/class-email-handler.php"; ';
$eval = function ($code) use ($cli, $H) { return $cli . ' eval ' . escapeshellarg($code) . ' --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null'; };
$mails = function () use ($eval, $id) {
	$o = array_values(array_filter(explode("\n", (string) shell_exec($eval('$o = array(); foreach ((array) get_option("efb_email_log", array()) as $x) if (strpos($x["to"] ?? "", "-' . $id . '@") !== false) $o[] = strtok($x["to"], "-"); echo json_encode($o);'))), 'strlen'));
	return json_decode($o ? end($o) : '', true);
};
t('f. a run of tests/run-mark.php adds nothing to the e-mail log', $mails() === array(), $mails());
$log = function ($who) use ($handler, $id) { return $handler . 'EmsfbEmailHandler::log_email_failure("' . $who . '-' . $id . '@example.test", "guard");'; };
$own = function ($who) use ($eval, $log) { return 'env -u EFB_E2E_KEEP_PID -u EFB_E2E_HELPER ' . $eval($log($who)); }; // a process of the site's own, as a visitor's request
file_put_contents("$tmp/log.php", '<?php require ' . var_export(__DIR__ . '/f12b-http-lib.php', true) . '; $H = new EfbF12bHttp(); $H->keep_site();'
	. ' shell_exec(' . var_export($eval('get_option("efb_email_log", array()); shell_exec(' . var_export($own('visitor1'), true) . '); ' . $log('run')), true) . ');' // the run's process has read the log, a visitor's mail is logged, then the run's
	. ' shell_exec(' . var_export($eval('require_once ' . var_export(__DIR__ . '/e2e-wp/site-owner.php', true) . '; $n = 0; if (function_exists("efb_e2e_site_mail_log_write")) efb_e2e_site_mail_log_write(static function ($l) use (&$n) { if (!$n++) shell_exec(' . var_export($own('visitor2'), true) . '); return array_merge($l, array(array("to" => "swept-' . $id . '@example.test"))); });'), true) . ');'
	. ' echo "READY\n"; file_put_contents(' . var_export("$tmp/during", true) . ', (string) shell_exec(' . var_export($eval('echo json_encode(array_map(function ($x) { return $x["to"] ?? ""; }, (array) get_option("efb_email_log", array())));'), true) . '));');
$o = (string) shell_exec('env -u EFB_E2E_KEEP_PID -u EFB_E2E_HELPER ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/log.php") . ' 2>&1');
$during = (string) @file_get_contents("$tmp/during");
t('f. (the run logged its mail)', strpos($during, "run-$id@") !== false, array($o, $during));
t('f. a visitor\'s row logged while a process of the run had the log open stays; so does one logged while a run is swept', $mails() === array('visitor1', 'visitor2', 'swept'), $mails());
shell_exec($eval('foreach (array(7, 8) as $n) wp_clear_scheduled_hook("guard_' . $id . '", array($n));'));
shell_exec($eval('$l = array_values(array_filter((array) get_option("efb_email_log", array()), function ($x) { return strpos($x["to"] ?? "", "-' . $id . '@") === false; })); if ($l) update_option("efb_email_log", $l, false); else delete_option("efb_email_log");'));
done();
