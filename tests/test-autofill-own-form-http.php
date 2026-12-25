<?php
/**
 * Auto-Populate over HTTP on the e2e site (tests/f12b-http-lib.php; the add-on linked in vendor/autofill):
 *  A autofill/get answers for the form of the page's session only, whatever other form the request names;
 *  B "previous entries": a signed-in visitor gets the own entry, nobody else's; a guest gets none;
 *  C a data set still fills the form for a guest, a user and the admin, a draft only for its admin; with two search
 *    fields a row has to match both; one address asks a limited number of times, whatever address a header names;
 *  D autofill/external: a value stays one value in the address and in the JSON body; the form's own rules hold; no
 *    transport text in the answer.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-autofill-own-form-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!is_file($H->root . '/vendor/autofill/autofillefb.php')) { echo "[SKIP] the Auto-Populate add-on is not in vendor/autofill\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('emsfb_autofill_api_settings', 'emsfb_addon_AdnATF'));
$H->ctl('plan', '3');
$H->ctlb('mu');
$H->ctl('f12-setting', 'spam_honeypot=del&spam_min_time=0&siteKey=del&secretKey=del&rc3SiteKey=del&rc3SecretKey=del&captcha_provider=del&smtp=false');
$H->ctl('addon-flag', 'AdnATF', '1');
$wp = function ($php) use ($H) {
	$cmd = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', 'global $wpdb; echo "\n", wp_json_encode((function () use ($wpdb) { ' . $php . ' })());', '--path=' . $H->site, '--allow-root'));
	$out = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($out ? end($out) : 'null', true);
};
// This run's own requests only (temp_mu): a stand-in for the owner's API, and a small limit where the test asks for it.
$H->temp_mu('efb-autofill-own-' . getmypid() . '.php', '<?php
add_filter("pre_http_request", function ($p, $a, $u) {
	if (strpos($u, "http://api.example.test/") !== 0) return $p;
	update_option("efb_e2e_atf_call", array("url" => $u, "body" => $a["body"] ?? null), false);
	if (strpos($u, "/down") !== false) return new WP_Error("http_request_failed", "cURL error 7: Failed to connect to api.example.test port 80");
	return array("headers" => array(), "body" => "{\"phone\":\"555-0199\"}", "response" => array("code" => 200, "message" => "OK"), "cookies" => array(), "filename" => null);
}, 1, 3);
if (!empty($_SERVER["HTTP_X_EFB_TEST_LIMIT"])) add_filter("efb_autofill_per_minute", function () { return 2; });
');
$ms = getmypid();
$F = function ($name, $row0 = '', $src = '') use ($H) {
	$c = array('auto_fill' => 1) + ($src ? array('autofill_condition_source' => 'phone') : array());
	return $H->ctl('f03-form', $name, json_encode(array(array('key' => 'em', 'type' => 'text', 'name' => 'Customer no.'), array('key' => 'ph', 'type' => 'text', 'name' => 'Phone') + $c, array('key' => 'nt', 'type' => 'text', 'name' => 'Private note'))), $row0);
};
/** Row 0 as the builder stores it for Auto-Populate. */
$mode = function ($f, $php) use ($wp) {
	return $wp('$t = $wpdb->prefix . "emsfb_form"; $r = emsfb_json_decode_efb($wpdb->get_var("SELECT form_structer FROM {$t} WHERE form_id = ' . (int) $f['form_id'] . '"), true); if (!is_array($r)) return false; $em = "' . $f['ids']['em'] . '"; $ph = "' . $f['ids']['ph'] . '"; ' . $php . ' $ok = $wpdb->update($t, array("form_structer" => wp_json_encode($r, JSON_UNESCAPED_UNICODE)), array("form_id" => ' . (int) $f['form_id'] . ')); wp_cache_flush(); return $ok;');
};
$own = $F('Autofill: previous entries');
$set = $F('Autofill: data set', '', 'phone');
$plain = $F('Autofill: none');
$mode($own, '$r[0]["auto_fill"] = 1; $r[0]["autofill_id"] = 0; $r[0]["autofill_conditions"] = array(array("id_" => $em, "source" => ""));');
$data_id = (int) $wp('require_once EMSFB_PLUGIN_DIRECTORY . "vendor/autofill/autofillefb.php"; $a = new \Emsfb\autofillefb(); return $a->add_autofill_efb("own-form ' . $ms . '", array(array("no" => "C 100", "phone" => "555-0101", "city" => "Bern"), array("no" => "C200", "phone" => "555-0202", "city" => "Basel")));');
$mode($set, '$r[0]["auto_fill"] = 1; $r[0]["autofill_id"] = ' . $data_id . '; $r[0]["autofill_conditions"] = array(array("id_" => $em, "source" => "no"), array("id_" => "zzcity", "source" => "city"));');
$row = function ($f, $no, $ph) { return array(array('id_' => $f['ids']['em'], 'name' => 'Customer no.', 'type' => 'text', 'value' => $no), array('id_' => $f['ids']['ph'], 'name' => 'Phone', 'type' => 'text', 'value' => $ph), array('id_' => $f['ids']['nt'], 'name' => 'Private note', 'type' => 'text', 'value' => 'note of ' . $no)); };
$A = $H->ctlb('user', 'efb_atf_a');
$B = $H->ctlb('user', 'efb_atf_b');
$as = function ($u) use ($H) { $H->fresh_jar(); if ($u) $H->login($u['login'], $u['password']); };
$as(null);
$ok = array(!empty(EfbF11Http::answer($H->submit($own['form_id'], $row($own, 'G1', '555-1000')))['success']), !empty(EfbF11Http::answer($H->submit($plain['form_id'], $row($plain, 'P1', '555-3000')))['success']));
$as($A);
$ok[] = !empty(EfbF11Http::answer($H->submit($own['form_id'], $row($own, 'A1', '555-2000')))['success']);
t('set-up: a data set and three entries (a guest\'s, a user\'s, one of a form without Auto-Populate)', array($data_id > 0, $ok), array(true, array(true, true, true)));

/** autofill/get as the page sends it; $x: fields a request may change. */
$get = function ($f, $search, array $x = array(), $prep = null, array $headers = array()) use ($H) {
	$p = $prep ?: $H->prepare($f['form_id'])['json'];
	$d = array();
	foreach ($search as $id => $v) $d[] = array('id' => (string) $id, 'value' => $v);
	$r = $H->http('POST', '/wp-json/Emsfb/v1/autofill/get', $x + array('action' => 'get_autofilled_list', 'type' => 'POST', 'id' => (string) $f['form_id'], 'fid' => (string) $f['form_id'], 'data' => json_encode($d), 'sid' => $p['sid'], 'page_id' => 0), array('X-WP-Nonce' => $p['nonce'], 'sid' => $p['sid'], 'form-id' => (string) $f['form_id']) + $headers);
	return EfbF11Http::answer($r) + array('body' => $r['body'], 'http' => $r['status']);
};
$vals = function ($a) { $o = array(); foreach (is_array($a['data'] ?? null) ? $a['data'] : array() as $m) $o[] = $m['value'] ?? null; sort($o); return $o; };

echo "--- A the page's own form ---\n";
$as(null);
$a = $get($set, array($own['ids']['em'] => 'G1'), array('fid' => (string) $own['form_id']));
t('A another form in the request: nothing of it', array(!empty($a['success']), strpos($a['body'], '555-1000') !== false), array(false, false));
$a = $get($set, array($plain['ids']['em'] => 'P1'), array('fid' => (string) $plain['form_id']));
t('A … nor of a form without Auto-Populate', array(!empty($a['success']), strpos($a['body'], '555-3000') !== false), array(false, false));
$a = $get($plain, array($plain['ids']['em'] => 'P1'));
t('A a form without Auto-Populate answers nothing', array(!empty($a['success']), strpos($a['body'], '555-3000') !== false), array(false, false));
$a = $get($set, array($set['ids']['em'] => 'C200'), array('id' => (string) $own['form_id']));
t('A the session of another form is refused', !empty($a['success']), false);

echo "--- B previous entries ---\n";
$a = $get($own, array($own['ids']['em'] => 'G1'));
t('B a guest gets no entry', array(!empty($a['success']), strpos($a['body'], '555-1000') !== false, $a['http']), array(false, false, 200));
$as($B);
$a = $get($own, array($own['ids']['em'] => 'A1'));
t('B another user\'s entry: none', array(!empty($a['success']), strpos($a['body'], '555-2000') !== false), array(false, false));
$as($A);
$a = $get($own, array($own['ids']['em'] => ' A 1'));
t('B the own entry fills the form: the search field and the Auto-Populate field', array(!empty($a['success']), $vals($a)), array(true, array('555-2000', 'A1')));
t('B … a field without Auto-Populate is not in it', strpos($a['body'], 'note of') !== false, false);
$a = $get($own, array($own['ids']['nt'] => 'note of A1'));
t('B only the form\'s search fields are searched', !empty($a['success']), false);

echo "--- C the data set ---\n";
foreach (array('a guest' => null, 'a user' => $B, 'the admin' => array('login' => getenv('EFB_E2E_USER') ?: 'admin', 'password' => getenv('EFB_E2E_PASS') ?: 'admin-pass-123')) as $who => $u) {
	$as($u);
	$a = $get($set, array($set['ids']['em'] => 'c 200') + array());
	$b = $get($set, array($set['ids']['em'] => 'C 200'));
	t("C {$who}: the row of the typed number", array(!empty($b['success']), $b['m'] ?? '', $vals($b)), array(true, 'done', array('555-0202')));
}
$as(null);
$a = $get($set, array($set['ids']['em'] => 'C999'));
t('C an unknown number: nothing', array(!empty($a['success']), $a['http']), array(false, 200));
$raw = $get($set, array(), array('data' => '[1,{"id":["x"],"value":{"y":1}},{"value":"C200"}]'));
t('C rows of another shape: nothing, no error', array(!empty($raw['success']), $raw['http']), array(false, 200));
$two = $F('Autofill: two search fields', '', 'phone');
$mode($two, '$nt = "' . $two['ids']['nt'] . '"; $r[0]["auto_fill"] = 1; $r[0]["autofill_id"] = ' . $data_id . '; $r[0]["autofill_conditions"] = array(array("id_" => $em, "source" => "no"), array("id_" => $nt, "source" => "city"));');
$both = array();
foreach (array(array('C200', 'Basel'), array('C100', 'Bern'), array('C200', 'Bern'), array('C999', 'Basel'), array('C200', ''), array('C200', null), array(null, 'Basel')) as $v) {
	$a = $get($two, array_filter(array($two['ids']['em'] => $v[0], $two['ids']['nt'] => $v[1]), 'is_string'));
	$both[] = $vals($a);
}
t('C two search fields: the row of both, nothing for one of them', $both, array(array('555-0202'), array('555-0101'), array(), array(), array(), array(), array()));
$open = $H->prepare($set['form_id'])['json'];
$wp('wp_set_current_user(1); \Emsfb\Form_Status::set(' . (int) $set['form_id'] . ', "draft"); return 1;');
$a = $get($set, array($set['ids']['em'] => 'C200'), array(), $open);
t('C a draft: nothing for a visitor', array(!empty($a['success']), strpos($a['body'], '555-0202') !== false), array(false, false));
$H->admin();
t('C … its admin tries it', !empty($get($set, array($set['ids']['em'] => 'C200'))['success']), true);
$wp('wp_set_current_user(1); \Emsfb\Form_Status::set(' . (int) $set['form_id'] . ', "published"); return 1;');
$as(null);
foreach (array('aflm', 'aflh', 'aflg') as $k) $H->ctlb('rl-reset', $k); // an earlier run of this hour counts too
$n = 0;
$p = $H->prepare($set['form_id'])['json'];
for ($i = 0; $i < 9; $i++) if (!empty($get($set, array($set['ids']['em'] => 'C200'), array(), $p, array('X-Efb-Test-Limit' => '1'))['success'])) $n++;
t('C a limited number of lookups a minute (2 here; a minute or two may end in between)', $n >= 2 && $n < 9, true);
$H->ctlb('rl-reset', 'aflm');
$n = $wp('add_filter("efb_autofill_per_minute", function () { return 2; }); $_SERVER["REMOTE_ADDR"] = "10.0.0.9"; $rows = emsfb_json_decode_efb($wpdb->get_var("SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = ' . (int) $set['form_id'] . '"), true); $t = 3600 * (int) floor(time() / 3600); $n = 0;
	for ($i = 0; $i < 200; $i++) { \Emsfb\Rate_Limit::$now = $t + 15 * $i; $_SERVER["HTTP_X_FORWARDED_FOR"] = "81.2.{$i}.7"; if (\Emsfb\Form_Gate::autofill_refused(' . (int) $set['form_id'] . ', $rows, true) === "") $n++; } return $n;');
t('C … and in an hour, also when each request names another address (60 here)', $n, 60);
foreach (array('aflm', 'aflh', 'aflg') as $k) $H->ctlb('rl-reset', $k);

echo "--- D the owner's API ---\n";
$conn = array('id' => 'efbtest', 'name' => 'Test', 'enabled' => true, 'endpoint_url' => 'http://api.example.test/c/{' . $plain['ids']['em'] . '}', 'method' => 'GET', 'headers' => array(), 'auth_type' => 'none', 'auth_value' => '', 'query_params' => array(array('key' => 'q', 'value' => '{' . $plain['ids']['em'] . '}'), array('key' => 'k', 'value' => 'v')), 'search_fields' => array($plain['ids']['em']), 'search_params' => array($plain['ids']['em'] => 'no'), 'body_template' => '', 'response_path' => '', 'target_form_id' => (int) $plain['form_id'], 'cache_duration' => 0);
$mode($plain, '$r[0]["autofill_api"] = true; $r[0]["autofill_api_id"] = "efbtest"; $r[0]["autofill_id"] = 0; $r[0]["auto_fill"] = 1; foreach ($r as $i => $x) if (($x["id_"] ?? "") === $ph) { $r[$i]["autofill_condition_source"] = "phone"; $r[$i]["autofill_api_mapping_id"] = "efbtest"; }');
$put = function (array $c) use ($wp) { return $wp('update_option("emsfb_autofill_api_settings", array("efbtest" => json_decode(\'' . json_encode($c) . '\', true))); return 1;'); };
$ext = function ($v) use ($H, $plain) { return $H->http('POST', '/wp-json/Emsfb/v1/autofill/external', array('api_id' => 'efbtest', 'form_id' => (int) $plain['form_id'], 'search_data' => array(array('id' => $plain['ids']['em'], 'value' => $v)))); };
$call = function () use ($wp) { return $wp('$c = get_option("efb_e2e_atf_call"); delete_option("efb_e2e_atf_call"); return $c;'); };
$put($conn);
$r = $ext('C100');
$c = $call();
if ($r['status'] === 404 && ($r['json']['code'] ?? '') === 'rest_no_route') { echo "[SKIP] the add-on is switched off on this site: D\n"; }
else {
	t('D the API\'s answer fills the form', array($r['status'], $r['json']['data'][0]['value'] ?? null, $c['url'] ?? ''), array(200, '555-0199', 'http://api.example.test/c/C100?q=C100&k=v&no=C100'));
	$r = $ext('+41 7/x?a=1&k=2#z');
	$c = $call();
	parse_str((string) parse_url((string) ($c['url'] ?? ''), PHP_URL_QUERY), $q);
	t('D a value stays one value in the address', array($q, parse_url((string) ($c['url'] ?? ''), PHP_URL_PATH)), array(array('q' => '+41 7/x?a=1&k=2#z', 'k' => 'v', 'no' => '+41 7/x?a=1&k=2#z'), '/c/' . rawurlencode('+41 7/x?a=1&k=2#z')));
	$put(array('method' => 'POST', 'body_template' => '{"no":"{' . $plain['ids']['em'] . '}","limit":1}') + $conn);
	$ext('7","limit":"99');
	$c = $call();
	t('D … and in a JSON body', json_decode((string) ($c['body'] ?? ''), true), array('no' => '7","limit":"99', 'limit' => 1));
	$put(array('endpoint_url' => 'http://api.example.test/down') + $conn);
	$r = $ext('C100');
	t('D an API that is down: a general message', array($r['status'], strpos($r['body'], 'cURL') !== false, strpos($r['body'], 'example') !== false), array(500, false, false));
	$put($conn);
	$call();
	$wp('wp_set_current_user(1); \Emsfb\Form_Status::set(' . (int) $plain['form_id'] . ', "draft"); return 1;');
	$r = $ext('C100');
	t('D a draft asks nothing for a visitor', array($r['status'], $call()), array(403, false));
	$wp('wp_set_current_user(1); \Emsfb\Form_Status::set(' . (int) $plain['form_id'] . ', "published"); return 1;');
	$a = $get($plain, array($plain['ids']['em'] => 'P1'));
	t('D an API form has no "previous entries"', !empty($a['success']), false);
}
$wp('$wpdb->delete($wpdb->prefix . "emsfb_options_list", array("id" => ' . $data_id . ')); delete_option("efb_e2e_atf_call"); return 1;');
efb_done();
