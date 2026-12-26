<?php
/**
 * QA r20 T1 (decision 23 on test sites: a test run never deletes or changes what the owner or a visitor makes while it
 * runs).
 *
 * The round-19 helper recorded every form whose id was above the highest one at the start of a helper call, whoever
 * made it: a form the owner saved, with a real visitor's entry, while a long call ran (ctl f14-seed-bulk) was taken for
 * the test's and deleted with it at the end of the run. Now only what the call itself inserted is recorded (forms,
 * entries, pages), and the run's notification jobs and submit records go with it.
 *
 * While the run's helper call is seeding 20,000 entries, the owner makes a form, a page with it, a page with the TEST's
 * form on it, and a note; a visitor's entry arrives on the new form and one on an older form of the owner, with a
 * notification job, a submit record and an e-mail code each. The run itself makes a form, entries on it and on the owner's older form,
 * pages and a real submission. Run to its end, killed, and killed twice in a row (then the next start): what the owner
 * and the visitors made is there byte for byte, and nothing of the run is left.
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-site-r20.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}

/* Static: no helper takes a row for its own because its id is above an older maximum. */
$bad = array();
foreach (array_merge((array) glob(__DIR__ . '/e2e-wp/*.php'), (array) glob(__DIR__ . '/*-lib.php')) as $file) {
	$src = preg_replace('~/\*.*?\*/|(?<!:)//[^\n]*~s', '', (string) file_get_contents($file));
	if (preg_match('/\b(form_id|msg_id|ID)\s*>\s*(%d|\{?\$)/', $src, $m)) $bad[] = basename($file) . ': ' . $m[0];
}
t('no test helper records or removes rows by "id above the old maximum"', !$bad, implode('; ', $bad));

require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] the site part: {$why}\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
if (!function_exists('posix_kill') || !is_dir('/proc/self')) { echo "[SKIP] needs Linux with the posix extension\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
putenv('EFB_E2E_KEEP_PID'); // this guard plays the owner: its own writes are never a test run's

$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$lib = __DIR__ . '/f12b-http-lib.php';
$tmp = sys_get_temp_dir() . '/efb-keep-r20-' . getmypid();
@mkdir($tmp, 0777, true);
/** The owner's own process (WP-CLI, not through the test helpers). */
$wp = function ($code) use ($cli, $site) {
	return trim((string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; $p = $wpdb->prefix; ' . $code) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null'));
};
/** Every row the run or the owner may make, keyed, with its hash. Volatile: what a page load itself counts. A code row of a
 *  form that is gone is nobody's any more: the reset of the verification helper takes it away (ctl f02-rows). */
$rows = function () use ($wp) {
	$j = json_decode($wp('$o = array(); $add = function ($k, $r) use (&$o) { $o[$k] = md5(wp_json_encode($r)); };'
		. ' foreach (array("emsfb_form" => "form_id", "emsfb_msg_" => "msg_id", "emsfb_notify_q" => "id", "emsfb_vrfy_" => "id", "emsfb_rsp_" => "rsp_id", "emsfb_setting" => "id") as $t => $id) { if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . $t)) !== $p . $t) continue; foreach ((array) $wpdb->get_results("SELECT * FROM `{$p}{$t}`" . ($t === "emsfb_vrfy_" ? " WHERE fid IN (SELECT form_id FROM {$p}emsfb_form)" : ""), ARRAY_A) as $r) $add($t . ":" . ($r[$id] ?? md5(wp_json_encode($r))), $r); }'
		. ' foreach ($wpdb->get_results("SELECT ID, post_type, post_status, post_title, post_content, post_author FROM {$wpdb->posts} WHERE post_type NOT IN (\'revision\', \'oembed_cache\')", ARRAY_A) as $r) $add("post:" . $r["ID"], $r);'
		. ' foreach ($wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_op\\\\_%\' OR option_name LIKE \'efb\\\\_e2e\\\\_made\\\\_%\' OR option_name = \'efb_r20_owner_note\'", ARRAY_A) as $r) $add("option:" . $r["option_name"], $r);'
		. ' echo wp_json_encode($o);'), true);
	return is_array($j) ? $j : array();
};
$diff = function (array $want, array $now) {
	$o = array();
	foreach ($want as $k => $v) if (!isset($now[$k])) $o[] = "$k is GONE"; elseif ($now[$k] !== $v) $o[] = "$k CHANGED";
	foreach ($now as $k => $v) if (!isset($want[$k])) $o[] = "$k is left over";
	return substr(implode('; ', array_slice($o, 0, 12)) . (count($o) > 12 ? ' and ' . (count($o) - 12) . ' more' : ''), 0, 900);
};

/* The owner's site: an older form with one entry of a visitor. */
$began = $rows();
$counters = "$tmp/counters.json"; // the send counters the run's reset clears (as the verification tests do): put back at the end
$wp('$t = $p . "emsfb_vrfy_rl_"; if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) === $t) file_put_contents(' . var_export($counters, true) . ', wp_json_encode($wpdb->get_results("SELECT * FROM `$t`", ARRAY_A)));');
$job = '$wpdb->insert($p . "emsfb_notify_q", array("form_id" => $f, "track" => $tr, "channel" => "email", "dest" => "owner@example.org", "idem" => md5($tr), "payload" => "{}", "state" => "queued", "attempts" => 0, "next_at" => time() + 30 * 86400, "created" => time(), "updated" => time(), "last_error" => ""));';
$visitor = function ($f, $tr) use ($job) {
	return '$f = ' . $f . '; $tr = "' . $tr . '"; $wpdb->insert($p . "emsfb_msg_", array("form_id" => $f, "track" => $tr, "ip" => "198.51.100.7", "form_title_x" => "Owner form (R20)", "content" => "[{\"name\":\"Name\",\"value\":\"Real visitor\"}]", "date" => current_time("mysql"), "read_" => 0, "read_by" => ""));'
		. ' add_option("efb_op_' . gmdate('Ymd') . '_owner' . strtolower($tr) . '", array("hash" => md5($tr), "state" => "done", "result" => array("success" => true, "track" => $tr)), "", false);'
		. ' if (class_exists("\\\\Emsfb\\\\Notify_Queue") && $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . "emsfb_notify_q")) === $p . "emsfb_notify_q") { ' . $job . ' }'
		. ' if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . "emsfb_vrfy_")) === $p . "emsfb_vrfy_") $wpdb->insert($p . "emsfb_vrfy_", array("challenge_id" => md5($tr), "fid" => $f, "field_id" => "em", "channel" => "email", "dest_hash" => hash("sha256", $tr), "dest_mask" => "vi***@example.org", "sid" => $tr, "created_at" => gmdate("Y-m-d H:i:s"), "expires_at" => gmdate("Y-m-d H:i:s", time() + 86400)));';
};
$old = (int) $wp('$wpdb->insert($p . "emsfb_form", array("form_name" => "Owner older form (R20)", "form_structer" => "[]", "form_email" => "", "form_created_by" => 1, "form_type" => "form")); $id = (int) $wpdb->insert_id; ' . $visitor('$id', 'R20OLDFORM') . ' echo "\n", $id;');
$base = $rows();
t('(the owner has an older form with a visitor\'s entry; no record of made things)', $old > 0 && isset($base["emsfb_form:$old"]) && !preg_grep('/^option:efb_e2e_made_/', array_keys($base)), json_encode(array($old, count($base))));

/* A test run: a form, 20,000 entries on it, entries on the owner's older form, pages, a real submission. */
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $mode = $argv[1]; $H->keep_site();'
	. ' $F = $H->ctl("f03-form", "R20 guard form " . getmypid(), json_encode(array(array("key" => "nm", "type" => "text", "name" => "Name"))), "sendEmail=0"); $f = (string) $F["form_id"];'
	. ' $H->ctl("page", $f); $H->ctl("f12-page-multi", $f, "' . $old . '"); $H->ctl("f14-seed", "' . $old . '", json_encode(array(array("name" => "Name", "type" => "text", "value" => "Guard")))); $H->ctl("f14-seed", $f, json_encode(array(array("name" => "Name", "type" => "text", "value" => "Guard"))));'
	. ' $A = EfbF11Http::answer($H->submit($f, array(array("id_" => $F["ids"]["nm"], "name" => "Name", "type" => "text", "value" => "Guard"))));'
	. ' echo "SUBMIT ", empty($A["success"]) ? "failed" : "ok", " FORM ", $f, "\nSEEDING\n"; $H->ctl("f14-seed-bulk", $f, 20000); $H->ctl("f02-rows", $f, "reset");'
	. ' echo "READY\n"; if ($mode !== "kill") exit(0); sleep(120); echo "not stopped\n";');
$start = function ($mode) use ($tmp) {
	$p = proc_open(array('setsid', PHP_BINARY, "$tmp/run.php", $mode), array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	return array('p' => $p, 'pid' => (int) proc_get_status($p)['pid'], 'pipes' => $pipes, 'out' => '');
};
$until = function (array &$r, $word) {
	$end = microtime(true) + 120;
	while (microtime(true) < $end) {
		$r['out'] .= (string) stream_get_contents($r['pipes'][1]) . (string) stream_get_contents($r['pipes'][2]);
		if (strpos($r['out'], $word) !== false || !proc_get_status($r['p'])['running']) return;
		usleep(50000);
	}
};
$kill = function (array $r) { posix_kill(-$r['pid'], 9); usleep(200000); };
$reap = function (array $r) { stream_set_blocking($r['pipes'][1], true); $o = (string) stream_get_contents($r['pipes'][1]) . (string) @stream_get_contents($r['pipes'][2]); fclose($r['pipes'][1]); fclose($r['pipes'][2]); proc_close($r['p']); return $r['out'] . $o; };
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$next = function () use ($tmp) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); };

/** While the run's form $f is being filled: the owner's and the visitors' work; returns what the owner's site must have then. */
$owner = function ($tag, array $want, $f) use ($wp, $visitor, $rows, $old) {
	$n = (int) $wp('for ($i = 0; $i < 200; $i++) { $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}emsfb_msg_ WHERE form_id = ' . (int) $f . '"); if ($n > 50) break; usleep(20000); wp_cache_flush(); }'
		. ' $wpdb->insert($p . "emsfb_form", array("form_name" => "Owner contact form (R20 ' . $tag . ')", "form_structer" => "[]", "form_email" => "", "form_created_by" => 1, "form_type" => "form")); $new = (int) $wpdb->insert_id; ' . $visitor('$new', 'R20NEW' . $tag) . $visitor((string) $old, 'R20OLD' . $tag)
		. ' foreach (array("$new" => "Owner page (R20 ' . $tag . ')", "' . (int) $f . '" => "Owner page with the test form (R20 ' . $tag . ')") as $id => $title) wp_insert_post(array("post_type" => "page", "post_status" => "publish", "post_title" => $title, "post_content" => "[EMS_Form_Builder id=" . $id . "]"));'
		. ' update_option("efb_r20_owner_note", "' . $tag . '", false); echo "\n", (int) $n;');
	$made = array();
	foreach ($rows() as $k => $h) if (!isset($want[$k])) $made[$k] = $h;
	// Of what is there now, what is the owner's or a visitor's: read by what this function made, not by id.
	$mine = json_decode($wp('$k = array(); $f = $wpdb->get_col("SELECT form_id FROM {$p}emsfb_form WHERE form_name = \'Owner contact form (R20 ' . $tag . ')\'"); foreach ($f as $x) $k[] = "emsfb_form:$x"; foreach ($wpdb->get_col("SELECT msg_id FROM {$p}emsfb_msg_ WHERE track IN (\'R20NEW' . $tag . '\', \'R20OLD' . $tag . '\')") as $x) $k[] = "emsfb_msg_:$x"; if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . "emsfb_notify_q")) === $p . "emsfb_notify_q") foreach ($wpdb->get_col("SELECT id FROM {$p}emsfb_notify_q WHERE track IN (\'R20NEW' . $tag . '\', \'R20OLD' . $tag . '\')") as $x) $k[] = "emsfb_notify_q:$x"; if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . "emsfb_vrfy_")) === $p . "emsfb_vrfy_") foreach ($wpdb->get_col("SELECT id FROM {$p}emsfb_vrfy_ WHERE sid IN (\'R20NEW' . $tag . '\', \'R20OLD' . $tag . '\')") as $x) $k[] = "emsfb_vrfy_:$x"; foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE \'Owner page%(R20 ' . $tag . ')\'") as $x) $k[] = "post:$x"; foreach (array("r20new", "r20old") as $x) $k[] = "option:efb_op_' . gmdate('Ymd') . '_owner" . $x . "' . strtolower($tag) . '"; $k[] = "option:efb_r20_owner_note"; echo wp_json_encode($k);'), true);
	foreach ((array) $mine as $k) if (isset($made[$k])) $want[$k] = $made[$k]; elseif ($k === 'option:efb_r20_owner_note') $want[$k] = $rows()[$k] ?? '';
	return array($want, $n, count((array) $mine));
};
$form = function (array $r) { return preg_match('/FORM (\d+)/', $r['out'], $m) ? (int) $m[1] : 0; };

/* 1. A run that ends by itself. */
$r = $start('clean');
$until($r, 'SEEDING');
list($want, $n, $k) = $owner('A', $base, $form($r));
$out = $reap($r);
t('(the owner worked while the helper call was filling its form; the run made a real submission)', $n > 50 && $n < 20000 && $k >= 8 && strpos($out, 'SUBMIT ok') !== false && strpos($out, 'READY') !== false, json_encode(array($n, $k, substr($out, -300))));
$now = $rows();
t('a run that ends: what the owner and the visitors made meanwhile is there byte for byte, nothing of the run is left', $now == $want, $diff($want, $now));

/* 2. Killed once, in the middle of the seed; then the next start. */
$r = $start('kill');
$until($r, 'SEEDING');
list($want, $n) = $owner('B', $want, $form($r));
$kill($r);
$reap($r);
$out = $next();
$now = $rows();
t('a run killed during its helper call, after the next start: the owner\'s and the visitors\' work is there, nothing of the run is left', $n > 50 && $now == $want, $n . ' | ' . $diff($want, $now) . ' | ' . substr($out, -300));

/* 3. Killed twice in a row (the second run also swept while the owner worked); then the next start. */
$r1 = $start('kill');
$until($r1, 'SEEDING');
list($want, $n1) = $owner('C', $want, $form($r1));
$kill($r1);
$r2 = $start('kill');
$until($r2, 'SEEDING');
list($want, $n2) = $owner('D', $want, $form($r2));
$until($r2, 'READY');
$kill($r2);
$reap($r1);
$reap($r2);
$out = $next();
$now = $rows();
t('two runs killed one after the other, after the next start: the owner\'s and the visitors\' work is there, nothing of the runs is left', $n1 > 50 && $n2 > 50 && $now == $want, "$n1 $n2 | " . $diff($want, $now) . ' | ' . substr($out, -300));
t('…and the next start says what it removed', strpos($out, 'removed the test form "R20 guard form') !== false && strpos($out, 'removed the test page(s)') !== false, substr($out, -600));

/* 4. A page of the owner with a test form on it stays when the test removes its form itself. */
file_put_contents("$tmp/del.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $F = $H->ctl("f03-form", "R20 guard form 4", json_encode(array(array("key" => "nm", "type" => "text", "name" => "Name"))), "sendEmail=0"); $pg = $H->ctl("page", (string) $F["form_id"]);'
	. ' $mine = (int) shell_exec(' . var_export($cli, true) . ' . " eval " . escapeshellarg("echo wp_insert_post(array(\"post_type\" => \"page\", \"post_status\" => \"publish\", \"post_title\" => \"Owner page with the test form (R20 E)\", \"post_content\" => \"[EMS_Form_Builder id=" . (int) $F["form_id"] . "]\"));") . ' . var_export(' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null', true) . ');'
	. ' $H->ctl("f12-delete-form", (string) $F["form_id"]); echo json_encode(array((int) $mine, (int) ($pg["id"] ?? 0)));');
$ids = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/del.php") . ' 2>&1'), true);
list($mine, $made) = is_array($ids) ? $ids : array(0, 0);
$left = $wp('echo implode(",", array_filter(array(' . (int) $mine . ', ' . (int) $made . '), "get_post"));');
t('ctl f12-delete-form removes the page the helper made, not the owner\'s page with that form', $mine > 0 && $made > 0 && $left === (string) $mine, json_encode(array($mine, $made, $left)));

/* The owner removes what this guard made as the owner (only its own rows, by what they are called). */
$wp('$f = $wpdb->get_col("SELECT form_id FROM {$p}emsfb_form WHERE form_name LIKE \'Owner % form (R20%)\'"); foreach ($f as $x) { \Emsfb\Privacy::delete_form_entries((int) $x); $wpdb->delete($p . "emsfb_form", array("form_id" => (int) $x)); do_action("efb_form_deleted", (int) $x); }'
	. ' if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . "emsfb_notify_q")) === $p . "emsfb_notify_q") $wpdb->query("DELETE FROM {$p}emsfb_notify_q WHERE track IN (\'R20OLDFORM\', \'R20NEWA\', \'R20OLDA\', \'R20NEWB\', \'R20OLDB\', \'R20NEWC\', \'R20OLDC\', \'R20NEWD\', \'R20OLDD\')");'
	. ' if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $p . "emsfb_vrfy_")) === $p . "emsfb_vrfy_") $wpdb->query("DELETE FROM {$p}emsfb_vrfy_ WHERE sid LIKE \'R20OLD%\' OR sid LIKE \'R20NEW%\'");'
	. ' foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE \'Owner page%(R20 _)\'") as $x) wp_delete_post((int) $x, true); foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_op\\\\_%\\\\_ownerr20%\'") as $x) delete_option($x); delete_option("efb_r20_owner_note");');
$wp('$t = $p . "emsfb_vrfy_rl_"; $k = array(); foreach ((array) $wpdb->get_results("SELECT * FROM `$t`", ARRAY_A) as $r) $k[wp_json_encode($r)] = 1; foreach ((array) json_decode((string) @file_get_contents(' . var_export($counters, true) . '), true) as $r) if (!isset($k[wp_json_encode($r)])) $wpdb->insert($t, $r);');
$H->ctl('state'); // the next helper call forgets the record of the form above
$now = $rows();
t('(the site is as it began)', $now == $began, $diff($began, $now));
foreach (array('run.php', 'next.php', 'del.php', 'counters.json') as $f) @unlink("$tmp/$f");
@rmdir($tmp);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
