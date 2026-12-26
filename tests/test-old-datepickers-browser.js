/**
 * Upgrade audit U7: a form with both an older Persian date (pdate, add-on AdnPDP) and an older Hijri date (ardate,
 * AdnADP) threw "jQuery(...).persianDatepicker is not a function" in 4.3.2 and dev4: each add-on printed its own copy of
 * jQuery, and the second copy dropped the first picker. Core no longer prints those copies (Emsfb::datepicker_jquery_tag_efb).
 *  1. no script error; the page keeps WordPress's jQuery and both pickers are on it;
 *  2. a day picked in each calendar fills its box (Jalali 14xx-xx-xx, Hijri 14xx-xx-xx);
 *  3. the filter drops only the two copies;
 *  4. a page that prints a jQuery of its own after the footer scripts: both calendars open and fill their box, no script
 *     error, and the form can be sent;
 *  5. a calendar that cannot start never locks the form: its box takes a typed date (checked as before) and is sent.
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
      'button_color' => 'btn-primary', 'button_state' => 'single', 'stateForm' => '0', 'show_icon' => '1', 'font' => '1', 'captcha' => '', 'private' => '', 'sendEmail' => '', 'thank_you' => 'msg', 'thank_you_message' => array('icon' => 'bi-check', 'thankYou' => 'Thanks', 'done' => 'Done', 'trackingCode' => 'Code', 'error' => 'Error', 'pleaseFillInRequiredFields' => 'Fill')),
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
  const second = `<script src="${W.url()}/wp-includes/js/jquery/jquery.min.js?own"></script>`;
  const stop = '<script>window.load_style_persian_data_picker_efb=window.load_hijir_data_picker_efb=function(){throw new Error("no calendar")};if(jQuery.fn){delete jQuery.fn.persianDatepicker;delete jQuery.fn.hijriDatePicker}</script>';
  for (const [n, label, extra] of [[4, 'a second jQuery after the footer scripts', second], [5, 'a calendar that cannot start', stop]]) {
    const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
    const errs = []; p.on('pageerror', (e) => errs.push(String(e.message)));
    await p.route((u) => u.href.split('#')[0] === S.url, async (r) => { const a = await r.fetch(); await r.fulfill({ response: a, body: (await a.text()).replace(/<\/body>/, extra + '</body>') }); });
    await p.goto(S.url, { waitUntil: 'load' }); await p.waitForTimeout(1500);
    if (n === 4) {
      t(`4 ${label}: the page's jQuery is the second one`, await p.evaluate(() => !!document.querySelector('script[src$="?own"]') && jQuery.migrateVersion === undefined), true);
      for (const [box, days] of [['.pdpF2', '.days .cell:not(.nul):not(.disabled)'], ['.hijri-picker', '.bootstrap-datetimepicker-widget td.day:not(.disabled)']]) {
        await p.click(box, { timeout: 5000 }).catch(() => {}); await p.waitForTimeout(300);
        const d = p.locator(days).filter({ visible: true }); if (await d.count()) await d.nth(9).click(); await p.waitForTimeout(200);
      }
    } else {
      t(`5 ${label}: a wrong date is still refused`, await (async () => { await p.fill('.pdpF2', '1403-13-40', { timeout: 5000 }).catch(() => {}); await p.locator('.pdpF2').blur(); await p.waitForTimeout(400); return p.evaluate(() => sendBack_emsFormBuilder_pub.filter((x) => x.id_ === 'u7pdate01').length); })(), 0);
      await p.fill('.pdpF2', '1403-05-12', { timeout: 5000 }).catch(() => {}); await p.fill('.hijri-picker', '1446-02-10', { timeout: 5000 }).catch(() => {}); await p.locator('.hijri-picker').blur();
      await p.waitForTimeout(400);
    }
    const v = await p.evaluate(() => ['.pdpF2', '.hijri-picker'].map((q) => { const e = document.querySelector(q); const row = sendBack_emsFormBuilder_pub.find((x) => x.id_ === e.dataset.vid); return /^1[34]\d\d[-/]\d\d?[-/]\d\d?$/.test(e.value) && !!row && row.value === e.value; }));
    t(`${n} ${label}: both boxes hold a date, and the form has it`, v, [true, true]);
    await p.locator('.body_efb button:visible, .body_efb a.btn:visible').last().click({ timeout: 5000 }).catch(() => {});
    const sent = await p.waitForSelector('#doneTitleEfb', { timeout: 15000 }).then(() => true, () => false);
    t(`${n} ${label}: the form is sent`, sent, true);
    t(`${n} ${label}: no script error`, errs, []);
    await p.close();
  }
  await b.close();
  W.wpEval(`wp_delete_post(${S.pid}, true); global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => ${S.fid})); \\efbFunction::set_setting_Emsfb((object) array('AdnPDP' => ${JSON.stringify(S.pdp)}, 'AdnADP' => ${JSON.stringify(S.adp)}));`);
  done();
})().catch((e) => { console.log('[FAIL] ' + e.message); failed++; done(); });
