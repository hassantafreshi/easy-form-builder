/**
 * R6 G4-6: the owner's entry viewer (wp-admin) shows the answers in full from the top, not in a small box scrolled
 * to the bottom; an entry with no notes shows one "Add note" button, not an empty box; and no row is ever labelled
 * "undefined:" (the page-link row is dropped wherever it sits, the access-list rows and any other nameless row get
 * a real label, a nameless empty row is left out). The stored entry is never changed: the viewer works on a copy.
 * Run: node tests/test-entry-viewer-panel.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

let passed = 0, failed = 0;
function t(name, actual, expected) {
  const a = JSON.stringify(actual), e = JSON.stringify(expected);
  if (a === e) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + ': expected ' + e + ', got ' + a); }
}
const ROOT = path.join(__dirname, '..');
const rv = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/response-viewer-efb.js'), 'utf8');
const css = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/response-viewer-efb.css'), 'utf8');

/* 1. The rows the viewer shows. */
const m = rv.match(/^function efb_resp_rows_efb\(content, text\) \{[\s\S]*?\n\}\n/m);
t('the viewer has efb_resp_rows_efb()', !!m, true);
const ctx = {};
if (m) vm.runInNewContext(m[0] + '\nthis.f = efb_resp_rows_efb;', ctx);
const f = ctx.f || ((c) => c);
const stored = [
  { id_: 'em', name: 'Email', type: 'email', value: 'a@b.c', amount: '3' },
  { type: 'w_link', value: 'https://example.test/', amount: -1 },
  { id_: 'access_id', type: 'text', value: 'x4@example.test', amount: -1 },
  { id_: 'access_name', type: 'text', value: 'Reza', amount: -1 },
  { id_: 'zz9nolabel', type: 'text', value: 'kept value', amount: '9' },
  { id_: 'zz9empty', type: 'text', value: '', amount: '10' },
  { id_: 'access_id', name: 'Access ID', type: 'text', value: 'named', amount: -1 },
  { type: 'text', value: 'orphan answer', amount: '11' },
  { type: 'text', value: '', amount: '12' },
];
const before = JSON.stringify(stored);
const out = f(stored, { aclAccessId: 'شناسه دسترسی', field: 'فیلد' });
t('the page-link row is left out wherever it sits (not only last)', out.some((r) => r.type === 'w_link'), false);
t('no shown row lacks a name', out.every((r) => typeof r.name === 'string' && r.name !== '' && r.name !== 'undefined'), true);
t('the nameless access id takes the add-on\'s phrase', (out.find((r) => r.value === 'x4@example.test') || {}).name, 'شناسه دسترسی');
t('the nameless access name falls back to "Name on the list"', (out.find((r) => r.value === 'Reza') || {}).name, 'Name on the list');
t('another nameless row with an answer is kept, labelled "Field"', (out.find((r) => r.value === 'kept value') || {}).name, 'فیلد');
t('a nameless row with no answer is left out', out.some((r) => r.id_ === 'zz9empty'), false);
t('R7 B1: a row with no id and no name but an answer is labelled "Field", not "undefined:"', (out.find((r) => r.value === 'orphan answer') || {}).name, 'فیلد');
t('R7 B1: a row with no id, no name and no answer is left out', out.some((r) => r.amount === '12'), false);
t('a named row keeps its own name', (out.find((r) => r.value === 'named') || {}).name, 'Access ID');
t('the stored rows are not changed (decision 23)', JSON.stringify(stored), before);
t('the old "pop the last row" is gone', /content\[\(content\.length\)- 1\]\.type=="w_link"/.test(rv), false);

/* 2. The answers are not boxed in the panel and start at the top. */
t('the panel viewer carries efb-resp-panel', /class="efb-resp-viewer efb-resp-panel /.test(rv), true);
t('in the panel the answers have no inner scroll box', /\.efb-resp-viewer\.efb-resp-panel \.efb-resp-messages\s*\{[^}]*max-height:\s*none[^}]*overflow:\s*visible/.test(css), true);
t('in the panel the viewer is not capped at 70vh', /\.efb-resp-viewer\.efb-resp-panel\s*\{[^}]*max-height:\s*none/.test(css), true);
const init = (rv.match(/function initAfterRender\(msgId, isPanel\) \{[\s\S]*?\n  \}\n/) || [''])[0];
t('initAfterRender scrolls to the newest message only outside the panel', /if \(chatHistory && !isPanel\)/.test(init), true);

/* 3. Notes: one button when there are none. */
function load() {
  const win = { efb_var: { text: {}, wp_lan: 'en_US', rtl: 0, entries: { plan: { filter: true, columns: true } } } };
  win.window = win;
  win.document = { documentElement: { dir: 'ltr' }, getElementById: () => null, addEventListener() {} };
  win.globalThis = win;
  vm.runInContext(fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/entries-efb.js'), 'utf8'), vm.createContext(win));
  return win;
}
const W = load();
const S = W.EfbEntries.state;
S.current = { entry: { msg_id: 5 }, notes: [], log: [] };
let html = W.efb_entries_viewer_extra_efb(5);
t('no notes: no empty note box', /<textarea/.test(html), false);
t('no notes: one "Add note" button that opens the box', /data-ent="note-open"[^>]*aria-expanded="false"/.test(html) && /Add note/.test(html), true);
t('no notes: the private hint and "No notes yet." are not shown', /efb-ent-note-private|No notes yet/.test(html), false);
S.noteOpen = 5;
html = W.efb_entries_viewer_extra_efb(5);
t('opened: the box is there', /<textarea[^>]*id="efbEntNoteTxt"/.test(html), true);
S.noteOpen = 0;
S.current.notes = [{ note_id: 1, author: 'admin', note: 'hi', date: '2026-01-01', date_iso: '2026-01-01T00:00:00', can_delete: true }];
html = W.efb_entries_viewer_extra_efb(5);
t('with notes: the list and the box show as before', /efb-ent-note-text/.test(html) && /<textarea/.test(html), true);
const ent = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/entries-efb.js'), 'utf8');
t('the button opens the box and moves focus to it', /case 'note-open':[^\n]*S\.noteOpen = [^\n]*viewerRepaint\('#efbEntNoteTxt'\)/.test(ent), true);

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
