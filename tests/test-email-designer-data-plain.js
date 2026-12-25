/**
 * The e-mail designer draws stored designer data as data: a value of any block (style, size, address, id, type, custom
 * icon) and of the global settings never becomes markup of the settings screen, the preview is a sandboxed page, and
 * an ordinary template (fonts with quotes, gradients, custom icons, HTML block, header children) keeps its look.
 *
 * Drawn in Chromium with the shipped script.
 * Run: node tests/test-email-designer-data-plain.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const SRC = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/email-template-builder-efb.js'), 'utf8');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 400) : '')); }
};
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const M = '"\'><b class=efb-x></b>'; // a value that would become an element
const SVG = '<svg viewBox="0 0 24 24"><b class="efb-x"></b><path d="M2 2h20v20z"/></svg>';
const TYPES = {
  header: ['bgColor', 'bgGradient', 'padding', 'align'], logo: ['src', 'align', 'width', 'alt'], title: ['color', 'fontSize', 'fontWeight', 'fontFamily', 'align', 'text'],
  text: ['color', 'lineHeight', 'fontFamily', 'padding', 'align', 'text'], message: ['bgColor', 'color', 'align', 'fontFamily'], button: ['bgColor', 'textColor', 'borderRadius', 'url', 'text', 'containerPadding'],
  divider: ['color', 'thickness', 'width'], spacer: ['height', 'bgColor'], image: ['src', 'align', 'padding', 'alt', 'link'], columns: ['leftColor', 'rightColor', 'gap', 'leftContent', 'rightContent'],
  social: ['align', 'color', 'padding', 'iconSize'], footer: ['bgColor', 'color', 'text'], htmlBlock: ['html'],
};
const odd = { blocks: Object.entries(TYPES).map(([type, keys], i) => {
  const b = { id: i === 2 ? M : 'b' + i, type, data: Object.fromEntries(keys.map((k) => [k, M])) };
  if (type === 'header') b.children = [{ id: M, type: 'logo', data: { src: M, width: M } }, { id: 'c2', type: 'title', data: { text: M, color: M } }, { id: 'c3', type: M }];
  if (type === 'social') b.data.links = [{ icon: 'custom', customSvg: SVG, name: M, url: M }, { icon: M, name: M, url: M }];
  return b;
}).concat([{ id: 'u', type: M, data: {} }]), globalSettings: Object.fromEntries(['bgColor', 'contentBgColor', 'contentWidth', 'borderRadius', 'fontFamily', 'direction', 'btnBgColor', 'btnTextColor'].map((k) => [k, M])) };
const plain = { blocks: [
  { id: 'p1', type: 'title', data: { text: 'A < B & "C"', fontFamily: "'Segoe UI', Tahoma", color: '#112233', fontSize: '28' } },
  { id: 'p2', type: 'header', data: { bgGradient: 'linear-gradient(90deg, #112233 0%, rgba(1,2,3,.5) 100%)' }, children: [{ id: 'p3', type: 'title', data: { text: 'Hi' } }] },
  { id: 'p4', type: 'htmlBlock', data: { html: '<p class="x">Own <strong>HTML</strong></p>' } },
  { id: 'p5', type: 'social', data: { links: [{ icon: 'custom', customSvg: '<svg viewBox="0 0 24 24"><path d="M2 2h20v20z"/></svg>', name: 'Own', url: 'https://example.test/?a=1&b=2' }] } },
  { id: 'p6', type: 'message', data: {} },
], globalSettings: { fontFamily: "'Segoe UI', Tahoma", contentWidth: '600' } };

(async () => {
  const browser = await launch();
  const open = async (d) => {
    const page = await browser.newPage();
    await page.setContent('<!doctype html><html><body><div id="efb-email-builder"></div><textarea id="emailTemp_emsFirmBuilder" style="display:none"></textarea></body></html>');
    await page.addScriptTag({ content: "window.efb_var = { text: {}, rtl: 0, language: 'en_US', siteName: 'Site', siteUrl: 'https://example.test', adminEmail: 'a@example.test', images: {}, capabilities: {} };"
      + 'window.show_modal_efb = (h) => { const x = document.createElement("div"); x.id = "modal"; x.innerHTML = h; document.body.appendChild(x); }; window.state_modal_show_efb = () => {};' });
    await page.evaluate((v) => { document.getElementById('emailTemp_emsFirmBuilder').value = v; }, '<table><tr><td>shortcode_message</td></tr></table>\n<!-- EFBDATA:' + encodeURIComponent(JSON.stringify(d)) + ' -->');
    await page.addScriptTag({ content: SRC });
    // Opens every block, so its settings panel is drawn too.
    const r = await page.evaluate(() => {
      window.efbEmailBuilder.init();
      const out = { shown: document.querySelectorAll('.efb-canvas-block').length, found: [] };
      const look = (w) => { if (document.querySelector('.efb-x')) out.found.push(w); };
      look('canvas');
      for (let i = 0; i < out.shown; i++) { document.querySelectorAll('.efb-canvas-block')[i].click(); look('block ' + i); if (!document.querySelector('#efb-properties-panel .efb-props-body')) out.found.push('no panel ' + i); }
      return out;
    });
    return { page, r };
  };
  let { page, r } = await open(odd);
  check('all ' + odd.blocks.length + ' blocks are drawn, and no value of a block or of the settings became an element', r.shown === odd.blocks.length && !r.found.length, r);
  await page.close();

  ({ page, r } = await open(plain));
  const s = await page.evaluate(() => {
    const st = window.efbEmailBuilder.getState();
    const q = (id) => document.querySelector(`[data-block-id="${id}"] .efb-block-preview`);
    const img = q('p5').querySelector('img');
    window.efbEmailBuilder.showPreview_efb();
    const f = document.querySelector('#modal iframe');
    return { data: JSON.stringify(st.blocks), font: getComputedStyle(q('p1').firstElementChild).fontFamily, text: q('p1').textContent, bg: q('p2').firstElementChild.style.background, img: img && img.src.slice(0, 26), sandbox: f && f.getAttribute('sandbox') };
  });
  const want = JSON.parse(JSON.stringify(plain.blocks));
  const got = JSON.parse(s.data);
  if (got[4] && got[4].data) delete got[4].data.align;
  check('an ordinary template: its blocks are read as they were stored', r.shown === 5 && !r.found.length && JSON.stringify(got) === JSON.stringify(want), { r, got });
  check('... with its font, its text with < & ", its gradient and its own icon', /Segoe UI/.test(s.font) && s.text === 'A < B & "C"' && /linear-gradient/.test(s.bg) && s.img === 'data:image/svg+xml;base64,', s);
  const loaded = await page.waitForFunction(() => { const i = document.querySelector('[data-block-id="p5"] img'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 5000 }).then(() => true, () => false);
  check('... and the icon, written without its namespace, is drawn', loaded);
  check('the preview runs nothing (sandbox without scripts), its links open', s.sandbox !== null && !/allow-scripts|allow-same-origin/.test(s.sandbox) && /allow-popups/.test(s.sandbox), s.sandbox);
  await page.waitForTimeout(500);
  const inner = page.frames().find((f) => /^blob:/.test(f.url()));
  check('... and shows the e-mail', !!inner && /Own HTML/.test(await inner.evaluate(() => document.body.textContent).catch(() => '')), inner && inner.url());
  await browser.close();
  console.log('\nRESULTS: ' + pass + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
