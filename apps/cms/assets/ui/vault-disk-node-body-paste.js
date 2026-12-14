var PASTE_ROOT_SELECTOR = '[data-acms-disk-node-body-paste]';
var UPLOAD_FIELD = 'disk_node_body_paste_upload';
var HINT_SELECTOR = '[data-acms-body-paste-hint]';
var FOOT_SELECTOR = '[data-acms-body-paste-foot]';

var DEFAULT_HINT_HTML =
  'Ctrl+V — файл в <span class="font-mono">pasted/</span>, ссылка Markdown (GitHub). До 5 МБ изображение, 20 МБ файл.';

function collectClipboardFile(clipboardData) {
  if (!clipboardData) {
    return null;
  }
  var files = clipboardData.files;
  if (files && files.length > 0) {
    var f0 = files[0];
    if (f0) {
      return f0;
    }
  }
  var items = clipboardData.items;
  if (!items || items.length === 0) {
    return null;
  }
  var i;
  for (i = 0; i < items.length; i = i + 1) {
    var item = items[i];
    if (!item) {
      continue;
    }
    if (item.kind !== 'file') {
      continue;
    }
    var blob = item.getAsFile();
    if (blob) {
      return blob;
    }
  }
  return null;
}

function setFootState(root, state) {
  var foot = root.querySelector(FOOT_SELECTOR);
  if (!foot) {
    return;
  }
  foot.classList.remove('acms-disk-node-body-paste-foot--error', 'acms-disk-node-body-paste-foot--ok');
  if (state === 'error') {
    foot.classList.add('acms-disk-node-body-paste-foot--error');
  }
  if (state === 'ok') {
    foot.classList.add('acms-disk-node-body-paste-foot--ok');
  }
}

function setHint(root, message, state) {
  var hint = root.querySelector(HINT_SELECTOR);
  if (!hint) {
    return;
  }
  setFootState(root, state || '');
  if (message === '') {
    hint.innerHTML = DEFAULT_HINT_HTML;
    return;
  }
  hint.textContent = message;
}

function flashHint(root, message, state) {
  setHint(root, message, state);
  window.setTimeout(function () {
    setHint(root, '', '');
  }, 4200);
}

function insertMarkdownAtCursor(textarea, markdown) {
  var start = textarea.selectionStart;
  var end = textarea.selectionEnd;
  if (start === undefined || end === undefined) {
    start = textarea.value.length;
    end = start;
  }
  var value = textarea.value;
  var before = value.substring(0, start);
  var after = value.substring(end);
  var prefix = '';
  if (before.length > 0 && before.charAt(before.length - 1) !== '\n') {
    prefix = '\n';
  }
  var snippet = prefix + markdown;
  if (after.length > 0 && after.charAt(0) !== '\n') {
    snippet = snippet + '\n';
  }
  textarea.value = before + snippet + after;
  var caret = before.length + snippet.length;
  textarea.focus();
  textarea.setSelectionRange(caret, caret);
  textarea.dispatchEvent(new Event('input', { bubbles: true }));
}

function uploadPastedFile(root, file) {
  var uploadUrl = root.getAttribute('data-upload-url');
  var vaultSlug = root.getAttribute('data-vault-slug');
  var diskPath = root.getAttribute('data-disk-node-path');
  var token = root.getAttribute('data-csrf-token');
  var textarea = findPasteTextarea(root);
  if (!uploadUrl || !vaultSlug || !textarea) {
    return Promise.reject(new Error('Нет параметров вставки.'));
  }

  var formData = new FormData();
  formData.append('vault_slug', vaultSlug);
  formData.append('disk_node_path', diskPath || '');
  formData.append('_token', token || '');
  formData.append(UPLOAD_FIELD, file, file.name || 'pasted-file');

  root.setAttribute('data-acms-body-paste-busy', '1');
  setHint(root, 'Загрузка в pasted/…', '');

  return fetch(uploadUrl, {
    method: 'POST',
    body: formData,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  })
    .then(function (res) {
      return res.json().then(function (payload) {
        if (!res.ok) {
          var err = 'Не удалось загрузить.';
          if (payload && payload.error) {
            err = payload.error;
          }
          throw new Error(err);
        }
        return payload;
      });
    })
    .then(function (payload) {
      if (!payload || !payload.markdown) {
        throw new Error('Пустой ответ сервера.');
      }
      insertMarkdownAtCursor(textarea, payload.markdown);
      flashHint(root, 'Вставлено: ' + payload.relative_path, 'ok');
    })
    .finally(function () {
      root.removeAttribute('data-acms-body-paste-busy');
    });
}

function onPaste(root, event) {
  if (root.getAttribute('data-acms-body-paste-busy') === '1') {
    event.preventDefault();
    return;
  }
  var file = collectClipboardFile(event.clipboardData);
  if (!file) {
    return;
  }
  event.preventDefault();
  uploadPastedFile(root, file).catch(function (err) {
    var text = 'Ошибка вставки.';
    if (err && err.message) {
      text = err.message;
    }
    flashHint(root, text, 'error');
  });
}

function findPasteTextarea(root) {
  var fieldName = root.getAttribute('data-textarea-name');
  if (!fieldName || fieldName === '') {
    fieldName = 'disk_node_body';
  }
  return root.querySelector('textarea[name="' + fieldName + '"]');
}

function bindRoot(root) {
  var textarea = findPasteTextarea(root);
  if (!textarea) {
    return;
  }
  textarea.addEventListener('paste', function (event) {
    onPaste(root, event);
  });
}

function bootBodyPaste() {
  var roots = document.querySelectorAll(PASTE_ROOT_SELECTOR);
  var i;
  for (i = 0; i < roots.length; i = i + 1) {
    bindRoot(roots[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootBodyPaste);
} else {
  bootBodyPaste();
}