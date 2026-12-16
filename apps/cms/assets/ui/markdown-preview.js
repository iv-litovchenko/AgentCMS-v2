import './../styles/markdown-preview.css';
import 'highlight.js/styles/github.css';
import { acmsHighlightCodeBlocks } from './../lib/acms-highlight.js';
import { acmsRenderMermaidBlocks } from './../lib/acms-mermaid.js';
import { renderAcmsMarkdownToHtml } from './../lib/acms-markdown-it.js';
import { rewriteMarkdownVaultMedia } from './../lib/markdown-vault-media.js';
import { enhanceMarkdownPreviewLinks } from './../lib/markdown-preview-links.js';
import { initMarkdownPreviewImages } from './../lib/markdown-preview-images.js';

export { renderAcmsMarkdownToHtml as renderMarkdownToHtml } from './../lib/acms-markdown-it.js';

function wrapMarkdownOutputTables(outEl) {
  if (!outEl) {
    return;
  }
  var tables = outEl.querySelectorAll('table');
  var i;
  for (i = 0; i < tables.length; i++) {
    var table = tables[i];
    var parent = table.parentElement;
    if (parent && parent.classList.contains('acms-md-table-scroll')) {
      continue;
    }
    var wrap = document.createElement('div');
    wrap.className = 'acms-md-table-scroll';
    if (table.parentNode) {
      table.parentNode.insertBefore(wrap, table);
      wrap.appendChild(table);
    }
  }
}

function readMarkdownSourceEl(sourceEl) {
  if (!sourceEl) {
    return '';
  }
  if (sourceEl.tagName === 'TEXTAREA') {
    return sourceEl.value || '';
  }
  if (sourceEl.tagName === 'TEMPLATE') {
    if (sourceEl.content) {
      return sourceEl.content.textContent || '';
    }
    return sourceEl.textContent || '';
  }
  return sourceEl.textContent || '';
}

export function initMarkdownRenderHost(host) {
  if (!host || host.getAttribute('data-acms-markdown-ready') === '1') {
    return;
  }
  var sourceEl = host.querySelector('.acms-markdown-source');
  var outEl = host.querySelector('.acms-markdown-output');
  if (!sourceEl || !outEl) {
    return;
  }
  var raw = readMarkdownSourceEl(sourceEl);
  try {
    outEl.innerHTML = renderAcmsMarkdownToHtml(raw);
    wrapMarkdownOutputTables(outEl);
    acmsRenderMermaidBlocks(outEl)
      .then(function () {
        acmsHighlightCodeBlocks(outEl);
        rewriteMarkdownVaultMedia(host);
        enhanceMarkdownPreviewLinks(host);
        initMarkdownPreviewImages(host);
        host.setAttribute('data-acms-markdown-ready', '1');
      })
      .catch(function (mermaidError) {
        acmsHighlightCodeBlocks(outEl);
        rewriteMarkdownVaultMedia(host);
        enhanceMarkdownPreviewLinks(host);
        initMarkdownPreviewImages(host);
        host.setAttribute('data-acms-markdown-ready', '1');
        if (typeof console !== 'undefined' && console.error) {
          console.error('acms mermaid preview', mermaidError);
        }
      });
  } catch (error) {
    host.setAttribute('data-acms-markdown-ready', 'error');
    outEl.innerHTML = '';
    var message = document.createElement('p');
    message.className = 'text-sm text-red-700';
    message.textContent = 'Ошибка рендера markdown.';
    outEl.appendChild(message);
    if (typeof console !== 'undefined' && console.error) {
      console.error('acms markdown preview', error);
    }
  }
}

function initAllMarkdownRenders() {
  var hosts = document.querySelectorAll('[data-acms-markdown-render]:not([data-acms-markdown-lazy])');
  for (var i = 0; i < hosts.length; i++) {
    initMarkdownRenderHost(hosts[i]);
  }
}

function bootMarkdownPreview() {
  initAllMarkdownRenders();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootMarkdownPreview);
} else {
  bootMarkdownPreview();
}