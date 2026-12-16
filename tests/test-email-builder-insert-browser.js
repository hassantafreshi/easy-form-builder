/**
 * QA round 6 G4-4 (insert position): the e-mail template designer puts a new block where the owner works, not after
 * the footer. The real email-template-builder-efb.js in Chromium:
 *  - a block selected: the new block goes right after it (and becomes the selected one);
 *  - nothing selected: before the footer, or at the end when there is no footer;
 *  - the footer selected: before the footer (nothing is added under a footer);
 *  - the new block is scrolled into view; dragging a block onto the canvas is unchanged (at the end).
 *
 * Run: node tests/test-email-builder-insert-browser.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const t = (name, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok || info === undefined ? '' : ' ' + JSON.stringify(info))); };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const js = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/email-template-builder-efb.js'), 'utf8');
const html = `<!doctype html><html><head><style>#efb-email-canvas{height:400px;overflow:auto}</style></head><body><div id="efb-email-builder"></div><textarea id="emailTemp_emsFirmBuilder"></textarea>
<script>window.efb_var={text:{},rtl:0,images:{}};${js}</script></body></html>`;
const types = () => efbEmailBuilder.getState().blocks.map((b) => b.type);
(async () => {
  const browser = await launch();
  const p = await browser.newPage({ viewport: { width: 1280, height: 700 } });
  const errs = []; p.on('pageerror', (e) => errs.push(e.message));
  await p.setContent(html);
  await p.evaluate(() => { efbEmailBuilder.init(); efbEmailBuilder.loadTemplate_efb('professional'); });
  const start = await p.evaluate(types);
  const F = start.indexOf('footer');
  t('the "professional" template has a footer (and a small text under it)', F > 0, start);
  await p.evaluate(() => { efbEmailBuilder.getState().selectedBlock = null; efbEmailBuilder.addBlock_efb('divider'); });
  let now = await p.evaluate(types);
  t('nothing selected: the new block goes right before the footer', now.length === start.length + 1 && now[F] === 'divider' && now[F + 1] === 'footer', now);
  t('the new block is the selected one', await p.evaluate(() => { const s = efbEmailBuilder.getState(); return s.blocks.find((b) => b.id === s.selectedBlock).type; }) === 'divider');
  // select the first block (click on the canvas) and add: right after it
  await p.evaluate(() => document.querySelector('#efb-email-canvas .efb-canvas-block').click());
  await p.evaluate(() => efbEmailBuilder.addBlock_efb('spacer'));
  now = await p.evaluate(types);
  t('a block selected: the new block goes right after it', now[1] === 'spacer' && now[0] === start[0], now);
  // the footer selected: before the footer
  await p.evaluate(() => [...document.querySelectorAll('#efb-email-canvas .efb-canvas-block')][efbEmailBuilder.getState().blocks.findIndex((b) => b.type === 'footer')].click());
  await p.evaluate(() => efbEmailBuilder.addBlock_efb('button'));
  now = await p.evaluate(types);
  const f2 = now.indexOf('footer');
  t('the footer selected: the new block goes right before it, never under the footer', now[f2 - 1] === 'button' && now.length === start.length + 3, now);
  // many blocks: the new one is scrolled into view inside the canvas
  await p.evaluate(() => { const s = efbEmailBuilder.getState(); for (let i = 0; i < 12; i++) { s.selectedBlock = null; efbEmailBuilder.addBlock_efb('text'); } s.selectedBlock = s.blocks[0].id; efbEmailBuilder.addBlock_efb('image'); });
  await p.waitForTimeout(400);
  const seen = await p.evaluate(() => { const s = efbEmailBuilder.getState(); const el = document.querySelector('[data-block-id="' + s.selectedBlock + '"]'); const c = document.getElementById('efb-email-canvas').getBoundingClientRect(); const r = el.getBoundingClientRect(); return { top: Math.round(r.top), bottom: Math.round(r.bottom), ct: Math.round(c.top), cb: Math.round(c.bottom), type: s.blocks.find((b) => b.id === s.selectedBlock).type }; });
  t('the new block is in view', seen.type === 'image' && seen.bottom > seen.ct && seen.top < seen.cb, seen);
  // no footer at all: at the end
  await p.evaluate(() => { const s = efbEmailBuilder.getState(); s.blocks = s.blocks.filter((b) => b.type !== 'footer'); s.selectedBlock = null; efbEmailBuilder.addBlock_efb('social'); });
  now = await p.evaluate(types);
  t('no footer and nothing selected: at the end', now[now.length - 1] === 'social', now.slice(-3));
  t('no page error', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
