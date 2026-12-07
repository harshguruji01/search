/**
 * Guru Search - Theme & Navigation Controller
 */
(function () {
  'use strict';

  const STORAGE_KEY = 'gs_theme';

  function getPreferredTheme() {
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      if (saved === 'dark' || saved === 'light') {
        return saved;
      }
    } catch (_) {
      // Ignore storage access errors
    }
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      return 'dark';
    }
    return 'light';
  }

  function applyTheme(theme) {
    const isDark = theme === 'dark';
    if (isDark) {
      document.documentElement.setAttribute('data-theme', 'dark');
    } else {
      document.documentElement.removeAttribute('data-theme');
    }

    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
      const label = btn.querySelector('[data-theme-label]');
      if (label) {
        label.textContent = isDark ? 'Light' : 'Dark';
      }
      const icon = btn.querySelector('[data-theme-icon]');
      if (icon) {
        icon.textContent = isDark ? '☀️' : '🌙';
      }
    });
  }

  function toggleTheme() {
    const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    const next = current === 'dark' ? 'light' : 'dark';
    try {
      localStorage.setItem(STORAGE_KEY, next);
    } catch (_) {
      // Ignore storage access errors
    }
    applyTheme(next);
  }

  function initMobileNav() {
    const menuBtn = document.querySelector('[data-menu-toggle]');
    const navList = document.querySelector('[data-nav-links]');
    if (!menuBtn || !navList) {
      return;
    }
    menuBtn.addEventListener('click', () => {
      const expanded = menuBtn.getAttribute('aria-expanded') === 'true';
      menuBtn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      navList.classList.toggle('is-open', !expanded);
    });
  }

  applyTheme(getPreferredTheme());

  document.addEventListener('DOMContentLoaded', () => {
    applyTheme(getPreferredTheme());
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      btn.addEventListener('click', toggleTheme);
    });
    initMobileNav();
  });
})();
