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

function isMermaidCodeBlock(block) {
  var lang = resolveCodeBlockLanguage(block);
  if (lang === 'mermaid') {
    return true;
  }
  return false;
}

function resolveCodeBlockLanguage(block) {
  if (!block) {
    return '';
  }
  var fromData = block.getAttribute('data-highlight-lang');
  if (fromData !== null && fromData !== undefined && fromData !== '') {
    return fromData;
  }
  var className = block.className || '';
  var match = className.match(/\blanguage-([a-z0-9_+#.-]+)\b/i);
  if (match && match[1]) {
    return match[1];
  }
  return '';
}

function applySyntaxHighlight(block) {
  if (!block || block.dataset.highlighted === 'yes') {
    return;
  }
  if (isMermaidCodeBlock(block)) {
    return;
  }
  var source = block.textContent;
  if (source === null || source === undefined) {
    source = '';
  }
  var lang = resolveCodeBlockLanguage(block);
  var result = null;
  if (lang !== '' && lang !== 'plaintext' && hljs.getLanguage(lang)) {
    result = hljs.highlight(source, { language: lang, ignoreIllegals: true });
  } else {
    result = hljs.highlightAuto(source);
  }
  if (result === null) {
    return;
  }
  block.innerHTML = result.value;
  block.classList.add('hljs');
  if (result.language && result.language !== '') {
    block.classList.add('language-' + result.language);
  }
  block.dataset.highlighted = 'yes';
  var pre = block.parentElement;
  if (pre && pre.tagName === 'PRE') {
    pre.classList.add('hljs', 'acms-code-pre');
  }
}

export function acmsHighlightCodeBlocks(root) {
  if (!root) {
    return;
  }
  var nodes = root.querySelectorAll('pre code');
  var i;
  for (i = 0; i < nodes.length; i++) {
    applySyntaxHighlight(nodes[i]);
  }
}

export function countSourceLines(text) {
  if (typeof text !== 'string' || text === '') {
    return 1;
  }
  var normalized = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n');
  var parts = normalized.split('\n');

  return parts.length;
}

export function applySyntaxHighlightBlock(block) {
  applySyntaxHighlight(block);
}

export function resolveHighlightLang(block) {
  return resolveCodeBlockLanguage(block);
}