/**
 * L10N-1 (phase 2): Settings › Localization in Chromium (the real l10n-settings-efb.js and l10n-settings-efb.css):
 *  - a changed phrase is marked ("Changed", its default under it, "Reset this phrase"); a default stays plain, also
 *    one written with an entity (&#039;) or one the old save stored with its quote stand-in;
 *  - typing marks a phrase and updates the count; "Reset this phrase" and "Reset all" put the defaults back;
 *  - the search (key, text or default) with its count and "no match"; "Show changed only";
 *  - the save sends only the changed phrases (changes(), used by list_form-efb.js);
 *  - phrase text is escaped; at 375 px, right to left, nothing is wider than the screen and the mark is on the right.
 *
 * Run: node tests/test-l10n-settings-ui.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const ROOT = path.join(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let pass = 0, fail = 0;
const t = (name, got, want) => {
  const ok = JSON.stringify(got) === JSON.stringify(want);
  if (ok) pass++; else fail++;
  console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n  got:  ' + JSON.stringify(got) + '\n  want: ' + JSON.stringify(want)));
};

async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) {
      const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell');
      if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe });
    }
    throw e;
  }
}

const js = read('includes/admin/assets/js/l10n-settings-efb.js');
const css = read('includes/admin/assets/css/l10n-settings-efb.css');
const listForm = read('includes/admin/assets/js/list_form-efb.js');
t('list_form-efb.js draws the list with efbL10nEfb.list(), binds it, and saves only efbL10nEfb.changes()',
  listForm.includes('textList += efbL10nEfb.list(text);') && listForm.includes("efbL10nEfb.bind(document.getElementById('textList-efb'), text);") && listForm.includes('efbL10nEfb.changes(localText)'), true);

const ui = {
  l10nSaved: 'Only the phrases you change are saved.', l10nSearch: 'Search phrases', l10nShown: '%1$s of %2$s phrases', l10nChangedN: 'Changed: %s',
  l10nChangedOnly: 'Show changed only', l10nChanged: 'Changed', l10nDefault: 'Default: %s', l10nReset: 'Reset this phrase', l10nResetAll: 'Reset all',
  l10nResetDone: 'All phrases are back to their defaults. Select Save to keep this.', l10nNoMatch: 'No phrase matches your search.', localization: 'Localization',
};
// The screen's text: efb_var.text is the merged set (the site's change for "create"); l10n.o holds its default.
const phrases = {
  create: 'Build', edit: 'Edit', trackNo: 'Confirmation Code', paymentNcaptcha: 'You can&#039;t add reCAPTCHA to payment forms.',
  evil: '"><img src=x onerror="window.__x=1">', easyFormBuilder: 'Easy Form Builder', forbiddenChr: 'x',
};
const efbVar = { text: Object.assign({}, ui, phrases), l10n: { o: { create: 'Create', evil: '<b>Default</b> & "more"' } }, rtl: 0 };
const fixture = (dir) => `<!doctype html><html dir="${dir}" lang="${dir === 'rtl' ? 'fa' : 'en'}"><head><meta name="viewport" content="width=device-width, initial-scale=1">
<style>body{margin:0;font:14px sans-serif}.d-none{display:none!important}.form-control{display:block;box-sizing:border-box;padding:.375rem .75rem;border:1px solid #ccc}#textList-efb{padding:0 16px}${css}</style></head>
<body><div id="textList-efb"></div><script>window.efb_var=${JSON.stringify(efbVar)};${js}
window.__text=${JSON.stringify(phrases)};
document.getElementById('textList-efb').innerHTML=efbL10nEfb.list(window.__text);
efbL10nEfb.bind(document.getElementById('textList-efb'), window.__text);</script></body></html>`;

(async () => {
  const browser = await launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await page.setContent(fixture('ltr'));
  const state = () => page.evaluate(() => ({
    changed: Array.from(document.querySelectorAll('.efb-l10n-row.efb-l10n-changed')).map((r) => r.dataset.key),
    shown: Array.from(document.querySelectorAll('.efb-l10n-row')).filter((r) => getComputedStyle(r).display !== 'none').map((r) => r.dataset.key),
    count: document.getElementById('efbL10nCount').textContent,
    changes: efbL10nEfb.changes(window.__text),
    resetAllDisabled: document.getElementById('efbL10nResetAll').disabled,
  }));
  let s = await state();
  t('one row per phrase (forbiddenChr left out, easyFormBuilder hidden), each input efbLoc_<key> with data-key',
    await page.evaluate(() => Array.from(document.querySelectorAll('.efb-l10n-input')).map((i) => i.id + '|' + i.dataset.key)),
    ['efbLoc_create|create', 'efbLoc_edit|edit', 'efbLoc_trackNo|trackNo', 'efbLoc_paymentNcaptcha|paymentNcaptcha', 'efbLoc_evil|evil', 'efbLoc_easyFormBuilder|easyFormBuilder']);
  t('the site\'s change is marked; the defaults are not (also one with an entity)', s.changed, ['create', 'evil']);
  t('… its "Changed" mark, its default and "Reset this phrase" show; a default row shows none of them',
    await page.evaluate(() => [document.querySelector('[data-key="create"] .efb-l10n-meta').offsetParent !== null, document.querySelector('[data-key="create"] .efb-l10n-default').textContent, document.querySelector('[data-key="edit"] .efb-l10n-meta').offsetParent === null]),
    [true, 'Default: Create', true]);
  t('the input of an entity default reads as text (You can\'t …)', await page.$eval('#efbLoc_paymentNcaptcha', (i) => i.value), "You can't add reCAPTCHA to payment forms.");
  t('phrase text is escaped (no element made from it, the attribute holds the text)', await page.evaluate(() => [!!document.querySelector('#textList-efb img'), window.__x === undefined, document.getElementById('efbLoc_evil').value, document.querySelector('[data-key="evil"] .efb-l10n-default').textContent]),
    [false, true, '"><img src=x onerror="window.__x=1">', 'Default: <b>Default</b> & "more"']);
  t('the count: shown of all, and how many are changed', s.count, '5 of 5 phrases · Changed: 2');
  t('the save would send only the changes', s.changes, { create: 'Build', evil: phrases.evil });

  await page.fill('#efbLoc_edit', 'Modify');
  s = await state();
  t('typing marks the phrase and updates the count', [s.changed, s.count], [['create', 'edit', 'evil'], '5 of 5 phrases · Changed: 3']);
  await page.fill('#efbLoc_edit', 'Edit');
  s = await state();
  t('typing the default again unmarks it', s.changed, ['create', 'evil']);
  await page.fill('#efbLoc_trackNo', 'Code "x"');
  t('a quote is not taken (the screen refuses it): the phrase stays its default', (await state()).changes.trackNo, undefined);
  await page.fill('#efbLoc_trackNo', 'Confirmation Code');

  await page.click('[data-key="create"] .efb-l10n-reset');
  s = await state();
  t('"Reset this phrase": the default is back in the box, the mark is gone, the save would not send it',
    [await page.$eval('#efbLoc_create', (i) => i.value), s.changed, s.changes.create, await page.evaluate(() => document.activeElement.id)], ['Create', ['evil'], undefined, 'efbLoc_create']);

  await page.fill('#efbL10nSearch', 'CONFIRM');
  s = await state();
  t('search by text (any case)', [s.shown, s.count], [['trackNo'], '1 of 5 phrases · Changed: 1']);
  await page.fill('#efbL10nSearch', 'paymentN');
  t('search by key', (await state()).shown, ['paymentNcaptcha']);
  await page.fill('#efbL10nSearch', "can't");
  t('search with the apostrophe of an entity default', (await state()).shown, ['paymentNcaptcha']);
  await page.fill('#efbL10nSearch', '');
  await page.fill('#efbLoc_edit', 'Modify');
  await page.fill('#efbL10nSearch', 'edit');
  t('search finds a changed phrase by its default too', (await state()).shown, ['edit']);
  await page.fill('#efbL10nSearch', 'zzz-none');
  t('no match: the message shows, the count is 0', [(await state()).shown, await page.$eval('#efbL10nEmpty', (e) => e.offsetParent !== null), (await state()).count], [[], true, '0 of 5 phrases · Changed: 2']);
  await page.fill('#efbL10nSearch', '');
  await page.check('#efbL10nOnly');
  t('"Show changed only"', (await state()).shown, ['edit', 'evil']);
  await page.uncheck('#efbL10nOnly');

  await page.click('#efbL10nResetAll');
  s = await state();
  t('"Reset all": every phrase is its default, nothing to send, the button is off, a note says to save',
    [s.changed, s.changes, s.resetAllDisabled, await page.$eval('#efbL10nDone', (e) => e.offsetParent !== null && e.textContent), await page.$eval('#efbLoc_evil', (i) => i.value)],
    [[], {}, true, 'All phrases are back to their defaults. Select Save to keep this.', '<b>Default</b> & "more"']);

  // 375 px, right to left.
  const phone = await browser.newPage({ viewport: { width: 375, height: 800 } });
  await phone.setContent(fixture('rtl'));
  const m = await phone.evaluate(() => {
    const row = document.querySelector('[data-key="create"]');
    const cs = getComputedStyle(row);
    const wide = Array.from(document.querySelectorAll('#textList-efb *')).filter((e) => e.getBoundingClientRect().right > 375.5 || e.getBoundingClientRect().left < -0.5).map((e) => e.id || e.className);
    return { scroll: document.documentElement.scrollWidth, wide, markRight: cs.borderRightWidth === '3px' && cs.borderRightColor !== 'rgba(0, 0, 0, 0)' && cs.borderLeftWidth === '0px', search: document.getElementById('efbL10nSearch').getBoundingClientRect().width, resetW: row.querySelector('.efb-l10n-reset').getBoundingClientRect().height };
  });
  t('375 px, right to left: no element wider than the screen, no sideways scroll', [m.scroll <= 375, m.wide], [true, []]);
  t('… the search box takes the line; the changed mark is on the right; the reset button is easy to tap', [m.search > 300, m.markRight, m.resetW >= 36], [true, true, true]);

  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
