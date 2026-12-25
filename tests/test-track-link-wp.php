<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * The link to an entry in an SMS, a Telegram message and the e-mail about a staff reply, on the real WordPress of the
 * e2e site (skips without it): it opens the entry in every permalink mode. With plain permalinks the page itself is
 * "/?page_id=5", so the code joins with "&"; a link that an older message has ("/?page_id=5?track=CODE") is sent on to
 * the right one, and an address that only looks alike is left alone.
 *
 * Makes its own form and entry and removes them; options and the SMS plugin are stand-ins of this process only.
 * Run: EFB_E2E_SITE_DIR=… php tests/test-track-link-wp.php
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
ob_start();
require_once $wp_load;
global $wpdb;
$passed = 0; $failed = 0;
function t($label, $got, $want) { global $passed, $failed; if ($got === $want) { $passed++; echo "[PASS] $label\n"; return; } $failed++; echo "[FAIL] $label\n  got:  " . json_encode($got, 320) . "\n  want: " . json_encode($want, 320) . "\n"; }
class EfbTlkSent extends Exception {}
$sms = array(); $tg = array(); $mail = array();
if (!function_exists('wp_sms_send')) { function wp_sms_send($to, $m) { $GLOBALS['sms'][] = $m; return true; } }
add_filter('pre_http_request', function ($p, $a, $u) { $b = $a['body'] ?? ''; $b = is_array($b) ? $b : (json_decode((string) $b, true) ?: array()); $GLOBALS['tg'][] = $b['text'] ?? ''; return array('headers' => array(), 'body' => '{"ok":true,"result":{"message_id":1}}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', function ($r, $a) { $GLOBALS['mail'][] = $a['message']; return true; }, PHP_INT_MAX, 2);
add_filter('pre_option_emsfb_telegram_bot_token', function () { return '1:TLKBOT'; });
add_filter('pre_option_emsfb_telegram_chat_id', function () { return '-1TLK'; });
add_filter('pre_option_emsfb_addon_AdnSS', function () { return 2; });
$fn = get_efbFunction(); $p = $wpdb->prefix; $home = home_url('/'); $code = 'TLK' . strtoupper(wp_generate_password(9, false));
$have_sms = is_file($smf = EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php'); $have_tg = is_file($tgf = EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php');
$pages = array('plain' => array($home . '?page_id=5', $home . '?page_id=5&'), 'pretty' => array($home . 'contact/', $home . 'contact/?'), 'language' => array($home . 'contact/?lang=fa', $home . 'contact/?lang=fa&'), 'opened from an older link' => array($home . '?page_id=5&track=OLDCODE1&user=admin#top', $home . '?page_id=5&'));
$form = $entry = 0;
register_shutdown_function(function () use (&$form, &$entry, $wpdb, $p) {
	if ($form) foreach (array('emsfb_form', 'emsfb_sms_contact', 'emsfb_sms_sent_list', 'emsfb_telegram_contact', 'emsfb_telegram_sent_list') as $tb) if ($wpdb->get_var("SHOW TABLES LIKE '{$p}{$tb}'")) $wpdb->delete($p . $tb, array('form_id' => $form));
	if ($entry) $wpdb->delete($p . 'emsfb_msg_', array('msg_id' => $entry));
});
$rows = array(array('type' => 'form', 'steps' => 1, 'formName' => 'TLK', 'email' => '', 'email_to' => 'tlkmail', 'sendEmail' => true, 'smsnoti' => 1, 'trackingCode' => 'true'), array('id_' => 'tlkmail', 'type' => 'email', 'name' => 'Mail', 'noti' => 1, 'step' => 1, 'amount' => 2), array('id_' => 'tlkmob', 'type' => 'mobile', 'name' => 'Phone', 'smsnoti' => 1, 'step' => 1, 'amount' => 3));
$wpdb->insert($p . 'emsfb_form', array('form_name' => 'TLK', 'form_structer' => str_replace('"', '\\"', wp_json_encode($rows)), 'form_email' => '', 'form_type' => 'form', 'form_created_by' => 1, 'form_access_by' => '', 'form_create_date' => current_time('mysql')));
$form = (int) $wpdb->insert_id;
if ($have_sms) { require_once $smf; new \Emsfb\smssendefb(); $wpdb->insert($p . 'emsfb_sms_contact', array('form_id' => $form, 'admin_numbers' => '+15550100', 'recived_message_noti_user' => 'V [link_response] .', 'new_message_noti_user' => "A [link_response] . own [link_page]?track=[confirmation_code] .", 'new_message_noti_admin' => '', 'new_response_noti' => 'R [link_response] .')); }
$links = function ($texts) use ($home) { preg_match_all('#' . preg_quote($home, '#') . '[^\s<"\']*#', html_entity_decode(implode("\n", $texts), ENT_QUOTES), $m); return array_values(array_unique($m[0])); };

foreach ($pages as $name => $x) {
	list($page, $q) = $x; $hash = strpos($page, '#') ? '#top' : ''; $v = $q . 'track=' . $code . $hash; $a = $q . 'track=' . $code . '&user=admin' . $hash;
	if ($have_sms) {
		$got = array();
		foreach (array('fform', 'resppa', 'respp') as $st) { $sms = array(); $fn->sms_ready_for_send_efb($form, array(array(), array('+15550101')), $page, $st, 'wpsms', $code); $got[$st] = $links($sms); }
		t("SMS, page $name: the visitor's and the staff's link; a reply to the staff; a reply to the visitor", $got, array('fform' => array($v, $a), 'resppa' => array($v, $a), 'respp' => array($v)));
	}
	if ($have_tg) {
		require_once $tgf; $tgo = new \Emsfb\telegramsendefb(); $got = array();
		foreach (array('fform', 'resppa', 'respadmin') as $st) { $tg = array(); $tgo->telegram_ready_for_send_efb($form, $page, $st, $code); $got[$st] = array_map(function ($l) { return preg_replace('/\\\\(?=[-_.=&#])/', '', $l); }, $links($tg)); }
		t("Telegram, page $name: a new entry, a reply of the visitor, a reply of the staff", $got, array('fform' => array($a), 'resppa' => array($a), 'respadmin' => array($v)));
	}
	$wpdb->insert($p . 'emsfb_msg_', array('form_id' => $form, 'track' => $code, 'ip' => '', 'content' => str_replace('"', '\\"', wp_json_encode(array(array('id_' => 'tlkmail', 'type' => 'email', 'value' => 'tlk@example.test'), array('type' => 'w_link', 'value' => $page, 'amount' => -1)))), 'read_' => 0, 'date' => current_time('mysql'), 'read_date' => current_time('mysql')));
	$entry = (int) $wpdb->insert_id; $mail = array(); $url = '';
	$see = function ($u) use (&$url) { return $url = $u; };
	add_filter('efb_entry_view_url', $see); $fn->response_to_user_by_msd_id($entry, true); remove_filter('efb_entry_view_url', $see);
	t("e-mail about a staff reply, page $name", $url, $v);
	$wpdb->delete($p . 'emsfb_msg_', array('msg_id' => $entry)); $entry = 0;
}

/* Links of messages sent before. */
add_filter('wp_redirect', function ($to) { throw new EfbTlkSent($to); }, PHP_INT_MAX);
$open = function ($uri) { $_SERVER['REQUEST_URI'] = $uri; try { if (method_exists('\\Emsfb\\Notify_Queue', 'old_track_link')) \Emsfb\Notify_Queue::old_track_link(); } catch (EfbTlkSent $e) { return $e->getMessage(); } return ''; };
t('an older link with two "?" is sent on to the entry: visitor, staff, encoded by an app, the double one of Telegram', array_map($open, array('/?page_id=5?track=ABCD12345', '/?page_id=5?track=ABCD12345&user=admin', '/x/?lang=fa_IR%3Ftrack%3DABCD12345', '/x/?track=ABCD12345&user=admin?track=ABCD12345', '/?page_id=5?track=ABCD12345&user=admin?track=ABCD12345')),
	array('/?page_id=5&track=ABCD12345', '/?page_id=5&track=ABCD12345&user=admin', '/x/?lang=fa_IR&track=ABCD12345', '/x/?track=ABCD12345&user=admin', '/?page_id=5&track=ABCD12345&user=admin'));
t('… never to another site', $open('//other.example/?a=1?track=ABCD12345'), '/other.example/?a=1&track=ABCD12345');
t('… a right link, another page\'s address in the query and other pages are left alone', array_map($open, array('/?page_id=5&track=ABCD12345', '/x/?track=ABCD12345&user=admin', '/login/?to=https://a.example/?track=ABCD12345', '/login/?to=https%3A%2F%2Fa.example%2F%3Ftrack%3DABCD12345', '/login/?to=%2Fx%2F%3Ftrack%3DABCD12345', '/soundtrack/?a=1', '/?s=what?track=')), array_fill(0, 7, ''));
t('… the page asks before WordPress looks for a better address', has_action('template_redirect', array('Emsfb\\Notify_Queue', 'old_track_link')), 0);

if (!$have_sms || !$have_tg) echo '[SKIP] ' . ($have_sms ? '' : 'SMS ') . ($have_tg ? '' : 'Telegram ') . "part: the add-on is not linked in vendor/\n";
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
