/**
 * Country, state and city lists of a form without an address group (real renderer, the shipped scripts, the plugin's own lists):
 *  1 a state without a city list, an empty list or a list that cannot load: the city is typed; it is required as before and sent;
 *  2 the state list cannot load: state and city are typed; a later list that loads puts the lists back;
 *  3 a slow list of the state or country chosen before never replaces the one chosen now, nor its answer;
 *  4 the bundled "_con.json" (Connacht) is found.
 *
 * Run: node tests/test-page-place-lists.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const TOWN = (...n) => Object.fromEntries(n.map((x, i) => [i + 1, { n: x, l: x }])), STATE = (o) => Object.fromEntries(Object.entries(o).map(([s, n]) => [s, { n, l: n, s }]));
const DATA = { 'states/us': STATE({ CA: 'California', TX: 'Texas' }), 'states/ca': STATE({ QC: 'Quebec' }), 'states/ie': STATE({ CON: 'Connacht', ULS: 'Ulster' }), 'cites/us/ca': TOWN('Fresno'), 'cites/us/tx': TOWN('Dallas'), 'cites/ca/qc': TOWN('Laval'), 'cites/ie/_con': TOWN('Galway'), 'cites/ie/uls': {} };
const opt = (id, value, id_op) => ({ id_: id, type: 'option', parent: 'c', value, id_op, dataId: id + '-id' });
const FORM = { 64: { row0: {}, fields: [{ id_: 'nm', type: 'text', name: 'Name' }, { id_: 'c', type: 'conturyList', name: 'Country', required: 1 }, opt('o1', 'United States', 'us'), opt('o2', 'Canada', 'ca'), opt('o3', 'Ireland', 'ie'), { id_: 's', type: 'stateProvince', name: 'State', required: 1, country: 'GB' }, { id_: 'y', type: 'cityList', name: 'City', required: 1, country: 'GB', statePov: 'x' }] } };
(async () => {
  const b = await L.launch();
  const run = async (name, { fail = () => false, slow = () => 0 }, f) => {
    const sent = [];
    const { page: p, ctx } = await L.open(b, FORM, {
      scripts: ['includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/name-address-efb.js'], text: { addrCityManual: 'Type the city name', addrPickStateFirst: 'Choose the province first', loading: 'Loading', nothingSelected: 'Nothing selected' },
      ajax: { zone_area: 'http://site.test/public/assets/json/geo/' }, submit: (d) => { sent.push(JSON.parse(new URLSearchParams(d).get('value') || (JSON.parse(d).value || '[]'))); return { success: true, data: { success: true, m: 'ok', track: 'T' } }; },
      route: (rt, u) => {
        const m = u.pathname.match(/geo\/json\/(.+)\.json$/); if (!m) return false;
        setTimeout(() => (DATA[m[1]] && !fail(m[1]) ? rt.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(DATA[m[1]]) }) : rt.fulfill({ status: 404, body: '' })).catch(() => {}), slow(m[1])); return true;
      },
    });
    p.setDefaultTimeout(4000);
    const pick = async (id, label) => { await p.waitForFunction(([i, l]) => { const e = document.getElementById(i + '_options'); return !e.disabled && [...e.options].some((o) => o.textContent.trim() === l); }, [id, label]); await p.selectOption('#' + id + '_options', { label }); await p.waitForTimeout(450); };
    const type = async (id, v) => { await p.fill('#' + id + '_', v); await p.press('#' + id + '_', 'Tab'); await p.waitForTimeout(150); };
    const send = async (want) => { await p.click('#btn_send_efb'); await p.waitForTimeout(900); const r = (sent[0] || []).filter((x) => ['c', 's', 'y'].includes(x.id_)).sort((a, z) => (a.id_ > z.id_ ? 1 : -1)); const got = ['c', 's', 'y'].map((i) => (r.find((x) => x.id_ === i) || {}).value).join(' / '); check(`${name}: ${want === null ? 'stopped at the field' : 'sent, ' + want}`, want === null ? sent.length === 0 : got === want && r.length === 3, got); };
    try { await type('nm', 'Ann'); await f({ p, pick, type, send }); check(`${name}: no script error`, p.errors.length === 0, p.errors); } catch (e) { check(`${name}: runs`, false, e.message.slice(0, 200)); } finally { await ctx.close(); }
  };
  await run('lists load', {}, async ({ pick, send }) => { await pick('c', 'United States'); await pick('s', 'Texas'); await pick('y', 'Dallas'); await send('United States / Texas / Dallas'); });
  await run('Connacht', {}, async ({ pick, send }) => { await pick('c', 'Ireland'); await pick('s', 'Connacht'); await pick('y', 'Galway'); await send('Ireland / Connacht / Galway'); });
  await run('empty city list', {}, async ({ p, pick, type, send }) => {
    await pick('c', 'Ireland'); await pick('s', 'Ulster'); await send(null);
    check('empty city list: the text box says it is required', await p.evaluate(() => { const m = document.getElementById('y_-message'); return m.style.display === 'block' && !!document.getElementById('y_') && document.getElementById('y_options').classList.contains('d-none'); }));
    await type('y', 'Cavan'); await send('Ireland / Ulster / Cavan');
  });
  await run('city list down', { fail: (f) => f === 'cites/us/ca' }, async ({ p, pick, type, send }) => { await pick('c', 'United States'); await pick('s', 'California'); await type('y', 'Fresno'); await pick('s', 'Texas'); check('city list down: another state brings the list back', await p.evaluate(() => !document.getElementById('y_') && !document.getElementById('y_options').disabled)); await pick('y', 'Dallas'); await send('United States / Texas / Dallas'); });
  await run('state list down', { fail: (f) => f === 'states/ca' }, async ({ pick, type, send }) => { await pick('c', 'Canada'); await type('s', 'Quebec'); await type('y', 'Laval'); await send('Canada / Quebec / Laval'); });
  await run('state list down, then another country', { fail: (f) => f === 'states/ca' }, async ({ p, pick, type, send }) => { await pick('c', 'Canada'); await type('s', 'Quebec'); await type('y', 'Laval'); await pick('c', 'United States'); check('both lists are back', await p.evaluate(() => !document.getElementById('s_') && !document.getElementById('y_'))); await pick('s', 'Texas'); await pick('y', 'Dallas'); await send('United States / Texas / Dallas'); });
  await run('slow cities of the first state', { slow: (f) => (f === 'cites/us/ca' ? 1500 : 0) }, async ({ p, pick, send }) => { await pick('c', 'United States'); await pick('s', 'California'); await pick('s', 'Texas'); await p.waitForTimeout(1600); check('the list is of Texas', await p.evaluate(() => !/Fresno/.test(document.getElementById('y_options').textContent))); await pick('y', 'Dallas'); await send('United States / Texas / Dallas'); });
  await run('slow states of the first country', { slow: (f) => (f === 'states/us' ? 1500 : 0) }, async ({ p, pick, send }) => { await pick('c', 'United States'); await pick('c', 'Canada'); await p.waitForTimeout(1600); check('the list is of Canada', await p.evaluate(() => !/Texas/.test(document.getElementById('s_options').textContent))); await pick('s', 'Quebec'); await pick('y', 'Laval'); await send('Canada / Quebec / Laval'); });
  await b.close(); done();
})();
