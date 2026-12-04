/**
 * P2 final-escape: admin screens show a phrase with an apostrophe, an ampersand or a quote as it is, never as
 * &#039; / &amp; / &quot; (double escaping).
 *
 * efb_var.text (and efb_dw.text) carry esc_html__() output, so a French "l'adresse" arrives as l&#039;adresse.
 * A script that escapes it again before innerHTML, or writes it with textContent, showed the entity to the admin.
 * Each screen below is drawn in Chromium with the shipped script and phrases escaped the way esc_html__() does
 * (every phrase ends in " l&#039;x&amp;y&quot;z"); the visible text and the aria-label / title / placeholder
 * attributes must read l'x&y"z and never show an entity.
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
  window.EFB_SUFFIX = ' l&#039;x&amp;y&quot;z';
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
  return { bad: out, seen };
};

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
        const b = window.efbEmailBuilder.getState().blocks.slice(-3);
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
        st.blocks[st.blocks.length - 1].data.alt = 'Old l&#039;x&amp;y';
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

    /* Google Sheets add-on settings page (googlesheet-efb.js): server messages, the stored test result and sync log. */
    const gsJs = [process.env.EFB_GOOGLESHEET_DIR || '', path.join(ROOT, 'vendor/googlesheet'), '/home/user/vendores-efb/googlesheet']
      .map((d) => d && path.join(d, 'assets/js/googlesheet-efb.js')).find((f) => f && fs.existsSync(f));
    if (!gsJs) { console.log('[SKIP] Google Sheets add-on source not found'); } else {
      const page = await browser.newPage();
      await page.setContent('<!doctype html><html><body><div id="efb-gs-alert" style="display:none"></div><div id="efb-googlesheet-root"></div></body></html>');
      await page.addScriptTag({ content: SETUP });
      await page.addScriptTag({ content: JS('jquery.min-efb.js') });
      await page.addScriptTag({ content: `
        window.efb_google_sheet = { ajax_url: '/ajax', nonce: 'n', text: window.efbPhrases,
          settings: { enabled: 1, active_connection_id: 'c1', my_email: '', openssl: true, connections: [{ id: 'c1', label: 'Main', client_email: 'sa@example.iam.gserviceaccount.com', last_test: { ok: false, message: 'Token request failed l&#039;x&amp;y&quot;z' } }] },
          forms: [{ id: 5, name: 'Contact' }], bindings: { 5: { enabled: 1, spreadsheet_id: 'abc123', sheet_tab: 'Sheet1' } }, last_sync: { 5: { status: 'error', message: 'Sheet not shared l&#039;x&amp;y&quot;z' } }, templates: [] };
        jQuery.post = function () { var d = jQuery.Deferred(); d.resolve({ success: false, data: { message: 'Access denied l&#039;x&amp;y&quot;z' } }); return d.promise(); };` });
      await page.addScriptTag({ content: fs.readFileSync(gsJs, 'utf8') });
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
      const src = fs.readFileSync(gsJs, 'utf8');
      check('Google Sheets: "columns written" and every Open link use the plain phrase (tp)', !/esc\(fmt\(enabledTotal === 1 \? t\(/.test(src) && !/openLink\([^;]*,\s*t\('gs_open'/.test(src));
      await page.close();
    }
  } finally {
    await browser.close();
  }
  console.log(`RESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
