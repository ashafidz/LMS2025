/*
 * Countdown for the "Masuk sebagai" banner (partials/impersonation-banner).
 * At zero the page reloads; the server ends the session and returns the impersonator.
 */
(function () {
    'use strict';

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function start(el) {
        var expiresAt = parseInt(el.getAttribute('data-expires'), 10) * 1000;
        if (!expiresAt) { return; }

        function tick() {
            var left = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
            el.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
            if (left === 0) {
                window.clearInterval(timer);
                // Small delay so the server clock is surely past the limit
                window.setTimeout(function () { window.location.reload(); }, 1500);
            }
        }

        var timer = window.setInterval(tick, 1000);
        tick();
    }

    document.querySelectorAll('[data-impersonation-banner] [data-expires]').forEach(start);

    var banner = document.querySelector('[data-impersonation-banner][data-blocked-message]');
    if (banner) {
        var blockedMessage = banner.getAttribute('data-blocked-message');
        var showBlockedModal = function () {
            if (typeof window.rsAlert === 'function') {
                window.rsAlert({
                    title: 'Aksi dibatasi',
                    text: blockedMessage,
                    icon: 'warning'
                });
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', showBlockedModal);
        } else {
            showBlockedModal();
        }
    }
})();
