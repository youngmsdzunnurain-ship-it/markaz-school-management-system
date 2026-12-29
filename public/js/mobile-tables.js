/* MARKAZ: label table cells so tables can show as cards on phones. Front end only. */
(function () {
  'use strict';
  function label(table) {
    var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.replace(/\s+/g, ' ').trim(); });
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      Array.prototype.forEach.call(tr.children, function (td, i) {
        if (td.tagName === 'TD' && !td.hasAttribute('data-label') && heads[i]) td.setAttribute('data-label', heads[i]);
      });
    });
    table.classList.add('mk-card-table');
  }
  function run() {
    document.querySelectorAll('table.students-table').forEach(label);
    if (document.body.classList.contains('finance-workspace-page')) {
      document.querySelectorAll('.table-wrap table').forEach(label);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  new MutationObserver(run).observe(document.body, { childList: true, subtree: true });
})();
