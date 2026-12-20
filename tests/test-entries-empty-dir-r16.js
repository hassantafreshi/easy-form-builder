/**
 * QA r16 V3 (r15 verifier and critic, low; decision 22): on a Persian or Arabic screen the empty Trash read
 * ".The trash is empty" and "Entries in the trash are deleted after / .٣٠ days": the sentences are not translated yet,
 * so they are English inside a right-to-left page, and the stop went to the line start. The empty-state sentences now
 * carry dir="auto": an English sentence reads left to right (stop at the end), a translated one right to left.
 *
 * Pure: entries-efb.js in a Node vm (as tests/test-entries-list-render.js).
 * Run: node tests/test-entries-empty-dir-r16.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + String(info).slice(0, 400) : '')); } };
function load(locale, text) {
  const win = { efb_var: { text: text || {}, wp_lan: locale, rtl: /^(fa|ar)/.test(locale) ? 1 : 0, entries: { plan: { filter: true, columns: true }, trash_days: 30 } } };
  win.window = win;
  win.document = { documentElement: { dir: win.efb_var.rtl ? 'rtl' : 'ltr' }, getElementById: () => null, addEventListener() {} };
  win.globalThis = win;
  vm.runInContext(fs.readFileSync(path.join(__dirname, '../includes/admin/assets/js/entries-efb.js'), 'utf8'), vm.createContext(win));
  return win;
}
for (const loc of ['fa_IR', 'ar', 'en_US']) {
  const W = load(loc);
  Object.assign(W.EfbEntries.state, { tab: 'trash', rows: [], total: 0, q: '', from: '', to: '', conds: [], counts: { all: 0, unread: 0, starred: 0, pending: 0, closed: 0, spam: 0, trash: 0 } });
  const html = W.EfbEntries.renderAll();
  const title = (html.match(/<p class="efb-empty-title"[^>]*>[^<]*<\/p>/) || [''])[0];
  const desc = (html.match(/<p class="efb-empty-desc"[^>]*>.*?<\/p>/) || [''])[0];
  t(loc + ': "The trash is empty." is shown', /The trash is empty\./.test(title), title);
  t(loc + ': the empty title picks its own direction (dir="auto")', /<p class="efb-empty-title" dir="auto">/.test(title), title);
  t(loc + ': the "deleted after 30 days" sentence is shown', /deleted after/.test(desc), desc);
  t(loc + ': it picks its own direction (dir="auto")', /<p class="efb-empty-desc" dir="auto">/.test(desc), desc);
}
{
  const W = load('fa_IR', { entTrashEmpty: 'سطل زباله خالی است.' });
  Object.assign(W.EfbEntries.state, { tab: 'trash', rows: [], total: 0, q: '', from: '', to: '', conds: [] });
  const html = W.EfbEntries.renderAll();
  t('fa_IR translated: the Persian sentence, dir="auto" (reads right to left)', /<p class="efb-empty-title" dir="auto">سطل زباله خالی است\.<\/p>/.test(html), (html.match(/efb-empty-title[^<]*/) || [''])[0]);
}
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
