/**
 *  1 the ready-made forms of the builder (admin-efb.js, forms-efb.js): every row stands in a step the form has ("Support" had
 *    its Message in step 2 of 1, so the page never checked it) and no id is used twice (two choices of "Support" and of
 *    "Survey" shared one);
 *  2 a required answer only the server misses is said at its field with the page's own sentence, the name once.
 *
 * Run: node tests/test-ready-forms-rows.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();

for (const file of ['admin-efb.js', 'forms-efb.js']) {
  const lines = fs.readFileSync(path.join(L.ROOT, 'includes/admin/assets/js', file), 'utf8').split('\n');
  let form = null, forms = 0;
  const bad = [];
  lines.forEach((l, i) => {
    const head = l.match(/"type": ?"(?:form|survey|payment|subscribe|login|register|reservation)",\s*"steps": ?"?(\d+)/);
    if (head) { form = { steps: Number(head[1]), ids: new Set() }; forms++; }
    if (!form) return;
    const row = l.match(/^\s*\{\s*"id_": ?"([^"]+)"/), step = l.match(/"step": ?"?(\d+)/);
    if (!row) return;
    if (step && Number(step[1]) > form.steps) bad.push(`line ${i + 1}: step ${step[1]} of ${form.steps}`);
    if (form.ids.has(row[1])) bad.push(`line ${i + 1}: id ${row[1]} again`);
    form.ids.add(row[1]);
  });
  check(`1 ${file}: ${forms} ready-made forms, every row in a step of its form, every id once`, forms > 3 && !bad.length, bad);
}

(async () => {
  const b = await L.launch();
  for (const err_summary of ['1', '0']) {
    const { ctx, page } = await L.open(b, { 91: { row0: { val_timing: 'blur', err_summary }, fields: [{ id_: 'nm', type: 'text', name: 'Name', required: '1' }, { id_: 'nt', type: 'textarea', name: 'Note' }] } },
      { submit: () => ({ success: true, data: { success: false, m: '<b>Note</b>: This field is required.', field_id: 'nt' } }) });
    await page.fill('#nm_', 'Mary');
    await page.click('#btn_send_efb, #next_efb');
    await page.waitForTimeout(1500);
    const got = await page.evaluate(() => [document.getElementById('nt_-message').textContent, (document.querySelector('.efb-errsum li') || {}).textContent || '']);
    check(`2 summary ${err_summary}: the sentence stands at the field, the name once`, got[0] === 'This field is required.' && (err_summary === '0' || got[1].trim() === 'Note: This field is required.'), got);
    await ctx.close();
  }
  await b.close();
  const src = fs.readFileSync(path.join(L.ROOT, 'includes/class-Emsfb-public.php'), 'utf8');
  check('2 the server says it so', /'<b>' \. esc_html\( \$_missing_name \) \. '<\/b>' \. \$_sep \. \$this->lanText\['enterTheValueThisField'\]/.test(src) && /\$_sep = isset\( \$_req_check\['missing_row'\] \) && [^;]+ \? ' ' : ': ';/.test(src));
  done();
})().catch((e) => { console.log('[FAIL] ' + e.stack); process.exit(1); });
