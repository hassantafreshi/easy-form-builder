<?php
/**
 * QA2-015: the answers of a notification e-mail (email_get_content_efb), with the real snippets of
 * includes/class-Emsfb-public.php: a multiselect answer has no trailing comma ("M1, M2"), a terms answer's
 * [text](link) is a link (it was raw markdown), and the choices of one checkbox field are one row ("C1, C3"), not a
 * row each. Hostile values stay escaped.
 *
 * Run: php tests/test-qa2-email.php
 */
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
$start = strpos($src, "if (isset(\$c['value']) && is_string(\$c['value'])) {", strpos($src, 'function email_get_content_efb'));
$end = strpos($src, "if (isset(\$c['qty']))", $start);
preg_match('/\t(?:public |private |protected )?(?:static )?function email_escape_leaf_efb\(.*?\n\t}\n/s', $src, $m);
$ms = strpos($src, '$cb_at_efb = array();', strpos($src, 'function email_get_content_efb'));
$me = $ms === false ? false : strpos($src, '$content = $cb_out_efb;', $ms);
$merge = 'public static function email_merge_choices_efb($content) { ' . ($ms !== false && $me !== false ? substr($src, $ms, $me - $ms) . ' return $cb_out_efb;' : 'return $content;') . ' }';
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
require_once __DIR__ . '/../includes/class-Emsfb-notify-queue.php';
preg_match('/\t(?:public |private |protected )?function replaceContentMessageEfb\(.*?\n\t}\n/s', $src, $m2);
eval('class Qa2EmailFixture {' . $m[0] . $m2[0] . $merge . ' public function row($c, $form = null) { $q = ""; ' . substr($src, $start, $end - $start) . ' return $q; } }');
$pass = 0; $fail = 0;
function et($label, $cond, $detail = '') { global $pass, $fail; if ($cond) { $pass++; echo "[PASS] $label\n"; } else { $fail++; echo "[FAIL] $label\n      $detail\n"; } }
$fx = new Qa2EmailFixture();
$o = $fx->row(array('value' => 'M1@efb!M2@efb!'));
et('a multiselect answer reads "M1, M2" (no trailing comma)', $o === '<b>M1, M2</b>', $o);
$o = $fx->row(array('type' => 'trmCheckbox', 'value' => 'I agree to [the terms](https://site.test/privacy/)'));
et('a terms answer\'s [text](link) is a link', $o === '<b>I agree to <a href="https://site.test/privacy/">the terms</a></b>', $o);
foreach (array('checkbox', 'radio', 'select', 'multiselect', 'payRadio', 'chlCheckBox', 'imgRadio') as $ty) $ln[$ty] = strpos($fx->row(array('type' => $ty, 'value' => '[A](https://site.test/a)')), '<a href="https://site.test/a">A</a>') !== false;
et('… and so is the link in an option of each choice field', !in_array(false, $ln, true), json_encode($ln));
foreach (array('text', 'textarea', 'email', 'hiddenField', 'url', 'payMultiselect', '') as $ty) $tx[$ty] = $fx->row(array('type' => $ty, 'value' => 'see [the terms](https://site.test/a)')) === '<b>see [the terms](https://site.test/a)</b>';
et('a typed answer is shown as it was typed', !in_array(false, $tx, true), json_encode($tx));
$fm = array(array('type' => 'form', 'note' => '[H](https://site.test/h)'), array('type' => 'yesNo', 'button_1_text' => 'Yes, see [the "terms"](https://site.test/t?a=1&b=2)'), array('type' => 'option', 'value' => 'Plan [A@efb@dq#](https://site.test/a)'), array('type' => 'option', 'value' => 'Land [B](https://site.test/b)'));
$own = array($fx->row(array('type' => 'yesNo', 'value' => 'Yes, see [the "terms"](https://site.test/t?a=1&b=2)'), $fm), $fx->row(array('type' => 'payMultiselect', 'value' => 'Plan [A"](https://site.test/a)@efb!Land [B](https://site.test/b)@efb!'), $fm), $fx->row(array('type' => 'conturyList', 'value' => 'Land [B](https://site.test/b)'), $fm));
et('a yes/no, priced list or country answer draws the links of the form\'s own rows', $own === array('<b>Yes, see <a href="https://site.test/t?a=1&amp;b=2">the &quot;terms&quot;</a></b>', '<b>Plan <a href="https://site.test/a">A&quot;</a>, Land <a href="https://site.test/b">B</a></b>', '<b>Land <a href="https://site.test/b">B</a></b>'), json_encode($own));
foreach (array('yesNo', 'payMultiselect', 'conturyList', 'text') as $ty) foreach (array('[x](https://other.test/a)', '[x](https://site.test/a)', '[B](https://other.test/b)', '[x [B](https://site.test/b)', '[H](https://site.test/h)') as $v) $nt[$ty . $v] = strpos($fx->row(array('type' => $ty, 'value' => $v), $fm), '<a ') === false;
et('… and no other link', !in_array(false, $nt, true), json_encode($nt));
$ps = array(substr_count($src, "email_get_content_efb(\$valobj ,\$check, \$formObj[0]['currency'] ?? '', \$formObj)"), substr_count($src, "email_get_content_efb(\$validated_items, \$track_code, '', \$form_fields_array)"), substr_count($src, 'email_get_content_efb($rpt_list_efb, $track, $currency, $form)'), substr_count($src, '$this->email_get_content_efb('));
et('… and every e-mail knows the form', $ps === array(2, 1, 1, 4), json_encode($ps));
$o = $fx->row(array('type' => 'checkbox', 'value' => '[x](javascript:alert(1)) <b>'));
et('… only http(s) links; markup stays escaped', strpos($o, '<a ') === false && strpos($o, '&lt;b&gt;') !== false, $o);
$r = Qa2EmailFixture::email_merge_choices_efb(array(array('id_' => 'n', 'type' => 'text', 'value' => 'A'), array('id_' => 'c', 'type' => 'checkbox', 'value' => 'C1'), array('id_' => 'c', 'type' => 'checkbox', 'value' => 'C3'), array('id_' => 'd', 'type' => 'checkbox', 'value' => 'D1')));
et('the choices of one checkbox field are one row ("C1, C3"); other fields keep theirs', count($r) === 3 && $fx->row($r[1]) === '<b>C1, C3</b>' && $r[2]['value'] === 'D1', json_encode($r));
// QA2-018: the direction of a designed template ("auto", or none) follows the e-mail's language; a fixed one is kept.
$hs = file_get_contents(__DIR__ . '/../includes/class-email-handler.php');
$GLOBALS['qa2_rtl'] = true;
function is_rtl() { return $GLOBALS['qa2_rtl']; }
$line = preg_match('/^\s*\$direction\s*=\s*isset\(\$gs\[\'direction\'\]\).*;$/m', $hs, $dm) ? $dm[0] : (preg_match('/^\s*\$direction\s*= \$gs\[\'direction\'\].*;$/m', $hs, $dm) ? $dm[0] : '$direction = "?";');
// g1-B (round 2): the rule moved into template_direction_efb() (shared by the message and the submitted-fields block).
if ($line === '$direction = "?";' && preg_match('/function template_direction_efb\(\$gs\) \{.*?\n\s*(return isset\(\$gs\[\'direction\'\]\).*?;)\n/s', $hs, $dm)) $line = '$direction = ' . substr($dm[1], 7);
$dir = function ($gs) use ($line) { eval($line); return $direction; };
// QA g1-5: a fixed "ltr" stays only when the owner picked it in the designer of this version (dirSet); an older stored
// "ltr" (the old default) follows the e-mail's language too.
et('QA2-018: a template saved as "auto" (or without a direction) is right to left in a Persian / Arabic e-mail; a fixed "ltr" stays', array($dir(array('direction' => 'auto')), $dir(array()), $dir(array('direction' => 'ltr', 'dirSet' => 1)), $dir(array('direction' => 'ltr'))) === array('rtl', 'rtl', 'ltr', 'rtl'), $line);
et('QA2-018: the confirmation code is isolated (<bdi dir="ltr">) in every e-mail kind', preg_match_all('/\$lang\["trackingCode"\] \. ".*$/m', $hs, $bd) >= 4 && !preg_grep('/"<bdi dir=\'ltr\'>" \. \$track_id \. "<\/bdi>"/', $bd[0], PREG_GREP_INVERT));
$bs = file_get_contents(__DIR__ . '/../includes/admin/assets/js/email-template-builder-efb.js');
et('QA2-018: the designer saves "auto" by default and offers "Automatic (site language)"', substr_count($bs, "direction: 'auto'") === 2 && strpos($bs, '<option value="auto"') !== false);

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
