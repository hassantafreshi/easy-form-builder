#!/usr/bin/env node
/**
 * QA round 6 G4-4 (insert list): {access_id} and {access_name} (Smart_Tags::registry(), e-mails only) are offered in
 * "Insert a smart tag" next to the e-mail subject of a form locked by an access list (acc_lock "acl"), as an
 * "Access list" group (core's unavFeatAcl; the options are the add-on's own aclAccessId / aclAccessName), and nowhere else: not on a form without the access list, not next to a label or the
 * thank-you message. Choosing one inserts it at the caret. The shipped builder scripts through tests/ap-builder-harness.js.
 *
 * Run: node tests/test-smart-tags-acl-insert.js
 */
'use strict';
const { openBuilder, makeChecker } = require('./ap-builder-harness.js');
const SCRIPTS = ['public/assets/js/smart-tags-efb.js', 'includes/admin/assets/js/smart-tags-builder-efb.js'];
const c = makeChecker();

(async () => {
  const h = await openBuilder({ pro: 1, packageType: 3, builder: true, scripts: SCRIPTS });
  const page = h.page;
  try {
    c.check('boot without errors', h.bootErrors.length === 0 && h.errors.length === 0, h.bootErrors.concat(h.errors));
    const list = (lock) => page.evaluate((lock) => {
      valj_efb[0].acc_lock = lock;
      document.querySelectorAll('.efb-st-test').forEach((e) => e.remove());
      document.querySelectorAll('.efb-st-insert').forEach((e) => e.remove());
      ['FormEmailSubjectEl', 'labelEl', 'thankYouMessageEl'].forEach((id) => { const i = document.createElement('input'); i.id = id; i.className = 'efb-st-test'; document.body.appendChild(i); });
      efbSmartPanelInit('', 0);
      const read = (id) => { const s = document.getElementById(id + 'StIns'); return s ? [...s.querySelectorAll('optgroup')].map((g) => g.label + ':' + [...g.querySelectorAll('option')].map((o) => o.value).join(',')).concat([...s.children].filter((o) => o.tagName === 'OPTION').map((o) => o.value)) : null; };
      return { subject: read('FormEmailSubjectEl'), label: read('labelEl'), thanks: read('thankYouMessageEl') };
    }, lock);
    const acl = await list('acl');
    const grp = (acl.subject || []).find((g) => /^T:unavFeatAcl:/.test(g));
    c.check('access-list form, e-mail subject: an "Access list" group with {access_id} and {access_name}', grp === 'T:unavFeatAcl:{access_id},{access_name}', acl.subject);
    c.check('access-list form: not next to a label', !JSON.stringify(acl.label).includes('{access_'), acl.label);
    c.check('access-list form: not next to the thank-you message', !JSON.stringify(acl.thanks).includes('{access_'), acl.thanks);
    for (const lock of ['', 'password', 'user']) {
      const o = await list(lock);
      c.check(`acc_lock "${lock}": no access tags next to the e-mail subject`, o.subject && !JSON.stringify(o.subject).includes('{access_'), o.subject);
    }
    await list('acl');
    await page.fill('#FormEmailSubjectEl', 'New: ');
    await page.selectOption('#FormEmailSubjectElStIns', '{access_name}');
    c.check('choosing {access_name} inserts it at the caret', await page.inputValue('#FormEmailSubjectEl') === 'New: {access_name}');
    const lab = await page.evaluate(() => [...document.querySelectorAll('#FormEmailSubjectElStIns option')].filter((o) => /access_/.test(o.value)).map((o) => o.textContent));
    c.check('the options use the add-on\'s phrases aclAccessId ("Access ID") and aclAccessName ("Name on the list")', lab[0] === 'T:aclAccessId — {access_id}' && lab[1] === 'T:aclAccessName — {access_name}', lab);
  } catch (e) { c.check('ran to the end', false, e.message); }
  await h.browser.close();
  c.done();
})();
