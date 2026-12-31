
/* efb_var.text holds esc_html__() output (an apostrophe arrives as &#039;). Text written with textContent or confirm()
   reads it decoded once, or the entity is shown. */
function efb_rv_plain_efb(v) { return String(v == null ? '' : v).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&'); }
/**
 * HTML-escape a single value before it is interpolated into any innerHTML
 * string in this file. A response row is attacker-controlled — an
 * unauthenticated visitor chooses the submitted field values — so every stored
 * value that reaches innerHTML (field values, names, labels, urls, ip) must
 * pass through here first. Kept self-contained: this file also renders the
 * public response box, where list_form-efb.js (and its escaper) is not loaded.
 */
/**
 * F10 phase 2 / review 2 S23: a fill-in-the-blanks answer as its sentence (the template the visitor saw, escaped
 * already) with each answer in bold where its blank was; the blanks are found as the add-on's parse() finds them
 * ([[…]] with any name, an empty one too; at most 20; the rest stays text), so the answers line up with the e-mail
 * and the CSV. Without a blank in the sentence: the answers in order.
 */
function efb_fib_sentence_efb(label, answers) {
  const ans = Array.isArray(answers) ? answers : [];
  if (typeof label !== 'string' || !/\[\[[^\[\]]*\]\]/.test(label)) return ans.filter((a) => a !== '').join(' · ');
  let n = 0;
  return label.replace(/\[\[([^\[\]]*)\]\]/g, (w, lab) => {
    if (n >= 20) return w;
    const a = ans[n++];
    const t = String(lab).trim().slice(0, 60);
    return a !== undefined && a !== '' ? `<b class="efb efb-msg-blank" title="${t}">${a}</b>` : `<span class="efb efb-msg-blank-empty" title="${t}">___</span>`;
  });
}

/**
 * R6 G4-6: the rows the viewer shows, as a copy (the stored entry is never changed): the page-link row is left out
 * wherever it sits (rows added after it, such as the access-list ones, used to leave it in as "undefined:"), a
 * nameless row gets a real label (the access-list id and name by the add-on's phrases, any other "Field"), and a
 * nameless row with no answer is left out. text: efb_var.text.
 */
function efb_resp_rows_efb(content, text) {
  const tx = text || {};
  const label = { access_id: tx.aclAccessId || 'Access ID', access_name: tx.aclAccessName || 'Name on the list' };
  return (Array.isArray(content) ? content : []).filter((r) => r && r.type !== 'w_link').reduce((out, r) => {
    if (r.id_ === 'payment' || (r.name != null && r.name !== '')) { out.push(r); return out; }
    if (r.value === undefined || r.value === null || r.value === '') return out;
    out.push(Object.assign({}, r, { name: label[r.id_] || tx.field || 'Field' }));
    return out;
  }, []);
}

/* efb_var.text is esc_html__() output: decoded once before escHtmlEfb(), or it is escaped twice (&amp;#039;). */
function decHtmlEfb(value) {
  return String(value == null ? '' : value).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
}

function escHtmlEfb(value) {
  return String(value == null ? '' : value).replace(/[&<>"'`]/g, function (ch) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;', '`': '&#96;' }[ch];
  });
}

/**
 * Recursively HTML-escape every string inside a parsed response object, while
 * leaving structure (nested objects/arrays, e.g. a maps field's coordinate
 * list) and non-string leaves intact. The one tag a value legitimately holds
 * at render time is <br> — replaceContentMessageEfb turns the stored @efb@nq#
 * line-break token into it — so that single bare tag is restored after
 * escaping. Anything else an attacker smuggled in (<img onerror=...>,
 * <script>) stays inert as &lt;…&gt;.
 */
/**
 * F10-C: a visitor's rich text (rows with fmt "html") as safe HTML for the viewer, print and PDF: the allow-list of
 * the server (EFBRichCore.clean in rich-text-efb.js, a DOM-free walker: p br strong b em i u ul ol li blockquote h3
 * h4 and http(s) / mailto links with rel="nofollow ugc noopener"); anything else is text. Without that script the
 * answer is shown as plain text (line breaks kept). The input is the stored value (not escaped).
 */
function efbRichSafeHtml(str) {
  const raw = String(str == null ? '' : str);
  if (typeof window !== 'undefined' && window.EFBRichCore && typeof window.EFBRichCore.clean === 'function') return window.EFBRichCore.clean(raw, { display: true });
  const text = raw.replace(/<(script|style|xml|head|title|template|object|iframe|noscript|svg|math|select|textarea|button|embed)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, '').replace(/<!--[\s\S]*?(-->|$)/g, '').replace(/<\s*br\s*\/?>/gi, '\n').replace(/<\/\s*(p|li|h3|h4|blockquote|div)\s*>/gi, '\n').replace(/<[^>]*>/g, '')
    .replace(/&nbsp;/g, ' ').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&')
    .split('\n').map((x) => x.trim()).join('\n').trim();
  return escHtmlEfb(text).replace(/\n/g, '<br>');
}

function escResponseTreeEfb(node) {
  if (typeof node === 'string') {
    return escHtmlEfb(node).replace(/&lt;br\s*\/?&gt;/gi, '<br>');
  }
  if (Array.isArray(node)) return node.map(escResponseTreeEfb);
  if (node && typeof node === 'object') {
    const out = {};
    for (const k in node) {
      if (Object.prototype.hasOwnProperty.call(node, k)) out[k] = escResponseTreeEfb(node[k]);
    }
    return out;
  }
  return node;
}

const EfbResponseViewer = (function () {
  'use strict';

  let _respUploadSeq = 0;
  const _responseUploadContexts = {};

  function _rememberResponseUploadContext(msgId, track, isPanel) {
    _responseUploadContexts[String(msgId)] = {
      response_id: Number(msgId) || 0,
      response_track: String(track || ''),
      is_panel: !!isPanel
    };
  }

  function _responseUploadOptions(msgId) {
    const context = _responseUploadContexts[String(msgId)] || {};
    const options = {
      response_id: context.response_id || Number(msgId) || 0,
      response_track: context.response_track || '',
      /* Upload transport still uses form id 0, while its finished sendBack row
         belongs to the response-box scope and must stay out of public forms. */
      sendback_form_id: -1
    };

    /* A visitor receives this short-lived token only after the tracking code
       has opened the matching conversation. Dashboard uploads are authorised
       by the logged-in capability and therefore do not need it. */
    if (!context.is_panel && typeof efb_var !== 'undefined' && efb_var.response_upload_token) {
      options.response_token = efb_var.response_upload_token;
    }
    return options;
  }

  function _t(key) {
    if (typeof efb_var !== 'undefined' && efb_var.text && efb_var.text[key]) return efb_var.text[key];
    if (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text && ajax_object_efm.text[key]) return ajax_object_efm.text[key];
    return key;
  }

  function isRtl() {
    return (typeof efb_var !== 'undefined' && efb_var.rtl == 1);
  }

  function shortcodeToHtml(text) {
    if (!text || typeof text !== 'string') return text || '';
    let html = text;

    html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/g, '<em>$1</em>');
    html = html.replace(/__(.+?)__/g, '<u>$1</u>');

    html = html.replace(
      /(?<!"|\bhref="|>)(https?:\/\/[^\s<"']+)/gi,
      '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>'
    );

    return html;
  }

  function htmlToShortcode(html) {
    if (!html || typeof html !== 'string') return '';
    let text = html;

    text = text.replace(/<br\s*\/?>/gi, '\n');
    text = text.replace(/<\/?(div|p|li|blockquote)[^>]*>/gi, '\n');

    text = text.replace(/<(strong|b)\b[^>]*>([\s\S]*?)<\/\1>/gi, '**$2**');
    text = text.replace(/<(em|i)\b[^>]*>([\s\S]*?)<\/\1>/gi, '*$2*');
    text = text.replace(/<u\b[^>]*>([\s\S]*?)<\/u>/gi, '__$1__');

    text = text.replace(/<a\b[^>]*href="([^"]*)"[^>]*>[\s\S]*?<\/a>/gi, '$1');

    text = text.replace(/<[^>]+>/g, '');

    text = text.replace(/&amp;/g, '&');
    text = text.replace(/&lt;/g, '<');
    text = text.replace(/&gt;/g, '>');
    text = text.replace(/&nbsp;/g, ' ');
    text = text.replace(/&quot;/g, '"');

    text = text.replace(/\n{3,}/g, '\n\n');
    text = text.trim();

    return text;
  }

  function formatMessageForDisplay(text) {
    if (!text || typeof text !== 'string') return text || '';
    let formatted = text.replace(/@efb@nq#/g, '<br>');
    formatted = shortcodeToHtml(formatted);
    return formatted;
  }

  function buildRichEditor(msgId, savedValue) {
    const placeholderText = _t('enterYourMessage') || 'Type your reply&hellip;';
    /* The draft is the editor's *text* (htmlToShortcode strips tags and
       decodes entities before saving it), so it must go back in as text: a
       typed "<img onerror=…>" would otherwise be parsed as markup here. */
    const initialHtml = savedValue ? shortcodeToHtml(escHtmlEfb(savedValue).replace(/@efb@nq#/g, '<br>')) : '';

    const sign = (cmd, key, keys, icon) => `<button type="button" class="efb-editor-btn" data-cmd="${cmd}" title="${_t(key)}${keys}" aria-label="${_t(key)}"${icon ? '' : ' aria-pressed="false"'}><i class="bi bi-${icon || 'type-' + cmd}"></i></button>`;
    return `
    <div class="efb-reply-section ${isRtl() ? 'rtl-text' : ''} efb p-2" id="replay_section__emsFormBuilder">
      <div class="efb-reply-label" id="label_replyM_efb">
        <i class="bi bi-reply"></i> ${_t('reply')}:
      </div>
      <!-- Toolbar -->
      <div class="efb-editor-toolbar" id="efb_editor_toolbar">
        ${sign('bold', 'rtBold', ' (Ctrl+B)')}
        ${sign('italic', 'rtItalic', ' (Ctrl+I)')}
        ${sign('underline', 'rtUnderline', ' (Ctrl+U)')}
        <span class="efb-editor-toolbar-sep"></span>
        ${sign('removeFormat', 'clearFormatting', '', 'eraser')}
        ${_buildAttachToolbarBtn(msgId)}
      </div>
      <!-- Editable Area -->
      <div class="efb-rich-editor"
           id="efb_rich_editor"
           contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="label_replyM_efb"
           data-placeholder="${placeholderText}"
           data-id="${msgId}"
           spellcheck="true">${initialHtml}</div>
      <!-- Hidden textarea for compatibility -->
      <textarea class="efb-editor-raw" id="replayM_emsFormBuilder" rows="5" data-id="${msgId}">${savedValue || ''}</textarea>
    </div>`;
  }

  function initRichEditor(msgId) {
    const editor = document.getElementById('efb_rich_editor');
    const raw = document.getElementById('replayM_emsFormBuilder');
    const toolbar = document.getElementById('efb_editor_toolbar');
    if (!editor || !raw || !toolbar) return;

    toolbar.addEventListener('click', function (e) {
      const btn = e.target.closest('.efb-editor-btn');
      if (!btn) return;
      e.preventDefault();
      const cmd = btn.dataset.cmd;
      if (!cmd) return;

      editor.focus();
      document.execCommand(cmd, false, null);
      _syncRawFromEditor(editor, raw, msgId);
      _updateToolbarState(toolbar);
    });

    editor.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey) {
        switch (e.key.toLowerCase()) {
          case 'b':
            e.preventDefault();
            document.execCommand('bold', false, null);
            break;
          case 'i':
            e.preventDefault();
            document.execCommand('italic', false, null);
            break;
          case 'u':
            e.preventDefault();
            document.execCommand('underline', false, null);
            break;
        }
        _syncRawFromEditor(editor, raw, msgId);
        _updateToolbarState(toolbar);
      }
    });

    editor.addEventListener('input', function () {
      _syncRawFromEditor(editor, raw, msgId);
      var replyBtn = document.getElementById('replayB_emsFormBuilder');
      if (replyBtn && replyBtn.classList.contains('disabled')) {
        replyBtn.classList.remove('disabled');
      }
    });

    document.addEventListener('selectionchange', function () {
      if (document.activeElement === editor) {
        _updateToolbarState(toolbar);
      }
    });

    editor.addEventListener('paste', function (e) {
      e.preventDefault();
      const text = (e.clipboardData || window.clipboardData).getData('text/plain');
      document.execCommand('insertText', false, text);
    });
  }

  function _syncRawFromEditor(editor, raw, msgId) {
    const shortcode = htmlToShortcode(editor.innerHTML);
    raw.value = shortcode;
    if (typeof localStorage !== 'undefined' && msgId) {
      localStorage.setItem('replayM_emsFormBuilder_' + msgId, shortcode);
    }
  }

  function _updateToolbarState(toolbar) {
    const buttons = toolbar.querySelectorAll('.efb-editor-btn[data-cmd]');
    buttons.forEach(function (btn) {
      const cmd = btn.dataset.cmd;
      if (cmd === 'removeFormat') return;
      btn.setAttribute('aria-pressed', btn.classList.toggle('active', document.queryCommandState(cmd)));
    });
  }

  function buildReplyActions(msgId, isPanel, track) {
    const uploadHtml = buildFileUploadArea(msgId, isPanel, track);
    return `
    <div class="efb-reply-actions efb pb-2">
      <button type="button" class="efb-reply-btn" id="replayB_emsFormBuilder"
              onclick="fun_send_replayMessage_emsFormBuilder(${msgId})">
        <i class="bi bi-reply"></i> ${_t('reply')}
      </button>
      <p class="efb-reply-status" id="replay_state__emsFormBuilder" role="status" aria-live="polite" style="unicode-bidi:plaintext"></p>
    </div>
    ${uploadHtml}`;
  }

  function buildAdminResponseBody(indx, formType) {
    const msg_id = valueJson_ws_messages[indx].msg_id;
    const userIp = valueJson_ws_messages[indx].ip;
    const track = valueJson_ws_messages[indx].track;
    const date = valueJson_ws_messages[indx].date;
    const content = efbParseJson(replaceContentMessageEfb(valueJson_ws_messages[indx].content, true));

    let by = valueJson_ws_messages[indx].read_by !== null ? valueJson_ws_messages[indx].read_by : "Unkown";
    if (by == 1) { by = 'Admin'; } else if (by == 0 || by.length == 0 || by.length == -1) { by = '#first'; }

    const m = fun_emsFormBuilder_show_messages(content, by, userIp, track, date);

    form_type_emsFormBuilder = formType;

    let replySection = '';
    if (formType !== 'subscribe' && formType !== 'register' && formType !== 'survey') {
      const savedValue = localStorage.getItem('replayM_emsFormBuilder_' + msg_id) || '';
      replySection = buildRichEditor(msg_id, savedValue) + buildReplyActions(msg_id, true, track);
    }

    /* F14 (admin only; entries-efb.js): the entry's star, status and actions above, its notes and history
       below the answers, apart from the conversation the visitor sees. */
    const entHead = typeof window.efb_entries_viewer_head_efb === 'function' ? window.efb_entries_viewer_head_efb(msg_id) : '';
    const entExtra = typeof window.efb_entries_viewer_extra_efb === 'function' ? window.efb_entries_viewer_extra_efb(msg_id) : '';
    const body = `
      <div class="efb-resp-viewer efb-resp-panel ${isRtl() ? 'rtl-text' : ''}">
        ${entHead}
        <div class="efb-resp-messages ${isRtl() ? 'rtl-text' : ''}" id="resp_efb">${m}</div>
        ${entExtra}
        ${replySection}
      </div>`;

    return body;
  }

  function buildPublicResponseBody(value, content) {
    const msg_id = value.msg_id;
    const track = value.track;
    const date = value.date;
    const val = efbParseJson(replaceContentMessageEfb(value.content, true));
    let m = fun_emsFormBuilder_show_messages(val, '#first', '', track, date);

    for (let c of content) {
      const cval = efbParseJson(c.content);
      m += `<div class="efb mb-3"><div class="efb clearfix">${fun_emsFormBuilder_show_messages(cval, c.rsp_by, '', track, c.date)}</div></div>`;
    }

    const savedValue = '';
    const uploadHtml = buildFileUploadArea(msg_id, false, track);
    const replySection = buildRichEditor(msg_id, savedValue) + `
    <div class="efb-reply-actions">
      <button type="button" class="efb-reply-btn" id="replayB_emsFormBuilder"
              onclick="fun_send_replayMessage_emsFormBuilder(${msg_id})">
        <i class="bi bi-reply"></i> ${typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text ? ajax_object_efm.text.reply : _t('reply')}
      </button>
      ${typeof efb_var !== 'undefined' && efb_var && typeof efb_var.reply_captcha === 'string' && efb_var.reply_captcha ? `<div class="efb efb-reply-captcha mx-3"${typeof efb_reply_pass_efb === 'function' && efb_reply_pass_efb(sessionStorage.getItem('track')) ? ' hidden' : ''}>${efb_var.reply_captcha}</div>` : ''}
      <div class="efb efb-hp" aria-hidden="true" inert style="position:absolute;inset-inline-start:-10000px;inline-size:1px;block-size:1px;overflow:hidden"><label for="efb-hp-reply">Leave this field empty</label><input type="text" id="efb-hp-reply" name="efb_url_reply" value="" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore data-bwignore data-form-type="other"></div>
      <p class="efb-reply-status" id="replay_state__emsFormBuilder" role="status" aria-live="polite" style="unicode-bidi:plaintext"></p>
    </div>
    ${uploadHtml}`;

    const body = `
    <div class="efb-resp-viewer ${isRtl() ? 'rtl-text' : ''}">
      <div class="efb-resp-messages ${isRtl() ? 'rtl-text' : ''}" id="resp_efb">${m}</div>
      ${replySection}
    </div>`;

    return body;
  }

  function initAfterRender(msgId, isPanel) {
    if (isPanel && typeof window.efb_entries_viewer_init_efb === 'function') window.efb_entries_viewer_init_efb(msgId);
    initFileUpload(msgId);

    initRichEditor(msgId);

    const tracker = document.getElementById('body_efb-track');
    if (tracker) {
      const prefersReducedMotion = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const trackerTop = tracker.getBoundingClientRect().top + window.pageYOffset;

      window.scrollTo({
        top: Math.max(0, trackerTop - 24),
        behavior: prefersReducedMotion ? 'auto' : 'smooth'
      });
    } else if (isPanel) {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /* In the panel the answers read from the top (G4-6); the visitor's box opens on the newest message. */
    const chatHistory = document.getElementById('resp_efb');
    if (chatHistory && !isPanel) {
      if (!_siteStylesButtons()) chatHistory.parentElement.classList.add('efb-hold');
      setTimeout(showNewestMessage, 50);
    }
  }

  /* The head of the newest message at the top of the box (as far as the box scrolls), so a long one reads from its start. */
  function showNewestMessage() {
    const box = document.getElementById('resp_efb');
    const cards = box ? box.querySelectorAll('.efb-msg-card') : [];
    if (cards.length) box.scrollTop += cards[cards.length - 1].getBoundingClientRect().top - box.getBoundingClientRect().top - 8;
  }

  /* Does the site's own CSS (the theme's, the owner's) name the buttons of the box? Then it decides about them. The
     plugin's own rules stand together, from the palette to the last .efb-hold, also where a cache plugin joins the files. */
  function _siteStylesButtons() {
    return Array.prototype.some.call(document.styleSheets, function (sheet) {
      let rules = [];
      try { rules = Array.prototype.map.call(sheet.cssRules, function (rule) { return rule.cssText; }); } catch (e) { return false; } // a stylesheet of another site cannot be read
      const hold = rules.map(function (r) { return r.indexOf('.efb-hold') === 0; });
      const last = hold.lastIndexOf(true), first = last < 0 ? 0 : rules.findIndex(function (r) { return r.indexOf('--efb-resp-bg-track:') > 0; });
      return rules.some(function (r, i) { return (i < first || i > last) && /\.efb-(editor|attach|reply|msg-dl)-btn/.test(r); });
    });
  }

  function getEditorValue() {
    const raw = document.getElementById('replayM_emsFormBuilder');
    if (!raw) return '';
    let value = raw.value;
    value = value.replace(/\n/g, '@efb@nq#');
    return value;
  }

  function _buildAttachToolbarBtn(msgId) {
    if (typeof setting_emsFormBuilder !== 'undefined' &&
      setting_emsFormBuilder.hasOwnProperty('dsupfile') &&
      setting_emsFormBuilder.dsupfile == false &&
      typeof efb_var !== 'undefined' && !efb_var.hasOwnProperty('setting')) {
      return '';
    }

    const isPro = typeof pro_efb !== 'undefined' && pro_efb === true;
    const attachTitle = _t('dsupfile') || 'Attach file';
    const proText = _t('fieldAvailableInProversion') || 'Available in Pro version';
    const titleupload = _t('file') || 'File Upload';
    if (!isPro) {
      return `
        <span class="efb-editor-toolbar-sep"></span>
        <button type="button" class="efb-editor-btn efb-attach-btn efb-attach-disabled"
                id="efb_attach_btn" title="${proText}" data-id="${msgId}" aria-label="${attachTitle}: ${proText}"
                onclick="efb_upgrade_prompt_efb({feature:'setting:reply_attachments', fallback:'free_plus', origin:'responses', opener:this})">
          <i class="bi bi-paperclip"></i>
          <span class="efb-attach-pro-tag"><i class="bi bi-gem"></i></span>
        </button>`;
    }

    return `
      <span class="efb-editor-toolbar-sep"></span>
      <button type="button" class="efb-editor-btn efb-attach-btn" id="efb_attach_btn"
              title="${titleupload}" aria-label="${titleupload}" data-id="${msgId}">
        <i class="bi bi-paperclip" aria-hidden="true"></i>
      </button>
      <input type="file" class="efb-upload-input" id="resp_file_efb_" name="file" data-id="${msgId}" multiple aria-label="${titleupload}" tabindex="-1">`;
  }

  function buildFileUploadArea(msgId, isPanel, track) {

    _rememberResponseUploadContext(msgId, track, isPanel);
    if (typeof setting_emsFormBuilder !== 'undefined' &&
      setting_emsFormBuilder.hasOwnProperty('dsupfile') &&
      setting_emsFormBuilder.dsupfile == false &&
      typeof efb_var !== 'undefined' && !efb_var.hasOwnProperty('setting')) {
      return '';
    }

    let closeBtn = '';
    if (isPanel) {
      const isOpen = typeof stock_state_efb !== 'undefined' && stock_state_efb === true;
      closeBtn = `<button type="button" class="efb-close-resp-btn ${isOpen ? 'open-state' : ''}"
                    onclick="closed_resp_emsFormBuilder(${msgId})"
                    data-state="${isOpen ? 1 : 0}" id="respStateEfb" disabled>
                    ${isOpen ? _t('open') : _t('close')}
                  </button>`;
    }

    return `
    <div class="efb efb-upload-zone d-none" id="efb_upload_zone">
      <div class="efb efb-upload-file-list d-none" id="efb_upload_file_list"></div>
      <div class="efb efb-upload-progress d-none" id="resp_file_efb-prG">
        <div class=" efb efb-upload-progress-bar d-none" id="resp_file_efb-prA">
          <div class="efb-upload-progress-fill" id="resp_file_efb-prB" role="progressbar" style="width:0%">0%</div>
        </div>
      </div>
    </div>
    ${closeBtn}`;
  }

  function initFileUpload(msgId) {
    const attachBtn = document.getElementById('efb_attach_btn');
    const fileInput = document.getElementById('resp_file_efb_');
    const uploadZone = document.getElementById('efb_upload_zone');
    const fileList = document.getElementById('efb_upload_file_list');

    if (!attachBtn || !fileInput) return;

    if (attachBtn.dataset.efbBound) return;
    attachBtn.dataset.efbBound = '1';

    attachBtn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      fileInput.click();
    });

    fileInput.addEventListener('change', function () {
      if (this.files && this.files.length) {
        Array.prototype.forEach.call(this.files, function (file) {
          _handleFileSelected(file, msgId, uploadZone, attachBtn);
        });
        this.value = '';
      }
    });

    const editor = document.getElementById('efb_rich_editor');
    if (editor) {
      editor.addEventListener('dragover', function (e) {
        e.preventDefault();
        editor.classList.add('efb-editor-dragover');
      });
      editor.addEventListener('dragleave', function () {
        editor.classList.remove('efb-editor-dragover');
      });
      editor.addEventListener('drop', function (e) {
        e.preventDefault();
        editor.classList.remove('efb-editor-dragover');
        if (e.dataTransfer.files && e.dataTransfer.files.length) {
          Array.prototype.forEach.call(e.dataTransfer.files, function (file) {
            _handleFileSelected(file, msgId, uploadZone, attachBtn);
          });
        }
      });
    }

    if (fileList) {
      fileList.addEventListener('click', function (e) {
        const removeBtn = e.target.closest('.efb-upload-file-remove');
        if (!removeBtn) return;
        e.preventDefault();
        _handleFileRemoved(uploadZone, null, fileInput, attachBtn, removeBtn.dataset.uploadId);
      });
    }
  }

  function _createResponseUploadId() {
    _respUploadSeq++;
    return 'resp_file_efb_' + Date.now() + '_' + _respUploadSeq;
  }

  function _formatUploadFileName(name) {
    return name.length > 30 ? name.slice(0, 27) + '…' : name;
  }

  function _renderUploadFileInfo(file, uploadId, uploadZone, attachBtn) {
    const fileList = document.getElementById('efb_upload_file_list');
    if (!fileList) return;

    const fileInfo = document.createElement('div');
    fileInfo.className = 'efb efb-upload-file-info p-1 px-2 my-1 d-block';
    fileInfo.id = 'efb_upload_file_info_' + uploadId;
    fileInfo.dataset.uploadId = uploadId;

    const icon = document.createElement('i');
    icon.className = 'bi bi-file-earmark';

    const fileName = document.createElement('span');
    fileName.className = 'efb-upload-file-name';
    fileName.title = file.name;
    fileName.textContent = _formatUploadFileName(file.name);

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'efb-upload-file-remove';
    removeBtn.title = `${_t('removeTheFile')}: ${file.name}`;
    removeBtn.setAttribute('aria-label', removeBtn.title);
    removeBtn.dataset.uploadId = uploadId;

    const removeIcon = document.createElement('i');
    removeIcon.className = 'bi bi-x-lg';
    removeBtn.appendChild(removeIcon);

    const progress = document.createElement('div');
    progress.className = 'efb efb-upload-progress';
    progress.id = uploadId + '-prG';

    const progressBar = document.createElement('div');
    progressBar.className = 'efb efb-upload-progress-bar d-block';
    progressBar.id = uploadId + '-prA';

    const progressFill = document.createElement('div');
    progressFill.className = 'efb-upload-progress-fill';
    progressFill.id = uploadId + '-prB';
    progressFill.setAttribute('role', 'progressbar');
    progressFill.style.width = '0%';
    progressFill.textContent = '0%';

    progressBar.appendChild(progressFill);
    progress.appendChild(progressBar);

    fileInfo.appendChild(icon);
    fileInfo.appendChild(fileName);
    fileInfo.appendChild(removeBtn);
    fileList.appendChild(fileInfo);
    fileList.appendChild(progress);

    fileList.classList.remove('d-none');
    if (uploadZone) uploadZone.classList.remove('d-none');
    if (attachBtn) attachBtn.classList.add('efb-attach-active');
  }

  function _isResponseUploadId(id) {
    return typeof id === 'string' && (id === 'resp_file_efb' || id.indexOf('resp_file_efb_') === 0);
  }

  /* A reply goes with its files: the ones on their way are waited for; the sentence about one that did not arrive ('' =
     none) keeps the reply here, where the file can be taken away or attached again. */
  async function _replyFilesHeld() {
    if (typeof files_emsFormBuilder === 'undefined') return '';
    const of = function (state) { return files_emsFormBuilder.find(function (x) { return x && _isResponseUploadId(x.id_) && Number(x.state) === state; }); };
    while (of(1)) await new Promise(function (r) { setTimeout(r, 300); });
    const bad = of(3);
    return bad ? (bad.file ? bad.file.name + ': ' : '') + efb_rv_plain_efb(bad.m) : '';
  }

  function _updateUploadZoneState(uploadZone, attachBtn) {
    const fileList = document.getElementById('efb_upload_file_list');
    const hasFiles = !!(fileList && fileList.querySelector('.efb-upload-file-info'));

    if (fileList) fileList.classList.toggle('d-none', !hasFiles);
    if (uploadZone) uploadZone.classList.toggle('d-none', !hasFiles);
    if (attachBtn) attachBtn.classList.toggle('efb-attach-active', hasFiles);
  }

  function _handleFileSelected(file, msgId, uploadZone, attachBtn) {
    if (typeof validExtensions_efb_fun === 'function') {
      if (!validExtensions_efb_fun('allformat', file.type, 0, file.name)) {
        const m = _t('pleaseUploadA') || 'Please upload a valid file';
        if (typeof alert_message_efb === 'function') {
          alert_message_efb('', m.replace('NN', `${_t('media')}, ${_t('document')} ${_t('or')} ${_t('zip')}`), 4, 'danger');
        }
        return;
      }
    }

    const uploadId = _createResponseUploadId();
    _renderUploadFileInfo(file, uploadId, uploadZone, attachBtn);

    if (typeof window !== 'undefined') window.fileEfb = file;

    if (typeof files_emsFormBuilder !== 'undefined' && typeof sessionPub_emsFormBuilder !== 'undefined') {
      files_emsFormBuilder.push({
        id_: uploadId,
        value: '@file@',
        state: 0,
        url: '',
        type: 'file',
        name: 'file',
        session: sessionPub_emsFormBuilder,
        amount: 0
      });

      const reader = new FileReader();
      reader.onload = function () {
        const idx = files_emsFormBuilder.findIndex(function (x) { return x.id_ === uploadId; });
        if (idx !== -1) files_emsFormBuilder[idx].url = reader.result;
      };
      reader.readAsDataURL(file);

      if (typeof fun_upload_file_api_emsFormBuilder === 'function') {
        fun_upload_file_api_emsFormBuilder(uploadId, 'allformat', 'resp', file, _responseUploadOptions(msgId));
      }
    }
  }

  function _handleFileRemoved(uploadZone, fileInfo, fileInput, attachBtn, uploadId) {
    const idsToRemove = [];
    const fileList = document.getElementById('efb_upload_file_list');

    if (uploadId) {
      idsToRemove.push(uploadId);
    } else if (fileList) {
      fileList.querySelectorAll('.efb-upload-file-info[data-upload-id]').forEach(function (item) {
        idsToRemove.push(item.dataset.uploadId);
      });
    } else {
      idsToRemove.push('resp_file_efb');
    }

    idsToRemove.forEach(function (id) {
      const item = document.getElementById('efb_upload_file_info_' + id);
      if (item) item.remove();
      const progress = document.getElementById(id + '-prG');
      if (progress) progress.remove();
    });

    if (fileInput) fileInput.value = '';

    if (typeof files_emsFormBuilder !== 'undefined') {
      for (let i = files_emsFormBuilder.length - 1; i >= 0; i--) {
        if (idsToRemove.indexOf(files_emsFormBuilder[i].id_) !== -1) {
          files_emsFormBuilder.splice(i, 1);
        }
      }
    }

    if (typeof sendBack_emsFormBuilder_pub !== 'undefined') {
      for (let i = sendBack_emsFormBuilder_pub.length - 1; i >= 0; i--) {
        if (sendBack_emsFormBuilder_pub[i] &&
          idsToRemove.indexOf(sendBack_emsFormBuilder_pub[i].id_) !== -1) {
          sendBack_emsFormBuilder_pub.splice(i, 1);
        }
      }
    }

    _updateUploadZoneState(uploadZone, attachBtn);

    if (!fileList || !fileList.querySelector('.efb-upload-file-info')) {
      const prG = document.getElementById('resp_file_efb-prG');
      const prA = document.getElementById('resp_file_efb-prA');
      const prB = document.getElementById('resp_file_efb-prB');
      if (prG) prG.classList.add('d-none');
      if (prA) { prA.classList.remove('d-block'); prA.classList.add('d-none'); }
      if (prB) { prB.style.width = '0%'; prB.textContent = '0%'; }
      if (typeof window !== 'undefined') window.fileEfb = null;
    }
  }

  /* A sent reply owns its attachments from now on, so the composer has to go
     back to empty: the chips, their progress rows, the pending-file
     bookkeeping and the highlighted paperclip all belonged to the message
     that just left. Leaving them on screen makes the next reply look like it
     is carrying files it will never send. */
  function _resetReplyUploads() {
    _handleFileRemoved(
      document.getElementById('efb_upload_zone'),
      null,
      document.getElementById('resp_file_efb_'),
      document.getElementById('efb_attach_btn')
    );
    const legacyName = document.getElementById('name_attach_efb');
    if (legacyName) legacyName.innerHTML = _t('file');
  }

  /* F18: after a plan change in the page, a locked paperclip of an open reply box becomes the
     real one (the upload area itself is drawn on every plan). Returns true when it changed. */
  function refreshAttachButton() {
    const locked = document.querySelector('#efb_attach_btn.efb-attach-disabled');
    if (!locked || !(typeof pro_efb !== 'undefined' && pro_efb === true)) return false;
    const msgId = locked.getAttribute('data-id') || '';
    const holder = document.createElement('div');
    holder.innerHTML = _buildAttachToolbarBtn(msgId);
    const btn = holder.querySelector('#efb_attach_btn');
    const input = holder.querySelector('#resp_file_efb_');
    if (!btn) return false;
    const old = document.getElementById('resp_file_efb_');
    if (old && input) old.remove();
    locked.replaceWith(btn);
    if (input) btn.insertAdjacentElement('afterend', input);
    initFileUpload(msgId);
    return true;
  }

  return {
    refreshAttachButton: refreshAttachButton,
    buildAdminResponseBody: buildAdminResponseBody,
    buildPublicResponseBody: buildPublicResponseBody,
    buildRichEditor: buildRichEditor,
    buildReplyActions: buildReplyActions,
    buildFileUploadArea: buildFileUploadArea,
    initAfterRender: initAfterRender,
    showNewestMessage: showNewestMessage,
    initRichEditor: initRichEditor,
    initFileUpload: initFileUpload,
    getEditorValue: getEditorValue,
    shortcodeToHtml: shortcodeToHtml,
    htmlToShortcode: htmlToShortcode,
    formatMessageForDisplay: formatMessageForDisplay,
    isResponseUploadId: _isResponseUploadId,
    replyFilesHeld: _replyFilesHeld,
    resetReplyUploads: _resetReplyUploads,
    _handleFileRemoved: _handleFileRemoved
  };

})();

/**
 * Is this copy of the response viewer running inside wp-admin?
 *
 * The panel and the public page draw the box with the same script, but the
 * palette from Colors & Fonts is for the public box only - the dialog says so
 * under its own preview, and it is the reason nothing here writes to :root on
 * an admin screen. A dark public palette applied in here would repaint the
 * administrator's own inbox to match a visitor's theme.
 *
 * The flag is set where ajax_object_efm is localized for the panel; the body
 * class is wp-admin's own and stands in on any other admin screen that loads
 * this file without that payload.
 */
function efb_is_admin_screen_efb() {
  if (typeof ajax_object_efm !== 'undefined' && ajax_object_efm && ajax_object_efm.admin_screen) return true;
  return !!(document.body && document.body.classList.contains('wp-admin'));
}

let _efbRespColorsApplied = false;
function efb_apply_resp_colors() {
  if (_efbRespColorsApplied) return;
  _efbRespColorsApplied = true;

  // wp-admin keeps the shipped palette, whatever the site was customised to.
  if (efb_is_admin_screen_efb()) return;

  let s = null;
  try {
    if (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.setting && ajax_object_efm.setting[0]) {
      const raw = ajax_object_efm.setting[0].setting;
      s = typeof raw === 'string' ? efbParseJson(raw) : raw;
    }
  } catch (e) {  }

  if (!s) {
    try {
      if (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.respPrimary) {
        s = ajax_object_efm;
      }
    } catch (e) {  }
  }

  if (!s) return;

  const defaults = {
    respPrimary: '#3644d2',
    respPrimaryDark: '#202a8d',
    respAccent: '#ffc107',
    respText: '#1a1a2e',
    respTextMuted: '#657096',
    respBgCard: '#ffffff',
    respBgMeta: '#f6f7fb',
    respBgTrack: '#ffffff',
    respBgResp: '#f8f9fd',
    respBgEditor: '#ffffff',
    respEditorText: '#1a1a2e',
    respEditorPh: '#a0aec0',
    respBtnText: '#ffffff',
    respFontFamily: 'inherit',
    respFontSize: '0.9rem',
  };

  const map = {
    respPrimary: '--efb-resp-primary',
    respPrimaryDark: '--efb-resp-primary-dark',
    respAccent: '--efb-resp-accent',
    respText: '--efb-resp-text',
    respTextMuted: '--efb-resp-text-muted',
    respBgCard: '--efb-resp-bg-card',
    respBgMeta: '--efb-resp-bg-meta',
    respBgTrack: '--efb-resp-bg-track',
    respBgResp: '--efb-resp-bg-resp',
    respBgEditor: '--efb-resp-bg-editor',
    respEditorText: '--efb-resp-editor-text',
    respEditorPh: '--efb-resp-editor-ph',
    respBtnText: '--efb-resp-btn-text',
    respFontFamily: '--efb-resp-font-family',
    respFontSize: '--efb-resp-font-size',
  };

  const root = document.documentElement;

  const customFontRaw = s.respCustomFont || '';
  if (customFontRaw) {
    try {
      const cf = typeof customFontRaw === 'string' ? JSON.parse(customFontRaw) : customFontRaw;
      if (cf && cf.url) {
        let link = document.getElementById('efbCustomFontLink');
        if (!link) {
          link = document.createElement('link');
          link.id = 'efbCustomFontLink';
          link.rel = 'stylesheet';
          document.head.appendChild(link);
        }
        link.href = cf.url;
      }
    } catch (e) {  }
  }

  const fontFamilyVal = s.respFontFamily || '';
  if (fontFamilyVal && fontFamilyVal !== 'inherit' && !customFontRaw) {
    /* SEC-02 (owner decision 9): the fonts are the plugin's own files (public/assets/fonts, bundled by the release
       build), never Google Fonts or jsDelivr. A form page gets the address from the server (resp_font_css: '' when the
       font is not bundled); an admin screen asks for the bundled file by its folder. */
    const builtinFontDirs = {
      "Vazirmatn, Tahoma, sans-serif": 'vazirmatn', "Vazir, Tahoma, sans-serif": 'vazir', "Sahel, Tahoma, sans-serif": 'sahel',
      "Samim, Tahoma, sans-serif": 'samim', "'Shabnam', Tahoma, sans-serif": 'shabnam', "Parastoo, Tahoma, sans-serif": 'parastoo',
      "Gandom, Tahoma, sans-serif": 'gandom', "Lalezar, Tahoma, sans-serif": 'lalezar', "Cairo, Tahoma, sans-serif": 'cairo',
      "Tajawal, Tahoma, sans-serif": 'tajawal', "'Noto Sans Arabic', Tahoma, sans-serif": 'noto-sans-arabic',
      "'IBM Plex Sans Arabic', Tahoma, sans-serif": 'ibm-plex-sans-arabic', "Amiri, Tahoma, serif": 'amiri',
      "'Noto Kufi Arabic', Tahoma, sans-serif": 'noto-kufi-arabic', "'Inter', sans-serif": 'inter', "'Roboto', sans-serif": 'roboto',
      "'Open Sans', sans-serif": 'open-sans',
    };
    const pluginUrl = (efb_var.images && efb_var.images.plugin_url) || efb_var.plugin_url || '';
    const builtinFontCssMap = {};
    if (typeof efb_var.resp_font_css === 'string') builtinFontCssMap[fontFamilyVal] = efb_var.resp_font_css;
    else if (builtinFontDirs[fontFamilyVal] && pluginUrl) builtinFontCssMap[fontFamilyVal] = String(pluginUrl).replace(/\/?$/, '/') + 'public/assets/fonts/' + builtinFontDirs[fontFamilyVal] + '/font.css';
    const builtinUrl = builtinFontCssMap[fontFamilyVal];
    if (builtinUrl) {
      let bLink = document.getElementById('efbBuiltinFontLink');
      if (!bLink) {
        bLink = document.createElement('link');
        bLink.id = 'efbBuiltinFontLink';
        bLink.rel = 'stylesheet';
        document.head.appendChild(bLink);
      }
      bLink.href = builtinUrl;
    }
  }

  for (const [key, cssVar] of Object.entries(map)) {
    const val = s[key] || defaults[key];
    if (val && val !== defaults[key]) {
      root.style.setProperty(cssVar, val);
    }
  }

  const primary = s.respPrimary || defaults.respPrimary;
  if (primary !== defaults.respPrimary) {
    const hex2rgba = (hex, a) => {
      const r = parseInt(hex.slice(1, 3), 16);
      const g = parseInt(hex.slice(3, 5), 16);
      const b = parseInt(hex.slice(5, 7), 16);
      return `rgba(${r},${g},${b},${a})`;
    };
    root.style.setProperty('--efb-resp-primary-08', hex2rgba(primary, 0.08));
    root.style.setProperty('--efb-resp-primary-10', hex2rgba(primary, 0.10));
    root.style.setProperty('--efb-resp-primary-06', hex2rgba(primary, 0.06));
    root.style.setProperty('--efb-resp-border', hex2rgba(primary, 0.12));
    root.style.setProperty('--efb-resp-shadow', `0 2px 16px ${hex2rgba(primary, 0.07)}`);
    root.style.setProperty('--efb-resp-shadow-hover', `0 4px 24px ${hex2rgba(primary, 0.13)}`);
  }
}

/* F05: the text of a choice answer in the viewer: "Other: <text>", or the label with its stored value (ov) beside it
 * when they differ. c comes from the escaped tree; label = the html already built for it (default: c.value). */
function efbChoiceTextEfb(c, label) {
  let out = label !== undefined ? label : String(c.value == null ? '' : c.value);
  if (c.other == '1') return `${(efb_var.text && efb_var.text.otherOpt) || 'Other'}: <bdi>${out}</bdi>`;
  if (c.ov !== undefined && c.ov !== null && String(c.ov) !== '' && String(c.ov).replace(/@efb!$/, '') !== String(c.value).replace(/@efb!$/, '')) {
    out += ` <small class="efb efb-msg-ov text-muted" dir="auto">(${String(c.ov).replaceAll('@efb!', ', ').replace(/,\s*$/, '')})</small>`;
  }
  return out;
}
/* F09: the answers of an entry split into the repeater groups' rows ({g: {name, rows: {ri: [answers]}}}) and the
   rest; null for an entry without rows (old entries: nothing changes). */
function efbRptViewerSplitEfb(content) {
  if (!Array.isArray(content) || !content.some((c) => c && c.rg !== undefined && c.ri !== undefined)) return null;
  const groups = {};
  content.forEach((c) => { if (c && c.type === 'repeater' && c.id_ !== undefined) groups[c.id_] = { id: c.id_, name: c.name || '', rows: {} }; });
  const rest = [];
  content.forEach((c) => {
    if (c && c.rg !== undefined && c.ri !== undefined && groups[c.rg] && /^\d{1,4}$/.test(String(c.ri))) {
      (groups[c.rg].rows[String(c.ri)] = groups[c.rg].rows[String(c.ri)] || []).push(c);
    } else rest.push(c);
  });
  return { groups, rest };
}
/* F09: one group's block: its title and number of rows, then a card per row (the values are escaped already). */
function efbRptViewerBlockEfb(g, sum, render) {
  const T = (k, fb) => (efb_var.text && efb_var.text[k]) || fb;
  const loc = (efb_var && (efb_var.wp_lan || efb_var.language)) || 'en_US';
  const num = (n) => (typeof window !== 'undefined' && window.EFBRepeaterCore ? window.EFBRepeaterCore.digits(String(n), loc) : String(n));
  const keys = Object.keys(g.rows).map(Number).sort((a, b) => a - b);
  const count = sum && sum.value !== undefined ? String(sum.value) : String(keys.length);
  const name = g.name || (sum && sum.name) || '';
  let h = `<div class="efb efb-msg-field-block efb-msg-rpt" data-rpt="${g.id}" data-name="${name}">`
    + `<div class="efb efb-msg-field-row efb-msg-rpt-head"><span class="efb-msg-field-label" data-csv-key="${String(T('rptCount', '%s (count)')).replace('%s', name)}">${name}:</span> <span class="efb-msg-field-value" data-csv="${count}"><bdi>${String(typeof efb_n_efb === 'function' ? efb_n_efb('rptRowsCount', count, '%s row', '%s rows') : T('rptRowsCount', '%s rows')).replace('%s', num(count))}</bdi></span></div>`
    + `<div class="efb efb-msg-rpt-rows">`;
  keys.forEach((ri, i) => {
    h += `<div class="efb efb-msg-rpt-row" data-ri="${ri}" role="group" aria-label="${String(T('rowN', 'Row %s')).replace('%s', num(i + 1))}">`
      + `<div class="efb efb-msg-rpt-title">${String(T('rowN', 'Row %s')).replace('%s', num(i + 1))}</div>`
      + `<div class="efb efb-msg-rpt-body">${render(g.rows[String(ri)], true)}</div></div>`;
  });
  return h + '</div></div>';
}
/* F09: the CSV column of a viewer row: "Group › Field #k" inside a repeater row, the label otherwise. */
function efbCsvKeyEfb(row, lbl) {
  const base = lbl.getAttribute('data-csv-key') || lbl.textContent.trim().replace(/:$/, '').trim();
  const rr = row.closest ? row.closest('.efb-msg-rpt-row') : null;
  if (!rr) return base;
  const blk = rr.closest('.efb-msg-rpt');
  const rows = blk ? Array.prototype.slice.call(blk.querySelectorAll('.efb-msg-rpt-row')) : [rr];
  return `${blk ? blk.getAttribute('data-name') : ''} › ${base} #${rows.indexOf(rr) + 1}`;
}
/* QA2-014: a reply's date on the public page in the site language ("November 25, 2026 at 9:53 PM"), not 2026-11-25 21:53:51. */
function efb_rv_date_efb(d) {
  const m = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d)/.exec(String(d || ''));
  if (!m) return d;
  try { return new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]).toLocaleString(String((typeof efb_var !== 'undefined' && (efb_var.wp_lan || efb_var.language)) || 'en').replace(/_/g, '-'), { dateStyle: 'long', timeStyle: 'short' }); } catch (e) { return d; }
}
/**
 * QA r20 M1: an amount in the reader's language, as Payments\Money::format() writes it in the e-mail (the same decimals
 * and digits; a whole rial or Toman without decimals; the rial's Arabic name; Toman as its phrase). '' for no amount.
 * decimals: the gateway's own (a payment of the framework keeps them in the amount), else the currency's.
 */
function efbMoneyTextEfb(value, currency, decimals) {
  const s = String(value === undefined || value === null ? '' : value).trim();
  const cur = String(currency || '').toUpperCase();
  if (s === '' || !Number.isFinite(Number(s))) return '';
  const loc = String((typeof efb_var !== 'undefined' && efb_var.wp_lan) || (typeof lan_name_emsFormBuilder !== 'undefined' && lan_name_emsFormBuilder) || 'en').replace('_', '-');
  let e = decimals;
  if (typeof e !== 'number') {
    e = /^(BIF|CLP|DJF|GNF|ISK|JPY|KMF|KRW|PYG|RWF|UGX|UYI|VND|VUV|XAF|XOF|XPF)$/.test(cur) ? 0 : (/^(BHD|IQD|JOD|KWD|LYD|OMR|TND)$/.test(cur) ? 3 : (/^(CLF|UYW)$/.test(cur) ? 4 : 2));
    if (cur === '') e = (s.split('.')[1] || '').length;
  }
  if (/^IR[RT]$/.test(cur) && Number(s) % 1 === 0) e = 0;
  const opt = { minimumFractionDigits: e, maximumFractionDigits: e, numberingSystem: /^(ar|ary|arq|arz)(-|$)/i.test(loc) ? 'arab' : (/^(fa|ckb|ps|ur)(-|$)/i.test(loc) ? 'arabext' : 'latn') };
  try {
    if (cur === 'IRT') return String((typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.payToman) || '%s Toman').split('%s').join(new Intl.NumberFormat(loc, opt).format(Number(s)));
    if (cur !== '') Object.assign(opt, { style: 'currency', currency: cur }, cur === 'IRR' && /^ar(-|$)/i.test(loc) ? { currencyDisplay: 'name' } : {});
    const nf = new Intl.NumberFormat(loc, opt);
    // Right to left: the sign isolated (FSI … PDI) keeps its place beside the number, as Money::isolate_sign() does for the mail.
    if (cur !== '' && !opt.currencyDisplay && /^(ar|arq|ary|arz|azb|ckb|dv|fa|haz|he|ku|ps|sd|ug|ur|yi)(-|$)/i.test(loc)) return nf.formatToParts(Number(s)).map((p) => (p.type === 'currency' ? '\u2068' + p.value + '\u2069' : p.value)).join('');
    return nf.format(Number(s));
  } catch (err) { return (s + ' ' + cur).trim(); }
}
/**
 * The money of one stored payment row; twin of Emsfb\Payment_Row::money() (the shapes and their rules are there).
 * @return {{amount: ?string, currency: string, decimals: (number|undefined), text: string}} text '' when it is not known
 */
function efbPayRowMoneyEfb(row) {
  const r = row || {};
  const code = (v) => (typeof v === 'string' && /^[A-Za-z]{3}$/.test(v.trim()) ? v.trim().toUpperCase() : '');
  const fix = (n) => n.toFixed(10).replace(/\.?0+$/, ''); // QA r21 O4: a number, and a text of more than 12 decimals, as decimal() in PHP
  const dec = (v) => {
    if (typeof v !== 'string' && typeof v !== 'number') return null;
    let x = typeof v === 'number' ? fix(v) : v.trim().replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 0x6F0).replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x660).replace(/٬/g, '').replace(/٫/g, '.');
    if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(x)) x = x.replace(/,/g, '');
    if (/^-?\d{1,15}\.\d{13,}$/.test(x)) x = fix(Number(x));
    return /^-?\d{1,15}(\.\d{1,12})?$/.test(x) ? x : null;
  };
  const known = (v) => v !== undefined && v !== null;
  let value = typeof r.value === 'string' || typeof r.value === 'number' ? r.value : null, vcur = '';
  const m = typeof value === 'string' ? value.match(/^\s*(\S+)\s+([A-Za-z]{3})\s*$/) : null;
  if (m) { value = m[1]; vcur = code(m[2]); }
  const all = [r.paymentAmount, r.total, value].map(dec).filter((v) => v !== null);
  const real = all.filter((v) => Number(v) !== 0);
  const amount = real.length ? real[0] : (all.length ? all[0] : null);
  const gw = typeof r.paymentGateway === 'string' ? r.paymentGateway.toLowerCase() : '';
  let currency = code(r.paymentcurrency) || code(r.currency) || vcur;
  if (!currency && !r.pay_uid && (gw === 'persiapay' || gw === 'zarinpal' || ((gw === '' || gw === 'null') && known(r.total) && !known(r.paymentAmount) && value === null))) currency = 'IRR';
  // A payment of the framework keeps its gateway's own decimals ("150000", "12.500"); any other text or number: the currency's.
  const decimals = r.pay_uid && amount === r.paymentAmount && /^\d+(\.\d{2,4})?$/.test(amount) ? (amount.split('.')[1] || '').length : undefined;
  return { amount, currency, decimals, text: amount === null ? '' : efbMoneyTextEfb(amount, currency, decimals) };
}
/**
 * QA r21 O2: the names of a gateway row for a reader (its gateway, method and status); twin of
 * Emsfb\Payment_Row::names() over the server's list (efb_pay_names_efb). What the list does not name stays as stored.
 */
function efbPayRowNamesEfb(row) {
  const n = (typeof window !== 'undefined' && window.efb_pay_names_efb) || {}, r = row || {};
  const v = (k) => (typeof r[k] === 'string' ? r[k] : '');
  const own = (o, k) => (o && typeof o === 'object' && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : null);
  const of = (list, k) => { const x = own(list, k); return typeof x === 'string' && x !== '' ? escHtmlEfb(x) : k; };
  const gw = v('paymentGateway'), me = v('method'), g = of(n.g, gw);
  let m = of(own(n.m, gw), me);
  if (m === me) m = of(own(n.m, ''), me);
  if (me === 'all' || me === 'any' || m.toLowerCase() === g.toLowerCase() || (me !== '' && gw.indexOf(me.toLowerCase()) === 0)) m = ''; // "PayPal · paypal"
  return { gateway: g, method: m, status: of(n.s, v('status')), title: of(n, 't') === 't' ? 'Status' : of(n, 't'), label: of(n, 'p') === 'p' ? '' : of(n, 'p') };
}
function fun_emsFormBuilder_show_messages(content, by, userIp, track, date) {
  /* Single choke point for stored-response XSS: every caller (dashboard list,
   * admin modal, public response box, reply thread) reaches innerHTML through
   * here, so escaping the parsed content and the loose scalars once, on entry,
   * neutralises hostile values for all of them without any render branch below
   * having to remember to escape. Escaping happens exactly once — callers pass
   * raw parsed content and never pre-escape — so there is no double-encoding. */
  // F10-C: rich answers are cleaned from their stored value (the tree below is escaped as text).
  const richSafeEfb = Array.isArray(content) ? content.map((r) => (r && r.fmt === 'html' && typeof r.value === 'string' ? efbRichSafeHtml(r.value.replace(/@efb@dq#/g, '"')) : null)) : [];
  content = escResponseTreeEfb(content);

  /* The stored double-quote token, now that the tree is escaped: &quot; is
     right in element text and in attributes alike. */
  content = (function decodeQuoteTokenEfb(node) {
    if (typeof node === 'string') return node.replace(/@efb@dq#/g, '&quot;');
    if (Array.isArray(node)) return node.map(decodeQuoteTokenEfb);
    if (node && typeof node === 'object') { for (const k in node) { if (Object.prototype.hasOwnProperty.call(node, k)) node[k] = decodeQuoteTokenEfb(node[k]); } }
    return node;
  })(content);
  richSafeEfb.forEach((h, i) => { if (h !== null && content[i] && typeof content[i] === 'object') content[i].__efbRich = h; });
  userIp = escHtmlEfb(userIp);
  track = escHtmlEfb(track);
  // QA1-028: the admin's one date formatter (the site's digits), as in the entries list.
  date = escHtmlEfb(typeof efb_admin_date_efb === 'function' ? efb_admin_date_efb(date) : efb_rv_date_efb(date));
  efb_apply_resp_colors();
  stock_state_efb=false;
  let totalpaid =0;
  content = efb_resp_rows_efb(content, efb_var.text);
  const ipSection = userIp!='' ? `<div class="efb-msg-meta-item"><i class="bi bi-globe2"></i><span class="efb-msg-meta-label">${efb_var.text.ip}:</span><span class="efb-msg-meta-val">${userIp}</span></div>` :''
  let byName = '';
  let byIsAdmin = false;
  if (by == 1) {
     byName = 'Admin'; byIsAdmin = true;
  } else if (by ==''  && (efb_var.hasOwnProperty('user_name') &&  efb_var.user_name.length > 1)){
    byName = efb_var.hasOwnProperty('user_name') &&  efb_var.user_name.length > 1 ? efb_var.user_name : efb_var.text.guest;
  }else if(by==-1){
    byName = 'Admin'; byIsAdmin = true;
  }else if (by==undefined ||by == 0 || by.length == 0 || by.length == -1) {
    byName = efb_var.text.guest;
  }else if(by=='#first'){
    byName = '';
  }else {
    byName = by;
   }
  /* A reply is credited to the sender's WordPress display name, which a
     registered visitor chooses themselves. */
  byName = escHtmlEfb(byName);
  const bySection = byName ? `<div class="efb-msg-sender">
    <div class="efb-msg-avatar ${byIsAdmin ? 'efb-msg-avatar--admin' : ''}"><i class="bi ${byIsAdmin ? 'bi-shield-check' : 'bi-person'}"></i></div>
    <div class="efb-msg-sender-info"><span class="efb-msg-sender-role">${byIsAdmin ? 'Admin' : efb_var.text.by}:</span><span class="efb-msg-sender-name">${byName}</span></div>
  </div>` : '';
  const dlWrapHtml = efb_var.hasOwnProperty('setting') || (typeof setting_emsFormBuilder !== 'undefined' && (setting_emsFormBuilder.activeDlBtn == true || setting_emsFormBuilder.activeDlBtn == '1' || setting_emsFormBuilder.activeDlBtn === 1)) ? `<div class="efb efb-msg-download efb-msg-dl-wrap"><button type="button" class="efb-msg-dl-btn" onclick="toggleDlDropdown_EFB(this)" aria-expanded="false" aria-haspopup="menu" aria-label="${efb_var.text.download}" title="${efb_var.text.download}"><i class="bi bi-download" aria-hidden="true"></i></button></div>` : '';
  // Cards with no sender (the '#first' card) have nothing to pair the actions row
  // against, so the header would collapse to a single flex item stuck at the start
  // edge; anchor the download button to the meta bar's end edge instead.
  const headerHtml = bySection ? `<div class="efb efb-msg-header">
     ${bySection}
     <div class="efb-msg-header-actions">${dlWrapHtml}</div>
    </div>` : '';
  let m = `<div class="efb bg-response efb card-body my-2 py-2 efb-msg-card ${efb_var.rtl == 1 ? 'rtl-text' : ''}">
    ${headerHtml}
    <div class="efb-msg-meta-bar">
      ${ipSection}
      ${track != 0 ? `<div class="efb-msg-meta-item"><i class="bi bi-hash"></i><span class="efb-msg-meta-label">${efb_var.text.trackNo}:</span><span class="efb-msg-meta-val"><bdi dir="ltr">${track}</bdi></span></div>` : ''}
      <div class="efb-msg-meta-item"><i class="bi bi-calendar3"></i><span class="efb-msg-meta-label">${efb_var.text.ddate}:</span><span class="efb-msg-meta-val"><bdi class="efb efb-admin-date">${date}</bdi></span></div>
      ${content.some((x) => x && x.value === '@prv@') ? `<div class="efb-msg-meta-item efb-prv-badge"><i class="bi bi-incognito"></i><span class="efb-msg-meta-val">${(efb_var.text && efb_var.text.prvAnonBadge) || 'Anonymized'}</span></div>` : ''}
      ${bySection ? '' : dlWrapHtml}
    </div>
  <div class="efb-msg-divider"></div>
  <div class="efb-msg-fields">
  `;
  content.sort((a, b) => (efbOrderOf(a) > efbOrderOf(b)) ? 1 : -1);
  let list = []
  let s = false;
  let checboxs=[];
  /* toLocaleString() throws on a currency that is not an ISO code, which
     left the whole response unreadable. */
  const isCurrencyEfb = (v) => typeof v == 'string' && /^[A-Za-z]{3}$/.test(v);
  // QA r20 M1: the prices are in the currency of the payment, wherever its row stands and whichever gateway wrote it.
  let currency = content.reduce((o, r) => o || (r && r.type === 'payment' ? efbPayRowMoneyEfb(r).currency : ''), '') || 'usd';
  let last_type ='';
  /* F09: the rows of a repeater group (rg / ri) are drawn as one block at the group's own row: a card per row
     ("Row 1", "Row 2" …) holding that row's answers with the same branches as any answer; old entries have no rg. */
  const rptEfb = efbRptViewerSplitEfb(content);
  const efbRenderRowsEfb = (rowsList, inRowEfb) => {
  let m = '';
  let checboxs = [];
  /* F17 / P22: a name or address group gets one line in its format's order before its parts (the tree is escaped
     already: the stored na_full, else EFBNameAddr joins the escaped parts). Old answers have no grp. */
  const naSeenEfb = {};
  for (const c of rowsList) {
    if (c && c.grp && !naSeenEfb[c.grp]) {
      naSeenEfb[c.grp] = true;
      const naG = rowsList.filter((x) => x && x.grp === c.grp && x.part);
      let naLine = '';
      if (naG.length > 1) {
        const naGrp = typeof EFBNameAddr !== 'undefined' ? EFBNameAddr.groups(naG)[0] : null;
        naLine = naGrp ? EFBNameAddr.groupText(naGrp, efb_var.wp_lan || '', false) : (naG.find((x) => x.na_full) || {}).na_full || '';
      }
      if (naLine) {
        const naTitle = c.cmp === 'name' ? ((efb_var.text && efb_var.text.nmFull) || 'Full name') : ((efb_var.text && efb_var.text.addrFullLine) || 'Full address');
        m += `<div class="efb efb-msg-field-row efb-na-full"><span class="efb-msg-field-label" data-csv-key="${naTitle}">${naTitle}:</span> <span class="efb-msg-field-value" data-csv="${naLine}" dir="auto" style="unicode-bidi:plaintext"><bdi>${naLine}</bdi></span></div>`;
      }
    }
    if (rptEfb && !inRowEfb && c && c.type === 'repeater' && rptEfb.groups[c.id_]) { m += efbRptViewerBlockEfb(rptEfb.groups[c.id_], c, efbRenderRowsEfb); continue; }
    /* F13: an answer removed by anonymization (stored as @prv@), whatever its type. */
    if (c && c.value === '@prv@') {
      let prvTitle = c.hasOwnProperty('name') ? String(c.name) : '';
      prvTitle = efb_var.text[prvTitle.toLowerCase()] || prvTitle;
      m += `<div class="efb efb-msg-field-row efb-prv-redacted"><span class="efb-msg-field-label">${prvTitle}:</span> <span class="efb-msg-field-value text-muted fst-italic">${(efb_var.text && efb_var.text.prvRedacted) || 'Removed for privacy'}</span></div>`;
      continue;
    }
    if (c.hasOwnProperty('price')){ totalpaid +=Number(c.price)}
    if (typeof c.value === 'number') c.value = String(c.value); // the points of a 1-5 or 0-10 question are stored as a number
    if(c.hasOwnProperty('value') && c.type!="maps"){ c.value = replaceContentMessageEfb(c.value)}
    if(c.hasOwnProperty('qty')){ c.qty = replaceContentMessageEfb(c.qty)}
    if (c.hasOwnProperty('currency') && isCurrencyEfb(c.currency)){ currency = c.currency}
    s = false;
    let value = typeof(c.value)=="string" ? `<span class="efb-formatted">${(typeof EfbResponseViewer !== 'undefined' ? EfbResponseViewer.formatMessageForDisplay(c.value.toString().replaceAll('@efb!', ',').replace(/,\s*$/, '')) : c.value.toString().replaceAll('@efb!', ',').replace(/,\s*$/, ''))}</span>` :'';
    if(c.hasOwnProperty('qty')!=false) value+=`: <b> ${c.qty}</b>`
    if (c.value == "@file@") {
      /* Escaping cannot neutralise a javascript: or data: address, and a
         reply row could carry any url before the server rebuilt replies.
         Only http(s) addresses become links or media sources. */
      c.url = (typeof c.url == "string" && /^https?:\/\//i.test(c.url)) ? c.url : '';
    }
    if (c.value == "@file@" && list.findIndex(x => x == c.url) == -1) {
      s = true;
      /* F07 §9: every file of one field in one row, as cards (a thumbnail for an image, chosen by the
         address's extension, not the row type the server pins to file / dadfile). A private file goes
         through the admin download action. */
      const groupEfb = c.id_ ? rowsList.filter((x) => x && x.value == '@file@' && x.id_ === c.id_ && typeof x.url == 'string' && /^https?:\/\//i.test(x.url) && list.indexOf(x.url) === -1) : [];
      if (groupEfb.length > 1 || (c.id_ob && c.fsz !== undefined)) {
        groupEfb.forEach((g) => list.push(g.url));
        value = efbFileCardsEfb(groupEfb.length ? groupEfb : [c]);
      } else {
      list.push(c.url);
      $name = c.url.slice((c.url.lastIndexOf("/") + 1), (c.url.lastIndexOf(".")));
      const extEfb = efbFileExtEfb(c.url);
      const hrefEfb = efbFileHrefEfb(c.url);
      if (c.type == "Image" || c.type == "image" || ['jpg', 'jpeg', 'png', 'gif', 'webp'].indexOf(extEfb) !== -1) {
        value = `<a href="${hrefEfb}" target="_blank" rel="noopener noreferrer" data-csv="${hrefEfb}"><img src="${hrefEfb}" alt="${c.name}" class="efb img-thumbnail m-1"></a>`
      } else if (efbFileIsPrivateEfb(c.url)) {
        value = `<a class="efb-reply-btn" href="${hrefEfb}" target="_blank" rel="noopener noreferrer">${c.url.split('/').pop()}</a>`
      } else if (c.type == "Image" || c.type == "image") {
        value = `<img src="${c.url}" alt="${c.name}" class="efb img-thumbnail m-1">`
      } else if (c.type == "Document" || c.type == "document" || c.type == "allformat") {
        value = `<a class="efb-reply-btn" href="${c.url}" target="_blank" >${c.url.split('/').pop()}</a>`
      } else if (c.type == "Media" || c.type == "media") {
        const audios = ['mp3', 'wav', 'ogg'];
        let media = "video";
        audios.forEach(function (aud) {
          if (c.url.indexOf(aud) !== -1) {
            media = 'audio';
          }
        })
        if (media == "video") {
          // F07: the extension after the last dot (lastIndexOf with a callback always answered -1).
          const type = efbFileExtEfb(c.url);
          value = type !== 'avi' ? `</br><div class="efb px-1"><video poster="${poster_emsFormBuilder}" src="${c.url}" type='video/${type}'controls></video></div><p class="efb text-center" ><a href="${c.url}">${efb_var.text.videoDownloadLink}</a></p>` : `<p class="efb text-center"><a href="${c.url}">${efb_var.text.downloadViedo}</a></p>`;
        } else {
          value = `<div ><audio controls><source src="${c.url}"></audio> </div>`;
        }
      } else if (typeof c.type == "string" && c.type.indexOf("video/") === 0) {
        value = `</br><div class="efb px-1"><video poster="${poster_emsFormBuilder}" src="${c.url}" controls></video></div><p class="efb text-center"><a href="${c.url}">${efb_var.text.videoDownloadLink}</a></p>`;
      } else if (typeof c.type == "string" && c.type.indexOf("audio/") === 0) {
        value = `<div><audio controls><source src="${c.url}" type="${c.type}"></audio></div>`;
      } else {
        value = c.url.length > 1 ? `<a class="efb-reply-btn" href="${c.url}" target="_blank" >${c.url.split('/').pop()}</a>` : `<span class="efb  fs-5">💤</span>`
      }
      }
    } else if (c.type == "esign") {
      let title = c.hasOwnProperty('name') ? String(c.name).toLowerCase() :'';
      title = efb_var.text[title] || c.name ;
      s = true;
      /* A signature is a canvas PNG data URL and nothing else; rows stored
         before the server enforced that may hold any string. */
      const esignSrc = /^data:image\/png;base64,[A-Za-z0-9+\/]+={0,2}$/.test(c.value) ? c.value : '';
      value = esignSrc ? `<img src="${esignSrc}" alt="${c.name}" class="efb img-thumbnail efb-msg-esign-img">` : `<code>${c.value}</code>`;
      /* F10-E: a typed signature says so, with the name (escaped with the row). */
      if (esignSrc && c.sig_mode === 'type' && typeof c.sig_text === 'string' && c.sig_text !== '') value += `<small class="efb efb-sig-typed-note text-muted" dir="auto" data-sig-text="${c.sig_text}">${(efb_var.text && efb_var.text.sigTyped) || 'Typed signature'}: ${c.sig_text}</small>`;
      m += `<div class="efb efb-msg-field-row efb-msg-field-block"><span class="efb-msg-field-label"><i class="bi bi-pen"></i> ${title}:</span><div class="efb-msg-field-value"> ${value}</div></div>`;
    } else if (typeof c.__efbRich === 'string') {
      /* F10-C: a rich answer, as the allow-list keeps it (efbRichSafeHtml); its own direction per paragraph. */
      s = true;
      const richTitle = c.hasOwnProperty('name') ? c.name : '';
      m += `<div class="efb efb-msg-field-row efb-msg-field-block" data-type="rich"><span class="efb-msg-field-label">${richTitle}:</span><div class="efb efb-msg-field-value efb-msg-rich" dir="auto">${c.__efbRich}</div></div>`;
    } else if (c.type == "hiddenField") {
      /* F08: a hidden value (the tree is escaped already). An address (referrer, page) is a link, http(s) only,
         that sends no referrer and is not followed by search engines. */
      s = true;
      const hdnTitle = c.hasOwnProperty('name') ? c.name : '';
      const hdnRaw = typeof c.value == 'string' ? c.value : '';
      const hdnUrl = /^https?:\/\/[^\s"'<>]+$/i.test(hdnRaw) ? hdnRaw : '';
      const hdnVal = hdnUrl ? `<a href="${hdnUrl}" target="_blank" rel="noopener noreferrer nofollow" dir="ltr">${hdnRaw}</a>` : hdnRaw;
      m += `<div class="efb efb-msg-field-row" data-type="hiddenField"><span class="efb-msg-field-label"><i class="bi bi-eye-slash" aria-hidden="true"></i> ${hdnTitle}:</span> <span class="efb badge bg-light text-dark border efb-msg-hdn-badge">${(efb_var.text && efb_var.text.hdnBadge) || 'Hidden'}</span> <span class="efb-msg-field-value"><bdi>${hdnVal}</bdi></span></div>`;
    } else if (c.type == "advdate") {
      /* F06: the date as Settings > "Date display for admins" says; the tooltip has every form of it
         (ISO, what the visitor saw, the calendar and the zone). The row is escaped already. */
      s = true;
      let title = c.hasOwnProperty('name') ? c.name : '';
      const advRaw = typeof c.iso === 'string' && c.iso !== '' ? c.iso : String(c.value || '');
      const advCfg = window.EFB_CAL_ADMIN || {};
      let advText = advRaw;
      try { if (window.EFBCalendar && EFBCalendar.rules && EFBCalendar.rules.displayText) advText = EFBCalendar.rules.displayText(c, 'viewer', advCfg.admin_display || 'site', advCfg.locale || efb_var.wp_lan || 'en_US', advCfg.locale_defaults); } catch (e) { advText = advRaw; }
      const advTip = [advRaw, c.disp ? c.disp : '', c.cal ? c.cal : '', c.tz ? c.tz : ''].filter(Boolean).join(' · ');
      const advIso = /^[0-9T:\/,\-]+$/.test(advRaw) ? advRaw : '';
      let advHtml = advText;
      if (advIso && advText.indexOf('(' + advIso + ')') !== -1) advHtml = advText.replace('(' + advIso + ')', `<bdi dir="ltr">(${advIso})</bdi>`);
      value = `<bdi class="efb efb-msg-date" data-type="advdate" title="${advTip.replace(/"/g, '&quot;')}">${advHtml}</bdi>`;
      m += `<div class="efb efb-msg-field-row"><span class="efb-msg-field-label"><i class="bi bi-calendar-date"></i> ${title}:</span> <span class="efb-msg-field-value">${value}</span></div>`;
    } else if (c.type == "blanks" && typeof c.value === 'string') {
      /* F10 phase 2: a fill-in-the-blanks answer as its sentence (label, the template the visitor saw) with each answer
         in bold where its blank was; without the sentence, the answers in order. The row is escaped already. */
      s = true;
      const fibAns = c.value.split('@efb!');
      const fibOut = efb_fib_sentence_efb(c.label, fibAns);
      value = `<bdi class="efb efb-msg-blanks" dir="auto" data-csv="${fibAns.join(' · ').replace(/"/g, '&quot;')}">${fibOut}</bdi>`;
      m += `<div class="efb efb-msg-field-row" data-type="blanks"><span class="efb-msg-field-label">${c.hasOwnProperty('name') ? c.name : ''}:</span> <span class="efb-msg-field-value">${value}</span></div>`;
    } else if ((c.type == "number" || c.type == "calc" || c.type == "range") && typeof c.disp === 'string' && c.disp !== '') {
      /* F04: the number as the field shows it (disp, the server's own text: separators, local digits, affixes,
         currency), isolated so an affix never flips on a right-to-left page; the stored number in the tooltip.
         The row is escaped already. */
      s = true;
      const numTitle = c.hasOwnProperty('name') ? c.name : '';
      value = `<bdi class="efb efb-msg-num" dir="auto" data-csv="${String(c.value).replace(/"/g, '&quot;')}" title="${String(c.value).replace(/"/g, '&quot;')}">${c.disp}</bdi>`;
      m += `<div class="efb efb-msg-field-row" data-type="${c.type}"><span class="efb-msg-field-label">${numTitle}:</span> <span class="efb-msg-field-value">${value}</span></div>`;
    } else if (c.type == "color") {
      let title = c.hasOwnProperty('name') ? String(c.name).toLowerCase() :'';
      title = efb_var.text[title] || c.name ;
      s = true;
      /* Only a #rrggbb value may reach the style attribute. */
      const colorOk = typeof c.value == "string" && /^#[0-9a-fA-F]{6}$/.test(c.value);
      value = colorOk ? `<span class="efb-msg-color-swatch" style="background-color:${c.value};">&nbsp;</span><code>${c.value}</code>` : `<code>${c.value}</code>`;
      m += `<div class="efb efb-msg-field-row"><span class="efb-msg-field-label"><i class="bi bi-palette"></i> ${title}:</span> <span class="efb-msg-field-value">${value}</span></div>`;
    } else if (c.type == "maps") {
      if (typeof (c.value) == "object") {
        s = true;
        marker_maps_efb = c.value;
        // The name above the map as over every field, and the places in the CSV (the row is escaped already).
        const places = [].concat(c.value).filter(Boolean), at = (x) => `${x.lat}, ${x.lng}`;
        value = typeof efbCreateMap === 'function' ? maps_os_pro_efb(false, '', c.id_,'')
          : places.map((x) => `<bdi>${x.address || at(x)}</bdi>`).join('<br>'); // no map script on this page
        m += `<div class="efb efb-msg-field-row efb-msg-field-block" data-type="maps"><span class="efb-msg-field-label">${c.hasOwnProperty('name') ? c.name : ''}:</span> <div class="efb-msg-field-value w-100" data-csv="${places.map((x) => (x.address ? `${x.address} (${at(x)})` : at(x))).join(' | ').replace(/"/g, '&quot;')}">${value}</div></div>`;
        setTimeout(() => {
          if (typeof efbCreateMap === 'function') efbCreateMap(c.id_ ,c,true)
        }, 800);
      }
    } else if (c.type == "rating") {
      s = true;
      let title = c.hasOwnProperty('name') ? String(c.name).toLowerCase() :'';
      title = efb_var.text[title] || c.name ;
      value = `<div class='efb efb-msg-rating ${efb_var.rtl == 1 ? 'text-end' : 'text-start'}'>`;
      const stars = Math.max(0, Math.min(10, parseInt(c.value) || 0));
      for (let i = 0; i < stars; i++) {
        value += `<i class="efb bi bi-star-fill"></i>`
      }
      value += "</div>";
      m += `<div class="efb efb-msg-field-row"><span class="efb-msg-field-label"><i class="bi bi-star"></i> ${title}:</span><span class="efb-msg-field-value">${value}</span></div>`;
    } else if (c.type=="checkbox" && checboxs.includes(c.id_)==false){
      s = true;
      let vc ='null';
      checboxs.push(c.id_);
      for(let op of rowsList){
        if(op.type=="checkbox" && op.id_ == c.id_){
          // F05: "Other: <text>" and the stored value next to the label when it differs (the tree is escaped already).
          const opv = efbChoiceTextEfb(op);
          vc=='null' ? vc =`<span class="efb-msg-checkbox-item"><i class="bi bi-check2-square"></i> ${opv}</span>` :vc +=`<span class="efb-msg-checkbox-item"><i class="bi bi-check2-square"></i> ${opv}</span>`
        }
      }
      m += `<div class="efb efb-msg-field-row efb-msg-field-block"><span class="efb-msg-field-label">${c.name}:</span><div class="efb-msg-checkbox-list">${vc}</div></div>`;
    } else if (c.type == "ranking") {
      // F05-G: the order as a numbered list (labels escaped with the tree), the stored values beside them when they differ.
      s = true;
      const rkL = String(c.value || '').split('@efb!').filter((x) => x !== '');
      const rkV = String(c.ov || '').split('@efb!').filter((x) => x !== '');
      const rkItems = rkL.map((l, i) => `<li><bdi>${l}</bdi>${rkV[i] !== undefined && rkV[i] !== l ? ` <small class="efb efb-msg-ov text-muted" dir="auto">(${rkV[i]})</small>` : ''}</li>`).join('');
      m += `<div class="efb efb-msg-field-row efb-msg-field-block"><span class="efb-msg-field-label">${c.name}:</span><ol class="efb efb-msg-ranking mb-0">${rkItems}</ol></div>`;
    }else if (c.type=="r_matrix"){
      s = true;
      vc =`${c.hasOwnProperty('label') && last_type!='r_matrix' ? `<div class="efb-msg-field-label efb-msg-matrix-header">${c.label}</div>` : '' }<div class="efb efb-msg-field-row efb-msg-matrix-item"><span class="efb-msg-field-label">${c.name}:</span><span class="efb-msg-field-value">${c.value}</span></div>`
      m += `${vc}`;
    }
    /* Entries saved before 4.3.1 may still hold a register form's password
       as typed; mask it and never print the value itself. */
    if (c.id_ == 'passwordRegisterEFB' || c.id_ == 'repasswordRegisterEFB' || c.id_ == 'passwordlogin' || c.type == 'password') { value = '**********' };
    if (((s == true && c.value == "@file@") || (s == false && c.value != "@file@")) && c.id_!="payment" && c.type!="checkbox"){
        let title = c.hasOwnProperty('name') ? String(c.name).toLowerCase() :'';
        if(title=="file") title ="atcfle"
        title = efb_var.text[title] || c.name ;
        let q =value !== '<b>@file@</b>' ? value : '';;
        // F05: an "Other" answer says so; a choice with its own stored value shows it beside the label.
        if (c.other == '1' || (c.ov !== undefined && c.ov !== c.value && typeof c.value === 'string')) q = efbChoiceTextEfb(c, q);
        if(c.type.includes('pay')  || c.type == 'prcfld') {
          const price = efbMoneyTextEfb(c.price ?? c.value, currency);
          if (price) q+=`<span class="efb efb-msg-price-tag">${price}</span>`
        }else if(c.type.includes('checkbox')){
        }else if(c.type.includes('imgRadio')){
          q = typeof fun_imgRadio_efb === 'function' ? `<div class="efb w-100">`+fun_imgRadio_efb(c.id_, typeof c.src == 'string' ? c.src : '' ,c)+`</div>` : `<div class="efb w-100"><img src="${c.src || ''}" class="efb img-fluid rounded" alt="${c.value || ''}"></div>`
        }
        // F01: the value is isolated from the page direction, so +989121234567 is not shown as
        // 989121234567+ in an RTL panel; number-like values are explicitly left to right.
        const ltrEfb = typeof c.value === 'string' && /^[+(0-9A-Z][0-9A-Z +\-\/().:]*$/.test(c.value);
        const bdiEfb = c.type.includes('imgRadio') ? text_nr_efb(q,1) : `<bdi${ltrEfb ? ' dir="ltr"' : ''}>${text_nr_efb(q,1)}</bdi>`;
        // F02: the server's badge on a value verified with a one-time code (never sent by the browser).
        // Phase 2: with the time it was kept (the admin's local time, the UTC value in its title) and "with the
        // account" (P2-3); a field that asks for a code without the mark: "Not verified" (an entry kept before the code).
        const vrfTxtEfb = (k, fb) => (efb_var.text && efb_var.text[k]) || fb;
        const vrfAtEfb = typeof c.verified_at === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(c.verified_at) ? c.verified_at : '';
        let vrfWhenEfb = '';
        if (vrfAtEfb) { try { vrfWhenEfb = new Date(vrfAtEfb.replace(' ', 'T') + 'Z').toLocaleString(String(typeof lan_name_emsFormBuilder !== 'undefined' ? lan_name_emsFormBuilder : 'en').replace('_', '-'), { dateStyle: 'medium', timeStyle: 'short' }); } catch (e) { vrfWhenEfb = vrfAtEfb + ' UTC'; } }
        const vrfNeedEfb = typeof window !== 'undefined' && window.efb_vrf_fields_efb && window.efb_vrf_fields_efb[c.id_] && typeof c.value === 'string' && c.value.trim() !== '' && c.value !== '@prv@';
        const vrfEfb = (c.verified === 'sms' || c.verified === 'email')
          ? ` <span class="efb badge bg-success efb-vrf-badge" data-verified="${c.verified}"${c.verified_via === 'account' ? ' data-via="account"' : ''}${vrfAtEfb ? ` title="${vrfAtEfb} UTC"` : ''}><i class="efb bi-patch-check" aria-hidden="true"></i> ${c.verified_via === 'account' ? vrfTxtEfb('vrfBadgeAccount', 'Verified with the account') : (c.verified === 'sms' ? vrfTxtEfb('vrfBadgeSms', 'Verified by SMS') : vrfTxtEfb('vrfBadgeEmail', 'Verified by email'))}${vrfWhenEfb ? ` · <bdi>${text_nr_efb(vrfWhenEfb, 1)}</bdi>` : ''}</span>`
          : (vrfNeedEfb ? ` <span class="efb badge bg-secondary efb-vrf-badge" data-verified="none"><i class="efb bi-dash-circle" aria-hidden="true"></i> ${vrfTxtEfb('vrfNotVerified', 'Not verified')}</span>` : '');
        m += `<div class="efb efb-msg-field-row"><span class="efb-msg-field-label">${title}:</span> <span class="efb-msg-field-value">${bdiEfb}</span>${vrfEfb}</div>`
      }
    if (c.type == "payment") {
      // The paid amount of any gateway in its own currency; one that is not kept reads "Unknown", never 0 or NaN.
      const pmEfb = efbPayRowMoneyEfb(c), ptextEfb = (pmEfb.text || (efb_var.text && efb_var.text.payUnknown) || 'Unknown');
      const pvalEfb = (v) => (v === undefined || v === null || v === '' ? '—' : v); // an older row without this key
      const freeEfb = c.status === 'free' && !c.pay_uid; // an order that cost nothing: no payment, so no gateway, id or date
      if(c.paymentGateway == "stripe" || c.paymentGateway == "paypal"){
        m += `<div class="efb efb-msg-payment">
            <div class="efb-msg-payment-header"><i class="bi bi-credit-card"></i> ${efb_var.text.payment}</div>
            <div class="efb-msg-payment-grid">
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.payment} ${efb_var.text.id}</span><span class="efb-msg-payment-val efb-msg-payment-id">${pvalEfb(c.paymentIntent)}</span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.payAmount}</span><span class="efb-msg-payment-val efb-msg-payment-amount"><bdi>${ptextEfb}</bdi></span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.ddate}</span><span class="efb-msg-payment-val"><bdi>${pvalEfb(c.paymentCreated)}</bdi></span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.updated}</span><span class="efb-msg-payment-val">${pvalEfb(c.updatetime)}</span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.methodPayment}</span><span class="efb-msg-payment-val"><span class="efb-msg-payment-badge">${pvalEfb(c.paymentmethod)}</span></span></div>
            ${c.paymentmethod != 'charge' ? `<div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.interval}</span><span class="efb-msg-payment-val text-capitalize">${pvalEfb(c.interval)}</span></div>` : ''}
            </div></div>`
      }else if (c.pay_uid || freeEfb) {
        /* PAY00: a payment of a gateway add-on on the payment framework. The values
           were escaped with the whole entry above. */
        /* P2-PAY-A: the parts of the amount kept on the payment row (Payments\Service::breakdown()). */
        const pfmt = (v) => efbMoneyTextEfb(v, pmEfb.currency, pmEfb.decimals) || v;
        const ptx = efb_var.text || {}, pnEfb = efbPayRowNamesEfb(c);
        let padj = '';
        if (c.pay_coupon) padj += `<div class="efb-msg-payment-item efb-msg-payment-coupon"><span class="efb-msg-payment-label">${ptx.entDiscount || 'Discount'} (<bdi dir="ltr">${c.pay_coupon}</bdi>)</span><span class="efb-msg-payment-val"><bdi>−${pfmt(c.pay_discount)}</bdi></span></div>`;
        if (c.pay_tax) padj += `<div class="efb-msg-payment-item efb-msg-payment-tax"><span class="efb-msg-payment-label">${c.pay_tax_label || ptx.entTax || 'Tax'}${c.pay_tax_rate ? ` (<bdi>${c.pay_tax_rate}%</bdi>)` : ''}</span><span class="efb-msg-payment-val"><bdi>${pfmt(c.pay_tax)}</bdi></span></div>`;
        /* P2-PAY-B: a subscription's state (in the site's words) and its next payment date. */
        if (c.sub_status) padj += `<div class="efb-msg-payment-item efb-msg-payment-sub"><span class="efb-msg-payment-label">${ptx.entSubStatus || 'Subscription status'}</span><span class="efb-msg-payment-val"><span class="efb-msg-payment-badge">${c.sub_state || c.sub_status}</span></span></div>`;
        if (c.sub_next && c.sub_next !== '-') padj += `<div class="efb-msg-payment-item efb-msg-payment-subnext"><span class="efb-msg-payment-label">${ptx.entSubNext || 'Next payment'}</span><span class="efb-msg-payment-val"><bdi dir="ltr">${c.sub_next}</bdi></span></div>`;
        if (c.pay_fee) padj += `<div class="efb-msg-payment-item efb-msg-payment-fee"><span class="efb-msg-payment-label">${c.pay_fee_label || ptx.entFee || 'Fee'}</span><span class="efb-msg-payment-val"><bdi>${pfmt(c.pay_fee)}</bdi></span></div>`;
        if (freeEfb && pnEfb.status === 'free') pnEfb.status = 'Nothing to pay';
        const payEfb = (h) => (freeEfb ? '' : h);
        m += `<div class="efb efb-msg-payment" data-pay-uid="${c.pay_uid || ''}">
            <div class="efb-msg-payment-header"><i class="bi bi-credit-card"></i> ${efb_var.text.payment} ${c.mode == 'test' ? '<span class="efb badge bg-warning text-dark ms-1">TEST</span>' : ''}</div>
            <div class="efb-msg-payment-grid">
            ${payEfb(`<div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${pnEfb.label || efb_var.text.payment}</span><span class="efb-msg-payment-val efb-msg-payment-gw"><bdi>${pnEfb.gateway}${pnEfb.method ? ' · ' + pnEfb.method : ''}</bdi></span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.payment} ${efb_var.text.id}</span><span class="efb-msg-payment-val efb-msg-payment-id"><bdi dir="ltr">${c.paymentIntent || '-'}</bdi></span></div>`)}
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.payAmount}</span><span class="efb-msg-payment-val efb-msg-payment-amount"><bdi>${ptextEfb}</bdi></span></div>
            ${padj}
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${pnEfb.title}</span><span class="efb-msg-payment-val"><span class="efb-msg-payment-badge efb-msg-payment-st">${pnEfb.status}</span></span></div>
            ${payEfb(`<div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.ddate}</span><span class="efb-msg-payment-val"><bdi>${c.paymentCreated || ''}</bdi></span></div>`)}
            </div></div>`
      }else {
        m += `<div class="efb efb-msg-payment">
            <div class="efb-msg-payment-header"><i class="bi bi-credit-card"></i> ${efb_var.text.payment}</div>
            <div class="efb-msg-payment-grid">
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.payment} ${efb_var.text.id}</span><span class="efb-msg-payment-val efb-msg-payment-id">${pvalEfb(c.paymentIntent)}</span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.payAmount}</span><span class="efb-msg-payment-val efb-msg-payment-amount"><bdi>${ptextEfb}</bdi></span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.methodPayment}</span><span class="efb-msg-payment-val"><span class="efb-msg-payment-badge">${pvalEfb(c.paymentmethod)}</span></span></div>
            <div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.ddate}</span><span class="efb-msg-payment-val"><bdi>${pvalEfb(c.paymentCreated)}</bdi></span></div>
            ${c.paymentCard ? `<div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.cardNumber}</span><span class="efb-msg-payment-val"><bdi>${c.paymentCard}</bdi></span></div>` : ''}
            ${c.refId ? `<div class="efb-msg-payment-item"><span class="efb-msg-payment-label">${efb_var.text.refCode || 'Reference Code'}</span><span class="efb-msg-payment-val">${c.refId}</span></div>` : ''}
            </div></div>`
      }
    }else if (c.type =="closed"){
      stock_state_efb=true;
    }else if (c.type =="opened"){
      stock_state_efb=false;
    }
    last_type = c.hasOwnProperty('type') ? c.type :'';
  }
  return m;
  };
  m += efbRenderRowsEfb(rptEfb ? rptEfb.rest : content, false);
  m += '</div>';
  if (totalpaid > 0 && !content.some((c) => c && c.type === 'payment' && c.status === 'free')) {
    m +=`<div class="efb efb-msg-total">
    <div class="efb-msg-total-inner"><span class="efb-msg-total-label"><i class="bi bi-calculator"></i> ${efb_var.text.ttlprc}:</span><span class="efb-msg-total-amount"><bdi>${efbMoneyTextEfb(totalpaid, currency)}</bdi></span></div>
    </div>`
  }
  m += '</div>';
  return m;
}

function state_rply_btn_efb(t){
    if(pro_efb ==false){return};
   setTimeout(() => {
     if(stock_state_efb==true){
       let d= document.getElementById('respStateEfb');
       if(d){
          d.disabled=false;
         d.classList.remove('btn-outline-pink');
         d.classList.contains('btn-outline-pink') ? 0 : d.classList.remove('btn-outline-pink');
         d.classList.contains('btn-outline-success') ? 0 : d.classList.add('btn-outline-success');
         d.innerHTML =  efb_var.text.open;
         d.dataset.state ="1";
       }
       document.getElementById("replayB_emsFormBuilder").remove();
       if(document.getElementById("attach_efb")) document.getElementById("attach_efb").remove();
       document.getElementById("replayM_emsFormBuilder").remove();
       document.getElementById("label_replyM_efb").remove();
       if(document.getElementById("efb_editor_toolbar")) document.getElementById("efb_editor_toolbar").remove();
       if(document.getElementById("efb_rich_editor")) document.getElementById("efb_rich_editor").remove();
       document.getElementById("replay_state__emsFormBuilder").innerHTML=`<h5 class="efb fs-4 my-3 text-center text-pinkEfb">${efb_var.text.clsdrspn}</h5>`
      }else{
        let d= document.getElementById('respStateEfb');
        if(d){
          d.disabled=false;
          d.classList.contains('btn-outline-success') ? 0 : d.classList.remove('btn-outline-success');
          d.classList.contains('btn-outline-pink') ? 0 : d.classList.add('btn-outline-pink');
          d.innerHTML =  efb_var.text.close;
          d.dataset.state ="0";
        }
      }
   }, t);
}

function check_msg_ext_resp_efb() {
  const replayM_emsFormBuilder = document.querySelector("#replayM_emsFormBuilder");
  replayM_emsFormBuilder.addEventListener("keypress", (event) => {
    if (document.querySelector("#replayB_emsFormBuilder").classList.contains("disabled")) {
      document.querySelector("#replayB_emsFormBuilder").classList.remove("disabled");
    }
    if (event.which === 13) {
      event.preventDefault();
    }
  });
}

function checkBrowserSupport_efb() {
  return {
    templateLiterals: (function() {
      try {
        eval('`test`');
        return true;
      } catch (e) {
        return false;
      }
    })(),
    urlConstructor: typeof URL !== 'undefined',
    popupAllowed: true,
    isMobile: (function() {
      return /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) ||
             (navigator.maxTouchPoints && navigator.maxTouchPoints > 2 && /MacIntel/.test(navigator.platform));
    })(),
    isIOS: /iPad|iPhone|iPod/.test(navigator.userAgent),
    isAndroid: /Android/.test(navigator.userAgent),
    touchSupport: 'ontouchstart' in window || navigator.maxTouchPoints > 0
  };
}

function getFallbackFont_efb(locale) {
  var fallbackFonts = {
    'am': 'serif',
    'ar': 'Tahoma, Arial, sans-serif',
    'fa_IR': 'Tahoma, Arial, sans-serif',
    'arq': 'Arial, sans-serif',
    'az_TR': 'Arial, sans-serif',
    'bn_BD': 'Arial Unicode MS, sans-serif',
    'cs_CZ': 'Arial, sans-serif',
    'hat': 'Times New Roman, serif',
    'he_IL': 'David, Arial, sans-serif',
    'hr': 'Arial, sans-serif',
    'hy': 'Arial, sans-serif',
    'id_ID': 'Arial, sans-serif',
    'ja': 'MS Gothic, sans-serif',
    'ka_GE': 'Arial, sans-serif',
    'km': 'Arial Unicode MS, sans-serif',
    'ko_KR': 'Malgun Gothic, sans-serif',
    'lt_LT': 'Arial, sans-serif',
    'ml_IN': 'Arial Unicode MS, sans-serif',
    'ms_MY': 'Arial, sans-serif',
    'ne_NP': 'Arial Unicode MS, sans-serif',
    'ru_RU': 'Arial, sans-serif',
    'sw': 'Arial, sans-serif',
    'th': 'Tahoma, Arial, sans-serif',
    'ur': 'Tahoma, Arial, sans-serif',
    'uz_UZ': 'Arial, sans-serif',
    'vi': 'Arial, sans-serif',
    'zh_CN': 'SimSun, serif',
    'zh_HK': 'SimSun, serif',
    'zh_TW': 'SimSun, serif'
  };

  return fallbackFonts[locale] || 'Arial, sans-serif';
}

/* efb_var.pro is truthy for BOTH Pro and Free Plus (is_efb_pro() counts
   package_type 3 as pro); only package_type === 1 is real Pro. Admin pages
   expose it at efb_var.setting.package_type, the frontend (efb_var is an
   alias for ajax_object_efm there) exposes it at the top level. */
function isRealPro_efb() {
  if (typeof efb_var === 'undefined' || efb_var.pro === undefined || efb_var.pro === null) return false;
  var proFlag = efb_var.pro == '1' || efb_var.pro == 1 || efb_var.pro === true;
  if (!proFlag) return false;
  var packageType = NaN;
  if (efb_var.setting && efb_var.setting.package_type !== undefined && efb_var.setting.package_type !== null) {
    packageType = Number(efb_var.setting.package_type);
  } else if (efb_var.package_type !== undefined && efb_var.package_type !== null) {
    packageType = Number(efb_var.package_type);
  }
  return packageType === 1;
}

/* F14-I: opts.sections (HTML of several entries) prints one entry per page (page break after each section);
   opts.title names the window. Without opts it is the single-card PDF / print of before. */
function generatePDF_EFB(id, opts)
{
  opts = opts || {};
  var browserSupport = checkBrowserSupport_efb();
  var isRtl = efb_var.rtl == 1;
  var direction = isRtl ? 'rtl' : 'ltr';
  var textAlign = isRtl ? 'right' : 'left';
  var fonts_name = [
    {loc:'am', font:'Noto Serif Ethiopic'},
    {loc:'ar', font:'Noto Sans Arabic'},
    {loc:'fa_IR', font:'Noto Sans Arabic'},
    {loc:'arq', font:'Alegreya Sans SC'},
    {loc:'az_TR', font:'Noto Sans'},
    {loc:'bn_BD', font:'Noto Sans Bengali'},
    {loc:'cs_CZ', font:'Signika'},
    {loc:'hat', font:'Tinos'},
    {loc:'he_IL', font:'Noto Sans Hebrew'},
    {loc:'hr', font:'Noto Sans'},
    {loc:'hy', font:'Noto Sans Armenian'},
    {loc:'id_ID', font:'Noto Sans'},
    {loc:'ja', font:'Noto Sans JP'},
    {loc:'ka_GE', font:'Noto Sans Georgian'},
    {loc:'km', font:'Noto Sans Khmer'},
    {loc:'ko_KR', font:'Noto Sans KR'},
    {loc:'lt_LT', font:'Noto Sans'},
    {loc:'ml_IN', font:'Noto Sans'},
    {loc:'ms_MY', font:'Noto Sans'},
    {loc:'ne_NP', font:'Noto Sans'},
    {loc:'ru_RU', font:'Noto Sans'},
    {loc:'sw', font:'Noto Sans'},
    {loc:'th', font:'Noto Sans Thai'},
    {loc:'ur', font:'Noto Nastaliq Urdu'},
    {loc:'uz_UZ', font:'Noto Sans'},
    {loc:'vi', font:'Noto Sans'},
    {loc:'zh_CN', font:'Noto Sans SC'},
    {loc:'zh_HK', font:'Noto Sans HK'},
    {loc:'zh_TW', font:'Noto Sans TC'}
  ];

  var indx = fonts_name.findIndex(function(x) { return x.loc === efb_var.wp_lan; });
  var googleFontName = indx !== -1 ? fonts_name[indx].font : 'Noto Sans';
  var fallbackFontName = getFallbackFont_efb(efb_var.wp_lan);

  var divPrint = id ? document.getElementById(id) : null;
  if (!divPrint && !Array.isArray(opts.sections)) {
    return;
  }

  function collectCssVars_efb() {
    var root = document.documentElement;
    var cs = getComputedStyle(root);
    var vars = [
      '--efb-resp-primary','--efb-resp-primary-dark','--efb-resp-accent',
      '--efb-resp-text','--efb-resp-text-muted','--efb-resp-bg-card',
      '--efb-resp-bg-meta','--efb-resp-bg-track','--efb-resp-bg-resp',
      '--efb-resp-bg-editor','--efb-resp-editor-text','--efb-resp-editor-ph',
      '--efb-resp-btn-text','--efb-resp-font-family','--efb-resp-font-size',
      '--efb-resp-border','--efb-resp-primary-08','--efb-resp-primary-15',
      '--efb-resp-primary-25'
    ];
    var result = ':root{';
    for (var i = 0; i < vars.length; i++) {
      var val = cs.getPropertyValue(vars[i]);
      if (val && val.trim()) result += vars[i] + ':' + val.trim() + ';';
    }
    result += '}';
    return result;
  }

  function buildPrintCSS_efb(useGoogleFonts, fontName, fallbackFont) {
    var googleFontLink = '';
    var fontFamily = useGoogleFonts
      ? "'" + fontName + "', " + fallbackFont
      : fallbackFont;

    var cssVars = collectCssVars_efb();

    var css = cssVars + '\n' +
      'html,body{margin:0;padding:0;font-family:' + fontFamily + ';font-size:14px;line-height:1.6;color:#333;background:#fff;direction:' + direction + ';text-align:' + textAlign + ';}' +
      '*,*::before,*::after{box-sizing:border-box;}' +
      'img{max-width:100%;height:auto;}' +
      'a{color:#0066cc;text-decoration:underline;}' +
      '.efb-pdf-header{text-align:center;padding:18px 10px 12px;border-bottom:2px solid #e8e8e8;margin-bottom:12px;}' +
      '.efb-pdf-header h2{margin:4px 0;font-size:1.1rem;font-weight:600;color:#555;}' +
      '.efb-pdf-header a{color:var(--efb-resp-primary,#4361ee);text-decoration:none;font-weight:700;}' +
      '.efb-pdf-footer{text-align:center;padding:10px;margin-top:16px;border-top:1px solid #eee;font-size:0.75rem;color:#999;}' +
      '.efb-msg-card{padding:12px 16px;margin:10px 0;border-radius:12px;background:var(--efb-resp-bg-card,#fff);border:1px solid var(--efb-resp-border,#e5e7eb);}' +
      '.efb-msg-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;flex-wrap:wrap;gap:8px;}' +
      '.efb-msg-sender{display:flex;align-items:center;gap:8px;}' +
      '.efb-msg-avatar{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1rem;background:var(--efb-resp-bg-meta,#f1f3f5);color:var(--efb-resp-text-muted,#6b7280);}' +
      '.efb-msg-avatar--admin{background:var(--efb-resp-primary-15,rgba(67,97,238,0.15));color:var(--efb-resp-primary,#4361ee);}' +
      '.efb-msg-sender-info{display:flex;flex-direction:column;}' +
      '.efb-msg-sender-role{font-size:0.7rem;color:var(--efb-resp-text-muted,#6b7280);text-transform:uppercase;letter-spacing:0.4px;}' +
      '.efb-msg-sender-name{font-weight:700;font-size:0.9rem;color:var(--efb-resp-text,#1a1a2e);}' +
      '.efb-msg-header-actions{display:none;}' +
      '.efb-msg-download{display:none !important;}' +
      '.efb-msg-meta-bar{display:flex;flex-wrap:wrap;gap:12px;padding:6px 10px;border-radius:8px;background:var(--efb-resp-bg-meta,#f8f9fa);margin-bottom:8px;font-size:0.82rem;}' +
      '.efb-msg-meta-item{display:flex;align-items:center;gap:4px;}' +
      '.efb-msg-meta-label{color:var(--efb-resp-text-muted,#6b7280);font-weight:600;}' +
      '.efb-msg-meta-val{color:var(--efb-resp-text,#333);font-weight:500;}' +
      '.efb-msg-divider{border:none;border-top:1px solid var(--efb-resp-border,#e5e7eb);margin:8px 0;}' +
      '.efb-msg-fields{display:flex;flex-direction:column;gap:4px;}' +
      '.efb-msg-field-row{display:flex;align-items:baseline;gap:6px;padding:4px 0;flex-wrap:wrap;}' +
      '.efb-msg-field-block{flex-direction:column;gap:2px;}' +
      '.efb-msg-field-label{font-weight:600;color:var(--efb-resp-text-muted,#6b7280);font-size:0.85rem;min-width:100px;white-space:nowrap;}' +
      '.efb-msg-field-value{color:var(--efb-resp-text,#333);font-size:0.9rem;word-break:break-word;}' +
      '.efb-msg-checkbox-list{display:flex;flex-wrap:wrap;gap:6px;}' +
      '.efb-msg-checkbox-item{display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:6px;background:var(--efb-resp-primary-08,rgba(67,97,238,0.08));font-size:0.85rem;color:var(--efb-resp-text,#333);}' +
      '.efb-msg-rating .bi-star-fill{color:var(--efb-resp-accent,#f7b731);font-size:1rem;margin:0 1px;}' +
      '.efb-msg-color-swatch{display:inline-block;width:20px;height:20px;border-radius:4px;border:1px solid #ccc;vertical-align:middle;margin-inline-end:4px;}' +
      '.efb-msg-esign-img{max-width:220px;border-radius:6px;border:1px solid var(--efb-resp-border,#e5e7eb);}' +
      '.efb-msg-price-tag{display:inline-block;padding:2px 8px;border-radius:4px;background:var(--efb-resp-primary-08,rgba(67,97,238,0.08));color:var(--efb-resp-primary-dark,#3a0ca3);font-weight:700;font-size:0.85rem;margin-inline-start:4px;}' +
      '.efb-msg-payment{margin:10px 0;border-radius:12px;overflow:hidden;border:1px solid var(--efb-resp-border,#e5e7eb);background:var(--efb-resp-bg-card,#fff);}' +
      '.efb-msg-payment-header{display:flex;align-items:center;gap:8px;padding:10px 14px;background:linear-gradient(135deg,var(--efb-resp-text,#1a1a2e) 0%,var(--efb-resp-primary-dark,#3a0ca3) 100%);color:#fff;font-weight:700;font-size:0.9rem;letter-spacing:0.3px;}' +
      '.efb-msg-payment-header i{font-size:1.1rem;color:var(--efb-resp-accent,#f7b731);}' +
      '.efb-msg-payment-grid{display:grid;grid-template-columns:1fr 1fr;gap:0;}' +
      '.efb-msg-payment-item{display:flex;flex-direction:column;padding:8px 14px;border-bottom:1px solid var(--efb-resp-border,#e5e7eb);border-inline-end:1px solid var(--efb-resp-border,#e5e7eb);}' +
      '.efb-msg-payment-item:nth-child(even){border-inline-end:none;}' +
      '.efb-msg-payment-item:nth-last-child(-n+2){border-bottom:none;}' +
      '.efb-msg-payment-label{font-size:0.72rem;font-weight:600;color:var(--efb-resp-text-muted,#6b7280);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;}' +
      '.efb-msg-payment-val{font-size:0.88rem;color:var(--efb-resp-text,#333);font-weight:500;word-break:break-all;}' +
      '.efb-msg-payment-amount{font-weight:700;color:var(--efb-resp-primary-dark,#3a0ca3);font-size:1rem;}' +
      '.efb-msg-payment-id{font-family:"Courier New",Courier,monospace;font-size:0.78rem;color:#555;}' +
      '.efb-msg-payment-badge{display:inline-block;padding:2px 8px;border-radius:4px;background:var(--efb-resp-primary-08,rgba(67,97,238,0.08));color:var(--efb-resp-primary,#4361ee);font-size:0.78rem;font-weight:600;text-transform:capitalize;}' +
      '.efb-msg-total{margin-top:10px;border-radius:10px;overflow:hidden;background:linear-gradient(135deg,var(--efb-resp-text,#1a1a2e) 0%,var(--efb-resp-primary-dark,#3a0ca3) 100%);}' +
      '.efb-msg-total-inner{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;gap:12px;}' +
      '.efb-msg-total-label{color:rgba(255,255,255,0.85);font-weight:600;font-size:0.88rem;display:flex;align-items:center;gap:6px;}' +
      '.efb-msg-total-amount{color:var(--efb-resp-accent,#f7b731);font-weight:800;font-size:1.15rem;letter-spacing:0.5px;}' +
      '.efb-msg-matrix-header{font-weight:700;font-size:0.95rem;margin:6px 0 2px;color:var(--efb-resp-text,#333);padding-bottom:2px;border-bottom:1px solid var(--efb-resp-border,#e5e7eb);}' +
      '.efb-msg-matrix-item{padding:2px 0 2px 12px;}' +
      '.img-thumbnail{border:1px solid #dee2e6;border-radius:6px;padding:4px;max-width:200px;}' +
      (isRtl ?
        '.efb-msg-header{flex-direction:row-reverse;}' +
        '.efb-msg-sender{flex-direction:row-reverse;}' +
        '.efb-msg-meta-bar{flex-direction:row-reverse;}' +
        '.efb-msg-meta-item{flex-direction:row-reverse;}' +
        '.efb-msg-field-row{flex-direction:row-reverse;text-align:right;}' +
        '.efb-msg-field-label{text-align:right;}' +
        '.efb-msg-field-value{text-align:right;}' +
        '.efb-msg-checkbox-list{flex-direction:row-reverse;}' +
        '.efb-msg-checkbox-item{flex-direction:row-reverse;}' +
        '.efb-msg-payment-header{flex-direction:row-reverse;}' +
        '.efb-msg-payment-item{text-align:right;}' +
        '.efb-msg-total-inner{flex-direction:row-reverse;}' +
        '.efb-msg-total-label{flex-direction:row-reverse;}' +
        '.efb-msg-rating{text-align:right;}'
        : '') +
      '@media screen and (max-width:768px){' +
        'body{font-size:13px!important;}' +
        '.efb-msg-payment-grid{grid-template-columns:1fr;}' +
        '.efb-msg-payment-item{border-inline-end:none;}' +
        '.efb-msg-payment-item:nth-last-child(-n+2){border-bottom:1px solid var(--efb-resp-border,#e5e7eb);}' +
        '.efb-msg-payment-item:last-child{border-bottom:none;}' +
        '.efb-msg-field-row{flex-direction:column;gap:1px;}' +
      '}' +
      '@media print{' +
        'body{font-size:11pt!important;background:#fff!important;-webkit-print-color-adjust:exact;print-color-adjust:exact;}' +
        '.efb-msg-card{box-shadow:none!important;border:1px solid #ddd!important;break-inside:avoid;}' +
        '.efb-msg-payment{break-inside:avoid;}' +
        '.efb-msg-total{break-inside:avoid;}' +
        '.efb-pdf-header{border-bottom-color:#ccc;}' +
        'a[href]:after{content:" (" attr(href) ")";font-size:0.75em;color:#888;}' +
        '.efb-msg-download,.efb-msg-header-actions{display:none!important;}' +
        '.efb-print-entry{break-after:page;page-break-after:always;}' +
        '.efb-print-entry:last-child{break-after:auto;page-break-after:auto;}' +
      '}' +
      '.efb-print-notes{margin:8px 0;padding:8px 12px;border:1px dashed #f59e0b;border-radius:8px;background:#fffbeb;unicode-bidi:plaintext;}' +
      '.efb-print-notes h3{font-size:.9rem;margin:0 0 4px;}' +
      '.efb-print-notes li{white-space:pre-wrap;}';

    return '<!DOCTYPE html><html lang="' + (efb_var.wp_lan || 'en') + '" dir="' + direction + '"><head>' +
      '<meta charset="utf-8">' +
      '<meta name="viewport" content="width=device-width,initial-scale=1.0">' +
      googleFontLink +
      '<style>' + css + '</style></head>';
  }

  function processLinksForPDF_efb(element) {
    var clonedElement = element.cloneNode(true);
    var actions = clonedElement.querySelectorAll('.efb-msg-download, .efb-msg-header-actions');
    for (var a = 0; a < actions.length; a++) {
      actions[a].parentNode.removeChild(actions[a]);
    }
    var elementsWithHref = clonedElement.querySelectorAll
      ? clonedElement.querySelectorAll('[href]')
      : clonedElement.getElementsByTagName('a');
    for (var i = 0; i < elementsWithHref.length; i++) {
      var el = elementsWithHref[i];
      if (el.href &&
          el.href.indexOf('http') !== 0 &&
          el.href.indexOf('mailto') !== 0 &&
          el.href.indexOf('tel') !== 0) {
        if (browserSupport.urlConstructor) {
          try { el.href = new URL(el.href, window.location.origin).href; } catch (e) {  }
        } else if (el.href.indexOf('/') === 0) {
          el.href = window.location.protocol + '//' + window.location.host + el.href;
        }
      }
      if (!el.title && el.href) el.title = el.href;
      if (el.href && (el.href.indexOf('http') === 0 || el.href.indexOf('mailto') === 0 || el.href.indexOf('tel') === 0)) {
        el.target = '_blank';
        el.rel = 'noopener noreferrer';
      }
    }
    return clonedElement.innerHTML;
  }

  function generatePDFContent_efb(useGoogleFonts) {
    var processedContent = '';
    if (Array.isArray(opts.sections)) {
      for (var si = 0; si < opts.sections.length; si++) {
        var holder = document.createElement('div');
        holder.innerHTML = opts.sections[si];
        processedContent += '<section class="efb-print-entry">' + processLinksForPDF_efb(holder) + '</section>';
      }
    } else {
      processedContent = processLinksForPDF_efb(divPrint);
    }
    var headMarkup = buildPrintCSS_efb(useGoogleFonts, googleFontName, fallbackFontName);
    var websiteUrl = window.location.protocol + '//' + window.location.hostname;
    var headerHtml = '<div class="efb-pdf-header">';
    headerHtml += '<h2><a href="' + websiteUrl + '" target="_blank">' + window.location.hostname + '</a></h2>';
    const efb_link = efb_var.wp_lan === 'fa_IR' ? 'https://easyformbuilder.ir' : 'https://whitestudio.team/';
    const showBranding = !isRealPro_efb();
    if (showBranding) {
      headerHtml += '<h2>' + efb_var.text.createdBy + ' <a href="' + efb_link + '" target="_blank">' + efb_var.text.easyFormBuilder + '</a></h2>';
    }
    headerHtml += '</div>';
    var footerHtml = showBranding ? (
      '<div class="efb-pdf-footer">' +
      (efb_var.text.createdBy || 'Created by') + ' ' + (efb_var.text.easyFormBuilder || 'Easy Form Builder') +
      ' &mdash; ' + new Date().toLocaleDateString((efb_var.wp_lan || 'en').replace(/_/g, '-'), { year:'numeric', month:'long', day:'numeric' }) +
      '</div>'
    ) : '';
    return headMarkup +
      '<title>' + (opts.title || efb_var.text.download || 'Download') + ' - ' + window.location.hostname + '</title>' +
      '<body onload="winprint()">' +
      '<script>' +
        'function winprint(){setTimeout(function(){if(window.print)window.print();},200);}' +
      '<\/script>' +
      headerHtml +
      '<div class="efb-pdf-content">' + processedContent + '</div>' +
      footerHtml +
      '</body></html>';
  }

  function openPrintWindow_efb(content) {
    var printWindow = null;
    if (browserSupport.isMobile) {
      if (browserSupport.isIOS) {
        var printContent = content.replace(
          'function winprint(){',
          'function winprint(){if(typeof window.print==="undefined"){alert("' +
            (efb_var.text.download || 'Please use Share > Print') +
            '");return;}'
        );
        try {
          printWindow = window.open('', '_blank', 'width=device-width,initial-scale=1');
          if (printWindow) { printWindow.document.open(); printWindow.document.write(printContent); printWindow.document.close(); return; }
        } catch (e) {  }
      } else if (browserSupport.isAndroid) {
        try {
          printWindow = window.open('', 'Print-Window-EFB', 'width=device-width,initial-scale=1,user-scalable=yes');
          if (printWindow) {
            printWindow.document.open(); printWindow.document.write(content); printWindow.document.close();
            setTimeout(function() { if (printWindow && !printWindow.closed) printWindow.focus(); }, 500);
            return;
          }
        } catch (e) {  }
      }
      try {
        var blob = new Blob([content], { type: 'text/html' });
        var url = window.URL.createObjectURL(blob);
        printWindow = window.open(url, '_blank');
        if (printWindow) { setTimeout(function() { window.URL.revokeObjectURL(url); }, 5000); return; }
      } catch (e) {  }
      if (confirm(efb_rv_plain_efb(efb_var.text.download || 'Open in new tab for printing?'))) {
        var newWindow = window.open('about:blank', '_blank');
        if (newWindow) { newWindow.document.write(content); newWindow.document.close(); }
      }
      return;
    }
    try {
      printWindow = window.open('', 'Print-Window-EFB', 'width=800,height=600,scrollbars=yes,resizable=yes');
      if (!printWindow) throw new Error('Popup blocked');
      printWindow.document.open();
      printWindow.document.write(content);
      setTimeout(function() { if (printWindow && !printWindow.closed) printWindow.document.close(); }, 100);
    } catch (e) {
      if (confirm(efb_rv_plain_efb(efb_var.text.download || 'Popup blocked. Try again?'))) {
        setTimeout(function() { generatePDF_EFB(id, opts); }, 1000);
      } else {
        var iframe = document.createElement('iframe');
        iframe.style.cssText = 'position:absolute;left:-9999px;width:1px;height:1px;';
        document.body.appendChild(iframe);
        iframe.contentDocument.open();
        iframe.contentDocument.write(content);
        iframe.contentDocument.close();
        setTimeout(function() {
          if (iframe.contentWindow && iframe.contentWindow.print) iframe.contentWindow.print();
          document.body.removeChild(iframe);
        }, 500);
      }
    }
  }

  /* SEC-02: the PDF is printed with the fonts of the visitor's own system (the locale's fallback stack); no request to
     Google Fonts (it used to load one, after a test request, on every PDF). */
  openPrintWindow_efb(generatePDFContent_efb(false));
}

/* ---- Download dropdown – portal pattern, appended to <body>, position:fixed ---- */
var _efbDlMenu = null;  // reference to the single floating menu element
var _efbDlOwner = null; // the button that opened it

function toggleDlDropdown_EFB(btn) {
  // If the menu is already open for THIS button → close it
  if (_efbDlMenu && _efbDlOwner === btn) {
    closeDlDropdown_EFB();
    return;
  }
  // Close any previously open menu
  closeDlDropdown_EFB();

  // Build the menu element once and reuse
  var menu = document.createElement('ul');
  menu.className = 'efb-dl-dropdown';
  menu.setAttribute('role', 'menu');
  menu.innerHTML =
    '<li><a class="efb-dl-item" href="#" data-efb-dl="pdf"><i class="bi bi-file-earmark-pdf"></i> PDF</a></li>' +
    '<li><a class="efb-dl-item" href="#" data-efb-dl="csv"><i class="bi bi-filetype-csv"></i> CSV</a></li>' +
    // F14-I: the same document, printed (the print dialog of the browser instead of "Save as PDF").
    '<li><a class="efb-dl-item" href="#" data-efb-dl="print"><i class="bi bi-printer"></i> ' + escHtmlEfb(decHtmlEfb((typeof efb_var !== 'undefined' && efb_var.text && efb_var.text.entPrint) || 'Print')) + '</a></li>';

  menu.addEventListener('click', function(e) {
    var item = e.target.closest('[data-efb-dl]');
    if (!item) return;
    e.preventDefault();
    var action = item.getAttribute('data-efb-dl');
    closeDlDropdown_EFB();
    if (action === 'pdf') generatePDF_EFB('resp_efb');
    if (action === 'csv') generateCSV_EFB('resp_efb');
    if (action === 'print') generatePDF_EFB('resp_efb', { title: (efb_var.text && efb_var.text.entPrint) || 'Print' });
  });

  document.body.appendChild(menu);
  _efbDlMenu  = menu;
  _efbDlOwner = btn;

  _efbDlPosition(btn, menu);

  btn.setAttribute('aria-expanded', 'true');
  btn.classList.add('is-open');
  var firstItem = menu.querySelector('.efb-dl-item');
  if (firstItem) firstItem.focus();
}

function _efbDlPosition(btn, menu) {
  var rect   = btn.getBoundingClientRect();
  var menuW  = menu.offsetWidth  || 130;
  var menuH  = menu.offsetHeight || 80;
  var gap    = 4; // px gap between button bottom and menu top

  // Vertical: below button; flip up if not enough room
  var top;
  if (rect.bottom + gap + menuH <= window.innerHeight) {
    top = rect.bottom + gap;
  } else {
    top = Math.max(4, rect.top - gap - menuH);
  }

  // Keep the menu aligned with the action edge in both LTR and RTL.
  var rtl = document.documentElement.dir === 'rtl' || (btn.closest('[dir="rtl"], .rtl-text') !== null);
  var left = rtl ? rect.left : rect.right - menuW;
  if (left < 4) left = 4;
  if (left + menuW > window.innerWidth - 4) left = window.innerWidth - menuW - 4;

  menu.style.position = 'fixed';
  menu.style.top  = top  + 'px';
  menu.style.left = left + 'px';
}

function closeDlDropdown_EFB() {
  if (_efbDlMenu) {
    _efbDlMenu.remove();
    _efbDlMenu = null;
  }
  if (_efbDlOwner) {
    _efbDlOwner.setAttribute('aria-expanded', 'false');
    _efbDlOwner.classList.remove('is-open');
    _efbDlOwner = null;
  }
}

// Reposition on scroll or resize while open
window.addEventListener('scroll', function() {
  if (_efbDlMenu && _efbDlOwner) _efbDlPosition(_efbDlOwner, _efbDlMenu);
}, true);
window.addEventListener('resize', function() {
  if (_efbDlMenu && _efbDlOwner) _efbDlPosition(_efbDlOwner, _efbDlMenu);
});

// Close on outside click
document.addEventListener('click', function(e) {
  if (_efbDlMenu && _efbDlOwner && !_efbDlOwner.contains(e.target) && !_efbDlMenu.contains(e.target)) {
    closeDlDropdown_EFB();
  }
}, true);

// Close on Escape
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape' && _efbDlOwner) {
    var owner = _efbDlOwner;
    closeDlDropdown_EFB();
    owner.focus();
  }
});
/* ---------------------------------------------------------------------------- */

/* A cell that starts with = + - @ or a tab/CR is evaluated as a formula when
   the CSV is opened in Excel or LibreOffice, and every exported value was
   typed by a visitor. Prefix such cells with an apostrophe so they stay text;
   a plain number such as "-5" is left alone. The same after a ; TAB or new line
   inside the value (Entries::csv_cell()). */
function csvNeutralizeFormula_EFB(val) {
  if (/^(?:[\t\r]|[ \n]*[=+\-@\uFF0B\uFF0D\uFF1D\uFF20])/.test(val) && !/^[ \n]*[+-]?\d+([.,]\d+)?$/.test(val)) val = "'" + val;
  return val.replace(/([;\t\r\n][ "]*)(?=[=\uFF1D]|[+\-@\uFF0B\uFF0D\uFF20][^;\t\r\n]*(?:\||[A-Za-z]\())/g, "$1'");
}

function csvEscape_EFB(val) {
  if (val === null || val === undefined) return '';
  val = csvNeutralizeFormula_EFB(String(val).replace(/[\u2066-\u2069]/g, '').trim());
  /* ';' too: spreadsheets in many locales split on it, which would start a
     new cell (and a formula) mid-value. */
  if (val.search(/[,;"\n\r]/) !== -1) {
    val = '"' + val.replace(/"/g, '""') + '"';
  }
  return val;
}

function generateCSV_EFB(id) {
  var container = document.getElementById(id);
  if (!container) return;

  var cards = container.querySelectorAll('.efb-msg-card');
  if (!cards.length) return;

  // --- Collect all unique column headers ---
  var metaLabels = [];
  var fieldLabels = [];

  cards.forEach(function(card) {
    card.querySelectorAll('.efb-msg-meta-bar .efb-msg-meta-item').forEach(function(item) {
      var lbl = item.querySelector('.efb-msg-meta-label');
      if (lbl) {
        var key = lbl.textContent.trim().replace(/:$/, '').trim();
        if (key && metaLabels.indexOf(key) === -1) metaLabels.push(key);
      }
    });

    card.querySelectorAll('.efb-msg-fields .efb-msg-field-row').forEach(function(row) {
      var lbl = row.querySelector('.efb-msg-field-label');
      if (lbl) {
        var key = efbCsvKeyEfb(row, lbl);
        if (key && fieldLabels.indexOf(key) === -1) fieldLabels.push(key);
      }
    });

    card.querySelectorAll('.efb-msg-payment .efb-msg-payment-item').forEach(function(item) {
      var lbl = item.querySelector('.efb-msg-payment-label');
      if (lbl) {
        var key = 'Payment: ' + lbl.textContent.trim();
        if (key && fieldLabels.indexOf(key) === -1) fieldLabels.push(key);
      }
    });
  });

  var allHeaders = metaLabels.concat(fieldLabels);
  var csvRows = [allHeaders.map(csvEscape_EFB).join(',')];

  // --- Build one CSV row per card ---
  cards.forEach(function(card) {
    var rowData = {};

    // Meta bar
    card.querySelectorAll('.efb-msg-meta-bar .efb-msg-meta-item').forEach(function(item) {
      var lbl = item.querySelector('.efb-msg-meta-label');
      var val = item.querySelector('.efb-msg-meta-val');
      if (lbl && val) {
        var key = lbl.textContent.trim().replace(/:$/, '').trim();
        rowData[key] = val.textContent.trim();
      }
    });

    // Field rows
    card.querySelectorAll('.efb-msg-fields .efb-msg-field-row').forEach(function(row) {
      var lbl = row.querySelector('.efb-msg-field-label');
      if (!lbl) return;
      var key = efbCsvKeyEfb(row, lbl);
      var cellVal = '';

      // Signature (esign) - base64 data URL → note; external URL → link
      var esignImg = row.querySelector('.efb-msg-esign-img');
      if (esignImg) {
        var src = esignImg.getAttribute('src') || '';
        cellVal = src.startsWith('data:') ? '[Signature]' : src;
        // F10-E: the typed name after " — " (the same cell).
        var typedNote = row.querySelector('.efb-sig-typed-note');
        if (typedNote) cellVal += ' — ' + (typedNote.getAttribute('data-sig-text') || '');

      // F07: several files of one field (cards with data-csv), joined with " | ".
      } else if (row.querySelector('[data-csv]')) {
        cellVal = Array.prototype.map.call(row.querySelectorAll('[data-csv]'), function (x) { return x.getAttribute('data-csv'); }).join(' | ');

      // Uploaded image
      } else if (row.querySelector('img:not(.efb-msg-esign-img)')) {
        var img = row.querySelector('img:not(.efb-msg-esign-img)');
        cellVal = img.getAttribute('src') || '';

      // File / document link
      } else if (row.querySelector('.efb-reply-btn, a[href]')) {
        var link = row.querySelector('.efb-reply-btn, a[href]');
        cellVal = link.getAttribute('href') || link.textContent.trim();

      // Video
      } else if (row.querySelector('video[src]')) {
        cellVal = row.querySelector('video[src]').getAttribute('src');

      // Audio
      } else if (row.querySelector('audio source[src]')) {
        cellVal = row.querySelector('audio source[src]').getAttribute('src');

      // Checkbox list
      } else if (row.querySelector('.efb-msg-checkbox-list')) {
        var items = row.querySelectorAll('.efb-msg-checkbox-item');
        var vals = [];
        items.forEach(function(ci) {
          var iconEl = ci.querySelector('i');
          if (iconEl) iconEl.remove();
          vals.push(ci.textContent.trim());
        });
        cellVal = vals.join(' | ');

      // Rating – count filled stars
      } else if (row.querySelector('.efb-msg-rating')) {
        var stars = row.querySelectorAll('.bi-star-fill');
        cellVal = String(stars.length);

      // Color swatch – take <code> text
      } else if (row.querySelector('code')) {
        cellVal = row.querySelector('code').textContent.trim();

      // Price tag
      } else if (row.querySelector('.efb-msg-price-tag')) {
        cellVal = row.querySelector('.efb-msg-price-tag').textContent.trim();

      // Plain text
      } else {
        var valEl = row.querySelector('.efb-msg-field-value');
        if (valEl) cellVal = valEl.textContent.trim();
      }

      rowData[key] = (rowData[key] ? rowData[key] + ' | ' : '') + cellVal;
    });

    // Payment items
    card.querySelectorAll('.efb-msg-payment .efb-msg-payment-item').forEach(function(item) {
      var lbl = item.querySelector('.efb-msg-payment-label');
      var val = item.querySelector('.efb-msg-payment-val');
      if (lbl && val) {
        var key = 'Payment: ' + lbl.textContent.trim();
        rowData[key] = val.textContent.trim();
      }
    });

    csvRows.push(allHeaders.map(function(h) { return csvEscape_EFB(rowData[h] || ''); }).join(','));
  });

  var bom = '\uFEFF';
  var blob = new Blob([bom + csvRows.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
  var url = URL.createObjectURL(blob);
  var a = document.createElement('a');
  a.href = url;
  a.download = 'form-response-' + Date.now() + '.csv';
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}

function fun_tracking_show_emsFormBuilder() {
  const time = pro_efb==true ? 10 :900;
  const getUrlparams = new URLSearchParams(location.search);
  let get_track = getUrlparams.get('track') !=null ? sanitize_text_efb(getUrlparams.get('track')) :null;
  /* The code comes from the address bar, so anyone can craft it. It goes into
     an attribute of markup assigned with innerHTML below: sanitize_text_efb()
     drops < and > but not quotes, and a " closed the attribute and added an
     event handler. Escape it for the attribute as well. */
  if(get_track){ get_track= `value="${escHtmlEfb(get_track)}"`; change_url_back_persia_pay_efb()}else{get_track='';}
  setTimeout(() => {
    if (typeof efb_apply_resp_colors === 'function') efb_apply_resp_colors();
    document.getElementById("body_tracker_emsFormBuilder").innerHTML = `
    <div class="efb  ${ajax_object_efm.rtl == 1 ? 'rtl-text' : ''}" >
                  <div class="efb efb-tracker-card" id="body_efb-track" data-formid="0">
                      <div class="efb efb-tracker-icon-wrap">
                        <i class="efb bi-shield-check efb-tracker-icon-circle"></i>
                      </div>
                      <h4 class="efb efb-tracker-title">${ajax_object_efm.text.pleaseEnterTheTracking}</h4>
                      <p class="efb efb-tracker-subtitle">${ajax_object_efm.text.trackingCode}</p>
                      <div class="efb efb-tracker-input-group">
                        <i class="efb bi-hash efb-tracker-input-icon"></i>
                        <input type="text" class="efb input-efb efb-tracker-input" placeholder="${ajax_object_efm.text.entrTrkngNo}" id="trackingCodeEfb" ${get_track} style="unicode-bidi:plaintext" autocomplete="off" spellcheck="false">
                      </div>
                      ${setting_emsFormBuilder.scaptcha==true && setting_emsFormBuilder.siteKey ? `<div class="efb efb-tracker-captcha"><div class="efb row mx-0 efb-captcha-box" role="group" aria-label="${escHtmlEfb((ajax_object_efm.text && ajax_object_efm.text.captchaLabel) || 'Security check')}"><div class="efb efb-captcha g-recaptcha my-2" data-provider="recaptcha_v2" data-sitekey="${escHtmlEfb(setting_emsFormBuilder.siteKey)}" data-formid="-1" data-ctx="tracker"></div><small class="efb efb-captcha-msg" role="status" aria-live="polite"></small></div></div>` : ''}
                      <button type="submit" class="efb btn btn-pinkEfb efb-tracker-btn" id="vaid_check_emsFormBuilder" onclick="fun_vaid_tracker_check_emsFormBuilder()">
                        <i class="efb bi-search efb-tracker-btn-icon"></i> ${ajax_object_efm.text.search}
                      </button>
                  </div>
              <!-- efb -->
          </div>
          <div id="alert_efb" class="efb mx-5"></div>
  `
    if(setting_emsFormBuilder.scaptcha==true && setting_emsFormBuilder.siteKey){
      sitekye_emsFormBuilder=setting_emsFormBuilder.siteKey;
      if (typeof loadCaptcha_efb === 'function') loadCaptcha_efb();
    }
  }, time);
}


/* QA2-014: Enter in the code box searches. */
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Enter' || !e.target || e.target.id !== 'trackingCodeEfb') return;
  e.preventDefault();
  const b = document.getElementById('vaid_check_emsFormBuilder');
  if (b && !b.classList.contains('disabled')) b.click();
});
function fun_vaid_tracker_check_emsFormBuilder() {
  if (!navigator.onLine) {
    noti_message_efb_v4(efb_var.text.offlineSend , 'danger' , `body_efb-track`,0 );
    return;
  }
  const innrBtn = document.getElementById('vaid_check_emsFormBuilder').innerHTML;
  document.getElementById('vaid_check_emsFormBuilder').innerHTML = `<i class="efb fs-5 bi-hourglass-split"></i>`
  document.getElementById('vaid_check_emsFormBuilder').classList.toggle('disabled')
  el = document.getElementById('trackingCodeEfb').value;
  if (el.length < 5) {
    document.getElementById('vaid_check_emsFormBuilder').innerHTML = innrBtn
    document.getElementById('vaid_check_emsFormBuilder').classList.toggle('disabled')
    noti_message_efb_v4(ajax_object_efm.text.trackingCodeIsNotValid, 'danger' ,'body_efb-track',0)
  } else {
    if (currentTab_emsFormBuilder == 0) {
        const captcha = sendBack_emsFormBuilder_pub.filter(x=>Number(x.form_id)==-1 && x.id_=='captcha_v2');
        recaptcha_emsFormBuilder = '';
        // F12b: the tracking box's CAPTCHA (any service; context "tracker"): a visible one must be solved first.
        const cpTrack = document.querySelector('.efb-captcha[data-formid="-1"][data-ctx="tracker"]') || document.querySelector('.efb-tracker-captcha .efb-captcha[data-formid="-1"]');
        const cpNeeds = !!cpTrack && (!window.EFBCaptcha || !window.EFBCaptcha.config || (function (c) { return c.kind === 'widget' && !c.ex; })(window.EFBCaptcha.config(cpTrack)));
        if(captcha.length>0){
            recaptcha_emsFormBuilder=captcha[0].value;
        }else if (cpNeeds) {
            document.getElementById('vaid_check_emsFormBuilder').innerHTML = innrBtn
            document.getElementById('vaid_check_emsFormBuilder').classList.toggle('disabled')
            noti_message_efb_v4(ajax_object_efm.text.checkedBoxIANotRobot, 'danger' ,'body_efb-track',0)
            return;
        }
        sessionStorage.setItem('track', el);
        data = {
          action: "get_track_Emsfb",
          value: el,
          name: formNameEfb,
          valid: recaptcha_emsFormBuilder,
          nonce: (typeof _efb_core_nonce_ !== 'undefined' && _efb_core_nonce_) ? _efb_core_nonce_ : ajax_object_efm.nonce,
          sid:efb_var.sid,
          id: 0,
        };
        // F12 (P20) / F12b: an invisible tracking box (v3, v2 invisible, an add-on that checks on submit) asks for its token now.
        if (window.EFBCaptcha && cpTrack && !cpNeeds) {
          window.EFBCaptcha.token('tracker').then((tk) => { data.valid = tk || ''; post_api_tracker_check_efb(data, innrBtn); });
          return;
        }
        post_api_tracker_check_efb(data,innrBtn);
    }
  }
}

function emsFormBuilder_show_content_message(value, content) {
  const body = EfbResponseViewer.buildPublicResponseBody(value, content);
  setTimeout(() => {
    EfbResponseViewer.initAfterRender(value.msg_id, false);
  }, 50);
  return body;
}

function efb_reply_button_state_efb(isSending) {
  const button = document.getElementById('replayB_emsFormBuilder');
  if (!button) return;
  button.classList.toggle('disabled', isSending);
  button.disabled = isSending;
  button.setAttribute('aria-busy', isSending ? 'true' : 'false');
  button.innerHTML = isSending
    ? `<i class="efb fs-5 bi-hourglass-split mx-1"></i>${efb_var.text.sending}`
    : efb_var.text.reply;
  if (!isSending && document.activeElement && document.activeElement === document.body) button.focus({ preventScroll: true }); // switched off it had lost the focus
}

function fun_send_replayMessage_emsFormBuilder(id) {
  const replyButton = document.getElementById('replayB_emsFormBuilder');
  if (!replyButton || replyButton.disabled || replyButton.classList.contains('disabled')) return false;
  efb_reply_button_state_efb(true);
  setTimeout(async () => {
    let message = EfbResponseViewer.getEditorValue();
    message = message == null ? '' : sanitize_text_efb(message);
    message = typeof message === 'string' ? message.trim() : '';
    if (message.length < 1) {
      check_msg_ext_resp_efb();
      document.getElementById('replay_state__emsFormBuilder').innerHTML = `<p class="efb fs-6"><i class="efb bi-exclamation-triangle-fill nmsgefb"></i> ${efb_var.text.error}: ${efb_var.text.pleaseEnterVaildValue}</p>`;
      efb_reply_button_state_efb(false);
      return;
    }

    const userName = typeof ajax_object_efm.user_name === 'string' ? ajax_object_efm.user_name : '';
    const by = userName.length > 1 ? userName : efb_var.text.guest;
    const responseMessage = {id_:'message', name:'message', type:'text', amount:0, value: message, by: by, session: sessionPub_emsFormBuilder, form_id:-1};
    try {
      await fun_sendBack_emsFormBuilder(responseMessage);
    } catch (error) {
      const state = document.getElementById('replay_state__emsFormBuilder');
      if (state) state.textContent = efb_rv_plain_efb(efb_var.text.error);
      efb_reply_button_state_efb(false);
      return;
    }

    if(typeof setting_emsFormBuilder !== 'undefined' && setting_emsFormBuilder.hasOwnProperty('dsupfile')==true && setting_emsFormBuilder.dsupfile !=true) {
      for(let s = sendBack_emsFormBuilder_pub.length - 1; s >= 0; s-- ){
        if(sendBack_emsFormBuilder_pub[s] && EfbResponseViewer.isResponseUploadId(sendBack_emsFormBuilder_pub[s].id_)) sendBack_emsFormBuilder_pub.splice(s,1)
      }
    }
    const held = await EfbResponseViewer.replyFilesHeld();
    if (held) {
      const state = document.getElementById('replay_state__emsFormBuilder');
      if (state) { state.textContent = held; state.dir = 'auto'; }
      efb_reply_button_state_efb(false);
      return;
    }
    let messages = sendBack_emsFormBuilder_pub.filter(x=>x && (Number(x.form_id)==-1 || EfbResponseViewer.isResponseUploadId(x.id_)) && x.id_!='captcha_v2');
    fun_send_replayMessage_reast_emsFormBuilder(messages);
  }, 100);
  return true;
}

function fun_send_replayMessage_reast_emsFormBuilder(message) {
  if (!navigator.onLine) {
    noti_message_efb_v4(efb_var.text.offlineSend , 'danger' , `replay_state__emsFormBuilder`,0 );
    efb_reply_button_state_efb(false);
    return;
  }
  f_btn =()=>{
    document.getElementById('replay_state__emsFormBuilder').innerHTML = efb_var.text.enterYourMessage;
    document.getElementById('replayM_emsFormBuilder').value = "";
    var _re = document.getElementById('efb_rich_editor'); if (_re) _re.innerHTML = '';
    efb_reply_button_state_efb(false);
  }
  if (message.length < 1) {
    f_btn();
    return;
  }
  const track = sessionStorage.getItem('track') ?? 'null';
  const is_user_track = (ajax_object_efm && ajax_object_efm.is_user === 'admin') ? 'admin' : 'user';
  const efb_sc = (ajax_object_efm && ajax_object_efm.admin_sc) ? ajax_object_efm.admin_sc : (sessionStorage.getItem('efb_sc') || '');
  data = {
    action: "set_rMessage_id_Emsfb",
    type: "POST",
    id: efb_var.msg_id,
    valid: recaptcha_emsFormBuilder,
    message: JSON.stringify(message),
    type: form_type_emsFormBuilder,
    sid:efb_var.sid,
    user_type : is_user_track,
    sc: efb_sc,
    page_id: ajax_object_efm.page_id,
    track: track,
  };
  post_api_r_message_efb(data,message);
}

function fun_emsFormBuilder__add_a_response_to_messages(message, by, userIp, track, date) {
  const resp = fun_emsFormBuilder_show_messages(message, by, '',track, date);
  const body = `<div class="efb   mb-3"><div class="efb  clearfix">${resp}</div></div>`
  document.getElementById('resp_efb').innerHTML += body
}

/* Who to credit on the card that is appended the moment a reply is accepted,
   before any reload re-reads it from the database.
   The server knows the signed-in name and is the only source that agrees with
   what the reloaded list will show, so it wins. The payload carries `by` only
   on the typed-message row, and every attachment is queued ahead of that row -
   so reading it positionally (message[0].by) returned undefined as soon as a
   file was attached, and the card was credited to a guest. */
function efb_reply_sender_name_efb(res, message) {
  const fromServer = res && res.data && res.data.by ? res.data.by : '';
  if (fromServer) return fromServer;

  if (Array.isArray(message)) {
    const authored = message.find(x => x && x.by);
    if (authored) return authored.by;
  }
  if (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.user_name) return ajax_object_efm.user_name;
  return (typeof efb_var !== 'undefined' && efb_var.text) ? efb_var.text.guest : '';
}

function response_Valid_tracker_efb(res) {
  if (res.data.success == true) {
    document.getElementById('body_efb-track').innerHTML = emsFormBuilder_show_content_message(res.data.value, res.data.content)
    setTimeout(() => {
     if(typeof EfbResponseViewer === 'undefined' && typeof reply_attach_efb =='function') {
       reply_attach_efb(res.data.value.msg_id);
     }
     state_rply_btn_efb(100)
    }, 50);
    document.getElementById('body_efb-track').classList.add('card');
  } else {
    // QA2-014: the box stays (a wrong code is typed again, no reload); the reason is read out under it.
    noti_message_efb_v4(res.data.m, 'danger', 'body_efb-track', 0);
    const n = document.querySelector('#body_efb-track #noti_content_efb');
    if (n) n.setAttribute('role', 'alert');
    const i = document.getElementById('trackingCodeEfb');
    if (i) { i.setAttribute('aria-invalid', 'true'); i.focus(); }
  }
}

function response_rMessage_id(res, message) {
  if (res.success == true && res.data.success == true) {
    document.getElementById('replayM_emsFormBuilder').value = "";
    const richEditor = document.getElementById('efb_rich_editor');
    if (richEditor) richEditor.innerHTML = '';
    document.getElementById('replay_state__emsFormBuilder').innerHTML = `<span style="color:#146c43">${res.data.m}</span>`;
    efb_reply_button_state_efb(false);
    // The server's own formatted date; an answer without one: the time of this device.
    const _now = new Date(), _p = (n) => String(n).padStart(2, '0');
    const date = res.data.date || `${_now.getFullYear()}-${_p(_now.getMonth() + 1)}-${_p(_now.getDate())} ${_p(_now.getHours())}:${_p(_now.getMinutes())}:${_p(_now.getSeconds())}`;
    fun_emsFormBuilder__add_a_response_to_messages(message, efb_reply_sender_name_efb(res, message), 0, 0, date);
    EfbResponseViewer.showNewestMessage();
    /* After the card, never before: the reset splices the file rows out of
       sendBack_emsFormBuilder_pub, and only a filtered copy of it stands
       between that array and what was just rendered. */
    if (typeof EfbResponseViewer !== 'undefined' && EfbResponseViewer.resetReplyUploads) {
      EfbResponseViewer.resetReplyUploads();
    }
    for (let i = sendBack_emsFormBuilder_pub.length - 1; i >= 0; i--) {
      const row = sendBack_emsFormBuilder_pub[i];
      if (row && row.id_ === 'message' && Number(row.form_id) === -1) {
        sendBack_emsFormBuilder_pub.splice(i, 1);
      }
    }
    try {
      localStorage.setItem('sendback', JSON.stringify(sendBack_emsFormBuilder_pub));
    } catch (e) {}
  } else if (res.data && res.data.code === 'efb_reply_rate' && Number(res.data.retry_after) > 0) {
    efb_reply_wait_efb(Number(res.data.retry_after));
  } else {
    efb_reply_button_state_efb(false);
    document.getElementById('replay_state__emsFormBuilder').innerHTML = `<p class="efb text-danger bg-warning p-2">${res.data.m}</p>`;
    // F12b follow-up: the CAPTCHA was asked again (the pass ran out): its box comes back.
    if (res.data && /^efb_captcha_/.test(String(res.data.code || ''))) { const cb = document.querySelector('.efb-reply-captcha'); if (cb) cb.hidden = false; }
  }
}

/* F12b follow-up: too many replies — say when the visitor can send again (announced once, polite), keep the typed text,
   and keep Send off with a countdown until then. */
function efb_reply_wait_efb(sec) {
  const st = document.getElementById('replay_state__emsFormBuilder');
  const btn = document.getElementById('replayB_emsFormBuilder');
  const t = (typeof efb_var !== 'undefined' && efb_var.text) || {};
  const loc = String((typeof efb_var !== 'undefined' && efb_var.wp_lan) || document.documentElement.lang || 'en').replace('_', '-');
  const nf = (o) => { try { const x = Object.assign({}, o); if (/^fa\b/i.test(loc)) x.numberingSystem = 'arabext'; else if (/^ar\b/i.test(loc)) x.numberingSystem = 'arab'; return new Intl.NumberFormat(loc, x); } catch (e) { return { format: String }; } };
  const left = (s) => s >= 60 ? nf({ style: 'unit', unit: 'minute', unitDisplay: 'long' }).format(Math.ceil(s / 60)) : nf({ style: 'unit', unit: 'second', unitDisplay: 'long' }).format(s);
  const clock = (s) => nf({}).format(Math.floor(s / 60)) + ':' + nf({ minimumIntegerDigits: 2 }).format(s % 60);
  const label = (typeof ajax_object_efm !== 'undefined' && ajax_object_efm.text && ajax_object_efm.text.reply) || t.reply || 'Reply';
  const rtl = st ? getComputedStyle(st).direction === 'rtl' : false;
  // Readable contrast (dark brown on light amber, about 8:1), the time isolated in <bdi>, at the start of the line.
  if (st) st.innerHTML = `<span class="efb efb-reply-wait p-2 d-block" dir="auto" style="unicode-bidi:plaintext;text-align:${rtl ? 'right' : 'left'};background:#fff3cd;color:#5c3c00;border-radius:.375rem">${String(t.replyWaitFor || 'Too many replies for now. You can send again in %s. Your text is kept.').replace('%s', '<bdi>' + left(sec) + '</bdi>')}</span>`;
  clearInterval(window.efbReplyWaitTimer);
  let n = Math.max(1, Math.round(sec));
  const tick = () => {
    if (!btn) return;
    btn.disabled = true; btn.classList.add('disabled'); btn.setAttribute('aria-disabled', 'true');
    btn.innerHTML = `${label} <span aria-hidden="true" dir="ltr">(${clock(n)})</span>`;
    if (n-- > 0) return;
    clearInterval(window.efbReplyWaitTimer);
    efb_reply_button_state_efb(false);
    btn.removeAttribute('aria-disabled');
    if (st) st.textContent = t.replyReady || 'You can send your reply now.';
  };
  tick();
  window.efbReplyWaitTimer = setInterval(tick, 1000);
}


/* ------------------------------------------------------------------ F07: files in the viewer */
function efbFileExtEfb(url) {
  const path = String(url || '').split(/[?#]/)[0];
  const name = path.slice(path.lastIndexOf('/') + 1);
  const dot = name.lastIndexOf('.');
  return dot === -1 ? '' : name.slice(dot + 1).toLowerCase();
}
function efbFileIsPrivateEfb(url) {
  const marker = (typeof efb_var !== 'undefined' && efb_var.uploads && efb_var.uploads.private_marker) || '/efb-private/';
  return String(url || '').indexOf(marker) !== -1;
}
/** The address to open: a private file through the admin download action (never its blocked address). */
function efbFileHrefEfb(url) {
  url = String(url || '');
  if (!efbFileIsPrivateEfb(url)) return url;
  const marker = (typeof efb_var !== 'undefined' && efb_var.uploads && efb_var.uploads.private_marker) || '/efb-private/';
  const rel = url.slice(url.indexOf(marker) + marker.length).split(/[?#]/)[0];
  const base = typeof efb_var !== 'undefined' && efb_var.uploads && efb_var.uploads.download;
  if (!base || !/^[0-9]{4}\/[0-9]{2}\/efb-[A-Za-z0-9.-]+$/.test(rel)) return '#';
  return base + (base.indexOf('?') === -1 ? '?' : '&') + 'f=' + encodeURIComponent(rel);
}
function efbFileSizeEfb(bytes) {
  const n = Number(bytes) || 0;
  if (n <= 0) return '';
  const loc = String((typeof efb_var !== 'undefined' && efb_var.wp_lan) || 'en').replace('_', '-');
  const fmt = (v, d) => { const o = { maximumFractionDigits: d }; if (/^fa\b/i.test(loc)) o.numberingSystem = 'arabext'; else if (/^ar\b/i.test(loc)) o.numberingSystem = 'arab'; try { return new Intl.NumberFormat(loc, o).format(v); } catch (e) { return String(v); } };
  const t = (typeof efb_var !== 'undefined' && efb_var.text) || {};
  return n < 1048576 ? (t.fileSizeKB || '%s KB').replace('%s', fmt(Math.max(1, Math.round(n / 1024)), 0)) : (t.fileSizeMB || '%s MB').replace('%s', fmt(Math.round(n / 104857.6) / 10, 1));
}
/** Cards of the files of one field. The rows are escaped on entry (fnm, url); only http(s) addresses arrive here. */
function efbFileCardsEfb(rows) {
  const t = (typeof efb_var !== 'undefined' && efb_var.text) || {};
  const label = (typeof efb_n_efb === 'function' ? efb_n_efb('filesOfField', rows.length, '%s file', '%s files') : (t.filesOfField || '%s files')).replace('%s', String(rows.length));
  return `<div class="efb efb-file-cards" role="list" aria-label="${label}">` + rows.map((r) => {
    const href = efbFileHrefEfb(r.url);
    const ext = efbFileExtEfb(r.url);
    const name = r.fnm ? String(r.fnm) : String(r.url).split('/').pop();
    const size = efbFileSizeEfb(r.fsz);
    const thumb = ['jpg', 'jpeg', 'png', 'gif', 'webp'].indexOf(ext) !== -1
      ? `<img src="${href}" alt="" class="efb efb-file-card-thumb" loading="lazy">`
      : `<i class="efb bi-file-earmark efb-file-card-icon" aria-hidden="true"></i>`;
    return `<div role="listitem" class="efb efb-file-card" data-csv="${href}"><a href="${href}" target="_blank" rel="noopener noreferrer" class="efb efb-file-card-link">${thumb}<bdi dir="auto" class="efb efb-file-card-name" title="${name}">${name}</bdi></a>${size ? `<span class="efb efb-file-card-size" dir="auto">${size}</span>` : ''}</div>`;
  }).join('') + '</div>';
}
