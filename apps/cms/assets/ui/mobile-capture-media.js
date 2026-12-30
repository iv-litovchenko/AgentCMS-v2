function stopStream(stream) {
  if (!stream) {
    return;
  }
  var tracks = stream.getTracks();
  for (var i = 0; i < tracks.length; i++) {
    tracks[i].stop();
  }
}

function setStatus(el, text, isError) {
  if (!el) {
    return;
  }
  el.textContent = text;
  el.classList.remove('text-rose-600', 'text-zinc-500', 'text-emerald-700');
  if (isError) {
    el.classList.add('text-rose-600');
  } else {
    el.classList.add('text-zinc-500');
  }
}

function pickRecorderMime(preferred) {
  if (typeof MediaRecorder === 'undefined') {
    return '';
  }
  if (typeof MediaRecorder.isTypeSupported !== 'function') {
    return '';
  }
  var list = preferred;
  for (var i = 0; i < list.length; i++) {
    if (MediaRecorder.isTypeSupported(list[i])) {
      return list[i];
    }
  }
  return '';
}

function startRecorder(stream, mimeCandidates, onBlob) {
  var mime = pickRecorderMime(mimeCandidates);
  var options = {};
  if (mime !== '') {
    options.mimeType = mime;
  }
  var recorder = new MediaRecorder(stream, options);
  var chunks = [];
  recorder.addEventListener('dataavailable', function (event) {
    if (event.data && event.data.size > 0) {
      chunks.push(event.data);
    }
  });
  recorder.addEventListener('stop', function () {
    var type = recorder.mimeType;
    if (type === '') {
      type = 'application/octet-stream';
    }
    var blob = new Blob(chunks, { type: type });
    onBlob(blob);
    stopStream(stream);
  });
  recorder.start();
  return recorder;
}

function initPhoto(root) {
  var input = root.querySelector('[data-mc-photo-input]');
  var preview = root.querySelector('[data-mc-photo-preview]');
  var placeholder = root.querySelector('[data-mc-photo-placeholder]');
  if (!input || !preview) {
    return;
  }
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) {
      preview.removeAttribute('src');
      preview.classList.add('hidden');
      if (placeholder) {
        placeholder.classList.remove('hidden');
      }
      return;
    }
    var url = URL.createObjectURL(file);
    preview.src = url;
    preview.classList.remove('hidden');
    if (placeholder) {
      placeholder.classList.add('hidden');
    }
  });
}

function initToggleRecorder(root, config) {
  var btn = root.querySelector(config.buttonSelector);
  var statusEl = root.querySelector(config.statusSelector);
  var playbackEl = root.querySelector(config.playbackSelector);
  var liveVideoEl = null;
  if (config.liveVideoSelector) {
    liveVideoEl = root.querySelector(config.liveVideoSelector);
  }
  if (!btn) {
    return;
  }
  var active = false;
  var recorder = null;
  var stream = null;

  function setButtonRecording(isRecording) {
    if (isRecording) {
      btn.textContent = config.stopLabel;
      btn.classList.add('border-rose-300', 'bg-rose-50', 'text-rose-800');
    } else {
      btn.textContent = config.startLabel;
      btn.classList.remove('border-rose-300', 'bg-rose-50', 'text-rose-800');
    }
  }

  btn.addEventListener('click', function () {
    if (active) {
      if (recorder) {
        recorder.stop();
      }
      active = false;
      recorder = null;
      setButtonRecording(false);
      setStatus(statusEl, 'Сохранено локально (отправка на сервер — скоро).', false);
      return;
    }

    setStatus(statusEl, 'Запрашиваем доступ…', false);
    config.acquireStream(function (acquiredStream, errorMessage) {
      if (!acquiredStream) {
        setStatus(statusEl, errorMessage || 'Нет доступа к устройству.', true);
        return;
      }
      stream = acquiredStream;
      if (liveVideoEl) {
        liveVideoEl.srcObject = stream;
        liveVideoEl.classList.remove('hidden');
      }
      try {
        recorder = startRecorder(stream, config.mimeCandidates, function (blob) {
          if (playbackEl) {
            playbackEl.src = URL.createObjectURL(blob);
            playbackEl.classList.remove('hidden');
          }
          if (liveVideoEl) {
            liveVideoEl.srcObject = null;
            liveVideoEl.classList.add('hidden');
          }
          stream = null;
        });
        active = true;
        setButtonRecording(true);
        setStatus(statusEl, config.recordingHint, false);
      } catch (e) {
        stopStream(stream);
        stream = null;
        setStatus(statusEl, 'Запись не поддерживается в этом браузере.', true);
      }
    });
  });
}

function initVoice(root) {
  initToggleRecorder(root, {
    buttonSelector: '[data-mc-voice-btn]',
    statusSelector: '[data-mc-voice-status]',
    playbackSelector: '[data-mc-voice-playback]',
    startLabel: 'Начать запись',
    stopLabel: 'Остановить',
    recordingHint: 'Идёт запись… Нажмите ещё раз, чтобы остановить.',
    mimeCandidates: ['audio/webm;codecs=opus', 'audio/mp4', 'audio/webm'],
    acquireStream: function (done) {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        done(null, 'Микрофон недоступен.');
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true })
        .then(function (s) {
          done(s, '');
        })
        .catch(function () {
          done(null, 'Разрешите доступ к микрофону.');
        });
    },
  });
}

function initVideoCamera(root) {
  initToggleRecorder(root, {
    buttonSelector: '[data-mc-video-btn]',
    statusSelector: '[data-mc-video-status]',
    playbackSelector: '[data-mc-video-playback]',
    liveVideoSelector: '[data-mc-video-live]',
    startLabel: 'Снять видео',
    stopLabel: 'Остановить съёмку',
    recordingHint: 'Идёт съёмка с камеры…',
    mimeCandidates: ['video/webm;codecs=vp9,opus', 'video/webm', 'video/mp4'],
    acquireStream: function (done) {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        done(null, 'Камера недоступна.');
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true, video: { facingMode: 'environment' } })
        .then(function (s) {
          done(s, '');
        })
        .catch(function () {
          navigator.mediaDevices.getUserMedia({ audio: true, video: true })
            .then(function (s2) {
              done(s2, '');
            })
            .catch(function () {
              done(null, 'Разрешите доступ к камере и микрофону.');
            });
        });
    },
  });
}

function initVideoFile(root) {
  var input = root.querySelector('[data-mc-video-file-input]');
  var playback = root.querySelector('[data-mc-video-file-playback]');
  var placeholder = root.querySelector('[data-mc-video-file-placeholder]');
  if (!input || !playback) {
    return;
  }
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) {
      playback.removeAttribute('src');
      playback.classList.add('hidden');
      if (placeholder) {
        placeholder.classList.remove('hidden');
      }
      return;
    }
    playback.src = URL.createObjectURL(file);
    playback.classList.remove('hidden');
    if (placeholder) {
      placeholder.classList.add('hidden');
    }
  });
}

function formatFileSize(bytes) {
  if (bytes < 1024) {
    return String(bytes) + ' B';
  }
  if (bytes < 1048576) {
    return (bytes / 1024).toFixed(1) + ' KiB';
  }
  return (bytes / 1048576).toFixed(2) + ' MiB';
}

function initFile(root) {
  var input = root.querySelector('[data-mc-file-input]');
  var placeholder = root.querySelector('[data-mc-file-placeholder]');
  var meta = root.querySelector('[data-mc-file-meta]');
  var preview = root.querySelector('[data-mc-file-preview]');
  if (!input) {
    return;
  }
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) {
      if (placeholder) {
        placeholder.classList.remove('hidden');
      }
      if (meta) {
        meta.classList.add('hidden');
        meta.textContent = '';
      }
      if (preview) {
        preview.removeAttribute('src');
        preview.classList.add('hidden');
      }
      return;
    }
    if (placeholder) {
      placeholder.classList.add('hidden');
    }
    if (meta) {
      meta.textContent = file.name + ' · ' + formatFileSize(file.size);
      meta.classList.remove('hidden');
    }
    if (preview) {
      preview.removeAttribute('src');
      preview.classList.add('hidden');
      if (file.type && file.type.indexOf('image/') === 0) {
        preview.src = URL.createObjectURL(file);
        preview.classList.remove('hidden');
      }
    }
  });
}

function initScreen(root) {
  var screenHint = root.querySelector('[data-mc-screen-hint]');
  if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
    if (screenHint) {
      screenHint.textContent = 'Запись экрана здесь недоступна (часто только ПК / Safari с ограничениями).';
    }
    var btnOff = root.querySelector('[data-mc-screen-btn]');
    if (btnOff) {
      btnOff.disabled = true;
      btnOff.classList.add('opacity-50', 'cursor-not-allowed');
    }
    return;
  }

  initToggleRecorder(root, {
    buttonSelector: '[data-mc-screen-btn]',
    statusSelector: '[data-mc-screen-status]',
    playbackSelector: '[data-mc-screen-playback]',
    liveVideoSelector: '[data-mc-screen-live]',
    startLabel: 'Записать экран',
    stopLabel: 'Остановить запись',
    recordingHint: 'Идёт запись экрана…',
    mimeCandidates: ['video/webm;codecs=vp9,opus', 'video/webm', 'video/mp4'],
    acquireStream: function (done) {
      navigator.mediaDevices.getDisplayMedia({ video: true, audio: true })
        .then(function (s) {
          done(s, '');
        })
        .catch(function () {
          done(null, 'Поделиться экраном отменено или запрещено.');
        });
    },
  });
}

function initCaptureRoot(root) {
  initPhoto(root);
  initVoice(root);
  initVideoCamera(root);
  initVideoFile(root);
  initScreen(root);
  initFile(root);
}

function init() {
  var roots = document.querySelectorAll('[data-mobile-capture-root]');
  var i;
  for (i = 0; i < roots.length; i++) {
    initCaptureRoot(roots[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}