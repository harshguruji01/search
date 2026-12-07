/**
 * Guru Search - Local Search History Manager
 * Stores recent queries strictly in the user's browser localStorage.
 */
(function (global) {
  'use strict';

  const STORAGE_KEY = 'gs_recent_searches';
  const MAX_ITEMS = 8;

  function getHistory() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return [];
      const parsed = JSON.parse(raw);
      if (!Array.isArray(parsed)) return [];
      return parsed.filter((item) => typeof item === 'string' && item.trim() !== '').slice(0, MAX_ITEMS);
    } catch (_) {
      return [];
    }
  }

  function addHistory(query) {
    const clean = typeof query === 'string' ? query.trim().replace(/\s+/g, ' ') : '';
    if (!clean) return getHistory();

    const existing = getHistory().filter((item) => item.toLowerCase() !== clean.toLowerCase());
    const updated = [clean, ...existing].slice(0, MAX_ITEMS);
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(updated));
    } catch (_) {
      // Ignore storage quota errors
    }
    return updated;
  }

  function clearHistory() {
    try {
      localStorage.removeItem(STORAGE_KEY);
    } catch (_) {
      // Ignore storage errors
    }
  }

  function renderHistoryChips(container, sectionEl, onSelect) {
    if (!container || !sectionEl) return;
    const items = getHistory();
    container.textContent = '';

    if (items.length === 0) {
      sectionEl.hidden = true;
      return;
    }

    sectionEl.hidden = false;
    const fragment = document.createDocumentFragment();
    items.forEach((term) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'chip-btn';
      btn.textContent = term;
      btn.addEventListener('click', () => onSelect(term));
      fragment.appendChild(btn);
    });
    container.appendChild(fragment);
  }

  global.GuruHistory = {
    getHistory,
    addHistory,
    clearHistory,
    renderHistoryChips,
  };
})(window);
