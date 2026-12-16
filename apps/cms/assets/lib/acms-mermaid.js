import mermaid from 'mermaid';
import {
  ACMS_CLIPBOARD_ICON_SVG,
  acmsCopyTextToClipboard,
  acmsFlashCopyButton,
} from './acms-clipboard-copy.js';

var MERMAID_COPY_TITLE = 'Скопировать исходник Mermaid';

var mermaidInitialized = false;
var MERMAID_ZOOM_MIN = 0.5;
var MERMAID_ZOOM_MAX = 2;
var MERMAID_ZOOM_STEP = 0.25;

function ensureMermaidInitialized() {
  if (mermaidInitialized) {
    return;
  }
  mermaid.initialize({
    startOnLoad: false,
    theme: 'neutral',
    securityLevel: 'strict',
    fontFamily: 'ui-sans-serif, system-ui, sans-serif',
  });
  mermaidInitialized = true;
}

function firstNonEmptyLine(source) {
  var parts = (source || '').split('\n');
  var i;
  for (i = 0; i < parts.length; i++) {
    var trimmed = parts[i].trim();
    if (trimmed !== '') {
      return trimmed;
    }
  }
  return '';
}

function detectMermaidDiagramLabel(source) {
  var line = firstNonEmptyLine(source);
  if (line === '') {
    return 'Mermaid';
  }
  var lower = line.toLowerCase();
  if (lower.indexOf('flowchart') === 0 || lower.indexOf('graph') === 0) {
    return 'Mermaid · Flowchart';
  }
  if (lower.indexOf('sequencediagram') === 0) {
    return 'Mermaid · Sequence';
  }
  if (lower.indexOf('classdiagram') === 0) {
    return 'Mermaid · Class';
  }
  if (lower.indexOf('statediagram') === 0) {
    return 'Mermaid · State';
  }
  if (lower.indexOf('erdiagram') === 0) {
    return 'Mermaid · ER';
  }
  if (lower.indexOf('gantt') === 0) {
    return 'Mermaid · Gantt';
  }
  if (lower.indexOf('pie') === 0) {
    return 'Mermaid · Pie';
  }
  if (lower.indexOf('mindmap') === 0) {
    return 'Mermaid · Mindmap';
  }
  if (lower.indexOf('timeline') === 0) {
    return 'Mermaid · Timeline';
  }
  if (lower.indexOf('gitgraph') === 0) {
    return 'Mermaid · Git';
  }
  if (lower.indexOf('journey') === 0) {
    return 'Mermaid · Journey';
  }
  return 'Mermaid';
}

function readMermaidSourceFromBlock(shell) {
  if (!shell) {
    return '';
  }
  var holder = shell.querySelector('.acms-mermaid-source');
  if (holder) {
    return holder.textContent || '';
  }
  return '';
}

function createMermaidCopyButton(shell) {
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'acms-code-block__copy';
  btn.setAttribute('data-acms-mermaid-copy', '');
  btn.setAttribute('title', MERMAID_COPY_TITLE);
  btn.setAttribute('aria-label', MERMAID_COPY_TITLE);
  btn.innerHTML = ACMS_CLIPBOARD_ICON_SVG;
  btn.addEventListener('click', function (event) {
    event.preventDefault();
    event.stopPropagation();
    var text = readMermaidSourceFromBlock(shell);
    if (text === '') {
      acmsFlashCopyButton(btn, MERMAID_COPY_TITLE, 'Пусто');
      return;
    }
    acmsCopyTextToClipboard(text).then(function () {
      acmsFlashCopyButton(btn, MERMAID_COPY_TITLE, 'Скопировано');
    }).catch(function () {
      acmsFlashCopyButton(btn, MERMAID_COPY_TITLE, 'Не удалось');
    });
  });
  return btn;
}

function ensureMermaidCopyButton(shell) {
  if (!shell) {
    return;
  }
  var langBar = shell.querySelector('.acms-mermaid-block__lang');
  if (!langBar) {
    return;
  }
  if (langBar.querySelector('[data-acms-mermaid-copy]')) {
    return;
  }
  var zoomBar = langBar.querySelector('.acms-mermaid-block__zoom');
  var tools = langBar.querySelector('.acms-mermaid-block__tools');
  if (!tools) {
    tools = document.createElement('div');
    tools.className = 'acms-mermaid-block__tools';
    if (zoomBar) {
      langBar.appendChild(tools);
      tools.appendChild(createMermaidCopyButton(shell));
      tools.appendChild(zoomBar);
    } else {
      langBar.appendChild(tools);
      tools.appendChild(createMermaidCopyButton(shell));
    }
    return;
  }
  tools.insertBefore(createMermaidCopyButton(shell), tools.firstChild);
}

function createZoomButton(action, label) {
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'acms-mermaid-block__zoom-btn';
  btn.setAttribute('data-acms-mermaid-zoom', action);
  btn.textContent = label;
  return btn;
}

function buildMermaidBlockShell(source) {
  var shell = document.createElement('div');
  shell.className = 'acms-mermaid-block';

  var langBar = document.createElement('div');
  langBar.className = 'acms-mermaid-block__lang';

  var label = document.createElement('span');
  label.className = 'acms-mermaid-block__lang-text';
  label.textContent = detectMermaidDiagramLabel(source);

  var sourceStore = document.createElement('template');
  sourceStore.className = 'acms-mermaid-source';
  sourceStore.textContent = source;

  var zoomBar = document.createElement('div');
  zoomBar.className = 'acms-mermaid-block__zoom';
  zoomBar.appendChild(createZoomButton('out', '−'));
  zoomBar.appendChild(createZoomButton('reset', '100%'));
  zoomBar.appendChild(createZoomButton('in', '+'));

  var tools = document.createElement('div');
  tools.className = 'acms-mermaid-block__tools';
  tools.appendChild(createMermaidCopyButton(shell));
  tools.appendChild(zoomBar);

  langBar.appendChild(label);
  langBar.appendChild(tools);

  var stage = document.createElement('div');
  stage.className = 'acms-mermaid-block__stage';

  var zoomHost = document.createElement('div');
  zoomHost.className = 'acms-mermaid-diagram__zoom-host';

  var diagram = document.createElement('div');
  diagram.className = 'acms-mermaid-diagram mermaid';
  diagram.textContent = source;

  zoomHost.appendChild(diagram);
  stage.appendChild(zoomHost);
  shell.appendChild(sourceStore);
  shell.appendChild(langBar);
  shell.appendChild(stage);

  return {
    shell: shell,
    diagram: diagram,
    zoomHost: zoomHost,
  };
}

function formatZoomPercent(scale) {
  var value = Math.round(scale * 100);
  return String(value) + '%';
}

function applyMermaidZoomState(block, scale) {
  var zoomHost = block.querySelector('.acms-mermaid-diagram__zoom-host');
  var resetBtn = block.querySelector('[data-acms-mermaid-zoom="reset"]');
  if (zoomHost) {
    zoomHost.style.transform = 'scale(' + scale + ')';
  }
  if (resetBtn) {
    resetBtn.textContent = formatZoomPercent(scale);
  }
  block.dataset.acmsMermaidZoom = String(scale);
}

function initMermaidZoom(block) {
  if (!block || block.getAttribute('data-acms-mermaid-zoom-ready') === '1') {
    return;
  }
  var scale = 1;
  block.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.getAttribute) {
      return;
    }
    var action = target.getAttribute('data-acms-mermaid-zoom');
    if (action === null || action === '') {
      return;
    }
    if (action === 'in') {
      scale = scale + MERMAID_ZOOM_STEP;
      if (scale > MERMAID_ZOOM_MAX) {
        scale = MERMAID_ZOOM_MAX;
      }
    } else if (action === 'out') {
      scale = scale - MERMAID_ZOOM_STEP;
      if (scale < MERMAID_ZOOM_MIN) {
        scale = MERMAID_ZOOM_MIN;
      }
    } else if (action === 'reset') {
      scale = 1;
    } else {
      return;
    }
    event.preventDefault();
    applyMermaidZoomState(block, scale);
  });
  applyMermaidZoomState(block, scale);
  block.setAttribute('data-acms-mermaid-zoom-ready', '1');
}

function initMermaidZoomBlocks(root) {
  if (!root) {
    return;
  }
  var blocks = root.querySelectorAll('.acms-mermaid-block');
  var i;
  for (i = 0; i < blocks.length; i++) {
    ensureMermaidCopyButton(blocks[i]);
    initMermaidZoom(blocks[i]);
  }
}

export function acmsRenderMermaidBlocks(root) {
  if (!root) {
    return Promise.resolve();
  }
  ensureMermaidInitialized();
  var blocks = root.querySelectorAll('pre code.language-mermaid');
  var nodes = [];
  var i;
  for (i = 0; i < blocks.length; i++) {
    var block = blocks[i];
    var pre = block.parentElement;
    if (!pre || pre.tagName !== 'PRE') {
      continue;
    }
    var source = block.textContent;
    if (source === null || source === undefined) {
      source = '';
    }
    var built = buildMermaidBlockShell(source);
    if (pre.parentNode) {
      pre.parentNode.replaceChild(built.shell, pre);
    }
    nodes.push(built.diagram);
  }
  if (nodes.length === 0) {
    return Promise.resolve();
  }
  return mermaid
    .run({
      nodes: nodes,
      suppressErrors: true,
    })
    .then(function () {
      initMermaidZoomBlocks(root);
    });
}