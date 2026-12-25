<?php
/**
 * QA r16 T-tests (decision 23 on test sites): what the round-15 keep helper still missed.
 *
 *  T1/T2. test-spam-min-time-browser.js switches the site language (ctl locale) and opens the Entries screen as the
 *     administrator (emsfb_spam_held_seen); test-spam-notice.php also dismisses the CAPTCHA add-on notice
 *     (emsfb_cp_notice_dismissed). Each keeps what it changes (static check, comments ignored).
 *  T3. A run that captures mail (wp-env.js captureMail: a temporary mu-plugin that writes every wp_mail() to a
 *     folder) and is killed with SIGKILL leaves that mu-plugin behind, and all the site's mail is quietly diverted.
 *     The helper records every mu-plugin it writes (wp-content/efb-e2e-made/<name>.json) and the next start removes
 *     the ones whose run is gone, only when the file is still exactly what it wrote; the caught messages stay. A
 *     file the helper did not write is never touched. SIGTERM removes the capture at once.
 *  T4. After a SIGKILL the next run puts the killed run's snapshot back only where the site is still as that run
 *     left it (a fingerprint per setting, per option, per user meta key); what was changed after the kill (by the
 *     owner) stays as it is, is reported, and the run's start values are kept in efb_e2e_site_keeps_held.
 *  T5. ctl plan and wp-env.js siteState() write package_type as a string ("3"), as the plugin's own settings do.
 *
 * Part 1 needs no WordPress; part 2 needs the e2e site (tests/e2e-wp/README.md) and is [SKIP]ped otherwise.
 * QA r19 T2: the guard keeps the keep sweep's report of an earlier killed run (efb_e2e_site_keeps_held) as it was;
 *   only its own step's report is taken out again.
 * Run under the e2e lock: php tests/test-tests-keep-site-r16.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}

/** The code of a test without its comments. */
function code_of($f) {
	$src = (string) @file_get_contents(__DIR__ . '/' . $f);
	if (substr($f, -3) === '.js') return (string) preg_replace(array('#/\*.*?\*/#s', '#^\s*//.*$#m', '#\s//[^\n\'"`]*$#m'), '', $src);
	$c = '';
	foreach (token_get_all($src) as $tk) $c .= is_array($tk) ? (in_array($tk[0], array(T_COMMENT, T_DOC_COMMENT), true) ? '' : $tk[1]) : $tk;
	return $c;
}
/** The names a test keeps (the list given to W.keepSite() / ->keep_site()). */
function kept_by($f) {
	$src = code_of($f);
	if (!preg_match('/(?:W\.keepSite|->keep_site)\(\s*(?:\[|array\()([^\])]*)/', $src, $m)) return array();
	preg_match_all('/[\'"]([^\'"]+)[\'"]/', $m[1], $n);
	return $n[1];
}

/* 1. T1/T2: the keep lists. */
$mt = kept_by('test-spam-min-time-browser.js');
t('T1 test-spam-min-time-browser.js keeps the site language (it calls ctl locale)', in_array('WPLANG', $mt, true) && preg_match("/ctl\(\s*'locale'/", code_of('test-spam-min-time-browser.js')), json_encode($mt));
t('T1 …and the administrator\'s emsfb_spam_held_seen (it opens the Entries screen as the administrator)', in_array('usermeta:emsfb_spam_held_seen', $mt, true), json_encode($mt));
$sn = kept_by('test-spam-notice.php');
t('T2 test-spam-notice.php keeps emsfb_cp_notice_dismissed (it dismisses the CAPTCHA add-on notice)', in_array('usermeta:emsfb_cp_notice_dismissed', $sn, true) && strpos(code_of('test-spam-notice.php'), "'dismiss_cp'") !== false, json_encode($sn));
t('T2 …and still emsfb_spam_notice_dismissed', in_array('usermeta:emsfb_spam_notice_dismissed', $sn, true), json_encode($sn));
// Every test that switches the language keeps WPLANG.
foreach (glob(__DIR__ . '/test-*.{js,php}', GLOB_BRACE) as $file) {
	$f = basename($file);
	if ($f === basename(__FILE__)) continue;
	$c = code_of($f);
	if (!preg_match("/ctlb?\(\s*'locale'\s*,/", $c) || !preg_match('/W\.keepSite\(|->keep_site\(/', $c)) continue;
	t("T1 $f switches the language and keeps WPLANG", in_array('WPLANG', kept_by($f), true), json_encode(kept_by($f)));
}

/* 2. On the site. */
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] the site part: {$why}\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
putenv('EFB_E2E_KEEP_PID'); // this guard is the "owner" below: its own writes are never a test run's
require_once __DIR__ . '/e2e-wp/keeps-held-guard.php';
$heldRec = efb_e2e_held_begin($H); // QA r19 T2: the keep sweep's earlier report (efb_e2e_site_keeps_held) stays as it is

$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$mu = $site . '/wp-content/mu-plugins';
$made = $site . '/wp-content/efb-e2e-made';
$opt = 'emsfb_r16_keep_probe';
$tmp = sys_get_temp_dir() . '/efb-keep-r16-' . getmypid();
@mkdir($tmp, 0777, true);
$lib = __DIR__ . '/f11-http-lib.php';
$wpenv = __DIR__ . '/wp-env.js';
$ctlJs = 'const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(' . json_encode(__DIR__ . '/e2e-wp/ctl.php') . ')};`).trim().split("\n"); return JSON.parse(o[o.length - 1]); };';

$snap = function () use ($H, $opt) { $s = $H->ctl('site-snap', $opt . ',WPLANG'); return is_array($s) ? $s : array(); };
$same = function ($a, $b) { return isset($a['row'], $b['row']) && $a['row'] == $b['row'] && $a['options'] == $b['options']; };
$diff = function ($a, $b) {
	$out = array();
	if (($a['row'] ?? null) != ($b['row'] ?? null)) $out[] = 'the settings row';
	foreach ((array) ($a['options'] ?? array()) as $n => $v) if (($b['options'][$n] ?? null) != $v) $out[] = $n;
	return implode(', ', $out);
};
// Reads the settings row as it is stored. Not through ctl f12-setting '': that re-encodes and writes the row back, so a
// stored value with a "/" (an encrypted key, once the e2e has saved one) loses its "\/" escape and the row is no longer
// byte for byte what it was (QA r16 regression).
$setting = function ($k) use ($H) {
	$s = $H->ctl('site-snap', '');
	$raw = isset($s['row']['setting']) ? base64_decode($s['row']['setting']) : '';
	$j = json_decode($raw, true);
	if (!is_array($j)) $j = json_decode(str_replace('\\"', '"', $raw), true);
	return is_array($j) && array_key_exists($k, $j) ? $j[$k] : null;
};
$rawRow = function () use ($H) { $s = $H->ctl('site-snap', ''); return isset($s['row']['setting']) ? base64_decode($s['row']['setting']) : ''; };
/** Starts a run, waits for READY, sends $sig (0: let it end) and waits for it to end; returns [exit code, output]. */
$run = function ($cmd, $sig) {
	$p = proc_open($cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	$out = '';
	$end = microtime(true) + 90;
	while (microtime(true) < $end && strpos($out, 'READY') === false) { $out .= (string) stream_get_contents($pipes[1]); if (!proc_get_status($p)['running']) break; usleep(100000); }
	if ($sig) proc_terminate($p, $sig);
	$end = microtime(true) + 60;
	while (microtime(true) < $end && proc_get_status($p)['running']) { $out .= (string) stream_get_contents($pipes[1]); usleep(100000); }
	$st = proc_get_status($p);
	if ($st['running']) proc_terminate($p, 9);
	stream_set_blocking($pipes[1], true);
	$out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
	fclose($pipes[1]); fclose($pipes[2]);
	proc_close($p);
	return array($st['running'] ? -1 : (int) $st['exitcode'], $out);
};
$next = array(PHP_BINARY, "$tmp/next.php");
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF11Http(); $H->keep_site(array(' . var_export($opt, true) . ')); echo "READY\n";');
$captures = function () use ($mu) { return array_values(array_filter((array) @scandir($mu), function ($f) { return strpos($f, 'efb-test-mail-capture-') === 0; })); };

$run($next, 0); // what the helpers of before QA r21 had caught of the site's mails goes with any start: not this guard's change
$base = $snap();
$baseCaptures = $captures();
t('(the site\'s settings can be read, and no test mail capture is installed now)', isset($base['row']) && !$baseCaptures, json_encode($baseCaptures));

/* T5: the plan as a string. */
list($code, $out) = $run(array(getenv('EFB_NODE') ?: 'node', '-e', 'const W = require(' . json_encode($wpenv) . '); ' . $ctlJs
	. ' W.keepSite([]); const r = {}; ctl("plan", "1"); ctl("plan", "3"); r.ctl = W.wpEval(\'global $wpdb; echo $wpdb->get_var("SELECT setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1");\');'
	. ' r.ctlOpt = W.wpEval(\'echo get_option("emsfb_settings");\'); W.siteState({ plan: 2 }); W.siteState({ plan: 3 });'
	. ' r.st = W.wpEval(\'global $wpdb; echo $wpdb->get_var("SELECT setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1");\'); console.log(JSON.stringify(r)); console.log("READY");'), 0);
$r = json_decode((string) preg_replace('/^.*?(\{"ctl".*\})\s*READY.*$/s', '$1', $out), true);
$pt = function ($s) { return preg_match('/"package_type":("?\d+"?)/', str_replace('\\"', '"', (string) $s), $m) ? $m[1] : '(none)'; };
t('T5 ctl plan writes package_type "3" as a string in the settings row', is_array($r) && $pt($r['ctl']) === '"3"', is_array($r) ? $pt($r['ctl']) : substr($out, -300));
t('T5 …and in its emsfb_settings copy', is_array($r) && in_array($pt($r['ctlOpt']), array('"3"', '(none)'), true), is_array($r) ? $pt($r['ctlOpt']) : '');
t('T5 wp-env.js siteState({ plan: 3 }) writes "3" as a string', is_array($r) && $pt($r['st']) === '"3"', is_array($r) ? $pt($r['st']) : '');
$now = $snap();
t('T5 (the run put the settings back byte for byte)', $same($base, $now), $diff($base, $now));
if (!$same($base, $now)) $H->restore_site($base);

/* T3: a killed run's mail capture. */
$preMail = $snap(); // the site's own e2e mail recorder (efb_e2e_mails, efb_e2e_mail_bodies) before this guard's probe mails
// Each run its own mail folder (a folder that is there already is the site's own capture: nothing installed).
$capDir = "$tmp/caught-kill";
file_put_contents("$tmp/cap.js", 'const W = require(' . json_encode($wpenv) . '); W.keepSite([' . json_encode($opt) . ']); W.captureMail(process.argv[2]);'
	. ' console.log("READY"); setTimeout(() => console.log("not stopped"), 120000);');
$node = function ($dir) use ($tmp) { return array(getenv('EFB_NODE') ?: 'node', "$tmp/cap.js", $dir); };
list($code, $out) = $run($node("$tmp/caught-term"), 15);
t('T3 SIGTERM: the run removes its mail capture as it ends', strpos($out, 'READY') !== false && $captures() == $baseCaptures, json_encode($captures()) . ' ' . substr(trim($out), -200));
list($code, $out) = $run($node($capDir), 9);
$left = array_values(array_diff($captures(), $baseCaptures));
t('T3 SIGKILL: the capture mu-plugin is left behind (what the next start must clean)', count($left) === 1, json_encode($left));
// What a later wp_mail() does while it is there: it lands in the folder (the site's mail is diverted).
$send = function ($subject) use ($site) {
	$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
	shell_exec($cli . ' eval ' . escapeshellarg('wp_mail("probe@example.com", ' . var_export($subject, true) . ', "probe");') . ' --path=' . escapeshellarg($site) . ' 2>/dev/null');
};
$caught = function () use ($capDir) { return count(glob($capDir . '/*.html') ?: array()); };
$send('r16 probe while diverted');
$divert = $caught();
// A file the helper did not write (same name pattern, no record) and a recorded one that was changed since.
$foreign = $mu . '/efb-test-mail-capture-r16-foreign-' . getmypid() . '.php';
file_put_contents($foreign, "<?php\n/* r16 guard: a capture this helper did not write; must be left as it is */\n");
list($code, $out) = $run($next, 0);
$after = array_values(array_diff($captures(), $baseCaptures));
t('T3 the next start removes the killed run\'s capture (recorded by the helper, unchanged)', $code === 0 && $after === array(basename($foreign)), json_encode($after) . ' ' . substr(trim($out), -300));
t('T3 …and says so', stripos($out, 'mail capture') !== false, substr(trim($out), -300));
t('T3 …its record is gone', !glob($made . '/*.json'), json_encode(glob($made . '/*.json')));
t('T3 …the messages it caught are kept (never lose a notification)', $divert >= 1 && $caught() === $divert, "caught before: $divert, after: " . $caught());
$send('r16 probe after');
t('T3 …and the site\'s mail is no longer diverted', $caught() === $divert, 'caught now ' . $caught());
t('T3 a capture file the helper did not write is left as it is', is_file($foreign));
@unlink($foreign);
// A recorded capture changed after the run wrote it: not removed, reported.
list($code, $out) = $run($node("$tmp/caught-changed"), 9);
$left = array_values(array_diff($captures(), $baseCaptures));
if (count($left) === 1) file_put_contents($mu . '/' . $left[0], "\n// changed by hand\n", FILE_APPEND);
list($code, $out) = $run($next, 0);
t('T3 a recorded capture that was changed since is not removed, and is reported', count($left) === 1 && is_file($mu . '/' . $left[0]) && stripos($out, $left[0]) !== false, substr(trim($out), -300));
foreach ($left as $f) @unlink($mu . '/' . $f); // this guard's own fixture file
foreach (glob($made . '/*.json') ?: array() as $f) { $j = json_decode((string) file_get_contents($f), true); if (is_array($j) && strpos((string) ($j['dir'] ?? ''), $tmp) === 0) @unlink($f); }
@rmdir($made);
foreach (array('caught-term', 'caught-kill', 'caught-changed') as $d) { foreach (glob("$tmp/$d/*") ?: array() as $f) @unlink($f); @rmdir("$tmp/$d"); } // this guard's own test mail
// The probe mails above are this guard's own. When the site's e2e mail recorder is on (efb_e2e_capture_mail, as the e2e
// leaves it), it records them too and pushes older recorded bodies out of its capped list: put the recorder back as it
// was before the probes (under the e2e lock nothing else sends mail meanwhile).
$mailNames = array('efb_e2e_mails', 'efb_e2e_mail_bodies');
$nowMail = $snap();
$putMail = array();
foreach ($mailNames as $n) if (($nowMail['options'][$n] ?? null) != ($preMail['options'][$n] ?? null)) $putMail[$n] = $preMail['options'][$n] ?? null;
if ($putMail) $H->restore_site(array('row' => null, 'options' => $putMail));

/* T4: after a SIGKILL, only what is still as the killed run left it is put back. */
file_put_contents("$tmp/kill.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF11Http(); $H->keep_site(array(' . var_export($opt, true) . ', "WPLANG"));'
	. ' $H->ctl("f12-setting", "spam_min_time=7&spam_retention_days=45&spam_honeypot=del"); $H->ctl("set-option", ' . var_export($opt, true) . ', "test"); $H->ctl("locale", "ar");'
	. ' echo "READY\n"; sleep(120); echo "not stopped\n";');
$kill = array(PHP_BINARY, "$tmp/kill.php");
$min0 = $setting('spam_min_time');
$ret0 = $setting('spam_retention_days');
$hp0 = $setting('spam_honeypot');
// a. nobody changed anything since: everything is put back, byte for byte.
$before = $snap();
$run($kill, 9);
$mid = $snap();
list($code, $out) = $run($next, 0);
$after = $snap();
t('T4 a. killed, nothing changed since: the next start puts everything back byte for byte', !$same($before, $mid) && $same($before, $after), 'changed: ' . $diff($before, $after));
if (!$same($before, $after)) $H->restore_site($before);
// b. the owner changes some of the same settings after the kill.
$before = $snap();
$run($kill, 9);
$H->ctl('f12-setting', 'spam_retention_days=90');
$H->ctl('set-option', $opt, 'owner');
list($code, $out) = $run($next, 0);
t('T4 b. the setting the test changed and nobody touched since is put back (spam_min_time)', (string) $setting('spam_min_time') === (string) $min0, var_export($setting('spam_min_time'), true) . ' want ' . var_export($min0, true));
t('T4 b. the setting the test removed is put back (spam_honeypot)', (string) $setting('spam_honeypot') === (string) $hp0, var_export($setting('spam_honeypot'), true) . ' want ' . var_export($hp0, true));
t('T4 b. the language the test changed is put back (WPLANG)', ($snap()['options']['WPLANG'] ?? null) == ($before['options']['WPLANG'] ?? null));
t('T4 b. the owner\'s later change in the settings row stays (spam_retention_days 90)', (string) $setting('spam_retention_days') === '90', var_export($setting('spam_retention_days'), true));
$po = $H->ctl('option', $opt);
t('T4 b. the owner\'s later option value stays', $po === 'owner', var_export($po, true));
t('T4 b. …and it is reported', stripos($out, 'spam_retention_days') !== false && stripos($out, $opt) !== false, substr(trim($out), -400));
$held = $H->ctl('option', 'efb_e2e_site_keeps_held');
$h = is_array($held) ? end($held) : null;
t('T4 b. the run\'s start values of what stayed are kept in efb_e2e_site_keeps_held', is_array($h) && isset($h['kept']) && array_key_exists('row:spam_retention_days', (array) $h['kept']) && array_key_exists('option:' . $opt, (array) $h['kept']), json_encode($h));
t('T4 b. nothing stays kept', empty($H->ctl('option', 'efb_e2e_site_keeps')));
$H->restore_site($before);
efb_e2e_held_reset($H, $heldRec); // QA r19 T2: only this step's report goes; the record is as it was, never deleted
// c. the r15 behaviour of a stopped run is unchanged: SIGTERM puts it all back at once.
$before = $snap();
$run($kill, 15);
$after = $snap();
t('T4 c. SIGTERM still puts everything back at once', $same($before, $after), $diff($before, $after));
if (!$same($before, $after)) $H->restore_site($before);

$end = $snap();
t('the site ends as it began (settings row, plan, options, language)', $same($base, $end) && (string) $setting('spam_retention_days') === (string) $ret0, $diff($base, $end));
if (!$same($base, $end)) $H->restore_site($base);
t('no test mail capture is left', $captures() == $baseCaptures, json_encode($captures()));
foreach (array('next.php', 'cap.js', 'kill.php') as $f) @unlink("$tmp/$f");
@rmdir($tmp);
t('QA r19 T2: the keep sweep\'s earlier report (efb_e2e_site_keeps_held) is as the site had it' . (null === $heldRec['orig'] ? ' (none: the one this guard added for its run is gone again)' : ''), efb_e2e_held_end($H, $heldRec) && efb_e2e_held_get($H) == $heldRec['orig'], json_encode(efb_e2e_held_get($H)));
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
