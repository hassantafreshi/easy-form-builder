/**
 * The whole stack, in a browser: pick a dropdown option, submit, and check that
 * all four rule collections acted — the field rule revealed and required a
 * field, the notification rule sent a real email, the confirmation rule replaced
 * the thank-you screen, and the webhook rule called a real endpoint.
 *
 * This is the end-to-end proof for the option-id defect: before 2026-08-21 the
 * three non-field collections compared the option's id_ against its visible
 * text, so choosing "Enterprise" produced no email, the default thank-you, and
 * no webhook — while the field rule on the identical condition worked.
 *
 * Seed first:  C:\xampp\php\php.exe tests/seed-conditional-scopes-e2e-form.php
 * Run:         node tests/test-conditional-scopes-e2e-browser.js
 *
 * The Conditional Logic add-on (vendor/logic of the plugin the site runs): when the site has none, the run links
 * it from EFB_LOGIC_DIR, EFB_ADDONS_REPO/logic, EFB_VENDORES_DIR/logic or the add-ons repository beside this core
 * (../vendores-efb/logic) and removes that link at the end; with none of them it is a [SKIP] with the reason. It
 * never switches the add-on on without its files (QA r12 T2: the page then had no form, the run crashed, and the
 * site's add-on recovery could download a vendor/logic into the checkout that turned the pure suite red).
 */

'use strict';

const fs = require('fs');
const path = require('path');
const { chromium } = require(path.join(__dirname, '../node_modules/playwright'));
const wpEnv = require('./wp-env');

const URL = process.env.EFB_SCOPES_E2E_URL || wpEnv.url() + '/efb-scopes-e2e/';
// QA r8 D1: a run seeds the form with its own catcher log (webhook-catcher.php ?log=<name>), so other checkouts or sites
// sharing the folder cannot wipe or add deliveries; a page prepared by hand keeps the shared log.
const HOOK_NAME = process.env.EFB_SCOPES_E2E_URL ? '' : 'scopes-' + process.pid + '-' + Date.now().toString(36);
// QA r9 B4: the same for the captured mails: a run's own folder (its capture installed and removed by the run).
const MAIL_DIR = path.join(__dirname, '../../../efb-mail-capture' + (HOOK_NAME ? '-' + HOOK_NAME : ''));
const HOOK_LOG = path.join(__dirname, '../../../efb-webhook-catcher' + (HOOK_NAME ? '-' + HOOK_NAME : '') + '.log');

let pass = 0, fail = 0;
function test(label, actual, expected) {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  if (ok) { pass++; console.log('[PASS] ' + label); }
  else {
    fail++;
    console.log('[FAIL] ' + label);
    console.log('  Expected: ' + JSON.stringify(expected));
    console.log('  Actual:   ' + JSON.stringify(actual));
  }
}

function readAll(dir) {
  if (!fs.existsSync(dir)) return '';
  return fs.readdirSync(dir).filter(f => f.endsWith('.html'))
    .map(f => fs.readFileSync(path.join(dir, f), 'utf8')).join('\n');
}
function clearMail() {
  if (!fs.existsSync(MAIL_DIR)) return;
  fs.readdirSync(MAIL_DIR).filter(f => f.endsWith('.html'))
    .forEach(f => { try { fs.unlinkSync(path.join(MAIL_DIR, f)); } catch (e) {} });
}
function clearHooks() { try { fs.writeFileSync(HOOK_LOG, ''); } catch (e) {} }
function hookLog() { try { return fs.readFileSync(HOOK_LOG, 'utf8'); } catch (e) { return ''; } }
/** QA r7 D3: the notification can leave a moment after the answer (a background send): wait for it, up to 20 s. */
async function mailFor(page, who) { for (let i = 0; i < 100 && readAll(MAIL_DIR).indexOf(who) === -1; i++) await page.waitForTimeout(200); return readAll(MAIL_DIR); }
/** QA r8 D1: the webhook reaches the catcher in its own request, which can land after the answer and the e-mail (a busy
 * or single PHP worker): wait for the delivery that carries `who`, up to 20 s. Returns the log's lines about `who`. */
async function hooksFor(page, who, ms = 20000) {
  const about = () => hookLog().split('\n').filter((l) => l.indexOf(who) !== -1).join('\n');
  for (let t = 0; t < ms && !about(); t += 200) await page.waitForTimeout(200);
  return about();
}

/**
 * QA r12 T2: the Conditional Logic add-on in the site's plugin folder before the page loads. Returns
 * { undo } (undo removes only what this run put there), or { skip: '<reason>' }.
 */
const LOGIC_FILE = path.join('logic', 'class-Emsfb-logic-validator.php'); // the file the core's add-on catalog checks
function logicAddon() {
  const plugin = path.join(wpEnv.root(), 'wp-content', 'plugins', 'easy-form-builder');
  const vendor = path.join(plugin, 'vendor');
  const dir = path.join(vendor, 'logic');
  if (fs.existsSync(path.join(dir, LOGIC_FILE))) return { undo: () => {} };
  let there = false;
  try { fs.lstatSync(dir); there = true; } catch (e) { /* none */ }
  if (there) return { skip: 'the Conditional Logic add-on folder ' + dir + ' has no ' + LOGIC_FILE + ' (a broken link or an unfinished copy): fix or remove it, then run again' };
  const real = (p) => { try { return fs.realpathSync(p); } catch (e) { return ''; } };
  const from = [process.env.EFB_LOGIC_DIR,
    process.env.EFB_ADDONS_REPO && path.join(process.env.EFB_ADDONS_REPO, 'logic'),
    process.env.EFB_VENDORES_DIR && path.join(process.env.EFB_VENDORES_DIR, 'logic'),
    real(plugin) && path.join(real(plugin), '..', 'vendores-efb', 'logic'),
    path.join(__dirname, '..', '..', 'vendores-efb', 'logic'),
  ].filter(Boolean).find((d) => fs.existsSync(path.join(d, LOGIC_FILE)));
  if (!from) return { skip: 'the Conditional Logic add-on is not in ' + dir + ' and no copy was found to link (set EFB_LOGIC_DIR or EFB_ADDONS_REPO, or link vendor/logic: tests/e2e-wp/README.md)' };
  const madeVendor = !fs.existsSync(vendor);
  if (madeVendor) fs.mkdirSync(vendor, { recursive: true });
  const src = path.resolve(from);
  fs.symlinkSync(src, dir, process.platform === 'win32' ? 'junction' : 'dir');
  console.log('[INFO] linked the Conditional Logic add-on for this run: ' + dir + ' -> ' + src);
  return {
    undo: () => {
      try { if (fs.lstatSync(dir).isSymbolicLink() && path.resolve(fs.readlinkSync(dir)) === src) fs.unlinkSync(dir); } catch (e) { /* gone */ }
      if (madeVendor) { try { fs.rmdirSync(vendor); } catch (e) { /* not empty: keep */ } }
    },
  };
}

async function submit(page, planLabel, email, po) {
  await page.goto(URL, { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2000);
  await page.evaluate(() => {
    document.querySelectorAll('[class*="aisa"],[id*="aisa"],[class*="sitepilot"],[id*="sitepilot"]')
      .forEach(n => n.remove());
  });
  await page.fill('[id="buyer_email_"]', email);
  await page.selectOption('[id="plan_choice_options"]', { label: planLabel });
  await page.waitForTimeout(700);

  const beforeSubmit = await page.evaluate(() => {
    const b = document.querySelector('[id^="body_efb_"]');
    const fid = Number(b.id.replace('body_efb_', ''));
    const st = window.efb_logic_runtime ? window.efb_logic_runtime.getState(fid) : null;
    const w = document.getElementById('po_number');
    return {
      poVisible: w ? !(w.classList.contains('d-none') || w.classList.contains('efb-anim-hide')) : null,
      required: st ? st.required_fields : null,
    };
  });

  if (po) {
    await page.fill('[id="po_number_"]', po);
    await page.dispatchEvent('[id="po_number_"]', 'change');
    await page.waitForTimeout(400);
  }

  // QA r7 D3: wait for the server's answer and the thank-you screen, not a fixed 6 s (G3-6 holds a quick send until
  // the minimum time, about 4 s)
  const answered = page.waitForResponse((x) => /message\/add|message%2Fadd/.test(x.url()), { timeout: 30000 }).catch(() => null);
  await page.click('#btn_send_efb');
  await answered;
  await page.waitForFunction(() => { const f = document.getElementById('efb-final-step'); return !!(f && f.innerText.trim() && !/Please wait|Submitting/i.test(f.innerText)); }, null, { timeout: 15000 }).catch(() => {});

  const done = await page.evaluate(() => {
    const f = document.getElementById('efb-final-step');
    return {
      visible: f ? !f.classList.contains('d-none') : null,
      text: f ? f.innerText.replace(/\s+/g, ' ').trim().slice(0, 200) : null,
    };
  });
  return { beforeSubmit, done };
}

(async function () {
  // The fixture form and its page (idempotent seed), the Conditional Logic add-on on and, when the site has no mail
  // capture of its own, a temporary one into MAIL_DIR; unless EFB_SCOPES_E2E_URL points at a page prepared by hand.
  // Everything is put back at the end.
  if (!process.env.EFB_SCOPES_E2E_URL) {
    wpEnv.skipWithoutWp('the conditional-logic scopes browser test');
    // QA r12 T2: the add-on's files first, so the add-on is never switched on without them.
    const logic = logicAddon();
    if (logic.skip) {
      console.log('[SKIP] the conditional-logic scopes browser test: ' + logic.skip);
      console.log('RESULTS: 0 passed, 0 failed');
      process.exit(0);
    }
    let restoring = false; // until the handler below takes over, a crash in the seed or the switch still removes the link
    process.on('exit', () => { if (!restoring) logic.undo(); });
    wpEnv.phpScript('seed-conditional-scopes-e2e-form.php', [HOOK_NAME]);
    // QA r10 B4: the fixture form uses Pro features (it crashed on a Free Plus site): the run sets Pro and puts the plan back.
    const restore = wpEnv.siteState({ addons: { AdnSMF: 1 }, plan: 1 });
    const uncapture = wpEnv.captureMail(MAIL_DIR);
    restoring = true;
    process.on('exit', () => {
      uncapture();
      try { fs.unlinkSync(HOOK_LOG); } catch (e) { /* none */ }
      try { wpEnv.siteState({ addons: restore.addons, plan: restore.plan }); } catch (e) { console.log('[FAIL] the Conditional Logic add-on switch and the plan could not be put back'); }
      logic.undo(); // last: the switch is put back while the add-on's files are still there
    });
  }
  const browser = await wpEnv.launch();
  const page = await browser.newPage();
  const pageErrors = [];
  page.on('pageerror', e => pageErrors.push(e.message));

  // ── Enterprise: every collection should act ───────────────────────────────
  clearMail(); clearHooks();
  let r = await submit(page, 'Enterprise', 'enterprise-buyer@example.com', 'PO-99001');

  console.log('— Enterprise —');
  test('field rule revealed the PO field', r.beforeSubmit.poVisible, true);
  test('field rule made it required', r.beforeSubmit.required, ['po_number']);
  test('confirmation rule replaced the thank-you screen',
    r.done.text.indexOf('ENTERPRISE thank-you') !== -1, true);
  test('the default thank-you did NOT show',
    r.done.text.indexOf('DEFAULT thank-you') === -1, true);

  const mail = await mailFor(page, 'enterprise-desk@example.com');
  test('notification rule sent a real email to the enterprise desk',
    mail.indexOf('enterprise-desk@example.com') !== -1, true);
  test('the starter desk was not emailed',
    mail.indexOf('starter-desk@example.com') === -1, true);
  test('the personalised subject token was replaced',
    mail.indexOf('Enterprise enquiry from enterprise-buyer@example.com') !== -1, true);

  const hooks = await hooksFor(page, 'enterprise-buyer@example.com');
  test('webhook rule called the catcher', hooks.length > 0, true);
  test('the webhook payload carries the chosen plan',
    hooks.indexOf('Enterprise') !== -1 || hooks.indexOf('plan_choice') !== -1, true);

  // ── Starter: only the starter notification, default thank-you, no webhook ──
  clearMail(); clearHooks();
  r = await submit(page, 'Starter', 'starter-buyer@example.com', null);

  console.log('\n— Starter —');
  test('field rule left the PO field hidden', r.beforeSubmit.poVisible, false);
  test('nothing was conditionally required', r.beforeSubmit.required, []);
  test('the default thank-you shows',
    r.done.text.indexOf('DEFAULT thank-you') !== -1, true);
  test('the enterprise thank-you did NOT show',
    r.done.text.indexOf('ENTERPRISE thank-you') === -1, true);

  const mail2 = await mailFor(page, 'starter-desk@example.com');
  test('the starter desk was emailed', mail2.indexOf('starter-desk@example.com') !== -1, true);
  test('the enterprise desk was not', mail2.indexOf('enterprise-desk@example.com') === -1, true);
  // A negative needs time: a Starter webhook would come as late as Enterprise's could (8 s at most, the send's time-out).
  // The delivery is matched by the Starter buyer, so a late Enterprise one cannot fail this check.
  test('no webhook fired for Starter', await hooksFor(page, 'starter-buyer@example.com', 8000), '');

  await browser.close();
  console.log('\n========================================');
  console.log('RESULTS: ' + pass + ' passed, ' + fail + ' failed  (four scopes, real submit)');
  console.log('========================================');
  if (pageErrors.length) {
    console.log('\nUncaught page errors:');
    pageErrors.forEach(e => console.log('  ' + e));
  }
  process.exit(fail ? 1 : 0);
})();
