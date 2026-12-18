/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Front-end runtime: tabs, accordions, sliders, menus, counters, countdowns, forms, popups,
// lightbox, entrance animations and sticky headers. No dependencies.
(function () {
  'use strict';
  if (window.FlexiBuildRuntime) return;
  const EDITOR = !!window.FLX_EDITOR_CANVAS;
  const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
  const once = (el, key) => {
    const k = 'flxi' + key;
    if (el.dataset[k] === '1') return false;
    el.dataset[k] = '1';
    return true;
  };
  const store = {
    get(k, session) {
      try {
        return (session ? sessionStorage : localStorage).getItem(k);
      } catch (e) {
        return null;
      }
    },
    set(k, v, session) {
      try {
        (session ? sessionStorage : localStorage).setItem(k, v);
      } catch (e) {}
    },
  };
  document.documentElement.classList.add('flx-js');

  // ---------------------------------------------------------------- tabs
  function tabs(root) {
    $$('[data-flx-tabs]', root).forEach((el) => {
      const btns = $$(':scope > .flx-tabs__nav > .flx-tabs__btn', el);
      const panels = $$(':scope > .flx-tabs__panels > .flx-tabs__panel', el);
      const show = (i) => {
        btns.forEach((b, j) => {
          b.classList.toggle('is-active', i === j);
          b.setAttribute('aria-selected', i === j ? 'true' : 'false');
        });
        panels.forEach((p, j) => p.classList.toggle('is-active', i === j));
      };
      const current = Math.max(0, btns.findIndex((b) => b.classList.contains('is-active')));
      show(current);
      if (!once(el, 'Tabs')) return;
      el.addEventListener('click', (e) => {
        const b = e.target.closest('.flx-tabs__btn');
        if (!b || b.closest('[data-flx-tabs]') !== el) return;
        show(parseInt(b.dataset.flxTab, 10) || 0);
      });
    });
  }

  // ---------------------------------------------------------------- accordion
  function accordion(root) {
    $$('[data-flx-accordion]', root).forEach((el) => {
      const items = $$(':scope > .flx-accordion-item', el);
      if (once(el, 'Acc')) {
        if (el.hasAttribute('data-flx-first-open') && items[0]) setOpen(items[0], true, true);
        el.addEventListener('click', (e) => {
          const t = e.target.closest('.flx-accordion__title');
          if (!t || t.closest('[data-flx-accordion]') !== el) return;
          const item = t.parentElement;
          const open = !item.classList.contains('is-open');
          if (el.dataset.flxAccordion === 'single') $$(':scope > .flx-accordion-item', el).forEach((x) => x !== item && setOpen(x, false));
          setOpen(item, open);
        });
      } else {
        items.forEach((it) => {
          if (it.classList.contains('is-open')) it.querySelector('.flx-accordion__body').style.height = 'auto';
        });
      }
    });
  }
  function setOpen(item, open, instant) {
    const body = item.querySelector(':scope > .flx-accordion__body');
    const title = item.querySelector(':scope > .flx-accordion__title');
    if (!body) return;
    item.classList.toggle('is-open', open);
    title && title.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (instant || EDITOR) {
      body.style.height = open ? 'auto' : '0px';
      return;
    }
    const h = body.scrollHeight;
    body.style.height = open ? '0px' : h + 'px';
    requestAnimationFrame(() => {
      body.style.height = open ? h + 'px' : '0px';
    });
    const done = () => {
      if (item.classList.contains('is-open')) body.style.height = 'auto';
      body.removeEventListener('transitionend', done);
    };
    body.addEventListener('transitionend', done);
  }

  // ---------------------------------------------------------------- advanced slider (Pro)
  function advSlider(root) {
    $$('[data-flx-aslider]', root).forEach((el) => {
      const viewport = el.querySelector('.flx-aslider__viewport');
      if (!viewport) return;
      const slides = $$(':scope > .flx-aslider__slide', viewport);
      const n = slides.length;
      if (!once(el, 'ASlider')) return;
      let cfg = {};
      try {
        cfg = JSON.parse(el.dataset.flxAslider || '{}');
      } catch (e) {}
      const slideFx = cfg.effect === 'slide';
      const axis = cfg.dir === 'v' ? 'Y' : 'X';
      const dots = $$('.flx-aslider__dot', el);
      const thumbs = $$('.flx-aslider__thumb', el);
      const current = el.querySelector('.flx-aslider__current');
      const bar = el.querySelector('.flx-aslider__progress span');
      let cur = Math.max(0, slides.findIndex((s) => s.classList.contains('is-active')));
      let busy = false;
      const media = (s, play) => {
        const v = s.querySelector('.flx-aslider__bg video');
        if (!v) return;
        if (play) {
          v.preload = 'auto';
          const p = v.play();
          if (p && p.catch) p.catch(() => {});
        } else v.pause();
      };
      const mark = () => {
        slides.forEach((s, i) => {
          s.classList.toggle('is-active', i === cur);
          if (i === cur) s.removeAttribute('aria-hidden');
          else s.setAttribute('aria-hidden', 'true');
          s.querySelectorAll('a,button').forEach((a) => (i === cur ? a.removeAttribute('tabindex') : a.setAttribute('tabindex', '-1')));
        });
        dots.forEach((d, i) => d.classList.toggle('is-active', i === cur));
        thumbs.forEach((d, i) => d.classList.toggle('is-active', i === cur));
        if (current) current.textContent = String(cur + 1);
      };
      if (slideFx) slides.forEach((s, i) => (s.style.transform = i === cur ? 'none' : `translate${axis}(100%)`));
      mark();
      media(slides[cur], true);
      const restartBar = () => {
        if (!bar) return;
        bar.style.animation = 'none';
        void bar.offsetWidth;
        bar.style.animation = '';
      };
      const go = (to, dir) => {
        if (n < 2 || busy) return;
        if (!cfg.loop && (to < 0 || to >= n)) return;
        to = (to + n) % n;
        if (to === cur) return;
        dir = dir || (to > cur ? 1 : -1);
        const from = slides[cur];
        const next = slides[to];
        if (slideFx) {
          busy = true;
          next.style.transition = 'none';
          next.style.transform = `translate${axis}(${dir * 100}%)`;
          void next.offsetWidth;
          next.style.transition = '';
          from.style.transform = `translate${axis}(${-dir * 100}%)`;
          next.style.transform = 'none';
          const speed = parseFloat(getComputedStyle(el).getPropertyValue('--flx-as-speed')) || 800;
          setTimeout(() => (busy = false), Math.min(speed, 2000));
        }
        from.classList.add('is-leaving');
        setTimeout(() => from.classList.remove('is-leaving'), 2000);
        media(from, false);
        cur = to;
        mark();
        media(next, true);
        restartBar();
      };
      const next = () => go(cur + 1, 1);
      const prev = () => go(cur - 1, -1);
      el.addEventListener('click', (e) => {
        if (e.target.closest('.flx-aslider__arrow--prev')) return prev();
        if (e.target.closest('.flx-aslider__arrow--next')) return next();
        const d = e.target.closest('.flx-aslider__dot, .flx-aslider__thumb');
        if (d) {
          const list = d.classList.contains('flx-aslider__dot') ? dots : thumbs;
          const i = list.indexOf(d);
          if (i > -1) go(i, i > cur ? 1 : -1);
        }
      });
      if (cfg.keyboard && !EDITOR) {
        el.addEventListener('keydown', (e) => {
          if (e.target.closest('input,textarea,select')) return;
          if (e.key === 'ArrowRight' || e.key === 'ArrowDown') (e.preventDefault(), next());
          if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') (e.preventDefault(), prev());
        });
      }
      if (cfg.swipe && !EDITOR && n > 1) {
        let sx = null;
        let sy = 0;
        let moved = false;
        viewport.addEventListener('pointerdown', (e) => {
          if (e.button !== 0) return;
          sx = e.clientX;
          sy = e.clientY;
          moved = false;
        });
        viewport.addEventListener('pointerup', (e) => {
          if (sx === null) return;
          const dx = e.clientX - sx;
          const dy = e.clientY - sy;
          sx = null;
          const d = cfg.dir === 'v' && slideFx ? dy : dx;
          if (Math.abs(d) > 45 && Math.abs(d) > Math.abs(cfg.dir === 'v' && slideFx ? dx : dy)) {
            moved = true;
            d < 0 ? next() : prev();
          }
        });
        viewport.addEventListener('pointercancel', () => (sx = null));
        // A swipe must not also follow the slide's link.
        viewport.addEventListener('click', (e) => moved && (e.preventDefault(), (moved = false)), true);
        viewport.addEventListener('dragstart', (e) => e.preventDefault());
      }
      if (cfg.autoplay && !EDITOR && n > 1) {
        let paused = false;
        let timer = null;
        const interval = () => (parseFloat(getComputedStyle(el).getPropertyValue('--flx-as-interval')) || 6) * 1000;
        const setPaused = (p) => {
          paused = p;
          el.classList.toggle('is-paused', p);
        };
        if (cfg.pause) {
          el.addEventListener('mouseenter', () => setPaused(true));
          el.addEventListener('mouseleave', () => setPaused(false));
          el.addEventListener('focusin', () => setPaused(true));
          el.addEventListener('focusout', (e) => !el.contains(e.relatedTarget) && setPaused(false));
        }
        if (bar) {
          // The progress bar's animation is the clock, so pausing it pauses the slider exactly.
          bar.addEventListener('animationend', () => !paused && !document.hidden && next());
          el.classList.add('is-playing');
          document.addEventListener('visibilitychange', () => el.classList.toggle('is-paused', document.hidden || paused));
        } else {
          timer = setInterval(() => !paused && !document.hidden && next(), interval());
        }
        if (!cfg.loop) {
          const stopAtEnd = () => cur === n - 1 && (el.classList.remove('is-playing'), timer && clearInterval(timer));
          el.addEventListener('click', stopAtEnd);
        }
      }
      // Off screen: pause the video background.
      if ('IntersectionObserver' in window) {
        new IntersectionObserver((es) => es.forEach((en) => media(slides[cur], en.isIntersecting))).observe(el);
      }
    });
  }

  // ---------------------------------------------------------------- slider
  function slider(root) {
    $$('[data-flx-slider]', root).forEach((el) => {
      const track = el.querySelector(':scope > .flx-slider__track');
      if (!track) return;
      let cfg = {};
      try {
        cfg = JSON.parse(el.dataset.flxSlider || '{}');
      } catch (e) {}
      const slides = () => $$(':scope > .flx-slider__slide', track);
      const perView = () => parseInt(getComputedStyle(el).getPropertyValue('--flx-per'), 10) || 1;
      const step = () => {
        const s = slides()[0];
        if (!s) return track.clientWidth;
        const gap = parseFloat(getComputedStyle(track).columnGap || getComputedStyle(track).gap) || 0;
        return s.getBoundingClientRect().width + gap;
      };
      const pageCount = () => Math.max(1, slides().length - perView() + 1);
      const index = () => Math.round(track.scrollLeft / step());
      const go = (i) => {
        const n = pageCount();
        if (cfg.loop) i = (i + n) % n;
        i = Math.max(0, Math.min(n - 1, i));
        track.scrollTo({ left: i * step(), behavior: 'smooth' });
      };
      const dotsEl = el.querySelector(':scope > .flx-slider__dots');
      const renderDots = () => {
        if (!dotsEl) return;
        const n = pageCount();
        if (dotsEl.children.length !== n) {
          dotsEl.innerHTML = '';
          for (let i = 0; i < n; i++) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'flx-slider__dot';
            b.setAttribute('aria-label', 'Go to slide ' + (i + 1));
            b.addEventListener('click', () => go(i));
            dotsEl.appendChild(b);
          }
        }
        const cur = index();
        Array.from(dotsEl.children).forEach((d, i) => d.classList.toggle('is-active', i === cur));
      };
      renderDots();
      if (!once(el, 'Slider')) return;
      el.addEventListener('click', (e) => {
        if (e.target.closest('.flx-slider__arrow--prev')?.parentElement === el) go(index() - 1);
        if (e.target.closest('.flx-slider__arrow--next')?.parentElement === el) go(index() + 1);
      });
      let t;
      track.addEventListener('scroll', () => {
        clearTimeout(t);
        t = setTimeout(renderDots, 60);
      }, { passive: true });
      window.addEventListener('resize', renderDots);
      if (cfg.autoplay && !EDITOR) {
        let paused = false;
        el.addEventListener('mouseenter', () => (paused = true));
        el.addEventListener('mouseleave', () => (paused = false));
        setInterval(() => !paused && !document.hidden && go(index() + 1 >= pageCount() ? 0 : index() + 1), Math.max(1.5, cfg.interval || 5) * 1000);
      }
    });
  }

  // ---------------------------------------------------------------- menu
  function menus(root) {
    $$('[data-flx-menu]', root).forEach((el) => {
      if (!once(el, 'Menu')) return;
      el.addEventListener('click', (e) => {
        const t = e.target.closest('.flx-menu__toggle');
        if (t && t.closest('[data-flx-menu]') === el) {
          const open = !el.classList.contains('is-open');
          el.classList.toggle('is-open', open);
          t.setAttribute('aria-expanded', open ? 'true' : 'false');
          document.documentElement.classList.toggle('flx-menu-locked', open && el.classList.contains('flx-menu--m-fullscreen'));
          return;
        }
        const c = e.target.closest('.flx-menu__caret');
        if (c) {
          const li = c.parentElement;
          const open = !li.classList.contains('is-open');
          li.classList.toggle('is-open', open);
          c.setAttribute('aria-expanded', open ? 'true' : 'false');
          return;
        }
        if (e.target.closest('.flx-menu__link') && el.classList.contains('is-open') && !EDITOR) {
          el.classList.remove('is-open');
          document.documentElement.classList.remove('flx-menu-locked');
        }
      });
    });
  }

  // ---------------------------------------------------------------- counters & countdown
  function counters(root) {
    const els = $$('[data-flx-count]', root).filter((el) => once(el, 'Count'));
    const fmt = (el, v) => (el.hasAttribute('data-flx-sep') ? Math.round(v).toLocaleString('en-US') : String(Math.round(v)));
    if (EDITOR || !('IntersectionObserver' in window)) return;
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (!en.isIntersecting) return;
        io.unobserve(en.target);
        const el = en.target;
        const to = parseFloat(el.dataset.flxCount) || 0;
        const from = parseFloat(el.dataset.flxFrom) || 0;
        const dur = (parseFloat(el.dataset.flxDuration) || 2) * 1000;
        const t0 = performance.now();
        const tick = (t) => {
          const p = Math.min(1, (t - t0) / dur);
          el.textContent = fmt(el, from + (to - from) * (1 - Math.pow(1 - p, 3)));
          if (p < 1) requestAnimationFrame(tick);
        };
        el.textContent = fmt(el, from);
        requestAnimationFrame(tick);
      });
    }, { threshold: 0.4 });
    els.forEach((el) => io.observe(el));
  }

  function countdowns(root) {
    $$('[data-flx-countdown]', root).forEach((el) => {
      if (!once(el, 'Cd')) return;
      const end = new Date(el.dataset.flxCountdown).getTime();
      const set = (u, v) => {
        const n = el.querySelector('[data-u="' + u + '"]');
        if (n) n.textContent = String(v).padStart(2, '0');
      };
      const tick = () => {
        let s = Math.max(0, Math.floor((end - Date.now()) / 1000));
        if (!s && !EDITOR && el.dataset.flxExpired) {
          el.innerHTML = '<div class="flx-countdown__expired">' + el.dataset.flxExpired.replace(/</g, '&lt;') + '</div>';
          return clearInterval(iv);
        }
        set('d', Math.floor(s / 86400));
        s %= 86400;
        set('h', Math.floor(s / 3600));
        s %= 3600;
        set('m', Math.floor(s / 60));
        set('s', s % 60);
      };
      const iv = setInterval(tick, 1000);
      tick();
    });
  }

  // ---------------------------------------------------------------- forms
  function getCookie(name) {
    const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }
  function forms(root) {
    $$('form[data-flx-form]', root).forEach((form) => {
      if (EDITOR || !once(form, 'Form')) return;
      const t = form.querySelector('[name="_flx_t"]');
      if (t) t.value = String(Date.now());
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const msg = form.querySelector('.flx-form__message');
        $$('.flx-form__field', form).forEach((f) => f.classList.remove('has-error'));
        $$('.flx-form__error', form).forEach((x) => (x.textContent = ''));
        let bad = false;
        $$('input,select,textarea', form).forEach((inp) => {
          if (inp.type === 'hidden' || inp.closest('.flx-form__hp') || inp.checkValidity()) return;
          bad = true;
          const f = inp.closest('.flx-form__field');
          if (f) {
            f.classList.add('has-error');
            const er = f.querySelector('.flx-form__error');
            if (er && !er.textContent) er.textContent = inp.validationMessage;
          }
        });
        if (bad) {
          msg.className = 'flx-form__message is-error';
          msg.textContent = 'Please check the highlighted fields.';
          return;
        }
        const btn = form.querySelector('[type="submit"]');
        btn && btn.setAttribute('disabled', '');
        form.classList.add('is-sending');
        try {
          const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
          const xsrf = getCookie('XSRF-TOKEN');
          if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;
          const meta = document.querySelector('meta[name="csrf-token"]');
          if (meta && meta.content) headers['X-CSRF-TOKEN'] = meta.content;
          const res = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), headers, credentials: 'same-origin' });
          const json = await res.json().catch(() => ({ ok: false, message: 'Something went wrong. Please try again.' }));
          if (json.ok) {
            msg.className = 'flx-form__message is-success';
            msg.textContent = json.message || 'Thanks!';
            form.reset();
            form.classList.add('is-sent');
            form.dispatchEvent(new CustomEvent('flx:form-sent', { bubbles: true, detail: json }));
            if (json.redirect) setTimeout(() => (window.location.href = json.redirect), 600);
          } else {
            msg.className = 'flx-form__message is-error';
            msg.textContent = res.status === 419 ? 'Your session expired — please reload the page and try again.' : json.message || 'Please check the form.';
            Object.entries(json.errors || {}).forEach(([name, text]) => {
              const f = form.querySelector('[data-field="' + name + '"]');
              if (f) {
                f.classList.add('has-error');
                f.querySelector('.flx-form__error').textContent = text;
              }
            });
          }
        } catch (err) {
          msg.className = 'flx-form__message is-error';
          msg.textContent = 'Network error. Please try again.';
        }
        form.classList.remove('is-sending');
        btn && btn.removeAttribute('disabled');
      });
    });
  }

  // ---------------------------------------------------------------- popups
  const popups = {};
  let lastFocus = null;
  function openPopup(id, manual) {
    const el = document.getElementById('flx-popup-' + id);
    if (!el || el.classList.contains('is-open')) return;
    let cfg = {};
    try {
      cfg = JSON.parse(el.dataset.flxPopup || '{}');
    } catch (e) {}
    if (!manual && !allowed(cfg)) return;
    lastFocus = document.activeElement;
    el.hidden = false;
    requestAnimationFrame(() => el.classList.add('is-open'));
    document.documentElement.classList.add('flx-popup-open');
    remember(cfg);
    init(el);
    const f = el.querySelector('input,button,a,select,textarea');
    setTimeout(() => f && f.focus({ preventScroll: true }), 50);
    el.dispatchEvent(new CustomEvent('flx:popup-open', { bubbles: true, detail: { id } }));
  }
  function closePopup(el) {
    if (!el) return;
    el.classList.remove('is-open');
    setTimeout(() => (el.hidden = true), 250);
    if (!$$('.flx-popup.is-open').length) document.documentElement.classList.remove('flx-popup-open');
    lastFocus && lastFocus.focus && lastFocus.focus({ preventScroll: true });
  }
  function allowed(cfg) {
    const key = 'flx-popup-' + cfg.id;
    switch (cfg.frequency) {
      case 'always':
        return true;
      case 'once':
        return !store.get(key);
      case 'days': {
        const at = parseInt(store.get(key) || '0', 10);
        return !at || Date.now() - at > (cfg.days || 7) * 864e5;
      }
      default:
        return !store.get(key, true);
    }
  }
  function remember(cfg) {
    const key = 'flx-popup-' + cfg.id;
    if (cfg.frequency === 'session' || !cfg.frequency) store.set(key, '1', true);
    else if (cfg.frequency !== 'always') store.set(key, String(Date.now()));
  }
  function setupPopups() {
    if (EDITOR) return;
    $$('.flx-popup[data-flx-popup]').forEach((el) => {
      if (!once(el, 'Popup')) return;
      let cfg = {};
      try {
        cfg = JSON.parse(el.dataset.flxPopup || '{}');
      } catch (e) {}
      popups[cfg.id] = cfg;
      const open = () => openPopup(cfg.id);
      switch (cfg.trigger) {
        case 'load':
          open();
          break;
        case 'delay':
          setTimeout(open, (cfg.delay || 0) * 1000);
          break;
        case 'scroll': {
          const on = () => {
            const p = (window.scrollY / Math.max(1, document.documentElement.scrollHeight - window.innerHeight)) * 100;
            if (p >= (cfg.scroll || 50)) {
              window.removeEventListener('scroll', on);
              open();
            }
          };
          window.addEventListener('scroll', on, { passive: true });
          break;
        }
        case 'exit':
          document.addEventListener('mouseout', function on(e) {
            if (!e.relatedTarget && e.clientY < 10) {
              document.removeEventListener('mouseout', on);
              open();
            }
          });
          break;
        case 'inactivity': {
          let t;
          const reset = () => {
            clearTimeout(t);
            t = setTimeout(open, (cfg.inactivity || 30) * 1000);
          };
          ['mousemove', 'keydown', 'scroll', 'touchstart'].forEach((ev) => window.addEventListener(ev, reset, { passive: true }));
          reset();
          break;
        }
      }
      if (cfg.selector) {
        document.addEventListener('click', (e) => {
          try {
            if (e.target.closest(cfg.selector)) {
              e.preventDefault();
              openPopup(cfg.id, true);
            }
          } catch (err) {}
        });
      }
      el.addEventListener('click', (e) => {
        if (e.target.closest('[data-flx-popup-close]') || (cfg.overlayClose !== false && e.target.hasAttribute('data-flx-popup-close-overlay'))) {
          e.preventDefault();
          closePopup(el);
        }
      });
    });
  }

  // ---------------------------------------------------------------- lightbox
  let lb = null;
  function lightbox(group, index) {
    const items = group;
    let i = index;
    if (!lb) {
      lb = document.createElement('div');
      lb.className = 'flx-lightbox';
      lb.innerHTML = '<button type="button" class="flx-lightbox__close" aria-label="Close">×</button><button type="button" class="flx-lightbox__prev" aria-label="Previous">‹</button><figure><img alt=""><figcaption></figcaption></figure><button type="button" class="flx-lightbox__next" aria-label="Next">›</button>';
      document.body.appendChild(lb);
    }
    const img = lb.querySelector('img');
    const cap = lb.querySelector('figcaption');
    const show = () => {
      img.src = items[i].href;
      cap.textContent = items[i].dataset.caption || '';
      lb.classList.toggle('is-single', items.length < 2);
    };
    lb.onclick = (e) => {
      if (e.target.closest('.flx-lightbox__prev')) (i = (i - 1 + items.length) % items.length), show();
      else if (e.target.closest('.flx-lightbox__next')) (i = (i + 1) % items.length), show();
      else if (e.target === lb || e.target.closest('.flx-lightbox__close')) lb.classList.remove('is-open');
    };
    show();
    lb.classList.add('is-open');
  }

  // ---------------------------------------------------------------- animations
  let animIO = null;
  const animPending = new Set();
  function reveal(el) {
    if (!animPending.has(el)) return;
    animPending.delete(el);
    if (animIO) animIO.unobserve(el);
    if (el.dataset.flxAnimDuration) el.style.transitionDuration = el.dataset.flxAnimDuration + 'ms';
    if (el.dataset.flxAnimDelay) el.style.transitionDelay = el.dataset.flxAnimDelay + 'ms';
    // Let the browser paint the start state (moved / scaled / hidden) first, so the motion is visible
    // even for elements that are already on screen when the page loads.
    void el.offsetWidth;
    requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('is-in')));
  }
  // Elements jumped past (anchor links, fast scrolling, reloading half-way down) never "intersect":
  // reveal everything that is in view or above it.
  let animScrollT = 0;
  function revealPassed() {
    animScrollT = 0;
    const h = window.innerHeight;
    animPending.forEach((el) => {
      if (el.getBoundingClientRect().top < h) reveal(el);
    });
  }
  function animations(root) {
    if (EDITOR) return;
    const els = $$('[data-flx-anim]', root).filter((el) => once(el, 'Anim'));
    if (!els.length) return;
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      els.forEach((el) => el.classList.add('is-in'));
      return;
    }
    if (!animIO) {
      animIO = new IntersectionObserver(
        (entries) => entries.forEach((en) => (en.isIntersecting || en.boundingClientRect.bottom < 0) && reveal(en.target)),
        { threshold: 0.12, rootMargin: '0px 0px -40px 0px' }
      );
      window.addEventListener('scroll', () => animPending.size && !animScrollT && (animScrollT = setTimeout(revealPassed, 120)), { passive: true });
    }
    els.forEach((el) => {
      el.classList.add('flx-anim--' + el.dataset.flxAnim);
      animPending.add(el);
      animIO.observe(el);
    });
  }

  // ---------------------------------------------------------------- scroll effects
  // data-flx-scroll="parallax|parallax-down|fade|scale|rotate|slide-left|slide-right", speed 1–10.
  // p goes from -1 (element entering at the bottom) through 0 (centred) to 1 (leaving at the top).
  let scrollEls = [];
  let scrollRaf = 0;
  function scrollFrame() {
    scrollRaf = 0;
    const h = window.innerHeight;
    scrollEls.forEach((el) => {
      const r = el.getBoundingClientRect();
      if (r.bottom < -200 || r.top > h + 200) return;
      const p = Math.max(-1, Math.min(1, (h / 2 - (r.top + r.height / 2)) / (h / 2 + r.height / 2)));
      const k = Math.max(1, Math.min(10, parseFloat(el.dataset.flxScrollSpeed) || 5)) / 5;
      const fx = el.dataset.flxScroll;
      let t = '';
      let o = '';
      if (fx === 'parallax') t = `translate3d(0,${(-p * 60 * k).toFixed(1)}px,0)`;
      else if (fx === 'parallax-down') t = `translate3d(0,${(p * 60 * k).toFixed(1)}px,0)`;
      else if (fx === 'fade') o = String(Math.max(0, 1 - Math.abs(p) * 0.9 * k).toFixed(3));
      else if (fx === 'scale') t = `scale(${(1 - Math.abs(p) * 0.12 * k).toFixed(3)})`;
      else if (fx === 'rotate') t = `rotate(${(p * 8 * k).toFixed(2)}deg)`;
      else if (fx === 'slide-left') t = `translate3d(${(p * 80 * k).toFixed(1)}px,0,0)`;
      else if (fx === 'slide-right') t = `translate3d(${(-p * 80 * k).toFixed(1)}px,0,0)`;
      else if (fx === 'blur') el.style.filter = `blur(${(Math.abs(p) * 6 * k).toFixed(1)}px)`;
      el.style.transform = t;
      if (o) el.style.opacity = o;
    });
  }
  function scrollEffects(root) {
    if (EDITOR || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const els = $$('[data-flx-scroll]', root).filter((el) => once(el, 'Scroll'));
    if (!els.length) return;
    if (!scrollEls.length) {
      const req = () => scrollRaf || (scrollRaf = requestAnimationFrame(scrollFrame));
      window.addEventListener('scroll', req, { passive: true });
      window.addEventListener('resize', req);
    }
    scrollEls = scrollEls.concat(els);
    scrollFrame();
  }

  // ---------------------------------------------------------------- sticky header
  function sticky() {
    if (EDITOR) return;
    const h = document.querySelector('.flx-header--sticky');
    if (!h || !once(h, 'Sticky')) return;
    let last = 0;
    // A shrinking header that sits in the page flow makes the page shorter when it shrinks, which pulls the
    // scroll position back above the trigger and makes it grow again — the header "jumps". The amount it shrinks
    // is measured once (transitions off) and given back as margin below it, so the page never moves.
    const shrink = h.classList.contains('flx-header--shrink');
    let delta = -1;
    const inFlow = () => { const p = getComputedStyle(h).position; return p === 'sticky' || p === 'relative' || p === 'static'; };
    const measure = () => {
      if (!shrink || !inFlow()) return 0;
      const was = h.classList.contains('is-scrolled'), mb = h.style.marginBottom, root = document.documentElement.style, anchor = root.overflowAnchor;
      root.overflowAnchor = 'none';   // the brief height change must not move the scroll position
      h.classList.add('flx-measuring');
      h.style.marginBottom = '';
      h.classList.remove('is-scrolled');
      const full = h.offsetHeight;
      h.classList.add('is-scrolled');
      const small = h.offsetHeight;
      h.classList.toggle('is-scrolled', was);
      h.style.marginBottom = mb;
      void h.offsetHeight;
      h.classList.remove('flx-measuring');
      root.overflowAnchor = anchor;
      return Math.max(0, full - small);
    };
    const apply = (scrolled) => {
      h.classList.toggle('is-scrolled', scrolled);
      if (!shrink) return;
      if (delta < 0) delta = measure();
      h.style.marginBottom = scrolled && delta ? delta + 'px' : '';
    };
    const on = () => {
      const y = window.scrollY;
      const scrolled = y > 10;
      if (scrolled !== h.classList.contains('is-scrolled')) apply(scrolled);
      if (h.classList.contains('flx-header--hide')) h.classList.toggle('is-hidden', y > last && y > 200);
      last = y;
    };
    window.addEventListener('scroll', on, { passive: true });
    if (shrink) {
      delta = measure();   // once, up front, so the first shrink is already balanced
      let t;
      window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(() => { delta = -1; apply(h.classList.contains('is-scrolled')); }, 120); });
    }
    on();
  }

  // ---------------------------------------------------------------- misc delegated clicks
  function globalClicks() {
    if (!once(document.documentElement, 'Clicks')) return;
    document.addEventListener('click', (e) => {
      if (EDITOR) return;
      const op = e.target.closest('[data-flx-open-popup], a[href^="#flx-popup-"]');
      if (op) {
        e.preventDefault();
        openPopup(op.dataset.flxOpenPopup || op.getAttribute('href').replace('#flx-popup-', ''), true);
        return;
      }
      const cl = e.target.closest('[data-flx-popup-close]');
      if (cl) {
        e.preventDefault();
        closePopup(cl.closest('.flx-popup'));
        return;
      }
      const sc = e.target.closest('a[data-flx-scroll]');
      if (sc) {
        const t = document.getElementById(sc.getAttribute('href').slice(1));
        if (t) {
          e.preventDefault();
          t.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        return;
      }
      const lbA = e.target.closest('a[data-flx-lightbox]');
      if (lbA) {
        e.preventDefault();
        const g = lbA.dataset.flxLightbox;
        const group = g ? $$('a[data-flx-lightbox="' + g + '"]') : [lbA];
        lightbox(group, Math.max(0, group.indexOf(lbA)));
        return;
      }
      const vc = e.target.closest('.flx-video__cover');
      if (vc) {
        const f = document.createElement('iframe');
        f.className = 'flx-video__media';
        f.src = vc.dataset.flxVideoSrc;
        f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        f.allowFullscreen = true;
        vc.replaceWith(f);
        return;
      }
      const dm = e.target.closest('[data-flx-dismiss]');
      if (dm) {
        const a = dm.closest('.flx-alert');
        a && a.remove();
        return;
      }
      const ab = e.target.closest('.flx-adminbar__toggle');
      if (ab) ab.parentElement.classList.toggle('is-open');
    });
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      const p = $$('.flx-popup.is-open').pop();
      if (p) {
        let cfg = {};
        try {
          cfg = JSON.parse(p.dataset.flxPopup || '{}');
        } catch (err) {}
        if (cfg.escClose !== false) closePopup(p);
      }
      if (lb) lb.classList.remove('is-open');
      $$('[data-flx-menu].is-open').forEach((m) => m.classList.remove('is-open'));
    });
  }

  // ---------------------------------------------------------------- full-width pages inside a template
  // CSS centres the design on the viewport; this measures the real position so it also works when the
  // template's content column is not centred, and avoids the scrollbar-width overflow of 100vw.
  function bleed() {
    if (EDITOR) return;
    const w = document.documentElement.clientWidth;
    $$('.flx-doc--bleed').forEach((el) => {
      el.style.width = w + 'px';
      el.style.marginLeft = '0px';
      const left = el.getBoundingClientRect().left;
      el.style.marginLeft = -left + 'px';
    });
  }
  let bleedT;
  window.addEventListener('resize', () => {
    clearTimeout(bleedT);
    bleedT = setTimeout(bleed, 60);
  });


  // ---------------------------------------------------------------- "Edit with FlexiBuild" in the core toolbar
  // First load: window.FLX_TOOLBAR (front:head), or the Inertia page data the CMS embeds in the page.
  function initialProps() {
    try {
      const el = document.querySelector('[data-page]');
      return el ? JSON.parse(el.getAttribute('data-page')).props || {} : {};
    } catch (e) {
      return {};
    }
  }
  let TB = window.FLX_TOOLBAR || initialProps().flexibuild_toolbar || null;
  const pathOf = (href) => {
    try {
      return new URL(href, location.href).pathname.replace(/\/+$/, '') || '/';
    } catch (e) {
      return '';
    }
  };
  /** The core front-end toolbar: the element holding its "Dashboard" link. */
  function findBar() {
    const isAdmin = (a) => /^\/admin(\/|$)/.test(pathOf(a.href));
    const links = $$('a').filter((a) => !a.closest('.flx-doc, [data-flx-toolbar], .flx-popup'));
    const dash =
      links.find((a) => isAdmin(a) && /^\s*dashboard\s*$/i.test(a.textContent || '')) ||
      links.find((a) => isAdmin(a) && /dashboard/i.test(a.textContent || '')) ||
      links.find((a) => isAdmin(a) && /edit\s*(page|entry|post)/i.test(a.textContent || ''));
    if (!dash) return null;
    const item = dash.parentElement && dash.parentElement.tagName === 'LI' ? dash.parentElement : dash;
    const edit = Array.from(item.parentElement.querySelectorAll('a')).find((a) => /edit/i.test(a.textContent || '') && isAdmin(a) && /\d/.test(pathOf(a.href)));
    return { dash, item, list: item.parentElement, edit };
  }
  function toolbarLinks(bar) {
    if (!TB) return [];
    const fresh = TB.url && pathOf(TB.url) === pathOf(location.href);
    let links = fresh ? (TB.links || []).slice() : [];
    // Navigated without fresh data: take the entry id from the core "Edit Page" link.
    if (!fresh && bar.edit && TB.base) {
      const m = pathOf(bar.edit.href).match(/\/(\d+)(?:\/|$)/);
      if (m) links = [{ label: TB.label || 'Edit with FlexiBuild', url: TB.base + m[1], main: true }];
    }
    return links;
  }
  /** Only http(s) addresses on links (never javascript: or data:). */
  function safeHref(url) {
    try {
      const u = new URL(String(url || ''), location.href);
      return u.protocol === 'http:' || u.protocol === 'https:' ? u.href : '#';
    } catch (e) {
      return '#';
    }
  }
  function placeToolbar() {
    if (EDITOR || !TB) return;
    const bar = findBar();
    $$('[data-flx-toolbar]').forEach((n) => n.remove());
    if (!bar) return;
    const links = toolbarLinks(bar);
    if (!links.length) return;
    const main = links.find((l) => l.main) || null;
    const more = links.filter((l) => l !== main);
    const ref = bar.edit ? (bar.edit.parentElement.tagName === 'LI' ? bar.edit.parentElement : bar.edit) : bar.list.lastElementChild;
    const linkClass = (bar.edit || bar.dash).className;
    const wrap = document.createElement(ref && ref.tagName === 'LI' ? 'li' : 'span');
    if (ref && ref.tagName === 'LI') wrap.className = ref.className;
    wrap.classList.add('flx-tb');
    wrap.setAttribute('data-flx-toolbar', '');
    const a = document.createElement('a');
    a.className = linkClass;
    a.classList.add('flx-tb__link');
    const look = bar.edit || bar.dash;
    if (look.getAttribute('style')) a.setAttribute('style', look.getAttribute('style'));
    a.href = safeHref(main ? main.url : more[0].url);
    a.innerHTML = '<span class="flx-tb__logo" aria-hidden="true">F</span>';
    a.appendChild(document.createTextNode(main ? main.label : TB.more || 'FlexiBuild'));
    wrap.appendChild(a);
    if (more.length) {
      a.setAttribute('aria-haspopup', 'true');
      const menu = document.createElement('div');
      menu.className = 'flx-tb__menu';
      more.forEach((l) => {
        const m = document.createElement('a');
        m.href = safeHref(l.url);
        m.textContent = l.label;
        menu.appendChild(m);
      });
      wrap.appendChild(menu);
    }
    if (ref && ref.parentElement === bar.list) ref.after(wrap);
    else bar.list.appendChild(wrap);
  }
  let tbT;
  const queueToolbar = (ms) => {
    clearTimeout(tbT);
    tbT = setTimeout(placeToolbar, ms || 60);
  };
  // Inertia visits: fresh links come in the page props.
  document.addEventListener('inertia:navigate', (e) => {
    const p = e.detail && e.detail.page && e.detail.page.props;
    if (p && typeof p.flexibuild_popups === 'string') swapPopups(p.flexibuild_popups);
    if (p && 'flexibuild_swap' in p) {
      const had = !!SWAP;
      SWAP = p.flexibuild_swap || { parts: {} };
      if (!had) watchSwap.started || ((watchSwap.started = true), observeSwap());
      setTimeout(placeSwap, 60);
    }
    if (p && p.flexibuild_toolbar) TB = p.flexibuild_toolbar;
    else if (TB) TB = Object.assign({}, TB, { url: null, links: [] });
    queueToolbar(80);
  });
  function watchToolbar() {
    if (EDITOR || !TB || !('MutationObserver' in window)) return;
    queueToolbar(0);
    new MutationObserver(() => {
      const ours = document.querySelector('[data-flx-toolbar]');
      if (!ours || !ours.isConnected) queueToolbar(120);
    }).observe(document.body, { childList: true, subtree: true });
  }

  // ---------------------------------------------------------------- swap the Template's header & footer
  // Swap mode (FlexiBuild → Settings → Headers & footers): on pages the Template draws, the server sends
  // the matching FlexiBuild header/footer in <template id="flx-swap-header|footer"> (first load) or the
  // `flexibuild_swap` page prop (Inertia visits). They go in front of / after the Template's own, which
  // are hidden — the Template's page layout (shop, cart, blog …) stays as it is.
  let SWAP = null;
  const AUTO = {
    header: ['[data-flx-swap="header"]', '.site-header', '#masthead', 'header[role="banner"]', '[role="banner"]', 'body header'],
    footer: ['[data-flx-swap="footer"]', '.site-footer', '#colophon', 'footer[role="contentinfo"]', '[role="contentinfo"]', 'body footer'],
  };
  const foreign = (el) => !el.closest('.flx-doc, .flx-popup, [data-flx-swapped], main article, .flx-tb, [data-flx-toolbar]');
  function findTemplatePart(part, sel) {
    const list = sel ? [sel] : AUTO[part];
    for (const s of list) {
      let found = [];
      try {
        found = $$(s).filter(foreign);
      } catch (e) {
        continue;
      }
      if (!found.length) continue;
      if (s === 'body header' || s === 'body footer') found = found.filter((el) => !el.closest('main'));
      if (found.length) return part === 'footer' && s === 'body footer' ? found[found.length - 1] : found[0];
    }
    return null;
  }
  function placeSwap() {
    if (EDITOR || !SWAP || !SWAP.parts) return;
    ['header', 'footer'].forEach((part) => {
      const html = SWAP.parts[part];
      const ours = document.querySelector(`[data-flx-swapped="${part}"]`);
      if (!html) {
        if (ours) ours.remove();
        $$(`[data-flx-hidden="${part}"]`).forEach((el) => el.removeAttribute('data-flx-hidden'));
        return;
      }
      const theirs = findTemplatePart(part, (SWAP.selectors || {})[part]);
      if (ours && ours.dataset.flxSrc === String(html.length) && ours.isConnected && (!theirs || theirs.hasAttribute('data-flx-hidden'))) return;
      if (ours) ours.remove();
      const box = document.createElement('div');
      box.setAttribute('data-flx-swapped', part);
      box.dataset.flxSrc = String(html.length);
      box.innerHTML = html;
      if (theirs) {
        theirs.setAttribute('data-flx-hidden', part);
        if (part === 'header') theirs.before(box);
        else theirs.after(box);
      } else if (part === 'header') {
        (document.getElementById('app') || document.body).prepend(box);
      } else (document.getElementById('app') || document.body).append(box);
      init(box);
      sticky();
    });
  }
  function readSwapTemplates() {
    const h = document.getElementById('flx-swap-header');
    const f = document.getElementById('flx-swap-footer');
    if (!h && !f) return;
    SWAP = { parts: { header: h ? h.innerHTML : null, footer: f ? f.innerHTML : null }, selectors: window.FLX_SWAP || {} };
  }
  let swapT;
  function observeSwap() {
    if (!('MutationObserver' in window)) return;
    new MutationObserver((muts) => {
      // ignore our own insertions
      if (muts.every((m) => Array.from(m.addedNodes).concat(Array.from(m.removedNodes)).every((n) => n.nodeType !== 1 || n.hasAttribute?.('data-flx-swapped')))) return;
      clearTimeout(swapT);
      swapT = setTimeout(placeSwap, 50);
    }).observe(document.body, { childList: true, subtree: true });
  }
  function watchSwap() {
    if (EDITOR) return;
    readSwapTemplates();
    if (!SWAP) return;
    placeSwap();
    watchSwap.started = true;
    observeSwap();
  }

  // ---------------------------------------------------------------- popups after Inertia visits
  /** Replace the page's popups with the ones for the page an Inertia visit landed on. */
  function swapPopups(html) {
    if (EDITOR) return;
    const box = document.createElement('div');
    box.innerHTML = html;
    const fresh = Array.from(box.querySelectorAll(':scope > .flx-popup'));
    const ids = fresh.map((el) => el.id);
    $$('.flx-popup[data-flx-popup]').forEach((el) => {
      if (!ids.includes(el.id) && !el.classList.contains('is-open')) el.remove();
    });
    fresh.forEach((el) => {
      if (!document.getElementById(el.id)) document.body.appendChild(el);
    });
    setupPopups();
    init(document);
  }
  /** ?flx_popup=12 — editors preview a popup on any page. */
  function previewPopup() {
    if (EDITOR) return;
    const m = location.search.match(/[?&]flx_popup=(\d+)/);
    if (m) setTimeout(() => openPopup(m[1], true), 300);
  }

  // ---------------------------------------------------------------- init
  function init(root) {
    bleed();
    root = root || document;
    try {
      tabs(root);
      accordion(root);
      slider(root);
      advSlider(root);
      menus(root);
      counters(root);
      countdowns(root);
      forms(root);
      animations(root);
      scrollEffects(root);
    } catch (e) {
      if (window.console) console.error('[FlexiBuild]', e);
    }
  }

  function boot() {
    globalClicks();
    init(document);
    setupPopups();
    sticky();
    watchToolbar();
    previewPopup();
    watchSwap();
    // Template front ends render content with React, possibly after this script ran.
    if (!EDITOR && 'MutationObserver' in window) {
      let t;
      new MutationObserver((muts) => {
        if (!muts.some((m) => Array.from(m.addedNodes).some((n) => n.nodeType === 1 && (n.matches?.('.flx-el, .flx-doc, .flx-popup') || n.querySelector?.('.flx-el, .flx-popup'))))) return;
        clearTimeout(t);
        t = setTimeout(() => {
          init(document);
          setupPopups();
          sticky();
        }, 30);
      }).observe(document.body, { childList: true, subtree: true });
    }
  }

  document.addEventListener('cms:content', (e) => init(e.target && e.target.nodeType === 1 ? e.target : document));
  window.FlexiBuildRuntime = { init, refreshToolbar: placeToolbar, openPopup: (id) => openPopup(id, true), closePopup: (id) => closePopup(document.getElementById('flx-popup-' + id)) };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
