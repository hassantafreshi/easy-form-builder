<?php
/**
 * QA g3 (plan downgrade): a form that uses a feature the site cannot run now (an e-mail code after Free Plus → Free,
 * an SMS code after Pro → Free Plus, the access list after Pro → Free Plus or with its add-on off) never stops
 * visitors without the owner knowing why.
 *  - Verification::form_warnings() names the plan as the cause (not "this site does not send e-mails" / "install WP SMS");
 *  - Unavailable_Features::form_issues() / scan() find the forms, per feature and cause; a Pro site has none;
 *  - the admin notice lists the forms with links, an upgrade or add-ons link, is dismissible and stays hidden for
 *    the same set of forms only;
 *  - the public page shows the hint to an administrator only (a visitor gets nothing extra).
 *
 * Run: php tests/test-downgrade-unavailable.php
 */
require_once __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification;

if (!function_exists('current_user_can')) { function current_user_can($c) { return !empty($GLOBALS['vt_admin']); } }
if (!function_exists('get_user_meta')) { function get_user_meta($u, $k, $s = false) { return isset($GLOBALS['vt_umeta'][$k]) ? $GLOBALS['vt_umeta'][$k] : ''; } }
if (!function_exists('update_user_meta')) { function update_user_meta($u, $k, $v) { $GLOBALS['vt_umeta'][$k] = $v; return true; } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; } }
if (!function_exists('wp_create_nonce')) { function wp_create_nonce($a = '') { return 'nonce'; } }

/* The access providers the site has now (the Access List add-on adds 'acl' when it is on and on Pro). */
eval('namespace Emsfb; class Form_Access { public static function providers() { return isset($GLOBALS["vt_acc"]) ? $GLOBALS["vt_acc"] : array("password" => 1, "age" => 1); } }');

use Emsfb\Unavailable_Features as U;

$email_form = array(array('type' => 'form', 'formName' => 'Contact'), vt_email('e1', 'otp'));
$sms_form = array(array('type' => 'form', 'formName' => 'Callback'), vt_mobile('m1'));
$acl_form = array(array('type' => 'form', 'formName' => 'Members', 'acc_lock' => 'acl'), array('id_' => 't1', 'type' => 'text', 'name' => 'Name'));
$plain_form = array(array('type' => 'form', 'formName' => 'Plain'), vt_email('e2', 'retype'));
$forms = array(
	11 => array('name' => 'Contact', 'rows' => $email_form),
	12 => array('name' => 'Callback', 'rows' => $sms_form),
	13 => array('name' => 'Members', 'rows' => $acl_form),
	14 => array('name' => 'Plain', 'rows' => $plain_form),
);
/* 0. The save warning names the plan (Verification only). */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free';
$w = Verification::form_warnings($email_form);
vt('save warning (Free): the e-mail code needs the Free Plus plan', isset($w[0]['m']) && stripos($w[0]['m'], 'does not send') === false && strpos($w[0]['m'], 'Free Plus') !== false, true);
$GLOBALS['vt_plan'] = 'free_plus';
$w = Verification::form_warnings($sms_form);
vt('save warning (Free Plus): the SMS code needs the Pro plan', isset($w[0]['m']) && strpos($w[0]['m'], 'WP SMS') === false && strpos($w[0]['m'], 'Pro plan') !== false, true);
$f = __DIR__ . '/../includes/class-Emsfb-unavailable-features.php';
vt('the owner-awareness class exists (includes/class-Emsfb-unavailable-features.php)', is_readable($f), true);
if (!is_readable($f)) vt_done();
require_once $f;

$codes = function ($issues) { return array_map(function ($i) { return $i['feature'] . ':' . $i['reason']; }, $issues); };

/* 1. Pro: nothing is missing (the add-on is on). */
vt_env(); vt_provider(); $GLOBALS['vt_acc'] = array('password' => 1, 'age' => 1, 'acl' => 1);
U::reset();
vt('Pro: the e-mail code form has no issue', U::form_issues($email_form), array());
vt('Pro: the SMS code form has no issue', U::form_issues($sms_form), array());
vt('Pro: the access list form has no issue', U::form_issues($acl_form), array());
vt('Pro: the scan finds nothing', U::scan($forms), array());
$GLOBALS['vt_admin'] = 1;
vt('Pro: no notice', U::notice_html(U::scan($forms)), '');
vt('Pro: no hint on the public page', U::hint_html(11, $email_form), '');
$w = Verification::form_warnings($email_form);
vt('Pro: the save has no warning for the e-mail code', $w, array());

/* 2. Free Plus (after Pro): the SMS code and the access list (the add-on is not loaded below Pro). */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free_plus'; $GLOBALS['vt_acc'] = array('password' => 1, 'age' => 1);
U::reset();
vt('Free Plus: the SMS code is unavailable because of the plan', $codes(U::form_issues($sms_form)), array('verify_sms:plan'));
vt('Free Plus: the e-mail code still works', U::form_issues($email_form), array());
vt('Free Plus: the access list is unavailable because of the plan', $codes(U::form_issues($acl_form)), array('access_list:plan'));
$w = Verification::form_warnings($sms_form);
vt('Free Plus: the save warning names the plan for SMS', isset($w[0]['m']) ? $w[0]['m'] : null, str_replace('%s', Verification::t('pro'), Verification::t('vrfSmsNeedsPlan')));
vt('Free Plus: the save warning does not send the owner to WP SMS', isset($w[0]['m']) && strpos($w[0]['m'], 'WP SMS') === false, true);
vt('Free Plus: the SMS warning text says Pro', strpos($w[0]['m'], 'Pro') !== false, true);

/* 3. Free (after Free Plus): the e-mail code too. */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free'; $GLOBALS['vt_acc'] = array('password' => 1, 'age' => 1);
U::reset();
vt('Free: the e-mail code is unavailable because of the plan', $codes(U::form_issues($email_form)), array('verify_email:plan'));
vt('Free: a "type it twice" field needs no plan', U::form_issues($plain_form), array());
$w = Verification::form_warnings($email_form);
vt('Free: the save warning names the plan for e-mail', isset($w[0]['m']) ? $w[0]['m'] : null, str_replace('%s', Verification::t('freePlus'), Verification::t('vrfEmailNeedsPlan')));
vt('Free: the save warning is not "this site does not send e-mails"', isset($w[0]['m']) && stripos($w[0]['m'], 'does not send') === false, true);
vt('Free: the e-mail warning text says Free Plus', strpos($w[0]['m'], 'Free Plus') !== false, true);
$GLOBALS['vt_email_off'] = 1;
vt('Free with e-mail off: the plan is still the cause (it comes first)', $codes(U::form_issues($email_form)), array('verify_email:plan'));
unset($GLOBALS['vt_email_off']);

$scan = U::scan($forms);
vt('Free: the scan groups the forms per feature and cause', array_map(function ($g) { return array($g['feature'], $g['reason'], array_keys($g['forms'])); }, $scan),
	array(array('verify_email', 'plan', array(11)), array('verify_sms', 'plan', array(12)), array('access_list', 'plan', array(13))));

/* 4. Pro with the Access List add-on off. */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'pro'; $GLOBALS['vt_acc'] = array('password' => 1, 'age' => 1);
U::reset();
vt('Pro, add-on off: the access list is unavailable because of the add-on', $codes(U::form_issues($acl_form)), array('access_list:addon'));

/* 5. The notice: forms with links, the cause, upgrade / add-ons links, dismissible; for administrators only. */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free'; $GLOBALS['vt_acc'] = array('password' => 1, 'age' => 1);
U::reset();
$scan = U::scan($forms);
$h = U::notice_html($scan);
vt('notice: is a dismissible warning', (bool) preg_match('/class="[^"]*notice notice-warning is-dismissible/', $h), true);
vt('notice: says how many forms visitors cannot send', strpos($h, '3') !== false, true);
vt('notice: links each form to the builder', substr_count($h, 'admin.php?page=Emsfb&amp;state=edit-form&amp;id=') === 3 || substr_count($h, 'page=Emsfb') >= 3, true);
vt('notice: names the forms', strpos($h, 'Contact') !== false && strpos($h, 'Callback') !== false && strpos($h, 'Members') !== false, true);
vt('notice: has an upgrade link', strpos($h, 'efb-unavail-upgrade') !== false, true);
vt('notice: has no unescaped form name', strpos($h, '<script>alert') === false, true);
$forms_x = $forms; $forms_x[11]['name'] = '<script>alert(1)</script>';
vt('notice: a form name is escaped', strpos(U::notice_html(U::scan($forms_x)), '<script>alert(1)') === false, true);
U::reset();
$GLOBALS['vt_acc'] = array('password' => 1, 'age' => 1); $GLOBALS['vt_plan'] = 'pro';
$hp = U::notice_html(U::scan(array(13 => $forms[13])));
vt('notice (add-on off): links to the add-ons page, not to an upgrade', strpos($hp, 'Emsfb_addon') !== false && strpos($hp, 'efb-unavail-addons') !== false, true);
$GLOBALS['vt_plan'] = 'free';
U::reset();

$many = array(); for ($i = 101; $i <= 112; $i++) $many[$i] = array('name' => 'Form ' . $i, 'rows' => $email_form);
$hm = U::notice_html(U::scan($many));
vt('notice: a long list shows the 10 newest forms and "+2"', array(substr_count($hm, 'data-form-id='), strpos($hm, 'data-form-id="112"') !== false, strpos($hm, 'data-form-id="101"') === false, strpos($hm, '>+2</a>') !== false), array(10, true, true, true));
vt('notice: feature and plan names are isolated in a translated sentence', strpos($hm, '<bdi>Free Plus</bdi>') !== false && strpos($hm, '<bdi>E-mail verification codes</bdi>') !== false, true);

$GLOBALS['vt_admin'] = 0;
ob_start(); U::render($forms); $out = ob_get_clean();
vt('notice: not shown to a user who cannot manage the site', $out, '');
$GLOBALS['vt_admin'] = 1;
ob_start(); U::render($forms); $out = ob_get_clean();
vt('notice: shown to an administrator', strpos($out, 'efbUnavailNotice') !== false, true);
$GLOBALS['vt_umeta']['efb_unavail_notice_dismissed'] = U::signature(U::scan($forms));
ob_start(); U::render($forms); $out = ob_get_clean();
vt('notice: dismissed for this set of forms', $out, '');
$more = $forms; $more[15] = array('name' => 'Another', 'rows' => $email_form);
U::reset();
ob_start(); U::render($more); $out = ob_get_clean();
vt('notice: comes back when another form starts using it', strpos($out, 'efbUnavailNotice') !== false, true);
unset($GLOBALS['vt_umeta']);

/* 6. The public page: the hint for an administrator only. */
$GLOBALS['vt_admin'] = 1;
$hint = U::hint_html(11, $email_form);
vt('public: an administrator sees the admin-only hint', strpos($hint, 'efb-unavail-admin') !== false, true);
vt('public: the hint names the feature (its mid-sentence name, QA round 3)', strpos($hint, U::t('unavFeatVerifyEmailIn')) !== false, true);
$GLOBALS['vt_admin'] = 0;
vt('public: a visitor sees nothing extra', U::hint_html(11, $email_form), '');

vt_done();
