/**
 * PAY00 §7: the payment field on the public page (window.EFBPay).
 *  - live summary and total (efbPayCoreEfb.quote, display only), amounts to choose, payment methods;
 *  - Pay sends the form through its normal Send; core-efb.js hands the request to EFBPay.submit() → payments/create (the
 *    server computes the amount and stores the entry as "pending payment"); then the provider's page, or an adapter of the
 *    gateway add-on (EFBPay.registerAdapter(): prepare() before the request, mount() for embedded / QR flows);
 *  - back from the provider payments/status is asked (the URL is never trusted), until the server's poll_until; while nobody
 *    knows whether it was paid, no other payment starts here and nothing says "not charged" (answer(), watch());
 *  - "Try again" / EFBPay.retry(): a new attempt for the SAME pending entry (payments/retry).
 * A result in the browser never records a payment: only the server's provider check does.
 */
(function (root) {
   'use strict';
   if (!root || !root.document) return;
   var V = root.efb_pay_vars || { rest: '', text: {}, gateways: {} };
   var C = function () { return root.efbPayCoreEfb; };
   var T = function (k) { return (V.text && V.text[k]) || ''; };
   /** For a request that ended without an answer of the site (it died, an empty or unreadable answer): nobody knows more. */
   var noWord = function () { return T('tryLater') || T('noScript'); };
   var PENDING = {};
   var adapters = {};

   var structure = function (fid) {
      try {
         if (typeof valj_efb_new !== 'undefined' && Array.isArray(valj_efb_new)) {
            var f = valj_efb_new.find(function (x) { return Number(x.id) === Number(fid); });
            if (f) return f.form_structer;
         }
      } catch (e) { /* not ready */ }
      return null;
   };
   var sendRows = function (fid) {
      try { return (sendBack_emsFormBuilder_pub || []).filter(function (x) { return x && Number(x.form_id) === Number(fid); }); } catch (e) { return []; }
   };
   var uuid = function () {
      if (root.crypto && typeof root.crypto.randomUUID === 'function') return root.crypto.randomUUID();
      var b = new Uint8Array(16);
      (root.crypto || root.msCrypto).getRandomValues(b);
      b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
      var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
      return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
   };
   var fieldRow = function (el) {
      var s = structure(el.getAttribute('data-formid'));
      return s ? s.find(function (r) { return r && r.id_ === el.getAttribute('data-pf'); }) : null;
   };
   var gw = function (el) { return (V.gateways || {})[el.getAttribute('data-gw')] || {}; };
   /** QA3-013: right to left, the currency sign isolated (FSI … PDI) keeps its order ("US$"), as Money::format(). */
   var RTL = /^(ar|arq|ary|arz|azb|ckb|dv|fa|haz|he|ku|ps|sd|ug|ur|yi)([-_]|$)/i;
   var signs = {};
   var isolate = function (txt, cur) {
      var loc = String(V.locale || 'en').replace('_', '-'), k = loc + '|' + cur;
      if (!txt || !cur || !RTL.test(loc) || txt.indexOf('\u2068') !== -1) return txt;
      if (!(k in signs)) {
         signs[k] = '';
         try { new Intl.NumberFormat(loc, { style: 'currency', currency: cur }).formatToParts(0).forEach(function (p) { if (p.type === 'currency') signs[k] = p.value; }); } catch (e) { /* no Intl */ }
      }
      return signs[k] && txt.indexOf(signs[k]) !== -1 ? txt.replace(signs[k], '\u2068' + signs[k] + '\u2069') : txt;
   };
   /* QA r6 G1-1: data-digits "latn" / "locale" is the owner's choice; else the site language decides (one digit system per page). */
   var fmt = function (el, minor, cur) { return isolate(C().format(minor, cur, V.locale, el.getAttribute('data-digits'), gw(el).exponents, T('toman')), String(cur || '').toUpperCase()); };
   /** The field's step (fieldset step-N-efb), 0 without steps. */
   var stepOf = function (el) {
      var w = el && el.closest ? el.closest('fieldset[data-step]') : null;
      var m = w ? /^step-(\d+)-efb$/.exec(String(w.getAttribute('data-step') || '')) : null;
      return m ? Number(m[1]) : 0;
   };
   var stepsOf = function (fid) { var s = structure(fid); return s && s[0] ? Number(s[0].steps) || 1 : 1; };
   var status = function (el, msg, kind) {
      var s = el.querySelector('[data-pf-status]');
      if (!s) return;
      s.className = 'efb efb-pf-status' + (kind ? ' efb-pf-status-' + kind : '');
      s.textContent = msg || '';
   };

   /* ---- live summary --- */

   /* ---- phase 2: discount, tax and fee lines; the discount code box; the choice of gateway ---- */

   /** The summary's lines after the items (§25.1): subtotal, discount, tax, fee; an included tax as a note. */
   function adjLines(el, q) {
      var ul = el.querySelector('[data-pf-adj]');
      if (!ul) return;
      ul.innerHTML = '';
      var add = function (label, minor, neg, note) {
         var li = document.createElement('li');
         li.className = 'efb efb-pf-line' + (note ? ' efb-pf-line-note' : '');
         var a = document.createElement('span'); a.textContent = label;
         var b = document.createElement('bdi'); b.textContent = fmt(el, neg ? -minor : minor, q.currency);
         li.appendChild(a); li.appendChild(b); ul.appendChild(li);
      };
      if (q.ok && (q.discount_minor || q.tax_minor || q.fee_minor || q.tax_inclusive_minor)) {
         var taxName = (q.tax_label || T('tax')) + (q.tax_rate ? ' ' + q.tax_rate + '%' : '');
         add(T('subtotal'), q.subtotal_minor);
         if (q.discount_minor) add(T('discount').replace('%s', q.coupon ? q.coupon.code : ''), q.discount_minor, true);
         if (q.tax_minor) add(taxName, q.tax_minor);
         if (q.fee_minor) add(q.fee_label || T('fee'), q.fee_minor);
         if (q.tax_inclusive_minor) add(T('taxIncl').replace('%s', taxName), q.tax_inclusive_minor, false, true);
      }
      ul.hidden = !ul.children.length;
   }

   /**
    * P2-PAY-B §26.4: a recurring form says what is paid today and what each renewal costs
    * ("Total 100,000 / month"; "Free for the first 14 days"; "Then 100,000 / month, 12 payments in all").
    */
   function num(el, n) {
      var d = el.getAttribute('data-digits'), loc = String(V.locale || 'en').replace('_', '-'), o = {};
      if (d === 'latn' || (d !== 'locale' && !/^(ar|ary|arq|arz|fa|ckb|ps|ur)(-|$)/i.test(loc))) return String(n);
      if (/^(ar|ary|arq|arz)(-|$)/i.test(loc)) o.numberingSystem = 'arab'; else if (/^(fa|ckb|ps|ur)(-|$)/i.test(loc)) o.numberingSystem = 'arabext';
      try { return new Intl.NumberFormat(loc, o).format(n); } catch (e) { return String(n); }
   }
   function recurLines(el, q) {
      var tot = el.querySelector('.efb-pf-total');
      if (!tot) return;
      var per = tot.querySelector('[data-pf-per]'), box = el.querySelector('[data-pf-recur]');
      var r = q && q.ok ? q.recurring : null;
      if (!r) { if (per) per.remove(); if (box) box.remove(); return; }
      var perTxt = T('per_' + r.interval);
      var same = !r.trial_days && q.total_minor === r.renewal_minor;
      if (same) {
         if (!per) { per = document.createElement('span'); per.className = 'efb efb-pf-per'; per.setAttribute('data-pf-per', ''); tot.appendChild(per); }
         per.textContent = ' ' + perTxt;
      } else if (per) per.remove();
      var lab = tot.querySelector('span:not([data-pf-per])');
      if (lab) { if (!lab._efbTotal) lab._efbTotal = lab.textContent; lab.textContent = same ? lab._efbTotal : T('recurToday'); }
      if (!box) { box = document.createElement('ul'); box.className = 'efb efb-pf-lines efb-pf-recur'; box.setAttribute('data-pf-recur', ''); tot.insertAdjacentElement('afterend', box); }
      box.innerHTML = '';
      var line = function (txt, amount) {
         var li = document.createElement('li');
         li.className = 'efb efb-pf-line efb-pf-line-note';
         var parts = String(txt).split('%s');
         var a = document.createElement('span');
         a.appendChild(document.createTextNode(parts[0]));
         if (amount !== undefined && parts.length > 1) {
            var b = document.createElement('bdi'); b.textContent = amount; a.appendChild(b);
            a.appendChild(document.createTextNode(parts.slice(1).join('')));
         }
         li.appendChild(a); box.appendChild(li);
      };
      if (r.trial_days) line(r.trial_days === 1 ? T('recurTrial1') : T('recurTrial').split('%s').join(num(el, r.trial_days)));
      line(T('recurThen'), fmt(el, r.renewal_minor, q.currency) + ' ' + perTxt);
      line(r.count > 0 ? T('recurCount').split('%s').join(num(el, r.count)) : T('recurUntil'));
   }

   function couponMsg(el, m, kind) {
      var n = el.querySelector('[data-pf-coupon-msg]');
      if (!n) return;
      n.textContent = m || '';
      n.className = 'efb efb-pf-coupon-msg' + (kind ? ' efb-pf-status-' + kind : '');
      var inp = el.querySelector('[data-pf-coupon]');
      if (inp) { if (kind === 'error') inp.setAttribute('aria-invalid', 'true'); else inp.removeAttribute('aria-invalid'); }
   }

   function couponSetup(el) {
      var box = el.querySelector('[data-pf-el="coupon"]');
      if (!box) return;
      var inp = box.querySelector('[data-pf-coupon]'), apply = box.querySelector('[data-pf-coupon-apply]'), rem = box.querySelector('[data-pf-coupon-remove]');
      var state = function (on) { apply.hidden = on; rem.hidden = !on; inp.readOnly = on; };
      // silent: the re-check of an applied "once per e-mail" code when the e-mail changes (QA r6 G1-3);
      // 'again': the re-check of a code refused for the e-mail so far (R7 C1): shown, but focus stays in the e-mail.
      var go = async function (silent) {
         var code = C().latinDigits(String(inp.value || '')).trim().toUpperCase();
         if (!code) { couponMsg(el, T('cpnEmpty'), 'error'); inp.focus(); return; }
         if (silent !== true) { apply.setAttribute('aria-busy', 'true'); apply.disabled = true; couponMsg(el, T('cpnChecking'), ''); }
         var d;
         el._cpnMail = payerEmail(el);
         try { d = await post('coupon', { form_id: Number(el.getAttribute('data-formid')), code: code, email: payerEmail(el) }, undefined, el.getAttribute('data-formid')); } catch (e) { d = { ok: false, m: (e && e.message) || T('network') }; }
         apply.removeAttribute('aria-busy'); apply.disabled = false;
         // The server checks again at Pay. QA r8 B6: a re-check that got no answer (rate limited, offline) does not leave
         // the "applied" line as if the new address were checked: it says so, and the next change of the address tries again.
         if (silent === true && !(d && d.ok) && (!d || !d.code || d.code === 'efb_rate_limited')) { el._cpnMail = ''; if (el._cpnText) couponMsg(el, el._cpnText + ' ' + T('cpnRecheckPay'), ''); return; }
         el._cpnUsed = d && d.code === 'coupon_email_used' ? code : '';
         if (!d || !d.ok || !d.coupon) { if (silent === true) { el._cpnRefused(d.m, true); return; } el._coupon = null; couponMsg(el, (d && d.m) || noWord(), 'error'); refresh(el); return; }
         el._coupon = d.coupon;
         el._cpnEmail = !!d.per_email;
         inp.value = d.coupon.code;
         var q = refresh(el);
         if (q && q.couponOff) { el._coupon = null; refresh(el); return; }
         // The discount as the summary counts it (at the gateway's exponent, capped at the items' total).
         var what = d.coupon.kind === 'fixed' ? (q && q.ok !== false && q.currency ? fmt(el, q.discount_minor, q.currency) : d.coupon.code) : String(Number(d.coupon.pct) / 100) + '%';
         el._cpnText = T('cpnApplied').replace('%1$s', d.coupon.code).replace('%2$s', what) + (d.note ? ' ' + d.note : '');
         couponMsg(el, el._cpnText, 'ok');
         state(true);
         if (silent !== true && silent !== 'again') rem.focus();
      };
      var em = payerEmailId(el), emIn = em ? inputOf(el, em) : null, wait;
      // R7 C1: a new, complete address (once typing pauses, or on change) re-checks an applied per-e-mail code, or a
      // code refused for the old address; never the same address twice (the route's rate limit stays untouched).
      var recheck = function () {
         clearTimeout(wait);
         var mail = payerEmail(el), again = !el._coupon && el._cpnUsed && el._cpnUsed === C().latinDigits(String(inp.value || '')).trim().toUpperCase();
         if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(mail) || mail === el._cpnMail) return;
         if (el._coupon && el._cpnEmail) go(true); else if (again) go('again');
      };
      if (emIn) { emIn.addEventListener('change', recheck); emIn.addEventListener('input', function () { clearTimeout(wait); wait = setTimeout(recheck, 800); }); }
      // QA r6 G1-2: the server refused the code at Pay (used up, expired meanwhile): the box says why, the code is off.
      el._cpnRefused = function (m, quiet) { el._coupon = null; el._cpnText = ''; state(false); couponMsg(el, m, 'error'); refresh(el); if (!quiet) inp.focus(); };
      /** The code of a payment that did not go through (answersBack()): in the box; counted again once an answer changes. */
      el._cpnBack = function (code) { inp.value = code; el._cpnAgain = function () { el._cpnAgain = null; if (!el._coupon && inp.value) go('again'); }; };
      apply.addEventListener('click', go);
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); go(); } });
      rem.addEventListener('click', function () {
         el._coupon = null; el._cpnText = '';
         inp.value = '';
         state(false);
         couponMsg(el, T('cpnRemoved'), '');
         refresh(el);
         inp.focus();
      });
   }

   /** §25.4: the chosen gateway's field is shown, the others hidden (and never the one that sends). */
   function chooserSetup(fs) {
      if (fs._efbPay) return;
      fs._efbPay = true;
      var fid = fs.getAttribute('data-formid');
      var pick = function () {
         var on = fs.querySelector('[data-pf-gw-choice]:checked');
         var id = on ? on.value : '';
         document.querySelectorAll('[data-pf-gwbox][data-formid="' + fid + '"]').forEach(function (b) {
            b.hidden = b.getAttribute('data-pf-gwbox') !== id;
            var el = b.querySelector('.efb-pf');
            if (el && !b.hidden) { PENDING[fid] = null; markRequired(el); refresh(el); }
         });
      };
      fs.addEventListener('change', pick);
      pick();
   }

   /** The gateway field that pays for this form: the visitor's choice, else the only one. */
   function current(fid) {
      return document.querySelector('[data-pf-gwbox][data-formid="' + fid + '"]:not([hidden]) .efb-pf[data-formid="' + fid + '"]') || document.querySelector('.efb-pf[data-formid="' + fid + '"]');
   }

   function refresh(el) {
      var s = structure(el.getAttribute('data-formid'));
      if (!s || !C()) return null;
      var g = gw(el), fid = el.getAttribute('data-formid');
      // While that payment waits, or "Try again" is for it, the order stays that payment's.
      var kept = HELD[fid] || HELD[0] || (el._stored && el._retryable);
      var qctx = { zero: !kept && !!root.efb_zero_why_efb, field_id: el.getAttribute('data-pf'), exponents: g.exponents, steps: g.steps, supports: { min_minor: g.min_minor || {}, max_minor: g.max_minor || {}, currencies: g.currencies || [] }, coupon: el._coupon || null };
      var q = C().quote(s, sendRows(el.getAttribute('data-formid')), qctx);
      // §25.2: a code that no longer fits the order (its minimum, or it covers everything) is shown, not applied.
      if (!q.ok && el._coupon && /^coupon_/.test(q.error)) {
         couponMsg(el, q.error === 'coupon_min_total' ? T('cpnMin').replace('%s', fmt(el, q.limit_minor, q.currency)) : T('cpnAll'), 'error');
         qctx.coupon = null;
         q = C().quote(s, sendRows(el.getAttribute('data-formid')), qctx);
         q.couponOff = true;
      } else if (q.error === 'below_min' && el._coupon) {
         // The code leaves less than can be paid: said at the code at once, and the order is shown (and paid) without it.
         var full = C().quote(s, sendRows(fid), Object.assign({}, qctx, { coupon: null }));
         if (full.ok) {
            couponMsg(el, el._coupon.code + ': ' + T('min').replace('%s', fmt(el, q.limit_minor, q.currency)), 'error');
            q = full;
            q.couponOff = true;
         }
      } else if (el._coupon && el._cpnOff) {
         couponMsg(el, el._cpnText || '', 'ok');
      }
      el._cpnOff = !!q.couponOff;
      var why = q.ok && q.total_minor === 0 && !q.recurring && root.efb_zero_why_efb(fid, s, sendRows(fid));
      if (why && (why[1] || !q.items.length)) q = { ok: false, error: why[0], field_id: why[1] };
      // The server's amount for these answers, where this page's prices are out of date: until something with a price changes.
      el._key = JSON.stringify([q.error, q.field_id, q.items, q.coupon, q.total_minor]);
      if (el._must && el._must.key !== el._key) { el._must = null; status(el, '', ''); }
      if (el._must) {
         q = el._must.q;
         if (q.ok) document.querySelectorAll('#body_efb_' + fid + ' .totalpayEfb').forEach(function (n) { n.textContent = fmt(el, q.total_minor, q.currency); }); // the form's own Total field
      }
      el._q = q;
      if (el._zero && q.ok) { el._zero = false; status(el, '', ''); }
      var cur = q.currency || String((s[0] && s[0].currency) || '').toUpperCase();
      // An order that costs nothing (the server decides again): the form's own Submit instead of Pay.
      var free = !!(q.ok && q.total_minor === 0 && !q.recurring);
      if (free !== !!el._free) { el._free = free; if (free) status(el, '', ''); markRequired(el); if (el._step) el._step(); }
      // QA3-001: back on a fresh page, the stored payment's amount.
      // While that payment waits, or "Try again" is for it, also when the empty form adds up to something (a fee); no amount until it is known.
      var v = kept ? { items: [] } : q;
      var total = v.ok ? fmt(el, q.total_minor, q.currency) : (el._stored ? fmt(el, el._stored.total_minor, el._stored.currency) : '');
      el.querySelectorAll('[data-pf-total],[data-pf-amount]').forEach(function (n) { n.textContent = total; });
      var ul = el.querySelector('[data-pf-lines]');
      if (ul) {
         ul.innerHTML = '';
         (v.ok ? q.items : []).forEach(function (it) {
            var li = document.createElement('li');
            li.className = 'efb efb-pf-line';
            var a = document.createElement('span'); a.textContent = it.label;
            var b = document.createElement('bdi'); b.textContent = fmt(el, it.total_minor, q.currency);
            li.appendChild(a); li.appendChild(b); ul.appendChild(li);
         });
      }
      adjLines(el, v);
      recurLines(el, v);
      el.querySelectorAll('[data-pf-preset]').forEach(function (b) {
         var m = C().fromDecimal(b.getAttribute('data-pf-preset'), cur, g.exponents);
         var bdi = b.querySelector('bdi');
         if (bdi && m !== null && cur) bdi.textContent = fmt(el, m, cur);
      });
      return q;
   }

   /* ---- donation and methods --- */

   function cur0(el) { return ((structure(el.getAttribute('data-formid')) || [{}])[0] || {}).currency || ''; }
   function setDonation(el, value) {
      var row = fieldRow(el);
      if (!row || typeof fun_sendBack_emsFormBuilder !== 'function') return;
      var raw = String(value == null ? '' : value).replace(/\u200B/g, '').trim(), v = C().typedAmount(raw, cur0(el), gw(el).exponents);
      el._odd = v === null ? raw : '';
      if (v === null) v = raw + '\u200B'; // no amount: kept as typed, and nothing reads it as one
      var fid = el.getAttribute('data-formid');
      try {
         var i = sendBack_emsFormBuilder_pub.findIndex(function (x) { return x && x.id_ === row.id_ && Number(x.form_id) === Number(fid); });
         if (i !== -1) sendBack_emsFormBuilder_pub.splice(i, 1);
      } catch (e) { /* none */ }
      if (v !== '') fun_sendBack_emsFormBuilder({ id_: row.id_, name: row.name, id_ob: row.id_, amount: row.amount, type: row.type, value: v, session: '', form_id: Number(fid) });
      refresh(el);
   }

   function select(group, btn, attr) {
      group.querySelectorAll('[role="radio"]').forEach(function (b) {
         var on = b === btn;
         b.setAttribute('aria-checked', on ? 'true' : 'false');
         if (attr) b.setAttribute('tabindex', on ? '0' : '-1');
      });
   }

   function setup(el) {
      if (el._efbPay) return;
      el._efbPay = true;
      var fid = el.getAttribute('data-formid');
      var body = document.getElementById('body_efb_' + fid);
      // The Pay button replaces the form's Send on the field's step (QA3-015: also the last step's #next_efb, there only).
      var n = stepOf(el);
      // While a rule hides every payment field, the form has its own Send again (an ordinary entry, no payment).
      // An order that costs nothing has it too.
      var last = !n || n >= stepsOf(fid);
      if (body) {
         var onStep = el._step = function () {
            var off = false;
            try { off = !!(root.efb_pay_fields_skipped_efb && root.efb_pay_fields_skipped_efb(Number(fid))); } catch (e) { /* the Pay button */ }
            var now = current(fid), free = !!(now && now._free);
            body.classList.toggle('efb-pf-zero', free);
            off = off || free || !last;
            body.classList.toggle('efb-pf-form', !off);
            body.classList.toggle('efb-pf-on-step', !off && (!n || String(body.dataset.currentstep || '1') === String(n)));
         };
         onStep();
         if (last && typeof MutationObserver === 'function') new MutationObserver(onStep).observe(body, { attributes: true, subtree: true, attributeFilter: ['data-currentstep', 'aria-hidden', 'data-logic-hidden'] });
      }
      var amount = el.querySelector('[data-pf-el="amount"]');
      if (amount) {
         var def = amount.getAttribute('data-pf-default');
         if (def) setDonation(el, def);
         amount.addEventListener('click', function (e) {
            var b = e.target.closest('[data-pf-preset]');
            if (!b) return;
            edited(el);
            select(amount, b);
            var other = amount.querySelector('[data-pf-other]');
            if (other) other.value = '';
            setDonation(el, b.getAttribute('data-pf-preset'));
         });
         var other = amount.querySelector('[data-pf-other]');
         if (other) other.addEventListener('input', function () {
            amount.querySelectorAll('[data-pf-preset]').forEach(function (b) { b.setAttribute('aria-checked', 'false'); });
            setDonation(el, other.value);
         });
      }
      var methods = el.querySelector('.efb-pf-method-list');
      if (methods) {
         var first = methods.querySelector('[data-pf-method]');
         if (first) el._method = first.getAttribute('data-pf-method');
         methods.addEventListener('click', function (e) {
            var b = e.target.closest('[data-pf-method]');
            if (!b) return;
            select(methods, b, true);
            el._method = b.getAttribute('data-pf-method');
            markRequired(el);
         });
         methods.addEventListener('keydown', function (e) {
            if (['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp'].indexOf(e.key) === -1) return;
            var list = Array.prototype.slice.call(methods.querySelectorAll('[data-pf-method]'));
            var i = list.indexOf(document.activeElement);
            if (i === -1) return;
            e.preventDefault();
            var rtl = getComputedStyle(methods).direction === 'rtl';
            var fwd = e.key === 'ArrowDown' || (e.key === 'ArrowRight') !== rtl;
            var n = list[(i + (fwd ? 1 : -1) + list.length) % list.length];
            n.focus(); n.click();
         });
      }
      var sel = el.querySelector('[data-pf-method-select]');
      if (sel) { el._method = sel.value; sel.addEventListener('change', function () { el._method = sel.value; markRequired(el); }); }
      var payBtn = el.querySelector('[data-pf-pay]');
      if (payBtn) payBtn.addEventListener('click', function () { pay(el); });
      couponSetup(el);
      markRequired(el);
      refresh(el);
      if (redraw) redraw();
      if (LATE) { LATE = false; returned(); }
   }

   /** The chosen method's own limits (gateway methods extras): a message naming the method, or ''. */
   function methodLimit(el, q) {
      var lim = ((gw(el).method_limits || {})[el._method || '']) || null;
      if (!lim || !q || !q.ok) return '';
      var cur = q.currency, min = (lim.min_minor || {})[cur], max = (lim.max_minor || {})[cur];
      if (min != null && q.total_minor < Number(min)) return (T('methodMin') || '%1$s: %2$s').replace('%1$s', lim.label || '').replace('%2$s', fmt(el, Number(min), cur));
      if (max != null && q.total_minor > Number(max)) return (T('methodMax') || '%1$s: %2$s').replace('%1$s', lim.label || '').replace('%2$s', fmt(el, Number(max), cur));
      return '';
   }

   /* ---- payer fields the gateway needs --- */

   /** The chosen method (or the only one) and its label. */
   function methodOf(el) {
      var tiles = el.querySelectorAll('[data-pf-method]');
      var sel = el.querySelector('[data-pf-method-select]');
      var method = el._method || (tiles.length === 1 ? tiles[0].getAttribute('data-pf-method') : (sel ? sel.value : ''));
      // The method's own name (an adapter may add notes or brands inside its tile).
      var label = ((gw(el).method_labels || {})[method]) || '';
      if (!label) tiles.forEach(function (b) { if (b.getAttribute('data-pf-method') === method) label = b.textContent.trim(); });
      if (!label && sel && sel.selectedIndex >= 0 && sel.options[sel.selectedIndex]) label = sel.options[sel.selectedIndex].textContent.trim();
      return { id: method, label: label };
   }

   /** The form field an option points to (the payer e-mail falls back to the confirmation e-mail field). */
   function targetOf(row, d, s) {
      var t = typeof row[d.key] === 'string' ? row[d.key] : '';
      if (!t && d.key === 'pgw_map_email' && C().confirmationEmailField) t = C().confirmationEmailField(s);
      return t;
   }

   /** The payer e-mail field (mapped, else the confirmation e-mail field) and what the visitor typed there. */
   function payerEmailId(el) {
      var row = fieldRow(el);
      return row ? targetOf(row, { key: 'pgw_map_email' }, structure(el.getAttribute('data-formid')) || []) : '';
   }
   function payerEmail(el) {
      var id = payerEmailId(el);
      if (!id) return '';
      var got = sendRows(el.getAttribute('data-formid')).find(function (x) { return x && String(x.id_) === id && x.value != null; });
      var n = inputOf(el, id);
      if (n && n.value == null) n = n.querySelector('input');
      // R7 C1: the address in the box first (the stored answer follows it only at blur).
      return String(n && n.value ? n.value : got ? got.value : '').trim();
   }

   function inputOf(el, id) {
      var body = document.getElementById('body_efb_' + el.getAttribute('data-formid')) || document;
      return body.querySelector('[data-id="' + id + '-el"]') || body.querySelector('[id="' + id + '_"]') || body.querySelector('[id="' + id + '_options"]');
   }

   /**
    * The payer values the gateway needs (required, or required_for the chosen method), checked before
    * payments/create (the server checks again): empty, or in the wrong format (email, phone,
    * phone_e164, country and its countries). The message (the gateway's own, else core's) and the field.
    */
   function payerCheck(el) {
      var g = gw(el), row = fieldRow(el);
      if (!row || !Array.isArray(g.requires) || !g.requires.length) return null;
      var fid = el.getAttribute('data-formid');
      var m = methodOf(el);
      var s = structure(fid) || [];
      for (var i = 0; i < g.requires.length; i++) {
         var d = g.requires[i];
         var needed = d.required || (m.id !== '' && Array.isArray(d.required_for) && d.required_for.indexOf(m.id) !== -1);
         var target = targetOf(row, d, s);
         // Only what this payment needs is checked (the server does the same).
         if (!target || !needed) continue;
         var got = sendRows(fid).find(function (x) { return x && String(x.id_) === target && x.value != null && String(x.value).trim() !== ''; });
         var f = s.find(function (x) { return x && String(x.id_) === target; });
         var name = (f && f.name) || d.label;
         if (!got) {
            var msg = d.visitor_message || ((g.messages || {}).payer_missing || '').split('%field%').join(name).split('%method%').join(m.label) ||
               (m.id && d.required_for && d.required_for.length ? (T('payerMissingFor') || '%1$s').replace('%1$s', name).replace('%2$s', m.label || m.id) : (T('payerMissing') || '%s').replace('%s', name));
            return { code: 'payer_missing', message: msg, field_id: target };
         }
         var val = String(got.value).split('@efb@dq#').join('"');
         var problem = C().payerProblem ? C().payerProblem(d, val, d.format === 'country' ? C().countryIso(s, target, val) : '') : '';
         if (problem === 'chars') {
            var chars = Array.from(String(d.reject || '')).join(' ');
            return { code: 'payer_invalid', message: (T('payerChars') || '%2$s').split('%1$s').join(chars).split('%2$s').join(name), field_id: target };
         }
         if (problem) {
            var key = problem === 'country' ? 'payerCountryNo' : ({ email: 'payerEmail', phone: 'payerPhone', phone_e164: 'payerPhoneIntl', country: 'payerCountry' })[d.format];
            var own = d.invalid_message || ((g.messages || {}).payer_invalid || '').split('%field%').join(name).split('%method%').join(m.label);
            return { code: 'payer_invalid', message: own || (T(key) || '%s').replace('%s', name), field_id: target };
         }
      }
      return null;
   }

   /**
    * A message at a form field (its own message slot, as the form's own checks use): role alert,
    * the input aria-invalid and aria-describedby the message, focus. Cleared when the visitor edits it.
    */
   function fieldMessage(el, id, msg) {
      var input = inputOf(el, id);
      var slot = document.getElementById(id + '_-message');
      if (slot) {
         slot.textContent = msg;
         slot.setAttribute('role', 'alert');
         slot.setAttribute('aria-live', 'assertive');
         slot.classList.add('efb-pf-field-msg');
         slot.style.display = 'block';
      }
      if (input) {
         input.setAttribute('aria-invalid', 'true');
         if (slot) {
            var ids = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (ids.indexOf(slot.id) === -1) { ids.push(slot.id); input.setAttribute('aria-describedby', ids.join(' ')); }
         }
         input.classList.add('border-danger');
         var clear = function () {
            input.removeAttribute('aria-invalid');
            input.classList.remove('border-danger');
            if (slot && slot.classList.contains('efb-pf-field-msg')) { slot.textContent = ''; slot.style.display = 'none'; slot.classList.remove('efb-pf-field-msg'); }
            input.removeEventListener('input', clear); input.removeEventListener('change', clear);
         };
         input.addEventListener('input', clear); input.addEventListener('change', clear);
         try { input.focus({ preventScroll: false }); } catch (e) { input.focus(); }
      }
      return !!(slot || input);
   }

   /** The fields the payment needs are marked required on the page (aria-required and the star), for the chosen method too. */
   function markRequired(el) {
      var g = gw(el), row = fieldRow(el);
      if (!row || !Array.isArray(g.requires)) return;
      var s = structure(el.getAttribute('data-formid')) || [];
      var m = methodOf(el);
      g.requires.forEach(function (d) {
         var target = targetOf(row, d, s);
         if (!target) return;
         var f = s.find(function (x) { return x && String(x.id_) === target; });
         if (f && (f.required === true || f.required === 1 || f.required === '1')) return;
         var on = !el._free && (d.required || (m.id !== '' && Array.isArray(d.required_for) && d.required_for.indexOf(m.id) !== -1));
         var input = inputOf(el, target);
         if (input) input.setAttribute('aria-required', on ? 'true' : 'false');
         var star = document.getElementById(target + '_req');
         if (star) { star.textContent = on ? '*' : ''; star.title = on ? T('neededForPay') : ''; star.classList.toggle('efb-pf-req', on); }
      });
   }

   /** A logic rule sets a price field: its amount may be known only to the server. */
   function logicPrice(el) {
      var s = structure(el.getAttribute('data-formid')) || [], r = s[0] && s[0].logic_rules;
      return Array.isArray(r) && r.some(function (x) { return x && Array.isArray(x.actions) && x.actions.some(function (a) { return a && s.some(function (f) { return f && f.type === 'prcfld' && f.id_ === a.target; }); }); });
   }

   /** The calculation of an amount without a result: its output and the sentence with its name; null when a rule hides it (the server leaves it out). */
   function calcBox(id) {
      var w = document.getElementById(String(id)), out = document.getElementById(id + '_out');
      if (!w || !out || w.classList.contains('d-none') || w.style.display === 'none' || w.getAttribute('data-efb-logic-hidden') === '1') return null;
      var m = root.efb_var && root.efb_var.text && root.efb_var.text.calcErr, n = document.getElementById(id + '_lab') || document.getElementById(id + '_labG');
      m = m || (typeof efb_var !== 'undefined' && efb_var && efb_var.text && efb_var.text.calcErr) || T('invalidAmt');
      return { out: out, text: (n && n.textContent.trim() ? n.textContent.trim() + ': ' : '') + m };
   }

   /** The first amount to choose: a suggested amount of the field, else the first visible priced field's input. */
   function firstChoice(el) {
      var vis = function (n) { return n && n.offsetParent !== null; };
      var own = el.querySelector('[data-pf-preset],[data-pf-other]');
      if (vis(own)) return own;
      var body = document.getElementById('body_efb_' + el.getAttribute('data-formid')) || document, s = structure(el.getAttribute('data-formid')) || [];
      for (var i = 1; i < s.length; i++) {
         if (!s[i] || ['payRadio', 'paySelect', 'payCheckbox', 'payMultiselect', 'prcfld'].indexOf(s[i].type) === -1) continue;
         var w = body.querySelector('[id="' + s[i].id_ + '"]'), n = w && w.querySelector('input:not([type=hidden]),select,textarea');
         if (vis(n)) return n;
      }
      return null;
   }

   /** The parts of a request that belong to the chosen field: its id, the code, a payment this visit started before. */
   function extras(fid) {
      var el = current(fid), was = wasOf(fid);
      return el ? { field_id: el.getAttribute('data-pf'), coupon_code: el._coupon && !el._cpnOff ? el._coupon.code : '', prev: was ? refOf(was) : null } : {};
   }
   function wasOf(fid) { return Array.prototype.find.call(document.querySelectorAll('.efb-pf[data-formid="' + fid + '"]'), function (x) { return x._last; }); }

   /** The order costs nothing now: core-efb.js sends the form as an ordinary one. */
   function isFree(fid) { var el = current(fid); return !!(el && refresh(el) && el._free); }

   /** What it costs now, in the server's words: shown, and what Pay agrees to (expected_minor). Without an amount: Pay asks the server. */
   function must(el, d) {
      refresh(el);
      el._must = { key: el._key, q: d.total_minor > 0 && d.currency ? { ok: true, currency: d.currency, items: [], subtotal_minor: d.total_minor, total_minor: d.total_minor } : { ok: false, error: 'pay_needed' } };
      refresh(el);
   }

   /** The server did not take a form sent without a payment: true when it is said here (beside Pay, at the field, the code). */
   function refused(d, fid) {
      var el = current(fid);
      if (!el || !d || !(d.code === 'pay_needed' || FIXABLE.test(d.code || '') || isEarlier(d))) return false;
      if (d.code === 'pay_needed') must(el, d);
      stay(el, fid);
      if (isEarlier(d)) { var was = wasOf(fid) || el; earlier(was, fid, was._last, d); return true; }
      if (/^coupon_/.test(d.code) && el._cpnRefused) { status(el, '', ''); el._cpnRefused(d.m); return true; }
      refresh(el);
      status(el, d.m, 'error');
      if (d.field_id && d.field_id !== el.getAttribute('data-pf')) fieldMessage(el, d.field_id, d.m);
      return true;
   }

   /** QA r6 G1-2: a refusal the visitor can fix keeps the form: its step again, the sentence beside Pay. */
   var FIXABLE = /^(no_amount|invalid_selection|pwyw_out_of_range|below_min|above_max|method_(below_min|above_max|unavailable)|payer_(missing|invalid)|quote_changed|coupon_\w+)$/;
   function stay(el, fid) {
      if (typeof efb_go_to_step_direct === 'function') { try { efb_go_to_step_direct(Number(fid), stepOf(el) || stepsOf(fid)); } catch (e) { /* one step */ } }
      var s = el.querySelector('[data-pf-status]');
      if (s) s.focus();
   }

   /**
    * Pay without an amount. The form's own check first: what is missing is said at each field. Then the sentence beside
    * Pay, and at the price field that needs one, or the focus on the first thing to choose. refresh() takes it away with a total.
    */
   async function nothingToPay(el) {
      if (el._asking) return;
      el._asking = true;
      var ok = true;
      try { if (typeof fun_validation_efb_v4 === 'function') ok = (await fun_validation_efb_v4(Number(el.getAttribute('data-formid')))) !== false; } catch (e) { /* the sentence below */ }
      el._asking = false;
      if (!ok) { status(el, '', ''); return; }
      var c = firstChoice(el), at = (el._q || {}).field_id;
      status(el, T('noAmount'), 'error');
      el._zero = true;
      if (at && (structure(el.getAttribute('data-formid')) || []).some(function (x) { return x && !/^(calc|pay.+)$/.test(x.type) && String(x.id_) === at; }) && at !== el.getAttribute('data-pf') && fieldMessage(el, at, T('noAmount'))) return;
      if (c) c.focus();
   }

   function pay(el) {
      if (el._retryable && el._last) { retry(el); return; }
      var q = refresh(el);
      var ml = methodLimit(el, q);
      if (ml) { status(el, ml, 'error'); return; }
      var pm = payerCheck(el);
      if (pm) {
         // At the field (and once in the field's status line): no payments/create request is sent.
         status(el, pm.message, 'error');
         fieldMessage(el, pm.field_id, pm.message);
         return;
      }
      // Only what the visitor can fix here stops the click; the amount itself is the server's
      // (a price a logic rule computes may be unknown to this page and is computed there).
      // QA r6 G1-2: nothing chosen yet: say so beside Pay and focus the first thing to choose; nothing is sent.
      if (q && !q.ok && q.error === 'no_amount' && !logicPrice(el)) { nothingToPay(el); return; }
      // A calculation used as the amount has no result (÷ 0, a text): said here and at the calculation, nothing is sent.
      var cb = q && !q.ok && q.error === 'price_not_computable' && !logicPrice(el) ? calcBox(q.field_id) : null;
      if (cb) {
         status(el, cb.text, 'error');
         cb.out.setAttribute('tabindex', '-1');
         cb.out.focus();
         return;
      }
      if (q && !q.ok && q.error === 'pwyw_out_of_range') {
         var f = el.querySelector('[data-pf-other]') || el.querySelector('[data-pf-preset]'), lab = el.querySelector('.efb-pf-other-t');
         status(el, el._odd && lab ? T('format').replace('%1$s', lab.textContent.trim()).replace('%2$s', C().amountExample(el._odd, cur0(el), gw(el).exponents)) : T('invalidAmt'), 'error');
         if (f) f.focus();
         return;
      }
      if (q && !q.ok && (q.error === 'below_min' || q.error === 'above_max')) {
         status(el, (q.error === 'below_min' ? T('min') : T('max')).replace('%s', fmt(el, q.limit_minor, q.currency)) || T('invalidAmt'), 'error');
         return;
      }
      status(el, '', '');
      var fid = el.getAttribute('data-formid');
      PENDING[fid] = el;
      var body = document.getElementById('body_efb_' + fid);
      var send = body ? body.querySelector('#btn_send_efb') : null;
      if (send) { send.click(); return; }
      var next = body ? body.querySelector('#next_efb') : null;
      if (next) next.click();
   }

   /* ---- create --- */

   /** A short-lived browser token: printable ASCII, at most 4096 characters (the server checks again). */
   var okToken = function (t) { return typeof t === 'string' && t.length <= 4096 && /^[\x21-\x7E]+$/.test(t); };

   /**
    * The adapter's prepare(ctx) step, if it has one: {token, data} | null (nothing to add) | false
    * (the adapter showed its own message and the payment stops here). ctx: element, slot, formId,
    * gateway, method, quote (display only), status(msg, kind).
    */
   async function prepareFor(el, q) {
      var ad = adapters[el.getAttribute('data-gw')];
      if (!ad || typeof ad.prepare !== 'function') return null;
      var out;
      try {
         out = await Promise.race([
            Promise.resolve(ad.prepare({ element: el, slot: el.querySelector('[data-pf-slot="fields"]'), formId: el.getAttribute('data-formid'), gateway: el.getAttribute('data-gw'), method: el._method || '', quote: q && q.ok ? { total_minor: q.total_minor, currency: q.currency } : null, status: function (m, k) { status(el, m, k || 'info'); } })),
            new Promise(function (r) { setTimeout(function () { r(false); }, 300000); })
         ]);
      } catch (e) {
         throw new Error((e && e.message) || T('noScript'));
      }
      if (out === false) return false;
      if (!out || typeof out !== 'object') return null;
      var res = {};
      if (out.token != null) {
         if (!okToken(out.token)) throw new Error(T('noScript'));
         res.client_token = out.token;
      }
      if (out.data && typeof out.data === 'object' && !Array.isArray(out.data)) {
         res.client_data = {};
         Object.keys(out.data).slice(0, 20).forEach(function (k) { var v = out.data[k]; if (/^[a-z0-9_]{1,40}$/.test(k) && (typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean')) res.client_data[k] = typeof v === 'string' ? v.slice(0, 200) : v; });
      }
      return res;
   }

   /** core-efb.js: text of a theme or a plugin around the answer. */
   function read(r) { return root.efb_json_efb ? root.efb_json_efb(r) : r.json(); }

   async function post(route, body, sid, fid) {
      var opt = { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) };
      var resp;
      try {
         resp = typeof efb_fetch_public_request_efb === 'function'
            ? await efb_fetch_public_request_efb(V.rest + route, opt, 'payment', sid, fid)
            : await fetch(V.rest + route, opt);
      } catch (e) {
         var n = new Error(T('network')); n.efbNetwork = true; throw n;
      }
      try { return await read(resp); } catch (e) {
         var x = new Error(noWord()); throw x;
      }
   }

   /** Per form: the key of a request that got no answer. The site may have stored that order, so it is sent again, also with other
       answers or another gateway (the server closes that order then), until a payment starts or the server has spoken about it. */
   var LOST = {};
   async function submit(data, fid) {
      var el = PENDING[fid] || current(fid);
      if (!el) return false;
      if (HELD[fid] || HELD[0]) { if (!el.querySelector('[data-pf-ask]')) status(el, T(HELD[0] ? 'checking' : 'pending'), 'info'); stay(el, fid); return false; }
      el._attempt = LOST[fid] || el._attempt || uuid();
      el._sid = data.sid;
      var q = refresh(el);
      // A payment this visit started before (Try again, then the form sent instead): the server asks about it first.
      var was = wasOf(fid);
      var body = Object.assign({}, data, {
         pay: {
            prev: was ? refOf(was) : null,
            field_id: el.getAttribute('data-pf'),
            attempt_key: el._attempt,
            method: el._method || '',
            expected_minor: q && q.ok ? q.total_minor : null,
            coupon_code: el._coupon && !(q && q.couponOff) ? el._coupon.code : '',
            page_url: location.href.split('#')[0],
            locale: V.locale || ''
         }
      });
      var btn = el.querySelector('[data-pf-pay]');
      if (btn) { btn.setAttribute('aria-busy', 'true'); btn.disabled = true; }
      var fail = function (m, extra, code) {
         if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; }
         status(el, m, 'error');
         if (FIXABLE.test(code || '')) {
            stay(el, fid);
            if (/^coupon_/.test(code) && el._cpnRefused) { status(el, '', ''); el._cpnRefused(m); }
            return;
         }
         var res = { success: true, data: Object.assign({ success: false, m: m }, extra || {}) };
         if (typeof response_fill_form_efb === 'function') response_fill_form_efb(res, fid);
      };
      var json, sent = false;
      try {
         var prep = await prepareFor(el, q);
         if (prep === false) { fail(''); return false; }
         if (prep) Object.assign(body.pay, prep);
         sent = true;
         json = await post('create', body, data.sid, fid);
         if (body.pay.client_token) body.pay.client_token = ''; // used once
      } catch (e) {
         if (sent) LOST[fid] = el._attempt;
         // A thrown adapter step keeps its own message; a request that never reached the site says so.
         fail((e && e.efbNetwork) ? T('network') : ((e && e.message) || T('noScript')));
         return false;
      }
      var d = json && json.data ? json.data : {};
      if (!json || !json.success || !d.success || !d.pay) {
         if (!d.code || d.code === 'in_progress') LOST[fid] = el._attempt;
         else if (d.code === 'attempt_used' || isEarlier(d)) LOST[fid] = null;
         el._attempt = LOST[fid] || null;
         if (isEarlier(d) && (was || d.ref || (d.state || {}).state === 'paid')) {
            if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; }
            was = was || el; // not known here: the order whose answer was lost
            stay(was, fid);
            earlier(was, fid, was._last, d);
            return false;
         }
         // It costs nothing after all (this page could not know): sent as an ordinary form.
         if (d.code === 'pay_free' && typeof post_api_forms_efb === 'function') {
            el._must = null;
            if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; }
            delete data.payid;
            data.pay = extras(fid);
            post_api_forms_efb(data, fid);
            return false;
         }
         if (d.code === 'quote_changed') must(el, d);
         var m = d.m || (json && json.data && json.data.m) || (d.code === 'efb_rate_limited' ? T('rateLimited') : noWord());
         fail(m, d.field_id ? { field_id: d.field_id } : {}, d.code);
         // The server's payer check (or the provider refusing a payer value): the message at that field too.
         if (d.field_id && (d.code === 'payer_missing' || d.code === 'payer_invalid')) fieldMessage(el, d.field_id, m);
         return false;
      }
      LOST[fid] = null;
      return follow(el, d.pay, fid);
   }

   /**
    * "Try again" / "Get a new QR code": a new attempt for the same pending entry (payments/retry),
    * with a new attempt key; the form is not sent again. Falls back to nothing when the page does
    * not know the previous attempt (the visitor presses Pay and the form is sent as usual).
    */
   async function retry(el) {
      if (!el || !el._last) return false;
      var fid = el.getAttribute('data-formid');
      var ref = el._last;
      el._retryable = false;
      el._attempt = uuid();
      var btn = el.querySelector('[data-pf-pay]');
      if (btn) { btn.setAttribute('aria-busy', 'true'); btn.disabled = true; }
      status(el, T('newAttempt'), 'info');
      var json;
      try {
         var body = Object.assign(refOf(el), { attempt_key: el._attempt, method: el._method || '', locale: V.locale || '' });
         var prep = await prepareFor(el, refresh(el));
         if (prep === false) { if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; } el._retryable = true; return false; }
         if (prep) Object.assign(body, prep);
         json = await post('retry', body, el._sid || '', fid);
      } catch (e) {
         json = null;
         var netErr = !!(e && e.efbNetwork);
      }
      var d = json && json.data ? json.data : {};
      if (!json || !d.success || !d.pay) {
         if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; }
         el._attempt = null; // answers changed now, then Pay: another attempt, not this one's stored answers
         if (isEarlier(d)) { earlier(el, fid, ref, d); return false; }
         status(el, d.m || (netErr ? T('network') : noWord()), 'error');
         el._retryable = d.code !== 'retry_unavailable'; refresh(el);
         return false;
      }
      return follow(el, d.pay, fid, true);
   }

   /** QA r21 (decision 22): the open payment of this tab, for a later load of this page (it showed an empty form: he could
       pay twice). Also kept in memory (a form drawn later, no session storage). keepOpen(null) forgets it: paid, failed, cancelled. */
   var OPEN = null;
   function keepOpen(o) {
      OPEN = o || null;
      try { if (o) sessionStorage.setItem('efb_pay_open', JSON.stringify({ uid: o.uid, sig: o.sig, at: o.at })); else sessionStorage.removeItem('efb_pay_open'); } catch (e) { /* private mode */ }
   }

   var addr = function (qs) { var q = String(qs || new URLSearchParams(location.search)); return location.pathname + (q ? '?' + q : ''); };
   var keepLeft = function (el) { keepOpen({ uid: el._last.uid, sig: el._last.sig, at: addr() }); };
   /** The field's last payment, for a request that wants to start another one; sure: he said twice that he has not paid. */
   var refOf = function (el) { return { uid: el._last.uid, sig: el._last.sig, sure: el._sure ? 1 : 0 }; };
   /** The answers were changed after a payment that did not go through: Pay sends the form, not the stored entry. */
   function edited(el) { el._changed = true; if (el._retryable) { el._retryable = false; el._stored = null; if (el._cpnAgain) el._cpnAgain(); } }

   /* ---- the answers of a payment that did not go through --- */

   /**
    * The page that comes back from the provider is a new one: the answers wait in this tab only (sessionStorage), bound to
    * the payment's uid, and go when it is paid. Never passwords, files, recordings, signatures, card, account or national
    * numbers (what a saved draft leaves out too: efb_draft_rows_efb()): those are named, to be filled in again.
    * same: "Try again" for the same stored order: only the uid is new.
    */
   var KEPT = 'efb_pay_answers', TOUCHED = {};
   function kept() { try { return JSON.parse(sessionStorage.getItem(KEPT)) || null; } catch (e) { return null; } }
   function forget() { try { sessionStorage.removeItem(KEPT); } catch (e) { /* private mode */ } }
   function keepAnswers(el, fid, uid, same) {
      if (root.EFB_NO_LOCAL_SAVE || typeof efb_draft_rows_efb !== 'function') return;
      try {
         var old = same ? kept() : null;
         if (!old || old.fid !== String(fid)) {
            var all = sendRows(fid), secret = function (r) { return r.value === '@file@' || (typeof efb_mask_row_sensitive_efb === 'function' && efb_mask_row_sensitive_efb(r)); };
            var own = all.find(function (r) { return r.id_ === el.getAttribute('data-pf'); });
            old = {
               fid: String(fid),
               rows: efb_draft_rows_efb(fid).filter(function (r) { return !secret(r); }),
               lost: all.filter(function (r) { return secret(r) || /^(password|file|dadfile|esign|(audio|video|screen)_recorder|image|document|media|allformat|zip)$/.test(r.type || ''); }).map(function (r) { return { id_: r.id_, name: r.name }; }),
               amount: own ? String(own.value) : '', method: el._method || '', coupon: el._coupon && !el._cpnOff ? el._coupon.code : ''
            };
         }
         old.uid = uid;
         sessionStorage.setItem(KEPT, JSON.stringify(old));
      } catch (e) { forget(); }
   }

   /** The answers back in the fields of the new page. Nothing the visitor has changed there meanwhile is touched, and "Try again"
       still pays the stored order: only what he changes himself makes a new one (edited()). */
   async function answersBack(uid) {
      var a = kept(), fid = a && a.fid, body = document.getElementById('body_efb_' + fid);
      if (!a || a.uid !== uid || !Array.isArray(a.rows) || !body || typeof efb_apply_saved_rows_efb !== 'function') return;
      for (var n = 0; n < 400 && body.classList.contains('efb-waiting-' + fid); n++) await new Promise(function (r) { setTimeout(r, 50); });
      var rows = a.rows, focus = document.activeElement, has = function (list, x) { return list.some(function (r) { return r.id_ === x.id_; }); };
      if (TOUCHED[fid]) rows = rows.filter(function (r) { return !has(sendRows(fid), r); });
      else if (typeof efb_undo_defaults_efb === 'function') await efb_undo_defaults_efb(fid, rows);
      var skipped = await efb_apply_saved_rows_efb(fid, rows);
      // Once more: a rule may have shown a field only after its answer was put back.
      if ((structure(fid) || [{}])[0].logic_rules) skipped = await efb_apply_saved_rows_efb(fid, rows);
      var el = current(fid), T1 = !TOUCHED[fid];
      if (el && T1) {
         if (a.amount) {
            var pre = null, box = el.querySelector('[data-pf-el="amount"]'), other = box && box.querySelector('[data-pf-other]');
            if (box) box.querySelectorAll('[data-pf-preset]').forEach(function (b) { if (b.getAttribute('data-pf-preset') === a.amount) pre = b; });
            if (box) select(box, pre);
            if (!pre && other) other.value = a.amount;
            if (pre || other) setDonation(el, a.amount);
         }
         var m = a.method && el.querySelector('[data-pf-method="' + a.method.replace(/[^A-Za-z0-9_-]/g, '') + '"]'), sel = el.querySelector('[data-pf-method-select]');
         if (m) m.click();
         else if (sel && a.method) { sel.value = a.method; el._method = sel.value; }
         if (a.coupon && el._cpnBack) el._cpnBack(a.coupon);
      }
      if (el) refresh(el);
      var gone = (a.lost || []).concat(rows.filter(function (r) { return skipped.indexOf(r.id_) !== -1; }));
      var names = typeof efb_skipped_names_efb === 'function' ? efb_skipped_names_efb(gone.map(function (r) { return r.id_; }), gone) : '';
      if (names && typeof efb_draft_banner_efb === 'function') efb_draft_banner_efb(fid, efb_f11_text_efb('draftRestoredSome', 'Most of your saved answers were restored. Please fill in again: %s. Also enter files and passwords again.').replace('%s', names), 'info', false);
      if (focus && focus !== document.activeElement && focus !== document.body && focus.focus) focus.focus({ preventScroll: true });
   }
   /** What the server answered for a new attempt (create or retry): the provider's page, an adapter, or polling. */
   function follow(el, p, fid, same) {
      el._last = { uid: p.uid, sig: p.sig };
      el._sure = 0;
      el._changed = false;
      track(el);
      keepOpen(null);
      el._pollUntil = p.poll_until || 0;
      var banner = el.querySelector('[data-pf-el="test"]');
      if (banner) banner.hidden = !p.test_mode;
      try { sessionStorage.setItem('efb_pay_' + fid, p.uid); } catch (e) { /* private mode */ }
      keepAnswers(el, fid, p.uid, same);
      var next = p.next || { type: 'none' };
      if (next.type === 'redirect' && next.url) {
         status(el, T('redirect'), 'info');
         var fs = document.getElementById('body_efb_' + fid);
         var fin = fs && typeof efb_get_final_step_efb === 'function' ? efb_get_final_step_efb(fid, fs) : null;
         if (fin) fin.innerHTML = '<div class="efb text-center my-3" role="status"><div class="efb spinner-border" aria-hidden="true"></div><p class="efb mt-2">' + C().esc(T('redirect')) + '</p></div>';
         keepLeft(el);
         el._left = true;
         location.assign(next.url);
         return true;
      }
      var ad = adapters[p.gateway];
      if (ad && typeof ad.mount === 'function') {
         ad.mount({ element: el, slot: el.querySelector('[data-pf-slot="fields"]'), payment: p, next: next, poll: function () { keepLeft(el); return watch(el, p, fid); }, retry: function () { return retry(el); } });
         return true;
      }
      return watch(el, p, fid);
   }

   /* ---- status / return --- */

   /** The site's answer about a payment. Rejects when there is none: no connection, 30 s of silence, an error page, 429
       (error.wait: the seconds to pause, from Retry-After), an answer that does not name a state. */
   async function getStatus(uid, sig) {
      var stop = root.AbortController ? new AbortController() : null, t = setTimeout(function () { if (stop) stop.abort(); }, 30000), e = new Error('no answer');
      try {
         var r = await fetch(V.rest + 'status' + (V.rest.indexOf('?') < 0 ? '?' : '&') + 'p=' + encodeURIComponent(uid) + '&s=' + encodeURIComponent(sig), { cache: 'no-store', credentials: 'same-origin', signal: stop ? stop.signal : undefined });
         var h = (r.headers && r.headers.get('Retry-After')) || '', d = null;
         try { d = await read(r); } catch (x) { /* not JSON */ }
         if (d && r.status !== 429 && (/^(paid|failed|pending)$/.test(d.state) || (d.state === 'unknown' && r.status === 404))) return d;
         e.wait = Math.min(900, Math.max(0, Number(h) || (Date.parse(h) - Date.now()) / 1000 || Number(d && d.retry_after) || 0));
      } finally { clearTimeout(t); }
      throw e;
   }
   var lostAs = function (e) { return { state: 'pending', wait: (e && e.wait) || 0 }; };

   function done(fid, st, n) {
      var body = document.getElementById('body_efb_' + fid);
      // Back from the provider and the answer is here before core-efb.js has set the form up (it draws the confirmation): in a moment, 20 s at most.
      if (!st.redirect && body && body.classList.contains('efb-waiting-' + fid) && !(n > 400)) { setTimeout(function () { done(fid, st, (n || 0) + 1); }, 50); return; }
      document.title = (st.state === 'paid' ? T('titleOk') : T('titleFail')) + ' — ' + document.title;
      if (st.state === 'paid') {
         if (st.redirect) { location.href = st.redirect; return; }
         if (body) {
            body.querySelectorAll('fieldset[data-step]').forEach(function (f) { f.classList.add('d-none'); });
            body.classList.add('efb-pf-done');
            var fin = typeof efb_get_final_step_efb === 'function' ? efb_get_final_step_efb(fid, body) : null;
            if (fin) fin.classList.remove('d-none');
            complete(fid, body);
         }
         if (typeof response_fill_form_efb === 'function') {
            try { response_fill_form_efb({ success: true, data: { success: true, ID: fid, track: st.track || '', nonce: '' } }, fid); } catch (e) { /* no final step */ }
         }
         var msg = document.querySelector('#body_efb_' + fid + ' .efb-pf-status') || null;
         if (msg) msg.textContent = st.message || T('success');
         // §25.3: the printable receipt (a signed link from the server; opened in a new tab).
         if (st.receipt && /^https?:\/\//.test(st.receipt)) {
            var fin2 = body ? (body.querySelector('.efb-pf-receipt-wrap') || null) : null;
            // In the thank-you message the visitor sees (the payment field's step is hidden once paid).
            var fin3 = body && typeof efb_get_final_step_efb === 'function' ? efb_get_final_step_efb(fid, body) : null;
            var host = (fin3 && !fin3.classList.contains('d-none') ? fin3 : null) || msg || body;
            if (host && !fin2) {
               var p = document.createElement('p');
               p.className = 'efb efb-pf-receipt-wrap';
               var a = document.createElement('a');
               a.className = 'efb efb-pf-receipt'; a.href = st.receipt; a.target = '_blank'; a.rel = 'noopener noreferrer';
               a.textContent = T('receipt');
               p.appendChild(a);
               (host === msg && msg.parentNode ? msg.parentNode : host).appendChild(p);
            }
         }
         var live = document.getElementById('efb-pf-live-' + fid);
         if (live) live.textContent = st.message || T('success');
      }
   }

   /** QA3-017: the steps indicator complete (step max + 1 of max + 1), as after the form's own Send. */
   function complete(fid, body) {
      var max = stepsOf(fid) + 1, shell = body.querySelector('.efb-sp'), ok = false;
      var sync = typeof efbStepsSyncEfb === 'function' ? efbStepsSyncEfb : root.efb_steps_sync_fallback_efb;
      try { ok = !!(shell && sync) && sync(shell, max, max, (root.efb_var && root.efb_var.text && root.efb_var.text.finish) || '') !== false; } catch (e) { /* the bar below */ }
      if (!ok) body.querySelectorAll('.progress-bar-efb, .efb-sp__fill').forEach(function (b) { b.style.width = '100%'; });
      body.dataset.currentstep = String(max);
   }

   /** QA3-001: a failed, cancelled or open return opens the field's step (its message and "Try again"). */
   function openStep(el, fid) {
      var n = stepOf(el);
      var body = document.getElementById('body_efb_' + fid);
      var fs = el.closest('fieldset[data-step]');
      if (!n || !body || !fs) return;
      if (!fs.classList.contains('d-none') && String(body.dataset.currentstep || '1') === String(n)) return;
      if (typeof efb_go_to_step_direct === 'function') { try { efb_go_to_step_direct(Number(fid), n); } catch (e) { /* the steps below */ } }
      if (fs.classList.contains('d-none')) {
         body.querySelectorAll('fieldset[data-step]').forEach(function (f) { f.classList.toggle('d-none', f !== fs); });
         body.dataset.currentstep = String(n);
      }
   }

   /** Until when to keep asking: the server's poll_until (the gateway's pending_ttl()), else 15 minutes; at most 24 hours. */
   function untilOf(sec) {
      var now = Date.now();
      var u = Number(sec) > 0 ? Number(sec) * 1000 : now + 15 * 60 * 1000;
      return Math.min(now + 24 * 3600 * 1000, Math.max(now + 60 * 1000, u));
   }

   /** The one question that runs for a field (a new one ends the one before). */
   function track(el) {
      if (el._watch) { el._watch.on = false; el._watch.wake(); }
      return (el._watch = { on: true, wake: function () {} });
   }
   var pause = function (w, ms) { return new Promise(function (r) { w.wake = r; setTimeout(r, ms); }); };

   /** The buttons under the payment's message: [[text, onclick], …], none: taken away. Those that are there stay (the focus). */
   function askBox(el, list) {
      var s = el.querySelector('[data-pf-status]'), box = el.querySelector('[data-pf-ask]');
      if (!s) return;
      if (!box && list.length) { box = document.createElement('div'); box.className = 'efb efb-pf-ask'; box.setAttribute('data-pf-ask', ''); s.insertAdjacentElement('afterend', box); }
      if (!box) return;
      var was = box.contains(document.activeElement);
      while (box.children.length > list.length) box.lastChild.remove();
      list.slice(box.children.length).forEach(function (x) {
         var b = document.createElement('button');
         b.type = 'button'; b.className = 'efb btn btn-outline-secondary btn-sm'; b.textContent = x[0];
         b.addEventListener('click', x[1]);
         box.appendChild(b);
      });
      if (was && !box.contains(document.activeElement)) s.focus();
      if (!list.length) box.remove();
   }

   /** "I have not paid, start again": the server asks the provider about that payment and closes it there when it can
       (payments/retry with close). Resolves to its answer; {} when there is none within 30 s. */
   async function giveUp(ref, el, fid) {
      try {
         var j = await Promise.race([post('retry', { uid: ref.uid, sig: ref.sig, close: 1, sure: ref.sure ? 1 : 0, locale: V.locale || '' }, (el && el._sid) || '', fid), new Promise(function (r) { setTimeout(r, 30000); })]);
         return (j && j.data) || {};
      } catch (e) { return {}; }
   }

   /** The server's word about an earlier payment instead of a new one: it was paid, or nobody knows yet (pay_wait). */
   var isEarlier = function (d) { return /^pay_(paid|wait)$/.test(d.code || ''); };
   /** ...and what the page makes of it: true when that payment is over (paid, failed, closed), or the visitor may go on (his second step). */
   function settle(el, fid, ref, d) {
      var st = d.state || {};
      if (!el._last || el._last.uid !== ref.uid) el._sure = 0;
      el._last = ref;
      if (st.state === 'paid' || st.state === 'failed') { show(el, fid, st); return true; }
      if (!d.success) return false;
      show(el, fid, { state: 'failed', can_retry: true, message: T('goOn') });
      el._sure = 1;
      watchQuiet(el, { uid: ref.uid, sig: ref.sig, poll_until: st.poll_until }, fid);
      return true;
   }
   function earlier(el, fid, ref, d) {
      ref = d.ref || ref; // the one that is open: not always the one that was pressed
      if (settle(el, fid, ref, d)) return;
      keepLeft(el);
      confirmIt(el, fid, { uid: ref.uid, sig: ref.sig, poll_until: (d.state || {}).poll_until, say: d.m, sure: d.sure ? 1 : 0, busy: d.busy, opening: (d.state || {}).opening });
   }
   /** The money may have left already: no second payment while this one is confirmed. */
   async function confirmIt(el, fid, p) {
      hold(fid, true);
      if ((await watch(el, p, fid, true)) === false) hold(fid, false);
   }

   /** Asks until the payment is paid or failed (true), the time is over (false) or something else took its place (null). ask: the
       buttons at once, else after a minute, so that nobody is stuck. p.say, p.sure, p.busy, p.opening (said until it is open): from the server. */
   async function watch(el, p, fid, ask) {
      var delay = 3000, until = untilOf(p.poll_until || (el && el._pollUntil)), t0 = Date.now(), w = track(el), said = null, own = p.say || '', busy = p.busy, opening = p.opening, asking = false, over = false, ref = { uid: p.uid, sig: p.sig, sure: p.sure };
      var say = function (m) { if (m !== said) status(el, m, 'info'); said = m; };
      var leave = async function () {
         if (asking) return;
         asking = true;
         say(T('checking'));
         var d = await giveUp(ref, el, fid);
         asking = false;
         if (!w.on) return;
         if (!d.code && !d.success && ref.sure) d = { success: true };
         var other = d.ref && d.ref.uid !== ref.uid;
         if (other || settle(el, fid, ref, d)) { over = true; w.on = false; w.wake(); askBox(el, []); if (other) earlier(el, fid, ref, d); return; }
         busy = d.busy;
         opening = (d.state || {}).opening;
         if (!d.code || d.sure) ref.sure = 1; // no answer, or it cannot be closed: his next press is the second step
         own = d.m || T('unsure');
         draw();
      };
      var draw = function () {
         var open = ask || Date.now() - t0 > 60000;
         if (!asking) say(own || T(open ? 'notSure' : 'pending'));
         if (open && !el.offsetParent) openStep(el, fid); // the final step ("sending…") is shown instead
         if (open) askBox(el, [[T('askNow'), function () { w.wake(); }]].concat(busy ? [] : [[T('notPaid'), leave]]));
      };
      if (ask) draw(); else say(T('checking'));
      while (w.on && Date.now() < until) {
         var st;
         try { st = await getStatus(p.uid, p.sig); } catch (e) { st = lostAs(e); }
         if (!w.on) break;
         if (st.state === 'paid' || st.state === 'failed') { w.on = false; askBox(el, []); show(el, fid, st); return true; }
         if (st.poll_until) { until = untilOf(st.poll_until); if (opening && !st.opening) { own = ''; opening = 0; } }
         draw();
         await pause(w, Math.max(delay, (st.wait || 0) * 1000));
         delay = Math.min(15000, Math.round(delay * 1.5));
      }
      if (over || !w.on) return over || null;
      askBox(el, []);
      return false;
   }

   /** Polls without the "checking" texts (the visitor already sees what to do); shows the end when paid or failed. */
   async function watchQuiet(el, p, fid) {
      var delay = 4000, until = untilOf(p.poll_until), st = {}, w = track(el);
      while (Date.now() < until) {
         await pause(w, Math.max(delay, (st.wait || 0) * 1000));
         if (!w.on) return;
         try { st = await getStatus(p.uid, p.sig); } catch (e) { st = lostAs(e); }
         if (!w.on || (p.free && st.state === 'failed')) return; // the visitor fills in the form anew: only "paid" is news
         if (st.state === 'paid' || st.state === 'failed') { show(p.free && st.form_id ? current(st.form_id) || el : el, st.form_id || fid, st); return; }
         delay = Math.min(15000, Math.round(delay * 1.5));
      }
   }

   /** QA r21: while a payment that came back is being confirmed the form takes no other one: the choice of gateway and
       every Pay are off (in view: the payment's own box, which says that we wait). */
   var HELD = {};
   function hold(fid, on) {
      if (!on && !HELD[fid]) return;
      HELD[fid] = on;
      document.querySelectorAll('[data-pf-choose][data-formid="' + fid + '"], .efb-pf[data-formid="' + fid + '"] [data-pf-pay]').forEach(function (n) { n.disabled = on; });
      document.querySelectorAll('.efb-pf[data-formid="' + fid + '"]').forEach(refresh);
   }

   function show(el, fid, st) {
      keepOpen(null);
      if (st.state !== 'paid') hold(fid, false);
      if (st.state === 'paid') {
         forget();
         if (el) { status(el, st.message || T('success'), 'ok'); el._last = null; el._retryable = false; } // a later order is a new one
         done(fid, st);
         return;
      }
      if (!el) return;
      var s = el.querySelector('[data-pf-status]');
      status(el, st.message || T('fail'), 'error');
      // Answers changed while we waited: Pay (or Submit) sends the form as it is now, the server closes that payment first.
      if (el._changed) { el._retryable = true; edited(el); }
      else if (st.can_retry && s) {
         // A new attempt for the same entry when the page knows the last one; else the form is sent again.
         el._retryable = !!el._last;
         var b = document.createElement('button');
         b.type = 'button';
         b.className = 'efb btn btn-outline-secondary btn-sm ms-2 efb-pf-retry';
         b.textContent = T('tryAgain');
         b.addEventListener('click', function () {
            if (el._retryable && el._last) { retry(el); return; }
            el._attempt = null; status(el, '', ''); var pb = el.querySelector('[data-pf-pay]'); if (pb) { pb.disabled = false; pb.focus(); }
         });
         s.appendChild(b);
      }
      var btn = el.querySelector('[data-pf-pay]');
      if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; }
      refresh(el);
      s && s.focus();
   }

   /**
    * The first real answer about the payment the visitor came back from. While there is none, he may have paid: each form it
    * can belong to is held and says so (also one that is drawn meanwhile: redraw), and the site is asked again after 2, 4,
    * 8 … 60 s (a 429's own time first), when the connection is back, and by the button. After a minute a second button is
    * for who has not paid (giveUp(), and without an answer a second press). Resolves to the answer (ref.got: giveUp()'s), or
    * null: the visitor took the form back.
    */
   var LATE = false, redraw = null;
   async function answer(ref) {
      var ids = [], drawn = [], st = null, free = false, msg = '', own = '', list = [], asking = false, delay = 2000, t0 = Date.now(), opened = false, w = { wake: function () {} };
      var each = function (f) { ids.forEach(function (id) { var el = current(id); if (el) f(el, id); }); };
      var draw = redraw = function () {
         var fields = Array.prototype.slice.call(document.querySelectorAll('.efb-pf[data-formid]')), mine = [];
         // In the tab that paid the form is known; elsewhere it can be any payment form of the page.
         try { mine = fields.filter(function (el) { return sessionStorage.getItem('efb_pay_' + el.getAttribute('data-formid')) === ref.uid; }); } catch (e) { /* private mode */ }
         ids = (mine.length ? mine : fields).map(function (el) { return el.getAttribute('data-formid'); }).filter(function (f, i, a) { return a.indexOf(f) === i; });
         HELD[0] = !mine.length;
         each(function (el, id) {
            if (drawn.indexOf(el) < 0) { drawn.push(el); hold(id, true); }
            if (el._said !== msg) status(el, msg, 'info');
            el._said = msg;
            askBox(el, list);
         });
      };
      var say = function (m) { msg = m; draw(); };
      var openIt = function () { if (!opened && ids.length === 1) each(function (el, id) { openStep(el, id); el.scrollIntoView({ block: 'center' }); }); opened = true; };
      var press = function () { say(T('checking')); w.wake(); };
      var leave = async function () {
         if (asking) return;
         asking = true;
         say(T('checking'));
         var d = await giveUp(ref, current(ids[0]), ids[0] || '');
         asking = false;
         if (d.state) { st = d.state; ref.got = d; } else if (ref.sure && !d.code) free = true; else { ref.sure = 1; own = d.m || T('unsure'); }
         w.wake();
      };
      say(T('checking'));
      var slow = setTimeout(openIt, 1500);
      root.addEventListener('online', press);
      while (!st && !free) {
         var s = 0, got = null;
         if (!own) try { got = await getStatus(ref.uid, ref.sig); if (got.state !== 'unknown' && !got.form_id) got = null; } catch (e) { s = e.wait || 0; }
         st = st || got;
         if (st || free) break;
         openIt();
         var late = Date.now() - t0 > 60000;
         list = [[T('askNow'), press]].concat(late ? [[T('notPaid'), leave]] : []);
         if (!asking) say(own || (late && root.efb_request_health && root.efb_request_health.payment_pending_message) || T('noAnswer'));
         own = '';
         await new Promise(function (r) { w.wake = r; if (Date.now() - t0 < 864e5) setTimeout(r, Math.max(delay, s * 1000)); });
         delay = Math.min(60000, delay * 2);
      }
      clearTimeout(slow);
      root.removeEventListener('online', press);
      redraw = null;
      HELD[0] = false;
      Object.keys(HELD).forEach(function (id) { hold(id, false); });
      var first = true;
      each(function (el) {
         status(el, free ? T('goOn') : '', 'info');
         askBox(el, []);
         if (free) {
            el._last = ref; el._sure = 1;
            if (first) watchQuiet(el, { uid: ref.uid, sig: ref.sig, free: true }, el.getAttribute('data-formid'));
            first = false;
         } else if (st.state === 'unknown') { status(el, T('noPayment'), 'error'); openIt(); }
      });
      drawn.forEach(function (el) { el._said = undefined; });
      return free ? null : st;
   }

   async function returned(same) {
      var qs = new URLSearchParams(location.search);
      // c: back through the provider's own cancel link, and the provider had just said that nothing was paid (handle_return()).
      var uid = qs.get('efb_pay'), sig = qs.get('efb_ps'), c = qs.get('efb_pc') === '1';
      if (!uid) try { var o = OPEN || JSON.parse(sessionStorage.getItem('efb_pay_open')); if (o && o.at === addr()) { uid = o.uid; sig = o.sig; c = !!o.c; } } catch (e) { /* nothing kept */ }
      if (!uid || !sig || !/^[0-9A-Za-z]{22}$/.test(uid) || !/^[0-9a-f]{32}$/.test(sig)) return;
      qs.delete('efb_pay'); qs.delete('efb_ps'); qs.delete('efb_pc');
      var ref = { uid: uid, sig: sig, at: addr(qs), c: c };
      keepOpen(ref);
      var st = await answer(ref);
      try { history.replaceState(history.state, '', addr(qs) + location.hash); } catch (e) { /* old browser */ }
      if (!st || !st.form_id) { keepOpen(null); if (!same) answersBack(uid); return; }
      var fid = String(st.form_id);
      // §25.4: back from the provider of the gateway the visitor chose.
      var radio = st.field_id ? document.querySelector('[data-pf-choose][data-formid="' + fid + '"] [data-pf-gw-choice][value="' + String(st.field_id).replace(/[^A-Za-z0-9_-]/g, '') + '"]') : null;
      if (radio && !radio.checked) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
      var el = current(fid);
      if (el) {
         var banner = el.querySelector('[data-pf-el="test"]');
         if (banner) banner.hidden = !st.test_mode;
         el._last = ref;
         if (st.total_minor > 0 && st.currency) { el._stored = { total_minor: Number(st.total_minor), currency: String(st.currency) }; refresh(el); }
         if (st.state !== 'paid') openStep(el, fid);
         el.scrollIntoView({ block: 'center' });
      }
      if (!el && st.state !== 'paid') { LATE = true; return; } // the form may be drawn later (a pop-up): asked again then
      if (st.state !== 'paid' && !same) answersBack(uid); // (same: the page as he left it, still filled in)
      if (ref.got && el) { // the visitor said that he has not paid, before the first answer came
         if (ref.got.code) earlier(el, fid, ref, ref.got); else settle(el, fid, ref, ref.got);
         return;
      }
      if (st.state === 'pending' && c && !st.busy) {
         // Back through the provider's cancel link and still open there: say so and offer Try again
         // (a new attempt cancels the open one); the page keeps watching in case it is paid after all.
         show(el, fid, { state: 'failed', can_retry: true, message: T('returnedCancel') });
         el._sure = 1; // he left by the provider's own link
         watchQuiet(el, { uid: uid, sig: sig, poll_until: st.poll_until }, fid);
         return;
      }
      if (st.state === 'pending') confirmIt(el, fid, { uid: uid, sig: sig, poll_until: st.poll_until, opening: st.opening, say: st.opening && st.message });
      else show(el, fid, st);
   }

   function init() {
      document.querySelectorAll('.efb-pf[data-pf][data-formid]').forEach(setup);
      document.querySelectorAll('[data-pf-choose]').forEach(chooserSetup);
      returned();
   }

   // Back to a page the browser kept as it was left for the provider: what became of that payment, with the form still filled in.
   root.addEventListener('pageshow', function (e) {
      if (!e.persisted) return;
      document.querySelectorAll('.efb-pf[data-formid]').forEach(function (el) { if (el._left && el._last) { el._left = false; keepLeft(el); returned(true); } });
   });

   var timer = null;
   var schedule = function () {
      if (timer) clearTimeout(timer);
      timer = setTimeout(function () { document.querySelectorAll('.efb-pf[data-pf][data-formid]').forEach(function (el) { if (el._efbPay) refresh(el); }); }, 60);
   };
   ['change', 'input', 'click', 'keyup'].forEach(function (t) { document.addEventListener(t, schedule, true); });
   ['change', 'input'].forEach(function (t) { document.addEventListener(t, function (e) {
      var n = e.isTrusted && e.target.closest ? e.target : null, body = n && n.closest('[id^="body_efb_"]');
      if (body && (n.closest('[data-pf-other]') || !n.closest('.efb-pf,[data-pf-choose]'))) { TOUCHED[body.id.slice(9)] = true; body.querySelectorAll('.efb-pf[data-formid]').forEach(edited); }
   }, true); });

   root.EFBPay = {
      version: 1,
      isGateway: function (slug) { return !!(V.gateways && Object.prototype.hasOwnProperty.call(V.gateways, slug)); },
      submit: submit,
      /** The phase-2 parts of a payments/quote request (F10 review page): the chosen gateway field and the code. */
      extras: extras,
      /** An order that costs nothing: is it one now, and the answer of the server that refused it. */
      free: isFree,
      refused: refused,
      refresh: function (fid) { document.querySelectorAll('.efb-pf[data-formid="' + fid + '"]').forEach(refresh); },
      /** A gateway add-on's browser adapter: EFBPay.registerAdapter('<slug>', {prepare(ctx){…}, mount(ctx){…}}).
          prepare(ctx) (optional) runs before payments/create and resolves to {token, data}, null or false. */
      registerAdapter: function (slug, a) { if (typeof slug === 'string' && a) adapters[slug] = a; },
      poll: function (uid, sig, fid) { var el = document.querySelector('.efb-pf[data-formid="' + fid + '"]'); return watch(el, { uid: uid, sig: sig }, fid); },
      /** A new attempt for the same pending entry (a new QR, "Try again"): EFBPay.retry(fieldElement). */
      retry: function (el) { return retry(el && el.nodeType ? el : document.querySelector('.efb-pf[data-formid="' + el + '"]')); }
   };

   if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(init, 0); });
   else setTimeout(init, 0);
   // Forms drawn later (popups, page builders): set up when they appear.
   var tries = 0;
   var again = setInterval(function () { tries++; document.querySelectorAll('.efb-pf[data-pf][data-formid]').forEach(setup); document.querySelectorAll('[data-pf-choose]').forEach(chooserSetup); if (tries > 20) clearInterval(again); }, 500);
})(typeof window !== 'undefined' ? window : null);
