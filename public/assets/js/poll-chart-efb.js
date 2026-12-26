
/* R7 C4: a count in the page language's digits (Persian on fa / ckb / ps / ur, Arabic-Indic on ar, else 0-9). */
function efbPollNum(n, frac) {
  const l = String(document.documentElement.lang || 'en').toLowerCase(), nu = /^ar/.test(l) ? 'arab' : /^(fa|ckb|ps|ur)/.test(l) ? 'arabext' : 'latn';
  try { return new Intl.NumberFormat(l + '-u-nu-' + nu, { maximumFractionDigits: frac || 0 }).format(n); } catch (e) { return String(n); }
}

/* A stored text for markup: escaped once (an entity that is there stays). */
function efbPollEsc(s) { return String(s == null ? '' : s).replace(/&(?!(?:#\d+|#x[\da-f]+|[a-z][\da-z]*);)/gi, '&amp;').replace(/[<>"'`]/g, (c) => '&#' + c.charCodeAt(0) + ';'); }

function renderSurveyResultsChart(data, container, formId) {
  if (!data.survey_results || data.survey_results.length === 0) return;

  const defaultChartType = data.survey_chart_type;
  const efbPCT = (typeof efbPollChart !== 'undefined' && efbPollChart.text) ? efbPollChart.text : {};
  const results = data.survey_results;
  const labels = data.survey_labels || { title: 'Survey Results', responses: 'Responses' };

  // The number of entries (n, sent by the server), not the sum of every question's answers; an older server sends no n:
  // the largest question total is then the closest count of people.
  const withN = results.find((r) => r && Number.isFinite(Number(r.n)) && r.n !== null && r.n !== '');
  const totalResponses = withN ? Number(withN.n) : results.reduce((m, r) => Math.max(m, Number(r.total || r.count || 0)), 0);

  const chartContainer = document.createElement('div');
  chartContainer.className = 'efb survey-results-container mt-4 p-3';
  chartContainer.innerHTML = `
    <div class="efb survey-results-header text-center mb-4" dir="auto">
      <h4 class="efb fs-5 text-darkb" dir="auto"><i class="efb bi-bar-chart-line me-2"></i>${labels.title}</h4>
      <p class="efb text-muted fs-7">${labels.responses}: ${efbPollNum(totalResponses)}</p>
    </div>
    <div class="efb survey-charts-wrapper" id="survey-charts-${formId}"></div>
  `;
  container.appendChild(chartContainer);

  const chartsWrapper = document.getElementById(`survey-charts-${formId}`);

  const colors = [
    'rgba(32, 42, 141, 0.8)',
    'rgba(255, 75, 147, 0.8)',
    'rgba(75, 192, 192, 0.8)',
    'rgba(255, 159, 64, 0.8)',
    'rgba(153, 102, 255, 0.8)',
    'rgba(255, 99, 132, 0.8)',
    'rgba(54, 162, 235, 0.8)',
    'rgba(255, 206, 86, 0.8)',
    'rgba(75, 192, 192, 0.8)',
    'rgba(199, 199, 199, 0.8)'
  ];

  const npsColors = {
    detractors: 'rgba(239, 68, 68, 0.8)',
    passives: 'rgba(251, 191, 36, 0.8)',
    promoters: 'rgba(34, 197, 94, 0.8)'
  };
  const valj_efb = get_structure_by_form_id_efb(formId);
  const chartTypeform_efb = valj_efb && valj_efb[0].hasOwnProperty('survey_chart_type') ? valj_efb[0].survey_chart_type : 'null';
  results.forEach((result, index) => {
    const chartId = `survey-chart-${formId}-${index}`;
    const chartDiv = document.createElement('div');
    chartDiv.className = 'efb survey-chart-item mb-4 p-3 bg-light rounded-3';

    // Keep special renderers for advanced result types, otherwise honor selected form chart type.

    let chartType = chartTypeform_efb!= 'null'  ? chartTypeform_efb : defaultChartType;
    // What the question measured decides: a matrix has rows, a number or a text only figures (no labels to draw).
    const drawable = Array.isArray(result.labels);
    if (Array.isArray(result.rows) && !drawable) chartType = 'matrix';
    else if (!drawable) chartType = 'stats';
    else if ((chartType === 'matrix' && !result.rows) || (chartType === 'nps' && result.nps_score === undefined)) chartType = 'bar';
    if (result.total === undefined) result.total = result.count;

    if (result.category === 'ranking') {
      // F05 phase 2: a ranking question is a table of points and average rank (with CSS bars), whatever the chart type.
      chartDiv.innerHTML = renderRankingCard(result);
      chartsWrapper.appendChild(chartDiv);
    } else if (chartType === 'stats') {
      chartDiv.innerHTML = renderStatsCard(result);
      chartsWrapper.appendChild(chartDiv);
    } else if (chartType === 'nps') {
      chartDiv.innerHTML = renderNPSCard(result, npsColors, chartId);
      chartsWrapper.appendChild(chartDiv);
      const npsChartId = `${chartId}-nps`;
      if (typeof Chart === 'undefined') {
        loadChartJS(() => createNPSChart(npsChartId, result, npsColors));
      } else {
        createNPSChart(npsChartId, result, npsColors);
      }
    } else if (chartType === 'matrix') {
      chartDiv.innerHTML = renderMatrixCard(result, colors, chartId);
      chartsWrapper.appendChild(chartDiv);
      const matrixChartId = `${chartId}-matrix`;
      if (typeof Chart === 'undefined') {
        loadChartJS(() => createMatrixChart(matrixChartId, result, colors));
      } else {
        createMatrixChart(matrixChartId, result, colors);
      }
    } else {
      let extraInfo = '';
      if (result.average !== undefined) {
        extraInfo = `<p class="efb text-muted fs-7 text-center mb-2">${efbPCT.pcAverage || 'Average'}: ${efbPollNum(result.average, 2)}</p>`;
      }
      chartDiv.innerHTML = `
        <h5 class="efb fs-6 mb-3 text-center" dir="auto">${efbPollEsc(result.field_name)}</h5>
        ${extraInfo}
        <canvas id="${chartId}" style="max-height: 300px;" aria-hidden="true"></canvas>
        ${efbPollTable(result)}
      `;
      chartsWrapper.appendChild(chartDiv);

      if (typeof Chart === 'undefined') {
        loadChartJS(() => createChart(chartId, chartType, result, colors));
      } else {
        createChart(chartId, chartType, result, colors);
      }
    }
  });
}

/**
 * QA r10 A3: what the chart draws, for a screen reader (a canvas has no text): a table that only they read, its caption
 * the question, one row per choice with its count and share, in the page's digits. The canvas is aria-hidden.
 */
function efbPollTable(result) {
  const t = (typeof efbPollChart !== 'undefined' && efbPollChart.text) ? efbPollChart.text : {};
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const total = Number(result.total) || 0;
  const rows = (result.labels || []).map((l, i) => {
    const v = Number((result.data || [])[i]) || 0;
    return `<tr><th scope="row" dir="auto">${esc(l)}</th><td>${efbPollNum(v)} (${efbPollNum(total > 0 ? Math.round((v / total) * 1000) / 10 : 0, 1)}%)</td></tr>`;
  }).join('');
  return `<div class="efb visually-hidden visually-hidden-efb"><table><caption dir="auto">${esc(result.field_name)}</caption>
    <thead><tr><th scope="col">${esc(t.rnkChoice || 'Choice')}</th><th scope="col">${esc(t.pcResponses || 'Responses')}</th></tr></thead><tbody>${rows}</tbody></table></div>`;
}

/** F05 phase 2: the results of a ranking question (Choices::ranking_stats): choice, points, average rank, ranked by. */
function renderRankingCard(result) {
  const t = (typeof efbPollChart !== 'undefined' && efbPollChart.text) ? efbPollChart.text : {};
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const lang = document.documentElement.lang || undefined;
  const num = (n) => { if (n === null || n === undefined) return '—'; try { return new Intl.NumberFormat(lang, { maximumFractionDigits: 2 }).format(n); } catch (e) { return String(n); } };
  const max = Math.max(1, ...(result.borda || [0]));
  // A phone (375 px) leaves the card about 240 px: below 320 px of card the rows stack (the choice and its bar on one
  // line, its three numbers under it, each with its own heading); a very long choice still scrolls inside the box.
  const hd = [esc(t.rnkChoice || 'Choice'), esc(t.rnkBorda || 'Points'), esc(t.rnkAvg || 'Average rank'), esc(t.rnkTimes || 'Ranked by')];
  const rows = (result.labels || []).map((l, i) => `<tr><th scope="row" class="efb fw-normal" dir="auto">${esc(l)}
    <span class="efb efb-rank-res-bar" aria-hidden="true" style="display:block;block-size:.45rem;min-inline-size:2px;inline-size:${Math.round((result.borda[i] / max) * 100)}%;background:rgba(32, 42, 141, 0.8);border-radius:3px;margin-block-start:.2rem"></span></th>
    <td class="efb" data-label="${hd[1]}">${num(result.borda[i])}</td><td class="efb" data-label="${hd[2]}">${num(result.avg[i])}</td><td class="efb" data-label="${hd[3]}">${num(result.ranked[i])}</td></tr>`).join('');
  return `<style>.efb-rank-res{container-type:inline-size;overflow-x:auto;-webkit-overflow-scrolling:touch;max-inline-size:100%}
    .efb-rank-res table{inline-size:100%;font-size:max(.875rem,14px)}.efb-rank-res th[scope=row]{overflow-wrap:break-word}.efb-rank-res td{white-space:nowrap}
    .efb-rank-res:not(._._._._._) :is(table,thead,tbody,tr,th,td){background:transparent;color:#212529}
    @container (max-width:320px){.efb-rank-res thead{position:absolute;inline-size:1px;block-size:1px;overflow:hidden;clip-path:inset(50%)}
    .efb-rank-res tr{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));border-block-end:1px solid #dee2e6;padding-block:.25rem}
    .efb-rank-res th[scope=row]{grid-column:1/-1;border:0}.efb-rank-res td{border:0;white-space:normal}
    .efb-rank-res td::before{content:attr(data-label);display:block;font-size:max(.75rem,12px);color:#5c636a}}</style>
    <h5 class="efb fs-6 mb-3 text-center" dir="auto">${esc(result.field_name)}</h5>
    <div class="efb table-responsive efb-rank-res"><table class="efb table table-sm mb-0">
    <thead><tr><th scope="col">${hd[0]}</th><th scope="col">${hd[1]}</th><th scope="col">${hd[2]}</th><th scope="col">${hd[3]}</th></tr></thead>
    <tbody>${rows}</tbody></table></div>`;
}

function renderStatsCard(result) {
  const efbPCT = (typeof efbPollChart !== 'undefined' && efbPollChart.text) ? efbPollChart.text : {};
  const isNumeric = result.category === 'numeric';
  // count (number, text) or total (choice)
  const responses = result.count !== undefined ? result.count : (result.total !== undefined ? result.total : 0);
  let statsHtml = `
    <h5 class="efb fs-6 mb-3 text-center" dir="auto">${efbPollEsc(result.field_name)}</h5>
    <div class="efb stats-grid d-flex flex-wrap justify-content-center gap-3">
      <div class="efb stat-item text-center p-2 bg-white rounded">
        <div class="efb fs-4 text-primary fw-bold">${efbPollNum(responses)}</div>
        <div class="efb fs-7 text-muted">${efbPCT.pcResponses || 'Responses'}</div>
      </div>
  `;

  if (isNumeric) {
    statsHtml += `
      <div class="efb stat-item text-center p-2 bg-white rounded">
        <div class="efb fs-4 text-success fw-bold">${efbPollNum(result.average, 2)}</div>
        <div class="efb fs-7 text-muted">${efbPCT.pcAverage || 'Average'}</div>
      </div>
      <div class="efb stat-item text-center p-2 bg-white rounded">
        <div class="efb fs-4 text-info fw-bold">${efbPollNum(result.min, 2)}</div>
        <div class="efb fs-7 text-muted">${efbPCT.pcMin || 'Min'}</div>
      </div>
      <div class="efb stat-item text-center p-2 bg-white rounded">
        <div class="efb fs-4 text-warning fw-bold">${efbPollNum(result.max, 2)}</div>
        <div class="efb fs-7 text-muted">${efbPCT.pcMax || 'Max'}</div>
      </div>
    `;
  } else if (result.avg_length !== undefined) { // text only
    statsHtml += `
      <div class="efb stat-item text-center p-2 bg-white rounded">
        <div class="efb fs-4 text-info fw-bold">${efbPollNum(result.avg_length || 0)}</div>
        <div class="efb fs-7 text-muted">${efbPCT.pcAvgLength || 'Avg Length'}</div>
      </div>
    `;
  }

  statsHtml += '</div>';
  return statsHtml;
}

// QA r12 V4: the canvas id is the one the chart is drawn into ("<chartId>-nps", unique per form and question), not
// "<field_id>-nps", which no chart looked for (the NPS bars were never drawn) and repeats when two forms share a field id.
function renderNPSCard(result, npsColors, chartId) {
  const npsScore = result.nps_score || 0;
  const scoreClass = npsScore >= 50 ? 'text-success' : (npsScore >= 0 ? 'text-warning' : 'text-danger');

  return `
    <h5 class="efb fs-6 mb-3 text-center" dir="auto">${efbPollEsc(result.field_name)}</h5>
    <div class="efb nps-score-display text-center mb-3">
      <div class="efb fs-1 fw-bold ${scoreClass}">${npsScore}</div>
      <div class="efb fs-7 text-muted">Net Promoter Score</div>
    </div>
    <div class="efb nps-breakdown d-flex justify-content-around mb-3">
      <div class="efb text-center">
        <div class="efb fs-5 fw-bold" style="color: ${npsColors.detractors}">${result.detractors || 0}</div>
        <div class="efb fs-7">Detractors (0-6)</div>
      </div>
      <div class="efb text-center">
        <div class="efb fs-5 fw-bold" style="color: ${npsColors.passives}">${result.passives || 0}</div>
        <div class="efb fs-7">Passives (7-8)</div>
      </div>
      <div class="efb text-center">
        <div class="efb fs-5 fw-bold" style="color: ${npsColors.promoters}">${result.promoters || 0}</div>
        <div class="efb fs-7">Promoters (9-10)</div>
      </div>
    </div>
    <canvas id="${chartId || result.field_id}-nps" style="max-height: 200px;" aria-hidden="true"></canvas>
  `;
}

// QA r12 V4: as renderNPSCard, the canvas id is "<chartId>-matrix", the id createMatrixChart draws into.
function renderMatrixCard(result, colors, chartId) {
  const t = (typeof efbPollChart !== 'undefined' && efbPollChart.text) || {};
  let rowsHtml = '';
  (result.rows || []).forEach((row, i) => {
    const color = colors[i % colors.length];
    rowsHtml += `
      <div class="efb matrix-row d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 mb-2 bg-white rounded">
        <span class="efb text-break" dir="auto">${efbPollEsc(row.name)}</span>
        <span class="efb small"><span aria-hidden="true" style="display:inline-block;inline-size:.65rem;block-size:.65rem;border-radius:50%;background:${color}"></span>
          ${t.pcAverage || 'Average'}: <b>${efbPollNum(row.average, 2)}</b> · ${t.pcResponses || 'Responses'}: ${efbPollNum(row.count)}</span>
      </div>
    `;
  });

  return `
    <h5 class="efb fs-6 mb-3 text-center" dir="auto">${efbPollEsc(result.field_name)}</h5>
    <div class="efb matrix-rows mb-3">${rowsHtml}</div>
    <canvas id="${chartId || result.field_id}-matrix" style="max-height: 300px;" aria-hidden="true"></canvas>
  `;
}

function createNPSChart(canvasId, result, npsColors) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return;

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: result.labels,
      datasets: [{
        label: 'Responses',
        data: result.data,
        backgroundColor: result.labels.map((_, i) => {
          if (i <= 6) return npsColors.detractors;
          if (i <= 8) return npsColors.passives;
          return npsColors.promoters;
        }),
        borderWidth: 1
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
    }
  });
}

function createMatrixChart(canvasId, result, colors) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return;

  const rows = result.rows || [], rtl = getComputedStyle(ctx).direction === 'rtl';
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: rows.map(r => r.name),
      datasets: [{
        label: 'Average Score',
        data: rows.map(r => r.average),
        backgroundColor: colors.slice(0, rows.length),
        borderWidth: 1
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      plugins: { legend: { display: false } },
      scales: { x: { beginAtZero: true, max: 5, reverse: rtl, ticks: { stepSize: 1, callback: (v) => efbPollNum(v) } }, y: { position: rtl ? 'right' : 'left' } }
    }
  });
}

function loadChartJS(callback) {
  if (typeof Chart !== 'undefined') {
    callback();
    return;
  }
  const script = document.createElement('script');
  /* SEC-02: the plugin's copy of Chart.js (bundled by the release build); the pinned CDN file only on a copy of the
     plugin without it (a development checkout). */
  const local = typeof efbPollChart === 'object' && efbPollChart && typeof efbPollChart.chartjs === 'string' ? efbPollChart.chartjs : '';
  script.src = local || 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
  script.onload = callback;
  document.head.appendChild(script);
}

function createChart(canvasId, chartType, result, colors) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return;
  // QA r6 G3-2: on a phone the bars lie down, every choice in full on its own row; RTL and the page's digits.
  const bar = chartType !== 'pie', rtl = getComputedStyle(ctx).direction === 'rtl';
  // R7 C4: a choice wraps by its drawn width (Chart.js gives the label column at most half the chart), a too long word is broken.
  // R8 B5: a Persian / Arabic word is never cut with a hyphen (it would change the letters' joined shapes): it may break
  // only after a zero-width non-joiner, else it stays whole.
  const lines = (c, max, s) => {
    const fits = (t) => c.measureText(t).width <= max;
    return String(s).split(/\s+/).reduce((l, w) => {
      const k = l.length - 1;
      if (k >= 0 && fits(l[k] + ' ' + w)) { l[k] += ' ' + w; return l; }
      if (/[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/.test(w)) {
        w.split(/(?<=\u200c)/).forEach((p) => { const j = l.length - 1; if (j >= 0 && /\u200c$/.test(l[j]) && fits(l[j] + p)) l[j] += p; else l.push(p); });
        return l;
      }
      while (!fits(w) && w.length > 2) { let i = w.length - 1; while (i > 1 && !fits(w.slice(0, i) + '-')) i--; l.push(w.slice(0, i) + '-'); w = w.slice(i); }
      l.push(w); return l;
    }, []);
  };
  const wrap = function (s) {
    const c = this.chart.ctx;
    c.font = Chart.helpers.toFont(this.options.ticks.font).string;
    return lines(c, Math.max(48, this.chart.width / 2 - 14), s);
  };
  const f = Chart.helpers.toFont(Chart.defaults.font), m = document.createElement('canvas').getContext('2d');
  m.font = f.string;
  // R9 A3: upright columns only while every choice fits its own column (no word wider than it, at most 3 lines);
  // else, at any width, the bars lie down as on a phone and the chart grows with the labels (nothing overlaps or is cut).
  const col = (ctx.parentElement.clientWidth - 40) / Math.max(1, result.labels.length) - 12;
  const upright = (s) => { const l = lines(m, Math.max(40, col), s); return l.length <= 3 && l.every((x) => m.measureText(x).width <= col); };
  const narrow = bar && (ctx.parentElement.clientWidth < 420 || !result.labels.every(upright));
  if (narrow) {
    // R8 B5: the rows (all of one height on a category axis) are as tall as the longest choice's wrapped lines, so a
    // long choice never runs into the next one.
    const box = document.createElement('div');
    ctx.removeAttribute('style');
    ctx.before(box);
    box.appendChild(ctx);
    const max = Math.max(48, box.clientWidth / 2 - 14);
    const row = Math.max(36, Math.max(1, ...result.labels.map((s) => lines(m, max, s).length)) * f.lineHeight + 10);
    box.style.cssText = 'position:relative;height:' + Math.ceil(result.labels.length * row + 48) + 'px';
  }
  const count = { callback: (v) => efbPollNum(v) };

  const chartConfig = {
    type: chartType === 'pie' ? 'pie' : 'bar',
    data: {
      labels: result.labels,
      datasets: [{
        label: result.field_name,
        data: result.data,
        backgroundColor: colors.slice(0, result.labels.length),
        borderColor: colors.slice(0, result.labels.length).map(c => c.replace('0.8', '1')),
        borderWidth: 1,
        maxBarThickness: narrow ? 28 : undefined
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: !narrow,
      indexAxis: narrow ? 'y' : 'x',
      locale: document.documentElement.lang || undefined,
      plugins: {
        legend: {
          display: chartType === 'pie',
          position: 'bottom',
          rtl: rtl
        },
        tooltip: {
          rtl: rtl,
          callbacks: {
            label: function(context) {
              const total = result.total;
              const value = context.raw;
              const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
              return `${context.label}: ${efbPollNum(value)} (${efbPollNum(Number(percentage), 1)}%)`;
            }
          }
        }
      },
      scales: narrow ? {
        x: { beginAtZero: true, reverse: rtl, ticks: Object.assign({ precision: 0 }, count) },
        y: { position: rtl ? 'right' : 'left', ticks: { autoSkip: false, callback: function (v) { return wrap.call(this, this.getLabelForValue(v)); } } }
      } : chartType === 'bar' ? {
        // R8 B5: upright, each choice wrapped to its own column (a slanted long choice was cut at the chart's edge).
        x: { reverse: rtl, ticks: { autoSkip: false, maxRotation: 0, callback: function (v) {
          const c = this.chart.ctx;
          c.font = Chart.helpers.toFont(this.options.ticks.font).string;
          return lines(c, Math.max(40, this.chart.width / Math.max(1, result.labels.length) - 12), this.getLabelForValue(v));
        } } },
        y: {
          beginAtZero: true,
          ticks: Object.assign({ stepSize: 1 }, count)
        }
      } : {}
    }
  };

  new Chart(ctx, chartConfig);
}
