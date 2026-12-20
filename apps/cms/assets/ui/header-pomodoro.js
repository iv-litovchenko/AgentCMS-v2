var ROOT_SELECTOR = '[data-header-pomodoro]';
var STORAGE_KEY = 'acms-header-pomodoro-v1';
var DEFAULT_WORK_SEC = 25 * 60;
var DEFAULT_BREAK_SEC = 10 * 60;
var TICK_MS = 250;

function parseSec(raw, fallback) {
  var n = parseInt(raw, 10);
  if (isNaN(n) || n < 1) {
    return fallback;
  }
  return n;
}

function formatTime(totalSec) {
  var sec = totalSec;
  if (sec < 0) {
    sec = 0;
  }
  var m = Math.floor(sec / 60);
  var s = sec % 60;
  var mm = String(m);
  var ss = String(s);
  if (mm.length < 2) {
    mm = '0' + mm;
  }
  if (ss.length < 2) {
    ss = '0' + ss;
  }
  return mm + ':' + ss;
}

function loadState() {
  var fallback = {
    mode: 'idle',
    durationSec: DEFAULT_WORK_SEC,
    endsAt: null,
    pausedRemainingSec: null,
    isBreak: false,
    autoCycle: false,
    lastWorkDurationSec: DEFAULT_WORK_SEC,
  };
  try {
    var raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) {
      return fallback;
    }
    var parsed = JSON.parse(raw);
    if (!parsed || typeof parsed !== 'object') {
      return fallback;
    }
    var state = {
      mode: parsed.mode === 'running' || parsed.mode === 'paused' || parsed.mode === 'done' ? parsed.mode : 'idle',
      durationSec: parseSec(parsed.durationSec, DEFAULT_WORK_SEC),
      endsAt: typeof parsed.endsAt === 'number' ? parsed.endsAt : null,
      pausedRemainingSec: typeof parsed.pausedRemainingSec === 'number' ? parsed.pausedRemainingSec : null,
      isBreak: parsed.isBreak === true,
      autoCycle: parsed.autoCycle === true || parsed.autoContinueAfterBreak === true,
      lastWorkDurationSec: parseSec(parsed.lastWorkDurationSec, DEFAULT_WORK_SEC),
    };
    return state;
  } catch (e) {
    return fallback;
  }
}

function saveState(state) {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
  } catch (e) {
  }
}

function remainingSec(state) {
  if (state.mode === 'running' && state.endsAt !== null) {
    var left = Math.ceil((state.endsAt - Date.now()) / 1000);
    if (left < 0) {
      left = 0;
    }
    return left;
  }
  if (state.mode === 'paused' && state.pausedRemainingSec !== null) {
    return state.pausedRemainingSec;
  }
  if (state.mode === 'done') {
    return 0;
  }
  return state.durationSec;
}

function playDing() {
  var AudioCtx = window.AudioContext;
  if (!AudioCtx) {
    AudioCtx = window.webkitAudioContext;
  }
  if (!AudioCtx) {
    return;
  }
  var ctx = new AudioCtx();
  function chime(freq, when, duration) {
    var osc = ctx.createOscillator();
    var gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.setValueAtTime(freq, when);
    gain.gain.setValueAtTime(0.0001, when);
    gain.gain.exponentialRampToValueAtTime(0.35, when + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, when + duration);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start(when);
    osc.stop(when + duration + 0.05);
  }
  var t = ctx.currentTime;
  chime(880, t, 0.45);
  chime(660, t + 0.22, 0.55);
  chime(990, t + 0.5, 0.7);
  window.setTimeout(function () {
    ctx.close();
  }, 2000);
}

function setSummaryState(root, state) {
  var visual = 'idle';
  if (state.mode === 'running') {
    if (state.isBreak) {
      visual = 'break';
    } else {
      visual = 'running';
    }
  } else if (state.mode === 'paused') {
    visual = 'paused';
  } else if (state.mode === 'done') {
    visual = 'done';
  }
  root.setAttribute('data-state', visual);
}

function setPresetActive(root, durationSec, isBreak) {
  var buttons = root.querySelectorAll('[data-pomodoro-preset]');
  var i;
  for (i = 0; i < buttons.length; i++) {
    var btn = buttons[i];
    var sec = parseSec(btn.getAttribute('data-pomodoro-preset'), 0);
    var breakBtn = btn.hasAttribute('data-pomodoro-break-preset');
    var active = false;
    if (isBreak && breakBtn && sec === durationSec) {
      active = true;
    }
    if (!isBreak && !breakBtn && sec === durationSec) {
      active = true;
    }
    if (active) {
      btn.setAttribute('data-active', 'true');
    } else {
      btn.removeAttribute('data-active');
    }
  }
}

function updateUi(root, state, dingedThisTick, autoContinuedThisTick) {
  var displays = root.querySelectorAll('[data-pomodoro-display], [data-pomodoro-display-panel]');
  var status = root.querySelector('[data-pomodoro-status-text]');
  var phase = root.querySelector('[data-pomodoro-phase-label]');
  var startBtn = root.querySelector('[data-pomodoro-start]');
  var pauseBtn = root.querySelector('[data-pomodoro-pause]');
  var autoCheckbox = root.querySelector('[data-pomodoro-auto-after-break]');
  var sec = remainingSec(state);
  var label;
  var i;

  for (i = 0; i < displays.length; i++) {
    displays[i].textContent = formatTime(sec);
  }

  if (state.isBreak) {
    label = 'перерыв';
  } else {
    label = 'фокус';
  }
  if (phase) {
    phase.textContent = label;
  }

  if (status) {
    if (state.mode === 'running') {
      status.textContent = 'Идёт ' + label + ' · осталось ' + formatTime(sec);
    } else if (state.mode === 'paused') {
      status.textContent = 'Пауза · ' + formatTime(sec) + ' на ' + label;
    } else if (state.mode === 'done') {
      if (state.isBreak) {
        status.textContent = 'Перерыв окончен — нажми старт или включи цикл';
      } else {
        status.textContent = 'Фокус готов! Перерыв 10 мин — старт или включи цикл';
      }
    } else {
      status.textContent = 'Готов · ' + Math.round(state.durationSec / 60) + ' мин (' + label + ')';
    }
  }

  if (startBtn) {
    if (state.mode === 'running') {
      startBtn.textContent = 'Идёт…';
      startBtn.disabled = true;
      startBtn.classList.add('opacity-60');
    } else {
      startBtn.textContent = 'Старт';
      startBtn.disabled = false;
      startBtn.classList.remove('opacity-60');
    }
  }

  if (pauseBtn) {
    if (state.mode === 'running') {
      pauseBtn.hidden = false;
    } else {
      pauseBtn.hidden = true;
    }
  }

  setSummaryState(root, state);
  setPresetActive(root, state.durationSec, state.isBreak);

  if (autoCheckbox) {
    autoCheckbox.checked = state.autoCycle === true;
  }

  if (dingedThisTick) {
    playDing();
    if (!autoContinuedThisTick) {
      root.open = true;
    }
  }
}

function mergeState(state, patch) {
  var next = {
    mode: state.mode,
    durationSec: state.durationSec,
    endsAt: state.endsAt,
    pausedRemainingSec: state.pausedRemainingSec,
    isBreak: state.isBreak,
    autoCycle: state.autoCycle,
    lastWorkDurationSec: state.lastWorkDurationSec,
  };
  var key;
  for (key in patch) {
    if (Object.prototype.hasOwnProperty.call(patch, key)) {
      next[key] = patch[key];
    }
  }
  return next;
}

function workDurationFromState(state) {
  var sec = state.lastWorkDurationSec;
  if (typeof sec !== 'number' || sec < 1) {
    sec = DEFAULT_WORK_SEC;
  }
  return sec;
}

function isAutoCycle(state) {
  return state.autoCycle === true;
}

function mount(root) {
  var state = loadState();
  var tickTimer = null;
  var lastDingAt = 0;

  function startTimer() {
    if (tickTimer !== null) {
      return;
    }
    tickTimer = window.setInterval(tick, TICK_MS);
  }

  function stopTimer() {
    if (tickTimer === null) {
      return;
    }
    window.clearInterval(tickTimer);
    tickTimer = null;
  }

  function applyState(patch, dinged, autoContinued) {
    state = mergeState(state, patch);
    saveState(state);
    updateUi(root, state, dinged === true, autoContinued === true);
  }

  function commit(patch) {
    applyState(patch, false, false);
  }

  function checkExpiry() {
    if (state.mode !== 'running' || state.endsAt === null) {
      return false;
    }
    if (Date.now() < state.endsAt) {
      return false;
    }
    var now = Date.now();
    if (now - lastDingAt < 1500) {
      return false;
    }
    lastDingAt = now;
    if (isAutoCycle(state)) {
      if (state.isBreak) {
        var workSec = workDurationFromState(state);
        applyState({
          mode: 'running',
          durationSec: workSec,
          endsAt: Date.now() + workSec * 1000,
          pausedRemainingSec: null,
          isBreak: false,
          lastWorkDurationSec: workSec,
        }, true, true);
        return true;
      }
      var savedWork = state.durationSec;
      if (savedWork < 60) {
        savedWork = workDurationFromState(state);
      }
      applyState({
        mode: 'running',
        durationSec: DEFAULT_BREAK_SEC,
        endsAt: Date.now() + DEFAULT_BREAK_SEC * 1000,
        pausedRemainingSec: null,
        isBreak: true,
        lastWorkDurationSec: savedWork,
      }, true, true);
      return true;
    }
    applyState({
      mode: 'done',
      durationSec: state.durationSec,
      endsAt: null,
      pausedRemainingSec: 0,
      isBreak: state.isBreak,
    }, true, false);
    stopTimer();
    return true;
  }

  function tick() {
    if (!checkExpiry()) {
      updateUi(root, state, false, false);
    }
  }

  if (state.mode === 'running') {
    if (checkExpiry()) {
      if (state.mode === 'running') {
        startTimer();
      }
    } else {
      startTimer();
      updateUi(root, state, false, false);
    }
  } else {
    updateUi(root, state, false, false);
  }

  var startBtn = root.querySelector('[data-pomodoro-start]');
  if (startBtn) {
    startBtn.addEventListener('click', function () {
      var secLeft = state.durationSec;
      if (state.mode === 'paused' && state.pausedRemainingSec !== null) {
        secLeft = state.pausedRemainingSec;
      }
      var nextWorkSec = state.durationSec;
      var nextIsBreak = state.isBreak;
      if (state.mode === 'done') {
        if (!state.isBreak) {
          nextWorkSec = workDurationFromState(state);
          secLeft = DEFAULT_BREAK_SEC;
          nextIsBreak = true;
        } else {
          nextIsBreak = false;
          nextWorkSec = workDurationFromState(state);
          secLeft = nextWorkSec;
        }
      }
      var commitPatch = {
        mode: 'running',
        durationSec: secLeft,
        endsAt: Date.now() + secLeft * 1000,
        pausedRemainingSec: null,
        isBreak: nextIsBreak,
      };
      if (!nextIsBreak) {
        commitPatch.lastWorkDurationSec = secLeft;
      } else if (state.mode === 'done' && !state.isBreak) {
        commitPatch.lastWorkDurationSec = nextWorkSec;
      }
      commit(commitPatch);
      startTimer();
    });
  }

  var pauseBtn = root.querySelector('[data-pomodoro-pause]');
  if (pauseBtn) {
    pauseBtn.addEventListener('click', function () {
      if (state.mode !== 'running') {
        return;
      }
      var left = remainingSec(state);
      stopTimer();
      commit({
        mode: 'paused',
        durationSec: state.durationSec,
        endsAt: null,
        pausedRemainingSec: left,
        isBreak: state.isBreak,
      });
    });
  }

  var resetBtn = root.querySelector('[data-pomodoro-reset]');
  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      stopTimer();
      var workSec = DEFAULT_WORK_SEC;
      if (!state.isBreak) {
        workSec = state.durationSec;
      }
      commit({
        mode: 'idle',
        durationSec: workSec,
        endsAt: null,
        pausedRemainingSec: null,
        isBreak: false,
        lastWorkDurationSec: workSec,
      });
    });
  }

  var presets = root.querySelectorAll('[data-pomodoro-preset]');
  var p;
  for (p = 0; p < presets.length; p++) {
    presets[p].addEventListener('click', function (ev) {
      var btn = ev.currentTarget;
      var sec = parseSec(btn.getAttribute('data-pomodoro-preset'), DEFAULT_WORK_SEC);
      var isBreak = btn.hasAttribute('data-pomodoro-break-preset');
      stopTimer();
      var presetPatch = {
        mode: 'idle',
        durationSec: sec,
        endsAt: null,
        pausedRemainingSec: null,
        isBreak: isBreak,
      };
      if (!isBreak) {
        presetPatch.lastWorkDurationSec = sec;
      }
      commit(presetPatch);
    });
  }

  var autoCheckbox = root.querySelector('[data-pomodoro-auto-after-break]');
  if (autoCheckbox) {
    autoCheckbox.addEventListener('change', function () {
      commit({
        autoCycle: autoCheckbox.checked === true,
      });
    });
  }

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      tick();
    }
  });
}

function init() {
  var nodes = document.querySelectorAll(ROOT_SELECTOR);
  var i;
  for (i = 0; i < nodes.length; i++) {
    mount(nodes[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}