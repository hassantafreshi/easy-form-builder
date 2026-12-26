/**
 * The older Persia Pay field in a form with file fields, in the browser: the visitor pays at the bank (a stand-in) and
 * comes back to a new page. Decisions 22 and 23: nothing has to be filled in or attached a second time.
 *
 *  A. paid: the form sends itself; the entry holds the typed answers (also over a default value) and every file;
 *  B. cancelled: the page shows every file as attached, by name; one is taken out, one is replaced, one is added, then paid:
 *     the entry holds exactly those;
 *  C. drag and drop field, cancelled: the file is shown with its remove button (named for a screen reader, by keyboard),
 *     another one is attached in its place, then paid;
 *  D. an order whose start gave the page nothing for its files (started before the update): the page asks for the file,
 *     the visitor attaches it and the paid entry is stored.
 *  E. paid, a required answer still empty, the page is loaded again (twice): it still says paid, with the files and what was
 *     typed since; after the entry is stored the page opens with an empty form and its pay button.
 * en 1280 and fa_IR 375; no page error, no sideways scroll.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-file-return.js   (needs vendor/persiapay)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 900) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here'); process.exit(0); }
if (W.skipWithoutWp('older Persia Pay field with file fields')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']);
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flag = (v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('AdnPPF' => '${v}'), '');`);
W.tempMu('efb-e2e-zp-return.php', fs.readFileSync(path.join(__dirname, 'e2e-wp', 'zp-return-stand-in.php'), 'utf8'));

const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAFklEQVR4nGP8z4APMOGVZRip0gwMDAC5fAEKO3rJ3wAAAABJRU5ErkJggg==', 'base64');
const file = (name) => ({ name, mimeType: 'image/png', buffer: png });
const ROUTE = /forms\/payment\/persia\/add/;

(async () => {
  flag('1');
  po('keys', 'old');
  const made = [], pages = {};
  const form = (name, kind) => { const f = po('legacy-form', 'persiaPay', 'PAY-OUT files ' + name, '', kind); made.push(f.form_id); pages[f.form_id] = ctl('page', f.form_id); return f; };
  const only = process.env.EFB_ONLY || 'ABCDE'; // e.g. EFB_ONLY=D
  const F = form('single', 'files'), D = form('drop', 'dadfile');
  const entry = (f) => { const e = ctl('entries', f.form_id).pop(); return { read: String(e.read_), rows: e.content.filter((r) => r && typeof r === 'object'), raw: e.raw }; };
  const browser = await W.launch();
  const today = async (page) => { // the visitor at the bank: OK or NOK, back to the form
    const bank = { say: 'OK' };
    await page.route(/zarinpal\.com\/pg\/StartPay\//, async (r) => {
      const a = r.request().url().split('/').pop();
      if (bank.say === 'OK') await page.request.post(W.url() + '/wp-json/efb-e2e/v1/zp-return', { data: { pay: 1 }, headers: { 'X-EFB-E2E-Run': String(process.env.EFB_E2E_KEEP_PID || '') } });
      await r.fulfill({ status: 302, headers: { Location: `${bank.page}${bank.page.includes('?') ? '&' : '?'}Authority=${a}&Status=${bank.say}` } });
    });
    return bank;
  };
  try {
    for (const v of [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }]) {
      setLocale(v.loc);
      const tag = `${v.loc} ${v.w}`;
      const open = async (f) => {
        const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
        const p = await ctx.newPage();
        p.errs = []; p.on('pageerror', (e) => p.errs.push(String(e)));
        p.sent = 0; p.on('request', (r) => { if (/forms\/message\/add/.test(r.url())) p.sent++; });
        p.bank = await today(p); p.bank.page = pages[f.form_id].url;
        await p.goto(pages[f.form_id].url, { waitUntil: 'networkidle' });
        await p.waitForTimeout(1500);
        p.up = async (id, files) => {
          const n = Array.isArray(files) ? files.length : 1; let got = 0;
          const seen = (r) => { if (/file\/upload/.test(r.url())) got++; };
          p.on('response', seen);
          await p.setInputFiles(`[id="${id}_"]`, files);
          for (let i = 0; i < 60 && got < n; i++) await p.waitForTimeout(250);
          p.off('response', seen);
          await p.waitForTimeout(700);
        };
        p.type = async (id, s) => { await p.fill(`[id="${id}_"]`, s); await p.locator(`[id="${id}_"]`).blur(); };
        p.pay = async (say) => {
          p.bank.say = say;
          await p.waitForTimeout(3500); // the time a person takes: a payment sent faster is refused
          await p.locator('#persiaPayEfb').click();
          await p.waitForURL(/Authority=/, { timeout: 30000 });
          await p.waitForLoadState('networkidle');
          await p.waitForTimeout(3500);
        };
        p.done = () => p.locator('#doneTrackEfb').first().waitFor({ state: 'visible', timeout: 20000 }).then(() => true, () => false);
        p.end = async (name) => {
          const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
          t(`${name}: no page error, no sideways scroll`, !p.errs.length && over <= 0, { errs: p.errs, over });
          await ctx.close();
        };
        p.shot = (n) => (process.env.EFB_SHOTS ? p.screenshot({ path: path.join(process.env.EFB_SHOTS, `file-return-${n}-${v.loc}-${v.w}.png`), fullPage: true }) : null);
        return p;
      };
      const fill = async (p, f) => { await p.type(f.email, 'mina@example.test'); await p.type(f.note, 'my own words'); await p.locator(`[id="${f.o1}"]`).click(); };
      const files = (e, id) => e.rows.filter((r) => r.id_ === id && r.url);
      const value = (e, id) => (e.rows.find((r) => r.id_ === id) || {}).value;
      const paid = (e) => e.read === '0' && e.rows.some((r) => r.type === 'payment');
      let p, e;
      const clean = (e) => !/"(ut|_ord|_nam)\\*"/.test(e.raw);

      /* A */
      if (only.includes('A')) {
      p = await open(F);
      await fill(p, F); await p.up(F.cv, file('resume.png')); await p.up(F.docs, [file('a.png'), file('b.png')]);
      await p.pay('OK');
      t(`${tag} A paid: the thank-you is there without another press`, await p.done());
      await p.shot('A');
      e = entry(F);
      t(`${tag} A the entry holds the answers and the payment`, paid(e) && value(e, F.email) === 'mina@example.test' && value(e, F.note) === 'my own words', e.rows);
      t(`${tag} A ... and all three files, nothing of the page's own marks`, files(e, F.cv).length === 1 && files(e, F.docs).length === 2 && clean(e), e.rows);
      await p.end(`${tag} A`);
      }

      /* B */
      if (only.includes('B')) {
      p = await open(F);
      await fill(p, F); await p.up(F.cv, file('resume.png')); await p.up(F.docs, [file('a.png'), file('b.png')]);
      await p.pay('NOK');
      const shown = () => p.evaluate((f) => ({ cv: [...document.getElementById(f.cv + '_').files].map((x) => x.name), docs: [...document.querySelectorAll(`[id="${f.docs}_-list"] li`)].map((x) => x.textContent.replace(/\s+/g, ' ')).sort(), note: document.getElementById(f.note + '_').value }), F);
      let s = await shown();
      t(`${tag} B cancelled: every file is shown as attached, by its name`, String(s.cv) === 'resume.png' && s.docs.length === 2 && /a\.png/.test(s.docs[0]) && /b\.png/.test(s.docs[1]), s);
      t(`${tag} B ... the typed text is back, nothing was sent`, s.note === 'my own words' && p.sent === 0, s);
      await p.shot('B');
      await p.locator(`[id="${F.docs}_-list"] .efb-file-rm`).first().click();
      await p.up(F.docs, [file('c.png')]);
      await p.up(F.cv, file('newer.png'));
      const kept = await p.evaluate((f) => sendBack_emsFormBuilder_pub.filter((r) => r.url && (r.id_ === f.cv || r.id_ === f.docs)).map((r) => r.url.split('/').pop()).sort(), F);
      await p.pay('OK');
      t(`${tag} B paid with a second order: the thank-you is there`, await p.done());
      e = entry(F);
      const got = [...files(e, F.cv), ...files(e, F.docs)].map((r) => r.url.split('/').pop()).sort();
      t(`${tag} B the entry holds exactly the files the page showed`, paid(e) && kept.length === 3 && String(got) === String(kept) && clean(e), { kept, got });
      await p.end(`${tag} B`);
      }

      /* C */
      if (only.includes('C')) {
      p = await open(D);
      await fill(p, D); await p.up(D.cv, file('plan.png'));
      await p.pay('NOK');
      const rm = p.locator(`[id="${D.cv}_box"] button`);
      t(`${tag} C drag and drop, cancelled: the file by its name with a named remove button`, /plan\.png/.test(await p.locator(`[id="${D.cv}_box"]`).innerText()) && !!(await rm.getAttribute('aria-label')), await p.locator(`[id="${D.cv}_box"]`).innerText());
      await p.shot('C');
      await rm.focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(900);
      t(`${tag} C taken out by keyboard: the field is empty and has the focus`, await p.evaluate((id) => !!document.getElementById(id + '_b') && document.activeElement.id === id + '_b' && !sendBack_emsFormBuilder_pub.some((r) => r.id_ === id), D.cv));
      await p.up(D.cv, file('plan2.png'));
      await p.pay('OK');
      t(`${tag} C another file, paid: the thank-you is there`, await p.done());
      e = entry(D);
      t(`${tag} C the entry holds the one file`, paid(e) && files(e, D.cv).length === 1 && clean(e), e.rows);
      await p.end(`${tag} C`);
      }

      /* D */
      if (only.includes('D')) {
      p = await open(F);
      await p.route(ROUTE, async (r) => { const a = await r.fetch(); const j = await a.json(); if (j.data) delete j.data.ut; await r.fulfill({ response: a, json: j }); });
      await fill(p, F); await p.up(F.cv, file('resume.png'));
      await p.pay('OK');
      t(`${tag} D the page asks for the file, the entry waits`, entry(F).read === '2' && !(await p.evaluate((id) => document.getElementById(id + '_').files.length, F.cv)));
      await p.shot('D');
      const back = p.locator('[onclick*=efb_go_to_step_direct]:visible').first();
      if (await back.count()) { await back.click(); await p.waitForTimeout(900); }
      await p.up(F.cv, file('resume.png'));
      const send = p.locator('[id^=btn_send_efb]:visible').first();
      if (await send.count()) await send.click();
      t(`${tag} D attached again and sent: the thank-you is there`, await p.done());
      e = entry(F);
      t(`${tag} D the paid entry holds the file and the answers`, paid(e) && files(e, F.cv).length === 1 && value(e, F.email) === 'mina@example.test', e.rows);
      await p.end(`${tag} D`);
      }

      /* E */
      if (only.includes('E')) {
      p = await open(F);
      await p.type(F.note, 'my own words'); await p.locator(`[id="${F.o1}"]`).click(); await p.up(F.cv, file('resume.png'));
      await p.pay('OK');
      const again = async () => { await p.reload({ waitUntil: 'networkidle' }); await p.waitForTimeout(3500); };
      const now = () => p.evaluate((f) => { const q = (i) => document.getElementById(i), b = q('persiaPayEfb'); return { pay: !!(b && b.offsetParent), paid: !!(q('afterPayefb') && q('afterPayefb').innerText.trim()), cv: [...q(f.cv + '_').files].map((x) => x.name), note: q(f.note + '_').value, email: q(f.email + '_').value, url: location.search }; }, F);
      let n = await now();
      t(`${tag} E paid, the e-mail still empty: nothing was sent`, p.sent === 0 && n.paid && !n.pay, n);
      await again(); n = await now();
      t(`${tag} E loaded again: still paid, no pay button, the file and the text are there`, n.paid && !n.pay && String(n.cv) === 'resume.png' && n.note === 'my own words' && !/Authority/.test(n.url), n);
      await p.shot('E');
      const step = p.locator('[onclick*=efb_go_to_step_direct]:visible').first();
      if (await step.count()) { await step.click(); await p.waitForTimeout(900); }
      await p.type(F.email, 'mina@example.test'); await p.type(F.note, 'other words');
      await again();
      for (let k = 0; k < 20 && !p.sent; k++) await p.waitForTimeout(500);
      t(`${tag} E loaded again with every answer: what was typed since is kept and the form goes on`, await p.done());
      e = entry(F);
      t(`${tag} E the paid entry holds the file and the last answers`, paid(e) && files(e, F.cv).length === 1 && value(e, F.email) === 'mina@example.test' && value(e, F.note) === 'other words' && clean(e), e.rows);
      await again(); n = await now();
      t(`${tag} E once stored, the page opens as new: the pay button, no file`, n.pay && !n.paid && !n.cv.length, n);
      await p.end(`${tag} E`);
      }
    }
  } finally {
    setLocale('en_US');
    await browser.close();
    for (const id of made) W.wpEval(`wp_delete_post(${pages[id] ? pages[id].id : 0}, true);`);
    po('form-delete', ...made);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
