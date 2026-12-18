/**
 * QA r8 B6 (2): after "Choose a PDF" (the PDF viewer's settings) the media library closed and keyboard focus was
 * lost (on the page body), so a keyboard or screen-reader user had to start again from the top of the screen.
 * Now: a chosen PDF puts focus on the address field that shows it; closing without a choice puts it back on the
 * "Choose a PDF" button. wp.media closes its frame before it fires "select", so focus is moved once both are done.
 * Run: node tests/test-pdf-pick-focus-r8.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const t = (name, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok || info === undefined ? '' : ' ' + JSON.stringify(info))); };
function run(choose) {
  const focus = [], timers = [];
  const els = {
    pdfSrcEl: { id: 'pdfSrcEl', value: '', isConnected: true, focus() { focus.push('pdfSrcEl'); }, dispatchEvent() {} },
    pdfPickBtn: { id: 'pdfPickBtn', isConnected: true, focus() { focus.push('pdfPickBtn'); } },
  };
  let handlers = {};
  const frame = { on(n, f) { (handlers[n] = handlers[n] || []).push(f); return frame; }, state: () => ({ get: () => ({ first: () => ({ get: () => 'http://site.test/wp-content/uploads/menu.pdf' }) }) }), open() {} };
  const ctx = {
    console, setTimeout: (f) => timers.push(f), Event: class { constructor(n) { this.type = n; } },
    CustomEvent: class { constructor(n) { this.type = n; } },
    document: { getElementById: (id) => els[id] || null, dispatchEvent() {}, querySelector: () => null, querySelectorAll: () => [] },
    efb_var: { text: {}, pro: 1 }, wp: { media: () => frame },
  };
  ctx.window = ctx; ctx.globalThis = ctx;
  vm.createContext(ctx);
  vm.runInContext(fs.readFileSync(path.join(ROOT, 'public/assets/js/layout-efb.js'), 'utf8'), ctx);
  vm.runInContext(fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/layout-builder-efb.js'), 'utf8'), ctx);
  ctx.efbLayoutPdfPick(3);
  (handlers.close || []).forEach((f) => f());
  if (choose) (handlers.select || []).forEach((f) => f());
  timers.splice(0).forEach((f) => f());
  return { focus, value: els.pdfSrcEl.value };
}
let r = run(true);
t('a PDF chosen: its address is in the field and focus is on that field', r.value.endsWith('menu.pdf') && r.focus.join() === 'pdfSrcEl', r);
r = run(false);
t('the library closed without a choice: focus is back on "Choose a PDF"', r.value === '' && r.focus.join() === 'pdfPickBtn', r);
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
