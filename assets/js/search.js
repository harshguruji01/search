/**
 * Guru Search - Shared API Client & Web Result Renderer
 */
(function (global) {
  'use strict';

  const DEFAULT_ICON = '/assets/images/default-thumbnail.svg';

  function isSafeUrl(rawUrl) {
    if (typeof rawUrl !== 'string' || !rawUrl.trim()) {
      return false;
    }
    try {
      const parsed = new URL(rawUrl, window.location.origin);
      return parsed.protocol === 'http:' || parsed.protocol === 'https:';
    } catch (_) {
      return false;
    }
  }

  async function fetchResults(payload, signal) {
    const response = await fetch('/api/search.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
      body: JSON.stringify(payload),
      signal,
    });

    let data = null;
    try {
      data = await response.json();
    } catch (_) {
      return {
        success: false,
        httpStatus: response.status,
        error: {
          code: 'INVALID_RESPONSE',
          message: 'Received an unexpected response from the search server.',
        },
      };
    }

    if (!response.ok || !data || data.success !== true) {
      return {
        success: false,
        httpStatus: response.status,
        error: (data && data.error) || {
          code: 'SEARCH_UNAVAILABLE',
          message: 'Search service is temporarily unavailable.',
        },
      };
    }

    return data;
  }

  function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  function appendHighlightedText(parent, text, query) {
    if (typeof text !== 'string' || !text) {
      return;
    }
    const terms = (query || '')
      .trim()
      .split(/\s+/)
      .filter((t) => t.length >= 2)
      .slice(0, 6);

    if (terms.length === 0) {
      parent.textContent = text;
      return;
    }

    const pattern = new RegExp('(' + terms.map(escapeRegex).join('|') + ')', 'gi');
    const parts = text.split(pattern);
    const lowerTerms = new Set(terms.map((t) => t.toLowerCase()));

    parts.forEach((part) => {
      if (!part) return;
      if (lowerTerms.has(part.toLowerCase())) {
        const mark = document.createElement('mark');
        mark.className = 'search-highlight';
        mark.textContent = part;
        parent.appendChild(mark);
      } else {
        parent.appendChild(document.createTextNode(part));
      }
    });
  }

  function renderWebResults(container, results, query) {
    container.textContent = '';
    const fragment = document.createDocumentFragment();

    results.forEach((item) => {
      if (!isSafeUrl(item.link)) {
        return;
      }

      const article = document.createElement('article');
      article.className = 'result-item';

      // Source row (favicon + domain + display URL)
      const sourceRow = document.createElement('div');
      sourceRow.className = 'result-source-row';

      const img = document.createElement('img');
      img.className = 'result-favicon';
      img.alt = '';
      img.width = 18;
      img.height = 18;
      img.loading = 'lazy';
      img.src = isSafeUrl(item.favicon) ? item.favicon : DEFAULT_ICON;
      img.addEventListener('error', () => {
        if (img.src !== window.location.origin + DEFAULT_ICON) {
          img.src = DEFAULT_ICON;
        }
      });

      const sourceText = document.createElement('div');
      sourceText.className = 'result-source-text';

      const domainEl = document.createElement('span');
      domainEl.className = 'result-domain';
      domainEl.textContent = item.domain || item.displayLink || 'Website';

      const urlLink = document.createElement('a');
      urlLink.className = 'result-url';
      urlLink.href = item.link;
      urlLink.target = '_blank';
      urlLink.rel = 'noopener noreferrer';
      urlLink.textContent = item.displayLink || item.link;

      sourceText.appendChild(domainEl);
      sourceText.appendChild(urlLink);
      sourceRow.appendChild(img);
      sourceRow.appendChild(sourceText);
      article.appendChild(sourceRow);

      // Title link
      const titleEl = document.createElement('h2');
      titleEl.className = 'result-title';
      const titleLink = document.createElement('a');
      titleLink.href = item.link;
      titleLink.target = '_blank';
      titleLink.rel = 'noopener noreferrer';
      appendHighlightedText(titleLink, item.title || item.link, query);
      titleEl.appendChild(titleLink);
      article.appendChild(titleEl);

      // Snippet (only if provided)
      if (item.snippet) {
        const snippetEl = document.createElement('p');
        snippetEl.className = 'result-snippet';
        appendHighlightedText(snippetEl, item.snippet, query);
        article.appendChild(snippetEl);
      }

      // Optional metadata (date / source)
      if (item.date || item.source) {
        const metaEl = document.createElement('div');
        metaEl.className = 'result-meta';
        if (item.date) {
          const dateSpan = document.createElement('span');
          dateSpan.textContent = item.date;
          metaEl.appendChild(dateSpan);
        }
        if (item.source && item.source !== item.domain) {
          const srcSpan = document.createElement('span');
          srcSpan.textContent = item.source;
          metaEl.appendChild(srcSpan);
        }
        article.appendChild(metaEl);
      }

      fragment.appendChild(article);
    });

    container.appendChild(fragment);
  }

  function renderPagination(container, pagination, onPageChange) {
    container.textContent = '';
    if (!pagination || (!pagination.hasPrevPage && !pagination.hasNextPage)) {
      container.hidden = true;
      return;
    }

    container.hidden = false;

    const prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'btn btn-sm';
    prevBtn.textContent = '← Previous';
    prevBtn.disabled = !pagination.hasPrevPage;
    if (pagination.hasPrevPage && pagination.prevStart) {
      prevBtn.addEventListener('click', () => onPageChange(pagination.prevStart));
    }

    const info = document.createElement('span');
    info.className = 'pagination-info';
    const pageNum = Math.floor(((pagination.start || 1) - 1) / (pagination.num || 10)) + 1;
    info.textContent = 'Page ' + pageNum;

    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'btn btn-sm';
    nextBtn.textContent = 'Next →';
    nextBtn.disabled = !pagination.hasNextPage;
    if (pagination.hasNextPage && pagination.nextStart) {
      nextBtn.addEventListener('click', () => onPageChange(pagination.nextStart));
    }

    container.appendChild(prevBtn);
    container.appendChild(info);
    container.appendChild(nextBtn);
  }

  global.GuruSearchAPI = {
    isSafeUrl,
    fetchResults,
    renderWebResults,
    renderPagination,
    DEFAULT_ICON,
  };
})(window);
