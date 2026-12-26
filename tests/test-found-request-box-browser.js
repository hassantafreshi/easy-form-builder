/**
 * The box of a found request (confirmation-code finder) in themes that paint every button and field. In Chromium, with
 * the plugin's own script and stylesheets; the theme rules are the kinds seen in themes from wordpress.org.
 *  1. the file field behind the paperclip is never seen, the paperclip opens it;
 *  2. the buttons keep the box's own colours and size at rest, under the mouse and with the focus; the focus is seen;
 *  3. the site's own CSS for these buttons (the owner's) wins, also in a joined stylesheet; the palette is used;
 *  4. the box opens on the head of the newest message, left to right and right to left, 1280, 375 and a phone on its side; the download button stays in its card;
 *  5. the points of a 1-5 or 0-10 question, stored as numbers, are shown.
 *
 * Run: node tests/test-found-request-box-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + ' ' + JSON.stringify(detail === undefined ? '' : detail).slice(0, 600)); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
const A = 'includes/admin/assets/';
const BASE = [A + 'css/style-efb.css', A + 'css/bootstrap.min-efb.css'].map(read).join('\n'), BOX = read(A + 'css/response-viewer-efb.css');
const newSrc = read(A + 'js/new-efb.js'), grab = (n) => newSrc.match(new RegExp('function ' + n + '\\([\\s\\S]*?\\n}\\n'))[0];
const HELP = ['efb_esc_efb', 'efbParseJson', 'replaceContentMessageEfb', 'text_nr_efb', 'efbOrderOf'].map(grab).join('') + newSrc.match(/const sanitize_text_efb=\(str[\s\S]*?\n}\n/)[0];
const VIEWER = read(A + 'js/response-viewer-efb.js');
/* Themes: a heavy selector on every button (rest, hover, focus), fields of a ".form-group" shown, no outline. */
const HEAVY = 'button{margin:10px 1px;padding:12px 30px;border:3px solid #28303d;border-radius:3px;text-transform:uppercase;line-height:1.8}button:focus,input:focus{outline:0!important}'
  + 'body:not(.shop) button:not([class^="fl-"]):not(.top):not(.nav):not(.close){background:#28303d;color:#d1e4dd;box-shadow:0 2px 2px 0 rgba(233,30,99,.4)}'
  + 'body:not(.shop) button:not([class^="fl-"]):not(.top):not(.nav):not(.close):is(:hover,:focus){background:#fff;color:#fff;box-shadow:0 14px 26px -12px rgba(233,30,99,.42)}'
  + '.form-group input[type=file]{position:relative;z-index:100;width:100%;height:100%;opacity:1}';
const T = { by: 'By', trackNo: 'Confirmation Code', ddate: 'Date', message: 'Message', reply: 'Reply', file: 'File Upload' };
const long = Array.from({ length: 40 }, (_, i) => 'Line ' + i + ' of a long answer.').join('@efb@nq#');

(async () => {
  const b = await launch();
  const open = async (o) => {
    const c = await b.newContext({ viewport: { width: o.w || 1280, height: o.h || 800 }, reducedMotion: 'reduce' }); const p = await c.newPage(); p.errs = []; p.on('pageerror', (e) => p.errs.push(e.message));
    await p.route('**/*', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>t</title>' })); await p.goto('http://site.test/');
    const css = o.joined ? `<style>${BASE}${BOX}${HEAVY}${o.own || ''}</style>` : `<style>${HEAVY}</style><style>${BASE}</style><style>${BOX}</style><style>${o.own || ''}</style>`;
    await p.setContent(`<!doctype html><html lang="${o.rtl ? 'fa' : 'en'}" ${o.rtl ? 'dir="rtl"' : ''}><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">${css}<style>*{transition:none!important}.bi::before{content:'';display:inline-block;width:1em}body{margin:0;font-family:sans-serif}</style></head><body><div id="body_efb-track"><div class="efb efb-tracker-card form-group card" id="card" style="max-width:640px;margin:20px auto;padding:16px"></div></div></body></html>`);
    await p.addScriptTag({ content: `var efb_var={rtl:${o.rtl ? 1 : 0},text:new Proxy(${JSON.stringify(T)},{get:(t,k)=>typeof k==='string'?(t[k]||k):undefined}),images:{head:''}};var pro_efb=true;var poster_emsFormBuilder='';var ajax_object_efm={rtl:${o.rtl ? 1 : 0},text:efb_var.text};var lan_name_emsFormBuilder='en';var setting_emsFormBuilder={dsupfile:true,activeDlBtn:true};var sendBack_emsFormBuilder_pub=[];${HELP}` });
    await p.addScriptTag({ content: VIEWER });
    await p.evaluate(({ rows, reps }) => {
      const j = (r) => JSON.stringify(r);
      document.getElementById('card').innerHTML = EfbResponseViewer.buildPublicResponseBody({ msg_id: 5, track: 'TRK1', date: '2026-12-01 10:00:00', content: j(rows) }, reps.map((t, i) => ({ content: j([{ id_: 'message', name: 'message', type: 'text', value: t, amount: 0, by: i % 2 ? 'Guest' : 'Studio' }]), rsp_by: i % 2 ? '0' : '1', date: '2026-12-02 10:00:00' })));
      EfbResponseViewer.initAfterRender(5, false);
    }, { rows: o.rows || [{ id_: 'n', name: 'Your name', type: 'text', value: 'Sample', amount: 1 }, { id_: 'm', name: 'Your message', type: 'textarea', value: 'Hello. '.repeat(30), amount: 2 }], reps: o.reps || ['Thank you.', 'When will it be ready?'] });
    await p.waitForTimeout(250); p.done = () => c.close(); return p;
  };
  const S = (p, s) => p.evaluate((s) => { const e = document.querySelector(s), c = getComputedStyle(e), r = e.getBoundingClientRect(); return { color: c.color, bg: c.backgroundColor, shadow: c.boxShadow, outline: c.outlineStyle + ' ' + c.outlineWidth, w: Math.round(r.width), h: Math.round(r.height), margin: c.margin }; }, s);
  const MUTED = 'rgb(101, 112, 150)', PRIMARY = 'rgb(54, 68, 210)', BOLD = '.efb-editor-btn[data-cmd=bold]', REPLY = '#replayB_emsFormBuilder';

  /* 1, 2: a heavy theme */
  let p = await open({});
  check('1 the file field is not seen in a theme that shows every file field', await p.evaluate(() => { const r = document.getElementById('resp_file_efb_').getBoundingClientRect(); return !r.width && !r.height; }));
  const [ch] = await Promise.all([p.waitForEvent('filechooser', { timeout: 4000 }).catch(() => null), p.click('#efb_attach_btn')]);
  check('1 the paperclip opens it, for more than one file', !!ch && ch.isMultiple());
  await p.mouse.move(1, 1); await p.evaluate(() => document.activeElement.blur());
  let r = await S(p, BOLD); check('2 a sign of the editor at rest: the box\'s colour, no paint, its own size', r.color === MUTED && r.bg === 'rgba(0, 0, 0, 0)' && r.shadow === 'none' && r.w === 32 && r.h === 32 && r.margin === '0px', r);
  await p.hover(BOLD); r = await S(p, BOLD); check('2 under the mouse it is read', r.color === PRIMARY && r.bg !== 'rgb(255, 255, 255)' && r.shadow === 'none', r);
  await p.hover('#efb_attach_btn'); r = await S(p, '#efb_attach_btn'); check('2 the paperclip too', r.color !== 'rgb(255, 255, 255)', r);
  await p.mouse.move(1, 1); await p.focus('#efb_rich_editor'); await p.keyboard.press('Shift+Tab'); await p.keyboard.press('Shift+Tab');
  r = await p.evaluate(() => { const c = getComputedStyle(document.activeElement); return [document.activeElement.className, c.color, c.outlineStyle, c.outlineWidth]; }); check('2 reached with the keyboard: read, and with a ring', /efb-editor-btn/.test(r[0]) && r[1] !== 'rgb(255, 255, 255)' && r[2] === 'solid' && r[3] === '2px', r);
  await p.focus(REPLY); r = await S(p, REPLY); check('2 the Reply button keeps its text colour', r.color === 'rgb(255, 255, 255)' && r.margin === '0px', r);
  check('2 no script error', p.errs.length === 0, p.errs); await p.done();

  /* 3: the owner */
  const own = '.efb-resp-viewer .efb-editor-btn{color:rgb(1, 2, 3)}.efb-resp-viewer .efb-reply-btn{color:rgb(4, 5, 6)}';
  p = await open({ own }); const o1 = await p.evaluate(() => !document.querySelector('.efb-hold')); await p.done(); check('3 the site\'s own CSS for these buttons decides', o1);
  p = await open({ own, joined: 1 }); const o2 = await p.evaluate(() => !document.querySelector('.efb-hold')); await p.done(); check('3 also when a cache plugin joins the files', o2);
  p = await open({ joined: 1 }); r = await S(p, BOLD); check('3 joined files without such CSS: the colours hold', r.color === MUTED && r.bg === 'rgba(0, 0, 0, 0)', r); await p.done();
  p = await open({ own: ':root:root{--efb-resp-text-muted:#0a7a3c;--efb-resp-btn-text:#ffee00}' }); r = [(await S(p, BOLD)).color, (await S(p, REPLY)).color]; check('3 the owner\'s palette is used', r[0] === 'rgb(10, 122, 60)' && r[1] === 'rgb(255, 238, 0)', r); await p.done();

  /* 4: where the box opens */
  for (const [w, h] of [[1280, 800], [375, 812], [812, 375]]) for (const rtl of [0, 1]) for (const [what, reps] of [['a short', ['Thank you.', 'When will it be ready?']], ['a long', ['Thank you.', long]], ['no', []]]) {
    p = await open({ w, h, rtl, reps, ...(reps.length ? {} : { rows: Array.from({ length: 25 }, (_, i) => ({ id_: 'f' + i, name: 'Field ' + i, type: 'text', value: 'x', amount: i + 1 })) }) });
    r = await p.evaluate(() => { const B = document.getElementById('resp_efb').getBoundingClientRect(), cards = [...document.querySelectorAll('.efb-msg-card')], C = cards[cards.length - 1].getBoundingClientRect();
      const out = cards.filter((c) => { const k = c.getBoundingClientRect(), d = c.querySelector('.efb-msg-dl-btn'); if (!d) return true; const q = d.getBoundingClientRect(); return q.top < k.top || q.bottom > k.bottom || q.left < k.left || q.right > k.right; }).length; return { head: Math.round(C.top - B.top), box: Math.round(B.height), under: Math.round(document.querySelector('.efb-reply-actions').getBoundingClientRect().bottom - document.getElementById('card').getBoundingClientRect().bottom), out, side: document.documentElement.scrollWidth - innerWidth }; });
    check(`4 ${w} ${rtl ? 'rtl' : 'ltr'}, ${what} reply: the head of the newest message is in view, every download button in its card, nothing below the card`, r.head >= 0 && r.head + 60 < r.box && r.under <= 0 && r.out === 0 && r.side <= 0, r); await p.done();
  }
  p = await open({ w: 375, h: 812 }); r = await p.evaluate(() => { const e = document.getElementById('efb_attach_btn'); return [e.scrollWidth, e.clientWidth, e.scrollHeight, e.clientHeight]; }); await p.done(); check('4 375: the paperclip fits its button', r[0] <= r[1] && r[2] <= r[3], r);
  p = await open({}); r = await p.evaluate(() => [...document.querySelectorAll('.efb-msg-field-label')].pop().textContent); await p.done(); check('4 a reply\'s label is the phrase, not the stored word', r.trim() === 'Message:', r);
  check('4 the phrase is among those the finder\'s page gets', /\$this->text_ = \[[^\]]*"message"/.test(read('includes/class-Emsfb-public.php')));

  /* 5 */
  p = await open({ reps: [], rows: [{ id_: 'a', name: 'How easy', type: 'pointr5', value: 4, amount: 1 }, { id_: 'b', name: 'Recommend', type: 'pointr10', value: 0, amount: 2 }] });
  r = await p.evaluate(() => [...document.querySelectorAll('.efb-msg-field-row')].map((e) => e.textContent.replace(/\s+/g, ' ').trim())); await p.done(); check('5 points stored as numbers are shown, 0 too', /4$/.test(r[0]) && /0$/.test(r[1]), r);

  await b.close(); console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
