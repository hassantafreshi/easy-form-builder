/**
 * The links to an entry in every message, from a real browser's submission: visitor e-mail, staff e-mail, SMS, Telegram,
 * and the messages of a visitor's and of a staff reply. Each link is opened (SMS and Telegram: signed in as
 * staff) and must open the entry.
 *
 * The page's script sends the address without its query, which with plain permalinks names the page (/?page_id=5): the
 * entries got the home page as their page and every link opened it. The server now asks the query, the referer and the
 * page_id, all the visitor's word: only a public post's own address is taken. Pages: plain permalinks (also with another
 * query, and as an older cached script sends it: without the query, without a referer), pretty permalinks (also #part and
 * ?lang=), a form in the footer of the blog's home page. Also an entry stored earlier with the home page, a private page
 * (its readers keep its address), and an address changed on the way (a submission, a reply, a payment).
 *
 * Needs vendor/smssended and vendor/telegram for those links. Run: EFB_WP_ROOT=… EFB_WP_URL=… node tests/test-track-link-browser.js [mode …]
 */
'use strict';
const fs = require('fs');
const net = require('net');
const path = require('path');
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 900) : '')); } };
if (W.skipWithoutWp('links to an entry')) process.exit(0);
const has = (a) => fs.existsSync(path.join(__dirname, '..', 'vendor', a));
const SMS = has('smssended'), TG = has('telegram');
W.keepSite(['WPLANG', 'permalink_structure', 'rewrite_rules', 'show_on_front', 'emsfb_addon_AdnSS', 'emsfb_addon_AdnTLG', 'efb_portal_form_pages', '_transient_efb_portal_form_pages', '_transient_timeout_efb_portal_form_pages']);
const php = (code) => { const o = W.wpEval(code).trim().split('\n'); return o[o.length - 1]; };
const LOG = path.join(W.root(), 'wp-content', `efb-tlb-${process.pid}.log`);
process.on('exit', () => { try { fs.unlinkSync(LOG); } catch (e) { /* none */ } });
W.tempMu('efb-test-track-link.php', `<?php
function efb_tlb_rec($k, $to, $t) { file_put_contents(${JSON.stringify(LOG)}, json_encode(array($k, $to, $t)) . "\\n", FILE_APPEND | LOCK_EX); }
add_filter('pre_wp_mail', function ($r, $a) { efb_tlb_rec('mail', implode(',', (array) $a['to']), $a['message']); return true; }, PHP_INT_MAX, 2);
if (!function_exists('wp_sms_send')) { function wp_sms_send($to, $m) { efb_tlb_rec('sms', implode(',', (array) $to), $m); return true; } }
add_filter('pre_http_request', function ($p, $a, $u) { if (strpos($u, 'api.telegram.org') === false) return $p; $b = $a['body'] ?? ''; $b = is_array($b) ? $b : (json_decode((string) $b, true) ?: array()); efb_tlb_rec('telegram', '', $b['text'] ?? ''); return array('headers' => array(), 'body' => '{"ok":true,"result":{"message_id":1}}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 1, 3);
add_filter('pre_option_emsfb_telegram_bot_token', function () { return '1:TLBBOT'; });
add_filter('pre_option_emsfb_telegram_enabled', function () { return '1'; });
add_filter('pre_option_emsfb_telegram_chat_id', function () { return '-1TLB'; });
add_filter('rest_url', function ($u) { return str_replace('rest_route=/', 'rest_route=%2F', $u); }); // the test provider's http page is taken by its prefix
add_action('wp_footer', function () { if (is_home() && !empty($_COOKIE['efb_tlb_footer'])) echo do_shortcode('[EMS_Form_Builder id=' . (int) $_COOKIE['efb_tlb_footer'] . ']'); }, 1);
`);
const look = "'classes'=>'','corner'=>'rounded-3','label_text_size'=>'fs-6','label_position'=>'up','el_text_size'=>'fs-6','label_text_color'=>'text-labelEfb','el_border_color'=>'border-d','el_text_color'=>'text-labelEfb','message_text_color'=>'text-muted','el_height'=>'h-d-efb','label_align'=>'txt-left','message_align'=>'justify-content-start','el_align'=>'justify-content-start','pro'=>false,'icon_input'=>'','placeholder'=>'','value'=>'','size'=>'100','message'=>'','id'=>'','step'=>1";
const S = JSON.parse(php(`global $wpdb; $p = $wpdb->prefix; $f = get_efbFunction();
$f->set_setting_Emsfb((object) array('sms_config' => 'wpsms', 'AdnSS' => 1, 'AdnTLG' => 1, 'smtp' => true, 'emailSupporter' => 'staff@example.test', 'adminSN' => false), '');
foreach (array('emsfb_addon_AdnSS', 'emsfb_addon_AdnTLG') as $o) update_option($o, 2);
if (is_file($s = EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php')) { require_once $s; new \\Emsfb\\smssendefb(); }
$rows = array(array('type'=>'form','steps'=>1,'formName'=>'TLB','email'=>'','email_to'=>'tlbmail','sendEmail'=>true,'smsnoti'=>1,'telegramnoti'=>1,'trackingCode'=>true,'trackingCode_type'=>'date_en_mix','EfbVersion'=>2,'button_state'=>'single','button_color'=>'btn-primary','button_single_text'=>'Submit','button_Next_text'=>'Next','button_Previous_text'=>'Previous','steps_efb'=>1,'show_icon'=>true,'thank_you'=>'msg','captcha'=>false,'corner'=>'rounded-3','el_text_color'=>'text-white','el_height'=>'h-l-efb','message_text_color'=>'text-secondary','formId'=>'tlb','dShowBg'=>true),
 array('id_'=>'1','type'=>'step','dataId'=>'1','classes'=>'','id'=>'1','name'=>'Step','icon'=>'bi-check','step'=>'1','amount'=>'1','message'=>''),
 array('id_'=>'tlbname','dataId'=>'tlbname-id','type'=>'text','name'=>'Name','required'=>1,'amount'=>2,${look}),
 array('id_'=>'tlbmail','dataId'=>'tlbmail-id','type'=>'email','name'=>'Mail','required'=>1,'amount'=>3,'noti'=>1,${look}));
$wpdb->insert($p . 'emsfb_form', array('form_name'=>'TLB','form_structer'=>str_replace('"','\\\\"',wp_json_encode($rows)),'form_email'=>'','form_type'=>'form','form_created_by'=>1,'form_access_by'=>'','form_create_date'=>current_time('mysql')));
$id = (int) $wpdb->insert_id;
if (class_exists('\\Emsfb\\smssendefb')) $wpdb->insert($p . 'emsfb_sms_contact', array('form_id'=>$id,'admin_numbers'=>'+15550100','recived_message_noti_user'=>'V [link_response] .','new_message_noti_user'=>'A [link_response] . own [link_page]?track=[confirmation_code] .','new_message_noti_admin'=>'','new_response_noti'=>'R [link_response] .'));
$page = function ($s, $c, $more = array()) { return (int) wp_insert_post($more + array('post_type'=>'page','post_status'=>'publish','post_title'=>$s,'post_name'=>$s,'post_content'=>$c)); };
$c = '[EMS_Form_Builder id=' . $id . ']';
update_option('show_on_front', 'posts');
echo json_encode(array('form'=>$id,'page'=>$page('efb-tlb-form',$c),'draft'=>$page('efb-tlb-draft',$c,array('post_status'=>'draft')),'secret'=>$page('efb-tlb-secret',$c,array('post_password'=>'x')),'private'=>$page('efb-tlb-private',$c,array('post_status'=>'private')),'home'=>home_url('/')));`));
process.on('exit', () => { try { php(`global $wpdb; foreach (array('emsfb_form','emsfb_msg_','emsfb_sms_contact','emsfb_sms_sent_list','emsfb_telegram_contact','emsfb_telegram_sent_list') as $x) if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}{$x}'")) $wpdb->delete($wpdb->prefix . $x, array('form_id' => ${S.form})); foreach (array(${S.page},${S.draft},${S.secret},${S.private}) as $i) wp_delete_post($i, true); echo 1;`); } catch (e) { /* the run's own clean-up */ } });
const H = S.home, PLAIN = `${H}?page_id=${S.page}`, PRETTY = `${H}efb-tlb-form/`;
// [permalinks, address opened, the page of the links, options]
const MODES = {
  plain: ['', PLAIN, PLAIN, { replies: 1 }],
  'plain, more query': ['', `${PLAIN}&x=a%20b%26c`, PLAIN, { tg: `${PLAIN}&x=a%20b%26c` }],
  'plain, #part': ['', `${PLAIN}#body_efb`, PLAIN, {}],
  'plain, older script': ['', PLAIN, PLAIN, { old: 1 }],
  'plain, older script, no referer': ['', PLAIN, PLAIN, { old: 1, noref: 1 }],
  'plain, home page footer': ['', H, H, { footer: 1 }],
  pretty: ['/%postname%/', PRETTY, PRETTY, { replies: 1 }],
  'pretty, #part': ['/%postname%/', `${PRETTY}#body_efb`, `${PRETTY}#body_efb`, { tg: PRETTY }],
  'pretty, ?lang=': ['/%postname%/', `${PRETTY}?lang=fa`, PRETTY, { tg: `${PRETTY}?lang=fa` }],
  'pretty, home page footer': ['/%postname%/', H, H, { footer: 1 }],
  'pretty, private page, signed in': ['/%postname%/', `${H}efb-tlb-private/`, `${H}efb-tlb-private/`, { staff: 1 }],
  'pretty, changed to the login screen': ['/%postname%/', PRETTY, H, { footer: 1, forge: `${H}wp-login%2Ephp?action=logout` }],
  'pretty, changed to a private page': ['/%postname%/', PRETTY, `${H}efb-tlb-private/`, { gone: 1, footer: 1, forge: `${H}efb-tlb-private/` }],
  'pretty, changed to a page that is not there': ['/%postname%/', PRETTY, `${H}efb-tlb-none/`, { gone: 1, footer: 1, forge: `${H}efb-tlb-none/` }],
};
if (new URL(H).pathname !== '/') MODES['pretty, changed to another folder of the host'] = ['/%postname%/', PRETTY, H, { footer: 1, forge: `${new URL(H).origin}/efb-other/` }];
const messages = () => (fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').trim().split('\n').map((l) => JSON.parse(l)) : []);
const clear = () => { try { fs.unlinkSync(LOG); } catch (e) { /* none */ } };
/** Every link with a code: [kind + receiver, link]. */
const linksOf = (list) => { const out = []; for (const [k, to, m] of list) { const s = String(m).replace(/&amp;|&#0?38;/g, '&').replace(/\\([-_.=&#?])/g, '$1'); for (const x of s.matchAll(/https?:\/\/[^\s<"')\]]+/g)) if (/track/.test(x[0]) && x[0].startsWith(H) && !out.some((o) => o[0] === `${k} ${to}` && o[1] === x[0])) out.push([`${k} ${to}`.trim(), x[0]]); } return out; };
const link = (page, code, more = '') => { const [a, h] = page.split('#'); return `${a}${a.includes('?') ? '&' : '?'}track=${code}${more}${h ? '#' + h : ''}`; };
/** A request sent with another referer (the browser itself keeps its own). */
const changed = async (r, referer, postData = r.request().postData()) => {
  const u = new URL(r.request().url()), h = { ...(await r.request().allHeaders()), referer, host: u.host, 'accept-encoding': 'identity', connection: 'close', 'content-length': Buffer.byteLength(postData) };
  const head = Object.entries(h).filter(([k]) => !k.startsWith(':')).map(([k, v]) => `${k}: ${v}\r\n`).join('');
  // By hand: the answer is padded behind its length so that it leaves the server early, which no HTTP client here takes.
  const body = await new Promise((ok, no) => { const q = net.connect(+u.port || 80, u.hostname); let b = ''; q.setEncoding('utf8'); q.on('data', (d) => { b += d; }); q.on('error', no); q.on('close', () => ok(b.slice(b.indexOf('\r\n\r\n') + 4).trim())); q.write(`POST ${u.pathname}${u.search} HTTP/1.1\r\n${head}\r\n${postData}`); });
  return r.fulfill({ status: 200, contentType: 'application/json', body });
};
const nosc = (l) => l.replace(/&sc=[^&#]+/, '&sc=*');

(async () => {
  const browser = await W.launch(); let signedIn;
  const context = async (o, opt) => { const c = await browser.newContext(o); await c.route('**/*', (r) => (/^(data|blob):/.test(r.request().url()) || r.request().url().startsWith(H) ? r.continue() : r.abort())); if (opt && opt.footer) await c.addCookies([{ name: 'efb_tlb_footer', value: String(S.form), url: H }]); return c; };
  /** Opens a link of a message: the code stands in the box; `read` also presses the button and waits for the entry. */
  const open = async (c, l, code, read) => {
    const p = await c.newPage(); await p.goto(l, { waitUntil: 'load' });
    const got = await p.waitForFunction((x) => { const e = document.querySelector('#trackingCodeEfb'); return e && e.value === x; }, code, { timeout: 15000 }).then(() => true, () => false);
    if (!got || !read) return [p, got];
    await p.click('#vaid_check_emsFormBuilder');
    return [p, await p.waitForSelector('#replayB_emsFormBuilder', { timeout: 20000 }).then(() => true, () => false)];
  };
  const settle = async (n) => { let last = -1; for (let i = 0; i < 15; i++) { await new Promise((r) => setTimeout(r, 700)); const m = messages().length; if (m >= n && m === last) return; last = m; } };
  const checkAll = async (name, want, code, opt) => {
    const got = linksOf(messages());
    const flat = {}; for (const [k, l] of got) (flat[k] = flat[k] || []).push(nosc(l));
    t(`${name}: the links`, JSON.stringify(flat) === JSON.stringify(want), { got: flat, want });
    if (opt.gone) return got; // the sender's own doing: such an address is kept, there or not, and opens for its readers only
    const bad = []; const c = await context(opt.staff ? { storageState: signedIn } : {}, opt), staff = await context({ storageState: signedIn }, opt);
    for (const l of new Set(got.map((x) => x[1]))) { const [p, ok] = await open(/user=admin/.test(l) ? staff : c, l, code, true); if (!ok) bad.push([l, p.url()]); await p.close(); }
    await c.close(); await staff.close();
    t(`${name}: every link opens the entry (${got.length})`, got.length > 0 && !bad.length, bad);
    return got;
  };
  try {
    const only = process.argv.slice(2);
    const lc = await context(), lp = await lc.newPage(), who = W.admin();
    await lp.goto(`${H}wp-login.php`); if (!(await W.submitLogin(lp, who.user, who.pass))) throw new Error('the login failed');
    signedIn = await lc.storageState(); await lc.close();
    let lastPl = null;
    for (const [name, [pl, url, page, opt]] of Object.entries(MODES)) {
      if (only.length && !only.includes(name)) continue;
      if (pl !== lastPl) { php(`global $wp_rewrite; update_option('permalink_structure', '${pl}'); $wp_rewrite->init(); flush_rewrite_rules(false); \\Emsfb\\Portal_Core::forget_pages(); echo 1;`); lastPl = pl; }
      clear();
      const c = await context(opt.staff ? { storageState: signedIn } : {}, opt);
      const p = await c.newPage();
      if (opt.forge) await p.route(/message(\/|%2F)add/, (r) => changed(r, opt.forge, JSON.stringify({ ...JSON.parse(r.request().postData()), url: opt.forge })));
      if (opt.old) await p.route(/message(\/|%2F)add/, (r) => { const b = JSON.parse(r.request().postData() || '{}'); delete b.query; const h = { ...r.request().headers() }; if (opt.noref) h.referer = ''; r.continue({ postData: JSON.stringify(b), headers: h }); });
      let code = '';
      p.on('response', async (r) => { if (/message(\/|%2F)add/.test(r.url())) { try { const j = await r.json(); code = (j.data && (j.data.track || (j.data.data && j.data.data.track))) || code; } catch (e) { /* none */ } } });
      await p.goto(url, { waitUntil: 'load' });
      await p.waitForSelector('#tlbname_', { timeout: 30000 });
      await p.fill('#tlbname_', 'Ann'); await p.fill('#tlbmail_', 'visitor@example.test'); await p.waitForTimeout(4500);
      await p.click('[id^=btn_send_efb]');
      await settle(2 + (SMS ? 1 : 0) + (TG ? 1 : 0));
      await c.close();
      const tgPage = opt.tg || page;
      const want = { 'mail staff@example.test': [link(page, code, '&sc=*')], 'mail visitor@example.test': [link(page, code)] };
      const sorted = (o) => Object.fromEntries(Object.entries(o).filter(([k]) => (SMS || !k.startsWith('sms')) && (TG || !k.startsWith('telegram'))));
      const order = linksOf(messages()).map((x) => x[0]);
      const by = (o) => { o = sorted(o); return Object.fromEntries(Object.keys(o).sort((a, b) => order.indexOf(a) - order.indexOf(b)).map((k) => [k, o[k]])); };
      const got = await checkAll(name, by({ ...want, 'sms +15550100': [link(page, code, '&user=admin')], telegram: [link(tgPage, code, '&user=admin')] }), code, opt);
      if (!opt.replies) continue;

      // The visitor answers on the page of the link, then the staff on theirs, then the staff from the admin screen's address.
      const say = async (l, text) => { clear(); const cc = await context(); if (pl) await cc.route(/response(\/|%2F)add/, (r) => changed(r, `${H}wp-login%2Ephp?action=logout`)); // with pretty permalinks: a changed referer
        const [q, ok] = await open(cc, l, code, true); if (ok) { await q.waitForTimeout(3500); await q.evaluate((x) => { const e = document.querySelector('[contenteditable="true"]'); if (e) { e.focus(); e.innerHTML = x; e.dispatchEvent(new Event('input', { bubbles: true })); } const r = document.getElementById('replayM_emsFormBuilder'); if (r) r.value = x; }, text); await q.click('#replayB_emsFormBuilder'); await settle(1 + (SMS ? 1 : 0) + (TG ? 1 : 0)); } const m = linksOf(messages()); await cc.close(); return m; };
      const find = (k, re) => (got.find((x) => x[0] === k && re.test(x[1])) || [])[1];
      for (const [who, l, sms] of [['a visitor\'s reply', find('mail visitor@example.test', /./), SMS], ['a staff reply', find('mail staff@example.test', /sc=/), false]]) {
        const m = l ? await say(l, 'Hello again') : [];
        const c2 = await context(); const bad = [];
        for (const [k, x] of m) { const base = nosc(x).replace('&sc=*', '').replace('&user=admin', ''); const [q, ok] = await open(c2, x, code, /&sc=/.test(x)); if (!ok || base !== link(page, code)) bad.push([k, x, ok]); await q.close(); }
        await c2.close();
        const kinds = [...new Set(m.map((x) => x[0].split(' ')[0]))];
        t(`${name}: ${who}: every link opens the entry (${m.map((x) => x[0]).join(', ')})`, kinds.includes('mail') && (!sms || kinds.includes('sms')) && (!TG || kinds.includes('telegram')) && !bad.length, { m, bad });
        if (TG && sms) t(`${name}: ${who}: Telegram's link opens it as staff, as the SMS`, m.some(([k, x]) => k === 'telegram' && /&user=admin/.test(x)), m);
      }
      if (pl !== '') continue;
      // An entry stored before with the home page: its later messages open it; the entry stays as it is.
      const old = JSON.parse(php(`global $wpdb; $w = $wpdb->prefix . 'emsfb_msg_'; $r = $wpdb->get_row("SELECT msg_id, content FROM $w WHERE track = '${code}'"); $j = json_decode(emsfb_json_normalize_efb($r->content), true); $i = count($j) - 1; $j[$i] = array('type' => 'w_link', 'value' => home_url('/'), 'amount' => -1); $c = str_replace('"', '\\\\"', wp_json_encode($j)); $wpdb->update($w, array('content' => $c), array('msg_id' => $r->msg_id)); efb_tlb_rec('x', '', ''); get_efbFunction()->response_to_user_by_msd_id((int) $r->msg_id, true); echo json_encode($c === $wpdb->get_var("SELECT content FROM $w WHERE msg_id = " . (int) $r->msg_id));`));
      const m = linksOf(messages().slice(messages().findIndex((x) => x[0] === 'x')));
      t(`${name}: an entry stored earlier with the home page: its later messages lead to its form's page, the entry is unchanged`, old === true && m.length > 0 && m.every(([, x]) => x.replace('&user=admin', '') === link(PLAIN, code)), { m, old });
    }
    // The newer payment field, plain permalinks: back from the provider on the form's page, the messages lead there too.
    if (!only.length || only.includes('payment')) {
      const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
      const ctl = (...x) => JSON.parse(php(`$args=json_decode(${JSON.stringify(JSON.stringify(x.map(String)))},true);include ${JSON.stringify(CTL)};`));
      php("update_option('permalink_structure', ''); $GLOBALS['wp_rewrite']->init(); flush_rewrite_rules(false); echo 1;");
      ctl('plan', '3'); ctl('f11-mu'); ctl('pay-mock', '1'); ctl('pay-keys', 'test');
      const F = ctl('pay-form', 'fixed', 'TLB pay', ''); const pg = ctl('page', String(F.form_id));
      for (const forge of ['', `${H}wp-login%2Ephp?action=logout`, `${H}?page_id=${S.draft}`]) {
      clear();
      const c = await context(), p = await c.newPage();
      if (forge) await p.route(/payments(\/|%2F)create/, (r) => { const d = JSON.parse(r.request().postData()); const w = (o) => { for (const i in o) if (i === 'page_url') o[i] = forge; else if (o[i] && typeof o[i] === 'object') w(o[i]); }; w(d); r.continue({ postData: JSON.stringify(d) }); });
      await p.goto(pg.url + '&x=1#body_efb', { waitUntil: 'networkidle' });
      await p.waitForSelector('.efb-pf [data-pf-pay]', { timeout: 20000 }).catch(async (e) => { throw new Error(e.message + (await p.innerText('body')).slice(0, 400)); });
      await p.fill(`[data-id="${F.email}-el"]`, 'payer@example.test'); await p.click(`[id="${F.o1}"]`); await p.waitForTimeout(4000);
      await Promise.all([p.waitForURL(/mock(\/|%2F)checkout/, { timeout: 20000 }), p.click('.efb-pf [data-pf-pay]')]);
      await p.waitForSelector('#pay', { timeout: 10000 });
      await Promise.all([p.waitForURL((u) => !/mock(\/|%2F)checkout/.test(u.toString()), { timeout: 20000 }), p.click('#pay')]);
      await p.waitForLoadState('networkidle'); await settle(1);
      const back = p.url(), shown = (await p.innerText('body')).length > 50; await c.close();
      const row = JSON.parse(php(`global $wpdb; $r = $wpdb->get_row("SELECT track, content FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = ${F.form_id} ORDER BY msg_id DESC LIMIT 1"); $l = 0; foreach ((array) json_decode(emsfb_json_normalize_efb($r->content), true) as $x) if (($x['type'] ?? '') === 'w_link') $l = $x['value']; echo json_encode(array($r->track, $l));`));
      const m = linksOf(messages());
      if (forge) t(`plain, payment, the return address changed to ${forge.slice(H.length)}: back on the home page, the messages lead to the form's page`, shown && new URL(back).pathname === new URL(H).pathname && !/page_id|logout/.test(back) && m.length > 0 && m.every(([, x]) => x.startsWith(link(`${H}?page_id=${pg.id}`, row[0]))), { back, row, m });
      else t('plain, payment: back from the provider on the form\'s page; the entry and its messages name it', shown && new URL(back).searchParams.get('page_id') === String(pg.id) && row[1] === `${H}?page_id=${pg.id}` && m.length > 0 && m.every(([, x]) => x.startsWith(link(row[1] + '&x=1', row[0]))), { back, row, m });
      }
    }
    // The page_id, the query and the referer are the visitor's word.
    if (!only.length) {
      const ask = (pl, cases) => JSON.parse(php(`global $wp_rewrite; update_option('permalink_structure', '${pl}'); $wp_rewrite->init(); unset($_SERVER['HTTP_REFERER']); $o = array(); if (method_exists('\\Emsfb\\Notify_Queue', 'page')) foreach (json_decode(${JSON.stringify(JSON.stringify(cases)).replace(/\$/g, '\\$')}, true) as $c) $o[] = \\Emsfb\\Notify_Queue::page(...$c); echo json_encode($o);`));
      const F = S.form;
      const plain = [[H, `page_id=${S.draft}`, S.draft, F], [H, `page_id=${S.secret}`, S.secret, F], [H, `page_id=${S.private}`, S.private, F], [H, null, S.draft, F], [H, 'page_id=99999999', 99999999, F], ['https://evil.example/', `page_id=${S.page}`, S.page, F], [`${H}wp-admin/admin.php?page=x`, null, 0, F], [`${H}?p=${S.draft}`, null, 0, F], [H, '', S.page, F + 100000], [H, 'cat=3', 0, F]];
      t('plain: a draft, private, password or missing page, another site, a screen of WordPress, a page without the form: the home page (another site stays refused)', JSON.stringify(ask('', plain)) === JSON.stringify([H, H, H, H, H, 'https://evil.example/', H, H, H, H]), ask('', plain));
      t('plain: a password page the visitor has opened: its address (its registration link works)', php(`update_option('permalink_structure', ''); $GLOBALS['wp_rewrite']->init(); require_once ABSPATH . WPINC . '/class-phpass.php'; $_COOKIE['wp-postpass_' . COOKIEHASH] = (new PasswordHash(8, true))->HashPassword('x'); echo \\Emsfb\\Notify_Queue::post_url(${S.secret});`) === `${H}?page_id=${S.secret}`);
      const ref = JSON.parse(php(`update_option('permalink_structure', ''); $GLOBALS['wp_rewrite']->init(); $o = array(); if (method_exists('\\Emsfb\\Notify_Queue', 'referer')) foreach (array('?page_id=${S.page}&a=1', '?page_id=${S.draft}', 'wp-admin/admin.php?page=x', '') as $r) $o[] = \\Emsfb\\Notify_Queue::referer('${PLAIN}&own=1', home_url('/') . $r); $o[] = \\Emsfb\\Notify_Queue::referer('${PLAIN}&own=1', 'https://evil.example/x/'); $o[] = \\Emsfb\\Notify_Queue::referer('${PLAIN}&own=1', ''); echo json_encode($o);`));
      t("plain: the page of a payment's or a reply's message: the browser's address when it names a public page, else the entry's", JSON.stringify(ref) === JSON.stringify([`${PLAIN}&a=1`].concat(Array(5).fill(`${PLAIN}&own=1`))), ref);
      const lang = [[H, `page_id=${S.page}&lang=fa`, S.page, F], [H, `page_id=${S.page}&lang[]=a&lang=<x>`, S.page, F], [H, '', S.page, F], [`${H}index.php`, `page_id=${S.page}`, 0, F]];
      t('plain: the language of the address stays, anything else does not', JSON.stringify(ask('', lang)) === JSON.stringify([`${PLAIN}&lang=fa`, PLAIN, PLAIN, PLAIN]), ask('', lang));
      const pretty = [[PRETTY, 'a=1', S.page, F], [`${H}news/2/`, '', S.page, F], [H, 'lang=fa', S.page, F], [H, `page_id=${S.page}`, S.page, F], [`${PRETTY}#x`, '', S.draft, F]];
      t('pretty: the address as it was sent', JSON.stringify(ask('/%postname%/', pretty)) === JSON.stringify([PRETTY, `${H}news/2/`, H, PRETTY, `${PRETTY}#x`]), ask('/%postname%/', pretty));
    }
  } catch (e) { t('the test ran to its end', false, String(e && e.stack || e)); }
  await browser.close().catch(() => {});
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
