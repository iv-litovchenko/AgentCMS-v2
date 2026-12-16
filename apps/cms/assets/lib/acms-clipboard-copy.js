export var ACMS_CLIPBOARD_ICON_SVG =
  '<svg class="acms-code-block__copy-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">'
  + '<path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.118A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184"/>'
  + '</svg>';

export function acmsCopyTextToClipboard(text) {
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

export function acmsFlashCopyButton(btn, defaultTitle, message) {
  if (!btn) {
    return;
  }
  var prev = btn.getAttribute('title') || defaultTitle;
  btn.setAttribute('title', message);
  window.setTimeout(function () {
    btn.setAttribute('title', prev);
  }, 1400);
}