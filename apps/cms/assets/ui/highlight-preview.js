import {
  acmsHighlightCodeBlocks,
  applySyntaxHighlightBlock,
  countSourceLines,
} from './../lib/acms-highlight.js';
import 'highlight.js/styles/github.css';
import './highlight-preview.css';

function fillLineGutter(gutter, lineCount) {
  if (!gutter || lineCount < 1) {
    return;
  }
  var lines = [];
  var n = 0;
  while (n < lineCount) {
    n = n + 1;
    lines.push(String(n));
  }
  gutter.textContent = lines.join('\n');
}

function resolveLineGutter(block, root) {
  var pre = block.parentElement;
  if (pre && pre.parentElement) {
    var inRow = pre.parentElement.querySelector('[data-acms-code-line-gutter]');
    if (inRow) {
      return inRow;
    }
  }
  if (root) {
    return root.querySelector('[data-acms-code-line-gutter]');
  }

  return null;
}

function runHighlight(root) {
  if (!root) {
    return;
  }
  var nodes = root.querySelectorAll('pre code[data-highlight-lang]');
  for (var i = 0; i < nodes.length; i++) {
    var block = nodes[i];
    var lineCount = countSourceLines(block.textContent);
    fillLineGutter(resolveLineGutter(block, root), lineCount);
    applySyntaxHighlightBlock(block);
  }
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