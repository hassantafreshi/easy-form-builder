/**
 * QA r18 U1 (regression r17, decision 22): on the Add-ons page the search mark was bold (font-weight 600). The
 * "Xendit payments" title fits its card with almost no room at 1280 px (186.33 px of 186.33 px); bold "pay" made it
 * 186.91 px wide, so "payments" dropped to a second line while the owner typed. The mark now only colours the
 * letters (background and text colour, the title's own weight), so a search never moves a title's words.
 *
 * This test makes sure the Xendit card is listed: the add-on server's catalogue is not fetched (as on a site that
 * cannot reach it), so the page shows its built-in card list, which has every add-on this core knows, Xendit included.
 * The set-up check fails loudly instead of passing on a page where it is missing. Then, in en 1280, fa_IR 375 and ar 375:
 *   - the mark has the weight of its title (no bold, no wider letters);
 *   - every marked title keeps its height, the Xendit card's title included (en: "pay");
 *   - the marked letters still read: text against the mark's colour >= 4.5:1, at the end of the fade and at its
 *     brightest start colour;
 *   - no page errors, no sideways scroll at 375.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-addon-search-highlight-r18.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (W.skipWithoutWp('add-ons search highlight (r18)')) process.exit(0);
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const SHOTS = process.env.EFB_SHOTS || '';

/* WCAG relative luminance and contrast of two CSS colours (rgb()/rgba() as computed, or #rrggbb). */
function rgb(c) {
  const m = String(c).match(/rgba?\(([^)]+)\)/);
  if (m) return m[1].split(',').slice(0, 3).map((x) => parseFloat(x));
  const h = String(c).replace('#', '');
  return [0, 2, 4].map((i) => parseInt(h.substr(i, 2), 16));
}
function lum(c) { return rgb(c).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0); }
function contrast(a, b) { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }

const titles = () => [...document.querySelectorAll('#listFormCardsEFB .card-title')].map((h, i) => {
  const m = h.querySelector('mark');
  const cs = m ? getComputedStyle(m) : null;
  h.setAttribute('data-efbt-r18', String(i));
  return { id: i, text: h.innerText.replace(/\s+/g, ' ').trim(), h: Math.round(h.getBoundingClientRect().height),
    titleWeight: getComputedStyle(h).fontWeight, markWeight: cs ? cs.fontWeight : null, markColor: cs ? cs.color : null };
});

(async () => {
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900, q: 'pay' }, { loc: 'fa_IR', w: 375, h: 800, q: 'pay' }, { loc: 'ar', w: 375, h: 800, q: 'pay' }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.route(/\/wp-json\/wl\/v1\/addons\.js/, (r) => r.abort());
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'networkidle' });
      await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
      const before = await p.evaluate(titles);
      const xnd = before.find((x) => /xendit/i.test(x.text));
      t(`${tag}: set-up: the Xendit card is listed`, !!xnd, before.map((x) => x.text));
      let q = v.q;
      if (!before.some((x) => x.text.toLowerCase().indexOf(q.toLowerCase()) !== -1)) {
        const word = before.map((x) => x.text.split(/[\s\-–—:،,()]+/).find((w) => w.length >= 4)).find(Boolean) || '';
        q = word.slice(0, 4);
        console.log(`  ${tag}: no title holds "${v.q}" (translated titles); searching "${q}" from a title on the page`);
      }
      await p.fill('#findCardAddonEFB', q);
      await p.waitForTimeout(400);
      // the brightest moment of the fade (keyframe 0%) and the mark's own colours
      const start = await p.evaluate(() => {
        const m = document.querySelector('#listFormCardsEFB .card-title mark');
        if (!m) return null;
        const a = (m.getAnimations ? m.getAnimations() : [])[0];
        const k = a && a.effect && a.effect.getKeyframes ? a.effect.getKeyframes() : [];
        return { from: k[0] ? k[0].backgroundColor : null, color: getComputedStyle(m).color };
      });
      await p.waitForTimeout(2300); // the fade is over
      const after = await p.evaluate(titles);
      const marked = after.filter((x) => x.markWeight !== null);
      t(`${tag}: set-up: the search marks letters in some titles`, marked.length > 0, after);
      t(`${tag}: the mark has its title's weight (not bold)`, marked.length > 0 && marked.every((x) => x.markWeight === x.titleWeight), marked.map((x) => [x.text, x.titleWeight, x.markWeight]));
      const same = marked.every((x) => { const b = before.find((y) => y.text === x.text); return b && b.h === x.h; });
      t(`${tag}: every marked title keeps its height`, same, { marked: marked.map((x) => [x.id, x.text, x.h]), before: before.filter((b) => marked.some((m) => m.text === b.text)).map((x) => [x.id, x.h]) });
      if (v.q === q && xnd) {
        const xa = after.find((x) => x.text === xnd.text);
        t(`${tag}: the Xendit title is marked and stays on its lines (${xnd.h} px)`, !!xa && xa.markWeight !== null && xa.h === xnd.h, { before: xnd, after: xa });
      }
      const bg = await p.evaluate(() => { const m = document.querySelector('#listFormCardsEFB .card-title mark'); return m ? getComputedStyle(m).backgroundColor : null; });
      const cEnd = bg ? contrast(marked[0].markColor, bg) : 0;
      const cStart = start && start.from ? contrast(start.color, start.from) : cEnd;
      t(`${tag}: the marked letters read (end ${cEnd.toFixed(2)}:1, fade start ${cStart.toFixed(2)}:1, both >= 4.5)`, cEnd >= 4.5 && cStart >= 4.5, { bg, start });
      if (v.w < 500) {
        const sx = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        t(`${tag}: no sideways scroll`, sx <= 1, sx);
      }
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (SHOTS) {
        const xs = after.find((x) => xnd && x.text === xnd.text);
        if (xs) xnd.id = xs.id;
        const el = await p.$(xnd ? `[data-efbt-r18="${xnd.id}"]` : '#listFormCardsEFB .card-title mark');
        if (el) {
          await el.scrollIntoViewIfNeeded();
          const b = await el.boundingBox();
          if (b) await p.screenshot({ path: path.join(SHOTS, `u1-xendit-card-${v.loc}-${v.w}.png`), clip: { x: Math.max(0, b.x - 24), y: Math.max(0, b.y - 24), width: Math.min(v.w - Math.max(0, b.x - 24), b.width + 48), height: b.height + 120 } });
        }
        await p.screenshot({ path: path.join(SHOTS, `u1-addon-search-${v.loc}-${v.w}.png`) });
      }
      await ctx.close();
    }
  } finally {
    await browser.close();
    setLocale('en_US');
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
