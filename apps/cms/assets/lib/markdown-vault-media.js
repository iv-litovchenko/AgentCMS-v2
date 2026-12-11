var MEDIA_PATH_PLACEHOLDER = '__ACMS_MD_MEDIA_PATH__';

var STORAGE_PREFIXES = ['0--storage/', '0-storage/', 'awn-storage/'];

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

function isStorageRelativePath(path) {
  var i;
  for (i = 0; i < STORAGE_PREFIXES.length; i++) {
    if (path.indexOf(STORAGE_PREFIXES[i]) === 0) {
      return true;
    }
  }
  return false;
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
    return joinDiskPath(baseDir, path);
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
  var i;
  for (i = 0; i < images.length; i++) {
    var img = images[i];
    var src = img.getAttribute('src') || '';
    if (isAbsoluteUrl(src)) {
      continue;
    }
    var markdownPath = src.replace(/^\.\//, '').replace(/^\/+/, '');
    img.setAttribute('data-acms-md-markdown-path', markdownPath);
    var diskPath = resolveDiskPathForAsset(src, diskBase);
    if (diskPath === null || diskPath === '') {
      continue;
    }
    img.setAttribute('data-acms-md-disk-path', diskPath);
    var url = buildVaultMediaUrl(pattern, diskPath);
    if (url === '' && vaultSlug !== '') {
      url = buildVaultMediaUrlFromSlug(vaultSlug, diskPath, routerBase);
    }
    if (url !== '') {
      img.setAttribute('src', url);
    }
  }
}

export { MEDIA_PATH_PLACEHOLDER };