/**
 * QA r15 A2: runs the add-on recovery card's own script (efbFunction::render_addon_recovery_ui_efb()) in node with a
 * small stand-in for the page, fetch and timers, driven by a plan. Used by tests/test-addon-recovery-refresh-r15.php.
 * Not named test-*, so the suite does not collect it.
 *
 * plan.restore: { code: true|false }  answers of the per-add-on requests ("server" delivers or refuses);
 * plan.status:  [ { missing: [...], running: bool, failed: [...] }, ... ]  answers of the status requests, in order;
 * plan.steps:   [ 'retry' | 'retry_fixed' | 'tick' | 'focus' | 'visible' ]  what happens after the script ran.
 * Prints one JSON line with what the card shows after each step.
 */
const vm = require('vm');
function runCard(script, plan) {
  const el = (id) => ({ id, textContent: '', innerHTML: '', hidden: false, open: false, disabled: false, children: [], attrs: {}, focused: false,
    setAttribute(k, v) { this.attrs[k] = v; }, removeAttribute(k) { delete this.attrs[k]; }, focus() { focusedId = this.id; },
    appendChild(c) { this.children.push(c); return c; }, style: {} });
  let focusedId = '';
  const nodes = {};
  // QA r17 V2: efb-recover-box / efb-recover-icon (the card's look once every add-on is back).
  ['efb-recover-status', 'efb-recover-actions', 'efb-recover-details', 'efb-recover-details-list', 'efb-recover-btn', 'efb-recover-intro', 'efb-recover-missing', 'efb-recover-missing-row', 'efb-recover-title', 'efb-recover-box', 'efb-recover-icon'].forEach((id) => { nodes[id] = el(id); });
  nodes['efb-recover-intro'].textContent = plan.intro || '';
  nodes['efb-recover-missing'].textContent = plan.missing || '';
  nodes['efb-recover-title'].textContent = plan.title || '';
  // The Activate button exists once the card wrote it into its actions.
  Object.defineProperty(nodes['efb-recover-actions'], 'innerHTML', { get() { return this._h || ''; }, set(v) { this._h = String(v); if (/efb-recover-activate/.test(v)) { nodes['efb-recover-activate'] = el('efb-recover-activate'); } } });
  // As in a page: innerHTML replaces the text.
  // QA r17 V2: and, as a page does, reads entities once (&amp; -> &, &#039; -> ').
  const unent = (h) => String(h).replace(/&(#0?39|quot|lt|gt|amp);/g, (m, k) => ({ '#039': "'", '#39': "'", quot: '"', lt: '<', gt: '>', amp: '&' })[k]);
  Object.defineProperty(nodes['efb-recover-status'], 'innerHTML', { get() { return this.textContent; }, set(v) { this.textContent = unent(String(v).replace(/<[^>]*>/g, '')); } });
  const list = nodes['efb-recover-details-list'];
  Object.defineProperty(list, 'textContent', { get() { return this.children.map((c) => c.textContent).join(''); }, set(v) { this.children = []; } });
  const listeners = { window: {}, document: {} };
  const timers = { intervals: [], timeouts: [] };
  const asked = [];
  let statusN = 0;
  const doc = {
    readyState: 'complete', visibilityState: 'visible',
    addEventListener(t, f) { (listeners.document[t] = listeners.document[t] || []).push(f); },
    getElementById: (id) => nodes[id] || null,
    createElement: () => { const n = el('x'); n.appendChild = function (c) { this.children.push(c); this.textContent = (this.textContent || '') + (c.textContent || ''); return c; }; return n; },
    createTextNode: (t) => ({ textContent: t }),
  };
  class FD { constructor() { this.m = {}; } append(k, v) { this.m[k] = v; } }
  let restore = Object.assign({}, plan.restore || {});
  const names = { AdnACL: 'Access List', AdnMOL: 'Mollie payments', AdnFIB: 'Fill in the Blanks' };
  const fetch = (url, o) => {
    const m = o.body.m;
    if (m.status) {
      asked.push('status:' + (m.scope || ''));
      const d = (plan.status || [])[statusN++] || { missing: [], running: false, failed: [] };
      return Promise.resolve({ status: 200, json: () => Promise.resolve({ success: true, data: d }) });
    }
    asked.push(m.addon);
    const ok = restore[m.addon] !== false;
    const data = { addon: m.addon, label: names[m.addon] || m.addon, restored: ok, busy: plan.busy && !ok, detail: ok ? '' : 'Error: responded code: invalid_status' };
    return Promise.resolve({ status: 200, json: () => Promise.resolve({ success: true, data }) });
  };
  let reloads = 0;
  const win = {
    setTimeout: (f) => { timers.timeouts.push(f); return timers.timeouts.length; },
    setInterval: (f, ms) => { timers.intervals.push({ f, ms, on: true }); return timers.intervals.length; },
    clearInterval: (n) => { if (timers.intervals[n - 1]) timers.intervals[n - 1].on = false; },
    addEventListener(t, f) { (listeners.window[t] = listeners.window[t] || []).push(f); },
  };
  const ctx = { window: win, document: doc, fetch, FormData: FD, location: { reload() { reloads++; } }, String, Promise };
  win.document = doc;
  vm.createContext(ctx);
  vm.runInContext(script, ctx);
  const cfg = () => ctx.window.efbRecoverAddonsCfg_efb;
  const view = (step) => ({
    step,
    title: nodes['efb-recover-title'].textContent, // QA r16 V3
    box_style: Object.assign({}, nodes['efb-recover-box'].style), // QA r17 V2
    icon_html: nodes['efb-recover-icon'].innerHTML,
    title_color: nodes['efb-recover-title'].style.color || '',
    intro_color: nodes['efb-recover-intro'].style.color || '',
    status_color: nodes['efb-recover-status'].style.color || '',
    actions_html: nodes['efb-recover-actions'].innerHTML,
    intro: nodes['efb-recover-intro'].textContent,
    missing: nodes['efb-recover-missing'].textContent,
    missing_row_hidden: nodes['efb-recover-missing-row'].hidden,
    status: nodes['efb-recover-status'].textContent,
    activate: !!nodes['efb-recover-activate'],
    focused: focusedId,
    btn_disabled: nodes['efb-recover-btn'].disabled,
    intervals: timers.intervals.filter((i) => i.on).map((i) => i.ms),
    listeners: { focus: (listeners.window.focus || []).length, visibilitychange: (listeners.document.visibilitychange || []).length },
    reload_pending: timers.timeouts.length,
    reloads,
    asked: asked.slice(),
    queue: (cfg().queue || []).map((q) => q.k),
  });
  const out = [view('start')];
  const settle = () => new Promise((r) => setImmediate(() => setImmediate(() => setImmediate(r))));
  (async () => {
    await settle(); await settle();
    out.push(view('settled'));
    for (const s of plan.steps || []) {
      if (s === 'retry' || s === 'retry_fixed') {
        if (s === 'retry_fixed') restore = {};
        ctx.window.efbRecoverAddons_efb(nodes['efb-recover-btn'], false);
      } else if (s === 'tick') {
        timers.intervals.filter((i) => i.on).forEach((i) => i.f());
      } else if (s === 'focus') {
        (listeners.window.focus || []).forEach((f) => f());
      } else if (s === 'visible') {
        (listeners.document.visibilitychange || []).forEach((f) => f());
      } else if (s === 'run_timeouts') {
        timers.timeouts.splice(0).forEach((f) => f());
      }
      for (let n = 0; n < 6; n++) await settle();
      out.push(view(s));
    }
    console.log('\n' + JSON.stringify(out));
  })();
}
module.exports = { runCard };
