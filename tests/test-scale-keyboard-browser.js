/**
 * The scales (five stars, 0-10, the stars of a matrix) by keyboard and for a screen reader, in Chromium: the markup of
 * includes/class-Emsfb-formbuilder.php and the shipped handlers of pro_els-efb.js. A required scale could be answered
 * with a mouse only.
 *  1. each scale is a named radio group with one Tab stop, the points are radios with a name;
 *  2. the arrow keys (mirrored right to left), Home, End, Space and Enter choose, and exactly the point that shows;
 *  3. a mouse click keeps the same state; a disabled scale is out of the Tab order;
 *  4. the link of the error summary goes to the first question of a matrix without an answer (inline-efb.js).
 *
 * Run: node tests/test-scale-keyboard-browser.js
 */
'use strict';
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d).slice(0, 500) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
/* The three renderers, without WordPress. */
const PHP = `
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
$src = file_get_contents($argv[1]); $code = '';
foreach (array('scale_points_efb','scale_group_efb','pointer5_el_pro_efb','pointer10_el_pro_efb','table_matrix_el_pro_efb') as $f) {
  if (!preg_match('/\\n\\t(?:public|private) function ' . $f . '\\(.*?\\n\\t}\\n/s', $src, $m)) continue; $code .= str_replace('private function', 'public function', $m[0]);
}
eval('class T { public $mobile_pos = array("","","","col-12"); public $valj_efb = array();' . $code . '}');
$t = new T; $o = function ($a) { return (object) array_merge(array('id_'=>'x','message'=>'','classes'=>'','required'=>1,'el_text_color'=>'','el_height'=>'h-d-efb','label_text_size'=>'fs-6'), $a); };
$t->valj_efb = array((object) array('id_'=>'r1','parent'=>'m1','value'=>'Speed'), (object) array('id_'=>'r2','parent'=>'m1','value'=>'Price'));
$lab = function ($id, $s) { return '<label id="' . $id . '_labG">' . $s . '</label><small id="' . $id . '_-message"></small>'; };
$wrap = function ($id, $h) { return '<div class="efbField" id="' . $id . '">' . $h . '</div>'; };
echo $wrap('p5', $lab('p5', 'How easy') . $t->pointer5_el_pro_efb(true, $o(array('id_'=>'p5')), 9, 'Stars')) . $wrap('p10', $lab('p10', 'Recommend') . $t->pointer10_el_pro_efb(true, $o(array('id_'=>'p10')), 9))
  . $wrap('m1', $t->table_matrix_el_pro_efb('table_matrix', $o(array('id_'=>'m1','req_rows'=>1)), 'm1', 'start', true, '', $lab('m1', 'Rate'), '', '', 9, array('','','','col-md-12'), 'Stars') . '</div>')
  . $wrap('d5', $lab('d5', 'Off') . $t->pointer5_el_pro_efb(true, $o(array('id_'=>'d5','disabled'=>1)), 9, 'Stars'));`;
const HTML = execFileSync('php', ['-r', PHP, path.join(ROOT, 'includes/class-Emsfb-formbuilder.php')], { encoding: 'utf8' });
const JS = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/pro_els-efb.js'), 'utf8');
const from = JS.indexOf('/* A scale (stars, 0-10)') > 0 ? JS.indexOf('/* A scale (stars, 0-10)') : JS.indexOf('async function fun_point_rating');
const HANDLERS = JS.slice(from, JS.indexOf('function fun_switch_efb'));

(async () => {
  const b = await launch();
  for (const rtl of [0, 1]) {
    const p = await b.newPage(); const L = rtl ? 'rtl' : 'ltr';
    await p.setContent(`<!doctype html><html dir="${L}"><head><style>.btn{display:inline-block;width:30px;height:30px}</style></head><body><input id="a"><form class="body_efb">${HTML}</form><input id="z"></body></html>`);
    await p.addScriptTag({ content: "var state_efb='x',pub_bg_button_color_efb='btn-primary'; const btnChangerEfb=(c,v)=>c.replace(/\\bbtn-outline-+\\w+|\\bbtn-+\\w+/,' '+v+' ');\n" + HANDLERS });
    await p.addScriptTag({ path: path.join(ROOT, 'public/assets/js/inline-efb.js') });
    const st = () => p.evaluate(() => { const e = document.activeElement; return { id: e.dataset.id || e.id, n: e.dataset.point, on: [...document.querySelectorAll('[aria-checked=true]')].map((x) => x.dataset.id + ':' + x.dataset.point).join(), v: ['p5-point-rating', 'p10-nps-rating', 'r1-point-rating', 'r2-point-rating'].map((i) => document.getElementById(i).value).join() }; });
    const key = async (...k) => { for (const x of k) await p.keyboard.press(x); return st(); };
    const g = await p.evaluate(() => [...document.querySelectorAll('[data-point="1"]')].map((e) => { const r = e.parentElement, l = document.getElementById(r.getAttribute('aria-labelledby') || '-'); return { role: r.getAttribute('role'), name: l && l.textContent.trim(), req: r.getAttribute('aria-required'), stops: r.querySelectorAll('[tabindex="0"]').length, pts: [...r.querySelectorAll('[data-point]')].every((x) => x.getAttribute('role') === 'radio' && (x.getAttribute('aria-label') || x.textContent.trim())) }; }));
    check(`${L}: every scale is a named, required radio group with one Tab stop`, JSON.stringify(g.map((x) => [x.role, x.name, x.req, x.stops, x.pts])) === JSON.stringify([['radiogroup', 'How easy', 'true', 1, true], ['radiogroup', 'Recommend', 'true', 1, true], ['radiogroup', 'Speed', 'true', 1, true], ['radiogroup', 'Price', 'true', 1, true], ['radiogroup', 'Off', 'true', 0, true]]), g);
    await p.focus('#a'); let s = await key('Tab');
    check(`${L}: Tab reaches the stars, nothing is chosen yet`, s.id === 'p5' && s.n === '1' && s.on === '', s);
    const fwd = rtl ? 'ArrowLeft' : 'ArrowRight', back = rtl ? 'ArrowRight' : 'ArrowLeft';
    s = await key(fwd, fwd, back); check(`${L}: the arrow keys choose, as the eye sees them`, s.n === '2' && s.on === 'p5:2' && s.v.startsWith('2,'), s);
    s = await key('Tab', 'Space'); check(`${L}: Space chooses 0 of 0-10`, s.id === 'p10' && s.on === 'p5:2,p10:0' && s.v.startsWith('2,0'), s);
    s = await key('End'); check(`${L}: End chooses 10`, s.v.startsWith('2,10') && s.n === '10', s);
    s = await key('Tab', 'ArrowDown', 'Shift+Tab', 'Tab'); check(`${L}: a row of the matrix; coming back lands on its answer`, s.id === 'r1' && s.n === '2' && s.v === '2,10,2,', s);
    const t = await p.evaluate(() => { const e = window.EFBInline.focusField(document, 'm1'); return e && [e.dataset.id, e.dataset.point]; });
    check(`${L}: the error link of a matrix goes to the first question without an answer`, JSON.stringify(t) === '["r2","1"]', t);
    s = await key('Enter'); check(`${L}: Enter chooses`, s.v === '2,10,2,1', s);
    await p.click('[data-id="p5"][data-point="4"]'); s = await st(); check(`${L}: a click keeps the state`, s.on.startsWith('p5:4,') && s.v.startsWith('4,') && (await p.locator('[data-id="p5"][tabindex="0"]').getAttribute('data-point')) === '4', s);
    await p.focus('[data-id="r2"][data-point="1"]'); s = await key('Tab'); check(`${L}: a disabled scale is skipped`, s.id === 'z', s);
    await p.close();
  }
  await b.close(); console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.log('[FAIL] ' + e.message); process.exit(1); });
