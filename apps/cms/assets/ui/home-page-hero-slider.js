var ROOT_SELECTOR = '[data-home-page-hero-slider]';
var SLIDE_SELECTOR = '[data-home-page-hero-slider-slide]';
var DOT_SELECTOR = '[data-home-page-hero-slider-dot]';
var PREV_SELECTOR = '[data-home-page-hero-slider-prev]';
var NEXT_SELECTOR = '[data-home-page-hero-slider-next]';
var AUTOPLAY_MS = 5000;
var SWIPE_MIN_PX = 48;

function parseIndex(raw) {
  if (raw === null || raw === '') {
    return 0;
  }
  var n = parseInt(raw, 10);
  if (isNaN(n)) {
    return 0;
  }
  return n;
}

function setActiveSlide(root, index) {
  var slides = root.querySelectorAll(SLIDE_SELECTOR);
  var dots = root.querySelectorAll(DOT_SELECTOR);
  var count = slides.length;
  var i;
  var active = index;
  if (count < 1) {
    return;
  }
  if (active < 0) {
    active = count - 1;
  }
  if (active >= count) {
    active = 0;
  }

  for (i = 0; i < slides.length; i = i + 1) {
    var slide = slides[i];
    var isActive = i === active;
    if (isActive) {
      slide.classList.add('is-active');
      slide.setAttribute('aria-hidden', 'false');
    } else {
      slide.classList.remove('is-active');
      slide.setAttribute('aria-hidden', 'true');
    }
  }

  for (i = 0; i < dots.length; i = i + 1) {
    var dot = dots[i];
    if (i === active) {
      dot.classList.add('is-active');
      dot.setAttribute('aria-current', 'true');
    } else {
      dot.classList.remove('is-active');
      dot.removeAttribute('aria-current');
    }
  }

  root.setAttribute('data-home-page-hero-slider-index', String(active));
}

function getActiveIndex(root) {
  return parseIndex(root.getAttribute('data-home-page-hero-slider-index'));
}

function stopAutoplay(root) {
  var timerId = root._homePageHeroSliderTimer;
  if (timerId !== null && timerId !== undefined) {
    window.clearInterval(timerId);
    root._homePageHeroSliderTimer = null;
  }
}

function startAutoplay(root) {
  stopAutoplay(root);
  if (root.getAttribute('data-home-page-hero-slider-autoplay') === '0') {
    return;
  }
  root._homePageHeroSliderTimer = window.setInterval(function () {
    var next = getActiveIndex(root) + 1;
    setActiveSlide(root, next);
  }, AUTOPLAY_MS);
}

function playNavNudge(btn, direction) {
  var nudgeClass = 'is-nudge-left';
  if (direction === 'next') {
    nudgeClass = 'is-nudge-right';
  }
  btn.classList.remove('is-nudge-left', 'is-nudge-right');
  void btn.offsetWidth;
  btn.classList.add(nudgeClass);
}

function bindNavNudgeCleanup(btn) {
  if (btn.getAttribute('data-home-page-hero-slider-nudge-bound') === '1') {
    return;
  }
  btn.setAttribute('data-home-page-hero-slider-nudge-bound', '1');
  btn.addEventListener('animationend', function () {
    btn.classList.remove('is-nudge-left', 'is-nudge-right');
  });
}

function bindTouchSwipe(root) {
  var touchStartX = null;

  root.addEventListener(
    'touchstart',
    function (event) {
      if (event.touches.length < 1) {
        return;
      }
      touchStartX = event.touches[0].clientX;
      stopAutoplay(root);
    },
    { passive: true }
  );

  root.addEventListener(
    'touchend',
    function (event) {
      if (touchStartX === null) {
        startAutoplay(root);
        return;
      }
      if (event.changedTouches.length < 1) {
        touchStartX = null;
        startAutoplay(root);
        return;
      }
      var delta = event.changedTouches[0].clientX - touchStartX;
      touchStartX = null;
      if (Math.abs(delta) < SWIPE_MIN_PX) {
        startAutoplay(root);
        return;
      }
      if (delta < 0) {
        setActiveSlide(root, getActiveIndex(root) + 1);
      } else {
        setActiveSlide(root, getActiveIndex(root) - 1);
      }
      startAutoplay(root);
    },
    { passive: true }
  );
}

function initHomePageHeroSlider(root) {
  if (root.getAttribute('data-home-page-hero-slider-bound') === '1') {
    return;
  }
  root.setAttribute('data-home-page-hero-slider-bound', '1');

  var slides = root.querySelectorAll(SLIDE_SELECTOR);
  if (slides.length < 1) {
    return;
  }

  setActiveSlide(root, 0);
  startAutoplay(root);
  bindTouchSwipe(root);

  var prevBtn = root.querySelector(PREV_SELECTOR);
  if (prevBtn !== null) {
    bindNavNudgeCleanup(prevBtn);
    prevBtn.addEventListener('click', function () {
      playNavNudge(prevBtn, 'prev');
      stopAutoplay(root);
      setActiveSlide(root, getActiveIndex(root) - 1);
      startAutoplay(root);
    });
  }

  var nextBtn = root.querySelector(NEXT_SELECTOR);
  if (nextBtn !== null) {
    bindNavNudgeCleanup(nextBtn);
    nextBtn.addEventListener('click', function () {
      playNavNudge(nextBtn, 'next');
      stopAutoplay(root);
      setActiveSlide(root, getActiveIndex(root) + 1);
      startAutoplay(root);
    });
  }

  var dots = root.querySelectorAll(DOT_SELECTOR);
  var di;
  for (di = 0; di < dots.length; di = di + 1) {
    dots[di].addEventListener('click', function () {
      var idx = parseIndex(this.getAttribute('data-home-page-hero-slider-dot-index'));
      stopAutoplay(root);
      setActiveSlide(root, idx);
      startAutoplay(root);
    });
  }

  root.addEventListener('mouseenter', function () {
    stopAutoplay(root);
  });
  root.addEventListener('mouseleave', function () {
    startAutoplay(root);
  });

  root.addEventListener('focusin', function () {
    stopAutoplay(root);
  });
  root.addEventListener('focusout', function () {
    startAutoplay(root);
  });
}

function initAllHomePageHeroSliders() {
  var roots = document.querySelectorAll(ROOT_SELECTOR);
  var i;
  for (i = 0; i < roots.length; i = i + 1) {
    initHomePageHeroSlider(roots[i]);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initAllHomePageHeroSliders);
} else {
  initAllHomePageHeroSliders();
}