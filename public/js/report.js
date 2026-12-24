/*
 * The report page: puts new results in place when a filter changes (the address follows, so
 * it can be shared and Back works), draws the line charts, shows a mark's numbers when you
 * point at it, opens a row's details and keeps the chosen columns. Without it the page still
 * works with plain links and the form.
 */
(function () {
  'use strict';

  const page = document.getElementById('report');
  if (!page) return;
  const form = document.getElementById('report-filters');
  const results = document.getElementById('report-results');
  const tip = document.getElementById('report-tip');
  let asked = 0;

  // Both are placed on the window; inside the layout's animated area they would be placed in it.
  document.body.append(document.getElementById('report-detail'), tip);

  /* ---- Results ---- */

  async function load(url, { push = true, top = false } = {}) {
    const turn = ++asked;
    const partial = new URL(url, location.href);
    partial.searchParams.set('partial', '1');
    results.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(partial, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      // Signed out, or anything unexpected: open the page itself.
      if (!response.ok || response.redirected) throw new Error(String(response.status));
      const html = await response.text();
      if (turn !== asked) return;
      results.innerHTML = html;
      if (push) history.pushState({ report: true }, '', url);
      fillForm();
      draw();
      if (top) results.scrollIntoView({ block: 'start', behavior: 'smooth' });
    } catch (error) {
      if (turn === asked) location.href = url;
      return;
    } finally {
      if (turn === asked) results.removeAttribute('aria-busy');
    }
  }

  // The form shows what the results were made with (a quick filter or Back changes it too).
  function fillForm() {
    const now = results.querySelector('[data-state]').dataset;
    const filters = JSON.parse(now.filters || '{}');
    const shown = JSON.parse(now.shown || '[]');
    form.querySelectorAll('[data-filter]').forEach((select) => {
      select.value = filters[select.dataset.filter] || '';
      // One of a column to choose: there with the column, or while it filters.
      if (select.dataset.column) select.closest('.rp-field').hidden = !shown.includes(select.dataset.column) && !select.value;
    });
    ['range', 'from', 'to', 'sort', 'dir'].forEach((name) => { form.elements[name].value = now[name] || ''; });
    if (form.elements.q && document.activeElement !== form.elements.q) form.elements.q.value = now.search || '';
    document.getElementById('report-dates').textContent = now.rangeLabel;
    form.querySelectorAll('.rp-range').forEach((button) => {
      if (button.dataset.range === now.range) button.setAttribute('aria-current', 'true');
      else button.removeAttribute('aria-current');
    });
  }

  function fromForm() {
    const url = new URL(page.dataset.url, location.href);
    new FormData(form).forEach((value, name) => { if (value !== '') url.searchParams.set(name, value); });
    load(url.toString());
  }

  function closeDates() {
    const button = form.querySelector('.rp-dates');
    if (window.bootstrap) window.bootstrap.Dropdown.getOrCreateInstance(button).hide();
  }

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    closeDates();
    fromForm();
  });
  form.addEventListener('change', (event) => {
    if (event.target.matches('[data-filter]')) fromForm();
  });
  let typing;
  form.elements.q?.addEventListener('input', () => {
    clearTimeout(typing);
    typing = setTimeout(fromForm, 350);
  });
  form.addEventListener('click', (event) => {
    const range = event.target.closest('.rp-range');
    if (!range) return;
    form.elements.from.value = form.elements.to.value = '';
    form.elements.range.value = range.dataset.range;
    closeDates();
    fromForm();
  });
  window.addEventListener('popstate', () => load(location.href, { push: false }));

  /* ---- Links, rows, columns ---- */

  results.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-report-link]');
    if (link) {
      if (event.ctrlKey || event.metaKey || event.shiftKey) return;
      event.preventDefault();
      load(link.href, { top: link.hasAttribute('data-top') });
      return;
    }
    if (event.target.closest('[data-print]')) return window.print();
    const asTable = event.target.closest('[data-as-table]');
    if (asTable) return toggleTable(asTable);
    const move = event.target.closest('[data-move]');
    if (move) return moveColumn(move);
    const panel = event.target.closest('[data-columns]');
    if (panel && event.target.closest('[data-columns-save]')) return saveColumns([...panel.querySelectorAll('input:checked')].map((box) => box.value));
    if (panel && event.target.closest('[data-columns-reset]')) return saveColumns([]);
    const row = event.target.closest('tr[data-detail]');
    if (row && !event.target.closest('a') && !String(window.getSelection())) openDetail(row.dataset.detail);
  });

  function toggleTable(button) {
    const chart = button.closest('.rp-chart');
    const table = chart.querySelector('[data-chart-table]');
    const open = table.hidden;
    table.hidden = !open;
    chart.querySelector('[data-chart-body]').hidden = open;
    button.setAttribute('aria-pressed', String(open));
    button.textContent = open ? 'Show the chart' : 'Show as a table';
    if (!open) draw();
  }

  function moveColumn(button) {
    const item = button.closest('li');
    if (button.dataset.move === '-1') item.previousElementSibling?.before(item);
    else item.nextElementSibling?.after(item);
    button.focus();
  }

  async function saveColumns(columns) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const response = await fetch(page.dataset.columnsUrl, {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ columns }),
    });
    if (!response.ok) return location.reload();
    // A column taken away takes its filter with it ("Use the default": the default ones stay).
    // A filter whose column wasn't shown before (from a shared address) stays.
    const before = JSON.parse(results.querySelector('[data-state]')?.dataset.shown || '[]');
    const { columns: shown } = await response.json();
    const url = new URL(location.href);
    form.querySelectorAll('[data-column]').forEach((select) => {
      if (before.includes(select.dataset.column) && !shown.includes(select.dataset.column)) url.searchParams.delete(`f[${select.dataset.filter}]`);
    });
    load(url.toString(), { push: url.toString() !== location.href });
  }

  // Only the row opened last is shown: an earlier one's details may come after it.
  let opened = 0;
  async function openDetail(url) {
    const turn = ++opened;
    const body = document.getElementById('report-detail-body');
    body.textContent = 'Loading…';
    window.bootstrap?.Offcanvas.getOrCreateInstance(document.getElementById('report-detail')).show();
    try {
      const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (turn !== opened) return;
      // Signed out: the page itself goes to sign in.
      if (response.redirected || response.status === 401) return location.reload();
      if (!response.ok) throw new Error(String(response.status));
      const html = await response.text();
      if (turn === opened) body.innerHTML = html;
    } catch (error) {
      if (turn === opened) body.textContent = 'The details could not be loaded. Try again.';
    }
  }

  /* ---- Pointing at a mark ---- */

  function showTip(title, value, x, y) {
    const strong = document.createElement('b');
    strong.textContent = value;
    tip.replaceChildren(strong, document.createTextNode(title));
    tip.hidden = false;
    const box = tip.getBoundingClientRect();
    tip.style.left = Math.max(8, Math.min(x + 12, innerWidth - box.width - 8)) + 'px';
    tip.style.top = Math.max(8, y - box.height - 12) + 'px';
  }
  const hideTip = () => { tip.hidden = true; };
  results.addEventListener('pointermove', (event) => {
    const mark = event.target.closest('[data-tip]');
    if (mark) showTip(mark.dataset.tip, mark.dataset.tipValue, event.clientX, event.clientY);
    else if (!event.target.closest('[data-line]')) hideTip();
  });
  results.addEventListener('pointerleave', hideTip);

  /* ---- Line charts ---- */

  const SVG = 'http://www.w3.org/2000/svg';
  function add(parent, name, attributes, text) {
    const node = document.createElementNS(SVG, name);
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    if (text !== undefined) node.textContent = text;
    parent.append(node);
    return node;
  }

  // 0, 500, 1,000… : about four round steps up to the highest value.
  function steps(highest) {
    const rough = highest / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max([1, 2, 2.5, 5, 10].find((n) => n * power >= rough) * power, highest <= 4 ? 1 : 0);
    const marks = [];
    for (let at = 0; at < highest + step; at += step) marks.push(at);
    return marks;
  }
  const short = (value, highest) => (highest >= 10000
    ? new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(value)
    : value.toLocaleString('en', { maximumFractionDigits: 2 }));

  function drawLine(box) {
    const points = JSON.parse(box.dataset.points);
    const width = box.clientWidth;
    const height = box.clientHeight;
    if (!width) return;
    const highest = Math.max(...points.map((point) => point[1]));
    const marks = steps(highest);
    const limit = marks[marks.length - 1];
    const label = (value) => box.dataset.sign + short(value, limit);
    const left = Math.max(...marks.map((mark) => label(mark).length)) * 6.5 + 10;
    const area = { left, right: width - 14, top: 18, bottom: height - 22 };
    const x = (i) => (points.length === 1 ? (area.left + area.right) / 2 : area.left + (i / (points.length - 1)) * (area.right - area.left));
    const y = (value) => area.bottom - (Math.max(0, value) / limit) * (area.bottom - area.top);

    box.replaceChildren();
    const svg = add(box, 'svg', { viewBox: `0 0 ${width} ${height}`, 'aria-hidden': 'true' });
    marks.forEach((mark) => {
      add(svg, 'line', { class: 'rp-grid-line', x1: area.left, x2: area.right, y1: y(mark), y2: y(mark) });
      add(svg, 'text', { class: 'rp-axis-text', x: area.left - 8, y: y(mark) + 4, 'text-anchor': 'end' }, label(mark));
    });
    const every = Math.ceil(points.length / Math.max(2, Math.floor((area.right - area.left) / 72)));
    points.forEach((point, i) => {
      if (i % every === 0) add(svg, 'text', { class: 'rp-axis-text', x: x(i), y: height - 4, 'text-anchor': i === 0 && points.length > 1 ? 'start' : 'middle' }, point[0]);
    });
    const line = points.map((point, i) => `${x(i)},${y(point[1])}`).join(' ');
    if (points.length > 1) {
      add(svg, 'polygon', { class: 'rp-area', points: `${area.left},${area.bottom} ${line} ${area.right},${area.bottom}` });
      add(svg, 'polyline', { class: 'rp-stroke', points: line });
    }
    // Only the highest one is written; pointing shows the others, and the table has them all.
    const peak = points.findIndex((point) => point[1] === highest);
    const end = x(peak) > area.right - 40 ? 'end' : x(peak) < area.left + 40 ? 'start' : 'middle';
    add(svg, 'circle', { class: 'rp-dot', cx: x(peak), cy: y(highest), r: 4.5 });
    add(svg, 'text', { class: 'rp-peak', x: x(peak), y: y(highest) - 9, 'text-anchor': end }, points[peak][2]);

    const cross = add(svg, 'line', { class: 'rp-cross', y1: area.top, y2: area.bottom, visibility: 'hidden' });
    const dot = add(svg, 'circle', { class: 'rp-dot', r: 4.5, visibility: 'hidden' });
    const point = (event) => {
      const frame = box.getBoundingClientRect();
      const share = (event.clientX - frame.left - area.left) / (area.right - area.left);
      const i = points.length === 1 ? 0 : Math.max(0, Math.min(points.length - 1, Math.round(share * (points.length - 1))));
      cross.setAttribute('x1', x(i));
      cross.setAttribute('x2', x(i));
      dot.setAttribute('cx', x(i));
      dot.setAttribute('cy', y(points[i][1]));
      cross.setAttribute('visibility', 'visible');
      dot.setAttribute('visibility', 'visible');
      showTip(points[i][0], points[i][2], frame.left + x(i), frame.top + y(points[i][1]));
    };
    svg.addEventListener('pointermove', point);
    svg.addEventListener('pointerdown', point);
    svg.addEventListener('pointerleave', () => {
      cross.setAttribute('visibility', 'hidden');
      dot.setAttribute('visibility', 'hidden');
      hideTip();
    });
  }

  function draw() {
    results.querySelectorAll('[data-line]').forEach(drawLine);
  }
  let width = 0;
  new ResizeObserver(() => {
    if (results.clientWidth === width) return;
    width = results.clientWidth;
    draw();
  }).observe(results);
})();
