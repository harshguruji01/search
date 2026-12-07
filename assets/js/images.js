/**
 * Guru Search - Image Search Controller (images.html)
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('imageSearchForm');
    if (!form) return;

    const input = document.getElementById('imageSearchInput');
    const clearBtn = document.getElementById('imageClearBtn');
    const validationMsg = document.getElementById('imageValidationMsg');
    const webModeLink = document.getElementById('switchToWebLink');
    const safeSelect = document.getElementById('imageSafeFilter');
    const glSelect = document.getElementById('imageRegionFilter');

    const loadingEl = document.getElementById('imageLoading');
    const skeletonEl = document.getElementById('imageSkeleton');
    const metaBar = document.getElementById('imageMetaBar');
    const gridEl = document.getElementById('imageGrid');
    const stateBox = document.getElementById('imageStateBox');
    const paginationEl = document.getElementById('imagePagination');

    const modalEl = document.getElementById('imageModal');
    const modalTitle = document.getElementById('imageModalTitle');
    const modalImg = document.getElementById('imageModalImg');
    const modalSourceText = document.getElementById('imageModalSource');
    const modalSourceLink = document.getElementById('imageModalSourceLink');
    const modalOpenLink = document.getElementById('imageModalOpenLink');
    const modalCloseBtn = document.getElementById('imageModalClose');

    let currentAbort = null;
    let lastFocusedEl = null;

    function updateClearVisibility() {
      if (clearBtn) {
        clearBtn.hidden = input.value.trim().length === 0;
      }
    }

    function updateWebLink(q) {
      if (!webModeLink) return;
      const clean = (q || '').trim();
      webModeLink.href = clean ? '/index.html?q=' + encodeURIComponent(clean) : '/index.html';
    }

    function showValidation(msg) {
      if (!validationMsg) return;
      validationMsg.textContent = msg;
      validationMsg.hidden = !msg;
    }

    function openModal(item) {
      if (!modalEl || !window.GuruSearchAPI.isSafeUrl(item.imageUrl)) return;
      lastFocusedEl = document.activeElement;
      modalTitle.textContent = item.title || 'Image preview';
      modalImg.src = item.imageUrl;
      modalImg.alt = item.title || 'Selected image result';
      modalSourceText.textContent = item.source || item.displayLink || '';

      if (window.GuruSearchAPI.isSafeUrl(item.contextLink)) {
        modalSourceLink.href = item.contextLink;
        modalSourceLink.hidden = false;
      } else {
        modalSourceLink.hidden = true;
      }

      modalOpenLink.href = item.imageUrl;
      modalEl.hidden = false;
      document.body.style.overflow = 'hidden';
      modalCloseBtn.focus();
    }

    function closeModal() {
      if (!modalEl || modalEl.hidden) return;
      modalEl.hidden = true;
      modalImg.src = '';
      document.body.style.overflow = '';
      if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
        lastFocusedEl.focus();
      }
    }

    if (modalCloseBtn) {
      modalCloseBtn.addEventListener('click', closeModal);
    }
    if (modalEl) {
      modalEl.addEventListener('click', (e) => {
        if (e.target === modalEl) {
          closeModal();
        }
      });
    }
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeModal();
      }
    });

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
        retryBtn.textContent = 'Try again';
        retryBtn.addEventListener('click', retryFn);
        stateBox.appendChild(retryBtn);
      }
    }

    function renderImageGrid(items) {
      gridEl.textContent = '';
      const fragment = document.createDocumentFragment();

      items.forEach((item) => {
        if (!window.GuruSearchAPI.isSafeUrl(item.thumbnailUrl)) {
          return;
        }
        const card = document.createElement('article');
        card.className = 'image-card';

        const thumbBtn = document.createElement('button');
        thumbBtn.type = 'button';
        thumbBtn.className = 'image-thumb-btn';
        thumbBtn.setAttribute('aria-label', 'Preview image: ' + (item.title || 'Image result'));

        const img = document.createElement('img');
        img.className = 'image-thumb';
        img.src = item.thumbnailUrl;
        img.alt = item.title || 'Image result';
        img.loading = 'lazy';
        img.addEventListener('error', () => {
          img.src = window.GuruSearchAPI.DEFAULT_ICON;
        });

        thumbBtn.appendChild(img);
        thumbBtn.addEventListener('click', () => openModal(item));

        const body = document.createElement('div');
        body.className = 'image-card-body';

        const titleEl = document.createElement('p');
        titleEl.className = 'image-card-title';
        titleEl.textContent = item.title || 'Image result';

        const srcEl = document.createElement('span');
        srcEl.className = 'image-card-source';
        srcEl.textContent = item.source || item.displayLink || '';

        body.appendChild(titleEl);
        body.appendChild(srcEl);

        if (item.width && item.height) {
          const dims = document.createElement('span');
          dims.className = 'image-card-dims';
          dims.textContent = item.width + ' × ' + item.height;
          body.appendChild(dims);
        }

        card.appendChild(thumbBtn);
        card.appendChild(body);
        fragment.appendChild(card);
      });

      gridEl.appendChild(fragment);
    }

    async function runImageSearch(q, start, pushUrl) {
      const clean = (q || '').trim().replace(/\s+/g, ' ');
      updateWebLink(clean);
      if (!clean) {
        showValidation('Please enter a search query to find images.');
        return;
      }

      showValidation('');
      if (currentAbort) {
        currentAbort.abort();
      }
      currentAbort = new AbortController();

      if (pushUrl) {
        const params = new URLSearchParams();
        params.set('q', clean);
        if (start > 1) params.set('start', String(start));
        if (safeSelect && safeSelect.value !== 'active') params.set('safe', safeSelect.value);
        if (glSelect && glSelect.value !== 'us') params.set('gl', glSelect.value);
        window.history.pushState({ q: clean, start }, '', '/images.html?' + params.toString());
      }

      document.title = clean + ' - Images - Guru Search';
      loadingEl.hidden = false;
      skeletonEl.hidden = false;
      gridEl.textContent = '';
      stateBox.hidden = true;
      metaBar.hidden = true;
      paginationEl.hidden = true;

      try {
        const res = await window.GuruSearchAPI.fetchResults({
          q: clean,
          start: start,
          num: 10,
          type: 'image',
          safe: safeSelect ? safeSelect.value : 'active',
          gl: glSelect ? glSelect.value : 'us',
        }, currentAbort.signal);

        loadingEl.hidden = true;
        skeletonEl.hidden = true;

        if (!res.success) {
          renderState(
            'Image search unavailable',
            (res.error && res.error.message) || 'Could not load image results.',
            true,
            () => runImageSearch(clean, start, false)
          );
          return;
        }

        const results = Array.isArray(res.results) ? res.results : [];
        if (results.length === 0) {
          renderState(
            'No images found',
            'No image results matched "' + clean + '". Try different keywords.',
            false
          );
          return;
        }

        metaBar.hidden = false;
        metaBar.textContent = res.searchTime !== null && res.searchTime !== undefined
          ? 'Showing ' + results.length + ' image results (' + Number(res.searchTime).toFixed(2) + 's)'
          : 'Showing ' + results.length + ' image results';

        renderImageGrid(results);
        window.GuruSearchAPI.renderPagination(paginationEl, res.pagination, (nextStart) => {
          runImageSearch(clean, nextStart, true);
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
          () => runImageSearch(clean, start, false)
        );
      }
    }

    input.addEventListener('input', () => {
      updateClearVisibility();
      updateWebLink(input.value);
      if (input.value.trim()) showValidation('');
    });

    if (clearBtn) {
      clearBtn.addEventListener('click', () => {
        input.value = '';
        updateClearVisibility();
        updateWebLink('');
        input.focus();
      });
    }

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      runImageSearch(input.value, 1, true);
    });

    [safeSelect, glSelect].forEach((sel) => {
      if (sel) {
        sel.addEventListener('change', () => {
          if (input.value.trim()) {
            runImageSearch(input.value, 1, true);
          }
        });
      }
    });

    window.addEventListener('popstate', () => {
      const params = new URLSearchParams(window.location.search);
      const q = params.get('q') || '';
      const start = parseInt(params.get('start') || '1', 10) || 1;
      input.value = q;
      updateClearVisibility();
      updateWebLink(q);
      if (q.trim()) {
        runImageSearch(q, start, false);
      }
    });

    // Initial load from URL
    const initialParams = new URLSearchParams(window.location.search);
    const initialQ = initialParams.get('q') || '';
    const initialStart = parseInt(initialParams.get('start') || '1', 10) || 1;
    if (safeSelect && initialParams.get('safe')) safeSelect.value = initialParams.get('safe');
    if (glSelect && initialParams.get('gl')) glSelect.value = initialParams.get('gl');

    input.value = initialQ;
    updateClearVisibility();
    updateWebLink(initialQ);
    if (initialQ.trim()) {
      runImageSearch(initialQ, initialStart, false);
    }
  });
})();
