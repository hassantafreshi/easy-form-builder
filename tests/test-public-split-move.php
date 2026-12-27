<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * QA round 6 (G0-1): room in includes/class-Emsfb-public.php (the size test keeps it under 1,000,000 bytes) by a pure
 * move of two parts into traits that _Public uses, loaded the way the Legacy_Gateway_Shim trait is (trait_exists guard
 * + require_once above the class):
 *   - cache_cleaner_Efb() → includes/public/cache-cleaner-trait-efb.php (\Emsfb\Public_Cache_Cleaner);
 *   - bootstrap_style_efb() and bootstrap_style_efb_() (no caller in core or the add-ons) →
 *     includes/public/bootstrap-styles-trait-efb.php (\Emsfb\Public_Bootstrap_Styles).
 * Checks: the bodies are byte for byte the ones of origin/dev4 c4bbf87e (sha-256), public.php no longer holds them and
 * loads and uses both traits, name / signature / visibility / static cache are unchanged, the cleaner still answers
 * (page 0 → false; nothing detected → false; a detected cache plugin is purged), and public.php has at least 30 KB free.
 *
 * Run: php tests/test-public-split-move.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_URL', 'https://example.test/wp-content/plugins/easy-form-builder/');
define('EMSFB_PLUGIN_VERSION', '4.4.0');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
$root = dirname(__DIR__);
$pubf = $root . '/includes/class-Emsfb-public.php';
$pub = (string) file_get_contents($pubf);
$moved = array(
	// trait => array(file, array(method => sha-256 of its text at c4bbf87e, "\tpublic function ..." to "\t}\n"))
	// 4.4.0: without the Autoptimize rule it added while purging (Request_Health gives the optimizers the whole list).
	'Public_Cache_Cleaner' => array('includes/public/cache-cleaner-trait-efb.php', array(
		'cache_cleaner_Efb' => '1a3c5053402a3f4000a539de0c7ee8b5c7367cb3aa2e0e57ad2312fcd0d91e31')),
	// QA round 8 (size): the two bootstrap blocks (273 KB of inline CSS) had no caller since v3.6.11 (2023), in core or
	// the add-ons; they now return a link to the same shipped stylesheet instead of the inline copy.
	'Public_Bootstrap_Styles' => array('includes/public/bootstrap-styles-trait-efb.php', array()),
);
$class_at = strpos($pub, "\nclass _Public {");
foreach ($moved as $trait => $m) {
	list($file, $hashes) = $m;
	$src = is_readable("$root/$file") ? (string) file_get_contents("$root/$file") : '';
	t("$file exists", $src !== '', true);
	foreach ($hashes as $names => $sha) {
		$names = explode('+', $names);
		$from = strpos($src, "\tpublic function {$names[0]}(");
		// the block ends with the last listed method
		$last = $from === false ? false : strpos($src, "\tpublic function " . end($names) . '(', $from);
		$to = $last === false ? false : strpos($src, "\n\t}\n", $last);
		$body = ($from === false || $to === false) ? '' : substr($src, $from, $to + 4 - $from);
		t(implode('() + ', $names) . '(): moved verbatim (sha-256 of the text at c4bbf87e)', hash('sha256', $body), $sha);
		foreach ($names as $n) t("$n() is no longer declared in class-Emsfb-public.php", strpos($pub, "function $n("), false);
	}
	$req = "if (!trait_exists('\\\\Emsfb\\\\$trait', false)) require_once __DIR__ . '/" . substr($file, strlen('includes/')) . "';";
	$at = strpos($pub, $req);
	t("class-Emsfb-public.php loads $file like the Legacy_Gateway_Shim trait (guard + require_once, above the class)", $at !== false && $class_at !== false && $at < $class_at, true);
	$use = strpos($pub, "\tuse \\Emsfb\\$trait;\n");
	t("_Public uses \\Emsfb\\$trait", $use !== false && $use > $class_at && $use < strpos($pub, "\n\tconst PASSWORD_MASK_EFB"), true);
	t("$file: namespace Emsfb, ABSPATH guard, trait $trait", preg_match("/^<\\?php\n.*\nnamespace Emsfb;\n.*defined\\('ABSPATH'\\).*\ntrait $trait \\{\n/s", $src), 1);
}

/* the traits behave as the members of _Public did: minimal WordPress stubs, a class that uses both traits */
$GLOBALS['efb_actions'] = array();
function get_post_type($id) { return 'page'; }
function get_permalink($id) { return 'https://example.test/?p=' . (int) $id; }
function get_post($id) { return (object) array('ID' => (int) $id); }
function do_action($h) { $GLOBALS['efb_actions'][] = func_get_args(); }
function has_action($h) { return false; }
function wp_enqueue_style($h, $src = '', $d = array(), $v = false) { $GLOBALS['efb_styles'][] = $src; }
function add_filter($h, $cb) { return true; }
function add_action($h, $cb) { return true; }
function get_option($k, $d = false) { return $d; }
function apply_filters($h, $v) { return $v; }
foreach ($moved as $trait => $m) if (is_readable("$root/{$m[0]}")) require_once "$root/{$m[0]}";
if (!trait_exists('\\Emsfb\\Public_Cache_Cleaner', false) || !trait_exists('\\Emsfb\\Public_Bootstrap_Styles', false)) {
	t('both traits are defined', false, true);
	echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
	exit(1);
}
class EfbSplitMovePublic { use \Emsfb\Public_Cache_Cleaner; use \Emsfb\Public_Bootstrap_Styles; }
$o = new EfbSplitMovePublic();
$r = new ReflectionMethod('EfbSplitMovePublic', 'cache_cleaner_Efb');
$ps = $r->getParameters();
t('cache_cleaner_Efb: public, not static, ($page_id, $plugins = null)', array($r->isPublic(), $r->isStatic(), count($ps), $ps[0]->getName(), $ps[1]->getName(), $ps[1]->isDefaultValueAvailable() ? $ps[1]->getDefaultValue() : 'none'), array(true, false, 2, 'page_id', 'plugins', null));
t('cache_cleaner_Efb keeps its static handler cache', array_keys($r->getStaticVariables()), array('cache_handlers'));
t('cache_cleaner_Efb(0) → false (no page)', $o->cache_cleaner_Efb(0), false);
t("cache_cleaner_Efb('x') → false", $o->cache_cleaner_Efb('x'), false);
t('cache_cleaner_Efb(7) with no cache plugin detected → false, nothing purged', array($o->cache_cleaner_Efb(7), $GLOBALS['efb_actions']), array(false, array()));
// As before the move: a slug no handler knows, and a handler whose purge returns nothing, both answer null.
t('cache_cleaner_Efb(7) with an unknown cache slug → null, nothing purged', array($o->cache_cleaner_Efb(7, '[{"slug":"no-such-cache"}]'), $GLOBALS['efb_actions']), array(null, array()));
define('LSCWP_V', '1');
t('cache_cleaner_Efb(7) with LiteSpeed Cache → page 7 purged (litespeed_purge_post), null as before', array($o->cache_cleaner_Efb(7, '[{"slug":"litespeed-cache"}]'), $GLOBALS['efb_actions']), array(null, array(array('litespeed_purge_post', 7))));
foreach (array('bootstrap_style_efb', 'bootstrap_style_efb_') as $n) {
	$r = new ReflectionMethod('EfbSplitMovePublic', $n);
	t("$n: public, not static, one parameter", array($r->isPublic(), $r->isStatic(), $r->getNumberOfParameters()), array(true, false, 1));
	$GLOBALS['efb_styles'] = array();
	$out = $o->$n(array());
	t("$n() enqueues the shipped bootstrap stylesheet and prints nothing itself", array($out, $GLOBALS['efb_styles']), array('', array(EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap.min-efb.css')));
}
t('the shipped bootstrap stylesheet exists', is_file("$root/includes/admin/assets/css/bootstrap.min-efb.css"), true);
t('bootstrap-styles-trait-efb.php no longer holds the inline CSS copy (under 2 KB)', filesize("$root/includes/public/bootstrap-styles-trait-efb.php") < 2048, true);

$size = filesize($pubf);
echo "class-Emsfb-public.php: {$size} bytes\n";
t('class-Emsfb-public.php has at least 30 KB free under its 1,000,000-byte limit (999,199 bytes before the move)', $size <= 1000000 - 30000, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
