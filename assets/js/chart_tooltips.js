(() => {
  'use strict';
  const tip = document.createElement('div');
  tip.className = 'sales-chart-tip';
  tip.hidden = true;
  document.addEventListener('DOMContentLoaded', () => document.body.appendChild(tip));

  let pinned = null;
  let hoverEl = null;

  function chartTipText(el) {
    return (el.getAttribute('data-chart-tip') || el.getAttribute('aria-label') || '').trim();
  }

  function placeTip(el) {
    const text = chartTipText(el);
    if (!text) return;
    tip.textContent = text;
    tip.hidden = false;
    const r = el.getBoundingClientRect();
    const tw = tip.offsetWidth;
    const th = tip.offsetHeight;
    let left = r.left + r.width / 2 - tw / 2;
    let top = r.top - th - 10;
    if (top < 8) top = r.bottom + 10;
    left = Math.max(8, Math.min(left, window.innerWidth - tw - 8));
    tip.style.left = left + 'px';
    tip.style.top = top + 'px';
  }

  function hideTip() {
    if (pinned) return;
    tip.hidden = true;
    hoverEl = null;
  }

  function unpin() {
    if (pinned) pinned.classList.remove('is-chart-selected');
    pinned = null;
    if (!hoverEl) tip.hidden = true;
  }

  document.addEventListener('pointerover', (e) => {
    const el = e.target.closest('[data-chart-tip]');
    if (!el) return;
    hoverEl = el;
    if (!pinned) placeTip(el);
  });

  document.addEventListener('pointermove', (e) => {
    const el = e.target.closest('[data-chart-tip]');
    if (!el || pinned) return;
    hoverEl = el;
    placeTip(el);
  });

  document.addEventListener('pointerout', (e) => {
    const el = e.target.closest('[data-chart-tip]');
    if (!el) return;
    if (el.contains(e.relatedTarget)) return;
    if (hoverEl === el) hideTip();
  });

  document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-chart-tip]');
    if (el) {
      e.preventDefault();
      if (pinned && pinned !== el) pinned.classList.remove('is-chart-selected');
      if (pinned === el) {
        unpin();
        hoverEl = el;
        placeTip(el);
        return;
      }
      pinned = el;
      el.classList.add('is-chart-selected');
      placeTip(el);
      return;
    }
    if (!e.target.closest('.sales-chart-tip')) unpin();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') unpin();
  });
})();
