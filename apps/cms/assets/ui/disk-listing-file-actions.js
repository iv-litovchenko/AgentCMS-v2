var PANEL_SELECTOR = '[data-disk-listing-panel]';
var COPY_SELECTOR = '[data-acms-listing-copy]';
var DOWNLOAD_SELECTOR = '[data-acms-listing-download]';
var SHORTLINK_SELECTOR = '[data-acms-listing-shortlink]';
var MAX_COPY_BYTES = 20971520;
var COPY_OK_CLASSES = ['bg-emerald-100', 'text-emerald-800'];
var COPY_ERR_CLASSES = ['bg-rose-100', 'text-rose-800'];
var COPY_LOADING_CLASSES = ['bg-zinc-100', 'text-zinc-500'];

function flashListingActionButton(btn, message) {
  if (!btn) {
    return;
  }
  var prevTitle = btn.getAttribute('data-acms-listing-copy-title-default');
  if (prevTitle === null) {
    prevTitle = btn.getAttribute('title');
    if (prevTitle !== null) {
      btn.setAttribute('data-acms-listing-copy-title-default', prevTitle);
    }
  }
  if (typeof message === 'string' && message !== '') {
    btn.setAttribute('title', message);
    btn.setAttribute('aria-label', message);
  }
  window.setTimeout(function () {
    var baseTitle = btn.getAttribute('data-acms-listing-copy-title-default');
    if (baseTitle !== null) {
      btn.setAttribute('title', baseTitle);
      btn.setAttribute('aria-label', baseTitle);
    }
  }, 2200);
}

function clearCopyButtonVisual(btn) {
  var c = 0;
  for (c = 0; c < COPY_OK_CLASSES.length; c = c + 1) {
    btn.classList.remove(COPY_OK_CLASSES[c]);
  }
  for (c = 0; c < COPY_ERR_CLASSES.length; c = c + 1) {
    btn.classList.remove(COPY_ERR_CLASSES[c]);
  }
  for (c = 0; c < COPY_LOADING_CLASSES.length; c = c + 1) {
    btn.classList.remove(COPY_LOADING_CLASSES[c]);
  }
}

function setCopyButtonVisual(btn, state, message) {
  clearCopyButtonVisual(btn);
  if (state === 'loading') {
    var i = 0;
    for (i = 0; i < COPY_LOADING_CLASSES.length; i = i + 1) {
      btn.classList.add(COPY_LOADING_CLASSES[i]);
    }
    flashListingActionButton(btn, message || 'Копирование…');
    return;
  }
  if (state === 'ok') {
    var o = 0;
    for (o = 0; o < COPY_OK_CLASSES.length; o = o + 1) {
      btn.classList.add(COPY_OK_CLASSES[o]);
    }
    flashListingActionButton(btn, message || 'Скопировано в буфер');
    window.setTimeout(function () {
      clearCopyButtonVisual(btn);
    }, 2200);
    return;
  }
  if (state === 'err') {
    var e = 0;
    for (e = 0; e < COPY_ERR_CLASSES.length; e = e + 1) {
      btn.classList.add(COPY_ERR_CLASSES[e]);
    }
    flashListingActionButton(btn, message || 'Не удалось скопировать');
    window.setTimeout(function () {
      clearCopyButtonVisual(btn);
    }, 2200);
  }
}

function guessMimeFromFilename(name) {
  if (typeof name !== 'string' || name === '') {
    return '';
  }
  var lower = name.toLowerCase();
  var dot = lower.lastIndexOf('.');
  if (dot < 0) {
    return '';
  }
  var ext = lower.substring(dot + 1);
  if (ext === 'png') {
    return 'image/png';
  }
  if (ext === 'jpg' || ext === 'jpeg') {
    return 'image/jpeg';
  }
  if (ext === 'gif') {
    return 'image/gif';
  }
  if (ext === 'webp') {
    return 'image/webp';
  }
  if (ext === 'svg') {
    return 'image/svg+xml';
  }
  if (ext === 'pdf') {
    return 'application/pdf';
  }
  if (ext === 'json') {
    return 'application/json';
  }
  if (ext === 'md') {
    return 'text/markdown';
  }
  if (ext === 'txt') {
    return 'text/plain';
  }
  if (ext === 'html' || ext === 'htm') {
    return 'text/html';
  }
  if (ext === 'css') {
    return 'text/css';
  }
  if (ext === 'js') {
    return 'text/javascript';
  }
  if (ext === 'xml') {
    return 'application/xml';
  }
  if (ext === 'zip') {
    return 'application/zip';
  }
  return '';
}

function resolveCopyMime(blob, fileName) {
  var mime = '';
  if (blob && blob.type) {
    mime = blob.type;
  }
  if (mime === '' || mime === 'application/octet-stream') {
    var guessed = guessMimeFromFilename(fileName);
    if (guessed !== '') {
      mime = guessed;
    }
  }
  if (mime === '') {
    mime = 'application/octet-stream';
  }
  return mime;
}

function copyOriginalFileToClipboard(blob, fileName) {
  if (!blob) {
    return Promise.reject(new Error('empty'));
  }
  if (!navigator.clipboard || !navigator.clipboard.write || typeof ClipboardItem === 'undefined') {
    return Promise.reject(new Error('clipboard'));
  }
  var name = fileName;
  if (typeof name !== 'string' || name === '') {
    name = 'file';
  }
  var mime = resolveCopyMime(blob, name);
  var file = new File([blob], name, { type: mime });
  var payload = {};
  payload[mime] = file;
  return navigator.clipboard.write([new ClipboardItem(payload)]);
}

function handleListingCopyClick(btn) {
  if (btn.disabled) {
    return;
  }
  var url = btn.getAttribute('data-acms-listing-copy-url');
  if (url === null || url === '') {
    setCopyButtonVisual(btn, 'err', 'Нет адреса файла');
    return;
  }
  var fileName = btn.getAttribute('data-acms-listing-copy-name');
  if (fileName === null) {
    fileName = '';
  }
  var sizeHint = parseInt(btn.getAttribute('data-acms-listing-copy-size'), 10);
  if (!isNaN(sizeHint) && sizeHint > MAX_COPY_BYTES) {
    setCopyButtonVisual(btn, 'err', 'Файл больше 20 МБ');
    return;
  }
  btn.disabled = true;
  setCopyButtonVisual(btn, 'loading', 'Загрузка файла…');
  fetch(url, { credentials: 'same-origin' })
    .then(function (response) {
      if (!response.ok) {
        throw new Error('http');
      }
      return response.blob();
    })
    .then(function (blob) {
      if (blob.size > MAX_COPY_BYTES) {
        throw new Error('size');
      }
      setCopyButtonVisual(btn, 'loading', 'Копирование…');
      return copyOriginalFileToClipboard(blob, fileName);
    })
    .then(function () {
      var okMsg = 'Скопировано: ' + fileName;
      if (fileName === '') {
        okMsg = 'Оригинал файла в буфере';
      }
      setCopyButtonVisual(btn, 'ok', okMsg);
    })
    .catch(function (err) {
      var msg = 'Не удалось скопировать';
      if (err && err.message === 'size') {
        msg = 'Файл больше 20 МБ';
      }
      if (err && err.message === 'clipboard') {
        msg = 'Буфер недоступен в браузере';
      }
      setCopyButtonVisual(btn, 'err', msg);
    })
    .then(function () {
      var sizeAgain = parseInt(btn.getAttribute('data-acms-listing-copy-size'), 10);
      if (!isNaN(sizeAgain) && sizeAgain > MAX_COPY_BYTES) {
        btn.disabled = true;
      } else {
        btn.disabled = false;
      }
    });
}

function handleListingShortlinkClick(btn) {
  flashListingActionButton(btn, 'Короткая ссылка — скоро');
}

function handleListingDownloadClick(btn) {
  var url = btn.getAttribute('data-acms-listing-download-url');
  if (url === null || url === '') {
    flashListingActionButton(btn, 'Нет URL');
    return;
  }
  window.location.assign(url);
}

function bindPanel(panel) {
  if (panel.getAttribute('data-disk-listing-file-actions-bound') === '1') {
    return;
  }
  panel.setAttribute('data-disk-listing-file-actions-bound', '1');
  panel.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.closest) {
      return;
    }
    var copyBtn = target.closest(COPY_SELECTOR);
    if (copyBtn !== null) {
      event.preventDefault();
      event.stopPropagation();
      handleListingCopyClick(copyBtn);
      return;
    }
    var downloadBtn = target.closest(DOWNLOAD_SELECTOR);
    if (downloadBtn !== null) {
      event.preventDefault();
      event.stopPropagation();
      handleListingDownloadClick(downloadBtn);
      return;
    }
    var shortBtn = target.closest(SHORTLINK_SELECTOR);
    if (shortBtn !== null) {
      event.preventDefault();
      event.stopPropagation();
      handleListingShortlinkClick(shortBtn);
    }
  });
}

function init() {
  var panels = document.querySelectorAll(PANEL_SELECTOR);
  var i;
  for (i = 0; i < panels.length; i = i + 1) {
    bindPanel(panels[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}