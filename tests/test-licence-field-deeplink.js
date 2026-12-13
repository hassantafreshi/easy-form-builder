/**
 * QA round 4, item 6: the card for a refused Pro restore links to
 * ?page=Emsfb&state=setting&tab=general&field=activeCode_emsFormBuilder. The settings screen rewrites the address to
 * ?tab= only before it draws (fun_show_content_page_emsFormBuilder), so the field must still be found and focused
 * after that rewrite; any other field= value is ignored. Runs the real functions of list_form-efb.js in a small fake page.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

let pass = 0, fail = 0;
function t(name, ok, detail) { if (ok) { pass++; console.log('[PASS] ' + name); } else { fail++; console.log('[FAIL] ' + name + (detail !== undefined ? '\n    ' + String(detail).slice(0, 500) : '')); } }

const src = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/list_form-efb.js'), 'utf8');
const fnSrc = (name) => { const a = src.indexOf('function ' + name + '('); const b = src.indexOf('\n}\n', a); return a < 0 ? '' : src.slice(a, b + 3); };
// Top-level lines of the file that the functions read (the tab lists and any boot-time capture of field=).
const lexical = src.split('\n').filter((l) => /^(const|let|var) (EFB_SETTING_TAB|efb_deep_)/.test(l));
const aliases = src.slice(src.indexOf('const EFB_SETTING_TAB_ALIASES_EFB'), src.indexOf('};', src.indexOf('const EFB_SETTING_TAB_ALIASES_EFB')) + 2);

function run(search) {
  const focused = [];
  const el = (id) => ({ id, classList: { add() {}, remove() {}, contains: () => false }, setAttribute() {}, getAttribute: (a) => (a === 'data-bs-target' ? '#pane' : null), dataset: {}, scrollIntoView() {}, focus() { focused.push(id); }, addEventListener() {} });
  const fields = { activeCode_emsFormBuilder: el('activeCode_emsFormBuilder'), track_code_emsFormBuilder: el('track_code_emsFormBuilder'), 'nav-tab': el('nav-tab') };
  const loc = { search };
  const setUrl = (u) => { loc.search = u.replace(/^[^?]*/, ''); };
  const ctx = {
    URLSearchParams, console, setTimeout,
    window: null, location: loc,
    history: { pushState: (s, x, u) => setUrl(u), replaceState: (s, x, u) => setUrl(u) },
    document: { getElementById: (id) => fields[id] || null, querySelector: (q) => (/data-efb-tab|#pane/.test(q) ? el('tab') : null), querySelectorAll: () => [] },
    sanitize_text_efb: (s) => (s == null ? s : String(s)), getUrlparams_efb: new URLSearchParams(search), efb_var: { text: {} },
    fun_backButton_efb() {}, fun_hande_active_page_emsFormBuilder() {}, alert_message_efb() {},
    // The settings screen draws, then (as at the end of fun_show_setting__emsFormBuilder) applies the deep link.
    fun_show_setting__emsFormBuilder: () => ctx.efb_apply_setting_deeplink(),
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  const names = ['efb_setting_tab_slug_efb', 'efb_normalize_setting_tab_efb', 'efb_setting_tab_url_efb', 'efb_open_setting_tab_efb', 'efb_bind_setting_tabs_efb', 'efb_apply_setting_deeplink', 'fun_show_content_page_emsFormBuilder'];
  vm.runInContext(lexical.filter((l) => !/ALIASES/.test(l)).join('\n') + '\n' + aliases + '\n' + names.map(fnSrc).join('\n') + '\nthis.efb_apply_setting_deeplink = efb_apply_setting_deeplink;\nfun_show_content_page_emsFormBuilder("setting");', ctx);
  return { focused, url: loc.search };
}

const a = run('?page=Emsfb&state=setting&tab=general&field=activeCode_emsFormBuilder');
t('1 the card\'s link opens General and focuses the activation code field (after the screen rewrites the address)', a.focused.join() === 'activeCode_emsFormBuilder', JSON.stringify(a));
t('1 the address keeps its usual form (?tab= only), so Back and bookmarks work as before', a.url === '?page=Emsfb&state=setting&tab=general', a.url);
const b = run('?page=Emsfb&state=setting&tab=general');
t('2 no field=: nothing is focused', b.focused.length === 0, JSON.stringify(b));
const c = run('?page=Emsfb&state=setting&tab=general&field=track_code_emsFormBuilder');
t('3 any other field=: ignored', c.focused.length === 0, JSON.stringify(c));

console.log('\nRESULTS: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail ? 1 : 0);
