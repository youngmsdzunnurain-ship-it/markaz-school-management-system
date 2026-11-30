/*
 * MARKAZ Finance — usability layer.
 * Loaded after finance.js. It only adds to the page: it never changes how money is
 * calculated, saved, approved or posted. If this file fails to load, Finance keeps working
 * (finance.js falls back to the browser's own confirm box).
 */
(() => {
  'use strict';

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const cellText = el => String(el.innerText || el.textContent || '').replace(/\s*\n+\s*/g, ' · ').replace(/\s+/g, ' ').trim();
  const todayStamp = () => new Date().toISOString().slice(0, 10);

  /* ---------------------------------------------------------------------------
   * 1. Styled confirmation dialog (replaces the plain browser confirm box)
   * ------------------------------------------------------------------------- */
  let confirmDialog = null;
  function buildConfirmDialog() {
    const dialog = document.createElement('dialog');
    dialog.className = 'finance-confirm';
    dialog.setAttribute('aria-labelledby', 'financeConfirmTitle');
    dialog.innerHTML =
      '<form method="dialog">' +
      '<span class="finance-confirm-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>' +
      '<h3 id="financeConfirmTitle">Please confirm</h3>' +
      '<p class="finance-confirm-message"></p>' +
      '<div class="finance-confirm-actions">' +
      '<button type="submit" value="cancel" class="btn btn-light">Cancel</button>' +
      '<button type="submit" value="ok" class="btn btn-primary finance-confirm-ok">Yes, continue</button>' +
      '</div></form>';
    document.body.appendChild(dialog);
    return dialog;
  }

  window.MARKAZ_confirmDialog = message => new Promise(resolve => {
    if (typeof HTMLDialogElement === 'undefined' || typeof HTMLDialogElement.prototype.showModal !== 'function') {
      resolve(window.confirm(message));
      return;
    }
    confirmDialog = confirmDialog || buildConfirmDialog();
    const dialog = confirmDialog;
    const text = String(message || '');
    const risky = /permanently delete|reject|reset|deactivate/i.test(text);
    $('.finance-confirm-message', dialog).textContent = text;
    dialog.classList.toggle('is-risky', risky);
    $('#financeConfirmTitle', dialog).textContent = risky ? 'This action needs care' : 'Please confirm';
    const icon = $('.finance-confirm-icon i', dialog);
    icon.className = risky ? 'fa-solid fa-triangle-exclamation' : 'fa-solid fa-shield-halved';
    dialog.returnValue = '';
    const onClose = () => {
      dialog.removeEventListener('close', onClose);
      resolve(dialog.returnValue === 'ok');
    };
    dialog.addEventListener('close', onClose);
    dialog.showModal();
    $('.btn-light', dialog).focus();
  });

  /* ---------------------------------------------------------------------------
   * 2. CSV export
   * ------------------------------------------------------------------------- */
  function csvValue(raw) {
    const text = String(raw ?? '');
    const money = text.match(/^₦\s?(-?[\d,]+(?:\.\d{1,2})?)$/);
    const value = money ? money[1].replace(/,/g, '') : text;
    return '"' + value.replace(/"/g, '""') + '"';
  }

  function downloadCsv(rows, name) {
    const body = '\uFEFF' + rows.map(row => row.map(csvValue).join(',')).join('\r\n');
    const blob = new Blob([body], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'markaz-' + name + '-' + todayStamp() + '.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
  }

  function tableRows(table) {
    const headers = $$('thead th', table);
    const keep = headers.map(th => {
      const label = cellText(th);
      return label !== '' && !/^actions?$/i.test(label);
    });
    const rows = [headers.filter((_, i) => keep[i]).map(cellText)];
    $$('tbody tr', table).forEach(tr => {
      if (tr.hidden || $('td.empty', tr)) return;
      const cells = $$(':scope > td', tr);
      rows.push(cells.filter((_, i) => keep[i] !== false).map(cellText));
    });
    return rows;
  }

  function notify(message, error) {
    if (typeof window.notice === 'function') window.notice(message, error);
  }

  /* ---------------------------------------------------------------------------
   * 3. Print one section (not the whole workspace)
   * ------------------------------------------------------------------------- */
  function printSection(target, title, skipSelectors = []) {
    const hiddenNodes = [];
    const openedDetails = [];
    const head = document.createElement('div');
    head.className = 'finance-print-head';
    const who = ($('#adminName') || {}).textContent || '';
    head.innerHTML =
      '<strong>MARKAZ</strong>' +
      '<span>Centre for Learning and Memorization of the Glorious Qur\u2019an</span>' +
      '<h2>' + esc(title) + '</h2>' +
      '<small>Printed ' + esc(new Date().toLocaleString('en-NG', { dateStyle: 'medium', timeStyle: 'short' })) + (who ? ' · ' + esc(who) : '') + '</small>';
    target.prepend(head);

    for (let node = target; node && node !== document.body; node = node.parentElement) {
      Array.from(node.parentElement ? node.parentElement.children : []).forEach(sibling => {
        if (sibling !== node && sibling.tagName !== 'SCRIPT' && sibling.tagName !== 'STYLE') {
          sibling.classList.add('finance-print-hide');
          hiddenNodes.push(sibling);
        }
      });
    }
    skipSelectors.forEach(selector => $$(selector, target).forEach(el => { el.classList.add('finance-print-hide'); hiddenNodes.push(el); }));
    $$('details:not([open])', target).forEach(d => { d.open = true; openedDetails.push(d); });
    target.classList.add('finance-print-target');
    document.body.classList.add('finance-printing');

    let cleaned = false;
    const cleanup = () => {
      if (cleaned) return;
      cleaned = true;
      window.removeEventListener('afterprint', cleanup);
      head.remove();
      hiddenNodes.forEach(n => n.classList.remove('finance-print-hide'));
      openedDetails.forEach(d => { d.open = false; });
      target.classList.remove('finance-print-target');
      document.body.classList.remove('finance-printing');
    };
    window.addEventListener('afterprint', cleanup);
    window.print();
    // Some phone browsers never fire afterprint; clean up on the next tap or after a while.
    document.addEventListener('pointerdown', cleanup, { once: true });
    setTimeout(cleanup, 120000);
  }

  /* ---------------------------------------------------------------------------
   * 4. Per-table tools: search, status filter, Export CSV, Print
   * ------------------------------------------------------------------------- */
  const TABLES = [
    { id: 'studentFeesRows', title: 'Student fees register', slug: 'student-fees-register', search: false },
    { id: 'feeArrearsRows', title: 'Outstanding balances and arrears', slug: 'arrears', search: true },
    { id: 'studentStatementRows', title: 'Student account statement', slug: 'student-statement', search: false },
    { id: 'paymentHistory', title: 'Payments and receipts', slug: 'payments', search: true, status: true, limit: 300 },
    { id: 'incomeRows', title: 'Other income register', slug: 'other-income', search: true },
    { id: 'expenses', title: 'Expense register', slug: 'expenses', search: true },
    { id: 'payrollRows', title: 'Teacher salary register', slug: 'payroll', search: false },
    { id: 'payrollHistoryRows', title: 'Payroll history', slug: 'payroll-history', search: true },
    { id: 'payrollAttendanceRows', title: 'Payroll attendance history', slug: 'payroll-attendance', search: true },
    { id: 'financeAuditRows', title: 'Finance audit trail', slug: 'audit-trail', search: false }
  ];
  const filterState = new Map();

  function buildTools(config) {
    const tbody = document.getElementById(config.id);
    if (!tbody) return;
    const table = tbody.closest('table');
    const wrap = table.closest('.table-wrap') || table;
    if (!wrap.parentNode) return;
    const bar = document.createElement('div');
    bar.className = 'finance-table-tools';
    bar.setAttribute('role', 'group');
    bar.setAttribute('aria-label', config.title + ' tools');
    bar.innerHTML =
      (config.search ? '<label class="finance-tool-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Search ' + esc(config.title) + '</span><input type="search" placeholder="Search this list" autocomplete="off"></label>' : '') +
      (config.status ? '<label class="finance-tool-status"><span class="sr-only">Filter by status</span><select><option value="">All statuses</option></select></label>' : '') +
      '<span class="finance-table-count" aria-live="polite"></span>' +
      '<span class="finance-tool-buttons">' +
      '<button type="button" class="btn btn-light finance-tool-btn" data-tool="csv"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> Export CSV</button>' +
      '<button type="button" class="btn btn-light finance-tool-btn" data-tool="print"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>' +
      '</span>';
    wrap.parentNode.insertBefore(bar, wrap);

    const state = { text: '', status: '' };
    filterState.set(config.id, { config, bar, tbody, state });

    const input = $('input[type=search]', bar);
    if (input) input.addEventListener('input', () => { state.text = input.value.trim().toLowerCase(); applyFilter(config.id); });
    const select = $('select', bar);
    if (select) select.addEventListener('change', () => { state.status = select.value; applyFilter(config.id); });

    $('[data-tool=csv]', bar).addEventListener('click', () => {
      const rows = tableRows(table);
      if (rows.length < 2) { notify('There is nothing to export yet. Load or record some data first.', true); return; }
      downloadCsv(rows, config.slug);
    });
    $('[data-tool=print]', bar).addEventListener('click', () => {
      const panel = table.closest('.panel') || table.closest('.tab-panel');
      printSection(panel, config.title);
    });
  }

  function applyFilter(id) {
    const entry = filterState.get(id);
    if (!entry) return;
    const { config, bar, tbody, state } = entry;
    const rows = $$(':scope > tr', tbody).filter(tr => !$('td.empty', tr));
    let shown = 0;
    rows.forEach(tr => {
      const textOk = !state.text || tr.textContent.toLowerCase().includes(state.text);
      const pill = $('.pill', tr);
      const statusOk = !state.status || (pill && pill.textContent.trim().toLowerCase() === state.status);
      tr.hidden = !(textOk && statusOk);
      if (!tr.hidden) shown += 1;
    });
    const count = $('.finance-table-count', bar);
    if (count) {
      if (!rows.length) count.textContent = '';
      else {
        let label = (state.text || state.status) ? 'Showing ' + shown + ' of ' + rows.length : rows.length + (rows.length === 1 ? ' record' : ' records');
        if (config.limit && rows.length >= config.limit) label += ' · only the latest ' + config.limit + ' are loaded';
        count.textContent = label;
      }
    }
    const select = $('select', bar);
    if (select) {
      const found = [...new Set(rows.map(tr => { const p = $('.pill', tr); return p ? p.textContent.trim().toLowerCase() : ''; }).filter(Boolean))].sort();
      const signature = found.join('|');
      if (select.dataset.signature !== signature) {
        select.innerHTML = '<option value="">All statuses</option>' + found.map(v => '<option value="' + esc(v) + '">' + esc(v.charAt(0).toUpperCase() + v.slice(1)) + '</option>').join('');
        select.dataset.signature = signature;
        select.value = found.includes(state.status) ? state.status : '';
        if (!found.includes(state.status)) state.status = '';
      }
    }
  }

  /* ---------------------------------------------------------------------------
   * 5. Financial report: export + print
   * ------------------------------------------------------------------------- */
  function buildReportTools() {
    const filters = $('#tab-reports .report-filters');
    if (!filters) return;
    const bar = document.createElement('div');
    bar.className = 'finance-table-tools finance-report-tools';
    bar.innerHTML =
      '<span class="finance-table-count">Export or print the report for the dates above.</span>' +
      '<span class="finance-tool-buttons">' +
      '<button type="button" class="btn btn-light finance-tool-btn" data-tool="csv"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> Export CSV</button>' +
      '<button type="button" class="btn btn-light finance-tool-btn" data-tool="print"><i class="fa-solid fa-print" aria-hidden="true"></i> Print report</button>' +
      '</span>';
    filters.insertAdjacentElement('afterend', bar);

    $('[data-tool=csv]', bar).addEventListener('click', () => {
      const rows = [['MARKAZ financial report'], ['From', ($('#reportFrom') || {}).value || ''], ['To', ($('#reportTo') || {}).value || ''], []];
      $$('#tab-reports .report-metrics article').forEach(card => {
        const label = cellText($('span', card) || card);
        const value = cellText($('strong', card) || card);
        rows.push([label, value]);
      });
      const categoryTable = $('#reportCategories') && $('#reportCategories').closest('table');
      if (categoryTable) {
        rows.push([], ['Expenses by category']);
        tableRows(categoryTable).forEach(r => rows.push(r));
      }
      downloadCsv(rows, 'financial-report');
    });
    $('[data-tool=print]', bar).addEventListener('click', () => {
      printSection($('#tab-reports'), 'Income and expense report · ' + (($('#reportFrom') || {}).value || '') + ' to ' + (($('#reportTo') || {}).value || ''), ['#financeAuditPanel', '.finance-report-tools']);
    });
  }

  /* ---------------------------------------------------------------------------
   * 6. Phone layout: label every cell so wide tables can stack as cards
   * ------------------------------------------------------------------------- */
  const STACK_IDS = ['studentFeesRows', 'feeArrearsRows', 'studentStatementRows', 'paymentHistory', 'incomeRows', 'expenses', 'payrollRows', 'payrollHistoryRows', 'payrollAttendanceRows', 'financeAuditRows', 'recentPayments', 'reportCategories'];
  function labelStackedTables() {
    STACK_IDS.forEach(id => {
      const tbody = document.getElementById(id);
      if (!tbody) return;
      const table = tbody.closest('table');
      table.classList.add('finance-stack');
      const heads = $$('thead th', table).map(cellText);
      $$(':scope > tr', tbody).forEach(tr => {
        let index = 0;
        $$(':scope > td', tr).forEach(td => {
          if (td.colSpan > 1) { index += td.colSpan; return; }
          if (!td.dataset.label) td.dataset.label = heads[index] || '';
          index += 1;
        });
      });
    });
  }

  /* ---------------------------------------------------------------------------
   * 7. Consistent action buttons and loading placeholders
   * ------------------------------------------------------------------------- */
  function polishControls() {
    $$('button.action-link[data-decision="approve"], button.action-link[data-decision="confirm"], button.action-link[data-approve-expense], button.action-link[data-approve-term-adjustment]').forEach(button => {
      button.classList.add('finance-action-button', 'finance-action-confirm');
    });
    $$('td.empty, .chart-empty').forEach(el => {
      el.classList.toggle('is-loading', /^\s*(loading|searching)/i.test(el.textContent));
    });
  }

  /* ---------------------------------------------------------------------------
   * 8. Student Fees: show one section at a time (default: everything, as before)
   * ------------------------------------------------------------------------- */
  const VIEWS = [
    { key: 'all', label: 'All', icon: 'fa-layer-group', selectors: [] },
    { key: 'rates', label: 'Fee rates', icon: 'fa-sliders', selectors: ['.student-fees-rate-panel'] },
    { key: 'register', label: 'Register', icon: 'fa-users', selectors: ['#studentFeesRegister'] },
    { key: 'statement', label: 'Statements', icon: 'fa-file-lines', selectors: ['#studentStatementPanel'] },
    { key: 'arrears', label: 'Arrears', icon: 'fa-hourglass-half', selectors: ['#feeArrearsPanel'] },
    { key: 'support', label: 'Fee support', icon: 'fa-hand-holding-heart', selectors: ['#tab-fees .fee-support-grid'] }
  ];

  function setFeesView(key) {
    const view = VIEWS.find(v => v.key === key) || VIEWS[0];
    VIEWS.forEach(v => v.selectors.forEach(selector => $$(selector).forEach(el => {
      el.classList.toggle('finance-view-hidden', view.key !== 'all' && v.key !== view.key);
    })));
    $$('.finance-view-switch [data-view]').forEach(button => {
      const active = button.dataset.view === view.key;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    try { sessionStorage.setItem('markazFinanceFeesView', view.key); } catch (e) { /* storage may be blocked */ }
  }

  function buildFeesViewSwitch() {
    const anchor = $('#studentFeesSectionNav');
    if (!anchor) return;
    const wrap = document.createElement('div');
    wrap.className = 'finance-view-switch';
    wrap.setAttribute('role', 'group');
    wrap.setAttribute('aria-label', 'Choose which Student Fees section to show');
    wrap.innerHTML = '<span class="finance-view-label">Show</span>' + VIEWS.map(v =>
      '<button type="button" data-view="' + v.key + '" aria-pressed="false"><i class="fa-solid ' + v.icon + '" aria-hidden="true"></i><span>' + esc(v.label) + '</span></button>').join('');
    anchor.insertAdjacentElement('afterend', wrap);
    wrap.addEventListener('click', event => {
      const button = event.target.closest('[data-view]');
      if (button) setFeesView(button.dataset.view);
    });
    // "Edit" in the register fills the fee-support form, so that form must be visible.
    document.addEventListener('click', event => {
      if (event.target.closest('[data-edit-fee-student]')) setFeesView('support');
    }, true);
    let saved = 'all';
    try { saved = sessionStorage.getItem('markazFinanceFeesView') || 'all'; } catch (e) { saved = 'all'; }
    setFeesView(saved);
  }

  /* ---------------------------------------------------------------------------
   * 9. Remember the open tab so refresh and the receipt "Back" button return to it
   * ------------------------------------------------------------------------- */
  function rememberTabInAddress() {
    const known = ['overview', 'fees', 'payments', 'expenses', 'payroll', 'reports'];
    const initial = (location.hash || '').replace('#', '');
    if (['fees', 'expenses', 'reports'].includes(initial) && typeof window.showTab === 'function') window.showTab(initial);
    $$('.finance-nav-link').forEach(button => button.addEventListener('click', () => {
      const name = button.dataset.tab;
      if (known.includes(name) && history.replaceState) history.replaceState(null, '', name === 'overview' ? location.pathname + location.search : '#' + name);
    }));
  }

  /* ---------------------------------------------------------------------------
   * Start-up: build once, then keep labels/filters in step when tables re-render
   * ------------------------------------------------------------------------- */
  function refreshAll() {
    labelStackedTables();
    polishControls();
    filterState.forEach((_, id) => applyFilter(id));
  }

<<<<<<< HEAD
  function start() {
=======

  /* ---------------------------------------------------------------------------
   * 10. Keep the Finance welcome text. dashboard.js (shared with the main
   *     dashboard) overwrites it with the dashboard sentence about students,
   *     classes and results, which is wrong on the Finance page.
   * ------------------------------------------------------------------------- */
  function keepFinanceWelcome() {
    const desc = document.getElementById('dashboardWelcomeDescription');
    if (!desc) return;
    const copy = desc.textContent.trim();
    if (!copy || typeof MutationObserver === 'undefined') return;
    const keep = () => { if (desc.textContent !== copy) desc.textContent = copy; };
    new MutationObserver(keep).observe(desc, { childList: true, characterData: true, subtree: true });
  }

  function start() {
    keepFinanceWelcome();
>>>>>>> c4bc8e0f8060b303daf82bc3bd756d42def0b5d9
    TABLES.forEach(buildTools);
    buildReportTools();
    buildFeesViewSwitch();
    rememberTabInAddress();
    refreshAll();

    const root = $('.page-content');
    if (!root || typeof MutationObserver === 'undefined') return;
    let queued = false;
    const observer = new MutationObserver(() => {
      if (queued) return;
      queued = true;
      requestAnimationFrame(() => {
        queued = false;
        observer.disconnect();
        try { refreshAll(); } finally { observer.observe(root, { childList: true, subtree: true }); }
      });
    });
    observer.observe(root, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
