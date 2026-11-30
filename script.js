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

  // Keep Dashboard link admin-only and aligned with session role.
  (function() {
    var adminLink = document.querySelector('a[href="admin.html"]');
    if (!adminLink) return;

    fetch(resolveApiUrl('api/session.php'), { credentials: API_CREDENTIALS })
      .then(function(res) { return res.json(); })
      .catch(function() { return {}; })
      .then(function(data) {
        var isAdmin = !!(data && data.authenticated && data.owner && data.owner.is_admin);
        if (isAdmin) {
          adminLink.textContent = 'Dashboard';
          adminLink.style.display = '';
          return;
        }
        adminLink.style.display = 'none';
      });
  })();

  var STORAGE_KEY = 'photoBookings';

  function getBookings() {
    var raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return [];
    try {
      var parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed : [];
    } catch (err) {
      return [];
    }
  }

  function saveBookings(bookings) {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(bookings));
  }

  function escapeHtml(value) {
    return String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function initBookingSchedulePage() {
    var grid = document.getElementById('cal-grid');
    if (!grid) return;

    var params = new URLSearchParams(location.search);
    var sessionType = params.get('type') || 'Session';
    var sessionKicker = document.getElementById('session-kicker');
    if (sessionKicker) {
      sessionKicker.textContent = sessionType + ' Session';
    }

    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
      'July', 'August', 'September', 'October', 'November', 'December'];
    var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    var viewDate = new Date();
    viewDate.setDate(1);
    var selectedDate = null;
    var selectedTime = null;

    function updateNextBtn() {
      if (!selectedDate || !selectedTime) return;

      var wrap = document.getElementById('next-btn-wrap');
      var nextBtn = document.getElementById('next-btn');
      if (!wrap || !nextBtn) return;

      var dateStr = selectedDate.toLocaleDateString('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric'
      });

      var p = new URLSearchParams({
        type: sessionType,
        date: dateStr,
        time: selectedTime
      });

      nextBtn.href = 'booking-details.html?' + p.toString();
      wrap.style.display = 'block';
      wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function selectTime(buttonEl, time) {
      selectedTime = time;
      document.querySelectorAll('.time-slot.selected').forEach(function (slot) {
        slot.classList.remove('selected');
      });
      buttonEl.classList.add('selected');
      updateNextBtn();
    }

    function selectDate(date, buttonEl) {
      selectedDate = date;

      document.querySelectorAll('#cal-grid .cal-day.selected').forEach(function (day) {
        day.classList.remove('selected');
      });
      buttonEl.classList.add('selected');

      selectedTime = null;
      document.querySelectorAll('.time-slot.selected').forEach(function (slot) {
        slot.classList.remove('selected');
      });

      var timeSection = document.getElementById('time-section');
      var nextWrap = document.getElementById('next-btn-wrap');
      if (timeSection) {
        timeSection.style.display = 'block';
        timeSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
      if (nextWrap) {
        nextWrap.style.display = 'none';
      }
    }

    function renderCalendar() {
      var year = viewDate.getFullYear();
      var month = viewDate.getMonth();
      var monthLabel = document.getElementById('cal-month-label');
      if (monthLabel) {
        monthLabel.textContent = MONTHS[month] + ' ' + year;
      }

      var firstDay = new Date(year, month, 1).getDay();
      var daysInMonth = new Date(year, month + 1, 0).getDate();
      var today = new Date();
      today.setHours(0, 0, 0, 0);

      grid.innerHTML = '';

      DAYS.forEach(function (d, i) {
        var hdr = document.createElement('div');
        hdr.className = 'cal-day-hdr' + ((i === 0 || i === 6) ? ' weekend-hdr' : '');
        hdr.textContent = d;
        grid.appendChild(hdr);
      });

      for (var i = 0; i < firstDay; i++) {
        var empty = document.createElement('div');
        empty.className = 'cal-day empty';
        grid.appendChild(empty);
      }

      for (var dayNum = 1; dayNum <= daysInMonth; dayNum++) {
        var date = new Date(year, month, dayNum);
        var dayOfWeek = date.getDay();
        var isWeekend = dayOfWeek === 0 || dayOfWeek === 6;
        var isPast = date < today;
        var btn = document.createElement('button');
        btn.textContent = dayNum;

        if (isWeekend || isPast) {
          btn.className = 'cal-day disabled' + (isWeekend ? ' weekend' : '');
          btn.disabled = true;
          if (isWeekend) {
            btn.title = 'Closed on weekends';
          }
        } else {
          btn.className = 'cal-day';
          (function (dt, el) {
            el.addEventListener('click', function () {
              selectDate(dt, el);
            });
          }(date, btn));
        }

        if (selectedDate && date.toDateString() === selectedDate.toDateString()) {
          btn.classList.add('selected');
        }

        grid.appendChild(btn);
      }

      var prevMonthBtn = document.getElementById('prev-month');
      if (prevMonthBtn) {
        var now = new Date();
        prevMonthBtn.disabled = year === now.getFullYear() && month <= now.getMonth();
      }
    }

    var prevBtn = document.getElementById('prev-month');
    var nextBtn = document.getElementById('next-month');
    if (prevBtn) {
      prevBtn.addEventListener('click', function () {
        viewDate.setMonth(viewDate.getMonth() - 1);
        renderCalendar();
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener('click', function () {
        viewDate.setMonth(viewDate.getMonth() + 1);
        renderCalendar();
      });
    }

    document.querySelectorAll('.time-slot').forEach(function (slotBtn) {
      slotBtn.addEventListener('click', function () {
        selectTime(slotBtn, slotBtn.getAttribute('data-time') || slotBtn.textContent.trim());
      });
    });

    renderCalendar();
  }

  function initBookingDetailsPage() {
    var form = document.getElementById('booking-details-form');
    if (!form) return;

    var params = new URLSearchParams(location.search);
    var changeDateBtn = document.getElementById('change-date-btn');
    if (changeDateBtn) {
      changeDateBtn.addEventListener('click', function () {
        window.history.back();
      });
    }

    var sumType = document.getElementById('sum-type');
    var sumDate = document.getElementById('sum-date');
    var sumTime = document.getElementById('sum-time');
    if (sumType) sumType.textContent = params.get('type') || '—';
    if (sumDate) sumDate.textContent = params.get('date') || '—';
    if (sumTime) sumTime.textContent = params.get('time') || '—';

    form.addEventListener('submit', function (e) {
      e.preventDefault();

      var booking = {
        id: Date.now().toString(36) + Math.random().toString(36).slice(2, 7),
        type: params.get('type') || 'Session',
        date: params.get('date') || 'Not selected',
        time: params.get('time') || 'Not selected',
        name: form.name.value.trim(),
        email: form.email.value.trim(),
        phone: form.phone.value.trim(),
        notes: form.notes.value.trim(),
        status: 'Pending',
        createdAt: new Date().toISOString()
      };

      var bookings = getBookings();
      bookings.push(booking);
      saveBookings(bookings);

      window.location.href = 'admin.html';
    });
  }

  function initAdminPage() {
    var listEl = document.getElementById('bookings-list');
    if (!listEl) return;

    function updateBooking(id, updates) {
      var bookings = getBookings().map(function (booking) {
        if (booking.id === id) {
          return Object.assign({}, booking, updates);
        }
        return booking;
      });
      saveBookings(bookings);
      renderBookings();
    }

    function removeBooking(id) {
      var bookings = getBookings().filter(function (booking) {
        return booking.id !== id;
      });
      saveBookings(bookings);
      renderBookings();
    }

    function setStatus(id, status) {
      updateBooking(id, { status: status });
    }

    function saveCardChanges(id) {
      var card = document.querySelector('.admin-booking-card[data-id="' + id + '"]');
      if (!card) return;

      updateBooking(id, {
        name: card.querySelector('[data-field="name"]').value.trim(),
        email: card.querySelector('[data-field="email"]').value.trim(),
        phone: card.querySelector('[data-field="phone"]').value.trim(),
        type: card.querySelector('[data-field="type"]').value.trim(),
        date: card.querySelector('[data-field="date"]').value.trim(),
        time: card.querySelector('[data-field="time"]').value.trim(),
        notes: card.querySelector('[data-field="notes"]').value.trim()
      });
    }

    function renderBookings() {
      var bookings = getBookings().sort(function (a, b) {
        return new Date(b.createdAt || 0) - new Date(a.createdAt || 0);
      });

      if (!bookings.length) {
        listEl.innerHTML = '<div class="admin-empty">No bookings yet. Submit one from the Book Now flow.</div>';
        return;
      }

      listEl.innerHTML = bookings.map(function (booking) {
        var status = booking.status || 'Pending';
        var statusClass = status.toLowerCase();

        return (
          '<article class="admin-booking-card" data-id="' + escapeHtml(booking.id) + '">' +
            '<div class="admin-card-top">' +
              '<strong>Booking #' + escapeHtml(booking.id.slice(-6)) + '</strong>' +
              '<span class="status-pill ' + escapeHtml(statusClass) + '">' + escapeHtml(status) + '</span>' +
            '</div>' +
            '<div class="admin-fields">' +
              '<label>Name<input data-field="name" type="text" value="' + escapeHtml(booking.name) + '"></label>' +
              '<label>Email<input data-field="email" type="email" value="' + escapeHtml(booking.email) + '"></label>' +
              '<label>Phone<input data-field="phone" type="text" value="' + escapeHtml(booking.phone) + '"></label>' +
              '<label>Session Type<input data-field="type" type="text" value="' + escapeHtml(booking.type) + '"></label>' +
              '<label>Date<input data-field="date" type="text" value="' + escapeHtml(booking.date) + '"></label>' +
              '<label>Time<input data-field="time" type="text" value="' + escapeHtml(booking.time) + '"></label>' +
              '<label class="admin-notes">Notes<textarea data-field="notes" rows="3">' + escapeHtml(booking.notes) + '</textarea></label>' +
            '</div>' +
            '<div class="admin-actions">' +
              '<button class="btn" type="button" data-action="save">Save Changes</button>' +
              '<button class="btn btn-primary" type="button" data-action="confirm">Confirm</button>' +
              '<button class="btn btn-accent" type="button" data-action="cancel">Cancel</button>' +
              '<button class="btn" type="button" data-action="delete">Delete</button>' +
            '</div>' +
          '</article>'
        );
      }).join('');
    }


    var clearAllBtn = document.getElementById('clear-all-bookings');
    if (clearAllBtn) {
      clearAllBtn.addEventListener('click', function () {
        if (!confirm('Delete all bookings?')) return;
        localStorage.removeItem(STORAGE_KEY);
        renderBookings();
      });
    }

    listEl.addEventListener('click', function (event) {
      var button = event.target.closest('button[data-action]');
      if (!button) return;

      var card = button.closest('.admin-booking-card');
      if (!card) return;

      var id = card.getAttribute('data-id');
      var action = button.getAttribute('data-action');
      if (!id || !action) return;

      if (action === 'save') saveCardChanges(id);
      if (action === 'confirm') setStatus(id, 'Confirmed');
      if (action === 'cancel') setStatus(id, 'Cancelled');
      if (action === 'delete') removeBooking(id);
    });

    renderBookings();
  }

  function initGalleryControls() {
    var gallery = document.getElementById('home-gallery');
    if (!gallery) return;

    var prevBtn = document.querySelector('.gallery-nav-prev');
    var nextBtn = document.querySelector('.gallery-nav-next');
    if (!prevBtn || !nextBtn) return;

    function getScrollStep() {
      var firstImage = gallery.querySelector('img');
      if (!firstImage) return gallery.clientWidth * 0.25;
      return firstImage.getBoundingClientRect().width;
    }

    prevBtn.addEventListener('click', function () {
      var step = getScrollStep();
      gallery.scrollBy({
        left: -step,
        behavior: 'smooth'
      });
    });

    nextBtn.addEventListener('click', function () {
      var step = getScrollStep();
      gallery.scrollBy({
        left: step,
        behavior: 'smooth'
      });
    });
  }

  function initHiddenGalleryAccess() {
    var entryLink = document.querySelector('[data-gallery-access="grant"]');
    if (!entryLink) return;

    entryLink.addEventListener('click', function () {
      try {
        sessionStorage.setItem('gallery_access_granted', '1');
      } catch (err) {
        // Ignore storage errors; navigation still proceeds.
      }
    });
  }

  function initFakeFooterOnScroll() {
    var realFooter = document.querySelector('.studio-footer');
    if (!realFooter) return;
    if (document.querySelector('.fake-footer')) return;
    var homeBtn = document.querySelector('.home-btn');

    var social = realFooter.querySelector('.studio-social');
    var branch = realFooter.querySelector('.studio-branch');
    if (!social || !branch) return;

    var fakeFooter = document.createElement('div');
    fakeFooter.className = 'fake-footer';
    fakeFooter.setAttribute('aria-hidden', 'true');

    var inner = document.createElement('div');
    inner.className = 'fake-footer-inner';

    var socialWrap = document.createElement('div');
    socialWrap.className = 'fake-footer-social';
    Array.prototype.forEach.call(social.querySelectorAll('a'), function (link) {
      socialWrap.appendChild(link.cloneNode(true));
    });

    var locationWrap = document.createElement('div');
    locationWrap.className = 'fake-footer-location';
    locationWrap.innerHTML =
      '<h3>' + branch.querySelector('h3').innerHTML + '</h3>' +
      '<p>' + branch.querySelector('p').innerHTML + '</p>';

    inner.appendChild(socialWrap);
    inner.appendChild(locationWrap);
    fakeFooter.appendChild(inner);
    document.body.appendChild(fakeFooter);

    var lastScrollY = window.scrollY;
    var minScrollForReveal = 30;
    var footerProximityOffset = 80;
    var defaultButtonBottom = homeBtn ? (window.getComputedStyle(homeBtn).bottom || '20px') : '20px';

    function syncHomeButton(isFakeVisible) {
      if (!homeBtn) return;
      if (isFakeVisible) {
        homeBtn.style.bottom = (fakeFooter.offsetHeight + 12) + 'px';
      } else {
        homeBtn.style.bottom = defaultButtonBottom;
      }
    }

    window.addEventListener('scroll', function () {
      var currentScrollY = window.scrollY;
      var isDown = currentScrollY > lastScrollY;
      var isUp = currentScrollY < lastScrollY;
      var realFooterTop = realFooter.getBoundingClientRect().top;
      var isRealFooterClose = realFooterTop <= (window.innerHeight + footerProximityOffset);

      if (isRealFooterClose) {
        fakeFooter.classList.remove('is-visible');
        syncHomeButton(false);
        lastScrollY = currentScrollY;
        return;
      }

      if (currentScrollY <= minScrollForReveal) {
        fakeFooter.classList.remove('is-visible');
        syncHomeButton(false);
      } else if (isDown) {
        fakeFooter.classList.add('is-visible');
        syncHomeButton(true);
      } else if (isUp) {
        fakeFooter.classList.remove('is-visible');
        syncHomeButton(false);
      }

      lastScrollY = currentScrollY;
    }, { passive: true });

    window.addEventListener('resize', function () {
      syncHomeButton(fakeFooter.classList.contains('is-visible'));
    });
  }

  initBookingSchedulePage();
  initBookingDetailsPage();
  initAdminPage();
  initGalleryControls();
  initHiddenGalleryAccess();
  initFakeFooterOnScroll();
}());
