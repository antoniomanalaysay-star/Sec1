/* CampusConnect prototype: small UI helpers. */
(function () {
    'use strict';

    var toggle = document.getElementById('navToggle');
    var menu = document.getElementById('mainNav');
    if (toggle && menu) {
        toggle.addEventListener('click', function () {
            menu.classList.toggle('open');
        });
    }

    /* Live password meter on the profile page. */
    var meter = document.querySelector('[data-meter-bar]');
    var meterText = document.querySelector('[data-meter-text]');
    var input = document.getElementById('new');
    if (meter && input) {
        input.addEventListener('input', function () {
            var value = input.value;
            var score = 0;
            if (value.length >= 8) score++;
            if (value.length >= 12) score++;
            if (/[A-Z]/.test(value) && /[a-z]/.test(value)) score++;
            if (/\d/.test(value) && /[^A-Za-z0-9]/.test(value)) score++;

            var labels = ['not checked yet', 'weak', 'fair', 'good', 'strong'];
            var colors = ['#e5e7eb', '#ef4444', '#f59e0b', '#3b82f6', '#10b981'];
            var widths = ['0%', '25%', '50%', '75%', '100%'];

            meter.style.width = widths[score];
            meter.style.background = colors[score];
            if (meterText) meterText.textContent = 'Strength: ' + labels[score];
        });
    }
})();
