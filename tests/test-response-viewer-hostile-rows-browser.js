/**
 * Browser regression test for hostile stored rows in the response viewer and
 * for the ?track= parameter of the confirmation-code finder page.
 *
 * Loads the shipped response-viewer-efb.js (plus the helpers it needs from
 * new-efb.js) into Chromium and renders rows a visitor could have stored:
 * javascript: attachment urls, a CSS-injecting color, a huge rating, a bad
 * currency, an imgRadio without src and a legacy plaintext password - and the
 * same field kinds with legitimate values, which must still render.
 *
 * Run: node tests/test-response-viewer-hostile-rows-browser.js
 *      (EFB_CHROMIUM=/path/to/chrome to use a specific Chromium build)
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const R = path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js') + path.sep;
const newSrc = fs.readFileSync(R + 'new-efb.js', 'utf8');
const grab = n => newSrc.match(new RegExp('function ' + n + '\\([\\s\\S]*?\\n}\\n'))[0];
const sanitizeSrc = newSrc.match(/const sanitize_text_efb=\(str[\s\S]*?\n}\n/)[0];
const imgRadio = newSrc.match(/fun_imgRadio_efb=\(id ,link,row ,state=true\)=>\{[\s\S]*?\n}\n/)[0];
const legitPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
let failures = 0;
const check = (label, ok, detail) => { console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok ? '' : ' ' + JSON.stringify(detail))); if (!ok) failures++; };
(async () => {
  // The installed headless shell when Playwright's own build is not there (as the other browser tests do).
  const launchEfb = async () => {
    if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
    try { return await chromium.launch(); } catch (e) {
      const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
      const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
      for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
      throw e;
    }
  };
  const b = await launchEfb();
  const ctx = await b.newContext();
  let dialogs = 0, external = [];
  const p = await ctx.newPage();
  p.on('dialog', d => { dialogs++; d.dismiss(); });
  await p.route('**/*', r => { const u = r.request().url(); if (!u.startsWith('http://site.test')) external.push(u); r.fulfill({ status: 200, contentType: 'text/html', body: '<div id=resp_efb></div><div id=body_tracker_emsFormBuilder></div>' }); });
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  const go = async (q) => {
    await p.goto('http://site.test/track' + q);
    await p.addScriptTag({ content: `var efb_var={rtl:0,text:new Proxy({}, {get:(t,k)=>typeof k==='string'?k:undefined}),images:{head:'http://site.test/head.png'}};var lan_name_emsFormBuilder='en';var pro_efb=true;var poster_emsFormBuilder='';var ajax_object_efm={rtl:0,text:new Proxy({}, {get:(t,k)=>typeof k==='string'?k:undefined})};var setting_emsFormBuilder={scaptcha:false};function change_url_back_persia_pay_efb(){}` + grab('efb_esc_efb') + grab('replaceContentMessageEfb') + grab('text_nr_efb') + grab('efbOrderOf') + sanitizeSrc + imgRadio });
    await p.addScriptTag({ path: R + 'response-viewer-efb.js' });
  };
  // 1) tracker page
  for (const [label, q, expectVal] of [['tracker attack', '?track=' + encodeURIComponent('ABC" autofocus onfocus="alert(document.domain)" x="'), null], ['tracker legit', '?track=EFB-2026-AB12', 'EFB-2026-AB12']]) {
    await go(q);
    const r = await p.evaluate(() => new Promise(res => { fun_tracking_show_emsFormBuilder(); setTimeout(() => { const i = document.getElementById('trackingCodeEfb'); res({ onfocus: i && i.hasAttribute('onfocus'), value: i && i.value }); }, 1200); }));
    check(label, expectVal ? r.value === expectVal && !r.onfocus : !r.onfocus, r);
  }
  // 2) viewer rows
  await go('');
  const cases = {
    'reply media javascript: url': [{ id_: 'message', type: 'media', value: '@file@', url: 'javascript:alert(document.domain)//clip.mp4', amount: 1 }],
    'reply document javascript: url': [{ id_: 'message', type: 'document', value: '@file@', url: 'javascript:alert(1)', amount: 1 }],
    'reply color css overlay': [{ id_: 'message', name: 'c', type: 'color', value: 'red;position:fixed;inset:0;z-index:99999;background:url(https://attacker.test/x.png)', amount: 1 }],
    'reply rating DoS': [{ id_: 'r', name: 'r', type: 'rating', value: '999999999', amount: 1 }],
    'bad currency + price': [{ id_: 'x', name: 'x', type: 'payRadio', value: 'a', price: '5', currency: 'NOT_A_CODE', amount: 1 }],
    'imgRadio without src': [{ id_: 'x', name: 'x', type: 'imgRadio', value: 'a', amount: 1 }],
    'legacy plaintext password': [{ id_: 'usernameRegisterEFB', name: 'Username', type: 'text', value: 'bob', amount: 1 }, { id_: 'passwordRegisterEFB', name: 'Password', type: 'password', value: 'S3cret!Pass', amount: 2 }],
    'LEGIT file/image/doc/audio/video': [
      { id_: 'f1', name: 'Photo', type: 'image', value: '@file@', url: 'http://site.test/wp-content/uploads/a.png', amount: 1 },
      { id_: 'f2', name: 'Doc', type: 'allformat', value: '@file@', url: 'https://site.test/wp-content/uploads/b.pdf', amount: 2 },
      { id_: 'f3', name: 'Song', type: 'media', value: '@file@', url: 'https://site.test/wp-content/uploads/c.mp3', amount: 3 },
      { id_: 'f4', name: 'Clip', type: 'media', value: '@file@', url: 'https://site.test/wp-content/uploads/d.mp4', amount: 4 }],
    'LEGIT color/rating/text/payment/esign': [
      { id_: 'c', name: 'Color', type: 'color', value: '#ff8800', amount: 1 },
      { id_: 'r', name: 'Stars', type: 'rating', value: '4', amount: 2 },
      { id_: 't', name: 'Msg', type: 'text', value: "Hello <b>x</b> & it's **bold** https://site.test/p @efb@nq#line2", amount: 3 },
      { id_: 'pr', name: 'Plan', type: 'payRadio', value: 'Gold', price: '9.5', currency: 'eur', amount: 4 },
      { id_: 's', name: 'Signature', type: 'esign', value: legitPng, amount: 5 }],
  };
  for (const [label, rows] of Object.entries(cases)) {
    const r = await p.evaluate(rows => {
      const box = document.getElementById('resp_efb');
      let html = '', err = null; const t0 = performance.now();
      try { html = fun_emsFormBuilder_show_messages(JSON.parse(JSON.stringify(rows)).concat([{ type: 'w_link', value: 'x' }]), 0, '1.2.3.4', 'TRK1', '2026-11-04'); } catch (e) { err = e.message; }
      box.innerHTML = html;
      const links = [...box.querySelectorAll('a[href],img[src],video[src],source[src]')].map(e => e.getAttribute('href') || e.getAttribute('src'));
      const ov = [...box.querySelectorAll('[style]')].some(e => /fixed|url\(/.test(e.getAttribute('style')));
      return { err, ms: Math.round(performance.now() - t0), jsLinks: links.filter(u => /^\s*(javascript|data:text)/i.test(u)).length, links: links.length,
        stars: box.querySelectorAll('.bi-star-fill').length, swatch: !!box.querySelector('.efb-msg-color-swatch'), overlay: ov,
        pwd: box.textContent.includes('S3cret!Pass'), esign: !!box.querySelector('img.efb-msg-esign-img'),
        bold: !!box.querySelector('.efb-formatted strong'), br: box.innerHTML.includes('<br>'), price: /9\.50|€/.test(box.textContent), rawB: !!box.querySelector('.efb-formatted b') };
    }, rows);
    const expect = {
      'reply media javascript: url': r.jsLinks === 0,
      'reply document javascript: url': r.jsLinks === 0,
      'reply color css overlay': !r.overlay && !r.swatch,
      'reply rating DoS': r.ms < 1000 && r.stars <= 10,
      'bad currency + price': r.err === null,
      'imgRadio without src': r.err === null,
      'legacy plaintext password': !r.pwd,
      'LEGIT file/image/doc/audio/video': r.links === 6 && r.jsLinks === 0, // F07: an image is a link to itself around its thumbnail (href + src)
      'LEGIT color/rating/text/payment/esign': r.swatch && r.stars === 4 && r.esign && r.bold && r.br && r.price && !r.rawB,
    }[label];
    check(label, r.err === null && expect, r);
  }
  // F01: masked values (E.164 phones, IBANs) read left to right in an RTL panel; text keeps its own direction.
  const bidi = await p.evaluate(() => {
    document.documentElement.dir = 'rtl';
    const box = document.getElementById('resp_efb');
    const rows = [
      { id_: 'm', name: 'موبایل', type: 'tel', value: '+989121234567', amount: 1 },
      { id_: 'i', name: 'شبا', type: 'text', value: 'IR840120000000000123456789', amount: 2 },
      { id_: 'n', name: 'نام', type: 'text', value: 'سلام دنیا', amount: 3 },
      { id_: 'h', name: 'x', type: 'text', value: '+98<img src=x onerror=alert(1)>', amount: 4 },
    ];
    box.innerHTML = fun_emsFormBuilder_show_messages(rows.concat([{ type: 'w_link', value: 'x' }]), 0, '1.2.3.4', 'TRK1', '2026-11-04');
    const vals = [...box.querySelectorAll('.efb-msg-field-value')];
    const find = (txt) => vals.find((v) => v.textContent.includes(txt));
    const info = (el) => { const b = el && el.querySelector('bdi'); return b ? { dir: b.getAttribute('dir'), css: getComputedStyle(b).direction, ub: getComputedStyle(b).unicodeBidi } : null; };
    return { phone: info(find('+989121234567')), iban: info(find('IR8401')), fa: info(find('سلام')), hostileImg: !!box.querySelector('.efb-msg-field-value img'), hostile: info(find('+98<img')) };
  });
  check('RTL viewer: +989121234567 isolated and left to right', bidi.phone && bidi.phone.dir === 'ltr' && bidi.phone.css === 'ltr' && bidi.phone.ub === 'isolate', bidi.phone);
  check('RTL viewer: IBAN left to right', bidi.iban && bidi.iban.dir === 'ltr' && bidi.iban.css === 'ltr', bidi.iban);
  check('RTL viewer: Persian text isolated with its own direction (no forced ltr)', bidi.fa && bidi.fa.dir === null && bidi.fa.css === 'rtl', bidi.fa);
  check('RTL viewer: hostile value still escaped and not forced ltr', !bidi.hostileImg && bidi.hostile && bidi.hostile.dir === null, bidi);
  // F10-C: a rich answer (fmt html) with hostile markup: only the allow-list reaches the page; without rich-text-efb.js, plain text.
  const richRows = [{ id_: 'ta', name: 'Note <i>x</i>', type: 'textarea', fmt: 'html', amount: 1,
    value: '<p onclick=alert(1)>Hi <b>there</b></p><img src=x onerror=alert(2)><a href=@efb@dq#javascript:alert(3)@efb@dq#>bad</a><a href=@efb@dq#https://ok.test/a?b=1&amp;c=2@efb@dq# onmouseover=alert(6)>ok</a><script>alert(4)</script><svg onload=alert(5)></svg><p style=@efb@dq#position:fixed@efb@dq# class=x>styled</p>' }];
  const richView = () => p.evaluate((rows) => {
    document.documentElement.dir = 'ltr';
    const box = document.getElementById('resp_efb');
    box.innerHTML = fun_emsFormBuilder_show_messages(JSON.parse(JSON.stringify(rows)).concat([{ type: 'w_link', value: 'x' }]), 0, '1.2.3.4', 'TRK1', '2026-11-04');
    const v = box.querySelector('.efb-msg-rich');
    const all = v ? [...v.querySelectorAll('*')] : [];
    return { found: !!v, tags: all.map((e) => e.tagName.toLowerCase()), attrs: all.flatMap((e) => [...e.attributes].map((a) => a.name + '=' + a.value)), text: v ? v.textContent : '', label: (box.querySelector('[data-type="rich"] .efb-msg-field-label') || {}).innerHTML };
  }, richRows);
  const rp = await richView();
  check('F10 rich, without the editor script: text only (no element from the data), the words kept', rp.found && rp.tags.every((t) => t === 'br') && /Hi there/.test(rp.text) && /styled/.test(rp.text) && !/alert\(4\)/.test(rp.text), rp);
  await p.addScriptTag({ path: path.join(__dirname, '..', 'public', 'assets', 'js', 'rich-text-efb.js') });
  const rs = await richView();
  const okTags = rs.tags.every((t) => ['p', 'b', 'a', 'br', 'strong', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote', 'h3', 'h4'].includes(t));
  const okAttrs = rs.attrs.every((a) => /^href=https:\/\/ok\.test\/a\?b=1&c=2$/.test(a) || a === 'rel=nofollow ugc noopener' || a === 'target=_blank');
  check('F10 rich, with the allow-list: <p>, <b> and the https link (rel nofollow ugc noopener, _blank) only; no img / svg / script / style / class / on*= / javascript:', rs.found && okTags && okAttrs && rs.tags.includes('b') && rs.tags.filter((t) => t === 'a').length === 1 && !/alert/.test(rs.text), rs);
  check('F10 rich: the field name stays escaped text', rs.label === 'Note &lt;i&gt;x&lt;/i&gt;:', rs.label);
  // F14: a hostile internal note, a hostile author name and a hostile edit in the history are text.
  await p.addScriptTag({ path: R + 'entries-efb.js' });
  const notes = await p.evaluate(() => {
    document.documentElement.dir = 'ltr';
    efb_var.text = {}; // the English fallbacks of entries-efb.js (with their %1$s … placeholders)
    EfbEntries.state.current = { entry: { msg_id: 5, form_id: 1, starred: 0, entry_status: 0, edited_at: '' },
      notes: [{ note_id: 1, author: '<img src=x onerror=alert(2)>', note: '<img src=x onerror=alert(1)> call "back" & go', date_iso: '2026-11-14 10:00:00', date: 'x', can_delete: true }],
      log: [{ action: 'edit', user: '<svg onload=alert(3)>', field: '<b>Name</b>', old: '<script>alert(4)</script>', new: '</bdi><img src=y onerror=alert(5)>', meta: '<i>r</i>', date_iso: '2026-11-14 10:00:00', date: 'x' }] };
    const box = document.getElementById('resp_efb');
    box.innerHTML = efb_entries_viewer_extra_efb(5);
    const hist = box.querySelector('#efbEntVpHist');
    hist.hidden = false;
    return { imgs: box.querySelectorAll('img,svg,script,b,i:not(.bi)').length, note: (box.querySelector('.efb-ent-note-text') || {}).textContent, author: (box.querySelector('.efb-ent-note-meta bdi') || {}).textContent, hist: hist.textContent.replace(/\s+/g, ' ') };
  });
  check('F14 viewer: a hostile note, author and history are shown as text (no element from data)', notes.imgs === 0 && notes.note === '<img src=x onerror=alert(1)> call "back" & go' && notes.author === '<img src=x onerror=alert(2)>' && /<script>alert\(4\)<\/script>/.test(notes.hist), notes);
  check('no script ran', dialogs === 0, dialogs);
  check('no request left the site', external.every(u => u.startsWith('https://site.test/')), external);
  check('no page errors', errs.length === 0, errs);
  await b.close();
  console.log('\n========================================\nRESULTS: ' + (failures ? failures + ' failed' : 'all passed') + '\n========================================');
  process.exit(failures ? 1 : 0);
})();
