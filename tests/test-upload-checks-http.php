<?php
/**
 * Upload checks over HTTP on the e2e site (tests/f11-http-lib.php):
 *  A a photo (.heic / .heif) is stored only when its content is one; a real one still is, also in an image-only field;
 *  B forms/file/upload follows the form: a draft, a members-only form, a role, a password lock and the schedule are
 *    checked as at forms/session/prepare; who may fill the form may still attach (admin on a draft, a member, the role,
 *    after the password, inside the grace time, a payment form that closed while the visitor was on it, a form at its
 *    cap: there the submit decides); a page opened before its form became a draft still finishes, with its file;
 *  C a file the dashboard puts in an entry follows the field's own types, size and storage, at the upload and at the save;
 *  D how many files: counted on the session the site gave out, else on the address, and per ticket for its visitors; a
 *    reply's file does not need the address the conversation was opened from.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-upload-checks-http.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->ctl('plan', '3');
$H->ctl('locale', '');
$urls = array();
register_shutdown_function(function () use (&$urls, $H) { // only the files this run stored: their own generated names
	foreach ($urls as $u) {
		$p = (string) parse_url($u, PHP_URL_PATH); $f = rtrim($H->site, '/') . substr($p, (int) strpos($p, '/wp-content/uploads/'));
		if (preg_match('#/wp-content/uploads/(?:[\w-]+/)*efb-PLG-[\w-]+\.\w+$#', $p) && is_file($f)) @unlink($f);
	}
});

$multi = function ($path, array $fields, $part, $name, $bytes, array $headers = array()) use ($H) {
	$b = 'EFB' . bin2hex(random_bytes(8));
	$body = '';
	foreach ($fields as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
	$body .= "--$b\r\nContent-Disposition: form-data; name=\"$part\"; filename=\"$name\"\r\nContent-Type: application/octet-stream\r\n\r\n$bytes\r\n--$b--\r\n";
	return $H->http('POST', $path, $body, array_merge(array('Content-Type' => 'multipart/form-data; boundary=' . $b), $headers), false);
};
/** An upload as the browser sends it; the session comes from $prep (default: a session of no form, as an open page keeps one). */
$upload = function ($fid, $field, $name, $bytes, $prep = null) use ($H, $multi, &$urls) {
	$p = ($prep ?: $H->prepare($fid))['json'];
	if (empty($p['nonce'])) $p = $H->prepare(0)['json'];
	$r = $multi('/wp-json/Emsfb/v1/forms/file/upload', array('id' => $field, 'pl' => 'msg', 'fid' => $fid, 'sid' => $p['sid'], 'page_id' => '0', 'nonce_msg' => $p['nonce'], 'ut' => '1'), 'async-upload', $name, $bytes, array('X-WP-Nonce' => $p['nonce'], 'X-EFB-Form-Id' => (string) $fid, 'sid' => $p['sid']));
	$d = EfbF11Http::answer($r);
	if (!empty($d['file']['url'])) $urls[] = $d['file']['url'];
	return $d;
};
$ok = function ($d) { return !empty($d['success']) && !empty($d['file']['url']); };
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$ftyp = function ($major) { return "\0\0\0\x18ftyp" . $major . "\0\0\0\0mif1heic" . "\0\0\0\x0cmeta\0\0\0\0" . str_repeat("\x01\x02", 64); };
$form = function ($name, $row0 = '') use ($H) {
	$f = $H->ctl('f03-form', $name, json_encode(array(
		array('key' => 'nm', 'type' => 'text', 'name' => 'Name'),
		array('key' => 'doc', 'type' => 'dadfile', 'name' => 'Document', 'file' => 'document', 'value' => 'document', 'max_fsize' => '1'),
		array('key' => 'img', 'type' => 'dadfile', 'name' => 'Photo', 'file' => 'image', 'value' => 'image'),
		array('key' => 'prv', 'type' => 'dadfile', 'name' => 'Private', 'file' => 'document', 'value' => 'document', 'file_store' => 'private'),
	)), $row0);
	return array((int) $f['form_id'], $f['ids']);
};

/* A content of a photo */
list($fid, $open) = $form('Upload checks open');
$i = $open;
t('A a .heic that is not a photo is refused', $ok($upload($fid, $i['img'], 'photo.heic', "<!--\0\x01\x02\xff\xfe-->" . str_repeat("\0\x01\xff", 40))), false);
t('A a .heif that is not a photo is refused', $ok($upload($fid, $i['img'], 'photo.heif', "\x01\x02\x03" . str_repeat("\0\x05\xff", 60))), false);
t('A a real .heic is stored', $ok($upload($fid, $i['img'], 'IMG_0001.HEIC', $ftyp('heic'))), true);
t('A a real .heif is stored', $ok($upload($fid, $i['img'], 'photo.heif', $ftyp('mif1'))), true);
t('A a document in an open form is stored', $ok($upload($fid, $i['doc'], 'cv.pdf', $pdf)), true);

/* B the form's own gate */
$tz = $H->ctl('option', 'gmt_offset');
$off = (float) $tz * 3600;
$at = function ($sec) use ($off) { return gmdate('Y-m-d\TH:i', (int) (time() + $off + $sec)); };
$sub = $H->ctl('user', 'efb_up_sub', 'subscriber');
$ed = $H->ctl('user', 'efb_up_ed', 'editor');
$as = function ($u, $p) use ($H) { $H->fresh_jar(); return $H->login($u, $p); };
$guest = function () use ($H) { $H->fresh_jar(); };
$admin = array(getenv('EFB_E2E_USER') ?: 'admin', getenv('EFB_E2E_PASS') ?: 'admin-pass-123');

list($f, $i) = $form('Upload checks closed', 'sched_open=2025-01-01T09:00&sched_close=2025-02-01T18:00&sched_closed_msg=' . urlencode('Registration closed on %s.'));
$d = $upload($f, $i['doc'], 'cv.pdf', $pdf);
t('B a closed form: refused with the form\'s own sentence', array($ok($d), strpos((string) ($d['error'] ?? ''), 'Registration closed on') === 0, !empty($d['efb_user_message'])), array(false, true, true));
list($f, $i) = $form('Upload checks not open yet', 'sched_open=2035-06-01T09:30');
t('B a form that is not open yet: refused', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf)), false);
list($f, $i) = $form('Upload checks grace', 'sched_grace=30&sched_close=' . $at(-600));
t('B closed 10 minutes ago with 30 minutes grace: stored', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf)), true);
list($f, $i) = $form('Upload checks payment form', 'type=payment&sched_close=' . $at(-600));
t('B a payment form that closed 10 minutes ago (the visitor may have paid): stored', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf)), true);
list($f, $i) = $form('Upload checks full', 'lim_total=1');
$H->ctl('f13-seed', (string) $f, '1');
t('B a form at its cap: prepare says full, the file is stored (the submit decides)', array($H->prepare($f)['json']['code'] ?? '', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf))), array('efb_form_full', true));

list($f, $i) = $form('Upload checks members', 'stateForm=1');
$guest();
$d = $upload($f, $i['doc'], 'cv.pdf', $pdf);
t('B a members-only form: a guest is asked to log in', array($ok($d), $d['error'] ?? ''), array(false, 'Please log in to use this form.'));
t('B … a logged-in member attaches', array($as($sub['login'], $sub['password']), $ok($upload($f, $i['doc'], 'cv.pdf', $pdf))), array(true, true));

list($f, $i) = $form('Upload checks role', 'stateForm=1&allowed_roles=editor');
t('B a form for editors: a subscriber is refused', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf)), false);
t('B … an editor attaches', array($as($ed['login'], $ed['password']), $ok($upload($f, $i['doc'], 'cv.pdf', $pdf))), array(true, true));

list($f, $i) = $form('Upload checks draft');
$guest();
t('B before it is a draft: stored', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf)), true);
list($fr, $ir) = $form('Upload checks draft register', 'type=register');
$before = $H->prepare($f);
$before_reg = $H->prepare($fr);
$draft = function ($id) use ($H) {
	$cli = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/ctl-ai.php', 'status', (string) $id, 'draft', '--path=' . $H->site, '--allow-root'));
	return json_decode((string) shell_exec(implode(' ', array_map('escapeshellarg', $cli)) . ' 2>/dev/null | tail -1'), true);
};
$st = $draft($f);
$draft($fr);
$d = $upload($f, $i['doc'], 'cv.pdf', $pdf, $before);
$s = EfbF11Http::answer($H->submit($f, array(array('id_' => $i['nm'], 'name' => 'Name', 'value' => 'Open page', 'type' => 'text'),
	array('id_' => $i['doc'], 'name' => 'Document', 'id_ob' => $d['name'] ?? '', 'value' => '@file@', 'type' => 'dadfile', 'url' => $d['file']['url'] ?? '', 'ut' => $d['ut'] ?? '', 'fnm' => 'cv.pdf', 'session' => '')), array(), $before));
t('B a page opened before the form became a draft: its file is stored and its entry sent', array($ok($d), $s['success'] ?? null, strpos(json_encode($H->ctl('f14-entries', (string) $f)), basename($d['file']['url'] ?? 'none')) !== false), array(true, true, true));
t('B … not for a register form (its send is refused too)', $ok($upload($fr, $ir['doc'], 'cv.pdf', $pdf, $before_reg)), false);
t('B … nor with the open page of another form', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf, $H->prepare($fid))), false);
$H->fresh_jar();
t('B a draft: a guest is refused', array($st['status'] ?? '', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf))), array('draft', false));
t('B … its administrator attaches (preview)', array($as($admin[0], $admin[1]), $ok($upload($f, $i['doc'], 'cv.pdf', $pdf))), array(true, true));

list($f, $i) = $form('Upload checks age', 'age_min=18&age_mode=confirm');
$guest();
t('B a locked form: refused before the lock is opened', $ok($upload($f, $i['doc'], 'cv.pdf', $pdf)), false);
$u = $H->http('POST', '/wp-json/Emsfb/v1/forms/access/unlock', array('form_id' => $f, 'input' => array('answer' => 'yes')));
t('B … stored after it', array($u['json']['ok'] ?? $u['body'], $ok($upload($f, $i['doc'], 'cv.pdf', $pdf))), array(true, true));

/* B the reply box of a ticket: "Enable file upload in the response box" */
$H->ctl('f13-seed', (string) $fid, '1');
$e = $H->ctl('f14-entries', (string) $fid)[0];
$reply = function () use ($H, $multi, $e, $pdf, &$urls) {
	$H->fresh_jar();
	$p = $H->prepare(0)['json'];
	$g = EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/response/get', array('value' => $e['track'], 'sid' => $p['sid']), array('X-WP-Nonce' => $p['nonce'], 'sid' => $p['sid'])));
	$d = EfbF11Http::answer($multi('/wp-json/Emsfb/v1/forms/file/upload', array('id' => 'resp_file', 'pl' => 'resp', 'fid' => '0', 'sid' => $p['sid'], 'page_id' => '0', 'response_id' => $e['msg_id'], 'response_track' => $e['track'], 'response_token' => $g['response_upload_token'] ?? ''), 'async-upload', 'cv.pdf', $pdf, array('X-WP-Nonce' => $p['nonce'], 'sid' => $p['sid'])));
	if (!empty($d['file']['url'])) $urls[] = $d['file']['url'];
	return array(!empty($g['response_upload_token']), $d);
};
$H->ctl('f12-setting', 'dsupfile=1');
list($tok, $d) = $reply();
t('B the reply box with attachments on: the visitor of the ticket attaches', array($tok, $ok($d)), array(true, true));
$H->ctl('f12-setting', 'dsupfile=0');
list($tok, $d) = $reply();
t('B … with attachments off: refused', array($tok, $ok($d)), array(true, false));
$H->ctl('f12-setting', 'dsupfile=1');

/* C the dashboard's file for an entry */
$staff = $H->ctl('user', 'efb_up_staff', 'subscriber', 'Emsfb');
foreach (array('an administrator' => $admin, 'an EFB staff account' => array($staff['login'], $staff['password'])) as $who => $acc) {
	t("C {$who} logs in", $as($acc[0], $acc[1]), true);
	$p = $H->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false);
	$nonce = preg_match('/"ajax_url":"[^"]+","nonce":"([a-f0-9]+)"/', $p['body'], $m) ? $m[1] : '';
	$put = function ($field, $name, $bytes) use ($multi, $nonce, $e, &$urls) {
		$d = EfbF11Http::answer($multi('/wp-admin/admin-ajax.php', array('action' => 'efb_entry_upload_Emsfb', 'nonce' => $nonce, 'msg_id' => $e['msg_id'], 'field_id' => $field), 'file', $name, $bytes));
		if (!empty($d['url'])) $urls[] = $d['url'];
		return $d;
	};
	$d = $put($open['doc'], 'cv.pdf', $pdf);
	t("C {$who}: a document in a document field is stored in the uploads folder", array($d['success'] ?? null, strpos($d['url'] ?? '', '/efb-private/')), array(true, false));
	t("C {$who}: another type than the field's is refused", array($put($open['img'], 'cv.pdf', $pdf)['code'] ?? ''), array('efb_file_invalid'));
	$d = $put($open['doc'], 'big.pdf', $pdf . str_repeat('0', 1100000));
	t("C {$who}: over the field's own size is refused with the size", array($d['code'] ?? '', strpos($d['m'] ?? '', 'too large') !== false), array('efb_file_invalid', true));
	$d = $put($open['prv'], 'id.pdf', $pdf);
	t("C {$who}: a file of a private field is kept in the private folder", array($d['success'] ?? null, strpos($d['url'] ?? '', '/efb-private/') !== false), array(true, true));
	$post = function ($action, array $f) use ($H, $nonce, $e) {
		return EfbF11Http::answer($H->http('POST', '/wp-admin/admin-ajax.php', http_build_query(array('action' => $action, 'nonce' => $nonce, 'msg_id' => $e['msg_id']) + $f), array('Content-Type' => 'application/x-www-form-urlencoded'), false));
	};
	$save = function ($field, $url) use ($post) {
		$g = $post('efb_entry_get_Emsfb', array());
		return $post('efb_entry_update_Emsfb', array('hash' => $g['entry']['hash'] ?? '', 'reason' => '', 'changes' => json_encode(array(array('id_' => $field, 'op' => 'add_file', 'url' => $url)))));
	};
	$urls_of = function () use ($H, $e) { foreach ($H->ctl('f14-entries', (string) $e['form_id']) as $r) if ($r['msg_id'] == $e['msg_id']) return array_values(array_filter(array_column($r['content'], 'url'))); return array(); };
	$s = $save($open['prv'], $d['url'] ?? '');
	t("C {$who}: … and saved in the entry", array($s['success'] ?? null, strpos(json_encode($s['entry']['content'] ?? ''), basename($d['url'] ?? 'none')) !== false), array(true, true));
	$doc = $put($open['doc'], 'cv.pdf', $pdf)['url'] ?? '';
	$big = $put($open['prv'], 'big.pdf', $pdf . str_repeat('0', 1100000))['url'] ?? '';
	t("C {$who}: the save checks the field again: type, storage, size", array($doc !== '' && $big !== '', $save($open['img'], $doc)['code'] ?? '', $save($open['prv'], $doc)['code'] ?? '', $save($open['prv'], $doc . '?/efb-private/2026/01/efb-PLG-260101-aaaaaaaaaaaa.pdf')['code'] ?? '', $save($open['doc'], $big)['code'] ?? ''), array(true, 'efb_file_invalid', 'efb_file_invalid', 'efb_file_invalid', 'efb_file_invalid'));
	$s = $save($open['doc'], $doc . '?x="><b>#y');
	t("C {$who}: a file is saved with its own address only", array($s['success'] ?? null, array_filter($urls_of(), function ($u) { return strpbrk($u, '?#<') !== false; }), in_array($doc, $urls_of(), true)), array(true, array(), true));
}

/* D how many files one visitor may send */
$H->fresh_jar();
$H->temp_mu('efb-upload-count-' . getmypid() . '.php', "<?php add_filter('emsfb_upload_retry_allowance', function () { return 2; });\n");
$send = function ($fields, $sid, $nonce, $ip) use ($multi, $pdf, &$urls) {
	$d = EfbF11Http::answer($multi('/wp-json/Emsfb/v1/forms/file/upload', array_merge(array('page_id' => '0', 'sid' => $sid), $fields), 'async-upload', 'cv.pdf', $pdf,
		array('X-WP-Nonce' => $nonce, 'X-EFB-Form-Id' => (string) $fields['fid'], 'sid' => $sid, 'X-Forwarded-For' => $ip)));
	if (!empty($d['file']['url'])) $urls[] = $d['file']['url'];
	return !empty($d['success']) ? 1 : 0;
};
$one = $H->ctl('f03-form', 'Upload checks count', json_encode(array(array('key' => 'doc', 'type' => 'dadfile', 'name' => 'Document', 'file' => 'document', 'value' => 'document', 'max_fsize' => '1'))), '');
$fid1 = (int) $one['form_id'];
$to = array('id' => $one['ids']['doc'], 'pl' => 'msg', 'fid' => $fid1);
$net = '198.51.100.' . mt_rand(1, 250);
$n = $H->prepare($fid1)['json']['nonce'];
$own = 0; foreach (range(1, 5) as $k) $own += $send($to, 'made-up-' . $k . '-' . bin2hex(random_bytes(6)), $n, $net);
t('D session names the site never gave out are counted together (2 of 5)', $own, 2);
$classmates = array();
foreach (range(1, 3) as $k) { $p = $H->prepare($fid1)['json']; $got = 0; foreach (range(1, 3) as $j) $got += $send($to, $p['sid'], $p['nonce'], $net); $classmates[] = $got; }
t('D … three visitors of the same address, each with an open page, still send their own 2', $classmates, array(2, 2, 2));
$got = 0; foreach (range(1, 3) as $j) $got += $send($to, $H->prepare($fid)['json']['sid'], $n, '203.0.113.200');
t('D the session of another form is not one of this form: the address counts', $got, 2);

$H->ctl('f13-seed', (string) $fid1, '1');
$e1 = $H->ctl('f14-entries', (string) $fid1)[0];
$open_ticket = function ($ip) use ($H, $e1) {
	$p = $H->prepare(0)['json'];
	$g = EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/response/get', array('value' => $e1['track'], 'sid' => $p['sid']), array('X-WP-Nonce' => $p['nonce'], 'sid' => $p['sid'], 'X-Forwarded-For' => $ip)));
	return array($p, array('id' => 'resp_file', 'pl' => 'resp', 'fid' => 0, 'response_id' => $e1['msg_id'], 'response_track' => $e1['track'], 'response_token' => $g['response_upload_token'] ?? ''));
};
list($p, $re) = $open_ticket('203.0.113.7');
t('D a reply\'s file from another address than the one that opened the conversation (mobile, CDN) is stored', array($re['response_token'] !== '', $send($re, $p['sid'], $p['nonce'], '192.0.2.44')), array(true, 1));
t('D … not with another token, nor for another code', array($send(array('response_token' => str_repeat('a', 48)) + $re, $p['sid'], $p['nonce'], '192.0.2.44'), $send(array('response_track' => 'x' . $e1['track']) + $re, $p['sid'], $p['nonce'], '192.0.2.44')), array(0, 0));
$all = 1; foreach (range(1, 12) as $k) { $q = $H->prepare(0)['json']; foreach (array(1, 2) as $j) $all += $send($re, $q['sid'], $q['nonce'], '192.0.2.' . (60 + $k)); }
t('D the visitors of one ticket together: ten sessions\' worth (20) in an hour', $all, 20);
$H->fresh_jar();
$H->login($admin[0], $admin[1]);
$a = $H->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false)['body'];
$an = preg_match('/wpApiSettings\s*=\s*\{[^}]*"nonce":"([a-f0-9]+)"/', $a, $m) ? $m[1] : '';
if ($an === '') $an = $H->http('GET', '/wp-admin/admin-ajax.php?action=rest-nonce', null, array(), false)['body'];
$q = $H->http('POST', '/wp-json/Emsfb/v1/forms/session/prepare', array('form_id' => 0), array('X-WP-Nonce' => $an))['json'];
t('D … the staff still attach to that ticket', $send(array('response_token' => '') + $re, $q['sid'] ?? '', $q['nonce'] ?? $an, '203.0.113.9'), 1);
$got = 0; foreach (range(1, 4) as $k) $got += $send(array('response_token' => '') + $re, $q['sid'] ?? '', $q['nonce'] ?? $an, '203.0.113.9');
t('D … and more files from the same open page than one visitor may send', $got, 4);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
