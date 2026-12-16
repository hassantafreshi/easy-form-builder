/**
 * Not a test. The page of test-captcha-message-browser.js and test-captcha-expiry-browser.js (QA round 6, G2-1/G2-2):
 * the shipped captcha-efb.js, style-efb.css and the live region of includes/class-Emsfb-captcha.php's box_html(), four
 * boxes with fake adapters (fakebox: a box to tick; fakeauto: config auto, runs by itself; fakeinv: ex, runs on send);
 * each adapter logs "render|execute|reset <id>" in window.log and keeps its callbacks in window.cbs[<id>].
 */
'use strict';
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');

const RUNTIME = fs.readFileSync(path.join(ROOT, 'public/assets/js/captcha-efb.js'), 'utf8');
const CSS = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/style-efb.css'), 'utf8');
const PHP = fs.readFileSync(path.join(ROOT, 'includes/class-Emsfb-captcha.php'), 'utf8');
const VERIFY = fs.readFileSync(path.join(ROOT, 'public/assets/js/verify-efb.js'), 'utf8');

let passed = 0, failed = 0;
const t = (name, actual, expected) => {
  const a = JSON.stringify(actual), e = JSON.stringify(expected);
  if (a === e) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + '\n  expected: ' + e + '\n  actual:   ' + a); }
};

// The live region exactly as box_html() prints it (%1$s = the box id).
const msgTag = (PHP.match(/<small class="[^"]*efb-captcha-msg[^"]*"[^>]*><\/small>/) || [''])[0].replace(/%1\$s/g, 'B');

function box(id, provider, cfg) {
  const c = JSON.stringify(Object.assign({ p: provider, k: 'site-key-' + id }, cfg)).replace(/"/g, '&quot;');
  return '<div class="efb row mx-0 efb-captcha-box" id="' + id + '" tabindex="-1" data-formid="' + id.slice(1) + '" role="group">'
    + '<div class="efb efb-captcha" data-provider="' + provider + '" data-sitekey="k" data-formid="' + id.slice(1) + '" data-ctx="form" data-efb-captcha="' + c + '"></div>'
    + msgTag.replace(/id="B-m"/, 'id="' + id + '-m"') + '</div>';
}

function html(dir) {
  return '<!doctype html><html lang="' + (dir === 'rtl' ? 'fa' : 'en') + '" dir="' + dir + '"><head><meta charset="utf-8"><style>' + CSS + '</style></head>'
    + '<body style="background:#fff;color:#212529;font:16px sans-serif"><input id="name" aria-label="Name">'
    + box('b1', 'fakebox', { kind: 'widget' }) + box('b2', 'fakeauto', { kind: 'widget', auto: 1 }) + box('b3', 'fakeinv', { kind: 'widget', ex: 1 }) + box('b4', 'fakeauto', { kind: 'widget', auto: 1 })
    + '<script>window.efb_captcha_cfg = { action: "efb_submit", text: { captchaExpired: "The check expired. Please complete it again.", captchaLoading: "Loading the security check…", captchaFailed: "The security check could not be completed. Please try again." } };'
    + 'window.log = []; window.cbs = {};'
    + 'function fake(id) { return { ready: function () { return true; }, render: function (el, c, cb) { var w = id + el.getAttribute("data-formid"); window.cbs[w] = cb; log.push("render " + w); return w; },'
    + ' execute: function (w) { log.push("execute " + w); }, reset: function (w) { log.push("reset " + w); } }; }'
    + '</script><script>' + RUNTIME + '</script>'
    + '<script>EFBCaptcha.provider("fakebox", fake("fakebox")); EFBCaptcha.provider("fakeauto", fake("fakeauto")); EFBCaptcha.provider("fakeinv", fake("fakeinv")); EFBCaptcha.scan();</script>'
    + '</body></html>';
}

function lum(rgb) {
  const v = rgb.match(/\d+(\.\d+)?/g).slice(0, 3).map(Number).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); });
  return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
}
const contrast = (a, b) => { const x = lum(a), y = lum(b); return Math.round(((Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05)) * 100) / 100; };


async function open(browser, dir) {
  const p = await browser.newPage();
  p.errors = [];
  p.on('pageerror', (e) => p.errors.push(String(e)));
  await p.setContent(html(dir));
  p.state = (id) => p.evaluate((id) => {
    const m = document.querySelector('#' + id + ' .efb-captcha-msg'), cs = getComputedStyle(m), b = getComputedStyle(m, '::before');
    return { text: m.textContent, role: m.getAttribute('role'), live: m.getAttribute('aria-live'), color: cs.color, shown: cs.display !== 'none', mark: b.content, markBg: b.backgroundColor, markFg: b.color, align: cs.textAlign };
  }, id);
  p.say = (id, text, kind) => p.evaluate(([id, text, kind]) => EFBCaptcha.message(document.querySelector('#' + id + ' .efb-captcha'), text, kind), [id, text, kind]);
  return p;
}
/** Chromium as tests/wp-env.js finds it (EFB_CHROMIUM, Playwright's own, /opt/pw-browsers), without the test site. */
async function launch() {
  let chromium;
  try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) { /* the browsers of another Playwright version below */ }
  const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
  const exes = [path.join(base, 'chromium')].concat(fs.existsSync(base) ? fs.readdirSync(base).filter((x) => /^chromium_headless_shell-\d+$/.test(x)).sort().reverse().map((d) => path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell')) : []);
  for (const exe of exes) if (fs.existsSync(exe)) { try { return await chromium.launch({ executablePath: exe }); } catch (e) { /* next */ } }
  console.log('[SKIP] no Chromium found (set EFB_CHROMIUM)');
  process.exit(0);
}
const shot = (name) => path.join(process.env.EFB_SHOTS || require('os').tmpdir(), name);
module.exports = { t, done: () => { console.log('\nRESULTS: ' + passed + ' passed, ' + failed + ' failed'); process.exit(failed ? 1 : 0); }, open, launch, contrast, shot, VERIFY, msgTag };
