/**
 * RPO Portal — Main JavaScript
 * Behaviors: sidebar toggle, live search, client validation,
 *            confirmation dialogs, alerts, FullCalendar init
 */

/* ── Sidebar Toggle (mobile) ────────────────────────────────── */
const menuToggle = document.getElementById('menu-toggle');
const sidebar    = document.getElementById('sidebar');
const overlay    = document.getElementById('sidebar-overlay');

if (menuToggle && sidebar) {
  menuToggle.addEventListener('click', () => {
    sidebar.classList.toggle('open');
    overlay && overlay.classList.toggle('active');
  });
  overlay && overlay.addEventListener('click', () => {
    sidebar.classList.remove('open');
    overlay.classList.remove('active');
  });
}

/* ── Auto-dismiss & Closeable Alerts ────────────────────────── */
document.querySelectorAll('.alert').forEach(el => {
  // Add close button if not present
  if (!el.querySelector('.alert-close-btn')) {
    const closeBtn = document.createElement('button');
    closeBtn.className = 'alert-close-btn';
    closeBtn.type = 'button';
    closeBtn.innerHTML = '&times;';
    closeBtn.setAttribute('aria-label', 'Dismiss message');
    closeBtn.addEventListener('click', () => {
      el.style.opacity = '0';
      el.style.transform = 'translateY(-4px)';
      el.style.transition = 'all 0.2s ease';
      setTimeout(() => el.remove(), 200);
    });
    el.appendChild(closeBtn);
  }

  // Auto dismiss timer
  const ms = parseInt(el.dataset.dismiss, 10) || 5000;
  if (el.dataset.dismiss !== 'false') {
    setTimeout(() => {
      if (el && el.parentNode) {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-4px)';
        el.style.transition = 'all 0.2s ease';
        setTimeout(() => el.remove(), 200);
      }
    }, ms);
  }
});

/* ── Live Search & Filter with Result Counter ───────────────── */
function updateSearchAndFilters() {
  const searchInput = document.getElementById('live-search');
  const searchClear = document.getElementById('live-search-clear');
  const filterSelects = document.querySelectorAll('[data-filter]');
  const clearFiltersBtn = document.getElementById('filter-clear-btn');
  const statsCountEl = document.getElementById('filter-stats-count');

  const q = searchInput ? searchInput.value.trim().toLowerCase() : '';
  if (searchClear) {
    searchClear.classList.toggle('is-visible', q.length > 0);
  }

  const activeFilters = {};
  let hasActiveFilter = q.length > 0;
  filterSelects.forEach(s => {
    if (s.value) {
      activeFilters[s.dataset.filter] = s.value.toLowerCase();
      hasActiveFilter = true;
    }
  });

  if (clearFiltersBtn) {
    clearFiltersBtn.classList.toggle('is-visible', hasActiveFilter);
  }

  const rows = document.querySelectorAll('table tbody tr[data-search], table tbody tr[data-filters]');
  let visible = 0;
  let total = rows.length;

  rows.forEach(row => {
    const searchText = (row.dataset.search || '').toLowerCase();
    const matchesSearch = !q || searchText.includes(q);

    const attrs = JSON.parse(row.dataset.filters || '{}');
    const matchesFilters = Object.entries(activeFilters).every(([k, v]) =>
      (attrs[k] || '').toLowerCase() === v
    );

    const show = matchesSearch && matchesFilters;
    row.style.display = show ? '' : 'none';
    if (show) visible++;
  });

  const empty = document.getElementById('table-empty');
  if (empty) empty.style.display = (visible === 0 && total > 0) ? '' : 'none';

  if (statsCountEl && total > 0) {
    statsCountEl.textContent = `Showing ${visible} of ${total} entries`;
  }
}

const searchInputEl = document.getElementById('live-search');
if (searchInputEl) {
  searchInputEl.addEventListener('input', updateSearchAndFilters);
}

const searchClearBtn = document.getElementById('live-search-clear');
if (searchClearBtn && searchInputEl) {
  searchClearBtn.addEventListener('click', () => {
    searchInputEl.value = '';
    searchInputEl.focus();
    updateSearchAndFilters();
  });
}

document.querySelectorAll('[data-filter]').forEach(select => {
  select.addEventListener('change', updateSearchAndFilters);
});

const clearAllBtn = document.getElementById('filter-clear-btn');
if (clearAllBtn) {
  clearAllBtn.addEventListener('click', () => {
    if (searchInputEl) searchInputEl.value = '';
    document.querySelectorAll('[data-filter]').forEach(s => { s.value = ''; });
    updateSearchAndFilters();
  });
}

/* ── Interactive File Upload Preview & Drag-Drop ────────────── */
function formatBytes(bytes, decimals = 1) {
  if (!bytes) return '0 Bytes';
  const k = 1024;
  const dm = decimals < 0 ? 0 : decimals;
  const sizes = ['Bytes', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
}

document.querySelectorAll('input[type="file"]').forEach(input => {
  const zone = input.closest('.file-upload-zone') || input.parentElement;
  const previewCard = document.getElementById(input.id + '-preview') || input.parentElement.querySelector('.file-preview-card');

  function updatePreview() {
    if (input.files && input.files.length > 0) {
      const file = input.files[0];
      if (previewCard) {
        const nameEl = previewCard.querySelector('.file-preview-name');
        const sizeEl = previewCard.querySelector('.file-preview-size');
        if (nameEl) nameEl.textContent = file.name;
        if (sizeEl) sizeEl.textContent = formatBytes(file.size);
        previewCard.classList.add('is-active');
      }
    } else {
      if (previewCard) previewCard.classList.remove('is-active');
    }
  }

  input.addEventListener('change', updatePreview);

  if (zone && zone.classList.contains('file-upload-zone')) {
    ['dragenter', 'dragover'].forEach(eventName => {
      zone.addEventListener(eventName, (e) => {
        e.preventDefault();
        zone.classList.add('is-dragover');
      });
    });

    ['dragleave', 'drop'].forEach(eventName => {
      zone.addEventListener(eventName, (e) => {
        e.preventDefault();
        zone.classList.remove('is-dragover');
      });
    });

    zone.addEventListener('drop', (e) => {
      if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
        input.files = e.dataTransfer.files;
        updatePreview();
      }
    });
  }

  if (previewCard) {
    const removeBtn = previewCard.querySelector('.file-preview-remove');
    if (removeBtn) {
      removeBtn.addEventListener('click', (e) => {
        e.preventDefault();
        input.value = '';
        updatePreview();
      });
    }
  }
});

/* ── Copy to Clipboard ──────────────────────────────────────── */
document.querySelectorAll('.copy-btn').forEach(btn => {
  btn.addEventListener('click', function(e) {
    e.preventDefault();
    const text = this.dataset.copy || this.innerText;
    navigator.clipboard.writeText(text).then(() => {
      const originalHTML = this.innerHTML;
      this.classList.add('copied');
      this.innerHTML = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Copied!`;
      setTimeout(() => {
        this.classList.remove('copied');
        this.innerHTML = originalHTML;
      }, 1800);
    });
  });
});

/* ── FullCalendar Init (Booking Calendar page) ──────────────── */
// Runs only when #booking-calendar exists. Responsive: a readable list view
// on phones, a month grid on larger screens. Clicking a booking opens a
// details dialog; clicking a free date (students) pre-fills the request form.
document.addEventListener('DOMContentLoaded', () => {
  const calEl = document.getElementById('booking-calendar');
  if (typeof FullCalendar === 'undefined' || !calEl) return;

  const isStudent = calEl.dataset.role === 'student';
  const mq        = window.matchMedia('(max-width: 700px)');
  const dialog    = document.getElementById('booking-modal');
  const body      = document.getElementById('booking-modal-body');
  const esc       = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const todayStr  = new Date().toISOString().slice(0, 10);

  const row = (label, value) => value
    ? `<div class="rpo-detail"><div class="rpo-detail__label">${esc(label)}</div><div class="rpo-detail__value">${esc(value)}</div></div>`
    : '';

  function showDetails(ev) {
    if (!dialog || !body) return;
    const p = ev.extendedProps;
    const statusLabel = p.status === 'approved' ? 'Approved' : 'Pending approval';
    body.innerHTML =
      `<span class="badge badge-${esc(p.status)}">${statusLabel}</span>` +
      row('Date', p.date) + row('Time', p.time) + row('Room', p.room) +
      (p.visible
        ? row('Booked by', p.student) + row('Purpose', p.purpose) + row('Adviser', p.adviser) +
          row('Group members', p.members) + row('Equipment', p.equipment)
        : '<p class="text-sm text-muted" style="margin-top:12px">This slot is reserved by another student.</p>');
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else alert(`${ev.title}\n${p.date}\n${p.time}`);
  }

  function prefill(dateStr, startStr, endStr) {
    const form = document.getElementById('booking-form');
    const date = document.getElementById('booking_date');
    if (!form || !date) return;
    date.value = dateStr;
    const ts = document.getElementById('time_start');
    const te = document.getElementById('time_end');
    if (startStr && ts) ts.value = startStr;
    if (endStr && te)   te.value = endStr;
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    (startStr ? document.getElementById('purpose') : ts)?.focus({ preventScroll: true });
  }

  const calendar = new FullCalendar.Calendar(calEl, {
    initialView: mq.matches ? 'listWeek' : 'dayGridMonth',
    headerToolbar: mq.matches
      ? { left: 'prev,next', center: 'title', right: 'today' }
      : { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' },
    buttonText: { today: 'Today', month: 'Month', week: 'Week', day: 'Day', list: 'List' },
    height: 'auto',
    nowIndicator: true,
    navLinks: !mq.matches,
    weekends: false,                       // the lab is open Monday–Friday
    slotMinTime: '07:00:00',
    slotMaxTime: '18:00:00',
    slotDuration: '00:30:00',
    expandRows: true,
    businessHours: { daysOfWeek: [1, 2, 3, 4, 5], startTime: '08:00', endTime: '17:00' },
    selectable: isStudent,
    selectConstraint: 'businessHours',
    selectAllow: (info) => info.startStr.slice(0, 10) >= todayStr,
    eventTimeFormat: { hour: 'numeric', minute: '2-digit', meridiem: 'short' },
    noEventsContent: 'No bookings this week.',
    events: '/rpo-portal/bookings/events.php',
    eventSourceFailure: () => {
      calEl.insertAdjacentHTML('beforebegin', '<div class="alert alert-danger" data-dismiss="6000">The calendar could not load bookings. Please refresh the page.</div>');
    },
    eventClick(info) {
      info.jsEvent.preventDefault();
      showDetails(info.event);
    },
    dateClick(info) {
      if (!isStudent || info.dateStr.slice(0, 10) < todayStr) return;
      prefill(info.dateStr.slice(0, 10));
    },
    select(info) {
      // Drag across a time range in week/day view → pre-fill date + times.
      if (!isStudent || !info.startStr.includes('T')) return;
      prefill(info.startStr.slice(0, 10), info.startStr.slice(11, 16), info.endStr.slice(11, 16));
      calendar.unselect();
    },
  });
  calendar.render();

  // Re-pick the layout if the device is rotated / window resized across the breakpoint.
  mq.addEventListener?.('change', () => window.location.reload());

  // Dialog close handling (buttons + click on backdrop).
  dialog?.querySelectorAll('[data-dialog-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
  dialog?.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
});

/* ── Generic dialogs: any <dialog> with data-dialog-close buttons ─────── */
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('dialog.rpo-dialog').forEach((d) => {
    d.querySelectorAll('[data-dialog-close]').forEach((b) => {
      if (!b.dataset.bound) { b.dataset.bound = '1'; b.addEventListener('click', () => d.close()); }
    });
  });
});

// ── Notification Bell Dropdown ────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const wrap = document.getElementById('notif-bell-wrap');
  const bell = document.getElementById('notif-bell');
  const dropdown = document.getElementById('notif-dropdown');
  if (!wrap || !bell || !dropdown) return;

  bell.addEventListener('click', (e) => {
    e.stopPropagation();
    wrap.classList.toggle('is-open');
  });

  document.addEventListener('click', (e) => {
    if (!wrap.contains(e.target)) wrap.classList.remove('is-open');
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') wrap.classList.remove('is-open');
  });
});

// ── Theme Switcher (Dark / Light Mode) ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const toggleBtn = document.getElementById('theme-toggle');
  if (!toggleBtn) return;

  function updateThemeUI(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    toggleBtn.setAttribute('aria-label', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
    toggleBtn.setAttribute('title', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
  }

  // Current theme from html attribute or localStorage
  const currentTheme = document.documentElement.getAttribute('data-theme') || localStorage.getItem('rpo_theme') || 'light';
  updateThemeUI(currentTheme);

  toggleBtn.addEventListener('click', () => {
    const active = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    const nextTheme = active === 'dark' ? 'light' : 'dark';
    localStorage.setItem('rpo_theme', nextTheme);
    updateThemeUI(nextTheme);
  });
});

/* ── Interactive Donut Charts & Graph Enhancements ────────── */
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.donut-chart-container').forEach(container => {
    const segments = container.querySelectorAll('.donut-segment');
    const legendItems = container.querySelectorAll('.donut-legend__item');
    const countEl = container.querySelector('.donut-center__count');
    const labelEl = container.querySelector('.donut-center__label');
    if (!countEl || !labelEl) return;

    const originalCount = countEl.textContent;
    const originalLabel = labelEl.textContent;

    function highlightSlice(index) {
      segments.forEach(seg => {
        const isMatch = seg.dataset.sliceIndex === String(index);
        seg.classList.toggle('is-active', isMatch);
        seg.style.opacity = isMatch ? '1' : '0.4';
        if (isMatch) {
          countEl.textContent = seg.dataset.count || originalCount;
          labelEl.textContent = seg.dataset.label || originalLabel;
        }
      });
      legendItems.forEach(item => {
        item.classList.toggle('is-active', item.dataset.sliceIndex === String(index));
      });
    }

    function resetSlices() {
      segments.forEach(seg => {
        seg.classList.remove('is-active');
        seg.style.opacity = '1';
      });
      legendItems.forEach(item => {
        item.classList.remove('is-active');
      });
      countEl.textContent = originalCount;
      labelEl.textContent = originalLabel;
    }

    segments.forEach(seg => {
      seg.addEventListener('mouseenter', () => highlightSlice(seg.dataset.sliceIndex));
      seg.addEventListener('mouseleave', resetSlices);
    });

    legendItems.forEach(item => {
      item.addEventListener('mouseenter', () => highlightSlice(item.dataset.sliceIndex));
      item.addEventListener('mouseleave', resetSlices);
    });
  });
});


