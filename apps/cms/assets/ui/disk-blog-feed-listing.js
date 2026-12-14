var PANEL_SELECTOR = '[data-disk-listing-panel]';
var LIST_SELECTOR = '[data-acms-blog-feed-list]';
var ITEM_SELECTOR = '[data-acms-blog-feed-item]';
var FILTER_SELECTOR = '[data-acms-blog-feed-filter]';
var SORT_BTN_SELECTOR = '.acms-blog-feed-sort-btn';
var EMPTY_FILTER_SELECTOR = '[data-acms-blog-feed-empty-filter]';

function normalizeText(value) {
  if (typeof value !== 'string') {
    return '';
  }
  return value.trim().toLowerCase();
}

function parseSortTs(node) {
  var raw = node.getAttribute('data-sort-ts');
  if (raw === null || raw === '') {
    return 0;
  }
  var n = parseInt(raw, 10);
  if (isNaN(n)) {
    return 0;
  }
  return n;
}

function parseAcmsId(node) {
  var raw = node.getAttribute('data-acms-id');
  if (raw === null || raw === '') {
    return 0;
  }
  var n = parseInt(raw, 10);
  if (isNaN(n)) {
    return 0;
  }
  return n;
}

function parseTitleKey(node) {
  var raw = node.getAttribute('data-title-key');
  if (raw === null) {
    return '';
  }
  return normalizeText(raw);
}

function compareItems(a, b, mode) {
  if (mode === 'date-asc') {
    var tsA = parseSortTs(a);
    var tsB = parseSortTs(b);
    if (tsA === tsB) {
      return parseTitleKey(a).localeCompare(parseTitleKey(b), 'ru');
    }
    return tsA - tsB;
  }
  if (mode === 'date-desc') {
    var tsDescA = parseSortTs(a);
    var tsDescB = parseSortTs(b);
    if (tsDescA === tsDescB) {
      return parseTitleKey(a).localeCompare(parseTitleKey(b), 'ru');
    }
    return tsDescB - tsDescA;
  }
  if (mode === 'id-asc') {
    var idA = parseAcmsId(a);
    var idB = parseAcmsId(b);
    if (idA === idB) {
      return parseTitleKey(a).localeCompare(parseTitleKey(b), 'ru');
    }
    return idA - idB;
  }
  if (mode === 'id-desc') {
    var idDescA = parseAcmsId(a);
    var idDescB = parseAcmsId(b);
    if (idDescA === idDescB) {
      return parseTitleKey(a).localeCompare(parseTitleKey(b), 'ru');
    }
    return idDescB - idDescA;
  }
  if (mode === 'name-desc') {
    return parseTitleKey(b).localeCompare(parseTitleKey(a), 'ru');
  }
  return parseTitleKey(a).localeCompare(parseTitleKey(b), 'ru');
}

function setActiveSortButton(panel, mode) {
  var buttons = panel.querySelectorAll(SORT_BTN_SELECTOR);
  var i;
  for (i = 0; i < buttons.length; i = i + 1) {
    var btn = buttons[i];
    var active = false;
    if (btn.getAttribute('data-acms-blog-feed-sort') === mode) {
      active = true;
    }
    btn.classList.remove('border-zinc-300', 'bg-zinc-100', 'text-zinc-900');
    btn.classList.remove('border-zinc-200', 'text-zinc-600');
    if (active) {
      btn.classList.add('border-zinc-300', 'bg-zinc-100', 'text-zinc-900');
    } else {
      btn.classList.add('border-zinc-200', 'text-zinc-600');
    }
  }
}

function itemMatchesFilter(node, filterText) {
  if (filterText === '') {
    return true;
  }
  var titleKey = parseTitleKey(node);
  if (titleKey.indexOf(filterText) !== -1) {
    return true;
  }
  var idRaw = node.getAttribute('data-acms-id');
  if (idRaw !== null && idRaw !== '' && idRaw.indexOf(filterText) !== -1) {
    return true;
  }
  return false;
}

function applyBlogFeedListing(panel) {
  var list = panel.querySelector(LIST_SELECTOR);
  if (list === null) {
    return;
  }
  var filterInput = panel.querySelector(FILTER_SELECTOR);
  var filterText = '';
  if (filterInput !== null && typeof filterInput.value === 'string') {
    filterText = normalizeText(filterInput.value);
  }
  var sortMode = 'date-desc';
  if (panel.hasAttribute('data-acms-blog-feed-sort')) {
    sortMode = panel.getAttribute('data-acms-blog-feed-sort');
  }
  if (sortMode === null || sortMode === '') {
    sortMode = 'date-desc';
  }

  var items = list.querySelectorAll(ITEM_SELECTOR);
  var visible = [];
  var i;
  for (i = 0; i < items.length; i = i + 1) {
    var node = items[i];
    var show = itemMatchesFilter(node, filterText);
    if (show) {
      visible.push(node);
      node.classList.remove('hidden');
    } else {
      node.classList.add('hidden');
    }
  }

  visible.sort(function (a, b) {
    return compareItems(a, b, sortMode);
  });

  for (i = 0; i < visible.length; i = i + 1) {
    list.appendChild(visible[i]);
  }

  var emptyEl = panel.querySelector(EMPTY_FILTER_SELECTOR);
  if (emptyEl !== null) {
    if (visible.length === 0 && filterText !== '') {
      emptyEl.classList.remove('hidden');
    } else {
      emptyEl.classList.add('hidden');
    }
  }
}

function initBlogFeedListingPanel(panel) {
  if (panel === null) {
    return;
  }
  var list = panel.querySelector(LIST_SELECTOR);
  if (list === null) {
    return;
  }
  if (!panel.hasAttribute('data-acms-blog-feed-sort')) {
    panel.setAttribute('data-acms-blog-feed-sort', 'date-desc');
  }
  setActiveSortButton(panel, panel.getAttribute('data-acms-blog-feed-sort'));

  var filterInput = panel.querySelector(FILTER_SELECTOR);
  if (filterInput !== null) {
    filterInput.addEventListener('input', function () {
      applyBlogFeedListing(panel);
    });
  }

  var sortButtons = panel.querySelectorAll(SORT_BTN_SELECTOR);
  var bi;
  for (bi = 0; bi < sortButtons.length; bi = bi + 1) {
    sortButtons[bi].addEventListener('click', function () {
      var mode = this.getAttribute('data-acms-blog-feed-sort');
      if (mode === null || mode === '') {
        return;
      }
      panel.setAttribute('data-acms-blog-feed-sort', mode);
      setActiveSortButton(panel, mode);
      applyBlogFeedListing(panel);
    });
  }

  applyBlogFeedListing(panel);
}

function initAllBlogFeedListings() {
  var panels = document.querySelectorAll(PANEL_SELECTOR);
  var i;
  for (i = 0; i < panels.length; i = i + 1) {
    initBlogFeedListingPanel(panels[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initAllBlogFeedListings);
} else {
  initAllBlogFeedListings();
}