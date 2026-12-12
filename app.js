/* Orgbit front-end behaviour. No inline JS is used anywhere. */
(function () {
    'use strict';

    function qs(selector, root) { return (root || document).querySelector(selector); }
    function qsa(selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }
    function csrf() {
        var meta = qs('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }
    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    /* Registration problem pop-ups: auto-dismiss, and dismiss on click. */
    function armRegToast(el) {
        if (!el) return;
        var remove = function () { if (el.parentNode) el.parentNode.removeChild(el); };
        var close = qs('.reg-toast-close', el);
        if (close) close.addEventListener('click', remove);
        window.setTimeout(remove, 6500);
    }
    function regToast(title, message) {
        var box = qs('[data-reg-toasts]');
        if (!box) return;
        var el = document.createElement('div');
        el.className = 'reg-toast';
        el.setAttribute('role', 'alert');
        el.innerHTML = '<span class="reg-toast-mark" aria-hidden="true">!</span>'
            + '<div class="reg-toast-body"><strong>' + esc(title) + '</strong>'
            + '<span>' + esc(message) + '</span></div>'
            + '<button type="button" class="reg-toast-close" aria-label="Dismiss notification">&times;</button>';
        box.appendChild(el);
        armRegToast(el);
    }
    qsa('[data-reg-toasts] .reg-toast').forEach(armRegToast);

    /* CAPTCHA image refresh with a short spin/shimmer on every "New code" control. */
    qsa('[data-captcha-refresh]').forEach(function (control) {
        control.addEventListener('click', function () {
            var img = qs('[data-captcha-image]');
            var input = qs('[data-captcha-input]');
            if (img) img.src = 'captcha.php?r=' + Date.now();
            if (input) { input.value = ''; input.focus(); }
            qsa('[data-captcha-refresh]').forEach(function (node) {
                node.classList.remove('is-refreshing');
                void node.offsetWidth;
                node.classList.add('is-refreshing');
                window.setTimeout(function () { node.classList.remove('is-refreshing'); }, 700);
            });
        });
    });

    /* Show / hide password. The blue theme spreads outward from the eye icon. */
    var waveTimer = null;
    var themeSettleTimer = null;
    function settleTheme() {
        window.clearTimeout(themeSettleTimer);
        themeSettleTimer = window.setTimeout(function () {
            qsa('.campus-title, .campus-title span, .campus-title-shell').forEach(function (node) {
                node.style.transition = 'none';
                void node.offsetWidth;
                node.style.transition = '';
            });
        }, 800);
    }
    function spreadTheme(button) {
        var rect = button.getBoundingClientRect();
        var x = rect.left + rect.width / 2;
        var y = rect.top + rect.height / 2;
        document.documentElement.style.setProperty('--wave-x', x + 'px');
        document.documentElement.style.setProperty('--wave-y', y + 'px');

        var transitioning = qsa('.campus-title, .campus-title span, .wordmark, .wordmark span, '
            + '.cc-mark, .cc-mark *, .floater.tile, .floater.tile svg, .moon .halo, .brand .mark');
        transitioning.forEach(function (node) {
            var origin = node.closest('.cc-mark') || node;
            var r = origin.getBoundingClientRect();
            var dx = r.left + r.width / 2 - x;
            var dy = r.top + r.height / 2 - y;
            var distance = Math.sqrt(dx * dx + dy * dy);
            var delay = Math.min(distance / 1200, 0.55).toFixed(3) + 's';
            node.style.setProperty('--wave-delay', delay);
        });

        document.body.classList.remove('theme-wave-active');
        void document.body.offsetWidth;
        document.body.classList.add('theme-wave-active');
        window.clearTimeout(waveTimer);
        waveTimer = window.setTimeout(function () {
            document.body.classList.remove('theme-wave-active');
        }, 900);
    }

    qsa('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-password-target'));
            if (!input) return;
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.classList.toggle('is-visible', !showing);
            button.setAttribute('aria-pressed', showing ? 'false' : 'true');
            button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
            button.setAttribute('title', showing ? 'Show password' : 'Hide password');
            var anyVisible = qsa('[data-toggle-password]').some(function (b) {
                return b.classList.contains('is-visible');
            });
            spreadTheme(button);
            document.body.classList.toggle('password-visible', anyVisible);
            void document.body.offsetWidth;
            settleTheme();
        });
    });

    /* The "Other" extension box only appears when Other is selected. */
    var extensionSelect = qs('#name_extension');
    var extensionOther = qs('[data-extension-other]');
    if (extensionSelect && extensionOther) {
        var syncExtension = function () {
            var showOther = extensionSelect.value === 'Other';
            extensionOther.hidden = !showOther;
            var field = qs('input', extensionOther);
            if (field && !showOther) field.value = '';
        };
        extensionSelect.addEventListener('change', syncExtension);
        syncExtension();
    }

    /* Security questions: answer 1 reveals question 2, answer 2 reveals question 3. */
    qsa('[data-seq-group]').forEach(function (group) {
        var blocks = qsa('[data-seq-block]', group);
        if (!blocks.length) return;
        var selects = blocks.map(function (block) { return qs('[data-seq-select]', block); });
        var answers = blocks.map(function (block) { return qs('[data-seq-answer]', block); });

        function syncSeq() {
            var chosen = [];
            var previousShown = true;
            for (var i = 0; i < blocks.length; i++) {
                var hasAnswer = !!(answers[i - 1] && answers[i - 1].value.trim() !== '');
                var shown = i === 0 || (previousShown && hasAnswer);
                blocks[i].hidden = !shown;
                if (selects[i]) selects[i].disabled = !shown;
                if (answers[i]) answers[i].disabled = !shown;
                chosen.push(selects[i] ? selects[i].value : '');
                previousShown = shown;
            }
            for (var j = 0; j < blocks.length; j++) {
                var hint = qs('[data-seq-hint]', blocks[j]);
                if (hint && j + 1 < blocks.length) hint.hidden = !blocks[j + 1].hidden;
                var select = selects[j];
                if (!select) continue;
                var earlier = chosen.slice(0, j);
                qsa('option', select).forEach(function (option) {
                    if (option.value) option.disabled = earlier.indexOf(option.value) !== -1;
                });
                if (select.value && earlier.indexOf(select.value) !== -1) select.value = '';
                chosen[j] = select.value;
            }
        }

        blocks.forEach(function (block, i) {
            if (selects[i]) selects[i].addEventListener('change', syncSeq);
            if (answers[i]) {
                answers[i].addEventListener('input', syncSeq);
                answers[i].addEventListener('change', syncSeq);
            }
        });
        syncSeq();
    });

    /* Smoothly hand off between the login, sign-up, reset and privacy areas. */
    function leavePage(url) {
        if (document.body.classList.contains('page-leaving')) return;
        document.body.classList.add('page-leaving');
        window.setTimeout(function () { window.location.href = url; }, 190);
    }
    qsa('a[href]').forEach(function (link) {
        link.addEventListener('click', function (ev) {
            if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
            if (link.target && link.target !== '_self') return;
            if (link.hasAttribute('download')) return;
            var href = link.getAttribute('href') || '';
            if (href.charAt(0) === '#') return;
            if (link.hasAttribute('data-lock-disable') && (link.disabled || link.getAttribute('aria-disabled') === 'true')) return;

            var url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) return;
            if (url.pathname === window.location.pathname && url.search === window.location.search) return;

            ev.preventDefault();
            leavePage(url.href);
        });
    });

    /* Read-only age, recalculated from the birthdate. The server recalculates it again. */
    qsa('[data-birthdate]').forEach(function (input) {
        var ageField = qs('[data-age]');
        var recalc = function () {
            if (!ageField) return;
            var parts = input.value.split('-');
            if (parts.length !== 3) { ageField.value = ''; return; }
            var birth = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
            var now = new Date();
            var age = now.getFullYear() - birth.getFullYear();
            var monthDiff = now.getMonth() - birth.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && now.getDate() < birth.getDate())) age--;
            ageField.value = isNaN(age) ? '' : String(age);
        };
        input.addEventListener('change', recalc);
        input.addEventListener('input', recalc);
    });

    /* Re-entered password must match. */
    qsa('[data-confirm-password]').forEach(function (confirm) {
        var original = qs('[data-password-meter]');
        var note = qs('[data-confirm-note]');
        if (!original) return;
        var check = function () {
            if (!note) return;
            var ok = confirm.value !== '' && confirm.value === original.value;
            note.textContent = ok ? 'Passwords match.' : (confirm.value === '' ? '' : 'Mismatch Password.');
            note.className = 'field-note ' + (ok ? 'note-ok' : 'note-bad');
        };
        confirm.addEventListener('input', check);
        original.addEventListener('input', check);
    });

    /* Forgot password: the two security questions must be different. */
    var firstQuestion = qs('#question1');
    var secondQuestion = qs('#question2');
    if (firstQuestion && secondQuestion) {
        firstQuestion.addEventListener('change', function () {
            if (secondQuestion.value === firstQuestion.value) secondQuestion.value = '';
        });
    }

    /* Registration wizard: one part at a time, with Orgbit star checkpoints. */
    var regForm = qs('.register-form[data-reg-wizard]');
    if (regForm) {
        var regSteps = qsa('.reg-block[data-reg-step]', regForm);
        var regMarkers = qsa('.reg-step[data-reg-marker]', regForm);
        var regCount = qs('[data-reg-count]', regForm);
        var regPrev = qs('[data-reg-prev]', regForm);
        var regNext = qs('[data-reg-next]', regForm);
        var regSubmit = qs('[data-reg-submit]', regForm);
        var regDone = {};
        var regTotal = regSteps.length;
        var regCurrent = parseInt(regForm.getAttribute('data-reg-start-step'), 10) || 1;
        regCurrent = Math.min(Math.max(regCurrent, 1), regTotal || 1);

        function clearStepError(target) {
            var wrap = target.closest && target.closest('.reg-field');
            if (!wrap) return;
            var old = qs('.field-error', wrap);
            if (old) old.remove();
        }
        regForm.addEventListener('input', function (ev) { clearStepError(ev.target); });
        regForm.addEventListener('change', function (ev) { clearStepError(ev.target); });

        function regFieldLabel(field) {
            if (field.id) {
                var label = qs('label[for="' + field.id + '"]', regForm);
                if (label) return label.textContent.replace(/\*|optional/gi, '').replace(/\s+/g, ' ').trim();
            }
            return field.name ? field.name.replace(/_/g, ' ') : 'This field';
        }

        function stepIsReady(step) {
            var fields = qsa('input, select, textarea', step);
            for (var i = 0; i < fields.length; i++) {
                var f = fields[i];
                if (f.disabled || f.type === 'hidden') continue;
                if (!f.checkValidity()) {
                    f.focus();
                    if (typeof f.reportValidity === 'function') f.reportValidity();
                    regToast('Check ' + regFieldLabel(f), f.validationMessage || 'This field needs a valid value.');
                    return false;
                }
            }
            var liveNote = qs('[data-username-status].note-bad, [data-confirm-note].note-bad', step);
            if (liveNote) {
                var owner = qs('input', liveNote.parentNode) || qsa('input', step)[0];
                if (owner) owner.focus();
                regToast('Check ' + (owner ? regFieldLabel(owner) : 'this field'), liveNote.textContent || 'Enter a valid value.');
                return false;
            }
            var serverErrors = qsa('.field-error', step);
            var serverError = null;
            for (var k = 0; k < serverErrors.length; k++) {
                if (!serverErrors[k].closest('[hidden]')) { serverError = serverErrors[k]; break; }
            }
            if (serverError) {
                var field = qs('input:not([disabled]), select:not([disabled])', serverError.parentNode)
                         || qsa('input:not([disabled]), select:not([disabled])', step)[0];
                if (field) field.focus();
                regToast('Fix ' + (field ? regFieldLabel(field) : 'this field'), serverError.textContent || 'Check this value.');
                return false;
            }
            return true;
        }

        function renderRegStep() {
            regSteps.forEach(function (step, i) {
                step.classList.toggle('is-active', i + 1 === regCurrent);
            });
            regMarkers.forEach(function (marker, i) {
                var n = i + 1;
                var done = !!regDone[n] || n < regCurrent;
                marker.classList.toggle('is-active', n === regCurrent);
                marker.classList.toggle('is-done', done);
                marker.setAttribute('aria-current', n === regCurrent ? 'step' : 'false');
                var button = qs('button', marker);
                if (button) button.setAttribute('aria-label', (done ? 'Completed, ' : '') + 'Step ' + n);
            });
            var doneBefore = 0;
            for (var n = 1; n < regTotal; n++) if (regDone[n] || n < regCurrent) doneBefore++;
            regForm.style.setProperty('--reg-progress', regTotal > 1 ? (doneBefore / (regTotal - 1)).toFixed(3) : '1');
            if (regCount) regCount.textContent = 'Step ' + regCurrent + ' of ' + regTotal;
            if (regPrev) regPrev.hidden = regCurrent === 1;
            if (regNext) regNext.hidden = regCurrent === regTotal;
            if (regSubmit) regSubmit.hidden = regCurrent !== regTotal;
        }

        regForm.classList.add('reg-stepped');
        if (regNext) regNext.addEventListener('click', function () {
            if (!stepIsReady(regSteps[regCurrent - 1])) return;
            regDone[regCurrent] = true;
            if (regCurrent < regTotal) regCurrent++;
            renderRegStep();
            regForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        if (regPrev) regPrev.addEventListener('click', function () {
            if (regCurrent > 1) regCurrent--;
            renderRegStep();
        });
        qsa('[data-reg-goto]', regForm).forEach(function (button) {
            button.addEventListener('click', function () {
                var target = parseInt(button.getAttribute('data-reg-goto'), 10);
                if (!target || target === regCurrent || target > regTotal) return;
                if (target < regCurrent || regDone[target - 1] || target === 1) {
                    regCurrent = target;
                    renderRegStep();
                }
            });
        });
        renderRegStep();
    }

    /* Countdowns and lockout disabling. */
    qsa('[data-countdown]').forEach(function (el) {
        var left = parseInt(el.getAttribute('data-countdown'), 10);
        var value = qs('[data-countdown-value]', el);
        var doneText = el.getAttribute('data-done-text') || 'You can try again now.';
        var unlock = function () {
            document.body.classList.remove('is-locked');
            qsa('[data-lock-disable]').forEach(function (node) {
                node.removeAttribute('aria-disabled');
                if ('disabled' in node) node.disabled = false;
            });
            el.textContent = doneText;
        };
        qsa('[data-lock-disable]').forEach(function (node) {
            node.setAttribute('aria-disabled', 'true');
            if ('disabled' in node) node.disabled = true;
            node.addEventListener('click', function (ev) {
                if (document.body.classList.contains('is-locked')) ev.preventDefault();
            });
        });
        document.body.classList.add('is-locked');
        var timer = window.setInterval(function () {
            left -= 1;
            if (left <= 0) { window.clearInterval(timer); unlock(); return; }
            if (value) value.textContent = String(left);
        }, 1000);
    });

    /* OTP expiry countdown. */
    qsa('[data-expiry-countdown]').forEach(function (el) {
        var left = parseInt(el.getAttribute('data-expiry-countdown'), 10);
        var value = qs('[data-expiry-value]', el);
        var timer = window.setInterval(function () {
            left -= 1;
            if (left <= 0) {
                window.clearInterval(timer);
                el.textContent = 'This code expired. Request a new one.';
                return;
            }
            if (value) {
                var m = Math.floor(left / 60);
                var s = left % 60;
                value.textContent = m + ':' + String(s).padStart(2, '0');
            }
        }, 1000);
    });

    /* Live password strength (POST keeps the password out of the URL). */
    qsa('[data-password-meter]').forEach(function (input) {
        var bar = qs('[data-meter-bar]');
        var text = qs('[data-meter-text]');
        var timer = null;
        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                var body = new URLSearchParams();
                body.append('action', 'password');
                body.append('value', input.value);
                body.append('csrf', csrf());
                fetch('ajax.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                }).then(function (r) { return r.json(); }).then(function (data) {
                    if (!bar || !text) return;
                    var level = (data.strength || 'Weak').toLowerCase();
                    bar.className = 'meter-bar strength-' + level;
                    text.textContent = data.strength || 'Weak';
                }).catch(function () { /* keep the last known state */ });
            }, 180);
        });
    });

    /* Live username availability. */
    qsa('[data-username-check]').forEach(function (input) {
        var status = qs('[data-username-status]');
        var timer = null;
        var check = function () {
            var value = input.value.trim();
            if (!status) return;
            if (value === '') { status.textContent = ''; status.className = 'field-note'; return; }
            fetch('ajax.php?action=username&value=' + encodeURIComponent(value))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var ok = !!data.available;
                    status.textContent = ok ? 'Username is available.' : (data.reason || 'Username is already taken.');
                    status.className = 'field-note ' + (ok ? 'note-ok' : 'note-bad');
                }).catch(function () { /* keep the last known state */ });
        };
        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(check, 250);
        });
        input.addEventListener('blur', check);
    });

    /* Idle warning at 5 minutes and automatic logout at 6 minutes. */
    if (document.body.getAttribute('data-state') === 'logged_in') {
        var dialog = qs('#idleDialog');
        window.setTimeout(function () { if (dialog && typeof dialog.showModal === 'function') dialog.showModal(); }, 300000);
        window.setTimeout(function () { window.location.href = 'logout.php'; }, 360000);
        var stay = qs('[data-idle-stay]');
        if (stay) {
            stay.addEventListener('click', function () {
                fetch('keepalive.php', { headers: { 'X-CSRF-Token': csrf() } })
                    .then(function () { if (dialog) dialog.close(); })
                    .catch(function () { window.location.href = 'logout.php'; });
            });
        }
    }

    /* Open a <details> target when the URL contains its hash. */
    if (location.hash.length > 1) {
        var target = document.getElementById(location.hash.substring(1));
        if (target && target.tagName === 'DETAILS') target.open = true;
    }

    /* Admin dashboard auto-refresh every 60 seconds. */
    var adminRoot = qs('[data-admin-refresh]');
    if (adminRoot) {
        window.setInterval(function () {
            fetch('admin_data.php').then(function (r) { return r.json(); }).then(function (d) {
                if (!d || d.error) return;
                Object.keys(d.cards || {}).forEach(function (key) {
                    var node = qs('[data-card="' + key + '"]');
                    if (node) node.textContent = d.cards[key];
                });
                var chart = qs('[data-chart]');
                if (chart && d.chart) {
                    chart.innerHTML = d.chart.map(function (row) {
                        return '<div class="bar h' + esc(row.height) + '" title="' + esc(row.label) + ': ' + esc(row.count) + ' failed"></div>';
                    }).join('');
                }
                var ips = qs('[data-top-ips]');
                if (ips && d.top_ips) {
                    ips.innerHTML = d.top_ips.map(function (row) {
                        return '<tr><td>' + esc(row.ip) + '</td><td>' + esc(row.failures) + '</td><td>' + esc(row.status) + '</td></tr>';
                    }).join('');
                }
                var flags = qs('[data-flags]');
                if (flags && d.flags) {
                    flags.innerHTML = d.flags.map(function (row) {
                        return '<tr><td>' + esc(row.type) + '</td><td>' + esc(row.key) + '</td><td>' + esc(row.created) + '</td></tr>';
                    }).join('');
                }
                var events = qs('[data-events]');
                if (events && d.events) {
                    events.innerHTML = d.events.map(function (row) {
                        return '<tr><td>' + esc(row.created) + '</td><td>' + esc(row.type) + '</td><td>' + esc(row.username) + '</td><td>' + esc(row.ip) + '</td><td>' + esc(row.details) + '</td></tr>';
                    }).join('');
                }
            }).catch(function () { /* leave the last rendered snapshot in place */ });
        }, 60000);
    }

    /* ---------- Orgbit shell interactions ---------- */
    var sideToggle = qs('#sideToggle');
    if (sideToggle) sideToggle.addEventListener('click', function () {
        document.body.classList.toggle(innerWidth <= 900 ? 'sideon' : 'sideoff');
    });

    qsa('[data-drop]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            var drop = btn.nextElementSibling;
            var wasOpen = drop && drop.classList.contains('open');
            qsa('.drop.open').forEach(function (d) { d.classList.remove('open'); });
            if (drop && !wasOpen) drop.classList.add('open');
        });
    });
    addEventListener('click', function () {
        qsa('.drop.open').forEach(function (d) { d.classList.remove('open'); });
    });

    qsa('[data-dialog]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = qs('#' + btn.getAttribute('data-dialog'));
            if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
        });
    });
    qsa('[data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = btn.closest('dialog');
            if (dlg) dlg.close();
        });
    });

    var artStage = qs('.art-stage');
    if (artStage) {
        artStage.addEventListener('pointermove', function (ev) {
            var r = artStage.getBoundingClientRect();
            var x = (ev.clientX - r.left) / r.width - .5;
            var y = (ev.clientY - r.top) / r.height - .5;
            qsa('.fi', artStage).forEach(function (f) {
                var depth = parseInt(f.getAttribute('data-depth'), 10) || 20;
                f.style.setProperty('--px', (x * depth) + 'px');
                f.style.setProperty('--py', (y * depth) + 'px');
            });
        });
        artStage.addEventListener('pointerleave', function () {
            qsa('.fi', artStage).forEach(function (f) {
                f.style.setProperty('--px', '0px');
                f.style.setProperty('--py', '0px');
            });
        });
    }

    qsa('form').forEach(function (form) {
        form.addEventListener('submit', function () {
            var b = qs('button[type="submit"]', form);
            if (b && !b.disabled) b.classList.add('loading');
        });
    });

    /* ---------- landing page ---------- */
    var landingNav = qs('#nav');
    if (landingNav) addEventListener('scroll', function () {
        landingNav.classList.toggle('scrolled', scrollY > 20);
    }, { passive: true });

    var burger = qs('#burger'), landingMenu = qs('#menu');
    if (burger && landingMenu) {
        burger.addEventListener('click', function () {
            var open = landingMenu.classList.toggle('open');
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        landingMenu.addEventListener('click', function (ev) {
            if (ev.target.tagName === 'A') {
                landingMenu.classList.remove('open');
                burger.setAttribute('aria-expanded', 'false');
            }
        });
    }

    qsa('.item button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var item = btn.parentElement;
            var wasOpen = item.classList.contains('open');
            qsa('.item').forEach(function (i) {
                i.classList.remove('open');
                var b = qs('button', i);
                if (b) b.setAttribute('aria-expanded', 'false');
            });
            if (!wasOpen) { item.classList.add('open'); btn.setAttribute('aria-expanded', 'true'); }
        });
    });

    var car = qs('#carousel');
    if (car) {
        var step = function () {
            var review = qs('.review', car);
            return review ? review.offsetWidth + 14 : 360;
        };
        var next = qs('#next'), prev = qs('#prev');
        if (next) next.addEventListener('click', function () { car.scrollBy({ left: step(), behavior: 'smooth' }); });
        if (prev) prev.addEventListener('click', function () { car.scrollBy({ left: -step(), behavior: 'smooth' }); });
    }

    qsa('.spot').forEach(function (card) {
        card.addEventListener('pointermove', function (ev) {
            var r = card.getBoundingClientRect();
            card.style.setProperty('--x', (ev.clientX - r.left) + 'px');
            card.style.setProperty('--y', (ev.clientY - r.top) + 'px');
        });
    });

    var counters = qsa('[data-count]');
    if (counters.length && 'IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (!en.isIntersecting) return;
                var el = en.target, end = parseFloat(el.getAttribute('data-count')) || 0, t0 = performance.now();
                var tick = function (t) {
                    var p = Math.min((t - t0) / 1400, 1);
                    el.textContent = String(Math.round(end * (1 - Math.pow(1 - p, 3))));
                    if (p < 1) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
                io.unobserve(el);
            });
        }, { threshold: .6 });
        counters.forEach(function (c) { io.observe(c); });
    }

    var closeNotice = qs('#closeNotice');
    if (closeNotice) closeNotice.addEventListener('click', function () {
        var n = closeNotice.parentElement;
        if (n) n.remove();
    });
}());
