import './../styles/prosemirror-editor.css';
import { EditorState } from 'prosemirror-state';
import { EditorView } from 'prosemirror-view';
import {
  defaultMarkdownParser,
  defaultMarkdownSerializer,
  schema as editorSchema,
} from 'prosemirror-markdown';
import { keymap } from 'prosemirror-keymap';
import { history, redo, undo } from 'prosemirror-history';
import { baseKeymap, setBlockType, toggleMark, wrapIn } from 'prosemirror-commands';
import { wrapInList } from 'prosemirror-schema-list';

function runCommand(view, command) {
  if (!view) {
    return false;
  }
  var done = command(view.state, view.dispatch, view);
  view.focus();
  return done;
}

function bindToolbar(host, view) {
  var buttons = host.querySelectorAll('[data-pm-action]');
  for (var i = 0; i < buttons.length; i++) {
    buttons[i].addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      var btn = event.currentTarget;
      if (!btn || !btn.getAttribute) {
        return;
      }
      var action = btn.getAttribute('data-pm-action');
      if (!action) {
        return;
      }
      handleToolbarAction(view, action);
    });
  }
}

function handleToolbarAction(view, action) {
  var s = editorSchema;
  if (action === 'bold') {
    runCommand(view, toggleMark(s.marks.strong));
    return;
  }
  if (action === 'italic') {
    runCommand(view, toggleMark(s.marks.em));
    return;
  }
  if (action === 'code') {
    runCommand(view, toggleMark(s.marks.code));
    return;
  }
  if (action === 'h2') {
    runCommand(view, setBlockType(s.nodes.heading, { level: 2 }));
    return;
  }
  if (action === 'h3') {
    runCommand(view, setBlockType(s.nodes.heading, { level: 3 }));
    return;
  }
  if (action === 'bullet') {
    runCommand(view, wrapInList(s.nodes.bullet_list));
    return;
  }
  if (action === 'ordered') {
    runCommand(view, wrapInList(s.nodes.ordered_list));
    return;
  }
  if (action === 'quote') {
    runCommand(view, wrapIn(s.nodes.blockquote));
    return;
  }
  if (action === 'code_block') {
    runCommand(view, setBlockType(s.nodes.code_block));
    return;
  }
  if (action === 'hr') {
    runCommand(view, function (state, dispatch) {
      dispatch(state.tr.replaceSelectionWith(s.nodes.horizontal_rule.create()));
      return true;
    });
    return;
  }
  if (action === 'link') {
    var href = window.prompt('URL ссылки', 'https://');
    if (href === null || href === '') {
      return;
    }
    runCommand(view, toggleMark(s.marks.link, { href: href }));
    return;
  }
  if (action === 'undo') {
    runCommand(view, undo);
    return;
  }
  if (action === 'redo') {
    runCommand(view, redo);
  }
}

export function readProseMirrorMarkdown(host) {
  if (!host || !host._acmsPmView) {
    return '';
  }

  return defaultMarkdownSerializer.serialize(host._acmsPmView.state.doc);
}

export function initProseMirrorField(host) {
  if (!host || host.getAttribute('data-acms-prosemirror-ready') === '1') {
    return;
  }

  var textareaId = host.getAttribute('data-prosemirror-for');
  if (!textareaId) {
    return;
  }
  var textarea = document.getElementById(textareaId);
  if (!textarea) {
    return;
  }
  var mount = host.querySelector('.acms-prosemirror-editor');
  if (!mount) {
    return;
  }

  var initial = textarea.value || '';
  var doc;
  try {
    doc = defaultMarkdownParser.parse(initial);
  } catch (err) {
    doc = editorSchema.node('doc', null, [
      editorSchema.node('paragraph', null, initial !== '' ? [editorSchema.text(initial)] : []),
    ]);
  }

  var view = new EditorView(mount, {
    state: EditorState.create({
      doc: doc,
      plugins: [
        history(),
        keymap({
          'Mod-z': undo,
          'Mod-y': redo,
          'Mod-Shift-z': redo,
          'Mod-b': toggleMark(editorSchema.marks.strong),
          'Mod-i': toggleMark(editorSchema.marks.em),
          'Mod-`': toggleMark(editorSchema.marks.code),
        }),
        keymap(baseKeymap),
      ],
    }),
  });

  host.setAttribute('data-acms-prosemirror-ready', '1');
  host._acmsPmView = view;
  bindToolbar(host, view);
  textarea.classList.add('acms-prosemirror-source--enhanced');

  var form = textarea.closest('form');
  if (form) {
    form.addEventListener('submit', function () {
      textarea.value = defaultMarkdownSerializer.serialize(view.state.doc);
    });
  }
}

document.addEventListener('DOMContentLoaded', function () {
  var hosts = document.querySelectorAll('[data-acms-prosemirror]:not([data-acms-prosemirror-lazy])');
  for (var i = 0; i < hosts.length; i++) {
    initProseMirrorField(hosts[i]);
  }
});