<?php
/**
 * F10 phase 2: the typed signature's Arabic-script font (Aref Ruqaa, add-on typed-signature / AdnTSG) draws every
 * letter the spec lists (F10 §17.4): Persian (پ چ ژ گ ی ک), Arabic, Urdu (ٹ ڈ ڑ ں ے ھ ہ ۓ) and Kurdish Sorani
 * (ڕ ڵ ۆ ێ ە ڤ), and Persian / Arabic digits.
 *
 *  1. cmap: every letter and digit has a glyph in efb-sig-aref-ruqaa-arabic.woff2 (fontTools).
 *  2. Shaping (HarfBuzz, when uharfbuzz is installed): no .notdef in any position, and every dual-joining letter
 *     takes a joined initial / medial / final form, every right-joining letter a joined final form (a letter drawn
 *     in its isolated form inside a word would look broken in a signature).
 *  3. A Persian word with a zero-width non-joiner (می‌خواهم) shapes without .notdef (U+200C has no glyph: it is a
 *     default-ignorable character the shaper handles; the @font-face unicode-range still lists it so the browser
 *     keeps it in the same run).
 *  4. The Latin subset of the same family covers A–Z, a–z and 0–9.
 *
 * The fonts are found in EFB_TSG_DIR, vendor/typed-signature (a git-ignored symlink) or /home/user/vendores-efb.
 * Skips without python3 + fontTools.
 *
 * Run: php tests/test-esign-font-coverage.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
$dir = '';
foreach (array(getenv('EFB_TSG_DIR') ?: '', __DIR__ . '/../vendor/typed-signature', (getenv('EFB_VENDORES_DIR') ? getenv('EFB_VENDORES_DIR') . '/typed-signature' : dirname(__DIR__) . '/vendor/typed-signature')) as $d) {
	if ($d !== '' && is_file($d . '/assets/fonts/efb-sig-aref-ruqaa-arabic.woff2')) { $dir = realpath($d . '/assets/fonts'); break; }
}
if ($dir === '') { echo "[SKIP] the typed-signature add-on is not found\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$py = <<<'PY'
import sys, io, json
try:
    from fontTools.ttLib import TTFont
except Exception:
    print(json.dumps({'skip': 'fontTools'})); sys.exit(0)
d = sys.argv[1]
out = {}
t = TTFont(d + '/efb-sig-aref-ruqaa-arabic.woff2'); cmap = t.getBestCmap()
groups = {
  'persian': 'پچژگیک', 'arabic': 'ءآأؤإئابةتثجحخدذرزسشصضطظعغفقكلمنهوىي',
  'urdu': 'ٹڈڑںےھہۓ', 'kurdish': 'ڕڵۆێەڤ', 'digits_fa': '۰۱۲۳۴۵۶۷۸۹', 'digits_ar': '٠١٢٣٤٥٦٧٨٩',
}
out['cmap'] = {g: ''.join(c for c in s if ord(c) not in cmap) for g, s in groups.items()}
lat = TTFont(d + '/efb-sig-aref-ruqaa-latin.woff2').getBestCmap()
out['latin'] = ''.join(c for c in 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789' if ord(c) not in lat)
try:
    import uharfbuzz as hb
except Exception:
    out['shape'] = None; print(json.dumps(out)); sys.exit(0)
t.flavor = None; b = io.BytesIO(); t.save(b)
font = hb.Font(hb.Face(b.getvalue()))
def shape(s):
    buf = hb.Buffer(); buf.add_str(s); buf.guess_segment_properties(); hb.shape(font, buf, {})
    return [(i.codepoint, i.cluster) for i in buf.glyph_infos]
def cl(s, i): return tuple(sorted(g for g, c in shape(s) if c == i))
right = set('آأؤإادذرزژوۆڕةڈڑےۓە')
T = 'ـ'; notdef = []; unjoined = []
for c in ''.join(groups[g] for g in ('persian', 'arabic', 'urdu', 'kurdish')):
    if c == 'ء': continue
    iso = cl(c, 0); forms = {'fina': cl(T + c, 1)}
    if c not in right: forms['init'] = cl(c + T, 0); forms['medi'] = cl(T + c + T, 1)
    for k, v in list(forms.items()) + [('isol', iso)]:
        if 0 in v: notdef.append(c + ':' + k)
    for k, v in forms.items():
        if v == iso: unjoined.append(c + ':' + k)
out['shape'] = {'notdef': notdef, 'unjoined': unjoined, 'zwnj': any(g == 0 for g, _ in shape('می‌خواهم'))}
print(json.dumps(out))
PY;
$tmp = tempnam(sys_get_temp_dir(), 'efbfont') . '.py';
file_put_contents($tmp, $py);
$raw = shell_exec('python3 -I ' . escapeshellarg($tmp) . ' ' . escapeshellarg($dir) . ' 2>&1');
@unlink($tmp);
$r = json_decode((string) $raw, true);
if (!is_array($r) || isset($r['skip'])) { echo '[SKIP] python3 with fontTools is not available' . (is_array($r) ? '' : ': ' . trim((string) $raw)) . "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
foreach (array('persian', 'arabic', 'urdu', 'kurdish', 'digits_fa', 'digits_ar') as $g) t("cmap: every {$g} letter / digit has a glyph", $r['cmap'][$g], '');
t('the Latin subset covers A-Z a-z 0-9', $r['latin'], '');
if ($r['shape'] === null) {
	echo "[SKIP] shaping: uharfbuzz is not installed\n";
} else {
	t('shaping: no .notdef in any joining position', $r['shape']['notdef'], array());
	t('shaping: every letter takes its joined forms (none drawn isolated inside a word)', $r['shape']['unjoined'], array());
	t('a word with a zero-width non-joiner shapes without .notdef', $r['shape']['zwnj'], false);
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
