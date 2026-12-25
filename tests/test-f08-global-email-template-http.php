<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * F08-1 (phase 2) on a real WordPress: smart tags in the GLOBAL e-mail template (Settings > Email template), through
 * the real submit route (forms/message/add) and wp_mail (captured by the e2e mu-plugin):
 *  - the owner's copy resolves the entry's answers (a choice by its label), the confirmation code, the site, the
 *    page address' parameters and {ip}; the visitor's copy the same without ip (its fallback);
 *  - values are escaped; inside an href rawurlencoded; a tag a visitor typed in an answer stays as typed;
 *  - a template without a tag is sent as before (the same e-mail as the default template gives).
 * The site's settings row, the forms and the entries made here are put back / removed at the end.
 * QA r13 N5 (a used site): the mu-plugin that keeps the bodies is copied in when missing (a site that never ran the
 * F11 tests), other entries' notification retries are set aside meanwhile (WP-Cron sent them to owner@ in the middle
 * of the recording), and the two copies are found by their own addresses, not by the first two mails recorded.
 * QA r14 T1: the site's anti-spam options (minimum time, JavaScript check, Akismet, disallowed words) are turned off in
 * the test's copy of the settings row (a used site with spam_min_time=3 held the submit as too fast and sent nothing);
 * the row is restored exactly at the end, also after a failure.
 *
 * Needs the e2e site: EFB_WP_LOAD=/path/wp-load.php, or EFB_E2E_SITE_DIR (tests/e2e-wp/README.md); [SKIP] otherwise.
 * Run (under your site's e2e lock): php tests/test-f08-global-email-template-http.php
 */
$wp_load = getenv('EFB_WP_LOAD') ?: (getenv('EFB_E2E_SITE_DIR') ? rtrim(getenv('EFB_E2E_SITE_DIR'), '/') . '/wp-load.php' : '');
if ($wp_load === '' || !is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found (EFB_WP_LOAD / EFB_E2E_SITE_DIR)\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
// QA r21 (a test run is a guest): the mail recorder answers only a marked run, so one is open before WordPress loads.
require_once __DIR__ . '/f11-http-lib.php';
if (getenv('EFB_E2E_SITE_DIR') && !getenv('EFB_E2E_KEEP_PID')) (new EfbF11Http())->keep_site(array('WPLANG', 'usermeta:locale'));
require_once __DIR__ . '/run-mark.php'; // the same with EFB_WP_LOAD alone; nothing more to do inside a run
require $wp_load;
global $wpdb;
require_once __DIR__ . '/e2e-wp/nq-park.php';

$passed = 0; $failed = 0;
$check = function ($ok, $label, $detail = null) use (&$passed, &$failed) {
	if ($ok) { $passed++; echo "[PASS] $label\n"; return; }
	$failed++; echo "[FAIL] $label" . ($detail !== null ? ' ' . substr(wp_json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 900) : '') . "\n";
};
$forms = array();
$opt_keys = array('efb_e2e_capture_mail', 'efb_e2e_mail_bodies', 'efb_e2e_mails');
$saved_opts = array(); foreach ($opt_keys as $k) $saved_opts[$k] = get_option($k, null);
$health = get_option(\Emsfb\Request_Health::OPTION, null);
$setting_row = $wpdb->get_row("SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A);
if (!$setting_row) { echo "[SKIP] the site has no settings row\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$efb = get_efbFunction();

$make_form = function ($name, $fields, $row0 = array()) use ($wpdb, &$forms, $efb) {
	$rows = array(
		array_merge(array('type' => 'form', 'steps' => 1, 'formName' => $name, 'email' => 'owner@example.test', 'captcha' => false, 'sendEmail' => '1', 'smsnoti' => '0', 'stateForm' => '0', 'trackingCode' => true, 'thank_you' => 'msg', 'thank_you_message' => array('thankYou' => 'ok', 'done' => 'ok')), $row0),
		array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'id' => '1', 'name' => 'Step', 'step' => '1', 'amount' => 1, 'visible' => 1),
	);
	$a = 2;
	foreach ($fields as $f) $rows[] = array_merge(array('dataId' => $f['id_'] . '-id', 'step' => '1', 'amount' => $a++, 'required' => '0', 'visible' => 1, 'name' => $f['id_']), $f);
	$rows = $efb->sanitize_obj_msg_efb($rows);
	$wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => $name, 'form_type' => 'form', 'form_structer' => str_replace('"', '\\"', wp_json_encode($rows, JSON_UNESCAPED_UNICODE)), 'form_email' => '', 'form_created_by' => 1));
	$fid = (int) $wpdb->insert_id;
	$forms[] = $fid;
	return $fid;
};
$json = function ($route, $data, $headers = array()) {
	$r = wp_remote_post(rest_url('Emsfb/v1/' . $route), array('timeout' => 30, 'headers' => array_merge(array('Origin' => home_url(), 'Content-Type' => 'application/json'), $headers), 'body' => wp_json_encode($data)));
	if (is_wp_error($r)) throw new RuntimeException('HTTP failure: ' . $r->get_error_code());
	return array(wp_remote_retrieve_response_code($r), json_decode(wp_remote_retrieve_body($r), true));
};
$send = function ($fid, $rows, $query) use ($json) {
	list($st, $c) = $json('forms/session/prepare', array('form_id' => $fid));
	if ($st !== 200 || empty($c['sid'])) throw new RuntimeException('prepare failed ' . $st);
	$data = array('id' => (string) $fid, 'name' => 'F081', 'sid' => $c['sid'], 'page_id' => '0', 'url' => home_url('/f081-page/') . '?' . $query, 'type' => 'form', 'valid' => '', 'request_id' => wp_generate_uuid4(), 'runtime_token' => $c['runtime_token'], 'query' => $query, 'value' => wp_json_encode($rows));
	list($st, $d) = $json('forms/message/add', $data, array('X-WP-Nonce' => $c['nonce'], 'X-EFB-Form-Id' => (string) $fid, 'sid' => $c['sid']));
	return array($st, isset($d['data']) ? $d['data'] : $d);
};
$fresh = function ($k, $default = null) use ($wpdb) { $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $k)); return $v === null ? $default : maybe_unserialize($v); };
$set_template = function ($tpl) use ($wpdb, $setting_row) {
	$s = json_decode($setting_row['setting'], true);
	if (!is_array($s)) $s = json_decode(str_replace('\\"', '"', $setting_row['setting']), true);
	$s['smtp'] = '1';
	$s['emailSupporter'] = 'owner@example.test';
	$s['emailTemp'] = $tpl;
	// QA r14 T1: the owner's anti-spam options must not hold this submit (it is posted straight after prepare; a used
	// site has spam_min_time=3). Off only in this test's copy of the row; the row is put back byte for byte below.
	foreach (array('spam_min_time' => '0', 'spam_require_js' => '', 'spam_akismet' => '', 'spam_disallowed_keys' => '') as $k => $v) $s[$k] = $v;
	$wpdb->update($wpdb->prefix . 'emsfb_setting', array('setting' => wp_json_encode($s, JSON_UNESCAPED_UNICODE)), array('id' => $setting_row['id']));
	delete_transient('emsfb_settings_transient');
};
$mails = function () use ($fresh) {
	// The owner's and the visitor's copy of this submission (up to 10 s: they are sent after the answer).
	$owner = null; $visitor = null;
	for ($i = 0; $i < 40 && ($owner === null || $visitor === null); $i++) {
		if ($i) usleep(250000);
		foreach ((array) $fresh('efb_e2e_mail_bodies', array()) as $m) {
			$to = is_array($m['to']) ? implode(',', $m['to']) : (string) $m['to'];
			if ($owner === null && strpos($to, 'owner@example.test') !== false) $owner = (string) $m['message'];
			if ($visitor === null && strpos($to, 'visitor@example.test') !== false) $visitor = (string) $m['message'];
		}
	}
	return array($owner, $visitor);
};
$p = function ($html, $id) { return is_string($html) && preg_match('/<p id="' . $id . '">(.*?)<\/p>/s', $html, $m) ? $m[1] : null; };

// The mu-plugin that keeps the mail bodies (efb_e2e_mail_bodies), as tests/e2e-wp/ctl.php f11-mu copies it.
$mu_dst = WPMU_PLUGIN_DIR . '/efb-e2e-f11.php';
$mu_src = __DIR__ . '/e2e-wp/mu-plugins/efb-e2e-f11.php';
if (!is_readable($mu_dst) || md5_file($mu_dst) !== md5_file($mu_src)) {
	if (!is_dir(WPMU_PLUGIN_DIR)) wp_mkdir_p(WPMU_PLUGIN_DIR);
	copy($mu_src, $mu_dst . '.tmp') && rename($mu_dst . '.tmp', $mu_dst); // in one step: a visitor never loads half a file
	sleep(3); // the server's opcache sees the new file
}
efb_e2e_nq_park();
register_shutdown_function('efb_e2e_nq_unpark');
try {
	update_option('efb_e2e_capture_mail', 1, false);
	$fid = $make_form('F08-1 global template', array(
		array('id_' => 'nm', 'type' => 'text', 'name' => 'Name'),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email'),
		array('id_' => 'color', 'type' => 'radio', 'name' => 'Color'),
		array('id_' => 'oRed', 'type' => 'option', 'parent' => 'color', 'value' => 'Red'),
		array('id_' => 'msg', 'type' => 'textarea', 'name' => 'Message'),
	), array('email_to' => 'em', 'email_noti_type' => 'msg'));
	$answers = array(
		array('id_' => 'nm', 'name' => 'Name', 'id_ob' => 'nm_', 'type' => 'text', 'value' => 'Ana & Co', 'amount' => 2),
		array('id_' => 'em', 'name' => 'Email', 'id_ob' => 'em_', 'type' => 'email', 'value' => 'visitor@example.test', 'amount' => 3),
		array('id_' => 'color', 'name' => 'Color', 'id_ob' => 'oRed', 'type' => 'radio', 'value' => 'Red', 'amount' => 4),
		array('id_' => 'msg', 'name' => 'Message', 'id_ob' => 'msg_', 'type' => 'textarea', 'value' => 'typed {site:name} and {ip}', 'amount' => 6),
	);

	// 1. A template with tags.
	$set_template('<html><body><h1>shortcode_title</h1>'
		. '<p id="t">Hello {field:nm|friend} / {field:color} / {entry:track} / {site:name} / {get:utm_source|direct} / {field:nope|fb}</p>'
		. '<p id="i">ip={ip|noip}</p><a id="l" href="https://example.test/r?n={field:nm}">r</a><div>shortcode_message</div></body></html>');
	delete_option('efb_e2e_mail_bodies'); // not update_option(): this process' cached copy may already be array()
	list($st, $d) = $send($fid, $answers, 'utm_source=google');
	$check($st === 200 && !empty($d['success']) && !empty($d['track']), 'a submission is stored', $d);
	$track = (string) ($d['track'] ?? '');
	list($owner, $visitor) = $mails();
	$site = esc_html(wp_strip_all_tags((string) get_bloginfo('name')));
	$check($p($owner, 't') === 'Hello Ana &amp; Co / Red / ' . $track . ' / ' . $site . ' / google / fb', 'owner\'s copy: the answers (escaped), the choice label, the confirmation code, the site, the page parameter, a fallback', $p($owner, 't'));
	$ip = $p($owner, 'i');
	$check(is_string($ip) && $ip !== 'ip=noip' && preg_match('/^ip=[0-9a-f.:]+$/i', $ip) === 1, 'owner\'s copy: {ip} is the visitor\'s address (as F13 stores it)', $ip);
	$check($owner && strpos($owner, 'href="https://example.test/r?n=Ana%20%26%20Co"') !== false, 'owner\'s copy: inside an href the value is rawurlencoded', $owner ? substr($owner, strpos($owner, 'id="l"'), 120) : null);
	$check($owner && strpos($owner, 'typed {site:name} and {ip}') !== false, 'a tag the visitor typed in an answer stays as typed', null);
	$check($p($visitor, 't') === $p($owner, 't') && $p($visitor, 'i') === 'ip=noip', 'visitor\'s copy: the same tags, but no ip (its fallback)', array($p($visitor, 't'), $p($visitor, 'i')));

	// 2. A template without a tag: as before (no brace is touched, nothing is added).
	$plain = '<html><body><style>p { margin:0 }</style><h1>shortcode_title</h1><p id="t">Plain {k8x2a9q1} {nofield}</p><div>shortcode_message</div></body></html>';
	$set_template($plain);
	delete_option('efb_e2e_mail_bodies'); // not update_option(): this process' cached copy may already be array()
	list($st, $d) = $send($fid, $answers, 'utm_source=google');
	list($owner2) = $mails();
	$check($p($owner2, 't') === 'Plain {k8x2a9q1} {nofield}' && strpos((string) $owner2, 'p { margin:0 }') !== false, 'a template without a tag: its braces and CSS untouched', $p($owner2, 't'));
} catch (Throwable $e) {
	$check(false, 'unexpected error', $e->getMessage());
} finally {
	foreach ($forms as $f) {
		$ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT msg_id FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d", $f)));
		if ($ids) \Emsfb\Privacy::purge_entries($ids, 'delete', true, false);
		foreach (array('emsfb_stts_' => 'fid', 'emsfb_form' => 'form_id') as $t => $col) $wpdb->delete($wpdb->prefix . $t, array($col => $f));
	}
	foreach ($saved_opts as $k => $v) { if ($v === null) delete_option($k); else update_option($k, $v, false); }
	$wpdb->update($wpdb->prefix . 'emsfb_setting', array('setting' => $setting_row['setting']), array('id' => $setting_row['id']));
	delete_transient('emsfb_settings_transient');
	if ($health === null) delete_option(\Emsfb\Request_Health::OPTION); else update_option(\Emsfb\Request_Health::OPTION, $health, false);
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
