<?php
/**
 * F10 phase 2 (§17.2): the Drawing Board add-on (AdnDRW): an e-signature field with esign_board "1" gets a toolbar
 * (pen, eraser, 6 colours, 3 widths, Undo; the field's own Clear button) and keeps the signature's storage.
 *
 *  1  parts(): a plain signature passes through; a board gets the toolbar and data-board="1" on its canvas.
 *  2  The toolbar: role=toolbar tied to the canvas, three labelled groups of real buttons with aria-pressed (pen,
 *     black, medium pressed), six colours, three widths, Undo disabled until a line is drawn, a polite live region,
 *     names escaped; DOM order tool → colour → width → Undo (the flex row reverses it on an RTL page); inert on the
 *     builder's canvas; disabled with the field.
 *  3  The JS twin (EFBDraw.toolbar in drawing-board-efb.js) prints the same string; its size limit fits the server's.
 *  4  row(): a board's answer drops the typed-signature keys; a plain signature passes through.
 *  5  Core: the canvas hands a board to EFBDraw.wire(); the builder makes a board from the "drawing" tile; the
 *     catalog, the manifest and the registry know AdnDRW (Pro); the server takes at most 2,097,152 base64 characters.
 *
 * Run: php tests/test-drawing-board.php   (the add-on from vendor/drawing-board or EFB_DRAWING_BOARD_DIR)
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
$core = __DIR__ . '/..';
$dir = getenv('EFB_DRAWING_BOARD_DIR') ?: $core . '/vendor/drawing-board';
if (!is_readable($dir . '/class-Emsfb-drawing-board.php')) { echo "[FAIL] the Drawing Board add-on is not at {$dir}\n"; exit(1); }
require_once $dir . '/class-Emsfb-drawing-board.php';
use Emsfb\Drawing_Board_Efb as DRW;

/* 1 */
$sig = (object) array('id_' => 's1', 'type' => 'esign', 'name' => 'Sign');
$brd = (object) array('id_' => 'd1', 'type' => 'esign', 'name' => 'Draw', 'esign_board' => '1');
t('1 a plain signature passes through', DRW::parts(array('a', 'b', 'c'), $sig), array('a', 'b', 'c'));
$p = DRW::parts(array('', '', ''), $brd);
t('1 a board: the toolbar, data-board on the canvas, no name box', array(strpos($p[0], "id='d1_drawbar'") !== false, $p[1], $p[2]), array(true, " data-board='1'", ''));

/* 2 */
$h = DRW::toolbar('d1', array());
t('2 a toolbar tied to the canvas', strpos($h, "<div class='efb efb-draw-bar' role='toolbar' aria-label='Drawing tools' aria-controls='d1_' id='d1_drawbar' data-draw-for='d1'") === 0, true);
t('2 three labelled groups; 2 tools, 6 colours, 3 widths, 1 Undo', array(substr_count($h, "role='group'"), substr_count($h, 'data-draw-tool='), substr_count($h, 'data-draw-color='), substr_count($h, 'data-draw-width='), substr_count($h, 'data-draw-undo=')), array(3, 2, 6, 3, 1));
preg_match_all("/data-draw-(?:tool|color|width)='([^']+)'[^>]*aria-pressed='true'/", $h, $m);
t('2 pressed at first: pen, black, medium', $m[1], array('pen', '#000000', '5'));
t('2 colours and widths are named (not by colour alone)', array(strpos($h, "aria-label='Blue'") !== false, strpos($h, "aria-label='Thick'") !== false), array(true, true));
t('2 Undo disabled until a line is drawn; a polite live region', array(strpos($h, "data-draw-undo='1' disabled>") !== false, strpos($h, "role='status' aria-live='polite' id='d1_drawlive'") !== false), array(true, true));
$pos = array(strpos($h, 'data-draw-tool'), strpos($h, 'data-draw-color'), strpos($h, 'data-draw-width'), strpos($h, 'data-draw-undo'));
$sorted = $pos; sort($sorted);
t('2 order: tool, colour, width, Undo', $pos, $sorted);
$x = DRW::toolbar('d"1', array('drawTools' => '<b>x</b>', 'drawBlue' => "a'b"), true, true);
t('2 names and id escaped', array(strpos($x, '<b>'), strpos($x, "aria-label='a&#039;b'") !== false, strpos($x, "id='d&quot;1_drawbar'") !== false), array(false, true, true));
t('2 inert on the canvas and disabled with the field', array(substr_count($x, "tabindex='-1'"), substr_count($x, ' disabled')), array(12, 12));
$css = (string) @file_get_contents($dir . '/assets/css/drawing-board-efb.css');
t('2 the CSS keeps the DOM order (no row-reverse) and 44px targets', array(strpos($css, 'row-reverse'), strpos($css, '44px') !== false), array(false, true));

/* 3 */
$vec = array(array('d1', false, false), array('x"<y>', true, false), array("a'b", false, true), array('fa۱', true, true));
$node = 'global.window = global; require(' . json_encode($dir . '/assets/js/drawing-board-efb.js') . '); const v = JSON.parse(process.argv[1]);'
	. ' process.stdout.write(JSON.stringify({ t: v.map((r) => window.EFBDraw.toolbar(r[0], r[1], r[2])), max: window.EFBDraw.MAX_B64,'
	. ' parts: window.efbDrawParts({ id_: "d1", esign_board: "1" }, false), plain: window.efbDrawParts({ id_: "s1" }, false) }));';
$js = json_decode((string) shell_exec('node -e ' . escapeshellarg($node) . ' ' . escapeshellarg(json_encode($vec))), true);
$same = is_array($js) && isset($js['t']) && count($js['t']) === count($vec);
foreach ($vec as $k => $v) if ($same && $js['t'][$k] !== DRW::toolbar($v[0], array(), $v[1], $v[2])) { $same = false; echo "  vector {$k} differs\n"; }
t('3 the JS twin prints the same toolbar for ' . count($vec) . ' cases', $same, true);
t('3 efbDrawParts(): a board gets the toolbar and data-board; a signature nothing', array(($js['parts'][0] ?? '') === DRW::toolbar('d1', array()), $js['parts'][1] ?? '', $js['plain'] ?? null), array(true, " data-board='1'", array('', '', '')));
t('3 the browser\'s limit fits under the server\'s (2,097,152 base64 characters)', is_int($js['max'] ?? null) && $js['max'] > 1000000 && $js['max'] <= 2097152, true);

/* 4 */
$item = array('id_' => 'd1', 'type' => 'esign', 'value' => 'data:image/png;base64,AAAA', 'sig_mode' => 'type', 'sig_text' => 'Bob', 'sig_font' => 'x');
t('4 a board keeps the drawing alone', DRW::row(null, $item, array('type' => 'esign', 'esign_board' => '1')), array('id_' => 'd1', 'type' => 'esign', 'value' => 'data:image/png;base64,AAAA'));
t('4 a plain signature and a row already made pass through', array(DRW::row(null, $item, array('type' => 'esign')), DRW::row('kept', $item, array('type' => 'esign', 'esign_board' => '1'))), array(null, 'kept'));

/* 5 */
$pro = file_get_contents($core . '/includes/admin/assets/js/pro_els-efb.js');
t('5 the canvas hands a board to EFBDraw.wire() and draws its parts', array((bool) preg_match("/canvas\\.dataset\\.board === '1'\\)\\s*\\{\\s*if \\(window\\.EFBDraw && typeof window\\.EFBDraw\\.wire === 'function'\\)/", $pro) /* waits for the add-on's script (delayed JS), then hands the board over */, strpos($pro, "esign_board === '1' && typeof efbDrawParts === 'function'") !== false), array(true, true));
$adm = file_get_contents($core . '/includes/admin/assets/js/admin-efb.js');
t('5 the builder makes a board (an e-signature with esign_board) from the "drawing" tile', (bool) preg_match("/elementId === 'drawing'\) elementId = 'esign'/", $adm) && strpos($adm, "esign_board: '1'") !== false, true);
$val = file_get_contents($core . '/includes/admin/assets/js/val-efb.js');
t('5 the palette has the drawing tile', (bool) preg_match('/id:\s*["\']drawing["\']/', $val), true);
$cat = file_get_contents($core . '/includes/class-Emsfb-addon-catalog.php');
$keys = file_get_contents($core . '/includes/class-Emsfb-addon-keys.php');
$api = file_get_contents($core . '/includes/class-Emsfb-builder-api.php');
t('5 catalog (Pro), manifest (esign_board) and registry (drawing tile) know AdnDRW', array((bool) preg_match("/'AdnDRW'\s*=>\s*array\([^\n]*'drawing-board'[^\n]*'package'\s*=>\s*1/", $cat), (bool) preg_match("/'AdnDRW' => array\\(.{0,160}'esign' => array\\('esign_board'/s", $keys), strpos($api, "'drawing' => 'AdnDRW'") !== false), array(true, true, true));
$pub = file_get_contents($core . '/includes/class-Emsfb-public.php');
t('5 the server takes at most 2,097,152 base64 characters of PNG', strpos($pub, 'strlen($b64) > 2097152') !== false, true);

t('5 the toolbar\'s icons reach the page (efb_public_icons; core loads only the icons of the form JSON)', array(DRW::icons(array('bi-x'), '{"type":"esign","esign_board":"1"}'), DRW::icons(array('bi-x'), '{"type":"esign"}'), strpos($pub, "apply_filters('efb_public_icons'") !== false), array(array('bi-x', 'bi-pencil', 'bi-eraser', 'bi-arrow-counterclockwise'), array('bi-x'), true));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
