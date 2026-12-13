<?php
/**
 * QA fix g1 (bug 6): a builder save whose form structure cannot be decoded (a tampered request: a text value with a bare
 * double quote) was stored as the string "null" with "The form is successfully built", and the public page then died
 * with count(): null in class-Emsfb-public.php ("There has been a critical error").
 *  - a new form (add_form_structure) and an existing one (save_existing_form_efb, also form.update of the package)
 *    refuse such a save with a clear message and write nothing (code form_structure_invalid);
 *  - the shortcode of a form whose stored structure is empty or unreadable shows "This form is not available right now"
 *    to visitors and a hint to the plugin's admins (Form_Status::unreadable_note()), never a fatal error;
 *  - class-Emsfb-public.php stays under 1,000,000 bytes.
 *
 * Run: php tests/test-form-structure-unreadable.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' — ' . substr(is_string($d) ? $d : json_encode($d), 0, 400) : '') . "\n"; } }
$GLOBALS['ADMIN'] = false;
function __($s, $d = '') { return $s; }
function esc_html__($s, $d = '') { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function admin_url($p = '') { return 'http://site.test/wp-admin/' . $p; }
function current_user_can($c) { return $GLOBALS['ADMIN']; }

$create = (string) file_get_contents("$root/includes/admin/class-Emsfb-create.php");
$s = strpos($create, 'public function add_form_structure()');
$fn = substr($create, $s, 4000);
$pDecode = strpos($fn, '$valp = json_decode($valp,true);');
$pGuard = strpos($fn, "'code' => 'form_structure_invalid'");
$pSan = strpos($fn, '$valp = $efbFunction->sanitize_obj_msg_efb($valp);');
t('a new form whose structure cannot be read is refused before anything else (no "null" form)', $pDecode !== false && $pGuard !== false && $pDecode < $pGuard && $pGuard < $pSan);

$adm = (string) file_get_contents("$root/includes/admin/class-Emsfb-admin.php");
$s = strpos($adm, 'public function save_existing_form_efb(');
$fn = substr($adm, $s, 3000);
t('an existing form is never overwritten with an unreadable structure (builder save and form.update)', strpos($fn, "'code' => 'form_structure_invalid'") !== false && strpos($fn, "'code' => 'form_structure_invalid'") < strpos($fn, '$settings = get_setting_Emsfb('));

require "$root/includes/class-Emsfb-form-status.php";
$has = method_exists('\Emsfb\Form_Status', 'unreadable_note');
$v = $has ? \Emsfb\Form_Status::unreadable_note(7) : '';
t('a visitor sees a plain "not available right now" (no admin hint, no link)', $has && strpos($v, 'This form is not available right now.') !== false && strpos($v, 'wp-admin') === false && strpos($v, 'dir="auto"') !== false, $v);
$GLOBALS['ADMIN'] = true;
$a = $has ? \Emsfb\Form_Status::unreadable_note(7) : '';
t('the plugin\'s admin also sees why and where to fix it', $has && strpos($a, 'This form is not available right now.') !== false && strpos($a, 'admin.php?page=Emsfb') !== false, $a);

$pub = (string) file_get_contents("$root/includes/class-Emsfb-public.php");
t('the shortcode checks the decoded structure before it is used (no count(): null)', preg_match('/\$valj_efb = json_decode\(\$fs, false, 512, JSON_UNESCAPED_UNICODE\);\s*if\s*\(!is_array\(\$valj_efb\)\|\|!isset\(\$valj_efb\[0\]\)\)return/', $pub) === 1);
t('class-Emsfb-public.php stays under 1,000,000 bytes', strlen($pub) < 1000000, strlen($pub));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
