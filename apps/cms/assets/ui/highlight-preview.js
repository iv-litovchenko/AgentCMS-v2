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

function runHighlight(root) {
  if (!root) {
    return;
  }
  var nodes = root.querySelectorAll('pre code[data-highlight-lang]');
  for (var i = 0; i < nodes.length; i++) {
    var block = nodes[i];
    var lang = block.getAttribute('data-highlight-lang');
    if (lang && lang !== '' && lang !== 'plaintext' && hljs.getLanguage(lang)) {
      block.classList.add('language-' + lang);
    }
    hljs.highlightElement(block);
  }
}

export function acmsHighlightPreview(root) {
  runHighlight(root);
}

document.addEventListener('DOMContentLoaded', function () {
  var hosts = document.querySelectorAll('[data-acms-highlight-preview]:not([data-acms-highlight-lazy])');
  for (var j = 0; j < hosts.length; j++) {
    runHighlight(hosts[j]);
  }
});