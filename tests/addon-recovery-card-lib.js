/**
 * QA r14 A2: runs the add-on recovery card's own script (efbFunction::render_addon_recovery_ui_efb()) in node with a
 * small stand-in for the page and fetch. Used by tests/test-addon-recovery-progress-r14.php: three add-ons, the second
 * refused by the "server". Prints one JSON line with what the card did.
 */
const vm = require('vm');
function runCard(script) {
  const el = (id) => ({ id, textContent: '', innerHTML: '', hidden: false, open: false, disabled: false, children: [], attrs: {},
    setAttribute(k, v) { this.attrs[k] = v; }, removeAttribute(k) { delete this.attrs[k]; }, focus() {},
    appendChild(c) { this.children.push(c); this.textContent += c.textContent || ''; return c; }, style: {} });
  const nodes = { 'efb-recover-status': el('s'), 'efb-recover-actions': el('a'), 'efb-recover-details': el('d'), 'efb-recover-details-list': el('l'), 'efb-recover-btn': el('b') };
  const statuses = [];
  let st = '';
  Object.defineProperty(nodes['efb-recover-status'], 'textContent', { get() { return st; }, set(v) { st = String(v); statuses.push(st); } });
  const list = nodes['efb-recover-details-list'];
  list.appendChild = function (c) { this.children.push(c); return c; };
  Object.defineProperty(list, 'textContent', { get() { return this.children.map((c) => c.textContent).join(''); }, set(v) { this.children = []; } });
  const asked = [];
  const doc = {
    readyState: 'complete', addEventListener() {},
    getElementById: (id) => nodes[id] || null,
    createElement: () => { const n = el('x'); n.appendChild = function (c) { this.children.push(c); this.textContent = (this.textContent || '') + (c.textContent || ''); return c; }; return n; },
    createTextNode: (t) => ({ textContent: t }),
  };
  class FD { constructor() { this.m = {}; } append(k, v) { this.m[k] = v; } }
  const fetch = (url, o) => {
    const k = o.body.m.addon;
    asked.push(k);
    const names = { AdnACL: 'Access List', AdnMOL: 'Mollie payments', AdnFIB: 'Fill in the Blanks' };
    const ok = k !== 'AdnMOL';
    const data = { addon: k, label: names[k], restored: ok, detail: ok ? '' : 'Error: server (https://whitestudio.team) responded with an invalid request. responded code: invalid_status' };
    return Promise.resolve({ status: 200, json: () => Promise.resolve({ success: true, data }) });
  };
  const win = { setTimeout: () => 0 };
  const ctx = { window: win, document: doc, fetch, FormData: FD, location: { reload() {} }, String, Promise };
  win.document = doc;
  vm.createContext(ctx);
  vm.runInContext(script, ctx);
  ctx.window.efbRecoverAddons_efb(nodes['efb-recover-btn'], false);
  setTimeout(() => {
    const d = nodes['efb-recover-details'];
    console.log('\n' + JSON.stringify({ asked, statuses, details_items: list.children.length, details_text: list.children.map((c) => c.textContent).join('|'),
      details_open: d.open, details_hidden: d.hidden, btn_disabled: nodes['efb-recover-btn'].disabled, queue_after: (ctx.window.efbRecoverAddonsCfg_efb.queue || []).map((q) => q.k) }));
  }, 200);
}
module.exports = { runCard };
