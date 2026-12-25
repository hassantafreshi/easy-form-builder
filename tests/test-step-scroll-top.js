/**
 * After Next / Previous (and on the way to a field with an error) the page shows the step from its first line:
 * a step taller than the window starts at its top, below a header that stays put (admin bar, sticky menu), also in a
 * popup that scrolls by itself (below its title bar); what fits is shown in the middle. A menu that becomes fixed only
 * while the page moves is measured again when the page stands still; the visitor's own scroll ends that.
 * Run: node tests/test-step-scroll-top.js   (CORE_JS = another copy of core-efb.js)
 */
'use strict';
const fs = require('fs'), path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const src = fs.readFileSync(process.env.CORE_JS || path.join(__dirname, '..', 'public/assets/js/core-efb.js'), 'utf8');
const a = src.indexOf('smoothy_scroll_postion_efb=(id'), fn = 'var ' + src.slice(a, src.indexOf('\n}\n', a) + 3);
let pass = 0, fail = 0;
const t = (n, ok, info) => { ok ? pass++ : fail++; console.log(`[${ok ? 'PASS' : 'FAIL'}] ${n}${ok ? '' : ': ' + JSON.stringify(info)}`); };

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
  const top = async ({ w = 1280, h = 900, body, css = '', head = '', wrap = (x) => x, late = 0, user = 0, from = 2200 }) => {
    const p = await (await b.newContext({ viewport: { width: w, height: h }, reducedMotion: 'reduce' })).newPage();
    await p.setContent(`<style>html,body{margin:0}${css}</style>${head}${wrap(`<div style="height:1500px">before</div><div id="f" style="height:${body}px">form</div><div style="height:2500px">after</div>`)}`);
    await p.addScriptTag({ content: fn });
    if (late) await p.evaluate((flow) => { const m = document.getElementById('late'); addEventListener('scroll', () => { m.style.position = scrollY > 100 ? 'fixed' : 'static'; m.style.top = 0; if (!flow) m.parentNode.style.height = '64px'; }); }, late === 2);
    await p.evaluate((from) => { document.documentElement.scrollTop = from; const s = document.getElementById('pop'); if (s) s.scrollTop = 2200; smoothy_scroll_postion_efb('f'); }, from);
    if (user) { await p.mouse.move(200, 300); await p.mouse.wheel(0, 300); }
    await p.waitForTimeout(late ? 1800 : 700); const r = Math.round(await p.evaluate(() => document.getElementById('f').getBoundingClientRect().top)); await p.context().close(); return r;
  };
  for (const [w, h] of [[1280, 900], [375, 812]]) {
    let y = await top({ w, h, body: 3000 }); t(`${w}: a long step starts at the top of the window`, y >= 0 && y <= 40, y);
    y = await top({ w, h, body: 400 }); t(`${w}: a short step stands in the middle`, Math.abs(y - (h - 400) / 2) < 3, y);
    y = await top({ w, h, body: 3000, head: '<div style="position:fixed;top:0;height:32px;width:100%;z-index:9">bar</div><div style="position:sticky;top:32px;height:70px;z-index:8">menu</div>' });
    t(`${w}: below the admin bar and a sticky menu`, y >= 102 && y <= 142, y);
    y = await top({ w, h, body: 3000, css: 'html{scroll-padding-top:90px}', head: '<div style="position:fixed;top:0;height:80px;width:100%;z-index:9">menu</div>' });
    t(`${w}: a theme that already leaves room for its menu: not twice`, y >= 80 && y <= 125, y);
    y = await top({ w, h, body: 3000, wrap: (x) => `<div style="position:fixed;inset:0"><div id="pop" style="height:${h - 100}px;margin-top:50px;overflow:auto">${x}</div></div>` });
    t(`${w}: in a popup that scrolls by itself`, y >= 50 && y <= 90, y);
    const pop = (x, extra = '') => `${extra}<div style="position:fixed;inset:0;z-index:50"><div id="pop" style="height:${h - 24}px;margin-top:12px;overflow:auto"><div style="position:sticky;top:0;height:48px;z-index:2;background:#fff">Title</div>${x}</div></div>`;
    y = await top({ w, h, body: 3000, wrap: (x) => pop(x) }); t(`${w}: in a popup, below its title bar that stays put`, y >= 60 && y <= 90, y);
    y = await top({ w, h, body: 3000, css: 'html{scroll-padding-top:90px}', wrap: (x) => pop(x, '<div style="position:fixed;top:0;height:140px;width:100%;z-index:9">header behind the popup</div>') });
    t(`${w}: a page header behind the popup and the theme's own room for it leave no gap in the popup`, y >= 60 && y <= 90, y);
    const lateBar = '<div><div id="late" style="height:64px;width:100%;z-index:9;background:#ccc">menu</div></div>';
    y = await top({ w, h, body: 3000, head: lateBar, late: 1, from: 0 }); t(`${w}: a menu that becomes fixed on the way: the step ends below it`, y >= 64 && y <= 110, y);
    y = await top({ w, h, body: 3000, head: lateBar, late: 2, from: 0 }); t(`${w}: the same menu also leaves the page's flow (the page jumps up)`, y >= 64 && y <= 110, y);
    y = await top({ w, h, body: 3000, head: lateBar, late: 1, from: 0, user: 1 }); t(`${w}: a visitor who scrolls on is not pulled back`, y < 0, y);
  }
  await b.close(); console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
