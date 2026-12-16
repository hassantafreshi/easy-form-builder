/**
 * P2 final-escape: admin screens show a phrase with an apostrophe, an ampersand or a quote as it is, never as
 * &#039; / &amp; / &quot; (double escaping).
 *
 * efb_var.text (and efb_dw.text) carry esc_html__() output, so a French "l'adresse" arrives as l&#039;adresse.
 * A script that escapes it again before innerHTML, or writes it with textContent, showed the entity to the admin.
 * Each screen below is drawn in Chromium with the shipped script and phrases escaped the way esc_html__() does
 * (every phrase ends in " l&#039;x&amp;y&quot;z &lt;i data-efb-xss=1&gt;"); the visible text and the aria-label /
 * title / placeholder attributes must read l'x&y"z <i data-efb-xss=1> and never show an entity, and the decoded
 * phrase must never become markup (no [data-efb-xss] element: escaped exactly once).
 *
 * r2 adds: the shared confirm dialog (new-efb.js efb_confirm_efb and its privacy callers), Ranking results,
 * the legacy gateway "Update the add-on" notice (val-efb.js), Settings › Localization, the step background panel
 * (step-bg-efb.js), the field-rules message boxes and counter (field-rules-builder-efb.js), the repeater's first
 * field, the partial-answers list, and a source guard for phrases written with textContent / title /
 * setAttribute / confirm().
 *
 * r3 adds: the builder preview's inline errors, Ranking results / stock pools / limits reset / privacy server
 * messages, the client-side CSV (createDate, noComment, otherOpt, rptCount, prvRedacted), the content preview, the
 * response viewer's Print item, the payment field's "See options", the plan downgrade dialog, the Auto-Populate
 * add-on's auth help, and a second source guard for local phrase helpers and server messages.
 *
 * r4 adds: the builder's Versions dialog and shortcut setting (server d.m), the Auto-Populate target-form load error,
 * a server-message guard for x && x.m / x.m || / a message kept in a variable, and a check that every local
 * dec… / plain… helper decodes &#039; / &amp; / &quot; exactly once (entries-efb.js plain()).
 *
 * r5 adds: the deactivation feedback modal and the review request modal (strings, outcome texts and the AJAX
 * 'message'); the guards also see data.message / response.data.message, cfg.text.X, an undecoded alias of a text
 * table and local sink functions (showError(…)); every decode helper is run whole with its dependencies (none is
 * skipped); a missing add-on source prints a SKIPPED line saying how to set EFB_AUTOFILL_DIR / EFB_GOOGLESHEET_DIR.
 *
 * Screens: Settings › Verification (verify-settings-efb.js), Settings › General › versions kept
 * (productivity-efb.js), the upgrade dialog (plan-gate-efb.js), the dashboard widget (dashboard-widget-efb.js),
 * Settings › Email template (email-template-builder-efb.js).
 *
 * Run: node tests/test-admin-double-escape.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const JS = (f) => fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js', f), 'utf8');
let pass = 0, fail = 0;
/* r5: an add-on whose source is missing is never passed over quietly: a SKIPPED line says what did not run and how
   to point the test at it, and the RESULTS line counts it. */
const skipped = [];
const skipAddon = (what, addon, env, file) => {
  skipped.push(what);
  console.log('SKIPPED: ' + what + ' - the ' + addon + ' add-on source was not found (' + file + '). Set ' + env
    + '=/path/to/vendores-efb/' + addon + ' (the add-on folder that holds ' + file + '), or link that folder as vendor/'
    + addon + ' in this core checkout, then run the test again.');
};
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 400) : '')); }
};
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}

/* Every phrase key answers "<key> l&#039;x&amp;y&quot;z", like esc_html__() of a translation with ' & ". */
const SETUP = `
  window.EFB_SUFFIX = ' l&#039;x&amp;y&quot;z &lt;i data-efb-xss=1&gt;';
  window.efbPhrases = new Proxy({}, { get: (o, k) => (typeof k === 'string' && k !== 'toJSON' && k !== 'then' ? k + window.EFB_SUFFIX : undefined), has: () => true });
  window.efb_var = { text: window.efbPhrases, rtl: 0, language: 'en_US', wp_lan: 'en_US', siteName: 'Tom &amp; Jerry&#039;s', siteUrl: 'https://example.test', adminEmail: 'a@example.test', images: {}, capabilities: {}, plan: 'free', can_change_plan: 1, ajax_url: '/ajax', nonce: 'n' };
  window.efb_dw = { ajax_url: '/ajax', nonce: 'n', rtl: 0, text: new Proxy({}, { get: (o, k) => (typeof k === 'string' && !/^(toJSON|then)$/.test(k) ? (k === 'dwVisits' || k === 'dwEmailsSent' ? '%s' + window.EFB_SUFFIX : k + window.EFB_SUFFIX) : undefined), ownKeys: () => ['dayly', 'weekly', 'page', 'email', 'error', 'dwVisits', 'dwSubmissions', 'dwEmailsSent', 'entTopForms', 'form', 'entViews', 'entSubmits', 'entConv', 'dwNoData', 'ddate', 'dwRecipient', 'subject', 'dwErrorDetail', 'dwEmailErrors'], getOwnPropertyDescriptor: () => ({ enumerable: true, configurable: true }) }) };
`;

/** Text nodes and attributes of root that show an HTML entity. */
const ENTITY_SCAN = (sel) => {
  const re = /&(#0*39|#x27|amp|quot|lt|gt|#0*34|#0*38);/i;
  const root = document.querySelector(sel) || document.body;
  const out = []; let seen = 0;
  const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT); let n;
  while ((n = w.nextNode())) {
    const p = n.parentElement; if (!p || /^(SCRIPT|STYLE|TEXTAREA)$/.test(p.tagName)) continue;
    if (n.nodeValue.includes("l'x&y\"z")) seen++;
    if (re.test(n.nodeValue)) out.push(n.nodeValue.trim().slice(0, 90));
  }
  root.querySelectorAll('[aria-label],[title],[placeholder],[data-efb-tooltip]').forEach((e) => {
    for (const a of ['aria-label', 'title', 'placeholder', 'data-efb-tooltip']) { const v = e.getAttribute(a); if (v && re.test(v)) out.push(a + '=' + v.slice(0, 90)); if (v && v.includes("l'x&y\"z")) seen++; }
  });
  /* The decoded phrase must never be parsed as markup. */
  document.querySelectorAll('[data-efb-xss]').forEach((e) => out.push('markup injected: <' + e.tagName.toLowerCase() + ' data-efb-xss>'));
  return { bad: out, seen };
};
/* Plain text: the phrase decoded once, no entity, the < > kept as text. */
const PLAIN = (x) => typeof x === 'string' && x.includes("l'x&y\"z <i data-efb-xss=1>") && !/&(#0*39|amp|quot|lt|gt);/.test(x);

async function screen(browser, name, scripts, body, act, sel, minSeen) {
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.setContent(`<!doctype html><html lang="en"><head><meta charset="utf-8"></head><body>${body}</body></html>`);
  await page.addScriptTag({ content: SETUP });
  for (const s of scripts) await page.addScriptTag({ content: JS(s) });
  await page.evaluate(act);
  await page.waitForTimeout(300);
  const r = await page.evaluate(ENTITY_SCAN, sel || 'body');
  check(name + ': phrases are drawn (' + r.seen + ')', r.seen >= (minSeen || 2), errors);
  check(name + ': no phrase shows an entity', r.bad.length === 0, r.bad.slice(0, 6));
  await page.close();
  return r;
}

(async () => {
  const browser = await launch();
  try {
    await screen(browser, 'Settings › Verification', ['verify-settings-efb.js'], '<div id="host"></div>',
      () => {
        // wp_ajax_efb_verify_settings_Emsfb (op get) as a default site answers it.
        const state = { settings: { sms: { provider: 'wpsms', code_length: 6, ttl: 300, max_sends_dest_hour: 3, max_sends_dest_day: 5, allowed_countries: ['de'], message: '', webotp: 1, daily_budget: 300 },
          email: { code_length: 6, ttl: 600, max_sends_dest_hour: 3, max_sends_dest_day: 10, code_in_subject: 0, blocked_domains: [], daily_budget: 1000 },
          limits: { ip_hour_sms: 5, ip_day_sms: 10, sid_sends: 6 }, account_phone_meta: '' },
          providers: [{ id: 'wpsms', label: 'WP SMS', ready: true, channels: ['sms'] }], state: { email: { ready: true, reason: '' }, sms: { ready: false, reason: 'no_provider' } },
          stats: { sms: { sent: 0, verified: 0, rate: 0 }, email: { sent: 0, verified: 0, rate: 0 } }, tables: true, sms_addon: false, wp_sms: false, links: {} };
        window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: true, data: { success: true, state: state } }) });
        document.getElementById('host').innerHTML = window.efbVerifySettingsHtml('');
      }, '#host', 30);

    await screen(browser, 'Settings › General › versions kept', ['productivity-efb.js'], '<div id="host"></div>',
      () => { document.getElementById('host').innerHTML = window.efb_revisions_settings_html_efb({}, ''); }, '#host');

    await screen(browser, 'Upgrade dialog', ['plan-gate-efb.js'], '',
      () => {
        // The builder's modal (admin-efb.js show_modal_efb) stands in as a plain box: title + body as given.
        window.show_modal_efb = (body, title, icon, kind, o) => { const d = document.createElement('div'); d.id = 'dlg'; d.innerHTML = '<h1>' + title + '</h1>' + body + '<div id="settingModalEfb-sections"></div>'; document.body.appendChild(d); if (o && o.onShown) o.onShown(); return true; };
        window.efb_upgrade_prompt_efb({ feature: 'field:esign', required: 'pro', label: 'Signature', force: true });
      }, '#dlg');

    const dwShell = '<div id="efb-dw-root"><button class="efb-dw-tab" data-period="day"></button><button class="efb-dw-tab active" data-period="week"></button>'
      + '<span id="efb-dw-visits-label"></span><span id="efb-dw-submissions-label"></span><span id="efb-dw-email-ok-label"></span><span id="efb-dw-email-fail-label"></span>'
      + '<div id="efb-dw-top" hidden><h3 id="efb-dw-top-title"></h3><table><thead><tr><th id="efb-dw-top-h-form"></th><th id="efb-dw-top-h-views"></th><th id="efb-dw-top-h-sub"></th><th id="efb-dw-top-h-conv"></th></tr></thead><tbody id="efb-dw-top-list"></tbody></table></div>'
      + '<canvas id="efb-dw-chart"></canvas><div id="efb-dw-loading"></div></div>';
    await screen(browser, 'Dashboard widget', ['jquery.min-efb.js', 'dashboard-widget-efb.js'], dwShell, () => {}, '#efb-dw-root');

    const r = await screen(browser, 'Settings › Email template', ['email-template-builder-efb.js'], '<div id="efb-email-builder"></div>',
      () => { window.efbEmailBuilder.init(); }, '#efb-email-canvas');
    check('Settings › Email template: blocks were drawn', r.seen >= 2);

    /* New e-mail blocks are seeded with plain text (social link name, logo / image alt), like text and button. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="efb-email-builder"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('email-template-builder-efb.js') });
      const v = await page.evaluate(() => {
        window.efbEmailBuilder.init();
        ['social', 'logo', 'image'].forEach((t) => window.efbEmailBuilder.addBlock_efb(t));
        const b = window.efbEmailBuilder.getState().blocks.filter((x) => ['social', 'logo', 'image'].includes(x.type)); // QA r6 G4-4: added after the selected block, not at the end
        const box = document.createElement('div'); box.innerHTML = window.efbEmailBuilder.generateHTML();
        const alts = Array.from(box.querySelectorAll('img[alt]')).map((i) => i.getAttribute('alt')).filter((x) => x.includes('l\'x'));
        const altInput = document.querySelector('.efb-prop-input[data-prop="alt"]');
        return { name: b[0].data.links[0].name, logoAlt: b[1].data.alt, imgAlt: b[2].data.alt, alts, altInput: altInput ? altInput.value : null };
      });
      const plain = (x) => typeof x === 'string' && x.includes("l'x&y\"z") && !/&(#0*39|amp|quot);/.test(x);
      check('Email template: a new social block is named in plain text', plain(v.name), v);
      check('Email template: new logo and image blocks have a plain alt text', plain(v.logoAlt) && plain(v.imgAlt), v);
      check('Email template: the e-mail HTML alt attributes read the plain phrase', v.alts.length >= 2 && v.alts.every(plain), v.alts);
      check('Email template: the Alt text box shows the plain phrase', plain(v.altInput), v.altInput);
      // A template saved before (alt kept as esc_html__() gave it) still reads right: the canvas never escapes twice.
      const old = await page.evaluate(() => {
        const st = window.efbEmailBuilder.getState();
        st.blocks.filter((x) => x.type === 'image').pop().data.alt = 'Old l&#039;x&amp;y';
        window.efbEmailBuilder.updateBlockData_efb && window.efbEmailBuilder.syncToTextarea_efb();
        const html = window.efbEmailBuilder.generateHTML ? window.efbEmailBuilder.generateHTML() : '';
        return html.indexOf('alt="Old l&#039;x&amp;y"') !== -1 && html.indexOf('&amp;#039;') === -1;
      });
      check('Email template: a stored alt with entities is not escaped again', old);
      await page.close();
    }

    /* Settings › Verification: the SMS sender line keeps wp_sms_send() left to right inside RTL text. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html lang="fa" dir="rtl"><body><div id="host"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('verify-settings-efb.js') });
      await page.evaluate(() => {
        const state = { settings: { sms: { provider: 'wpsms', code_length: 6, ttl: 300, max_sends_dest_hour: 3, max_sends_dest_day: 5, allowed_countries: [], message: '', webotp: 1, daily_budget: 300 },
          email: { code_length: 6, ttl: 600, max_sends_dest_hour: 3, max_sends_dest_day: 10, code_in_subject: 0, blocked_domains: [], daily_budget: 1000 }, limits: { ip_hour_sms: 5, ip_day_sms: 10, sid_sends: 6 }, account_phone_meta: '' },
          providers: [], state: { email: { ready: true, reason: '' }, sms: { ready: false, reason: 'no_provider' } }, stats: { sms: { sent: 0, verified: 0, rate: 0 }, email: { sent: 0, verified: 0, rate: 0 } }, tables: true, sms_addon: true, wp_sms: true, links: {} };
        window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: true, data: { success: true, state: state } }) });
        document.getElementById('host').innerHTML = window.efbVerifySettingsHtml('');
      });
      await page.waitForTimeout(300);
      const v = await page.evaluate(() => { const b = document.querySelector('#vrfs-SmsVia bdi'); return b ? { dir: b.getAttribute('dir'), t: b.textContent, cs: getComputedStyle(b).direction } : null; });
      check('Verification (fa_IR): wp_sms_send() sits in <bdi dir="ltr"> (not shown as "()wp_sms_send")', !!v && v.dir === 'ltr' && v.t === 'wp_sms_send()' && v.cs === 'ltr', v);
      await page.close();
    }

    /* Builder header: the High contrast button and Settings › General › Theme compatibility (a11y-check-efb.js). */
    await screen(browser, 'High contrast + Theme compatibility', ['productivity-efb.js', 'a11y-check-efb.js'], '<div id="navbar"><div class="efb d-flex"></div></div><div id="host"></div>',
      async () => {
        document.getElementById('host').innerHTML = window.efb_compat_settings_html_efb({}, '');
        await new Promise((r) => setTimeout(r, 50));
      }, 'body', 5);

    /* Builder › Access and limits (form-limits-efb.js + form-access-builder-efb.js) and the accessibility panel. */
    await screen(browser, 'Builder › Access and limits', ['form-access-builder-efb.js', 'form-limits-efb.js'], '<div id="host"></div>',
      () => { window.valj_efb = [{ type: 'form', steps: 1 }]; document.getElementById('host').innerHTML = window.accessLimitsEls(); }, '#host', 20);
    await screen(browser, 'Builder › Accessibility settings', ['a11y-builder-efb.js'], '<div id="host"></div>',
      () => { window.valj_efb = [{ type: 'form', steps: 1 }]; document.getElementById('host').innerHTML = window.efbA11yFormEls(); }, '#host', 3);

    /* Undo / Redo: the history names a change with the decoded phrase (title, aria-label, toast). */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><button id="efbUndoBtn"></button><button id="efbRedoBtn"></button></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: 'window.valj_efb = [{ type: "form", steps: 1 }];' });
      await page.addScriptTag({ content: JS('history-efb.js') });
      await page.addScriptTag({ content: JS('productivity-efb.js') });
      await page.evaluate(() => {
        window.efbHistHintEfb(window.efb_var.text.hAddOption || 'Add option', 'addop|1');
        window.valj_efb.push({ id_: 'a1', type: 'text', name: 'A' });
      });
      await page.waitForTimeout(900);
      const v = await page.evaluate(() => { const b = document.getElementById('efbUndoBtn'); const st = window.efbHistStateEfb(); return { title: b.title, aria: b.getAttribute('aria-label'), label: st && st.undoLabel }; });
      const ok = (x) => typeof x === 'string' && x.includes("l'x&y\"z") && !/&(#0*39|amp|quot);/.test(x);
      check('Undo button: title and aria-label read the plain phrase', ok(v.title) && ok(v.aria), v);
      check('Undo history: the entry label is plain text', ok(v.label), v);
      await page.close();
    }

    /* r4: server messages of the builder's Versions dialog and the single-key shortcut setting (d.m is text_efb()). */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: 'window.form_ID_emsFormBuilder = 5; window.state_check_ws_p = 0; window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: true, data: { success: false, m: "Access denied" + window.EFB_SUFFIX } }) });' });
      await page.addScriptTag({ content: JS('productivity-efb.js') });
      await page.evaluate(() => { window.efbOpenRevisionsEfb(); });
      await page.waitForTimeout(200);
      const rev = await page.evaluate(() => (document.getElementById('efbRevStatus') || {}).textContent || '');
      check('Versions dialog: a server error reads the plain message (escaped once)', PLAIN(rev), rev);
      await page.evaluate(() => { document.querySelectorAll('.efb-pd-dlg [data-pd="close"]').forEach((b) => b.click()); window.efbPdOpenShortcutsEfb(); const c = document.getElementById('efbScSingle'); c.checked = !c.checked; c.dispatchEvent(new Event('change')); });
      await page.waitForTimeout(200);
      const sc = await page.evaluate(() => (document.getElementById('efbScStatus') || {}).textContent || '');
      check('Keyboard shortcuts: a failed save reads the plain server message (escaped once)', PLAIN(sc), sc);
      const xss = await page.evaluate(() => document.querySelectorAll('[data-efb-xss]').length);
      check('Versions / shortcuts: the decoded message is never markup', xss === 0, xss);
      await page.close();
    }

    /* Settings › Colors & Fonts dialog (list_form-efb.js): title / placeholder attributes escaped once. */
    {
      const page = await browser.newPage();
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      await page.setContent('<!doctype html><html><body></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('list_form-efb.js') }).catch((e) => errors.push(String(e)));
      await page.evaluate(() => {
        window.show_modal_efb = (body, title, icon, kind, o) => { const d = document.createElement('div'); d.id = 'dlg'; d.innerHTML = '<h1>' + title + '</h1><div id="settingModalEfb_"></div>' + body + '<div id="settingModalEfb-sections"></div>'; document.body.appendChild(d); if (o && o.onShown) o.onShown(); return true; };
        window.state_modal_show_efb = () => {};
        window.efb_open_color_modal();
      }).catch((e) => errors.push(String(e)));
      await page.waitForTimeout(300);
      const v = await page.evaluate(() => {
        const g = (id, a) => { const e = document.getElementById(id); return e ? e.getAttribute(a) : null; };
        return { brand: g('efbClrBrandColor', 'title'), reset: g('efbClrResetAll', 'title'), fields: Array.from(document.querySelectorAll('.efb-clr-field input[type="color"]')).map((e) => e.getAttribute('title')).slice(0, 3) };
      });
      const ok = (x) => typeof x === 'string' && x.includes("l'x&y\"z") && !/&(#0*39|amp|quot);/.test(x);
      check('Colors & Fonts: brand colour and Reset all titles read the plain phrase', ok(v.brand) && ok(v.reset), { v, errors: errors.slice(0, 3) });
      check('Colors & Fonts: colour field titles read the plain phrase', v.fields.length > 0 && v.fields.every(ok), v.fields);
      await page.close();
    }

    /* ---- r2 ---- */
    const MODAL_SHELL = '<div id="settingModalEfb" class="efb modal"><div id="settingModalEfb_" class="efb modal-dialog"><div class="efb modal-content"><div class="efb modal-header"><i id="settingModalEfb-icon"></i><h5 id="settingModalEfb-title"></h5></div><div id="settingModalEfb-sections"><div id="settingModalEfb-body"></div></div></div></div></div>';

    /* The shared confirm dialog (new-efb.js efb_confirm_efb): its default title (efb_var.text.warning), the
       "Remove the login and registration fields?" question (builder-api-efb.js) and the two privacy questions
       (list_form-efb.js) are esc_html__() phrases; the dialog showed &#039; because it escaped them again. */
    for (const [label, act] of [
      ['Confirm dialog (default title + authFieldsRemoveQ)', () => { window.efb_confirm_efb({ variant: 'warning', message: window.efb_var.text.authFieldsRemoveQ }); }],
      ['Confirm dialog › Privacy: clear stored IPs', () => { window.efb_var.privacy = { can_manage: true }; document.body.insertAdjacentHTML('beforeend', '<input type="radio" name="prvIpMode_efb" value="none" checked><span id="prvPurgeIpResult_efb"></span>'); window.efb_privacy_purge_ip_efb(null); }],
      ['Confirm dialog › Privacy: automatic deletion on save', () => { window.efb_var.privacy = { can_manage: true }; window.efb_prv_preview_efb = { days: 30, count: 3 }; document.body.insertAdjacentHTML('beforeend', '<input id="prvDays_efb" value="30">'); window.efb_privacy_confirm_save_efb(); }],
    ]) {
      const page = await browser.newPage();
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      // A real origin: new-efb.js reads localStorage, which about:blank refuses.
      await page.route('http://efb.test/**', (route) => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body>' + MODAL_SHELL + '</body></html>' }));
      await page.goto('http://efb.test/wp-admin/');
      await page.addScriptTag({ content: SETUP + ' var ajax_object_efm = { ajax_url: "/ajax" }; var _efb_core_nonce_ = "n";' });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('new-efb.js') }).catch((e) => errors.push(String(e)));
      if (/Privacy/.test(label)) await page.addScriptTag({ content: JS('list_form-efb.js') }).catch((e) => errors.push(String(e)));
      await page.evaluate(() => { if (typeof window.state_modal_show_efb !== 'function') window.state_modal_show_efb = () => {}; }); // admin-efb.js
      await page.evaluate(act).catch((e) => errors.push(String(e)));
      await page.waitForTimeout(250);
      const r = await page.evaluate(ENTITY_SCAN, '#settingModalEfb');
      const t = await page.evaluate(() => ({ title: (document.querySelector('.efb-confirm-title') || {}).textContent || '', msg: (document.querySelector('.efb-confirm-message') || {}).textContent || '', head: document.getElementById('settingModalEfb-title').textContent }));
      check(label + ': the question is drawn as plain text', PLAIN(t.msg), { t, errors: errors.slice(0, 3) });
      check(label + ': the title is drawn as plain text', PLAIN(t.title) && PLAIN(t.head), t);
      check(label + ': no entity, no markup', r.bad.length === 0, r.bad.slice(0, 6));
      await page.close();
    }

    /* Ranking results (ranking-results-efb.js): the dialog, its table headers, the empty text, the help and the CSV. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="dlg"></div><div id="tb"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: 'var form_ID_emsFormBuilder = 7; window.efb_var.choices = { rank_forms: [7] };' });
      await page.addScriptTag({ content: JS('ranking-results-efb.js') });
      const v = await page.evaluate(async () => {
        window.show_modal_efb = (body, title) => { document.getElementById('dlg').innerHTML = '<h1 id="dlgT">' + title + '</h1>' + body; return true; };
        window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: true, data: { fields: [{ field_name: 'Q', labels: ['A', 'B'], borda: [3, 1], avg: [1.2, 1.8], ranked: [2, 2], total: 2 }, { field_name: 'Q2', labels: ['C'], borda: [0], avg: [null], ranked: [0], total: 0 }] } }) });
        document.getElementById('tb').innerHTML = window.efb_rank_btn_efb(true);
        await window.efb_rank_results_efb();
        let csv = '';
        const B = window.Blob; window.Blob = function (parts, o) { csv = parts.join(''); return new B(parts, o); };
        URL.createObjectURL = () => 'blob:x'; HTMLAnchorElement.prototype.click = () => {};
        window.efb_rank_csv_efb();
        return { title: document.getElementById('dlgT').textContent, csv };
      });
      const r = await page.evaluate(ENTITY_SCAN, 'body');
      check('Ranking results: headers, empty text, help and buttons drawn (' + r.seen + ')', r.seen >= 9, r.seen);
      check('Ranking results: no entity, no markup', r.bad.length === 0, r.bad.slice(0, 6));
      check('Ranking results: the dialog title is plain text', PLAIN(v.title), v.title);
      check('Ranking results: the CSV header has the plain phrases', v.csv.includes("rnkChoice l'x&y\"\"z <i data-efb-xss=1>") && !/&(#0*39|amp|quot|lt|gt);/.test(v.csv), v.csv.slice(0, 200));
      await page.close();
    }

    /* The legacy gateway panel's "Update %s to keep using it with this version." (val-efb.js). */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="host"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      const src = JS('val-efb.js');
      const fn = src.match(/const efbLegacyGatewayPanelEfb = \(type\) => \{[\s\S]*?\n\};\n/);
      check('val-efb.js: efbLegacyGatewayPanelEfb found', !!fn);
      if (fn) {
        await page.addScriptTag({ content: fn[0] + 'window.efbLegacyGatewayPanelEfb = efbLegacyGatewayPanelEfb;' });
        await page.evaluate(() => {
          window.efb_var.text = new Proxy({}, { get: (o, k) => (k === 'addonUpdateNeeded' ? 'Update %s ' + window.EFB_SUFFIX : undefined) });
          window.efb_var.legacy_gw = { types: { stripe: { code: 'stripe', state: 'update', name: 'Stripe' } } };
          document.getElementById('host').innerHTML = window.efbLegacyGatewayPanelEfb('stripe');
        });
        const r = await page.evaluate(ENTITY_SCAN, '#host');
        const t = await page.evaluate(() => document.querySelector('.efb-addon-needed').textContent.trim());
        check('Legacy gateway panel: the update notice reads the plain phrase', PLAIN(t) && t.startsWith('Update Stripe'), t);
        check('Legacy gateway panel: no entity, no markup', r.bad.length === 0, r.bad);
      }
      await page.close();
    }

    /* Settings › Localization row (l10n-settings-efb.js): data-tab carries the 'localization' phrase. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="host"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('l10n-settings-efb.js') });
      const v = await page.evaluate(() => {
        const out = window.efbL10nEfb.list({ yes: 'Yes l&#039;x', localization: window.efb_var.text.localization });
        document.getElementById('host').innerHTML = typeof out === 'string' ? out : (out && out.html) || '';
        return Array.from(document.querySelectorAll('.efb-l10n-input')).map((e) => e.getAttribute('data-tab'));
      });
      check('Settings › Localization: data-tab reads the plain phrase', v.length > 0 && v.every(PLAIN), v);
      await page.close();
    }

    /* Builder › step settings › Step background (step-bg-efb.js): 62 sbg* phrases through esc(T()). */
    await screen(browser, 'Builder › Step background', ['step-bg-efb.js'], '<div id="host"></div>',
      () => {
        window.valj_efb = [{ type: 'form', steps: 2 }, { type: 'step', id_: 's1', step_bg: 'solid', step_bg_color: '#777777', step_bg_opacity: '60' }];
        document.getElementById('host').innerHTML = window.efbStepBgPanelEfb(1);
      }, '#host', 6);

    /* Builder › field settings › Error messages (field-rules-builder-efb.js): each rule box's placeholder is the
       default message (EfbRules.message() with efb_var.text), and the canvas counter (EfbRules.counterText()). */
    {
      const page = await browser.newPage();
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      await page.setContent('<!doctype html><html><body><div id="host"></div><div id="canvas"><div class="ttEfb"><input id="f1_"></div></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: fs.readFileSync(path.join(ROOT, 'public/assets/js/field-rules-efb.js'), 'utf8') });
      await page.addScriptTag({ content: JS('field-rules-builder-efb.js') });
      const v = await page.evaluate(() => {
        window.valj_efb = [{ type: 'form', steps: 1 }, { type: 'step' }, { id_: 'f1', dataId: 'f1-id', type: 'text', name: 'Your name', milen: '2', mlen: '10', unique: '1', pattern_b64: 'YQ', counter: 'chars' }];
        document.getElementById('host').innerHTML = window.efbFieldRulesMsgEls(2, 'f1-id');
        window.efb_fr_decorate_efb(document);
        const c = document.querySelector('#canvas .efb-counter');
        return { ph: Array.from(document.querySelectorAll('#host input[placeholder]')).map((e) => e.getAttribute('placeholder')), counter: c ? c.textContent : null };
      });
      check('Field rules › Error messages: placeholders drawn (' + v.ph.length + ')', v.ph.length >= 2, { v, errors: errors.slice(0, 3) });
      check('Field rules › Error messages: every placeholder is the plain default message', v.ph.length > 0 && v.ph.every(PLAIN), v.ph.slice(0, 4));
      check('Field rules › canvas counter reads the plain phrase', PLAIN(v.counter), v.counter);
      const r = await page.evaluate(ENTITY_SCAN, 'body');
      check('Field rules: no entity, no markup', r.bad.length === 0, r.bad.slice(0, 6));
      await page.close();
    }

    /* Repeater: a duplicated group stores " - copy" like every name taken from efb_var.text (as given), the same form
       the first field's "Name" is stored in; the canvas label of that field is written as plain text. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('repeater-builder-efb.js') });
      const v = await page.evaluate(() => {
        window.valj_efb = [{ type: 'form', steps: 1 }, { type: 'step', id_: 's1' }, { id_: 'g1', dataId: 'g1-id', type: 'repeater', name: 'Group' }, { id_: 'c1', dataId: 'c1-id', type: 'text', group: 'g1', name: 'N' }];
        try { window.efbRptDuplicate('g1'); } catch (e) { /* the redraw needs the builder */ }
        const g = window.valj_efb.filter((r) => r && r.type === 'repeater');
        return g.length > 1 ? g[1].name : null;
      });
      check('Repeater: a duplicated group is named with the phrase as stored for palette names', v === 'Group - copy' + ' l&#039;x&amp;y&quot;z &lt;i data-efb-xss=1&gt;', v);
      const src = JS('repeater-builder-efb.js');
      check('Repeater: the first field\'s canvas label is written decoded (textContent = T(\'name\'))', /lab\.textContent = T\('name', 'Name'\)/.test(src));
      await page.close();
    }

    /* Settings › Privacy (list_form-efb.js): the texts written with textContent (preview count, last run, IPs
       cleared, an error) read the plain phrase; the last run in the markup is escaped once. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="host"></div></body></html>');
      await page.addScriptTag({ content: SETUP + ' var ajax_object_efm = { ajax_url: "/ajax" }; var _efb_core_nonce_ = "n";' });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('list_form-efb.js') }).catch(() => {});
      const v = await page.evaluate(async () => {
        window.efb_var.privacy = { can_manage: true, last_run: { time: 1700000000, deleted: 2, anonymized: 0 } };
        document.getElementById('host').innerHTML = '<span id="prvPreview_efb"></span><span id="prvPurgeIpResult_efb"></span><input type="radio" name="prvIpMode_efb" value="none" checked><div id="tpl"></div><span id="prvLastRun2"></span>';
        document.getElementById('tpl').innerHTML = window.efb_privacy_retention_html_efb({ prv_days: '30', prv_action: 'delete' }, 'mx-2', '');
        let answer = { success: true, count: 3 };
        window.efb_privacy_post_efb = () => Promise.resolve(answer);
        await window.efb_privacy_preview_efb(30);
        window.efb_confirm_efb = () => Promise.resolve(true);
        answer = { success: true, changed: 4, done: true };
        await window.efb_privacy_purge_ip_efb(null);
        const done = document.getElementById('prvPurgeIpResult_efb').textContent;
        answer = { success: false };
        await window.efb_privacy_purge_ip_efb(null);
        return { preview: document.getElementById('prvPreview_efb').textContent, done, err: document.getElementById('prvPurgeIpResult_efb').textContent };
      });
      check('Privacy: the preview count reads the plain phrase', PLAIN(v.preview), v);
      check('Privacy: "stored addresses were updated" reads the plain phrase', PLAIN(v.done), v);
      check('Privacy: the error reads the plain phrase', PLAIN(v.err), v);
      const r = await page.evaluate(ENTITY_SCAN, '#host');
      check('Privacy: the last run in the markup is escaped once (no entity, no markup)', r.bad.length === 0, r.bad);
      await page.close();
    }

    /* Entries › Partial answers (list_form-efb.js efb_partial_render_efb): headers, labels and aria-labels. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="content-efb"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('list_form-efb.js') }).catch(() => {});
      await page.evaluate(() => { window.efb_partial_rows_efb = [{ id: 1, date: '2026-01-01', progress: 50, step: 1, contact_mask: 'a***@x.test' }]; efb_partial_rows_efb = window.efb_partial_rows_efb; window.efb_partial_render_efb(3); });
      const r = await page.evaluate(ENTITY_SCAN, '#content-efb');
      check('Partial answers: phrases drawn (' + r.seen + ')', r.seen >= 8, r.seen);
      check('Partial answers: no entity, no markup', r.bad.length === 0, r.bad.slice(0, 6));
      await page.close();
    }

    /* ---- r3 ---- */
    const fnSrc = (file, name) => { const m = JS(file).match(new RegExp('\\nfunction ' + name + '\\([\\s\\S]*?\\n\\}\\n')); return m ? m[0] : ''; };
    const SERVER_M = 'Server says l&#039;x&amp;y&quot;z &lt;i data-efb-xss=1&gt;'; // esc_html__() output sent as res.data.m
    const PLAIN_M = (x) => typeof x === 'string' && x.includes("Server says l'x&y\"z <i data-efb-xss=1>") && !/&(#0*39|amp|quot|lt|gt);/.test(x);
    const noXss = (page) => page.evaluate(() => document.querySelectorAll('[data-efb-xss]').length === 0);

    /* Builder preview (admin-efb.js efb_preview_field_msg_efb): the message EFBInline writes with textContent. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><input id="t1_" class="emsFormBuilder_v"><input id="e1_" type="email" class="emsFormBuilder_v" value="x"><input id="u1_" class="emsFormBuilder_v" value="ftp:x"><input id="m1_" class="emsFormBuilder_v" value="a"><input id="n1_" class="emsFormBuilder_v" value="1"></body></html>');
      await page.addScriptTag({ content: SETUP });
      const src = fnSrc('admin-efb.js', 'efb_preview_row_of_efb') + fnSrc('admin-efb.js', 'efb_preview_field_msg_efb');
      check('admin-efb.js: efb_preview_field_msg_efb found', /efb_preview_field_msg_efb/.test(src));
      await page.addScriptTag({ content: src + 'window.efb_preview_field_msg_efb = efb_preview_field_msg_efb;' });
      const v = await page.evaluate(() => {
        window.valj_efb = [{ type: 'form' }, { id_: 't1', type: 'text', required: 1 }, { id_: 'e1', type: 'email' }, { id_: 'u1', type: 'url' }, { id_: 'm1', type: 'text', milen: '3', mlen: '9' }, { id_: 'n1', type: 'number', milen: '5' }];
        return ['t1_', 'e1_', 'u1_', 'm1_', 'n1_'].map((id) => window.efb_preview_field_msg_efb(document.getElementById(id)));
      });
      check('Builder preview: inline errors are plain text (EFBInline writes them with textContent)', v.length === 5 && v.every(PLAIN), v);
      const own = await page.evaluate(() => { window.valj_efb[1].customRequiredMsg = 'Mine &amp; yours'; return window.efb_preview_field_msg_efb(document.getElementById('t1_')); });
      check('Builder preview: the admin\'s own required message is shown as stored (never rewritten)', own === 'Mine &amp; yours', own);
      await page.close();
    }

    /* Ranking results: a refused request (403, res.data.m is esc_html__() output) reads plain, escaped once. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="dlg"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: 'var form_ID_emsFormBuilder = 7; window.efb_var.choices = { rank_forms: [7] };' });
      await page.addScriptTag({ content: JS('ranking-results-efb.js') });
      const t = await page.evaluate(async (m) => {
        window.show_modal_efb = (body) => { document.getElementById('dlg').innerHTML = body; return true; };
        window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: false, data: { code: 'plan', m } }) });
        await window.efb_rank_results_efb();
        return document.querySelector('#efbRankResBox [role="alert"]').textContent;
      }, SERVER_M);
      check('Ranking results: the server\'s refusal reads plain (escaped once)', PLAIN_M(t), t);
      check('Ranking results: the server\'s refusal never becomes markup', await noXss(page));
      await page.close();
    }

    /* Shared stock pools (choices-builder-efb.js poolAnswer): the server's message (invPoolCapM, 403) is text. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><input id="efbPoolNewName" value="P"><input id="efbPoolNewCap" value="x"><p id="efbPoolMsg"></p></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('choices-builder-efb.js') });
      const t = await page.evaluate(async (m) => {
        window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: false, data: { code: 'cap', m } }) });
        await window.efb_stock_pool_save_efb('');
        return document.getElementById('efbPoolMsg').textContent;
      }, SERVER_M);
      check('Stock pools: the server\'s message reads plain', PLAIN_M(t), t);
      await page.close();
    }

    /* Builder › Access and limits › Reset the counters (form-limits-efb.js): limResetDone / error403 are text_efb(). */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><button id="b"></button><span id="limResetMsg"></span></body></html>');
      await page.addScriptTag({ content: SETUP + ' var form_ID_emsFormBuilder = 3;' });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('form-limits-efb.js') });
      const t = await page.evaluate((m) => {
        jQuery.post = (u, d, cb) => { const D = jQuery.Deferred(); cb({ success: true, data: { success: true, removed: 2, m } }); D.resolve(); return D.promise(); };
        window.efb_limits_reset_efb(document.getElementById('b'));
        return document.getElementById('limResetMsg').textContent;
      }, SERVER_M);
      check('Access and limits: "counters reset" reads plain', PLAIN_M(t), t);
      await page.close();
    }

    /* Settings › Privacy: "Run now" and "Clear IP addresses" show the server's error403 (esc_html__()) and, on a network
       failure, efb_var.text.error as plain text (efb_privacy_post_efb decodes m once). */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><span id="prvLastRun_efb"></span><span id="prvPurgeIpResult_efb"></span><input type="radio" name="prvIpMode_efb" value="none" checked></body></html>');
      await page.addScriptTag({ content: SETUP + ' var ajax_object_efm = { ajax_url: "/ajax" }; var _efb_core_nonce_ = "n";' });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('list_form-efb.js') }).catch(() => {});
      const v = await page.evaluate(async (m) => {
        window.efb_var.privacy = { can_manage: true };
        let mode = 'fail';
        jQuery.post = (u, d, cb) => { const D = jQuery.Deferred(); if (mode === 'fail') D.reject(); else { cb({ success: false, data: { success: false, m } }); D.resolve(); } return D.promise(); };
        await window.efb_privacy_run_now_efb(null);
        const runFail = document.getElementById('prvLastRun_efb').textContent;
        mode = '403';
        await window.efb_privacy_run_now_efb(null);
        const run403 = document.getElementById('prvLastRun_efb').textContent;
        window.efb_confirm_efb = () => Promise.resolve(true);
        await window.efb_privacy_purge_ip_efb(null);
        const ip403 = document.getElementById('prvPurgeIpResult_efb').textContent;
        mode = 'fail';
        await window.efb_privacy_purge_ip_efb(null);
        return { runFail, run403, ip403, ipFail: document.getElementById('prvPurgeIpResult_efb').textContent };
      }, SERVER_M);
      check('Privacy › Run now: a network failure reads the plain phrase', PLAIN(v.runFail), v);
      check('Privacy › Run now: the server\'s refusal reads plain', PLAIN_M(v.run403), v);
      check('Privacy › Clear IP addresses: the server\'s refusal reads plain', PLAIN_M(v.ip403), v);
      check('Privacy › Clear IP addresses: a network failure reads the plain phrase', PLAIN(v.ipFail), v);
      await page.close();
    }

    /* Entries (list_form-efb.js): the client-side CSV is plain text (createDate, noComment, otherOpt, rptCount,
       prvRedacted decoded once), and the message list's content preview escapes "Removed for privacy" once. */
    {
      const page = await browser.newPage();
      // A real origin: new-efb.js (efbParseJson, replaceContentMessageEfb) reads localStorage.
      await page.route('http://efb.test/**', (route) => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body><div id="pv"></div></body></html>' }));
      await page.goto('http://efb.test/wp-admin/');
      await page.addScriptTag({ content: SETUP + ' var ajax_object_efm = { ajax_url: "/ajax" }; var _efb_core_nonce_ = "n";' });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: JS('new-efb.js') }).catch(() => {});
      await page.addScriptTag({ content: JS('list_form-efb.js') }).catch(() => {});
      const v = await page.evaluate(() => {
        const rpt = window.efb_csv_repeater_rows_efb([{ type: 'repeater', id_: 'g', name: 'G' }, { rg: 'g', ri: '0', id_: 'a', name: 'A', value: '1' }]);
        const other = window.efb_csv_choice_row_efb({ value: 'v', other: '1' }, 'label');
        const csv = window.convertToCSV_emsFormBuilder([['@prv@', 'x']]);
        let pv = null;
        try { pv = window.getContentPreview_efb(JSON.stringify([{ id_: 'q', name: 'Q', type: 'text', value: '@prv@' }])); } catch (e) { pv = { err: String(e) }; }
        if (pv && typeof pv.full === 'string') document.getElementById('pv').innerHTML = pv.full;
        return { rpt: rpt[0].name, other: other.value, csv, pvHtml: pv && pv.full, pvText: document.getElementById('pv').textContent };
      });
      const plainCsv = (x) => typeof x === 'string' && x.includes("l'x&y") && !/&(#0*39|amp|quot|lt|gt);/.test(x);
      check('CSV: the repeater count column is named with the plain phrase', plainCsv(v.rpt), v.rpt);
      check('CSV: an "Other" answer is prefixed with the plain phrase', plainCsv(v.other) && v.other.endsWith(': v'), v.other);
      check('CSV: "Removed for privacy" is plain text in the file', v.csv.includes("prvRedacted l'x&y\"\"z <i data-efb-xss=1>") && !/&(#0*39|amp|quot|lt|gt);/.test(v.csv), v.csv);
      check('Content preview: "Removed for privacy" escaped once (reads plain, no markup)', PLAIN(v.pvText) && await noXss(page), v);
      const src = JS('list_form-efb.js');
      check('CSV: the date column and empty cells use the plain phrase (createDate, noComment decoded once)',
        /rows\[0\]\[1\] = efb_txt_plain_efb\(efb_var\.text\.createDate/.test(src) && /fill\(efb_txt_plain_efb\(efb_var\.text\.noComment/.test(src));
      await page.close();
    }

    /* Response viewer › Download menu (response-viewer-efb.js): the Print item escaped once. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><button id="dl"></button></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('response-viewer-efb.js') }).catch(() => {});
      const t = await page.evaluate(() => { window.toggleDlDropdown_EFB(document.getElementById('dl')); const a = document.querySelector('[data-efb-dl="print"]'); return a ? a.textContent.trim() : null; });
      check('Response viewer › Download › Print reads the plain phrase', PLAIN(t), t);
      check('Response viewer › Download › Print never becomes markup', await noXss(page));
      await page.close();
    }

    /* Builder › payment field › recurring plan locked: the "See options" button (payment-field-efb.js) escapes once. */
    {
      const line = JS('payment-field-efb.js').split('\n').find((l) => /upgSeeOptions/.test(l)) || '';
      check('Payment field: "See options" is decoded once before esc()', /dec\w*\([^)]*upgSeeOptions|PT\('upgSeeOptions'/.test(line), line.trim().slice(0, 200));
    }

    /* Plan change › downgrade dialog (val-efb.js): title, text, plan names and buttons are written with textContent. */
    {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body></body></html>');
      await page.addScriptTag({ content: SETUP });
      const src = fnSrc('val-efb.js', 'efb_plan_downgrade_copy_efb') + fnSrc('val-efb.js', 'show_plan_downgrade_confirmation_efb');
      check('val-efb.js: the downgrade dialog functions found', /show_plan_downgrade_confirmation_efb/.test(src) && /efb_plan_downgrade_copy_efb/.test(src));
      await page.addScriptTag({ content: src + 'window.efbDgCopy = efb_plan_downgrade_copy_efb; window.efbDgShow = show_plan_downgrade_confirmation_efb;' });
      const v = await page.evaluate(() => {
        window.efbDgShow(window.efbDgCopy('pro', 'free', true), () => {}, () => {});
        const q = (s) => { const e = document.querySelector('#efb-plan-downgrade-confirmation ' + s); return e ? e.textContent.trim() : null; };
        return [q('#efb-plan-downgrade-title'), q('.efb-plan-downgrade-message'), q('.efb-dlg__plan-tag--from'), q('.efb-plan-downgrade-to'), q('.efb-plan-downgrade-cancel span'), q('.efb-plan-downgrade-confirm span')];
      });
      check('Plan downgrade dialog: every text reads the plain phrase', v.every(PLAIN), v);
      const r = await page.evaluate(ENTITY_SCAN, '#efb-plan-downgrade-confirmation');
      check('Plan downgrade dialog: no entity, no markup', r.bad.length === 0, r.bad.slice(0, 6));
      await page.close();
    }

    /* Auto-Populate add-on › API integrations (autofill): the auth help text is written with textContent. */
    {
      const lib = require('./addon-source-lib.js');
      const simple = lib.addonSource('autofill', 'EFB_AUTOFILL_DIR', 'assets/js/autofill-api-efb-simple.js');
      const full = lib.addonSource('autofill', 'EFB_AUTOFILL_DIR', 'assets/js/autofill-api-efb.js');
      const pageSrc = lib.addonSource('autofill', 'EFB_AUTOFILL_DIR', 'assets/js/autofill-page-efb.js');
      if (!simple || !full || !pageSrc) { skipAddon('Auto-Populate (autofill) checks', 'autofill', 'EFB_AUTOFILL_DIR', 'assets/js/autofill-api-efb-simple.js, autofill-api-efb.js, autofill-page-efb.js'); } else {
        console.log('[INFO] Auto-Populate add-on source: ' + simple.from);
        if (simple.warn) console.log('[WARN] ' + simple.warn);
        for (const [label, code, shell, run] of [
          ['autofill-api-efb-simple.js (the shipped screen)', simple.code,
            '<input type="radio" name="efb_auth_type" value="bearer"><input type="radio" name="efb_auth_type" value="api_key"><input type="radio" name="efb_auth_type" value="basic"><input type="radio" name="efb_auth_type" value="custom"><div id="efb_auth_value_section"><label id="efb_auth_value_label"></label><input id="efb_api_auth_value"><small id="efb_auth_value_help"></small></div>',
            () => ['bearer', 'api_key', 'basic', 'custom'].map((k) => { document.querySelector('input[value="' + k + '"]').checked = true; window.efb_update_auth_fields(); return document.getElementById('efb_auth_value_help').textContent + (k === 'custom' ? ' | ' + document.getElementById('efb_auth_value_label').textContent : ''); })],
          ['autofill-api-efb.js', full.code,
            '<select id="api_auth_type"><option value="bearer">b</option><option value="basic">b</option><option value="api_key">k</option><option value="custom">c</option></select><div id="auth_value_container"><small id="auth_help_text"></small></div>',
            () => ['bearer', 'basic', 'api_key', 'custom'].map((k) => { document.getElementById('api_auth_type').value = k; window.efb_toggle_auth_fields(); return document.getElementById('auth_help_text').textContent; })],
        ]) {
          const page = await browser.newPage();
          await page.setContent('<!doctype html><html><body>' + shell + '</body></html>');
          await page.addScriptTag({ content: SETUP });
          await page.addScriptTag({ content: JS('jquery.min-efb.js') });
          await page.addScriptTag({ content: code }).catch(() => {});
          const v = await page.evaluate(run).catch((e) => [String(e)]);
          check('Auto-Populate › ' + label + ': the auth help reads the plain phrase (Bearer: "…without "Bearer " prefix")', v.length === 4 && v.every(PLAIN), v);
          await page.close();
        }
        /* r4: the "Target form" list when the forms do not load: res.data.message is a phrase() (esc_html__()) answer. */
        {
          const page = await browser.newPage();
          await page.setContent('<!doctype html><html><body><select id="efb_target_form"></select></body></html>');
          await page.addScriptTag({ content: SETUP });
          await page.addScriptTag({ content: JS('jquery.min-efb.js') });
          await page.addScriptTag({ content: simple.code }).catch(() => {});
          const v = await page.evaluate(async () => {
            window.alert_message_efb = () => {};
            jQuery.ajax = (o) => { o.success({ success: false, data: { message: 'Security check failed' + window.EFB_SUFFIX } }); };
            await window.efb_init_step3();
            const o = document.querySelector('#efb_target_form option');
            return o ? o.textContent : '';
          }).catch((e) => String(e));
          const xss = await page.evaluate(() => document.querySelectorAll('[data-efb-xss]').length);
          check('Auto-Populate › Target form: the load error reads the plain server message (escaped once)', PLAIN(v) && xss === 0, v);
          await page.close();
        }
        const cnt = pageSrc.code.split('\n').filter((l) => /countEl\.textContent\s*=/.test(l));
        check('Auto-Populate › Datasets: the counter is written with the plain phrase', cnt.length > 0 && cnt.every((l) => /dec\w*\(|plain|&#0\*39/.test(l)), cnt);
        const sim = simple.code.split('\n').filter((l) => /textContent\s*=.*efb_text\(/.test(l));
        check('Auto-Populate › API integrations: no esc_html__() phrase is written with textContent undecoded', sim.length === 0, sim);
      }
    }

    /* r5: the deactivation feedback modal (Plugins screen, deactivation-feedback-efb.js). efb_deactivate.text is
       strings_efb() (esc_html__() output) and the AJAX 'message' too (sendFailed, detailsRequired, the 403s,
       thanksMessage / couponIssued); the modal writes them with textContent, so each is decoded exactly once. */
    {
      const DEACT_KEYS = ['chooseReason', 'detailsRequired', 'detailsTooShort', 'sending', 'sendFailed', 'thanksMessage', 'copied'];
      const deactPage = async (answer) => {
        const page = await browser.newPage();
        await page.setContent('<!doctype html><html><body><div id="efb-deactivate-modal"><div class="efb-deactivate-box"><div class="efb-deactivate-body">'
          + '<div class="efb-deactivate-reason" data-reason="bug" data-detail="1" data-contact="0"><input type="radio" name="efb_deactivate_reason" value="bug"><div class="efb-deactivate-panel"><textarea class="efb-deactivate-details"></textarea></div></div>'
          + '<div class="efb-deactivate-reason" data-reason="other" data-detail="0" data-contact="0"><input type="radio" name="efb_deactivate_reason" value="other"></div>'
          + '<p class="efb-deactivate-error" hidden></p></div><div class="efb-deactivate-done" hidden><p class="efb-deactivate-done-message"></p></div>'
          + '<button class="efb-deactivate-skip"></button><button class="efb-deactivate-submit"></button><button class="efb-deactivate-continue" hidden></button></div></div></body></html>');
        await page.addScriptTag({ content: SETUP });
        await page.evaluate(({ keys, answer }) => {
          const text = {}; keys.forEach((k) => { text[k] = k + window.EFB_SUFFIX; });
          window.efb_deactivate = { ajaxUrl: '/ajax', nonce: 'n', plugin: 'easy-form-builder/easy-form-builder.php', minBugText: 15, text };
          window.fetch = () => (answer ? Promise.resolve({ json: () => Promise.resolve(answer) }) : new Promise(() => {}));
          window.setTimeout = ((st) => (fn, ms) => st(fn, ms > 2000 ? 1e9 : ms))(window.setTimeout); // no auto-continue
        }, { keys: DEACT_KEYS, answer });
        await page.addScriptTag({ content: JS('deactivation-feedback-efb.js') });
        return page;
      };
      const err = (page) => page.evaluate(() => document.querySelector('.efb-deactivate-error').textContent);
      let page = await deactPage(null);
      await page.evaluate(() => document.querySelector('.efb-deactivate-submit').click());
      check('Deactivation feedback: "choose one of the options" reads the plain phrase', PLAIN(await err(page)), await err(page));
      await page.evaluate(() => { const r = document.querySelector('input[value="bug"]'); r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); document.querySelector('.efb-deactivate-submit').click(); });
      check('Deactivation feedback: "add a short description" reads the plain phrase', PLAIN(await err(page)), await err(page));
      const sending = await page.evaluate(() => { document.querySelector('.efb-deactivate-details').value = 'The form does not send any e-mail at all.'; const b = document.querySelector('.efb-deactivate-submit'); b.click(); return b.textContent; });
      check('Deactivation feedback: the Sending… button label reads the plain phrase', PLAIN(sending), sending);
      await page.close();
      for (const [label, answer] of [['a refused send (ok:false, sendFailed)', { success: true, data: { ok: false, message: SERVER_M } }],
        ['a 403 (security check failed)', { success: false, data: { message: SERVER_M } }]]) {
        page = await deactPage(answer);
        await page.evaluate(() => { const r = document.querySelector('input[value="other"]'); r.checked = true; document.querySelector('.efb-deactivate-submit').click(); });
        await page.waitForTimeout(100);
        const t = await err(page);
        check('Deactivation feedback: ' + label + ' reads the plain server message (escaped once)', PLAIN_M(t), t);
        check('Deactivation feedback: ' + label + ' never becomes markup', await noXss(page));
        await page.close();
      }
      page = await deactPage({ success: true, data: { ok: true, message: SERVER_M, coupon: { state: 'none', code: '' } } });
      await page.evaluate(() => { const r = document.querySelector('input[value="other"]'); r.checked = true; document.querySelector('.efb-deactivate-submit').click(); });
      await page.waitForTimeout(100);
      const done = await page.evaluate(() => document.querySelector('.efb-deactivate-done-message').textContent);
      check('Deactivation feedback: the thank-you message reads plain (escaped once)', PLAIN_M(done), done);
      page.on('pageerror', () => {});
      await page.close();
      page = await deactPage(null);
      await page.evaluate(() => { window.fetch = () => Promise.reject(new Error('offline')); const r = document.querySelector('input[value="other"]'); r.checked = true; document.querySelector('.efb-deactivate-submit').click(); });
      await page.waitForTimeout(100);
      check('Deactivation feedback: a network failure reads the plain phrase (sendFailed)', PLAIN(await err(page)), await err(page));
      await page.close();
    }

    /* r5: the review request modal (review-request-efb.js). efb_review.text and the outcome texts are esc_html__()
       output (a phrase pushed from the server included), and so is the AJAX 'message' (errUsername, errEmail,
       errComment, failed, the 403s / 400); every one is written with textContent and decoded exactly once. */
    {
      const RV_KEYS = ['r0', 'r1', 'r2', 'r3', 'r4', 'r5', 'sending', 'errUsername', 'errEmail', 'errComment', 'failed'];
      const rvPage = async (answer) => {
        const page = await browser.newPage();
        const step = (n, inner) => '<div class="efb-review__step" data-efb-review-step="' + n + '" hidden>' + (inner || '') + '</div>';
        await page.setContent('<!doctype html><html><body><div id="efb-review-modal" hidden><div class="efb-dlg__shell" tabindex="-1">'
          + step('ask', [1, 2, 3, 4, 5].map((s) => '<button data-efb-review-rate="' + s + '"></button>').join('') + '<p data-efb-review-hint></p>')
          + step('praise') + step('claim', '<input data-efb-review-username><input data-efb-review-email>')
          + step('checking', '<ol data-efb-review-checks><li><i></i></li><li><i></i></li><li><i></i></li></ol>')
          + step('result', '<i data-efb-review-result-icon></i><h2 data-efb-review-result-title></h2><p data-efb-review-result-lead></p><p data-efb-review-result-detail hidden><i data-efb-review-detail-icon></i><span data-efb-review-detail-text></span></p>')
          + step('feedback', '<textarea data-efb-review-comment></textarea><input type="checkbox" data-efb-review-contact>') + step('sent')
          + '<p data-efb-review-error hidden></p><div class="efb-dlg__foot">'
          + ['later', 'getCode', 'send', 'done', 'retry'].map((a) => '<button data-efb-review-action="' + a + '"><span>' + a + '</span></button>').join('')
          + '</div></div></div></body></html>');
        await page.addScriptTag({ content: SETUP });
        await page.evaluate(({ keys, answer }) => {
          const S = window.EFB_SUFFIX; const text = {}; keys.forEach((k) => { text[k] = k + S; });
          const oc = (k) => ({ icon: 'bi-x', tone: 'good', detailIcon: 'bi-y', actions: ['done'], title: k + 'Title' + S, lead: k + 'Lead' + S, detail: k + 'Detail' + S });
          window.efb_review = { ajaxUrl: '/ajax', nonce: 'n', threshold: 4, preview: 0, text, outcomes: { granted: oc('granted'), server: oc('server') } };
          window.efbAnswer = answer;
          window.fetch = () => (window.efbAnswer ? Promise.resolve({ json: () => Promise.resolve(window.efbAnswer) }) : new Promise(() => {}));
        }, { keys: RV_KEYS, answer });
        await page.addScriptTag({ content: JS('review-request-efb.js') });
        return page;
      };
      const err = (page) => page.evaluate(() => document.querySelector('[data-efb-review-error]').textContent);
      const show = (page, name) => page.evaluate((n) => { document.querySelectorAll('[data-efb-review-step]').forEach((s) => { s.hidden = s.getAttribute('data-efb-review-step') !== n; }); }, name);
      let page = await rvPage(null);
      const hint = await page.evaluate(() => document.querySelector('[data-efb-review-hint]').textContent);
      check('Review request: the star hint reads the plain phrase', PLAIN(hint), hint);
      await show(page, 'claim');
      await page.evaluate(() => document.querySelector('[data-efb-review-action="getCode"]').click());
      check('Review request: "enter your WordPress.org username" reads the plain phrase', PLAIN(await err(page)), await err(page));
      await page.evaluate(() => { document.querySelector('[data-efb-review-username]').value = 'jo'; document.querySelector('[data-efb-review-action="getCode"]').click(); });
      check('Review request: "enter a valid email" reads the plain phrase', PLAIN(await err(page)), await err(page));
      await show(page, 'feedback');
      await page.evaluate(() => document.querySelector('[data-efb-review-action="send"]').click());
      check('Review request: "pick a topic or write a sentence" reads the plain phrase', PLAIN(await err(page)), await err(page));
      const sending = await page.evaluate(() => { document.querySelector('[data-efb-review-comment]').value = 'More fields'; const b = document.querySelector('[data-efb-review-action="send"]'); b.click(); return b.querySelector('span').textContent; });
      check('Review request: the Sending… button label reads the plain phrase', PLAIN(sending), sending);
      await page.close();

      for (const [label, answer] of [['a refused feedback (ok:false)', { success: true, data: { ok: false, message: SERVER_M } }], ['a 403 (security check failed)', { success: false, data: { message: SERVER_M } }]]) {
        page = await rvPage(answer);
        await show(page, 'feedback');
        await page.evaluate(() => { document.querySelector('[data-efb-review-comment]').value = 'More fields'; document.querySelector('[data-efb-review-action="send"]').click(); });
        await page.waitForTimeout(100);
        const t = await err(page);
        check('Review request › Feedback: ' + label + ' reads the plain server message (escaped once)', PLAIN_M(t), t);
        check('Review request › Feedback: ' + label + ' never becomes markup', await noXss(page));
        await page.close();
      }
      page = await rvPage({ success: true, data: { ok: false, message: SERVER_M } });
      await show(page, 'claim');
      await page.evaluate(() => { document.querySelector('[data-efb-review-username]').value = 'jo'; document.querySelector('[data-efb-review-email]').value = 'jo@example.test'; document.querySelector('[data-efb-review-action="getCode"]').click(); });
      await page.waitForTimeout(2300);
      const claimErr = await err(page);
      check('Review request › Claim: a refused claim (errUsername / failed) reads the plain server message (escaped once)', PLAIN_M(claimErr), claimErr);
      await page.evaluate(() => { window.efbAnswer = { success: true, data: { ok: true, outcome: 'granted', email: 'jo@example.test' } }; document.querySelector('[data-efb-review-action="getCode"]').click(); });
      await page.waitForTimeout(2300);
      const res = await page.evaluate(() => ['title', 'lead'].map((k) => document.querySelector('[data-efb-review-result-' + k + ']').textContent).concat(document.querySelector('[data-efb-review-detail-text]').textContent));
      check('Review request › Result: the outcome title, lead and detail read the plain phrases', res.length === 3 && res.every(PLAIN), res);
      check('Review request: no decoded text ever becomes markup', await noXss(page));
      await page.close();
    }

    /* r5: a local function that writes its first parameter as text (showError(message) → errorLine.textContent =
       message; failGracefully(message) → showError(message)) is a text sink too, for the guards below. */
    const sinkFns = (lines) => {
      const names = new Set();
      for (let pass = 0; pass < 3; pass++) {
        lines.forEach((l, i) => {
          const m = l.match(/^(\s*)function\s+(\w+)\s*\(\s*(\w+)/);
          if (!m || names.has(m[2])) return;
          for (let j = i + 1; j < lines.length && !new RegExp('^' + m[1] + '\\}').test(lines[j]); j++) {
            if (new RegExp('(textContent\\s*\\+?=|innerText\\s*=)\\s*' + m[3] + '\\b').test(lines[j])
              || [...names].some((n) => new RegExp('\\b' + n + '\\(\\s*' + m[3] + '\\b').test(lines[j]))) { names.add(m[2]); break; }
          }
        });
      }
      return [...names];
    };
    const sinkRe = (base, lines) => { const fns = sinkFns(lines); return new RegExp('(' + base + (fns.length ? '|\\b(?:' + fns.join('|') + ')\\(' : '') + ')'); };

    /* Source guard: an efb_var.text phrase (esc_html__() output) written with textContent / innerText / title /
       placeholder / setAttribute / confirm() / alert() must be decoded once on that line. */
    {
      const dir = path.join(ROOT, 'includes/admin/assets/js');
      const hits = [];
      /* r5: also cfg.text.X / efb_….text.X (a localized table of esc_html__() phrases, e.g. efb_deactivate.text),
         a local sink function (showError(cfg.text.X)), and an undecoded alias of such a table
         (var text = cfg.text || {}; … showError(text.failed)). */
      const TABLE = /\b(?:efb_var|cfg|efb_\w+)\.text(?:\.\w+|\[)/;
      const DEC = /plain_efb|\bdec\w*\(|decT|decode|&#0\*39|editFieldN|textContent = T\(/;
      for (const f of fs.readdirSync(dir).filter((x) => /\.js$/.test(x) && !/\.min/.test(x))) {
        const lines = fs.readFileSync(path.join(dir, f), 'utf8').split('\n');
        const SINK1 = sinkRe('textContent\\s*\\+?=|innerText\\s*=|\\.title\\s*=|\\.placeholder\\s*=|setAttribute\\(|\\bconfirm\\(|\\balert\\(', lines);
        const aliases = [];
        lines.forEach((l, i) => {
          const a = l.match(/(?:var|let|const)\s+(\w+)\s*=\s*(?:window\.)?(?:cfg|efb_\w+)\.text\s*(?:\|\||;)/);
          if (a && !DEC.test(l)) aliases.push(a[1]);
          if (!SINK1.test(l)) return;
          const viaAlias = aliases.some((n) => new RegExp('\\b' + n + '(?:\\.\\w+|\\[)').test(l));
          if (!TABLE.test(l) && !viaAlias) return;
          if (DEC.test(l)) return; // decoded, or a __() phrase
          hits.push(f + ':' + (i + 1));
        });
      }
      check('Source guard: no esc_html__() phrase written as text without one decode', hits.length === 0, hits);
    }

    /* Source guard (r3): a local helper that returns efb_var.text[k] without decoding it (const t = (k, fb) => …) is
       only for markup; a line that writes its result as text (textContent / title / value / setAttribute / confirm /
       alert), escapes it again (esc…() of it), or returns it from a function whose result is text is flagged. The
       helpers below are checked by hand: they only feed innerHTML or attribute markup, where esc_html__() output is
       already escaped once. And a server message (res.data.m / r.m) is esc_html__() / text_efb() output on these
       screens: written as text or escaped again it must be decoded once (verify-settings-efb.js: the server sends
       plain text with __() / t_plain(), so it is escaped there exactly once). */
    {
      const MARKUP_ONLY = {
        // the e-mail prompt copy goes into alert_message_efb() / dialog markup; efb_confirm_efb() and
        // alert_message_efb() take esc_html__() text (they decode / insert it once)
        'admin-efb.js': ['t@efb_builder_prompt_copy', 'T@actionSendData_emsFormBuilder', 't@pro_show_efb'],
        'field-rules-builder-efb.js': ['Th'], // lintHtml(): returned as markup for innerHTML
        'response-viewer-efb.js': ['T@efbRptViewerBlockEfb', 'vrfTxtEfb@fun_emsFormBuilder_show_messages'], // markup
        'list_form-efb.js': ['t@efb_csv_opt_val_el_efb', 't@efb_secret_placeholder_efb', 't@efb_secret_tools_efb'],
        'val-efb.js': ['efb_prv_text_efb'], // efb_prv_nostore_note_efb(): markup
      };
      // admin-bar-dev-mode-efb.js: class-Emsfb-admin-bar.php sends its labels and every 'message' as __() plain text.
      const SERVER_PLAIN = ['verify-settings-efb.js', 'admin-bar-dev-mode-efb.js'];
      const dir = path.join(ROOT, 'includes/admin/assets/js');
      const hits = [];
      for (const f of fs.readdirSync(dir).filter((x) => /\.js$/.test(x) && !/\.min/.test(x))) {
        const lines = fs.readFileSync(path.join(dir, f), 'utf8').split('\n');
        const fnAt = (i) => { for (let j = i; j >= 0; j--) { const m = lines[j].match(/^\s*(?:async\s+)?function\s+(\w+)/); if (m) return m[1]; } return ''; };
        lines.forEach((l, i) => {
          const m = l.match(/(?:const|let|var)\s+(\w+)\s*=\s*(?:function\s*)?\(\s*\w+\s*,\s*\w+\s*\)\s*(?:=>)?.*efb_var\.text(?:\[|\s*&&)/);
          if (!m || /dec\w*\(|decode|plain|unent|&#0\*39/.test(l)) return;
          const name = m[1];
          const allow = MARKUP_ONLY[f] || [];
          if (allow.includes(name) || allow.includes(name + '@' + fnAt(i))) return;
          const sink = new RegExp('(textContent\\s*\\+?=|innerText\\s*=|\\.title\\s*=|\\.placeholder\\s*=|\\.value\\s*=|setAttribute\\(|\\bconfirm\\(|\\balert\\(|\\besc\\w*\\(\\s*\\(?|validate:|\\breturn\\b|:\\s*)[^;]*\\b' + name + '\\(');
          for (let j = i + 1; j < Math.min(lines.length, i + 80); j++) {
            if (new RegExp('(?:const|let|var)\\s+' + name + '\\s*=').test(lines[j]) || /^(?:async\s+)?function\s/.test(lines[j])) break;
            if (sink.test(lines[j]) && !/dec\w*\(|plain_efb|decode/.test(lines[j])) hits.push(f + ':' + (j + 1) + ' ' + name + '() from :' + (i + 1));
          }
        });
        if (SERVER_PLAIN.includes(f)) continue;
        /* r4: any server message (res.data.m, x && x.m, x.m ||, data.m ?), on the sink line or kept in a variable
           first and written within the next lines. plain( counts as a decode: every local plain / dec helper is
           checked below to decode &#039; (esc_html__()'s form). */
        /* r5: also data.message / response.data.message (wp_send_json_* 'message', esc_html__() output) and a
           local sink function (showError(data.message), failGracefully(message)). */
        const SRV = /(res\.data\.m\b|\b(\w+)\s*&&\s*\2\.m\b|\b\w+\.m\s*\|\||\bdata\.m\s*\?|(?:\bdata|\.data)\.message\b)/;
        const SINK = sinkRe('textContent\\s*\\+?=|innerText\\s*=|\\besc\\w*\\(\\s*\\(?', lines);
        const DECODED = /\bdec\w*\(|\bplain\w*\(|decode/;
        /* Checked by hand: not an esc_html__() message, or decoded where it is fetched. */
        const SERVER_OK = {
          'form-access-builder-efb.js': [/esc\(r\.m \|\| ''\)/], // r.m is the ending's own text (rule data) in a textarea
          'list_form-efb.js': [
            /x && x\.m \? String\(x\.m\)/, // Payments\Readiness issues: __() plain text, escaped once for the title
            /textContent = [^;]*\br\.m \|\| efb_txt_plain_efb\(/, // efb_privacy_post_efb() decodes m once (plainM)
          ],
          // the onboarding e-mail check: saved.data.message is decoded on the next line (efb_onboarding_decode_efb)
          'val-efb.js': [/efb_onboarding_back_to_address_efb\(\(saved && saved\.data && saved\.data\.message\)$/],
        };
        const ok = (x) => (SERVER_OK[f] || []).some((re) => re.test(x));
        lines.forEach((l, i) => {
          if (new RegExp(SINK.source + '[^;]*' + SRV.source.replace('\\2', '\\3')).test(l) && !DECODED.test(l) && !ok(l)) hits.push(f + ':' + (i + 1) + ' server message');
          const v = l.match(/(?:const|let|var)\s+(\w+)\s*=\s*([^;]*)/);
          if (!v || !SRV.test(v[2]) || DECODED.test(v[2]) || ok(l)) return;
          for (let j = i + 1; j < Math.min(lines.length, i + 8); j++) {
            if (new RegExp(SINK.source + '[^;]*\\b' + v[1] + '\\b').test(lines[j]) && !DECODED.test(lines[j])) hits.push(f + ':' + (j + 1) + ' server message kept in ' + v[1] + ' (:' + (i + 1) + ')');
          }
        });
      }
      check('Source guard: no undecoded phrase helper or server message written as text or escaped twice', hits.length === 0, hits);
    }

    /* r4: every local decode helper (dec… / plain…) of the admin scripts decodes esc_html__()'s &#039; and each
       entity once (entries-efb.js plain() knew only &#39;, so &#039; stayed in its edit / upload errors).
       r5: a helper is never skipped because it cannot run on its own. It is read whole (one line or several), run in
       Chromium (a helper may use document), and each name it needs from its file (entries-efb.js plain() → dec(),
       l10n-settings-efb.js decode() → ENT) is read from that file and given to it. A helper that still throws, or
       that cannot be read, is a failure. A helper for a table (decodeTexts(obj)) is given { k: phrase }. */
    {
      const dir = path.join(ROOT, 'includes/admin/assets/js');
      /* The declaration that starts at line i, whole: brackets balanced (strings, template literals, regex literals
         and // comments skipped); it ends at a ';' or a line end at depth 0 not followed by a continuation line. */
      const stmtAt = (lines, i) => {
        const start = lines[i].search(/\b(?:const|let|var|function)\b/);
        let out = ''; let depth = 0; let opened = false;
        for (let j = i; j < lines.length && j < i + 200; j++) {
          const l = j === i ? lines[j].slice(start) : lines[j];
          let prev = '';
          for (let k = 0; k < l.length; k++) {
            const c = l[k];
            if (c === '/' && l[k + 1] === '/') break;
            if (c === '"' || c === "'" || c === '`') { let q = k + 1; while (q < l.length && l[q] !== c) q += l[q] === '\\' ? 2 : 1; k = q; prev = c; continue; }
            if (c === '/' && /[(,=:[!&|?{};+]|^$/.test(prev)) { let q = k + 1, cls = false; while (q < l.length && (cls || l[q] !== '/')) { if (l[q] === '\\') q++; else if (l[q] === '[') cls = true; else if (l[q] === ']') cls = false; q++; } k = q; prev = '/'; continue; }
            if ('([{'.includes(c)) { depth++; opened = true; } else if (')]}'.includes(c)) depth--;
            if (c === ';' && depth === 0) return out + l.slice(0, k + 1);
            if (!/\s/.test(c)) prev = c;
          }
          out += l + '\n';
          if (depth === 0 && opened) {
            const next = (lines[j + 1] || '').trim();
            if (!/^(\.|\?|:|\|\||&&|\+)/.test(next)) return out;
          }
        }
        return null;
      };
      const defOf = (lines, name, before) => {
        const re = new RegExp('^\\s*(?:(?:const|let|var)\\s+' + name + '\\s*=|function\\s+' + name + '\\s*\\()');
        let at = -1;
        for (let j = 0; j < lines.length; j++) if (re.test(lines[j]) && (at === -1 || j <= before)) at = j;
        return at === -1 ? null : stmtAt(lines, at);
      };
      const IN = "l&#039;x&amp;y&quot;z &amp;lt;b&amp;gt;";
      const WANT = "l'x&y\"z &lt;b&gt;";
      const page = await browser.newPage();
      const bad = []; let n = 0;
      for (const f of fs.readdirSync(dir).filter((x) => /\.js$/.test(x) && !/\.min/.test(x))) {
        const lines = fs.readFileSync(path.join(dir, f), 'utf8').split('\n');
        for (let i = 0; i < lines.length; i++) {
          const m = lines[i].match(/^\s*(?:(?:const|let|var)\s+((?:dec|plain)\w*)\s*=\s*(?:function\s*)?\(?\s*\w+[^)=]*\)?\s*(?:=>|\{)|function\s+((?:dec|plain)\w*)\s*\(\s*\w+)/);
          if (!m) continue;
          const name = m[1] || m[2];
          const own = stmtAt(lines, i);
          const where = f + ':' + (i + 1) + ' ' + name + '()';
          if (!own) { bad.push(where + ' could not be read'); continue; }
          const deps = [];
          let r;
          for (let tries = 0; tries < 8; tries++) {
            r = await page.evaluate(({ src, name, IN }) => {
              try {
                const fn = new Function(src + '\nreturn ' + name + ';')();
                let out = fn(IN);
                if (out && typeof out === 'object') { const o = fn({ k: IN }); out = o && typeof o === 'object' ? o.k : out; }
                return { out };
              } catch (e) { return { err: String(e && e.message || e), ref: e instanceof ReferenceError }; }
            }, { src: deps.concat(own).join('\n'), name, IN });
            const missing = r.ref && (r.err.match(/^(\w+) is not defined/) || [])[1];
            if (!missing) break;
            const d = defOf(lines, missing, i);
            if (!d || deps.includes(d)) break;
            deps.unshift(d);
          }
          if (r.err) { bad.push(where + ' throws: ' + r.err); continue; }
          if (typeof r.out !== 'string' || r.out === IN) continue; // not a decoder
          n++;
          if (r.out !== WANT) bad.push(where + ' → ' + r.out);
        }
      }
      await page.close();
      check('Local decode helpers decode &#039; / &amp; / &quot; exactly once (' + n + ' checked, none skipped)', n >= 3 && bad.length === 0, bad);
    }

    /* Google Sheets add-on settings page (googlesheet-efb.js): server messages, the stored test result and sync log. */
    /* EFB_GOOGLESHEET_DIR, else the installed vendor/googlesheet (what ships from that checkout); a checkout behind its
       upstream is named in a [WARN] line, EFB_ADDON_REF=<ref> tests a git ref instead (tests/addon-source-lib.js). */
    const gsSrc = require('./addon-source-lib.js').addonSource('googlesheet', 'EFB_GOOGLESHEET_DIR', 'assets/js/googlesheet-efb.js');
    if (!gsSrc) { skipAddon('Google Sheets (googlesheet) checks', 'googlesheet', 'EFB_GOOGLESHEET_DIR', 'assets/js/googlesheet-efb.js'); } else {
      console.log('[INFO] Google Sheets add-on source: ' + gsSrc.from);
      if (gsSrc.warn) console.log('[WARN] ' + gsSrc.warn);
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="efb-gs-alert" style="display:none"></div><div id="efb-googlesheet-root"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: `
        window.efb_google_sheet = { ajax_url: '/ajax', nonce: 'n', text: window.efbPhrases,
          settings: { enabled: 1, active_connection_id: 'c1', my_email: '', openssl: true, connections: [{ id: 'c1', label: 'Main', client_email: 'sa@example.iam.gserviceaccount.com', last_test: { ok: false, message: 'Token request failed l&#039;x&amp;y&quot;z' } }] },
          forms: [{ id: 5, name: 'Contact' }], bindings: { 5: { enabled: 1, spreadsheet_id: 'abc123', sheet_tab: 'Sheet1' } }, last_sync: { 5: { status: 'error', message: 'Sheet not shared l&#039;x&amp;y&quot;z' } }, templates: [] };
        jQuery.post = function () { var d = jQuery.Deferred(); d.resolve({ success: false, data: { message: 'Access denied l&#039;x&amp;y&quot;z' } }); return d.promise(); };` });
      await page.addScriptTag({ content: gsSrc.code });
      await page.waitForTimeout(200);
      const conn = await page.evaluate(ENTITY_SCAN, '#efb-googlesheet-root');
      const testMsg = await page.evaluate(() => { const e = document.querySelector('.efb-gs-conn-card-test'); return e ? e.textContent.trim() : ''; });
      check('Google Sheets: the stored test result reads the plain message', testMsg.includes("l'x&y\"z") && !/&(#0*39|amp|quot);/.test(testMsg), testMsg);
      check('Google Sheets › Connections: no phrase shows an entity', conn.bad.length === 0, conn.bad.slice(0, 6));
      await page.click('.efb-gs-retest-connection').catch(() => {});
      await page.waitForTimeout(150);
      const alertTxt = await page.evaluate(() => document.getElementById('efb-gs-alert').textContent.trim());
      check('Google Sheets: a server message in the notice reads plain (escaped once)', alertTxt === "Access denied l'x&y\"z", alertTxt);
      await page.evaluate(() => { const a = document.getElementById('efb-gs-nav-tab-bindings'); if (a) a.click(); });
      await page.waitForTimeout(200);
      const b = await page.evaluate(() => {
        const badge = Array.from(document.querySelectorAll('.badge[title]')).map((e) => e.getAttribute('title'));
        const open = Array.from(document.querySelectorAll('.efb-gs-open-link')).map((e) => e.textContent.trim());
        return { badge, open };
      });
      const ok = (x) => typeof x === 'string' && x.includes("l'x&y\"z") && !/&(#0*39|amp|quot);/.test(x);
      check('Google Sheets › Bindings: the last-sync tooltip reads the plain message', b.badge.some(ok), b);
      check('Google Sheets › Bindings: the Open link reads the plain phrase', b.open.length > 0 && b.open.every(ok), b);
      const src = gsSrc.code;
      check('Google Sheets: "columns written" and every Open link use the plain phrase (tp)', !/esc\(fmt\(enabledTotal === 1 \? t\(/.test(src) && !/openLink\([^;]*,\s*t\('gs_open'/.test(src));
      await page.close();
    }
  } finally {
    await browser.close();
  }
  console.log(`RESULTS: ${pass} passed, ${fail} failed` + (skipped.length ? `, SKIPPED: ${skipped.join('; ')}` : ''));
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
