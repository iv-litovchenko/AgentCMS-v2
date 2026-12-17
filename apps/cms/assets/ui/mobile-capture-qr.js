import QRCode from 'qrcode';

function paintCanvas(canvas, url) {
  if (!canvas || !url) {
    return;
  }
  QRCode.toCanvas(canvas, url, {
    width: 128,
    margin: 1,
    color: {
      dark: '#18181b',
      light: '#ffffff',
    },
  }).catch(function () {
  });
}

function init() {
  var nodes = document.querySelectorAll('[data-mobile-capture-qr-url]');
  for (var i = 0; i < nodes.length; i++) {
    var wrap = nodes[i];
    var url = wrap.getAttribute('data-mobile-capture-qr-url');
    var canvas = wrap.querySelector('canvas[data-mobile-capture-qr-canvas]');
    paintCanvas(canvas, url);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}