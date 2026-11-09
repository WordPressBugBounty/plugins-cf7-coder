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
    const mailOverlay = {
      token: function (stream) {
        if (stream.match(/^\[[a-zA-Z_][0-9a-zA-Z:._-]*\]/)) {
          return 'cf7-mailtag';
        }
        stream.next();
        while (!stream.eol() && stream.peek() !== '[') {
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
    hint.textContent = hintText || '';

    const fullscreen = button('cf7c-fullscreen', 'dashicons-editor-expand', i18n.fullscreen, false);
    fullscreen.addEventListener('click', function () {
      setFullscreen(editor, !isFullscreen(editor.cm));
    });

    const theme = button('cf7c-theme', 'dashicons-admin-appearance', i18n.darkTheme, dark);
    theme.addEventListener('click', function () {
      setDark(!dark, true);
    });

    toolbar.appendChild(hint);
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

  function createEditor(textarea, kind, options) {
    if (!textarea || !canEdit) {
      return null;
    }

    const base = kind === 'css' ? cfg.editor.css : cfg.editor.html;
    if (!base) {
      return null;
    }

    const settings = $.extend(true, {}, base);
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

    refreshWhenVisible(cm);
    editors.push(editor);

    return editor;
  }

  /* ---------------------------------------------------------------------------
   * Form template editor + tag generator integration
   * ------------------------------------------------------------------------- */

  function initFormEditor() {
    const textarea = document.getElementById('wpcf7-form');
    formEditor = createEditor(textarea, 'form');
    if (!formEditor) {
      return;
    }

    formEditor.cm.setOption('mode', 'cf7-form');
    formEditor.cm.getWrapperElement().classList.add('cf7c-form-editor');
    addToolbar(formEditor, i18n.hint);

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

      const cm = formEditor.cm;
      const cursor = cm.getCursor();
      cm.replaceRange(tagValue, cursor);
      cm.focus();
      cm.setCursor({ line: cursor.line, ch: cursor.ch + tagValue.length });

      textarea.value = cm.getValue();
      formEditor.notifyChange();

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
        const cm = formEditor.cm;
        const cursor = cm.getCursor();
        cm.replaceRange(tag, cursor);
        cm.focus();
        textarea.value = cm.getValue();
        formEditor.notifyChange();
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

  function initMailEditor(prefix) {
    const textarea = document.getElementById(prefix + '-body');
    const useHtml = document.getElementById(prefix + '-use-html');
    const editor = createEditor(textarea, 'mail', { lint: false, gutters: ['CodeMirror-linenumbers'] });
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
    const editor = createEditor(document.getElementById('wpcf7-custom-css'), 'css');
    if (editor) {
      editor.cm.getWrapperElement().classList.add('cf7c-css-editor');
      addToolbar(editor, '');
    }
  }

  /* ---------------------------------------------------------------------------
   * Extras panel UI
   * ------------------------------------------------------------------------- */

  function initPanelUi() {
    // Sub-options (CF7 does the same for [data-toggle]; kept for older CF7 versions).
    document.querySelectorAll('.cf7c-panel [data-toggle]').forEach(function (checkbox) {
      checkbox.addEventListener('change', function () {
        const target = document.getElementById(checkbox.dataset.toggle);
        if (target) {
          target.classList.toggle('hidden', !checkbox.checked);
        }
      });
    });

    // The CF7 editor form has no "novalidate": an invalid field in the hidden Extras tab
    // (or in collapsed sub-options) would block saving without any visible message.
    // Show it, so the browser can focus the field and display the error.
    document.addEventListener('invalid', function (e) {
      const panel = document.getElementById(cfg.panelId);
      if (!panel || !panel.contains(e.target)) {
        return;
      }
      if (panel.hidden) {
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

    if (!canEdit) {
      return;
    }

    defineModes();
    initFormEditor();
    initMailEditor('wpcf7-mail');
    initMailEditor('wpcf7-mail-2');
    initCssEditor();
  });
})(jQuery);
