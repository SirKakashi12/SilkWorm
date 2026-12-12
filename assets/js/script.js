/* assets/js/script.js - Silkworm DBMS (PTRI) */
(function () {
    'use strict';

    /* ---------- Mobile sidebar ---------- */
    var toggle  = document.getElementById('menuToggle');
    var overlay = document.getElementById('sidebarOverlay');

    if (toggle) {
        toggle.addEventListener('click', function () {
            document.body.classList.toggle('nav-open');
        });
    }
    if (overlay) {
        overlay.addEventListener('click', function () {
            document.body.classList.remove('nav-open');
        });
    }

    /* ---------- Alerts: dismiss button + auto-hide ---------- */
    document.querySelectorAll('.alert').forEach(function (alertBox) {
        var close = alertBox.querySelector('.alert-close');
        if (close) {
            close.addEventListener('click', function () { alertBox.remove(); });
        }
        if (alertBox.hasAttribute('data-autohide')) {
            setTimeout(function () { alertBox.remove(); }, 7000);
        }
    });

    /* ---------- Confirmation dialogs ----------
       Usage: <a href="..." data-confirm="Delete this record?">
              <form method="post" data-confirm="Delete this record?"> */
    document.addEventListener('click', function (ev) {
        var el = ev.target.closest('a[data-confirm], button[data-confirm]');
        if (el && !window.confirm(el.getAttribute('data-confirm'))) {
            ev.preventDefault();
        }
    });
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (form.hasAttribute('data-confirm') && !window.confirm(form.getAttribute('data-confirm'))) {
            ev.preventDefault();
        }
    });

    /* ---------- Image preview ----------
       Usage: <input type="file" accept="image/*" data-preview="#previewId">
              <img id="previewId" class="img-preview" alt="Preview"> */
    document.querySelectorAll('input[type=file][data-preview]').forEach(function (input) {
        input.addEventListener('change', function () {
            var img = document.querySelector(input.getAttribute('data-preview'));
            if (!img) { return; }
            var file = input.files && input.files[0];
            if (file && file.type.indexOf('image/') === 0) {
                img.src = URL.createObjectURL(file);
                img.classList.add('show');
            } else {
                img.removeAttribute('src');
                img.classList.remove('show');
            }
        });
    });

    /* ---------- Prevent double form submission ---------- */
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (ev.defaultPrevented) { return; }
            var btn = form.querySelector('button[type=submit]');
            if (btn) {
                setTimeout(function () { btn.disabled = true; }, 0);
            }
        });
    });
})();
