/*
 * Halaman persiapan Assessment: tombol Mulai aktif setelah siswa mencentang tes suara (bila ada part listening).
 * Tanpa JS tombol tetap aktif.
 */
(function () {
    'use strict';

    var begin = document.getElementById('rs-assess-begin');
    var check = document.getElementById('rs-sound-test-ok');
    if (!begin || !check || !begin.hasAttribute('data-needs-sound-test')) {
        return;
    }

    function sync() {
        begin.disabled = !check.checked;
    }

    check.addEventListener('change', sync);
    sync();
})();
