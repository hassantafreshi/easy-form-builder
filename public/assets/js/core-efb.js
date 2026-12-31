let exportView_emsFormBuilder = [];
let stepsCount;
let sessionPub_emsFormBuilder = "reciveFromClient"

/* Submit, Next and Previous are <button type="button"> (F16 phase 2): the browser gives them Enter and Space.
 * A site that keeps the old links (setting legacy_link_buttons / filter efb_legacy_link_buttons) has
 * <a role="button" tabindex="0"> without href: this gives those the keys of a real button (WCAG 2.1.1). It
 * never runs for a <button>, so a key press is one click, never two. */
document.addEventListener('keydown', function (e) {
  if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') return;
  var t = e.target;
  if (!t || t.tagName !== 'A' || t.getAttribute('role') !== 'button' || t.hasAttribute('href') || !t.classList.contains('efb')) return;
  e.preventDefault();
  t.click();
});

function efb_steps_debug_efb(eventName, details) {
  try {
    if (typeof window === 'undefined' || window.EFB_STEPS_DEBUG !== true) return;
    if (typeof console !== 'undefined' && typeof console.log === 'function') {
      console.log('[EFB Steps Debug]', eventName, details || {});
    }
  } catch (e) {}
}

function efb_steps_dom_debug_efb(form_id, scope) {
  try {
    const root = scope || document;
    const body = document.getElementById('body_efb_' + form_id);
    const shell = body ? body.querySelector('.efb-sp') : root.querySelector('.efb-sp');
    const row = body ? body.querySelector('#steps-efb') : root.querySelector('#steps-efb');
    const ring = shell ? shell.querySelector('.efb-sp__ring') : null;
    const fill = shell ? (shell.querySelector('.efb-sp__fill') || shell.querySelector('.progress-bar-efb')) : null;
    const active = row ? row.querySelector('.efb-sp__item.is-active, li.active') : null;
    return {
      form_id: form_id,
      body_found: !!body,
      body_currentstep: body && body.dataset ? body.dataset.currentstep : null,
      body_steps: body && body.dataset ? body.dataset.steps : null,
      shell_found: !!shell,
      shell_classes: shell ? shell.className : null,
      row_found: !!row,
      row_items: row ? row.querySelectorAll('li').length : 0,
      sp_items: shell ? shell.querySelectorAll('.efb-sp__item').length : 0,
      active_id: active ? active.id : null,
      active_num: active ? active.getAttribute('data-num') : null,
      ring_found: !!ring,
      ring_pct: ring ? ring.style.getPropertyValue('--efb-sp-pct') : null,
      ring_text: shell && shell.querySelector('.efb-sp__ring-in') ? shell.querySelector('.efb-sp__ring-in').textContent : null,
      fill_found: !!fill,
      fill_width: fill ? fill.style.width : null,
      sync_function: typeof efbStepsSyncEfb
    };
  } catch (e) {
    return { form_id: form_id, snapshot_error: e && e.message ? e.message : String(e) };
  }
}

function efb_steps_counter_text_fallback_efb(current, total) {
  const tpl = (typeof efb_var !== 'undefined' && efb_var && efb_var.text && efb_var.text.stepXofY)
    ? efb_var.text.stepXofY
    : 'Step %1$s of %2$s';
  return String(tpl).replace('%1$s', current).replace('%2$s', total);
}

function efb_steps_complete_text_fallback_efb(percent) {
  const tpl = (typeof efb_var !== 'undefined' && efb_var && efb_var.text && efb_var.text.percentComplete)
    ? efb_var.text.percentComplete
    : '%s complete';
  return String(tpl).replace('%s', percent + '%');
}

function efb_steps_sync_fallback_efb(scope, current, total, currentName) {
  let root = null;
  if (!scope) {
    root = document.querySelector('.efb-sp');
  } else if (scope.classList && scope.classList.contains('efb-sp')) {
    root = scope;
  } else if (scope.querySelector) {
    root = scope.querySelector('.efb-sp');
  } else {
    root = document.querySelector('.efb-sp[data-formid="' + scope + '"]') || document.querySelector('.efb-sp');
  }
  if (!root) {
    efb_steps_debug_efb('core-fallback:stop:root-missing', { requested_step: current, requested_total: total });
    return false;
  }

  const items = root.querySelectorAll('.efb-sp__item');
  const rowLen = items.length || root.querySelectorAll('#steps-efb li').length;
  total = rowLen || Number(total) || 1;
  current = Number(current) || 1;
  if (current < 1) current = 1;
  if (current > total) current = total;

  let activeName = '';
  for (let i = 0; i < items.length; i++) {
    const num = Number(items[i].getAttribute('data-num')) || (i + 1);
    const state = num < current ? 'is-done' : (num === current ? 'is-active' : 'is-todo');
    items[i].classList.remove('is-done', 'is-active', 'is-todo');
    items[i].classList.add(state);
    if (num === current) {
      items[i].classList.add('active');
      const lab = items[i].querySelector('.efb-sp__label');
      activeName = lab ? lab.textContent : '';
    } else {
      items[i].classList.remove('active');
    }
  }

  const percent = Math.round((current / total) * 10000) / 100;
  const readable = Math.round(percent);
  const counter = efb_steps_counter_text_fallback_efb(current, total);
  const name = typeof currentName === 'string' && currentName !== '' ? currentName : activeName;
  const setText = (sel, value) => {
    root.querySelectorAll(sel).forEach((el) => { el.textContent = value; });
  };

  setText('.efb-sp__counter', counter);
  setText('.efb-sp__metaname', counter);
  setText('.efb-sp__pct', readable + '%');
  if (items.length || (typeof currentName === 'string' && currentName !== '')) setText('.efb-sp__curname', name);
  setText('.efb-sp__ringsub', counter + ' \u00b7 ' + efb_steps_complete_text_fallback_efb(readable));
  setText('.efb-sp__ring-in', current + '/' + total);

  const fill = root.querySelector('.efb-sp__fill') || root.querySelector('.progress-bar-efb');
  if (fill) {
    fill.style.width = percent + '%';
    fill.setAttribute('aria-valuenow', percent);
  }

  const segs = root.querySelectorAll('.efb-sp__seg');
  for (let s = 0; s < segs.length; s++) {
    const n = s + 1;
    segs[s].classList.remove('is-done', 'is-active', 'is-todo');
    segs[s].classList.add(n < current ? 'is-done' : (n === current ? 'is-active' : 'is-todo'));
  }

  const ring = root.querySelector('.efb-sp__ring');
  if (ring) ring.style.setProperty('--efb-sp-pct', percent);

  efb_steps_debug_efb('core-fallback:done', {
    current: current,
    total: total,
    percent: percent,
    name: name,
    items: items.length,
    fill_found: !!fill,
    ring_found: !!ring,
    ring_pct: ring ? ring.style.getPropertyValue('--efb-sp-pct') : null
  });
  return true;
}

/**
 * Conditional logic adapter. The addon-owned public runtime is the only engine
 * allowed to execute saved rules.
 */
function efb_get_logic_runtime_efb() {
  if (typeof window === 'undefined') return null;
  const runtime = window.efb_logic_runtime || window.EFBConditionalLogic;
  return runtime && typeof runtime.evaluate === 'function' ? runtime : null;
}

function fun_statement_logic_efb(triggeredId, triggeredType, formId) {
  const runtime = efb_get_logic_runtime_efb();
  if (!runtime) return;
  let resolvedFormId = formId;
  if ((resolvedFormId === undefined || resolvedFormId === null) && typeof infer_form_id_by_field_efb === 'function') {
    resolvedFormId = infer_form_id_by_field_efb(triggeredId);
  }
  return runtime.evaluate(resolvedFormId || 0);
}

let stepNames_emsFormBuilder = [`t`, ``, ``];
let currentTab_emsFormBuilder = 0;
let multiSelectElemnets_emsFormBuilder = [];
let formNameEfb = ""
let files_emsFormBuilder = [];
let addons_emsFormBuilder =""
let recaptcha_emsFormBuilder = [];

/* The page is open as example.com and the site's address is www.example.com (or the other way round): the browser refuses
 * requests from one to the other, so the addresses the page asks follow the page. Any other host stays as it is. */
function efb_own_host_efb() {
  if (typeof location === 'undefined' || !location.host) return;
  const h = location.host, own = location.origin, twin = h.indexOf('www.') === 0 ? h.slice(4) : 'www.' + h;
  const w = window, v = w.efb_var || {}, a = w.ajax_object_efm || {};
  [v, v.images, a, a.images, w.efb_request_health, w.efb_access_var, w.efb_pay_vars, w.EFBHumanShield].forEach((o) => {
    if (o && typeof o === 'object') ['rest_url', 'restUrl', 'rest', 'ajax_url', 'utilsJs', 'zone_area', 'plugin_url'].concat(o === w.efb_request_health ? 'url' : []).forEach((k) => {
      const m = typeof o[k] === 'string' ? /^https?:\/\/([^/?#]+)(.*)$/.exec(o[k]) : null;
      if (m && m[1].toLowerCase() === twin) { try { o[k] = own + m[2]; } catch (e) { /* frozen */ } }
    });
  });
}
efb_own_host_efb();
document.addEventListener('DOMContentLoaded', efb_own_host_efb);
let poster_emsFormBuilder = '';
const fileSizeLimite_emsFormBuilder = 8300000;
let select_options_emsFormBuilder = [];
let form_type_emsFormBuilder = 'form';
let valueJson_ws = []
let motus_efb = {};
let g_timeout_efb = 100
let price_efb ="";
/* The id_ of the option a <select> is sitting on.
   Only data-op carries it in every renderer: the server prints data-id and
   data-op and no id at all, the builder prints all three, so reading .id
   alone came back empty on every live form - which is why a paySelect never
   matched its option row and its price never reached the total. */
selected_option_id_efb = (el) => {
  const op = el && el.options ? el.options[el.selectedIndex] : null;
  if (!op) return "";
  return op.id || (op.dataset ? (op.dataset.op || op.dataset.id || "") : "");
};
/* The data of a list's picked option; {} when nothing is picked (a province list emptied to load another country's). */
function efb_picked_efb(el) { return (el.options && el.options[el.selectedIndex] || {}).dataset || {}; }
var sendback_efb_state= []; // var: new-efb.js asks for it before this line when a plugin joins both files
let valj_efb_new = [];
let form_ID_emsFormBuilder = 0;
if (window.React || window.react) {
  reactJs_active_efb = true;
}
/* The forms' data (ajax_object_efm) is printed by WordPress as an inline script just before this file. A speed plugin
   can hold that inline script back while this file runs at once (Easy Form Builder excluded from "Delay JavaScript",
   inline scripts still delayed): then the data comes later, on the visitor's first tap. Everything that needs it
   waits for it (efb_wait_data_efb) instead of starting a form without its fields, steps and submit.
   A form drawn after the footer scripts brings the data once more, with every form of the page: it is read again. */
function efb_hydrate_forms_efb() {
  if (typeof ajax_object_efm !== 'object' || !ajax_object_efm) return !!efb_hydrate_forms_efb.done;
  if (efb_hydrate_forms_efb.done === ajax_object_efm) return true;
  // PERF-01: the page prints each form's JSON once, in ajax_value_forms; ajax_value '@vf' is the last of them.
  if (ajax_object_efm.ajax_value === '@vf' && Array.isArray(ajax_object_efm.ajax_value_forms) && ajax_object_efm.ajax_value_forms.length) {
    const last = ajax_object_efm.ajax_value_forms[ajax_object_efm.ajax_value_forms.length - 1].form_structer;
    ajax_object_efm.ajax_value = typeof last === 'string' ? last : JSON.stringify(last);
  }
  // new-efb.js parses the forms; loaded async by an optimiser it may come after this file: wait for it.
  if (typeof efbParseJson !== 'function') return false;
  if (efb_hydrate_forms_efb.list && valj_efb_new === efb_hydrate_forms_efb.list) valj_efb_new = [];
  efb_hydrate_forms_efb.done = ajax_object_efm;
  // Only when nothing has set the forms yet (the builder's preview sets its own).
  if (!(Array.isArray(valj_efb_new) && valj_efb_new.length) && ajax_object_efm.hasOwnProperty('ajax_value') && typeof ajax_object_efm.ajax_value == "string" && Array.isArray(ajax_object_efm.ajax_value_forms)) {
    g_timeout_efb = (ajax_object_efm.ajax_value.match(/id_/g) || []).length;
    g_timeout_efb = g_timeout_efb * calPLenEfb(g_timeout_efb);
    ajax_object_efm.ajax_value_forms.forEach(form => {
      if (typeof form.form_structer === 'string') form.form_structer = efbParseJson(form.form_structer);
      // Saved amounts/steps are strings; every position compare is numeric (A2, efbOrderOf in new-efb.js).
      if (typeof efbNormalizeOrderEfb === 'function') efbNormalizeOrderEfb(form.form_structer);
    });
    valj_efb_new = efb_hydrate_forms_efb.list = ajax_object_efm.ajax_value_forms;
  }
  efb_own_ids_efb();
  return true;
}
/* A second form with the same field ids is printed with ids of its own (Page_Data::own_ids: "e38f574a8" -> "ezq427q38f574a8").
 * Everything the page sends goes out with the stored ids, and what the server answers for that form names the ids of this page. */
const efb_own_efb = Object.create(null);
function efb_plain_ids_efb(s) {
  return typeof s === 'string' && s.indexOf('zq') > 0 ? s.replace(/([a-z0-9])zq(\d+)q([a-z0-9]{7,11})/gi, (all, a, fid, b) => efb_own_efb[fid] && efb_own_efb[fid][a + b] ? a + b : all) : s;
}
/** The rows or the answer text of a form, whichever page they were kept on, with the ids of this page. */
function efb_page_ids_efb(fid, v) {
  if (typeof v !== 'string') return v ? JSON.parse(efb_page_ids_efb(fid, JSON.stringify(v))) : v;
  const own = efb_own_efb[fid] || Object.create(null);
  return v.replace(/([a-z0-9])zq\d+q([a-z0-9]{7,11})/gi, '$1$2').replace(/[a-z0-9]{8,12}/gi, (id) => own[id] || id);
}
function efb_own_ids_efb() {
  if (!Array.isArray(valj_efb_new)) return;
  valj_efb_new.forEach((f) => (Array.isArray(f.form_structer) ? f.form_structer : []).forEach((r) => {
    const m = /^(.)zq(\d+)q(.+)$/.exec((r && r.id_) || '');
    if (m && Number(m[2]) === Number(f.id)) (efb_own_efb[m[2]] = efb_own_efb[m[2]] || Object.create(null))[m[1] + m[3]] = r.id_;
  }));
  if (!Object.keys(efb_own_efb).length || efb_own_ids_efb.on) return;
  efb_own_ids_efb.on = true;
  const body = (b) => {
    if (typeof FormData === 'function' && b instanceof FormData) Array.from(b.entries()).forEach(([k, v]) => { if (typeof v === 'string' && efb_plain_ids_efb(v) !== v) b.set(k, efb_plain_ids_efb(v)); });
    return efb_plain_ids_efb(b);
  };
  const go = window.fetch, send = XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.send = function (b) { return send.call(this, body(b)); };
  window.fetch = async function (url, opt) {
    const b = opt && opt.body, said = `${typeof url === 'string' ? url.replace(/%2F/gi, '/') : ''} ${typeof b === 'string' ? b : b && b.get ? 'form_id=' + (b.get('form_id') || b.get('fid')) : ''}`;
    const r = await go.call(this, efb_plain_ids_efb(url), b ? Object.assign({}, opt, { body: body(b) }) : opt);
    const fid = (/[a-z0-9]zq(\d+)q/i.exec(said) || /\b(?:form_id|fid)\\?["']?[:=]\\?["']?(\d+)/.exec(said) || [])[1];
    if (/Emsfb\/v1\//.test(said) && efb_own_efb[fid]) {
      const text = r.text.bind(r);
      r.text = async () => efb_page_ids_efb(fid, await text());
      r.json = async () => JSON.parse(await r.text());
    }
    return r;
  };
}
/* Resolves true once the data is there, at once when it already is (the usual case). Resolves false at once when the
   page has no form of ours (nothing to wait for), or if the data never comes (30 minutes). */
function efb_wait_data_efb() {
  if (efb_hydrate_forms_efb()) return Promise.resolve(true);
  if (!document.querySelector('.body_efb, #body_tracker_emsFormBuilder')) return Promise.resolve(false);
  if (!efb_wait_data_efb.p) {
    efb_wait_data_efb.p = new Promise((resolve) => {
      const t0 = Date.now();
      (function poll() {
        if (efb_hydrate_forms_efb()) return resolve(true);
        const waited = Date.now() - t0;
        if (waited > 1800000) return resolve(false);
        setTimeout(poll, waited < 120000 ? 150 : 1000);
      })();
    });
  }
  return efb_wait_data_efb.p;
}
efb_hydrate_forms_efb();
g_timeout_efb = typeof ajax_object_efm == "object" && typeof ajax_object_efm.ajax_value == "string" ? g_timeout_efb : 1100;
function fun_render_view_efb(val, check) {
  var url = new URL(window.location);
  history.replaceState("EFBstep-1",null,url);
  exportView_emsFormBuilder = [];
  valueJson_ws = efbParseJson(val);
  valj_efb = valueJson_ws;
  state_efb = "run";
}

function deepFreeze_efb_pub(obj) {
  if (typeof obj !== "object" || obj === null) return obj;
  Object.keys(obj).forEach((key) => {
      if (typeof obj[key] === "object" && obj[key] !== null) {
          deepFreeze_efb_pub(obj[key]);
      }
  });
  return Object.freeze(obj);
}

function check_body_efb_timer (){
  g_timeout_efb -=10;
  if((document.getElementById('body_efb')==null && document.getElementById('body_tracker_emsFormBuilder')==null) && g_timeout_efb>10){
    setTimeout(() => {
      check_body_efb_timer();
    }, 800);
  }else{

    fun_efb_run();
  }
}
  function fun_efb_run() {
    if (window.efb_initialized) return;

    if (typeof window.jQuery != "function" || typeof jQuery != "function") {
      /* An optimiser may defer or delay jQuery while this file runs at once
         (or a theme loads it late). Wait for it; warn only if it never comes. */
      fun_efb_run.tries = (fun_efb_run.tries || 0) + 1;
      /* A speed plugin that delays JavaScript until the visitor's first tap (Hummingbird, WP Rocket, LiteSpeed,
         Flying Scripts...) keeps jQuery's <script> tag on the page with a type that does not run. While it is
         there, jQuery is coming: keep the form and wait (up to 30 minutes) instead of the warning after 10 s. */
      const heldBack = fun_efb_run.tries > 50 && fun_efb_run.tries <= 1800 + 50 && (() => {
        const scripts = document.getElementsByTagName ? document.getElementsByTagName('script') : [];
        for (const sc of scripts) {
          const t = String(sc.type || '').toLowerCase();
          if (!t || t === 'text/javascript' || t === 'application/javascript' || t === 'module') continue;
          // jQuery's own tag only (WordPress prints it as jquery-core-js), not another script with jquery in its path.
          if (/^jquery(-core)?-js$/i.test(sc.id || '')) return true;
          for (const at of sc.attributes || []) if (/\/jquery(\.min)?\.js(\?|#|$)/i.test(String(at.value))) return true;
        }
        return false;
      })();
      if (fun_efb_run.tries <= 50 || heldBack) {
        clearTimeout(fun_efb_run.timer);
        fun_efb_run.timer = setTimeout(fun_efb_run, fun_efb_run.tries <= 50 ? 200 : 1000);
        return;
      }
      window.efb_initialized = true;
      const txt = typeof ajax_object_efm === 'object' && ajax_object_efm && ajax_object_efm.text ? ajax_object_efm.text : {};
      let msg = `<div class="efb alert alert-warning alert-dismissible fade show " role="alert" id="alarm_emsFormBuilder">
        <strong>${txt.alert || ''}</strong> ${txt.jqinl || 'jQuery is not loaded.'}
      </div>`;
      document.querySelectorAll('.body_efb').forEach(el => { el.innerHTML = msg; });
      if(document.getElementById('body_tracker_emsFormBuilder')) document.getElementById('body_tracker_emsFormBuilder').innerHTML = msg;
      return;
    }

    // The forms' data held back by a speed plugin: start when it comes (see efb_wait_data_efb).
    if (typeof efb_hydrate_forms_efb === 'function' && !efb_hydrate_forms_efb() && document.querySelector('.body_efb, #body_tracker_emsFormBuilder')) {
      if (!fun_efb_run.waiting) { fun_efb_run.waiting = true; efb_wait_data_efb().then((ok) => { fun_efb_run.waiting = false; if (ok) fun_efb_run(); }); }
      return;
    }

    window.efb_initialized = true;

    g_timeout_efb = 100;

    const docBodyEfb = document.querySelector('.body_efb');

    jQuery(() => {
      if (typeof ajax_object_efm === 'undefined' || !ajax_object_efm.ajax_value) return;

      if (!docBodyEfb && !document.getElementById('body_tracker_emsFormBuilder')) {
        check_body_efb_timer();
      }

      poster_emsFormBuilder = deepFreeze_efb_pub(ajax_object_efm.poster);
      ajax_object_efm.text = deepFreeze_efb_pub(ajax_object_efm.text);
      lan_name_emsFormBuilder = ajax_object_efm.language.slice(0, 2);
      pro_efb = ajax_object_efm.pro == '1' ? true : false;
      page_state_efb = "public";

      setting_emsFormBuilder=typeof ajax_object_efm.form_settingJSON=='string' ? efbParseJson(ajax_object_efm.form_setting) : ajax_object_efm.form_settingJSON;
      efb_var = ajax_object_efm;
      efb_var.text = deepFreeze_efb_pub(efb_var.text);

      /* The "Cache Plugin Detected" and "Security Plugin Detected" entries that
         used to be logged here on every page view are gone: they alarmed site
         owners about plugins that were working fine (EFB already keeps its form
         pages out of page caches). A failed submit now explains its own cause
         in the admin panel (efb_report_submit_ajax_error_efb). */


      if (ajax_object_efm.state != 'tracker') {
        const ajax_value = typeof (ajax_object_efm.ajax_value) == "string" ? efbParseJson(ajax_object_efm.ajax_value) : ajax_object_efm.ajax_value;
        if (ajax_object_efm.form_setting && ajax_object_efm.form_setting.length > 0 && ajax_object_efm.form_setting !== ajax_object_efm.text.settingsNfound) {
          form_type_emsFormBuilder = ajax_object_efm.type;
          const vs = setting_emsFormBuilder;
          addons_emsFormBuilder = vs.addons;

          if (ajax_object_efm.type !== "userIsLogin") {
            if (Number(ajax_value[0]?.captcha) === 1) {
              if (vs.siteKey.length < 3) {
                document.getElementById('body_efb').innerHTML = alarm_emsFormBuilder(ajax_object_efm.text.formIsNotShown);
                return;
              }
              if(sitekye_emsFormBuilder==2)alert(c_r_efb);
              sitekye_emsFormBuilder = vs.siteKey;
            } else {
              sitekye_emsFormBuilder = "";
            }
          }
        }
      }

      if (!ajax_object_efm.hasOwnProperty('ajax_value_forms')) {
        if (ajax_object_efm.state !== 'settingError') {
          switch (ajax_object_efm.state) {
            case 'form':
              fun_render_view_efb(ajax_object_efm.ajax_value, 1);
              break;
            case 'tracker':
              fun_tracking_show_emsFormBuilder();
              break;
            case 'userIsLogin':
              document.getElementById('body_efb').innerHTML = show_user_profile_emsFormBuilder(ajax_object_efm.ajax_value);
              break;
            default:
              fun_show_alert_setting_emsFormBuilder();
          }
        } else {
          fun_show_alert_setting_emsFormBuilder();
        }
      }
    });

    (function () {
      var exportObj = {
        init: function (element, data, selectCb, options) {
          createMultiselect(element, data, selectCb, options);
        }
      };
      motus_efb.ElementMultiselect = exportObj;
    })();
  }

setTimeout( fun_efb_run, g_timeout_efb)

/* Back/Forward: the browser refills typed answers without firing change, so
 * the step check saw them as empty ("This field is required") and retyping
 * the same text changed nothing. Record what it restored, only on a page
 * reached through history so default values keep their usual handling.
 * Ticks, marks and the phone number too: what is shown is known. */
window.addEventListener('pageshow', function (e) {
  if (!e.persisted && !efb_came_back_efb()) return;
  setTimeout(efb_read_shown_efb, 600);
});

async function createStepsOfPublic() {
 // Not localized on a page that shows only the members-only lock card: no form to set up.
 if (typeof ajax_object_efm === 'undefined') return;
 // F06: advanced date fields that arrived after the picker's first pass (a gate swap, a popup).
 if (window.EFBCalendar && typeof EFBCalendar.mount === 'function') { EFBCalendar.mount(); setTimeout(efb_advdate_sync_efb, 0); }
 state_efb = "run";
 efb_var = ajax_object_efm;
 setting_emsFormBuilder = typeof ajax_object_efm.form_setting == "string" ? efbParseJson(ajax_object_efm.form_setting) : ajax_object_efm.form_setting;
  // F09: the copies of the repeater rows the server drew go into the form's structure before the fields are set up.
  if (window.EFBRepeater) { try { window.EFBRepeater.init(); } catch (e) { /* the rest of the form still works */ } }
  efb_init_fields_in_efb(document);
  // F05: shuffled order (kept for the session), Other, Select all, the maximum lock, capacities, ranking (choices-efb.js).
  if (window.EfbChoices) { try { window.EfbChoices.initAll(); efb_choices_stock_efb(); } catch (e) { /* the form works without it; the server checks again */ } }
  if (window.EFBRepeater) { try { window.EFBRepeater.ready(); } catch (e) { /* idem */ } }
  // F17 (needs_states): a fixed country's province list the form does not hold is loaded now (EFBNameAddr.fixedStates()).
  if (window.EFBNameAddr && typeof window.EFBNameAddr.fixedStates === 'function') { try { window.EFBNameAddr.fixedStates(document); } catch (e) { /* the box stays a list */ } }
  // F10-B: the fields after each section heading go into its region (collapsible; without JS they stay open).
  if (window.EFBLayout) { try { window.EFBLayout.mountSections(document); } catch (e) { /* the fields stay where they are */ } }
  // F16-E: Next / Previous / Send say they are off (aria-disabled) whenever the "disabled" look is on, whoever sets it.
  if (typeof MutationObserver !== 'undefined') document.querySelectorAll('.body_efb').forEach((b) => b.querySelectorAll('#next_efb, #btn_send_efb, #prev_efb').forEach((n) => {
    if (n.dataset.efbAd) return;
    n.dataset.efbAd = '1';
    // F16 phase 2: a <button> stays focusable when off (aria-disabled, not the disabled attribute, so the focus is not
    // lost and the title still says why); one that gets the disabled attribute from other code shows the same look.
    const sync = () => {
      if (n.disabled === true && !n.classList.contains('disabled')) { n.dataset.efbAdAttr = '1'; n.classList.add('disabled'); }
      else if (n.disabled !== true && n.dataset.efbAdAttr === '1') { delete n.dataset.efbAdAttr; n.classList.remove('disabled'); }
      const off = n.classList.contains('disabled') || n.disabled === true || n.classList.contains('efb-vrf-wait'); // efb-vrf-wait: a code being checked (verify-efb.js)
      if (off) n.setAttribute('aria-disabled', 'true'); else n.removeAttribute('aria-disabled');
    };
    sync();
    new MutationObserver(sync).observe(n, { attributes: true, attributeFilter: ['class', 'disabled'] });
  }));
  // F16-G: "leave this page?" while a form with warn_unsaved holds what the visitor typed.
  if (window.EFBInline) document.querySelectorAll('.body_efb[data-formid]').forEach((b) => { if (efb_on_efb((efb_rows_efb(b.dataset.formid)[0] || {}).warn_unsaved) && !efb_unsaved_off_efb(b.dataset.formid)) EFBInline.watch(b); });
  // F10-D: a first step left without a field for this viewer.
  if (document.querySelector('fieldset[data-vis-empty="1"]')) setTimeout(efb_vis_skip_start_efb, 0);

}
/**
 * F09-D: the set-up of the fields under one root (the page at load, or a repeater row added later): change
 * listeners, masks, counters, number boxes, date pickers, phone inputs, uploads, e-signatures, switches and
 * multiselects. A field is set up once (data-efb-init), so calling it again on the same root adds nothing.
 * The fields inside a repeater row <template> are inert text, so the page's first call never sees them.
 */
function efb_init_fields_in_efb(root) {
  root = root || document;
  // F10-C: rich text boxes first (the textarea stays the value; its own set-up below runs as before).
  if (window.EFBRich) { try { window.EFBRich.mountIn(root); } catch (e) { /* the plain textarea is used */ } }
  // F10-E: e-signatures that may be typed (the canvas set-up of fun_event_esign_efb() stays as it is).
  if (window.EFBSign) { try { window.EFBSign.mountIn(root); } catch (e) { /* drawing still works */ } }
  for (let el of root.querySelectorAll(`.emsFormBuilder_v`)) {
    let form_id = el.dataset.formid  || 0;
    if (el.tagName == "OPTION" || el.tagName=='P' || el.tagName=='A' || ( el.tagName=='INPUT' && el.type=='hidden')) continue;
    if (el.dataset.efbInit === '1') continue;
    el.dataset.efbInit = '1';
    let price = '';
    let el_type =''
    const valj_efb_ =get_structure_by_form_id_efb(form_id);
    valj_efb = valj_efb_;
    form_ID_emsFormBuilder = parseInt(form_id);
    const id = el.dataset.vid ?? '';
    const classes = el.classList;
    let handler_state=true;
    const form_type = valj_efb_[0].hasOwnProperty('type') ? valj_efb_[0].type : 'form';
    let o =[{ id_: id, name: el.name, id_ob: el.id, amount: 0, type: el.type, value: el.value, session: sessionPub_emsFormBuilder, form_id: form_id }];
    if ('type' in el) {
      if( ( el.type=="checkbox" || el.type=="radio" ) && valj_efb_[0].type == "payment" && classes.contains('payefb')){
        let indx = valj_efb.findIndex(x => x.id_ === id);
        const row = valj_efb[indx];
        const parent_id= row.hasOwnProperty('parent_id') ? row.parent_id : -1;
        if(parent_id!=-1){
          let indx_parent = valj_efb.findIndex(x => x.id_ === parent_id);
          const row_parent = valj_efb[indx_parent];
          if (row.value.length > 0 || el.checked == true) {
            price = row_parent.hasOwnProperty('price') ? row_parent.price : 0;

          }
        }
        // A priced choice the owner ticked beforehand is an answer like any other default: in the total and in the order.
        if (el.checked) handle_change_event_efb_v4(el, form_id);
        else fun_total_pay_efb(form_id)
      }else if (el.type != "submit") {
        switch (el.type) {
          case 'date':
            if (!el.closest('.d-none')) break; // a shown one is read at Next / Send
          case "text":
          case 'email':
          case 'number':
          case 'tel':
          case 'password':
          case 'textarea':
          case 'image':
          case 'url':
          case 'range':
          case 'color':
            if ((classes.contains("pdpF2") || classes.contains("hijri-picker")) && el.value
              && efb_typed_date_efb(el.value, classes.contains("pdpF2") ? 'jalali' : 'hijri') === null) {
              // A default the picker cannot read (free text): start empty rather
              // than store text the visitor never sees, or flag it before any input.
              el.value = '';
            }
            // F01: bind the mask first, so a default value is formatted before it is checked.
            const mask_bound_efb = (el.type === 'text' || el.type === 'tel') ? efb_bind_mask_efb(el, form_id) : false;
            // F03: the live counter of a field with one (nothing on other fields).
            if (el.type === 'text' || el.type === 'textarea') efb_rules_bind_counter_efb(el, form_id);
            // F04: a number box with the F04 keys formats while typing (local digits, separators, caret kept).
            if (el.type === 'text' && el.dataset && el.dataset.num === '1' && window.EFBCalc) window.EFBCalc.bindNumber(el, window.EFBCalc.cfgOf(el) || {});
            let init_change_efb = null;
            if(el.value && el.value.length>0){
              if(el.type!="range" && el.type!="color"){
                init_change_efb = handle_change_event_efb_v4(el,form_id);
              }else{
                let indx = valj_efb.findIndex(x => x.id_ === id);
               if( indx==-1 ){
                  break;
                }else if(!valj_efb[indx].hasOwnProperty('value') || String(valj_efb[indx].value).trim()==="" || el.dataset.efbUntouched){
                  // The middle nobody chose is no answer. Of a required slider it is: the number that is shown and sent counts
                  // in the amount, the summary and the rules from the start, not only after Send.
                  if (el.type === 'range' && indx > 0 && valj_efb[indx].required == true && !el.disabled && get_row_sendback_by_id_efb_v4(id, form_id) === -1) efb_slider_take_efb(el, form_id);
                  break;
                }
                handle_change_event_efb_v4(el,form_id);
              }
            }
            if (classes.contains("pdpF2")) {
              call_fun_jalali_datepicker_efb_v4();
              efb_calendar_in_dialog_efb(el);
            }else if (classes.contains("hijri-picker")) {
              call_fun_hijri_datapicker_efb_v4();
              // Also when the date is cleared (arg.date false): the store drops
              // the old row, which otherwise was still submitted.
              (efb_picker_jq_efb('hijriDatePicker') || jQuery)(el).on('dp.change', function () {
                handle_change_event_efb_v4(el,form_id);
              });
              // The picker may rewrite or clear the default it was given before
              // dp.change was bound: keep the stored row equal to the field.
              // After the default's own change handler has stored it: that one
              // is async, so a check made right away found no row yet.
              const hijri_id_efb = id, hijri_el_efb = el, hijri_form_efb = form_id;
              Promise.resolve(init_change_efb).catch(() => {}).then(() => {
                const hijri_row = get_row_sendback_by_id_efb_v4(hijri_id_efb, hijri_form_efb);
                if (hijri_row != -1 && sendBack_emsFormBuilder_pub[hijri_row].value !== hijri_el_efb.value) {
                  if (hijri_el_efb.value === '') {
                    sendBack_emsFormBuilder_pub.splice(hijri_row, 1);
                    try { localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub)); } catch (e) {}
                    updateStepButtonState_efb(hijri_form_efb);
                  } else {
                    handle_change_event_efb_v4(hijri_el_efb, hijri_form_efb);
                  }
                }
              });
            }else if (classes.contains("intlPhone") && classes.contains("d-none")==false) {
              const indx = valj_efb_.findIndex(x => x.id_ === id);
              valj_efb=valj_efb_;
              load_intlTelInput_efb(id,indx);

            }
            // Not on a masked field: two rewrites on 'input' fight over the caret, and the keydown filter
            // breaks IMEs and Android keyboards (keyCode 229).
            if(el.type === 'tel' && !mask_bound_efb && !classes.contains('intlPhone')) {
              el.setAttribute('inputmode', 'tel');
              el.addEventListener('input', function() {
                var cursorPos = this.selectionStart;
                var oldLen = this.value.length;
                var cleaned = efb_ascii_digits_efb(this.value).replace(/[^0-9+\-\s().]/g, '');
                var firstPlus = cleaned.indexOf('+');
                if (firstPlus > 0) { cleaned = cleaned.replace(/\+/g, ''); }
                else if (firstPlus === 0) { cleaned = '+' + cleaned.slice(1).replace(/\+/g, ''); }
                if (cleaned !== this.value) {
                  this.value = cleaned;
                  var newLen = this.value.length;
                  this.setSelectionRange(cursorPos - (oldLen - newLen), cursorPos - (oldLen - newLen));
                }
              });
              el.addEventListener('paste', function(e) {
                e.preventDefault();
                var paste = (e.clipboardData || window.clipboardData).getData('text') || '';
                var cleaned = efb_ascii_digits_efb(paste).replace(/[^0-9+\-\s().]/g, '');
                var firstPlus = cleaned.indexOf('+');
                if (firstPlus > 0) { cleaned = cleaned.replace(/\+/g, ''); }
                else if (firstPlus === 0) { cleaned = '+' + cleaned.slice(1).replace(/\+/g, ''); }
                var start = this.selectionStart;
                var end = this.selectionEnd;
                var before = this.value.substring(0, start);
                var after = this.value.substring(end);
                this.value = before + cleaned + after;
                var newPos = start + cleaned.length;
                this.setSelectionRange(newPos, newPos);
                handle_change_event_efb_v4(this, this.dataset.formid || 0);
              });
              el.addEventListener('keydown', function(e) {
                if (e.ctrlKey || e.metaKey || e.altKey) return;
                if (e.key && e.key.length === 1) {
                  if (!/[0-9+\-\s().\u06F0-\u06F9\u0660-\u0669]/.test(e.key)) { e.preventDefault(); }
                  if (e.key === '+' && (this.selectionStart !== 0 || this.value.indexOf('+') !== -1)) { e.preventDefault(); }
                }
              });
            }
          break;
          case "file":
            const ob = valj_efb_.find(x => x.id_ === id);
            if(typeof(ob)=="undefined" || ob==null) break;
            /* F07: a field of several files (data-max-files > 1) is run by upload-efb.js: its own
               queue and list, one answer row per file, no placeholder row. */
            if (typeof window.EFBUpload !== 'undefined' && window.EFBUpload.bind(id, form_id)) { handler_state = false; break; }
            if(((ob.hasOwnProperty("disabled") && ob.disabled!=true ) || ob.hasOwnProperty("disabled")==false )&&
            ((ob.hasOwnProperty('hidden') && ob.hidden==true) || ob.hasOwnProperty('hidden')==false))

            files_emsFormBuilder.push({ id_: ob.id_, value: "@file@", state: 0, url: "", type: "file",state:0, name: ob.name, session: sessionPub_emsFormBuilder, form_id: form_id });

            if (el.classList.contains('dadfile')){
              const indx = valj_efb_.findIndex(x => x.id_ === id);
              set_dadfile_fun_efb(id,indx,form_id)
              handler_state=false;
            }
          break;
          case "hidden":
            el_type = el.dataset.type ?? '';
            if(el_type=='esign'){
              const ob = valj_efb_.find(x => x.id_ === id);
              if(typeof(ob)=="undefined" || ob==null) break;
              const disabled = ob.hasOwnProperty("disabled") && ob.disabled==true ? true : false;
              fun_event_esign_efb(id,form_id,disabled,ob);
            }

            break;
          case 'checkbox':
          case 'radio':
            document.getElementById(el.id).addEventListener("change", (e) => {
                if(el.dataset.tag && el.dataset.tag.includes("chl")!=false){
                }else if(classes.contains('payefb') && valj_efb_[0].type == "form"){
                }
              })
              if(el.hasOwnProperty('checked') || el.checked==true){
                handle_change_event_efb_v4(el,form_id);
              }
          break;
          case 'select-one':
            const selected_option_tag = el.querySelector('option:checked');
            if (selected_option_tag && selected_option_tag.id !== 'efbNotingSelected') {
              handle_change_event_efb_v4(el,form_id);
            }

          break;

          }
      }else if (el.type == "submit") {
        el.addEventListener("click", (e) => {
          const id_ = el.dataset.vid
          const form_id = el.dataset.formid || -1;
          const ob = valueJson_ws.find(x => x.id_ === id_);
          let o = [{ id_: id_, name: ob.name, id_ob: el.id, amount: ob.amount, type: el.type, value: el.value, session: sessionPub_emsFormBuilder, form_id: form_id }];
          if (valj_efb_[0].type == "payment" && classes.contains('payefb')) {
            let q = valueJson_ws.find(x => x.id_ === el.id);
            const p = price_efb.length > 0 ? { price: price } : { price: q.price }
            Object.assign(o[0], p)
            fun_sendBack_emsFormBuilder(o[0]);
            fun_total_pay_efb(form_id)
          } else {
            fun_sendBack_emsFormBuilder(o[0]);
          }
        });
      }
    }else if (el.classList.contains('maps-efb')){

        const c = valj_efb_.find(x => x.id_ === id);
        const parents = el.parentNode
        if(!c.hasOwnProperty('formid'))Object.assign(c , {'formid':parents.dataset.formid})
    }else if(form_type=="payment"){
      const getway = valj_efb_[0].hasOwnProperty('getway') ? valj_efb_[0].getway : '';
      if (getway == "stripe") { if (typeof post_api_stripe_apay_efb =="function") post_api_stripe_apay_efb(form_id); else efb_stripe_late_efb(form_id); }
    }
    if(handler_state){
      el.addEventListener("change", async(e) => {
        await handle_change_event_efb_v4(el,form_id);
        efb_vt_after_efb(el, form_id);
      });
      efb_vt_bind_efb(el, form_id);
    }

  }

  for (let switchEl of root.querySelectorAll('.btn-toggle[onclick*="fun_switch_efb"]')) {
    if (switchEl.dataset.efbInit === '1') continue;
    switchEl.dataset.efbInit = '1';
    const sw_form_id = switchEl.dataset.formid || 0;
    const sw_vid = switchEl.dataset.vid;
    if (!sw_vid) continue;
    try {
      const sw_valj = get_structure_by_form_id_efb(sw_form_id);
      const sw_v = sw_valj.find(x => x.id_ == sw_vid);
      if (!sw_v || sw_v.value == undefined || sw_v.value == null || sw_v.value == "") continue;
      const sw_value = switchEl.classList.contains('active') ? "1" : "0";
      const sw_ob = { id_: sw_v.id_, name: sw_v.name, amount: sw_v.amount, type: sw_v.type, value: sw_value, session: sessionPub_emsFormBuilder, form_id: sw_form_id };
      fun_sendBack_emsFormBuilder(sw_ob);
    } catch(e) {  }
  }

  for (let msEl of root.querySelectorAll('.efb.efblist.inplist[data-vid][data-select]')) {
    if (msEl.dataset.efbInit === '1') continue;
    msEl.dataset.efbInit = '1';
    try {
      const ms_vid = msEl.dataset.vid;
      const ms_select = msEl.dataset.select;
      if (!ms_vid || !ms_select || ms_select.trim().length === 0) continue;
      if (get_row_sendback_by_id_efb_v4(ms_vid, 0) !== -1) continue;
      const ms_form_id_el = msEl.closest('[data-formid]');
      const ms_fid = ms_form_id_el ? ms_form_id_el.dataset.formid : (typeof form_ID_emsFormBuilder !== 'undefined' ? form_ID_emsFormBuilder : 0);
      const ms_valj = (typeof get_structure_by_form_id_efb === 'function' && ms_fid) ? get_structure_by_form_id_efb(ms_fid) : valj_efb;
      const ms_ob_def = ms_valj.find(x => x.id_ === ms_vid);
      if (!ms_ob_def) continue;
      const ms_v = typeof ms_value_efb === 'function' ? ms_value_efb(msEl).trim() : msEl.innerHTML.trim().replaceAll(',', '@efb!');
      if (!ms_v || ms_v.trim() === efb_var.text.selectOption.trim()) continue;
      const ms_push = { id_: ms_vid, name: ms_ob_def.name, amount: ms_ob_def.amount, type: ms_ob_def.type, value: ms_v, session: sessionPub_emsFormBuilder, form_id: ms_fid };
      if (ms_valj[0].type === 'payment' && msEl.classList.contains('payefb')) { // the default counts in the total, as a choice made by hand
        const want = ms_select.split('@efb!').map((x) => x.trim()), picked = ms_valj.filter((x) => x.type === 'option' && x.parent === ms_vid && want.includes(String(x.id_)));
        ms_push.price = picked.reduce((s, x) => s + (parseFloat(x.price) || 0), 0);
        ms_push.ids = picked.map((x) => x.id_).join(',');
      }
      fun_sendBack_emsFormBuilder(ms_push);
      if (ms_push.price) fun_total_pay_efb(ms_fid);
    } catch(e) {  }
  }
}
/* F05: a form with capacities asks forms/session/prepare for the places left now (a cached page has older numbers). */
function efb_choices_stock_efb() {
  if (!window.EfbChoices || !window.EFBRuntime || typeof valj_efb_new === 'undefined' || !Array.isArray(valj_efb_new)) return;
  valj_efb_new.forEach((f) => {
    const rows = f && f.form_structer;
    if (!Array.isArray(rows) || !rows[0]) return;
    const booking = rows[0].booking == 1 || rows[0].booking === true;
    if (!booking && !rows.some((r) => r && (r.inv_on === '1' || r.inv_on === 1))) return;
    window.EFBRuntime.prepare(Number(f.id)).then((v) => { if (v && v.stock) window.EfbChoices.applyStock(String(f.id), v.stock); }).catch(() => {});
  });
}
async function fun_sendBack_emsFormBuilder(ob) {
  if(typeof ob=='string' || ob.hasOwnProperty('value')==false ){
    return;
  }
  normalize_sendback_row_form_id_efb(ob, form_ID_emsFormBuilder || -1);
  const form_id = ob.form_id || -1;
  // The sentence at a Matrix goes on to the next row without an answer (below); at every other field it goes away.
  const mxMsg = ob.type === 'r_matrix' ? efb_get_by_id_in_form_efb(form_id, `${ob.id_}_-message`) : null, mxTold = !!(mxMsg && mxMsg.style.display === 'block');
  if (!mxTold) remove_ttmsg_efb(ob.id_)
  if(ob.hasOwnProperty('value') && typeof(ob.value)!='number' && typeof(ob.value)!='object' && typeof(ob.value)!='string') {ob.value=fun_text_forbiden_convert_efb(ob.value);
  }else if(ob.hasOwnProperty('value') && ( typeof(ob.value)=='object') &&  ob.type=="maps" ){
    ob.value=ob.value;
  }
  if (sendBack_emsFormBuilder_pub.length>0) {
    let indx = get_row_sendback_by_id_efb_v4(ob.id_,form_id);
    if (indx != -1 && ob.type != "switch" && (sendBack_emsFormBuilder_pub[indx].type == "checkbox" || sendBack_emsFormBuilder_pub[indx].type == "payCheckbox" || sendBack_emsFormBuilder_pub[indx].type == "multiselect" || sendBack_emsFormBuilder_pub[indx].type == "payMultiselect" || sendBack_emsFormBuilder_pub[indx].type == "chlCheckBox")) {
      /* One row per choice, found by the choice (id_ob), not by its text: "Other" typed letter by letter left a row for each
         letter, and the second of two choices with the same text took the first one's row away. A choice is taken back in
         handle_change_event_efb_v4(). */
      const choice_efb = /checkbox/i.test(sendBack_emsFormBuilder_pub[indx].type) && ob.id_ob;
      indx = sendBack_emsFormBuilder_pub.findIndex(x => x && x.id_ === ob.id_ && (choice_efb ? x.id_ob === ob.id_ob : x.value == ob.value) && Number(x.hasOwnProperty('form_id') ? x.form_id : form_id) === Number(form_id));
      if (indx == -1) sendBack_emsFormBuilder_pub.push(ob);
      else if (choice_efb) sendBack_emsFormBuilder_pub[indx] = Object.assign({}, sendBack_emsFormBuilder_pub[indx], ob);
      else sendBack_emsFormBuilder_pub.splice(indx, 1);
    }
    else if(indx != -1 && ob.value == "@file@" ){
      /* F07: a field of several files keeps one row per stored file (id_ob = the stored name);
         a field of one file replaces its row, as before. */
      if (typeof window.EFBUpload !== 'undefined' && ob.id_ob && window.EFBUpload.isMulti(ob.id_, form_id)) {
        const same = sendBack_emsFormBuilder_pub.findIndex(x => x && x.id_ === ob.id_ && x.id_ob === ob.id_ob && Number(x.form_id || form_id) === Number(form_id));
        same == -1 ? sendBack_emsFormBuilder_pub.push(ob) : sendBack_emsFormBuilder_pub[same] = ob;
      } else {
        sendBack_emsFormBuilder_pub[indx]=ob;
      }
    }else if(ob.type == "r_matrix"){
      indx = sendBack_emsFormBuilder_pub.findIndex((x) => x && x.id_ob === ob.id_ob && efb_row_belongs_to_form_efb(x, form_id));
      indx == -1 ? sendBack_emsFormBuilder_pub.push(ob) : sendBack_emsFormBuilder_pub[indx]=ob;
    }else if(indx != -1 && ob.type == "mobile" ){
      /* A changed number replaces the stored one. The value used to be computed and dropped, so the
         first valid number typed was the one sent even after the visitor corrected it (and an F02
         code verified for the corrected number could never match). */
      ob.value= ob.value.replace(/^(\+\d+)\1/, '$1');
      sendBack_emsFormBuilder_pub[indx].value = ob.value;
    } else {
      if (indx == -1) {
        sendBack_emsFormBuilder_pub.push(ob)
      } else {
        if (typeof ob.price != "string") {
          sendBack_emsFormBuilder_pub[indx].value = ob.value;
          /* Always sync id_ob so radio/yesNo/imgRadio changes are reflected correctly */
          if (ob.id_ob && sendBack_emsFormBuilder_pub[indx].id_ob !== ob.id_ob) { delete sendBack_emsFormBuilder_pub[indx].qty; sendBack_emsFormBuilder_pub[indx].id_ob = ob.id_ob; }
        } else {
          sendBack_emsFormBuilder_pub[indx].value = ob.value;
          sendBack_emsFormBuilder_pub[indx].price = ob.price;
          sendBack_emsFormBuilder_pub[indx].id_ob = ob.id_ob;
        }
      }
    }
  } else {
    sendBack_emsFormBuilder_pub.push(ob);
  }
  if (mxTold) { efb_clear_toasts_efb(); if (!efb_matrix_tell_efb(ob.id_, form_id, mxMsg)) hide_msg_efb(mxMsg); }
  if (Number(form_id) > 0 && typeof updateStepButtonState_efb === 'function') {
    // Some controls (like switch/multiselect callbacks) store values without passing through handle_change_event_efb_v4.
    // Re-evaluate submit button state after every successful store to remove order-dependent behavior.
    setTimeout(function() {
      updateStepButtonState_efb(Number(form_id));
    }, 0);
  }
  /* Queueing the value is the required operation; persistence is only a
     convenience and may be unavailable in private/restricted browsers. */
  try {
    localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub));
    localStorage.setItem('formId', efb_var.id)
  } catch (e) {}
  // F08: pieces of labels / options and hidden values that read this answer ({field:id}).
  if (window.EFBSmart && ob.type !== 'hiddenField') { try { window.EFBSmart.refresh(Number(form_id), ob.id_); } catch (e) {} }
  // F04: the form's calc fields again (debounced; a calc result itself does not start another round).
  if (window.EFBCalc && window.EFBCalc.page && ob.type !== 'calc') { try { window.EFBCalc.page.schedule(Number(form_id)); } catch (e) {} }
  // The rules that read this answer: a switch, stars, a scale, a multiple select, a signature or a calculation changes no box.
  if (Number(form_id) > 0 && typeof efb_logic_after_store_efb === 'function') efb_logic_after_store_efb(Number(form_id), ob.type);
  // F09: a field that gives a repeater group its number of rows.
  if (window.EFBRepeater && ob.type !== 'repeater') { try { window.EFBRepeater.onAnswer(Number(form_id), ob); } catch (e) {} }
}

/** Conditional Logic again after an answer was stored. A calculation that a rule feeds and reads would go round for ever: ten rounds at most, till the visitor answers something. */
function efb_logic_after_store_efb(form_id, type) {
  const L = window.EFBConditionalLogic, seen = efb_logic_after_store_efb.rounds = efb_logic_after_store_efb.rounds || {};
  if (!L || typeof L.evaluateDebounced !== 'function') return;
  seen[form_id] = type === 'calc' ? (seen[form_id] || 0) + 1 : 0;
  if (seen[form_id] > 10) return;
  try { const rows = get_structure_by_form_id_efb(form_id); if (rows && L.hasActiveRules(rows)) L.evaluateDebounced(form_id, 20); } catch (e) { /* the answer is stored */ }
}

function yesNoGetEFB(v, id, idl, form_id=0) {
  if (typeof sendBack_emsFormBuilder_pub === 'undefined') return;

  var clickedBtn = null;
  if (Number(form_id) > 0 && typeof efb_get_by_id_in_form_efb === 'function') {
    clickedBtn = efb_get_by_id_in_form_efb(form_id, idl);
  }
  if (!clickedBtn && typeof event !== 'undefined' && event && event.currentTarget && event.currentTarget.id === idl) {
    clickedBtn = event.currentTarget;
  }
  if (!clickedBtn) clickedBtn = document.getElementById(idl);

  if (!(Number(form_id) > 0) && clickedBtn && typeof efb_form_id_from_dom_node_efb === 'function') {
    form_id = efb_form_id_from_dom_node_efb(clickedBtn);
  }
  if (!(Number(form_id) > 0) && typeof efb_unique_dom_form_id_for_id_efb === 'function') {
    form_id = efb_unique_dom_form_id_for_id_efb(idl);
  }
  form_id = Number(form_id) > 0 ? Number(form_id) : 0;

  const getLocalEl = (targetId)=>{
    if (Number(form_id) > 0 && typeof efb_get_by_id_in_form_efb === 'function') {
      return efb_get_by_id_in_form_efb(form_id, targetId);
    }
    return document.getElementById(targetId);
  }

  const otherId = idl.slice(-4) === '_b_2' ? `${id}_b_1` : `${id}_b_2`;
  const otherBtn = getLocalEl(otherId);
  if (otherBtn) otherBtn.classList.remove('btn-set');
  if (clickedBtn && !clickedBtn.classList.contains('btn-set')) clickedBtn.classList.add('btn-set');

  const inputId = idl.slice(-4) === '_b_2' ? `${id}_2` : `${id}_1`;
  const inputEl = getLocalEl(inputId);
  if (inputEl) inputEl.checked = true;

  const structure = Number(form_id) > 0 ? get_structure_by_form_id_efb(form_id) : valj_efb;
  const indx = Array.isArray(structure) ? structure.findIndex(x => x && x.id_ == id) : -1;
  if (indx === -1) return;

  const row = structure[indx];
  const o = {
    id_: id,
    name: row.name,
    id_ob: inputId,
    amount: row.amount,
    type: "yesNo",
    value: v,
    session: sessionPub_emsFormBuilder
  };
  if (Number(form_id) > 0) o.form_id = form_id;
  fun_sendBack_emsFormBuilder(o);

  /* Re-evaluate conditional logic AFTER sendBack has been updated — yesNo clicks
   * don't go through handle_change_event_efb_v4, so this call was missing here,
   * causing rules depending on this field to only fire on a later, unrelated change. */
  const yn_form_id = Number(form_id) > 0 ? Number(form_id) : (typeof form_ID_emsFormBuilder !== 'undefined' ? form_ID_emsFormBuilder : 0);
  const yn_logicStructure = get_structure_by_form_id_efb(yn_form_id);
  if (yn_logicStructure && yn_logicStructure[0] &&
      ((yn_logicStructure[0].hasOwnProperty('logic') && yn_logicStructure[0].logic) ||
       (yn_logicStructure[0].hasOwnProperty('logic_rules') && Array.isArray(yn_logicStructure[0].logic_rules) && yn_logicStructure[0].logic_rules.length > 0))) {
    const logicRuntime = efb_get_logic_runtime_efb();
    if (logicRuntime) {
      logicRuntime.evaluate(yn_form_id);
    } else if (typeof fun_statement_logic_efb === 'function') {
      fun_statement_logic_efb(id, 'yesNo', yn_form_id);
    }
  }
}

function alarm_emsFormBuilder(val) {
  return `<div class="efb alert alert-warning alert-dismissible fade show " role="alert" id="alarm_emsFormBuilder">
      <div><i class="efb nmsgefb bi-exclamation-triangle-fill text-center"></i></div>
      <strong>${ajax_object_efm.text.alert} </strong>${val}
    </div>`
}

/* The final/confirmation fieldset and navigation controls are siblings of the
 * form body in the public renderer, not always descendants of #body_efb_ID.
 * Resolve them through the owning form first so one-step forms cannot dereference
 * null while their submit flow switches to the final screen. */
function efb_get_form_scope_efb(form_id, scope) {
  const safeId = String(form_id == null ? '' : form_id).replace(/[^0-9_-]/g, '');
  const nearestForm = scope && scope.closest ? scope.closest('form') : null;
  if (nearestForm) return nearestForm;
  if (safeId) {
    const form = document.querySelector('form[data-formid="' + safeId + '"]');
    if (form) return form;
  }
  return document.getElementById('efbform');
}

function efb_find_in_form_efb(form_id, selector, scope) {
  const local = scope && scope.querySelector ? scope.querySelector(selector) : null;
  if (local) return local;
  const form = efb_get_form_scope_efb(form_id, scope);
  const formMatch = form && form.querySelector ? form.querySelector(selector) : null;
  if (formMatch) return formMatch;
  /* The legacy public renderer can place navigation controls next to (rather
   * than inside) #efbform. Prefer its own data-formid before the global ID. */
  const safeId = String(form_id == null ? '' : form_id).replace(/[^0-9_-]/g, '');
  if (safeId) {
    const byFormId = document.querySelector(selector + '[data-formid="' + safeId + '"]');
    if (byFormId) return byFormId;
  }
  return document.querySelector(selector);
}

function efb_get_final_step_efb(form_id, scope) {
  const safeId = String(form_id == null ? '' : form_id).replace(/[^0-9_-]/g, '');
  const selector = safeId ? '#efb-final-step[data-formid="' + safeId + '"]' : '#efb-final-step';
  return efb_find_in_form_efb(form_id, selector, scope) || document.getElementById('efb-final-step');
}

/* The server's loading markup of #efb-final-step, kept so it is restored whenever the step is left or re-entered
 * (else an old error shows again while a new request is in flight). */
const efb_final_step_pristine_efb = {};

function efb_capture_final_step_efb(form_id, scope) {
  const finalStep = efb_get_final_step_efb(form_id, scope);
  const key = String(form_id);
  if (!finalStep || Object.prototype.hasOwnProperty.call(efb_final_step_pristine_efb, key)) return false;
  efb_final_step_pristine_efb[key] = finalStep.innerHTML;
  return true;
}

/* Restore the loading placeholder. Called before the step is shown and again
 * when it is left, so no stale outcome is ever on screen. The first call for a
 * form happens before anything has written to the step, so an uncaptured form
 * is still pristine — record it and leave the DOM untouched. */
function efb_reset_final_step_efb(form_id, scope) {
  const finalStep = efb_get_final_step_efb(form_id, scope);
  if (!finalStep) return false;
  if (efb_capture_final_step_efb(form_id, scope)) return true;
  finalStep.innerHTML = efb_final_step_pristine_efb[String(form_id)];
  return true;
}

/* The Back button of every error state, built once with the navigation button's icon markup (mirrors in RTL). */
function efb_error_prev_button_efb(valj_efb, onclick) {
  const v = valj_efb[0];
  const color = v.hasOwnProperty('button_color') ? v.button_color : 'btn-darkb';
  const corner = v.hasOwnProperty('corner') ? v.corner : 'rounded-3';
  const height = v.hasOwnProperty('el_height') ? v.el_height : 'h-l-efb';
  const icon = v.button_Previous_icon;
  /* This only ever renders after something already failed, so never let a
   * missing global throw and leave the visitor with no way back. */
  const gap = (typeof efb_var !== 'undefined' && efb_var.rtl == 1) ? 'ms-2' : 'me-2';
  const iconTag = icon && icon.length > 3 && icon != 'bi-undefined' && icon != 'bXXX'
    ? `<i class="efb ${icon} ${gap} ${v.icon_color} ${height}" id="button_group_Previous_icon"></i>` : '';

  return `<button id="prev_efb_send" type="button" class="efb btn ${color} ${corner} ${height} p-2 text-center btn-lg" onclick="${onclick}">${iconTag}<span id="button_group_Previous_button_text" class="efb ${v.el_text_color || ''}">${v.button_Previous_text || efb_var.text.previous || 'Previous'}</span></button>`;
}

 /* QA2-006: an error that is not the visitor's (offline, the network, an expired session) offers "Try again": the kept
 * answers are sent once more (a replay of the same request is not stored twice). */
function efb_retry_button_efb(valj_efb, form_id) {
  const v = valj_efb[0];
  return `<button id="efb_retry_${Number(form_id)}" type="button" class="efb btn ${v.button_color || 'btn-darkb'} ${v.corner || 'rounded-3'} ${v.el_height || 'h-l-efb'} p-2 text-center btn-lg mx-1" onclick="efb_retry_send_efb(${Number(form_id)})"><span class="efb ${v.el_text_color || ''}">${efb_var.text.emailTryAgain || 'Try again'}</span></button>`;
}
function efb_retry_send_efb(form_id) {
  efb_hide_submit_ajax_badge_efb(form_id);
  efb_reset_final_step_efb(form_id, document.getElementById('body_efb_' + form_id));
  efb_focus_final_efb(form_id);
  actionSendData_emsFormBuilder(form_id);
}
 async function endMessage_emsFormBuilder_view(current_step,form_id) {
  let valj_efb = get_structure_by_form_id_efb(form_id);

  let counter = 0;
  /* current_step is the last real step the user was on when they hit
   * Submit — by the time these error screens render, dataset.currentstep
   * has already been advanced past it (to current_step + 1), so
   * fun_prev_send() would try to hide a fieldset that doesn't exist and
   * throw. Go back to current_step directly instead. */
  const btn_prev = `efb_go_to_step_direct(${form_id}, ${current_step})`;
  const stepMax = current_step + 1;
  let notfilled = []
  for (let i = 1; i <= stepMax; i++) {
    if (-1 == (sendBack_emsFormBuilder_pub.findIndex(x => x!=null && x.hasOwnProperty('step')  && x.step == i))) notfilled.push(i);
  }
  let countRequired = 0;
  let valueExistsRequired = 0;
  for (let el of exportView_emsFormBuilder) {
    if (el.required == true) {
      const id = el.id_;
      countRequired += 1;
      if (-1 == (get_row_sendback_by_id_efb_v4(id,form_id))) valueExistsRequired += 1;
    }
  }
  const id_body ='body_efb_'+form_id
  const body_efb = document.getElementById(id_body);
  const efb_final_step = efb_get_final_step_efb(form_id, body_efb);
  if (!body_efb || !efb_final_step) {
    console.error('[EFB] The final form step could not be found for form ' + form_id + '.');
    return false;
  }
  /* A completed recorder now stays local until the visitor selects Upload.
   * If they go straight to Submit, upload any ready recordings first and wait
   * for each one in sequence before the legacy file/submission checks run. */
  if (typeof efbRecUploadPendingForForm === 'function') {
    const recorderUpload = await efbRecUploadPendingForForm(form_id);
    if (!recorderUpload || !recorderUpload.success) {
      if (recorderUpload && recorderUpload.id) efb_back_to_field_efb(form_id, recorderUpload.id); // the reason is at the recorder
      return;
    }
  }
  const fileHeld = await efb_uploads_settle_efb(form_id);
  if (fileHeld) { efb_back_to_field_efb(form_id, fileHeld); return; }
  if (countRequired != valueExistsRequired && sendBack_emsFormBuilder_pub.length < 1) {
    let str = ""
    currentTab_emsFormBuilder = 0;
    efb_final_step.innerHTML = `<h1 class='efb emsFormBuilder'><i class="efb nmsgefb bi-exclamation-triangle-fill text-center"></i></h1><h3 class="efb text-center">${ajax_object_efm.text.error}</h3> <span class="efb mb-2  text-center">${ajax_object_efm.text.pleaseMakeSureAllFields}</span>
    <div class="efb m-1">${efb_error_prev_button_efb(valj_efb, btn_prev)}</div></div>`;
  } else {
    for (const file of files_emsFormBuilder) {
      if (file.form_id !== undefined && Number(file.form_id) !== Number(form_id)) continue;
      if (get_row_sendback_by_id_efb_v4(file.id_,form_id) == -1) {
        sendBack_emsFormBuilder_pub.push(file);
        localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub)); }
    }
    const state = await validation_before_send_efb(form_id);
    if (state == true) actionSendData_emsFormBuilder(form_id);
  }
}
/* F09: the answers of a form as they are sent: the rows of repeater copies ({child}_r{n}) under the field's own
 * id with rg (group) and ri (row from 0). The page and localStorage keep the copies' ids (the DOM uses them). */
function efb_repeater_wire_rows_efb(rows, form_id) {
  if (!window.EFBRepeater || typeof window.EFBRepeater.wire !== 'function') return rows;
  try { return window.EFBRepeater.wire(rows, form_id); } catch (e) { return rows; }
}
/**
 * F12: the hidden trap field (Spam::honeypot_html(), #efb-hp-{form id}) travels as data.efb_hp, beside the answers:
 * never a row of sendBack, never in localStorage. No field on the page (an old page, the field off): no key, which
 * the server reads as neutral.
 */
function efb_spam_add_to_request_efb(data, form_id) {
  try {
    const hp = document.getElementById('efb-hp-' + Number(form_id));
    if (hp && data && typeof data === 'object') data.efb_hp = String(hp.value || '');
  } catch (e) {}
  return data;
}
async function actionSendData_emsFormBuilder(form_id=0) {
  let sendback = [];
  if(form_type_emsFormBuilder =='recovery'){
    sendback = sendBack_emsFormBuilder_pub;
  }else{
    sendback = sendBack_emsFormBuilder_pub.filter(x=>Number(x.form_id)==Number(form_id));
  }

  const vj =  fun_sid_efb(form_id);
  let formNameEfb = vj.formName;
  let recaptcha_emsFormBuilder_row =''
  if (ajax_object_efm.type == "userIsLogin") return 0;
  if (form_type_emsFormBuilder != 'login'){
     localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendback));
     if(form_type_emsFormBuilder =='recovery'){
      vj.type ='recovery';
     }
     /* Do NOT wipe sendBack_emsFormBuilder_pub here — the submission may still fail
        validation server-side. Clearing happens in response_fill_form_efb once the
        final result (success, or a specific field error) is known. */
  }
  if( vj.captcah && Array.isArray(sendback)){ // a password recovery is one object, not rows; beforeSend() adds an invisible service's token
    const indx = sendback.findIndex(x => x.id_ == 'captcha_v2');

    if (indx != -1) {
      recaptcha_emsFormBuilder_row = sendback[indx].value;
      sendback.splice(indx, 1);
    }
   }
  if (!navigator.onLine) {
    await response_fill_form_efb({ success: false, data: { success: false, m: ajax_object_efm.text.offlineMSend, efb_ajax_submission_error: true, efb_offline: true } },form_id);
    return;
  }
  form_type_emsFormBuilder = valj_efb.length >2 ? valj_efb[0].type : form_type_emsFormBuilder
  // F09: rows of repeater groups as they are sent (fields' own ids with rg / ri); nothing changes without a group.
  sendback = efb_repeater_wire_rows_efb(sendback, form_id);
  let  data = {
      action: "get_form_Emsfb",
      value: JSON.stringify(sendback),
      name: formNameEfb,
      id: form_id,
      valid: recaptcha_emsFormBuilder_row,
      type:  vj.type,
      url:location.href.split('?')[0],
      query: efb_page_query_efb(),
      sid:vj.sid ,
      page_id: ajax_object_efm.page_id
    };
    if(vj.type=="payment" ){
      if(valj_efb[0].getway=="persiaPay"){
        data = {
          action: "get_form_Emsfb",
          value: JSON.stringify(sendback),
          name: formNameEfb,
          payid: sessionStorage.getItem("payId"),
          /* sessionStorage "id" is only written when the Pay button is used, so a
             Submit before paying sent id:null; the server could not match the form
             session and answered "The form context expired". */
          id: Number(form_id) || sessionStorage.getItem("id"),
          valid: recaptcha_emsFormBuilder_row,
          type:  vj.type,
          payment: 'persiaPay',
          auth:get_authority_efb,
          url:location.href.split('?')[0],
          query: efb_page_query_efb(),
          sid:vj.sid ,
          page_id: ajax_object_efm.page_id
        };
      }else if(valj_efb[0].getway=="stripe"){
        data = {
          action: "get_form_Emsfb",
          value: JSON.stringify(sendback),
          name: formNameEfb,
          id: form_id,
          payid: efb_var.payId,
          valid: recaptcha_emsFormBuilder_row ,
          type: vj.type,
          payment: 'stripe',
          url:location.href.split('?')[0],
          query: efb_page_query_efb(),
          sid:vj.sid ,
          page_id: ajax_object_efm.page_id
        };
      } else if (valj_efb[0].getway=="paypal"){
        const paypalPayId = efb_var.payId || localStorage.getItem('PayId') || '';
        data = {
          action: "get_form_Emsfb",
          value: JSON.stringify(sendback),
          name: formNameEfb,
          id: form_id,
          payid: paypalPayId,
          valid: recaptcha_emsFormBuilder_row,
          type: vj.type,
          payment: 'paypal',
          url:location.href.split('?')[0],
          query: efb_page_query_efb(),
          sid:vj.sid ,
          page_id: ajax_object_efm.page_id
        };
      }
    }
    // F03-H: the second password boxes travel beside the answers, never as an answer (not stored, not in localStorage).
    efb_rules_add_confirms_efb(data, form_id);
    // F02: the tokens of verified numbers / addresses and the second e-mail copies travel beside the answers.
    if (window.EFBVerify && typeof window.EFBVerify.addToRequest === 'function') window.EFBVerify.addToRequest(data, form_id);
    if (window.EFBNameAddr && typeof window.EFBNameAddr.addToRequest === 'function') window.EFBNameAddr.addToRequest(data, form_id); // F17 "Same as"
    // F12: the hidden trap field's value beside the answers (every branch: form, payment, payments/create).
    efb_spam_add_to_request_efb(data, form_id);
    /* Owner rule (Conditional Logic): every gateway field is hidden by a rule or on a step the visitor's answers jumped
       over: no payment; the form is sent as an ordinary entry (the server computes the same from the answers). */
    const free = vj.type == "payment" && efb_order_free_efb(form_id);
    if (vj.type == "payment" && (free || efb_pay_fields_skipped_efb(form_id))) {
      delete data.payid;
      if (free && window.EFBPay) data.pay = window.EFBPay.extras(form_id); // costs nothing: an ordinary entry too, if the server says the same
      post_api_forms_efb(data, form_id);
      return;
    }
    /* PAY00: the field of a gateway add-on (payment framework) sends the form to
       payments/create: the server validates it, stores it as "pending payment" and starts the payment. */
    if (vj.type == "payment" && window.EFBPay && typeof window.EFBPay.isGateway === 'function') {
      let pay_structure = null;
      try { pay_structure = get_structure_by_form_id_efb(form_id); } catch (e) { pay_structure = valj_efb; }
      const pay_gateway = Array.isArray(pay_structure) && pay_structure[0] ? pay_structure[0].getway : '';
      if (window.EFBPay.isGateway(pay_gateway)) {
        window.EFBPay.submit(data, form_id);
        return;
      }
    }
    post_api_forms_efb(data,form_id);
}
/* Owner rule (Conditional Logic): true when every gateway field of the form is hidden by a rule, or sits on a step a
   rule hides or a jump passed over (data-logic-hidden / data-logic-skipped). Twin: pay_fields_off_efb() on the server. */
function efb_pay_fields_skipped_efb(form_id, rows) {
  const body = document.getElementById('body_efb_' + form_id);
  if (!rows) { try { rows = get_structure_by_form_id_efb(form_id); } catch (e) { rows = valj_efb; } }
  const isGw = (t) => ['paypal', 'stripe', 'persiapay', 'zarinpal'].includes(String(t).toLowerCase()) || !!(window.EFBPay && typeof window.EFBPay.isGateway === 'function' && window.EFBPay.isGateway(String(t)));
  const gw = (Array.isArray(rows) ? rows : []).filter(x => x && x.type !== 'option' && isGw(x.type) && x.hasOwnProperty('step'));
  if (!body || !gw.length) return false;
  let st = {};
  try { st = (window.EFBConditionalLogic && window.EFBConditionalLogic.getState(form_id)) || {}; } catch (e) { /* no logic */ }
  const has = (k, id) => Array.isArray(st[k]) && st[k].some(v => String(v) === String(id));
  return gw.every(x => {
    if (has('hidden_fields', x.id_) || (has('ignored_fields', x.id_) && !has('disabled_fields', x.id_))) return true;
    const fs = body.querySelector('[data-step="step-' + x.step + '-efb"]');
    return !!fs && (fs.dataset.logicSkipped === '1' || fs.dataset.logicHidden === '1');
  });
}
/** Why a total of 0 is not a free order ([code, field]), null when it is one. For the button only: the server decides (Pricing::zero_problem()). */
function efb_zero_why_efb(form_id, rows, sent) {
  const on = (v) => [true, 1, '1', 'true'].includes(v), rules = JSON.stringify((rows[0] || {}).logic_rules || ''), ruled = (id) => (Array.isArray(st.written_fields) ? st.written_fields.some((x) => String(x) === id) : rules.includes(`"target":"${id}"`));
  let st = {}, any = false;
  try { st = window.EFBConditionalLogic.getState(Number(form_id)) || {}; } catch (e) { /* no rules */ }
  const out = [].concat(st.hidden_fields || [], st.ignored_fields || [], st.skipped_fields || []).map(String);
  const said = (id) => sent.some((x) => x && String(x.id_).replace(/_r\d+$/, '') === id && String(x.value ?? '') !== '');
  // The first typed answer a formula reads that is not there (a choice may be left out).
  const open = (src, deep = 0) => {
    for (const m of String(src || '').matchAll(/\{(?:field:)?([\w-]+)(?:\.([\w-]+))?/g)) {
      const at = (id) => rows.find((y) => y && String(y.id_) === id) || {};
      let x = m[1], g = at(x);
      if (g.type === 'repeater' && at(m[2]).type && !out.includes(x) && String(g.min_rows ?? '1') !== '0') g = at(x = m[2]);
      if (g.type === 'calc' && deep < 9) x = open(g.formula, deep + 1);
      else if (!g.type || said(x) || out.includes(x) || /^(repeater|switch|yesNo|(pay|img|chl)?(radio|checkbox|select|multiselect))$/i.test(g.type)) x = '';
      if (x) return x;
    }
    return '';
  };
  for (const f of rows.slice(1)) {
    const calc = f && f.type === 'calc' && on(f.calc_as_price), id = f && String(f.id_);
    if (!f || !(calc || /^(prcfld|pay(Radio|Select|Checkbox|Multiselect))$/.test(f.type))) continue;
    any = true;
    if (calc && !out.includes(id)) {
      let no = open(f.formula);
      try { no = no || (window.EFBCalc.evaluateForm(rows, sent, {})[id].value === '' ? id : ''); } catch (e) { /* the server says it */ }
      if (no) return ['no_amount', no];
    }
    if (calc || !on(f.required) || on(f.disabled) || on(f.hidden) || out.includes(id)) continue;
    const r = sent.find((x) => x && String(x.id_) === id);
    if (!r || (f.type === 'prcfld' && !ruled(id) && !(parseFloat(efb_ascii_digits_efb(String(r.value || r.price || 0))) > 0))) return ['no_amount', id];
  }
  return any ? null : ['no_amount', ''];
}
/** An order that costs nothing is sent as an ordinary form: the add-ons' payment fields (EFBPay), or an older Stripe, PayPal or Persia Pay field. */
function efb_order_free_efb(form_id) {
  if (window.EFBPay && window.EFBPay.free && window.EFBPay.free(form_id)) return true;
  let rows = [];
  try { rows = get_structure_by_form_id_efb(form_id) || []; } catch (e) { /* none */ }
  const f0 = rows[0] || {}, sent = sendBack_emsFormBuilder_pub.filter((x) => x && (x.form_id == null || Number(x.form_id) === Number(form_id)));
  return f0.type === 'payment' && ['', 'charge'].includes(f0.paymentmethod || '') && rows.some((x) => x && /^(paypal|stripe|persiapay|zarinpal)$/i.test(x.type))
    && !sent.some((x) => x.id_ === 'payment' || Number(efb_ascii_digits_efb(String(x.price || (x.type === 'prcfld' && x.value) || 0)))) && !efb_zero_why_efb(form_id, rows, sent);
}
/** ... and its page: the older pay boxes keep the total, without what belongs to paying. */
function efb_order_free_ui_efb(form_id) {
  const body = document.getElementById('body_efb_' + form_id), free = efb_order_free_efb(form_id);
  if (!body || body.classList.contains('efb-pay-free') === free) return;
  body.classList.toggle('efb-pay-free', free);
  body.querySelectorAll('#stripeCardSectionEfb, #btnStripeEfb, #paypal-button-container, #persiaPayEfb').forEach((x) => { x.hidden = free; x.style.display = free ? 'none' : ''; });
}
/**
 * F10: the amount of a payment-framework form for the review page, from the server (payments/quote): the same
 * checks as payments/create on the same request, but nothing is stored, charged or claimed. {ok, amount (the
 * server's text), total_minor, currency} or {ok:false}. The page never computes the amount it shows there.
 */
async function efb_review_quote_efb(form_id, field_id) {
  try {
    const vj = fun_sid_efb(form_id);
    let rows = sendBack_emsFormBuilder_pub.filter((x) => x && Number(x.form_id) === Number(form_id) && x.id_ !== 'captcha_v2');
    rows = efb_repeater_wire_rows_efb(rows, form_id);
    const data = { value: JSON.stringify(rows), name: vj.formName, id: form_id, valid: '', type: vj.type, url: location.href.split('?')[0], query: efb_page_query_efb(), sid: vj.sid, page_id: ajax_object_efm.page_id, pay: Object.assign({ field_id: String(field_id || '') }, window.EFBPay && typeof window.EFBPay.extras === 'function' ? window.EFBPay.extras(form_id) : {}) };
    efb_rules_add_confirms_efb(data, form_id);
    if (window.EFBVerify && typeof window.EFBVerify.addToRequest === 'function') window.EFBVerify.addToRequest(data, form_id);
    if (window.EFBNameAddr && typeof window.EFBNameAddr.addToRequest === 'function') window.EFBNameAddr.addToRequest(data, form_id); // F17 "Same as"
    efb_spam_add_to_request_efb(data, form_id); // F12
    if (window.EFBRuntime && typeof window.EFBRuntime.decorate === 'function') { try { await window.EFBRuntime.decorate(data, Number(form_id) || 0, 'quote'); } catch (e) { /* the page's own session */ } }
    const rest = (typeof efb_var !== 'undefined' && efb_var.rest_url) ? efb_var.rest_url : ((typeof ajax_object_efm !== 'undefined' && ajax_object_efm.rest_url) ? ajax_object_efm.rest_url : '/wp-json/');
    const resp = await efb_fetch_public_request_efb(rest + 'Emsfb/v1/payments/quote', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) }, 'payment', vj.sid, form_id);
    const j = await efb_json_efb(resp);
    const d = j && j.data ? j.data : {};
    return d && d.success && d.quote ? { ok: true, amount: String(d.quote.amount || ''), total_minor: d.quote.total_minor, currency: d.quote.currency } : { ok: false, m: d && d.m };
  } catch (e) {
    return { ok: false };
  }
}
/* Persian (۰-۹) and Arabic-Indic (٠-٩) digits to 0-9: phone keyboards in
 * Iran and the Arab world type these, and the phone filter dropped them. */
/* A date typed into the Jalali or Hijri field as YYYY-MM-DD with ASCII
 * digits, or null when it is not a date. Persian/Arabic digits, "/" or "."
 * separators and unpadded parts are accepted. Mirrors
 * Emsfb_Public::normalize_typed_date_efb() in PHP. */
/* The page's URL parameters, sent with a submission so Conditional Logic
 * "URL parameter" rules are checked on the server even when a strict
 * Referrer-Policy strips the query from the Referer. */
function efb_page_query_efb() {
  try { return location.search ? location.search.slice(1, 2001) : ''; } catch (e) { return ''; }
}
function efb_typed_date_efb(str, kind) {
  const v = efb_ascii_digits_efb(String(str == null ? '' : str))
    .replace(/[\s\u00A0\u061C\u200B-\u200F\u202A-\u202E\u2060-\u2069\uFEFF]/g, '')
    .replace(/[\/.]/g, '-');
  const m = v.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
  if (!m) return null;
  const mo = Number(m[2]), d = Number(m[3]);
  if (mo < 1 || mo > 12 || d < 1 || Number(m[1]) > 1700) return null; // 2027: a year of the Gregorian calendar
  let max = 31;
  if (kind === 'jalali') max = mo <= 6 ? 31 : (mo < 12 || [1, 5, 9, 13, 17, 22, 26, 30].includes(Number(m[1]) % 33) ? 30 : 29);
  else if (kind === 'hijri') max = 30;
  if (d > max) return null;
  return m[1] + '-' + (mo < 10 ? '0' : '') + mo + '-' + (d < 10 ? '0' : '') + d;
}
/* F04: a number box with the F04 keys (data-num="1", settings in data-numcfg from the server): what the visitor
 * typed is read with local digits and separators and checked in the server's order (decimals, step, min, max;
 * EFBCalc.checkInput, twin of Calc::check_row). On success the box shows the formatted number; on failure the
 * field's message says why. Returns {empty} | {ok:false} | {ok:true, canon}. */
function efb_num_check_efb(el, ob) {
  const cfg = window.EFBCalc.cfgOf(el) || {};
  const form_id = el.dataset.formid || 0;
  if (!ob) {
    const st = typeof get_structure_by_form_id_efb === 'function' ? get_structure_by_form_id_efb(form_id) : (typeof valj_efb !== 'undefined' ? valj_efb : []);
    ob = Array.isArray(st) ? st.find((x) => x && x.id_ === el.dataset.vid) : null;
  }
  const r = window.EFBCalc.checkInput(el.value, cfg, (typeof efb_var !== 'undefined' && efb_var.text) || {}, ob && ob.name ? ob.name : '');
  const vd = document.getElementById(`${el.id}-message`);
  if (r.empty) return r;
  if (!r.ok) {
    el.className = colorBorderChangerEfb(el.className, "border-danger");
    if (vd) { vd.textContent = r.msg; vd.style.unicodeBidi = 'plaintext'; show_msg_efb(vd); }
    return r;
  }
  const shown = window.EFBCalc.formatBare(r.canon, cfg);
  if (el.value !== shown) el.value = shown;
  return r;
}
function efb_ascii_digits_efb(str) {
  return String(str).replace(/[\u06F0-\u06F9]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
    .replace(/[\u0660-\u0669]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); });
}
/* QA2-008: the same form twice on a page (content and a widget) shares its element ids and the thank-you went to the
 * wrong copy: the first copy works, the later ones are removed before anything binds to them. */
(function () {
  if (typeof document === 'undefined' || !document.querySelectorAll) return;
  const seen = {};
  document.querySelectorAll('[id^="body_efb_"], [id^="efb-gate-"]').forEach((b) => {
    if (!seen[b.id]) { seen[b.id] = 1; return; }
    const al = b.id.indexOf('body_efb_') === 0 && b.nextElementSibling && b.nextElementSibling.classList.contains('alert_efb') ? b.nextElementSibling : null;
    b.remove();
    if (al) al.remove();
  });
})();
/* An email address as the visitor meant it: Persian/Arabic digits to 0-9,
 * invisible direction marks and spaces removed, a fullwidth "@" or a Persian
 * decimal separator for the dot mapped back. These made correct Gmail
 * addresses fail as "not valid". Mirrors normalize_email_input_efb() in PHP. */
function efb_normalize_email_efb(str) {
  return efb_ascii_digits_efb(str)
    .replace(/[\u00A0\u061C\u200B-\u200F\u202A-\u202E\u2060-\u2069\uFEFF]/g, '')
    .replace(/\uFF20/g, '@')
    .replace(/[\uFF0E\u3002\u066B\u06D4]/g, '.')
    .trim();
}
function valid_email_emsFormBuilder(el) {
  if (el && typeof el.value === 'string') {
    const normalized = efb_normalize_email_efb(el.value);
    if (normalized !== el.value) el.value = normalized;
  }
  const msg = ajax_object_efm.text.enterTheEmail;
  let check = 0;
  // As the server (sanitize_email() must leave it as it is): no dot at an end or twice, no "-" at an end of a part of the domain.
  const atom = "[a-zA-Z0-9_%+'&!#$*/=?^|~-]+";
  const format = new RegExp(`^${atom}(?:\\.${atom})*@(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?\\.)+(?:[a-zA-Z]{2,}|xn--[a-zA-Z0-9-]*[a-zA-Z0-9])$`);
  check += el.value.match(format) ? 0 : 1;
  const form_id = el.dataset.formid || 0;
  if (check > 0) {
    el.value.match(format) ? 0 : el.className = colorBorderChangerEfb(el.className, "border-danger");
    const _me=document.getElementById(`${el.id}-message`);
    _me.textContent = msg;
    show_msg_efb(_me);
    const i = get_row_sendback_by_id_efb_v4(el.dataset.vid,form_id);
    if (i != -1) { sendBack_emsFormBuilder_pub.splice(i, 1) }
    sendback_state_handler_efb_v4(el.dataset.vid,false,0,form_id)
  }
  else {
    el.className = colorBorderChangerEfb(el.className, "border-success")
    hide_msg_efb(document.getElementById(`${el.id}-message`));
  }
  return check > 0 ? false : true
}
/* F01 input masks. A masked input carries data-mask-preset (catalog id; the entry comes from
 * ajax_object_efm.masks) or data-mask (the admin's own token mask), plus data-mask-store and
 * data-mask-strict. Without masks-efb.js, or for a preset the page has no entry for, the field keeps
 * the checks it had before F01 (the server does the same). */
function efb_mask_fd_efb(el) {
  if (typeof EfbMasks === 'undefined' || !el || !el.dataset) return null;
  const ds = el.dataset;
  const store = ds.maskStore === 'display' ? 'display' : 'canonical';
  if (ds.mask) {
    if (!EfbMasks.checkMask(ds.mask)) return null;
    let checksum = '';
    try {
      const row = get_structure_by_form_id_efb(ds.formid || 0).find(x => x.id_ === ds.vid);
      if (row && EfbMasks.CUSTOM_CHECKSUMS.indexOf(row.mask_checksum) !== -1) checksum = row.mask_checksum;
    } catch (e) {}
    return { kind: 'custom', def: { mask: ds.mask, checksum: checksum, case: ds.maskCase === 'upper' || ds.maskCase === 'lower' ? ds.maskCase : '' }, store: store };
  }
  if (ds.maskPreset === 'numeric') {
    let row = null;
    try { row = get_structure_by_form_id_efb(ds.formid || 0).find(x => x.id_ === ds.vid); } catch (e) {}
    return row ? { kind: 'numeric', def: EfbMasks.numDef(row), store: store } : null;
  }
  if (ds.maskPreset) {
    const all = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.masks) ? ajax_object_efm.masks : null;
    let def = all ? all[ds.maskPreset] : null;
    if (!def || !def.regex) return null;
    if (ds.maskStrict === '1' && EfbMasks.hasStrict(def)) def = EfbMasks.strictDef(def);
    return { kind: 'preset', def: def, store: store };
  }
  return null;
}
/* Live formatting while typing (no keydown filtering: IME, Android and paste keep working). */
function efb_bind_mask_efb(el, form_id) {
  const fd = efb_mask_fd_efb(el);
  if (!fd) return false;
  EfbMasks.bindField(el, fd);
  return true;
}
/* The message for a failure code, written as text (never HTML) into the field's message box. */
function efb_mask_error_efb(el, code, fd) {
  let row = null;
  try { row = get_structure_by_form_id_efb(el.dataset.formid || 0).find(x => x.id_ === el.dataset.vid); } catch (e) {}
  const name = row && row.name ? String(row.name) : String(el.getAttribute('aria-label') || '');
  const example = EfbMasks.fieldExample(fd, el.getAttribute('placeholder'));
  const text = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.text) ? ajax_object_efm.text : {};
  const msg = EfbMasks.fieldMessage(code, name, example, text);
  el.className = colorBorderChangerEfb(el.className, "border-danger");
  if (typeof efb_set_field_error_efb === 'function') { efb_set_field_error_efb(el, msg); return; }
  const vd = document.getElementById(`${el.id}-message`);
  if (vd) { vd.textContent = msg; show_msg_efb(vd); }
}
/* A clean number (12.5) put in a box by code (a draft, a rule, the page address) is shown with the field's own signs:
 * 12,5 where "," is the decimal sign. As it is, "1.250" would be read as 1250 there. Everything else stays as it is. */
function efb_box_number_efb(el, value) {
  const v = String(value == null ? '' : value);
  if (!el || !/^-?\d+(\.\d+)?$/.test(v)) return value;
  if (el.dataset && el.dataset.num === '1' && window.EFBCalc && EFBCalc.formatBare) return EFBCalc.formatBare(v, EFBCalc.cfgOf(el) || {});
  const fd = efb_mask_fd_efb(el);
  return fd && fd.kind === 'numeric' && fd.store !== 'display' ? EfbMasks.numFormat(fd.def, v) : value;
}
/* A value somebody else wrote for a number box (an autofill service: "12,50"): read as a number and shown as the box writes it. */
function efb_given_value_efb(el, value) {
  if (!el || !(el.type === 'number' || (el.dataset && el.dataset.num === '1')) || typeof EFBInline === 'undefined' || !EFBInline.readNumber) return value;
  const n = EFBInline.readNumber(value, { money: el.classList.contains('payefb') });
  return n === null ? value : efb_box_number_efb(el, n);
}
/* Stored value -> what the input shows (offline restore puts +98912... back as 0912 ...). */
function efb_mask_display_efb(el, value) {
  const fd = efb_mask_fd_efb(el);
  if (value === '') return value;
  if (!fd || fd.kind === 'numeric') return efb_box_number_efb(el, value);
  return fd.kind === 'custom' ? EfbMasks.applyMask(fd.def.mask, value) : EfbMasks.formatDisplay(fd.def, value);
}
/* National ids, card numbers, IBANs and CVCs are not kept in localStorage drafts (like passwords). */
function efb_mask_row_sensitive_efb(r) {
  if (!r || typeof r !== 'object' || !r.id_ob || typeof document === 'undefined') return false;
  const el = document.getElementById(r.id_ob);
  const fd = el ? efb_mask_fd_efb(el) : null;
  if (!fd) return false;
  if (fd.kind === 'custom') return fd.def.checksum !== '';
  return ['national_id', 'bank_card', 'iban', 'tax_id', 'passport'].indexOf(fd.def.category) !== -1 || fd.def.id === 'intl.cvc';
}
/* What is wrong with the browser's own date box: half typed (the browser says the box is empty then), or outside the
 * owner's limits (min / max only grey out days in the picker). '' = nothing. */
function efb_date_box_error_efb(el) {
  const t = efb_var.text, v = el.value;
  if (el.type === 'number') { // text that is no number (5-3, 1,250,5): the browser says the box is empty, or holds a part of it
    return window.EFBInline && EFBInline.unread && EFBInline.unread(el) ? EFBInline.notNumber(el) : '';
  }
  if (!v) return el.validity && el.validity.badInput ? (t.enterValidDate || t.pleaseEnterVaildValue) : '';
  const lim = el.min && v < el.min ? el.min : (el.max && v > el.max ? el.max : '');
  if (!lim) return '';
  let day = lim;
  try { day = new Date(lim + 'T12:00:00').toLocaleDateString(document.documentElement.lang || undefined, { calendar: 'gregory', year: 'numeric', month: 'long', day: 'numeric' }); } catch (e) { /* as in the box */ }
  const m = lim === el.min ? t.cal_err_before_min : t.cal_err_after_max;
  return m ? m.replace('%s', '\u2068' + day + '\u2069') : (t.enterValidDate || t.pleaseEnterVaildValue);
}
function efb_date_box_refuse_efb(el, why) {
  const id = el.dataset.vid, form_id = el.dataset.formid || 0, at = get_row_sendback_by_id_efb_v4(id, form_id);
  if (at !== -1) sendBack_emsFormBuilder_pub.splice(at, 1);
  sendback_state_handler_efb_v4(id, false, 0, form_id);
  el.dataset.efbDate = 'no';
  efb_set_field_error_efb(el, why);
  updateStepButtonState_efb(form_id);
}
// A date left half typed, or its last part taken away, raises no change event.
document.addEventListener('focusout', (e) => {
  const el = e.target;
  const no = el && el.type === 'number' && el.dataset && el.dataset.vid && el.closest('.body_efb') ? efb_date_box_error_efb(el) : '';
  if (no) { efb_date_box_refuse_efb(el, no); return; }
  if (el && (el.type === 'date' || el.type === 'number') && el.dataset && el.dataset.vid && !el.value && el.validity) {
    if (el.validity.badInput) efb_date_box_refuse_efb(el, efb_date_box_error_efb(el));
    else if (el.dataset.efbDate === 'no') { delete el.dataset.efbDate; sendback_state_handler_efb_v4(el.dataset.vid, true, 0, el.dataset.formid || 0); efb_clear_field_error_efb(el); el.className = colorBorderChangerEfb(el.className, 'border-d'); updateStepButtonState_efb(el.dataset.formid || 0); }
  }
});
/* Email, phone, URL and number fields: true when the typed value is acceptable.
 * Email and phone show their message here; URL and number already show it from
 * the change handler (number Min/Max are values, carried in minlength/maxlength). */
function valid_typed_value_efb(type, el) {
  if (type == 'date' || el.type === 'number') { const why = efb_date_box_error_efb(el); if (why) efb_date_box_refuse_efb(el, why); if (why || type == 'date') return !why; }
  if (type == 'masked') {
    const fd = efb_mask_fd_efb(el);
    if (!fd) return el.type == 'tel' ? valid_phone_emsFormBuilder(el) : true;
    const r = EfbMasks.fieldCheck(fd, el.value);
    if (!r.ok) efb_mask_error_efb(el, r.code, fd);
    return r.ok;
  }
  if (type == 'email') return valid_email_emsFormBuilder(el) && efb_typed_length_efb(el, el.value);
  if (type == 'tel') return valid_phone_emsFormBuilder(el) && efb_typed_length_efb(el, sanitize_text_efb(el.value));
  if (type == 'password') return valid_password_emsFormBuilder(el) && efb_typed_length_efb(el, el.value);
  if (type == 'url') { const u = efb_web_address_efb(el.value); return u.ok && efb_typed_length_efb(el, u.value); }
  if (type == 'number' && el.dataset && el.dataset.num === '1' && window.EFBCalc) {
    const nr = efb_num_check_efb(el, null);
    return !!(nr.empty || nr.ok);
  }
  if (type == 'number') {
    const n = Number(el.value);
    return !isNaN(n) && efb_num_limit_efb(el, n) === null;
  }
  return true;
}
/* Min / Max of a number or price box are values: read as written in the page (-10, 0.5; el.minLength knows whole lengths
 * only), 0 or nothing as Max is none, a price is never below 0. null, or which one is broken and its number. */
function efb_num_limit_efb(el, n) {
  const of = (a) => { const v = String(el.getAttribute(a) || '').trim(); return v === '' || isNaN(Number(v)) ? null : Number(v); };
  let lo = of('minlength');
  const hi = of('maxlength');
  if (el.classList.contains('payefb') && !(lo > 0)) lo = 0;
  if (lo !== null && Number(n) < lo) return { key: 'mcplen', at: lo };
  if (hi !== null && (hi !== 0 || lo < 0) && Number(n) > hi) return { key: 'mxcplen', at: hi };
  return null;
}
/* A web address by the server's rule (_Public::validate_rows_efb(), case 'url'): http or https in any letters and a host
 * with a dot, in any alphabet. The signs sanitize_url() would drop or change travel as their %xx codes, the rest as typed. */
function efb_web_address_efb(typed) {
  const v = String(typed == null ? '' : typed).trim();
  if (!/^https?:\/\//i.test(v)) return { ok: false, value: '', msg: efb_var.text.enterValidURL };
  let host = '';
  try { host = new URL(v).hostname; } catch (e) { host = ''; }
  if (!/[^.]\.[^.]/.test(host) || /[%\s]/.test(host)) return { ok: false, value: '', msg: efb_var.text.pleaseEnterVaildValue || efb_var.text.enterValidURL };
  return { ok: true, value: v.replace(/[\s"<>\\^`{}]/g, encodeURIComponent), msg: '' };
}
/* The length limits of a typed e-mail, phone, password or web address, as the server measures them; the sentence with
 * the number stands at the field. A field whose limits belong to its F03 rules is measured there. */
function efb_typed_length_efb(el, value) {
  const form_id = el.dataset.formid || 0;
  const ob = (get_structure_by_form_id_efb(form_id) || []).find((x) => x && x.id_ === el.dataset.vid);
  if (efb_rules_owns_length_efb(ob, form_id)) return true;
  const n = Array.from(String(value)).length;
  const min = el.minLength > 0 ? el.minLength : 0, max = el.maxLength > 0 ? el.maxLength : 0;
  if (!(n < min || (max > 0 && n > max))) return true;
  el.className = colorBorderChangerEfb(el.className, "border-danger");
  const m = document.getElementById(`${el.id}-message`);
  if (m) {
    m.textContent = n < min ? efb_var.text.mmplen.replace('NN', efb_num_efb(min)) : efb_var.text.mmxplen.replace('NN', efb_num_efb(max));
    show_msg_efb(m);
  }
  return false;
}
function valid_password_emsFormBuilder(el) {
  let check = 0;
  const id = el.id;
  const form_id = el.dataset.formid || 0;
  // The sentence of the account rule (8 characters, a number, a capital) is true in a registration form only.
  const msg = /RegisterEFB_?$/.test(id) || !efb_var.text.mmplen ? efb_var.text.enterThePassword : efb_var.text.mmplen.replace('NN', efb_num_efb(Math.max(3, el.minLength)));
  if (el.value.length < 3) {
    el.className = colorBorderChangerEfb(el.className, "border-danger");
    const i = get_row_sendback_by_id_efb_v4(el.dataset.vid,form_id);
    if (i != -1) { sendBack_emsFormBuilder_pub.splice(i, 1) }
    sendback_state_handler_efb_v4(el.dataset.vid,false,0,form_id)
    const _mp=document.getElementById(`${id}-message`);
    _mp.textContent = msg;
    show_msg_efb(_mp);
    return false;
  }
  else {
    el.className = colorBorderChangerEfb(el.className, "border-success")
    hide_msg_efb(document.getElementById(`${id}-message`));
    return true;
  }
}
/* ---------------------------------------------------------------- F03 field rules (EfbRules, field-rules-efb.js) */

/** The browser's part of the rules (the server decides): plan parts and the context of a field. */
function efb_rules_ctx_efb(form_id, el) {
  const cfg = (typeof efb_var !== 'undefined' && efb_var.field_rules) || (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.field_rules) || {};
  const structure = get_structure_by_form_id_efb(form_id) || [];
  const emails = [];
  structure.forEach((f) => {
    if (!f || f.type !== 'email') return;
    const e = efb_get_by_id_in_form_efb(form_id, `${f.id_}_`);
    if (e && typeof e.value === 'string' && e.value.indexOf('@') > 0) emails.push(e.value.split('@')[0]);
  });
  const ctx = { paid: !!cfg.paid, parts: cfg.parts || {}, emails: emails, formName: structure[0] && structure[0].formName ? String(structure[0].formName) : '' };
  if (el && el.type === 'password') {
    const c = document.getElementById(`${el.id}confirm`);
    if (c) ctx.confirm = c.value;
  }
  return ctx;
}

/** Whether the field has rules the browser checks (no EfbRules on the page: none). */
function efb_rules_active_efb(ob, form_id, el) {
  if (typeof EfbRules === 'undefined' || !ob) return false;
  return EfbRules.hasRules(ob, efb_rules_ctx_efb(form_id, el));
}

/** Whether the field's length limits are checked by EfbRules (its own messages) instead of the legacy check. */
function efb_rules_owns_length_efb(ob, form_id) {
  if (typeof EfbRules === 'undefined' || !ob) return false;
  return EfbRules.activeRules(ob, efb_rules_ctx_efb(form_id)).indexOf('length') !== -1;
}

/** Field-level error: the message under the field (textContent), aria-invalid and aria-describedby, announced. */
function efb_rules_show_error_efb(el, text) {
  if (!el) return;
  const vd = document.getElementById(`${el.id}-message`);
  el.className = colorBorderChangerEfb(el.className, "border-danger");
  el.setAttribute('aria-invalid', 'true');
  if (vd) {
    vd.textContent = text;
    vd.setAttribute('dir', 'auto'); // a sentence in another script than the page keeps its own order
    vd.style.unicodeBidi = 'plaintext'; // a theme's `direction: rtl` outranks dir=auto (BUGS-FOUND, F06)
    vd.setAttribute('role', 'alert');
    const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    if (ids.indexOf(vd.id) === -1) { ids.push(vd.id); el.setAttribute('aria-describedby', ids.join(' ')); }
    show_msg_efb(vd);
  }
}
function efb_rules_clear_error_efb(el) {
  if (!el) return;
  el.removeAttribute('aria-invalid');
  const vd = document.getElementById(`${el.id}-message`);
  if (vd) {
    const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter((x) => x && x !== vd.id);
    if (ids.length) el.setAttribute('aria-describedby', ids.join(' ')); else el.removeAttribute('aria-describedby');
    vd.removeAttribute('role');
  }
}

/**
 * The first failing rule of a field's value, shown at the field; true when the value passes.
 * The same order and the same texts as Field_Rules::check() (msg_<rule> of the owner, else the default).
 */
function efb_rules_check_efb(el, ob, value, form_id) {
  if (!efb_rules_active_efb(ob, form_id, el)) return true;
  // F10-C: the rules of a rich textarea (words, length, pattern) read its text, as the server does.
  if (el && el.dataset && el.dataset.rte === '1' && window.EFBRichCore) value = window.EFBRichCore.plain(value);
  const err = EfbRules.firstError(ob, value, efb_rules_ctx_efb(form_id, el));
  const confirm = el && el.type !== undefined ? document.getElementById(`${el.id}confirm`) : null;
  if (confirm) {
    // H: a mismatch is told at the second box (its own message, aria-invalid), the first stays as it is.
    const cm = document.getElementById(`${el.id}confirm-message`);
    if (err && err.code === 'mismatch') {
      efb_rules_clear_error_efb(el);
      confirm.setAttribute('aria-invalid', 'true');
      confirm.className = colorBorderChangerEfb(confirm.className, 'border-danger');
      if (cm) { cm.setAttribute('dir', 'auto'); cm.textContent = EfbRules.message(ob, 'mismatch', 'tvPwMismatch_', efb_var.text).text; }
      return false;
    }
    confirm.removeAttribute('aria-invalid');
    if (cm) cm.textContent = '';
  }
  if (!err) { efb_rules_clear_error_efb(el); return true; }
  const m = EfbRules.message(ob, err.rule, err.key, efb_var.text, err.n);
  efb_rules_show_error_efb(el, m.text);
  return false;
}

/** The polite live region of a form (one per form), for counter thresholds (§4.3). */
function efb_rules_announce_efb(form_id, text) {
  const id = `efb-live-${form_id}`;
  let live = document.getElementById(id);
  if (!live) {
    live = document.createElement('div');
    live.id = id;
    live.className = 'efb efb-vh';
    live.setAttribute('role', 'status');
    live.setAttribute('aria-live', 'polite');
    (document.getElementById(`body_efb_${form_id}`) || document.body).appendChild(live);
  }
  live.textContent = '';
  setTimeout(() => { live.textContent = text; }, 30);
}

/** The live counter under a field with counter = chars | words (updated on input; announced at thresholds only). */
function efb_rules_bind_counter_efb(el, form_id) {
  if (typeof EfbRules === 'undefined' || !el || !el.dataset || el.dataset.efbCounter === '1') return;
  const ob = (get_structure_by_form_id_efb(form_id) || []).find((x) => x && x.id_ === el.dataset.vid);
  const c = EfbRules.counter(ob);
  const box = c ? document.getElementById(`${el.dataset.vid}_-counter`) : null;
  if (!box) return;
  el.dataset.efbCounter = '1';
  const locale = (typeof efb_var !== 'undefined' && (efb_var.wp_lan || efb_var.language)) || document.documentElement.lang || 'en';
  let zone = null;
  const update = () => {
    const src = el.dataset && el.dataset.rte === '1' && window.EFBRichCore ? window.EFBRichCore.plain(el.value) : el.value; // F10-C: the words, not the tags
    const n = c.kind === 'words' ? EfbRules.countWords(src) : EfbRules.countChars(src);
    const r = EfbRules.counterText(c, n, (typeof efb_var !== 'undefined' && efb_var.text) || {}, locale);
    box.textContent = r.text;
    box.classList.toggle('efb-counter-over', r.over);
    if (zone !== null && r.zone !== zone && r.zone !== 'ok') efb_rules_announce_efb(form_id, r.text);
    zone = r.zone;
  };
  el.addEventListener('input', update);
  update();
}

/* F03-G: the help button of a field (toggletip): click / Enter / Space open and close it, Escape and a
 * click outside close it; the text is also the field's aria-describedby, so it is read either way. */
function efb_rules_toggletip_efb(btn, open) {
  const pop = btn ? document.getElementById(btn.getAttribute('aria-controls')) : null;
  if (!pop) return;
  const on = open === undefined ? btn.getAttribute('aria-expanded') !== 'true' : !!open;
  btn.setAttribute('aria-expanded', on ? 'true' : 'false');
  pop.classList.toggle('efb-help-open', on);
}
if (typeof document !== 'undefined' && typeof window !== 'undefined' && document.addEventListener && !window.efb_toggletip_bound_efb) {
  window.efb_toggletip_bound_efb = true;
  document.addEventListener('click', (e) => {
    const btn = e.target && e.target.closest ? e.target.closest('.efb-help-btn') : null;
    document.querySelectorAll('.efb-help-btn[aria-expanded="true"]').forEach((b) => {
      if (b !== btn && !(e.target.closest && e.target.closest('#' + CSS.escape(b.getAttribute('aria-controls'))))) efb_rules_toggletip_efb(b, false);
    });
    if (btn) { e.preventDefault(); efb_rules_toggletip_efb(btn); }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('.efb-help-btn[aria-expanded="true"]').forEach((b) => {
      efb_rules_toggletip_efb(b, false);
      if (document.activeElement && (document.activeElement === b || (document.getElementById(b.getAttribute('aria-controls')) || {}).contains?.(document.activeElement))) b.focus();
    });
  });
}

/* F03-H: password confirmation, strength meter and the show-password button. */
function efb_rules_add_confirms_efb(data, form_id) {
  const body = document.getElementById('body_efb_' + form_id) || document;
  const boxes = body.querySelectorAll('input.efb-pw-confirm[data-for]');
  if (!boxes.length || !data || typeof data !== 'object') return;
  const out = {};
  boxes.forEach((b) => { out[b.getAttribute('data-for')] = b.value; });
  data.password_confirms = out;
}
function efb_rules_pw_meter_efb(el, form_id) {
  const meter = document.getElementById(`${el.id}-meter`);
  if (!meter || typeof EfbRules === 'undefined') return;
  const ctx = efb_rules_ctx_efb(form_id, el);
  const sc = el.value === '' ? -1 : EfbRules.pwScore(el.value, ctx);
  const words = [['tvPwWeak', 'Weak'], ['tvPwWeak', 'Weak'], ['tvPwFair', 'Fair'], ['tvPwGood', 'Good'], ['tvPwStrong', 'Strong']];
  const t = (k, en) => (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text[k]) || en;
  meter.setAttribute('data-score', String(sc));
  const word = meter.querySelector('.efb-pw-word');
  if (word) word.textContent = sc < 0 ? '' : t('tvPwStrength', 'Password strength') + ': ' + t(words[sc][0], words[sc][1]);
}
if (typeof document !== 'undefined' && typeof window !== 'undefined' && document.addEventListener && !window.efb_pw_bound_efb) {
  window.efb_pw_bound_efb = true;
  document.addEventListener('click', (e) => {
    const b = e.target && e.target.closest ? e.target.closest('.efb-pw-toggle') : null;
    if (!b) return;
    e.preventDefault();
    const input = document.getElementById(b.getAttribute('aria-controls'));
    if (!input) return;
    const s0 = input.selectionStart, s1 = input.selectionEnd;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    b.setAttribute('aria-pressed', show ? 'true' : 'false');
    b.setAttribute('aria-label', show ? b.getAttribute('data-hide') : b.getAttribute('data-show'));
    try { if (s0 !== null && s0 !== undefined) input.setSelectionRange(s0, s1); } catch (x) { /* some types refuse a selection */ }
  });
  document.addEventListener('input', (e) => {
    const el = e.target;
    if (!el || el.tagName !== 'INPUT') return;
    if (el.type === 'password' || (el.type === 'text' && el.classList.contains('emsFormBuilder_v') && document.getElementById(`${el.id}-meter`))) {
      if (document.getElementById(`${el.id}-meter`)) efb_rules_pw_meter_efb(el, el.dataset.formid || 0);
    }
  });
  // The second box: checked again with the first when either changes (blur), never on every key.
  document.addEventListener('change', (e) => {
    const c = e.target;
    if (!c || !c.classList || !c.classList.contains('efb-pw-confirm')) return;
    const main = document.getElementById(`${c.getAttribute('data-for')}_`);
    if (main && main.value !== '' && typeof handle_change_event_efb_v4 === 'function') handle_change_event_efb_v4(main, main.dataset.formid || 0);
  });
}

/** A server answer that names a field (field_id): the field shows the server's sentence. */
function efb_rules_server_error_efb(form_id, field_id, m) {
  const el = efb_get_by_id_in_form_efb(form_id, `${field_id}_`);
  if (!el || typeof m !== 'string' || m === '') return;
  // The server's message is escaped text plus the <b> label: read it as text (DOMParser runs no handler).
  let text = m;
  try { text = new DOMParser().parseFromString(m, 'text/html').body.textContent || ''; } catch (e) { text = m.replace(/<[^>]*>/g, ''); }
  efb_rules_show_error_efb(el, text);
}

function valid_phone_emsFormBuilder(el) {
  const msg = ajax_object_efm.text.enterThePhones;
  let check = 0;
  var val = el.value.replace(/\s+/g, ' ').trim();
  var formatChars = /^[0-9+\-\s().]+$/;
  var digitCount = (val.match(/[0-9]/g) || []).length;
  var plusPos = val.indexOf('+');
  var plusCount = (val.match(/\+/g) || []).length;
  var consecutiveSpecial = /[\-\s().]{3,}/.test(val);
  var openParen = (val.match(/\(/g) || []).length;
  var closeParen = (val.match(/\)/g) || []).length;
  if (!formatChars.test(val) || digitCount < 7 || digitCount > 15 || val.length > 25 || plusCount > 1 || (plusCount === 1 && plusPos !== 0) || consecutiveSpecial || openParen !== closeParen) {
    check = 1;
  }
  const id = el.id;
  const form_id = el.dataset.formid || 0;
  let msg_el = document.getElementById(`${id}-message`);
  if (check >0) {
    el.className = colorBorderChangerEfb(el.className, "border-danger");
    const i = get_row_sendback_by_id_efb_v4(el.dataset.vid,form_id);
    if (i != -1) { sendBack_emsFormBuilder_pub.splice(i, 1) }
    msg_el.textContent = msg;
    show_msg_efb(msg_el);
    sendback_state_handler_efb_v4(el.dataset.vid,false,0,form_id)
  }
  else {
    el.className = colorBorderChangerEfb(el.className, "border-success")
    hide_msg_efb(msg_el);
  }
  return check > 0 ? false : true
}
function valid_file_emsFormBuilder(id,tp,filed,form_id) {
  let valj_efb = get_structure_by_form_id_efb(form_id);
  let msgEl = document.getElementById(`${id}_-message`);
  hide_msg_efb(msgEl);
  if (document.getElementById(`${id}_`)) document.getElementById(`${id}_`).classList.remove('border-danger');
  let file = ''
  if (true) {
    const f = valj_efb.find(x => x.id_ === id);
    file = f.file && f.file.length > 3 ? f.file : 'Zip';
    file = file.toLocaleLowerCase();
  }
  let check = 0;
  let rtrn = false;
  let fileName = ''
  const recorderTypes_efb = ["audio_recorder", "video_recorder", "screen_recorder"];
  const i = recorderTypes_efb.indexOf(valj_efb.find(x => x.id_ === id)?.type) !== -1 ? `${id}_file` : `${id}_`;
  const chosen = filed; // the file dropped or sent again ('' = the input's)
  let message = "";
  /* F07 §12: the same default as the server (Upload_Guard::DEFAULT_MAX_MB) and as the message below. */
  let file_size = 20*1024*1024;
  const indx = valj_efb.findIndex(x => x.id_ === id);
  let val_in = valj_efb[indx];
    if(val_in.hasOwnProperty('max_fsize') && val_in.max_fsize.length>0){
      file_size = Number(val_in.max_fsize) * 1024 * 1024;
    }
    const el = document.getElementById(i);
    if(filed==''){
      if (!el || !el.files || !el.files[0]) { // some browsers empty the box when their file window is closed without a choice
        const kept = get_row_sendback_by_id_efb_v4(id, form_id) !== -1 ? efb_file_ok_efb[`${Number(form_id) || 0}|${id}`] : null;
        if (kept) efb_file_box_efb(id, form_id, kept);
        return false;
      }
      if (el.files[0].size <= file_size && validExtensions_efb_fun(file, el.files[0].type, val_in, el.files[0].name, el.getAttribute('accept'))) check = 1;
      filed = el.files;
    }else{
      if (filed && filed.size <= file_size && validExtensions_efb_fun(file, filed.type, val_in, filed.name, el ? el.getAttribute('accept') : '')) check = 1;
      let fi = filed ;
      filed =[];
      filed.push(fi);
    }
    if (check > 0) {
      if (el) delete el.dataset.efbRefused;
      hide_msg_efb(msgEl);
      fun_upload_file_api_emsFormBuilder(id, filed[0].type,tp,filed[0], Number(form_id) ? { form_id: form_id } : {}); // a drop zone that shows its file has no input to read the form from
      rtrn = true;
    } else {
      const f_s_l = val_in.hasOwnProperty('max_fsize') && val_in.max_fsize.length>0 ? val_in.max_fsize : 20;
      // QA5 note: a refused type names the types the field takes ("Photo: This field is required." on Send hid it).
      const m = efb_file_types_msg_efb(el) || ajax_object_efm.text.pleaseUploadA.replace('NN', efb_var.text[val_in.file]);
      const size_m = ajax_object_efm.text.fileSizeIsTooLarge.replace('NN', f_s_l);
      if (filed[0] && message.length < 2){ message = filed[0].size <= file_size ? m : size_m;}
      else if(filed.length==0){ message =size_m;}
      const newClass = colorTextChangerEfb(msgEl.className, "text-danger");
      newClass!=false ? msgEl.className=newClass:0;
      efb_file_refused_efb(id, form_id, filed[0] || chosen, message, el);
      rtrn = false;
    }
    return rtrn;
}
/* ------------------------------------------------------------ the file of a field of one file
 * A choice that is not on the server (refused, or its upload failed) stays at the field with its reason, "Try again" and
 * "Remove the file"; Next and Send stop there, so a form is never sent without it unnoticed (entry state 3 in
 * files_emsFormBuilder, set by efb_upload_failed_efb() in new-efb.js). A file sent before stays the field's answer until
 * a new one has arrived; efb_file_ok_efb keeps it, to put its name back in the box. */
const efb_file_ok_efb = {};
function efb_file_entry_efb(id, form_id) {
  return files_emsFormBuilder.find((x) => x && x.id_ === id && !x.multi && Number(x.form_id || 0) === Number(form_id || 0));
}
function efb_file_failed_efb(id, form_id) {
  const e = efb_file_entry_efb(id, form_id);
  return !!e && Number(e.state) === 3;
}
/** The buttons under the message of a field: [[text, handler], …]; none = the line goes. */
function efb_field_acts_efb(id, form_id, acts, before) {
  const msg = efb_get_by_id_in_form_efb(form_id, `${id}_-message`);
  if (!msg) return;
  let box = msg.nextElementSibling && msg.nextElementSibling.id === `${id}_-acts` ? msg.nextElementSibling : null;
  if (!acts.length) { if (box) box.remove(); return; }
  if (!box) {
    box = document.createElement('div');
    box.id = `${id}_-acts`;
    box.className = 'efb efb-field-acts d-flex flex-wrap align-items-center gap-2 my-1 fs-7';
    msg.insertAdjacentElement('afterend', box);
  }
  box.textContent = '';
  if (before) { const n = document.createElement('bdi'); n.className = 'efb text-break'; n.textContent = before; box.appendChild(n); }
  acts.forEach((a) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'efb btn btn-sm btn-outline-secondary efb-field-act';
    b.textContent = efb_plain_text_efb(a[0]);
    b.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); a[1](); });
    box.appendChild(b);
  });
}
/** Shows what the field's entry says; true when a choice waits for the visitor there. */
function efb_file_note_efb(id, form_id) {
  const msg = efb_get_by_id_in_form_efb(form_id, `${id}_-message`), e = efb_file_entry_efb(id, form_id);
  if (!msg || (typeof EFB_REC_STATE !== 'undefined' && EFB_REC_STATE[id])) return false; // a recorder writes its own
  if (!efb_file_failed_efb(id, form_id)) { efb_field_acts_efb(id, form_id, []); return false; }
  efb_file_box_efb(id, form_id, null); // the box does not name a file that is not there, and the same one can be chosen again
  msg.classList.add('text-danger');
  msg.textContent = efb_plain_text_efb(e.m);
  show_msg_efb(msg);
  const t = efb_var.text, acts = [[t.removeTheFile || 'Remove the file', () => efb_file_remove_efb(id, form_id)]];
  if (e.again && e.file) acts.unshift([t.emailTryAgain || 'Try again', () => valid_file_emsFormBuilder(id, 'msg', e.file, form_id)]);
  efb_field_acts_efb(id, form_id, acts, e.file ? e.file.name : '');
  return true;
}
/** A file arrived: it is the field's answer. */
function efb_file_kept_efb(id, form_id, file) {
  efb_file_ok_efb[`${Number(form_id) || 0}|${id}`] = file;
  const input = efb_get_by_id_in_form_efb(form_id, `${id}_`), msg = efb_get_by_id_in_form_efb(form_id, `${id}_-message`);
  if (input) delete input.dataset.efbRefused;
  if (msg) hide_msg_efb(msg);
  if (input && input.files && input.files[0] !== file) efb_file_box_efb(id, form_id, file);
  // The drop zone's card has its own button.
  efb_field_acts_efb(id, form_id, input && input.type === 'file' && !input.classList.contains('dadfile') ? [[efb_var.text.removeTheFile || 'Remove the file', () => efb_file_remove_efb(id, form_id, true)]] : []);
}
/** The box names this file again (its own window cannot: a browser lets a script set only files it was given). */
function efb_file_box_efb(id, form_id, file) {
  const input = efb_get_by_id_in_form_efb(form_id, `${id}_`);
  if (!input || input.type !== 'file') return;
  try {
    const d = new DataTransfer();
    if (file) d.items.add(file);
    input.files = d.files;
  } catch (e) { if (!file) input.value = ''; }
}
/** The page refuses a choice (type, size). A file that is there already, or on its way, stays and is named again. */
function efb_file_refused_efb(id, form_id, file, m, el) {
  const msg = efb_get_by_id_in_form_efb(form_id, `${id}_-message`) || document.getElementById(`${id}_-message`);
  let e = efb_file_entry_efb(id, form_id);
  const on = e && Number(e.state) === 1 ? e.file : null, i = get_row_sendback_by_id_efb_v4(id, form_id), row = i !== -1 ? sendBack_emsFormBuilder_pub[i] : null;
  const old = on || (row && row.url ? efb_file_ok_efb[`${Number(form_id) || 0}|${id}`] : null);
  if (old) {
    msg.textContent = `${efb_plain_text_efb(m)} ${old.name}: ${efb_plain_text_efb(on ? efb_var.text.fileUploading || 'Uploading' : efb_var.text.fileUploaded || 'Uploaded')}`;
    msg.style.unicodeBidi = 'plaintext';
    show_msg_efb(msg);
    efb_file_box_efb(id, form_id, old);
    return;
  }
  if (!e) {
    const f = (get_structure_by_form_id_efb(form_id) || []).find((x) => x && x.id_ === id) || {};
    files_emsFormBuilder.push(e = { id_: id, value: '@file@', state: 0, url: '', type: 'file', name: f.name || '', session: sessionPub_emsFormBuilder, form_id: form_id });
  }
  e.state = 3; e.m = m; e.file = file; e.again = false;
  if (el) el.dataset.efbRefused = '1';
  if (!efb_file_note_efb(id, form_id)) { msg.textContent = efb_plain_text_efb(m); show_msg_efb(msg); }
}
/** "Remove the file": the failed choice (an earlier file of the field stays), or the file itself. */
function efb_file_remove_efb(id, form_id, all) {
  const input = efb_get_by_id_in_form_efb(form_id, `${id}_`), key = `${Number(form_id) || 0}|${id}`;
  efb_upload_cancel_efb(id, form_id);
  let i = get_row_sendback_by_id_efb_v4(id, form_id);
  if (all && i !== -1) {
    sendBack_emsFormBuilder_pub.splice(i, 1); i = -1;
    try { localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub)); } catch (e) { /* storage blocked */ }
  }
  const old = i !== -1 ? efb_file_ok_efb[key] : null;
  if (!old) delete efb_file_ok_efb[key];
  const msg = efb_get_by_id_in_form_efb(form_id, `${id}_-message`);
  if (msg) hide_msg_efb(msg);
  if (input) delete input.dataset.efbRefused;
  if ((!input || input.classList.contains('dadfile')) && typeof removeFileEfb === 'function') { efb_field_acts_efb(id, form_id, []); removeFileEfb(id, 0, form_id); return; }
  efb_file_box_efb(id, form_id, old);
  if (old) efb_file_kept_efb(id, form_id, old); else efb_field_acts_efb(id, form_id, []);
  if (input) { try { input.focus({ preventScroll: true }); } catch (e) { /* not focusable */ } }
}
/**
 * The server does not take the files this page sent any more (the visitor signed in or out in another tab, or a file could
 * not be verified): the page sends them once more by itself, and Send waits for them. A file that is not at hand (the page
 * was loaded again) is asked for at its field: it is never left out unnoticed. only = one field.
 */
function efb_files_again_efb(form_id, only) {
  let sent = false;
  const ids = [...new Set(sendBack_emsFormBuilder_pub.filter((r) => r && r.value === '@file@' && Number(r.form_id) === Number(form_id) && (!only || r.id_ === only)).map((r) => r.id_))];
  ids.forEach((id) => {
    const key = `${Number(form_id) || 0}|${id}`, file = efb_file_ok_efb[key], rec = typeof EFB_REC_STATE !== 'undefined' ? EFB_REC_STATE[id] : null;
    if (window.EFBUpload && EFBUpload.isMulti(id, form_id) && EFBUpload.again(id, form_id)) { sent = true; return; }
    remove_sendback_rows_by_field_id_efb(id, form_id);
    delete efb_file_ok_efb[key];
    if (rec && rec.file) { rec.uploadState = 'idle'; sent = true; return; } // Send uploads a recording that is not there
    if (file) sent = valid_file_emsFormBuilder(id, 'msg', file, form_id);
    else if (efb_get_by_id_in_form_efb(form_id, `${id}_-message`)) efb_file_refused_efb(id, form_id, null, efb_var.text.fileNotOwned || 'This file could not be verified. Please attach it again.', efb_get_by_id_in_form_efb(form_id, `${id}_`));
  });
  return sent;
}
const efb_file_retried_efb = {};
/** After Back the browser names the chosen file in its box again: it is sent again, so what the box shows is what the form holds. */
async function efb_files_shown_efb(form_id, rows) {
  // It comes a moment after the other boxes.
  const late = () => rows.some((r) => { const el = r && r.value === '@file@' && Number(r.form_id) === form_id && !(window.EFBUpload && EFBUpload.isMulti(r.id_, form_id)) ? document.getElementById(`${r.id_}_`) : null; return el && el.type === 'file' && !el.files.length; });
  for (let i = 0; i < 10 && late(); i++) await new Promise((r) => setTimeout(r, 100));
  document.querySelectorAll(`#body_efb_${Number(form_id)} input[type="file"].emsFormBuilder_v`).forEach((el) => {
    const id = el.dataset.vid;
    if (!el.files || !el.files.length || el.disabled || efb_file_entry_state_efb(id, form_id)) return;
    if (window.EFBUpload && EFBUpload.isMulti(id, form_id)) el.value = ''; else valid_file_emsFormBuilder(id, 'msg', '', form_id);
  });
}
/** A file of the field is on its way or there (a failed one has its reason and buttons at the field). */
function efb_file_entry_state_efb(id, form_id) {
  return Number((efb_file_entry_efb(id, form_id) || {}).state) > 0 || get_row_sendback_by_id_efb_v4(id, form_id) !== -1;
}
/** Whether Conditional Logic hides a field (or the section it is in): it neither holds Next / Send up nor is sent. */
function efb_field_off_efb(form_id, id) {
  const w = efb_get_by_id_in_form_efb(form_id, id), off = '.d-none, .efb-anim-hide';
  return !!w && (w.matches(off) || !!(w.closest('[data-tag="section"].d-none, [data-tag="section"].efb-anim-hide')));
}
/** Waits for the files of a form that are on their way; the field whose file did not arrive, or null. */
async function efb_uploads_settle_efb(form_id) {
  const mine = (x) => x && Number(x.form_id || 0) === Number(form_id || 0) && !efb_field_off_efb(form_id, x.id_);
  while (files_emsFormBuilder.some((x) => mine(x) && Number(x.state) === 1)) await new Promise((r) => setTimeout(r, 300)); // each request ends by itself (its timeout)
  const bad = files_emsFormBuilder.find((x) => mine(x) && Number(x.state) === 3);
  if (bad) return bad.id_;
  const many = window.EFBUpload ? (get_structure_by_form_id_efb(form_id) || []).find((r) => r && (r.type === 'file' || r.type === 'dadfile') && EFBUpload.isMulti(r.id_, form_id) && !efb_field_off_efb(form_id, r.id_) && EFBUpload.check(r.id_, form_id)) : null;
  return many ? many.id_ : null;
}
/** Back from the send screen to the step of a field that holds the form up; its message is there. */
function efb_back_to_field_efb(form_id, id) {
  const row = (get_structure_by_form_id_efb(form_id) || []).find((x) => x && x.id_ === id) || {};
  efb_go_to_step_direct(form_id, Number(row.step) || 1);
  if (window.EFBUpload && EFBUpload.isMulti(id, form_id)) {
    const c = EFBUpload.check(id, form_id), msg = efb_get_by_id_in_form_efb(form_id, `${id}_-message`);
    if (c && msg) { msg.textContent = c.message; show_msg_efb(msg); }
  } else efb_file_note_efb(id, form_id);
  efb_invalid_step_efb(form_id, id, [id]);
}
/* "This file type is not allowed. Allowed: .png, .jpg, …" from the input's accept list ('' when it has none). */
function efb_file_types_msg_efb(el) {
  const out = [];
  String((el && el.getAttribute('accept')) || '').split(',').forEach((a) => {
    a = a.trim().toLowerCase();
    const x = /^\.[a-z0-9.]+$/.test(a) ? a : (/^[a-z]+\/([a-z0-9]{2,5})$/.exec(a) || [])[1] ? '.' + /\/([a-z0-9]+)$/.exec(a)[1] : '';
    if (x && x.length < 7 && out.indexOf(x) === -1) out.push(x);
  });
  return out.length ? String(efb_var.text.fileTypeNotAllowed || 'This file type is not allowed. Allowed: %s').replace('%s', out.slice(0, 14).join(', ')) : '';
}
function fun_show_alert_setting_emsFormBuilder() {
  const m = `<div class="efb alert alert-danger" role="alert"> <h2 class="efb font-weight-bold">
            ${ajax_object_efm.text.error}</br>
            ${ajax_object_efm.text.formIsNotShown}</br>
            <a href="https://www.youtube.com/embed/JI7RojBgU_o"  target="_blank" class="efb font-weight-normal">${ajax_object_efm.text.pleaseWatchTutorial}</a> </h2> </div>`
  if (document.getElementById('body_emsFormBuilder')) {
    document.getElementById('body_emsFormBuilder').innerHTML = m;
  } else if (document.getElementById('body_tracker_emsFormBuilder')) {
    document.getElementById('body_tracker_emsFormBuilder').innerHTML = m;
  } else {
    window.alert(`${ajax_object_efm.text.error} ${ajax_object_efm.text.formIsNotShown}`)
  }
}
/* F09: the base rows of a repeater group's fields are never drawn (their copies {child}_r{n} are), so the step
 * check and the pre-send check skip them; a form without a group gets its array back as it is. */
function efb_rpt_rows_for_checks_efb(rows) {
  if (!window.EFBRepeaterCore || !Array.isArray(rows) || !rows.some((r) => r && r.type === 'repeater')) return rows;
  const kids = window.EFBRepeaterCore.childGroups(rows);
  return rows.filter((r) => !(r && r.id_ !== undefined && Object.prototype.hasOwnProperty.call(kids, String(r.id_)) && r.rpt_base === undefined));
}
/* F09: a copy inside a group that Conditional Logic hid is skipped like any hidden field. */
function efb_rpt_hidden_efb(form_id, row) {
  if (!row || !row.rpt_group) return false;
  const w = efb_get_by_id_in_form_efb(form_id, row.rpt_group);
  return !!(w && (w.classList.contains('d-none') || w.classList.contains('efb-anim-hide')));
}
/** F03 J4: whether the answers hold one value of the visitor's own (twin of Field_Rules::form_filled). */
function efb_form_filled_efb(rows, sent, form_id) {
  const by = {};
  rows.forEach((r, i) => { if (i > 0 && r && r.id_ !== undefined) by[String(r.id_)] = r; });
  return (sent || []).some((row) => {
    if (!row || typeof row !== 'object' || (form_id && row.form_id !== undefined && Number(row.form_id) !== Number(form_id))) return false;
    if (['hiddenField', 'w_link', 'payment'].includes(row.type) || row.value === null || typeof row.value === 'object' || row.value === undefined) return false;
    const v = String(row.value).replace(/\r\n|\r|@n#/g, '\n').trim();
    if (v === '' || (v === '@file@' && !row.url)) return false;
    const f = by[String(row.id_)];
    if (f && f.type === 'hiddenField') return false;
    let d = f && f.value !== undefined && f.value !== null && typeof f.value !== 'object' ? String(f.value).trim() : '';
    const dl = d !== '' && by[d] && by[d].value !== undefined ? [d, String(by[d].value).trim()] : (d !== '' ? [d] : []);
    return !dl.includes(v);
  });
}
/** QA5-014: a warning toast of an earlier try stays neither over the next step nor over the thank-you. */
function efb_clear_toasts_efb() { document.querySelectorAll('#alert_container_efb .alert_item_efb').forEach((a) => a.remove()); }
function efb_esc_text_efb(s) { const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
async function validation_before_send_efb(form_id) {
  let valj_efb
  if (form_id){
    valj_efb = efb_rpt_rows_for_checks_efb(get_structure_by_form_id_efb(form_id));
  }else{
    valj_efb = valj_efb;
  }
  /* This validation runs right after a final-submit attempt, so
   * dataset.currentstep may already be past the last real step (see
   * efb_go_to_step_direct's doc comment) — fall back to the last real
   * step instead of fun_prev_send(), which assumes a currently-visible
   * fieldset exists at dataset.currentstep. */
  const btn_prev = `efb_go_to_step_direct(${form_id}, ${Number(valj_efb[0].steps) || 1})`;
  const count = [0, 0]
  let fill = 0;
  let require = 0;
  const id_body = form_id == 0 ? 'body_efb' : `body_efb_${form_id}`;
  const fileLikeTypes_efb = ["file", "audio_recorder", "video_recorder", "screen_recorder"];
  const recorderTypes_efb_v4 = ["audio_recorder", "video_recorder", "screen_recorder"];
  for (const v of valj_efb) {
    if (efb_rpt_hidden_efb(form_id, v)) continue;
    require += v.required == true && fileLikeTypes_efb.indexOf(v.type) === -1 ? 1 : 0;
    if (fileLikeTypes_efb.indexOf(v.type) !== -1) {
      const fileInputId_efb = recorderTypes_efb_v4.indexOf(v.type) !== -1 ? `${v.id_}_file` : `${v.id_}_`;
      // F07: a field of several files empties its input after each choice; its answer is its rows.
      if (typeof window.EFBUpload !== 'undefined' && window.EFBUpload.isMulti(v.id_, form_id)) {
        if (v.required == true && window.EFBUpload.count(v.id_, form_id) < 1) fill -= 1;
        continue;
      }
      const fileInputEl_efb = document.getElementById(fileInputId_efb);
      // The answer is the file's row; the box can be empty beside it (a browser that lets no script fill it).
      if (fileInputEl_efb && fileInputEl_efb.files && fileInputEl_efb.files[0] == undefined && v.required == true && !(sendBack_emsFormBuilder_pub[get_row_sendback_by_id_efb_v4(v.id_, form_id)] || {}).url) {
        fill -= 1;
      }
    }
  }
  const fileRowsCounted_efb = {};
  let count_ = 0;
  for (const row of sendBack_emsFormBuilder_pub) {
    if(form_id && Number((row && row.hasOwnProperty('form_id') ? row.form_id : infer_form_id_by_field_efb(row))) !== Number(form_id)) {
      continue;
    }
    count_ += 1;
    if(row==null || typeof(row)!='object') {
      count_ -= 1;
      continue;
    }
    // F08: a hidden value is not an answer: a form with nothing filled in is still empty.
    if (row.type === 'hiddenField') { count_ -= 1; continue; }
    const rowFilled = is_required_value_filled_efb(row, row.type || '');
    count[0] += 1;
    if (row.value == "@file@") {
      // F07: the files of one field count once.
      if (fileRowsCounted_efb[row.id_]) { count[0] -= 1; continue; }
      fileRowsCounted_efb[row.id_] = true;
      const indx = valj_efb.findIndex(x => x.id_ == row.id_);
      if (indx != -1) {
        if(valj_efb[indx].hasOwnProperty("disabled") && valj_efb[indx].disabled==true &&
           ((valj_efb[indx].hasOwnProperty('hidden') && valj_efb[indx].hidden==false) || valj_efb[indx].hasOwnProperty('hidden')==false)
          ){
            const i = get_row_sendback_by_id_efb_v4(valj_efb[indx].id_,valj_efb[indx].form_id);

            sendBack_emsFormBuilder_pub.splice(i,1);
            count[0] -= 1;
            continue
          }
        if (rowFilled) {
          fill += valj_efb[indx].required == true ? 1 : 0;
          count[1] += 1;
        }
      }
    } else if (row.type != "@file@" && row.type != "payment") {
      const indx = valj_efb.findIndex(x => x.id_ == row.id_);
      if(indx!=-1){
        if ( (valj_efb[indx].type == "multiselect" || valj_efb[indx].type == "option" || valj_efb[indx].type == "Select"
        || valj_efb[indx].type == "payMultiselect" || valj_efb[indx].type == "paySelect")) {
        const exists = valj_efb[indx].type == "multiselect" || valj_efb[indx].type == "payMultiselect" ? valj_efb.findIndex(x => x.parent == valj_efb[indx].id_) : valj_efb.findIndex(x => x.parents == valj_efb[indx].id_);
        fill += valj_efb[indx].required == true && exists > -1 ? 1 : 0;
      }else if(valj_efb[indx].type == "chlCheckBox"){
          const exists = valj_efb.findIndex(x => x.parents == valj_efb[indx].id_)
          fill += valj_efb[indx].required == true && exists > -1 ? 1 : 0;
        }else {
          fill += valj_efb[indx].required == true ? 1 : 0;
        }
      if (rowFilled) count[1] += 1;
      }
    } else {
      if (rowFilled) count[1] += 1;
    }
  }
  require = require > fill ? 1 : 0;
  // F03 J4: "Do not accept an empty form": untouched defaults are not an answer (Field_Rules::form_filled on the server).
  const denyEmpty_efb = efb_on_efb(valj_efb[0].deny_empty) && !efb_form_filled_efb(valj_efb, sendBack_emsFormBuilder_pub, form_id);
  if (denyEmpty_efb) { count[1] = 0; require = 0; }
  // An empty form is empty with or without conditional logic: J4 does not wait on the logic flag.
  if (denyEmpty_efb || (((count[1] == 0 && count[0] != 0) || (count[0] == 0 && count[1] == 0) || require == 1) && ( (valj_efb[0].hasOwnProperty("logic")== true || valj_efb[0].hasOwnProperty("logic")==false) && valj_efb[0].logic==false ))) {
    const emptyMsg_efb = require != 1 ? (denyEmpty_efb && valj_efb[0].deny_empty_msg ? valj_efb[0].deny_empty_msg : ajax_object_efm.text.PleaseFillForm) : ajax_object_efm.text.pleaseFillInRequiredFields;
    if (efb_empty_form_inline_efb(form_id, emptyMsg_efb)) return false;
    const body_efb = document.getElementById(id_body);
    const efb_final_step = efb_get_final_step_efb(form_id, body_efb);
    if (efb_final_step) efb_final_step.innerHTML = `<h3 class='efb emsFormBuilder'><i class="efb nmsgefb bi-exclamation-triangle-fill text-center fs-2 efb"></i></h1><h3 class="efb fs-3 efb text-muted">${ajax_object_efm.text.error}</h3> <span class="efb mb-2 fs-5 efb text-muted"> ${efb_esc_text_efb(emptyMsg_efb)} </br></span>
     <div class="efb m-1">${efb_error_prev_button_efb(valj_efb, btn_prev)}</div></div>`;
    smoothy_scroll_postion_efb(id_body)
    for (const v of valj_efb) {
      if (v.type != 'file' && v.type != 'dadfile' && v.type != 'checkbox' && v.type != 'radiobutton' && v.type != 'option' && v.type != 'multiselect' && v.type != 'select' && v.type != 'payMultiselect' && v.type != 'paySelect' && v.type != 'payRadio' && v.type != 'payCheckbox' && v.type != 'chlCheckBox') {
        // A row whose element is not in the page (a step row, a repeater's base field) has no box to mark.
        const vEl_efb = v.id_ ? document.getElementById(v.id_) : null;
        const vMsg_efb = v.id_ ? document.getElementById(`${v.id_}-message`) : null;
        (vEl_efb && vMsg_efb && typeof vEl_efb.value === 'string' && vEl_efb.value.length < 5) ? vMsg_efb.innerHTML = ajax_object_efm.text.enterTheValueThisField : 0
        return false;
      }
    }
  } else {
    return true;
  }
}
function show_user_profile_emsFormBuilder(ob, form_id = 0) {
  /* The card built here mirrors the server one (Formbuilder::show_user_profile_emsFormBuilder),
     which passes the form id to the logout call. Without it the click built the
     body id "body_efb_undefined" and threw before the request was sent. */
  const efb_logout_form_id = Number(form_id) || 0;
  return `<div class="efb mt-5"><div class="efb card-block text-center text-dark ">
              <div class="efb mb-3 d-flex justify-content-center"> <img src="${ob.user_image}" class="efb userProfileImageEFB" alt="${ob.display_name}"> </div>
              <h6 class="efb  fs-5 mb-1 d-flex justify-content-center text-dark">${ob.display_name}</h6> <p class="efb  fs-6">${ob.user_login}</p>
              <button type="button"  class="efb btn fs-5 btn-lg btn-danger efb mt-1 " onclick="fun_logout_efb(${efb_logout_form_id})">${ajax_object_efm.text.logout}</button>
          </div> </div>`
}
function fun_logout_efb(form_id) {
  form_id = (form_id === undefined || form_id === null || form_id === '') ? 0 : form_id;
  const id_body = form_id == 0 ? 'body_efb' : `body_efb_${form_id}`;
  const logout_body_efb = document.getElementById(id_body);
  if (logout_body_efb) logout_body_efb.innerHTML = loading_messge_efb();
  form_type_emsFormBuilder = "logout";
  formNameEfb = "logout";
  ajax_object_efm.type = "logout";
  sendBack_emsFormBuilder_pub.push ({ logout: true ,type:'logout' ,form_id: form_id});
  recaptcha_emsFormBuilder = '';
  indx = valj_efb_new.findIndex(x => x.id == form_id);
  if(indx!=-1) {
    valj_efb_new[indx].type = 'logout';
  }
  actionSendData_emsFormBuilder(form_id);
}
function Show_recovery_pass_efb() {
  let el = document.getElementById('recoverySectionemsFormBuilder');
  let elBtnBack = document.getElementById('prev_efb_send');
  let iconBtn = document.getElementById('icon_btn_Show_recovery_efb');
  let elMsg = document.getElementById('alertFinalStepEFB');
  const isHidden = el.classList.contains('d-none');

  if (isHidden) {

      el.classList.remove('d-none');
      el.classList.remove('fadeOut');
      el.classList.add('fadeIn');
      iconBtn.className = 'efb bi-chevron-up';
      el = document.getElementById('btn_recovery_pass_efb');
      el.disabled = true;
      elMsg.classList.add('d-none');
      elBtnBack.classList.add('d-none');
  } else {
      el.classList.remove('fadeIn');
      el.classList.add('fadeOut');

      iconBtn.className = 'efb bi-chevron-down';

      el.addEventListener('animationend', function() {
          el.classList.add('d-none');
          elBtnBack.classList.remove('d-none');
          elMsg.classList.remove('d-none');
      }, { once: true });
  }

  document.getElementById('recoverySectionemsFormBuilder').scrollIntoView({behavior: "smooth", block: "center", inline: "center"});

  if ( el.dataset.hasOwnProperty('id') &&el.dataset.id == 1) {
    el.dataset.id = 0;
    const us = document.getElementById('username_recovery_pass_efb');
    const format = /^[a-zA-Z0-9.!#$%&'*+/=?^_`{|}~-]+@[a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)*$/;
    el.addEventListener("click", (e) => {
      form_type_emsFormBuilder = "recovery";
      formNameEfb = form_type_emsFormBuilder;
      document.getElementById('efb-final-step').innerHTML = `<div class="efb" style="text-align:center;padding:32px 0;"><div style="width:40px;height:40px;border:3px solid var(--efb-resp-primary-10);border-top-color:var(--efb-resp-primary);border-radius:50%;animation:efb-spin .7s linear infinite;margin:0 auto 12px;"></div><p style="color:var(--efb-resp-text-muted);font-family:var(--efb-resp-font-family);font-size:var(--efb-resp-font-size);">${ajax_object_efm.text.pleaseWaiting}</p></div>`
      const valj = valj_efb_new.find(x => x.type ==  'login');
      const form_id = valj ? valj.id : 0;
      sendBack_emsFormBuilder_pub = { email: efb_normalize_email_efb(us.value) ,'recovery':true , form_id: form_id};
      actionSendData_emsFormBuilder(form_id)
    })
    us.addEventListener("input", (e) => { // typed, pasted or filled in by the browser
      const isValid = efb_normalize_email_efb(us.value).match(format);
      if (isValid) {
        el.classList.remove('disabled');
        el.disabled = false;
      } else {
        if (!el.classList.contains('disabled')) {
          el.classList.add('disabled');
        }
        el.disabled = true;
      }
    })
  }
}
/* Remove only the sendBack_emsFormBuilder_pub rows that belong to a single field.
   Most field types keep one row per id_, but checkbox/multiselect/chlCheckBox-style
   fields can keep several rows for the same field (one per selected option, matched
   either by id_ or, for chlCheckBox, by id_ob referencing the parent field's id_) —
   so every matching row for that field must be removed, not just the first. */
/* Whether the page still shows the answer the server refused: then the form keeps it too. The stars of a Matrix, a rating or
   a signature stayed as they were while their answer was forgotten: Send asked for what was there, or left it out. */
function efb_refused_shown_efb(form_id, id, code) {
  const f = efb_rows_efb(form_id).find((r) => r && r.id_ === id.replace(/_r\d+$/, '')), at = (x) => efb_get_by_id_in_form_efb(form_id, id + x), box = at('_') || at('_options') || at('_yn') || at('-f');
  if (!f || f.type === 'hiddenField' || !box || box.disabled) return false; // nothing a visitor could change
  if (code.indexOf('efb_file_') === 0 || /^(file|dadfile|audio_recorder|video_recorder|screen_recorder)$/.test(f.type)) return /_(max_files|min_files|max_total)$/.test(code); // a list of files stays
  if (code.indexOf('efb_choice_') === 0) return /^(ranking|(payM|m)ultiselect)$/.test(f.type); // EfbChoices.serverError() clears the others
  return !(code.indexOf('efb_date_') === 0 && window.EFBCalendar && EFBCalendar.get && EFBCalendar.get(id, form_id));
}
function remove_sendback_rows_by_field_id_efb(field_id, form_id) {
  if (!field_id) return;
  let changed = false;
  for (let i = sendBack_emsFormBuilder_pub.length - 1; i >= 0; i--) {
    const row = sendBack_emsFormBuilder_pub[i];
    if (!row) continue;
    if (Number(row.form_id) !== Number(form_id)) continue;
    if (row.id_ === field_id || row.id_ob === field_id) {
      sendBack_emsFormBuilder_pub.splice(i, 1);
      changed = true;
    }
  }
  if (changed) localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub));
}
/* Remove every sendBack_emsFormBuilder_pub row that belongs to the submitted form,
   leaving rows for any other forms on the page untouched. */
function clear_sendback_rows_by_form_id_efb(form_id) {
  const before = sendBack_emsFormBuilder_pub.length;
  sendBack_emsFormBuilder_pub = sendBack_emsFormBuilder_pub.filter(row => row && Number(row.form_id) !== Number(form_id));
  if (sendBack_emsFormBuilder_pub.length !== before) localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub));
}
/* Password values never go to browser storage. The whole answer list was
 * written to localStorage['sendback'] on every keystroke, password rows included,
 * and it is cleared only after a successful submit - so a login or register
 * password stayed readable on a shared computer after a failed submit or when
 * the visitor simply left. The in-memory list still carries the value for the
 * submit itself. */
function efb_sendback_for_storage_efb(rows) {
  // Every writer of localStorage['sendback'] goes through here: note when, so
  // answers left behind expire (efb_expire_stored_answers_efb).
  try { localStorage.setItem('sendback_t', String(Date.now())); } catch (e) {}
  if (typeof window !== 'undefined' && window.EFB_NO_LOCAL_SAVE) return '[]'; // phase 2 (A10): kiosk mode keeps no answer in the browser
  if (!Array.isArray(rows)) return JSON.stringify(rows);
  // F12: never the CAPTCHA token (row captcha_v2) either: it is spent once and belongs to this send only.
  return JSON.stringify(rows.filter(r => !(r && typeof r === 'object' && String(r.type || '').toLowerCase() === 'password') && !(r && typeof r === 'object' && (r.id_ === 'captcha_v2' || r.type === 'captcha_v2')) && !(typeof efb_mask_row_sensitive_efb === 'function' && efb_mask_row_sensitive_efb(r))));
}
function efb_scrub_stored_passwords_efb() {
  try {
    const raw = localStorage.getItem('sendback');
    if (!raw || raw.indexOf('assword') === -1) return;
    const rows = JSON.parse(raw);
    if (Array.isArray(rows)) localStorage.setItem('sendback', efb_sendback_for_storage_efb(rows));
  } catch (e) {}
}
/* Answers kept in the browser (name, phone, address...) stayed readable on a
 * shared computer for good. They are dropped when a page loads more than a
 * day after the last write, or when their age is unknown, unless the visitor
 * is coming back from the bank (PersiaPay restores the form from them). */
const EFB_STORED_ANSWERS_MAX_AGE_MS = 24 * 60 * 60 * 1000;
function efb_payment_return_pending_efb() {
  try {
    return /[?&]Authority=/i.test(location.search) || !!sessionStorage.getItem('payId');
  } catch (e) { return false; }
}
function efb_expire_stored_answers_efb() {
  try {
    if (!localStorage.getItem('sendback')) { localStorage.removeItem('sendback_t'); return; }
    if (efb_payment_return_pending_efb()) return;
    const t = Number(localStorage.getItem('sendback_t'));
    if (!t || Date.now() - t > EFB_STORED_ANSWERS_MAX_AGE_MS) {
      localStorage.removeItem('sendback');
      localStorage.removeItem('sendback_t');
    }
  } catch (e) {}
}
/* What was stored before this page wrote anything: the form's own default
 * values are stored while it is built, which replaced the saved answers. */
let efb_stored_answers_at_load_efb = [];
try {
  efb_scrub_stored_passwords_efb();
  efb_expire_stored_answers_efb();
  const stored_at_load = JSON.parse(localStorage.getItem('sendback') || '[]');
  if (Array.isArray(stored_at_load)) efb_stored_answers_at_load_efb = stored_at_load;
  // Add-ons write the list too; whatever they stored is cleaned when the page is left.
  window.addEventListener('pagehide', efb_scrub_stored_passwords_efb);
} catch (e) {}
/* Back / Forward to a page the browser did not keep, or a reload (the form page is sent with no-store): the answers of this page wait in
 * the tab (sessionStorage, same cleaning as above, gone after a send and with the tab) and are put back when the form is set up. */
const efb_back_sent_efb = [];
function efb_came_back_efb() {
  const nav = window.performance && performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
  return !!nav && /^(back_forward|reload)$/.test(nav.type); // a reload keeps the answers too ("refresh the page and try again")
}
function efb_back_page_efb() { return location.pathname + location.search; }
function efb_back_keep_efb() {
  try {
    sessionStorage.removeItem('efb_back');
    if (window.EFB_NO_LOCAL_SAVE || !Array.isArray(sendBack_emsFormBuilder_pub)) return;
    const rows = sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ && !efb_back_sent_efb.includes(Number(r.form_id)));
    const kept = rows.length ? JSON.parse(efb_sendback_for_storage_efb(rows)) : [], tel = {};
    document.querySelectorAll('input.intlPhone').forEach((el) => { const i = efb_mobile_iti_efb(el), c = i && el.value !== '' ? i.getSelectedCountryData() : null; if (c && c.iso2) tel[el.id] = c.iso2; });
    // up: forms that were set up; hid: answers never kept (a password); tel: the country chosen at each phone box.
    const x = { p: efb_back_page_efb(), t: Date.now(), rows: kept, up: Object.keys(efb_seen_forms_efb), sent: efb_back_sent_efb, hid: rows.filter((r) => !kept.some((k) => k.id_ === r.id_)).map((r) => ({ id_: r.id_, name: r.name, form_id: r.form_id })), tel: tel };
    try { sessionStorage.setItem('efb_back', JSON.stringify(x)); } catch (e) { // too large: a signature is asked for again, by name
      x.rows.forEach((r) => { if (r.type === 'esign') r.value = ''; });
      sessionStorage.setItem('efb_back', JSON.stringify(x));
    }
  } catch (e) { /* no storage: the browser's own refill stays */ }
}
window.addEventListener('pagehide', function () {
  const on = document.activeElement;
  if (on && on.classList.contains('emsFormBuilder_v')) on.blur(); // what he was still typing is read too
  efb_back_keep_efb();
});
// A closed browser or a phone short of memory says nothing to the page: kept a second after each answer as well.
let efb_back_timer_efb = 0;
['change', 'click', 'keyup'].forEach((n) => document.addEventListener(n, (e) => {
  if (e.target && e.target.closest && e.target.closest('.body_efb')) { clearTimeout(efb_back_timer_efb); efb_back_timer_efb = setTimeout(efb_back_keep_efb, 1000); }
}, true));
/** Back from a payment provider (payment-runtime-efb.js, returned()): the payment's uid. That form gets its answers there. */
function efb_back_pay_efb(u) { const q = new URLSearchParams(u), uid = q.get('efb_ps') ? q.get('efb_pay') : ''; ['efb_pay', 'efb_ps', 'efb_pc'].forEach((k) => q.delete(k)); return [uid || '', q.toString()]; }
/** What this page held before the visitor left it, or null. */
function efb_back_rows_efb() {
  try {
    const kept = JSON.parse(sessionStorage.getItem('efb_back') || 'null'), [uid, search] = efb_back_pay_efb(location.search);
    sessionStorage.removeItem('efb_back');
    if (!kept || !Array.isArray(kept.rows) || Date.now() - kept.t >= EFB_STORED_ANSWERS_MAX_AGE_MS) return null;
    if (!uid) return efb_came_back_efb() && kept.p === efb_back_page_efb() ? kept : null;
    const [path, was] = String(kept.p).split(/\?(.*)/), other = (f) => sessionStorage.getItem('efb_pay_' + Number(f)) !== uid;
    if (path !== location.pathname || efb_back_pay_efb(was || '')[1] !== search) return null;
    ['rows', 'hid'].forEach((k) => { kept[k] = kept[k].filter((r) => other(r.form_id)); });
    kept.up = kept.up.filter(other);
    return kept;
  } catch (e) { return null; }
}
const efb_back_at_load_efb = efb_back_rows_efb();
/** A default the visitor had taken away (an unticked choice, an emptied text) is taken away again: it is not among his answers. */
async function efb_undo_defaults_efb(fid, rows, only) {
  for (const r of sendBack_emsFormBuilder_pub.filter((x) => x && Number(x.form_id) === Number(fid) && (!only || only.has(x.id_)))) {
    let n = r.id_ob ? document.getElementById(r.id_ob) || document.getElementById(r.id_ + '_') : null;
    const tick = n && n.type === 'checkbox';
    if (!n || efb_field_off_efb(fid, r.id_) || rows.some((x) => x.id_ === r.id_ && (!tick || !x.id_ob || x.id_ob === r.id_ob))) continue;
    if (n.tagName === 'OPTION') n = n.closest('select');
    if (tick || n.type === 'radio') n.checked = false;
    else if (/^(SELECT|TEXTAREA|INPUT)$/.test(n.tagName) && n.type !== 'hidden' && n.type !== 'file') n.value = '';
    else continue;
    if (n.type === 'radio') remove_sendback_rows_by_field_id_efb(r.id_, fid);
    else try { await handle_change_event_efb_v4(n, Number(fid)); } catch (e) { /* the form's own check */ }
  }
}
/** After Back: every box, tick and mark that shows something the form does not know is read. */
async function efb_read_shown_efb() {
  if (typeof sendBack_emsFormBuilder_pub === 'undefined' || typeof valj_efb === 'undefined') return;
  for (const f of Object.keys(efb_seen_forms_efb)) await efb_files_shown_efb(Number(f), []);
  for (const el of Array.from(document.querySelectorAll('.emsFormBuilder_v'))) {
    const form_id = el.dataset.formid || 0;
    if (el.type === 'password' || !efb_box_filled_efb(el) || efb_box_known_efb(el, form_id)) continue;
    try { await handle_change_event_efb_v4(el, form_id); } catch (e) { /* the others are read all the same */ }
  }
}
function efb_offline_addon_active_efb() {
  try {
    if (typeof fun_state_check_addon_AdnOF_setting_efb === 'function') return fun_state_check_addon_AdnOF_setting_efb();
    const s = typeof ajax_object_efm.form_setting == 'string' ? JSON.parse(ajax_object_efm.form_setting) : ajax_object_efm.form_setting;
    const a = s && s.addons ? s.addons.AdnOF : null;
    return !!a && (a === true || a == 1 || a.active === true || a.active == 1);
  } catch (e) { return false; }
}
/* "Offline form" (AfLnFrm) on: answers kept after a lost connection come back
 * when the page is opened again, as the offline message promises, so the
 * visitor can press Send once online. Only plain fields are filled, through
 * the normal change handler so every check and rule runs. Payment forms keep
 * their own return path. */
const EFB_RESTORABLE_FIELD_TYPES = ['text', 'email', 'url', 'number', 'date', 'color', 'range', 'textarea', 'firstName', 'lastName', 'tel', 'radio', 'checkbox', 'select', 'pdate', 'ardate', 'mobile', 'address_line', 'postalcode', 'imgRadio', 'payRadio', 'payCheckbox', 'paySelect', 'prcfld'];
async function efb_restore_offline_answers_efb() {
  const back = efb_back_at_load_efb;
  const rows = back ? back.rows : efb_stored_answers_at_load_efb;
  efb_stored_answers_at_load_efb = [];
  if (!back && (!Array.isArray(rows) || rows.length === 0)) return;
  if (efb_payment_return_pending_efb() || (!back && !efb_offline_addon_active_efb())) return;
  if (typeof get_structure_by_form_id_efb !== 'function') return;
  const form_ids = back ? back.up.map(Number).filter((f) => !back.sent.includes(f)) : [...new Set(rows.filter(r => r && typeof r === 'object' && r.form_id != null).map(r => Number(r.form_id)))];
  for (const fid of form_ids) {
    let structure = null;
    try { structure = get_structure_by_form_id_efb(fid); } catch (e) { structure = null; }
    if (!Array.isArray(structure) || !structure[0]) continue;
    const head = structure[0];
    if (!back && (!(head.AfLnFrm === true || Number(head.AfLnFrm) === 1) || head.type === 'payment')) continue;
    if (back) await efb_files_shown_efb(fid, rows);
    if (back) await efb_undo_defaults_efb(fid, rows.concat(back.hid));
    const gone = back ? back.hid.filter((h) => Number(h.form_id) === fid && !(document.getElementById(`${h.id_}_`) || {}).value) : [];
    const skipped = (await efb_apply_saved_rows_efb(fid, rows)).concat(gone.map((h) => h.id_));
    // S21: answers that could not be shown are named, so the visitor fills them in again.
    const names = efb_skipped_names_efb(skipped, rows.concat(gone));
    if (names) efb_draft_banner_efb(fid, efb_f11_text_efb('draftRestoredSome', 'Most of your saved answers were restored. Please fill in again: %s. Also enter files and passwords again.').replace('%s', names), 'info', false);
  }
}
/* S21: the names of the saved answers the form could not show again, as a list in the page's language. */
function efb_skipped_names_efb(skipped, rows) {
  if (!Array.isArray(skipped) || !skipped.length) return '';
  const seen = [];
  for (const id of skipped) {
    const r = (rows || []).find((x) => x && x.id_ === id);
    const n = r && typeof r.name === 'string' ? r.name.trim() : '';
    if (n && seen.indexOf(n) === -1) seen.push(n);
  }
  if (!seen.length) return '';
  const list = seen.length > 5 ? seen.slice(0, 5).concat('…') : seen;
  try { return new Intl.ListFormat(document.documentElement.lang || undefined, { type: 'conjunction' }).format(list); } catch (e) { return list.join(', '); }
}
/* Fills a form with saved answers through the normal change handler, so every check and rule
 * runs (shared by the offline restore and F11 "save and continue later"). Returns the ids of
 * the rows it could not show (types that draw their own UI): the visitor fills those again. */
/** A field that draws its own control: the saved answer is chosen in it as a visitor does. false = nothing to choose it in. */
async function efb_restore_drawn_efb(row, fid) {
  const body = document.getElementById('body_efb_' + fid), type = String(row.type || ''), value = String(row.value == null ? '' : row.value);
  if (!body || typeof body.querySelector !== 'function') return false;
  const one = (s) => body.querySelector(s), q = (s) => CSS.escape(String(s));
  if (type === 'switch') {
    const b = one(`[id="${q(row.id_)}_"]`);
    if (!b || b.disabled) return false;
    if (b.classList.contains('active') !== /^(1|on)$/i.test(value)) b.click();
    else await fun_sendBack_emsFormBuilder(Object.assign({}, row, { session: sessionPub_emsFormBuilder, form_id: fid }));
    return true;
  }
  if (type === 'pointr5' || type === 'pointr10' || type === 'r_matrix') {
    const b = one(`[data-point="${q(value)}"][data-id="${q(type === 'r_matrix' ? row.id_ob : row.id_)}"]`);
    if (!b || b.disabled || b.classList.contains('disabled')) return false;
    b.click();
    return true;
  }
  // Provinces and cities come after their country: wait a moment for the list.
  const el = one(`[id="${q(row.id_ob || '')}"]`);
  if (!el) return false;
  if (el.tagName === 'SELECT') {
    for (let i = 0; i < 25 && (el.disabled || !Array.prototype.some.call(el.options, (o) => o.value === value && !o.disabled)); i++) await new Promise((r) => setTimeout(r, 200));
    if (el.disabled || !Array.prototype.some.call(el.options, (o) => o.value === value && !o.disabled)) return false;
    el.value = value;
  } else if (el.disabled) return false;
  else if (el.type === 'radio' || el.type === 'checkbox') el.checked = true;
  else if (['text', 'tel'].includes(el.type) && !el.readOnly) el.value = value;
  else return false;
  await handle_change_event_efb_v4(el, fid);
  const qb = document.getElementById(el.id + '_chl');
  if (qb && row.qty) { qb.disabled = false; qb.value = row.qty; await handle_change_event_efb_v4(qb, fid); }
  return true;
}
/** A signature (drawn or typed) or a drawing back on its canvas. */
async function efb_restore_sign_efb(row, fid) {
  const cv = document.getElementById(`${row.id_}_`), box = document.getElementById(`${row.id_}-sig-data`), v = String(row.value || '');
  if (!cv || !box || typeof cv.getContext !== 'function' || !/^data:image\/png;base64,[\w+/=]+$/i.test(v)) return false;
  if (row.sig_mode === 'type' && row.sig_text) { // the add-on writes the name again
    const name = cv.parentNode.querySelector('.efb-sig-type');
    if (!window.EFBSign || !name) return false;
    EFBSign.setWay(cv, 'type');
    name.value = row.sig_text;
    return !!(await EFBSign.commit(cv, row.sig_text));
  }
  const img = new Image();
  img.src = v;
  try { await img.decode(); } catch (e) { return false; }
  cv.width = img.naturalWidth;
  cv.height = img.naturalHeight;
  cv.getContext('2d').drawImage(img, 0, 0);
  cv._efbInk = Math.min(2, Math.max(1, window.devicePixelRatio || 1)); // more lines go on the same picture (pro_els-efb.js)
  box.value = v;
  await fun_sendBack_emsFormBuilder(Object.assign({}, row, { session: sessionPub_emsFormBuilder, form_id: fid }));
  return true;
}
async function efb_apply_saved_rows_efb(fid, rows, look_up) {
  fid = Number(fid);
  if (typeof efb_page_ids_efb === 'function') rows = efb_page_ids_efb(fid, rows);
  const skipped = [], phones = [], maps = [], shut = [];
  // F09: repeater rows first get their rows, then each saved answer names the copy of its row.
  if (!look_up && window.EFBRepeater && typeof window.EFBRepeater.restore === 'function') { try { rows = window.EFBRepeater.restore(fid, rows); } catch (e) {} }
  for (const row of (Array.isArray(rows) ? rows : [])) {
      if (!row || typeof row !== 'object' || Number(row.form_id) !== fid) continue;
      if (row.type === 'multiselect' || row.type === 'payMultiselect') { if (!efb_restore_multiselect_efb(row, fid)) skipped.push(row.id_); continue; }
      if (row.type === 'rating') {
        const star = document.getElementById(row.id_ + '-star' + parseInt(row.value, 10));
        if (star && !star.disabled) { if (!star.checked) star.click(); else if (get_row_sendback_by_id_efb_v4(row.id_, fid) === -1) await fun_get_rating_efb(row.id_, Number(star.value), String(fid)); } else skipped.push(row.id_);
        continue;
      }
      if (['switch', 'pointr5', 'pointr10', 'r_matrix'].includes(row.type)) { if (!(await efb_restore_drawn_efb(row, fid))) skipped.push(row.id_); continue; }
      if (row.type === 'esign') { if (!(await efb_restore_sign_efb(row, fid))) skipped.push(row.id_); continue; }
      if (row.type === 'maps' && window.efbMapsRestore) { maps.push(row); continue; }
      if (row.value === '@file@' && efb_file_entry_state_efb(row.id_, fid)) continue; // it is on its way again
      if (!row.id_ob) { if (['calc', 'ttlprc', 'repeater', 'hiddenField'].indexOf(String(row.type || '')) === -1) skipped.push(row.id_); continue; }
      // Yes / No through its own button, so the visitor sees what is chosen.
      const yn = row.type === 'yesNo' && /_[12]$/.test(row.id_ob) ? document.getElementById(row.id_ + '_b' + row.id_ob.slice(-2)) : null;
      if (yn && !yn.classList.contains('disabled') && typeof yesNoGetEFB === 'function') { yesNoGetEFB(row.value, row.id_, yn.id, fid); continue; }
      // F05: an "Other" text and a ranking go back through their own controls.
      if (window.EfbChoices && window.EfbChoices.restoreRow(row, fid)) continue;
      // S21: an add-on field (fill-in-the-blanks) puts its own answer back in its boxes.
      if (window.EFBBlanks && typeof window.EFBBlanks.restoreRow === 'function') { let ok = false; try { ok = window.EFBBlanks.restoreRow(row, fid); } catch (e) { ok = false; } if (ok) continue; }
      // Only fields whose visible state is the control itself. Yes/No, switch,
      // image choices, ratings, phone (intl-tel-input) and the like draw their
      // own UI: checking their hidden input put an answer in the entry that
      // the visitor could not see.
      // F06: an advanced date goes back through the picker, so today's rules decide again (a past date is refused).
      if (String(row.type || '') === 'advdate') {
        if (!window.EFBCalendar || typeof EFBCalendar.whenReady !== 'function') { skipped.push(row.id_); continue; }
        try {
          const cal = await EFBCalendar.whenReady(row.id_, fid);
          const r = await cal.setValue(row.cal ? { iso: String(row.value || ''), cal: row.cal } : String(row.value || ''), { source: 'restore' });
          if (!r.ok) skipped.push(row.id_);
        } catch (e) { skipped.push(row.id_); }
        continue;
      }
      // F08: a hidden value saved with the draft comes back only when this page gives none (a resume link has
      // no campaign parameters); the server rebuilds it on submit anyway.
      if (String(row.type || '') === 'hiddenField') {
        const cur = typeof get_row_sendback_by_id_efb_v4 === 'function' ? get_row_sendback_by_id_efb_v4(row.id_, fid) : -1;
        if (cur === -1 && typeof row.value === 'string' && row.value !== '') {
          sendBack_emsFormBuilder_pub.push({ id_: row.id_, name: row.name || '', id_ob: row.id_ + '_', amount: row.amount, type: 'hiddenField', value: row.value, session: sessionPub_emsFormBuilder, form_id: fid });
        }
        continue;
      }
      if (['calc', 'ttlprc'].includes(row.type)) continue; // worked out again from the others
      if (EFB_RESTORABLE_FIELD_TYPES.indexOf(String(row.type || '')) === -1) {
        let drawn = false;
        try { drawn = await efb_restore_drawn_efb(row, fid); } catch (e) { /* named below */ }
        if (!drawn) skipped.push(row.id_);
        continue;
      }
      let el = document.getElementById(row.id_ob);
      // The row of a list names the choice, the one of a phone field its frame.
      const box = !el || !/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) ? document.getElementById(row.id_ + '_options') || document.getElementById(row.id_ + '_') : null;
      if (box && /^(INPUT|SELECT)$/.test(box.tagName)) el = box;
      // F08 §4.5: a value from the page address wins over a saved draft.
      if (el && el.getAttribute && el.getAttribute('data-efb-prefilled') === '1') continue;
      if (el && !el.disabled && !el.readOnly && el.classList.contains('intlPhone') && typeof window.intlTelInput === 'function') { phones.push([row, el]); continue; }
      if (el && row.type === 'prcfld' && (el.disabled || el.readOnly)) { shut.push(row.id_); continue; } // the owner's price stands there
      if (!el || el.disabled || el.readOnly || el.classList.contains('intlPhone')) { skipped.push(row.id_); continue; }
      if (el.dataset && el.dataset.formid && Number(el.dataset.formid) !== fid) continue;
      const tag = el.tagName;
      const type = String(el.type || '').toLowerCase();
      let value = row.value == null ? '' : String(row.value);
      if (tag === 'TEXTAREA' || (tag === 'INPUT' && ['text', 'email', 'tel', 'url', 'number', 'date', 'color', 'range'].indexOf(type) !== -1)) {
        // Stored textarea answers carry line breaks as "@n#".
        if (tag === 'TEXTAREA') value = typeof text_nr_efb === 'function' ? text_nr_efb(value, 0) : value.replace(/@n#/g, '\n');
        else value = efb_mask_display_efb(el, value); // F01: canonical +98912... back to 0912 ...
        if (value === '' || (el.value === value && get_row_sendback_by_id_efb_v4(row.id_, fid) !== -1)) continue;
        el.value = value;
        const beside = type === 'range' ? document.getElementById(`${row.id_}_rv`) : null;
        if (beside) beside.textContent = value; // the number beside a slider
        if (tag === 'TEXTAREA' && el.dataset && el.dataset.rte === '1' && window.EFBRich) window.EFBRich.refresh(el); // F10-C
      } else if (tag === 'INPUT' && (type === 'radio' || type === 'checkbox')) {
        if (el.checked && efb_box_known_efb(el, fid)) continue;
        el.checked = true;
      } else if (tag === 'SELECT' && !el.multiple) {
        if (value === '' || (el.value === value && get_row_sendback_by_id_efb_v4(row.id_, fid) !== -1) || !Array.prototype.some.call(el.options, o => o.value === value)) continue;
        el.value = value;
      } else {
        skipped.push(row.id_);
        continue;
      }
      try { await handle_change_event_efb_v4(el, fid); } catch (e) {}
      const qb = row.qty ? document.getElementById(el.id + '_chl') : null;
      if (qb && !qb.disabled) { qb.value = row.qty; try { await handle_change_event_efb_v4(qb, fid); } catch (e) {} }
  }
  for (const [row, el] of phones) if (!(await efb_restore_phone_efb(row, el, fid))) skipped.push(row.id_);
  for (const row of maps) if (!(await window.efbMapsRestore(row, fid))) skipped.push(row.id_); // last: a map may still be loading
  if (look_up) return skipped;
  // A field a rule opens was still closed when its answer came before the one that opens it: once more, now that the others stand.
  const mine = rows.filter((r) => r && Number(r.form_id) === fid), by_rule = efb_rows_efb(fid).filter((f) => f && efb_on_efb(f.lg_off)).map((f) => f.id_);
  const late = new Set(skipped.concat(shut).filter((id) => by_rule.includes(id))), again = mine.filter((r) => late.has(r.id_));
  if (again.length && again.length < mine.length) {
    await efb_undo_defaults_efb(fid, mine, late); // opened, it shows what the owner had filled in
    const left = await efb_apply_saved_rows_efb(fid, again);
    return skipped.filter((id) => !late.has(id)).concat(left);
  }
  // A field a look-up fills and the visitor cannot change asks for its answer again.
  const how = efb_look_up_how_efb(fid), given = how ? efb_rows_efb(fid).filter((f) => f && efb_on_efb(f.auto_fill) && ['readonly', 'disabled', 'hidden'].some((k) => efb_on_efb(f[k]))).map((f) => f.id_) : [];
  if (how) await efb_look_up_efb(fid, how, true);
  // Still closed: the visitor cannot fill it in, so he is not asked to.
  return skipped.filter((id) => { if (given.includes(id)) return false; const el = by_rule.includes(id) ? efb_get_by_id_in_form_efb(fid, id) : null, box = el ? [...el.querySelectorAll('input:not([type=hidden]), select, textarea, button')] : []; return !box.length || box.some((n) => !n.disabled && !n.readOnly); });
}
/* A saved number back in a phone field with the country list: the country shows, and the one reader of the box stores the answer
 * (also while the widget or its number rules are still on their way). The saved number wins over what stands there: a default,
 * or the digits the browser put back without their country. */
async function efb_restore_phone_efb(row, el, fid) {
  if (/^\+\d{5,}$/.test(String(row.value || ''))) {
    const iti = efb_mobile_iti_efb(el);
    if (iti && window.intlTelInput.utils) iti.setNumber(row.value); else el.value = row.value;
  } else if (el.value.trim() === '') return false;
  return (await efb_mobile_read_efb(el)) !== false;
}
/* A saved multiple select back in its list, by the choices the form has now; the prices are the form's own. */
function efb_restore_multiselect_efb(row, fid) {
  const box = document.querySelector('.efblist.inplist[data-vid="' + String(row.id_ || '').replace(/[^\w-]/g, '') + '"]');
  const stru = get_structure_by_form_id_efb(fid);
  const f = Array.isArray(stru) ? stru.find((x) => x && x.id_ === row.id_) : null;
  if (!box || !f || box.classList.contains('disabled') || typeof ms_set_efb !== 'function') return false;
  const want = String(row.value || '').split('@efb!').map((x) => x.trim()).filter(Boolean), ids = String(row.ids || '').split(',').filter(Boolean);
  const all = stru.filter((x) => x && x.type === 'option' && x.parent === row.id_);
  const picked = ids.length ? all.filter((o) => ids.includes(String(o.id_))) : all.filter((o) => want.includes(String(o.value).trim()));
  if (!picked.length || picked.length < want.length) return false;
  ms_set_efb(box, picked.map((o) => o.id_));
  box.classList.add('border-success');
  const o = { id_: row.id_, name: f.name, amount: f.amount, type: f.type, value: picked.map((x) => x.value + '@efb!').join(''), session: sessionPub_emsFormBuilder, form_id: fid };
  if (stru[0] && stru[0].type === 'payment' && box.classList.contains('payefb')) {
    const price = picked.reduce((s, x) => s + (parseFloat(x.price) || 0), 0);
    if (price > 0) { o.price = price; o.ids = picked.map((x) => x.id_).join(','); }
  }
  remove_sendback_rows_by_field_id_efb(row.id_, fid); // the same list stored twice would take it back
  fun_sendBack_emsFormBuilder(o);
  if (o.price && typeof fun_total_pay_efb === 'function') fun_total_pay_efb(fid);
  if (typeof updateStepButtonState_efb === 'function') updateStepButtonState_efb(fid);
  return true;
}
/* Auto-Populate: what a look-up answers goes into the form as a visitor's answer does, through the field's own control, so the entry,
 * the rules and the total have it, also in a field the visitor cannot change (the server works that one out for itself). The add-on's
 * page scripts ask: each puts a function in window.EFB_LOOK_UPS that gives, for one of its forms, {all: every search field is needed,
 * ask(list) => rows | null, busy(on), none(stuck), failed(error)}. */
const efb_look_ups_efb = {};
window.EFB_LOOK_UPS = window.EFB_LOOK_UPS || [];
function efb_look_up_how_efb(fid) {
  for (const by of window.EFB_LOOK_UPS) { const how = by(Number(fid), efb_rows_efb(fid)[0] || {}); if (how) return how; }
  return null;
}
['blur', 'change', 'keydown'].forEach((n) => document.addEventListener(n, (e) => {
  const el = e.target, box = el && window.EFB_LOOK_UPS.length && /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) && (n !== 'keydown' || e.key === 'Enter') ? el.closest('[id^="body_efb_"]') : null;
  const fid = box ? Number(box.id.slice(9)) : 0;
  if (!fid || !efb_look_up_search_efb(fid).ids.some((id) => id === el.dataset.vid || el.id === id + '_')) return;
  setTimeout(() => { const how = efb_look_up_how_efb(fid); if (how) efb_look_up_efb(fid, how); }, 60); // the answer itself is read first
}, true));
function efb_look_up_text_efb(v) { return String(v === null || v === undefined || typeof v === 'object' ? '' : v).normalize('NFKC').trim().toLowerCase(); }
/** The search fields that have a value: id, what stands in the box, and the answer as it is sent (own). */
function efb_look_up_search_efb(fid) {
  const st = efb_rows_efb(fid), c = st[0] && Array.isArray(st[0].autofill_conditions) ? st[0].autofill_conditions : [];
  const ids = [...new Set(c.filter((x) => x && x.id_ && st.some((f) => f.id_ === x.id_)).map((x) => x.id_))], list = [];
  for (const id of ids) {
    const el = efb_get_by_id_in_form_efb(fid, id + '_'), rows = sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === id && Number(r.form_id) === Number(fid));
    const own = rows.length ? String(rows[rows.length - 1].value ?? '').trim() : '';
    const value = el && (el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && !/^(checkbox|radio)$/.test(el.type))) ? el.value.trim() : own;
    if (value !== '') list.push({ id: id, value: value, own: own });
  }
  return { ids: ids, list: list };
}
/** Looks the form up when its search fields say something new. again: after Back or a saved link, only what the visitor cannot change is filled. */
async function efb_look_up_efb(fid, how, again) {
  const s = efb_look_up_search_efb(fid), mem = efb_look_ups_efb[fid] = efb_look_ups_efb[fid] || { told: {}, need: {}, key: '', no: 0 };
  const key = s.list.length && (!how.all || s.list.length === s.ids.length) ? JSON.stringify(s.list.map((x) => [x.id, x.value])) : '';
  if (key === mem.key && !again) return; // left without a change: what the visitor corrected meanwhile stays
  const no = ++mem.no;
  mem.key = key;
  if (again && !efb_rows_efb(fid).some((f) => f && efb_on_efb(f.auto_fill) && ['readonly', 'disabled', 'hidden', 'lg_off'].some((k) => efb_on_efb(f[k])))) return;
  if (key === '') { await efb_look_up_fill_efb(fid, [], {}, false); return; }
  const was = {}, now = (f) => JSON.stringify([sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === f.id_ && Number(r.form_id) === fid).map((r) => [r.id_ob, r.value]), (efb_get_by_id_in_form_efb(fid, f.id_ + '_') || {}).value]);
  const mine = efb_rows_efb(fid).filter((f) => f && efb_on_efb(f.auto_fill) && f.id_);
  mine.forEach((f) => { was[f.id_] = now(f); });
  how.busy(true);
  try {
    const rows = await how.ask(s.list);
    if (mem.no !== no) return; // a later one is on its way
    const typed = {};
    mine.forEach((f) => { if (now(f) !== was[f.id_]) typed[f.id_] = true; }); // written while the answer was on its way
    const stuck = await efb_look_up_fill_efb(fid, rows || [], typed, !!again);
    if (!rows) how.none(stuck);
  } catch (e) {
    if (mem.no === no) { mem.key = ''; how.failed(e); }
  } finally { if (mem.no === no) how.busy(false); }
}
document.addEventListener('efb:repeater:rowadded', (e) => {
  const d = e.detail || {}, mem = efb_look_ups_efb[Number(d.form_id)];
  if (mem && mem.rows && mem.rows.length) efb_look_up_fill_efb(Number(d.form_id), mem.rows, {}, false, Number(d.n));
});
/** true when a field the visitor cannot change is needed and has nothing in it. */
async function efb_look_up_fill_efb(fid, rows, typed, closed_only, row_no) {
  const st = efb_rows_efb(fid), mem = efb_look_ups_efb[fid], search = efb_look_up_search_efb(fid).ids, got = {};
  let stuck = false;
  rows.forEach((r) => { if (r && r.id_ && search.indexOf(r.id_) === -1) (got[r.id_] = got[r.id_] || []).push(r); });
  mem.rows = rows;
  const lg = window.efb_logic_runtime, rules = lg && lg.hold && lg.hold(fid, true) ? lg : null; // the rules run once, when everything is there
  try { for (const f of st.slice(1)) {
    if (f && f.rpt_base) { // each row of a repeater
      if (row_no !== undefined && Number(f.rpt_n) !== row_no) continue;
      if (got[f.rpt_base]) got[f.id_] = got[f.rpt_base];
    } else if (row_no !== undefined) continue;
    if (!f || !f.id_ || f.type === 'option' || !(got[f.id_] || mem.told[f.id_] || f.id_ in mem.need)) continue;
    const closed = ['readonly', 'disabled', 'hidden', 'lg_off'].some((k) => efb_on_efb(f[k]));
    if (closed && !rules) { // (with rules a closed field is never required) what the look-up knows is the answer, also when it is empty: nobody could fill it in here
      if (!(f.id_ in mem.need)) mem.need[f.id_] = f.required;
      f.required = got[f.id_] ? 0 : mem.need[f.id_];
    }
    const box = efb_get_by_id_in_form_efb(fid, f.id_);
    if (!box) continue; // the pattern of a repeater's rows
    const shut = [box, ...box.querySelectorAll('*:not(option)')].filter((n) => n.disabled || n.readOnly || n.classList.contains('disabled')).map((n) => [n, n.disabled, n.readOnly, n.classList.contains('disabled')]);
    const mine = closed ? efb_on_efb(f.lg_off) && !shut.length : true; // his to fill, also when a rule has just opened it
    if (!closed && (typed[f.id_] || closed_only)) continue;
    const old = mem.told[f.id_], own = old ? old.own : f.value;
    let want = await efb_look_up_place_efb(fid, efb_look_up_rows_efb(fid, f, got[f.id_] || []));
    if (!want.length) {
      if (!old) continue;
      if (!closed && efb_look_up_now_efb(fid, f.id_) !== old.now) { delete mem.told[f.id_]; continue; } // the visitor's by now
      if (closed) want = efb_look_up_rows_efb(fid, f, [].concat(own === undefined || own === null ? [] : own).map((v) => ({ id_: f.id_, value: v })));
    }
    if (closed) f.value = got[f.id_] && want.length ? (want[0].opt ? want.map((r) => r.id_ob) : want[0].value) : own; // what the rules put back too
    if (closed && !f.rpt_base && rules) rules.setOwn(fid, f.id_, f.value);
    if (closed && mine && (typed[f.id_] || closed_only)) { mem.told[f.id_] = { own: own, now: '' }; continue; }
    shut.forEach(([n]) => { if (n.disabled) n.disabled = false; if (n.readOnly) n.readOnly = false; n.classList.remove('disabled'); });
    try {
      await efb_look_up_empty_efb(fid, f, box);
      if (want.length) await efb_apply_saved_rows_efb(fid, want, true);
      if (want.length && f.type === 'rating' && get_row_sendback_by_id_efb_v4(f.id_, fid) === -1) await fun_get_rating_efb(f.id_, Number(want[0].value), String(fid)); // the stars of a disabled field have none
      for (let i = 0; want.length && i < 20 && get_row_sendback_by_id_efb_v4(f.id_, fid) === -1; i++) await new Promise((r) => setTimeout(r, 25)); // read by a handler of its own
    } finally { shut.forEach(([n, d, r, c]) => { if (d) n.disabled = true; if (r) n.readOnly = true; if (c) n.classList.add('disabled'); }); }
    if (got[f.id_] && want.length) mem.told[f.id_] = { own: own, now: efb_look_up_now_efb(fid, f.id_) }; else delete mem.told[f.id_];
  } } finally { if (rules) rules.hold(fid, false); }
  for (const f of st.slice(1)) if (f && efb_on_efb(f.auto_fill) && efb_on_efb(f.required) && (efb_on_efb(f.readonly) || efb_on_efb(f.disabled)) && !efb_field_off_efb(fid, f.id_) && efb_look_up_now_efb(fid, f.id_) === '[]') stuck = true;
  return stuck;
}
function efb_look_up_now_efb(fid, id) { return JSON.stringify(sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === id && Number(r.form_id) === Number(fid) && r.value !== '').map((r) => [r.id_ob, r.value])); }
/** The answer of a look-up as rows of the form: a choice by its id or its text, several as a list or parted by "@efb!", "," or "|". */
function efb_look_up_rows_efb(fid, f, rows) {
  const opts = efb_rows_efb(fid).filter((o) => o && o.type === 'option' && String(o.parent) === String(f.id_)), type = String(f.type), many = /check|multiselect|ranking/i.test(type);
  const base = { id_: f.id_, name: f.name || '', amount: f.amount, type: type, form_id: fid }, out = [], same = efb_look_up_text_efb;
  if (opts.length && !/^(conturyList|contury|country|stateProvince|statePro|cityList|city|r_matrix)$/.test(type)) {
    const find = (v) => opts.find((o) => String(o.id_) === String(v)) || opts.find((o) => same(o.value) === same(v)) || null, picked = [];
    for (const r of rows) {
      const byId = r.id_ob ? opts.find((o) => String(o.id_) === String(r.id_ob)) : null;
      for (const v of byId ? [byId.id_] : [].concat(r.value)) {
        if (same(v) === '') continue;
        const one = find(v), some = one ? [one] : (many ? String(v).split(/@efb!|[,;|\n]/).map(find).filter(Boolean) : []);
        some.forEach((o) => { if (picked.indexOf(o) === -1) picked.push(o); });
        if (!some.length && efb_on_efb(f.op_other) && window.EfbChoices) out.push(Object.assign({}, base, { id_ob: f.id_ + '_oth', value: String(v) }));
      }
    }
    if (/multiselect$|^ranking$/i.test(type)) return picked.length ? [Object.assign({}, base, { id_ob: f.id_ + '_', value: picked.map((o) => o.value + '@efb!').join(''), ids: picked.map((o) => o.id_).join(',') })] : [];
    if (/select$/i.test(type)) return picked.length ? [Object.assign({}, base, { id_ob: f.id_ + '_options', value: picked[0].value })] : [];
    return (many ? picked : picked.slice(0, 1)).map((o) => Object.assign({}, base, { id_ob: o.id_, value: o.value, opt: 1 })).concat(picked.length && !many ? [] : out);
  }
  const v = rows.length ? rows[rows.length - 1].value : '', text = v === null || v === undefined || typeof v === 'object' ? '' : String(v).trim();
  if (text === '') return [];
  if (type === 'yesNo') {
    const at = [[f.button_1_text, 'yes', '1', 'true', 'on'], [f.button_2_text, 'no', '0', 'false', 'off']].findIndex((l) => l.some((x) => same(x) !== '' && same(x) === same(text)));
    return at < 0 ? [] : [Object.assign({}, base, { id_ob: f.id_ + '_' + (at + 1), value: f['button_' + (at + 1) + '_text'] || text })];
  }
  if (type === 'switch') return [Object.assign({}, base, { id_ob: f.id_ + '_', value: /^(1|on|yes|true)$/i.test(text) ? '1' : '0' })];
  const el = efb_get_by_id_in_form_efb(fid, f.id_ + '_') || efb_get_by_id_in_form_efb(fid, f.id_ + '_options');
  return [Object.assign({}, base, { id_ob: el ? el.id : f.id_ + '_', value: String(efb_given_value_efb(el, text)) })];
}
/** A country, a province or a city by its name ("Germany" for "Germany (Deutschland)") or code, once the list is there. */
async function efb_look_up_place_efb(fid, rows) {
  const r = rows[0];
  if (!r || !/^(conturyList|contury|country|stateProvince|statePro|cityList|city)$/.test(r.type)) return rows;
  const same = efb_look_up_text_efb, v = same(r.value);
  for (let i = 0; i < 15; i++) {
    const el = efb_get_by_id_in_form_efb(fid, r.id_ + '_options');
    if (!el || el.tagName !== 'SELECT') return rows;
    const o = [...el.options].find((x) => x.value && x.id !== 'efbNotingSelected' && [x.value, x.dataset.iso].concat(String(x.value).split(/ \(|\)$/)).some((n) => same(n) === v));
    if (o) return [Object.assign({}, r, { id_ob: el.id, value: o.value })];
    if (el.options.length > 1 && !el.disabled && i > 9) break;
    await new Promise((ok) => setTimeout(ok, 200));
  }
  return [];
}
/** A field without its answer, silently: nothing is said about an empty field the visitor did not touch. */
async function efb_look_up_empty_efb(fid, f, box) {
  if (!box) return;
  if (/multiselect$/i.test(f.type)) { const l = box.querySelector('.efblist.inplist'); if (l && typeof ms_set_efb === 'function') ms_set_efb(l, []); }
  box.querySelectorAll('input, select, textarea').forEach((n) => {
    if (n.type === 'checkbox' || n.type === 'radio') n.checked = false;
    else if (!/^(hidden|file|button|submit)$/.test(n.type)) n.value = '';
  });
  box.querySelectorAll('.btn-set').forEach((n) => n.classList.remove('btn-set'));
  const paid = sendBack_emsFormBuilder_pub.some((r) => r && r.id_ === f.id_ && Number(r.form_id) === fid && r.price !== undefined);
  if (f.type === 'switch' && box.querySelector('.active[aria-pressed]')) box.querySelector('.active[aria-pressed]').click();
  remove_sendback_rows_by_field_id_efb(f.id_, fid);
  if (paid && typeof fun_total_pay_efb === 'function') fun_total_pay_efb(fid);
  efb_reevaluate_logic_after_change_efb(fid, efb_get_by_id_in_form_efb(fid, f.id_ + '_'));
}
function efb_get_error_panel_efb() {
  return window.EFB_ERROR_PANEL || (typeof EFB_ERROR_PANEL !== 'undefined' ? EFB_ERROR_PANEL : null);
}
function efb_show_submit_ajax_badge_efb(form_id) {
  const panel = efb_get_error_panel_efb();
  if (panel && typeof panel.showInlineBadge === 'function') {
    panel.showInlineBadge(form_id);
  }
}
function efb_hide_submit_ajax_badge_efb(form_id) {
  const panel = efb_get_error_panel_efb();
  if (panel && typeof panel.clearSubmissionBadge === 'function') {
    panel.clearSubmissionBadge(form_id);
  }
}
/* F08: the tags of the thank-you texts: the server's values (res.data.st, resolved from the stored answers),
 * else this page's; written with textContent only. */
function efb_smart_fill_done_efb(box, form_id, res) {
  if (!box || !window.EFBSmart || typeof window.EFBSmart.fillMessage !== 'function') return;
  try { window.EFBSmart.fillMessage(box, Number(form_id) || 0, res && res.data && res.data.st, { track: res && res.data ? res.data.track : '' }); } catch (e) {}
}
/* An address for href="…": http(s) only, quotes and angle brackets encoded. */
function efb_attr_url_efb(u) {
  u = String(u == null ? '' : u);
  if (!/^https?:\/\//i.test(u)) return '#';
  return u.replace(/&/g, '&amp;').replace(/"/g, '%22').replace(/</g, '%3C').replace(/>/g, '%3E').replace(/'/g, '%27');
}
async function response_fill_form_efb(res ,form_id=0) {
  form_id = Number(form_id);
  /* Some flows (e.g. password recovery) temporarily replace sendBack_emsFormBuilder_pub
     with a plain object before submitting — restore array form so the helpers below
     (and any later array operations) keep working. */
  if (!Array.isArray(sendBack_emsFormBuilder_pub)) sendBack_emsFormBuilder_pub = [];
  // R6 G2-4: the service refused the site's keys (the owner is told): the form stays, the box says so; its widget is
  // not reset (solving again cannot help, and a widget that runs by itself would clear the sentence at once).
  if (res && res.data && res.data.code === 'efb_captcha_config' && efb_captcha_inline_efb(form_id, res.data.m)) return;
  // F12: a refused answer spent the CAPTCHA token: the widget asks again (every service, reCAPTCHA v2 included).
  // F12b: a v3 score too low on a form with the fallback: the v2 checkbox appears in the same box (nothing was stored).
  if (res && res.data && res.data.code === 'efb_captcha_challenge' && window.EFBCaptcha && typeof window.EFBCaptcha.challenge === 'function' && window.EFBCaptcha.challenge(form_id)) {
    // Back on the step of the box (what "Previous" does), not the error view: the visitor ticks it and sends again.
    efb_hide_submit_ajax_badge_efb(form_id);
    const cpBox = document.querySelector('.efb-captcha-box[data-formid="' + form_id + '"]');
    const cpT = valj_efb_new.find(x => x.id == form_id);
    const cpStep = (cpBox && Number(cpBox.getAttribute('data-step'))) || (cpT && cpT.form_structer && Number(cpT.form_structer[0].steps)) || 1;
    if (typeof efb_go_to_step_direct === 'function') efb_go_to_step_direct(form_id, cpStep);
    if (cpBox) setTimeout(() => { try { cpBox.focus(); } catch (e) {} }, 120);
    return;
  } else if (!(res && res.data && res.data.success == true) && window.EFBCaptcha && typeof window.EFBCaptcha.reset === 'function') { try { window.EFBCaptcha.reset(form_id); } catch (e) {} }
  // F09: the server names a field of a repeater row by its own id and the row (row_index): the copy in the page.
  if (res.data && res.data.field_id && res.data.row_index !== undefined && res.data.row_index !== null && window.EFBRepeater) {
    try { const rptVid = window.EFBRepeater.fieldAt(form_id, res.data.field_id, res.data.row_index); if (rptVid) res.data.field_id = rptVid; } catch (e) {}
  }
  // The owner changed the form while this page was open: what is missing is not on it. The answers come back after the reload.
  if (res.data && res.data.changed && res.data.field_id && (res.data.gone || ![String(res.data.field_id).replace(/_r\d+$/, ''), res.data.row_id || ''].every((id) => id === '' || efb_rows_efb(form_id).some((r) => r && r.id_ === id)))) { res.data.m += `<br><bdi>${efb_esc_text_efb(res.data.changed)}</bdi>`; efb_back_keep_efb(); }
  if (res.data && res.data.code === 'efb_empty_form' && efb_empty_form_inline_efb(form_id, res.data.m)) return; // QA r6 G3-1
  if (res.data.success == true) {
    efb_hide_submit_ajax_badge_efb(form_id);
    /* Final submit succeeded — now it is safe to drop this form's stored values.
       Other forms on the same page keep their data untouched. */
    clear_sendback_rows_by_form_id_efb(form_id);
    efb_back_sent_efb.push(form_id);
    efb_back_keep_efb();
    efb_unsaved_clean_efb(form_id); // F16-G
  } else if (res.data && res.data.code === 'efb_file_not_owned' && !efb_file_retried_efb[form_id + res.data.field_id] && !Number((efb_rows_efb(form_id)[0] || {}).captcha) && efb_files_again_efb(form_id, res.data.field_id)) {
    // The file is at hand: it goes up once more and the form is sent again by itself; a CAPTCHA's answer is spent, so there he presses Send.
    efb_file_retried_efb[form_id + res.data.field_id] = 1;
    return endMessage_emsFormBuilder_view(Number((efb_rows_efb(form_id)[0] || {}).steps) || 1, form_id);
  } else if (res.data && res.data.field_id) {
    /* Validation failed for one specific field: its rows go only when its box is emptied too (efb_refused_shown_efb()),
       the rest of the form's answers always stay. */
    if (res.data.code === 'efb_file_not_owned' && efb_files_again_efb(form_id, res.data.field_id)) {
      const fid_efb = form_id, id_efb = res.data.field_id;
      efb_uploads_settle_efb(form_id).then((held) => { // it is there again: said, or the red box would stand without a word
        const f = efb_file_ok_efb[`${fid_efb}|${id_efb}`], msg = efb_get_by_id_in_form_efb(fid_efb, `${id_efb}_-message`);
        if (held || !f || !msg) return;
        const box = efb_get_by_id_in_form_efb(fid_efb, `${id_efb}_`);
        if (box) box.classList.remove('border-danger');
        msg.classList.remove('text-danger');
        msg.textContent = `${f.name}: ${efb_plain_text_efb(efb_var.text.fileUploaded || 'Uploaded')}`;
        show_msg_efb(msg);
      });
    }
    // F02: a verification refusal keeps the answer (the value is fine; it needs a code again).
    if (!efb_refused_shown_efb(form_id, res.data.field_id, String(res.data.code || ''))) remove_sendback_rows_by_field_id_efb(res.data.field_id, form_id);
    // F03: a field rule refused it on the server (e.g. a value already used): the field shows why.
    if (typeof res.data.code === 'string' && res.data.code.indexOf('efb_field_') === 0) efb_rules_server_error_efb(form_id, res.data.field_id, res.data.m);
    // F02: the field's code block goes back to "Send code" with the server's sentence.
    if (typeof res.data.code === 'string' && res.data.code.indexOf('efb_verify_') === 0 && window.EFBVerify) window.EFBVerify.serverError(form_id, res.data.field_id, res.data.code, res.data.m);
    // F05: a choice the server refused (Other without text, too few / many, a choice full meanwhile, a ranking):
    // the field's choices are cleared (their rows were dropped above), a full choice is marked, the field says why.
    if (typeof res.data.code === 'string' && res.data.code.indexOf('efb_choice_') === 0 && window.EfbChoices && typeof window.EfbChoices.serverError === 'function') {
      try { window.EfbChoices.serverError(form_id, res.data.field_id, res.data.code, res.data.m, res.data.option_id); } catch (e) { /* the sentence is on the final step too */ }
    }
    // F06: a date the server refused (a rule, or the place was taken meanwhile): the picker is emptied
    // (its row was dropped above) and shows the server's sentence, so Previous leads to a field to fix.
    if (typeof res.data.code === 'string' && res.data.code.indexOf('efb_date_') === 0 && window.EFBCalendar && typeof EFBCalendar.get === 'function') {
      const cf = EFBCalendar.get(res.data.field_id, form_id);
      if (cf) {
        let text = typeof res.data.m === 'string' ? res.data.m : '';
        try { text = new DOMParser().parseFromString(text, 'text/html').body.textContent || ''; } catch (e) { text = text.replace(/<[^>]*>/g, ''); }
        cf.clear({ silent: true });
        if (text) cf.showError(text);
      }
    }
  }
  // F16 / SitePilot: the outcome for a visitor assistant ({form_id, ok, code, field_id}).
  try { document.dispatchEvent(new CustomEvent('efb:submit-result', { detail: { form_id: form_id, ok: !!(res.data && res.data.success == true), code: (res.data && res.data.code) || '', field_id: (res.data && res.data.field_id) || '' } })); } catch (e) { /* old browser */ }
  if (!(res.data && res.data.success == true) && res.data && res.data.field_id && efb_server_field_efb(form_id, res.data)) { efb_hide_submit_ajax_badge_efb(form_id); return; }
  let btn_prev ='';
  const t = valj_efb_new.find(x => x.id == form_id);
  const valj_efb = t.form_structer;
  get_structure_by_form_id_efb(form_id); // funTnxEfb() reads the rows in use
  const stps = t.form_structer && t.form_structer.hasOwnProperty('steps')  ? Number(valj_efb[0].steps) : -123;
  const id_body = 'body_efb_'+form_id;
  const body_efb = document.getElementById(id_body);
  const efb_final_step = efb_get_final_step_efb(form_id, body_efb);
  /* A logged-in visitor sees the profile card (no #efb-final-step): answer the logout reply here. */
  if ((t && t.type === 'logout') || (res.data && res.data.m === 'logout')) {
    if (res.data.success == true) {
      location.reload();
      return;
    }
    const logoutTarget = efb_final_step || body_efb;
    if (logoutTarget) {
      const logoutError = (res.data && typeof res.data.m === 'string' && res.data.m !== 'logout') ? res.data.m : ajax_object_efm.text.error;
      logoutTarget.innerHTML = `<div class="efb text-center my-3"><i class="efb nmsgefb bi-exclamation-triangle-fill efb fs-3"></i><h3 class="efb fs-3 text-muted">${ajax_object_efm.text.error}</h3><span class="efb mb-2 fs-5 text-muted">${logoutError}</span></div>`;
    }
    return;
  }
  if (!body_efb || !efb_final_step) {
    console.error('[EFB] The final form step could not be found for form ' + form_id + '.');
    return;
  }
  const isSubmitAjaxError = res.data && res.data.efb_ajax_submission_error === true;
  if (valj_efb.length > 1) {
    /* If the server rejected one specific field, send Previous straight back
     * to THAT field's step — not "one step back from dataset.currentstep",
     * which by this point may already be past the last real step (the
     * step-advance code sets it before the AJAX call even runs) and would
     * make fun_prev_send() throw trying to hide a fieldset that doesn't
     * exist. */
    const _erroredField = (res.data && res.data.field_id)
      ? valj_efb.find((f) => f && f.id_ === res.data.field_id)
      : null;
    const _backStep = (_erroredField && _erroredField.step != null) ? Number(_erroredField.step) : (Number(stps) || 1);
    btn_prev = `efb_go_to_step_direct(${form_id}, ${_backStep})`;
  }
  if (res.data.success == true) {
    efb_clear_toasts_efb();
    // Register and login answer with their message in m and the address in
    // redirect_url; their own cases below redirect, m is not a URL for them.
    if(valj_efb.length>0 && valj_efb[0].hasOwnProperty('thank_you')==true && valj_efb[0].thank_you=='rdrct' && typeof res.data.m === 'string' && t.type != 'register' && t.type != 'login'){
      // F16-D (WCAG 2.2.1): the link has the focus, the wait is 10 s with less motion or the blur timing, and "Stay on this page" stops it.
      // Phase 2 (A7): rdrct_delay seconds (1-30) with a visible countdown; 0 / absent = the wait above.
      // R9: a delay under 10 s never shortens the 10 s of less motion or the blur timing; the countdown says the real wait.
      const rdSlow = (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) || efb_vt_on_efb(form_id);
      const rdD = (Number(valj_efb[0].rdrct_delay) || 0) > 0 ? Math.max(Number(valj_efb[0].rdrct_delay), rdSlow ? 10 : 0) : 0;
      const rdWait = rdD > 0 ? rdD * 1000 : (rdSlow ? 10000 : 3700);
      efb_final_step.innerHTML = `
      <h3 class="efb fs-4 text-center">${efb_var.text.sentSuccessfully}</h3>
      <h3 class="efb  text-center">${efb_var.text.pWRedirect} <br><a class="efb text-darkb efb-rd-link" href="${efb_attr_url_efb(res.data.m)}">${efb_var.text.orClickHere}</a></h3>
      ${rdD > 0 && window.EFBAccess ? window.EFBAccess.redirectCountdown(rdD) : ''}
      <div class="efb text-center"><button type="button" class="efb btn btn-outline-secondary efb-stay mt-2">${efb_var.text.a11yStay || 'Stay on this page'}</button></div>
      `
      const rdTimer = setTimeout(function() {
        window.location.href = res.data.m;
      }, rdWait);
      const rdTick = rdD > 0 && window.EFBAccess ? window.EFBAccess.redirectTick(efb_final_step, rdD) : null;
      const stay = efb_final_step.querySelector('.efb-stay');
      if (stay) stay.addEventListener('click', () => { clearTimeout(rdTimer); if (rdTick) clearInterval(rdTick); const rc = efb_final_step.querySelector('.efb-rd-count'); if (rc) rc.remove(); stay.remove(); });
      try { efb_final_step.querySelector('.efb-rd-link').focus({ preventScroll: true }); } catch (e) { /* hidden */ }
      return ;
    }
    switch (t.type) {
      case 'form':
      case 'payment':
        if (res.data.conditional_redirect === true && typeof res.data.m === 'string') {
          efb_final_step.innerHTML = `
          <h3 class="efb fs-4 text-center">${efb_var.text.sentSuccessfully}</h3>
          <h3 class="efb  text-center">${efb_var.text.pWRedirect} <a class="efb text-darkb" href="${efb_attr_url_efb(res.data.m)}">${efb_var.text.orClickHere}</a></h3>
          `
          window.location.href = res.data.m;
          break;
        }
        efb_final_step.innerHTML = funTnxEfb(res.data.track, '', res.data.conditional_message || '', res.data.conditional_confirmation || null)
        efb_smart_fill_done_efb(efb_final_step, form_id, res);
        break;
      case 'survey':
        if(valj_efb[0].hasOwnProperty('thank_you') && valj_efb[0].thank_you=='rdrct' && typeof res.data.m === 'string'  ){
          efb_final_step.innerHTML = `
          <h3 class="efb fs-4 text-center">${efb_var.text.sentSuccessfully}</h3>
          <h3 class="efb  text-center">${efb_var.text.pWRedirect} <a class="efb text-darkb" href="${efb_attr_url_efb(res.data.m)}">${efb_var.text.orClickHere}</a></h3>
          `
          window.location.href = res.data.m;
          break;
        }
        // Use custom thank_you_message if set, otherwise use server response
        const surveyThankYou = valj_efb[0].thank_you_message && valj_efb[0].thank_you_message.thankYou ? valj_efb[0].thank_you_message.thankYou : res.data.m;
        efb_final_step.innerHTML = funTnxEfb('','', surveyThankYou);
        efb_smart_fill_done_efb(efb_final_step, form_id, res);
        if (res.data.survey_chart_type && res.data.survey_chart_type !== 'none' && res.data.survey_results && res.data.survey_results.length > 0) {
          if (typeof renderSurveyResultsChart === 'function') {
            renderSurveyResultsChart(res.data, efb_final_step, form_id);
          } else {
          }
        } else {
        }
        break;
      case 'subscribe':
        // Use thank_you_message values for subscribe success
        const subscribeThankYou = valj_efb[0].thank_you_message && valj_efb[0].thank_you_message.thankYou ? valj_efb[0].thank_you_message.thankYou : ajax_object_efm.text.YouSubscribed;
        efb_final_step.innerHTML = funTnxEfb('','', subscribeThankYou);
        efb_smart_fill_done_efb(efb_final_step, form_id, res);
        break;
      case 'register':
          // Use thank_you_message values for register success
          const registerThankYou = valj_efb[0].thank_you_message && valj_efb[0].thank_you_message.thankYou ? valj_efb[0].thank_you_message.thankYou : (res.data.m || efb_var.text.createAcountDoneM);
          if(res.data.hasOwnProperty('redirect_url') && typeof res.data.redirect_url === 'string' && res.data.redirect_url.length > 5 && res.data.redirect_url !== 'null'){
            efb_final_step.innerHTML = `
            <h3 class="efb fs-4 text-center">${registerThankYou}</h3>
            <h3 class="efb  text-center">${efb_var.text.pWRedirect} <a class="efb text-darkb" href="${efb_attr_url_efb(res.data.redirect_url)}">${efb_var.text.orClickHere}</a></h3>
            `
            window.location.href = res.data.redirect_url;
          }else{
            // PUB-03: this is the register case; the recovery branch here (and the phrase key it read, which never existed) was dead.
            efb_final_step.innerHTML = funTnxEfb('','',registerThankYou );
            efb_smart_fill_done_efb(efb_final_step, form_id, res);
          }
          break;
      case 'recovery':
        efb_final_step.innerHTML = `<div class="efb efb-recovery-success-card"><div class="efb efb-recovery-success-icon"><i class="efb bi-envelope"></i></div><p class="efb" style="color:var(--efb-resp-text);font-family:var(--efb-resp-font-family);font-size:var(--efb-resp-font-size);margin:0;">${res.data.m}</p></div>`;
      break;
      case 'login':

        if (res.data.m && typeof res.data.m === 'object' && res.data.m.state == true) {
          if(res.data.m.hasOwnProperty('redirect_url') && res.data.m.redirect_url.length>5){
            efb_final_step.innerHTML = `
            <h3 class="efb  text-center">${efb_var.text.pWRedirect} <a class="efb text-darkb" href="${efb_attr_url_efb(res.data.m.redirect_url)}">${efb_var.text.orClickHere}</a></h3>
            `
            window.location.href = res.data.m.redirect_url;

          }else{
            document.getElementById('body_efb_'+form_id).innerHTML = show_user_profile_emsFormBuilder(res.data.m, form_id);
            location.reload();
          }
        } else if(typeof res.data.m === 'string' && res.data.success == true){
          document.getElementById('body_efb_'+form_id).innerHTML = `
          <div class="efb efb-recovery-success-card">
              <div class="efb efb-recovery-success-icon"><i class="efb bi-envelope-check"></i></div>
              <p class="efb efb-login-error-msg" style="color:var(--efb-resp-text)">${res.data.m}</p>
          </div>
          `
        } else {
          const errorMsg = res.data.m && res.data.m.error ? res.data.m.error : (res.data.m || ajax_object_efm.text.error);
          efb_final_step.innerHTML = `
            <div class="efb" style="display:flex;flex-direction:column;align-items:center;text-align:center;font-family:var(--efb-resp-font-family);font-size:var(--efb-resp-font-size);">
              <!-- Error Message -->
              <div id="alertFinalStepEFB" class="efb" style="display:flex;flex-direction:column;align-items:center;margin-bottom:16px;">
                <h5 class="efb efb-login-error-title">${ajax_object_efm.text.error}</h5>
                <p class="efb efb-login-error-msg">${errorMsg}</p>
              </div>

              <!-- Recovery Link -->
              <button id="btn_Show_recovery_efb" type="button"
                class="efb efb-recovery-toggle-btn mb-2"
                onclick="Show_recovery_pass_efb()">
                <span>${ajax_object_efm.text.passwordRecovery}</span>
                <i id="icon_btn_Show_recovery_efb" class="efb bi-chevron-down"></i>
              </button>

              <!-- Recovery Form Section -->
              <div class="efb efb-recovery-section d-none" id="recoverySectionemsFormBuilder" style="text-align:center;">
                <div class="efb efb-recovery-section-icon">
                  <i class="efb bi-envelope"></i>
                </div>
                <p class="efb efb-recovery-section-text">${ajax_object_efm.text.servpss}</p>
                <input type="email" id="username_recovery_pass_efb"
                  class="efb efb-recovery-input mb-2"
                  placeholder="${ajax_object_efm.text.email || 'Email'}"
                  autocomplete="email">
                <button id="btn_recovery_pass_efb"
                  class="efb efb-recovery-send-btn"
                  data-id="1" disabled>
                  <i class="efb bi-send"></i>${ajax_object_efm.text.send}
                </button>
              </div>

              <!-- Back Button -->
              ${efb_error_prev_button_efb(valj_efb, `fun_prev_send(${form_id})`)}
            </div>`;
        }
        break;
      case "logout":
        location.reload();
        break;
    }

      if(stps>1 ){smoothy_scroll_postion_efb(id_body)}
      efb_focus_final_efb(form_id);
  } else {
    if(efb_final_step){efb_final_step.innerHTML = `<h3 class='efb emsFormBuilder text-center'><i class="efb nmsgefb bi-exclamation-triangle-fill text-center efb fs-3  text-center"></i></h1><h3 class="efb  text-center fs-3 text-muted">${ajax_object_efm.text.error}</h3> <span class="efb mb-2 efb fs-5"> ${res.data.m}</span>
    ${isSubmitAjaxError ? `<div class="efb efb-submit-error-badge-slot my-2 d-flex justify-content-center" id="efb-submit-error-badge-slot-${form_id}"></div>` : ``}
    <div class="efb m-1 d-flex flex-wrap justify-content-center">${isSubmitAjaxError && !res.data.efb_no_retry ? efb_retry_button_efb(valj_efb, form_id) : ''}${efb_error_prev_button_efb(valj_efb, `efb_hide_submit_ajax_badge_efb(${form_id}); ${btn_prev}; efb_focus_step_efb(${form_id}, document.getElementById('body_efb_${form_id}').dataset.currentstep)`)}</div></div>`;
      if (isSubmitAjaxError) { efb_show_submit_ajax_badge_efb(form_id); }
      // QA2-006: back online, the kept answers are sent again by themselves.
      if (res.data.efb_offline) window.addEventListener('online', () => { if (document.getElementById('efb_retry_' + form_id)) efb_retry_send_efb(form_id); }, { once: true });
      efb_focus_final_efb(form_id);
    }else{
      alert_message_efb(res.data.m,'',14,'warning');
    }
  }
}
/* F12b-C: every CAPTCHA box is drawn by EFBCaptcha (captcha-efb.js) with its own key and options; this name stays for
   add-ons and old snippets that call it. */
function loadCaptcha_efb() {
  if (window.EFBCaptcha && typeof window.EFBCaptcha.scan === 'function') window.EFBCaptcha.scan();
}

recaptchaExpiredEfb = (formId)=>{
  formId = formId==-1 ? -1 : Number(formId);
  const i = sendBack_emsFormBuilder_pub.findIndex(x => x.id_ == 'captcha_v2' && x.form_id == formId);
  if(i!=-1) sendBack_emsFormBuilder_pub.splice(i,1);

  if(formId==0 || formId==-1){
    const bdy = document.getElementById('body_tracker_emsFormBuilder');
    if(bdy){
      const btn = bdy.querySelector('#vaid_check_emsFormBuilder');
      if(btn){
        btn.classList.add('disabled');
      }
    }
  }else{
    updateStepButtonState_efb(formId);
  }
}

recaptchaErrorEfb = (formId) =>{
}

recaptchaSuccessEfb = (token, formid) => {
  formid = formid==-1 ? -1 : Number(formid);
  fun_sendBack_emsFormBuilder({ id_: 'captcha_v2', name: 'recaptcha', value: token ,form_id:formid, type:'captcha_v2' });
  if(formid==0 || formid==-1){
    const bdy = document.getElementById('body_tracker_emsFormBuilder');
    if(bdy){
      const btn = bdy.querySelector('#vaid_check_emsFormBuilder');
      if(btn){
        btn.classList.remove('disabled');
      }
    }
  }else{
    updateStepButtonState_efb(formid);
  }
}
function calPLenEfb(len) {
  if (len <= 5) { return 40;}
  else if (len <= 10) { return 20; }
  else if (len <= 50) { return 15; }
  else if (len <= 100) { return 9; }
  else if (len <= 300) { return 3; }
  else if (len <= 600) { return 1.5; }
  else if (len <= 1000) { return 1.2; }
  else { return 1.1; }
}
fun_text_forbiden_convert_efb=(value)=>{
 value= value.replaceAll("'", "@efb@sq#");
 value= value.replaceAll("`", "@efb@vq#");
 value= value.replaceAll(`"`, "@efb@dq#");
 value= value.replaceAll(`\t`, " ");
 value= value.replaceAll(`\b`, " ");
 value= value.replaceAll(`\r`, "@efb@nq#");
 value= value.replaceAll(`\n`, "@efb@nq#");
 value= value.replaceAll(`\r`, " ");
 return value;
}
show_msg_efb=(el)=>{ if(el){ el._efbSeq = (el._efbSeq || 0) + 1; el.style.display='block'; efb_msg_aria_efb(el, true); } }
hide_msg_efb=(el)=>{
  if(!el) return;
  const go = () => { el.style.display='none'; el.innerHTML=''; efb_msg_aria_efb(el, false); };
  // F16: a field left by pressing Send / Next: its box closes after the click, so the button does not move under the pointer.
  // Not when another script wrote a new message meanwhile (its own way, without show_msg_efb).
  if (window.EFBInline && EFBInline.busy && EFBInline.busy() && el.style.display === 'block') { const s = el._efbSeq = (el._efbSeq || 0) + 1, t0 = el.textContent; EFBInline.later(() => { if (el._efbSeq === s && el.textContent === t0) go(); }); return; }
  go();
}
/* ---------------------------------------------------------------- F16 accessibility and inline validation
 * Every field message goes through show_msg_efb() / hide_msg_efb() or efb_set_field_error_efb(): the field gets
 * aria-invalid and the message first in aria-describedby (EFBInline, inline-efb.js), and one sentence in the form's
 * live region (not while Next / Send lists the step's problems in the summary, not for a box that is its own alert).
 * Without inline-efb.js the messages show as before. */
let efb_bulk_efb = 0;
function efb_num_efb(n) { return window.EFBInline ? EFBInline.num(n) : String(n); }
function efb_rows_efb(fid) {
  const ob = typeof valj_efb_new !== 'undefined' && Array.isArray(valj_efb_new) ? valj_efb_new.find((x) => x && x.id == fid) : null;
  return ob && Array.isArray(ob.form_structer) ? ob.form_structer : [];
}
const efb_on_efb = (v) => v === true || v === 1 || v === '1';
/** The field a message box belongs to ({id}_-message → {id}_, else the group / select {id}_options). */
function efb_msg_field_efb(m) {
  if (!m || !m.id || !/-message$/.test(m.id)) return null;
  const base = m.id.slice(0, -8);
  const sc = (m.closest && m.closest('.body_efb')) || document;
  const q = (id) => { try { return sc.querySelector('#' + CSS.escape(id)); } catch (e) { return document.getElementById(id); } };
  const el = q(base);
  if (el && /^(INPUT|SELECT|TEXTAREA|BUTTON)$/.test(el.tagName)) return el;
  return q(base.replace(/_$/, '') + '_options') || null;
}
function efb_msg_aria_efb(m, on) {
  const I = window.EFBInline, el = I ? efb_msg_field_efb(m) : null;
  if (!el) return;
  if (!on) { I.clearError(el, { msgEl: m }); m._efbTxt = ''; if (el.dataset && el.dataset.efbVs === 's') el.dataset.efbVs = 'd'; return; }
  // F16-B: a field checked again while it is typed keeps the words it shows until it is left ("punish late").
  if (el.dataset && el.dataset.efbQuiet === '1' && m._efbTxt) m.textContent = m._efbTxt;
  const text = m.textContent;
  const say = efb_bulk_efb === 0 && m.getAttribute('role') !== 'alert' && text !== m._efbTxt;
  I.setError(el, text, { msgEl: m, announce: say, label: I.labelOf(m.closest('.body_efb') || document, I.fieldId(el)) });
  m._efbTxt = text;
  if (el.dataset && el.dataset.efbVs) el.dataset.efbVs = 's';
}
/** A field's error (input, select, textarea, or a choice of a group): text, aria-invalid, aria-describedby, announced. */
function efb_set_field_error_efb(el, msg, opts) {
  if (!el) return;
  const m = (opts && opts.msgEl) || document.getElementById(`${el.id}-message`) || document.getElementById(`${el.dataset && el.dataset.vid}_-message`);
  if (/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) && el.type !== 'radio' && el.type !== 'checkbox') el.className = colorBorderChangerEfb(el.className, 'border-danger');
  if (!m) { if (window.EFBInline) EFBInline.setError(el, msg, opts); return; }
  m.textContent = window.EFBInline ? EFBInline.plain(msg) : String(msg);
  show_msg_efb(m);
}
function efb_clear_field_error_efb(el) {
  if (!el) return;
  const m = document.getElementById(`${el.id}-message`) || document.getElementById(`${el.dataset && el.dataset.vid}_-message`);
  if (m) hide_msg_efb(m); else if (window.EFBInline) EFBInline.clearError(el);
}
/* F16-B: val_timing "blur" (Baymard): nothing while typing; the browser's change (leaving a changed field) checks it;
 * once its message shows, it is checked again 250 ms after each key and cleared as soon as it is right, while a new
 * kind of problem waits for the field to be left (efbQuiet); Next / Send check every field of the step. A field
 * passed with Tab only gets no "required" until Next / Send. Forms without the key keep the change timing. */
function efb_vt_on_efb(form_id) { return ((efb_rows_efb(form_id)[0] || {}).val_timing) === 'blur'; }
function efb_vt_bind_efb(el, form_id) {
  if (!el.dataset || el.dataset.efbVs || !efb_vt_on_efb(form_id) || !/^(INPUT|TEXTAREA)$/.test(el.tagName) || /^(radio|checkbox|file|hidden|range|color|submit)$/.test(el.type)) return;
  el.dataset.efbVs = 'p';
  let t = 0;
  el.addEventListener('input', () => {
    if (el.dataset.efbVs !== 's') { el.dataset.efbVs = 'd'; return; }
    clearTimeout(t);
    t = setTimeout(async () => {
      el.dataset.efbQuiet = '1';
      try { await handle_change_event_efb_v4(el, form_id); } finally { delete el.dataset.efbQuiet; }
      efb_vt_after_efb(el, form_id);
    }, 250);
  });
}
/** Blur timing: the green "right" border only on fields with a format to be right about (e-mail, URL, phone, a mask, a pattern, a range). */
function efb_vt_after_efb(el, form_id) {
  if (!el || !el.classList || !el.classList.contains('border-success') || !efb_vt_on_efb(form_id)) return;
  const r = efb_rows_efb(form_id).find((x) => x && x.id_ === (el.dataset && el.dataset.vid)) || {};
  const fmt = /^(email|url|tel)$/.test(el.type) || (el.dataset && (el.dataset.mask || el.dataset.maskPreset || el.dataset.num)) || r.pattern || r.pattern_b64 || Number(r.milen) > 0 || Number(r.mlen) > 0;
  if (!fmt) el.className = colorBorderChangerEfb(el.className, r.el_border_color || 'border-d');
}
/* F16-D: a step on screen: focus on its fieldset (its legend names it) and "Step 2 of 4" in the live region. */
function efb_focus_step_efb(form_id, step) {
  const body = document.getElementById('body_efb_' + form_id);
  const fs = body && body.querySelector(`[data-step="step-${step}-efb"]`);
  const total = Number(body && body.dataset.steps) || 1;
  if (!fs || !window.EFBInline || total < 2) return;
  EFBInline.focusStep(fs, String(efb_var.text.a11yStepNow || 'Step %1$s of %2$s').replace('%1$s', efb_num_efb(step)).replace('%2$s', efb_num_efb(total)));
}
/* F16-D: the final step after Send: focus on its heading (or on the step while it loads), never on the page. */
function efb_focus_final_efb(form_id) {
  const f = efb_get_final_step_efb(form_id, document.getElementById('body_efb_' + form_id));
  if (!f) return;
  try {
    const h = f.querySelector('h1, h2, h3, h4, h5, .efb-recovery-success-card p') || f;
    if (!h.hasAttribute('tabindex')) h.setAttribute('tabindex', '-1');
    h.classList.add('efb-step-h');
    h.focus({ preventScroll: true });
  } catch (e) { /* hidden, or not a real element */ }
}
/* F16-C: a refusal that names a field: the field shows the server's sentence. With err_summary the visitor goes back to
 * the field's step with the summary (true); otherwise the final step explains, as before, and Previous leads there. */
function efb_server_field_efb(form_id, d) {
  const id = d && d.field_id ? String(d.field_id) : '';
  const el = id ? (efb_get_by_id_in_form_efb(form_id, `${id}_`) || efb_get_by_id_in_form_efb(form_id, `${id}_options`)) : null;
  if (!el || !window.EFBInline) return false;
  const own = EFBInline.labelOf(document.getElementById('body_efb_' + form_id), id), said = EFBInline.plain(d.m);
  const text = own && said.indexOf(own + ': ') === 0 ? said.slice(own.length + 2) : said; // at the field its name is known
  const m = efb_get_by_id_in_form_efb(form_id, `${id}_-message`);
  if (text && !(m && m.style.display === 'block' && m.textContent)) efb_set_field_error_efb(el, text, { msgEl: m });
  const sum = efb_on_efb((efb_rows_efb(form_id)[0] || {}).err_summary);
  // P2 close-ux (decision 22): a field rule refusal (efb_field_*: a value already used, a pattern, …) goes back to the
  // field's step with the sentence at the field, the answers kept, instead of the error view with "Previous".
  const rule = typeof d.code === 'string' && d.code.indexOf('efb_field_') === 0;
  if (!sum && !rule) return false;
  const row = efb_rows_efb(form_id).find((x) => x && x.id_ === id);
  efb_go_to_step_direct(form_id, row && row.step ? Number(row.step) : 1);
  const body = document.getElementById('body_efb_' + form_id);
  if (sum) EFBInline.summary(body, [{ id: id, label: EFBInline.labelOf(body, id), message: (m && m.textContent) || text }], { box: body.querySelector('.efb-errsum') });
  else setTimeout(() => { const t = efb_field_target_efb(form_id, id) || el; try { t.scrollIntoView({ block: 'center' }); } catch (e) {} try { t.focus({ preventScroll: true }); } catch (e) {} }, 150);
  return true;
}
/* QA r6 G3-1: an empty form is refused beside the form (summary, note by Send, focus), values kept. False: no EFBInline. */
function efb_empty_form_inline_efb(form_id, msg) {
  const body = document.getElementById('body_efb_' + form_id), I = window.EFBInline;
  if (!body || !I || typeof efb_go_to_step_direct !== 'function') return false;
  // after the Send handler, which shows the last step and hides Send
  setTimeout(() => efb_empty_form_show_efb(form_id, body, I, I.plain(msg)), 0);
  return true;
}
function efb_empty_form_show_efb(form_id, body, I, msg) {
  const rows = efb_rows_efb(form_id);
  let first = null, t = null, at = 0;
  for (const r of rows) {
    if (!r || !r.id_ || !r.step || /^(step|option|html|heading|link|section|hiddenField)$/.test(r.type)) continue;
    if (at !== Number(r.step)) efb_go_to_step_direct(form_id, (at = Number(r.step)));
    t = I.target(body, r.id_);
    if (t && /^(INPUT|SELECT|TEXTAREA|BUTTON)$/.test(t.tagName) && !t.disabled && t.offsetParent !== null) { first = r; break; }
    t = null;
  }
  if (!first) efb_go_to_step_direct(form_id, Number((rows[0] || {}).steps) || 1);
  const box = I.summary(body, [{ id: first ? first.id_ : 'body_efb_' + form_id, label: '', message: msg }], { box: body.querySelector('.efb-errsum'), focus: false });
  if (box) box.dataset.efbEmpty = '1';
  const btn = [efb_find_in_form_efb(form_id, '#btn_send_efb', body), efb_find_in_form_efb(form_id, '#next_efb', body)].find((b) => b && !b.classList.contains('d-none'));
  const zone = btn && (btn.closest('[data-tag="buttonNav"]') || btn.parentElement);
  let note = body.querySelector('.efb-send-note');
  if (zone) {
    if (!note) { note = document.createElement('p'); note.id = 'efb-send-note-' + form_id; note.className = 'efb efb-send-note d-flex gap-1 fs-6 my-2 mx-3 ' + ((rows[0] || {}).btns_align || 'justify-content-center'); note.style.color = '#b3261e'; note.setAttribute('role', 'status'); }
    note.innerHTML = '<i class="efb bi-exclamation-triangle-fill" aria-hidden="true"></i> <span dir="auto"></span>';
    note.lastChild.textContent = msg;
    zone.after(note);
    btn.setAttribute('aria-describedby', note.id);
  }
  body.addEventListener('input', () => { if (note) note.remove(); if (btn) btn.removeAttribute('aria-describedby'); if (box && box.dataset.efbEmpty) { delete box.dataset.efbEmpty; I.hideSummary(body, box); } }, { once: true });
  setTimeout(() => {
    try { (box || body).scrollIntoView({ block: 'start', behavior: 'auto' }); } catch (e) {}
    const f = t || box;
    if (f) try { f.focus({ preventScroll: true }); } catch (e) { f.focus(); }
  }, 150);
}
/* F16-D (§4.4): a field hidden by logic loses its error and its summary line; focus inside it goes to its step. */
function efb_field_hidden_efb(id) {
  const w = document.getElementById(id), m = document.getElementById(`${id}_-message`);
  if (m && m.style.display === 'block') hide_msg_efb(m);
  if (w && w.contains(document.activeElement)) { const fs = w.closest('fieldset'); if (fs) { if (!fs.hasAttribute('tabindex')) fs.setAttribute('tabindex', '-1'); fs.focus({ preventScroll: true }); } }
}
/* F16-G: no warning where the answers are kept anyway (the offline add-on with AfLnFrm). */
function efb_unsaved_off_efb(form_id) { return efb_on_efb((efb_rows_efb(form_id)[0] || {}).AfLnFrm) && typeof efb_offline_addon_active_efb === 'function' && efb_offline_addon_active_efb(); }
function efb_unsaved_clean_efb(form_id) { const b = document.getElementById('body_efb_' + form_id); if (b && window.EFBInline) EFBInline.clean(b, true); }
/** The form's polite live region (efb-live-{id}, rendered at the start of the form). */
function efb_announce_efb(form_id, text) {
  if (window.EFBInline) EFBInline.announce(document.getElementById('body_efb_' + form_id) || document, text);
}
/** The element to focus for a field (its input, the chosen / first choice, the select, a file button). */
function efb_field_target_efb(form_id, id_) {
  return window.EFBInline ? EFBInline.target(document.getElementById('body_efb_' + form_id) || document, id_) : efb_get_by_id_in_form_efb(form_id, `${id_}_`);
}
remove_ttmsg_efb=(id)=>{
  const m=document.getElementById(`${id}_-message`);
  hide_msg_efb(m);
}
change_url_back_persia_pay_efb=()=>{
  // Only what a link or the bank added: with plain permalinks the rest names the page (?page_id=5).
  const u = new URL(document.URL), had = u.search;
  ['track','sc','user','Authority','Status'].forEach((k)=>u.searchParams.delete(k));
  if(had && u.search!==had)history.pushState({'page_id': 1},`${document.title} !`, u.href);
}
window.addEventListener("popstate",e=>{
  // A #anchor link (the theme's skip link, say) pops a null or object state.
  if (typeof e.state !== 'string' || e.state.search('EFBstep-') ==-1) return
    Number(e.state.slice(8)) <= Number(current_s_efb)  ? prev_btn_efb() :jQuery("#next_efb").trigger('click');
 })
 /* F08-D: the old iefb / sefb / defb / hefb / vefb parameters are gone (they never ran on a rendered form,
    indexed the wrong row and could enable a disabled field). URL prefill is now EFBSmart.applyPrefill(): only
    fields whose owner gave them a prefill_key (smart-tags-efb.js). */
 /* F05: a booking choice the visitor picks: closed by its date (ISO, the visitor's today) or with no place left (the
    numbers forms/session/prepare gave, else the form's). The sentences are the phrases bkXpM_ / bkFlM_. Only a choice is
    checked: a text field of a booking form is not a choice (it used to answer "Row not Found!" and drop the answer). */
 fun_booking_avilable =(el)=>{
  let r =[true,''];
  let id = el.id;
  if(el.type=='select' || el.type=='select-one'){
    const o = el.options[el.selectedIndex];
    id = o && o.dataset ? o.dataset.id : '';
  }
  const form_id = el.dataset && el.dataset.formid ? el.dataset.formid : 0;
  let rows = valj_efb;
  try { if (form_id && typeof get_structure_by_form_id_efb === 'function') rows = get_structure_by_form_id_efb(form_id) || valj_efb; } catch (e) {}
  const row = rows.find(x=>x && x.id_==id);
  if(!row || row.type !== 'option') return r;
  const uncheck =()=>{ if(el.type=="radio" || el.type=="checkbox") el.checked=false; };
  const t = (k, fb) => (efb_var && efb_var.text && efb_var.text[k] ? efb_var.text[k] : fb);
  const label = String(row.value || '');
  const d = new Date();
  const today = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  if (row.hasOwnProperty('dateExp') && /^\d{4}-\d{2}-\d{2}$/.test(String(row.dateExp)) && String(row.dateExp) < today) {
    uncheck();
    return [false, t('bkXpM_', 'We are sorry, the booking time for the %s option has expired. Please choose from the other available options.').replace('%s', '\u2068' + label + '\u2069')];
  }
  const stock = window.EfbChoices && window.EfbChoices._state.stock[String(form_id)];
  const left = stock && Object.prototype.hasOwnProperty.call(stock, row.id_) ? Number(stock[row.id_])
    : (row.hasOwnProperty('mlen') && /^\d+$/.test(String(row.mlen)) ? Number(row.mlen) - Number(row.registered_count || 0) : Infinity);
  if (left <= 0) {
    uncheck();
    return [false, t('bkFlM_', 'We are sorry, the %s option is currently at full capacity. Please choose from the other available options.').replace('%s', '\u2068' + label + '\u2069')];
  }
  return r;
 }
efb_refresh_nonce=async(sid, fid)=>{
  try {
    // The sid is sent so the server can slide a still-open session forward, but
    // it is no longer required: on a page-cached site the sid is frozen into the
    // stored HTML together with the nonce and has expired by the time a refresh
    // is needed, which is exactly when this has to work.
    const session_id = sid || (typeof efb_var !== 'undefined' && efb_var.sid) || '';
    const headers = {};
    if (session_id) headers['sid'] = session_id;
    if (fid) headers['form-id'] = fid;
    const r = await fetch(efb_var.rest_url+'Emsfb/v1/nonce/refresh',{method:'GET',credentials:'same-origin',cache:'no-store',headers:headers});
    if(r.ok){
      const d = await efb_json_efb(r);
      if(d && d.nonce){
        try { efb_var.nonce = d.nonce; } catch (e) {}
        // Share the fresh token with the Human Shield client, which reads its
        // own copy and would otherwise keep replaying the dead one.
        try { if (window.EFBHumanShield) window.EFBHumanShield.wpRestNonce = d.nonce; } catch(e){}
        return d.nonce;
      }
    }
  } catch(e){}
  return false;
}
function efb_report_submit_ajax_error_efb(error, details = {}) {
  if (window.EFBRequestHealth) window.EFBRequestHealth.report('form', details.status || 0);
  const panel = efb_get_error_panel_efb(); // administrators only (see check_error_console_efb)
  if (!panel || typeof panel.log !== 'function') return;
  const f = Object.assign({ cause: 'rejected', status: details.status || 0, code: '', serverMessage: '', visitorText: error && error.message ? error.message : '' }, details.failure || {});
  f.at = Date.now();
  try { f.timeLabel = new Date(f.at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); } catch (e) { f.timeLabel = ''; }
  f.formId = details.formId || details.form_id || null;
  f.page = location.pathname;
  const parseList = (v) => { try { const l = typeof v === 'string' ? JSON.parse(v) : v; return Array.isArray(l) ? l : []; } catch (e) { return []; } };
  /* The cache is named only with evidence: an expired token or context that
     came from the page itself (no live runtime context), a page cache plugin
     that is active, and a page that did not tell the caches to skip it. */
  const pageCaches = parseList(ajax_object_efm && ajax_object_efm.cache_plugins);
  if ((f.cause === 'stale_token' || f.cause === 'stale_context') && f.legacy && pageCaches.length && !(ajax_object_efm && Number(ajax_object_efm.cache_bypassed) === 1)) {
    f.cachePlugin = pageCaches[0] && pageCaches[0].name ? pageCaches[0].name : '';
  }
  f.visitorText = efb_plain_text_efb(f.visitorText);
  f.serverMessage = efb_plain_text_efb(f.serverMessage);
  if (f.cause === 'blocked') {
    if (f.shape === 'challenge') {
      f.challenge = true; // Cloudflare answered with a challenge page (cf-mitigated)
    } else {
      // Only plugins that run a firewall can refuse a request with 403.
      const firewalls = ['wordfence', 'better-wp-security', 'all-in-one-wp-security-and-firewall', 'shield-security', 'sucuri-scanner', 'bbq-firewall', 'wp-cerber', 'bulletproof-security'];
      const sec = parseList(ajax_object_efm && ajax_object_efm.security_plugins).filter(p => p && p.name && firewalls.includes(String(p.slug || '')));
      if (sec.length) f.securityPlugin = sec[0].name;
    }
  }
  panel.log(f.visitorText || 'Form submission failed', {
    source: 'efb-submit',
    type: 'plugin',
    name: 'Easy Form Builder',
    captureStack: false,
    showBadge: true,
    context: 'submissionAjax',
    formId: f.formId,
    failure: f
  });
}
/* Every answer of the server is read here: a theme or a plugin may print text or a PHP message around the JSON. */
async function efb_json_efb(r) {
  if (typeof r.text !== 'function') return r.json();
  const t = await r.text();
  try { return JSON.parse(t); } catch (e) {
    // The longest complete object in the text is the answer.
    let best = '';
    for (let i = t.indexOf('{"'), n = 0; i > -1 && n < 50; n++) {
      let k = i, deep = 0, text = false;
      for (; k < t.length; k++) {
        const c = t[k];
        if (text) { if (c === '\\') k++; else if (c === '"') text = false; } else if (c === '"') text = true; else if (c === '{') deep++; else if (c === '}' && !--deep) break;
      }
      const s = t.slice(i, k + 1);
      try { JSON.parse(s); if (s.length > best.length) best = s; i = k; } catch (x) { /* not here */ }
      i = t.indexOf('{"', i + 1);
    }
    if (best) return JSON.parse(best);
    throw e;
  }
}
// Only explicit token errors are safe to replay. A generic 403 may be a security veto.
async function efb_is_nonce_error_efb(response) {
  if (response.status !== 403) return false;
  try {
    const data = await efb_json_efb(response.clone());
    return ['rest_cookie_invalid_nonce', 'efb_nonce_expired', 'efb_nonce_missing'].includes(data.code);
  } catch (e) { return false; }
}
// The message an EFB endpoint (or an add-on such as Human Shield) put in a refusal:
// {success:false, data:{m:'...'}}. Empty when the body is not that shape.
async function efb_response_message_efb(response) {
  try {
    const data = await efb_json_efb(response.clone());
    const m = data && data.data && data.data.m;
    return typeof m === 'string' && m.trim() ? m : '';
  } catch (e) { return ''; }
}
/* Phrases from text_efb() arrive HTML-escaped (esc_html__), which is right for
 * innerHTML but shows "&#039;" when a phrase is used as plain text. */
function efb_plain_text_efb(s) {
  try { const ta = document.createElement('textarea'); ta.innerHTML = String(s == null ? '' : s); return ta.value; } catch (e) { return String(s == null ? '' : s); }
}
/* What a refused response says about itself: HTTP status, the EFB or WordPress
 * error code, an EFB message written for visitors (data.m) and the body's shape.
 * Never the raw body: a firewall page or a stack trace is not for visitors. */
async function efb_response_info_efb(response) {
  const info = { status: response ? response.status : 0, code: '', m: '', shape: 'none' };
  if (!response) return info;
  try { if (response.headers && response.headers.get('cf-mitigated')) { info.shape = 'challenge'; return info; } } catch (e) {}
  let d = null;
  try { d = await efb_json_efb(response.clone()); } catch (e) {
    try { info.shape = /html/i.test(response.headers.get('Content-Type') || '') ? 'html' : 'none'; } catch (e2) {}
    return info;
  }
  if (d && d.data && typeof d.data === 'object') {
    if (typeof d.data.m === 'string' && d.data.m.trim()) { info.m = d.data.m; info.shape = 'efb'; }
    if (typeof d.data.code === 'string') info.code = d.data.code;
  }
  if (!info.code && d && typeof d.code === 'string') { info.code = d.code; if (info.shape === 'none') info.shape = 'wp'; }
  return info;
}
/* The cause of a failed public request, from what the response proves. A cache
 * plugin is never the cause here: in runtime mode the nonce and session come
 * live from forms/session/prepare, not from the (possibly cached) page. */
function efb_failure_cause_efb(info) {
  const s = info ? Number(info.status) || 0 : 0, c = info ? String(info.code || '') : '';
  if (!s) return 'unknown_outcome';
  // F11: the form gate (closed, not open yet, full, per-person limit, role) says it in its own words.
  if (['efb_form_pending', 'efb_form_closed', 'efb_form_full', 'efb_limit_reached', 'efb_role_denied', 'efb_form_outside_hours', 'efb_access_required', 'efb_time_up'].includes(c)) {
    if (c === 'efb_form_full' && typeof document !== 'undefined') document.querySelectorAll('.efb-gate-left').forEach((e) => e.remove()); // QA2-016: no "1 place left" over "full"
    return 'form_gate';
  }
  // The X-WP-Nonce header never arrived: a proxy, firewall or security plugin removed it.
  if (c === 'efb_nonce_missing') return 'blocked';
  if (['rest_cookie_invalid_nonce', 'efb_nonce_expired'].includes(c)) return 'stale_token';
  if (c === 'efb_context_expired') return 'stale_context';
  if (c === 'efb_identity_changed') return 'identity_changed';
  if (/human_shield/.test(c)) return 'server_refusal';
  if (s >= 500) {
    if (/^efb_.*(storage|save|insert)/.test(c) || (info.shape === 'efb' && !c)) return 'server_failed';
    if (info.shape === 'efb' || /^efb_/.test(c)) return 'server_refusal';
    return 'server_error'; // a PHP fatal or a proxy error page: the outcome is unknown
  }
  if (info.shape === 'efb') return 'server_refusal';
  if (s === 401 || ['rest_not_logged_in', 'rest_forbidden', 'rest_disabled', 'rest_cannot_access', 'rest_login_required'].includes(c)) return 'closed';
  if (s === 429) return 'rate_limited';
  if (s === 413) return 'too_large';
  if (s === 403) return 'blocked';
  return 'rejected';
}
/* One or two plain sentences for the visitor: what happened and the one thing to do. */
function efb_visitor_text_efb(cause, info) {
  const t = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.text) ? ajax_object_efm.text : {};
  const status = info && info.status ? Number(info.status) : 0;
  const withCode = (str) => String(str).replace('%d', String(status));
  switch (cause) {
    case 'stale_token': return t.nonceExpired || 'Your session has expired. Please refresh the page and try again.';
    case 'stale_context': return t.formExpiredSendAgain || 'The form expired while this page was open. It has been renewed, so please send it again. Your answers are kept.';
    case 'identity_changed': return t.loginChangedSendAgain || 'You signed in or out in another tab. Please send the form again.';
    case 'form_gate':
    case 'server_refusal':
    case 'server_failed': if (info && info.m) return info.m; break;
    case 'closed': return t.formsClosed || 'This website is not accepting forms from visitors right now. Please contact the site owner.';
    case 'rate_limited': return (info && info.m) || t.tooManyRequests || 'Too many requests. Please try again shortly.';
    case 'too_large': return t.formTooLarge || 'The form is too large to send, usually because of an attached file or a signature. Use a smaller file and try again.';
    case 'blocked': return t.requestBlocked || "The website's security settings blocked this form. Please try again in a few minutes. If it happens again, contact the site owner.";
    case 'server_error':
    case 'bad_answer':
    case 'unknown_outcome': return t.noAnswerCheckFirst || 'The connection was interrupted, so we could not confirm that your form arrived. If you did not receive a confirmation, please send it again.';
  }
  return withCode(t.formNotSentCode || 'The form could not be sent (error %d). Your answers are kept. Please try again later.');
}
/* Same causes for the confirmation-code lookup and the reply box, which are
 * requests rather than forms: no answer means "try again", not "check first". */
function efb_request_text_efb(cause, info) {
  const t = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.text) ? ajax_object_efm.text : {};
  if (cause === 'unknown_outcome') return t.noAnswerRetry || 'No answer from the website. Please check your connection and try again.';
  // The server's own text already says to refresh; these requests are not re-prepared in place.
  if ((cause === 'stale_context' || cause === 'identity_changed') && info && info.m) return info.m;
  if (cause === 'stale_context' || cause === 'identity_changed') return t.nonceExpired || 'Your session has expired. Please refresh the page and try again.';
  if (cause === 'rejected' || ((cause === 'server_refusal' || cause === 'server_failed') && !(info && info.m))) {
    return String(t.requestFailedCode || 'Your request could not be completed (error %d). Please try again later.').replace('%d', String(info && info.status ? info.status : 0));
  }
  return efb_visitor_text_efb(cause, info);
}
/* Turns a refused response into an Error whose message is already the visitor text. */
async function efb_request_error_efb(response) {
  const info = await efb_response_info_efb(response);
  const cause = efb_failure_cause_efb(info);
  if ((cause === 'stale_context' || cause === 'identity_changed') && window.EFBRuntime && typeof window.EFBRuntime.reset === 'function') window.EFBRuntime.reset(0);
  const error = new Error(efb_request_text_efb(cause, info));
  error.status = response.status;
  error.code = info.code;
  error.efb_visitor_text = true;
  return error;
}
/* F10-D: "public" when this page holds the view of the form every visitor shares (a page the site keeps in a page
 * cache: only the fields shown to all); the server then checks the submit against that view. '' otherwise. */
function efb_vis_view_efb(form_id) {
  try {
    const v = typeof get_structure_by_form_id_efb === 'function' ? get_structure_by_form_id_efb(form_id) : null;
    return v && v[0] && v[0].vis_view === 'public' ? 'public' : '';
  } catch (e) { return ''; }
}
async function efb_fetch_public_request_efb(url, options, operation, sid, fid) {
  try {
    options=Object.assign({},options,{cache:'no-store',credentials:'same-origin',signal:typeof AbortSignal!=='undefined' && AbortSignal.timeout ? AbortSignal.timeout(45000) : undefined});
    if (efb_vis_view_efb(fid)) { const vh = new Headers(options.headers); vh.set('X-EFB-Vis-View', 'public'); options = Object.assign({}, options, { headers: vh }); }
    if (window.EFBRuntime) {
      const runtime=await window.EFBRuntime.prepare(Number(fid)||0);
      const headers=new Headers(options.headers); headers.set('X-WP-Nonce',runtime.nonce); headers.set('sid',runtime.sid);
      options=Object.assign({},options,{headers});
    }
    let response = await fetch(url, options);
    if (await efb_is_nonce_error_efb(response)) {
      const fresh = await efb_refresh_nonce(sid, fid);
      if (fresh) {
        const headers = new Headers(options.headers);
        headers.set('X-WP-Nonce', fresh);
        response = await fetch(url, Object.assign({}, options, { headers }));
      }
    }
    if (!response.ok && window.EFBRequestHealth) window.EFBRequestHealth.report(operation, response.status);
    return response;
  } catch (error) {
    if (window.EFBRequestHealth) window.EFBRequestHealth.report(operation, error.status || 0);
    /* A refusal from forms/session/prepare (expired context, login changed, login
       required) carries a code: say that, not "no answer from the website", and
       drop the refused context so a reload is not the only way out. */
    if (error && error.code && !error.efb_visitor_text) {
      const info = { status: error.status || 0, code: error.code, m: error.message || '', shape: 'efb' };
      const cause = efb_failure_cause_efb(info);
      if ((cause === 'stale_context' || cause === 'identity_changed') && window.EFBRuntime && typeof window.EFBRuntime.reset === 'function') window.EFBRuntime.reset(Number(fid) || 0);
      error.message = efb_request_text_efb(cause, info);
      error.efb_visitor_text = true;
    }
    throw error;
  }
}
 post_api_forms_efb=async(data,form_id)=>{
    let runtime;
    if (efb_vis_view_efb(form_id)) data.vis_view = 'public'; // F10-D
    // F11-E: the saved answers this submission completes (emptied on the server once it is stored).
    try { const dt = sessionStorage.getItem('efb_draft_' + Number(form_id)); if (dt && /^[a-f0-9]{64}$/.test(dt)) data.draft_token = dt; } catch (e) {}
    // Review 2 S25: a timed form's signed start token (form-access-efb.js), so no cookie is needed.
    if (window.EFBAccess && typeof window.EFBAccess.tlToken === 'function') { const tl = window.EFBAccess.tlToken(Number(form_id)); if (tl) data.tl_token = tl; }
    // F12: a reCAPTCHA v3 form asks Google for a fresh token right before sending (it lives two minutes); none in 10 s:
    // not sent, the visitor reads the CAPTCHA message. "valid" is out of the request's fingerprint, so a retry is no 409.
    if (window.EFBCaptcha && typeof window.EFBCaptcha.beforeSend === 'function') {
      let capOk = true;
      try { capOk = await window.EFBCaptcha.beforeSend(data, Number(form_id) || 0); } catch (e) { capOk = false; }
      if (!capOk) {
        await response_fill_form_efb({ success: false, data: { success: false, m: efb_captcha_noload_efb(document.querySelector('.efb-captcha[data-formid="' + Number(form_id) + '"]')) || (typeof efb_var !== 'undefined' && efb_var && efb_var.text && efb_var.text.errorCaptcha) || 'Please complete the security check.' } }, form_id);
        return;
      }
    }
    try {
      if (window.EFBRuntime) runtime=await window.EFBRuntime.decorate(data,Number(form_id)||0,'form');
    } catch (error) {
      // prepare refused the form context itself (expired, login changed, login required...).
      const info={status:error.status||0,code:error.code||'',m:error.message||'',shape:'efb'};
      const cause=efb_failure_cause_efb(info);
      if ((cause==='stale_context' || cause==='identity_changed') && window.EFBRuntime && typeof window.EFBRuntime.reset==='function') window.EFBRuntime.reset(Number(form_id)||0);
      if (cause==='identity_changed') efb_files_again_efb(form_id);
      const visitorText=efb_visitor_text_efb(cause,info);
      efb_report_submit_ajax_error_efb(new Error(visitorText),{status:error.status||0,formId:form_id,failure:{cause,status:error.status||0,code:info.code,serverMessage:info.m,visitorText,step:'prepare'}});
      await response_fill_form_efb({success:false,data:{success:false,m:visitorText,efb_ajax_submission_error:true,efb_no_retry:cause==='form_gate'}},form_id);
      return;
    }
    const url = efb_var.rest_url+'Emsfb/v1/forms/message/add';
    const efbForce403Test = false; // Set to true to force a 403 response for testing nonce refresh flow
    const headers = new Headers({
     'Content-Type': 'application/json',
     'X-WP-Nonce': efbForce403Test ? 'efb-force-403-test' : (runtime ? runtime.nonce : efb_var.nonce),
     'form-id': form_id ? form_id : 0,
     'sid': efbForce403Test ? 'efb-force-403-test' : (data.sid ? data.sid : ''),
    });

    const jsonData = JSON.stringify(data);

    const requestOptions = {
      method: 'POST',
      headers,
      body: jsonData,
      cache: 'no-store', credentials: 'same-origin',
      signal: typeof AbortSignal!=='undefined' && AbortSignal.timeout ? AbortSignal.timeout(45000) : undefined,
    };

  let refreshed = false;
  try {
    let response = await fetch(url, requestOptions);
    if (await efb_is_nonce_error_efb(response)) {
      refreshed = await efb_refresh_nonce(data && data.sid ? data.sid : '', form_id);

      if (refreshed) {
        const retryHeaders = new Headers({
          'Content-Type': 'application/json',
          'X-WP-Nonce': efbForce403Test ? 'efb-force-403-test' : refreshed,
          'form-id': form_id ? form_id : 0,
          'sid': efbForce403Test ? 'efb-force-403-test' : (data.sid ? data.sid : ''),
        });
        response = await fetch(url, Object.assign({},requestOptions,{headers:retryHeaders}));
      }
    }
    if (!response.ok) {
      const info = await efb_response_info_efb(response);
      let cause = efb_failure_cause_efb(info);
      // A fresh nonce was issued and still refused: something on the way strips the header or the cookies.
      if (cause === 'stale_token' && refreshed) cause = 'blocked';
      if (cause === 'unknown_outcome' || cause === 'server_error') {
        // No EFB answer (a 5xx page, a proxy timeout): the entry may or may not
        // be saved, so the catch below asks the server before saying anything.
        const requestError = new Error(`HTTP ${response.status}`);
        requestError.status = response.status;
        throw requestError;
      }
      if ((cause === 'stale_context' || cause === 'identity_changed') && window.EFBRuntime && typeof window.EFBRuntime.reset === 'function') {
        // Without this the next "send" reused the refused context for 4 minutes.
        window.EFBRuntime.reset(Number(form_id) || 0);
      }
      if (cause === 'identity_changed') efb_files_again_efb(form_id);
      const visitorText = efb_visitor_text_efb(cause, info);
      efb_report_submit_ajax_error_efb(new Error(visitorText), { status: response.status, url, formId: form_id, failure: { cause, status: response.status, code: info.code, serverMessage: info.m, visitorText, shape: info.shape, legacy: !runtime || !!runtime.legacy } });
      await response_fill_form_efb({ success: false, data: { success: false, m: visitorText, efb_ajax_submission_error: true, efb_no_retry: cause === 'form_gate' } }, form_id);
      return;
    }
    let responseData;
    try { responseData = await efb_json_efb(response); } catch (parseError) {
      // A 2xx whose body is not JSON: PHP notices or another plugin printed before the answer.
      const unreadable = new Error('Unreadable answer (HTTP ' + response.status + ')');
      unreadable.status = response.status; unreadable.efb_bad_answer = true;
      throw unreadable;
    }
	if (window.EFBRuntime && responseData?.data?.success === true) window.EFBRuntime.complete(Number(form_id)||0,'form');
    if (responseData?.data?.success === true) { try { sessionStorage.removeItem('efb_draft_' + Number(form_id)); } catch (e) {} if (typeof efb_partial_stop_efb === 'function') efb_partial_stop_efb(form_id); if (window.EFBAccess && typeof window.EFBAccess.tlDone === 'function') window.EFBAccess.tlDone(form_id); }

    if (data.pay && responseData?.data?.success === false && window.EFBPay && window.EFBPay.refused(responseData.data, form_id)) return;
    await response_fill_form_efb(responseData, form_id);
    if (localStorage.getItem('sendback')) localStorage.removeItem('sendback');
    try { localStorage.removeItem('sendback_t'); } catch (e) {}
  } catch (error) {
    if (runtime && (data.type==='form' || (data.type==='payment' && !data.payid))) {
      const saved=await window.EFBRuntime.resolve(data,Number(form_id)||0,'form');
      if (saved) {
        window.EFBRuntime.complete(Number(form_id)||0,'form');
        await response_fill_form_efb(saved,form_id);
        return;
      }
    }
    /* No answer, a timeout, or a 5xx without an EFB message. "jQuery" was never
       the cause; say what is known: the outcome could not be confirmed. */
    const failureMessage=runtime && (!error.status || error.status>=500 || error.efb_bad_answer) && typeof efb_request_health!=='undefined' && efb_request_health.unknown_message
      ? efb_request_health.unknown_message
      : efb_visitor_text_efb('unknown_outcome',{status:error.status||0});
    const outcomeCause = error && error.efb_bad_answer ? 'bad_answer' : (error && error.status >= 500 ? 'server_error' : 'unknown_outcome');
    efb_report_submit_ajax_error_efb(error, { status: error.status || 0, url, formId: form_id, failure: { cause: outcomeCause, status: error.status || 0, code: '', serverMessage: '', visitorText: failureMessage, legacy: !runtime || !!runtime.legacy } });
    await response_fill_form_efb({ success: false, data: { success: false, m: failureMessage, efb_ajax_submission_error: true } }, form_id);
  }
  bdy = document.getElementById('body_efb_'+form_id);
  if(bdy){
    const steps = bdy.dataset.steps ? Number(bdy.dataset.steps) : 1;
    if(steps==1){ return; }
    const prev_efb = bdy.querySelector('#prev_efb');
    const next_efb = bdy.querySelector('next_efb');
    if(prev_efb && prev_efb.classList.contains('d-none')==false){prev_efb.classList.add('d-none')}
    if(next_efb && next_efb.classList.contains('d-none')==false){next_efb.classList.add('d-none')}
  }
}
post_api_tracker_check_efb=(data,innrBtn)=>{
  const url = efb_var.rest_url+'Emsfb/v1/forms/response/get';
  const headers = new Headers({
    'Content-Type': 'application/json',
    'X-WP-Nonce': efb_var.nonce,
    'form-id': data.id ? data.id : 0,
    'sid':efb_var.sid ? efb_var.sid : '',
  });
  const jsonData = JSON.stringify(data);
  const requestOptions = {
    method: 'POST',
    headers,
    body: jsonData,
  };
  efb_fetch_public_request_efb(url, requestOptions, 'tracker', efb_var.sid || '', data.id || 0)
  .then(async response => {
    if (!response.ok) {
      throw await efb_request_error_efb(response);
    }
    return efb_json_efb(response);
  })
  .then(responseData => {
    if (document.getElementById('vaid_check_emsFormBuilder')) {
      document.getElementById('vaid_check_emsFormBuilder').innerHTML = innrBtn;
      document.getElementById('vaid_check_emsFormBuilder').classList.toggle('disabled');
    }
    /* The Response Box renderer reads this scope while it is being created,
       so store it before rendering. The token is issued by the server only
       after this tracking code successfully opened this ticket. */
    if (responseData && responseData.data && responseData.data.success === true) {
      efb_var.nonce_msg = responseData.data.nonce_msg;
      efb_var.msg_id = responseData.data.id;
      efb_var.response_upload_token = responseData.data.response_upload_token || '';
      // F12b D3: the reply box's own CAPTCHA (server markup, context reply_{id}); '' when not asked for.
      efb_var.reply_captcha = typeof responseData.data.reply_captcha === 'string' ? responseData.data.reply_captcha : '';
      if (window.EFBRuntime) window.EFBRuntime.rememberTicket(responseData.data);
    }
    if (!(responseData && responseData.data && responseData.data.success === true)) efb_reset_tracker_captcha_efb();
    response_Valid_tracker_efb(responseData);
  })
  .catch(error => {
    if (document.getElementById('vaid_check_emsFormBuilder')) {
      document.getElementById('vaid_check_emsFormBuilder').innerHTML = innrBtn;
      document.getElementById('vaid_check_emsFormBuilder').classList.toggle('disabled');
    }
    efb_reset_tracker_captcha_efb();
    // Never a raw "Network response was not ok" or a JSON parse error.
    const trackerText = error && error.efb_visitor_text ? error.message : efb_request_text_efb('unknown_outcome', { status: 0 });
    response_Valid_tracker_efb({ success: false, data: { success: false, m: trackerText } });
  });
}
/* A reCAPTCHA token is good for one verification only, and the server now
   checks the one sent with each lookup. After a lookup that did not open a
   ticket, clear the widget and the stored token so the next try gets a
   fresh one instead of failing with a spent token. */
efb_reset_tracker_captcha_efb=()=>{
  // F12b: the tracking box only (context "tracker"), never a reply box or a form on the same page.
  if (window.EFBCaptcha && typeof window.EFBCaptcha.reset === 'function') { try { window.EFBCaptcha.reset(-1, 'tracker'); } catch (e) {} return; }
  const el = document.querySelector('.g-recaptcha[data-formid="-1"]');
  if (!el) return;
  try {
    if (window.grecaptcha && typeof window.grecaptcha.reset === 'function' && el.dataset.grecaptchaWidgetId !== undefined) {
      window.grecaptcha.reset(Number(el.dataset.grecaptchaWidgetId));
    }
  } catch (e) {}
  if (typeof recaptchaExpiredEfb === 'function') recaptchaExpiredEfb(-1);
}
/* F12b follow-up: a guest's reply pass for a conversation (sessionStorage, this tab's session): read it, or set its end
   (seconds; 0 forgets it). While it lasts the reply box's CAPTCHA is hidden; the server decides anyway. */
efb_reply_pass_efb=(track,until)=>{
  const k = 'efb_rp_' + String(track || '');
  try {
    if (until !== undefined) { if (until > 0) sessionStorage.setItem(k, String(until)); else sessionStorage.removeItem(k); }
    const end = Number(sessionStorage.getItem(k) || 0), on = end > Date.now() / 1000;
    const box = document.querySelector('.efb-reply-captcha');
    if (box) box.hidden = on;
    return on;
  } catch (e) { return false; }
}
post_api_r_message_efb=async(data,message)=>{
  let runtime;
  // F12b D3: the reply box's CAPTCHA token (a visible one: its last token; an invisible one: asked for now) and its
  // hidden field. The server decides (one solve is good for 10 minutes of this reply session).
  const cpReply = document.querySelector('.efb-captcha[data-formid="-1"][data-ctx^="reply_"]');
  const cpCtx = cpReply ? cpReply.getAttribute('data-ctx') : '';
  // F12b follow-up: within this conversation's pass (30 minutes by default, renewed by each reply) nothing is asked.
  const cpPass = efb_reply_pass_efb(data.track);
  if (cpReply && cpPass) data.valid = ''; // never an older token (the lookup's) in its place
  else if (cpReply && window.EFBCaptcha && typeof window.EFBCaptcha.token === 'function') { try { data.valid = (await window.EFBCaptcha.token(cpCtx)) || ''; } catch (e) { data.valid = ''; } }
  const hpReply = document.getElementById('efb-hp-reply');
  if (hpReply) data.efb_hp = String(hpReply.value || '');
  const cpReset = (r) => { if (cpCtx && window.EFBCaptcha && !(r && r.data && r.data.success === true)) { try { window.EFBCaptcha.reset(-1, cpCtx); } catch (e) {} } };
  try {
    if (window.EFBRuntime) {
      runtime=await window.EFBRuntime.decorate(data,0,'reply');
    }
  } catch(error) {
    response_rMessage_id({success:false,data:{success:false,m:error.message}},message);
    return;
  }
  const url = efb_var.rest_url+'Emsfb/v1/forms/response/add';
  const headers = new Headers({
    'Content-Type': 'application/json',
    'X-WP-Nonce': runtime ? runtime.nonce : efb_var.nonce,
    'form-id': 0,
    'sid':data.sid ? data.sid : '',
    'page-id': efb_var.page_id ? efb_var.page_id : '',
  });
  const jsonData = JSON.stringify(data);
  const requestOptions = {
    method: 'POST',
    headers,
    body: jsonData,
  };
    efb_fetch_public_request_efb(url, requestOptions, 'reply', data.sid || '', 0)
    .then(async response => {
      // F12b follow-up: too many replies — an answer, not a failure (429 with Retry-After): the page counts down.
      if (response.status === 429) {
        let j = null; try { j = await efb_json_efb(response); } catch (e) { j = null; }
        const d = (j && j.data) || {};
        return { success: true, data: Object.assign({ success: false, code: 'efb_reply_rate', m: '' }, d, { retry_after: Number(response.headers.get('Retry-After')) || Number(d.retry_after) || 60 }) };
      }
      if (!response.ok) {
        throw await efb_request_error_efb(response);
      }
      return efb_json_efb(response);
    })
    .then(responseData => {
      if (window.EFBRuntime && responseData?.data?.success===true) window.EFBRuntime.complete(0,'reply');
      const rd = (responseData && responseData.data) || {};
      if (rd.success === true && rd.reply_pass_until) efb_reply_pass_efb(data.track, Number(rd.reply_pass_until));
      if (rd.success !== true && /^efb_captcha_/.test(String(rd.code || ''))) efb_reply_pass_efb(data.track, 0);
      if (rd.code !== 'efb_reply_rate') cpReset(responseData);
      response_rMessage_id(responseData, message);
    })
    .catch(async error => {
      if (window.EFBRequestHealth) window.EFBRequestHealth.report('reply',error.status||0);
      if (runtime) {
        const saved=await window.EFBRuntime.resolve(data,0,'reply');
        if (saved) { window.EFBRuntime.complete(0,'reply'); response_rMessage_id(saved,message); return; }
      }
      /* A reply failure belongs in the reply composer. Sending it through the
         tracker handler replaces the whole open conversation and leaves the
         reply button stuck in its loading state. */
      const replyText = error && error.efb_visitor_text ? error.message : efb_request_text_efb('unknown_outcome', { status: 0 });
      response_rMessage_id({ success: false, data: { success: false, m: replyText } }, message);
    });
}

/* Sets the forms up, once: on DOMContentLoaded as always, or on load when a speed plugin loaded this file async
   (Hummingbird Asset Optimization, WP Rocket, LiteSpeed...) after DOMContentLoaded had passed, which left the form on
   its loading screen; async files all run before load, so new-efb.js and pro_els-efb.js are there by then. A file
   run after load by a loader that replays neither event starts a moment later. */
async function efb_setup_forms_efb() {
  // A speed plugin may bring the forms' data after this event: set the forms up when it is there.
  await efb_wait_data_efb();
  // Store admin sc before cleaning URL, for later use in response submissions
  const _urlParams = new URLSearchParams(window.location.search);
  if (_urlParams.has('sc')) {
    sessionStorage.setItem('efb_sc', _urlParams.get('sc'));
  }
  // Clean admin-related params from URL
  if (_urlParams.has('sc') || _urlParams.has('user')) {
    _urlParams.delete('sc');
    _urlParams.delete('user');
    const _cleanUrl = _urlParams.toString()
      ? window.location.pathname + '?' + _urlParams.toString()
      : window.location.pathname;
    window.history.replaceState(null, '', _cleanUrl);
  }

  let elements = document.querySelectorAll('#body_efb');
  // Absent on a page that shows only the members-only lock card.
  const _efm_text = typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text ? ajax_object_efm.text : {};
  const msg = `<h3 class="efb fs-5 text-center text-dark bg-warning m-3 p-3">${_efm_text.fetf || ''} <div class='efb mt-1 fs-6'> ${_efm_text.easyFormBuilder || ''}</div> </h3>`
  fun =()=>{
    for (let i = 1; i < elements.length; i++) {
      elements[i].innerHTML = msg;
    }
  }
  if( (document.getElementById('body_efb') && document.getElementById('body_tracker_emsFormBuilder'))){
   if(document.getElementById('body_tracker_emsFormBuilder')) document.getElementById('body_tracker_emsFormBuilder').innerHTML =msg;
   if(elements.length > 1) fun();
  }else if (elements.length > 1){
    fun();
  }

  fun_wait_form_load_efb =(state ,speed)=>{
    if(speed!='fast'){
      const body_efbs = document.querySelectorAll('.body_efb');
      body_efbs.forEach((body_efb) => {
        const form_id = body_efb.dataset.formid;
        if(state ==true){
          body_efb.classList.add(`efb-waiting-${form_id}`);
        }else{
          body_efb.classList.remove(`efb-waiting-${form_id}`);
        }
      })
    }
  }

  // The browser refills its boxes right after DOMContentLoaded: first that, then the form is set up with them.
  if (efb_came_back_efb()) await new Promise((r) => setTimeout(r, 60));
  // Back to a form that was sent: as at the first visit, not half filled in by the browser.
  if (efb_back_at_load_efb) efb_back_at_load_efb.sent.forEach((id) => document.querySelectorAll('#body_efb_' + Number(id) + ' form').forEach((f) => f.reset()));
  await createStepsOfPublic();
  /* Snapshot every confirmation step while it still holds the server-rendered
   * loading message. createStepsOfPublic() only reads the existing fields, so
   * nothing has overwritten it yet at this point. Several forms can share the
   * page, hence the attribute selector rather than getElementById. */
  document.querySelectorAll('[id="efb-final-step"]').forEach((finalStep) => {
    efb_capture_final_step_efb(finalStep.dataset.formid);
  });
  // F08: hidden values, tag defaults and placeholders, answer pieces and URL prefill, before the first logic
  // pass (a rule may read a hidden field); user:* arrive later from forms/session/prepare.
  try { if (window.EFBSmart && typeof window.EFBSmart.init === 'function') window.EFBSmart.init().catch(() => {}); } catch (e) {}
  if (typeof window.efb_logic_runtime !== 'undefined' &&
      typeof window.efb_logic_runtime.initAll === 'function') {
    window.efb_logic_runtime.initAll();
  }
  // After the logic runtime is up, so restored answers run their rules too.
  try { await efb_restore_offline_answers_efb(); } catch (e) {}
  if (efb_came_back_efb()) { try { await efb_read_shown_efb(); } catch (e) {} }
  // F11: a resume link (?efb_resume=…) fills the form; partial answers start listening.
  try { await efb_f11_after_init_efb(); } catch (e) {}
  fun_wait_form_load_efb(false,'nfast');
  document.querySelectorAll('.body_efb[data-formid]').forEach((b) => { if (valj_efb_new.some((f) => f && f.id == b.dataset.formid)) efb_form_up_efb(b); });
  if (window.MutationObserver) {
    let t = 0;
    new MutationObserver(() => { t = t || setTimeout(() => { t = 0; efb_late_forms_efb(); }, 200); }).observe(document.body, { childList: true, subtree: true });
  }
  let captcha = false ;
  valj_efb_new.forEach((valj_efb) => {
    if(captcha==true) return;
    captcha = valj_efb.form_structer[0].captcha ;
    captcha = [1, '1', true, 'true'].includes(captcha) ? true : false;
  });

  if(captcha) loadCaptcha_efb();

  try {
    valj_efb_new.forEach(function(formData) {
      if (formData && formData.id && formData.form_structer && formData.form_structer[0]) {
        var steps = Number(formData.form_structer[0].steps) || 1;
        if (steps > 1) {
          updateStepButtonState_efb(formData.id);
        }
      }
    });
  } catch (e) { }
}
const efb_seen_forms_efb = {};
/** This form's box is set up; the "refresh" sentence of a long wait (form_wait_attr_efb() in PHP) goes. */
function efb_form_up_efb(b) {
  b.dataset.efbUp = efb_seen_forms_efb[b.dataset.formid] = '1';
  b.classList.remove('efb-waiting-' + b.dataset.formid);
  if (b.previousElementSibling && b.previousElementSibling.matches('.efb-wait-note')) b.previousElementSibling.remove();
}
/** A form another script puts into the page later (a pop-up made from a template) is set up like those of the start. */
async function efb_late_forms_efb() {
  efb_hydrate_forms_efb();
  const late = [...document.querySelectorAll('.body_efb[data-formid]:not([data-efb-up])')].filter((b) => valj_efb_new.some((f) => f && f.id == b.dataset.formid));
  if (!late.length) return;
  late.forEach((b) => {
    // Opened again as an empty copy: the answers of the copy before are not on the page any more, so they are not sent.
    if (efb_seen_forms_efb[b.dataset.formid]) { delete EFB_PARTIAL[Number(b.dataset.formid)]; sendBack_emsFormBuilder_pub = sendBack_emsFormBuilder_pub.filter((x) => !efb_row_belongs_to_form_efb(x, b.dataset.formid)); }
    b.dataset.efbUp = '1';
  });
  await createStepsOfPublic();
  for (const b of late) {
    const id = b.dataset.formid, r0 = valj_efb_new.find((x) => x.id == id).form_structer[0];
    efb_capture_final_step_efb(id);
    try { if (window.EFBSmart) EFBSmart.bind(Number(id)); } catch (e) { /* the form works without it */ }
    if (window.efb_logic_runtime && efb_logic_runtime.init) efb_logic_runtime.init(id);
    b.querySelectorAll('.efb-draft-save[data-formid]').forEach((d) => { if (!d._efbDraft && !d.disabled) { d._efbDraft = true; d.addEventListener('click', () => efb_draft_save_efb(id, d)); } });
    efb_partial_boot_efb(id, r0);
    if (Number(r0.steps) > 1) updateStepButtonState_efb(id);
    if (['1', 'true'].includes(String(r0.captcha))) loadCaptcha_efb();
    efb_form_up_efb(b);
  }
}
(function () {
  let started = false;
  const go = function () { if (started) return; started = true; efb_setup_forms_efb(); };
  document.addEventListener("DOMContentLoaded", go);
  window.addEventListener('load', go);
  if (document.readyState === 'complete') setTimeout(go, 1000);
})();

function updateStepButtonState_efb(form_id) {
  try {
    var id_body = 'body_efb_' + form_id;
    var body_efb = document.getElementById(id_body);
    if (!body_efb) {
      efb_steps_debug_efb('button-state:stop:body-missing', { form_id: form_id, body_id: id_body });
      return;
    }

    var currentStep = Number(body_efb.dataset.currentstep || 0);
    var maxStep = Number(body_efb.dataset.steps || 0);
    var nextTextEl = body_efb.querySelector('#button_group_Next_button_text');
    efb_steps_debug_efb('button-state:start', {
      form_id: form_id,
      current_step: currentStep,
      max_step: maxStep,
      next_text_found: !!nextTextEl,
      next_text: nextTextEl ? nextTextEl.textContent : null,
      next_button_found: !!body_efb.querySelector('#next_efb'),
      next_button_hidden: body_efb.querySelector('#next_efb') ? body_efb.querySelector('#next_efb').classList.contains('d-none') : null,
      prev_button_found: !!body_efb.querySelector('#prev_efb'),
      prev_button_hidden: body_efb.querySelector('#prev_efb') ? body_efb.querySelector('#prev_efb').classList.contains('d-none') : null
    });

    if (nextTextEl) {
      if (!nextTextEl.dataset.defaultText) {
        nextTextEl.dataset.defaultText = nextTextEl.textContent || 'Next';
      }

      var submitText =
        (typeof efb_var !== 'undefined' && efb_var && efb_var.text && efb_var.text.submit)
          ? efb_var.text.submit
          : ((typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.text && ajax_object_efm.text.submit)
            ? ajax_object_efm.text.submit
            : 'Submit');

      nextTextEl.textContent = currentStep === maxStep ? submitText : nextTextEl.dataset.defaultText;
      efb_steps_debug_efb('button-state:text-updated', {
        form_id: form_id,
        current_step: currentStep,
        max_step: maxStep,
        default_text: nextTextEl.dataset.defaultText,
        submit_text: submitText,
        final_text: nextTextEl.textContent
      });
    }

    // Backfill missing form_id on legacy rows only when the owner can be inferred confidently.
    for (var bi = 0; bi < sendBack_emsFormBuilder_pub.length; bi++) {
      normalize_sendback_row_form_id_efb(sendBack_emsFormBuilder_pub[bi], -1);
    }
  } catch (e) {
    efb_steps_debug_efb('button-state:error', {
      form_id: form_id,
      message: e && e.message ? e.message : String(e)
    });
    console.error('[updateStepButtonState_efb] ERROR:', e);
  }
}

function efb_css_escape_efb(value) {
  var text = String(value || '');
  if (typeof CSS !== 'undefined' && CSS && typeof CSS.escape === 'function') {
    return CSS.escape(text);
  }
  return text.replace(/([ #;?%&,.+*~\':"!^$[\]()=>|\/@])/g, '\\$1');
}

function efb_form_body_efb(form_id) {
  return document.getElementById('body_efb_' + form_id) ||
    (Number(form_id) === 0 ? document.getElementById('body_efb') : null);
}

function efb_query_in_form_efb(form_id, selector) {
  var body = efb_form_body_efb(form_id);
  if (body && typeof body.querySelector === 'function') {
    try {
      return body.querySelector(selector);
    } catch (e) {}
  }
  try {
    return document.querySelector(selector);
  } catch (e) {
    return null;
  }
}

function efb_get_by_id_in_form_efb(form_id, id) {
  if (id === null || id === undefined || String(id).length === 0) return null;
  var body = efb_form_body_efb(form_id);
  var selector = '#' + efb_css_escape_efb(id);
  if (body && typeof body.querySelector === 'function') {
    try {
      var local = body.querySelector(selector);
      if (local) return local;
    } catch (e) {}
  }
  var globalEl = document.getElementById(String(id));
  if (!body) return globalEl;
  return globalEl && body.contains(globalEl) ? globalEl : null;
}

function efb_structure_for_form_efb(form_id) {
  if (!Array.isArray(valj_efb_new)) return null;
  var form = valj_efb_new.find(function(item) { return item && Number(item.id) === Number(form_id); });
  return form && Array.isArray(form.form_structer) ? form.form_structer : null;
}

function efb_field_owner_count_efb(field_id) {
  if (!Array.isArray(valj_efb_new) || field_id === null || field_id === undefined) return 0;
  var count = 0;
  for (var i = 0; i < valj_efb_new.length; i++) {
    var structure = valj_efb_new[i] && valj_efb_new[i].form_structer;
    if (!Array.isArray(structure)) continue;
    if (structure.some(function(field) { return field && String(field.id_) === String(field_id); })) count++;
  }
  return count;
}

function efb_field_exists_in_form_efb(field_id, form_id) {
  var structure = efb_structure_for_form_efb(form_id);
  if (!structure) return false;
  return structure.some(function(field) { return field && String(field.id_) === String(field_id); });
}

function efb_explicit_sendback_scope_efb(row) {
  if (!row || typeof row !== 'object') return null;
  if (!row.hasOwnProperty('form_id')) return null;
  if (row.form_id === '' || row.form_id === null || row.form_id === undefined) return null;
  var parsedFormId = Number(row.form_id);
  if (Number.isNaN(parsedFormId) || parsedFormId === 0) return null;
  return parsedFormId;
}

function efb_has_form_id_efb(row) {
  var scopeId = efb_explicit_sendback_scope_efb(row);
  return scopeId !== null && scopeId > 0;
}

function efb_form_id_from_dom_node_efb(node) {
  var cursor = node;
  while (cursor) {
    if (cursor.dataset && cursor.dataset.formid !== undefined && cursor.dataset.formid !== '') {
      var dataFormId = Number(cursor.dataset.formid);
      if (Number.isNaN(dataFormId) === false) return dataFormId;
    }
    if (cursor.id && /^body_efb_\d+$/.test(String(cursor.id))) {
      return Number(String(cursor.id).replace('body_efb_', ''));
    }
    cursor = cursor.parentElement || cursor.parentNode || cursor.parent || null;
  }
  return -1;
}

function efb_unique_dom_form_id_for_id_efb(id) {
  if (!id || typeof document !== 'object') return -1;
  var nodes = [];
  if (typeof document.querySelectorAll === 'function') {
    var safeAttr = String(id).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    try {
      nodes = Array.prototype.slice.call(document.querySelectorAll('[id="' + safeAttr + '"]'));
    } catch (e) {}
  }
  if (nodes.length === 0 && document.getElementById) {
    var el = document.getElementById(String(id));
    if (el) nodes = [el];
  }
  var found = [];
  for (var i = 0; i < nodes.length; i++) {
    var formId = efb_form_id_from_dom_node_efb(nodes[i]);
    if (formId !== -1 && found.indexOf(formId) === -1) found.push(formId);
  }
  return found.length === 1 ? found[0] : -1;
}

function efb_row_belongs_to_form_efb(row, form_id) {
  if (Number(form_id) === 0) return true;
  if (!row || typeof row !== 'object') return false;
  /* Positive ids belong to forms; negative ids are reserved scopes such as
     the public response box (-1). An explicit reserved scope must never be
     inferred as the only form rendered on the page. */
  var explicitScopeId = efb_explicit_sendback_scope_efb(row);
  if (explicitScopeId !== null) return explicitScopeId === Number(form_id);
  var inferred = infer_form_id_by_field_efb(row);
  if (inferred !== -1) return Number(inferred) === Number(form_id);
  var rowId = row.id_ || row.id || '';
  return rowId && efb_field_owner_count_efb(rowId) === 1 && efb_field_exists_in_form_efb(rowId, form_id);
}

smoothy_scroll_postion_efb=(id, form_id=0)=>{
  // F09: a field in a folded repeater row is unfolded first.
  if (window.EFBRepeater && typeof window.EFBRepeater.reveal === 'function') { try { window.EFBRepeater.reveal(id, form_id); } catch (e) {} }
  // F10-B: a field in a closed section: its section opens first.
  if (typeof efb_section_reveal_efb === 'function') { try { efb_section_reveal_efb(id, form_id); } catch (e) {} }

  const element = Number(form_id) > 0 && typeof efb_get_by_id_in_form_efb === 'function'
    ? efb_get_by_id_in_form_efb(form_id, id)
    : document.getElementById(id);
  if (element) {
    // In the middle when it fits, else from its top: a long step starts at its first line, under what stays put at the
    // top: a header of the page, the title bar of a popup or panel that scrolls by itself (scrollIntoView moves both).
    const root = document.documentElement, style = (e) => getComputedStyle(e);
    let box = element.parentElement;
    while (box && (box === document.body || box === root || !/auto|scroll/.test(style(box).overflowY) || box.scrollHeight <= box.clientHeight + 1)) box = box.parentElement;
    const place = () => {
      const vh = window.innerHeight || root.clientHeight, b = box ? box.getBoundingClientRect() : null, edge = b ? Math.max(0, b.top) : 0;
      const bars = (from, x) => {
        let top = from;
        for (let i = 0; i < 3 && document.elementsFromPoint; i++) {
          const all = document.elementsFromPoint(x, top + 1), back = all.findIndex((e) => e.contains(element) && style(e).position === 'fixed'); // behind an open popup nothing covers it
          const bar = (back < 0 ? all : all.slice(0, back)).find((e) => !element.contains(e) && /fixed|sticky/.test(style(e).position) && e.offsetHeight < vh / 2);
          if (!bar) break;
          top = Math.max(top + 1, bar.getBoundingClientRect().bottom);
        }
        return top - from;
      };
      return { edge: edge, room: box ? Math.min(vh, box.clientHeight) : vh, bar: Math.max(bars(0, window.innerWidth / 2), b ? bars(edge, b.left + b.width / 2) : 0) };
    };
    // A menu can become fixed only while the page moves: looked at again when the page stands still. The visitor's own scroll ends it.
    const run = smoothy_scroll_postion_efb.run = {}, stop = smoothy_scroll_postion_efb.stop = smoothy_scroll_postion_efb.stop || (() => { smoothy_scroll_postion_efb.run = null; });
    ['wheel', 'touchmove', 'pointerdown', 'keydown'].forEach((e) => window.addEventListener(e, stop, { passive: true }));
    let left = 3;
    const go = () => {
      const p = place(), tall = element.getBoundingClientRect().height > p.room - p.bar;
      element.style.scrollMarginTop = tall ? Math.max(0, p.bar + 12 - (parseFloat(style(box || root).scrollPaddingTop) || 0)) + 'px' : '';
      element.scrollIntoView({ block: tall ? 'start' : 'center', behavior: window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      let last = null, again = 0;
      const look = () => {
        if (smoothy_scroll_postion_efb.run !== run || !element.isConnected) return;
        const y = Math.round(element.getBoundingClientRect().top);
        if (y !== last) { last = y; again = 0; setTimeout(look, 120); return; }
        const q = place();
        if (left && y < q.edge + q.bar - 1) { left--; go(); } else if (!again++) setTimeout(look, 400); // a menu that slides in
      };
      look();
    };
    go();
  }

}

/* PAY00 readiness: the "online payment is not available" notice of a form (data-efb-pay-blocked),
   or null. When there is one, the form's Send / Submit is shown disabled and a click on it moves
   the visitor to the notice instead of sending. */
function efb_pay_blocked_efb(form_id, body) {
  const b = body || document.getElementById('body_efb_' + form_id);
  const n = b ? b.querySelector('[data-efb-pay-blocked="1"]') : null;
  if (n) {
    n.setAttribute('tabindex', '-1');
    try { n.scrollIntoView({ block: 'center' }); } catch (e) {}
    try { n.focus({ preventScroll: true }); } catch (e) {}
  }
  return n;
}
function efb_pay_block_send_efb(root) {
  (root || document).querySelectorAll('[data-efb-pay-blocked="1"]').forEach(function (n) {
    const body = n.closest('[id^="body_efb_"]');
    if (!body) return;
    const msg = (n.querySelector('.efb-pay-blocked__visitor') || n).textContent.trim();
    body.querySelectorAll('#btn_send_efb').forEach(function (btn) {
      btn.setAttribute('aria-disabled', 'true');
      btn.classList.add('disabled', 'efb-pay-send-off');
      btn.style.opacity = '0.55';
      btn.style.cursor = 'not-allowed';
      if (msg) btn.setAttribute('title', msg);
    });
  });
}
document.addEventListener('DOMContentLoaded', function () { efb_pay_block_send_efb(document); });
/* F10-D: the first step with a field this viewer sees (the server marks a step whose every field is hidden from
 * them with data-vis-empty; it is skipped like a step hidden by Conditional Logic). 1 on every other form. */
function efb_first_shown_step_efb(body) {
  let n = 1;
  for (;;) {
    const f = body ? body.querySelector('[data-step="step-' + n + '-efb"]') : null;
    if (!f || !f.dataset || f.dataset.visEmpty !== '1') return n;
    n++;
  }
}
/* F10-D: a form whose first step has no field for this viewer opens on the first step that has one (Next as the
 * visitor would press it, so the progress bar, the step titles and Back follow). */
async function efb_vis_skip_start_efb() {
  const list = document.querySelectorAll('fieldset[data-step="step-1-efb"][data-vis-empty="1"]');
  for (const fs of list) {
    const body = fs.closest('[id^="body_efb_"]');
    if (!body || Number(body.dataset.currentstep || 1) !== 1) continue;
    const fid = body.id.slice(9);
    if (efb_first_shown_step_efb(body) > Number(body.dataset.steps)) continue; // nothing to show: the Send button stays
    const next = body.querySelector('#next_efb');
    const rows = typeof get_structure_by_form_id_efb === 'function' ? get_structure_by_form_id_efb(fid) : null;
    if (!next || !rows || !rows[0]) continue;
    try { await btn_navigate_handle_efb(fid, rows[0].type, 'next_efb', next); } catch (e) { /* the visitor presses Next */ }
  }
}
/* QA r13 V1: Send pressed before this file had loaded (the button's onclick kept it): press it again now; the
   handler waits for the page to be ready (see below). */
try { if (typeof window !== 'undefined' && window.efb_early_press_efb) { const b_efb = window.efb_early_press_efb; window.efb_early_press_efb = null; if (b_efb && b_efb.isConnected) setTimeout(() => b_efb.click(), 0); } } catch (e) {}
async function btn_navigate_handle_efb(form_id , form_type , btn_state,el){

  const id_body = 'body_efb_'+form_id;
  let parent_body = document.getElementById(id_body)
  efb_steps_debug_efb('navigate:start', {
    form_id: form_id,
    form_type: form_type,
    btn_state: btn_state,
    clicked_id: el ? el.id : null,
    clicked_classes: el ? el.className : null,
    body_id: id_body,
    body_found: !!parent_body,
    dom: efb_steps_dom_debug_efb(form_id)
  });

  if (!parent_body) {
    efb_steps_debug_efb('navigate:stop:body-missing', { form_id: form_id, body_id: id_body });
    return false;
  }
  /* QA r13 V1: the form is on screen before the page's scripts finished starting (the phrases arrive with them).
     A press then (autofill, Send at once) threw and was lost: wait for the page to be ready, then go on with this
     same press. A second press while waiting is the same press. */
  if (typeof efb_var === 'undefined' || !efb_var || !efb_var.text) {
    const waits_efb = btn_navigate_handle_efb.waiting || (btn_navigate_handle_efb.waiting = {});
    if (waits_efb[form_id]) return false;
    waits_efb[form_id] = true;
    const ready_efb = await new Promise((res) => { const t0 = Date.now(); const k = () => (typeof efb_var !== 'undefined' && efb_var && efb_var.text) ? res(true) : (Date.now() - t0 > 20000 ? res(false) : setTimeout(k, 25)); k(); });
    waits_efb[form_id] = false;
    if (!ready_efb) return false;
    return btn_navigate_handle_efb(form_id, form_type, btn_state, el);
  }

  const max_step = Number(parent_body.dataset.steps);
  let no_step = Number(parent_body.dataset.currentstep);
  /* PAY00 readiness: a form that cannot take its payment now (no keys, add-on off, …) shows a notice
     in place of the payment field and never sends; the server refuses it too (pay_not_ready). */
  if ((btn_state === 'btn_send_efb' || (btn_state === 'next_efb' && no_step >= max_step)) && efb_pay_blocked_efb(form_id, parent_body)) {
    return false;
  }
  let valj_efb = get_structure_by_form_id_efb(form_id);
  const progessbar = parent_body.querySelector('.progress-bar-efb') ?? null;
  const steps_shell_efb = parent_body.querySelector('.efb-sp') ?? null;
  efb_steps_debug_efb('navigate:resolved-state', {
    form_id: form_id,
    max_step: max_step,
    current_step: no_step,
    structure_rows: Array.isArray(valj_efb) ? valj_efb.length : null,
    first_row: valj_efb && valj_efb[0] ? {
      steps: valj_efb[0].steps,
      show_icon: valj_efb[0].show_icon,
      progress_style: valj_efb[0].progress_style,
      steps_style: valj_efb[0].steps_style
    } : null,
    progressbar_found: !!progessbar,
    steps_shell_found: !!steps_shell_efb,
    sync_function: typeof efbStepsSyncEfb,
    dom: efb_steps_dom_debug_efb(form_id, parent_body)
  });
  /* The wrapper can be there for the progress half alone - a classic steps row
     beside one of the new progress bars - so owning the row is a separate
     question from existing, and the classic row still needs its own handler. */
  const steps_shell_owns_row_efb = () => !!(steps_shell_efb && steps_shell_efb.querySelector('.efb-sp__item'));
  /* The name of a step, for the caption that stands in for the step titles on a
     long form or a phone. Read from the structure rather than from the row that
     was just clicked, because the steps list is not rendered at all when the
     author switched it off - and that is exactly when the caption matters. */
  const name_of_step_efb = (n) => {
    const row = (valj_efb ?? []).find(x => String(x.type) === 'step' && Number(x.step) === Number(n));
    if (row && row.name) return row.name;
    return (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.finish) ? efb_var.text.finish : '';
  };
  /* Both halves of the indicator move together now - the fill, the segments or
     the ring, and the done/active/todo run across the steps row - so they are
     driven from one call. efbStepsSyncEfb comes from new-efb.js, which is
     enqueued ahead of this file; the old width write stays as the fallback for
     a page that somehow loaded this script on its own. */
  fun_progessbar = (no_step, max_step) => {
    const total = Number(max_step) + 1;
    efb_steps_debug_efb('progress:before', {
      form_id: form_id,
      requested_step: no_step,
      max_step: max_step,
      total: total,
      has_sync: typeof efbStepsSyncEfb === 'function',
      has_core_fallback: typeof efb_steps_sync_fallback_efb === 'function',
      has_shell: !!steps_shell_efb,
      has_progressbar: !!progessbar,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    const syncHandler = typeof efbStepsSyncEfb === 'function' ? efbStepsSyncEfb : efb_steps_sync_fallback_efb;
    if (typeof syncHandler === 'function' && steps_shell_efb) {
      const syncResult = syncHandler(steps_shell_efb, no_step, total, name_of_step_efb(no_step));
      efb_steps_debug_efb('progress:sync-result', {
        form_id: form_id,
        requested_step: no_step,
        total: total,
        result: syncResult,
        handler: typeof efbStepsSyncEfb === 'function' ? 'runtime' : 'core-fallback',
        dom: efb_steps_dom_debug_efb(form_id, parent_body)
      });
      return true;
    }
    if (progessbar) {
      progessbar.style.width = ((no_step / total) * 100) + '%';
      efb_steps_debug_efb('progress:fallback-width', {
        form_id: form_id,
        requested_step: no_step,
        total: total,
        width: progessbar.style.width,
        reason: !steps_shell_efb ? 'steps-shell-missing' : 'sync-handler-missing',
        dom: efb_steps_dom_debug_efb(form_id, parent_body)
      });
    } else {
      efb_steps_debug_efb('progress:stop:no-target', {
        form_id: form_id,
        requested_step: no_step,
        total: total,
        has_sync: typeof syncHandler === 'function',
        has_shell: !!steps_shell_efb,
        has_progressbar: !!progessbar,
        dom: efb_steps_dom_debug_efb(form_id, parent_body)
      });
    }
    return true;
  }
  fun_check_step_has_necessary_fields_efb=(no_step ,valj_efb)=>{
    sendBack_emsFormBuilder_pub = sendBack_emsFormBuilder_pub.filter(Boolean);
    const result = (valj_efb ?? []).filter(x =>
      Number(x.step) === Number(no_step) && Number(x.required) === 1
    );
    if (result.length==0) return 0;

    for (let i = 0; i < result.length; i++) {
      const field_id = result[i].id_;
      const indx = sendBack_emsFormBuilder_pub.findIndex(x => x.id_ === field_id && Number(x.form_id) === Number(form_id));
      if (indx == -1) { return 1;  }
    }
    return 0;
  }
  step_payment_exists = -1;

  const title_efb = parent_body.querySelector('#title_efb') ?? null;
  const desc_efb = parent_body.querySelector('#desc_efb') ?? null;
  const steps_efb = parent_body.querySelector('#steps-efb') ?? null;
  fun_handle_header_efb = async(no_step,nav_state)=>{
    efb_steps_debug_efb('header:start', {
      form_id: form_id,
      requested_step: no_step,
      nav_state: nav_state,
      title_found: !!title_efb,
      desc_found: !!desc_efb,
      steps_found: !!steps_efb,
      show_icon: valj_efb && valj_efb[0] ? valj_efb[0].show_icon : null,
      owns_row: steps_shell_owns_row_efb(),
      sync_function: typeof efbStepsSyncEfb,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    if(!title_efb || !desc_efb || !steps_efb) {
      efb_steps_debug_efb('header:stop:missing-dom', {
        form_id: form_id,
        title_found: !!title_efb,
        desc_found: !!desc_efb,
        steps_found: !!steps_efb
      });
      return false;
    }
    if(Number(valj_efb[0].show_icon)==1){
      efb_steps_debug_efb('header:skip:show-icon-disabled', { form_id: form_id, requested_step: no_step });
      return true;
    }
    /* Every step is recomputed from the current one instead of the old pair of
       add/remove calls on the two rows either side. That pair could only ever
       express "this is the step you are on"; a step the visitor has already
       finished has to be drawn differently from one they have not reached, and
       a conditional-logic jump moves by more than one step at a time. */
    icon_step_handler = (no_step,form_id,nav_state)=>{
      const syncHandler = typeof efbStepsSyncEfb === 'function' ? efbStepsSyncEfb : efb_steps_sync_fallback_efb;
      if (typeof syncHandler === 'function' && steps_shell_owns_row_efb()) {
        const headerSyncResult = syncHandler(steps_shell_efb, no_step, max_step + 1, name_of_step_efb(no_step));
        efb_steps_debug_efb('header:sync-result', {
          form_id: form_id,
          requested_step: no_step,
          total: max_step + 1,
          result: headerSyncResult,
          handler: typeof efbStepsSyncEfb === 'function' ? 'runtime' : 'core-fallback',
          dom: efb_steps_dom_debug_efb(form_id, parent_body)
        });
        return true;
      }
      let id_active_icon = `${no_step}-f-step-efb-${form_id}`;
      let active_step_icon = document.getElementById(id_active_icon);
      active_step_icon ?  active_step_icon.classList.add('active') : false;
      efb_steps_debug_efb('header:fallback-active-add', {
        form_id: form_id,
        requested_step: no_step,
        active_id: id_active_icon,
        active_found: !!active_step_icon,
        nav_state: nav_state,
        reason: !steps_shell_owns_row_efb() ? 'steps-row-not-owned' : 'sync-handler-missing'
      });
      if(nav_state=='forward'){
        id_active_icon = `${(no_step-1)}-f-step-efb-${form_id}`;
        if(no_step==1) return true;
      }else{
        id_active_icon = `${(no_step+1)}-f-step-efb-${form_id}`;
      }
      active_step_icon = document.getElementById(id_active_icon)
      active_step_icon ? active_step_icon.classList.remove('active') : false;
      efb_steps_debug_efb('header:fallback-active-remove', {
        form_id: form_id,
        requested_step: no_step,
        removed_id: id_active_icon,
        removed_found: !!active_step_icon,
        nav_state: nav_state,
        dom: efb_steps_dom_debug_efb(form_id, parent_body)
      });
      return true;

    }
    if(no_step<=max_step){
    icon_step_handler(no_step,form_id,nav_state);
    const cp = no_step;
    const val = valj_efb.find(x=>x.step==cp);
      title_efb.className = colorTextChangerEfb(title_efb.className,val["label_text_color"]);
      desc_efb.className = colorTextChangerEfb(desc_efb.className,val["message_text_color"]);
      title_efb.innerHTML = val["name"];
      desc_efb.innerHTML = val["message"];
    }else{
      icon_step_handler(no_step,form_id,nav_state);
      const val = valj_efb.find(x=>x.step==1);
      title_efb.className = colorTextChangerEfb(title_efb.className,val["label_text_color"]);
      desc_efb.className = colorTextChangerEfb(desc_efb.className,val["message_text_color"]);
      title_efb.textContent = efb_var.text.finish;
      desc_efb.textContent = ' ';
    }
    return true;
  }

  const first_row = valj_efb[0];
  const current_fieldset = parent_body.querySelector(`[data-step="step-${no_step}-efb"]`);

  if (!current_fieldset) {
    efb_steps_debug_efb('navigate:stop:current-fieldset-missing', {
      form_id: form_id,
      current_step: no_step,
      selector: `[data-step="step-${no_step}-efb"]`,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    return false;
  }
  let payment_done_efb = true; // false only for a payment form that has not been paid yet
  if(form_type == 'payment'){
    /* Pay first: findIndex() is compared with -1 (it once treated -1 as paid); "persiaPay" is ZarinPal, so lower case.
       A payment row without a form id counts as paid (the server checks the payment anyway). */
    const payment_method = ['paypal','stripe','persiapay','zarinpal'];
    const payment_rows = (valj_efb ?? []).filter(x => x && payment_method.includes(String(x.type).toLowerCase()) && x.hasOwnProperty('step'));
    if (payment_rows.length > 0 && !efb_pay_fields_skipped_efb(form_id, payment_rows)) {
      step_payment_exists = Number(payment_rows[0].step);
      const paid = Array.isArray(sendBack_emsFormBuilder_pub) && sendBack_emsFormBuilder_pub.some(x => {
        if (!x || x.id_ !== 'payment') return false;
        const scope = efb_explicit_sendback_scope_efb(x);
        return scope === null || scope === Number(form_id);
      });
      payment_done_efb = paid || efb_order_free_efb(form_id);
      if (!payment_done_efb && btn_state != 'prev_efb' && Number(no_step) >= step_payment_exists) {
        const _pt = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text) ? ajax_object_efm.text : {};
        alert_message_efb(_pt.paymentNotCompleted || 'Your payment has not been completed. Please pay before sending the form.', '', 10, 'warning');
        return false;
      }
    }
  }

  if(btn_state != 'prev_efb'){
    efb_steps_debug_efb('validation:before-navigation', {
      form_id: form_id,
      btn_state: btn_state,
      current_step: no_step,
      sendback_rows: Array.isArray(sendBack_emsFormBuilder_pub) ? sendBack_emsFormBuilder_pub.filter(Boolean).length : null,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    await efb_read_filled_efb(form_id, no_step);
    const validate = await fun_validation_efb_v4(form_id);
    efb_steps_debug_efb('validation:after-navigation', {
      form_id: form_id,
      btn_state: btn_state,
      current_step_before: no_step,
      result: validate,
      body_currentstep_after_validation: parent_body.dataset.currentstep,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    if (validate == false) {
      efb_steps_debug_efb('navigate:stop:validation-false', {
        form_id: form_id,
        btn_state: btn_state,
        current_step: no_step,
        dom: efb_steps_dom_debug_efb(form_id, parent_body)
      });
      return false;
    }
    /* A field the visitor filled in but that is not valid (a mobile number, a URL,
       a number out of range) has already been taken out of the answers by its own
       check, with its message under it. It was then sent without that field, so an
       optional mobile number simply disappeared from the entry. Stop on it like on
       an empty required field. Fields hidden by conditional logic do not count. */
    const invalidFilled = (typeof sendback_efb_state !== 'undefined' && Array.isArray(sendback_efb_state) ? sendback_efb_state : []).filter(x => {
      if (!x || x.state !== false || Number(x.form_id) !== Number(form_id)) return false;
      if (x.step && Number(x.step) > Number(no_step)) return false;
      const fieldEl = document.getElementById(String(x.id_) + '_');
      // F10-B: a field in a closed section is still the visitor's answer (only a field hidden by logic is not).
      if (!fieldEl || (fieldEl.offsetParent === null && !(fieldEl.closest && fieldEl.closest('.efb-section-region[hidden]') && !fieldEl.closest('.d-none')))) return false;
      // Emptied again and not required: nothing invalid is left to send.
      const isEmpty = typeof fieldEl.value === 'string' && fieldEl.value.trim() === '';
      const isRequired = fieldEl.required || fieldEl.getAttribute('aria-required') === 'true' || fieldEl.classList.contains('required');
      return !(isEmpty && !isRequired);
    });
    if (invalidFilled.length > 0) {
      efb_invalid_step_efb(form_id, String(invalidFilled[0].id_), invalidFilled.map(x => String(x.id_)));
      efb_steps_debug_efb('navigate:stop:invalid-filled-field', { form_id: form_id, fields: invalidFilled.map(x => x.id_) });
      return false;
    }
    /* F02: a filled field that asks for a one-time code moves on only once verified (and a "type it
       twice" e-mail only when both copies match); the reason is shown at the field. */
    if (window.EFBVerify && typeof window.EFBVerify.guard === 'function' && !window.EFBVerify.guard(form_id, no_step, btn_state, max_step)) {
      efb_steps_debug_efb('navigate:stop:verification', { form_id: form_id });
      return false;
    }
  }

  if(btn_state=='next_efb'){
        let prev_btn = parent_body.querySelector('#prev_efb');
        const _liveStepAfterValidation = Number(parent_body.dataset.currentstep);
        const _jumpedDuringValidation = _liveStepAfterValidation !== no_step;
        efb_steps_debug_efb('next:post-validation-state', {
          form_id: form_id,
          current_step_before: no_step,
          live_step_after_validation: _liveStepAfterValidation,
          jumped_during_validation: _jumpedDuringValidation,
          prev_button_found: !!prev_btn,
          max_step: max_step,
          dom: efb_steps_dom_debug_efb(form_id, parent_body)
        });

        /* F10: Next on a step opened from the review page goes back to the review page once the step
           is valid; a Conditional Logic jump during the checks ends that and the normal flow goes on. */
        if (window.EFBLayout) {
          if (_jumpedDuringValidation) window.EFBLayout.reviewCancelReturn(form_id);
          else if (window.EFBLayout.reviewReturn(form_id, no_step)) return false;
        }
        if (_jumpedDuringValidation) {
          /* A jump_to_step from the check above already moved the step: adopt it instead of advancing one more. */
          no_step = _liveStepAfterValidation;
          if (prev_btn) prev_btn.classList.toggle('d-none', no_step <= 1);
          efb_steps_debug_efb('next:adopted-logic-jump', {
            form_id: form_id,
            adopted_step: no_step,
            max_step: max_step,
            dom: efb_steps_dom_debug_efb(form_id, parent_body)
          });
        } else {
          if(no_step<2){
            if(prev_btn)prev_btn.classList.remove('d-none');
          }
          no_step = Number(no_step)+1;
          efb_clear_toasts_efb();
          efb_steps_debug_efb('next:incremented', {
            form_id: form_id,
            next_step_candidate: no_step,
            max_step: max_step
          });

          /* Skip logic-hidden steps forward — if all remaining steps are hidden,
           * no_step will exceed max_step and the form will proceed to submission. */
          while (no_step <= max_step) {
            const _cs = parent_body.querySelector('[data-step="step-' + no_step + '-efb"]');
            efb_steps_debug_efb('next:check-hidden-step', {
              form_id: form_id,
              step: no_step,
              fieldset_found: !!_cs,
              logic_hidden: _cs && _cs.dataset ? _cs.dataset.logicHidden : null
            });
            if (!_cs || (_cs.dataset.logicHidden !== '1' && _cs.dataset.visEmpty !== '1')) break; // F10-D: or every field hidden from this viewer
            no_step++;
          }
          { const _vf = efb_first_shown_step_efb(parent_body); if (_vf > 1 && prev_btn) prev_btn.classList.toggle('d-none', no_step <= _vf); } // F10-D

          await fun_handle_header_efb(no_step,'forward');
          current_fieldset.classList.add('d-none');
          const next_fieldset = parent_body.querySelector(`[data-step="step-${no_step}-efb"]`);
          efb_steps_debug_efb('next:fieldset-switch', {
            form_id: form_id,
            from_step: Number(parent_body.dataset.currentstep),
            to_step: no_step,
            current_fieldset_id: current_fieldset ? current_fieldset.id : null,
            next_fieldset_found: !!next_fieldset,
            next_fieldset_id: next_fieldset ? next_fieldset.id : null,
            overshoot: no_step > max_step
          });
          /* Overshooting the last step lands on #efb-final-step, which may still
           * show the previous attempt's error. Put the loading message back
           * before it becomes visible, never after. */
          if (no_step > max_step) efb_reset_final_step_efb(form_id, parent_body);
          if (next_fieldset) next_fieldset.classList.remove('d-none');
        }

       parent_body.dataset.currentstep = no_step;
       efb_reevaluate_logic_on_step_efb(form_id);
       efb_steps_debug_efb('next:dataset-updated', {
         form_id: form_id,
         current_step: no_step,
         max_step: max_step,
         dom: efb_steps_dom_debug_efb(form_id, parent_body)
       });
       fun_progessbar(no_step,max_step);

       if(no_step>max_step){
         /* F10: the review page comes first when the form asks for one (the visitor confirms there). */
         if (window.EFBLayout && window.EFBLayout.reviewIntercept(form_id, Number(current_fieldset.dataset.step.replace(/\D+/g, '')) || max_step)) return false;
         if(el) el.classList.add('d-none');
         if(prev_btn) prev_btn.classList.add('d-none');
         efb_steps_debug_efb('next:overshoot-submit', {
           form_id: form_id,
           current_step: no_step,
           max_step: max_step,
           clicked_hidden: el ? el.classList.contains('d-none') : null,
           prev_hidden: prev_btn ? prev_btn.classList.contains('d-none') : null
         });
         endMessage_emsFormBuilder_view(max_step,form_id);
       }else if(no_step==max_step){
        updateStepButtonState_efb(form_id);
        efb_steps_debug_efb('next:last-real-step', {
          form_id: form_id,
          current_step: no_step,
          max_step: max_step,
          dom: efb_steps_dom_debug_efb(form_id, parent_body)
        });
       }
       smoothy_scroll_postion_efb(id_body);
       if (no_step > max_step) efb_focus_final_efb(form_id); else efb_focus_step_efb(form_id, no_step); // F16-D
       // (a visitor back from the bank already paid; nothing would unlock it again).
       if(no_step==step_payment_exists && !payment_done_efb){
         if(el) el.classList.add('disabled');
         efb_steps_debug_efb('next:payment-step-disabled-button', {
           form_id: form_id,
           current_step: no_step,
           payment_step: step_payment_exists,
           clicked_id: el ? el.id : null
         });
       }

  }else if (btn_state=='prev_efb'){
    efb_steps_debug_efb('prev:start', {
      form_id: form_id,
      current_step_before: no_step,
      max_step: max_step,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    no_step = Number(no_step)-1;

    /* Skip logic-hidden steps backward */
    while (no_step > 1) {
      const _cs = parent_body.querySelector('[data-step="step-' + no_step + '-efb"]');
      efb_steps_debug_efb('prev:check-hidden-step', {
        form_id: form_id,
        step: no_step,
        fieldset_found: !!_cs,
        logic_hidden: _cs && _cs.dataset ? _cs.dataset.logicHidden : null
      });
      if (!_cs || (_cs.dataset.logicHidden !== '1' && _cs.dataset.visEmpty !== '1')) break; // F10-D: or every field hidden from this viewer
      no_step--;
    }
    /* F10-D: no step before this one has a field for this viewer: Back stays on the first step they see. */
    const _vf = efb_first_shown_step_efb(parent_body);
    if (_vf > 1 && no_step < _vf) no_step = _vf;
    if (_vf > 1 && no_step <= _vf) { const _pb = parent_body.querySelector('#prev_efb'); if (_pb) _pb.classList.add('d-none'); }

    if (no_step <= 1) {
      no_step = 1;
      let prev_btn = parent_body.querySelector('#prev_efb');
      if(prev_btn) prev_btn.classList.add('d-none');
    }

    parent_body.dataset.currentstep =  no_step;
    efb_reevaluate_logic_on_step_efb(form_id);
    const prev_fieldset = parent_body.querySelector(`[data-step="step-${no_step}-efb"]`);
    current_fieldset.classList.add('d-none');

    if(prev_fieldset)prev_fieldset.classList.remove('d-none');
    efb_steps_debug_efb('prev:fieldset-switch', {
      form_id: form_id,
      to_step: no_step,
      prev_fieldset_found: !!prev_fieldset,
      prev_fieldset_id: prev_fieldset ? prev_fieldset.id : null,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    fun_progessbar(no_step,max_step);
    smoothy_scroll_postion_efb(id_body);
    efb_focus_step_efb(form_id, no_step); // F16-D
    await fun_handle_header_efb(no_step,'backward');
    updateStepButtonState_efb(form_id);
  }else if (btn_state=='btn_send_efb'){
    /* F10: the review page first, when the form asks for one (Confirm comes back here). */
    if (window.EFBLayout && window.EFBLayout.reviewIntercept(form_id, no_step)) return false;
    efb_steps_debug_efb('send:start', {
      form_id: form_id,
      current_step_before: no_step,
      max_step: max_step,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    no_step = Number(no_step)+1;

    parent_body.dataset.currentstep = no_step;
    /* The confirmation fieldset lives beside the form body. Looking only in
     * parent_body made next_fieldset null on one-step forms and aborted Submit. */
    const next_fieldset = efb_get_final_step_efb(form_id, parent_body);
    /* Must happen before endMessage_emsFormBuilder_view() runs: that call can
     * write its own validation error into this step synchronously, and resetting
     * afterwards would wipe the message the visitor needs to read. */
    efb_reset_final_step_efb(form_id, parent_body);
    const submitFlow = endMessage_emsFormBuilder_view(Number(no_step) - 1, form_id);
    if (current_fieldset) current_fieldset.classList.add('d-none');
    if (next_fieldset) next_fieldset.classList.remove('d-none');
    efb_steps_debug_efb('send:final-step-visible', {
      form_id: form_id,
      current_step: no_step,
      final_step_found: !!next_fieldset,
      final_step_id: next_fieldset ? next_fieldset.id : null,
      dom: efb_steps_dom_debug_efb(form_id, parent_body)
    });
    fun_progessbar(no_step,max_step);
    smoothy_scroll_postion_efb(id_body);
    efb_focus_final_efb(form_id); // F16-D: before Send is hidden, so focus never falls to the page
    await fun_handle_header_efb(no_step,'forward');

    if(el) el.classList.add('d-none');
    await submitFlow;
  }

}

get_structure_by_form_id_efb=(form_id)=>{
  efb_hydrate_forms_efb();
  let ob = valj_efb_new.find(x => x.id == form_id);
  const form_structer = ob.form_structer;
  form_ID_emsFormBuilder = form_id;
  // The two go together: with two forms on the page a scale or a state list read the other form's fields.
  if (valj_efb_new.length > 1 || (typeof valj_efb == 'object' && valj_efb && !valj_efb.length)) valj_efb = form_structer;
  return form_structer.filter(Boolean);
}

infer_form_id_by_field_efb=(field_id)=>{
  // Fast path via cached map (field_id -> form_id), rebuilt when form schema changes.
  const get_map_efb =()=>{
    if (!Array.isArray(valj_efb_new)) return null;
    const cacheKey = `len:${valj_efb_new.length}|ids:${valj_efb_new.map(f => Number(f && f.id || -1)).join(',')}|rows:${valj_efb_new.map(f => Array.isArray(f && f.form_structer) ? f.form_structer.length : 0).join(',')}`;
    if (window.__efb_field_form_map_cache && window.__efb_field_form_map_cache.key === cacheKey) {
      return window.__efb_field_form_map_cache.map;
    }
    const mp = new Map();
    const put_efb = (key, fId)=>{
      if (key === null || key === undefined || String(key).length === 0) return;
      const normalizedKey = String(key);
      const existing = mp.get(normalizedKey);
      if (existing === undefined) {
        mp.set(normalizedKey, fId);
      } else if (existing !== null && Number(existing) !== Number(fId)) {
        mp.set(normalizedKey, null);
      }
    }
    for (let i = 0; i < valj_efb_new.length; i++) {
      const form = valj_efb_new[i];
      if (!form || !Array.isArray(form.form_structer)) continue;
      const fId = Number(form.id);
      for (let j = 0; j < form.form_structer.length; j++) {
        const row = form.form_structer[j];
        if (!row || typeof row !== 'object') continue;
        if (row.hasOwnProperty('id_') && String(row.id_).length > 0) {
          put_efb(String(row.id_), fId);
        }
        if (row.hasOwnProperty('id_ob') && String(row.id_ob).length > 0) {
          put_efb(`id_ob:${String(row.id_ob)}`, fId);
        }
        if (row.hasOwnProperty('name') && String(row.name).length > 0) {
          put_efb(`name:${String(row.name).toLowerCase()}`, fId);
        }
      }
    }
    window.__efb_field_form_map_cache = { key: cacheKey, map: mp };
    return mp;
  }

  if (!Array.isArray(valj_efb_new) || valj_efb_new.length === 0) return -1;

  const isObjectInput = field_id && typeof field_id === 'object';
  if (isObjectInput) {
    const explicitScopeId = efb_explicit_sendback_scope_efb(field_id);
    if (explicitScopeId !== null) return explicitScopeId;
  }

  const candidateId = isObjectInput
    ? (field_id.id_ || field_id.id || '')
    : field_id;

  const map = get_map_efb();
  if (!map) return -1;
  const read_hit_efb = (key)=>{
    const hit = map.get(key);
    if (hit === undefined || hit === null) return -1;
    return Number(hit);
  }

  if (candidateId !== null && candidateId !== undefined && String(candidateId).length > 0) {
    const hit = read_hit_efb(String(candidateId));
    if (hit !== -1) return hit;
  }

  // Fallback for objects that may not have id_ (legacy/special rows).
  if (isObjectInput) {
    if (field_id.hasOwnProperty('id_ob') && String(field_id.id_ob).length > 0) {
      const byOb = read_hit_efb(`id_ob:${String(field_id.id_ob)}`);
      if (byOb !== -1) return byOb;
    }
    if (field_id.hasOwnProperty('name') && String(field_id.name).length > 0) {
      const byName = read_hit_efb(`name:${String(field_id.name).toLowerCase()}`);
      if (byName !== -1) return byName;
    }
    // DOM fallback: if this row belongs to an input/select/textarea element, use dataset formid.
    const domId = field_id.id_ob || field_id.id_ || field_id.id || '';
    if (domId && typeof document === 'object') {
      const domFormId = efb_unique_dom_form_id_for_id_efb(String(domId));
      if (domFormId !== -1) return domFormId;
      const domInputFormId = efb_unique_dom_form_id_for_id_efb(`${domId}_`);
      if (domInputFormId !== -1) return domInputFormId;
    }
  }

  // Last fallback only when there is a single form on the page. With multiple
  // forms, guessing from active global context can validate the wrong form.
  if (Array.isArray(valj_efb_new) && valj_efb_new.length === 1 && form_ID_emsFormBuilder !== undefined && form_ID_emsFormBuilder !== null) {
    const activeFormId = Number(form_ID_emsFormBuilder);
    if (Number.isNaN(activeFormId) === false && activeFormId >= 0) return activeFormId;
  }

  return -1;
}

is_required_value_filled_efb=(row, fieldType='')=>{
  if (!row || typeof row !== 'object') return false;

  const t = String(fieldType || row.type || '').toLowerCase();
  const value = row.hasOwnProperty('value') ? row.value : undefined;

  const hasTextValue_efb = (v)=>{
    if (v === null || v === undefined) return false;
    if (typeof v === 'string') {
      const compact = v.replace(/@efb!/g, '').trim();
      return compact.length > 0;
    }
    if (Array.isArray(v)) return v.length > 0;
    if (typeof v === 'number') return true;
    if (typeof v === 'object') return Object.keys(v).length > 0;
    return !!v;
  }

  // Switch: required fields must be ON; value is always present.
  if (t === 'switch') {
    const v = String(value || '').toLowerCase().trim();
    return v === '1' || v === 'true' || v === 'on' || v === 'yes';
  }

  // File-like rows may carry url/type metadata while value is @file@ or even empty.
  if (t === 'file' || t === 'dadfile' || t === 'image' || t === 'document' || t === 'media' || t === 'allformat') {
    const hasUrl = typeof row.url === 'string' && row.url.trim().length > 0;
    if (hasUrl) return true;
    if (String(value || '') === '@file@') return false;
  }

  // Payment-related rows in viewer can be rendered by payment metadata even when value is empty.
  if (t === 'payment' || t === 'prcfld' || t.indexOf('pay') === 0) {
    if (hasTextValue_efb(value)) return true;
    if (hasTextValue_efb(row.price)) return true;
    if (hasTextValue_efb(row.total)) return true;
    if (hasTextValue_efb(row.paymentIntent)) return true;
    if (hasTextValue_efb(row.paymentmethod)) return true;
    if (hasTextValue_efb(row.refId)) return true;
    if (hasTextValue_efb(row.paymentCard)) return true;
    if (hasTextValue_efb(row.paymentCreated)) return true;
    if (hasTextValue_efb(row.updatetime)) return true;
    if (hasTextValue_efb(row.interval)) return true;
    return false;
  }

  // Image radio can be meaningful by src even if value is empty.
  if (t.indexOf('imgradio') !== -1) {
    if (hasTextValue_efb(value)) return true;
    if (typeof row.src === 'string' && row.src.trim().length > 0) return true;
    return false;
  }

  // Default behavior: use value, then common viewer fallbacks.
  if (hasTextValue_efb(value)) return true;
  if (typeof row.url === 'string' && row.url.trim().length > 0) return true;
  if (hasTextValue_efb(row.price)) return true;
  if (typeof row.src === 'string' && row.src.trim().length > 0) return true;

  return false;
}

normalize_sendback_row_form_id_efb=(row, fallback_form_id=-1)=>{
  if (!row || typeof row !== 'object') return row;
  /* Preserve both a real form id and a reserved negative scope. In
     particular, response-box message/captcha rows deliberately use -1. */
  if (efb_explicit_sendback_scope_efb(row) !== null) return row;
  const inferred = infer_form_id_by_field_efb(row);
  if (inferred !== -1) {
    row.form_id = inferred;
    return row;
  }
  if (Number(fallback_form_id) > 0 && row.id_ && efb_field_owner_count_efb(row.id_) === 1 && efb_field_exists_in_form_efb(row.id_, fallback_form_id)) {
    row.form_id = fallback_form_id;
  }
  return row;
}

sendback_state_handler_efb_v4=(id_,state,step,form_id)=>{
  const id_body = 'body_efb_'+form_id;
  const body_efb = document.getElementById(id_body);
  if (!body_efb) return;
  const indx = sendback_efb_state.findIndex(x=>x.id_==id_ && Number(x.form_id)==Number(form_id));
  if(indx==-1 && state==false){
    var actualStep = step;
    try {
      var _valj = get_structure_by_form_id_efb(form_id);
      var _field = _valj ? _valj.find(function(v){ return v.id_ === id_; }) : null;
      if (_field && _field.step) actualStep = Number(_field.step);
    } catch(e) {}
    sendback_efb_state.push({id_:id_,state:state,step:actualStep,form_id:form_id});
    updateStepButtonState_efb(form_id);
  }else if(indx>-1 && state==true && sendback_efb_state.length>0){
    sendback_efb_state.splice(indx,1);
    setTimeout(function() {
      updateStepButtonState_efb(form_id);
    }, 100);
  }
}

get_row_sendback_by_id_efb_v4=(id_,form_id=0)=>{

  if(form_id==0){
    return sendBack_emsFormBuilder_pub.findIndex(x => x!=null && x.hasOwnProperty('id_') && x.id_ == id_)

  }else{
    return sendBack_emsFormBuilder_pub.findIndex(x => x!=null && x.hasOwnProperty('id_') && x.id_ == id_ && efb_row_belongs_to_form_efb(x, form_id))
  }
 }

fun_prev_send =(form_id =0) =>{
  efb_steps_debug_efb('fun-prev-send:start', {
    form_id: form_id,
    dom: efb_steps_dom_debug_efb(form_id)
  });
  efb_hide_submit_ajax_badge_efb(form_id);
  let valj_efb = get_structure_by_form_id_efb(form_id);
  if (!Array.isArray(valj_efb) || !valj_efb.length) {
    efb_steps_debug_efb('fun-prev-send:stop:structure-missing', { form_id: form_id });
    return false;
  }
  var stp = Number(valj_efb[0].steps) + 1;
  const id_body = 'body_efb_'+form_id;
  const body_efb = document.getElementById(id_body);
  if (!body_efb) {
    efb_steps_debug_efb('fun-prev-send:stop:body-missing', { form_id: form_id, body_id: id_body });
    return false;
  }
  current_s_efb = body_efb.dataset.currentstep;
  const finalStepEl = efb_get_final_step_efb(form_id, body_efb);
  efb_reset_final_step_efb(form_id, body_efb);
  let id = `step-${current_s_efb}-efb`;
  var current_s = body_efb.querySelector(`[data-step="${id}"]`) || finalStepEl;

  /* Find last visible (non-logic-hidden) step to return to */
  let _prevTarget = Number(current_s_efb) - 1;
  while (_prevTarget > 1) {
    const _pc = body_efb.querySelector('[data-step="step-' + _prevTarget + '-efb"]');
    if (!_pc || (_pc.dataset.logicHidden !== '1' && _pc.dataset.visEmpty !== '1')) break;
    _prevTarget--;
  }
  { const _vf = efb_first_shown_step_efb(body_efb); if (_prevTarget < _vf) _prevTarget = _vf; } // F10-D
  id = `step-${_prevTarget}-efb`;
  const prev_s_efb = body_efb.querySelector(`[data-step="${id}"]`);

  const steps_shell_efb = body_efb.querySelector('.efb-sp');
  const steps_shell_owns_row_efb = !!(steps_shell_efb && steps_shell_efb.querySelector('.efb-sp__item'));
  fun_progessbar = (current_step,max_step)=>{
    const total = Number(max_step) + 1;
    efb_steps_debug_efb('fun-prev-send:progress-before', {
      form_id: form_id,
      current_step: current_step,
      max_step: max_step,
      total: total,
      has_sync: typeof efbStepsSyncEfb === 'function',
      has_core_fallback: typeof efb_steps_sync_fallback_efb === 'function',
      has_shell: !!steps_shell_efb,
      dom: efb_steps_dom_debug_efb(form_id, body_efb)
    });
    const syncHandler = typeof efbStepsSyncEfb === 'function' ? efbStepsSyncEfb : efb_steps_sync_fallback_efb;
    if (typeof syncHandler === 'function' && steps_shell_efb) {
      const row = (valj_efb ?? []).find(x => String(x.type) === 'step' && Number(x.step) === Number(current_step));
      const result = syncHandler(steps_shell_efb, current_step, total, row && row.name ? row.name : '');
      efb_steps_debug_efb('fun-prev-send:progress-sync-result', {
        form_id: form_id,
        current_step: current_step,
        total: total,
        result: result,
        handler: typeof efbStepsSyncEfb === 'function' ? 'runtime' : 'core-fallback',
        dom: efb_steps_dom_debug_efb(form_id, body_efb)
      });
      return true;
    }
    const progessbar = body_efb.querySelector('.progress-bar-efb')
    if(!progessbar){
      efb_steps_debug_efb('fun-prev-send:progress-stop:no-target', { form_id: form_id, current_step: current_step, total: total });
      return false;
    }
    progessbar.style.width = ((current_step / total) * 100) + '%';
    efb_steps_debug_efb('fun-prev-send:progress-fallback-width', {
      form_id: form_id,
      current_step: current_step,
      total: total,
      width: progessbar.style.width,
      dom: efb_steps_dom_debug_efb(form_id, body_efb)
    });
    return true;
  }

  /* Left to the sync below when it is available: clearing `active` here and
     setting it again further down cannot express a step the visitor has
     already been through. */
  if(Number(valj_efb[0].show_icon)!=1 && !(steps_shell_owns_row_efb && (typeof efbStepsSyncEfb === 'function' || typeof efb_steps_sync_fallback_efb === 'function'))) {
    const currentIcon = document.getElementById(current_s_efb + '-f-step-efb-' + form_id);
    if (currentIcon) currentIcon.classList.remove("active");
  }
  if (current_s) current_s.classList.add("d-none");
  if (stp == 2) {
       const btn_send_efb = efb_find_in_form_efb(form_id, '#btn_send_efb', body_efb);
       if (btn_send_efb) btn_send_efb.classList.remove('d-none');
       const gRecaptcha = efb_find_in_form_efb(form_id, '.efb-captcha-box', body_efb);
    if(gRecaptcha) {
      gRecaptcha.classList.remove('d-none');
      }
  } else {
    const next_efb = efb_find_in_form_efb(form_id, '#next_efb', body_efb);
    if (next_efb) next_efb.classList.remove('d-none');
  }
  var s = "" + _prevTarget + "";
  var val = valj_efb.find(x => x.step == s);
  if(Number(valj_efb[0].show_icon)!=1){
    const title_efb = body_efb.querySelector("#title_efb");
    const desc_efb = body_efb.querySelector("#desc_efb");
    if (val && title_efb && desc_efb) {
      title_efb.className = colorTextChangerEfb(title_efb.className,val['label_text_color']);
      desc_efb.className = colorTextChangerEfb(desc_efb.className,val['message_text_color']);
      title_efb.textContent = val['name'];
      desc_efb.textContent = val['message'];
    }

    if (!(steps_shell_owns_row_efb && (typeof efbStepsSyncEfb === 'function' || typeof efb_steps_sync_fallback_efb === 'function'))) {
      let id_active_icon = `${s}-f-step-efb-${form_id}`;
      const next_active_step_icon = document.getElementById(id_active_icon);
      if (next_active_step_icon) next_active_step_icon.classList.add('active');
    }
  }
  const prev_efb = efb_find_in_form_efb(form_id, '#prev_efb', body_efb);
  if(prev_efb)prev_efb.classList.toggle("d-none");
  if(current_s) current_s.classList.add('d-none');
  if(prev_s_efb) prev_s_efb.classList.remove('d-none');
  current_s_efb = _prevTarget;
  body_efb.dataset.currentstep = current_s_efb;
  efb_reevaluate_logic_on_step_efb(form_id);
  fun_progessbar(current_s_efb,stp);
  efb_steps_debug_efb('fun-prev-send:done', {
    form_id: form_id,
    current_step: current_s_efb,
    prev_target: _prevTarget,
    current_fieldset_found: !!current_s,
    prev_fieldset_found: !!prev_s_efb,
    dom: efb_steps_dom_debug_efb(form_id, body_efb)
  });
  smoothy_scroll_postion_efb(id_body);

}

/**
 * Show one step directly, whatever dataset.currentstep holds (it is max_step + 1 after a final submit). Used by the
 * "Previous" button of the error screens (#efb-final-step).
 */
function efb_go_to_step_direct(form_id, targetStep) {
  const body_efb = document.getElementById('body_efb_' + form_id);
  efb_steps_debug_efb('direct-step:start', {
    form_id: form_id,
    requested_target: targetStep,
    body_found: !!body_efb,
    dom: efb_steps_dom_debug_efb(form_id, body_efb || document)
  });
  if (!body_efb) {
    efb_steps_debug_efb('direct-step:stop:body-missing', { form_id: form_id, requested_target: targetStep });
    return false;
  }
  const valj_efb = get_structure_by_form_id_efb(form_id);
  const maxStep = Number(valj_efb[0].steps) || 1;
  targetStep = Math.max(1, Math.min(Number(targetStep) || 1, maxStep));
  efb_steps_debug_efb('direct-step:normalized-target', {
    form_id: form_id,
    target_step: targetStep,
    max_step: maxStep
  });

  if (typeof efb_hide_submit_ajax_badge_efb === 'function') efb_hide_submit_ajax_badge_efb(form_id);

  body_efb.querySelectorAll('[data-step^="step-"][data-step$="-efb"]').forEach((fieldset) => {
    fieldset.classList.add('d-none');
  });
  const finalStep = efb_get_final_step_efb(form_id, body_efb);
  if (finalStep) finalStep.classList.add('d-none');
  /* Drop the error the visitor is walking away from — including the field label
   * it names — so the step holds nothing but its loading message next time. */
  efb_reset_final_step_efb(form_id, body_efb);
  const targetFieldset = body_efb.querySelector('[data-step="step-' + targetStep + '-efb"]');
  if (targetFieldset) targetFieldset.classList.remove('d-none');

  body_efb.dataset.currentstep = targetStep;
  current_s_efb = targetStep;
  efb_reevaluate_logic_on_step_efb(form_id);

  const stepsShellEfb = body_efb.querySelector('.efb-sp');
  const stepsShellOwnsRowEfb = !!(stepsShellEfb && stepsShellEfb.querySelector('.efb-sp__item'));
  const directSyncHandler = typeof efbStepsSyncEfb === 'function' ? efbStepsSyncEfb : efb_steps_sync_fallback_efb;
  if (typeof directSyncHandler === 'function' && stepsShellEfb) {
    const jumped = valj_efb.find((x) => String(x.type) === 'step' && String(x.step) === String(targetStep));
    const directSyncResult = directSyncHandler(stepsShellEfb, targetStep, maxStep + 1, jumped && jumped.name ? jumped.name : '');
    efb_steps_debug_efb('direct-step:sync-result', {
      form_id: form_id,
      target_step: targetStep,
      total: maxStep + 1,
      result: directSyncResult,
      handler: typeof efbStepsSyncEfb === 'function' ? 'runtime' : 'core-fallback',
      dom: efb_steps_dom_debug_efb(form_id, body_efb)
    });
  } else {
    const progressBar = body_efb.querySelector('.progress-bar-efb');
    if (progressBar) progressBar.style.width = (targetStep / (maxStep + 1)) * 100 + '%';
    efb_steps_debug_efb('direct-step:fallback-width', {
      form_id: form_id,
      target_step: targetStep,
      total: maxStep + 1,
      progressbar_found: !!progressBar,
      width: progressBar ? progressBar.style.width : null,
      reason: !stepsShellEfb ? 'steps-shell-missing' : 'sync-handler-missing',
      dom: efb_steps_dom_debug_efb(form_id, body_efb)
    });
  }

  /* #next_efb reads Next or Submit; the overshoot path hid it, and a real step is shown, so show it again. */
  const nextBtn = efb_find_in_form_efb(form_id, '#next_efb', body_efb);
  if (nextBtn) nextBtn.classList.remove('d-none');
  /* #btn_send_efb is the equivalent single-step-form submit button (mutually
   * exclusive with #next_efb/#prev_efb) and gets hidden the same way on its
   * own overshoot path in btn_navigate_handle_efb — restore it too. */
  const sendBtn = efb_find_in_form_efb(form_id, '#btn_send_efb', body_efb);
  if (sendBtn) sendBtn.classList.remove('d-none');
  if (typeof updateStepButtonState_efb === 'function') updateStepButtonState_efb(form_id);

  const prevBtn = efb_find_in_form_efb(form_id, '#prev_efb', body_efb);
  if (prevBtn) prevBtn.classList.toggle('d-none', targetStep <= 1);

  if (Number(valj_efb[0].show_icon) !== 1) {
    const titleEl = body_efb.querySelector('#title_efb');
    const descEl = body_efb.querySelector('#desc_efb');
    const stepData = valj_efb.find((x) => String(x.step) === String(targetStep));
    if (stepData && titleEl && descEl) {
      titleEl.className = colorTextChangerEfb(titleEl.className, stepData['label_text_color']);
      descEl.className = colorTextChangerEfb(descEl.className, stepData['message_text_color']);
      titleEl.textContent = stepData['name'];
      descEl.textContent = stepData['message'];
    }
    if (!(stepsShellOwnsRowEfb && (typeof efbStepsSyncEfb === 'function' || typeof efb_steps_sync_fallback_efb === 'function'))) {
      for (let i = 1; i <= maxStep; i++) {
        const icon = document.getElementById(i + '-f-step-efb-' + form_id);
        if (icon) icon.classList.toggle('active', i === targetStep);
      }
    }
  }

  if (typeof smoothy_scroll_postion_efb === 'function') smoothy_scroll_postion_efb('body_efb_' + form_id);
  efb_steps_debug_efb('direct-step:done', {
    form_id: form_id,
    target_step: targetStep,
    steps_shell_owns_row: stepsShellOwnsRowEfb,
    target_fieldset_found: !!targetFieldset,
    dom: efb_steps_dom_debug_efb(form_id, body_efb)
  });
  return true;
}

/* The number a slider stands at becomes the answer (of one handle or two). */
async function efb_slider_take_efb(el, form_id) {
  const box = el.closest ? el.closest('[data-efb-range2="1"]') : null;
  if (box) {
    if (window.EFBCalc && EFBCalc.sliders) EFBCalc.sliders.update(box, box.querySelector('.efb-range2-lo'));
    return;
  }
  if (typeof fun_show_val_range_efb === 'function' && el.dataset.efbUntouched) { delete el.dataset.efbUntouched; el.removeAttribute('aria-valuetext'); if (el.dataset.efbRange1 !== '1') fun_show_val_range_efb(el.dataset.vid); else el.dispatchEvent(new Event('input', { bubbles: true })); }
  await handle_change_event_efb_v4(el, form_id);
}
/* A click, Enter or Space on a slider that stands right already chooses that number. */
['click', 'keydown'].forEach((k) => document.addEventListener(k, (e) => {
  const el = e.target;
  if (!el || el.tagName !== 'INPUT' || el.type !== 'range' || !el.closest || (k === 'keydown' && e.key !== 'Enter' && e.key !== ' ')) return;
  const box = el.closest('[data-efb-range2="1"]');
  if ((box || el).dataset.efbUntouched && !el.disabled) efb_slider_take_efb(el, (box || el).dataset.formid || 0);
}));
async function handle_change_event_efb_v4(el ,form_id=0){
  let valj_efb = get_structure_by_form_id_efb(form_id);
  slice_sback=(i)=>{
    sendBack_emsFormBuilder_pub.splice(i, 1)
  }
  delete_by_id=(id)=>{
    const i = get_row_sendback_by_id_efb_v4(id,form_id);
    if (i != -1) {
      const gone = sendBack_emsFormBuilder_pub[i];
      slice_sback(i)
      // An answer with a price that is gone leaves the total too (a price box emptied, or refused by its limits).
      if (gone && (gone.type === 'prcfld' || gone.price !== undefined) && typeof fun_total_pay_efb === 'function') fun_total_pay_efb(form_id);
    }
    // F08: an answer that is gone empties the pieces that read it.
    if (window.EFBSmart) { try { window.EFBSmart.refresh(Number(form_id), id); } catch (e) {} }
  }
  el_empty_value=(id)=>{
    const id_ = id +'_';
    const s = valj_efb.find(x => x.id_ == id);
    const el_msg = document.getElementById(id_+'-message');
    const el = document.getElementById(id_);
    if(Number(s.required)==0){
      if(el !== null) el.className = colorBorderChangerEfb(el.className, s.el_border_color);
      hide_msg_efb(el_msg);
     sendback_state_handler_efb_v4(id,true,0,form_id);
    }else{
      if(el !== null) el.className = colorBorderChangerEfb(el.className, "border-danger");
      if(el_msg!=null){
        // Use custom required message if set, otherwise use default
        const customMsg = s.hasOwnProperty('customRequiredMsg') && s.customRequiredMsg.length > 0 ? s.customRequiredMsg : efb_var.text.enterTheValueThisField;
        el_msg.textContent = customMsg;
        show_msg_efb(el_msg);
      }
    }
    delete_by_id(id);
    updateStepButtonState_efb(form_id);
    // Callers return straight after clearing a field, so without this a rule
    // that depended on the old value kept its effect until another field changed.
    efb_reevaluate_logic_after_change_efb(form_id, el);
  }
  validate_len_efb_v4 =async()=>{

    if (el.type == "number") {
      const lim = efb_num_limit_efb(el, value);
      if (!lim) return 1;
      state = false;
      el.className = colorBorderChangerEfb(el.className, "border-danger");
      const box = document.getElementById(`${el.id}-message`);
      if (box) { box.textContent = efb_var.text[lim.key].replace('NN', efb_num_efb(lim.at)); box.style.display = 'block'; }
      delete_by_id(id_);
      return 0;
    }
    // The implicit minimum of 2 only ever applied to inputs with a data-type: a text input without
    // minlength accepts one character, as the server does (F03 §18.2 made its failures count).
    const mi=()=> {return  el.dataset.hasOwnProperty('type') ? 2 :0}
    let len = el.hasAttribute('minlength')  ? el.minLength :mi();
    // F03 §18.3: a textarea newline travels as "@n#" and counts as one character (as on the server); code points, not UTF-16 units.
    // F10-C: rich text is measured on its words (tags are not characters), as on the server.
    const vlen = el.dataset && el.dataset.rte === '1' && window.EFBRichCore ? window.EFBRichCore.plainLength(value) : Array.from(String(value).replace(/@n#/g, '\n')).length;
    if (vlen < len) {
      state = false;
      el.className = colorBorderChangerEfb(el.className, "border-danger");
      vd = document.getElementById(`${el.id}-message`);
      let m = efb_var.text.mmplen.replace('NN',efb_num_efb(len));
      let msg = m ;
            if(vd){
              vd.textContent =msg;
              vd.style.display='block';
            }
            delete_by_id(id_);
            return 0;
    }
    len =  el.hasAttribute('maxlength') ? el.maxLength :0;
    if(len==0) return 1;
    if (vlen > len) {
      state = false;
      el.className = colorBorderChangerEfb(el.className, "border-danger");
      vd = document.getElementById(`${el.id}-message`);
      let m = efb_var.text.mmxplen.replace('NN',efb_num_efb(len));
      let msg = m ;
            if(vd){
              vd.textContent =msg;
              vd.style.display='block';
            }
            delete_by_id(id_);
            return 0;
    }
          return 1;
  }

  if(form_id==0) form_id = el.dataset.formid;
  valueJson_ws = get_structure_by_form_id_efb(form_id)
  let ob = valueJson_ws.find(x => x.id_ === el.dataset.vid);
  let value = ""
  const id_ = el.dataset.vid
  let state
  if(!ob){
    if(el.id.includes('chl')!=false){
      ob= sendBack_emsFormBuilder_pub.find(x => x.id_ob === el.dataset.id);
    }
  }
  let vd ;
  if(valj_efb[0].hasOwnProperty('booking')==true && Number(valj_efb[0].booking)==1) {
    const r = fun_booking_avilable(el)
    if(r[0]==false){
      alert_message_efb(r[1],'',150,'danger')
      return
    }
  }
  // F01: a masked field is checked by the mask engine instead of the length / phone rules, and the
  // value kept for the entry is the stored form (canonical, or as displayed when the field says so).
  const mask_fd_efb = (el.type === 'text' || el.type === 'tel') ? efb_mask_fd_efb(el) : null;
  let num_disp_efb = '';
  if (mask_fd_efb) {
    if (EfbMasks.normalize(el.value, {}) === '') { el_empty_value(id_); return; }
    const mr = EfbMasks.fieldCheck(mask_fd_efb, el.value);
    if (!mr.ok) {
      efb_mask_error_efb(el, mr.code, mask_fd_efb);
      sendback_state_handler_efb_v4(id_,false,0,form_id);
      delete_by_id(id_);
      updateStepButtonState_efb(form_id);
      efb_reevaluate_logic_after_change_efb(form_id, el);
      return;
    }
    value = mr.stored;
    state = true;
    el.className = colorBorderChangerEfb(el.className, "border-success");
    hide_msg_efb(document.getElementById(`${el.id}-message`));
  } else if (el.type === 'text' && el.dataset && el.dataset.num === '1' && window.EFBCalc) {
    // F04: a number box with the F04 keys: the canonical number is sent (1250000.5), the box shows it formatted.
    const nr = efb_num_check_efb(el, ob);
    if (nr.empty) { el_empty_value(id_); return; }
    if (!nr.ok) {
      sendback_state_handler_efb_v4(id_,false,0,form_id);
      delete_by_id(id_);
      updateStepButtonState_efb(form_id);
      efb_reevaluate_logic_after_change_efb(form_id, el);
      return;
    }
    value = nr.canon;
    num_disp_efb = window.EFBCalc.format(nr.canon, window.EFBCalc.cfgOf(el) || {});
    state = true;
    el.className = colorBorderChangerEfb(el.className, "border-success");
    hide_msg_efb(document.getElementById(`${el.id}-message`));
  } else
  switch (el.classList.contains('intlPhone') ? 'text' : el.type) { // F16-E: a mobile input is type tel now, read as before
    case "text":
    case "color":
    case "number":
    case "date":
    case "textarea":
      if (el.type === 'number' && !valid_typed_value_efb('', el)) { efb_reevaluate_logic_after_change_efb(form_id, el); return; }
      const outp = el.type =="textarea" ?true : false
      // F10-C: a rich textarea holds HTML: only the allow-list is kept (the server cleans again), never stripped to text.
      const rte_efb = el.type == "textarea" && el.dataset && el.dataset.rte === '1' && window.EFBRichCore;
      value = rte_efb ? window.EFBRichCore.clean(el.value) : sanitize_text_efb(el.value,outp);
      if (rte_efb && window.EFBRichCore.plainLength(value) === 0) value = '';
      // ".5" and "1e3", as the browser hands them over: calculations, the order and the entry read 0.5 and 1000.
      if (el.type === 'number') value = value.replace(/^(-?)\./, (m, s) => s + '0.').replace(/^.*e.*$/i, (v) => (/^-?\d+(\.\d+)?$/.test(String(Number(v))) ? String(Number(v)) : v));
      if (value.length == 0 && el.id.endsWith('_chl')) { el.className = colorBorderChangerEfb(el.className, 'border-d'); const r = sendBack_emsFormBuilder_pub.find(x => x && x.id_ob == id_); if (r) delete r.qty; return; }
      if(value.length==0){ el_empty_value(id_); if (el.type === 'date') valid_typed_value_efb('date', el); return; }
      if(el.classList.contains("intlPhone")==true){
        await efb_mobile_read_efb(el);
        return;
      }
      if(el.classList.contains("pdpF2") || el.classList.contains("hijri-picker")){
        // A typed date was stored as any text ("tomorrow", mixed digits).
        const typed_date = efb_typed_date_efb(el.value, el.classList.contains("pdpF2") ? 'jalali' : 'hijri');
        if(typed_date===null){
          el.className = colorBorderChangerEfb(el.className, "border-danger");
          vd = document.getElementById(`${el.id}-message`);
          if(vd){
            vd.textContent = efb_var.text.enterValidDate || efb_var.text.pleaseEnterVaildValue;
            show_msg_efb(vd);
          }
          sendback_state_handler_efb_v4(id_,false,0,form_id);
          delete_by_id(id_);
          updateStepButtonState_efb(form_id);
          return;
        }
        if(el.value!==typed_date) el.value = typed_date;
        value = typed_date;
      }
      if (el.type === 'date' && !valid_typed_value_efb('date', el)) { efb_reevaluate_logic_after_change_efb(form_id, el); return; }
      {
        // F03: a field whose length belongs to its rules is measured by EfbRules after the switch.
        let lenResult = el.id.endsWith('_chl') || efb_rules_owns_length_efb(ob, form_id) ? 1 : await validate_len_efb_v4();
        // Number inputs carry no data-type, so their Min/Max message was shown and then ignored.
        // F03 §18.2: every failed length stops here (text inputs carry no data-type, so their failure used to be ignored).
        if(lenResult===0){
          sendback_state_handler_efb_v4(id_,false,0,form_id);
          updateStepButtonState_efb(form_id);
          return;
        }else {
          el.className = colorBorderChangerEfb(el.className, "border-success");
          vd= document.getElementById(`${el.id}-message`)
          hide_msg_efb(vd);
        }
      }
      break;
    case 'url': {
      if (el.value.trim() === '') { el_empty_value(id_); return; }
      const web = efb_web_address_efb(el.value);
      if (web.ok && el.value !== el.value.trim()) el.value = el.value.trim();
      state = web.ok && efb_typed_length_efb(el, web.value);
      vd = document.getElementById(`${el.id}-message`);
      if (state) {
        value = web.value;
        hide_msg_efb(vd);
        el.className = colorBorderChangerEfb(el.className, "border-success");
      } else {
        el.className = colorBorderChangerEfb(el.className, "border-danger");
        if (!web.ok) { vd.textContent = web.msg; show_msg_efb(vd); }
        sendback_state_handler_efb_v4(id_,false,0,form_id);
        delete_by_id(id_);
      }
      break;
    }
    case "checkbox":
    case "radio":
      value = sanitize_text_efb(el.value);
      if (ob.type == "switch") value = el.checked == true ? efb_var.text.on : efb_var.text.off;
      vd =document.getElementById(`${ob.id_}_-message`)
      // A checklist: the quantity box of a choice is open while the choice is on, empty and closed when it is off.
      if (/^chl/.test(ob.type)) document.getElementsByName(el.name).forEach((o) => { const q = document.getElementById(o.id + '_chl'); if (q) { q.disabled = !o.checked; if (!o.checked) { q.value = ''; q.className = colorBorderChangerEfb(q.className, 'border-d'); } } });
      if (el.value.length > 1 || el.checked == true) {
        hide_msg_efb(vd);
      } else {
        // Use custom required message if set, otherwise use default
        const customMsgCb = ob.hasOwnProperty('customRequiredMsg') && ob.customRequiredMsg.length > 0 ? ob.customRequiredMsg : efb_var.text.enterTheValueThisField;
        vd.textContent = customMsgCb;
        show_msg_efb(vd);
      }
      if( el.checked == false && el.type =="checkbox") {
        const indx= sendBack_emsFormBuilder_pub.findIndex(x=>x!=null && x.hasOwnProperty('id_ob')==true && x.id_ob ==el.id);
        if(indx!=-1) {
          slice_sback(indx)
          if(ob.type=="payCheckbox") fun_total_pay_efb(form_id);
          /* sendBack already updated via slice_sback — safe to evaluate logic now */
          const logicRuntime = efb_get_logic_runtime_efb();
          if (logicRuntime) {
            logicRuntime.evaluate(form_id);
          } else if (typeof fun_statement_logic_efb === 'function') {
            fun_statement_logic_efb(el.id, el.type, form_id);
          }
          return ;
        }
        if (/checkbox/i.test(ob.type)) return; // not ticked and no answer of it: nothing to keep
       }
      break;
    case "select-one":
    case "select":
      value = sanitize_text_efb(el.value);
      vd =document.getElementById(`${ob.id_}_-message`)
      // "Nothing selected" of an optional list: the choice is taken back.
      if (value === '' && /^(select|paySelect)$/.test(ob.type)) { el_empty_value(id_); el.className = colorBorderChangerEfb(el.className, ob.el_border_color); return; }
      hide_msg_efb(vd);
      el.className = colorBorderChangerEfb(el.className, "border-success");
      if (valj_efb[0].type == "payment" && el.classList.contains('payefb')) {
        let v = selected_option_id_efb(el);
        v = valueJson_ws.find(x => x.id_ == v && x.value == el.value);
        /* Reset rather than leave the previous plan behind: price_efb is
           shared across the whole form, so a stale value here would be spent
           on whichever priced field the visitor touched next. */
        price_efb = v && typeof v.price == "string" ? v.price : "";
      }
      if(el.dataset.hasOwnProperty('type') && el.dataset.type=="conturyList"){
        if (form_ID_emsFormBuilder != parseInt(form_id)) valj_efb = await fun_valj_efb_run(form_id);
        let temp = valj_efb.findIndex(x => x.id_ === el.dataset.vid);
        // Not waited for: the country is an answer at once, and a slow list never writes it over a country chosen later.
        fun_check_link_state_efb(efb_picked_efb(el).iso, temp, el.dataset.formid);
      }else if(el.dataset.hasOwnProperty('type') && el.dataset.type=="stateProvince"){
           let temp = valj_efb.findIndex(x => x.id_ === el.dataset.vid);
            iso_con = efb_picked_efb(el).isoc
            iso_state = efb_picked_efb(el).iso
            setTimeout(async() => {
              if(iso_state && iso_con) {
               await fun_check_link_city_efb(iso_con,iso_state , temp, form_id);
             }
            }, 100);
      }else if(el.dataset.hasOwnProperty('type') && el.dataset.type=="cityList"){
            let temp = valj_efb.findIndex(x => x.id_ === el.dataset.vid);
            iso_state = efb_picked_efb(el).statepov
            iso_con = efb_picked_efb(el).isoc

      }
      break;
    case "range":
        value = sanitize_text_efb(el.value);
        vd = document.getElementById(`${ob.id_}_-message`);
        hide_msg_efb(vd);
      break;
    case "email":
      if(el.value.length==0){ el_empty_value(id_); return;}
      state = valid_typed_value_efb('email', el);
      value = state == true ? sanitize_text_efb(el.value) : '';
      if (!state) { sendback_state_handler_efb_v4(id_,false,0,form_id); delete_by_id(id_); }
      break;
    case "tel":
      // An empty optional phone is valid: stop here like email/text do, or the
      // check below marks it invalid again and Next/Send refuse the form.
      if(el.value.length==0){ el_empty_value(id_); return;}
      state = valid_typed_value_efb('tel', el);
      value = state == true ? sanitize_text_efb(el.value) : '';
      if (!state) { sendback_state_handler_efb_v4(id_,false,0,form_id); delete_by_id(id_); }
      break;
    case "password":
      if (el.value.length == 0) { el_empty_value(id_); return; }
      state = valid_typed_value_efb('password', el);
      // As typed: the text sanitizer drops "%41" and rewrites "<", which gave
      // the account a different password from the one the visitor chose.
      value = state == true ? el.value : '';
      if (!state) { sendback_state_handler_efb_v4(id_,false,0,form_id); delete_by_id(id_); }
      break;
    case "select-multiple":
      const parents = el.name;
      if (el.classList.contains('multiple-emsFormBuilder') == true) {
        for (let i = 0; i < el.children.length; i++) {
          value += el.children[i].value + ",";
        }
      }
      break;
    case "file":
      if(!el.classList.contains('dadfile')){
        valid_file_emsFormBuilder(id_,'msg','',form_id);
      }
      break;
    case "hidden":
      value = sanitize_text_efb(el.value);
      break;
    case undefined:
      let check = false;
      for (let ex of exportView_emsFormBuilder) {
        if (ex.id_ == el.id) {
          check = true;
          break;
        }
      }
      if (check == true) {
        ob = valueJson_ws.find(x => x.id_ === el.id);
        for (let o of select_options_emsFormBuilder) {
          value += o + `,`;
        }
      }
      break;
      default:
        vd=document.getElementById(`${ob.id_}_-message`);
        if(!ob) { hide_msg_efb(vd); }
      break;
  }
  form_id = el.dataset.hasOwnProperty('formid') ? el.dataset.formid : 0;
  // F03: the field's own rules (words, pattern, domains, password confirm / strength, messages) after its type check.
  if (state !== false && ob && typeof value === 'string' && value !== '' && !efb_rules_check_efb(el, ob, el.type === 'password' ? el.value : value, form_id)) {
    sendback_state_handler_efb_v4(id_,false,0,form_id);
    delete_by_id(id_);
    updateStepButtonState_efb(form_id);
    efb_reevaluate_logic_after_change_efb(form_id, el);
    return;
  }
  // F17: a part of a name or address: Persian / Arabic digits made Latin, the national shape (postal code, plaque …),
  // letters only for a strict name part (EFBNameAddr.check; the server checks the same, Address_Schemes::check_row).
  if (state !== false && ob && ob.cmp_grp && typeof value === 'string' && value !== '' && window.EFBNameAddr) {
    const na_efb = window.EFBNameAddr.check(el, ob, value);
    if (!na_efb.ok) {
      efb_set_field_error_efb(el, na_efb.msg);
      sendback_state_handler_efb_v4(id_,false,0,form_id);
      delete_by_id(id_);
      updateStepButtonState_efb(form_id);
      efb_reevaluate_logic_after_change_efb(form_id, el);
      return;
    }
    value = na_efb.value;
  }
  if(state===false && value.length > 0) {
    sendback_state_handler_efb_v4(id_,false,0,form_id);
  }
  if (value != "" || value.length > 0) {

    const type = ob.type;
    const id_ob = ob.type != "paySelect" ? el.id : selected_option_id_efb(el);
    let o = [{ id_: id_, name: ob.name, id_ob: id_ob, amount: ob.amount, type: type, value: value, session: sessionPub_emsFormBuilder,form_id:  form_id }];
    // F04: the display of a formatted number, for answer piping in the page (the server writes its own).
    if (num_disp_efb !== '' && num_disp_efb !== value) o[0].disp = num_disp_efb;
     sendback_state_handler_efb_v4(id_,true,0,form_id);
    if (el.classList.contains('payefb')) {
      let q = valueJson_ws.find(x => x.id_ === el.id);
      let p ;
      if(type =='prcfld'){
        p= Object.assign(o[0], {price: el.value});
      }else{
        /* `price` was never declared in this scope - the moment a paySelect
           reached this line it threw. price_efb is the price of the option
           just chosen and only a paySelect may spend it; a select has no row
           of its own in valueJson_ws (only its options do), so q is undefined
           there and every other field type has to read its own row. */
        p = { price: type == "paySelect" && price_efb.length > 0 ? price_efb : (q ? q.price : 0) };
      }
      Object.assign(o[0], p)

      fun_sendBack_emsFormBuilder(o[0]);
      fun_total_pay_efb(form_id)
    }else if(type.includes('option')){
      const ch = el.id.includes('_chl')
      const qty = ch  ? document.getElementById(el.id).value :'';
      if(ch==false){
      }else{
        el.classList.remove('bg-danger');
        const v =fun_text_forbiden_convert_efb(qty);
        const vid= el.dataset.vid;
        const indx = sendBack_emsFormBuilder_pub.findIndex(x=>x.id_ob==vid);

        if(indx!=-1){
          sendBack_emsFormBuilder_pub[indx].qty = v;
          return;
        }
      }

       await fun_sendBack_emsFormBuilder(o[0]);
    }else if (o[0].type=="email"){

      await fun_sendBack_emsFormBuilder(o[0]);
    }else {
      await fun_sendBack_emsFormBuilder(o[0]);
    }
  }
  updateStepButtonState_efb(form_id);
  /* Re-evaluate conditional logic AFTER sendBack has been updated — covers all field types */
  efb_reevaluate_logic_after_change_efb(form_id, el);
}

/**
 * Re-run a form's conditional logic after the visitor moved to another step,
 * for forms with a "current step" condition: nothing else changed, so the
 * runtime would otherwise keep the previous step's result until a field
 * changed. The guard stops a jump_to_step action, which moves the step itself,
 * from re-entering.
 */
function efb_reevaluate_logic_on_step_efb(form_id) {
  if (efb_reevaluate_logic_on_step_efb._busy) return;
  const logicStructure = get_structure_by_form_id_efb(form_id);
  const rules = logicStructure && logicStructure[0] ? logicStructure[0].logic_rules : null;
  if (!Array.isArray(rules) || rules.length === 0) return;
  let usesStep = false;
  try { usesStep = JSON.stringify(rules).indexOf('current_step') !== -1; } catch (e) { usesStep = false; }
  if (!usesStep) return;
  const logicRuntime = efb_get_logic_runtime_efb();
  if (!logicRuntime) return;
  efb_reevaluate_logic_on_step_efb._busy = true;
  try { logicRuntime.evaluate(form_id); } finally { efb_reevaluate_logic_on_step_efb._busy = false; }
}

/**
 * Re-run a form's conditional logic after one of its answers changed.
 * Does nothing for a form without rules.
 */
function efb_reevaluate_logic_after_change_efb(form_id, el) {
  const logicStructure = get_structure_by_form_id_efb(form_id);
  if (logicStructure && logicStructure[0] &&
      ((logicStructure[0].hasOwnProperty('logic') && logicStructure[0].logic) ||
       (logicStructure[0].hasOwnProperty('logic_rules') && Array.isArray(logicStructure[0].logic_rules) && logicStructure[0].logic_rules.length > 0))) {
    const logicRuntime = efb_get_logic_runtime_efb();
    if (logicRuntime) {
      logicRuntime.evaluate(form_id);
    } else if (typeof fun_statement_logic_efb === 'function' && el) {
      fun_statement_logic_efb(el.id, el.type, form_id);
    }
  }
}

/* F06: the advanced date field (advdate). The picker (public/assets/js/calendar) owns the field and
 * fires efb:date-change on its hidden canonical input after every committed change; this keeps the
 * answer row (sendBack_emsFormBuilder_pub), the step state and Conditional Logic in step with it.
 * The server checks the value again (includes/class-Emsfb-calendar.php). */
function efb_advdate_change_efb(e) {
  const d = e && e.detail ? e.detail : null;
  const input = e ? e.target : null;
  if (!d || !input || input.dataset.type !== 'advdate' || typeof get_structure_by_form_id_efb !== 'function') return;
  const form_id = d.formId || input.dataset.formid || 0;
  const id = d.fieldId;
  let structure = null;
  try { structure = get_structure_by_form_id_efb(form_id); } catch (x) { structure = null; }
  const ob = Array.isArray(structure) ? structure.find(x => x && x.id_ === id) : null;
  if (!ob) return;
  const visible = document.getElementById(id + '_');
  const i = get_row_sendback_by_id_efb_v4(id, form_id);
  if (!d.value) {
    if (i !== -1) sendBack_emsFormBuilder_pub.splice(i, 1);
    sendback_state_handler_efb_v4(id, Number(ob.required) !== 1 && !(visible && String(visible.value || '').trim() !== ''), 0, form_id);
  } else {
    const f = window.EFBCalendar ? EFBCalendar.get(id, form_id) : null;
    const row = { id_: id, name: ob.name, id_ob: id + '_', amount: ob.amount, type: 'advdate', value: input.value, cal: d.value.cal, session: sessionPub_emsFormBuilder, form_id: form_id };
    try { row.tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (x) { /* old browser */ }
    if (f && f.cfg && f.cfg.locale) row.loc = f.cfg.locale;
    fun_sendBack_emsFormBuilder(row);
    sendback_state_handler_efb_v4(id, true, 0, form_id);
    if (visible) visible.className = colorBorderChangerEfb(visible.className, 'border-success');
  }
  try { localStorage.setItem('sendback', efb_sendback_for_storage_efb(sendBack_emsFormBuilder_pub)); } catch (x) { /* private mode */ }
  updateStepButtonState_efb(form_id);
  efb_reevaluate_logic_after_change_efb(form_id, visible || input);
}
document.addEventListener('efb:date-change', efb_advdate_change_efb);
/* F06: rows of advanced dates that got their value (a default, a restored page) before this script was ready. */
function efb_advdate_sync_efb() {
  if (!window.EFBCalendar || typeof EFBCalendar.all !== 'function') return;
  EFBCalendar.all().forEach(function (f) {
    Promise.resolve(f.ready).then(function () {
      if (!f.value || !f.input || get_row_sendback_by_id_efb_v4(f.fieldId, f.formId) !== -1) return;
      efb_advdate_change_efb({ target: f.input, detail: { fieldId: f.fieldId, formId: f.formId, value: f.getValue(), source: 'sync' } });
    });
  });
}
/* F06: a typed date the picker refused (wrong format, a closed day) has no answer row: Next / Send stop at it. */
function efb_advdate_typed_invalid_efb(row, form_id) {
  if (!row || (row.type !== 'advdate' && row.type !== 'mobile')) return false; // QA2-002: a typed mobile number refused at its field too
  const el = efb_get_by_id_in_form_efb(form_id, `${row.id_}_`);
  const to = row.type === 'advdate' ? efb_get_by_id_in_form_efb(form_id, `${row.id_}_to`) : null; // the last day of a range
  if (!el || el.disabled || (String(el.value || '').trim() === '' && !(to && String(to.value || '').trim() !== ''))) return false;
  return get_row_sendback_by_id_efb_v4(row.id_, form_id) === -1;
}

/* The mobile number, one reader for every way it gets into its box: typed, filled in by the browser, a default, a value from
 * the page's address, Back, and once more at Next / Send. The phone library judges it with its rules file, which arrives on
 * demand: until then (null) nothing is called incorrect, a number that can be one is kept and it is judged again when the
 * file is there. Without the file (or the library) 7 to 15 digits are taken and the server decides. */
let efb_mobile_no_rules_efb = false; // the rules file cannot be had on this page
function efb_mobile_iti_efb(el) {
  const lib = window.intlTelInput, iti = lib && typeof lib.getInstance === 'function' ? lib.getInstance(el) : null;
  return iti && iti.ui && iti.ui.telInput === el ? iti : null; // a copied box carries the first one's number
}
/** true: the rules are there; false: they are not, for ms or for good. */
function efb_mobile_rules_efb(el, ms) {
  return new Promise((done) => {
    const until = Date.now() + ms;
    let asked = false;
    const look = () => {
      const iti = efb_mobile_iti_efb(el);
      if (iti && window.intlTelInput.utils) return done(true);
      if (efb_mobile_no_rules_efb || Date.now() > until || !el.isConnected) return done(false);
      if (iti && iti.promise && !asked) { asked = true; iti.promise.then(look, () => { efb_mobile_no_rules_efb = true; done(false); }); }
      setTimeout(look, ms > 10000 ? 500 : 100);
    };
    look();
  });
}
/** Reads the box: true = fine (an answer, or empty), false = refused with its sentence at the box, null = not judged yet. */
async function efb_mobile_read_efb(el, judge) {
  const id = el.dataset.vid, form_id = el.dataset.formid || 0;
  const ob = (get_structure_by_form_id_efb(form_id) || []).find((x) => x && x.id_ === id);
  if (!ob) return true;
  const asPlus = efb_ascii_digits_efb(el.value).replace(/^\s*00(?=[\s-]*[1-9])/, '+'); // 0044… is +44…
  if (asPlus !== el.value) el.value = asPlus;
  const at = get_row_sendback_by_id_efb_v4(id, form_id);
  const had = at !== -1 ? sendBack_emsFormBuilder_pub[at].value : '';
  const m = document.getElementById(`${el.id}-message`);
  const settle = (ok) => {
    if (at !== -1 && ok !== true) sendBack_emsFormBuilder_pub.splice(at, 1);
    sendback_state_handler_efb_v4(id, ok !== false, 0, form_id);
    if (ok !== false && el.dataset.efbMob === 'no') { delete el.dataset.efbMob; efb_clear_field_error_efb(el); el.className = colorBorderChangerEfb(el.className, ob.el_border_color || 'border-d'); }
  };
  if (el.value.trim() === '') { settle(null); if (had) efb_reevaluate_logic_after_change_efb(form_id, el); return true; }
  const iti = efb_mobile_iti_efb(el), typed = el.value.trim(), digits = typed.replace(/\D/g, '');
  const country = () => (iti && iti.getSelectedCountryData()) || {};
  // A number set without an event (a password manager, a script): the library has not seen its country yet.
  if (iti && typed[0] === '+' && digits.indexOf(country().dialCode || '-') !== 0) el.dispatchEvent(new Event('input'));
  const t = efb_var.text;
  let ok, value, why;
  if (iti && window.intlTelInput.utils) {
    ok = iti.isValidNumber() === true;
    value = iti.getNumber();
    why = [t.cpnnc, t.icc, t.cpnts, t.cpntl][iti.getValidationError()] || t.cpnnc;
  } else {
    const c = country(), own = c.nationalPrefix && digits.indexOf(c.nationalPrefix) === 0 ? digits.slice(c.nationalPrefix.length) : digits;
    value = typed[0] === '+' ? '+' + digits : (c.dialCode ? '+' + c.dialCode + own : digits);
    const signs = /^\+?[\d\s().\/-]+$/.test(typed);
    ok = signs && digits.length >= 7 && value.replace(/\D/g, '').length <= 15;
    why = !signs ? t.cpnnc : (digits.length < 7 ? t.cpnts : t.cpntl);
    if (!efb_mobile_no_rules_efb && !el._efbMobWait) {
      el._efbMobWait = true;
      efb_mobile_rules_efb(el, 600000).then(() => { el._efbMobWait = false; if (document.activeElement !== el) efb_mobile_read_efb(el); });
    }
    if (!ok && !judge && !efb_mobile_no_rules_efb) { settle(null); return null; }
  }
  if (!ok && el.disabled) { settle(null); return true; } // the owner's number is none: left out, it stops nobody
  if (!ok) {
    settle(false);
    el.dataset.efbMob = 'no';
    if (m) m.classList.remove('d-none', 'd-block');
    efb_set_field_error_efb(el, why || t.pleaseEnterVaildValue);
    updateStepButtonState_efb(form_id);
    if (had) efb_reevaluate_logic_after_change_efb(form_id, el);
    return false;
  }
  settle(true);
  if (m) hide_msg_efb(m);
  el.className = colorBorderChangerEfb(el.className, 'border-success');
  if (had !== value) {
    await fun_sendBack_emsFormBuilder({ id_: id, name: ob.name, id_ob: id, amount: ob.amount, type: ob.type, value: value, session: sessionPub_emsFormBuilder, form_id: form_id });
    efb_reevaluate_logic_after_change_efb(form_id, el);
  }
  return true;
}
/** Sets the phone library up on a box; it moves the box, so the cursor and the marked text are put back at once. */
function efb_mobile_make_efb(el, options) {
  const on = document.activeElement === el, a = el.selectionStart, b = el.selectionEnd, iti = window.intlTelInput(el, options);
  if (on) { el.focus({ preventScroll: true }); try { el.setSelectionRange(a, b); } catch (e) { /* the cursor is at the end */ } }
  return iti;
}
/** A box whose phone library is set up (pro_els-efb.js or the form's own script, whichever is first). */
function efb_mobile_bind_efb(el) {
  if (el._efbMobBound) return;
  el._efbMobBound = true;
  const back = efb_back_at_load_efb, iti = efb_mobile_iti_efb(el);
  if (back && back.tel[el.id] && iti && el.value.trim()[0] !== '+') iti.setCountry(back.tel[el.id]); // after Back: the country he had chosen
  el.addEventListener('blur', () => efb_mobile_read_efb(el));
  el.addEventListener('countrychange', () => { if (document.activeElement !== el && el.value.trim() !== '') efb_mobile_read_efb(el); });
  if (document.activeElement !== el && el.value.trim() !== '') efb_mobile_read_efb(el);
}
/** Next / Send: what stands in the step's boxes and was never read (filled in without an event) is read now, the mobile numbers always. */
async function efb_read_filled_efb(form_id, step) {
  const fs = document.querySelector(`#body_efb_${form_id} [data-step="step-${Number(step)}-efb"]`);
  if (!fs) return;
  for (const el of Array.from(fs.querySelectorAll('.emsFormBuilder_v'))) {
    if (!efb_box_filled_efb(el) || el.disabled || el.closest('.d-none, .efb-anim-hide')) continue;
    if (el.classList.contains('intlPhone')) {
      if (!(await efb_mobile_rules_efb(el, 2500))) efb_mobile_no_rules_efb = true;
      await efb_mobile_read_efb(el, true);
    } else if (!efb_box_known_efb(el, form_id)) { try { await handle_change_event_efb_v4(el, form_id); } catch (e) { /* the check that follows says what is missing */ } }
  }
}
/** A text box, list, tick or mark that holds something a visitor sees. */
function efb_box_filled_efb(el) {
  if (!['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) || !el.dataset.vid || /_(chl|oth_t)$/.test(el.id)) return false;
  if (el.type === 'checkbox' || el.type === 'radio') return el.checked;
  if (['hidden', 'file', 'submit', 'button', 'range', 'color'].includes(el.type)) return false;
  return String(el.value || '').trim() !== '' && !(el.tagName === 'SELECT' && (!el.selectedOptions[0] || el.selectedOptions[0].disabled || el.selectedOptions[0].id === 'efbNotingSelected')); // "Nothing selected" is no answer
}
/** Whether the form knows it: a row of the field, of this choice for ticks and marks. */
function efb_box_known_efb(el, form_id) {
  if (el.type !== 'checkbox' && el.type !== 'radio') return get_row_sendback_by_id_efb_v4(el.dataset.vid, form_id) !== -1;
  return sendBack_emsFormBuilder_pub.some((r) => r && r.id_ === el.dataset.vid && (r.id_ob === el.id || !r.id_ob) && efb_row_belongs_to_form_efb(r, form_id));
}

async function fun_validation_efb_v4(form_id) {
  var body_efb_v = document.getElementById('body_efb_' + form_id);
  if (body_efb_v) {
    current_s_efb = Number(body_efb_v.dataset.currentstep) || 1;
  }
  efb_steps_debug_efb('validation:start', {
    form_id: form_id,
    current_step: current_s_efb,
    body_found: !!body_efb_v,
    logic_runtime_found: typeof window.efb_logic_runtime !== 'undefined',
    logic_validate_found: typeof window.efb_logic_runtime !== 'undefined' && typeof window.efb_logic_runtime.validate === 'function',
    sendback_rows: Array.isArray(sendBack_emsFormBuilder_pub) ? sendBack_emsFormBuilder_pub.filter(Boolean).length : null,
    files_rows: Array.isArray(files_emsFormBuilder) ? files_emsFormBuilder.length : null,
    dom: efb_steps_dom_debug_efb(form_id, body_efb_v || document)
  });
  if (typeof window.efb_logic_runtime !== 'undefined' &&
      typeof window.efb_logic_runtime.validate === 'function') {
    let logicValidation = window.efb_logic_runtime.validate(form_id, current_s_efb);
    /* Only a blocked submit stops here. A required field it misses is a matter of the check below, which reads the
       "required" and "hidden" the rules have just set: it names every empty field, not the first, checks a repeater row by
       row, and stays with the step the visitor pressed Next on when a jump has moved them (QA5-014). */
    if (!logicValidation.valid && !logicValidation.submit_blocked && logicValidation.missing_field) {
      (logicValidation.missing_fields || [logicValidation.missing_field]).forEach((id) => { const lm = efb_get_by_id_in_form_efb(form_id, id + '_-message'); if (lm) hide_msg_efb(lm); });
      logicValidation = { valid: true };
    }
    efb_steps_debug_efb('validation:logic-result', {
      form_id: form_id,
      current_step: current_s_efb,
      result: logicValidation
    });
    if (!logicValidation.valid) {
      /* block_submit / end_form carry their own message in missing_name */
      const logicAlertMsg = logicValidation.submit_blocked && logicValidation.missing_name
        ? logicValidation.missing_name
        : efb_var.text.fillrequiredfields;
      alert_message_efb(logicAlertMsg, '', 6, 'warning');
      efb_steps_debug_efb('validation:stop:logic-invalid', {
        form_id: form_id,
        current_step: current_s_efb,
        submit_blocked: logicValidation.submit_blocked,
        missing_field: logicValidation.missing_field,
        missing_name: logicValidation.missing_name
      });
      return false;
    }
  }

  const defaultMsg = efb_var.text.enterTheValueThisField;
  let state = true;
  let idi = "null", refused_efb = null;
  let name_field = "";
  let valj_efb = efb_rpt_rows_for_checks_efb(get_structure_by_form_id_efb(form_id));
  let id_noti_message = valj_efb.steps > 1 ?  `step-${current_s_efb}-efb-msg` : 'alert_efb';
  efb_steps_debug_efb('validation:structure', {
    form_id: form_id,
    current_step: current_s_efb,
    rows: Array.isArray(valj_efb) ? valj_efb.length : null,
    first_row: valj_efb && valj_efb[0] ? {
      steps: valj_efb[0].steps,
      captcha: valj_efb[0].captcha,
      logic: valj_efb[0].logic,
      logic_rules_count: Array.isArray(valj_efb[0].logic_rules) ? valj_efb[0].logic_rules.length : 0
    } : null,
    notice_target_id: id_noti_message
  });
  efb_bulk_efb++; // F16: the summary speaks for the step, not each field
  try {
  for (let row in valj_efb) {
    if (valj_efb[row] && valj_efb[row].type === 'pdfview') continue; // R7 C5: nothing to fill (a stored "required" from JSON)
    let s =  get_row_sendback_by_id_efb_v4(valj_efb[row].id_,form_id);
    /* Skip validation for fields hidden by conditional logic (wrapper has d-none class,
     * or efb-anim-hide while the hide animation is still playing) */
    const _wrapper_v = efb_get_by_id_in_form_efb(form_id, valj_efb[row].id_);
    /* F10-B: a field inside a section hidden by Conditional Logic is hidden too (a closed section is not: its
     * region only carries the hidden attribute, so its required fields are still checked). */
    if (_wrapper_v && (_wrapper_v.classList.contains('d-none') || _wrapper_v.classList.contains('efb-anim-hide') || (_wrapper_v.closest && valj_efb[row].type !== 'section' && _wrapper_v.closest('[data-tag="section"].d-none, [data-tag="section"].efb-anim-hide')))) {
      if (Number(valj_efb[row].step) === Number(current_s_efb)) {
        efb_steps_debug_efb('validation:skip-hidden-field', {
          form_id: form_id,
          current_step: current_s_efb,
          row_index: row,
          field_id: valj_efb[row].id_,
          field_type: valj_efb[row].type,
          wrapper_classes: _wrapper_v.className
        });
      }
      continue;
    }
    // F09: a copy in a group hidden by Conditional Logic; the number of rows of a group (minimum / maximum).
    if (efb_rpt_hidden_efb(form_id, valj_efb[row])) continue;
    if (row > 1 && valj_efb[row].type === 'repeater' && current_s_efb == valj_efb[row].step && window.EFBRepeater) {
      const rptChk = window.EFBRepeater.check(form_id, valj_efb[row].id_);
      if (rptChk) {
        const rptMsg = efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_-message`);
        if (rptMsg) { rptMsg.textContent = rptChk.message; rptMsg.setAttribute('role', 'alert'); show_msg_efb(rptMsg); }
        if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
        continue;
      }
    }
    /* An email field holding text that is not an address. valid_email_emsFormBuilder()
     * already dropped the value, so an optional field used to submit without it,
     * silently, and a required one said "required" instead of what is wrong. */
    // F07: a field of several files: files still uploading, fewer than the minimum (§8.1).
    if (row > 1 && current_s_efb == valj_efb[row].step && (valj_efb[row].type == 'file' || valj_efb[row].type == 'dadfile')
      && typeof window.EFBUpload !== 'undefined' && window.EFBUpload.isMulti(valj_efb[row].id_, form_id)) {
      const upChk = window.EFBUpload.check(valj_efb[row].id_, form_id);
      if (upChk && upChk.code === 'uploading') continue; // Send waits for them (efb_uploads_settle_efb), as for a field of one file
      if (upChk) {
        const upMsgEl = efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_-message`);
        if (upMsgEl) { upMsgEl.textContent = upChk.message; upMsgEl.setAttribute('role', 'alert'); show_msg_efb(upMsgEl); }
        if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
        continue;
      }
    }
    // A recording that still runs ends here; one that cannot be stored holds the form up with its reason (recorder-efb.js).
    if (row > 1 && current_s_efb == valj_efb[row].step && /_recorder$/.test(valj_efb[row].type) && typeof efbRecSettle === 'function') {
      await efbRecSettle(valj_efb[row].id_);
      const rec = EFB_REC_STATE[valj_efb[row].id_];
      if (rec && rec.uploadState === 'invalid') {
        efbRecUpload(valj_efb[row].id_); // says why
        if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; refused_efb = idi; }
        continue;
      }
      if (efbRecHas(valj_efb[row].id_)) continue; // Send uploads it
    }
    // A chosen file that is not on the server: its reason, "Try again" and "Remove the file" at the field.
    if (row > 1 && current_s_efb == valj_efb[row].step && efb_file_failed_efb(valj_efb[row].id_, form_id)) {
      efb_file_note_efb(valj_efb[row].id_, form_id);
      if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; refused_efb = idi; }
      continue;
    }
    // F05: an "Other" choice without its text, fewer / more choices than allowed, a required ranking not ordered yet.
    if (row > 1 && current_s_efb == valj_efb[row].step && window.EfbChoices && !window.EfbChoices.check(valj_efb[row], form_id)) {
      if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
      continue;
    }
    // A map takes exactly its number of points (as the server does): too few are said here, at the map (maps-efb.js).
    if (row > 1 && current_s_efb == valj_efb[row].step && valj_efb[row].type === 'maps' && typeof window.efbMapsCheck === 'function' && !window.efbMapsCheck(valj_efb[row], form_id)) {
      if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
      continue;
    }
    // QA r6 G3-4: a required fill-in-the-blanks field names its empty blanks (the add-on's check), not "required".
    if (row > 1 && current_s_efb == valj_efb[row].step && valj_efb[row].type === 'blanks' && window.EFBBlanks && typeof EFBBlanks.check === 'function') {
      if (!EFBBlanks.check(valj_efb[row], form_id) && state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
      continue;
    }
    // F06: an advanced date typed but refused keeps its own message at the field.
    if (row > 1 && current_s_efb == valj_efb[row].step && efb_advdate_typed_invalid_efb(valj_efb[row], form_id)) {
      if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
      continue;
    }
    // A value nobody can change stops nobody: one its own rules refuse is left out by the server too.
    const shut_efb = row > 1 && current_s_efb == valj_efb[row].step ? efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_`) : null;
    if (shut_efb && shut_efb.type !== 'file' && String(shut_efb.value || '').trim() !== '' && (shut_efb.disabled || (shut_efb.readOnly && (valj_efb[row].disabled == true || (window.EfbRules && EfbRules.isReadonly(valj_efb[row])))))) {
      efb_clear_field_error_efb(shut_efb);
      if (s === -1 && valj_efb[row].required == true) await fun_sendBack_emsFormBuilder({ id_: valj_efb[row].id_, name: valj_efb[row].name, id_ob: shut_efb.id, amount: valj_efb[row].amount, type: valj_efb[row].type, value: shut_efb.value, session: sessionPub_emsFormBuilder, form_id: form_id });
      continue;
    }
    const masked_row_efb = row > 1 && typeof valj_efb[row].mask_preset === 'string' && valj_efb[row].mask_preset !== '';
    if (row > 1 && (masked_row_efb || ['email', 'tel', 'url', 'number', 'prcfld', 'password', 'date'].includes(valj_efb[row].type)) && current_s_efb == valj_efb[row].step) {
      // The same holds for phone, URL, number and masked (F01) fields: their change handlers drop an invalid value too.
      const typedEl = efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_`);
      if (typedEl && typeof typedEl.value === 'string' && (typedEl.value.trim() !== '' || typedEl.type === 'date' || typedEl.type === 'number') && !valid_typed_value_efb(masked_row_efb ? 'masked' : valj_efb[row].type, typedEl)) {
        if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
        continue; // the field already shows its "enter a valid …" message
      }
    }
    // F03: a field with rules is measured again on Next / Send (its change handler may not have run, e.g. a default value).
    const rulesEl = row > 1 && current_s_efb == valj_efb[row].step ? efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_`) : null;
    if (rulesEl && efb_rules_active_efb(valj_efb[row], form_id, rulesEl)) {
      if (typeof rulesEl.value === 'string' && rulesEl.value.trim() !== '') {
        const sbi = get_row_sendback_by_id_efb_v4(valj_efb[row].id_, form_id);
        const rulesVal = sbi !== -1 && sendBack_emsFormBuilder_pub[sbi] && typeof sendBack_emsFormBuilder_pub[sbi].value === 'string' && rulesEl.type !== 'password'
          ? sendBack_emsFormBuilder_pub[sbi].value : (rulesEl.tagName === 'TEXTAREA' ? sanitize_text_efb(rulesEl.value, true) : rulesEl.value);
        if (!efb_rules_check_efb(rulesEl, valj_efb[row], rulesVal, form_id)) {
          if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
          continue;
        }
      }
    }
    // F17: a part of a name or address with a value is checked again on Next / Send (a default, or a value the browser filled).
    // A list's part has no `${id}_` element, but a city list that could not load is a text box with that id
    // (EFBNameAddr.cityFailed): its typed value is checked too, so the visitor keeps the real reason, not "required".
    if (row > 1 && valj_efb[row].cmp_grp && window.EFBNameAddr && current_s_efb == valj_efb[row].step) {
      const naEl = efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_`);
      if (naEl && naEl.tagName !== 'SELECT' && typeof naEl.value === 'string' && naEl.value.trim() !== '') {
        const naR = window.EFBNameAddr.check(naEl, valj_efb[row], naEl.value);
        if (!naR.ok) {
          efb_set_field_error_efb(naEl, naR.msg);
          if (state == true) { state = false; idi = valj_efb[row].id_; name_field = valj_efb[row].name; }
          continue;
        }
      }
    }
    if (row > 1 && s === -1 && valj_efb[row].type === 'blanks' && current_s_efb == valj_efb[row].step && efb_blanks_take_efb(valj_efb[row], form_id)) s = get_row_sendback_by_id_efb_v4(valj_efb[row].id_, form_id);
    // A slider always stands at a number: a required one that nobody moved is sent with the number the visitor saw.
    if (row > 1 && s === -1 && valj_efb[row].type === 'range' && valj_efb[row].required == true && current_s_efb == valj_efb[row].step) {
      const rg = efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_`);
      if (rg && rg.value !== '') { await efb_slider_take_efb(rg, form_id); s = get_row_sendback_by_id_efb_v4(valj_efb[row].id_, form_id); }
    }
    // F17: the Saudi "short address or full address" group: with a valid short code the other parts are optional.
    if (row > 1 && window.EFBNameAddr && valj_efb[row].cmp_grp && window.EFBNameAddr.notRequired(valj_efb[row], form_id)) continue;
    // A calculation whose formula the owner left empty or broken has no result for anybody: it holds nobody up (as on the
    // server, Calc::submit_rows(); one that is an amount to pay does).
    if (row > 1 && valj_efb[row].type === 'calc' && valj_efb[row].calc_as_price != 1 && window.EFBCalc && EFBCalc.stuck && EFBCalc.stuck(valj_efb).includes(String(valj_efb[row].id_))) continue;
    if (row > 1 && valj_efb[row].required == true && current_s_efb == valj_efb[row].step) {
      const id = valj_efb[row].type == "yesNo" ? `${valj_efb[row].id_}_yn` : (fun_el_select_in_efb(valj_efb[row].type) == false ? `${valj_efb[row].id_}_` : `${valj_efb[row].id_}_options`);
      let el = efb_get_by_id_in_form_efb(form_id, `${valj_efb[row].id_}_-message`);
      let inputEl = efb_get_by_id_in_form_efb(form_id, id);

      const mxRow = efb_matrix_missing_efb(valj_efb[row], form_id);
      let fieldFailed = false;
      if (valj_efb[row].type=='file' || valj_efb[row].type=='dadfile'){
        let r = files_emsFormBuilder.findIndex(x => x.id_ == valj_efb[row].id_ && efb_row_belongs_to_form_efb(x, form_id));
        if (r !== -1) {
          fieldFailed = files_emsFormBuilder[r].hasOwnProperty('state') && Number(files_emsFormBuilder[r].state) == 0;
        } else {
          // Upload completed — entry removed from files_emsFormBuilder; check sendback for uploaded URL
          const sbIndx = sendBack_emsFormBuilder_pub.findIndex(x =>
            x.id_ === valj_efb[row].id_ &&
            efb_row_belongs_to_form_efb(x, form_id) &&
            x.value === '@file@' &&
            typeof x.url === 'string' &&
            x.url.length > 0
          );
          fieldFailed = sbIndx === -1;
        }
      } else {
        fieldFailed = !!mxRow || s == -1 || !is_required_value_filled_efb(sendBack_emsFormBuilder_pub[s], valj_efb[row].type);
      }
      efb_steps_debug_efb('validation:required-field', {
        form_id: form_id,
        current_step: current_s_efb,
        field_id: valj_efb[row].id_,
        field_name: valj_efb[row].name,
        field_type: valj_efb[row].type,
        sendback_index: s,
        sendback_row: s !== -1 ? sendBack_emsFormBuilder_pub[s] : null,
        input_id: id,
        input_found: !!inputEl,
        message_found: !!el,
        failed: fieldFailed
      });

      if (fieldFailed && inputEl && inputEl.dataset && inputEl.dataset.efbRefused === '1' && el && el.textContent.trim()) {
        if (state == true) { state = false; idi = valj_efb[row].id_, name_field = valj_efb[row].name; refused_efb = idi; }
      } else if (fieldFailed) {
        if (state == true) { state = false; idi = valj_efb[row].id_ , name_field = valj_efb[row].name }
        // Use custom required message if set, otherwise use default
        const fieldMsg = valj_efb[row].hasOwnProperty('customRequiredMsg') && valj_efb[row].customRequiredMsg.length > 0 ? valj_efb[row].customRequiredMsg : defaultMsg;
        const msg = efb_part_missing_efb(valj_efb[row], form_id) ? efb_na_text_efb() : fieldMsg;
        if (el && mxRow) efb_matrix_tell_efb(valj_efb[row].id_, form_id, el);
        else if (el) {
          el.textContent = msg;
          show_msg_efb(el);
        }
        if (inputEl && type_validate_efb(valj_efb[row].type) == true) {
          inputEl.className = colorBorderChangerEfb(inputEl.className, "border-danger");}
      } else {
        idi = valj_efb[row].id_;
        if (el) hide_msg_efb(el);
        if (inputEl && type_validate_efb(valj_efb[row].type) == true) inputEl.className = colorBorderChangerEfb(inputEl.className, "border-success");
        const v = sendBack_emsFormBuilder_pub.length>0 && (valj_efb[row].type == "multiselect" || valj_efb[row].type == "payMultiselect") && sendBack_emsFormBuilder_pub[s].hasOwnProperty('value') ? sendBack_emsFormBuilder_pub[s].value.split("@efb!") :"";
        if ((valj_efb[row].type == "multiselect" || valj_efb[row].type == "payMultiselect") && (v.length - 1) < valj_efb[row].minSelect) {
          name_field = valj_efb[row].name
          if (inputEl) inputEl.className = colorBorderChangerEfb(inputEl.className, "border-danger");
          if (el) {
            el.textContent = efb_var.text.minSelect + " " + efb_num_efb(valj_efb[row].minSelect)
            show_msg_efb(el);
          }
          if (state == true) { state = false; idi = valj_efb[row].id_ }
        }
      }
    }
  }
  } finally { efb_bulk_efb--; }

  if (state === true && valj_efb[0]) {
    var max_step_v = Number(valj_efb[0].steps) || 1;
    // F12 / F12b: only a visible widget of this form needs a row; an invisible one (v3, v2 invisible, …) gets its
    // token while sending, a form without a box (no service usable now: hidden field and minimum time) none.
    if (Number(current_s_efb) === max_step_v && Number(valj_efb[0].captcha) === 1 && (window.EFBCaptcha ? window.EFBCaptcha.needsWidgetToken(form_id) : !!document.querySelector('.g-recaptcha[data-formid="' + Number(form_id) + '"]'))) {
      var hasCaptcha = sendBack_emsFormBuilder_pub.findIndex(function(x) {
        return x != null && x.id_ === 'captcha_v2' && Number(x.form_id) === Number(form_id);
      }) !== -1;
      if (!hasCaptcha) {
        state = false;
        efb_steps_debug_efb('validation:captcha-missing', {
          form_id: form_id,
          current_step: current_s_efb,
          max_step: max_step_v
        });
        // F12b: the form's own text (cp_msg_required) in the box's live region and the alert; focus goes to the box.
        // QA2-011: a box whose service never loaded (blocked, offline) has nothing to tick: say so instead.
        var cpBox = document.querySelector('.efb-captcha[data-formid="' + Number(form_id) + '"]');
        // R6 G2-1: a widget that runs by itself has nothing to tick: the box says it is checking and the send goes on when it answers.
        if (!efb_captcha_noload_efb(cpBox) && window.EFBCaptcha && EFBCaptcha.wait && EFBCaptcha.wait(form_id, function () { var b = efb_find_in_form_efb(form_id, '#btn_send_efb'); if (!b || b.classList.contains('d-none')) b = efb_find_in_form_efb(form_id, '#next_efb'); if (b) b.click(); })) return false;
        var cpTxt = efb_captcha_noload_efb(cpBox) || (valj_efb[0].cp_msg_required ? String(valj_efb[0].cp_msg_required) : efb_var.text.checkedBoxIANotRobot);
        try { if (cpBox && window.EFBCaptcha) { window.EFBCaptcha.message(cpBox, cpTxt); const b = cpBox.closest('.efb-captcha-box'); if (b) b.focus(); } } catch (e) {}
        alert_message_efb(cpTxt === valj_efb[0].cp_msg_required ? efb_gate_escape_efb(cpTxt) : cpTxt, '', 8, 'warning');
        return false;
      }
    }
  }

  if (state===false) {
    efb_steps_debug_efb('validation:stop:required-invalid', {
      form_id: form_id,
      current_step: current_s_efb,
      first_invalid_id: idi,
      first_invalid_name: name_field,
      dom: efb_steps_dom_debug_efb(form_id, body_efb_v || document)
    });
    efb_invalid_step_efb(form_id, idi, refused_efb === idi ? [idi] : undefined);
    return false;
  }
  if (window.EFBInline && body_efb_v) EFBInline.hideSummary(body_efb_v);
  efb_steps_debug_efb('validation:success', {
    form_id: form_id,
    current_step: current_s_efb,
    dom: efb_steps_dom_debug_efb(form_id, body_efb_v || document)
  });
  return state
}

/* QA2-011: the sentence for a CAPTCHA box its service never drew (its script blocked or offline), else ''. */
function efb_captcha_noload_efb(box) {
  return box && box.getAttribute('data-provider') !== 'recaptcha_v3' && box.getAttribute('data-efb-rendered') !== '1' ? (efb_var.text.captchaNoLoad || 'The security check could not load. Check your connection, then reload the page.') : '';
}
/* R6 G2-4: the service refused the keys: back on the box's step, the server's sentence in the box (not the error view). false = no box. */
function efb_captcha_inline_efb(form_id, m) {
  const box = document.querySelector('.efb-captcha-box[data-formid="' + Number(form_id) + '"]');
  const msg = box && box.querySelector('.efb-captcha-msg');
  if (!msg) return false;
  let text = String(m || '');
  try { text = new DOMParser().parseFromString(text, 'text/html').body.textContent || ''; } catch (e) { text = text.replace(/<[^>]*>/g, ''); }
  efb_hide_submit_ajax_badge_efb(form_id);
  const t = valj_efb_new.find(x => x.id == form_id);
  if (typeof efb_go_to_step_direct === 'function') efb_go_to_step_direct(form_id, Number(box.getAttribute('data-step')) || (t && t.form_structer && Number(t.form_structer[0].steps)) || 1);
  msg.setAttribute('role', 'alert'); msg.setAttribute('aria-live', 'assertive'); msg.setAttribute('data-kind', 'error');
  msg.textContent = text.trim() || efb_var.text.captchaFailed || 'The security check could not be completed. Please try again.';
  setTimeout(() => { try { box.focus(); } catch (e) {} }, 120);
  return true;
}
/** F16-C: the problems of the shown step (every message box on screen, in page order) as summary items. */
function efb_step_errors_efb(form_id, only) {
  const body = document.getElementById('body_efb_' + form_id);
  if (!body || !window.EFBInline) return [];
  const fs = body.querySelector(`[data-step="step-${Number(body.dataset.currentstep) || 1}-efb"]`) || body;
  const out = [], seen = {};
  (only ? only.map((id) => efb_get_by_id_in_form_efb(form_id, `${id}_-message`)) : Array.from(fs.querySelectorAll('[id$="-message"]'))).forEach((m) => {
    if (!m || m.style.display === 'none' || !m.textContent.trim() || (m.closest && m.closest('.d-none, .efb-anim-hide'))) return;
    const id = m.id.replace(/_?-message$/, '');
    if (seen[id]) return;
    seen[id] = 1;
    out.push({ id: id, label: EFBInline.labelOf(body, id), message: m.textContent.trim() });
  });
  return out;
}
/** F16-C: Next / Send stopped: the error summary (form key err_summary), else the toast and the first field focused. */
function efb_invalid_step_efb(form_id, first_id, only) {
  const body = document.getElementById('body_efb_' + form_id);
  const items = efb_step_errors_efb(form_id, only);
  if (window.EFBInline && body && items.length && efb_on_efb((efb_rows_efb(form_id)[0] || {}).err_summary)) {
    EFBInline.summary(body, items, { box: body.querySelector('.efb-errsum') });
    return;
  }
  // Only the map is left and it has too few points: the toast says that too, not "required fields".
  const map = items.length === 1 && window.efbMapsCheck ? efb_rows_efb(form_id).find((r) => r && r.id_ === items[0].id && r.type === 'maps') : null;
  const own = map ? items[0].message === efb_na_text_efb() || !efbMapsCheck(map, form_id) : items.length === 1 && (efb_file_failed_efb(items[0].id, form_id) || (typeof efbRecHeld === 'function' && efbRecHeld(items[0].id)) || items[0].message !== efb_var.text.enterTheValueThisField); // one field, one reason: the toast says it too
  alert_message_efb(own ? efb_esc_text_efb(items[0].message) : only ? (efb_var.text.pleaseEnterVaildValue || 'Please enter a valid value.') : efb_var.text.fillrequiredfields, '', 8, 'warning');
  const id = items.length ? items[0].id : first_id;
  if (!id || id === 'null') return;
  smoothy_scroll_postion_efb(id, form_id);
  const t = efb_field_target_efb(form_id, id), mx = t && t.closest && t.closest('.t-matrix[data-id]');
  if (mx) smoothy_scroll_postion_efb(mx.id, form_id); // a long Matrix: to the row that is missing, not to its first one
  if (t) { try { t.focus({ preventScroll: true }); } catch (e) { /* not focusable */ } }
}

function noti_message_efb_v4(message, alert ,id,form_id=0){
  alert = alert ? `alert-${alert}` : 'alert-info';
  let d = document.querySelector(`#${id}[data-formid="${form_id}"]`);
  if(d.querySelector('#noti_content_efb')){
    d.querySelector('#noti_content_efb').remove()
  }
    // F12: appended, not "innerHTML +=": rewriting the card re-created the CAPTCHA widget from its HTML (its
    // handlers and iframe state lost: a solved widget no longer answered) and emptied what the visitor typed.
    d.insertAdjacentHTML('beforeend', ` <div id="noti_content_efb" class="efb w-75 mt-0 my-1 alert-dismissible alert ${alert}  ${efb_var.rtl == 1 ? 'rtl-text' : ''}" role="alert">
    <p class="efb my-0">${message}</p>
  </div>`);
}

/* QA r8 B6: what a visitor reads when a part of the form cannot work here: the calm partNaVis, never "contact the
   site administrator" (tfnapca); while partNaVis is not translated, the first sentence of the translated tfnapca. */
function efb_na_text_efb() {
  const t = (typeof ajax_object_efm === 'object' && ajax_object_efm && ajax_object_efm.text) || {}, en = 'This part of the form is not available right now.';
  const old = String(t.tfnapca || ''), v = t.partNaVis || '';
  if (v && (v !== en || old === '' || old.indexOf('This field is currently') === 0)) return v;
  const m = old.match(/^(.+?[.!?\u061F\u06D4\u3002])\s+\S/u);
  return m ? m[1] : (old || en);
}

/* WORLD-10: a field whose add-on script did not arrive (404, blocked) has nothing to fill in: no map drawn, a drawing board
 * that neither the add-on nor the plain pad has wired yet. It is said so, not "This field is required." */
function efb_part_missing_efb(row, form_id) {
  // A map is drawn a second after the page: until then it is on its way, not missing.
  if (row.type === 'maps' && typeof efbCreateMap === 'function' && (window.L || window.efbLeafletLoading || performance.now() < 5000)) return false;
  if (row.type === 'maps') return Number(row.mark) > 0 && !Object.values(typeof maps_efb === 'object' && maps_efb || {}).some((m) => m && m.r && m.r.id_ === row.id_ && Number(m.form_id) === Number(form_id));
  const pad = row.type === 'esign' ? efb_get_by_id_in_form_efb(form_id, `${row.id_}_`) : null;
  return !!(pad && pad.dataset.board === '1' && !pad._efbSignBound);
}
/* A required Matrix with req_rows (every Matrix added since 4.4.0) wants an answer in each row: the first row without one.
 * Without the key one answered row is enough, as ever. Twin: validate_required_fields_present_efb(). */
function efb_matrix_missing_efb(f, form_id) {
  if (!f || f.type !== 'table_matrix' || Number(f.req_rows) !== 1 || f.required != true) return null;
  return get_structure_by_form_id_efb(form_id).find((r) => r && r.type === 'r_matrix' && r.parent === f.id_ && !sendBack_emsFormBuilder_pub.some((x) => x && x.id_ob === r.id_ && String(x.value || '').trim() && efb_row_belongs_to_form_efb(x, form_id))) || null;
}
/** Names that row in the Matrix's message box m and marks it; false = nothing is missing. */
function efb_matrix_tell_efb(id, form_id, m) {
  const f = get_structure_by_form_id_efb(form_id).find((r) => r && r.id_ === id && r.type === 'table_matrix'), r = efb_matrix_missing_efb(f, form_id);
  const box = efb_get_by_id_in_form_efb(form_id, `${id}_options`), el = r && efb_get_by_id_in_form_efb(form_id, r.id_);
  if (box) box.querySelectorAll('[role="radiogroup"][aria-invalid]').forEach((g) => g.removeAttribute('aria-invalid'));
  if (!r) return false;
  const n = String(r.value || f.name || '').trim();
  m.textContent = n + (/[?!.:\u061F]$/.test(n) ? ' ' : ': ') + (f.customRequiredMsg || efb_var.text.enterTheValueThisField);
  show_msg_efb(m);
  if (el && window.EFBInline) EFBInline.setError(el, m.textContent, { msgEl: m });
  const line = [...document.querySelectorAll(`#body_efb_${Number(form_id)} .efb-errsum a`)].find((a) => a.dataset.efbField === id); // the list of errors on screen goes on with it
  if (line) line.lastChild.nodeValue = (line.children.length ? ': ' : '') + m.textContent;
  return true;
}
/* Fill in the blanks without the add-on's script: its boxes are on the page, so what is typed in them is the answer all the same. */
function efb_blanks_take_efb(row, form_id) {
  const body = document.getElementById('body_efb_' + form_id);
  if (window.EFBBlanks || !body) return false;
  const ans = Array.from(body.querySelectorAll('.efb-fib-in')).filter((b) => b.dataset.vid === row.id_).map((b) => b.value.split('@efb!').join('')), empty = ans.filter((v) => !v.trim()).length;
  if (!ans.length || empty === ans.length || (empty && Number(row.required) === 1)) return false;
  fun_sendBack_emsFormBuilder({ id_: row.id_, name: row.name, id_ob: row.id_ + '_', amount: row.amount, type: 'blanks', value: ans.join('@efb!'), session: sessionPub_emsFormBuilder, form_id: form_id });
  return true;
}
/* A page may print a jQuery of its own after this file: the calendars of the add-ons stay on the first one and are lent
 * to it. A calendar that cannot start leaves a box to type the date in, checked as usual; it never locks the form. */
const efb_jq_efb = window.jQuery;
function efb_picker_jq_efb(name) { return [efb_jq_efb, window.jQuery].find((j) => j && j.fn && j.fn[name]); }
function efb_start_picker_efb(start, name) {
  try {
    const own = efb_picker_jq_efb(name), f = window.jQuery && window.jQuery.fn;
    if (own && f && !f[name]) f[name] = own.fn[name];
    start();
  } catch (e) { console.warn('[EFB] ' + name, e); }
}
/* The Persian calendar is drawn at the end of the page, under an open <dialog> (the pop-up form) and out of reach of the
 * pointer: opened from a field of a dialog, it moves into that dialog, below the field. */
function efb_calendar_in_dialog_efb(el) {
  const dlg = el.closest('dialog');
  if (!dlg || el._efbCalendar) return;
  el._efbCalendar = true;
  const place = () => setTimeout(() => { // after the calendar has shown and placed itself
    const cal = document.getElementById(el.getAttribute('pdp-id') || '');
    if (!cal || !dlg.open || !cal.offsetWidth) return;
    if (cal.parentNode !== dlg) dlg.appendChild(cal);
    const box = el.getBoundingClientRect(), at = cal.getBoundingClientRect(), d = dlg.getBoundingClientRect();
    const left = Math.max(d.left + 4, Math.min(box.left, d.left + dlg.clientWidth - at.width - 4));
    cal.style.left = (parseFloat(cal.style.left) || 0) + left - at.left + 'px';
    cal.style.top = (parseFloat(cal.style.top) || 0) + box.bottom + 4 - at.top + 'px';
    cal.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }, 0);
  ['focus', 'click'].forEach((n) => el.addEventListener(n, place));
  window.addEventListener('resize', place);
}
function call_fun_jalali_datepicker_efb_v4(){
  if(typeof load_style_persian_data_picker_efb =="function"){
    efb_start_picker_efb(load_style_persian_data_picker_efb, 'persianDatepicker');
  }else{
    setTimeout(() => {
      console.warn('[EFB] Jalali date picker add-on is not loaded');
      alert_message_efb('', efb_na_text_efb(), 20 , 'info');
    }, 1000);
  }
}

function call_fun_hijri_datapicker_efb_v4(){
  if(typeof  load_hijir_data_picker_efb=="function"){
    efb_start_picker_efb(load_hijir_data_picker_efb, 'hijriDatePicker');
  }else{
    setTimeout(() => {
      console.warn('[EFB] Hijri date picker add-on is not loaded');
      alert_message_efb('', efb_na_text_efb(), 20 , 'info');
    }, 1000);
  }
}
const fun_sid_efb =(form_id)=>{
  let vj = valj_efb_new.find(x=>x.id==form_id);
  const sid = vj.sid;
  valj_efb = vj.form_structer;
  formNameEfb = valj_efb[0].formName;
  captcah = valj_efb[0].hasOwnProperty('captcha') ? valj_efb[0].captcha : false;
  let r=  {sid:sid,type:vj.type,formName:formNameEfb,captcah:captcah};
  if(vj.hasOwnProperty('nonce_msg')){
    r = Object.assign(r,{nonce_msg:vj.nonce_msg});
  }
  return r;
}

const speed_test_efb=()=>{
    if ('connection' in navigator) {
      const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;

      if( connection.downlink<1){
        return 'slow';
      }else if(connection.downlink>=1 && connection.downlink<2){
        return 'medium';
      }else {
        return 'fast'
      }
  } else {
     return 'notSupported';
  }
}

const check_form_payment_filled_efb = (form_id=0) =>{
  const payment_method =['paypal','stripe','persiapay' ,'zarinpal'];
  let valj_efb;
  try { valj_efb = efb_rpt_rows_for_checks_efb(get_structure_by_form_id_efb(form_id)); }
  catch (e) { valj_efb = window.valj_efb; }
  if(!Array.isArray(valj_efb) || !valj_efb[0]) return false;
  if(valj_efb[0].type != 'payment') return true;

  // Conditional-logic forms must stay on the page after payment: the payment
  // rules (is_paid / amount_*) may reveal or require fields the user still has
  // to fill, so the form is never auto-submitted — only re-evaluated.
  if (typeof EFBConditionalLogic !== 'undefined' && EFBConditionalLogic &&
      typeof EFBConditionalLogic.hasActiveRules === 'function' &&
      EFBConditionalLogic.hasActiveRules(valj_efb)) {
    const logicRuntime = efb_get_logic_runtime_efb();
    if (logicRuntime) logicRuntime.evaluate(form_id);
    return false;
  }
  let necessary_fields_filed = [];
  let is_getway_last_filed = false;
  last_row_index = valj_efb.length - 1;
  const steps = Number(valj_efb[0].steps);
  const peyment_type = valj_efb[last_row_index].type.toLowerCase();
  if(payment_method.includes(peyment_type)){
    is_getway_last_filed = true;
  }else{
    return false;
  }

  for (let row in valj_efb) {

    if (valj_efb[row].hasOwnProperty('required') && valj_efb[row].required == true) {
      necessary_fields_filed.push(valj_efb[row].id_);
    }
  }
    for(let i=0; i<necessary_fields_filed.length; i++){
      const field_id = necessary_fields_filed[i];
      const s =  get_row_sendback_by_id_efb_v4(field_id, form_id);
      if(s == -1){
        return false;
      }
    }
    const bdy = document.getElementById(`body_efb_${form_id}`);
    if(!bdy) return false;
    if(steps==1){
      const btn_el =bdy.querySelector('#btn_send_efb');
      btn_navigate_handle_efb(form_id , 'payment' , 'btn_send_efb' , btn_el);

    }else{
      bdy.dataset.currentstep = steps;
      current_s_efb = steps;
      const btn_el =bdy.querySelector('#next_efb');
      btn_navigate_handle_efb(form_id , 'payment' , 'next_efb' , btn_el);

    }

}

/* ---------------------------------------------------------------------------------------------
 * F11: the form gate in the page (docs/feature-gaps/F11-form-limits-resume.fa.md, "رندر").
 * The server decides (render, forms/session/prepare, every submit); these only show it.
 * efb_gate_card_html_efb() is the twin of Form_Gate::card_html() (tests/test-f11-parity.js).
 * A card in "swap" mode sits in a cacheable page (widget, popup) next to the hidden or shown
 * form: prepare says which one is right now. A card in "card" mode (or a hidden one that only
 * carries the next change) reloads the page when the form opens or closes within a day.
 * ------------------------------------------------------------------------------------------- */
const EFB_GATE_ICONS = { open: 'bi-check2-circle', pending: 'bi-hourglass-split', closed: 'bi-calendar-x', full: 'bi-people-fill', limited: 'bi-person-check', role: 'bi-shield-lock-fill', hours: 'bi-clock-history', locked: 'bi-lock-fill' };
function efb_gate_escape_efb(v) {
  return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}
function efb_gate_card_html_efb(state, message, fid, next, mode) {
  state = Object.prototype.hasOwnProperty.call(EFB_GATE_ICONS, state) ? state : 'closed';
  const hidden = state === 'open' ? ' d-none' : '';
  const n = next ? String(Math.floor(Number(next)) || '') : '';
  return '<div class="efb efb-gate-card text-center my-4 p-4' + hidden + '" id="efb-gate-' + (parseInt(fid, 10) || 0) + '" role="status" data-efb-gate="' + state + '" data-efb-gate-next="' + n + '" data-efb-gate-mode="' + (mode === 'swap' ? 'swap' : 'card') + '" data-formid="' + (parseInt(fid, 10) || 0) + '">'
    + '<div class="efb efb-gate-icon display-4 mb-2" aria-hidden="true"><i class="efb ' + EFB_GATE_ICONS[state] + '"></i></div>'
    + '<p class="efb efb-gate-msg fs-5 mb-0" dir="auto" style="unicode-bidi:plaintext">' + efb_gate_escape_efb(message) + '</p>'
    + '</div>';
}
/* The language's digits (twin of Form_Gate::locale_digits()). */
function efb_gate_digits_efb(s, locale) {
  const lang = String(locale || '').toLowerCase().split(/[_-]/)[0];
  let base = 0;
  if (['fa', 'ps', 'azb', 'haz'].includes(lang)) base = 0x06F0;
  else if (['ar', 'ary', 'arq', 'ckb', 'ur'].includes(lang)) base = 0x0660;
  if (!base) return String(s);
  return String(s).replace(/[0-9]/g, (d) => String.fromCharCode(base + Number(d)));
}
function efb_gate_left_html_efb(left, fid, text, locale, grouped) {
  const t = String(text || '%s places left').replace('%s', efb_gate_digits_efb(grouped != null ? grouped : String(left), locale));
  return '<p class="efb efb-gate-left text-center fs-6 my-2" id="efb-gate-left-' + (parseInt(fid, 10) || 0) + '" aria-live="polite" data-left="' + (parseInt(left, 10) || 0) + '">' + efb_gate_escape_efb(t) + '</p>';
}
function efb_gate_locale_efb() {
  try { if (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.language) return ajax_object_efm.language; } catch (e) {}
  try { return document.documentElement.lang || ''; } catch (e) { return ''; }
}
/* The visitor's gate now (POST forms/gate/state: 200 with {state, code, message, next, left}; a
 * closed form is an answer there, so the page logs no failed request and no session is made). */
async function efb_gate_state_efb(fid) {
  const rest = (typeof efb_request_health !== 'undefined' && efb_request_health.rest_url) ? efb_request_health.rest_url
    : ((typeof efb_var !== 'undefined' && efb_var.rest_url) ? efb_var.rest_url + 'Emsfb/v1/' : '/wp-json/Emsfb/v1/');
  const r = await fetch(rest + 'forms/gate/state', { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ form_id: Number(fid) }) });
  if (!r.ok) return null;
  return efb_json_efb(r);
}
/* Show the card or the form of one cached widget, as the server answers now. */
async function efb_gate_check_efb(fid) {
  const card = document.getElementById('efb-gate-' + fid);
  const body = document.getElementById('body_efb_' + fid);
  if (!card) return null;
  let v = null;
  try { v = await efb_gate_state_efb(fid); } catch (e) { v = null; }
  if (!v || typeof v.state !== 'string') return null; // no answer: the page stays as printed, the submit decides
  const state = Object.prototype.hasOwnProperty.call(EFB_GATE_ICONS, v.state) ? v.state : 'closed';
  const message = v.message || '';
  const next = Number(v.next) || 0;
  const left = v.left != null ? Number(v.left) : null;
  card.outerHTML = efb_gate_card_html_efb(state, message, fid, next, 'swap');
  if (body) body.classList.toggle('d-none', state !== 'open');
  const oldLeft = document.getElementById('efb-gate-left-' + fid);
  if (state !== 'open') { if (oldLeft) oldLeft.remove(); } // QA2-016: no "N places left" over a closed or full form
  else if (left != null) {
    const t = v.left_text ? String(v.left_text) : ((typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.text) ? ajax_object_efm.text.limLeft : '');
    const html = efb_gate_left_html_efb(left, fid, t, efb_gate_locale_efb()); // left_text: the server's sentence, digits included
    if (oldLeft) oldLeft.outerHTML = html; else if (body) body.insertAdjacentHTML('beforebegin', html);
  }
  efb_gate_timer_efb(fid, next, 'swap');
  return state;
}
function efb_gate_timer_efb(fid, next, mode) {
  const at = Number(next) * 1000;
  if (!at) return;
  const wait = at - Date.now() + 1500;
  if (wait <= 0 || wait > 86400000) return;
  setTimeout(() => {
    if (mode === 'swap') efb_gate_check_efb(fid);
    else { try { location.reload(); } catch (e) {} }
  }, wait);
}
function efb_gate_boot_efb(root) {
  const cards = (root || document).querySelectorAll('[data-efb-gate]');
  cards.forEach((card) => {
    const fid = Number(card.getAttribute('data-formid')) || 0;
    if (!fid) return;
    if (card.getAttribute('data-efb-gate-mode') === 'swap') efb_gate_check_efb(fid);
    else efb_gate_timer_efb(fid, card.getAttribute('data-efb-gate-next'), 'card');
  });
}
/* F11-H: popup forms (native <dialog>, showModal): Esc and the close button close it, the focus goes
 * back to the button that opened it, efb:popup-open (and a resize) lets maps, the signature pad and
 * intl-tel-input measure again. popup_delay > 0 opens it once per browser session. */
function efb_popup_open_efb(fid, opener) {
  const dlg = document.getElementById('efb-dlg-' + fid);
  if (!dlg || dlg.open) return false;
  if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
  dlg._efbOpener = opener || document.getElementById('efb-dlg-open-' + fid);
  try { document.dispatchEvent(new CustomEvent('efb:popup-open', { detail: { formId: Number(fid), dialog: dlg } })); } catch (e) {}
  try { window.dispatchEvent(new Event('resize')); } catch (e) {}
  return true;
}
function efb_popup_close_efb(fid) {
  const dlg = document.getElementById('efb-dlg-' + fid);
  if (!dlg) return;
  if (typeof dlg.close === 'function') dlg.close(); else dlg.removeAttribute('open');
}
function efb_popup_boot_efb(root) {
  (root || document).querySelectorAll('[data-efb-popup]').forEach((btn) => {
    if (btn._efbPopup) return;
    btn._efbPopup = true;
    const fid = btn.getAttribute('data-efb-popup');
    btn.addEventListener('click', () => efb_popup_open_efb(fid, btn));
    const dlg = document.getElementById('efb-dlg-' + fid);
    if (dlg) {
      dlg.addEventListener('close', () => { const o = dlg._efbOpener || btn; try { o.focus(); } catch (e) {} });
      dlg.addEventListener('click', (e) => { if (e.target === dlg) efb_popup_close_efb(fid); });
      const x = dlg.querySelector('[data-efb-popup-close]');
      if (x) x.addEventListener('click', () => efb_popup_close_efb(fid));
    }
    const delay = Number(btn.getAttribute('data-efb-popup-delay')) || 0;
    if (delay > 0) {
      let seen = false;
      try { seen = sessionStorage.getItem('efb_popup_' + fid) === '1'; } catch (e) {}
      if (!seen) setTimeout(() => { if (efb_popup_open_efb(fid, btn)) { try { sessionStorage.setItem('efb_popup_' + fid, '1'); } catch (e) {} } }, delay * 1000);
    }
  });
}
/* The colours of a form in the page it stands in. A class is added only when that leaves fewer texts hard to read, and no
 * colour the owner chose is changed: on a dark page the form gets a white sheet of its own (.efb-sheet .efb-ink); a card, a
 * pop-up or a password box is white already, so only the theme's light text is not taken (.efb-ink); a ground the owner
 * made dark keeps its colour and gets light text (.efb-dark); a box that stayed white on a light page does not take the
 * light text meant for a dark ground (.efb-ink-on: what says its own colour keeps it). Looked at again when the page changes its mode. */
const efb_tone_efb = (() => {
  const seen = new Map(); let cx = null;
  const rgba = (c) => {
    if (seen.has(c)) return seen.get(c);
    const m = /^rgba?\(([\d.]+), ([\d.]+), ([\d.]+)(?:, ([\d.]+))?\)$/.exec(c); if (m) return [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : +m[4]];
    if (!cx) { const k = document.createElement('canvas'); k.width = k.height = 1; cx = k.getContext('2d', { willReadFrequently: true }); }
    cx.clearRect(0, 0, 1, 1); cx.fillStyle = '#000'; cx.fillStyle = c; cx.fillRect(0, 0, 1, 1);
    const d = cx.getImageData(0, 0, 1, 1).data, r = [d[0], d[1], d[2], d[3] / 255];
    seen.set(c, r); return r;
  };
  const over = (a, b) => [0, 1, 2].map((i) => a[i] * a[3] + b[i] * (1 - a[3]));
  const lum = (c) => { const f = (v) => { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }; return .2126 * f(c[0]) + .7152 * f(c[1]) + .0722 * f(c[2]); };
  const ratio = (a, b) => { const x = lum(a) + .05, y = lum(b) + .05; return x > y ? x / y : y / x; };
  /* The colour behind an element; null when a picture is behind it. A gradient counts as the middle of its colours. */
  const ground = (el, memo) => {
    if (!el || el.nodeType !== 1) return [255, 255, 255];
    if (memo && memo.has(el)) return memo.get(el);
    const s = getComputedStyle(el), img = s.backgroundImage, c = rgba(s.backgroundColor), g = img.includes('gradient(') ? (img.match(/(?:rgba?|oklch|oklab|color)\([^()]+\)/g) || []).map(rgba) : [];
    let r;
    if (img.includes('url(')) r = null;
    else {
      const up = c[3] > .98 ? c : ground(el.parentElement, memo);
      r = up && over(c, up);
      if (r && g.length) r = over([0, 1, 2, 3].map((i) => g.reduce((t, x) => t + x[i], 0) / g.length), r);
    }
    if (memo) memo.set(el, r);
    return r;
  };
  const weak = (root) => {
    const memo = new Map(); let n = 0;
    root.querySelectorAll(':not(script, style, option, svg, svg *)').forEach((e) => {
      if (![...e.childNodes].some((t) => t.nodeType === 3 && t.data.trim())) return;
      const g = ground(e, memo); if (g && ratio(over(rgba(getComputedStyle(e).color), g), g) < 3) n++;
    });
    return n;
  };
  const typed = 'input:not([type=checkbox], [type=radio], [type=range], [type=color], [type=button], [type=submit], [type=reset], [type=hidden], [type=file]), select, textarea';
  const pale = (root) => { const memo = new Map(); return [...root.querySelectorAll(typed)].filter((e) => { const c = getComputedStyle(e).color, g = !e.disabled && c !== e.style.getPropertyValue('--efb-in') && ground(e, memo); return g && ratio(over(rgba(c), g), g) < 3; }).length; };
  /* The typed-text colour the owner gave a field, kept beside .efb-ink-in: a rule printed in the page that names the form and has won, or the builder's colour class. */
  const chosen = (root) => {
    const same = (c) => rgba(c).join(), rules = [...document.styleSheets].flatMap((s) => { try { return s.href ? [] : [...s.cssRules]; } catch (e) { return []; } }).filter((r) => r.style && r.style.color && /efb/i.test(r.selectorText));
    root.querySelectorAll(typed).forEach((e) => {
      let c = getComputedStyle(e).color; const k = /\btext-(colorDEfb-\w+|white|light|info|warning|pinkEfb|success|danger|primary|secondary)\b/.exec(e.className);
      if (!rules.some((r) => same(r.style.color) === same(c) && e.matches(r.selectorText))) {
        if (!k) return;
        const i = document.createElement('i'); i.className = 'efb ' + k[0]; root.append(i); c = getComputedStyle(i).color; i.remove();
      }
      e.style.setProperty('--efb-in', c);
    });
  };
  return (root) => {
    const place = root.parentElement, l = root.classList, box = !l.contains('body_efb') || l.contains('card'); if (!place) return;
    const g = ground(place) || (lum(rgba(getComputedStyle(place).color)) > .5 ? [0, 0, 0] : [255, 255, 255]), now = getComputedStyle(root), k = g.map(Math.round).join() + (l.contains('efb-sheet') ? root._efbBg : now.backgroundColor);
    if (root._efbTone === k || (!box && root.closest('dialog') && rgba(now.backgroundColor)[3] <= .5)) return; /* in a pop-up: only a form with a ground of its own */
    l.add('efb-still'); l.remove('efb-sheet', 'efb-ink', 'efb-dark', 'efb-ink-in', 'efb-ink-on');
    const own = rgba(root._efbBg = now.backgroundColor), solid = own[3] > .5 || now.backgroundImage !== 'none';
    root._efbTone = g.map(Math.round).join() + root._efbBg;
    if (!box) l.toggle('efb-own-bg', own[3] > .02 || solid || parseFloat(now.borderLeftWidth) > 0);
    const b = box || solid ? ground(root) : g, dark = b && lum(b) <= .18, add = !b ? [] : dark ? (box || solid ? [['efb-dark']] : [['efb-sheet', 'efb-ink'], ['efb-dark']]) : lum(g) <= .18 ? [['efb-ink']] : box ? [['efb-ink-on']] : [];
    if (add.length) { const n = weak(root); if (n) for (const x of add) { l.add(...x); if (weak(root) < n) break; l.remove(...x); } }
    if (pale(root)) { chosen(root); const n = pale(root); if (n) { l.add('efb-ink-in'); if (pale(root) >= n) l.remove('efb-ink-in'); } }
    void root.offsetWidth; l.remove('efb-still');
  };
})();
function efb_tone_boot_efb() {
  const w = [], list = () => document.querySelectorAll('.body_efb, dialog.efb-popup, .efb-acc-card, .efb-land-card'), all = () => list().forEach((r) => { try { efb_tone_efb(r); } catch (e) {} });
  /* once soon, once when a slow fade is over */
  const later = () => { w.splice(0).forEach(clearTimeout); [350, 1800].forEach((t) => w.push(setTimeout(all, t))); };
  all(); window.addEventListener('load', all);
  document.addEventListener('efb:repeater:rowadded', () => { list().forEach((r) => { r._efbTone = 0; }); all(); });
  try { matchMedia('(prefers-color-scheme: dark)').addEventListener('change', later); } catch (e) {}
  if (window.MutationObserver) {
    const page = [document.documentElement, document.body], up = new Set(), seen = new MutationObserver(later); page.forEach((e) => seen.observe(e, { attributes: true }));
    list().forEach((r) => { for (let e = r.parentElement; e && !page.includes(e); e = e.parentElement) up.add(e); });
    up.forEach((e) => seen.observe(e, { attributes: true, attributeFilter: ['class', 'data-theme', 'data-bs-theme', 'data-color-scheme', 'data-mode', 'data-scheme'] }));
  }
}
/* A theme's script that draws its own lists (Nice Select, Select2 ...) reports a choice through jQuery only, which a listener of
 * the browser does not hear: the visitor's choice is passed on as the browser's own event. */
function efb_theme_lists_efb() {
  const $ = window.jQuery; if (!$ || !$.fn || !$.fn.on) return;
  $(document).on('change', '.body_efb select, dialog.efb-popup select', (e) => { if (!e.originalEvent && e.isTrigger) e.target.dispatchEvent(new Event('change', { bubbles: true })); });
}
if (typeof document !== 'undefined' && typeof window !== 'undefined' && !window.EFB_GATE_NO_BOOT) {
  if (document.body) efb_tone_boot_efb(); else document.addEventListener('DOMContentLoaded', efb_tone_boot_efb);
  efb_theme_lists_efb();
  const efbF11Boot = () => { efb_gate_boot_efb(document); efb_popup_boot_efb(document); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', efbF11Boot);
  else setTimeout(efbF11Boot, 0);
}

/* ---------------------------------------------------------------------------------------------
 * F11-E/F: "Save and continue later" and partial answers (docs/feature-gaps/F11-form-limits-resume.fa.md
 * §5, §6). The server keeps only what it may (Emsfb\Drafts::clean_rows); the browser leaves out the
 * same types first. Routes: forms/draft/save|load|email|discard, forms/partial/save (runtime token,
 * nonce, same origin). The resume token lives in sessionStorage of this tab only.
 * ------------------------------------------------------------------------------------------- */
const EFB_DRAFT_NOT_SAVED = ['password', 'file', 'dadfile', 'esign', 'audio_recorder', 'video_recorder', 'screen_recorder', 'image', 'document', 'media', 'allformat', 'zip',
  'stripe', 'paypal', 'persiaPay', 'persiapay', 'zarinPal', 'payment', 'captcha_v2', 'ttlprc', 'html', 'heading', 'section', 'pdfview', 'link', 'step', 'steps', 'w_link'];
function efb_f11_text_efb(k, fb) {
  try { const t = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.text) ? ajax_object_efm.text : null; if (t && t[k]) return t[k]; } catch (e) {}
  return fb;
}
function efb_f11_flag_efb(k) {
  try { return !!(typeof ajax_object_efm !== 'undefined' && ajax_object_efm.f11 && ajax_object_efm.f11[k]); } catch (e) { return false; }
}
function efb_f11_row0_efb(fid) {
  try { const s = get_structure_by_form_id_efb(Number(fid)); return Array.isArray(s) && s[0] ? s[0] : null; } catch (e) { return null; }
}
const efb_f11_on_efb = (v) => ['1', 'true', 1, true].includes(v);
/* The answers of one form that a draft may keep (no password, file, signature, payment, …). */
function efb_draft_rows_efb(fid) {
  if (typeof sendBack_emsFormBuilder_pub === 'undefined' || !Array.isArray(sendBack_emsFormBuilder_pub)) return [];
  const gw = (typeof efb_var !== 'undefined' && efb_var && efb_var.pay && Array.isArray(efb_var.pay.gateways)) ? efb_var.pay.gateways : [];
  const rows = sendBack_emsFormBuilder_pub.filter((r) => r && typeof r === 'object' && Number(r.form_id) === Number(fid)
    && !EFB_DRAFT_NOT_SAVED.includes(String(r.type || '')) && !gw.includes(String(r.type || ''))
    && !(r.id_ob && document.getElementById(r.id_ob) && document.getElementById(r.id_ob).closest('[data-efb-logic-hidden="1"], .efb-logic-hidden')));
  // F09: saved as sent (each child's own id with rg / ri), so the server's draft keeps them.
  return (typeof efb_repeater_wire_rows_efb === 'function' ? efb_repeater_wire_rows_efb(rows, fid) : rows)
    .map((r) => { const o = {}; ['id_', 'id_ob', 'name', 'type', 'value', 'amount', 'form_id', 'qty', 'ids', 'rg', 'ri'].forEach((k) => { if (r[k] !== undefined) o[k] = r[k]; }); return o; });
}
function efb_f11_step_efb(fid) {
  const b = document.getElementById('body_efb_' + fid);
  return b ? (Number(b.dataset.currentstep) || 1) : 1;
}
async function efb_f11_post_efb(route, fid, body, keepalive) {
  const rest = (typeof efb_var !== 'undefined' && efb_var.rest_url) ? efb_var.rest_url : '/wp-json/';
  let rt = null;
  try { rt = window.EFBRuntime ? await window.EFBRuntime.prepare(Number(fid)) : null; } catch (e) { const err = new Error(e.message || ''); err.code = e.code; throw err; }
  if (!rt || !rt.runtime_token) { const err = new Error(efb_f11_text_efb('nonceExpired', 'Your session has expired. Please refresh the page and try again.')); err.code = 'efb_context_expired'; throw err; }
  const r = await fetch(rest + 'Emsfb/v1/' + route, {
    method: 'POST', credentials: 'same-origin', cache: 'no-store', keepalive: !!keepalive,
    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': rt.nonce, 'sid': rt.sid, 'form-id': String(fid) },
    body: JSON.stringify(Object.assign({ form_id: Number(fid), runtime_token: rt.runtime_token }, body)),
  });
  let j = null;
  try { j = await efb_json_efb(r); } catch (e) { j = null; }
  if (!r.ok) { const err = new Error((j && (j.message || (j.data && j.data.m))) || efb_f11_text_efb('draftFailed', 'Your answers could not be saved. Please try again.')); err.code = j && j.code; err.status = r.status; throw err; }
  return j;
}
function efb_f11_page_url_efb() {
  try { const u = new URL(location.href); u.hash = ''; u.searchParams.delete('efb_resume'); return u.toString(); } catch (e) { return location.href.split('#')[0]; }
}
function efb_draft_status_efb(fid, msg, kind) {
  const zone = document.querySelector('.efb-draft-zone[data-formid="' + fid + '"]');
  if (!zone) return;
  let st = zone.querySelector('.efb-draft-status');
  if (!st) { st = document.createElement('p'); st.className = 'efb efb-draft-status fs-7 mb-0 mx-2'; st.setAttribute('role', 'status'); st.setAttribute('aria-live', 'polite'); zone.appendChild(st); }
  st.textContent = msg || '';
  st.classList.toggle('text-danger', kind === 'error');
}
async function efb_draft_save_efb(fid, btn) {
  fid = Number(fid);
  if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
  try {
    let token = '';
    try { token = sessionStorage.getItem('efb_draft_' + fid) || ''; } catch (e) {}
    const res = await efb_f11_post_efb('forms/draft/save', fid, { rows: efb_draft_rows_efb(fid), step: efb_f11_step_efb(fid), resume_token: token, url: efb_f11_page_url_efb(), tl: window.EFBAccess && window.EFBAccess.tlToken ? window.EFBAccess.tlToken(fid) : '' });
    try { if (res.resume_token) sessionStorage.setItem('efb_draft_' + fid, res.resume_token); } catch (e) {}
    efb_draft_status_efb(fid, '', '');
    efb_draft_dialog_efb(fid, res);
    return res;
  } catch (e) {
    efb_draft_status_efb(fid, e.message || efb_f11_text_efb('draftFailed', 'Your answers could not be saved. Please try again.'), 'error');
    return null;
  } finally {
    if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
  }
}
/* The dialog after saving: link + copy, until when, e-mail it, what is not saved. */
function efb_draft_dialog_efb(fid, res) {
  const id = 'efb-draft-dlg-' + fid;
  let dlg = document.getElementById(id);
  const t = (k, fb) => efb_gate_escape_efb(efb_f11_text_efb(k, fb));
  const rtl = (typeof efb_var !== 'undefined' && efb_var.rtl) ? ' dir="rtl"' : '';
  const row0 = efb_f11_row0_efb(fid) || {};
  const html = '<div class="efb efb-popup-head"><h2 class="efb efb-popup-title" id="' + id + '-title">' + t('draftSaved', 'Your answers are saved.') + '</h2>'
    + '<button type="button" class="efb efb-popup-close" aria-label="' + t('popupClose', 'Close') + '" data-efb-draft-close="' + fid + '"><span aria-hidden="true">&times;</span></button></div>'
    + '<div class="efb efb-popup-body">'
    + '<label class="efb form-label" for="' + id + '-url">' + t('draftCopy', 'Copy link') + '</label>'
    + '<div class="efb efb-draft-link d-flex gap-2"><input type="text" readonly dir="ltr" class="efb form-control" id="' + id + '-url" value="' + efb_gate_escape_efb(res.url || '') + '">'
    + '<button type="button" class="efb btn btn-primary" data-efb-draft-copy="' + fid + '"><i class="efb bi-clipboard me-1" aria-hidden="true"></i>' + t('draftCopy', 'Copy link') + '</button></div>'
    + '<p class="efb fs-7 mt-2 mb-1">' + efb_gate_escape_efb(efb_f11_text_efb('draftExpires', 'This link works until %s.').replace('%s', res.expires_text || '')) + '</p>'
    + '<p class="efb fs-7 text-muted mb-3">' + t('draftKeepSafe', 'Anyone with this link can see your saved answers. Keep it private.') + '</p>'
    + '<label class="efb form-label" for="' + id + '-email">' + t('draftEmail', 'Email address') + '</label>'
    + '<div class="efb efb-draft-link d-flex gap-2"><input type="email" dir="ltr" autocomplete="email" class="efb form-control" id="' + id + '-email" value="">'
    + '<button type="button" class="efb btn btn-outline-primary" data-efb-draft-email="' + fid + '"><i class="efb bi-envelope me-1" aria-hidden="true"></i>' + t('draftSendLink', 'Send link') + '</button></div>'
    + '<p class="efb fs-7 mt-1 mb-2" id="' + id + '-msg" role="status" aria-live="polite"></p>'
    + '<p class="efb fs-7 text-muted mb-0"><i class="efb bi-info-circle me-1" aria-hidden="true"></i>' + t('draftNotSaved', 'Passwords, files, recordings, signatures and payment details are not saved.') + '</p>'
    + '</div>';
  if (!dlg) {
    dlg = document.createElement('dialog');
    dlg.id = id;
    dlg.className = 'efb efb-popup efb-draft-dialog';
    dlg.setAttribute('aria-labelledby', id + '-title');
    if (rtl) dlg.setAttribute('dir', 'rtl');
    document.body.appendChild(dlg);
    dlg.addEventListener('click', async (e) => {
      const tgt = e.target && e.target.closest ? e.target : null;
      if (!tgt) return;
      if (tgt === dlg || tgt.closest('[data-efb-draft-close]')) { dlg.close(); return; }
      if (tgt.closest('[data-efb-draft-copy]')) {
        const inp = document.getElementById(id + '-url');
        try { await navigator.clipboard.writeText(inp.value); } catch (x) { try { inp.select(); document.execCommand('copy'); } catch (y) {} }
        document.getElementById(id + '-msg').textContent = efb_f11_text_efb('copiedClipboard', 'Copied');
        return;
      }
      if (tgt.closest('[data-efb-draft-email]')) {
        const btn = tgt.closest('[data-efb-draft-email]');
        const msg = document.getElementById(id + '-msg');
        const em = document.getElementById(id + '-email');
        btn.disabled = true;
        try {
          let token = '';
          try { token = sessionStorage.getItem('efb_draft_' + fid) || ''; } catch (x) {}
          const r = await efb_f11_post_efb('forms/draft/email', fid, { resume_token: token, email: em.value.trim(), url: efb_f11_page_url_efb() });
          msg.textContent = r && r.success ? efb_f11_text_efb('draftLinkSent', 'The link was sent.') : efb_f11_text_efb('draftFailed', 'Your answers could not be saved. Please try again.');
          em.removeAttribute('aria-invalid');
        } catch (x) { msg.textContent = x.message || ''; em.setAttribute('aria-invalid', 'true'); }
        btn.disabled = false;
      }
    });
    const opener = document.getElementById('efb-draft-save-' + fid);
    dlg.addEventListener('close', () => { try { (opener || document.body).focus(); } catch (e) {} });
  }
  dlg.innerHTML = html;
  // The e-mail field starts with the address typed into the form's own e-mail field (email_to).
  try {
    const rows = efb_draft_rows_efb(fid);
    const e = rows.find((r) => r.id_ && row0.email_to && r.id_ === row0.email_to) || rows.find((r) => r.type === 'email');
    if (e && e.value) document.getElementById(id + '-email').value = String(e.value);
  } catch (e) {}
  if (typeof dlg.showModal === 'function') { if (!dlg.open) dlg.showModal(); } else dlg.setAttribute('open', '');
  const first = document.getElementById(id + '-url');
  try { first.focus(); first.select(); } catch (e) {}
  return dlg;
}
/* Banner after a resume link: restored (and what to enter again), or the link did not work. */
function efb_draft_banner_efb(fid, text, kind, startOver) {
  const body = document.getElementById('body_efb_' + fid);
  if (!body) return null;
  const old = document.getElementById('efb-draft-banner-' + fid);
  if (old) old.remove();
  const div = document.createElement('div');
  div.id = 'efb-draft-banner-' + fid;
  div.className = 'efb alert ' + (kind === 'error' ? 'alert-warning' : 'alert-info') + ' d-flex flex-wrap align-items-center gap-2 mx-auto my-2 efb-draft-banner'; // auto: a theme that centres its content by margins places it over the form
  div.setAttribute('role', 'status');
  div.innerHTML = '<span class="efb" dir="auto">' + efb_gate_escape_efb(text) + '</span>' + (startOver ? ' <button type="button" class="efb btn btn-sm btn-outline-secondary" data-efb-draft-startover="' + fid + '">' + efb_gate_escape_efb(efb_f11_text_efb('draftStartOver', 'Start over')) + '</button>' : '');
  body.parentNode.insertBefore(div, body);
  const so = div.querySelector('[data-efb-draft-startover]');
  if (so) so.addEventListener('click', async () => {
    let token = '';
    try { token = sessionStorage.getItem('efb_draft_' + fid) || ''; sessionStorage.removeItem('efb_draft_' + fid); } catch (e) {}
    try { if (token) await efb_f11_post_efb('forms/draft/discard', fid, { resume_token: token }); } catch (e) {}
    try { location.replace(efb_f11_page_url_efb()); } catch (e) { location.reload(); }
  });
  return div;
}
async function efb_draft_resume_efb() {
  let token = '';
  try { token = new URL(location.href).searchParams.get('efb_resume') || ''; } catch (e) { token = ''; }
  if (!/^[a-f0-9]{64}$/.test(token)) return false;
  // The link leaves the address bar at once (shared screens, history, Referer).
  try { const u = new URL(location.href); u.searchParams.delete('efb_resume'); history.replaceState(history.state, '', u.toString()); } catch (e) {}
  const forms = (typeof valj_efb_new !== 'undefined' && Array.isArray(valj_efb_new)) ? valj_efb_new : [];
  let bad = 0;
  for (const f of forms) {
    const fid = Number(f.id);
    const row0 = f.form_structer && f.form_structer[0];
    if (!row0 || !efb_f11_on_efb(row0.draft_on)) continue;
    const rest = (typeof efb_var !== 'undefined' && efb_var.rest_url) ? efb_var.rest_url : '/wp-json/';
    let rt = null;
    try { rt = window.EFBRuntime ? await window.EFBRuntime.prepare(fid) : null; } catch (e) { rt = null; }
    let res = null, st = 0;
    try {
      const r = await fetch(rest + 'Emsfb/v1/forms/draft/load', { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': rt ? rt.nonce : (efb_var.nonce || ''), 'sid': rt ? rt.sid : '' }, body: JSON.stringify({ form_id: fid, resume_token: token }) });
      st = r.status;
      res = await efb_json_efb(r);
    } catch (e) { res = null; }
    // Not now (too many requests, a cut line, a server error) is not "expired": the link stays, a reload tries it again.
    if (!st || st === 429 || st >= 500) {
      try { const u = new URL(location.href); u.searchParams.set('efb_resume', token); history.replaceState(history.state, '', u.toString()); } catch (e) {}
      efb_draft_banner_efb(fid, st === 429 && res && res.message ? res.message : efb_f11_text_efb('offlineSend', 'Please ensure that you have a stable internet connection and try again.'), 'error', false);
      continue;
    }
    if (st !== 200 || !res || !res.success) { bad = bad || fid; continue; } // the link may be another form's
    try { sessionStorage.setItem('efb_draft_' + fid, token); } catch (e) {}
    if (res.tl_token && window.EFBAccess && typeof window.EFBAccess.setToken === 'function') window.EFBAccess.setToken(fid, res.tl_token, true); // S25: the draft's start
    const rows = (res.rows || []).map((r) => Object.assign({}, r, { form_id: fid }, r.type === 'table_matrix' ? { type: 'r_matrix' } : {})); // the page's own name of a rating table's row
    await efb_undo_defaults_efb(fid, rows.concat((efb_rows_efb(fid) || []).filter((f) => f && (EFB_DRAFT_NOT_SAVED.includes(f.type) || f.type === 'prcfld'))));
    const skipped = await efb_apply_saved_rows_efb(fid, rows);
    // To the saved step: Next as the visitor would press it (every step is checked).
    for (let i = 1; i < Number(res.step || 1); i++) {
      const body = document.getElementById('body_efb_' + fid);
      if (efb_f11_step_efb(fid) >= Number(res.step || 1)) break; // F10-D: the page may already start past an empty step
      const next = body ? body.querySelector('#next_efb') : null;
      if (!next || next.closest('.d-none')) break;
      const before = efb_f11_step_efb(fid);
      try { await btn_navigate_handle_efb(String(fid), row0.type, 'next_efb', next); } catch (e) { break; }
      await new Promise((ok) => setTimeout(ok, 350));
      if (efb_f11_step_efb(fid) === before) break;
    }
    // S21: name what did not come back, and a signature, which is never kept (the sentence itself names files and passwords).
    const pads = (efb_rows_efb(fid) || []).filter((f) => f && f.type === 'esign' && !efb_field_off_efb(fid, f.id_));
    const names = efb_skipped_names_efb(skipped.concat(pads.map((f) => f.id_)), rows.concat(pads));
    efb_draft_banner_efb(fid, names ? efb_f11_text_efb('draftRestoredSome', 'Most of your saved answers were restored. Please fill in again: %s. Also enter files and passwords again.').replace('%s', names)
      : efb_f11_text_efb('draftRestored', 'Your saved answers were restored. Enter files and passwords again.'), 'info', true);
    return true;
  }
  if (bad) efb_draft_banner_efb(bad, efb_f11_text_efb('draftInvalid', 'This link has expired or is not valid.'), 'error', false);
  return false;
}

/* F: partial answers, only with the visitor's consent. */
const EFB_PARTIAL = {};
function efb_partial_contact_ok_efb(rows) {
  return rows.some((r) => (r.type === 'email' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(r.value || '').trim()))
    || (['mobile', 'tel'].includes(r.type) && String(efb_ascii_digits_efb(String(r.value || ''))).replace(/\D+/g, '').length >= 7));
}
async function efb_partial_send_efb(fid, keepalive) {
  const st = EFB_PARTIAL[fid];
  if (!st || st.stopped) return false;
  if (st.mode === 'checkbox') { const cb = document.getElementById('efb-partial-consent-' + fid); if (!cb || !cb.checked) return false; }
  const rows = efb_draft_rows_efb(fid);
  if (!rows.length || (st.needContact && !efb_partial_contact_ok_efb(rows))) return false;
  const sig = JSON.stringify(rows);
  if (sig === st.last) return false;
  st.last = sig;
  st.at = Date.now();
  try { await efb_f11_post_efb('forms/partial/save', fid, { rows, step: efb_f11_step_efb(fid), consent: 1 }, keepalive); return true; } catch (e) { st.last = ''; return false; }
}
function efb_partial_stop_efb(fid) { if (EFB_PARTIAL[Number(fid)]) EFB_PARTIAL[Number(fid)].stopped = true; }
function efb_partial_boot_efb(fid, row0) {
  fid = Number(fid);
  if (!efb_f11_on_efb(row0.partial_on) || !efb_f11_flag_efb('partials') || EFB_PARTIAL[fid]) return;
  const body = document.getElementById('body_efb_' + fid);
  const form = body ? body.querySelector('form') : null;
  if (!form) return;
  const mode = row0.partial_consent === 'notice' ? 'notice' : 'checkbox';
  // Not part of the answers: no emsFormBuilder_v class, no data-vid (F02 §1.3).
  const html = mode === 'notice'
    ? '<p class="efb efb-partial-notice fs-7 text-muted mx-3 my-2" role="note">' + efb_gate_escape_efb(efb_f11_text_efb('partialNotice', 'Your answers are saved as you type so the site owner can follow up.')) + '</p>'
    : '<div class="efb efb-partial-consent form-check mx-3 my-2"><input type="checkbox" class="efb form-check-input" id="efb-partial-consent-' + fid + '"><label class="efb form-check-label fs-7" for="efb-partial-consent-' + fid + '">' + efb_gate_escape_efb(efb_f11_text_efb('partialConsent', 'Save my answers before I send them.')) + '</label></div>';
  form.insertAdjacentHTML('afterbegin', html);
  const st = EFB_PARTIAL[fid] = { mode, needContact: row0.partial_need_contact !== '0', last: '', at: 0, timer: null, stopped: false };
  const later = () => {
    clearTimeout(st.timer);
    const wait = Math.max(3000, 10000 - (Date.now() - st.at));
    st.timer = setTimeout(() => efb_partial_send_efb(fid, false), wait);
  };
  body.addEventListener('input', later, true);
  body.addEventListener('change', (e) => { if (e.target && e.target.id === 'efb-partial-consent-' + fid) { if (e.target.checked) later(); return; } later(); }, true);
  body.addEventListener('click', (e) => { if (e.target && e.target.closest && e.target.closest('#next_efb')) setTimeout(() => efb_partial_send_efb(fid, false), 400); }, true);
  window.addEventListener('pagehide', () => { clearTimeout(st.timer); efb_partial_send_efb(fid, true); });
}
async function efb_f11_after_init_efb() {
  if (typeof document === 'undefined') return;
  document.querySelectorAll('.efb-draft-save[data-formid]').forEach((b) => {
    if (b._efbDraft || b.disabled) return;
    b._efbDraft = true;
    b.addEventListener('click', () => efb_draft_save_efb(b.getAttribute('data-formid'), b));
  });
  const forms = (typeof valj_efb_new !== 'undefined' && Array.isArray(valj_efb_new)) ? valj_efb_new : [];
  forms.forEach((f) => { const r0 = f.form_structer && f.form_structer[0]; if (r0) efb_partial_boot_efb(f.id, r0); });
  await efb_draft_resume_efb();
}
/** A page stored before 4.4.0 asks for the older card field's script where it no longer is: the Stripe add-on has it now. */
function efb_stripe_late_efb(form_id) {
  const old = document.querySelector('script[src*="/public/assets/js/stripe_pay-efb.js"]');
  if (!old || old.efbLate) return;
  old.efbLate = true;
  const s = document.createElement('script');
  s.src = old.src.replace(/\/+public\/assets\/js\//, '/vendor/stripe/assets/js/');
  s.onload = () => { if (typeof post_api_stripe_apay_efb === 'function') post_api_stripe_apay_efb(form_id); };
  s.onerror = () => {
    const box = document.querySelector('#body_efb_' + form_id + ' #statusStripEfb');
    if (!box) return;
    box.setAttribute('role', 'alert');
    box.style.display = 'block';
    box.textContent = efb_var.text.somethingWentWrongPleaseRefresh;
  };
  document.head.appendChild(s);
}
