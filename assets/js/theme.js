/**
 * theme.js — glass theme interactions (2026 redesign)
 *
 *  - [data-tilt]   3D tilt toward the pointer; children with .depth-1..4
 *                  float at different Z depths for a parallax "stack".
 *  - [data-reveal] fade/rise in when scrolled into view.
 *  - [data-count]  count up once visible.
 *  - #siteNav      gets .is-scrolled after the first few pixels.
 *
 * Everything is skipped for prefers-reduced-motion, and tilt is only
 * enabled for fine pointers (mouse/trackpad), never on touch screens.
 */
(() => {
  'use strict';
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  /* ---------- Nav state ---------- */
  function initNav() {
    const nav = document.getElementById('siteNav');
    if (!nav) return;
    const on = () => nav.classList.toggle('is-scrolled', window.scrollY > 12);
    on();
    window.addEventListener('scroll', on, { passive: true });
  }

  /* ---------- 3D tilt ---------- */
  function initTilt() {
    if (reduce || !finePointer) return;
    document.querySelectorAll('[data-tilt]').forEach((el) => {
      const max = parseFloat(el.dataset.tiltMax || '8');
      let raf = 0, tx = 0, ty = 0, cx = 0, cy = 0;

      const render = () => {
        // ease toward the target for a soft, weighty feel
        cx += (tx - cx) * 0.14;
        cy += (ty - cy) * 0.14;
        el.style.setProperty('--rx', `${(-cy * max).toFixed(2)}deg`);
        el.style.setProperty('--ry', `${(cx * max).toFixed(2)}deg`);
        el.style.setProperty('--mx', `${((cx + 1) * 50).toFixed(1)}%`);
        el.style.setProperty('--my', `${((cy + 1) * 50).toFixed(1)}%`);
        if (Math.abs(tx - cx) > 0.001 || Math.abs(ty - cy) > 0.001) raf = requestAnimationFrame(render);
        else raf = 0;
      };
      const kick = () => { if (!raf) raf = requestAnimationFrame(render); };

      el.addEventListener('pointermove', (e) => {
        const r = el.getBoundingClientRect();
        tx = ((e.clientX - r.left) / r.width) * 2 - 1;
        ty = ((e.clientY - r.top) / r.height) * 2 - 1;
        el.classList.add('is-tilting');
        kick();
      });
      el.addEventListener('pointerleave', () => {
        tx = 0; ty = 0;
        el.classList.remove('is-tilting');
        kick();
      });
    });
  }

  /* ---------- Hero: orbs drift with the pointer ---------- */
  function initHeroParallax() {
    const hero = document.querySelector('.ghero');
    if (!hero || reduce || !finePointer) return;
    hero.addEventListener('pointermove', (e) => {
      const r = hero.getBoundingClientRect();
      hero.style.setProperty('--px', (((e.clientX - r.left) / r.width) - 0.5).toFixed(3));
      hero.style.setProperty('--py', (((e.clientY - r.top) / r.height) - 0.5).toFixed(3));
    });
  }

  /* ---------- Reveal + count-up ---------- */
  function countUp(el) {
    const target = parseFloat(el.dataset.count);
    if (!isFinite(target)) return;
    const dur = 1400, t0 = performance.now();
    const step = (t) => {
      const p = Math.min(1, (t - t0) / dur);
      const eased = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(target * eased).toLocaleString();
      if (p < 1) requestAnimationFrame(step);
    };
    el.textContent = '0';
    requestAnimationFrame(step);
  }

  function initReveal() {
    const items = document.querySelectorAll('[data-reveal]');
    const counters = document.querySelectorAll('[data-count]');
    if (reduce || !('IntersectionObserver' in window)) {
      items.forEach((el) => el.classList.add('is-in'));
      return;
    }
    // stagger siblings that share a parent
    items.forEach((el) => {
      const sibs = Array.from(el.parentElement ? el.parentElement.children : []).filter((c) => c.hasAttribute('data-reveal'));
      const i = sibs.indexOf(el);
      if (i > 0) el.style.setProperty('--reveal-delay', `${Math.min(i, 6) * 70}ms`);
    });
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (!en.isIntersecting) return;
        en.target.classList.add('is-in');
        en.target.querySelectorAll('[data-count]').forEach(countUp);
        io.unobserve(en.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    items.forEach((el) => io.observe(el));
    // counters that aren't inside a [data-reveal] block
    counters.forEach((c) => { if (!c.closest('[data-reveal]')) countUp(c); });
  }

  /* ---------- Hero card: rotating market slides + ticker ---------- */
  function initRotator() {
    document.querySelectorAll('[data-rotator]').forEach((card) => {
      const slides = Array.from(card.querySelectorAll('.gslide'));
      const dots = Array.from(card.querySelectorAll('.gdots__b'));
      const interval = parseInt(card.dataset.interval || '6500', 10);
      card.style.setProperty('--slide-ms', `${interval}ms`);
      let i = 0, timer = 0, paused = false;

      const show = (n) => {
        const prev = i;
        i = (n + slides.length) % slides.length;
        if (prev === i) return;
        slides.forEach((s, k) => {
          s.classList.toggle('is-active', k === i);
          s.classList.toggle('is-leaving', k === prev);
          s.setAttribute('aria-hidden', k === i ? 'false' : 'true');
        });
        setTimeout(() => slides[prev] && slides[prev].classList.remove('is-leaving'), 700);
        dots.forEach((d, k) => {
          d.classList.toggle('is-active', k === i);
          d.setAttribute('aria-current', k === i ? 'true' : 'false');
          // restart the progress fill animation on the active dot
          if (k === i) { d.classList.remove('is-active'); void d.offsetWidth; d.classList.add('is-active'); }
        });
      };
      const tick = () => { if (!paused && !document.hidden) show(i + 1); };
      const start = () => { stop(); if (!reduce && slides.length > 1) timer = setInterval(tick, interval); };
      const stop = () => { if (timer) clearInterval(timer); timer = 0; };

      slides.forEach((s, k) => s.setAttribute('aria-hidden', k === 0 ? 'false' : 'true'));
      dots.forEach((d, k) => d.addEventListener('click', () => { show(k); start(); }));
      card.addEventListener('pointerenter', () => { paused = true; card.classList.add('is-paused'); });
      card.addEventListener('pointerleave', () => { paused = false; card.classList.remove('is-paused'); });
      card.addEventListener('focusin', () => { paused = true; card.classList.add('is-paused'); });
      card.addEventListener('focusout', () => { paused = false; card.classList.remove('is-paused'); });
      if (reduce) card.classList.add('is-static');
      start();

      // Ribbon messages inside the card
      const msgs = Array.from(card.querySelectorAll('.gticker__msg'));
      if (msgs.length > 1 && !reduce) {
        let m = 0;
        setInterval(() => {
          if (document.hidden) return;
          msgs[m].classList.remove('is-active');
          m = (m + 1) % msgs.length;
          msgs[m].classList.add('is-active');
        }, 4200);
      }
    });
  }

  /* ---------- Adaptive text colour ----------
     Measures how light the photo is right behind the header and the hero
     text, and flips between dark and white text so words stay readable
     on any image. Re-measured when the hero slideshow changes, on scroll
     (the header passes over different sections) and on resize.
       nav:  data-tone="light|dark"  (+ data-over="photo" over a photo)
       hero: data-copy-tone="light|dark"                                */
  function initAdaptiveTone() {
    const nav = document.getElementById('siteNav');
    const hero = document.querySelector('.ghero');
    const pageHero = document.querySelector('.page-hero');
    const cv = document.createElement('canvas');
    cv.width = 48; cv.height = 24;
    const ctx = cv.getContext('2d', { willReadFrequently: true });
    const lin = (c) => { c /= 255; return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };

    // 70th-percentile relative luminance of a container-relative rectangle of
    // an image drawn with object-fit: cover inside `box`.
    function regionLum(img, box, rect) {
      const w = img.naturalWidth, h = img.naturalHeight;
      if (!w || !h) return null;
      const B = box.getBoundingClientRect();
      const sc = Math.max(B.width / w, B.height / h);
      const ox = (B.width - w * sc) / 2, oy = (B.height - h * sc) / 2;
      const x0 = Math.max(0, (rect.left - B.left - ox) / sc), y0 = Math.max(0, (rect.top - B.top - oy) / sc);
      const x1 = Math.min(w, (rect.right - B.left - ox) / sc), y1 = Math.min(h, (rect.bottom - B.top - oy) / sc);
      if (x1 - x0 < 2 || y1 - y0 < 2) return null;
      try {
        ctx.clearRect(0, 0, 48, 24);
        ctx.drawImage(img, x0, y0, x1 - x0, y1 - y0, 0, 0, 48, 24);
        const d = ctx.getImageData(0, 0, 48, 24).data, ys = [];
        for (let i = 0; i < d.length; i += 4) ys.push(0.2126 * lin(d[i]) + 0.7152 * lin(d[i + 1]) + 0.0722 * lin(d[i + 2]));
        ys.sort((a, b) => a - b);
        const mean = ys.reduce((a, b) => a + b, 0) / ys.length;
        const sd = Math.sqrt(ys.reduce((a, b) => a + (b - mean) ** 2, 0) / ys.length);
        regionLum.busy = sd > 0.12;   // very mixed light/dark → text needs a backing
        return ys[Math.floor(ys.length * 0.7)];
      } catch { return null; }
    }
    // White text wins below ~0.2 luminance, dark ink above (equal-contrast point).
    const toneOf = (y) => (y == null ? null : y > 0.2 ? 'light' : 'dark');

    // Image sources: the active hero slide, and the inner page-header photo.
    let nextImg = null; // set while a slide transition is in progress
    const heroImg = () => nextImg || (hero && hero.querySelector('.carousel-item.active img'));
    let pageImg = null;
    if (pageHero) {
      const m = getComputedStyle(pageHero).getPropertyValue('--page-hero-img').match(/url\(["']?(.*?)["']?\)/);
      if (m) { pageImg = new Image(); pageImg.src = m[1]; pageImg.onload = () => schedule(); }
    }

    function heroCopy() {
      if (!hero) return;
      const img = heroImg(), copy = hero.querySelector('.ghero__copy');
      if (!img || !copy) return;
      const t = toneOf(regionLum(img, hero, copy.getBoundingClientRect()));
      if (t) { hero.dataset.copyTone = t; hero.dataset.copyBusy = regionLum.busy ? '1' : '0'; }
    }

    function navTone() {
      if (!nav) return;
      const bar = nav.querySelector('.gnav__bar') || nav;
      const r = bar.getBoundingClientRect();
      const y = r.top + r.height / 2;
      let tone = 'light', over = '';
      const under = (el) => { if (!el) return false; const b = el.getBoundingClientRect(); return b.top <= y && b.bottom >= y; };
      if (hero && under(hero)) {
        const img = heroImg();
        tone = (img && toneOf(regionLum(img, hero, r))) || 'dark'; over = 'photo';
        nav.dataset.busy = regionLum.busy ? '1' : '0';
      } else if (pageHero && under(pageHero) && pageImg && pageImg.complete) {
        tone = toneOf(regionLum(pageImg, pageHero, r)) || 'dark'; over = 'photo';
        nav.dataset.busy = regionLum.busy ? '1' : '0';
      } else {
        const dark = Array.from(document.querySelectorAll('[data-tone-dark], .gsection--dark, .site-footer')).find(under);
        if (dark) tone = 'dark';
      }
      nav.dataset.tone = tone;
      if (over) nav.dataset.over = over; else { delete nav.dataset.over; delete nav.dataset.busy; }
    }

    let pending = 0;
    function schedule() {
      if (pending) return;
      pending = requestAnimationFrame(() => { pending = 0; navTone(); heroCopy(); });
    }
    let last = 0;
    window.addEventListener('scroll', () => { const now = performance.now(); if (now - last > 120) { last = now; schedule(); } }, { passive: true });
    window.addEventListener('scroll', () => { clearTimeout(initAdaptiveTone.t); initAdaptiveTone.t = setTimeout(schedule, 140); }, { passive: true });
    window.addEventListener('resize', schedule);
    const car = document.getElementById('heroCarousel');
    if (car) {
      // switch colours as the next slide starts fading in
      car.addEventListener('slide.bs.carousel', (e) => { nextImg = e.relatedTarget && e.relatedTarget.querySelector('img'); schedule(); });
      car.addEventListener('slid.bs.carousel', () => { nextImg = null; schedule(); });
    }
    document.querySelectorAll('.ghero img').forEach((im) => { if (!im.complete) im.addEventListener('load', schedule, { once: true }); });
    schedule();
  }

  document.addEventListener('DOMContentLoaded', () => {
    initAdaptiveTone();
    initRotator();
    document.documentElement.classList.add('theme-ready');
    initNav();
    initTilt();
    initHeroParallax();
    initReveal();
  });
})();
