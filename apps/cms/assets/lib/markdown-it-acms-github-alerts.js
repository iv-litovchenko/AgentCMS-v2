/**
 * Обёртка markdown-it-github-alerts под стили Agent CMS (md-alert, без octicon).
 */
import MarkdownItGitHubAlerts from 'markdown-it-github-alerts';

var emptyIcons = {
  note: '',
  tip: '',
  important: '',
  warning: '',
  caution: '',
  'awn-desc': '',
};

export default function markdownItAcmsGithubAlerts(md, userOptions) {
  var options = userOptions;
  if (!options) {
    options = {};
  }
  var merged = {
    markers: ['NOTE', 'TIP', 'IMPORTANT', 'WARNING', 'CAUTION', 'AWN-DESC'],
    classPrefix: 'md-alert',
    icons: emptyIcons,
    matchCaseSensitive: false,
  };
  var key;
  for (key in options) {
    if (Object.prototype.hasOwnProperty.call(options, key)) {
      merged[key] = options[key];
    }
  }
  if (!merged.icons) {
    merged.icons = emptyIcons;
  }
  MarkdownItGitHubAlerts(md, merged);
}