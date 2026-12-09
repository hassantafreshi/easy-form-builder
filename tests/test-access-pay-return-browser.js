/**
 * Review 2 S28: a payer back from the provider (?efb_pay=&efb_ps=) on a form locked with "view and fill" whose access
 * session had ended saw the lock card; the payment script took the return out of the address at once, so after the
 * unlock the page came back without it and the payment result was never shown (and the full-form gate applied).
 * Now the lock card carries the signed return (data-ret, only its own shapes) and the unlock puts it back:
 *  1. the lock card keeps the return; a wrong shape is not carried;
 *  2. after the unlock the form is shown and asks payments/status again for that return;
 *  3. no script error.
 * Needs the e2e site (the test gateway efbmock). Run: node tests/test-access-pay-return-browser.js
 */
'use strict';
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, got, want) => {
  const ok = JSON.stringify(got) === JSON.stringify(want);
  ok ? passed++ : failed++;
  console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : ': expected ' + JSON.stringify(want) + ', got ' + JSON.stringify(got)));
};
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
W.skipWithoutWp('the payment return on a locked form');
const seed = W.wpEval(`
  global $wpdb; $mock = get_option('efb_e2e_payments_mock'); update_option('efb_e2e_payments_mock', 1);
  $base = array('step' => 1, 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'id' => '', 'message' => '', 'placeholder' => '', 'icon_input' => '');
  $row0 = array('type' => 'payment', 'steps' => 1, 'formName' => 'S28', 'email' => '', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_color' => 'btn-primary', 'button_state' => 'single', 'stateForm' => '0', 'show_icon' => '1', 'captcha' => '', 'currency' => 'USD', 'paymentmethod' => 'charge', 'acc_lock' => 'password', 'acc_pw' => 'open-s28', 'acc_scope' => 'view_fill');
  $rows = array($row0, array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'Step', 'icon' => 'bi-ui-checks-grid', 'step' => 1, 'amount' => 1, 'EfbVersion' => 2, 'visible' => 1),
    array_merge($base, array('id_' => 's28em0001', 'dataId' => 's28em0001-id', 'type' => 'email', 'elementId' => 'email', 'name' => 'Email', 'amount' => 2)),
    array_merge($base, array('id_' => 's28pf0001', 'dataId' => 's28pf0001-id', 'type' => 'efbmock', 'elementId' => 'efbmock', 'name' => 'Payment', 'amount' => 5, 'pf_fixed' => '10', 'pf_fixed_label' => 'Fee')));
  $clean = \\Emsfb\\Form_Gate::normalize_form_settings($rows, null);
  $json = str_replace('"', '\\\\"', wp_json_encode($clean, JSON_UNESCAPED_UNICODE));
  $wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => 'S28', 'form_structer' => $json, 'form_email' => '', 'form_created_by' => 1, 'form_type' => 'payment', 'form_create_date' => current_time('mysql')));
  $fid = (int) $wpdb->insert_id;
  do_action('efb_form_created', $fid, $clean, array('form_id' => $fid, 'source' => 'e2e', 'user_id' => 1));
  $pid = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'S28 ' . $fid, 'post_content' => '[EMS_Form_Builder id=' . $fid . ']', 'meta_input' => array('_efb_e2e' => 1)));
  echo wp_json_encode(array('fid' => $fid, 'url' => get_permalink($pid), 'pid' => $pid, 'mock' => $mock));
`).trim().split('\n').pop();
const S = JSON.parse(seed);

const RET = 'efb_pay=AbCdEfGhIjKlMnOpQrStUv&efb_ps=0123456789abcdef0123456789abcdef';
const at = (q) => S.url + (S.url.includes('?') ? '&' : '?') + q;
(async () => {
  const b = await W.launch();
  const p = await b.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e.message)));
  const st = []; p.on('request', (r) => { if (/payments\/status/.test(r.url())) st.push(r.url() + ' ' + (r.postData() || '')); });
  await p.goto(at('efb_pay=short&efb_ps=0123456789abcdef0123456789abcdef'), { waitUntil: 'load' }); await p.waitForTimeout(800);
  t('1 a wrong shape is not carried', await p.evaluate(() => (document.querySelector('.efb-acc-card') || { dataset: {} }).dataset.ret || ''), '');
  await p.goto(at(RET), { waitUntil: 'load' }); await p.waitForTimeout(1500);
  const a = await p.evaluate(() => ({ lock: !!document.querySelector('.efb-acc-card input[type=password]'), ret: (document.querySelector('.efb-acc-card') || { dataset: {} }).dataset.ret || '' }));
  t('1 the lock card is shown and keeps the return', a, { lock: true, ret: RET });
  const before = st.length;
  await p.fill('.efb-acc-card input[type=password]', 'open-s28');
  await p.click('.efb-acc-form button[type=submit]');
  // Wait for the result, not a fixed time: under load the unlock, the reload and the status request take longer.
  const c = await p.waitForSelector('[id^=body_efb_]', { timeout: 20000 }).then(() => true, () => false);
  for (let i = 0; i < 40 && !st.slice(before).some((u) => /AbCdEfGhIjKlMnOpQrStUv/.test(u)); i++) await p.waitForTimeout(250);
  t('2 after the unlock the form is shown', c, true);
  t('2 the return is asked about again (payments/status with its uid and signature)', st.slice(before).some((u) => /AbCdEfGhIjKlMnOpQrStUv/.test(u)), true);
  t('3 no script error', errs, []);
  await b.close();
  W.wpEval(`wp_delete_post(${S.pid}, true); global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => ${S.fid})); update_option('efb_e2e_payments_mock', ${JSON.stringify(S.mock || 0)});`);
  done();
})().catch((e) => { console.log('[FAIL] ' + e.message); failed++; done(); });
