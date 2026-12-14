var PANEL_SELECTOR = '[data-disk-listing-panel]';
var ENVELOPE_ATTACHMENTS_LISTING_SELECTOR = '[data-disk-envelope-attachments-listing]';
var COPY_SELECTOR = '[data-acms-listing-copy]';
var DOWNLOAD_SELECTOR = '[data-acms-listing-download]';
var SHORTLINK_SELECTOR = '[data-acms-listing-shortlink]';
var SIDECAR_OPEN_SELECTOR = '[data-acms-listing-open-record-sidecar]';
var SIDECAR_DIALOG_ID = 'disk-listing-dialog-record-sidecar';
var MAX_COPY_BYTES = 20971520;
var ACTION_OK_CLASSES = ['bg-emerald-100', 'text-emerald-800'];
var ACTION_ERR_CLASSES = ['bg-rose-100', 'text-rose-800'];
var ACTION_LOADING_CLASSES = ['bg-zinc-100', 'text-zinc-500'];
var listingClickBound = false;

function clearActionButtonVisual(btn) {
  var c = 0;
  for (c = 0; c < ACTION_OK_CLASSES.length; c = c + 1) {
    btn.classList.remove(ACTION_OK_CLASSES[c]);
  }
  for (c = 0; c < ACTION_ERR_CLASSES.length; c = c + 1) {
    btn.classList.remove(ACTION_ERR_CLASSES[c]);
  }
  for (c = 0; c < ACTION_LOADING_CLASSES.length; c = c + 1) {
    btn.classList.remove(ACTION_LOADING_CLASSES[c]);
  }
}

function setActionButtonVisual(btn, state) {
  clearActionButtonVisual(btn);
  if (state === 'loading') {
    var i = 0;
    for (i = 0; i < ACTION_LOADING_CLASSES.length; i = i + 1) {
      btn.classList.add(ACTION_LOADING_CLASSES[i]);
    }
    return;
  }
  if (state === 'ok') {
    var o = 0;
    for (o = 0; o < ACTION_OK_CLASSES.length; o = o + 1) {
      btn.classList.add(ACTION_OK_CLASSES[o]);
    }
    window.setTimeout(function () {
      clearActionButtonVisual(btn);
    }, 1400);
    return;
  }
  if (state === 'err') {
    var e = 0;
    for (e = 0; e < ACTION_ERR_CLASSES.length; e = e + 1) {
      btn.classList.add(ACTION_ERR_CLASSES[e]);
    }
    window.setTimeout(function () {
      clearActionButtonVisual(btn);
    }, 1400);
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

function fetchOriginalBlob(url) {
  return fetch(url, { credentials: 'same-origin' }).then(function (response) {
    if (!response.ok) {
      throw new Error('http');
    }
    return response.blob();
  });
}

function loadOriginalBlobForClipboard(url, fileName) {
  return fetchOriginalBlob(url).then(function (blob) {
    if (blob.size > MAX_COPY_BYTES) {
      throw new Error('size');
    }
    var mime = resolveCopyMime(blob, fileName);
    if (blob.type === mime) {
      return blob;
    }
    return new Blob([blob], { type: mime });
  });
}

function clipboardWriteWithMime(mime, blobPromise) {
  var record = {};
  record[mime] = blobPromise;
  return navigator.clipboard.write([new ClipboardItem(record)]);
}

function imageBlobToPngBlob(blob) {
  return new Promise(function (resolve, reject) {
    var objectUrl = URL.createObjectURL(blob);
    var img = new Image();
    img.onload = function () {
      var canvas = document.createElement('canvas');
      canvas.width = img.naturalWidth;
      canvas.height = img.naturalHeight;
      var ctx = canvas.getContext('2d');
      URL.revokeObjectURL(objectUrl);
      if (ctx === null) {
        reject(new Error('canvas'));
        return;
      }
      ctx.drawImage(img, 0, 0);
      canvas.toBlob(function (pngBlob) {
        if (pngBlob === null) {
          reject(new Error('png'));
          return;
        }
        resolve(pngBlob);
      }, 'image/png');
    };
    img.onerror = function () {
      URL.revokeObjectURL(objectUrl);
      reject(new Error('img'));
    };
    img.src = objectUrl;
  });
}

function copyOriginalFromUrl(url, fileName) {
  if (!navigator.clipboard || !navigator.clipboard.write || typeof ClipboardItem === 'undefined') {
    return Promise.reject(new Error('clipboard'));
  }
  var mime = guessMimeFromFilename(fileName);
  if (mime === '') {
    mime = 'application/octet-stream';
  }
  var blobPromise = loadOriginalBlobForClipboard(url, fileName);
  return clipboardWriteWithMime(mime, blobPromise).catch(function () {
    return blobPromise.then(function (blob) {
      var resolvedMime = resolveCopyMime(blob, fileName);
      if (resolvedMime.indexOf('image/') !== 0) {
        return Promise.reject(new Error('clipboard'));
      }
      if (resolvedMime === 'image/png') {
        return Promise.reject(new Error('clipboard'));
      }
      var pngPromise = imageBlobToPngBlob(blob);
      return clipboardWriteWithMime('image/png', pngPromise);
    });
  });
}

function handleListingCopyClick(btn) {
  if (btn.getAttribute('data-acms-listing-copy-blocked') === '1') {
    return;
  }
  if (btn.getAttribute('data-acms-listing-copy-busy') === '1') {
    return;
  }
  var url = btn.getAttribute('data-acms-listing-copy-url');
  if (url === null || url === '') {
    setActionButtonVisual(btn, 'err');
    return;
  }
  var fileName = btn.getAttribute('data-acms-listing-copy-name');
  if (fileName === null) {
    fileName = '';
  }
  var sizeHint = parseInt(btn.getAttribute('data-acms-listing-copy-size'), 10);
  if (!isNaN(sizeHint) && sizeHint > MAX_COPY_BYTES) {
    return;
  }
  btn.setAttribute('data-acms-listing-copy-busy', '1');
  setActionButtonVisual(btn, 'loading');
  copyOriginalFromUrl(url, fileName)
    .then(function () {
      setActionButtonVisual(btn, 'ok');
    })
    .catch(function () {
      setActionButtonVisual(btn, 'err');
    })
    .then(function () {
      btn.removeAttribute('data-acms-listing-copy-busy');
    });
}

function triggerBlobDownload(blob, fileName) {
  var name = fileName;
  if (typeof name !== 'string' || name === '') {
    name = 'download';
  }
  var objectUrl = URL.createObjectURL(blob);
  var anchor = document.createElement('a');
  anchor.href = objectUrl;
  anchor.download = name;
  anchor.rel = 'noopener';
  anchor.style.display = 'none';
  document.body.appendChild(anchor);
  anchor.click();
  document.body.removeChild(anchor);
  window.setTimeout(function () {
    URL.revokeObjectURL(objectUrl);
  }, 2000);
}

function handleListingRecordSidecarOpen(btn) {
  var dialog = document.getElementById(SIDECAR_DIALOG_ID);
  if (dialog === null || typeof dialog.showModal !== 'function') {
    return;
  }
  var form = dialog.querySelector('[data-disk-listing-record-sidecar-form]');
  if (form === null) {
    return;
  }
  var action = btn.getAttribute('data-acms-listing-sidecar-action');
  if (action === null || action === '') {
    return;
  }
  form.setAttribute('action', action);
  var tokenInput = form.querySelector('[data-disk-listing-record-sidecar-token]');
  if (tokenInput !== null) {
    var token = btn.getAttribute('data-acms-listing-sidecar-csrf');
    if (token === null) {
      token = '';
    }
    tokenInput.value = token;
  }
  var nameInput = form.querySelector('input[name="sidecar_name"]');
  if (nameInput !== null) {
    var defaultName = btn.getAttribute('data-acms-listing-sidecar-default-name');
    if (defaultName === null) {
      defaultName = '';
    }
    nameInput.value = defaultName;
  }
  dialog.showModal();
  var source = form.querySelector('.acms-slug-source');
  if (source !== null) {
    source.dispatchEvent(new Event('input', { bubbles: true }));
  }
}

function bindListingRecordSidecarDialog() {
  var dialog = document.getElementById(SIDECAR_DIALOG_ID);
  if (dialog === null) {
    return;
  }
  if (dialog.getAttribute('data-acms-listing-sidecar-bound') === '1') {
    return;
  }
  dialog.setAttribute('data-acms-listing-sidecar-bound', '1');
  var closeButtons = dialog.querySelectorAll('[data-disk-listing-record-sidecar-close]');
  var c = 0;
  for (c = 0; c < closeButtons.length; c = c + 1) {
    closeButtons[c].addEventListener('click', function () {
      var d = this.closest('dialog');
      if (d !== null && typeof d.close === 'function') {
        d.close();
      }
    });
  }
}

function handleListingDownloadClick(btn) {
  if (btn.getAttribute('data-acms-listing-download-busy') === '1') {
    return;
  }
  var url = btn.getAttribute('data-acms-listing-download-url');
  if (url === null || url === '') {
    setActionButtonVisual(btn, 'err');
    return;
  }
  var fileName = btn.getAttribute('data-acms-listing-download-name');
  if (fileName === null) {
    fileName = '';
  }
  btn.setAttribute('data-acms-listing-download-busy', '1');
  setActionButtonVisual(btn, 'loading');
  fetchOriginalBlob(url)
    .then(function (blob) {
      triggerBlobDownload(blob, fileName);
      setActionButtonVisual(btn, 'ok');
    })
    .catch(function () {
      setActionButtonVisual(btn, 'err');
    })
    .then(function () {
      btn.removeAttribute('data-acms-listing-download-busy');
    });
}

function handleListingTrailClick(event) {
  var target = event.target;
  if (!target || !target.closest) {
    return;
  }
  var trail = target.closest('.disk-listing-file-trail');
  if (trail === null) {
    return;
  }
  if (trail.closest(PANEL_SELECTOR) === null && trail.closest(ENVELOPE_ATTACHMENTS_LISTING_SELECTOR) === null) {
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
    return;
  }
  var sidecarBtn = target.closest(SIDECAR_OPEN_SELECTOR);
  if (sidecarBtn !== null) {
    event.preventDefault();
    event.stopPropagation();
    handleListingRecordSidecarOpen(sidecarBtn);
  }
}

function init() {
  bindListingRecordSidecarDialog();
  if (listingClickBound) {
    return;
  }
  listingClickBound = true;
  document.addEventListener('click', handleListingTrailClick, true);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}