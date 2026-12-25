<?php
/**
 * QA r20 T5 (decision 23 on test sites): the tests of the older payment add-ons (tests/payout-mixed-lib.php,
 * e2e-wp/ctl-payout.php) leave what the owner has: which plugin folder the site runs, the log and the backups of the
 * forms the migration moved (the only copy of what they were), the gateways' settings, Development Mode, a form that
 * still has an older field, and the payments in the emsfb_pay_ table; after a whole run and after a SIGKILL while the
 * site runs the OLD core.
 *
 * Before: the run linked its own tree at the end (whatever the site had used) and a killed one left the site on the old
 * core; every backup and the log were deleted for good, Development Mode was turned off, the owner's form was moved with
 * the test's placeholder keys, and the payments table was dropped.
 *
 * QA r21 T3: and the settings row, every key and column of it ("changed by", "when"), emsfb_pay_*_moved and the
 * administrator's capabilities. While the test's keys are in the row the owner publishes a page and saves the settings
 * (wp-admin, real HTTP): the plugin's own upkeep then moves the test's keys into the add-ons' entries in the owner's
 * request, which counted as the owner's change, so the site kept fake Stripe, PayPal and Persia Pay keys. What the owner
 * saved stays; nothing else of the row changes.
 *
 * Needs the e2e site with the Stripe, PayPal and Persia Pay add-ons linked (tests/e2e-wp/README.md); [SKIP] otherwise.
 * Run under the e2e lock: php tests/test-tests-keep-payout-r20.php
 */
require __DIR__ . '/payout-mixed-lib.php';
require_once __DIR__ . '/f12b-http-lib.php';
$passed = 0;
$failed = 0;
function ok($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}
$H = new EfbF11Http();
$H->auto = false; // this guard plays the owner
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$M = new EfbPayoutMixed($H);
if ($why = $M->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !is_dir('/proc/self')) { echo "[SKIP] needs Linux with the posix extension\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID');
$site = rtrim((string) $H->site, '/');
$cli = $H->wpcli;
$tmp = sys_get_temp_dir() . '/efb-payout-keep-' . getmypid();
@mkdir($tmp, 0777, true);
file_put_contents("$tmp/own.php", <<<'P'
<?php
global $wpdb; $p = $wpdb->prefix;
$opts = array( 'emsfb_pay_legacy_migration', 'emsfb_pay_legacy_bak_987654', 'emsfb_pgw_stripecheckout', 'emsfb_pay_stripe_moved', 'emsfb_pay_paypal_moved', 'emsfb_pay_persiapay_moved', 'emsfb_stripe_cap_added', 'emsfb_paypal_cap_added', 'emsfb_dev_mode' );
if ( 'keys' === $args[0] ) { // waits until a test's keys are in the settings row
	for ( $i = 0; $i < 9000; $i++ ) {
		$r = json_decode( (string) $wpdb->get_var( "SELECT setting FROM {$p}emsfb_setting ORDER BY id DESC LIMIT 1" ), true );
		if ( ! empty( $r['paypalPKey'] ) && ! empty( $r['stripePKey'] ) ) { touch( $args[1] ); break; }
		usleep( 20000 );
	}
	exit;
}
if ( 'put' === $args[0] ) {
	$b = array(); foreach ( $opts as $o ) $b[ $o ] = get_option( $o, null );
	update_option( 'emsfb_pay_legacy_migration', array( 'forms' => array( 987654 => array( 'status' => 'migrated', 'reason' => '', 'from' => 'stripe', 'to' => 'stripecheckout', 'name' => 'Owner', 'at' => '2026-01-01 00:00:00', 'by' => 'cron', 'events' => array() ) ), 'runs' => 3 ), false );
	update_option( 'emsfb_pay_legacy_bak_987654', array( 'raw' => 'the only copy', 'type' => 'payment', 'sha' => hash( 'sha256', 'the only copy' ), 'at' => '2026-01-01 00:00:00' ), false );
	update_option( 'emsfb_pgw_stripecheckout', array( 'r20' => 'the owner\'s gateway' ), false );
	update_option( 'emsfb_pay_stripe_moved', '1', false );
	update_option( 'emsfb_dev_mode', '1' );
	$json = '[{"type":"payment","steps":1,"formName":"R20 owner","email":"","trackingCode":"true","EfbVersion":2,"getway":"stripe","currency":"usd","paymentmethod":"charge","payment":"payment"},{"id_":"1","type":"step","name":"One","step":"1","amount":1},{"id_":"r20txt","type":"text","name":"Name","step":1,"amount":2,"dataId":"r20txt-id","required":0},{"id_":"r20pay","type":"stripe","name":"Pay","step":1,"amount":3,"dataId":"r20pay-id","required":1}]';
	$wpdb->insert( $p . 'emsfb_form', array( 'form_name' => 'R20 owner legacy', 'form_structer' => str_replace( '"', '\\"', $json ), 'form_email' => '', 'form_created_by' => 1, 'form_type' => 'payment', 'form_create_date' => current_time( 'mysql' ) ) );
	$f = (int) $wpdb->insert_id;
	$pay = 0;
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'emsfb_pay_' ) ) === $p . 'emsfb_pay_' ) {
		$wpdb->insert( $p . 'emsfb_pay_', array( 'track' => 'R20KEEPPAY', 'transaction_id' => 'pi_R20Keep', 'amount' => 25, 'currency' => 'USD', 'status' => 'completed', 'payment_type' => 'one-time', 'gateway' => 'stripe', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$pay = (int) $wpdb->insert_id;
	}
	file_put_contents( $args[1], json_encode( array( 'before' => $b, 'form' => $f, 'pay' => $pay ) ) );
}
$d = json_decode( (string) file_get_contents( $args[1] ), true );
$r = $wpdb->get_row( "SELECT * FROM {$p}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A );
if ( 'put' === $args[0] ) $d['row'] = $r; // the row as it is, for the end
if ( 'clean' !== $args[0] ) { $d['last'] = md5( (string) $r['setting'] ); file_put_contents( $args[1], json_encode( $d ) ); }
if ( 'clean' === $args[0] ) {
	foreach ( is_file( dirname( $args[1] ) . '/pages' ) ? file( dirname( $args[1] ) . '/pages', FILE_IGNORE_NEW_LINES ) : array() as $id ) if ( (int) $id && 'R21 owner page' === get_the_title( (int) $id ) ) wp_delete_post( (int) $id, true );
	// What this guard saved as the owner goes: the row of before, unless something else changed it after the last check.
	if ( $r['setting'] !== $d['row']['setting'] && md5( (string) $r['setting'] ) === ( $d['last'] ?? '' ) ) {
		$set = $d['row'];
		unset( $set['id'] );
		$wpdb->update( $p . 'emsfb_setting', $set, array( 'id' => $r['id'] ) );
		wp_cache_delete( 'emsfb_settings', 'emsfb' );
		delete_transient( 'emsfb_settings_transient' );
		if ( is_callable( array( 'Emsfb', 'settings_option_efb' ) ) ) Emsfb::settings_option_efb( $set['setting'] );
	}
	foreach ( $d['before'] as $o => $v ) if ( null === $v ) delete_option( $o ); else update_option( $o, $v );
	$wpdb->delete( $p . 'emsfb_form', array( 'form_id' => $d['form'] ) );
	if ( $d['pay'] ) $wpdb->delete( $p . 'emsfb_pay_', array( 'id' => $d['pay'] ) );
}
$s = array();
foreach ( $opts as $o ) $s[ $o ] = md5( serialize( get_option( $o, null ) ) );
$s['form'] = md5( serialize( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$p}emsfb_form WHERE form_id = %d", $d['form'] ), ARRAY_A ) ) );
$wpdb->suppress_errors( true );
$s['payment'] = md5( serialize( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$p}emsfb_pay_ WHERE id = %d", $d['pay'] ), ARRAY_A ) ) );
$r = (array) $wpdb->get_row( "SELECT * FROM {$p}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A );
// Hashes: a key is never printed. Each Save of the plugin adds a line break to the stored e-mail template (its own, with or without a test): not compared.
foreach ( (array) json_decode( (string) $r['setting'], true ) as $k => $v ) $s[ 'row:' . $k ] = md5( (string) wp_json_encode( 'emailTemp' === $k ? preg_replace( '/\s+/', ' ', (string) $v ) : $v ) );
unset( $r['setting'] );
foreach ( $r as $k => $v ) $s[ 'col:' . $k ] = (string) $v;
$s['rows'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}emsfb_setting" );
$s['caps'] = md5( (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '{$p}user_roles'" ) );
echo "\n" . wp_json_encode( $s ) . "\n";
P
);
$own = function ($c) use ($cli, $site, $tmp) { $o = array_values(array_filter(explode("\n", (string) shell_exec($cli . ' eval-file ' . escapeshellarg("$tmp/own.php") . ' ' . $c . ' ' . escapeshellarg("$tmp/own.json") . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null')), 'strlen')); return json_decode($o ? end($o) : '', true); };
/* The owner's site runs the plugin through a link of its own (another name of a folder: no version changes here). */
$orig = readlink($M->plugin_link);
symlink(realpath($M->plugin_link), "$tmp/owner-plugin");
$mine = "$tmp/owner-plugin";
$point = function ($to) use ($M) { @unlink($M->plugin_link . '.own'); symlink($to, $M->plugin_link . '.own'); rename($M->plugin_link . '.own', $M->plugin_link); };
$vendor = array(); foreach (EfbPayoutMixed::ADDONS as $a) $vendor[$a] = @readlink($M->core_new . '/vendor/' . $a);
$first = $own('put');
register_shutdown_function(function () use ($own, $point, $orig, $M, $tmp) {
	if (readlink($M->plugin_link) !== $orig) $point($orig);
	if (is_file("$tmp/own.json")) $own('clean');
	foreach ((array) glob("$tmp/*") as $f) @unlink($f);
	@rmdir($tmp);
});
$point($mine);
/* The owner, signed in to wp-admin: publishes a page, and (with $days) saves the settings with one value changed. */
$O = new EfbF12bHttp();
$O->auto = false;
$nonce = $O->admin();
$works = function ($days = 0) use ($O, $nonce, $tmp) {
	$r = $O->http('POST', '/wp-json/wp/v2/pages', array('title' => 'R21 owner page', 'status' => 'publish', 'content' => 'x'), array('X-WP-Nonce' => $nonce));
	$id = (int) ($r['json']['id'] ?? 0);
	file_put_contents("$tmp/pages", $id . "\n", FILE_APPEND); // taken away at the end
	if (!$days) return $id > 0;
	$page = (array) $O->ctlb('settings-redacted');
	$page['spam_retention_days'] = (string) $days;
	$s = $O->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($page)));
	return $id > 0 && (!empty($s['json']['data']['success']) || !empty($s['json']['success']));
};
for ($i = 0; $i < 3; $i++) $O->http('GET', '/wp-admin/', null, array(), false); // the plugin's own moves of this row are done
$ready = $works(60); // and so is what a Save of the Settings screen writes in its own form
$first = $own('now');
/** Starts to wait for the test's keys in the settings row; the returned function tells whether they are there. */
$keys = function () use ($cli, $site, $tmp) {
	static $n = 0;
	$f = "$tmp/keys" . (++$n);
	$p = proc_open('exec ' . $cli . ' eval-file ' . escapeshellarg("$tmp/own.php") . ' keys ' . escapeshellarg($f) . ' --path=' . escapeshellarg($site) . ' --allow-root', array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pp);
	return function () use ($f, $p) { clearstatcache(); return is_file($f); };
};
ok('(the owner\'s things are there)', is_array($first) && $ready && $first['form'] !== md5(serialize(null)));
if ($first['payment'] === md5(serialize(null))) echo "(the payments table is not on this site: whether an owner's payment stays is not checked)\n";

/* A run of a test to its end, or killed ($when() true). */
$run = function ($test, $when = null) use ($tmp) {
	static $i = 0;
	$i++;
	$p = proc_open(array('setsid', PHP_BINARY, __DIR__ . '/' . $test), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/out$i", 'w'), 2 => array('file', "$tmp/out$i", 'a')), $pp, dirname(__DIR__));
	$pid = (int) proc_get_status($p)['pid'];
	$t0 = microtime(true);
	$hit = false;
	while (microtime(true) - $t0 < 1200 && proc_get_status($p)['running']) { if ($when && $when()) { $hit = true; posix_kill(-$pid, 9); break; } usleep(20000); }
	if (!$hit && proc_get_status($p)['running']) posix_kill(-$pid, 9);
	proc_close($p);
	return array('out' => (string) file_get_contents("$tmp/out$i"), 'hit' => $hit);
};
$same = function ($name) use ($own, &$first, $M, $mine, $vendor, $H, $site) {
	$now = $own('now');
	ok("{$name}: the log and backups of the moved forms, the gateway's settings, Development Mode, the form and the payment stay, and the whole settings row with who saved it last and when", $now == $first, json_encode(array_keys(array_diff_assoc((array) $now, (array) $first) + array_diff_assoc((array) $first, (array) $now))));
	$v = array(); foreach (EfbPayoutMixed::ADDONS as $a) $v[$a] = @readlink($M->core_new . '/vendor/' . $a);
	ok("{$name}: the site runs the plugin folder the owner chose, the add-ons are linked as before", readlink($M->plugin_link) === $mine && $v === $vendor, readlink($M->plugin_link) . ' ' . json_encode($v));
	ok("{$name}: no record of the run is left", !glob($site . '/wp-content/efb-e2e-made/links-*.json'));
};
$r = $run('test-payout-migrate-http.php');
ok('the migration test ran to its end', strpos($r['out'], 'RESULTS:') !== false, substr($r['out'], -400));
$same('after the migration test');
/* The owner works while the test's keys are in the row: a page, and a Save that stays. */
$k = $keys();
$did = null;
$saved = array();
$r = $run('test-payout-mixed-http.php', function () use ($k, $works, $own, &$did, &$saved) { if ($did === null && $k()) { $did = $works(61); $saved = (array) $own('now'); } return false; });
ok('(while the test\'s keys were in the settings row the owner published a page and saved the settings)', $did === true);
if ($did) foreach (array('row:spam_retention_days', 'col:email', 'col:edit_by', 'col:date') as $x) $first[$x] = $saved[$x] ?? null;
ok('the mixed versions test ran to its end, the first-request check of the payments table among it', strpos($r['out'], 'RESULTS:') !== false && preg_match('/\[PASS\] new-new T4 /', $r['out']), substr($r['out'], -400));
$same('after the mixed versions test');
$old = function () use ($M) { clearstatcache(); return strpos((string) @readlink($M->plugin_link), 'core-' . $M->core_base) !== false; };
$k = $keys();
$did = null;
$r = $run('test-payout-mixed-http.php', function () use ($k, $works, $old, &$did) { if ($did === null && $k()) $did = $works(); return $did !== null && $old(); });
ok('(the owner published a page while the test\'s keys were in the row; then the test was killed while the site ran the old core)', $did === true && $r['hit'] && $old());
for ($i = 0; $i < 2; $i++) $O->http('GET', '/wp-admin/', null, array(), false); // the owner goes on before the next start
$H->ctl('constants'); // the next helper call, whatever it is
$H->ctl('constants');
clearstatcache();
ok('after a kill the next helper call puts the site back on the owner\'s plugin folder', readlink($M->plugin_link) === $mine, (string) readlink($M->plugin_link));
$t = microtime(true);
$r = $run('test-payout-migrate-http.php', function () use ($t) { return microtime(true) - $t > 14; });
if (!$r['hit']) echo "(the second run ended before it was killed)\n";
// the next run puts back what both had changed
$H->ctl('site-keep', (string) getmypid(), '');
$H->ctl('site-release', (string) getmypid());
$same('after both kills and the next run');
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
