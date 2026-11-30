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

  var grid = document.getElementById('admin-cal-grid');
  if (!grid) return;

  var labelEl = document.getElementById('admin-cal-label');
  var dayTitle = document.getElementById('admin-day-title');
  var dayList = document.getElementById('admin-day-list');
  var prevBtn = document.getElementById('admin-cal-prev');
  var nextBtn = document.getElementById('admin-cal-next');

  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

  var viewDate = new Date();
  viewDate.setDate(1);
  var selectedDateKey = null;
  var bookings = [];

  function dateKey(date) {
    var y = date.getFullYear();
    var m = String(date.getMonth() + 1).padStart(2, '0');
    var d = String(date.getDate()).padStart(2, '0');
    return y + '-' + m + '-' + d;
  }

  function parseBookingDate(value) {
    if (!value) return null;
    var parsed = new Date(value);
    if (!isNaN(parsed.getTime())) return parsed;

    var compact = String(value).replace(/^[A-Za-z]+,\s*/, '');
    parsed = new Date(compact);
    return isNaN(parsed.getTime()) ? null : parsed;
  }

  function bookingBucket(booking, bookingDate) {
    var status = String(booking.status || '').toLowerCase();

    if (status === 'pending') {
      return 'pending';
    }

    var today = new Date();
    today.setHours(0, 0, 0, 0);

    if (bookingDate && bookingDate < today) {
      return 'done';
    }

    return 'upcoming';
  }

  function normalizeBookings(raw) {
    return (raw || []).map(function (b) {
      var parsed = parseBookingDate(b.date);
      var key = parsed ? dateKey(parsed) : null;
      return {
        id: b.id,
        name: b.name || 'Unknown',
        email: b.email || '-',
        type: b.type || 'Session',
        time: b.time || 'Not selected',
        status: b.status || 'Pending',
        dateObj: parsed,
        dateKey: key,
        bucket: bookingBucket(b, parsed)
      };
    }).filter(function (b) {
      return !!b.dateKey;
    });
  }

  function groupedByDay() {
    var map = {};
    bookings.forEach(function (b) {
      if (!map[b.dateKey]) {
        map[b.dateKey] = [];
      }
      map[b.dateKey].push(b);
    });
    return map;
  }

  function dayStatusFlags(dayBookings) {
    var flags = { pending: false, upcoming: false, done: false };
    dayBookings.forEach(function (b) {
      flags[b.bucket] = true;
    });
    return flags;
  }

  function renderDayDetails(dayBookings, dateObj) {
    if (!dayBookings.length) {
      dayList.innerHTML = '<p class="admin-day-empty">No bookings on this day.</p>';
      return;
    }

    dayList.innerHTML = dayBookings.map(function (b) {
      return (
        '<article class="admin-day-item">' +
          '<div class="top">' +
            '<strong>#' + b.id + ' ' + b.name + '</strong>' +
            '<span class="badge ' + b.bucket + '">' + (b.bucket === 'done' ? 'Already Done' : (b.bucket.charAt(0).toUpperCase() + b.bucket.slice(1))) + '</span>' +
          '</div>' +
          '<p>' + b.type + ' at ' + b.time + '</p>' +
          '<small>' + b.email + ' | Status: ' + b.status + '</small>' +
        '</article>'
      );
    }).join('');

    if (dateObj) {
      dayTitle.textContent = dateObj.toLocaleDateString('en-US', {
        weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
      });
    }
  }

  function renderCalendar() {
    var year = viewDate.getFullYear();
    var month = viewDate.getMonth();
    var today = new Date();
    today.setHours(0, 0, 0, 0);

    labelEl.textContent = MONTHS[month] + ' ' + year;
    grid.innerHTML = '';

    DAYS.forEach(function (d) {
      var hdr = document.createElement('div');
      hdr.className = 'admin-cal-hdr';
      hdr.textContent = d;
      grid.appendChild(hdr);
    });

    var firstDay = new Date(year, month, 1).getDay();
    var daysInMonth = new Date(year, month + 1, 0).getDate();
    var byDay = groupedByDay();

    for (var i = 0; i < firstDay; i++) {
      var empty = document.createElement('div');
      empty.className = 'admin-cal-day empty';
      grid.appendChild(empty);
    }

    for (var day = 1; day <= daysInMonth; day++) {
      var dateObj = new Date(year, month, day);
      var key = dateKey(dateObj);
      var dayBookings = byDay[key] || [];
      var flags = dayStatusFlags(dayBookings);

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'admin-cal-day';
      if (key === selectedDateKey) btn.classList.add('selected');
      if (dateObj < today) btn.classList.add('past');

      btn.innerHTML =
        '<span class="day-num">' + day + '</span>' +
        '<span class="count">' + (dayBookings.length ? (dayBookings.length + ' booking' + (dayBookings.length > 1 ? 's' : '')) : '') + '</span>' +
        '<span class="dots">' +
          (flags.pending ? '<i class="dot pending"></i>' : '') +
          (flags.upcoming ? '<i class="dot upcoming"></i>' : '') +
          (flags.done ? '<i class="dot done"></i>' : '') +
        '</span>';

      btn.addEventListener('click', function (clickedDate, clickedKey) {
        return function () {
          selectedDateKey = clickedKey;
          renderCalendar();
          renderDayDetails(groupedByDay()[clickedKey] || [], clickedDate);
        };
      }(dateObj, key));

      grid.appendChild(btn);
    }
  }

  function api(url, options) {
    return fetch(resolveApiUrl(url), Object.assign({ credentials: API_CREDENTIALS }, options || {}))
      .then(function (res) {
        return res.text().then(function (raw) {
          var data;
          try {
            data = JSON.parse(raw);
          } catch (e) {
            throw new Error('Server returned non-JSON response. Use Apache/PHP localhost.');
          }

          if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Request failed');
          }

          return data;
        });
      });
  }

  function init() {
    prevBtn.addEventListener('click', function () {
      viewDate.setMonth(viewDate.getMonth() - 1);
      renderCalendar();
    });

    nextBtn.addEventListener('click', function () {
      viewDate.setMonth(viewDate.getMonth() + 1);
      renderCalendar();
    });

    api('api/bookings.php')
      .then(function (data) {
        bookings = normalizeBookings(data.bookings);
        renderCalendar();
      })
      .catch(function (err) {
        dayTitle.textContent = 'Unable to load calendar';
        dayList.innerHTML = '<p class="admin-day-empty">' + err.message + '</p>';
      });
  }

  init();
}());
