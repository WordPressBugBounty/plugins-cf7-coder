/**
 * CF7 HTML Editor – front-end form options.
 * Per-form settings come from the `data-cf7-coder` attribute of the <form> element.
 */
(function () {
  'use strict';

  var i18n = window.cf7CoderFront || {};
  var startedAt = Date.now();

  function getConfig(form) {
    if (!form || !form.getAttribute) {
      return null;
    }
    var raw = form.getAttribute('data-cf7-coder');
    if (!raw) {
      return null;
    }
    try {
      return JSON.parse(raw);
    } catch (e) {
      return null;
    }
  }

  // Runs handler for CF7 DOM events (dispatched on the <form>) of forms with a config.
  function onFormEvent(type, handler) {
    document.addEventListener(type, function (event) {
      var form = event.target;
      var config = getConfig(form);
      if (config) {
        handler(event, form, config);
      }
    });
  }

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function cssEscape(value) {
    if (window.CSS && CSS.escape) {
      return CSS.escape(value);
    }
    return String(value).replace(/["\\]/g, '\\$&');
  }

  function submitButton(form) {
    return form.querySelector('input[type="submit"], button[type="submit"]');
  }

  function responseOutput(form) {
    return form.querySelector('.wpcf7-response-output');
  }

  function restoreSubmitButton(form) {
    var btn = submitButton(form);
    if (!btn || btn.dataset.cf7cLabel === undefined) {
      return;
    }
    btn.disabled = false;
    if (btn.tagName === 'INPUT') {
      btn.value = btn.dataset.cf7cLabel;
    } else {
      btn.textContent = btn.dataset.cf7cLabel;
    }
    delete btn.dataset.cf7cLabel;
  }

  function scrollToMessage(form) {
    var message = responseOutput(form);
    if (message) {
      message.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  /* When the request itself fails (no connection, HTTP 500, not a JSON response), CF7 fires no
     event and stays in the "submitting" state, in which it ignores further submissions.
     Bring the form back, so the visitor can try again. */
  function recoverFromRequestError(form, config) {
    form.wpcf7.status = 'failed';
    form.setAttribute('data-status', 'failed');
    form.classList.remove('submitting');
    form.classList.add('failed');
    form.dispatchEvent(new CustomEvent('wpcf7statuschanged', {
      bubbles: true,
      detail: { contactFormId: form.wpcf7.id, unitTag: form.wpcf7.unitTag, status: 'failed', prevStatus: 'submitting' },
    }));
    restoreSubmitButton(form);

    var wrapper = form.closest('.wpcf7');
    var status = wrapper && wrapper.querySelector('.screen-reader-response [role="status"]');
    var message = responseOutput(form);
    if (status) {
      status.textContent = config.errorMessage || '';
    }
    if (message) {
      message.textContent = config.errorMessage || '';
    }
    if (config.scroll) {
      scrollToMessage(form);
    }
  }

  function watchRequestErrors() {
    var cf7 = window.wpcf7;
    if (!cf7 || typeof cf7.submit !== 'function' || cf7.submit.cf7Coder) {
      return;
    }
    var submit = cf7.submit;
    cf7.submit = function (form) {
      var result = submit.apply(this, arguments);
      if (result && typeof result.catch === 'function') {
        result.catch(function (error) {
          var config = getConfig(form);
          if (config && config.disableSubmit && form.wpcf7 && form.wpcf7.status === 'submitting') {
            recoverFromRequestError(form, config);
          }
          throw error; // Still reported in the console.
        });
      }
      return result;
    };
    cf7.submit.cf7Coder = true;
  }

  // Capture phase: runs before CF7's own submit handler calls wpcf7.submit().
  document.addEventListener('submit', watchRequestErrors, true);

  /* Time check (spam protection): seconds spent on the page before submitting.
     Capture phase on document runs before CF7 builds the FormData. */
  document.addEventListener('submit', function (event) {
    var form = event.target;
    var config = getConfig(form);
    if (!config || !config.timeTrap) {
      return;
    }
    var field = form.querySelector('input[name="_cf7c_elapsed"]');
    if (field) {
      field.value = ((Date.now() - startedAt) / 1000).toFixed(1);
    }
  }, true);

  /* Disable the submit button while sending. */
  onFormEvent('wpcf7beforesubmit', function (event, form, config) {
    var oldLink = form.querySelector('.cf7c-open-page');
    if (oldLink) {
      oldLink.parentNode.removeChild(oldLink);
    }

    if (config.autoHide) {
      var message = responseOutput(form);
      if (message) {
        clearTimeout(message._cf7cTimer);
        clearTimeout(message._cf7cTimer2);
        message.style.transition = '';
        message.style.opacity = '';
        message.style.display = '';
      }
    }

    if (!config.disableSubmit) {
      return;
    }
    var btn = submitButton(form);
    if (!btn) {
      return;
    }
    var isInput = btn.tagName === 'INPUT';
    btn.dataset.cf7cLabel = isInput ? btn.value : btn.textContent;
    btn.disabled = true;
    if (i18n.sending) {
      if (isInput) {
        btn.value = i18n.sending;
      } else {
        btn.textContent = i18n.sending;
      }
    }
  });

  /* wpcf7submit fires after every response: sent, failed, invalid, unaccepted, spam, aborted. */
  onFormEvent('wpcf7submit', function (event, form, config) {
    if (config.disableSubmit) {
      restoreSubmitButton(form);
    }

    if (config.scroll) {
      // The message text is inserted right after this event.
      setTimeout(function () {
        scrollToMessage(form);
      }, 0);
    }
  });

  /* Remove refill: restore default values after a validation error.
     form.reset() is not used: it would trigger CF7's reset, which removes the error messages. */
  onFormEvent('wpcf7invalid', function (event, form, config) {
    if (!config.removeRefill) {
      return;
    }
    form.querySelectorAll('input, textarea, select').forEach(function (field) {
      switch (field.type) {
        case 'hidden':
        case 'submit':
        case 'button':
        case 'image':
        case 'reset':
          break;
        case 'checkbox':
        case 'radio':
          field.checked = field.defaultChecked;
          break;
        case 'file':
          field.value = '';
          break;
        case 'select-one':
        case 'select-multiple':
          Array.prototype.forEach.call(field.options, function (option) {
            option.selected = option.defaultSelected;
          });
          break;
        default:
          field.value = field.defaultValue;
      }
    });
    form.dispatchEvent(new Event('change', { bubbles: true }));
  });

  /* Replaces [field-name] placeholders in the redirect URL with submitted values.
     WordPress stores the brackets URL-encoded (%5B...%5D), so both forms are accepted.
     Only names of submitted fields are replaced (e.g. ?filter[cat]=1 is kept as is). */
  function buildRedirectUrl(url, detail) {
    var values = {};
    (detail && detail.inputs ? detail.inputs : []).forEach(function (input) {
      var name = String(input.name).replace(/\[\]$/, '');
      if (!values[name]) {
        values[name] = [];
      }
      values[name].push(typeof input.value === 'string' ? input.value : '');
    });

    return url.replace(/(?:\[|%5B)([a-zA-Z_][0-9a-zA-Z:._-]*)(?:\]|%5D)/gi, function (match, name) {
      return Object.prototype.hasOwnProperty.call(values, name) ? encodeURIComponent(values[name].join(', ')) : match;
    });
  }

  /* Sends the analytics event. `done` is called once the event is handed over
     (or after a short timeout), so a redirect doesn't cancel it. */
  function sendAnalytics(ga, done) {
    var called = false;
    var finish = function () {
      if (!called) {
        called = true;
        done();
      }
    };
    var hasGtm = !!(window.google_tag_manager && Object.keys(window.google_tag_manager).some(function (key) {
      return key.indexOf('GTM-') === 0;
    }));
    var hasGtag = typeof window.gtag === 'function';
    var useGtag = ga.target === 'gtag' || (ga.target === 'auto' && !hasGtm && hasGtag);

    setTimeout(finish, 1000);

    if (useGtag && hasGtag) {
      // GA4 via gtag.js: a plain dataLayer object is not sent to GA4 as an event.
      window.gtag('event', ga.event, { form_id: ga.id, form_title: ga.title, event_callback: finish });
      return;
    }

    var data = { event: ga.event, cf7FormId: ga.id, cf7FormTitle: ga.title };
    if (hasGtm) {
      // GTM calls eventCallback when the tags of this event have fired.
      data.eventCallback = finish;
      data.eventTimeout = 1000;
    }
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push(data);

    if (!hasGtm) {
      finish();
    }
  }

  /* The browser blocks a new tab when the server answers too long after the click.
     A separate element: CF7 hides the text of its message from screen readers and rewrites it. */
  function showOpenPageLink(form, url) {
    var line = document.createElement('p');
    var link = document.createElement('a');
    var message = responseOutput(form);

    line.className = 'cf7c-open-page';
    line.setAttribute('role', 'status');
    line.appendChild(document.createTextNode((i18n.tabBlocked || '') + ' '));
    link.href = url;
    link.target = '_blank';
    link.rel = 'noopener';
    link.textContent = i18n.openPage || url;
    line.appendChild(link);

    if (message) {
      message.parentNode.insertBefore(line, message.nextSibling);
    } else {
      form.appendChild(line);
    }
  }

  function redirect(config, detail, form) {
    var url = buildRedirectUrl(config.url, detail);
    if (config.download) {
      var link = document.createElement('a');
      link.href = url;
      link.download = '';
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    } else if (config.newTab) {
      if (!window.open(url, '_blank')) {
        showOpenPageLink(form, url);
      }
    } else {
      window.location.href = url;
    }
  }

  onFormEvent('wpcf7mailsent', function (event, form, config) {
    var hasRedirect = !!(config.redirect && config.redirect.url);
    var detail = event.detail;

    if (config.ga) {
      // A new tab or a download doesn't leave the page, only a same-window redirect waits.
      var waits = hasRedirect && !config.redirect.newTab && !config.redirect.download;
      sendAnalytics(config.ga, function () {
        if (waits) {
          redirect(config.redirect, detail, form);
        }
      });
      if (waits) {
        hasRedirect = false;
      }
    }

    if (config.hideForm) {
      Array.prototype.forEach.call(form.children, function (child) {
        if (!child.classList.contains('wpcf7-response-output')) {
          child.style.display = 'none';
        }
      });
    }

    if (config.autoHide) {
      var message = responseOutput(form);
      if (message) {
        message._cf7cTimer = setTimeout(function () {
          message.style.transition = 'opacity 0.5s';
          message.style.opacity = '0';
          message._cf7cTimer2 = setTimeout(function () {
            message.style.display = 'none';
            message.style.opacity = '';
          }, 500);
        }, config.autoHide * 1000);
      }
    }

    if (hasRedirect) {
      // Not delayed: window.open relies on the recent click (user activation expires quickly).
      redirect(config.redirect, detail, form);
    }
  });

  /* Pre-fill fields from URL parameters (?your-email=...).
     Default values are updated too, so CF7 resetting the form (page caching) keeps them. */
  function prefill(form) {
    var params = new URLSearchParams(window.location.search);
    params.forEach(function (value, key) {
      if (key.charAt(0) === '_') {
        return;
      }
      var fields = form.querySelectorAll('[name="' + cssEscape(key) + '"], [name="' + cssEscape(key + '[]') + '"]');
      Array.prototype.forEach.call(fields, function (field) {
        if (field.type === 'checkbox' || field.type === 'radio') {
          if (field.value === value || (fields.length === 1 && (value === '1' || value === 'true'))) {
            field.checked = true;
            field.defaultChecked = true;
          }
        } else if (field.tagName === 'SELECT') {
          var option = field.querySelector('option[value="' + cssEscape(value) + '"]');
          if (option) {
            option.selected = true;
            option.defaultSelected = true;
          }
        } else if (field.type !== 'file' && field.type !== 'submit') {
          field.value = value;
          field.defaultValue = value;
        }
      });
    });
  }

  ready(function () {
    document.querySelectorAll('form[data-cf7-coder]').forEach(function (form) {
      var config = getConfig(form);
      if (config && config.prefill) {
        prefill(form);
      }
    });
  });
})();
