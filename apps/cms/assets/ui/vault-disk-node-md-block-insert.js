var INSERT_ROOT_SELECTOR = '[data-acms-md-block-insert]';
var PANEL_SELECTOR = '[data-acms-md-block-panel]';
var CATALOG_SELECTOR = '[data-acms-md-block-catalog]';
var GROUP_TAB_SELECTOR = '[data-acms-md-block-group-filter]';
var GROUP_SECTION_SELECTOR = '[data-acms-md-block-group]';
var SEARCH_SELECTOR = '[data-acms-md-block-search]';
var PICK_SELECTOR = '[data-acms-md-block-pick]';
var HINT_SELECTOR = '[data-acms-md-block-insert-hint]';
var UNDO_BTN_SELECTOR = '[data-acms-md-block-undo]';
var REDO_BTN_SELECTOR = '[data-acms-md-block-redo]';
var SELECTION_PLACEHOLDER = '{{selection}}';

function syncCaretMemory(textarea) {
  if (!textarea._acmsLastCaret) {
    textarea._acmsLastCaret = { start: 0, end: 0 };
  }
  if (textarea.selectionStart === undefined || textarea.selectionEnd === undefined) {
    return;
  }
  textarea._acmsLastCaret.start = textarea.selectionStart;
  textarea._acmsLastCaret.end = textarea.selectionEnd;
}

function bindCaretMemory(textarea) {
  if (textarea.getAttribute('data-acms-md-block-caret') === '1') {
    return;
  }
  textarea.setAttribute('data-acms-md-block-caret', '1');
  textarea._acmsLastCaret = { start: textarea.value.length, end: textarea.value.length };
  textarea.addEventListener('keyup', function () {
    syncCaretMemory(textarea);
  });
  textarea.addEventListener('mouseup', function () {
    syncCaretMemory(textarea);
  });
  textarea.addEventListener('select', function () {
    syncCaretMemory(textarea);
  });
  textarea.addEventListener('input', function () {
    syncCaretMemory(textarea);
  });
  syncCaretMemory(textarea);
}

function resolveInsertRange(textarea) {
  if (document.activeElement === textarea) {
    if (textarea.selectionStart !== undefined && textarea.selectionEnd !== undefined) {
      return {
        start: textarea.selectionStart,
        end: textarea.selectionEnd,
      };
    }
  }
  if (textarea._acmsLastCaret) {
    return {
      start: textarea._acmsLastCaret.start,
      end: textarea._acmsLastCaret.end,
    };
  }
  var endPos = textarea.value.length;
  return { start: endPos, end: endPos };
}

function focusTextarea(textarea) {
  try {
    textarea.focus({ preventScroll: true });
  } catch (e) {
    textarea.focus();
  }
}

function isLineStart(pos, value) {
  if (pos === 0) {
    return true;
  }
  if (value.charAt(pos - 1) === '\n') {
    return true;
  }
  return false;
}

function showInsertHint(root, message) {
  var hint = root.querySelector(HINT_SELECTOR);
  if (!hint) {
    return;
  }
  if (!message) {
    hint.hidden = true;
    hint.textContent = '';
    return;
  }
  hint.hidden = false;
  hint.textContent = message;
  if (root._acmsMdBlockHintTimer) {
    clearTimeout(root._acmsMdBlockHintTimer);
  }
  root._acmsMdBlockHintTimer = setTimeout(function () {
    showInsertHint(root, '');
  }, 4500);
}

function applyWrapTemplate(template, selectionText) {
  var parts = template.split(SELECTION_PLACEHOLDER);
  var result = '';
  var i;
  for (i = 0; i < parts.length; i = i + 1) {
    result = result + parts[i];
    if (i < parts.length - 1) {
      result = result + selectionText;
    }
  }
  return result;
}

function commitTextareaEdit(textarea, replaceStart, replaceEnd, snippet) {
  focusTextarea(textarea);
  textarea.setSelectionRange(replaceStart, replaceEnd);
  var inserted = false;
  if (typeof document.execCommand === 'function') {
    try {
      inserted = document.execCommand('insertText', false, snippet);
    } catch (err) {
      inserted = false;
    }
  }
  if (!inserted) {
    var value = textarea.value;
    var before = value.substring(0, replaceStart);
    var after = value.substring(replaceEnd);
    textarea.value = before + snippet + after;
  }
  var caret = replaceStart + snippet.length;
  textarea.setSelectionRange(caret, caret);
  syncCaretMemory(textarea);
  textarea.dispatchEvent(new Event('input', { bubbles: true }));
}

function runTextareaHistoryCommand(textarea, command) {
  if (!textarea) {
    return;
  }
  focusTextarea(textarea);
  if (typeof document.execCommand !== 'function') {
    return;
  }
  try {
    document.execCommand(command);
  } catch (err) {
    return;
  }
  syncCaretMemory(textarea);
  textarea.dispatchEvent(new Event('input', { bubbles: true }));
}

function insertMarkdownBlock(textarea, root, blockDef) {
  var mode = 'block';
  if (blockDef.insertMode) {
    mode = blockDef.insertMode;
  }
  if (mode === 'none') {
    showInsertHint(root, '');
    return;
  }
  var template = blockDef.template;
  if (!template) {
    return;
  }
  template = template.replace(/\r\n/g, '\n');
  if (mode === 'wrap' || mode === 'inline') {
    while (template.length > 0 && template.charAt(template.length - 1) === '\n') {
      template = template.substring(0, template.length - 1);
    }
  }

  var range = resolveInsertRange(textarea);
  var value = textarea.value;
  var start = range.start;
  var end = range.end;

  if (mode === 'wrap') {
    if (start >= end) {
      showInsertHint(root, 'Выделите фрагмент текста для обёртки.');
      return;
    }
    var selected = value.substring(start, end);
    var wrapped = applyWrapTemplate(template, selected);
    commitTextareaEdit(textarea, start, end, wrapped);
    showInsertHint(root, '');
    return;
  }

  if (mode === 'inline') {
    var inlineEnd = end;
    if (inlineEnd < start) {
      inlineEnd = start;
    }
    commitTextareaEdit(textarea, start, inlineEnd, template);
    showInsertHint(root, '');
    return;
  }

  start = range.start;
  if (end > start) {
    start = range.start;
  }
  if (!isLineStart(start, value)) {
    showInsertHint(root, 'Блок вставляется только с начала строки — поставьте курсор после перевода строки.');
    return;
  }

  var tailFromStart = value.substring(start);
  var snippetBlock = template;
  if (tailFromStart.length > 0 && tailFromStart.charAt(0) !== '\n') {
    if (!snippetBlock.match(/\n$/)) {
      snippetBlock = snippetBlock + '\n';
    }
  }
  commitTextareaEdit(textarea, start, start, snippetBlock);
  showInsertHint(root, '');
}

function findBodyTextarea(root) {
  var stack = root.closest('.acms-disk-node-body-stack');
  if (stack) {
    var stackArea = stack.querySelector('textarea[name="disk_node_body"]');
    if (stackArea) {
      return stackArea;
    }
  }
  var field = root.closest('.acms-disk-node-body-field');
  if (!field) {
    return null;
  }
  return field.querySelector('textarea[name="disk_node_body"]');
}

function catalogBlocksById(catalog) {
  var map = {};
  if (!catalog || !catalog.groups) {
    return map;
  }
  var gi;
  for (gi = 0; gi < catalog.groups.length; gi = gi + 1) {
    var group = catalog.groups[gi];
    if (!group || !group.blocks) {
      continue;
    }
    var bi;
    for (bi = 0; bi < group.blocks.length; bi = bi + 1) {
      var block = group.blocks[bi];
      if (!block || !block.id) {
        continue;
      }
      var blockInsertMode = 'block';
      if (block.insertMode) {
        blockInsertMode = block.insertMode;
      }
      if (!block.template && blockInsertMode !== 'none') {
        continue;
      }
      var insertMode = 'block';
      if (block.insertMode) {
        insertMode = block.insertMode;
      }
      map[block.id] = {
        template: block.template,
        insertMode: insertMode,
      };
    }
  }
  return map;
}

function readCatalog(root) {
  if (root._acmsMdBlockCatalog) {
    return root._acmsMdBlockCatalog;
  }
  var node = root.querySelector(CATALOG_SELECTOR);
  if (!node || !node.textContent) {
    return null;
  }
  try {
    var parsed = JSON.parse(node.textContent);
    root._acmsMdBlockCatalog = parsed;
    root._acmsMdBlockBlocks = catalogBlocksById(parsed);
    return parsed;
  } catch (e) {
    return null;
  }
}

function resetChipVisibility(root) {
  var picks = root.querySelectorAll(PICK_SELECTOR);
  var i;
  for (i = 0; i < picks.length; i = i + 1) {
    picks[i].hidden = false;
  }
}

function clearSearchInput(root) {
  var searchInput = root.querySelector(SEARCH_SELECTOR);
  if (searchInput) {
    searchInput.value = '';
  }
  root.removeAttribute('data-acms-md-block-search-active');
  resetChipVisibility(root);
}

function chipMatchesQuery(chip, query) {
  var title = chip.getAttribute('title') || '';
  var label = '';
  var labelEl = chip.querySelector('.acms-md-block-insert__chip-label');
  if (labelEl) {
    label = labelEl.textContent || '';
  }
  var blockId = chip.getAttribute('data-block-id') || '';
  var hay = (title + ' ' + label + ' ' + blockId).toLowerCase();
  if (hay.indexOf(query) !== -1) {
    return true;
  }
  return false;
}

function applySearchFilter(root, rawQuery) {
  var query = rawQuery.trim().toLowerCase();
  if (query === '') {
    clearSearchInput(root);
    applyGroupFilter(root, root.getAttribute('data-acms-md-block-active-filter') || '');
    return;
  }

  var panel = root.querySelector(PANEL_SELECTOR);
  if (panel) {
    if (root.getAttribute('data-acms-md-block-open') !== '1') {
      openPanel(root, panel);
    }
  }

  root.setAttribute('data-acms-md-block-search-active', '1');
  root.setAttribute('data-acms-md-block-active-filter', '');

  var tabs = root.querySelectorAll(GROUP_TAB_SELECTOR);
  var i;
  for (i = 0; i < tabs.length; i = i + 1) {
    var tab = tabs[i];
    tab.setAttribute('aria-selected', 'false');
    tab.setAttribute('aria-expanded', 'false');
    tab.classList.remove('acms-md-block-insert__group-tab--active');
  }

  var sections = root.querySelectorAll(GROUP_SECTION_SELECTOR);
  for (i = 0; i < sections.length; i = i + 1) {
    var section = sections[i];
    var picks = section.querySelectorAll(PICK_SELECTOR);
    var any = false;
    var pi;
    for (pi = 0; pi < picks.length; pi = pi + 1) {
      var pick = picks[pi];
      if (chipMatchesQuery(pick, query)) {
        pick.hidden = false;
        any = true;
      } else {
        pick.hidden = true;
      }
    }
    if (any) {
      section.hidden = false;
    } else {
      section.hidden = true;
    }
  }
}

function applyGroupFilter(root, groupId) {
  var filterId = '';
  if (groupId) {
    filterId = groupId;
  }
  root.setAttribute('data-acms-md-block-active-filter', filterId);
  resetChipVisibility(root);
  var sections = root.querySelectorAll(GROUP_SECTION_SELECTOR);
  var i;
  for (i = 0; i < sections.length; i = i + 1) {
    var section = sections[i];
    var id = section.getAttribute('data-acms-md-block-group');
    if (filterId === '' || filterId === id) {
      section.hidden = false;
    } else {
      section.hidden = true;
    }
  }
  var tabs = root.querySelectorAll(GROUP_TAB_SELECTOR);
  var isOpen = root.getAttribute('data-acms-md-block-open') === '1';
  for (i = 0; i < tabs.length; i = i + 1) {
    var tab = tabs[i];
    var tabId = tab.getAttribute('data-acms-md-block-group-filter');
    var selected = isOpen && filterId !== '' && tabId === filterId;
    tab.setAttribute('aria-selected', selected ? 'true' : 'false');
    tab.setAttribute('aria-expanded', selected ? 'true' : 'false');
    if (selected) {
      tab.classList.add('acms-md-block-insert__group-tab--active');
    } else {
      tab.classList.remove('acms-md-block-insert__group-tab--active');
    }
  }
}

function closePanel(root, panel) {
  panel.classList.add('hidden');
  panel.hidden = true;
  root.removeAttribute('data-acms-md-block-open');
  clearSearchInput(root);
  applyGroupFilter(root, '');
}

function openPanel(root, panel) {
  readCatalog(root);
  panel.classList.remove('hidden');
  panel.hidden = false;
  root.setAttribute('data-acms-md-block-open', '1');
}

function openPanelWithFilter(root, groupId) {
  var panel = root.querySelector(PANEL_SELECTOR);
  if (!panel) {
    return;
  }
  applyGroupFilter(root, groupId);
  openPanel(root, panel);
  applyGroupFilter(root, groupId);
}

function bindRoot(root) {
  var panel = root.querySelector(PANEL_SELECTOR);
  if (!panel) {
    return;
  }

  var textarea = findBodyTextarea(root);
  if (textarea) {
    bindCaretMemory(textarea);
  }

  var undoBtn = root.querySelector(UNDO_BTN_SELECTOR);
  if (undoBtn) {
    undoBtn.addEventListener('mousedown', function (event) {
      event.preventDefault();
    });
    undoBtn.addEventListener('click', function (event) {
      event.preventDefault();
      var bodyTextarea = findBodyTextarea(root);
      runTextareaHistoryCommand(bodyTextarea, 'undo');
    });
  }

  var redoBtn = root.querySelector(REDO_BTN_SELECTOR);
  if (redoBtn) {
    redoBtn.addEventListener('mousedown', function (event) {
      event.preventDefault();
    });
    redoBtn.addEventListener('click', function (event) {
      event.preventDefault();
      var bodyTextarea = findBodyTextarea(root);
      runTextareaHistoryCommand(bodyTextarea, 'redo');
    });
  }

  var groupTabs = root.querySelectorAll(GROUP_TAB_SELECTOR);
  var ti;
  for (ti = 0; ti < groupTabs.length; ti = ti + 1) {
    (function (tab) {
      tab.addEventListener('mousedown', function (event) {
        event.preventDefault();
      });
      tab.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        var groupId = tab.getAttribute('data-acms-md-block-group-filter');
        if (!groupId) {
          return;
        }
        var panelEl = root.querySelector(PANEL_SELECTOR);
        if (!panelEl) {
          return;
        }
        clearSearchInput(root);
        var activeFilter = root.getAttribute('data-acms-md-block-active-filter') || '';
        var isOpen = root.getAttribute('data-acms-md-block-open') === '1';
        if (isOpen && activeFilter === groupId) {
          closePanel(root, panelEl);
          return;
        }
        openPanelWithFilter(root, groupId);
      });
    })(groupTabs[ti]);
  }

  var searchInput = root.querySelector(SEARCH_SELECTOR);
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      applySearchFilter(root, searchInput.value);
    });
    searchInput.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        searchInput.value = '';
        applySearchFilter(root, '');
        searchInput.blur();
      }
    });
  }

  applyGroupFilter(root, '');

  panel.addEventListener('mousedown', function (event) {
    if (event.target.closest('[data-acms-md-block-pick]')) {
      event.preventDefault();
    }
  });

  panel.addEventListener('click', function (event) {
    var pick = event.target.closest('[data-acms-md-block-pick]');
    if (!pick) {
      return;
    }
    readCatalog(root);
    var blockId = pick.getAttribute('data-block-id');
    var blockDef = null;
    if (blockId && root._acmsMdBlockBlocks && root._acmsMdBlockBlocks[blockId]) {
      blockDef = root._acmsMdBlockBlocks[blockId];
    }
    if (!blockDef) {
      return;
    }
    var pickMode = 'block';
    if (blockDef.insertMode) {
      pickMode = blockDef.insertMode;
    }
    if (!blockDef.template && pickMode !== 'none') {
      return;
    }
    var bodyTextarea = findBodyTextarea(root);
    if (!bodyTextarea) {
      return;
    }
    insertMarkdownBlock(bodyTextarea, root, blockDef);
  });
}

function bootMdBlockInsert() {
  var roots = document.querySelectorAll(INSERT_ROOT_SELECTOR);
  var i;
  for (i = 0; i < roots.length; i = i + 1) {
    bindRoot(roots[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootMdBlockInsert);
} else {
  bootMdBlockInsert();
}