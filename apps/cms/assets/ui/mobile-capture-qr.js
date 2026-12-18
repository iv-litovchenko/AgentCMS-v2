import QRCode from 'qrcode';

function paintCanvas(canvas, url) {
  if (!canvas || !url) {
    return;
  }
  var size = 112;

  QRCode.toCanvas(canvas, url, {
    width: size,
    margin: 1,
    color: {
      dark: '#18181b',
      light: '#ffffff',
    },
  }).catch(function () {
  });
}

function copyCliCommand(button) {
  var wrap = button.closest('[data-mobile-capture-qr-url]');
  if (!wrap) {
    return;
  }
  var commandNode = wrap.querySelector('[data-mobile-capture-cli-command]');
  if (!commandNode) {
    return;
  }
  var text = commandNode.textContent;
  if (!text) {
    return;
  }
  var trimmed = text.replace(/^\s+|\s+$/g, '');
  if (!trimmed) {
    return;
  }

  var labelDefault = 'Скопировать команду';
  var labelDone = 'Скопировано';

  function flashDone() {
    button.textContent = labelDone;
    window.setTimeout(function () {
      button.textContent = labelDefault;
    }, 2000);
  }

  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(trimmed).then(flashDone).catch(function () {
    });
    return;
  }

  var area = document.createElement('textarea');
  area.value = trimmed;
  area.setAttribute('readonly', 'readonly');
  area.style.position = 'fixed';
  area.style.left = '-9999px';
  document.body.appendChild(area);
  area.select();
  try {
    document.execCommand('copy');
    flashDone();
  } catch (e) {
  }
  document.body.removeChild(area);
}

function init() {
  var nodes = document.querySelectorAll('[data-mobile-capture-qr-url]');
  for (var i = 0; i < nodes.length; i++) {
    var wrap = nodes[i];
    var url = wrap.getAttribute('data-mobile-capture-qr-url');
    var canvas = wrap.querySelector('canvas[data-mobile-capture-qr-canvas]');
    paintCanvas(canvas, url);

    var copyButton = wrap.querySelector('[data-mobile-capture-copy-cli]');
    if (copyButton) {
      copyButton.addEventListener('click', function (event) {
        copyCliCommand(event.currentTarget);
      });
    }
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}