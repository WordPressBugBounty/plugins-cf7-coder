/**
 * CF7 HTML Editor – admin: code editors for the form template, mail bodies and custom CSS.
 */
'use strict';
(function ($) {
  const cfg = window.cf7CoderAdmin || {};
  const i18n = cfg.i18n || {};
  const CM = window.wp && window.wp.CodeMirror;
  const canEdit = !!(cfg.editor && CM && window.wp.codeEditor && typeof window.wp.codeEditor.initialize === 'function');

  const editors = []; // { cm, textarea, kind }
  let formEditor = null;
  let knownTags = new Set(); // Mail-tags that the form template provides.
  let dark = !!cfg.dark;

  /* ---------------------------------------------------------------------------
   * Syntax modes: HTML + Contact Form 7 form-tags / mail-tags (overlay).
   * ------------------------------------------------------------------------- */

  function stripStar(type) {
    return type.replace(/\*$/, '');
  }

  function defineModes() {
    if (!CM.overlayMode || CM.modes['cf7-form']) {
      return;
    }

    const types = new Set(cfg.tagTypes || []);
    const openTag = /^\[\/?([a-zA-Z_][0-9a-zA-Z:._-]*\*?)/;

    const isKnownType = function (type) {
      return types.size === 0 || types.has(type) || types.has(stripStar(type));
    };

    // [type* name option:value "value" ...]
    const formOverlay = {
      startState: function () {
        return { inTag: false, part: '' };
      },
      copyState: function (state) {
        return { inTag: state.inTag, part: state.part };
      },
      token: function (stream, state) {
        if (!state.inTag) {
          if (stream.peek() === '[') {
            const match = stream.match(openTag, false);
            if (match && isKnownType(match[1])) {
              stream.next();
              state.inTag = true;
              state.part = 'type';
              return 'cf7-bracket';
            }
          }
          stream.next();
          while (!stream.eol() && stream.peek() !== '[') {
            stream.next();
          }
          return null;
        }

        if (stream.eatSpace()) {
          return null;
        }

        const ch = stream.peek();

        if (ch === ']') {
          stream.next();
          state.inTag = false;
          state.part = '';
          return 'cf7-bracket';
        }

        if (state.part === 'type' && stream.match(/^\/?[a-zA-Z_][0-9a-zA-Z:._-]*\*?/)) {
          state.part = 'name';
          return 'cf7-type';
        }

        if (ch === '"' || ch === "'") {
          stream.next();
          while (!stream.eol()) {
            if (stream.next() === ch) {
              break;
            }
          }
          state.part = 'options';
          return 'cf7-value';
        }

        if (stream.match(/^[^\s\]"']+/)) {
          const isName = state.part === 'name' && stream.current().indexOf(':') === -1;
          state.part = 'options';
          return isName ? 'cf7-name' : 'cf7-option';
        }

        stream.next();
        return null;
      },
    };

    // [your-name], [_site_url] ...
    // Brackets inside <style> and comments are not checked: selectors, Outlook conditions.
    const mailOverlay = {
      startState: function () {
        return { skip: '' };
      },
      copyState: function (state) {
        return { skip: state.skip };
      },
      token: function (stream, state) {
        const tag = stream.match(/^\[([a-zA-Z_][0-9a-zA-Z:._-]*)(?:\s+(?:"[^"]*"|'[^']*'))*\s*\]/);
        if (tag) {
          if (isKnownMailTag(tag[1])) {
            return tag[1] === 'endif' ? null : 'cf7-mailtag';
          }
          return state.skip ? null : 'cf7-mailtag-unknown';
        }

        if (state.skip) {
          if (stream.match(state.skip === 'style' ? /^<\/style/i : /^-->/)) {
            state.skip = '';
            return null;
          }
        } else if (stream.match(/^<style/i)) {
          state.skip = 'style';
          return null;
        } else if (stream.match(/^<!--/)) {
          state.skip = 'comment';
          return null;
        }

        stream.next();
        while (!stream.eol() && '[<-'.indexOf(stream.peek()) === -1) {
          stream.next();
        }
        return null;
      },
    };

    CM.defineMode('cf7-form', function (config) {
      return CM.overlayMode(CM.getMode(config, 'htmlmixed'), formOverlay);
    });
    CM.defineMode('cf7-mail-html', function (config) {
      return CM.overlayMode(CM.getMode(config, 'htmlmixed'), mailOverlay);
    });
    CM.defineMode('cf7-mail-text', function (config) {
      return CM.overlayMode(CM.getMode(config, 'text/plain'), mailOverlay);
    });
  }

  /* ---------------------------------------------------------------------------
   * Autocomplete: form-tag types in the form, mail-tags in mail bodies.
   * ------------------------------------------------------------------------- */

  function formFieldNames() {
    const source = formEditor ? formEditor.cm.getValue() : ($('#wpcf7-form').val() || '');
    const nameTypes = new Set(cfg.nameTypes || []);
    const re = /\[\s*([a-zA-Z_][0-9a-zA-Z:._-]*\*?)\s+([a-zA-Z][0-9a-zA-Z:._-]*)/g;
    const names = [];
    let match;

    while ((match = re.exec(source))) {
      const type = match[1];
      const known = nameTypes.size === 0 || nameTypes.has(type) || nameTypes.has(stripStar(type));
      if (known && names.indexOf(match[2]) === -1) {
        names.push(match[2]);
      }
    }

    return names;
  }

  /* ---------------------------------------------------------------------------
   * Mail check: tags of the mail that the form doesn't have (a typo, a renamed field).
   * ------------------------------------------------------------------------- */

  function isKnownMailTag(tag) {
    if (tag.charAt(0) === '_') {
      // Special mail-tags; [_raw_name] and [_format_name "..."] refer to a field.
      const field = tag.match(/^_(?:raw|format)_(.+)$/);
      return !field || knownTags.has(field[1]);
    }
    return tag === 'endif' || knownTags.has(tag);
  }

  // Names of the form-tags and of the fields written in plain HTML: CF7 replaces both.
  function collectKnownTags() {
    const source = $('#wpcf7-form').val() || '';
    const names = new Set(cfg.extraTags || []);
    const tags = /\[\s*[a-zA-Z_][0-9a-zA-Z:._-]*\*?\s+([a-zA-Z][0-9a-zA-Z:._-]*)/g;
    const fields = /\sname\s*=\s*["']?([a-zA-Z][0-9a-zA-Z:._-]*)/g;
    let match;

    while ((match = tags.exec(source))) {
      names.add(match[1]);
    }
    while ((match = fields.exec(source))) {
      names.add(match[1]);
    }

    return names;
  }

  function unknownTagsOf(prefix) {
    const found = [];

    ['recipient', 'sender', 'subject', 'additional-headers', 'body', 'attachments'].forEach(function (name) {
      const id = prefix + '-' + name;
      const field = document.getElementById(id);
      if (!field) {
        return;
      }
      const label = document.querySelector('label[for="' + id + '"]');
      const text = field.value.replace(/<style[\s\S]*?<\/style>|<!--[\s\S]*?-->/gi, '');
      const re = /\[\s*([a-zA-Z_][0-9a-zA-Z:._-]*)(?:\s+(?:"[^"]*"|'[^']*'))*\s*\]/g;
      let match;

      while ((match = re.exec(text))) {
        const item = '[' + match[1] + ']' + (label ? ' (' + label.textContent.trim() + ')' : '');
        if (!isKnownMailTag(match[1]) && found.indexOf(item) === -1) {
          found.push(item);
        }
      }
    });

    return found;
  }

  function checkMails() {
    const names = collectKnownTags();
    const changed = names.size !== knownTags.size || Array.from(names).some(function (name) {
      return !knownTags.has(name);
    });
    knownTags = names;

    if (changed) {
      editors.forEach(function (editor) {
        if (editor.kind === 'mail') {
          editor.cm.setOption('mode', editor.cm.getOption('mode')); // Highlight again.
        }
      });
    }

    let warning = false;

    ['wpcf7-mail', 'wpcf7-mail-2'].forEach(function (prefix) {
      const recipient = document.getElementById(prefix + '-recipient');
      const table = recipient && recipient.closest('table');
      if (!table) {
        return;
      }

      let notice = document.getElementById(prefix + '-cf7c-check');
      if (!notice) {
        notice = document.createElement('p');
        notice.id = prefix + '-cf7c-check';
        notice.className = 'cf7c-mail-check';
        notice.setAttribute('role', 'status');
        table.parentNode.insertBefore(notice, table);
      }

      const active = document.getElementById(prefix + '-active');
      const unknown = !active || active.checked ? unknownTagsOf(prefix) : [];
      const text = unknown.length ? i18n.unknownTags.replace('%s', unknown.join(', ')) : '';
      if (notice.textContent !== text) {
        notice.textContent = text;
      }
      warning = warning || unknown.length > 0;
    });

    const tab = document.getElementById('mail-panel-tab');
    const mark = tab && tab.querySelector('.cf7c-tab-warning');
    if (tab && warning && !mark) {
      const badge = document.createElement('span');
      badge.className = 'cf7c-tab-warning';
      badge.innerHTML = '<span aria-hidden="true">!</span><span class="screen-reader-text"></span>';
      badge.lastChild.textContent = ' ' + i18n.mailWarning;
      (tab.querySelector('a') || tab).appendChild(badge);
    } else if (mark && !warning) {
      mark.remove();
    }
  }

  function initMailCheck() {
    if (!document.getElementById('wpcf7-form') || !document.getElementById('wpcf7-mail-recipient')) {
      return;
    }

    let timer = 0;
    const later = function () {
      clearTimeout(timer);
      timer = setTimeout(checkMails, 300);
    };

    ['form-panel', 'mail-panel'].forEach(function (id) {
      const panel = document.getElementById(id);
      if (panel) {
        panel.addEventListener('input', later);
        panel.addEventListener('change', later);
      }
    });
    editors.forEach(function (editor) {
      if (editor.kind !== 'css') {
        editor.cm.on('change', later);
      }
    });

    checkMails();
  }

  // Inserts a mail-tag and places the cursor after the closing bracket.
  function applyMailTag(cm, data, completion) {
    cm.replaceRange(completion.text, data.from, data.to, 'complete');
    const cur = cm.getCursor();
    if (cm.getLine(cur.line).charAt(cur.ch) === ']') {
      cm.setCursor(CM.Pos(cur.line, cur.ch + 1));
    } else {
      cm.replaceRange(']', cur, cur, 'complete');
    }
  }

  function makeHint(kind) {
    return function (cm, options) {
      const cur = cm.getCursor();
      const before = cm.getLine(cur.line).slice(0, cur.ch);
      const match = before.match(/\[([a-zA-Z_][0-9a-zA-Z:._-]*\*?)?$/);

      if (match) {
        const typed = match[1] || '';
        let list;

        if (kind === 'form') {
          list = (cfg.tagTypes || []).slice().sort().map(function (type) {
            return { text: type + ' ', displayText: type };
          });
        } else {
          list = formFieldNames().concat(cfg.specialTags || []).map(function (tag) {
            return { text: tag, displayText: '[' + tag + ']', hint: applyMailTag };
          });
        }

        list = list.filter(function (item) {
          return item.displayText.replace(/^\[/, '').toLowerCase().indexOf(typed.toLowerCase()) === 0;
        });

        if (!list.length) {
          return null;
        }

        return { list: list, from: CM.Pos(cur.line, cur.ch - typed.length), to: cur };
      }

      if (kind === 'form' && CM.hint && CM.hint.html) {
        return CM.hint.html(cm, options);
      }

      return null;
    };
  }

  /* ---------------------------------------------------------------------------
   * Editors
   * ------------------------------------------------------------------------- */

  function isFullscreen(cm) {
    return !!cm.getOption('fullScreen');
  }

  function setFullscreen(editor, on) {
    editor.cm.setOption('fullScreen', on);
    document.body.classList.toggle('cf7c-is-fullscreen', on);
    if (editor.toolbar) {
      editor.toolbar.classList.toggle('is-fullscreen', on);
      const btn = editor.toolbar.querySelector('.cf7c-fullscreen');
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      btn.querySelector('.cf7c-label').textContent = on ? i18n.exitFullscreen : i18n.fullscreen;
    }
    editor.cm.refresh();
    editor.cm.focus();
  }

  function setDark(on, save) {
    dark = on;
    editors.forEach(function (editor) {
      editor.cm.setOption('theme', on ? 'material' : 'default');
    });
    document.querySelectorAll('.cf7c-theme').forEach(function (btn) {
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });

    if (save && cfg.ajaxUrl) {
      $.post(cfg.ajaxUrl, { action: 'cf7_coder_save_pref', nonce: cfg.nonce, dark: on ? '1' : '0' });
    }
  }

  function button(className, icon, label, pressed) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'button button-small ' + className;
    btn.setAttribute('aria-pressed', pressed ? 'true' : 'false');
    btn.innerHTML = '<span class="dashicons ' + icon + '" aria-hidden="true"></span> <span class="cf7c-label"></span>';
    btn.querySelector('.cf7c-label').textContent = label;
    return btn;
  }

  function addToolbar(editor, hintText) {
    const toolbar = document.createElement('div');
    toolbar.className = 'cf7c-toolbar';

    const hint = document.createElement('span');
    hint.className = 'cf7c-toolbar-hint';
    hint.id = editor.textarea.id + '-cf7c-hint';
    hint.textContent = hintText || '';
    editor.cm.getInputField().setAttribute('aria-describedby', hint.id);

    const fullscreen = button('cf7c-fullscreen', 'dashicons-editor-expand', i18n.fullscreen, false);
    fullscreen.addEventListener('click', function () {
      setFullscreen(editor, !isFullscreen(editor.cm));
    });

    const theme = button('cf7c-theme', 'dashicons-admin-appearance', i18n.darkTheme, dark);
    theme.addEventListener('click', function () {
      setDark(!dark, true);
    });

    toolbar.appendChild(hint);
    if (editor.kind === 'form') {
      toolbar.appendChild(previewButton());
    }
    toolbar.appendChild(fullscreen);
    toolbar.appendChild(theme);

    const wrapper = editor.cm.getWrapperElement();
    wrapper.parentNode.insertBefore(toolbar, wrapper);
    editor.toolbar = toolbar;
  }

  // CodeMirror created inside a hidden tab/fieldset must be refreshed once it becomes visible
  // (its size changes from 0 when the tab or the Mail (2) fieldset is shown).
  function refreshWhenVisible(cm) {
    if (typeof ResizeObserver === 'undefined') {
      return;
    }
    let wasHidden = cm.getWrapperElement().offsetHeight === 0;
    new ResizeObserver(function (entries) {
      const hidden = entries[0].contentRect.height === 0;
      if (wasHidden && !hidden) {
        cm.refresh();
      }
      wasHidden = hidden;
    }).observe(cm.getWrapperElement());
  }

  // Keeps the height chosen by dragging the corner. Saved in this browser: it depends on the screen.
  function rememberHeight(editor) {
    const cm = editor.cm;
    const wrapper = cm.getWrapperElement();
    const key = 'cf7c-height-' + editor.textarea.id;
    let height = '';

    try {
      const saved = parseInt(window.localStorage.getItem(key), 10);
      if (saved >= 100 && saved <= 5000) {
        height = saved + 'px';
        wrapper.style.height = height;
      }
    } catch (e) {
      return; // The storage is switched off.
    }

    if (typeof ResizeObserver === 'undefined') {
      return;
    }
    new ResizeObserver(function () {
      // The inline height in pixels is set only by dragging (fullscreen sets "auto").
      const current = wrapper.style.height;
      if (current === height || !/px$/.test(current) || isFullscreen(cm)) {
        return;
      }
      height = current;
      cm.refresh();
      try {
        window.localStorage.setItem(key, String(Math.round(parseFloat(current))));
      } catch (e) {
        // Not saved: the height works until the page is reloaded.
      }
    }).observe(wrapper);
  }

  // Name of the editor for screen readers: CodeMirror hides the labelled textarea.
  function setLabel(cm, label) {
    const input = cm.getInputField();
    input.setAttribute('role', 'textbox');
    input.setAttribute('aria-multiline', 'true');
    input.setAttribute('aria-label', label);
  }

  // Moves the focus to the next / previous focusable element outside the editor.
  function focusOutside(cm, forward) {
    const wrapper = cm.getWrapperElement();
    const side = forward ? Node.DOCUMENT_POSITION_FOLLOWING : Node.DOCUMENT_POSITION_PRECEDING;
    const items = Array.from(
      document.querySelectorAll('a[href], button, input, select, textarea, [tabindex], [contenteditable="true"]')
    ).filter(function (el) {
      return !el.disabled && el.tabIndex >= 0 && el.getClientRects().length > 0 &&
        !wrapper.contains(el) && (wrapper.compareDocumentPosition(el) & side);
    });
    const target = forward ? items[0] : items[items.length - 1];
    if (target) {
      target.focus();
    }
  }

  function createEditor(textarea, kind, label, options) {
    if (!textarea || !canEdit) {
      return null;
    }

    const base = kind === 'css' ? cfg.editor.css : cfg.editor.html;
    if (!base) {
      return null;
    }

    const settings = $.extend(true, {}, base);

    // Tab indents the code; Esc, then Tab (Shift+Tab) leaves the editor.
    settings.onTabNext = function (cm) {
      focusOutside(cm, true);
    };
    settings.onTabPrevious = function (cm) {
      focusOutside(cm, false);
    };

    const extraKeys = {
      'Ctrl-Space': 'autocomplete',
      'Ctrl-/': 'toggleComment',
      'Cmd-/': 'toggleComment',
      'Alt-F': 'findPersistent',
      'Ctrl-F': 'findPersistent',
      'Cmd-F': 'findPersistent',
      'Ctrl-D': 'duplicateLine',
      'Cmd-D': 'duplicateLine',
      F11: function () {
        setFullscreen(editor, !isFullscreen(editor.cm));
      },
      Esc: function (cm) {
        if (isFullscreen(cm)) {
          setFullscreen(editor, false);
          return undefined;
        }
        return CM.Pass;
      },
    };

    settings.codemirror = $.extend({}, settings.codemirror, {
      indentUnit: 4,
      indentWithTabs: true,
      inputStyle: 'contenteditable',
      lineNumbers: true,
      lineWrapping: true,
      matchBrackets: true,
      styleActiveLine: true,
      continueComments: true,
      direction: 'ltr',
      autoCloseBrackets: true,
      tabSize: 2,
      extraKeys: extraKeys,
      theme: dark ? 'material' : 'default',
    }, options || {});

    if (kind !== 'css') {
      settings.codemirror.autoCloseTags = true;
      settings.codemirror.matchTags = { bothTags: true };
      settings.codemirror.hintOptions = { hint: makeHint(kind), completeSingle: false };
    }

    // wp.codeEditor reads the lint rules from the base mode, the CF7 mode is set afterwards.
    const instance = window.wp.codeEditor.initialize(textarea, settings);
    const editor = { cm: instance.codemirror, textarea: textarea, kind: kind };
    const cm = editor.cm;

    let dirty = false;
    editor.notifyChange = function () {
      dirty = false;
      textarea.dispatchEvent(new Event('change', { bubbles: true }));
    };

    // Keep the textarea in sync (CF7 checks it for unsaved changes) and fire 'change'
    // on blur like a native field: CF7 runs its configuration validator on it.
    cm.on('change', function () {
      textarea.value = cm.getValue();
      dirty = true;
    });
    cm.on('blur', function () {
      if (dirty) {
        editor.notifyChange();
      }
    });

    if (kind !== 'css') {
      // Typing "[" opens the form-tag / mail-tag list. 'change' is used instead of
      // 'inputRead' because autoCloseBrackets inserts "[]" without an inputRead event.
      cm.on('change', function (_cm, change) {
        const text = change.text.join('\n');
        const typed = change.origin === '+input' || change.origin === undefined;
        if (typed && (text === '[' || text === '[]') && !cm.state.completionActive) {
          setTimeout(function () {
            cm.showHint({ completeSingle: false });
          }, 0);
        }
      });
    }

    setLabel(cm, label);
    rememberHeight(editor);
    refreshWhenVisible(cm);
    editors.push(editor);

    return editor;
  }

  /* ---------------------------------------------------------------------------
   * Form template editor + tag generator integration
   * ------------------------------------------------------------------------- */

  function initFormEditor() {
    const textarea = document.getElementById('wpcf7-form');
    formEditor = createEditor(textarea, 'form', i18n.formLabel);
    if (!formEditor) {
      return;
    }

    formEditor.cm.setOption('mode', 'cf7-form');
    formEditor.cm.getWrapperElement().classList.add('cf7c-form-editor');
    addToolbar(formEditor, i18n.hint);

    const insertTag = function (tag) {
      const cm = formEditor.cm;
      const index = cm.indexFromPos(cm.getCursor('to'));
      // Same as CF7: a tag inserted at the very beginning is followed by an empty line.
      const text = index === 0 ? tag + '\n\n' : tag;
      cm.replaceRange(text, cm.posFromIndex(index));
      cm.focus();
      cm.setCursor(cm.posFromIndex(index + text.length));

      textarea.value = cm.getValue();
      formEditor.notifyChange();
    };

    // Insert tags from the tag generator into CodeMirror (capture phase: before CF7's own handler).
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('[data-taggen="insert-tag"], .insert-tag');
      const dialog = btn ? btn.closest('dialog.tag-generator-dialog') : null;
      if (!dialog) {
        return;
      }

      const tagInput = dialog.querySelector('[data-tag-part="tag"], .tag');
      const tagValue = tagInput ? tagInput.value : '';
      if (!tagValue) {
        return;
      }

      e.preventDefault();
      e.stopPropagation();

      insertTag(tagValue);

      // Close without a value, so CF7 doesn't insert the tag into the textarea again.
      dialog.close('');
    }, true);

    // If CF7 changed the textarea itself, bring the change into CodeMirror.
    document.addEventListener('close', function (e) {
      if (!e.target.matches || !e.target.matches('dialog.tag-generator-dialog')) {
        return;
      }
      if (textarea.value !== formEditor.cm.getValue()) {
        formEditor.cm.setValue(textarea.value);
      }
    }, true);

    // Contact Form 7 < 5.x API.
    const overrideTaggenInsert = function () {
      if (typeof wpcf7 === 'undefined' || !wpcf7.taggen || wpcf7.taggen.cf7Coder) {
        return;
      }
      const originalInsert = wpcf7.taggen.insert;
      wpcf7.taggen.insert = function (tag) {
        insertTag(tag);
        return undefined;
      };
      wpcf7.taggen.cf7Coder = originalInsert;
    };
    overrideTaggenInsert();
    $(document).on('wpcf7Ready', overrideTaggenInsert);
  }

  /* ---------------------------------------------------------------------------
   * Mail bodies and custom CSS
   * ------------------------------------------------------------------------- */

  function initMailEditor(prefix, label) {
    const textarea = document.getElementById(prefix + '-body');
    const useHtml = document.getElementById(prefix + '-use-html');
    const editor = createEditor(textarea, 'mail', label, { lint: false, gutters: ['CodeMirror-linenumbers'] });
    if (!editor) {
      return;
    }

    const updateMode = function () {
      editor.cm.setOption('mode', useHtml && useHtml.checked ? 'cf7-mail-html' : 'cf7-mail-text');
    };
    updateMode();
    if (useHtml) {
      useHtml.addEventListener('change', updateMode);
    }

    editor.cm.getWrapperElement().classList.add('cf7c-mail-editor');
    addToolbar(editor, i18n.mailHint);
  }

  function initCssEditor() {
    const editor = createEditor(document.getElementById('wpcf7-custom-css'), 'css', i18n.cssLabel);
    if (editor) {
      editor.cm.getWrapperElement().classList.add('cf7c-css-editor');
      addToolbar(editor, i18n.cssHint);
    }
  }

  /* ---------------------------------------------------------------------------
   * Dialogs: preview of the form, changes of a version
   * ------------------------------------------------------------------------- */

  function openDialog(title, className) {
    const dialog = document.createElement('dialog');
    dialog.className = 'cf7c-dialog ' + className;
    dialog.setAttribute('aria-labelledby', 'cf7c-dialog-title');
    dialog.innerHTML = '<div class="cf7c-dialog-header"><h2 id="cf7c-dialog-title"></h2>' +
      '<div class="cf7c-dialog-actions"></div><button type="button" class="button cf7c-dialog-close"></button></div>' +
      '<div class="cf7c-dialog-body"><p class="cf7c-dialog-loading" role="status"></p></div>';
    dialog.querySelector('h2').textContent = title;
    dialog.querySelector('.cf7c-dialog-loading').textContent = i18n.loading;

    const close = dialog.querySelector('.cf7c-dialog-close');
    close.textContent = i18n.close;
    close.addEventListener('click', function () {
      dialog.close();
    });
    // A click outside the window: the dialog element itself is the target.
    dialog.addEventListener('click', function (e) {
      if (e.target === dialog) {
        dialog.close();
      }
    });
    dialog.addEventListener('close', function () {
      dialog.remove();
    });

    document.body.appendChild(dialog);
    dialog.showModal();

    return {
      actions: dialog.querySelector('.cf7c-dialog-actions'),
      body: dialog.querySelector('.cf7c-dialog-body'),
    };
  }

  function previewButton() {
    const btn = button('cf7c-preview', 'dashicons-visibility', i18n.preview, false);
    btn.removeAttribute('aria-pressed');
    btn.addEventListener('click', openPreview);
    return btn;
  }

  // Sends the unsaved form to a front-end page inside the dialog.
  function openPreview() {
    const title = ($('#title').val() || '').trim() || i18n.untitled;
    const dialog = openDialog(i18n.previewTitle.replace('%s', title), 'cf7c-dialog-preview');

    const frame = document.createElement('iframe');
    frame.name = 'cf7c-preview-frame';
    frame.title = i18n.preview;
    dialog.body.appendChild(frame);

    const sizes = [button('cf7c-size-desktop', 'dashicons-desktop', i18n.desktop, true),
      button('cf7c-size-phone', 'dashicons-smartphone', i18n.phone, false)];
    sizes.forEach(function (btn, index) {
      btn.addEventListener('click', function () {
        dialog.body.classList.toggle('is-phone', index === 1);
        sizes.forEach(function (item) {
          item.setAttribute('aria-pressed', item === btn ? 'true' : 'false');
        });
      });
      dialog.actions.appendChild(btn);
    });

    const noAutop = document.getElementById('wpcf7-remove-auto-tags');
    const data = {
      'cf7c-nonce': cfg.preview.nonce,
      'cf7c-post': cfg.preview.post,
      'cf7c-form': $('#wpcf7-form').val() || '',
      'cf7c-css': $('#wpcf7-custom-css').val() || '',
      'cf7c-no-autop': noAutop && noAutop.checked ? '1' : '',
    };
    const form = document.createElement('form');
    form.method = 'post';
    form.action = cfg.preview.url;
    form.target = frame.name;
    form.hidden = true;
    Object.keys(data).forEach(function (name) {
      const field = document.createElement('textarea');
      field.name = name;
      field.value = data[name];
      form.appendChild(field);
    });
    document.body.appendChild(form);

    // The first "load" can come from the empty page of the new iframe.
    frame.addEventListener('load', function () {
      const loading = dialog.body.querySelector('.cf7c-dialog-loading');
      let blank = false;
      try {
        blank = frame.contentWindow.location.href === 'about:blank';
      } catch (e) {
        blank = false;
      }
      if (loading && !blank) {
        loading.remove();
      }
    });
    form.submit();
    form.remove();
  }

  // Without the code editor (it is off in the user profile) the button stands above the textarea.
  function initPreviewOnly() {
    const textarea = document.getElementById('wpcf7-form');
    if (!textarea || !cfg.preview) {
      return;
    }
    const toolbar = document.createElement('div');
    toolbar.className = 'cf7c-toolbar';
    toolbar.appendChild(previewButton());
    textarea.parentNode.insertBefore(toolbar, textarea);
  }

  function initHistory() {
    document.querySelectorAll('.cf7c-compare').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const dialog = openDialog(i18n.compareTitle.replace('%s', btn.dataset.date), 'cf7c-dialog-compare');
        const restore = btn.parentNode.querySelector('.cf7c-restore');
        if (restore) {
          const link = restore.cloneNode(true);
          link.addEventListener('click', confirmRestore);
          dialog.actions.appendChild(link);
        }

        $.post(cfg.ajaxUrl, {
          action: cfg.history.action,
          nonce: cfg.history.nonce,
          post: cfg.preview.post,
          version: btn.dataset.version,
        }).done(function (response) {
          if (response && response.success) {
            dialog.body.innerHTML = response.data;
          } else {
            dialog.body.textContent = i18n.compareError;
          }
        }).fail(function () {
          dialog.body.textContent = i18n.compareError;
        });
      });
    });

    document.querySelectorAll('.cf7c-restore').forEach(function (link) {
      link.addEventListener('click', confirmRestore);
    });
  }

  function confirmRestore(e) {
    if (!window.confirm(i18n.restoreConfirm)) {
      e.preventDefault();
    }
  }

  /* ---------------------------------------------------------------------------
   * Extras panel and settings page UI
   * ------------------------------------------------------------------------- */

  function initPanelUi() {
    // Sub-options (CF7 does the same for [data-toggle]; kept for older CF7 versions).
    document.querySelectorAll('.cf7c-card [data-toggle]').forEach(function (checkbox) {
      checkbox.addEventListener('change', function () {
        const target = document.getElementById(checkbox.dataset.toggle);
        if (target) {
          target.classList.toggle('hidden', !checkbox.checked);
        }
      });
    });

    // The schedule must end after it starts.
    const start = document.getElementById('wpcf7-schedule-start');
    const end = document.getElementById('wpcf7-schedule-end');
    if (start && end) {
      const checkSchedule = function () {
        const wrong = start.value && end.value && end.value <= start.value;
        end.setCustomValidity(wrong ? i18n.scheduleError : '');
      };
      start.addEventListener('input', checkSchedule);
      end.addEventListener('input', checkSchedule);
      checkSchedule();
    }

    // The CF7 editor form has no "novalidate": an invalid field in the hidden Extras tab
    // (or in collapsed sub-options) would block saving without any visible message.
    // Show it, so the browser can focus the field and display the error.
    document.addEventListener('invalid', function (e) {
      const panel = document.getElementById(cfg.panelId);
      if (panel && panel.contains(e.target) && panel.hidden) {
        const tab = document.getElementById(cfg.panelId + '-tab');
        if (tab) {
          tab.click();
        }
      }
      const collapsed = e.target.closest('.cf7c-suboptions.hidden');
      if (collapsed) {
        collapsed.classList.remove('hidden');
      }
    }, true);

    // "Form extras" link in the Status box opens the Extras tab.
    document.querySelectorAll('.cf7c-open-extras').forEach(function (link) {
      link.addEventListener('click', function () {
        const panelId = link.dataset.cf7cPanel || cfg.panelId;
        const tab = document.getElementById(panelId + '-tab');
        const panel = document.getElementById(panelId);
        if (tab) {
          tab.click();
        }
        if (panel) {
          panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    });
  }

  $(function () {
    initPanelUi();
    initHistory();

    if (canEdit) {
      defineModes();
      initFormEditor();
      initMailEditor('wpcf7-mail', i18n.mailLabel);
      initMailEditor('wpcf7-mail-2', i18n.mail2Label);
      initCssEditor();
    } else {
      initPreviewOnly();
    }

    initMailCheck();
  });
})(jQuery);
