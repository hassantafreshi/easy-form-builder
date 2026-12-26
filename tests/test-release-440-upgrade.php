<?php
/**
 * 4.4.0 follows 4.3.1 (and 4.3.1.1); 4.3.2 was only the number of its test builds. A site that stores any of them is
 * updated: the one-time steps of 4.4.0 run (each is harmless when it already ran), and what an older release cannot do
 * is judged by "before 4.4.0", not by "4.3.2 or older".
 *
 * Run: php tests/test-release-440-upgrade.php   (no WordPress; EFB_SRC=<folder> reads the plugin's files from there)
 */
$root = rtrim((string) (getenv('EFB_SRC') ?: dirname(__DIR__)), '/');
$pass = 0; $fail = 0;
function t($label, $got, $want) { global $pass, $fail; if ($got === $want) { $pass++; echo "[PASS] $label\n"; } else { $fail++; echo "[FAIL] $label: got " . json_encode($got) . ', want ' . json_encode($want) . "\n"; } }
define('ABSPATH', __DIR__ . '/');

$older = array('4.0.0', '4.3.1', '4.3.1.1', '4.3.2');
$main = (string) file_get_contents("$root/includes/class-Emsfb.php");
$boot = (string) file_get_contents("$root/emsfb.php");
preg_match('/define\("EMSFB_PLUGIN_VERSION",\s*"([^"]+)"\)/', $boot, $v);
$now = $v[1] ?? '';

/* The stored version is older than this one, so the upgrade runs at all. */
t('a site that stores 4.0.0, 4.3.1, 4.3.1.1 or 4.3.2 is updated to this version', array_map(function ($o) use ($now) { return version_compare($o, $now, '<'); }, $older), array(true, true, true, true));

/* The condition of each one-time step, as written in run_upgrade_tasks_efb(). */
$step = function ($after) use ($main) {
	if (!preg_match("/if \(([^\n]*?version_compare\([^,\n]+, '([0-9.]+)', '<'\))[^\n]*" . $after . '/', $main, $m)) return null;
	return $m[2];
};
foreach (array(
	'the first-run e-mail check ends' => "update_option\('emsfb_onboarding_pending', 0, false\)",
	'stored password answers are masked' => "[^\n]*\{\s*\\\\Emsfb\\\\Password_Scrub::start\(\)",
) as $what => $re) {
	$since = $step($re);
	t("$what: from every older version, not again from 4.4.0", $since === null ? null : array_map(function ($o) use ($since) { return version_compare($o, $since, '<'); }, array_merge($older, array('4.4.0', '4.4.1'))), array(true, true, true, true, false, false));
}
$mail = strpos($main, "version_compare((string) \$old_version, '4.3.1', '<')");
t('form e-mails are switched on only from a version before 4.3.1 (an owner who turned them off since keeps that)', $mail !== false && strpos(substr($main, $mail, 120), 'enable_email_sending_after_upgrade_efb') !== false, true);

/* What an older release lacks. */
if (!function_exists('add_action')) { function add_action() {} }
if (!function_exists('add_filter')) { function add_filter() {} }
require "$root/includes/payments/class-Emsfb-payment-legacy-migration.php";
$lacks = array();
foreach (array_merge($older, array('4.4.0', '4.4.1', '5.0')) as $o) $lacks[$o] = \Emsfb\Payments\Legacy_Migration::lacks_recurring($o);
t('recurring payments: missing before 4.4.0, there from 4.4.0 on', $lacks, array('4.0.0' => true, '4.3.1' => true, '4.3.1.1' => true, '4.3.2' => true, '4.4.0' => false, '4.4.1' => false, '5.0' => false));
require "$root/includes/class-Emsfb-l10n-overrides.php";
$L = '\Emsfb\L10n_Overrides';
t('Localization rows: 4.4.0 is the first version that saves only the changes', defined("$L::DIFF_SINCE") ? array_map(function ($o) use ($L) { return version_compare($o, constant("$L::DIFF_SINCE"), '<'); }, array_merge($older, array('4.4.0'))) : null, array(true, true, true, true, false));

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
