<?php
/**
 * QA round 7 C5 (G3-3, decision 22). Round 6 left four gaps:
 * - a Persian guest still read "…لطفاً با مدیر سایت تماس بگیرید" ("please contact the site administrator"), the older
 *   sentence used while the new one is not translated; a field the plan does not draw said the same in every language;
 * - the owner's "No PDF chosen yet." had no way to fix it and, on a right-to-left page, its full stop at the start;
 * - a PDF field stored as required (imported or edited JSON) with no PDF stopped every guest at Send, with the focus on
 *   the hidden box.
 * Now a visitor reads only the first, neutral sentence of the stock text, in their language (a text the owner wrote
 * stays whole); the owner line has dir=auto, says visitors do not see the field, and links to the field in the form
 * builder (which opens its settings); the browser never counts a PDF field as a required answer (the server already
 * did not).
 *
 * Run: php tests/test-unavailable-part-r7.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $info = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== '' ? ': ' . $info : '') . "\n";
	$failed++;
}
define('EFB_R7_EN', 'This field is currently unavailable. Please contact the site administrator.');
define('EFB_R7_FA', 'این فیلد در حال حاضر در دسترس نیست. لطفاً با مدیر سایت تماس بگیرید.');
function get_locale() { return isset($GLOBALS['efb_locale']) ? $GLOBALS['efb_locale'] : 'en_US'; }
// The site's translation: the stock sentence in Persian on a fa_IR site.
function __($s, $d = null) { return $s === EFB_R7_EN && get_locale() === 'fa_IR' ? EFB_R7_FA : $s; }
function current_user_can($c) { return !empty($GLOBALS['efb_caps'][$c]); }
function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; }
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
if (!function_exists('home_url')) { function home_url($p = '') { return 'https://site.example' . $p; } }
require __DIR__ . '/field-rules-render-lib.php';

function efb_r7_render($row, $tf, $pro = true) {
	$all = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'), json_decode(json_encode($row)));
	$fb = new \Emsfb\Formbuilder($all, $pro);
	$r = $fb->addNewElement_efb(2, $all[2]->id_, 7, array('tfnapca' => $tf, 'partNaVis' => 'This part of the form is not available right now.', 'thisFeatureAvailableFreePlusPro' => 'Free Plus', 'nothingSelected' => 'Nothing selected'), $pro);
	return is_array($r) ? (string) $r[0] : (string) $r;
}
$blanks = efb_fr_field('b1', 'blanks', array('elementId' => 'blanks', 'value' => 'I live in [[city]].', 'required' => '1'));
$sign = efb_fr_field('s1', 'esign', array('elementId' => 'esign', 'name' => 'Sign'));
$pdf = efb_fr_field('p1', 'pdfview', array('elementId' => 'pdfview', 'name' => 'Terms', 'src' => '', 'pdf_height' => '600', 'required' => '1'));

/* 1 a Persian guest, the new sentence not translated yet */
$GLOBALS['efb_caps'] = array();
$GLOBALS['efb_locale'] = 'fa_IR';
$g = efb_r7_render($blanks, EFB_R7_FA);
t('1 fa guest, add-on field: the neutral first sentence in Persian', strpos($g, 'این فیلد در حال حاضر در دسترس نیست.') !== false, $g);
t('1 fa guest, add-on field: nothing asks them to contact anyone (no "تماس")', strpos($g, 'تماس') === false && strpos($g, 'مدیر سایت') === false, $g);
$gl = efb_r7_render($sign, EFB_R7_FA, false);
t('1 fa guest, a field the plan does not draw: the same neutral sentence, no "تماس"', strpos($gl, 'در دسترس نیست') !== false && strpos($gl, 'تماس') === false, $gl);

/* 2 an English guest: a field the plan does not draw */
$GLOBALS['efb_locale'] = 'en_US';
$ge = efb_r7_render($sign, EFB_R7_EN, false);
t('2 en guest, plan note: "This field is currently unavailable." only', strpos($ge, 'This field is currently unavailable.') !== false && strpos($ge, 'contact the site administrator') === false, $ge);
$own = 'This field is closed today. Call 555-0100 to book instead.';
t('2 a sentence the owner wrote stays whole', strpos(efb_r7_render($sign, $own, false), $own) !== false);

/* 3 the PDF field without a PDF */
$gp = efb_r7_render($pdf, EFB_R7_EN);
t('3 guest: the PDF field stays hidden', strpos($gp, ' hidden>') !== false && strpos($gp, 'No PDF chosen yet.') === false, $gp);
$GLOBALS['efb_caps'] = array('edit_posts' => true, 'Emsfb' => true, 'manage_options' => true);
$op = efb_r7_render($pdf, EFB_R7_EN);
t('3 owner: the line keeps its own direction (dir="auto")', (bool) preg_match('/<p class="efb efb-pdf-none[^"]*"[^>]*dir="auto"/', $op), $op);
t('3 owner: says visitors do not see the field', strpos($op, 'Visitors do not see this field until a PDF is chosen.') !== false, $op);
t('3 owner: a link to this field in the form builder', strpos($op, 'admin.php?page=Emsfb&amp;state=edit-form&amp;id=7&amp;field=p1') !== false || strpos($op, 'admin.php?page=Emsfb&state=edit-form&id=7&field=p1') !== false, $op);
t('3 owner: the page is not cached with the owner line (DONOTCACHEPAGE)', defined('DONOTCACHEPAGE'));
$GLOBALS['efb_caps'] = array('edit_posts' => true);
$ed = efb_r7_render($pdf, EFB_R7_EN);
t('3 editor who cannot open the form builder: the line, no link', strpos($ed, 'No PDF chosen yet.') !== false && strpos($ed, 'state=edit-form') === false, $ed);

/* 4 the browser: a PDF field is never a required answer; the builder opens the linked field */
$core = file_get_contents(__DIR__ . '/../public/assets/js/core-efb.js');
$v = substr($core, strpos($core, 'async function fun_validation_efb_v4'), 6000);
t('4 Send: the required check skips a PDF field (no input to fill)', (bool) preg_match("/type\s*===\s*'pdfview'\)\s*continue/", $v));
$lf = file_get_contents(__DIR__ . '/../includes/admin/assets/js/list_form-efb.js');
t('4 builder: ?state=edit-form&field= opens that field\'s settings', strpos($lf, 'efb_open_field_when_ready_efb(') !== false && (bool) preg_match("/get\('field'\)/", substr($lf, strpos($lf, 'state=="edit-form"'), 600)));
$fn = file_get_contents(__DIR__ . '/../includes/functions.php');
t('4 the new phrases go through the phrase system with a translator comment', (bool) preg_match('/translators:[^\n]*\n\s*"pdfNoneVis"/', $fn) && strpos($fn, '"pdfPick"') !== false);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
