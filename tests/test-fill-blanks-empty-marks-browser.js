/**
 * QA round 6 G3-4: with a required fill-in-the-blanks field and one blank left empty, Send said only "This field is
 * required." (core's generic sentence over the add-on's own), marked and focused the FIRST box (already filled),
 * and the empty box kept a grey line: the visitor could not tell which blank was missing.
 *
 * Now (vendor/fill-blanks EFBBlanks.check, called by core's Next / Send check; EFBInline.target prefers the box
 * marked invalid):
 *  1. each empty blank is aria-invalid="true" and described by the field's message; a filled one is not;
 *  2. the message names the blank in the page's digits ("Blank 2 of 2 is empty."), or "Please fill in every
 *     blank." when none is filled;
 *  3. a cue that is not colour alone: a 3 px line and a warning sign in the box;
 *  4. the focus is on the first empty blank;
 *  5. filling it clears its mark and the message as the visitor types; a second Send is stored.
 * 375 px, English (left to right) and Persian (right to left). Needs the e2e site and vendor/fill-blanks.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-fill-blanks-empty-marks-browser.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('fill in the blanks: empty blanks marked')) process.exit(0);
if (!fs.existsSync(path.join(__dirname, '..', 'vendor/fill-blanks'))) { console.log('[SKIP] vendor/fill-blanks is missing'); done(); }

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const WAS = W.siteState({ plan: 3, addons: { AdnFIB: 1 } });
const F = ctl('f03-form', 'G3-4 blanks', JSON.stringify([
  { key: 'b', type: 'blanks', name: 'Capitals', value: 'Paris is the capital of [[country]], Rome of [[second country]].', required: 1 },
  { key: 'n', type: 'text', name: 'Your name' }]));
const P = ctl('page', F.form_id);
const B = F.ids.b;

async function state(p) {
  return p.evaluate((id) => {
    const bs = Array.from(document.querySelectorAll('.efb-fib-in[data-vid="' + id + '"]'));
    const m = document.getElementById(id + '_-message');
    const a = document.activeElement;
    return {
      boxes: bs.map((b) => { const cs = getComputedStyle(b); return { v: b.value, inv: b.getAttribute('aria-invalid'), desc: (b.getAttribute('aria-describedby') || '').split(/\s+/).indexOf(id + '_-message') !== -1, line: cs.borderBottomWidth, sign: cs.backgroundImage !== 'none' }; }),
      msg: m && m.style.display !== 'none' ? m.textContent.trim() : '', focus: a ? a.getAttribute('data-fib') : null, overflow: document.documentElement.scrollWidth - innerWidth,
    };
  }, B);
}

(async () => {
  const browser = await W.launch();
  try {
    for (const loc of ['en_US', 'fa_IR']) {
      const fa = loc === 'fa_IR';
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const answers = []; p.on('response', async (r) => { if (/message\/add|message%2Fadd/.test(r.url())) { try { answers.push(await r.json()); } catch (e) { answers.push(null); } } });
      try {
        await p.goto(P.url, { waitUntil: 'networkidle' });
        await p.waitForSelector(`[id="${B}_"]`, { timeout: 20000 });
        // nothing typed: both marked, "Please fill in every blank.", focus on the first
        await p.click('#btn_send_efb'); await p.waitForTimeout(900);
        let s = await state(p);
        t(`${loc}: nothing typed: both blanks marked and described, "Please fill in every blank.", focus on blank 1`, s.boxes.every((b) => b.inv === 'true' && b.desc) && s.msg === 'Please fill in every blank.' && s.focus === '0', s);
        // blank 1 filled, blank 2 empty
        await p.fill(`[id="${B}_"]`, fa ? 'فرانسه' : 'France');
        await p.waitForTimeout(400);
        await p.click('#btn_send_efb'); await p.waitForTimeout(900);
        s = await state(p);
        t(`${loc}: blank 1 filled: not marked, not described by the message`, s.boxes[0].inv === 'false' && !s.boxes[0].desc, s.boxes[0]);
        t(`${loc}: blank 2 empty: aria-invalid and described by the field's message`, s.boxes[1].inv === 'true' && s.boxes[1].desc, s.boxes[1]);
        t(`${loc}: the message names it in the page's digits ("Blank ${fa ? '۲ of ۲' : '2 of 2'} is empty.")`, s.msg === (fa ? 'Blank ۲ of ۲ is empty.' : 'Blank 2 of 2 is empty.'), s.msg);
        t(`${loc}: not colour alone: a 3 px line and a warning sign in the empty box`, s.boxes[1].line === '3px' && s.boxes[1].sign && s.boxes[0].line !== '3px' && !s.boxes[0].sign, s.boxes);
        t(`${loc}: the focus is on the empty blank, not the first box`, s.focus === '1', s.focus);
        t(`${loc}: no sideways scroll at 375 px, no script error`, s.overflow <= 0 && errs.length === 0, { overflow: s.overflow, errs });
        await p.screenshot({ path: path.join(require('os').tmpdir(), `efb-g34-${loc}.png`) });
        // typing clears the mark and the message; Send is stored
        await p.fill(`[id="${B}_2"]`, fa ? 'ایتالیا' : 'Italy');
        await p.waitForTimeout(500);
        s = await state(p);
        t(`${loc}: filling blank 2 clears its mark and the message`, s.boxes.every((b) => b.inv !== 'true' && !b.desc && !b.sign) && s.msg === '', s);
        answers.length = 0;
        await p.click('#btn_send_efb');
        // QA r7 D3: wait for the answer, not 2.5 s (G3-6 holds a quick send until the minimum time, about 4 s)
        for (let i = 0; i < 200 && !answers.length; i++) await p.waitForTimeout(150);
        t(`${loc}: Send is then stored`, answers.some((a) => a && a.data && a.data.success === true), answers);
      } finally { await ctx.close(); ctl('locale', ''); }
    }
  } finally {
    await browser.close();
    try { W.siteState({ plan: WAS.plan, addons: WAS.addons }); } catch (e) { console.log('restore: ' + e.message); }
  }
  done();
})().catch((e) => { console.error(e); failed++; done(); });
