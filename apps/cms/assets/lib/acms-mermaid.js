import mermaid from 'mermaid';

var mermaidInitialized = false;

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
    var diagram = document.createElement('div');
    diagram.className = 'acms-mermaid-diagram mermaid';
    diagram.textContent = source;
    if (pre.parentNode) {
      pre.parentNode.replaceChild(diagram, pre);
    }
    nodes.push(diagram);
  }
  if (nodes.length === 0) {
    return Promise.resolve();
  }
  return mermaid.run({
    nodes: nodes,
    suppressErrors: true,
  });
}