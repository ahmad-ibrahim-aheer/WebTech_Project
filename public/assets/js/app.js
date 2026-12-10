/* CampusOne — small progressive enhancements. Pages work without JavaScript
   except the AI chat, which posts to the JSON API. */
(function () {
  'use strict';

  var meta = function (name) {
    var el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') : '';
  };

  document.addEventListener('click', function (event) {
    var target = event.target;

    // Mobile sidebar
    if (target.closest('[data-sidebar-toggle]')) {
      document.body.classList.toggle('sidebar-open');
      return;
    }
    if (target.closest('[data-sidebar-close]')) {
      document.body.classList.remove('sidebar-open');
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
      dismiss.closest('.alert').remove();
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
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  }, true);

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      document.body.classList.remove('sidebar-open');
      document.querySelectorAll('[data-menu].is-open').forEach(function (m) { m.classList.remove('is-open'); });
    }
  });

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
    if (event.target.matches('select[data-autosubmit], input[data-autosubmit]')) event.target.form.submit();
  });
  updateAttendanceCount();

  // Auto-hide success messages
  setTimeout(function () {
    document.querySelectorAll('.flash-stack .alert-success').forEach(function (a) { a.remove(); });
  }, 6000);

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
