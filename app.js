/* Orgbit Stage 2: UI helpers (menu, password tools, CAPTCHA, lockout timer). */
(function () {
    'use strict';

    /* Sidebar + account menu */
    var sideToggle = document.getElementById('sideToggle');
    if (sideToggle) {
        sideToggle.addEventListener('click', function () {
            document.body.classList.toggle('sideon');
        });
    }

    var accountButton = document.getElementById('accountButton');
    var accountDrop = document.getElementById('accountDrop');
    if (accountButton && accountDrop) {
        accountButton.addEventListener('click', function (event) {
            event.stopPropagation();
            accountDrop.classList.toggle('open');
        });
        document.addEventListener('click', function () {
            accountDrop.classList.remove('open');
        });
    }

    /* Show / hide password */
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var target = document.getElementById(button.getAttribute('data-password-target'));
            if (!target) return;
            var showing = target.type === 'text';
            target.type = showing ? 'password' : 'text';
            button.textContent = showing ? 'Show' : 'Hide';
            button.classList.toggle('is-visible', !showing);
        });
    });

    /* Live password strength */
    function strength(value) {
        if (value.length < 9 || value.length > 64) return 0;
        if (/^(password|123456|qwerty|admin|letmein)/i.test(value)) return 0;
        var kinds = 0;
        if (/[a-z]/.test(value)) kinds++;
        if (/[A-Z]/.test(value)) kinds++;
        if (/\d/.test(value)) kinds++;
        if (/[^A-Za-z0-9]/.test(value)) kinds++;
        if (kinds < 4) return 1;
        return value.length >= 12 ? 4 : 3;
    }

    var meterInput = document.querySelector('[data-password-meter]');
    var meterBar = document.querySelector('[data-meter-bar]');
    var meterText = document.querySelector('[data-meter-text]');
    if (meterInput && meterBar) {
        meterInput.addEventListener('input', function () {
            var score = strength(meterInput.value);
            var widths = ['0%', '25%', '50%', '75%', '100%'];
            var colors = ['#333', '#ff8a8a', '#f5c518', '#8ab4ff', '#a8e063'];
            var labels = ['9-64 chars, mixed case, number and symbol.', 'Weak', 'Fair', 'Medium', 'Strong'];
            meterBar.style.width = widths[score];
            meterBar.style.background = colors[score];
            if (meterText) {
                meterText.textContent = labels[score];
                meterText.className = 'field-note' + (score >= 3 ? ' note-ok' : (score === 1 ? ' note-bad' : ''));
            }
        });
    }

    /* Confirm password match note */
    document.querySelectorAll('[data-confirm-target]').forEach(function (input) {
        var source = document.getElementById(input.getAttribute('data-confirm-target'));
        var note = document.querySelector('[data-confirm-note]');
        if (!source || !note) return;
        function check() {
            if (input.value === '') {
                note.textContent = '';
                note.className = 'field-note';
            } else if (input.value === source.value) {
                note.textContent = 'Passwords match.';
                note.className = 'field-note note-ok';
            } else {
                note.textContent = 'Passwords do not match yet.';
                note.className = 'field-note note-bad';
            }
        }
        input.addEventListener('input', check);
        source.addEventListener('input', check);
    });

    /* CAPTCHA refresh */
    document.querySelectorAll('[data-captcha-refresh]').forEach(function (button) {
        button.addEventListener('click', function () {
            var image = document.querySelector('[data-captcha-image]');
            if (image) image.src = 'captcha.php?t=' + Date.now();
            button.classList.add('is-refreshing');
            window.setTimeout(function () { button.classList.remove('is-refreshing'); }, 650);
        });
    });

    /* Lockout countdown */
    var countdown = document.querySelector('[data-countdown-value]');
    if (countdown) {
        var left = parseInt(countdown.getAttribute('data-countdown-value'), 10) || 0;
        var box = countdown.closest('.attempt-box');
        var timer = window.setInterval(function () {
            left--;
            if (left <= 0) {
                window.clearInterval(timer);
                countdown.textContent = '0';
                if (box) {
                    window.setTimeout(function () { window.location.reload(); }, 900);
                }
                return;
            }
            countdown.textContent = String(left);
        }, 1000);
    }
})();
