
/* A browser that blocks site data (all cookies off) throws at the word "localStorage", and no field was taken. This page
   then keeps what it would store in its own memory: gone with the page. */
['localStorage', 'sessionStorage'].forEach((name) => {
  try { window[name].getItem('efb'); return; } catch (e) { /* blocked, or null in some apps */ }
  const store = Object.create({
    getItem(k) { return Object.keys(this).includes(String(k)) ? this[k] : null; }, setItem(k, v) { this[k] = String(v); }, removeItem(k) { delete this[k]; },
    clear() { Object.keys(this).forEach((k) => delete this[k]); }, key(i) { return Object.keys(this)[i] ?? null; }, get length() { return Object.keys(this).length; },
  });
  try { Object.defineProperty(window, name, { value: store, configurable: true }); } catch (e) { /* the page's own */ }
});
function deepFreeze_efb(obj) {
  if (typeof obj !== "object" || obj === null) return obj;
  Object.keys(obj).forEach((key) => {
      if (typeof obj[key] === "object" && obj[key] !== null) {
          deepFreeze_efb(obj[key]);
      }
  });
  return Object.freeze(obj);
}
let mobile_view_efb = 0;
let activeEl_efb = 0;
let amount_el_efb = 1;
let step_el_efb = 0;
let steps_index_efb = []
let valj_efb = [];
let maps_efb = {};
let state_efb = 'view';
let mousePostion_efb = { x: 0, y: 0 };
let draw_mouse_efb = false;
let c2d_contex_efb
let lastMousePostion_efb = mousePostion_efb;
let canvas_id_efb = "";
let fileEfb;
let formName_Efb;
let current_s_efb = 1
let devlop_efb = false;
let preview_efb = false;
let lan_name_emsFormBuilder ='en';
let stock_state_efb =false;
let page_state_efb ="";
let setting_emsFormBuilder=[];
let position_l_efb ="start"
let temp_efb;
let pub_el_text_color_efb='text-labelEfb';
let pub_message_text_color_efb ='text-muted';
let pub_icon_color_efb = "text-pinkEfb";
let pub_label_text_color_efb ='text-labelEfb';
let pub_el_border_color_efb='border-d';
let pub_bg_button_color_efb='btn-primary';
let pub_txt_button_color_efb='text-white';
let sendBack_emsFormBuilder_pub = [];
/* Shared with public/assets/js/core-efb.js, which declares `var sendback_efb_state`
   and loads after this file on the frontend; a let/var here would throw a
   redeclaration SyntaxError there, so define it as a window property instead. */
if (typeof sendback_efb_state === 'undefined') window.sendback_efb_state = [];
const getUrlparams_efb = new URLSearchParams(location.search)

function efb_var_waitng(time) {
  setTimeout(() => {
    if (typeof (efb_var) == "object" && efb_var.hasOwnProperty('text')) {
      // Only a default: a form created before this timer fired has already set the type key.
      if (formName_Efb === undefined) formName_Efb = efb_var.text.form
      default_val_efb = efb_var.text.selectOption
      pro_efb = efb_var.pro == "1" || efb_var.pro == 1 ? true : false;
      position_l_efb = efb_var.rtl == 1 ? "end" : "start";
      lan_name_emsFormBuilder =efb_var.language.slice(0,2);
      if(efb_var.hasOwnProperty('addons')  && typeof(efb_var.addons)== "object") addons_emsFormBuilder =efb_var.addons
      return;
    } else {
      time += 50;
      // PUB-03: efb_var never came; its phrases may be missing too.
      const tx = typeof efb_var !== 'undefined' && efb_var && efb_var.text ? efb_var.text : {};
      time != 30000 ? efb_var_waitng(time) : alert_message_efb(tx.error || '', tx.somethingWentWrongPleaseRefresh || tx.errorSomthingWrong || 'Please refresh the page.', 60)
    }
  }, time)
}
efb_var_waitng(50)

const efb_build_confirm_body = (variant = 'danger', iconCls = 'bi-trash', title = '', message = '', itemLabel = '') => {
  const iconType = variant === 'warning' ? 'efb-icon-warning' : variant === 'info' ? 'efb-icon-info' : 'efb-icon-danger';
  const labelHtml = itemLabel ? `<b>${itemLabel}</b>` : '';
  return `<div class="efb-confirm-body">
    <div class="efb-confirm-icon-wrap ${iconType}"><i class="efb ${iconCls}"></i></div>
    <div class="efb-confirm-title" dir="auto">${title}</div>
    <div class="efb-confirm-message" dir="auto">${message}${labelHtml ? '<br>' + labelHtml : ''}</div>
  </div>`;
};

/**
 * Reusable confirmation dialog for admin add-ons. It uses the shared EFB
 * modal instead of the browser's blocking confirm()/alert() interface.
 */
window.efb_confirm_efb = (options = {}) => new Promise((resolve) => {
  const modal = document.getElementById('settingModalEfb');
  const dialog = document.getElementById('settingModalEfb_');
  if (!modal || !dialog || typeof show_modal_efb !== 'function' || typeof state_modal_show_efb !== 'function') {
    resolve(false);
    return;
  }

  /* Callers pass efb_var.text phrases (esc_html__() output: an apostrophe arrives as &#039;) or plain text. Decode
     once, then escape once for the markup, so the dialog never shows &#039; / &amp; and never renders markup. */
  const decodeOnce = (value) => String(value == null ? '' : value).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
  const escapeHtml = (value) => {
    const el = document.createElement('div');
    el.textContent = decodeOnce(value);
    return el.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  };
  const variant = options.variant === 'info' ? 'info' : (options.variant === 'warning' ? 'warning' : 'danger');
  const title = options.title || (typeof efb_var !== 'undefined' && efb_var.text ? efb_var.text.warning : 'Confirm');
  const message = options.message || '';
  const label = options.label || '';
  const type = variant === 'info' ? 'duplicateBox' : 'deleteBox';
  const icon = options.icon || (variant === 'info' ? 'bi-info-circle' : 'bi-exclamation-triangle');
  let settled = false;

  /* r10 B3: options.settleMs - for a question that opens from a button the owner may press twice (Save double-clicked,
     Enter pressed twice): clicks and Enter in the dialog, and on its backdrop, are ignored for that long after it
     shows, so the second press never answers (or cancels) a question that was not read yet. */
  const settleMs = Number(options.settleMs) > 0 ? Math.min(1000, Number(options.settleMs)) : 0;
  let shownAt = 0;
  const onEarlyClick = (event) => {
    if (!shownAt || Date.now() - shownAt >= settleMs) return;
    const t = event.target;
    if (t && t.closest && (t.closest('#settingModalEfb') || t.closest('.efb-modal-backdrop'))) { event.preventDefault(); event.stopPropagation(); }
  };
  const finish = (value) => {
    if (settled) return;
    settled = true;
    document.removeEventListener('keydown', onKeydown, true);
    if (settleMs) document.removeEventListener('click', onEarlyClick, true);
    resolve(value);
  };
  const onKeydown = (event) => {
    if (event.key === 'Escape') {
      finish(false);
      state_modal_show_efb(0);
    }
  };

  /* All of the wiring hangs off onShown: when another dialog has the screen
     this request is parked, and none of these elements exist yet. Escape is
     bound at the same moment, so a key press cannot answer a question that
     is not on screen. */
  const wire = () => {
    const confirmButton = document.getElementById('modalConfirmBtnEfb');
    const cancelButton = document.querySelector('#modal-footer-efb .efb-btn-cancel');
    const backdrop = document.querySelector('.efb-modal-backdrop');
    if (confirmButton) confirmButton.addEventListener('click', () => {
      finish(true);
      state_modal_show_efb(0);
    }, { once: true });
    if (cancelButton) cancelButton.addEventListener('click', () => finish(options.cancelValue !== undefined ? options.cancelValue : false), { once: true });
    if (backdrop) backdrop.onclick = () => {
      if (settleMs && Date.now() - shownAt < settleMs) return;
      finish(false);
      state_modal_show_efb(0);
    };
    document.addEventListener('keydown', onKeydown, true); // r8 A2: before the dialog's own Esc, which stops it
    if (settleMs) { shownAt = Date.now(); document.addEventListener('click', onEarlyClick, true); }
  };

  const painted = show_modal_efb(
    efb_build_confirm_body(variant, icon, escapeHtml(title), escapeHtml(message), escapeHtml(label)),
    escapeHtml(title),
    'efb ' + icon + ' mx-2',
    type,
    { onShown: wire, confirmLabel: options.confirmLabel, cancelLabel: options.cancelLabel }
  );
  if (painted) state_modal_show_efb(1);
});

let last_show_modal_efb = '';

/* The tones modal-system-efb.css knows about. Setting one on
   #settingModalEfb-sections re-points --efb-dlg-tone for every descendant -
   the head icon, any .efb-dlg__badge, the .efb-dlg-btn--primary pills - so a
   dialog "wears" a colour instead of each caller picking one. Cleared on
   every show_modal_efb() call so it never bleeds into the next, unrelated
   dialog; state_modal_show_efb(0) clears it again on close as a backstop. */
const EFB_DLG_TONES_EFB = ['efb-tone-brand', 'efb-tone-danger', 'efb-tone-warn', 'efb-tone-success', 'efb-tone-gold', 'efb-tone-neutral', 'efb-tone-orange'];
const efb_dlg_set_tone_efb = (tone) => {
  const sections = document.getElementById('settingModalEfb-sections');
  if (!sections) return;
  EFB_DLG_TONES_EFB.forEach((c) => sections.classList.remove(c));
  if (tone) sections.classList.add(tone);
};

/* ------------------------------------------------------------------ *
 * Modal shell arbitration
 *
 * Every admin dialog paints into the same shell (#settingModalEfb). A
 * dialog that arrives on its own - the auto-save restore prompt fires on a
 * timer, a save result comes back from an ajax call - used to paint
 * straight over whatever the person already had open. They lost the dialog
 * they were reading, and the buttons of the dialog that replaced it were
 * left wired to a footer that no longer existed.
 *
 * show_modal_efb() now parks such a request and replays it the moment the
 * screen is free. A call that is *continuing* the flow already on screen -
 * a loading card turning into its own result - names that flow with
 * {flow: 'save'} and paints in place, because it owns the shell.
 * ------------------------------------------------------------------ */

/* The flow currently painted into the shell, '' when the shell is idle.
   Set by every paint, cleared by state_modal_show_efb(0). */
window._efb_modal_flow_efb = window._efb_modal_flow_efb || '';
/* Requests waiting for a free screen, oldest first. */
window._efb_modal_parked_efb = window._efb_modal_parked_efb || [];
window._efb_modal_watch_efb = window._efb_modal_watch_efb || 0;

/**
 * Is a dialog holding the screen right now?
 *
 * The review invitation lives in its own element rather than the shared
 * shell, so it has to be asked about separately - it is still a dialog the
 * person is in the middle of, and painting behind it is just as wrong.
 */
const efb_modal_shell_busy_efb = () => {
  const shell = document.getElementById('settingModalEfb');
  if (shell && shell.classList.contains('show')) return true;
  return document.body.classList.contains('efb-dlg-open');
};

/** The flow name of whatever is on screen, '' when nothing is. */
const efb_modal_current_flow_efb = () => (efb_modal_shell_busy_efb() ? window._efb_modal_flow_efb : '');

/** Drop every footer left next to the body by the previous dialog. */
const efb_modal_clear_footers_efb = () => {
  document.querySelectorAll('#modal-footer-efb, #save-result-foot-efb').forEach((el) => el.remove());
};

/**
 * Hold a request until the screen clears.
 *
 * A second request for the same flow supersedes the first in place: a
 * preview whose loading card never got shown should replay as the preview,
 * not as the spinner and then the preview. Flow-less requests stack.
 */
const efb_modal_park_efb = (spec) => {
  const queue = window._efb_modal_parked_efb;
  if (spec.opts.flow) {
    const at = queue.findIndex((q) => q.opts.flow === spec.opts.flow);
    if (at !== -1) {
      queue[at] = spec;
      efb_modal_watch_efb();
      return;
    }
  }
  // A runaway caller must not build an unbounded backlog of dialogs to
  // replay at somebody; the oldest waiting request gives way.
  if (queue.length >= 5) queue.shift();
  queue.push(spec);
  efb_modal_watch_efb();
};

/**
 * Poll for a free screen while anything is parked.
 *
 * A poll rather than a hook on close: the shell is closed from several
 * places and the review invitation from another file entirely, and a
 * dialog that silently never arrives is a worse failure than a 400ms wait.
 */
const efb_modal_watch_efb = () => {
  if (window._efb_modal_watch_efb) return;
  window._efb_modal_watch_efb = setInterval(() => {
    if (!window._efb_modal_parked_efb.length) {
      clearInterval(window._efb_modal_watch_efb);
      window._efb_modal_watch_efb = 0;
      return;
    }
    efb_modal_drain_efb();
  }, 400);
};

/**
 * Paint the oldest waiting request, if the screen is free right now.
 *
 * Split out of the poll so a caller that has just freed the screen itself -
 * see {replace} below - can hand the waiting dialog over as soon as the
 * close has played out, instead of sitting through up to a full poll tick.
 *
 * @returns {boolean} true when a parked dialog was painted.
 */
const efb_modal_drain_efb = () => {
  if (!window._efb_modal_parked_efb.length) return false;
  if (efb_modal_shell_busy_efb()) return false;
  /* A backdrop that outlives its dialog means the close is still playing
     out. Its teardown runs on a timer, so opening now would hand the new
     dialog a backdrop that is about to be removed. */
  if (document.querySelector('.efb-modal-backdrop')) return false;

  const spec = window._efb_modal_parked_efb.shift();
  efb_modal_paint_efb(spec.body, spec.title, spec.icon, spec.type, spec.opts);
  state_modal_show_efb(1);
  efb_modal_after_shown_efb(spec.opts);
  return true;
};

/** Run a caller's post-paint wiring once the dialog is really on screen. */
const efb_modal_after_shown_efb = (opts) => {
  if (typeof opts.onShown !== 'function') return;
  setTimeout(() => {
    try { opts.onShown(); } catch (e) { /* a broken caller must not stall the queue */ }
  }, 0);
};

/**
 * @param {Object} [opts] Dialog options:
 *                        {confirmLabel, cancelLabel} rename the two buttons
 *                        of a deleteBox/duplicateBox footer;
 *                        {flow} names the flow this dialog belongs to, so a
 *                        later call naming the same flow may paint over it;
 *                        {replace} is for a dialog that is *answering* the
 *                        one on screen - a confirmation asked by a button
 *                        inside it. Waiting its turn there would mean
 *                        waiting for the person to close the dialog they
 *                        just acted in, so the shell is closed for them and
 *                        this dialog takes over by itself;
 *                        {onShown} runs once the dialog is actually visible,
 *                        which is where button wiring belongs - a parked
 *                        dialog is not in the DOM when show_modal_efb()
 *                        returns.
 *
 *                        The tone of the confirm button follows the box type
 *                        - deleteBox is red, duplicateBox is the primary blue
 *                        - so a dialog that needs an amber badge over a blue
 *                        button asks for 'duplicateBox' and a 'warning' body.
 * @returns {boolean} true when the dialog was painted, false when it was
 *                    parked behind one already on screen. A caller that gets
 *                    false must not touch the shell.
 */
const show_modal_efb = (body, title, icon, type, opts) => {
  opts = opts || {};

  // Painting is allowed when the screen is free, or when this call belongs
  // to the flow already on it. Everything else waits its turn.
  const owns = !!opts.flow && opts.flow === efb_modal_current_flow_efb();
  /* A request of this flow still waiting must not be jumped: the screen can
     be momentarily free between a {replace} close and the hand-over, and
     painting into that gap would leave the earlier ask queued behind this
     one, to surface later as a dialog nobody asked for. Parking supersedes
     it in place instead - see efb_modal_park_efb(). */
  const queued = !!opts.flow &&
    window._efb_modal_parked_efb.some((q) => q.opts.flow === opts.flow);
  if (!owns && (queued || efb_modal_shell_busy_efb())) {
    efb_modal_park_efb({ body: body, title: title, icon: icon, type: type, opts: opts });
    /* {replace}: this dialog answers the one holding the shell, so nobody is
       going to close that one first. Close it here and hand the screen over
       as soon as the close has played out - the poll started by the park is
       the fallback if it has not. Only the shared shell is closed this way;
       a dialog of its own, such as the review invitation, is still somebody
       else's and waits its turn. */
    if (opts.replace) {
      const shell = document.getElementById('settingModalEfb');
      if (shell && shell.classList.contains('show')) {
        state_modal_show_efb(0);
        setTimeout(efb_modal_drain_efb, 300);
      }
    }
    return false;
  }

  efb_modal_paint_efb(body, title, icon, type, opts);
  efb_modal_after_shown_efb(opts);
  return true;
};

/** Write a dialog into the shell. Never decides whether it may - see above. */
const efb_modal_paint_efb = (body, title, icon, type, opts) => {
  opts = opts || {};
  last_show_modal_efb =type;
  window._efb_modal_flow_efb = opts.flow || '';
  efb_dlg_set_tone_efb('');
  // Footers are appended beside the body, so nothing else clears them. Any
  // left by the previous dialog would stack under this one - two rows of
  // buttons, the top row dead.
  efb_modal_clear_footers_efb();
  const mx = Number(efb_var.rtl) == 1 ? 'ms-2' : 'me-2';
  document.getElementById("settingModalEfb-title").innerHTML = title;
  document.getElementById("settingModalEfb-icon").className = icon + ` efb ${mx}`;
  document.getElementById("settingModalEfb-body").innerHTML = body;
  if (type == "settingBox") {
    document.getElementById("settingModalEfb_").classList.remove('save-efb')
    document.getElementById("settingModalEfb").classList.contains('modal-new-efb') ? '' : document.getElementById("settingModalEfb").classList.add('modal-new-efb')
  }
  else if (type == "deleteBox" || type=="duplicateBox") {
    document.getElementById("settingModalEfb_").classList.remove('save-efb')
    document.getElementById("settingModalEfb").classList.remove('modal-new-efb')
    if (!document.getElementById('settingModalEfb_').classList.contains('efb-confirm-dialog')) {
      document.getElementById('settingModalEfb_').classList.add('efb-confirm-dialog');
    }
    const isDelete = type === 'deleteBox';
    const confirmClass = isDelete ? 'efb-btn-confirm-danger' : 'efb-btn-confirm-primary';
    // "Yes"/"No" is right for a delete, and vague for everything else. A
    // caller that has better words for its own two choices passes them.
    const confirmLabel = opts.confirmLabel || efb_var.text.yes;
    const cancelLabel = opts.cancelLabel || efb_var.text.no;
    /* Built as a node and appended, not with innerHTML += on the whole
       dialog: that re-parses the header and the body too, throwing away
       every listener the body was just given. It is rebuilt on every paint
       rather than reused, because a caller is free to rename these buttons
       for its own handlers - asking "does #modalConfirmBtnEfb exist?" is
       exactly what let the auto-save prompt append a second footer under
       its own. */
    const foot = document.createElement('div');
    foot.className = 'efb modal-footer efb-confirm-footer';
    foot.id = 'modal-footer-efb';
    foot.innerHTML = `
      <button type="button" class="efb-btn-cancel" onclick="state_modal_show_efb(0)">${cancelLabel}</button>
      <button type="button" class="${confirmClass}" id="modalConfirmBtnEfb">${confirmLabel}</button>`;
    document.getElementById('settingModalEfb-sections').appendChild(foot);
  } else if (type == "saveBox") {
    document.getElementById("settingModalEfb").classList.remove('modal-new-efb')
    if (!document.getElementById("settingModalEfb_").classList.contains('save-efb')) document.getElementById("settingModalEfb_").classList.add('save-efb')
  } else if (type == "saveLoadingBox") {
    document.getElementById("settingModalEfb").classList.remove('modal-new-efb')
    if (!document.getElementById("settingModalEfb_").classList.contains('save-efb')) document.getElementById("settingModalEfb_").classList.add('save-efb')
    // Every "please wait" state - saving a form, opening a template preview -
    // wears the same brand-toned hourglass card, regardless of whatever
    // title/icon the caller passed in for the result that follows it.
    efb_dlg_set_tone_efb('efb-tone-brand');
    document.getElementById("settingModalEfb-title").innerHTML = efb_var.text.pleaseWaiting;
    document.getElementById("settingModalEfb-icon").className = `bi-hourglass-split efb ${mx}`;
    document.getElementById('settingModalEfb-body').innerHTML = `
      <div class="efb-dlg__loading">
        <img src="${efb_var.images.logoGif}" alt="${efb_var.text.easyFormBuilder}">
        <div class="efb-dlg__loading-title">${efb_var.text.easyFormBuilder}</div>
        <div class="efb-dlg__loading-sub">${efb_var.text.pleaseWaiting}&hellip;</div>
        <div class="efb-dlg__loading-track"><div class="efb-dlg__loading-bar"></div></div>
      </div>`;

  } else if (type == "chart") {
    document.getElementById("settingModalEfb").classList.remove('modal-new-efb')
    if (!document.getElementById("settingModalEfb_").classList.contains('save-efb')) document.getElementById("settingModalEfb_").classList.add('save-efb')
  } else {
    document.getElementById("settingModalEfb_").classList.remove('save-efb')
    document.getElementById("settingModalEfb").classList.remove('modal-new-efb')
  }
}

/**
 * PUB-01: the class of the buttons' label (Send, Next, Previous, the copy button of the confirmation code). Row 0's
 * el_text_color is that label's colour, chosen apart from button_color (text-labelEfb on btn-darkb read 1.4:1). Below
 * 4.5:1 against the button (both ends of a gradient) the label is white or near-black, whichever reads better; the
 * form keeps its value; unknown classes stay. Twin of Formbuilder::button_text_class_efb() (PHP).
 * B4 (the builder's warning and efbBuilderApi's low_contrast): a third argument true answers {cls, ratio, ok} instead
 * (ratio: the label's lowest contrast against the button, null for colours it does not know; ok: ratio >= 4.5), so the
 * builder uses this one formula. The two-argument call is unchanged.
 */
function efb_btn_text_class_efb(btn, text) {
  const bgs = { primary: ['#3644d2'], darkb: ['#202a8d', '#4757e7'], pinkEfb: ['#ff4b93', '#ce0051'], danger: ['#e91a26', '#ec5560'],
    info: ['#31d2f2', '#a5fbff'], warning: ['#e9c31a', '#ecdd55'], success: ['#0fda31', '#77f5a7'], default: ['#2c3c91', '#eb5892'],
    muted: ['#6e6e6e', '#4c4c4c'], labelEfb: ['#657096'], secondary: ['#6c757d'], light: ['#f8f9fa'], dark: ['#212529'], white: ['#ffffff'] };
  const texts = { labelEfb: '#657096', darkb: '#202a8d', pinkEfb: '#ff4b93', white: '#ffffff', dark: '#212529', muted: '#6c757d', light: '#f8f9fa',
    primary: '#0d6efd', success: '#3fd18b', danger: '#ff455f', warning: '#ffc107', info: '#0dcaf0', secondary: '#6c757d', default: '#35103f', d: '#83859f' };
  text = typeof text === 'string' ? text.trim() : '';
  const hex = (cls, pre, map) => {
    const m = typeof cls === 'string' ? cls.trim().match(new RegExp('^' + pre + '-([A-Za-z0-9]+)(?:-([0-9a-fA-F]{6}))?$')) : null;
    if (!m) return null;
    if (m[1] === 'colorDEfb' && m[2]) return ['#' + m[2]];
    return Object.prototype.hasOwnProperty.call(map, m[1]) ? [].concat(map[m[1]]) : null;
  };
  const detail = arguments.length > 2 && arguments[2] === true;
  const bg = hex(btn, 'btn', bgs), tc = hex(text, 'text', texts);
  if (!bg || !tc) return detail ? { cls: text, ratio: null, ok: true } : text;
  const lum = (h) => { const c = [1, 3, 5].map((i) => { const v = parseInt(h.substr(i, 2), 16) / 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]; };
  const min = (fg) => bg.reduce((r, b) => { const a = lum(fg), c = lum(b); return Math.min(r, (Math.max(a, c) + 0.05) / (Math.min(a, c) + 0.05)); }, 21);
  const cur = min(tc[0]);
  if (cur >= 4.5) return detail ? { cls: text, ratio: cur, ok: true } : text;
  const w = min('#ffffff'), d = min('#212529');
  const best = w >= d ? ['text-white', w] : ['text-dark', d];
  const cls = best[1] > cur ? best[0] : text;
  return detail ? { cls: cls, ratio: cur, ok: false } : cls;
}

let add_buttons_zone_efb = (state, id) => {
  const stng = `  <div class="efb col-sm-10 efb">
  <div class="efb  BtnSideEfb btn-edit-holder d-none efb" id="btnSetting-button_group">
      <button type="button" class="efb btn efb btn-edit efb btn-sm" id="settingElEFb"
          data-id="id1" data-bs-toggle="tooltip" title="${efb_var.text.edit}"
          onclick="show_setting_window_efb('button_group')">
          <div class="icon-container efb"><i class="efb   bi-gear-wide-connected text-success" id="efbSetting"></i></div>
      </button>
  </div>
  </div>`;
  const floatEnd = id == "dropZoneEFB" ? 'float-end' : ``;
  const btnPos = id != "dropZoneEFB" ? ' text-center mx-2' : ''
  let dis = ''
  if (true) {
    let t = valj_efb.findIndex(x => x.type == "stripe");
     t = t==-1 ? valj_efb.findIndex(x => x.type == "persiaPay") : t;
     t = t==-1 ? valj_efb.findIndex(x => x.type == "paypal") : t;
    t = t != -1 ? valj_efb[t].step : 0;
    dis = (valj_efb[0].type == "payment" )&& (valj_efb[0].steps == 1 && t == 1) && preview_efb != true ? 'disabled' : '';
  }
  const corner = valj_efb[0].hasOwnProperty('corner') ? valj_efb[0].corner: 'rounded-3';
  // The builder's own canvas shows the colour as chosen (its colour controls change it in place); the page and the preview are made readable.
  const btnTextEfb = id == "dropZoneEFB" ? valj_efb[0].el_text_color : efb_btn_text_class_efb(valj_efb[0].button_color, valj_efb[0].el_text_color);
  const btns_align = valj_efb[0].hasOwnProperty('btns_align') ? valj_efb[0].btns_align + ' mx-3':'justify-content-center';
  const  row = Number(valj_efb[0].steps)==1 ? '' : 'row';
  // F16 phase 2: <button type="button">; the old <a role="button"> when the site keeps links (legacy_link_buttons).
  const efbNavTag = typeof efb_var !== 'undefined' && efb_var && Number(efb_var.legacy_btn) === 1 ? ['<a role="button" tabindex="0"', '</a>'] : ['<button type="button" tabindex="0"', '</button>'];
  const s = `
  <div class="efb d-flex ${btns_align} ${state == 0 ? 'd-block' : 'd-none'} ${btnPos} efb " id="f_btn_send_efb" data-tag="buttonNav">
    ${efbNavTag[0]} id="btn_send_efb" class="efb text-decoration-none mx-0 btn p-2 ${dis} ${valj_efb[0].button_color}  ${corner} ${valj_efb[0].el_height}  efb-btn-lg ${floatEnd}"> ${valj_efb[0].icon.length > 3 && valj_efb[0].icon != 'bi-undefined' && valj_efb[0].icon != 'bXXX' ? `<i class="efb   ${valj_efb[0].icon} mx-2  ${valj_efb[0].icon_color}   ${valj_efb[0].el_height}" id="button_group_icon"> </i>` : `<i class="efb d-none   ${valj_efb[0].icon} mx-2  ${valj_efb[0].icon_color}   ${valj_efb[0].el_height}" id="button_group_icon"> </i>`}<span id="button_group_button_single_text" class="efb  ${btnTextEfb} ">${efb_esc_efb(valj_efb[0].button_single_text)}</span>${efbNavTag[1]}
  </div>`
  const d = `
  <div class="efb d-flex ${btns_align} ${state == 1 ? 'd-block' : 'd-none'} ${btnPos} efb" id="f_button_form_np">
  ${efbNavTag[0]} id="prev_efb" class="efb text-decoration-none btn  p-2  ${valj_efb[0].button_color}    ${corner}   ${valj_efb[0].el_height}   efb-btn-lg ${floatEnd} m-1">${valj_efb[0].button_Previous_icon.length > 2 ? `<i class="efb  ${valj_efb[0].button_Previous_icon} ${valj_efb[0].icon_color} ${valj_efb[0].el_height}" id="button_group_Previous_icon"></i>` : ``} <span id="button_group_Previous_button_text" class="efb  ${btnTextEfb} ${valj_efb[0].button_Previous_icon != 'bi-undefined' ? 'mx-2' : ''}">${efb_esc_efb(valj_efb[0].button_Previous_text)}</span>${efbNavTag[1]}
  ${efbNavTag[0]} id="next_efb" class="efb text-decoration-none btn  ${dis} p-2 ${valj_efb[0].button_color}    ${corner}  ${valj_efb[0].el_height}    efb-btn-lg ${floatEnd} m-1"><span id="button_group_Next_button_text" class="efb  ${btnTextEfb} ${valj_efb[0].button_Next_text != 'bi-undefined' ? ' mx-2' : ''}">${efb_esc_efb(valj_efb[0].button_Next_text)}</span> ${valj_efb[0].button_Next_icon.length > 3 ? ` <i class="efb  ${valj_efb[0].button_Next_icon} ${valj_efb[0].icon_color}  ${valj_efb[0].el_height}" id="button_group_Next_icon"></i>` : ``}${efbNavTag[1]}
  </div>
  `
  let c = `<div class="efb footer-test efb">`
  if (id != "dropZoneEFB") {
     if(id =='body_efb') c = `<div class="efb footer-test efb p-1 ">`;
    c += state == 0 ? `${s}</div>` : `${d}</div> <!-- end btn -->`
  } else {
    if(valj_efb[0].captcha == true) document.getElementById('dropZoneEFB').classList.add('captcha');
    c = ` <div class="efb col-12 mb-2 mb-5 pb-5 mt-3 mx-1 bottom-0 ${valj_efb[0].captcha != true ? 'd-none' : ''} " id="recaptcha_efb"><img src="${efb_var.images.recaptcha}" id="img_recaptcha_perview_efb"></div>  <div class="efb bottom-0 " id="button_group_efb"> <div class="efb  ${row}  showBtns efb" id="button_group" data-id="button_group" data-tag="buttonNav">${s} ${d} ${stng} </div></div>`
  }
  // F11-E: the "Save and continue later" button, shown (disabled) in the preview when draft_on is set.
  if ((id == 'preview' || id == 'body_efb') && ['1', 'true'].includes(String(valj_efb[0].draft_on || ''))) {
    c += efb_draft_button_html_efb((efb_var.text && efb_var.text.draftSave) || 'Save and continue later', (typeof form_ID_emsFormBuilder !== 'undefined' ? form_ID_emsFormBuilder : 0), true);
  }
  if (id != 'preview' && id != 'body_efb' && !document.getElementById('button_group')) { document.getElementById(id).innerHTML += c } else {
    return c;
  }
}
/* F11-E: twin of Emsfb\Drafts::button_html() (tests/test-f11-parity.js). */
function efb_draft_button_html_efb(label, fid, preview) {
  const e = (v) => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  const id = parseInt(fid, 10) || 0;
  return '<div class="efb efb-draft-zone d-flex justify-content-center mt-2 mx-3" data-formid="' + id + '">'
    + '<button type="button" class="efb btn btn-outline-secondary btn-sm efb-draft-save" id="efb-draft-save-' + id + '" data-formid="' + id + '"' + (preview ? ' disabled aria-disabled="true"' : '') + '>'
    + '<i class="efb bi-bookmark me-1" aria-hidden="true"></i>' + e(label) + '</button></div>';
}
const colorTextChangerEfb = (classes, color) => { return classes.replace(/(text-primary|text-darkb|text-muted|text-secondary|text-pinkEfb|text-success|text-white|text-light|\btext-colorDEfb-+[\w\-]+|text-danger|text-warning|text-info|text-dark|text-labelEfb)/, ` ${color} `) ?? `${classes} ${color}`; }
const alignChangerElEfb = (classes, value) => { return classes.replace(/(justify-content-start|justify-content-end|justify-content-center)/, ` ${value} `) ?? `${classes} ${value} `; }
const alignChangerEfb = (classes, value) => { return classes.replace(/(txt-left|txt-right|txt-center)/, ` ${value} `) ?? `${classes} ${value} `; }
const RemoveTextOColorEfb = (classes) => { return classes.replace('text-', ``); }
const colorBorderChangerEfb = (classes, color) => { return classes.replace(/\bborder+-+[\w\-]+/gi, ` ${color} `) ?? `${classes} ${color} `; }
/* efb-square is the legacy default and still lives in saved forms, so it stays in the
   match list; the class is matched on word boundaries because the corner class is not
   always followed by a space, and .replace() returns the string untouched (never null)
   when nothing matched - so the append has to be an explicit branch, not `??`. */
const cornerChangerEfb = (classes, value) => {
  const corner = /(?:^|\s)(?:efb-square|efb-rounded|rounded-[0-5])(?=\s|$)/;
  return corner.test(classes) ? classes.replace(corner, ` ${value} `) : `${classes} ${value} `;
}
const colMdChangerEfb = (classes, value) => { return /\bcol-md-\d+/.test(classes) ? classes.replace(/\bcol-md-\d+/, ` ${value} `) : `${classes} ${value} `; }
const PxChangerEfb = (classes, value) => { return classes.replace(/\bpx+-\d+/, ` ${value} `) ?? `${classes} ${value} `; }
const MxChangerEfb = (classes, value) => { return classes.replace(/\bmx+-\d+/, ` ${value} `) ?? `${classes} ${value} `; }
const btnChangerEfb = (classes, value) => { return classes.replace(/\bbtn-outline-+\w+|\bbtn-+\w+/, ` ${value} `) ?? `${classes} ${value} `; }

const loading_messge_efb = () => {
  const svg = `<svg viewBox="0 0 120 30" height="15px" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet">
  <circle cx="15" cy="15" r="15" fill="#abb8c3">
      <animate attributeName="r" from="15" to="9"
               begin="0s" dur="1s"
               values="15;9;15" calcMode="linear"
               repeatCount="indefinite" />
  </circle>
  <circle cx="60" cy="15" r="9" fill="#abb8c3">
      <animate attributeName="r" from="9" to="15"
               begin="0.3s" dur="1s"
               values="9;15;9" calcMode="linear"
               repeatCount="indefinite" />
  </circle>
  <circle cx="105" cy="15" r="15" fill="#abb8c3">
      <animate attributeName="r" from="15" to="9"
               begin="0.6s" dur="1s"
               values="15;9;15" calcMode="linear"
               repeatCount="indefinite" />
  </circle>
</svg>`
  return `
<h3 class="efb fs-3 text-center">${efb_var.text.pleaseWaiting} ${svg}</h3>`
}
function copyCodeEfb(id , tagid = '') {
  var copyText = document.getElementById(id);
  var textVal = copyText.value || copyText.innerText;

  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(textVal).then(function() {
      if (tagid != '') {
        const t = (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.copied)
          ? efb_var.text : (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text)
          ? ajax_object_efm.text : null;
        const tag = document.getElementById(tagid);
        tag.innerHTML = t && t.copied ? t.copied.replace('%s','') : '✓';
      }
    });
  } else {
    copyText.select();
    copyText.setSelectionRange(0, 99999);
    document.execCommand("copy");
    if (tagid != '') {
      const t = (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.copied)
        ? efb_var.text : (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text)
        ? ajax_object_efm.text : null;
      const tag = document.getElementById(tagid);
      tag.innerHTML = t && t.copied ? t.copied.replace('%s','') : '✓';
    }
  }

}
/* The extensions behind each file preset: twin of Upload_Guard::preset_extensions() (tests/test-upload-field-presets.php). */
const efb_file_presets_efb = {
  image: 'png jpg jpeg gif webp heic heif',
  media: 'mp3 wav ogg oga webm m4a aac mp4 mkv avi mpeg mpg mov',
  document: 'xlsx xls doc docx dot dotx ppt pptx pptm txt pdf rtf odt ods odp',
  zip: 'zip rar 7z tar gz gzip tgz bz bz2 bzip bzip2 tbz tbz2 tz tz2 z',
};
function validExtensions_efb_fun(type, fileType,indx,fileName,accept) {
  type= type.toLowerCase();
  const row = indx && typeof indx === 'object' ? indx : valj_efb[indx]; // the field's row (or, as before, its index)
  if (fileName) {
    /* A chosen file is judged by its extension, as the server does (Upload_Guard): the MIME type a browser gives a file
       differs from computer to computer, or is empty. The list: the input's own accept (the server's), else the preset's. */
    const ext = /\.([a-z0-9]{1,10})$/.exec(String(fileName).toLowerCase());
    let list = String(accept || '').toLowerCase().split(',').map((x) => x.trim()).filter((x) => x[0] === '.').map((x) => x.slice(1));
    if (!list.length) {
      const p = efb_file_presets_efb;
      list = type === 'customize' ? String((row && row.file_ctype) || '').toLowerCase().replace(/[\s.]/g, '').split(',')
        : (p[type] || (type === 'allformat' ? [p.image, p.media, p.document, p.zip, 'csv bmp'].join(' ') : '')).split(' ');
    }
    return !!ext && list.includes(ext[1]);
  }
  const tt = row && row.file_ctype ? String(row.file_ctype).replaceAll(',',' , ') : '';
  filetype_efb={'image':'image/png, image/jpeg, image/jpg, image/gif, image/heic',
  'media':'audio/mpeg, audio/wav, audio/ogg, audio/webm, audio/mp4, video/mp4, video/webm, video/x-matroska, video/avi, video/mpeg , video/mpg, audio/mpg, video/mov, video/quicktime',
  'document':'.xlsx,.xls,.doc,.docx,.ppt, pptx,.pptm,.txt,.pdf,.dotx,.rtf,.odt,.ods,.odp,application/pdf,  text/plain, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/vnd.ms-excel, application/vnd.ms-powerpoint, application/vnd.openxmlformats-officedocument.presentationml.presentation, application/vnd.ms-powerpoint.presentation.macroEnabled.12, application/vnd.openxmlformats-officedocument.wordprocessingml.template,application/vnd.oasis.opendocument.spreadsheet, application/vnd.oasis.opendocument.presentation, application/vnd.oasis.opendocument.text',
  'zip':'.zip, application/zip, application/octet-stream, application/x-zip-compressed, multipart/x-zip, rar, application/x-rar-compressed, application/x-rar, application/rar, application/x-compressed, .rar, .zip, .7z, .tar, .gz, .gzip, .tgz, .tar.gz, .tar.gzip, .tar.z, .tar.Z, .tar.bz2, .tar.bz, .tar.bzip2, .tar.bzip, .tbz2, .tbz, .bz2, .bz, .bzip2, .bzip, .tz2, .tz, .z, .war, .jar, .ear, .sar, .rar, .zip, .7z, .tar, .gz, .gzip, .tgz, .tar.gz, .tar.gzip, .tar.z, .tar.Z, .tar.bz2, .tar.bz, .tar.bzip2, .tar.bzip, .tbz2, .tbz, .bz2, .bz, .bzip2, .bzip, .tz2, .tz, .z, .war, .jar, .ear, .sar',
  'allformat':'image/png, image/jpeg, image/jpg, image/gif, image/heic, audio/mpeg, audio/wav, audio/ogg, video/mp4, video/webm, video/x-matroska, video/avi, video/mpeg, video/mpg, audio/mpg, video/mov, video/quicktime, .xlsx,.xls,.doc,.docx,.ppt, pptx,.pptm,.txt,.pdf,.dotx,.rtf,.odt,.ods,.odp,application/pdf, text/plain, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/vnd.ms-excel, application/vnd.ms-powerpoint, application/vnd.openxmlformats-officedocument.presentationml.presentation, application/vnd.ms-powerpoint.presentation.macroEnabled.12, application/vnd.openxmlformats-officedocument.wordprocessingml.template,application/vnd.oasis.opendocument.spreadsheet, application/vnd.oasis.opendocument.presentation, application/vnd.oasis.opendocument.text, .zip, application/zip, application/octet-stream, application/x-zip-compressed, multipart/x-zip, .heic, video/mov, .mov, video/quicktime',
  'customize':tt
  }
  var allowed = filetype_efb[type];
  if (!allowed) return false;
  return allowed.includes(fileType) ;
}
let steps_len_efb

function prev_btn_efb() {
  var cs = current_s_efb;
  if (cs == 2) {
    var val = `<span id="button_group_Next_button_text" class="efb ${efb_btn_text_class_efb(valj_efb[0].button_color, valj_efb[0].el_text_color)} mx-2">${efb_esc_efb(valj_efb[0].button_Next_text)}</span><i class="efb ${valj_efb[0].el_height} ${valj_efb[0].button_Next_icon} ${valj_efb[0].icon_color}" id="button_group_Next_icon"></i>`;
    document.getElementById("next_efb").innerHTML = val;
    document.getElementById("next_efb").classList.toggle("d-none");
  } else if (cs == valj_efb[0].steps) {
    var val = `<span id="button_group_Next_button_text" class="efb ${efb_btn_text_class_efb(valj_efb[0].button_color, valj_efb[0].el_text_color)} mx-2">${efb_esc_efb(valj_efb[0].button_Next_text)}</span><i class="efb ${valj_efb[0].el_height} ${valj_efb[0].button_Next_icon} ${valj_efb[0].icon_color}" id="button_group_Next_icon"></i>`;
    document.getElementById("next_efb").innerHTML = val;
     if (sitekye_emsFormBuilder.length > 1 && (valj_efb[0].captcha == 1 || valj_efb[0].captcha == "1" ||  valj_efb[0].captcha == 'true')) {
      document.getElementById("next_efb").classList.remove("disabled");
    }
  }
  var current_s = document.querySelector('[data-step="step-' + current_s_efb + '-efb"]');
  if (valj_efb[0].type == "payment" && preview_efb != true) {
    let state = valj_efb.findIndex(x => x.type == "stripe");
    state = state == -1 ? valj_efb.findIndex(x => x.type == "persiaPay") : state;
    if (valj_efb[state].step == current_s) {
      document.getElementById("next_efb").classList.remove("disabled");
    }
  }
  prev_s_efb = document.querySelector('[data-step="step-' + (current_s_efb-1) + '-efb"]');
  var s = "" + (current_s_efb - 1) + "";
  var val = valj_efb.find(x => x.step == s);
  if(Number(valj_efb[0].show_icon)!=1){
      /* setProgressBar_efb() below recomputes every row from the step being
         moved to, but only for one of the new steps rows - a classic row still
         needs the step it is leaving cleared here, and so does a page where the
         shared runtime never loaded. */
      var leavingIcon_efb = document.querySelector('[data-step="icon-s-' + current_s_efb + '-efb"]');
      if (leavingIcon_efb) leavingIcon_efb.classList.remove("active");
      document.querySelector('[data-step="step-' + current_s_efb + '-efb"]').classList.toggle("d-none");
      document.getElementById("title_efb").className = val["label_text_color"];
      document.getElementById("desc_efb").className = val["message_text_color"];
      document.getElementById("title_efb").textContent = val["name"];
      document.getElementById("desc_efb").textContent = val['message'] != '' ? val['message'] : val['name'];
      document.getElementById("title_efb").classList.add("text-center", "efb", "mt-1");
      document.getElementById("desc_efb").classList.add("text-center", "efb", "fs-7");
  }
  current_s.classList.add('d-none');
  prev_s_efb.classList.remove("d-none");
  current_s_efb = current_s_efb - 1;
  localStorage.setItem("step", current_s_efb);
  setProgressBar_efb(current_s_efb, steps_len_efb);
  if (current_s_efb == 1) {
    document.getElementById("prev_efb").classList.toggle("d-none");
    document.getElementById("next_efb").classList.toggle("d-none");
  }
  if (Number(valj_efb[0].captcha) == 1 && current_s_efb < steps_len_efb) {
    document.getElementById("next_efb").classList.remove("disabled");
  }
  if (document.getElementById("body_efb")) {
    document.getElementById("body_efb").scrollIntoView({ behavior: "smooth", block: "center", inline: "center" });
  }
}
/* The preview's counterpart to fun_progessbar() in core-efb.js. It drives the
   steps row as well as the progress block, so it can no longer bail out when
   the author switched the progress bar off - the row is still there. */
function setProgressBar_efb(curStep, steps_len_efb) {
  var shell = document.querySelector('.efb-sp');
  if (typeof efbStepsSyncEfb === 'function' && shell) {
    var row = (valj_efb || []).find(function (x) { return String(x.type) === 'step' && Number(x.step) === Number(curStep); });
    efbStepsSyncEfb(shell, curStep, steps_len_efb, row && row.name ? row.name : '');
    return;
  }
  if (Number(valj_efb[0].show_pro_bar) == 1) return;
  var bar = document.querySelector(".progress-bar-efb");
  if (!bar) return;
  var percent = (curStep / steps_len_efb) * 100;
  percent = Math.round(percent * 100) / 100;
  bar.style.width = percent + "%";
}

localStorage.getItem('count_view') ? localStorage.setItem(`count_view`, parseInt(localStorage.getItem('count_view')) + 1) : localStorage.setItem(`count_view`, 0)

const alertStyles_efb = {
  danger: { bg: 'linear-gradient(135deg, #c00751 0%, #f95e5e 100%)', icon: 'bi-ban', color: '#fff' },
  warning: { bg: 'linear-gradient(135deg, #ffc107 0%, #ffb300 100%)', icon: 'bi-exclamation-triangle-fill', color: '#333' },
  success: { bg: 'linear-gradient(135deg, #065518  0%, #108f69 100%)', icon: 'bi-check-lg', color: '#fff' },
  info: { bg: 'linear-gradient(135deg, #202a8d 0%, #667eea 100%)', icon: 'bi-info-lg', color: '#fff' }
};

// Bootstrap Icons paths, inlined so alerts render instantly instead of waiting on the icon font to load.
const alertIconPaths_efb = {
  'bi-ban': 'M15 8a6.97 6.97 0 0 0-1.71-4.584l-9.874 9.875A7 7 0 0 0 15 8M2.71 12.584l9.874-9.875a7 7 0 0 0-9.874 9.874ZM16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0',
  'bi-exclamation-triangle-fill': 'M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2',
  'bi-check-lg': 'M12.736 3.97a.733.733 0 0 1 1.047 0c.286.289.29.756.01 1.05L7.88 12.01a.733.733 0 0 1-1.065.02L3.217 8.384a.757.757 0 0 1 0-1.06.733.733 0 0 1 1.047 0l3.052 3.093 5.4-6.425z',
  'bi-info-lg': 'm9.708 6.075-3.024.379-.108.502.595.108c.387.093.464.232.38.619l-.975 4.577c-.255 1.183.14 1.74 1.067 1.74.72 0 1.554-.332 1.933-.789l.116-.549c-.263.232-.65.325-.905.325-.363 0-.494-.255-.402-.704zm.091-2.755a1.32 1.32 0 1 1-2.64 0 1.32 1.32 0 0 1 2.64 0'
};
const alertCloseIconPath_efb = 'M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z';
const alertIconSvg_efb = (path, sizeRem) => `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="currentColor" style="width:${sizeRem}rem; height:${sizeRem}rem; display:block;"><path d="${path}"/></svg>`;

let alertCounter_efb = 0;

/* No RTL letter: LTR. Translated: the page's direction, Latin runs in <bdi> (one of 3+ words keeps its full stop). */
function efb_text_dir_efb(el, rtl) {
  if (!/[\u0590-\u08ff\ufb1d-\ufefc]/.test(el.textContent)) return el.dir = 'auto';
  // QA r9 A5: an untranslated English sentence with a Persian / Arabic name put into it (a gateway's label, a choice, a
  // form name) is still English. Its first sentence decides, by its words outside quotes (a tie keeps the page's
  // direction): more Latin words, it reads left to right and the right-to-left names are isolated.
  const R = '\u0590-\u08ff\ufb1d-\ufefc';
  const s = el.textContent.split(/[.!?\u061f](?:\s|$)/).find((x) => /[A-Za-z\u0590-\u08ff\ufb1d-\ufefc]/.test(x)) || '';
  // QA r15 V2: Persian / Arabic-Indic digits are numbers, not right-to-left words ("۱ entry restored." is English).
  const bare = s.replace(/"[^"]*"|\u201c[^\u201d]*\u201d|\u00ab[^\u00bb]*\u00bb/g, ' ').replace(/[\u0660-\u0669\u06f0-\u06f9]/g, '0');
  const n = (re) => (bare.match(re) || []).length;
  // QA r10 B3: with right-to-left words outside the quotes, only an English sentence (it has English function words:
  // "from", "the", "is" …) reads left to right; Latin product names alone ("Stripe Checkout و PayPal Checkout
  // آماده‌اند.") keep the page's direction.
  const rw = n(new RegExp('[' + R + '][' + R + '\\u200c]*', 'g'));
  // QA r12 V4: a small word inside a name ("Sign in with Google", "The Events Calendar", "Pay in 4 by Stripe") is part of
  // the name, not English: runs of capitalised words and numbers, with small words between them, are left out first.
  const nm = bare.replace(/(^|[^\w'-])[A-Z0-9][\w'-]*(?:\s+(?:(?:in|with|of|for|the|and|on|by|to|at|from|a|an|&)\s+)*[A-Z0-9][\w'-]*)*(?![\w'-])/g, '$1 ');
  const en = !rw || /(^|[^A-Za-z'])(the|a|an|is|are|was|were|be|been|to|of|for|from|in|on|at|by|with|and|or|not|no|can|cannot|could|will|would|should|must|this|that|these|those|it|its|you|your|we|our|has|have|had|do|does|did|please|only|than|then|when|if|into|as|but|there|here|which|who|what)(?![A-Za-z'])/i.test(nm);
  if (rtl && en && n(/[A-Za-z\u00c0-\u024f][\w\u00c0-\u024f'-]*/g) > rw) {
    el.dir = 'ltr';
    const w = document.createTreeWalker(el, 4), ns = [];
    while (w.nextNode()) ns.push(w.currentNode);
    ns.forEach((t) => {
      const f = document.createDocumentFragment();
      t.nodeValue.split(new RegExp('([' + R + '](?:[' + R + '\\u200c]|\\s(?=[' + R + ']))*)')).forEach((x, i) => {
        if (!(i % 2)) return x && f.append(x);
        const b = document.createElement('bdi'); b.textContent = x; f.append(b);
      });
      t.replaceWith(f);
    });
    return;
  }
  el.dir = rtl ? 'rtl' : 'ltr';
  const w = document.createTreeWalker(el, 4), ns = [];
  while (rtl && w.nextNode()) ns.push(w.currentNode);
  ns.forEach((n) => {
    const f = document.createDocumentFragment();
    n.nodeValue.split(/(\([A-Za-z\u00c0-\u024f][\w\u00c0-\u024f .,:;!?'"%&+\/@#-]*\)|[A-Za-z\u00c0-\u024f](?:[\w\u00c0-\u024f .,:;!?'"%&+\/@#-]|\([^()\u0590-\u08ff]*\))*)/).forEach((t, i) => {
      const m = i % 2 && t.match(t.trim().split(/\s+/).length > 2 ? /^(.*?)(\s*)$/ : /^(.*?)([\s.,:;!?]*)$/);
      if (!m) return t && f.append(t);
      // QA r15 V3: a quotation opened before the Latin run ("…: "E2EWL1Y7G8"") keeps its closing mark outside the
      // isolated run; inside it, the mark was drawn next to the opening one (E2EWL1Y7G8"").
      const q = /"$/.test(m[1]) && (m[1].split('"').length - 1) % 2 ? 1 : 0;
      const b = document.createElement('bdi'); b.textContent = m[1].slice(0, m[1].length - q); f.append(b, m[1].slice(m[1].length - q) + m[2]);
    });
    n.replaceWith(f);
  });
}

function alert_message_efb(title, message, sec, alertType) {
  try {
    sec = sec * 1000;
    const alertId = `alert_item_efb_${++alertCounter_efb}`;
    const style = alertStyles_efb[alertType] || alertStyles_efb.info;
    const isRtl = efb_var.rtl == 1;
    const rtl = isRtl ? 'rtl-text' : '';
    const isMobile = window.innerWidth < 768;

    let container = document.getElementById('alert_container_efb');
    let width = document.getElementById('adminmenuback')?.offsetWidth || 0;
    width = width > 0 ? width + 15 : 15;
    if (!container) {
      container = document.createElement('div');
      container.id = 'alert_container_efb';
      container.className = 'efb';
      // Bottom corner, not the top: at the top the toasts covered the form
      // builder's own toolbar (Save, Preview, Form Settings).
      container.style.cssText = `position:fixed; bottom:${isMobile ? 16 : 24}px; ${isRtl ? 'right' : 'left'}:${isMobile ? 16 : width}px; z-index:9999999; width:${isMobile ? 'calc(100vw - 32px)' : '33%'}; min-width:280px; max-width:450px; display:flex; flex-direction:column; gap:10px; pointer-events:none;`;
      document.body.appendChild(container);
    }

    const alertHtml = `
      <div id="${alertId}" class="efb alert_item_efb ${rtl}" role="alert" style="background:${style.bg}; border-radius:12px; padding:14px 16px; box-shadow:0 4px 20px rgb(0 0 0 / 49%); animation:slideIn_efb .3s ease; transition:all .3s ease; pointer-events:auto;">
        <div class="efb d-flex align-items-center">
          <div class="efb" style="display:flex; align-items:center; justify-content:center; border-radius:50%; padding:8px; margin-${isRtl ? 'left' : 'right'}:12px; flex-shrink:0; color:${style.color};">
            ${alertIconSvg_efb(alertIconPaths_efb[style.icon], 1.2)}
          </div>
          <div class="efb flex-grow-1" style="min-width:0;">
            ${title ? `<h6 class="efb mb-0" style="color:${style.color}; font-weight:600; font-size:max(.9rem,14.4px); text-transform:none;">${title}</h6>` : ''}
            ${message ? `<p class="efb mb-0" style="color:${style.color}; opacity:0.95; font-size:max(.8rem,12.8px); line-height:1.4;">${message}</p>` : ''}
          </div>
          <button type="button" class="efb p-0" aria-label="${(efb_var.text && efb_var.text.close) ? efb_var.text.close : 'Close'}" onclick="close_msg_efb('${alertId}')" style="display:flex; align-items:center; justify-content:center; background:rgba(255,255,255,0.2); border:none; border-radius:50%; width:26px; height:26px; cursor:pointer; flex-shrink:0; margin-${isRtl ? 'right' : 'left'}:8px; color:${style.color};">
            ${alertIconSvg_efb(alertCloseIconPath_efb, 1)}
          </button>
        </div>
      </div>`;

    container.insertAdjacentHTML('beforeend', alertHtml);
    document.querySelectorAll(`#${alertId} h6, #${alertId} p`).forEach((el) => efb_text_dir_efb(el, isRtl));

    setTimeout(() => {
      const el = document.getElementById(alertId);
      if (el) {
        el.style.opacity = '0';
        el.style.transform = `translateX(${isRtl ? '' : '-'}20px)`;
        setTimeout(() => el.remove(), 300);
      }
    }, sec);

  } catch (error) {
    console.warn('[Easy Form Builder]', message, error);
  }
}

function close_msg_efb(alertId) {
  const el = alertId ? document.getElementById(alertId) : document.querySelector('.alert_item_efb');
  if (el) {
    // An email toast the owner closed is remembered (see admin-efb.js).
    const emailKind = el.getAttribute && el.getAttribute('data-efb-email-toast');
    if (emailKind && typeof efb_builder_email_toast_closed === 'function') efb_builder_email_toast_closed(emailKind);
    const isRtl = efb_var.rtl == 1;
    el.style.opacity = '0';
    el.style.transform = `translateX(${isRtl ? '' : '-'}20px)`;
    setTimeout(() => el.remove(), 200);
  }
}
function noti_message_efb(message, alert ,id) {
  alert = alert ? `alert-${alert}` : 'alert-info';
  let d = document.getElementById(id);
  if(document.getElementById('noti_content_efb')){
    document.getElementById('noti_content_efb').remove()
  }
    // QA r21: added, not "innerHTML +=", which made what is in there anew (PayPal's button stopped working).
    d.insertAdjacentHTML('beforeend', ` <div id="noti_content_efb" class="efb w-75 mt-0 my-1 alert-dismissible alert ${alert}  ${efb_var.rtl == 1 ? 'rtl-text' : ''}" role="alert">
    <p class="efb my-0">${message}</p>
  </div>`);
}

function fun_el_select_in_efb(el) {
  const validSelectElements = new Set(['select', 'multiselect', 'conturyList', 'stateProvince','statePro','country','city', 'cityList', 'paySelect', 'payMultiselect']);
  return validSelectElements.has(el);
 }
function fun_el_check_radio_in_efb(el) {
  const validElements = new Set(['radio', 'checkbox', 'payRadio', 'payCheckbox', 'imgRadio', 'chlRadio', 'chlCheckBox']);
  return  validElements.has(el);
  }

function type_validate_efb(type) {
  return type == "select" || type == "multiselect" || type == "text" || type == "password" || type == "email" || type == "conturyList" || type == "stateProvince" || type == "file" || type == "url" || type == "color" || type == "date" || type == "textarea" || type == "tel" || type == "number" || type == "yesNo" ? true : false;
}

async function fun_offline_Efb() {
  const find_by_value = (val) => {
      const index = valj_efb.findIndex(row => row.value === val);
      if (index > -1) {
          return valj_efb[index];
      } else {
          return false;
      }
  };
  let el = '';
  if(localStorage.hasOwnProperty('sendback')==false) return;
  const values =   JSON.parse(localStorage.getItem('sendback'))
  let temp, id;
  for (let value of values) {

    sendBack_emsFormBuilder_pub.push(value);
    try { // an answer whose field is not on this page does not keep the others, or the way on after a payment, back
    switch (value.type) {
      case 'email':
      case 'text':
      case 'password':
      case 'tel':
      case 'url':
      case "date":
      case 'color':
      case 'range':
      case 'number':
      case 'firstName':
      case 'lastName':
      case 'prcfld':
        document.getElementById(value.id_ob).value = value.value;
        el = value.type === 'range' && document.getElementById(`${value.id_}_rv`);
        if (el) el.textContent = value.value; // the number beside the slider

        el=value.type;
        break;
      case 'textarea':
        document.getElementById(value.id_ob).value = String(value.value).replace(/@n#/g, '\n').replace(/&lt;/g, '<');

        el=value.type;
        break;
      case 'pdate':
      case 'ardate': {
        /* Auto-Populate and stored rows reach here without the field's own
         * check: a date the server cannot read ("12/05/1370 08:00") refused the
         * whole submission while the field looked empty. Show a readable date
         * as YYYY-MM-DD; drop one that is not a date, so the field is empty
         * for real and the usual required check applies. */
        const date_el = document.getElementById(value.id_ob) || document.getElementById(value.id_ + '_');
        const date_value = typeof efb_typed_date_efb === 'function'
          ? efb_typed_date_efb(value.value, value.type === 'pdate' ? 'jalali' : 'hijri')
          : (/^\d{4}-\d{2}-\d{2}$/.test(String(value.value)) ? String(value.value) : null);
        if (date_value === null) {
          sendBack_emsFormBuilder_pub.splice(sendBack_emsFormBuilder_pub.lastIndexOf(value), 1);
          if (date_el) date_el.value = '';
        } else {
          value.value = date_value;
          if (date_el) date_el.value = date_value;
        }
        el=value.type;
        break;
      }
      case 'checkbox':
      case 'radio':
      case 'payCheckbox':
      case 'payRadio':
      case 'payRadio':
        document.getElementById(value.id_ob).checked = true;

        el=value.type;
        break;
      case 'stateProvince':
        if(el=='contury' ||el=='conturyList' ){
            el = valj_efb.findIndex(x => x.id_ == value.id_);
            id= valj_efb[el].id_;
            await callFetchStatesPovEfb(id+'_options', temp, el, 'pubSelect',true);
          }

        el=value.type;
        break;
      case 'cityList':
      case 'city':
        if(el=='stateProvince' ||el=='stateProvinceList' ){
            el = valj_efb.findIndex(x => x.id_ == value.id_);
            id= valj_efb[el].id_;
            let iso2_country ='GB';
            let iso2_statePove = 'ENG';

            if(typeof autofilled_search_value_efb!== 'undefined'){
              temp = sendBack_emsFormBuilder_pub.find(x => x.id_ == id);
              iso2_country = temp.cont_;
              iso2_statePove = temp.statePrev_;
            }
            await callFetchCitiesEfb(id+'_options',iso2_country,iso2_statePove, el,'pubSelect',true);

          }

       el = value.type
       break;
      case 'paySelect':
      case 'select':
        /* QA r21 (decision 23): the row of a paid dropdown names the choice, not the element; the restore stopped here with
           an error and a visitor back from the bank, who had paid, could not send. */
        el = document.getElementById(`${value.id_}_options`) || document.getElementById(value.id_ob);
        if (el) el.value = value.value;

        el=value.type;
        break;
        case 'conturyList':
        case 'contury':
          id = valj_efb.findIndex(x => x.id_ == value.id_);
          el = find_by_value(value.value);
          temp = el.id_op

          valj_efb[id].hasOwnProperty('contury') ? valj_efb[id].country = temp : Object.assign(valj_efb[id], { country: temp });
          document.getElementById(value.id_ob).value = value.value;
          el=value.type;
        break;
      case 'multiselect':
      case 'payMultiselect':

        const op = document.getElementById(`${value.id_}_options`)
        if (op) {
          op.innerHTML = efb_esc_efb(value.value);
          const vs = op.textContent.split('@efb!').filter(Boolean), ids = String(value.ids || '').split(',');
          const on = Array.from(document.querySelectorAll(`[data-list="${op.dataset.id}"] tr[data-row]`)).filter((r) => vs.includes(r.dataset.name) || ids.includes(r.dataset.row)).map((r) => r.dataset.row);
          op.textContent = vs.join(',');
          if (on.length && typeof ms_set_efb === 'function') ms_set_efb(op, on);
        }

        el=value.type;
        break;
      case 'esign':
        el = document.getElementById(`${value.id_}_`);
        let ctx = el.getContext("2d");
        let image = new Image();
        image.onload = function () {
          ctx.drawImage(image, 0, 0);
        };
        if (/^data:image\//i.test(value.value)) image.src = value.value;

        el=value.type;
        break;
      case 'yesNo':
        el = document.querySelectorAll(`[data-lid='${value.id_}']`)
        for (let op of el) {
          if (op.dataset.value == value.value) {
            op.className += 'active';
          }
        }

        el=value.type;
        break;
      case 'switch':
        el = document.getElementById(`${value.id_}_`);
        el.setAttribute('aria-pressed', el.classList.toggle('active', /^(1|on)$/i.test(value.value)));
        el=value.type;
        break;
      case 'rating':
        if (value.value >= 1) document.getElementById(`${value.id_}-star1`).checked = true;
        if (value.value >= 2) document.getElementById(`${value.id_}-star2`).checked = true;
        if (value.value >= 3) document.getElementById(`${value.id_}-star3`).checked = true;
        if (value.value >= 4) document.getElementById(`${value.id_}-star4`).checked = true;
        if (value.value == 5) document.getElementById(`${value.id_}-star5`).checked = true;
        el=value.type;
        break;
      case 'document':
        let s = value.url.split('/');
        s = s.pop();
        el = document.getElementById(`${value.id_}_-message`);
        el.className = `efb text-success efb fs-7 fw-bolder`;
        el.innerHTML = `${efb_var.text.uploadedFile}: ${efb_esc_efb(s)}`;
        if(!el.classList.contains('show'))el.classList.add('show');

        el=value.type;
        break;
      case 'stripe':
      break;
      case 'persiaPay':
      break;
      case 'mobile':
        let v = value.value.split('+');
        el = document.getElementById(value.id_ob+'_');
        let storedPhoneNumber =value.value;
        if(v.length==3){
          storedPhoneNumber ='+'+ v[2];
        }
        const country =efb_var.wp_lan.split('_')[1].toUpperCase();
        // A6: without the library (not loaded, or delayed) the number is still shown as text.
        if (typeof window.intlTelInput !== 'function' || !el) { el=value.type; break; }
        let iti = window.intlTelInput.getInstance?.(el);
        if (iti?.ui?.telInput !== el) iti = window.intlTelInput(el, {
            initialCountry: country,
            loadUtils: () => import(efb_var.images.utilsJs)
        });
        iti.setNumber(storedPhoneNumber);

      el=value.type;
      break;
    }
    } catch (e) { console.error('EFB restore:', e); }
  }
  if(valj_efb[0].type=="payment" && valj_efb[0].getway=="persiaPay" && typeof get_authority_efb =="string"){
    fun_after_bankpay_persia_ui();
  }
}

function funTnxEfb(val, title, message, ov) {
  /* ov = optional per-rule confirmation display overrides from the server
     (conditional_confirmation). Every value is re-validated/escaped here so a
     tampered AJAX response cannot inject markup; when ov is absent or a field
     is empty, the form's own thank_you_message settings win and the normal
     form output stays identical. */
  const escTnx = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const safeHexTnx = (c) => (typeof c === 'string' && /^#[0-9a-fA-F]{6}$/.test(c)) ? c : '';
  const safeIconTnx = (i) => (typeof i === 'string' && /^bi-[a-z0-9-]+$/.test(i)) ? i : '';
  ov = (ov && typeof ov === 'object') ? ov : {};
  /* QA r18 U2 (decision 22): a form keeps the thank-you texts it was built with, the builder's English defaults
     ("Done", "Thank you", "Confirmation Code") on a site built in English. On a page in another language they are
     shown translated (efb_var.tnx_dflt: emsfb_tnx_defaults_efb(), English default => translation); the form is not
     changed, and a text the owner wrote is shown as written. */
  const tnxDf = (typeof efb_var === 'object' && efb_var && efb_var.tnx_dflt && typeof efb_var.tnx_dflt === 'object') ? efb_var.tnx_dflt : {};
  const tnxTr = (s) => (typeof s === 'string' && Object.prototype.hasOwnProperty.call(tnxDf, s.trim()) && typeof tnxDf[s.trim()] === 'string') ? tnxDf[s.trim()] : s;
  message = tnxTr(message);
  const done = tnxTr(valj_efb[0].thank_you_message.done) || efb_var.text.yad
  const corner = valj_efb[0].hasOwnProperty('corner') ? valj_efb[0].corner: 'rounded-3';
  const thankYou = tnxTr(valj_efb[0].thank_you_message.thankYou) || efb_var.text.thanksFillingOutform
  // F08: the form's own texts may hold smart tags: each becomes an isolated piece the page fills with
  // textContent (efb_smart_fill_done_efb: the server's values first); a server message is already resolved.
  const stMk = (x) => (typeof window !== 'undefined' && window.EFBSmart && typeof window.EFBSmart.messageMarkup === 'function') ? window.EFBSmart.messageMarkup(x) : x;
  const t = title ? title : (ov.done ? escTnx(ov.done) : stMk(done));
  const m = message && message !== thankYou ? message : stMk(thankYou);
  const clr_doneMessageEfb=valj_efb[0].hasOwnProperty("clrdoneMessageEfb") ? valj_efb[0].clrdoneMessageEfb :"doneMessageEfb" ;
  const clr_doneTitleEfb =valj_efb[0].hasOwnProperty("clrdoneTitleEfb") ? valj_efb[0].clrdoneTitleEfb :"doneTitleEfb" ;
  const clr_doniconEfb =valj_efb[0].hasOwnProperty("clrdoniconEfb") ? valj_efb[0].clrdoniconEfb :"doneTitleEfb" ;
  const doneTrackEfb=clr_doneTitleEfb ;
  const iconTnx = safeIconTnx(ov.icon) || (valj_efb[0].thank_you_message.hasOwnProperty('icon') ? valj_efb[0].thank_you_message.icon : 'bi-hand-thumbs-up');
  const iconStyleTnx = safeHexTnx(ov.icon_color) ? ` style="color:${safeHexTnx(ov.icon_color)}"` : '';
  const titleStyleTnx = safeHexTnx(ov.title_color) ? ` style="color:${safeHexTnx(ov.title_color)}"` : '';
  const messageStyleTnx = safeHexTnx(ov.message_color) ? ` style="color:${safeHexTnx(ov.message_color)}"` : '';
  const trackLabelTnx = ov.tracking_label ? escTnx(ov.tracking_label) : (tnxTr(valj_efb[0].thank_you_message.trackingCode) || efb_var.text.trackingCode);
  const show_track = valj_efb[0].trackingCode == true && valj_efb[0].type != "survey" ? true : false;
  // PUB-01: the copy button's label reads on its button (efb_btn_text_class_efb).
  const trackBtnTxt = typeof efb_btn_text_class_efb === 'function' ? efb_btn_text_class_efb(valj_efb[0].button_color, valj_efb[0].el_text_color) : valj_efb[0].el_text_color;
  // The code reads as it is typed on a right-to-left page too; digits and a dash alone (٢٦١٢٢٥-١٢٣) need the order forced.
  const isoTnx = /^[\p{Nd}-]+$/u.test(val) ? 'bdo' : 'bdi';
  const trckCd = `
  <div class="efb fs-4"><h5 class="efb mt-3 efb fs-4 ${clr_doneMessageEfb} text-center" id="doneTrackEfb">${trackLabelTnx}: <strong><${isoTnx} dir="ltr" style="display:inline-block">${val}</${isoTnx}></strong></h5>
               <input type="text" class="efb hide-input efb d-none " value="${val}" id="trackingCodeEfb">
               <div id="alert"></div>
           <button type="button" class="efb btn  ${corner} efb ${valj_efb[0].button_color}  ${trackBtnTxt}  ${show_track ? 'd-block mx-auto' : 'd-none mx-auto'} efb-btn-lg my-3 fs-5" onclick="copyCodeEfb('trackingCodeEfb' ,'trackingCodeEfb2')">
                   <i class="efb fs-5 bi-clipboard-check mx-1  ${trackBtnTxt}"></i><span id="trackingCodeEfb2">${efb_var.text.copy}</span>
               </button></div>`
  return `
                    <h4 class="efb  my-1 fs-2 ${doneTrackEfb} text-center" id="doneTitleEfb"${titleStyleTnx}>
                        <i class="efb ${iconTnx}  title-icon mx-2 fs-2 ${clr_doniconEfb}" id="DoneIconEfb"${iconStyleTnx}></i>${t}
                    </h4>
                    <h3 class="efb fs-4 ${clr_doneMessageEfb} text-center" id="doneMessageEfb"${messageStyleTnx}>${m}</h3>
                  <span class="efb text-center" ${show_track ? trckCd : ''}</span>
  `
}

function calPLenEfb(len) {
  let p = 2
  if (len <= 5) { p = 40 }
  else if (len > 5 && len <= 10) { p = 20 }
  else if (len > 10 && len <= 50) { p = 15 }
  else if (len > 50 && len <= 100) { p = 9 }
  else if (len > 100 && len <= 300) { p = 3 }
  else if (len > 300 && len <= 600) { p = 1.5 }
  else if (len > 600 && len <= 1000) { p = 1.2 }
  else { p = 1.1 }
  return p;
}
// Parse ordinary JSON first. Older EFB storage escaped every quote once more;
// reverse only that layer, preserving backslashes and escapes inside values.
function efbParseJson(value, preserveEncoding = false) {
  if (typeof value !== 'string') return value;
  if (value.charCodeAt(0) === 0xFEFF) value = value.slice(1);
  // QA r20 M1: a paid entry can be stored with a gap in its row numbers ({"0":…,"2":…}): it is the list of its rows.
  const efbRows = (v) => (v && typeof v === 'object' && !Array.isArray(v) && Object.keys(v).length && Object.keys(v).every((k) => /^\d+$/.test(k) && v[k] && typeof v[k] === 'object') ? Object.values(v) : v);
  let originalError;
  try { const decoded = JSON.parse(value); return preserveEncoding ? value : efbRows(decoded); } catch (error) { originalError = error; }
  const firstQuote = value.indexOf('"');
  if (firstQuote <= 0 || value[firstQuote - 1] !== '\\') throw originalError;
  let candidate = value;
  for (let i = 0; i < 5; i++) {
    const next = candidate.replace(/\\(?=")/g, '');
    if (next === candidate) break;
    candidate = next;
    try { const decoded = JSON.parse(candidate); return preserveEncoding ? candidate : efbRows(decoded); } catch (error) {}
  }
  candidate = value;
  for (let i = 0; i < 5; i++) {
    const next = candidate.replace(/\\([\\'"0])/g, function (_, char) { return char === '0' ? '\0' : char; });
    if (next === candidate) break;
    candidate = next;
    try { const decoded = JSON.parse(candidate); return preserveEncoding ? candidate : efbRows(decoded); } catch (error) {}
  }
  throw originalError;
}

function efbNormalizeJson(value) {
  if (typeof value !== 'string') return value;
  return efbParseJson(value, true);
}

function replaceContentMessageEfb(value, keepQuotes){
  if(typeof value !== 'string') return value;
  // Field text can itself look like JSON; only parsers should normalize it.
   value = value.replaceAll("@efb@sq#","'");
   value = value.replaceAll("@efb@vq#","`");
   /* A double quote is stored as @efb@dq#. Turned into a real " before the
      JSON is parsed it would break the JSON, so this used to write '' instead
      and every reader showed two apostrophes. Callers that parse first pass
      keepQuotes and turn the token into " afterwards (viewer, preview, CSV). */
   if (!keepQuotes) value = value.replaceAll("@efb@dq#",`''`);
   value = value.replaceAll("@efb@nq#",`<br>`);
  return value;
}
/* One upload at a time counts for a field: each gets a number, and the answer of an older one (another file chosen, the
 * file taken away meanwhile) is ignored. */
let efb_up_no_efb = 0;
/** The field starts anew: an upload that runs for it ends (its answer no longer counts), a failed choice is forgotten. */
function efb_upload_cancel_efb(id, form_id) {
  for (const e of files_emsFormBuilder) {
    if (!e || e.id_ !== id || e.multi || (form_id !== undefined && Number(e.form_id || 0) !== Number(form_id || 0))) continue;
    const xhr = e.xhr;
    delete e.up; delete e.xhr; delete e.file; delete e.m;
    e.state = 0;
    if (xhr) { xhr.efbCancelled = true; try { xhr.abort(); } catch (x) { /* ended already */ } }
  }
}
/**
 * A chosen file is not on the server: its entry says so (state 3, m the reason, file, again: another try can help), the
 * field shows it (efb_file_note_efb() in core-efb.js), and Next / Send stop there. A recording keeps its own state.
 */
function efb_upload_failed_efb(id, form_id, file, m, options, again) {
  const at = files_emsFormBuilder.findIndex((x) => x && x.id_ === id && !x.multi && Number(x.form_id || 0) === Number(form_id || 0));
  if (at !== -1) {
    const e = files_emsFormBuilder[at];
    delete e.up; delete e.xhr;
    if (options.recorder_type) files_emsFormBuilder.splice(at, 1);
    else { e.state = 3; e.m = m; e.file = file; e.again = !!again; }
  }
  if (options.silent) return;
  const bar = document.getElementById(id + '-prG');
  if (typeof efb_file_note_efb === 'function' && efb_file_note_efb(id, form_id)) { if (bar) bar.classList.add('d-none'); }
  else alert_message_efb('', m, 30, 'danger');
}
async function fun_upload_file_api_emsFormBuilder(id, type,tp,file,options) {
  options = options || {};
  const requestedFormId = options.hasOwnProperty('form_id') ? Number(options.form_id) || 0 : null;
  let indx = files_emsFormBuilder.findIndex(x => x.id_ === id && (requestedFormId === null || Number(x.form_id || 0) === requestedFormId));
  if (indx === -1) {
    let ob = typeof valueJson_ws !== 'undefined' ? valueJson_ws.find(x => x.id_ === id) : null;
    const shell = document.getElementById(id + '_');
    const fid = requestedFormId === null ? (ob && ob.hasOwnProperty('step') ? (shell ? Number(shell.dataset.formid) || 0 : 0) : 0) : requestedFormId;
    if (!ob && fid && typeof get_structure_by_form_id_efb === 'function') {
      const structure = get_structure_by_form_id_efb(fid) || [];
      ob = structure.find(x => x.id_ === id) || null;
    }
    files_emsFormBuilder.push({ id_: id, value: "@file@", state: 0, url: "", type: options.recorder_type || "file", name: ob ? ob.name : '', session: sessionPub_emsFormBuilder, form_id: fid });
    indx = files_emsFormBuilder.length - 1;
  }
  const entry = files_emsFormBuilder[indx];
  efb_upload_cancel_efb(id, entry.form_id);
  entry.state = 1;
  const up = entry.up = ++efb_up_no_efb;
  delete entry.m;
  entry.file = file;
  files_emsFormBuilder[indx].type = options.recorder_type || type;
  if (options.recorder_type) {
    files_emsFormBuilder[indx].recorder_type = options.recorder_type;
    files_emsFormBuilder[indx].recording_duration = Number(options.recording_duration) || 0;
  }
  const form_id = files_emsFormBuilder[indx].hasOwnProperty('form_id') ? files_emsFormBuilder[indx].form_id : 0;
  if (typeof efb_file_note_efb === 'function' && !options.recorder_type) efb_file_note_efb(id, form_id); // the note of an earlier choice goes
  const bar = document.getElementById(id + '-prG');
  if (bar) bar.classList.remove('d-none');
  if (!navigator.onLine) {
    const msg = efb_var.text.fileUploadNetworkError || efb_var.text.offlineSend;
    efb_upload_failed_efb(id, form_id, file, msg, options, true);
    return { success: false, error: msg };
  }
  let runtime;
  try {
    if (window.EFBRuntime) runtime=await window.EFBRuntime.prepare(Number(form_id)||0);
    if (window.EFBRuntime && options.response_id) {
      const ticket=await window.EFBRuntime.prepareTicket(options.response_id);
      if (ticket) options=Object.assign({},options,{response_token:ticket.response_upload_token});
    }
  } catch(error) {
    if (entry.up !== up) return {success:false,cancelled:true};
    efb_upload_failed_efb(id,form_id,file,error.message,options,true);
    return {success:false,error:error.message};
  }
  options = Object.assign({}, options, { up: up });
  let nonce_msg =''
  let sid =''
  if(form_id==0){
    sid = efb_var.sid;
  }else{
    const vj =fun_sid_efb(form_id)

    sid = vj.sid;
  }
  nonce_msg = efb_var.nonce ?? '';
  if (runtime) { sid=runtime.sid; nonce_msg=runtime.nonce; }
  const page_id = efb_var.page_id ;
  const idn =  id + '_';
  const delay = options.hasOwnProperty('delay') ? Math.max(0, Number(options.delay) || 0) : 500;
  return new Promise((resolve) => {
    setTimeout(() => {
      uploadFile_api(file, id, tp, nonce_msg ,indx ,idn,page_id,form_id,sid,options).then(resolve);
    }, delay);
  });
}
function uploadFile_api(file, id, pl, nonce_msg ,indx,idn,page_id,fid,sid,options) {
  options = options || {};
  const idB =id+'-prB';
  const mine = (x) => x && x.id_ === id && !x.multi && Number(x.form_id || 0) === Number(fid || 0) && (options.up === undefined || x.up === options.up);
  return fetch_uploadFile(file, id, pl, nonce_msg,page_id,fid,sid,options).then((data) => {

        var currentIndx = files_emsFormBuilder.findIndex(mine);
        if (currentIndx === -1) return { success: false, cancelled: true, error: 'Upload was cancelled.' };

        var responseData = data;
        if (data.hasOwnProperty('data')) {
          responseData = data.data;
        }

        if (data.success === true && responseData.success === true) {
          files_emsFormBuilder[currentIndx].url = responseData.file.url;
          files_emsFormBuilder[currentIndx].state = 2;
          files_emsFormBuilder[currentIndx].id = idn;
          const form_id = files_emsFormBuilder[currentIndx].hasOwnProperty('form_id') ? files_emsFormBuilder[currentIndx].form_id : 0;
          let ob = typeof valueJson_ws !== 'undefined' ? valueJson_ws.find(x => x.id_ === id) : null;
          if (!ob && form_id && typeof get_structure_by_form_id_efb === 'function') {
            const structure = get_structure_by_form_id_efb(form_id) || [];
            ob = structure.find(x => x.id_ === id) || null;
          }
          const sendbackFormId = options.hasOwnProperty('sendback_form_id') && !Number.isNaN(Number(options.sendback_form_id))
            ? Number(options.sendback_form_id)
            : form_id;
          const o = [{
            id_: files_emsFormBuilder[currentIndx].id_,
            name: files_emsFormBuilder[currentIndx].name,
            amount: ob && ob.amount ? ob.amount : 0,
            type: files_emsFormBuilder[currentIndx].type,
            value: '@file@',
            url: files_emsFormBuilder[currentIndx].url,
            // QA4-004: the upload token of this file (recordings and the single-file path); the submit refuses a file
            // without one (Upload_Guard::require_token(), on by default).
            ut: typeof responseData.ut === 'string' ? responseData.ut : '',
            session: sessionPub_emsFormBuilder,
            page_id: page_id,
            form_id: sendbackFormId,
          }];
          if (files_emsFormBuilder[currentIndx].recorder_type) {
            o[0].recording_duration = files_emsFormBuilder[currentIndx].recording_duration || 0;
          } else if (pl === 'msg' && file.name) {
            o[0].fnm = file.name; // the visitor's own file name, as a field of several files sends it
          }
          fun_sendBack_emsFormBuilder(o[0]);
          files_emsFormBuilder.splice(currentIndx, 1);
          const el = document.getElementById(idB)
          if(el){
            el.style.width = '100%';
            el.textContent = '100% = ' + file.name;
          }
          if(document.getElementById(id + '-prG')) document.getElementById(id + '-prG').classList.add('d-none');
          if (pl === 'msg' && !options.recorder_type && typeof efb_file_kept_efb === 'function') efb_file_kept_efb(id, fid, file);
          if (typeof options.onSuccess === 'function') options.onSuccess(responseData);
          return { success: true, data: responseData };
        } else {
          var errorMessage = 'Upload failed';
          if (responseData.hasOwnProperty('file') && responseData.file.hasOwnProperty('error')) {
            errorMessage = responseData.file.error;
          } else if (responseData.hasOwnProperty('m')) {
            errorMessage = responseData.m;
          } else if (responseData.hasOwnProperty('error')) {
            errorMessage = responseData.error;
          } else if (data.hasOwnProperty('m')) {
            errorMessage = data.m;
          }

          const el = document.getElementById(idB);
		  /* The server marks messages it wrote for the visitor - "this file is
		     too large", "you can attach up to 3 files" - with efb_user_message.
		     Those already say everything, so prefixing them with the generic
		     connection warning would only make the real reason harder to find.
		     The prefix stays for failures we have no server explanation for. */
		  const isUserMessage = responseData.efb_user_message === true || data.efb_user_message === true;
          if(el){
            el.style.width = '0%';
            el.textContent = '0% = ' + file.name;
          }
          efb_upload_failed_efb(id, fid, file, isUserMessage && errorMessage ? errorMessage : (efb_var.text.fileUploadNetworkError || efb_var.text.offlineSend), options, !isUserMessage || responseData.efb_retry === true);
          if (typeof options.onError === 'function') options.onError(errorMessage);
          return { success: false, error: errorMessage };
        }
      })
      .catch((error) => {
        if (!files_emsFormBuilder.some(mine)) return { success: false, cancelled: true, error: 'Upload was cancelled.' };
        const el = document.getElementById(idB);
        var errorMessage = typeof error === 'string' ? error : (error && error.message) || '';
        if(el) {
          el.style.width = '0%';
          el.textContent = '0% = Error: ' + file.name;
        }
        // The sentence a security plugin or the server wrote for the visitor, else what to do about a line that was cut.
        efb_upload_failed_efb(id, fid, file, error && error.efb_said ? errorMessage : (efb_var.text.fileUploadNetworkError || efb_var.text.offlineSend), options, true);
        if (typeof options.onError === 'function') options.onError(errorMessage);
        return { success: false, error: errorMessage };
      });
}
/* Mint a replacement wp_rest nonce for a page whose own nonce has died.
   Resolves to '' when that is not possible, so the caller can fall back to
   reporting the original failure rather than retrying blindly. */
function efb_fetch_fresh_nonce_efb() {
  try {
    const base = (typeof efb_var !== 'undefined' && efb_var.rest_url) ? efb_var.rest_url : '';
    if (!base) return Promise.resolve('');
    const headers = {};
    if (typeof efb_var !== 'undefined' && efb_var.sid) headers['sid'] = efb_var.sid;
    return fetch(base + 'Emsfb/v1/nonce/refresh', {
      method: 'GET', credentials: 'same-origin', cache: 'no-store', headers: headers
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        const fresh = d && d.nonce ? d.nonce : '';
        if (fresh) {
          /* efb_var is deep-frozen in the admin panel, so this is a best-effort
             share with the rest of the page; the retry uses the returned value
             directly and does not depend on the assignment landing. */
          try { efb_var.nonce = fresh; } catch (e) {}
          try { if (window.EFBHumanShield) window.EFBHumanShield.wpRestNonce = fresh; } catch (e) {}
        }
        return fresh;
      })
      .catch(() => '');
  } catch (e) {
    return Promise.resolve('');
  }
}
/* F09: the id an upload is sent for: a file field in a repeater row is the copy {child}_r{n} in the page, but the
 * server knows the field by its own id (options.field_id, or the copy's rpt_base in the form's structure). */
function efb_upload_field_id_efb(id, fid, options) {
  if (options && typeof options.field_id === 'string' && options.field_id !== '') return options.field_id;
  try {
    const st = fid && typeof get_structure_by_form_id_efb === 'function' ? get_structure_by_form_id_efb(fid) : null;
    const row = Array.isArray(st) ? st.find((x) => x && x.id_ === id) : null;
    if (row && typeof row.rpt_base === 'string' && row.rpt_base !== '') return row.rpt_base;
  } catch (e) { /* the builder preview: no form structure */ }
  return id;
}
function fetch_uploadFile(file, id, pl, nonce_msg,page_id ,fid ,sid,options) {
  options = options || {};
  let ticketRetried=false;
  var idB =id+'-prB';
  return new Promise((resolve, reject) => {
    // m: a sentence the server or a security plugin wrote for the visitor; without one the caller says what to do.
    const refuse = (m) => { const e = new Error(m); e.efb_said = m !== ''; reject(e); };
    /* The answer, whatever another plugin prints around it (efb_json_efb() in core-efb.js, as for a sent form). */
    const answer = (xhr) => {
      const t = String(xhr.responseText || '');
      if (typeof efb_json_efb === 'function') return efb_json_efb({ text: () => Promise.resolve(t) });
      return Promise.resolve().then(() => JSON.parse(t.slice(Math.max(0, t.indexOf('{')), t.lastIndexOf('}') + 1)));
    };
    /* An upload may be sent twice. A 403 means the nonce baked into the page
       has expired - a cached page, a re-login, or a form simply left open past
       the nonce window. The submit path already refreshes and replays on 403;
       this one did not, so the attachment died on a bare "Forbidden" with no
       way back. Response Box uploads felt it worst: they carry no form id, so
       the server's session fallback could not rescue them either. */
    const send = (activeNonce, isRetry) => {
    const formData = new FormData();
    formData.append('async-upload', file);
    formData.append('id', typeof efb_upload_field_id_efb === 'function' ? efb_upload_field_id_efb(id, fid, options) : id);
    formData.append('pl', pl);
    formData.append('nonce_msg', activeNonce);
    formData.append('sid', sid);
    formData.append('fid', fid);
    formData.append('page_id', efb_var.page_id);
    formData.append('ut', '1'); // this script sends the answer's token (ut) back with the row
    /* Response Box uploads have no form field to bind to. Send the ticket
       scope explicitly so the server can grant its broad safe-file policy
       only to the conversation that is actually open. */
    if (options.response_id) formData.append('response_id', String(options.response_id));
    if (options.response_track) formData.append('response_track', String(options.response_track));
    if (options.response_token) formData.append('response_token', String(options.response_token));
    if (options.recorder_type) formData.append('recorder_type', options.recorder_type);
    if (options.hasOwnProperty('recording_duration')) formData.append('recording_duration', String(options.recording_duration));
    const url = efb_var.rest_url + 'Emsfb/v1/forms/file/upload';
    const xhr = new XMLHttpRequest();
    xhr.upload.addEventListener('progress', (event) => {
    if (event.lengthComputable) {
      const percent = Math.round((event.loaded / event.total) * 100);
      const el = document.getElementById(idB)
       if(el){
         el.style.width = percent + '%';
         el.textContent = percent + '% = ' + file.name;
       }
       if (typeof options.onProgress === 'function') options.onProgress(percent);
    }
    });
    xhr.addEventListener('load', () => {
    if (xhr.status >= 200 && xhr.status < 300) {
      answer(xhr).then((response) => {
        const failure=response && response.data ? response.data : response;
        if (failure && failure.code==='efb_ticket_access_expired' && options.response_id && window.EFBRuntime && !ticketRetried) {
          ticketRetried=true;
          window.EFBRuntime.prepareTicket(options.response_id,true).then(ticket=>{
            if (!ticket) { reject(failure.error || 'Reopen the conversation.'); return; }
            options=Object.assign({},options,{response_token:ticket.response_upload_token});
            send(activeNonce,isRetry);
          }).catch(error=>reject(error.message));
          return;
        }
        resolve(response);
      }).catch(() => {
        if (window.EFBRequestHealth) window.EFBRequestHealth.report('upload', 0);
        refuse('');
      });
    } else {
      /* Security plugins may deliberately return 403/429 with a useful JSON
       * message. Keep that message for the recorder's inline retry UI instead
       * of collapsing it into the generic "network" warning. */
      answer(xhr).catch(() => null).then((response) => {
        const payload = response && response.data ? response.data : response;
        const said = payload && (payload.m || payload.error || (xhr.status < 500 && payload.message));
        const nonceError = !!response && ['rest_cookie_invalid_nonce', 'efb_nonce_expired', 'efb_nonce_missing'].includes(response.code);
        const fresh = xhr.status === 403 && nonceError && !isRetry ? efb_fetch_fresh_nonce_efb() : Promise.resolve('');
        return fresh.then((nonce) => {
          if (nonce) { send(nonce, true); return; }
          if (window.EFBRequestHealth) window.EFBRequestHealth.report('upload', xhr.status);
          // No sentence for the visitor in it (a site that is closed to guests, a security plugin, the host's own limit): what
          // the same refusal says when the form is sent. An error page (5xx) keeps the upload's own sentence.
          const info = { status: xhr.status, code: String((payload && payload.code) || (response && response.code) || ''), m: '', shape: 'wp' };
          const cause = typeof efb_failure_cause_efb === 'function' && xhr.status >= 400 && xhr.status < 500 ? efb_failure_cause_efb(info) : '';
          refuse(typeof said === 'string' && said && cause !== 'closed' ? said : cause ? efb_plain_text_efb(efb_request_text_efb(cause, info)) : '');
        });
      });
    }
    });
    xhr.addEventListener('error', () => {
    if (window.EFBRequestHealth) window.EFBRequestHealth.report('upload', 0);
    refuse('');
    });
    ['timeout','abort'].forEach(event=>xhr.addEventListener(event,()=>{
      if (window.EFBRequestHealth && !xhr.efbCancelled) window.EFBRequestHealth.report('upload',0);
      refuse('');
    }));
    const entry = options.up ? files_emsFormBuilder.find((x) => x && x.up === options.up) : null;
    if (entry) entry.xhr = xhr;
    xhr.open('POST', url, true);
    xhr.timeout=300000;
    xhr.setRequestHeader('X-WP-Nonce', activeNonce);
    if (sid) xhr.setRequestHeader('sid', sid);
    /* Apache/PHP installations commonly discard or do not expose headers with
       underscores. Use a conventional hyphenated header for the form binding. */
    if (fid) xhr.setRequestHeader('X-EFB-Form-Id', fid);
    xhr.send(formData);
    };
    send(nonce_msg, false);
  });
}
if (!Array.prototype.findIndex) {
  Array.prototype.findIndex = function(predicate) {
    if (this == null) {
      throw new TypeError('Array.prototype.findIndex called on null or undefined');
    }
    if (typeof predicate !== 'function') {
      throw new TypeError('predicate must be a function');
    }
    var list = Object(this);
    var length = parseInt(list.length) || 0;
    var thisArg = arguments[1];
    for (var i = 0; i < length; i++) {
      if (predicate.call(thisArg, list[i], i, list)) {
        return i;
      }
    }
    return -1;
  };
}

function santize_string_efb(str){
  if(str==undefined || str==null) return null;
  const regexp = /(<)(script[^>]*>[^<]*(?:<(?!\/script>)[^<]*)*<\/script>|\/?\b[^<>]+>|!(?:--\s*(?:(?:\[if\s*!IE]>\s*-->)?[^-]*(?:-(?!->)-*[^-]*)*)--|\[CDATA[^\]]*(?:](?!]>)[^\]]*)*]])>)/g
  return  str.replaceAll(regexp,'do not use HTML tags');
}
window.addEventListener('offline', (e) => {  });
window.addEventListener('online', (e) => {  });
 function fun_show_val_range_efb(id ){
  const s = document.getElementById(id+'_');
  if (s && s.dataset.efbUntouched) { delete s.dataset.efbUntouched; s.removeAttribute('aria-valuetext'); }
  document.getElementById(id+'_rv').innerText=document.getElementById(id+'_').value;
 }
 santize_string_efb = (str) => {
  if(str==undefined || str==null) return null;
  const regexp = /(<)(script[^>]*>[^<]*(?:<(?!\/script>)[^<]*)*<\/script>|\/?\b[^<>]+>|!(?:--\s*(?:(?:\[if\s*!IE]>\s*-->)?[^-]*(?:-(?!->)-*[^-]*)*)--|\[CDATA[^\]]*(?:](?!]>)[^\]]*)*]])>)/g
  return str.replaceAll(regexp, '');
}
const preKsesLessThan_efb=(text)=>{
  return text.replace(/<[^>]*?((?=<)|>|$)/g, function(match) {
    return preKsesLessThanCallback_efb(match);
  });
}
const preKsesLessThanCallback_efb=(matches)=>{
  if (matches[0].indexOf(">") === -1) {
    return sanitizeXSS_efb(matches[0]);
  }
  return matches[0];
}
function sanitizeXSS_efb(unsafe) {
  const replacements = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    "'": '&#39;',
    '"': '&quot;',
    '\\': '\\\\',
    '=': '&#61;',
    '/': '&#47;',
    '`': '&#96;',
    '%': '&#37;',
    ';': '&#59;',
    ':': '&#58;',
    '(': '&#40;',
    ')': '&#41;',
    'javascript:': 'javascript&#58;',
    'data:': 'data&#58;',
    'vbscript:': 'vbscript&#58;',
    'livescript:': 'livescript&#58;',
    'mhtml:': 'mhtml&#58;',
    'mocha:': 'mocha&#58;',
    'xss:': 'xss&#58;',
    '&lt;script': '&lt;scr&#105;pt',
    '&lt;/script': '&lt;&#47;scr&#105;pt',
    '&lt;iframe': '&lt;ifr&#97;me',
    '&lt;/iframe': '&lt;&#47;ifr&#97;me',
    '&lt;object': '&lt;obj&#101;ct',
    '&lt;/object': '&lt;&#47;obj&#101;ct',
    '&lt;embed': '&lt;emb&#101;d',
    '&lt;/embed': '&lt;&#47;emb&#101;d',
    '&lt;applet': '&lt;app&#108;et',
    '&lt;/applet': '&lt;&#47;app&#108;et',
    '&lt;meta': '&lt;m&#101;ta',
    '&lt;/meta': '&lt;&#47;m&#101;ta',
    '&lt;base': '&lt;b&#97;se',
    '&lt;/base': '&lt;&#47;b&#97;se',
    '&lt;link': '&lt;l&#105;nk',
    '&lt;/link': '&lt;&#47;l&#105;nk',
    '&lt;style': '&lt;styl&#101;',
    '&lt;/style': '&lt;&#47;styl&#101;'
  };

  return unsafe.replace(/&|<|>|'|"|\\|=|\/|`|%|;|:|\(|\)|javascript:|data:|vbscript:|livescript:|mhtml:|mocha:|xss:|&lt;script|&lt;\/script|&lt;iframe|&lt;\/iframe|&lt;object|&lt;\/object|&lt;embed|&lt;\/embed|&lt;applet|&lt;\/applet|&lt;meta|&lt;\/meta|&lt;base|&lt;\/base|&lt;link|&lt;\/link|&lt;style|&lt;\/style/g, match => replacements[match]);
}
const stripAllTags_efb=(string, removeBreaks = false)=>{
  string = string.replace(/</g, '＜');
  string = string.replace(/>/g, '＞');
  if (removeBreaks) {
    string = string.replace(/[\r\n\t ]+/g, " ");
  }
  return string.trim();
}
/* A form's own text (label, choice, button, placeholder, id) for markup: escaped once, as esc_html() / esc_attr() do
   (an entity that is there stays). tags: the plain text tags a description may hold stay. */
function efb_esc_efb(v, tags) {
  const s = String(v == null ? '' : v).replace(/&(?!(?:#\d+|#x[\da-f]+|[a-z][\da-z]*);)/gi, '&amp;').replace(/[<>"'`]/g, (c) => '&#' + c.charCodeAt(0) + ';');
  return tags ? s.replace(/&#60;(\/?(?:b|i|u|em|small|strong|sub|sup)|br ?\/?)&#62;/gi, '<$1>') : s;
}
/* What a visitor or an owner typed, as text: "<" and ">" become their wide signs, runs of spaces one space, a line break
   @n# (keep_newlines) or a space. An address and a percent sign stay as they were typed ("caf%E9", "50%off"), as in
   efb_text_field() on the server; the text is escaped where it is printed. */
const sanitize_text_efb=(str, keep_newlines = false)=>{
  if (typeof str === 'object' || Array.isArray(str)) {
    return '';
  }else if(str==null || str==undefined){
    return str;
  }
  str = str.toString();
  let filtered=str;
  if (filtered.indexOf('<') !== -1) {
    filtered = stripAllTags_efb(filtered, false);
    filtered = filtered.replace(/<\n/g, '&lt;\n');
  }
  if (!keep_newlines) {
    filtered = filtered.replace(/[\r\n\t ]+/g, ' ');
  }else{
    filtered = filtered.replace(/[\t ]+/g, ' ');
    filtered = filtered.trim().replace(/\r\n?|\n/g, '@n#');
  }
  return filtered.trim();
}

/** The code of an HTML field as the owner wrote it, also from a form saved by an older version (twin: html_code_efb() in functions.php). */
function efb_html_code_efb(v) {
  return String(v == null ? '' : v).replace(/(=")(?:@!)+|(?:@!)+(?=")/g, '$1').replace(/@!/g, '"').replace(/@efb@nq#/g, '\n');
}

function text_nr_efb(text , type){
  const val = type ==1 ?'<br>': '\n';
  text = text.replace(/@n#/g, val);
  return text;
}
function efb_remove_forbidden_chrs(text){
return text.replaceAll(/[!@#$%^&*()_,+}{?><":<=\][';/.\\|}]/g, '-');
}

function sendback_state_handler_efb(id_, state, step){
  const indx = sendback_efb_state.findIndex(x=>x.id_==id_);
  if(indx==-1 && state==false){
    sendback_efb_state.push({id_:id_,state:state,step:step})
    if(document.getElementById('btn_send_efb') && document.getElementById('btn_send_efb').classList.contains('disabled')==false )document.getElementById('btn_send_efb').classList.add('disabled');
    else if(document.getElementById('next_efb') && document.getElementById('next_efb').classList.contains('disabled')==false )document.getElementById('next_efb').classList.add('disabled');
  }else if(indx>-1 && state==true && sendback_efb_state.length>0){
    sendback_efb_state.splice(indx,1);
    setTimeout(() => {
      const indx_ = sendback_efb_state.findIndex(x=>x.step==step);
      if(indx_==-1 || sendback_efb_state.length==0){
        if(document.getElementById('btn_send_efb'))document.getElementById('btn_send_efb').classList.remove('disabled');
        else if(document.getElementById('next_efb'))document.getElementById('next_efb').classList.remove('disabled');
      }
    }, 200);
  }
}
/* The id_ of the option a <select> is sitting on. Defined here as well as
   in core-efb.js because this file is the one that loads on both the admin
   and the front end; the two definitions are identical, so whichever script
   lands last is the one that answers. */
selected_option_id_efb = (el) => {
  const op = el && el.options ? el.options[el.selectedIndex] : null;
  if (!op) return "";
  return op.id || (op.dataset ? (op.dataset.op || op.dataset.id || "") : "");
};
/* The data of a list's picked option; {} when nothing is picked (a province list emptied to load another country's). */
function efb_picked_efb(el) { return (el.options && el.options[el.selectedIndex] || {}).dataset || {}; }
function handle_change_event_efb(el){
    slice_sback=(i)=>{
      sendBack_emsFormBuilder_pub.splice(i, 1)
    }
    delete_by_id=(id)=>{
      const i = get_row_sendback_by_id_efb(id);
      if (i != -1) { slice_sback(i) }
    }
    el_empty_value=(id)=>{
      const id_ = id +'_';
      const s = valj_efb.find(x => x.id_ == id);
      const el_msg = document.getElementById(id_+'-message');
      if(Number(s.required)==0){
        document.getElementById(id_).className = colorBorderChangerEfb(document.getElementById(id_).className, s.el_border_color);
        el_msg.classList.remove('show');
      if(typeof(sendback_state_handler_efb)=='function') sendback_state_handler_efb(id,true,current_s_efb);
      }else{
        document.getElementById(id_).className = colorBorderChangerEfb(document.getElementById(id_).className, "border-danger");
        if(el_msg.classList.contains('show')==false)el_msg.classList.add('show');
        el_msg.innerHTML = efb_var.text.enterTheValueThisField;
      }
      delete_by_id(id);
    }
    validate_len_efb =()=>{
      let offsetw = offset_view_efb();
      const mi=()=> {return  el.type!="number" ? 2 :0}
      const num = el.type == "number"; // Min / Max of a number are values: -10, 0.5
      let len = el.hasAttribute('minlength')  ? (num ? Number(el.getAttribute('minlength')) : el.minLength) :mi();
      if (value.length < len && el.type!="number") {
        state = false;
        el.className = colorBorderChangerEfb(el.className, "border-danger");
        vd = document.getElementById(`${el.id}-message`);
        let m = efb_var.text.mmplen.replace('NN',len);
        let msg = Number(offsetw)<380 && window.matchMedia("(max-width: 480px)").matches==0 ? `<div class="efb fs-5 nmsgefb bi-exclamation-diamond-fill" onclick="alert_message_efb('${m}','',10,'danger')"></div>` : m ;
              if(vd){
                if(Number(offsetw)<525 && window.matchMedia("(max-width: 480px)").matches==0){
                  vd.classList.add('unpx');
                }
                vd.innerHTML =msg;
                vd.classList.add('show');
              }
              delete_by_id(id_);
              return 0;
      }else if(num && el.hasAttribute('minlength') && Number(value) < len){
        state = false;
        el.className = colorBorderChangerEfb(el.className, "border-danger");
        vd = document.getElementById(`${el.id}-message`);
        let m = efb_var.text.mcplen.replace('NN',len);
        let msg = Number(offsetw)<380 && window.matchMedia("(max-width: 480px)").matches==0 ? `<div class="efb fs-5 nmsgefb bi-exclamation-diamond-fill" onclick="alert_message_efb('${m}','',10,'danger')"></div>` : m ;
              if(vd){
                if(Number(offsetw)<525 && window.matchMedia("(max-width: 480px)").matches==0){
                  vd.classList.add('unpx');
                }
                vd.innerHTML =msg;
                vd.classList.add('show');
              }
              delete_by_id(id_);
              return 0;
      }
      len =  el.hasAttribute('maxlength') ? (num ? Number(el.getAttribute('maxlength')) : el.maxLength) :0;
      if(len==0) return 1;
      if (value.length > len && el.type!="number") {
        state = false;
        el.className = colorBorderChangerEfb(el.className, "border-danger");
        vd = document.getElementById(`${el.id}-message`);
        let m = efb_var.text.mmxplen.replace('NN',len);
        let msg = Number(offsetw)<380 && window.matchMedia("(max-width: 480px)").matches==0 ? `<div class="efb fs-5 nmsgefb bi-exclamation-diamond-fill" onclick="alert_message_efb('${m}','',10,'danger')"></div>` : m ;
              if(vd){
                if(Number(offsetw)<525 && window.matchMedia("(max-width: 480px)").matches==0){
                  vd.classList.add('unpx');
                }
                vd.innerHTML =msg;
                vd.classList.add('show');
              }
              delete_by_id(id_);
              return 0;
      }else if(num && Number(value) > len){
        state = false;
        el.className = colorBorderChangerEfb(el.className, "border-danger");
        vd = document.getElementById(`${el.id}-message`);
        let m = efb_var.text.mxcplen.replace('NN',len);
        let msg = Number(offsetw)<380 && window.matchMedia("(max-width: 480px)").matches==0 ? `<div class="efb fs-5 nmsgefb bi-exclamation-diamond-fill" onclick="alert_message_efb('${m}','',10,'danger')"></div>` : m ;
              if(vd){
                if(Number(offsetw)<525 && window.matchMedia("(max-width: 480px)").matches==0){
                  vd.classList.add('unpx');
                }
                vd.innerHTML =msg;
                vd.classList.add('show');
              }
              delete_by_id(id_);
              return 0;
      }
            return 1;
    }
    const formid = el.dataset.hasOwnProperty('formid') ? el.dataset.formid : -1;
    // get_structure_by_form_id_efb() lives in the public core-efb.js; the builder preview has only its own
    // valj_efb, and the call threw there on every field change.
    if (typeof get_structure_by_form_id_efb === 'function') valj_efb = get_structure_by_form_id_efb(formid);
    let ob = valj_efb.find(x => x.id_ === el.dataset.vid);
    let value = ""
    const id_ = el.dataset.vid
    let state
    if(!ob){
      if(el.id.includes('chl')!=false){
        ob= sendBack_emsFormBuilder_pub.find(x => x.id_ob === el.dataset.id);
      }
    }
    let vd ;
    if(valj_efb[0].hasOwnProperty('booking') && Number(valj_efb[0].booking)==1) {
      const r = fun_booking_avilable(el)
      if(r[0]==false){
        alert_message_efb(r[1],'',150,'danger')
        return
      }
    }
    // F01: in the builder preview a masked field is checked like on the public page (core-efb.js).
    const mask_fd_efb = typeof efb_mask_preview_fd_efb === 'function' && (el.type === 'text' || el.type === 'tel') ? efb_mask_preview_fd_efb(el) : null;
    if (mask_fd_efb) {
      if (EfbMasks.normalize(el.value, {}) === '') { el_empty_value(id_); return; }
      const mr = EfbMasks.fieldCheck(mask_fd_efb, el.value);
      if (!mr.ok) { efb_mask_preview_error_efb(el, mr.code, mask_fd_efb); delete_by_id(id_); return; }
      value = mr.stored;
      state = true;
      el.className = colorBorderChangerEfb(el.className, "border-success");
      vd = document.getElementById(`${el.id}-message`);
      if (vd) { vd.textContent = ''; vd.classList.remove('show'); vd.style.display = 'none'; }
    } else
    switch (el.classList.contains('intlPhone') ? 'text' : el.type) {
      case "text":
      case "color":
      case "number":
      case "date":
      case "textarea":
        const outp = el.type =="textarea" ?true : false
        value = sanitize_text_efb(el.value,outp);
        if(value.length==0){el_empty_value(id_); return;}
        if(el.classList.contains("intlPhone")==true){
          el.value = el.value.replace(/\s/g, '');
          value = el.value;
         return;
        }else if(el.classList.contains("pdpF2")==true){
          const pdp_regex = /^\d{4}-\d{2}-\d{2}$/;
          if(!pdp_regex.test(el.value)){
            el.className = colorBorderChangerEfb(el.className, "border-danger");
            vd = document.getElementById(`${el.id}-message`);
            vd.innerHTML = efb_var.text.enterValidDate;
            if(vd.classList.contains('show')==false)vd.classList.add('show');
            if(typeof(sendback_state_handler_efb)=='function') sendback_state_handler_efb(id_,false,current_s_efb);
            delete_by_id(id_);
            return;
          }
          valid = true;
          value = el.value;
        }
        if(validate_len_efb()==0 && (el.dataset.hasOwnProperty('type') && el.dataset.type!="chlCheckBox")){
          if(typeof(sendback_state_handler_efb)=='function') sendback_state_handler_efb(id_,false,current_s_efb);
         return;
        }else {
          if (value.search(`"`) != -1) {
            el.value = value.replaceAll(`"`, '');
            noti_message_efb(`Don't use forbidden Character like: "` , 'danger' , `step-${current_s_efb}-efb-msg` );
          }
          el.className = colorBorderChangerEfb(el.className, "border-success");
          vd= document.getElementById(`${el.id}-message`)
          if(vd)vd.classList.remove('show');
        }
        break;
      case 'url':
        vd = document.getElementById(`${el.id}-message`)
        const che = el.value.match(/^https?:\/\/(?:www\.)?[-a-zA-Z0-9@:%._\+~#=]{1,256}\.[a-zA-Z0-9()]{1,6}\b(?:[-a-zA-Z0-9()@:%_\+.~#?&\/=]*)$/g);
        if(el.value.length==0){
          el_empty_value(id_);
        } else if (che == null) {
          valid = false;
          el.className = colorBorderChangerEfb(el.className, "border-danger");
          vd.innerHTML = efb_var.text.enterValidURL;
          if(vd.classList.contains('show')==false)vd.classList.add('show');
          if(typeof(sendback_state_handler_efb)=='function') sendback_state_handler_efb(id_,false,current_s_efb)
          delete_by_id(id_);
        } else {
          valid = true;
          value = el.value;
          vd.classList.remove('show');
           vd.innerHTML="";
          el.className = colorBorderChangerEfb(el.className, "border-success");
        }
        break;
      case "checkbox":
      case "radio":
        value = sanitize_text_efb(el.value);
        if (ob.type == "switch") value = el.checked == true ? efb_var.text.on : efb_var.text.off;
        vd =document.getElementById(`${ob.id_}_-message`)
        if (el.value.length > 1 || el.checked == true) {
          vd.classList.remove('show');
          vd.innerHTML="";
        } else {
          vd.innerHTML = efb_var.text.enterTheValueThisField;
          if(vd.classList.contains('show'))vd.classList.add('show');
        }
        if( el.checked == false && el.type =="checkbox") {
          const indx= sendBack_emsFormBuilder_pub.findIndex(x=>x!=null && x.hasOwnProperty('id_ob')==true && x.id_ob ==el.id);
          if(indx!=-1) {
            slice_sback(indx)
            if(ob.type=="payCheckbox") fun_total_pay_efb();
            if(valj_efb[0].hasOwnProperty('logic') && valj_efb[0].logic && typeof fun_statement_logic_efb !== 'undefined') fun_statement_logic_efb(el.id ,el.type);
            return ;
          }
         }
         const indx =valj_efb.findIndex(x=>x.id_ ==el.name);
         if(indx!=-1 && valj_efb[indx].type.includes('chl')!=false && el.checked == true){
            if(el.type=="checkbox"){
              const id = el.id +'_chl';
              document.getElementById(id).disabled=false;
            }
         }else if (indx!=-1 && valj_efb[indx].type.includes('chl')!=false && el.checked == false){
          const id = el.id +'_chl';
          document.getElementById(id).disabled=true;
          document.getElementById(id).value ="";
         }
         if(valj_efb[0].hasOwnProperty('logic') && valj_efb[0].logic && typeof fun_statement_logic_efb !== 'undefined') fun_statement_logic_efb(el.id ,el.type);
        break;
      case "select-one":
      case "select":
        value = sanitize_text_efb(el.value);
        vd =document.getElementById(`${ob.id_}_-message`)
        vd.classList.remove('show');
        vd.innerHTML="";
        el.className = colorBorderChangerEfb(el.className, "border-success");
        if (valj_efb[0].type == "payment" && el.classList.contains('payefb')) {
          let v = selected_option_id_efb(el);
          v = valueJson_ws.find(x => x.id_ == v && x.value == el.value);
          /* Reset rather than leave the previous plan behind - price_efb is
             shared, so a stale value gets spent on the next priced field. */
          price_efb = v && typeof v.price == "string" ? v.price : "";
        }
        if(valj_efb[0].hasOwnProperty('logic') && valj_efb[0].logic && typeof fun_statement_logic_efb !== 'undefined') fun_statement_logic_efb(el.dataset.vid , el.type);
        if(el.dataset.hasOwnProperty('type') && el.dataset.type=="conturyList"){
          let temp = valj_efb.findIndex(x => x.id_ === el.dataset.vid);
              fun_check_link_state_efb(efb_picked_efb(el).iso , temp,form_id)
        }else if(el.dataset.hasOwnProperty('type') && el.dataset.type=="stateProvince"){
             let temp = valj_efb.findIndex(x => x.id_ === el.dataset.vid);
              iso_con = efb_picked_efb(el).isoc
              iso_state = efb_picked_efb(el).iso
        }
        break;
      case "range":
          value = sanitize_text_efb(el.value);
          vd = document.getElementById(`${ob.id_}_-message`);
          vd.classList.remove('show');
          vd.innerHTML="";
        break;
      case "email":
        if(el.value.length==0){ el_empty_value(id_); return;}
        state = valid_email_emsFormBuilder(el);
        value = state == true ? sanitize_text_efb(el.value) : '';
        break;
      case "tel":
        if(el.value.length==0){ el_empty_value(id_);}
        state = valid_phone_emsFormBuilder(el);
        value = state == true ? sanitize_text_efb(el.value) : '';
        break;
      case "password":
        state = valid_password_emsFormBuilder(el);
        value = state == true ? sanitize_text_efb(el.value) : '0';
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
        valid_file_emsFormBuilder(id_,'msg','',0);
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
          if(!ob) {vd.classList.remove('show');
          vd.innerHTML="";}
        break;
    }
    const form_id = el.dataset.hasOwnProperty('formid') ? el.dataset.formid : 0;
    if(state==false && value.length > 0)  if(typeof(sendback_state_handler_efb)=='function') sendback_state_handler_efb(id_,false,current_s_efb);
    if (value != "" || value.length > 0) {
      const type = ob.type;
      const id_ob = ob.type != "paySelect" ? el.id : selected_option_id_efb(el);
      let o = [{ id_: id_, name: ob.name, id_ob: id_ob, amount: ob.amount, type: type, value: value, session: sessionPub_emsFormBuilder,form_id:  form_id }];
      if(typeof(sendback_state_handler_efb)=='function') sendback_state_handler_efb(id_,true,current_s_efb);
      if (el.classList.contains('payefb')) {
        let q = valueJson_ws.find(x => x.id_ === el.id);
        let p ;
        if(ob.type =='prcfld'){
          p= Object.assign(o[0], {price: el.value});
        }else{
          /* `price` was never declared in this scope, so this line threw the
             moment a paySelect reached it. Only a paySelect may spend
             price_efb; a select has no row of its own in valueJson_ws, so q
             is undefined there and other field types read their own row. */
          /* typeof-guarded: price_efb is declared in the public core-efb.js,
             which the admin builder does not load, so on that side it only
             exists once something has assigned it. */
          p = { price: ob.type == "paySelect" && typeof price_efb == "string" && price_efb.length > 0 ? price_efb : (q ? q.price : 0) };
        }
        Object.assign(o[0], p)

        fun_sendBack_emsFormBuilder(o[0]);
        fun_total_pay_efb(form_id)
      }else if(type.includes('chl')){
        const ch = el.id.includes('_chl')
        const qty = ch  ? document.getElementById(el.id).value :'';
        if(ch==false){
          Object.assign(o[0], {qty:qty});
        }else{
          el.classList.remove('bg-danger');
          ob.qty=fun_text_forbiden_convert_efb(qty);
          o[0]="";
        }

        fun_sendBack_emsFormBuilder(o[0]);
      }else if (o[0].type=="email"){

        fun_sendBack_emsFormBuilder(o[0]);
      }else {

        fun_sendBack_emsFormBuilder(o[0]);
      }
    }
}
offset_view_efb=()=>{
  let r = 800;
  if(document.getElementById('body_efb')){
    r= document.getElementById('body_efb').offsetWidth;
  }else if(document.getElementById('settingModalEfb-body') && document.getElementById('settingModalEfb-body').offsetWidth>0){
    r= document.getElementById('settingModalEfb-body').offsetWidth;
  }else if (document.getElementById('body_emsFormBuilder')){
    r= document.getElementById('body_emsFormBuilder').offsetWidth;
  }
  return Number(r);
}
get_row_sendback_by_id_efb=(id_)=>{
 return sendBack_emsFormBuilder_pub.findIndex(x => x!=null && x.hasOwnProperty('id_') && x.id_ == id_)
}
/* QA r21 P1 (decision 22; twin of Payments\Money::isolate_sign() and of the payment summary's isolate()): on a
   right-to-left page the currency sign is isolated (U+2068 … U+2069), so it keeps its order and its side of the
   number ("US$", "۲۵۰٬۰۰۰ ریال"). The older pay boxes' total read "$US" beside choices that read "US$". */
function efb_isolate_sign_efb(txt, cur, loc) {
  loc = String(loc || '').replace(/_/g, '-');
  if (!txt || !cur || !/^(ar|arq|ary|arz|azb|ckb|dv|fa|haz|he|ku|ps|sd|ug|ur|yi)(-|$)/i.test(loc) || txt.indexOf('\u2068') !== -1) return txt;
  let sign = '';
  try { new Intl.NumberFormat(loc, { style: 'currency', currency: cur }).formatToParts(0).forEach((p) => { if (p.type === 'currency') sign = p.value; }); } catch (e) { /* no Intl: as it is */ }
  return sign && txt.indexOf(sign) !== -1 ? txt.replace(sign, '\u2068' + sign + '\u2069') : txt;
}
function fun_total_pay_efb(form_id) {
  let total = 0;
  if(valj_efb==undefined || valj_efb==null || valj_efb.length==0){
    if(Number(form_id)!=Number(form_ID_emsFormBuilder)) valj_efb = get_structure_by_form_id_efb(form_id);
    return 0;
  }
  updateTotal_efb = (i ,form_id) => {
     if(Number(form_id)!=Number(form_ID_emsFormBuilder)) valj_efb = get_structure_by_form_id_efb(form_id);
    for (const l of document.querySelectorAll(".totalpayEfb")) {
      // QA3-014: the payment summary's formatter (efbPayCoreEfb.format with its locale and the gateway's minor unit).
      const pc = typeof efbPayCoreEfb !== 'undefined' ? efbPayCoreEfb : null, pv = (typeof efb_pay_vars !== 'undefined' && efb_pay_vars) || {}, cur = valj_efb[0].currency, ex = ((pv.gateways || {})[valj_efb[0].getway] || {}).exponents, mi = pc ? pc.fromDecimal(Number(i), cur, ex) : null;
      // QA r12 V4: with no payment core on the page (the older Persia Pay field), the total's digits are the choices'
      // digits (Arabic-Indic in Arabic, Persian in Persian; ICU gives a plain "ar" Latin digits).
      // QA r20 U2: and the rial's Arabic name, as the choices and Money::format() ("١٢٥٬٠٠٠ ريال إيراني", not "ر.إ.").
      // QA r21 P1: and the currency sign isolated right to left, as the choices (Money::isolate_sign()): "US$", not "$US".
      l.innerHTML = efb_isolate_sign_efb(mi != null ? pc.format(mi, cur, pv.locale || (typeof efb_var !== 'undefined' && efb_var.wp_lan) || lan_name_emsFormBuilder, '', ex, (pv.text || ((typeof efb_var !== 'undefined' && efb_var.pay) || {}).text || {}).toman) : Number(i).toLocaleString(lan_name_emsFormBuilder, Object.assign({ style: 'currency', currency: cur }, /^(ar|ary|arq|arz)(-|_|$)/i.test(lan_name_emsFormBuilder) ? { numberingSystem: 'arab' } : (/^(fa|ckb|ps|ur)(-|_|$)/i.test(lan_name_emsFormBuilder) ? { numberingSystem: 'arabext' } : {}), String(cur).toUpperCase() === 'IRR' && /^ar(-|_|$)/i.test(lan_name_emsFormBuilder) ? { currencyDisplay: 'name' } : {})), cur, (mi != null && (pv.locale || (typeof efb_var !== 'undefined' && efb_var.wp_lan))) || lan_name_emsFormBuilder);
      if(l.classList.contains('paypal')){
        const paypal_btn = document.querySelectorAll(`.paypalEfb[data-formid="${form_id}"]`);
        if (paypal_btn.length) {
          Number(i) > 0 ? paypal_btn.forEach(p => p.classList.remove('disabled')) : paypal_btn.forEach(p => p.classList.add('disabled'));
        }
      }
    }
  }
  for (let r of sendBack_emsFormBuilder_pub) {
    // B7: a price field whose value a logic rule wrote (calculate) has no `price` key; its value is the price.
    if (r.type === 'prcfld' && !r.hasOwnProperty('price') && r.value !== '' && !isNaN(parseFloat(r.value))) { total += Math.abs(parseFloat(r.value)); continue; }
    if (r.hasOwnProperty('price') ) total += Math.abs(parseFloat(r.price));
  }
  // QA r13 V5: the total is shown at once (the pay box said 0 for 0.8 s after a choice while Pay was already on); it
  // is written again after the pause, as before, for a box an add-on draws later.
  try { updateTotal_efb(total, form_id); } catch (e) { /* the delayed call below still runs */ }
  // QA r14 V3: one pending write per form: a newer choice cancels the older one's, which would put that choice's
  // total back on screen (choose A, then B within 0.8 s: B, then A again, then B).
  const timers = fun_total_pay_efb.timers || (fun_total_pay_efb.timers = {});
  clearTimeout(timers[form_id]);
  timers[form_id] = setTimeout(() => { delete timers[form_id]; updateTotal_efb(total,form_id); }, 800);
  if (typeof efb_order_free_ui_efb === 'function') efb_order_free_ui_efb(form_id); // nothing to pay: the form's own Submit
  if(valj_efb[0].getway=="persiaPay" && typeof fun_total_pay_persiaPay_efn=="function"){ fun_total_pay_persiaPay_efn(total)}
  else if(valj_efb[0].getway=="persiaPay"){
  }else if(valj_efb[0].getway=="paypal" && typeof fun_total_pay_paypal_efn=="function"){ fun_total_pay_paypal_efn(total)}
}
fun_currency_no_convert_efb = (currency, number) => {
  return new Intl.NumberFormat('us', { style: 'currency', currency: currency }).format(number)
}
fun_disabled_all_pay_efb = () => {
  let type = '';
  /* Locking the priced fields is a courtesy after the money has already moved,
     so a node that is not on the page is skipped rather than thrown on. Any of
     these lookups can legitimately miss: a step that has not been shown yet, a
     field conditional logic removed, or - for select-type parents - options
     that render as <option data-id="..."> with no id of their own. The caller
     still has the payment id and the sendBack row to write after this returns,
     and a throw here lost both. */
  const lock_pay_el_efb = (ov) => {
    if (!ov) return;
    ov.classList.remove('payefb');
    ov.classList.add('disabled');
    ov.disabled = true;
  };
  const cardSection = document.getElementById('stripeCardSectionEfb');
  if (valj_efb[0].getway != "persiaPay" && cardSection) cardSection.classList.add('d-none');
  for (let o of valj_efb) {
    if (o.hasOwnProperty('price') == true || (o.hasOwnProperty('type') && o.type == 'prcfld')) {
      if (o.hasOwnProperty('parent')) {
        const p = valj_efb.findIndex(x => x.id_ == o.parent);
        if (p == -1) continue;
        if (valj_efb[p].hasOwnProperty('type') == false) continue;
        type = valj_efb[p].type.toLowerCase();
        if (type.includes('pay') == false) continue;
        lock_pay_el_efb(document.querySelector(`[data-vid="${o.parent}"]`));
        /* Compared in lower case, because `type` was lowercased just above:
           against the camelCase literals these two tests were always true, so
           every select-type parent fell into the per-option loop that only
           radio and checkbox groups need. Disabling the <select> already
           covers the options inside it. */
        if (type != "multiselect" && type != "paymultiselect" && type != "payselect") {
          const ob = valj_efb.filter(obj => {
            return obj.parent === o.parent
          })
          for (let c of ob) {
            lock_pay_el_efb(document.getElementById(c.id_));
          }
        }
      } else {
        lock_pay_el_efb(document.querySelector(`[data-vid="${o.id_}"]`));
      }
    }
  }
}
add_ui_totalprice_efb = (rndm ,iVJ) => {
  return  `
  <!-- total Price -->
    <label class="efb totalpayEfb  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].classes.replace(`,`, ` `)}  mt-1"   data-id="${rndm}-el" id="${rndm}_">
     ${Number(0).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: valj_efb[0].currency })}
    </label>
  <!-- end total Price -->
  `
}

fun_get_links_from_string_Efb=(str , handler)=>{
  if(handler==false){
    let regex = /\[([^\]]+)\]\(([^)]+)\)/g;
    let match;
    let r =[]
    let state=false;
    while ((match = regex.exec(str)) !== null) {
      state=true
        let anchorText = match[1];
        let url = match[2];
        r.push({text:anchorText,url:url})
    }
    return [state,r]
  }else{

    str= str.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function(_, anchorText, url) {
          state=true;
        // The twin of the public renderer: a link never runs a script and stays inside its attribute.
        if (/^(?:javascript|vbscript|data):/i.test(url.replace(/[\x00-\x20]+/g, ''))) url = '#';
        return `<a href="${url.replace(/"/g, '&quot;')}" target="_blank">${anchorText}</a>`;
    });

    return str;
  }

}

/* efbOrderOf:start */
/* Sort position of one row of valj_efb.
   The numbering rule (kept since 3.x, and what AutoPilot writes):
   - fields and steps are numbered one after another in form order (`amount`);
   - an option row (type 'option') or a matrix row (type 'r_matrix') carries the
     `amount` of its parent field, so it never takes a slot of its own.
   The builder writes numbers, but a saved form comes back with every amount and
   step as a string ("10"), and "10" > "9" is false as text. Every comparison of
   two positions goes through this helper, and efbNormalizeOrderEfb() turns the
   strings back into numbers when a form is loaded (builder and public page). */
function efbOrderOf(item) {
  if (!item || typeof item !== 'object') return 0;
  const n = Number(item.amount);
  return Number.isFinite(n) ? n : 0;
}
function efbNormalizeOrderEfb(rows) {
  if (!Array.isArray(rows)) return rows;
  for (const row of rows) {
    if (!row || typeof row !== 'object') continue;
    for (const key of ['amount', 'step']) {
      const v = row[key];
      if (typeof v === 'string' && v.trim() !== '' && Number.isFinite(Number(v))) row[key] = Number(v);
    }
  }
  return rows;
}
/* efbOrderOf:end */

/* efbHealSteps:start */
/* Step rows count up in their order, a field has the number of the step it stands in, row 0 "steps" is their number.
   A step in the middle that was deleted left a gap (the page showed an empty step and Send did nothing). Ids stay, rules
   name them; only a step id used twice gets a new one. Twin of \Emsfb\Form_Heal::steps(). */
function efbFreeStepIdEfb(rows, number) {
  let max = 0, used = false;
  (rows || []).forEach((r, i) => {
    if (i < 1 || !r) return;
    if (String(r.id_) === String(number)) used = true;
    if (r.type === 'step' && /^\d+$/.test(String(r.id_))) max = Math.max(max, Number(r.id_));
  });
  return String(used ? max + 1 : number);
}
function efbHealStepsEfb(rows) {
  if (!Array.isArray(rows) || !rows[0]) return rows;
  const steps = rows.filter((r, i) => i > 0 && r && r.type === 'step');
  if (!steps.length) return rows;
  let max = steps.reduce((m, r) => (/^\d+$/.test(String(r.id_)) ? Math.max(m, Number(r.id_)) : m), 0);
  let at = 0;
  const ids = {}, of = {};
  const child = (r) => r.type === 'option' || r.type === 'r_matrix';
  const set = (r, n) => { if (r.step === undefined || r.step === null || r.step === '' || Number(r.step) !== n) r.step = n; };
  rows.forEach((r, i) => {
    if (i < 1 || !r || typeof r !== 'object' || child(r)) return;
    if (r.type === 'step') {
      at += 1;
      if (ids['s' + r.id_]) { max += 1; r.id_ = r.dataId = r.id = String(max); }
      ids['s' + r.id_] = 1;
    }
    set(r, Math.max(1, at));
    of['f' + r.id_] = Math.max(1, at);
  });
  rows.forEach((r, i) => { if (i > 0 && r && child(r) && of['f' + r.parent]) set(r, of['f' + r.parent]); });
  if (Number(rows[0].steps) !== steps.length) rows[0].steps = steps.length;
  return rows;
}
/* efbHealSteps:end */

/* efbHealValues:start */
/** A Gregorian day as a person writes it: 2027-01-15, 2027/1/15, 15.01.2027, also with local digits, as YYYY-MM-DD; null: not a
 *  day (01/02/2027 can be two days). Twin of \Emsfb\Form_Heal::day(). */
function efb_read_day_efb(v) {
  const s = String(v == null ? '' : v).replace(/[\u06F0-\u06F9\u0660-\u0669]/g, (d) => String(d.charCodeAt(0) & 15)).replace(/[\s\u061C\u200B-\u200F\u202A-\u202E\u2066-\u2069]/g, '');
  const a = s.match(/^(\d{4})([-\/.])(\d{1,2})\2(\d{1,2})$/), b = a ? null : s.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/);
  if (!a && !b) return null;
  const y = Number(a ? a[1] : b[3]), m = Number(a ? a[3] : b[2]), d = Number(a ? a[4] : b[1]), t = new Date(Date.UTC(y, m - 1, d));
  return y >= 1700 && t.getUTCMonth() === m - 1 && t.getUTCDate() === d ? t.toISOString().slice(0, 10) : null;
}
/** What older versions stored without a check: a place without a name (it has the other name), the number of places of a map
 *  ("1.5", empty), a date limit nobody could read. Twin of \Emsfb\Form_Heal::values_patch(); two limits that cross are only told. */
function efbHealValuesEfb(rows) {
  const head = Array.isArray(rows) ? rows[0] : null;
  if (head && typeof head === 'object' && 'formName' in head && String(head.formName == null ? '' : head.formName).trim() === '') head.formName = (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.form) || 'Form';
  (Array.isArray(rows) ? rows : []).forEach((r, i) => {
    if (i < 1 || !r || typeof r !== 'object') return;
    if (r.type === 'option' && ('n' in r || 'l' in r) && String(r.value == null ? '' : r.value).trim() === '') {
      const name = [r.n, r.l].map((x) => (typeof x === 'object' ? '' : String(x == null ? '' : x).trim())).find((x) => x !== '');
      if (name) r.value = name;
    }
    if (r.type === 'maps' && 'mark' in r && !/^\d+$/.test(String(r.mark))) {
      const n = parseFloat(r.mark);
      r.mark = isFinite(n) ? Math.max(0, Math.floor(n)) : 1;
    }
    if (r.type === 'date') ['milen', 'mlen'].forEach((k) => { if (r[k] !== undefined && !/^(|-?[01]|null)$/.test(String(r[k]))) r[k] = efb_read_day_efb(r[k]) || ''; });
  });
  return rows;
}
/* efbHealValues:end */

/* efbBuilderDefaults:start */
/* The keys the builder draws a form with: on row 0 the button texts, icons and colours and the thank-you texts, on a
   step its classes, icon, sizes, colours and description. The builder writes them on every new form; a form made
   elsewhere (an import, a form package, an assistant, an old copy) can come without them, and then the canvas is not
   drawn (add_buttons_zone_efb() reads the length of row 0's icons, a step heading its classes) and no settings panel
   opens (show_setting_window_efb() reads row 0's thank-you texts). efbFillBuilderDefaultsEfb(rows, row0, step) gives
   row 0 and every step row each of these keys they lack (absent or null) the value of row0 / step, which
   editFormEfb() takes from a new form (efb_new_form_row0_efb(), efb_new_step_row_efb()). Only the builder's copy
   changes: the stored form gets the keys when the owner saves. A key that is there is kept; settings (tracking code,
   e-mails, CAPTCHA, ...), ids, order and names are never filled. */
const EFB_ROW0_BUILDER_KEYS_EFB = ['button_single_text', 'button_color', 'icon', 'button_Next_text', 'button_Previous_text', 'button_Next_icon', 'button_Previous_icon', 'button_state', 'label_text_color', 'el_text_color', 'message_text_color', 'icon_color', 'el_height', 'btns_align', 'thank_you_message'];
const EFB_STEP_BUILDER_KEYS_EFB = ['classes', 'icon', 'message', 'label_text_size', 'el_text_size', 'label_text_color', 'el_text_color', 'message_text_color', 'icon_color'];
function efbFillBuilderDefaultsEfb(rows, row0, step) {
  if (!Array.isArray(rows) || !rows[0] || typeof rows[0] !== 'object') return rows;
  const fill = (row, keys, def) => {
    if (!def || typeof def !== 'object') return;
    for (const k of keys) {
      if ((row[k] === undefined || row[k] === null) && def[k] !== undefined) row[k] = def[k];
    }
  };
  fill(rows[0], EFB_ROW0_BUILDER_KEYS_EFB, row0);
  for (let i = 1; i < rows.length; i++) {
    if (rows[i] && typeof rows[i] === 'object' && rows[i].type === 'step') fill(rows[i], EFB_STEP_BUILDER_KEYS_EFB, step);
  }
  return rows;
}
/* efbBuilderDefaults:end */

/* efbUrlCodec:start */
/* A URL stored in the form JSON (rePage, imgRadio src) writes "/" as @efb@:
   "https://example.com/thanks" is stored as "https:@efb@example.com@efb@thanks".
   These two are the only encoder and decoder; the server twin is
   Emsfb\_Public::string_to_url(). The decoder handles the scheme first, so the
   "//" after it comes back as two slashes (a single replace of @efb@ by "/"
   showed "https:/example.com", and re-saving that failed the URL check). It
   also reads a URL that was stored plain, and repairs "https:/host" left by
   that old display. */
function efb_url_to_storage_efb(url) {
  if (typeof url !== 'string' || url === '') return '';
  return url.replace(/(http:\/\/)+/g, 'http:@efb@')
    .replace(/(https:\/\/)+/g, 'https:@efb@')
    .replace(/([/])+/g, '@efb@');
}
function efb_url_from_storage_efb(stored) {
  if (typeof stored !== 'string' || stored === '') return '';
  return stored.replace(/(http:@efb@)+/g, 'http://')
    .replace(/(https:@efb@)+/g, 'https://')
    .replace(/(@efb@)+/g, '/')
    .replace(/^(https?):\/(?!\/)/i, '$1://');
}
/* efbUrlCodec:end */

async function fun_valj_efb_run(form_id){
  form_id = isNaN(form_id) ? form_id : parseInt(form_id);
  form_ID_emsFormBuilder = form_id;
  const r = valj_efb_new.find(x=>x.id ==form_id);
  valj_efb = r.form_structer;
  return  valj_efb ;
}

function maps_os_pro_efb(previewSate, pos, rndm, iVJ){
    return `
    <!--maps-->
    <div class="efb  ${previewSate == true ? pos[3] : 'col-md-12'} col-sm-12 maps-os" id='${rndm}-f'>

      </div>
      <!--maps end-->
    `;
}

fun_imgRadio_efb=(id ,link,row ,state=true)=>{
  const u = (url)=>{
    url = url.replace(/(http:@efb@)+/g, 'http://');
    url = url.replace(/(https:@efb@)+/g, 'https://');
    url = url.replace(/(@efb@)+/g, '/');
    return url;
   }

   let value = row.hasOwnProperty('value')  ? row.value : efb_var.text.newOption ?? '';

  let sub_value = row.hasOwnProperty('sub_value') ? row.sub_value : efb_var.text.sampleDescription ?? '';
     if(state==false){
    value = efb_var.text.newOption ;
    sub_value = efb_var.text.sampleDescription ;
   }
  link = link.includes('http')==false || link.length <5 ?  u(efb_var.images.head) : u(row.src);
  link = u(link);
  return `
    <label class="efb  " id="${efb_esc_efb(id)}_lab" for="${efb_esc_efb(id)}">
    <div class="efb card col-md-3 mx-0 my-1 w-100" style="">
    <img src="${efb_esc_efb(link)}" alt="${efb_esc_efb(value)}" style="width: 100%"  id="${efb_esc_efb(id)}_img">
    <div class="efb card-body">
        <h5 class="efb card-title text-dark" id="${efb_esc_efb(id)}_value">${efb_esc_efb(value)}</h5>
        <p class="efb card-text" id="${efb_esc_efb(id)}_value_sub">${efb_esc_efb(sub_value)}</p>
    </div>
    </div>
    </label>`;
}

/* The steps process and progress bar runtime moved to its own pair of files:
   includes/admin/assets/js/steps-progress-runtime-efb.js (the part a rendered
   form needs, which the front end inlines only when the form uses one of the
   new styles) and steps-progress-builder-efb.js (the markup builders, which
   only wp-admin needs). Both are enqueued whole in wp-admin. */
