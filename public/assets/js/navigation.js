/**
 * navigation.js
 * Powers:
 *  - Collapsible obsidian sidebar (localStorage persisted)
 *  - User menu dropdown + Mobile drawer
 *  - Native <dialog> confirmation modal for form[data-confirm]
 *  - Native <dialog> Room Quick-Preview modal ([data-room-preview])
 *  - Native <dialog> Reservation Quick-Details modal ([data-res-preview])
 *  - Password visibility toggles ([data-toggle-password])
 *  - Auto-dismissing flash alerts ([data-auto-dismiss])
 */
(function () {
  'use strict';

  /* ── 1. Collapsible Sidebar ─────────────────────────────────────── */
  var workspace = document.getElementById('app-workspace');
  var collapseBtn = document.getElementById('sidebar-collapse-toggle');
  if (workspace && collapseBtn) {
    try {
      if (localStorage.getItem('loggedin_sidebar_collapsed') === '1') {
        workspace.classList.add('app-workspace--collapsed');
        collapseBtn.setAttribute('aria-pressed', 'true');
      }
    } catch (e) {}

    collapseBtn.addEventListener('click', function () {
      var collapsed = workspace.classList.toggle('app-workspace--collapsed');
      collapseBtn.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
      try {
        localStorage.setItem('loggedin_sidebar_collapsed', collapsed ? '1' : '0');
      } catch (e) {}
    });
  }

  /* ── 2. User Dropdown ───────────────────────────────────────────── */
  var userToggle = document.getElementById('user-menu-toggle');
  var userDropdown = document.getElementById('user-menu-dropdown');
  if (userToggle && userDropdown) {
    var closeUserMenu = function () {
      userDropdown.classList.remove('is-open');
      userToggle.setAttribute('aria-expanded', 'false');
    };

    userToggle.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = userDropdown.classList.toggle('is-open');
      userToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (!userDropdown.contains(e.target) && !userToggle.contains(e.target)) {
        closeUserMenu();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeUserMenu();
    });
  }

  /* ── 3. Mobile Drawer ───────────────────────────────────────────── */
  var mobileNav = document.getElementById('mobile-nav');
  var mobileOpen = document.getElementById('mobile-nav-toggle');
  var mobileClose = document.getElementById('mobile-nav-close');
  var mobileBackdrop = document.getElementById('mobile-nav-backdrop');

  if (mobileNav && mobileOpen) {
    var setDrawer = function (open) {
      mobileNav.classList.toggle('is-open', open);
      mobileOpen.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.style.overflow = open ? 'hidden' : '';
      if (!open) mobileOpen.focus();
    };

    mobileOpen.addEventListener('click', function () { setDrawer(true); });
    if (mobileClose) mobileClose.addEventListener('click', function () { setDrawer(false); });
    if (mobileBackdrop) mobileBackdrop.addEventListener('click', function () { setDrawer(false); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && mobileNav.classList.contains('is-open')) setDrawer(false);
    });
  }

  /* ── 4. Helper: Safari/backdrop light-dismiss fallback for <dialog> */
  function attachDialogBackdropClose(dialog) {
    if (!dialog) return;
    dialog.addEventListener('pointerdown', function (e) {
      if (e.target !== dialog) return;
      var rect = dialog.getBoundingClientRect();
      var inside = e.clientX >= rect.left && e.clientX <= rect.right &&
                   e.clientY >= rect.top && e.clientY <= rect.bottom;
      if (!inside) dialog.close('cancel');
    });
  }

  /* ── 5. Native <dialog> Confirmation Modal for form[data-confirm] ─ */
  var confirmDialog = document.getElementById('app-confirm-dialog');
  var confirmTitle = document.getElementById('app-confirm-title');
  var confirmMsg = document.getElementById('app-confirm-message');
  var confirmIcon = document.getElementById('app-confirm-icon');
  var confirmSubmit = document.getElementById('app-confirm-submit');
  var pendingForm = null;
  var pendingSubmitter = null;

  if (confirmDialog && typeof confirmDialog.showModal === 'function') {
    attachDialogBackdropClose(confirmDialog);

    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.matches || !form.matches('form[data-confirm]')) return;
      if (form.dataset.confirmed === 'true') {
        delete form.dataset.confirmed;
        return;
      }

      e.preventDefault();
      pendingForm = form;
      pendingSubmitter = e.submitter || null;

      var message = form.getAttribute('data-confirm') || 'Are you sure you want to continue?';
      var isDanger = /delete|remove|cancel|reject|deactivate/i.test(message);

      if (confirmTitle) confirmTitle.textContent = isDanger ? 'Please confirm' : 'Confirm action';
      if (confirmMsg) confirmMsg.textContent = message;
      if (confirmIcon) confirmIcon.classList.toggle('confirm-dialog__icon--danger', isDanger);
      if (confirmSubmit) {
        confirmSubmit.className = isDanger ? 'btn btn--danger' : 'btn btn--primary';
        confirmSubmit.textContent = isDanger ? 'Yes, continue' : 'Confirm';
      }

      confirmDialog.returnValue = '';
      confirmDialog.showModal();
    });

    confirmDialog.addEventListener('close', function () {
      if (confirmDialog.returnValue === 'confirm' && pendingForm) {
        pendingForm.dataset.confirmed = 'true';
        if (pendingSubmitter && typeof pendingForm.requestSubmit === 'function') {
          pendingForm.requestSubmit(pendingSubmitter);
        } else {
          pendingForm.submit();
        }
      }
      pendingForm = null;
      pendingSubmitter = null;
    });
  }

  /* ── 6. Room Quick-Preview Modal ([data-room-preview]) ──────────── */
  var roomDialog = document.getElementById('room-preview-dialog');
  if (roomDialog && typeof roomDialog.showModal === 'function') {
    attachDialogBackdropClose(roomDialog);

    document.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-room-preview]') : null;
      if (!btn) return;
      e.preventDefault();

      var title = btn.getAttribute('data-room-name') || 'Study Room';
      var category = btn.getAttribute('data-room-category') || 'Study Room';
      var floor = btn.getAttribute('data-room-floor') || '—';
      var capacity = btn.getAttribute('data-room-capacity') || '—';
      var availability = btn.getAttribute('data-room-availability') || '';
      var isFree = btn.getAttribute('data-room-free') === '1';
      var facilities = (btn.getAttribute('data-room-facilities') || '').split('|').filter(Boolean);
      var bookUrl = btn.getAttribute('data-room-url') || '#';

      document.getElementById('room-preview-category').textContent = category;
      document.getElementById('room-preview-title').textContent = title;
      document.getElementById('room-preview-floor').textContent = floor;
      document.getElementById('room-preview-capacity').textContent = 'Seats ' + capacity;
      document.getElementById('room-preview-book-btn').setAttribute('href', bookUrl);

      var availEl = document.getElementById('room-preview-availability');
      if (availability) {
        availEl.innerHTML = '<span class="badge ' + (isFree ? 'badge--active' : 'badge--cancelled') + '">' +
          availability.replace(/</g, '&lt;') + '</span>';
        availEl.style.display = 'block';
      } else {
        availEl.innerHTML = '';
        availEl.style.display = 'none';
      }

      var facEl = document.getElementById('room-preview-facilities');
      facEl.innerHTML = '';
      if (facilities.length) {
        facilities.forEach(function (f) {
          var chip = document.createElement('span');
          chip.className = 'room-chip';
          chip.textContent = f;
          facEl.appendChild(chip);
        });
      } else {
        var empty = document.createElement('span');
        empty.className = 'form-hint';
        empty.textContent = 'Standard study room amenities';
        facEl.appendChild(empty);
      }

      roomDialog.returnValue = '';
      roomDialog.showModal();
    });
  }

  /* ── 7. Reservation Quick-Details Modal ([data-res-preview]) ────── */
  var resDialog = document.getElementById('reservation-preview-dialog');
  if (resDialog && typeof resDialog.showModal === 'function') {
    attachDialogBackdropClose(resDialog);

    document.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-res-preview]') : null;
      if (!btn) return;
      e.preventDefault();

      var id = btn.getAttribute('data-res-id') || '';
      var room = btn.getAttribute('data-res-room') || 'Study Room';
      var floor = btn.getAttribute('data-res-floor') || '—';
      var date = btn.getAttribute('data-res-date') || '—';
      var time = btn.getAttribute('data-res-time') || '—';
      var statusLabel = btn.getAttribute('data-res-status-label') || '';
      var statusBadge = btn.getAttribute('data-res-status-badge') || 'badge--pending';
      var reason = btn.getAttribute('data-res-reason') || '';
      var detailsUrl = btn.getAttribute('data-res-details-url') || '#';
      var modifyUrl = btn.getAttribute('data-res-modify-url') || '';
      var cancelUrl = btn.getAttribute('data-res-cancel-url') || '';

      document.getElementById('res-preview-id').textContent = 'Reservation #' + id;
      document.getElementById('res-preview-title').textContent = room;
      document.getElementById('res-preview-date').textContent = date;
      document.getElementById('res-preview-time').textContent = time;
      document.getElementById('res-preview-floor').textContent = floor;
      document.getElementById('res-preview-ref').textContent = '#' + id;

      var statusWrap = document.getElementById('res-preview-status-wrap');
      statusWrap.innerHTML = '<span class="badge ' + statusBadge.replace(/[^a-z0-9_-]/gi, '') + '">' +
        statusLabel.replace(/</g, '&lt;') + '</span>';

      var reasonEl = document.getElementById('res-preview-reason');
      if (reason) {
        reasonEl.textContent = 'Administrator note: ' + reason;
        reasonEl.style.display = 'flex';
      } else {
        reasonEl.style.display = 'none';
      }

      document.getElementById('res-preview-full-btn').setAttribute('href', detailsUrl);

      var modBtn = document.getElementById('res-preview-modify-btn');
      if (modifyUrl) {
        modBtn.setAttribute('href', modifyUrl);
        modBtn.style.display = 'inline-flex';
      } else {
        modBtn.style.display = 'none';
      }

      var cancelBtn = document.getElementById('res-preview-cancel-btn');
      if (cancelUrl) {
        cancelBtn.setAttribute('href', cancelUrl);
        cancelBtn.style.display = 'inline-flex';
      } else {
        cancelBtn.style.display = 'none';
      }

      resDialog.returnValue = '';
      resDialog.showModal();
    });
  }

  /* ── 8. Password Visibility Toggle ──────────────────────────────── */
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest ? e.target.closest('[data-toggle-password]') : null;
    if (!toggle) return;
    var input = document.getElementById(toggle.getAttribute('data-toggle-password'));
    if (!input) return;
    var showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    toggle.setAttribute('aria-pressed', showing ? 'false' : 'true');
    toggle.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
  });

  /* ── 9. Auto-dismissing Alerts ──────────────────────────────────── */
  document.querySelectorAll('[data-auto-dismiss]').forEach(function (el) {
    var ms = parseInt(el.getAttribute('data-auto-dismiss'), 10) || 5000;
    setTimeout(function () {
      el.style.transition = 'opacity 300ms ease';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 320);
    }, ms);
  });

  /* ── 10. Client-side Profile Photo Upload & Sync (UI-only) ──────── */
  var sidebarEmailEl = document.querySelector('.sidebar-user__role');
  var activeEmail = sidebarEmailEl ? sidebarEmailEl.textContent.trim() : '';
  var photoInput = document.querySelector('[data-profile-photo-input]');
  if (photoInput && photoInput.getAttribute('data-profile-photo-input')) {
    activeEmail = photoInput.getAttribute('data-profile-photo-input').trim();
  }

  function applySavedPhoto(email) {
    if (!email) return;
    var saved = '';
    try {
      saved = localStorage.getItem('lockedin_avatar_' + email.toLowerCase()) || '';
    } catch (e) {}

    var targets = document.querySelectorAll('#profile-avatar-preview, .sidebar-user__avatar, .user-menu__avatar');
    targets.forEach(function (el) {
      if (saved) {
        el.style.backgroundImage = 'url("' + saved + '")';
        el.classList.add('has-photo');
      } else {
        el.style.backgroundImage = '';
        el.classList.remove('has-photo');
      }
    });

    var removeBtn = document.getElementById('profile-photo-remove');
    if (removeBtn) {
      removeBtn.style.display = saved ? 'inline' : 'none';
    }
  }

  applySavedPhoto(activeEmail);

  var triggerBtn = document.querySelector('[data-trigger-photo-upload]');
  if (triggerBtn && photoInput) {
    triggerBtn.addEventListener('click', function () {
      photoInput.click();
    });
  }

  if (photoInput) {
    photoInput.addEventListener('change', function () {
      var file = photoInput.files && photoInput.files[0];
      if (!file || !file.type.startsWith('image/')) return;

      var reader = new FileReader();
      reader.onload = function (evt) {
        var img = new Image();
        img.onload = function () {
          var size = 240;
          var canvas = document.createElement('canvas');
          canvas.width = size;
          canvas.height = size;
          var ctx = canvas.getContext('2d');
          var minSide = Math.min(img.width, img.height);
          var sx = (img.width - minSide) / 2;
          var sy = (img.height - minSide) / 2;
          ctx.drawImage(img, sx, sy, minSide, minSide, 0, 0, size, size);
          var dataUrl = canvas.toDataURL('image/jpeg', 0.85);
          try {
            localStorage.setItem('lockedin_avatar_' + activeEmail.toLowerCase(), dataUrl);
          } catch (e) {}
          applySavedPhoto(activeEmail);
        };
        img.src = evt.target.result;
      };
      reader.readAsDataURL(file);
    });
  }

  var removeBtn = document.getElementById('profile-photo-remove');
  if (removeBtn) {
    removeBtn.addEventListener('click', function () {
      try {
        localStorage.removeItem('lockedin_avatar_' + activeEmail.toLowerCase());
      } catch (e) {}
      if (photoInput) photoInput.value = '';
      applySavedPhoto(activeEmail);
    });
  }
})();
