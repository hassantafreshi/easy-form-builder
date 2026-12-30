/**
 * The mobile number as it leaves the page (real renderer, the shipped scripts and the phone library with its rules file):
 *  1 a number filled in by the browser (events without leaving the box, or no event at all), typed before the library is
 *    set up, put in as a default or with 00 for + is an answer, and Send takes it at the first press;
 *  2 a wrong number stops Send with its own sentence at the phone box; an emptied optional one does not;
 *  3 while the rules file is on its way nothing is called incorrect: Send waits for it a moment; when it or the whole
 *    library never comes, a number of 7 to 15 digits is sent and the server decides.
 *
 * Run: node tests/test-page-mobile-answer.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['includes/admin/assets/js/pro_els-efb.js', 'includes/admin/assets/js/intlTelInput.min-efb.js'];
const UTILS = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/utils-efb.js'), 'utf8');
const T = { cpnnc: 'The cell phone number is incorrect', icc: 'Invalid country code', cpnts: 'The cell phone number is too short', cpntl: 'The cell phone number is too long' };
const GOOD = '+447911123456';
const wait = (p, n) => p.waitForTimeout(n);
const row = (p) => p.evaluate(() => { const r = sendBack_emsFormBuilder_pub.filter((x) => x && x.id_ === 'mo'); return r.map((x) => x.value).join(' | '); });
const msg = (p) => p.evaluate(() => { const m = document.getElementById('mo_-message'); return m && getComputedStyle(m).display !== 'none' ? m.textContent.trim() : ''; });
const fill = (p, v, events = true) => p.evaluate(([x, ev]) => { const e = document.getElementById('mo_'); e.value = x; if (ev) { e.dispatchEvent(new Event('input', { bubbles: true })); e.dispatchEvent(new Event('change', { bubbles: true })); } }, [v, events]);
const type = async (p, v) => { await p.click('#mo_'); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete'); await p.keyboard.type(v); await p.keyboard.press('Tab'); };
const send = async (p, n = 700) => { await p.click('#btn_send_efb'); await wait(p, n); };

(async () => {
  const b = await L.launch();
  let sent = [];
  /** o: field, val_timing, utils: ms late or 'never', lib: ms late or 'never', settle */
  const open = async (o = {}) => {
    sent = [];
    const x = await L.open(b, { 61: { row0: { val_timing: o.val_timing === undefined ? 'blur' : o.val_timing, err_summary: '1' }, fields: [{ id_: 'nm', type: 'text', name: 'Name' }, Object.assign({ id_: 'mo', type: 'mobile', name: 'Mobile', c_c: [], c_n: ['all'] }, o.field)] } }, {
      scripts: o.lib ? S.slice(0, 1) : S, lang: 'en_GB', text: T, ajax: { images: { utilsJs: 'http://site.test/utils-efb.js' } },
      submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; },
      route: (rt, u) => {
        if (!/utils-efb\.js$/.test(u.pathname)) return false;
        if (o.utils === 'never') { rt.abort(); return true; }
        setTimeout(() => rt.fulfill({ status: 200, contentType: 'application/javascript', headers: { 'access-control-allow-origin': '*' }, body: UTILS }).catch(() => {}), o.utils || 0);
        return true;
      },
    });
    if (typeof o.lib === 'number') setTimeout(() => x.page.addScriptTag({ url: 'http://site.test/r/' + S[1] }).catch(() => {}), o.lib);
    await wait(x.page, o.settle === undefined ? 1800 : o.settle);
    return x;
  };
  const ok = async (p, name, want = GOOD) => check(`${name}: sent at the first press with the number`, sent.length === 1 && sent[0].indexOf(want) !== -1, [sent.length, await row(p), await msg(p)]);
  const run = async (name, o, f) => { const x = await open(o); try { await f(x.page); check(`${name}: no script error`, x.page.errors.length === 0, x.page.errors); } finally { await x.ctx.close(); } };

  for (const val_timing of ['blur', '']) {
    const t = val_timing || 'change';
    await run(`${t}: filled in by the browser`, { val_timing }, async (p) => { await fill(p, GOOD); await wait(p, 200); check(`${t}: a number filled in by the browser is known at once`, (await row(p)) === GOOD, await row(p)); await send(p); await ok(p, `${t}: filled in by the browser`); });
    await run(`${t}: required, filled in without any event`, { val_timing, field: { required: '1' } }, async (p) => { await fill(p, GOOD, false); await send(p); await ok(p, `${t}: required, filled in without any event`); });
  }
  await run('typed before the set-up', { settle: 0 }, async (p) => { await type(p, GOOD); await wait(p, 1500); check('typed before the set-up: known, no error', (await row(p)) === GOOD && (await msg(p)) === '', [await row(p), await msg(p)]); await send(p); await ok(p, 'typed before the set-up'); });
  await run('typed and sent before the set-up', { settle: 0, field: { required: '1' } }, async (p) => { await type(p, GOOD); await send(p, 2600); await ok(p, 'typed and sent before the set-up'); });
  await run('a national number', {}, async (p) => { await fill(p, '07911 123456'); await send(p); await ok(p, 'a national number'); });
  await run('00 for +', {}, async (p) => { await type(p, '0033612345678'); await send(p); await ok(p, '00 for +', '+33612345678'); });
  await run('a default number', { field: { value: GOOD } }, async (p) => { await send(p); await ok(p, 'a default number'); });
  await run('a default number, corrected', { field: { value: GOOD }, settle: 1500 }, async (p) => { await type(p, '+33612345678'); await wait(p, 3500); check('a default number, corrected: the default does not come back', (await row(p)) === '+33612345678', await row(p)); await send(p); await ok(p, 'a default number, corrected', '+33612345678'); });
  await run('another country chosen afterwards', {}, async (p) => { await type(p, '612345678'); await wait(p, 100); check('a number of another country: refused at the box', (await row(p)) === '' && (await msg(p)) !== '', [await row(p), await msg(p)]); await p.evaluate(() => window.intlTelInput.getInstance(document.getElementById('mo_')).setCountry('fr')); await wait(p, 200); check('another country chosen afterwards: the number is taken', (await row(p)) === '+33612345678' && (await msg(p)) === '', [await row(p), await msg(p)]); });
  await run('a wrong number', {}, async (p) => {
    await fill(p, '+33612'); await send(p);
    check('a wrong number: Send stops, the sentence stands at the phone', sent.length === 0 && (await msg(p)) === T.cpnts, [sent.length, await msg(p)]);
    await type(p, ''); await wait(p, 200);
    check('an emptied optional number is no answer and no error', (await row(p)) === '' && (await msg(p)) === '', [await row(p), await msg(p)]);
    await send(p); check('... and the form is sent', sent.length === 1, sent.length);
  });
  await run('taken back', {}, async (p) => { await type(p, GOOD); await fill(p, ''); await wait(p, 200); check('a number taken back is not sent', (await row(p)) === '', await row(p)); });
  await run('rules file late', { utils: 4000 }, async (p) => {
    await type(p, GOOD); await wait(p, 200);
    check('rules file late: a right number is not called incorrect', (await msg(p)) === '', await msg(p));
    await send(p, 3500); await ok(p, 'rules file late');
  });
  await run('rules file late, wrong number', { utils: 3000 }, async (p) => {
    await type(p, '+447911123'); await wait(p, 200);
    check('rules file late: a number is not judged before', (await msg(p)) === '', await msg(p));
    await wait(p, 2200); check('... and is judged when the rules are there', (await msg(p)) !== '' && (await row(p)) === '', [await msg(p), await row(p)]);
  });
  await run('rules file never', { utils: 'never', field: { required: '1' } }, async (p) => {
    await type(p, '12345'); await send(p, 3600);
    check('rules file never: five digits are too short', sent.length === 0 && (await msg(p)) === T.cpnts, [sent.length, await msg(p)]);
    await type(p, '07911 123456'); await wait(p, 200); check('rules file never: a number gets its country', (await row(p)) === GOOD && (await msg(p)) === '', [await row(p), await msg(p)]);
    await send(p, 3600); await ok(p, 'rules file never');
  });
  await run('library late', { lib: 2500, settle: 300 }, async (p) => { await type(p, GOOD); await send(p, 3600); await ok(p, 'library late'); });
  await run('library never', { lib: 'never', field: { required: '1' } }, async (p) => { await type(p, GOOD); check('library never: no error', (await msg(p)) === '', await msg(p)); await send(p, 3600); await ok(p, 'library never'); });
  await b.close();
  done();
})().catch((e) => { console.error(e); process.exit(1); });
