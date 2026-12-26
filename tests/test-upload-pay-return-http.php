<?php
/**
 * The older Persia Pay field in a form with file fields: the visitor leaves the page for the bank and comes back in a new
 * page (a new session). The files attached before the payment stay attached to the order; the visitor attaches none twice.
 *
 *  1. paid, back in a new session: the entry holds the answers, the payment and every file (single and several), with
 *     plain addresses and no token;
 *  2. cancelled, paid with a second order from the new page: the files go along;
 *  3. what is refused stays refused: before the payment, for another order, another form, another field, another file, a
 *     file the starting page did not upload, the first page's own token in a new session, an order that is completed;
 *  4. an order that was started before the update (its start names no session): the file is attached again in the new page
 *     and the entry is stored;
 *  5. the page the bank opens in another tab or browser asks for its order with the key of the return address: the answers
 *     while the order waits, the confirmation code once it is stored, nothing without the right key and authority.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-upload-pay-return-http.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected = true) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . substr(var_export($actual, true), 0, 900) . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
$H->fill = 4;
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$po = function (...$args) use ($H) {
	$H->auto_keep();
	$out = shell_exec(implode(' ', array_map('escapeshellarg', array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', __DIR__ . '/e2e-wp/ctl-payout.php'), array_map('strval', $args), array('--path=' . $H->site, '--allow-root')))) . ' 2>/dev/null');
	$l = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};
$H->ctl('plan', '3');
$wp = function ($code) use ($H) { $H->auto_keep(); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $code, '--path=' . $H->site, '--allow-root')))) . ' 2>/dev/null')); };

// ZarinPal's v4 API for the older field (the add-on's own curl calls): an authority is paid when the test says so.
$H->temp_mu('efb-e2e-zp-return.php', file_get_contents(__DIR__ . '/e2e-wp/zp-return-stand-in.php'));
$bank = function ($pay) use ($H) { return json_decode($H->http('POST', '/wp-json/efb-e2e/v1/zp-return', array('pay' => $pay))['body'], true); };
// Without the stand-in the add-on would ask ZarinPal itself: stop here.
$zp = $bank(0);
if (!is_array($zp) || !array_key_exists('authority', $zp)) { echo "[FAIL] the ZarinPal stand-in does not answer: nothing was run\nRESULTS: 0 passed, 1 failed\n"; exit(1); }
$H->ctl('addon-flag', 'AdnPPF', '1');
$po('keys', 'old');

$F = $po('legacy-form', 'persiaPay', 'PAY-OUT return', '', 'files');
$G = $po('legacy-form', 'persiaPay', 'PAY-OUT return other', '', 'files');
if (empty($F['cv']) || empty($G['cv'])) { echo "[FAIL] the forms were not made\nRESULTS: 0 passed, 1 failed\n"; exit(1); }

/* A visitor's page: its session. */
$page = function ($F) use ($H) { $H->fresh_jar(); return $H->prepare($F['form_id']); };
$png = function ($n) { $im = imagecreatetruecolor(4, 4); imagefill($im, 0, 0, imagecolorallocate($im, $n % 255, 30, 60)); ob_start(); imagepng($im); return ob_get_clean(); };
$n = 0;
$upload = function ($P, $F, $field, $name) use ($H, $png, &$n) {
	$b = 'EFB' . bin2hex(random_bytes(12)); $body = '';
	foreach (array('id' => $field, 'pl' => 'msg', 'nonce_msg' => $P['json']['nonce'], 'sid' => $P['json']['sid'], 'fid' => $F['form_id'], 'page_id' => '0', 'ut' => '1') as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
	$body .= "--$b\r\nContent-Disposition: form-data; name=\"async-upload\"; filename=\"$name\"\r\nContent-Type: image/png\r\n\r\n" . $png(++$n) . "\r\n--$b--\r\n";
	$d = EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/file/upload', $body, array('Content-Type' => 'multipart/form-data; boundary=' . $b, 'X-WP-Nonce' => $P['json']['nonce'], 'sid' => $P['json']['sid'], 'X-EFB-Form-Id' => (string) $F['form_id']), false));
	if (empty($d['file']['url'])) throw new RuntimeException('upload failed: ' . json_encode($d));
	return array('id_' => $field, 'name' => 'f', 'type' => 'file', 'value' => '@file@', 'url' => $d['file']['url'], 'id_ob' => $d['name'], 'ut' => $d['ut'], 'n' => $d['name']);
};
$rows = function ($F, $files) {
	return array_merge(array(array('id_' => $F['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'payer@example.test'),
		array('id_' => $F['radio'], 'id_ob' => $F['o1'], 'name' => 'Ticket', 'type' => 'payRadio', 'value' => 'Adult', 'price' => '250000')), $files);
};
/* As persia_pay-efb.js starts a payment: the session of the uploads, and the order before (after a cancel). */
$start = function ($P, $F, $files, $x = null) use ($H, $rows) {
	$x = $x === null ? array('up_sid' => $P['json']['sid']) : $x;
	return EfbF11Http::answer($H->submit($F['form_id'], $rows($F, $files), $x + array('type' => 'payment', 'name' => 'PAY-OUT return'), $P, 'forms/payment/persia/add'));
};
/* The page keeps the answers with the tokens of the order. */
$kept = function ($files, $add) { foreach ($files as $i => $r) if (isset($add['ut'][$r['n']])) $files[$i]['ut'] = $add['ut'][$r['n']]; return $files; };
$send = function ($P, $F, $files, $order, $auth) use ($H, $rows) {
	return EfbF11Http::answer($H->submit($F['form_id'], $rows($F, $files), array('type' => 'payment', 'payid' => $order, 'payment' => 'persiaPay', 'auth' => $auth, 'name' => 'PAY-OUT return'), $P));
};
$entry = function ($F, $track) use ($H) { foreach ((array) $H->ctl('entries', (string) $F['form_id']) as $e) if ($e['track'] === $track) return $e; return array('read_' => '', 'content' => array(), 'raw' => ''); };
$urls = function ($e) { $o = array(); foreach ((array) $e['content'] as $r) if (is_array($r) && !empty($r['url'])) $o[] = basename($r['url']); sort($o); return $o; };
$names = function ($files) { $o = array_column($files, 'n'); sort($o); return $o; };
$not = function ($r) { return array(!empty($r['success']), $r['code'] ?? ''); };
$no = array(false, 'efb_file_not_owned');

try {
	/* ---------------------------------------------------------------- 1 */
	$P = $page($F);
	$files = array($upload($P, $F, $F['cv'], 'cv.png'), $upload($P, $F, $F['docs'], 'a.png'), $upload($P, $F, $F['docs'], 'b.png'));
	$add = $start($P, $F, $files);
	$one = (string) ($add['id'] ?? '');
	$e = $entry($F, $one);
	t('1 the payment starts: a waiting order', array(!empty($add['success']), (string) $e['read_']), array(true, '2'));
	t('1 each file belongs to the order from now on', array_map(function ($f) use ($add) { return isset($add['ut'][$f['n']]) && $add['ut'][$f['n']] !== $f['ut']; }, $files), array(true, true, true));
	$auth1 = $bank(0)['authority'];
	$mine = $kept($files, $add);
	$N = $page($F);
	$r = $send($N, $F, $mine, $one, $auth1);
	t('3 before the payment the order waits', array(!empty($r['success']), (string) $entry($F, $one)['read_']), array(false, '2'));

	// Another visitor's order, paid: it takes only the files of the page that started it.
	$P2 = $page($F);
	$x = $upload($P2, $F, $F['cv'], 'x.png');
	$add2 = $start($P2, $F, array($x, $mine[1]));
	$two = (string) ($add2['id'] ?? '');
	$auth2 = $bank(1)['authority'];
	t('3 a start answers only for files of its own page', array_keys((array) ($add2['ut'] ?? array())), array($x['n']));
	$own = $kept(array($x), $add2);
	$N = $page($F);
	t('3 refused: the files of another order', $not($send($N, $F, $mine, $two, $auth2)), $no);
	t('3 refused: the token of another file', $not($send($N, $F, array(array('ut' => $mine[0]['ut']) + $own[0]), $two, $auth2)), $no);
	t('3 refused: another field', $not($send($N, $F, array($own[0], array('id_' => $F['docs'], 'ut' => $own[0]['ut']) + $files[0]), $two, $auth2)), $no);
	t('3 refused: the first page\'s own token in a new session', $not($send($N, $F, array($x), $two, $auth2)), $no);
	t('3 the order still waits', (string) $entry($F, $two)['read_'], '2');
	$r = $send($N, $F, $own, $two, $auth2);
	t('1 paid, back in a new session: the entry is stored with the file', array(!empty($r['success']), $r['track'] ?? '', (string) $entry($F, $two)['read_'], $urls($entry($F, $two))), array(true, $two, '0', array($x['n'])));
	$N = $page($F);
	t('3 a completed order hands its file to no other order', empty($start($N, $F, $own, array('up_sid' => $N['json']['sid'], 'up_order' => $two))['ut']), true);

	/* ---------------------------------------------------------------- 2: the first order was cancelled */
	$N = $page($F);
	$new = $upload($N, $F, $F['docs'], 'c.png');
	$again = array($mine[0], $mine[1], $new); // b.png was taken out, c.png added on the page the visitor came back to
	$add3 = $start($N, $F, $again, array('up_sid' => $N['json']['sid'], 'up_order' => $one));
	$three = (string) ($add3['id'] ?? '');
	t('2 cancelled, a second order: every file goes along', array(!empty($add3['success']), count((array) ($add3['ut'] ?? array()))), array(true, 3));
	$auth3 = $bank(1)['authority'];
	$again = $kept($again, $add3);
	// The same files through another form are not that form's.
	$Q = $page($G);
	$gx = $upload($Q, $G, $G['cv'], 'g.png');
	$add4 = $start($Q, $G, array($gx, array('id_' => $G['docs']) + $again[1]), array('up_sid' => $Q['json']['sid'], 'up_order' => $three));
	$auth4 = $bank(1)['authority'];
	t('3 another form: a start answers only for its own files', array_keys((array) ($add4['ut'] ?? array())), array($gx['n']));
	$gown = $kept(array($gx), $add4);
	t('3 refused: a file of another form', $not($send($page($G), $G, array($gown[0], array('id_' => $G['docs']) + $again[1]), (string) ($add4['id'] ?? ''), $auth4)), $no);
	$r = $send($page($F), $F, $again, $three, $auth3);
	$e = $entry($F, $three);
	$pay = array_values(array_filter((array) $e['content'], function ($x) { return is_array($x) && ($x['type'] ?? '') === 'payment'; }));
	t('2 paid: the entry holds the answer, every file and the payment', array(!empty($r['success']), (string) $e['read_'], $urls($e), count($pay), strpos((string) $e['raw'], 'payer@example.test') !== false), array(true, '0', $names($again), 1, true));
	t('1 no token in an entry', array(preg_match('/"ut\\\\*"/', (string) $e['raw']), strpos((string) $e['raw'], substr($again[0]['ut'], 11))), array(0, false));
	t('3 a completed order takes nothing more', !empty($send($page($F), $F, $again, $three, $auth3)['success']), false);

	/* ---------------------------------------------------------------- 4 */
	$P = $page($F);
	$old = $upload($P, $F, $F['cv'], 'old.png');
	$add5 = $start($P, $F, array($old), array());
	$auth5 = $bank(1)['authority'];
	$five = (string) ($add5['id'] ?? '');
	t('4 a page from before the update starts as before', array(!empty($add5['success']), empty($add5['ut'])), array(true, true));
	$N = $page($F);
	t('4 its file is asked for again', $not($send($N, $F, array($old), $five, $auth5)), $no);
	$re = $upload($N, $F, $F['cv'], 'again.png');
	$r = $send($N, $F, array($re), $five, $auth5);
	t('4 attached again: the paid entry is stored', array(!empty($r['success']), (string) $entry($F, $five)['read_'], $urls($entry($F, $five))), array(true, '0', array($re['n'])));

	/* ---------------------------------------------------------------- 5 */
	$ask = function ($k, $a) use ($H) { $r = $H->http('POST', '/wp-json/Emsfb/v1/forms/payment/persia/back', array('k' => $k, 'a' => $a)); return array($r['status'], EfbF11Http::answer($r)); };
	$P = $page($F);
	$cv = array('_nam' => 'my cv.png', 'form_id' => $F['form_id']) + $upload($P, $F, $F['cv'], 'cv.png');
	$more = array($cv, array('id_' => $F['note'], 'type' => 'text', 'value' => 'two < three & <c <b>bold</b>', 'form_id' => $F['form_id']), array('id_' => 'pw1', 'type' => 'password', 'value' => 'not-kept', 'form_id' => $F['form_id']), array('id_' => 'other', 'type' => 'text', 'value' => 'x', 'form_id' => $G['form_id']));
	$add6 = $start($P, $F, $more);
	$six = (string) ($add6['id'] ?? '');
	$b = $bank(1);
	parse_str((string) parse_url((string) $b['url'], PHP_URL_QUERY), $q);
	$key = (string) ($q['efb_pp'] ?? '');
	t('5 the return address carries a key, the page is not told it', array(preg_match('/^[A-Za-z0-9]{32}$/', $key), $key !== '' && strpos(json_encode($add6), $key) !== false), array(1, false));
	$H->fresh_jar(); // another browser: no cookie, no nonce
	list(, $d) = $ask($key, $b['authority']);
	$by = array_column((array) ($d['rows'] ?? array()), null, 'id_');
	t('5 another browser: the waiting order with its answers', array($d['state'] ?? '', $d['id'] ?? '', $d['form'] ?? 0, $by[$F['email']]['value'] ?? '', $by[$F['radio']]['value'] ?? ''), array('open', $six, $F['form_id'], 'payer@example.test', 'Adult'));
	t('5 ... the file by its name, with the proof of this order', array($by[$F['cv']]['_nam'] ?? '', $by[$F['cv']]['_ord'] ?? '', $by[$F['cv']]['ut'] ?? ''), array('my cv.png', $six, $add6['ut'][$cv['n']] ?? '-'));
	t('5 ... no password, nothing of another form, no markup', array(isset($by['pw1']), isset($by['other']), strpos((string) ($by[$F['note']]['value'] ?? ''), '<b>')), array(false, false, false));
	t('5 another authority, an unknown key, no key: nothing', array($ask($key, str_pad('A', 36, '1'))[1]['state'] ?? '', $ask(str_repeat('a', 32), $b['authority'])[1]['state'] ?? '', $ask('', $b['authority'])[0]), array('none', 'none', 401));
	t('5 ... the text as it was typed', $by[$F['note']]['value'] ?? '', 'two < three & < c < b>bold< /b>');
	$left = "global \$wpdb;foreach(\$wpdb->get_col(\"SELECT option_value FROM {\$wpdb->options} WHERE option_name LIKE 'emsfb\\\\_ppay\\\\_%'\") as \$v){\$v=json_decode(substr(\$v,strpos(\$v,'|')+1),true);if(\$v['o']==='%s')echo count(\$v['r']);}";
	t('5 before it is sent the copy waits', (int) $wp(str_replace('%s', $six, $left)) > 0, true);
	$r = $send($page($F), $F, array($by[$F['cv']] + array('n' => $cv['n'])), $six, $b['authority']);
	t('5 sent from there: the entry is stored with the file', array(!empty($r['success']), $urls($entry($F, $six))), array(true, array($cv['n'])));
	t('5 stored: the copy of the answers is empty at once', $wp(str_replace('%s', $six, $left)), '0');
	list(, $d) = $ask($key, $b['authority']);
	t('5 stored: the confirmation code, no answers any more', array($d['state'] ?? '', $d['id'] ?? '', $d['rows'] ?? null), array('done', $six, array()));
	// Personal data: a waiting copy with the address goes with WordPress' eraser; the copy of somebody else stays.
	$add8 = $start($page($F), $F, array());
	$erase = "\$n=0;foreach(apply_filters('wp_privacy_personal_data_erasers',array()) as \$k=>\$e)if(\$k==='efb-persiapay')\$n=(int)\$e['callback']('%s',1)['items_removed'];echo \$n;";
	t('5 erase another address: the copy stays', array($wp(sprintf($erase, 'ayer@example.test')), (int) $wp(str_replace('%s', $add8['id'] ?? '-', $left)) > 0), array('0', true));
	t('5 erase the address: the copy is gone', array($wp(sprintf($erase, 'Payer@example.test')), $wp(str_replace('%s', $add8['id'] ?? '-', $left))), array('1', ''));
	$guide = $wp('require_once ABSPATH . "wp-admin/includes/class-wp-screen.php"; require_once ABSPATH . "wp-admin/includes/screen.php"; set_current_screen("dashboard"); $GLOBALS["wp_current_filter"][] = "admin_init"; foreach ($GLOBALS["wp_filter"]["admin_init"]->callbacks as $c) foreach ($c as $f) if ($f["function"] instanceof Closure && strpos((new ReflectionFunction($f["function"]))->getFileName(), "persiapay") !== false) $f["function"](); if (!class_exists("WP_Privacy_Policy_Content")) require_once ABSPATH . "wp-admin/includes/class-wp-privacy-policy-content.php"; echo "\n", json_encode(array_values((array) (static function () { $p = new ReflectionProperty("WP_Privacy_Policy_Content", "policy_content"); $p->setAccessible(true); return $p->getValue(); })()));');
	t("5 WordPress' privacy policy guide names the copy", strpos($guide, 'Persia Pay') !== false && strpos($guide, 'copy of your answers') !== false && strpos($guide, 'about a day') !== false, true);
	// A copy over the limit is not kept; the payment starts all the same.
	$add9 = $start($page($F), $F, array(array('id_' => $F['note'], 'type' => 'text', 'value' => str_repeat('long ', 220000), 'form_id' => $F['form_id'])));
	t('5 very long answers: the payment starts, no copy', array(!empty($add9['success']), $wp(str_replace('%s', $add9['id'] ?? '-', $left))), array(true, ''));
	$miss = 0;
	for ($i = 0; $i < 130 && !$miss; $i++) if ($ask(str_repeat('b', 32), $b['authority'])[0] === 429) $miss = $i;
	t('5 too many look-ups from one address wait a minute', $miss > 20, true);
	$add7 = $start($page($F), $F, array(), array('keep' => 0));
	t('5 a kiosk page keeps nothing', array(!empty($add7['success']), strpos((string) $bank(0)['url'], 'efb_pp')), array(true, false));
} catch (Throwable $ex) {
	t('no error: ' . $ex->getMessage() . ' (' . $ex->getLine() . ')', false);
}
$po('form-delete', $F['form_id'], $G['form_id']);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
