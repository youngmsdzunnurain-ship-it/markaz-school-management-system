/*
 * MARKAZ — instant navigation.
 * Tells the browser (Chrome/Edge 109+, Safari/Firefox when they support it) to load the main staff
 * pages in the background the moment you hover or press a link, so the next page opens at once.
 * Unsupported browsers ignore it and navigate normally. It never touches chat, print or login pages.
 */
(() => {
  'use strict';
  if (!window.HTMLScriptElement || !HTMLScriptElement.supports || !HTMLScriptElement.supports('speculationrules')) return;
  const pages = ['dashboard', 'students', 'classes', 'attendance', 'teacher-attendance', 'finance', 'settings', 'school-fees', 'print-results', 'online-class'];
  const rules = {
    prerender: [{
      where: { or: pages.map(name => ({ href_matches: '/' + name + '.html' })) },
      eagerness: 'moderate'
    }]
  };
  const tag = document.createElement('script');
  tag.type = 'speculationrules';
  tag.textContent = JSON.stringify(rules);
  document.head.appendChild(tag);
})();
