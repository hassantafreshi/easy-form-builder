/**
 * Not a test. QA r21 T1 / T2 (decision 23 on test sites): a test run is a guest on the site, so the site must be able to
 * tell the run's own requests from the owner's and the visitors' at their start, from what the request itself carries
 * (never from process numbers, sockets, the browser's name or timing). Every request this test process sends to the
 * site carries the run's mark: the number of the process that keeps the site (EFB_E2E_KEEP_PID, set by wp-env.js
 * keepSite(); this process's own number before that):
 *   - Node's own http / https requests and fetch() to the site's address: the header X-EFB-E2E-Run;
 *   - the pages of a browser started through wp-env.js launch() or e2e-wp/lib.js launch() (markBrowser()): the cookie
 *     efb_e2e_run of the site. Not a header: Playwright would send it to every other host a page speaks to as well (a
 *     font host then refuses the page's fonts, CORS). The page's scripts and the test's own cookie checks never see it.
 * The site honours the mark only while that run keeps the site (tests/e2e-wp/mu-plugins/efb-e2e-0guard.php): the
 * helpers' switches, mocks and mail capture are there for marked requests alone, and only a marked request's changes
 * are put back as the run's. A request without the mark is the owner's or a visitor's.
 *
 * Loading this file also marks this process's helper calls (EFB_E2E_HELPER: a command line process a test started).
 */
'use strict';

const HEADER = 'X-EFB-E2E-Run';
const COOKIE = 'efb_e2e_run';
process.env.EFB_E2E_HELPER = '1';

const mark = () => String(process.env.EFB_E2E_KEEP_PID || process.pid);
const origin = (u) => { try { return new URL(String(u)).origin; } catch (e) { return ''; } };
/** The site's addresses the tests use (tests/wp-env.js url(), e2e-wp/lib.js CFG.base). */
const sites = () => [process.env.EFB_WP_URL, process.env.EFB_E2E_URL, process.env.EFB_BASE, 'http://127.0.0.1:8088'].filter(Boolean).map(origin);
const isSite = (u) => { const o = origin(u); return o !== '' && sites().includes(o); };

const siteCookies = () => [...new Set(sites())].filter(Boolean).map((url) => ({ name: COOKIE, value: mark(), url: url + '/', httpOnly: true }));

/* Point (b) of QA r21: a page of a run never speaks to a real payment or captcha provider. What a test's own route() does
 * not answer ends at a closed port of this machine and is said once per host. By a proxy script, not a route on every
 * page: a route turns the browser's cache off. A test that speaks to one on purpose names it in EFB_E2E_OUTSIDE. */
const PROVIDERS = ['stripe.com', 'paypal.com', 'paypalobjects.com', 'zarinpal.com', 'tap.company', 'mollie.com', 'payplug.com', 'tappaysdk.com', 'omise.co', 'paytabs.com', 'paymob.com', 'xendit.co',
  'hcaptcha.com', 'recaptcha.net', 'www.google.com', 'challenges.cloudflare.com', 'friendlycaptcha.com', 'friendlycaptcha.eu']
  .filter((h) => !String(process.env.EFB_E2E_OUTSIDE || '').split(',').some((o) => o.trim() !== '' && (o.trim() === h || o.trim().endsWith('.' + h))));
const providerOf = (u) => { try { const h = new URL(u).hostname; return PROVIDERS.some((p) => h === p || h.endsWith('.' + p)) ? h : ''; } catch (e) { return ''; } };
/** The launch options with the proxy script; a test that sets a proxy of its own keeps it. */
function launchOptions(options = {}) {
  const args = options.args || [];
  if (options.proxy || args.some((a) => /^--(proxy-|no-proxy)/.test(a))) return options;
  let out = 'DIRECT';
  try { out = 'PROXY ' + new URL(process.env.https_proxy || process.env.HTTPS_PROXY).host; } catch (e) { /* none */ }
  const pac = `function FindProxyForURL(u, h) { if (/(^|\\.)(${PROVIDERS.join('|').replace(/\./g, '\\.')})$/.test(h)) return 'PROXY 127.0.0.1:9'; return /^(localhost|127\\.|\\[?::1)/.test(h) ? 'DIRECT' : '${out}'; }`;
  return { ...options, args: [...args, '--proxy-pac-url=data:application/x-ns-proxy-autoconfig;base64,' + Buffer.from(pac).toString('base64')] };
}
const refused = new Set();
function sayRefused(ctx) {
  ctx.on('requestfailed', (r) => {
    const h = providerOf(r.url());
    if (!h || refused.has(h) || !/PROXY/.test((r.failure() || {}).errorText || '')) return;
    refused.add(h);
    console.log(`REFUSED: a page of this run asked ${h} and no stand-in of the test answered (route(), or EFB_E2E_OUTSIDE=${h} for a test that means the real one).`);
  });
}

/** The pages of this context carry the run's mark to the site, also after the test clears its cookies. */
async function markContext(ctx) {
  if (!ctx || ctx.efbRunMarked) return ctx;
  ctx.efbRunMarked = true;
  sayRefused(ctx);
  const clear = ctx.clearCookies.bind(ctx), list = ctx.cookies.bind(ctx);
  ctx.clearCookies = async (...a) => { await clear(...a); await ctx.addCookies(siteCookies()); };
  ctx.cookies = async (...a) => (await list(...a)).filter((c) => c.name !== COOKIE);
  await ctx.addCookies(siteCookies());
  return ctx;
}

/** Every page of this browser carries the run's mark. */
function markBrowser(browser) {
  if (!browser || browser.efbRunMarked) return browser;
  browser.efbRunMarked = true;
  const newContext = browser.newContext.bind(browser), newPage = browser.newPage.bind(browser);
  browser.newContext = async (o) => markContext(await newContext(o));
  browser.newPage = async (o) => { const p = await newPage(o); await markContext(p.context()); return p; };
  return browser;
}

function patchHttp(mod) {
  for (const fn of ['request', 'get']) {
    const orig = mod[fn];
    mod[fn] = function efbMarked(...a) {
      try {
        const first = typeof a[0] === 'string' || a[0] instanceof URL;
        const at = first ? 1 : 0;
        let o = a[at];
        const u = first ? String(a[0]) : (o && typeof o === 'object' ? `${o.protocol || (mod.globalAgent && mod.globalAgent.protocol) || 'http:'}//${o.hostname || o.host || 'localhost'}${o.port ? ':' + o.port : ''}` : '');
        if (isSite(u)) {
          if (!o || typeof o !== 'object') { a.splice(at, 0, {}); o = a[at]; } else { o = a[at] = { ...o }; }
          if (!Array.isArray(o.headers)) o.headers = { [HEADER]: mark(), ...(o.headers || {}) };
        }
      } catch (e) { /* the request goes out as it was */ }
      return orig.apply(this, a);
    };
  }
}

if (!globalThis.efbRunMarkInstalled) {
  globalThis.efbRunMarkInstalled = true;
  patchHttp(require('http'));
  patchHttp(require('https'));
  const nativeFetch = globalThis.fetch;
  if (typeof nativeFetch === 'function') {
    globalThis.fetch = function efbMarkedFetch(input, init) {
      try {
        const u = typeof input === 'string' || input instanceof URL ? String(input) : (input && input.url) || '';
        if (isSite(u)) {
          const h = new Headers((init && init.headers) || (input && typeof input === 'object' && input.headers) || {});
          if (!h.has(HEADER)) h.set(HEADER, mark());
          init = { ...(init || {}), headers: h };
        }
      } catch (e) { /* the request goes out as it was */ }
      return nativeFetch.call(this, input, init);
    };
  }
}

module.exports = { HEADER, mark, isSite, markBrowser, markContext, launchOptions };
