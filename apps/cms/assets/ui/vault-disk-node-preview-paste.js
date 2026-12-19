var PASTE_ROOT_SELECTOR = '[data-acms-disk-node-preview-paste]';
var PASTE_ACTION_SELECTOR = '[data-acms-preview-paste-action]';
var COPY_ACTION_SELECTOR = '[data-acms-preview-copy-action]';
var UPLOAD_FIELD = 'disk_node_preview_upload';
var ARMED_ATTR = 'data-acms-preview-paste-armed';
var MAIN_COLUMN_CLASS = 'acms-vault-main-column';
var MAIN_COLUMN_ELEVATED_CLASS = 'acms-vault-main-column--elevated';

function setMainColumnElevated(zone, elevated) {
  if (!zone || !zone.closest) {
    return;
  }
  var main = zone.closest('.' + MAIN_COLUMN_CLASS);
  if (!main) {
    return;
  }
  if (elevated) {
    main.classList.add(MAIN_COLUMN_ELEVATED_CLASS);
  } else {
    main.classList.remove(MAIN_COLUMN_ELEVATED_CLASS);
  }
}

function collectClipboardImageFile(clipboardData) {
  if (!clipboardData) {
    return null;
  }
  var files = clipboardData.files;
  if (files && files.length > 0) {
    var f0 = files[0];
    if (f0 && f0.type && f0.type.indexOf('image/') === 0) {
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
    if (!blob) {
      continue;
    }
    if (blob.type && blob.type.indexOf('image/') === 0) {
      return blob;
    }
  }
  return null;
}

function clipboardReadImageFile() {
  if (!navigator.clipboard || !navigator.clipboard.read) {
    return Promise.resolve(null);
  }
  return navigator.clipboard.read().then(function (items) {
    if (!items || items.length === 0) {
      return null;
    }
    var i;
    for (i = 0; i < items.length; i = i + 1) {
      var item = items[i];
      if (!item || !item.types) {
        continue;
      }
      var t;
      for (t = 0; t < item.types.length; t = t + 1) {
        var mime = item.types[t];
        if (mime.indexOf('image/') !== 0) {
          continue;
        }
        return item.getType(mime).then(function (blob) {
          if (!blob) {
            return null;
          }
          return new File([blob], 'clipboard-image.png', { type: blob.type || 'image/png' });
        });
      }
    }
    return null;
  }).catch(function () {
    return null;
  });
}

function setHint(zone, message) {
  var hint = zone.querySelector('[data-acms-preview-paste-hint]');
  if (!hint) {
    return;
  }
  if (message === '') {
    hint.textContent = '';
    hint.classList.add('hidden');
    hint.classList.remove('block');
    return;
  }
  hint.textContent = message;
  hint.classList.remove('hidden');
  hint.classList.add('block');
}

function flashHint(zone, message) {
  setHint(zone, message);
  window.setTimeout(function () {
    setHint(zone, '');
  }, 2600);
}

function disarmZone(zone) {
  zone.removeAttribute(ARMED_ATTR);
}

function armZone(zone, actionBtn) {
  zone.setAttribute(ARMED_ATTR, '1');
  if (actionBtn && actionBtn.focus) {
    actionBtn.focus();
  }
  flashHint(zone, 'Ctrl+V — вставить');
}

function setZoneBusy(zone, busy) {
  var slot = zone.querySelector('[data-acms-preview-avatar-slot]');
  if (busy) {
    zone.setAttribute('data-acms-preview-paste-busy', '1');
    if (slot) {
      slot.style.opacity = '0.55';
    }
  } else {
    zone.removeAttribute('data-acms-preview-paste-busy');
    if (slot) {
      slot.style.opacity = '';
    }
  }
}

function applyPreviewImage(zone, previewSrc) {
  var slot = zone.querySelector('[data-acms-preview-avatar-slot]');
  var sizeClass = zone.getAttribute('data-avatar-size') || 'h-9 w-9';
  if (!slot) {
    return;
  }
  var existing = slot.querySelector('img');
  if (existing) {
    existing.src = previewSrc;
    return;
  }
  slot.innerHTML = '';
  var img = document.createElement('img');
  img.src = previewSrc;
  img.alt = '';
  img.className = sizeClass + ' shrink-0 rounded-md object-cover ring-1 ring-zinc-200';
  slot.appendChild(img);
}

function uploadPreviewFromFile(zone, file) {
  var uploadUrl = zone.getAttribute('data-upload-url') || '';
  var csrfToken = zone.getAttribute('data-csrf-token') || '';
  var vaultSlug = zone.getAttribute('data-vault-slug') || '';
  var diskNodePath = zone.getAttribute('data-disk-node-path') || '';
  if (uploadUrl === '' || csrfToken === '' || vaultSlug === '') {
    flashHint(zone, 'Нет настроек загрузки');
    return;
  }
  if (zone.getAttribute('data-acms-preview-paste-busy') === '1') {
    return;
  }

  var formData = new FormData();
  formData.append('_token', csrfToken);
  formData.append('vault_slug', vaultSlug);
  formData.append('disk_node_path', diskNodePath);
  formData.append(UPLOAD_FIELD, file, file.name || 'pasted-image.png');

  setZoneBusy(zone, true);
  setHint(zone, 'Загрузка…');

  fetch(uploadUrl, {
    method: 'POST',
    body: formData,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  })
    .then(function (response) {
      return response.json().then(function (payload) {
        return { ok: response.ok, status: response.status, payload: payload };
      });
    })
    .then(function (result) {
      setZoneBusy(zone, false);
      disarmZone(zone);
      if (!result.ok || !result.payload || result.payload.ok !== true) {
        var err = 'Ошибка загрузки';
        if (result.payload && result.payload.error) {
          err = result.payload.error;
        }
        flashHint(zone, err);
        return;
      }
      var src = result.payload.preview_src;
      if (!src) {
        flashHint(zone, 'Нет URL превью');
        return;
      }
      var bust = src.indexOf('?') >= 0 ? '&' : '?';
      applyPreviewImage(zone, src + bust + 't=' + String(Date.now()));
      syncCopyButtonState(zone);
      flashHint(zone, 'Готово');
    })
    .catch(function () {
      setZoneBusy(zone, false);
      flashHint(zone, 'Сеть недоступна');
    });
}

function pasteFromClipboardOnZone(zone, event) {
  var file = collectClipboardImageFile(event.clipboardData);
  if (!file) {
    flashHint(zone, 'Нет изображения');
    return;
  }
  event.preventDefault();
  uploadPreviewFromFile(zone, file);
}

function tryPasteFromAction(zone, actionBtn) {
  if (zone.getAttribute('data-acms-preview-paste-busy') === '1') {
    return;
  }
  clipboardReadImageFile().then(function (file) {
    if (file) {
      disarmZone(zone);
      uploadPreviewFromFile(zone, file);
      return;
    }
    armZone(zone, actionBtn);
  });
}

function syncCopyButtonState(zone) {
  var copyBtn = zone.querySelector(COPY_ACTION_SELECTOR);
  if (!copyBtn) {
    return;
  }
  var slot = zone.querySelector('[data-acms-preview-avatar-slot]');
  var hasImg = false;
  if (slot) {
    var img = slot.querySelector('img');
    if (img) {
      var src = img.getAttribute('src') || '';
      if (src !== '') {
        hasImg = true;
      }
    }
  }
  copyBtn.disabled = !hasImg;
}

function copyPreviewImageToClipboard(zone) {
  var slot = zone.querySelector('[data-acms-preview-avatar-slot]');
  if (!slot) {
    flashHint(zone, 'Нет превью');
    return;
  }
  var img = slot.querySelector('img');
  if (!img) {
    flashHint(zone, 'Нет превью');
    syncCopyButtonState(zone);
    return;
  }
  var src = img.getAttribute('src') || '';
  if (src === '') {
    flashHint(zone, 'Нет превью');
    return;
  }
  if (!navigator.clipboard || !navigator.clipboard.write || typeof ClipboardItem === 'undefined') {
    flashHint(zone, 'Буфер недоступен');
    return;
  }
  setHint(zone, 'Копируем…');
  fetch(src, { credentials: 'same-origin' })
    .then(function (response) {
      if (!response.ok) {
        return null;
      }
      return response.blob();
    })
    .then(function (blob) {
      if (!blob) {
        flashHint(zone, 'Не удалось прочитать');
        return null;
      }
      var type = blob.type;
      if (!type || type === '') {
        type = 'image/png';
      }
      var payload = {};
      payload[type] = blob;
      return navigator.clipboard.write([new ClipboardItem(payload)]);
    })
    .then(function (written) {
      if (written === null) {
        return;
      }
      flashHint(zone, 'Скопировано');
    })
    .catch(function () {
      flashHint(zone, 'Не удалось скопировать');
    });
}

function tryCopyFromAction(zone) {
  if (zone.getAttribute('data-acms-preview-paste-busy') === '1') {
    return;
  }
  copyPreviewImageToClipboard(zone);
}

function bindZone(zone) {
  var actionBtn = zone.querySelector(PASTE_ACTION_SELECTOR);
  var copyBtn = zone.querySelector(COPY_ACTION_SELECTOR);
  if (!actionBtn) {
    return;
  }
  syncCopyButtonState(zone);
  actionBtn.addEventListener('click', function (event) {
    event.preventDefault();
    event.stopPropagation();
    tryPasteFromAction(zone, actionBtn);
  });
  if (copyBtn) {
    copyBtn.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      if (copyBtn.disabled) {
        flashHint(zone, 'Нет превью');
        return;
      }
      tryCopyFromAction(zone);
    });
  }
  zone.addEventListener('paste', function (event) {
    if (zone.getAttribute(ARMED_ATTR) !== '1') {
      return;
    }
    pasteFromClipboardOnZone(zone, event);
  });
  zone.addEventListener('focusout', function (event) {
    var related = event.relatedTarget;
    if (related && zone.contains(related)) {
      return;
    }
    disarmZone(zone);
    setMainColumnElevated(zone, false);
  });
  zone.addEventListener('mouseenter', function () {
    setMainColumnElevated(zone, true);
  });
  zone.addEventListener('mouseleave', function (event) {
    var related = event.relatedTarget;
    if (related && zone.contains(related)) {
      return;
    }
    setMainColumnElevated(zone, false);
  });
  zone.addEventListener('focusin', function () {
    setMainColumnElevated(zone, true);
  });
}

function init() {
  var zones = document.querySelectorAll(PASTE_ROOT_SELECTOR);
  var i;
  for (i = 0; i < zones.length; i = i + 1) {
    bindZone(zones[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}