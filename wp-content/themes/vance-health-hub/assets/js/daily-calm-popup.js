/*
 * The Daily Calm card. vance-popups.js decides when it opens: after the cookie
 * choice and half a page, one popup on each page view. It opens once in 7 days.
 */
(function () {
  function init() {
    var box = document.getElementById('vdc-pop');
    if (!box || !window.VancePopups) { return; }
    var KEY = 'vance_dc_pop';
    function due() {
      try {
        return Date.now() - (Number(localStorage.getItem(KEY)) || 0) >= 7 * 864e5;
      } catch (e) {
        return false; // Without storage the card would return on every page.
      }
    }
    if (!due()) { return; }
    box.querySelector('[data-vdc-close]').addEventListener('click', function () { box.hidden = true; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' || e.key === 'Esc') { box.hidden = true; } });
    window.VancePopups.arm({
      id: 'daily-calm',
      priority: 50,
      when: 'depth',
      depthOf: document.documentElement,
      allowed: function () { return due() && !window.VancePopups.isTyping(); },
      show: function () {
        try { localStorage.setItem(KEY, String(Date.now())); } catch (e) { return; }
        box.hidden = false;
      }
    });
  }
  // The scheduler may be deferred, so it can run after this file.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}());
