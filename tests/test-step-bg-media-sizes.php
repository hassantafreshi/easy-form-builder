<?php
/**
 * QA round 6 G4-1: wp.media leaves medium_large out of an attachment's JSON (WordPress keeps only the sizes of
 * image_size_names_choose), so the builder's phone picture was always the 300 px "medium" file. The plugin's
 * screens add sizes.medium_large (url, width, height from the attachment meta) when the file is on disk.
 * Other screens, a missing file and an attachment that already has it are left as they are.
 *
 * Run: php tests/test-step-bg-media-sizes.php
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['efb_t_filters'] = array();
$GLOBALS['efb_t_ref'] = '';
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['efb_t_filters'][$h][] = $cb; return true; }
function add_action() { return true; }
function is_admin() { return true; }
function wp_get_referer() { return $GLOBALS['efb_t_ref']; }
function get_attached_file($id) { return $GLOBALS['efb_t_dir'] . '/p.jpg'; }
function apply_filters($h, $v) { return $v; }
function __($s, $d = null) { return $s; }
require __DIR__ . '/../includes/step-bg-functions-efb.php';

$passed = 0; $failed = 0;
function t($name, $ok, $info = '') { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($info !== '' ? ": {$info}" : '') . "\n"; $failed++; } }

$dir = sys_get_temp_dir() . '/efb-sbg-sizes-' . getmypid();
@mkdir($dir);
$GLOBALS['efb_t_dir'] = $dir;
touch($dir . '/p.jpg'); touch($dir . '/p-768x480.jpg');
$cbs = isset($GLOBALS['efb_t_filters']['wp_prepare_attachment_for_js']) ? $GLOBALS['efb_t_filters']['wp_prepare_attachment_for_js'] : array();
t('a wp_prepare_attachment_for_js filter is registered in wp-admin', count($cbs) === 1);
$run = function ($resp, $meta) use ($cbs) { foreach ($cbs as $cb) $resp = call_user_func($cb, $resp, (object) array('ID' => 7), $meta); return $resp; };
$U = 'http://127.0.0.1/wp-content/uploads/2026/12/';
$resp = array('url' => $U . 'p.jpg', 'sizes' => array(
	'medium' => array('url' => $U . 'p-300x188.jpg', 'width' => 300, 'height' => 188, 'orientation' => 'landscape'),
	'large'  => array('url' => $U . 'p-1024x640.jpg', 'width' => 1024, 'height' => 640, 'orientation' => 'landscape'),
	'full'   => array('url' => $U . 'p.jpg', 'width' => 2400, 'height' => 1500, 'orientation' => 'landscape'),
));
$meta = array('width' => 2400, 'height' => 1500, 'file' => '2026/12/p.jpg', 'sizes' => array(
	'medium_large' => array('file' => 'p-768x480.jpg', 'width' => 768, 'height' => 480, 'mime-type' => 'image/jpeg'),
));
if ($cbs) {
	$GLOBALS['efb_t_ref'] = 'http://127.0.0.1/wp-admin/admin.php?page=Emsfb_create';
	$r = $run($resp, $meta);
	t('the builder (page=Emsfb_create): sizes.medium_large added', isset($r['sizes']['medium_large']));
	t('its url is next to the other sizes', isset($r['sizes']['medium_large']['url']) && $r['sizes']['medium_large']['url'] === $U . 'p-768x480.jpg', json_encode($r['sizes']['medium_large'] ?? null));
	t('its width and height come from the meta', ($r['sizes']['medium_large']['width'] ?? 0) === 768 && ($r['sizes']['medium_large']['height'] ?? 0) === 480);
	t('the other sizes are unchanged', $r['sizes']['medium'] === $resp['sizes']['medium'] && $r['sizes']['large'] === $resp['sizes']['large']);
	$GLOBALS['efb_t_ref'] = 'http://127.0.0.1/wp-admin/admin.php?page=Emsfb&state=edit';
	t('the forms list (edit in place, page=Emsfb) gets it too', isset($run($resp, $meta)['sizes']['medium_large']));
	$GLOBALS['efb_t_ref'] = 'http://127.0.0.1/wp-admin/upload.php';
	t('another screen (Media Library): unchanged', $run($resp, $meta) === $resp);
	$GLOBALS['efb_t_ref'] = 'http://127.0.0.1/wp-admin/admin.php?page=Emsfb_create';
	unlink($dir . '/p-768x480.jpg');
	t('the 768 px file is gone from disk: unchanged', $run($resp, $meta) === $resp);
	t('no medium_large in the meta (a small picture): unchanged', $run($resp, array('sizes' => array())) === $resp);
	$has = $resp; $has['sizes']['medium_large'] = array('url' => 'x', 'width' => 1, 'height' => 1);
	t('already there: unchanged', $run($has, $meta) === $has);
	t('no sizes (a PDF): unchanged', $run(array('url' => 'x.pdf'), $meta) === array('url' => 'x.pdf'));
}
@unlink($dir . '/p.jpg'); @rmdir($dir);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
