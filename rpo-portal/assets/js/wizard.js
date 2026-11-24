/**
 * RPO Portal — Submission Wizard
 * Drives the multi-step "New Submission" form: step navigation,
 * dynamic author rows, a live review summary, and a browser-side
 * autosave so an accidental refresh doesn't lose typed progress.
 */
document.addEventListener('DOMContentLoaded', () => {
  const wizard = document.getElementById('submission-wizard');
  if (!wizard) return;

  const steps = Array.from(wizard.querySelectorAll('.wizard-step'));
  const progressSteps = Array.from(document.querySelectorAll('.wizard-progress__step'));
  const nextBtns = wizard.querySelectorAll('[data-wizard-next]');
  const prevBtns = wizard.querySelectorAll('[data-wizard-prev]');
  const DRAFT_KEY = 'rpo_submission_draft_v1';
  let current = 0;

  function showStep(index) {
    steps.forEach((s, i) => s.classList.toggle('is-active', i === index));
    progressSteps.forEach((s, i) => {
      s.classList.toggle('is-active', i === index);
      s.classList.toggle('is-complete', i < index);
    });
    if (index === steps.length - 1) buildReviewSummary();
    wizard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    current = index;
  }

  function validateStep(index) {
    const fields = steps[index].querySelectorAll('input[required], select[required], textarea[required]');
    let valid = true;
    fields.forEach(f => {
      if (!f.checkValidity()) {
        f.reportValidity();
        valid = false;
      }
    });
    return valid;
  }

  nextBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      if (!validateStep(current)) return;
      if (current < steps.length - 1) showStep(current + 1);
      saveDraft();
    });
  });

  prevBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      if (current > 0) showStep(current - 1);
    });
  });

  /* ── Dynamic author rows ─────────────────────────────────────── */
  const authorList = document.getElementById('wizard-author-list');
  const addAuthorBtn = document.getElementById('wizard-add-author');
  const hiddenAuthors = document.getElementById('authors');

  function makeAuthorRow(value = '', removable = true) {
    const row = document.createElement('div');
    row.className = 'wizard-author-row';
    row.innerHTML = `
      <input type="text" class="wizard-author-input" placeholder="Full name" value="${value.replace(/"/g, '&quot;')}">
      ${removable ? '<button type="button" class="wizard-author-remove" aria-label="Remove author">&times;</button>' : ''}
    `;
    if (removable) {
      row.querySelector('.wizard-author-remove').addEventListener('click', () => {
        row.remove();
        syncAuthorsHiddenField();
      });
    }
    row.querySelector('.wizard-author-input').addEventListener('input', syncAuthorsHiddenField);
    return row;
  }

  function syncAuthorsHiddenField() {
    if (!authorList || !hiddenAuthors) return;
    const names = Array.from(authorList.querySelectorAll('.wizard-author-input'))
      .map(i => i.value.trim())
      .filter(Boolean);
    hiddenAuthors.value = names.join(', ');
  }

  if (addAuthorBtn && authorList) {
    addAuthorBtn.addEventListener('click', () => {
      authorList.appendChild(makeAuthorRow('', true));
      syncAuthorsHiddenField();
    });
  }

  /* ── Review step summary ─────────────────────────────────────── */
  function buildReviewSummary() {
    const map = {
      'review-title': document.getElementById('title'),
      'review-category': document.getElementById('category'),
      'review-abstract': document.getElementById('abstract'),
      'review-authors': hiddenAuthors,
      'review-adviser': document.getElementById('adviser_id'),
    };
    Object.entries(map).forEach(([targetId, sourceEl]) => {
      const target = document.getElementById(targetId);
      if (!target || !sourceEl) return;
      if (sourceEl.tagName === 'SELECT') {
        const opt = sourceEl.options[sourceEl.selectedIndex];
        target.textContent = opt && opt.value ? opt.textContent : '— Not set —';
      } else {
        target.textContent = sourceEl.value.trim() || '— Not set —';
      }
    });
    const fileInput = document.getElementById('research_file');
    const fileTarget = document.getElementById('review-file');
    if (fileTarget) {
      fileTarget.textContent = (fileInput && fileInput.files && fileInput.files[0])
        ? fileInput.files[0].name
        : '— No file selected —';
    }
  }

  /* ── Draft autosave (text fields only — never the file) ───────── */
  function saveDraft() {
    try {
      const data = {
        title: document.getElementById('title')?.value || '',
        category: document.getElementById('category')?.value || '',
        abstract: document.getElementById('abstract')?.value || '',
        authors: Array.from(authorList ? authorList.querySelectorAll('.wizard-author-input') : []).map(i => i.value),
        adviser_id: document.getElementById('adviser_id')?.value || '',
        savedAt: new Date().toISOString(),
      };
      localStorage.setItem(DRAFT_KEY, JSON.stringify(data));
      const note = document.getElementById('wizard-draft-saved-at');
      if (note) note.textContent = 'Draft saved ' + new Date().toLocaleTimeString();
    } catch (e) { /* localStorage unavailable — autosave is best-effort */ }
  }

  function restoreDraft() {
    let data;
    try { data = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null'); } catch (e) { return; }
    if (!data) return;

    const banner = document.getElementById('wizard-draft-banner');
    if (banner) banner.style.display = 'flex';

    document.getElementById('wizard-restore-draft')?.addEventListener('click', () => {
      if (document.getElementById('title')) document.getElementById('title').value = data.title || '';
      if (document.getElementById('category')) document.getElementById('category').value = data.category || '';
      if (document.getElementById('abstract')) document.getElementById('abstract').value = data.abstract || '';
      if (document.getElementById('adviser_id')) document.getElementById('adviser_id').value = data.adviser_id || '';
      if (authorList && data.authors && data.authors.length) {
        authorList.innerHTML = '';
        data.authors.forEach((name, i) => authorList.appendChild(makeAuthorRow(name, i > 0)));
        syncAuthorsHiddenField();
      }
      if (banner) banner.style.display = 'none';
    });

    document.getElementById('wizard-discard-draft')?.addEventListener('click', () => {
      localStorage.removeItem(DRAFT_KEY);
      if (banner) banner.style.display = 'none';
    });
  }

  // Autosave periodically and on input, discard on successful submit.
  wizard.addEventListener('input', () => { saveDraft(); });
  wizard.addEventListener('submit', (e) => {
    // The form carries novalidate so we control validation per-step; the final
    // step (checklist + file) still needs to be checked before a real submit.
    if (!validateStep(steps.length - 1)) {
      e.preventDefault();
      return;
    }
    localStorage.removeItem(DRAFT_KEY);
  });

  if (authorList && authorList.children.length === 0) {
    authorList.appendChild(makeAuthorRow('', false));
  }
  syncAuthorsHiddenField();
  restoreDraft();
  showStep(0);
});
