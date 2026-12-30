/**
 * The builder's Save when the answer is not the plugin's own, comes late or never: nothing the owner built is lost, the
 * window always says what happened, and one form stays one form. In the real builder scripts (tests/f18-harness.js).
 *  1 a firewall's page, "0", nothing, 403, 500, a cut connection: a clear sentence instead of "Please Wait" for ever or a
 *    bare "Error", the form kept in the browser (the draft), "Try again" saves it and the draft goes;
 *  2 a PHP message or a theme's text around the answer: saved, one request;
 *  3 a refused save: the server's own sentence, the draft kept;
 *  4 an expired security key is renewed without a word; a sign-in that ended: the sentence, the draft kept;
 *  5 a double click, and Save again while a slow host still works: one new form, the later change saved to it;
 *  6 offline: the sentence in the window, no "Please Wait";
 *  7 the draft of another form survives a save and an edit of this one; "Start fresh" drops only the draft it is about;
 *  8 a restored draft stays until it is saved; restored in the panel, a never saved form is a new form;
 *  9 the form was deleted meanwhile: saved as a new form;
 * 10 a new form's requests carry one save_key, so the server makes it once.
 *
 * Run: node tests/test-builder-save-answers.js
 */
'use strict';
const { openF18, makeChecker } = require('./f18-harness.js');
const c = makeChecker();
const sleep = (n) => new Promise((r) => setTimeout(r, n));
const OK = (d) => (r) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: d }) });
const NEW = (id) => OK({ success: true, r: 'insert', value: `[EMS_Form_Builder id=${id}]`, id });
const UPD = (id) => OK({ success: true, r: 'updated', value: `[EMS_Form_Builder id=${id}]` });
const page200 = (body, status) => (r) => r.fulfill({ status: status || 200, contentType: 'text/html; charset=UTF-8', body });
const MINE = 'step text text';

/** The builder with a new form of two text fields; answers: handlers of the save requests, in order (the last one stays). */
async function open() {
  const h = await openF18({ pro: 1, packageType: 3 });
  const s = { h, page: h.page, sent: [], answers: [], key: '0' };
  await h.page.context().route('**/admin-ajax.php*', (r) => r.fallback());
  await h.page.route('**/admin-ajax.php*', async (r) => {
    if (/action=rest-nonce/.test(r.request().url())) return r.fulfill({ status: s.key === '0' ? 400 : 200, contentType: 'text/html', body: s.key });
    const b = new URLSearchParams(r.request().postData() || '');
    if (!/^(add|update)_form_Emsfb$/.test(b.get('action') || '')) return r.fallback();
    s.sent.push(Object.fromEntries(b));
    return (s.answers.length > 1 ? s.answers.shift() : s.answers[0])(r);
  });
  await h.page.evaluate(() => { fun_efb_add_el('text'); });
  await sleep(300);
  await h.page.evaluate(() => { fun_efb_add_el('text'); localStorage.clear(); state_check_ws_p = 1; form_ID_emsFormBuilder = 0; });
  await sleep(300);
  s.win = () => h.page.evaluate(() => {
    const m = document.getElementById('settingModalEfb');
    const on = !!m && m.classList.contains('show');
    return { on, wait: on && !!m.querySelector('.efb-dlg__loading'), text: on ? m.innerText.replace(/\s+/g, ' ').trim() : '' };
  });
  s.save = async (wait) => { await h.page.evaluate(() => { saveFormEfb(1); }); await sleep(wait || 1500); return s.win(); };
  s.close = async () => { await h.page.evaluate(() => state_modal_show_efb(0)); await sleep(400); };
  s.drafts = () => h.page.evaluate(() => {
    const kinds = (j) => { try { return JSON.parse(j).slice(1).map((x) => x.type).join(' '); } catch (e) { return ''; } };
    const slot = localStorage.getItem('efb_auto_save') === '1' ? [{ id: localStorage.getItem('efb_auto_save_form_id'), rows: localStorage.getItem('efb_auto_save_valj_efb') }] : [];
    return slot.concat(JSON.parse(localStorage.getItem('efb_auto_save_more') || '[]')).map((d) => Number(d.id) + ': ' + kinds(d.rows));
  });
  s.other = (id) => h.page.evaluate((id) => {
    const rows = [{ type: 'form', steps: 1, formName: 'Another' }, { type: 'step', step: '1', id_: '1', name: 'One' }, { type: 'email', id_: 'e1', name: 'E', step: '1', amount: 2 }];
    localStorage.setItem('efb_auto_save', '1'); localStorage.setItem('efb_auto_save_form_id', String(id));
    localStorage.setItem('efb_auto_save_valj_efb', JSON.stringify(rows)); localStorage.setItem('efb_auto_save_time', String(Date.now() - 60000));
  }, id);
  s.state = () => h.page.evaluate(() => ({ id: Number(form_ID_emsFormBuilder), isNew: Number(state_check_ws_p) === 1, rows: valj_efb.slice(1).map((x) => x.type).join(' ') }));
  return s;
}
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
async function part(name, fn) {
  const s = await open();
  try { await fn(s); } catch (e) { c.check(name + ': ran to its end', false, String((e && e.stack) || e).slice(0, 400)); }
  c.check(name + ': no script error', s.h.errors.length === 0, s.h.errors);
  await s.h.browser.close();
}

(async () => {
  await part('1', async (s) => {
    const bad = {
      'a firewall\'s page (200)': [page200('<!DOCTYPE html><html><head><title>One moment, please</title></head><body>Checking your browser</body></html>'), /No answer from the website.*One moment, please/],
      'nothing (200)': [page200(''), /No answer from the website/],
      '403': [page200('<h1>403 Forbidden</h1>', 403), /error 403.*403 Forbidden/],
      '500': [page200('<p>There has been a critical error on this website.</p>', 500), /error 500.*There has been a critical error/],
      'a cut connection': [(r) => r.abort('connectionreset'), /No answer from the website/],
      '"0" (signed out)': [page200('0', 400), /session has expired/],
    };
    for (const [name, [fn, want]] of Object.entries(bad)) {
      s.answers = [fn];
      const w = await s.save();
      c.check('1 ' + name + ': the window says what happened', w.on && !w.wait && want.test(w.text), w);
      c.check('1 ' + name + ': and that the work is kept, which it is', /safely stored in your browser/.test(w.text) && same(await s.drafts(), ['0: ' + MINE]), await s.drafts());
      await s.close();
    }
    s.answers = [NEW(11)];
    s.sent.length = 0;
    await s.page.evaluate(() => { show_message_result_form_set_EFB.length; });
    s.answers = [page200('x', 503), NEW(11)];
    await s.save();
    const btn = s.page.locator('#save-result-foot-efb button', { hasText: 'Try again' });
    c.check('1 the window offers Try again', await btn.count() === 1);
    if (await btn.count()) { await btn.click(); await sleep(1500); } else { await s.close(); await s.save(); }
    const w = await s.win();
    c.check('1 Try again saves the form; its draft is gone', /id=11/.test(w.text) && same(await s.drafts(), []) && (await s.state()).id === 11, [w, await s.drafts()]);
  });

  await part('2', async (s) => {
    const J = JSON.stringify({ success: true, data: { success: true, r: 'insert', value: '[EMS_Form_Builder id=12]', id: 12, warnings: [{ code: 'x', m: 'a "b" {c}', level: 'info' }] } });
    s.answers = [page200('<br />\n<b>Warning</b>: Undefined array key {"x"} in /x/y.php on line 3<br />\n' + J + '\n<!-- {made} by {"a":1} -->')];
    const w = await s.save();
    c.check('2 a PHP message before the answer and text after it: saved', /Good Job/i.test(w.text) && /id=12/.test(w.text), w);
    s.answers = [UPD(12)];
    await s.close(); await s.save();
    c.check('2 the next Save updates that form', same(s.sent.map((x) => x.action), ['add_form_Emsfb', 'update_form_Emsfb']) && s.sent[1].id === '12', s.sent.map((x) => x.action));
  });

  await part('3', async (s) => {
    s.answers = [OK({ success: false, m: 'This pattern cannot be used: too long', code: 'pattern_invalid' })];
    const w = await s.save();
    c.check('3 a refused save: the server\'s sentence, nothing about the connection', /This pattern cannot be used: too long/.test(w.text) && !/interrupted/.test(w.text), w);
    c.check('3 the draft is kept', same(await s.drafts(), ['0: ' + MINE]), await s.drafts());
  });

  await part('4', async (s) => {
    const M = 'Your security session has expired or is invalid. Please refresh the page. E403';
    const EXP = OK({ success: false, m: M, code: 'session_expired' });
    s.key = 'abcdef1234'; s.answers = [EXP, NEW(14)];
    let w = await s.save(2000);
    c.check('4 an expired key: a new one is fetched and the form is saved', /id=14/.test(w.text) && s.sent.length === 2 && s.sent[1].nonce === 'abcdef1234', [w, s.sent.map((x) => x.nonce)]);
    await s.close();
    s.sent.length = 0; s.key = '0'; s.answers = [EXP];
    await s.page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(300);
    w = await s.save(2000);
    c.check('4 signed out: the sentence and that the work is kept; asked once', w.text.includes(M) && /safely stored in your browser/.test(w.text) && s.sent.length === 1, [w, s.sent.length]);
    c.check('4 signed out: the draft is there', same(await s.drafts(), ['14: ' + MINE + ' text']), await s.drafts());
    s.answers = [EXP]; s.key = 'abcdef1234'; s.sent.length = 0;
    await s.close(); w = await s.save(2000);
    c.check('4 a new key that is refused too: no endless asking', s.sent.length === 2 && w.text.includes(M), s.sent.length);
  });

  await part('5', async (s) => {
    s.answers = [async (r) => { await sleep(400); return NEW(15)(r); }];
    await s.page.evaluate(() => { saveFormEfb(1); saveFormEfb(1); });
    await sleep(1800);
    let w = await s.win();
    c.check('5 a double click: one request, one form, its window', s.sent.length === 1 && /id=15/.test(w.text), [s.sent.length, w]);
    await s.close();
  });
  await part('5b', async (s) => {
    s.answers = [async (r) => { await sleep(2500); return NEW(16)(r); }, UPD(16)];
    await s.save(600); await s.close();
    await s.page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(300);
    let w = await s.save(600);
    c.check('5b a slow host, the window closed, a field added, Save again: it waits, no second new form', w.wait && s.sent.length === 1, [w, s.sent.length]);
    await sleep(3000); w = await s.win();
    c.check('5b then the change is saved to that form', same(s.sent.map((x) => x.action), ['add_form_Emsfb', 'update_form_Emsfb']) && s.sent[1] && s.sent[1].id === '16' && JSON.parse(s.sent[1].value).length === 5 && /id=16/.test(w.text), [s.sent.map((x) => x.action), w]);
    c.check('5b nothing is left to restore', same(await s.drafts(), []), await s.drafts());
  });

  await part('5c', async (s) => {
    const other = async (id) => { await s.page.evaluate((id) => { efb_draft_new_efb(); state_check_ws_p = 0; form_ID_emsFormBuilder = id; valj_efb = valj_efb.slice(0, 3); valj_efb[0].formName = 'Other'; }, id); await sleep(200); };
    s.answers = [async (r) => { await sleep(2500); return NEW(24)(r); }, UPD(31)];
    await s.save(400); await s.close();
    await s.page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(300);
    await s.save(400); await s.close();
    await other(31); await sleep(2600);
    c.check('5c another form opened while a save is on its way: never written over by the earlier one', s.sent.length === 1 && (await s.state()).id === 31, [s.sent.map((x) => x.action + ' ' + x.id), await s.state()]);
    c.check('5c what was added to the earlier form since is still kept', same(await s.drafts(), ['0: ' + MINE + ' text']), await s.drafts());
    await s.save();
    c.check('5c the form on the screen is saved as itself', s.sent.length === 2 && s.sent[1].id === '31' && JSON.parse(s.sent[1].value).length === 3, s.sent.slice(1).map((x) => x.id));
  });

  await part('6', async (s) => {
    s.answers = [NEW(17)];
    await s.page.context().setOffline(true);
    let w = await s.save(2500);
    c.check('6 offline: the sentence in the window, no Please Wait', w.on && !w.wait && /stable internet connection/.test(w.text), w);
    c.check('6 offline: the draft is kept, nothing was sent', same(await s.drafts(), ['0: ' + MINE]) && s.sent.length === 0, await s.drafts());
    await s.close(); await s.page.context().setOffline(false);
    w = await s.save();
    c.check('6 online again: saved', /id=17/.test(w.text), w);
  });

  await part('7', async (s) => {
    await s.other(7); s.answers = [NEW(18)];
    let w = await s.save();
    c.check('7 this form saved: the draft of form 7 is still offered', /id=18/.test(w.text) && same(await s.drafts(), ['7: step email']), await s.drafts());
    await s.close();
    await s.page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(300);
    await s.page.evaluate(() => { store_form_efb(); store_form_efb(); });
    c.check('7 a draft of this form does not replace it', same(await s.drafts(), ['18: ' + MINE + ' text', '7: step email']), await s.drafts());
    await s.page.evaluate(() => restore_auto_no_efb_btn());
    c.check('7 "Start fresh" drops only the draft it offered', same(await s.drafts(), ['7: step email']), await s.drafts());
    await s.other(0);
    await s.page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(300);
    s.answers = [UPD(18)];
    await s.save();
    c.check('7 also the draft of another never saved form', same(await s.drafts(), ['0: step email']), await s.drafts());
  });

  await part('8', async (s) => {
    await s.other(0);
    await s.page.evaluate(() => { state_check_ws_p = 0; form_ID_emsFormBuilder = 5; restore_auto_save_efb_btn(); });
    await sleep(1200);
    c.check('8 restored: on the canvas, a new form, and still kept', same(await s.state(), { id: 0, isNew: true, rows: 'step email' }) && same(await s.drafts(), ['0: step email']), [await s.state(), await s.drafts()]);
    s.answers = [page200('x', 403)];
    await s.save(); await s.close();
    c.check('8 a save that fails: one draft, still there', same(await s.drafts(), ['0: step email']), await s.drafts());
    s.answers = [NEW(19)];
    const w = await s.save();
    c.check('8 saved: the draft is gone', /id=19/.test(w.text) && same(await s.drafts(), []), [w, await s.drafts()]);
  });

  await part('9', async (s) => {
    await s.page.evaluate(() => { state_check_ws_p = 0; form_ID_emsFormBuilder = 21; });
    s.answers = [OK({ success: false, r: 'not_saved', code: 'form_missing', m: 'Something went wrong.' }), NEW(22)];
    const w = await s.save(2000);
    c.check('9 the form was deleted meanwhile: saved as a new form', same(s.sent.map((x) => x.action), ['update_form_Emsfb', 'add_form_Emsfb']) && /id=22/.test(w.text) && (await s.state()).id === 22, [s.sent.map((x) => x.action), w]);
  });

  await part('10', async (s) => {
    s.answers = [page200('x', 502), NEW(23)];
    await s.save(); await s.close(); await s.save();
    const k = s.sent.map((x) => x.save_key);
    c.check('10 both tries of a new form carry the same save_key', s.sent.length === 2 && /^[a-z0-9]{12,}$/.test(k[0] || '') && k[0] === k[1], k);
  });
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
