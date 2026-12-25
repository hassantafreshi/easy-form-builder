<?php
/**
 * QA r20 T5 (decision 23 on test sites): a test that needs a table to be missing, empty or older works on tables of its
 * own; the owner's payments, recovery links, form versions and SMS texts stay, at every moment of the run and after a kill.
 *
 * Before: test-stripe-reconcile.php and test-stripe-resilience-guards.php set the owner's waiting payments aside
 * ("test-parked": a kill left them so, and nobody checked them with Stripe again) or dropped the payments table;
 * test-temp-links-table-r13.php dropped the visitors' password links, test-addon-smssended-tables.php emptied the SMS
 * texts of the forms, and ctl f15-schema dropped every form's earlier versions for good.
 *
 * The owner's rows are put in; each test runs while a second process looks at them all the time, then again with a
 * SIGKILL in the middle. Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-own-tables-r20.php
 */
require __DIR__ . '/f12b-http-lib.php';
$passed = 0;
$failed = 0;
function ok($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !is_dir('/proc/self')) { echo "[SKIP] needs Linux with the posix extension\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID');
$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$tmp = sys_get_temp_dir() . '/efb-tables-r20-' . getmypid();
@mkdir($tmp, 0777, true);
$run = function ($file, ...$args) use ($cli, $site) { return trim((string) shell_exec($cli . ' eval-file ' . escapeshellarg($file) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null')); };

/* own.php put <out> | look <out> <stop> | clean <out>: the owner's rows, one per table that is there. */
file_put_contents("$tmp/own.php", <<<'P'
<?php
global $wpdb; $p = $wpdb->prefix; $wpdb->suppress_errors( true );
$has = function ( $t ) use ( $wpdb, $p ) { return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $t ) ) === $p . $t; };
$key = array( 'emsfb_pay_' => 'id', 'emsfb_temp_links' => 'id', 'emsfb_form_rev_' => 'rev_id', 'emsfb_sms_contact' => 'id' );
if ( 'put' === $args[0] ) {
	$rows = array(
		'emsfb_pay_' => array( 'track' => 'R20OWNPAY', 'transaction_id' => 'pi_R20Owner', 'amount' => 25, 'currency' => 'USD', 'status' => 'pending', 'payment_type' => 'one-time', 'gateway' => 'stripe', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ),
		'emsfb_temp_links' => array( 'username' => 'r20-visitor', 'code' => 'R20OWNLINK', 'created_at' => current_time( 'mysql' ) ),
		'emsfb_form_rev_' => array(),
		'emsfb_sms_contact' => array( 'form_id' => 987654, 'admin_numbers' => '+15550009' ),
	);
	$o = array();
	foreach ( $rows as $t => $r ) {
		if ( ! $has( $t ) ) continue;
		$cols = $wpdb->get_results( "DESCRIBE `{$p}{$t}`", ARRAY_A );
		if ( 'emsfb_form_rev_' === $t ) $r['form_id'] = 987654;
		foreach ( $cols as $c ) if ( 'NO' === $c['Null'] && null === $c['Default'] && 'auto_increment' !== $c['Extra'] && ! isset( $r[ $c['Field'] ] ) ) $r[ $c['Field'] ] = preg_match( '/int|dec|float|double/i', $c['Type'] ) ? 1 : ( preg_match( '/date|time/i', $c['Type'] ) ? current_time( 'mysql' ) : 'r20' );
		$r = array_intersect_key( $r, array_flip( array_column( $cols, 'Field' ) ) );
		$wpdb->insert( $p . $t, $r );
		if ( $wpdb->insert_id ) $o[ $t ] = (int) $wpdb->insert_id;
	}
	file_put_contents( $args[1], json_encode( $o ) );
}
$ids = json_decode( (string) file_get_contents( $args[1] ), true );
$now = function () use ( $wpdb, $p, $ids, $key ) { $s = array(); foreach ( $ids as $t => $id ) { $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$p}{$t}` WHERE {$key[$t]} = %d", $id ), ARRAY_A ); $s[ $t ] = $r ? md5( wp_json_encode( $r ) ) : 'gone'; } return $s; };
if ( 'look' === $args[0] ) { // until <stop> is there: every state seen that is not the first
	$first = $now(); $seen = array(); $n = 0;
	touch( $args[2] . '.on' );
	while ( ! is_file( $args[2] ) ) { clearstatcache(); $n++; foreach ( $now() as $t => $h ) if ( $h !== $first[ $t ] ) $seen[ $t ] = 'gone' === $h ? 'gone' : 'changed'; usleep( 3000 ); }
	echo wp_json_encode( array( 'n' => $n, 'seen' => $seen ) );
	exit;
}
if ( 'clean' === $args[0] ) foreach ( $ids as $t => $id ) $wpdb->delete( $p . $t, array( $key[ $t ] => $id ) );
echo wp_json_encode( $now() );
P
);
$left = function () use ($cli, $site) { return trim((string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; echo implode(",", $wpdb->get_col("SHOW TABLES LIKE \'" . $wpdb->esc_like($wpdb->prefix . "efbscr") . "%\'"));') . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null')); };
$first = json_decode($run("$tmp/own.php", 'put', "$tmp/ids.json"), true);
register_shutdown_function(function () use ($run, $tmp) { if (is_file("$tmp/ids.json")) $run("$tmp/own.php", 'clean', "$tmp/ids.json"); foreach ((array) glob("$tmp/*") as $f) @unlink($f); @rmdir($tmp); });
// QA r21 T5: one row per table the site has (without the Stripe or SMS add-on there is no table of theirs to protect).
ok('(the owner\'s rows are there: ' . implode(', ', array_keys((array) $first)) . ')', is_array($first) && $first && !in_array('gone', $first, true), json_encode($first));

/* A run of a test: its output, what the second process saw meanwhile. $kill: seconds, 0 = to its end. */
$go = function ($cmd, $kill = 0) use ($tmp, $cli, $site) {
	static $i = 0;
	$stop = "$tmp/stop" . (++$i);
	$look = proc_open(array('sh', '-c', $cli . ' eval-file ' . escapeshellarg("$tmp/own.php") . ' look ' . escapeshellarg("$tmp/ids.json") . ' ' . escapeshellarg($stop) . ' --path=' . escapeshellarg($site) . ' --allow-root'), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/seen$i", 'w'), 2 => array('file', '/dev/null', 'w')), $lp);
	for ($n = 0; $n < 400 && !is_file("$stop.on"); $n++) { usleep(50000); clearstatcache(); }
	$p = proc_open(array_merge(array('setsid'), $cmd), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/out$i", 'w'), 2 => array('file', "$tmp/out$i", 'a')), $pp, dirname(__DIR__));
	$pid = (int) proc_get_status($p)['pid'];
	$t0 = microtime(true);
	$end = $t0 + ($kill ?: 240);
	while (microtime(true) < $end && proc_get_status($p)['running']) usleep(20000);
	$killed = proc_get_status($p)['running'];
	if ($killed) posix_kill(-$pid, 9);
	proc_close($p);
	$took = microtime(true) - $t0;
	touch($stop);
	proc_close($look);
	return array('out' => (string) file_get_contents("$tmp/out$i"), 'seen' => json_decode((string) file_get_contents("$tmp/seen$i"), true), 'killed' => $killed, 'took' => $took);
};
$php = function ($t) { return array(PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/' . $t); };
$tests = array(
	'test-temp-links-table-r13.php' => $php('test-temp-links-table-r13.php'),
	'test-stripe-reconcile.php' => $php('test-stripe-reconcile.php'),
	'test-stripe-resilience-guards.php' => $php('test-stripe-resilience-guards.php'),
	'test-addon-smssended-tables.php' => $php('test-addon-smssended-tables.php'),
	'ctl f15-schema drop' => array('sh', '-c', $cli . ' eval-file ' . escapeshellarg(__DIR__ . '/e2e-wp/ctl.php') . ' f15-schema drop --path=' . escapeshellarg($site) . ' --allow-root'),
);
foreach ($tests as $n => $cmd) {
	$r = $go($cmd);
	// QA r21 T5: a test that has nothing to do on this site (its add-on is off) says why; that is no failure of it.
	$skip = !preg_match('/\bFAIL\b|Fatal/', $r['out']) && preg_match('/^\[SKIP\] .+$/m', $r['out'], $why) && !preg_match('/RESULTS: [1-9]\d* passed|checks passed/', $r['out']) ? $why[0] : '';
	$good = $n[0] === 'c' ? strpos($r['out'], 'emsfb_form_rev_: CREATE TABLE') !== false : !preg_match('/\bFAIL\b|Fatal|\[SKIP\]/', $r['out']) && preg_match('/RESULTS: [1-9]\d* passed, 0 failed|checks passed/', $r['out']);
	if ($skip !== '') echo "(not run here: {$n}: {$skip})\n";
	else ok("{$n}: it passes", (bool) $good, substr($r['out'], -500));
	$now = json_decode($run("$tmp/own.php", 'now', "$tmp/ids.json"), true);
	ok("{$n}: the owner's rows were there and unchanged all the time, and are after it", ($r['seen']['n'] ?? 0) > ($skip !== '' ? 0 : 20) && $r['seen']['seen'] === array() && $now === $first, json_encode(array($r['seen'], array_diff_assoc((array) $now, $first))));
	$first = $now;
	$bad = array();
	foreach (array(0.35, 0.6, 0.85) as $f) {
		$k = $go($cmd, max(0.3, $r['took'] * $f));
		$now = json_decode($run("$tmp/own.php", 'now', "$tmp/ids.json"), true);
		if ($now !== $first || ($k['seen']['seen'] ?? null) !== array()) $bad[] = array($f, $k['seen']['seen'] ?? null, array_diff_assoc((array) $now, $first));
	}
	ok("{$n}: killed at three moments, the owner's rows stay", $bad === array(), json_encode($bad));
	$first = $now; // each test is judged on its own
}
$H->ctl('constants');
ok('no table of a run is left, also of the killed ones (the next helper call takes them away)', $left() === '', $left());
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
