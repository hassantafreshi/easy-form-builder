/**
 * The owner's unsaved work on a real WordPress (the answers a save can get are in tests/test-builder-save-answers.js):
 *  1 a new form sent twice with the same save_key is stored once, with the later rows; another key: another form; the
 *    same key from a browser that does not know of the first save (save_try / save_tries): stale_hash, nothing written;
 *    a refusal for an old security key and for a deleted form say so in a code the builder acts on;
 *  2 an open page whose key is no longer good: Save works, one form;
 *  3 a stored form is edited, its save fails, the owner reloads the page as told: the change is offered, restored, saved;
 *    opened again unchanged: nothing is offered; the draft of another form is not offered there and stays;
 *  4 the form was deleted meanwhile: Save makes it a new form;
 *  5 a form that was never saved, restored from the forms list: Save stores it, and only then is the draft gone;
 *  6 the answer of a new form's first save is lost, the form is changed from the list, the old draft is restored and saved:
 *    asked, nothing replaced; Overwrite keeps the replaced state in Versions, Reload keeps the draft with that form;
 *  7 the answer is lost and nobody changed the form: saved again without a question, new form and stored form;
 *  8 one draft restored in two tabs, both saved: one form, the second tab is asked;
 *  9 a failed save of a stored form that is changed elsewhere, opened again, restored, saved: asked;
 * 10 in the Panel, a stored form opened after a restored new one is updated, not copied.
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
    const a = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0001', save_try: 'try1' });
    const same = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0001', save_try: 'try0' });
    await page.evaluate(() => { fun_efb_add_el('email'); }); await sleep(800);
    const unseen = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0001', save_try: 'try3' });
    const b = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0001', save_try: 'try2', save_tries: 'try0,try1' });
    const d = await post({ action: 'add_form_Emsfb', save_key: 'draftkey0002' });
    const n1 = forms();
    c.check('1 the same key: one form, answered as made', !!a && !!b && a.id > 0 && b.success === true && b.r === 'insert' && Number(b.id) === Number(a.id) && /id=/.test(b.value), [a, b]);
    c.check('1 the same rows once more: no question', !!same && same.success === true && Number(same.id) === Number(a.id), same);
    c.check('1 other rows from somebody who does not know the first save: refused, stale_hash with the form\'s id', !!unseen && unseen.success === false && unseen.code === 'stale_hash' && Number(unseen.id) === Number(a.id), unseen);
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
    c.check('3 the window says why', /403/.test(w) && /kept in this browser/.test(w), w);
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

    /* ---- a stored state this browser has not seen is never replaced without a choice ---- */
    const stored = (id) => wpEnv.wpEval(`$s=\\Emsfb\\Form_Update::stored(${Number(id)});echo "\\n".implode(" ",array_column(array_slice($s["rows"],1),"type"));`).trim().split('\n').pop();
    const elsewhere = (id, type) => wpEnv.wpEval(`global $wpdb;$s=\\Emsfb\\Form_Update::stored(${Number(id)});$r=$s["rows"];$x=$r[2];$x["type"]="${type}";$x["id_"]="elsewhere1";$x["dataId"]="elsewhere1-id";$r[]=$x;$wpdb->update($wpdb->prefix."emsfb_form",array("form_structer"=>str_replace('"','\\\\"',wp_json_encode($r,JSON_UNESCAPED_UNICODE))),array("form_id"=>${Number(id)}));echo 1;`);
    const versions = (id) => wpEnv.wpEval(`global $wpdb;foreach($wpdb->get_col("SELECT form_structer FROM {$wpdb->prefix}emsfb_form_rev_ WHERE form_id=${Number(id)}") as $j)echo "\\n",implode(" ",array_column(array_slice(json_decode(emsfb_json_normalize_efb($j),true),1),"type"));`).trim().split('\n');
    const isSave = (r) => /action=(add|update)_form_Emsfb/.test(r.request().postData() || '');
    const lose = async (r) => { if (!isSave(r)) return r.fallback(); await r.fetch(); return r.abort('connectionreset'); };
    const fresh = async (p) => { p = p || page; await p.goto(ADMIN + 'Emsfb_create', { waitUntil: 'domcontentloaded' }); await p.waitForSelector('[id="form"].efbCreateNewForm', { state: 'attached', timeout: 40000 }); await sleep(1500); };
    const begin = async (more) => {
      await fresh(); await page.evaluate(() => { localStorage.clear(); if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); document.querySelectorAll('.efb-setup-overlay').forEach((x) => x.remove()); }); await sleep(3000);
      await page.evaluate(() => { state_modal_show_efb(0); document.querySelector('[id="form"].efbCreateNewForm').click(); }); await page.waitForSelector('#dropZoneEFB'); await sleep(2000);
      for (const t of ['text'].concat(more || [])) { await page.evaluate((t) => { fun_efb_add_el(t); }, t); await sleep(700); }
    };
    const add = async (t, p) => { await (p || page).evaluate((t) => { fun_efb_add_el(t); }, t); await sleep(800); };
    const restore = async (p) => { p = p || page; const o = await p.waitForSelector('#restore_auto_save_efb_btn', { timeout: 9000 }).then(() => true, () => false); if (o) { await p.click('#restore_auto_save_efb_btn'); await sleep(3000); } return o; };
    const ASKED = /changed elsewhere/;
    const lost = async (more) => { await begin(more); const n = forms(); await ctx.route('**/admin-ajax.php*', lose); await save(); await ctx.unroute('**/admin-ajax.php*', lose); await close(); return forms().filter((x) => !n.includes(x)); };

    console.log('\n[6] The first answer is lost, the form is changed from the list, the old draft is saved');
    let ids = await lost(['esign']);
    const six = ids[0];
    c.check('6 stored once', ids.length === 1 && stored(six) === 'step text esign', [ids, ids[0] && stored(six)]);
    await edit(six); await add('email'); await add('textarea'); await save(); await close();
    c.check('6 changed from the list', stored(six) === 'step text esign email textarea', stored(six));
    await fresh();
    const nn = await page.waitForSelector('#restore_auto_later_efb_btn', { timeout: 9000 }).catch(() => null);
    if (nn) { await nn.click(); await sleep(600); }
    c.check('6 "Not now" closes the offer and keeps the draft', !!nn && !(await win()) && (await page.evaluate(() => efb_drafts_efb().length)) === 1);
    await fresh();
    c.check('6 the old draft is offered on Create', await restore());
    const n6 = forms().length;
    w = await save();
    c.check('6 Save asks; nothing is replaced, no copy', ASKED.test(w) && stored(six) === 'step text esign email textarea' && forms().length === n6, [w, stored(six)]);
    await page.click('#modal-footer-efb .efb-btn-cancel').catch(() => {});
    await page.waitForURL(new RegExp('state=edit-form&id=' + six), { timeout: 20000 }).catch(() => {});
    await page.waitForFunction(() => typeof valj_efb !== 'undefined' && valj_efb && valj_efb.length > 2, null, { timeout: 30000 }).catch(() => {});
    c.check('6 Reload: the stored form is on the screen', (await types()) === 'step text esign email textarea', [page.url(), await types()]);
    c.check('6 Reload: this version is offered with it', await restore() && (await types()) === 'step text esign', await types());
    w = await save();
    c.check('6 saved now: asked again', ASKED.test(w) && stored(six) === 'step text esign email textarea', w);
    await page.click('#modalConfirmBtnEfb').catch(() => {}); await sleep(3000); w = await win();
    c.check('6 Overwrite: this version is stored, in the same form', stored(six) === 'step text esign' && forms().length === n6 && w.includes('id=' + six), [w, stored(six)]);
    c.check('6 the replaced one is in Versions', versions(six).includes('step text esign email textarea'), versions(six));

    console.log('\n[7] The answer is lost, nobody changed the form');
    ids = await lost(['esign']);
    await add('email'); w = await save(); await close();
    c.check('7 a new form: Try again brings it up to date, no question, no copy', w.includes('id=' + ids[0]) && stored(ids[0]) === 'step text esign email' && forms().length === n6 + 1, [w, stored(ids[0])]);
    await add('text'); await ctx.route('**/admin-ajax.php*', lose); await save(); await ctx.unroute('**/admin-ajax.php*', lose); await close();
    await add('email'); w = await save(); await close();
    c.check('7 a stored form: the same', !ASKED.test(w) && w.includes('id=' + ids[0]) && stored(ids[0]) === 'step text esign email text email', [w, stored(ids[0])]);
    ids = await lost([]);
    await fresh();
    c.check('7 after a reload: offered', await restore());
    await add('esign'); w = await save();
    c.check('7 and saved to the same form without a question', w.includes('id=' + ids[0]) && stored(ids[0]) === 'step text esign' && forms().length === n6 + 2, [w, stored(ids[0])]);

    console.log('\n[8] One draft in two tabs');
    await begin(['esign']); await page.evaluate(() => { store_form_efb(); });
    const n8 = forms();
    const tab = await ctx.newPage(); tab.on('dialog', (x) => x.accept().catch(() => {}));
    await fresh(tab);
    c.check('8 offered in the second tab', await restore(tab));
    await add('email'); await save();
    const eight = forms().filter((x) => !n8.includes(x));
    await add('textarea', tab); await tab.evaluate(() => { saveFormEfb(1); }); await sleep(4000);
    const q = await tab.evaluate(() => document.getElementById('settingModalEfb').innerText.replace(/\s+/g, ' '));
    c.check('8 one form; the second tab is asked and replaces nothing', eight.length === 1 && forms().length === n8.length + 1 && ASKED.test(q) && stored(eight[0]) === 'step text esign email', [q, stored(eight[0])]);
    await tab.close(); await close();

    console.log('\n[9] A failed save, changed elsewhere, restored');
    await edit(eight[0]); await page.evaluate(() => { localStorage.clear(); }); await add('esign');
    await ctx.route('**/admin-ajax.php*', refuse); await save(); await ctx.unroute('**/admin-ajax.php*', refuse);
    elsewhere(eight[0], 'text');
    await edit(eight[0]);
    c.check('9 the draft is offered', await restore() && (await types()) === 'step text esign email esign', await types());
    w = await save();
    c.check('9 Save asks; the other change is still stored', ASKED.test(w) && stored(eight[0]) === 'step text esign email text', [w, stored(eight[0])]);
    await page.click('#modalConfirmBtnEfb').catch(() => {}); await sleep(3000);
    c.check('9 Overwrite: the change made elsewhere is in Versions, though it never went through the builder', stored(eight[0]) === 'step text esign email esign' && versions(eight[0]).includes('step text esign email text'), [stored(eight[0]), versions(eight[0])]);

    console.log('\n[10] The Panel: another form after a restored new one');
    await begin(['email']); await page.evaluate(() => { store_form_efb(); });
    await page.goto(ADMIN + 'Emsfb', { waitUntil: 'domcontentloaded' }); await sleep(1500);
    await page.evaluate((id) => emsFormBuilder_get_edit_form(id), eight[0]); await sleep(4000);
    await page.goBack(); await sleep(1500); await page.goto(ADMIN + 'Emsfb', { waitUntil: 'domcontentloaded' });
    c.check('10 restored in the Panel', await restore());
    const n10 = forms().length;
    await page.goForward(); await sleep(6000); await close();
    await add('textarea'); w = await save();
    c.check('10 the form opened after it is updated, no copy', forms().length === n10 && /textarea$/.test(stored(eight[0])) && w.includes('id=' + eight[0]), [w, stored(eight[0])]);
    c.check('10 the draft of the new form is still kept', (await page.evaluate(() => efb_drafts_efb().map((x) => Number(x.id)))).includes(0));

    console.log('\n[11] Fields added, then a reload; nothing was saved and no settings panel opened');
    const tile = async (t) => { await page.locator(`#efbPaletteTilesEfb .draggable-efb[id="${t}"] button`).first().click(); await sleep(900); };
    const newForm = async () => { await fresh(); await page.evaluate(() => { localStorage.clear(); state_modal_show_efb(0); document.querySelectorAll('.efb-setup-overlay').forEach((x) => x.remove()); }); await sleep(3000); await page.evaluate(() => state_modal_show_efb(0)); await page.locator('[id="form"].efbCreateNewForm').click(); await page.waitForSelector('#dropZoneEFB'); await sleep(2000); };
    await newForm();
    for (const t of ['text', 'email', 'textarea']) await tile(t);
    await sleep(4000);
    const asWork = await types();
    await page.reload({ waitUntil: 'domcontentloaded' });
    c.check('11 every field is offered and comes back', await restore() && (await types()) === asWork && asWork === 'step text email textarea', [asWork, await types()]);
    await newForm();
    await tile('text'); await page.reload({ waitUntil: 'domcontentloaded' });
    c.check('11 also what was added right before the reload', await restore() && (await types()) === 'step text', await types());
    await page.evaluate(() => { localStorage.clear(); });
    await edit(eight[0]); await page.locator('#dropZoneEFB section').first().click({ position: { x: 12, y: 8 } }); await sleep(4000);
    c.check('11 a stored form that was only looked at makes no draft', (await page.evaluate(() => efb_drafts_efb().length)) === 0);
    let asked = 0; page.on('dialog', () => { asked++; });
    await page.evaluate(() => { Storage.prototype.setItem = () => { throw new Error('QuotaExceededError'); }; fun_efb_add_el('text'); }); await sleep(800);
    await page.reload({ waitUntil: 'domcontentloaded' });
    c.check('11 a browser that keeps nothing asks before the page is left', asked === 1, asked);
    c.check('no script error', errors.length === 0, errors);
  } catch (e) { c.check('ran to its end', false, String((e && e.stack) || e).slice(0, 500)); }
  await browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
