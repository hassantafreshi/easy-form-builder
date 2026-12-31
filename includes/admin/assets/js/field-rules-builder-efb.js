/**
 * F03 in the builder: the field-rule controls of text-like fields (settings panel), their handlers
 * and the canvas preview. Spec: docs/feature-gaps/F03-text-validation.fa.md (§6).
 *
 * Every key lives on the field row as a string ('' = not set) and is checked again on the server
 * (sanitize_obj_msg_efb → Field_Rules::sanitize_key); these controls write valj_efb directly with
 * the same rules (EfbRules.sanitizeKey, public/assets/js/field-rules-efb.js), without
 * change_el_edit_Efb (which refuses the characters a pattern needs and runs on a timer).
 * efbBuilderApi.setFieldRules() uses the same rules.
 */
(function (root) {
  'use strict';

  /* efb_var.text holds esc_html__() output (an apostrophe arrives as &#039;); this file escapes once where it writes
     (esc() / textContent), so a phrase is decoded once here and never shows an entity. */
  const decT = (s) => String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
  const T = (k, fb) => {
    try { if (root.efb_var && root.efb_var.text && root.efb_var.text[k]) return decT(root.efb_var.text[k]); } catch (e) {}
    return fb;
  };
  /* The phrases EfbRules.message() / counterText() read, decoded once (they return them as given). */
  const TX = (keys) => { const o = {}; keys.forEach((k) => { o[k] = T(k, ''); }); return o; };
  const esc = (v) => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  const R = () => root.EfbRules || (typeof EfbRules !== 'undefined' ? EfbRules : null);
  const icon = () => (typeof iconMarginGlobal !== 'undefined' ? iconMarginGlobal : 'me-1');

  function rowById(dataId) {
    if (typeof valj_efb === 'undefined') return null;
    if (dataId === 'formSet') return valj_efb[0] || null;
    const i = valj_efb.findIndex((x) => x && x.dataId == dataId);
    return i > 0 ? valj_efb[i] : null;
  }
  function plan(part) {
    const cap = root.efb_var && root.efb_var.capabilities && root.efb_var.capabilities.features;
    const key = { unique: 'setting:field_unique', pattern: 'setting:field_pattern', domains: 'setting:field_email_domains', strength: 'setting:field_password_strength', messages: 'setting:field_rule_messages' }[part];
    if (!key) return true;
    if (typeof efb_capability_available_efb === 'function') { try { return efb_capability_available_efb(key, isPaid()); } catch (e) {} }
    if (cap && cap[key]) return !!cap[key].available_now;
    return isPaid();
  }
  function isPaid() {
    return (typeof pro_efb !== 'undefined' && pro_efb === true) || !!(root.efb_var && (root.efb_var.pro == '1' || root.efb_var.pro === 1 || root.efb_var.pro === true));
  }
  function gem(part) {
    if (plan(part)) return '';
    const cap = { unique: 'setting:field_unique', pattern: 'setting:field_pattern', domains: 'setting:field_email_domains', strength: 'setting:field_password_strength', messages: 'setting:field_rule_messages' }[part];
    return ` <a type="button" role="button" tabindex="0" class="efb pro-version-efb efb-fr-gem" data-cap="${cap}" onclick="efb_fr_gem_efb(this)" title="${esc(T('upgTipFreePlus', 'Free Plus'))}" aria-label="${esc(T('upgTipFreePlus', 'Free Plus'))}"><i class="efb bi-gem text-light" aria-hidden="true"></i></a>`;
  }
  const lock = (part) => (part && !plan(part) ? ' disabled aria-disabled="true"' : '');

  /* --- controls */
  function textEl(r, idset, id, key, label, opts) {
    opts = opts || {};
    const v = r && typeof r[key] === 'string' ? r[key] : '';
    return `<div class="efb mt-2 mb-1 ${opts.wrap || ''}">
      <label for="${id}" class="efb mb-1 fs-7">${esc(label)}${opts.plan ? gem(opts.plan) : ''}</label>
      <input type="text" maxlength="${opts.max || 200}" class="efb form-control efb h-d-efb border-d rounded-4 efb-fr" id="${id}" data-id="${esc(idset)}" data-key="${key}" value="${esc(v)}" placeholder="${esc(opts.placeholder || '')}" ${opts.dir ? `dir="${opts.dir}"` : ''} onchange="efb_fr_change_efb(this)"${opts.plan ? lock(opts.plan) : ''}>
      ${opts.help ? `<small class="efb form-text text-muted d-block mt-1 fs-8" id="${id}Help">${opts.help}</small>` : ''}
    </div>`;
  }
  function numEl(r, idset, id, key, label, opts) {
    opts = opts || {};
    const v = r && r[key] !== undefined && r[key] !== '0' ? String(r[key]) : '';
    return `<div class="efb mt-2 mb-1 ${opts.wrap || ''}">
      <label for="${id}" class="efb mb-1 fs-7">${esc(label)}${opts.plan ? gem(opts.plan) : ''}</label>
      <input type="text" inputmode="numeric" maxlength="6" class="efb form-control efb h-d-efb border-d rounded-4 efb-fr" id="${id}" data-id="${esc(idset)}" data-key="${key}" value="${esc(v)}" onchange="efb_fr_change_efb(this)"${opts.plan ? lock(opts.plan) : ''}>
    </div>`;
  }
  function selEl(r, idset, id, key, label, options, dflt, opts) {
    opts = opts || {};
    const cur = r && typeof r[key] === 'string' && r[key] !== '' ? r[key] : dflt;
    return `<div class="efb mt-2 mb-1 ${opts.wrap || ''}">
      <label for="${id}" class="efb mb-1 fs-7">${esc(label)}${opts.plan ? gem(opts.plan) : ''}</label>
      <select class="efb form-select efb border-d rounded-4 efb-fr" id="${id}" data-id="${esc(idset)}" data-key="${key}" onchange="efb_fr_change_efb(this)"${opts.plan ? lock(opts.plan) : ''}>
        ${options.map((o) => `<option value="${esc(o[0])}" ${cur === o[0] ? 'selected' : ''}>${esc(o[1])}</option>`).join('')}
      </select>
    </div>`;
  }
  function toggleEl(r, idset, id, key, label, opts) {
    opts = opts || {};
    const R_ = R();
    const active = R_ ? R_.on(r, key, !!opts.dflt) : false;
    return `<div class="efb mx-1 my-2 efb ${opts.wrap || ''}">
      <button type="button" id="${id}" data-id="${esc(idset)}" data-key="${key}" class="efb mx-0 btn h-s-efb btn-toggle efb-fr ${active ? 'active' : ''}" aria-pressed="${active ? 'true' : 'false'}" autocomplete="off" onclick="efb_fr_change_efb(this)"${opts.plan ? lock(opts.plan) : ''}>
      <div class="efb handle"></div>
      </button>
      <label class="efb form-check-label fs-7" for="${id}">${esc(label)}${opts.plan ? gem(opts.plan) : ''}</label>
      ${opts.help ? `<small class="efb form-text text-muted d-block fs-8 mx-2">${opts.help}</small>` : ''}
    </div>`;
  }

  /* --- sections */

  /** The rules whose message the owner may write for this field (placeholder = the default text). */
  function msgRules(r) {
    const R_ = R();
    if (!R_ || !r) return [];
    const out = [];
    if (R_.typeOk(r, 'length')) out.push(['minlen', 'tvMinLen_'], ['maxlen', 'tvMaxLen_']);
    if (['text', 'tel', 'postalcode'].includes(r.type)) out.push(['format', 'mskFormat_']);
    if (R_.typeOk(r, 'words')) out.push(['words', 'tvMinWords_']);
    if (R_.typeOk(r, 'pattern')) out.push(['pattern', 'tvPattern_']);
    if (R_.typeOk(r, 'domain')) out.push(['domain', 'tvDomAllow_']);
    if (R_.typeOk(r, 'unique')) out.push(['unique', 'tvUnique_']);
    if (r.type === 'password') out.push(['mismatch', 'tvPwMismatch_'], ['strength', 'tvPwWeak_']); // an e-mail field gets mismatch with F02's "type it twice"
    return out;
  }

  /** "Error messages": one box per rule of this field (spec §6 ruleMsgEls), Free Plus like the required message. */
  function efbFieldRulesMsgEls(indx, idset) {
    if (typeof valj_efb === 'undefined' || !valj_efb[indx]) return '';
    const r = valj_efb[indx];
    const rules = msgRules(r);
    if (!rules.length) return '<!-- F03: no rule messages for this field -->';
    const R_ = R();
    const name = typeof r.name === 'string' ? r.name : '';
    const boxes = rules.map(([rule, key]) => {
      const n = { minlen: r.milen, maxlen: r.mlen, words: r.wmin || r.wmax }[rule];
      const ph = R_ ? R_.message({ name: name }, '__', key, TX([key]), n || 'N').text : '';
      return textEl(r, idset, 'frMsg_' + rule + 'El', 'msg_' + rule, T('tvErrMsgs', 'Error messages') + ': ' + rule, { placeholder: ph, plan: 'messages' });
    }).join('');
    return `<div class="efb mt-3 efb-fr-msgs" id="frMsgsBoxEl">
      <button class="efb btn btn-sm btn-outline-light w-100 text-start" type="button" data-bs-toggle="collapse" data-bs-target="#frMsgsCollapseEl" aria-expanded="false" aria-controls="frMsgsCollapseEl" id="frMsgsBtnEl">
        <i class="efb bi-chat-square-text fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('tvErrMsgs', 'Error messages'))}
      </button>
      <div class="efb collapse" id="frMsgsCollapseEl">
        <small class="efb form-text text-muted d-block mt-1 fs-8">${esc(T('tvErrMsgsHint', 'Leave empty to use the default message. %s is replaced by the field label.'))}</small>
        ${boxes}
      </div>
    </div>`;
  }

  /** Controls of the main (not advanced) part of the panel. */
  function efbFieldRulesMainEls(indx, idset) {
    if (typeof valj_efb === 'undefined' || !valj_efb[indx]) return '';
    const r = valj_efb[indx];
    const R_ = R();
    if (!R_) return '';
    let html = '';
    if (R_.typeOk(r, 'readonly')) html += toggleEl(r, idset, 'readonlyEl', 'readonly', T('tvReadonly', 'Read-only'));
    if (R_.typeOk(r, 'affix')) html += `<div class="efb row g-2">${textEl(r, idset, 'prefixEl', 'prefix', T('tvPrefix', 'Prefix'), { max: 24, wrap: 'col-6' })}${textEl(r, idset, 'suffixEl', 'suffix', T('tvSuffix', 'Suffix'), { max: 24, wrap: 'col-6' })}</div>`;
    if (R_.typeOk(r, 'help')) html += selEl(r, idset, 'messagePlaceEl', 'message_place', T('tvHelpPlace', 'Show the description'), [['below', T('tvHelpBelow', 'Below the field')], ['above', T('tvHelpAbove', 'Above the field')], ['focus', T('tvHelpFocus', 'While the field is in focus')], ['tooltip', T('tvHelpTip', 'Behind a help button')]], 'below');
    if (R_.typeOk(r, 'unique')) {
      html += toggleEl(r, idset, 'uniqueEl', 'unique', T('tvUnique', 'Accept each value only once'), { plan: 'unique', help: esc(T('tvUniqueHint', 'Checked when the form is sent. Earlier entries are checked too.')) });
      // Phase 2: how two values compare (no key = ignore case, as in 4.3.2).
      html += selEl(r, idset, 'uniqueCaseEl', 'unique_case', T('tvUniqueCase', 'Compare values'), [
        ['ci', T('tvUniqueCi', 'Ignore upper and lower case (Ali = ali)')],
        ['fold', T('tvUniqueFold', 'Also ignore Arabic and Persian letter forms (ي = ی, ك = ک)')],
        ['cs', T('tvUniqueCs', 'Exactly as typed (Ali ≠ ali)')],
      ], 'ci', { plan: 'unique', wrap: 'efb-fr-unique-case' + (R_.on(r, 'unique') ? '' : ' d-none') });
    }
    // J1: the e-mail typo hint (on for a new e-mail field).
    if (R_.typeOk(r, 'suggest')) html += toggleEl(r, idset, 'emailSuggestEl', 'email_suggest', T('tvSuggest', 'Suggest a fix for common email typos'), { help: esc(T('tvSuggestHint', 'For example "Did you mean name@gmail.com?". The visitor can still send what they typed.')) });
    return html ? `<div class="efb efb-fr-main mt-2">${html}</div>` : '';
  }

  /* D: after a Save, the older answers of a new unique field are hashed (efb_unique_backfill_Emsfb),
   * with the progress in the page; the server's save hook already did the first batches. */
  let backfillBusy = false;
  function efb_fr_backfill_efb(fid) {
    if (backfillBusy || !fid || typeof jQuery === 'undefined' || typeof valj_efb === 'undefined') return;
    if (!valj_efb.some((r, i) => i > 1 && r && R() && R().on(r, 'unique'))) return;
    backfillBusy = true;
    const url = (root.efb_var && root.efb_var.ajax_url) || (typeof ajaxurl !== 'undefined' ? ajaxurl : '');
    const nonce = typeof _efb_nonce_ !== 'undefined' ? _efb_nonce_ : (root.efb_var && root.efb_var.nonce);
    let note = document.getElementById('efbUniqueBfEl');
    const step = (n) => {
      jQuery.post(url, { action: 'efb_unique_backfill_Emsfb', nonce: nonce, form_id: fid }, (res) => {
        const d = res && res.data;
        if (!d || !d.success) { backfillBusy = false; return; }
        if (!d.done && n < 200) {
          if (!note) { note = document.createElement('div'); note.id = 'efbUniqueBfEl'; note.className = 'efb alert alert-info fs-7 position-fixed bottom-0 end-0 m-3'; note.setAttribute('role', 'status'); document.body.appendChild(note); }
          note.textContent = (root.efb_n_efb ? decT(root.efb_n_efb('tvBackfill', d.total, 'Checking %s earlier entry for duplicates…', 'Checking %s earlier entries for duplicates…')) : T('tvBackfill', 'Checking %s earlier entries for duplicates…')).replace('%s', String(d.total));
          step(n + 1);
          return;
        }
        backfillBusy = false;
        if (note) {
          note.textContent = T('tvBackfillDone', 'Earlier entries checked. Duplicates already stored: %s').replace('%s', String(d.duplicates));
          setTimeout(() => { if (note && note.parentNode) note.parentNode.removeChild(note); note = null; }, 6000);
        }
      }).fail(() => { backfillBusy = false; });
    };
    step(0);
  }
  if (typeof jQuery !== 'undefined' && typeof document !== 'undefined') {
    jQuery(document).ajaxSuccess((ev, xhr, settings) => {
      const body = settings && typeof settings.data === 'string' ? settings.data : '';
      if (!/action=(add_form_Emsfb|update_form_Emsfb)/.test(body)) return;
      const d = xhr && xhr.responseJSON && xhr.responseJSON.data;
      if (!d || d.success !== true) return;
      setTimeout(() => { const fid = typeof form_ID_emsFormBuilder !== 'undefined' ? Number(form_ID_emsFormBuilder) : 0; efb_fr_backfill_efb(fid); }, 300);
    });
  }

  /** B: word limits and the live counter (text-like fields and textarea). */
  function wordsEls(r, idset) {
    const R_ = R();
    if (!R_ || !R_.typeOk(r, 'words')) return '';
    return `<div class="efb mt-3 efb-fr-words" id="frWordsBoxEl">
      <span class="efb d-block fs-7 fw-bold"><i class="efb bi-fonts fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('tvWords', 'Word limit'))}</span>
      <div class="efb row g-2">
        ${numEl(r, idset, 'wMinEl', 'wmin', T('tvMinWords', 'Minimum words'), { wrap: 'col-6' })}
        ${numEl(r, idset, 'wMaxEl', 'wmax', T('tvMaxWords', 'Maximum words'), { wrap: 'col-6' })}
      </div>
      <div class="efb row g-2">
        ${selEl(r, idset, 'counterEl', 'counter', T('tvCounter', 'Counter'), [['none', T('tvCntNone', 'No counter')], ['chars', T('tvCntChars', 'Characters')], ['words', T('tvCntWords', 'Words')]], 'none', { wrap: 'col-6' })}
        ${selEl(r, idset, 'counterStyleEl', 'counter_style', T('tvCounter', 'Counter'), [['remaining', T('tvCntRemaining', 'Show what is left')], ['used', T('tvCntUsed', 'Show what is used')]], 'remaining', { wrap: 'col-6' })}
      </div>
    </div>`;
  }

  /** English reason of a lint code (the phrase tvRx_<code> when the site has it; HTML-escaped). */
  const RX_EN = {
    too_long: 'longer than 256 bytes', syntax: 'it is not a complete pattern', lookbehind: 'look-behind is not supported: (?<= and (?<!',
    named_group: 'named groups are not supported', backref: 'back-references such as \\1 are not supported', inline_flag: 'inline flags such as (?i) are not supported; use the switch instead',
    atomic: 'atomic groups (?> are not supported', possessive: 'possessive repeats such as *+ are not supported', escape: 'this escape is not supported',
    posix_class: 'POSIX classes such as [[:alpha:]] are not supported', script_property: 'only \\p{L}, \\p{Lu}, \\p{Ll}, \\p{N}, \\p{Nd}, \\p{P}, \\p{S} and \\p{Z} are supported',
    unicode_escape: 'write the character itself instead of \\u or \\x{…}', tilde: 'the character ~ cannot be used', brace: 'write \\{, \\} or \\] for a literal brace or bracket',
    empty_class: 'an empty class [] matches nothing', range_order: 'a range or a repeat count is in the wrong order', class_range: 'a range cannot start or end with \\d, \\w or \\s',
    class_escape: '\\D, \\W and \\S cannot be used inside [ ]', nothing_to_repeat: 'a repeat sign has nothing to repeat', quantified_assertion: 'an anchor or look-ahead cannot be repeated',
    too_large: 'a repeat count is larger than 1000', nested_quantifier: 'a repeated group repeats something inside it again, which can be very slow',
    alternation: 'a repeated group of alternatives can be very slow; use a [class] instead', too_complex: 'too many unlimited repeats',
  };
  const Th = (k, fb) => { const v = root.efb_var && root.efb_var.text && root.efb_var.text[k]; return v ? String(v) : esc(fb); };
  function lintHtml(err) {
    return Th('tvPatternBad', 'This pattern cannot be used: %s').replace('%s', Th('tvRx_' + err.code, RX_EN[err.code] || err.code)) + ` <span class="efb text-muted" dir="ltr">(@${err.pos + 1})</span>`;
  }

  /** C: the owner's pattern (stored base64url), case and digit switches, the live test box. */
  function patternEls(r, idset) {
    const R_ = R();
    if (!R_ || !R_.typeOk(r, 'pattern')) return '';
    const src = r.pattern_b64 ? (R_.b64urlDecode(r.pattern_b64) || '') : '';
    return `<div class="efb mt-3 efb-fr-pattern" id="frPatternBoxEl">
      <label for="patternEl" class="efb mb-1 fs-7 fw-bold"><i class="efb bi-regex fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('tvPattern', 'Custom pattern (regular expression)'))}${gem('pattern')}</label>
      <textarea rows="1" class="efb form-control efb border-d rounded-4 font-monospace efb-fr" id="patternEl" data-id="${esc(idset)}" data-key="pattern_src" dir="ltr" spellcheck="false" autocomplete="off" maxlength="256" aria-describedby="patternHelpEl patternLintMsg" oninput="efb_fr_pattern_input_efb(this)"${lock('pattern')}>${esc(src)}</textarea>
      <small class="efb form-text text-muted d-block mt-1 fs-8" id="patternHelpEl">${esc(T('tvPatternHint', 'The whole value must match. You do not need ^ or $.'))}</small>
      <small class="efb text-danger d-block mt-1 fs-8" id="patternLintMsg" role="alert"></small>
      ${toggleEl(r, idset, 'patternCaseEl', 'pattern_case', T('tvPatternCase', 'Ignore upper and lower case'), { plan: 'pattern' })}
      ${toggleEl(r, idset, 'patternAsciiEl', 'pattern_ascii', T('tvPatternAscii', 'Treat Persian and Arabic digits as 0-9'), { plan: 'pattern', dflt: true })}
      <label for="patternTestEl" class="efb mb-1 fs-7">${esc(T('tvPatternTest', 'Try some values, one per line'))}</label>
      <textarea rows="3" class="efb form-control efb border-d rounded-4" id="patternTestEl" data-id="${esc(idset)}" oninput="efb_fr_pattern_test_efb(this)" aria-describedby="patternTestOut"${lock('pattern')}></textarea>
      <ul class="efb list-unstyled fs-8 mt-1 mb-0" id="patternTestOut" aria-live="polite"></ul>
    </div>`;
  }
  let patternTimer = null;
  /** The pattern box: lint as you type; stored only when it passes (else the last good one stays). */
  function efb_fr_pattern_input_efb(el) {
    clearTimeout(patternTimer);
    patternTimer = setTimeout(() => {
      const R_ = R();
      const r = rowById(el.getAttribute('data-id'));
      if (!R_ || !r || el.getAttribute('aria-disabled') === 'true') return;
      const src = String(el.value || '').replace(/[\r\n]+/g, '');
      const msg = document.getElementById('patternLintMsg');
      const err = src === '' ? null : R_.lintRegex(src);
      if (err) {
        if (msg) msg.innerHTML = lintHtml(err);
        el.setAttribute('aria-invalid', 'true');
        return;
      }
      if (msg) msg.textContent = '';
      el.removeAttribute('aria-invalid');
      r.pattern_b64 = src === '' ? '' : R_.b64urlEncode(src);
      const test = document.getElementById('patternTestEl');
      if (test) efb_fr_pattern_test_efb(test);
      if (typeof efbApiNoteUserEditEfb === 'function') { try { efbApiNoteUserEditEfb(); } catch (e) {} }
    }, 250);
  }
  /** One result per line of the test box (nothing is saved). */
  function efb_fr_pattern_test_efb(el) {
    const R_ = R();
    const r = rowById(el.getAttribute('data-id'));
    const out = document.getElementById('patternTestOut');
    if (!R_ || !r || !out) return;
    out.textContent = '';
    if (!r.pattern_b64) return;
    String(el.value || '').split(/\r?\n/).filter((l) => l !== '').slice(0, 20).forEach((line) => {
      const ok = R_.checkPattern(r, line) !== false;
      const li = document.createElement('li');
      li.className = 'efb ' + (ok ? 'text-success' : 'text-danger');
      li.innerHTML = `<i class="efb ${ok ? 'bi-check-circle' : 'bi-x-circle'} ${icon()}" aria-hidden="true"></i>`;
      const b = document.createElement('bdi'); b.textContent = line; li.appendChild(b);
      li.appendChild(document.createTextNode(' — ' + (ok ? T('tvPatternOk', 'Accepted') : T('tvPatternNo', 'Refused'))));
      out.appendChild(li);
    });
  }

  /** E: allowed / blocked e-mail domains (email fields). */
  function domainEls(r, idset) {
    const R_ = R();
    if (!R_ || !R_.typeOk(r, 'domain')) return '';
    const list = typeof r.email_domains === 'string' ? r.email_domains.split(',').join(', ') : '';
    return `<div class="efb mt-3 efb-fr-domains" id="frDomainsBoxEl">
      ${selEl(r, idset, 'emailDomainModeEl', 'email_domain_mode', T('tvEmailDomains', 'Email domains'), [['none', T('tvDomNone', 'Any domain')], ['allow', T('tvDomAllow', 'Only these domains')], ['deny', T('tvDomDeny', 'Block these domains')]], 'none', { plan: 'domains' })}
      <textarea rows="2" class="efb form-control efb border-d rounded-4" id="emailDomainsEl" aria-label="${esc(T('tvEmailDomains', 'Email domains'))}" data-id="${esc(idset)}" data-key="email_domains" dir="ltr" spellcheck="false" aria-describedby="emailDomainsHelpEl emailDomainsCountEl" onchange="efb_fr_domains_change_efb(this)"${lock('domains')}>${esc(list)}</textarea>
      <small class="efb form-text text-muted d-block mt-1 fs-8" id="emailDomainsHelpEl">${esc(T('tvDomHint', 'Separate with commas: example.com, *.edu, name@example.com'))}</small>
      <small class="efb d-block mt-1 fs-8" id="emailDomainsCountEl" role="status"></small>
    </div>`;
  }
  /** The list as the server keeps it (punycode, the shapes it takes), with what was dropped. */
  function efb_fr_domains_change_efb(el) {
    const R_ = R();
    const r = rowById(el.getAttribute('data-id'));
    if (!R_ || !r || el.getAttribute('aria-disabled') === 'true') return;
    const d = R_.domainsList(el.value);
    r.email_domains = d.value;
    el.value = d.value.split(',').filter(Boolean).join(', ');
    const n = document.getElementById('emailDomainsCountEl');
    if (n) {
      n.textContent = T('tvDomCount', '%1$s accepted, %2$s not understood').replace('%1$s', String(d.kept)).replace('%2$s', String(d.dropped));
      n.className = 'efb d-block mt-1 fs-8 ' + (d.dropped ? 'text-danger' : 'text-muted');
    }
    if (typeof efbApiNoteUserEditEfb === 'function') { try { efbApiNoteUserEditEfb(); } catch (e) {} }
  }

  /** H: password confirmation, strength (meter and minimum) and the show-password button. */
  function passwordEls(r, idset) {
    const R_ = R();
    if (!R_ || !R_.typeOk(r, 'password')) return '';
    const lv = [['0', T('tvPwNone', 'No minimum')], ['1', T('tvPwWeak', 'Weak')], ['2', T('tvPwFair', 'Fair')], ['3', T('tvPwGood', 'Good')], ['4', T('tvPwStrong', 'Strong')]];
    return `<div class="efb mt-3 efb-fr-password" id="frPasswordBoxEl">
      ${toggleEl(r, idset, 'pwConfirmEl', 'pw_confirm', T('tvPwConfirm', 'Ask to type the password twice'))}
      ${textEl(r, idset, 'pwConfirmLabelEl', 'pw_confirm_label', T('tvPwConfirmLbl', 'Confirm password'), { max: 100, placeholder: T('tvPwConfirmLbl', 'Confirm password') })}
      ${toggleEl(r, idset, 'pwMeterEl', 'pw_meter', T('tvPwMeter', 'Show password strength'))}
      ${selEl(r, idset, 'pwStrengthMinEl', 'pw_strength_min', T('tvPwMin', 'Minimum strength'), lv, '0', { plan: 'strength' })}
      ${toggleEl(r, idset, 'pwToggleEl', 'pw_toggle', T('tvPwToggle', 'Show-password button'))}
    </div>`;
  }

  /** J5: suggestions while typing (one per line; stored with @efb!). */
  function datalistEls(r, idset) {
    const R_ = R();
    if (!R_ || !R_.typeOk(r, 'datalist')) return '';
    const v = typeof r.datalist === 'string' && r.datalist !== '' ? r.datalist.split('@efb!').join('\n') : '';
    return `<div class="efb mt-3 efb-fr-datalist" id="frDatalistBoxEl">
      <label for="datalistEl" class="efb mb-1 fs-7 fw-bold"><i class="efb bi-list-ul fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('tvDatalist', 'Suggestions while typing (one per line)'))}</label>
      <textarea rows="3" class="efb form-control efb border-d rounded-4" id="datalistEl" data-id="${esc(idset)}" data-key="datalist" aria-describedby="datalistHelpEl datalistCountEl" onchange="efb_fr_datalist_change_efb(this)">${esc(v)}</textarea>
      <small class="efb form-text text-muted d-block mt-1 fs-8" id="datalistHelpEl">${esc(T('tvDatalistHint', 'The visitor can pick one or type anything else. For a closed list, use a drop-down field.'))}</small>
      <small class="efb d-block mt-1 fs-8 text-muted" id="datalistCountEl" role="status"></small>
    </div>`;
  }
  function efb_fr_datalist_change_efb(el) {
    const R_ = R();
    const r = rowById(el.getAttribute('data-id'));
    if (!R_ || !r) return;
    const cut = Array.from(el.value.split(/\r\n|\r|\n/)).map((x, i) => (Array.from(x.trim()).length > R_.DATALIST_LEN ? i + 1 : 0)).filter(Boolean);
    r.datalist = R_.datalistClean(el.value);
    const items = r.datalist === '' ? [] : r.datalist.split('@efb!');
    // More lines than a list holds: said, and the box keeps them all, so the rest can be copied.
    const over = new Set(el.value.split(/\r\n|\r|\n/).map((x) => x.trim()).filter(Boolean)).size > R_.DATALIST_MAX;
    if (!over) el.value = items.join('\n');
    const n = document.getElementById('datalistCountEl');
    if (n) n.textContent = items.length ? (root.efb_n_efb ? decT(root.efb_n_efb('tvDatalistCount', items.length, '%s suggestion', '%s suggestions')) : T('tvDatalistCount', '%s suggestions')).replace('%s', String(items.length)) : '';
    // A longer line is cut: the owner reads which one.
    if (n && cut.length) n.textContent += ' ' + T('tvDatalistCut', 'A suggestion can have up to %1$s characters; these lines were cut: %2$s').replace('%1$s', String(R_.DATALIST_LEN)).replace('%2$s', cut.join(', '));
    if (n && over) n.textContent += ' ' + T('bulkTooMany', 'Only the first 500 lines are added.');
    if (n) { n.classList.toggle('text-danger', cut.length > 0 || over); n.classList.toggle('text-muted', cut.length === 0 && !over); }
    if (typeof efbApiNoteUserEditEfb === 'function') { try { efbApiNoteUserEditEfb(); } catch (e) {} }
  }

  /** J3: the HTML name attribute (for developers: autofill, a CRM). The entry keeps mapping by the field id. */
  function nameAttrEls(r, idset) {
    const R_ = R();
    if (!R_ || !R_.typeOk(r, 'name_attr')) return '';
    const v = typeof r.name_attr === 'string' ? r.name_attr : '';
    return `<div class="efb mt-3 efb-fr-name" id="frNameAttrBoxEl">
      <label for="nameAttrEl" class="efb mb-1 fs-7 fw-bold"><i class="efb bi-code fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('tvNameAttr', 'HTML name attribute (for developers)'))}</label>
      <input type="text" maxlength="64" class="efb form-control efb h-d-efb border-d rounded-4 font-monospace" id="nameAttrEl" data-id="${esc(idset)}" data-key="name_attr" dir="ltr" spellcheck="false" autocomplete="off" value="${esc(v)}" aria-describedby="nameAttrHelpEl nameAttrMsgEl" onchange="efb_fr_name_change_efb(this)">
      <small class="efb form-text text-muted d-block mt-1 fs-8" id="nameAttrHelpEl">${esc(T('tvNameAttrHint', 'Letters, digits, _ - : . and a letter first. Leave empty to keep the default.'))}</small>
      <small class="efb text-danger d-block mt-1 fs-8" id="nameAttrMsgEl" role="alert"></small>
    </div>`;
  }
  /** Why a name cannot be used ('' = it can): its shape, a reserved word, or another field of this form has it. */
  function nameAttrProblem(r, raw) {
    const R_ = R();
    const s = String(raw || '').trim();
    if (s === '') return '';
    if (!R_.nameAttrClean(s)) return /^[A-Za-z][A-Za-z0-9_\-:.]{0,63}$/.test(s) ? T('tvNameReserved', 'This name is reserved by the browser. Please choose another.') : T('tvNameBad', 'Use letters, digits, _ - : . and start with a letter.');
    const dup = typeof valj_efb !== 'undefined' && valj_efb.some((x, i) => i > 0 && x && x !== r && typeof x.name_attr === 'string' && x.name_attr.toLowerCase() === s.toLowerCase());
    return dup ? T('tvNameDup', 'Another field of this form already has this name.') : '';
  }
  function efb_fr_name_change_efb(el) {
    const R_ = R();
    const r = rowById(el.getAttribute('data-id'));
    if (!R_ || !r) return;
    const msg = document.getElementById('nameAttrMsgEl');
    const why = nameAttrProblem(r, el.value);
    if (why) {
      if (msg) msg.textContent = why;
      el.setAttribute('aria-invalid', 'true');
      return; // the last good name stays
    }
    if (msg) msg.textContent = '';
    el.removeAttribute('aria-invalid');
    r.name_attr = R_.nameAttrClean(el.value);
    el.value = r.name_attr;
    if (typeof efbApiNoteUserEditEfb === 'function') { try { efbApiNoteUserEditEfb(); } catch (e) {} }
  }

  /** J4 (form settings): refuse a form with nothing filled in, with an optional message of the owner. */
  function efbFieldRulesFormEls() {
    if (typeof valj_efb === 'undefined' || !valj_efb[0]) return '';
    const r0 = valj_efb[0];
    const R_ = R();
    const on = R_ ? R_.on(r0, 'deny_empty') : r0.deny_empty === '1';
    return `<div class="efb efb-fr-form mt-2">
      ${toggleEl(r0, 'formSet', 'denyEmptyEl', 'deny_empty', T('tvDenyEmpty', 'Do not accept an empty form'), { help: esc(T('tvDenyEmptyHint', 'A form with nothing filled in, or with only the default values, is not sent, even when no field is required.')) })}
      ${textEl(r0, 'formSet', 'denyEmptyMsgEl', 'deny_empty_msg', T('tvDenyEmptyMsg', 'Message for an empty form'), { placeholder: T('PleaseFillForm', 'Please complete the form.'), wrap: 'efb-fr-deny-msg' + (on ? '' : ' d-none') })}
    </div>`;
  }

  /** Controls of the advanced part (#collapseAdvanced). */
  function efbFieldRulesAdvEls(indx, idset) {
    if (typeof valj_efb === 'undefined' || !valj_efb[indx]) return '';
    const r = valj_efb[indx];
    return wordsEls(r, idset) + patternEls(r, idset) + domainEls(r, idset) + passwordEls(r, idset) + datalistEls(r, idset) + nameAttrEls(r, idset) + efbFieldRulesMsgEls(indx, idset);
  }

  /* --- handler */

  /** One control changed: write the field row by the server's rules (EfbRules.sanitizeKey). */
  function efb_fr_change_efb(el) {
    if (!el || el.getAttribute('aria-disabled') === 'true') return;
    const key = el.getAttribute('data-key');
    const r = rowById(el.getAttribute('data-id'));
    if (!key || !r) return;
    const R_ = R();
    let raw;
    if (el.classList.contains('btn-toggle')) {
      const isOn = !el.classList.contains('active');
      el.classList.toggle('active', isOn);
      el.setAttribute('aria-pressed', isOn ? 'true' : 'false');
      raw = isOn ? '1' : '0';
    } else {
      raw = el.value;
    }
    const v = R_ && R_.sanitizeKey ? R_.sanitizeKey(key, raw) : String(raw);
    if (v === null) return;
    r[key] = v;
    if (el.tagName === 'INPUT' && el.type === 'text' && el.value !== v && key.indexOf('msg_') !== 0) el.value = v;
    efb_fr_after_change_efb(r, key, el);
    if (typeof efbApiNoteUserEditEfb === 'function') { try { efbApiNoteUserEditEfb(); } catch (e) {} }
  }

  /** Side effects of a change: exclusive switches, live canvas preview. */
  function efb_fr_after_change_efb(r, key, el) {
    // Phase 2: the comparison choice is shown while "only once" is on.
    if (key === 'deny_empty') { const w = document.querySelector('.efb-fr-deny-msg'); if (w) w.classList.toggle('d-none', r.deny_empty !== '1'); }
    if (key === 'unique') { const w = document.querySelector('.efb-fr-unique-case'); if (w) w.classList.toggle('d-none', r.unique !== '1'); }
    // F: read-only and disabled exclude each other (§4.6).
    if (key === 'readonly' && r.readonly === '1' && Number(r.disabled) === 1) {
      r.disabled = 0;
      const d = document.getElementById('disabledEl');
      if (d) { d.classList.remove('active'); d.setAttribute('aria-pressed', 'false'); }
    }
    try { efb_fr_decorate_efb(document); } catch (e) {}
  }
  /* Disabled switched on (its own handler, change_el_edit_Efb, runs later on a timer): read-only goes off. */
  if (typeof document !== 'undefined' && document.addEventListener) {
    document.addEventListener('click', (e) => {
      const d = e.target && e.target.closest ? e.target.closest('#disabledEl') : null;
      if (!d) return;
      const r = rowById(d.getAttribute('data-id'));
      if (!r || r.readonly !== '1') return;
      r.readonly = '0';
      const ro = document.getElementById('readonlyEl');
      if (ro) { ro.classList.remove('active'); ro.setAttribute('aria-pressed', 'false'); }
    }, true);
  }

  /* --- canvas preview */

  /** The F03 pieces of every field on the canvas and in the PC / mobile preview (same markup as the page). */
  function efb_fr_decorate_efb(scope) {
    const R_ = R();
    if (!R_ || typeof valj_efb === 'undefined' || !scope || !scope.querySelectorAll) return;
    const lang = (root.efb_var && (root.efb_var.wp_lan || root.efb_var.language)) || 'en';
    valj_efb.forEach((r, i) => {
      if (i < 2 || !r || !r.id_) return;
      scope.querySelectorAll(`[id="${String(r.id_).replace(/"/g, '')}_"]`).forEach((input) => {
        const host = input.closest('.ttEfb') || input.parentElement;
        if (!host) return;
        // F: read-only in the PC / mobile preview (the canvas inputs are read-only anyway).
        if (R_.isReadonly(r)) { input.readOnly = true; input.setAttribute('data-efb-readonly', '1'); }
        else if (input.getAttribute('data-efb-readonly')) { input.removeAttribute('data-efb-readonly'); }
        // G: prefix / suffix around the input, as the page shows them.
        const pfx = R_.typeOk(r, 'affix') ? R_.sanitizeKey('prefix', r.prefix || '') : '';
        const sfx = R_.typeOk(r, 'affix') ? R_.sanitizeKey('suffix', r.suffix || '') : '';
        let group = input.parentElement && input.parentElement.classList.contains('efb-affix') ? input.parentElement : null;
        if ((pfx || sfx) && !group) {
          group = document.createElement('div');
          group.className = 'efb input-group efb-affix flex-nowrap';
          input.parentElement.insertBefore(group, input);
          group.appendChild(input);
        }
        if (group) {
          if (!pfx && !sfx) { group.parentElement.insertBefore(input, group); group.remove(); }
          else {
            group.querySelectorAll('.efb-affix-text').forEach((x) => x.remove());
            if (pfx) { const a = document.createElement('span'); a.className = 'efb input-group-text efb-affix-text'; a.textContent = pfx; group.insertBefore(a, input); }
            if (sfx) { const b = document.createElement('span'); b.className = 'efb input-group-text efb-affix-text'; b.textContent = sfx; group.appendChild(b); }
          }
        }
        // G: where the description is (above / below; focus and help button show it in the page only).
        const desw = host.querySelector(':scope > .efb-field-description') || (host.querySelector(`[id="${r.id_}-des"]`) || {}).parentElement;
        if (desw && desw.parentElement === host) {
          if (r.message_place === 'above' && host.firstElementChild !== desw) host.insertBefore(desw, host.firstElementChild);
          else if (r.message_place !== 'above' && host.firstElementChild === desw) host.appendChild(desw);
        }
        // B: counter preview (0 typed).
        const c = R_.counter(r);
        let box = host.querySelector(':scope > .efb-counter-wrap');
        if (!c) { if (box) box.remove(); }
        else {
          if (!box) {
            box = document.createElement('div');
            box.className = 'efb efb-counter-wrap';
            box.innerHTML = '<div class="efb efb-counter fs-7" aria-hidden="true"></div>';
            const des = host.querySelector('.efb-field-description') || host.querySelector(`[id="${r.id_}-des"]`);
            if (des && des.parentElement === host) host.insertBefore(box, des); else host.appendChild(box);
          }
          box.firstChild.textContent = R_.counterText(c, 0, TX(['tvCharsUsed', 'tvWordsUsed', 'tvCharsLeft', 'tvWordsLeft']), lang).text;
        }
      });
    });
  }
  let decoTimer = null;
  function scheduleDecorate() {
    clearTimeout(decoTimer);
    decoTimer = setTimeout(() => { try { efb_fr_decorate_efb(document); } catch (e) {} }, 60);
  }
  if (typeof document !== 'undefined' && document.addEventListener && typeof MutationObserver !== 'undefined') {
    const start = () => {
      const mo = new MutationObserver((list) => {
        // Only the builder's own redraws (not the pieces this file adds).
        const own = (n) => n.classList && (n.classList.contains('efb-counter-wrap') || n.classList.contains('efb-affix') || n.classList.contains('efb-affix-text') || n.classList.contains('efb-field-description') || n.classList.contains('emsFormBuilder_v'));
        if (list.some((m) => Array.from(m.addedNodes).some((n) => n.nodeType === 1 && !own(n)))) scheduleDecorate();
      });
      mo.observe(document.body, { childList: true, subtree: true });
      scheduleDecorate();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }

  function efb_fr_gem_efb(btn) {
    const cap = btn && btn.getAttribute('data-cap');
    // F18: the upgrade dialog of the registry entry (its text and plan come from the registry).
    if (typeof efb_upgrade_prompt_efb === 'function') efb_upgrade_prompt_efb({ feature: cap, fallback: 'free_plus', origin: 'field_settings', opener: btn });
    else if (typeof efb_capability_prompt_efb === 'function') efb_capability_prompt_efb(cap, 3, btn);
  }

  const api = { efbFieldRulesMainEls, efbFieldRulesAdvEls, efbFieldRulesMsgEls, efb_fr_change_efb, efb_fr_gem_efb, efb_fr_after_change_efb, efb_fr_decorate_efb, efb_fr_pattern_input_efb, efb_fr_pattern_test_efb, efb_fr_backfill_efb, efb_fr_domains_change_efb, efb_fr_datalist_change_efb, efb_fr_name_change_efb, efb_fr_name_problem_efb: nameAttrProblem, efbFieldRulesFormEls };
  Object.keys(api).forEach((k) => { root[k] = api[k]; });
  if (typeof module === 'object' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
