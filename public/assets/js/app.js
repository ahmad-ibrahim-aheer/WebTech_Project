/* CampusOne — small progressive enhancements. Pages work without JavaScript
   except the AI chat, which posts to the JSON API. */
(function () {
  'use strict';

  var meta = function (name) {
    var el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') : '';
  };
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ------------------------------------------------- Page loader
     The first page of a visit shows the animated logo until it is ready (boot.js skips it on later pages).
     Going to another page starts a thin progress bar at once; the logo overlay only appears if the
     next page is slow to arrive. */
  var loader = document.querySelector('[data-page-loader]');
  var progress = document.querySelector('[data-nav-progress]');
  var showTimer = null;
  var safetyTimer = null;
  var hideLoader = function () {
    clearTimeout(showTimer);
    clearTimeout(safetyTimer);
    if (loader) loader.classList.remove('is-initial', 'is-active');
    if (progress) progress.classList.remove('is-active');
  };
  var showLoader = function () {
    clearTimeout(showTimer);
    clearTimeout(safetyTimer);
    if (progress) {
      progress.classList.remove('is-active');
      void progress.offsetWidth; // restart the animation
      progress.classList.add('is-active');
    }
    if (loader) showTimer = setTimeout(function () { loader.classList.add('is-active'); }, 900);
    safetyTimer = setTimeout(hideLoader, 10000);
  };
  (function revealWhenReady() {
    var done = false;
    var finish = function () {
      if (done) return;
      done = true;
      requestAnimationFrame(hideLoader);
    };
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(finish);
    setTimeout(finish, 700); // never wait long for icon fonts
  })();
  try { window.sessionStorage.setItem('c1-intro', '1'); } catch (e) { /* storage blocked */ }
  // Coming back with the Back button shows the cached page, which must not keep the loader up.
  window.addEventListener('pageshow', function (event) { if (event.persisted) hideLoader(); });

  var leadsToNewPage = function (link, event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
    if ((link.target && link.target !== '_self') || link.hasAttribute('download') || link.hasAttribute('data-no-loader')) return false;
    var href = link.getAttribute('href') || '';
    if (href === '' || href.charAt(0) === '#') return false;
    var url = new URL(link.href, location.href);
    if (url.origin !== location.origin) return false;
    if (url.pathname === location.pathname && url.search === location.search && url.hash) return false;
    if (/\/(download|avatar)\.php$/.test(url.pathname) || url.searchParams.has('export')) return false;
    return true;
  };
  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[href]');
    if (link && leadsToNewPage(link, event)) showLoader();
  });
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || form.hasAttribute('data-no-loader') || (form.target && form.target !== '_self')) return;
    showLoader();
  });

  /* Smoothly remove an alert. */
  var leave = function (el) {
    if (!el || el.classList.contains('is-leaving')) return;
    el.classList.add('is-leaving');
    setTimeout(function () { el.remove(); }, reduceMotion ? 0 : 220);
  };

  /* Mobile navigation drawer. */
  var sidebarToggle = document.querySelector('[data-sidebar-toggle]');
  var setSidebar = function (open) {
    document.body.classList.toggle('sidebar-open', open);
    if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      var current = document.querySelector('.sidebar .nav-link.is-active') || document.querySelector('.sidebar .nav-link');
      if (current) setTimeout(function () { current.focus({ preventScroll: true }); }, 80);
    } else if (sidebarToggle && document.activeElement && document.activeElement.closest('.sidebar')) {
      sidebarToggle.focus();
    }
  };
  // The drawer animates in from the side, one link after another.
  document.querySelectorAll('.sidebar .nav-link').forEach(function (link, i) {
    link.style.animationDelay = Math.min(i, 14) * 25 + 'ms';
  });

  document.addEventListener('click', function (event) {
    var target = event.target;

    // Mobile sidebar
    if (target.closest('[data-sidebar-toggle]')) {
      setSidebar(!document.body.classList.contains('sidebar-open'));
      return;
    }
    if (target.closest('[data-sidebar-close]')) {
      setSidebar(false);
      return;
    }

    // User menu
    var toggle = target.closest('[data-menu-toggle]');
    var menus = document.querySelectorAll('[data-menu].is-open');
    menus.forEach(function (m) {
      if (!toggle || !m.contains(toggle)) {
        m.classList.remove('is-open');
        var b = m.querySelector('[data-menu-toggle]');
        if (b) b.setAttribute('aria-expanded', 'false');
      }
    });
    if (toggle) {
      var menu = toggle.closest('[data-menu]');
      var open = menu.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      return;
    }

    // Dismiss alerts
    var dismiss = target.closest('[data-dismiss]');
    if (dismiss) {
      leave(dismiss.closest('.alert'));
      return;
    }

    // Show / hide password
    var pw = target.closest('[data-toggle-password]');
    if (pw) {
      var input = document.getElementById(pw.getAttribute('data-toggle-password'));
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      pw.querySelector('.icon').textContent = show ? 'visibility_off' : 'visibility';
      pw.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      return;
    }

    // Fill demo credentials on the sign-in page
    var demo = target.closest('[data-demo-login]');
    if (demo) {
      document.getElementById('identifier').value = demo.getAttribute('data-demo-login');
      document.getElementById('password').value = demo.getAttribute('data-demo-password');
      document.getElementById('password').focus();
      return;
    }

    // Set every attendance row to one status
    var markAll = target.closest('[data-mark-all]');
    if (markAll) {
      var value = markAll.getAttribute('data-mark-all');
      document.querySelectorAll('input[type="radio"][value="' + value + '"][data-attendance]').forEach(function (r) {
        r.checked = true;
      });
      updateAttendanceCount();
      return;
    }

    // Chat suggestion chips
    var suggestion = target.closest('[data-suggestion]');
    if (suggestion) {
      var field = document.getElementById('chat-input');
      field.value = suggestion.getAttribute('data-suggestion');
      document.getElementById('chat-form').requestSubmit();
    }
  });

  // Confirmation for destructive actions
  document.addEventListener('submit', function (event) {
    var form = event.target;
    var submitter = event.submitter;
    var message = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
    if (!message) return;
    if (form.getAttribute('data-confirmed') === '1') { form.removeAttribute('data-confirmed'); return; }
    event.preventDefault();
    event.stopImmediatePropagation();
    var ask = window.CampusOneForms && window.CampusOneForms.confirm;
    var answer = ask ? ask(message, submitter && submitter.textContent.trim().length < 24 ? submitter.textContent.trim() || 'Continue' : 'Continue')
                     : Promise.resolve(window.confirm(message));
    answer.then(function (ok) {
      if (!ok) return;
      form.setAttribute('data-confirmed', '1');
      if (form.requestSubmit) form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); else form.submit();
    });
  }, true);

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      if (document.body.classList.contains('sidebar-open')) setSidebar(false);
      document.querySelectorAll('[data-menu].is-open').forEach(function (m) {
        m.classList.remove('is-open');
        var b = m.querySelector('[data-menu-toggle]');
        if (b) { b.setAttribute('aria-expanded', 'false'); if (m.contains(document.activeElement)) b.focus(); }
      });
    }
  });
  // Leaving the phone/tablet layout closes the drawer.
  if (window.matchMedia) {
    var wide = window.matchMedia('(min-width: 1025px)');
    var onWide = function () { if (wide.matches) setSidebar(false); };
    if (wide.addEventListener) wide.addEventListener('change', onWide); else if (wide.addListener) wide.addListener(onWide);
  }

  /* The top bar gains a soft shadow once the page scrolls under it. */
  // The page itself does not scroll: the content pane does.
  var pane = document.querySelector('.content');
  var onScroll = function () { document.body.classList.toggle('is-scrolled', (pane ? pane.scrollTop : window.scrollY) > 4); };
  (pane || window).addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // Live attendance counter
  function updateAttendanceCount() {
    var out = document.querySelector('[data-attendance-count]');
    if (!out) return;
    var counts = { present: 0, late: 0, absent: 0 };
    document.querySelectorAll('input[data-attendance]:checked').forEach(function (r) { counts[r.value]++; });
    out.textContent = counts.present + ' present · ' + counts.late + ' late · ' + counts.absent + ' absent';
  }
  document.addEventListener('change', function (event) {
    if (event.target.matches('input[data-attendance]')) updateAttendanceCount();
    if (event.target.matches('select[data-autosubmit], input[data-autosubmit]')) {
      var f = event.target.form;
      // requestSubmit fires the submit event, so the page loader shows; older browsers fall back to submit().
      if (f.requestSubmit) f.requestSubmit(); else f.submit();
    }
  });
  updateAttendanceCount();

  // Auto-hide success messages
  setTimeout(function () {
    document.querySelectorAll('.flash-stack .alert-success, .toast-stack .alert').forEach(leave);
  }, 6000);

  /* ------------------------------------------ Numbers count up */
  var countSelector = '.stat-value, .big-number, .donut-hole strong';
  var countUp = function (el) {
    if (el.hasAttribute('data-counted')) return;
    el.setAttribute('data-counted', '');
    var text = el.textContent.trim();
    var m = text.match(/^(\d+(?:\.\d+)?)(%?)$/);
    if (!m || parseFloat(m[1]) === 0) return;
    var target = parseFloat(m[1]);
    var decimals = (m[1].split('.')[1] || '').length;
    var start = null;
    var frame = function (t) {
      if (start === null) start = t;
      var p = Math.min(1, (t - start) / 1000);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = p < 1 ? (target * eased).toFixed(decimals) + m[2] : text;
      if (p < 1) requestAnimationFrame(frame);
    };
    el.textContent = (0).toFixed(decimals) + m[2];
    requestAnimationFrame(frame);
  };
  var countWithin = function (block) {
    if (block.matches(countSelector)) countUp(block);
    block.querySelectorAll(countSelector).forEach(countUp);
  };

  /* -------------------------------------- Reveal on scroll
     Blocks on screen ease in one after another; blocks further down wait (paused) until they
     scroll into view, so charts and counters animate when they can actually be seen. */
  if (!reduceMotion) {
    var blockSelector = '.content > *, .content > .grid > *, .content > .stack > *, .content > .grid > .stack > *, .week-grid > .day-col';
    var blocks = Array.prototype.filter.call(document.querySelectorAll(blockSelector), function (el) {
      return getComputedStyle(el).animationName.indexOf('rise') !== -1;
    });
    var fold = window.innerHeight;
    var order = 0;
    var waiting = [];
    blocks.forEach(function (el) {
      if ('IntersectionObserver' in window && el.getBoundingClientRect().top > fold - 24) {
        el.classList.add('reveal-wait');
        waiting.push(el);
      } else {
        el.style.setProperty('--i', Math.min(order++, 10));
        countWithin(el);
      }
    });
    if (waiting.length) {
      var batch = 0;
      var batchTimer = null;
      var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          var el = entry.target;
          observer.unobserve(el);
          el.style.setProperty('--i', Math.min(batch++, 6));
          el.classList.remove('reveal-wait');
          countWithin(el);
        });
        clearTimeout(batchTimer);
        batchTimer = setTimeout(function () { batch = 0; }, 150);
      }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });
      waiting.forEach(function (el) { observer.observe(el); });
    }
    // Counters outside the animated blocks (for example inside the sign-in page) still count up.
    document.querySelectorAll(countSelector).forEach(function (el) {
      if (!el.closest('.reveal-wait')) countUp(el);
    });
  }

  /* -------------------------------------------------------- PWA */
  var base = meta('base-url');
  var secure = location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1';
  if ('serviceWorker' in navigator && secure) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).catch(function () { /* the site still works without it */ });
    });
  }

  // "Install app" buttons appear only when the browser offers installation.
  var installPrompt = null;
  var installButtons = document.querySelectorAll('[data-install-app]');
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    installPrompt = event;
    installButtons.forEach(function (b) { b.hidden = false; });
  });
  window.addEventListener('appinstalled', function () {
    installPrompt = null;
    installButtons.forEach(function (b) { b.hidden = true; });
  });
  installButtons.forEach(function (b) {
    b.addEventListener('click', function () {
      if (!installPrompt) return;
      installPrompt.prompt();
      installPrompt.userChoice.finally(function () {
        installPrompt = null;
        installButtons.forEach(function (x) { x.hidden = true; });
      });
    });
  });

  // Connection notice
  var toast = null;
  var toastTimer = null;
  var netNotice = function (online) {
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'net-toast';
      toast.setAttribute('role', 'status');
      document.body.appendChild(toast);
    }
    clearTimeout(toastTimer);
    toast.classList.toggle('is-online', online);
    toast.innerHTML = '<span class="icon material-symbols-outlined" aria-hidden="true">' + (online ? 'wifi' : 'wifi_off') + '</span>'
      + (online ? 'Back online' : 'You are offline. Pages will load again when the connection returns.');
    requestAnimationFrame(function () { toast.classList.add('is-visible'); });
    if (online) toastTimer = setTimeout(function () { toast.classList.remove('is-visible'); }, 3000);
  };
  window.addEventListener('offline', function () { netNotice(false); });
  window.addEventListener('online', function () { netNotice(true); });
  if (navigator.onLine === false) netNotice(false);

  /* ------------------------------------------------------- AI chat */
  var chatForm = document.getElementById('chat-form');
  if (chatForm) {
    var log = document.getElementById('chat-log');
    var input = document.getElementById('chat-input');
    var button = chatForm.querySelector('button[type="submit"]');

    var scroll = function () { log.scrollTop = log.scrollHeight; };
    var add = function (cls, html, isText) {
      var div = document.createElement('div');
      div.className = 'msg ' + cls;
      if (isText) div.textContent = html; else div.innerHTML = html;
      log.appendChild(div);
      scroll();
      return div;
    };
    scroll();

    chatForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var question = input.value.trim();
      if (!question) return;
      var hint = document.getElementById('chat-suggestions');
      if (hint) hint.remove();
      add('msg-user', question, true);
      input.value = '';
      button.disabled = true;
      var typing = add('msg-bot', '<span class="typing" aria-label="Assistant is typing"><span></span><span></span><span></span></span>');

      fetch(meta('base-url') + '/api/ai/chat', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta('csrf-token'), 'Accept': 'application/json' },
        body: JSON.stringify({ message: question })
      }).then(function (res) {
        return res.json().then(function (data) { return { ok: res.ok, data: data }; });
      }).then(function (r) {
        if (!r.ok) throw new Error(r.data.error || 'Request failed');
        var label = r.data.source === 'llm'
          ? '<span class="icon material-symbols-outlined">auto_awesome</span> AI-generated guidance · verify important details with your teacher'
          : '<span class="icon material-symbols-outlined">database</span> Answered from your academic records';
        typing.innerHTML = '<div class="prose">' + r.data.html + '</div><div class="msg-meta">' + label + '</div>';
        scroll();
      }).catch(function (err) {
        typing.innerHTML = '<div class="prose"><p>Sorry — I could not answer right now. ' + (err.message ? 'Reason: ' + err.message.replace(/</g, '&lt;') : '') + '</p></div>';
      }).finally(function () {
        button.disabled = false;
        input.focus();
      });
    });
  }
})();
