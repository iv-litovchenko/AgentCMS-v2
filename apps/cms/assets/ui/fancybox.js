import { Fancybox } from '@fancyapps/ui';
import '@fancyapps/ui/dist/fancybox/fancybox.css';

export function bindFancybox() {
  if (typeof Fancybox.unbind === 'function') {
    Fancybox.unbind('[data-fancybox]');
  }
  Fancybox.bind(document, '[data-fancybox]');
}

export function openFancyboxImage(src, caption) {
  if (!src || src === '') {
    return;
  }
  var cap = caption;
  if (!cap) {
    cap = '';
  }
  Fancybox.show([
    {
      src: src,
      type: 'image',
      caption: cap,
    },
  ]);
}

function scheduleBindFancybox() {
  bindFancybox();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', scheduleBindFancybox);
} else {
  scheduleBindFancybox();
}
window.addEventListener('load', scheduleBindFancybox);
document.addEventListener('cms:fancybox-bind', scheduleBindFancybox);