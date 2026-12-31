<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * A page that was opened before the plugin was updated, or whose script a cache, an optimiser or a CDN still has: that
 * script (4.3.1 and older) knows no upload token. It sends the file, keeps only the address of the answer (file.url)
 * and sends the row {id_, name, amount, type, value: '@file@', url, session, page_id, form_id}. Its entry is stored, and
 * the file is checked exactly as a current page's: form, field, session, expiry, not in another entry.
 *
 *  1. every field that uploads (file, image, private folder, drag and drop, audio / video / screen recording), a second
 *     step, a signature beside them, signed out and signed in, a registration form: stored, with the plain address and
 *     no token anywhere in the entry.
 *  2. a current script says that it keeps the token (ut=1): its answer is as it always was (the plain address and ut).
 *  3. refused as before: the plain address without a token, another visitor's file (same internet address, with and
 *     without its token), another form, another field, a changed or cut token, a file that is in an entry already.
 *  4. refused with a way on: the page got a new session after the upload; the file was attached before the update (its
 *     answer had no token). The message names the field; attached again in the same page the entry is stored; a Send
 *     without it is held once and says so.
 *  5. emsfb_upload_require_token off: the 4.3.1 rule, as before.
 *
 * Needs the e2e site: EFB_WP_LOAD=/path/wp-load.php, or EFB_E2E_SITE_DIR (tests/e2e-wp/README.md);
 * [SKIP] otherwise. Run: php tests/test-upload-old-page-http.php
 */
$wp_load = getenv('EFB_WP_LOAD') ?: (getenv('EFB_E2E_SITE_DIR') ? rtrim(getenv('EFB_E2E_SITE_DIR'), '/') . '/wp-load.php' : '');
if ($wp_load === '' || !is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found (EFB_WP_LOAD / EFB_E2E_SITE_DIR)\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require_once __DIR__ . '/run-mark.php';
require $wp_load;
global $wpdb;
use Emsfb\Upload_Guard as G;

$passed = 0; $failed = 0;
$check = function ($ok, $label, $detail = null) use (&$passed, &$failed) {
	if ($ok) { $passed++; echo "[PASS] $label\n"; return; }
	$failed++; echo "[FAIL] $label" . ($detail !== null ? ' ' . substr(wp_json_encode($detail), 0, 500) : '') . "\n";
};
$forms = array(); $paths = array(); $user = 0;
$saved_opts = array(); foreach (array('efb_e2e_f07_quota', 'efb_e2e_f07_require', 'efb_e2e_f07_plan') as $k) $saved_opts[$k] = get_option($k, null);
$health = get_option(\Emsfb\Request_Health::OPTION, null);
$mu_src = __DIR__ . '/e2e-wp/mu-plugins/efb-e2e-f07.php'; $mu_dst = WPMU_PLUGIN_DIR . '/efb-e2e-f07.php';
if (!is_readable($mu_dst) || md5_file($mu_dst) !== md5_file($mu_src)) {
	wp_mkdir_p(WPMU_PLUGIN_DIR);
	copy($mu_src, $mu_dst . '.tmp') && rename($mu_dst . '.tmp', $mu_dst);
	sleep(3);
}
delete_option('efb_e2e_f07_require');
update_option('efb_e2e_f07_plan', 1, false);
update_option('efb_e2e_f07_quota', 50, false);
\Emsfb\Rate_Limit::reset_scopes(array('upq', 'upip'));

$make_form = function ($name, $fields, $type = 'form', $steps = 1) use ($wpdb, &$forms) {
	$rows = array(array('type' => $type, 'steps' => $steps, 'formName' => $name, 'email' => '', 'captcha' => false, 'sendEmail' => '0', 'smsnoti' => '0', 'stateForm' => '0', 'trackingCode' => true, 'thank_you' => 'msg', 'thank_you_message' => array('thankYou' => 'ok', 'done' => 'ok')));
	for ($s = 1; $s <= $steps; $s++) $rows[] = array('id_' => (string) $s, 'type' => 'step', 'dataId' => (string) $s, 'id' => (string) $s, 'name' => 'Step ' . $s, 'step' => (string) $s, 'amount' => $s === 1 ? 1 : $s * 10, 'visible' => 1);
	$a = 2;
	foreach ($fields as $id => $f) $rows[] = array_merge(array('id_' => $id, 'dataId' => $id . '-id', 'type' => 'file', 'name' => $id, 'step' => (string) $steps, 'amount' => $a++, 'required' => '1', 'visible' => 1, 'file' => 'allformat', 'value' => 'allformat', 'max_fsize' => '1'), $f);
	$wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => $name, 'form_type' => $type, 'form_structer' => str_replace('"', '\\"', wp_json_encode($rows, JSON_UNESCAPED_UNICODE)), 'form_email' => '', 'form_created_by' => 1));
	return $forms[] = (int) $wpdb->insert_id;
};
$cookies = array();
$json = function ($route, $data, $headers = array()) use (&$cookies) {
	$r = wp_remote_post(rest_url('Emsfb/v1/' . $route), array('timeout' => 40, 'cookies' => $cookies, 'headers' => array_merge(array('Origin' => home_url(), 'Content-Type' => 'application/json'), $headers), 'body' => wp_json_encode($data)));
	if (is_wp_error($r)) throw new RuntimeException('HTTP failure: ' . $r->get_error_code());
	$d = json_decode(wp_remote_retrieve_body($r), true);
	return is_array($d) && isset($d['data']) ? $d['data'] : $d;
};
$prepare = function ($fid) use ($json) {
	$c = $json('forms/session/prepare', array('form_id' => $fid));
	if (empty($c['sid'])) throw new RuntimeException('prepare failed ' . wp_json_encode($c));
	return $c;
};
/* $more: ut=1 is a current script; none is the script of 4.3.1 (the fields it sends are below). */
$upload = function ($ctx, $fid, $field, $name, $bytes, $mime = 'image/png', $more = array()) use (&$paths, &$cookies) {
	$b = 'EFB' . str_replace('-', '', wp_generate_uuid4()); $body = '';
	foreach (array_merge(array('id' => $field, 'pl' => 'msg', 'nonce_msg' => $ctx['nonce'], 'sid' => $ctx['sid'], 'fid' => $fid, 'page_id' => '0'), $more) as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
	$body .= "--$b\r\nContent-Disposition: form-data; name=\"async-upload\"; filename=\"$name\"\r\nContent-Type: $mime\r\n\r\n" . $bytes . "\r\n--$b--\r\n";
	$r = wp_remote_post(rest_url('Emsfb/v1/forms/file/upload'), array('timeout' => 40, 'cookies' => $cookies, 'headers' => array('Origin' => home_url(), 'Content-Type' => 'multipart/form-data; boundary=' . $b, 'X-WP-Nonce' => $ctx['nonce'], 'X-EFB-Form-Id' => (string) $fid, 'sid' => $ctx['sid']), 'body' => $body));
	$d = is_wp_error($r) ? array() : json_decode(wp_remote_retrieve_body($r), true);
	$d = isset($d['data']) ? $d['data'] : $d;
	if (empty($d['file']['url'])) throw new RuntimeException('upload failed: ' . wp_json_encode($d));
	if ($p = G::locate_upload($d['name'])) $paths[] = $p;
	return $d;
};
$old_row = function ($field, $up, $fid, $extra = array()) {
	return array_merge(array('id_' => $field, 'name' => $field, 'amount' => 2, 'type' => 'image/png', 'value' => '@file@', 'url' => is_array($up) ? $up['file']['url'] : $up, 'session' => 'reciveFromClient', 'page_id' => 0, 'form_id' => $fid), $extra);
};
$submit = function ($ctx, $fid, $rows, $type = 'form') use ($json) {
	return $json('forms/message/add', array('id' => (string) $fid, 'name' => 'old', 'sid' => $ctx['sid'], 'page_id' => '0', 'url' => home_url('/'), 'type' => $type, 'valid' => '', 'request_id' => wp_generate_uuid4(), 'runtime_token' => $ctx['runtime_token'], 'value' => wp_json_encode($rows)), array('X-WP-Nonce' => $ctx['nonce'], 'form-id' => (string) $fid, 'sid' => $ctx['sid']));
};
$entries = function ($fid) use ($wpdb) { return $wpdb->get_col($wpdb->prepare("SELECT content FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d ORDER BY msg_id", $fid)); };
$clean = function ($s, $ups) { // every file is in the entry by its plain address, and no token is
	foreach ($ups as $u) if (strpos($s, $u['name'] . '\\"') === false || (!empty($u['ut']) && strpos($s, substr($u['ut'], 11)) !== false)) return false;
	return strpos($s, '#ut=') === false && strpos($s, '\\"ut\\"') === false;
};
$no = function ($d) { return empty($d['success']) && ($d['code'] ?? '') === 'efb_file_not_owned'; };
$png = function ($n) { $im = imagecreatetruecolor(4, 4); imagefill($im, 0, 0, imagecolorallocate($im, $n % 255, 30, 60)); ob_start(); imagepng($im); return ob_get_clean(); };
/* The smallest WebM with a duration (2 s): EBML header, one Segment with its Info. */
$webm = "\x1A\x45\xDF\xA3\x87\x42\x82\x84webm" . "\x18\x53\x80\x67\x97" . "\x15\x49\xA9\x66\x92" . "\x2A\xD7\xB1\x83\x0F\x42\x40" . "\x44\x89\x88" . pack('E', 2000.0);

try {
	/* ------------------------------------------------ 1. every field that uploads */
	$pick = array('file' => 'image', 'value' => 'image');
	$A = $make_form('old page', array('doc' => array(), 'img' => $pick, 'prv' => array('file_store' => 'private'), 'dad' => array('type' => 'dadfile') + $pick), 'form', 2);
	$R = $make_form('old page rec', array('aud' => array('type' => 'audio_recorder', 'value' => ''), 'vid' => array('type' => 'video_recorder', 'value' => ''), 'scr' => array('type' => 'screen_recorder', 'value' => ''), 'sg' => array('type' => 'esign', 'value' => '')));
	$four = function ($c) use ($upload, $A, $png) {
		$u = array();
		foreach (array('doc' => 1, 'img' => 2, 'prv' => 3, 'dad' => 4) as $f => $n) $u[$f] = $upload($c, $A, $f, "f$n.png", $png($n));
		return $u;
	};
	$rows_of = function ($ups, $fid) use ($old_row) { $r = array(); foreach ($ups as $f => $u) $r[] = $old_row($f, $u, $fid); return $r; };
	$c = $prepare($A);
	$u = $four($c);
	$d = $submit($c, $A, $rows_of($u, $A));
	$e = $entries($A);
	$check(!empty($d['success']) && count($e) === 1, 'signed out: file, image, private and drag and drop fields of a two-step form: the entry is stored', $d);
	$check($e && $clean($e[0], $u), 'the entry has the plain addresses and no token', $e ? $e[0] : null);

	$c = $prepare($R);
	$rec = array();
	foreach (array('aud', 'vid', 'scr') as $f) $rec[$f] = $upload($c, $R, $f, 'r.webm', $webm, 'video/webm', array('recorder_type' => $f, 'recording_duration' => '2'));
	$rows = $rows_of($rec, $R);
	foreach ($rows as &$r) $r['recording_duration'] = 2;
	unset($r);
	$rows[] = array('id_' => 'sg', 'name' => 'sg', 'amount' => 5, 'type' => 'esign', 'value' => 'data:image/png;base64,' . base64_encode($png(9)), 'session' => 'reciveFromClient', 'form_id' => $R);
	$d = $submit($c, $R, $rows);
	$e = $entries($R);
	$check(!empty($d['success']) && count($e) === 1 && $clean($e[0], $rec), 'voice, video and screen recordings beside a signature: the entry is stored, no token in it', $d);
	$check($e && strpos($e[0], ';base64,') !== false, 'the signature is in the entry');

	$user = wp_insert_user(array('user_login' => 'old_page_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'old-page-' . wp_rand() . '@example.test', 'role' => 'subscriber'));
	$exp = time() + 3600;
	$cookies = array(LOGGED_IN_COOKIE => wp_generate_auth_cookie($user, $exp, 'logged_in', \WP_Session_Tokens::get_instance($user)->create($exp)));
	$c = $prepare($A);
	$u_in = $four($c);
	$d = $submit($c, $A, $rows_of($u_in, $A));
	$check(!empty($d['success']) && count($entries($A)) === 2, 'signed in: the entry is stored', $d);
	$c_in = $prepare($A); $f_in = $upload($c_in, $A, 'doc', 'in.png', $png(20));
	$cookies = array();

	$G = $make_form('old page register', array(
		'usernameRegisterEFB' => array('type' => 'text', 'value' => ''), 'emailRegisterEFB' => array('type' => 'email', 'value' => ''), 'passwordRegisterEFB' => array('type' => 'password', 'value' => ''), 'cv' => $pick,
	), 'register');
	$c = $prepare($G);
	$cv = $upload($c, $G, 'cv', 'cv.png', $png(21));
	$login = 'oldpage' . wp_rand();
	sleep(3); // sent faster than the site's minimum time, a registration is refused as spam
	$d = $submit($c, $G, array(
		array('id_' => 'usernameRegisterEFB', 'name' => 'u', 'type' => 'text', 'value' => $login, 'form_id' => $G), array('id_' => 'emailRegisterEFB', 'name' => 'e', 'type' => 'email', 'value' => $login . '@example.test', 'form_id' => $G),
		array('id_' => 'passwordRegisterEFB', 'name' => 'p', 'type' => 'password', 'value' => 'Pw-' . $login . '-9x', 'form_id' => $G), $old_row('cv', $cv, $G),
	), 'register');
	$new = get_user_by('login', $login);
	$e = $entries($G);
	$check(!empty($d['success']) && $e && $clean($e[0], array($cv)), 'a registration form keeps the attached file (plain address, no token)', array($d, $e));
	if ($new) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($new->ID); }

	/* ------------------------------------------------ 2. a current script */
	$c = $prepare($A);
	$n = $upload($c, $A, 'doc', 'n.png', $png(30), 'image/png', array('ut' => '1'));
	$check(preg_match('/\/' . preg_quote($n['name'], '/') . '$/', $n['file']['url']) && preg_match('/^[0-9]{10}\.[a-f0-9]{32}$/', $n['ut'] ?? ''), 'a current script (ut=1) gets the plain address and the token beside it', $n);
	foreach (array('includes/admin/assets/js/new-efb.js') as $js) $check(preg_match("/append\('ut', *'1'\)/", file_get_contents(dirname(__DIR__) . '/' . $js)) === 1, "$js says that it keeps the token");

	/* ------------------------------------------------ 3. whose file it is */
	$S = $make_form('old page one', array('one' => array('required' => '0'), 'two' => array('required' => '0'), 'tx' => array('type' => 'text', 'value' => '', 'required' => '0')));
	$c = $prepare($S); $other = $prepare($S); // two visitors behind one internet address
	$m = $upload($c, $S, 'one', 'm.png', $png(40));
	$x = $upload($other, $S, 'one', 'x.png', $png(41));
	$plain = strtok($x['file']['url'], '#');
	$ut = $x['ut'];
	$tries = array(
		'another visitor\'s file by its address' => $plain,
		'another visitor\'s file with its token' => $x['file']['url'],
		'a changed token' => strtok($m['file']['url'], '#') . '#ut=' . substr($m['ut'], 0, 11) . strrev(substr($m['ut'], 11)),
		'a cut token' => strtok($m['file']['url'], '#') . '#ut=' . substr($m['ut'], 0, 20),
		'an empty token' => strtok($m['file']['url'], '#') . '#ut=',
		'another file\'s token' => $plain . '#ut=' . $m['ut'],
		'the visitor\'s own file by its address only' => strtok($m['file']['url'], '#'),
	);
	foreach ($tries as $label => $url) $check($no($d = $submit($c, $S, array($old_row('one', $url, $S)))), 'refused: ' . $label, $d);
	$check($no($d = $submit($c, $S, array($old_row('one', $x, $S, array('ut' => $m['ut'])))) ), 'refused: another visitor\'s file beside a token of one\'s own', $d);
	$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%emsfb\\_ufr\\_%'"); // field one was just refused: not what is asked here
	$check($no($d = $submit($c, $S, array($old_row('two', $m, $S)))), 'refused: a file of another field', $d);
	$check($no($d = $submit($c, $S, array($old_row('one', $f_in, $S)))), 'refused: a file of another form, uploaded signed in', $d);
	$check(count($entries($S)) === 0, 'none of them stored an entry');
	$check(!empty($submit($c, $S, array($old_row('one', $m, $S)))['success']) && count($entries($S)) === 1, 'the visitor\'s own file is stored');
	$c = $prepare($S);
	$check($no($d = $submit($c, $S, array($old_row('one', $m, $S)))), 'refused: a file that is in an entry already', $d);

	/* ------------------------------------------------ 4. a way on */
	$c = $prepare($S);
	$late = $upload($c, $S, 'two', 'l.png', $png(50));
	$c = $prepare($S); // the page got a new session
	$d = $submit($c, $S, array($old_row('two', $late, $S)));
	$check($no($d) && ($d['field_id'] ?? '') === 'two', 'a new session after the upload: refused at the field', $d);
	$before = wp_upload_bits('efb-PLG-261225-beforeUPDATE.png', null, $png(51)); $paths[] = $before['file'];
	wp_cache_delete(G::PENDING_OPTION, 'options');
	update_option(G::PENDING_OPTION, array(basename($before['file']) => time()) + (array) get_option(G::PENDING_OPTION, array()), false); // the ledger row 4.3.1 wrote
	$d = $submit($c, $S, array(array('id_' => 'tx', 'name' => 'tx', 'type' => 'text', 'value' => 'kept', 'form_id' => $S), $old_row('two', $before['url'], $S)));
	$check($no($d) && ($d['field_id'] ?? '') === 'two' && strpos($d['m'] ?? '', '<b>two</b>') !== false, 'attached before the update: refused at the field, the message names it', $d);
	// The same file chosen again there raises no event: the next Send has no row of it. That is said once, then the visitor's.
	$text = array('id_' => 'tx', 'name' => 'tx', 'type' => 'text', 'value' => 'without', 'form_id' => $S); $n = count($entries($S));
	$other = $prepare($S); $d = $submit($other, $S, array($text));
	$check(!empty($d['success']) && count($entries($S)) === $n + 1, 'another visitor sends without a file as ever', $d);
	$d = $submit($c, $S, array($text));
	$check(empty($d['success']) && ($d['field_id'] ?? '') === 'two' && ($d['code'] ?? '') === 'efb_file_not_attached' && count($entries($S)) === $n + 1, 'the next Send without the file is held: it says that the file is not attached', $d);
	$d = $submit($c, $S, array($text));
	$check(!empty($d['success']) && count($entries($S)) === $n + 2, 'Send once more: the entry is stored without it', $d);
	$c = $prepare($S); $d = $submit($c, $S, array($old_row('two', $before['url'], $S)));
	$check($no($d), 'the unverified file itself is refused as before', $d);
	$again = $upload($c, $S, 'two', 'a.png', $png(52));
	$d = $submit($c, $S, array(array('id_' => 'tx', 'name' => 'tx', 'type' => 'text', 'value' => 'kept', 'form_id' => $S), $old_row('two', $again, $S)));
	$e = $entries($S);
	$check(!empty($d['success']) && count($e) === $n + 3 && strpos($e[$n + 2], 'kept') !== false && $clean($e[$n + 2], array($again)), 'attached again in the same page: the entry is stored', $d);

	/* ------------------------------------------------ 5. the owner's switch */
	$c = $prepare($S);
	$w = $upload($c, $S, 'one', 'w.png', $png(60));
	$c = $prepare($S);
	update_option('efb_e2e_f07_require', 'off', false);
	$d = $submit($c, $S, array($old_row('one', $w, $S)));
	delete_option('efb_e2e_f07_require');
	$e = $entries($S);
	$check(!empty($d['success']) && $clean(end($e), array($w)), 'emsfb_upload_require_token off: the pending record of this form field is enough, as before', $d);
} catch (Throwable $ex) {
	$failed++; echo '[FAIL] exception: ' . $ex->getMessage() . "\n";
} finally {
	foreach ($forms as $fid) {
		$ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT msg_id FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d", $fid)));
		if ($ids) \Emsfb\Privacy::purge_entries($ids, 'delete', true, false);
		foreach (array('emsfb_stts_' => 'fid', 'emsfb_form' => 'form_id') as $t => $col) $wpdb->delete($wpdb->prefix . $t, array($col => $fid));
	}
	wp_cache_delete(G::PENDING_OPTION, 'options');
	G::release_pending_uploads(array_map('basename', $paths));
	foreach ($paths as $p) if (is_file($p)) unlink($p);
	if ($user && !is_wp_error($user)) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($user); }
	foreach ($saved_opts as $k => $v) { if ($v === null) delete_option($k); else update_option($k, $v, false); }
	\Emsfb\Rate_Limit::reset_scopes(array('upq', 'upip'));
	if ($health === null) delete_option(\Emsfb\Request_Health::OPTION); else update_option(\Emsfb\Request_Health::OPTION, $health, false);
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
