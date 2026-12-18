/* global efbAdminBarDevMode */
(function () {
  'use strict';

  var config = window.efbAdminBarDevMode;
  var item = document.getElementById('wp-admin-bar-efb-development-mode');

  if (!config || !item) {
    return;
  }

  var link = item.querySelector('.ab-item');
  var label = item.querySelector('.efb-admin-bar-dev-mode__label');
  var busy = false;

  if (!link || !label || !window.fetch || !window.URLSearchParams) {
    return;
  }

  function showNotice(message, type, offerReload) {
    var notice = document.getElementById('efb-admin-bar-dev-mode-notice');

    if (!notice) {
      notice = document.createElement('div');
      notice.id = 'efb-admin-bar-dev-mode-notice';
      notice.setAttribute('role', 'status');
      notice.setAttribute('aria-live', 'polite');
      document.body.appendChild(notice);
    }

    notice.className = 'efb-admin-bar-dev-mode-notice is-' + type;
    notice.textContent = '';

    var messageElement = document.createElement('span');
    messageElement.className = 'efb-admin-bar-dev-mode-notice__message';
    messageElement.textContent = message;
    notice.appendChild(messageElement);

    if (offerReload) {
      var reloadButton = document.createElement('button');
      reloadButton.type = 'button';
      reloadButton.className = 'efb-admin-bar-dev-mode-notice__reload';
      reloadButton.textContent = config.labels.reload;
      reloadButton.addEventListener('click', function () {
        window.location.reload();
      });
      notice.appendChild(reloadButton);
    }

    var closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'efb-admin-bar-dev-mode-notice__close';
    closeButton.setAttribute('aria-label', config.labels.close);
    closeButton.title = config.labels.close;
    closeButton.textContent = '\u00d7';
    closeButton.addEventListener('click', function () {
      notice.remove();
    });
    notice.appendChild(closeButton);
  }

  /* G4-8: the item stays a link of the toolbar's menu (a role=button may not sit in a role=menu); its own text
     ("Sandbox: Off" / "Sandbox: On") is its name and says the state. */
  function setState(enabled) {
    item.classList.toggle('is-enabled', enabled);
    item.classList.toggle('is-disabled', !enabled);
    label.textContent = enabled ? config.labels.on : config.labels.off;
  }

  setState(item.classList.contains('is-enabled'));

  /* G4-8: turning Sandbox ON asks first (payments go to test servers); a small dialog that keeps focus inside,
     closes on Esc, Cancel or a click outside, and gives focus back to the item. Turning it off asks nothing. */
  /* R7 B3: the same question for Settings › General "Development Mode": openConfirm(opener, onYes) gives focus back
     to the opener and runs onYes instead of the toolbar's own toggle; from there it opens in the middle. */
  var back = null;

  function closeConfirm() {
    var d = document.getElementById('efb-dev-mode-confirm');
    if (d) {
      d.remove();
      document.removeEventListener('mousedown', outside, true);
      (back || link).focus();
    }
  }

  function outside(e) {
    var d = document.getElementById('efb-dev-mode-confirm');
    if (d && !d.contains(e.target) && !item.contains(e.target) && !(back && back.contains(e.target))) {
      // QA r8 B3: the press outside must not move focus to the page: it goes back to the switch (or the item).
      e.preventDefault();
      closeConfirm();
    }
  }

  function openConfirm(opener, onYes) {
    closeConfirm();
    back = opener && opener.nodeType === 1 ? opener : null;
    var L = config.labels;
    var d = document.createElement('div');
    d.id = 'efb-dev-mode-confirm';
    if (back) {
      d.className = 'is-center';
    }
    d.setAttribute('role', 'dialog');
    d.setAttribute('aria-modal', 'true');
    d.setAttribute('aria-labelledby', 'efb-dev-mode-confirm-h');
    d.setAttribute('aria-describedby', 'efb-dev-mode-confirm-p');
    var h = document.createElement('h2');
    h.id = 'efb-dev-mode-confirm-h';
    h.textContent = L.confirmTitle;
    var p = document.createElement('p');
    p.id = 'efb-dev-mode-confirm-p';
    p.textContent = L.confirmText;
    var row = document.createElement('div');
    row.className = 'efb-dev-mode-confirm__btns';
    var yes = document.createElement('button');
    yes.type = 'button';
    yes.className = 'efb-dev-mode-confirm__yes';
    yes.textContent = L.confirmYes;
    var no = document.createElement('button');
    no.type = 'button';
    no.className = 'efb-dev-mode-confirm__no';
    no.textContent = L.cancel;
    row.appendChild(yes);
    row.appendChild(no);
    d.appendChild(h);
    d.appendChild(p);
    d.appendChild(row);
    yes.addEventListener('click', function () { d.remove(); document.removeEventListener('mousedown', outside, true); (back || link).focus(); if (back) { onYes(); } else { toggle(true); } });
    no.addEventListener('click', closeConfirm);
    d.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); closeConfirm(); return; }
      if (e.key === 'Tab') {
        e.preventDefault();
        (document.activeElement === no ? yes : no).focus();
      }
    });
    document.body.appendChild(d);
    document.addEventListener('mousedown', outside, true);
    // The safe choice has focus: Enter right away changes nothing.
    no.focus();
  }

  window.efbDevModeConfirm = openConfirm;

  link.addEventListener('click', function (event) {
    event.preventDefault();

    if (busy) {
      return;
    }

    if (!item.classList.contains('is-enabled')) {
      openConfirm(null);
      return;
    }

    toggle(false);
  });

  function toggle(confirmed) {
    busy = true;
    item.classList.add('is-busy');
    link.setAttribute('aria-busy', 'true');
    label.textContent = config.labels.updating;

    window.fetch(config.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: new URLSearchParams(confirmed ? {
        action: 'efb_toggle_development_mode',
        nonce: config.nonce,
        confirm: '1'
      } : {
        action: 'efb_toggle_development_mode',
        nonce: config.nonce
      }).toString()
    })
      .then(function (response) {
        return response.json()
          .catch(function () {
            return { success: false, data: { message: config.labels.error } };
          })
          .then(function (payload) {
            if (!response.ok || !payload.success) {
              throw new Error(payload && payload.data && payload.data.message ? payload.data.message : config.labels.error);
            }
            return payload.data;
          });
      })
      .then(function (data) {
        setState(Boolean(data.enabled));
        showNotice(data.message, 'success', true);
        busy = false;
        item.classList.remove('is-busy');
        link.removeAttribute('aria-busy');
      })
      .catch(function (error) {
        setState(item.classList.contains('is-enabled'));
        showNotice(error && error.message ? error.message : config.labels.error, 'error');
        busy = false;
        item.classList.remove('is-busy');
        link.removeAttribute('aria-busy');
      });
  }
}());
