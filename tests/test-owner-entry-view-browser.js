/**
 * The owner's entries, in a real browser with the plugin's own files:
 *  1. Messages > Chart: an answer reads as it was typed in the legend (stored marks such as @efb@dq# are decoded), one chart
 *     for each question and nothing after the last one, also when another script added something to every array;
 *  2. the entry box and the visitor's finder at 375 px: a long question wraps inside its row, a short one keeps its line, an
 *     answer beside a long question keeps room (en and fa, 375 and 1280);
 *  3. a reply that was just sent shows the date the server formats, like every other date.
 *
 * Run: node tests/test-owner-entry-view-browser.js   (Playwright; no WordPress)
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
let chromium; try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] Playwright is not here'); process.exit(0); }
const src = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
let pass = 0, fail = 0;
const t = (n, ok, d) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + n + (ok || d === undefined ? '' : ': ' + JSON.stringify(d).slice(0, 600))); };
const list = src('includes/admin/assets/js/list_form-efb.js');
const cut = (s, name) => { const i = s.indexOf('\nfunction ' + name + '('); return s.slice(i, s.indexOf('\n}\n', i) + 3); };

async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}

(async () => {
  const b = await launch();
  try {
    let p = await b.newPage(); const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
    await p.route('**/*', (r) => r.abort());
    await p.setContent('<div id="m"></div>');
    await p.evaluate(() => {
      window.efb_var = { rtl: 0, wp_lan: 'en_US', text: { chart: 'Chart' } }; window.colors_efb = ['#111', '#222']; window.drawn = [];
      window.Chart = class { constructor(c, o) { drawn.push({ labels: o.data.labels, title: o.options.plugins.title.text, name: c.getAttribute('aria-label') }); } };
      window.efbLoadingCard = () => ''; window.state_modal_show_efb = () => {};
      window.show_modal_efb = (body, x, y, z, o) => { document.getElementById('m').innerHTML = body; o.onShown(); return true; };
      Array.prototype._indexOf = function () { return -1; };
    });
    await p.addScriptTag({ content: cut(list, 'emsFormBuilder_chart') });
    await p.evaluate(() => emsFormBuilder_chart(['Form', 'Size @efb@dq#now@efb@dq#', 'Colour'], [[], ['12@efb@dq# pipe & co', 'two@n#lines', 'it@efb@sq#s'], ['Red']], [[], [2, 1, 1], [4]]));
    await p.waitForTimeout(1300);
    const got = await p.evaluate(() => ({ drawn, boxes: document.querySelectorAll('#overpage-chart canvas').length }));
    t('1 the legend shows each answer as it was typed', got.drawn[0] && String(got.drawn[0].labels) === '12" pipe & co,two lines,it\'s', got.drawn[0]);
    t('1 the title and its name for a screen reader too', got.drawn[0] && got.drawn[0].title === 'Size "now"' && got.drawn[0].name === 'Size "now"', got.drawn[0]);
    t('1 one chart for each question, no empty box, no script error', got.drawn.length === 2 && got.boxes === 2 && !errs.length, { n: got.drawn.length, boxes: got.boxes, errs });
    await p.close();

    const css = src('includes/admin/assets/css/response-viewer-efb.css');
    for (const [dir, long, short] of [['ltr', 'Which of the books that you borrowed from the library during the last summer holidays would you like to keep for one more month?', 'Name'], ['rtl', 'کدام یک از کتاب‌هایی را که در تعطیلات تابستان گذشته از کتابخانه امانت گرفته‌اید می‌خواهید یک ماه دیگر نزد خود نگه دارید؟', 'نام']]) for (const w of [375, 1280]) {
      p = await b.newPage({ viewport: { width: w, height: 800 } });
      await p.setContent(`<html dir="${dir}"><body style="margin:8px"><style>${css.replace(/@import[^;]+;/g, '')}</style><div class="efb efb-resp-viewer${dir === 'rtl' ? ' rtl-text' : ''}"><div class="efb-msg-card"><div class="efb-msg-fields">${[[long, 'The Little Prince and the other one'], [short, 'Mina']].map(([q, a]) => `<div class="efb efb-msg-field-row"><span class="efb-msg-field-label">${q}:</span> <span class="efb-msg-field-value">${a}</span></div>`).join('')}</div></div></div></body></html>`);
      const m = await p.evaluate(() => [...document.querySelectorAll('.efb-msg-field-row')].map((r) => { const q = r.children[0].getBoundingClientRect(), a = r.children[1].getBoundingClientRect(), o = r.getBoundingClientRect(); return { in: q.left >= o.left - 1 && q.right <= o.right + 1 && r.scrollWidth <= r.clientWidth + 1, h: q.height, a: a.width }; }));
      t(`2 ${dir} ${w}: the long question stays inside its row, the answer has room`, m[0].in && m[0].a > 100, m[0]);
      t(`2 ${dir} ${w}: a short question stays on one line`, m[1].in && m[1].h < 30, m[1]);
      await p.close();
    }
    // 4: the "Password recovery" view after a wrong password: the words on both buttons are readable on their colour.
    p = await b.newPage();
    await p.setContent(`<style>${(src('public/assets/css/style-efb.css') + css).replace(/@import[^;]+;/g, '')}</style><button class="efb efb-recovery-toggle-btn mb-2">Password recovery</button><button class="efb efb-recovery-send-btn">Send</button>`);
    const low = await p.evaluate(() => {
      const rgb = (c) => c.match(/[\d.]+/g).slice(0, 3).map(Number), lum = (c) => rgb(c).map((x) => (x /= 255) <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4).reduce((s, x, i) => s + x * [0.2126, 0.7152, 0.0722][i], 0);
      return [...document.querySelectorAll('button')].map((e) => { const s = getComputedStyle(e), f = lum(s.color); return Math.min(...(s.backgroundImage.match(/rgb[^)]+\)/g) || [s.backgroundColor]).map((c) => (Math.max(f, lum(c)) + 0.05) / (Math.min(f, lum(c)) + 0.05))); });
    });
    t('4 password recovery: both buttons reach 4.5:1', low.length === 2 && low.every((r) => r >= 4.5), low);
    await p.close();
  } finally { await b.close(); }

  // 3: the two places that add the card of a reply just sent.
  const seen = [];
  const said = { classList: { add() {}, remove() {} } };
  const el = () => ({ value: '', innerHTML: '', classList: { add() {}, remove() {} }, scrollTop: 0, scrollHeight: 0, lastElementChild: null });
  const ctx = { console, navigator: { onLine: true }, document: { getElementById: (id) => (id === 'replay_state__emsFormBuilder' ? said : el()) }, localStorage: { removeItem() {} }, _efb_core_nonce_: 'n', ajax_object_efm: { user_name: 'O', user_ip: '', text: {} }, efb_var: { text: {} }, sendBack_emsFormBuilder_pub: [], jQuery: (f) => f({}),
    efb_reply_button_state_efb() {}, EfbResponseViewer: { resetReplyUploads() {}, showNewestMessage() {} }, efb_reply_sender_name_efb: () => 'O', fun_emsFormBuilder__add_a_response_to_messages: (m, by, ip, tr, date) => seen.push(date) };
  ctx.efb_response_admin_post_efb = (d, f) => f({ success: true, data: { success: true, m: 'ok', by: 'O', ...ctx.more } });
  ctx.window = ctx; vm.createContext(ctx);
  const at = list.indexOf('set_replyMessage_id_Emsfb'), from = list.lastIndexOf('\nfunction ', at);
  const name = list.slice(from).match(/^\nfunction (\w+)\(([^)]*)\)/), viewer = src('includes/admin/assets/js/response-viewer-efb.js');
  vm.runInContext(cut(list, name[1]) + cut(viewer, 'response_rMessage_id'), ctx);
  for (const more of [{ date: 'December 26, 2026 2:57 pm' }, {}]) {
    ctx.more = more; seen.length = 0;
    const args = name[2].split(',').map((x) => (/message/.test(x) ? [{ id_: 'message', value: 'Hi' }] : 5));
    said.innerHTML = ''; ctx[name[1]](...args); const own = said.innerHTML;
    ctx.response_rMessage_id({ success: true, data: { success: true, m: 'ok', ...more } }, [{ id_: 'message', value: 'Hi' }]);
    t('3 "sent" is not in the colour of an error, for the owner and the visitor', [own, said.innerHTML].every((h) => h === '<span style="color:#146c43">ok</span>'), [own, said.innerHTML]);
    t('3 ' + (more.date ? 'owner and visitor: the date as the server formats it' : 'an answer without a date: the time of this device'), seen.length === 2 && seen.every((d) => (more.date ? d === more.date : /^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(d))), seen);
  }
  const php = [src('includes/admin/class-Emsfb-admin.php'), src('includes/class-Emsfb-public.php')];
  t('3 both answers of the server carry the date', php.every((s) => /'date'\s*=>.*\\Emsfb\\Entries::display_date\(\s*wp_date\('Y-m-d H:i:s'\)\s*\)/.test(s)));
  t('3 the finder reads a stored date in the site\'s time zone, as the list of entries does', !/strtotime\( \$c->date \)/.test(php[1]) && /\$c->date = \\Emsfb\\Entries::display_date/.test(php[1]));
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
