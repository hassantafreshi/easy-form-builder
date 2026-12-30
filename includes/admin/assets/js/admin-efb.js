
let state_check_ws_p = 1;
let valueJson_ws_p = [];
let exportJson_ws = [];
let pro_ws_efb = false;
let form_ID_emsFormBuilder = 0;
let form_type_emsFormBuilder = 'form';
const efb_version = 4.1;
let wpbakery_emsFormBuilder =false;
let heartbeat_efb_active =false;
let _efb_autosave_in_progress = false;
/* One auto-save draft, one offer to restore it - see restore_auto_save_efb(). */
let _efb_restore_prompt_pending_efb = false;
let state_page_efb='';
let efb_builder_last_email_warning_signature = '';
var _efb_nonce_ = (typeof efb_var !== 'undefined' && efb_var.nonce) ? efb_var.nonce : '';

if (typeof pro_efb === 'undefined') { var pro_efb = (typeof efb_var !== 'undefined' && (efb_var.pro == "1" || efb_var.pro == 1)) ? true : false; }

if (sessionStorage.getItem("valueJson_ws_p")) sessionStorage.removeItem('valueJson_ws_p');
if(sessionStorage.getItem("formId_efb")) sessionStorage.removeItem('formId_efb');

function efb_builder_value_is_true(value) {
  return value === true || value === 1 || value === '1' || value === 'true';
}

function efb_builder_form_has_email_field() {
  return Array.isArray(valj_efb) && valj_efb.some((field) => field && field.type === 'email');
}

function efb_builder_email_setting_smtp_disabled() {
  const toggle = document.getElementById('hostSupportSmtp_emsFormBuilder');
  if (toggle) {
    return !toggle.classList.contains('active');
  }

  const setting = (typeof valueJson_ws_setting !== 'undefined' && valueJson_ws_setting && typeof valueJson_ws_setting === 'object' && Object.prototype.hasOwnProperty.call(valueJson_ws_setting, 'smtp'))
    ? valueJson_ws_setting
    : ((typeof efb_var !== 'undefined' && efb_var.setting)
      ? efb_var.setting
      : (typeof setting_emsFormBuilder !== 'undefined' ? setting_emsFormBuilder : null));
  return !setting || !efb_builder_value_is_true(setting.smtp);
}

function efb_builder_latest_email_spam_score() {
  const health = (typeof efb_var !== 'undefined' && efb_var.emailHealth) ? efb_var.emailHealth : {};
  const score = health && health.score !== null && health.score !== undefined ? Number(health.score) : NaN;
  return Number.isFinite(score) ? score : null;
}

function efb_builder_email_warning_signature(kind) {
  return [
    kind,
    form_ID_emsFormBuilder || 0,
    efb_builder_latest_email_spam_score(),
    efb_builder_form_has_email_field() ? 'email' : 'plain'
  ].join('|');
}

/* One-click route to the switch that actually enables notification emails.
   Relative on purpose: the builder already runs under /wp-admin/. */
function efb_builder_email_settings_url() {
  return 'admin.php?page=Emsfb&state=setting&tab=email';
}

function efb_builder_email_settings_button() {
  const label = efb_var.text.emailSendingOffCta || 'Enable email sending';
  return `<br><a class="efb btn btn-sm btn-warning fw-semibold mt-2 text-dark" href="${efb_builder_email_settings_url()}"><i class="efb bi-toggle-on mx-1"></i>${label}</a>`;
}

/* Two different problems, two different messages:
   - the switch is off  -> NO notification email goes out at all. This is the
     default on a fresh install, so the admin gets a direct "turn it on" route.
   - the switch is on but the last spam score is poor -> emails are sent but may
     be filtered, which stays a delivery-quality warning. */
function efb_builder_maybe_warn_email_delivery() {
  const score = efb_builder_latest_email_spam_score();
  const health = (typeof efb_var !== 'undefined' && efb_var.emailHealth) ? efb_var.emailHealth : {};
  const threshold = health && Number(health.threshold) ? Number(health.threshold) : 75;

  let kind = '';
  if (efb_builder_email_setting_smtp_disabled()) {
    kind = 'off';
  } else if (efb_builder_form_has_email_field() && score !== null && score < threshold) {
    kind = 'score';
  } else {
    return;
  }

  // A form with an email field on a site nobody checked: ask, with the two
  // answers, unless the owner said "not now" this week. While the first-run
  // guide is asking on top of the page nothing is shown and nothing is
  // remembered, so the question still comes once the guide is gone.
  const ask = kind === 'off' && efb_builder_form_has_email_field()
    && efb_builder_delivery_needs_question() && !efb_builder_prompt_snoozed();
  // Closed by the owner on this page: not again.
  if (efb_builder_email_closed_kinds[ask ? 'question' : kind]) return;
  // Closed earlier this week (the question or the "off" toast): the plain
  // "off" toast does not stand in for the snoozed question.
  if (kind === 'off' && !ask && efb_builder_prompt_snoozed()) return;
  if (ask && document.getElementById('efb-setup-overlay')) return;
  // A check is running on this page: it will answer; no question meanwhile.
  const running = typeof efb_onboarding_email_test_state_efb !== 'undefined' && efb_onboarding_email_test_state_efb && efb_onboarding_email_test_state_efb.type === 'checking';
  if (ask && running) return;
  // The score warning says delivery "has not been verified": not after a
  // check on this page, whose card has just said what it found.
  if (kind === 'score' && efb_var.emailDelivery && efb_var.emailDelivery.fresh) return;

  // The question and the plain "notifications are off" toast are different
  // messages: one may follow the other on the same form (an email field is
  // dragged in after the form was loaded without one).
  const signature = efb_builder_email_warning_signature(ask ? 'ask' : kind);
  if (efb_builder_last_email_warning_signature === signature) {
    return;
  }
  efb_builder_last_email_warning_signature = signature;

  if (kind === 'off') {
    if (ask) {
      efb_builder_email_delivery_toast();
      return;
    }
    const offTitle = efb_var.text.emailSendingOffTitle || 'Notification emails are turned off';
    const offDesc = efb_var.text.emailSendingOffDesc || 'Easy Form Builder will not send any email - neither to you nor to the person who submits this form - until "This site can send emails" is enabled in Email Settings.';
    alert_message_efb(offTitle, offDesc + efb_builder_email_settings_button(), 30, 'warning');
    efb_builder_email_tag_last_toast('off');
    return;
  }

  const title = efb_var.text.emailNotificationRiskTitle || 'Email notifications may not be delivered';
  const template = efb_var.text.emailNotificationRiskDesc || 'This form\'s email notification feature is enabled, but email delivery has not been verified and the latest spam score is %s/100. The form was saved, but admin notification emails may not reach you until SMTP/email delivery is fixed.';
  const helpText = efb_var.text.clcdetls || efb_var.text.smtpSetupGuideBtn || efb_var.text.clickHere || 'Click here for more details';
  const helpLink = `<br><a class="efb alert-link text-dark fw-semibold pointer-efb" onclick="Link_emsFormBuilder('EmailSpam')">${helpText}</a>`;
  // This shows when the builder opens or an email field is added, not only
  // after a save, so the old text's "The form was saved" was often untrue.
  // The check result sentence says the same thing without that claim.
  const body = efb_var.text.emailResultMostSpam
    ? `${efb_var.text.emailResultMostSpam} (<b>${score}</b>/100)`
    : template.replace('%s', `<b>${score}</b>`);
  alert_message_efb(title, body + helpLink, 30, 'warning');
  efb_builder_email_tag_last_toast('score');
}

/* ---------------------------------------------------------------------- *
 * The builder's question about email delivery
 *
 * A fresh site sends nothing until the owner checks or confirms that the
 * host can send email. The moment a form gets an email field (a toast with
 * the two answers) and the moment the owner turns a field's notification on
 * (a dialog, because they just asked for an email), the question is put to
 * them instead of a dead-end "notifications are off" warning.
 *
 * What the owner has done so far comes from efb_var.emailDelivery
 * (Email_Monitor::get_delivery_state): unchecked, confirmed or tested.
 * ---------------------------------------------------------------------- */

function efb_builder_delivery_state() {
  return (typeof efb_var !== 'undefined' && efb_var.emailDelivery && typeof efb_var.emailDelivery === 'object')
    ? efb_var.emailDelivery
    : null;
}

/* The switch is off (never "unreadable", which is a different problem) and
   either nobody checked, or the owner's own check found nothing arrives. */
function efb_builder_delivery_needs_question() {
  if (typeof efb_var === 'undefined' || Number(efb_var.smtp) !== 0) return false;
  const d = efb_builder_delivery_state();
  if (!d || !d.state) return false;
  if (d.state === 'unchecked') return true;
  return d.state === 'tested' && d.outcome === 'undelivered';
}

/* A form built while sending was off was saved with its admin notification
   off (the templates copy the switch at creation). Once the owner turns
   sending on from inside the builder, the open form follows, so the address
   it already has receives the notifications the owner just asked for. */
function efb_builder_after_sending_switch(on) {
  if (!on) { efb_builder_email_forget_origin(); return; }
  // The save result still on screen says "notification emails are turned
  // off"; it is not true any more.
  if (typeof efb_modal_current_flow_efb === 'function' && efb_modal_current_flow_efb() === 'save') {
    const icon = document.querySelector('#settingModalEfb-body .efb-dlg__note .bi-envelope-slash');
    if (icon && icon.closest('.efb-dlg__note')) icon.closest('.efb-dlg__note').remove();
  }
  if (Array.isArray(valj_efb) && valj_efb[0] && typeof valj_efb[0].email === 'string' && valj_efb[0].email.length > 1) {
    valj_efb[0].sendEmail = true;
  }
  // Whether the owner confirmed or the check passed, the click that raised
  // the question is made again now, so they are not told to click twice.
  efb_builder_email_replay_origin();
}

function efb_builder_delivery_can_manage() {
  const d = efb_builder_delivery_state();
  return !!(d && d.can_manage);
}

/* "Not now" is remembered for a week, in this browser, so the toast does
   not come back on every reload of every form. The dialog on a notification
   switch is never snoozed: that click is the owner asking for an email. */
function efb_builder_prompt_snooze_key() {
  // Per install: two WordPress sites on one origin (a subdirectory multisite)
  // must not share the owner's "not now".
  const site = (typeof efb_var !== 'undefined' && efb_var.ajax_url) ? String(efb_var.ajax_url) : '';
  return 'efb_email_prompt_snooze:' + site;
}
function efb_builder_prompt_snoozed() {
  try { return Number(localStorage.getItem(efb_builder_prompt_snooze_key()) || 0) > Date.now(); } catch (e) { return false; }
}
function efb_builder_prompt_snooze() {
  try { localStorage.setItem(efb_builder_prompt_snooze_key(), String(Date.now() + 7 * 24 * 60 * 60 * 1000)); } catch (e) {}
}

function efb_builder_prompt_copy() {
  const t = (key, fallback) => (efb_var.text && efb_var.text[key]) || fallback;
  const d = efb_builder_delivery_state() || {};
  const failed = d.state === 'tested' && d.outcome === 'undelivered';
  const canManage = efb_builder_delivery_can_manage();
  let body;
  if (failed && !canManage) {
    // No instructions for someone who cannot act on them.
    body = t('emailPromptBodyFailedPlain', 'The last email check found that emails from this site do not reach the inbox.');
  } else if (failed) {
    body = d.checked_at_display
      ? t('emailPromptBodyFailed', 'Your last check on %s found that emails from this site do not reach the inbox. Fix it at your hosting company, then check again.').replace('%s', d.checked_at_display)
      : t('emailPromptBodyFailedNoDate', 'Your last check found that emails from this site do not reach the inbox. Fix it at your hosting company, then check again.');
  } else if (d.pending_since && canManage) {
    body = d.pending_since_display
      ? t('emailPromptBodyPending', 'A check started on %s did not finish. Look for the emailed report in your inbox, or run it again.').replace('%s', d.pending_since_display)
      : t('emailPromptBodyPendingNoDate', 'A check was started but did not finish. Look for the emailed report in your inbox, or run it again.');
  } else if (d.monitor_outcome === 'undelivered' && !canManage) {
    body = t('emailPromptBodyFailedPlain', 'The last email check found that emails from this site do not reach the inbox.');
  } else if (d.monitor_outcome === 'undelivered') {
    body = t('emailPromptBodyMonitorFailed', 'We noticed that emails from your site may not be arriving. Let us check before you rely on notifications.');
  } else {
    body = t('emailPromptBody', 'You will want an email when someone fills in this form. We have not checked yet that emails from your site arrive.');
  }
  return {
    failed: failed,
    title: t('emailPromptTitle', 'Can your site send email?'),
    body: body,
    check: failed ? t('emailPromptCheckAgain', 'Check again') : t('emailPromptCheck', 'Check for me'),
    checkNote: t('emailPromptCheckNote', 'Takes about a minute'),
    confirm: t('emailPromptConfirm', 'Yes, turn notifications on'),
    confirmNote: t('emailPromptConfirmNote', 'Use this if you already know your site sends email'),
    seeFix: t('emailSeeTheFix', 'See the fix'),
    fixedNote: t('emailPromptFixedNote', 'Already fixed it or know it works? Turn notifications on in Email Settings.'),
    notNow: t('emailPromptNotNow', 'Not now'),
    askAdmin: t('emailPromptAskAdmin', 'Only a site administrator can check email delivery or turn notifications on. Ask them before you rely on this form.'),
    settings: t('emailSendingOffCta', 'Enable email sending')
  };
}

/* The guide that fits a failed check, from the same list the wizard uses. */
function efb_builder_fix_url() {
  const d = efb_builder_delivery_state() || {};
  if (typeof efb_onboarding_help_url_efb === 'function') {
    return efb_onboarding_help_url_efb({}, d.outcome === 'undelivered' ? 'overview' : 'fix');
  }
  return (typeof link_url_emsFormBuilder === 'function') ? link_url_emsFormBuilder('EmailSpam') : '';
}

/* The toast: the question with its two answers, out of the way of the work. */
function efb_builder_email_delivery_toast() {
  const c = efb_builder_prompt_copy();
  let actions = '';
  if (!efb_builder_delivery_can_manage()) {
    actions = `<br>${c.askAdmin}`;
  } else if (c.failed) {
    const fix = efb_builder_fix_url();
    actions = `<br>` + (fix ? `<a class="efb btn btn-sm btn-dark fw-semibold mt-2 me-1" href="${fix}" target="_blank" rel="noopener noreferrer"><i class="efb bi-box-arrow-up-right mx-1"></i>${c.seeFix}</a>` : '')
      + `<button type="button" class="efb btn btn-sm btn-outline-dark fw-semibold mt-2" onclick="efb_builder_email_check_open()">${c.check}</button>`;
  } else {
    actions = `<br><button type="button" class="efb btn btn-sm btn-dark fw-semibold mt-2 me-1" onclick="efb_builder_email_check_open()"><i class="efb bi-send-check mx-1"></i>${c.check}</button>`
      + `<button type="button" class="efb btn btn-sm btn-outline-dark fw-semibold mt-2" onclick="efb_builder_email_confirm()">${c.confirm}</button>`;
  }
  alert_message_efb(c.title, c.body + actions, 30, 'warning');
  efb_builder_email_tag_last_toast('question');
}

/* Tagged, so the dialog that asks about email can take these toasts down:
   on a phone a toast sits over the dialog's own title otherwise. */
function efb_builder_email_tag_last_toast(kind) {
  const items = document.querySelectorAll('#alert_container_efb .alert_item_efb');
  if (items.length) items[items.length - 1].setAttribute('data-efb-email-toast', kind);
}

/* The toast's question is answered or superseded by a dialog: it goes. */
function efb_builder_email_toast_dismiss() {
  document.querySelectorAll('#alert_container_efb [data-efb-email-toast]').forEach((el) => el.remove());
}

let efb_builder_email_prompt_origin = null;

/* The dialog: the owner just turned a field's notification on, so the
   answer is needed before the switch can mean anything. */
function efb_builder_email_delivery_dialog(origin) {
  if (document.getElementById('efb-setup-overlay')) return false;
  const keepOrigin = () => {
    if (origin && !(origin.tagName === 'INPUT' && String(origin.value || '').trim() === '')) efb_builder_email_prompt_origin = origin;
  };
  // Another dialog holds the screen. A parked question would surface later,
  // after nobody asked; so it is not asked now. While the check or this same
  // question is on screen, the click that raised it is kept for the replay.
  if (typeof efb_modal_shell_busy_efb === 'function' && efb_modal_shell_busy_efb()) {
    const flow = typeof efb_modal_current_flow_efb === 'function' ? efb_modal_current_flow_efb() : '';
    if (flow === 'email-check' || flow === 'email-question') {
      keepOrigin();
      return true;
    }
    return false;
  }
  // A check is running on this page (its window was closed): that check is
  // the answer. "We have not checked yet" and "Yes" would both be wrong now.
  if (typeof efb_onboarding_email_test_state_efb !== 'undefined' && efb_onboarding_email_test_state_efb && efb_onboarding_email_test_state_efb.type === 'checking') {
    keepOrigin();
    efb_builder_email_check_open();
    return true;
  }
  efb_builder_email_toast_dismiss();
  efb_builder_email_prompt_origin = origin || null;
  const c = efb_builder_prompt_copy();
  const canManage = efb_builder_delivery_can_manage();
  const fix = c.failed ? efb_builder_fix_url() : '';
  let choices = '';
  if (!canManage) {
    choices = `<div class="efb-dlg__note efb-dlg__note--warn"><i class="bi bi-person-lock" aria-hidden="true"></i><span>${c.askAdmin}</span></div>`;
  } else if (c.failed) {
    choices = `<div class="efb-email-choices">`
      + (fix ? `<a class="efb-email-choice efb-email-choice--primary" href="${fix}" target="_blank" rel="noopener noreferrer"><span class="efb-email-choice__label"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>${c.seeFix}</span></a>` : '')
      + `<button type="button" class="efb-email-choice" onclick="efb_builder_email_check_open()"><span class="efb-email-choice__label"><i class="bi bi-send-check" aria-hidden="true"></i>${c.check}</span><span class="efb-email-choice__note">${c.checkNote}</span></button>`
      + `</div><p class="efb-email-choices__foot">${c.fixedNote} <a href="${efb_builder_email_settings_url()}">${c.settings}</a></p>`;
  } else {
    choices = `<div class="efb-email-choices">`
      + `<button type="button" class="efb-email-choice efb-email-choice--primary" onclick="efb_builder_email_check_open()"><span class="efb-email-choice__label"><i class="bi bi-send-check" aria-hidden="true"></i>${c.check}</span><span class="efb-email-choice__note">${c.checkNote}</span></button>`
      + `<button type="button" class="efb-email-choice" onclick="efb_builder_email_confirm()"><span class="efb-email-choice__label"><i class="bi bi-check2-circle" aria-hidden="true"></i>${c.confirm}</span><span class="efb-email-choice__note">${c.confirmNote}</span></button>`
      + `</div>`;
  }
  const body = `
    <div class="efb-dlg__centered">
      <div class="efb-dlg__badge"><i class="bi bi-envelope-check" aria-hidden="true"></i></div>
      <div class="efb-dlg__headline">${c.title}</div>
      <div class="efb-dlg__text">${c.body}</div>
    </div>
    ${choices}
    <style>.efb-email-choices{display:flex;flex-direction:column;gap:10px;margin:18px auto 0;max-width:420px}.efb-email-choice{display:flex;flex-direction:column;align-items:center;gap:3px;padding:12px 16px;border:1px solid #c7d2fe;border-radius:12px;background:#fff;color:#3730a3;font:inherit;text-decoration:none;cursor:pointer;transition:background .15s ease,transform .15s ease}.efb-email-choice:hover{background:#eef2ff;transform:translateY(-1px)}.efb-email-choice--primary{border:0;color:#fff;background:linear-gradient(135deg,#312e81,#5b21b6);box-shadow:0 9px 20px rgba(79,70,229,.26)}.efb-email-choice--primary:hover{background:linear-gradient(135deg,#312e81,#5b21b6);color:#fff}.efb-email-choice__label{display:inline-flex;align-items:center;gap:8px;font-weight:700;font-size:15px}.efb-email-choice__note{font-size:12px;opacity:.85}.efb-email-choices__foot{margin:14px 0 0;text-align:center;font-size:12.5px;color:#64748b}</style>`;
  const painted = show_modal_efb(body, c.title, 'bi-envelope-check', 'saveBox', {
    flow: 'email-question',
    onShown: () => {
      if (typeof efb_dlg_set_tone_efb === 'function') efb_dlg_set_tone_efb('efb-tone-warn');
      efb_builder_email_narrow_shell();
      const sections = document.getElementById('settingModalEfb-sections');
      if (!sections) return;
      const foot = document.createElement('div');
      // The id the shell's footer sweepers know, so "Not now" leaves with
      // this dialog instead of sitting under the next one.
      foot.id = 'save-result-foot-efb';
      foot.className = 'efb modal-footer efb-dlg__foot';
      foot.innerHTML = `<a role="button" class="efb-dlg-btn efb-dlg-btn--ghost" onclick="efb_builder_email_not_now()">${c.notNow}</a>`;
      sections.appendChild(foot);
    }
  });
  // show_modal_efb() paints; the shell is opened by the caller, as the save
  // flow does, so a dialog parked behind another never flashes open.
  if (painted) state_modal_show_efb(1);
  return painted;
}

/* The question and the check are short: the narrow shell, not the 70%-wide
   save box (which on a phone is 252px, left-aligned). Removed again by
   state_modal_show_efb(0). */
function efb_builder_email_narrow_shell() {
  const dialog = document.getElementById('settingModalEfb_');
  if (dialog && dialog.classList) dialog.classList.add('efb-save-narrow');
}

function efb_builder_email_not_now() {
  efb_builder_prompt_snooze();
  efb_builder_email_prompt_origin = null;
  if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0);
}

/* The owner's answer: the switch goes on, dated as theirs, and the page
   follows without a reload. */
let efb_builder_email_confirm_busy = false;
function efb_builder_email_confirm() {
  // A double click is one answer, not two posts and two toasts.
  if (efb_builder_email_confirm_busy) return;
  efb_builder_email_confirm_busy = true;
  const email = (efb_var.setting && efb_var.setting.emailSupporter) ? efb_var.setting.emailSupporter : '';
  jQuery.ajax({
    url: efb_var.ajax_url, type: 'POST', dataType: 'json',
    data: { action: 'efb_confirm_email_sending', nonce: efb_var.nonce, email: email }
  }).done((r) => {
    if (!r || !r.success) {
      alert_message_efb(efb_var.text.error || 'Error', (r && r.data && r.data.message) || efb_var.text.somethingWentWrongPleaseRefresh || 'Please try again.', 15, 'danger');
      return;
    }
    efb_builder_email_toast_dismiss();
    const before = efb_builder_delivery_state() || {};
    if (typeof efb_onboarding_mark_sending_efb === 'function') efb_onboarding_mark_sending_efb(true, '');
    const delivery = Object.assign({}, efb_var.emailDelivery || {}, r.data.delivery || {}, { state: 'confirmed', notifications: true });
    if (typeof efb_var_patch_efb === 'function') efb_var_patch_efb({ emailDelivery: delivery });
    const msg = before.monitor_outcome === 'undelivered'
      ? (efb_var.text.emailConfirmedMonitorToast || 'Notifications are on. An earlier automatic check found that emails from this site may not reach the inbox; if none arrive, run the check from Email Settings.')
      : (efb_var.text.emailConfirmedToast || 'Notifications are on. You can run the check any time from Email Settings.');
    // Only the question dialog is closed: answered from the toast while the
    // save result is on screen, that dialog stays where the owner left it.
    if (typeof state_modal_show_efb === 'function' && typeof efb_modal_current_flow_efb === 'function' && efb_modal_current_flow_efb() === 'email-question') state_modal_show_efb(0);
    alert_message_efb(efb_var.text.hostSupportSmtp || 'This site can send emails', msg, 12, 'success');
    // The replay itself happens in efb_builder_after_sending_switch(true),
    // which efb_onboarding_mark_sending_efb() has just called.
  }).fail(() => {
    alert_message_efb(efb_var.text.error || 'Error', efb_var.text.somethingWentWrongPleaseRefresh || 'Please try again.', 15, 'danger');
  }).always(() => {
    efb_builder_email_confirm_busy = false;
  });
}

/* The click that raised the question - a field's notification switch - is
   made again once the answer allows it, so the owner is not told to click
   twice. */
function efb_builder_email_replay_origin() {
  const origin = efb_builder_email_prompt_origin;
  efb_builder_email_prompt_origin = null;
  if (!origin || Number(efb_var.smtp) !== 1) return;
  // The side box may have been redrawn for another field since the question
  // was asked; a detached element has nothing to replay into.
  if (origin.isConnected === false) return;
  if (origin.tagName === 'INPUT' && String(origin.value || '').trim() === '') return;
  setTimeout(() => {
    try {
      if (origin.tagName === 'INPUT') {
        // The admin address: its change handler, with the typed value kept.
        origin.dispatchEvent(new Event('change', { bubbles: true }));
      } else if (typeof origin.click === 'function') {
        origin.click();
      }
    } catch (e) {}
  }, 50);
}

/* The question was closed without an answer that allows the click: the
   element is forgotten, so a later answer from the toast replays nothing
   stale. */
function efb_builder_email_forget_origin() {
  efb_builder_email_prompt_origin = null;
}

/* The same check the wizard runs, in the builder's modal: the card, the
   runner and the result are the wizard's own (val-efb.js), only the way
   out closes a modal instead of the overlay. */
function efb_builder_email_check_open() {
  if (document.getElementById('efb-setup-overlay')) return;
  if (typeof efb_onboarding_card_markup_efb !== 'function' || typeof efb_onboarding_start_email_test_efb !== 'function') {
    window.location.href = efb_builder_email_settings_url();
    return;
  }
  const shell = document.getElementById('settingModalEfb');
  const showing = !!(shell && shell.classList.contains('show'));
  // Already on screen (a double click on "Check for me"): one check, not two
  // spending the site's daily quota and writing into one card.
  if (showing && window._efb_modal_flow_efb === 'email-check') return;
  // Asked from inside the question dialog: that one closes first, and the
  // check takes the screen once the close has played out. The element that
  // raised the question survives the close so a passing check can replay it.
  if (showing && window._efb_modal_flow_efb === 'email-question') {
    const origin = efb_builder_email_prompt_origin;
    state_modal_show_efb(0);
    setTimeout(() => {
      if (efb_builder_email_prompt_origin === null) efb_builder_email_prompt_origin = origin;
      efb_builder_email_check_open();
    }, 420);
    return;
  }
  efb_builder_email_toast_dismiss();
  efb_onboarding_host_efb = 'builder';
  const email = (efb_var.setting && efb_var.setting.emailSupporter) ? efb_var.setting.emailSupporter : (efb_var.adminEmail || '');
  const body = efb_onboarding_card_markup_efb(email, { builder: true }) + '<style>' + efb_onboarding_card_css_efb() + '</style>';
  const title = (efb_var.text && efb_var.text.onboardingStepEmailCheck) || 'Email check';
  const painted = show_modal_efb(body, title, 'bi-envelope-check', 'saveBox', {
    flow: 'email-check',
    // Asked from the toast while another dialog (the save result) holds the
    // shell: this answers the toast, so that dialog is closed and the check
    // takes over, rather than popping up later when nobody asked.
    replace: true,
    onShown: () => {
      if (typeof efb_dlg_set_tone_efb === 'function') efb_dlg_set_tone_efb('');
      efb_builder_email_narrow_shell();
      efb_onboarding_bind_card_efb();
      // Decided now, not when asked: a parked card can paint after the run
      // it would attach to has ended.
      const s = efb_onboarding_email_test_state_efb;
      if (s && s.type === 'checking') {
        // A check from earlier on this page (the wizard's, or one whose modal
        // was closed) is still running: show it. A second one would spend the
        // site's free daily check and drop the first verdict.
        efb_onboarding_card_phase_efb('running');
        efb_onboarding_render_live_report_efb();
        const button = document.getElementById('efb-onboarding-test-email');
        if (button) { button.disabled = true; button.classList.add('is-loading'); }
        return;
      }
      if (s && s.test && s.test.test_hash && s.type && typeof efb_onboarding_summary_efb === 'function' && efb_onboarding_summary_efb(s).tryAgain) {
        // An earlier check ended without an answer: ask about that same test
        // again (what its Try again does), instead of starting a new one.
        efb_onboarding_render_live_report_efb();
        efb_onboarding_run_or_retry_efb();
        return;
      }
      efb_onboarding_email_test_state_efb = null;
      efb_onboarding_start_email_test_efb();
    }
  });
  if (painted) state_modal_show_efb(1);
}

/* After a save the result dialog is on screen and already carries the email
   note when sending is off; a toast on top of it said the same thing twice
   and covered the builder's buttons. The warning comes from its own moments
   (an email field added, the form opened) instead. */
function efb_builder_maybe_warn_email_delivery_after_save() {}

/* An email toast the owner closed stays closed for this page: the same
   warning never comes back on the next save or edit. Closing the question
   is "Not now" (a week). */
const efb_builder_email_closed_kinds = {};
function efb_builder_email_toast_closed(kind) {
  if (!kind) return;
  efb_builder_email_closed_kinds[kind] = true;
  // The question and the "notifications are off" toast are one subject: closing
  // either keeps both away for the week, instead of the other one taking its
  // place on the next email field or the next builder visit.
  if ((kind === 'question' || kind === 'off') && typeof efb_builder_prompt_snooze === 'function') efb_builder_prompt_snooze();
  if (kind === 'question') efb_builder_email_closed_kinds.off = true;
  if (kind === 'off') efb_builder_email_closed_kinds.question = true;
}

function deepFreeze_efb_admin(obj) {
  if (typeof obj !== "object" || obj === null) return obj;
  Object.keys(obj).forEach((key) => {
      if (typeof obj[key] === "object" && obj[key] !== null) {
          deepFreeze_efb_admin(obj[key]);
      }
  });
  return Object.freeze(obj);
}

/* QA3-007: the cards of the Add-ons page. The list comes from
   efb_var.addon_catalog (Emsfb\Addon_Catalog, every add-on this core knows, with its plan); this table only gives each
   card its words, icon and search tags. A payment gateway or a CAPTCHA add-on without its own words gets a sentence
   naming it. Codes without files (old flags such as AdnATC) are no add-on and get no card. v_required 0: the server
   checks the version when the add-on is installed. */
const efb_addon_card_ui_efb = {
  AdnSS: ['smsTAddon', 'smsDAddon', 'bi-chat-left-text', 'form sms notification integrate'],
  AdnSPF: ['stripeTAddon', 'stripeDAddon', 'bi-stripe', 'pay payment'],
  AdnPPF: ['persiaPayTAddon', 'persiaPayDAddon', 'bi-credit-card-2-front', 'pay payment persia form'],
  AdnPDP: ['datePTAddon', 'datePDAddon', 'bi-calendar', 'date form persia'],
  AdnADP: ['dateATAddon', 'dateADAddon', 'bi-calendar', 'date form arabic'],
  AdnOF: ['offlineTAddon', 'offlineDAddon', 'bi-chat-text', 'offline'],
  AdnATF: ['TAdnAtF', 'DAdnAtF', 'bi-database-add', 'data form'],
  AdnPAP: ['payPalTAddon', 'payPalDAddon', 'bi-paypal', 'form pay payment'],
  AdnTLG: ['tlgmAddon', 'tlgmDAddon', 'bi-telegram', 'form social notification integrate'],
  AdnGoS: ['TAdnGoS', 'DAdnGoS', 'bi-file-earmark-spreadsheet', 'form integration google sheet spreadsheet data export sync'],
  AdnSMF: ['condATAddon', 'condADAddon', 'bi-diagram-3', 'form logic conditional smart'],
  AdnHSH: ['TAdnHSH', 'DAdnHSH', 'bi-shield-check', 'form security spam protection rate limit'],
  AdnCLC: ['TAdnCLC', 'DAdnCLC', 'bi-calculator', 'number calculation formula price slider'],
  AdnTSG: ['TAdnTSG', 'DAdnTSG', 'bi-pen', 'signature typed font'],
  AdnADR: ['TAdnADR', 'DAdnADR', 'bi-geo-alt', 'address postal zip map location'],
  AdnBEF: ['TAdnBEF', 'DAdnBEF', 'bi-calendar-check', 'booking reservation capacity date'],
  AdnGEO: ['TAdnGEO', 'DAdnGEO', 'bi-globe', 'country ip geolocation hidden'],
  AdnDRW: ['TAdnDRW', 'DAdnDRW', 'bi-palette', 'drawing board sketch canvas pen paint image'],
  AdnFIB: ['TAdnFIB', 'DAdnFIB', 'bi-input-cursor-text', 'fill blanks cloze sentence quiz gap'],
  AdnACL: ['TAdnACL', 'DAdnACL', 'bi-person-lock', 'access list members password otp login google sheet webhook restrict'],
  AdnFAV: ['TAdnFAV', 'DAdnFAV', 'bi-star', 'my fields favorite favourite reuse saved fields group template'],
  AdnMOL: ['mollieTAddon', '', 'bi-credit-card', 'pay payment gateway mollie'],
  AdnPPG: ['payplugTAddon', '', 'bi-credit-card', 'pay payment gateway payplug'],
  AdnTAP: ['tapTAddon', '', 'bi-credit-card', 'pay payment gateway tap'],
  AdnOMS: ['omiseTAddon', '', 'bi-credit-card', 'pay payment gateway omise'],
  AdnPTB: ['paytabsTAddon', '', 'bi-credit-card', 'pay payment gateway paytabs'],
  AdnPMB: ['paymobTAddon', '', 'bi-credit-card', 'pay payment gateway paymob'],
  AdnXND: ['xenditTAddon', '', 'bi-credit-card', 'pay payment gateway xendit'],
};
function fun_get_addons_efb_admin() {
  const ev = (typeof efb_var !== 'undefined' && efb_var) || {};
  const cat = ev.addon_catalog || {};
  const t = ev.text || {};
  const out = [];
  let id = 1;
  for (const code of Object.keys(cat)) {
    const c = cat[code] || {};
    const ui = efb_addon_card_ui_efb[code];
    const kind = c.contract === 'payments' ? 'pay' : (c.contract === 'captcha_provider' ? 'captcha' : '');
    if (!ui && !kind) continue;
    const title = ui ? ui[0] : String(c.name || code);
    const named = t[title] || title;
    let desc = ui && ui[1] ? ui[1] : '';
    if (!desc) desc = String(kind === 'captcha' ? (t.addonCaptchaDescT || 'Protect your forms from spam with %s.') : (t.addonPayDescT || 'Take payments in your forms with %s.')).replace('%s', named);
    out.push({ id: id++, name: code, title: title, desc: desc, icon: ui ? ui[2] : (kind === 'captcha' ? 'bi-shield-lock' : 'bi-credit-card'),
      link: '', download: true, pro: Number(c.package) !== 0, state: true, tag: ui ? ui[3] : (kind === 'captcha' ? 'form security spam captcha' : 'pay payment gateway'),
      version: 1, v_required: 0, package: Number(c.package) });
  }
  return out;
}

/* The Add-ons page: its cards are drawn at once from Addon_Catalog (no script or list from another server). QA r19 U4:
   screen readers hear how many add-ons there are ("Add-ons: 34") in a live region outside the drawn content. */
function efb_addons_show_efb() {
  add_addons_emsFormBuilder();
  const live = document.getElementById('efb-addons-live');
  if (!live) return;
  const num = efb_admin_date_efb(String(document.querySelectorAll('#listFormCardsEFB .card-title').length)); // the page's digits, as the other counts of the admin screens
  const name = String((efb_var.text && efb_var.text.addons) || 'Add-ons').replace(/&amp;/g, '&');
  setTimeout(() => { live.textContent = name + ': ' + num; }, 120);
}

jQuery(function () {
  const bodyElement = document.getElementsByTagName('body')[0];
  if (bodyElement) {
    mobile_view_efb = bodyElement.classList.contains("mobile") ? 1 : 0;
  } else {
    mobile_view_efb = window.innerWidth < 768 ? 1 : 0;
  }

  _efb_nonce_ = efb_var.nonce;
  efb_var= deepFreeze_efb_admin(efb_var);
  state_check_ws_p = Number(efb_var.check);
  setting_emsFormBuilder=efb_var.setting;
  pro_ws_efb = (efb_var.pro == '1' || efb_var.pro == true) ? true : false;
  // F18: the else branch set it back to false on every page (pro_whitestudio is defined nowhere).
  if (typeof pro_whitestudio !== 'undefined') { pro_ws_efb = pro_whitestudio; }
  if (state_check_ws_p==1) {
    history.replaceState("templates",null,'?page=Emsfb_create');
    add_dasboard_emsFormBuilder();

  }else if(state_check_ws_p==2){
    efb_addons_show_efb();
  }


  setTimeout(() => {
    restore_auto_save_efb();
  }, 3000);

})

const wpfooter = document.getElementById('wpfooter');
if(wpfooter)wpfooter.style.display='none';

(function(){
  function efbCheckFooterScroll(){
    var el = document.getElementById('wpfooter');
    if(!el) return;
    var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
    var windowHeight = window.innerHeight;
    var docHeight = Math.max(
      document.body.scrollHeight, document.documentElement.scrollHeight,
      document.body.offsetHeight, document.documentElement.offsetHeight
    );

    if(docHeight <= windowHeight || (scrollTop + windowHeight >= docHeight - 60)){
      el.classList.add('efb-footer-visible');
    } else {
      el.classList.remove('efb-footer-visible');
    }
  }
  window.addEventListener('scroll', efbCheckFooterScroll, {passive:true});
  window.addEventListener('resize', efbCheckFooterScroll, {passive:true});
  if (document.body) {
    var _efbFooterObserver = new MutationObserver(function(){ efbCheckFooterScroll(); });
    _efbFooterObserver.observe(document.body, {childList:true, subtree:true});
  }
  efbCheckFooterScroll();
})();

function saveLocalStorage_emsFormBuilder() {

  sessionStorage.setItem('valueJson_ws_p', JSON.stringify(valueJson_ws_p));
  sessionStorage.setItem('valueJson_ws_p', JSON.stringify(valueJson_ws_p));
}

function alarm_emsFormBuilder(val) {
  return `<div class="efb alert alert-warning alert-dismissible fade show " role="alert" id="alarm_emsFormBuilder">
    <div class="efb emsFormBuilder"><i class="efb bi-exclamation-triangle-fill"></i></div>
    <strong>${efb_var.text.alert} </strong>${val}
  </div>`
}

donwload_event_icon_efb =(color)=>{
  return `<div class="efb m-0 p-0 ${color} d-flex justify-content-center"><svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" class="bi bi-cloud-arrow-down" viewBox="0 0 16 16" style="width: 60%;">
  <path fill-rule="evenodd" d="M7.646 10.854a.5.5 0 0 0 .708 0l2-2a.5.5 0 0 0-.708-.708L8.5 9.293V5.5a.5.5 0 0 0-1 0v3.793L6.354 8.146a.5.5 0 1 0-.708.708l2 2z"/>
  <path d="M4.406 3.342A5.53 5.53 0 0 1 8 2c2.69 0 4.923 2 5.166 4.579C14.758 6.804 16 8.137 16 9.773 16 11.569 14.502 13 12.687 13H3.781C1.708 13 0 11.366 0 9.318c0-1.763 1.266-3.223 2.942-3.593.143-.863.698-1.723 1.464-2.383zm.653.757c-.757.653-1.153 1.44-1.153 2.056v.448l-.445.049C2.064 6.805 1 7.952 1 9.318 1 10.785 2.23 12 3.781 12h8.906C13.98 12 15 10.988 15 9.773c0-1.216-1.02-2.228-2.313-2.228h-.5v-.5C12.188 4.825 10.328 3 8 3a4.53 4.53 0 0 0-2.941 1.1z">
    <animate attributeName="opacity" values="1;0;1" dur="2s" repeatCount="indefinite" />
  </path>
</svg>
</div>
`
}
/* HELP-01: the help page of an add-on (efb_var.addon_catalog[code].help) or of a builder topic (efb_var.help_topics),
   both from the add-on catalogue (Emsfb\Addon_Catalog::HELP) in this site's language. '' when it has no page: its Help
   is hidden and nothing opens (owner decision 8), never the documentation index. undefined: not a catalogue topic. */
function efb_help_url_efb(state) {
  const ev = (typeof efb_var !== 'undefined' && efb_var) || {};
  const c = ev.addon_catalog && Object.prototype.hasOwnProperty.call(ev.addon_catalog, state) ? ev.addon_catalog[state] : null;
  if (c && typeof c.help === 'string') return c.help;
  if (ev.help_topics && Object.prototype.hasOwnProperty.call(ev.help_topics, state) && typeof ev.help_topics[state] === 'string') return ev.help_topics[state];
  // An add-on code the page knows nothing about (a page cached before the catalogue had help) has no page either.
  if (/^Adn[A-Za-z]{2,5}$/.test(String(state || ''))) return '';
  return undefined;
}

// The guide URL for a help topic, without opening it. Code that only needs
// the address (a link in rendered markup) calls this; Link_emsFormBuilder()
// opens it and belongs in click handlers. '' = no page (see efb_help_url_efb).
function link_url_emsFormBuilder(state) {
  const help = efb_help_url_efb(state);
  if (help !== undefined) return help;
  const lan =lan_subdomain_wsteam_efb();
  let link = `https://${lan}whitestudio.team/document`
  const github = 'https://github.com/hassantafreshi/easy-form-builder/wiki/'
  if(efb_var.language != "fa_IR" ){
    switch (state) {
      case 'publishForm':
        link = "https://youtu.be/AnkhmZ5Cz9w";
        break;
      case 'createSampleForm':
      case 'tutorial':
        // (A payment form used to compare its type with "s/payment", never true, and its address had no "/".)
        link += "s/how-to-create-your-first-form-with-easy-form-builde";
        break;
      case 'stripe':
        link = `https://${lan}whitestudio.team/documents/how-to-setup-and-use-the-stripe-on-easy-form-builder`;
        break;
      case 'ws':
        link = `https://${lan}whitestudio.team/`;
        break;
      case 'price':
        link = `https://${lan}whitestudio.team/#pricing`;
        break;
      case 'efb':
        link = "https://wordpress.org/plugins/easy-form-builder/";
        break;
      case 'wiki':
        link = `https://${lan}whitestudio.team/documents/`;
        break;
      case 'EmailNoti':
        link += "s/How-to-Set-Up-Form-Notification-Emails-in-Easy-Form-Builder";
        break;
      case 'SMSNoti':
        link += "s/send-sms-after-wordpress-form-submission/";
        break;
      case 'redirectPage':
        link += "s/how-to-edit-a-redirect-pagethank-you-page-of-forms-on-easy-form-builder";
      break;
      case 'wpbakery':
        link += 's/wpbakery-easy-form-builder-v34/';
        break;
      case 'smsconfig':
        link += "/settingup-sms-notifications-wordpress-easy-form-builder/";
        break;
      case 'wpsmss':
        link ='https://wordpress.org/plugins/wp-sms/';
        break;
      case 'file_size':
        link += "/guide-advanced-file-upload-forms-wordpress/"
        break;
      case 'support':
        link = `https://whitestudio.team/support/`;
        break;
      case 'EmailSpam':
        link += `s/send-email-using-smtp-plugin/`;
        break;
      case 'oslp':
        link += `/how-to-add-location-pickergeolocation-within-your-form/`;
        break;
      case 'cachePlugin':
        link += `/exclude-easy-form-builder-froms-cache/`;
        break;
      case 'translateWP':
        link = 'https://translate.wordpress.org/projects/wp-plugins/easy-form-builder/';
        break;
      case 'paypal':
        link = `https://${lan}whitestudio.team/document/how-to-setup-paypal-payment-in-easy-form-builder/`;
        break;
    }
  }else{
    link =`https://easyformbuilder.ir/داکیومنت/`;
    switch (state) {
      case 'publishForm':
        link += "%da%86%da%af%d9%88%d9%86%d9%87-%d9%81%d8%b1%d9%85-%d8%aa%d9%88%d8%b3%d8%b7-%d9%81%d8%b1%d9%85-%d8%b3%d8%a7%d8%b2-%d8%a2%d8%b3%d8%a7%d9%86-%d8%af%d8%b1-%d9%88%d8%b1%d8%af%d9%be%d8%b1%d8%b3-%d8%a8%d8%b3/";
        break;
      case 'createSampleForm':
      case 'tutorial':
        link += "%da%86%da%af%d9%88%d9%86%d9%87-%d9%81%d8%b1%d9%85-%d8%aa%d9%88%d8%b3%d8%b7-%d9%81%d8%b1%d9%85-%d8%b3%d8%a7%d8%b2-%d8%a2%d8%b3%d8%a7%d9%86-%d8%af%d8%b1-%d9%88%d8%b1%d8%af%d9%be%d8%b1%d8%b3-%d8%a8%d8%b3/";
        break;
      case 'stripe':
        link = "https://whitestudio.team/documents/how-to-setup-and-use-the-stripe-on-easy-form-builder";
        break;
      case 'ws':
        link = 'https://easyformbuilder.ir/';
        break;
      case 'price':
        link = 'https://easyformbuilder.ir/#pricing';
        break;
      case 'efb':
        link = "https://wordpress.org/plugins/easy-form-builder/";
        break;
      case 'wiki':
        link = `https://easyformbuilder.ir/documents/`;
        break;
      case 'EmailNoti':
        link += "چگونه-ایمیل-اطلاع-رسانی-را-در-فرم-ساز-آس/";
        break;
      case 'SMSNoti':
        link = "https://whitestudio.team/documents/send-sms-after-wordpress-form-submission/";
        break;
      case 'redirectPage':
        link += "نحوه-ساخت-یک-صفحه-تشکر-در-افزونه-فرم-ساز/";
      break;
        case 'wpbakery':
          link += '%da%86%da%af%d9%88%d9%86%d9%87-%d9%81%d8%b1%d9%85-%d8%b3%d8%a7%d8%b2-%d8%a2%d8%b3%d8%a7%d9%86-%d8%af%d8%b1-%d9%88%d8%b1%d8%af%d9%be%d8%b1%d8%b3-%d8%a8%db%8c%da%a9%d8%b1%db%8c-%d8%a7%d8%b3%d8%aa%d9%81/';
          break;
      case 'smsconfig':
        link +=`تنظیم-اطلاع-رسانی-پیامک-وردپرس-فرم-ساز/`;
         break;
      case 'file_size':
        link += "/ایجاد-فرم-آپلود-فایل-پیشرفته-وردپرس";
        break;
      case 'support':
        link = `https://easyformbuilder.ir/support/`;
        break;
      case 'EmailSpam':
        link +=`ارسال-ایمیل-بوسیله-افزونه-smtp/`;
        break;
        case 'oslp':
        link += `چگونه-مکانیاب-انتخاب-گر-نقشه-فرم-افزون/`;
        break;
      case 'cachePlugin':
        link += `جلوگیری-از-کش-شدن-فرم-ساخته-توسط-فرم-ساز/`;
        break;
      case 'paypal':
        link = `https://whitestudio.team/document/how-to-setup-paypal-payment-in-easy-form-builder/`;
        break;
      case 'translateWP':
        link = 'https://translate.wordpress.org/projects/wp-plugins/easy-form-builder/';
        break;
      case 'wpsmss':
        link = 'https://wordpress.org/plugins/wp-sms/';
        break;
    }
  }
  // QA1-018: a topic without its own page has no Help ('' hides it), never the documents' index.
  return /(whitestudio\.team\/document|easyformbuilder\.ir\/داکیومنت\/)$/.test(link) ? '' : link;
}

/* QA1-028: the one formatter of the admin's dates (the forms list, the entries list, the entry viewer): the date as the
   server wrote it (wp_date(): the site's date format and calendar, which a calendar plugin may change) in the site
   language's digits (Persian ۰-۹, Arabic-Indic ٠-٩). Plain text: the caller escapes it and isolates it (<bdi>). */
function efb_admin_date_efb(raw) {
  const s = raw == null ? '' : String(raw);
  const l = String((typeof efb_var !== 'undefined' && efb_var && (efb_var.wp_lan || efb_var.language)) || 'en_US');
  const sc = /^(fa|ps|ckb)/.test(l) ? 0x06F0 : (/^ar(?!y)/.test(l) ? 0x0660 : 0);
  return sc ? s.replace(/[0-9]/g, (x) => String.fromCharCode(sc + Number(x))) : s;
}
/* QA1-017: a help "?" (label: what it helps with) or a documentation link (text: its words) as a real link: Tab
   reaches it, it has a name, one tab opens. '' (or the bare text) when the topic has no page. */
function efb_help_link_efb(topic, label, text, cls) {
  const u = link_url_emsFormBuilder(topic);
  if (!u) return text || '';
  const t = efb_var.text, nt = t.upgNewTab || '(opens in a new tab)';
  return `<a class="efb ${cls || 'efb-help-link mx-1 fs-7 text-success'}" href="${u}" target="_blank" rel="noopener" ${text ? `title="${nt}"` : `aria-label="${String(t.tvHelpBtn || 'Help: %s').replace('%s', String(label || '').replace(/<[^>]*>/g, '').trim())} ${nt}"`}>${text || '<i class="efb bi-patch-question" aria-hidden="true"></i>'}</a>`;
}

function Link_emsFormBuilder(state) {
  const url = link_url_emsFormBuilder(state);
  if (!url) return null; // HELP-01: no page for this topic (its Help is hidden)
  return window.open(url, "_blank", "noopener");
}

/* more (state 0): {note} a second sentence, {detail} what the host answered, {retry} a "Try again" button. */
function show_message_result_form_set_EFB(state, m, more) {

  if (_efb_autosave_in_progress) {
    _efb_autosave_in_progress = false;
    return;
  }

  let content = ``;
  let footInner = ``;
  let tone = '';
  let headIcon = '';
  let headTitle = '';

  if (state != 0) {
    tone = 'efb-tone-success';
    headIcon = 'bi-check2-circle';
    headTitle = efb_var.text.save;

    let notes = ``;
    /* The form saved either way - these only flag delivery risks: the global
       "This site can send emails" switch being off, or a WPBakery quirk this
       form type needs a workaround for. */
    if (wpbakery_emsFormBuilder) {
      notes += `<div class="efb-dlg__note efb-dlg__note--warn"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span><a class="efb text-reset ec-efb" data-eventform="links" data-linkname="wpbakery" onclick="Link_emsFormBuilder('wpbakery')">${efb_var.text.wwpb}</a></span></div>`;
    }
    notes += efb_pay_readiness_note_efb(window.efb_pay_save_answer_efb);
    if (window.efbFormCheck) notes += window.efbFormCheck.savedNote(valj_efb);
    if (efb_builder_email_setting_smtp_disabled()) {
      notes += `<div class="efb-dlg__note efb-dlg__note--warn"><i class="bi bi-envelope-slash" aria-hidden="true"></i><span><strong>${efb_var.text.emailSendingOffTitle || 'Notification emails are turned off'}</strong><br>${efb_var.text.emailSendingOffDesc || efb_var.text.goToEFBAddEmailM}<br><a class="efb fw-semibold" href="${efb_builder_email_settings_url()}">${efb_var.text.emailSendingOffCta || efb_var.text.howActivateAlertEmail}</a></span></div>`;
    }

    content = `
      <div class="efb-dlg__centered">
        <div class="efb-dlg__badge"><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i></div>
        <div class="efb-dlg__headline">${efb_var.text.goodJob}</div>
        <div class="efb-dlg__text">${state == 1 ? efb_var.text.formIsBuild : efb_var.text.formUpdatedDone}</div>
      </div>
      <div class="efb-dlg__code-panel">
        <div class="efb-dlg__code-panel-head"><i class="bi bi-code-square" aria-hidden="true"></i><span>${efb_var.text.shortcode}</span></div>
        <div class="efb-dlg__code-panel-row">
          <code class="efb-dlg__code-box">${m}</code>
          <input type="text" class="efb hide-input efb" value="${m}" id="trackingCodeEfb">
          <button type="button" class="efb-dlg-btn efb-dlg-btn--primary efb-dlg-btn--sm" onclick="copyCodeEfb('trackingCodeEfb','textTractingCode')">
            <i class="bi bi-clipboard-check" aria-hidden="true"></i><span id="textTractingCode">${efb_var.text.copyShortcode}</span>
          </button>
        </div>
      </div>
      ${notes}
    `;

    footInner = `
      <a role="button" class="efb-dlg-btn efb-dlg-btn--ghost" data-bs-toggle="modal" data-bs-target="#Output" onclick="open_whiteStudio_efb('publishForm')"><i class="bi bi-question-circle" aria-hidden="true"></i>${efb_var.text.help}</a>
      <a role="button" class="efb-dlg-btn efb-dlg-btn--ghost" onclick="state_modal_show_efb(0)"><i class="bi bi-x-lg" aria-hidden="true"></i>${efb_var.text.close}</a>
      <a role="button" class="efb-dlg-btn efb-dlg-btn--primary" onclick="previewFormEfb('new')"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>${efb_var.text.previewForm}</a>
    `;
  } else {
    tone = 'efb-tone-danger';
    headIcon = 'bi-x-octagon';
    headTitle = efb_var.text.error;

    content = `
      <div class="efb-dlg__centered">
        <div class="efb-dlg__badge"><i class="bi bi-x-octagon" aria-hidden="true"></i></div>
        <div class="efb-dlg__headline">${efb_var.text.error}</div>
        <div class="efb-dlg__text" dir="auto">${m}</div>
        ${more && more.note ? `<div class="efb-dlg__text" dir="auto">${more.note}</div>` : ''}
        ${more && more.detail ? `<div class="efb-dlg__text"><small dir="auto">${more.detail}</small></div>` : ''}
      </div>
    `;

    footInner = `<a role="button" class="efb-dlg-btn efb-dlg-btn--ghost" onclick="state_modal_show_efb(0)"><i class="bi bi-x-lg" aria-hidden="true"></i>${efb_var.text.close}</a>`;
    if (more && more.retry) footInner += `
      <button type="button" class="efb-dlg-btn efb-dlg-btn--primary" onclick="saveFormEfb(1)"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>${efb_var.text.upgTryAgain || 'Try again'}</button>`;
  }

  /* Named as the save flow so it lands on the loading card it belongs to.
     If the person has meanwhile been given some other dialog, this one waits
     for a free screen instead of painting over their work. It deliberately
     does not open the shell by itself: a validate-only save (previewing an
     unsaved form) closes the dialog on purpose while the request is still in
     flight, and re-opening it would interrupt the preview. */
  show_modal_efb(content, headTitle, headIcon, 'saveBox', {
    flow: 'save',
    onShown: () => {
      if (typeof efb_dlg_set_tone_efb === 'function') efb_dlg_set_tone_efb(tone);
      // Built while sending was off, shown after a check turned it on (this
      // dialog was parked behind the check): the note is not true any more.
      if (!efb_builder_email_setting_smtp_disabled()) {
        const icon = document.querySelector('#settingModalEfb-body .efb-dlg__note .bi-envelope-slash');
        if (icon && icon.closest('.efb-dlg__note')) icon.closest('.efb-dlg__note').remove();
      }
      const sections = document.getElementById('settingModalEfb-sections');
      if (!sections) return;
      const foot = document.createElement('div');
      foot.className = 'efb modal-footer efb-dlg__foot';
      foot.id = 'save-result-foot-efb';
      foot.innerHTML = footInner;
      sections.appendChild(foot);
    }
  });
}

/* PAY00 readiness: the save answer's payment_ready / payment_issues as a note of the "Saved" dialog:
   "Saved, but visitors cannot pay yet:" and each blocking issue with its fix (open the payment field,
   the gateway settings or the add-ons). '' when the form has no payment field or can take payments. */
function efb_pay_readiness_note_efb(answer) {
  if (!answer || answer.payment_ready !== false || !Array.isArray(answer.payment_issues) || !answer.payment_issues.length) return '';
  const t = (efb_var.pay && efb_var.pay.labels) || {};
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const items = answer.payment_issues.map((is) => {
    const fix = is && is.fix ? is.fix : {};
    let link = '';
    if (fix.kind === 'field' && is.field_id) {
      link = `<button type="button" class="efb-pay-ready-note__fix" data-efb-pay-fix-field="${esc(is.field_id)}" onclick="efb_pay_open_field_efb(this.dataset.efbPayFixField)">${esc(fix.label || t.fixField || 'Fix it in the payment field')}</button>`;
    } else if (fix.url) {
      link = `<a class="efb-pay-ready-note__fix" href="${esc(fix.url)}" target="_blank" rel="noopener">${esc(fix.label || '')}</a>`;
    }
    return `<li data-code="${esc(is.code)}">${esc(is.m)}${link}</li>`;
  }).join('');
  return `<div class="efb-dlg__note efb-dlg__note--danger efb-pay-ready-note" id="efbPayReadyNote" role="alert" dir="auto"><i class="bi bi-credit-card-2-front" aria-hidden="true"></i><span><strong>${esc(answer.payment_title || t.notReadyTitle || 'Saved, but visitors cannot pay yet:')}</strong><ul class="efb-pay-ready-note__list">${items}</ul></span></div>`;
}

/* Closes the "Saved" dialog and opens the settings of the payment field an issue is about. */
function efb_pay_open_field_efb(fieldId) {
  if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0);
  try {
    if (window.efbBuilderApi && typeof window.efbBuilderApi.openSettings === 'function') window.efbBuilderApi.openSettings(String(fieldId));
  } catch (e) {}
}

/* A5: the server saved the form but switched a notification off (its add-on is not
   active). Mirror that in the builder state so the next save agrees, and say why. */
function efb_apply_save_warnings_efb(warnings) {
  if (!Array.isArray(warnings) || warnings.length === 0) return;
  for (const w of warnings) {
    if (!w || typeof w !== 'object') continue;
    if (w.code === 'sms_disabled_addon_missing' && Array.isArray(valj_efb)) {
      valj_efb.forEach((row) => { if (row && Object.prototype.hasOwnProperty.call(row, 'smsnoti')) row.smsnoti = 0; });
    } else if (w.code === 'telegram_disabled_addon_missing' && Array.isArray(valj_efb) && valj_efb[0]) {
      valj_efb[0].telegramnoti = 0;
    } else if (w.code === 'webhook_private_address' && Array.isArray(valj_efb) && valj_efb[0] && Array.isArray(valj_efb[0].webhook_rules)) {
      valj_efb[0].webhook_rules.forEach((r) => { if (r && r.url === w.url) r.enabled = false; });
    } else if (w.code === 'form_rows_removed' && Array.isArray(valj_efb)) {
      // C-1: the server dropped the rows without a type (never drawn); the open form drops them too, so the next Save is a plain one.
      for (let i = valj_efb.length - 1; i > 0; i--) {
        const r = valj_efb[i];
        if (!r || typeof r !== 'object' || Array.isArray(r) || typeof r.type !== 'string' || r.type.trim() === '') valj_efb.splice(i, 1);
      }
    }
    // PAY00: a payment check of level "info" (Test mode, a mapped field not marked Required) stays in the
    // field's panel; "error" (the form can never take the payment) is shown red. The form is saved either way.
    if (w.level === 'info') continue;
    // PAY00 readiness: the blocking payment issues are listed in the "Saved" dialog with their fixes.
    if (w.level === 'error' && window.efb_pay_save_answer_efb && window.efb_pay_save_answer_efb.payment_ready === false && /^pay_/.test(String(w.code || ''))) continue;
    const wm = w.code === 'calc_formula' ? efb_esc_efb(String(w.m || '')) : String(w.m || ''); // plain text with a field's name and a piece of its formula
    if (typeof alert_message_efb === 'function') alert_message_efb('', wm, 20, w.level === 'error' ? 'danger' : 'warning');
  }
  try { sessionStorage.setItem('valj_efb', JSON.stringify(valj_efb)); } catch (e) {}
}

/* AI-1: efb:form-saved carries the save answer's warnings (the same codes and messages: addon_keys_kept, pay_*,
   verify_*, …) and its payment readiness, so an assistant can explain them after the owner's own Save. A copy: a
   listener cannot change what the builder shows. Server twin: the "warnings" key of efb_form_saved / efb_form_created. */
function efb_save_event_detail_efb(id, created, data) {
  const d = { id: id, created: created, warnings: [] };
  try {
    if (data && Array.isArray(data.warnings)) d.warnings = JSON.parse(JSON.stringify(data.warnings.filter((w) => w && typeof w === 'object' && !Array.isArray(w))));
    if (data && typeof data.payment_ready === 'boolean') {
      d.payment_ready = data.payment_ready;
      d.payment_issues = Array.isArray(data.payment_issues) ? JSON.parse(JSON.stringify(data.payment_issues)) : [];
    }
  } catch (e) { /* an answer that cannot be copied: no warnings */ }
  return d;
}

/* The data of the plugin's own answer to a save, null when the answer is not the plugin's: a firewall's page, "0" of a
   WordPress nobody is signed in to, nothing. A PHP message or a theme's text around it is left out. */
function efb_save_answer_efb(text) {
  const own = (a) => (a && typeof a === 'object' && a.data && typeof a.data === 'object' ? a.data : null);
  if (typeof text !== 'string') return own(text);
  try { return own(JSON.parse(text)); } catch (e) { /* text around it */ }
  for (let i = text.indexOf('{"success"'); i > -1; i = text.indexOf('{"success"', i + 1)) {
    for (let k = text.lastIndexOf('}'), n = 0; k > i && n < 50; k = text.lastIndexOf('}', k - 1), n++) {
      try { return own(JSON.parse(text.slice(i, k + 1))); } catch (e) { /* not its end */ }
    }
  }
  return null;
}

/* The window after a save that did not work: why, and that the work is kept in this browser (when it is). */
function efb_save_failed_efb(answer, text, status) {
  const signedOut = answer ? answer.code === 'session_expired' : /^\s*(0|-1)\s*$/.test(String(text));
  const kept = store_form_efb() && (!answer || signedOut);
  let m = answer ? (answer.m || efb_var.text.somethingWentWrongPleaseRefresh)
    : signedOut ? efb_var.text.sxnlex
    : status >= 400 ? String(efb_var.text.requestFailedCode || efb_var.text.somethingWentWrongPleaseRefresh).replace('%d', status) : (efb_var.text.noAnswerRetry || efb_var.text.offlineSend);
  let detail = '';
  if (!answer && !signedOut && text) {
    // What the host said ("403 Forbidden", "One moment, please"): the owner's host or security plugin knows it.
    const doc = new DOMParser().parseFromString(String(text).slice(0, 20000), 'text/html');
    doc.querySelectorAll('script, style').forEach((el) => el.remove());
    const box = document.createElement('div');
    box.textContent = (doc.title || (doc.body && doc.body.textContent) || '').replace(/\s+/g, ' ').trim().slice(0, 140);
    detail = box.innerHTML;
  }
  show_message_result_form_set_EFB(0, m, { note: !kept ? '' : status ? efb_var.text.saveKept || efb_var.text.srvnsave : efb_var.text.srvnsave, detail: detail, retry: !answer || signedOut });
}

/* The save on its way: {rows, draft, again}. One at a time: a double click, or Save again while a slow host still
   works on the last one, used to make a second form. */
let efb_save_running_efb = null;

async function  actionSendData_emsFormBuilder(saveMode, asked) {
  const overwrite = window._efb_overwrite_efb === true; // the owner's answer counts for this one save only, also when it cannot be sent
  window._efb_overwrite_efb = false;
  if (!navigator.onLine) {
    store_form_efb();
    if (saveMode === 1) show_message_result_form_set_EFB(0, efb_var.text.offlineSend, { retry: true });
    else alert_message_efb('',efb_var.text.offlineSend, 17, 'danger')
    return;
  }

  fun_pr =(s)=>{
    const btn = document.getElementById('NavBtnEFB-4');
    if (btn) btn.classList.toggle('d-none', s != 1);
 }

  data = {};
  var name = formName_Efb
  let ls_val = sessionStorage.getItem('valj_efb');
  if (efb_save_running_efb) {
    // Its answer closes this window too; what changed since is saved right after it.
    if (ls_val !== efb_save_running_efb.rows) efb_save_running_efb.again = { mode: saveMode, rows: ls_val, draft: efb_draft_key_efb };
    return;
  }
  if (!efb_draft_key_efb) efb_draft_new_efb();
  const run = efb_save_running_efb = { rows: ls_val, draft: efb_draft_key_efb, again: null };
  /* This request's own name, and those of the ones before it that had no answer: when one of them was stored all the
     same, the server knows that the stored form is this work, and does not ask. Kept with the draft before it is sent. */
  const tried = efb_draft_tries_efb.join(','), thisTry = efb_draft_id_efb();
  efb_draft_tries_efb = efb_draft_tries_efb.concat(thisTry).slice(-20);
  if (saveMode === 1 && valj_efb.length > 2) store_form_efb();
  try { JSON.parse(ls_val); } catch (e) { ls_val = ls_val.replace(/\\\"/g, '"'); } // readable: sent as it is (a text may hold quotes)
  jQuery(function ($) {

    if (state_check_ws_p == 1) {

      data = {
        action: "add_form_Emsfb",
        value: ls_val,
        name: name,
        type: form_type_emsFormBuilder,
        nonce: _efb_nonce_,
        save_key: efb_draft_work_efb // the same form sent again after an answer that got lost is not made twice
      };
    } else {

      data = {
        action: "update_form_Emsfb",
        value: ls_val,
        name: name,
        nonce: _efb_nonce_,
        id: form_ID_emsFormBuilder,
        base_hash: window.efb_base_hash_efb || ''
      };
      if (overwrite) data.overwrite = 1;
    }
    data.save_try = thisTry;
    data.save_tries = tried;
    // F15: how this save was made (a restored version, AutoPilot, the builder) for the form's versions.
    if (typeof efbSaveMetaEfb === 'function') Object.assign(data, efbSaveMetaEfb());

    const sentId = Number(data.id) || 0;
    const answered = (text, status) => {
      const answer = efb_save_answer_efb(text);
      const res = { data: answer || {} };
      const saved = res.data.success === true && ((res.data.r === 'insert' && !!res.data.value) || res.data.r === 'update' || res.data.r === 'updated');
      const again = run.again;
      efb_save_running_efb = null;
      if (run.draft !== efb_draft_key_efb) {
        // Another form is on the screen by now: this answer is about the one before it.
        if (saved && !(again && again.draft === run.draft)) efb_draft_drop_efb(run.draft, run.rows); // changed since: its draft stays
        if (again && again.draft === efb_draft_key_efb) { sessionStorage.setItem('valj_efb', again.rows); actionSendData_emsFormBuilder(again.mode); }
        return;
      }
      const next = saved && again;
      const asSent = JSON.stringify(valj_efb) === run.rows;
      // PAY00 readiness of the saved form (payment_ready / payment_issues) for the "Saved" dialog.
      window.efb_pay_save_answer_efb = answer;

      if (saved) {
        const created = res.data.r === 'insert';
        if (created) {
          state_check_ws_p = 0;
          form_ID_emsFormBuilder = parseInt(res.data.id)
          efb_apply_save_warnings_efb(res.data.warnings);
        }
        if (res.data.base_hash) { window.efb_base_hash_efb = res.data.base_hash; efb_draft_tries_efb = []; } // the stored form is the one on the screen
        if (!next) show_message_result_form_set_EFB(created ? 1 : 2, res.data.value);
        if (!created) efb_apply_save_warnings_efb(res.data.warnings);
        if (!next && !_efb_autosave_in_progress) efb_builder_maybe_warn_email_delivery_after_save();
        efb_draft_base_efb = asSent ? JSON.stringify(valj_efb) : run.rows; // the warnings above may have switched something off
        if (saveMode === 1) clear_auto_save_efb();
        if (!asSent) store_form_efb(); // edited while the save was on its way
        if (!created) sessionStorage.setItem('formId_efb', res.data.value);
        fun_pr(1);
        try { document.dispatchEvent(new CustomEvent('efb:form-saved', { detail: efb_save_event_detail_efb(form_ID_emsFormBuilder, created, res.data) })); } catch (e) { /* old browsers */ }
        if (next) { sessionStorage.setItem('valj_efb', again.rows); actionSendData_emsFormBuilder(again.mode); }
      } else if (res.data.code === 'stale_hash' && typeof window.efb_confirm_efb === 'function') {
        /* QA5-002: saved elsewhere since this form was opened: keep this version (Overwrite; the other one stays in Versions)
           or open the saved one (Reload; this version stays in the browser and is offered there). A new form can get this
           too: its first save was stored, the answer was lost, and that form was changed since (another tab, the list). */
        const id = Number(res.data.id) || sentId;
        const kept = store_form_efb();
        const onIt = () => { state_check_ws_p = 0; form_ID_emsFormBuilder = id; };
        fun_pr(0);
        state_modal_show_efb(0); // the "Please wait" card gives the screen to the question
        const T = (k, d) => (efb_var.text && efb_var.text[k]) || d;
        window.efb_confirm_efb({ variant: 'warning', title: T('staleTitle', 'This form was changed elsewhere'), message: res.data.m + ' ' + (kept && T('staleKept', '') || T('staleChoice', 'Overwrite saves your version here and removes that change. Reload shows the saved form; your changes here are lost.')), confirmLabel: T('staleOverwrite', 'Overwrite'), cancelLabel: T('staleReload', 'Reload'), cancelValue: 'reload' })
          .then((v) => {
            if (run.draft !== efb_draft_key_efb) return; // another form is on the screen by now
            if (v === true) {
              onIt();
              if (saveMode === 1) { efb_save_wait_card_efb(); state_modal_show_efb(1); } // the question took its place
              window._efb_overwrite_efb = true;
              actionSendData_emsFormBuilder(saveMode);
            }
            else if (v === 'reload') { onIt(); if (kept) store_form_efb(); else clear_auto_save_efb(); location.href = new URL('admin.php?page=Emsfb&state=edit-form&id=' + id, location.href).href; }
          });
      } else if (res.data.code === 'form_missing' && asked !== 'new') {
        // The form was deleted while it was open here: no save could ever reach it again, so it becomes a new form.
        state_check_ws_p = 1;
        form_ID_emsFormBuilder = 0;
        window.efb_base_hash_efb = '';
        actionSendData_emsFormBuilder(saveMode, 'new');
      } else if (asked !== 'key' && (res.data.code === 'session_expired' || (!answer && /^\s*(0|-1)\s*$/.test(String(text))))) {
        // The security key of a page that was open for long: WordPress gives a signed-in owner a new one, and the form is sent again.
        efb_save_running_efb = run;
        $.ajax({ url: ajaxurl, data: { action: 'rest-nonce' }, dataType: 'text', timeout: 30000 }).always((key) => {
          efb_save_running_efb = null;
          if (typeof key === 'string' && /^[a-f0-9]{10}$/.test(key.trim())) {
            _efb_nonce_ = key.trim();
            if (typeof _efb_core_nonce_ !== 'undefined') _efb_core_nonce_ = _efb_nonce_;
            actionSendData_emsFormBuilder(saveMode, 'key');
          } else { efb_save_failed_efb(answer, text, status); fun_pr(0); }
        });
      } else {
        efb_save_failed_efb(answer, text, status);
        fun_pr(0);
      }
    };
    $.ajax({ url: ajaxurl, type: 'POST', data: data, dataType: 'text', timeout: 120000 })
      .done((text, state, xhr) => answered(text, xhr.status))
      .fail((xhr) => answered(xhr.responseText || '', xhr.status));
    return true;
  });

}
function actionSendAddons_efb(val) {
  if (!navigator.onLine) {
    addons_btn_reset_efb(val);
    alert_message_efb('',efb_var.text.offlineSend, 17, 'danger')
    return;
  }

  const snd =val
  if (snd==null) return  valNotFound_efb()
  data = {};
  jQuery(function ($) {
      data = {
        action: "add_addons_Emsfb",
        value: snd,
        nonce: _efb_nonce_
      };

    $.post(ajaxurl, data, function (res) {
      const payload = res && res.data ? res.data : {};
      if (payload.r == "done") {
        if (payload.value && payload.success == true && payload.no_newer) {
          // QA r14 A1: the update server still serves this version: say so, never "successfully completed".
          efb_addon_no_newer_efb(snd, payload.no_newer);
          return;
        }
        if (payload.value && payload.success == true) {
          let m = efb_var.text.tshbc;
          m =m.replace('%s', `<b>${efb_var.text.installation}</b>`);
          alert_message_efb(m,'', 40,'info');
          /* B8: the page learns the new add-on flags and registry at once, and
             efb:addon-installed tells listeners. A listener that has unsaved work
             (AutoPilot, an open builder) can cancel the reload with preventDefault()
             and reload later; the add-on's own scripts only load with a page load. */
          const fresh = {};
          if (payload.addons && typeof payload.addons === 'object') fresh.addons = payload.addons;
          if (payload.capabilities && typeof payload.capabilities === 'object') fresh.capabilities = payload.capabilities;
          if (Object.keys(fresh).length && typeof efb_var_patch_efb === 'function') {
            efb_var_patch_efb(fresh, fresh.addons || null);
            if (typeof addons_emsFormBuilder !== 'undefined' && fresh.addons) addons_emsFormBuilder = Object.assign({}, addons_emsFormBuilder, fresh.addons);
          }
          const evt = new CustomEvent('efb:addon-installed', { cancelable: true, detail: { addon: payload.addon || snd, addons: payload.addons || null, requires_reload: payload.requires_reload !== false } });
          const proceed = document.dispatchEvent(evt);
          if (proceed && payload.requires_reload !== false) location.reload();
        } else {
          addons_btn_reset_efb(snd);
          alert_message_efb(efb_var.text.error, `${efb_var.text.somethingWentWrongPleaseRefresh}, Code:400-1`, 30, "danger");

        }
      } else {
        addons_btn_reset_efb(snd);
        if (payload.code === 'addon_plan_required') {
          efb_upgrade_prompt_efb({ feature: 'addon:' + snd, fallback: Number(payload.required_package) === 3 ? 'free_plus' : 'pro', origin: 'addons' });
          return;
        }
        if (payload.code === 'addon_download_failed' || payload.code === 'addon_licence') { addon_fail_toast_efb(snd, payload); return; }
        if (payload.m == null || payload.m.length > 1) {

         alert_message_efb(efb_var.text.error, payload.m, 30, "danger");
        } else {
          alert_message_efb(efb_var.text.error, `${efb_var.text.somethingWentWrongPleaseRefresh}, Code:400-2`, 30, "danger");
        }
      }
    }).fail(function(xhr) {
      addons_btn_reset_efb(snd);
      alert_message_efb(efb_var.text.error, `${efb_var.text.somethingWentWrongPleaseRefresh}, Code:${xhr.status || 'NET'}`, 30, 'danger');
    })
    return true;
  });

}
/* QA r14 A1: "The update server still offers version X; this site has X. We will offer the update when a newer version
   is available." The phrase is esc_html__() already; the versions are digits and dots, isolated left to right. */
function efb_addon_no_newer_text_efb(version) {
  const v = String(version == null ? '' : version).replace(/[^0-9.]/g, '');
  /* QA r15 A2: an add-on that does not say its version (an old Persia Pay reads 0.0.0): no made-up number. */
  if (v === '' || v === '0.0.0') return String((efb_var.text && efb_var.text.addonNoNewerOldT) || 'The update server still offers the older version this site has. We will offer the update when a newer version is available.');
  return String((efb_var.text && efb_var.text.addonNoNewerT) || 'The update server still offers version %1$s; this site has %2$s. We will offer the update when a newer version is available.')
    .replace('%1$s', `<bdi dir="ltr">${v}</bdi>`).replace('%2$s', `<bdi dir="ltr">${v}</bdi>`);
}
/* QA r14 A1: an Update that brought no newer version (the add-on server still serves the old zip). The card used to lose
   its Update button after the reload without a word, so the owner believed it was updated. Now the card is drawn again
   in place with the sentence (Remove stays, described by it), the toast says the same, and focus stays on the card. */
function efb_addon_no_newer_efb(code, version) {
  const v = String(version == null ? '' : version).replace(/[^0-9.]/g, '');
  const entry = Object.assign({}, (efb_var.addon_catalog && efb_var.addon_catalog[code]) || {}, { state: 'ok', no_newer: v });
  delete entry.latest;
  delete entry.version;
  const catalog = Object.assign({}, efb_var.addon_catalog || {}, { [code]: entry });
  // efb_var is deep-frozen on DOM ready: a plain assignment would be dropped without a word.
  if (typeof efb_var_patch_efb === 'function') efb_var_patch_efb({ addon_catalog: catalog });
  else efb_var = Object.assign({}, efb_var, { addon_catalog: catalog });
  addons_btn_reset_efb(code);
  const btn = document.getElementById(code);
  const col = btn ? btn.closest('.tag') : null;
  const list = typeof fun_get_addons_efb_admin === 'function' ? fun_get_addons_efb_admin() : [];
  const item = Array.isArray(list) ? list.find((a) => a && a.name === code) : null;
  if (col && item) col.outerHTML = createCardAddoneEfb(efb_resolve_addon_display_efb(item));
  alert_message_efb('', `<span dir="auto">${efb_addon_no_newer_text_efb(v)}</span>`, 30, 'info');
  const again = document.getElementById(code);
  if (again) again.focus();
}
/* QA r6 G3-5: a failed add-on download: a plain sentence, Try again (or the activation code link), the server's
   words in a closed Technical details box. The phrases are esc_html__() already. QA r14 A4: the details read in their
   own direction (dir=auto): a translated error read backwards in a forced left-to-right box. */
function addon_fail_toast_efb(snd, payload) {
  const T = efb_var.text || {}, lic = payload.code === 'addon_licence';
  alert_message_efb('', `<span dir="auto">${payload.m || T.somethingWentWrongPleaseRefresh}</span>`, 60, lic ? 'warning' : 'danger');
  const box = document.querySelector('#alert_container_efb .alert_item_efb:last-child .flex-grow-1');
  if (!box) return;
  const item = box.closest('.alert_item_efb'), ink = getComputedStyle(box.querySelector('p') || box).color;
  item.setAttribute('data-efb-addon-fail', payload.code);
  box.insertAdjacentHTML('beforeend', `<div class="efb d-flex flex-wrap gap-2 mt-2">${lic
    ? `<a class="efb btn btn-sm btn-light" href="admin.php?page=Emsfb&state=setting&tab=general">${T.addonChkCode || 'Check activation code'}</a>`
    : `<button type="button" class="efb btn btn-sm btn-light efb-addon-retry">${T.emailTryAgain || 'Try again'}</button>`}</div>`
    + (payload.detail ? `<details class="efb mt-2" style="font-size:.75rem;color:${ink}"><summary class="efb" style="cursor:pointer">${T.emailTestTechnicalDetails || 'Technical details'}</summary><code class="efb d-block text-break" dir="auto" style="white-space:pre-wrap;color:inherit;background:none;text-align:start;unicode-bidi:plaintext"></code></details>` : ''));
  const code = box.querySelector('details code');
  if (code) code.textContent = String(payload.detail).slice(0, 400);
  const r = box.querySelector('.efb-addon-retry');
  if (r) r.addEventListener('click', () => { close_msg_efb(item.id); addons_btn_state_efb(snd); actionSendAddons_efb(snd); });
}
function actionSendAddonsUn_efb(val) {
  if (!navigator.onLine) {
    addons_btn_reset_efb(val);
    alert_message_efb('',efb_var.text.offlineSend, 17, 'danger')
    return;
  }

  data = {};
  jQuery(function ($) {
      data = {
        action: "remove_addons_Emsfb",
        value: val,
        nonce: _efb_nonce_
      };

    /* QA fix: a failed request (HTTP 500, network) used to leave the hourglass on the card for ever. Every path that
       does not reload the page now gives the button back and says what happened, in plain words. */
    $.post(ajaxurl, data, function (res) {
      const payload = res && res.data ? res.data : {};
      if (payload.r == "done" && payload.value && payload.success == true) {
        alert_message_efb(efb_var.text.delAddon || 'The add-on was deleted.', '', 30, 'success'); // QA1-027: one phrase per noun
        /* g1-A: removed, but a moved copy of its files could not be deleted: the server's sentence and the folder are
           kept for the reloaded page (sessionStorage), where they show as a warning. */
        if (payload.leftover && typeof payload.m === 'string') {
          try { sessionStorage.setItem('efb_addon_leftover', JSON.stringify({ m: payload.m, p: String(payload.leftover) })); } catch (e) {}
        }
        location.reload();
        return;
      }
      addons_btn_reset_efb(val);
      const m = typeof payload.m === 'string' && payload.m.length > 1 ? payload.m : efb_var.text.somethingWentWrongPleaseRefresh;
      // dir=auto: an English sentence (no translation yet) keeps its full stop in place in a right-to-left toast.
      alert_message_efb(efb_var.text.error, '<span dir="auto">' + m + '</span>', 30, "danger");
    }).fail(function () {
      addons_btn_reset_efb(val);
      alert_message_efb(efb_var.text.error, efb_var.text.somethingWentWrongPleaseRefresh, 30, 'danger');
    })
    return true;
  });

}

/* g1-A: the warning a Remove left for the reloaded Add-ons page (see actionSendAddonsUn_efb); shown once. Both parts
   were escaped by the server; the path is isolated left to right in a <bdi>. */
function addons_leftover_notice_efb() {
  let v = null;
  try { v = sessionStorage.getItem('efb_addon_leftover'); if (v) sessionStorage.removeItem('efb_addon_leftover'); } catch (e) { return; }
  if (!v || typeof alert_message_efb !== 'function') return;
  try { v = JSON.parse(v); } catch (e) { return; }
  if (!v || typeof v.m !== 'string') return;
  const head = String(efb_var.text.warning || ''); // QA round 3: the phrase is "warning"; a heading starts with a capital
  alert_message_efb(head.charAt(0).toUpperCase() + head.slice(1), '<span dir="auto">' + v.m + '</span><bdi dir="ltr" style="display:block;overflow-wrap:anywhere;text-align:left">' + String(v.p || '') + '</bdi>', 120, 'warning');
}
if (typeof jQuery === 'function') jQuery(function () { addons_leftover_notice_efb(); });

function fun_report_error(fun, err) {

}

function close_overpage_emsFormBuilder(i) {
  document.getElementById('overpage').remove();

  if (i == 2) demo_emsFormBuilder = false;

}

function getOS_emsFormBuilder() {
  var userAgent = window.navigator.userAgent,
    platform = window.navigator.platform,
    macosPlatforms = ['Macintosh', 'MacIntel', 'MacPPC', 'Mac68K'],
    windowsPlatforms = ['Win32', 'Win64', 'Windows', 'WinCE'],
    iosPlatforms = ['iPhone', 'iPad', 'iPod'],
    os = null;
  valid = false

  if (macosPlatforms.indexOf(platform) !== -1) {
    os = 'Mac OS';
  } else if (iosPlatforms.indexOf(platform) !== -1) {
    os = 'iOS';
  } else if (windowsPlatforms.indexOf(platform) !== -1) {
    os = 'Windows';
    valid = true;
  } else if (/Android/.test(userAgent)) {
    os = 'Android';
  } else if (!os && /Linux/.test(platform)) {
    os = 'Linux';
  }

  return valid;
}

createCardFormEfb = (i) => {
  const rtl = efb_var.rtl == 1 ? true: false;
  const payment_addon = efb_var.addons.hasOwnProperty('AdnSPF') && efb_var.addons.AdnSPF!=0 || efb_var.addons.hasOwnProperty('AdnPPF') && efb_var.addons.AdnPPF!=0 || efb_var.addons.hasOwnProperty('AdnPAP') && efb_var.addons.AdnPAP!=0 ? true : false;
  const m_space = rtl ? 'ms-1' : 'me-1';
  tag_efb =tag_efb.concat(i.tag.split(' ')).filter((item, i, ar) => ar.indexOf(item) === i);
  const package_type = setting_emsFormBuilder.package_type != undefined ? Number(setting_emsFormBuilder.package_type) : 0;
  let prw = `<a class="efb float-end btn mx-1 efb rounded-pill border-danger text-danger " onclick="fun_preview_before_efb('${i.id}' ,'local' ,${i.pro})"><i class="efb  bi-eye ${m_space}"></i>${efb_var.text.preview}</a>`;
  let btn = `<button type="button" id="${i.id}" class="efb float-end btn mb-1 efb btn-primary btn-lg float-end emsFormBuilder btn-r efbCreateNewForm"><i class="efb  bi-plus-circle ${m_space}"></i>${efb_var.text.create}</b></button>`;
  // F18: a payment template needs Free Plus (and its gateway add-on); the dialog creates it after.
  const tplCall = `efb_upgrade_prompt_efb({feature:'template:payment', fallback:'free_plus', label:'${String(i.title || '').replace(/[\\'"<>&`\r\n]/g, '')}', resume:{kind:'callback', name:'create_template', args:['${i.id}']}, origin:'templates', opener:this})`;
  let btnPro = `<button type="button" class="efb float-end btn mb-1 efb btn-warning btn-lg float-end emsFormBuilder btn-r" onclick="${tplCall}"><i class="efb  bi-gem ${m_space}" aria-hidden="true"></i>${efb_var.text.freePlus || efb_var.text.pro}</button>`;
  if (i.id == "form" || i.id == "payment") prw = "<!--not preview-->"
  if(i.tag.search("payment")!=-1 && ( !payment_addon ) ) {
    const fn = `alert_message_efb('${efb_var.text.error}', '${efb_var.text.IMAddonP}', 20 , 'danger')`
    btn = `<a class="efb float-end btn mb-1 efb btn-primary btn-lg float-end  btn-r" onclick="${fn}"><i class="efb  bi-plus-circle ${m_space}"></i>${efb_var.text.create}</b></a>`
  }
  return `
  <div class="efb tag  col ${rtl == 1 ? 'rtl-text' : ''} ${i.tag}" id="${i.id}"> <div class="efb card efb"><div class="efb card-body">
  ${i.pro == true && !efb_template_plan_ok_efb(i) ? funProEfb('template:payment', { fallback: 'free_plus', label: i.title, resume: { kind: 'callback', name: 'create_template', args: [i.id] }, origin: 'templates' }) : ''}
  <h5 class="efb card-title efb"><i class="efb ${m_space} ${i.icon} "></i>${i.title} </h5>
  <div class="efb row" ><p class="efb card-text efb ${mobile_view_efb ? '' : 'fs-7'} float-start my-3">${i.desc}  <b>${efb_var.text.freefeatureNotiEmail}</b> </p></div>
  ${i.pro==false || efb_template_plan_ok_efb(i) ? btn : btnPro}
  ${prw}
  </div></div></div>`
}
/* The plan an add-on needs: 0 = every plan, 3 = Free Plus or Pro, 1 = Pro.
   Mirrors addon_required_package_efb() in functions.php - the install endpoint
   enforces the same table, so a card can never offer what the server refuses.
   `pro` comes from the remote catalogue and only speaks for add-ons that are
   sold; it cannot place one in the Free Plus tier. */
function efb_addon_required_package_efb(item) {
  const name = typeof item === 'string' ? item : (item && item.name);
  /* SPLIT §4.4: the server's add-on catalogue (Emsfb\Addon_Catalog, efb_var.addon_catalog) is the one table. */
  const cat = (typeof efb_var !== 'undefined' && efb_var && efb_var.addon_catalog) || null;
  if (cat && name && Object.prototype.hasOwnProperty.call(cat, name) && cat[name] && cat[name].package != null) return Number(cat[name].package);
  if (name === 'AdnOF') return 0;
  if (name === 'AdnSMF') return 3;
  // Stripe and PayPal: Free Plus and Pro since 4.3.1.
  if (name === 'AdnSPF' || name === 'AdnPAP') return 3;
  // PAY00 gateway add-ons (keys of the add-on catalogue): Free Plus, like Stripe.
  if (['AdnMOL', 'AdnPPG', 'AdnTAP', 'AdnOMS', 'AdnPTB', 'AdnPMB', 'AdnXND'].indexOf(name) !== -1) return 3;
  /* Called with a name by the click handler and with a catalogue row by the
     card, so resolve the row either way - otherwise the two could disagree
     about a future add-on the catalogue does not sell. */
  let row = typeof item === 'object' ? item : null;
  if (!row && typeof fun_get_addons_efb_admin === 'function') {
    row = (fun_get_addons_efb_admin() || []).find((a) => a && a.name === name) || null;
  }
  return row && row.pro != true ? 0 : 1;
}

/* SPLIT §4.1: a field or setting whose add-on is not active on this site: "Needs the X add-on" (the add-on's name is
   a product name, isolated in <bdi>; the sentence keeps its own direction on a right-to-left page) with Install (the
   same add_addons_Emsfb request as the Add-ons page) or, when the plan does not include it, the upgrade dialog. */
function efb_addon_needed_html_efb(code) {
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const ev = (typeof efb_var !== 'undefined' && efb_var) || {};
  const cat = (ev.addon_catalog && ev.addon_catalog[code]) || {};
  const t = ev.text || {};
  const msg = esc(t.addonNeededT || 'Needs the %s add-on').replace('%s', `<bdi>${esc(cat.name || code)}</bdi>`);
  return `<div class="efb alert alert-warning efb-addon-needed my-1 d-flex flex-wrap align-items-center gap-2" role="note" data-efb-addon="${esc(code)}" style="unicode-bidi:plaintext"><i class="efb bi-puzzle" aria-hidden="true"></i><span class="efb">${msg}</span> <button type="button" class="efb btn btn-sm btn-primary efb-addon-install" data-addon="${esc(code)}" style="min-height:44px;min-width:44px" onclick="efb_addon_install_click_efb(this.getAttribute('data-addon'))">${esc(t.addonInstallBtn || 'Install')}</button></div>`;
}
function efb_addon_install_click_efb(code) {
  if (!/^Adn[A-Za-z]{2,5}$/.test(String(code || ''))) return false;
  if (typeof efb_addon_can_install_efb === 'function' && !efb_addon_can_install_efb(code) && typeof efb_upgrade_prompt_efb === 'function') {
    efb_upgrade_prompt_efb({ feature: 'addon:' + code, origin: 'builder' });
    return false;
  }
  if (typeof actionSendAddons_efb === 'function') { actionSendAddons_efb(code); return true; }
  window.location.href = 'admin.php?page=Emsfb_addon';
  return true;
}

/* One answer for both the card and the click. */
function efb_addon_can_install_efb(item) {
  const required = efb_addon_required_package_efb(item);
  if (required === 0) return true;
  const packageType = (typeof setting_emsFormBuilder !== 'undefined' && setting_emsFormBuilder
    && setting_emsFormBuilder.package_type != undefined)
    ? Number(setting_emsFormBuilder.package_type)
    : 2;
  if (packageType === 1) return true;
  return packageType === 3 && required === 3;
}

createCardAddoneEfb = (i) => {

  tag_efb =tag_efb.concat(i.tag.split(' ')).filter((item, i, ar) => ar.indexOf(item) === i);;

  const isInstalled = efb_var.setting[i.name] == 1;
  const canInstallAddon = efb_addon_can_install_efb(i);
  const isLockedAddon = !isInstalled && !canInstallAddon;

  let funNtn =   `funBTNAddOnsEFB('${i.name}','${i.v_required}')`;
  let nameNtn = efb_var.text.install;
  let iconNtn = 'bi-download';
  let colorNtn = 'btn-primary';
  /* QA3-002: an installed add-on that is older than this core (state 'update') or whose files are gone ('missing') is
     downloaded again from its card: Update / Install, not Remove. */
  const addonCat = (efb_var.addon_catalog && efb_var.addon_catalog[i.name]) || {};
  const addonState = addonCat.state || '';
  /* QA r13 A2: an older version of a working add-on (addon_catalog[code].version < .latest): Update, the versions in
     words, and Remove stays next to it (the add-on works; Update is an offer). */
  let versionNote = '';
  let removeAlso = '';
  /* A newer version the site's plan cannot download (a Pro add-on on Free Plus): no Update that only opens the plan
     dialog; the card stays as it was (Remove). */
  const versionOnly = addonState === 'update' && !!addonCat.latest;
  if (isInstalled && (addonState === 'missing' || (addonState === 'update' && (!versionOnly || canInstallAddon)))) {
    nameNtn = addonState === 'update' ? (efb_var.text.addonUpdateBtn || 'Update') : (efb_var.text.addonInstallBtn || efb_var.text.install);
    iconNtn = addonState === 'update' ? 'bi-arrow-repeat' : 'bi-download';
    if (addonState === 'update' && addonCat.latest && addonCat.version) {
      const vEsc = (v) => String(v).replace(/[^0-9.]/g, '');
      /* QA r15 A2: an installed copy that does not say its version (an old Persia Pay reads 0.0.0) is "an older version", not a made-up number. */
      const vt = vEsc(addonCat.version) === '0.0.0'
        ? String(efb_var.text.addonNewVersionOldT || 'Version %s is ready (this site has an older version). Updating keeps your settings and data.').replace('%s', `<bdi dir="ltr">${vEsc(addonCat.latest)}</bdi>`)
        : String(efb_var.text.addonNewVersionT || 'Version %1$s is ready (this site has %2$s). Updating keeps your settings and data.')
          .replace('%1$s', `<bdi dir="ltr">${vEsc(addonCat.latest)}</bdi>`).replace('%2$s', `<bdi dir="ltr">${vEsc(addonCat.version)}</bdi>`);
      versionNote = `<p class="efb fs-7 text-muted efb-addon-version" id="efb-addon-ver-${i.name}" dir="auto" data-addon="${i.name}"><i class="efb bi-arrow-up-circle mx-1" aria-hidden="true"></i>${vt}</p>`;
      removeAlso = `<a class="efb float-end btn mb-1 btn-outline-secondary btn-lg mx-1 efb-addon-remove-also" role="button" tabindex="0" data-addon="${i.name}" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onClick="funBTNAddOnsUnEFB('${i.name}')">${efb_var.text.remove}</a>`;
    }
  }else if (isInstalled){
    /* QA r14 A1: the last Update brought no newer version: the card says so (efb_var.addon_catalog[code].no_newer). */
    if (addonCat.no_newer) {
      versionNote = `<p class="efb fs-7 text-muted efb-addon-version efb-addon-no-newer" id="efb-addon-ver-${i.name}" dir="auto" data-addon="${i.name}"><i class="efb bi-info-circle mx-1" aria-hidden="true"></i>${efb_addon_no_newer_text_efb(addonCat.no_newer)}</p>`;
    }
    funNtn=`funBTNAddOnsUnEFB('${i.name}')`;
    nameNtn = efb_var.text.remove;
    iconNtn ='';
    colorNtn = 'btn-secondary';
  }else if (isLockedAddon) {
    /* A locked card used to keep the word Install and the download icon, so
       the only hint was the button colour - and the click went through to the
       install endpoint regardless. Name the plan that unlocks it instead, and
       open that plan's dialog rather than attempting an install. */
    const requiredPackage = efb_addon_required_package_efb(i);
    funNtn=`efb_upgrade_prompt_efb({feature:'addon:${i.name}', fallback:'${requiredPackage === 3 ? 'free_plus' : 'pro'}', origin:'addons', opener:this})`;
    nameNtn = requiredPackage === 3
      ? (efb_var.text.freePlus || 'Free Plus')
      : (efb_var.text.pro || 'Pro');
    iconNtn ='bi-gem';
    colorNtn = 'btn-warning';
  }

  /* QA3-007: the search tags were bare classes of the card: "hidden" (Visitor Country's) hid its card and "map"
     (Address & Postal's) gave its row the map field's height, so one row of cards ran far down the page. */
  const tagCls = String(i.tag || '').split(/\s+/).filter((w) => /^[A-Za-z0-9_-]+$/.test(w)).map((w) => 'efb-tag-' + w).join(' ');
  return `
  <div class="efb tag mt-0 mb-2 col ${efb_var.rtl == 1 ? 'rtl-text' : ''} ${tagCls}" id="${i.id}"> <div class="efb card efb"><div class="efb card-body">
  ${isLockedAddon ? funProEfb('addon:' + i.name, { fallback: efb_addon_required_package_efb(i) === 3 ? 'free_plus' : 'pro', origin: 'addons' }) : ''}
  <h5 class="efb card-title efb"><i class="efb  ${i.icon} mx-1"></i><span class="efb efb-card-title-text">${i.title}</span></h5>
  <div class="efb row" ><p class="efb card-text efb ${mobile_view_efb ? '' : 'fs-7'} float-start my-3">${i.desc}  </p></div>
  ${i.name === 'AdnPDP' || i.name === 'AdnADP' ? `<p class="efb fs-7 text-muted efb-addon-replaced" data-addon="${i.name}"><i class="efb bi-info-circle mx-1" aria-hidden="true"></i>${efb_var.text.cal_addon_replaced || 'Replaced by the Date (advanced) field, which has every calendar without this add-on. Fields that use it keep working.'}</p>` : ''}
  ${versionNote}
  <a id="${i.name}" data-vrequired="${i.v_required}"${versionNote ? ` aria-describedby="efb-addon-ver-${i.name}"` : ''} class="efb float-end btn addons mb-1 efb ${colorNtn} btn-lg float-end btn-r" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onClick="${funNtn}"><i class="efb ${iconNtn} mx-1"></i>${nameNtn}</b></a>${removeAlso}
  ${efb_addon_help_link_efb(i)}
  </div></div></div>`
}
/* HELP-01: the Help link of an add-on card: the add-on's own page (efb_var.addon_catalog[code].help) in a new tab, or
   nothing at all when it has none (owner decision 8: no documentation index). A real link: it opened two tabs before (its
   onclick and the page's ec-efb "links" handler), and screen readers hear which add-on and that a tab opens. */
function efb_addon_help_link_efb(i) {
  const url = i && i.name ? efb_help_url_efb(i.name) : '';
  if (!url) return '';
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const dec = (v) => { const d = document.createElement('textarea'); d.innerHTML = String(v == null ? '' : v); return d.value; };
  const t = (typeof efb_var !== 'undefined' && efb_var.text) || {};
  return `<a class="efb float-end btn mx-1 efb rounded-pill border-danger text-danger efb-addon-help" href="${esc(url)}" target="_blank" rel="noopener noreferrer" data-addon="${esc(i.name)}"><i class="efb bi-question-circle mx-1" aria-hidden="true"></i>${esc(dec(t.help || 'Help'))}<span class="efb visually-hidden"> ${esc(dec(i.title || ''))} ${esc(dec(t.upgNewTab || '(opens in a new tab)'))}</span></a>`;
}
/* F18: the gem of a locked control. feature: a registry key ('setting:email_sub', 'addon:AdnSS', …);
   the dialog it opens names that feature and its plan. opts: fallback (level without the registry),
   resume, label, origin. A number (1 Pro, 3 Free Plus) is still accepted from old callers. The gem
   carries data-efb-lock so a plan change in the page removes it (efb_unlock_dom_efb). */
const efb_js_literal_efb = (v) => {
  if (Array.isArray(v)) return '[' + v.map(efb_js_literal_efb).join(', ') + ']';
  if (v && typeof v === 'object') return '{' + Object.keys(v).map((k) => k + ':' + efb_js_literal_efb(v[k])).join(', ') + '}';
  if (typeof v === 'number' || typeof v === 'boolean') return String(v);
  // Written inside onclick="…": quotes, backslashes, markup and line breaks are dropped, letters of any script kept.
  return "'" + String(v === undefined || v === null ? '' : v).replace(/[\\'"<>&`\r\n]/g, '') + "'";
};
funProEfb=(feature = 1, opts = {})=>{
  if (typeof feature === 'number' || /^\d+$/.test(String(feature))) {
    opts = Object.assign({ required: Number(feature) === 3 ? 'free_plus' : 'pro' }, opts);
    feature = 'generic';
  }
  const o = Object.assign({ feature: feature, origin: opts.origin || 'form_settings' }, opts);
  const call = `efb_upgrade_prompt_efb(${efb_js_literal_efb(o).slice(0, -1)}, opener:this})`;
  const need = typeof efb_feature_required_efb === 'function' ? efb_feature_required_efb(feature, o.required || o.fallback) : (o.required || o.fallback || 'pro');
  const tip = need === 'pro' ? (efb_var.text.upgTipPro || efb_var.text.fieldAvailableInProversion) : (efb_var.text.upgTipFreePlus || efb_var.text.fieldAvailableInProversion);
  return `<div class="efb  pro-card" data-efb-lock="${feature}"><a type="button" role="button" tabindex="0" onclick="${call}" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" class="efb pro-version-efb" data-bs-toggle="tooltip" data-bs-placement="top" title="${tip}" data-original-title="${tip}" aria-label="${tip}"><i class="efb  bi-gem text-light" aria-hidden="true"></i></a></div>`}
const boxs_efb = [
  { id: 'form', title: efb_var.text.newForm, desc: efb_var.text.createBlankMultistepsForm, status: true, icon: 'bi-check2-square', tag: 'all new', pro: false },
  { id: 'contact', title: efb_var.text.contactusForm, desc: efb_var.text.createContactusForm, status: true, icon: 'bi-envelope', tag: 'all contactUs', pro: false },
  { id: 'payment', title: efb_var.text.paymentform, desc: efb_var.text.createPaymentForm, status: true, icon: 'bi-wallet-fill', tag: 'all payment new', pro: true },
  { id: 'support', title: efb_var.text.supportForm, desc: efb_var.text.createSupportForm, status: true, icon: 'bi-shield-check', tag: 'all support', pro: false },
  { id: 'survey', title: efb_var.text.survey, desc: efb_var.text.createsurveyForm, status: true, icon: 'bi-bar-chart-line', tag: 'all survey', pro: false },
  { id: 'contactTemplate', title: efb_var.text.contactusTemplate, desc: efb_var.text.createContactusForm, status: true, icon: 'bi-envelope', tag: 'all contactUs', pro: false },
  { id: 'curvedContactTemplate', title: efb_var.text.tplCurvedContact, desc: efb_var.text.createContactusForm, status: true, icon: 'bi-envelope', tag: 'all contactUs', pro: false },
  { id: 'multipleStepContactTemplate', title: efb_var.text.tplStepsContact, desc: efb_var.text.createContactusForm, status: true, icon: 'bi-envelope', tag: 'all contactUs', pro: false },
  { id: 'privateContactTemplate', title: efb_var.text.tplPrivateContact, desc: efb_var.text.createContactusForm, status: true, icon: 'bi-envelope', tag: 'all contactUs', pro: false },
  { id: 'customerFeedback', title: efb_var.text.customerFeedback, desc: efb_var.text.createSupportForm, status: true, icon: 'bi-shield-check', tag: 'all support', pro: false },
  { id: 'supportTicketForm', title: efb_var.text.supportTicketF, desc: efb_var.text.createSupportForm, status: true, icon: 'bi-shield-check', tag: 'all support', pro: false },
  { id: 'orderForm', title: efb_var.text.tplOrderPay, desc: efb_var.text.purchaseOrder, status: true, icon: 'bi-bag', tag: 'all payment', pro: true },
  { id: 'register', title: efb_var.text.registerForm, desc: efb_var.text.createRegistrationForm, status: true, icon: 'bi-person-plus', tag: 'all signInUp', pro: false },
  { id: 'login', title: efb_var.text.loginForm, desc: efb_var.text.createLoginForm, status: true, icon: 'bi-box-arrow-in-right', tag: 'all signInUp', pro: false },
  { id: 'subscription', title: efb_var.text.subscriptionForm, desc: efb_var.text.createnewsletterForm, status: true, icon: 'bi-bell', tag: 'all', pro: false },
  { id: 'quoteForm', title: efb_var.text.quoteFormT, desc: efb_var.text.quoteFormD, status: true, icon: 'bi-receipt', tag: 'all contactUs', pro: false },
  { id: 'customOrderForm', title: efb_var.text.customOrderFormT, desc: efb_var.text.customOrderFormD, status: true, icon: 'bi-cart3', tag: 'all payment', pro: false },
  { id: 'jobApplicationForm', title: efb_var.text.jobApplicationFormT, desc: efb_var.text.jobApplicationFormD, status: true, icon: 'bi-person-badge', tag: 'all', pro: false },
  { id: 'rentCarForm', title: efb_var.text.rentCarFormT, desc: efb_var.text.rentCarFormD, status: true, icon: 'bi-car-front', tag: 'all', pro: false },
  { id: 'salonConsultationForm', title: efb_var.text.salonConsultationFormT, desc: efb_var.text.salonConsultationFormD, status: true, icon: 'bi-scissors', tag: 'all', pro: false },
  { id: 'graphicDesignOrderForm', title: efb_var.text.graphicDesignOrderFormT, desc: efb_var.text.graphicDesignOrderFormD, status: true, icon: 'bi-palette', tag: 'all', pro: false },
  { id: 'sampleCvForm', title: efb_var.text.sampleCvFormT, desc: efb_var.text.sampleCvFormD, status: true, icon: 'bi-file-earmark-person', tag: 'all', pro: false },
  { id: 'videographyBriefForm', title: efb_var.text.videographyBriefFormT, desc: efb_var.text.videographyBriefFormD, status: true, icon: 'bi-camera-video', tag: 'all', pro: false },
  { id: 'partyInviteForm', title: efb_var.text.partyInviteFormT, desc: efb_var.text.partyInviteFormD, status: true, icon: 'bi-envelope-open', tag: 'all', pro: false },
  { id: 'eventRegistrationForm', title: efb_var.text.eventRegistrationFormT, desc: efb_var.text.eventRegistrationFormD, status: true, icon: 'bi-calendar-event', tag: 'all', pro: false },
  { id: 'storeSurveyForm', title: efb_var.text.storeSurveyFormT, desc: efb_var.text.storeSurveyFormD, status: true, icon: 'bi-shop', tag: 'all survey', pro: false },
  { id: 'voterSurveyForm', title: efb_var.text.voterSurveyFormT, desc: efb_var.text.voterSurveyFormD, status: true, icon: 'bi-clipboard-data', tag: 'all survey', pro: false },
  { id: 'signupForm', title: efb_var.text.signupFormT, desc: efb_var.text.signupFormD, status: true, icon: 'bi-person-plus', tag: 'all payment', pro: true },
  { id: 'sportsLeagueForm', title: efb_var.text.sportsLeagueFormT, desc: efb_var.text.sportsLeagueFormD, status: true, icon: 'bi-trophy', tag: 'all', pro: false },
  { id: 'summerReadingForm', title: efb_var.text.summerReadingFormT, desc: efb_var.text.summerReadingFormD, status: true, icon: 'bi-book', tag: 'all', pro: false },
  { id: 'childrenLibraryCardForm', title: efb_var.text.childrenLibraryCardFormT, desc: efb_var.text.childrenLibraryCardFormD, status: true, icon: 'bi-journal-bookmark', tag: 'all', pro: false },
  { id: 'employeeSuggestionForm', title: efb_var.text.employeeSuggestionFormT, desc: efb_var.text.employeeSuggestionFormD, status: true, icon: 'bi-lightbulb', tag: 'all', pro: false },
  { id: 'bookClubForm', title: efb_var.text.bookClubFormT, desc: efb_var.text.bookClubFormD, status: true, icon: 'bi-book', tag: 'all', pro: false },
]
let tag_efb=[];
/* F18: may this site's plan create a Pro-marked template now? The registry decides (template:payment,
   Free Plus); without it the old rule (locked on Free only). Lapsed Pro and "no plan yet" are locked too. */
function efb_template_plan_ok_efb(i) {
  if (!i || i.pro != true) return true;
  if (typeof efb_feature_plan_ok_efb === 'function' && typeof efb_feature_entry_efb === 'function' && efb_feature_entry_efb('template:payment')) return efb_feature_plan_ok_efb('template:payment');
  return Number(setting_emsFormBuilder.package_type) != 2;
}

function add_dasboard_emsFormBuilder() {

  let value = `<!-- boxs -->`;
  for (let i of boxs_efb) {

    value += createCardFormEfb(i)
  }
  let cardtitles = `<!-- card titles -->`;
  for (let i of tag_efb) {
    cardtitles += `
    <li class="efb efb-col-3 col-lg-1 col-md-2 col-sm-2 col-sx-3 mb-2 py-2 m-1 p-0 text-center">
      <a class="efb nav-link m-0 p-0 cat fs-6  ${i} ${i=='all' ? 'active' :''}" aria-current="page" onclick="funUpdateLisetcardTitleEfb('${i}')" role="button">${efb_var.text[i]}</a>
    </li>
    `
  }

 cardtitles = `
    <ul class="efb mt-4 mb-3 p-0 justify-content-center row d-none d-md-flex" id="listCardTitleEfb">${cardtitles}
    </ul>
    `

  document.getElementById('tab_container_efb').innerHTML = `

          ${head_introduce_efb('create')}
          <section id="content-efb">
          ${!mobile_view_efb ? `<img src="${efb_var.images.title}" alt="" class="efb ${efb_var.rtl == 1 ? "right_circle-efb" : "left_circle-efb"}"><h4 class="efb title-holder efb fs-4"><img src="${efb_var.images.title}" alt="" class="efb title efb create"><i class="efb  bi-arrow-down-circle title-icon mx-1 fs-4"></i>${efb_var.text.forms}</h4>` : ''}
          <div class="efb d-flex justify-content-center ">
            <input type="text" placeholder="${efb_var.text.search}" id="findCardFormEFB" class="efb fs-6 search-form-control rounded-4 efb mx-2"> <a class="efb btn efb btn-outline-pink mx-1" onclick="FunfindCardFormEFB()" >${efb_var.text.search}</a>

          </div
            <div class="efb row">
            ${cardtitles}
            <div class="efb  row row-cols-1 row-cols-md-3 g-4" id="listFormCardsEFB">${value}</div></div>
            </section>`

  let newform_ = document.getElementsByClassName("efbCreateNewForm")
  for (const n of newform_) {
    n.addEventListener("click", (e) => {
      form_type_emsFormBuilder = n.id;

      create_form_by_type_emsfb(n.id, 'npreview');
    })
  }
  newform_ = document.getElementsByClassName("efbPreviewForm")
  for (const n of newform_) {
    n.addEventListener("click", (e) => {
      form_type_emsFormBuilder = n.id;
      create_form_by_type_emsfb(n.id, 'preview');
    })
  }

}
/**
 * Wrap every occurrence of `term` inside `text` with a highlight <mark>.
 * The term is regex-escaped so special characters are matched literally.
 * Self-contained here because list_form-efb.js (which owns a similar helper)
 * is not enqueued on the add-ons page.
 */
function efb_highlight_match_efb(text, term) {
  if (text == null || !term || String(term).trim() === '') return text;
  const safe = String(term).trim().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const regex = new RegExp(`(${safe})`, 'gi');
  return String(text).replace(regex, '<mark class="efb search-highlight">$1</mark>');
}

/**
 * Resolve an add-on list item into a display object with translated
 * title/desc. Mirrors the resolution used on first render so that searching
 * works against the visible text, not the raw translation keys.
 */
function efb_resolve_addon_display_efb(i) {
  let title = i.title;
  let desc = i.desc;
  if (title.trim().split(/\s+/).length === 1) {
    // A one-word title is a phrase key; a one-word product name stays as it is (QA3-007).
    title = efb_var.text[title] || title;
    desc = efb_var.text[desc] || desc;
  }
  return { 'name': i.name, 'id': i.id, 'tag': i.tag, 'icon': i.icon,
           'title': title, 'desc': desc, 'v_required': i.v_required, 'pro': i.pro };
}

/**
 * Build the add-on cards HTML, optionally filtered by a search term.
 * When a term is given, the matching words in the title/description are
 * highlighted. Returns { html, count }.
 */
function efb_build_addon_cards_efb(searchTerm) {
  const term = (searchTerm || '').trim().toLowerCase();
  let value = `<!-- boxs -->`;
  let count = 0;

  for (let i of fun_get_addons_efb_admin()) {
    if (!efb_addon_card_listed_efb(i)) continue;

    const v = efb_resolve_addon_display_efb(i);

    if (term !== '') {
      const haystack = `${v.title} ${v.desc} ${v.tag}`.toLowerCase();
      if (haystack.indexOf(term) === -1) continue;

      v.title = efb_highlight_match_efb(v.title, searchTerm.trim());
      v.desc = efb_highlight_match_efb(v.desc, searchTerm.trim());
    }

    count++;
    value += createCardAddoneEfb(v);
  }

  return { html: value, count: count };
}

/**
 * Whether the Add-ons page lists this add-on's card. Persia Pay is offered on fa_IR sites only, but once it is installed
 * its card stays on a site in any language, so its Update and Remove are never out of reach (QA r14 A3).
 */
function efb_addon_card_listed_efb(i) {
  if (!i || i.state != true) return false;
  if (i.name !== 'AdnPPF') return true;
  const ev = (typeof efb_var !== 'undefined' && efb_var) || {};
  return ev.language == 'fa_IR' || !!(ev.setting && ev.setting.AdnPPF == 1);
}

/**
 * (Re)attach click handlers for cards rendered inside the add-ons page.
 */
function efb_attach_addon_card_events_efb() {
  let newform_ = document.getElementsByClassName("efbCreateNewForm");
  for (const n of newform_) {
    n.addEventListener("click", (e) => {
      form_type_emsFormBuilder = n.id;
      create_form_by_type_emsfb(n.id, 'npreview');
    });
  }
  newform_ = document.getElementsByClassName("efbPreviewForm");
  for (const n of newform_) {
    n.addEventListener("click", (e) => {
      form_type_emsFormBuilder = n.id;
      create_form_by_type_emsfb(n.id, 'preview');
    });
  }
}

function add_addons_emsFormBuilder() {

  const built = efb_build_addon_cards_efb('');

  let cardtitles = `<!-- card titles -->`;

 cardtitles = `
    <ul class="efb mt-4 mb-3 p-0 d-flex justify-content-center row" id="listCardTitleEfb">${cardtitles}
    </ul>
    `

  document.getElementById('tab_container_efb').innerHTML = `

          ${head_introduce_efb('create')}
          <section id="content-efb">
          ${!mobile_view_efb ? `<h4 class="efb  mb-0 title-holder fs-4 efb"><img src="${efb_var.images.title}" alt="" class="efb title efb create"><i class="efb  bi-plus-circle title-icon fs-4 mx-1"></i>${efb_var.text.addons}</h4>` : ''}

          <div class="efb d-flex justify-content-center align-items-center flex-wrap my-3 gap-2" id="addonSearchWrapEFB">
            <input type="text" placeholder="${efb_var.text.search} &hellip;" id="findCardAddonEFB" autocomplete="off" aria-label="${efb_var.text.search}"
              class="efb fs-6 search-form-control rounded-4 efb addon-search-input-efb mx-2"
              oninput="FunfindCardAddonEFB()" onkeydown="if(event.key==='Enter'){event.preventDefault();FunfindCardAddonEFB();}">
            <button type="button" class="efb btn efb btn-outline-pink mx-1" id="addonSearchBtnEFB" onclick="FunfindCardAddonEFB()"><i class="efb bi-search mx-1" aria-hidden="true"></i>${efb_var.text.search}</button>
            <button type="button" class="efb btn efb btn-sm addon-search-clear-efb mx-1" id="addonSearchClearEFB" style="display:none;" onclick="efb_clear_addon_search_efb()" aria-label="${efb_var.text.clear || 'Clear'}"><i class="efb bi-x-lg mx-1" aria-hidden="true"></i></button>
            <span id="addonSearchCountEFB" class="search-results-badge mx-1" style="display:none;"></span>
          </div>

            <div class="efb row">
            ${cardtitles}
            <div class="efb  row row-cols-1 mt-0 row-cols-md-3 g-4" id="listFormCardsEFB">${built.html}</div></div>
            </section>`

  efb_attach_addon_card_events_efb();

}

function FunfindCardFormEFB() {
  let cards = [];
  const v = document.getElementById('findCardFormEFB').value.toLowerCase();
  document.getElementById('listFormCardsEFB').innerHTML = ''
  for (let row of boxs_efb) {
    if (row["title"].toLowerCase().includes(v) == true || row["desc"].toLowerCase().includes(v) == true) { cards.push(row); }
  }
  let result = '<!--Search-->'
  for (let c of cards) { result += createCardFormEfb(c); }
  if (result == "'<!--Search-->'") result = "NotingFound";
  document.getElementById("listFormCardsEFB").innerHTML = result;

  let newform_ = document.getElementsByClassName("efbCreateNewForm")
  for (const n of newform_) {
    n.addEventListener("click", (e) => {
      form_type_emsFormBuilder = n.id;
      create_form_by_type_emsfb(n.id, 'npreview');
    })
  }
}
function FunfindCardAddonEFB() {
  const input = document.getElementById('findCardAddonEFB');
  const term = input ? input.value.trim() : '';

  const built = efb_build_addon_cards_efb(term);
  const list = document.getElementById('listFormCardsEFB');
  if (!list) return;

  if (built.count === 0) {
    const safeTerm = term.replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const label = term !== '' ? ` "${safeTerm}"` : '';
    const notFoundText = efb_var.text.noResultsFound || efb_var.text.notFound || 'No results found';
    list.innerHTML = `
      <div class="efb col-12 text-center text-darkb efb my-5" id="addonNoResultEFB">
        <div class="efb bi-emoji-frown" style="font-size:2.6rem;color:#b9b9c9;"></div>
        <p class="efb fs-5 mt-2 mb-0">${notFoundText}${label}</p>
      </div>`;
  } else {
    list.innerHTML = built.html;
  }

  const badge = document.getElementById('addonSearchCountEFB');
  if (badge) {
    if (term === '') {
      badge.style.display = 'none';
      badge.textContent = '';
    } else {
      const unit = built.count === 1 ? (efb_var.text.result || 'result') : (efb_var.text.results || 'results');
      badge.style.display = 'inline-block';
      badge.textContent = `${built.count} ${unit}`;
    }
  }

  const clearBtn = document.getElementById('addonSearchClearEFB');
  if (clearBtn) clearBtn.style.display = term === '' ? 'none' : 'inline-block';

  efb_attach_addon_card_events_efb();
}

function efb_clear_addon_search_efb() {
  const input = document.getElementById('findCardAddonEFB');
  if (input) input.value = '';
  FunfindCardAddonEFB();
  if (input) input.focus();
}

function create_form_by_type_emsfb(id, s) {

  state_page_efb = 'create';
  efb_draft_new_efb(); // another piece of work: a draft of an earlier one stays
  // and a new form, also when a stored one was on the screen before: Save must never write it over that one
  state_check_ws_p = 1;
  form_ID_emsFormBuilder = 0;
  window.efb_base_hash_efb = '';
  const adminEmail = efb_var.setting.emailSupporter  ;
  const smail =adminEmail!=''  ? true :false
  sessionStorage.removeItem('valj_efb');
  if (s != "pre") {
    document.getElementById('header-efb').innerHTML = ``;
    document.getElementById('content-efb').innerHTML = ``;
  }
  const label_align = efb_var.rtl == 1 ? 'txt-right' : 'txt-left'

  if (id === "form") {
    form_type_emsFormBuilder = "form";
    valj_efb = [];

  } else if (id === "contact") {
    form_type_emsFormBuilder = "form";
    const json = [{ "type": "form", "steps": 1, "formName": efb_var.text.contactUs, "email":adminEmail, 'sendEmail': smail, "trackingCode": true, "EfbVersion": 2, "button_single_text": efb_var.text.submit, "button_color": "btn-primary", "icon": "bXXX", "button_Next_text": efb_var.text.next, "button_Previous_text": efb_var.text.previous, "button_Next_icon": "bi-chevron-right", "button_Previous_icon": "bi-chevron-left", "button_state": "single",  "label_text_color": "text-light", "el_text_color": "text-light", "message_text_color": "text-muted", "icon_color": "text-light", "el_height": "h-l-efb", "email_to": "2jpzt59do", "show_icon": false, "show_pro_bar": false, "steps_ui": 2, "captcha": false, "thank_you":"msg", "thank_you_message": textThankUEFB(), "email_temp": "", "stateForm": false, "dShowBg": true },
    { "id_": "1", "type": "step", "dataId": "1", "classes": "", "id": "1", "name": efb_var.text.contactusForm, "icon": "bi-chat-right-fill", "step": 1, "amount": 2, "EfbVersion": 2, "message": "", "label_text_size": "fs-5",  "el_text_size": "fs-5",  "label_text_color": "text-muted", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "icon_color": "text-danger", "visible": 1 },
    { "id_": "uoghulv7f", "dataId": "uoghulv7f-id", "type": "text", "placeholder": efb_var.text.firstName, "value": "", "size": "50", "message": "", "id": "", "classes": "", "name": efb_var.text.firstName, "required": true, "amount": 3, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "xzdeosw2q", "dataId": "xzdeosw2q-id", "type": "text", "placeholder": efb_var.text.lastName, "value": "", "size": "50", "message": "", "id": "", "classes": "", "name": efb_var.text.lastName, "required": true, "amount": 5, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "2jpzt59do", "dataId": "2jpzt59do-id", "type": "email", "placeholder": efb_var.text.email, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.email, "required": true, "amount": 6, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false , "noti":1},
    { "id_": "dvgl7nfn0", "dataId": "dvgl7nfn0-id", "type": "textarea", "placeholder": efb_var.text.enterYourMessage, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.message, "required": true, "amount": 7, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false }]
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "contactTemplate") {
    form_type_emsFormBuilder = "form";
    const json = contact_us_template_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "multipleStepContactTemplate") {
    form_type_emsFormBuilder = "form";
    const json = multiple_step_ontact_us_template_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "privateContactTemplate") {
    form_type_emsFormBuilder = "form";
    const json = private_contact_us_template_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "curvedContactTemplate") {
    form_type_emsFormBuilder = "form";
    const json = curved_contact_us_template_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "register") {
    form_type_emsFormBuilder = "register";
    json = [{ "type": "register", "steps": 1, "formName": efb_var.text.register, "email": "", "trackingCode": "", "EfbVersion": 2, "button_single_text": efb_var.text.register, "button_color": "btn-primary", "icon": "bXXX", "button_Next_text": efb_var.text.next, "button_Previous_text": efb_var.text.previous, "button_Next_icon": "bi-chevron-right", "button_Previous_icon": "bi-chevron-left", "button_state": "single",  "label_text_color": "text-light", "el_text_color": "text-light", "message_text_color": "text-muted", "icon_color": "text-light", "el_height": "h-d-efb", "email_to": "emailRegisterEFB", "show_icon": false, "show_pro_bar": false, "steps_ui": 2, "captcha": false, "private": false, "thank_you":"msg", "thank_you_message":textThankUEFB('register'), "email_temp": "", "stateForm": false },
    { "id_": "1", "type": "step", "dataId": "1", "classes": "", "id": "1", "name": efb_var.text.registerForm, "icon": "bi-box-arrow-in-right", "step": 1, "amount": 2, "EfbVersion": 2, "message": "", "label_text_size": "fs-5",  "el_text_size": "fs-5",  "label_text_color": "text-darkb", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "icon_color": "text-danger", "visible": 1 },
    { "id_": "usernameRegisterEFB", "dataId": "usernameRegisterEFB-id", "type": "text", "placeholder": efb_var.text.username, "value": "", "size": 100, "message": "", "id": "", "classes": "", "name": efb_var.text.username, "required": true, "amount": 3, "step": 1,  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "passwordRegisterEFB", "dataId": "passwordRegisterEFB-id", "type": "password", "placeholder": efb_var.text.password, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.password, "required": true, "amount": 5, "step": 1,  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "emailRegisterEFB", "dataId": "emailRegisterEFB-id", "type": "email", "placeholder": efb_var.text.email, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.email, "required": true, "amount": 9, "step": 1,  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false , "noti":1 }]
    valj_efb = json;
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
  } else if (id === "login") {
    form_type_emsFormBuilder = "login";
    json = [{ "type": "login", "steps": 1, "formName": efb_var.text.login, "email": "", "trackingCode": "", "EfbVersion": 2, "button_single_text": efb_var.text.login, "button_color": "btn-darkb", "icon": "bXXX", "button_Next_text": efb_var.text.next, "button_Previous_text": efb_var.text.previous, "button_Next_icon": "bi-chevron-right", "button_Previous_icon": "bi-chevron-left", "button_state": "single",  "label_text_color": "text-light", "el_text_color": "text-light", "message_text_color": "text-muted", "icon_color": "text-light", "el_height": "h-d-efb", "email_to": false, "show_icon": false, "show_pro_bar": false, "steps_ui": 2, "captcha": false, "private": false, "thank_you":"msg", "thank_you_message": textThankUEFB(), "email_temp": "", "stateForm": false },
    { "id_": "1", "type": "step", "dataId": "1", "classes": "", "id": "1", "name": efb_var.text.loginForm, "icon": "bi-box-arrow-in-right", "step": 1, "amount": 1, "EfbVersion": 2, "message": "", "label_text_size": "fs-5",  "el_text_size": "fs-5",  "label_text_color": "text-darkb", "el_text_color": "text-labelEfb", "message_text_color": "text-dark", "icon_color": "text-danger", "visible": 1 },
    { "id_": "emaillogin", "dataId": "emaillogin-id", "type": "text", "placeholder": efb_var.text.emailOrUsername, "value": "", "size": 100, "message": "", "id": "", "classes": "", "name": efb_var.text.emailOrUsername, "required": true, "amount": 3, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "passwordlogin", "dataId": "passwordlogin-id", "type": "password", "placeholder": efb_var.text.password, "value": "", "size": 100, "message": "", "id": "", "classes": "", "name": efb_var.text.password, "required": true, "amount": 5, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false }]
    valj_efb = json;

    sessionStorage.setItem('valj_efb', JSON.stringify(json))
  } else if (id === "support") {
    form_type_emsFormBuilder = "form";
    const json = [{ "type": "form", "steps": 1, "formName": efb_var.text.support, "email":adminEmail, 'sendEmail': smail, "trackingCode": true, "EfbVersion": 2, "button_single_text": efb_var.text.submit, "button_color": "btn-primary", "icon": "bXXX", "button_Next_text": efb_var.text.next, "button_Previous_text": efb_var.text.previous, "button_Next_icon": "bi-chevron-right", "button_Previous_icon": "bi-chevron-left", "button_state": "single",  "label_text_color": "text-light", "el_text_color": "text-light", "message_text_color": "text-muted", "icon_color": "text-light", "el_height": "h-l-efb", "email_to": "qas87uoct", "show_icon": false, "show_pro_bar": false, "steps_ui": 2, "captcha": false, "thank_you":"msg", "thank_you_message": textThankUEFB(), "email_temp": "", "stateForm": false, "dShowBg": true },
    { "id_": "1", "type": "step", "dataId": "1", "classes": "", "id": "1", "name": efb_var.text.support, "icon": "bi-ui-checks-grid", "step": "1", "amount": 1, "EfbVersion": 2, "message": "", "label_text_size": "fs-5",  "el_text_size": "fs-5",  "label_text_color": "text-dark", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "icon_color": "text-danger", "visible": 1 },
    { "id_": "rhglopgi8", "dataId": "rhglopgi8-id", "type": "select", "placeholder": efb_var.text.select, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.howCanWeHelpYou, "required": true, "amount": 2, "step": "1",  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-l-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "b2xssuo2w", "dataId": "b2xssuo2w-id", "parent": "rhglopgi8", "type": "option", "value": efb_var.text.accountingQuestion, "id_op": "n470h48lg", "step": "1", "amount": 3 },
    { "id_": "zu7f5aeob", "dataId": "zu7f5aeob-id", "parent": "rhglopgi8", "type": "option", "value": efb_var.text.technicalQuestion, "id_op": "zu7f5aeob", "step": "1", "amount": 4 },
    { "id_": "jv1l79ir1", "dataId": "jv1l79ir1-id", "parent": "rhglopgi8", "type": "option", "value": efb_var.text.optionGeneralQuestion, "id_op": "jv1l79ir1", "step": "1", "amount": 5 },
    { "id_": "59c0hfpyo", "dataId": "59c0hfpyo-id", "type": "text", "placeholder": efb_var.text.subject, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.subject, "required": 0, "amount": 6, "step": "1",  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-l-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "qas87uoct", "dataId": "qas87uoct-id", "type": "email", "placeholder": efb_var.text.email, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.email, "required": true, "amount": 10, "step": "1",  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-l-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false, "noti":1 },
    { "id_": "cqwh8eobv", "dataId": "cqwh8eobv-id", "type": "textarea", "placeholder": efb_var.text.message, "value": "", "size": "100", "message": "", "id": "", "classes": "", "name": efb_var.text.message, "required": true, "amount": 8, "step": 1,  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-l-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": pro_efb }]
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "supportTicketForm") {
    form_type_emsFormBuilder = "form";
    const json = support_ticket_form_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "orderForm") {
    form_type_emsFormBuilder = "payment";
    const json = order_payment_form_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "customerFeedback") {
    form_type_emsFormBuilder = "form";
    const json = customer_feedback_efb()
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id === "subscription") {
    form_type_emsFormBuilder = "subscribe";
    const json =
      [{ "type": "subscribe", "steps": 1, "formName": efb_var.text.subscribe, "email":'', 'sendEmail': smail, "trackingCode": "", "EfbVersion": 2, "button_single_text": efb_var.text.subscribe, "button_color": "btn-primary", "icon": "bXXX", "button_Next_text": efb_var.text.next, "button_Previous_text": efb_var.text.previous, "button_Next_icon": "bi-chevron-right", "button_Previous_icon": "bi-chevron-left", "button_state": "single",  "label_text_color": "text-light", "el_text_color": "text-light", "message_text_color": "text-muted", "icon_color": "text-light", "el_height": "h-d-efb", "email_to": "82i3wedt1", "show_icon": false, "show_pro_bar": false, "steps_ui": 2, "captcha": false, "private": false, "thank_you":"msg", "thank_you_message": textThankUEFB(), "email_temp": "", "stateForm": false, "dShowBg": true },
      { "id_": "1", "type": "step", "dataId": "1", "classes": "", "id": "1", "name": "", "icon": "bi-check2-square", "step": 1, "amount": 2, "EfbVersion": 2, "message": "", "label_text_size": "fs-5",  "el_text_size": "fs-5",  "label_text_color": "text-darkb", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "icon_color": "text-danger", "visible": 1 },
      { "id_": "janf5eutd", "dataId": "janf5eutd-id", "type": "text", "placeholder": efb_var.text.name, "value": "", "size": "50", "message": "", "id": "", "classes": "", "name": efb_var.text.name, "required": true, "amount": 3, "step": 1,  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-l-efb", "label_align": "txt-center", "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
      { "id_": "82i3wedt1", "dataId": "82i3wedt1-id", "type": "email", "placeholder": efb_var.text.email, "value": "", "size": "50", "message": "", "id": "", "classes": "", "name": efb_var.text.email, "required": true, "amount": 5, "step": 1,  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-l-efb", "label_align": "txt-center", "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false , 'noti':1 }]
    sessionStorage.setItem('valj_efb', JSON.stringify(json))
    valj_efb = json;
  } else if (id == "survey") {
    form_type_emsFormBuilder = "survey";
    const json = [{ "type": "survey", "steps": 1, "formName": efb_var.text.survey, "email":'', 'sendEmail': smail, "trackingCode": "", "EfbVersion": 2, "button_single_text": efb_var.text.submit, "button_color": "btn-primary", "icon": "bXXX", "button_Next_text": efb_var.text.next, "button_Previous_text": efb_var.text.previous, "button_Next_icon": "bi-chevron-right", "button_Previous_icon": "bi-chevron-left", "button_state": "single",  "label_text_color": "text-light", "el_text_color": "text-light", "message_text_color": "text-muted", "icon_color": "text-light", "el_height": "h-l-efb", "email_to": false, "show_icon": false, "show_pro_bar": false, "steps_ui": 2, "captcha": false, "private": false, "thank_you":"msg", "thank_you_message": textThankUEFB('"survey"'), "email_temp": "", "stateForm": false },
    { "id_": "1", "type": "step", "dataId": "1", "classes": "", "id": "1", "name": efb_var.text.survey, "icon": "bi-clipboard-data", "step": "1", "amount": 1, "EfbVersion": 2, "message": "", "label_text_size": "fs-5",  "el_text_size": "fs-5",  "label_text_color": "text-darkb", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "icon_color": "text-danger", "visible": 1 },
    { "id_": "6af03cgwb", "dataId": "6af03cgwb-id", "type": "select", "placeholder": efb_var.text.select, "value": "", "size": 100, "message": "", "id": "", "classes": "", "name": efbTplT("tplFavoriteFood"), "required": true, "amount": 2, "step": "1",  "label_text_size": "fs-6", "label_position": "up",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "wxgt1tvri", "dataId": "wxgt1tvri-id", "parent": "6af03cgwb", "type": "option", "value": efb_var.text.optionPasta, "id_op": "n9r68xhl1", "step": "1", "amount": 3 },
    { "id_": "khp0a798x", "dataId": "khp0a798x-id", "parent": "6af03cgwb", "type": "option", "value": efb_var.text.optionPizza, "id_op": "khp0a798x", "step": "1", "amount": 4 },
    { "id_": "6x1lv1ufx", "dataId": "6x1lv1ufx-id", "parent": "6af03cgwb", "type": "option", "value": efb_var.text.optionFishSeafood, "id_op": "6x1lv1ufx", "step": "1", "amount": 5 },
    { "id_": "yythlx4tt", "dataId": "yythlx4tt-id", "parent": "6af03cgwb", "type": "option", "value": efb_var.text.optionVegetables, "id_op": "yythlx4tt", "step": "1", "amount": 6 },
    { "id_": "fe4q562zo", "dataId": "fe4q562zo-id", "type": "checkbox", "placeholder": efb_var.text.checkbox, "value": "", "size": "50", "message": "", "id": "", "classes": "", "name": efbTplT("tplLanguage"), "required": 0, "amount": 7, "step": "1",  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false },
    { "id_": "khd2i7ubz", "dataId": "khd2i7ubz-id", "parent": "fe4q562zo", "type": "option", "value": efb_var.text.optionEnglish, "id_op": "khd2i7ubz", "step": "1", "amount": 8 }, { "id_": "93hao0zca", "dataId": "93hao0zca-id", "parent": "fe4q562zo", "type": "option", "value": efb_var.text.optionFrench, "id_op": "93hao0zca", "step": "1", "amount": 9 }, { "id_": "75bcbj6s1", "dataId": "75bcbj6s1-id", "parent": "fe4q562zo", "type": "option", "value": efb_var.text.optionGerman, "id_op": "75bcbj6s1", "step": "1", "amount": 10 }, { "id_": "lh1csq8mw", "dataId": "lh1csq8mw-id", "parent": "fe4q562zo", "type": "option", "value": efb_var.text.optionRussian, "id_op": "lh1csq8mw", "step": "1", "amount": 11 },
    { "id_": "5gopt8r6b", "dataId": "5gopt8r6b-id", "parent": "fe4q562zo", "type": "option", "value": efb_var.text.optionPortuguese, "id_op": "5gopt8r6b", "step": "1", "amount": 12 }, { "id_": "v57zhziyi", "dataId": "v57zhziyi-id", "parent": "fe4q562zo", "type": "option", "value": efb_var.text.optionHindi, "id_op": "v57zhziyi", "step": "1", "amount": 13 }, { "id_": "16suwyx5m", "dataId": "16suwyx5m-id", "type": "radio", "placeholder": efb_var.text.radiobutton, "value": "", "size": "50", "message": "", "id": "", "classes": "", "name": efbTplT("tplGender"), "required": 0, "amount": 14, "step": "1",  "label_text_size": "fs-6", "label_position": "beside",  "el_text_size": "fs-6", "label_text_color": "text-labelEfb", "el_border_color": "border-d", "el_text_color": "text-labelEfb", "message_text_color": "text-muted", "el_height": "h-d-efb", "label_align": label_align, "message_align": "justify-content-start", "el_align": "justify-content-start", "pro": false }, { "id_": "ha0sfnwbp", "dataId": "ha0sfnwbp-id", "parent": "16suwyx5m", "type": "option", "value": efb_var.text.optionMale, "id_op": "ha0sfnwbp", "step": "1", "amount": 15 }, { "id_": "w3jpyg24h", "dataId": "w3jpyg24h-id", "parent": "16suwyx5m", "type": "option", "value": efb_var.text.optionFemale, "id_op": "w3jpyg24h", "step": "1", "amount": 16 }];
    valueJson_ws_p = json;
    valj_efb = json;

    sessionStorage.setItem('valj_efb', JSON.stringify(json))
  } else if (id == "payment") {

    form_type_emsFormBuilder = "payment";
    valj_efb = [];

  }else if (id == "booking" && typeof efbBookingTemplate === 'function') {
    // SPLIT §9.2: the "Booking form" template is the Booking add-on's (AdnBEF).
    valj_efb = efbBookingTemplate(adminEmail, smail);
    form_type_emsFormBuilder = "form";
    valueJson_ws_p=valj_efb;
  } else if (id == "quoteForm") {
    form_type_emsFormBuilder = "form";
    let json = request_a_quote_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "customOrderForm") {
    form_type_emsFormBuilder = "form";
    let json = custom_order_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "jobApplicationForm") {
    form_type_emsFormBuilder = "form";
    let json = job_application_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "rentCarForm") {
    form_type_emsFormBuilder = "form";
    let json = rent_car_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "salonConsultationForm") {
    form_type_emsFormBuilder = "form";
    let json = salon_consultation_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "graphicDesignOrderForm") {
    form_type_emsFormBuilder = "form";
    let json = graphic_design_order_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "sampleCvForm") {
    form_type_emsFormBuilder = "form";
    let json = sample_cv_application_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "videographyBriefForm") {
    form_type_emsFormBuilder = "form";
    let json = videography_creative_brife_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "partyInviteForm") {
    form_type_emsFormBuilder = "form";
    let json = party_invite_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "eventRegistrationForm") {
    form_type_emsFormBuilder = "form";
    let json = sample_event_registration_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "storeSurveyForm") {
    form_type_emsFormBuilder = "survey";
    let json = StoreExperienceSurveyTemplate_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "voterSurveyForm") {
    form_type_emsFormBuilder = "survey";
    let json = VoterBehaviorSurvey_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "signupForm") {
    form_type_emsFormBuilder = "payment";
    let json = signup_form_template_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "sportsLeagueForm") {
    form_type_emsFormBuilder = "form";
    let json = recreational_Sports_league_signup_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "summerReadingForm") {
    form_type_emsFormBuilder = "form";
    let json = summer_reading_program_signup_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "childrenLibraryCardForm") {
    form_type_emsFormBuilder = "form";
    let json = children_library_card_application_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "employeeSuggestionForm") {
    form_type_emsFormBuilder = "form";
    let json = employee_suggestion_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  } else if (id == "bookClubForm") {
    form_type_emsFormBuilder = "form";
    let json = book_club_suggestion_form_efb();
    sessionStorage.setItem('valj_efb', JSON.stringify(json));
    valj_efb = json;
    valueJson_ws_p = json;
  }

  formName_Efb = form_type_emsFormBuilder
  // F16: a form made from a template gets the keys of a new form too (efb_form_defaults_efb()).
  if (Array.isArray(valj_efb) && valj_efb[0] && valj_efb[0].val_timing === undefined && typeof efbA11yDefaults === 'function') Object.assign(valj_efb[0], efbA11yDefaults(valj_efb[0].steps));
  // R7 C2: a gallery template starts like a blank new form (G3-7): step names and progress bar shown, marker steps_ui 2.
  if (Array.isArray(valj_efb) && valj_efb[0] && valj_efb[0].steps_ui === undefined) Object.assign(valj_efb[0], { show_icon: false, show_pro_bar: false, steps_ui: 2 });
  // 4.4.0: the visitor's confirmation e-mail is on by default (the first e-mail field of the template).
  if (Array.isArray(valj_efb) && valj_efb[0]) efbEmailRecipientDefault(valj_efb);
  // editFormEfb() reads the form back from the session copy: it carries these defaults too.
  if (Array.isArray(valj_efb) && valj_efb.length > 1 && sessionStorage.getItem('valj_efb')) sessionStorage.setItem('valj_efb', JSON.stringify(valj_efb));
  if (s == "npreview") {
    creator_form_builder_Efb();

    if (id != "form" && id != "payment" && id != "smart") { setTimeout(() => { editFormEfb() }, 200) }
  } else if ("pre") {
    previewFormEfb('pre');
  } else {
    previewFormEfb('pc')
  }

}

function head_introduce_efb(state) {

  const link = state == "create" ? '#form' : 'admin.php?page=Emsfb_create'
  let text = `${efb_var.text.efbIsTheUserSentence} ${efb_var.text.efbYouDontNeedAnySentence}`
  let btnSize = mobile_view_efb ? '' : 'btn-lg';
  const domain = efb_var.hasOwnProperty('wsteamDomain') ? 'https://' + efb_var.wsteamDomain +'/price' : 'https://whitestudio.team/#pricing';
  // QA1-015: the Pro box names what Pro adds over Free Plus (the plan registry) and the price from the server.
  const proF = Object.keys((efb_var.capabilities || {}).features || {}).filter((k) => efb_var.capabilities.features[k].package === 'pro' && !efb_var.capabilities.features[k].addon).map((k) => efb_feature_label_efb(k)).filter((l, i, a) => a.indexOf(l) === i).slice(0, 4).join(efb_var.rtl == 1 ? '، ' : ', ');
  const msgpro = efb_var.text.yProFor.replace('%1$s', proF).replace('%2$s', `<span class="efb fw-bold text-pinkEfb">${efb_upg_price_text_efb()}</span>`) + `<br><a href="${efb_var.language == 'fa_IR' ? 'https://easyformbuilder.ir/pricing' : domain}" target="_blank" rel="noopener noreferrer" class="efb fw-bold efb-pro-notice__link">${efb_var.text.viewProF}</a>`;
  let cont = ``;
  let vType = `<div class="efb mx-3 col-lg-4 mt-2 pd-5 col-md-10 col-sm-12 alert alert-light pointer-efb buy-noti efb-pro-notice ec-efb" data-eventform="links" data-linkname="price">
  <div class="efb d-flex align-items-center efb-pro-notice__heading">
    <span class="efb efb-pro-notice__icon"><i class="efb bi-diamond"></i></span>
    <span class="efb efb-pro-notice__title">${efb_var.text.getPro}</span>
  </div>
  <div class="efb efb-pro-notice__body">${msgpro}</div>
  </div>`;
  if(noti_exp_efb!='' && noti_exp_efb!='null'){vType='<div class="efb col-lg-4">'+noti_exp_efb+'</div>';}
  if (state != "create") {
    cont = `
                  <div class="efb clearfix"></div>
                  <p class="efb efb-header-desc efb pb-3 ${mobile_view_efb ? 'fs-7' : 'fs-6'}">${text}</p>

    <div class="efb efb-header-features">
      <span class="efb efb-feature-badge"><i class="efb bi-layers mx-1"></i>${efb_var.text.multiStep}</span>
      <span class="efb efb-feature-badge"><i class="efb bi-code-slash mx-1"></i>${efb_var.text.noCoding}</span>
      <span class="efb efb-feature-badge"><i class="efb bi-arrows-move mx-1"></i>${efb_var.text.dragAndDropBadge}</span>
    </div>

    <div class="efb efb-header-actions">
      <a class="efb btn btn-r btn-primary efb-cta-btn ${btnSize}" href="${link}"><i class="efb bi-plus-circle mx-1"></i>${efb_var.text.createForms}</a>
      <a class="efb btn efb btn-outline-pink efb-cta-btn ${btnSize} ec-efb" data-eventform="links" data-linkname="tutorial"><i class="efb bi-play-circle mx-1"></i>${efb_var.text.tutorial}</a>
    </div>`;
  }
  return `<section id="header-efb" class="efb mx-0 px-0 ${state == "create" ? '' : 'efb-header-card col-12'}">
  <div class="efb row ${mobile_view_efb ? 'mx-2' : 'mx-5'} align-items-center">
              <div class="efb col-lg-7 mt-2 pd-5 col-md-12">
                  <div class="efb efb-header-brand">
                    <img src="${efb_var.images.logo}" alt="" class="efb efb-header-logo ${mobile_view_efb ? 'm-1' : ''} efb">
                    <div class="efb efb-header-brand-text">
                      <h1 class="efb pointer-efb mb-0 efb-header-title ${mobile_view_efb ? 'fs-6' : ''} ec-efb" data-eventform="links" data-linkname="efb">${efb_var.text.easyFormBuilder}</h1>
                      <p class="efb pointer-efb efb-header-subtitle ${mobile_view_efb ? 'fs-7' : 'fs-6'} ec-efb" data-eventform="links" data-linkname="ws">${efb_var.text.byWhiteStudioTeam}</p>
                    </div>
                  </div>
                  ${cont}

              </div>
              ${state == "create" && (efb_var.pro==false || efb_var.pro =='false') ? vType : ''}
              ${(state != "create") ? `<div class="efb col-lg-5 col-md-12 efb-header-img-wrap"><div class="efb efb-hero"><img src="${efb_var.images.head}" alt="" class="efb img-fluid efb-header-img">${['heroForms', 'heroMobile', 'heroRtl'].map((k, i) => `<span class="efb efb-hero-${i}" dir="auto">${efb_var.text[k] || ''}</span>`).join('')}</div></div>` : ''}
    </div>
  </section> `
}

fun_preview_before_efb = (i, s, pro) => {

  valj_efb = [];
  show_modal_efb("", efb_var.text.preview, "bi-check2-circle", "saveLoadingBox", { flow: 'preview' })
  state_modal_show_efb(1);
  if (s == "local") {
    create_form_by_type_emsfb(i, 'pre')
  }
}

switch_color_efb = (color) => {
  let c;
  switch (color) {
    case '#0d6efd': c = "primary"; break;
    case '#198754': c = "success"; break;
    case '#6c757d': c = "secondary"; break;
    case '#ff455f': c = "danger"; break;
    case '#e9c31a': c = "warning"; break;
    case '#31d2f2': c = "info"; break;
    case '#fbfbfb': c = "light"; break;
    case '#202a8d': c = "darkb"; break;
    case '#898aa9': c = "labelEfb"; break;
    case '#ff4b93': c = "pinkEfb"; break;
    case '#ffffff': c = "white"; break;
    case '#212529': c = "dark"; break;
    case '#777777': c = "muted "; break;
    default: c = "colorDEfb-" + color.slice(1);
  }
  return c;
}

ColorNameToHexEfbOfElEfb = (v, i, n) => {
  let r
  let id;
  switch (n) {
    case 'label': id = "style_label_color"; break;
    case 'description': id = "style_message_text_color"; break;
    case 'el': id = "style_el_text_color"; break;
    case 'btn': id = "style_btn_text_color"; break;
    case 'icon': id = "style_icon_color"; break;
    case 'border': id = "style_border_color"; break;
  }
  switch (v) {
    case "primary": r = '#0d6efd'; break;
    case "success": r = '#198754'; break;
    case "secondary": r = '#6c757d'; break;
    case "danger": r = '#ff455f'; break;
    case "warning": r = '#e9c31a'; break;
    case "info": r = '#31d2f2'; break;
    case "light": r = '#fbfbfb'; break;
    case "darkb": r = '#202a8d'; break;
    case "labelEfb": r = '#898aa9'; break;
    case "d": r = '#83859f'; break;
    case "pinkEfb": r = '#ff4b93'; break;
    case "white": r = '#ffffff'; break;
    case "dark": r = '#212529'; break;
    case "muted": r = '#777777'; break;
    case "muted": r = '#777777'; break;
    default:
      const len = `colorDEfb-`.length;
      if (v.includes(`colorDEfb`)) r = "#" + v.slice(len);
  }

  return r;
}

addColorTolistEfb = (color) => {
  const ObColors = document.getElementById('color_list_efb');
  const child = ObColors.childNodes;
  let is_color = false;
  child.forEach((element, key) => {
    if (key != 0 && element.value.includes(color)) is_color = true;
  });
  if (!is_color) { ObColors.innerHTML += `<option name="addUser" value="${color}">` }
}

/* BLD-01: the field settings panel (#sideBoxEfb).
   - Its head: a labelled "Done" (closes the panel: every change is already in the form, the toolbar's Save stores it)
     and a Close icon with a name; the panel is a region named after what it edits ("Edit Field" / "Form Settings").
   - From 992 px it is docked below the builder's toolbar, in the palette's column (the palette is not needed while a
     field is edited, the Elementor pattern): its top is the toolbar's bottom and the toolbar stays on the screen
     (sticky), so Save, Undo and Preview stay visible; the canvas is never covered (it narrows when the panel is wider
     than the palette). Right to left the palette is on the right, and so is the panel.
   - Below 992 px it is a sheet over the content area, under the admin bar (the full width on a phone, AI-8).
   - Esc closes it, and the focus goes back to the field it was opened for (when the focus was in the panel).
   - Closed, it is hidden from the keyboard and screen readers (it kept its controls in the tab order at 0 px wide). */
const EFB_SB_DOCK_MIN = 992;
const EFB_SB_MIN_W = 300;
function efbSbTextEfb(k, fb) {
  try {
    const t = efb_var && efb_var.text && efb_var.text[k];
    if (t) { const d = document.createElement('textarea'); d.innerHTML = String(t); return d.value; }
  } catch (e) { /* no phrases */ }
  return fb;
}
function efbSbEscEfb(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
/* The head: the region's title, Done and Close (replaces the unlabelled ✓ / × of the page's markup; idempotent). */
function efbSbHeadEfb() {
  const box = document.getElementById('sideBoxEfb');
  if (!box) return null;
  // The pages (class-Emsfb-create.php, class-Emsfb-panel.php) print the head; a page without one gets none.
  const head = box.querySelector('.head.sidemenu');
  if (!head) return null;
  if (head.getAttribute('data-efb-sb-head') !== '1') {
    head.setAttribute('data-efb-sb-head', '1');
    head.className = 'efb head sidemenu efb-sb-head bg-light';
    const tip = efbSbTextEfb('sbDoneTip', 'Closes the settings. Your changes are already in the form; Save in the toolbar stores it.');
    const close = efbSbTextEfb('close', 'Close');
    head.innerHTML = `<span class="efb efb-sb-title" id="efbSbTitle"></span>`
      + `<button type="button" class="efb btn efb-sb-done" data-efb-sb="done" aria-describedby="efbSbDoneTip" title="${efbSbEscEfb(tip)}"><i class="efb bi-check2 mx-1" aria-hidden="true"></i>${efbSbEscEfb(efbSbTextEfb('done', 'Done'))}</button>`
      + `<span class="efb visually-hidden" id="efbSbDoneTip">${efbSbEscEfb(tip)}</span>`
      // Still an <a class="BtnSideEfb … text-danger"> (what tests and add-ons click), now with a name and the keyboard.
      + `<a class="efb BtnSideEfb close sidemenu text-danger efb-sb-close" data-efb-sb="close" role="button" tabindex="0" title="${efbSbEscEfb(close)}" aria-label="${efbSbEscEfb(close)}"><i class="efb bi-x-lg" aria-hidden="true"></i></a>`;
    head.addEventListener('click', (ev) => {
      const b = ev.target && ev.target.closest ? ev.target.closest('[data-efb-sb]') : null;
      if (!b) return;
      ev.preventDefault();
      efbSbCloseEfb();
    });
    head.addEventListener('keydown', (ev) => {
      const b = ev.target && ev.target.closest ? ev.target.closest('a[data-efb-sb]') : null;
      if (b && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); efbSbCloseEfb(); }
    });
  }
  if (box.getAttribute('data-efb-sb') !== '1') {
    box.setAttribute('data-efb-sb', '1');
    box.setAttribute('role', 'region');
    box.setAttribute('aria-labelledby', 'efbSbTitle');
    box.addEventListener('keydown', (ev) => {
      if (ev.key !== 'Escape' || ev.isComposing || ev.defaultPrevented || !box.classList.contains('show')) return;
      // A menu open where the focus is (a dropdown, a picker, a list box) closes first; a dialog handles its own Esc.
      const t = ev.target;
      if (t && t.closest && (t.closest('.dropdown-menu.show, .dropdown.show, .bootstrap-select.show, [role="listbox"], [role="menu"]') || (t.getAttribute && t.getAttribute('aria-expanded') === 'true'))) return;
      if (document.querySelector('.modal.show') || document.body.classList.contains('efb-dlg-open')) return;
      ev.preventDefault();
      ev.stopPropagation();
      efbSbCloseEfb();
    });
  }
  return head;
}
/* The field (or toolbar button) the panel was opened for: the focus goes back there when the panel closes. */
function efbSbOwnerEfb(id) {
  if (!id) return null;
  if (id === 'formSet') return document.querySelector('#NavBtnEFB-2 a, #NavBtnEFB-2 button');
  const sel = String(id).replace(/["\\]/g, '');
  return document.querySelector(`#dropZoneEFB [data-id="${sel}"]`) || document.querySelector(`[data-id="${sel}"]`) || document.getElementById('dropZoneEFB');
}
/* Done, Close and Esc. */
function efbSbCloseEfb() {
  const box = document.getElementById('sideBoxEfb');
  if (!box || !box.classList.contains('show')) return;
  const owner = efbSbOwnerEfb(window.efbOpenSettingIdEfb);
  const hadFocus = box.contains(document.activeElement);
  sideMenuEfb(0);
  if (hadFocus) {
    // Leaving the box commits a changed text box (its change event), as a click elsewhere does.
    if (owner) {
      if (!owner.matches('a[href], button, input, select, textarea, [tabindex]')) owner.setAttribute('tabindex', '-1');
      try { owner.focus({ preventScroll: false }); } catch (e) { owner.focus(); }
    } else if (document.activeElement && box.contains(document.activeElement)) {
      try { document.activeElement.blur(); } catch (e) { /* gone */ }
    }
  }
}
/* Where the panel is: docked under the toolbar (≥ 992 px) or a sheet. Kept up to date on scroll and resize. */
function efbSbLayoutEfb() {
  const box = document.getElementById('sideBoxEfb');
  if (!box) return;
  const open = box.classList.contains('show');
  const nav = document.querySelector('#panel_efb > nav');
  const pal = document.getElementById('listElEfb');
  const docked = open && window.innerWidth >= EFB_SB_DOCK_MIN && !!nav && !!pal && pal.getClientRects().length > 0;
  document.body.classList.toggle('efb-sb-docked', docked);
  box.classList.toggle('efb-sb-dock', docked);
  box.classList.toggle('efb-sb-sheet', open && !docked);
  if (!open) { document.body.style.removeProperty('--efb-sb-over'); return; }
  const bar = document.getElementById('wpadminbar');
  const barBottom = bar && getComputedStyle(bar).position === 'fixed' ? Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) : 0;
  if (docked) {
    const n = nav.getBoundingClientRect();
    const p = pal.getBoundingClientRect();
    const w = Math.max(Math.round(p.width), EFB_SB_MIN_W);
    const rtl = getComputedStyle(pal.parentElement || pal).direction === 'rtl';
    box.style.setProperty('--efb-sb-top', Math.max(Math.round(n.bottom), barBottom) + 'px');
    box.style.setProperty('--efb-sb-left', Math.round(rtl ? p.right - w : p.left) + 'px');
    box.style.setProperty('--efb-sb-w', w + 'px');
    document.body.style.setProperty('--efb-sb-over', Math.max(0, w - Math.round(p.width)) + 'px');
  } else {
    // The content area beside WordPress' menu (all the width on a phone, where the menu is not beside it).
    const c = window.innerWidth > 782 && document.getElementById('wpcontent') ? document.getElementById('wpcontent').getBoundingClientRect() : { left: 0, width: document.documentElement.clientWidth };
    box.style.setProperty('--efb-sb-left', Math.round(c.left) + 'px');
    box.style.setProperty('--efb-sb-w', Math.round(c.width) + 'px');
    document.body.style.removeProperty('--efb-sb-over');
  }
}
let efbSbRafEfb = 0;
function efbSbScheduleEfb() {
  if (efbSbRafEfb) return;
  efbSbRafEfb = requestAnimationFrame(() => { efbSbRafEfb = 0; const b = document.getElementById('sideBoxEfb'); if (b && b.classList.contains('show')) efbSbLayoutEfb(); });
}
/* The panel has just opened: its head and name, and (docked) the toolbar brought to the top of the screen so the panel
   has the window's height below it; the field that was clicked moves up with the page and stays in view. */
function efbSbOpenedEfb(wasOpen) {
  const box = document.getElementById('sideBoxEfb');
  efbSbHeadEfb();
  const t = document.getElementById('efbSbTitle');
  if (t) t.textContent = window.efbOpenSettingIdEfb === 'formSet' ? efbSbTextEfb('formSetting', 'Form Settings') : efbSbTextEfb('editField', 'Edit Field');
  if (box) box.removeAttribute('aria-hidden');
  if (!window.efbSbListenEfb) {
    window.efbSbListenEfb = true;
    window.addEventListener('scroll', efbSbScheduleEfb, { passive: true });
    window.addEventListener('resize', efbSbScheduleEfb, { passive: true });
  }
  efbSbLayoutEfb();
  const nav = document.querySelector('#panel_efb > nav');
  if (!wasOpen && box && box.classList.contains('efb-sb-dock') && nav) {
    const bar = document.getElementById('wpadminbar');
    const barBottom = bar && getComputedStyle(bar).position === 'fixed' ? Math.round(bar.getBoundingClientRect().bottom) : 0;
    const gap = Math.round(nav.getBoundingClientRect().top) - barBottom;
    if (gap > 1) { window.scrollBy(0, gap); efbSbLayoutEfb(); }
  }
}

function sideMenuEfb(s) {
  let el = document.getElementById('sideBoxEfb');
  side_hide =(el)=>{
    el.classList.remove('show');
    /* childsSideMenuConEfb is only built by show_setting_window_efb, so it is missing
       when the panel was opened by another route (open_setting_colors_efb) or closed
       before it ever opened. side_show already guards the same lookup; unguarded here
       it threw and abandoned the rest of the close. */
    const ch = document.getElementById('childsSideMenuConEfb');
    if (ch) ch.classList.add('d-none');
    document.getElementById('sideMenuFEfb').classList.add('efbDW-0');
    el.classList.add('efbDW-0');
    el.setAttribute('aria-hidden', 'true');
    efbSbLayoutEfb(); // BLD-01: undocked, the toolbar is no longer pinned
    // Nothing is on screen any more, so the next request must open, never toggle shut.
    window.efbOpenSettingIdEfb = null;
  }

  side_show =(el)=>{
    const wasOpen = el.classList.contains('show');
    el.classList.remove('efbDW-0');
    document.getElementById('sideMenuFEfb').classList.remove('efbDW-0');
    const ch = document.getElementById('childsSideMenuConEfb');
    if(ch)ch.classList.add('d-none');
    el.classList.add('show');
    efbSbOpenedEfb(wasOpen);
  }
  // A save that lands within these 2 s clears the auto-save; storing after it
  // brought back a "restore the auto-saved version?" prompt for saved work.
  const store_scheduled_at = Date.now();
  if (s == 0) {
    side_hide(el)
       setTimeout(() => {
      if (efb_auto_save_cleared_at_efb < store_scheduled_at) store_form_efb();
    }, 2000);
  } else if( s == 1) {
   side_show(el)
  } else if (s == 2) {
   setTimeout(() => {
      if (efb_auto_save_cleared_at_efb < store_scheduled_at) store_form_efb();
    }, 2000);
    const lenV = valj_efb.length
    const timeout = lenV < 100 ? 800 : lenV<500 ? 3000 : 5000;
    let over_page = document.getElementById("overlay_efb");
    over_page.classList.remove("d-none");
    over_page.classList.add("d-block")
    setTimeout(() => {
          side_hide(el)
          over_page.classList.add("d-none")
          over_page.classList.remove("d-block")
    }, timeout);

  }
}

const funSetCornerElEfb = (dataId, co) => {

  const indx = valj_efb.findIndex(x => x.dataId == dataId);
  let el = document.querySelector(`[data-id='${dataId}-set']`)
  if (!el) return;
  const sideCo = el.dataset.side == "undefined" ? "" : (el.dataset.side || "");
  if (indx === -1 && sideCo != "Next") return;
  if (sideCo == "") {
    valj_efb[indx].corner = co;
    postId = el.dataset.tag != 'dadfile' ? `${valj_efb[indx].id_}_` : `null`
    let cornEl = 'null';

    if(postId!='null'){
      cornEl =document.getElementById(postId)
      if (cornEl==null &&fun_el_select_in_efb(el.dataset.tag)) cornEl = document.getElementById(`${postId}options`)
      if (el.dataset.tag == 'esign') {
        cornEl = document.getElementById(`${valj_efb[indx].id_}_b`)
        let box = document.getElementById(`${valj_efb[indx].id_}_`)
        box.className = cornerChangerEfb(box.className, co)
      }
    }else{

     if (el.dataset.tag == 'dadfile') cornEl = document.getElementById(`${valj_efb[indx].id_}_box`)
    }
    cornEl.className = cornerChangerEfb(cornEl.className, co)

  } else if (sideCo == "yesNo") {
    valj_efb[indx].corner = co;
    document.getElementById(`${valj_efb[indx].id_}_b_1`).className = cornerChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b_1`).className, co)
    document.getElementById(`${valj_efb[indx].id_}_b_2`).className = cornerChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b_2`).className, co)
  } else {

    valj_efb[0].corner = co;
    ['btn_send_efb', 'next_efb', 'prev_efb'].forEach(id => {
      const navBtn = document.getElementById(id);
      if (navBtn) navBtn.className = cornerChangerEfb(navBtn.className, co)
    });
  }
  efbSyncCornerGroupEfb(dataId, co);
}

function efbSyncCornerGroupEfb(dataId, selectedCorner) {
  const group = document.querySelector(`[data-id='${dataId}-set']`);
  if (!group) return;
  group.querySelectorAll('label').forEach(label => {
    const input = label.querySelector('input[type="radio"]');
    if (!input) return;
    const active = input.value === selectedCorner;
    label.classList.toggle('active', active);
    input.checked = active;
    label.setAttribute('aria-checked', active ? 'true' : 'false');
  });
}

// ---- F01 input masks: builder helpers -------------------------------------------------------
// Which preset list a field gets: 'tel' (phone presets), 'postal' (postal codes), 'text' (all), or null.
function efb_mask_field_kind_efb(row) {
  if (!row || typeof row !== 'object') return null;
  if (['firstName', 'lastName', 'address_line'].includes(row.elementId)) return null;
  if (row.type === 'tel') return 'tel';
  if (row.elementId === 'postalcode' || row.type === 'postalcode') return 'postal';
  if (row.type === 'text') return 'text';
  return null;
}
// Keep only characters a mask may contain (no controls, < > " %), at most 64 code points.
// Not sanitize_text_efb(): that collapses spaces and strips %XX, which would change a mask.
function sanitize_mask_efb(s) {
  return Array.from(String(s == null ? '' : s).replace(/[\x00-\x1F\x7F<>"%]/g, '')).slice(0, 64).join('');
}
// Sample value that fills every slot of a mask, for the live preview.
function efb_mask_sample_efb(mask) {
  if (typeof EfbMasks === 'undefined' || !EfbMasks.checkMask(mask)) return '';
  const toks = EfbMasks.compileMask(mask);
  let d = 0, l = 0, out = '';
  for (const t of toks) {
    if (t.k === 'digit') out += String((d++ + 1) % 10);
    else if (t.k === 'letter') out += String.fromCharCode(65 + (l++ % 26));
    else if (t.k === 'upper') out += String.fromCharCode(65 + (l++ % 26));
    else if (t.k === 'alnum' || t.k === 'upalnum') out += (d + l) % 2 ? String.fromCharCode(65 + (l++ % 26)) : String((d++ + 1) % 10);
    else out += t.ch;
  }
  return EfbMasks.finishMask(mask, out);
}
// The builder's preset list, fetched once per page load (admin AJAX efb_masks_catalog_Emsfb).
function efb_masks_catalog_load_efb() {
  if (window.efbMasksCatalogEfb) return window.efbMasksCatalogEfb;
  window.efbMasksCatalogEfb = new Promise((resolve) => {
    if (typeof jQuery === 'undefined' || typeof ajaxurl === 'undefined') { resolve(null); return; }
    jQuery.post(ajaxurl, { action: 'efb_masks_catalog_Emsfb', nonce: _efb_nonce_ }, (res) => {
      resolve(res && res.data && res.data.success === true && Array.isArray(res.data.groups) ? res.data : null);
    }).fail(() => resolve(null));
  }).then((data) => {
    if (data === null) window.efbMasksCatalogEfb = null; // retry on the next panel open
    else window.efbMasksCatalogDataEfb = data;
    return data;
  });
  return window.efbMasksCatalogEfb;
}
function efb_masks_preset_efb(id) {
  const cat = window.efbMasksCatalogDataEfb;
  if (!cat || !id) return null;
  for (const g of cat.groups) for (const p of g.presets) if (p.id === id) return p;
  return null;
}
function efb_masks_group_allowed_efb(kind, p) {
  if (kind === 'tel') return p.category === 'phone_mobile' || p.category === 'phone_landline';
  if (kind === 'postal') return p.category === 'postal_code';
  return true;
}
// Canvas preview: the attributes the renderers emit for a masked field.
function efb_masks_canvas_efb(row) {
  const inp = document.getElementById(`${row.id_}_`);
  if (!inp) return;
  const p = row.mask_preset || '';
  ['data-mask-preset', 'data-mask'].forEach((a) => inp.removeAttribute(a));
  if (p === '') {
    if (inp.dataset.efbMaskDir === '1') { inp.removeAttribute('dir'); delete inp.dataset.efbMaskDir; }
    if (inp.dataset.efbMaskIm === '1') { inp.removeAttribute('inputmode'); delete inp.dataset.efbMaskIm; }
    return;
  }
  inp.removeAttribute('data-mask-case');
  if (p === 'custom') { if (row.mask_custom) inp.setAttribute('data-mask', row.mask_custom); if (row.mask_case) inp.setAttribute('data-mask-case', row.mask_case); }
  else inp.setAttribute('data-mask-preset', p);
  if (!inp.getAttribute('dir')) { inp.setAttribute('dir', 'ltr'); inp.dataset.efbMaskDir = '1'; }
  const def = efb_masks_preset_efb(p);
  if (def && def.inputmode && (!row.inputmode || row.inputmode === 'auto')) { inp.setAttribute('inputmode', def.inputmode); inp.dataset.efbMaskIm = '1'; }
  if (typeof row.placeholder === 'string') inp.placeholder = row.placeholder;
}
// JS twin of Formbuilder::generateMaskAttributes_efb() for the canvas and the in-admin preview.
// Preset details (inputmode, autocomplete) are known once the catalog is loaded; the public page
// always gets them from the PHP renderer.
function efb_mask_attrs_efb(row, elementId) {
  const out = { masked: false, attrs: '', autocomplete: '' };
  if (!row) return out;
  const modes = ['text', 'numeric', 'decimal', 'tel', 'email', 'url', 'none'];
  let im = typeof row.inputmode === 'string' && modes.includes(row.inputmode) ? row.inputmode : '';
  const p = typeof row.mask_preset === 'string' ? row.mask_preset : '';
  const kindOk = ['text', 'tel', 'postalcode'].includes(elementId);
  const esc = (v) => String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const custom = p === 'custom' && typeof EfbMasks !== 'undefined' && EfbMasks.checkMask(row.mask_custom || '');
  const preset = p !== '' && p !== 'custom' && /^[a-z]{2,4}\.[a-z0-9_]{2,40}$/.test(p);
  if (kindOk && p === 'numeric' && typeof EfbMasks !== 'undefined') {
    const nd = EfbMasks.numDef(row);
    if (!im) im = nd.negative ? '' : (nd.digits > 0 ? 'decimal' : 'numeric');
    out.masked = true;
    out.attrs = ['data-mask-preset="numeric"', `data-mask-store="${row.mask_store === 'display' ? 'display' : 'canonical'}"`].concat(im ? [`inputmode="${im}"`] : [], ['dir="ltr"']).join(' ');
    return out;
  }
  if (!kindOk || (!custom && !preset)) {
    if (im) out.attrs = `inputmode="${im}"`;
    return out;
  }
  const a = [];
  if (custom) {
    a.push(`data-mask="${esc(row.mask_custom)}"`);
    if (row.mask_case === 'upper' || row.mask_case === 'lower') a.push(`data-mask-case="${row.mask_case}"`);
    if (!im) { const ks = EfbMasks.compileMask(row.mask_custom).filter((t) => t.k !== 'lit').map((t) => t.k); im = ks.every((k) => k === 'digit') ? 'numeric' : ''; }
  } else {
    a.push(`data-mask-preset="${esc(p)}"`);
    const def = efb_masks_preset_efb(p);
    if (def) {
      if (!im && def.inputmode) im = def.inputmode;
      if (def.autocomplete && !(typeof row.autocomplete === 'string' && row.autocomplete !== '')) out.autocomplete = def.autocomplete;
    }
  }
  a.push(`data-mask-store="${row.mask_store === 'display' ? 'display' : 'canonical'}"`);
  if (preset && Number(row.mask_strict) === 1) { const def = efb_masks_preset_efb(p); if (!def || def.has_strict) a.push('data-mask-strict="1"'); }
  if (im) a.push(`inputmode="${im}"`);
  a.push('dir="ltr"');
  if (custom) a.push(`maxlength="${EfbMasks.maskMaxLength(row.mask_custom)}"`);
  out.masked = true;
  out.attrs = a.join(' ');
  return out;
}
// In-admin preview (PC / mobile): the same engine and checks as the public page (core-efb.js).
function efb_mask_preview_fd_efb(el) {
  if (typeof EfbMasks === 'undefined' || !el || !el.dataset) return null;
  const ds = el.dataset;
  const store = ds.maskStore === 'display' ? 'display' : 'canonical';
  if (ds.mask) {
    if (!EfbMasks.checkMask(ds.mask)) return null;
    const row = valj_efb.find((x) => x.id_ === ds.vid);
    const cs = row && EfbMasks.CUSTOM_CHECKSUMS.indexOf(row.mask_checksum) !== -1 ? row.mask_checksum : '';
    return { kind: 'custom', def: { mask: ds.mask, checksum: cs, case: ds.maskCase === 'upper' || ds.maskCase === 'lower' ? ds.maskCase : '' }, store: store };
  }
  if (ds.maskPreset === 'numeric') {
    const row = valj_efb.find((x) => x.id_ === ds.vid);
    return row ? { kind: 'numeric', def: EfbMasks.numDef(row), store: store } : null;
  }
  const rt = window.efbMasksCatalogDataEfb && window.efbMasksCatalogDataEfb.runtime;
  let def = ds.maskPreset && rt ? rt[ds.maskPreset] : null;
  if (!def || !def.regex) return null;
  if (ds.maskStrict === '1' && EfbMasks.hasStrict(def)) def = EfbMasks.strictDef(def);
  return { kind: 'preset', def: def, store: store };
}
function efb_mask_preview_error_efb(el, code, fd) {
  const row = valj_efb.find((x) => x.id_ === el.dataset.vid);
  const example = EfbMasks.fieldExample(fd, el.getAttribute('placeholder'));
  const msg = EfbMasks.fieldMessage(code, row && row.name ? String(row.name) : '', example, efb_var.text);
  el.className = colorBorderChangerEfb(el.className, 'border-danger');
  const vd = document.getElementById(`${el.id}-message`);
  if (vd) { vd.textContent = msg; vd.style.display = 'block'; vd.classList.add('show'); }
}
async function efb_masks_preview_bind_efb() {
  if (typeof EfbMasks === 'undefined') return;
  const els = document.querySelectorAll('input[data-mask-preset], input[data-mask]');
  if (!els.length) return;
  if (document.querySelector('input[data-mask-preset]')) await efb_masks_catalog_load_efb();
  for (const el of els) {
    const fd = efb_mask_preview_fd_efb(el);
    if (fd) EfbMasks.bindField(el, fd);
  }
}
// Shows/hides the parts of the mask control that depend on the chosen preset.
function efb_masks_panel_state_efb(row) {
  const p = row.mask_preset || '';
  const def = efb_masks_preset_efb(p);
  const box = (id) => document.getElementById(id);
  if (box('maskCustomBoxEl')) box('maskCustomBoxEl').classList.toggle('d-none', p !== 'custom');
  if (box('maskNumBoxEl')) box('maskNumBoxEl').classList.toggle('d-none', p !== 'numeric');
  if (box('maskStoreBoxEl')) box('maskStoreBoxEl').classList.toggle('d-none', p === '');
  if (box('maskStrictBoxEl')) box('maskStrictBoxEl').classList.toggle('d-none', !(def && def.has_strict));
  const note = box('maskPresetNoteEl');
  if (note) {
    let txt = '';
    if (def) {
      txt = def.placeholder ? `${def.placeholder}` : '';
      if (def.verification === 'unverified') txt += (txt ? ' · ' : '') + (efb_var.text.mskUnverified || 'Not checked against an official source');
    }
    note.textContent = txt;
  }
  for (const id of ['miLenEl', 'mLenEl']) {
    const inp = box(id);
    if (!inp) continue;
    inp.classList.toggle('d-none', p !== '');
    const lab = document.querySelector(`label[for="${id}"]`);
    if (lab) lab.classList.toggle('d-none', p !== '');
  }
  const prev = box('maskPreviewEl');
  if (prev) prev.textContent = p === 'custom' ? efb_mask_sample_efb(row.mask_custom || '') : '';
}
// Fills the "Format / mask" select once the catalog is loaded (called by show_setting_window_efb).
/* efb_var.text holds esc_html__() output (an apostrophe arrives as &#039;). Text written with textContent, a title
   property or confirm() reads it decoded once, or the admin sees the entity. */
function efb_adm_plain_efb(v) { return String(v == null ? '' : v).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&'); }
function efb_masks_builder_init_efb(idset, indx) {
  const row = valj_efb[indx];
  const custom = document.getElementById('maskCustomEl');
  if (custom) custom.value = row.mask_custom ? String(row.mask_custom) : '';
  efb_masks_panel_state_efb(row);
  efb_masks_catalog_load_efb().then((data) => {
    const sel = document.getElementById('maskPresetEl');
    if (!sel || sel.dataset.id !== idset) return;
    const loading = sel.querySelector('option[data-efb-loading]');
    if (loading) loading.remove();
    if (!data) return;
    window.efbMasksCatalogDataEfb = data;
    const kind = efb_mask_field_kind_efb(row);
    const cur = row.mask_preset || '';
    let found = false;
    for (const g of data.groups) {
      const list = g.presets.filter((p) => efb_masks_group_allowed_efb(kind, p));
      if (!list.length) continue;
      const og = document.createElement('optgroup');
      og.label = g.label;
      for (const p of list) {
        const o = document.createElement('option');
        o.value = p.id;
        o.textContent = p.placeholder ? `${p.label} (${p.placeholder})` : p.label;
        if (p.verification === 'unverified') { o.textContent += ' *'; o.title = efb_adm_plain_efb(efb_var.text.mskUnverified || 'Not checked against an official source'); }
        if (p.id === cur) { o.selected = true; found = true; }
        og.appendChild(o);
      }
      sel.appendChild(og);
    }
    // A preset id from another catalog version stays selectable as its raw id.
    if (found) { for (const o of Array.from(sel.children)) { if (o.tagName === 'OPTION' && o.value === cur) o.remove(); } }
    efb_masks_panel_state_efb(row);
  });
}
// ----------------------------------------------------------------------------------------------

/* The text boxes of the settings panel. The signs " < > are not stored in a form's texts; what the owner wrote is, with
   the signs that look like them (“ ” ＜ ＞), and the box says so below it. An address keeps them coded (%22 %3C %3E).
   Boxes with a language or a check of their own (HTML code, formula, mask, e-mail, phone, id, classes, pattern, key) are left to it. */
const EFB_OWN_BOX_EFB = ['htmlCodeEl', 'calcFormulaEl', 'maskCustomEl', 'adminFormEmailEl', 'smsAdminsPhoneNoEl', 'ElIdOptions', 'classesEl', 'patternEl', 'patternTestEl', 'prefillKeyEl', 'hdnParamEl', 'nameAttrEl', 'emailDomainsEl'];
function efb_plain_signs_efb(v) {
  return String(v).replace(/(^|[\s(\[{«‹‘“＜–—-])"/g, '$1“').replace(/"/g, '”').replace(/</g, '＜').replace(/>/g, '＞');
}
/** The note below a box of the panel; '' takes it away. A second listener on the same change leaves it. */
function efb_box_note_efb(el, msg) {
  if (!el || !el.parentNode) return;
  if (!msg && el.efbNoted !== undefined && el.efbNoted === el.value) return;
  let n = el.nextElementSibling;
  if (n && !n.classList.contains('efb-box-note')) n = null;
  if (!msg) { delete el.efbNoted; if (n) n.remove(); return; }
  if (!n) {
    n = document.createElement('small');
    n.className = 'efb efb-box-note d-block w-100 fs-7 text-body-secondary mb-2';
    n.setAttribute('role', 'status');
    n.dir = 'auto';
    el.insertAdjacentElement('afterend', n);
  }
  n.textContent = msg;
  el.efbNoted = el.value;
}
/** The classes of a field as they are stored: one space between them, no sign that ends an attribute (twin: efb_css_classes()). */
const EFB_CSS_OUT_EFB = /["'<>&`=\\{};]/g;
function efb_css_classes_efb(v) {
  return typeof v === 'string' ? v.replace(EFB_CSS_OUT_EFB, '').replace(/[\s,]+/g, ' ').trim() : '';
}
/** A stored text for a box of the panel; one character, 0 and numbers count too. */
function efb_box_value_efb(v, lines) {
  if ((typeof v !== 'string' && typeof v !== 'number') || v === '') return '';
  return lines ? '\n' + efb_esc_efb(String(v).replace(/@n#/g, '\n')) : `value="${efb_esc_efb(v)}"`;
}
function efb_box_text_efb(el) {
  if (!el || EFB_OWN_BOX_EFB.includes(el.id) || typeof el.value !== 'string') return;
  if (el.tagName !== 'TEXTAREA' && !(el.tagName === 'INPUT' && /^(?:text|search|url)$/.test(el.type))) return;
  if (!/["<>]/.test(el.value)) { efb_box_note_efb(el, ''); return; }
  if (el.type === 'url') { el.value = el.value.trim().replace(/["<>]/g, encodeURIComponent); return; }
  el.value = efb_plain_signs_efb(el.value);
  efb_box_note_efb(el, efb_adm_plain_efb(efb_var.text.signsReplaced || 'The signs " < > were replaced with signs that look like them (“ ” ＜ ＞). The box shows what is stored.'));
}
// Before the box's own listeners, so every panel gets the text that is stored.
document.addEventListener('change', (e) => {
  if (e.target && e.target.closest && e.target.closest('#sideBoxEfb, #sideMenuConEfb')) efb_box_text_efb(e.target);
}, true);

/* Min / Max of a field in its panel: a value for a number, a price or a slider (any size, -10, 9.5, 12,50), a length for a
 * text (up to 524288), the places of a choice. An empty box is no limit. What cannot be kept is said and the number that
 * was there comes back. A date has its own rules. */
function efb_len_edit_efb(el, row, key) {
  const value = ['number', 'prcfld', 'range'].includes(row.type), other = key === 'mlen' ? 'milen' : 'mlen', text = efb_var.text;
  const back = (msg) => { el.value = row[key] === undefined || row[key] === null ? '' : row[key]; alert_message_efb('', msg, 15, 'warning'); };
  const label = key === 'mlen' ? text.max : text.min;
  let v = EFBInline.readNumber(el.value, { money: row.type === 'prcfld' });
  if (el.validity && el.validity.badInput) v = null;
  if (v === null || (!value && /[.\-]/.test(v))) { back(String(text.mnvvXXX_).replace('%s', '<b>' + label + '</b>')); return; }
  if (!value && Number(v) > 524288) { back(text.mmlen); return; }
  const none = (k, x) => x === undefined || x === null || x === '' || isNaN(Number(x)) || (Number(x) === 0 && (k === 'mlen' ? row.type !== 'range' : !value));
  if (!none(key, v) && !none(other, row[other]) && (key === 'mlen' ? Number(v) < Number(row[other]) : Number(v) > Number(row[other]))) { back(text.mxlmn); return; }
  if (v === '' || (key === 'mlen' && Number(v) === 0 && ['number', 'prcfld'].includes(row.type))) { delete row[key]; v = ''; }
  else row[key] = v;
  if (el.value !== v) el.value = v;
}
let change_el_edit_Efb = (el) => {
  let lenV = valj_efb.length
  efb_box_text_efb(el);
  // F15: the undo history names this change ("Change Label"); the same control within a second is one entry.
  if (typeof efbHistEditEfb === 'function') efbHistEditEfb(el);
  // F12b: the options of the form's CAPTCHA service (cp_*, rc3_action, rc3_fallback; spam-builder-efb.js).
  if (el.id && el.id.indexOf('cpOpt_') === 0) { if (typeof efbSpamBuilderChange === 'function') efbSpamBuilderChange(el); return; }

  /* BUG-03 (108): applied after EFB_EDIT_DELAY_EFB() ms (at most 150); the overlay covers just that wait. */
  const overlayEfb = lenV > 20 ? document.getElementById("overlay_efb") : null;
  if (overlayEfb) {
    overlayEfb.classList.remove("d-none");
    overlayEfb.classList.add("d-block");
  }

  let postId = el.dataset.id.includes('step-') ? el.dataset.id.slice(5) : el.dataset.id
  postId = el.dataset.id.includes('Next_') || el.dataset.id.includes('Previous_') ? 0 : postId;
  let indx = el.dataset.id != "button_group" && el.dataset.id != "button_group_" && postId != 0 ? valj_efb.findIndex(x => x.dataId == postId || x.dataId==postId+'-id') : 0;
  const len_Valj = valj_efb.length;

  postId = null

  let clss = ''
  let c, color;
  const applyEditEfb = async() => {

    if(el.hasAttribute('value') && el.id!="htmlCodeEl" && el.id!="maskCustomEl" && el.id!="classesEl"){

      el.value = el.type!="url" ? sanitize_text_efb(el.value) :el.value.replace(/[<>()[\ ]]/g, '');
    }
      const isToggleButton = el.classList && el.classList.contains('btn-toggle');
      if (el.value==null && !isToggleButton) return  valNotFound_efb()
    // F10-D: the role check boxes of "Show this field to" (visRoleEl_0, visRoleEl_1 …).
    if (/^visRoleEl_\d+$/.test(el.id)) { if (typeof efbLayoutBuilderChange === 'function') efbLayoutBuilderChange(el, indx); return; }

    switch (el.id) {
      case "labelEl":

        valj_efb[indx].name = el.value;
        // F10-B: a section's title is text only (the page escapes it too).
        if (valj_efb[indx].type == 'section') { valj_efb[indx].name = sanitize_text_efb(el.value); document.getElementById(`${valj_efb[indx].id_}_lab`).textContent = valj_efb[indx].name; break; }
        if (valj_efb[indx].type == 'pdfview' && typeof efbLayoutPdfRedraw === 'function') { valj_efb[indx].name = sanitize_text_efb(el.value); efbLayoutPdfRedraw(indx); break; }
        document.getElementById(`${valj_efb[indx].id_}_lab`).innerHTML = efb_esc_efb(sanitize_text_efb(el.value))

        break;
      case "desEl":
        valj_efb[indx].message = el.value;
        if (valj_efb[indx].type == 'section' && typeof efbLayoutSectionRedraw === 'function') { valj_efb[indx].message = sanitize_text_efb(el.value); efbLayoutSectionRedraw(indx); break; }
        if (valj_efb[indx].type == 'pdfview' && typeof efbLayoutPdfRedraw === 'function') { valj_efb[indx].message = sanitize_text_efb(el.value); efbLayoutPdfRedraw(indx); break; }
        document.getElementById(`${valj_efb[indx].id_}-des`).innerHTML = efb_esc_efb(sanitize_text_efb(el.value))
        break;
      case 'bookDateExpEl':
        if(valj_efb[indx].hasOwnProperty('dateExp')==false) Object.assign( valj_efb[indx] , {dateExp:''})
        valj_efb[indx].dateExp = el.value;
        break;
      case "mLenEl":
        // F04: the maximum of a number, slider or calc field is a value (negative and decimal accepted).
        if (typeof efbNumLimit === 'function' && efbNumLimit(el, indx, 'mlen')) break;
        if (valj_efb[indx].type != "date") { efb_len_edit_efb(el, valj_efb[indx], 'mlen'); if(valj_efb[0].hasOwnProperty('booking')== true && valj_efb[indx].hasOwnProperty("registered_count")==false) Object.assign(valj_efb[indx],{"registered_count":0}); break; }
        if (/^(0|1|\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])|)$/.test(el.value)) {
          valj_efb[indx].mlen = sanitize_text_efb(el.value);
        } else {
          let m = efb_var.text.mnvvXXX_;
          m  = m.replace('%s', "<b>" +  efb_var.text.mxdt + "</b>");
          m += " "+  efb_var.text.ivf.replace('%s', "YYYY-MM-DD, 1");
          alert_message_efb("", m,15,"warning")
          el.value = valj_efb[indx].mlen || '';
        }
        if(valj_efb[0].hasOwnProperty('booking')== true && valj_efb[indx].hasOwnProperty("registered_count")==false) Object.assign(valj_efb[indx],{"registered_count":0})

        break;
      case "textEl":

        valj_efb[indx][el.dataset.atr] =sanitize_text_efb(el.value);
        c =  valj_efb[indx].id_ +"_"+el.dataset.atr
        document.getElementById(c).innerHTML = efb_esc_efb(sanitize_text_efb(el.value));
        break;
      case "miLenEl":
        // F04: the minimum of a number, slider or calc field is a value (negative and decimal accepted), and it
        // no longer makes the field required (spec §19 question 1: "required" comes from its own switch only).
        if (typeof efbNumLimit === 'function' && efbNumLimit(el, indx, 'milen')) break;
        if (valj_efb[indx].type != "date") { efb_len_edit_efb(el, valj_efb[indx], 'milen'); break; }
        if( Number(el.value)==0 ||Number(el.value)==-1 ){
          clss = document.getElementById(`${valj_efb[indx].id_}_req`).innerHTML;

          valj_efb[indx].required = clss.length!=0 ? 1 :0;

          valj_efb[indx].milen=0;
        }else if (/^(0|1|\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])|)$/.test(el.value)) {
          valj_efb[indx].milen = sanitize_text_efb(el.value);
        } else {
          let m = efb_var.text.mnvvXXX_;
          m  = m.replace('%s', "<b>" +  efb_var.text.mindt + "</b>");
          m += " "+  efb_var.text.ivf.replace('%s', "YYYY-MM-DD, 1");
          alert_message_efb("", m,15,"warning")
          el.value = valj_efb[indx].milen || '';
        }
        break;
      case "reviewBeforeSubmitEl":
      case "reviewHideEmptyEl":
      case "reviewTitleEl":
      case "sectionAccordionEl":
      case "sectionCollapsibleEl":
      case "sectionCollapsedEl":
      case "richTextEl":
      case "richToolbarEl":
      case "visModeEl":
      case "sigModeEl":
      case "sigFontEl":
      case "pdfSrcEl":
      case "pdfHeightEl":
      case "pdfDlEl":
      case "fibSentenceEl":
        // F10: the review page, sections, rich text, visibility by role, typed signature (layout-builder-efb.js).
        if (typeof efbLayoutBuilderChange === 'function') efbLayoutBuilderChange(el, indx);
        break;
      case "minRowsEl":
      case "maxRowsEl":
      case "defaultRowsEl":
      case "rowsFromEl":
      case "rowLabelEl":
      case "btnAddTextEl":
      case "collapsibleEl":
      case "collapsePrevEl":
      case "rmvConfirmEl":
      case "rptLayoutEl":
        // F09: the repeater group's settings (repeater-builder-efb.js; refused values are put back).
        if (typeof efbRptBuilderChange === 'function') efbRptBuilderChange(el, indx);
        break;
      // F04: number settings, the calc field and the slider type (calc-builder-efb.js).
      case "numStepEl":
      case "numDecimalsEl":
      case "numFormatEl":
      case "numDecSepEl":
      case "numGrpSepEl":
      case "numScriptEl":
      case "numPfxEl":
      case "numSfxEl":
      case "numCurrencyEl":
      case "numMaxZeroEl":
      case "calcFormulaEl":
      case "calcShowEl":
      case "calcEmptyEl":
      case "calcAsPriceEl":
      case "rangeModeEl":
        if (typeof efbCalcBuilderChange === 'function') efbCalcBuilderChange(el, indx);
        break;
      case "adminFormEmailEl":
        // "a@x.com, b@x.com": each address is checked and stored without the
        // spaces (the server dropped " b@x.com"); a list with an invalid one is
        // not saved. Plus addressing and TLDs longer than 4 letters are valid.
        const emailFormat = /^[\w.+'-]+@([\w-]+\.)+[\w-]{2,}$/;
        const emails = el.value.split(',').map((email) => email.trim()).filter((email) => email !== '');
        const invalid = emails.find((email) => !emailFormat.test(email));
        if (efb_var.smtp == "1") {
          if (emails.length > 0 && invalid === undefined) {
            valj_efb[0].email = emails.join(',');
            valj_efb[0].sendEmail = true;
            break;
          }
          if (invalid !== undefined) alert_message_efb(efb_var.text.error, efb_var.text.invalidEmail + (emails.length > 1 ? ` (${efb_esc_efb(invalid)})` : ''), 10, "danger");
          if (emails.length < 2) document.getElementById("adminFormEmailEl").value = "";
          valj_efb[0].email = "";
        } else if (efb_var.smtp == '-1') {
          if(document.getElementById("adminFormEmailEl"))document.getElementById("adminFormEmailEl").value = "";

          alert_message_efb(efb_var.text.error, efb_var.text.goToEFBAddEmailM, 30, "danger");
        } else {
          if (emails.length > 0 && invalid !== undefined) {
            alert_message_efb(efb_var.text.error, efb_var.text.invalidEmail + (emails.length > 1 ? ` (${efb_esc_efb(invalid)})` : ''), 10, "danger");
            break;
          }
          // Sending is off. The address is still the form's: kept, so it is
          // there the day sending is turned on, and nothing is sent meanwhile
          // (sendEmail stays as it is until the switch goes on).
          valj_efb[0].email = emails.join(',');
          // Cleared: the owner asked for no admin email, nothing to ask.
          if (emails.length === 0) break;
          if (efb_builder_delivery_needs_question()) {
            // Asked now; once the owner answers yes or a check passes, this
            // same change is replayed and turns the form's notification on.
            if (!efb_builder_email_delivery_dialog(el) && !efb_builder_prompt_snoozed()) efb_builder_email_delivery_toast();
            break;
          }
          alert_message_efb(efb_var.text.error, efb_var.text.sMTPNotWork, 20, "danger")
        }

            clss = false;
            for(let v of valj_efb){
                if(v.hasOwnProperty('noti') && Number(v.noti) ==1){
                  valj_efb[0].sendEmail=true;
                  clss=true
                }
            }
            if (!clss) valj_efb[0].sendEmail=false;

        break;
      case "cardEl":
        indx =  el.classList.contains('active')
        valj_efb[0].hasOwnProperty('dShowBg') ? valj_efb[0].dShowBg =  indx : Object.assign(valj_efb[0], { dShowBg:  indx });
        break;
        case "offLineEl":
          if(efb_var.addons.AdnOF!=0 ){
            indx = el.classList.contains('active')
            valj_efb[0].hasOwnProperty('AfLnFrm') ? valj_efb[0].AfLnFrm = indx : Object.assign(valj_efb[0], { AfLnFrm: indx });
          }else{
            el.checked=false;
            el.classList.remove('active');
            alert_message_efb(efb_var.text.error, `${efb_var.text.IMAddons} ${efb_var.text.offlineTAddon}`, 20, "danger")

          }
        break;
        case 'efbActiveAutoFill':
          if (typeof fun_autofill_event_efb === 'function') fun_autofill_event_efb(el);
        break;
      case "requiredEl":
        valj_efb[indx].required = el.classList.contains('active')==true ? 1 :0;

        const reqEl = document.getElementById(`${valj_efb[indx].id_}_req`);
        if(reqEl) reqEl.innerHTML = valj_efb[indx].required  == true ? '*' : '';
        const aId = {
          email: "_", text: "_", password: "_", tel: "_", url: "_", date: "_", advdate: "_", color: "_", range: "_", number: "_", file: "_",
          textarea: "_", dadfile: "_", maps: "-map", checkbox: "_options", radio: "_options", select: "_options",
          multiselect: "_options", esign: "-sig-data", rating: "-stared", yesNo: "_yn", ranking: "_options", calc: "_out", repeater: "_rptbody",
          audio_recorder: "_file", video_recorder: "_file", screen_recorder: "_file"
        }
        postId = aId[valj_efb[indx].type]
        id = valj_efb[indx].id_
        postId = document.getElementById(`${id}${postId}`)
        if(postId) postId.classList.toggle('required');

        // Toggle customRequiredMsgWrapper visibility with fade animation
        const customMsgWrapper = document.querySelector('.customRequiredMsgWrapper');
        if(customMsgWrapper) {
          if(valj_efb[indx].required == 1) {
            // Show with fade in
            customMsgWrapper.style.opacity = '1';
            customMsgWrapper.style.maxHeight = '200px';
            customMsgWrapper.style.padding = '';
            customMsgWrapper.style.margin = '';
          } else {
            // Hide with fade out
            customMsgWrapper.style.opacity = '0';
            customMsgWrapper.style.maxHeight = '0';
            customMsgWrapper.style.padding = '0';
            customMsgWrapper.style.margin = '0';
          }
        }

        break;
      case "hideLabelEl":
        c = el.classList.contains('active')==true ? 1 :0;
        if(valj_efb[indx].hasOwnProperty('hflabel')==false){
          Object.assign(valj_efb[indx],{'hflabel':c})
        }else{
         valj_efb[indx].hflabel = c;
        }

        clss=document.getElementById(`${el.dataset.id}_lab_g`);
        if(c==1){
          document.getElementById(`${valj_efb[indx].id_}_labG`).classList.add('d-none');
          funSetPosElEfb(valj_efb[indx].dataId,'up')

        }else{
          document.getElementById(`${valj_efb[indx].id_}_labG`).classList.remove('d-none');
        }

        break;
      case "mobileHideLabelEl":
      case "mobileHideDescriptionEl":
        if (!efbRequireMobileProEfb()) return;
        const mobileVisibilityKey = el.id === 'mobileHideLabelEl' ? 'mobile_hflabel' : 'mobile_hfdescription';
        valj_efb[indx][mobileVisibilityKey] = el.classList.contains('active') ? 1 : 0;
        el.setAttribute('aria-pressed', el.classList.contains('active') ? 'true' : 'false');
        efbApplyFieldViewEfb(valj_efb[indx], currentViewEfb);
        break;
      case "globalMobileHideLabelEl":
        if (!efbRequireMobileProEfb()) return;
        valj_efb[0].global_mobile_hflabel = el.classList.contains('active') ? 1 : 0;
        el.setAttribute('aria-pressed', el.classList.contains('active') ? 'true' : 'false');
        efbProjectCurrentViewEfb();
        break;
        case "hiddenEl":
          valj_efb[indx].hidden= el.classList.contains('active')==true ? 1 :0;
          if(valj_efb[indx].hidden==1){
           c= document.getElementById(valj_efb[indx].id_);
           clss= document.createElement('div');
           clss.id=valj_efb[indx].id_+"-hidden";
           c.insertBefore(clss, c.firstChild);
           document.getElementById(valj_efb[indx].id_+"-hidden").innerHTML= hiddenMarkEl( valj_efb[indx].id_);
           document.getElementById(valj_efb[indx].id_).classList.add("hidden");
          }else{
            document.getElementById(`${valj_efb[indx].id_}-hidden`).remove();
            document.getElementById(valj_efb[indx].id_).classList.remove("hidden");
          }
          break;
        case "disabledEl":
          postId= valj_efb[indx].id_;
          clss= document.getElementById(postId).classList;
          c= el.classList.contains('active')==true ? 1 :0
          c==1 ? clss.add('disabled') : clss.remove('disabled');
          valj_efb[indx].disabled=c ;
          break;
        case "showInPublicResultsEl":
          c = el.classList.contains('active') == true ? 1 : 0;
          if (!valj_efb[indx].hasOwnProperty('showInPublicResults')) {
            Object.assign(valj_efb[indx], { 'showInPublicResults': c });
          } else {
            valj_efb[indx].showInPublicResults = c;
          }
          break;
      case "SendemailEl": {
        /* 4.4.0: the switch is on by default (efbEmailRecipientOnAdd()). Off is always allowed and saved as noti 0. On
           is applied as well when mail delivery is not confirmed yet: the existing delivery question / notice is shown
           once, as a hint that does not block (it used to refuse the switch). */
        postId = valj_efb[indx].id_;
        c = el.classList.contains('active') == true ? 1 : 0;
        valj_efb[indx].noti = c;
        const onEmails = valj_efb.filter((v, i) => i > 0 && v && v.type == 'email' && Number(v.noti) == 1);
        if (c == 1) valj_efb[0].email_to = postId;
        else if (valj_efb[0].email_to == postId || efbEmailRecipientOf(valj_efb) === '') valj_efb[0].email_to = onEmails.length ? onEmails[0].id_ : '';
        clss = onEmails.length > 0;
        valj_efb[0].sendEmail = clss || (typeof valj_efb[0].email === 'string' && valj_efb[0].email.length > 1);
        if (c == 1 && !(efb_var.smtp == "true" || Number(efb_var.smtp) == 1) && typeof efb_builder_maybe_warn_email_delivery === 'function') {
          efb_builder_maybe_warn_email_delivery();
        }
        break;
      }
      case "smsEnableEl":

       /* SMS is a Pro add-on (AdnSS). One message, then stop (A4): Free, and Free Plus
          without the add-on (a plan that cannot install it), get the Pro dialog; Pro
          without it gets "install the add-on". */
       const smsCap = efb_capability_efb('addon:AdnSS');
       const smsPlanOk = smsCap ? (efb_current_plan_rank_efb() >= 2 || Number(efb_var.setting.AdnSS)==1) : !(pro_efb!=true || (Number(efb_var.setting.AdnSS)!=1 && typeof efb_addon_can_install_efb === 'function' && !efb_addon_can_install_efb('AdnSS')));
       if(pro_efb!=true || !smsPlanOk){
          efb_capability_prompt_efb('setting:sms_notifications', 1);
          document.getElementById("smsEnableEl").checked = false;
          document.getElementById("smsEnableEl").classList.remove('active') ;
          return false;
       }
       if(Number(efb_var.setting.AdnSS)!=1){

        document.getElementById("smsEnableEl").classList.remove('active') ;
        let m = efb_var.text.msg_adons.replace('NN',`<b>${efb_var.text.sms_noti}</b>`);
        alert_message_efb(efb_var.text.error, m, 20, "danger")
        return false;
       }
       if(indx==-1){indx=0};
          c = el.classList.contains('active')==true ? 1 :0

        valj_efb[indx].hasOwnProperty('smsnoti')==false ? Object.assign(valj_efb[indx],{'smsnoti':c}) : valj_efb[indx].smsnoti = c;

        if(indx!=0){
          if(c==1){
            /* B5: the visitor's SMS is sent only when the form's SMS is on as well
               (class-Emsfb-public.php reads valj_efb[0].smsnoti), so this switch turns
               it on too and says so. */
            if (Number(valj_efb[0].smsnoti) !== 1) {
              valj_efb[0].smsnoti = 1;
              alert_message_efb('', efb_var.text.smsOnForForm || 'SMS notifications for this form were turned on too, so the person who fills the form gets the confirmation SMS.', 12, 'info');
            }
            indx=0;
          }else{
            clss=-1;
            clss= valj_efb.findIndex(x => x.smsnoti == 1);
          }
         }
        if(indx==0){
          if (c==1){
            const smsEls = document.querySelectorAll('.smsmsg')
            smsEls.forEach((el)=>{

              el.disabled=false;
              el.classList.remove('disabled');
              el.classList.remove('d-none');
            })
          }else{
            const smsEls = document.querySelectorAll('.smsmsg')
            smsEls.forEach((el)=>{

              el.disabled=true;
              el.classList.add('disabled');
              el.classList.add('d-none');
            })
          }

          // The message boxes are on the form-settings panel only, not on a mobile field's panel.
          if(valj_efb[0].hasOwnProperty('smsnoti')!=false && document.querySelector(`[data-id="newMessageReceived"]`)){

            c= document.querySelector(`[data-id="newMessageReceived`).value
            c= sanitize_text_efb(c ,true);
            Object.assign(valj_efb[0], { sms_msg_new_noti: c });

            if(valj_efb[0].type!="register" && valj_efb[0].type!="login"){
            c= document.querySelector(`[data-id="WeRecivedUrM`).value
            c= sanitize_text_efb(c ,true);
            Object.assign(valj_efb[0], { sms_msg_recived_usr: c });

            c= document.querySelector(`[data-id="responsedMessage`).value
            c= sanitize_text_efb(c ,true);
            Object.assign(valj_efb[0], { sms_msg_responsed_noti:c });
            }else{
              Object.assign(valj_efb[0], { sms_msg_responsed_noti:'' });
              Object.assign(valj_efb[0], { sms_msg_recived_usr: '' });
            }

          }
          if (Number(valj_efb[0].smsnoti) === 1) efb_sms_fill_defaults_efb();
        }

        break;
      case "telegramEnableEl":
        // Telegram is a Pro add-on (AdnTLG): one message, then stop (A4).
        const tlgCap = efb_capability_efb('addon:AdnTLG');
        const tlgPlanOk = tlgCap ? (efb_current_plan_rank_efb() >= 2 || Number(efb_var.addons.AdnTLG)==1) : !(Number(efb_var.addons.AdnTLG)!=1 && typeof efb_addon_can_install_efb === 'function' && !efb_addon_can_install_efb('AdnTLG'));
        if(pro_efb!=true || !tlgPlanOk){
          efb_capability_prompt_efb('setting:telegram_notifications', 1);
          document.getElementById("telegramEnableEl").checked = false;
          document.getElementById("telegramEnableEl").classList.remove('active') ;
          return false;
        }
        if(Number(efb_var.addons.AdnTLG)!=1){
          document.getElementById("telegramEnableEl").classList.remove('active') ;
          let m = efb_var.text.msg_adons.replace('NN',`<b>${efb_var.text.etelegramno || 'Telegram notifications'}</b>`);
          alert_message_efb(efb_var.text.error, m, 20, "danger")
          return false;
        }
        if(indx==-1){indx=0};
          c = el.classList.contains('active')==true ? 1 :0

        valj_efb[indx].hasOwnProperty('telegramnoti')==false ? Object.assign(valj_efb[indx],{'telegramnoti':c}) : valj_efb[indx].telegramnoti = c;

        if(indx!=0){
          if(c==1){
            indx=0;
          }else{
            clss=-1;
            clss= valj_efb.findIndex(x => x.telegramnoti == 1);
          }
        }
        if(indx==0){
          if (c==1){
            const telegramEls = document.querySelectorAll('.telegrammsg')
            telegramEls.forEach((el)=>{
              el.disabled=false;
              el.classList.remove('disabled');
              el.classList.remove('d-none');
            })
          }else{
            const telegramEls = document.querySelectorAll('.telegrammsg')
            telegramEls.forEach((el)=>{
              el.disabled=true;
              el.classList.add('disabled');
              el.classList.add('d-none');
            })
          }

          if(valj_efb[0].hasOwnProperty('telegramnoti')!=false){
            c= document.querySelector(`.telegram-efb[data-id="newMessageReceived"]`)
            if(c){ c= sanitize_text_efb(c.value ,true); Object.assign(valj_efb[0], { telegram_msg_new_noti: c }); }

            if(valj_efb[0].type!="register" && valj_efb[0].type!="login"){
              c= document.querySelector(`.telegram-efb[data-id="responsedMessage"]`)
              if(c){ c= sanitize_text_efb(c.value ,true); Object.assign(valj_efb[0], { telegram_msg_responsed_noti:c }); }
            }else{
              Object.assign(valj_efb[0], { telegram_msg_responsed_noti:'' });
            }
          }
        }

        break;
      case "smsAdminsPhoneNoEl": {
        /* One number or a comma-separated list, in international format.
           Persian/Arabic digits, spaces, dashes and direction marks are
           cleaned first; on a Persian site 09xxxxxxxxx becomes +989xxxxxxxxx.
           (The old single-number branch threw "phone is not defined", so no
           warning appeared and nothing was saved.) */
        const efbIsFaSite = String((efb_var && efb_var.language) || '').toLowerCase().indexOf('fa') === 0;
        const efbCleanPhone = (raw) => {
          let p = String(raw || '')
            .replace(/[\u06F0-\u06F9]/g, (d) => String(d.charCodeAt(0) - 0x06F0))
            .replace(/[\u0660-\u0669]/g, (d) => String(d.charCodeAt(0) - 0x0660))
            .replace(/[\s\-().\u200C\u200E\u200F\u202A-\u202E]/g, '');
          if (p.indexOf('00') === 0) p = '+' + p.slice(2);
          if (efbIsFaSite && /^09[0-9]{9}$/.test(p)) p = '+98' + p.slice(1);
          return p;
        };
        const efbPhones = el.value.split(',').map(efbCleanPhone).filter((p) => p !== '');
        const efbBad = efbPhones.filter((p) => !/^\+[0-9]{8,15}$/.test(p));
        if (efbPhones.length === 0 || efbBad.length) {
          alert_message_efb(efb_var.text.error, efb_var.text.pleaseEnterVaildValue + ` (${efb_esc_efb(efbBad.length ? efbBad.join(', ') : el.value)}) — +989123456789`, 10, "danger");
          valj_efb[0].sms_admins_phone_no = "";
          return false;
        }
        valj_efb[0].sms_admins_phone_no = efbPhones.join(',');
        el.value = valj_efb[0].sms_admins_phone_no;
        return true;
      }
      case "formNameEl":
        valj_efb[0].formName = sanitize_text_efb(el.value)
        break;
      case "trackingCodeEl":
        valj_efb[0].trackingCode =  el.classList.contains('active') ? true : false;

        break;
      case "thankYouMessageDoneEl":
        valj_efb[0].thank_you_message.done = sanitize_text_efb(el.value);
        break;
      case "thankYouMessageEl":
        valj_efb[0].thank_you_message.thankYou = sanitize_text_efb(el.value);
        break;
      case "thankYouMessageConfirmationCodeEl":
        valj_efb[0].thank_you_message.trackingCode = sanitize_text_efb(el.value);
        break;
      case "thankYouMessageErrorEl":
        valj_efb[0].thank_you_message.error = sanitize_text_efb(el.value);
        break;
      case "thankYouMessagepleaseFillInRequiredFieldsEl":
        valj_efb[0].thank_you_message.pleaseFillInRequiredFields = sanitize_text_efb(el.value);
        break;
      case "captchaEl":

          fun_add_Class_captcha=(state)=>{

           state ?   document.getElementById('dropZoneEFB').classList.add('captcha') : document.getElementById('dropZoneEFB').classList.remove('captcha')

          }
        // F12: the form's CAPTCHA service must have its keys (efbSpamCaptchaReady: its own service, else the site's).
        const efbCaptchaReady = typeof efbSpamCaptchaReady === 'function' ? efbSpamCaptchaReady(valj_efb[0]) : efb_var.captcha == "true";
        if (efbCaptchaReady && valj_efb[0].type != "payment") {
          valj_efb[0].captcha = el.classList.contains('active')==true ? true : false
          fun_add_Class_captcha(valj_efb[0].captcha);
          if(document.getElementById('recaptcha_efb')) el.classList.contains('active') == true ? document.getElementById('recaptcha_efb').classList.remove('d-none') : document.getElementById('recaptcha_efb').classList.add('d-none')

        } else if (valj_efb[0].type == "payment") {
          el.classList.remove('active');
          fun_add_Class_captcha(false);
          alert_message_efb(efb_var.text.reCAPTCHA, efb_var.text.paymentNcaptcha, 20, "danger");
          return;
        }
        if (!efbCaptchaReady){
          el.classList.remove('active');
       }
        break;
      case "captchaProviderEl":
      case "rc3ThresholdEl":
      case "spamOffEl":
      case "spamAkismetEl":
        // F12: the form's CAPTCHA service, v3 score and spam settings (spam-builder-efb.js).
        if (typeof efbSpamBuilderChange === 'function') efbSpamBuilderChange(el);
        break;
      case "shieldSilentCaptchaEl":
        const shieldAvailable = efb_var.shield_available === true || efb_var.shield_available === 1 || efb_var.shield_available === '1' || efb_var.shield_available === 'true';
        if (!shieldAvailable) {
          return;
        }
        valj_efb[0].shield_silent_captcha = el.classList.contains('active') == true ? true : false;
        break;
      case "showSIconsEl":
        valj_efb[0].show_icon =  el.classList.contains('active')==true ? true : false
        /* The toggle reads "hide", so the picker belongs to its off state. */
        efbTogglePickerEfb('steps_style', valj_efb[0].show_icon !== true);
        break;
      case "showSprosiEl":
        valj_efb[0].show_pro_bar = el.classList.contains('active')==true ? true : false
        efbTogglePickerEfb('progress_style', valj_efb[0].show_pro_bar !== true);
        break;
      case "showformLoggedEl":

        valj_efb[0].stateForm = el.classList.contains('active')==true ? true : false
        break;
      case 'emailNotiContainsEl':
        if(!efb_capability_available_efb('setting:email_noti_type', pro_efb==true)){
          efb_capability_prompt_efb('setting:email_noti_type', 3);
          // Keep showing what the form really sends (the stored choice, or the
          // default "content and link"); a blank select looked like no email.
          el.value = (valj_efb[0].email_noti_type || 'msg');
          break;
        }
        if(valj_efb[0].hasOwnProperty('email_noti_type')==false) Object.assign(valj_efb[0],{'email_noti_type':el.options[el.selectedIndex].value})
        valj_efb[0].email_noti_type = el.options[el.selectedIndex].value;

        break;
      case "placeholderEl":
        document.querySelector(`[data-id="${valj_efb[indx].id_}-el"]`).placeholder = sanitize_text_efb(el.value);

        valj_efb[indx].placeholder = sanitize_text_efb(el.value);
        break;
      case "maskPresetEl": {
        // F01: preset id, "custom" or "" (no mask). An empty choice removes every mask key.
        const row = valj_efb[indx];
        const v = String(el.value || '');
        if (v !== '' && v !== 'custom' && v !== 'numeric' && !/^[a-z]{2,4}\.[a-z0-9_]{2,40}$/.test(v)) break;
        const prevDef = efb_masks_preset_efb(row.mask_preset || '');
        const def = efb_masks_preset_efb(v);
        if (v === '') {
          for (const k of Object.keys(row)) { if (/^(mask_|num_)/.test(k)) delete row[k]; }
          if (prevDef && row.placeholder === prevDef.placeholder) row.placeholder = '';
        } else {
          row.mask_preset = v;
          if (def && def.placeholder) {
            const ph = typeof row.placeholder === 'string' ? row.placeholder : '';
            // A new field from the palette carries the field type's name as placeholder ("Text",
            // sampleElpush_efb); that is the builder's default, not the owner's text.
            const paletteDefault = efb_var.text[row.elementId || row.type];
            if (ph === '' || (prevDef && ph === prevDef.placeholder) || (typeof paletteDefault === 'string' && ph === paletteDefault)) row.placeholder = def.placeholder;
          }
          const hasLen = (k) => row.hasOwnProperty(k) && String(row[k]) !== '' && String(row[k]) !== '0';
          if ((hasLen('milen') || hasLen('mlen')) && window.confirm(efb_adm_plain_efb(efb_var.text.mskLenReplaced || 'This format sets the length. Remove the minimum and maximum length?'))) {
            delete row.milen; delete row.mlen;
            const a = document.getElementById('miLenEl'); if (a) a.value = '';
            const b = document.getElementById('mLenEl'); if (b) b.value = '';
          }
        }
        const phEl = document.getElementById('placeholderEl');
        if (phEl) phEl.value = row.placeholder || '';
        efb_masks_panel_state_efb(row);
        efb_masks_canvas_efb(row);
        break;
      }
      case "maskCustomEl": {
        const row = valj_efb[indx];
        const v = sanitize_mask_efb(el.value);
        const err = document.getElementById('maskCustomErrEl');
        const ok = typeof EfbMasks !== 'undefined' ? EfbMasks.checkMask(v) : false;
        if (!ok) {
          el.classList.add('is-invalid');
          if (err) err.classList.remove('d-none');
          const prev = document.getElementById('maskPreviewEl'); if (prev) prev.textContent = '';
          if (v !== '') alert_message_efb('', efb_var.text.mskInvalidMask || 'This mask is not valid.', 8, 'warning');
          break;
        }
        el.classList.remove('is-invalid');
        if (err) err.classList.add('d-none');
        el.value = v;
        row.mask_custom = v;
        efb_masks_panel_state_efb(row);
        efb_masks_canvas_efb(row);
        break;
      }
      case "numGroupEl": case "numRadixEl": case "numDigitsEl": case "numGroupingEl":
      case "numMinEl": case "numMaxEl": case "numPrefixEl": case "numSuffixEl": {
        // F01-I1: numeric mode settings; numDef() decides what is valid, so the stored keys match the runtime.
        const key = { numGroupEl: 'num_group', numRadixEl: 'num_radix', numDigitsEl: 'num_digits', numGroupingEl: 'num_grouping', numMinEl: 'num_min', numMaxEl: 'num_max', numPrefixEl: 'num_prefix', numSuffixEl: 'num_suffix' }[el.id];
        const row = valj_efb[indx];
        const v = String(el.value);
        const probe = EfbMasks.numDef(Object.assign({}, row, { [key]: v }));
        const ok = { num_group: probe.group === v, num_radix: probe.radix === v, num_digits: String(probe.digits) === v, num_grouping: probe.grouping === v,
          num_min: probe.min === v, num_max: probe.max === v, num_prefix: probe.prefix === v, num_suffix: probe.suffix === v }[key];
        if (v === '' && key !== 'num_group') { delete row[key]; el.classList.remove('is-invalid'); break; }
        if (!ok) { el.classList.add('is-invalid'); break; }
        el.classList.remove('is-invalid');
        row[key] = v;
        break;
      }
      case "numFixedEl": case "numNegativeEl": {
        valj_efb[indx][el.id === 'numFixedEl' ? 'num_digits_fixed' : 'num_negative'] = el.checked ? '1' : '0';
        break;
      }
      case "maskCaseEl": {
        const v = el.value === 'upper' || el.value === 'lower' ? el.value : '';
        if (v === '') delete valj_efb[indx].mask_case; else valj_efb[indx].mask_case = v;
        efb_masks_canvas_efb(valj_efb[indx]);
        break;
      }
      case "maskChecksumEl": {
        const v = ['', 'luhn', 'iso7064_mod97_10', 'iran_national_code', 'verhoeff'].includes(el.value) ? el.value : '';
        if (v === '') delete valj_efb[indx].mask_checksum; else valj_efb[indx].mask_checksum = v;
        break;
      }
      case "maskStoreCanonicalEl":
      case "maskStoreDisplayEl":
        if (el.checked) valj_efb[indx].mask_store = el.value === 'display' ? 'display' : 'canonical';
        break;
      case "inputmodeEl": {
        // F01-H: mobile keyboard. "auto" (or anything not on the list) removes the key: the preset's
        // keyboard, or no attribute at all, as before.
        const row = valj_efb[indx];
        const v = ['text', 'numeric', 'decimal', 'tel', 'email', 'url', 'none'].includes(el.value) ? el.value : 'auto';
        if (v === 'auto') delete row.inputmode; else row.inputmode = v;
        const inp = document.getElementById(`${row.id_}_`);
        if (inp) {
          const def = efb_masks_preset_efb(row.mask_preset || '');
          const eff = v !== 'auto' ? v : (def && def.inputmode ? def.inputmode : (row.mask_preset === 'custom' ? (efb_mask_attrs_efb(row, 'text').attrs.match(/inputmode="([a-z]+)"/) || [])[1] : '')) || '';
          if (eff) inp.setAttribute('inputmode', eff); else inp.removeAttribute('inputmode');
        }
        break;
      }
      case "maskStrictEl":
        valj_efb[indx].mask_strict = el.classList.contains('active') ? 1 : 0;
        el.setAttribute('aria-pressed', valj_efb[indx].mask_strict ? 'true' : 'false');
        break;
      case "customRequiredMsgEl":
        // Save custom required validation message for the field
        if(valj_efb[indx].hasOwnProperty('customRequiredMsg')==false) Object.assign(valj_efb[indx],{'customRequiredMsg':''})
        valj_efb[indx].customRequiredMsg = sanitize_text_efb(el.value);
        break;
      case "enableConEl":
         clss=true;
         const show_l_o =()=>{
          document.getElementById('logic_options').classList.remove('d-none');
          document.getElementById('logic_options').classList.add('d-block');
         }
         postId =el.dataset.setid;
          if(valj_efb[0].hasOwnProperty('logic')==false) {
            Object.assign(valj_efb[0],{'logic':true})
            Object.assign(valj_efb[0],{'conditions':[]})
            clss=false;
          }
          c =  el.classList.contains('active')==true ? true : false

          if(clss==true){
            clss= valj_efb[0].conditions.findIndex(x=>x.id_==postId)
            if(clss!=-1){
              valj_efb[0].conditions[clss].state=c;
              if (c==false){
                document.getElementById('logic_options').classList.remove('d-block');
                document.getElementById('logic_options').classList.add('d-none');
              }else{
                show_l_o();
                valj_efb[0].logic =true;
              }
            }else{
              if(c==true){
                show_l_o();
                valj_efb[0].conditions.push({id_:postId, state:c,show:true, condition:[{no:"0" , term:'is' , one:'', two:''}]});
              }
            }
          }else{
            show_l_o();
            valj_efb[0].conditions.push({id_:postId, state:c,show:true, condition:[{no:"0" , term:'is' , one:'', two:''}]});

          }

          if(c==false || c==0){

           for(var i=0 ; i<valj_efb[0].conditions.length ; i++){

            if(valj_efb[0].conditions[i].state==true) c=true;
           }
           if(c!=true) valj_efb[0].logic=false;
          }

          break;
      case "valueEl":

        if (el.dataset.tag != 'yesNo' && el.dataset.tag != 'heading' && el.dataset.tag != 'textarea' && el.dataset.tag != 'link') {
          c= sanitize_text_efb(el.value);
          if (['number', 'range', 'prcfld'].includes(valj_efb[indx].type) && !/\{/.test(c)) {
            // The start of a number: read as it is written (۱۲, 12,50), kept as the clean number; no number: said, the old one back.
            // Of a slider with two handles: both ends, 20..60 or 20 – 60.
            const dual = valj_efb[indx].type == 'range' && valj_efb[indx].range_mode === 'dual', read = (v) => EFBInline.readNumber(v, { money: valj_efb[indx].type == 'prcfld' });
            const ends = dual && c !== '' ? c.split(/\s*(?:\.\.|–|—|\s-\s)\s*/).map(read) : [];
            const nr = el.validity && el.validity.badInput ? null : dual && c !== '' ? (ends.length === 2 && ends.every((x) => x) && Number(ends[0]) <= Number(ends[1]) ? ends.join('..') : null) : read(c);
            if (nr === null) {
              el.value = valj_efb[indx].value || '';
              alert_message_efb('', String(efb_var.text.mskFormat_ || efb_var.text.mnvvXXX_).replace('%1$s', '<b>' + efb_var.text.defaultValue + '</b>').replace('%s', '<b>' + efb_var.text.defaultValue + '</b>').replace('%2$s', dual ? '20 – 60' : '12.50'), 15, 'warning');
              break;
            }
            c = nr;
            if (el.value !== c) el.value = c;
          }
          document.getElementById(`${valj_efb[indx].id_}_`).value = c;
          valj_efb[indx].value = c;
           if(valj_efb[indx].type=='range'){
            document.getElementById(`${valj_efb[indx].id_}_rv`).textContent = c === '' ? '–' : c.replace('..', ' – ');
           }
        } else if (el.dataset.tag == 'heading' ||el.dataset.tag == 'link' ||el.dataset.tag == 'textarea') {
          c= el.dataset.tag=='textarea' ? sanitize_text_efb(el.value ,true) : sanitize_text_efb(el.value);
          document.getElementById(`${valj_efb[indx].id_}_`).innerHTML = text_nr_efb(efb_esc_efb(c),0);
          valj_efb[indx].value = c;
        } else {
          c= sanitize_text_efb(el.value);
          id = `${valj_efb[indx].id_}_${el.dataset.no}`
          document.getElementById(id).value = c;
          document.getElementById(`${id}_lab`).innerHTML = efb_esc_efb(c);
          el.dataset.no == 1 ? valj_efb[indx].button_1_text = c : valj_efb[indx].button_2_text = c

        }
        break;
        case "classesEl": {
        // Stored for every type, also one that has no element for its classes on the canvas (total, matrix, group …).
        const cssRow = valj_efb[indx];
        if (!cssRow) break;
        const cssOut = [...new Set(String(el.value).match(EFB_CSS_OUT_EFB) || [])].join(' ');
        const cssOld = efb_css_classes_efb(cssRow.classes).split(' ').filter(Boolean);
        cssRow.classes = efb_css_classes_efb(el.value);
        el.value = cssRow.classes;
        if (cssOut !== '') efb_box_note_efb(el, efb_adm_plain_efb(efb_var.text.addrPlaceCharsX || '%1$s cannot have these characters: %2$s').replace('%1$s', () => efb_adm_plain_efb(efb_var.text.cSSClasses)).replace('%2$s', () => cssOut));
        else efb_box_note_efb(el, '');
        for (const d of document.querySelectorAll(`[data-css='${cssRow.id_}']`)) {
          d.classList.remove(...cssOld);
          d.classList.add(...cssRow.classes.split(' ').filter(Boolean));
        }
        if (cssRow.type === 'section' && typeof efbLayoutSectionRedraw === 'function') efbLayoutSectionRedraw(indx);
        if (cssRow.type === 'pdfview' && typeof efbLayoutPdfRedraw === 'function') efbLayoutPdfRedraw(indx);
        break;
      }
      case "sizeEl":
        postId = document.getElementById(`${valj_efb[indx].id_}_labG`)
        if (valj_efb[indx].hasOwnProperty('size')) Object.assign(valj_efb[indx],{size:100});
        const op = el.options[el.selectedIndex].value;
        valj_efb[indx].size = op;
        if (typeof currentViewEfb === 'undefined' || currentViewEfb !== 'mobile') {
          get_position_col_el(valj_efb[indx].dataId, true);
        }
        break;
      case "mobileSizeEl":
        efbSetViewPropEfb(valj_efb[indx].dataId, 'size', el.options[el.selectedIndex].value, 'mobile');
        break;
      case "cornerEl":

        const co = el.options[el.selectedIndex].value;
        if (el.dataset.side == "undefined" || el.dataset.side == "") {
          valj_efb[indx].corner = co;
          postId = el.dataset.tag != 'dadfile' ? `${valj_efb[indx].id_}_` : `${valj_efb[indx].id_}_box`
          let cornEl = document.getElementById(postId);
          if (fun_el_select_in_efb(el.dataset.tag)) cornEl = el.dataset.tag == 'conturyList' || el.dataset.tag == 'stateProvince' || el.dataset.tag == 'cityList' || el.dataset.tag == 'select' ? document.getElementById(`${postId}options`) : document.getElementById(`${id}ms`)

          cornEl.classList.toggle('efb-square')
          if (el.dataset.tag == 'dadfile' || el.dataset.tag == 'esign') document.getElementById(`${valj_efb[indx].id_}_b`).classList.toggle('efb-square')

        } else {
          valj_efb[0].corner = co;
          postId = document.getElementById('btn_send_efb');

          document.getElementById('next_efb').classList.toggle('efb-square')
          document.getElementById('prev_efb').classList.toggle('efb-square')
        }
        break;
      case "labelFontSizeEl":
        valj_efb[indx].label_text_size = el.options[el.selectedIndex].value;
        if (typeof currentViewEfb !== 'undefined' && currentViewEfb === 'mobile') break;
        let fontleb = document.getElementById(`${valj_efb[indx].id_}_lab`);
        const sizef = el.options[el.selectedIndex].value
        fontleb.className = fontSizeChangerEfb(fontleb.className, sizef)
        if (el.dataset.tag == "step") { let iconTag = document.getElementById(`${valj_efb[indx].id_}_icon`); iconTag.className = fontSizeChangerEfb(iconTag.className, sizef); }
        break;
      case "mobileLabelFontSizeEl":
        efbSetViewPropEfb(valj_efb[indx].dataId, 'label_text_size', el.options[el.selectedIndex].value, 'mobile');
        break;
      case "optnsStyleEl":
        valj_efb[indx].op_style = el.options[el.selectedIndex].value;
        if (typeof currentViewEfb !== 'undefined' && currentViewEfb === 'mobile') break;
        c =document.getElementById(`${valj_efb[indx].id_}_options`);
        if(valj_efb[indx].op_style!="1"){
          if(!c.classList.contains('row')) c.className += ' row col-md-12';

          clss = valj_efb[indx].op_style=="2" ? 'col-md-6' : 'col-md-4'
          for (let v of document.querySelectorAll(`[data-parent='${valj_efb[indx].id_}'].form-check`)){
            v.className = colMdRemoveEfb(v.className);
            v.classList.add(clss)

          }

        }else{
          if(c.classList.contains('row')){
             c.classList.remove('row'); c.classList.remove('col-md-12')
             for (let v of document.querySelectorAll(`[data-parent='${valj_efb[indx].id_}'].form-check`)){
              v.className = colMdRemoveEfb(v.className);

            }
            }
        }
        break;
      case "mobileOptnsStyleEl":
        efbSetViewPropEfb(valj_efb[indx].dataId, 'op_style', el.options[el.selectedIndex].value, 'mobile');
        break;
      case "thankYouTypeEl":
        valj_efb[0].thank_you = el.options[el.selectedIndex].value;
        const els =document.querySelectorAll(`.efb.tnxmsg`)
        el = document.getElementById('tnxrdrct');

        if(valj_efb[0].thank_you!='msg'){
          for (let i = 0; i < els.length; i++) {
            els[i].classList.remove('d-block');
            els[i].classList.add('d-none');
          }
         el.classList.remove('d-none');
         el.classList.add('d-block');
        }else{
          for (let i = 0; i < els.length; i++) {
            els[i].classList.remove('d-none');
            els[i].classList.add('d-block');
          }
          el.classList.remove('d-block');
          el.classList.add('d-none');
        }
         if(pro_efb!=true){
          valj_efb[0].thank_you ='msg';
          valj_efb[0].rePage = '';
        }
        break;
      case "thankYouredirectEl":

        postId = el.value.match(/^https?:\/\/(?:www\.)?[-a-zA-Z0-9@:%._\+~#=]{1,256}\.[a-zA-Z0-9()]{1,6}\b(?:[-a-zA-Z0-9()@:%_\+.~#?!&\/=;',]*)$/gi)
        if(!efb_capability_available_efb('setting:thank_you_redirect', pro_efb==true)){
          // Free Plus and Pro both have the redirect, so the dialog says so (A4, B3 registry).
          efb_capability_prompt_efb('setting:thank_you_redirect', 3);
          valj_efb[0].thank_you ='msg';
          valj_efb[0].rePage = '';
          break;
        }
       if (postId != null) {
        // The one encoder (new-efb.js); the panel shows it back with efb_url_from_storage_efb (A3).
        valj_efb[0].rePage = efb_url_to_storage_efb(el.value);
        valj_efb[0].thank_you ='rdrct';
       }else{
        valj_efb[0].thank_you ='msg';
        valj_efb[0].rePage = '';
        alert_message_efb(efb_var.text.error, efb_var.text.enterValidURL,8,'warning');
       }

        break;
      case "paymentGetWayEl":
        valj_efb[0].payment = el.options[el.selectedIndex].value;

        break;
      case "paymentMethodEl":
        valj_efb[0].paymentmethod = el.options[el.selectedIndex].value;

        el = document.getElementById('chargeEfb')
        if (valj_efb[0].paymentmethod == 'charge') {
          el.innerHTML = efb_var.text.onetime;
          if (el.classList.contains('one') == false) el.classList.add('one')
        } else {
          id = `${valj_efb[0].paymentmethod}ly`;

          el.innerHTML = efb_var.text[id];
          if (el.classList.contains('one') == false) el.classList.remove('one')
        }

        break;
      case "formTypeEl":
        const oldFormType = valj_efb[0].type;
        valj_efb[0].type = el.options[el.selectedIndex].value;
        form_type_emsFormBuilder = valj_efb[0].type;

        // Update thank you messages based on form type if user hasn't customized them
        if (typeof getDefaultThankYouByType === 'function') {
          const newDefaults = getDefaultThankYouByType(valj_efb[0].type);

          // Update thankYou if it's still a default value
          if (typeof isDefaultThankYou === 'function' && isDefaultThankYou(valj_efb[0].thank_you_message.thankYou)) {
            valj_efb[0].thank_you_message.thankYou = newDefaults.thankYou;
            const thankYouInput = document.getElementById('thankYouMessageEl');
            if (thankYouInput) thankYouInput.value = newDefaults.thankYou;
          }

          // Update done if it's still a default value
          if (typeof isDefaultDone === 'function' && isDefaultDone(valj_efb[0].thank_you_message.done)) {
            valj_efb[0].thank_you_message.done = newDefaults.done;
            const doneInput = document.getElementById('thankYouMessageDoneEl');
            if (doneInput) doneInput.value = newDefaults.done;
          }
        }

        const surveyChartWrapper = document.getElementById('surveyChartOptionsWrapper');
        if (surveyChartWrapper) {
          if (valj_efb[0].type === 'survey') {
            surveyChartWrapper.classList.remove('d-none');
          } else {
            surveyChartWrapper.classList.add('d-none');
          }
        }
        const publicResultsToggles = document.querySelectorAll('.survey-public-results-toggle');
        publicResultsToggles.forEach(toggle => {
          if (valj_efb[0].type === 'survey') {
            toggle.classList.remove('d-none');
          } else {
            toggle.classList.add('d-none');
          }
        });
        // B4: login / register add the fields their handler reads; leaving them asks first.
        if (typeof efb_after_form_type_change_efb === 'function') efb_after_form_type_change_efb(oldFormType, valj_efb[0].type);
        break;
      case "prvNoStoreEl": {
        // F13: entries are not stored; "code and link only" has nothing to link to, so the
        // notification falls back to "content and link" and that choice is disabled.
        const on = el.classList.contains('active') == true;
        valj_efb[0].prv_nostore = on ? '1' : '0';
        el.setAttribute('aria-pressed', on ? 'true' : 'false');
        const note = document.getElementById('prvNoStoreNote');
        if (note) note.classList.toggle('d-none', !on);
        if (on && valj_efb[0].email_noti_type === 'cc') valj_efb[0].email_noti_type = 'msg';
        const sel = document.getElementById('emailNotiContainsEl');
        if (sel) {
          const cc = sel.querySelector('option[value="cc"]');
          if (cc) cc.disabled = on;
          if (on && sel.value === 'cc') sel.value = 'msg';
        }
        break;
      }
      case "prvIdFieldEl": {
        // F13: '' = automatic (email_to, then any email field); else the id_ of an email field.
        const v = el.options[el.selectedIndex].value;
        valj_efb[0].prv_id_field = valj_efb.some((x, i) => i > 0 && x && x.type === 'email' && x.id_ === v) ? v : '';
        break;
      }
      case "prvPiiEl": {
        // F13: per field, '' = by type, '1' = cleared when anonymizing, '0' = kept.
        const v = el.options[el.selectedIndex].value;
        valj_efb[indx].prv_pii = ['1', '0'].includes(v) ? v : '';
        break;
      }
      case "prvIpEl": {
        // F13: '' = follow the site's setting; the server allow-lists the value again on save.
        const v = el.options[el.selectedIndex].value;
        valj_efb[0].prv_ip = ['store', 'anon', 'none'].includes(v) ? v : '';
        break;
      }
      case "prvDaysEl": {
        // F13: '' = the site's setting, 0 = never for this form, else 1-3650 days. Persian and
        // Arabic digits are accepted; the server normalises again on save.
        const raw = String(el.value || '').replace(/[\u06F0-\u06F9]/g, (d) => String(d.charCodeAt(0) - 0x06F0)).replace(/[\u0660-\u0669]/g, (d) => String(d.charCodeAt(0) - 0x0660)).replace(/[^0-9]/g, '').slice(0, 4);
        const v = raw === '' ? '' : String(Math.min(3650, Number(raw)));
        if (el.value !== v) el.value = v;
        valj_efb[0].prv_days = v;
        break;
      }
      case "surveyChartTypeEl":
        if (!valj_efb[0].hasOwnProperty('survey_chart_type')) {
          Object.assign(valj_efb[0], { survey_chart_type: 'none' });
        }
        valj_efb[0].survey_chart_type = el.options[el.selectedIndex].value;
        break;
      case "loadingTypeEl":
        if(!efb_capability_available_efb('setting:loading_type', pro_efb==true)){
          efb_capability_prompt_efb('setting:loading_type', 3);
          return;
        }else{
          valj_efb[0].loading_type ='bars';
          if (!valj_efb[0].hasOwnProperty('loading_type')) {
            Object.assign(valj_efb[0], { loading_type: 'bars' });
          }
          valj_efb[0].loading_type = el.options[el.selectedIndex].value;
          updateLoadingPreview();
        }
        break;
      case "loadingColorEl":
        if(!efb_capability_available_efb('setting:loading_type', pro_efb==true)){
          efb_capability_prompt_efb('setting:loading_type', 3);
          return;
        }else{
          if (!valj_efb[0].hasOwnProperty('loading_color')) {
            Object.assign(valj_efb[0], { loading_color: '#abb8c3' });
          }
          valj_efb[0].loading_color = el.value;
          const colorTextEl = document.getElementById('loadingColorTextEl');
          if (colorTextEl) colorTextEl.value = el.value;
          updateLoadingPreview();
        }
        break;
      case "currencyTypeEl":
        if(valj_efb[0].hasOwnProperty('currency')==false) Object.assign(valj_efb[0],{'currency':'USD '})
        valj_efb[0].currency = el.options[el.selectedIndex].value.slice(0, 3);
        for (const l of document.querySelectorAll(".totalpayEfb")) {
         if(l.classList.contains('ir')==false) l.innerHTML = Number(0).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: valj_efb[0].currency })
        }
        funRefreshPricesEfb();

        break;
      case "fileTypeEl":
        valj_efb[indx].file = el.options[el.selectedIndex].value;

        valj_efb[indx].value = el.options[el.selectedIndex].value;
        let nfile = el.options[el.selectedIndex].value.toLowerCase();
        nfile = efb_var.text[nfile];
        if(el.options[el.selectedIndex].value=='customize'){nfile =valj_efb[indx].file_ctype}

        if (document.getElementById(`${valj_efb[indx].id_}_txt`)) document.getElementById(`${valj_efb[indx].id_}_txt`).innerHTML = `${efb_var.text.dragAndDropA} ${efb_esc_efb(nfile)}`
        const elc = document.getElementById(`fileCustomizeTypleEls`) ? document.getElementById(`fileCustomizeTypleEls`) :null;
        if(valj_efb[indx].file=='customize'){
          document.getElementById(`fileCustomizeTypleEls`).classList.remove('d-none');
          document.getElementById(`fileCustomizeTypleEls`).classList.add('d-block');
          c= document.getElementById(`fileCustomizeTypleEl`).value;
          valj_efb[indx].hasOwnProperty('file_ctype')==false ? Object.assign(valj_efb[indx],{'file_ctype':c}) : valj_efb[indx].file_ctype = c;
          nfile = c.toLowerCase();
        }else if(elc!=null){
          document.getElementById(`fileCustomizeTypleEls`).classList.remove('d-block');
          document.getElementById(`fileCustomizeTypleEls`).classList.add('d-none');
        }

        if (document.getElementById(`${valj_efb[indx].id_}_txt`)) document.getElementById(`${valj_efb[indx].id_}_txt`).innerHTML = `${efb_var.text.dragAndDropA} ${efb_esc_efb(nfile)}`
        // F07: the camera only for image / media presets, resizing only where images arrive (§5).
        if (typeof efb_up_preset_changed_efb === 'function') efb_up_preset_changed_efb(valj_efb[indx]);
        break;
      case 'fileSizeMaxEl':
        valj_efb[indx].hasOwnProperty('max_fsize')==false ? Object.assign(valj_efb[indx],{'max_fsize':el.value}) : valj_efb[indx].max_fsize = el.value;
        // Host awareness: warn live when the field limit exceeds the hosting's
        // upload_max_filesize (efb_var.upload_max, MB) - uploads would fail.
        if (document.getElementById('fileSizeMaxWarnEfb')) {
          const hostMaxEfb = Number(efb_var.upload_max) || 0;
          document.getElementById('fileSizeMaxWarnEfb').classList.toggle('d-none', !(hostMaxEfb > 0 && Number(el.value) > hostMaxEfb));
        }
        if (typeof efb_up_after_change_efb === 'function') efb_up_after_change_efb(valj_efb[indx], 'max_fsize');
        break;
      // Recorder settings live-update the widget shell (id `X_`), so the builder
      // preview behaves with the new values immediately. docs/recorder-fields.md §3.
      case 'recorderQualityEl':
        valj_efb[indx].hasOwnProperty('record_quality')==false ? Object.assign(valj_efb[indx],{'record_quality':el.value}) : valj_efb[indx].record_quality = el.value;
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.quality = el.value;
        break;
      case 'recorderDurationEl':
        valj_efb[indx].hasOwnProperty('max_duration')==false ? Object.assign(valj_efb[indx],{'max_duration':el.value}) : valj_efb[indx].max_duration = el.value;
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.duration = el.value;
        break;
      case 'recorderCountdownEl':
        valj_efb[indx].rec_countdown = el.value;
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.countdown = el.value;
        break;
      case 'recorderFacingEl':
        valj_efb[indx].rec_facing = el.value === 'environment' ? 'environment' : 'user';
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.facing = valj_efb[indx].rec_facing;
        break;
      case 'recorderMirrorEl':
        valj_efb[indx].rec_mirror = el.classList.contains('active') ? 1 : 0;
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.mirror = valj_efb[indx].rec_mirror;
        break;
      case 'recorderNoiseEl':
        valj_efb[indx].rec_noise = el.classList.contains('active') ? 1 : 0;
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.noise = valj_efb[indx].rec_noise;
        break;
      case 'recorderDownloadEl':
        valj_efb[indx].rec_download = el.classList.contains('active') ? 1 : 0;
        if (document.getElementById(`${valj_efb[indx].id_}_`)) document.getElementById(`${valj_efb[indx].id_}_`).dataset.download = valj_efb[indx].rec_download;
        break;
      case 'recorderWatermarkEl':
        valj_efb[indx].rec_watermark = el.classList.contains('active') ? 1 : 0;
        // The watermark is markup-conditional on the frontend; in the builder
        // preview just show/hide the existing overlay if it was rendered.
        if (document.getElementById(`${valj_efb[indx].id_}-watermark`)) {
          document.getElementById(`${valj_efb[indx].id_}-watermark`).classList.toggle('d-none', valj_efb[indx].rec_watermark !== 1);
        }
        break;
      case'fileCustomizeTypleEl':
        // ".PDF; jpg png" is what people write: any separator, a dot and capitals are fine.
        c = Array.from(new Set(el.value.toLowerCase().split(/[\s,;،؛]+/).map(v => v.replace(/^[*.]+/, '')).filter(Boolean))).join(', ');
        if (c === '') c = 'jpg, png, pdf';
        for(let v of c.split(', ')){

          if(v.match(/^[a-z0-9]+$/)==null){
            alert_message_efb(efb_var.text.error,efb_var.text.editField +'>'+efb_var.text.file_cstm +'</br>'+ efb_var.text.pleaseEnterVaildValue + ` (${efb_esc_efb(v)})`, 15, "danger");
            return false;
          }
        }

        el.value = c;
        valj_efb[indx].hasOwnProperty('file_ctype')==false ? Object.assign(valj_efb[indx],{'file_ctype':c}) : valj_efb[indx].file_ctype = c;

        if (document.getElementById(`${valj_efb[indx].id_}_txt`)) document.getElementById(`${valj_efb[indx].id_}_txt`).innerHTML = `${efb_var.text.dragAndDropA} ${c}`

        break;

      case "btnColorEl":
        color = el.value;

        clss = switch_color_efb(color);
        if (clss.includes('colorDEfb')) { addStyleColorBodyEfb(clss, color, "btn", indx); }
        if (indx != 0) {
          if (el.dataset.tag != "yesNo") {
            if ((indx == 0 && valj_efb[indx].step == 1) || indx > 0) {
              document.getElementById(`${valj_efb[indx].id_}_b`).className = colorBtnChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b`).className, "btn-" + clss)
            } else {
              document.getElementById(`prev_efb`).className = colorBtnChangerEfb(document.getElementById(`prev_efb`).className, "btn-" + clss)
              document.getElementById(`next_efb`).className = colorBtnChangerEfb(document.getElementById(`next_efb`).className, "btn-" + clss)
            }
          } else {
            document.getElementById(`${valj_efb[indx].id_}_b_1`).className = colorBtnChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b_1`).className, "btn-" + clss)
            document.getElementById(`${valj_efb[indx].id_}_b_2`).className = colorBtnChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b_2`).className, "btn-" + clss)
          }
        } else {
          document.getElementById(`btn_send_efb`).className = colorBtnChangerEfb(document.getElementById(`btn_send_efb`).className, "btn-" + clss)
          document.getElementById(`next_efb`).className = colorBtnChangerEfb(document.getElementById(`next_efb`).className, "btn-" + clss)
          document.getElementById(`prev_efb`).className = colorBtnChangerEfb(document.getElementById(`prev_efb`).className, "btn-" + clss)
        }
        valj_efb[indx].button_color = "btn-" + clss;
        if (indx == 0) setTimeout(efbBtnContrastNoteEfb, 0); // B5 hand-off: the buttons' label against the new colour

        if (clss.includes('colorDEfb')) {
          valj_efb[indx].style_btn_color ? valj_efb[indx].style_btn_color = color : Object.assign(valj_efb[indx], { style_btn_color: color });
        }

        break;
      case "selectColorEl":
        color = el.value;
        c = switch_color_efb(color);
        if (c.includes('colorDEfb')) {
          addStyleColorBodyEfb(c, color, "text", indx);
        }
        postId = ''
        if (el.dataset.el == "label") {
          valj_efb[indx].label_text_color = "text-" + c;
          postId = valj_efb[indx].type != 'step' ? '_labG' : '_lab'
        }
        else if (el.dataset.el == "description") {
          valj_efb[indx].message_text_color = "text-" + c;
          postId = '-des'
        }
        else if (el.dataset.el == "icon") {
          valj_efb[indx].icon_color = "text-" + c;
          postId = '_icon'
        } else if (el.dataset.el == "el") {
          valj_efb[indx].el_text_color = "text-" + c;
          postId = '_'
          if (indx == 0) setTimeout(efbBtnContrastNoteEfb, 0); // B5 hand-off: the buttons' label colour
        }
         else if (el.dataset.el == "clrdoneMessageEfb") {
          valj_efb[0].clrdoneMessageEfb = "text-" + c;
          return;
        }
         else if (el.dataset.el == "clrdoneTitleEfb") {
          valj_efb[0].clrdoneTitleEfb = "text-" + c;
          return;
        }
         else if (el.dataset.el == "clrdoniconEfb") {
          valj_efb[0].clrdoniconEfb = "text-" + c;
          return;
        }
         else if (el.dataset.el == "progessbar") {
          valj_efb[0].hasOwnProperty('prg_bar_color')==false ?  Object.assign(valj_efb[0],{'prg_bar_color':"btn-" + c}) : valj_efb[0].prg_bar_color = "btn-" + c;
          return;
        }

        if (el.dataset.tag != "form" && el.dataset.tag != "payment" &&
            el.dataset.tag != "login" && el.dataset.tag != "register" &&
            el.dataset.tag != "survey" &&
          ((el.dataset.tag == "select" && el.dataset.el != "el")
            || (el.dataset.tag == "radio" && el.dataset.el != "el")
            || (el.dataset.tag == "checkbox" && el.dataset.el != "el")
            || (el.dataset.tag == "payCheckbox" && el.dataset.el != "el")
            || (el.dataset.tag == "chlCheckBox" && el.dataset.el != "el")
            || ((el.dataset.tag == "trmCheckbox" || el.dataset.tag == "chlRadio") && el.dataset.el != "el")
            || (el.dataset.tag == "payRadio" && el.dataset.el != "el")
            || (el.dataset.tag == "yesNo" && el.dataset.el != "el")
            || (el.dataset.tag == "stateProvince" && el.dataset.el != "el")
            || (el.dataset.tag == "conturyList" && el.dataset.el != "el")
            || (el.dataset.tag == "cityList" && el.dataset.el != "el")
            || (el.dataset.tag != "yesNo" && el.dataset.tag != "checkbox" && el.dataset.tag != "payCheckbox" && el.dataset.tag != "payRadio"
                &&  el.dataset.tag != "radio" && el.dataset.tag != "select" && el.dataset.tag != 'stateProvince' && el.dataset.tag != 'conturyList' && el.dataset.tag != 'chlCheckBox' && el.dataset.tag != 'trmCheckbox' && el.dataset.tag != 'chlRadio'))
        ) {

          const clrEl = document.getElementById(`${valj_efb[indx].id_}${postId}`); // a type may draw its text elsewhere
          if (clrEl) clrEl.className = colorTextChangerEfb(clrEl.className, "text-" + c)
          if (el.dataset.el == "el" && el.dataset.tag == "ranking" && typeof efb_choices_redraw_efb === 'function') efb_choices_redraw_efb(valj_efb[indx].id_)
        } else if (el.dataset.tag == "form"  || el.dataset.tag == "payment" ||
        el.dataset.tag == "login" || el.dataset.tag == "register" || el.dataset.tag == "survey") {
          if (el.dataset.el != "icon" && el.dataset.el != "el") {
            document.getElementById(`${valj_efb[0].id_}${postId}`).className = colorTextChangerEfb(document.getElementById(`${valj_efb[0].id_}${postId}`).className, "text-" + c)
            c == "colorDEf" ? document.getElementById(`${valj_efb[indx].id_}${postId}`).style.color = "#" + color : 0
          } else if (el.dataset.el == "icon") {
            document.getElementById(`button_group_icon`).className = colorTextChangerEfb(document.getElementById(`button_group_icon`).className, "text-" + c)
            document.getElementById(`button_group_Next_icon`).className = colorTextChangerEfb(document.getElementById(`button_group_Next_icon`).className, "text-" + c)
            document.getElementById(`button_group_Previous_icon`).className = colorTextChangerEfb(document.getElementById(`button_group_Previous_icon`).className, "text-" + c)

          } else if (el.dataset.el == "el") {
            document.getElementById(`button_group_button_single_text`).className = colorTextChangerEfb(document.getElementById(`button_group_button_single_text`).className, "text-" + c)
            document.getElementById(`button_group_Next_button_text`).className = colorTextChangerEfb(document.getElementById(`button_group_Next_button_text`).className, "text-" + c)
            document.getElementById(`button_group_Previous_button_text`).className = colorTextChangerEfb(document.getElementById(`button_group_Previous_button_text`).className, "text-" + c)

          }
        } else if (el.dataset.tag == "checkbox" || el.dataset.tag == "radio" || el.dataset.tag == "chlCheckBox" || el.dataset.tag == "trmCheckbox" || el.dataset.tag == "chlRadio") {
          const objOptions = valj_efb.filter(obj => {
            return obj.parent === valj_efb[indx].id_
          })
          for (let obj of objOptions) {
            let optin = document.getElementById(`${obj.id_}_lab`);
            if (optin) optin.className = colorTextChangerEfb(optin.className, "text-" + c)
          }
        } else if (el.dataset.tag == "payCheckbox" || el.dataset.tag == "payRadio") {
          const objOptions = valj_efb.filter(obj => {
            return obj.parent === valj_efb[indx].id_
          })
          for (let obj of objOptions) {
            let optin = document.getElementById(`${obj.id_}_lab`);
            let price = document.getElementById(`${obj.id_}-price`);
            optin.className = colorTextChangerEfb(optin.className, "text-" + c);
            price.className = colorTextChangerEfb(optin.className, "text-" + c);
          }
        } else if (el.dataset.tag == "select" || el.dataset.tag == 'stateProvince' || el.dataset.tag == 'conturyList' || el.dataset.tag == 'cityList') {
          const objOptions = valj_efb.filter(obj => {
            return obj.parent === valj_efb[indx].id_
          })
          for (let obj of objOptions) {
            try {
              let optin = document.querySelector(`[data-op="${obj.id_op}"]`);
              optin.className = colorTextChangerEfb(optin.className, "text-" + c)
            } catch {
            }
          }
        } else if (el.dataset.tag == "yesNo") {
          document.getElementById(`${valj_efb[indx].id_}_b_1`).className = colorTextChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b_1`).className, "text-" + c)
          document.getElementById(`${valj_efb[indx].id_}_b_2`).className = colorTextChangerEfb(document.getElementById(`${valj_efb[indx].id_}_b_2`).className, "text-" + c)

        }

        if (c.includes('colorDEfb')) {
          switch (el.dataset.el) {
            case 'label':
              valj_efb[indx].style_label_color ? valj_efb[indx].style_label_color = color : Object.assign(valj_efb[indx], { style_label_color: color });
              break;
            case 'description':
              valj_efb[indx].style_label_color ? valj_efb[indx].style_message_text_color = color : Object.assign(valj_efb[indx], { style_message_text_color: color });
              break;
            case 'el':
              valj_efb[indx].el_text_color ? valj_efb[indx].style_el_text_color = color : Object.assign(valj_efb[indx], { style_el_text_color: color });
              break;
            case 'icon':
              valj_efb[indx].style_icon_color ? valj_efb[indx].style_icon_color = color : Object.assign(valj_efb[indx], { style_icon_color: color });
              break;

            default:
              break;
          }
        }
        break;
      case "selectCheckedColorEl":
        // Checked color for radio/checkbox elements (PRO feature)
        color = el.value;
        valj_efb[indx].hasOwnProperty('checked_color') == false ? Object.assign(valj_efb[indx], { 'checked_color': color }) : valj_efb[indx].checked_color = color;
        // Apply the checked color to the form preview
        applyCheckedColorEfb(valj_efb[indx].id_, color);
        break;
      case "selectRangeThumbColorEl":
        // Range thumb color (PRO feature)
        color = el.value;
        valj_efb[indx].hasOwnProperty('range_thumb_color') == false ? Object.assign(valj_efb[indx], { 'range_thumb_color': color }) : valj_efb[indx].range_thumb_color = color;
        // Apply the range thumb color to the form preview
        applyRangeThumbColorEfb(valj_efb[indx].id_, color);
        break;
      case "selectRangeValueColorEl":
        // Range value text color (PRO feature)
        color = el.value;
        valj_efb[indx].hasOwnProperty('range_value_color') == false ? Object.assign(valj_efb[indx], { 'range_value_color': color }) : valj_efb[indx].range_value_color = color;
        // Apply the range value color to the form preview
        applyRangeValueColorEfb(valj_efb[indx].id_, color);
        break;
      case "selectSwitchOnColorEl":
        // Switch on color (PRO feature)
        color = el.value;
        valj_efb[indx].hasOwnProperty('switch_on_color') == false ? Object.assign(valj_efb[indx], { 'switch_on_color': color }) : valj_efb[indx].switch_on_color = color;
        // Apply the switch on color to the form preview
        applySwitchOnColorEfb(valj_efb[indx].id_, color);
        break;
      case "selectSwitchOffColorEl":
        // Switch off color (PRO feature)
        color = el.value;
        valj_efb[indx].hasOwnProperty('switch_off_color') == false ? Object.assign(valj_efb[indx], { 'switch_off_color': color }) : valj_efb[indx].switch_off_color = color;
        // Apply the switch off color to the form preview
        applySwitchOffColorEfb(valj_efb[indx].id_, color);
        break;
      case "selectSwitchHandleColorEl":
        // Switch handle color (PRO feature)
        color = el.value;
        valj_efb[indx].hasOwnProperty('switch_handle_color') == false ? Object.assign(valj_efb[indx], { 'switch_handle_color': color }) : valj_efb[indx].switch_handle_color = color;
        // Apply the switch handle color to the form preview
        applySwitchHandleColorEfb(valj_efb[indx].id_, color);
        break;
      case "selectBorderColorEl":

        color = el.value;
        c = switch_color_efb(color);

        if (c.includes('colorDEfb')) {
          addStyleColorBodyEfb(c, color, "border", indx);
        }
        postId = '_'

        if (el.dataset.tag == "dadfile") { postId = "_box" }
        else if (fun_el_select_in_efb(el.dataset.tag)) { postId = "_options" }

        setTimeout(() => {
          const l = document.getElementById(`${valj_efb[indx].id_}${postId}`);
          l.className = colorBorderChangerEfb(l.className, `border-${c}`);
        }, 100)
        valj_efb[indx].el_border_color = `border-${c}`

        if (c.includes('colorDEfb')) {
          valj_efb[indx].style_border_color ? valj_efb[indx].style_border_color = color : Object.assign(valj_efb[indx], { style_border_color: color });
        }
        break;
      case "fontSizeEl":

        valj_efb[indx].el_text_size = el.options[el.selectedIndex].value;
        id = `${valj_efb[indx].id_}_`;
        document.getElementById(id).className = headSizeEfb(document.getElementById(id).className, el.options[el.selectedIndex].value)
        break;
      case "hrefEl":

        valj_efb[indx].href = el.value;

        break;
      case "selectHeightEl":
        c= el.dataset.tag ;
        indx = c== 'form' || c == 'survey' || c == 'payment' || c == 'login' || c == 'register' || c == 'subscribe' ? 0 : indx;

        valj_efb[indx].el_height = el.options[el.selectedIndex].value
        let fsize = 'fs-6';
        if (valj_efb[indx].el_height == 'h-l-efb') { fsize = 'fs-5'; }
        else if (valj_efb[indx].el_height == 'h-xl-efb') { fsize = 'fs-4'; }
        else if (valj_efb[indx].el_height == 'h-xxl-efb') { fsize = 'fs-3'; }
        else if (valj_efb[indx].el_height == 'h-xxxl-efb') { fsize = 'fs-2'; }
        else if (valj_efb[indx].el_height == 'h-d-efb') { fsize = 'fs-6'; }

        if (c == "select" || c == 'stateProvince' || c == 'conturyList' || c == 'cityList' ) {
          postId = `${valj_efb[indx].id_}_options`
        } else if (c == "radio" || c == "checkbox") {
          valj_efb[indx].label_text_size = fsize;
          const objOptions = valj_efb.filter(obj => { return obj.parent === valj_efb[indx].id_ })
          setTimeout(() => {
            for (let obj of objOptions) {
              valj_efb[indx].el_text_size = fsize;
              let clslabel = document.getElementById(`${obj.id_}_lab`).className
              clslabel = inputHeightChangerEfb(clslabel, el.options[el.selectedIndex].value)
              clslabel = inputHeightChangerEfb(clslabel, fsize)
              document.getElementById(obj.id_).className = inputHeightChangerEfb(document.getElementById(obj.id_).className, fsize)
            }
          }, objOptions.length * len_Valj);
          break;

        } else if (indx == 0) {
          postId = `btn_send_efb`;
          document.getElementById(`btn_send_efb`).className = inputHeightChangerEfb(document.getElementById(`btn_send_efb`).className, el.options[el.selectedIndex].value)
          document.getElementById(`next_efb`).className = inputHeightChangerEfb(document.getElementById(`next_efb`).className, el.options[el.selectedIndex].value)
          document.getElementById(`prev_efb`).className = inputHeightChangerEfb(document.getElementById(`prev_efb`).className, el.options[el.selectedIndex].value)
          document.getElementById(`button_group_icon`).className = inputHeightChangerEfb(document.getElementById(`button_group_icon`).className, el.options[el.selectedIndex].value)
          document.getElementById(`button_group_Previous_icon`).className = inputHeightChangerEfb(document.getElementById(`button_group_Previous_icon`).className, el.options[el.selectedIndex].value)
          document.getElementById(`button_group_Next_icon`).className = inputHeightChangerEfb(document.getElementById(`button_group_Next_icon`).className, el.options[el.selectedIndex].value)
          break;
        } else if (c == "maps") {
          postId = `${valj_efb[indx].id_}-map`;
        } else if (c == "dadfile") {

          postId = `${valj_efb[indx].id_}_box`;
        } else if (c == "multiselect" || c == "payMultiselect") {
          postId = `${valj_efb[indx].id_}_options`;
          let msel = document.getElementById(postId);
          msel.className.match(/h-+\w+-efb/g) ? msel.className = inputHeightChangerEfb(msel.className, valj_efb[indx].el_height) : msel.classList.add(valj_efb[indx].el_height)
          msel.className = fontSizeChangerEfb(msel.className, fsize)
          valj_efb[indx].el_text_size = fsize
        } else if (c == "rating") {
          postId = valj_efb[indx].id_;
          setTimeout(() => {
            const newClass = inputHeightChangerEfb(document.getElementById(`${postId}_star1`).className, valj_efb[indx].el_height);

            document.getElementById(`${postId}_star1`).className = newClass;
            document.getElementById(`${postId}_star2`).className = newClass;
            document.getElementById(`${postId}_star3`).className = newClass;
            document.getElementById(`${postId}_star4`).className = newClass;
            document.getElementById(`${postId}_star5`).className = newClass;
          }, 10);
          break;
        } else if (c == "switch") {
          postId = `${valj_efb[indx].id_}_`;
          document.getElementById(`${valj_efb[indx].id_}_off`).className = fontSizeChangerEfb(document.getElementById(`${valj_efb[indx].id_}_off`).className, fsize);
          document.getElementById(`${valj_efb[indx].id_}_on`).className = fontSizeChangerEfb(document.getElementById(`${valj_efb[indx].id_}_on`).className, fsize);
        } else if (c == "yesNo") {
          setTimeout(() => {
            postId = `${valj_efb[indx].id_}_b_1`;
            document.getElementById(`${postId}`).className = inputHeightChangerEfb(document.getElementById(`${postId}`).className, valj_efb[indx].el_height)
            postId = `${valj_efb[indx].id_}_b_2`;
            document.getElementById(`${postId}`).className = inputHeightChangerEfb(document.getElementById(`${postId}`).className, valj_efb[indx].el_height)
          }, 10);
          break;
        } else if (c == "link") {

          postId = `${valj_efb[indx].id_}_`

          document.getElementById(postId).className = fontSizeChangerEfb(document.getElementById(postId).className, fsize);
        }else if (c == "range") {
          postId = `${valj_efb[indx].id_}-range`

          document.getElementById(postId).className = fontSizeChangerEfb(document.getElementById(postId).className, fsize);
        } else {

          postId = `${valj_efb[indx].id_}_`
        }
        setTimeout(() => {
          c= document.getElementById(`${postId}`);

          c.className = inputHeightChangerEfb(c.className, valj_efb[indx].el_height)
        }, 10)

        break;
      case 'SingleTextEl':
        let iidd = ""

        if (Number(valj_efb[0].steps)==1) {
          iidd = indx != 0 ? `${valj_efb[indx].id_}_button_single_text` : 'button_group_button_single_text';
          valj_efb[indx].button_single_text = el.value;
        } else {
          iidd = el.dataset.side == "Next" ? `button_group_Next_button_text` : `button_group_Previous_button_text`
          el.dataset.side == "Next" ? valj_efb[0].button_Next_text = el.value : valj_efb[0].button_Previous_text = el.value
        }

        document.getElementById(iidd).innerHTML = efb_esc_efb(el.value);

        break;
      case 'iconEl':

        break;
      case 'marksEl':
        valj_efb[indx].mark = el.value!='' ? Number(el.value) :1;
        clss=  document.querySelector(`[data-id="${valj_efb[indx].id_}-contorller"]`);
        clss.classList.add('efb');
        c==0 ?  clss.classList.add('d-none')  : clss.classList.remove('d-none') ;

          clss.innerHTML= `
              <a class="efb btn btn-sm btn-dark text-light"><i class="efb bi-crosshair ${efb_var.rtl == 1 ? 'ms-2' : 'me-2'} fs-7"></i></a>
              <input type="text" id="efb-search-${valj_efb[indx].id_}" placeholder="${efb_var.text.eln}" class="efb p-1 border-d rounded-3 locationpicker fs-6">
              <a class="efb btn btn-sm btn-secondary text-light">${efb_var.text.search}</a>
              <a class="efb btn btn-sm btn-danger text-light">${efb_var.text.deletemarkers}</a>
              <div id="efb-error-message-${valj_efb[indx].id_}" class="error-message d-none"></div>`

        break;
      case 'letEl':
        const lat = parseFloat(el.value);
        const lon = parseFloat(document.getElementById('lonEl').value)
        c = Number(valj_efb[indx].zoom)

        valj_efb[indx].lat = lat;
        postId = document.querySelector(`[data-id="${valj_efb[indx].id_}-mapsdiv"]`);
        efbLatLonLocation(postId.dataset.leaflet,lat,lon,c);
        break;
      case 'lonEl':
        const lonLoc = parseFloat(el.value);
        const letLoc = parseFloat(document.getElementById('letEl').value)

          c = Number(valj_efb[indx].zoom)
        valj_efb[indx].lng = lonLoc;
        postId = document.querySelector(`[data-id="${valj_efb[indx].id_}-mapsdiv"]`);
        efbLatLonLocation(postId.dataset.leaflet,letLoc,lonLoc,c);

        break;
        case 'zoomMapEl':
          c = Number(el.value)
          valj_efb[indx].zoom = c;
          postId = document.querySelector(`[data-id="${valj_efb[indx].id_}-mapsdiv"]`);
          efbLatLonLocation(postId.dataset.leaflet,valj_efb[indx].lat,valj_efb[indx].lng,c);
          break;
      case 'EditOption':
        const iindx = valj_efb.findIndex(x => x.id_op == el.dataset.id);

        if (iindx != -1) {
          // An answer without a text cannot be stored: an emptied choice gets its text back.
          if (el.value.trim() === '') el.value = String(valj_efb[iindx].value || '').trim() || efb_var.text.newOption;
          valj_efb[iindx].value = el.value;
          if (el.dataset.tag == "select" || el.dataset.tag == 'stateProvince' || el.dataset.tag == 'conturyList' ||  el.dataset.tag == 'cityList' ) {

            const vl = document.querySelector(`#dropZoneEFB [data-op="${CSS.escape(el.dataset.id)}"]`); // the form's own choice (the panel's inputs carry the same id)
            if (vl) { vl.innerHTML = efb_esc_efb(el.value); vl.value = el.value; }

          }else if(el.dataset.tag == "imgRadio"){

            document.getElementById(`${valj_efb[iindx].id_op}_value`).innerHTML = efb_esc_efb(el.value);
          }else if(el.dataset.tag == "table_matrix"){
            document.getElementById(`${valj_efb[iindx].id_op}_lab`).innerHTML = efb_esc_efb(el.value);
          } else if (el.dataset.tag != "multiselect" && el.dataset.tag != 'payMultiselect') {
             document.querySelector(`[data-op="${el.dataset.id}"]`).value = el.value;
            document.getElementById(`${valj_efb[iindx].id_op}_lab`).innerHTML = fun_get_links_from_string_Efb(efb_esc_efb(el.value),true);
          }
          el.setAttribute('value', valj_efb[iindx].value);
          el.setAttribute('defaultValue', valj_efb[iindx].value);
        }
        break;
      case 'ElvalueOptions':

        clss =el.dataset.parent
        c = valj_efb.findIndex(x=>x.id_==clss)
        indx = valj_efb.findIndex(x => x.id_op == el.dataset.id);

        color = valj_efb[c].type.toLowerCase();
        const oi = valj_efb[c].value
        if(color.includes("radio")==true || (color.includes("select")==true &&  color.includes("multi")==false)
        || color.includes("conturylist")==true || color.includes("stateprovince")==true || color.includes("citylist")==true){
          valj_efb[c].value =valj_efb[indx].id_

          if(oi.length>0 && color.includes("radio")==true){

            document.querySelector(`[data-id="${oi}"]`).removeAttribute("checked");
            document.getElementById(oi).removeAttribute("checked");
          }

             clss =valj_efb[indx].id_;
             el.setAttribute("checked",true)

         if(color.includes("radio")==true) {
           document.getElementById(clss).setAttribute("checked",true);
          }else if((color.includes("select")==true || color.includes('citylist') || color.includes("stateprovince") || color.includes("conturylist")) && color.includes("multi")==false){
             const optionEl = document.getElementById(clss);
            if (optionEl) {
              optionEl.selected = true;
              const selectEl = optionEl.parentElement;
              if (selectEl) {
                selectEl.value = optionEl.value;
                selectEl.dispatchEvent(new Event('change'));
              }
            }else{
              const parent = valj_efb[indx].parent;
              const selectEl = document.getElementById(parent+'_options');
              if (selectEl) {
                selectEl.innerHTML = '';
                const option = document.createElement('option');
                const value =valj_efb[indx].value;
                option.value = value;
                option.textContent = value;
                selectEl.appendChild(option);
                selectEl.dispatchEvent(new Event('change'));
              }
            }

          }
        }else{
          clss = valj_efb[indx].id_;
          if(el.checked==false){
            el.removeAttribute("checked")
            if(color.includes("checkbox")==true) {
              document.getElementById(clss).removeAttribute("checked");
              el.removeAttribute("checked");
            }
            clss= valj_efb[c].value.findIndex(x=>x ==clss)
            valj_efb[c].value.splice(clss,1);

          }else{

           typeof valj_efb[c].value=="string" ? valj_efb[c].value =[clss] : valj_efb[c].value.push(clss);

           el.setAttribute("checked",true)
           if(color.includes("checkbox")==true) document.getElementById(clss).setAttribute("checked",true);
          }
        }
      break;
      case 'ElIdOptions':
        if(el.value.length<3){
          alert_message_efb(efb_var.text.error ,efb_var.text.idl5, 25 ,'danger' )
          break;
        }
         c = valj_efb.findIndex(x=>x.id == el.value)
         if(c==-1){
          c = valj_efb.findIndex(x=>x.id_ == el.value)

         }

         if(c!=-1){
          el.value="";
          clss = `<div class="efb"> ${efb_var.text.idmu} <br> <b>[${efb_esc_efb(valj_efb[c].value)}]<b> </div>`
          alert_message_efb(efb_var.text.error ,clss, 30 ,'danger' )
          break;
         }

         c= valj_efb.findIndex(x => x.id_op == el.dataset.id);

        if (c != -1) {
          el.value =  el.value.replace(/[^a-zA-Z0-9_-]/g, '')
          el.setAttribute('value', el.value);
          valj_efb[c].hasOwnProperty("id")  ? valj_efb[c].id= el.value : Object.assign(valj_efb[c], { id: el.value })

        }
        break;
      case 'paymentOption':
        el.dataset.id;
        const ipndx = valj_efb.findIndex(x => x.id_op == el.dataset.id);

        if (ipndx != -1) {
          valj_efb[ipndx].price = el.value;
          el.setAttribute('value', valj_efb[ipndx].price);
          el.setAttribute('defaultValue', valj_efb[ipndx].price);
          const currency = valj_efb[0].hasOwnProperty('currency') ? valj_efb[0].currency:'USD';
          let no = Number(valj_efb[ipndx].price);
          no = no.toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })
          document.getElementById(`${valj_efb[ipndx].id_}-price`).innerHTML=no;
        }
        break;
      case "htmlCodeEl":

        const idhtml = `${el.dataset.id}_html`;
        postId = valj_efb.findIndex(x => x.id_ == el.dataset.id);
        if (el.value.trim() !== '') {

          document.getElementById(idhtml).innerHTML = el.value;
          document.getElementById(idhtml).classList.remove('sign-efb')
          valj_efb[postId].value = el.value.replace(/\r?\n|\r/g, "@efb@nq#");
          valj_efb[postId].value = valj_efb[postId].value.replace(/"/g, `@!`);

        } else {

          document.getElementById(idhtml).classList.add('sign-efb')
          document.getElementById(idhtml).innerHTML = `
            <div class="efb  noCode-efb m-5 text-center" id="${el.dataset.id}_noCode">
            ${efb_var.text.noCodeAddedYet}  <button type="button" class="efb  btn btn-edit btn-sm" id="settingElEFb" data-id="${el.dataset.id}-id" data-bs-toggle="tooltip" title="${efb_var.text.edit}" onclick="show_setting_window_efb('${el.dataset.id}-id')">
            <div class="icon-container efb"><i class="efb bi-gear-wide-connected text-success ${efb_var.rtl == 1 ? 'ms-2' : 'me-2'} fs-7" id="efbSetting" ></i></div></button> ${efb_var.text.andAddingHtmlCode}
            </div>`
          valj_efb[postId].value = '';

        }

        break;
      case "selectMultiSelectMaxEl":
        // Emptied or 0 = no limit, for the page, the server and the list itself; the box shows what is stored.
        const vms = Math.max(0, parseInt(el.value, 10) || 0);
        el.value = vms;
        valj_efb[indx].maxSelect = vms;
        if (document.getElementById(`${valj_efb[indx].id_}_options`)) document.getElementById(`${valj_efb[indx].id_}_options`).dataset.no = vms

        break;
      case "selectMultiSelectMinEl":
        const vmsn = Math.max(0, parseInt(el.value, 10) || 0);
        el.value = vmsn;
        valj_efb[indx].minSelect = vmsn;
        if (document.getElementById(`${valj_efb[indx].id_}_options`)) document.getElementById(`${valj_efb[indx].id_}_options`).dataset.min = vmsn

        break;
      case "qtyPlcEl":
          valj_efb[indx].pholder_chl_value = el.value;
          for (let v of document.querySelectorAll(`[data-id='${valj_efb[indx].id_}']`)){

            v.placeholder = el.value;
          }
        break;
      case "countriesListEl":
        valj_efb[indx].country =  el.options[el.selectedIndex].value
        if(el.dataset.tag =="stateProvince" && document.getElementById('optionListefb')!=null){
          el.classList.add('is-loading');

          document.getElementById('optionListefb').innerHTML=donwload_event_icon_efb('text-darkb');
           let url = efb_var.zone_area ?? ajax_object_efm.zone_area
           url= url +`json/states/${valj_efb[indx].country.toLowerCase()}.json`;
          const states_cdn_url = url;
           if(efb_var.setting.hasOwnProperty('AdnOF') && efb_var.setting.AdnOF==true){
            url =efb_var.images.plugin_url+`/vendor/offline/json/states/${efb_admin_offline_name_efb(valj_efb[indx].country.toLowerCase())}.json`;
             url = url.replaceAll('//vendor','/vendor');
          }
          temp_efb= await fetch_json_from_url_efb_admin(url);
          // A missing local file (incomplete offline add-on): try the CDN copy.
          if((temp_efb.s==false || temp_efb=="null") && url!==states_cdn_url) temp_efb = await fetch_json_from_url_efb_admin(states_cdn_url);
          let  opetions;
          const newRndm = Math.random().toString(36).substr(2, 9);
          setTimeout(() => {
            if(temp_efb.s==false ||temp_efb=="null" ) {
              console.error('[EFB] address list', temp_efb.r);
              alert_message_efb(efb_var.text.error, efb_var.text.errorSomthingWrong || temp_efb.r ,15 , "danger")
              return;
            }

            obj_delete_options(valj_efb[indx].id_);
            for (const key in temp_efb.r) {
              const value = temp_efb.r[key];
              const nValue = value.n.trim();
              const lValue =  value.l.length>1 && value.l.trim()!=nValue  ?`${value.l.trim()} (${nValue})`  : nValue;
              const sValue = value.s +newRndm;
              let rowValue =  value.l.length>1 && value.l.trim()!=nValue  ?`${value.l.trim()} (${nValue})`  : nValue;
              if(valj_efb[indx].hasOwnProperty('stylish')){
                if(Number(valj_efb[indx].stylish)==2){
                  rowValue = value.l.trim();
                }else if(Number(valj_efb[indx].stylish)==3){
                  rowValue = value.n.trim();
                }

              }
              valj_efb.push({ id_: sValue.replaceAll(' ','_'), dataId: `${sValue}-id`, parent:  valj_efb[indx].id_ , type: `option`, value: rowValue, id_op: nValue.replaceAll(' ','_'), step: step_el_efb, amount: valj_efb[indx].amount ,l:value.l,n:value.n ,s2:value.s});

            }
            const objOptions = valj_efb.filter(obj => {
              return obj.parent === valj_efb[indx].id_
            })

            opetions= efb_add_opt_setting(objOptions, el ,false ,newRndm ,"")
            el.classList.remove('is-loading');
            if(document.getElementById('optionListefb')){
              document.getElementById('optionListefb').innerHTML=opetions;
              update_event_elmants_settings('.elEdit.newElOp')
            }
          }, 4000);

          valj_efb[indx].country =  el.options[el.selectedIndex].value
        }else if(el.dataset.tag =="cityList" && document.getElementById('optionListefb')!=null){
          document.getElementById('optionListefb').innerHTML=donwload_event_icon_efb('text-darkb');
            callFetchStatesPovEfb('statePovListEl', valj_efb[indx].country, indx,'getStatesPovEfb');
            valj_efb[indx].country =  el.options[el.selectedIndex].value
        }

        break;
      case "statePovListEl":
        valj_efb[indx].statePov =  el.options[el.selectedIndex].value.toLowerCase();
        temp = valj_efb[indx].country.toLowerCase();
        if( document.getElementById('optionListefb')!=null){
          el.classList.add('is-loading');

          document.getElementById('optionListefb').innerHTML=donwload_event_icon_efb('text-darkb');
          let url = efb_var.zone_area ?? ajax_object_efm.zone_area
          url = url + `json/cites/${temp}/${valj_efb[indx].statePov}.json`;
          const cities_cdn_url = url;
          if(efb_var.setting.hasOwnProperty('AdnOF') && efb_var.setting.AdnOF==true){
            url =efb_var.images.plugin_url+'/vendor/offline/json/cites/'+temp+'/'+efb_admin_offline_name_efb(valj_efb[indx].statePov)+'.json';
            url = url.replaceAll('//vendor','/vendor');
          }
          temp_efb = await fetch_json_from_url_efb_admin(url);
          if((temp_efb.s==false || temp_efb=="null") && url!==cities_cdn_url) temp_efb = await fetch_json_from_url_efb_admin(cities_cdn_url);
          let  opetions;
          const newRndm = Math.random().toString(36).substr(2, 9);

            if(temp_efb.s==false ||temp_efb=="null" ) {
              console.error('[EFB] address list', temp_efb.r);
              alert_message_efb(efb_var.text.error, efb_var.text.errorSomthingWrong || temp_efb.r ,15 , "danger")
              return;
            }
            obj_delete_options(valj_efb[indx].id_)
            for (const key in temp_efb.r) {

              const value = temp_efb.r[key];
              const nValue = value.n.trim();
              const sValue = nValue.replaceAll(' ','_') +newRndm;

              let rowValue =  value.l.length>1 && value.l.trim()!=nValue  ?`${value.l.trim()} (${nValue})`  : nValue;
              if(valj_efb[indx].hasOwnProperty('stylish')){
                if(Number(valj_efb[indx].stylish)==2){
                  rowValue = value.l.trim();
                }else if(Number(valj_efb[indx].stylish)==3){
                  rowValue = value.n.trim();
                }

              }
              valj_efb.push({ id_: sValue.replaceAll(' ','_'), dataId: `${sValue}-id`, parent:  valj_efb[indx].id_ , type: `option`, value: rowValue, id_op: nValue, step: step_el_efb, amount: valj_efb[indx].amount ,l:value.l,n:value.n,s2:value.s});

            }
            const objOptions = valj_efb.filter(obj => {
              return obj.parent === valj_efb[indx].id_
            })

            opetions= efb_add_opt_setting(objOptions, el ,false ,newRndm ,"")
            el.classList.remove('is-loading');
            if(document.getElementById('optionListefb')) {
              document.getElementById('optionListefb').innerHTML=opetions;
              update_event_elmants_settings('.elEdit.newElOp')
            }

        }
        valj_efb[indx].statePov =  el.options[el.selectedIndex].value
        break;
      case 'imgRadio_url':
        indx = valj_efb.findIndex(x => x.id_op == el.dataset.id);

        const ud = (url)=>{
          url = url.replace(/(http:\/\/)+/g, 'http:@efb@');
          url = url.replace(/(https:\/\/)+/g, 'https:@efb@');
          url = url.replace(/([/])+/g, '@efb@');
          return url;
          }
        valj_efb[indx].src = ud(el.value);
        document.getElementById(valj_efb[indx].id_+'_img').src = el.value;
        break;
      case 'imgRadio_sub_value':
        indx = valj_efb.findIndex(x => x.id_op == el.dataset.id);
        valj_efb[indx].sub_value = el.value;
        document.getElementById(valj_efb[indx].id_+'_value_sub').innerHTML = efb_esc_efb(el.value);
        break;
      case 'selectSmartforOptionsEls':
        indx = valj_efb.findIndex(x=>x.id_ ==el.options[el.selectedIndex].value);

         if(indx!=-1){
          const no = el.options[el.selectedIndex].dataset.idset;
          const step = (el.options[el.selectedIndex].dataset.fid);
          const n = valj_efb[0].conditions.findIndex(x=>x.id_ ==step);
          if(n!=-1) c= valj_efb[0].conditions[n].condition.findIndex(x=>x.no ==no);

          if (c!=-1){
            valj_efb[0].conditions[n].condition[c].one = sanitize_text_efb(el.options[el.selectedIndex].value);

            const fid =( el.options[el.selectedIndex].dataset.fid);
            const idset = (el.options[el.selectedIndex].dataset.idset);
            const s_op = sanitize_text_efb(el.options[el.selectedIndex].value);
            valj_efb[0].conditions[n].condition[c].two="";
            document.querySelector(`[data-id='oso-${idset}'`).innerHTML= optionSmartforOptionsEls(fid , idset ,s_op);
          }
        }
          break;
      case "optiontSmartforOptionsEls":
          c=-1;

          const step = (el.options[el.selectedIndex].dataset.idset);
          let no = (el.options[el.selectedIndex].dataset.fid);
          no = no;
          const n = valj_efb[0].conditions.findIndex(x=>x.id_ ==step);
          if(n!=-1) c= valj_efb[0].conditions[n].condition.findIndex(x=>x.no ==no);
          if(c!=-1)valj_efb[0].conditions[n].condition[c].two = sanitize_text_efb(el.options[el.selectedIndex].value);

        break;
      case 'smsContentEl':
         if(!efb_capability_available_efb('setting:sms_notifications', pro_efb==true)){
           efb_capability_prompt_efb('setting:sms_notifications', 1, el);
           return;
         }

         c = sanitize_text_efb(el.value ,true);
         if(el.dataset.id=="WeRecivedUrM"){
          valj_efb[0].hasOwnProperty('sms_msg_recived_usr') ? valj_efb[0].sms_msg_recived_usr = c : Object.assign(valj_efb[0], { sms_msg_recived_usr: c })

         }else if(el.dataset.id=="responsedMessage"){
          valj_efb[0].hasOwnProperty('sms_msg_responsed_noti') ? valj_efb[0].sms_msg_responsed_noti = c : Object.assign(valj_efb[0], { sms_msg_responsed_noti: c })

         }else if(el.dataset.id=="newMessageReceived"){
            valj_efb[0].hasOwnProperty('sms_msg_new_noti') ? valj_efb[0].sms_msg_new_noti = c : Object.assign(valj_efb[0], { sms_msg_new_noti: c })

         }

      break;
      case 'telegramContentEl':
         if(!efb_capability_available_efb('setting:telegram_notifications', pro_efb==true)){
           efb_capability_prompt_efb('setting:telegram_notifications', 1, el);
           return;
         }

         c = sanitize_text_efb(el.value ,true);
         if(el.dataset.id=="responsedMessage"){
          valj_efb[0].hasOwnProperty('telegram_msg_responsed_noti') ? valj_efb[0].telegram_msg_responsed_noti = c : Object.assign(valj_efb[0], { telegram_msg_responsed_noti: c })

         }else if(el.dataset.id=="newMessageReceived"){
          valj_efb[0].hasOwnProperty('telegram_msg_new_noti') ? valj_efb[0].telegram_msg_new_noti = c : Object.assign(valj_efb[0], { telegram_msg_new_noti: c })

         }

      break;
      case 'languageSelectPresentEl':

         temp = el.options[el.selectedIndex].value;
         Object.assign(valj_efb[indx], { stylish: el.options[el.selectedIndex].value })
         c =valj_efb.filter(item => item.parent == valj_efb[indx].id_);

         const newRndm = Math.random().toString(36).substr(2, 9);
         for (const value of valj_efb) {

          if(value.parent == valj_efb[indx].id_){
            let nameofErows = value.value;
            if(value.hasOwnProperty('n')){
              const eng = value.n.trim();
              const  notion = value.l.trim();
              nameofErows =  value.l.length>1 && eng!=notion  ?`${notion} (${eng})`  : notion;
              if(Number(temp)==2){
                nameofErows =notion
               }else if(Number(temp)==3){
                nameofErows =eng
               }
            }
            value.value = nameofErows;
          }

         }
            opetions= efb_add_opt_setting(c, el ,false ,newRndm ,"")

            document.getElementById('optionListefb').innerHTML="";
            document.getElementById('optionListefb').innerHTML=opetions
      break;
      case 'FormEmailSubjectEl':
        if(!efb_capability_available_efb('setting:email_sub', pro_efb==true)){
          efb_capability_prompt_efb('setting:email_sub', 3);
          valj_efb[0].email_sub ='';
          break;
        }
        c = sanitize_text_efb(el.value ,false);
         valj_efb[0].hasOwnProperty('email_sub') ? valj_efb[0].email_sub = c : Object.assign(valj_efb[0], { email_sub: c })
      break;
    }

  };
  setTimeout(async () => {
    try { await applyEditEfb(); } finally { if (overlayEfb) overlayEfb.classList.remove("d-block"); }
  }, EFB_EDIT_DELAY_EFB(len_Valj));

}
/* BUG-03 (108): change_el_edit_Efb()'s wait: len × 6 ms, at most 150 (was about 2 s with a country list). */
function EFB_EDIT_DELAY_EFB(len) {
  return Math.min(150, Math.max(0, Number(len) || 0) * 6);
}

function wating_sort_complate_efb(t) {
  if (t > 500) t = 500
  if (typeof efb_modal_shell_busy_efb === 'function' && efb_modal_shell_busy_efb()) return;
  const body = efbLoadingCard('',4)
  show_modal_efb(body, efb_var.text.editField, 'bi-ui-checks mx-2', 'settingBox', { flow: 'sort-wait' })
  state_modal_show_efb(1);
  setTimeout(() => { state_modal_show_efb(0) }, t)
}

get_list_name_selecting_field_efb=()=>{
  let r =[];
  for(let i in valj_efb){
    if(valj_efb[i].type=='multiselect') continue;
    if(fun_el_select_in_efb(valj_efb[i].type)==true || fun_el_check_radio_in_efb(valj_efb[i].type)==true){

      r.push({name:valj_efb[i].name, id_:valj_efb[i].id_});
    }
  }

  return r;
}
get_list_name_otions_field_efb=(i_op)=>{
  let r =[];
  if(i_op==0){
    for(let i in valj_efb){
      if(valj_efb[i].type=='multiselect') continue;
      if(fun_el_select_in_efb(valj_efb[i].type)==true || fun_el_check_radio_in_efb(valj_efb[i].type)==true){

       i_op= valj_efb[i].id_;
       break;
      }
    }
  }
  for(let i in valj_efb){
    if(valj_efb[i].parent==i_op){

      r.push({name:valj_efb[i].value, id_:valj_efb[i].id_});
    }
  }
  return r;
}

async function create_form_efb() {
  let content = `<!--efb.app-->`
  let step_no = 0;
  let head = ``
  /* Resolved before the loop because the class list a step carries is what
     decides whether the row is the classic one or one of the new ones, and the
     colours are collected so one rule per distinct colour can be printed for
     the whole row rather than five properties on every <li>. */
  const stepsStyleEfb = efbStepsStyleNameEfb(valj_efb[0])
  const stepIconColorsEfb = []
  const len = valj_efb.length;
  const p = calPLenEfb(len)
  try {
    valj_efb.forEach((value, index) => {
      if (step_no < value.step && value.type == "step") {
        step_no += 1;
        stepIconColorsEfb.push(value.icon_color)
        head += `<li id="${value.id_}" data-step="icon-s-${step_no}-efb" data-num="${step_no}" class="${efbStepsItemClassEfb(step_no, 1, value.icon_color, value.icon, stepsStyleEfb)} ${valj_efb[0].steps <= 11 ? `step-w-${valj_efb[0].steps}` : `step-w-11`}"><strong class="efb fs-5 ${stepsStyleEfb === 'classic' ? '' : 'efb-sp__label '}${value.label_text_color}">${efb_esc_efb(value.name)}</strong></li>`
        content += step_no == 1 ? `<fieldset data-step="step-${step_no}-efb" class="efb  mt-1 mb-2 steps-efb row">` : `<!-- fieldsetFOrm!!! --></fieldset><fieldset data-step="step-${step_no}-efb"  class="efb my-2 steps-efb efb row d-none">`

        if (valj_efb[0].show_icon == false) { }

      }
      if (value.type == 'step') {
        steps_index_efb.push(index)
      } else if (value.type != 'step' && value.type != 'form' && value.type != 'option') {

        content += addNewElement(value.type, value.id_, true, true);

      }
    })
    step_no += 1;
    content += `
                ${sitekye_emsFormBuilder.length > 1 && valj_efb[0].captcha == true ? `<div class="efb row mx-3"><div id="gRecaptcha" class="efb g-recaptcha my-2 mx-0" data-sitekey="${sitekye_emsFormBuilder}" style=”transform:scale(0.88);-webkit-transform:scale(0.88);transform-origin:0 0;-webkit-transform-origin:0 0;”></div><small class="efb text-danger" id="recaptcha-message"></small></div>` : ``}
                <!-- fieldset formNew 1 --> </fieldset>

                <fieldset data-step="step-${step_no}-efb" class="efb my-5 pb-5 steps-efb efb row d-none text-center" id="efb-final-step">
                ${efbLoadingCard('', 4)}
                <!-- fieldset formNew 2 --> </fieldset>
      `
    /* The tick used to be a nested <i>, which the three renderers disagreed
       about; it is the same ::before glyph as every other step now, so a
       variant that reshapes the dot reshapes this one too. */
    stepIconColorsEfb.push(valj_efb[1].icon_color)
    head += `<li id="f-step-efb" data-step="icon-s-${step_no}-efb" data-num="${step_no}" class="${efbStepsItemClassEfb(step_no, 1, valj_efb[1].icon_color, 'bi-check-lg', stepsStyleEfb)} ${valj_efb[0].steps <= 6 ? `step-w-${valj_efb[0].steps}` : `step-w-6`} mx-0"><strong class="efb fs-5 ${stepsStyleEfb === 'classic' ? '' : 'efb-sp__label '}${valj_efb[1].label_text_color}">${efb_var.text.finish}</strong></li>`
  } catch (error) {
  }

  if (content.length > 10) content += `</div>`

  const bgc = valj_efb[0].hasOwnProperty('prg_bar_color') ?valj_efb[0].prg_bar_color: 'btn-primary'

  head = efbStepsShellHeadEfb({
    formId: '',
    total: step_no,
    current: 1,
    currentName: valj_efb[1] && valj_efb[1].name ? valj_efb[1].name : '',
    stepsStyle: stepsStyleEfb,
    progressStyle: efbProgressStyleNameEfb(valj_efb[0]),
    accentClass: bgc,
    rtl: efb_var.rtl == 1,
    showSteps: !(Number(valj_efb[0].steps_ui) === 2 && valj_efb[0].steps < 2) && Number(valj_efb[0].show_icon) != 1, // QA r6 G3-7: a new form's one step: neither, as the page
    showProgress: !(Number(valj_efb[0].steps_ui) === 2 && valj_efb[0].steps < 2) && Number(valj_efb[0].show_pro_bar) != 1,
    colorRules: (stepsStyleEfb === 'classic' || Number(valj_efb[0].show_icon) == 1) ? '' : efbStepsColorRulesEfb(stepIconColorsEfb),
    items: head
  })

  content = `
    <div class="efb px-0 pt-2 pb-0 my-1 col-12" id="view-efb">
    <h4 id="title_efb" class="efb ${valj_efb[1].label_text_color} mt-3 mb-0 text-center efb">${efb_esc_efb(valj_efb[1].name)}</h4>
    <p id="desc_efb" class="efb ${valj_efb[1].message_text_color} fs-7 mb-2 text-center efb">${efb_esc_efb(valj_efb[1].message,1)}</p>

     <form id="efbform"> ${head} <div class="efb mt-1 px-2">${content}</div> </form>
    </div>
    `
  return content
}

/* B5: the three SMS texts get the same defaults the server writes when they are empty. */
function efb_sms_fill_defaults_efb() {
  const t = (typeof efb_var !== 'undefined' && efb_var.text) ? efb_var.text : {};
  const tail = `\n${t.trackNo}: [confirmation_code]\n${t.url}: [link_response]`;
  const auth = valj_efb[0].type === 'login' || valj_efb[0].type === 'register';
  const defaults = { sms_msg_new_noti: t.newMessageReceived + tail };
  if (!auth) {
    defaults.sms_msg_recived_usr = t.WeRecivedUrM + tail;
    defaults.sms_msg_responsed_noti = t.newResponse + tail;
  }
  Object.keys(defaults).forEach((k) => {
    if (typeof valj_efb[0][k] !== 'string' || valj_efb[0][k].trim() === '') valj_efb[0][k] = defaults[k];
  });
}

/* B4: the fixed field ids the public login and registration handlers read
   (class-Emsfb-public.php, case "login" / "register"). */
const EFB_AUTH_FIELDS_EFB = { login: ['emaillogin', 'passwordlogin'], register: ['usernameRegisterEFB', 'passwordRegisterEFB', 'emailRegisterEFB'] };
function efb_auth_fields_missing_efb(rows) {
  if (!Array.isArray(rows) || !rows[0]) return [];
  const need = EFB_AUTH_FIELDS_EFB[rows[0].type] || [];
  return need.filter((id) => !rows.some((r, i) => i > 0 && r && r.id_ === id));
}

/* "Please wait": the answer of the save lands on this card. */
function efb_save_wait_card_efb() {
  show_modal_efb("", efb_var.text.save, "bi-check2-circle", "saveLoadingBox", {
    flow: 'save',
    onShown: () => document.getElementById('settingModalEfb_').classList.add('efb-save-narrow')
  });
}

/* The name a Save sends: the box; emptied: the name the form has in the list, else the one it was opened with, else "Form". */
function efb_form_name_efb() {
  const id = Number(form_ID_emsFormBuilder) || 0;
  const row = id > 0 && typeof valueJson_ws_form !== 'undefined' && Array.isArray(valueJson_ws_form) ? valueJson_ws_form.find((f) => f && Number(f.form_id) === id) : null;
  return [valj_efb[0].formName, row && row.form_name, formName_Efb, efb_var.text.form].map((n) => String(n == null ? '' : n).trim()).find((n) => n !== '') || 'Form';
}

const saveFormEfb = async (stated) => {

  const isAutoSave = stated === -1;
  if (isAutoSave) {
    store_form_efb();
    return Promise.resolve(true);
  }

  return new Promise((resolve, reject) => {
    setTimeout(() => {
      let proState = true;
      let stepState = true;
      let body = ``;
      let btnText = ``;
      let btnFun = ``;
      let message = ``;
      let state = false;
      let title = efb_var.text.error;
      let icon = `bi-exclamation-triangle-fill`;
      let box = `error`;
      let btnIcon = `bi-question-lg`;
      let lockedPromptEfb = null;
      let returnState = false;
      let returnn = false;
      let gateway = '';

      if (valj_efb[0].type == 'payment') {
        gateway = valj_efb.findIndex(x => x.type == "stripe");
        gateway = gateway == -1 ? valj_efb[0].gateway : gateway;
        if (gateway == 'persiaPay') {
          gateway = valj_efb[0].persiaPay;
        }
      }

      if (stated === 1 && valj_efb[0].type === 'payment') {
        valj_efb[0].captcha = "0";
      }

      if (!isAutoSave) {
        efb_save_wait_card_efb();
        // Whatever comes of this Save (a refusal, a plan question, a host that never answers), the form is kept until it is stored.
        if (stated === 1 && valj_efb.length > 2) store_form_efb();
      }

      let timeout = 1000;
      check_show_box = () => {
        setTimeout(() => {
          if (returnState == false) {
            check_show_box();
            timeout = 500;
          } else if (!isAutoSave) {
              show_modal_efb(body, title, icon, box, { flow: 'save' });

          }
        }, timeout);
      };

      try {
        if (valj_efb.length < 3) {
          btnText = efb_var.text.help;
          btnFun = `open_whiteStudio_efb('notInput')`;
          message = efb_var.text.youDoNotAddAnyInput;
          icon = "";
          // No later branch handles an empty form: without this the save box
          // waited on "Please Wait..." for ever.
          returnState = true;
        } else {
          if (pro_efb == false) {
            proState = valj_efb.findIndex(x => efb_field_is_pro_efb(x)) != -1 ? false : true;
          }
          for (let s = 1; s <= valj_efb[0].steps; s++) {
            const stp = valj_efb.findIndex(x => x.step == s && x.type != "step");
            if (stp == -1) {
              stepState = false;
              break;
            }
          }
        }
        const authMissing = efb_auth_fields_missing_efb(valj_efb);
        // F09: a repeater group without fields (or holding a field a row may not hold) is not saved.
        const rptErrEfb = typeof efbRptSaveCheck === 'function' ? efbRptSaveCheck() : '';

        if (valj_efb.length > 2 && proState == true && stepState == true && authMissing.length === 0 && rptErrEfb === '' && (((valj_efb[0].type == "payment" && gateway != -1) || (valj_efb[0].type == "persiaPay" && gateway != -1)) || valj_efb[0].type != "payment")) {
          title = efb_var.text.save;
          box = `saveBox`;
          icon = `bi-check2-circle`;
          state = true;
          let sav = JSON.stringify(valj_efb);
          sessionStorage.setItem('valj_efb', sav);
          sessionStorage.setItem("valueJson_ws_p", sav);
          formName_Efb = efb_form_name_efb();
          returnState = true;
          returnn =true;

          _efb_autosave_in_progress = isAutoSave;
          actionSendData_emsFormBuilder(stated);
        } else if (proState == false) {
          /* F18: the form holds fields this plan does not include (imported, or saved before a
             downgrade). Instead of a link to the Pro price page, the upgrade dialog names them and
             offers the plan that is enough - Free Plus unless one of them is Pro only - and saves
             the form once it is unlocked. */
          const lockedRows = valj_efb.filter((x, n) => n > 0 && x && x.type !== 'option' && efb_field_is_pro_efb(x));
          const fieldKey = (x) => 'field:' + (x.elementId || x.type);
          const names = Array.from(new Set(lockedRows.map((x) => (typeof efb_feature_label_efb === 'function' ? efb_feature_label_efb(fieldKey(x)) : (efb_var.text[x.type] || x.type)))));
          const needPro = lockedRows.some((x) => typeof efb_feature_required_efb === 'function' && efb_feature_required_efb(fieldKey(x), 'free_plus') === 'pro');
          lockedPromptEfb = {
            feature: 'form:locked_fields', required: needPro ? 'pro' : 'free_plus', origin: 'save',
            label: names.length === 1 ? names[0] : false, // "Unlock Signature"; several: "Unlock this feature", the message names them
            message: String(efb_var.text.upgLockedFieldsList || 'This form uses: %s.').replace('%s', names.join(', ')) + (efb_var.text.upgLockedFieldsSkip ? ' ' + efb_var.text.upgLockedFieldsSkip : ''),
            resume: { kind: 'callback', name: 'save_form', args: [stated] },
          };
          returnState = true;

        } else if (rptErrEfb !== '') {
          message = rptErrEfb;
          icon = 'bi-exclamation-triangle';
          returnState = true;
        } else if (stepState == false) {
          btnText = efb_var.text.help;
          btnFun = `open_whiteStudio_efb('emptyStep')`;
          message = efb_var.text.itAppearedStepsEmpty;
          returnState = true;
        } else if (authMissing.length > 0) {
          // B4: a login / registration form without the fields its handler reads cannot work.
          btnText = efb_var.text.help;
          btnFun = `open_whiteStudio_efb('${valj_efb[0].type}')`;
          message = String(efb_var.text.authFieldsMissing || 'A %1$s form needs these fields: %2$s. Choose the form type again to add them.')
            .replace('%1$s', efb_var.text[valj_efb[0].type] || valj_efb[0].type).replace('%2$s', authMissing.join(', '));
          returnState = true;
        } else if (valj_efb[0].type == "payment" && gateway == -1) {
          btnText = efb_var.text.help;
          btnFun = `open_whiteStudio_efb('paymentform')`;
          message = efb_var.text.addPaymentGetway;
          icon = 'bi-exclamation-triangle';
          returnState = true;
        } else if (valj_efb[0].type == "persiaPay" && gateway == -1) {
          btnText = efb_var.text.help;
          btnFun = `open_whiteStudio_efb('persiaPay')`;
          message = efb_var.text.addPaymentGetway;
          icon = 'bi-exclamation-triangle';
          returnState = true;
        } else if ((valj_efb[0].type == "payment" || valj_efb[0].type == "persiaPay") && valj_efb[0].captcha == true) {
          btnText = efb_var.text.help;
          btnFun = `open_whiteStudio_efb('paymentform')`;
          message = efb_var.text.paymentNcaptcha;
          icon = 'bi-exclamation-triangle';
          returnState = true;
        }

        if (lockedPromptEfb && typeof efb_upgrade_prompt_efb === 'function') {
          // The save box gives way to the upgrade dialog (it waits for the close to finish).
          if (stated !== -1) state_modal_show_efb(0);
          efb_upgrade_prompt_efb(lockedPromptEfb);
          resolve(false);
          return;
        }
        if (lockedPromptEfb) {
          btnText = efb_var.text.activateProVersion;
          btnFun = `open_whiteStudio_efb('pro')`;
          message = efb_var.text.youUseProElements;
          title = efb_var.text.proVersion;
          icon = 'bi-gem';
          btnIcon = icon;
        }
        if (state == false) {
          btn = `<button type="button" class="efb btn efb btn-outline-pink efb-btn-lg mt-3 mb-3" onclick ="${btnFun}">
            <i class="efb ${btnIcon} mx-2"></i> ${btnText} </button>`;
          body = `
            <div class="efb pro-version-efb-modal efb"></div>
            <h5 class="efb txt-center text-darkb fs-6">${message}</h5>
            <div class="efb text-center ">
              ${btn}
            </div>
          `;
          check_show_box();

        }
        if(( returnn==false && stated==0) ||  stated==1 ){
           state_modal_show_efb(1);
        } else if(returnn==true && stated==0){
          state_modal_show_efb(0);
        }else if (stated==-1){
          resolve(returnn);
          return;
        }

        resolve(returnn);
      } catch (error) {
        store_form_efb();
        btnIcon = 'bi-bug';
        body = `
          <div class="efb pro-version-efb-modal efb"></div>
          <h5 class="efb txt-center text-darkb fs-6">${efb_var.text.pleaseReporProblem}</h5>
          <div class="efb text-center">
            <button type="button" class="efb btn efb btn-outline-pink efb-btn-lg mt-3 mb-3" onclick ="fun_report_error('fun_saveFormEfb','${error}')">
              <i class="efb bi-megaphone ${efb_var.rtl == 1 ? 'ms-2' : 'me-2'}"></i> ${efb_var.text.reportProblem} </button>
          </div>
        `;
        show_modal_efb(body, efb_var.text.error, btnIcon, 'error', { flow: 'save' });

        state_modal_show_efb(1);
        reject(error);
      }
    }, 100);
  });
};

let editFormEfb =async () => {
  valueJson_ws_p = 0;
  let dropZoneEFB = document.getElementById('dropZoneEFB');
  dropZoneEFB.innerHTML = efbLoadingCard('',4);
  if (sessionStorage.getItem('valj_efb')) { valj_efb = JSON.parse(sessionStorage.getItem('valj_efb')); }
  // A saved form has every amount/step as a string; the builder compares them as numbers (A2).
  if (typeof efbNormalizeOrderEfb === 'function') efbNormalizeOrderEfb(valj_efb);
  if (typeof efbHealStepsEfb === 'function') efbHealStepsEfb(valj_efb);
  // A form made elsewhere may lack the keys the builder draws with (row 0's button icons and thank-you texts, a step's
  // classes, ...): they get a new form's values here, in the builder's copy only; the owner's Save stores them.
  if (typeof efbFillBuilderDefaultsEfb === 'function' && typeof efb_new_form_row0_efb === 'function') efbFillBuilderDefaultsEfb(valj_efb, efb_new_form_row0_efb(), efb_new_step_row_efb(1, 1));
  let p = calPLenEfb(valj_efb.length)
  const len = (valj_efb.length) * p || 10;

  // B1: resolves once the canvas is drawn, so callers (efbBuilderApi.render) need no guessed timer.
  return new Promise((efbCanvasDrawn) => setTimeout(() => {
    dropZoneEFB.innerHTML = "<!-- edit efb -->"
    for (let v in valj_efb) {

      try {
        if (valj_efb[v].type != "option" && valj_efb[v].type != 'r_matrix') {
          const type = valj_efb[v].type == "step" ? "steps" : (valj_efb[v].elementId || valj_efb[v].type);

          let el = addNewElement(type, valj_efb[v].id_, true, false);

          dropZoneEFB.innerHTML += el;

          if (valj_efb[v].hasOwnProperty('type') &&  valj_efb[v].type != "form" && valj_efb[v].type != "step" && valj_efb[v].type != "html" && valj_efb[v].type != "register" && valj_efb[v].type != "login" && valj_efb[v].type != "subscribe" && valj_efb[v].type != "survey" && valj_efb[v].type != "payment" && valj_efb[v].type != "smartForm") {

            funSetPosElEfb(valj_efb[v].dataId, valj_efb[v].label_position)}

          if (type == 'maps') {
            setTimeout(() => {
              if (typeof efbCreateMap === 'function') efbCreateMap(valj_efb[v].id_ ,valj_efb[v],false)
            }, (len * 2));
          }

        }

      } catch (error) {
      }
    }

    // F09: each child of a repeater group into its group's container.
    if (typeof efbRptPlaceChildren === 'function') efbRptPlaceChildren();
    fub_shwBtns_efb()

    // editFormEfb also runs while the mobile frame is open (duplicate field,
    // undo, closing the preview modal, ...). The markup above is always
    // desktop-channel, so re-project the mobile values afterwards - otherwise
    // every field snaps back to full width (col-md-12) inside the phone frame.
    efbProjectMobileViewEfb();

    setTimeout(() => {
      efb_builder_maybe_warn_email_delivery();
    }, 250);
    efbCanvasDrawn();
    if (typeof efb_after_canvas_draw_efb === 'function') efb_after_canvas_draw_efb();
  }, len));

}

function obj_resort_row(step) {

  for (let v of valj_efb) {
    if (v.step == step) {
      v.step = step;
      if (v.dataId) {

        if (document.getElementById(v.id_)) document.getElementById(v.id_).dataset.step = step;
      }
    }
  }

  fub_shwBtns_efb()
  if (valj_efb[0].steps == 1) fun_handle_buttons_efb(false);
}
/* Whether a field needs Free Plus/Pro, from today's field list rather than the
   flag saved with the form: forms saved before a field became free (terms,
   country list, rating, heading in 4.3.1) still carry pro:true. A type the
   list does not know keeps its saved flag. */
function efb_field_is_pro_efb(el) {
  if (!el || typeof el !== 'object') return false;
  if (typeof fields_efb !== 'undefined' && el.type) {
    const def = fields_efb.find(x => x.id === el.type);
    if (def && Object.prototype.hasOwnProperty.call(def, 'pro')) return def.pro === true;
  }
  return el.pro === true || el.pro === 1 || el.pro === '1';
}

/* Name of the step row a new form gets with its first field. formName_Efb holds the form type key
   ('form', 'login', ...) once a form is created, but new-efb.js boots it with the translated word
   (efb_var.text.form) and the saved form name replaces it after a Save, so the lookup can miss:
   fall back to the form type, then to "Form", instead of calling toUpperCase() on undefined. */
function efb_first_step_name_efb() {
  const t = (typeof efb_var === 'object' && efb_var && efb_var.text) || {};
  const name = t[formName_Efb] || (typeof form_type_emsFormBuilder !== 'undefined' && t[form_type_emsFormBuilder]) || t.form || '';
  return String(name).toUpperCase();
}

/* The step row a new form gets with its first field (addNewElement()). editFormEfb() also gives a step made
   elsewhere the keys of this row the builder draws with that it lacks (efbFillBuilderDefaultsEfb() in new-efb.js). */
function efb_new_step_row_efb(step, amount) {
  return {
    id_: `${step}`, type: 'step', dataId: `${step}`, classes: '',
    id: `${step}`, name: efb_first_step_name_efb(), icon: 'bi-ui-checks-grid', step: step, amount: amount, EfbVersion: 2, message: "",
    label_text_size: 'fs-5', el_text_size: 'fs-5', label_text_color: 'text-darkb',
    el_text_color: 'text-labelEfb', message_text_color: pub_message_text_color_efb, icon_color: pub_icon_color_efb, visible: 1
  };
}

let sampleElpush_efb = (rndm, elementId) => {

  const testb = valj_efb.length;
  amount_el_efb = amount_el_efb ?amount_el_efb: (valj_efb[testb-1].amount +1);
  step_el_efb = step_el_efb ? step_el_efb: valj_efb[0].steps ;
  const label_align = efb_var.rtl == 1 ? 'txt-right' : 'txt-left'
  const txt_color = elementId != "yesNo" ? pub_el_text_color_efb : pub_txt_button_color_efb
  p=()=>{const l =fields_efb.find(x=>x.id == elementId);  return l && l.hasOwnProperty('pro')? l.pro :0} ;
  let pro = p();

  let size = 100;

  let type = elementId;
  switch (elementId) {
    case "firstName":
    case "lastName":
      size = "50";
      type = "text";
      break;
    case "country":
      size = "50";
      type = "conturyList";
      break;
      case "statePro":
        size = "50";
        type = "stateProvince";
      break;
      case "city":
        size = "50";
        type = "cityList";
      break;

    default:
      size = 100;
      break;
  }

  if (elementId == "dadfile" || elementId == "switch" || elementId == "rating" || elementId == "esign" || elementId == "maps"
    || elementId == "html" || elementId == "stateProvince" || elementId == "conturyList" || elementId == "payMultiselect" || elementId == "cityList"
    || elementId == "paySelect" || elementId == "payRadio" || elementId == "payCheckbox" || elementId == "heading" || elementId == "link" || elementId == "stripe" || elementId == "persiaPay" || elementId == "trmCheckbox") { pro = true }

  if (elementId != "file" && elementId != "dadfile" && elementId != "html" && elementId != "steps" && elementId != "heading" && elementId != "link"
    && elementId != "section" && elementId != "pdfview" && elementId != "blanks" && elementId != "audio_recorder" && elementId != "video_recorder" && elementId != "screen_recorder") {

    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: type, elementId: elementId, placeholder: efb_var.text[elementId], value: '', size: size, message: "",
      id: '', classes: '', name: efb_var.text[elementId], required: 0, amount: amount_el_efb, step: step_el_efb,  label_text_size: 'fs-6',
      label_position: 'up', el_text_size: 'fs-6', label_text_color: pub_label_text_color_efb, el_border_color: 'border-d',
      el_text_color: txt_color, message_text_color: pub_message_text_color_efb, el_height: 'h-d-efb', label_align: label_align, message_align: 'justify-content-start',
      el_align: 'justify-content-start', pro: pro, icon_input: ''
    })

    if (elementId == "stripe") {
      Object.assign(valj_efb[0], { getway: 'stripe'});
      if(valj_efb[0].hasOwnProperty('currency')==false) Object.assign(valj_efb[0], { currency: 'usd' })
      if(valj_efb[0].hasOwnProperty('paymentmethod')==false) Object.assign(valj_efb[0], { paymentmethod: 'charge' })
      valj_efb[0].type = 'payment';
      form_type_emsFormBuilder = "payment";
      valj_efb[testb].el_text_color="text-white"
    }else if (typeof efbPayIsGatewayEfb === 'function' && efbPayIsGatewayEfb(elementId)) {
      // PAY00: a framework gateway (registered by its add-on): the form becomes a payment form.
      efbPayOnAddEfb(valj_efb.length - 1);
    }else if (elementId == "persiaPay") {
      Object.assign(valj_efb[0], { getway: 'persiaPay', currency: 'irr', paymentmethod: 'charge', persiaPay:'zarinPal' });
      valj_efb[0].type = 'payment';
      form_type_emsFormBuilder = "payment";
      valj_efb[testb].el_text_color ="text-white"
    }else if (elementId == "esign") {
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], {
        icon: 'bi-save', icon_color: "text-white", button_single_text: efb_var.text.clear,
        button_color: pub_bg_button_color_efb
      })
    } else if (elementId == "yesNo") {
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { button_1_text: efb_var.text.yes, button_2_text: efb_var.text.no, button_color: pub_bg_button_color_efb })
    } else if (elementId == "maps") {
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { lat: 49.24803870604257, lng: -123.10512829684463, mark: 1, zoom: 12 });

      setTimeout(() => {
        document.getElementById('maps').draggable = false;
        if (document.getElementById('maps_b')) document.getElementById('maps_b').classList.add('disabled')
      }, valj_efb.length * 5);
    } else if (elementId == "repeater") {
      // F09: a repeater group (its fields are rows with group = this id; efbRptAfterAdd() adds the first one).
      Object.assign(valj_efb[valj_efb.length - 1], { placeholder: '', min_rows: '1', max_rows: '10', default_rows: '1', rows_from: '', row_label: '',
        collapsible: '0', collapse_prev: '1', rpt_layout: 'blocks', btn_add_text: '', rmv_confirm: '1' });
    } else if (elementId == "hiddenField") {
      // F08: a hidden value; no placeholder, never required, a template in value ('' = nothing until set).
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { value: '', placeholder: '', name: efb_var.text.hiddenField || 'Hidden field' });
      delete valj_efb[indx].required;
    } else if (elementId == "advdate") {
      // F06 defaults (contract §4.1): the calendar follows the site language until the owner picks one.
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { cal_v: 1, cal_default: 'auto', date_mode: 'single', input_mode: 'both', placeholder: '' });
    } else if (elementId == "multiselect" || elementId == "payMultiselect") {
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], {
        maxSelect: 2,
        minSelect: 0
      })
    } else if (elementId == "calc") {
      // F04: the result of a formula; 2 decimal places, empty answers count as 0, shown to the visitor.
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { formula: '', calc_show: 'visible', calc_empty: 'zero', num_decimals: '2', placeholder: '' });
    } else if (elementId == "ranking") {
      // F05-G: shuffled at first for each visitor; required answers need a move or "Keep this order".
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { op_random: '1', rank_touch: '1', placeholder: '' });
    }else if (elementId == "chlCheckBox" || elementId == "chlRadio") {
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], {
        pholder_chl_value: efb_var.text.qty
      })
    }

  } else if (elementId == "html") {
    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, value: '', amount: amount_el_efb, step: step_el_efb, pro: pro
    })
  } else if (elementId == "heading") {
    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, classes: '', value: efb_var.text[elementId], amount: amount_el_efb, step: step_el_efb, el_text_size: 'display-4',
      el_text_color: 'text-dark', el_align: 'justify-content-start', pro: pro
    })
  } else if (elementId == "section") {
    // F10-B: a section heading; its fields are the ones after it in its step (never stored as a list).
    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, elementId: elementId, name: efb_var.text.section || 'Section', message: '', classes: '', amount: amount_el_efb, step: step_el_efb,
      size: 100, collapsible: '1', collapsed: '0', el_text_size: 'fs-5', el_text_color: 'text-labelEfb', label_align: label_align, pro: pro
    })
  } else if (elementId == "blanks") {
    // F10 phase 2: the sentence with [[label]] marks is the value (the Fill in the Blanks add-on draws and checks it).
    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, elementId: elementId, name: efb_var.text.blanks || 'Fill in the blanks', message: '', classes: '', amount: amount_el_efb, step: step_el_efb,
      size: 100, required: 0, value: efb_var.text.blanksSample || 'The capital of France is [[capital]].', label_text_size: 'fs-6', label_position: 'up', label_text_color: pub_label_text_color_efb,
      el_text_size: 'fs-6', el_text_color: txt_color, message_text_color: pub_message_text_color_efb, label_align: label_align, message_align: 'justify-content-start', el_border_color: 'border-d', pro: pro
    })
  } else if (elementId == "pdfview") {
    // F10 phase 2: a PDF from the media library (layout-builder-efb.js); no answer.
    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, elementId: elementId, name: efb_var.text.pdfview || 'PDF viewer', message: '', classes: '', amount: amount_el_efb, step: step_el_efb,
      size: 100, src: '', pdf_height: '600', pdf_dl: '1', pro: pro
    })
  } else if (elementId == "link") {
    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, classes: '', value: efb_var.text[elementId], amount: amount_el_efb, step: step_el_efb, el_text_size: 'fs-3',
      el_text_color: 'text-primary', el_align: 'justify-content-start', href: "https://whitestudio.team", pro: pro
    })
  } else if (elementId == "steps") {
    step_el_efb = step_el_efb == 0 ? 1 : step_el_efb;
    const stepName = efb_var.text[formName_Efb] != undefined ? efb_var.text[formName_Efb].toUpperCase() : efb_var.text.step;
    // After a deletion the number of the new step can be the id of another one.
    const stepId = typeof efbFreeStepIdEfb === 'function' ? efbFreeStepIdEfb(valj_efb, step_el_efb) : `${step_el_efb}`;
    valj_efb.push({
      id_: stepId, type: 'step', dataId: stepId, classes: 'stepNavEfb',
      id: stepId, name: stepName, icon: '', step: step_el_efb, amount: amount_el_efb, EfbVersion: 2, message: "",
      label_text_size: 'fs-5', el_text_size: 'fs-5', label_text_color: 'text-darkb',
      el_text_color: 'text-dark', message_text_color: pub_message_text_color_efb, icon_color: pub_icon_color_efb, icon: 'bi-ui-checks-grid', visible: 1
    });

  }else if (elementId == "contury" || elementId == "statePro" ){

  } else {

    valj_efb.push({
      id_: rndm, dataId: `${rndm}-id`, type: elementId, placeholder: elementId, value: 'allformat', size: 100,
      message: "", id: '', classes: '', name: efb_var.text[elementId], required: 0, amount: amount_el_efb, step: step_el_efb,
       label_text_size: 'fs-6', message_text_size: 'fs-7', el_text_size: 'fs-6', file: 'allformat',
      label_text_color: pub_label_text_color_efb, label_position: 'up', el_text_color: 'text-dark', message_text_color: pub_message_text_color_efb, el_height: 'h-d-efb',
      label_align: label_align, message_align: 'justify-content-start', el_border_color: 'border-d',
      el_align: 'justify-content-start', pro: pro
    })
    if (elementId == "dadfile") {
      const indx =(valj_efb.length) - 1;
      Object.assign(valj_efb[indx], { icon: 'bi-cloud-arrow-up-fill', icon_color:pub_icon_color_efb, button_color: pub_bg_button_color_efb })

    }else if(elementId == "file"){
      const indx =(valj_efb.length) - 1;
      // QA-2 note: a new File field takes documents and images ("allformat"), not only archives.
      valj_efb[indx].value = 'allformat';
      valj_efb[indx].file = 'allformat';
    }else if(elementId == "audio_recorder" || elementId == "video_recorder" || elementId == "screen_recorder"){
      const indx =(valj_efb.length) - 1;
      valj_efb[indx].value = 'media';
      valj_efb[indx].file = 'media';
      valj_efb[indx].record_quality = elementId == "audio_recorder" ? 'standard' : '720p';
      valj_efb[indx].max_duration = 90;
      valj_efb[indx].max_fsize = '20';
      // UX extras - see docs/recorder-fields.md for the full settings registry
      valj_efb[indx].rec_countdown = '3';
      valj_efb[indx].rec_download = 1;
      if (elementId == "audio_recorder") valj_efb[indx].rec_noise = 1;
      if (elementId == "video_recorder") { valj_efb[indx].rec_facing = 'user'; valj_efb[indx].rec_mirror = 1; }
      if (elementId != "audio_recorder") valj_efb[indx].rec_watermark = 1;
    }

  }

  if (elementId == "email") {
    // The visitor's confirmation e-mail is on by default (4.4.0): the first e-mail field of a form is its recipient.
    efbEmailRecipientOnAdd(valj_efb, valj_efb[valj_efb.length - 1]);
    valj_efb[valj_efb.length - 1].email_suggest = '1'; // F03 J1: the typo hint is on for a new e-mail field
    setTimeout(() => {
      efb_builder_maybe_warn_email_delivery();
    }, 250);
  }

}

/* ------------------------------------------------------------------ the visitor's confirmation e-mail, on by default */
/*
 * Since 4.4.0 an E-mail field's "this e-mail receives the confirmation" switch (field noti, form email_to and sendEmail)
 * is on by default: a new e-mail field becomes the recipient when the form has none yet; email_to holds one field, so
 * a later e-mail field stays off. The owner can switch it off (saved as noti 0). Saved forms keep their choice: only
 * an e-mail field added now, a template or a quick form gets the default. Twin: Emsfb\Builder_Api::email_recipient_default().
 */
/** The form's recipient field id: email_to when it names an e-mail field of the form, else ''. */
function efbEmailRecipientOf(list) {
  if (!Array.isArray(list) || !list[0]) return '';
  const to = list[0].email_to;
  if (typeof to !== 'string' || to === '' || to === 'false') return '';
  return list.some((r, i) => i > 0 && r && r.type === 'email' && r.id_ === to) ? to : '';
}
const efbEmailNotiOff = (r) => r && Object.prototype.hasOwnProperty.call(r, 'noti') && [0, '0', false, 'false'].includes(r.noti);
/** A new e-mail field (row) of the form (list): the recipient when the form has none; returns whether it became it. */
function efbEmailRecipientOnAdd(list, row) {
  if (!Array.isArray(list) || !list[0] || !row || row.type !== 'email' || efbEmailNotiOff(row)) return false;
  if (efbEmailRecipientOf(list) !== '') return false;
  row.noti = 1;
  list[0].email_to = row.id_;
  list[0].sendEmail = true;
  return true;
}
/** A new form (a template, a quick form): its first e-mail field not switched off becomes the recipient when none is set. */
function efbEmailRecipientDefault(list) {
  if (!Array.isArray(list) || !list[0]) return list;
  const named = efbEmailRecipientOf(list);
  if (named !== '') {
    // The template names its recipient without the field's switch: the switch follows it (shown on, sent).
    const r = list.find((x, i) => i > 0 && x && x.id_ === named);
    if (r && !Object.prototype.hasOwnProperty.call(r, 'noti')) { r.noti = 1; list[0].sendEmail = true; }
    return list;
  }
  // A field already switched on (the template chose it), else the first one not switched off.
  const first = list.find((r, i) => i > 0 && r && r.type === 'email' && [1, '1', true, 'true'].includes(r.noti))
    || list.find((r, i) => i > 0 && r && r.type === 'email' && !efbEmailNotiOff(r));
  if (first) efbEmailRecipientOnAdd(list, first);
  return list;
}
let optionElpush_efb = async (parent, value, rndm, op, tag) => {
  const u = (url)=>{
    url = url.replace(/(http:\/\/)+/g, 'http:@efb@');
    url = url.replace(/(https:\/\/)+/g, 'https:@efb@');
    url = url.replace(/([/])+/g, '@efb@');
    return url;
   }
  if (typeof tag == "undefined" || (typeof tag=="string" && tag.includes("pay")==false) || tag.includes("img")==true ) {
    valj_efb.push({ id_: rndm, dataId: `${rndm}-id`, parent: parent, type: `option`, value: value, id_op: op, step: step_el_efb, amount: amount_el_efb });

    if(typeof tag != "undefined"  && tag.includes("img")==true){
      const ind= (valj_efb.length) - 1;
      Object.assign(valj_efb[ind], {
        sub_value: efb_var.text.sampleDescription,
        src:u(efb_var.images.head)
      })

      if(tag=='imgRadio'){
        valj_efb[ind].value = efb_var.text.newOption;
      }
    }
  } else {
    valj_efb.push({ id_: rndm, dataId: `${rndm}-id`, parent: parent, type: `option`, value: value, id_op: op, step: step_el_efb, price: 0, amount: amount_el_efb });
  }

}

/* F18: drag and click of the palette tiles. Bound per tile, once (a redrawn palette after a plan
   change binds its new tiles; the drop zone's own listeners are never bound twice). */
function efb_bind_palette_tiles_efb(root) {
  for (const el_efb of (root || document).querySelectorAll(".draggable-efb")) {
    if (el_efb.dataset.efbBound === '1') continue;
    el_efb.dataset.efbBound = '1';

    el_efb.addEventListener("dragstart", (event) => {
      event.dataTransfer.setData("text/plain", el_efb.id)
      event.dataTransfer.effectAllowed = 'copy';
    });

    el_efb.addEventListener("click", (event) => {
      if( document.body.classList.contains('mobile')==false && (el_efb.getAttribute('draggable')==true ||el_efb.getAttribute('draggable')=="true") ){
        fun_efb_add_el(el_efb.id);}
      });

    // A locked tile cannot be dragged; dropping it on the form used to do nothing at all. It says why, like a click on it.
    if (el_efb.getAttribute('draggable') === 'false') {
      el_efb.addEventListener('pointerdown', (down) => {
        const start = { x: down.clientX, y: down.clientY };
        document.addEventListener('pointerup', (up) => {
          const zone = document.getElementById('dropZoneEFB'), over = document.elementFromPoint(up.clientX, up.clientY);
          const btn = el_efb.querySelector('button');
          if (zone && over && zone.contains(over) && btn && Math.hypot(up.clientX - start.x, up.clientY - start.y) > 10) btn.click();
        }, { once: true });
      });
    }
  }
}

function create_dargAndDrop_el() {

  const dropZoneEFB = document.getElementById("dropZoneEFB");
  let _efbDropTarget = null;
  let _efbDropPos = 'after';

  const _efbClearIndicators = () => {
    document.querySelectorAll('.efb-drop-indicator').forEach(el => el.remove());
    document.querySelectorAll('.efb-drop-above, .efb-drop-below').forEach(el => {
      el.classList.remove('efb-drop-above', 'efb-drop-below');
    });
  };

  const _efbClosestField = (target) => {
    let el = target;
    while (el && el !== dropZoneEFB) {
      if (el.parentNode === dropZoneEFB && (el.classList.contains('efbField') || el.classList.contains('showBtns') || el.dataset.tag === 'buttonNav' || el.id === 'button_group_efb')) {
        return el;
      }
      if (el.parentNode === dropZoneEFB && el.tagName && (el.tagName.toLowerCase() === 'section' || el.tagName.toLowerCase() === 'section')) {
        return el;
      }
      el = el.parentNode;
    }
    return null;
  };

  dropZoneEFB.addEventListener("dragover", (event) => {
    event.preventDefault();
    event.dataTransfer.dropEffect = 'copy';

    const fieldEl = _efbClosestField(event.target);
    if (!fieldEl || fieldEl.id === 'button_group_efb' || fieldEl.dataset.tag === 'buttonNav') {
      _efbClearIndicators();
      _efbDropTarget = null;
      _efbDropPos = 'after';
      return;
    }

    const rect = fieldEl.getBoundingClientRect();
    const midY = rect.top + rect.height / 2;
    const pos = event.clientY < midY ? 'before' : 'after';

    if (fieldEl.classList.contains('stepNavEfb') && fieldEl.dataset.step === '1') {
      _efbDropTarget = fieldEl;
      _efbDropPos = 'after';
      _efbClearIndicators();
      fieldEl.classList.add('efb-drop-below');
      return;
    }

    if (fieldEl.classList.contains('stepNavEfb') && pos === 'before') {
      const prevSib = fieldEl.previousElementSibling;
      if (!prevSib || prevSib.classList.contains('stepNavEfb') || !prevSib.classList.contains('efbField')) {
        _efbDropTarget = fieldEl;
        _efbDropPos = 'after';
        _efbClearIndicators();
        fieldEl.classList.add('efb-drop-below');
        return;
      }
    }

    if (_efbDropTarget === fieldEl && _efbDropPos === pos) return;

    _efbClearIndicators();
    _efbDropTarget = fieldEl;
    _efbDropPos = pos;

    if (pos === 'before') {
      fieldEl.classList.add('efb-drop-above');
    } else {
      fieldEl.classList.add('efb-drop-below');
    }
  });

  dropZoneEFB.addEventListener("dragleave", (event) => {
    if (!dropZoneEFB.contains(event.relatedTarget)) {
      _efbClearIndicators();
      _efbDropTarget = null;
    }
  });

  efb_bind_palette_tiles_efb(document);

  dropZoneEFB.addEventListener("drop", (event) => {
    event.preventDefault();
    _efbClearIndicators();

    const t = event.dataTransfer.getData("text/plain");
    // F09: dropped inside a repeater group's container: the field becomes one of the group's fields.
    const rptBodyEfb = event.target && event.target.closest ? event.target.closest('[data-rpt-body]') : null;
    if (rptBodyEfb && t && t !== "step" && t !== "steps" && typeof efbRptDropInto === 'function') {
      const afterChild = event.target.closest('section.efbField');
      efbRptDropInto(rptBodyEfb.dataset.rptBody, t, afterChild && afterChild.parentElement === rptBodyEfb ? afterChild : null);
      _efbDropTarget = null;
      _efbDropPos = 'after';
      return;
    }
    if (t !== "step" && t != null && t != "") {
      let insertAfterEl = null;
      if (_efbDropTarget) {
        if (_efbDropPos === 'before') {
          insertAfterEl = _efbDropTarget.previousElementSibling;
          if (_efbDropTarget.dataset && _efbDropTarget.dataset.step) {
            step_el_efb = Number(_efbDropTarget.dataset.step) || step_el_efb;
          }
        } else {
          insertAfterEl = _efbDropTarget;
          if (_efbDropTarget.dataset && _efbDropTarget.dataset.step) {
            step_el_efb = Number(_efbDropTarget.dataset.step) || step_el_efb;
          }
        }
      }
      const step1El = dropZoneEFB.querySelector('.stepNavEfb[data-step="1"]');
      if (step1El && (insertAfterEl === null || insertAfterEl === step1El.previousElementSibling)) {
        insertAfterEl = step1El;
      }
      fun_efb_add_el(t, insertAfterEl);
    }

    _efbDropTarget = null;
    _efbDropPos = 'after';
  });

}

const add_new_option_efb = (parentsID, idin, value, id_ob, tag) => {
  if (typeof efbHistHintEfb === 'function') efbHistHintEfb(efb_var.text.hAddOption || 'Add option', 'addop|' + Math.random());

  let p = document.getElementById("optionListefb")
  let p_prime = p.cloneNode(true)
  const ftyp = tag.includes("pay") ? 'payment' : '';
  const s=tag.includes("pay");
  let l_b = mobile_view_efb ? 'd-block' : 'd-none';
  let parent = valj_efb.find(x=>x.id_ == parentsID)
  let obd = valj_efb.find(x=>x.id_ == id_ob)
  let id = obd.hasOwnProperty("id") ? obd.id : obd.id_;
  let t = "radio";
  if(parent.type.toLowerCase().indexOf("multi")>-1  || parent.type.toLowerCase().includes("checkbox")==true || parent.type.toLowerCase().includes("multiselect")==true  ) t="checkbox"
  const col = ftyp == "payment" || ftyp == "smart" ? 'col-md-7' : 'col-md-12'
  const fun_add = tag != 'r_matrix' ? `onclick="add_option_edit_pro_efb('${parentsID.trim()}','${tag.trim()}',${valj_efb.length})"` : `onclick="add_r_matrix_edit_pro_efb(${parentsID.trim()},${tag.trim()},${valj_efb.length})"`
  document.getElementById('optionListefb').innerHTML +=add_option_edit_admin_efb(0,parentsID,t,idin,tag,id_ob,value,col,s,l_b,ftyp,id ,"");
 const indx = valj_efb.findIndex(x => x.id_ == parentsID);
 if (tag == "radio" && valj_efb[indx].hasOwnProperty('addother') == true && valj_efb[indx].addother == true) {
   const els = valj_efb.filter(obj => { return obj.parent === parentsID });
   document.getElementById(`${parentsID}_options`).innerHTML = '<!--efb.app-->';
   els.forEach(l => {
     document.getElementById(`${parentsID}_options`).innerHTML += add_new_option_view_select(l.id_, l.value, l.id_, 'radio', l.parent);
   });
   document.getElementById(`${parentsID}_options`).innerHTML += add_new_option_view_select("random" + parentsID, efb_var.text.otherTxt, "random" + parentsID, 'radio', parentsID);
 } else if (tag == "ranking") {
   // F05-G: the ranking draws its own list.
   if (typeof efb_choices_redraw_efb === 'function') efb_choices_redraw_efb(parentsID);
} else if (tag == "table_matrix") {
   document.getElementById(`${parentsID}_options`).innerHTML += add_r_matrix_view_select(idin, value, id_ob, tag, parentsID);
 } else if(tag !== "multiselect" && tag !== "payMultiselect" &&  tag !== "imgRadio" || ( tag=="radio" &&  valj_efb[indx].hasOwnProperty('addother') == false )){

   document.getElementById(`${parentsID}_options`).innerHTML += add_new_option_view_select(idin, value, id_ob, tag, parentsID);

 }else if(tag == "imgRadio"){
  document.getElementById(`${parentsID}_options`).innerHTML += add_new_imgRadio_efb(idin, value, id_ob, tag, parentsID);
 }
  for (let el of document.querySelectorAll(`.elEdit`)) {

    el.addEventListener("change", (e) => { change_el_edit_Efb(el); })
  }

  // The option markup above carries the desktop op_style column class;
  // re-project when the mobile frame is open so the new option matches.
  efbProjectMobileViewEfb();
}

const sort_obj_el_efb_ = () => {
  let amount = 0;
  let step = 0;
  let state = false;
  let op_state = false;
  let last_setp =0;
  const len = valj_efb.length;
  for (const el of document.querySelectorAll(".efbField")) {

    amount += 1;
    let indx = valj_efb.findIndex(x => x.id_ === el.id)

    try {
      if (indx != -1) {

        if (el.classList.contains('stepNo')) {
          last_setp +=1;
          step = last_setp ;
          valj_efb[indx].amount = amount;
          valj_efb[indx].step = step;

        } else {

          valj_efb[indx].amount = amount;
          valj_efb[indx].step = step;

        }
        if (op_state == false && (fun_el_select_in_efb(el.dataset.tag) || valj_efb[indx].type == "radio" || valj_efb[indx].type == "checkbox" || valj_efb[indx].type == "payRadio" || valj_efb[indx].type == "payCheckbox")) {

          op_state == true;
          valj_efb.filter(obj => { return obj.parent === valj_efb[indx].id_ }).forEach((value) => {
            amount += 1;
            value.amount = amount;
            value.step = step
          })
        }
      }

    } catch {

    }
  }
  // The number of steps is what stands on the canvas; the next field added at the end belongs to the last one.
  if (last_setp > 0) { valj_efb[0].steps = last_setp; step_el_efb = last_setp; }
  // F09: `group` from the DOM (a field inside a group's container is its child).
  if (typeof efbRptSyncFromDom === 'function') efbRptSyncFromDom();

  if (len > 20) {
    sort_obj_efb()
    const p = calPLenEfb(len)
    wating_sort_complate_efb((len * (Math.log(len)) * p))
  } else {
    sort_obj_efb()
  }

  if (state) fub_shwBtns_efb();

}

const sort_obj_el_efb = () => {
  let amount = 1;
  let step = 0;
  let state = false;
  for (const el of document.querySelectorAll(".efbField")) {

    if (el.classList.contains('stepNavEfb')) {
      amount = 1;
      step = el.dataset.step;
    } else {
      if (step == 1) {

        const indx = valj_efb.findIndex(x => x.dataId == el.dataset.id)

        const lastIndx = (valj_efb.length) - 1;

        valj_efb[indx].step = valj_efb[lastIndx].step
        valj_efb[indx].amount = !valj_efb[lastIndx].amount ? 1 : Number(valj_efb[lastIndx].amount) + 1;

        state = true;
      } else {
        el.dataset.amount = amount;
        el.dataset.step = step;
        amount = amount + 1;
        const indx = valj_efb.findIndex(x => x.dataId == el.dataset.id)

        if (indx != -1) {
          valj_efb[indx].amount = amount;
          valj_efb[indx].step = step;
        }
      }
    }
    const indx = valj_efb.findIndex(x => x.dataId == el.dataset.id)

  }

  if (state) fub_shwBtns_efb();
}

function add_option_edit_pro_efb(parent, tag, len) {

  const p = calPLenEfb(len)
  len = len < 50 ? 200 : (len + Math.log(len)) * p
  const id_ob = Math.random().toString(36).substr(2, 9);

  optionElpush_efb(parent, efb_var.text.newOption, id_ob, id_ob, tag);
  setTimeout(() => {
    add_new_option_efb(parent, id_ob, efb_var.text.newOption, id_ob, tag);

  }, len);

}

function show_delete_window_efb(idset,iVJ) {

  let itemLabel = valj_efb[iVJ] && valj_efb[iVJ].hasOwnProperty('type') ? `${valj_efb[iVJ].type} &rsaquo; ${efb_esc_efb(valj_efb[iVJ].name ?? valj_efb[iVJ].value)}` : '';
  // F09: a group is deleted with the fields inside it; say how many.
  const delRowEfb = valj_efb.find(x => x && x.dataId == idset);
  const delMsgEfb = delRowEfb && delRowEfb.type == 'repeater' && typeof efbRptDeleteText === 'function' ? efbRptDeleteText(delRowEfb.id_) : efb_var.text.areYouSureYouWantDeleteItem;
  let body = efb_build_confirm_body('danger', 'bi-trash', efb_var.text.delete, delMsgEfb, itemLabel);
  const is_step = document.getElementById(idset) ? document.getElementById(idset).classList.contains('stepNavEfb') : false;
  // F15 phase 2: rules and calculations that use the field are named before it goes (the same warning as a bulk delete).
  if (!is_step && window.EfbBulk && typeof EfbBulk.refsWarning === 'function') body += EfbBulk.refsWarning([idset]);
  // The first step cannot be removed, so there is no question to ask.
  const step_el = is_step ? document.getElementById(idset) : null;
  if (is_step && !(step_el && step_el.dataset.id != 1)) return;

  /* The confirm button belongs to the dialog, so it is wired once the dialog
     is on screen - which is not necessarily now, if another one still is. */
  const painted = show_modal_efb(body, efb_var.text.delete, 'efb bi-trash mx-2', 'deleteBox', {
    onShown: () => {
      const confirmBtn = document.getElementById('modalConfirmBtnEfb');
      if (!confirmBtn) return;
      if (is_step == false) {
        confirmBtn.dataset.id =idset.slice(0,-3);
        confirmBtn.addEventListener("click", (e) => {
          if (typeof efbHistHintEfb === 'function') { const dr = valj_efb.find(x => x && x.dataId == idset); efbHistHintEfb(String(efb_var.text.hDelField || 'Delete %s').replace('%s', dr ? (dr.name || dr.type) : ''), 'del|' + idset); }
          document.getElementById(confirmBtn.dataset.id).remove();
          obj_delete_row(idset, false, confirmBtn.dataset.id);
          activeEl_efb = 0;
          state_modal_show_efb(0)
          setTimeout(() => { alert_message_efb(efb_var.text.delField || 'The field was deleted.', '', 4, 'success') }, 300);
        })
      } else {
        confirmBtn.dataset.id = idset;
        confirmBtn.addEventListener("click", () => {
          if (typeof efbHistHintEfb === 'function') efbHistHintEfb(efb_var.text.hDelStep || 'Delete step', 'delstep|' + idset);

          activeEl_efb = 0;
          valj_efb[0].steps = Math.max(1, valj_efb[0].steps - 1);
          obj_delete_row(idset, true)
          document.getElementById(confirmBtn.dataset.id).remove();
          sort_obj_el_efb_(); // the steps after it and every field take their new numbers
          state_modal_show_efb(0)
          setTimeout(() => { alert_message_efb(efb_var.text.delStep || 'The step was deleted.', '', 4, 'success') }, 300);

        })
      }
    }
  });
  if (painted) state_modal_show_efb(1);

}

const obj_delete_row = (dataid, is_step) => {

  let foundIndex = Object.keys(valj_efb).length > 0 ? valj_efb.findIndex(x => x.dataId == dataid) : -1;
  const el_type = valj_efb[foundIndex].type;

  if (foundIndex != -1) {
    if (valj_efb[foundIndex].type == "maps") {
      document.getElementById('maps').draggable = true;
      document.getElementById('maps_b').classList.remove('disabled')
    } else if (valj_efb[foundIndex].type == "stripe") {
     const v= valj_efb.findIndex(x => x.type == 'persiaPay');
     if(v==-1){
      valj_efb[0].type = "form";
      form_type_emsFormBuilder = "form";
     }

    } else if (el_type == 'repeater' && typeof efbRptOnDelete === 'function') {
      // F09: the group's fields and their options go with it (they are after it in the array).
      efbRptOnDelete(valj_efb[foundIndex].id_);
      foundIndex = valj_efb.findIndex(x => x.dataId == dataid);
    } else if (fun_el_select_in_efb(el_type) || fun_el_check_radio_in_efb(el_type) || valj_efb.some(x => x && x.parent && x.parent == valj_efb[foundIndex].id_)) {
      obj_delete_options(valj_efb[foundIndex].id_) // also the rows of a matrix, the text of Terms, the choices of a ranking
      foundIndex = valj_efb.findIndex(x => x.dataId == dataid);
    } else if (valj_efb[foundIndex].type == 'email' && valj_efb[0].email_to == valj_efb[foundIndex].id_) {
     const vnoti = valj_efb.filter(obj => {
      return obj.noti == 1
    })

     let count =0;
     let id = ''
     if (Object.keys(vnoti).length === 0){
      valj_efb[0].email_to = ''
      valj_efb[0].sendEmail =0
     }else{
       for(let i in vnoti){

         if(vnoti[i].hasOwnProperty('id_') && vnoti[i].id_!= valj_efb[foundIndex].id_ && Number(vnoti[i].noti)==1 ){
            count+=1;
            id = vnoti[i].id_;
          }
       }

     }
     valj_efb[0].sendEmail =count>0 ? 1 : 0;
     valj_efb[0].email_to = id

    }

    valj_efb.splice(foundIndex, 1);
  }
  obj_resort_row(step_el_efb);
}
const obj_delete_options = (parentId) => {
  valj_efb_ = valj_efb.filter(item => item.parent !== parentId);
  valj_efb = valj_efb_;
}
const obj_delete_the_option = (id) => {
  let foundIndex = Object.keys(valj_efb).length > 0 ? valj_efb.findIndex(x => x.id_op == id) : -1;
  if (foundIndex != -1) valj_efb.splice(foundIndex, 1);
}

function show_duplicate_fun(id,fild_name) {
  emsFormBuilder_duplicate(id,'input' ,fild_name)

}

let enableDragSort = (listClass) => {
  const sortLists = document.getElementsByClassName(listClass);
  Array.prototype.map.call(sortLists, (lst) => { enableDragList(lst) });
}

let enableDragList = (lst) => {
  Array.prototype.map.call(lst.children, (item) => { enableDragItem(item) });
}

let enableDragItem = (item) => {
  if (!item.classList.contains('stepNavEfb')) {
    item.setAttribute('draggable', true)
  }
}
let status_drag_start = false;
let handleDrag = (item) => {

  const selectedItem = item.target,
    lst = selectedItem.parentNode,
    x = event.clientX,
    y = event.clientY;

  let swapItem = document.elementFromPoint(x, y) === null ? selectedItem : document.elementFromPoint(x, y);

  if (status_drag_start == false) {

    for (let i of valj_efb) {

      if (i.type != "option" && i.type != "form" && i.type != "payment" && selectedItem.id != i.id_ && selectedItem.previousElementSibling.id != i.id_) {
        document.getElementById(i.id_).classList.add("drophere")
      }
    }
    status_drag_start = true;
  }

  selectedItem.classList.add('drag-sort-active-efb');
  if (lst === swapItem.parentNode) {
    swapItem = swapItem !== selectedItem.nextSibling && swapItem.dataset == "steps" && swapItem.id != "1" ? swapItem : swapItem.nextSibling;
    const step1El = lst.querySelector('.stepNavEfb[data-step="1"]');
    if (step1El && (swapItem === step1El || (!swapItem && step1El === lst.firstElementChild))) {
      return;
    }
    if (lst.insertBefore(selectedItem, swapItem)) {

    }
  }
}

let handleDrop = (item) => {
  item.target.classList.remove('drag-sort-active-efb');
  if (typeof efbHistHintEfb === 'function') { const mr = valj_efb.find(x => x && x.id_ == (item.target && item.target.id)); efbHistHintEfb(String(efb_var.text.hMoveField || 'Move %s').replace('%s', mr ? (mr.name || mr.type) : ''), 'move|' + Math.random()); }
  sort_obj_el_efb_()
  if (status_drag_start == true) {
    for (let i of valj_efb) {
      if (i.type != "option" && i.type != "form")
        if (document.getElementById(i.id_)) document.getElementById(i.id_).classList.remove("drophere")
    }
    status_drag_start = false;
  }

}

const sort_obj_efb = () => {
  const len = valj_efb.length;

  let p = calPLenEfb(len)
  setTimeout(() => {
   const  valj_efb_ = valj_efb.sort((a, b) => (efbOrderOf(a) > efbOrderOf(b)) ? 1 : ((efbOrderOf(b) > efbOrderOf(a)) ? -1 : 0))
     valj_efb= valj_efb_;

  }, ((len * p))
  );

}

const delete_option_efb = (id) => {
  if (typeof efbHistHintEfb === 'function') efbHistHintEfb(efb_var.text.hDelOption || 'Delete option', 'delop|' + id);
  document.getElementById(`${id}-gs`).remove();
  if (document.getElementById(`${id}-v`)) document.getElementById(`${id}-v`).remove();
  const indx = valj_efb.findIndex(x => x.id_op == id)
  let ip = valj_efb.findIndex(x => x.id_ == valj_efb[indx].parent)

  if (indx != -1) {
  if (ip!=-1 && typeof valj_efb[ip].value =="string"){
     if(valj_efb[ip].value == valj_efb[indx].id_)valj_efb[ip].value="";
  }else if(ip!=-1){
    const ix = valj_efb[ip].value.findIndex(x=>x == valj_efb[indx].id_);

    if(ix!=-1) valj_efb[ip].value.splice(ix,1);
  }

   valj_efb.splice(indx, 1); }
}

fun_efb_add_el = (t, insertAfterEl) => {

  // F17: a name or address asks for its format first; the chooser calls back with efbNaPendingEfb set.
  if ((t == "address" || t == "name") && typeof efbNaChooseEfb === 'function' && !window.efbNaPendingEfb) { efbNaChooseEfb(t, insertAfterEl); return; }
  // F15: one undo entry, "Add <field>".
  if (typeof efbHistHintEfb === 'function') { const pf = (typeof fields_efb !== 'undefined' && fields_efb.find(x => x.id == t)) || null; efbHistHintEfb(t == 'steps' ? (efb_var.text.hAddStep || 'Add step') : String(efb_var.text.hAddField || 'Add %s').replace('%s', pf ? pf.name : t), 'add|' + Math.random()); }
  const rndm = Math.random().toString(36).substr(2, 9);
  const dropZoneEFB = document.getElementById('dropZoneEFB');

  if (t == "steps" && valj_efb.length < 2) { return; }
  if (valj_efb.length < 2) { dropZoneEFB.innerHTML = "", dropZoneEFB.classList.add('pb') }

  const _insertElHtml = (html, afterEl) => {
    const temp = document.createElement('div');
    temp.innerHTML = html;
    const nodes = Array.from(temp.children);
    let lastInserted = null;
    const step1El = dropZoneEFB.querySelector('.stepNavEfb[data-step="1"]');
    if (afterEl === null && step1El) {
      afterEl = step1El;
    }
    if (afterEl && afterEl.parentNode === dropZoneEFB) {
      let ref = afterEl.nextSibling;
      nodes.forEach(node => {
        dropZoneEFB.insertBefore(node, ref);
        lastInserted = node;
      });
    } else if (afterEl === null && dropZoneEFB.firstChild) {
      let ref = dropZoneEFB.firstChild;
      nodes.forEach(node => {
        dropZoneEFB.insertBefore(node, ref);
        lastInserted = node;
      });
    } else {
      nodes.forEach(node => {
        dropZoneEFB.appendChild(node);
        lastInserted = node;
      });
    }
    return lastInserted;
  };

  let lastInsertedNode = null;
  let naRedrawEfb = false; // F17: the canvas is drawn again with the parts; nothing of this drop to select after it

  if (t == "address" || t == "name") {

    // F17: the parts of the chosen format (efbNaPlanEfb), else the fixed list of before.
    const naPlan = typeof efbNaPlanEfb === 'function' ? efbNaPlanEfb(t) : null;
    const naIds = [];
    const olist = naPlan ? naPlan.parts.map(p => ({ n: t, t: p.el })) : [
      { n: 'name', t: "firstName" }, { n: 'name', t: "lastName" },
      { n: 'address', t: "conturyList" }, { n: 'address', t: "stateProvince" } , { n: 'address', t: "cityList" }, { n: 'address', t: "address_line" }  ,{ n: 'address', t: "postalcode" }
    ]
    for (const ob of olist) {
      if (ob.n == t) {
        const naId = Math.random().toString(36).substr(2, 9);
        naIds.push(naId);
        let el = addNewElement(ob.t, naId, false, false);
        if (insertAfterEl !== undefined && insertAfterEl !== 'APPEND') {
          lastInsertedNode = _insertElHtml(el, insertAfterEl);
          insertAfterEl = lastInsertedNode;
        } else {
          dropZoneEFB.innerHTML += el;
        }
      }
    }
    if (naPlan && typeof efbNaAfterAddEfb === 'function') { efbNaAfterAddEfb(naPlan, naIds); naRedrawEfb = true; }

  } else {

    let el = addNewElement(t, rndm, false, false);
    if(el!='null'){
      if (insertAfterEl !== undefined && insertAfterEl !== 'APPEND') {
        lastInsertedNode = _insertElHtml(el, insertAfterEl);
      } else {
        dropZoneEFB.innerHTML += el;
      }
      switch(t){
        case 'repeater':
          // F09: a new group starts with one text field inside it.
          if (typeof efbRptAfterAdd === 'function') setTimeout(() => efbRptAfterAdd(rndm), 0);
          break;
        case 'mobile':
          break;
        case 'persiaPay':
        case 'stripe':
          funRefreshPricesEfb()
          break
      }
    }
  }

  if (insertAfterEl !== undefined && insertAfterEl !== 'APPEND') {
    sort_obj_el_efb_();
  }

  fub_shwBtns_efb();

  // Mobile view on screen: project the mobile values onto the freshly added
  // field(s). Idempotent over all fields, so multi-field drops (name/address)
  // are covered too.
  efbProjectMobileViewEfb();

  if (t == 'maps') {
    const indx = valj_efb.findIndex(x => x.id_ == rndm);
      setTimeout(() => {
        if (typeof efbCreateMap === 'function') {
          efbCreateMap(rndm ,valj_efb[indx],false);
        } else {
        }
      }, 800);

  }
  if (!naRedrawEfb) setTimeout(() => {
    let vl = lastInsertedNode || dropZoneEFB.lastElementChild;
    if (vl && typeof active_element_efb === 'function') active_element_efb(vl);
  }, 80);
}

function active_element_efb(el) {

 if (el.id != activeEl_efb ) {

    if (activeEl_efb == 0) {
      activeEl_efb = document.getElementById(el.id).dataset.id;

    } else {

      document.getElementById(`btnSetting-${activeEl_efb}`).classList.toggle('d-none');

    }
    const ac = document.querySelector(`.field-selected-efb`);
    if (ac) {
     ac.classList.remove('field-selected-efb')
    }
    activeEl_efb = el.dataset.id
    const eld = document.getElementById(`btnSetting-${activeEl_efb}`);
    if (eld.classList.contains('d-none')) eld.classList.remove('d-none');

    document.querySelector(`[data-id="${activeEl_efb}"]`).classList.add('field-selected-efb')

  }
}

function deactive_element_efb() {
  const ac = document.querySelector(`.field-selected-efb`);
  if (ac) {
   ac.classList.remove('field-selected-efb')
  }else{
    return;
  }

  const el = ac.querySelector('.btn-edit-holder');
  if (el) {
    el.classList.add('d-none');
    activeEl_efb = 0;
  }

}

add_element_dpz_efb = (id) => { fun_efb_add_el(id); }

const colorBtnChangerEfb = (classes, color) => { return classes.replace(/\bbtn+-+[\w\-]+/gi, `${color}`); }
const colorBGrChangerEfb = (classes, color) => { return classes.replace(/\bbg+-+[\w\-]+/gi, `${color}`); }
const inputHeightChangerEfb = (classes, value) => { return classes.replace(/(h-d-efb|h-l-efb|h-xl-efb|h-xxl-efb|h-xxxl-efb)/, `${value}`); }
const fontSizeChangerEfb = (classes, value) => { return classes.replace(/\bfs+-\d+/gi, `${value}`); }
const colChangerEfb = (classes, value) => { return classes.replace(/\bcol-\d+|\bcol-\w+-\d+/, `${value}`); }
const colMdRemoveEfb = (classes) => { return classes.replace(/\bcol-md+-\d+/gi, ``); }
const colMReplaceEfb = (classes,value) => { return classes.replace(/\bcol-md+-\d+/gi, value); }
const headSizeEfb = (classes, value) => { return classes.replace(/\bdisplay+-\d+/gi, `${value}`); }
const colSmChangerEfb = (classes, value) => { return /\bcol-sm-\d+/.test(classes) ? classes.replace(/\bcol-sm-\d+/, ` ${value} `) : `${classes} ${value} `; }
const iconChangerEfb = (classes, value) => { return classes.replace(/(\bbi-+[\w\-]+|bXXX)/g, `${value}`); }
const isNumericEfb = (value) => { return /^\d+$/.test(value); }

funBTNAddOnsEFB=(val,v_required)=>{
  // QA r14 A4: one add-on request at a time (a second press of a busy card sends nothing).
  if (document.querySelector('.addons[aria-busy="true"]')) return;
  let check_ar_pr=(val)=>{
    if (val!="AdnPDP" && val!="AdnADP" || efb_var.setting[val]==1){ // or an Update of one the site has
        return true;
    }else if((val=="AdnADP" &&  efb_var.setting.hasOwnProperty('AdnPDP')==true && efb_var.setting.AdnPDP==true)
    || (val=="AdnPDP" && efb_var.setting.hasOwnProperty('AdnADP')==true && efb_var.setting.AdnADP==true)){

            return false;
    }
    return true;
  }
 if(efb_version>=v_required){
  /* Never post an install the plan does not allow. The card already draws the
     lock; without this the click was sent anyway and whether it installed was
     left to the licensing server, which does not know about the Free Plus
     tier and approves every add-on for localhost. */
  if (typeof efb_addon_can_install_efb === 'function'
      && efb_var.setting[val] != 1
      && !efb_addon_can_install_efb(val)) {
    efb_upgrade_prompt_efb({ feature: 'addon:' + val, fallback: efb_addon_required_package_efb(val) === 3 ? 'free_plus' : 'pro', origin: 'addons' });
    return;
  }
  if(check_ar_pr(val)==true){
    addons_btn_state_efb(val);
    actionSendAddons_efb(val);
  }else{

    alert_message_efb(efb_var.text.error, efb_var.text.mPAdateW,45,'warning');

  }
 }else{

  alert_message_efb(efb_var.text.error, efb_var.text.upDMsg,30,'warning');
 }
}

funBTNAddOnsUnEFB=(val)=>{
  if (document.querySelector('.addons[aria-busy="true"]')) return; // QA r14 A4: not while an add-on is being installed
  emsFormBuilder_delete(val,'addon','');
}

fun_confirm_remove_addon_emsFormBuilder=(val)=>{
   actionSendAddonsUn_efb(val);
 }

function emsFormBuilder_delete(id, type,value) {
  get_val=(f,val)=>{
    let r ='null' ;
    val.forEach(element => {
      if(element.hasOwnProperty('checked') && element.checked==true){
        r!='null' ? r+='>'+efb_esc_efb(element.track)+'</br>' : r='>'+efb_esc_efb(element.track)+'</br>';
      }
    });
   return r;
  }
  let val =id;

  switch (type) {
    case "addon":
      const addonItem = fun_get_addons_efb_admin().find(a => a.name === id);
      if (addonItem) val = efb_resolve_addon_display_efb(addonItem).title || id;
      // G4-11: the add-on's name, not its code, when the page has no card for it.
      if (val === id && efb_var.addon_catalog && efb_var.addon_catalog[id] && efb_var.addon_catalog[id].name) val = efbSbEscEfb(efb_var.addon_catalog[id].name);
      break;
    case "form":
      val=value;
      break;
    case "message":
      val=value;
      if (typeof value == "object") {
        val = get_val('message',value);
        type = 'messagelist';
        for(let i in value){
          if(value[i].hasOwnProperty('checked') && value[i].checked==true && value[i].hasOwnProperty('content')){
            value[i].content='';
          }
        }
      }
      break;
    case 'condlogic':
      val =id;
      break;
    case 'dataset_autofilled':
      val =value;
      type = 'datas';
    break
  }
  const f = (efb_var.text[type] || '').replaceAll('%s1','').replace(/%\d+\$s/g, '').trim();
  if (type != 'messagelist') val = efb_esc_efb(val);
  const m = f ? `${f} &rsaquo; ${val}` : val;
  let body = efb_build_confirm_body('danger', 'bi-trash', efb_var.text.delete, efb_var.text.areYouSureYouWantDeleteItem, m);
  // G4-11: what removing the add-on does with its data, in the add-on's words (catalog data_note).
  const dataNote = type == 'addon' && efb_var.addon_catalog && efb_var.addon_catalog[id] ? efb_var.addon_catalog[id].data_note : '';
  if (dataNote) body += `<p class="efb efb-confirm-note mt-3 mb-0 p-2 rounded-2 fs-7" dir="auto" style="text-align:start;background:#f0f6fc;border-inline-start:3px solid #2271b1;color:#1d2327"><i class="efb bi-info-circle mx-1" aria-hidden="true"></i>${efbSbEscEfb(dataNote)}</p>`;
  const painted = show_modal_efb(body, efb_var.text.delete, 'efb bi-trash mx-2', 'deleteBox', {
    onShown: () => {
      const confirmBtn = document.getElementById('modalConfirmBtnEfb');
      if (!confirmBtn) return;
      confirmBtn.addEventListener("click", (e) => {
        if(type=='form'){
          fun_confirm_remove_emsFormBuilder(Number(id))
        }else if(type=='message'){
          fun_confirm_remove_message_emsFormBuilder(Number(id))
        }else if (type =='addon'){
          addons_btn_state_efb(id);
          fun_confirm_remove_addon_emsFormBuilder(id);
        }else if (type =="condlogic"){

          fun_remove_condition_efb(id , value);
        }else if(type=="messagelist"){

          fun_confirm_remove_all_message_emsFormBuilder(value)
          return;
        }else if(type=="datas"){
          if (typeof fun_confirm_remove_dataset_autofilled_emsFormBuilder === 'function') {
            fun_confirm_remove_dataset_autofilled_emsFormBuilder(id, value);
          } else {
          }
        }
        activeEl_efb = 0;
        state_modal_show_efb(0)
        if (type === 'condlogic') {
          setTimeout(() => { alert_message_efb(efb_var.text.delDone || 'Deleted.', '', 4, 'success') }, 300);
        }
      })
    }
  });
  if (painted) state_modal_show_efb(1);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
function emsFormBuilder_duplicate(id, type,value) {
  const local_id = sessionStorage.getItem('efb_duplicate_id') || '';
  const local_type = sessionStorage.getItem('efb_duplicate_type') || '';

  if (local_id === id && local_type === type && type !='form') {
    return;
  }
  sessionStorage.removeItem('efb_duplicate_id');
  sessionStorage.removeItem('efb_duplicate_type');

  sessionStorage.setItem('efb_duplicate_id', id);
  sessionStorage.setItem('efb_duplicate_type', type);
  let val =id;

  switch (type) {
    case "input":
      val = value;
      break;
    case "form":
      val= value;
      break;
    case "message":
      val= value;
      break;
    case 'condlogic':
      val = id;
      break;
    case 'dataset_autofilled':
      val = value;
  }
  const msg = efb_var.text.ausdup_.replaceAll('%s', () => efb_esc_efb(val));
  const body = efb_build_confirm_body('info', 'bi-clipboard-plus', efb_var.text.duplicate, msg, '');
  const painted = show_modal_efb(body, efb_var.text.duplicate, 'efb bi-clipboard-plus mx-2', 'duplicateBox', {
    onShown: () => {
      const confirmBtn = document.getElementById('modalConfirmBtnEfb');
      if (!confirmBtn) return;
      confirmBtn.addEventListener("click", (e) => {
        fun_confirm_dup_emsFormBuilder(id,type)
        activeEl_efb = 0;
        state_modal_show_efb(0)
      })
    }
  });
  if (painted) state_modal_show_efb(1);

  window.scrollTo({ top: 0, behavior: 'smooth' });
}

fun_remove_condition_efb = (no , step_id)=>{

  document.getElementById(no+"-logics-gs").remove();
 const  step_no = valj_efb[0].conditions.findIndex(x=>x.id_ == step_id);
 if(step_no!=-1){
  const no_no = valj_efb[0].conditions[step_no].condition.findIndex(x=>x.no ==no );

   if (no_no!=-1){
    if(valj_efb[0].conditions[step_no].condition.length==1){
      valj_efb[0].conditions[step_no].condition[no_no].one ="";
      valj_efb[0].conditions[step_no].condition[no_no].two ="";
    }else{
      valj_efb[0].conditions[step_no].condition.splice(no_no ,1)}
    }

 }
}

addons_btn_state_efb=(id)=>{
    const button = document.getElementById(id);
    if (!button) return;

    if (!button.dataset.efbAddonButtonHtml) {
      button.dataset.efbAddonButtonHtml = button.innerHTML;
    }
    /* QA r14 A4: busy, not just an hourglass: aria-busy on the button, every add-on button (Remove next to Update too)
       aria-disabled, and a screen reader hears "Please Wait". */
    for (const el of document.querySelectorAll(".addons, .efb-addon-remove-also")) {
      el.classList.add('disabled');
      el.setAttribute('aria-disabled', 'true');
    }
    button.setAttribute('aria-busy', 'true');
    const wait = (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.pleaseWaiting) || 'Please Wait';
    button.innerHTML = `<i class="efb bi-hourglass-split mx-1" aria-hidden="true"></i><span class="efb visually-hidden">${wait}</span>`
}

addons_btn_reset_efb=(id)=>{
    for (const el of document.querySelectorAll(".addons, .efb-addon-remove-also")) {
      el.classList.remove('disabled');
      el.removeAttribute('aria-disabled');
    }
    const button = document.getElementById(id);
    if (button) button.removeAttribute('aria-busy');
    if (button && button.dataset.efbAddonButtonHtml) {
      button.innerHTML = button.dataset.efbAddonButtonHtml;
      delete button.dataset.efbAddonButtonHtml;
    }
}

funRefreshPricesEfb=()=>{
  for (const l of document.querySelectorAll(".efb-crrncy")) {
    const id = l.id.replace("-price", "");
    v = valj_efb.find(x => x.id_ == id);
    l.innerHTML = Number(v.price ).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: valj_efb[0].currency })
   }
}
state_modal_show_efb=(i)=>{
  const el = document.getElementById('settingModalEfb');
  const dialogEl = document.getElementById('settingModalEfb_');
   show =()=>{
   let backdrop = document.querySelector('.efb-modal-backdrop');
   if (!backdrop) {
     backdrop = document.createElement('div');
     backdrop.className = 'efb-modal-backdrop';
     document.body.appendChild(backdrop);
   }
   void backdrop.offsetWidth;
   backdrop.classList.add('show');
   backdrop.onclick = () => state_modal_show_efb(0);

   document.body.classList.add("modal-open")
   el.style.cssText='display: block; padding-right: 0.400024px;';
   void el.offsetWidth;
   el.classList.add('show');
   el.removeAttribute("aria-hidden");
   el.setAttribute("aria-modal","true");

  }
   remove =()=>{
   const backdrop = document.querySelector('.efb-modal-backdrop');
   if (backdrop) {
     backdrop.classList.remove('show');
     /* The shell can be re-opened inside these 250ms - a dialog that was
        waiting its turn arrives the moment the screen frees up, and it
        reuses this very backdrop element. Tearing it down then would leave
        the new dialog floating over a live page. */
     setTimeout(() => {
       if (el.classList.contains('show')) return;
       if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop);
     }, 250);
   }

   document.body.classList.remove("modal-open");
   el.classList.remove('show');
   setTimeout(() => { if (!el.classList.contains('show')) el.style.cssText=''; }, 250);
   el.setAttribute("aria-hidden","true");
   el.removeAttribute("aria-modal");

   if (dialogEl && dialogEl.classList.contains('efb-confirm-dialog')) {
     dialogEl.classList.remove('efb-confirm-dialog');
   }

   if(last_show_modal_efb =='duplicateBox'){
      sessionStorage.removeItem('efb_duplicate_id');
      sessionStorage.removeItem('efb_duplicate_type');
   }
   jQuery('#regTitle').empty().append(loadingShow_efb());
    if (jQuery('#settingModalEfb_').hasClass('save-efb')) {
      jQuery('#settingModalEfb_').removeClass('save-efb')

    }
    if (jQuery('#settingModalEfb_').hasClass('pre-efb')) {
      jQuery('#dropZoneEFB').empty().append(editFormEfb());
      jQuery('#settingModalEfb_').removeClass('pre-efb');

    } else if (jQuery('#settingModalEfb_').hasClass('pre-form-efb')) {
      jQuery('#settingModalEfb_').removeClass('pre-form-efb');
    }
    /* querySelectorAll, not an id lookup: an id lookup returns the first
       match only, so a dialog that had somehow ended up with two footers
       would leave one of them behind for the next dialog to wear. */
    document.querySelectorAll('#modal-footer-efb, #save-result-foot-efb').forEach((foot) => foot.remove());
    /* The email question closed without an answer (backdrop, x): the click
       that raised it is forgotten. efb_builder_email_check_open() keeps it
       across its own close. */
    if (window._efb_modal_flow_efb === 'email-question' && typeof efb_builder_email_forget_origin === 'function') efb_builder_email_forget_origin();
    /* The shell no longer belongs to any flow; the next dialog to ask for
       it gets it, and anything parked behind this one can now be shown. */
    window._efb_modal_flow_efb = '';
    jQuery('#settingModalEfb_').removeClass('efb-save-narrow');
    /* The Colors & Fonts dialog widens the shell to 1100px and reshapes its
       header and body; left on, the next dialog to borrow the shell would
       wear a two-pane layout it has no markup for. */
    jQuery('#settingModalEfb_').removeClass('efb-clr-dialog');
    if (typeof efb_dlg_set_tone_efb === 'function') efb_dlg_set_tone_efb('');

    var val = efbLoadingCard('',4);
    if (jQuery(`#settingModalEfb-body`)) jQuery(`#settingModalEfb-body`).html(val)

  }
   i==1 ? show() : remove();
   efb_modal_focus_efb(el, i == 1);
}
/* QA1-003: the shared dialog takes the focus when it opens (its first control, else its title), keeps Tab inside, closes
   on Esc and gives the focus back to what had it. */
function efb_modal_focus_efb(el, open) {
  if (!el) return;
  const W = window;
  if (!open) { const o = W._efbModalOpener; W._efbModalOpener = null; if (o && o.isConnected && typeof o.focus === 'function') setTimeout(() => { if (!el.classList.contains('show')) o.focus(); }, 0); return; }
  if (!el.contains(document.activeElement) && document.activeElement !== document.body) W._efbModalOpener = document.activeElement;
  const items = () => Array.from(el.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select,textarea,[tabindex]:not([tabindex="-1"])')).filter((x) => x.offsetWidth || x.offsetHeight || x.getClientRects().length);
  setTimeout(() => {
    if (!el.classList.contains('show') || el.contains(document.activeElement)) return;
    const body = items().filter((x) => !x.closest('.modal-header'));
    const t = body[0] || items()[0] || document.getElementById('settingModalEfb-title');
    if (t) { if (!t.hasAttribute('tabindex') && !/^(A|BUTTON|INPUT|SELECT|TEXTAREA)$/.test(t.tagName)) t.setAttribute('tabindex', '-1'); t.focus(); }
  }, 60);
  if (el._efbKeys) return;
  el._efbKeys = true;
  el.addEventListener('keydown', (e) => {
    if (!el.classList.contains('show')) return;
    if (e.key === 'Escape' && !el.hasAttribute('data-efb-no-esc')) { e.preventDefault(); e.stopPropagation(); state_modal_show_efb(0); return; }
    if (e.key !== 'Tab') return;
    const f = items();
    if (!f.length) return;
    const i = f.indexOf(document.activeElement);
    if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); } else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
  });
}

function add_r_matrix_edit_pro_efb(parent, tag, len) {
  const p = calPLenEfb(len)
  len = len < 50 ? 200 : (len + Math.log(len)) * p
  const id_ob = Math.random().toString(36).substr(2, 9);

  r_matrix_push_efb(parent, efb_var.text.newOption, id_ob, id_ob, tag);
  setTimeout(() => {
    add_new_option_efb(parent, id_ob, efb_var.text.newOption, id_ob, tag);
  }, len);

}

let r_matrix_push_efb = (parent, value, rndm, op) => {

  valj_efb.push({ id_: rndm, dataId: `${rndm}-id`, parent: parent, type: `r_matrix`, value: value, id_op: op, step: step_el_efb, amount: amount_el_efb });
}

fun_create_content_nloading_efb = () => {
  let txt = efb_var.text.alns.replaceAll('%1$s', `<b>${efb_var.text.easyFormBuilder}</b>`).replaceAll('%2$s', `<a href="https://whitestudio.team/contact-us" target="_blank">`).replaceAll('%3$s', `</a>`);
  return txt;
}

document.addEventListener('DOMContentLoaded', function() {
  const els = document.getElementById('wpbody-content');
  if(!document.getElementById('alert_efb')){
    const currentUrl = window.location.href;
    const txt = fun_create_content_nloading_efb();
    els.innerHTML='<div class="efb m-5">'+alarm_emsFormBuilder(txt) +'</div>';

    report_problem_efb('AdminPagesNotLoaded' ,currentUrl);
    return;
  }
  for (let i = 0; i < els.children.length; i++) {
    if(els.children[i].id=='body_emsFormBuilder' ||els.children[i].id=='sideMenuFEfb'  || els.children[i].id=='tab_container_efb') break;
    if (els.children[i].tagName != 'SCRIPT' && els.children[i].tagName != 'STYLE' && ( els.children[i].id.toLowerCase().indexOf('efb') == -1 && els.children[i].id.indexOf('_emsFormBuilder') == -1)) {
      document.getElementById('wpbody-content').children[i].remove()
    }
  }

  if(document.getElementById('track_code_emsFormBuilder')){
    document.getElementById('track_code_emsFormBuilder').addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
          event.preventDefault();
          fun_find_track_emsFormBuilder();
          return false;
        }});
  }

}, false);

/**
 * Show or hide one of the two style pickers.
 *
 * Both pickers are always printed, so the toggle beside them only flips a
 * class - rebuilding the settings panel here would throw away whatever else
 * the author had half-typed into it.
 */
function efbTogglePickerEfb(target, visible) {
  const box = document.getElementById(`efb-picker-${target}`);
  if (!box) return false;
  box.classList.toggle('d-none', !visible);
  return true;
}

/**
 * Record the chosen steps or progress style.
 *
 * Stored on valj_efb[0] beside show_icon and show_pro_bar, which is where both
 * the preview and the front-end renderer read it from; an unknown value falls
 * back to the original look, so a form saved by an older version - or by a
 * hand-edited structure - keeps rendering.
 */
function efbPickStepStyleEfb(el) {
  if (!el || !valj_efb.length) return false;
  const target = el.dataset.target;
  const style = el.dataset.style;
  if (target !== 'steps_style' && target !== 'progress_style') return false;

  const resolved = target === 'steps_style'
    ? efbStepsStyleNameEfb({ steps_style: style })
    : efbProgressStyleNameEfb({ progress_style: style });
  valj_efb[0][target] = resolved;

  const box = el.closest('.efb-sp-picker');
  if (box) {
    box.querySelectorAll('.efb-sp-picker__opt').forEach((opt) => {
      const on = opt.dataset.style === resolved;
      opt.classList.toggle('active', on);
      opt.setAttribute('aria-pressed', on);
    });
  }
  return true;
}

function fun_switch_form_efb(el){
  if (['mobileHideLabelEl', 'mobileHideDescriptionEl', 'globalMobileHideLabelEl'].includes(el.id) && !efbRequireMobileProEfb()) return false;
  r= el.id=="hiddenEl" ||  el.id=="disabledEl" ? efb_check_el_pro(el) :true;

  if(r==true) change_el_edit_Efb(el) ;

}

window.addEventListener("popstate",e=>{

  const getUrlparams = new URLSearchParams(location.search);
  let v =g_page =getUrlparams.get('page') ? sanitize_text_efb(getUrlparams.get('page')) :"";
  if (v==null) return  valNotFound_efb();

  switch(e.state){
    case 'templates':
      if(typeof add_dasboard_emsFormBuilder === 'function') add_dasboard_emsFormBuilder();
    break;
    case 'create':
      if(typeof add_dasboard_emsFormBuilder === 'function' ){ add_dasboard_emsFormBuilder();}
    break;
    case 'sms':
      if(typeof add_sms_emsFormBuilder === 'function' ){add_sms_emsFormBuilder();}
    break;
    case 'panel':
      if(typeof fun_emsFormBuilder_render_view === 'function'){
         fun_emsFormBuilder_render_view(25);
         document.getElementById('sideBoxEfb').classList.remove('show');
         fun_hande_active_page_emsFormBuilder(1);
        }

    break;
    case 'setting':
    case 'setting-tab':
      /* 'setting-tab' entries only differ by ?tab=, so the restore repaints the
         tab bar and re-renders the settings screen only when it is gone. */
      if(typeof efb_restore_setting_tab_efb === 'function'){
        efb_restore_setting_tab_efb();
      }else if(typeof fun_show_setting__emsFormBuilder === 'function'){
        fun_show_setting__emsFormBuilder();
        fun_backButton_efb(0);
        fun_hande_active_page_emsFormBuilder(2);
      }
      break;
    case 'help':
    if(typeof fun_show_help__emsFormBuilder === 'function'){
      fun_show_help__emsFormBuilder();
      fun_hande_active_page_emsFormBuilder(4);
    }
      break;
    case 'search':
      if(typeof search_trackingcode_fun_efb === 'function'){
        v = localStorage.getItem("search_efb") ? sanitize_text_efb(localStorage.getItem("search_efb")) : null;
        if(v==null){

        }
        search_trackingcode_fun_efb(v)
      }
      break;
    case 'show-message':
      if(typeof fun_get_messages_by_id === 'function'){
      v = getUrlparams.get('id') ? sanitize_text_efb(getUrlparams.get('id')) :null;
      g_page = sanitize_text_efb(getUrlparams.get('form_type'));

      efb_var.msg_id =v;
      form_type_emsFormBuilder = g_page;
      fun_get_messages_by_id(Number(v));
      fun_hande_active_page_emsFormBuilder(1);
      }
    break;
    case "edit-form":
      if(typeof fun_get_form_by_id === 'function'){
      v = getUrlparams.get('id') ? sanitize_text_efb(getUrlparams.get('id')) :null;

      fun_get_form_by_id(Number(v));
      fun_backButton_efb();
      fun_hande_active_page_emsFormBuilder(1);
      }
    break;
    case "edit-dataset":
      if(typeof emsFormBuilder_edit_dataset_efb === 'function'){
      v = getUrlparams.get('id') ? sanitize_text_efb(getUrlparams.get('id')) :null;
        if (v==null)
        emsFormBuilder_edit_dataset_efb(Number(v));
      }
    break;
  }
})

function efb_check_el_pro(el){
  f_b=()=>{
    el.classList.contains('active') ? el.classList.remove('active') :  el.classList.add('active');
  }
  if(efb_var.pro==false || efb_var.pro=="false" || efb_var.pro=="") {
    // F18: the dialog names the switch; once Free Plus is on, the switch is pressed for the user.
    const settingKeys = { scaptcha_emsFormBuilder: 'setting:response_captcha', showUpfile_emsFormBuilder: 'setting:response_upload', activeDlBtn_emsFormBuilder: 'setting:response_download', adminSN_emsFormBuilder: 'setting:response_admin_login' };
    if(el.type=="button" && el.classList.contains('setting')==false){
      f_b();
      efb_upgrade_prompt_efb({ feature: 'setting:hidden_disabled', fallback: 'free_plus', origin: 'field_settings', resume: { kind: 'toggle', id: el.id }, opener: el });
    }else if(el.type=="button" && el.classList.contains('setting')==true){
      f_b();
      efb_upgrade_prompt_efb({ feature: settingKeys[el.id] || 'generic', required: settingKeys[el.id] ? undefined : 'free_plus', fallback: 'free_plus', origin: 'panel_settings', resume: { kind: 'toggle', id: el.id }, opener: el });
    }
    return false ;
  }

  if(el.id=="scaptcha_emsFormBuilder"){
    /* The site key is needed to switch this ON. Checked once the click has
       toggled the button, so switching it OFF always works - before, a key
       field emptied first left the option stuck on, and the confirmation-code
       page then drew a reCAPTCHA that could never be solved. */
    setTimeout(function () {
      if (el.classList.contains('active') && document.getElementById('sitekey_emsFormBuilder').value.length <5) {
        el.classList.remove('active');
        alert_message_efb(efb_var.text.reCAPTCHA, efb_var.text.reCAPTCHASetError, 20, "danger");
      }
    }, 0);
  }
  return true;
}

function efbHasMobileProAccessEfb() {
  const package_type = setting_emsFormBuilder.package_type != undefined ? Number(setting_emsFormBuilder.package_type) : 0;
  return (efb_var.pro === true || efb_var.pro === 1 || efb_var.pro === '1') && package_type==1;
}

function efbRequireMobileProEfb(event) {
  if (efbHasMobileProAccessEfb()) return true;
  if (event) {
    event.preventDefault();
    event.stopPropagation();
  }
  efb_upgrade_prompt_efb({ feature: 'setting:mobile_layout', fallback: 'pro', origin: 'field_settings' });
  return false;
}

function efbToggleMobileVisibilityEfb(el, key) {
  if (!efbRequireMobileProEfb()) return false;
  const isGlobal = key === 'global_mobile_hflabel';
  const index = isGlobal ? 0 : valj_efb.findIndex(item => item.dataId == el.dataset.id);
  if (index === -1 || !valj_efb[index]) return false;

  const enabled = !el.classList.contains('active');
  el.classList.toggle('active', enabled);
  el.setAttribute('aria-pressed', enabled ? 'true' : 'false');
  valj_efb[index][key] = enabled ? 1 : 0;

  if (isGlobal) efbProjectCurrentViewEfb();
  else efbApplyFieldViewEfb(valj_efb[index], typeof currentViewEfb === 'undefined' ? 'desktop' : currentViewEfb);
  return false;
}

function colors_template_picker_efb(el){

  const t = `colorDEfb-${el.dataset.color.slice(1)}`
  const c = el.dataset.color;
  let type = "text"
  let r =""
  Object.assign(valj_efb[0],{customize_color:1});
  switch(el.dataset.id){
    case 'label':
      type = "text"
       r=  efb_add_costum_color(t, c ,"" , type)
       pub_el_text_color_efb = r;
       pub_label_text_color_efb  = r;
    break;
    case 'description':
      type = "text"
      pub_message_text_color_efb=  efb_add_costum_color(t, c ,"" , type)
      break;
    case 'icon':
      type = "text"
      r=  efb_add_costum_color(t, c ,"" , type)
      pub_icon_color_efb = r;
      break;
    case 'btntc':
      type = "text";
      r=  efb_add_costum_color(t, c ,"" , type)
      pub_txt_button_color_efb=r;
      break;
    case 'button':
    case 'buttonColor':
      type = "btn"
      pub_bg_button_color_efb=  efb_add_costum_color(t, c ,"" , type)
        break;
      }

      for(let i in valj_efb){

        const row = valj_efb[i];
        let type = valj_efb[i].hasOwnProperty('type') ? valj_efb[i].type :"";
        for(const [k , v] of Object.entries(row)){

          switch(k){
            case 'el_text_color':
            case 'label_text_color':
              if(type =="form" || type=="yesNo" || type=="payment"){
                valj_efb[i][k]=pub_txt_button_color_efb;
              }else{
                valj_efb[i][k]=pub_el_text_color_efb
              }

            break;

            case 'message_text_color':
             valj_efb[i][k]=pub_message_text_color_efb;
              break;
            case 'icon_color':
              valj_efb[i][k]=pub_icon_color_efb;
              break;
            case 'btntc':

              pub_txt_button_color_efb;
              break;
            case 'button_color':

              valj_efb[i][k]=pub_bg_button_color_efb
                break;
          }
        }

        editFormEfb();

      }

}
function open_setting_colors_efb(alert){

  jQuery(alert).alert('close')
  if(document.getElementById('sideBoxEfb').classList.contains('show')){
    sideMenuEfb(0);
    return};

  state_view_efb=1;
    document.getElementById('sideMenuConEfb').innerHTML=efbLoadingCard('',5);
    sideMenuEfb(1)
  document.getElementById('sideMenuConEfb').innerHTML=body;
}

msg_colors_from_template = ()=>{
  get_colors =()=>{
    let r =`<!--colors-->`
    for(let i of efb_var.colors){
      r +=`<div class="efb coloritem col-1 m-1" data-color="${i}" style="background:${i};width: 30px;height: 30px;border-radius: 20%;cursor: pointer;" onclick="colors_template_picker_efb(this)"></div>`;
    }
    return `<div class="efb row col">${r}</div>`;
  }

  let colorsDiv
  if(efb_var.hasOwnProperty('colors')){
    c= get_colors();
    div = `<div class="efb text-dark"> ${efb_var.text.wylpfucat} </div><a class="btn btn-darkb text-white efb w-100 mt-1" onclick="open_setting_colors_efb(this)">${efb_var.text.yes}</a>`
    alert_message_efb("",div ,35, 'info');
  }

}
add_new_logic_efb = (newId , step_id) =>{
  newId = Math.random().toString(36).substr(2, 9);
  const row = valj_efb[0].conditions.findIndex(x=>x.id_ == step_id);
  if (row==-1) return;
  valj_efb[0].conditions[row].condition.push({no:newId, term: 'is',one:"",two:""});

      const ones = selectSmartforOptionsEls(newId ,step_id);
      const twos = optionSmartforOptionsEls(newId,step_id , 0);
      const si = `<p class="efb mx-2 px-0  col-form-label fs-6 text-center">${efb_var.text.ise}</p>`
      const del_btn =`
      <button type="button" class="efb zindex-100  btn btn-delete btn-sm m-1" onclick="emsFormBuilder_delete('${newId}','condlogic' ,'${step_id}')" data-bs-toggle="tooltip" data-bs-placement="bottom" title="${efb_var.text.delete}"><i class="efb  bi-trash"></i></button>
      `
  document.getElementById("list-logics").innerHTML += `
  <div class="efb mx-0 col-sm-12 row opt" id="${newId}-logics-gs">
    <div class="efb mx-0 px-0 col-md-4">  ${ones}</div>
    <div class="efb mx-0 px-0 col-md-2">  ${si}</div>
    <div class="efb mx-0 px-0 col-md-4">  ${twos}</div>
    <div class="efb mx-0 px-0 col-md-2">  ${del_btn}</div>
  </div>`

  for (let el of document.querySelectorAll(`.elEdit`)) {

    el.addEventListener("change", (e) => { change_el_edit_Efb(el);

     })

     if(el.id =="selectSmartforOptionsEls"){
       const row = valj_efb[0].conditions.findIndex(x=>x.id_==el.dataset.fid);
       const no =  valj_efb[0].conditions[row].condition.findIndex(x=>x.no == el.dataset.no)
       const id =  valj_efb[0].conditions[row].condition[no].one;

      if(id!=""){
        let v= valj_efb.findIndex(x=>x.id_==id);

        if(v!=-1){
           v =sanitize_text_efb(valj_efb[v].name)
           const op = document.getElementById("opsso-"+id)
           op.seleced="selected"

           el.value = op.value;
          }
      }
      el.value
    }else if (el.id =="optiontSmartforOptionsEls"){

      const row = valj_efb[0].conditions.findIndex(x=>x.id_==el.dataset.fid);
      const no=  valj_efb[0].conditions[row].condition.findIndex(x=>x.no == el.dataset.no)
      const id =  valj_efb[0].conditions[row].condition[no].two;

      if(id!=""){
        let v= valj_efb.findIndex(x=>x.id_==id);

        if(v!=-1){
          v= sanitize_text_efb(valj_efb[v].value);
          const op = document.getElementById("ocsso-"+id)
          op.seleced="selected"

          el.value = op.value;

        }
      }
    }
  }
}

function  fun_confirm_dup_emsFormBuilder(id,type) {
  // F15: one undo entry, "Duplicate <field>" (the canvas is redrawn later; the history waits for it).
  if (type == "input" && typeof efbHistHintEfb === 'function') efbHistHintEfb(String(efb_var.text.hDupField || 'Duplicate %s').replace('%s', (valj_efb.find(x => x && x.id_ == id) || {}).name || ''), 'dup|' + Math.random());

  if(type=="form"){
    fun_dup_request_server_efb(parseInt(id),type);

  }else if(type=="input" && typeof efbRptDuplicate === 'function' && valj_efb.some(x => x && x.id_ == id && x.type == 'repeater')){
    // F09: a group is copied with its fields and their options (new ids, group remapped).
    efbRptDuplicate(id);
    sessionStorage.setItem('valj_efb' , JSON.stringify(valj_efb));
    setTimeout(() => { editFormEfb() }, 200);
  }else if(type=="input"){

    document.getElementById('dupElEFb-'+id).innerHTML=svg_loading_efb('text-light')
    let new_id = Math.random().toString(36).substr(2, 9);
    let index = valj_efb.findIndex(x => x.id_ == id);
    let new_el = {...valj_efb[index]};
    const amount = Number(new_el.amount);
    new_el.name = new_el.name + ' - ' + efb_var.text.copy;
    // F17: the copy of a part is an ordinary field (two parts of one role in a group would be ambiguous).
    if (new_el.cmp_grp && typeof efbNaStripKeys === 'function') efbNaStripKeys(new_el);
    new_el.amount =amount + 1;
    new_el.id_ = new_id;
    new_el.dataId= new_id+'-id';

    // Whatever the type: a field with choices is copied with them (Terms and Ranking lost theirs, a required copy could never be filled).
    if(valj_efb.some(x => x && x.parent == id)){

      let index_ops = valj_efb.filter(x => x.parent == id);
      let new_el_ops = index_ops.map(x => ({...x}));
      let len_ops = new_el_ops.length;
      new_el.amount = amount + 1;

      for(let i in new_el_ops){
        const new_id_op = Math.random().toString(36).substr(2, 9);
        new_el_ops[i].parent = new_id;
        new_el_ops[i].id_ = new_id_op;
        new_el_ops[i].id_op = new_id_op;
        new_el_ops[i].amount = amount + 1;

        new_el_ops[i].dataId= new_id_op+'-id';
      }
      if(valj_efb.length<index+1){
        valj_efb.push(new_el);
        valj_efb.push(...new_el_ops);

      }else{
        valj_efb.splice(index+1, 0, new_el);
        valj_efb.push(...new_el_ops);
      }

    }else{
      valj_efb.splice(index+1, 0, new_el);
    }
    sort_obj_efb()
    sessionStorage.setItem('valj_efb' , JSON.stringify(valj_efb));
    const len =valj_efb.length;
    let p = calPLenEfb(len)
    const td = len < 50 ? 200 : (len + Math.log(len)) * p
    setTimeout(() => {
      editFormEfb()
    }, td)
  }else if (type=="dataset_autofilled"){
    if(typeof fun_dup_dataset_efb ==='function') {fun_dup_dataset_efb(id,type);}
  }

  localStorage.removeItem('efb_duplicate_id');
  localStorage.removeItem('efb_duplicate_type');
}

colors_from_template = ()=>{
  get_colors =()=>{
    let r =`<!--colors-->`
    for(let i of efb_var.colors){
      r +=`<div class="efb coloritem col-1 m-1" data-color="${i}" style="background:${i};width: 30px;height: 30px;border-radius: 20%;cursor: pointer;" onclick="colors_template_picker_efb(this)"></div>`;
    }
    return `<div class="efb row col">${r}</div>`;
  }

  let colorsDiv
  if(efb_var.hasOwnProperty('colors')){
    c= get_colors();
    div = `<div class="efb text-dark"> ${efb_var.text.wylpfucat} </div><a class="btn btn-darkb text-white efb w-100 mt-1" onclick="open_setting_colors_efb(this)">${efb_var.text.yes}</a>`
    alert_message_efb("",div ,35, 'info');
  }

}

function form_preview_efb(val) {
  if (!navigator.onLine) {
    alert_message_efb('',efb_var.text.offlineSend, 17, 'danger')
    return;
  }
  data = {};
  jQuery(function ($) {
      data = {
        action: "form_preview_efb",
        id: val,
        nonce: _efb_nonce_
      };

    $.post(ajaxurl, data, function (res) {
      if (res.data.success == true) {
         window.open(res.data.data, '_blank');
         sessionStorage.setItem('page_id_wp' , res.data.page_id);
      } else {
        alert_message_efb(efb_var.text.error, efb_var.text.errorMsg, 30, 'danger');
      }
    }).fail(function(xhr) {
      alert_message_efb(efb_var.text.error, `${efb_var.text.somethingWentWrongPleaseRefresh}, Code:${xhr.status || 'NET'}`, 30, 'danger');
    })
    return true;
  });

}

preview_form_new_efb = async ()=>{
      const form_id = sessionStorage.getItem('form_id') ??  form_ID_emsFormBuilder == 0 ?  null :`[EMS_Form_Builder id=${form_ID_emsFormBuilder}]`;
      if(form_id == null ){
        show_modal_efb(`<div class="efb-dlg__centered"><div class="efb-dlg__badge"><i class="bi bi-save" aria-hidden="true"></i></div><div class="efb-dlg__headline">${efb_var.text.warning}</div><div class="efb-dlg__text">${efb_var.text.prsm}</div></div>`, efb_var.text.warning, 'bi-save', 'saveBox');
        state_modal_show_efb(1)
        return;
      }else{
        check = await saveFormEfb(0);
        if(check==false){
          return;
        }
        form_preview_efb(form_id);
      }

}

function efbLatLonLocation(efbMapId, lat, long ,zoom) {
  const efbErrorMessageDiv = document.getElementById(`efb-error-message-${efbMapId}`);
  if(efbErrorMessageDiv) efbErrorMessageDiv.innerHTML = '';
  if (lat !== null && long !== null) {
    let efbLatlng = [lat, long];
    maps_efb[efbMapId].map.setView(efbLatlng, zoom);
  } else {
    efbErrorMessageDiv.classList.remove('d-none');
    efbErrorMessageDiv.textContent = 'Latitude and Longitude are required';
  }
}

let heartbeat_status_efb = false
let hold_time_last_beat_efb = Date.now();
let hold_time_last_update_form_beat_efb = Date.now();

/* The owner's unsaved work, kept in this browser. The slot (efb_auto_save*) holds the draft the restore prompt offers;
   drafts of other forms wait behind it (efb_auto_save_more), so work on one form never replaces or removes another's.
   A draft = {key, id, rows, time, work, base, tries}: key names the draft of this tab, work the new form it becomes (one
   form, also when the draft is restored in two tabs), base the stored state it was made on (base_hash), tries the saves
   that had no answer. */
var efb_draft_key_efb = '';  // the piece of work on the screen
var efb_draft_base_efb = ''; // its rows as they are stored: nothing to keep while they are the same
var efb_draft_work_efb = '';
var efb_draft_tries_efb = [];
var efb_draft_seen_efb = null; // the rows that need no keeping: as they stood before anybody touched them, then as kept last
function efb_draft_id_efb() { return Date.now().toString(36) + (Math.random().toString(36).slice(2, 10) + '00000000').slice(0, 8); }
function efb_draft_new_efb() {
  efb_draft_key_efb = efb_draft_work_efb = efb_draft_id_efb();
  efb_draft_base_efb = '';
  efb_draft_tries_efb = [];
  efb_draft_seen_efb = null;
}
function efb_drafts_efb() {
  const get = (k) => localStorage.getItem(k);
  let list = [];
  try { list = JSON.parse(get('efb_auto_save_more') || '[]'); } catch (e) { /* unreadable */ }
  list = (Array.isArray(list) ? list : []).filter((d) => d && typeof d.rows === 'string');
  const rows = get('efb_auto_save_valj_efb');
  if (Number(get('efb_auto_save')) === 1 && rows !== null) {
    let on = null;
    try { on = JSON.parse(get('efb_auto_save_on') || '{}'); } catch (e) { /* unreadable */ }
    list.unshift(Object.assign({}, on, { key: get('efb_auto_save_key') || '', id: Number(get('efb_auto_save_form_id')) || 0, rows: rows, time: Number(get('efb_auto_save_time')) || 0 }));
  }
  return list;
}
/* The first draft goes into the slot. A full browser storage: the oldest of the others make room for it. */
function efb_drafts_write_efb(list) {
  const first = list[0], more = list.slice(1, 10);
  for (;;) {
    try {
      if (more.length) localStorage.setItem('efb_auto_save_more', JSON.stringify(more)); else localStorage.removeItem('efb_auto_save_more');
      if (first) localStorage.setItem('efb_auto_save_valj_efb', first.rows); else localStorage.removeItem('efb_auto_save_valj_efb');
      const small = { efb_auto_save_key: first && first.key, efb_auto_save_form_id: first && String(first.id), efb_auto_save_time: first && first.time && String(first.time), efb_auto_save_on: first && JSON.stringify({ work: first.work, base: first.base, tries: first.tries }) };
      Object.keys(small).forEach((k) => { if (small[k]) localStorage.setItem(k, small[k]); else localStorage.removeItem(k); });
      localStorage.setItem('efb_auto_save', first ? 1 : 0);
      return true;
    } catch (e) { if (!more.length) return false; more.pop(); }
  }
}
/* The draft of a form that was stored just now (its rows). Another draft of the same form stays until the owner answers. */
function efb_draft_drop_efb(key, rows) {
  try { efb_drafts_write_efb(efb_drafts_efb().filter((d) => !(d.key && d.key === key) && d.rows !== rows)); } catch (e) { /* no storage */ }
}
/* true: the form on the screen is kept (or needs no draft). */
store_form_efb =()=>{
  if (typeof valj_efb === 'undefined' || !Array.isArray(valj_efb) || !valj_efb.length) return false;
  if (!efb_draft_key_efb) efb_draft_new_efb();
  try {
    const rows = JSON.stringify(valj_efb), list = efb_drafts_efb(), others = list.filter((d) => d.key !== efb_draft_key_efb);
    if (rows === efb_draft_base_efb && others.length === list.length) return true;
    return efb_drafts_write_efb([{ key: efb_draft_key_efb, id: Number(form_ID_emsFormBuilder) || 0, rows: rows, time: Date.now(), work: efb_draft_work_efb, base: window.efb_base_hash_efb || '', tries: efb_draft_tries_efb }].concat(others));
  } catch (e) { return false; }
}
/* Whatever the owner changes is kept within 3 s, and once more when the page is left or hidden. A form that was only
   looked at (or that the builder itself completes while it draws) makes no draft. false: this browser keeps nothing. */
function efb_draft_open_efb() { return typeof valj_efb !== 'undefined' && Array.isArray(valj_efb) && valj_efb.length > 2 && !!document.getElementById('dropZoneEFB'); }
function efb_draft_keep_efb() {
  if (efb_draft_seen_efb === null || !efb_draft_open_efb()) return true;
  const rows = JSON.stringify(valj_efb);
  if (rows === efb_draft_seen_efb) return true;
  if (rows === efb_draft_base_efb) efb_draft_drop_efb(efb_draft_key_efb, rows); // changed back to what is stored
  else if (!store_form_efb()) return false;
  efb_draft_seen_efb = rows;
  return true;
}
['pointerdown', 'keydown', 'dragstart'].forEach((ev) => document.addEventListener(ev, () => {
  if (efb_draft_seen_efb === null && document.getElementById('dropZoneEFB') && typeof valj_efb !== 'undefined') efb_draft_seen_efb = JSON.stringify(valj_efb);
}, true));
document.addEventListener('efb:form-changed', () => { if (efb_draft_seen_efb === null) efb_draft_seen_efb = ''; });
setInterval(efb_draft_keep_efb, 3000);
document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') efb_draft_keep_efb(); });
window.addEventListener('pagehide', efb_draft_keep_efb);
window.addEventListener('beforeunload', (e) => { if (!efb_draft_keep_efb()) { e.preventDefault(); e.returnValue = ''; } }); // no storage: the browser asks

var efb_auto_save_cleared_at_efb = 0;
clear_auto_save_efb =()=>{
  efb_auto_save_cleared_at_efb = Date.now();
  efb_draft_drop_efb(efb_draft_key_efb, efb_draft_base_efb);
}
async function heartbeat_Emsfb() {

call_beat = async () => {
  return new Promise((resolve) => {
    jQuery(function ($) {
      const data = {
        action: "heartbeat_Emsfb",
        nonce: _efb_nonce_,
      };

      $.post(ajaxurl, data, function (res) {
        if (res.success === true && res.data && res.data.newNonce) {
          hold_time_last_beat_efb = Date.now();
          _efb_nonce_ = res.data.newNonce;
          if (typeof _efb_core_nonce_ !== 'undefined') _efb_core_nonce_ = res.data.newNonce;
          heartbeat_efb_active = false;
          resolve(1);
        } else {
          heartbeat_efb_active = false;
          hold_time_last_beat_efb = Date.now();
          resolve(-1);
        }
      }).fail(function (jqXHR, textStatus, errorThrown) {
        heartbeat_efb_active = false;
        let text = efb_var.text.srvnrsp;
        if (( state_page_efb == 'create' || state_page_efb == 'edit') ){
          if (store_form_efb()) text = efb_var.text.srvnsave;
        }
        alert_message_efb(
          '<span class="efb text-white"><i class="efb bi-wifi-off mx-1"></i>' + efb_var.text.error + '</span>',
          text,
          500,
          "danger"
        );
        resolve(0);
      });
    });
  });
};
  if (heartbeat_efb_active) return;
  heartbeat_efb_active = true;

  data = {};
  const len = typeof valj_efb !== "undefined" ? valj_efb.length :0;

   if(( state_page_efb == 'create' || state_page_efb == 'edit') && len>4){
      const currentTime = Date.now();
      const timeDiff = currentTime - hold_time_last_beat_efb;
      if (timeDiff > 3 * 60 * 1000) {
        const r= await call_beat();
        hold_time_last_update_form_beat_efb = Date.now();
        if(r!=1){
          heartbeat_efb_active = false;
          return;
        }else{
            store_form_efb();
            heartbeat_efb_active = false;
            return;
        }

    }
   }
    call_beat();
}

function report_problem_efb(state ,value){
  data = {};
  jQuery(function ($) {
    data = {
      action: "report_problem_Emsfb",
      nonce: _efb_nonce_,
      state: state,
      value: value
    };
    $.post(ajaxurl, data, function (res) {
      if (res.success == true) {

      } else {
      }
    })

  });
}

/* UX-01: the notice center (Emsfb\Notices prints it above the screen: the most important notice, then a "Notices" button
   with the others). Where the screen has the EFB header (the panel's navbar) the button becomes a bell there, its list
   right under the header; when the form builder opens in the panel, the notice above it joins the list (no notice above
   the canvas; the Create screen already prints none). */
function efbNoticeCenterEfb() {
  const c = document.getElementById('efbNoticeCenter');
  if (!c || c.getAttribute('data-efb-nm-ready') === '1') return;
  c.setAttribute('data-efb-nm-ready', '1');
  const list = document.getElementById('efbNmList');
  const bar = c.querySelector('.efb-nm-bar');
  // After the header's collapsible part: at its end on a desktop, beside the menu button on a phone (always visible).
  const head = document.querySelector('#navbar > .container');
  const btn = bar ? bar.querySelector('.efb-nm-toggle') : null;
  if (head && btn && list) {
    const bell = document.createElement('div');
    bell.className = 'efb nav-icon efb-nm-bell mx-2';
    bell.hidden = bar.hidden;
    bell.appendChild(btn);
    head.appendChild(bell);
    bar.remove();
    const navbar = document.getElementById('navbar');
    navbar.parentNode.insertBefore(list, navbar.nextSibling);
  }
  const intoList = () => {
    const top = c.querySelector('.efb-nm-top');
    if (!top || !list || !document.getElementById('pCreatorEfb')) return false;
    list.prepend(...Array.from(top.childNodes));
    top.remove();
    if (typeof window.efbNoticeCountEfb === 'function') window.efbNoticeCountEfb();
    return true;
  };
  if (!intoList() && c.querySelector('.efb-nm-top') && window.MutationObserver) {
    const root = document.getElementById('wpbody-content') || document.body;
    const mo = new MutationObserver(() => { if (intoList()) mo.disconnect(); });
    mo.observe(root, { childList: true, subtree: true });
  }
}
efbNoticeCenterEfb();
document.addEventListener('DOMContentLoaded', efbNoticeCenterEfb);

/* A11Y-01: the names the runtime bridge (efbA11yRepairEfb) added are in the markup now (B7). */
/* B5 hand-off (PUB-01 in the builder): the buttons' label colour (row 0's el_text_color) against the button colour
   (button_color). Under 4.5:1 the Buttons panel says so under its colour controls (role status), with the colour the
   visitors see instead (the page draws the label white or near-black). One formula: efb_btn_text_class_efb(btn, text,
   true) in new-efb.js, the twin of Formbuilder::button_text_class_efb(); efbBuilderApi refuses the same pair
   (low_contrast). */
function efbBtnContrastEfb(row) {
  if (!row || typeof efb_btn_text_class_efb !== 'function') return null;
  const r = efb_btn_text_class_efb(row.button_color, row.el_text_color, true);
  return r && typeof r === 'object' ? r : null;
}
function efbBtnContrastNoteEfb() {
  const panel = document.getElementById('sideMenuConEfb');
  const btn = panel ? panel.querySelector('#btnColorEl[data-id^="button_group"]') : null;
  if (!btn || typeof valj_efb === 'undefined' || !valj_efb[0]) return;
  let note = document.getElementById('efbBtnContrastNote');
  if (!note) {
    note = document.createElement('p');
    note.id = 'efbBtnContrastNote';
    note.className = 'efb form-text efb-btn-contrast';
    note.setAttribute('role', 'status');
    note.setAttribute('aria-live', 'polite');
    btn.insertAdjacentElement('afterend', note);
    btn.setAttribute('aria-describedby', 'efbBtnContrastNote');
    const txt = panel.querySelector('#selectColorEl[data-el="el"][data-id^="button_group"]');
    if (txt) txt.setAttribute('aria-describedby', 'efbBtnContrastNote');
  }
  const c = efbBtnContrastEfb(valj_efb[0]);
  if (!c || c.ok) { note.textContent = ''; note.hidden = true; return; }
  const key = c.cls === 'text-white' ? 'btnContrastWhite' : (c.cls === 'text-dark' ? 'btnContrastDark' : 'btnContrastNone');
  const fb = { btnContrastWhite: 'The label colour is hard to read on this button (%s; at least 4.5:1 is needed). Visitors see the label in white.', btnContrastDark: 'The label colour is hard to read on this button (%s; at least 4.5:1 is needed). Visitors see the label in near-black.', btnContrastNone: 'The label colour is hard to read on this button (%s; at least 4.5:1 is needed). Choose another button or label colour.' }[key];
  const ratio = (Math.floor(c.ratio * 10) / 10).toFixed(1) + ':1';
  note.innerHTML = efbSbEscEfb(efbSbTextEfb(key, fb)).replace('%s', '<bdi dir="ltr">' + efbSbEscEfb(ratio) + '</bdi>');
  note.setAttribute('data-efb-contrast', c.cls);
  note.hidden = false;
}

/* SET-01 phase 1: Settings › Captchas links to Human Shield, the security add-on's own screen, while it is on
   (efb_var.addon_catalog.AdnHSH.screen); that screen links back to Settings › Captchas. After the sentence that tells it
   apart from the Shield Security plugin. */
function efbCaptchasHumanShieldEfb() {
  const sec = document.getElementById('efb-spam-settings');
  if (!sec || sec.querySelector('.efb-hs-link')) return;
  const c = typeof efb_var !== 'undefined' && efb_var.addon_catalog && efb_var.addon_catalog.AdnHSH;
  if (!c || !c.screen) return;
  const p = document.createElement('p');
  p.className = 'efb form-text efb-spam-help efb-hs-link';
  const a = document.createElement('a');
  a.className = 'efb';
  a.href = c.screen;
  a.textContent = efbSbTextEfb('setHsLink', 'Open the Human Shield settings');
  p.appendChild(a);
  const helps = sec.querySelectorAll('.efb-spam-help');
  const last = helps.length ? helps[helps.length - 1] : null;
  if (last && last.parentNode) last.parentNode.insertBefore(p, last.nextSibling); else sec.appendChild(p);
}
let efbA11yTimerEfb = 0;
function efbA11yWatchEfb() {
  efbCaptchasHumanShieldEfb();
  efbBtnContrastNoteEfb();
  const root = document.getElementById('wpbody-content');
  if (!root || !window.MutationObserver || root.getAttribute('data-efb-a11y') === '1') return;
  root.setAttribute('data-efb-a11y', '1');
  new MutationObserver(() => { clearTimeout(efbA11yTimerEfb); efbA11yTimerEfb = setTimeout(() => { efbCaptchasHumanShieldEfb(); efbBtnContrastNoteEfb(); }, 250); }).observe(root, { childList: true, subtree: true });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', efbA11yWatchEfb); else efbA11yWatchEfb();

/* EFB screens hide other plugins' notices (update nags, ads). A notice of Easy Form Builder or of one of its add-ons
   stays: class efb or efb-notice (any class or id starting with efb / emsfb) or data-efb-notice. */
efb_is_own_notice_efb=(el)=>{
  if (!el || !el.classList) return false;
  if (el.hasAttribute && el.hasAttribute('data-efb-notice')) return true;
  if (/^(efb|emsfb)/i.test(el.id || '')) return true;
  for (const c of el.classList) if (/^(efb|emsfb)/i.test(c)) return true;
  return false;
}
fun_observer_state_efb=(mutation)=>{
  noti_check =()=>{
    for (const el of document.querySelectorAll(".update-nag, .nf-admin-notice, .notice")) {
      if(!efb_is_own_notice_efb(el)) el.remove();
    }
  }
  if (mutation.type === 'childList') {
    noti_check();
  }
  if (mutation.type === 'attributes') {
  }

}

const efb_callback_state = function(mutationsList, observer) {
  for(let mutation of mutationsList) {
          fun_observer_state_efb(mutation);
  }
};

function initMutationObserver() {
    const targetNode_efb = document.getElementById('wpbody-content');
    const config_observer_efb = { childList: true, attributes: true, subtree: true };

    if (targetNode_efb) {
        const observer_efb = new MutationObserver(efb_callback_state);
        observer_efb.observe(targetNode_efb, config_observer_efb);
    } else {
        setTimeout(initMutationObserver, 500);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMutationObserver);
} else {
    initMutationObserver();
}

efbLoadingCard = (bgColor,size=0)=>{
  size = size ? size : 3;
  const w = size<4 ? 'w-50' : 'w-25';
  return `<div class='efb row justify-content-center card-body text-center efb mt-5 pt-3'>
  <div class='efb col-12 col-md-4 col-sm-7 mx-0 my-1 d-flex flex-column align-items-center ${bgColor}'>
      <img class='efb ${w}' src='${efb_var.images.logoGif}' alt=''>
      <p class='efb fs-${size} text-darkb mb-0'>${efb_var.text.easyFormBuilder}</h4>
      <p class='efb fs-${size+1} text-dark'>${efb_var.text.pleaseWaiting}</h4>
  </div>
</div> `
}

const efb_url_convert_url = (url)=>{
  url = url.replace(/(http:@efb@)+/g, 'http://');
  url = url.replace(/(https:@efb@)+/g, 'https://');
  url = url.replace(/(@efb@)+/g, '/');

  return url;
 }

 let _efb_idle_heartbeat_ = null;
 let _efb_last_user_activity_ = Date.now();
 const _EFB_HEARTBEAT_INTERVAL_ = 5 * 60 * 1000;
 const _EFB_ACTIVITY_THRESHOLD_ = 3 * 60 * 1000;

 function _efb_record_activity_() {
   _efb_last_user_activity_ = Date.now();
   const sinceLastBeat = Date.now() - hold_time_last_beat_efb;
   if (sinceLastBeat > _EFB_ACTIVITY_THRESHOLD_ && !heartbeat_efb_active) {
     heartbeat_Emsfb();
   }
 }

 function _efb_start_idle_heartbeat_() {
   if (_efb_idle_heartbeat_) return;
   document.addEventListener('click', _efb_record_activity_, { passive: true });
   document.addEventListener('keydown', _efb_record_activity_, { passive: true });
   document.addEventListener('mousemove', (function() {
     let _throttle = 0;
     return function() {
       const now = Date.now();
       if (now - _throttle < 30000) return;
       _throttle = now;
       _efb_last_user_activity_ = now;
     };
   })(), { passive: true });

   _efb_idle_heartbeat_ = setInterval(function() {
     if (heartbeat_efb_active) return;
     heartbeat_Emsfb();
   }, _EFB_HEARTBEAT_INTERVAL_);

   heartbeat_Emsfb();
 }

 if (document.readyState === 'loading') {
   document.addEventListener('DOMContentLoaded', _efb_start_idle_heartbeat_);
 } else {
   setTimeout(_efb_start_idle_heartbeat_, 100);
 }

 function  EventClickHeartBeatEFB(element){
 }

function addClickListenerToElementListEFB(element) {
  if (!element.hasClickListener) {
      let _lastClickTs = 0;

      element.addEventListener("click", function (event) {
              const now = event.timeStamp || performance.now();
              if (now - _lastClickTs < 350) return;

              const closestEcEfb = event.target.closest('.ec-efb');
              if (closestEcEfb !== element) return;

              const actionEl = event.target.closest('[data-eventform].ec-efb');
              if (!actionEl) return;
              const classes = actionEl.classList;

              if (classes.contains("ec-efb")) {
                _lastClickTs = now;
                const pro = Number(efb_var.pro) === 1;

                  const dataset = actionEl.dataset;

                  const eventform = ('eventform' in dataset) ? sanitize_text_efb(dataset.eventform) : false;
                  let temp ='';
                  let temp2='';
                  state_page_efb = 'nform';
                  if (eventform) {
                      switch (eventform) {
                          case 'message':
                            temp2 = sanitize_text_efb(dataset.id);
                              emsFormBuilder_messages(temp2);
                              break;
                          case 'openMessage':
                            temp = Number(dataset.msgid);
                            temp2 = Number(dataset.msgstate);
                            fun_open_message_emsFormBuilder(temp,temp2);
                            break;
                          case 'edit':
                              temp2 = sanitize_text_efb(dataset.id);
                              emsFormBuilder_get_edit_form(temp2);
                              state_page_efb = 'edit';
                              break;
                          case 'delete':
                              temp = sanitize_text_efb(dataset.formname);
                              temp2 = sanitize_text_efb(dataset.id);
                              emsFormBuilder_delete(temp2, 'form', temp);
                              break;
                          case 'publish':
                              // AI-4: the forms list's Publish of a draft.
                              if (typeof efb_publish_form_efb === 'function') efb_publish_form_efb(sanitize_text_efb(dataset.id));
                              break;
                          case 'duplicate':
                              temp = sanitize_text_efb(dataset.formname);
                              temp2 = sanitize_text_efb(dataset.id);
                              emsFormBuilder_duplicate(temp2, 'form', temp);
                              break;
                          case 'generateCSV':
                              // CSV export is free on every plan since 4.3.1.
                              generat_csv_emsFormBuilder();
                              break;
                          case 'generateChart':
                              convert_to_dataset_emsFormBuilder();
                              break;
                          case 'deleteSelectedRow':
                              event_selected_row_emsFormBuilder('delete');
                              break;
                          case 'readSelectedRow':
                              if (efb_gate_efb('setting:bulk_read', { fallback: 'free_plus', origin: 'responses', resume: { kind: 'callback', name: 'bulk_read' } })) event_selected_row_emsFormBuilder('read');
                              break;
                          case 'setting':
                              fun_show_content_page_emsFormBuilder('setting');
                              const efbNotice = document.getElementById('notice-email-efb');
                              if(efbNotice) {
                                  efbNotice.style.display = 'flex';
                              }
                              break;
                          case 'help':
                              fun_show_content_page_emsFormBuilder('help');
                              break;
                          case 'forms':
                              fun_show_content_page_emsFormBuilder('forms');
                              break;
                          case 'searchCC':
                              fun_find_track_emsFormBuilder();
                              break;
                          case 'sideMenuEfb':
                              sideMenuEfb(0);
                              break;
                          case 'sideMenuEfbSave':
                              break;
                          case 'links':
                            temp = sanitize_text_efb(dataset.linkname);
                              Link_emsFormBuilder(temp);
                          break;
                          case 'cachePlugin':
                          Link_emsFormBuilder('cachePlugin');
                          break;
                          case 'deleteMsg':
                            temp = sanitize_text_efb(dataset.msgid);
                            temp2 = sanitize_text_efb(dataset.trackid);
                            if (efb_gate_efb('setting:delete_response', { fallback: 'free_plus', origin: 'responses', resume: { kind: 'callback', name: 'delete_response', args: [temp, temp2] } })) emsFormBuilder_delete(temp ,'message',temp2);

                          break;
                          default:
                      }
                  }
              }
      });

      element.hasClickListener = true;
  }
}

      function observeExistingElementsListEFB() {
        const els = document.querySelectorAll(".ec-efb");
        els.forEach(addClickListenerToElementListEFB);
      }

      const observer_listefb = new MutationObserver(mutations => {
        mutations.forEach(mutation => {
            mutation.addedNodes.forEach(node => {
                if (node.nodeType === 1) {

                    const els = node.querySelectorAll(".ec-efb, .btn, .elEdit, .btn-toggle, .ec-efb ");
                    els.forEach(addClickListenerToElementListEFB);

                    const els_efb = node.querySelectorAll(".efb")
                    els_efb.forEach(EventClickHeartBeatEFB)
                }
            });
        });
      });

      const initListObserver = () => {
          if (document.body) {
              observer_listefb.observe(document.body, {
                childList: true,
                subtree: true
              });
              observeExistingElementsListEFB();
          } else {
              document.addEventListener('DOMContentLoaded', function() {
                  if (document.body) {
                      observer_listefb.observe(document.body, {
                        childList: true,
                        subtree: true
                      });
                      observeExistingElementsListEFB();
                  }
              });
          }
      };

      if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', initListObserver);
      } else {
          setTimeout(initListObserver, 0);
      }

let _efb_draft_offered_efb = null; // the draft the prompt on the screen is about
/* form_id: the form that was just opened in the builder; only a draft of it from before is offered then. */
function restore_auto_save_efb(form_id){
  // Only offer the auto-save restore prompt on the Create and Panel pages.
  // Never show it on the Add-ons page or any add-on settings page.
  const efb_q = new URLSearchParams(window.location.search), efb_page = efb_q.get('page');
  if(efb_page !== 'Emsfb' && efb_page !== 'Emsfb_create') return;
  // QA1-019: on the Panel only the forms list (no state=…): Settings, entries and Help are other work.
  if(!form_id && efb_page === 'Emsfb' && efb_q.get('state')) return;
  /* F15 (found in passing): the offer is made 3 s after the page loads. When the builder is already open by
     then, the draft is the work on screen (the builder writes it on its own edits, an undo, closing a panel):
     offering to "restore" it over the canvas was wrong. The lists and the template chooser still offer it. */
  if (!form_id && document.getElementById('dropZoneEFB')) return;

  /* Asked for from two places - the panel bootstrap and every list re-render
     (paging, search, the back button) - and each of those used to schedule
     its own copy of the prompt. Two copies meant two footers stacked in the
     one dialog, the top row wired to nothing. There is one draft, so there
     is one offer to restore it. */
  if (_efb_restore_prompt_pending_efb && !form_id) return; // "Not now" on the list says nothing about the form opened next
  const draft = efb_drafts_efb().find((d) => !form_id || (Number(d.id) === Number(form_id) && d.key !== efb_draft_key_efb));
  if (!draft) { if (!form_id) localStorage.setItem('efb_auto_save', 0); return; }
  _efb_restore_prompt_pending_efb = true;
  _efb_draft_offered_efb = draft;

  if(typeof efb_var !== 'undefined' && efb_var.text){
    setTimeout(() => {
      // The builder was opened meanwhile (not by this offer): it waits for the next visit.
      if (!form_id && document.getElementById('dropZoneEFB')) { _efb_restore_prompt_pending_efb = false; return; }
      // When the draft was written, in the admin's own locale. Only shown when
      // a timestamp exists: a draft stored before this was recorded has none,
      // and an empty "Last saved:" line is worse than no line.
      const saved_at = Number(draft.time);
      let stamp = '';
      if (saved_at > 0) {
        try {
          stamp = new Date(saved_at).toLocaleString(
            typeof lan_name_emsFormBuilder !== 'undefined' ? lan_name_emsFormBuilder : undefined,
            { dateStyle: 'medium', timeStyle: 'short' }
          );
        } catch (e) {
          stamp = new Date(saved_at).toLocaleString();
        }
      }
      // Whose draft it is: there can be drafts of several forms.
      const name_box = document.createElement('bdi');
      try { name_box.textContent = String(JSON.parse(draft.rows)[0].formName || ''); } catch (e) { /* no name */ }
      const label = [name_box.textContent.length > 1 ? name_box.outerHTML : '', stamp ? `${efb_var.text.lastSaved || 'Last saved'}: ${stamp}` : ''].filter(Boolean).join('<br>');

      // Amber badge over a blue confirm: restoring is not destructive, and
      // "Start fresh" is the one that throws the draft away.
      const context = efb_build_confirm_body(
        'warning',
        'bi-clock-history',
        efb_var.text.restoreAutoSaveTitle || efb_var.text.warning,
        efb_var.text.rasfmb,
        label && `<span>${label}</span>`
      );

      /* Nobody asked for this dialog, so it never takes the screen from a
         dialog somebody did ask for: show_modal_efb parks it and replays it
         once they are done. The wiring goes in onShown for the same reason -
         while the request is parked, none of these buttons exist yet. */
      const painted = show_modal_efb(context, efb_var.text.warning, 'efb bi-clock-history mx-2', 'duplicateBox', {
        flow: 'restore-auto-save',
        confirmLabel: efb_var.text.restoreIt || efb_var.text.yes,
        cancelLabel: efb_var.text.startFresh || efb_var.text.no,
        onShown: () => {
          const confirmBtn = document.getElementById('modalConfirmBtnEfb');
          if (confirmBtn) {
            confirmBtn.id = 'restore_auto_save_efb_btn';
            confirmBtn.onclick = () => restore_auto_save_efb_btn();
          }
          const cancelBtn = document.querySelector('#modal-footer-efb .efb-btn-cancel');
          if (cancelBtn) {
            cancelBtn.id = 'restore_auto_no_efb_btn';
            cancelBtn.onclick = () => restore_auto_no_efb_btn();
            // Neither: the draft stays and is offered again on the next visit (what Escape does). First, so Enter throws nothing away.
            const later = document.createElement('button');
            later.type = 'button';
            later.className = 'efb-btn-cancel';
            later.id = 'restore_auto_later_efb_btn';
            later.innerHTML = efb_var.text.upgNotNow || 'Not now';
            later.onclick = () => state_modal_show_efb(0);
            cancelBtn.before(later);
          }
        }
      });
      if (painted) state_modal_show_efb(1);
    }, 1000);
  } else {
    _efb_restore_prompt_pending_efb = false;
  }
}
/* The draft the owner answered about (the first one when the buttons are used without the prompt). */
function efb_draft_answered_efb() {
  const d = _efb_draft_offered_efb || efb_drafts_efb()[0] || null;
  _efb_draft_offered_efb = null;
  return d;
}

 async function restore_auto_save_efb_btn(){
    _efb_restore_prompt_pending_efb = false;
    const draft = efb_draft_answered_efb() || { key: '', id: 0, rows: 'null', time: 0 };
    const id = Number(draft.id) || 0;
    let valj_efb = [];
    try {
      valj_efb = JSON.parse(draft.rows);
      formName_Efb = valj_efb[0].formName;
      form_type_emsFormBuilder=valj_efb[0].type
      state_page_efb = window.location.href.includes('page=Emsfb_create') ? 'create' : 'edit';
      sessionStorage.setItem('valj_efb', draft.rows);
      valueJson_ws_p=valj_efb;
      /* The state the draft was made on, not the one that is stored now (the form may have been changed since: Save asks
         then). A draft from before this was kept has none: Save asks too, unless the form is still as this browser saved it. */
      window.efb_base_hash_efb = id !== 0 && draft.base ? String(draft.base) : '';
      form_ID_emsFormBuilder = id;
      // A draft that was never saved is a new form, in the Panel too.
      state_check_ws_p = id !== 0 ? 0 : 1;
      /* The draft stays until this form is saved: a refused save, "Not now" in the plan window or a closed tab no
         longer lose it. The builder's own drafts replace it from here on. */
      efb_draft_new_efb(); // its own name: the tab that wrote it may still be open
      efb_draft_work_efb = draft.work || draft.key || efb_draft_work_efb;
      efb_draft_tries_efb = Array.isArray(draft.tries) ? draft.tries.map(String) : [];
      const kept = Object.assign({}, draft, { key: efb_draft_key_efb, work: efb_draft_work_efb });
      efb_drafts_write_efb([kept].concat(efb_drafts_efb().filter((d) => d.key !== draft.key || d.rows !== draft.rows)));

      creator_form_builder_Efb();
      setTimeout(() => { editFormEfb() }, 200)
      state_modal_show_efb(0)

      /* The draft can be restored from the panel, where the builder takes over
         #content-efb but the forms list's own chrome sits outside it: the
         "load more" chevron is a sibling of that container, so replacing the
         list leaves the button behind, floating under the canvas and paging a
         list that is no longer on screen. Every other route into the builder
         (a row's edit action, the ?state=edit-form deep link) hides it on the
         way in; this one has to as well. Guarded because list_form-efb.js is
         only enqueued on page=Emsfb - on the Create page there is no list, no
         chevron and no helper. */
      if (typeof fun_backButton_efb === 'function') fun_backButton_efb(0);
    } catch (error) {
      /* Whatever went wrong, the dialog must not be left on screen: it owns
         the modal shell and a backdrop, so a silent return here used to trap
         the page behind a prompt whose only working button was the X - and
         it is not offered again either (efb_auto_save 0). A draft that cannot be read
         (truncated by a full localStorage, an empty array) is kept, not deleted, so a
         later build still has something to offer. */
      localStorage.setItem('efb_auto_save', 0);
      state_modal_show_efb(0);
      alert_message_efb('', (efb_var.text && efb_var.text.somethingWentWrongPleaseRefresh) || 'The auto-saved version could not be restored.', 17, 'danger');
      return;
    }

}

  function restore_auto_no_efb_btn(){
    _efb_restore_prompt_pending_efb = false;
    const draft = efb_draft_answered_efb();
    if (draft) efb_drafts_write_efb(efb_drafts_efb().filter((d) => d.key !== draft.key || d.rows !== draft.rows));
    state_modal_show_efb(0)
  }

/* The scroll window for the field palette, measured because the CSS cannot: the column
   does not start at the top of the viewport, it starts wherever the toolbar above it
   happens to end, and that offset is not a constant. Only #listElEfb reads the variable
   this sets - the canvas card is deliberately left at the height of the form it holds,
   so nothing here should be made to size it. */
const EFB_WORKSPACE_FIT = { raf: 0, observed: false };

function efbFitWorkspaceEfb() {
  const list = document.getElementById('listElEfb');
  const row = list ? list.parentElement : null;
  // Same guards as the stylesheet: phones keep their own layout.
  if (!list || !row || document.body.classList.contains('mobile') || window.innerWidth < 768) {
    if (row) {
      row.style.removeProperty('--efb-workspace-h');
      row.classList.remove('efb-workspace-tall');
    }
    return;
  }

  /* Measure from where the workspace actually begins, not from the admin bar - the
     builder toolbar and the tab strip sit in between and their height is not fixed. */
  const rowBox = row.getBoundingClientRect();
  const rowTop = rowBox.top;
  const menu = document.getElementById('adminmenuwrap');
  const wpBody = document.getElementById('wpbody-content');

  /* Whatever sits below the row inside the content column - the panel's own bottom
     margin, the collapse handle under the canvas - is part of what the workspace has to
     leave room for. Left out, the workspace overshoots by exactly that much and the page
     scrolls for no reason. It is a constant, so measuring it against the current layout
     settles in one pass rather than creeping. */
  const belowRow = wpBody
    ? Math.max(0, Math.round(wpBody.getBoundingClientRect().bottom - rowBox.bottom))
    : 16;

  /* Filling the viewport is the floor: the builder should use the screen it has. */
  const viewportFit = Math.max(320, Math.round(window.innerHeight - rowTop - belowRow));

  /* An admin page is as tall as the taller of (admin menu, content), and the menu is
     left at its natural height - past 1400px on a site with ~25 plugins. Cut to the
     viewport, the workspace then ends hundreds of pixels above the foot of a page the
     menu alone has already made scrollable, and that gap is dead grey space. Reach the
     menu's bottom instead, so the palette ends where the page does and shows as many
     tiles as the page has room for.

     Measured off the menu, deliberately not off scrollHeight: the page height is partly
     this function's own output, so reading it back would feed the next measurement. */
  const menuFit = menu
    ? Math.round(menu.getBoundingClientRect().bottom - rowTop) - belowRow
    : 0;

  const target = Math.max(viewportFit, menuFit);
  const next = target + 'px';

  /* Compared against the element, never against a remembered value: the builder rebuilds
     #content-efb from scratch, so the row this runs on is regularly a new element with no
     variable on it yet. A module-level "already applied" cache agrees with the old node
     and skips the write, and the rebuilt workspace is then left with no height at all. */
  if (next !== row.style.getPropertyValue('--efb-workspace-h')) {
    row.style.setProperty('--efb-workspace-h', next);
  }

  /* Past the fold the palette cannot stay sticky. Pinned at its top, a column taller
     than the viewport pushes its own lower edge permanently off-screen, which for the
     palette parks the end of its scroll area somewhere unreachable. It travels with the
     page in that mode, which reaches the same tiles by other means.
     toggle() with an explicit flag is idempotent, so it needs no cache of its own. */
  row.classList.toggle('efb-workspace-tall', target > viewportFit);
}

/* Coalesce bursts of triggers into one measurement on the next frame. */
function efbScheduleWorkspaceFitEfb() {
  if (EFB_WORKSPACE_FIT.raf) cancelAnimationFrame(EFB_WORKSPACE_FIT.raf);
  EFB_WORKSPACE_FIT.raf = requestAnimationFrame(() => {
    EFB_WORKSPACE_FIT.raf = 0;
    efbFitWorkspaceEfb();
  });
}

/* The offset the workspace starts at moves whenever the toolbar above it reflows - the
   nav wraps to two lines on a narrow window, for instance. Watch that strip rather than
   guessing which interactions matter. Never observe the columns themselves: this
   function sizes them, so observing them would feed straight back in. */
function efbWatchWorkspaceFitEfb() {
  if (EFB_WORKSPACE_FIT.observed) return;
  EFB_WORKSPACE_FIT.observed = true;
  window.addEventListener('resize', efbScheduleWorkspaceFitEfb);
  if (typeof ResizeObserver === 'function') {
    const ro = new ResizeObserver(efbScheduleWorkspaceFitEfb);
    const nav = document.querySelector('#panel_efb > nav');   // wraps to two lines when narrow
    [document.getElementById('wpadminbar'), nav].forEach(el => { if (el) ro.observe(el); });
  }
}

/* Selecting a field opens its settings, and show_setting_window_efb toggles, so it has
   to be reached exactly once per gesture. One gesture can arrive here up to three times:
   a field renders a .showBtns wrapper nested inside a .showBtns <section> that share a
   data-id (so one click bubbles through two listeners), and a mobile tap fires touchend
   plus the synthetic click the browser dispatches after it. The event flag collapses the
   bubbling pair; the short time window collapses touchend + its click. Clicks on the
   action buttons never get here at all - isFieldAction returns before this - so the
   gear's own onclick stays the single call for that button. */
let efbLastFieldTapEfb = { id: null, at: 0 };
function efbSelectFieldEfb(el, e) {
  const dataId = el.dataset.id;
  const now = Date.now();

  const isTouch = e && e.type === 'touchend';
  if (isTouch) efbLastFieldTapEfb = { id: dataId, at: now };

  /* The same event bubbles through the inner .showBtns wrapper and the outer <section>,
     which share a data-id; one gesture must only reach the toggle once. The flag is set
     before any early return below, because the click-away closer in
     bootstrap-select.min-efb.js reads it to tell a field click from a click on nothing. */
  if (e) {
    if (e.efbFieldHandled) return;
    e.efbFieldHandled = true;
  }

  /* A tap fires touchend and then a synthetic click for the same gesture, up to the
     browser's tap delay later (~350ms on older iOS). touchend already did the work, so
     drop that click. Keyed to clicks only, so a genuine second tap - which arrives as
     touchend - still gets through and can toggle the panel shut. */
  if (!isTouch && efbLastFieldTapEfb.id === dataId && now - efbLastFieldTapEfb.at < 800) return;

  active_element_efb(el);
  if (!dataId || typeof show_setting_window_efb !== 'function') return;
  show_setting_window_efb(dataId);
}

function fub_shwBtns_efb() {
  for (const el of document.querySelectorAll(".showBtns")) {

    // A field is selectable by tapping it, but its action buttons must keep their
    // native click event. Calling preventDefault() on the field's touchend event
    // cancels the synthetic click that mobile browsers dispatch for a button.
    const isFieldAction = (target) => target.closest('.btn-edit-holder') !== null;

    if (!el._efbClickBound) {
      el.addEventListener("click", (e) => {
        if (isFieldAction(e.target)) return;
        efbSelectFieldEfb(el, e);
      });
      el._efbClickBound = true;
    }

    if (!el._efbHoverBound) {
      el.addEventListener("mouseenter", (e) => {
        const btnHolder = el.querySelector('.btn-edit-holder');
        if (btnHolder && btnHolder.classList.contains('d-none')) {
          btnHolder.classList.remove('d-none');
          btnHolder.classList.add('efb-hover-visible');
        }
        el.classList.add('efb-field-hover');
      });
      el.addEventListener("mouseleave", (e) => {
        const btnHolder = el.querySelector('.btn-edit-holder');
        if (btnHolder && btnHolder.classList.contains('efb-hover-visible')) {
          const dataId = el.dataset.id || '';
          if (typeof activeEl_efb !== 'undefined' && activeEl_efb !== dataId) {
            btnHolder.classList.add('d-none');
          }
          btnHolder.classList.remove('efb-hover-visible');
        }
        el.classList.remove('efb-field-hover');
      });
      el._efbHoverBound = true;
    }

    /* QA1-002: a field is reachable with Tab, named, and opens its settings with Enter or Space; its toolbar shows
       while the focus is in it (as on hover). */
    if (!el._efbKeyBound && el.dataset.id && !(el.parentElement && el.parentElement.closest('.showBtns'))) {
      const row = typeof valj_efb !== 'undefined' ? valj_efb.find((r) => r && r.dataId === el.dataset.id) : null;
      if (!el.hasAttribute('tabindex')) el.tabIndex = 0;
      el.setAttribute('aria-label', String(efb_var.text.editFieldN || 'Edit field: %s').replace('%s', String((row && (row.name || row.type)) || '').replace(/<[^>]*>/g, '')));
      el.addEventListener('keydown', (e) => { if (e.target === el && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); efbSelectFieldEfb(el, e); } });
      el.addEventListener('focusin', () => { const h = el.querySelector('.btn-edit-holder'); if (h && h.classList.contains('d-none')) { h.classList.remove('d-none'); h.classList.add('efb-hover-visible'); } });
      el.addEventListener('focusout', (e) => { if (el.contains(e.relatedTarget)) return; const h = el.querySelector('.btn-edit-holder'); if (h && h.classList.contains('efb-hover-visible') && activeEl_efb !== el.dataset.id) { h.classList.add('d-none'); h.classList.remove('efb-hover-visible'); } });
      el._efbKeyBound = true;
    }

    if (!el._efbTouchBound) {
      el.addEventListener("touchend", (e) => {
        if (isFieldAction(e.target)) return;
        efbSelectFieldEfb(el, e);
      }, { passive: true });
      el._efbTouchBound = true;
    }
  }
}

/* B3: one registry for locks and dialogs. efb_var.capabilities is built by
   Emsfb\Builder_Api::capabilities(); these read it so the plan a gate checks and the
   plan its dialog names come from the same entry (the root of A4). The plan is read
   live (efb_var.setting.package_type), so a plan change in the page is honoured. */
function efb_capability_efb(key) {
  const caps = (typeof efb_var !== 'undefined' && efb_var && efb_var.capabilities) ? efb_var.capabilities : null;
  return caps && caps.features && caps.features[key] ? caps.features[key] : null;
}
function efb_current_plan_rank_efb() {
  const s = (typeof efb_var !== 'undefined' && efb_var && efb_var.setting) ? efb_var.setting : {};
  const pkg = s.package_type !== undefined ? Number(s.package_type) : NaN;
  if (pkg === 1) return 2;
  if (pkg === 3) return 1;
  if (pkg === 2 || pkg === 0) return 0;
  return (typeof pro_efb !== 'undefined' && pro_efb === true) ? 1 : 0;
}
/* fallback: what the caller used before the registry (an old cached page has none). */
function efb_capability_available_efb(key, fallback) {
  const c = efb_capability_efb(key);
  if (!c) return fallback;
  const need = c.package === 'pro' ? 2 : (c.package === 'free_plus' ? 1 : 0);
  if (efb_current_plan_rank_efb() < need) return false;
  if (c.addon) {
    const flags = Object.assign({}, (efb_var && efb_var.addons) || {}, (efb_var && efb_var.setting) || {});
    return Number(flags[c.addon]) === 1;
  }
  return true;
}
function efb_capability_state_efb(key, fallback) {
  const c = efb_capability_efb(key);
  if (!c || !c.prompt_state) return fallback;
  return c.prompt_state;
}
/* F18: the dialog for a registry key. fallback: 3 or 1, the level on a page without the registry.
   el: the control that asked; once unlocked the focus goes back to it (its id). */
function efb_capability_prompt_efb(key, fallback, el) {
  const o = { feature: key, fallback: Number(fallback) === 3 ? 'free_plus' : (Number(fallback) === 1 ? 'pro' : undefined), origin: 'form_settings' };
  if (el && el.id) { o.resume = { kind: 'focus', id: el.id }; o.opener = el; }
  if (typeof efb_upgrade_prompt_efb === 'function') return efb_upgrade_prompt_efb(o);
  pro_show_efb(efb_capability_state_efb(key, fallback));
}

/* F18: pro_show_efb(state) is kept for callers outside core (add-ons, AutoPilot) and maps onto
   the upgrade dialog (plan-gate-efb.js, efb_upgrade_prompt_efb). Core call sites name their
   feature instead, so the dialog can say what is locked and unlock it in place.
     1 → a Pro feature   2 → the step limit   3 → a Free Plus feature   string → a Pro lock with
     that caller's sentence (shown as text, never as markup). */
function pro_show_efb(state) {
  let o;
  if (typeof state === 'string') o = { feature: 'generic', required: 'pro', message: state };
  else if (Number(state) === 2) o = { feature: 'limit:steps' };
  else if (Number(state) === 3) o = { feature: 'generic', required: 'free_plus' };
  else o = { feature: 'generic', required: 'pro' };
  if (typeof window !== 'undefined' && window.EFB_DEBUG && typeof console !== 'undefined') console.warn('pro_show_efb(' + JSON.stringify(state) + ') - name the feature with efb_upgrade_prompt_efb()');
  if (typeof efb_upgrade_prompt_efb === 'function') return efb_upgrade_prompt_efb(o);
  // plan-gate-efb.js missing (a page cached before 4.4.0): a plain notice instead of nothing.
  const t = (key, fallback) => (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text[key]) || fallback;
  if (typeof alert_message_efb === 'function') alert_message_efb(t('proVersion', 'Pro Version'), o.required === 'free_plus' ? t('thisFeatureAvailableFreePlusPro', '') : t('proUnlockMsg', ''), 15, 'info');
}

function move_show_efb() {
  const body = `<div class="efb  pro-version-efb-modal"><i class="efb "></i></div>
  <div class="efb  text-center" dir="rtl">
   <img src="${efb_var.images.movebtn}" class="efb  img-fluid" alt="">
  </div>`
  show_modal_efb(body, '','bi-arrows-move', 'saveBox')
  state_modal_show_efb(1)
}

const add_new_option_view_select = (idin, value, id_ob, tag, parentsID) => {
  const indxP = valj_efb.findIndex(x => x.id_ == parentsID);
  let op = `<!-- option --> 2`
  let price ="<!--efb.app-->";
  let qst ='<!--efb.app-->';
  let tagtype= tag;
  const $pv = 0;
  const currency = valj_efb[0].hasOwnProperty('currency') ? valj_efb[0].currency:'USD';
  if (tag.includes("pay")!=false){
    tagtype = tag.slice(3);
    price =`<span  class="efb col fw-bold  text-labelEfb h-d-efb hStyleOpEfb d-flex justify-content-end"><span id="${efb_esc_efb(idin)}-price" class="efb efb-crrncy">${Number(0).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></span>`;
  }
   if(tag.includes("chl")!=false){
    tagtype = tag.slice(3);
    qst =`<input type="text" class="efb ${valj_efb[indxP].el_text_color}  ${valj_efb[indxP].el_height} checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" data-id="${efb_esc_efb(idin)}" data-vid="" id="${efb_esc_efb(idin)}_chl" placeholder="${efb_esc_efb(valj_efb[indxP].pholder_chl_value)}"  disabled>`
  }
  if (fun_el_select_in_efb(tag)) {
    op = `<option value="${efb_esc_efb(value)}" id="${efb_esc_efb(idin)}" data-id="${efb_esc_efb(idin)}-id"  data-op="${efb_esc_efb(idin)}" class="efb ${valj_efb[indxP].el_text_color} ${valj_efb[indxP].label_text_size} ${valj_efb[indxP].el_height}">${efb_esc_efb(value)}</option>`
  } else {
    let col = valj_efb[indxP].hasOwnProperty('op_style') && Number(valj_efb[indxP].op_style )!=1 ? 'col-md-'+(12/Number(valj_efb[indxP].op_style )) :''
    op = `<div class="efb  form-check ${col}" data-parent="${parentsID}"  id="${efb_esc_efb(id_ob)}-v">
    <input class="efb  form-check-input ${valj_efb[indxP].el_text_size}" type="${tagtype}" name="${parentsID}"  value="${efb_esc_efb(value)}" id="${efb_esc_efb(idin)}" data-id="${efb_esc_efb(idin)}-id" data-op="${efb_esc_efb(idin)}" disabled>
    <label class="efb ${valj_efb[indxP].hasOwnProperty('pholder_chl_value') ? 'col-8' :''}  ${valj_efb[indxP].el_text_color} ${valj_efb[indxP].label_text_size} ${valj_efb[indxP].el_height} hStyleOpEfb " id="${efb_esc_efb(idin)}_lab" for="${efb_esc_efb(idin)}">${efb_esc_efb(value)}</label>
    ${qst}
    ${price}
    </div>`
  }
  return op;
}

function addNewElement(elementId, rndm, editState, previewSate) {
  // F10 phase 2: the "Drawing board" tile adds an e-signature with esign_board (the Drawing Board add-on draws its tools).
  const drawNewEfb = elementId === 'drawing' && editState == false;
  if (elementId === 'drawing') elementId = 'esign';
  elementId = String(elementId).replace(/[^\w-]/g, ''); // a plain name, printed in classes and data-tag
  let pos = [``, ``, ``, ``]
  const shwBtn = previewSate != true ? 'showBtns' : '';
  let indexVJ = editState != false ? valj_efb.findIndex(x => x.id_ == rndm) : 0;
  if (previewSate == true && elementId != "html" && elementId != "register" && elementId != "login" && elementId != "subscribe" && elementId != "survey") pos = get_position_col_el(valj_efb[indexVJ].dataId, false)
  amount_el_efb = editState == false ?  Number(amount_el_efb) + 1 : valj_efb[indexVJ].amount;
  element_name = editState == false ? elementId : valj_efb[indexVJ].name;
  let optn = '<!-- options -->';
  if (step_el_efb >= 1 && editState == false && elementId == "steps") step_el_efb = valj_efb.filter((r, n) => n > 0 && r && r.type == 'step').length + 1;
  if (editState != false && previewSate != true) {
    step_el_efb = valj_efb[0].steps;
    const t = valj_efb[0].steps == 1 ? 0 : 1;
    add_buttons_zone_efb(t, 'dropZoneEFB')
  }
  let pay = previewSate == true ? 'payefb' : 'pay';
  newElement = ``;
  if (previewSate == false) Object.entries(valj_efb[indexVJ]).forEach(([key, val]) => {
    fun_addStyle_costumize_efb(val.toString(), key, indexVJ); })
  if (step_el_efb == 1) {
    let state = false;
    if (editState == false) {
      state = true;
    }
    if (elementId != 'steps') {
      if (editState == false && valj_efb.length < 2) {
        valj_efb.push(efb_new_step_row_efb(step_el_efb, amount_el_efb));
        indexVJ = valj_efb.length - 1;
        const sort = indexVJ<=1 ? 'unsortable'  : 'sortable';
        newElement = `
        <section class="efb  ${sort} list   row my-2  efbField stepNavEfb stepNo" data-step="${step_el_efb}" data-amount="${step_el_efb}" data-id="${step_el_efb}" id="${step_el_efb}" data-tag="steps">
            <div class="efb  row my-2  ${shwBtn} efbField stepNavEfb" data-step="${step_el_efb}" data-amount="${step_el_efb}" data-id="${step_el_efb}" id="${step_el_efb}" data-tag="steps">
            <h2 class="efb  col-10 mx-2 my-0"><i class="efb  ${valj_efb[indexVJ].icon} ${valj_efb[indexVJ].label_text_size != "default" ? valj_efb[indexVJ].label_text_size : 'fs-5'}  ${valj_efb[indexVJ].icon_color}"
                    id="${step_el_efb}_icon"></i> <span id="${step_el_efb}_lab" class="efb   text-darkb  ${valj_efb[indexVJ].label_text_size != "default" ? valj_efb[indexVJ].label_text_size : 'fs-5'} ">${efb_esc_efb(valj_efb[indexVJ].name)}</span></span></h2>
            <small id="${step_el_efb}-des" class="efb  form-text ${valj_efb[indexVJ].message_text_color} border-bottom px-4   ">${efb_esc_efb(valj_efb[indexVJ].message,1)}</small>
            <div class="efb  col-sm-10">
                <div class="efb  btn-edit-holder btnSetting d-none " id="btnSetting-${step_el_efb}">
                    <button type="button" class="efb  btn  btn-edit  btn-sm BtnSideEfb" id="settingElEFb"
                        data-id="id1" data-bs-toggle="tooltip" title="${efb_var.text.edit}"
                        onclick="show_setting_window_efb('${step_el_efb}')">
                        <div class="icon-container efb"><i class="efb   bi-gear-wide-connected text-success" id="efbSetting"></i></div>
                    </button>
                </div>
            </div>
        </div>
        </section>`;
      }
      const t = valj_efb[0].steps == 1 ? 0 : 1;
      if (previewSate != true) editState == false ? add_buttons_zone_efb(0, 'dropZoneEFB') : add_buttons_zone_efb(t, 'dropZoneEFB')
    } else if (elementId == "steps" && step_el_efb == 1 && state == false && editState == false) {
      valj_efb.push({
        id_: `${step_el_efb}`, type: 'step', dataId: `${step_el_efb}`, classes: '',
        id: `${step_el_efb}`, name: efb_first_step_name_efb(), icon: '', step: step_el_efb, amount: amount_el_efb, EfbVersion: 2, message: "",
        label_text_size: 'fs-5', el_text_size: 'fs-5', file: 'document', label_text_color: 'text-darkb',
        el_text_color: 'text-dark', message_text_color: pub_message_text_color_efb, icon_color: pub_icon_color_efb, icon: 'bi-ui-checks-grid', visible: 1
      });
      editState == false && valj_efb.length > 2 ? step_el_efb= Number(step_el_efb) +1 : 0;
    }
    if (editState == false) amount_el_efb =Number(amount_el_efb)+1;
  }
  if (editState == false && ((elementId != "steps" && step_el_efb >= 0) || (elementId == "steps" && step_el_efb >= 0)) && ((pro_efb == false && step_el_efb < 3) || pro_efb == true)) { sampleElpush_efb(rndm, elementId); }
  let iVJ = editState == false ? valj_efb.length - 1 : valj_efb.findIndex(x => x.id_ == rndm);
  if (drawNewEfb && valj_efb[iVJ]) Object.assign(valj_efb[iVJ], { esign_board: '1', name: efb_var.text.drawBoard || 'Drawing board', el_height: 'h-xxl-efb' });
  let dataTag = 'text'
  const desc = `<small id="${rndm}-des" class="efb  form-text d-flex  fs-7 col-sm-12 efb ${previewSate == true && pos[1] == 'col-md-4' || valj_efb[iVJ].message_align != "justify-content-start" ? `` : `mx-4`}  ${valj_efb[iVJ].message_align}  ${valj_efb[iVJ].message_text_color} ${ valj_efb[iVJ].hasOwnProperty('message_text_size') ? valj_efb[iVJ].message_text_size : ''} ">${efb_esc_efb(valj_efb[iVJ].message,1)} </small> `;
  const  label = `<label for="${rndm}_" class="efb mx-0 px-0 pt-2 pb-1  ${previewSate == true ? pos[2] :"col-md-12"} col-sm-12 col-form-label ${valj_efb[iVJ].hasOwnProperty('hflabel') && Number(valj_efb[iVJ].hflabel)==1 ? 'd-none' :''} ${valj_efb[iVJ].label_text_color} ${valj_efb[iVJ].label_align} ${valj_efb[iVJ].label_text_size != "default" ? valj_efb[iVJ].label_text_size : ''} " id="${rndm}_labG" ><span id="${rndm}_lab" class="efb  ${valj_efb[iVJ].label_text_size}">${efb_esc_efb(valj_efb[iVJ].name)}</span><span class="efb  mx-1 text-danger" id="${rndm}_req" aria-hidden="true">${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? '*' : ''}</span></label>`
  const ttip = `<small id="${rndm}_-message" class="efb py-1 fs-7 tx ttiptext px-2" style="display:none"></small>`
  const rndm_1 = Math.random().toString(36).substr(2, 9);
  const rndm_2 = Math.random().toString(36).substr(2, 9);
  const op_3 = Math.random().toString(36).substr(2, 9);
  const op_4 = Math.random().toString(36).substr(2, 9);
  const op_5 = Math.random().toString(36).substr(2, 9);
  let ui = ''
  const vtype = (elementId == "payCheckbox" || elementId == "payRadio" || elementId == "paySelect" || elementId == "payMultiselect" || elementId == "chlRadio" || elementId == "chlCheckBox" || elementId == "imgRadio" || elementId=='trmCheckbox') ? elementId.slice(3).toLowerCase() : elementId;
  let classes = ''
  const corner = valj_efb[iVJ].hasOwnProperty('corner') ? valj_efb[iVJ].corner: 'rounded-3';
  let minlen,maxlen,temp,col;
  let hidden =  previewSate == true  && valj_efb[iVJ].hasOwnProperty('hidden') &&  valj_efb[iVJ].hidden==1 ? 'd-none' : ''
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : ''
  let ps =  elementId == "html" ? 'col-md-12' : 'col-md-12'
  if(pos[3]==""){
     if( elementId=="firstName" || elementId=="lastName" ){ ps = 'col-md-6';
     }
  }
  pos[3] = pos[3]=="" ? 'col-md-12' :  pos[3];
  genertate_ops_select_Efb =async()=>{
    const op_1 = Math.random().toString(36).substr(2, 9);
    const op_2 = Math.random().toString(36).substr(2, 9);
    const pv=0;
    const currency = valj_efb[0].hasOwnProperty('currency') ? valj_efb[0].currency:'USD';
    temp = '1';
    tp = '2';
    if(elementId=="imgRadio"){
     temp = '';
    tp = '';
    }
     optionElpush_efb(rndm, `${efb_var.text.newOption} ${temp}`, op_1, op_1 ,dataTag);
     optionElpush_efb(rndm, `${efb_var.text.newOption} ${tp}`, op_2, op_2 ,dataTag);

    optn = `
   <div class="efb  form-check  ${elementId}  ${temp} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${op_1}" data-parent="${rndm}" id="${op_1}-v">
   <input class="efb  emsFormBuilder_v form-check-input ${pay} ${valj_efb[iVJ].el_text_size} " type="${vtype}" name="${valj_efb[iVJ].id_}" value="${vtype}" id="${op_1}" data-id="${op_1}-id" data-op="${op_1}" ${previewSate != true ? 'readonly' : ''} ${disabled}>
   ${elementId!='imgRadio' ?`<label class="efb ${valj_efb[iVJ].hasOwnProperty('pholder_chl_value') ? 'col-8' :''}   ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size} hStyleOpEfb " id="${op_1}_lab">${efb_var.text.newOption} 1</label>` : fun_imgRadio_efb(op_1,'urlLin',valj_efb[iVJ])}
   ${elementId.includes('chl')!=false?`<input type="text" class="efb col ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" data-id="${valj_efb[iVJ].id_}" data-vid="" id="${valj_efb[iVJ].id_}_chl" placeholder="${efb_esc_efb(valj_efb[iVJ].pholder_chl_value)}" disabled>` :''}
   ${pay.length>2 ?`<span  class="efb col fw-bold  text-labelEfb h-d-efb hStyleOpEfb d-flex justify-content-end"><span id="${op_1}-price" class="efb efb-crrncy">${pv.toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></span>` :''}
   </div>
   <div class="efb  form-check ${elementId}  ${temp} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-parent="${rndm}" data-id="${op_2}" id="${op_2}-v">
       <input class="efb  emsFormBuilder_v form-check-input ${pay}  ${valj_efb[iVJ].el_text_size} " type="${vtype}" name="${valj_efb[iVJ].id_}" value="${vtype}" id="${op_2}" data-id="${op_2}-id" data-op="${op_2}" ${previewSate != true ? 'readonly' : ''} ${disabled}>
       ${elementId!='imgRadio' ?  `<label class="efb ${valj_efb[iVJ].hasOwnProperty('pholder_chl_value') ? 'col-8' :''}   ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size} hStyleOpEfb "  id="${op_2}_lab">${efb_var.text.newOption} 2</label>` : fun_imgRadio_efb(op_2,'urlLin',valj_efb[iVJ])}
       ${elementId.includes('chl')!=false?`<input type="text" class="efb col ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" data-id="${valj_efb[iVJ].id_}" data-vid="" id="${valj_efb[iVJ].id_}_chl" placeholder="${efb_esc_efb(valj_efb[iVJ].pholder_chl_value)}" disabled>` :''}
       ${pay.length>2 ?`<span  class="efb col fw-bold  text-labelEfb h-d-efb hStyleOpEfb d-flex justify-content-end"><span id="${op_2}-price" class="efb efb-crrncy">${pv.toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></span>` :''}
   </div>`

  }
  const aire_describedby = valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : "";
  switch (elementId) {
    case 'email':
    case 'text':
    case 'password':
    case 'tel':
    case 'url':
    case "date":
    case 'color':
    case 'number':
    case 'firstName':
    case 'lastName':
    case 'datetime-local':
    case 'postalcode':
    case 'address_line':
      const type = elementId == "firstName" || elementId == "lastName" || elementId == "postalcode" || elementId == "address_line" ? 'text' : elementId;
      // F16-F: the field's own key, else the type's token (efbA11yAcFor = Emsfb\A11y::autocomplete_for).
      const autocomplete = typeof efbA11yAcFor === 'function' ? efbA11yAcFor(elementId, valj_efb[iVJ]) : (elementId == "email" ? 'email' : elementId == "tel" ? 'tel' : elementId == "url" ? 'url' : elementId == "password" ? 'current-password' : elementId == "firstName" ? 'given-name' : elementId == "lastName" ? 'family-name' : elementId == "postalcode" ? 'postal-code' : elementId == "address_line" ? 'street-address' : 'off');
      const placeholder =  elementId != 'color'  && elementId != 'range' &&  elementId != 'date' ? `placeholder="${efb_esc_efb(valj_efb[iVJ].placeholder)}"` : '';

      if(elementId != 'date'){
        maxlen = valj_efb[iVJ].hasOwnProperty('mlen') && valj_efb[iVJ].mlen >0 ? valj_efb[iVJ].mlen :0;
        maxlen = Number(maxlen)!=0 ? `maxlength="${maxlen}"`:``;
        minlen = valj_efb[iVJ].hasOwnProperty('milen')  ? valj_efb[iVJ].milen :0;
        minlen = Number(minlen)!=0  ? `minlength="${minlen}"`:``;
        if (elementId === 'number') { // values, as on the page
          const lim = (k) => (/^-?\d+(\.\d+)?$/.test(String(valj_efb[iVJ][k] === undefined ? '' : valj_efb[iVJ][k]).trim()) ? Number(valj_efb[iVJ][k]) : null);
          maxlen = lim('mlen') ? `maxlength="${lim('mlen')}"` : '';
          minlen = lim('milen') !== null ? `minlength="${lim('milen')}"` : '';
        }
      }else{
        maxlen = valj_efb[iVJ].hasOwnProperty('mlen')  ? valj_efb[iVJ].mlen :'';
        minlen = valj_efb[iVJ].hasOwnProperty('milen')  ? valj_efb[iVJ].milen :'';
          const today = new Date();
          const dd = String(today.getDate()).padStart(2, '0');
          const mm = String(today.getMonth() + 1).padStart(2, '0');
          const yyyy = today.getFullYear();
        if(maxlen==1) {
          maxlen = `${yyyy}-${mm}-${dd}`;
        }
        if (minlen==1) {
          minlen = `${yyyy}-${mm}-${dd}`;
        }

        maxlen = Number(maxlen)!=0 && maxlen!='' ? `max="${maxlen}"`:``;
        minlen = Number(minlen)!=0 && minlen !='' ? `min="${minlen}"`:``;
      }

      classes = elementId != 'range' ? `form-control ${valj_efb[iVJ].el_border_color} ` : 'form-range';
      // F01: a masked field drops min/max length and carries the mask attributes in their place;
      // an unmasked field renders exactly as before.
      const maskEfb = efb_mask_attrs_efb(valj_efb[iVJ], elementId);
      if (maskEfb.masked) { maxlen = maskEfb.attrs; minlen = ''; classes += ' efb-ltr-in-rtl'; }
      else if (maskEfb.attrs) { minlen = `${minlen} ${maskEfb.attrs}`.trim(); }
      // F04: a number with the F04 keys is a box for typed digits and separators (twin of Calc::input_attrs()).
      const numEfb = elementId === 'number' && typeof efbNumInputAttrs === 'function' ? efbNumInputAttrs(valj_efb[iVJ]) : null;
      if (numEfb) { maxlen = numEfb.attrs; minlen = ''; }
      const typeEfb = numEfb ? 'text' : type;
      const autocompleteEfb = maskEfb.autocomplete || autocomplete;
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        <input type="${typeEfb}"   class="efb input-efb px-2 mb-0 emsFormBuilder_v w-100 ${classes} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-id="${rndm}-el" data-vid='${rndm}' data-css="${rndm}" id="${rndm}_" ${placeholder}  ${valj_efb[iVJ].value.length > 0 ? `value ="${efb_esc_efb(valj_efb[iVJ].value)}"` : ''} aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${autocompleteEfb ? `autocomplete="${autocompleteEfb}"` : ''}  ${maxlen} ${minlen} ${previewSate != true ? 'readonly' : ''} ${disabled =="disabled" ? 'readonly' :''}>
        ${desc}`
      dataTag = elementId;
      break;
    case 'hiddenField':
      // F08: on the canvas a grey bar (name, template); in the preview nothing shows (smart-tags-efb.js fills it).
      ui = typeof efbHiddenCanvas === 'function' ? efbHiddenCanvas(valj_efb[iVJ], previewSate == true) : `<div class="efb d-none" id='${rndm}-f'>`;
      if (previewSate == true) hidden = 'd-none';
      dataTag = elementId;
      break;
    case 'advdate':
      // F06: the advanced date field; the markup and the picker come from efb-calendar-ui.js (EFBCalendar.markup),
      // drawn live only in the preview (the canvas shows it read-only).
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        ${typeof efbAdvdateCanvas === 'function' ? efbAdvdateCanvas(valj_efb[iVJ], previewSate == true, `${valj_efb[iVJ].el_border_color} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color}`) : ''}
        ${desc}`
      dataTag = elementId;
      break;
    case 'pdate':
      classes = elementId != 'range' ? `form-control ${valj_efb[iVJ].el_border_color} ` : 'form-range';
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        <input type="text"   class="efb pdpF2 input-efb px-2 mb-0 emsFormBuilder_v w-100 ${classes} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${rndm}-el" data-vid='${rndm}'  id="${rndm}_" autocomplete="off"   ${valj_efb[iVJ].value.length > 0 ? `value ="${efb_esc_efb(valj_efb[iVJ].value)}"` : ''} aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''}>
        ${desc}`
      dataTag = elementId;
      typeof rating_el_pro_efb =="function" ? 0 : ui=public_pro_message()
      break;
    case 'ardate':
      classes = elementId != 'range' ? `form-control ${valj_efb[iVJ].el_border_color} ` : 'form-range';
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        <input type="text"   class="efb hijri-picker input-efb px-2 mb-0 emsFormBuilder_v w-100 ${classes}  ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${rndm}-el" data-vid='${rndm}' id="${rndm}_" autocomplete="off"   ${valj_efb[iVJ].value.length > 0 ? `value ="${efb_esc_efb(valj_efb[iVJ].value)}"` : ''} aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled =="disabled" ? 'readonly' :''}>
        ${desc}`
      dataTag = elementId;
      typeof rating_el_pro_efb =="function" ? 0 : ui=public_pro_message()
      break;
    case 'range':
        // SPLIT §6.4: a two-handle slider without the Numbers & Calculations add-on is not drawn as one handle.
        if (valj_efb[iVJ].range_mode === 'dual' && typeof efbRange2Canvas !== 'function') {
          ui = `${label}<div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" id='${rndm}-f'>${ttip}${efb_addon_needed_html_efb('AdnCLC')}${desc}`;
          dataTag = elementId;
          break;
        }
        // F04-F: a two-handle slider (calc-builder-efb.js, twin of Calc::range2_markup()).
        if (valj_efb[iVJ].range_mode === 'dual' && typeof efbRange2Canvas === 'function') {
          ui = `
          ${label}
          <div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show  "  id='${rndm}-f'>
            ${ttip}
            ${efbRange2Canvas(valj_efb[iVJ], previewSate == true)}
            ${desc}`
          dataTag = elementId;
          break;
        }
         maxlen = valj_efb[iVJ].hasOwnProperty('mlen') ? valj_efb[iVJ].mlen :100;
        minlen = valj_efb[iVJ].hasOwnProperty('milen')  ? valj_efb[iVJ].milen :0;
        // The owner's own start (0 and below too); an optional slider without one shows a dash until it is moved, as on the page.
        const ownEfb = valj_efb[iVJ].value === undefined || valj_efb[iVJ].value === null ? '' : String(valj_efb[iVJ].value);
        const startEfb = (window.EFBInline && window.EFBInline.readNumber ? window.EFBInline.readNumber(ownEfb) : ownEfb) || '';
        const dashEfb = startEfb === '' && !(valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true);
        temp = startEfb !== '' ? startEfb : Math.round((Number(maxlen)+Number(minlen))/2);
        ui = `
        ${label}
        <div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show  "  id='${rndm}-f'>
          ${ttip}
          <div class="efb slider m-0 p-2 ${valj_efb[iVJ].el_height}  ${valj_efb[iVJ].el_text_color} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" id='${rndm}-range'>
          <input type="${elementId}"  class="efb input-efb px-2 mb-0 emsFormBuilder_v w-100  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField" data-id="${rndm}-el" data-vid='${rndm}' id="${rndm}_" oninput="fun_show_val_range_efb('${rndm}')"  min="${efb_esc_efb(minlen)}" max="${efb_esc_efb(maxlen)}" value="${temp}" ${startEfb === '' ? `data-efb-untouched="1"${dashEfb ? ' aria-valuetext="–"' : ''}` : ''} aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled =="disabled" ? 'readonly' :''}>
          <p id="${rndm}_rv" class="efb mx-1 py-0 my-1 fs-6 text-darkb">${dashEfb ? '–' : temp}</p>
          </div>
          ${desc}`
        dataTag = elementId;
        break;
    case 'maps':
      ui = `
      ${label}
      <!-- ${rndm}-map -->
      ${ttip}
       ${typeof efbCreateMap !== 'function' ? efb_addon_needed_html_efb('AdnADR') : (typeof maps_os_pro_efb =="function" ? maps_os_pro_efb(previewSate, pos , rndm,iVJ) : public_pro_message())}
        ${desc}`
      dataTag = elementId;
      break;
    case 'file':
      ui = `
       ${label}
        <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
          ${ttip}
          <input type="${elementId}" class="efb  input-efb px-2 py-1 emsFormBuilder_v w-100  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_border_color}    form-control efb efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-vid='${rndm}' data-id="${rndm}-el" id="${rndm}_"  aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled =="disabled" ? 'readonly' :''}${typeof EFBUpload !== 'undefined' ? EFBUpload.attrs(valj_efb[iVJ]) : ''}>
          ${typeof EFBUpload !== 'undefined' ? EFBUpload.listMarkup(valj_efb[iVJ]) : ''}
          ${desc}`
      dataTag = elementId;
      break;
    case 'audio_recorder':
    case 'video_recorder':
    case 'screen_recorder':
      ui = `
       ${label}
        <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
          ${ttip}
          ${typeof efbRecorderWidgetHtml =="function" ? efbRecorderWidgetHtml(rndm, valj_efb[iVJ], 0) : ''}
          ${desc}`
      dataTag = elementId;
      break;
    case "textarea":
      minlen = valj_efb[iVJ].hasOwnProperty('milen') && valj_efb[iVJ].milen >0 ? valj_efb[iVJ].milen :0;
      minlen = Number(minlen)!=0 ? `minlength="${minlen}"`:``;
      { const imEfb = efb_mask_attrs_efb(valj_efb[iVJ], 'textarea'); if (imEfb.attrs) minlen = `${minlen} ${imEfb.attrs}`.trim(); } // F01-H
      if (Number(valj_efb[iVJ].mlen) > 0) minlen = `${minlen} maxlength="${Number(valj_efb[iVJ].mlen)}"`.trim(); // F03: a textarea maximum, as on the page
      // F10-C: a rich textarea, as on the page (the preview runs the editor; the canvas shows a badge).
      if (typeof efbLayoutRichAttrs === 'function') minlen = `${minlen} ${efbLayoutRichAttrs(valj_efb[iVJ])}`.trim();
      ui = `
                ${label}
                <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f' >
                ${ttip}
                <textarea  id="${rndm}_"  placeholder="${efb_esc_efb(valj_efb[iVJ].placeholder)}"  class="efb  px-2 input-efb emsFormBuilder_v form-control w-100 ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].el_border_color}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-vid='${rndm}' data-id="${rndm}-el"  value="${efb_esc_efb(valj_efb[iVJ].value)}" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} rows="5" ${previewSate != true ? 'readonly' : ''} ${disabled} ${minlen}>${text_nr_efb(efb_esc_efb(valj_efb[iVJ].value),0)}</textarea>
                ${desc}
            `
      dataTag = "textarea";
      break;
    case "mobile":
      temp = typeof create_intlTelInput_efb =="function" ?  create_intlTelInput_efb(rndm,iVJ,previewSate,corner) : public_pro_message() ;
      ui = `
                ${label}
                <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
                ${ttip}
                ${temp}
                ${desc}
            `
      dataTag = "textarea";
      break;
    case 'dadfile':
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" id='${rndm}-f'>
      ${desc}
      ${ttip}
      ${typeof dadfile_el_pro_efb =="function" ?  dadfile_el_pro_efb(previewSate, rndm,iVJ) : public_pro_message()}
      `
      dataTag = elementId;
      break;
    case 'checkbox':
    case 'radio':
    case 'payCheckbox':
    case 'payRadio':
    case 'chlCheckBox':
    case 'chlRadio':
    case 'imgRadio':
    case 'trmCheckbox':
      dataTag = elementId;
       col = valj_efb[iVJ].hasOwnProperty('op_style') && Number(valj_efb[iVJ].op_style )!=1 ? 'col-md-'+(12/Number(valj_efb[iVJ].op_style )) :''
      if (elementId == "radio" || elementId == "checkbox" || elementId == "chlRadio" || elementId == "chlCheckBox" || elementId == "imgRadio" || elementId == "trmCheckbox") pay = "";
      temp = elementId=="imgRadio" ? 'col-md-4 mx-0 px-2' :'';
      if (editState != false) {
        let tp = dataTag.toLowerCase();
        let parent = valj_efb[iVJ]
        const optns_obj = valj_efb.filter(obj => { return obj.parent === rndm });
        const currency = valj_efb[0].hasOwnProperty('currency') ? valj_efb[0].currency:'USD';
        for (const i of optns_obj) {
          let checked ="";
          if((tp.includes("radio")==true ||( tp.includes("select")==true &&  tp.includes("multi")==false))  && ( parent.value == i.id_ || (i.hasOwnProperty("id_old") && parent.value == i.id_old) )  ){ checked="checked";
          }else if((tp.includes("multi")==true || tp.includes("checkbox")==true) &&  typeof parent.value!="string" &&  parent.value.findIndex(x=>x==i.id_ || x==i.id_old)!=-1 ){checked="checked"}
          const prc = i.hasOwnProperty('price') ? Number(i.price):0;
          optn += `<div class="efb  form-check ${col} ${elementId} ${temp} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)} mt-1" data-css="${rndm}" data-parent="${efb_esc_efb(i.parent)}" data-id="${efb_esc_efb(i.id_)}" id="${efb_esc_efb(i.id_)}-v">
          <input class="efb  form-check-input emsFormBuilder_v ${pay}  ${valj_efb[iVJ].el_text_size} " data-tag="${dataTag}" data-type="${vtype}" data-vid='${rndm}' type="${vtype}" name="${efb_esc_efb(i.parent)}" value="${efb_esc_efb(i.value)}" id="${efb_esc_efb(i.id_)}" data-id="${efb_esc_efb(i.id_)}-id" data-op="${efb_esc_efb(i.id_)}"${previewSate != true ? 'readonly' : ''} ${disabled} ${checked}>
          ${elementId!='imgRadio'?` <label class="efb ${valj_efb[iVJ].hasOwnProperty('pholder_chl_value') ? 'col-8' :''}  ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size} hStyleOpEfb " id="${efb_esc_efb(i.id_)}_lab" for="${efb_esc_efb(i.id_)}">${fun_get_links_from_string_Efb(efb_esc_efb(i.value,1),true)}</label>`: fun_imgRadio_efb(i.id_,i.src,i)}
          ${elementId.includes('chl')!=false?`<input type="text" class="efb ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" data-id="${efb_esc_efb(i.id_)}" data-type="${dataTag}" data-vid="" id="${efb_esc_efb(i.id_)}_chl" placeholder="${efb_esc_efb(valj_efb[iVJ].pholder_chl_value)}"   disabled>` :''}
          ${ pay.length>2 ?`<span  class="efb col fw-bold  text-labelEfb h-d-efb hStyleOpEfb d-flex justify-content-end"><span id="${efb_esc_efb(i.id_)}-price" class="efb efb-crrncy">${prc.toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></span>` :''}
          </div>`
        }
      } else {
       const op_1 = Math.random().toString(36).substr(2, 9);
       const op_2 = Math.random().toString(36).substr(2, 9);
       const pv=0;
       const currency = valj_efb[0].hasOwnProperty('currency') ? valj_efb[0].currency:'USD';

      let t1= '1';
      let t2 = '2';
      if(elementId=="imgRadio"){
        t1 = '';
        t2 = '';
      }
       let opt_label = `${efb_var.text.newOption} ${t1}`;
       if(elementId!='trmCheckbox'){
        optionElpush_efb(rndm, `${opt_label}`, op_1, op_1 ,dataTag);
        optionElpush_efb(rndm, `${efb_var.text.newOption} ${t2}`, op_2, op_2 ,dataTag);
      }else{
        opt_label = efb_var.text.trmcn;
        // The site's privacy policy page (Settings › Privacy), else the sentence without a link (QA-2 note: it named the plugin's site).
        const pp = typeof efb_var.privacy_url === 'string' && /^https?:\/\//.test(efb_var.privacy_url) ? efb_var.privacy_url : '';
        opt_label = opt_label.replace('%1$s', pp ? "[" : '');
        opt_label = opt_label.replace('%2$s', pp ? `](${pp})` : '');
        optionElpush_efb(rndm, `${opt_label}`, op_1, op_1 ,dataTag);
        opt_label = fun_get_links_from_string_Efb(opt_label,true);
      }
       optn = `
      <div class="efb  form-check  ${elementId}  ${temp} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${op_1}" data-parent="${rndm}" id="${op_1}-v">
      <input class="efb  emsFormBuilder_v form-check-input ${pay} ${valj_efb[iVJ].el_text_size} " type="${vtype}" name="${valj_efb[iVJ].id_}" value="${vtype}" id="${op_1}" data-id="${op_1}-id" data-op="${op_1}" ${previewSate != true ? 'readonly' : ''} ${disabled}>
      ${elementId!='imgRadio' ?`<label class="efb ${valj_efb[iVJ].hasOwnProperty('pholder_chl_value') ? 'col-8' :''}   ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size} hStyleOpEfb " id="${op_1}_lab">${opt_label}</label>` : fun_imgRadio_efb(op_1,'urlLin',valj_efb[iVJ] ,false)}
      ${elementId.includes('chl')!=false?`<input type="text" class="efb col ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" data-id="${valj_efb[iVJ].id_}" data-vid="" id="${valj_efb[iVJ].id_}_chl" placeholder="${efb_esc_efb(valj_efb[iVJ].pholder_chl_value)}" disabled>` :''}
      ${pay.length>2 ?`<span  class="efb col fw-bold  text-labelEfb h-d-efb hStyleOpEfb d-flex justify-content-end"><span id="${op_1}-price" class="efb efb-crrncy">${pv.toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></span>` :''}
      </div>
     `
     if(elementId!="trmCheckbox"){
      optn += ` <div class="efb  form-check ${elementId}  ${temp} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-parent="${rndm}" data-id="${op_2}" id="${op_2}-v">
      <input class="efb  emsFormBuilder_v form-check-input ${pay}  ${valj_efb[iVJ].el_text_size} " type="${vtype}" name="${valj_efb[iVJ].id_}" value="${vtype}" id="${op_2}" data-id="${op_2}-id" data-op="${op_2}" ${previewSate != true ? 'readonly' : ''} ${disabled}>
      ${elementId!='imgRadio' ?  `<label class="efb ${valj_efb[iVJ].hasOwnProperty('pholder_chl_value') ? 'col-8' :''}   ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size} hStyleOpEfb "  id="${op_2}_lab">${efb_var.text.newOption} 2</label>` : fun_imgRadio_efb(op_2,'urlLin',valj_efb[iVJ],false)}
      ${elementId.includes('chl')!=false?`<input type="text" class="efb col ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" data-id="${valj_efb[iVJ].id_}" data-vid="" id="${valj_efb[iVJ].id_}_chl" placeholder="${efb_esc_efb(valj_efb[iVJ].pholder_chl_value)}" disabled>` :''}
      ${pay.length>2 ?`<span  class="efb col fw-bold  text-labelEfb h-d-efb hStyleOpEfb d-flex justify-content-end"><span id="${op_2}-price" class="efb efb-crrncy">${pv.toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></span>` :''}
      </div> `;
     }

      }
      temp = elementId=="imgRadio" ?  "row  justify-content-center" :"";
      // F05: "Select all", the "Other" choice and the shuffle badge on the canvas and in the preview.
      const chParts = typeof efbChoicesCanvasParts === 'function' ? efbChoicesCanvasParts(valj_efb[iVJ]) : { before: '', after: '', badge: '' };
      ui = `
      <!-- checkbox -->
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 py-0 my-0 ttEfb show"   data-id="${rndm}-el" id='${rndm}-f'>
      ${ttip}
      ${chParts.badge}
      <div class="efb  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${col!=''? 'row col-md-12' :''} ${temp} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" ${aire_describedby} id="${rndm}_options" role="${/radio/i.test(elementId) ? 'radiogroup' : 'group'}" aria-labelledby="${rndm}_labG">
        ${chParts.before}${optn}${chParts.after}
        </div>
        <div class="efb  mb-3">${desc}</div>
        <!-- end checkbox -->
        `
      break;
    case 'calc':
      // F04: the result (output + hidden value; calc-builder-efb.js draws it like Calc::calc_markup()). The preview computes it live.
      dataTag = elementId;
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" data-id="${rndm}-el" id='${rndm}-f'>
      ${ttip}
      ${typeof efbCalcCanvas === 'function' ? efbCalcCanvas(valj_efb[iVJ], previewSate == true) : efb_addon_needed_html_efb('AdnCLC')}
      <div class="efb  mb-3">${desc}</div>
      `;
      if (previewSate == true && valj_efb[iVJ].calc_show === 'hidden') hidden = 'd-none';
      break;
    case 'repeater':
      // F09: a container for the group's fields (repeater-builder-efb.js); the preview draws the rows (efbRptPreviewEls).
      dataTag = elementId;
      if (previewSate == true && typeof efbRptPreviewEls === 'function') { ui = efbRptPreviewEls(valj_efb[iVJ], desc, ttip); break; }
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show efb-rpt-cv" data-id="${rndm}-el" id='${rndm}-f'>
      ${ttip}
      ${typeof efbRptCanvas === 'function' ? efbRptCanvas(valj_efb[iVJ], previewSate == true) : `<div class="efb efb-rpt-body" data-rpt-body="${rndm}" id="${rndm}_rptbody"></div>`}
      <div class="efb  mb-3">${desc}</div>
      `;
      break;
    case 'ranking':
      // F05-G: an ordered list of the field's choices (choices-builder-efb.js draws it like the page does).
      dataTag = elementId;
      if (editState == false) {
        for (let k = 1; k <= 3; k++) { const op = Math.random().toString(36).substr(2, 9); optionElpush_efb(rndm, `${efb_var.text.newOption} ${k}`, op, op, dataTag); }
      }
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" data-id="${rndm}-el" id='${rndm}-f'>
      ${ttip}
      ${typeof efbRankingEl === 'function' ? efbRankingEl(valj_efb[iVJ], { preview: previewSate == true, formId: 0 }) : `<ol class="efb efb-rank-list" id="${rndm}_options">${valj_efb.filter(o => o.parent === rndm).map(o => `<li>${String(o.value).replace(/[<>&"]/g, '')}</li>`).join('')}</ol>`}
      <div class="efb  mb-3">${desc}</div>
      `;
      break;
    case 'switch':
      valj_efb[iVJ].on =  valj_efb[iVJ].hasOwnProperty('on') ? valj_efb[iVJ].on :efb_var.text.on
      valj_efb[iVJ].off =  valj_efb[iVJ].hasOwnProperty('off') ? valj_efb[iVJ].off :efb_var.text.off
      ui = `
      ${label}
      ${ttip}
      <div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" id ="${rndm}-f" ${aire_describedby}>
      <label class="efb fs-6" id="${rndm}_off">${efb_esc_efb(valj_efb[iVJ].off,1)}</label>
      <button type="button"  data-state="off" class="efb btn   ${valj_efb[iVJ].el_height}  btn-toggle efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-toggle="button" aria-pressed="false" data-vid='${rndm}' onclick="fun_switch_efb(this)" data-id="${rndm}-el" id="${rndm}_" ${previewSate != true ? 'disabled' : ''} ${disabled}>
        <div class="efb handle"></div>
      </button>
      <label class="efb fs-6" id="${rndm}_on">${efb_esc_efb(valj_efb[iVJ].on,1)}</label>
   <!--   <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" id ="${rndm}-f">
      <div class="efb  form-check form-switch   ${valj_efb[iVJ].el_height} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" id="${rndm}-switch">
        <input class="efb d-none emsFormBuilder_v efb-switch form-check-input efbField" type="checkbox" data-vid='${rndm}' data-id="${rndm}-el" id="${rndm}_" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${previewSate != true ? 'disabled' : ''} ${disabled}>
      </div> -->
      <div class="efb  mb-3">${desc}</div>
      `
      typeof rating_el_pro_efb =="function" ? 0 : ui=public_pro_message()
      dataTag = elementId;
      break;
    case 'esign':
      ui = `
      ${label}
      ${ttip}
      ${typeof esign_el_pro_efb =="function" ? esign_el_pro_efb(previewSate, pos , rndm,iVJ,desc) : public_pro_message()}
      `
      dataTag = elementId;
      break;
    case 'rating':
      ui = `
      ${ttip}
      ${label}
      ${typeof rating_el_pro_efb =="function" ? rating_el_pro_efb(previewSate,pos, rndm,iVJ) : public_pro_message()}
      <div class="efb  mb-3">${desc}</div>
        `
      dataTag = elementId;
      break;
    case "steps":
      dataTag = 'step';
      let del = ``;
      if (step_el_efb > 1) {
        del = `
          <button type="button" class="efb  btn btn-edit btn-sm" id="${valj_efb[iVJ].id_}"
          data-id="id1" data-bs-toggle="tooltip" title="${efb_var.text.delete}"
          onclick="show_delete_window_efb('${valj_efb[iVJ].id_}' ,${iVJ})">
          <i class="efb bi-trash text-danger"></i>
          </button>`
      }
      if (step_el_efb <= 2 || editState != false || pro_efb == true) { // the steps a form already has are always drawn
        valj_efb[0].steps = editState == false ? step_el_efb : valj_efb[0].steps;
        const clss = valj_efb[iVJ].classes!="" ? 'efb1 '+valj_efb[iVJ].classes.replace(`,`, ` `) : "";
        const sort = iVJ<3 ? 'unsortable'  : 'sortable';
        newElement += `
        <section class="efb ${sort}  row my-2  ${shwBtn} efbField stepNavEfb stepNo ${clss}" data-step="${valj_efb[iVJ].id_}" id="${valj_efb[iVJ].id_}" data-amount="${step_el_efb}" data-id="${valj_efb[iVJ].id_}" data-tag="${elementId}"${typeof efbStepBgCanvasAttrEfb === 'function' ? efbStepBgCanvasAttrEfb(iVJ) : ''}>
       <!-- <div class="efb  row my-2  ${shwBtn} efbField ${valj_efb[iVJ].classes.replace(`,`, ` `)} stepNavEfb" data-step="${valj_efb[iVJ].id_}" id="${valj_efb[iVJ].id_}" data-amount="${step_el_efb}" data-id="${valj_efb[iVJ].id_}" data-tag="${elementId}"> -->
        <h2 class="efb  col-md-10 col-sm-12 mx-2 my-0"><i class="efb  ${valj_efb[iVJ].icon} ${valj_efb[iVJ].label_text_size} ${valj_efb[iVJ].icon_color} "
        id="${valj_efb[iVJ].id_}_icon"></i> <span id="${valj_efb[iVJ].id_}_lab" class="efb  ${valj_efb[iVJ].label_text_size}  ${valj_efb[iVJ].label_text_color}  ">${efb_esc_efb(valj_efb[iVJ].name)}</span></span></h2>
        <small id="${valj_efb[iVJ].id_}-des" class="efb  form-text ${valj_efb[iVJ].message_text_color} border-bottom px-4">${efb_esc_efb(valj_efb[iVJ].message,1)}</small>
        <div class="efb  col-md-10 col-sm-12">
        <div class="efb  btn-edit-holder d-none" id="btnSetting-${valj_efb[iVJ].id_}">
        <button type="button" class="efb  btn btn-edit btn-sm BtnSideEfb" id="settingElEFb"
        data-id="id1" data-bs-toggle="tooltip" title="${efb_var.text.edit}"
        onclick="show_setting_window_efb('${valj_efb[iVJ].id_}')">
        <div class="icon-container efb"><i class="efb bi-gear-wide-connected  text-success BtnSideEfb" ></i></div>
        </button>
          ${del}
        </div>
        </div>
        <!--  </div> -->
        </section>
        `
      } else {
        efb_upgrade_prompt_efb({ feature: 'limit:steps', fallback: 'free_plus', limit: { max: 2, unit: 'steps' }, resume: { kind: 'add_step' }, origin: 'canvas' });
      }
      break;
    case 'select':
    case 'paySelect':
      if(elementId!="paySelect") pay='';
      if(editState!=false){
        const optns_obj = valj_efb.filter(obj => { return obj.parent === rndm });
        for (const i of optns_obj) {
          optn += `<option class="efb ${valj_efb[iVJ].el_text_color} emsFormBuilder_v efb" data-id="${efb_esc_efb(i.id_)}" data-op="${efb_esc_efb(i.id_)}" value="${efb_esc_efb(i.value)}" ${valj_efb[iVJ].value==i.id_ || ( i.hasOwnProperty('id_old') && valj_efb[iVJ].value==i.id_old) ? "selected" :''}>${efb_esc_efb(i.value)}</option>`
        }
      }else{
        const op_1 = Math.random().toString(36).substr(2, 9);
       const op_2 = Math.random().toString(36).substr(2, 9);
       temp = '1';
        tp = '2';
        optionElpush_efb(rndm, `${efb_var.text.newOption} ${temp}`, op_1, op_1 ,dataTag);
       optionElpush_efb(rndm, `${efb_var.text.newOption} ${tp}`, op_2, op_2 ,dataTag);
      }
      ui = `
      ${label}
      <div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show efb1  ${valj_efb[iVJ].classes.replace(`,`, ` `)}"  data-css="${rndm}"   id='${rndm}-f'  data-id="${rndm}-el" >
      ${ttip}
      <select class="efb form-select efb emsFormBuilder_v w-100 ${pay}  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_border_color}  w-100 " data-vid='${rndm}' id="${rndm}_options" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled}>
      <option selected disabled>${efb_var.text.nothingSelected}</option>
      ${optn}
      </select>
      ${desc}
      `
      dataTag = elementId;
      break;
    case 'conturyList':
    case 'country':
       optn= typeof countryList_el_pro_efb =="function"? countryList_el_pro_efb(rndm,rndm_1,op_3,op_4,editState) : "null";
      ui = `
        ${label}
        <div class="efb ${pos[3]} col-sm-12 efb  px-0 mx-0 ttEfb show efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}"  id='${rndm}-f'  data-id="${rndm}-el" >
        ${ttip}
        <select data-type="conturyList" class="efb form-select efb w-100 emsFormBuilder_v w-100 ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_border_color}  " data-vid='${rndm}' id="${rndm}_options" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled}>
        <option selected disabled>${efb_var.text.nothingSelected}</option>
        ${optn}
        </select>
        ${desc}
        `
        if (optn=="null") ui = public_pro_message();
      dataTag = elementId;
      break;
    case 'stateProvince':
    case 'statePro':
      temp=false
       optn =valj_efb.findIndex(x=>x.id_=='EC')
    if (editState==false && optn==-1) {
     if(valj_efb[iVJ].hasOwnProperty('country')==false || (valj_efb[iVJ].hasOwnProperty('country') && valj_efb[iVJ].country.length==0 ))  valj_efb[iVJ].country = "GB";
      const uk =  fun_state_of_UK(rndm,iVJ);
      for(u of uk){
      valj_efb.push(
        u
      );}
      temp=true;
    }
      optn = typeof statePrevion_el_pro_efb =="function"? statePrevion_el_pro_efb(rndm, rndm_1, temp, op_4, editState) :"null";
      ui = `
        ${label}
        <div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}"  id='${rndm}-f'  data-id="${rndm}-el" >
        ${ttip}
        <select data-type="stateProvince" class="efb form-select emsFormBuilder_v w-100 ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_border_color}  " data-vid='${rndm}' id="${rndm}_options" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled}>
        <option selected disabled>${efb_var.text.nothingSelected}</option>
        ${optn}
        </select>
        ${desc}
        `
      dataTag = elementId;
      if (optn=="null") ui = public_pro_message();
      break;
    case 'city':
    case 'cityList':
       optn =valj_efb.findIndex(x=>x.id_=='Antrim_Newtownabbey');
        temp=false
    if (editState==false && optn==-1) {
      if(valj_efb[iVJ].hasOwnProperty('country')==false || (valj_efb[iVJ].hasOwnProperty('country') && valj_efb[iVJ].country.length==0 ))  valj_efb[iVJ].country = "GB";
      if(valj_efb[iVJ].hasOwnProperty('statePov')==false || (valj_efb[iVJ].hasOwnProperty('statePov') && valj_efb[iVJ].statePov.length==0)) valj_efb[iVJ].statePov = "Antrim_Newtownabbey";
      valj_efb.push(
        {
          "id_": "Antrim_Newtownabbey",
          "dataId": "Antrim_Newtownabbey-id",
          "parent":rndm,
          "type": "option",
          "value": "Antrim and Newtownabbey",
          "id_op": "Antrim_Newtownabbey",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
        "id_": "Ards_and_North_Down",
        "dataId": "Ards_and_North_Down-id",
        "parent":rndm,
        "type": "option",
        "value": "Ards and North Down",
        "id_op": "Ards_and_North_Down",
        "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Armagh_Banbridge_Craigavon",
          "dataId": "Armagh_Banbridge_Craigavon-id",
          "parent":rndm,
          "type": "option",
          "value": "Armagh City, Banbridge and Craigavon",
          "id_op": "Armagh_Banbridge_Craigavon",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Belfast",
          "dataId": "Belfast-id",
          "parent":rndm,
          "type": "option",
          "value": "Belfast",
          "id_op": "Belfast",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Causeway_Coast_Glens",
          "dataId": "Causeway_Coast_Glens-id",
          "parent":rndm,
          "type": "option",
          "value": "Causeway Coast and Glens",
          "id_op": "Causeway_Coast_Glens",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Derry_City_Strabane",
          "dataId": "Derry_City_Strabane-id",
          "parent":rndm,
          "type": "option",
          "value": "Derry City and Strabane",
          "id_op": "Derry_City_Strabane",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Fermanagh_Omagh",
          "dataId": "Fermanagh_Omagh-id",
          "parent":rndm,
          "type": "option",
          "value": "Fermanagh and Omagh",
          "id_op": "Fermanagh_Omagh",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Lisburn_Castlereagh",
          "dataId": "Lisburn_Castlereagh-id",
          "parent":rndm,
          "type": "option",
          "value": "Lisburn and Castlereagh",
          "id_op": "Lisburn_Castlereagh",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Mid_East_Antrim",
          "dataId": "Mid_East_Antrim-id",
          "parent":rndm,
          "type": "option",
          "value": "Mid and East Antrim",
          "id_op": "Mid_East_Antrim",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Mid_Ulster",
          "dataId": "Mid_Ulster-id",
          "parent":rndm,
          "type": "option",
          "value": "Mid Ulster",
          "id_op": "Mid_Ulster",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      {
          "id_": "Newry_Mourne_Down",
          "dataId": "Newry_Mourne_Down-id",
          "parent":rndm,
          "type": "option",
          "value": "Newry, Mourne and Down",
          "id_op": "Newry_Mourne_Down",
          "step": valj_efb[iVJ].step,
          "amount": valj_efb[iVJ].amount
      },
      );
      temp=true;
    }
      optn = typeof cityList_el_pro_efb =="function"? cityList_el_pro_efb(rndm, rndm_1, temp, op_4, editState) :"null";
      ui = `
        ${label}
        <div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}"  id='${rndm}-f'  data-id="${rndm}-el" >
        ${ttip}
        <select data-type="citylist" class="efb form-select emsFormBuilder_v w-100 ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_border_color}  " data-vid='${rndm}' id="${rndm}_options" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}" ${aire_describedby} ${previewSate != true ? 'readonly' : ''} ${disabled}>
        <option selected disabled>${efb_var.text.nothingSelected}</option>
        ${optn}
        </select>
        ${desc}
        `
      dataTag = elementId;
      if (optn=="null") ui = public_pro_message();
      break;
    case 'multiselect':
    case 'payMultiselect':
      if (elementId == "multiselect") pay = "";
      dataTag = 'multiselect';
      const currency = valj_efb[0].hasOwnProperty('currency') ? valj_efb[0].currency:'USD';
      let va = ``
      let sl =``
      if (editState != false) {
        optn = `<!--opt-->`;
        const optns_obj = valj_efb.filter(obj => { return obj.parent === rndm })
        const indx_parent = valj_efb.findIndex(x => x.id_ == rndm);
        const s = valj_efb[indx_parent].value.length>0 ? true :false
        for (const i of optns_obj) {
          let c = "efb bi-square efb"
          if(s==true && valj_efb[indx_parent].value.findIndex(x=>x==i.id_)!=-1){
             c = "bi-check-square text-info efb"
             va+= efb_esc_efb(i.value)+','
             sl +=efb_esc_efb(i.id_) +' @efb!'}
          optn += `<tr class="efb  efblist ${valj_efb[indx_parent].el_text_color}  ${pay}" data-id="${rndm}" data-name="${efb_esc_efb(i.value)}" data-row="${efb_esc_efb(i.id_)}" data-state="0" data-visible="1">
          <th scope="row" class="${c}"></th><td class="efb  ms col-12">${efb_esc_efb(i.value)}</td>
          ${ pay.length>2 ?`<td class="efb ms fw-bold text-center"><span id="${efb_esc_efb(i.id_)}-price" class="efb efb-crrncy">${Number(i.price).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></td>` :''}
        </tr>  `
        }
      } else {
        optn = `
        <tr class="efb list  ${pay}" data-id="menu-${rndm}" data-name="${efb_var.text.blue}" data-row="${op_3}" data-state="0" data-visible="1">
        <th scope="row" class="efb bi-square efb"></th><td class="efb  ms col-12">${efb_var.text.blue}</td>
        ${ pay.length>2 ?`<td class="efb ms fw-bold text-center"><span id="${op_3}-price" class="efb efb-crrncy">${Number(0).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></td>` :''}
        </tr>
      <tr class="efb list  ${pay}" data-id="menu-${rndm}" data-name="${efb_var.text.Red}" data-row="${op_4}" data-state="0" data-visible="1">
        <th scope="row" class="efb bi-square efb"></th><td class="efb  ms col-12">${efb_var.text.Red}</td>
        ${ pay.length>2 ?`<td class="efb ms fw-bold text-center"><span id="${op_4}-price" class="efb efb-crrncy">${Number(0).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></td>` :''}
      </tr>
      <tr class="efb list  ${pay}" data-id="menu-${rndm}" data-name="${efb_var.text.yellow}" data-row="${op_5}" data-state="0" data-visible="1">
        <th scope="row" class="efb bi-square efb"></th><td class="efb  ms col-12">${efb_var.text.yellow}</td>
        ${ pay.length>2 ?`<td class="efb ms fw-bold text-center"><span id="${op_5}-price" class="efb efb-crrncy">${Number(0).toLocaleString(lan_name_emsFormBuilder, { style: 'currency', currency: currency })}</span></td>` :''}
      </tr>
       `
        const id = `menu-${rndm}`;
        optionElpush_efb(rndm, `${efb_var.text.blue}`, `${op_3}`, op_3 ,dataTag);
        optionElpush_efb(rndm, `${efb_var.text.Red}`, `${op_4}`, op_4 ,dataTag);
        optionElpush_efb(rndm, `${efb_var.text.yellow}`, `${op_5}`, op_5 ,dataTag);
      }

      $optn = '<!--opt-->';
      ui = `
      ${label}
      <!--multiselect-->
      <div class="efb  ${pos[3]} col-sm-12 listSelect px-0 mx-0 ttEfb show efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}"   id='${rndm}-f' data-id="${rndm}-el" >
        ${ttip}
        <div class="efb efblist  mx-0  inplist ${pay}  ${previewSate != true ? 'disabled' : ''} ${disabled}  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_border_color} bi-chevron-down" data-id="menu-${rndm}"   data-no="${efb_esc_efb(valj_efb[iVJ].maxSelect)}" data-min="${efb_esc_efb(valj_efb[iVJ].minSelect)}" data-parent="1" data-icon="1" data-select="${sl}"  data-vid='${rndm}' id="${rndm}_options" > ${va.length==0 ? efb_var.text.selectOption : va}</div>
        <div class="efb efblist mx-0  listContent shadow d-none border rounded-bottom bg-light" data-id="menu-${rndm}" data-list="menu-${rndm}">
        <table class="efb table menu-${rndm}">
         <thead class="efb efblist">
           <tr> <div class="efb searchSection efblist p-2 bg-light">
           <!-- <i class="efb efblist searchIcon  bi-search text-primary "></i> -->
               <input type="text" class="efb efblist search searchBox my-1 col-12 rounded " data-id="menu-${rndm}" data-tag="search" placeholder="🔍 ${efb_var.text.search}" onkeyup="FunSearchTableEfb('menu-${rndm}')" > </div>
         </tr> </thead>
         <tbody class="efb fs-7">
          ${optn}
         </tbody>
       </table>
      </div>
      ${desc}
       `;
      dataTag = elementId;
      break;
    case 'html':
      dataTag = elementId;
      ui = typeof html_el_pro_efb =="function" ? html_el_pro_efb(previewSate, rndm,iVJ) : public_pro_message()
      break;
    case 'yesNo':
      dataTag = elementId;
      ui = `
      ${label}
      ${ttip}
      ${typeof yesNi_el_pro_efb =="function" ? yesNi_el_pro_efb(previewSate,pos, rndm,iVJ) : public_pro_message()}
        ${desc}`;
      break;
    case 'link':
      dataTag = elementId;
      ui =typeof link_el_pro_efb =="function" ?  link_el_pro_efb (previewSate,pos, rndm,iVJ) : public_pro_message();
      break;
    case 'stripe':
      if(addons_emsFormBuilder.AdnSPF ==1){
        let sub = efb_var.text.onetime;
        let cl = `one`;
        if (valj_efb[0].hasOwnProperty('paymentmethod') && valj_efb[0].paymentmethod != 'charge') {
          const n = `${valj_efb[0].paymentmethod}ly`
          sub = efb_var.text[n];
          cl = valj_efb[0].paymentmethod;
        }
        dataTag = elementId;
        ui =typeof add_ui_stripe_efb =="function" ? add_ui_stripe_efb(rndm,cl,sub,0): public_pro_message();
        valj_efb[0].type = "payment";
        form_type_emsFormBuilder=valj_efb[0].type;
      }else{
        alert_message_efb(efb_var.text.error, efb_var.text.IMAddonP, 20 , 'danger');
        const l = valj_efb.length -1;
        valj_efb.splice(l,1);
        ui = show_pro_message_for_elm('field:stripe');
      }
      break;
        case 'paypal':
      if(addons_emsFormBuilder.AdnPAP ==1){
        let sub = efb_var.text.onetime;
        let cl = `one`;
       if (valj_efb[0].hasOwnProperty('paymentmethod') && valj_efb[0].paymentmethod != 'charge') {
        const n = `${valj_efb[0].paymentmethod}ly`
        sub = efb_var.text[n];
        cl = valj_efb[0].paymentmethod;
      }
        valj_efb[0].type = "payment";
        valj_efb[0].hasOwnProperty('getway') ?  valj_efb[0].getway='paypal' : Object.assign(valj_efb[0], {getway: 'paypal'});
        form_type_emsFormBuilder=valj_efb[0].type;
        dataTag = elementId;

        ui =typeof add_ui_paypal_efb =="function" ? add_ui_paypal_efb(rndm,cl,sub): public_pro_message();
      }else{
        dataTag = efb_var.text.IMAddonPMsg.replace('%s',`<b>${efb_var.text.paypal}</b>`) + ' '+ efb_var.text.INAddonMsg.replace('%s',`<b>${efb_var.text.paypal}</b>`).toLowerCase()
        alert_message_efb(efb_var.text.iaddon, dataTag, 20 , 'danger');
        const l = valj_efb.length -1;
        valj_efb.splice(l,1);
        ui = show_pro_message_for_elm('field:paypal');
      }
    break;
    case "persiaPay":
    case "zarinPal":
        if(  addons_emsFormBuilder.AdnPPF ==1 ){
          valj_efb[0].type = "payment";
          form_type_emsFormBuilder=valj_efb[0].type;
          dataTag = elementId;
          valj_efb[0].paymentmethod="charge"
          ui =typeof add_ui_persiaPay_efb =="function" ? add_ui_persiaPay_efb(rndm): public_pro_message();
        }else{
          alert_message_efb(efb_var.text.error, efb_var.text.IMAddonP, 20 , 'danger');
          const l = valj_efb.length -1;
          valj_efb.splice(l,1);
          ui = show_pro_message_for_elm('field:persiaPay');
        }
      break;
    case 'heading':
      dataTag = elementId;
      ui =typeof headning_el_pro_efb =="function" ?headning_el_pro_efb (rndm,pos,iVJ) :public_pro_message();
      break;
    case 'blanks':
      // F10 phase 2: the Fill in the Blanks add-on's markup (efb_render_field on the page); without it the notice.
      dataTag = elementId;
      ui = `${label}${ttip}<div class="efb ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show" id="${rndm}-f">${typeof efbBlanksCanvas === 'function' ? efbBlanksCanvas(valj_efb[iVJ], previewSate == true) : efb_addon_needed_html_efb('AdnFIB')}${desc}`;
      break;
    case 'pdfview':
      // F10 phase 2: the same markup as the page (PHP generate_pdfview_efb); the card on the canvas, the viewer in the preview.
      dataTag = elementId;
      ui = typeof efbLayoutPdfMarkup === 'function' ? efbLayoutPdfMarkup(valj_efb[iVJ], form_ID_emsFormBuilder || 0, previewSate != true) : '';
      break;
    case 'section':
      // F10-B: the same markup as the page (PHP generate_section_efb); inert on the canvas, live in the preview.
      dataTag = elementId;
      ui = typeof efbLayoutSectionMarkup === 'function' ? efbLayoutSectionMarkup(valj_efb[iVJ], form_ID_emsFormBuilder || 0, previewSate != true) : '';
      break;
    case 'booking':
      dataTag = elementId;
      break;
    case 'pointr10':
      temp =typeof pointer10_el_pro_efb =="function" ? pointer10_el_pro_efb(previewSate, classes,iVJ) :public_pro_message();
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        ${temp}
        ${desc}`
      dataTag = elementId;
      break;
    case 'pointr5':
      temp =typeof pointer5_el_pro_efb =="function" ? pointer5_el_pro_efb(previewSate, classes,iVJ) :public_pro_message();
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        ${temp}
        ${desc}`
      dataTag = elementId;
      break;
    case 'smartcr':
      temp =typeof smartcr_el_pro_efb =="function" ? smartcr_el_pro_efb(previewSate, classes,iVJ) :public_pro_message();
      ui = `
      ${label}
      <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
        ${ttip}
        ${temp}
        ${desc}`
      dataTag = elementId;
      break;
    case 'table_matrix':
        type_field_efb = elementId;
        dataTag = elementId;
         col = valj_efb[iVJ].hasOwnProperty('op_style') && Number(valj_efb[iVJ].op_style) != 1 ? 'col-md-' + (12 / Number(valj_efb[iVJ].op_style)) : ''
        if (elementId == "radio" || elementId == "checkbox" || elementId == "chlRadio" || elementId == "chlCheckBox") pay = "";
        if (editState != false) {
          optns_obj = valj_efb.filter(obj => { return obj.parent === rndm });
          for (const i of optns_obj) {
            prc = i.hasOwnProperty('price') ? Number(i.price) : 0;
            optn += `
            <!-- start r_matrix -->
            <div class="efb  col-sm-12 ${col} row my-1   t-matrix" data-id="${efb_esc_efb(i.id_)}" data-parent="${efb_esc_efb(i.parent)}" id="${efb_esc_efb(i.id_)}-v">
              <div class="efb mt-2  col-md-8 fs-6  ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size}" id="${efb_esc_efb(i.id_)}_lab">${efb_esc_efb(i.value)}</div>
              <div class="efb col-md-4  d-flex justify-content-${position_l_efb} " ${aire_describedby} id="${efb_esc_efb(i.id_)}" >
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="1"  data-id="${efb_esc_efb(i.id_)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill" data-icon="${efb_esc_efb(i.id_)}"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="2"  data-id="${efb_esc_efb(i.id_)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill" data-icon="${efb_esc_efb(i.id_)}"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="3"  data-id="${efb_esc_efb(i.id_)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill" data-icon="${efb_esc_efb(i.id_)}"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="4"  data-id="${efb_esc_efb(i.id_)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill" data-icon="${efb_esc_efb(i.id_)}"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="5"  data-id="${efb_esc_efb(i.id_)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill" data-icon="${efb_esc_efb(i.id_)}"></i></div>
                  <input type="hidden" class="efb emsFormBuilder_v" data-vid="${efb_esc_efb(i.id_)}" data-parent="${efb_esc_efb(i.parent)} data-type="rating"  id="${efb_esc_efb(i.id_)}-point-rating" >
              </div>
              <hr class="efb t-matrix my-1">
          </div>
          <!-- end r_matrix -->
            `
          }
        } else {
          const op_1 = Math.random().toString(36).substr(2, 9);
          const op_2 = Math.random().toString(36).substr(2, 9);
          const pv = 0;
          optn = `
          <div class="efb   col-sm-12 row my-1  t-matrix" data-id="${op_1}" data-parent="${rndm}" id="${op_1}-v">
              <div class="efb mt-2 col-md-8 fs-6 ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size}" id="${op_1}_lab">${efb_var.text.newOption}</div>
              <div class="efb col-md-4 d-flex justify-content-${position_l_efb} "  id="${op_1}" >
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="1"  data-id="${op_1}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="2"  data-id="${op_1}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="3"  data-id="${op_1}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="4"  data-id="${op_1}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="5"  data-id="${op_1}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <input type="hidden" data-vid="${op_1}" data-parent="${rndm} data-type="rating"  id="${op_1}-point-rating" >
              </div>
              <hr class="efb t-matrix my-1">
          </div>
          <div class="efb col-md-12    col-sm-12 row my-1  t-matrix" data-id="${op_2}" data-parent="${rndm}" id="${op_2}-v">
              <div class="efb mt-2 col-md-8 fs-6 ${valj_efb[iVJ].el_text_color}  ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].label_text_size}" id="${op_2}_lab">${efb_var.text.newOption}</div>
              <div class="efb col-md-4  d-flex justify-content-${position_l_efb} " id="${op_2}" >
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="1"  data-id="${op_2}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="2"  data-id="${op_2}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="3"  data-id="${op_2}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="4"  data-id="${op_2}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <div class="efb btn btn-secondary text-white mx-1 ${previewSate != true ? 'disabled' : ''} ${disabled}"  data-point="5"  data-id="${op_2}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
                  <input type="hidden" data-vid="${op_2}" data-parent="${rndm} data-type="rating"  id="${op_2}-point-rating" >
              </div>
              <hr class="efb t-matrix my-1">
          </div>`
          r_matrix_push_efb(rndm, efb_var.text.newOption, op_1, op_1);
          r_matrix_push_efb(rndm, efb_var.text.newOption, op_2, op_2);
        }
        ui = `
        <!-- table matrix -->
        ${label}
          <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"   data-id="${rndm}-el" id='${rndm}-f'>
            ${ttip}
            <div class="efb  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} ${col != '' ? 'row col-md-12' : ''} efb1  ${valj_efb[iVJ].classes.replace(`,`, ` `)}" id="${rndm}_options">
              ${optn}
            </div>
            <div class="efb  mb-3">${desc}</div>
          <!-- end table matrix -->
          `
        break;

    case 'prcfld':
        maxlen = valj_efb[iVJ].hasOwnProperty('mlen') && valj_efb[iVJ].mlen >0 ? valj_efb[iVJ].mlen :0;
        maxlen = Number(maxlen)!=0 ? `maxlength="${maxlen}"`:``;
        minlen = valj_efb[iVJ].hasOwnProperty('milen') && valj_efb[iVJ].milen >0 ? valj_efb[iVJ].milen :0;
        minlen = Number(minlen)!=0 ? `minlength="${minlen}"`:``;
        dataTag = valj_efb[0].hasOwnProperty('currency')==false ? 'usd' : valj_efb[0].currency;
        classes = new Intl.NumberFormat(lan_name_emsFormBuilder, { style: 'currency', currency: dataTag, currencyDisplay: 'narrowSymbol' }).formatToParts(0).find(part => part.type === 'currency').value;
        dataTag = `<span class="efb input-group-text crrncy-clss">${ classes}</span>`
        classes = `form-control ${valj_efb[iVJ].el_border_color} `;
        ui = `
        ${label}
        <div class="efb  ${pos[3]} col-sm-12 px-0 mx-0 ttEfb show"  id='${rndm}-f'>
          ${ttip}
          <div class="efb input-group m-0 p-0">
           ${efb_var.rtl==true ? '' :dataTag}
          <input type="number"   class="efb input-efb px-2 mb-0 payefb emsFormBuilder_v  ${classes} ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-id="${rndm}-el" data-vid='${rndm}' data-css="${rndm}" id="${rndm}_" placeholder="${efb_esc_efb(valj_efb[iVJ].placeholder)}"  ${valj_efb[iVJ].value.length > 0 ? `value ="${efb_esc_efb(valj_efb[iVJ].value)}"` : ''} ${aire_describedby} ${maxlen} ${minlen} ${previewSate != true ? 'readonly' : ''} ${disabled =="disabled" ? 'readonly' :''}>
          ${efb_var.rtl==true ? dataTag :''}
          </div>
          ${desc}`
        dataTag = elementId;
        break;
    case 'ttlprc':
        dataTag = elementId;
        if(valj_efb[0].hasOwnProperty('currency')==false ) Object.assign(valj_efb[0], {currency: 'USD'});
        ui = `
        ${label}
        <div class="efb  ${pos[3]} col-sm-12  pt-2 pb-1 px-0 mx-0 ttEfb show" id='${rndm}-f'>
        ${typeof add_ui_totalprice_efb =="function" ? add_ui_totalprice_efb(rndm,iVJ): public_pro_message()}
        ${desc}
        `
        form_type_emsFormBuilder=valj_efb[0].type;
      break;
    default:
      // PAY00: a framework gateway field; the same markup as the PHP renderer (efbPayCoreEfb.html).
      if (typeof efbPayIsGatewayEfb === 'function' && efbPayIsGatewayEfb(elementId)) {
        dataTag = elementId;
        ui = efbPayCanvasHtmlEfb(iVJ, rndm, previewSate);
        if (valj_efb[0].type != 'payment') valj_efb[0].type = 'payment';
        form_type_emsFormBuilder = valj_efb[0].type;
      }
      break;
  }
  const addDeleteBtnState = (formName_Efb == "login" && (valj_efb[iVJ].id_ == "emaillogin" || valj_efb[iVJ].id_ == "passwordlogin")) || (formName_Efb == "register" && (valj_efb[iVJ].id_ == "usernameRegisterEFB" || valj_efb[iVJ].id_ == "passwordRegisterEFB" || valj_efb[iVJ].id_ == "emailRegisterEFB")) ? true : false;
  if (elementId != "form" && dataTag != "step" && ((previewSate == true && elementId != 'option') || previewSate != true))
    {
    const pro_el = efb_field_is_pro_efb(valj_efb[iVJ]);
    const contorl = ` <div class="efb btn-edit-holder d-none efb" id="btnSetting-${rndm}-id">
    <button type="button" class="efb  btn btn-edit btn-sm BtnSideEfb" id="settingElEFb"  data-id="${rndm}-id" data-bs-toggle="tooltip"  title="${efb_var.text.edit}" onclick="show_setting_window_efb('${rndm}-id')">
    <div class="icon-container efb"><i class="efb bi-gear-wide-connected  text-success BtnSideEfb"></i></div>
    </button>
    <button type="button" class="efb  btn btn-edit btn-sm" id="dupElEFb-${rndm}" data-id="${rndm}-id"  data-bs-toggle="tooltip"  title="${efb_var.text.duplicate}" data-name="${efb_esc_efb(valj_efb[iVJ].name)}" onclick="show_duplicate_fun('${rndm}',this.dataset.name)">
    <i class="efb  bi-clipboard-plus text-muted"></i>
    </button>
    ${addDeleteBtnState ? '' : `<button type="button" class="efb  btn btn-edit btn-sm" id="deleteElEFb"   data-id="${rndm}-id" data-bs-toggle="tooltip"  title="${efb_var.text.delete}" onclick="show_delete_window_efb('${rndm}-id' ,${iVJ})"> <i class="efb  bi-trash text-danger"></i></button>`}
    <span class="efb  btn btn-edit btn-sm "  id="moveElEFb" onclick="move_show_efb()"><i class="efb text-dark bi-arrows-move"></i></span>
    ${typeof efbRptToolbar === 'function' ? efbRptToolbar(valj_efb[iVJ], rndm) : ''}
    `
    const proActiv = `
    <div class="efb btn-edit-holder efb d-none zindex-10-efb " id="btnSetting-${rndm}-id">
    <button type="button" class="efb btn efb pro-bg btn-pro-efb btn-sm px-2 mx-3" id="pro" data-id="${rndm}-id" data-bs-toggle="tooltip"  title="${efb_var.text.proVersion}" aria-label="${efb_var.text.upgTipFreePlus || efb_var.text.proVersion}" onclick="efb_upgrade_prompt_efb({feature:'field:${String(valj_efb[iVJ].elementId || valj_efb[iVJ].type).replace(/\W/g, '')}', fallback:'${['pdate','ardate','persiaPay'].includes(valj_efb[iVJ].type) ? 'pro' : 'free_plus'}', resume:{kind:'focus', id:'${rndm}'}, origin:'canvas', opener:this})">
    <i class="efb  bi-gem pro"> ${efb_var.text.pro}</i>`;
    endTags = previewSate == false ? `</button> </button></div></div>` : `</div></div>`
    const tagId = elementId == "firstName" || elementId == "lastName" || elementId == "address" || elementId == "address_line" || elementId == "postalcode" ? 'text' : elementId;
    const tagT = elementId =="esign" || elementId=="yesNo" || elementId=="rating" ? '' : 'def'
    // Edit mode: no mobile col class in the markup - the view engine projects the
    // active view onto the col-md-* channel (efbApplyFieldViewEfb). Preview mode:
    // mirror the published frontend, which pairs col-md-* with a col-* xs class.
    const mobileColCls = previewSate == true ? getMobileColClass(valj_efb[iVJ]) : '';
    newElement += `
    ${previewSate == false  ? `<section class="efb my-1 px-0 mx-0 ttEfb ${previewSate != true ? disabled : ""} ${previewSate == false && valj_efb[iVJ].hidden==1 ? "hidden" : ""} ${previewSate == true && (pos[1] == "col-md-12" || pos[1] == "col-md-10") ? `mx-0 px-0` : 'position-relative'} ${previewSate == true ? `${pos[0]} ${pos[1]}` : `${ps}`} row ${shwBtn} efbField ${dataTag == "step" ? 'step' : ''}" data-step="${step_el_efb}" data-amount="${amount_el_efb}" data-id="${rndm}-id" id="${rndm}" data-tag="${tagId}"  >` : ''}
    ${previewSate == false && valj_efb[iVJ].hidden==1 ? hiddenMarkEl(valj_efb[iVJ].id_) : ''}
    ${previewSate == false && typeof efbLayoutVisMark === 'function' ? efbLayoutVisMark(valj_efb[iVJ]) : ''}
    <div class="efb my-1 mx-0  ${elementId} ${tagT} ${hidden} ${previewSate == true ? disabled : ""}  ttEfb ${previewSate == true ? `${pos[0]} ${pos[1]} ${mobileColCls}` : ` row`} ${shwBtn} efbField ${dataTag == "step" ? 'step' : ''}" data-step="${step_el_efb}" data-amount="${amount_el_efb}" data-id="${rndm}-id" id="${rndm}" data-tag="${tagId}"  >
    ${(previewSate == true && elementId != 'option') || previewSate != true ? ui : ''}
    ${previewSate != true && pro_efb == false && pro_el==true ? proActiv : ''}
    ${previewSate != true ? contorl : '<!--efb.app-->'}
    ${previewSate != true && pro_efb == false && pro_el==true  ? '</div>' : ''}
    ${(previewSate == true && elementId != 'option' && elementId != "html" && elementId != "stripe" && elementId != "heading" && elementId != "section" && elementId != "pdfview" && elementId != "link" && !(elementId == 'repeater' && typeof efbRptPreviewEls === 'function')) || previewSate != true ? endTags : '</div>'}
    ${previewSate == false  ? ` </section><!--endTag EFB-->` :''}
     <!--endTag EFB-->
    `;
  } else if (dataTag == 'step' && previewSate != true) {
    if (elementId == "steps" && editState == false && pro_efb == false && Number(step_el_efb) >= 3) {
      // Not added (the plan holds two steps): a form that has more from an earlier plan keeps them.
      amount_el_efb = Number(amount_el_efb) - 1;
      step_el_efb = valj_efb.filter((r, n) => n > 0 && r && r.type == 'step').length || 1;
      valj_efb[0].steps = step_el_efb;
    } else {
      valj_efb[0].steps = step_el_efb;
    }
    if (!document.getElementById('button_group')) {
      add_buttons_zone_efb(0, 'dropZoneEFB')
      fub_shwBtns_efb();
    } else if (valj_efb[0].steps > 1) {
      fun_handle_buttons_efb(true)
      fub_shwBtns_efb();
    }
  }
  return newElement;
}

const public_pro_message= ()=>{
return `<div class="efb alert alert-danger d-flex align-items-center gap-2 py-3 px-4 rounded-2 border-0" role="alert">
  <i class="efb bi-exclamation-triangle-fill fs-5"></i>
  <div class="efb flex-grow-1">
    <strong class="efb d-block mb-1">${efb_var.text.error}</strong>
    <small class="efb d-block">${efb_var.text.tfnapca}</small>
  </div>
    </div>`
}

/* F18: shown on the canvas in place of a payment field whose plan or add-on is missing. The button
   names what it does and opens the dialog for that field (the plan, or the add-on install). */
const show_pro_message_for_elm = (feature) =>{
  if (typeof feature === 'number' || !feature) feature = 'generic';
  const need = typeof efb_feature_plan_ok_efb === 'function' && feature !== 'generic' && efb_feature_plan_ok_efb(feature) ? 'addon' : 'plan';
  const name = typeof efb_feature_label_efb === 'function' && feature !== 'generic' ? efb_feature_label_efb(feature) : '';
  const message = need === 'addon'
    ? (efb_var.text.upgAddonNeeded || '%s needs an add-on').replace('%s', name)
    : (typeof efb_feature_required_efb === 'function' && efb_feature_required_efb(feature) === 'free_plus' ? (efb_var.text.upgInFreePlus || '%s is included in Free Plus — free').replace('%s', name) : (efb_var.text.upgIsPro || '%s is a Pro feature').replace('%s', name));
  const label = efb_var.text.upgSeeOptions || 'See options';
  return `
    <div class="efb alert alert-warning d-flex align-items-center gap-2 py-3 px-4 rounded-2 border-0" role="alert">
      <i class="efb bi-gem fs-5" style="color: #ffc107;" aria-hidden="true"></i>
      <div class="efb flex-grow-1">
        <small class="efb d-block text-muted">${message}</small>
      </div>
      <button type="button" class="efb btn btn-sm btn-warning text-dark fw-bold px-3" onclick="efb_upgrade_prompt_efb({feature:'${feature}', origin:'canvas', opener:this})">
        <i class="efb bi-unlock-fill me-1" aria-hidden="true"></i>${label}
      </button>
    </div>
  `;
}

const funSetPosElEfb = (dataId, position) => {
  position = position === 'besie' ? 'beside' : position;
  const indx = valj_efb.findIndex(x => x.dataId == dataId);
  if (indx != -1) {
    valj_efb[indx].label_position = position
  }
  // Desktop-channel DOM change: skip while the mobile view is on screen,
  // the value is stored above and re-projected on the next view switch.
  if (typeof currentViewEfb !== 'undefined' && currentViewEfb === 'mobile') return;
  if (valj_efb[indx].type != "stripe"  && valj_efb[indx].type != "html") get_position_col_el(dataId, true)
  efbSyncResponsiveButtonGroupsEfb(dataId);
}

const funSetAlignElEfb = (dataId, align, element) => {
  const indx = dataId!='button_group_' && dataId!='Next_' ? valj_efb.findIndex(x => x.dataId == dataId) :0;
  if (indx == -1) { return }
  // While the mobile view is on screen a field may show an inherited mobile
  // value; only store the desktop value, the canvas is re-projected on switch.
  const deskDomEfb = typeof currentViewEfb === 'undefined' || currentViewEfb !== 'mobile';
  switch (element) {
    case 'label':
      valj_efb[indx].label_align = align
      if (deskDomEfb) document.getElementById(`${valj_efb[indx].id_}_labG`).className = alignChangerEfb(document.getElementById(`${valj_efb[indx].id_}_labG`).className, align)
      break;
    case 'description':
      valj_efb[indx].message_align = align
      if (!deskDomEfb) break;
      const elm = document.getElementById(`${valj_efb[indx].id_}-des`)
      elm.className = alignChangerElEfb(elm.className, align)
      if (align != 'justify-content-start' && elm.classList.contains('mx-4') == true) { elm.classList.remove('mx-4') }
      else if (align == 'justify-content-start' && elm.classList.contains('mx-4') == false) {
        elm.classList.add('mx-4')
      }
      break;
    case 'buttons':
      const id = valj_efb[0].steps<2 ? 'f_btn_send_efb' : 'f_button_form_np';
      const elm_ = document.getElementById(id)
      elm_.className = alignChangerElEfb(elm_.className, align)
      valj_efb[0].hasOwnProperty('btns_align') ? valj_efb[0].btns_align = align : Object.assign(valj_efb[0], { btns_align: align });
      break;
      default:
        break;
  }
  if (dataId != 'button_group_' && dataId != 'Next_') efbSyncResponsiveButtonGroupsEfb(dataId);
}

const funSetMobilePosElEfb = (dataId, position) => {
  if (!efbRequireMobileProEfb()) return;
  efbSetViewPropEfb(dataId, 'label_position', position, 'mobile');
  efbSyncResponsiveButtonGroupsEfb(dataId);
}

const funSetMobileAlignElEfb = (dataId, align, element) => {
  if (!efbRequireMobileProEfb()) return;
  efbSetViewPropEfb(dataId, element == 'label' ? 'label_align' : 'message_align', align, 'mobile');
  efbSyncResponsiveButtonGroupsEfb(dataId);
}

const loadingShow_efb = (title) => {
  return `<div class="efb modal-dialog modal-dialog-centered efb"  id="settingModalEfb_" >
 <div class="efb modal-content efb " id="settingModalEfb-sections">
     <div class="efb modal-header efb">
         <h5 class="efb modal-title fs-5" ><i class="efb bi-ui-checks mx-2 efb" id="settingModalEfb-icon"></i><span id="settingModalEfb-title">${title ? title : efb_var.text.loading} </span></h5>
     </div>
     <div class="efb modal-body efb" id="settingModalEfb-body">
         ${efbLoadingCard('',4)}
     </div>
 </div>
</div>`
}

let fun_handle_buttons_efb = (state) => {
  setTimeout(() => {
    if (state == true && document.getElementById('f_btn_send_efb').classList.contains('d-block')) {
      document.getElementById('f_btn_send_efb').classList.add('d-none');
      if (document.getElementById('f_button_form_np').classList.contains('d-none')) {
        document.getElementById('f_button_form_np').classList.remove('d-none');
        document.getElementById('f_button_form_np').classList.add('d-block');
      }
    } else if (state == false) {
      if (document.getElementById('f_button_form_np').classList.contains('d-block')) {
        document.getElementById('f_button_form_np').classList.remove('d-block');
      }
      document.getElementById('f_button_form_np').classList.add('d-none');
      if (document.getElementById('f_btn_send_efb').classList.contains('d-none')) {
        document.getElementById('f_btn_send_efb').classList.remove('d-none')
        document.getElementById('f_btn_send_efb').classList.add('d-block')
      }
    }
    valj_efb[0].button_state = state == true ? 'multi' : 'single';
  }, 50)
}

const open_whiteStudio_efb = (state) => {
const sub =lan_subdomain_wsteam_efb();
  let link = `https://${sub}whitestudio.team/document/`;
  if(efb_var.language != "fa_IR"){
  switch (state) {
    case 'mapErorr':
      link += `How-to-Install-and-Use-the-Location-Picker-(geolocation)-with-Easy-Form-Builder`
      break;
    case 'pro':
    case 'renew_pro':
      link = `https://${sub}whitestudio.team/#pricing`
      break;
    case 'publishForm':
      link = `https://www.youtube.com/watch?v=RJRe7p6yPCI`
      break;
    case 'emptyStep':
      link += `how-to-create-your-first-form-with-easy-form-builder#empty-step-alert`
      break;
    case 'notInput':
      link += `?notInputExists`
      break;
    case 'pickupByUser':
      link += `How-to-Install-and-Use-the-Location-Picker-(geolocation)-with-Easy-Form-Builder#how-to-add-a-location-picker-when-creating-form`
      break;
    case 'paymentform':
      link += `How-to-Create-a-Payment-Form-in-Easy-Form-Builder`
      break;
    case 'free_plus_guide':
      link += 'easy-form-builder-free-plus-activation-guide'
    break;
  }
}else{
  link = `https://easyformbuilder.ir/%d8%af%d8%a7%da%a9%db%8c%d9%88%d9%85%d9%86%d8%aa/`;
  switch (state) {
    case 'mapErorr':
      link += `%da%86%da%af%d9%88%d9%86%d9%87-%d8%a7%d9%86%d8%aa%d8%ae%d8%a7%d8%a8%da%af%d8%b1-%d9%85%d9%88%d9%82%d8%b9%db%8c%d8%aa-%d9%85%da%a9%d8%a7%d9%86%db%8c-%d9%85%d9%88%d9%82%d8%b9%db%8c%d8%aa-%d8%ac%d8%ba/`
      break;
    case 'pro':
    case 'renew_pro':
      link = `https://easyformbuilder.ir/#pricing`
      break;
    // F18: no Persian Free Plus guide exists; the pricing page explains both plans (was the docs index).
    case 'free_plus_guide':
      link = `https://easyformbuilder.ir/#pricing`
      break;
    case 'publishForm':
      case 'notInput':
      link += "%da%86%da%af%d9%88%d9%86%d9%87-%d9%81%d8%b1%d9%85-%d8%aa%d9%88%d8%b3%d8%b7-%d9%81%d8%b1%d9%85-%d8%b3%d8%a7%d8%b2-%d8%a2%d8%b3%d8%a7%d9%86-%d8%af%d8%b1-%d9%88%d8%b1%d8%af%d9%be%d8%b1%d8%b3-%d8%a8%d8%b3/";
      break;
    case 'emptyStep':
      link += `%DA%86%DA%AF%D9%88%D9%86%D9%87-%D9%81%D8%B1%D9%85-%D8%AA%D9%88%D8%B3%D8%B7-%D9%81%D8%B1%D9%85-%D8%B3%D8%A7%D8%B2-%D8%A2%D8%B3%D8%A7%D9%86-%D8%AF%D8%B1-%D9%88%D8%B1%D8%AF%D9%BE%D8%B1%D8%B3-%D8%A8%D8%B3/`
      break;
    case 'pickupByUser':
      link += `%da%86%da%af%d9%88%d9%86%d9%87-%d8%a7%d9%86%d8%aa%d8%ae%d8%a7%d8%a8%da%af%d8%b1-%d9%85%d9%88%d9%82%d8%b9%db%8c%d8%aa-%d9%85%da%a9%d8%a7%d9%86%db%8c-%d9%85%d9%88%d9%82%d8%b9%db%8c%d8%aa-%d8%ac%d8%ba/`
      break;
    case 'paymentform':
      link += `%da%86%da%af%d9%88%d9%86%d9%87-%d8%af%d8%b1%da%af%d8%a7%d9%87-%d9%be%d8%b1%d8%af%d8%a7%d8%ae%d8%aa-%d8%a7%db%8c%d8%b1%d8%a7%d9%86%db%8c-%d8%b1%d8%a7-%d8%a8%d9%87-%d9%81%d8%b1%d9%85-%d8%b3%d8%a7%d8%b2/`
      break;

  }
}
  window.open(link, "_blank")
}

/* F09: the phone preview is a page of its own (an iframe): when the form has a repeater group, it gets the rows'
 * runtime (repeater-efb.js, from this page's own copy) and runs it on a copy of the form, so Add / Remove work. */
function efbRptMobilePreviewScriptsEfb() {
  if (!Array.isArray(valj_efb) || !valj_efb.some((r) => r && r.type == 'repeater')) return '';
  const js = Array.from(document.querySelectorAll('script[src]')).map((x) => x.src).find((u) => /\/repeater-efb\.js(\?|$)/.test(u));
  const css = Array.from(document.querySelectorAll('link[rel="stylesheet"][href]')).map((x) => x.href).find((u) => /\/repeater-efb\.css(\?|$)/.test(u));
  if (!js || !/^https?:\/\//.test(js)) return '';
  const fid = typeof efb_builder_preview_form_id_efb === 'function' ? efb_builder_preview_form_id_efb() : 0;
  const rows = JSON.stringify(valj_efb).replace(/</g, '\\u003c');
  return `${css && /^https?:\/\//.test(css) ? `<link rel="stylesheet" href="${css.replace(/"/g, '%22')}">` : ''}<script src="${js.replace(/"/g, '%22')}"></script>`
    + `<script>try{EFBRepeater.isolate(${Number(fid)},${rows});EFBRepeater.init();EFBRepeater.ready();}catch(e){}</script>`;
}
/* BUG-03 row 370 (B4): the mobile preview's frame had no stylesheet at all (the form drew unstyled), printed the text
   "handle_navbtn_efb(…)" in its page (a script with no opening tag) and had no viewport, direction or language. It is a
   whole page now: the form's stylesheets of this screen (the plugin's own <link>s and the form's <style>s), a phone's
   viewport, the screen's direction and language. (No control of the builder opens it today: its Mobile button shows
   the canvas in a phone's width.) */
function efbMobilePreviewDocEfb(content, btns) {
  const esc = (v) => String(v).replace(/"/g, '%22');
  const links = Array.from(document.querySelectorAll('link[rel="stylesheet"][href]')).map((l) => l.href).filter((u) => /\/easy-form-builder\//.test(u) && /^https?:\/\//.test(u));
  const styles = Array.from(document.querySelectorAll('style')).filter((st) => /\befb\b|efb-|emsfb/i.test(st.id || '') || /\.efb\b/.test(st.textContent || '')).map((st) => st.outerHTML);
  const rtl = Number(efb_var && efb_var.rtl) === 1;
  const lang = String((efb_var && efb_var.language) || 'en_US').replace('_', '-');
  return `<!doctype html><html lang="${esc(lang)}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">`
    + links.map((u) => `<link rel="stylesheet" href="${esc(u)}">`).join('') + styles.join('')
    + `<script>var valj_efb = ${JSON.stringify(valj_efb).replace(/</g, '\\u003c')};</script></head>`
    + `<body class="efb${rtl ? ' rtl' : ''}">${content}${btns}${efbRptMobilePreviewScriptsEfb()}</body></html>`;
}
function ReadyElForViewEfb(content) {
  setTimeout(() => {
    const t = valj_efb[0].steps == 1 ? 0 : 1;
    const btns = add_buttons_zone_efb(t, 'preview')
    const html = efbMobilePreviewDocEfb(content, btns);
    let iframe = document.createElement('iframe');
    iframe.id = `efbMobileView`;
    iframe.title = efbSbTextEfb('mobilePreview', 'Mobile Preview');
    // srcdoc: the page's address is this screen's, so its stylesheets load (a data: URL kept no "#" problem either).
    iframe.srcdoc = html;
    document.getElementById('parentMobileView-efb').innerHTML = "";
    document.getElementById('parentMobileView-efb').appendChild(iframe)
  }, 1000)
}

function timeOutCaptcha() {
  const id = valj_efb[0].steps > 1 ? 'next_efb' : 'btn_send_efb'
  document.getElementById(id).classList.add('disabled');
  alert_message_efb(efb_var.text.error, efb_var.text.errorVerifyingRecaptcha, 7, 'warning');
}

async function fun_validation_efb() {
  let offsetw = offset_view_efb();
  const defaultMsg = efb_var.text.enterTheValueThisField;
  let state = true;
  let idi = "null";
  for (let row in valj_efb) {
    let s =  get_row_sendback_by_id_efb(valj_efb[row].id_);
    // F01: a masked field holding an invalid value stops the step, as on the public page.
    if (row > 1 && current_s_efb == valj_efb[row].step && typeof valj_efb[row].mask_preset === 'string' && valj_efb[row].mask_preset !== '') {
      const mEl = document.getElementById(`${valj_efb[row].id_}_`);
      const mfd = mEl ? efb_mask_preview_fd_efb(mEl) : null;
      if (mfd && String(mEl.value).trim() !== '') {
        const mr = EfbMasks.fieldCheck(mfd, mEl.value);
        if (!mr.ok) {
          efb_mask_preview_error_efb(mEl, mr.code, mfd);
          if (state == true) { state = false; idi = valj_efb[row].id_ }
          continue;
        }
      }
    }
    if (row > 1 && valj_efb[row].required == true && current_s_efb == valj_efb[row].step && valj_efb[row].type != "chlCheckBox") {
      const id = fun_el_select_in_efb(valj_efb[row].type) == false ? `${valj_efb[row].id_}_` : `${valj_efb[row].id_}_options`;
      let el =document.getElementById(`${valj_efb[row].id_}_-message`);
      if (valj_efb[row].type=='file' || valj_efb[row].type=='dadfile' || valj_efb[row].type=='audio_recorder' || valj_efb[row].type=='video_recorder' || valj_efb[row].type=='screen_recorder'){
        let r=files_emsFormBuilder.findIndex(x => x.id_ == valj_efb[row].id_);
        s = files_emsFormBuilder[r].hasOwnProperty('state') && Number(files_emsFormBuilder[r].state)==0 || r==-1 ? -1 :1;
      }
      if (s == -1) {
        if (state == true) { state = false; idi = valj_efb[row].id_ }
        const id = fun_el_select_in_efb(valj_efb[row].type) == false ? `${valj_efb[row].id_}_` : `${valj_efb[row].id_}_options`;
        if(Number(offsetw)<525 && window.matchMedia("(max-width: 480px)").matches==0){
          el.classList.add('unpx');
        }
        // Use custom required message if set, otherwise use default
        const fieldMsg = valj_efb[row].hasOwnProperty('customRequiredMsg') && valj_efb[row].customRequiredMsg.length > 0 ? efb_esc_efb(valj_efb[row].customRequiredMsg) : defaultMsg;
        const msg = Number(offsetw)<380 && window.matchMedia("(max-width: 480px)").matches==0 ? `<div class="efb fs-5 nmsgefb bi-exclamation-diamond-fill" data-m="${fieldMsg}" onclick="alert_message_efb(efb_esc_efb(this.dataset.m),'',10,'danger')"></div>` : fieldMsg;
        el.innerHTML = msg;
        el.style.display='block';
        if (type_validate_efb(valj_efb[row].type) == true) {
          document.getElementById(id).className = colorBorderChangerEfb(document.getElementById(id).className, "border-danger");}
      } else {
        idi = valj_efb[row].id_;
        el.innerHTML = "";
        el.style.display='none';
        if (type_validate_efb(valj_efb[row].type) == true) document.getElementById(id).className = colorBorderChangerEfb(document.getElementById(id).className, "border-success");
        const v = sendBack_emsFormBuilder_pub.length>0 && valj_efb[row].type == "multiselect" && sendBack_emsFormBuilder_pub[s].hasOwnProperty('value') ? sendBack_emsFormBuilder_pub[s].value.split("@efb!") :"";
        if ((valj_efb[row].type == "multiselect" || valj_efb[row].type == "payMultiselect") && (v.length - 1) < valj_efb[row].minSelect) {
          document.getElementById(id).className = colorBorderChangerEfb(document.getElementById(id).className, "border-danger");
          el.innerHTML = efb_var.text.minSelect + " " + valj_efb[row].minSelect
          el.style.display='block';
          if (state == true) { state = false; idi = valj_efb[row].id_ }
        }
      }
    }else if (row > 1 && valj_efb[row].type == "chlCheckBox" && current_s_efb == valj_efb[row].step){
      for(let em of sendBack_emsFormBuilder_pub){
        if(em.type=="chlCheckBox" && em.id_==valj_efb[row].id_ && em.qty.length=="")
        {
          const vd = em.id_ob+"_chl";
          document.getElementById(vd).classList.add('bg-danger');
          state = false;
          idi = valj_efb[row].id_;
        }
      }
      if (state == false) {
          // Use custom required message if set, otherwise use default
          const chlFieldMsg = valj_efb[row].hasOwnProperty('customRequiredMsg') && valj_efb[row].customRequiredMsg.length > 0 ? efb_esc_efb(valj_efb[row].customRequiredMsg) : defaultMsg;
          noti_message_efb(chlFieldMsg, 'danger' , `step-${current_s_efb}-efb-msg` );
      }
    }
  }

  if (state===false && idi != "null") {
    if(typeof smoothy_scroll_postion_efb === 'function'){
      smoothy_scroll_postion_efb(idi)
    }else{
      document.getElementById(idi).scrollIntoView({behavior: "smooth", block: "center", inline: "center"});
    }
  }
  return state
}

function addStyleColorBodyEfb(t, c, type, id) {
  let ttype = "text";
  if(id==-1){
    ttype =type;
  }else{
    ttype = valj_efb[id].type
  }
  let v = `.${t}{color:${c}!important;}`
  let tag = "";
  switch (ttype) {
    case 'textarea':
      tag = "textarea"
      break;
    case 'text':
    case 'password':
    case 'email':
    case 'number':
    case 'image':
    case 'date':
    case 'tel':
    case 'url':
    case 'range':
    case 'color':
    case 'checkbox':
    case 'radiobutton':
    case 'prcfld':
      tag = "input"
      break;
    case 'btn':
      tag = "btn"
      break;
    default:
      tag = ""
      break;
  }
  c=c[0]!="#" ? "#"+c : c
  efb_add_costum_color(t, c ,v , type)
}

function efb_add_costum_color(t, c, v, type){
  let n =''
  c=c[0]!="#" ? "#"+c : c
  if (type == "text") {       n=`${type}-${t}`;         v = `.${n}{color:${c}!important;}` }
  else if (type == "icon") {  n=`text-${t}`;            v = `.${n}{color:${c}!important;}` }
  else if (type == "border") {n=`${type}-${t}`;         v = `.${n}{border-color:${c}!important;}` }
  else if (type == "bg") {    n=`${type}-${t}`;         v = `.${n}{background-color:${c}!important;}` }
  else if (type == "btn") {   n=`${type}-${t}`;         v = `.${n}{background-color:${c}!important;}` }
  document.body.appendChild(Object.assign(document.createElement("style"), { textContent: `${v}` }))
  return n;
}

/**
 * Apply checked color to radio/checkbox elements
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applyCheckedColorEfb(parentId, color) {
  color = color[0] !== "#" ? "#" + color : color;
  const styleId = `efb-checked-color-${parentId}`;

  // Remove existing style if present
  const existingStyle = document.getElementById(styleId);
  if (existingStyle) {
    existingStyle.remove();
  }

  // Create CSS with maximum specificity using attribute selectors for IDs (to handle IDs starting with numbers)
  const css = `
    input.efb.form-check-input[data-vid="${parentId}"]:checked,
    input.efb.form-check-input[data-vid="${parentId}"]:checked[type=checkbox],
    input.efb.form-check-input[data-vid="${parentId}"]:checked[type=radio],
    [data-css="${parentId}"] input.efb.form-check-input:checked,
    [data-css="${parentId}"] input.efb.form-check-input:checked[type=checkbox],
    [data-css="${parentId}"] input.efb.form-check-input:checked[type=radio],
    [data-parent="${parentId}"] input.efb.form-check-input:checked,
    [data-parent="${parentId}"] input.efb.form-check-input:checked[type=checkbox],
    [data-parent="${parentId}"] input.efb.form-check-input:checked[type=radio],
    [id="${parentId}_options"] input.efb.form-check-input:checked,
    [id="${parentId}_options"] input.efb.form-check-input:checked[type=checkbox],
    [id="${parentId}_options"] input.efb.form-check-input:checked[type=radio] {
      background-color: ${color} !important;
      border-color: ${color} !important;
    }
  `;

  const styleEl = document.createElement("style");
  styleEl.id = styleId;
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // Also apply directly to elements for immediate effect (with delay for DOM readiness)
  setTimeout(() => {
    applyCheckedColorDirectEfb(parentId, color);
  }, 100);

  // Also try after longer delay for async loaded elements
  setTimeout(() => {
    applyCheckedColorDirectEfb(parentId, color);
  }, 500);
}

/**
 * Apply checked color directly to elements via inline style
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applyCheckedColorDirectEfb(parentId, color) {
  // Find all checkboxes/radios with this parent
  // Use attribute selectors instead of #id to avoid issues with IDs starting with numbers
  const selectors = [
    `input.form-check-input[data-vid="${parentId}"]`,
    `[data-css="${parentId}"] input.form-check-input`,
    `[data-parent="${parentId}"] input.form-check-input`,
    `[id="${parentId}_options"] input.form-check-input`
  ];

  let totalFound = 0;
  selectors.forEach(selector => {
    try {
      const inputs = document.querySelectorAll(selector);
      totalFound += inputs.length;
      inputs.forEach(input => {
        // Store the color in a data attribute
        input.dataset.checkedColor = color;

        // Remove old listener if exists
        if (input._efbCheckedColorHandler) {
          input.removeEventListener('change', input._efbCheckedColorHandler);
        }

        // Add change listener to apply color when checked
        input._efbCheckedColorHandler = function() {
          updateCheckedColorStyleEfb(this);
        };
        input.addEventListener('change', input._efbCheckedColorHandler);

        // Apply immediately if already checked
        updateCheckedColorStyleEfb(input);
      });
    } catch (e) {
    }
  });

}

/**
 * Update inline style based on checked state
 * @param {HTMLInputElement} input - The input element
 */
function updateCheckedColorStyleEfb(input) {
  const color = input.dataset.checkedColor;
  if (!color) {
    return;
  }



  if (input.checked) {
    input.style.setProperty('background-color', color, 'important');
    input.style.setProperty('border-color', color, 'important');

  } else {
    input.style.removeProperty('background-color');
    input.style.removeProperty('border-color');
  }
}

/**
 * Apply range thumb color to range slider elements
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applyRangeThumbColorEfb(parentId, color) {
  color = color[0] !== "#" ? "#" + color : color;
  const styleId = `efb-range-thumb-color-${parentId}`;

  // Remove existing style if present
  const existingStyle = document.getElementById(styleId);
  if (existingStyle) {
    existingStyle.remove();
  }

  // Create CSS for range thumb with vendor prefixes - using multiple selectors for compatibility
  const css = `
    input[type="range"][data-vid="${parentId}"]::-webkit-slider-thumb,
    [data-vid="${parentId}"] input[type="range"]::-webkit-slider-thumb,
    [id="${parentId}-range"] input[type="range"]::-webkit-slider-thumb,
    [data-css="${parentId}"] input[type="range"]::-webkit-slider-thumb,
    [data-css="${parentId}"] .efb.form-range::-webkit-slider-thumb {
      background-color: ${color} !important;
    }
    input[type="range"][data-vid="${parentId}"]::-moz-range-thumb,
    [data-vid="${parentId}"] input[type="range"]::-moz-range-thumb,
    [id="${parentId}-range"] input[type="range"]::-moz-range-thumb,
    [data-css="${parentId}"] input[type="range"]::-moz-range-thumb,
    [data-css="${parentId}"] .efb.form-range::-moz-range-thumb {
      background-color: ${color} !important;
    }
    input[type="range"][data-vid="${parentId}"]::-ms-thumb,
    [data-vid="${parentId}"] input[type="range"]::-ms-thumb,
    [id="${parentId}-range"] input[type="range"]::-ms-thumb,
    [data-css="${parentId}"] input[type="range"]::-ms-thumb,
    [data-css="${parentId}"] .efb.form-range::-ms-thumb {
      background-color: ${color} !important;
    }
  `;

  const styleEl = document.createElement("style");
  styleEl.id = styleId;
  styleEl.textContent = css;
  document.head.appendChild(styleEl);
}

/**
 * Apply range value text color
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applyRangeValueColorEfb(parentId, color) {
  color = color[0] !== "#" ? "#" + color : color;

  // Find the range value element and apply color directly
  const valueEl = document.getElementById(`${parentId}_rv`);
  if (valueEl) {
    valueEl.style.setProperty('color', color, 'important');
  }

  // Also create a style tag for consistency
  const styleId = `efb-range-value-color-${parentId}`;
  const existingStyle = document.getElementById(styleId);
  if (existingStyle) {
    existingStyle.remove();
  }

  const css = `
    [id="${parentId}_rv"] {
      color: ${color} !important;
    }
  `;

  const styleEl = document.createElement("style");
  styleEl.id = styleId;
  styleEl.textContent = css;
  document.head.appendChild(styleEl);
}

/**
 * Apply switch on color
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applySwitchOnColorEfb(parentId, color) {
  color = color[0] !== "#" ? "#" + color : color;

  // Find the switch button element and apply color directly when active
  const switchBtn = document.querySelector(`[id="${parentId}"] .btn-toggle`);
  if (switchBtn && switchBtn.classList.contains('active')) {
    switchBtn.style.setProperty('background-color', color, 'important');
    switchBtn.style.setProperty('border-color', color, 'important');
  }

  // Create a style tag for the active state
  const styleId = `efb-switch-on-color-${parentId}`;
  const existingStyle = document.getElementById(styleId);
  if (existingStyle) {
    existingStyle.remove();
  }

  const css = `
    [id="${parentId}"] .efb.btn-toggle.active {
      background-color: ${color} !important;
      border-color: ${color} !important;
    }
  `;

  const styleEl = document.createElement("style");
  styleEl.id = styleId;
  styleEl.textContent = css;
  document.head.appendChild(styleEl);
}

/**
 * Apply switch handle color
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applySwitchHandleColorEfb(parentId, color) {
  color = color[0] !== "#" ? "#" + color : color;

  // Find the switch handle element and apply color directly
  const handleEl = document.querySelector(`[id="${parentId}"] .btn-toggle > .handle`);
  if (handleEl) {
    handleEl.style.setProperty('background-color', color, 'important');
  }

  // Create a style tag for the handle
  const styleId = `efb-switch-handle-color-${parentId}`;
  const existingStyle = document.getElementById(styleId);
  if (existingStyle) {
    existingStyle.remove();
  }

  const css = `
    [id="${parentId}"] .efb.btn-toggle > .handle {
      background-color: ${color} !important;
    }
  `;

  const styleEl = document.createElement("style");
  styleEl.id = styleId;
  styleEl.textContent = css;
  document.head.appendChild(styleEl);
}

/**
 * Apply switch off color
 * @param {string} parentId - The parent element ID
 * @param {string} color - The hex color value
 */
function applySwitchOffColorEfb(parentId, color) {
  color = color[0] !== "#" ? "#" + color : color;

  // Find the switch button element and apply color directly when not active
  const switchBtn = document.querySelector(`[id="${parentId}"] .btn-toggle`);
  if (switchBtn && !switchBtn.classList.contains('active')) {
    switchBtn.style.setProperty('background-color', color, 'important');
    switchBtn.style.setProperty('border-color', color, 'important');
  }

  // Create a style tag for the off state
  const styleId = `efb-switch-off-color-${parentId}`;
  const existingStyle = document.getElementById(styleId);
  if (existingStyle) {
    existingStyle.remove();
  }

  const css = `
    [id="${parentId}"] .efb.btn-toggle:not(.active) {
      background-color: ${color} !important;
      border-color: ${color} !important;
    }
  `;

  const styleEl = document.createElement("style");
  styleEl.id = styleId;
  styleEl.textContent = css;
  document.head.appendChild(styleEl);
}

/**
 * Initialize checked colors for all radio/checkbox elements on form load
 */
function initCheckedColorsEfb() {
  if (typeof valj_efb === 'undefined') return;

  const radioCheckboxTypes = ['radio', 'checkbox', 'payRadio', 'payCheckbox', 'chlRadio', 'chlCheckBox', 'trmCheckbox'];

  valj_efb.forEach((item, index) => {
    if (radioCheckboxTypes.includes(item.type) && item.hasOwnProperty('checked_color') && item.checked_color) {
      applyCheckedColorEfb(item.id_, item.checked_color);
    }
  });
}

function fun_addStyle_costumize_efb(val, key, indexVJ) {
  // Handle range_thumb_color for range elements
  if (key === 'range_thumb_color' && val && val.length > 0) {
    applyRangeThumbColorEfb(valj_efb[indexVJ].id_, val);
    return;
  }

  // Handle range_value_color for range elements
  if (key === 'range_value_color' && val && val.length > 0) {
    applyRangeValueColorEfb(valj_efb[indexVJ].id_, val);
    return;
  }

  // Handle switch_on_color for switch elements
  if (key === 'switch_on_color' && val && val.length > 0) {
    applySwitchOnColorEfb(valj_efb[indexVJ].id_, val);
    return;
  }

  // Handle switch_handle_color for switch elements
  if (key === 'switch_handle_color' && val && val.length > 0) {
    applySwitchHandleColorEfb(valj_efb[indexVJ].id_, val);
    return;
  }

  // Handle switch_off_color for switch elements
  if (key === 'switch_off_color' && val && val.length > 0) {
    applySwitchOffColorEfb(valj_efb[indexVJ].id_, val);
    return;
  }

  if (key === 'checked_color' && val && val.length > 0) {
    applyCheckedColorEfb(valj_efb[indexVJ].id_, val);
    return;
  }

  if (val.toString().includes('colorDEfb')) {
    let type = ""
    let color = ""
    switch (key.toString()) {
      case 'button_color': type = "btn"; color = valj_efb[indexVJ].style_btn_color ? valj_efb[indexVJ].style_btn_color : ''; break;
      case 'icon_color': type = "icon"; color = valj_efb[indexVJ].style_icon_color ? valj_efb[indexVJ].style_icon_color : ''; break;
      case 'el_text_color': type = "text"; color = valj_efb[indexVJ].style_el_text_color ? valj_efb[indexVJ].style_el_text_color : ''; break;
      case 'label_text_color': type = "text"; color = valj_efb[indexVJ].style_label_color ? valj_efb[indexVJ].style_label_color : ''; break;
      case 'message_text_color': type = "text"; color = valj_efb[indexVJ].style_message_text_color ? valj_efb[indexVJ].style_message_text_color : ''; break;
      case 'el_border_color': type = "border"; color = valj_efb[indexVJ].style_border_color ? valj_efb[indexVJ].style_border_color : ''; break;
      case 'clrdoneTitleEfb': type = "text"; color = valj_efb[indexVJ].clrdoneTitleEfb ? valj_efb[indexVJ].clrdoneTitleEfb.slice(-7) : ''; break;
      case 'clrdoniconEfb': type = "text"; color = valj_efb[indexVJ].clrdoniconEfb ? valj_efb[indexVJ].clrdoniconEfb.slice(-7) : ''; break;
      case 'clrdoneMessageEfb': type = "text"; color = valj_efb[indexVJ].clrdoneMessageEfb ? valj_efb[indexVJ].clrdoneMessageEfb.slice(-7) : ''; break;
      case 'prg_bar_color': type = "btn"; color = valj_efb[0].prg_bar_color ? valj_efb[indexVJ].prg_bar_color.slice(-7) : ''; indexVJ=-1; break;
    }
    if (color != "") addStyleColorBodyEfb((`colorDEfb-${color.slice(1)}`), color.length>6 ? color.slice(-6) : color, type, indexVJ);
  }
}

function send_data_efb() {
  if (state_efb != "run") {
    const cp = funTnxEfb('DemoCode-220201')
    document.getElementById('efb-final-step').innerHTML = cp
  } else {
    endMessage_emsFormBuilder_view()
  }
}

/* F16 phase 2 (H): the field types that can show a floating label, as Formbuilder::FLOAT_TYPES_EFB. */
const efbFloatTypesEfb = ['text', 'email', 'url', 'password', 'number', 'tel', 'firstName', 'lastName', 'postalcode', 'address_line'];
function efbFloatLabelEfb(row) {
  if (!(!!row && row.label_position === 'float' && efbFloatTypesEfb.includes(row.type) && String(row.hflabel) !== '1' && !(row.icon_input && String(row.icon_input).trim() !== ''))) return false;
  // P2 review B20-B22 (as Formbuilder::float_label_efb): a prefix / suffix, help text above the box or a label hidden on phones keep the label above.
  if (['prefix', 'suffix'].some((k) => row[k] != null && String(row[k]).trim() !== '')) return false;
  if (row.message_place === 'above' && String(row.message || '').replace(/<[^>]*>/g, '').trim() !== '') return false;
  const r0 = typeof valj_efb !== 'undefined' && valj_efb[0] ? valj_efb[0] : {};
  const pro = typeof efbHasMobileProAccessEfb === 'function' ? efbHasMobileProAccessEfb() : false;
  return !(pro && (Number(row.mobile_hflabel) === 1 || Number(r0.global_mobile_hflabel) === 1));
}
function get_position_col_el(dataId, state) {
  const indx = valj_efb.findIndex(x => x.dataId == dataId);
  let el_parent = document.querySelector(`section[id="${valj_efb[indx].id_}"]`) || document.getElementById(valj_efb[indx].id_) || "null";
  let el_label = document.getElementById(`${valj_efb[indx].id_}_labG`) ?? "null";
  let el_input = document.getElementById(`${valj_efb[indx].id_}-f`) ?? "null";
  let parent_col = ``;
  let label_col = `col-md-12`;
  let input_col = `col-md-12`;
  let parent_row = '';
  const size = valj_efb[indx].hasOwnProperty("size")? Number(valj_efb[indx].size)  : 100
  switch (size) {
    case 100:
      parent_col = 'col-md-12';
      label_col = `col-md-3`;
      input_col = `col-md-9`;
      break;
    case 92:
      parent_col = 'col-md-11'
      label_col = `col-md-2`;
      input_col = `col-md-10`;
      break;
    case 80:
    case 83:
      parent_col = 'col-md-10'
      label_col = `col-md-2`;
      input_col = `col-md-10`;
      break;
    case 75:
      parent_col = 'col-md-9'
      label_col = `col-md-2`;
      input_col = `col-md-10`;
      break;
    case 67:
      parent_col = 'col-md-8'
      label_col = `col-md-3`;
      input_col = `col-md-9`;
      break;
    case 58:
      parent_col = 'col-md-7'
      label_col = `col-md-3`;
      input_col = `col-md-9`;
      break;
    case 50:
      parent_col = 'col-md-6'
      label_col = `col-md-3`;
      input_col = `col-md-9`;
      break;
    case 42:
      parent_col = 'col-md-5'
      label_col = `col-md-3`;
      input_col = `col-md-9`;
      break;
    case 33:
      parent_col = 'col-md-4'
      label_col = `col-md-4`;
      input_col = `col-md-8`;
      break;
    case 25:
      parent_col = 'col-md-3'
      label_col = `col-md-4`;
      input_col = `col-md-8`;
      break;
    case 17:
      parent_col = 'col-md-2'
      label_col = `col-md-4`;
      input_col = `col-md-8`;
      break;
    case 8:
      parent_col = 'col-md-1'
      label_col = `col-md-5`;
      input_col = `col-md-5`;
      break;
  }
  if (valj_efb[indx].label_position == "up" || valj_efb[indx].label_position == "float") {
    label_col = `col-md-12`;
    input_col = `col-md-12`;
    // F16 phase 2 (H): a floating label (text-like fields; the same rule as Formbuilder::float_label_efb).
    if (efbFloatLabelEfb(valj_efb[indx])) parent_row = 'efb-float';
    if (state == true && el_parent != "null") el_parent.classList.toggle('efb-float', parent_row === 'efb-float');
  } else {
    if (state == true && el_parent != "null") el_parent.classList.remove('efb-float');
    parent_row = 'row';
    if (state == true) {
    }
  }
  if (state == true) {
    el_parent.classList = colMdChangerEfb(el_parent.className, parent_col);
   if(el_input!="null") el_input.classList = colMdChangerEfb(el_input.className, input_col);
   if(el_label!="null") el_label.classList = colMdChangerEfb(el_label.className, label_col);
  }
  return [parent_row, parent_col, label_col, input_col]
}

/* ============================================================================
 * Responsive view engine (Desktop / Mobile builder preview)
 * ----------------------------------------------------------------------------
 * See docs/responsive-mobile-view.md for the full contract.
 *
 * The canvas is always rendered through the col-md-* class channel (the admin
 * viewport is wide, so those rules are active even inside the narrow phone
 * frame). switchViewEfb() re-renders every field and then *projects* the
 * active view's values onto that channel via efbApplyFieldViewEfb().
 *
 * All programmatic changes to a responsive property - the settings UI today,
 * AI prompt commands tomorrow - must go through efbSetViewPropEfb().
 * ==========================================================================*/

// Logical responsive property -> storage key on valj_efb items, per view.
const efbViewPropMapEfb = {
  desktop: {
    size: 'size',
    label_position: 'label_position',
    label_text_size: 'label_text_size',
    label_align: 'label_align',
    message_align: 'message_align',
    op_style: 'op_style'
  },
  mobile: {
    size: 'mobile_size',
    label_position: 'mobile_label_position',
    label_text_size: 'mobile_label_text_size',
    label_align: 'mobile_label_align',
    message_align: 'mobile_message_align',
    op_style: 'mobile_op_style'
  }
};

// Fallbacks when a mobile_* key is absent. 'inherit' = use the desktop value;
// fixed values mirror what the published frontend does below 768px.
const efbMobilePropDefaultsEfb = {
  size: 100,
  label_position: 'up',
  label_text_size: 'inherit',
  label_align: 'inherit',
  message_align: 'inherit',
  op_style: '1'
};

// Effective value of a responsive property for a view (fallbacks included).
function efbGetViewPropEfb(item, propKey, view) {
  view = view === 'mobile' ? 'mobile' : 'desktop';
  if (!item || !efbViewPropMapEfb[view].hasOwnProperty(propKey)) return undefined;
  const storeKey = efbViewPropMapEfb[view][propKey];
  if ((view !== 'mobile' || efbHasMobileProAccessEfb()) && item.hasOwnProperty(storeKey) && item[storeKey] !== '' && item[storeKey] !== undefined && item[storeKey] !== null) {
    return item[storeKey];
  }
  if (view === 'mobile') {
    const dflt = efbMobilePropDefaultsEfb[propKey];
    return dflt === 'inherit' ? item[efbViewPropMapEfb.desktop[propKey]] : dflt;
  }
  return undefined;
}

// size percentage -> builder col-md-* class (canvas channel).
function efbColFromSizeEfb(size) {
  switch (Number(size)) {
    case 8:  return 'col-md-1';
    case 17: return 'col-md-2';
    case 25: return 'col-md-3';
    case 33: return 'col-md-4';
    case 42: return 'col-md-5';
    case 50: return 'col-md-6';
    case 58: return 'col-md-7';
    case 67: return 'col-md-8';
    case 75: return 'col-md-9';
    case 80:
    case 83: return 'col-md-10';
    case 92: return 'col-md-11';
    case 100:
    default: return 'col-md-12';
  }
}

// Option columns (radio/checkbox family): mirrors the "optnsStyleEl" handler.
// Only runs when the item actually owns an op_style prop, so option-less
// containers (e.g. select dropdown internals) are never touched.
function efbApplyOpStyleViewEfb(item, view) {
  if (!item || (!item.hasOwnProperty('op_style') && !item.hasOwnProperty('mobile_op_style'))) return;
  const cont = document.getElementById(`${item.id_}_options`);
  if (!cont) return;
  const style = String(efbGetViewPropEfb(item, 'op_style', view) || '1');
  const checks = document.querySelectorAll(`[data-parent='${item.id_}'].form-check`);
  if (style != '1') {
    if (!cont.classList.contains('row')) { cont.className += ' row col-md-12'; }
    const cls = style == '2' ? 'col-md-6' : 'col-md-4';
    for (let v of checks) {
      v.className = colMdRemoveEfb(v.className);
      v.classList.add(cls);
    }
  } else {
    if (cont.classList.contains('row')) {
      cont.classList.remove('row');
      cont.classList.remove('col-md-12');
    }
    for (let v of checks) { v.className = colMdRemoveEfb(v.className); }
  }
}

// Projects every responsive property of one field onto the live canvas DOM.
// Desktop width/label-position reuse get_position_col_el (variable label/input
// split per size); mobile uses a fixed 4/8 split like the published frontend.
function efbApplyFieldViewEfb(item, view) {
  if (!item || !item.id_) return;
  view = view === 'mobile' ? 'mobile' : 'desktop';

  const parentEl = document.querySelector(`section[id="${item.id_}"]`) || document.getElementById(item.id_);
  const labelEl = document.getElementById(`${item.id_}_labG`);
  const inputEl = document.getElementById(`${item.id_}-f`);
  if (!parentEl) return;

  if (view === 'desktop') {
    if (item.type != 'stripe' && item.type != 'html') get_position_col_el(item.dataId, true);
  } else {
    parentEl.className = colMdChangerEfb(parentEl.className, efbColFromSizeEfb(efbGetViewPropEfb(item, 'size', 'mobile')));
    const mpos = efbGetViewPropEfb(item, 'label_position', 'mobile');
    if (labelEl) labelEl.className = colMdChangerEfb(labelEl.className, mpos === 'beside' ? 'col-md-4' : 'col-md-12');
    if (inputEl) inputEl.className = colMdChangerEfb(inputEl.className, mpos === 'beside' ? 'col-md-8' : 'col-md-12');
  }

  const fSize = efbGetViewPropEfb(item, 'label_text_size', view);
  if (fSize) {
    const labSpan = document.getElementById(`${item.id_}_lab`);
    if (labSpan) labSpan.className = fontSizeChangerEfb(labSpan.className, fSize);
  }

  const lAlign = efbGetViewPropEfb(item, 'label_align', view);
  if (lAlign && labelEl) labelEl.className = alignChangerEfb(labelEl.className, lAlign);

  const mAlign = efbGetViewPropEfb(item, 'message_align', view);
  const desEl = document.getElementById(`${item.id_}-des`);
  if (mAlign && desEl) {
    desEl.className = alignChangerElEfb(desEl.className, mAlign);
    if (mAlign != 'justify-content-start' && desEl.classList.contains('mx-4')) desEl.classList.remove('mx-4');
    else if (mAlign == 'justify-content-start' && !desEl.classList.contains('mx-4')) desEl.classList.add('mx-4');
  }

  const mobileView = view === 'mobile';
  const mobilePro = efbHasMobileProAccessEfb();
  const globalHideLabel = mobilePro && valj_efb[0] && Number(valj_efb[0].global_mobile_hflabel || 0) === 1;
  if (labelEl) labelEl.classList.toggle('efb-mobile-visibility-hidden', mobileView && mobilePro && (globalHideLabel || Number(item.mobile_hflabel || 0) === 1));
  if (desEl) desEl.classList.toggle('efb-mobile-visibility-hidden', mobileView && mobilePro && Number(item.mobile_hfdescription || 0) === 1);

  efbApplyOpStyleViewEfb(item, view);
}

// Single entry point for changing a responsive property (UI handlers and
// future AI commands). Updates valj_efb and refreshes the canvas only when
// the change belongs to the view currently on screen.
function efbSetViewPropEfb(dataId, propKey, value, view) {
  view = view === 'mobile' ? 'mobile' : 'desktop';
  if (view === 'mobile' && !efbHasMobileProAccessEfb()) return false;
  if (!efbViewPropMapEfb[view].hasOwnProperty(propKey)) return false;
  const indx = valj_efb.findIndex(x => x.dataId == dataId);
  if (indx === -1) return false;
  valj_efb[indx][efbViewPropMapEfb[view][propKey]] = value;
  if (typeof currentViewEfb !== 'undefined' && currentViewEfb === view) {
    efbApplyFieldViewEfb(valj_efb[indx], view);
  }
  return true;
}

// Types that never take part in the per-field layout projection.
// NOTE: step items have type 'step' (singular) in valj_efb.
function efbIsLayoutFieldEfb(item) {
  if (!item || !item.hasOwnProperty('type')) return false;
  return ['form', 'step', 'option', 'r_matrix', 'html', 'register', 'login', 'subscribe', 'survey', 'payment', 'smartForm'].indexOf(item.type) === -1;
}

// Re-projects the mobile values onto every field on the canvas. No-op in
// desktop view. EVERY flow that (re)builds #dropZoneEFB markup - editFormEfb,
// switchViewEfb, fun_efb_add_el, duplicate/undo paths - must call this after
// rendering, because the markup itself is always desktop-channel.
function efbProjectMobileViewEfb() {
  if (typeof currentViewEfb === 'undefined' || currentViewEfb !== 'mobile') return;
  for (let i = 1; i < valj_efb.length; i++) {
    if (efbIsLayoutFieldEfb(valj_efb[i]) && valj_efb[i].type != 'stripe') {
      try { efbApplyFieldViewEfb(valj_efb[i], 'mobile'); } catch (error) {}
    }
  }
}

function efbProjectCurrentViewEfb() {
  const view = typeof currentViewEfb !== 'undefined' && currentViewEfb === 'mobile' ? 'mobile' : 'desktop';
  for (let i = 1; i < valj_efb.length; i++) {
    if (efbIsLayoutFieldEfb(valj_efb[i])) efbApplyFieldViewEfb(valj_efb[i], view);
  }
}

function efbSyncResponsiveButtonGroupsEfb(dataId) {
  const item = valj_efb.find(x => x.dataId == dataId);
  if (!item) return;
  document.querySelectorAll(`.btn-group-toggle[data-id="${dataId}"]`).forEach(group => {
    let selected = null;
    if (group.id === 'mobileLabelPostionEl') selected = item.mobile_label_position || 'up';
    else if (group.id === 'labelPostionEl') selected = (item.label_position === 'besie' ? 'beside' : item.label_position) || 'up';
    else if (group.id === 'MobileElementAlignEl') selected = group.dataset.side === 'label' ? (item.mobile_label_align || item.label_align) : (item.mobile_message_align || item.message_align);
    else if (group.id === 'ElementAlignEl') selected = group.dataset.side === 'label' ? item.label_align : item.message_align;
    group.querySelectorAll('label').forEach(label => {
      const input = label.querySelector('input[type="radio"]');
      if (!input) return;
      const alignMap = group.dataset.side === 'label' ? {left:'txt-left', center:'txt-center', right:'txt-right'} : {left:'justify-content-start', center:'justify-content-center', right:'justify-content-end'};
      const value = group.id.indexOf('Align') !== -1 ? alignMap[input.value] : input.value;
      const active = value === selected;
      label.classList.toggle('active', active);
      input.checked = active;
      input.setAttribute('aria-checked', active ? 'true' : 'false');
    });
  });
}

// Destructive re-render of #dropZoneEFB with the requested view.
// The render loop is an exact mirror of editFormEfb(); keep them in sync.
function switchViewEfb(view) {
  view = view === 'mobile' ? 'mobile' : 'desktop';
  const dragBox = document.getElementById('dragBoxWrapperEfb');
  const dropZoneEFB = document.getElementById('dropZoneEFB');
  const desktopBtn = document.getElementById('desktopViewBtnEfb');
  const mobileBtn = document.getElementById('mobileViewBtnEfb');
  if (!dragBox || !dropZoneEFB || !desktopBtn || !mobileBtn) return;
  const previousView = currentViewEfb;
  currentViewEfb = view;

  if (view === 'mobile') {
    dragBox.classList.add('efb-mobile-view-efb');
    desktopBtn.classList.remove('active');
    mobileBtn.classList.add('active');
  } else {
    dragBox.classList.remove('efb-mobile-view-efb');
    mobileBtn.classList.remove('active');
    desktopBtn.classList.add('active');
  }

  updateSideBoxViewEfb(view);

  // Nothing dropped yet: keep the drag&drop placeholder, no re-render needed.
  if (valj_efb.length < 2) return;
  if (previousView === view) return;

  dropZoneEFB.innerHTML = efbLoadingCard('', 4);
  let p = calPLenEfb(valj_efb.length);
  const len = (valj_efb.length) * p || 10;

  setTimeout(() => {
    dropZoneEFB.innerHTML = '<!-- switch view efb -->';
    for (let v in valj_efb) {
      try {
        if (valj_efb[v].type != 'option' && valj_efb[v].type != 'r_matrix') {
          const type = valj_efb[v].type == 'step' ? 'steps' : (valj_efb[v].elementId || valj_efb[v].type);
          let el = addNewElement(type, valj_efb[v].id_, true, false);
          dropZoneEFB.innerHTML += el;

          if (valj_efb[v].hasOwnProperty('type') && valj_efb[v].type != 'form' && valj_efb[v].type != 'step' && valj_efb[v].type != 'html' && valj_efb[v].type != 'register' && valj_efb[v].type != 'login' && valj_efb[v].type != 'subscribe' && valj_efb[v].type != 'survey' && valj_efb[v].type != 'payment' && valj_efb[v].type != 'smartForm') {
            funSetPosElEfb(valj_efb[v].dataId, valj_efb[v].label_position);
          }

          if (type == 'maps') {
            if (typeof efbCreateMap === 'function') setTimeout(() => { efbCreateMap(valj_efb[v].id_, valj_efb[v], false); }, (len * 2));
          }
        }
      } catch (error) {}
    }

    fub_shwBtns_efb();

    // Projection pass AFTER the loop: `innerHTML +=` re-serialises earlier
    // nodes, so per-field class changes are only safe once the loop is done.
    // (funSetPosElEfb above survives it because class attributes serialise.)
    efbProjectMobileViewEfb();
  }, len);
}

function updateSideBoxViewEfb(view) {
  const deskEls = document.querySelectorAll('.efb-desktop-settings-efb');
  const mobEls = document.querySelectorAll('.efb-mobile-settings-efb');
  const mobileShells = document.querySelectorAll('.efb-mobile-pro-control--field');
  if (view === 'mobile') {
    deskEls.forEach(el => el.classList.add('d-none'));
    mobEls.forEach(el => el.classList.remove('d-none'));
    mobileShells.forEach(el => el.classList.remove('d-none'));
  } else {
    deskEls.forEach(el => el.classList.remove('d-none'));
    mobEls.forEach(el => el.classList.add('d-none'));
    mobileShells.forEach(el => el.classList.add('d-none'));
  }
  document.querySelectorAll('.btn-group-toggle[data-id]').forEach(group => efbSyncResponsiveButtonGroupsEfb(group.dataset.id));
}

// Frontend-mirror xs class (col-*) used only in the builder's preview markup
// (previewSate == true) so the admin preview behaves like the published form.
// Mobile width defaults to 100 - it intentionally does NOT inherit `size`.
function getMobileColClass(item) {
  const ms = item && item.hasOwnProperty('mobile_size') ? Number(item.mobile_size) : 100;
  return efbColFromSizeEfb(ms).replace('col-md-', 'col-');
}

// Back-compat wrapper (older handlers call this): projects the mobile width /
// label position of one field onto the canvas. Returns builder-channel classes.
function get_position_col_mobile_el(dataId, state) {
  const indx = valj_efb.findIndex(x => x.dataId == dataId);
  if (indx === -1) return ['', 'col-md-12', 'col-md-12', 'col-md-12'];
  const item = valj_efb[indx];
  const parent_col = efbColFromSizeEfb(efbGetViewPropEfb(item, 'size', 'mobile'));
  const mpos = efbGetViewPropEfb(item, 'label_position', 'mobile');
  const label_col = mpos === 'beside' ? 'col-md-4' : 'col-md-12';
  const input_col = mpos === 'beside' ? 'col-md-8' : 'col-md-12';
  if (state == true) efbApplyFieldViewEfb(item, 'mobile');
  return [mpos === 'beside' ? 'row' : '', parent_col, label_col, input_col];
}

fun_captcha_load_efb = ()=>{
  if(valj_efb[0].captcha == true && document.getElementById('dropZoneEFB')) document.getElementById('dropZoneEFB').classList.add('captcha');
  // F12: another CAPTCHA service is a placeholder with its name in the preview (no key is spent there).
  const efbSpamPh = typeof efbSpamCaptchaPlaceholder === 'function' ? efbSpamCaptchaPlaceholder() : '';
  if (efbSpamPh) return `${valj_efb[0].captcha == true ? efbSpamPh : ''}
            <div id="step-1-efb-msg"></div>`;
  return ` ${sitekye_emsFormBuilder.length > 1 ? `<div class="efb row mx-0"><div id="gRecaptcha" class="efb g-recaptcha my-2 mx-0 px-0" data-sitekey="${sitekye_emsFormBuilder}" data-callback="verifyCaptcha" style="transform:scale(0.88);-webkit-transform:scale(0.88);transform-origin:0 0;-webkit-transform-origin:0 0;"></div><small class="efb text-danger" id="recaptcha-message"></small></div>` : ``}
            <!-- fieldset1 -->
            ${state_efb == "view" && valj_efb[0].captcha == true ? `<div class="efb col-12 mb-2 mx-0 mt-3 efb" id="recaptcha_efb"><img src="${efb_var.images.recaptcha}" alt="reCAPTCHA" id="img_recaptcha_perview_efb"></div>` : ''}
            <div id="step-1-efb-msg"></div>`
 }

const add_r_matrix_view_select = (idin, value, id_ob, tag, parentsID) => {
  const indxP = valj_efb.findIndex(x => x.id_ == parentsID);
  let tagtype = tag;
  position_l_efb = efb_var.rtl == 1 ? "end" : "start";
  let col = valj_efb[indxP].hasOwnProperty('op_style') && Number(valj_efb[indxP].op_style) != 1 ? 'col-md-' + (12 / Number(valj_efb[indxP].op_style)) : ''
  return `
    <!---here r_matrix-->
      <div class="efb  col-sm-12 row my-1   t-matrix" data-id="${efb_esc_efb(idin)}" data-parent="${parentsID}" id="${efb_esc_efb(idin)}-v">
        <div class="efb mt-2 col-md-8 fs-6 ${valj_efb[indxP].el_text_color}  ${valj_efb[indxP].el_height} ${valj_efb[indxP].label_text_size}" id="${efb_esc_efb(idin)}_lab">${efb_var.text.newOption}</div>
        <div class="efb col-md-4 d-flex justify-content-${position_l_efb}" id="${efb_esc_efb(idin)}" >
            <div class="efb btn btn-secondary text-white mx-1 disabled"  data-point="5"  data-id="${efb_esc_efb(idin)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
            <div class="efb btn btn-secondary text-white mx-1 disabled"  data-point="4"  data-id="${efb_esc_efb(idin)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
            <div class="efb btn btn-secondary text-white mx-1 disabled"  data-point="3"  data-id="${efb_esc_efb(idin)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
            <div class="efb btn btn-secondary text-white mx-1 disabled"  data-point="2"  data-id="${efb_esc_efb(idin)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
            <div class="efb btn btn-secondary text-white mx-1 disabled"  data-point="1"  data-id="${efb_esc_efb(idin)}"  onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
            <input type="hidden" data-vid="${efb_esc_efb(idin)}" data-parent="${parentsID} data-type="rating"  id="${efb_esc_efb(idin)}-point-rating" >
        </div>
        <hr class="efb t-matrix my-1">
    </div>
    `
}

/* The offline add-on ships Windows-reserved names (con, prn, aux, nul,
 * com1..9, lpt1..9) with a leading "_": con.json cannot be unpacked there. */
function efb_admin_offline_name_efb(name) {
  name = String(name);
  return /^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i.test(name) ? '_' + name : name;
}
async function fetch_json_from_url_efb_admin(url) {
  let r = { s: false, r: "false" };
  // The plugin's own copy of the lists names a file "con.json" "_con.json" (Windows cannot hold the first).
  if (String(url).indexOf('/public/assets/json/geo/') !== -1) url = String(url).replace(/\/(con|prn|aux|nul|com[1-9]|lpt[1-9])\.json$/i, '/_$1.json');
  try {
    const response = await fetch(url);
    if (!response.ok) {
      throw new Error(`HTTP error! status: ${response.status}`);
    }
    const data = await response.json();
    r.s = true;
    r.r = data;
  } catch (error) {
    r.r = error.message;
  }
  return r;
}

function valNotFound_efb(){
        alert_message_efb(efb_var.text.error,efb_var.text.empty, 30,'danger');
}

function svg_loading_efb(classes){
return`<span class="efb ${classes}"><svg version="1.1" id="L9" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 100 100" enable-background="new 0 0 0 0" xml:space="preserve">
<path  d="M73,50c0-12.7-10.3-23-23-23S27,37.3,27,50 M30.9,50c0-10.5,8.5-19.1,19.1-19.1S69.1,39.5,69.1,50">
  <animateTransform attributeName="transform" attributeType="XML" type="rotate" dur="1s" from="0 50 50" to="360 50 50" repeatCount="indefinite"></animateTransform>
</path>
</svg><span>`
}

function lan_subdomain_wsteam_efb(){
  let sub ='';
  if(efb_var.language == 'de_DE' || efb_var.language == 'de_AT' ){ sub = 'de.'; }
  else if(efb_var.language == 'ar' || efb_var.language == 'ary' ||  efb_var.language == 'arq'){ sub = 'ar.'; }
  return sub;
}

let currentViewEfb = 'desktop';

const hiddenMarkEl=(id) =>{ return`
<div id="${id}-hidden">
<i class="efb  bi-eye-slash pro efb-hidden mx-3" > ${efb_var.text.hField}</i>
</div>
`}

function handle_navbtn_efb(steps, device) {
  var next_s_efb, prev_s_efb;
  var opacity_efb;
  steps_len_efb = Number(steps) + 1;
  current_s_efb = 1;
  setProgressBar_efb(current_s_efb, steps_len_efb);
  if (steps > 1) {
    if (valj_efb[0].type == "payment" && preview_efb != true) {
      let state = valj_efb.findIndex(x => x.type == "stripe");
      state = state == -1 ? valj_efb.findIndex(x => x.type == "persiaPay") : state;
      // A PayPal or framework-gateway form has neither: valj_efb[-1] threw here.
      if (state > -1 && valj_efb[state].step == current_s_efb) {
        document.getElementById("next_efb").classList.add("disabled");
      }
    }
    if (current_s_efb == 1) {
      document.getElementById("prev_efb").classList.toggle("d-none");
    }
    document.getElementById("next_efb").addEventListener("click", function () {
      var cp = current_s_efb + 1;
      var state = true;
      if (preview_efb == false && fun_validation_efb() == false) {
        state = false;
        return false;
      }
      // F16: in the preview Next checks the step's fields as the published form does (the summary, focus).
      if (preview_efb == true && !efb_preview_inline_step_ok_efb()) return false;
      setTimeout(function () {
        var url = new URL(window.location);
        history.pushState("EFBstep-" + cp, null, url);
        if (state = true) {
          if (cp == steps_len_efb) {
            document.getElementById("prev_efb").classList.add("d-none");
            document.getElementById("next_efb").classList.add("d-none");
            send_data_efb();
            document.getElementById('efbform').scrollIntoView({behavior: "smooth", block: "center", inline: "center"});
          }
          var current_s = document.querySelector('[data-step="step-' + current_s_efb + '-efb"]');
          current_s.classList.add("d-none");
          next_s_efb = current_s.nextElementSibling;
          const grecaptcha = current_s.querySelector('#gRecaptcha');
          if(grecaptcha && !grecaptcha.classList.contains('d-none') ) { grecaptcha.classList.add('d-none'); }
          var nxt = "" + (current_s_efb + 1) + "";
          if(Number(valj_efb[0].show_icon)!=1){
            /* setProgressBar_efb() a few lines down repaints every row from the
               step being moved to; this only has to stand in for it when the
               shared runtime is missing, and must not throw when the row it
               names is not there. */
            const nextIconEfb = document.querySelector('[data-step="icon-s-' + nxt + '-efb"]');
            if (nextIconEfb) nextIconEfb.classList.add("active");
          }
          document.querySelector('[data-step="step-' + nxt + '-efb"]').classList.toggle("d-none");
          if(next_s_efb)next_s_efb.classList.remove('d-none');
          current_s_efb += 1;
          localStorage.setItem("step", current_s_efb);
          setProgressBar_efb(current_s_efb, steps_len_efb);
          if (current_s_efb <= steps) {
            var val = valj_efb.find(x => x.step == nxt);
            if(Number(valj_efb[0].show_icon)!=1){
              document.getElementById("title_efb").className = val["label_text_color"];
              document.getElementById("desc_efb").className = val["message_text_color"];
              document.getElementById("title_efb").textContent = val["name"];
              document.getElementById("desc_efb").textContent = val["message"]=='' ? val["name"] : val["message"];
              document.getElementById("title_efb").classList.add("text-center", "efb", "mt-1");
              document.getElementById("desc_efb").classList.add("text-center", "efb", "fs-7");
            }
            document.getElementById("prev_efb").classList.remove("d-none");
          }else{
             document.getElementById("title_efb").textContent = efb_adm_plain_efb(efb_var.text.finish);
            document.getElementById("desc_efb").textContent = efb_adm_plain_efb(efb_var.text.finish);

          }
          if (current_s_efb == steps_len_efb - 1) {
            if (sitekye_emsFormBuilder && sitekye_emsFormBuilder.length > 1 && valj_efb[0].captcha == true) {
              document.getElementById("next_efb").classList.toggle("disabled");
              if(grecaptcha) {
                grecaptcha.classList.remove('d-none');
              }
            }
            var val = `<span id="button_group_Next_button_text" class="efb ${valj_efb[0].el_text_color} mx-2">${efb_var.text.send}</span><i class="efb ${valj_efb[0].el_height} ${valj_efb[0].button_Next_icon} ${valj_efb[0].icon_color}" id="button_group_Next_icon"></i>`;
            document.getElementById("next_efb").innerHTML = val;
          }
          if (valj_efb[0].type == "payment" && preview_efb != true) {
            let state = valj_efb.findIndex(x => x.type == "stripe");
            state = state == -1 ? valj_efb.findIndex(x => x.type == "persiaPay") : state;
            if (state > -1 && valj_efb[state].step == current_s_efb && !efb_var.hasOwnProperty("payId") == true) {
              document.getElementById("next_efb").classList.add("disabled");
            }
          }
          if (document.getElementById("body_efb")) {
            document.getElementById("body_efb").scrollIntoView({behavior: "smooth", block: "center", inline: "center"});
          }
        }
      }, 200);
    });
    document.getElementById("prev_efb").addEventListener("click", function () {
      prev_btn_efb();
    });
  } else {
  }
 if(document.querySelector(".submit")){
   document.querySelector(".submit").addEventListener("click", function () {
     return false;
   });
 }
}

function previewFormEfb(state) {
  if (state != "run") {
    state_efb = "view";
    preview_efb = true;
    activeEl_efb = 0;
  }
  let content = `<!--efb.app-->`
  let step_no = 0;
  let head = ``
  let icons = ``
  let pro_bar = ``
  /* Resolved before the loop for the same reason the front end resolves it
     before its own: the class list a step carries decides whether the row is
     the classic one or one of the new ones. */
  const stepsStyleEfb = efbStepsStyleNameEfb(valj_efb[0])
  const stepIconColorsEfb = []
  const id = state == "run" ? 'body_efb' : 'settingModalEfb_';
  const len = valj_efb.length;
  const p = calPLenEfb(len)
  let timeout = state == 'run' ? 0 : len * p;
  timeout < 1700 ? timeout = 1700 : 0;
  timeout = state == 'run' ? 0 : timeout;
  if (state != "show" && state != "run") {
    if (valj_efb.length > 2) { sessionStorage.setItem('valj_efb', JSON.stringify(valj_efb)) } else {
      show_modal_efb(`<div class="efb text-center text-darkb efb"><div class="efb bi-emoji-frown fs-4 efb"></div><p class="efb fs-5 efb">${efb_var.text.formNotFound}</p></div>`, efb_var.text.previewForm, '', 'saveBox');
      state_modal_show_efb(1)
      return;
    }
    if (state == "new") {
      preview_form_new_efb();
      return;
    }else if (state == "pc" || state == "mobile"){
      // BUG-03 row 370: the mobile preview opened its dialog's content without the dialog (it stayed hidden).
      show_modal_efb(efbLoadingCard('',4), efb_var.text.previewForm, '', 'saveBox', { flow: 'preview' })
      state_modal_show_efb(1)
    }
  }
  try {
    let count =0;
    // F09: a repeater group's fields are drawn inside its rows (efbRptPreviewEls), not on their own.
    const rptKidsEfb = typeof EFBRepeaterCore !== 'undefined' ? EFBRepeaterCore.childGroups(valj_efb) : {};
    valj_efb.forEach((value, index) => {
      if (rptKidsEfb[value.id_] !== undefined || (value.type == 'option' && rptKidsEfb[value.parent] !== undefined)) return;
      let t = value.type.toLowerCase();
      if (valj_efb[index].type != "html" && valj_efb[index].type != "link" && valj_efb[index].type != "heading" && valj_efb[index].type != "persiaPay") Object.entries(valj_efb[index]).forEach(([key, val]) => { fun_addStyle_costumize_efb(val.toString(), key, index) });
      if (step_no < value.step && value.type == "step") {
        step_no += 1;
        stepIconColorsEfb.push(value.icon_color)
        head += `<li id="${value.id_}" data-step="icon-s-${step_no}-efb" data-num="${step_no}" class="${efbStepsItemClassEfb(step_no, 1, value.icon_color, value.icon, stepsStyleEfb)} ${valj_efb[0].steps <= 6 ? `step-w-${valj_efb[0].steps}` : `step-w-6`}"><strong class="efb fs-5 ${stepsStyleEfb === 'classic' ? '' : 'efb-sp__label '}${value.label_text_color}">${efb_esc_efb(value.name)}</strong></li>`
        content += step_no == 1 ? `<fieldset data-step="step-${step_no}-efb" id="step-${step_no}-efb" class="efb my-2 mx-0 px-0 steps-efb efb row">` : `<!-- fieldset!!!? --><div id="step-${Number(step_no)-1}-efb-msg"></div></fieldset><fieldset data-step="step-${step_no}-efb" id="step-${step_no}-efb"  class="efb my-2 mx-0 px-0 steps-efb efb row d-none">`
        if (valj_efb[0].show_icon == false) { }
        if (valj_efb[0].hasOwnProperty('dShowBg') && valj_efb[0].dShowBg == false  && state == "run") {
          document.getElementById('body_efb').classList.add('card')
         }
      }
      if (value.type == 'step' && value.type != 'html') {
        steps_index_efb.push(index)
      } else if (value.type != 'step' && value.type != 'form' && value.type != 'option' && value.type != 'r_matrix' && index>0) {
        content += addNewElement(value.type, value.id_, true, true);
        if (value.type == "html") content += "<!--testHTML-->"
      }
      if((value.hasOwnProperty('disabled') && value.disabled==true && value.hasOwnProperty('hidden')==false)
      || (value.hasOwnProperty('disabled') && value.disabled==true &&
      value.hasOwnProperty('hidden')==true && value.hidden==false)) return;
      if( value.hasOwnProperty('value') && (value.type =='email'|| value.type =='text'|| value.type =='password'|| value.type =='tel'
        || value.type =='number'|| value.type =='url'|| value.type =='textarea'|| value.type =='range' || value.type =='prcfld')){
       if(typeof fun_sendBack_emsFormBuilder=="function" && value.value.length>=1) fun_sendBack_emsFormBuilder({ id_: value.id_, name: value.name, id_ob: value.id_+"_", amount: value.amount, type: value.type, value: value.value, session: sessionPub_emsFormBuilder });
      }else if(typeof fun_sendBack_emsFormBuilder=="function" && value.hasOwnProperty('value') && value.value.length>0 && value.type !='option' ){
        let o=[]
        if(t.includes('radio')==true || value.type=='radio'){
          count+=1;
          let ch = valj_efb.find(x=>x.id_==value.value || x.id_old==value.value);
          o=[{
            id_: value.id_,
            name: value.name,
            id_ob: ch.id_,
            amount: value.amount,
            type: value.type,
            value: ch.value,
            session: sessionPub_emsFormBuilder
        }]
        if(t.includes('pay')){
          Object.assign(o.at(-1),{price:ch.price})
        }
        t=1;
        }else if (t.includes('checkbox')==true){
          count+=1;
          for(let c of value.value){
            let ch = valj_efb.find(x=>x.id_==c);
            o.push({
              id_: value.id_,
              name: value.name,
              id_ob: ch.id_,
              amount: value.amount,
              type: value.type,
              value: ch.value,
              session: sessionPub_emsFormBuilder
              })
            if(t.includes('pay')){
              Object.assign(o.at(-1),{price:ch.price})
            }
          }
          t=1;
        }else if(t.includes('multi')==true){
          count+=1;
          let val='';
          for(let c of value.value){
            let ch = valj_efb.find(x=>x.id_==c);
            val += ch.value+'@efb!'
          }
              o=[{
                id_: value.id_,
                name: value.name,
                amount: value.amount,
                type: value.type,
                value: val,
                session: sessionPub_emsFormBuilder
            }]
            t=1;
        }else if(t.includes('select')==true || t.includes('stateprovince')==true || t.includes('conturylist')==true){
          count+=1;
           let ch = valj_efb.find(x=>x.id_==value.value);
          o=[{
            id_: value.id_,
            name: value.name,
            id_ob: ch.id_,
            amount: value.amount,
            type: value.type,
            value: ch.value,
            session: sessionPub_emsFormBuilder
        }]
        t=1;
        }
        if(t===1){
          for(let i in o){
            fun_sendBack_emsFormBuilder(o[i]);
          }
        }
      }
    })
    step_no += 1;
    const wv = `
  <div class="efb text-center ">
  ${loading_messge_efb()}
  <p class="efb fs-5">${efb_var.text.stf}</p>
  </div>
  `;
    content += `
           ${valj_efb[0].hasOwnProperty('logic')==false ||(valj_efb[0].hasOwnProperty('logic')==true && valj_efb[0].logic==false)  ? fun_captcha_load_efb() : '<!--logic efb-->'}
           </fieldset>
          <fieldset data-step="step-${step_no}-efb" class="efb my-5 steps-efb efb row d-none text-center" id="efb-final-step">
            ${valj_efb[0].hasOwnProperty('logic')==true && valj_efb[0].logic==true  ? fun_captcha_load_efb() :wv}
            <!-- fieldset2 -->
            <div id="step-2-efb-msg"></div>
            </fieldset>`
    stepIconColorsEfb.push(valj_efb[1].icon_color)
    head += `<li id="f-step-efb" data-step="icon-s-${step_no}-efb" data-num="${step_no}" class="${efbStepsItemClassEfb(step_no, 1, valj_efb[1].icon_color, 'bi-check-lg', stepsStyleEfb)} ${valj_efb[0].steps <= 6 ? `step-w-${valj_efb[0].steps}` : `step-w-6`} mx-0"><strong class="efb fs-5 ${stepsStyleEfb === 'classic' ? '' : 'efb-sp__label '}${valj_efb[1].label_text_color}">${efb_var.text.finish}</strong></li>`
  } catch (error) {
  }
  if (content.length > 10){
    const bgc = valj_efb[0].hasOwnProperty('prg_bar_color') ?valj_efb[0].prg_bar_color: 'btn-primary'
     content += `</div>`
    head = efbStepsShellHeadEfb({
      formId: valj_efb[0].id_ ? valj_efb[0].id_ : '',
      total: step_no,
      current: 1,
      currentName: valj_efb[1] && valj_efb[1].name ? valj_efb[1].name : '',
      stepsStyle: stepsStyleEfb,
      progressStyle: efbProgressStyleNameEfb(valj_efb[0]),
      accentClass: bgc,
      rtl: efb_var.rtl == 1,
      showSteps: !(Number(valj_efb[0].steps_ui) === 2 && valj_efb[0].steps < 2) && Number(valj_efb[0].show_icon) != 1, // QA r6 G3-7: a new form's one step: neither, as the page
      showProgress: !(Number(valj_efb[0].steps_ui) === 2 && valj_efb[0].steps < 2) && Number(valj_efb[0].show_pro_bar) != 1,
      colorRules: (stepsStyleEfb === 'classic' || Number(valj_efb[0].show_icon) == 1) ? '' : efbStepsColorRulesEfb(stepIconColorsEfb),
      items: head
    })}
  const idn = state == "pre" ? "pre-form-efb" : "pre-efb";
  document.getElementById(id).classList.add(idn)
  /* F19: the step backgrounds, the same CSS the front end prints, scoped to this preview. */
  const sbgCssEfb = typeof efbStepBgPreviewCssEfb === 'function' ? efbStepBgPreviewCssEfb() : '';
  content = `${sbgCssEfb ? `<style>${sbgCssEfb}</style>` : ''}
    <div class="efb px-0 pt-2 pb-0 my-1 col-12 mb-2${sbgCssEfb ? ' efb-sbg-preview' : ''}" id="view-efb">
    ${Number(valj_efb[0].show_icon)!=1 ? `<h4 id="title_efb" class="efb fs-3 ${valj_efb[1].label_text_color} text-center mt-3 mb-0">${efb_esc_efb(valj_efb[1].name)}</h4><p id="desc_efb" class="efb ${valj_efb[1].message_text_color} text-center  fs-6 mb-2">${efb_esc_efb(valj_efb[1].message,1)}</p>` : ``}
      ${head} <div class="efb mt-1 px-2">${content}</div>
    </div>
    `
  const t = valj_efb[0].steps == 1 ? 0 : 1;
  if (state == 'pc') {
    document.getElementById('dropZoneEFB').innerHTML = '';
    content = efb_builder_wrap_preview_logic_body_efb(`<!-- find xxxx -->` + content, add_buttons_zone_efb(t, 'preview'));
    show_modal_efb(content, efb_var.text.pcPreview, 'bi-display', 'saveBox', { flow: 'preview' })
  } else if (state == 'pre') {
    content = efb_builder_wrap_preview_logic_body_efb(content, add_buttons_zone_efb(t, 'preview'));
    show_modal_efb(content, efb_var.text.pcPreview, 'bi-display', 'saveBox', { flow: 'preview' })
  } else if (state == "mobile") {
    const frame = `
        <div class="efb smartphone-efb">
        <div class="efb content efb" >
            <div id="parentMobileView-efb">
            ${efbLoadingCard('',5)}
            </div>
        </div>
      </div> `
    show_modal_efb(frame, efb_var.text.mobilePreview, 'bi-phone', 'settingBox', {
      flow: 'preview',
      onShown: () => ReadyElForViewEfb(content)
    });
  } else {
    document.getElementById(id).innerHTML ='<form id="efbform" class="mx-0 px-0 efb">'+ content + add_buttons_zone_efb(t, id) + '</form>';
    if (valj_efb[0].type == "payment") {
     if (efb_var.paymentGateway == "stripe" && typeof post_api_stripe_apay_efb =="function") post_api_stripe_apay_efb();
    }
  }
  let ttype ='text'
  try {
    const len = valj_efb.length;
    valj_efb.forEach((v, i) => {
      let disabled = v.hasOwnProperty('disabled') ? v.disabled : false;
      switch (v.type) {
        case "maps":
          if (typeof efbCreateMap === 'function') efbCreateMap(v.id_ ,v,false)
          break;
        case "esign":
          const canvas = document.getElementById(`${v.id_}_`);
          c2d_contex_efb = canvas.getContext("2d");
          c2d_contex_efb.lineWidth = 5;
          c2d_contex_efb.strokeStyle = "#000000";
          c2d_contex_efb.lineCap = "round";
          c2d_contex_efb.lineJoin = "round";

          if(disabled) return;

          function getCanvasCoordinates(canvas, event) {
            const rect = canvas.getBoundingClientRect();
            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;

            let clientX, clientY;
            if (event.touches && event.touches[0]) {
              clientX = event.touches[0].clientX;
              clientY = event.touches[0].clientY;
            } else {
              clientX = event.clientX;
              clientY = event.clientY;
            }

            return {
              x: (clientX - rect.left) * scaleX,
              y: (clientY - rect.top) * scaleY
            };
          }

          canvas.addEventListener("mousedown", (e) => {
            draw_mouse_efb = true;
            canvas_id_efb = v.id_;
            lastMousePostion_efb = getCanvasCoordinates(canvas, e);

            c2d_contex_efb.beginPath();
            c2d_contex_efb.moveTo(lastMousePostion_efb.x, lastMousePostion_efb.y);

            c2d_contex_efb.fillStyle = "#000000";
            c2d_contex_efb.beginPath();
            c2d_contex_efb.arc(lastMousePostion_efb.x, lastMousePostion_efb.y, 2, 0, 2 * Math.PI);
            c2d_contex_efb.fill();
          }, false);

          canvas.addEventListener("mouseup", (e) => {
            if (!draw_mouse_efb) return;
            draw_mouse_efb = false;

            const data = canvas.toDataURL();
            document.getElementById(`${canvas_id_efb}-sig-data`).value = data;

            const el = document.getElementById(`${v.id_}-sig-data`);
            const value = el.value;
            document.getElementById(`${v.id_}_-message`).innerHTML='';
            document.getElementById(`${v.id_}_-message`).style.display='none';
            const o = [{ id_: v.id_, name: v.name, amount: v.amount, type: v.type, value: value, session: sessionPub_emsFormBuilder }];
            fun_sendBack_emsFormBuilder(o[0]);
          }, false);

          canvas.addEventListener("mousemove", (e) => {
            if (!draw_mouse_efb) return;

            const currentPos = getCanvasCoordinates(canvas, e);

            c2d_contex_efb.beginPath();
            c2d_contex_efb.moveTo(lastMousePostion_efb.x, lastMousePostion_efb.y);
            c2d_contex_efb.lineTo(currentPos.x, currentPos.y);
            c2d_contex_efb.stroke();

            lastMousePostion_efb = currentPos;
          }, false);

          canvas.addEventListener("touchstart", (e) => {
            e.preventDefault();
            document.body.style.overflow = 'hidden';
            draw_mouse_efb = true;
            canvas_id_efb = v.id_;
            lastMousePostion_efb = getCanvasCoordinates(canvas, e);

            c2d_contex_efb.beginPath();
            c2d_contex_efb.moveTo(lastMousePostion_efb.x, lastMousePostion_efb.y);

            c2d_contex_efb.fillStyle = "#000000";
            c2d_contex_efb.beginPath();
            c2d_contex_efb.arc(lastMousePostion_efb.x, lastMousePostion_efb.y, 2, 0, 2 * Math.PI);
            c2d_contex_efb.fill();
          }, false);

          canvas.addEventListener("touchmove", (e) => {
            e.preventDefault();
            document.body.style.overflow = 'hidden';
            if (!draw_mouse_efb) return;

            const currentPos = getCanvasCoordinates(canvas, e);

            c2d_contex_efb.beginPath();
            c2d_contex_efb.moveTo(lastMousePostion_efb.x, lastMousePostion_efb.y);
            c2d_contex_efb.lineTo(currentPos.x, currentPos.y);
            c2d_contex_efb.stroke();

            lastMousePostion_efb = currentPos;
          }, false);

          canvas.addEventListener("touchend", (e) => {
            e.preventDefault();
            document.body.style.overflow = 'auto';
            if (!draw_mouse_efb) return;
            draw_mouse_efb = false;

            const data = canvas.toDataURL();
            document.getElementById(`${canvas_id_efb}-sig-data`).value = data;

            const value = document.getElementById(`${v.id_}-sig-data`).value;
          }, false);
          break;
        case "multiselect":
        case "payMultiselect":
          let callback = 1;
          function mutlselect(len) {
            setTimeout(() => {
              callback += 1;
              const opd = document.querySelector(`[data-id='${v.id_}_options']`);
              if (opd != null) {
                const corner = v.hasOwnProperty('corner') ? v.corner: 'rounded-3';
                opd.className += ` efb emsFormBuilder_v  ${corner} ${v.el_border_color} ${v.el_text_size} ${v.el_height}`;
                opd.onclick = function getMultiSelectvalue() {
                }
                jQuery(function () {
                  jQuery('.selectpicker').selectpicker();
                });
              } else {
                mutlselect(10 * callback);
              }
            }, len);
          }
          mutlselect(len);
          break;
        case "rating":
          break;
        case "dadfile":
          if(disabled)return;
          set_dadfile_fun_efb(v.id_, i,0)
          break;
        case 'ardate':
        case 'pdate':
          ttype= v.type
          break;
      }
    })
  } catch {
  }
  if (state != 'run') {
    if (valj_efb[0].hasOwnProperty('logic') && valj_efb[0].logic==true && typeof logic_handle_navbtn_efb === 'function') {
      logic_handle_navbtn_efb(valj_efb[0].steps, 'pc');
    } else {
      handle_navbtn_efb(valj_efb[0].steps, 'pc');
    }
    efb_builder_init_logic_preview_efb();
    // F09: the preview's repeater rows (Add / Remove, limits) on a copy of the form.
    if (typeof efbRptPreviewInit === 'function') { try { efbRptPreviewInit(document); } catch (e) {} }
    // F10-B: sections open and close in the preview as on the page.
    if (typeof efbLayoutPreviewInit === 'function') { try { efbLayoutPreviewInit(document); } catch (e) {} }
    // F16: the published form's inline checks in the preview (EFBInline, the form's Check fields / summary settings).
    try { efb_preview_inline_bind_efb(); } catch (e) { /* the preview works without them */ }
  }
  if (state == 'run') {
    sitekye_emsFormBuilder.length > 1 ? loadCaptcha_efb() : '';
    createStepsOfPublic()

  }
  else if(state == 'pc'){
    for (const el of document.querySelectorAll(`.emsFormBuilder_v`)) {
      valueJson_ws = valj_efb;
      el.addEventListener("change", (e) => {
        handle_change_event_efb(el);
      });
    }
    efb_masks_preview_bind_efb(); // F01: live masks in the preview
    if (typeof efbSmartPreviewEfb === 'function') { try { efbSmartPreviewEfb(); } catch (e) {} } // F08: answer pieces in the preview
  }
  step_el_efb = Number(valj_efb[0].steps);
  // AdnOF may be {active:true}; AfLnFrm is saved as a boolean. Both branches
  // only apply in 'run' (the persiaPay one ran in previews too).
  const efb_offline_on = addons_emsFormBuilder.AdnOF==1 || (addons_emsFormBuilder.AdnOF && (addons_emsFormBuilder.AdnOF.active===true || addons_emsFormBuilder.AdnOF.active==1));
  if ( state == 'run' &&
  ( (efb_offline_on && Number(valj_efb[0].AfLnFrm)===1) || (valj_efb[0].getway=="persiaPay" && typeof get_authority_efb =="string") ) ) { fun_offline_Efb()
  }
  if (ttype=='ardate'){
    if(typeof  load_hijir_data_picker_efb=="function"){
      load_hijir_data_picker_efb()
    }else{
      setTimeout(() => {
        alert_message_efb(efb_var.text.iaddon, efb_var.text.IMAddonAD, 20 , 'info')
      }, 1000);
    }
  }else if(ttype=='pdate'){
    if(typeof load_style_persian_data_picker_efb =="function"){
    load_style_persian_data_picker_efb();
  }else{
    setTimeout(() => {
      alert_message_efb(efb_var.text.iaddon, efb_var.text.IMAddonPD, 20 , 'info');
    }, 1000);
  }
  }
}

function efb_builder_preview_form_id_efb() {
  const id = Number(form_ID_emsFormBuilder);
  return Number.isFinite(id) && id > 0 ? id : 0;
}

function efb_builder_prepare_logic_preview_efb() {
  if (!Array.isArray(valj_efb) || !valj_efb[0]) return;
  const formId = efb_builder_preview_form_id_efb();
  window.valj_efb_new = [{
    id: formId,
    type: valj_efb[0].type || form_type_emsFormBuilder || 'form',
    form_structer: valj_efb
  }];
  window.form_ID_emsFormBuilder = formId;
}

function efb_builder_wrap_preview_logic_body_efb(content, buttons) {
  const formId = efb_builder_preview_form_id_efb();
  efb_builder_prepare_logic_preview_efb();
  return `
    <div class="efb mx-0 px-0" id="body_efb_${formId}" data-formid="${formId}" data-currentstep="1" data-steps="${valj_efb[0].steps}">
      <form id="efbform" class="mx-0 px-0 efb">${content}${buttons || ''}</form>
    </div>
  `;
}

function efb_builder_init_logic_preview_efb() {
  if (!Array.isArray(valj_efb) || !valj_efb[0]) return;
  const hasRules = Array.isArray(valj_efb[0].logic_rules) && valj_efb[0].logic_rules.length > 0;
  const hasLegacyLogic = valj_efb[0].logic == true || valj_efb[0].logic == 1 || valj_efb[0].logic == '1';
  if (!hasRules && !hasLegacyLogic) return;
  const runtime = window.efb_logic_runtime || window.EFBConditionalLogic;
  if (!runtime) return;
  const formId = efb_builder_preview_form_id_efb();
  efb_builder_prepare_logic_preview_efb();
  if (typeof runtime.init === 'function') runtime.init(formId);
  if (typeof runtime.evaluate === 'function') runtime.evaluate(formId);
}

/* ------------------------------------------------------------------ F16 in the builder preview */
/*
 * The preview runs the published form's inline checks through the same module (window.EFBInline, inline-efb.js):
 * the form's "Check fields" timing (val_timing: blur, or on change for older forms), the message under the field with
 * aria-invalid, the error summary (err_summary) and focus on Next / Send. The rules are the page's: required (or the
 * field's own required message), e-mail and URL format, minimum and maximum length or value, and F01 masks.
 * Nothing is sent: the server's own checks are not run here.
 */
let efb_preview_inline_ctl_efb = null;
function efb_preview_root_efb() {
  const v = document.getElementById('view-efb');
  return v ? (v.closest('.modal-body') || v.parentElement) : null;
}
function efb_preview_row_of_efb(el) {
  if (!el || !el.id || typeof valj_efb === 'undefined') return null;
  const vid = el.dataset && el.dataset.vid ? el.dataset.vid : el.id.replace(/_$/, '');
  let r = valj_efb.find((x) => x.id_ === vid && x.type !== 'option');
  if (!r) { const o = valj_efb.find((x) => x.id_ === el.id && x.type === 'option'); if (o) r = valj_efb.find((x) => x.id_ === o.parent); }
  if (!r && el.name) r = valj_efb.find((x) => x.id_ === el.name);
  return r && r.type !== 'step' && r.type !== 'form' ? r : null;
}
function efb_preview_field_msg_efb(el) {
  const r = efb_preview_row_of_efb(el);
  if (!r || el.disabled || Number(r.hidden) === 1) return '';
  /* efb_var.text is esc_html__() output; EFBInline writes the message with textContent (and escapes it once in the
     summary), so a phrase is decoded once here, or a French "d'au moins" shows as d&#039;au. */
  const dec = (s) => String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
  const T = (k, fb) => (efb_var.text && typeof efb_var.text[k] === 'string' && efb_var.text[k] !== '' ? dec(efb_var.text[k]) : fb);
  const choice = el.type === 'radio' || el.type === 'checkbox';
  const box = choice ? (document.getElementById(`${r.id_}_options`) || el.closest('fieldset, .efb')) : null;
  const val = choice ? (box && box.querySelector('input:checked') ? '1' : '') : String(el.value || '').trim();
  if (val === '') {
    if (Number(r.required) !== 1 && r.required !== true) return '';
    return typeof r.customRequiredMsg === 'string' && r.customRequiredMsg !== '' ? r.customRequiredMsg : T('enterTheValueThisField', 'Please fill in this field.');
  }
  if (choice) return '';
  if (r.type === 'email' && !/^[a-zA-Z0-9._%+'-]+@[a-zA-Z0-9.-]+\.(?:[a-zA-Z]{2,}|xn--[a-zA-Z0-9-]+)$/.test(val)) return T('enterTheEmail', 'Please enter a valid email address.');
  if (r.type === 'url' && !/^https?:\/\/\S+\.\S+/i.test(val)) return T('enterValidURL', 'Please enter a valid URL.');
  if (typeof r.mask_preset === 'string' && r.mask_preset !== '' && typeof EfbMasks !== 'undefined') {
    const fd = efb_mask_preview_fd_efb(el);
    if (fd) { const m = EfbMasks.fieldCheck(fd, el.value); if (!m.ok) return EfbMasks.fieldMessage(m.code, String(r.name || ''), EfbMasks.fieldExample(fd, el.getAttribute('placeholder')), { mskFormat_: T('mskFormat_', ''), mskChecksum_: T('mskChecksum_', ''), mskRule_: T('mskRule_', ''), mskRange_: T('mskRange_', ''), mskIncomplete_: T('mskIncomplete_', '') }); }
  }
  const n = (v) => (v === undefined || v === null || String(v).trim() === '' ? NaN : Number(v));
  if (['number', 'range', 'prcfld'].includes(r.type)) {
    const x = Number(val), lo = n(r.milen), hi = n(r.mlen);
    if (!isNaN(lo) && x < lo) return T('mcplen', 'Please enter a number that is greater than or equal to NN.').replace('NN', String(lo));
    if (!isNaN(hi) && hi !== 0 && x > hi) return T('mxcplen', 'Please enter a number that is less than or equal to NN').replace('NN', String(hi));
  } else if (['text', 'textarea', 'email', 'password', 'tel', 'url', 'mobile'].includes(r.type)) {
    const lo = n(r.milen), hi = n(r.mlen);
    if (!isNaN(lo) && lo > 0 && val.length < lo) return T('mmplen', 'Please enter a value that is at least NN characters long.').replace('NN', String(lo));
    if (!isNaN(hi) && hi > 0 && val.length > hi) return T('mmxplen', 'Please enter a value that is at most NN characters long.').replace('NN', String(hi));
  }
  return '';
}
function efb_preview_inline_bind_efb() {
  efb_preview_inline_ctl_efb = null;
  const root = efb_preview_root_efb();
  if (!root || typeof window.EFBInline === 'undefined' || typeof valj_efb === 'undefined' || !valj_efb[0]) return null;
  const blur = valj_efb[0].val_timing === 'blur';
  const summary = ['1', 'true', true, 1].includes(valj_efb[0].err_summary);
  efb_preview_inline_ctl_efb = window.EFBInline.attach(root, {
    timing: blur ? 'blur' : 'change',
    summary: summary,
    fields: 'input.emsFormBuilder_v:not([type="hidden"]), select.emsFormBuilder_v, textarea.emsFormBuilder_v, [id$="_options"] input[type="radio"], [id$="_options"] input[type="checkbox"]',
    validate: efb_preview_field_msg_efb,
  });
  // One step: Send checks the form (Next does it on a form with steps, in handle_navbtn_efb()).
  const send = root.querySelector('#btn_send_efb');
  if (send) send.addEventListener('click', (e) => { if (!efb_preview_inline_step_ok_efb()) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);
  return efb_preview_inline_ctl_efb;
}
/** The visible step of the preview has no error (EFBInline.check() skips the hidden steps); else the summary / focus. */
function efb_preview_inline_step_ok_efb() {
  if (!efb_preview_inline_ctl_efb) return true;
  return efb_preview_inline_ctl_efb.check().length === 0;
}

/* G4-8: every plugin screen has one level-one heading. A screen that shows none of its own gets one for screen
   readers, named after the screen (its admin menu item, else the title's first part); it goes when the screen
   shows its own. */
function efb_screen_h1_efb() {
  const host = document.getElementById('wpbody-content');
  if (!host) return;
  /* R7 B3: the open header tab (Forms, Settings, Help) names the screen and is the one marked aria-current. */
  const tabs = [...host.querySelectorAll('.nav-link.ec-efb[data-eventform]')];
  const on = tabs.find((a) => a.classList.contains('active'));
  tabs.forEach((a) => { if (a === on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
  const cur = document.querySelector('#adminmenu .wp-submenu li.current a');
  const name = (on && on.textContent.trim()) || (cur && cur.textContent.trim()) || String(document.title || '').split(/\s+[‹›<>«»—|]\s+/)[0].trim() || 'Easy Form Builder';
  const mine = document.getElementById('efb-screen-h1');
  const own = [...host.querySelectorAll('h1')].filter((h) => h !== mine);
  if (own.length) {
    if (mine) mine.remove();
    /* The header's brand h1 ("Easy Form Builder") names the screen too, for screen readers (QA r8 B3: and Help's). */
    if (!own[0].classList.contains('efb-header-title') && !own[0].classList.contains('efb-brand-h1')) return;
    let x = own[0].querySelector('.efb-screen-h1-name');
    if (!x) { x = document.createElement('span'); x.className = 'screen-reader-text efb-screen-h1-name'; own[0].append(x); }
    if (x.textContent !== ' — ' + name) x.textContent = ' — ' + name;
    return;
  }
  if (mine) { if (mine.textContent !== name) mine.textContent = name; return; }
  const h = document.createElement('h1');
  h.id = 'efb-screen-h1';
  h.className = 'screen-reader-text';
  h.textContent = name;
  host.prepend(h);
}
if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
  document.addEventListener('DOMContentLoaded', () => {
    efb_screen_h1_efb();
    const host = document.getElementById('wpbody-content');
    if (!host || typeof MutationObserver !== 'function') return;
    let wait = 0;
    new MutationObserver(() => { clearTimeout(wait); wait = setTimeout(efb_screen_h1_efb, 300); }).observe(host, { childList: true, subtree: true });
  });
}

/* r7 B4: phrase k in the plural form for count n (efb_var.plural[k] by category). QA r8 B2: only the server's own
   (an owner's wording, or an older translation while the plural entry has none) beats it (text[k1] for one). */
function efb_n_efb(k, n, one, other, k1) {
  const ev = typeof efb_var !== 'undefined' && efb_var ? efb_var : {}, tx = ev.text || {}, f = ev.plural && ev.plural[k], s = f ? f.own : tx[k];
  let c = Number(n) === 1 ? 'one' : 'other';
  try { c = new Intl.PluralRules(f && f.en ? 'en' : document.documentElement.lang || 'en').select(Number(n)); } catch (e) { /* the English rule */ }
  if (s && s !== (f ? f.other : other)) return c === 'one' && k1 && tx[k1] ? tx[k1] : s;
  return f ? f[c] || f.other : c === 'one' ? one : other;
}
