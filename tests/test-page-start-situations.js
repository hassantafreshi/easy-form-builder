/**
 * A form starts, takes the answers and is sent (real renderer, the shipped scripts) when
 *  1 the browser blocks all site data (localStorage and sessionStorage throw), or an app has none (null);
 *  2 a speed plugin joins new-efb.js, the viewer and core-efb.js to one file;
 *  3 another script puts the form into the page after load (a pop-up made from a template); opened a second time it is
 *    empty, and the answers of the copy before are not sent;
 *  4 the scripts never come: 8 seconds after the first tap a sentence with a link to refresh stands above the form.
 *
 * Run: node tests/test-page-start-situations.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const src = (f) => fs.readFileSync(path.join(L.ROOT, f), 'utf8');
const FORM = { 66: { row0: {}, fields: [{ id_: 'nm', type: 'text', name: 'Name', required: 1 }, { id_: 'em', type: 'email', name: 'Mail' }] } };
(async () => {
  const b = await L.launch();
  const run = async (name, change, f, extra) => {
    const sent = [], o = Object.assign({ submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T' } }; } }, extra);
    o.route = (rt, u) => {
      if (u.pathname === '/form') { rt.fulfill({ status: 200, contentType: 'text/html', body: change(L.pageHtml(FORM, o)) }); return true; }
      if (u.pathname === '/joined.js') { rt.fulfill({ status: 200, contentType: 'application/javascript', body: ['includes/admin/assets/js/new-efb.js', 'includes/admin/assets/js/response-viewer-efb.js', 'public/assets/js/core-efb.js'].map(src).join('\n;\n') }); return true; }
      return false;
    };
    let x;
    try { x = await L.open(b, FORM, o); x.page.setDefaultTimeout(4000); await x.page.waitForTimeout(900); await f(x.page, sent, name); check(`${name}: no script error`, x.page.errors.length === 0, x.page.errors); } catch (e) { check(`${name}: runs`, false, e.message.slice(0, 200)); } finally { if (x) await x.ctx.close(); }
  };
  const answer = async (p, sent, name, who = 'Ann') => { await p.fill('#nm_', who); await p.press('#nm_', 'Tab'); await p.waitForTimeout(200); await p.click('#btn_send_efb'); await p.waitForTimeout(1000); check(`${name}: sent with the answer`, sent.length === 1 && sent[0].includes(who), sent); };
  const head = (js) => (h) => h.replace('<script>var ajax_object_efm', `<script>${js}</script><script>var ajax_object_efm`);
  await run('site data blocked', head("for (const n of ['localStorage', 'sessionStorage']) Object.defineProperty(window, n, { configurable: true, get() { throw new DOMException('Access is denied', 'SecurityError'); } });"), async (p, s, n) => {
    const r = await p.evaluate(() => { localStorage.setItem('k', 5); const a = [localStorage.getItem('k'), localStorage.hasOwnProperty('k'), localStorage.getItem('toString'), sessionStorage.getItem('k')]; localStorage.removeItem('k'); a.push(localStorage.getItem('k')); return a; });
    check(`${n}: the stand-in answers like the real one`, JSON.stringify(r) === JSON.stringify(['5', true, null, null, null]), r); await answer(p, s, n);
  });
  await run('no storage (null)', head("for (const n of ['localStorage', 'sessionStorage']) Object.defineProperty(window, n, { configurable: true, value: null });"), answer);
  await run('storage there', (h) => h, async (p, s, n) => { check(`${n}: untouched`, await p.evaluate(() => localStorage instanceof Storage && sessionStorage instanceof Storage)); await answer(p, s, n); });
  await run('scripts joined', (h) => h.replace(/<script src="\/f\/(new|response-viewer)-efb\.js"><\/script>/g, '').replace('/f/core-efb.js', '/joined.js'), answer);
  const late = (h) => h.replace(/<main>([\s\S]*?)<\/main>/, (m, x) => `<main><div id="box"></div><template id="tpl">${x.replace('class="efb row pb-3', 'class="efb-waiting-66 efb row pb-3')}</template></main><script>function show(){var b=document.getElementById('box');b.innerHTML='';b.appendChild(document.getElementById('tpl').content.cloneNode(true));}addEventListener('load',function(){setTimeout(show,1500);});</script>`);
  await run('put into the page later', late, async (p, s, n) => { check(`${n}: the loading screen is gone`, await p.evaluate(() => !document.querySelector('.efb-waiting-66') && !!document.querySelector('#body_efb_66'))); await answer(p, s, n); });
  await run('opened a second time', late, async (p, s, n) => { await p.fill('#em_', 'old@example.com'); await p.press('#em_', 'Tab'); await p.waitForTimeout(200); await p.evaluate(() => show()); await p.waitForTimeout(800); await answer(p, s, n, 'Bea'); check(`${n}: nothing of the copy before`, !/old@example/.test(s[0] || ''), s); });
  // 4: the attribute as PHP prints it, on a page without the scripts.
  const js = (src('includes/class-Emsfb-public.php').match(/function form_wait_attr_efb[\s\S]*?\$js = "(.*?)";/) || [])[1] || '';
  const p = await b.newPage(); const errs = []; p.on('pageerror', (e) => errs.push(e.message));
  await p.setContent(`<body><div id="f" class="body_efb efb-waiting-66" style="height:200px" data-wait="Please &lt;b&gt; refresh" onpointerdown="${js.replace(/"/g, '&quot;')}">x</div></body>`);
  await p.waitForTimeout(400); await p.click('#f'); await p.click('#f'); await p.waitForTimeout(7000);
  check('no scripts: nothing said too early', await p.locator('.efb-wait-note').count() === 0);
  await p.waitForTimeout(1800);
  const said = await p.evaluate(() => [...document.querySelectorAll('.efb-wait-note')].map((n) => [n.innerText.trim(), n.getAttribute('role'), n.querySelectorAll('a[href]').length, n.nextElementSibling.id]));
  check('no scripts: one sentence with a link above the form, as text', JSON.stringify(said) === JSON.stringify([['Please <b> refresh', 'alert', 1, 'f']]) && !errs.length, [said, errs]);
  await b.close(); done();
})();
