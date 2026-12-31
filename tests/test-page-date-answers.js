/**
 * Typed dates as they leave the page (real renderer, the shipped scripts):
 *  1 the browser's own date box: half typed, or outside the owner's limits, is said at the field when it is left, with the
 *    limit; Send stops there with the same sentence, not with "required fields"; emptied or corrected it goes;
 *  2 a Persian date: no 30 Esfand in a year without one, no year of the other calendar;
 *  3 the advanced date: 2027-03-15 typed in a Persian box is that Gregorian day; of a range with one day the missing one is
 *    asked for at the field, typed or picked, and nothing is sent without it.
 *
 * Run: node tests/test-page-date-answers.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const C = 'public/assets/js/calendar/';
const S = ['efb-calendar-core.js', 'efb-cal-persian.js', 'efb-cal-islamic.js', 'efb-calendar-ui.js'].map((f) => C + f);
const T = { enterValidDate: 'Please enter a valid date', cal_err_before_min: 'Please choose %s or a later date.', cal_err_after_max: 'Please choose %s or an earlier date.', cal_err_required: 'Please fill in this field.', cal_from: 'From', cal_to: 'To', cal_err_invalid_format: 'Please enter the date as %s.' };
const wait = (p, n) => p.waitForTimeout(n);
const row = (p) => p.evaluate(() => sendBack_emsFormBuilder_pub.filter((x) => x && x.id_ === 'd').map((x) => x.value).join(' | '));
const msg = (p) => p.evaluate(() => { const m = document.getElementById('d_-message'); return m && getComputedStyle(m).display !== 'none' ? m.textContent.replace(/[\u2068\u2069]/g, '').trim() : ''; });
const toast = (p) => p.evaluate(() => { const a = [...document.querySelectorAll('.alert_item_efb')].filter((e) => e.offsetHeight); return a.length ? a[a.length - 1].innerText.replace(/[\u2068\u2069]/g, '').trim() : ''; });
const type = async (p, v, id = 'd_') => { await p.click('#' + id, { position: { x: 12, y: 12 } }); if (await p.evaluate((i) => document.getElementById(i).type !== 'date', id)) { await p.keyboard.press('Control+A'); await p.keyboard.press('Delete'); } await p.keyboard.type(v, { delay: 15 }); };
const leave = async (p) => { await p.click('#nm_'); await wait(p, 350); };
const send = async (p) => { await p.click('#btn_send_efb'); await wait(p, 900); };
(async () => {
  const b = await L.launch();
  let sent = [];
  const run = async (name, field, f, o = {}) => {
    sent = [];
    const x = await L.open(b, { 62: { row0: {}, fields: [{ id_: 'nm', type: 'text', name: 'Name' }, Object.assign({ id_: 'd', name: 'Day' }, field)] } }, Object.assign({ scripts: S, lang: 'en_US', text: T, submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; } }, o));
    x.page.setDefaultTimeout(4000); await wait(x.page, 900);
    try { await f(x.page, name); check(`${name}: no script error`, x.page.errors.length === 0, x.page.errors); } catch (e) { check(`${name}: runs`, false, e.message.slice(0, 300)); } finally { await x.ctx.close(); }
  };
  const stopped = async (p, n, want) => { await leave(p); check(`${n}: said at the field`, (await msg(p)) === want, await msg(p)); await send(p); check(`${n}: not sent without it`, sent.length === 0 && (await msg(p)) === want, [sent.length, await msg(p)]); check(`${n}: the notice says the same`, (await toast(p)).includes(want), await toast(p)); };
  const goes = async (p, n, want) => { await leave(p); await send(p); check(`${n}: sent`, sent.length === 1 && sent[0].indexOf(want) !== -1, [sent.length, await row(p), await msg(p)]); };

  await run('date, half typed', { type: 'date' }, async (p, n) => { await type(p, '1225'); await stopped(p, n, T.enterValidDate); await type(p, '12252026'); check(`${n}: the message goes`, (await leave(p), await msg(p)) === '', await msg(p)); await goes(p, n + ', corrected', '2026-12-25'); });
  await run('date, half typed and emptied', { type: 'date' }, async (p, n) => { await type(p, '12'); await leave(p); await p.click('#d_', { position: { x: 12, y: 12 } }); await p.keyboard.press('Delete'); await leave(p); check(`${n}: no message`, (await msg(p)) === '', await msg(p)); await goes(p, n, ''); });
  const lim = { type: 'date', milen: '2026-06-01', mlen: '2026-09-30' };
  await run('date, too early', lim, async (p, n) => { await type(p, '05302026'); await stopped(p, n, 'Please choose June 1, 2026 or a later date.'); await type(p, '06012026'); await goes(p, n + ', corrected', '2026-06-01'); });
  await run('date, too late', lim, async (p, n) => { await type(p, '10012026'); await stopped(p, n, 'Please choose September 30, 2026 or an earlier date.'); });
  await run('Persian date', { type: 'pdate' }, async (p, n) => {
    const r = await p.evaluate(() => ['1405-12-30', '1406-12-30', '2027-01-15', '1405-12-29', '1403/12/30', '1399-12-30', '1408.12.30'].map((v) => efb_typed_date_efb(v, 'jalali')));
    check(`${n}: the last month has 30 days in a leap year only`, JSON.stringify(r) === JSON.stringify([null, null, null, '1405-12-29', '1403-12-30', '1399-12-30', '1408-12-30']), r);
    check(`${n}: a Gregorian year is no Hijri one`, await p.evaluate(() => efb_typed_date_efb('2027-01-15', 'hijri') === null && efb_typed_date_efb('1448-01-30', 'hijri') === '1448-01-30'));
  });
  const per = { type: 'advdate', cal_default: 'persian', cal_allowed: ['persian'], cal_locale: 'fa_IR' };
  await run('advanced date, a Gregorian day in a Persian box', per, async (p, n) => { await type(p, '20270315'); await goes(p, n, '2027-03-15'); });
  await run('advanced date, 31 July in a Persian box', per, async (p, n) => { await type(p, '20270731'); await goes(p, n, '2027-07-31'); });
  await run('advanced date, a Persian day', per, async (p, n) => { await type(p, '14051224'); await goes(p, n, '2027-03-15'); });
  const greg = { type: 'advdate', cal_default: 'gregory', cal_allowed: ['gregory'], cal_locale: 'fa_IR' };
  await run('advanced date, a Persian day in a Gregorian box', greg, async (p, n) => { await type(p, '14051025'); await goes(p, n, '2027-01-15'); });
  await run('advanced date, the same on an English page', Object.assign({}, greg, { cal_locale: 'en_US' }), async (p, n) => { await type(p, '10251405'); await leave(p); check(`${n}: said, not kept as the year 1405`, /^Please enter the date as/.test(await msg(p)) && (await row(p)) === '', [await msg(p), await row(p)]); await send(p); check(`${n}: not sent`, sent.length === 0, sent); await type(p, '01152027'); await goes(p, n + ', corrected', '2027-01-15'); });
  await run('advanced date, long ago asked for by its owner', Object.assign({}, greg, { cal_locale: 'en_US', date_min: { type: 'absolute', value: '1400-01-01' } }), async (p, n) => { await type(p, '10251405'); await goes(p, n, '1405-10-25'); });
  await run('advanced date, words', Object.assign({}, greg, { cal_locale: 'en_US' }), async (p, n) => { await type(p, 'next monday'); await leave(p); check(`${n}: how to write it is said`, /^Please enter the date as/.test(await msg(p)), await msg(p)); await type(p, '01152027'); await goes(p, n + ', corrected', '2027-01-15'); });
  const rng = { type: 'advdate', cal_default: 'gregory', date_mode: 'range', cal_locale: 'en_US' };
  await run('range, first day typed', rng, async (p, n) => { await type(p, '03102027'); await stopped(p, n, 'To: Please fill in this field.'); await type(p, '03122027', 'd_to'); await goes(p, n + ', then the last one', '2027-03-10/2027-03-12'); });
  await run('range, last day typed', rng, async (p, n) => { await type(p, '03122027', 'd_to'); await stopped(p, n, 'From: Please fill in this field.'); await p.click('#d_to'); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete'); await goes(p, n + ', emptied', ''); });
  await run('range, first day picked', rng, async (p, n) => { await p.click('#d_cal .efb-cal-btn'); await wait(p, 400); await p.locator('.efb-cal-dialog [role=gridcell][data-iso]:not([aria-disabled=true])').nth(10).click(); await p.keyboard.press('Escape'); await wait(p, 200); check(`${n}: the day stays in its box`, (await p.inputValue('#d_')) !== ''); await stopped(p, n, 'To: Please fill in this field.'); });
  await b.close();
  done();
})();
