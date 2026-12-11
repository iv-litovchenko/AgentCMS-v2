var IMG_CLASS = 'acms-md-preview-img';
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

function createActionButton(label, action) {
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'acms-md-preview-figure__btn';
  btn.setAttribute('data-acms-md-action', action);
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
    actions.appendChild(createActionButton('Копировать оригинал', 'copy'));

    footer.appendChild(counter);
    footer.appendChild(actions);
    figure.appendChild(footer);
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
  }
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

function copyImageFileToClipboard(img) {
  var src = img.getAttribute('src') || '';
  if (src === '') {
    return Promise.resolve(false);
  }
  if (!navigator.clipboard || !navigator.clipboard.write || typeof ClipboardItem === 'undefined') {
    return Promise.resolve(false);
  }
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
      var type = blob.type;
      if (!type || type === '') {
        type = 'image/png';
      }
      var payload = {};
      payload[type] = blob;
      return navigator.clipboard.write([new ClipboardItem(payload)]).then(function () {
        return true;
      });
    })
    .catch(function () {
      return false;
    });
}

function flashCopyButton(btn) {
  if (!btn) {
    return;
  }
  var prev = btn.textContent;
  btn.textContent = 'Скопировано';
  window.setTimeout(function () {
    btn.textContent = prev;
  }, 1400);
}

function onHostClick(event) {
  var actionBtn = event.target;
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
    if (action === 'copy') {
      copyImageFileToClipboard(img).then(function (ok) {
        if (ok) {
          flashCopyButton(actionBtn);
        }
      });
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