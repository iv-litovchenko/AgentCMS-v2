var MEDIA_PATH_PLACEHOLDER = '__ACMS_MD_MEDIA_PATH__';

var STORAGE_PREFIXES = ['0--storage/', '0-storage/', 'awn-storage/'];

var ENVELOPE_SUBDIRS = [
  'comments',
  'history',
  'preview',
  'attachments',
  'materials',
  'files',
  'pasted',
];

function isAbsoluteUrl(src) {
  if (!src) {
    return false;
  }
  if (src.indexOf('//') === 0) {
    return true;
  }
  if (src.indexOf('http://') === 0) {
    return true;
  }
  if (src.indexOf('https://') === 0) {
    return true;
  }
  if (src.indexOf('data:') === 0) {
    return true;
  }
  if (src.indexOf('mailto:') === 0) {
    return true;
  }
  if (src.indexOf('#') === 0) {
    return true;
  }
  return false;
}

function joinDiskPath(base, rel) {
  var parts = [];
  var baseParts = base.replace(/\/+$/, '').split('/');
  var relParts = rel.split('/');
  var i;
  for (i = 0; i < baseParts.length; i++) {
    if (baseParts[i] !== '') {
      parts.push(baseParts[i]);
    }
  }
  for (i = 0; i < relParts.length; i++) {
    var seg = relParts[i];
    if (seg === '' || seg === '.') {
      continue;
    }
    if (seg === '..') {
      if (parts.length > 0) {
        parts.pop();
      }
      continue;
    }
    parts.push(seg);
  }
  return parts.join('/');
}

function normalizeStoragePath(path) {
  var p = path;
  if (p.indexOf('awn-storage/') === 0) {
    p = '0--storage/' + p.slice('awn-storage/'.length);
  }
  if (p.indexOf('0-storage/') === 0) {
    p = '0--storage/' + p.slice('0-storage/'.length);
  }
  return p;
}

function diskHostDirectory(diskBase) {
  if (!diskBase || diskBase === '') {
    return '';
  }
  var normalized = diskBase.replace(/\/+$/, '');
  var slash = normalized.lastIndexOf('/');
  var basename;
  if (slash < 0) {
    basename = normalized;
    if (basename.indexOf('.') !== -1) {
      return '';
    }
    return normalized;
  }
  basename = normalized.slice(slash + 1);
  if (basename.indexOf('.') !== -1) {
    return normalized.slice(0, slash);
  }
  return normalized;
}

function envelopeKeyFromDiskBase(diskBase) {
  if (!diskBase || diskBase === '') {
    return '';
  }
  var normalized = diskBase.replace(/\/+$/, '');
  var slash = normalized.lastIndexOf('/');
  var base;
  if (slash < 0) {
    base = normalized;
  } else {
    base = normalized.slice(slash + 1);
  }
  if (base.indexOf('.') === -1) {
    return '';
  }
  return base;
}

function isEnvelopeSubdirName(name) {
  var i;
  for (i = 0; i < ENVELOPE_SUBDIRS.length; i++) {
    if (ENVELOPE_SUBDIRS[i] === name) {
      return true;
    }
  }
  return false;
}

function isEnvelopeManifestSubpath(path) {
  var parts = path.split('/');
  var cleaned = [];
  var i;
  for (i = 0; i < parts.length; i++) {
    if (parts[i] !== '') {
      cleaned.push(parts[i]);
    }
  }
  if (cleaned.length < 3) {
    return false;
  }
  return isEnvelopeSubdirName(cleaned[1]);
}

function isStorageRelativePath(path) {
  var i;
  for (i = 0; i < STORAGE_PREFIXES.length; i++) {
    if (path.indexOf(STORAGE_PREFIXES[i]) === 0) {
      return true;
    }
  }
  return false;
}

function joinHostWithEnvelopeRelative(hostDir, path, diskBase) {
  if (hostDir === '') {
    return path;
  }
  if (isEnvelopeManifestSubpath(path)) {
    return joinDiskPath(hostDir, '0--storage/' + path);
  }
  var key = envelopeKeyFromDiskBase(diskBase);
  var i;
  for (i = 0; i < ENVELOPE_SUBDIRS.length; i++) {
    var sub = ENVELOPE_SUBDIRS[i];
    if (path.indexOf(sub + '/') === 0) {
      if (key !== '') {
        return joinDiskPath(hostDir, '0--storage/' + key + '/' + path);
      }
    }
  }
  return joinDiskPath(hostDir, path);
}

function resolveDiskPathForAsset(src, diskBase) {
  if (!src || isAbsoluteUrl(src)) {
    return null;
  }
  var path = src.replace(/^\.\//, '').replace(/^\/+/, '');
  if (isStorageRelativePath(path)) {
    var storagePath = normalizeStoragePath(path);
    var hostDir = diskHostDirectory(diskBase);
    if (hostDir !== '') {
      return joinDiskPath(hostDir, storagePath);
    }
    return storagePath;
  }
  var baseDir = diskHostDirectory(diskBase);
  if (baseDir !== '') {
    return joinHostWithEnvelopeRelative(baseDir, path, diskBase);
  }
  return path;
}

function encodeDiskNodePath(diskPath) {
  var parts = diskPath.split('/');
  var out = [];
  var i;
  for (i = 0; i < parts.length; i++) {
    if (parts[i] === '') {
      continue;
    }
    out.push(encodeURIComponent(parts[i]));
  }
  return out.join('/');
}

export function buildVaultMediaUrl(pattern, diskPath) {
  if (!diskPath || diskPath === '') {
    return '';
  }
  var encoded = encodeDiskNodePath(diskPath);
  if (pattern && pattern !== '') {
    if (pattern.indexOf(MEDIA_PATH_PLACEHOLDER) !== -1) {
      return pattern.split(MEDIA_PATH_PLACEHOLDER).join(encoded);
    }
  }
  return '';
}

export function buildVaultMediaUrlFromSlug(vaultSlug, diskPath, routerBase) {
  if (!vaultSlug || vaultSlug === '' || !diskPath || diskPath === '') {
    return '';
  }
  var base = routerBase || '';
  if (base !== '/' && base.length > 1 && base.charAt(base.length - 1) === '/') {
    base = base.slice(0, -1);
  }
  var encoded = encodeDiskNodePath(diskPath);
  return base + '/' + encodeURIComponent(vaultSlug) + '/' + encoded + '/media';
}

export function buildVaultFileViewUrlFromSlug(vaultSlug, diskPath, routerBase) {
  if (!vaultSlug || vaultSlug === '' || !diskPath || diskPath === '') {
    return '';
  }
  var base = routerBase || '';
  if (base !== '/' && base.length > 1 && base.charAt(base.length - 1) === '/') {
    base = base.slice(0, -1);
  }
  var encoded = encodeDiskNodePath(diskPath);
  return base + '/' + encodeURIComponent(vaultSlug) + '/' + encoded + '~view';
}

function rewriteVaultMediaAttribute(el, attr, pattern, vaultSlug, routerBase, diskBase) {
  var src = el.getAttribute(attr) || '';
  if (isAbsoluteUrl(src)) {
    return;
  }
  var markdownPath = src.replace(/^\.\//, '').replace(/^\/+/, '');
  el.setAttribute('data-acms-md-markdown-path', markdownPath);
  var diskPath = resolveDiskPathForAsset(src, diskBase);
  if (diskPath === null || diskPath === '') {
    return;
  }
  el.setAttribute('data-acms-md-disk-path', diskPath);
  var url = buildVaultMediaUrl(pattern, diskPath);
  if (url === '' && vaultSlug !== '') {
    url = buildVaultMediaUrlFromSlug(vaultSlug, diskPath, routerBase);
  }
  if (url !== '') {
    el.setAttribute(attr, url);
  }
}

function rewriteVaultFileLinkAttribute(el, attr, vaultSlug, routerBase, diskBase) {
  var src = el.getAttribute(attr) || '';
  if (isAbsoluteUrl(src)) {
    return;
  }
  var markdownPath = src.replace(/^\.\//, '').replace(/^\/+/, '');
  el.setAttribute('data-acms-md-markdown-path', markdownPath);
  var diskPath = resolveDiskPathForAsset(src, diskBase);
  if (diskPath === null || diskPath === '') {
    return;
  }
  el.setAttribute('data-acms-md-disk-path', diskPath);
  var url = buildVaultFileViewUrlFromSlug(vaultSlug, diskPath, routerBase);
  if (url !== '') {
    el.setAttribute(attr, url);
  }
}

export function rewriteMarkdownVaultMedia(host) {
  if (!host) {
    return;
  }
  var pattern = host.getAttribute('data-acms-markdown-media-pattern') || '';
  var vaultSlug = host.getAttribute('data-acms-markdown-vault-slug') || '';
  var routerBase = host.getAttribute('data-acms-markdown-router-base') || '';
  if (pattern === '' && vaultSlug === '') {
    return;
  }
  var diskBase = host.getAttribute('data-acms-markdown-disk-base') || '';
  var images = host.querySelectorAll('.acms-markdown-output img[src]');
  var links = host.querySelectorAll('.acms-markdown-output a[href]');
  var i;
  for (i = 0; i < images.length; i++) {
    rewriteVaultMediaAttribute(images[i], 'src', pattern, vaultSlug, routerBase, diskBase);
  }
  for (i = 0; i < links.length; i++) {
    rewriteVaultFileLinkAttribute(links[i], 'href', vaultSlug, routerBase, diskBase);
  }
}

export { MEDIA_PATH_PLACEHOLDER };