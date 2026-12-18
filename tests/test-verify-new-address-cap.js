/**
 * QA round 11 V1 (owner): the session's daily cap of verification codes, on the visitor's page.
 *  - The 4th NEW address of the day is refused with the server's sentence ("a new address cannot get a code today,
 *    one that already received a code still can"): Send stays off for that address only, so the visitor can go back
 *    to an address that already received a code and press Send at once (it was locked for the whole day before).
 *  - "No more codes today" (limit "day") keeps Send off for every address until the wait ends.
 *  - A short wait (limit "wait", or none: an older server) keeps the old behaviour: Send off until the wait ends.
 *  - The sentence is in the block and has focus (screen reader, keyboard); no sideways scroll at 375 px; en and fa (RTL).
 * Runs public/assets/js/verify-efb.js in Chromium with stub runtime and CAPTCHA. No network.
 *
 * Run: node tests/test-verify-new-address-cap.js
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
const NEW = 'A new address or number cannot get a code today. You can still request a code for one that already received a code.';
const DAY = 'You have received the most codes allowed for today. Please try again tomorrow, in 21 h 30 min.';
const WAIT = 'Too many code requests. Please try again in 9 min.';
function page(lang, answer) {
  const rtl = lang === 'fa';
  return `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>
<div id="body_efb_7"><label for="e1_">Email</label>
<div class="efb efb-vrf-row" id="e1_vrf-row"><input type="email" id="e1_" data-formid="7"><button type="button" class="efb btn efb-vrf-send" id="e1_vrf-send" data-vid="e1" aria-describedby="e1_vrf-status" disabled>Send code</button></div>
<div class="efb efb-vrf" id="e1_vrf" data-vid="e1" data-formid="7" data-channel="email" data-len="6" data-when="filled" data-retype="0" data-countries="">
<div class="efb efb-vrf-status fs-7" id="e1_vrf-status" role="status" aria-live="polite"></div>
<div class="efb efb-vrf-error fs-7 text-danger" id="e1_vrf-error" role="alert"></div><div class="efb efb-vrf-box" id="e1_vrf-box" hidden><input id="e1_vrf-code"></div></div>
<div class="efb-captcha-box" tabindex="-1"><div class="efb efb-captcha" data-provider="hcaptcha" data-formid="7"></div></div></div>
<script>window.T_={answer:${JSON.stringify(answer)},calls:0};
window.EFBRuntime={prepare:async function(){return {runtime_token:'rt',nonce:'n',sid:'s'};}};
window.EFBCaptcha={isInvisible:function(){return true;},otpToken:async function(){return 'tok';},reset:function(){}};
window.efb_var={rest_url:'/wp-json/',text:{}};
window.fetch=async function(){T_.calls++;return {ok:true,status:200,json:async function(){return T_.answer;}};};</script>
<script>${fs.readFileSync(path.join(ROOT, 'public/assets/js/verify-efb.js'), 'utf8')}</script></body></html>`;
}
(async () => {
  const browser = await launch();
  const ctx = await browser.newContext({ viewport: { width: 375, height: 700 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  for (const lang of ['en', 'fa']) {
    for (const [name, answer, otherOn] of [
      ['new_address', { success: false, code: 'efb_verify_limit', status: 429, message: NEW, retry_after: 77400, limit: 'new_address' }, true],
      ['day', { success: false, code: 'efb_verify_limit', status: 429, message: DAY, retry_after: 77400, limit: 'day' }, false],
      ['wait', { success: false, code: 'efb_verify_limit', status: 429, message: WAIT, retry_after: 540, limit: 'wait' }, false],
      ['no limit kind (older server)', { success: false, code: 'efb_verify_limit', status: 429, message: WAIT, retry_after: 540 }, false],
    ]) {
      await p.setContent(page(lang, answer));
      await p.waitForTimeout(200);
      await p.fill('#e1_', 'fourth@example.com');
      await p.focus('#e1_vrf-send');
      await p.keyboard.press('Enter');
      await p.waitForTimeout(500);
      const s = await p.evaluate(() => { const e = document.getElementById('e1_vrf-error'), a = document.activeElement; return { msg: e.textContent, hidden: e.hidden, focus: a ? (a.id || a.tagName) : '', calls: T_.calls, send: document.getElementById('e1_vrf-send').disabled, ovf: document.documentElement.scrollWidth - innerWidth }; });
      t(`${lang} ${name}: the server's sentence is in the block`, s.calls === 1 && s.msg === answer.message && !s.hidden, s);
      t(`${lang} ${name}: focus is on the message`, s.focus === 'e1_vrf-error', s.focus);
      t(`${lang} ${name}: Send is off for the refused address`, s.send === true, s.send);
      t(`${lang} ${name}: no sideways scroll at 375 px`, s.ovf <= 0, s.ovf);
      await p.fill('#e1_', 'first@example.com');
      await p.waitForTimeout(100);
      const on = await p.evaluate(() => !document.getElementById('e1_vrf-send').disabled);
      t(`${lang} ${name}: back to an address already sent a code, Send is ${otherOn ? 'on' : 'still off'}`, on === otherOn, on);
      if (otherOn) {
        await p.fill('#e1_', 'fourth@example.com');
        await p.waitForTimeout(100);
        t(`${lang} ${name}: typing the refused address again turns Send off again`, await p.evaluate(() => document.getElementById('e1_vrf-send').disabled), true);
        await p.evaluate(() => { T_.answer = { success: true, challenge_id: 'c1', masked: 'f***@example.com', code_length: 6, resend_after: 60, expires_in: 600 }; });
        await p.fill('#e1_', 'first@example.com');
        await p.click('#e1_vrf-send', { timeout: 2000 }).catch(() => {});
        await p.waitForTimeout(400);
        const calls = await p.evaluate(() => T_.calls);
        t(`${lang} ${name}: … and the code to the address already used is requested`, calls === 2, calls);
      }
    }
  }
  t('no script errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
