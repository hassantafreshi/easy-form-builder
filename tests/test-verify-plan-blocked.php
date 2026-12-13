<?php
/**
 * QA g3 round 2 (owner decision: a verification code whose channel is not on the current plan always fails closed).
 *
 * A form with an SMS code (Pro) or an e-mail code (Free Plus) on a site whose plan is lower:
 *  - the server never stores the entry when the code would be asked: a filled field, an "always" field, and a field the
 *    plan does not draw at all (the mobile field on Free: the visitor cannot fill it, so the owner's check can never
 *    run). The answer is one kind sentence, vrfFormBlocked ("This form cannot be sent right now. Please contact the
 *    site owner."), at the field;
 *  - an e-mail code on a non-required field that is left empty is not asked (the visitor can send), as on a plan
 *    that has the channel;
 *  - Split::unrequire_absent() (276bd2b: a field the plan does not draw is not required) does not open the door: the
 *    verification gate still refuses the form;
 *  - a field hidden by conditional logic is not asked;
 *  - a channel that is on the plan but not set up (no SMS sender) keeps vrfUnavailable (not a plan matter);
 *  - "Send code" on a plan-blocked channel answers the same sentence;
 *  - the sentence is a phrase of the phrase system (translator comment) and reaches the page (public_keys).
 *
 * Run: php tests/test-verify-plan-blocked.php
 */
require __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification as V;

if (!class_exists('\\Emsfb\\Split')) require_once __DIR__ . '/../includes/class-Emsfb-split.php';

$blocked = 'This form cannot be sent right now. Please contact the site owner.';
vt('the sentence exists (Verification::TEXTS vrfFormBlocked)', isset(V::TEXTS['vrfFormBlocked']) ? V::TEXTS['vrfFormBlocked'] : null, $blocked);
vt('the page gets it (public_keys)', in_array('vrfFormBlocked', V::public_keys(), true), true);
$fn_src = file_get_contents(__DIR__ . '/../includes/functions.php');
vt('the phrase system has it, with a translator comment', (bool) preg_match('#/\* translators:[^\n]*\*/\s*\n\s*"vrfFormBlocked" => \$state && isset\(\$ac->text->vrfFormBlocked\)#', $fn_src), true);

$db = vt_env();
vt_provider(array('ir'));
$fid = 51;
$ctx = function ($fields, $items, $extra = array()) use ($fid) {
	return array_merge(array('fid' => $fid, 'sid' => 'sid-a', 'runtime_sid' => 'sid-a', 'fields' => $fields, 'items' => $items, 'ignored' => array(), 'tokens' => array(), 'email_confirms' => array()), $extra);
};
$res = function ($r) { return $r instanceof WP_Error ? array($r->get_error_code(), $r->get_error_data()['field_id'], $r->get_error_message()) : (is_array($r) ? 'ok' : $r); };
$name = array('id_' => 'txt1', 'type' => 'text', 'name' => 'Name');
$sms_form = array(array('type' => 'form'), $name, vt_mobile('mob1'));
$sms_req = array(array('type' => 'form'), $name, vt_mobile('mob1', array('required' => 1)));
$eml_form = array(array('type' => 'form'), $name, vt_email('eml1', 'otp'));
$only_name = array(array('id_' => 'txt1', 'value' => 'Sara'));

/* 1. Free: the mobile field is not drawn. */
$GLOBALS['vt_plan'] = 'free';
vt('Free: an SMS-code form whose mobile field is not drawn is refused (not stored unverified)', $res(V::validate_submission($ctx($sms_form, $only_name))), array('efb_verify_unavailable', 'mob1', $blocked));
$unreq = \Emsfb\Split::unrequire_absent($sms_req, false);
vt('Free: unrequire_absent() still drops the "required" of the undrawn mobile field (276bd2b)', empty($unreq[2]['required']), true);
vt('Free: … and the gate still refuses the form after it (verification fields are the exception)', $res(V::validate_submission($ctx($unreq, $only_name))), array('efb_verify_unavailable', 'mob1', $blocked));
vt('Free: a crafted request with a number for the undrawn field is refused too', $res(V::validate_submission($ctx($sms_form, array(array('id_' => 'mob1', 'value' => '+989121234567'))))), array('efb_verify_unavailable', 'mob1', $blocked));
vt('Free: the SMS field hidden by conditional logic is not asked', $res(V::validate_submission($ctx($sms_form, $only_name, array('ignored' => array('mob1'))))), 'ok');

/* 2. Free: the e-mail field is drawn; its code is not on the plan. */
vt('Free: an e-mail code, field filled → refused with the kind sentence', $res(V::validate_submission($ctx($eml_form, array(array('id_' => 'eml1', 'value' => 'sara@example.test'))))), array('efb_verify_unavailable', 'eml1', $blocked));
vt('Free: an e-mail code on a non-required field left empty is not asked (the visitor can send)', $res(V::validate_submission($ctx($eml_form, $only_name))), 'ok');
$eml_always = array(array('type' => 'form'), $name, vt_email('eml1', 'otp', array('email_otp_required_when' => 'always')));
vt('Free: an "always" e-mail code left empty → the kind sentence (not "Please verify")', $res(V::validate_submission($ctx($eml_always, $only_name))), array('efb_verify_unavailable', 'eml1', $blocked));
$eml_retype = array(array('type' => 'form'), $name, vt_email('eml1', 'retype'));
vt('Free: "type it twice" needs no plan and still passes', $res(V::validate_submission($ctx($eml_retype, array(array('id_' => 'eml1', 'value' => 'a@b.co')), array('email_confirms' => array('eml1' => 'a@b.co'))))), 'ok');

/* 3. Free Plus: the mobile field is drawn, SMS codes are Pro. */
$GLOBALS['vt_plan'] = 'free_plus';
vt('Free Plus: the SMS field filled → refused with the kind sentence', $res(V::validate_submission($ctx($sms_form, array(array('id_' => 'mob1', 'value' => '+989121234567'))))), array('efb_verify_unavailable', 'mob1', $blocked));
vt('Free Plus: the optional SMS field left empty is not asked (it is drawn: the visitor chose)', $res(V::validate_submission($ctx($sms_form, $only_name))), 'ok');

/* 4. Pro: a channel that is not set up is not a plan matter (unchanged sentence). */
$GLOBALS['vt_plan'] = 'pro';
$GLOBALS['efb_filters'] = array(); V::reset_cache();
$r = V::validate_submission($ctx($sms_form, array(array('id_' => 'mob1', 'value' => '+989121234567'))));
vt('Pro without an SMS sender: refused with vrfUnavailable (unchanged)', $res($r), array('efb_verify_unavailable', 'mob1', V::TEXTS['vrfUnavailable']));
vt('Pro without an SMS sender, field empty: not asked (unchanged)', $res(V::validate_submission($ctx($sms_form, $only_name))), 'ok');
vt_provider(array('ir'));

/* 5. "Send code" on a plan-blocked channel. */
$GLOBALS['vt_plan'] = 'free';
$f2 = vt_form(array($name, vt_email('eml1', 'otp')));
list($st, $d) = vt_send($f2, 'eml1', 'sara@example.test');
vt('Free: "Send code" for an e-mail code answers the same kind sentence', array($d['code'], $d['m']), array('efb_verify_unavailable', $blocked));
$GLOBALS['vt_plan'] = 'pro';
$GLOBALS['vt_email_off'] = 1; V::reset_cache();
list($st, $d) = vt_send($f2, 'eml1', 'sara@example.test');
vt('Pro with e-mail sending off: "Send code" keeps vrfUnavailable (not a plan matter)', array($d['code'], $d['m']), array('efb_verify_unavailable', V::TEXTS['vrfUnavailable']));
unset($GLOBALS['vt_email_off']);

vt_done();
