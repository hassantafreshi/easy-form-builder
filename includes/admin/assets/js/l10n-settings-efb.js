/**
 * L10N-1 (phase 2): Settings › Localization.
 *  - One row per phrase: its input (id efbLoc_<key>, data-key, a name), a "Changed" mark and "Reset this phrase" when
 *    its text differs from the default, and the default under it.
 *  - A search box (key, text or default; the count of shown phrases), "Show changed only", "Reset all".
 *  - The save sends only the changed phrases (changes()); the server stores only those too.
 * The default of a phrase is efb_var.l10n.o[key] when the site changed it, else efb_var.text[key] (the screen's text).
 * list_form-efb.js draws the tab with list() and calls bind() once it is in the page.
 */
(function (root) {
  'use strict';

  const ENT = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ', hellip: '\u2026', mdash: '\u2014', ndash: '\u2013', laquo: '\u00ab', raquo: '\u00bb', rsquo: '\u2019', lsquo: '\u2018', rdquo: '\u201d', ldquo: '\u201c' };
  const decode = (s) => String(s == null ? '' : s).replace(/&(#x[0-9a-f]+|#[0-9]+|[a-z]+);/gi, (m, e) => {
    if (e[0] === '#') { const n = e[1] === 'x' || e[1] === 'X' ? parseInt(e.slice(2), 16) : parseInt(e.slice(1), 10); return n > 0 && n < 0x110000 ? String.fromCodePoint(n) : m; }
    return Object.prototype.hasOwnProperty.call(ENT, e.toLowerCase()) ? ENT[e.toLowerCase()] : m;
  });
  /* As the server compares (L10n_Overrides::norm()): the old quote stand-ins, entities, tags, %XX, white space. */
  const norm = (s) => decode(decode(String(s == null ? '' : s).replace(/\u030E?\u1425/g, '"').replace(/\u1420/g, "'")))
    .replace(/<[^>]*>/g, '').replace(/%[a-f0-9]{2}/gi, '').replace(/\s+/g, ' ').trim();
  const esc = (s) => String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const V = () => root.efb_var || {};
  const T = (k, f) => (V().text && typeof V().text[k] === 'string' && V().text[k] !== '' ? V().text[k] : f);
  const fmt = (s, ...a) => String(s).replace(/%(\d)\$s/g, (m, i) => a[i - 1]).replace(/%s/, a[0]);
  const own = (o, k) => !!o && Object.prototype.hasOwnProperty.call(o, k);

  /** The default of a phrase. */
  function base(key) {
    const o = V().l10n && V().l10n.o;
    if (own(o, key)) return o[key];
    return V().text && own(V().text, key) ? V().text[key] : '';
  }
  const changed = (text, key) => typeof text[key] === 'string' && norm(text[key]) !== norm(base(key));
  /** The phrases the admin changed: what the save sends. */
  function changes(text) {
    const out = {};
    Object.keys(text || {}).forEach((k) => { if (k !== 'forbiddenChr' && changed(text, k)) out[k] = text[k]; });
    return out;
  }

  function row(key, value, text) {
    const v = esc(decode(value)); // an entity of the default (&#039;) reads as its character, as the old list did
    const ch = changed(text, key);
    const hide = key === 'easyFormBuilder' ? ' d-none' : '';
    return `<div class="efb efb-l10n-row${ch ? ' efb-l10n-changed' : ''}${hide}" data-key="${esc(key)}">`
      + `<input type="text" id="efbLoc_${esc(key)}" data-key="${esc(key)}" class="efb sen sen-validate-efb form-control text-muted border-d efb-rounded h-d-efb efb-l10n-input" dir="auto" aria-label="${esc(decode(base(key)) || key)}" aria-describedby="efbLocD_${esc(key)}" required value="${v}" data-tab="${esc(decode(T('localization', 'Localization')))}">`
      + `<div class="efb efb-l10n-meta" id="efbLocD_${esc(key)}">`
      + `<span class="efb efb-l10n-badge">${T('l10nChanged', 'Changed')}</span>`
      + `<span class="efb efb-l10n-default" dir="auto">${esc(fmt(decode(T('l10nDefault', 'Default: %s')), decode(base(key))))}</span>`
      + `<button type="button" class="efb btn btn-sm efb-l10n-reset" data-key="${esc(key)}">${T('l10nReset', 'Reset this phrase')}</button>`
      + `</div></div>`;
  }

  /** The tab's list: the tools and a row per phrase. */
  function list(text) {
    let rows = '';
    let n = 0;
    let nc = 0;
    Object.entries(text || {}).forEach(([key, value]) => {
      if (key === 'forbiddenChr') return;
      rows += row(key, value == null ? '' : value, text);
      if (key !== 'easyFormBuilder') n++;
      if (changed(text, key)) nc++;
    });
    return `<p class="efb efb-l10n-note" dir="auto">${T('l10nSaved', '')}</p>`
      + `<div class="efb efb-l10n-tools">`
      + `<input type="search" id="efbL10nSearch" class="efb form-control efb-rounded efb-l10n-search" placeholder="${T('l10nSearch', 'Search phrases')}" aria-label="${T('l10nSearch', 'Search phrases')}" autocomplete="off">`
      + `<label class="efb efb-l10n-only"><input type="checkbox" id="efbL10nOnly" class="efb form-check-input"> ${T('l10nChangedOnly', 'Show changed only')}</label>`
      + `<button type="button" id="efbL10nResetAll" class="efb btn btn-sm efb-l10n-resetall"${nc ? '' : ' disabled'}>${T('l10nResetAll', 'Reset all')}</button>`
      + (V().l10n && V().l10n.bk ? `<button type="button" id="efbL10nRestore" class="efb btn btn-link btn-sm efb-l10n-restore">${T('l10nRestore', 'Restore the phrases saved before the update')}</button>` : '')
      + `</div>`
      + `<p class="efb efb-l10n-count" id="efbL10nCount" dir="auto" role="status" aria-live="polite" data-total="${n}">${esc(counts(n, n, nc))}</p>`
      + `<p class="efb efb-l10n-done d-none" id="efbL10nDone" dir="auto" role="status"></p>`
      + `<p class="efb efb-l10n-empty d-none" id="efbL10nEmpty" dir="auto">${T('l10nNoMatch', 'No phrase matches your search.')}</p>`
      + `<div class="efb efb-l10n-rows">${rows}</div>`;
  }

  function counts(shown, total, nc) {
    return decode(fmt(T('l10nShown', '%1$s of %2$s phrases'), shown, total)) + ' \u00b7 ' + decode(fmt(T('l10nChangedN', 'Changed: %s'), nc));
  }

  /** Shows the rows that match the search (key, text or default) and "changed only"; updates the count. */
  function filter(box, text) {
    const q = norm((box.querySelector('#efbL10nSearch') || {}).value || '').toLowerCase();
    const only = !!(box.querySelector('#efbL10nOnly') || {}).checked;
    let shown = 0;
    let nc = 0;
    box.querySelectorAll('.efb-l10n-row').forEach((r) => {
      const k = r.dataset.key;
      if (k === 'easyFormBuilder') return;
      const ch = changed(text, k);
      if (ch) nc++;
      const hit = (!only || ch) && (!q || k.toLowerCase().includes(q) || norm(text[k]).toLowerCase().includes(q) || norm(base(k)).toLowerCase().includes(q));
      r.classList.toggle('d-none', !hit);
      if (hit) shown++;
    });
    const c = box.querySelector('#efbL10nCount');
    if (c) c.textContent = counts(shown, Number(c.dataset.total) || 0, nc);
    const e = box.querySelector('#efbL10nEmpty');
    if (e) e.classList.toggle('d-none', shown > 0);
    const all = box.querySelector('#efbL10nResetAll');
    if (all) all.disabled = nc === 0;
  }

  function mark(box, text, key) {
    const r = box.querySelector(`.efb-l10n-row[data-key="${key}"]`);
    if (r) r.classList.toggle('efb-l10n-changed', changed(text, key));
  }

  function reset(box, text, key) {
    const input = box.querySelector(`#efbLoc_${key}`);
    text[key] = base(key);
    if (input) {
      input.value = decode(base(key));
      if (typeof root.colorBorderChangerEfb === 'function') input.className = root.colorBorderChangerEfb(input.className, 'border-d');
    }
    mark(box, text, key);
  }

  /** Events of the list (delegated): typing marks the row, the search, "changed only", reset one, reset all. */
  function bind(box, text) {
    if (!box || box.dataset.efbL10n) return;
    box.dataset.efbL10n = '1';
    box.addEventListener('input', (e) => {
      const t = e.target;
      if (t.id === 'efbL10nSearch') return filter(box, text);
      if (t.dataset && t.dataset.key && t.classList.contains('efb-l10n-input')) {
        if (!/["'\\]/.test(t.value)) text[t.dataset.key] = t.value;
        mark(box, text, t.dataset.key);
        const c = box.querySelector('#efbL10nCount');
        if (c) filter(box, text);
      }
    });
    box.addEventListener('change', (e) => { if (e.target.id === 'efbL10nOnly') filter(box, text); });
    box.addEventListener('click', (e) => {
      const b = e.target.closest ? e.target.closest('button') : null;
      if (!b) return;
      if (b.classList.contains('efb-l10n-reset')) {
        reset(box, text, b.dataset.key);
        filter(box, text);
        const input = box.querySelector(`#efbLoc_${b.dataset.key}`);
        if (input && input.focus) input.focus();
      } else if (b.id === 'efbL10nResetAll') {
        Object.keys(changes(text)).forEach((k) => reset(box, text, k));
        filter(box, text);
        const d = box.querySelector('#efbL10nDone');
        if (d) { d.textContent = decode(T('l10nResetDone', 'All phrases are back to their defaults. Select Save to keep this.')); d.classList.remove('d-none'); }
      } else if (b.id === 'efbL10nRestore') {
        // Decision 23: the phrases as they were saved before the update moved them (the server's copy), after a confirm.
        if (!root.confirm(decode(T('l10nRestoreQ', 'Put back every phrase as it was saved before the update? Phrases you changed since then are replaced. The page reloads.')))) return;
        b.disabled = true;
        const d = box.querySelector('#efbL10nDone');
        const say = (m, bad) => { if (d) { d.textContent = decode(m); d.classList.toggle('efb-l10n-bad', !!bad); d.classList.remove('d-none'); } };
        const body = new URLSearchParams({ action: 'efb_l10n_restore', nonce: V().nonce || '' });
        fetch(V().ajax_url || '/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body })
          .then((r) => r.json().catch(() => ({})))
          .then((j) => {
            if (j && j.success) { say(T('l10nRestoreDone', 'The phrases saved before the update are back.')); setTimeout(() => root.location.reload(), 1200); return; }
            b.disabled = false;
            say((j && j.data && j.data.m) || T('l10nRestoreFail', 'The phrases could not be restored. Please try again.'), true);
          })
          .catch(() => { b.disabled = false; say(T('l10nRestoreFail', 'The phrases could not be restored. Please try again.'), true); });
      }
    });
  }

  root.efbL10nEfb = { norm, base, changed, changes, list, filter, bind, reset };
})(typeof window !== 'undefined' ? window : globalThis);
