/**
 * Review 2 S21: a saved draft lost its fill-in-the-blanks answers on resume, and the banner said every answer came
 * back. Now (core efb_apply_saved_rows_efb + EFBBlanks.restoreRow in the add-on):
 *  1. after "Save and continue later" and the resume link, each box holds its answer again and the answer row is
 *     back (answers in order, joined with @efb!); the banner is the usual one;
 *  2. a field the form cannot show again (here: the add-on without restoreRow) is named in the banner, so the visitor
 *     fills it in again; the names are a list in the page's language;
 *  3. no script error.
 * Needs the e2e site and vendor/fill-blanks. Run: node tests/test-fill-blanks-restore-browser.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, got, want) => {
  const ok = JSON.stringify(got) === JSON.stringify(want);
  ok ? passed++ : failed++;
  console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : ': expected ' + JSON.stringify(want) + ', got ' + JSON.stringify(got)));
};
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
W.skipWithoutWp('fill in the blanks restore');
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
if (!fs.existsSync(path.join(__dirname, '..', 'vendor/fill-blanks'))) { console.log('[SKIP] vendor/fill-blanks is missing'); done(); }

// The site the test needs, handed back at the end: Free Plus (yes/no field; AdnFIB is Free Plus) with the add-on on,
// and drafts opened through the F11 e2e mu-plugin's own filter (efb_f11_plan; drafts are Pro, and Pro without an
// activation code is not Pro: efbFunction::is_efb_pro()).
const WAS = W.siteState({ plan: 3, addons: { AdnFIB: 1 } });
const F11 = W.wpEval(`$dst = WPMU_PLUGIN_DIR . '/efb-e2e-f11.php'; if (!is_readable($dst)) { wp_mkdir_p(WPMU_PLUGIN_DIR); copy(${JSON.stringify(path.join(__dirname, 'e2e-wp', 'mu-plugins', 'efb-e2e-f11.php'))}, $dst); }
  $was = get_option('efb_e2e_f11_plan', ''); update_option('efb_e2e_f11_plan', '1', false); echo wp_json_encode(array('was' => $was));`).trim().split('\n').pop();
const restore = () => {
  try { W.siteState({ plan: WAS.plan, addons: WAS.addons }); W.wpEval(`update_option('efb_e2e_f11_plan', ${JSON.stringify(String(JSON.parse(F11).was || ''))}, false);`); } catch (e) { console.log('restore: ' + e.message); }
};
const seed = W.wpEval(`
  global $wpdb;
  $base = array('dataId' => '', 'placeholder' => '', 'size' => '100', 'message' => '', 'id' => '', 'classes' => '', 'required' => '0', 'step' => '1',
    'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d',
    'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left',
    'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'icon_input' => '');
  $rows = array(
    array('type' => 'form', 'steps' => '1', 'formName' => 'S21 blanks', 'trackingCode' => '1', 'EfbVersion' => '2', 'button_single_text' => 'Submit',
      'button_color' => 'btn-primary', 'button_state' => 'single', 'stateForm' => '0', 'show_icon' => '1', 'font' => '1', 'captcha' => '', 'private' => '', 'sendEmail' => '',
      'draft_on' => '1', 'draft_days' => '30'),
    array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'FORM', 'icon' => 'bi-ui-checks-grid', 'step' => '1', 'amount' => '1', 'EfbVersion' => '2', 'visible' => '1'),
    array_merge($base, array('id_' => 's21name01', 'dataId' => 's21name01-id', 'type' => 'text', 'elementId' => 'text', 'name' => 'Your name', 'amount' => '2', 'value' => '')),
    array_merge($base, array('id_' => 's21fib001', 'dataId' => 's21fib001-id', 'type' => 'blanks', 'elementId' => 'blanks', 'name' => 'Capitals', 'amount' => '3', 'pro' => '1',
      'value' => 'Paris is the capital of [[country]] and Madrid of [[second country]].')),
    array_merge($base, array('id_' => 's21yes001', 'dataId' => 's21yes001-id', 'type' => 'yesNo', 'elementId' => 'yesNo', 'name' => 'I agree', 'amount' => '4', 'value' => '',
      'button_1_text' => 'Yes', 'button_2_text' => 'No')));
  $json = str_replace('"', '\\\\"', wp_json_encode($rows, JSON_UNESCAPED_UNICODE));
  $wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => 'S21 blanks', 'form_structer' => $json, 'form_email' => '', 'form_created_by' => 1, 'form_type' => 'form', 'form_create_date' => current_time('mysql')));
  $fid = (int) $wpdb->insert_id;
  $was = get_setting_Emsfb('decoded');
  \\efbFunction::set_setting_Emsfb((object) array('AdnFIB' => 1));
  $pid = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'S21 ' . $fid, 'post_content' => '[EMS_Form_Builder id=' . $fid . ']', 'meta_input' => array('_efb_e2e' => 1)));
  echo wp_json_encode(array('fid' => $fid, 'url' => get_permalink($pid), 'pid' => $pid, 'fib' => isset($was->AdnFIB) ? $was->AdnFIB : 0));
`).trim().split('\n').pop();
const S = JSON.parse(seed);

(async () => {
  const b = await W.launch();
  const vw = Number(process.env.EFB_SHOT_W || 1280); // screenshots at another width (EFB_SHOT_DIR, EFB_SHOT_W, EFB_SHOT_TAG)
  const ctx = await b.newContext({ viewport: { width: vw, height: 900 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e.message)));
  await p.goto(S.url, { waitUntil: 'load' }); await p.waitForTimeout(1200);
  await p.fill('#s21name01_', 'Ann');
  await p.fill('#s21fib001_', 'France');
  await p.fill('#s21fib001_2', 'Spain');
  await p.click('[id="s21yes001_b_1"]').catch((e) => console.log('click', e.message.slice(0, 80)));
  await p.waitForTimeout(400);
  const saved = await p.evaluate(async (fid) => { const r = await efb_draft_save_efb(fid); return r && r.url ? r.url : ''; }, S.fid);
  t('setup: the draft is saved with a resume link', /efb_resume=[a-f0-9]{64}/.test(saved), true);

  const p2 = await ctx.newPage();
  p2.on('pageerror', (e) => errs.push(String(e.message)));
  await p2.goto(saved, { waitUntil: 'load' }); await p2.waitForTimeout(2000);
  const back = await p2.evaluate((fid) => {
    const row = (sendBack_emsFormBuilder_pub || []).find((r) => r.id_ === 's21fib001' && Number(r.form_id) === fid);
    const ban = document.getElementById('efb-draft-banner-' + fid);
    return { boxes: [document.getElementById('s21fib001_').value, document.getElementById('s21fib001_2').value], row: row ? [row.type, row.value] : null,
      yes: [((sendBack_emsFormBuilder_pub || []).find((r) => r.id_ === 's21yes001') || {}).value, document.getElementById('s21yes001_b_1').classList.contains('btn-set')],
      name: document.getElementById('s21name01_').value, banner: ban ? ban.textContent.replace(/\s+/g, ' ').trim() : '' };
  }, S.fid);
  t('1 each box holds its answer again', back.boxes, ['France', 'Spain']);
  t('1 the answer row is back (answers in order)', back.row, ['blanks', 'France@efb!Spain']);
  t('1 the other answer is back too', back.name, 'Ann');
  t('1 the yes/no answer is back and shown, so the banner names no field', [back.yes, /fill in again/.test(back.banner)], [['Yes', true], false]);
  if (process.env.EFB_SHOT_DIR) await p2.screenshot({ path: path.join(process.env.EFB_SHOT_DIR, 's21-blanks-restored-' + (process.env.EFB_SHOT_TAG || vw) + '.png'), fullPage: true });

  // 2: an add-on without restoreRow (an older copy): the field is named in the banner.
  const named = await p2.evaluate(async (fid) => {
    document.getElementById('s21fib001_').value = ''; document.getElementById('s21fib001_2').value = '';
    const keep = window.EFBBlanks.restoreRow; delete window.EFBBlanks.restoreRow;
    const rows = [{ id_: 's21fib001', id_ob: 's21fib001_', type: 'blanks', name: 'Capitals', value: 'France@efb!Spain', form_id: fid },
      { id_: 's21yes01', id_ob: 's21yes01_', type: 'yesNo', name: 'Agree', value: 'Yes', form_id: fid }];
    const skipped = await efb_apply_saved_rows_efb(fid, rows);
    window.EFBBlanks.restoreRow = keep;
    let list = 'Capitals, Agree'; try { list = new Intl.ListFormat(document.documentElement.lang || undefined, { type: 'conjunction' }).format(['Capitals', 'Agree']); } catch (e) {}
    return { skipped, names: efb_skipped_names_efb(skipped, rows) === list }; // en: "Capitals and Agree", fa: "Capitals و Agree"
  }, S.fid);
  t('2 the fields that did not come back are named, as a list in the page\'s language', [named.skipped, named.names], [['s21fib001', 's21yes01'], true]);
  t('3 no script error', errs, []);
  await b.close();
  W.wpEval(`wp_delete_post(${S.pid}, true); global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => ${S.fid})); `);
  restore();
  done();
})().catch((e) => { console.log('[FAIL] ' + e.message); failed++; restore(); done(); });
