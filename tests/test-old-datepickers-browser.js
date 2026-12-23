/**
 * Upgrade audit U7: a form with both an older Persian date (pdate, add-on AdnPDP) and an older Hijri date (ardate,
 * AdnADP) threw "jQuery(...).persianDatepicker is not a function" in 4.3.2 and dev4: each add-on printed its own copy of
 * jQuery, and the second copy dropped the first picker. Core no longer prints those copies (Emsfb::datepicker_jquery_tag_efb).
 *  1. no script error; the page keeps WordPress's jQuery and both pickers are on it;
 *  2. a day picked in each calendar fills its box (Jalali 14xx-xx-xx, Hijri 14xx-xx-xx);
 *  3. the filter drops only the two copies.
 * Needs the e2e site and both add-ons in vendor/. Run: node tests/test-old-datepickers-browser.js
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
W.skipWithoutWp('the older date pickers');
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const root = path.join(__dirname, '..');
if (!fs.existsSync(path.join(root, 'vendor/persiadatepicker/persiandate.php')) || !fs.existsSync(path.join(root, 'vendor/arabicdatepicker/arabicdate.php'))) {
  console.log('[SKIP] the Persian and Arabic date picker add-ons are not in vendor/'); done();
}

const seed = W.wpEval(`
  global $wpdb;
  $row = function ($id, $type, $name, $amount) { return array('id_' => $id, 'dataId' => $id . '-id', 'type' => $type, 'elementId' => $type, 'placeholder' => $name,
    'value' => '', 'size' => '100', 'message' => '', 'id' => '', 'classes' => '', 'name' => $name, 'required' => '0', 'amount' => (string) $amount, 'step' => '1',
    'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d',
    'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left',
    'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'pro' => '1', 'icon_input' => ''); };
  $rows = array(
    array('type' => 'form', 'steps' => '1', 'formName' => 'U7 old dates', 'trackingCode' => '1', 'EfbVersion' => '2', 'button_single_text' => 'Submit',
      'button_color' => 'btn-primary', 'button_state' => 'single', 'stateForm' => '0', 'show_icon' => '1', 'font' => '1', 'captcha' => '', 'private' => '', 'sendEmail' => ''),
    array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'FORM', 'icon' => 'bi-ui-checks-grid', 'step' => '1', 'amount' => '1', 'EfbVersion' => '2', 'visible' => '1'),
    $row('u7pdate01', 'pdate', 'Jalali date', 2), $row('u7ardate1', 'ardate', 'Hijri date', 3));
  $json = str_replace('"', '\\\\"', wp_json_encode($rows, JSON_UNESCAPED_UNICODE));
  $wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => 'U7 old dates', 'form_structer' => $json, 'form_email' => '', 'form_created_by' => 1, 'form_type' => 'form', 'form_create_date' => current_time('mysql')));
  $fid = (int) $wpdb->insert_id;
  $was = get_setting_Emsfb('decoded');
  \\efbFunction::set_setting_Emsfb((object) array('AdnPDP' => 1, 'AdnADP' => 1));
  $pid = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'U7 ' . $fid, 'post_content' => '[EMS_Form_Builder id=' . $fid . ']', 'meta_input' => array('_efb_e2e' => 1)));
  echo wp_json_encode(array('fid' => $fid, 'url' => get_permalink($pid), 'pid' => $pid, 'pdp' => isset($was->AdnPDP) ? $was->AdnPDP : 0, 'adp' => isset($was->AdnADP) ? $was->AdnADP : 0,
    'drop' => method_exists('Emsfb', 'datepicker_jquery_tag_efb') ? array(\\Emsfb::datepicker_jquery_tag_efb('<s1>', 'persiandatapicker-jq-efb'), \\Emsfb::datepicker_jquery_tag_efb('<s2>', 'hijri-query3-4-1-jq-efb'), \\Emsfb::datepicker_jquery_tag_efb('<s3>', 'jquery-core'), \\Emsfb::datepicker_jquery_tag_efb('<s4>', 'persiandatapicker-js-efb')) : null));
`).trim().split('\n').pop();
const S = JSON.parse(seed);
t('3 the filter drops the two jQuery copies only', S.drop, ['', '', '<s3>', '<s4>']);

(async () => {
  const b = await W.launch();
  for (const [w, label] of [[1280, 'en 1280'], [375, '375']]) {
    const p = await b.newPage({ viewport: { width: w, height: 900 } });
    const errs = []; p.on('pageerror', (e) => errs.push(String(e.message)));
    await p.goto(S.url, { waitUntil: 'load' }); await p.waitForTimeout(1200);
    const r = await p.evaluate(() => ({ jq: !!(window.jQuery && window.jQuery.fn && window.jQuery.fn.jquery), wp: !!(window.jQuery && window.jQuery.migrateVersion !== undefined || (window.jQuery && /^3\.[5-9]/.test(window.jQuery.fn.jquery))),
      pdp: !!(window.jQuery && window.jQuery.fn.persianDatepicker), hij: !!(window.jQuery && window.jQuery.fn.hijriDatePicker) }));
    t(`1 ${label}: both pickers are on the page's jQuery (WordPress's)`, r, { jq: true, wp: true, pdp: true, hij: true });
    await p.click('.pdpF2'); await p.waitForTimeout(300);
    const day = p.locator('.days .cell:not(.nul):not(.disabled)').filter({ visible: true });
    if (await day.count()) await day.nth(9).click();
    await p.waitForTimeout(200);
    const pv = await p.inputValue('.pdpF2');
    await p.click('.hijri-picker'); await p.waitForTimeout(300);
    const hd = p.locator('.bootstrap-datetimepicker-widget td.day:not(.disabled)').filter({ visible: true });
    if (await hd.count()) await hd.nth(9).click();
    await p.waitForTimeout(200);
    const hv = await p.inputValue('.hijri-picker');
    t(`2 ${label}: a day picked in each calendar fills its box`, [/^1[34]\d\d[-/]\d\d?[-/]\d\d?$/.test(pv), /^1[34]\d\d[-/]\d\d?[-/]\d\d?$/.test(hv)], [true, true]);
    t(`1 ${label}: no script error`, errs, []);
    if (process.env.EFB_SHOT_DIR) await p.screenshot({ path: path.join(process.env.EFB_SHOT_DIR, `u7-old-dates-${w}.png`), fullPage: true });
    await p.close();
  }
  await b.close();
  W.wpEval(`wp_delete_post(${S.pid}, true); global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => ${S.fid})); \\efbFunction::set_setting_Emsfb((object) array('AdnPDP' => ${JSON.stringify(S.pdp)}, 'AdnADP' => ${JSON.stringify(S.adp)}));`);
  done();
})().catch((e) => { console.log('[FAIL] ' + e.message); failed++; done(); });
