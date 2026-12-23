import MarkdownIt from 'markdown-it';
import markdownItTaskLists from 'markdown-it-task-lists';
import markdownItMultimdTable from 'markdown-it-multimd-table';
import markdownItAcmsGithubAlerts from './markdown-it-acms-github-alerts.js';
import { emailFromMailtoHref, isPlausibleEmailAddress } from './acms-email-address.js';

var markdownItInstance = null;

function escapeHtmlText(value) {
  var text = value || '';
  return text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function normalizeLeadingIndent(source) {
  var text = source || '';
  if (text.indexOf('\n') === -1) {
    return text;
  }
  var lines = text.split('\n');
  var min = null;
  var i;
  for (i = 0; i < lines.length; i++) {
    var line = lines[i];
    if (line.trim() === '') {
      continue;
    }
    var match = line.match(/^(\s*)/);
    var indent = 0;
    if (match) {
      indent = match[1].length;
    }
    if (min === null || indent < min) {
      min = indent;
    }
  }
  if (min === null || min === 0) {
    return text;
  }
  var out = [];
  for (i = 0; i < lines.length; i++) {
    var ln = lines[i];
    if (ln.length >= min) {
      out.push(ln.slice(min));
    } else if (ln.trim() === '') {
      out.push('');
    } else {
      out.push(ln);
    }
  }
  return out.join('\n');
}

function preprocessAwnMarkers(source) {
  var text = source;
  text = text.replace(/==\{([a-z]+)\}([\s\S]*?)==/gi, function (match, color, inner) {
    return '<mark class="md-highlight md-highlight--' + color + '">' + inner + '</mark>';
  });
  text = text.replace(/==([\s\S]*?)==/g, function (match, inner) {
    return '<mark class="md-highlight">' + inner + '</mark>';
  });
  return text;
}

function preprocessWikilinks(source) {
  return source.replace(/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/g, function (match, target, label) {
    var caption = label;
    if (!caption) {
      caption = target;
    }
    var href = '#';
    return '[' + caption + '](' + href + ' "wikilink:' + escapeHtmlText(target) + '")';
  });
}

function prepareMarkdownSource(source) {
  var text = normalizeLeadingIndent(source || '');
  text = preprocessWikilinks(text);
  text = preprocessAwnMarkers(text);
  return text;
}

function ensureMarkdownItUtilsAssign(md) {
  if (typeof md.utils.assign === 'function') {
    return;
  }
  md.utils.assign = function (target) {
    var args = [target];
    var i;
    for (i = 1; i < arguments.length; i++) {
      args.push(arguments[i]);
    }
    return Object.assign.apply(Object, args);
  };
}

function applyAcmsHeadingBadgeLayout(md) {
  var defaultHeadingOpen = md.renderer.rules.heading_open;
  var defaultHeadingClose = md.renderer.rules.heading_close;

  md.renderer.rules.heading_open = function (tokens, idx, options, env, self) {
    var html = '';
    if (defaultHeadingOpen) {
      html = defaultHeadingOpen(tokens, idx, options, env, self);
    } else {
      html = self.renderToken(tokens, idx, options);
    }
    return html + '<span class="acms-md-heading__text">';
  };

  md.renderer.rules.heading_close = function (tokens, idx, options, env, self) {
    var html = '</span>';
    if (defaultHeadingClose) {
      html = html + defaultHeadingClose(tokens, idx, options, env, self);
    } else {
      html = html + self.renderToken(tokens, idx, options);
    }
    return html;
  };
}

export function createAcmsMarkdownIt() {
  var md = new MarkdownIt({
    html: true,
    linkify: true,
    breaks: true,
    typographer: false,
  });
  ensureMarkdownItUtilsAssign(md);
  md.use(markdownItTaskLists, { enabled: true, label: true, labelAfter: false });
  md.use(markdownItAcmsGithubAlerts);
  md.use(markdownItMultimdTable, {
    multiline: true,
    rowspan: true,
    headerless: true,
  });
  applyAcmsHeadingBadgeLayout(md);
  var defaultValidateLink = md.validateLink.bind(md);
  md.validateLink = function (url) {
    if (!defaultValidateLink(url)) {
      return false;
    }
    if (url.indexOf('mailto:') === 0) {
      var email = emailFromMailtoHref(url);
      if (!isPlausibleEmailAddress(email)) {
        return false;
      }
    }
    return true;
  };
  return md;
}

export function getAcmsMarkdownIt() {
  if (markdownItInstance !== null) {
    return markdownItInstance;
  }
  markdownItInstance = createAcmsMarkdownIt();
  return markdownItInstance;
}

function stripLeadingBlankLines(source) {
  var text = source || '';
  var i = 0;
  while (i < text.length) {
    if (text.charAt(i) === '\n') {
      i = i + 1;
      continue;
    }
    if (text.charAt(i) === '\r') {
      i = i + 1;
      if (i < text.length && text.charAt(i) === '\n') {
        i = i + 1;
      }
      continue;
    }
    break;
  }
  if (i === 0) {
    return text;
  }
  return text.slice(i);
}

export function renderAcmsMarkdownToHtml(source) {
  var md = getAcmsMarkdownIt();
  var prepared = prepareMarkdownSource(source);
  prepared = stripLeadingBlankLines(prepared);
  return md.render(prepared);
}