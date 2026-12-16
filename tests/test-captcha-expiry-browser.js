/**
 * QA round 6 (G2-1): what the CAPTCHA box says and does when its check expires, by widget kind, in a real browser
 * with the shipped captcha-efb.js and fake adapters (tests/captcha-browser-lib.js).
 *
 *  - a box the visitor ticks: "The check expired. Please complete it again." (captchaExpired), politely; the widget is
 *    left to the visitor;
 *  - a widget that runs by itself (config auto, e.g. a managed widget): no "tick" wording; it is reset and runs again,
 *    the box says captchaLoading until it is solved, then the message goes;
 *  - an invisible / run-on-send widget: reset, no message (the next Send gets a new token by itself);
 *  - Send pressed while a self-running widget has no token: EFBCaptcha.wait() shows captchaLoading and the send goes on
 *    by itself, once, when the widget answers; a failure stops the wait and says so; focus never moves;
 *  - core-efb.js uses wait() before the "tick the box" sentence, and that sentence stays for a box to tick.
 *
 * Run: node tests/test-captcha-expiry-browser.js   (EFB_CHROMIUM=/path/to/chrome)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./captcha-browser-lib');
const { t } = L;
const CORE = fs.readFileSync(path.join(__dirname, '..', 'public/assets/js/core-efb.js'), 'utf8');

(async () => {
  const browser = await L.launch();
  for (const dir of ['ltr', 'rtl']) {
    const p = await L.open(browser, dir);
    await p.focus('#name');
    await p.evaluate(() => { log.length = 0; cbs.fakebox1.solved('TOKEN-BOX-1'); cbs.fakebox1.expired(); });
    let s = await p.state('b1');
    t(dir + ': a box to tick: expiry asks to complete the check again (captchaExpired), politely', [s.text, s.role], ['The check expired. Please complete it again.', 'status']);
    t(dir + ': a box to tick: the widget is left to the visitor (no reset, no execute)', await p.evaluate(() => log.slice()), []);

    await p.evaluate(() => { log.length = 0; cbs.fakeauto2.solved('TOKEN-AUTO-2'); cbs.fakeauto2.expired(); });
    s = await p.state('b2');
    t(dir + ': a self-running widget: no "tick" wording, "Loading the security check…" while it runs again', [s.text, s.role, /tick/i.test(s.text)], ['Loading the security check…', 'status', false]);
    t(dir + ': a self-running widget: reset, and it runs again on its own', await p.evaluate(() => log.slice()), ['reset fakeauto2']);
    await p.screenshot({ path: L.shot('g2-1-expired-' + dir + '.png') });
    await p.evaluate(() => cbs.fakeauto2.solved('TOKEN-AUTO-2b'));
    t(dir + ': solved again: the message goes', (await p.state('b2')).text, '');

    await p.evaluate(() => { log.length = 0; cbs.fakeinv3.solved('TOKEN-INV-3'); cbs.fakeinv3.expired(); });
    t(dir + ': an invisible / run-on-send widget: reset quietly, no message', [(await p.state('b3')).text, await p.evaluate(() => log.slice())], ['', ['reset fakeinv3']]);
    t(dir + ': focus stays where the visitor is', await p.evaluate(() => document.activeElement.id), 'name');

    t(dir + ': wait() is refused for a box the visitor ticks', await p.evaluate(() => (EFBCaptcha.wait || (() => "missing"))(1, () => {})), false);
    const W = '(EFBCaptcha.wait || (() => "missing"))';
    await p.evaluate((W) => { log.length = 0; window.sent = 0; window.waitOk = eval(W)(4, () => { window.sent++; }); }, W);
    s = await p.state('b4');
    t(dir + ': wait() while the widget still runs: the send waits, "Loading the security check…" politely, the widget is not restarted', [await p.evaluate(() => window.waitOk), s.text, s.role, await p.evaluate(() => log.slice())], [true, 'Loading the security check…', 'status', []]);
    await p.evaluate(() => cbs.fakeauto4.solved('TOKEN-AUTO-4'));
    await p.waitForTimeout(50);
    t(dir + ': solved: the send goes on by itself, once, and the message goes', [await p.evaluate(() => window.sent), (await p.state('b4')).text], [1, '']);
    await p.evaluate(() => cbs.fakeauto4.solved('TOKEN-AUTO-4b'));
    await p.waitForTimeout(50);
    t(dir + ': a later solve does not send again', await p.evaluate(() => window.sent), 1);
    await p.evaluate((W) => { window.sent = 0; eval(W)(4, () => { window.sent++; }); cbs.fakeauto4.error(); }, W);
    await p.waitForTimeout(50);
    s = await p.state('b4');
    t(dir + ': the widget fails while the send waits: no send, the failure as an alert', [await p.evaluate(() => window.sent), s.text, s.role], [0, 'The security check could not be completed. Please try again.', 'alert']);
    await p.screenshot({ path: L.shot('g2-1-failed-' + dir + '.png') });
    await p.evaluate(() => cbs.fakeauto4.solved('TOKEN-AUTO-4c'));
    await p.waitForTimeout(50);
    t(dir + ': …and a later solve does not send by itself', await p.evaluate(() => window.sent), 0);
    await p.evaluate((W) => { log.length = 0; cbs.fakeauto4.error(); window.sent = 0; window.waitOk = eval(W)(4, () => { window.sent++; }); }, W);
    t(dir + ': Send again after a failure: the widget is reset and runs again, the send waits for it', [await p.evaluate(() => window.waitOk), (await p.state('b4')).text, await p.evaluate(() => log.slice())], [true, 'Loading the security check…', ['reset fakeauto4']]);
    await p.evaluate(() => cbs.fakeauto4.solved('TOKEN-AUTO-4d'));
    await p.waitForTimeout(50);
    t(dir + ': …and goes on when it answers', await p.evaluate(() => window.sent), 1);
    t(dir + ': focus still where the visitor is', await p.evaluate(() => document.activeElement.id), 'name');
    t(dir + ': no page errors', p.errors, []);
    await p.close();
  }
  await browser.close();

  const i = CORE.indexOf("'validation:captcha-missing'");
  const tail = i > 0 ? CORE.slice(i, i + 2500) : '';
  t('core-efb.js: Send without a token asks EFBCaptcha.wait() first (the send goes on when the widget answers)', /EFBCaptcha\.wait\(form_id,/.test(tail) && tail.indexOf('EFBCaptcha.wait(') < tail.indexOf('checkedBoxIANotRobot'), true);
  t('core-efb.js: …and not when the service did not load (that sentence stays)', /!efb_captcha_noload_efb\(cpBox\)[^\n]*EFBCaptcha\.wait\(/.test(tail), true);
  L.done();
})().catch((e) => { console.error(e); process.exit(1); });
