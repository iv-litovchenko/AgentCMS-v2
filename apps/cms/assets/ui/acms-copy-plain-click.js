import { acmsCopyTextToClipboard, acmsFlashCopyButton } from '../lib/acms-clipboard-copy.js';

var SELECTOR = '[data-acms-copy-click]';

function resolveCopyText(el) {
  var text = el.getAttribute('data-acms-copy-plain') || '';
  if (text !== '') {
    return text;
  }
  var sel = el.getAttribute('data-acms-copy-source');
  if (sel) {
    var scope = el.closest('details');
    var sourceEl = scope ? scope.querySelector(sel) : null;
    if (sourceEl) {
      text = sourceEl.value || sourceEl.textContent || '';
    }
  }
  return text;
}

function flashCopyResult(el, message) {
  var labelEl = el.querySelector('[data-acms-copy-label]');
  if (labelEl) {
    var prevLabel = labelEl.textContent;
    labelEl.textContent = message;
    window.setTimeout(function () {
      labelEl.textContent = prevLabel;
    }, 1400);
    return;
  }
  var stored = el.getAttribute('data-acms-copy-flash-title');
  var defaultTitle = stored;
  if (defaultTitle === null || defaultTitle === '') {
    defaultTitle = el.getAttribute('title') || '';
    el.setAttribute('data-acms-copy-flash-title', defaultTitle);
  }
  acmsFlashCopyButton(el, defaultTitle, message);
}

function runCopy(el) {
  var text = resolveCopyText(el);
  if (text === '') {
    flashCopyResult(el, 'Пусто');
    return;
  }
  acmsCopyTextToClipboard(text)
    .then(function () {
      flashCopyResult(el, 'Скопировано');
    })
    .catch(function () {
      flashCopyResult(el, 'Не удалось');
    });
}

function onActivate(el, event) {
  event.preventDefault();
  event.stopPropagation();
  runCopy(el);
}

document.addEventListener('click', function (event) {
  var el = event.target.closest(SELECTOR);
  if (!el) {
    return;
  }
  onActivate(el, event);
});

document.addEventListener('keydown', function (event) {
  if (event.key !== 'Enter' && event.key !== ' ') {
    return;
  }
  var el = event.target.closest(SELECTOR);
  if (!el || event.target !== el) {
    return;
  }
  onActivate(el, event);
});