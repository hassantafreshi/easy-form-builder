/**
 * QA r12 V4 (critic r10, low; decision 22): on the Add-ons page a search marks the matching letters (<mark>). The card
 * title is a flex row, so each piece of the title became its own column: "Stripe | Pay | ment Add-on" on three lines
 * at 1280 px. Now the title's text is one item next to its icon: with a search the title wraps exactly as without
 * (same height), and the mark adds no space inside a word. en 1280, fa_IR 375, ar 375.
 * QA r13 V6: on a site with the plugin's Arabic (or another) language pack the titles are translated; the search then
 * uses a piece of a title shown on the page instead of the English "pay".
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-addon-search-highlight-r12.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('add-ons search highlight')) process.exit(0);
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const SHOTS = process.env.EFB_SHOTS || '';
const titles = () => [...document.querySelectorAll('#listFormCardsEFB .card-title')].map((h) => ({ id: (h.closest('[id]') || {}).id, text: h.innerText.replace(/\s+/g, ' ').trim(), h: Math.round(h.getBoundingClientRect().height),
  items: [...h.childNodes].filter((n) => (n.nodeType === 3 && n.textContent.trim() !== '') || (n.nodeType === 1 && n.tagName !== 'I')).length,
  markPad: (() => { const m = h.querySelector('mark'); return m ? getComputedStyle(m).paddingLeft + ' ' + getComputedStyle(m).paddingRight : null; })() }));

(async () => {
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900, q: 'pay' }, { loc: 'fa_IR', w: 375, h: 800, q: 'Stri' }, { loc: 'ar', w: 375, h: 800, q: 'pay' }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'networkidle' });
      await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
      const before = await p.evaluate(titles);
      // QA r13 V6: with the plugin's language pack (wordpress.org) the titles are translated and may hold no "pay":
      // the search then uses a piece of a title that is on the page (so letters are marked in any language).
      let q = v.q;
      if (!before.some((x) => x.text.toLowerCase().indexOf(q.toLowerCase()) !== -1)) {
        const word = before.map((x) => x.text.split(/[\s\-–—:،,()]+/).find((w) => w.length >= 4)).find(Boolean) || '';
        q = word.slice(0, 4);
        console.log(`  ${tag}: no title holds "${v.q}" (translated titles); searching "${q}" from a title on the page`);
      }
      await p.fill('#findCardAddonEFB', q); await p.waitForTimeout(800);
      const after = await p.evaluate(titles);
      const marked = after.filter((x) => x.markPad !== null);
      t(`${tag}: set-up: the search marks letters in some titles`, marked.length > 0, after);
      const same = marked.every((x) => { const b = before.find((y) => y.id === x.id); return b && b.h === x.h; });
      t(`${tag}: a marked title wraps as it did before the search (same height)`, same, { marked, before: before.filter((b) => marked.some((m) => m.id === b.id)) });
      t(`${tag}: the title's text is one piece next to its icon (not split into columns)`, marked.every((x) => x.items === 1), marked);
      t(`${tag}: the mark adds no space inside a word`, marked.every((x) => x.markPad === '0px 0px'), marked);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (SHOTS) { const el = await p.$('#listFormCardsEFB .card-title mark'); if (el) await el.scrollIntoViewIfNeeded(); await p.screenshot({ path: path.join(SHOTS, `v4-addon-search-hl-${v.loc}-${v.w}.png`) }); }
      await ctx.close();
    }
  } finally {
    await browser.close();
    setLocale('en_US');
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
