<?php
/**
 * The Visual Composer integration: the list of the site's forms (window.efbVcForms) and the editor's placeholder (a
 * form's name and id) are for people who edit pages. A visitor or a subscriber gets the page as published, whatever the
 * address holds; an editor in Visual Composer still gets both.
 *
 * Run: php tests/test-visual-composer-form-list.php   (no WordPress)
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['efb_vc'] = array('caps' => array(), 'admin' => false, 'hooks' => array());
function __($s) { return $s; }
function add_action($h, $cb) { $GLOBALS['efb_vc']['hooks'][$h][] = $cb; }
function add_filter($h, $cb) {}
function add_shortcode($t, $cb) {}
function is_admin() { return $GLOBALS['efb_vc']['admin']; }
function current_user_can($c) { return in_array($c, $GLOBALS['efb_vc']['caps'], true); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array) $a, $d)); }
function do_shortcode($s) { return 'SHORTCODE ' . $s; }
class WP_Widget {}
class Emsfb_Widgets_Helper {
	public static function get_all_forms($tracking = true) { return array(array('id' => 5, 'name' => 'Private name'), array('id' => 6, 'name' => 'A <!--<script> name')); }
}
require dirname(__DIR__) . '/includes/page-builders/visual-composer/class-Emsfb-visual-composer.php';
$vc = Emsfb_Visual_Composer_Integration::get_instance();

$passed = 0; $failed = 0;
function t($name, $ok, $info = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== '' ? ': ' . $info : '') . "\n"; $failed++;
}
/** What a page prints for these capabilities: the footer hooks of the integration. */
function efb_vc_footer(array $caps, $admin, array $get) {
	$GLOBALS['efb_vc']['caps'] = $caps; $GLOBALS['efb_vc']['admin'] = $admin; $_GET = $get; $_REQUEST = $get;
	ob_start();
	foreach ($GLOBALS['efb_vc']['hooks'][$admin ? 'admin_footer' : 'wp_footer'] ?? array() as $cb) $cb();
	return ob_get_clean();
}
$ed = array('vcv-action' => 'frontend');
t('a visitor gets no list, with or without the editor\'s address', efb_vc_footer(array(), false, array()) === '' && efb_vc_footer(array(), false, $ed) === '', efb_vc_footer(array(), false, $ed));
t('nor does a subscriber, on the site or on the profile screen', efb_vc_footer(array('read'), false, $ed) === '' && efb_vc_footer(array('read'), true, array()) === '');
$h = efb_vc_footer(array('read', 'edit_posts'), true, array());
t('an author in the admin area gets the list', strpos($h, 'window.efbVcForms') !== false && strpos($h, 'Private name') !== false, $h);
$h = efb_vc_footer(array('read', 'edit_posts'), false, $ed);
t('and so in the editor\'s own page', strpos($h, 'Private name') !== false);
t('somebody who edits pages only, too', strpos(efb_vc_footer(array('read', 'edit_pages'), false, $ed), 'Private name') !== false);
t('an author on an ordinary page: no list', efb_vc_footer(array('read', 'edit_posts'), false, array()) === '');
t('a form\'s name cannot open a script or a comment inside the script', substr_count($h, '<script') === 1 && strpos($h, '<!--') === false, $h);

$out = function (array $caps, array $get) use ($vc) {
	$GLOBALS['efb_vc']['caps'] = $caps; $GLOBALS['efb_vc']['admin'] = false; $_GET = $get; $_REQUEST = $get;
	return $vc->render_shortcode(array('form_id' => '5'));
};
t('a visitor sees the form itself, never the editor\'s placeholder with its name', $out(array(), $ed) === 'SHORTCODE [EMS_Form_Builder id="5"]' && $out(array(), array()) === 'SHORTCODE [EMS_Form_Builder id="5"]', $out(array(), $ed));
t('an author in the editor sees the placeholder with the name', strpos($out(array('edit_posts'), $ed), 'Private name') !== false);
t('an author on the published page sees the form', $out(array('edit_posts'), array()) === 'SHORTCODE [EMS_Form_Builder id="5"]');

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
