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

  var listEl = document.getElementById('bookings-list');
  var paymentsListEl = document.getElementById('payments-list');
  if (!listEl && !paymentsListEl) {
    return;
  }

  var bookingIndexById = {};
  var historyModalEl = null;
  var historyModalTitleEl = null;
  var historyModalContentEl = null;
  var allBookings = [];
  var filteredBookings = [];
  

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

  async function fetchBookings(statusFilter, dateFilter) {
    var url = 'api/bookings.php';
    var params = [];
    if (statusFilter) params.push('status=' + encodeURIComponent(statusFilter));
    if (dateFilter) params.push('date=' + encodeURIComponent(dateFilter));
    if (params.length) url += '?' + params.join('&');
    
    var data = await api(url);
    return data.bookings || [];
  }

  async function fetchStats() {
    try {
      var data = await api('api/stats.php');
      return data.stats || {};
    } catch (err) {
      return {};
    }
  }

  async function fetchPayments() {
    var data = await api('api/payments.php?admin=1');
    return Array.isArray(data.payments) ? data.payments : [];
  }

  function displayStats(stats) {
    var elements = {
      'stat-total': stats.totalBookings || 0,
      'stat-pending': stats.pendingBookings || 0,
      'stat-confirmed': stats.confirmedBookings || 0,
      'stat-done': stats.doneBookings || 0,
      'stat-cancelled': stats.cancelledBookings || 0,
      'stat-customers': stats.totalCustomers || 0
    };

    Object.keys(elements).forEach(function (id) {
      var el = document.getElementById(id);
      if (el) {
        el.textContent = elements[id];
      }
    });
  }

  function bookingCardHtml(booking) {
    var status = booking.status || 'Pending';
    var statusClass = status.toLowerCase();
    var payment = booking.payment || null;
    var paymentStatus = payment && payment.status ? payment.status : 'No Payment';
    var paymentStatusClass = paymentStatus.toLowerCase();
    var paymentIsOnline = !!(payment && payment.method && payment.method.isOnline);
    var paymentType = payment && payment.type ? payment.type : '-';
    var paymentMethod = payment && payment.method && payment.method.label ? payment.method.label : '-';
    var paymentAmount = payment ? Number(payment.amount || 0).toLocaleString('en-PH', { style: 'currency', currency: payment.currency || 'PHP' }) : '-';
    var paymentPaidAt = payment && payment.paidAt ? new Date(payment.paidAt).toLocaleString() : '-';
    var paymentCreatedAt = payment && payment.createdAt ? new Date(payment.createdAt).toLocaleString() : '-';
    var paymentConfirmation = '-';
    if (payment) {
      paymentConfirmation = paymentIsOnline
        ? (paymentStatus === 'Paid' ? 'Confirmed' : 'Waiting Admin Confirmation')
        : 'Not Required';
    }
    var actions = [];

    actions.push('<button class="btn btn-primary" type="button" data-action="view-payment">View Payment</button>');

    if (status === 'Pending') {
      actions.push('<button class="btn btn-primary" type="button" data-action="confirm">Confirm</button>');
      actions.push('<button class="btn btn-accent" type="button" data-action="cancel">Cancel</button>');
    }

    if (payment && payment.id && paymentIsOnline && paymentStatus !== 'Paid') {
      actions.push('<button class="btn btn-primary" type="button" data-action="confirm-payment">Confirm Online Payment</button>');
    }

    if (status === 'Confirmed') {
      actions.push('<button class="btn btn-primary" type="button" data-action="done">Done</button>');
      actions.push('<button class="btn btn-accent" type="button" data-action="cancel">Cancel</button>');
    }

    if (status === 'Done' || status === 'Cancelled') {
      actions.push('<button class="btn" type="button" data-action="reopen">Reopen</button>');
    }

    actions.push('<button class="btn" type="button" data-action="delete">Delete</button>');

    var bookedAt = booking.createdAt ? new Date(booking.createdAt).toLocaleString() : '-';

    return (
      '<article class="admin-booking-card" data-id="' + escapeHtml(booking.id) + '">' +
        '<div class="admin-card-top">' +
          '<strong>Booking #' + escapeHtml(String(booking.id)) + ' - ' + escapeHtml(booking.name) + '</strong>' +
          '<span class="status-pill ' + escapeHtml(statusClass) + '">' + escapeHtml(status) + '</span>' +
        '</div>' +
        '<div class="admin-fields">' +
          '<label>Name<input data-field="name" type="text" value="' + escapeHtml(booking.name) + '" readonly></label>' +
          '<label>Email<input data-field="email" type="email" value="' + escapeHtml(booking.email) + '" readonly></label>' +
          '<label>Phone<input data-field="phone" type="text" value="' + escapeHtml(booking.phone) + '" readonly></label>' +
          '<label>Type<input data-field="type" type="text" value="' + escapeHtml(booking.type) + '" readonly></label>' +
          '<label>Package<input data-field="package" type="text" value="' + escapeHtml(booking.package || 'Standard') + '" readonly></label>' +
          '<label>Promo<input data-field="promo" type="text" value="' + escapeHtml(booking.promo || 'None') + '" readonly></label>' +
          '<label>Date<input data-field="date" type="text" value="' + escapeHtml(booking.date) + '" readonly></label>' +
          '<label>Time<input data-field="time" type="text" value="' + escapeHtml(booking.time) + '" readonly></label>' +
          '<label>Booked At<input type="text" value="' + escapeHtml(bookedAt) + '" readonly></label>' +
          '<label>Notes<textarea data-field="notes" rows="3" readonly>' + escapeHtml(booking.notes) + '</textarea></label>' +
        '</div>' +
        '<div class="admin-actions">' +
          actions.join('') +
        '</div>' +
      '</article>'
    );
  }

  function paymentDetailsHtml(booking) {
    var payment = booking && booking.payment ? booking.payment : null;

    if (!payment) {
      return (
        '<article class="admin-booking-card">' +
          '<div class="admin-card-top">' +
            '<strong>Payment Details</strong>' +
          '</div>' +
          '<div class="admin-empty">No payment record yet for this booking.</div>' +
        '</article>'
      );
    }

    var paymentStatus = payment.status || 'Pending';
    var paymentStatusClass = paymentStatus.toLowerCase();
    var paymentIsOnline = !!(payment.method && payment.method.isOnline);
    var paymentType = payment.type || '-';
    var paymentMethod = payment.method && payment.method.label ? payment.method.label : '-';
    var paymentAmount = Number(payment.amount || 0).toLocaleString('en-PH', { style: 'currency', currency: payment.currency || 'PHP' });
    var paymentPaidAt = payment.paidAt ? new Date(payment.paidAt).toLocaleString() : '-';
    var paymentCreatedAt = payment.createdAt ? new Date(payment.createdAt).toLocaleString() : '-';
    var paymentConfirmation = paymentIsOnline
      ? (paymentStatus === 'Paid' ? 'Confirmed' : 'Waiting Admin Confirmation')
      : 'Not Required';

    return (
      '<article class="admin-booking-card">' +
        '<div class="admin-card-top">' +
          '<strong>Payment for Booking #' + escapeHtml(String(booking.id || '')) + '</strong>' +
          '<span class="status-pill ' + escapeHtml(paymentStatusClass) + '">' + escapeHtml(paymentStatus) + '</span>' +
        '</div>' +
        '<div class="admin-payment-meta">' +
          '<div class="admin-payment-meta-item"><span>Payment Type: </span><strong>' + escapeHtml(paymentType) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Method: </span><strong>' + escapeHtml(paymentMethod) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Amount: </span><strong>' + escapeHtml(paymentAmount) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Confirmation: </span><strong>' + escapeHtml(paymentConfirmation) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Created: </span><strong>' + escapeHtml(paymentCreatedAt) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Paid At: </span><strong>' + escapeHtml(paymentPaidAt) + '</strong></div>' +
        '</div>' +
      '</article>'
    );
  }

  function paymentCardHtml(payment) {
    var status = payment.status || 'Pending';
    var statusClass = status.toLowerCase();
    var createdAt = payment.createdAt ? new Date(payment.createdAt).toLocaleString() : '-';
    var paidAt = payment.paidAt ? new Date(payment.paidAt).toLocaleString() : '-';
    var amountText = Number(payment.amount || 0).toLocaleString('en-PH', { style: 'currency', currency: payment.currency || 'PHP' });
    var actions = [];

    if (status !== 'Paid') {
      actions.push('<button class="btn btn-primary" type="button" data-payment-action="paid">Mark Paid</button>');
    }
    if (status !== 'Pending') {
      actions.push('<button class="btn" type="button" data-payment-action="pending">Mark Pending</button>');
    }
    if (status !== 'Failed') {
      actions.push('<button class="btn btn-accent" type="button" data-payment-action="failed">Mark Failed</button>');
    }
    if (status !== 'Refunded') {
      actions.push('<button class="btn" type="button" data-payment-action="refunded">Mark Refunded</button>');
    }

    return (
      '<article class="admin-booking-card" data-payment-id="' + escapeHtml(payment.id) + '">' +
        '<div class="admin-card-top">' +
          '<strong>Payment #' + escapeHtml(String(payment.id)) + ' - Booking #' + escapeHtml(String(payment.bookingId || '')) + '</strong>' +
          '<span class="status-pill ' + escapeHtml(statusClass) + '">' + escapeHtml(status) + '</span>' +
        '</div>' +
        '<div class="admin-payment-meta">' +
          '<div class="admin-payment-meta-item"><span>Customer</span><strong>' + escapeHtml(payment.booking && payment.booking.name ? payment.booking.name : '-') + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Method</span><strong>' + escapeHtml(payment.method && payment.method.label ? payment.method.label : '-') + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Amount</span><strong>' + escapeHtml(amountText) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Type</span><strong>' + escapeHtml(payment.type || 'Full') + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Reference</span><strong>' + escapeHtml(payment.referenceNo || '-') + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Created</span><strong>' + escapeHtml(createdAt) + '</strong></div>' +
          '<div class="admin-payment-meta-item"><span>Paid At</span><strong>' + escapeHtml(paidAt) + '</strong></div>' +
        '</div>' +
        '<div class="admin-actions">' +
          actions.join('') +
        '</div>' +
      '</article>'
    );
  }

  function historySummaryCardHtml(booking) {
    var status = booking.status || 'Pending';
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
    var status = booking.status || 'Pending';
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
          '<h3 id="history-modal-title">Booking Details</h3>' +
          '<button type="button" class="btn" data-close-modal="1">Close</button>' +
        '</div>' +
        '<div class="history-modal-content"></div>' +
      '</div>';

    document.body.appendChild(wrapper);
    historyModalEl = wrapper;
    historyModalTitleEl = wrapper.querySelector('#history-modal-title');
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

    if (historyModalTitleEl) {
      historyModalTitleEl.textContent = 'Booking Details';
    }
    historyModalContentEl.innerHTML = historyFullViewHtml(booking);
    historyModalEl.classList.remove('hidden');
  }

  function openPaymentModal(booking) {
    ensureHistoryModal();
    if (!historyModalEl || !historyModalContentEl || !booking) {
      return;
    }

    if (historyModalTitleEl) {
      historyModalTitleEl.textContent = 'Payment Details';
    }
    historyModalContentEl.innerHTML = paymentDetailsHtml(booking);
    historyModalEl.classList.remove('hidden');
  }

  function closeHistoryModal() {
    if (!historyModalEl) {
      return;
    }
    historyModalEl.classList.add('hidden');
  }

  function filterBookings(searchTerm, statusFilter, dateFilter) {
    var normalizedDateFilter = normalizeDateForFilter(dateFilter);
    filteredBookings = allBookings.filter(function (booking) {
      var matchesSearch = !searchTerm || 
        booking.name.toLowerCase().indexOf(searchTerm.toLowerCase()) !== -1 ||
        booking.email.toLowerCase().indexOf(searchTerm.toLowerCase()) !== -1 ||
        booking.phone.indexOf(searchTerm) !== -1;

      var matchesStatus = !statusFilter || booking.status === statusFilter;
      var bookingDate = normalizeDateForFilter(booking.date);
      var matchesDate = !normalizedDateFilter || bookingDate === normalizedDateFilter;

      return matchesSearch && matchesStatus && matchesDate;
    });
  }

  async function renderBookings() {
    if (!listEl) {
      return;
    }

    var searchInput = document.getElementById('search-input');
    var statusFilter = document.getElementById('status-filter');
    var dateFilter = document.getElementById('date-filter');

    var searchTerm = (searchInput && searchInput.value) || '';
    var status = (statusFilter && statusFilter.value) || '';
    var dateVal = (dateFilter && dateFilter.value) || '';

    try {
      var payments = [];
      try {
        payments = await fetchPayments();
      } catch (paymentErr) {
        payments = [];
      }

      var paymentByBookingId = {};
      payments.forEach(function (payment) {
        var key = String(payment.bookingId || '');
        if (!key || paymentByBookingId[key]) {
          return;
        }
        paymentByBookingId[key] = payment;
      });

      var bookingRows = await fetchBookings(status, dateVal);
      allBookings = bookingRows.map(function (booking) {
        var merged = Object.assign({}, booking);
        merged.payment = paymentByBookingId[String(booking.id)] || booking.payment || null;
        return merged;
      });
      bookingIndexById = {};
      allBookings.forEach(function (booking) {
        bookingIndexById[String(booking.id)] = booking;
      });

      filterBookings(searchTerm, status, dateVal);

      var activeBookings = [];

      filteredBookings.forEach(function (booking) {
        if (booking.status === 'Done' || booking.status === 'Cancelled') {
          return;
        }
        activeBookings.push(booking);
      });

      if (!activeBookings.length) {
        listEl.innerHTML = '<div class="admin-empty">No bookings match filters.</div>';
      } else {
        listEl.innerHTML = activeBookings.map(function (b) { return bookingCardHtml(b); }).join('');
      }
    } catch (err) {
      listEl.innerHTML = '<div class="admin-empty">Error loading bookings: ' + escapeHtml(err.message) + '</div>';
    }
  }

  function collectCardData(card, statusOverride) {
    var payload = {
      id: Number(card.getAttribute('data-id')),
      name: card.querySelector('[data-field="name"]').value.trim(),
      email: card.querySelector('[data-field="email"]').value.trim(),
      phone: card.querySelector('[data-field="phone"]').value.trim(),
      type: card.querySelector('[data-field="type"]').value.trim(),
      package: card.querySelector('[data-field="package"]').value.trim(),
      promo: card.querySelector('[data-field="promo"]').value.trim(),
      date: card.querySelector('[data-field="date"]').value.trim(),
      time: card.querySelector('[data-field="time"]').value.trim(),
      notes: card.querySelector('[data-field="notes"]').value.trim(),
      status: statusOverride || (card.querySelector('.status-pill') ? card.querySelector('.status-pill').textContent.trim() : 'Pending')
    };
    return payload;
  }

  async function updateBooking(payload) {
    await api('api/booking.php', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
  }

  async function deleteBooking(id) {
    await api('api/booking.php', {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: id })
    });
  }

  async function clearAllBookings() {
    await api('api/bookings.php', { method: 'DELETE' });
  }

  async function updatePaymentStatus(paymentId, status) {
    await api('api/payments.php', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ paymentId: paymentId, status: status })
    });
  }

  async function renderPayments() {
    if (!paymentsListEl) {
      return;
    }

    try {
      var payments = await fetchPayments();
      if (!payments.length) {
        paymentsListEl.innerHTML = '<div class="admin-empty">No payments yet.</div>';
        return;
      }

      paymentsListEl.innerHTML = payments.map(function (p) { return paymentCardHtml(p); }).join('');
    } catch (err) {
      paymentsListEl.innerHTML = '<div class="admin-empty">Error loading payments: ' + escapeHtml(err.message) + '</div>';
    }
  }

  async function boot() {
    await requireOwnerSession();
    
    var stats = await fetchStats();
    displayStats(stats);

    await renderBookings();

    var jumpHistoryBtn = document.getElementById('jump-history');
    if (jumpHistoryBtn) {
      jumpHistoryBtn.addEventListener('click', function () {
        window.location.href = 'history.html';
      });
    }

    var clearAllBtn = document.getElementById('clear-all-bookings');
    if (clearAllBtn) {
      clearAllBtn.addEventListener('click', async function () {
        if (!confirm('Delete ALL bookings permanently?')) {
          return;
        }
        try {
          await clearAllBookings();
          await renderBookings();
          displayStats(await fetchStats());
        } catch (err) {
          alert(err.message || 'Failed to clear bookings');
        }
      });
    }

    var applyFiltersBtn = document.getElementById('apply-filters');
    var resetFiltersBtn = document.getElementById('reset-filters');
    var searchInput = document.getElementById('search-input');
    var statusFilter = document.getElementById('status-filter');
    var dateFilter = document.getElementById('date-filter');

    if (applyFiltersBtn) {
      applyFiltersBtn.addEventListener('click', function () {
        renderBookings();
      });
    }

    if (resetFiltersBtn) {
      resetFiltersBtn.addEventListener('click', function () {
        if (searchInput) searchInput.value = '';
        if (statusFilter) statusFilter.value = '';
        if (dateFilter) dateFilter.value = '';
        renderBookings();
      });
    }

    if (searchInput) {
      searchInput.addEventListener('keyup', function () {
        renderBookings();
      });
    }

    document.addEventListener('click', async function (event) {
      var button = event.target.closest('button[data-action]');
      if (!button) return;

      var card = button.closest('.admin-booking-card');
      if (!card) return;

      var action = button.getAttribute('data-action');
      var id = Number(card.getAttribute('data-id'));

      try {
        if (action === 'delete') {
          if (!confirm('Delete this booking permanently?')) return;
          await deleteBooking(id);
        } else if (action === 'save') {
          await updateBooking(collectCardData(card));
        } else if (action === 'confirm') {
          await updateBooking(collectCardData(card, 'Confirmed'));
        } else if (action === 'done') {
          await updateBooking(collectCardData(card, 'Done'));
        } else if (action === 'reopen') {
          await updateBooking(collectCardData(card, 'Pending'));
        } else if (action === 'cancel') {
          await updateBooking(collectCardData(card, 'Cancelled'));
        } else if (action === 'view-payment') {
          openPaymentModal(bookingIndexById[String(id)]);
          return;
        } else if (action === 'confirm-payment') {
          var booking = bookingIndexById[String(id)];
          if (!booking || !booking.payment || !booking.payment.id) {
            alert('No payment found for this booking');
            return;
          }
          if (!booking.payment.method || !booking.payment.method.isOnline) {
            alert('Only online payments require admin confirmation');
            return;
          }
          await updatePaymentStatus(Number(booking.payment.id), 'Paid');
        } else if (action === 'view') {
          openHistoryModal(bookingIndexById[String(id)]);
          return;
        }
        await renderBookings();
        displayStats(await fetchStats());
      } catch (err) {
        alert(err.message || 'Operation failed');
      }
    });
  }

  boot();
}());
