document.getElementById('retry').addEventListener('click', function () {
  if (window.parent && window.parent !== window) {
    window.parent.postMessage({ type: 'agent-cms-capture-retry' }, '*');
  }
});