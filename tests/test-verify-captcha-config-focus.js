/**
 * QA round 7 C3 (G2-4 follow-up): in the e-mail code block, a code request the CAPTCHA service refused for the site's
 * keys (efb_captcha_config) shows the server's neutral sentence in the block's message, and focus goes to that
 * message (it had fallen to <body> because Send is disabled while sending). Other errors that leave focus on <body>
 * get the same: the message is focused so a screen reader reads it and keyboard users stay in the block.
 * Runs public/assets/js/verify-efb.js in Chromium at 375 px, en and fa (RTL), with stub runtime and CAPTCHA. No network.
 *
 * Run: node tests/test-verify-captcha-config-focus.js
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
const SENT = 'The security check is not working on this site right now, so the form cannot be sent. Please try again later.';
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
    for (const [name, answer, want] of [
      ['efb_captcha_config', { success: false, code: 'efb_captcha_config', status: 403, message: SENT }, SENT],
      ['efb_verify_limit', { success: false, code: 'efb_verify_limit', status: 429, message: 'Too many code requests. Try again in 9 min.', retry_after: 540 }, 'Too many code requests. Try again in 9 min.'],
    ]) {
      await p.setContent(page(lang, answer));
      await p.waitForTimeout(200);
      await p.fill('#e1_', 'visitor@example.com');
      await p.focus('#e1_vrf-send');
      await p.keyboard.press('Enter');
      await p.waitForTimeout(500);
      const s = await p.evaluate(() => { const e = document.getElementById('e1_vrf-error'), a = document.activeElement; return { msg: e.textContent, hidden: e.hidden, focus: a ? (a.id || a.tagName) : '', calls: T_.calls, ovf: document.documentElement.scrollWidth - innerWidth }; });
      t(`${lang} ${name}: the request was sent and the sentence is in the block`, s.calls === 1 && s.msg === want && !s.hidden, s);
      t(`${lang} ${name}: focus is on the message, not <body>`, s.focus === 'e1_vrf-error', s.focus);
      t(`${lang} ${name}: no sideways scroll at 375 px`, s.ovf <= 0, s.ovf);
    }
  }
  t('no script errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
