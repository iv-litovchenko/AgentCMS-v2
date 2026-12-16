function trimString(value) {
  if (typeof value !== 'string') {
    return '';
  }
  return value.trim();
}

function isIpv4Host(host) {
  var h = trimString(host);
  if (h === '') {
    return false;
  }
  var parts = h.split('.');
  if (parts.length !== 4) {
    return false;
  }
  var i;
  for (i = 0; i < parts.length; i++) {
    var part = parts[i];
    if (part === '' || !/^\d{1,3}$/.test(part)) {
      return false;
    }
    var n = parseInt(part, 10);
    if (n < 0 || n > 255) {
      return false;
    }
  }
  return true;
}

function hasSingleAtSign(value) {
  var text = trimString(value);
  if (text === '') {
    return -1;
  }
  var at = text.indexOf('@');
  if (at <= 0) {
    return -1;
  }
  if (text.indexOf('@', at + 1) !== -1) {
    return -1;
  }
  return at;
}

export function isPlausibleEmailAddress(addr) {
  var at = hasSingleAtSign(addr);
  if (at === -1) {
    return false;
  }
  var a = trimString(addr);
  var domain = a.slice(at + 1);
  if (domain === '') {
    return false;
  }
  if (domain.charAt(0) === '[') {
    return false;
  }
  if (isIpv4Host(domain)) {
    return false;
  }
  if (domain.indexOf('.') === -1) {
    return false;
  }
  var labels = domain.split('.');
  var tld = labels[labels.length - 1];
  if (tld.length < 2) {
    return false;
  }
  var i;
  for (i = 0; i < tld.length; i++) {
    var ch = tld.charAt(i);
    var lower = ch >= 'a' && ch <= 'z';
    var upper = ch >= 'A' && ch <= 'Z';
    if (!lower && !upper) {
      return false;
    }
  }
  return true;
}

export function emailFromMailtoHref(href) {
  if (!href || href === '') {
    return '';
  }
  if (href.indexOf('mailto:') !== 0) {
    return '';
  }
  var raw = href.slice('mailto:'.length);
  var q = raw.indexOf('?');
  if (q !== -1) {
    raw = raw.slice(0, q);
  }
  try {
    raw = decodeURIComponent(raw);
  } catch (error) {
    raw = raw;
  }
  return trimString(raw);
}