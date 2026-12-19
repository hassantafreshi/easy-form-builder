/**
 * QA r13 V3 (critic r12, decisions 22 and 23): two ways a visitor was left with a code they could not use.
 *  A. A resend that needs a new CAPTCHA solve (the form's widget pass ran out or expired) sent the field to "idle"
 *     while the code box stayed on screen: Verify then did nothing and said nothing (check() runs only in
 *     code_sent). Now the field stays "code sent": the sentence asks for the security check, the code the visitor
 *     has still verifies against the same challenge, and once the check is solved the resend goes on by itself.
 *  B. After a refused resend (the daily limit), Change hid the code box and went to idle; typing the same address
 *     back did not bring it back and Send stayed off until the limit ended, so the still-valid code was lost (and
 *     the entry with it). Now, while that code is valid, the same address brings the box back ("code sent") and the
 *     code verifies; another address does not.
 *  C. The lock sentence shown after Change (Send is off and cannot take focus) is linked to the field with
 *     aria-describedby, so a screen reader says why when the visitor is on the field.
 * en and fa (RTL), 375 px, no sideways scroll, no script errors. Runs public/assets/js/verify-efb.js in Chromium,
 * stub fetch and a stub widget CAPTCHA.
 *
 * Run: node tests/test-verify-stuck-code-r13.js   (EFB_SHOTS=<dir> for screenshots)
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
const SENT = { success: true, challenge_id: 'c1', masked: 'a***@example.com', code_length: 6, resend_after: 1, expires_in: 600, attempts_left: 5 };
function page(lang, captcha) {
  const rtl = lang === 'fa';
  return `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>
<div id="body_efb_7"><label for="e1_">Email</label>
<div class="efb efb-vrf-row" id="e1_vrf-row"><input type="email" id="e1_" data-formid="7" aria-describedby="e1_vrf-status"><button type="button" class="efb btn efb-vrf-send" id="e1_vrf-send" data-vid="e1" aria-describedby="e1_vrf-status" disabled>Send code</button></div>
<div class="efb efb-vrf" id="e1_vrf" data-vid="e1" data-formid="7" data-channel="email" data-len="6" data-when="filled" data-retype="0" data-countries="">
<div class="efb efb-vrf-status fs-7" id="e1_vrf-status" role="status" aria-live="polite"></div>
<div class="efb efb-vrf-error fs-7 text-danger" id="e1_vrf-error" role="alert"></div>
<div class="efb efb-vrf-box" id="e1_vrf-box" hidden><label for="e1_vrf-code">Verification code</label>
<div class="efb efb-vrf-coderow"><input type="text" id="e1_vrf-code" inputmode="numeric" maxlength="6" aria-describedby="e1_vrf-status e1_vrf-error"><button type="button" id="e1_vrf-check">Verify</button></div>
<div class="efb efb-vrf-actions fs-7"><button type="button" id="e1_vrf-resend" disabled>Resend code</button> <span id="e1_vrf-timer" aria-hidden="true"></span> <button type="button" id="e1_vrf-edit">Change</button></div></div></div>
${captcha ? '<div class="efb-captcha-box" tabindex="-1"><div class="efb efb-captcha" data-provider="hcaptcha" data-formid="7" style="width:300px;height:70px;background:#eee">[widget]</div></div>' : ''}
<button id="btn_send_efb" type="button">Send</button></div>
<script>window.T_={q:{send:[],check:[]},calls:[]};
window.EFBRuntime={prepare:async function(){return {runtime_token:'rt',nonce:'n',sid:'s'};}};
window.efb_var={rest_url:'/wp-json/',text:{},wp_lan:'${rtl ? 'fa_IR' : 'en_US'}'};
${captcha ? "window.EFBCaptcha={isInvisible:function(){return false;},needsWidgetToken:function(){return true;},beforeSend:async function(){return true;},reset:function(){},message:function(){},render:function(){return true;},scan:function(){}};" : ''}
window.fetch=async function(u,o){var r=/verify\\/check/.test(u)?'check':'send';var b={};try{b=JSON.parse(o.body);}catch(e){}T_.calls.push({r:r,b:b});var a=T_.q[r].shift();
 if(a==='throw')throw new TypeError('Failed to fetch');return {ok:true,status:200,json:async function(){return a;}};};</script>
<script>${fs.readFileSync(path.join(ROOT, 'public/assets/js/verify-efb.js'), 'utf8')}</script></body></html>`;
}
const look = (p) => p.evaluate(() => {
  const $ = (id) => document.getElementById(id), a = document.activeElement;
  return { state: $('e1_vrf').getAttribute('data-state'), box: !$('e1_vrf-box').hidden, ro: $('e1_').readOnly, err: $('e1_vrf-error').hidden ? '' : $('e1_vrf-error').textContent,
    resendOn: !$('e1_vrf-resend').hidden && !$('e1_vrf-resend').disabled, timer: $('e1_vrf-timer').textContent, focus: a ? (a.id || a.className) : '', sendHidden: $('e1_vrf-send').hidden, sendOff: $('e1_vrf-send').disabled,
    status: $('e1_vrf-status').textContent, over: document.documentElement.scrollWidth - innerWidth, desc: $('e1_').getAttribute('aria-describedby') || '',
    calls: T_.calls.map((c) => c.r + ':' + (c.b.challenge_id || '') + (c.b.captcha_pass ? 'pass' : c.b.captcha ? 'tok' : '')) };
});
// Types the code (a hidden box is typed into too: a test that finds it hidden still reports, not hangs).
const typeCode = (p) => p.evaluate(() => { const el = document.getElementById('e1_vrf-code'); el.value = '123456'; el.dispatchEvent(new Event('input', { bubbles: true })); });
// The accessible description Chromium computes for a node (what a screen reader says after the name).
async function description(p, selector) {
  const cdp = await p.context().newCDPSession(p);
  const { root } = await cdp.send('DOM.getDocument');
  const { nodeId } = await cdp.send('DOM.querySelector', { nodeId: root.nodeId, selector });
  const { nodes } = await cdp.send('Accessibility.getPartialAXTree', { nodeId, fetchRelatives: false });
  const n = nodes.find((x) => !x.ignored) || nodes[0];
  return n && n.description ? String(n.description.value) : '';
}

(async () => {
  const browser = await launch();
  const ctx = await browser.newContext({ viewport: { width: 375, height: 700 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  const SHOTS = process.env.EFB_SHOTS || '';
  for (const lang of ['en', 'fa']) {
    /* A. a resend that needs a new CAPTCHA solve */
    {
      const tag = `${lang} A (resend needs a new security check)`;
      await p.setContent(page(lang, true));
      await p.waitForTimeout(200);
      await p.evaluate((a) => { T_.q.send.push(Object.assign({}, a, { captcha_pass: 'efbvp1.abc', captcha_pass_ttl: 31 })); T_.q.check.push({ success: true, token: 'tok1' }); document.dispatchEvent(new CustomEvent('efb:captcha', { detail: { formId: 7, token: 'solved1' } })); }, SENT);
      await p.fill('#e1_', 'a@example.com');
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(1800); // the resend wait ends; the pass has run out
      const s0 = await look(p);
      t(`${tag}: set-up: the first code was sent, Resend offered`, s0.state === 'code_sent' && s0.box && s0.resendOn, s0);
      await p.focus('#e1_vrf-resend');
      await p.keyboard.press('Enter');
      await p.waitForTimeout(400);
      const s = await look(p);
      t(`${tag}: the field stays "code sent" with the code box open`, s.state === 'code_sent' && s.box && s.ro, s);
      t(`${tag}: the sentence asks for the security check, in the block`, /security check/i.test(s.err), s.err);
      t(`${tag}: the "code sent" line is still there`, /a\*\*\*@example\.com/.test(s.status), s.status);
      t(`${tag}: no code request went out without the check`, s.calls.filter((c) => c.startsWith('send')).length === 1, s.calls);
      if (SHOTS && lang === 'fa') await p.screenshot({ path: path.join(SHOTS, 'v3-captcha-resend-fa-375.png') });
      await typeCode(p);
      await p.waitForTimeout(500);
      const v = await look(p);
      t(`${tag}: the code the visitor has verifies against the same challenge`, v.calls.filter((c) => c.startsWith('check')).join() === 'check:c1' && v.state === 'verified', v);
      // Solving the check instead: the resend goes on by itself.
      await p.setContent(page(lang, true));
      await p.waitForTimeout(200);
      await p.evaluate((a) => { T_.q.send.push(Object.assign({}, a, { captcha_pass: 'efbvp1.abc', captcha_pass_ttl: 31 }), Object.assign({}, a, { challenge_id: 'c2' })); document.dispatchEvent(new CustomEvent('efb:captcha', { detail: { formId: 7, token: 'solved1' } })); }, SENT);
      await p.fill('#e1_', 'a@example.com');
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(1800);
      await p.click('#e1_vrf-resend');
      await p.waitForTimeout(300);
      await p.evaluate(() => document.dispatchEvent(new CustomEvent('efb:captcha', { detail: { formId: 7, token: 'solved2' } })));
      await p.waitForTimeout(400);
      const r = await look(p);
      t(`${tag}: once the check is solved the resend goes on (a new code, "code sent")`, r.calls.filter((c) => c.startsWith('send')).length === 2 && r.state === 'code_sent' && r.box && r.err === '', r);
    }
    /* B + C. Change after a refused resend, then the same address again */
    {
      const tag = `${lang} B (Change after a refused resend)`;
      await p.setContent(page(lang, false));
      await p.waitForTimeout(200);
      await p.evaluate((a) => { T_.q.send.push(a.sent, a.refusal); T_.q.check.push({ success: true, token: 'tok1' }); }, { sent: SENT, refusal: { success: false, code: 'efb_verify_limit', status: 429, message: DAY, retry_after: 77400, limit: 'day' } });
      await p.fill('#e1_', 'a@example.com');
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(1600);
      await p.click('#e1_vrf-resend');
      await p.waitForTimeout(400);
      await p.click('#e1_vrf-edit');
      await p.waitForTimeout(200);
      const c0 = await look(p);
      t(`${tag}: after Change the lock sentence is shown and Send is off`, c0.err === DAY && c0.sendOff && !c0.box, c0);
      t(`${tag} C: the field's aria-describedby includes the lock sentence`, c0.desc.split(/\s+/).includes('e1_vrf-error'), c0.desc);
      const d = await description(p, '#e1_');
      t(`${tag} C: a screen reader on the field hears why (accessible description)`, d.indexOf(DAY) !== -1, d);
      if (SHOTS && lang === 'fa') await p.screenshot({ path: path.join(SHOTS, 'v3-change-locked-fa-375.png') });
      await p.fill('#e1_', 'other@example.com');
      await p.waitForTimeout(150);
      const o = await look(p);
      t(`${tag}: another address does not bring the code box back`, !o.box && o.state === 'idle', o);
      await p.fill('#e1_', 'a@example.com');
      await p.waitForTimeout(200);
      const b = await look(p);
      t(`${tag}: the same address again brings the code box back ("code sent", address kept)`, b.state === 'code_sent' && b.box && b.ro && b.sendHidden, b);
      t(`${tag}: … and says the code is still the one sent`, /a\*\*\*@example\.com/.test(b.status), b.status);
      if (SHOTS && lang === 'fa') await p.screenshot({ path: path.join(SHOTS, 'v3-change-back-fa-375.png') });
      await typeCode(p);
      await p.waitForTimeout(500);
      const v = await look(p);
      t(`${tag}: the still-valid code verifies (same challenge)`, v.calls.filter((c) => c.startsWith('check')).join() === 'check:c1' && v.state === 'verified', v);
      t(`${tag}: no sideways scroll at 375 px`, v.over <= 0, v.over);
    }
  }
  t('no script errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
