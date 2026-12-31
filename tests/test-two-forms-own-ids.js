/**
 * A form and its duplicate on one page have the same field ids: labels, lists, the canvas and the stored rows of the
 * second form met those of the first (a Matrix took its rows away, a tick in the second form ticked the first).
 * The later form is printed with ids of its own; the server never sees them.
 *
 *   node tests/test-two-forms-own-ids.js
 */
'use strict';
const fs = require('fs'), vm = require('vm'), path = require('path');
const { execFileSync } = require('child_process');
const root = path.join(__dirname, '..');
const src = fs.readFileSync(path.join(root, 'public/assets/js/core-efb.js'), 'utf8');
let pass = 0, fail = 0;
const t = (label, ok, detail) => { ok ? pass++ : fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok || detail === undefined ? '' : '\n       ' + JSON.stringify(detail))); };
const cut = (from, to) => { const a = src.indexOf(from), b = src.indexOf(to, a); if (a < 0 || b < 0) throw new Error('not found: ' + from); return src.slice(a, b); };

/* --- the server: which ids the later form gets */
const php = (code) => JSON.parse(execFileSync('php', ['-r', `namespace Emsfb; error_reporting(E_ALL & ~E_DEPRECATED); define('ABSPATH', 1); require '${root}/includes/class-Emsfb-page-data.php'; ${code}`], { encoding: 'utf8' }));
const rows = `$r = function (...$ids) { return array_map(function ($i) { return array('id_' => $i); }, $ids); };`;
let m = php(`${rows} echo json_encode(array(Page_Data::own_ids(5, $r('1', 'e38f574a8', 'uoozohkhg')), Page_Data::own_ids(7, $r('1', 'e38f574a8', 'uoozohkhg', 'e11112222')), Page_Data::own_ids(5, $r('e38f574a8')), Page_Data::own_ids(9, $r('e11112222', 'e99990000')), Page_Data::own_ids(7, array())));`);
t('the first form of the page keeps its ids', Array.isArray(m[0]) && m[0].length === 0, m[0]);
t('the second gets its own, only where they meet', JSON.stringify(m[1]) === JSON.stringify({ e38f574a8: 'ezq7q38f574a8', uoozohkhg: 'uzq7qoozohkhg' }), m[1]);
t('a theme that draws the content twice gets the same ids again', m[2].length === 0 && !Array.isArray(m[4]) && m[4].e38f574a8 === 'ezq7q38f574a8', [m[2], m[4]]);
t('a third form too', JSON.stringify(m[3]) === '{"e11112222":"ezq9q11112222"}', m[3]);
m = php(`${rows} Page_Data::own_ids(1, $x = $r('usernameRegisterEFB', 'emaillogin', 'passwordlogin', 'firstname', 'username', '12345678', 'name', 'a-b_c-d-e1', '"><script>1')); echo json_encode(Page_Data::own_ids(2, $x));`);
t('names the scripts know, words, numbers and anything else stay', Array.isArray(m) && m.length === 0, m);
t('replaced twice it stays the same (the head of the page is written again)', php(`$m = array('e38f574a8' => 'ezq7q38f574a8'); echo json_encode(strtr(strtr('for="e38f574a8_"', $m), $m));`) === 'for="ezq7q38f574a8_"');
const pub = fs.readFileSync(path.join(root, 'includes/class-Emsfb-public.php'), 'utf8');
t('the form\'s data, its styles and its markup are all printed with them', (pub.match(/strtr\([^;]*\$own_ids_efb\)/g) || []).length === 3);

/* --- the page: marks off on the way out, on again in the answer */
(async () => {
  const sent = [];
  class XHR { send(b) { sent.push(['xhr', b]); } }
  class FD { constructor(o) { this.m = new Map(Object.entries(o)); } entries() { return this.m.entries(); } get(k) { return this.m.get(k) || null; } set(k, v) { this.m.set(k, v); } }
  let answer = '{}';
  const w = { console, XMLHttpRequest: XHR, FormData: FD, sent };
  w.window = w;
  w.fetch = async (url, opt) => { sent.push([url, opt && opt.body]); const a = answer; return { ok: true, text: async () => a, json: async () => JSON.parse(a) }; };
  vm.createContext(w);
  vm.runInContext(`let valj_efb_new = [{ id: 5, form_structer: [{ type: 'form' }, { id_: 'e38f574a8' }] }, { id: 7, form_structer: [{ type: 'form' }, { id_: 'ezq7q38f574a8' }, { id_: 'e55556666' }] }];
${cut('const efb_own_efb = ', '/* Resolves true once the data is there')}`, w);
  const run = (js) => vm.runInContext(js, w);
  const first = w.fetch;
  run('var all = valj_efb_new; valj_efb_new = [all[0]]; efb_own_ids_efb()');
  t('a page without a second form of that kind is left alone', w.fetch === first);
  run('valj_efb_new = all; efb_own_ids_efb(); efb_own_ids_efb()');
  t('else the requests go through one place', w.fetch !== first);
  answer = '{"data":{"field_id":"e38f574a8","row_id":"e55556666","stock":{"e38f574a8":3},"m":"toString"}}';
  let r = await (await run(`fetch('https://x.test/wp-json/Emsfb/v1/forms/message/add', { method: 'POST', body: '[{\\\\"id_\\\\":\\\\"ezq7q38f574a8\\\\",\\\\"id_ob\\\\":\\\\"ezq7q38f574a8_\\\\",\\\\"value\\\\":\\\\"azq7qbcdefghi zq7q\\\\"}]' })`)).json();
  t('the server gets the stored ids; what a visitor typed stays', sent[0][1] === '[{\\"id_\\":\\"e38f574a8\\",\\"id_ob\\":\\"e38f574a8_\\",\\"value\\":\\"azq7qbcdefghi zq7q\\"}]', sent[0][1]);
  t('its answer names the field of this page', r.data.field_id === 'ezq7q38f574a8' && r.data.stock.ezq7q38f574a8 === 3 && r.data.row_id === 'e55556666' && r.data.m === 'toString', r);
  r = await (await run(`fetch('https://x.test/index.php?rest_route=%2FEmsfb%2Fv1%2Fforms%2Fsession%2Fprepare', { body: '{"form_id":7}' })`)).text();
  t('also when the request names only the form', /"stock":\{"ezq7q38f574a8":3\}/.test(r), r);
  r = await (await run(`fetch('https://x.test/wp-json/Emsfb/v1/forms/session/prepare', { body: '{"form_id":5}' })`)).text();
  t('the first form\'s answers stay', r === answer, r);
  const fd = new FD({ id: 'ezq7q38f574a8', fid: '7' });
  await run('fetch')('https://x.test/wp-json/Emsfb/v1/forms/file/upload', { body: fd });
  t('an upload names the stored field', fd.get('id') === 'e38f574a8');
  r = await run('fetch')('https://x.test/wp-json/Emsfb/v1/calendar/availability?form_id=7&field_id=ezq7q38f574a8');
  t('so does an address', sent[sent.length - 1][0].endsWith('field_id=e38f574a8'), sent[sent.length - 1]);
  new w.XMLHttpRequest().send('id=ezq7q38f574a8');
  t('and a request of the older kind', sent[sent.length - 1][1] === 'id=e38f574a8');
  const back = run(`JSON.stringify([efb_page_ids_efb(7, [{ id_: 'e38f574a8', id_ob: 'e38f574a8_' }]), efb_page_ids_efb(5, [{ id_: 'ezq7q38f574a8' }]), efb_page_ids_efb(7, null)])`);
  t('answers kept on another page find their field', back === '[[{"id_":"ezq7q38f574a8","id_ob":"ezq7q38f574a8_"}],[{"id_":"e38f574a8"}],null]', back);
  const mx = cut('}else if(ob.type == "r_matrix"){', '}else if(indx != -1 && ob.type == "mobile" ){');
  t('a Matrix row is looked up in its own form', /findIndex\(\(x\) => x && x\.id_ob === ob\.id_ob && efb_row_belongs_to_form_efb\(x, form_id\)\)/.test(mx), mx);
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
