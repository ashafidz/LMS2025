/*
 * Halaman persiapan Assessment: tombol Mulai aktif setelah siswa mencentang tes suara (bila ada part listening).
 * Interaksi tombol putar di tes suara juga membuka izin audio pada iOS Safari tanpa autoplay.
 * Tanpa JS tombol tetap aktif.
 */
(function () {
    'use strict';

    var begin = document.getElementById('rs-assess-begin');
    var check = document.getElementById('rs-sound-test-ok');
    var soundAudio = document.getElementById('rs-sound-test-audio');

    function unlockAudioPermission() {
        var AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            return;
        }
        try {
            var ctx = new AudioCtx();
            if (ctx.state === 'suspended' && typeof ctx.resume === 'function') {
                ctx.resume().catch(function () {});
            }
        } catch (err) {
            // Abaikan jika browser membatasi AudioContext.
        }
    }

    if (soundAudio) {
        soundAudio.addEventListener('play', unlockAudioPermission, { once: true });
    }

    if (!begin || !check || !begin.hasAttribute('data-needs-sound-test')) {
        return;
    }

    function sync() {
        begin.disabled = !check.checked;
    }

    check.addEventListener('change', sync);
    sync();
})();
