/**
 * QA round 6 (G2-2): a CAPTCHA box message has a kind, in a real browser, with the shipped captcha-efb.js, the shipped
 * style-efb.css and the live region of includes/class-Emsfb-captcha.php's box_html() (tests/captcha-browser-lib.js).
 *
 *  - "ok" (Security check complete.) is green text with a check mark and a polite status (role=status);
 *  - "error" (the default) is red text with a warning mark and an alert (role=alert, assertive);
 *  - "info" is neutral, polite, without a mark;
 *  - both colours reach 4.5:1 on white and the marks are glyphs, so the meaning never rests on colour alone;
 *  - the same in a left-to-right and a right-to-left page;
 *  - verify-efb.js says "Security check complete." as "ok", and its own copy of the box has a polite region.
 *
 * Run: node tests/test-captcha-message-browser.js   (EFB_CHROMIUM=/path/to/chrome, EFB_SHOTS=<folder> for screenshots)
 */
'use strict';
const L = require('./captcha-browser-lib');
const { t } = L;
const rgb = (s) => (s.match(/\d+/g) || []).slice(0, 3).map(Number);

t('box_html() has a live region for the message', L.msgTag !== '', true);
t('box_html(): the empty region is a polite status, not a red alert', [/role="status"/.test(L.msgTag), /aria-live="polite"/.test(L.msgTag), /text-danger/.test(L.msgTag)], [true, true, false]);

(async () => {
  const browser = await L.launch();
  for (const dir of ['ltr', 'rtl']) {
    const p = await L.open(browser, dir);
    t(dir + ': the empty live region is polite and hidden', await p.state('b1').then((s) => [s.role, s.live, s.shown]), ['status', 'polite', false]);

    await p.say('b1', 'Security check complete.', 'ok');
    let s = await p.state('b1');
    t(dir + ': "ok" is a polite status', [s.role, s.live, s.text], ['status', 'polite', 'Security check complete.']);
    const g = rgb(s.color);
    t(dir + ': "ok" is green at 4.5:1 or more on white', [g[1] > g[0] && g[1] > g[2], L.contrast(s.color, 'rgb(255,255,255)') >= 4.5], [true, true]);
    t(dir + ': "ok" carries a check mark, not colour alone, and the mark can be seen (3:1 within, on white)', [/\u2713/.test(s.mark), L.contrast(s.markFg, s.markBg) >= 3, L.contrast(s.markBg, 'rgb(255,255,255)') >= 3], [true, true, true]);
    t(dir + ': the message starts at the page start', s.align === 'start' || s.align === (dir === 'rtl' ? 'right' : 'left'), true);
    await p.screenshot({ path: L.shot('g2-2-ok-' + dir + '.png') });
    const okColor = s.color;

    await p.say('b1', 'The security check could not be completed. Please try again.');
    s = await p.state('b1');
    t(dir + ': a message without a kind is an error: role=alert, assertive', [s.role, s.live], ['alert', 'assertive']);
    const r = rgb(s.color);
    t(dir + ': "error" is red at 4.5:1 or more on white, with a warning mark', [r[0] > r[1] && r[0] > r[2], L.contrast(s.color, 'rgb(255,255,255)') >= 4.5, /!/.test(s.mark), L.contrast(s.markFg, s.markBg) >= 3], [true, true, true, true]);
    t(dir + ': "ok" and "error" do not look the same', okColor !== s.color, true);
    await p.screenshot({ path: L.shot('g2-2-error-' + dir + '.png') });

    await p.say('b1', 'Loading the security check…', 'info');
    s = await p.state('b1');
    t(dir + ': "info" is polite and has no mark', [s.role, s.live, s.mark === 'none' || s.mark === 'normal'], ['status', 'polite', true]);
    await p.say('b1', '');
    t(dir + ': an empty message hides the region again', (await p.state('b1')).shown, false);
    t(dir + ': no page errors', p.errors, []);
    await p.close();
  }
  await browser.close();

  t('verify-efb.js: "Security check complete." is given the kind ok', /cap\.message\(el, T\('vrfCaptchaDone', 'Security check complete\.'\), 'ok'\)/.test(L.VERIFY), true);
  t('verify-efb.js: its inline box has a polite live region, not a red alert', /m\.className = 'efb efb-captcha-msg'; m\.setAttribute\('role', 'status'\); m\.setAttribute\('aria-live', 'polite'\);/.test(L.VERIFY), true);
  L.done();
})().catch((e) => { console.error(e); process.exit(1); });
