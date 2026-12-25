<?php
/**
 * Regression test: the add-on download address carries a three-part plugin
 * version (/addons-link/<host>/<add-on>/<wp>/4.3.1/), also in a release whose
 * number has four parts (4.3.1.1). A WordPress update replaces the plugin
 * folder and the add-ons are downloaded again, so this address must keep the
 * form every earlier release used.
 *
 * Runs the shipped expression of both places that build the address:
 * the automatic repair (functions.php) and the Add-ons page
 * (class-Emsfb-admin.php).
 *
 * Run: php tests/test-addon-request-version.php
 */

$root    = dirname(__DIR__);
$version = isset($argv[1]) ? $argv[1] : '';
if ($version === '') {
    // Each version needs its own process: the plugin reads a constant.
    $pass = 0;
    $fail = 0;
    preg_match('/define\("EMSFB_PLUGIN_VERSION",\s*"([^"]+)"/', file_get_contents($root . '/emsfb.php'), $m);
    $expect = array('4.3.1.1' => '4.3.1', '4.3.1' => '4.3.1', '4.4.0' => '4.4.0', '4.10.12.3' => '4.10.12');
    $expect[$m[1]] = implode('.', array_slice(explode('.', $m[1]), 0, 3));
    foreach ($expect as $v => $want) {
        $got = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($v)), true);
        foreach (array('automatic repair', 'Add-ons page') as $i => $place) {
            $ok = is_array($got) && ($got[$i] ?? null) === $want;
            $ok ? $pass++ : $fail++;
            echo ($ok ? '[PASS]' : '[FAIL]') . " $place: plugin $v asks for $want" . ($ok ? '' : ', sent ' . json_encode($got[$i] ?? null)) . "\n";
        }
    }
    echo "\nRESULTS: $pass passed, $fail failed\n";
    exit($fail > 0 ? 1 : 0);
}

define('EMSFB_PLUGIN_VERSION', $version);
$functions = file_get_contents($root . '/includes/functions.php');
$admin     = file_get_contents($root . '/includes/admin/class-Emsfb-admin.php');
$helper    = preg_match('/\n\tpublic function addon_request_version_efb\(\) \{.*?\n\t\}/s', $functions, $m) ? $m[0] : '';
$line      = static function ($src) { return preg_match_all('/^\s*\$vefb = ([^;]+);/m', $src, $m) === 1 ? $m[1][0] : 'null'; };
eval('class Efb_Shipped { ' . $helper . ' public function repair() { return ' . $line($functions) . '; } public function page() { return ' . $line($admin) . '; } }');
function get_efbFunction() { return new Efb_Shipped(); }
$s = new Efb_Shipped();
echo json_encode(array($s->repair(), $s->page()));
