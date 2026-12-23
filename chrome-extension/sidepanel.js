var DEFAULT_BASE_URL = 'https://localhost:8443';
var HEALTH_TIMEOUT_MS = 2200;
var CAPTURE_PATH = '/m/capture';

function normalizeBaseUrl(raw) {
  var value = (raw || '').trim();
  if (value === '') {
    value = DEFAULT_BASE_URL;
  }
  while (value.length > 0 && value.charAt(value.length - 1) === '/') {
    value = value.slice(0, value.length - 1);
  }
  return value;
}

function fetchWithTimeout(url, timeoutMs) {
  var controller = new AbortController();
  var timer = window.setTimeout(function () {
    controller.abort();
  }, timeoutMs);

  return fetch(url, {
    method: 'GET',
    credentials: 'omit',
    signal: controller.signal,
  }).then(function (response) {
    window.clearTimeout(timer);
    return response;
  }).catch(function (err) {
    window.clearTimeout(timer);
    throw err;
  });
}

function isCmsReachable(baseUrl) {
  return fetchWithTimeout(baseUrl + '/health', HEALTH_TIMEOUT_MS).then(function (response) {
    return response.ok;
  }).catch(function () {
    return false;
  });
}

function loadPanel() {
  chrome.storage.sync.get({ cmsBaseUrl: DEFAULT_BASE_URL }, function (items) {
    var baseUrl = normalizeBaseUrl(items.cmsBaseUrl);
    var captureFrame = document.getElementById('capture-frame');
    var stubFrame = document.getElementById('stub-frame');
    if (!captureFrame || !stubFrame) {
      return;
    }

    isCmsReachable(baseUrl).then(function (ok) {
      if (ok) {
        captureFrame.src = baseUrl + CAPTURE_PATH;
        captureFrame.hidden = false;
        stubFrame.hidden = true;
        return;
      }

      captureFrame.hidden = true;
      stubFrame.hidden = false;
      if (!stubFrame.src || stubFrame.src.indexOf('offline-stub.html') === -1) {
        stubFrame.src = chrome.runtime.getURL('offline-stub.html');
      }
    });
  });
}

window.addEventListener('message', function (event) {
  var data = event.data;
  if (!data || data.type !== 'agent-cms-capture-retry') {
    return;
  }
  loadPanel();
});

loadPanel();