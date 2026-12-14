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
  if (href.indexOf('mailto:') === 0) {
    return true;
  }
  if (href.indexOf('tel:') === 0) {
    return true;
  }
  return false;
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
}

export function enhanceMarkdownPreviewLinks(host) {
  if (!host) {
    return;
  }
  var vaultSlug = trimString(host.getAttribute('data-acms-markdown-vault-slug') || '');
  var routerBase = trimString(host.getAttribute('data-acms-markdown-router-base') || '');
  var anchors = host.querySelectorAll('.acms-markdown-output a[href]');
  var i;
  for (i = 0; i < anchors.length; i++) {
    var anchor = anchors[i];
    var kind = classifyMarkdownAnchor(anchor, vaultSlug, routerBase);
    applyMarkdownLinkClasses(anchor, kind);
  }
}