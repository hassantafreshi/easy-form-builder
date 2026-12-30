<?php
/**
 * Both screens that hold the builder load the reader of typed numbers and the inline checks (EFBInline): "Create"
 * (class-Emsfb-create.php) and the panel, where a stored form is opened for editing (class-Emsfb-panel.php). Without it a
 * form with a slider could not be drawn, or its numbers changed, after it was opened again.
 *
 * Run: php tests/test-builder-pages-same-scripts.php
 */
$root = dirname(__DIR__); $fail = 0; $pass = 0;
$js = (string) file_get_contents($root . '/includes/admin/assets/js/admin-efb.js');
if (strpos($js, 'EFBInline.') === false) { echo "[SKIP] the builder does not use EFBInline\n"; exit(0); }
foreach (array('create', 'panel') as $page) {
	$src = php_strip_whitespace($root . "/includes/admin/class-Emsfb-{$page}.php");
	$at = strpos($src, "'includes/admin/assets/js/admin-efb.js'"); $ok = $at !== false && preg_match('/efb_inline_enqueue\s*\(\s*true\s*\)/', $src) === 1;
	if ($ok) { $pass++; echo "[PASS] {$page}: loads EFBInline with the builder\n"; } else { $fail++; echo "[FAIL] {$page}: the builder is loaded without EFBInline\n"; }
}
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
