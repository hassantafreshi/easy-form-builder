/**
 * A page opened as example.com while the site's address is www.example.com (or the other way round), without a redirect:
 * the addresses the page asks (REST, admin-ajax, the phone field's module, the country lists) follow the page, so the
 * browser does not refuse them. Every other host, and every other text, stays as it is.
 *
 * Run: node tests/test-page-own-host.js   (no WordPress, no browser)
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const src = fs.readFileSync(path.join(__dirname, '../public/assets/js/core-efb.js'), 'utf8');
const i = src.indexOf('function efb_own_host_efb()'), fn = i < 0 ? 'function efb_own_host_efb() {}' : src.slice(i, src.indexOf('\n}\n', i) + 2);
let pass = 0, fail = 0;
const t = (n, a, b) => { const ok = JSON.stringify(a) === JSON.stringify(b); ok ? pass++ : fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + n + (ok ? '' : ': ' + JSON.stringify(a))); };
const run = (page, site) => {
  const u = new URL(page), images = { utilsJs: site + '/p/utils-efb.js', plugin_url: site + '/p', logo: site + '/logo.svg' };
  const w = { efb_var: { rest_url: site + '/wp-json/', ajax_url: site + '/wp-admin/admin-ajax.php', zone_area: 'https://cdn.example.net/geo/', url: site + '/page/', text: { a: site + '/' }, images }, efb_request_health: { rest_url: site + '/wp-json/Emsfb/v1/', url: site + '/wp-admin/admin-ajax.php' }, efb_pay_vars: { rest: site + '/?rest_route=/Emsfb/' }, EFBHumanShield: Object.freeze({ restUrl: site + '/wp-json/' }) };
  w.ajax_object_efm = w.efb_var;
  const c = vm.createContext({ window: w, location: { host: u.host, origin: u.origin } }); vm.runInContext(fn + ';efb_own_host_efb();efb_own_host_efb();', c);
  return [w.efb_var.rest_url, w.efb_var.ajax_url, images.utilsJs, w.efb_request_health.url, w.efb_pay_vars.rest, w.efb_var.zone_area, w.efb_var.url, w.efb_var.text.a, images.logo];
};
const list = (own, site) => [own + '/wp-json/', own + '/wp-admin/admin-ajax.php', own + '/p/utils-efb.js', own + '/wp-admin/admin-ajax.php', own + '/?rest_route=/Emsfb/', 'https://cdn.example.net/geo/', site + '/page/', site + '/', site + '/logo.svg'];
for (const [page, site, own] of [
  ['https://example.com/x', 'https://www.example.com', 'https://example.com'], ['https://www.example.com/x', 'https://example.com', 'https://www.example.com'],
  ['http://example.com:8080/x', 'http://www.example.com:8080', 'http://example.com:8080'], ['https://example.com/x', 'http://www.example.com', 'https://example.com'],
  ['https://example.com/x', 'https://example.com', 'https://example.com'], ['https://shop.example.com/x', 'https://example.com', 'https://example.com'],
  ['https://example.com/x', 'https://www.example.org', 'https://www.example.org'], ['https://example.com/x', 'https://www.example.com.evil.test', 'https://www.example.com.evil.test'],
  ['http://example.com:8080/x', 'http://www.example.com', 'http://www.example.com'],
]) t(`page ${page}, site ${site}`, run(page, site), list(own, site));
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
