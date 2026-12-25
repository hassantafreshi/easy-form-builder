<?php
/**
 * QA r21 (decision 23): a test that copies the test site and deletes data in the copy owns the copy's database. On
 * MySQL / MariaDB the copy's wp-config.php names the site's database: test-lifecycle-uninstall-site.php (47 / 0) then
 * dropped the site's own forms and entries. Pure: php tests/test-site-copy-db-r21.php
 * The cloning itself is proved by the tests that use it, on a MySQL site (CI).
 */
require __DIR__ . '/site-copy-db.php';
$pass = 0; $fail = 0;
function t($l, $ok, $why = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $l\n"; } else { $fail++; echo "[FAIL] $l: " . (is_string($why) ? $why : json_encode($why)) . "\n"; } }

$bad = array(); $n = 0;
foreach (array_merge((array) glob(__DIR__ . '/*.php'), (array) glob(__DIR__ . '/e2e-wp/*.php')) as $f) {
	$c = (string) file_get_contents($f);
	if (!preg_match('/rsync -a[^\n]*escapeshellarg\(\$site \. \'\/\'\)/', $c)) continue;
	$n++;
	$own = strpos($c, 'efb_site_copy_own_db($copy');
	if ($own === false || strpos($c, 'efb_site_copy_drop()') === false || preg_match('/\bwp_efb\(\'(plugin|eval)/', substr($c, 0, $own))) $bad[] = basename($f);
}
t("every test that copies the site asks for a database of its own before its first command ($n tests)", $n >= 2 && !$bad, $bad);

$tmp = sys_get_temp_dir() . '/efb-copydb-' . getmypid();
mkdir($tmp . '/site/wp-content/database', 0777, true);
$copy = realpath($tmp . '/site');
$asked = 0;
$wp = function (array $say) use (&$asked) { return function ($args) use ($say, &$asked) { $asked++; return array(0, "Notice: x\nEFB-COPY " . json_encode($say) . "\n"); }; };
$at = array('root' => $copy, 'content' => $copy . '/wp-content', 'plugins' => '', 'uploads' => '', 'sqlite' => true, 'file' => $copy . '/wp-content/database/.ht.sqlite', 'prefix' => 'wp_', 'multi' => false);
$ask = function ($over) use ($wp, $at, $copy, &$asked) { $asked = 0; return array(efb_site_copy_own_db($copy, $wp(array_merge($at, $over))), $asked); };
t('a SQLite copy with its database inside it is used as it is', $ask(array()) === array('', 1), $ask(array()));
foreach (array('database (/srv/db/.ht.sqlite)' => array('file' => '/srv/db/.ht.sqlite'), 'uploads folder' => array('uploads' => '/srv/uploads'), 'content folder' => array('content' => dirname($copy) . '/site-of-the-owner')) as $what => $over) {
	$r = $ask($over);
	t("the site's own {$what}: refused, nothing changed", strpos($r[0], "the copy uses the site's own {$what}") === 0 && $r[1] === 1, $r);
}
$r = $ask(array('sqlite' => false, 'multi' => true));
t('a network on MySQL: refused, nothing changed', $r[0] !== '' && $r[1] === 1, $r);
$r = $ask(array('sqlite' => false));
t('MySQL without the cloned tables: refused', strpos($r[0], 'could not be cloned') !== false, $r);
efb_site_copy_drop();
$r = efb_site_copy_own_db($copy, function () { return array(1, 'Error establishing a database connection'); });
t('a copy that does not answer: refused', strpos($r, 'the copy does not answer') === 0, $r);
rmdir($tmp . '/site/wp-content/database'); rmdir($tmp . '/site/wp-content'); rmdir($tmp . '/site'); rmdir($tmp);
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
