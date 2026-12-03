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
  } finally {
    await browser.close();
  }
  console.log(`RESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
