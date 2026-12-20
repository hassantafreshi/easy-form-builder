/**
 * QA fix, round 5: the shared admin toast (alert_message_efb, includes/admin/assets/js/new-efb.js). Round 4 gave its
 * heading and text dir="auto" so an untranslated English sentence reads left to right on an RTL screen. But dir="auto"
 * takes the direction of the first strong letter, and many translated phrases start with a Latin word: the plugin's
 * fa upgFailed "Free Plus فعال نشد. %s" (plan-gate-efb.js), "JSON حساب سرویس نامعتبر است…" (Google Sheets), the ar
 * "DISABLE_WP_CRON مُفعّل — …". Those turned LTR: the Persian / Arabic sentence read backwards, its full stop on the right.
 * Now a translated text keeps the page's direction and only its Latin runs are isolated (<bdi>); dir="auto" is left
 * only for a text with no right-to-left letter (untranslated English).
 *
 * In Chromium, with the real new-efb.js: the order on screen is read from where each word is drawn.
 * Run: node tests/test-admin-toast-direction.js   (EFB_NEW_JS=<file> runs it against another new-efb.js)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const JS = process.env.EFB_NEW_JS || path.join(__dirname, '..', 'includes/admin/assets/js/new-efb.js');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 700) : '')); }
};
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}

/** x of the first character of each needle in the toast's <p> (where it is drawn), and the <p>'s resolved direction. */
const probe = (page, needles) => page.evaluate((needles) => {
  const ps = document.querySelectorAll('#alert_container_efb .alert_item_efb p');
  const p = ps[ps.length - 1];
  // One line, so the order on screen is read without line breaks (the bidi order of the words is the same).
  p.style.whiteSpace = 'nowrap'; document.getElementById('alert_container_efb').style.maxWidth = 'none'; document.getElementById('alert_container_efb').style.width = 'auto';
  const wide = document.documentElement.scrollWidth > window.innerWidth + 1;
  const out = { dir: p.matches(':dir(rtl)') ? 'rtl' : 'ltr', text: p.textContent, x: {}, wide };
  const w = document.createTreeWalker(p, NodeFilter.SHOW_TEXT), nodes = [];
  while (w.nextNode()) nodes.push(w.currentNode);
  needles.forEach((n) => {
    for (const t of nodes) {
      const i = t.nodeValue.indexOf(n);
      if (i === -1) continue;
      const r = document.createRange(); r.setStart(t, i + n.length - 1); r.setEnd(t, i + n.length);
      out.x[n] = Math.round(r.getBoundingClientRect().left);
      break;
    }
  });
  return out;
}, needles);

(async () => {
  const browser = await launch();
  const src = fs.readFileSync(JS, 'utf8');
  const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
  page.on('pageerror', (e) => check('no page error', false, e.stack));
  const open = async (rtl, lang) => {
    // Served from an origin (new-efb.js reads localStorage, which about:blank refuses).
    const html = `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"></head><body style="font:16px sans-serif">
      <script>window.efb_var = { rtl: ${rtl ? 1 : 0}, language: '${lang}', text: { close: 'Close' } };</script><script>${src}</script></body></html>`;
    await page.unroute('http://efb.test/**');
    await page.route('http://efb.test/**', (rt) => rt.fulfill({ contentType: 'text/html; charset=utf-8', body: html }));
    await page.goto('http://efb.test/');
  };
  const show = (msg, title) => page.evaluate(([m, t]) => alert_message_efb(t || '', m, 30, 'danger'), [msg, title || '']);

  // fa_IR (RTL): the real upgFailed phrase, its %s filled with an English reason from the server.
  await open(true, 'fa-IR');
  await show('Free Plus فعال نشد. %s'.replace('%s', ''));
  let r = await probe(page, ['Free', 'فعال', 'نشد.']);
  check('fa: "Free Plus فعال نشد." reads right to left (the page\'s direction)', r.dir === 'rtl', r);
  check('fa: …"Free Plus" is at the right, before "فعال", and the full stop ends the sentence at the left', r.x.Free > r.x['فعال'] && r.x['فعال'] > r.x['نشد.'], r);
  await show('Free Plus فعال نشد. %s'.replace('%s', 'The licence server could not be reached.'));
  r = await probe(page, ['Free', 'فعال', 'The', 'reached.']);
  check('fa: with an English reason, the Persian sentence still reads right to left', r.dir === 'rtl' && r.x.Free > r.x['فعال'], r);
  check('fa: …the English reason keeps its own order, its full stop after "reached" (isolated)', r.x.The < r.x['reached.'] && r.x['reached.'] < r.x['فعال'], r);
  await show('JSON حساب سرویس نامعتبر است. مطمئن شوید فایل کلید درست دانلودشده از کنسول Google Cloud را انتخاب کرده‌اید.');
  r = await probe(page, ['JSON', 'حساب']);
  check('fa: "JSON حساب سرویس نامعتبر است…" (Google Sheets) reads right to left, "JSON" first at the right', r.dir === 'rtl' && r.x.JSON > r.x['حساب'], r);
  await show('Persian heading', 'Free Plus فعال شد');
  const h = await page.evaluate(() => { const hs = document.querySelectorAll('#alert_container_efb h6'); return hs[hs.length - 1].matches(':dir(rtl)'); });
  check('fa: a translated heading that starts with a Latin word reads right to left too', h === true);
  // Untranslated English on an RTL page (round 4: it must read left to right).
  await show('3 empty or broken rows were removed from this form. Save again to keep the change.');
  r = await probe(page, ['3', 'removed', 'change.']);
  check('fa page, an English sentence: it reads left to right, the number first and the full stop at the end', r.dir === 'ltr' && r.x['3'] < r.x.removed && r.x.removed < r.x['change.'], r);
  check('fa page: no sideways scroll at 375 px', !r.wide, r);

  // QA r9 A5 (r8 verifier C1): an untranslated English sentence with a Persian name put into it (the gateway's label
  // "زرین‌پال", a choice, a form name) is still an English sentence: it reads left to right, the name isolated. The
  // sentence decides (its words outside quotes), not the first Persian letter.
  await show('زرین‌پال accepts payments from IRR 4,999. The choice "Adult" costs IRR 3,000: a visitor who chooses only it cannot pay. Raise its price or choose another gateway.');
  r = await probe(page, ['زرین‌پال', 'accepts', 'payments', '4,999.', 'gateway.']);
  check('fa page, an English sentence that starts with a Persian name: left to right, the name first at the left, the full stops in place', r.dir === 'ltr' && r.x['زرین‌پال'] < r.x.accepts && r.x.accepts < r.x.payments && r.x.payments < r.x['4,999.'] && r.x['4,999.'] < r.x['gateway.'], r);
  const iso = await page.evaluate(() => { const ps = document.querySelectorAll('#alert_container_efb p'); return [...ps[ps.length - 1].querySelectorAll('bdi')].map((b) => b.textContent); });
  check('fa page: …the Persian name is isolated (<bdi>)', JSON.stringify(iso) === '["زرین‌پال"]', iso);
  await show('Delete the form "فرم ثبت نام کاربران جدید"?');
  r = await probe(page, ['Delete', 'form', 'جدید']);
  check('fa page: an English question about a long Persian name in quotes reads left to right', r.dir === 'ltr' && r.x.Delete < r.x.form, r);
  await show('فرم «Contact us» حذف شد.');
  r = await probe(page, ['فرم', 'حذف']);
  check('fa page: a Persian sentence quoting an English name still reads right to left', r.dir === 'rtl' && r.x['فرم'] > r.x['حذف'], r);
  // QA r10 B3: a Persian sentence with several Latin product names is still Persian: its own words (و, کلید, نادرست
  // است) are outside quotes and the Latin words hold no English sentence (no "the", "from", "is" …): the page's
  // direction. Before, the word count turned them left to right.
  await show('Stripe Checkout و PayPal Checkout آماده‌اند.');
  r = await probe(page, ['Stripe', 'Checkout', 'PayPal', 'آماده‌اند.']);
  check('fa page: "Stripe Checkout و PayPal Checkout آماده‌اند." reads right to left, the names in order, the full stop at the left end', r.dir === 'rtl' && r.x.Stripe > r.x.PayPal && r.x.PayPal > r.x['آماده‌اند.'], r);
  await show('کلید Stripe Checkout API key نادرست است.');
  r = await probe(page, ['کلید', 'Stripe', 'key', 'نادرست', 'است.']);
  check('fa page: "کلید Stripe Checkout API key نادرست است." reads right to left, "Stripe Checkout API key" whole and in its order', r.dir === 'rtl' && r.x['کلید'] > r.x.key && r.x.Stripe < r.x.key && r.x.key > r.x['نادرست'] && r.x['نادرست'] > r.x['است.'], r);
  await show('Stripe Checkout API key نادرست است.');
  r = await probe(page, ['key', 'نادرست']);
  check('fa page: "Stripe Checkout API key نادرست است." (starting with the names) reads right to left too', r.dir === 'rtl' && r.x.key > r.x['نادرست'], r);
  await show('زرین‌پال and پی‌پینگ accept payments from IRR 4,999.');
  r = await probe(page, ['زرین‌پال', 'and', 'accept', '4,999.']);
  check('fa page: an English sentence with two Persian names ("… and … accept payments from …") still reads left to right', r.dir === 'ltr' && r.x['زرین‌پال'] < r.x.and && r.x.and < r.x.accept && r.x.accept < r.x['4,999.'], r);
  // ar (RTL): real phrases of the ar pack that start with a Latin word.
  await open(true, 'ar');
  await show('Stripe Checkout و PayPal Checkout جاهزان.');
  r = await probe(page, ['Stripe', 'PayPal', 'جاهزان.']);
  check('ar page: "Stripe Checkout و PayPal Checkout جاهزان." reads right to left', r.dir === 'rtl' && r.x.Stripe > r.x.PayPal && r.x.PayPal > r.x['جاهزان.'], r);
  // QA r12 V4 (critic r11): a product name holding an English small word ("Sign in with Google", "The Events Calendar",
  // "Pay in 4 by Stripe", "Log in with PayPal") is still a name: its "in", "with", "The" made the Persian / Arabic
  // sentence around it read left to right, backwards. A small word counts only outside a run of capitalised words
  // (and numbers); an English sentence around a name still reads left to right.
  await open(true, 'fa-IR');
  await show('افزونه Sign in with Google فعال شد.');
  r = await probe(page, ['افزونه', 'Sign', 'Google', 'فعال']);
  check('r12 fa page: "افزونه Sign in with Google فعال شد." reads right to left, "Sign in with Google" whole and in its order', r.dir === 'rtl' && r.x['افزونه'] > r.x.Google && r.x.Sign < r.x.Google && r.x.Google > r.x['فعال'], r);
  await show('The Events Calendar Pro فعال شد.');
  r = await probe(page, ['The', 'Pro', 'فعال']);
  check('r12 fa page: "The Events Calendar Pro فعال شد." reads right to left, the name at the right', r.dir === 'rtl' && r.x.The < r.x.Pro && r.x.Pro > r.x['فعال'], r);
  await show('Pay in 4 by Stripe برای این فرم آماده است.');
  r = await probe(page, ['Pay', 'Stripe', 'برای', 'است.']);
  check('r12 fa page: "Pay in 4 by Stripe برای این فرم آماده است." reads right to left', r.dir === 'rtl' && r.x.Pay < r.x.Stripe && r.x.Stripe > r.x['برای'] && r.x['برای'] > r.x['است.'], r);
  await show('The key for زرین‌پال is wrong.');
  r = await probe(page, ['The', 'key', 'is', 'wrong.']);
  check('r12 fa page: an English sentence starting with "The" ("The key for … is wrong.") still reads left to right', r.dir === 'ltr' && r.x.The < r.x.key && r.x.key < r.x.is && r.x.is < r.x['wrong.'], r);
  await show('Sign in with Google failed for کاربر.');
  r = await probe(page, ['Sign', 'failed', 'for']);
  check('r12 fa page: "Sign in with Google failed for …" (an English sentence starting with a name) still reads left to right', r.dir === 'ltr' && r.x.Sign < r.x.failed && r.x.failed < r.x.for, r);
  await open(true, 'ar');
  await show('تم تفعيل Log in with PayPal.');
  r = await probe(page, ['تم', 'Log', 'PayPal.']);
  check('r12 ar page: "تم تفعيل Log in with PayPal." reads right to left, the name whole at the left', r.dir === 'rtl' && r.x['تم'] > r.x.Log && r.x.Log < r.x['PayPal.'], r);
  await show('DISABLE_WP_CRON مُفعّل — لا تعمل عمليات إعادة المحاولة في الخلفية إلا إذا قامت مهمة cron على الخادم باستدعاء wp-cron.php.');
  r = await probe(page, ['DISABLE_WP_CRON', 'مُفعّل']);
  check('ar: "DISABLE_WP_CRON مُفعّل — …" reads right to left, "DISABLE_WP_CRON" first at the right', r.dir === 'rtl' && r.x.DISABLE_WP_CRON > r.x['مُفعّل'], r);
  await show('shortcode_message مطلوب!');
  r = await probe(page, ['shortcode_message', 'مطلوب!']);
  check('ar: "shortcode_message مطلوب!" reads right to left, the "!" at the left end', r.dir === 'rtl' && r.x.shortcode_message > r.x['مطلوب!'], r);
  await show('Payment could not be saved.');
  r = await probe(page, ['Payment', 'saved.']);
  check('ar page, an English sentence: left to right', r.dir === 'ltr' && r.x.Payment < r.x['saved.'], r);

  // QA r15 V2 (r14 verifier and critic): the Entries toasts "۱ entry restored." and "۱ entry deleted permanently." kept
  // the page's direction (the stop at the line start): the Persian / Arabic digit counted as a right-to-left word, and
  // these sentences have no English small word. A digit is not a word: they read left to right like the other toasts.
  for (const [lang, one, twelve] of [['fa-IR', '۱', '۱۲'], ['ar', '١', '١٢']]) {
    await open(true, lang);
    for (const [msg, first, last] of [[one + ' entry restored.', 'entry', 'restored.'], [one + ' entry deleted permanently.', 'entry', 'permanently.'], [twelve + ' entries deleted permanently.', 'entries', 'permanently.'], [twelve + ' entries restored.', 'entries', 'restored.']]) {
      await show(msg);
      r = await probe(page, [msg.split(' ')[0], first, last]);
      check(`r15 ${lang} page: "${msg}" reads left to right, the number first and the full stop at the end`, r.dir === 'ltr' && r.x[msg.split(' ')[0]] < r.x[first] && r.x[first] < r.x[last], r);
    }
    // A translated sentence with the same digits still keeps the page's direction.
    const own = lang === 'ar' ? one + ' إدخال تمت استعادته.' : one + ' پاسخ بازیابی شد.';
    await show(own);
    r = await probe(page, [own.split(' ')[1], own.split(' ').pop()]);
    check(`r15 ${lang} page: "${own}" (translated, with the same digit) reads right to left`, r.dir === 'rtl' && r.x[own.split(' ')[1]] > r.x[own.split(' ').pop()], r);
  }

  // QA r15 V3 (r14 critic, low): the fa search toast "۱ نتیجه برای این مورد پیدا شد: "E2EWL1Y7G8"" showed its quotes as
  // E2EWL1Y7G8"": the closing mark went into the code's isolated run. Now one mark on each side of the code.
  const quotes = () => page.evaluate(() => {
    const ps = document.querySelectorAll('#alert_container_efb .alert_item_efb p'); const p = ps[ps.length - 1];
    p.style.whiteSpace = 'nowrap'; document.getElementById('alert_container_efb').style.maxWidth = 'none'; document.getElementById('alert_container_efb').style.width = 'auto';
    const w = document.createTreeWalker(p, NodeFilter.SHOW_TEXT), xs = []; let code = null;
    while (w.nextNode()) { const n = w.currentNode; for (let i = 0; i < n.nodeValue.length; i++) { const ch = n.nodeValue[i]; if (ch !== '"' && !(ch === 'E' && n.nodeValue.slice(i, i + 10) === 'E2EWL1Y7G8')) continue; const r = document.createRange(); r.setStart(n, i); r.setEnd(n, ch === '"' ? i + 1 : i + 10); const b = r.getBoundingClientRect(); if (ch === '"') xs.push(Math.round(b.left)); else code = [Math.round(b.left), Math.round(b.right)]; } }
    return { text: p.textContent, dir: p.matches(':dir(rtl)') ? 'rtl' : 'ltr', quotes: xs, code };
  });
  for (const [lang, msg] of [['fa-IR', '1 نتیجه برای این مورد پیدا شد: "E2EWL1Y7G8"'], ['ar', 'تم العثور على 1 نتيجة: "E2EWL1Y7G8"'], ['fa-IR', 'نتیجه‌ای برای "E2EWL1Y7G8" پیدا نشد.']]) {
    await open(true, lang);
    await show(msg, 'Search');
    const q = await quotes();
    check(`r15 ${lang} page: "${msg}": one quotation mark on each side of the code`, q.code && q.quotes.length === 2 && Math.min(...q.quotes) < q.code[0] && Math.max(...q.quotes) >= q.code[1] - 1 && q.dir === 'rtl', q);
  }
  await open(false, 'en');
  await show('Found 1 result for: "E2EWL1Y7G8"', 'Search Results');
  const qe = await quotes();
  check('r15 en page: "Found 1 result for: "E2EWL1Y7G8"" keeps its quotes around the code', qe.code && qe.quotes.length === 2 && Math.min(...qe.quotes) < qe.code[0] && Math.max(...qe.quotes) >= qe.code[1] - 1, qe);

  // en (LTR): unchanged.
  await open(false, 'en');
  await show('Free Plus could not be activated. The licence server could not be reached.');
  r = await probe(page, ['Free', 'reached.']);
  check('en: an English sentence reads left to right', r.dir === 'ltr' && r.x.Free < r.x['reached.'], r);
  // A bracketed Latin part keeps its brackets in place (the ar/fa "… (HTTP 429)." phrases).
  await open(true, 'fa-IR');
  await show('Human Shield یا سرور شما درخواست‌های این نشانی اینترنتی را محدود کرد (HTTP 429).');
  r = await probe(page, ['کرد', '(', 'HTTP', '429', ')']);
  check('fa: "… محدود کرد (HTTP 429)." keeps "(HTTP 429)" whole (left to right), at the left of "کرد"', r.dir === 'rtl' && r.x['('] < r.x.HTTP && r.x.HTTP < r.x['429'] && r.x['429'] < r.x[')'] && r.x[')'] < r.x['کرد'], r);
  // A Latin name with a bracketed Latin part (fa shieldSilentCaptchaDesc) stays one left-to-right piece, at the right.
  await show('silentCAPTCHA (Shield Security) را برای محافظت در برابر هرزنامه و ربات‌ها فعال کنید.');
  r = await probe(page, ['silentCAPTCHA', '(', 'Shield', 'Security', ')', 'را']);
  check('fa: "silentCAPTCHA (Shield Security) را …" keeps "silentCAPTCHA (Shield Security)" in its order, at the right of "را"', r.dir === 'rtl' && r.x.silentCAPTCHA < r.x['('] && r.x['('] < r.x.Shield && r.x.Shield < r.x.Security && r.x.Security < r.x[')'] && r.x['را'] < r.x.silentCAPTCHA, r);
  // A bracket opened by the Persian text is not taken into the Latin run (it would show on the wrong side).
  await show('(برای نمونه Settings) را باز کنید.');
  const br = await page.evaluate(() => { const ps = document.querySelectorAll('#alert_container_efb p'); return [...ps[ps.length - 1].querySelectorAll('bdi')].map((b) => b.textContent); });
  check('fa: "(برای نمونه Settings) …": only "Settings" is isolated, the brackets stay with the Persian text', JSON.stringify(br) === '["Settings"]', br);
  // Markup in a message is kept (a link, bold text).
  await open(true, 'fa-IR');
  await show('برای جزئیات <a href="#x">Settings</a> را باز کنید.');
  const a = await page.evaluate(() => { const ps = document.querySelectorAll('#alert_container_efb p'); const p = ps[ps.length - 1]; const l = p.querySelector('a'); return { link: !!l && l.getAttribute('href') === '#x' && l.textContent === 'Settings', rtl: p.matches(':dir(rtl)') }; });
  check('fa: a link inside the message is kept, and the sentence reads right to left', a.link && a.rtl, a);

  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
