/**
 * F03 phase 2 (spec §17): the browser twin against the server for the new keys, and the page parts.
 *
 *  1. unique_case: uniqueKey = Unique_Values::key for ci / cs / fold (e-mail and text), sanitizeKey = sanitize_key.
 *  2. J1: suggestEmail() on the common typos (gmial, yaho, hotmial, .con, .ri), never on a listed or known real
 *     domain (mail.com is not gmail.com), the same domain list as Field_Rules::SUGGEST_DOMAINS; the page part:
 *     on leaving the field a polite live region gets the hint with a real <button>; the button puts the address
 *     in, sends input + change and empties the hint; typing again empties it.
 *  3. J3: nameAttrClean = Field_Rules::name_attr_clean (shape, 64 characters, reserved names).
 *  4. J5: datalistClean = Field_Rules::datalist_clean (lines or @efb!, plain text, no repeats, 200 × 100).
 *  5. J4: efb_form_filled_efb (core-efb.js) = Field_Rules::form_filled on the same rows (untouched defaults,
 *     a default choice by id or label, hidden values, spaces only, an upload).
 *
 * Run: node tests/test-field-rules-phase2.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const ROOT = path.join(__dirname, '..');
const R = require(path.join(ROOT, 'public/assets/js/field-rules-efb.js'));
let passed = 0, failed = 0;
function t(name, actual, expected) {
  const a = JSON.stringify(actual), e = JSON.stringify(expected);
  if (a === e) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + '\n   expected ' + e + '\n   actual   ' + a); }
}
function php(cases) { return JSON.parse(execFileSync('php', [path.join(__dirname, 'field-rules-php.php')], { input: JSON.stringify(cases) }).toString()); }

/* 1 unique_case */
const uk = [];
['ci', 'cs', 'fold', undefined].forEach((m) => {
  const tx = { type: 'text' }; const em = { type: 'email' };
  if (m) { tx.unique_case = m; em.unique_case = m; }
  ['Ali  Reza', 'علي كريمي', 'عَلـی', ' ABC ۱۲ ', 'Café'].forEach((v) => uk.push([tx, v]));
  ['Ali@Gmail.COM', 'ALI۱@x.ir'].forEach((v) => uk.push([em, v]));
});
const pk = php(uk.map((a) => ({ fn: 'unique_key', args: a })));
uk.forEach((a, i) => t('1 uniqueKey = key ' + (a[0].unique_case || 'none') + ' ' + a[0].type + ' ' + JSON.stringify(a[1]), R.uniqueKey(a[0], a[1]), pk[i]));
const sk = [['unique_case', 'fold'], ['unique_case', 'cs'], ['unique_case', 'CI'], ['unique_case', ''], ['email_suggest', '1'], ['email_suggest', 'yes'], ['deny_empty', true], ['deny_empty_msg', ' <b>Fill</b> "it" in ']];
const ps = php(sk.map((a) => ({ fn: 'sanitize_key', args: a })));
sk.forEach((a, i) => t('1 sanitizeKey = sanitize_key ' + JSON.stringify(a), R.sanitizeKey(a[0], a[1]), ps[i]));

/* 2 J1 */
const [doms] = php([{ fn: 'const', args: ['SUGGEST_DOMAINS'] }]);
t('2 the same domain list on both sides', R.SUGGEST_DOMAINS, doms);
const sv = { 'ali@gmial.com': 'ali@gmail.com', 'ali@gamil.com': 'ali@gmail.com', 'Ali.R@yaho.com': 'Ali.R@yahoo.com', 'a@hotmial.com': 'a@hotmail.com', 'a@gmail.con': 'a@gmail.com',
  'a@outlok.com': 'a@outlook.com', 'a@chmail.ri': 'a@chmail.ir', 'a@icloud.cm': 'a@icloud.com', 'a@yahoo.comm': 'a@yahoo.com', 'x@gmail': 'x@gmail.com',
  'a@gmail.com': null, 'a@mail.com': null, 'a@gmx.net': null, 'a@company.ir': null, 'a@university.edu': null, 'no-at-sign': null, '@gmail.com': null, 'a@': null, '': null };
Object.keys(sv).forEach((k) => t('2 suggestEmail ' + JSON.stringify(k), R.suggestEmail(k), sv[k]));
// S19 (review 2): a real address is never "corrected". The hint comes only from an exact list of known
// misspellings (a swapped, doubled or dropped letter, never the first one, and a few common wrong keys) of a
// listed provider's name, with the ending kept exactly, or from a wrong ending (.con, .ri) that is not a real one.
const real = ['gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'me.com', 'mac.com',
  'aol.com', 'yandex.com', 'mail.ru', 'protonmail.com', 'proton.me', 'gmx.de', 'web.de',
  // country variants the old nearest-domain step changed (review 2 S19)
  'yahoo.co.in', 'yahoo.co.jp', 'hotmail.co.jp', 'mail.de', 'gmx.fr', 'hotmail.ca', 'live.ca', 'web.com', 'yandex.ua', 'yandex.kz', 'yandex.by',
  'yahoo.com.br', 'outlook.de', 'outlook.sa', 'hotmail.sa', 'live.com.sa', 'yahoo.com.eg', 'gmail.ru', 'cloud.com', 'al.com', 'mail.com',
  // Iranian
  'chmail.ir', 'email.ir', 'mail.ir', 'mihanmail.ir', 'iran.ir', 'ut.ac.ir', 'aut.ac.ir', 'sharif.edu', 'irancell.ir', 'parsonline.net', 'shatel.ir', 'yahoo.ir',
  // Arab
  'maktoob.com', 'emirates.net.ae', 'eim.ae', 'batelco.com.bh', 'omantel.net.om', 'qatar.net.qa', 'stc.com.sa', 'kuwait.net.kw', 'gmail.sa', 'menara.ma', 'tunisie.tn'];
real.forEach((d) => t('2 S19 a real domain is kept: ' + d, R.suggestEmail('Ali@' + d), null));
const typo = { 'a@gmial.com': 'a@gmail.com', 'a@gmaill.com': 'a@gmail.com', 'a@gmai.com': 'a@gmail.com', 'a@gnail.com': 'a@gmail.com', 'a@hotmal.com': 'a@hotmail.com',
  'a@hotmial.co.uk': 'a@hotmail.co.uk', 'a@yahooo.com': 'a@yahoo.com', 'a@yhaoo.co.uk': 'a@yahoo.co.uk', 'a@icluod.com': 'a@icloud.com', 'a@outlook.con': 'a@outlook.com',
  'a@gmial.con': 'a@gmail.com', 'a@chmial.ir': 'a@chmail.ir', 'a@yandx.ru': 'a@yandex.ru', 'a@gmailcom': 'a@gmail.com', 'a@company.con': 'a@company.com',
  'a@gmail.c۰m': 'a@gmail.com', 'a@protonmial.com': 'a@protonmail.com',
  // a real ending is never changed for a domain that is not a provider (.cm is Cameroon)
  'a@company.cm': null, 'a@gmial.co.in': null, 'a@hotmial.ca': null };
Object.keys(typo).forEach((k) => t('2 S19 typo ' + JSON.stringify(k), R.suggestEmail(k), typo[k]));
t('2 a site list (filter) is used when given', R.suggestEmail('a@exmaple.org', ['example.org']), 'a@example.org');
t('2 editDistance: transposition counts one', [R.editDistance('gmial.com', 'gmail.com', 2), R.editDistance('abc', 'xyz', 1)], [1, 2]);

// the page part, on a small DOM stand-in
function makeDoc() {
  const listeners = {};
  const nodes = {};
  const mk = (tag) => {
    const n = { tagName: tag.toUpperCase(), children: [], attrs: {}, listeners: {}, _text: '', className: '', type: '', value: '',
      setAttribute(k, v) { this.attrs[k] = String(v); }, getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; }, removeAttribute(k) { delete this.attrs[k]; },
      appendChild(c) { this.children.push(c); return c; }, addEventListener(e, f) { (this.listeners[e] = this.listeners[e] || []).push(f); },
      dispatchEvent(ev) { (this.events = this.events || []).push(ev.type); return true; }, focus() { this.focused = true; } };
    Object.defineProperty(n, 'textContent', { get() { return this._text + this.children.map((c) => c.textContent).join(''); }, set(v) { this._text = String(v); this.children = []; } });
    return n;
  };
  return { listeners, nodes, mk,
    addEventListener(e, f) { (listeners[e] = listeners[e] || []).push(f); },
    getElementById(id) { return nodes[id] || null; },
    createElement: mk, createTextNode(s) { const n = mk('#text'); n._text = String(s); return n; } };
}
global.Event = function (type) { this.type = type; };
const doc = makeDoc();
const input = doc.mk('input'); input.id = 'e1_'; input.setAttribute('data-efb-suggest', '1');
const box = doc.mk('div'); box.setAttribute('aria-live', 'polite'); doc.nodes['e1_-suggest'] = box;
const plainInput = doc.mk('input'); plainInput.id = 'e2_'; doc.nodes['e2_-suggest'] = doc.mk('div');
global.efb_var = { text: { tvDidYouMean: 'Meinten Sie %s?', tvUseThis: 'Übernehmen' } };
const src = fs.readFileSync(path.join(ROOT, 'public/assets/js/field-rules-efb.js'), 'utf8');
new Function('document', 'self', src)(doc, {});
input.value = 'sara@gmial.com';
doc.listeners.focusout.forEach((f) => f({ target: input }));
const btn = box.children.find((c) => c.tagName === 'BUTTON');
t('2 hint in the live region, the phrase used, the address in <bdi dir=ltr>', [box.getAttribute('aria-live'), box.textContent, box.children.some((c) => c.tagName === 'BDI' && c.attrs.dir === 'ltr')], ['polite', 'Meinten Sie sara@gmail.com?Übernehmen', true]);
t('2 a real button with a name that says what it does', [btn && btn.type, btn && btn.attrs['aria-label']], ['button', 'Übernehmen: sara@gmail.com']);
btn.listeners.click[0]();
t('2 the button puts the address in, sends input + change, empties the hint, focus back', [input.value, input.events, box.textContent, input.focused], ['sara@gmail.com', ['input', 'change'], '', true]);
input.value = 'sara@yaho.com';
doc.listeners.focusout.forEach((f) => f({ target: input }));
const shownYahoo = box.textContent;
doc.listeners.input.forEach((f) => f({ target: input }));
t('2 a keystroke that keeps the same hint does not clear it (no second announcement)', [shownYahoo.includes('sara@yahoo.com'), box.textContent === shownYahoo], [true, true]);
input.value = 'sara@example.org';
doc.listeners.input.forEach((f) => f({ target: input }));
t('2 typing something else empties the hint at once', box.textContent, '');
const in3 = doc.mk('input'); in3.id = 'e3_'; in3.setAttribute('data-efb-suggest', '1');
const box3 = doc.mk('div'); doc.nodes['e3_-suggest'] = box3;
in3.value = 'sara@yaho.com';
doc.listeners.input.forEach((f) => f({ target: in3 }));
const early = box3.textContent;
setTimeout(() => {
  t('2 while typing nothing; after a pause the hint comes (the button is then next in the Tab order)', [early, box3.textContent.includes('sara@yahoo.com')], ['', true]);
  done();
}, 1000);
plainInput.value = 'x@gmial.com';
doc.listeners.focusout.forEach((f) => f({ target: plainInput }));
t('2 a field without the switch gets nothing', doc.nodes['e2_-suggest'].textContent, '');
input.value = 'ok@gmail.com';
doc.listeners.focusout.forEach((f) => f({ target: input }));
t('2 a right address: no hint', box.textContent, '');

/* 3 J3 */
const na = ['crm_email', 'Email', 'a:b.c-d_e', '1abc', '_x', 'has space', 'x'.repeat(65), 'x'.repeat(64), 'submit', 'Sub-mit', 'action', 'id', 'nodeName', 'emaïl', '', null, 12, true];
const pn = php(na.map((v) => ({ fn: 'name_attr_clean', args: [v] })));
na.forEach((v, i) => t('3 nameAttrClean = name_attr_clean ' + JSON.stringify(v), R.nameAttrClean(v), pn[i]));
t('3 some results', na.slice(0, 4).map(R.nameAttrClean), ['crm_email', 'Email', 'a:b.c-d_e', '']);
const dd = php([{ fn: 'dedupe_names', args: [[{ type: 'form' }, { id_: 'a', name_attr: 'Email' }, { id_: 'b', name_attr: 'email' }, { id_: 'c', name_attr: 'phone' }]] }])[0];
t('3 dedupe_names: the first wins, case does not matter', dd.map((r) => r.name_attr || ''), ['', 'Email', '', 'phone']);

/* 4 J5 */
const dl = ['Tehran\nShiraz\r\nTabriz', 'a@efb!b@efb!a', ' <b>x</b> \n\n "quoted" ', 'ي'.repeat(150), Array.from({ length: 250 }, (_, i) => 'v' + i).join('\n'), '', null];
const pd = php(dl.map((v) => ({ fn: 'datalist_clean', args: [v] })));
dl.forEach((v, i) => t('4 datalistClean = datalist_clean #' + i, R.datalistClean(v), pd[i]));
t('4 shape', [R.datalistClean('Tehran\nShiraz\r\nTabriz'), R.datalistClean(Array.from({ length: 250 }, (_, i) => 'v' + i).join('\n')).split('@efb!').length], ['Tehran@efb!Shiraz@efb!Tabriz', 200]);

/* 5 J4 */
const core = fs.readFileSync(path.join(ROOT, 'public/assets/js/core-efb.js'), 'utf8');
const m = core.match(/function efb_form_filled_efb\(rows, sent, form_id\) \{[\s\S]*?\n\}/);
const filled = new Function(m[0] + '\nreturn efb_form_filled_efb;')();
const rows = [{ type: 'form', deny_empty: '1' }, { id_: 'n', type: 'text', value: 'Guest' }, { id_: 'r', type: 'radio', value: 'o1' }, { id_: 'o1', type: 'option', parent: 'r', value: 'Yes' }, { id_: 'h', type: 'hiddenField' }, { id_: 'q', type: 'text' }];
const cases = [
  [[], false], [[{ id_: 'n', type: 'text', value: 'Guest' }], false], [[{ id_: 'n', type: 'text', value: ' Guest ' }], false], [[{ id_: 'q', type: 'text', value: '   ' }], false],
  [[{ id_: 'r', type: 'radio', value: 'Yes' }], false], [[{ id_: 'r', type: 'radio', value: 'o1' }], false], [[{ id_: 'h', type: 'hiddenField', value: 'utm' }], false],
  [[{ id_: 'n', type: 'text', value: 'Guest' }, { id_: 'q', type: 'text', value: 'hi' }], true], [[{ id_: 'n', type: 'text', value: 'Sara' }], true], [[{ id_: 'r', type: 'radio', value: 'No' }], true],
  [[{ id_: 'f', type: 'file', value: '@file@', url: 'https://x/y.png' }], true], [[{ id_: 'f', type: 'file', value: '@file@' }], false],
];
const pf = php(cases.map((c) => ({ fn: 'form_filled', args: [rows, c[0]] })));
cases.forEach((c, i) => t('5 form_filled #' + i + ' ' + JSON.stringify(c[0]), [filled(rows, c[0], 0), pf[i]], [c[1], c[1]]));
const off = [{ type: 'form' }].concat(rows.slice(1));
t('5 a form without deny_empty: the server says filled', php([{ fn: 'form_filled', args: [off, []] }])[0], true);
t('5 empty_msg: the owner\'s text escaped, else PleaseFillForm', php([{ fn: 'empty_msg', args: [[{ deny_empty_msg: 'Tell us <b>something</b>' }], {}] }, { fn: 'empty_msg', args: [[{}], { PleaseFillForm: 'X' }] }]), ['Tell us &lt;b&gt;something&lt;/b&gt;', 'X']);

function done() {
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
}
