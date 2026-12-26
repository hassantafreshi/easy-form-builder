#!/usr/bin/env node
/*
 * The phrases a form's page carries (ajax_object_efm.text): Page_Data::lean() leaves out those no script of the page
 * reads. Every script a visitor's page may load, of the plugin and of the add-ons that are there, is read here:
 *  1. a phrase of a group (GROUPS) is named by no other script than the group's own;
 *  2. a phrase of the server (SERVER) is named by no script;
 *  3. no script builds the name of such a phrase from pieces ('cal_err_' + code) outside its group;
 *  4. the lists name phrases that exist.
 *
 * Run: node tests/test-page-phrases.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const ROOT = path.join(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let passed = 0, failed = 0;
const t = (name, ok, info) => { ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : ': ' + JSON.stringify(info).slice(0, 900))); };
const php = read('includes/class-Emsfb-page-data.php'), pub = read('includes/class-Emsfb-public.php');
const groups = [...php.matchAll(/^\t\t'(\S+)'\s*=> '(.+)',$/gm)].map((m) => [m[1], new RegExp('^(?:' + m[2] + ')$')]);
const server = new RegExp('^(?:' + (/const SERVER = '([^']+)'/.exec(php) || [])[1] + ')$');
const keys = [...new Set([...pub.slice(pub.indexOf('$this->text_ = ["addrInvalidX"'), pub.indexOf("'a11yStay'];")).matchAll(/["'](\w+)["']/g)].map((m) => m[1]))];
t('the lists and the phrases are found', groups.length > 8 && keys.length > 400, [groups.length, keys.length]);
const OWN = { 'efb-recorder-js': /recorder-efb/, 'efb-cal-ui': /efb-cal/, 'efb-verify-js': /verify-efb/, 'efb-field-rules-js': /field-rules-efb/, 'efb-layout-js': /layout-efb/, 'efb-rich-text-js': /rich-text-efb/, 'efb-masks-js': /masks-efb/, 'efb-choices-js': /choices-efb/, 'efb-repeater-js': /repeater-efb/, 'efb-upload-js': /upload-efb/, 'efb-response-viewer-js': /response-viewer-efb/ };
const files = [];
const walk = (dir) => { for (const e of fs.existsSync(path.join(ROOT, dir)) ? fs.readdirSync(path.join(ROOT, dir)) : []) { const f = dir + '/' + e; if (fs.statSync(path.join(ROOT, f)).isDirectory()) { if (!/node_modules|stripe-php|composer/.test(e)) walk(f); } else if (/\.js$/.test(e) && !/\.min[.-]/.test(e) && !/builder|admin(?!-efb\/)|^(sms|telegram|googlesheet|autofill)-efb|autofill-(page|api)-efb|-payment-efb/.test(e) && !/\/assets\/admin\//.test(f)) files.push(f); } };
walk('public/assets/js'); if (fs.existsSync(path.join(ROOT, 'vendor'))) walk('vendor');
for (const f of ['new-efb', 'pro_els-efb', 'response-viewer-efb', 'steps-progress-runtime-efb']) files.push(`includes/admin/assets/js/${f}.js`);
const code = files.map((f) => { const s = read(f); return { f, names: new Set(s.match(/[A-Za-z_]\w*/g)), parts: [...new Set([...s.matchAll(/['"`]([A-Za-z]\w{2,})(?:['"]\s*\+|\$\{)/g)].map((m) => m[1]))] }; });
// JavaScript a PHP file prints: only what is read as a phrase counts there.
for (const f of fs.readdirSync(path.join(ROOT, 'includes')).filter((x) => /\.php$/.test(x))) code.push({ f: 'includes/' + f, names: new Set([...read('includes/' + f).matchAll(/\.text(?:\.|\[\\?['"])([A-Za-z_]\w*)/g)].map((m) => m[1])), parts: [] });
const sweep = (name, list, own) => {
  t(name + ' names phrases that exist', list.length > 0);
  const by = [], built = [];
  for (const c of code) { if (own && own.test(path.basename(c.f))) continue;
    for (const k of list) { if (c.names.has(k)) by.push(k + ' in ' + c.f); const p = c.parts.find((x) => x.length < k.length && k.startsWith(x)); if (p) built.push(`${p}… (${k}) in ${c.f}`); } }
  t(name + ': no other script names them', by.length === 0, by);
  t(name + ': no other script builds their names', built.length === 0, built);
};
for (const [h, re] of groups) { t(h + ' is a script the page queues', !!OWN[h] && (pub + read('includes/class-Emsfb-calendar.php')).includes(`'${h}'`), h); sweep(h, keys.filter((k) => re.test(k)), OWN[h]); }
sweep('the server\'s phrases', keys.filter((k) => server.test(k)), null);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed (${files.length} scripts)`); process.exit(failed ? 1 : 0);
