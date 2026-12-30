/**
 * The browser's Back button (real renderer + shipped scripts, tests/a11y-page-lib.js): the form page is sent with no-store,
 * so it is built again. What the visitor had answered is there again and known, ticks and marks included; what cannot come
 * back (a password) is never kept; after a send, and on a page opened anew, nothing comes back; "Nothing selected" of a list
 * is no answer.
 *
 * Run: node tests/test-page-back-answers.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['includes/admin/assets/js/bootstrap-select.min-efb.js', 'includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/choices-efb.js'];
const opt = (id, parent, value, x) => Object.assign({ id_: id, type: 'option', parent, value }, x);
const fields = (type) => [{ id_: 'nm', type: 'text', name: 'Name', required: '1' }, { id_: 'pw', type: 'password', name: 'Password' }, { id_: 'ta', type: 'textarea', name: 'Note' },
  { id_: 'cb', type: 'checkbox', name: 'Drinks', required: '1' }, opt('cb1', 'cb', 'Water'), opt('cb2', 'cb', 'Milk'),
  { id_: 'rd', type: 'radio', name: 'Size' }, opt('rd1', 'rd', 'Small'), opt('rd2', 'rd', 'Large'),
  { id_: 'ch', type: 'chlCheckBox', name: 'Order' }, opt('ch1', 'ch', 'Cup'), opt('ch2', 'ch', 'Pot'),
  { id_: 'se', type: 'select', name: 'Town' }, opt('se1', 'se', 'Paris'), opt('se2', 'se', 'Rome'),
  { id_: 'sx', type: 'select', name: 'Other town' }, opt('sx1', 'sx', 'Paris'), opt('sx2', 'sx', 'Rome'),
  { id_: 'yn', type: 'yesNo', name: 'Sure', button_1_text: 'Yes', button_2_text: 'No' }, { id_: 'sw', type: 'switch', name: 'News', on: 'On', off: 'Off' },
  { id_: 'ra', type: 'rating', name: 'Stars' }, { id_: 'p5', type: 'pointr5', name: 'Five' }];
const known = (p) => p.evaluate(() => sendBack_emsFormBuilder_pub.filter((r) => r && r.id_).map((r) => r.id_ + '=' + r.value).sort());
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

(async () => {
  const b = await L.launch();
  for (const kind of ['form', 'payment']) {
    const sent = [];
    const { ctx, page } = await L.open(b, { 71: { row0: { val_timing: 'blur', err_summary: '1', type: kind }, fields: fields() } }, { scripts: S,
      submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; },
      route: (rt, u) => { if (u.pathname !== '/other') return false; rt.fulfill({ status: 200, contentType: 'text/html', body: '<p>other page</p>' }); return true; } });
    const away = async () => { await page.goto('http://site.test/other'); await page.goBack(); await page.waitForFunction(() => typeof valj_efb_new !== 'undefined' && document.querySelector('.emsFormBuilder_v[data-efb-init="1"]')); await page.waitForTimeout(1200); };
    await page.fill('#nm_', 'Mary');
    await page.fill('#pw_', 'Secret-pass-1');
    await page.fill('#ta_', 'one\ntwo');
    await page.check('#cb2');
    await page.check('#rd2');
    await page.check('#ch1');
    await page.selectOption('#se_options', 'Rome');
    await page.click('#yn_b_2');
    await page.click('#sw_').catch(() => {});
    await page.evaluate(() => { document.getElementById('ra-star4').click(); });
    await page.click('#p5 [data-point="3"]');
    await page.waitForTimeout(400);
    const before = (await known(page)).filter((x) => !/^pw=/.test(x));
    check(`${kind}: the answers before`, before.length >= 9 && before.includes('cb=Milk') && before.includes('rd=Large'), before);
    await away();
    const after = await known(page);
    check(`${kind}: after Back every answer is known again, no other, no password`, same(after.filter((x) => !/^pw=/.test(x)), before) && !after.includes('pw=Secret-pass-1'), { before, after });
    const seen = await page.evaluate(() => ({ nm: document.getElementById('nm_').value, ta: document.getElementById('ta_').value, cb: [document.getElementById('cb1').checked, document.getElementById('cb2').checked], rd: document.getElementById('rd2').checked, se: document.getElementById('se_options').value, yn: document.getElementById('yn_b_2').classList.contains('btn-set'), ra: document.getElementById('ra-star4').checked }));
    check(`${kind}: and shown`, same(seen, { nm: 'Mary', ta: 'one\ntwo', cb: [false, true], rd: true, se: 'Rome', yn: true, ra: true }), seen);
    check(`${kind}: the kept copy never holds the password and is used once`, await page.evaluate(() => sessionStorage.getItem('efb_back') === null && !JSON.stringify(Object.assign({}, sessionStorage, localStorage)).includes('Secret-pass-1')));
    if (kind === 'form') {
      await page.click('#btn_send_efb, #next_efb');
      await page.waitForTimeout(1500);
      check('form: Send stores it', sent.length === 1 && /Milk/.test(sent[0]) && /Large/.test(sent[0]), sent.length);
      await away();
      const again = await page.evaluate(() => { const o = efb_read_shown_efb && Array.from(document.querySelectorAll('.emsFormBuilder_v')).filter((e) => e.type !== 'password' && efb_box_filled_efb(e) && !efb_box_known_efb(e, 71)).map((e) => e.id); return [o, document.querySelectorAll('#yn_b_2.btn-set').length, sessionStorage.getItem('efb_back')]; });
      check('form: after a send nothing is put back; what the browser shows is known', same(again, [[], 0, null]), again);
    }
    await page.fill('#nm_', 'Mary');
    await page.check('#cb1');
    await page.waitForTimeout(200);
    await page.goto('http://site.test/other');
    await page.goto('http://site.test/form');
    await page.waitForTimeout(1200);
    check(`${kind}: a page opened anew starts empty`, same(await known(page), []), await known(page));
    check(`${kind}: no script error`, !page.errors.length, page.errors);
    await ctx.close();
  }
  await b.close();
  done();
})().catch((e) => { console.log('[FAIL] ' + e.stack); process.exit(1); });
