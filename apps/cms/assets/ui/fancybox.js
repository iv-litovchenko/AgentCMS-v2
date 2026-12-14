import { Fancybox } from '@fancyapps/ui';
import '@fancyapps/ui/dist/fancybox/fancybox.css';

var cmsFancyboxBindOptions = {
  Carousel: {
    infinite: true,
  },
};

export function bindFancybox() {
  if (typeof Fancybox.unbind === 'function') {
    Fancybox.unbind('[data-fancybox]');
  }
  Fancybox.bind('[data-fancybox]', cmsFancyboxBindOptions);
}

export function openFancyboxFromAnchor(el) {
  if (!el || el.tagName !== 'A') {
    return;
  }
  var href = el.getAttribute('href');
  if (!href || href === '') {
    return;
  }
  var group = el.getAttribute('data-fancybox');
  if (group && group !== '' && typeof Fancybox.fromNodes === 'function') {
    var nodes = Array.from(document.querySelectorAll('[data-fancybox="' + group + '"]'));
    var startIndex = 0;
    var i;
    for (i = 0; i < nodes.length; i++) {
      if (nodes[i] === el) {
        startIndex = i;
        break;
      }
    }
    var openOptions = {
      startIndex: startIndex,
    };
    if (cmsFancyboxBindOptions.Carousel) {
      openOptions.Carousel = cmsFancyboxBindOptions.Carousel;
    }
    Fancybox.fromNodes(nodes, openOptions);
    return;
  }
  var caption = el.getAttribute('data-caption');
  if (!caption) {
    caption = el.getAttribute('title');
  }
  if (!caption) {
    caption = '';
  }
  openFancyboxImage(href, caption);
}

export function openFancyboxFromEvent(event) {
  if (!event) {
    return;
  }
  if (!event.defaultPrevented && typeof Fancybox.fromEvent === 'function') {
    Fancybox.fromEvent(event);
    return;
  }
  var el = event.target;
  if (el && el.closest) {
    el = el.closest('[data-fancybox]');
  }
  openFancyboxFromAnchor(el);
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

window.cmsFancybox = {
  bindFancybox: bindFancybox,
  openFancyboxFromAnchor: openFancyboxFromAnchor,
  openFancyboxFromEvent: openFancyboxFromEvent,
  openFancyboxImage: openFancyboxImage,
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', scheduleBindFancybox);
} else {
  scheduleBindFancybox();
}
window.addEventListener('load', scheduleBindFancybox);
document.addEventListener('cms:fancybox-bind', scheduleBindFancybox);