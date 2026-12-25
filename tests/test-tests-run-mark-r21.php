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
	. "\t\$o = array('run' => efb_e2e_guest_run(), 'capture' => get_option('efb_e2e_capture_mail', 'none'), 'in' => (string) getenv('https_proxy'));\n"
	. "\tif (isset(\$_GET['ask']) && efb_e2e_guest_free()) {\n\t\t\$r = wp_remote_post('https://api.stripe.com/v1/payment_intents', array('timeout' => 5));\n\t\t\$o['api'] = is_wp_error(\$r) ? \$r->get_error_message() : 'ANSWERED';\n"
	. "\t\t\$c = curl_init('https://payment.zarinpal.com/pg/v4/payment/request.json'); curl_setopt_array(\$c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5)); \$b = curl_exec(\$c); \$o['curl'] = false === \$b ? curl_error(\$c) : 'ANSWERED';\n"
	. "\t\tadd_action('wp_mail_failed', static function (\$e) use (&\$o) { \$o['mail'] = \$e->get_error_message(); });\n\t\tremove_all_filters('pre_wp_mail'); \$o['sent'] = wp_mail('nobody@example.org', 'guard $id', 'x');\n\t}\n"
	. "\twp_send_json(\$o);\n}, 1);\n");
sleep(3); // a web server with an opcode cache sees the new file
$visitor = function () use ($H, $probe) { $V = new EfbF12bHttp(); $V->auto = false; return $V->http('GET', $probe . '&ask=1', null, array(), false)['json']; };
$v = $visitor();
t('(a visitor\'s request answers the probe and is not a run\'s)', is_array($v) && 0 === $v['run'] && !isset($v['api']), $v);

/* ---------------------------------------------------------------- b, c: run-mark.php in a process that loads WordPress. */
file_put_contents("$tmp/run.php", '<?php require ' . var_export(__DIR__ . '/run-mark.php', true) . '; require ' . var_export(rtrim($H->site, '/') . '/wp-load.php', true) . '; update_option("efb_e2e_capture_mail", 1, false);'
	. ' $o = array(); foreach (array("", "&ask=1") as $q) { if ($q) delete_option("efb_e2e_capture_mail"); $o[] = json_decode(wp_remote_retrieve_body(wp_remote_get(home_url(' . var_export($probe, true) . ' . $q), array("timeout" => 40))), true); }'
	. ' $c = curl_init(home_url(' . var_export($probe, true) . ')); curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array(efb_run_mark()))); $o[] = json_decode(curl_exec($c), true);'
	. ' update_option("efb_e2e_capture_mail", 1, false); update_option("efb_e2e_f12b_mock", 1, false); file_put_contents($argv[1], json_encode(array(getmypid(), $o))); while (!is_file($argv[2])) { usleep(100000); clearstatcache(); }');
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
touch("$tmp/go1");
proc_close($p);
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
} else {
	echo "[SKIP] e: Playwright is not installed\n";
}
done();
