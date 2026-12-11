/* CampusOne — runs before the page paints (loaded without defer, so keep it tiny).
   Marks that scripts run, and skips the full-screen logo intro after the first page of a visit:
   later pages fade in through the view transition instead. */
(function (root) {
  root.classList.add('js');
  try {
    if (window.sessionStorage.getItem('c1-intro')) root.classList.add('no-intro');
  } catch (e) { /* storage blocked: keep the intro */ }

  // A page-to-page transition is skipped when the tab is hidden or the page is already showing.
  // That is harmless, so keep its rejected promises out of the console.
  var quiet = function (event) {
    var vt = event.viewTransition;
    if (!vt) return;
    var ignore = function () {};
    if (vt.ready) vt.ready.catch(ignore);
    if (vt.finished) vt.finished.catch(ignore);
    if (vt.updateCallbackDone) vt.updateCallbackDone.catch(ignore);
  };
  window.addEventListener('pageswap', quiet);
  window.addEventListener('pagereveal', quiet);

  // Settles once this page is fully on screen, after any page-to-page transition.
  // Popups that open by themselves wait for it, so they never appear mid-transition.
  var settle;
  window.CampusOneRevealed = new Promise(function (resolve) { settle = resolve; });
  if ('onpagereveal' in window) {
    window.addEventListener('pagereveal', function (event) {
      var vt = event.viewTransition;
      if (vt && vt.finished) vt.finished.then(settle, settle); else settle();
    });
  } else {
    settle();
  }
  setTimeout(settle, 1500); // never hold a popup back for long
})(document.documentElement);
