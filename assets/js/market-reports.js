/**
 * market-reports.js — Market Intelligence dashboard (2026 redesign)
 *
 * Reads the JSON files the admin panel writes and renders everything as
 * dependency-free SVG:
 *   assets/data/{ctc|orthodox}-{broker|auction}.json
 *   assets/data/sale-highlights.json   (weekly market report)
 *
 * Views: tea (CTC/Orthodox) × source (Combrok / whole auction / compare),
 * a year, and a sale range. KPIs use the selected range; trend charts show
 * the full year with the range highlighted, so context is never lost.
 * State lives in the URL query (?tea=ctc&src=broker&year=2025&from=1&to=28).
 */
(() => {
  'use strict';

  const root = document.getElementById('mi');
  if (!root) return;

  /* ---------------- constants & helpers ---------------- */
  const C = { combrok: '#1f7fc2', auction: '#5e9e2f', prior: '#9aabb6', offered: '#c3d6e3', up: '#1f7fc2', down: '#c2603a' };
  const SRC_LABEL = { broker: 'Combrok', auction: 'Mombasa Auction', compare: 'Combrok vs auction' };
  const TEA_LABEL = { ctc: 'CTC', orthodox: 'Orthodox' };
  const fmtShort = (n) => {
    const a = Math.abs(n);
    if (a >= 1e6) return `${(n / 1e6).toFixed(a >= 1e8 ? 0 : 2)}M`;
    if (a >= 1e3) return `${(n / 1e3).toFixed(a >= 1e5 ? 0 : 1)}K`;
    return `${Math.round(n)}`;
  };
  const METRIC = {
    price: { title: 'Average price by sale', sub: 'USD per kg', get: (r) => r.price, fmt: (v) => `$${v.toFixed(2)}`, axis: (v) => `$${v.toFixed(2)}` },
    sold:  { title: 'Volume sold by sale', sub: 'Kilograms', get: (r) => r.qtySold, fmt: (v) => `${fmtShort(v)} kg`, axis: (v) => fmtShort(v) },
    abs:   { title: 'Absorption by sale', sub: 'Share of offered kilos that sold', get: (r) => r.abs, fmt: (v) => `${v.toFixed(1)}%`, axis: (v) => `${Math.round(v)}%` },
  };
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (v) => { const n = Number(v); return Number.isFinite(n) ? n : 0; };
  const fmtInt = (n) => Math.round(n).toLocaleString('en-GB');
  const pad2 = (n) => String(n).padStart(2, '0');
  const NS = 'http://www.w3.org/2000/svg';
  const el = (tag, attrs = {}, parent) => {
    const n = document.createElementNS(NS, tag);
    for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  };

  /* ---------------- data ---------------- */
  const data = { ctc: { broker: [], auction: [] }, orthodox: { broker: [], auction: [] } };
  let highlights = [];

  const normalize = (r) => {
    const offered = num(r.qty_offered ?? r.qtyOfferedKg), sold = num(r.qty_sold ?? r.qtySoldKg);
    return {
      year: num(r.year), sale: num(r.sale ?? r.week),
      lotsOffered: num(r.offered_lots ?? r.lotsOffered), lotsSold: num(r.sold_lots ?? r.lotsSold),
      qtyOffered: offered, qtySold: sold,
      price: num(r.avg_prc ?? r.avgPriceUsd),
      abs: offered > 0 ? (sold / offered) * 100 : 0,
    };
  };
  const loadJson = async (url) => {
    try {
      const res = await fetch(url, { cache: 'no-store' });
      if (!res.ok) return [];
      const j = await res.json();
      return Array.isArray(j) ? j : (Array.isArray(j?.data) ? j.data : []);
    } catch { return []; }
  };

  /* ---------------- state ---------------- */
  const q = new URLSearchParams(location.search);
  const state = {
    tea: q.get('tea') === 'orthodox' ? 'orthodox' : 'ctc',
    src: q.get('src') === 'auction' ? 'auction' : 'broker',   // Compare view removed; old ?src=compare links fall back to Combrok
    year: num(q.get('year')) || 0,
    from: num(q.get('from')) || 0,
    to: num(q.get('to')) || 0,
    metric: ['price', 'sold', 'abs'].includes(q.get('metric')) ? q.get('metric') : 'price',
    sortK: 'sale', sortDir: -1,
    weekly: 0,
  };

  const form = $('#mi-controls');
  const yearSel = $('#mi-year'), fromSel = $('#mi-from'), toSel = $('#mi-to');

  const primaryKey = () => (state.src === 'compare' ? 'broker' : state.src);
  const rowsOf = (tea, src) => data[tea][src];
  const yearRows = (rows, y) => rows.filter((r) => r.year === y).sort((a, b) => a.sale - b.sale);
  const inRange = (r) => r.sale >= Math.min(state.from, state.to) && r.sale <= Math.max(state.from, state.to);

  function weighted(rows) {
    const off = rows.reduce((s, r) => s + r.qtyOffered, 0);
    const sold = rows.reduce((s, r) => s + r.qtySold, 0);
    const val = rows.reduce((s, r) => s + r.price * r.qtySold, 0);
    return {
      offered: off, sold,
      price: sold > 0 ? val / sold : (rows.length ? rows.reduce((s, r) => s + r.price, 0) / rows.length : 0),
      abs: off > 0 ? (sold / off) * 100 : 0,
      lots: rows.reduce((s, r) => s + r.lotsSold, 0),
    };
  }

  /* ---------------- controls ---------------- */
  function fillSelect(sel, values, current, label = (v) => v) {
    sel.innerHTML = values.map((v) => `<option value="${v}"${v === current ? ' selected' : ''}>${esc(label(v))}</option>`).join('');
  }

  function syncControls() {
    $$('input[name="tea"]', form).forEach((i) => (i.checked = i.value === state.tea));
    $$('input[name="src"]', form).forEach((i) => (i.checked = i.value === state.src));
    $$('input[name="metric"]').forEach((i) => (i.checked = i.value === state.metric));

    $$('input[name="tea"]', form).forEach((i) => {
      const has = data[i.value].broker.length || data[i.value].auction.length;
      i.closest('label').classList.toggle('is-empty', !has);
      i.closest('label').title = has ? '' : 'No data uploaded yet';
    });
    const t = data[state.tea];
    const srcAvail = { broker: t.broker.length > 0, auction: t.auction.length > 0 };
    $$('input[name="src"]', form).forEach((i) => {
      i.disabled = !srcAvail[i.value];
      i.closest('label').classList.toggle('is-disabled', !srcAvail[i.value]);
      i.closest('label').title = srcAvail[i.value] ? '' : 'No data uploaded yet';
    });

    const rows = rowsOf(state.tea, primaryKey());
    const years = [...new Set(rows.map((r) => r.year))].sort((a, b) => b - a);
    if (!years.includes(state.year)) state.year = years[0] || 0;
    fillSelect(yearSel, years, state.year);
    yearSel.disabled = !years.length;

    const sales = yearRows(rows, state.year).map((r) => r.sale);
    const lo = sales[0] || 0, hi = sales[sales.length - 1] || 0;
    if (!sales.includes(state.from)) state.from = lo;
    if (!sales.includes(state.to)) state.to = hi;
    if (state.from > state.to) [state.from, state.to] = [state.to, state.from];
    fillSelect(fromSel, sales, state.from, (v) => `Sale ${pad2(v)}`);
    fillSelect(toSel, sales, state.to, (v) => `Sale ${pad2(v)}`);
    fromSel.disabled = toSel.disabled = !sales.length;

    const iF = sales.indexOf(state.from), iT = sales.indexOf(state.to), n = iT - iF + 1;
    $$('.mi-quick button').forEach((b) => {
      const r = b.dataset.range;
      const on = r === 'all' ? (state.from === lo && state.to === hi && sales.length > 1)
                             : (iT === sales.length - 1 && n === Math.min(num(r), sales.length) && !(r !== '1' && n === sales.length));
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  function writeUrl() {
    const p = new URLSearchParams({ tea: state.tea, src: state.src, year: state.year, from: state.from, to: state.to });
    if (state.metric !== 'price') p.set('metric', state.metric);
    history.replaceState(null, '', `${location.pathname}?${p}`);
  }

  form.addEventListener('change', (e) => {
    const t = e.target;
    if (t.name === 'tea') { state.tea = t.value; state.year = 0; state.from = state.to = 0; if (!data[state.tea][primaryKey()].length) state.src = 'broker'; }
    if (t.name === 'src') state.src = t.value;
    if (t.name === 'year') { state.year = num(t.value); state.from = state.to = 0; }
    if (t.name === 'from') state.from = num(t.value);
    if (t.name === 'to') state.to = num(t.value);
    if (t.name === 'metric') state.metric = t.value;
    render();
  });
  form.addEventListener('submit', (e) => e.preventDefault());
  $$('.mi-quick button').forEach((b) => b.addEventListener('click', () => {
    const sales = yearRows(rowsOf(state.tea, primaryKey()), state.year).map((r) => r.sale);
    if (!sales.length) return;
    const r = b.dataset.range;
    state.to = sales[sales.length - 1];
    state.from = r === 'all' ? sales[0] : sales[Math.max(0, sales.length - num(r))];
    render();
  }));

  /* ---------------- tooltip ---------------- */
  const tip = $('#mi-tip');
  function showTip(html, x, y) {
    tip.innerHTML = html;
    tip.hidden = false;
    const w = tip.offsetWidth, h = tip.offsetHeight;
    let left = x + 16, top = y - h - 12;
    if (left + w > window.innerWidth - 8) left = x - w - 16;
    if (left < 8) left = 8;
    if (top < 8) top = y + 18;
    tip.style.transform = `translate(${Math.round(left)}px, ${Math.round(top)}px)`;
  }
  const hideTip = () => { tip.hidden = true; };

  /* ---------------- charts ---------------- */
  function niceTicks(min, max, count = 4) {
    if (min === max) { min -= Math.abs(min) * 0.1 || 1; max += Math.abs(max) * 0.1 || 1; }
    const span = max - min, step0 = span / count, mag = 10 ** Math.floor(Math.log10(step0));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= step0) || step0;
    const lo = Math.floor(min / step) * step, hi = Math.ceil(max / step) * step;
    const out = [];
    for (let v = lo; v <= hi + step / 2; v += step) out.push(+v.toFixed(10));
    return out;
  }

  /** Line chart. series: [{key,label,color,dash,points:[{x,y}]}]; opts: {fmt, axis, band:[lo,hi], year} */
  function lineChart(host, series, opts) {
    host.innerHTML = '';
    const W = Math.max(280, host.clientWidth), H = host.clientHeight || 300;
    const m = { t: 16, r: W < 520 ? 52 : 74, b: 34, l: 54 };
    const xs = [...new Set(series.flatMap((s) => s.points.map((p) => p.x)))].sort((a, b) => a - b);
    const ys = series.flatMap((s) => s.points.map((p) => p.y));
    if (!xs.length || !ys.length) { host.innerHTML = '<p class="mi-nodata">No data for this view.</p>'; return; }
    const ticks = niceTicks(Math.min(...ys), Math.max(...ys));
    const y0 = ticks[0], y1 = ticks[ticks.length - 1];
    const xMin = xs[0], xMax = xs[xs.length - 1];
    const sx = (x) => m.l + (xMax === xMin ? (W - m.l - m.r) / 2 : ((x - xMin) / (xMax - xMin)) * (W - m.l - m.r));
    const sy = (y) => m.t + (1 - (y - y0) / (y1 - y0 || 1)) * (H - m.t - m.b);

    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'mi-svg' }, host);
    const defs = el('defs', {}, svg);

    if (opts.band && xs.length > 1) {
      const [a, b] = opts.band;
      if (!(a <= xMin && b >= xMax)) {
        const pxA = sx(Math.max(a, xMin)) - 9, pxB = sx(Math.min(b, xMax)) + 9;
        el('rect', { x: pxA, y: m.t - 6, width: Math.max(18, pxB - pxA), height: H - m.t - m.b + 6, rx: 10, class: 'mi-band' }, svg);
      }
    }
    ticks.forEach((t) => {
      el('line', { x1: m.l, x2: W - m.r + 8, y1: sy(t), y2: sy(t), class: 'mi-grid' }, svg);
      el('text', { x: m.l - 10, y: sy(t) + 4, class: 'mi-axis', 'text-anchor': 'end' }, svg).textContent = opts.axis(t);
    });
    const every = Math.ceil(xs.length / Math.max(4, Math.floor((W - m.l - m.r) / 46)));
    xs.forEach((x, i) => {
      if (i % every && i !== xs.length - 1) return;
      el('text', { x: sx(x), y: H - 10, class: 'mi-axis', 'text-anchor': 'middle' }, svg).textContent = pad2(x);
    });

    const labelYs = [];
    series.forEach((s, si) => {
      const pts = s.points.slice().sort((a, b) => a.x - b.x);
      if (!pts.length) return;
      const d = pts.map((p, i) => `${i ? 'L' : 'M'}${sx(p.x).toFixed(1)},${sy(p.y).toFixed(1)}`).join(' ');
      if (si === 0) {
        const g = el('linearGradient', { id: `mi-area-${host.id}`, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
        el('stop', { offset: 0, 'stop-color': s.color, 'stop-opacity': 0.2 }, g);
        el('stop', { offset: 1, 'stop-color': s.color, 'stop-opacity': 0 }, g);
        if (pts.length > 1) el('path', { d: `${d} L${sx(pts[pts.length - 1].x)},${sy(y0)} L${sx(pts[0].x)},${sy(y0)} Z`, fill: `url(#mi-area-${host.id})`, class: 'mi-area' }, svg);
      }
      const path = el('path', { d, fill: 'none', stroke: s.color, 'stroke-width': s.dash ? 2 : 2.5, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', class: 'mi-line' }, svg);
      if (s.dash) path.setAttribute('stroke-dasharray', s.dash);
      else if (!reduce && pts.length > 1) {
        const len = path.getTotalLength();
        path.style.strokeDasharray = `${len}`; path.style.strokeDashoffset = `${len}`;
        requestAnimationFrame(() => { path.style.transition = 'stroke-dashoffset 1.1s cubic-bezier(.2,.7,.2,1)'; path.style.strokeDashoffset = '0'; });
      }
      if (pts.length === 1) el('circle', { cx: sx(pts[0].x), cy: sy(pts[0].y), r: 5, fill: s.color, stroke: '#fff', 'stroke-width': 2 }, svg);
      const last = pts[pts.length - 1];
      let ly = sy(last.y) + 4;
      labelYs.forEach((o) => { if (Math.abs(o - ly) < 14) ly = o + (ly >= o ? 14 : -14); });
      labelYs.push(ly);
      el('text', { x: sx(last.x) + 8, y: ly, class: 'mi-endlabel' }, svg).textContent = s.label;
    });

    const cross = el('line', { y1: m.t - 6, y2: H - m.b, class: 'mi-cross', visibility: 'hidden' }, svg);
    const dots = series.map((s) => el('circle', { r: 5, fill: s.color, stroke: '#fff', 'stroke-width': 2, visibility: 'hidden' }, svg));
    const hit = el('rect', { x: m.l - 10, y: 0, width: W - m.l - m.r + 20, height: H, fill: 'transparent' }, svg);
    const nearest = (px) => xs.reduce((best, x) => (Math.abs(sx(x) - px) < Math.abs(sx(best) - px) ? x : best), xs[0]);
    hit.addEventListener('pointermove', (ev) => {
      const r = svg.getBoundingClientRect();
      const x = nearest((ev.clientX - r.left) * (W / r.width));
      cross.setAttribute('x1', sx(x)); cross.setAttribute('x2', sx(x)); cross.setAttribute('visibility', 'visible');
      const lines = [];
      series.forEach((s, i) => {
        const p = s.points.find((pp) => pp.x === x);
        if (!p) { dots[i].setAttribute('visibility', 'hidden'); return; }
        dots[i].setAttribute('cx', sx(x)); dots[i].setAttribute('cy', sy(p.y)); dots[i].setAttribute('visibility', 'visible');
        lines.push(`<div class="mi-tip__row"><i style="--c:${s.color}"${s.dash ? ' class="is-dash"' : ''}></i><span>${esc(s.label)}</span><strong>${opts.fmt(p.y)}</strong></div>`);
      });
      showTip(`<div class="mi-tip__h">Sale ${pad2(x)}${opts.year ? ` · ${opts.year}` : ''}</div>${lines.join('')}`, ev.clientX, ev.clientY);
    });
    hit.addEventListener('pointerleave', () => { cross.setAttribute('visibility', 'hidden'); dots.forEach((d) => d.setAttribute('visibility', 'hidden')); hideTip(); });
  }

  /** Offered (light) behind sold (blue) per sale; out-of-range sales dimmed. */
  function barsChart(host, rows, band, color) {
    host.innerHTML = '';
    if (!rows.length) { host.innerHTML = '<p class="mi-nodata">No data for this view.</p>'; return; }
    const W = Math.max(280, host.clientWidth), H = host.clientHeight || 260;
    const m = { t: 12, r: 12, b: 30, l: 52 };
    const ticks = niceTicks(0, Math.max(...rows.map((r) => r.qtyOffered)));
    const top = ticks[ticks.length - 1] || 1;
    const sy = (v) => m.t + (1 - v / top) * (H - m.t - m.b);
    const slot = (W - m.l - m.r) / rows.length, bw = Math.max(3, Math.min(26, slot - 2));
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'mi-svg' }, host);
    ticks.forEach((t) => {
      el('line', { x1: m.l, x2: W - m.r, y1: sy(t), y2: sy(t), class: 'mi-grid' }, svg);
      el('text', { x: m.l - 8, y: sy(t) + 4, class: 'mi-axis', 'text-anchor': 'end' }, svg).textContent = fmtShort(t);
    });
    const every = Math.ceil(rows.length / Math.max(4, Math.floor((W - m.l - m.r) / 40)));
    rows.forEach((r, i) => {
      const x = m.l + i * slot + (slot - bw) / 2;
      const on = !band || (r.sale >= band[0] && r.sale <= band[1]);
      const g = el('g', { class: `mi-barg${on ? '' : ' is-dim'}`, style: reduce ? '' : `animation-delay:${Math.min(i * 18, 500)}ms` }, svg);
      const rad = Math.min(4, bw / 2);
      el('rect', { x, y: sy(r.qtyOffered), width: bw, height: Math.max(0, sy(0) - sy(r.qtyOffered)), rx: rad, fill: C.offered }, g);
      el('rect', { x: x + 2, y: sy(r.qtySold), width: Math.max(1, bw - 4), height: Math.max(0, sy(0) - sy(r.qtySold)), rx: Math.max(1, rad - 1), fill: color }, g);
      if (!(i % every) || i === rows.length - 1) el('text', { x: x + bw / 2, y: H - 10, class: 'mi-axis', 'text-anchor': 'middle' }, svg).textContent = pad2(r.sale);
      const hit = el('rect', { x: m.l + i * slot, y: m.t, width: slot, height: H - m.t - m.b, fill: 'transparent' }, svg);
      hit.addEventListener('pointermove', (ev) => showTip(
        `<div class="mi-tip__h">Sale ${pad2(r.sale)} · ${r.year}</div>
         <div class="mi-tip__row"><i style="--c:${C.offered}"></i><span>Offered</span><strong>${fmtInt(r.qtyOffered)} kg</strong></div>
         <div class="mi-tip__row"><i style="--c:${color}"></i><span>Sold</span><strong>${fmtInt(r.qtySold)} kg</strong></div>
         <div class="mi-tip__row"><span>Absorption</span><strong>${r.abs.toFixed(1)}%</strong></div>`, ev.clientX, ev.clientY));
      hit.addEventListener('pointerleave', hideTip);
    });
  }

  function gauge(host, pct, yearPct) {
    const R = 80, cx = 100, cy = 96, len = Math.PI * R;
    const arc = `M${cx - R},${cy} A${R},${R} 0 0 1 ${cx + R},${cy}`;
    const v = Math.max(0, Math.min(100, pct));
    const to = len * (1 - v / 100);
    const ang = Math.PI * (1 - (yearPct ?? 0) / 100);
    host.innerHTML = `
      <svg viewBox="0 0 200 112" class="mi-gauge__svg" aria-hidden="true">
        <defs><linearGradient id="mi-g" x1="0" x2="1"><stop offset="0" stop-color="#7cc0ea"/><stop offset="1" stop-color="#1f7fc2"/></linearGradient></defs>
        <path d="${arc}" class="mi-gauge__track"/>
        <path d="${arc}" class="mi-gauge__val" stroke="url(#mi-g)" style="stroke-dasharray:${len};stroke-dashoffset:${reduce ? to : len}"/>
        ${yearPct != null ? `<line x1="${cx + (R - 15) * Math.cos(ang)}" y1="${cy - (R - 15) * Math.sin(ang)}" x2="${cx + (R + 15) * Math.cos(ang)}" y2="${cy - (R + 15) * Math.sin(ang)}" class="mi-gauge__mark"/>` : ''}
      </svg>
      <div class="mi-gauge__num"><strong>${v.toFixed(1)}%</strong><span>of offered kilos sold</span></div>
      ${yearPct != null ? `<p class="mi-gauge__cmp"><i></i>Full-year average ${yearPct.toFixed(1)}%</p>` : ''}`;
    if (!reduce) requestAnimationFrame(() => requestAnimationFrame(() => { const p = $('.mi-gauge__val', host); if (p) p.style.strokeDashoffset = to; }));
  }

  /* ---------------- sections ---------------- */
  function sparkPath(vals, w = 120, h = 30) {
    if (vals.length < 2) return '';
    const lo = Math.min(...vals), hi = Math.max(...vals), rg = hi - lo || 1;
    return vals.map((v, i) => `${i ? 'L' : 'M'}${((i / (vals.length - 1)) * w).toFixed(1)},${(h - 3 - ((v - lo) / rg) * (h - 6)).toFixed(1)}`).join(' ');
  }

  function delta(cur, prev, kind) {
    if (prev == null || !Number.isFinite(prev) || prev === 0) return '';
    const d = kind === 'pts' ? cur - prev : ((cur - prev) / Math.abs(prev)) * 100;
    if (Math.abs(d) < 0.05) return '<span class="mi-delta">± 0</span>';
    const up = d > 0;
    const txt = kind === 'usd' ? `${up ? '+' : '−'}$${Math.abs(cur - prev).toFixed(2)}` : `${up ? '+' : '−'}${Math.abs(d).toFixed(1)}${kind === 'pts' ? ' pts' : '%'}`;
    return `<span class="mi-delta ${up ? 'is-up' : 'is-down'}">${up ? '▲' : '▼'} ${txt}</span>`;
  }

  function renderKpis(sel, prevSel, compareSel) {
    const k = weighted(sel), p = prevSel.length ? weighted(prevSel) : null;
    const series = (f) => sel.map(f);
    const vsLbl = p ? `vs same sales ${state.year - 1}` : '';
    const prices = sel.map((r) => r.price);
    const cards = [
      { lbl: 'Average price', val: `$${k.price.toFixed(2)}`, unit: '/kg', d: delta(k.price, p?.price, 'usd'), spark: series((r) => r.price), note: '' },
      { lbl: 'Kilos sold', val: fmtShort(k.sold), unit: 'kg', d: delta(k.sold, p?.sold), spark: series((r) => r.qtySold), note: `${fmtInt(k.sold)} kg` },
      { lbl: 'Kilos offered', val: fmtShort(k.offered), unit: 'kg', d: delta(k.offered, p?.offered), spark: series((r) => r.qtyOffered), note: `${fmtInt(k.offered)} kg` },
      { lbl: 'Absorption', val: `${k.abs.toFixed(1)}%`, unit: '', d: delta(k.abs, p?.abs, 'pts'), spark: series((r) => r.abs), note: '' },
      { lbl: 'Lots sold', val: fmtInt(k.lots), unit: '', d: delta(k.lots, p?.lots), spark: series((r) => r.lotsSold), note: `${sel.length} sale${sel.length === 1 ? '' : 's'}` },
    ];
    if (compareSel && compareSel.length) {
      const a = weighted(compareSel);
      const diff = k.price - a.price;
      cards.push({ lbl: 'Combrok vs auction', val: `${diff >= 0 ? '+' : '−'}$${Math.abs(diff).toFixed(2)}`, unit: '/kg', d: '', spark: [], note: `Auction average $${a.price.toFixed(2)}/kg`, accent: true });
    } else if (prices.length) {
      const lo = Math.min(...prices), hi = Math.max(...prices);
      cards.push({ lbl: 'Price range', val: lo === hi ? `$${lo.toFixed(2)}` : `$${lo.toFixed(2)}–${hi.toFixed(2)}`, unit: '', d: '', spark: [], note: '' });
    }
    $('#mi-kpis').innerHTML = cards.map((c, i) => `
      <article class="mi-kpi glass${c.accent ? ' mi-kpi--accent' : ''}" style="--i:${i}">
        <p class="mi-kpi__lbl">${c.lbl}</p>
        <p class="mi-kpi__val">${c.val}<small>${c.unit}</small></p>
        <div class="mi-kpi__foot">${c.d || (c.note ? `<span class="mi-kpi__note">${esc(c.note)}</span>` : '')}${c.spark.length > 1 ? `<svg class="mi-kpi__spark" viewBox="0 0 120 30" preserveAspectRatio="none" aria-hidden="true"><path d="${sparkPath(c.spark)}"/></svg>` : ''}</div>
        ${c.d ? `<p class="mi-kpi__note mi-kpi__note--sub">${esc(vsLbl)}</p>` : ''}
      </article>`).join('');
  }

  function renderTrend(yearAll, compareAll, priorAll) {
    const M = METRIC[state.metric];
    $('#mi-trend-title').textContent = M.title;
    const lo = Math.min(state.from, state.to), hi = Math.max(state.from, state.to);
    const sales = yearAll.map((r) => r.sale);
    const full = lo === sales[0] && hi === sales[sales.length - 1];
    $('#mi-trend-sub').textContent = `${M.sub} · ${state.year}${full ? '' : ' · shaded band = selected sales'}`;
    const mainColor = state.src === 'auction' ? C.auction : C.combrok;
    const series = [{ key: 'p', label: state.src === 'auction' ? 'Mombasa Auction' : 'Combrok', color: mainColor, points: yearAll.map((r) => ({ x: r.sale, y: M.get(r) })) }];
    if (compareAll) series.push({ key: 'a', label: 'Auction', color: C.auction, dash: '7 5', points: compareAll.map((r) => ({ x: r.sale, y: M.get(r) })) });
    else if (priorAll.length) series.push({ key: 'y', label: String(state.year - 1), color: C.prior, dash: '3 5', points: priorAll.map((r) => ({ x: r.sale, y: M.get(r) })) });
    $('#mi-trend-legend').innerHTML = series.length > 1
      ? series.map((s) => `<span class="mi-key"><i style="--c:${s.color}"${s.dash ? ' class="is-dash"' : ''}></i>${esc(s.key === 'y' ? `${state.year - 1} (same sale numbers)` : s.label)}</span>`).join('')
      : '';
    lineChart($('#mi-trend'), series, { fmt: M.fmt, axis: M.axis, band: [lo, hi], year: state.year });
  }

  function renderStandouts(sel, yearAll) {
    if (!$('#mi-standouts')) return;                      // section not on this page
    const pool = sel.length > 1 ? sel : yearAll;
    if (!pool.length) { $('#mi-standouts').innerHTML = ''; return; }
    const by = (f, dir) => pool.reduce((a, b) => ((f(b) - f(a)) * dir > 0 ? b : a));
    const items = [
      ['Highest price', by((r) => r.price, 1), (r) => `$${r.price.toFixed(2)}/kg`, 'up'],
      ['Lowest price', by((r) => r.price, -1), (r) => `$${r.price.toFixed(2)}/kg`, 'down'],
      ['Biggest volume', by((r) => r.qtySold, 1), (r) => `${fmtShort(r.qtySold)} kg`, 'vol'],
      ['Best absorption', by((r) => r.abs, 1), (r) => `${r.abs.toFixed(1)}%`, 'abs'],
    ];
    const icons = {
      up: '<path d="m4 15 6-6 4 4 6-7"/><path d="M15 6h5v5"/>',
      down: '<path d="m4 9 6 6 4-4 6 7"/><path d="M15 18h5v-5"/>',
      vol: '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
      abs: '<path d="M20 6 9 17l-5-5"/>',
    };
    $('#mi-standouts').innerHTML = items.map(([l, r, f, k]) => `
      <li class="mi-stand mi-stand--${k}"><span class="mi-stand__ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${icons[k]}</svg></span>
        <span class="mi-stand__l">${l}<small>Sale ${pad2(r.sale)} · ${r.year}</small></span><strong>${f(r)}</strong></li>`).join('')
      + (sel.length > 1 ? '' : `<li class="mi-stand__foot">Across all of ${state.year} (one sale selected)</li>`);
  }

  /** Diverging bars: blue up / rust down around a zero line, with hover tooltips. */
  function divergingHtml(items, label) {
    const max = Math.max(...items.map((x) => Math.abs(x.d)), 0.01);
    return `<div class="mi-div" role="img" aria-label="${esc(label)}">
      ${items.map((x) => `<div class="mi-div__col" data-tip="${esc(x.tip)}">
          <span class="mi-div__bar ${x.d >= 0 ? 'is-up' : 'is-down'}" style="--h:${(Math.abs(x.d) / max) * 100}%"></span>
          <span class="mi-div__x">${pad2(x.sale)}</span></div>`).join('')}
    </div>`;
  }
  function bindTips(host) {
    $$('[data-tip]', host).forEach((c) => {
      c.addEventListener('pointermove', (ev) => showTip(`<div class="mi-tip__row"><span>${esc(c.dataset.tip)}</span></div>`, ev.clientX, ev.clientY));
      c.addEventListener('pointerleave', hideTip);
    });
  }

  function renderYoy(sel, priorAll, yearAll) {
    const host = $('#mi-yoy');
    const pairs = sel.map((r) => [r, priorAll.find((p) => p.sale === r.sale)]).filter(([, p]) => p);
    const sgn = (d) => `${d >= 0 ? '+' : '−'}$${Math.abs(d).toFixed(2)}`;

    if (pairs.length) {
      const cur = weighted(pairs.map(([r]) => r)), prev = weighted(pairs.map(([, p]) => p));
      $('#mi-yoy-title').textContent = `${state.year} vs ${state.year - 1}`;
      $('#mi-yoy-sub').textContent = `Average price change per sale · ${pairs.length} matching sale${pairs.length === 1 ? '' : 's'}`;
      const items = pairs.map(([r, p]) => ({ sale: r.sale, d: r.price - p.price, tip: `Sale ${pad2(r.sale)}: $${r.price.toFixed(2)} vs $${p.price.toFixed(2)} in ${state.year - 1} (${sgn(r.price - p.price)})` }));
      host.innerHTML = `
        <div class="mi-yoy__sum">
          <div><span>Avg price</span><strong>$${cur.price.toFixed(2)}</strong>${delta(cur.price, prev.price, 'usd')}</div>
          <div><span>Kilos sold</span><strong>${fmtShort(cur.sold)}</strong>${delta(cur.sold, prev.sold)}</div>
          <div><span>Absorption</span><strong>${cur.abs.toFixed(1)}%</strong>${delta(cur.abs, prev.abs, 'pts')}</div>
        </div>
        ${divergingHtml(items, `Price change per sale versus ${state.year - 1}`)}
        <div class="mi-legend mi-legend--sm"><span class="mi-key"><i style="--c:${C.up}"></i>Higher than ${state.year - 1}</span><span class="mi-key"><i style="--c:${C.down}"></i>Lower</span></div>`;
      bindTips(host);
      return;
    }

    // No previous-year data: show sale-to-sale momentum within the year instead.
    const seq = yearAll.map((r, i) => (i ? { r, p: yearAll[i - 1] } : null)).filter(Boolean)
      .filter(({ r }) => sel.length > 1 ? sel.includes(r) : true);
    $('#mi-yoy-title').textContent = `${state.year} Sale-to-sale price change`;
    $('#mi-yoy-sub').textContent = '';
    if (!seq.length) { host.innerHTML = '<p class="mi-nodata">Needs at least two sales to compare.</p>'; return; }
    const items = seq.map(({ r, p }) => ({ sale: r.sale, d: r.price - p.price, tip: `Sale ${pad2(r.sale)}: $${r.price.toFixed(2)} (${sgn(r.price - p.price)} vs sale ${pad2(p.sale)})` }));
    const ups = items.filter((x) => x.d > 0).length, downs = items.filter((x) => x.d < 0).length;
    const best = items.reduce((a, b) => (b.d > a.d ? b : a)), worst = items.reduce((a, b) => (b.d < a.d ? b : a));
    host.innerHTML = `
      <div class="mi-yoy__sum">
        <div><span>Sales up / down</span><strong>${ups} <small class="mi-up">▲</small> · ${downs} <small class="mi-down">▼</small></strong></div>
        <div><span>Biggest Avg Rise</span><strong>${sgn(best.d)}</strong><span class="mi-delta is-up">Sale ${pad2(best.sale)}</span></div>
        <div><span>Biggest Avg Drop</span><strong>${sgn(worst.d)}</strong><span class="mi-delta is-down">Sale ${pad2(worst.sale)}</span></div>
      </div>
      ${divergingHtml(items, 'Price change from the previous sale')}
      <div class="mi-legend mi-legend--sm"><span class="mi-key"><i style="--c:${C.up}"></i>Price rose</span><span class="mi-key"><i style="--c:${C.down}"></i>Price fell</span></div>`;
    bindTips(host);
  }

  let tableRows = [];
  function renderTable(rows, compareAll) {
    tableRows = rows;
    const k = state.sortK, dir = state.sortDir;
    const sorted = rows.slice().sort((a, b) => (a[k] - b[k]) * dir || (a.sale - b.sale) * dir);
    const latest = rows.length ? Math.max(...rows.map((r) => r.year * 100 + r.sale)) : 0;
    const prices = rows.map((r) => r.price), hi = Math.max(...prices), lo = Math.min(...prices);
    $('#mi-table tbody').innerHTML = sorted.map((r) => {
      const a = compareAll?.find((x) => x.sale === r.sale);
      const isL = r.year * 100 + r.sale === latest;
      const cls = rows.length > 1 && r.price === hi ? ' class="is-hi"' : rows.length > 1 && r.price === lo ? ' class="is-lo"' : '';
      return `<tr${isL ? ' class="is-latest"' : ''}>
        <td>${r.year}</td><td>${pad2(r.sale)}${isL ? ' <span class="mi-pill">Last Update</span>' : ''}</td>
        <td class="num">${fmtInt(r.qtyOffered)}</td><td class="num">${fmtInt(r.qtySold)}</td>
        <td class="num"><span class="mi-absbar" style="--w:${Math.min(100, r.abs)}%"></span>${r.abs.toFixed(1)}%</td>
        <td class="num"><strong${cls}>$${r.price.toFixed(2)}</strong>${a ? `<small class="mi-cmp">auction $${a.price.toFixed(2)}</small>` : ''}</td>
      </tr>`;
    }).join('') || '<tr><td colspan="6" class="mi-nodata">No sales in this view.</td></tr>';
    $$('#mi-table th button').forEach((b) => {
      const on = b.dataset.k === k;
      b.classList.toggle('is-sorted', on);
      b.classList.toggle('is-asc', on && dir > 0);
      b.closest('th').setAttribute('aria-sort', on ? (dir > 0 ? 'ascending' : 'descending') : 'none');
    });
    const tt = $('#mi-table-title');
    if (tt) tt.textContent = state.src === 'auction' ? 'Mombasa Auction Performance' : 'Combrok Auction Performance';
    $('#mi-table-sub').textContent = `${rows.length} sale${rows.length === 1 ? '' : 's'} · click a column heading to sort`;
  }
  $$('#mi-table th button').forEach((b) => b.addEventListener('click', () => {
    state.sortDir = state.sortK === b.dataset.k ? -state.sortDir : -1;
    state.sortK = b.dataset.k;
    renderTable(tableRows, state.src === 'compare' ? yearRows(rowsOf(state.tea, 'auction'), state.year) : null);
  }));

  /* ---------------- weekly market report ---------------- */
  function renderWeekly() {
    const sec = $('#mi-weekly');
    if (!sec) return;                                      // section not on this page
    if (!highlights.length) { sec.hidden = true; return; }
    sec.hidden = false;
    const sel = $('#mi-weekly-sale');
    const list = highlights.slice().sort((a, b) => b.year - a.year || b.sale - a.sale);
    if (!state.weekly) state.weekly = list[0].year * 100 + list[0].sale;
    sel.innerHTML = list.map((h) => `<option value="${h.year * 100 + h.sale}"${h.year * 100 + h.sale === state.weekly ? ' selected' : ''}>Sale ${pad2(h.sale)} / ${h.year}</option>`).join('');
    sel.disabled = list.length < 2;
    const w = list.find((h) => h.year * 100 + h.sale === state.weekly) || list[0];
    $('#mi-weekly-title').textContent = `Sale ${pad2(w.sale)} · ${w.year} highlights`;

    const top = (w.top_prices || []).slice().sort((a, b) => b.price_usc - a.price_usc);
    const tmax = top.length ? top[0].price_usc : 1;
    $('#mi-top').innerHTML = top.map((t, i) => `
      <li class="mi-pod${i === 0 ? ' is-first' : ''}" style="--w:${(t.price_usc / tmax) * 100}%"><span class="mi-pod__n">${i + 1}</span>
        <span class="mi-pod__m"><strong>${esc(t.mark)}</strong><small><span class="mi-grade">${esc(t.grade)}</span>${esc(t.country)}</small></span>
        <span class="mi-pod__p">$${(t.price_usc / 100).toFixed(2)}</span></li>`).join('') || '<li class="mi-nodata">No top prices in this report.</li>';
    const v = $('#mi-volume');
    if (w.kilos_sold) {
      const chg = w.kilos_last_year ? ((w.kilos_sold - w.kilos_last_year) / w.kilos_last_year) * 100 : null;
      v.innerHTML = `<span>Mombasa Auction · kilos sold</span><strong>${fmtShort(w.kilos_sold)} kg</strong>${chg != null ? `<span class="mi-delta ${chg >= 0 ? 'is-up' : 'is-down'}">${chg >= 0 ? '▲' : '▼'} ${Math.abs(chg).toFixed(1)}% vs same sale ${w.year - 1}</span>` : ''}`;
    } else v.innerHTML = '';

    // heatmap: grades × origins, one blue hue light → dark
    const ga = w.grade_avgs || {};
    // Countries only (the report's KTDA / East of Rift / West of Rift / Plantations
    // sub-groupings of Kenya are left out of this table).
    const order = ['KENYA', 'RWANDA', 'UGANDA', 'BURUNDI', 'TZ', 'TANZANIA', 'ETHIOPIA', 'MALAWI', 'MOZAMBIQUE', 'MADAGASCAR', 'DRC', 'CONGO'];
    const origins = Object.keys(ga).filter((o) => order.includes(o) && Object.keys(ga[o]).length).sort((a, b) => order.indexOf(a) - order.indexOf(b));
    const allGrades = ['BP1', 'PF1', 'PD', 'DUST1', 'BP', 'PF', 'DUST', 'FNGS', 'BMF'];
    const grades = allGrades.filter((g) => origins.some((o) => ga[o][g]));
    const vals = origins.flatMap((o) => Object.values(ga[o]));
    const lo = Math.min(...vals), hi = Math.max(...vals);
    const tOf = (x) => (hi === lo ? 0.5 : (x - lo) / (hi - lo));
    const shade = (x) => { const t = tOf(x); return `hsl(204 ${48 + t * 22}% ${94 - t * 56}%)`; };
    const nice = (o) => ({ KTDA: 'KTDA', EOR: 'East of Rift', WOR: 'West of Rift', TZ: 'Tanzania', PLANTATIONS: 'Plantations' }[o] || o.charAt(0) + o.slice(1).toLowerCase());
    const firstSec = grades.find((g) => allGrades.indexOf(g) >= 4);
    $('#mi-heat').innerHTML = origins.length ? `
      <div class="mi-heat-scroll"><table class="mi-heat">
        <thead><tr><th scope="col">Grade</th>${origins.map((o) => `<th scope="col">${esc(nice(o))}</th>`).join('')}</tr></thead>
        <tbody>${grades.map((g) => `<tr${g === firstSec ? ' class="is-split"' : ''}><th scope="row">${g}</th>${origins.map((o) => {
          const x = ga[o][g];
          if (!x) return '<td class="is-na">n/a</td>';
          return `<td style="background:${shade(x)};color:${tOf(x) > 0.5 ? '#fff' : '#0a1f2b'}" data-tip="${esc(nice(o))} · ${g}: $${(x / 100).toFixed(2)}/kg">${(x / 100).toFixed(2)}</td>`;
        }).join('')}</tr>`).join('')}</tbody>
      </table></div>
      <div class="mi-heat__foot">
        <div class="mi-heat__scale"><span>$${(lo / 100).toFixed(2)}</span><i style="background:linear-gradient(90deg,${shade(lo)},${shade((lo + hi) / 2)},${shade(hi)})"></i><span>$${(hi / 100).toFixed(2)}</span></div>
      </div>` : '<p class="mi-nodata">No grade averages in this report.</p>';
    $$('#mi-heat td[data-tip]').forEach((c) => {
      c.addEventListener('pointermove', (ev) => showTip(`<div class="mi-tip__row"><span>${esc(c.dataset.tip)}</span></div>`, ev.clientX, ev.clientY));
      c.addEventListener('pointerleave', hideTip);
    });

    const pk = w.packages_sold || {};
    const pg = Object.keys(pk).filter((g) => g !== 'TOTAL');
    const host = $('#mi-packages');
    host.innerHTML = '';
    if (!pg.length) { host.innerHTML = '<p class="mi-nodata">No package breakdown in this report.</p>'; return; }
    const W = Math.max(280, host.clientWidth), H = host.clientHeight || 210, m = { t: 24, r: 10, b: 28, l: 48 };
    const tk = niceTicks(0, Math.max(...pg.map((g) => pk[g])));
    const mx = tk[tk.length - 1];
    const sy = (val) => m.t + (1 - val / mx) * (H - m.t - m.b);
    const slot = (W - m.l - m.r) / pg.length, bw = Math.min(54, slot * 0.62);
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'mi-svg' }, host);
    tk.forEach((t) => {
      el('line', { x1: m.l, x2: W - m.r, y1: sy(t), y2: sy(t), class: 'mi-grid' }, svg);
      el('text', { x: m.l - 8, y: sy(t) + 4, class: 'mi-axis', 'text-anchor': 'end' }, svg).textContent = fmtShort(t);
    });
    const main = ['BP1', 'PF1', 'PD', 'DUST1'];
    const total = pk.TOTAL || pg.reduce((s, g) => s + pk[g], 0);
    pg.forEach((g, i) => {
      const x = m.l + i * slot + (slot - bw) / 2;
      const grp = el('g', { class: 'mi-barg', style: reduce ? '' : `animation-delay:${i * 40}ms` }, svg);
      el('rect', { x, y: sy(pk[g]), width: bw, height: Math.max(0, sy(0) - sy(pk[g])), rx: 4, fill: main.includes(g) ? C.combrok : '#8cc3e6' }, grp);
      el('text', { x: x + bw / 2, y: sy(pk[g]) - 7, class: 'mi-axis mi-axis--val', 'text-anchor': 'middle' }, grp).textContent = fmtShort(pk[g]);
      el('text', { x: x + bw / 2, y: H - 9, class: 'mi-axis mi-axis--strong', 'text-anchor': 'middle' }, svg).textContent = g;
      const hit = el('rect', { x: m.l + i * slot, y: m.t, width: slot, height: H - m.t - m.b, fill: 'transparent' }, svg);
      hit.addEventListener('pointermove', (ev) => showTip(`<div class="mi-tip__h">${g} · ${main.includes(g) ? 'main grade' : 'secondary grade'}</div><div class="mi-tip__row"><span>Packages sold</span><strong>${fmtInt(pk[g])}</strong></div><div class="mi-tip__row"><span>Share of total</span><strong>${((pk[g] / total) * 100).toFixed(1)}%</strong></div>`, ev.clientX, ev.clientY));
      hit.addEventListener('pointerleave', hideTip);
    });
  }
  $('#mi-weekly-sale')?.addEventListener('change', (e) => { state.weekly = num(e.target.value); renderWeekly(); });

  /* ---------------- main render ---------------- */
  function render() {
    syncControls();
    writeUrl();
    const pk = primaryKey();
    const all = rowsOf(state.tea, pk);
    const yearAll = yearRows(all, state.year);
    const sel = yearAll.filter(inRange);
    const priorAll = yearRows(all, state.year - 1);
    const prevSel = priorAll.filter((r) => sel.some((s) => s.sale === r.sale));
    const compareAll = state.src === 'compare' ? yearRows(rowsOf(state.tea, 'auction'), state.year) : null;
    const compareSel = compareAll ? compareAll.filter((r) => sel.some((s) => s.sale === r.sale)) : null;

    const lo = Math.min(state.from, state.to), hi = Math.max(state.from, state.to);
    $('#mi-eyebrow').textContent = `${TEA_LABEL[state.tea]} · ${SRC_LABEL[state.src]}`;
    $('#mi-title').textContent = sel.length ? (lo === hi ? `Sale ${pad2(lo)}, ${state.year}` : `Sales ${pad2(lo)}–${pad2(hi)}, ${state.year}`) : 'No data yet';
    $('#mi-sub').textContent = sel.length
      ? `${sel.length} ${sel.length === 1 ? 'Sale' : 'Sales'}`
      : '';

    const empty = !yearAll.length;
    $('#mi-empty').hidden = !empty;
    $('#mi-body').hidden = empty;
    $('#mi-kpis').hidden = empty;
    if (empty) {
      $('#mi-empty').innerHTML = `<h3>No ${TEA_LABEL[state.tea]} data uploaded yet</h3><p>Figures appear here as soon as they are added in the admin Data Upload panel. Try another tea type or source above, or <a href="/enquiry">request a report</a>.</p>`;
      renderTable([], null);
      return;
    }

    renderKpis(sel, prevSel, compareSel);
    renderTrend(yearAll, compareAll, compareAll ? [] : priorAll);
    $('#mi-bars-sub').textContent = `Kilograms by sale · ${state.year} · ${state.src === 'auction' ? 'Mombasa Auction' : 'Combrok'}`;
    barsChart($('#mi-bars'), yearAll, [lo, hi], state.src === 'auction' ? C.auction : C.combrok);
    const k = weighted(sel), ky = weighted(yearAll);
    $('#mi-gauge-sub').textContent = lo === hi ? `Sale ${pad2(lo)}, ${state.year}` : `Sales ${pad2(lo)}–${pad2(hi)}, ${state.year}`;
    gauge($('#mi-gauge'), k.abs, sel.length < yearAll.length ? ky.abs : null);
    renderStandouts(sel, yearAll);
    renderYoy(sel, priorAll, yearAll);
    renderTable(sel, compareAll);
  }

  function updatedLine() {
    const parts = [];
    for (const tea of ['ctc', 'orthodox']) for (const src of ['broker', 'auction']) {
      const r = data[tea][src];
      if (r.length) parts.push({ tea, src, l: r[r.length - 1] });
    }
    if (!parts.length) { $('#mi-updated').innerHTML = 'No market data uploaded yet'; return; }
    const newest = parts.reduce((a, b) => (b.l.year * 100 + b.l.sale > a.l.year * 100 + a.l.sale ? b : a));
    $('#mi-updated').innerHTML = `<strong>Sale ${pad2(newest.l.sale)} · ${newest.l.year}</strong> <span class="mi-updated__src">${TEA_LABEL[newest.tea]} · ${SRC_LABEL[newest.src]}</span>`;
  }

  /* ---------------- share / CSV ---------------- */
  const toast = (msg) => { const t = $('#mi-toast'); t.textContent = msg; t.classList.add('is-on'); clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('is-on'), 2200); };
  $('#mi-share').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(location.href); toast('Link to this view copied'); }
    catch { toast('Copy the address bar to share this view'); }
  });
  $('#mi-csv').addEventListener('click', () => {
    if (!tableRows.length) { toast('Nothing to download for this view'); return; }
    const cmp = state.src === 'compare' ? yearRows(rowsOf(state.tea, 'auction'), state.year) : null;
    const head = ['Year', 'Sale', 'Lots offered', 'Lots sold', 'Kg offered', 'Kg sold', 'Absorption %', 'Avg price USD/kg'].concat(cmp ? ['Auction avg price USD/kg'] : []);
    const lines = [head].concat(tableRows.slice().sort((a, b) => a.sale - b.sale).map((r) => {
      const a = cmp?.find((x) => x.sale === r.sale);
      return [r.year, r.sale, r.lotsOffered, r.lotsSold, r.qtyOffered, r.qtySold, r.abs.toFixed(2), r.price.toFixed(2)].concat(cmp ? [a ? a.price.toFixed(2) : ''] : []);
    }));
    const blob = new Blob([lines.map((l) => l.join(',')).join('\r\n')], { type: 'text/csv' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `combrok-${state.tea}-${state.src}-${state.year}-sales-${pad2(Math.min(state.from, state.to))}-${pad2(Math.max(state.from, state.to))}.csv`;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    toast('CSV downloaded');
  });

  /* ---------------- resize ---------------- */
  let rt = 0, lastW = window.innerWidth;
  window.addEventListener('resize', () => {
    if (Math.abs(window.innerWidth - lastW) < 8) return;
    lastW = window.innerWidth;
    clearTimeout(rt);
    rt = setTimeout(() => { render(); renderWeekly(); }, 180);
  });

  /* ---------------- data loading (live) ----------------
     Every file is fetched with cache:'no-store' (and the server sends
     Cache-Control: no-cache for /assets/data/), so each check sees the
     newest upload. While the page is open it re-checks every 60 seconds
     and whenever the tab becomes visible again; if anything changed, the
     dashboard re-renders in place, keeping the visitor's current filters. */
  const FILES = [['ctc', 'broker'], ['ctc', 'auction'], ['orthodox', 'broker'], ['orthodox', 'auction']];
  let signature = '';

  async function loadAll() {
    const res = await Promise.all([...FILES.map(([t, s]) => loadJson(`/assets/data/${t}-${s}.json`)), loadJson('/assets/data/sale-highlights.json')]);
    return { res, sig: JSON.stringify(res) };
  }

  function apply(res) {
    FILES.forEach(([t, s], i) => { data[t][s] = res[i].map(normalize).filter((r) => r.year && r.sale).sort((x, y) => x.year - y.year || x.sale - y.sale); });
    highlights = res[4].filter((x) => x && x.year && x.sale);
  }

  async function refresh() {
    if (document.hidden) return;
    const { res, sig } = await loadAll();
    if (!sig || sig === signature) return;
    // If the visitor was looking at the latest year / latest weekly report,
    // follow the new data forward; otherwise keep exactly what they chose.
    const rows = rowsOf(state.tea, primaryKey());
    const maxYear = rows.length ? rows[rows.length - 1].year : 0;
    const maxSale = yearRows(rows, state.year).slice(-1)[0]?.sale || 0;
    const followYear = state.year === maxYear;
    const followTo = state.to === maxSale;
    const latestWeekly = highlights.reduce((m, h) => Math.max(m, h.year * 100 + h.sale), 0);
    const followWeekly = !state.weekly || state.weekly === latestWeekly;

    signature = sig;
    apply(res);

    if (followYear) {
      const r2 = rowsOf(state.tea, primaryKey());
      const ny = r2.length ? r2[r2.length - 1].year : state.year;
      if (ny !== state.year) { state.year = ny; state.from = state.to = 0; }
      else if (followTo) state.to = yearRows(r2, state.year).slice(-1)[0]?.sale || state.to;
    }
    if (followWeekly) state.weekly = 0;
    updatedLine();
    render();
    renderWeekly();
    toast('New market data loaded');
  }

  (async () => {
    const { res, sig } = await loadAll();
    signature = sig;
    apply(res);
    if (!data[state.tea].broker.length && !data[state.tea].auction.length) state.tea = (data.ctc.broker.length || data.ctc.auction.length) ? 'ctc' : 'orthodox';
    if (!data[state.tea][primaryKey()].length) state.src = data[state.tea].broker.length ? 'broker' : 'auction';
    if (state.src === 'compare' && !(data[state.tea].broker.length && data[state.tea].auction.length)) state.src = 'broker';
    updatedLine();
    render();
    renderWeekly();
    root.classList.add('is-ready');

    setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
  })();
})();
