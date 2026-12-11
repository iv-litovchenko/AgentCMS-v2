import { Fancybox } from '@fancyapps/ui';
import '@fancyapps/ui/dist/fancybox/fancybox.css';

export function bindFancybox() {
  Fancybox.bind('[data-fancybox]');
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

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bindFancybox);
} else {
  bindFancybox();
}