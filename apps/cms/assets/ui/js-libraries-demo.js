function setStatus(sectionId, state, message) {
  var badge = document.querySelector('[data-lib-status="' + sectionId + '"]');
  if (!badge) {
    return;
  }
  badge.textContent = message;
  badge.classList.remove('bg-zinc-100', 'text-zinc-600', 'bg-emerald-100', 'text-emerald-800', 'bg-red-100', 'text-red-800');
  if (state === 'ok') {
    badge.classList.add('bg-emerald-100', 'text-emerald-800');
  } else if (state === 'err') {
    badge.classList.add('bg-red-100', 'text-red-800');
  } else {
    badge.classList.add('bg-zinc-100', 'text-zinc-600');
  }
}

function bindButton(sectionId, handler) {
  var btn = document.querySelector('[data-lib-run="' + sectionId + '"]');
  if (!btn) {
    return;
  }
  btn.addEventListener('click', function () {
    btn.disabled = true;
    setStatus(sectionId, 'wait', 'загрузка…');
    handler()
      .then(function (msg) {
        setStatus(sectionId, 'ok', msg);
      })
      .catch(function (err) {
        var text = 'ошибка';
        if (err && err.message) {
          text = err.message;
        }
        setStatus(sectionId, 'err', text);
      })
      .finally(function () {
        btn.disabled = false;
      });
  });
}

function runMammoth() {
  return import('mammoth').then(function (mod) {
    var mammoth = mod.default || mod;
    return fetch('/demo-assets/sample.docx').then(function (res) {
      if (!res.ok) {
        throw new Error('sample.docx не найден (npm run build)');
      }
      return res.arrayBuffer();
    }).then(function (buf) {
      return mammoth.convertToHtml({ arrayBuffer: buf });
    }).then(function (result) {
      var out = document.getElementById('lib-mammoth-out');
      if (out) {
        out.innerHTML = result.value;
      }
      return 'DOCX → HTML OK';
    });
  });
}

function runXlsx() {
  return import('xlsx').then(function (mod) {
    var XLSX = mod.default || mod;
    var wb = XLSX.utils.book_new();
    var rows = [
      ['Продукт', 'Кол-во'],
      ['Яблоки', 12],
      ['Груши', 7],
    ];
    var ws = XLSX.utils.aoa_to_sheet(rows);
    XLSX.utils.book_append_sheet(wb, ws, 'Лист1');
    var html = XLSX.utils.sheet_to_html(ws);
    var out = document.getElementById('lib-xlsx-out');
    if (out) {
      out.innerHTML = html;
    }
    return 'XLSX разбор OK';
  });
}

function runFancybox() {
  return import('./fancybox.js').then(function () {
    var gallery = document.getElementById('lib-fancybox-gallery');
    if (gallery) {
      gallery.classList.remove('hidden');
    }
    return 'lightbox готов';
  });
}

function runD3() {
  return import('d3').then(function (d3) {
    var host = document.getElementById('lib-d3-chart');
    if (!host) {
      throw new Error('нет контейнера D3');
    }
    host.innerHTML = '';
    var data = [4, 8, 15, 16, 23, 42];
    var w = 320;
    var h = 120;
    var svg = d3.select(host).append('svg').attr('width', w).attr('height', h);
    svg
      .selectAll('rect')
      .data(data)
      .enter()
      .append('rect')
      .attr('x', function (_, i) {
        return i * 52 + 8;
      })
      .attr('y', function (d) {
        return h - d * 2;
      })
      .attr('width', 40)
      .attr('height', function (d) {
        return d * 2;
      })
      .attr('fill', '#3f3f46');
    return 'график отрисован';
  });
}

function verifyIconGrid(sectionId, basePath, names) {
  var grid = document.getElementById('lib-' + sectionId + '-grid');
  if (!grid) {
    return Promise.reject(new Error('нет сетки иконок'));
  }
  grid.innerHTML = '';
  var pending = [];
  for (var i = 0; i < names.length; i++) {
    pending.push(
      fetch(basePath + names[i], { method: 'HEAD' }).then(function (res) {
        if (!res.ok) {
          throw new Error('нет файла ' + res.url);
        }
      }),
    );
  }
  return Promise.all(pending).then(function () {
    for (var j = 0; j < names.length; j++) {
      var file = names[j];
      var cell = document.createElement('div');
      cell.className = 'flex flex-col items-center gap-1 rounded-md border border-zinc-200 p-2 text-xs';
      var img = document.createElement('img');
      img.src = basePath + file;
      img.alt = file;
      img.className = 'h-8 w-8 object-contain';
      img.width = 32;
      img.height = 32;
      var cap = document.createElement('span');
      cap.className = 'text-zinc-500';
      cap.textContent = file.replace('.svg', '');
      cell.appendChild(img);
      cell.appendChild(cap);
      grid.appendChild(cell);
    }
    return 'иконки на месте (' + names.length + ')';
  });
}

function runMaterialIcons() {
  return verifyIconGrid('material', '/material-file-icons/', [
    'pdf.svg',
    'xlsx.svg',
    'javascript.svg',
    'markdown.svg',
    'folder.svg',
  ]);
}

function runChannelIcons() {
  var checks = verifyIconGrid('channel', '/channel-preset-icons/', [
    'lucide/message-circle.svg',
    'lucide/hash.svg',
    'simple-icons/telegram.svg',
    'simple-icons/slack.svg',
  ]);
  return checks;
}

function runMarkdownRender() {
  return import('./markdown-preview.js').then(function (mod) {
    var wrap = document.getElementById('lib-markdown-render-wrap');
    if (!wrap) {
      throw new Error('нет блока markdown-it');
    }
    wrap.classList.remove('hidden');
    var host = wrap.querySelector('[data-acms-markdown-render]');
    if (!host) {
      throw new Error('нет host markdown');
    }
    mod.initMarkdownRenderHost(host);
    return 'HTML preview OK';
  });
}

function runHighlightPreview() {
  return import('./highlight-preview.js').then(function (mod) {
    var host = document.getElementById('lib-highlight-preview');
    if (!host) {
      throw new Error('нет блока highlight preview');
    }
    host.classList.remove('hidden');
    mod.acmsHighlightPreview(host);
    return 'подсветка в превью OK';
  });
}

function runHighlightGithub() {
  return import('./highlight-github.css.js').then(function () {
    var host = document.getElementById('lib-highlight-github');
    if (!host) {
      throw new Error('нет блока highlight github');
    }
    host.classList.remove('hidden');
    return 'тема GitHub в head OK';
  });
}

function runProsemirror() {
  return import('./prosemirror-editor.js').then(function (mod) {
    var wrap = document.getElementById('lib-prosemirror-wrap');
    if (!wrap) {
      throw new Error('нет блока ProseMirror');
    }
    var host = wrap.querySelector('[data-acms-prosemirror]');
    if (!host) {
      throw new Error('нет mount ProseMirror');
    }
    wrap.classList.remove('hidden');
    mod.initProseMirrorField(host);
    var pm = host.querySelector('.ProseMirror');
    if (pm && pm.focus) {
      pm.focus();
    }
    var out = document.getElementById('lib-prosemirror-md-out');
    if (out) {
      out.textContent = mod.readProseMirrorMarkdown(host);
      out.classList.remove('hidden');
    }
    return 'редактор OK · профиль ' + (host.getAttribute('data-pm-toolbar-profile') || 'yaml');
  });
}

function bootJsLibrariesDemo() {
  bindButton('mammoth', runMammoth);
  bindButton('xlsx', runXlsx);
  bindButton('fancybox', runFancybox);
  bindButton('d3', runD3);
  bindButton('material', runMaterialIcons);
  bindButton('channel', runChannelIcons);
  bindButton('markdown_render', runMarkdownRender);
  bindButton('highlight_preview', runHighlightPreview);
  bindButton('highlight_github', runHighlightGithub);
  bindButton('prosemirror', runProsemirror);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootJsLibrariesDemo);
} else {
  bootJsLibrariesDemo();
}