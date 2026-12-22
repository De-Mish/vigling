(function () {
  var body = document.body;
  if (!body || !body.classList.contains('vg-materio-layout')) {
    return;
  }

  var menu = document.getElementById('layout-menu');
  var overlay = document.getElementById('layout-overlay');
  var toggles = document.querySelectorAll('[data-layout-menu-toggle]');

  function isDesktop() {
    return window.matchMedia('(min-width: 1021px)').matches;
  }

  function setExpanded(expanded) {
    body.classList.toggle('layout-menu-expanded', expanded);
    toggles.forEach(function (btn) {
      btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    });
  }

  function toggleMenu() {
    if (isDesktop()) {
      body.classList.toggle('layout-menu-collapsed');
      return;
    }
    setExpanded(!body.classList.contains('layout-menu-expanded'));
  }

  toggles.forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      toggleMenu();
    });
  });

  if (overlay) {
    overlay.addEventListener('click', function () {
      setExpanded(false);
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && body.classList.contains('layout-menu-expanded')) {
      setExpanded(false);
    }
  });

  window.addEventListener('resize', function () {
    if (isDesktop()) {
      setExpanded(false);
    }
  });
})();