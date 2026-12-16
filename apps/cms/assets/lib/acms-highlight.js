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

function formatLanguageLabel(lang) {
  var key = '';
  if (lang) {
    key = lang.toLowerCase();
  }
  if (key === '' || key === 'plaintext') {
    return '';
  }
  if (key === 'php') {
    return 'PHP';
  }
  if (key === 'js' || key === 'javascript') {
    return 'JavaScript';
  }
  if (key === 'ts' || key === 'typescript') {
    return 'TypeScript';
  }
  if (key === 'bash' || key === 'sh' || key === 'shell') {
    return 'Bash';
  }
  if (key === 'yml') {
    return 'YAML';
  }
  if (key === 'md' || key === 'markdown') {
    return 'Markdown';
  }
  if (key === 'html' || key === 'xml') {
    return 'HTML';
  }
  if (key === 'css') {
    return 'CSS';
  }
  if (key === 'json') {
    return 'JSON';
  }
  if (key === 'sql') {
    return 'SQL';
  }
  if (key === 'python' || key === 'py') {
    return 'Python';
  }
  var first = key.charAt(0).toUpperCase();
  var rest = key.slice(1);
  return first + rest;
}

function ensureCodeBlockLangBar(outer, linesRow, displayLang) {
  if (!outer || !linesRow) {
    return;
  }
  var label = formatLanguageLabel(displayLang);
  var bar = outer.querySelector('.acms-code-block__lang');
  if (label === '') {
    if (bar && bar.parentNode) {
      bar.parentNode.removeChild(bar);
    }
    return;
  }
  if (!bar) {
    bar = document.createElement('div');
    bar.className = 'acms-code-block__lang';
    var span = document.createElement('span');
    span.className = 'acms-code-block__lang-text';
    bar.appendChild(span);
    outer.insertBefore(bar, linesRow);
  }
  var textEl = bar.querySelector('.acms-code-block__lang-text');
  if (textEl) {
    textEl.textContent = label;
  }
}

function ensureCodeBlockChrome(pre, sourceText, displayLang) {
  if (!pre || pre.tagName !== 'PRE') {
    return;
  }
  var gutter = null;
  var linesRow = null;
  var outer = null;
  var parent = pre.parentElement;
  if (parent && parent.classList.contains('acms-code-with-lines')) {
    linesRow = parent;
    gutter = linesRow.querySelector('[data-acms-code-line-gutter]');
    if (linesRow.parentElement && linesRow.parentElement.classList.contains('acms-code-block')) {
      outer = linesRow.parentElement;
    }
  } else if (pre.parentNode) {
    linesRow = document.createElement('div');
    linesRow.className = 'acms-code-with-lines';
    gutter = document.createElement('div');
    gutter.className = 'acms-code-line-gutter';
    gutter.setAttribute('data-acms-code-line-gutter', '');
    gutter.setAttribute('aria-hidden', 'true');
    pre.parentNode.insertBefore(linesRow, pre);
    linesRow.appendChild(gutter);
    linesRow.appendChild(pre);
  }
  if (linesRow && !outer && linesRow.parentNode) {
    outer = document.createElement('div');
    outer.className = 'acms-code-block';
    linesRow.parentNode.insertBefore(outer, linesRow);
    outer.appendChild(linesRow);
  }
  ensureCodeBlockLangBar(outer, linesRow, displayLang);
  var lineCount = countSourceLines(sourceText);
  fillLineGutter(gutter, lineCount);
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
  var displayLang = lang;
  if (displayLang === '' && result.language && result.language !== '') {
    displayLang = result.language;
  }
  block.innerHTML = result.value;
  block.classList.add('hljs');
  if (result.language && result.language !== '') {
    block.classList.add('language-' + result.language);
  }
  block.dataset.highlighted = 'yes';
  var pre = block.parentElement;
  if (pre && pre.tagName === 'PRE') {
    ensureCodeBlockChrome(pre, source, displayLang);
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