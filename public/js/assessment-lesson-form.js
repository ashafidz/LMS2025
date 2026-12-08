/**
 * Form lesson Assessment: pilihan "Hasil Writing Tampil" mengikuti jenis (Latihan = langsung,
 * Ujian = setelah dikoreksi) sampai instructor memilihnya sendiri.
 */
(function () {
    var kinds = document.querySelectorAll('.js-assessment-kind');
    var visibilities = document.querySelectorAll('.js-writing-visibility');
    if (!kinds.length || !visibilities.length) {
        return;
    }

    var touched = false;
    visibilities.forEach(function (input) {
        input.addEventListener('change', function () { touched = true; });
    });

    kinds.forEach(function (input) {
        input.addEventListener('change', function () {
            if (touched || !input.checked) {
                return;
            }
            var wanted = input.value === 'exam' ? 'after_review' : 'immediate';
            visibilities.forEach(function (v) { v.checked = v.value === wanted; });
        });
    });
})();
