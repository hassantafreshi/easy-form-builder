/**
 * Typed answers as they leave the page (real renderer + shipped scripts, tests/a11y-page-lib.js), both timings:
 *  1 a web address is taken by the server's rule (http or https in any letters, a host with a dot): long endings, other
 *    alphabets, [ ] | $ in it, spaces around it; anything else is refused at the field, "Protocol is required" only when
 *    it is missing;
 *  2 a password that is too short or emptied again is no answer (it was sent as "0");
 *  3 the length limits of phone, password, web address and e-mail are said by the page, with their number, all at once;
 *  4 an e-mail address with an & is taken, one the server would have to change is refused at the field.
 *
 * Run: node tests/test-page-typed-answers.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const wait = (p, n = 120) => p.waitForTimeout(n);
const row = (p, id) => p.evaluate((i) => { const r = sendBack_emsFormBuilder_pub.filter((x) => x && x.id_ === i); return r.length ? r.map((x) => x.value).join(' + ') : null; }, id);
const msg = (p, id) => p.evaluate((i) => { const m = document.getElementById(i + '_-message'); return m && m.style.display === 'block' ? m.textContent.trim() : ''; }, id);
const type = async (p, id, v) => { await p.fill(`#${id}_`, v); await p.press(`#${id}_`, 'Tab'); await wait(p); };
const PROTOCOL = 'Please enter a valid URL.'; // the page library's text of enterValidURL ("... Protocol is required (http://, https://)")

(async () => {
  const b = await L.launch();
  for (const val_timing of ['blur', '']) {
    const tag = val_timing || 'change';
    const sent = [];
    const submit = (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; };
    let o = await L.open(b, { 51: { row0: { val_timing, err_summary: '1' }, fields: [{ id_: 'ur', type: 'url', name: 'Site', required: '1' }, { id_: 'em', type: 'email', name: 'Mail' }] } }, { submit });
    let p = o.page;
    for (const [v, want] of [['https://studio.photography'], ['https://www.example.technology'], ['https://example.museum/'], ['https://fa.wikipedia.org/wiki/سلام'], ['https://müller.de'], ['https://مثال.ایران/خانه?x=1'],
      ['HTTPS://EXAMPLE.COM/Path'], ['https://example.com/a[1]|b$c'], ['http://sub.example.co.uk:8080/x?y=1&z=2#t'], [' https://example.com/a ', 'https://example.com/a'], ['https://192.168.1.20/x'],
      ['https://example.com/my file.pdf', 'https://example.com/my%20file.pdf'], ['https://example.com/a"b<c>', 'https://example.com/a%22b%3Cc%3E']]) {
      await type(p, 'ur', v);
      check(`${tag}: ${v.trim()} is taken`, (await row(p, 'ur')) === (want || v) && (await msg(p, 'ur')) === '', [await row(p, 'ur'), await msg(p, 'ur')]);
    }
    await type(p, 'ur', '  https://example.com/a  ');
    check(`${tag}: the box shows the address without the spaces around it`, (await p.inputValue('#ur_')) === 'https://example.com/a', await p.inputValue('#ur_'));
    for (const v of ['javascript:alert(1)//a.b', 'JavaScript:alert(document.domain)', 'data:text/html,<b>x</b>.y', 'vbscript:x.y', 'ftp://example.com/', 'www.example.com', '//example.com', 'mailto:a@example.com', ' ']) {
      await type(p, 'ur', v);
      check(`${tag}: ${v.trim() || 'only a space'} is refused, the protocol is asked for`, (await row(p, 'ur')) === null && (v === ' ' || (await msg(p, 'ur')) === PROTOCOL), [await row(p, 'ur'), await msg(p, 'ur')]);
    }
    for (const v of ['https://example', 'http://http://example.com', 'https://', 'https://exa mple.com', 'https://.com', 'http:/example.com']) {
      await type(p, 'ur', v);
      check(`${tag}: ${v} is refused without the wrong reason`, (await row(p, 'ur')) === null && (await msg(p, 'ur')) === (v === 'http:/example.com' ? PROTOCOL : 'Please enter a valid value.'), [await row(p, 'ur'), await msg(p, 'ur')]);
    }
    await p.click('#btn_send_efb'); await wait(p, 400);
    check(`${tag}: Send stops at the refused address with its own sentence`, sent.length === 0 && (await msg(p, 'ur')) === PROTOCOL, [sent.length, await msg(p, 'ur')]);
    for (const v of ['r&d@company.com', "o'neil+x@example.co.uk", 'a/b=c@example.com', 'mary@example.xn--p1ai', 'mary@müller.de']) {
      await type(p, 'em', v);
      check(`${tag}: ${v} is taken as typed`, (await row(p, 'em')) === v.replace('müller', 'xn--mller-kva') && (await msg(p, 'em')) === '', [await row(p, 'em'), await msg(p, 'em')]);
    }
    for (const v of ['mary@-example.com', 'mary@example-.com', '.mary@example.com', 'mary.@example.com', 'ma..ry@example.com', 'mary@example..com', 'mary@example', 'a<b@example.com', '"a b"@example.com']) {
      await type(p, 'em', v);
      check(`${tag}: ${v} is refused at the field`, (await row(p, 'em')) === null && (await msg(p, 'em')) !== '', [await row(p, 'em'), await msg(p, 'em')]);
    }
    await type(p, 'em', '');
    await type(p, 'ur', 'https://studio.photography');
    await p.click('#btn_send_efb'); await wait(p, 600);
    check(`${tag}: the corrected form is sent once`, sent.length === 1, sent.length);
    check(`${tag}: no script error`, p.errors.length === 0, p.errors);
    await o.ctx.close();

    sent.length = 0;
    o = await L.open(b, { 52: { row0: { val_timing, err_summary: '1' }, fields: [{ id_: 'pw', type: 'password', name: 'Pass', required: '1' }, { id_: 'po', type: 'password', name: 'Optional pass' },
      { id_: 'te', type: 'tel', name: 'Phone', milen: '8' }, { id_: 'pm', type: 'password', name: 'Long pass', milen: '6' }, { id_: 'um', type: 'url', name: 'Site', milen: '25' }, { id_: 'mm', type: 'email', name: 'Mail', milen: '12' }] } }, { submit });
    p = o.page;
    await type(p, 'pw', 'ab');
    check(`${tag}: a password of two characters is no answer`, (await row(p, 'pw')) === null && /3/.test(await msg(p, 'pw')), [await row(p, 'pw'), await msg(p, 'pw')]);
    await type(p, 'po', 'secret99'); await type(p, 'po', '');
    check(`${tag}: an optional password emptied again is no answer and no error`, (await row(p, 'po')) === null && (await msg(p, 'po')) === '', [await row(p, 'po'), await msg(p, 'po')]);
    await p.click('#btn_send_efb'); await wait(p, 400);
    check(`${tag}: Send stops at the short password, the reason stays`, sent.length === 0 && /3/.test(await msg(p, 'pw')), [sent.length, await msg(p, 'pw')]);
    await type(p, 'pw', 'secret99'); await type(p, 'pw', '');
    check(`${tag}: a required password emptied again is no answer`, (await row(p, 'pw')) === null, await row(p, 'pw'));
    await p.click('#btn_send_efb'); await wait(p, 400);
    check(`${tag}: Send says it is required`, sent.length === 0 && (await msg(p, 'pw')) === 'This field is required.', [sent.length, await msg(p, 'pw')]);
    await type(p, 'pw', 'aB3 %41<x>');
    check(`${tag}: a good password is kept as typed`, (await row(p, 'pw')) === 'aB3 %41<x>', await row(p, 'pw'));
    await type(p, 'te', '1234567'); await type(p, 'pm', 'abcd'); await type(p, 'um', 'https://example.com'); await type(p, 'mm', 'a@b.com');
    await p.click('#btn_send_efb'); await wait(p, 400);
    const all = [await msg(p, 'te'), await msg(p, 'pm'), await msg(p, 'um'), await msg(p, 'mm')];
    check(`${tag}: every length limit is said at its field at one press, with the number`, sent.length === 0 && /\b8\b/.test(all[0]) && /\b6\b/.test(all[1]) && /\b25\b/.test(all[2]) && /\b12\b/.test(all[3]), all);
    await type(p, 'te', '12345678'); await type(p, 'pm', 'abcdef'); await type(p, 'um', 'https://www.example.com/long'); await type(p, 'mm', '');
    await p.click('#btn_send_efb'); await wait(p, 600);
    check(`${tag}: corrected, it is sent once`, sent.length === 1, [sent.length, await msg(p, 'te'), await msg(p, 'pm'), await msg(p, 'um')]);
    check(`${tag}: no script error on the second form`, p.errors.length === 0, p.errors);
    await o.ctx.close();
  }
  await b.close();
  done();
})().catch((e) => { console.error(e); process.exit(1); });
