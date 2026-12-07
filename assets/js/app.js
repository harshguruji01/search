/**
 * Guru Search - Main Application Controller (Homepage, Contact Form, 404 Search)
 */
(function () {
  'use strict';

  const LUCKY_EXAMPLES = [
    'Open source developer tools',
    'MDN Web Docs JavaScript',
    'PHP 8.1 release notes',
    'Web accessibility guidelines WCAG',
  ];

  function initHomeSearch() {
    const stage = document.getElementById('searchStage');
    const form = document.getElementById('webSearchForm');
    if (!stage || !form) return;

    const input = document.getElementById('searchInput');
    const clearBtn = document.getElementById('clearBtn');
    const voiceBtn = document.getElementById('voiceBtn');
    const luckyBtn = document.getElementById('luckyBtn');
    const validationMsg = document.getElementById('validationMsg');

    const toolbar = document.getElementById('searchToolbar');
    const switchToImagesLink = document.getElementById('switchToImagesLink');
    const safeFilter = document.getElementById('safeFilter');
    const dateFilter = document.getElementById('dateFilter');
    const regionFilter = document.getElementById('regionFilter');

    const resultsSection = document.getElementById('resultsSection');
    const loadingEl = document.getElementById('searchLoading');
    const skeletonEl = document.getElementById('searchSkeleton');
    const metaBar = document.getElementById('resultsMetaBar');
    const resultsList = document.getElementById('resultsList');
    const stateBox = document.getElementById('resultsStateBox');
    const paginationEl = document.getElementById('resultsPagination');

    const recentSection = document.getElementById('recentSection');
    const recentChips = document.getElementById('recentChips');
    const clearHistoryBtn = document.getElementById('clearHistoryBtn');

    let currentAbort = null;

    function setStageMode(isResults) {
      stage.classList.toggle('search-stage--home', !isResults);
      stage.classList.toggle('search-stage--results', isResults);
      if (toolbar) toolbar.hidden = !isResults;
      if (resultsSection) resultsSection.hidden = !isResults;
    }

    function updateClearVisibility() {
      if (clearBtn) {
        clearBtn.hidden = input.value.trim().length === 0;
      }
    }

    function updateImagesLink(q) {
      if (!switchToImagesLink) return;
      const clean = (q || '').trim();
      switchToImagesLink.href = clean ? '/images.html?q=' + encodeURIComponent(clean) : '/images.html';
    }

    function showValidation(msg) {
      if (!validationMsg) return;
      validationMsg.textContent = msg;
      validationMsg.hidden = !msg;
    }

    function refreshHistory() {
      if (window.GuruHistory && recentChips && recentSection) {
        window.GuruHistory.renderHistoryChips(recentChips, recentSection, (term) => {
          input.value = term;
          updateClearVisibility();
          executeSearch(term, 1, true, false);
        });
      }
    }

    function renderState(title, message, isError, retryFn) {
      stateBox.textContent = '';
      stateBox.className = 'state-box' + (isError ? ' state-box--error' : '');
      stateBox.hidden = false;

      const h2 = document.createElement('h2');
      h2.textContent = title;
      const p = document.createElement('p');
      p.textContent = message;
      stateBox.appendChild(h2);
      stateBox.appendChild(p);

      if (retryFn) {
        const retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'btn btn-primary btn-sm';
        retryBtn.textContent = 'Retry search';
        retryBtn.addEventListener('click', retryFn);
        stateBox.appendChild(retryBtn);
      }
    }

    async function executeSearch(rawQuery, start, pushUrl, openFirstResult) {
      const q = (rawQuery || '').trim().replace(/\s+/g, ' ');
      updateImagesLink(q);

      if (!q) {
        showValidation('Please enter a search query.');
        input.focus();
        return;
      }

      if (q.length > 256) {
        showValidation('Search query must be 256 characters or fewer.');
        return;
      }

      showValidation('');
      if (currentAbort) {
        currentAbort.abort();
      }
      currentAbort = new AbortController();

      if (window.GuruHistory) {
        window.GuruHistory.addHistory(q);
        refreshHistory();
      }

      setStageMode(true);
      document.title = q + ' - Guru Search';

      if (pushUrl) {
        const params = new URLSearchParams();
        params.set('q', q);
        if (start > 1) params.set('start', String(start));
        if (safeFilter && safeFilter.value !== 'active') params.set('safe', safeFilter.value);
        if (dateFilter && dateFilter.value) params.set('dateRestrict', dateFilter.value);
        if (regionFilter && regionFilter.value !== 'us') params.set('gl', regionFilter.value);
        window.history.pushState({ q, start }, '', '/index.html?' + params.toString());
      }

      loadingEl.hidden = false;
      skeletonEl.hidden = false;
      resultsList.textContent = '';
      stateBox.hidden = true;
      metaBar.hidden = true;
      paginationEl.hidden = true;

      try {
        const payload = {
          q,
          start,
          num: 10,
          type: 'web',
          safe: safeFilter ? safeFilter.value : 'active',
          gl: regionFilter ? regionFilter.value : 'us',
        };
        if (dateFilter && dateFilter.value) {
          payload.dateRestrict = dateFilter.value;
        }

        const res = await window.GuruSearchAPI.fetchResults(payload, currentAbort.signal);
        loadingEl.hidden = true;
        skeletonEl.hidden = true;

        if (!res.success) {
          renderState(
            'Search unavailable',
            (res.error && res.error.message) || 'Unable to complete search.',
            true,
            () => executeSearch(q, start, false, false)
          );
          return;
        }

        const results = Array.isArray(res.results) ? res.results : [];
        if (results.length === 0) {
          renderState(
            'No results found',
            'Your search for "' + q + '" did not match any results. Try broader keywords or check spelling.',
            false
          );
          return;
        }

        if (openFirstResult && window.GuruSearchAPI.isSafeUrl(results[0].link)) {
          window.open(results[0].link, '_blank', 'noopener,noreferrer');
        }

        metaBar.hidden = false;
        const parts = [];
        if (res.pagination && typeof res.pagination.totalResults === 'number') {
          parts.push('About ' + res.pagination.totalResults.toLocaleString() + ' results');
        } else {
          parts.push('Showing ' + results.length + ' results');
        }
        if (res.searchTime !== null && res.searchTime !== undefined) {
          parts.push('(' + Number(res.searchTime).toFixed(2) + ' seconds)');
        }
        metaBar.textContent = parts.join(' ');

        window.GuruSearchAPI.renderWebResults(resultsList, results, q);
        window.GuruSearchAPI.renderPagination(paginationEl, res.pagination, (nextStart) => {
          executeSearch(q, nextStart, true, false);
          window.scrollTo({ top: 0, behavior: 'smooth' });
        });
      } catch (err) {
        if (err && err.name === 'AbortError') return;
        loadingEl.hidden = true;
        skeletonEl.hidden = true;
        renderState(
          'Network error',
          'Unable to reach Guru Search. Please check your connection and try again.',
          true,
          () => executeSearch(q, start, false, false)
        );
      }
    }

    // Voice search: only reveal if browser SpeechRecognition is genuinely supported
    const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (voiceBtn && SpeechRec) {
      voiceBtn.hidden = false;
      let recognition = null;
      let listening = false;

      voiceBtn.addEventListener('click', () => {
        if (listening && recognition) {
          recognition.stop();
          return;
        }
        recognition = new SpeechRec();
        recognition.lang = 'en-US';
        recognition.interimResults = false;
        recognition.maxAlternatives = 1;

        listening = true;
        voiceBtn.classList.add('is-listening');
        voiceBtn.setAttribute('aria-label', 'Stop voice search');

        recognition.onresult = (event) => {
          const transcript = event.results && event.results[0] && event.results[0][0]
            ? event.results[0][0].transcript
            : '';
          if (transcript.trim()) {
            input.value = transcript.trim();
            updateClearVisibility();
            executeSearch(input.value, 1, true, false);
          }
        };

        recognition.onerror = () => {
          showValidation('Voice input could not be captured. Please type your query.');
        };

        recognition.onend = () => {
          listening = false;
          voiceBtn.classList.remove('is-listening');
          voiceBtn.setAttribute('aria-label', 'Voice search');
        };

        recognition.start();
      });
    }

    // Input & Clear
    input.addEventListener('input', () => {
      updateClearVisibility();
      updateImagesLink(input.value);
      if (input.value.trim()) {
        showValidation('');
      }
    });

    if (clearBtn) {
      clearBtn.addEventListener('click', () => {
        input.value = '';
        updateClearVisibility();
        updateImagesLink('');
        input.focus();
      });
    }

    // Form submit
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      executeSearch(input.value, 1, true, false);
    });

    // Feeling Lucky button (opens first real result for current query or random example)
    if (luckyBtn) {
      luckyBtn.addEventListener('click', () => {
        let q = input.value.trim();
        if (!q) {
          q = LUCKY_EXAMPLES[Math.floor(Math.random() * LUCKY_EXAMPLES.length)];
          input.value = q;
          updateClearVisibility();
        }
        executeSearch(q, 1, true, true);
      });
    }

    // Example query chips
    document.querySelectorAll('[data-example-query]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const q = btn.getAttribute('data-example-query') || '';
        input.value = q;
        updateClearVisibility();
        executeSearch(q, 1, true, false);
      });
    });

    // Clear history
    if (clearHistoryBtn && window.GuruHistory) {
      clearHistoryBtn.addEventListener('click', () => {
        window.GuruHistory.clearHistory();
        refreshHistory();
      });
    }

    // Filter changes
    [safeFilter, dateFilter, regionFilter].forEach((sel) => {
      if (sel) {
        sel.addEventListener('change', () => {
          if (input.value.trim()) {
            executeSearch(input.value, 1, true, false);
          }
        });
      }
    });

    // Browser Back/Forward support
    window.addEventListener('popstate', () => {
      const params = new URLSearchParams(window.location.search);
      const q = params.get('q') || '';
      const start = parseInt(params.get('start') || '1', 10) || 1;
      input.value = q;
      updateClearVisibility();
      updateImagesLink(q);
      if (q.trim()) {
        executeSearch(q, start, false, false);
      } else {
        setStageMode(false);
        document.title = 'Guru Search — Fast, Clean Web Search';
      }
    });

    // Initialize from URL query string
    refreshHistory();
    const initialParams = new URLSearchParams(window.location.search);
    const initialQ = initialParams.get('q') || '';
    const initialStart = parseInt(initialParams.get('start') || '1', 10) || 1;
    if (safeFilter && initialParams.get('safe')) safeFilter.value = initialParams.get('safe');
    if (dateFilter && initialParams.get('dateRestrict')) dateFilter.value = initialParams.get('dateRestrict');
    if (regionFilter && initialParams.get('gl')) regionFilter.value = initialParams.get('gl');

    input.value = initialQ;
    updateClearVisibility();
    updateImagesLink(initialQ);

    if (initialQ.trim()) {
      executeSearch(initialQ, initialStart, false, false);
    } else {
      setStageMode(false);
    }
  }

  function initContactForm() {
    const form = document.getElementById('contactForm');
    if (!form) return;

    const statusBox = document.getElementById('contactStatus');
    const submitBtn = document.getElementById('contactSubmitBtn');

    function showStatus(msg, isSuccess) {
      statusBox.textContent = msg;
      statusBox.className = 'form-status ' + (isSuccess ? 'form-status--success' : 'form-status--error');
      statusBox.hidden = false;
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      statusBox.hidden = true;

      const name = form.elements.name.value.trim();
      const email = form.elements.email.value.trim();
      const subject = form.elements.subject.value.trim();
      const message = form.elements.message.value.trim();
      const website = form.elements.website ? form.elements.website.value : '';

      if (!name || !email || !subject || message.length < 10) {
        showStatus('Please complete all required fields (message must be at least 10 characters).', false);
        return;
      }

      submitBtn.disabled = true;
      submitBtn.textContent = 'Sending...';

      try {
        const res = await fetch('/api/contact.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ name, email, subject, message, website }),
        });
        const data = await res.json();
        if (res.ok && data && data.success) {
          showStatus(data.message || 'Your message has been sent.', true);
          form.reset();
        } else {
          showStatus((data && data.error && data.error.message) || 'Could not send message.', false);
        }
      } catch (_) {
        showStatus('Unable to reach the contact service. Please try again later.', false);
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Send Message';
      }
    });
  }

  function init404Search() {
    const form = document.getElementById('notFoundSearchForm');
    if (!form) return;
    const input = document.getElementById('notFoundSearchInput');
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const q = (input.value || '').trim();
      if (q) {
        window.location.href = '/index.html?q=' + encodeURIComponent(q);
      } else {
        input.focus();
      }
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initHomeSearch();
    initContactForm();
    init404Search();
  });
})();
