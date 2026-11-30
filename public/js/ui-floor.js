/*
 * MARKAZ — type-size floor.
 * Nothing the user has to read should be smaller than 11px on screen (Material's smallest
 * label size; Apple's minimum is 11pt). Instead of chasing every page-specific rule, this
 * marks any text element that renders below 11px with the class "ui-floor", and
 * css/desktop-fit.css raises it to 11px — on screen only, so printed reports are untouched.
 * It only ever RAISES text; it never shrinks anything. Runs for future pages automatically.
 */
(() => {
  'use strict';
  const MIN = 11; // effective on-screen px (page-fit zoom is taken into account)
  const zoom = () => parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--page-zoom')) || 1;
  const seen = new WeakSet();

  function scan(root) {
    if (!root || root.nodeType !== 1) return;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode: node => (node.nodeValue || '').trim().length > 1 ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT
    });
    let node;
    while ((node = walker.nextNode())) {
      const el = node.parentElement;
      if (!el || seen.has(el) || el.closest('script,style,svg,canvas')) continue;
      seen.add(el);
      const size = parseFloat(getComputedStyle(el).fontSize);
      if (size && size * zoom() < MIN - 0.01) el.classList.add('ui-floor');
    }
  }

  function start() {
    scan(document.body);
    if (typeof MutationObserver === 'undefined') return;
    let queue = [];
    let scheduled = false;
    new MutationObserver(records => {
      records.forEach(r => r.addedNodes.forEach(n => { if (n.nodeType === 1) queue.push(n); }));
      if (scheduled || !queue.length) return;
      scheduled = true;
      requestAnimationFrame(() => {
        const batch = queue; queue = []; scheduled = false;
        batch.forEach(n => { if (n.isConnected) scan(n); });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
