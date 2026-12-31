<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * What only the server reads stays on the server, on the real WordPress of the e2e site (skips without it):
 *  - a visitor's page of a form (a normal and a login form) has none of the owner's rules, addresses and notification
 *    texts, and still has the fields, the logic rules, the thank-you texts and the prefill keys;
 *  - the builder of a user who only manages forms: opening a form with Telegram on gives its texts, not the bot or the
 *    chats; saving keeps a bot of the form's own; Telegram and SMS switched off and saved: neither the form nor the page
 *    has the bot, the chats or the admins' numbers; the numbers are there again in the builder, and on again still sends
 *    with the same bot; numbers emptied and SMS switched off in one save stay empty;
 *  - a change of a form through the API (a new name) keeps its SMS numbers and the SMS and Telegram texts; a value the
 *    change names, also an empty one, is taken;
 *  - the site's Telegram bot or chat is replaced: a form whose row holds a copy of the former one sends with the new one;
 *    a bot of the form's own with its chats stays;
 *  - the staff link of a notification e-mail: a link of an older e-mail opens its entry, a wrong code does not; the reply
 *    of a signed-out staff member counts as staff's only where the site lets staff answer without signing in; a user who
 *    manages forms answers as staff, a visitor and a plain user do not.
 *
 * Makes its own form, page-less entry and user and removes them; the site's options are only overridden in memory.
 * Run: EFB_E2E_SITE_DIR=… php tests/test-owner-only-settings-wp.php
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
define('WP_ADMIN', true); define('DOING_AJAX', true);
$_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['REMOTE_ADDR'] = '2001:db8:' . implode(':', str_split(bin2hex(random_bytes(12)), 4)); // a visitor of its own: the reply limits count per address
ob_start(); // nothing is sent while the site's code sets headers
require_once $wp_load;
foreach (array('class-wp-screen', 'screen', 'template') as $i) require_once ABSPATH . 'wp-admin/includes/' . $i . '.php';
global $wpdb;
$passed = 0; $failed = 0;
function t($label, $ok, $info = null) { global $passed, $failed; if ($ok) { $passed++; echo "[PASS] $label\n"; return; } $failed++; echo "[FAIL] $label" . ($info !== null ? '  ' . substr(json_encode($info, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; }
class EfbOosSent extends Exception {}
add_filter('pre_http_request', function ($p, $a, $u) { $GLOBALS['oos_http'][] = array($u, $a['body'] ?? ''); return array('headers' => array(), 'body' => '{"ok":true,"result":{"message_id":1}}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, PHP_INT_MAX, 3); // last: also on a site that refuses outgoing requests
add_filter('pre_wp_mail', '__return_true');
add_filter('wp_die_ajax_handler', function () { return function () { throw new EfbOosSent(); }; });
add_filter('pre_option_emsfb_pro', function () { return '1'; }); // the texts of an SMS or a Telegram message are Pro: only for this process
// The site's bot, only for this process.
add_filter('pre_option_emsfb_telegram_bot_token', function () { return $GLOBALS['oos_bot'] ?? '1:OOSSITEBOT'; });
add_filter('pre_option_emsfb_telegram_chat_id', function () { return $GLOBALS['oos_chat'] ?? '-1OOSSITECHAT'; });

$cond = array('id' => 'g1', 'operator' => 'AND', 'items' => array(array('id' => 'c1', 'field_id' => 'oosname', 'operator' => 'equals', 'value' => 'x')));
$f = function ($id, $type, $name, $more = array()) { return $more + array('id_' => $id, 'dataId' => $id . '-id', 'type' => $type, 'placeholder' => $name, 'value' => '', 'size' => '100', 'message' => '', 'id' => '', 'classes' => '', 'name' => $name, 'required' => 0, 'amount' => 2, 'step' => '1', 'label_text_size' => 'fs-6', 'label_position' => 'beside', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'label_align', 'message_align' => 'justify', 'el_align' => 'justify', 'corner' => 'rounded-0', 'hidden' => 0, 'disabled' => 0); };
$rows = array(array('type' => 'form', 'steps' => 1, 'formName' => 'OOS test', 'email' => 'oos-owner@corp.test', 'email_to' => 'oosmail', 'trackingCode' => 'true', 'EfbVersion' => 2, 'button_single_text' => 'Submit', 'button_color' => 'btn-primary', 'icon' => 'bi-ui-checks-grid', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Prev', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_state' => 'single', 'corner' => 'rounded-0', 'label_text_color' => 'text-light', 'el_text_color' => 'text-light', 'message_text_color' => 'text-muted', 'icon_color' => 'text-light', 'el_height' => 'h-d-efb', 'label_text_size' => 'fs-6', 'el_text_size' => 'fs-6', 'thank_you' => 'msg', 'thank_you_message' => array('icon' => 'bi-hand-thumbs-up', 'thankYou' => 'OOSTHANKS', 'done' => 'done', 'trackingCode' => 'code', 'pleaseFillInRequiredFields' => 'x'), 'show_icon' => 1, 'show_pro_bar' => 1, 'captcha' => false, 'sendEmail' => true, 'font' => true, 'stateForm' => 0, 'dShowBg' => true, 'telegramnoti' => '1', 'smsnoti' => '1',
	'logic' => '1', 'logic_rules' => array(array('id' => 'r1', 'name' => 'OOSLOGIC', 'scope' => 'field', 'enabled' => true, 'priority' => 10, 'conditions' => $cond, 'actions' => array(array('type' => 'hide_field', 'target' => 'oosmail')))),
	'notification_rules' => array(array('id' => 'n1', 'name' => 'VIP', 'enabled' => true, 'priority' => 10, 'recipient' => 'oosowneronly@corp.test', 'cc' => array(), 'bcc' => array(), 'subject' => 'OOSOWNERONLY', 'message' => 'OOSOWNERONLY', 'conditions' => $cond)),
	'webhook_rules' => array(array('id' => 'w1', 'name' => 'CRM', 'enabled' => true, 'priority' => 10, 'action' => 'trigger', 'url' => 'https://hook.corp.test/OOSOWNERONLY', 'method' => 'POST', 'webhook_id' => 'crm', 'conditions' => $cond)),
	'confirmation_rules' => array(array('id' => 'k1', 'name' => 'Code', 'enabled' => true, 'priority' => 10, 'action' => 'message', 'message' => 'OOSOWNERONLY', 'conditions' => $cond))),
	array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'Step', 'icon' => '', 'step' => '1', 'amount' => 1, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-danger', 'visible' => 1),
	$f('oosname', 'text', 'OOSFIELD', array('prefill_key' => 'oospre')), $f('oosmail', 'email', 'Mail'));
$json = function ($rows) { return str_replace('"', '\\"', wp_json_encode($rows, JSON_UNESCAPED_UNICODE)); };
$forms = array(); $uids = array(); $entry = 0;
$make = function ($rows, $type) use ($wpdb, $json, &$forms) { $wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => 'OOS test', 'form_structer' => $json($rows), 'form_email' => '', 'form_type' => $type, 'form_created_by' => 1, 'form_access_by' => '', 'form_create_date' => current_time('mysql'))); return $forms[] = (int) $wpdb->insert_id; };
register_shutdown_function(function () use (&$forms, &$uids, &$entry, $wpdb) {
	$p = $wpdb->prefix;
	foreach (array_filter($forms) as $id) foreach (array('emsfb_form', 'emsfb_form_rev_', 'emsfb_telegram_contact', 'emsfb_telegram_sent_list', 'emsfb_sms_contact') as $tb) if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . $tb))) $wpdb->delete($p . $tb, array('form_id' => $id));
	if ($entry) { $wpdb->delete($p . 'emsfb_msg_', array('msg_id' => $entry)); $wpdb->delete($p . 'emsfb_rsp_', array('msg_id' => $entry)); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ($uids as $u) wp_delete_user($u);
});
// A front-end page of a visitor: the form and the data its scripts get.
$page = function ($id) {
	wp_set_current_user(0); set_current_screen('front'); add_filter('wp_doing_ajax', '__return_false', 99);
	$GLOBALS['wp_scripts'] = null; wp_scripts(); (function () { $this->value_forms = array(); })->call(\Emsfb\_Public::$instance_efb);
	$o = (string) do_shortcode('[EMS_Form_Builder id=' . $id . ']');
	foreach (wp_scripts()->registered as $s) $o .= (string) ($s->extra['data'] ?? '') . implode('', array_filter((array) ($s->extra['before'] ?? array()), 'is_string'));
	remove_filter('wp_doing_ajax', '__return_false', 99); unset($GLOBALS['current_screen']);
	return $o;
};
$ajax = function ($uid, $act, $post) { wp_set_current_user($uid); $_POST = $_REQUEST = wp_slash($post) + array('nonce' => wp_create_nonce('wp_rest')); ob_start(); try { do_action('wp_ajax_' . $act); } catch (EfbOosSent $e) {} $r = json_decode((string) ob_get_clean(), true); $_POST = $_REQUEST = array(); return $r['data'] ?? null; };
$mkuser = function ($cap) use (&$uids) { $n = 'oos_' . strtolower(wp_generate_password(8, false)); $u = wp_insert_user(array('user_login' => $n, 'user_pass' => wp_generate_password(20), 'user_email' => $n . '@example.test', 'role' => 'author')); if ($cap) (new WP_User($u))->add_cap('Emsfb'); return $uids[] = (int) $u; };

/* the page */
$id = $make($rows, 'form');
$h = $page($id);
t('page: the form is there with its fields, logic rules, thank-you text and prefill key', strpos($h, 'OOSFIELD') !== false && strpos($h, 'OOSLOGIC') !== false && strpos($h, 'OOSTHANKS') !== false && strpos($h, 'oospre') !== false, strlen($h));
t('page: no rule, address or text only the server reads', stripos($h, 'OOSOWNERONLY') === false && strpos($h, 'webhook_rules') === false && strpos($h, 'oos-owner@') === false, preg_match('/.{60}OOSOWNERONLY.{60}/i', $h, $m) ? $m[0] : '');
$login = $rows; $login[0]['type'] = 'login'; $login[2] = $f('emaillogin', 'text', 'OOSUSER'); $login[3] = $f('passwordlogin', 'password', 'Pass');
$h = $page($make($login, 'login'));
t('page of a login form: the same', strpos($h, 'OOSUSER') !== false && stripos($h, 'OOSOWNERONLY') === false && strpos($h, 'oos-owner@') === false);
$legacy = $rows; $legacy[0]['telegramnoti'] = '0'; $legacy[0]['smsnoti'] = '0'; $legacy[0] += array('telegram_bot_token' => '9:OOSOWNERONLY', 'telegram_admin_chat_ids' => 'OOSOWNERONLY', 'sms_admins_phone_no' => '+15550009999', 'telegram_msg_new_noti' => 'OOSOWNERONLY');
$h = $page($make($legacy, 'form'));
t('page of a form an older version saved with the notifications off: the same', strpos($h, 'OOSFIELD') !== false && stripos($h, 'OOSOWNERONLY') === false && strpos($h, '15550009999') === false);

/* the builder of a user who only manages forms */
$staff = $mkuser(true); $plain = $mkuser(false);
$st = \Emsfb\Builder_Api::notifier_state(get_setting_Emsfb('decoded'));
if (!$st['telegram'] || !$st['sms'] || !\Emsfb\Form_Package::addon_active('AdnSS')) echo "[SKIP] the builder's round trip needs the Telegram and SMS add-ons (files and switched on)\n";
else {
	$open = function ($id) use ($ajax, $staff) { $d = $ajax($staff, 'get_form_id_Emsfb', array('id' => $id)); return array(json_decode((string) ($d['ajax_value'] ?? ''), true), $d); };
	$save = function ($id, $rows) use ($ajax, $staff) { return $ajax($staff, 'update_form_Emsfb', array('id' => $id, 'name' => 'OOS test', 'value' => wp_json_encode($rows))); };
	$stored = function ($id) use ($wpdb) { return (string) $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $id)); };
	list($r, $d) = $open($id);
	t('builder: the form opens with its rules and the Telegram texts, without the site\'s bot and chat', is_array($r) && !empty($r[0]['webhook_rules']) && !empty($r[0]['telegram_msg_new_noti']) && strpos(json_encode($d), 'OOSSITE') === false, $d);
	$r[0]['sms_admins_phone_no'] = '+15550001111'; $r[0]['telegram_msg_new_noti'] = 'OOS new [confirmation_code]';
	$a = $save($id, $r);
	$tg = new \Emsfb\telegramsendefb();
	$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}emsfb_telegram_contact WHERE form_id = %d", $id));
	t('saved with both on: no copy of the site\'s bot in the form\'s row, the sender still has it', !empty($a['success']) && $row && $row->bot_token === '' && $tg->get_telegram_contact_efb($id)->bot_token === '1:OOSSITEBOT' && $row->new_message_noti_user === 'OOS new [confirmation_code]', array($a, $row));
	// a bot of the form's own stays through the builder
	$wpdb->update($wpdb->prefix . 'emsfb_telegram_contact', array('bot_token' => '2:OOSFORMBOT', 'admin_chat_ids' => '42'), array('form_id' => $id));
	list($r, $d) = $open($id); $save($id, $r);
	$c = $tg->get_telegram_contact_efb($id);
	t('a bot of the form\'s own: not in the builder\'s answer, kept by the save', strpos(json_encode($d), 'OOSFORMBOT') === false && $c->bot_token === '2:OOSFORMBOT' && $c->admin_chat_ids === '42', $c);
	list($r) = $open($id);
	t('SMS on: the admins\' numbers are in the builder', ($r[0]['sms_admins_phone_no'] ?? '') === '+15550001111');
	$r[0]['telegramnoti'] = 0; $r[0]['smsnoti'] = 0; $r[0]['telegram_bot_token'] = '2:OOSFORMBOT'; // as a builder page opened before the update sends it
	$a = $save($id, $r); $s = $stored($id); $h = $page($id);
	t('switched off and saved: neither the form nor the page has the bot, the chats or the numbers', !empty($a['success']) && strpos($s . $h, 'OOSFORMBOT') === false && strpos($s . $h, '15550001111') === false && strpos($s, 'telegram_admin_chat_ids') === false, array($a, $s));
	list($r) = $open($id);
	t('opened again: the texts and the admins\' numbers are still there', ($r[0]['sms_admins_phone_no'] ?? '') === '+15550001111' && ($r[0]['telegram_msg_new_noti'] ?? '') === 'OOS new [confirmation_code]' && ($r[0]['smsnoti'] ?? '') === '0', $r[0] ?? null);
	$r[0]['telegramnoti'] = 1; $r[0]['smsnoti'] = 1;
	$a = $save($id, $r); $GLOBALS['oos_http'] = array();
	$ok = $tg->telegram_ready_for_send_efb($id, 'https://site.test/track/', 'fform', 'OOSCODE');
	$sms = (new \Emsfb\smssendefb())->get_sms_contact_efb($id);
	t('switched on again: Telegram sends with the same bot and text, the SMS numbers are kept', !empty($a['success']) && $ok && strpos($GLOBALS['oos_http'][0][0] ?? '', 'bot2:OOSFORMBOT/') !== false && strpos(json_encode($GLOBALS['oos_http'][0][1] ?? ''), 'OOS new OOSCODE') !== false && $sms->admin_numbers === '+15550001111', array($a, $ok, $GLOBALS['oos_http'], $sms));

	/* a change through the API */
	$adm = $mkuser(false); (new WP_User($adm))->set_role('administrator');
	$rowof = function ($id) use ($wpdb) { $o = array(); foreach (array('sms' => 'admin_numbers, recived_message_noti_user', 'telegram' => 'bot_token, admin_chat_ids, received_message_noti_user') as $n => $c) $o[$n] = $wpdb->get_row($wpdb->prepare("SELECT {$c}, new_message_noti_user, new_message_noti_admin, new_response_noti FROM {$wpdb->prefix}emsfb_{$n}_contact WHERE form_id = %d", $id), ARRAY_A); return $o; };
	$patch = function ($id, $p) use ($adm) { wp_set_current_user($adm); $r = \Emsfb\Form_Package::update($id, $p, array('base_hash' => \Emsfb\Form_Package::read($id)['base_hash'])); return is_wp_error($r) ? $r->get_error_message() : $r; };
	foreach (array('sms' => 'recived', 'telegram' => 'received') as $n => $rc) $wpdb->update($wpdb->prefix . "emsfb_{$n}_contact", array($rc . '_message_noti_user' => "Got it, it's \"here\"\n[confirmation_code]", 'new_message_noti_user' => "New ü\n[link_response]", 'new_message_noti_admin' => "New ü\n[link_response]", 'new_response_noti' => 'Resp [link_response]'), array('form_id' => $id));
	$wpdb->update($wpdb->prefix . 'emsfb_sms_contact', array('admin_numbers' => '+15550001111,05550001112'), array('form_id' => $id));
	$was = $rowof($id); $a = $patch($id, array(array('op' => 'name', 'value' => 'OOS renamed')));
	t('API: a new name keeps the numbers (also one in an older notation) and every text', is_array($a) && $a['form_name'] === 'OOS renamed' && $rowof($id) === $was, array($a, $was, $rowof($id)));
	$a = $patch($id, array(array('op' => 'form', 'set' => array('sms_msg_new_noti' => 'API new', 'sms_admins_phone_no' => ''))));
	$x = $rowof($id); $want = $was; $want['sms']['new_message_noti_user'] = $want['sms']['new_message_noti_admin'] = 'API new'; $want['sms']['admin_numbers'] = '';
	t('API: a text and an emptied list that are named are taken, the rest stays', is_array($a) && $x === $want, array($a, $x));
	$json1 = $json(array(array('smsnoti' => 1, 'telegramnoti' => 1) + $r[0]) + $r); $wpdb->update($wpdb->prefix . 'emsfb_form', array('form_structer' => $json1), array('form_id' => $id));
	list($q) = $open($id);
	t('builder: the texts are there too when the switches are stored as numbers', ($q[0]['sms_msg_new_noti'] ?? '') === 'API new' && ($q[0]['telegram_msg_responsed_noti'] ?? '') === 'Resp [link_response]', $q[0] ?? null);

	/* numbers emptied and SMS off in one save */
	$q[0]['sms_admins_phone_no'] = '+15550001111'; $save($id, $q); list($q) = $open($id); $had = $q[0]['sms_admins_phone_no'] ?? '';
	$q[0]['sms_admins_phone_no'] = ''; $q[0]['smsnoti'] = 0; $save($id, $q); list($q) = $open($id);
	t('numbers emptied and SMS switched off in one save: they stay empty, the texts stay', $had === '+15550001111' && ($q[0]['sms_admins_phone_no'] ?? '') === '' && $rowof($id)['sms']['admin_numbers'] === '' && $rowof($id)['sms']['new_message_noti_user'] === 'API new', array($had, $q[0] ?? null, $rowof($id)));

	/* the site's bot is replaced */
	$put = function ($id, $b, $c) use ($wpdb) { $wpdb->delete($wpdb->prefix . 'emsfb_telegram_contact', array('form_id' => $id)); $wpdb->insert($wpdb->prefix . 'emsfb_telegram_contact', array('form_id' => $id, 'bot_token' => $b, 'admin_chat_ids' => $c, 'received_message_noti_user' => 'a', 'new_message_noti_user' => 'b', 'new_message_noti_admin' => 'b', 'new_response_noti' => 'c')); };
	$set = function ($k, $new) { $g = $k === 'bot_token' ? 'oos_bot' : 'oos_chat'; $old = get_option('emsfb_telegram_' . $k); $GLOBALS[$g] = $new; do_action('update_option_emsfb_telegram_' . $k, $old, class_exists('\\Emsfb\\Setting_Secrets') && $k === 'bot_token' ? \Emsfb\Setting_Secrets::seal_value($new, '', 'emsfb_telegram_bot_token') : $new, 'emsfb_telegram_' . $k); };
	$fo = array(); foreach (array(array('1:OOSSITEBOT', '-1OOSSITECHAT'), array('2:OOSFORMBOT', '-1OOSSITECHAT'), array('1:OOSSITEBOT', '42'), array('', '')) as $i => $v) { $fo[$i] = $make($rows, 'form'); $put($fo[$i], $v[0], $v[1]); }
	$via = function ($f) use ($tg) { $c = $tg->get_telegram_contact_efb($f); return array($c->bot_token, $c->admin_chat_ids, $c->new_message_noti_user); };
	do_action('update_option_emsfb_telegram_bot_token', \Emsfb\Setting_Secrets::seal_value('1:OOSSITEBOT', '', 'emsfb_telegram_bot_token'), '1:OOSSITEBOT', 'emsfb_telegram_bot_token');
	t('the same bot stored in another way changes no form', $wpdb->get_var($wpdb->prepare("SELECT bot_token FROM {$wpdb->prefix}emsfb_telegram_contact WHERE form_id = %d", $fo[0])) === '1:OOSSITEBOT');
	$set('bot_token', '3:OOSNEWBOT'); $set('chat_id', '-3OOSNEWCHAT');
	t('the site\'s bot and chat replaced: a form with a copy of the former ones sends with the new ones', $via($fo[0]) === array('3:OOSNEWBOT', '-3OOSNEWCHAT', 'b'), $via($fo[0]));
	t('… a form with a bot of its own stays as it is, also its chats', $via($fo[1]) === array('2:OOSFORMBOT', '-1OOSSITECHAT', 'b'), $via($fo[1]));
	t('… chats of the form\'s own stay with the site\'s new bot; a form without a copy follows too', $via($fo[2]) === array('3:OOSNEWBOT', '42', 'b') && $via($fo[3]) === array('3:OOSNEWBOT', '-3OOSNEWCHAT', 'b'), array($via($fo[2]), $via($fo[3])));
	$put($fo[0], '3:OOSNEWBOT', '-3OOSNEWCHAT'); $set('chat_id', '-4OOSCHAT');
	t('only the chat replaced: the same', $via($fo[0]) === array('3:OOSNEWBOT', '-4OOSCHAT', 'b'), $via($fo[0]));
}

/* the staff link of a notification e-mail */
$track = 'OOS' . strtoupper(wp_generate_password(8, false));
$ins = function ($track, $date) use ($wpdb, $id) { $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => $id, 'track' => $track, 'ip' => '127.0.0.1', 'form_title_x' => 'OOS', 'content' => '[{\"id_\":\"oosname\",\"name\":\"Name\",\"type\":\"text\",\"value\":\"x\",\"amount\":1}]', 'read_' => 0, 'read_by' => '', 'date' => $date)); return (int) $wpdb->insert_id; };
$key = 'OosMailKey12';
$reply = function ($uid, $sc, $sn, $eid, $track) use ($key, $wpdb) {
	wp_set_current_user($uid); $_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce('wp_rest');
	$srv = rest_get_server();
	$cfg = json_decode((string) get_setting_Emsfb('raw'), true); $cfg = (is_array($cfg) ? $cfg : array()); $cfg['adminSN'] = $sn; $cfg['email_key'] = $key; $cfg['scaptcha'] = false;
	foreach ($srv->get_routes()['/Emsfb/v1/forms/response/add'] as $hd) if (is_array($hd['callback'])) (function () use ($uid, $cfg) { $this->efb_uid = $uid; $this->setting = wp_json_encode($cfg); })->call($hd['callback'][0]);
	$q = new WP_REST_Request('POST', '/Emsfb/v1/forms/response/add'); $q->set_header('content-type', 'application/json');
	$q->set_body(json_encode(array('action' => 'set_rMessage_id_Emsfb', 'id' => (string) $eid, 'valid' => '', 'message' => json_encode(array(array('id_' => 'message', 'name' => 'message', 'type' => 'text', 'amount' => 0, 'value' => 'hello', 'by' => 'x', 'session' => 't', 'form_id' => -1))), 'type' => 'form', 'sid' => '', 'user_type' => 'admin', 'sc' => $sc, 'page_id' => '0', 'track' => $track)));
	ob_start(); try { rest_do_request($q); } catch (EfbOosSent $e) {} $d = json_decode((string) ob_get_clean(), true)['data'] ?? array();
	$staffs = $wpdb->get_var($wpdb->prepare("SELECT read_ FROM {$wpdb->prefix}emsfb_rsp_ WHERE msg_id = %d ORDER BY rsp_id DESC LIMIT 1", $eid));
	$wpdb->delete($wpdb->prefix . 'emsfb_rsp_', array('msg_id' => $eid));
	return array(!empty($d['success']), $staffs === null ? null : (int) $staffs); // 1: staff's reply, 0: a visitor's, null: none stored
};
$entry = $ins($track, current_time('mysql'));
$code = \Emsfb\Setting_Secrets::staff_code($track, $key);
t('staff link, staff may answer without signing in: the reply is staff\'s', $reply(0, $code, false, $entry, $track) === array(true, 1), $reply(0, $code, false, $entry, $track));
t('… a wrong code is refused', $reply(0, str_repeat('0', 64), false, $entry, $track) === array(false, null));
t('… staff must sign in: a signed-out reply with the code is refused', $reply(0, $code, true, $entry, $track) === array(false, null));
t('a visitor\'s own reply (no code) is stored as the visitor\'s', $reply(0, '', true, $entry, $track) === array(true, 0));
t('a user who manages forms answers as staff; a plain user does not', $reply($staff, '', true, $entry, $track) === array(true, 1) && $reply($plain, '', true, $entry, $track) === array(true, 0), array($reply($staff, '', true, $entry, $track), $reply($plain, '', true, $entry, $track)));
$since = (int) get_option('emsfb_staff_code_since');
$wpdb->update($wpdb->prefix . 'emsfb_msg_', array('date' => wp_date('Y-m-d H:i:s', $since - 3600)), array('msg_id' => $entry));
t('a link of an older e-mail: still answers its entry', $reply(0, md5($track . $key), false, $entry, $track) === array(true, 1));
$wpdb->update($wpdb->prefix . 'emsfb_msg_', array('date' => wp_date('Y-m-d H:i:s', $since + 3600)), array('msg_id' => $entry));
t('… not an entry made later', $reply(0, md5($track . $key), false, $entry, $track) === array(false, null));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
while (ob_get_level()) ob_end_flush();
exit($failed ? 1 : 0);
