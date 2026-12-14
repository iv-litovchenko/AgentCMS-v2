import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import css from 'highlight.js/lib/languages/css';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import markdown from 'highlight.js/lib/languages/markdown';
import php from 'highlight.js/lib/languages/php';
import python from 'highlight.js/lib/languages/python';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import yaml from 'highlight.js/lib/languages/yaml';
import 'highlight.js/styles/github.css';
import './highlight-preview.css';

hljs.registerLanguage('bash', bash);
hljs.registerLanguage('css', css);
hljs.registerLanguage('javascript', javascript);
hljs.registerLanguage('json', json);
hljs.registerLanguage('markdown', markdown);
hljs.registerLanguage('php', php);
hljs.registerLanguage('python', python);
hljs.registerLanguage('sql', sql);
hljs.registerLanguage('typescript', typescript);
hljs.registerLanguage('xml', xml);
hljs.registerLanguage('yaml', yaml);

function countSourceLines(text) {
  if (typeof text !== 'string' || text === '') {
    return 1;
  }
  var normalized = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n');
  var parts = normalized.split('\n');

  return parts.length;
}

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

function applySyntaxHighlight(block) {
  if (!block || block.dataset.highlighted === 'yes') {
    return;
  }
  var source = block.textContent;
  if (source === null || source === undefined) {
    source = '';
  }
  var lang = block.getAttribute('data-highlight-lang');
  var result = null;
  if (lang && lang !== '' && lang !== 'plaintext' && hljs.getLanguage(lang)) {
    result = hljs.highlight(source, { language: lang, ignoreIllegals: true });
  } else {
    result = hljs.highlightAuto(source);
  }
  if (result !== null) {
    block.innerHTML = result.value;
    block.classList.add('hljs');
    if (result.language && result.language !== '') {
      block.classList.add('language-' + result.language);
    }
    block.dataset.highlighted = 'yes';
  }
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
    applySyntaxHighlight(block);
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