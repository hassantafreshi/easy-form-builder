/**
 * F19 phase 2: a picture behind a step, as a visitor sees it. The stylesheet is the real PHP output
 * (efb_step_bg_form_css_efb, includes/step-bg-functions-efb.php) with the plugin's style-efb.css and
 * bootstrap.min-efb.css, on the public fieldset markup.
 *
 * Checks: the visible step shows the overlay over the "large" picture at its focus point; a later
 * (hidden) step's picture is not downloaded until the step is shown; "keep still" only on a desktop
 * with a mouse, never on a phone; phones get the smaller picture; "Overlay color only" on phones
 * drops the picture; the automatic text colour is readable on the overlay over black and over white;
 * a hostile address paints nothing and reaches no request; print and forced colours hide the layer.
 *
 * Run: node tests/test-step-bg-image-browser.js
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail) : '')); }
};
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const IMG = 'http://site.test/wp-content/uploads/';
const rows = [
  { type: 'form', steps: 3 },
  { type: 'step', id_: '1', step: 1, step_bg_type: 'image', step_bg_image: IMG + 'one-1024x683.jpg', step_bg_image_m: IMG + 'one-768x512.jpg', step_bg_focal: '30 70', step_bg_overlay: '#000000', step_bg_overlay_op: '60', step_bg_text: 'auto', step_bg_fixed: '1' },
  { type: 'step', id_: '2', step: 2, step_bg_type: 'image', step_bg_image: IMG + 'two-1024x683.webp', step_bg_size: 'contain', step_bg_overlay: '#ffffff', step_bg_overlay_op: '85', step_bg_text: 'auto', mobile_step_bg: 'solid' },
  { type: 'step', id_: '3', step: 3, step_bg_type: 'image', step_bg_image: 'http://site.test/x.png");}fieldset{display:none' },
];
const css = execFileSync('php', ['-r', `
  define('ABSPATH', '/');
  function efb_plan_at_least_efb($p) { return true; }
  require '${path.join(ROOT, 'includes', 'step-bg-functions-efb.php').replace(/\\/g, '/')}';
  echo efb_step_bg_form_css_efb(json_decode(json_encode(json_decode(stream_get_contents(STDIN), true))), 21, true);
`], { input: JSON.stringify(rows) }).toString('utf8');

const field = (id) => `<div class="efb col-md-12 row my-1 mx-0 efbField" id="${id}"><label for="${id}_" class="efb col-12 col-form-label text-labelEfb" id="${id}_labG"><span id="${id}_lab" class="efb">Label</span></label>
  <div class="efb col-12 px-0" id="${id}-f"><input type="text" class="efb form-control h-d-efb" id="${id}_"></div></div>`;
const html = `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="http://site.test/bootstrap.css"><link rel="stylesheet" href="http://site.test/style.css">
<style>.efb.d-none{display:none!important;}${css}</style></head><body style="background:#fff"><div id="body_efb_21" class="efb row body_efb card" data-formid="21"><form class="efb" data-formid="21"><div class="efb view-efb">`
  + [1, 2, 3].map((n) => `<fieldset data-step="step-${n}-efb" id="step-${n}-efb" class="efb my-2 steps-efb row ${n > 1 ? 'd-none ' : ''}fieldset" data-formid="21">${field('g' + n)}</fieldset>`).join('')
  + '</div></form></div><div style="height:2000px"></div></body></html>';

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
  check('PHP: CSS for steps 1 and 2; the hostile address of step 3 paints nothing', /step-1-efb/.test(css) && /step-2-efb/.test(css) && !/step-3-efb/.test(css) && !/x\.png|fieldset\{display/.test(css), css.slice(0, 200));
  const browser = await launch();
  const errors = [];
  const open = async (opts) => {
    const ctx = await browser.newContext(opts);
    const page = await ctx.newPage();
    page.imgs = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await page.route('**/*', (r) => {
      const u = r.request().url();
      if (u.endsWith('/bootstrap.css')) return r.fulfill({ status: 200, contentType: 'text/css', body: fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/bootstrap.min-efb.css')) });
      if (u.endsWith('/style.css')) return r.fulfill({ status: 200, contentType: 'text/css', body: fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/style-efb.css')) });
      if (u.endsWith('/page')) return r.fulfill({ status: 200, contentType: 'text/html', body: html });
      if (/\.(jpg|webp|png)$/.test(u)) { page.imgs.push(u.replace(IMG, '')); return r.fulfill({ status: 200, contentType: 'image/png', body: PNG }); }
      return r.fulfill({ status: 404, body: '' });
    });
    await page.goto('http://site.test/page');
    await page.waitForTimeout(400);
    return page;
  };
  const probe = (page, n) => page.evaluate((n) => {
    const f = document.getElementById('step-' + n + '-efb');
    const b = getComputedStyle(f, '::before');
    return { img: b.backgroundImage, size: b.backgroundSize, pos: b.backgroundPosition, att: b.backgroundAttachment, bg: b.backgroundColor, display: b.display, lab: getComputedStyle(f.querySelector('.col-form-label')).color };
  }, n);
  const show = (page, n) => page.evaluate((n) => { document.querySelectorAll('fieldset.steps-efb').forEach((f) => f.classList.add('d-none')); document.getElementById('step-' + n + '-efb').classList.remove('d-none'); }, n);

  /* desktop with a mouse */
  let page = await open({ viewport: { width: 1200, height: 900 } });
  let p1 = await probe(page, 1);
  check('step 1: the overlay over the large picture', /^linear-gradient\(rgba\(0, 0, 0, 0\.6\), rgba\(0, 0, 0, 0\.6\)\), url\("http:\/\/site\.test\/wp-content\/uploads\/one-1024x683\.jpg"\)$/.test(p1.img), p1.img);
  check('step 1: cover, at the focus point 30% 70%', p1.size === 'auto, cover' && p1.pos === '50% 50%, 30% 70%', p1);
  check('step 1: "keep still" on a desktop with a mouse', p1.att === 'scroll, fixed', p1.att);
  check('step 1: automatic text is white on the dark overlay', p1.lab === 'rgb(255, 255, 255)', p1.lab);
  check('only the visible step\'s picture is downloaded', JSON.stringify(page.imgs) === JSON.stringify(['one-1024x683.jpg']), page.imgs);
  await show(page, 2);
  await page.waitForTimeout(400);
  const p2 = await probe(page, 2);
  check('step 2 shown: its picture is downloaded now', page.imgs.includes('two-1024x683.webp'), page.imgs);
  check('step 2: contain, light overlay, dark automatic text', p2.size === 'auto, contain' && /rgba\(255, 255, 255, 0\.85\)/.test(p2.img) && p2.lab === 'rgb(17, 24, 39)', p2);
  check('no request for the hostile address', !page.imgs.some((u) => /x\.png/.test(u)), page.imgs);
  await page.emulateMedia({ forcedColors: 'active' });
  check('forced colours: the layer is hidden', (await probe(page, 2)).display === 'none');
  await page.emulateMedia({ forcedColors: 'none', media: 'print' });
  check('print: the layer is hidden', (await probe(page, 2)).display === 'none');
  await page.context().close();

  /* a phone */
  page = await open({ viewport: { width: 375, height: 800 }, hasTouch: true, isMobile: true });
  p1 = await probe(page, 1);
  check('phone: the smaller picture, never "keep still"', /one-768x512\.jpg/.test(p1.img) && !/1024x683/.test(p1.img) && p1.att === 'scroll, scroll', p1);
  check('phone: only the small picture is downloaded', JSON.stringify(page.imgs) === JSON.stringify(['one-768x512.jpg']), page.imgs);
  await show(page, 2);
  await page.waitForTimeout(300);
  const m2 = await probe(page, 2);
  check('phone, "Overlay color only": no picture, the overlay colour', m2.img === 'none' && m2.bg === 'rgba(255, 255, 255, 0.85)' && !page.imgs.some((u) => /two-/.test(u)), { m2, imgs: page.imgs });
  await page.context().close();

  check('no page errors', errors.length === 0, errors);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
