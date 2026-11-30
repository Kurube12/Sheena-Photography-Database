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

  function setNavState(state) {
    document.querySelectorAll('nav').forEach(function (nav) {
      nav.setAttribute('data-auth-state', state);
    });
  }

  function removeLegacyLogoutNavLinks() {
    document.querySelectorAll('nav a').forEach(function (link) {
      var text = (link.textContent || '').trim().toLowerCase();
      if (text === 'logout' || link.getAttribute('data-nav-logout') === '1') {
        link.remove();
      }
    });
  }

  function bindDatePickerOpenBehavior() {
    function openPicker(input) {
      if (!input || input.tagName !== 'INPUT' || input.getAttribute('type') !== 'date') {
        return;
      }

      input.style.cursor = 'pointer';

      if (typeof input.showPicker === 'function') {
        try {
          input.showPicker();
        } catch (e) {
          // Ignore browsers that block showPicker outside direct user gestures.
        }
      }
    }

    document.addEventListener('click', function (event) {
      openPicker(event.target.closest('input[type="date"]'));
    });

    document.addEventListener('focusin', function (event) {
      openPicker(event.target.closest('input[type="date"]'));
    });
  }

  function applyProfileLink() {
    document.querySelectorAll('nav a[href="log-in.html"]').forEach(function (link) {
      link.textContent = 'Profile';
      link.classList.toggle(
        'active',
        window.location.pathname.toLowerCase().endsWith('/log-in.html') || window.location.pathname.toLowerCase().endsWith('log-in.html')
      );
    });
  }

  function applyLoginLink() {
    document.querySelectorAll('nav a[href="log-in.html"]').forEach(function (link) {
      link.textContent = 'Log In';
    });
  }

  function hideAdminLinks() {
    document.querySelectorAll('nav a[href="admin.html"]').forEach(function (link) {
      link.style.display = 'none';
    });

    document.querySelectorAll('nav a[href="history.html"]').forEach(function (link) {
      link.style.display = 'none';
    });

    document.querySelectorAll('nav a[href="calendar.html"]').forEach(function (link) {
      link.style.display = 'none';
    });
  }

  function applyAdminOnlyNav() {
    document.querySelectorAll('nav').forEach(function (nav) {
      var adminLink = nav.querySelector('a[href="admin.html"]') || document.createElement('a');
      adminLink.href = 'admin.html';
      adminLink.textContent = 'Dashboard';

      var calendarLink = nav.querySelector('a[href="calendar.html"]') || document.createElement('a');
      calendarLink.href = 'calendar.html';
      calendarLink.textContent = 'Calendar';

      var historyLink = nav.querySelector('a[href="history.html"]') || document.createElement('a');
      historyLink.href = 'history.html';
      historyLink.textContent = 'History';

      var profileLink = nav.querySelector('a[href="log-in.html"]') || document.createElement('a');
      profileLink.href = 'log-in.html';
      profileLink.textContent = 'Profile';

      var orderedLinks = [adminLink, calendarLink, historyLink, profileLink];

      nav.querySelectorAll('a').forEach(function (link) {
        link.style.display = 'none';
        link.classList.remove('active');
      });

      orderedLinks.forEach(function (link) {
        nav.appendChild(link);
        link.style.display = '';

        var href = (link.getAttribute('href') || '').trim().toLowerCase();
        if (href === '#') {
          return;
        }
        if (window.location.pathname.toLowerCase().endsWith('/' + href) || window.location.pathname.toLowerCase().endsWith(href)) {
          link.classList.add('active');
        }
      });
    });
  }

  function enforceAdminPageAccess(isAdmin) {
    var onAdminPage = window.location.pathname.toLowerCase().endsWith('/admin.html') ||
      window.location.pathname.toLowerCase().endsWith('admin.html') ||
      window.location.pathname.toLowerCase().endsWith('/history.html') ||
      window.location.pathname.toLowerCase().endsWith('history.html') ||
      window.location.pathname.toLowerCase().endsWith('/calendar.html') ||
      window.location.pathname.toLowerCase().endsWith('calendar.html');

    if (onAdminPage && !isAdmin) {
      window.location.replace('log-in.html');
    }
  }

  setNavState('pending');
  removeLegacyLogoutNavLinks();
  bindDatePickerOpenBehavior();

  fetch(resolveApiUrl('api/session.php'), { credentials: API_CREDENTIALS })
    .then(function (res) { return res.json(); })
    .then(function (data) {
      var isAuthenticated = !!(data && data.authenticated);
      var isAdmin = !!(data && data.authenticated && data.owner && data.owner.is_admin);

      if (isAdmin) {
        applyAdminOnlyNav();
        removeLegacyLogoutNavLinks();
      } else if (isAuthenticated) {
        hideAdminLinks();
        applyProfileLink();
        removeLegacyLogoutNavLinks();
      } else {
        applyLoginLink();
        hideAdminLinks();
        removeLegacyLogoutNavLinks();
      }

      enforceAdminPageAccess(isAdmin);
      setNavState('ready');
    })
    .catch(function () {
      applyLoginLink();
      hideAdminLinks();
      removeLegacyLogoutNavLinks();
      enforceAdminPageAccess(false);
      setNavState('ready');
    });
}());
