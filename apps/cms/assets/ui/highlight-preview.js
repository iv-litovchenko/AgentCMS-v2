import { acmsHighlightCodeBlocks } from './../lib/acms-highlight.js';
import 'highlight.js/styles/github.css';
import './highlight-preview.css';

function runHighlight(root) {
  acmsHighlightCodeBlocks(root);
}

export function acmsHighlightPreview(root) {
  runHighlight(root);
}

function bootHighlightHosts() {
  var hosts = document.querySelectorAll('[data-acms-highlight-preview]:not([data-acms-highlight-lazy])');
  for (var j = 0; j < hosts.length; j++) {
    runHighlight(hosts[j]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootHighlightHosts);
} else {
  bootHighlightHosts();
}