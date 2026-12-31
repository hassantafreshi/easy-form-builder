/**
 * Coming back to a form (Back, a reload), real renderer + shipped scripts: what a box shows is what the form holds and sends.
 *  1 a mobile number typed the national way keeps the country the visitor chose; a refused number keeps it too;
 *  2 a typed price, a file and a drawn signature are there again; a default he had taken away stays away;
 *  3 after a send the form is as at the first visit; a reload keeps the answers;
 *  4 the phone box keeps the cursor while its country list is set up;
 *  5 Send waits for the files of a field of several files (a required repeater group: test-repeater-restore-browser.js);
 *  6 a file the server does not know any more goes up again and the form is sent by itself.
 *
 * Run: node tests/test-page-back-exact.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['includes/admin/assets/js/pro_els-efb.js', 'includes/admin/assets/js/intlTelInput.min-efb.js', 'public/assets/js/upload-efb.js'];
// Real files: the browser names a chosen file again after Back only when it is on the disk.
const fs = require('fs'), path = require('path'), DIR = fs.mkdtempSync(path.join(require('os').tmpdir(), 'efb-back-'));
const photo = (name) => { const f = path.join(DIR, name); fs.writeFileSync(f, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64')); return f; };
const wait = (p, n) => p.waitForTimeout(n);
const rows = (p) => p.evaluate(() => sendBack_emsFormBuilder_pub.filter((r) => r && r.id_).map((r) => r.id_ + '=' + String(r.value).slice(0, 30)).sort().join(' | '));
const val = (p, id) => p.evaluate((i) => { const r = sendBack_emsFormBuilder_pub.find((x) => x && x.id_ === i); return r ? String(r.value) : ''; }, id);
const box = (p, id) => p.evaluate((i) => document.getElementById(i + '_').value, id);
const msg = (p, id) => p.evaluate((i) => { const m = document.getElementById(i + '_-message'); return m && getComputedStyle(m).display !== 'none' ? m.textContent.trim() : ''; }, id);
const ready = (p) => p.waitForFunction(() => typeof valj_efb_new !== 'undefined' && document.querySelector('.emsFormBuilder_v[data-efb-init="1"]'));
const back = async (p, how) => { if (how === 'reload') await p.reload(); else { await p.goto('http://site.test/other'); await p.goBack(); } await ready(p); await wait(p, 2200); };
const ink = (p) => p.evaluate(() => { const c = document.getElementById('sg_'); const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; for (let i = 3; i < d.length; i += 4) if (d[i]) return true; return false; });

(async () => {
  const b = await L.launch();
  const open = async (fields, o = {}) => {
    const sent = [], ups = [], refuse = (o.refuse || []).slice();
    const x = await L.open(b, { 81: { row0: Object.assign({ val_timing: 'blur' }, o.row0), fields } }, {
      scripts: S, lang: 'en_GB', query: o.query, text: { fileUploaded: 'Uploaded', cpntl: 'Too long', cpnts: 'Too short', cpnnc: 'Not a number' }, before: '<script>pro_efb = true;' + (o.init || '') + '</script>', ajax: { images: { utilsJs: 'http://site.test/r/includes/admin/assets/js/utils-efb.js' } },
      submit: (d) => { sent.push(d); return refuse.length ? { success: true, data: refuse.shift() } : { success: true, data: { success: true, m: 'ok', track: 'T1' } }; },
      route: (rt, u) => {
        if (u.pathname === '/other') { rt.fulfill({ status: 200, contentType: 'text/html', body: '<p>other page</p>' }); return true; }
        if (o.load && /draft(\/|%2F)load/.test(u.href)) { o.load(rt); return true; }
        if (!/file(\/|%2F)upload/.test(u.href)) return false;
        const n = ups.push(1), name = n + '-a.png';
        setTimeout(() => rt.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: { success: true, ID: 'id', file: { url: 'http://site.test/wp-content/uploads/' + name, type: 'image/png' }, name, type: 'image/png', ut: 'ut' + n, size: 9 } }) }).catch(() => {}), o.slow || 0);
        return true;
      },
    });
    await wait(x.page, o.settle === undefined ? 1700 : o.settle);
    return { p: x.page, ctx: x.ctx, sent, ups, send: async (n = 1500, want = 0) => { await x.page.click('#btn_send_efb'); await wait(x.page, n); for (let i = 0; sent.length < want && i < 60; i++) await wait(x.page, 250); return sent.length; } };
  };
  const end = async (name, x) => { check(`${name}: no script error`, !x.p.errors.length, x.p.errors); await x.ctx.close(); };
  const text = { id_: 'nm', type: 'text', name: 'Name' }, mobile = { id_: 'mo', type: 'mobile', name: 'Mobile', c_c: [], c_n: ['all'] };
  const country = async (p, cc) => { await p.click('.iti__selected-country, .iti__selected-flag'); await p.click(`.iti__country[data-country-code="${cc}"]`); };

  /* 1 */
  let x = await open([text, mobile]);
  await country(x.p, 'fr'); await x.p.fill('#nm_', 'Mary'); await x.p.click('#mo_'); await x.p.keyboard.type('0612345678'); await x.p.keyboard.press('Tab'); await wait(x.p, 300);
  check('a national number with its country', await val(x.p, 'mo') === '+33612345678', await rows(x.p));
  for (const how of ['Back', 'a second Back', 'reload']) { await back(x.p, how); check(`after ${how} it is the same number`, await val(x.p, 'mo') === '+33612345678' && /12.?34.?56.?78/.test(await box(x.p, 'mo')), [await rows(x.p), await box(x.p, 'mo')]); }
  check('and is the one that is sent', await x.send(1500, 1) === 1 && /\+33612345678/.test(x.sent[0]), x.sent[0]); await end('mobile', x);
  x = await open([text, mobile]);
  await country(x.p, 'fr'); await x.p.click('#mo_'); await x.p.keyboard.type('07911123456789'.slice(0, 11)); await x.p.keyboard.press('Tab'); await wait(x.p, 300);
  const why = await msg(x.p, 'mo'); await back(x.p);
  check('a number refused for its country is not taken for another one after Back', !!why && await val(x.p, 'mo') === '' && await x.send() === 0, [why, await rows(x.p), await box(x.p, 'mo')]); await end('refused mobile', x);

  /* 2 */
  const tick = [{ id_: 'cb', type: 'checkbox', name: 'Extras', value: ['cb1'] }, { id_: 'cb1', type: 'option', parent: 'cb', value: 'Gift' }, { id_: 'cb2', type: 'option', parent: 'cb', value: 'Card' }];
  x = await open([{ id_: 'nm', type: 'text', name: 'Name', value: 'Spring' }, { id_: 'ta', type: 'textarea', name: 'Note', value: 'Hello' }, ...tick, { id_: 'fi', type: 'file', name: 'Photo', file: 'image', value: 'image' }, { id_: 'sg', type: 'esign', name: 'Sign' }]);
  await x.p.fill('#nm_', ''); await x.p.keyboard.press('Tab'); await x.p.evaluate(() => { const c = document.getElementById('cb1'); if (c.checked) c.click(); }); await x.p.setInputFiles('#fi_', photo('a.png'));
  await x.p.locator('#sg_').scrollIntoViewIfNeeded(); const r = await x.p.locator('#sg_').boundingBox(); await x.p.mouse.move(r.x + 20, r.y + 20); await x.p.mouse.down(); await x.p.mouse.move(r.x + 90, r.y + 60, { steps: 5 }); await x.p.mouse.up(); await wait(x.p, 500);
  const before = await rows(x.p), sig = await val(x.p, 'sg');
  check('the answers before: the defaults he took away are not among them', !/nm=|cb=/.test(before) && /fi=@file@/.test(before) && sig.length > 200, before);
  await back(x.p);
  check('after Back the same answers, no default again', await rows(x.p) === before, { before, after: await rows(x.p) });
  check('the text stays empty, the choice unticked', await box(x.p, 'nm') === '' && !(await x.p.evaluate(() => document.getElementById('cb1').checked)));
  check('the signature is drawn again, the same picture', await ink(x.p) && await val(x.p, 'sg') === sig);
  check('the file went up again', x.ups.length === 2 && await x.p.evaluate(() => document.getElementById('fi_').files.length) === 1, x.ups.length);
  await x.p.locator('#sg_').scrollIntoViewIfNeeded(); const r2 = await x.p.locator('#sg_').boundingBox(); await x.p.mouse.move(r2.x + 100, r2.y + 20); await x.p.mouse.down(); await x.p.mouse.move(r2.x + 130, r2.y + 60, { steps: 5 }); await x.p.mouse.up(); await wait(x.p, 300);
  check('another stroke goes on the same picture', (await val(x.p, 'sg')).length > sig.length); await end('text, tick, file, signature', x);
  x = await open([text, { id_: 'tp', type: 'prcfld', name: 'Tip' }], { row0: { type: 'payment', currency: 'EUR' } });
  await x.p.fill('#tp_', '12'); await x.p.keyboard.press('Tab'); await wait(x.p, 300);
  check('a typed price is in a kept draft', await x.p.evaluate(() => efb_draft_rows_efb(81).some((r) => r.type === 'prcfld' && r.value === '12')));
  await x.p.evaluate(async () => { const r = efb_draft_rows_efb(81); document.getElementById('tp_').value = ''; remove_sendback_rows_by_field_id_efb('tp', 81); await efb_apply_saved_rows_efb(81, r); });
  check('and comes back from it', await box(x.p, 'tp') === '12' && await val(x.p, 'tp') === '12', await rows(x.p)); await end('price', x);

  x = await open([text]); // the places of a map go to the map's own script, last (the map may still be loading); without it the field is named
  const place = { id_: 'mp', type: 'maps', name: 'Place', form_id: 81, value: [{ lat: 1, lng: 2, address: '' }] };
  const maps = await x.p.evaluate(async (r) => { const nm = { id_: 'nm', id_ob: 'nm_', type: 'text', name: 'Name', value: 'Mary', form_id: 81 }, out = []; window.efbMapsRestore = async (m, f) => { out.push([m.value[0].lat, f, document.getElementById('nm_').value]); return out.length < 2; }; for (let i = 0; i < 3; i++) { if (i === 2) delete window.efbMapsRestore; out.push(await efb_apply_saved_rows_efb(81, [r, nm])); } return JSON.stringify(out); }, place);
  check('a map gets its places back, one that cannot is named', maps === '[[1,81,"Mary"],[],[1,81,"Mary"],["mp"],["mp"]]', maps); await end('map', x);

  x = await open([text, { id_: 'pw', type: 'password', name: 'Secret word' }]);
  await x.p.fill('#nm_', 'Mary'); await x.p.fill('#pw_', 'Visitor-pass-1'); await x.p.keyboard.press('Tab'); await wait(x.p, 300);
  await back(x.p); const kept = await x.p.evaluate(() => JSON.stringify([Object.values(sessionStorage), Object.values(localStorage)]) + document.documentElement.innerHTML);
  check('a password is never kept, and the form says that it is missing', await box(x.p, 'nm') === 'Mary' && await box(x.p, 'pw') === '' && !/Visitor-pass-1/.test(kept) && /Secret word/.test(await x.p.evaluate(() => (document.querySelector('.efb-draft-banner') || {}).innerText || '')), await rows(x.p)); await end('password', x);

  // The browser or the phone closes the tab without a word to the page (no pagehide), and opens it again.
  x = await open([{ id_: 'nm', type: 'text', name: 'Name', value: 'Spring' }, mobile, { id_: 'fi', type: 'file', name: 'Photo', file: 'image', value: 'image' }], { init: "window.addEventListener('pagehide', (e) => e.stopImmediatePropagation(), true);" });
  await x.p.fill('#nm_', ''); await country(x.p, 'fr'); await x.p.click('#mo_'); await x.p.keyboard.type('0612345678'); await x.p.keyboard.press('Tab'); await x.p.setInputFiles('#fi_', photo('a.png')); await wait(x.p, 1600);
  const held = await rows(x.p); await back(x.p);
  check('a tab that was closed without a word: the same answers', await rows(x.p) === held && await box(x.p, 'nm') === '' && x.ups.length === 2, [held, await rows(x.p), x.ups.length]);
  await x.p.evaluate(() => { window.EFB_NO_LOCAL_SAVE = true; sessionStorage.clear(); }); await back(x.p);
  check('nothing was kept, the browser still names the file: it goes up again', await val(x.p, 'fi') === '@file@' && x.ups.length === 3, [await rows(x.p), x.ups.length]); await end('closed tab', x);

  // A saved link that cannot be read just now is not "expired": its reason, and the link stays in the address for a reload.
  const link = 'a'.repeat(64);
  for (const [how, say, stays] of [[429, /Too many/, true], [503, /connection/, true], ['cut', /connection/, true], [404, /expired/, false]]) {
    x = await open([text], { row0: { draft_on: '1' }, query: '?efb_resume=' + link, load: (rt) => (how === 'cut' ? rt.abort('connectionreset') : rt.fulfill({ status: how, contentType: 'application/json', body: JSON.stringify({ code: 'c', message: how === 429 ? 'Too many requests.' : 'x' }) })) });
    const seen = await x.p.evaluate(() => [(document.querySelector('.efb-draft-banner') || {}).innerText || '', location.search]);
    check(`a saved link, answer ${how}: the reason${stays ? ', the link is kept' : ''}`, say.test(seen[0]) && (seen[1] !== '') === stays, seen); await x.ctx.close();
  }

  x = await open([text, { id_: 'sg', type: 'esign', name: 'Sign here' }], { row0: { draft_on: '1' }, query: '?efb_resume=' + link, load: (rt) => rt.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, step: 1, rows: [{ id_: 'nm', id_ob: 'nm_', type: 'text', name: 'Name', value: 'Mary', form_id: '81' }] }) }) });
  check('a saved link: a signature is not kept and is named', await val(x.p, 'nm') === 'Mary' && /Sign here/.test(await x.p.evaluate(() => (document.querySelector('.efb-draft-banner') || {}).innerText || ''))); await end('saved link', x);

  /* 3 */
  x = await open([{ id_: 'nm', type: 'text', name: 'Name', value: 'Spring' }, mobile, { id_: 'rd', type: 'radio', name: 'Size' }, { id_: 'rd1', type: 'option', parent: 'rd', value: 'Small' }]);
  const first = await rows(x.p);
  await x.p.fill('#nm_', 'Mary'); await x.p.fill('#mo_', '+33612345678'); await x.p.keyboard.press('Tab'); await x.p.check('#rd1'); await wait(x.p, 300); const full = await rows(x.p);
  await back(x.p, 'reload'); check('a reload keeps the answers', await rows(x.p) === full && await box(x.p, 'nm') === 'Mary', await rows(x.p));
  check('sent', await x.send(1500, 1) === 1); await back(x.p);
  check('Back after a send: the form as at the first visit', await rows(x.p) === first && await box(x.p, 'nm') === 'Spring' && await box(x.p, 'mo') === '' && !(await x.p.evaluate(() => document.getElementById('rd1').checked)), [first, await rows(x.p), await box(x.p, 'mo')]); await end('after a send', x);

  /* 4 */
  x = await open([mobile], { settle: 0 });
  await x.p.click('#mo_'); await x.p.keyboard.type('07911123456', { delay: 180 });
  check('typed while the country list arrives: no digit is lost', (await box(x.p, 'mo')).replace(/\D/g, '') === '07911123456' && await x.p.evaluate(() => !!document.querySelector('.iti') && document.activeElement.id === 'mo_'), await box(x.p, 'mo')); await end('cursor', x);

  /* 5 */
  x = await open([text, { id_: 'up', type: 'file', name: 'Photos', file: 'image', value: 'image', max_files: '3', min_files: '2' }], { slow: 1200 });
  await x.p.setInputFiles('#up_', [photo('a.png')]); check('too few files are said at once', await x.send(300) === 0 && /2/.test(await msg(x.p, 'up')), await msg(x.p, 'up')); await wait(x.p, 1500);
  await x.p.setInputFiles('#up_', [photo('b.png')]); check('Send while a file is on its way waits and sends by itself', await x.send(3200) === 1 && (x.sent[0].match(/@file@/g) || []).length === 2, [x.sent.length, await msg(x.p, 'up')]); await end('several files', x);

  /* 6 */
  const no = { success: false, m: 'Attach it again.', field_id: 'up', code: 'efb_file_not_owned' }, one = { id_: 'up', type: 'file', name: 'Photo', file: 'image', value: 'image', required: '1' };
  x = await open([text, one], { refuse: [no], slow: 300 });
  await x.p.setInputFiles('#up_', photo('a.png')); await wait(x.p, 700); await x.send(3500);
  check('a file the server does not know any more: sent again, and the form with it', x.sent.length === 2 && x.ups.length === 2 && /2-a\.png/.test(x.sent[1]), [x.sent.length, x.ups.length]); await end('file again', x);
  x = await open([text, one], { refuse: [no, no], slow: 300 });
  await x.p.setInputFiles('#up_', photo('a.png')); await wait(x.p, 700); await x.send(4500);
  check('refused a second time: it stops, and the field says where the file is', x.sent.length === 2 && await msg(x.p, 'up') === 'a.png: Uploaded', [x.sent.length, await msg(x.p, 'up')]); await end('refused twice', x);
  await b.close();
  ['a.png', 'b.png'].forEach((n) => fs.unlinkSync(path.join(DIR, n)));
  fs.rmdirSync(DIR);
  done();
})().catch((e) => { console.log('[FAIL] ' + e.stack); process.exit(1); });
