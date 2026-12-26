<?php
/**
 * Account forms and drafts over HTTP on the e2e site (tests/f12b-http-lib.php):
 *  A a draft takes nothing from visitors, whatever the request carries (no account, no entry, no state); its admin still
 *    tries it; a page opened while the form was published is still sent, and a published form answers cached pages;
 *  B sign-in: WordPress' own cookies, once (the secure ones on https), and one wp_login; one address has a limited number
 *    of wrong passwords for an account in 15 minutes, however its name is written and whatever address a header names, a
 *    right one counts nothing; an application password is for the REST API, not for this form (as on wp-login.php);
 *  C password recovery: the same answer (its headers too) and the same page session for an address with and without an
 *    account; WordPress' own allow_password_reset is asked, for the mail and for the link;
 *  D the links of the register and recovery e-mails: the site keeps no usable code, a link works once, ends with the
 *    next password or address change, links mailed before the update work, a registration link works after a recovery;
 *  E an incomplete link (or another plugin's ?state=) sends no mail and leaves the page's form alone; the notice of a
 *    failed session (kept for the older Persia Pay checkout) goes out once a day.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-account-forms-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG'));
$H->fill = 3.2; // a register form refuses a faster send
$H->ctl('plan', '3');
$H->ctl('mails', 'clear');
$H->ctlb('mu');
$H->ctl('f12-setting', 'spam_honeypot=del&spam_min_time=0&siteKey=del&secretKey=del&rc3SiteKey=del&rc3SecretKey=del&captcha_provider=del&smtp=true');
$wp = function ($php) use ($H) {
	$cmd = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', 'global $wpdb; echo "\n", wp_json_encode((function () use ($wpdb) { ' . $php . ' })());', '--path=' . $H->site, '--allow-root'));
	$out = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($out ? end($out) : 'null', true);
};
// This run's own requests only (temp_mu): the text of the mails, the sign-ins, and an https request.
$H->temp_mu('efb-account-forms-' . getmypid() . '.php', '<?php
add_filter("pre_wp_mail", function ($p, $a) { $l = (array) get_option("efb_e2e_af_mail", array()); $l[] = array("to" => (array) $a["to"], "text" => html_entity_decode((string) $a["message"])); update_option("efb_e2e_af_mail", $l, false); return $p; }, 5, 2);
add_action("wp_login", function ($n) { update_option("efb_e2e_af_login", array_merge((array) get_option("efb_e2e_af_login", array()), array($n)), false); });
if (!empty($_SERVER["HTTP_X_EFB_TEST_TLS"])) { $_SERVER["HTTPS"] = "on"; }
add_filter("wp_is_application_passwords_available", "__return_true");
if (!empty($_SERVER["HTTP_X_EFB_TEST_NORESET"])) add_filter("allow_password_reset", "__return_false");
if (!empty($_SERVER["HTTP_X_EFB_TEST_LIMIT"])) add_filter("efb_login_fail_max", function () { return 3; });
');
$mails = function ($clear = false) use ($wp) { return $wp('$l = (array) get_option("efb_e2e_af_mail", array());' . ($clear ? 'delete_option("efb_e2e_af_mail");' : '') . ' return array_values($l);'); };
/** The link of the newest mail to $to: array(sc, state, username, …). The mail is sent after the answer. */
$link = function ($to) use ($mails) {
	for ($i = 0; $i < 8; $i++) {
		foreach (array_reverse($mails()) as $m) {
			if (in_array($to, $m['to'], true) && preg_match('#https?://[^"\'<>\s]*[?&]sc=[^"\'<>\s]+#', $m['text'], $u)) {
				parse_str((string) parse_url($u[0], PHP_URL_QUERY), $q);
				return $q + array('sc' => '', 'state' => '', 'username' => '');
			}
		}
		usleep(300000);
	}
	return array('sc' => '', 'state' => '', 'username' => '');
};
$status = function ($fid, $st) use ($wp) { return $wp("wp_set_current_user(1); \\Emsfb\\Form_Status::set({$fid}, '{$st}'); return \\Emsfb\\Form_Status::get({$fid});"); };
$count = function ($fid) use ($H) { return count($H->ctl('entries', (string) $fid)); };
$exists = function ($n) use ($H) { return (bool) $H->ctlb('user-exists', $n); };
$name = function () use ($H) { $n = 'efbacc' . substr(md5((string) mt_rand()), 0, 8); $H->ctlb('user-note', $n); return $n; };
$reg_rows = function ($n) { return array(array('id_' => 'usernameRegisterEFB', 'name' => 'Username', 'type' => 'text', 'value' => $n), array('id_' => 'emailRegisterEFB', 'name' => 'Email', 'type' => 'email', 'value' => $n . '@example.test'), array('id_' => 'passwordRegisterEFB', 'name' => 'Password', 'type' => 'password', 'value' => 'S3cur3-Pass-' . $n)); };
$plain = array('runtime_token' => '', 'request_id' => ''); // a page cached before the runtime token, or a client of its own

$text = $H->ctl('f03-form', 'Account forms: text', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'))));
$tf = (int) $text['form_id'];
$rows = array(array('id_' => $text['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'Ada'));
$R = (int) $H->ctlb('auth-form', 'register', 'sendEmail=1')['form_id'];
$L = (int) $H->ctlb('auth-form', 'login', 'sendEmail=1')['form_id'];
$page = array($R => $H->ctl('page', (string) $R), $L => $H->ctl('page', (string) $L)); // the links of the e-mails lead to the form's page
$reg = function ($n, array $x = array(), $prep = null) use ($H, $R, $reg_rows, $page) { return EfbF11Http::answer($H->submit($R, $reg_rows($n), $x + array('type' => 'register', 'page_id' => $page[$R]['id']), $prep)); };

echo "--- A drafts ---\n";
$open = $H->prepare($R);
$openT = $H->prepare($tf);
t('A set-up: both forms are drafts', array($status($R, 'draft'), $status($tf, 'draft')), array('draft', 'draft'));
$any = $H->prepare(0);
$n = $name();
$a = $reg($n, $plain, $any);
t('A a draft register form, no runtime token: refused, no account', array(empty($a['success']), $exists($n)), array(true, false));
$n = $name();
$a = $reg($n, array(), $open);
t('A a draft register form, a page from before: refused, no account', array(empty($a['success']), $exists($n)), array(true, false));
$a = EfbF11Http::answer($H->submit($tf, $rows, $plain, $any));
t('A a draft form, no runtime token: "not found", no entry', array(empty($a['success']), stripos((string) ($a['m'] ?? ''), 'not found') !== false, $count($tf)), array(true, true, 0));
$a = EfbF11Http::answer($H->submit($tf, $rows, array(), $openT));
t('A a visitor who opened the page while it was published: the entry is saved', array(!empty($a['success']), $count($tf)), array(true, 1));
$g = $H->http('POST', '/wp-json/Emsfb/v1/forms/gate/state', array('form_id' => $tf));
t('A a draft tells a visitor no state', array($g['status'], $g['json']['code'] ?? ''), array(404, 'efb_form_missing'));
$H->fresh_jar();
$H->admin();
$a = EfbF11Http::answer($H->submit($tf, $rows, array()));
$n = $name();
$b = $reg($n);
t('A the admin tries both drafts', array(!empty($a['success']), $count($tf), !empty($b['success']), $exists($n)), array(true, 2, true, true));
$H->fresh_jar();
t('A published again', array($status($R, 'published'), $status($tf, 'published')), array('published', 'published'));
$a = EfbF11Http::answer($H->submit($tf, $rows, $plain, $H->prepare(0)));
t('A a published form still answers a page without a runtime token', array(!empty($a['success']), $count($tf)), array(true, 3));

echo "--- B sign-in ---\n";
$U = $H->ctlb('user', 'efb_acc_in');
$login = function ($pass, $headers = array(), $who = null) use ($H, $U, $L) {
	$p = $H->prepare($L)['json'];
	$v = array(array('id_' => 'emaillogin', 'name' => 'Email', 'type' => 'text', 'value' => $who ?: $U['login'], 'form_id' => $L, 'amount' => 2), array('id_' => 'passwordlogin', 'name' => 'Password', 'type' => 'password', 'value' => $pass, 'form_id' => $L, 'amount' => 3));
	return $H->http('POST', '/wp-json/Emsfb/v1/forms/message/add', array('id' => $L, 'type' => 'login', 'sid' => $p['sid'], 'runtime_token' => $p['runtime_token'], 'request_id' => EfbF11Http::uuid(), 'name' => 'Login', 'url' => $H->base . '/', 'page_id' => 0, 'value' => json_encode($v)), array('X-WP-Nonce' => $p['nonce'], 'sid' => $p['sid'], 'form-id' => (string) $L) + $headers);
};
$wp('delete_option("efb_e2e_af_login"); return 1;');
$r = $login($U['password']);
$a = EfbF11Http::answer($r);
t('B signed in: one signed-in cookie', array(!empty($a['m']['state']), preg_match_all('/^set-cookie: wordpress_logged_in_/mi', $r['headers'])), array(true, 1));
t('B … one wp_login, with the user\'s name', $wp('return get_option("efb_e2e_af_login", array());'), array($U['login']));
t('B … and wp-admin knows the visitor', $H->http('GET', '/wp-admin/profile.php', null, array(), false)['status'], 200);
$H->fresh_jar();
$r = $login($U['password'], array('X-Efb-Test-Tls' => '1'));
preg_match_all('/^set-cookie: wordpress_(?!logged_in)[a-z_]*[0-9a-f]{32}=.*$/mi', $r['headers'], $m);
$auth = $m[0];
t('B on https the sign-in cookies are the secure ones', array(count($auth) > 0, count(array_filter($auth, function ($c) { return stripos($c, 'wordpress_sec_') !== false && preg_match('/;\s*secure/i', $c); }))), array(true, count($auth)));
$H->fresh_jar();
$a = EfbF11Http::answer($login('wrong-' . $U['password']));
t('B a wrong password: not signed in', ($a['m']['state'] ?? null), false);
$U2 = $H->ctlb('user', 'efb_acc_two');
$few = array('lgna', 'lgnf', 'lgnp');
foreach ($few as $k) $H->ctlb('rl-reset', $k);
if (900 - time() % 900 < 45) sleep(46); // all in one window
$in = array();
foreach (array('no-1', 'no-2', $U['password'], $U['password'], 'no-3', 'no-4', $U['password']) as $pass) {
	$H->fresh_jar();
	$a = EfbF11Http::answer($login($pass, array('X-Efb-Test-Limit' => '1')))['m'] ?? array();
	$in[] = !empty($a['state']) ? 'in' : (stripos((string) ($a['error'] ?? ''), 'too many') !== false ? 'wait' : 'wrong');
}
t('B three wrong passwords (3 here), the right one counts nothing, then the address waits', $in, array('wrong', 'wrong', 'in', 'in', 'wrong', 'wait', 'wait'));
$H->fresh_jar();
$a = EfbF11Http::answer($login($U2['password'], array('X-Efb-Test-Limit' => '1'), $U2['login']));
t('B … another account signs in meanwhile', !empty($a['m']['state']), true);
foreach ($few as $k) $H->ctlb('rl-reset', $k);
$H->fresh_jar();
t('B … and after the wait the first one too', !empty(EfbF11Http::answer($login($U['password'], array('X-Efb-Test-Limit' => '1')))['m']['state']), true);

foreach ($few as $k) $H->ctlb('rl-reset', $k);
if (900 - time() % 900 < 60) sleep(61);
$in = array();
foreach (array($U['login'], '<i></i>' . strtoupper($U['login']), $U['login'] . '%20', $U['login'] . '@example.test', '&nbsp;' . $U['login']) as $who) $in[] = stripos((string) (EfbF11Http::answer($login('no', array('X-Efb-Test-Limit' => '1'), $who))['m']['error'] ?? ''), 'too many') !== false ? 'wait' : 'wrong';
t('B an account has one limit, however its name is written', $in, array('wrong', 'wrong', 'wrong', 'wait', 'wait'));
foreach ($few as $k) $H->ctlb('rl-reset', $k);
$n = 0;
for ($i = 0; $i < 60; $i++) if (stripos((string) (EfbF11Http::answer($login('no', array('X-Efb-Test-Limit' => '1', 'x-forwarded-for' => "81.2.{$i}.7"), 'efb-nobody-' . $i))['m']['error'] ?? ''), 'too many') === false) $n++;
t('B an address has one limit for all names, whatever a header says (48 here: a proxy that is not confirmed)', $n >= 40 && $n <= 48, true);
foreach ($few as $k) $H->ctlb('rl-reset', $k);
$H->fresh_jar();
$ap = $wp('add_filter("wp_is_application_passwords_available", "__return_true"); $r = WP_Application_Passwords::create_new_application_password(' . (int) $U['id'] . ', array("name" => "efb test " . wp_rand())); return is_wp_error($r) ? "" : $r[0];');
$a = EfbF11Http::answer($login($ap));
t('B an application password does not sign in here', array(strlen((string) $ap) > 20, $a['m']['state'] ?? null), array(true, false));
$H->fresh_jar();
t('B … it still works in the REST API', $H->http('GET', '/wp-json/wp/v2/users/me', null, array('Authorization' => 'Basic ' . base64_encode($U['login'] . ':' . $ap)))['json']['id'] ?? 0, (int) $U['id']);

echo "--- C recovery ---\n";
$H->fresh_jar();
$rec = function ($mail, $prep, array $hx = array()) use ($H, $L, $page) { $H->extra = $hx; $r = $H->submit($L, array(), array('type' => 'recovery', 'page_id' => $page[$L]['id'], 'value' => json_encode(array('email' => $mail, 'recovery' => true, 'form_id' => $L))), $prep); $H->extra = array(); return $r; };
$seen = $head = array();
foreach (array('known' => $U['login'] . '@example.test', 'unknown' => 'nobody-' . mt_rand() . '@example.test') as $k => $mail) {
	$H->ctlb('rl-reset', 'rcvr');
	$p = $H->prepare($L);
	for ($i = 0; $i < 4; $i++) { $r = $rec($mail, $p); $seen[$k][] = array($r['status'], $r['json']); }
	$head[$k] = preg_replace('/^(date|x-efb-[a-z-]*|set-cookie):.*$/mi', '$1', $r['headers']);
}
t('C … and the same headers', $head['known'], $head['unknown']);
t('C four requests of one page: the same answers with and without an account', $seen['known'], $seen['unknown']);
t('C … all accepted (a visitor who mistyped the address tries again on the same page)', array_unique(array_column($seen['unknown'], 0)), array(200));
usleep(500000);
$mails(true);
$H->ctlb('rl-reset', 'rcvr');
$r = $rec($U['login'] . '@example.test', $H->prepare($L), array('X-Efb-Test-Noreset' => '1'));
usleep(900000);
t('C an account that may not get a new password: the same answer, no mail', array($r['json'], $mails()), array($seen['unknown'][0][1], array()));

echo "--- D the links ---\n";
$mails(true);
$H->ctlb('rl-reset', 'rcvr');
$ask = function () use ($H, $L, $U, $rec, $mails) { $mails(true); $H->ctlb('rl-reset', 'rcvr'); return $rec($U['login'] . '@example.test', $H->prepare($L)); };
$path = parse_url($page[$L]['url'], PHP_URL_PATH) . (parse_url($page[$L]['url'], PHP_URL_QUERY) ? '?' . parse_url($page[$L]['url'], PHP_URL_QUERY) : '');
$view = function (array $q) use ($H, $path, $L) { return $H->http('GET', $path . (strpos($path, '?') === false ? '?' : '&') . http_build_query($q + array('fid' => $L)), null, array(), false)['body']; };
$set = function ($sc, $pass) use ($H, $L) { $p = $H->prepare(0)['json']; $r = $H->http('POST', '/wp-json/Emsfb/v1/forms/recovery/efb_set_password', array('action' => 'efb_set_password', 'password' => $pass, 'st' => $sc, 'fid' => (string) $L), array('X-WP-Nonce' => $p['nonce'])); return !empty($r['json']['success']); };
$check = function ($pass) use ($wp, $U) { return $wp('$u = get_user_by("login", "' . $U['login'] . '"); return wp_check_password("' . $pass . '", $u->user_pass, $u->ID);'); };
$codes = function () use ($wp) { return $wp('return $wpdb->get_col("SELECT code FROM {$wpdb->prefix}emsfb_temp_links ORDER BY id");'); };
$ask(); $one = $link($U['login'] . '@example.test');
$ask(); $two = $link($U['login'] . '@example.test');
t('D two recovery mails, two links', array(strlen($one['sc']) >= 32, strlen($two['sc']) >= 32, $one['sc'] !== $two['sc']), array(true, true, true));
$H->extra = array('X-Efb-Test-Noreset' => '1');
t('D an account that may not get a new password: its link neither opens nor sets one', array(strpos($view(array('sc' => $two['sc'], 'state' => $two['state'], 'username' => $two['username'])), 'id="passwordefb"') !== false, $set($two['sc'], 'Never-Set-2')), array(false, false));
$H->extra = array();
$stored = $codes();
t('D the site keeps no usable code', array(in_array($one['sc'], $stored, true), in_array($two['sc'], $stored, true), count($stored) >= 2), array(false, false, true));
t('D … what it keeps opens nothing', array_filter(array_map(function ($c) use ($set) { return $set($c, 'Never-Set-1'); }, array_slice($stored, -2))), array());
$html = $view(array('sc' => $two['sc'], 'state' => $two['state'], 'username' => $two['username']));
t('D ... with the way back to the login form for the moment it is changed, without the used link', preg_match('/data\.success \? \'<a [^>]*href="([^"]+)">/', $html, $m) && strpos($m[1], 'sc=') === false && strpos(html_entity_decode($page[$L]['url']), rtrim(html_entity_decode($m[1]), '/')) === 0, true);
t('D the link opens the new-password form', strpos($view(array('sc' => $two['sc'], 'state' => $two['state'], 'username' => $two['username'])), 'id="passwordefb"') !== false, true);
t('D … not with another user\'s name', strpos($view(array('sc' => $two['sc'], 'state' => $two['state'], 'username' => 'admin')), 'id="passwordefb"') !== false, false);
t('D a weak password is refused, the link stays', $set($two['sc'], 'weak'), false);
t('D the new password is set and works', array($set($two['sc'], 'New-Pass-1'), $check('New-Pass-1')), array(true, true));
t('D the link works once', array($set($two['sc'], 'New-Pass-2'), $check('New-Pass-1')), array(false, true));
t('D the other open link ended with it', array($set($one['sc'], 'New-Pass-3'), $check('New-Pass-1')), array(false, true));
$ask(); $l = $link($U['login'] . '@example.test');
$wp('$u = get_user_by("login", "' . $U['login'] . '"); wp_update_user(array("ID" => $u->ID, "user_email" => "' . $U['login'] . '-new@example.test")); return 1;');
t('D a link ends when the account gets another address', array($set($l['sc'], 'New-Pass-4'), $check('New-Pass-1')), array(false, true));
$old = 'Legacy0Legacy1Legacy2Legacy3' . substr(md5((string) mt_rand()), 0, 4);
$wp('$wpdb->insert($wpdb->prefix . "emsfb_temp_links", array("username" => "' . $U['login'] . '", "created_at" => current_time("mysql"), "code" => "' . $old . '", "ip_address" => "", "status_" => 0)); return 1;');
t('D a link mailed before the update still works', array($set($old, 'New-Pass-5'), $check('New-Pass-5')), array(true, true));
$n = $name();
$mails(true);
$a = $reg($n);
$l = $link($n . '@example.test');
$role = function () use ($wp, $n) { return $wp('$u = get_user_by("login", "' . $n . '"); return $u ? array_values($u->roles) : null;'); };
t('D a new account waits for its link', array(!empty($a['success']), $role(), strlen($l['sc']) >= 32), array(true, array(), true));
$wp('$u = get_user_by("login", "' . $n . '"); wp_set_password("Changed-1x", $u->ID); return 1;');
$view(array('sc' => $l['sc'], 'state' => 0, 'username' => $n));
t('D a registration link is no recovery link', $set($l['sc'], 'New-Pass-6'), false);
$b = $view(array('sc' => $l['sc'], 'state' => $l['state'], 'username' => $n));
t('D the registration link activates the account (also after a new password)', $role(), array('subscriber'));
$n = $name();
$mails(true);
$reg($n);
$l = $link($n . '@example.test');
$wp('$u = get_user_by("login", "' . $n . '"); $u->set_role("editor"); return 1;');
$view(array('sc' => $l['sc'], 'state' => $l['state'], 'username' => $n));
t('D … and keeps the role the owner gave meanwhile', $wp('$u = get_user_by("login", "' . $n . '"); return array_values($u->roles);'), array('editor'));

echo "--- E incomplete links ---\n";
$mails(true);
$tp = $H->page($tf);
$at = function ($q) use ($H, $tp) { return $H->http('GET', $tp . (strpos($tp, '?') === false ? '?' : '&') . $q, null, array(), false); };
$r = array($at('state=1&sc=abc&username=x&fid=1'), $at('state=0&sc='), $at('state=xyz'));
t('E each page is there', array_column($r, 'status'), array(200, 200, 200));
usleep(500000);
t('E no mail', $mails(), array());
t('E ?state= of something else: the page shows its form', strpos($r[2]['body'], $text['ids']['nm']) !== false, true);
$sent = $wp('delete_transient("emsfb_sid_notice"); foreach (array(1, 2, 3) as $i) get_efbFunction()->send_email_noti_sid_plugins_efb("PersiaPaymentEvent"); return count((array) get_option("efb_e2e_af_mail", array()));');
$once = $wp('$l = (array) get_option("efb_e2e_af_mail", array()); return count(array_unique(array_map("serialize", array_column($l, "to"))));');
t('E the notice of a failed session: once a day', array($sent > 0, $sent), array(true, $once));
$wp('delete_transient("emsfb_sid_notice"); delete_option("efb_e2e_af_mail"); delete_option("efb_e2e_af_login"); $wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_temp_links WHERE username LIKE \'efbacc%\' OR username LIKE \'efb\\\\_acc\\\\_in%\'"); return 1;');
efb_done();
