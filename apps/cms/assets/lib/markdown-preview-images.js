import { acmsCopyTextToClipboard } from './acms-clipboard-copy.js';
import { buildVaultFileViewUrlFromSlug } from './markdown-vault-media.js';

var IMG_CLASS = 'acms-md-preview-img';
var MAX_COPY_BYTES = 20971520;
var IMG_STATE_ATTR = 'data-acms-md-img-state';
var STATE_HALF = 'half';
var STATE_EXPANDED = 'expanded';
var HOST_BOUND_ATTR = 'data-acms-md-img-clicks';

function isPreviewImage(target) {
  if (!target || target.tagName !== 'IMG') {
    return false;
  }
  if (!target.classList || !target.classList.contains(IMG_CLASS)) {
    return false;
  }
  return true;
}

function figureImage(figure) {
  if (!figure) {
    return null;
  }
  return figure.querySelector('img.' + IMG_CLASS);
}

function basenameFromImageSrc(src) {
  var path = src || '';
  if (path === '') {
    return '';
  }
  var q = path.indexOf('?');
  if (q !== -1) {
    path = path.substring(0, q);
  }
  var hash = path.indexOf('#');
  if (hash !== -1) {
    path = path.substring(0, hash);
  }
  var slash = path.lastIndexOf('/');
  if (slash !== -1 && slash < path.length - 1) {
    path = path.substring(slash + 1);
  }
  try {
    path = decodeURIComponent(path);
  } catch (error) {
    path = path;
  }

  return path.trim();
}

function resolveImageSlug(img) {
  if (!img) {
    return '';
  }

  return basenameFromImageSrc(img.getAttribute('src') || '');
}

function resolveImageCopyName(img) {
  if (!img) {
    return '';
  }
  var alt = img.getAttribute('alt') || '';
  alt = alt.trim();
  if (alt !== '') {
    return alt;
  }

  return resolveImageSlug(img);
}

function resolveFigureHeaderLabel(img) {
  if (!img) {
    return '';
  }
  var alt = img.getAttribute('alt') || '';
  alt = alt.trim();
  if (alt !== '') {
    return alt;
  }

  return '';
}

function applyFigureHeaderLabel(figure, img) {
  if (!figure || !img) {
    return;
  }
  var label = resolveFigureHeaderLabel(img);
  if (label !== '') {
    figure.setAttribute('data-acms-md-label', label);
  } else {
    figure.removeAttribute('data-acms-md-label');
  }
}

function wrapPreviewFigure(img) {
  if (img.closest('.acms-md-preview-figure')) {
    return;
  }
  var figure = document.createElement('figure');
  figure.className = 'acms-md-preview-figure';
  var parent = img.parentNode;
  if (!parent) {
    return;
  }
  if (parent.tagName === 'P' && parent.children.length === 1 && parent.textContent.trim() === '') {
    var grand = parent.parentNode;
    if (grand) {
      grand.insertBefore(figure, parent);
      figure.appendChild(img);
      parent.parentNode.removeChild(parent);
    }
  } else {
    parent.insertBefore(figure, img);
    figure.appendChild(img);
  }
}

function resolveImageFileViewUrl(img, host) {
  if (!img || !host) {
    return '';
  }
  var diskPath = img.getAttribute('data-acms-md-disk-path') || '';
  if (diskPath === '') {
    return '';
  }
  var vaultSlug = host.getAttribute('data-acms-markdown-vault-slug') || '';
  if (vaultSlug === '') {
    return '';
  }
  var routerBase = host.getAttribute('data-acms-markdown-router-base') || '';
  return buildVaultFileViewUrlFromSlug(vaultSlug, diskPath, routerBase);
}

function figureSupportsFileView(img, host) {
  return resolveImageFileViewUrl(img, host) !== '';
}

function figureActionIconKind(action) {
  if (action === 'copy-slug') {
    return 'slug';
  }
  if (action === 'copy') {
    return 'original';
  }
  if (action === 'open-original') {
    return 'open';
  }
  return '';
}

function createActionButton(label, action) {
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'acms-md-preview-figure__btn';
  btn.setAttribute('data-acms-md-action', action);
  btn.setAttribute('aria-label', label);
  var iconKind = figureActionIconKind(action);
  if (iconKind !== '') {
    btn.classList.add('acms-md-preview-figure__btn--icon');
    btn.setAttribute('title', label);
    var icon = document.createElement('span');
    icon.className = 'acms-md-preview-figure__icon acms-md-preview-figure__icon--' + iconKind;
    icon.setAttribute('aria-hidden', 'true');
    btn.appendChild(icon);
    return btn;
  }
  btn.textContent = label;
  return btn;
}

function buildFigureFooters(host) {
  var figures = host.querySelectorAll('.acms-markdown-output .acms-md-preview-figure');
  var total = figures.length;
  var i;
  for (i = 0; i < figures.length; i++) {
    var figure = figures[i];
    if (figure.querySelector('.acms-md-preview-figure__footer')) {
      continue;
    }
    var index = i + 1;
    var footer = document.createElement('figcaption');
    footer.className = 'acms-md-preview-figure__footer';

    var counter = document.createElement('span');
    counter.className = 'acms-md-preview-figure__counter';
    counter.textContent = String(index) + ' из ' + String(total);

    var actions = document.createElement('span');
    actions.className = 'acms-md-preview-figure__actions';
    actions.appendChild(createActionButton('Zoom', 'zoom'));
    actions.appendChild(createActionButton('Скопировать имя', 'copy-slug'));
    actions.appendChild(createActionButton('Скопировать оригинал', 'copy'));
    var figureImg = figureImage(figure);
    if (figureSupportsFileView(figureImg, host)) {
      actions.appendChild(createActionButton('Открыть оригинал', 'open-original'));
    }

    footer.appendChild(counter);
    footer.appendChild(actions);
    figure.appendChild(footer);
  }
}

function removeBreakSibling(node, direction) {
  if (!node || !node.parentNode) {
    return;
  }
  var sibling = null;
  if (direction === 'before') {
    sibling = node.previousSibling;
  } else {
    sibling = node.nextSibling;
  }
  while (sibling) {
    if (sibling.nodeName !== 'BR') {
      break;
    }
    var toRemove = sibling;
    if (direction === 'before') {
      sibling = sibling.previousSibling;
    } else {
      sibling = sibling.nextSibling;
    }
    toRemove.parentNode.removeChild(toRemove);
  }
}

function stripTaskListLabelBreaksNearFigures(host) {
  if (!host) {
    return;
  }
  var figures = host.querySelectorAll('.contains-task-list .task-list-item label .acms-md-preview-figure');
  var i;
  for (i = 0; i < figures.length; i++) {
    var figure = figures[i];
    removeBreakSibling(figure, 'before');
    removeBreakSibling(figure, 'after');
  }
}

function markPreviewImages(host) {
  var images = host.querySelectorAll('.acms-markdown-output img[src]');
  var i;
  for (i = 0; i < images.length; i++) {
    var img = images[i];
    wrapPreviewFigure(img);
    img.classList.add(IMG_CLASS);
    if (!img.getAttribute(IMG_STATE_ATTR)) {
      img.setAttribute(IMG_STATE_ATTR, STATE_HALF);
    }
    if (!img.getAttribute('title')) {
      img.setAttribute('title', 'Клик — увеличить в блоке; Zoom — полный экран');
    }
    var figure = img.closest('.acms-md-preview-figure');
    applyFigureHeaderLabel(figure, img);
  }
  stripTaskListLabelBreaksNearFigures(host);
  buildFigureFooters(host);
}

function setExpanded(img) {
  img.setAttribute(IMG_STATE_ATTR, STATE_EXPANDED);
  img.classList.add('is-expanded');
  var figure = img.closest('.acms-md-preview-figure');
  if (figure) {
    figure.classList.add('is-expanded');
  }
}

function openFancyboxForImage(img) {
  var src = img.getAttribute('src') || '';
  if (src === '') {
    return;
  }
  var caption = img.getAttribute('alt') || '';
  import('./../ui/fancybox.js').then(function (mod) {
    if (mod && mod.openFancyboxImage) {
      mod.openFancyboxImage(src, caption);
    }
  });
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
  return '';
}

function imageBlobToPngBlob(blob) {
  return new Promise(function (resolve, reject) {
    var objectUrl = URL.createObjectURL(blob);
    var imageEl = new Image();
    imageEl.onload = function () {
      var canvas = document.createElement('canvas');
      canvas.width = imageEl.naturalWidth;
      canvas.height = imageEl.naturalHeight;
      var ctx = canvas.getContext('2d');
      URL.revokeObjectURL(objectUrl);
      if (ctx === null) {
        reject(new Error('canvas'));
        return;
      }
      ctx.drawImage(imageEl, 0, 0);
      canvas.toBlob(function (pngBlob) {
        if (pngBlob === null) {
          reject(new Error('png'));
          return;
        }
        resolve(pngBlob);
      }, 'image/png');
    };
    imageEl.onerror = function () {
      URL.revokeObjectURL(objectUrl);
      reject(new Error('img'));
    };
    imageEl.src = objectUrl;
  });
}

function clipboardWriteBlob(blob) {
  var type = blob.type;
  if (!type || type === '') {
    type = 'image/png';
  }
  var payload = {};
  payload[type] = blob;
  return navigator.clipboard.write([new ClipboardItem(payload)]);
}

function copyImageFileToClipboard(img) {
  var src = img.getAttribute('src') || '';
  if (src === '') {
    return Promise.resolve(false);
  }
  if (!navigator.clipboard || !navigator.clipboard.write || typeof ClipboardItem === 'undefined') {
    return Promise.resolve(false);
  }
  var fileName = resolveImageSlug(img);
  return fetch(src, { credentials: 'same-origin' })
    .then(function (response) {
      if (!response.ok) {
        return null;
      }
      return response.blob();
    })
    .then(function (blob) {
      if (!blob) {
        return false;
      }
      if (blob.size > MAX_COPY_BYTES) {
        return false;
      }
      var mime = blob.type;
      if (!mime || mime === '' || mime === 'application/octet-stream') {
        var guessed = guessMimeFromFilename(fileName);
        if (guessed !== '') {
          mime = guessed;
        }
      }
      if (mime === '') {
        mime = 'image/png';
      }
      var normalized = blob;
      if (blob.type !== mime) {
        normalized = new Blob([blob], { type: mime });
      }
      return clipboardWriteBlob(normalized)
        .then(function () {
          return true;
        })
        .catch(function () {
          if (mime.indexOf('image/') !== 0 || mime === 'image/png') {
            return false;
          }
          return imageBlobToPngBlob(normalized).then(function (pngBlob) {
            return clipboardWriteBlob(pngBlob).then(function () {
              return true;
            });
          }).catch(function () {
            return false;
          });
        });
    })
    .catch(function () {
      return false;
    });
}

function copyImageSlugToClipboard(img) {
  var name = resolveImageCopyName(img);
  if (name === '') {
    return Promise.resolve(false);
  }
  return acmsCopyTextToClipboard(name).then(function () {
    return true;
  }).catch(function () {
    return false;
  });
}

function flashCopyButton(btn, ok) {
  if (!btn) {
    return;
  }
  if (btn.classList.contains('acms-md-preview-figure__btn--icon')) {
    var stateClass = 'is-copy-fail';
    if (ok) {
      stateClass = 'is-copy-ok';
    }
    btn.classList.add(stateClass);
    window.setTimeout(function () {
      btn.classList.remove(stateClass);
    }, 1400);
    return;
  }
  var prev = btn.textContent;
  if (ok) {
    btn.textContent = 'Скопировано';
  } else {
    btn.textContent = 'Не удалось';
  }
  window.setTimeout(function () {
    btn.textContent = prev;
  }, 1400);
}

function onHostClick(event) {
  var host = event.currentTarget;
  var actionBtn = null;
  if (event.target && event.target.closest) {
    actionBtn = event.target.closest('[data-acms-md-action]');
  }
  if (actionBtn && actionBtn.getAttribute && actionBtn.getAttribute('data-acms-md-action')) {
    event.preventDefault();
    event.stopPropagation();
    var figure = actionBtn.closest('.acms-md-preview-figure');
    var img = figureImage(figure);
    if (!img) {
      return;
    }
    var action = actionBtn.getAttribute('data-acms-md-action');
    if (action === 'zoom') {
      openFancyboxForImage(img);
      return;
    }
    if (action === 'copy-slug') {
      copyImageSlugToClipboard(img).then(function (ok) {
        flashCopyButton(actionBtn, ok);
      });
      return;
    }
    if (action === 'copy') {
      copyImageFileToClipboard(img).then(function (ok) {
        flashCopyButton(actionBtn, ok);
      });
      return;
    }
    if (action === 'open-original') {
      var viewUrl = resolveImageFileViewUrl(img, host);
      if (viewUrl !== '') {
        window.location.assign(viewUrl);
      }
    }
    return;
  }

  var target = event.target;
  if (!isPreviewImage(target)) {
    return;
  }
  var state = target.getAttribute(IMG_STATE_ATTR);
  if (state === STATE_HALF || state === '' || state === null) {
    event.preventDefault();
    setExpanded(target);
    return;
  }
  if (state === STATE_EXPANDED) {
    event.preventDefault();
    openFancyboxForImage(target);
  }
}

function bindHostImageClicks(host) {
  if (!host || host.getAttribute(HOST_BOUND_ATTR) === '1') {
    return;
  }
  host.addEventListener('click', onHostClick);
  host.setAttribute(HOST_BOUND_ATTR, '1');
}

export function initMarkdownPreviewImages(host) {
  if (!host) {
    return;
  }
  markPreviewImages(host);
  bindHostImageClicks(host);
}