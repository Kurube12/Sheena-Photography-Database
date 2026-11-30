(function () {
  function resolveApiUrl(path) {
    var clean = String(path || '').replace(/^\/+/, '');
    var preferredBase = '';
    try {
      preferredBase = (window.localStorage.getItem('apiBaseUrl') || '').trim();
    } catch (e) {
      preferredBase = '';
    }
    var isLocalHost = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
    var onPhpServer = isLocalHost && window.location.port === '8000';
    var onApacheLocalhost = isLocalHost && (!window.location.port || window.location.port === '80' || window.location.port === '443');
    if (onPhpServer) {
      return clean;
    }
    if (onApacheLocalhost) {
      return clean;
    }
    if (preferredBase) {
      return preferredBase.replace(/\/+$/, '') + '/' + clean;
    }
    if (isLocalHost) {
      return 'http://127.0.0.1:8000/' + clean;
    }
    return clean;
  }

  var API_CREDENTIALS = window.location.port === '8000' ? 'same-origin' : 'include';
  var listEl = document.getElementById('history-bookings-list');
  if (!listEl) {
    return;
  }

  var bookingIndexById = {};
  var allBookings = [];
  var historyModalEl = null;
  var historyModalContentEl = null;

  function collectSearchSuggestionValues(bookings) {
    var seen = Object.create(null);
    var values = [];

    (bookings || []).forEach(function (booking) {
      [booking && booking.name, booking && booking.email, booking && booking.phone].forEach(function (value) {
        var normalized = String(value || '').trim();
        if (!normalized) {
          return;
        }
        var key = normalized.toLowerCase();
        if (seen[key]) {
          return;
        }
        seen[key] = true;
        values.push(normalized);
      });
    });

    return values;
  }

  function updateSearchSuggestions(allValues, term) {
    var dataList = document.getElementById('history-search-suggestions');
    if (!dataList) {
      return;
    }

    var query = String(term || '').trim().toLowerCase();
    var suggestions = allValues || [];

    if (query) {
      suggestions = suggestions.filter(function (value) {
        return value.toLowerCase().indexOf(query) !== -1;
      });
    }

    suggestions = suggestions.slice(0, 12);
    dataList.innerHTML = suggestions.map(function (value) {
      return '<option value="' + escapeHtml(value) + '"></option>';
    }).join('');
  }

  function escapeHtml(value) {
    return String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/\"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  async function api(url, options) {
    var response = await fetch(resolveApiUrl(url), Object.assign({ credentials: API_CREDENTIALS }, options || {}));
    var raw = await response.text();
    var data;
    try {
      data = JSON.parse(raw);
    } catch (err) {
      throw new Error('Server returned non-JSON response. Use PHP server (not Live Server). API: ' + url);
    }
    if (!response.ok || !data.ok) {
      throw new Error((data && data.error) || 'Request failed');
    }
    return data;
  }

  async function requireOwnerSession() {
    try {
      var data = await api('api/session.php');
      if (!data.authenticated || !data.owner || !data.owner.is_admin) {
        window.location.href = 'log-in.html';
      }
    } catch (err) {
      window.location.href = 'log-in.html';
    }
  }

  async function fetchAllBookings() {
    var data = await api('api/bookings.php');
    return Array.isArray(data.bookings) ? data.bookings : [];
  }

  function normalizeDateForFilter(value) {
    if (!value) {
      return '';
    }

    var text = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
      return text;
    }

    var parsed = new Date(text);
    if (isNaN(parsed.getTime())) {
      var compact = text.replace(/^[A-Za-z]+,\s*/, '');
      parsed = new Date(compact);
    }

    if (isNaN(parsed.getTime())) {
      return '';
    }

    var y = parsed.getFullYear();
    var m = String(parsed.getMonth() + 1).padStart(2, '0');
    var d = String(parsed.getDate()).padStart(2, '0');
    return y + '-' + m + '-' + d;
  }

  function historySummaryCardHtml(booking) {
    var status = booking.status || 'Done';
    var statusClass = status.toLowerCase();
    var bookedAt = booking.createdAt ? new Date(booking.createdAt).toLocaleString() : '-';

    return (
      '<article class="admin-booking-card" data-id="' + escapeHtml(booking.id) + '">' +
        '<div class="admin-card-top">' +
          '<strong>Booking #' + escapeHtml(String(booking.id)) + ' - ' + escapeHtml(booking.name) + '</strong>' +
          '<span class="status-pill ' + escapeHtml(statusClass) + '">' + escapeHtml(status) + '</span>' +
        '</div>' +
        '<div class="admin-history-summary">' +
          '<div class="admin-history-item"><span>Email</span><strong>' + escapeHtml(booking.email) + '</strong></div>' +
          '<div class="admin-history-item"><span>Phone</span><strong>' + escapeHtml(booking.phone) + '</strong></div>' +
          '<div class="admin-history-item"><span>Date</span><strong>' + escapeHtml(booking.date) + '</strong></div>' +
          '<div class="admin-history-item"><span>Type</span><strong>' + escapeHtml(booking.type) + '</strong></div>' +
          '<div class="admin-history-item"><span>Booked At</span><strong>' + escapeHtml(bookedAt) + '</strong></div>' +
        '</div>' +
        '<div class="admin-actions">' +
          '<button class="btn" type="button" data-action="view">View</button>' +
        '</div>' +
      '</article>'
    );
  }

  function historyFullViewHtml(booking) {
    var status = booking.status || 'Done';
    var statusClass = status.toLowerCase();
    var bookedAt = booking.createdAt ? new Date(booking.createdAt).toLocaleString() : '-';

    return (
      '<article class="admin-booking-card">' +
        '<div class="admin-card-top">' +
          '<strong>Booking #' + escapeHtml(String(booking.id)) + '</strong>' +
          '<span class="status-pill ' + escapeHtml(statusClass) + '">' + escapeHtml(status) + '</span>' +
        '</div>' +
        '<div class="admin-fields">' +
          '<label>Name<input type="text" value="' + escapeHtml(booking.name) + '" readonly></label>' +
          '<label>Email<input type="email" value="' + escapeHtml(booking.email) + '" readonly></label>' +
          '<label>Phone<input type="text" value="' + escapeHtml(booking.phone) + '" readonly></label>' +
          '<label>Type<input type="text" value="' + escapeHtml(booking.type) + '" readonly></label>' +
          '<label>Package<input type="text" value="' + escapeHtml(booking.package || 'Standard') + '" readonly></label>' +
          '<label>Promo<input type="text" value="' + escapeHtml(booking.promo || 'None') + '" readonly></label>' +
          '<label>Date<input type="text" value="' + escapeHtml(booking.date) + '" readonly></label>' +
          '<label>Time<input type="text" value="' + escapeHtml(booking.time) + '" readonly></label>' +
          '<label>Booked At<input type="text" value="' + escapeHtml(bookedAt) + '" readonly></label>' +
          '<label>Notes<textarea rows="3" readonly>' + escapeHtml(booking.notes) + '</textarea></label>' +
        '</div>' +
      '</article>'
    );
  }

  function ensureHistoryModal() {
    if (historyModalEl) {
      return;
    }

    var wrapper = document.createElement('div');
    wrapper.id = 'history-view-modal';
    wrapper.className = 'history-modal hidden';
    wrapper.innerHTML =
      '<div class="history-modal-backdrop" data-close-modal="1"></div>' +
      '<div class="history-modal-panel" role="dialog" aria-modal="true" aria-label="Booking details">' +
        '<div class="history-modal-header">' +
          '<h3>Booking Details</h3>' +
          '<button type="button" class="btn" data-close-modal="1">Close</button>' +
        '</div>' +
        '<div class="history-modal-content"></div>' +
      '</div>';

    document.body.appendChild(wrapper);
    historyModalEl = wrapper;
    historyModalContentEl = wrapper.querySelector('.history-modal-content');

    wrapper.addEventListener('click', function (event) {
      if (event.target && event.target.getAttribute('data-close-modal') === '1') {
        closeHistoryModal();
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && historyModalEl && !historyModalEl.classList.contains('hidden')) {
        closeHistoryModal();
      }
    });
  }

  function openHistoryModal(booking) {
    ensureHistoryModal();
    if (!historyModalEl || !historyModalContentEl || !booking) {
      return;
    }

    historyModalContentEl.innerHTML = historyFullViewHtml(booking);
    historyModalEl.classList.remove('hidden');
  }

  function closeHistoryModal() {
    if (!historyModalEl) {
      return;
    }
    historyModalEl.classList.add('hidden');
  }

  function renderHistoryList() {
    var searchInput = document.getElementById('history-search-input');
    var statusFilter = document.getElementById('history-status-filter');
    var dateFilter = document.getElementById('history-date-filter');

    var searchTerm = ((searchInput && searchInput.value) || '').toLowerCase();
    var selectedStatus = ((statusFilter && statusFilter.value) || '').trim();
    var filterDate = normalizeDateForFilter((dateFilter && dateFilter.value) || '');

    var filtered = allBookings.filter(function (booking) {
      var name = String(booking.name || '').toLowerCase();
      var email = String(booking.email || '').toLowerCase();
      var phone = String(booking.phone || '');
      var bookingDate = normalizeDateForFilter(booking.date);

      var matchesSearch = !searchTerm ||
        name.indexOf(searchTerm) !== -1 ||
        email.indexOf(searchTerm) !== -1 ||
        phone.indexOf(searchTerm) !== -1;

      var matchesStatus = !selectedStatus || String(booking.status || '') === selectedStatus;
      var matchesDate = !filterDate || bookingDate === filterDate;
      return matchesSearch && matchesStatus && matchesDate;
    });

    if (!filtered.length) {
      listEl.innerHTML = '<div class="admin-empty">No bookings found.</div>';
      return;
    }

    listEl.innerHTML = filtered.map(historySummaryCardHtml).join('');
  }

  async function boot() {
    await requireOwnerSession();

    allBookings = await fetchAllBookings();
    bookingIndexById = {};
    allBookings.forEach(function (booking) {
      bookingIndexById[String(booking.id)] = booking;
    });
    renderHistoryList();

    var applyBtn = document.getElementById('history-apply-filters');
    var resetBtn = document.getElementById('history-reset-filters');
    var searchInput = document.getElementById('history-search-input');
    var statusFilter = document.getElementById('history-status-filter');
    var dateFilter = document.getElementById('history-date-filter');
    var suggestionValues = collectSearchSuggestionValues(allBookings);

    updateSearchSuggestions(suggestionValues, '');

    if (applyBtn) {
      applyBtn.addEventListener('click', function () {
        renderHistoryList();
      });
    }

    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        if (searchInput) {
          searchInput.value = '';
        }
        if (statusFilter) {
          statusFilter.value = '';
        }
        if (dateFilter) {
          dateFilter.value = '';
        }
        renderHistoryList();
      });
    }

    if (searchInput) {
      searchInput.addEventListener('input', function () {
        updateSearchSuggestions(suggestionValues, searchInput.value);
        renderHistoryList();
      });

      searchInput.addEventListener('focus', function () {
        updateSearchSuggestions(suggestionValues, searchInput.value);
      });
    }

    listEl.addEventListener('click', function (event) {
      var button = event.target.closest('button[data-action="view"]');
      if (!button) {
        return;
      }

      var card = button.closest('.admin-booking-card');
      if (!card) {
        return;
      }

      var id = String(card.getAttribute('data-id') || '');
      if (!id) {
        return;
      }

      openHistoryModal(bookingIndexById[id]);
    });
  }

  boot().catch(function (err) {
    listEl.innerHTML = '<div class="admin-empty">Error loading history: ' + escapeHtml(err.message) + '</div>';
  });
}());