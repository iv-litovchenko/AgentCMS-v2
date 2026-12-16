var PANEL_SELECTOR = '[data-disk-listing-panel]';
var ENVELOPE_ATTACHMENTS_LISTING_SELECTOR = '[data-disk-envelope-attachments-listing]';
var COPY_SELECTOR = '[data-acms-listing-copy]';
var DOWNLOAD_SELECTOR = '[data-acms-listing-download]';
var SHORTLINK_SELECTOR = '[data-acms-listing-shortlink]';
var SIDECAR_OPEN_SELECTOR = '[data-acms-listing-open-record-sidecar]';
var STATUS_TRIGGER_SELECTOR = '[data-disk-listing-status-trigger]';
var SIDECAR_DIALOG_ID = 'disk-listing-dialog-record-sidecar';
var STATUS_POPOVER_ID = 'disk-listing-status-popover';
var STATUS_HOVER_SHOW_MS = 220;
var STATUS_HOVER_HIDE_MS = 280;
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

var statusPopoverEl = null;
var statusPopoverActiveTrigger = null;
var statusPopoverActivePanel = null;
var statusPopoverShowTimer = 0;
var statusPopoverHideTimer = 0;
var statusPopoverChoices = [];
var statusPopoverBound = false;

function clearStatusPopoverTimers() {
  if (statusPopoverShowTimer !== 0) {
    window.clearTimeout(statusPopoverShowTimer);
    statusPopoverShowTimer = 0;
  }
  if (statusPopoverHideTimer !== 0) {
    window.clearTimeout(statusPopoverHideTimer);
    statusPopoverHideTimer = 0;
  }
}

function resolveStatusPanelFromTrigger(trigger) {
  if (!trigger || !trigger.closest) {
    return null;
  }
  var panel = trigger.closest(PANEL_SELECTOR);
  if (panel !== null) {
    return panel;
  }
  return trigger.closest(ENVELOPE_ATTACHMENTS_LISTING_SELECTOR);
}

function parseStatusChoicesFromPanel(panel) {
  var raw = panel.getAttribute('data-disk-listing-status-choices');
  if (typeof raw !== 'string' || raw === '') {
    return [];
  }
  try {
    var parsed = JSON.parse(raw);
    if (parsed && parsed.length !== undefined) {
      return parsed;
    }
  } catch (parseErr) {
    return [];
  }
  return [];
}

function ensureStatusPopoverElement() {
  if (statusPopoverEl !== null) {
    return statusPopoverEl;
  }
  var existing = document.getElementById(STATUS_POPOVER_ID);
  if (existing !== null) {
    statusPopoverEl = existing;
    return statusPopoverEl;
  }
  statusPopoverEl = document.createElement('div');
  statusPopoverEl.id = STATUS_POPOVER_ID;
  statusPopoverEl.setAttribute('role', 'listbox');
  statusPopoverEl.className = 'fixed z-[120] hidden min-w-[10rem] rounded-md border border-zinc-200 bg-white py-1 shadow-lg';
  document.body.appendChild(statusPopoverEl);
  statusPopoverEl.addEventListener('mouseenter', function () {
    clearStatusPopoverTimers();
  });
  statusPopoverEl.addEventListener('mouseleave', function () {
    scheduleStatusPopoverHide();
  });
  return statusPopoverEl;
}

function hideStatusPopover() {
  clearStatusPopoverTimers();
  if (statusPopoverEl !== null) {
    statusPopoverEl.classList.add('hidden');
    statusPopoverEl.innerHTML = '';
  }
  statusPopoverActiveTrigger = null;
  statusPopoverActivePanel = null;
}

function scheduleStatusPopoverHide() {
  clearStatusPopoverTimers();
  statusPopoverHideTimer = window.setTimeout(function () {
    statusPopoverHideTimer = 0;
    hideStatusPopover();
  }, STATUS_HOVER_HIDE_MS);
}

function positionStatusPopoverNearTrigger(trigger) {
  var pop = ensureStatusPopoverElement();
  var rect = trigger.getBoundingClientRect();
  var top = rect.bottom + 4;
  var left = rect.left;
  if (left + 160 > window.innerWidth - 8) {
    left = window.innerWidth - 168;
  }
  if (left < 8) {
    left = 8;
  }
  if (top + 120 > window.innerHeight - 8) {
    top = rect.top - 4 - pop.offsetHeight;
  }
  pop.style.top = String(top) + 'px';
  pop.style.left = String(left) + 'px';
}

function applyStatusToListingRow(trigger, payload) {
  var emoji = payload.emoji;
  if (typeof emoji !== 'string' || emoji === '') {
    emoji = '⚪';
  }
  var label = payload.label;
  if (typeof label !== 'string' || label === '') {
    label = emoji;
  }
  var status = payload.status;
  if (typeof status !== 'string') {
    status = '';
  }
  var sortStatus = payload.sort_status;
  if (typeof sortStatus !== 'string' || sortStatus === '') {
    if (status === '') {
      sortStatus = 'none';
    } else {
      sortStatus = status;
    }
  }
  trigger.textContent = emoji;
  trigger.setAttribute('title', label);
  trigger.setAttribute('aria-label', label);
  trigger.setAttribute('data-current-status', status);
  var node = trigger.closest('[data-disk-listing-node]');
  if (node !== null) {
    node.setAttribute('data-sort-status', sortStatus);
  }
}

function postListingStatusChange(trigger, panel, statusKey) {
  var patchUrl = panel.getAttribute('data-disk-listing-status-patch-url');
  if (typeof patchUrl !== 'string' || patchUrl === '') {
    return;
  }
  var vaultSlug = panel.getAttribute('data-vault-slug');
  if (typeof vaultSlug !== 'string') {
    vaultSlug = '';
  }
  var diskPath = trigger.getAttribute('data-disk-status-edit-path');
  if (typeof diskPath !== 'string') {
    diskPath = '';
  }
  var token = trigger.getAttribute('data-csrf-token');
  if (typeof token !== 'string') {
    token = '';
  }
  if (diskPath === '' || token === '') {
    return;
  }
  trigger.classList.add('opacity-60');
  var body = new URLSearchParams();
  body.set('vault_slug', vaultSlug);
  body.set('disk_node_path', diskPath);
  body.set('acms_status', statusKey);
  body.set('_token', token);
  window.fetch(patchUrl, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: body,
    credentials: 'same-origin',
  }).then(function (response) {
    return response.json().then(function (data) {
      if (!response.ok) {
        var errMsg = 'Ошибка';
        if (data && data.error) {
          errMsg = data.error;
        }
        throw new Error(errMsg);
      }
      return data;
    });
  }).then(function (data) {
    applyStatusToListingRow(trigger, data);
    hideStatusPopover();
  }).catch(function () {
    trigger.classList.add('ring-1', 'ring-rose-300');
    window.setTimeout(function () {
      trigger.classList.remove('ring-1', 'ring-rose-300');
    }, 1200);
  }).then(function () {
    trigger.classList.remove('opacity-60');
  });
}

function renderStatusPopoverChoices(trigger, panel) {
  var pop = ensureStatusPopoverElement();
  var choices = statusPopoverChoices;
  if (choices.length === 0) {
    choices = parseStatusChoicesFromPanel(panel);
    statusPopoverChoices = choices;
  }
  pop.innerHTML = '';
  var current = trigger.getAttribute('data-current-status');
  if (typeof current !== 'string') {
    current = '';
  }
  var i = 0;
  for (i = 0; i < choices.length; i = i + 1) {
    var row = choices[i];
    if (!row || !row.key) {
      continue;
    }
  (function (choiceKey, choiceName, choiceTrigger) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.setAttribute('role', 'option');
      btn.className = 'flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs text-zinc-800 hover:bg-zinc-50';
      if (choiceKey === current) {
        btn.className = btn.className + ' bg-zinc-50 font-medium';
      }
      btn.textContent = choiceName;
      btn.addEventListener('mousedown', function (event) {
        event.preventDefault();
        event.stopPropagation();
      });
      btn.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        if (choiceKey === current) {
          hideStatusPopover();
          return;
        }
        postListingStatusChange(choiceTrigger, panel, choiceKey);
      });
      pop.appendChild(btn);
    })(row.key, row.name, trigger);
  }
}

function showStatusPopoverForTrigger(trigger) {
  var panel = resolveStatusPanelFromTrigger(trigger);
  if (panel === null) {
    return;
  }
  clearStatusPopoverTimers();
  statusPopoverActiveTrigger = trigger;
  statusPopoverActivePanel = panel;
  statusPopoverChoices = parseStatusChoicesFromPanel(panel);
  renderStatusPopoverChoices(trigger, panel);
  var pop = ensureStatusPopoverElement();
  pop.classList.remove('hidden');
  positionStatusPopoverNearTrigger(trigger);
}

function scheduleStatusPopoverShow(trigger) {
  clearStatusPopoverTimers();
  statusPopoverShowTimer = window.setTimeout(function () {
    statusPopoverShowTimer = 0;
    showStatusPopoverForTrigger(trigger);
  }, STATUS_HOVER_SHOW_MS);
}

function handleStatusTriggerMouseEnter(event) {
  var trigger = event.currentTarget;
  if (!trigger) {
    return;
  }
  if (statusPopoverActiveTrigger === trigger && statusPopoverEl !== null && !statusPopoverEl.classList.contains('hidden')) {
    clearStatusPopoverTimers();
    return;
  }
  scheduleStatusPopoverShow(trigger);
}

function handleStatusTriggerMouseLeave() {
  scheduleStatusPopoverHide();
}

function handleStatusTriggerClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var trigger = event.currentTarget;
  if (!trigger) {
    return;
  }
  clearStatusPopoverTimers();
  if (statusPopoverActiveTrigger === trigger && statusPopoverEl !== null && !statusPopoverEl.classList.contains('hidden')) {
    hideStatusPopover();
    return;
  }
  showStatusPopoverForTrigger(trigger);
}

function bindStatusPopoverDocumentClose() {
  if (statusPopoverBound) {
    return;
  }
  statusPopoverBound = true;
  document.addEventListener('mousedown', function (event) {
    if (statusPopoverEl === null || statusPopoverEl.classList.contains('hidden')) {
      return;
    }
    var target = event.target;
    if (!target || !target.closest) {
      return;
    }
    if (target.closest('#' + STATUS_POPOVER_ID) !== null) {
      return;
    }
    if (target.closest(STATUS_TRIGGER_SELECTOR) !== null) {
      return;
    }
    hideStatusPopover();
  });
  window.addEventListener('scroll', function () {
    hideStatusPopover();
  }, true);
}

function bindStatusTriggersInRoot(root) {
  if (!root || !root.querySelectorAll) {
    return;
  }
  var triggers = root.querySelectorAll(STATUS_TRIGGER_SELECTOR);
  var i = 0;
  for (i = 0; i < triggers.length; i = i + 1) {
    var trigger = triggers[i];
    if (trigger.getAttribute('data-disk-listing-status-bound') === '1') {
      continue;
    }
    trigger.setAttribute('data-disk-listing-status-bound', '1');
    trigger.addEventListener('mouseenter', handleStatusTriggerMouseEnter);
    trigger.addEventListener('mouseleave', handleStatusTriggerMouseLeave);
    trigger.addEventListener('click', handleStatusTriggerClick);
    trigger.addEventListener('mousedown', function (event) {
      event.stopPropagation();
    });
  }
}

function initDiskListingStatusPicker() {
  bindStatusPopoverDocumentClose();
  bindStatusTriggersInRoot(document);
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
  initDiskListingStatusPicker();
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