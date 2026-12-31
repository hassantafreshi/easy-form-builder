/**
 * What stands in the shared window (#settingModalEfb-body, a .row) is as far from its left edge as from its right one, also at 375 px and
 * right to left ("An auto-saved version exists" stood 12 px off centre). The shipped styles, no WordPress.
 *
 * Run: node tests/test-modal-centred-browser.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const css = ['bootstrap.min-efb', 'admin-efb', 'modal-system-efb'].map((f) => fs.readFileSync(path.join(L.ROOT, 'includes/admin/assets/css', f + '.css'), 'utf8')).join('\n');
(async () => {
  const b = await L.launch();
  for (const dir of ['ltr', 'rtl']) for (const width of [1366, 375]) {
    const p = await b.newPage({ viewport: { width, height: 780 } });
    await p.setContent(`<!doctype html><html dir="${dir}"><head><style>${css}</style></head><body><div class="efb modal show" id="settingModalEfb" style="display:block"><div class="efb modal-dialog modal-dialog-centered"><div class="efb modal-content"><div class="efb modal-body row" id="settingModalEfb-body"><div class="efb-confirm-body"><div class="efb-confirm-title">An auto-saved version exists</div><div class="efb-confirm-message">Restore it?</div></div><div class="efb-dlg__centered">Saved</div></div></div></div></div></body></html>`);
    const off = await p.evaluate(() => { const c = document.querySelector('.modal-content').getBoundingClientRect(); return Array.from(document.querySelectorAll('#settingModalEfb-body > *')).map((e) => { const r = e.getBoundingClientRect(); return Math.round(Math.abs((r.left - c.left) - (c.right - r.right))); }); });
    check(`${dir} ${width}: in the middle`, off.length === 2 && off.every((x) => x <= 1), off);
    await p.close();
  }
  await b.close();
  done();
})().catch((e) => { console.log('[FAIL] ' + e.stack); process.exit(1); });
