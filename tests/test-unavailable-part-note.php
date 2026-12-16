<?php
/**
 * QA round 6 G3-3 (decision 22): a field that needs an add-on the site does not have showed every visitor a red
 * bg-danger box saying "This field is currently unavailable. Please contact the site administrator.", and a PDF
 * field with no PDF chosen printed the owner's sentence "No PDF chosen yet." to everyone.
 *
 * Now a visitor reads a calm, neutral note that asks nothing of them ("This part of the form is not available right
 * now.", muted, role=note, dir=auto, no red), and a PDF field with no PDF is not drawn for visitors (an empty hidden
 * box keeps the field's id). Whoever can install add-ons (manage_options) still reads "Needs the … add-on" with the
 * Install link, and that page is marked DONOTCACHEPAGE so a page cache never keeps the owner's note; whoever can edit
 * (edit_posts) still reads "No PDF chosen yet.".
 *
 * Run: php tests/test-unavailable-part-note.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $info = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== '' ? ': ' . $info : '') . "\n";
	$failed++;
}
function get_locale() { return isset($GLOBALS['efb_locale']) ? $GLOBALS['efb_locale'] : 'en_US'; }
$GLOBALS['efb_caps'] = array();
function current_user_can($c) { return !empty($GLOBALS['efb_caps'][$c]); }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; } }
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
if (!function_exists('home_url')) { function home_url($p = '') { return 'https://site.example' . $p; } }
if (!function_exists('__')) { function __($s, $d = null) { return $s; } }
require __DIR__ . '/field-rules-render-lib.php';

function efb_g33_render($row) {
	$all = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'), json_decode(json_encode($row)));
	$fb = new \Emsfb\Formbuilder($all, true);
	$r = $fb->addNewElement_efb(2, $all[2]->id_, 7, array('tfnapca' => isset($GLOBALS['efb_tx_fa']) ? $GLOBALS['efb_tx_fa'] : 'This field is currently unavailable. Please contact the site administrator.', 'partNaVis' => 'This part of the form is not available right now.', 'nothingSelected' => 'Nothing selected'), true);
	return is_array($r) ? (string) $r[0] : (string) $r;
}
$blanks = efb_fr_field('b1', 'blanks', array('elementId' => 'blanks', 'value' => 'I live in [[city]].', 'required' => '1'));
$pdf = efb_fr_field('p1', 'pdfview', array('elementId' => 'pdfview', 'name' => 'Terms', 'src' => '', 'pdf_height' => '600'));

/* 1 a visitor (no capability) */
$GLOBALS['efb_caps'] = array();
$g = efb_g33_render($blanks);
t('1 visitor: the add-on field shows "This part of the form is not available right now."', strpos($g, 'This part of the form is not available right now.') !== false, $g);
t('1 visitor: nothing asks them to contact the administrator, no add-on name, no link', strpos($g, 'contact the site administrator') === false && strpos($g, 'Needs the') === false && strpos($g, '<a ') === false, $g);
t('1 visitor: a calm note, not a red alert (efb-plan-note, role=note, dir=auto, no bg-danger / text-white)', strpos($g, 'efb-plan-note') !== false && strpos($g, 'role="note"') !== false && strpos($g, 'dir="auto"') !== false && strpos($g, 'bg-danger') === false && strpos($g, 'text-white') === false, $g);
t('1 visitor: not marked as the owner\'s note, the page may be cached', strpos($g, 'data-efb-owner') === false && !defined('DONOTCACHEPAGE'));
$gp = efb_g33_render($pdf);
t('1 visitor: a PDF field without a PDF is not drawn (an empty hidden box keeps its id)', strpos($gp, 'No PDF chosen yet.') === false && strpos($gp, 'id="p1-f"') !== false && strpos($gp, ' hidden>') !== false && strpos($gp, 'Terms') === false, $gp);
t('1 visitor: the PDF box holds no input and nothing required', strpos($gp, '<input') === false && strpos($gp, 'required') === false, $gp);

$GLOBALS['efb_locale'] = 'fa_IR';
$GLOBALS['efb_tx_fa'] = 'این فیلد در حال حاضر در دسترس نیست. لطفاً با مدیر سایت تماس بگیرید.';
$gf = efb_g33_render($blanks);
t('1 visitor, a Persian site where the new sentence is not translated yet: the older sentence in Persian, still a calm note', strpos($gf, $GLOBALS['efb_tx_fa']) !== false && strpos($gf, 'efb-plan-note') !== false && strpos($gf, 'bg-danger') === false, $gf);
unset($GLOBALS['efb_tx_fa']);
$GLOBALS['efb_locale'] = 'ar';
t('1 visitor, an Arabic site where neither sentence is translated: the new neutral sentence', strpos(efb_g33_render($blanks), 'not available right now') !== false);
$GLOBALS['efb_locale'] = 'en_US';

/* 2 an editor (edit_posts, not manage_options) */
$GLOBALS['efb_caps'] = array('edit_posts' => true);
$ep = efb_g33_render($pdf);
t('2 editor: the PDF field says "No PDF chosen yet."', strpos($ep, 'No PDF chosen yet.') !== false && strpos($ep, ' hidden>') === false, $ep);
t('2 editor: the add-on field still reads the visitor note (installing add-ons needs manage_options)', strpos(efb_g33_render($blanks), 'not available right now') !== false);

/* 3 the site owner (manage_options) */
$GLOBALS['efb_caps'] = array('edit_posts' => true, 'manage_options' => true);
$o = efb_g33_render($blanks);
t('3 owner: "Needs the … add-on" with the Install link to the add-ons page', strpos($o, 'Needs the') !== false && strpos($o, 'admin.php?page=Emsfb_addon') !== false, $o);
t('3 owner: the same calm note style, the link readable (no text-white on grey)', strpos($o, 'efb-plan-note') !== false && strpos($o, 'bg-danger') === false && strpos($o, 'text-white') === false, $o);
t('3 owner: marked data-efb-owner and the page is never cached (DONOTCACHEPAGE)', strpos($o, 'data-efb-owner="1"') !== false && defined('DONOTCACHEPAGE') && DONOTCACHEPAGE === true, $o);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
