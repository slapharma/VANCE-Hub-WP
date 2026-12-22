/* Shows the Daily Calm card after 30 seconds or half a page, once in 7 days. */
(function () {
  var box = document.getElementById('vdc-pop');
  if (!box) { return; }
  var KEY = 'vance_dc_pop';
  try {
    if (Date.now() - (Number(localStorage.getItem(KEY)) || 0) < 7 * 864e5) { return; }
  } catch (e) {
    return; // Without storage the card would return on every page, so never show it.
  }
  var shown = false;
  var timer = setTimeout(show, 30000);
  window.addEventListener('scroll', onScroll, { passive: true });

  function onScroll() {
    var page = document.documentElement.scrollHeight;
    if (window.scrollY > 0 && (window.scrollY + window.innerHeight) / page >= 0.5) { show(); }
  }
  function show() {
    if (shown) { return; }
    shown = true;
    clearTimeout(timer);
    window.removeEventListener('scroll', onScroll);
    try { localStorage.setItem(KEY, String(Date.now())); } catch (e) { return; }
    box.hidden = false;
  }
  box.querySelector('[data-vdc-close]').addEventListener('click', function () { box.hidden = true; });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { box.hidden = true; } });
}());
