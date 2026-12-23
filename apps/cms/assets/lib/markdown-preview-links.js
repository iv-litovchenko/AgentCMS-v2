import { emailFromMailtoHref, isPlausibleEmailAddress } from './acms-email-address.js';

var DOCUMENT_EXTENSIONS = {
  md: true,
  markdown: true,
};

var ENVELOPE_FILE_SEGMENTS = {
  pasted: true,
  attachments: true,
  materials: true,
  files: true,
};

var VIEW_SUFFIX = '~view';

function trimString(value) {
  if (typeof value !== 'string') {
    return '';
  }
  return value.trim();
}

function isExternalSchemeHref(href) {
  if (!href || href === '') {
    return false;
  }
  if (href.indexOf('//') === 0) {
    return true;
  }
  if (href.indexOf('http://') === 0) {
    return true;
  }
  if (href.indexOf('https://') === 0) {
    return true;
  }
  return false;
}

function isMailtoHref(href) {
  if (!href || href === '') {
    return false;
  }
  return href.indexOf('mailto:') === 0;
}

function copyTextToClipboard(text) {
  if (!text || text === '') {
    return Promise.reject(new Error('empty'));
  }
  if (navigator.clipboard && navigator.clipboard.writeText) {
    return navigator.clipboard.writeText(text);
  }
  return new Promise(function (resolve, reject) {
    var area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', 'readonly');
    area.style.position = 'fixed';
    area.style.left = '-9999px';
    document.body.appendChild(area);
    area.select();
    var ok = false;
    try {
      ok = document.execCommand('copy');
    } catch (error) {
      ok = false;
    }
    document.body.removeChild(area);
    if (ok) {
      resolve();
    } else {
      reject(new Error('copy'));
    }
  });
}

var RU_PHONE_PATTERN = /(?:\+7|8)\s*\(?\d{3}\)?[\s\-]*\d{3}[\s\-]*\d{2}[\s\-]*\d{2}/g;
var SHIELD_SECRET_PATTERN = /\uD83D\uDEE1\uFE0F?\s*\(([^)]+)\)/g;
var plainShieldByAnchor = new WeakMap();
var plainAliasByAnchor = new WeakMap();
var USER_LOGIN_PATTERN = /\uD83D\uDC64\uFE0F?\s*\(([^)]+)\)/g;
var ALIAS_MARKER_PATTERN = /\uD83C\uDFAD\uFE0F?\s*\(([^)]+)\)/g;
var COPY_MARKER_PATTERN = /\uD83D\uDCCB\uFE0F?\s*\(([^)]+)\)/g;

function flashContactCopied(anchor, kind) {
  var cls = 'acms-md-link--email-copied';
  if (kind === 'phone') {
    cls = 'acms-md-link--phone-copied';
  }
  if (kind === 'secret') {
    cls = 'acms-md-link--secret-copied';
  }
  if (kind === 'login') {
    cls = 'acms-md-link--login-copied';
  }
  if (kind === 'alias') {
    cls = 'acms-md-link--alias-copied';
  }
  if (kind === 'copy') {
    cls = 'acms-md-link--copy-copied';
  }
  anchor.classList.add(cls);
  window.setTimeout(function () {
    anchor.classList.remove(cls);
  }, 1400);
}

function onEmailAnchorClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var anchor = event.currentTarget;
  if (!anchor) {
    return;
  }
  var email = trimString(anchor.getAttribute('data-acms-md-email') || '');
  if (email === '') {
    email = trimString(anchor.textContent || '');
  }
  if (email === '') {
    return;
  }
  copyTextToClipboard(email).then(function () {
    flashContactCopied(anchor, 'email');
  }).catch(function () {
    flashContactCopied(anchor, 'email');
  });
}

function onPhoneAnchorClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var anchor = event.currentTarget;
  if (!anchor) {
    return;
  }
  var phone = trimString(anchor.getAttribute('data-acms-md-phone') || '');
  if (phone === '') {
    phone = trimString(anchor.textContent || '');
  }
  if (phone === '') {
    return;
  }
  copyTextToClipboard(phone).then(function () {
    flashContactCopied(anchor, 'phone');
  }).catch(function () {
    flashContactCopied(anchor, 'phone');
  });
}

function onLoginAnchorClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var anchor = event.currentTarget;
  if (!anchor) {
    return;
  }
  var login = trimString(anchor.getAttribute('data-acms-md-login') || '');
  if (login === '') {
    login = trimString(anchor.textContent || '');
  }
  if (login === '') {
    return;
  }
  copyTextToClipboard(login).then(function () {
    flashContactCopied(anchor, 'login');
  }).catch(function () {
    flashContactCopied(anchor, 'login');
  });
}

function bindEmailAnchorInteraction(anchor) {
  if (!anchor || anchor.getAttribute('data-acms-md-email-bound') === '1') {
    return;
  }
  anchor.addEventListener('click', onEmailAnchorClick);
  anchor.setAttribute('data-acms-md-email-bound', '1');
}

function bindPhoneAnchorInteraction(anchor) {
  if (!anchor || anchor.getAttribute('data-acms-md-phone-bound') === '1') {
    return;
  }
  anchor.addEventListener('click', onPhoneAnchorClick);
  anchor.setAttribute('data-acms-md-phone-bound', '1');
}

function bindLoginAnchorInteraction(anchor) {
  if (!anchor || anchor.getAttribute('data-acms-md-login-bound') === '1') {
    return;
  }
  anchor.addEventListener('click', onLoginAnchorClick);
  anchor.setAttribute('data-acms-md-login-bound', '1');
}

function setCopyMarkerAnchorLabel(anchor, copyValue) {
  var value = trimString(copyValue);
  if (value === '') {
    return;
  }
  anchor.setAttribute('data-acms-md-copy', value);
  anchor.setAttribute('title', 'Скопировать: ' + value);
  var i;
  var nodes = anchor.childNodes;
  for (i = nodes.length - 1; i >= 0; i--) {
    if (nodes[i].nodeType === Node.TEXT_NODE) {
      anchor.removeChild(nodes[i]);
    }
  }
  anchor.appendChild(document.createTextNode(value));
}

function onCopyMarkerAnchorClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var anchor = event.currentTarget;
  if (!anchor) {
    return;
  }
  var copyValue = trimString(anchor.getAttribute('data-acms-md-copy') || '');
  if (copyValue === '') {
    copyValue = trimString(anchor.textContent || '');
  }
  if (copyValue === '') {
    return;
  }
  copyTextToClipboard(copyValue).then(function () {
    flashContactCopied(anchor, 'copy');
  }).catch(function () {
    flashContactCopied(anchor, 'copy');
  });
}

function bindCopyMarkerAnchorInteraction(anchor) {
  if (!anchor || anchor.getAttribute('data-acms-md-copy-bound') === '1') {
    return;
  }
  anchor.addEventListener('click', onCopyMarkerAnchorClick);
  anchor.setAttribute('data-acms-md-copy-bound', '1');
}

function bindAllContactAnchorsInHost(host) {
  if (!host) {
    return;
  }
  var emailAnchors = host.querySelectorAll('a.acms-md-link--email');
  var phoneAnchors = host.querySelectorAll('a.acms-md-link--phone');
  var loginAnchors = host.querySelectorAll('a.acms-md-link--login');
  var i;
  for (i = 0; i < emailAnchors.length; i++) {
    bindEmailAnchorInteraction(emailAnchors[i]);
  }
  for (i = 0; i < phoneAnchors.length; i++) {
    bindPhoneAnchorInteraction(phoneAnchors[i]);
  }
  for (i = 0; i < loginAnchors.length; i++) {
    bindLoginAnchorInteraction(loginAnchors[i]);
  }
  var copyAnchors = host.querySelectorAll('a.acms-md-link--copy');
  for (i = 0; i < copyAnchors.length; i++) {
    bindCopyMarkerAnchorInteraction(copyAnchors[i]);
  }
}

function isTelHref(href) {
  if (!href || href === '') {
    return false;
  }
  return href.indexOf('tel:') === 0;
}

function phoneFromTelHref(href) {
  if (!isTelHref(href)) {
    return '';
  }
  var raw = href.slice('tel:'.length);
  try {
    raw = decodeURIComponent(raw);
  } catch (error) {
    raw = raw;
  }
  return trimString(raw);
}

function isTextNodeInlinePatternWrappable(textNode) {
  if (!textNode || !textNode.parentElement) {
    return false;
  }
  var parent = textNode.parentElement;
  while (parent) {
    var tag = parent.tagName;
    if (tag === 'A' || tag === 'CODE' || tag === 'PRE' || tag === 'SCRIPT' || tag === 'STYLE') {
      return false;
    }
    if (parent.classList && parent.classList.contains('acms-markdown-output')) {
      return true;
    }
    parent = parent.parentElement;
  }
  return false;
}

function textContainsPhone(text) {
  RU_PHONE_PATTERN.lastIndex = 0;
  return RU_PHONE_PATTERN.test(text);
}

function formatPhoneDisplay(phone) {
  var value = trimString(phone);
  if (value === '') {
    return '';
  }
  value = value.replace(/\s*\(/g, ' (');
  value = value.replace(/\)\s*/g, ') ');
  value = value.replace(/  +/g, ' ');
  return trimString(value);
}

function setPhoneAnchorLabel(anchor, rawPhone) {
  var formatted = formatPhoneDisplay(rawPhone);
  if (formatted === '') {
    return;
  }
  anchor.setAttribute('data-acms-md-phone', formatted);
  anchor.setAttribute('title', 'Скопировать номер: ' + formatted);
  var i;
  var nodes = anchor.childNodes;
  for (i = nodes.length - 1; i >= 0; i--) {
    if (nodes[i].nodeType === Node.TEXT_NODE) {
      anchor.removeChild(nodes[i]);
    }
  }
  anchor.appendChild(document.createTextNode(formatted));
}

function createPhoneLinkElement(rawText) {
  var anchor = document.createElement('a');
  anchor.setAttribute('href', '#');
  anchor.appendChild(document.createTextNode(rawText));
  applyMarkdownLinkClasses(anchor, 'phone');
  anchor.setAttribute('role', 'button');
  setPhoneAnchorLabel(anchor, rawText);
  bindPhoneAnchorInteraction(anchor);
  return anchor;
}

function wrapPhonesInTextNode(textNode) {
  var text = textNode.textContent;
  if (!text || !textContainsPhone(text)) {
    return;
  }
  var frag = document.createDocumentFragment();
  var lastIndex = 0;
  var match = null;
  RU_PHONE_PATTERN.lastIndex = 0;
  while (true) {
    match = RU_PHONE_PATTERN.exec(text);
    if (match === null) {
      break;
    }
    if (match.index > lastIndex) {
      frag.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
    }
    frag.appendChild(createPhoneLinkElement(match[0]));
    lastIndex = match.index + match[0].length;
  }
  if (lastIndex < text.length) {
    frag.appendChild(document.createTextNode(text.slice(lastIndex)));
  }
  if (textNode.parentNode) {
    textNode.parentNode.replaceChild(frag, textNode);
  }
}

function parseShieldPayload(inner) {
  var raw = trimString(inner);
  var result = { value: raw, s: 0, e: 0 };
  var pipe = raw.lastIndexOf('|');
  if (pipe === -1) {
    return result;
  }
  var suffix = raw.slice(pipe + 1);
  if (!/^s\d*(?:e\d*)?$/.test(suffix) && !/^e\d+$/.test(suffix)) {
    return result;
  }
  var sm = suffix.match(/^s(\d+)/);
  var em = suffix.match(/e(\d+)/);
  var s = 0;
  var e = 0;
  if (sm) {
    s = parseInt(sm[1], 10);
  }
  if (em) {
    e = parseInt(em[1], 10);
  }
  if (s <= 0 && e <= 0) {
    return result;
  }
  result.value = raw.slice(0, pipe);
  result.s = s;
  result.e = e;
  return result;
}

function maskedSecretDisplay(secret, startVisible, endVisible) {
  var s = startVisible;
  var e = endVisible;
  if (!s) {
    s = 0;
  }
  if (!e) {
    e = 0;
  }
  var len = secret.length;
  if (s > 0 || e > 0) {
    if (s + e >= len) {
      return secret;
    }
    var start = secret.slice(0, s);
    var end = secret.slice(len - e);
    var mid = len - s - e;
    var i;
    var dots = '';
    for (i = 0; i < mid; i++) {
      dots = dots + '\u2022';
    }
    return start + dots + end;
  }
  var dotsCount = 8;
  if (len > 0 && len < 12) {
    dotsCount = len;
  }
  if (len >= 12) {
    dotsCount = 10;
  }
  var j;
  var out = '';
  for (j = 0; j < dotsCount; j++) {
    out = out + '\u2022';
  }
  return out;
}

function isMarkdownSecretsVisibleOnHost(host) {
  if (!host) {
    return false;
  }
  return host.getAttribute('data-acms-markdown-secrets-visible') === '1';
}

function findMarkdownRenderHost(node) {
  var el = node;
  while (el) {
    if (el.getAttribute && el.hasAttribute('data-acms-markdown-render')) {
      return el;
    }
    el = el.parentElement;
  }
  return null;
}

function formatMaskSuffix(s, e) {
  var parts = '';
  if (s > 0) {
    parts = parts + 's' + String(s);
  }
  if (e > 0) {
    parts = parts + 'e' + String(e);
  }
  if (parts === '') {
    return '';
  }
  return '|' + parts;
}

function buildShieldInnerFromAnchor(anchor, sealedValue) {
  var mask = readSecretMaskFromAnchor(anchor);
  return sealedValue + formatMaskSuffix(mask.s, mask.e);
}

function fetchSealedMarkerPlain(host, kind, inner) {
  if (!host) {
    return Promise.reject(new Error('no host'));
  }
  var url = trimString(host.getAttribute('data-acms-markdown-shield-reveal-url') || '');
  var vaultSlug = trimString(host.getAttribute('data-acms-markdown-vault-slug') || '');
  var csrf = trimString(host.getAttribute('data-acms-markdown-shield-csrf') || '');
  if (url === '' || vaultSlug === '') {
    return Promise.reject(new Error('no reveal config'));
  }
  var formData = new FormData();
  formData.append('vault_slug', vaultSlug);
  formData.append('kind', kind);
  formData.append('inner', inner);
  formData.append('_token', csrf);
  return fetch(url, {
    method: 'POST',
    body: formData,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  }).then(function (res) {
    return res.json().then(function (payload) {
      if (!res.ok) {
        var err = 'Не удалось показать.';
        if (payload && payload.error) {
          err = payload.error;
        }
        throw new Error(err);
      }
      if (!payload || typeof payload.value !== 'string') {
        throw new Error('Пустой ответ.');
      }
      return payload.value;
    });
  });
}

function resolveSecretPlainForAnchor(anchor, host) {
  if (!anchor) {
    return Promise.resolve('');
  }
  var cached = plainShieldByAnchor.get(anchor);
  if (typeof cached === 'string' && cached !== '') {
    return Promise.resolve(cached);
  }
  var plainAttr = trimString(anchor.getAttribute('data-acms-md-secret') || '');
  if (plainAttr !== '') {
    return Promise.resolve(plainAttr);
  }
  var sealed = trimString(anchor.getAttribute('data-acms-md-secret-sealed') || '');
  if (sealed === '') {
    return Promise.resolve('');
  }
  var inner = buildShieldInnerFromAnchor(anchor, sealed);
  return fetchSealedMarkerPlain(host, 'shield', inner).then(function (plain) {
    plainShieldByAnchor.set(anchor, plain);
    return plain;
  });
}

function onSecretAnchorClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var anchor = event.currentTarget;
  if (!anchor) {
    return;
  }
  var host = findMarkdownRenderHost(anchor);
  resolveSecretPlainForAnchor(anchor, host).then(function (secretValue) {
    if (secretValue === '') {
      return;
    }
    var revealed = anchor.getAttribute('data-acms-md-secret-revealed') === '1';
    if (!revealed) {
      anchor.setAttribute('data-acms-md-secret-revealed', '1');
      anchor.classList.add('acms-md-link--secret-revealed');
      updateSecretAnchorText(anchor, secretValue, true);
      return;
    }
    copyTextToClipboard(secretValue).then(function () {
      flashContactCopied(anchor, 'secret');
      anchor.setAttribute('data-acms-md-secret-revealed', '0');
      anchor.classList.remove('acms-md-link--secret-revealed');
      plainShieldByAnchor.delete(anchor);
      updateSecretAnchorText(anchor, secretValue, false);
    }).catch(function () {
      flashContactCopied(anchor, 'secret');
    });
  }).catch(function () {
    flashContactCopied(anchor, 'secret');
  });
}

function bindSecretAnchorInteraction(anchor) {
  if (!anchor || anchor.getAttribute('data-acms-md-secret-bound') === '1') {
    return;
  }
  anchor.addEventListener('click', onSecretAnchorClick);
  anchor.setAttribute('data-acms-md-secret-bound', '1');
}

function bindAllSecretAnchorsInHost(host) {
  if (!host) {
    return;
  }
  var anchors = host.querySelectorAll('a.acms-md-link--secret');
  var i;
  for (i = 0; i < anchors.length; i++) {
    bindSecretAnchorInteraction(anchors[i]);
  }
}

function isSealedAcmsPayload(value) {
  var v = trimString(value);
  if (v === '') {
    return false;
  }
  if (v.indexOf('acms-encrypt-v1:') === 0) {
    return true;
  }
  if (v.indexOf('acms1:') === 0) {
    return true;
  }
  return false;
}

function applySecretMaskAttrs(anchor, parsed) {
  if (isSealedAcmsPayload(parsed.value)) {
    anchor.setAttribute('data-acms-md-secret-sealed', parsed.value);
    anchor.removeAttribute('data-acms-md-secret');
  } else {
    anchor.setAttribute('data-acms-md-secret', parsed.value);
    anchor.removeAttribute('data-acms-md-secret-sealed');
  }
  if (parsed.s > 0) {
    anchor.setAttribute('data-acms-md-secret-s', String(parsed.s));
  } else {
    anchor.removeAttribute('data-acms-md-secret-s');
  }
  if (parsed.e > 0) {
    anchor.setAttribute('data-acms-md-secret-e', String(parsed.e));
  } else {
    anchor.removeAttribute('data-acms-md-secret-e');
  }
}

function readSecretMaskFromAnchor(anchor) {
  var s = 0;
  var e = 0;
  var sRaw = anchor.getAttribute('data-acms-md-secret-s');
  var eRaw = anchor.getAttribute('data-acms-md-secret-e');
  if (sRaw) {
    s = parseInt(sRaw, 10);
  }
  if (eRaw) {
    e = parseInt(eRaw, 10);
  }
  if (!s) {
    s = 0;
  }
  if (!e) {
    e = 0;
  }
  return { s: s, e: e };
}

function replaceAnchorTextContent(anchor, text) {
  var i;
  var nodes = anchor.childNodes;
  for (i = nodes.length - 1; i >= 0; i--) {
    if (nodes[i].nodeType === Node.TEXT_NODE) {
      anchor.removeChild(nodes[i]);
    }
  }
  anchor.appendChild(document.createTextNode(text));
}

function updateSecretAnchorText(anchor, plainValue, showPlain) {
  var mask = readSecretMaskFromAnchor(anchor);
  if (showPlain) {
    anchor.setAttribute('title', 'Скопировать и скрыть');
    replaceAnchorTextContent(anchor, plainValue);
    return;
  }
  anchor.setAttribute('title', 'Показать секрет');
  anchor.setAttribute('data-acms-md-secret-revealed', '0');
  var sealed = trimString(anchor.getAttribute('data-acms-md-secret-sealed') || '');
  if (sealed !== '') {
    replaceAnchorTextContent(anchor, maskedSecretDisplay('', 0, 0));
    return;
  }
  replaceAnchorTextContent(anchor, maskedSecretDisplay(plainValue, mask.s, mask.e));
}

function initSecretAnchorFromInner(anchor, secretInner, showPlain) {
  var parsed = parseShieldPayload(secretInner);
  if (parsed.value === '') {
    return;
  }
  applySecretMaskAttrs(anchor, parsed);
  if (showPlain && !isSealedAcmsPayload(parsed.value)) {
    updateSecretAnchorText(anchor, parsed.value, true);
    return;
  }
  if (showPlain) {
    updateSecretAnchorText(anchor, parsed.value, false);
    return;
  }
  updateSecretAnchorText(anchor, parsed.value, false);
}

function createSecretLinkElement(secretInner, showPlain) {
  var anchor = document.createElement('a');
  anchor.setAttribute('href', '#');
  applyMarkdownLinkClasses(anchor, 'secret');
  anchor.setAttribute('role', 'button');
  initSecretAnchorFromInner(anchor, secretInner, showPlain);
  bindSecretAnchorInteraction(anchor);
  return anchor;
}

function textContainsShieldSecret(text) {
  SHIELD_SECRET_PATTERN.lastIndex = 0;
  return SHIELD_SECRET_PATTERN.test(text);
}

function wrapShieldSecretsInTextNode(textNode, showPlain) {
  var text = textNode.textContent;
  if (!text || !textContainsShieldSecret(text)) {
    return;
  }
  var frag = document.createDocumentFragment();
  var lastIndex = 0;
  var match = null;
  SHIELD_SECRET_PATTERN.lastIndex = 0;
  while (true) {
    match = SHIELD_SECRET_PATTERN.exec(text);
    if (match === null) {
      break;
    }
    if (match.index > lastIndex) {
      frag.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
    }
    frag.appendChild(createSecretLinkElement(match[1], showPlain));
    lastIndex = match.index + match[0].length;
  }
  if (lastIndex < text.length) {
    frag.appendChild(document.createTextNode(text.slice(lastIndex)));
  }
  if (textNode.parentNode) {
    textNode.parentNode.replaceChild(frag, textNode);
  }
}

function collectInlinePatternTextNodes(root) {
  var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
  var textNodes = [];
  var node = walker.nextNode();
  while (node) {
    if (isTextNodeInlinePatternWrappable(node)) {
      textNodes.push(node);
    }
    node = walker.nextNode();
  }
  return textNodes;
}

function enhanceMarkdownPreviewPhonesInText(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var textNodes = collectInlinePatternTextNodes(root);
  var i;
  for (i = 0; i < textNodes.length; i++) {
    wrapPhonesInTextNode(textNodes[i]);
  }
}

function enhanceMarkdownPreviewShieldSecretsInText(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var showPlain = isMarkdownSecretsVisibleOnHost(host);
  var textNodes = collectInlinePatternTextNodes(root);
  var i;
  for (i = 0; i < textNodes.length; i++) {
    wrapShieldSecretsInTextNode(textNodes[i], showPlain);
  }
}

function setLoginAnchorLabel(anchor, loginValue) {
  var value = trimString(loginValue);
  if (value === '') {
    return;
  }
  anchor.setAttribute('data-acms-md-login', value);
  anchor.setAttribute('title', 'Скопировать логин: ' + value);
  var i;
  var nodes = anchor.childNodes;
  for (i = nodes.length - 1; i >= 0; i--) {
    if (nodes[i].nodeType === Node.TEXT_NODE) {
      anchor.removeChild(nodes[i]);
    }
  }
  anchor.appendChild(document.createTextNode(value));
}

function createLoginLinkElement(loginInner) {
  var anchor = document.createElement('a');
  anchor.setAttribute('href', '#');
  anchor.setAttribute('data-acms-md-login-marked', '1');
  applyMarkdownLinkClasses(anchor, 'login');
  anchor.setAttribute('role', 'button');
  setLoginAnchorLabel(anchor, loginInner);
  bindLoginAnchorInteraction(anchor);
  return anchor;
}

function textContainsUserLogin(text) {
  USER_LOGIN_PATTERN.lastIndex = 0;
  return USER_LOGIN_PATTERN.test(text);
}

function wrapUserLoginsInTextNode(textNode) {
  var text = textNode.textContent;
  if (!text || !textContainsUserLogin(text)) {
    return;
  }
  var frag = document.createDocumentFragment();
  var lastIndex = 0;
  var match = null;
  USER_LOGIN_PATTERN.lastIndex = 0;
  while (true) {
    match = USER_LOGIN_PATTERN.exec(text);
    if (match === null) {
      break;
    }
    if (match.index > lastIndex) {
      frag.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
    }
    frag.appendChild(createLoginLinkElement(match[1]));
    lastIndex = match.index + match[0].length;
  }
  if (lastIndex < text.length) {
    frag.appendChild(document.createTextNode(text.slice(lastIndex)));
  }
  if (textNode.parentNode) {
    textNode.parentNode.replaceChild(frag, textNode);
  }
}

function enhanceMarkdownPreviewUserLoginsInText(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var textNodes = collectInlinePatternTextNodes(root);
  var i;
  for (i = 0; i < textNodes.length; i++) {
    wrapUserLoginsInTextNode(textNodes[i]);
  }
}

function createCopyMarkerLinkElement(copyInner) {
  var anchor = document.createElement('a');
  anchor.setAttribute('href', '#');
  anchor.setAttribute('data-acms-md-copy-marked', '1');
  applyMarkdownLinkClasses(anchor, 'copy');
  anchor.setAttribute('role', 'button');
  setCopyMarkerAnchorLabel(anchor, copyInner);
  bindCopyMarkerAnchorInteraction(anchor);
  return anchor;
}

function textContainsCopyMarker(text) {
  COPY_MARKER_PATTERN.lastIndex = 0;
  return COPY_MARKER_PATTERN.test(text);
}

function wrapCopyMarkersInTextNode(textNode) {
  var text = textNode.textContent;
  if (!text || !textContainsCopyMarker(text)) {
    return;
  }
  var frag = document.createDocumentFragment();
  var lastIndex = 0;
  var match = null;
  COPY_MARKER_PATTERN.lastIndex = 0;
  while (true) {
    match = COPY_MARKER_PATTERN.exec(text);
    if (match === null) {
      break;
    }
    if (match.index > lastIndex) {
      frag.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
    }
    frag.appendChild(createCopyMarkerLinkElement(match[1]));
    lastIndex = match.index + match[0].length;
  }
  if (lastIndex < text.length) {
    frag.appendChild(document.createTextNode(text.slice(lastIndex)));
  }
  if (textNode.parentNode) {
    textNode.parentNode.replaceChild(frag, textNode);
  }
}

function enhanceMarkdownPreviewCopyMarkersInText(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var textNodes = collectInlinePatternTextNodes(root);
  var i;
  for (i = 0; i < textNodes.length; i++) {
    wrapCopyMarkersInTextNode(textNodes[i]);
  }
}

function unwrapAutoDetectedLoginAnchors(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var anchors = root.querySelectorAll('a.acms-md-link--login');
  var i;
  for (i = 0; i < anchors.length; i++) {
    var anchor = anchors[i];
    if (anchor.getAttribute('data-acms-md-login-marked') === '1') {
      continue;
    }
    var parent = anchor.parentNode;
    if (!parent) {
      continue;
    }
    var label = trimString(anchor.textContent || '');
    if (label === '') {
      label = trimString(anchor.getAttribute('data-acms-md-login') || '');
    }
    parent.replaceChild(document.createTextNode(label), anchor);
  }
}

function unwrapNonEmailMailtoAnchors(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var anchors = root.querySelectorAll('a[href]');
  var i;
  for (i = 0; i < anchors.length; i++) {
    var anchor = anchors[i];
    var href = trimString(anchor.getAttribute('href') || '');
    if (!isMailtoHref(href)) {
      continue;
    }
    var addr = emailFromMailtoHref(href);
    if (isPlausibleEmailAddress(addr)) {
      continue;
    }
    var parent = anchor.parentNode;
    if (!parent) {
      continue;
    }
    var label = trimString(anchor.textContent || '');
    if (label === '') {
      label = addr;
    }
    parent.replaceChild(document.createTextNode(label), anchor);
  }
}

function parseAliasPayload(inner) {
  var raw = trimString(inner);
  var pipe = raw.indexOf('|');
  if (pipe === -1) {
    return { value: raw, alias: '' };
  }
  var alias = trimString(raw.slice(pipe + 1));
  if (alias === '') {
    return { value: raw, alias: '' };
  }
  return {
    value: raw.slice(0, pipe),
    alias: alias,
  };
}

function isSealedAliasValue(value) {
  return isSealedAcmsPayload(value);
}

function aliasChipLabel(parsed) {
  if (parsed.alias !== '') {
    return parsed.alias;
  }
  return '\u2022\u2022\u2022';
}

function setAliasAnchorLabel(anchor, parsed, showPlain) {
  if (parsed.value === '' && parsed.alias === '') {
    return;
  }
  anchor.setAttribute('data-acms-md-alias-real', parsed.value);
  if (parsed.alias !== '') {
    anchor.setAttribute('data-acms-md-alias-label', parsed.alias);
  } else {
    anchor.removeAttribute('data-acms-md-alias-label');
  }
  if (showPlain) {
    anchor.setAttribute('title', 'Скопировать и скрыть');
  } else if (isSealedAliasValue(parsed.value)) {
    anchor.setAttribute('title', 'Скопировать подпись');
    anchor.setAttribute('data-acms-md-alias-revealed', '0');
  } else {
    anchor.setAttribute('title', 'Показать имя');
    anchor.setAttribute('data-acms-md-alias-revealed', '0');
  }
  var i;
  var nodes = anchor.childNodes;
  for (i = nodes.length - 1; i >= 0; i--) {
    if (nodes[i].nodeType === Node.TEXT_NODE) {
      anchor.removeChild(nodes[i]);
    }
  }
  if (showPlain) {
    anchor.appendChild(document.createTextNode(parsed.value));
  } else {
    anchor.appendChild(document.createTextNode(aliasChipLabel(parsed)));
  }
}

function onAliasAnchorClick(event) {
  event.preventDefault();
  event.stopPropagation();
  var anchor = event.currentTarget;
  if (!anchor) {
    return;
  }
  var realValue = trimString(anchor.getAttribute('data-acms-md-alias-real') || '');
  var aliasLabel = trimString(anchor.getAttribute('data-acms-md-alias-label') || '');
  if (isSealedAliasValue(realValue)) {
    var copySealed = aliasLabel;
    if (copySealed === '') {
      return;
    }
    copyTextToClipboard(copySealed).then(function () {
      flashContactCopied(anchor, 'alias');
    }).catch(function () {
      flashContactCopied(anchor, 'alias');
    });
    return;
  }
  if (realValue === '') {
    return;
  }
  var revealed = anchor.getAttribute('data-acms-md-alias-revealed') === '1';
  var parsed = { value: realValue, alias: aliasLabel };
  if (!revealed) {
    anchor.setAttribute('data-acms-md-alias-revealed', '1');
    anchor.classList.add('acms-md-link--alias-revealed');
    setAliasAnchorLabel(anchor, parsed, true);
    anchor.setAttribute('title', 'Скопировать и скрыть');
    return;
  }
  copyTextToClipboard(realValue).then(function () {
    flashContactCopied(anchor, 'alias');
    anchor.setAttribute('data-acms-md-alias-revealed', '0');
    anchor.classList.remove('acms-md-link--alias-revealed');
    setAliasAnchorLabel(anchor, parsed, false);
    if (aliasLabel !== '') {
      anchor.setAttribute('title', 'Показать имя');
    }
  }).catch(function () {
    flashContactCopied(anchor, 'alias');
  });
}

function bindAliasAnchorInteraction(anchor) {
  if (!anchor || anchor.getAttribute('data-acms-md-alias-bound') === '1') {
    return;
  }
  anchor.addEventListener('click', onAliasAnchorClick);
  anchor.setAttribute('data-acms-md-alias-bound', '1');
}

function createAliasLinkElement(aliasInner) {
  var parsed = parseAliasPayload(aliasInner);
  var anchor = document.createElement('a');
  anchor.setAttribute('href', '#');
  applyMarkdownLinkClasses(anchor, 'alias');
  anchor.setAttribute('role', 'button');
  setAliasAnchorLabel(anchor, parsed, false);
  bindAliasAnchorInteraction(anchor);
  return anchor;
}

function textContainsAliasMarker(text) {
  ALIAS_MARKER_PATTERN.lastIndex = 0;
  return ALIAS_MARKER_PATTERN.test(text);
}

function wrapAliasMarkersInTextNode(textNode) {
  var text = textNode.textContent;
  if (!text || !textContainsAliasMarker(text)) {
    return;
  }
  var frag = document.createDocumentFragment();
  var lastIndex = 0;
  var match = null;
  ALIAS_MARKER_PATTERN.lastIndex = 0;
  while (true) {
    match = ALIAS_MARKER_PATTERN.exec(text);
    if (match === null) {
      break;
    }
    if (match.index > lastIndex) {
      frag.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
    }
    frag.appendChild(createAliasLinkElement(match[1]));
    lastIndex = match.index + match[0].length;
  }
  if (lastIndex < text.length) {
    frag.appendChild(document.createTextNode(text.slice(lastIndex)));
  }
  if (textNode.parentNode) {
    textNode.parentNode.replaceChild(frag, textNode);
  }
}

function enhanceMarkdownPreviewAliasMarkersInText(host) {
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var textNodes = collectInlinePatternTextNodes(root);
  var i;
  for (i = 0; i < textNodes.length; i++) {
    wrapAliasMarkersInTextNode(textNodes[i]);
  }
}

function bindAllAliasAnchorsInHost(host) {
  if (!host) {
    return;
  }
  var anchors = host.querySelectorAll('a.acms-md-link--alias');
  var i;
  for (i = 0; i < anchors.length; i++) {
    bindAliasAnchorInteraction(anchors[i]);
  }
}

function wikilinkTargetFromTitle(title) {
  var t = trimString(title);
  if (t.indexOf('wikilink:') !== 0) {
    return '';
  }
  return t.slice('wikilink:'.length);
}

function pathLooksLikeEnvelopeFile(path) {
  var parts = path.split('/');
  var i;
  for (i = 0; i < parts.length; i++) {
    if (ENVELOPE_FILE_SEGMENTS[parts[i]]) {
      return true;
    }
  }
  return false;
}

function basenameFromPath(path) {
  var normalized = path.replace(/\\/g, '/');
  var slash = normalized.lastIndexOf('/');
  if (slash < 0) {
    return normalized;
  }
  return normalized.slice(slash + 1);
}

function isDocumentPath(path) {
  var base = basenameFromPath(path);
  if (base === '' || base.indexOf('.') === -1) {
    return false;
  }
  if (base === 'manifest.md' || base === 'sec.md' || base.indexOf('.sec.md') !== -1) {
    return true;
  }
  var dot = base.lastIndexOf('.');
  if (dot < 0) {
    return false;
  }
  var ext = base.slice(dot + 1).toLowerCase();
  if (DOCUMENT_EXTENSIONS[ext]) {
    return true;
  }
  return false;
}

function isBinaryOrMediaPath(path) {
  if (pathLooksLikeEnvelopeFile(path)) {
    return true;
  }
  var base = basenameFromPath(path);
  if (base === '' || base.indexOf('.') === -1) {
    return false;
  }
  if (isDocumentPath(path)) {
    return false;
  }
  return true;
}

function hrefEndsWithMedia(href) {
  if (!href || href === '') {
    return false;
  }
  var lower = href.toLowerCase();
  if (lower.length < 6) {
    return false;
  }
  return lower.slice(lower.length - 6) === '/media';
}

function hrefEndsWithView(href) {
  if (!href || href === '') {
    return false;
  }
  return href.indexOf(VIEW_SUFFIX) !== -1 && href.slice(href.length - VIEW_SUFFIX.length) === VIEW_SUFFIX;
}

function normalizePathname(path) {
  var p = path || '';
  var q = p.indexOf('?');
  if (q !== -1) {
    p = p.slice(0, q);
  }
  var hash = p.indexOf('#');
  if (hash !== -1) {
    p = p.slice(0, hash);
  }
  if (p.length > 1 && p.charAt(p.length - 1) === '/') {
    p = p.slice(0, -1);
  }
  return p;
}

function defaultPortForProtocol(protocol) {
  if (protocol === 'https:') {
    return '443';
  }
  return '80';
}

function isVaultHrefSameSite(parsed) {
  if (typeof window === 'undefined' || !window.location) {
    return true;
  }
  var loc = window.location;
  if (parsed.hostname !== loc.hostname) {
    return false;
  }
  if (parsed.hostname === 'localhost' || parsed.hostname === '127.0.0.1') {
    return true;
  }
  var parsedPort = parsed.port;
  if (parsedPort === '') {
    parsedPort = defaultPortForProtocol(parsed.protocol);
  }
  var locPort = loc.port;
  if (locPort === '') {
    locPort = defaultPortForProtocol(loc.protocol);
  }
  return parsedPort === locPort;
}

function vaultRelativeFromSlugMarker(href, vaultSlug) {
  if (vaultSlug === '' || href === '') {
    return null;
  }
  var marker = '/' + vaultSlug + '/';
  var idx = href.indexOf(marker);
  if (idx === -1) {
    return null;
  }
  return normalizePathname(href.slice(idx + marker.length));
}

function vaultRelativeFromPathname(path, vaultSlug, routerBase) {
  path = normalizePathname(path);
  var base = routerBase || '';
  if (base !== '/' && base.length > 0 && path.indexOf(base) === 0) {
    path = path.slice(base.length);
    path = normalizePathname(path);
  }
  if (path.charAt(0) === '/') {
    path = path.slice(1);
  }

  if (vaultSlug === '') {
    if (path === '') {
      return null;
    }
    return path;
  }
  if (path === vaultSlug) {
    return '';
  }
  if (path.indexOf(vaultSlug + '/') === 0) {
    return path.slice(vaultSlug.length + 1);
  }
  return null;
}

function vaultRelativePathFromHref(href, vaultSlug, routerBase) {
  var path = href;
  if (isExternalSchemeHref(href)) {
    if (typeof window === 'undefined' || !window.location) {
      return vaultRelativeFromSlugMarker(href, vaultSlug);
    }
    var parsed = null;
    try {
      parsed = new URL(href);
    } catch (error) {
      return vaultRelativeFromSlugMarker(href, vaultSlug);
    }
    if (!isVaultHrefSameSite(parsed)) {
      return null;
    }
    path = parsed.pathname;
    var fromPath = vaultRelativeFromPathname(path, vaultSlug, routerBase);
    if (fromPath !== null) {
      return fromPath;
    }
    return vaultRelativeFromSlugMarker(href, vaultSlug);
  }
  if (href.charAt(0) === '/') {
    path = href;
    return vaultRelativeFromPathname(path, vaultSlug, routerBase);
  }
  return null;
}

function stripViewSuffixFromDiskPath(path) {
  if (path === '') {
    return path;
  }
  if (path.slice(path.length - VIEW_SUFFIX.length) === VIEW_SUFFIX) {
    return path.slice(0, path.length - VIEW_SUFFIX.length);
  }
  return path;
}

function classifyVaultDiskPath(diskPath) {
  var probe = stripViewSuffixFromDiskPath(diskPath);
  if (probe.endsWith('/media')) {
    return 'file';
  }
  if (isDocumentPath(probe)) {
    return 'internal';
  }
  if (isBinaryOrMediaPath(probe)) {
    return 'file';
  }
  if (probe.indexOf('/') === -1 && probe.indexOf('.') === -1) {
    return 'internal';
  }
  return 'internal';
}

function classifyMarkdownAnchor(anchor, vaultSlug, routerBase) {
  var href = trimString(anchor.getAttribute('href') || '');
  var title = trimString(anchor.getAttribute('title') || '');
  var wikilinkTarget = wikilinkTargetFromTitle(title);
  var markdownPath = trimString(anchor.getAttribute('data-acms-md-markdown-path') || '');
  var diskPath = trimString(anchor.getAttribute('data-acms-md-disk-path') || '');

  if (wikilinkTarget !== '' || (href === '#' && title.indexOf('wikilink:') === 0)) {
    return 'internal';
  }

  if (isMailtoHref(href)) {
    var mailtoAddr = emailFromMailtoHref(href);
    if (isPlausibleEmailAddress(mailtoAddr)) {
      return 'email';
    }
  }

  var storedEmail = trimString(anchor.getAttribute('data-acms-md-email') || '');
  if (storedEmail !== '' && isPlausibleEmailAddress(storedEmail)) {
    return 'email';
  }

  if (isTelHref(href)) {
    return 'phone';
  }

  var vaultRelative = vaultRelativePathFromHref(href, vaultSlug, routerBase);
  if (vaultRelative !== null) {
    return classifyVaultDiskPath(vaultRelative);
  }

  if (isExternalSchemeHref(href)) {
    return 'external';
  }

  if (diskPath !== '' || markdownPath !== '') {
    var probe = diskPath;
    if (probe === '') {
      probe = markdownPath;
    }
    if (hrefEndsWithView(href) || hrefEndsWithMedia(href) || isBinaryOrMediaPath(probe)) {
      if (isDocumentPath(probe)) {
        return 'internal';
      }
      return 'file';
    }
    if (isDocumentPath(probe)) {
      return 'internal';
    }
    if (probe.indexOf('/') === -1 && probe.indexOf('.') === -1) {
      return 'internal';
    }
    return 'file';
  }
  if (href !== '' && href !== '#' && isBinaryOrMediaPath(href)) {
    return 'file';
  }
  if (href !== '' && href !== '#' && isDocumentPath(href)) {
    return 'internal';
  }
  return 'internal';
}

function clearMarkdownLinkDecorations(anchor) {
  var nodes = anchor.querySelectorAll('.acms-md-link__icon, .acms-md-link__suffix');
  var i;
  for (i = 0; i < nodes.length; i++) {
    if (nodes[i].parentNode) {
      nodes[i].parentNode.removeChild(nodes[i]);
    }
  }
}

function attachMarkdownLinkIcons(anchor, kind) {
  clearMarkdownLinkDecorations(anchor);
  var icon = document.createElement('span');
  icon.className = 'acms-md-link__icon acms-md-link__icon--' + kind;
  icon.setAttribute('aria-hidden', 'true');
  anchor.insertBefore(icon, anchor.firstChild);
  if (kind === 'external') {
    var suffix = document.createElement('span');
    suffix.className = 'acms-md-link__suffix';
    suffix.setAttribute('aria-hidden', 'true');
    anchor.appendChild(suffix);
  }
}

function applyMarkdownLinkClasses(anchor, kind) {
  anchor.classList.add('acms-md-link');
  anchor.classList.add('acms-md-link--' + kind);
  attachMarkdownLinkIcons(anchor, kind);
  if (kind === 'external') {
    anchor.setAttribute('target', '_blank');
    anchor.setAttribute('rel', 'noopener noreferrer');
  } else {
    anchor.removeAttribute('target');
    anchor.removeAttribute('rel');
  }
  if (kind === 'file') {
    var diskPath = trimString(anchor.getAttribute('data-acms-md-disk-path') || '');
    if (diskPath !== '') {
      anchor.setAttribute('title', diskPath);
    }
  }
  if (kind === 'internal') {
    var title = trimString(anchor.getAttribute('title') || '');
    var wikilinkTarget = wikilinkTargetFromTitle(title);
    if (wikilinkTarget !== '') {
      anchor.setAttribute('data-acms-md-wikilink', wikilinkTarget);
    }
  }
  if (kind === 'email') {
    var emailHref = trimString(anchor.getAttribute('href') || '');
    var email = emailFromMailtoHref(emailHref);
    if (email === '') {
      email = trimString(anchor.getAttribute('data-acms-md-email') || '');
    }
    if (email === '') {
      email = trimString(anchor.textContent || '');
    }
    if (email !== '') {
      anchor.setAttribute('data-acms-md-email', email);
      anchor.setAttribute('href', '#');
      anchor.setAttribute('role', 'button');
      anchor.removeAttribute('target');
      anchor.removeAttribute('rel');
      anchor.setAttribute('title', 'Скопировать адрес: ' + email);
      bindEmailAnchorInteraction(anchor);
    }
  }
  if (kind === 'phone') {
    var phoneHref = trimString(anchor.getAttribute('href') || '');
    var phone = phoneFromTelHref(phoneHref);
    if (phone === '') {
      phone = trimString(anchor.textContent || '');
    }
    if (phone !== '') {
      anchor.setAttribute('href', '#');
      anchor.setAttribute('role', 'button');
      setPhoneAnchorLabel(anchor, phone);
      bindPhoneAnchorInteraction(anchor);
    }
  }
  if (kind === 'login') {
    var loginVal = trimString(anchor.getAttribute('data-acms-md-login') || '');
    if (loginVal === '') {
      loginVal = trimString(anchor.textContent || '');
    }
    if (loginVal !== '') {
      anchor.setAttribute('href', '#');
      anchor.setAttribute('role', 'button');
      anchor.removeAttribute('target');
      anchor.removeAttribute('rel');
      setLoginAnchorLabel(anchor, loginVal);
      bindLoginAnchorInteraction(anchor);
    }
  }
}

function paragraphHasNonLinkText(paragraph) {
  if (!paragraph || !paragraph.childNodes) {
    return false;
  }
  var nodes = paragraph.childNodes;
  var i;
  for (i = 0; i < nodes.length; i++) {
    var node = nodes[i];
    if (node.nodeType === Node.TEXT_NODE) {
      if (trimString(node.textContent) !== '') {
        return true;
      }
    }
  }
  return false;
}

function paragraphHasAcmsLinkLineBreak(paragraph) {
  if (!paragraph || !paragraph.children) {
    return false;
  }
  var children = paragraph.children;
  var i;
  for (i = 0; i < children.length; i++) {
    if (children[i].tagName === 'BR') {
      return true;
    }
  }
  return false;
}

function paragraphIsAcmsLinkOnlyStack(paragraph) {
  if (!paragraph || !paragraph.children) {
    return false;
  }
  if (paragraphHasNonLinkText(paragraph)) {
    return false;
  }
  if (!paragraphHasAcmsLinkLineBreak(paragraph)) {
    return false;
  }
  var directLinks = 0;
  var children = paragraph.children;
  var i;
  for (i = 0; i < children.length; i++) {
    var child = children[i];
    if (child.tagName === 'A' && child.classList.contains('acms-md-link')) {
      directLinks = directLinks + 1;
      continue;
    }
    if (child.tagName === 'BR') {
      continue;
    }
    return false;
  }
  return directLinks >= 2;
}

function stackAcmsLinkOnlyParagraphs(host) {
  if (!host) {
    return;
  }
  var root = host.querySelector('.acms-markdown-output');
  if (!root) {
    return;
  }
  var paragraphs = root.querySelectorAll('p');
  var i;
  for (i = 0; i < paragraphs.length; i++) {
    var paragraph = paragraphs[i];
    if (paragraphIsAcmsLinkOnlyStack(paragraph)) {
      paragraph.classList.add('acms-md-link-stack');
    }
  }
}

export function enhanceMarkdownPreviewLinks(host) {
  if (!host) {
    return;
  }
  unwrapNonEmailMailtoAnchors(host);
  unwrapAutoDetectedLoginAnchors(host);
  var vaultSlug = trimString(host.getAttribute('data-acms-markdown-vault-slug') || '');
  var routerBase = trimString(host.getAttribute('data-acms-markdown-router-base') || '');
  var anchors = host.querySelectorAll('.acms-markdown-output a[href]');
  var i;
  for (i = 0; i < anchors.length; i++) {
    var anchor = anchors[i];
    var kind = classifyMarkdownAnchor(anchor, vaultSlug, routerBase);
    applyMarkdownLinkClasses(anchor, kind);
  }
  enhanceMarkdownPreviewPhonesInText(host);
  enhanceMarkdownPreviewShieldSecretsInText(host);
  enhanceMarkdownPreviewAliasMarkersInText(host);
  enhanceMarkdownPreviewUserLoginsInText(host);
  enhanceMarkdownPreviewCopyMarkersInText(host);
  bindAllSecretAnchorsInHost(host);
  bindAllAliasAnchorsInHost(host);
  bindAllContactAnchorsInHost(host);
  stackAcmsLinkOnlyParagraphs(host);
}