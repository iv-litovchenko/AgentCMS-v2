var DEFAULT_BASE_URL = 'https://localhost:8443';
var input = document.getElementById('cms-base');
var saved = document.getElementById('saved');

chrome.storage.sync.get({ cmsBaseUrl: DEFAULT_BASE_URL }, function (items) {
  input.value = items.cmsBaseUrl;
});

input.addEventListener('change', function () {
  var value = input.value.trim();
  if (value === '') {
    value = DEFAULT_BASE_URL;
    input.value = value;
  }
  chrome.storage.sync.set({ cmsBaseUrl: value }, function () {
    saved.style.visibility = 'visible';
    window.setTimeout(function () {
      saved.style.visibility = 'hidden';
    }, 1500);
  });
});