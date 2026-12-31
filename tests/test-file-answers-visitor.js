/**
 * A file, a recording and a signature on the public page (real renderer + shipped scripts, tests/a11y-page-lib.js): each
 * is stored, or the visitor reads at the field that it is not and can go on. Nothing is left out unnoticed.
 *  1 a file: a type the field lists is taken whatever MIME type the browser gives it, another one is refused with its
 *    sentence; a cut line, an error page, a refusal of the server and an empty file stay at the field with "Try again" /
 *    "Remove the file", Send stops there, the same file can be chosen again; text around the answer does no harm;
 *  2 a second choice that is refused leaves the first file, and says so; a slow first upload never replaces a later one;
 *    a file taken away while it uploads is not sent; the row carries the visitor's file name;
 *  3 a recorder: a finished recording answers a required field, a running or paused one is taken at Send, one that could
 *    not be uploaded brings the visitor back to it, a newer take is the one that is sent;
 *  4 a stroke of a signature that ends outside its box is part of it;
 *  5 the server does not take the sent file any more (signed in or out in another tab, or not verified): the page sends it
 *    once more by itself (not verified: and the form with it); when it is not at hand the field asks for it. A site closed to guests says so, not "the connection".
 *
 * Run: node tests/test-file-answers-visitor.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/upload-efb.js', 'public/assets/js/recorder-efb.js'];
const wait = (p, n) => p.waitForTimeout(n);
const T = { fileUploadNetworkError: 'The line was cut. Try again.', emailTryAgain: 'Try again', removeTheFile: 'Remove the file', formTooLarge: 'Too large to send.', fileSizeIsTooLarge: 'Larger than NN MB.', pleaseUploadA: 'Please upload the NN file.', fileUploaded: 'Uploaded', fileUploading: 'Uploading', offlineSend: 'Offline', recUploadFailed: 'The recording could not be uploaded.', recReady: 'Ready', formsClosed: 'Closed to guests.', requestBlocked: 'Blocked here.', tooManyRequests: 'Too often.' };
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const f = (name, mimeType = '', buffer = PNG) => ({ name, mimeType, buffer });
const field = (type, more) => Object.assign({ id_: 'up', type, name: 'Photo', file: 'image', value: 'image', max_fsize: '1' }, more);

(async () => {
  const b = await L.launch();
  let n = 0, refuse = []; // refuse: [status, body] answers to the next sent forms
  const has = (sent, no) => new RegExp('uploads[\\\\/]+' + no + '-').test(String(sent)); // the file of this upload is in what was sent
  /** opens a form of one name and one upload field; next: how the next uploads are answered, in turn (the last one stays) */
  const start = async (row, next, init) => {
    const sent = [], ups = [];
    const upload = (rt) => {
      const how = next.length > 1 ? next.shift() : next[0], no = ++n;
      const name = (/filename="([^"]*)"/.exec(rt.request().postData() || rt.request().postDataBuffer().toString('latin1')) || [])[1];
      ups.push(name);
      const ok = JSON.stringify({ success: true, data: { success: true, ID: 'id', file: { url: 'http://site.test/wp-content/uploads/' + no + '-' + name, type: 'image/png' }, name: no + '-' + name, type: 'image/png', ut: 'ut' + no, size: 9 } });
      const json = (body, status = 200) => rt.fulfill({ status, contentType: 'application/json', body }).catch(() => {});
      if (how === 'cut') rt.abort('connectionreset');
      else if (how === 'html') rt.fulfill({ status: 502, contentType: 'text/html', body: '<html><h1>502 Bad Gateway</h1></html>' });
      else if (Array.isArray(how)) json(JSON.stringify(how[1]), how[0]);
      else if (how === '413') rt.fulfill({ status: 413, contentType: 'text/html', body: '<html><h1>413</h1></html>' });
      else if (how === 'no') json(JSON.stringify({ success: true, data: { success: false, error: 'The server says no.', efb_user_message: true } }));
      else if (how === 'noise') json('<br />\n<b>Warning</b>: Undefined array key {x} in <b>plugin.php</b><br />\n' + ok + '\n<!-- {cached} -->');
      else if (how === 'slow') setTimeout(() => json(ok), 1500);
      else json(ok);
    };
    const o = await L.open(b, { 41: { row0: { err_summary: '1' }, fields: [{ id_: 'nm', type: 'text', name: 'Name' }, row] } }, {
      scripts: S, text: T, before: '<script>pro_efb = true;</script>' + (init ? `<script>${init}</script>` : ''),
      submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; },
      route: (rt, u) => { if (refuse.length && /message(\/|%2F)add/.test(u.href)) { const r = refuse.shift(); rt.fulfill({ status: r[0], contentType: 'application/json', body: JSON.stringify(r[1]) }); return true; } if (!/file(\/|%2F)upload/.test(u.href)) return false; upload(rt); return true; },
    });
    const p = o.page;
    const settled = async () => { await wait(p, 100); await p.waitForFunction(() => !files_emsFormBuilder.some((e) => e && e.id_ === 'up' && Number(e.state) === 1), null, { timeout: 12000 }).catch(() => {}); await wait(p, 100); };
    return { p, ctx: o.ctx, sent, ups,
      pick: async (x, ms) => { await p.setInputFiles('#up_', x); await (ms ? wait(p, ms) : settled()); },
      send: async (ms = 1500) => { await p.click('#btn_send_efb, #next_efb'); await wait(p, ms); return sent.length; },
      row: () => p.evaluate(() => sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === 'up').map((r) => ({ url: String(r.url || '').split('/').pop(), fnm: r.fnm, v: String(r.value || '').length }))),
      see: () => p.evaluate(() => { const m = document.getElementById('up_-message'), i = document.getElementById('up_'); return { m: m && m.style.display === 'block' ? m.textContent : '', acts: [...document.querySelectorAll('#up_-acts button')].map((e) => e.textContent), box: i && i.files ? [...i.files].map((x) => x.name).join() : '' }; }),
      act: async (t) => { await p.click(`#up_-acts button:has-text("${t}")`); await settled(); },
    };
  };

  /* 1 */
  let x = await start(field('file'), ['ok']);
  for (const [name, mime] of [['a.webp', ''], ['b.heic', ''], ['c.JPG', 'application/octet-stream']]) { await x.pick(f(name, mime)); const r = await x.row(); check(`${name} (${mime || 'no MIME type'}) is taken, with its name`, r.length === 1 && r[0].fnm === name, [r, await x.see()]); }
  for (const name of ['d.pdf', 'noext', 'e.png.php']) { await x.act('Remove the file'); const u = x.ups.length; await x.pick(f(name, 'image/png')); const v = await x.see(); check(`${name} is refused at the field and not uploaded`, x.ups.length === u && !!v.m && v.acts.join() === 'Remove the file', v); }
  check('…and holds Send', await x.send() === 0);
  await x.act('Remove the file'); check('…until it is taken away', await x.send() === 1); await x.ctx.close();
  for (const [how, m] of [['cut', T.fileUploadNetworkError], ['html', T.fileUploadNetworkError], ['413', T.formTooLarge], ['no', 'The server says no.']]) {
    for (const required of how === 'cut' ? ['', '1'] : ['']) {
      x = await start(field('file', { required }), [how, 'ok']);
      const tag = `${required ? 'required' : 'optional'} file, ${how}: `;
      await x.pick(f('a.png', 'image/png'));
      let v = await x.see();
      check(tag + 'the reason is at the field, with what to do', v.m === m && v.acts.join() === (how === 'no' ? 'Remove the file' : 'Try again,Remove the file'), v);
      check(tag + 'the box does not name it, so it can be chosen again', v.box === '', v);
      check(tag + 'Send stops there', await x.send() === 0 && (await x.see()).m === m, await x.see());
      if (required || how === 'no') await x.pick(f('a.png', 'image/png')); else await x.act('Try again');
      check(tag + 'the same file goes through the second time', (await x.row()).length === 1 && (await x.see()).m === '', await x.see());
      check(tag + 'and is sent', await x.send() === 1 && /a\.png/.test(x.sent[0]), x.sent[0] && x.sent[0].slice(0, 300));
      await x.ctx.close();
    }
  }
  x = await start(field('file', { required: '1' }), ['noise']);
  await x.pick(f('a.png', 'image/png')); check('text of another plugin around the answer: the file is taken', (await x.row()).length === 1 && await x.send() === 1, await x.see()); await x.ctx.close();

  /* 2 */
  x = await start(field('file'), ['ok']);
  await x.pick(f('a.png', 'image/png')); await x.pick(f('b.pdf', 'application/pdf'));
  let v = await x.see(); check('a refused second choice: the first file stays and is named', /a\.png: Uploaded/.test(v.m) && v.box === 'a.png' && (await x.row())[0].fnm === 'a.png', v);
  check('…and Send works', await x.send() === 1); await x.ctx.close();
  x = await start(field('file'), ['slow', 'ok']);
  await x.pick(f('a.png', 'image/png'), 200); await x.pick(f('b.png', 'image/png'), 2200);
  check('a slow first upload does not replace the file chosen after it', (await x.row()).map((r) => r.fnm).join() === 'b.png', await x.row()); await x.ctx.close();
  x = await start(field('file'), ['slow']);
  await x.pick(f('a.png', 'image/png'), 100); check('Send waits for a file on its way', await x.send(4000) === 1 && /a\.png/.test(x.sent[0])); await x.ctx.close();
  x = await start(field('dadfile'), ['slow']);
  await x.pick(f('a.png', 'image/png'), 300); await x.p.click('#rmvFileEfb'); await wait(x.p, 2200);
  check('a drop zone: a file taken away while it uploads does not come back', (await x.row()).length === 0 && await x.send() === 1 && !/a\.png/.test(x.sent[0]), await x.row()); await x.ctx.close();
  x = await start(field('dadfile', { required: '1' }), ['cut', 'ok']);
  await x.pick(f('a.png', 'image/png')); v = await x.see();
  check('a drop zone after a cut line: the reason, Try again, and it goes through', v.m === T.fileUploadNetworkError && await x.send() === 0, v);
  await x.act('Try again'); check('…', (await x.row()).length === 1 && await x.send() === 1, await x.see()); await x.ctx.close();

  /* 3: a microphone of its own (the test page is no secure page) */
  const MIC = `Object.defineProperty(window, 'isSecureContext', { value: true }); Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: async () => { const a = new AudioContext(), o = a.createOscillator(), d = a.createMediaStreamDestination(); o.connect(d); o.start(); return d.stream; } } });`;
  const rec = (more) => Object.assign({ id_: 'up', type: 'audio_recorder', name: 'Recording', rec_countdown: '0', max_duration: '30', max_fsize: '5' }, more);
  const st = (s) => x.p.waitForFunction((w) => (document.getElementById('up_') || { dataset: {} }).dataset.state === w, s, { timeout: 9000 }).then(() => true, () => false);
  const record = async (ms = 1200) => { await x.p.click('#up-controls .efb-recorder-primary-btn'); if (!await st('recording')) return false; await wait(x.p, ms); await x.p.click('#up-controls .efb-recorder-primary-btn'); const ok = await st('stopped'); await wait(x.p, 300); return ok; };
  x = await start(rec({ required: '1' }), ['ok'], MIC);
  const can = await record();
  if (!can) console.log('[SKIP] this browser cannot record');
  else {
    check('required recorder: a finished recording is sent by Send itself', await x.send(3000) === 1 && x.ups.length === 1 && has(x.sent[0], n), await x.see()); await x.ctx.close();
    x = await start(rec({ required: '1' }), ['ok'], MIC);
    check('required recorder without one: Send stops', await x.send() === 0); await x.ctx.close();
    for (const paused of [false, true]) {
      x = await start(rec(), ['ok'], MIC); await x.p.click('#up-controls .efb-recorder-primary-btn'); await st('recording'); await wait(x.p, 1200);
      if (paused) { await x.p.click('#up-controls [data-action="pause"]'); await wait(x.p, 300); }
      check(`a ${paused ? 'paused' : 'running'} recording ends at Send and is sent`, await x.send(3500) === 1 && x.ups.length === 1 && has(x.sent[0], n), await x.see()); await x.ctx.close();
    }
    x = await start(rec(), ['cut', 'ok'], MIC); await record();
    check('a recording that is not uploaded: nothing is sent', await x.send(3000) === 0);
    v = await x.see(); check('…the form is back, the reason and the buttons at the recorder', !!v.m && v.acts.join() === 'Try again,Remove the file' && await x.p.isVisible('#btn_send_efb, #next_efb'), v);
    check('…and the next Send goes through', await x.send(3000) === 1 && x.ups.length === 2 && has(x.sent[0], n), await x.see()); await x.ctx.close();
    x = await start(rec(), ['cut'], MIC); await record(); await x.send(2500); await x.act('Remove the file');
    check('…or the form goes without it, once it is removed', await x.send(2500) === 1 && !/audio_recorder/.test(x.sent[0]), await x.see()); await x.ctx.close();
    x = await start(rec(), ['slow', 'ok'], MIC); await record(); await x.p.click('#up-upload'); await wait(x.p, 200); await x.p.click('#up-controls [data-action="redo"], #up-controls [data-action="rerecord"]');
    if (await x.p.evaluate(() => document.getElementById('up_').dataset.state) === 'idle') await record(); else { await st('recording'); await wait(x.p, 1200); await x.p.click('#up-controls .efb-recorder-primary-btn'); await st('stopped'); }
    await wait(x.p, 2000);
    check('a take recorded while the first uploads is the one that is sent', await x.send(3000) === 1 && x.ups.length === 2 && has(x.sent[0], n) && !has(x.sent[0], n - 1), [x.sent[0], n]);
  }
  await x.ctx.close();

  /* 4 */
  x = await start({ id_: 'up', type: 'esign', name: 'Signature', required: '1' }, ['ok']);
  await x.p.locator('#up_').scrollIntoViewIfNeeded();
  const c = await x.p.locator('canvas#up_').boundingBox();
  await x.p.mouse.move(c.x + 20, c.y + 20); await x.p.mouse.down(); await x.p.mouse.move(c.x + 90, c.y + 50, { steps: 6 }); await x.p.mouse.move(c.x + c.width + 40, c.y + 60, { steps: 6 }); await x.p.mouse.up(); await wait(x.p, 200);
  v = (await x.row())[0] || {}; check('a stroke let go beside the box is taken', v.v > 200, v);
  await x.p.mouse.move(c.x + 30, c.y + 90, { steps: 4 }); await wait(x.p, 100);
  check('…and nothing is drawn when the mouse comes back', await x.p.evaluate((l) => document.getElementById('up_').toDataURL().length === l, v.v));
  check('…and it is sent', await x.send() === 1, await x.see());
  check('no page error', x.p.errors.length === 0, x.p.errors); await x.ctx.close();

  /* 5 */
  const changed = [409, { code: 'efb_identity_changed', message: 'You signed in or out in another tab.', data: { status: 409 } }];
  const unknown = [200, { success: true, data: { success: false, m: 'This file could not be verified. Please attach it again.', field_id: 'up', code: 'efb_file_not_owned' } }];
  const onward = async () => { for (const t of ['Previous', 'Next']) { const l = x.p.locator('button:visible', { hasText: t }).first(); if (await l.count() && !await x.p.locator('#btn_send_efb:visible').count()) { await l.click(); await wait(x.p, 400); } } };
  for (const [tag, row, files] of [['a required file', field('file', { required: '1' }), ['a.png']], ['a drop zone', field('dadfile'), ['a.png']]]) for (const [why, no] of [['signed in elsewhere', changed], ['not verified', unknown]]) {
    x = await start(row, ['ok']); const n0 = n;
    await x.pick(files.map((q) => f(q, 'image/png'))); await wait(x.p, 400); refuse = [no]; await x.send(); await wait(x.p, 800);
    check(`${tag}, ${why}: sent again by the page`, x.ups.length === files.length * 2 && x.sent.length === (no === unknown ? 1 : 0), [x.ups, x.sent.length, await x.see()]);
    if (no === changed) { await onward(); await x.send(); } // not verified: the form goes with it, by itself
    check('…and what is stored has the new copy, not the old one', x.sent.length === 1 && has(x.sent[0], n) && !has(x.sent[0], n0 + 1) && files.every((q) => x.sent[0].includes(q)), [x.sent, await x.see()]); await x.ctx.close();
  }
  x = await start(field('file'), ['ok']); await x.pick(f('a.png', 'image/png'));
  await x.p.evaluate(() => { delete efb_file_ok_efb['41|up']; }); refuse = [changed]; await x.send(); await onward(); // as after a reload: the answer is there, the file is not
  check('no file at hand: Send stops and the field asks for it', await x.send() === 0 && /could not be verified/.test((await x.see()).m), await x.see());
  await x.act('Remove the file'); check('…until it is taken away or chosen again', await x.send() === 1, await x.see()); await x.ctx.close();
  x = await start(rec({ required: '1' }), ['ok'], MIC);
  await record(); await x.send(2500); check('a recording is sent', x.ups.length === 1 && x.sent.length === 1, x.ups); await x.ctx.close();
  x = await start(rec({ required: '1' }), ['ok'], MIC);
  await record(); refuse = [changed]; await x.send(3000); await onward(); await x.send(3000);
  check('a recording, signed in elsewhere: sent again with the next Send', x.ups.length === 2 && x.sent.length === 1 && has(x.sent[0], n), [x.ups, x.sent]); await x.ctx.close();
  const guest = (s, code, message) => [s, { code, message, data: { status: s } }];
  for (const [tag, how, m] of [['401', guest(401, 'rest_not_logged_in', 'You are not currently logged in.'), 'Closed to guests.'], ['403', guest(403, 'rest_forbidden', 'DRA: Only authenticated users.'), 'Closed to guests.'], ['403 without a reason', [403, {}], 'Blocked here.'], ['429', guest(429, 'too_many', 'Slow.'), 'Too often.'], ['a plugin\'s own sentence', [403, { success: false, data: { m: 'Please pass the check first.' } }], 'Please pass the check first.']]) {
    x = await start(field('file'), [how]); await x.pick(f('a.png', 'image/png')); v = await x.see();
    check(`the upload is refused (${tag}): the visitor reads why`, v.m === m, v); await x.ctx.close();
  }
  await b.close(); done();
})().catch((e) => { console.error(e); process.exit(1); });
