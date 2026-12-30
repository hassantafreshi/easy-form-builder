/**
 * The owner's unsaved work on a real WordPress (the answers a save can get are in tests/test-builder-save-answers.js):
 *  1 a new form sent twice with the same save_key is stored once, with the later rows; another key: another form;
 *    a refusal for an old security key and for a deleted form say so in a code the builder acts on;
 *  2 an open page whose key is no longer good: Save works, one form;
 *  3 a stored form is edited, its save fails, the owner reloads the page as told: the change is offered, restored, saved;
 *    opened again unchanged: nothing is offered; the draft of another form is not offered there and stays;
 *  4 the form was deleted meanwhile: Save makes it a new form;
 *  5 a form that was never saved, restored from the forms list: Save stores it, and only then is the draft gone.
 *
 * Run: node tests/test-builder-draft-browser.js   (tests/wp-env.js: which WordPress; the forms it makes go with the run)
 */
'use strict';
const wpEnv = require('./wp-env');
if (!wpEnv.available()) { console.log('SKIP: no WordPress (tests/wp-env.js)'); process.exit(0); }
const { makeChecker } = require('./ap-builder-harness.js');
const c = makeChecker();
const ADMIN = wpEnv.url() + '/wp-admin/admin.php?page=';
const sleep = (n) => new Promise((r) => setTimeout(r, n));
const forms = () => JSON.parse(wpEnv.wpEval('global $wpdb;echo json_encode(array_map("intval",$wpdb->get_col("SELECT form_id FROM {$wpdb->prefix}emsfb_form ORDER BY form_id")));').trim().split('\n').pop());

(async () => {
  wpEnv.keepSite([], { record: true });
  wpEnv.siteState({ plan: 3 });
  const browser = await wpEnv.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('dialog', (d) => d.accept().catch(() => {}));
  const types = () => page.evaluate(() => (typeof valj_efb !== 'undefined' && Array.isArray(valj_efb) ? valj_efb.slice(1).map((x) => x.type).join(' ') : ''));
  const win = () => page.evaluate(() => { const m = document.getElementById('settingModalEfb'); return m && m.classList.contains('show') ? m.innerText.replace(/\s+/g, ' ').trim() : ''; });
  const offered = () => page.waitForSelector('#restore_auto_save_efb_btn', { timeout: 9000 }).then(() => true, () => false);
  const save = async (wait) => { await page.evaluate(() => { saveFormEfb(1); }); await page.waitForFunction(() => { const m = document.getElementById('settingModalEfb'); return m && m.classList.contains('show') && !m.querySelector('.efb-dlg__loading'); }, null, { timeout: wait || 15000 }).catch(() => {}); await sleep(300); return win(); };
  const edit = async (id) => { await page.goto(ADMIN + 'Emsfb&state=edit-form&id=' + id, { waitUntil: 'domcontentloaded' }); await page.waitForSelector('#dropZoneEFB', { timeout: 30000 }); await page.waitForFunction(() => typeof valj_efb !== 'undefined' && valj_efb.length > 2); await sleep(1500); };
  const close = () => page.evaluate(() => state_modal_show_efb(0));
  try {
    await page.goto(ADMIN + 'Emsfb_create', { waitUntil: 'domcontentloaded' });
    if (await page.locator('#user_login').count()) { await wpEnv.submitLogin(page, wpEnv.admin().user, wpEnv.admin().pass); await page.goto(ADMIN + 'Emsfb_create', { waitUntil: 'domcontentloaded' }); }
    await page.waitForSelector('[id="form"].efbCreateNewForm', { state: 'attached', timeout: 40000 });
    await page.evaluate(() => localStorage.clear());
    await sleep(3500);
    await page.evaluate(() => { document.querySelectorAll('.efb-setup-overlay').forEach((x) => x.remove()); document.querySelector('[id="form"].efbCreateNewForm').click(); });
    await page.waitForSelector('#dropZoneEFB'); await sleep(2000);
    await page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(800);

    console.log('\n[1] The server');
    const n0 = forms();
    const post = (o) => page.evaluate(async (o) => { const b = new URLSearchParams(Object.assign({ nonce: _efb_nonce_, value: JSON.stringify(valj_efb), name: 'Draft test', type: 'form' }, o)); const r = await fetch(ajaxurl, { method: 'POST', body: b, credentials: 'same-origin' }); const j = await r.json().catch(() => null); return j && j.data; }, o);
    const a = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0001' });
    await page.evaluate(() => { fun_efb_add_el('email'); }); await sleep(800);
    const b = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0001' });
    const d = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0002' });
    const n1 = forms();
    c.check('1 the same key: one form, answered as made', !!a && !!b && a.id > 0 && b.success === true && b.r === 'insert' && Number(b.id) === Number(a.id) && /id=/.test(b.value), [a, b]);
    c.check('1 another key: another form; two stored in all', !!d && Number(d.id) !== Number(a.id) && n1.length - n0.length === 2, [d, n1.length - n0.length]);
    await edit(a.id);
    c.check('1 the form has the later rows', (await types()) === 'step text email', await types());
    const old = await post({ action: 'add_form_Emsfb', nonce: '0000000000' }), old2 = await post({ action: 'update_form_Emsfb', id: a.id, nonce: '0000000000' });
    c.check('1 an old key: session_expired, for a new and a stored form', !!old && old.code === 'session_expired' && !!old2 && old2.code === 'session_expired', [old, old2]);
    const gone = await post({ action: 'update_form_Emsfb', id: 99999999 });
    c.check('1 a form that is not there: form_missing', !!gone && gone.success === false && gone.code === 'form_missing', gone);

    console.log('\n[2] A key that is no longer good');
    await page.evaluate(() => { _efb_nonce_ = '0000000000'; });
    let w = await save();
    c.check('2 Save works all the same', w.includes('id=' + a.id) && forms().length === n1.length, w);
    await close();

    console.log('\n[3] A failed save, then the reload');
    await page.evaluate(() => { fun_efb_add_el('esign'); }); await sleep(800);
    const refuse = (r) => (/action=(add|update)_form_Emsfb/.test(r.request().postData() || '') ? r.fulfill({ status: 403, contentType: 'text/html', body: '<h1>403 Forbidden</h1>' }) : r.fallback());
    await ctx.route('**/admin-ajax.php*', refuse);
    w = await save();
    c.check('3 the window says why', /403/.test(w) && /stored in your browser/.test(w), w);
    await ctx.unroute('**/admin-ajax.php*', refuse);
    await edit(a.id);
    const off = await offered();
    c.check('3 after the reload the change is offered', off, await types());
    if (off) { await page.click('#restore_auto_save_efb_btn'); await sleep(2500); }
    c.check('3 restored', (await types()) === 'step text email esign', await types());
    w = await save();
    c.check('3 and saved to the same form', w.includes('id=' + a.id) && forms().length === n1.length, w);
    await page.evaluate((id) => {
      localStorage.setItem('efb_auto_save', '1'); localStorage.setItem('efb_auto_save_form_id', String(id)); localStorage.setItem('efb_auto_save_time', String(Date.now() - 60000));
      localStorage.setItem('efb_auto_save_valj_efb', JSON.stringify(valj_efb.filter((x) => x.type !== 'esign')));
    }, d.id);
    await edit(a.id);
    c.check('3 opened again: the signature is stored, nothing is offered', (await types()) === 'step text email esign' && !(await offered()), await types());
    await page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(800);
    await save(); await close();
    await edit(d.id);
    c.check('3 the draft of the other form survived all that; it is offered with that form', await offered());

    console.log('\n[4] Deleted meanwhile');
    await edit(a.id);
    wpEnv.wpEval(`global $wpdb;$wpdb->delete($wpdb->prefix."emsfb_form",array("form_id"=>${Number(a.id)}));`);
    await page.evaluate(() => { fun_efb_add_el('text'); }); await sleep(800);
    w = await save();
    const made = forms().filter((id) => !n1.includes(id));
    c.check('4 saved as a new form', made.length === 1 && w.includes('id=' + made[0]), [w, made]);

    console.log('\n[5] Restored from the forms list');
    await page.goto(ADMIN + 'Emsfb', { waitUntil: 'domcontentloaded' });
    await page.evaluate((rows) => {
      localStorage.clear();
      localStorage.setItem('efb_auto_save', '1'); localStorage.setItem('efb_auto_save_form_id', '0'); localStorage.setItem('efb_auto_save_time', String(Date.now() - 60000));
      localStorage.setItem('efb_auto_save_valj_efb', rows);
    }, wpEnv.wpEval(`global $wpdb;$r=json_decode(str_replace('\\\\"','"',$wpdb->get_var("SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id=${Number(d.id)}")),true);echo "\\n".json_encode($r);`).trim().split('\n').pop());
    await page.reload({ waitUntil: 'domcontentloaded' });
    c.check('5 offered', await offered());
    await page.click('#restore_auto_save_efb_btn').catch(() => {}); await sleep(2500);
    c.check('5 on the canvas, still kept', (await types()) === 'step text email' && (await page.evaluate(() => localStorage.getItem('efb_auto_save'))) === '1', await types());
    const n2 = forms();
    w = await save();
    const n3 = forms();
    c.check('5 Save stores it as a new form; the draft is gone', n3.length === n2.length + 1 && w.includes('id=' + Math.max(...n3)) && (await page.evaluate(() => localStorage.getItem('efb_auto_save'))) === '0', w);
    c.check('no script error', errors.length === 0, errors);
  } catch (e) { c.check('ran to its end', false, String((e && e.stack) || e).slice(0, 500)); }
  await browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
