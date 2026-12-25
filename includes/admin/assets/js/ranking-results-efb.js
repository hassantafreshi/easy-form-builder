/**
 * F05 phase 2: the results of a ranking question on the entries screen (forms with a ranking field).
 *
 * "Ranking results" opens a dialog with, per ranking question, a table of its choices: the Borda points (with a
 * bar), the average rank and how many answers ranked it, sorted by points (\Emsfb\Choices::ranking_results(),
 * AJAX efb_ranking_results_Emsfb, the ranking plan). "Download the results (CSV)" saves the same table.
 * The bars are drawn with CSS (no chart library); the numbers are in the table for screen readers.
 */
(function (root) {
  'use strict';
  /* efb_var.text holds esc_html__() output (an apostrophe arrives as &#039;): T() decodes it once; the markup escapes it
     once with esc(), and the CSV gets the plain text. A server message (res.data.m, esc_html__()) is decoded the same way. */
  const dec = (s) => String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
  const T = (k, fb) => { const v = root.efb_var && root.efb_var.text && root.efb_var.text[k]; return v ? dec(v) : fb; };
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const loc = () => String((root.efb_var && (root.efb_var.wp_lan || root.efb_var.language)) || 'en').replace('_', '-');
  const num = (n) => { if (n === null || n === undefined) return '—'; try { return new Intl.NumberFormat(loc(), { maximumFractionDigits: 2 }).format(n); } catch (e) { return String(n); } };
  // The entries screen keeps its form in EfbEntries.state.fid; the older list in form_ID_emsFormBuilder.
  const formId = () => Number((root.EfbEntries && root.EfbEntries.state && root.EfbEntries.state.fid) || (typeof form_ID_emsFormBuilder !== 'undefined' ? form_ID_emsFormBuilder : 0)) || 0;
  let last = [];

  /** The toolbar button (only for a form with a ranking question); small: the entries screen's head buttons. */
  function efb_rank_btn_efb(small) {
    const ids = ((root.efb_var && root.efb_var.choices && root.efb_var.choices.rank_forms) || []).map(Number);
    if (ids.indexOf(formId()) === -1) return '';
    const label = esc(T('rnkResults', 'Ranking results'));
    return `<button type="button" class="efb btn efb ${small === true ? 'btn-sm btn-outline-secondary' : 'btn-outline-pink mt-2 mx-1'}" id="efbRankResultsBtn" aria-label="${label}" onclick="if (typeof efb_gate_efb !== 'function' || efb_gate_efb('field:ranking', {fallback:'free_plus', origin:'responses', opener:this})) efb_rank_results_efb()"><i class="efb bi-sort-numeric-down mx-2" aria-hidden="true"></i><span class="efb d-none d-sm-inline">${label}</span></button>`;
  }

  /** One question: heading, the number of answers and the table with its bars. */
  function card(f, n) {
    const max = Math.max(1, ...f.borda);
    const rows = f.labels.map((l, i) => `<tr>
        <th scope="row" class="efb fw-normal" dir="auto">${esc(l)}</th>
        <td class="efb efb-rank-res-pts"><span class="efb efb-rank-res-bar" aria-hidden="true" style="inline-size:${Math.round((f.borda[i] / max) * 100)}%"></span><span class="efb">${num(f.borda[i])}</span></td>
        <td class="efb">${num(f.avg[i])}</td>
        <td class="efb">${num(f.ranked[i])}</td>
      </tr>`).join('');
    return `<section class="efb efb-rank-res mb-4" aria-labelledby="efbRankRes${n}">
      <h3 class="efb fs-6 fw-bold mb-1" id="efbRankRes${n}" dir="auto">${esc(f.field_name)}</h3>
      <p class="efb fs-7 text-muted mb-2">${esc((root.efb_n_efb ? dec(root.efb_n_efb('rnkAnswers', f.total, '%s answer', '%s answers')) : T('rnkAnswers', '%s answers')).replace('%s', num(f.total)))}</p>
      ${f.total ? `<div class="efb table-responsive"><table class="efb table table-sm efb-rank-res-table">
        <thead><tr><th scope="col">${esc(T('rnkChoice', 'Choice'))}</th><th scope="col">${esc(T('rnkBorda', 'Points'))}</th><th scope="col">${esc(T('rnkAvg', 'Average rank'))}</th><th scope="col">${esc(T('rnkTimes', 'Ranked by'))}</th></tr></thead>
        <tbody>${rows}</tbody></table></div>` : `<p class="efb fs-7">${esc(T('rnkNone', 'No ranking answers yet.'))}</p>`}
    </section>`;
  }

  /** The CSV of the results (one line per choice), safe against formula injection. */
  function csv(fields) {
    const cell = (v) => {
      let s = v === null || v === undefined ? '' : String(v);
      s = root.csvNeutralizeFormula_EFB ? root.csvNeutralizeFormula_EFB(s) : /^[=+\-@\t\r]/.test(s) ? "'" + s : s;
      return /[",\n\r;]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
    };
    const lines = [[T('rnkResults', 'Ranking results'), T('rnkChoice', 'Choice'), T('rnkBorda', 'Points'), T('rnkAvg', 'Average rank'), T('rnkTimes', 'Ranked by')].map(cell).join(',')];
    fields.forEach((f) => f.labels.forEach((l, i) => lines.push([f.field_name, l, f.borda[i], f.avg[i] === null ? '' : f.avg[i], f.ranked[i]].map(cell).join(','))));
    return '﻿' + lines.join('\r\n') + '\r\n';
  }
  function efb_rank_csv_efb() {
    const blob = new Blob([csv(last)], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'ranking-results-' + formId() + '.csv';
    document.body.appendChild(a);
    a.click();
    setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  function css() {
    if (document.getElementById('efbRankResCss')) return;
    const st = document.createElement('style');
    st.id = 'efbRankResCss';
    st.textContent = '.efb-rank-res-pts{min-inline-size:9rem}.efb-rank-res-bar{display:inline-block;block-size:.65rem;max-inline-size:70%;min-inline-size:2px;background:#202a8d;border-radius:3px;margin-inline-end:.4rem;vertical-align:middle}@media (forced-colors:active){.efb-rank-res-bar{background:CanvasText}}';
    document.head.appendChild(st);
  }
  function efb_rank_results_efb() {
    css();
    const url = (root.efb_var && root.efb_var.ajax_url) || (typeof ajaxurl !== 'undefined' ? ajaxurl : '');
    const nonce = typeof _efb_nonce_ !== 'undefined' ? _efb_nonce_ : (root.efb_var && root.efb_var.nonce);
    const body = `<div class="efb" id="efbRankResBox" dir="${Number(root.efb_var && root.efb_var.rtl) === 1 ? 'rtl' : 'ltr'}">${typeof efbLoadingCard === 'function' ? efbLoadingCard('', 4) : ''}</div>`;
    if (typeof show_modal_efb === 'function') {
      const painted = show_modal_efb(body, esc(T('rnkResults', 'Ranking results')), 'bi-sort-numeric-down', 'chart', { flow: 'chart' });
      if (painted && typeof state_modal_show_efb === 'function') state_modal_show_efb(1);
    }
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'efb_ranking_results_Emsfb', nonce, form_id: String(formId()) }) })
      .then((r) => r.json())
      .then((res) => {
        const box = document.getElementById('efbRankResBox');
        const fields = res && res.success && res.data && Array.isArray(res.data.fields) ? res.data.fields : null;
        if (!box) return fields;
        if (!fields) { box.innerHTML = `<p class="efb text-danger" role="alert">${esc((res && res.data && res.data.m && dec(res.data.m)) || T('somethingWentWrongPleaseRefresh', 'Something went wrong.'))}</p>`; return null; }
        last = fields;
        box.innerHTML = (fields.length ? fields.map(card).join('') : `<p class="efb">${esc(T('rnkNone', 'No ranking answers yet.'))}</p>`)
          + `<p class="efb fs-8 text-muted" dir="auto">${esc(T('rnkHow', ''))}</p>`
          + (fields.some((f) => f.total) ? `<button type="button" class="efb btn btn-primary btn-sm" id="efbRankCsvBtn" onclick="efb_rank_csv_efb()"><i class="efb bi-download mx-1" aria-hidden="true"></i>${esc(T('rnkCsv', 'Download the results (CSV)'))}</button>` : '');
        return fields;
      })
      .catch(() => null);
  }

  root.efb_rank_btn_efb = efb_rank_btn_efb;
  // The entries screen (entries-efb.js) draws its head buttons from EfbEntries.headButtons.
  root.EfbEntries = root.EfbEntries || {};
  root.EfbEntries.headButtons = root.EfbEntries.headButtons || [];
  if (!root.EfbEntries.headButtons.some((f) => f.efbRank)) { const hb = () => efb_rank_btn_efb(true); hb.efbRank = true; root.EfbEntries.headButtons.push(hb); }
  root.efb_rank_results_efb = efb_rank_results_efb;
  root.efb_rank_csv_efb = efb_rank_csv_efb;
  root.EfbRankResults = { card, csv };
  if (typeof module !== 'undefined' && module.exports) module.exports = { card, csv };
})(typeof window !== 'undefined' ? window : globalThis);
