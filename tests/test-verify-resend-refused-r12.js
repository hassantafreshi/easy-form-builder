/**
 * QA r12 V1 (critics r11, decisions 22 and 23): a refused resend took away the code the visitor already had.
 * verify-efb.js moved code_sent -> sending -> error on the refusal, and check() works only in code_sent, so Verify
 * did nothing (no message) while the code was still valid on the server: the form could not be sent until the next
 * day, and the entry was lost. The server refuses a resend (wait, daily limit, its CAPTCHA, the network) BEFORE it
 * replaces the pending code (Verification::send_code(): limits, then supersede()), so that code still works.
 * Now, after such a refusal (and after a network error):
 *  - the refusal sentence is shown in the block (role=alert), focus goes to the code box;
 *  - the code box stays open, the address stays as it was, the field stays "code sent";
 *  - typing the code checks it against the SAME challenge and the field is verified;
 *  - Resend comes back when the wait ends (a countdown for a wait, at once after a network error).
 * A refusal that ends the pending code (the provider failed after a new code was made, locked) does not keep it.
 * en and fa (RTL); 375 px; no sideways scroll. Runs public/assets/js/verify-efb.js in Chromium, stub fetch.
 *
 * Run: node tests/test-verify-resend-refused-r12.js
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
const WAIT = 'Too many code requests. Please try again in 9 min.';
const FAILED = 'We could not send the code. Please try again shortly.';
const SENT = { success: true, challenge_id: 'c1', masked: 'a***@example.com', code_length: 6, resend_after: 1, expires_in: 600, attempts_left: 5 };
function page(lang) {
  const rtl = lang === 'fa';
  return `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>
<div id="body_efb_7"><label for="e1_">Email</label>
<div class="efb efb-vrf-row" id="e1_vrf-row"><input type="email" id="e1_" data-formid="7"><button type="button" class="efb btn efb-vrf-send" id="e1_vrf-send" data-vid="e1" aria-describedby="e1_vrf-status" disabled>Send code</button></div>
<div class="efb efb-vrf" id="e1_vrf" data-vid="e1" data-formid="7" data-channel="email" data-len="6" data-when="filled" data-retype="0" data-countries="">
<div class="efb efb-vrf-status fs-7" id="e1_vrf-status" role="status" aria-live="polite"></div>
<div class="efb efb-vrf-error fs-7 text-danger" id="e1_vrf-error" role="alert"></div>
<div class="efb efb-vrf-box" id="e1_vrf-box" hidden><label for="e1_vrf-code">Verification code</label>
<div class="efb efb-vrf-coderow"><input type="text" id="e1_vrf-code" inputmode="numeric" maxlength="6" aria-describedby="e1_vrf-status e1_vrf-error"><button type="button" id="e1_vrf-check">Verify</button></div>
<div class="efb efb-vrf-actions fs-7"><button type="button" id="e1_vrf-resend" disabled>Resend code</button> <span id="e1_vrf-timer" aria-hidden="true"></span> <button type="button" id="e1_vrf-edit">Change</button></div></div></div>
<button id="btn_send_efb" type="button">Send</button></div>
<script>window.T_={q:{send:[],check:[]},calls:[]};
window.EFBRuntime={prepare:async function(){return {runtime_token:'rt',nonce:'n',sid:'s'};}};
window.efb_var={rest_url:'/wp-json/',text:{},wp_lan:'${rtl ? 'fa_IR' : 'en_US'}'};
window.fetch=async function(u,o){var r=/verify\\/check/.test(u)?'check':'send';var b={};try{b=JSON.parse(o.body);}catch(e){}T_.calls.push({r:r,b:b});var a=T_.q[r].shift();
 if(a==='throw')throw new TypeError('Failed to fetch');return {ok:true,status:200,json:async function(){return a;}};};</script>
<script>${fs.readFileSync(path.join(ROOT, 'public/assets/js/verify-efb.js'), 'utf8')}</script></body></html>`;
}
const look = (p) => p.evaluate(() => {
  const $ = (id) => document.getElementById(id), a = document.activeElement;
  return { state: $('e1_vrf').getAttribute('data-state'), box: !$('e1_vrf-box').hidden, ro: $('e1_').readOnly, err: $('e1_vrf-error').hidden ? '' : $('e1_vrf-error').textContent,
    resendOn: !$('e1_vrf-resend').hidden && !$('e1_vrf-resend').disabled, timer: $('e1_vrf-timer').textContent, focus: a ? a.id : '', sendHidden: $('e1_vrf-send').hidden,
    status: $('e1_vrf-status').textContent, over: document.documentElement.scrollWidth - innerWidth, calls: T_.calls.length };
});

(async () => {
  const browser = await launch();
  const ctx = await browser.newContext({ viewport: { width: 375, height: 700 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  const cases = [
    // [name, the refusal, the message expected, Resend at once?, the code still works?]
    ['daily limit', { success: false, code: 'efb_verify_limit', status: 429, message: DAY, retry_after: 77400, limit: 'day' }, DAY, false, true],
    ['short wait', { success: false, code: 'efb_verify_cooldown', status: 429, message: WAIT, retry_after: 540 }, WAIT, false, true],
    ['network error', 'throw', FAILED, true, true],
    ['the provider failed (a new code had replaced it)', { success: false, code: 'efb_verify_provider', status: 502, message: FAILED }, FAILED, true, false],
  ];
  for (const lang of ['en', 'fa']) {
    for (const [name, refusal, msg, resendNow, keeps] of cases) {
      const tag = `${lang} ${name}`;
      await p.setContent(page(lang));
      await p.waitForTimeout(200);
      await p.evaluate((a) => { T_.q.send.push(a.sent, a.refusal); T_.q.check.push({ success: true, token: 'tok1' }); }, { sent: SENT, refusal });
      await p.fill('#e1_', 'a@example.com');
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(1600); // the 1 s resend wait ends
      const s0 = await look(p);
      if (lang === 'en' && name === 'daily limit') t('set-up: the first code was sent and Resend is offered', s0.state === 'code_sent' && s0.box && s0.resendOn, s0);
      await p.focus('#e1_vrf-resend');
      await p.keyboard.press('Enter');
      await p.waitForTimeout(500);
      const s = await look(p);
      t(`${tag}: the refusal is said in the block`, s.err === msg, s);
      if (keeps) {
        t(`${tag}: the field is still "code sent" (the code box stays open, the address unchanged)`, s.state === 'code_sent' && s.box && s.ro && s.sendHidden, s);
        t(`${tag}: focus goes to the code box (the visitor types the code they have)`, s.focus === 'e1_vrf-code', s.focus);
        t(`${tag}: Resend ${resendNow ? 'can be pressed again at once' : 'waits (a countdown shows when it comes back)'}`, resendNow ? s.resendOn : (!s.resendOn && /[0-9\u06f0-\u06f9]/.test(s.timer)), s);
        t(`${tag}: the "code sent" line is still there`, /a\*\*\*@example\.com/.test(s.status), s.status);
        await p.fill('#e1_vrf-code', '123456');
        await p.waitForTimeout(500);
        const v = await look(p);
        const chk = await p.evaluate(() => T_.calls.filter((c) => c.r === 'check').map((c) => c.b.challenge_id));
        t(`${tag}: the code they already have is checked against the same challenge`, chk.length === 1 && chk[0] === 'c1', chk);
        t(`${tag}: … and the field is verified`, v.state === 'verified', v);
      } else {
        t(`${tag}: the old code is gone on the server, so the field is not left waiting for it`, s.state === 'error' && !s.box, s);
      }
      t(`${tag}: no sideways scroll at 375 px`, s.over <= 0, s.over);
    }
  }
  t('no script errors', errs.length === 0, errs);
  if (process.env.EFB_SHOTS) {
    await p.setContent(page('fa'));
    await p.waitForTimeout(200);
    await p.evaluate((a) => { T_.q.send.push(a.sent, a.refusal); }, { sent: SENT, refusal: cases[0][1] });
    await p.fill('#e1_', 'a@example.com');
    await p.click('#e1_vrf-send');
    await p.waitForTimeout(1600);
    await p.click('#e1_vrf-resend');
    await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(process.env.EFB_SHOTS, 'v1-resend-refused-fa-375.png') });
  }
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
