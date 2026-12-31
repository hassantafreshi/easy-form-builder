/**
 * One way to read a number (QA of every field type, 2026-12-30): the page sends the clean number ("12.5"), whatever
 * signs the field shows it with, and the server takes that number, not another one.
 *  1. Numbers & Calculations: in fifteen languages and with the owner's own signs, what a visitor types is the number
 *     the page sends (EFBCalc.checkInput) and the number the server stores (Calc::check_row), one and two handles,
 *     minimum and maximum; a default of the form is shown with the field's signs and read back as the same number;
 *  2. the numeric mask: the same through EfbMasks.fieldCheck and Masks::check_field, for every group sign, decimal
 *     sign, prefix, suffix and store;
 *  3. a text answer with a comma inside a formula (Calc::value_of / valueOf);
 *  4. every example of the masks catalogue can be typed through its own mask (the Jordanian IBAN lost 4 characters).
 *
 * Run: node tests/test-numbers-one-reading.js   (needs php on PATH and the add-on in vendor/calc)
 */
'use strict';
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const root = path.join(__dirname, '..');
const DIR = process.env.EFB_CALC_DIR || path.join(root, 'vendor', 'calc');
let pass = 0, fail = 0;
const t = (label, got, want) => { if (JSON.stringify(got) === JSON.stringify(want)) { pass++; return; } fail++; if (fail < 30) console.log(`[FAIL] ${label}\n  got  ${JSON.stringify(got)}\n  want ${JSON.stringify(want)}`); };
const M = require(path.join(root, 'public/assets/js/masks-efb.js')); global.EfbMasks = M; globalThis.window = undefined;
const php = (code, data) => { const f = path.join(require('os').tmpdir(), 'efb-num-' + process.pid + '.json'); fs.writeFileSync(f, JSON.stringify(data)); try { return JSON.parse(execFileSync('php', ['-r', `define('ABSPATH','x/');error_reporting(E_ALL);function get_locale(){return $GLOBALS['loc'];}$D=json_decode(file_get_contents('${f}'),true);$O=array();${code}echo json_encode($O,JSON_UNESCAPED_UNICODE);`], { maxBuffer: 64 << 20 }).toString()); } finally { fs.unlinkSync(f); } };

/* 1 */
const calc = path.join(DIR, 'assets/js/calc-efb.js');
if (fs.existsSync(calc)) {
  const C = require(calc), cases = [], js = [];
  const LOC = ['en_US', 'de_DE', 'es_ES', 'fr_FR', 'pt_BR', 'it_IT', 'nl_NL', 'tr_TR', 'ru_RU', 'pl_PL', 'de_CH', 'fa_IR', 'ar', 'id_ID', 'ja'];
  const NUMS = ['12.5', '7.5', '0.75', '-3.25', '1234.5', '1234567.25', '100', '0', '1000', '1.234'];
  const SETS = [{ num_step: '' , num_decimals: '3' }, { num_format: 'group' }, { num_dec_sep: ',' , num_decimals: '3' }, { num_dec_sep: ',', num_grp_sep: '.', num_format: 'group' }, { num_dec_sep: '.', num_grp_sep: ',' , num_format: 'group' }, { num_dec_sep: ',', num_grp_sep: 'space', num_format: 'group', num_suffix: ' €' }, { num_digits: 'auto', num_format: 'group' }];
  for (const loc of LOC) for (const set of SETS) for (const n of NUMS) {
    const f = Object.assign({ id_: 'a', type: 'number', name: 'A' }, set), cfg = C.config(f, { locale: loc });
    const typed = C.live(C.formatBare(n, cfg), undefined, cfg).value; // what stands in the box after typing
    const r = C.checkInput(typed, cfg, {}, 'A');
    t(`${loc} ${JSON.stringify(set)} typed ${typed}: the page sends ${n}`, r.canon, n);
    t(`${loc} ${JSON.stringify(set)}: a default ${n} is shown with the field's signs`, C.checkInput(C.boxText ? C.boxText(n, cfg) : n, cfg, {}, 'A').canon, n);
    cases.push({ loc, f, v: n, want: n }); js.push(typed);
    if (n === '12.5') { cases.push({ loc, f: Object.assign({}, f, { mlen: '20', milen: '2.5' }), v: n, want: n }); cases.push({ loc, f: Object.assign({}, f, { type: 'range', range_mode: 'dual', milen: '0', mlen: '100', num_step: '0.5' }), v: '7.5..12.5', want: '7.5..12.5' }); cases.push({ loc, f: Object.assign({}, f, { mlen: '12' }), v: n, want: false }); }
  }
  // Without the page's script a value as it was typed is still read with the field's own signs.
  const de = { id_: 'a', type: 'number', name: 'A', num_dec_sep: ',', num_grp_sep: '.', num_format: 'group' };
  cases.push({ loc: 'de_DE', f: de, v: '1.234,5', want: '1234.5' }, { loc: 'de_DE', f: de, v: '12,50', want: '12.5' }, { loc: 'de_DE', f: de, v: '1.250', want: '1250' }, { loc: 'de_DE', f: Object.assign({}, de, { num_decimals: '2' }), v: '1.234', want: '1234' }, { loc: 'de_DE', f: de, v: '12.50', want: '12.5' }, { loc: 'fa_IR', f: Object.assign({}, de, { num_dec_sep: '', num_grp_sep: '', num_digits: 'auto' }), v: '۱۲٫۵', want: '12.5' }, { loc: 'de_DE', f: de, v: '1<b>2', want: false }, { loc: 'de_DE', f: de, v: '1e5', want: false }, { loc: 'de_DE', f: de, v: '12.5\n', want: 'any' });
  const res = php(`define('EMSFB_PLUGIN_DIRECTORY','${root}/');require '${DIR}/class-Emsfb-calc.php';foreach($D as $c){$GLOBALS['loc']=$c['loc'];$r=\\Emsfb\\Calc::check_row($c['f'],array('id_'=>'a','value'=>$c['v']));$O[]=$r['ok']?$r['row']['value']:false;}`, cases);
  cases.forEach((c, i) => { if (c.want === 'any') t('a line break never gets into a number', /^(false|-?\d+(\.\d+)?)$/.test(String(res[i])), true); else t(`${c.loc} ${JSON.stringify(c.f)}: the server stores ${c.v} as`, res[i], c.want); });

  /* 3 */
  const V = [['12,50', 12.5], ['1,250', 1250], ['1,250.50', 1250.5], ['1.250,50', 1250.5], ['1,250,000', 1250000], ['0,125', 0.125], ['-3,5', -3.5], ['۱۲٫۵', 12.5], ['۱۲،۵', 12.5], ['1 250', 1250], ['1234,567', 1234.567], ['.5', 0.5], ['-.25', -0.25], ['٫۵', 0.5]];
  const pv = php(`define('EMSFB_PLUGIN_DIRECTORY','${root}/');require '${DIR}/class-Emsfb-calc.php';foreach($D as $c)$O[]=\\Emsfb\\Calc::value_of($c[0]);`, V);
  V.forEach(([s, n], i) => { t(`formula reads the text ${s} (page)`, C.valueOf(s), n); t(`formula reads the text ${s} (server)`, Number(pv[i]), n); });
} else console.log('[SKIP] the Numbers & Calculations add-on is not in vendor/calc');

/* 2 */
const mc = [];
for (const g of ['', ',', '.', ' ', "'", '٬']) for (const r of ['.', ',', '٫']) for (const x of [{}, { num_digits_fixed: '1' }, { num_suffix: ' €' }, { num_prefix: '$' }, { num_digits_fixed: '1', num_prefix: 'kr ', num_suffix: ' / m' }]) for (const store of ['canonical', 'display']) for (const n of ['12.5', '1234.5', '1234567.25', '7', '1000', '-3.25', '0.75']) {
  const f = Object.assign({ id_: 'a', type: 'text', name: 'A', mask_preset: 'numeric', num_group: g, num_radix: r, num_digits: '2', num_negative: '1', mask_store: store }, x), def = M.numDef(f);
  const typed = M.numLive(def, M.numFormat(def, n)), sent = M.fieldCheck({ kind: 'numeric', def, store }, typed);
  t(`mask ${JSON.stringify(f)}: ${typed} is accepted in the page`, sent.ok, true); mc.push({ f, v: sent.stored, typed });
}
const mr = php(`require '${root}/includes/class-Emsfb-masks.php';foreach($D as $c){$r=\\Emsfb\\Masks::check_field($c['f'],$c['v']);$k=\\Emsfb\\Masks::check_field($c['f'],$c['typed']);$O[]=array($r['ok']?$r['stored']:false,$k['ok']?$k['stored']:false);}`, mc);
mc.forEach((c, i) => t(`mask ${JSON.stringify(c.f)}: typed ${c.typed}, sent ${c.v}, stored`, mr[i], [c.v, c.v]));

/* 4 */
const cat = JSON.parse(fs.readFileSync(path.join(root, 'includes/data/masks-catalog-efb.json'), 'utf8'));
for (const m of cat.masks) if (m.mask && m.category !== 'date' && m.category !== 'time') {
  for (const ex of m.examples_valid) {
    let box = ''; for (const ch of ex) { const v = M.fieldFormatter({ kind: 'preset', def: m }).format(box + ch); box = v === null || v === undefined ? box + ch : v; }
    const r = M.fieldCheck({ kind: 'preset', def: m, store: 'canonical' }, box), w = M.fieldCheck({ kind: 'preset', def: m, store: 'canonical' }, ex);
    t(`${m.id}: ${ex} typed through its own mask (${box})`, [r.ok, r.stored.replace(/[^0-9A-Z+]/gi, '')], [w.ok, w.stored.replace(/[^0-9A-Z+]/gi, '')]);
  }
}
console.log(`RESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
