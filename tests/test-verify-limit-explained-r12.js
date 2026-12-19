/**
 * QA r12 V3 (critic r11, decision 22): after "no more codes today" (or a wait), pressing Change put the address back to
 * edit but left Send off with no word why (the sentence was cleared). Now Change keeps the reason next to Send while
 * the limit lasts (role=alert, in the block), for a refused first code and for a refused resend; Send comes back
 * with no sentence once the wait ends. en and fa at 375 px. Runs public/assets/js/verify-efb.js in Chromium, stub fetch.
 *
 * Run: node tests/test-verify-limit-explained-r12.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }

const ROOT = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const DAY = 'You have received the most codes allowed for today. Please try again tomorrow, in 21 h 30 min.';
const SENT = { success: true, challenge_id: 'c1', masked: 'a***@example.com', code_length: 6, resend_after: 1, expires_in: 600 };
const REFUSE = (retry) => ({ success: false, code: 'efb_verify_limit', status: 429, message: DAY, retry_after: retry, limit: 'day' });
function page(lang) {
  const rtl = lang === 'fa';
  return `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>
<div id="body_efb_7"><label for="e1_">Email</label>
<div class="efb efb-vrf-row" id="e1_vrf-row"><input type="email" id="e1_" data-formid="7"><button type="button" class="efb btn efb-vrf-send" id="e1_vrf-send" data-vid="e1" aria-describedby="e1_vrf-status" disabled>Send code</button></div>
<div class="efb efb-vrf" id="e1_vrf" data-vid="e1" data-formid="7" data-channel="email" data-len="6" data-when="filled" data-retype="0" data-countries="">
<div class="efb efb-vrf-status fs-7" id="e1_vrf-status" role="status" aria-live="polite"></div>
<div class="efb efb-vrf-error fs-7 text-danger" id="e1_vrf-error" role="alert"></div>
<div class="efb efb-vrf-box" id="e1_vrf-box" hidden><label for="e1_vrf-code">Verification code</label>
<div class="efb efb-vrf-coderow"><input type="text" id="e1_vrf-code" inputmode="numeric" maxlength="6"><button type="button" id="e1_vrf-check">Verify</button></div>
<div class="efb efb-vrf-actions fs-7"><button type="button" id="e1_vrf-resend" disabled>Resend code</button> <span id="e1_vrf-timer" aria-hidden="true"></span> <button type="button" id="e1_vrf-edit">Change</button></div></div></div></div>
<script>window.T_={q:[]};
window.EFBRuntime={prepare:async function(){return {runtime_token:'rt',nonce:'n',sid:'s'};}};
window.efb_var={rest_url:'/wp-json/',text:{}};
window.fetch=async function(){var a=T_.q.shift();return {ok:true,status:200,json:async function(){return a;}};};</script>
<script>${fs.readFileSync(path.join(ROOT, 'public/assets/js/verify-efb.js'), 'utf8')}</script></body></html>`;
}
const look = (p) => p.evaluate(() => { const $ = (id) => document.getElementById(id); return { err: $('e1_vrf-error').hidden ? '' : $('e1_vrf-error').textContent, send: $('e1_vrf-send').disabled, sendHidden: $('e1_vrf-send').hidden, box: !$('e1_vrf-box').hidden, over: document.documentElement.scrollWidth - innerWidth }; });

(async () => {
  const browser = await launch();
  const ctx = await browser.newContext({ viewport: { width: 375, height: 700 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  for (const lang of ['en', 'fa']) {
    // A. the resend is refused for today, then Change.
    await p.setContent(page(lang));
    await p.waitForTimeout(200);
    await p.evaluate((a) => { T_.q.push(a.s, a.r); }, { s: SENT, r: REFUSE(77400) });
    await p.fill('#e1_', 'a@example.com');
    await p.click('#e1_vrf-send');
    await p.waitForTimeout(1600);
    await p.click('#e1_vrf-resend');
    await p.waitForTimeout(400);
    await p.click('#e1_vrf-edit');
    await p.waitForTimeout(200);
    let s = await look(p);
    t(`${lang} resend refused for today, then Change: Send is off`, s.send === true && !s.sendHidden && !s.box, s);
    t(`${lang} resend refused for today, then Change: the reason stays next to it`, s.err === DAY, s);
    t(`${lang}: no sideways scroll at 375 px`, s.over <= 0, s.over);
    // B. the first code is refused for today (a short limit here: 2 s), then Change; the sentence goes when it ends.
    await p.setContent(page(lang));
    await p.waitForTimeout(200);
    await p.evaluate((a) => { T_.q.push(a.r); }, { r: REFUSE(2) });
    await p.fill('#e1_', 'a@example.com');
    await p.click('#e1_vrf-send');
    await p.waitForTimeout(400);
    await p.evaluate(() => document.getElementById('e1_vrf-edit').click());
    await p.waitForTimeout(200);
    s = await look(p);
    t(`${lang} first code refused, then Change: Send off with the reason`, s.send === true && s.err === DAY, s);
    await p.waitForTimeout(2300);
    s = await look(p);
    t(`${lang} when the limit ends: Send is on again and the old sentence is gone`, s.send === false && s.err === '', s);
  }
  t('no script errors', errs.length === 0, errs);
  if (process.env.EFB_SHOTS) {
    await p.setContent(page('fa'));
    await p.waitForTimeout(200);
    await p.evaluate((a) => { T_.q.push(a.s, a.r); }, { s: SENT, r: REFUSE(77400) });
    await p.fill('#e1_', 'a@example.com');
    await p.click('#e1_vrf-send');
    await p.waitForTimeout(1600);
    await p.click('#e1_vrf-resend');
    await p.waitForTimeout(400);
    await p.click('#e1_vrf-edit');
    await p.waitForTimeout(200);
    await p.screenshot({ path: path.join(process.env.EFB_SHOTS, 'v3-change-after-day-limit-fa-375.png') });
  }
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
