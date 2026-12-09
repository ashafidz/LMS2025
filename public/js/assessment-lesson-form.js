/**
 * Form lesson Assessment:
 * - Pilihan "Hasil Writing Tampil" mengikuti jenis (Latihan/Tes Awal = langsung, Ujian = setelah dikoreksi)
 *   sampai instructor memilihnya sendiri.
 * - Saat jenis = Tes Awal (placement): batas pengerjaan dikosongkan/dinonaktifkan, dan input menit part
 *   ditampilkan sesuai profil ujian dengan indikator total 20-30 menit (peringatan non-blokir).
 */
(function () {
    var kinds = document.querySelectorAll('.js-assessment-kind');
    var visibilities = document.querySelectorAll('.js-writing-visibility');
    var profileSelect = document.getElementById('profile_key');
    var maxAttemptsInput = document.getElementById('max_attempts');
    var maxAttemptsNote = document.getElementById('max_attempts_placement_note');
    var placementGroup = document.getElementById('placement-minutes-group');
    var placementFields = document.getElementById('placement-minutes-fields');
    var placementSummary = document.getElementById('placement-minutes-summary');
    var metaEl = document.getElementById('assessment-profiles-meta');

    if (!kinds.length) {
        return;
    }

    var meta = { profiles: {}, minutes: {} };
    if (metaEl) {
        try {
            meta = JSON.parse(metaEl.textContent || '{}');
        } catch (e) {
            meta = { profiles: {}, minutes: {} };
        }
    }
    var minMinutes = typeof meta.minMinutes === 'number' ? meta.minMinutes : 20;
    var maxMinutes = typeof meta.maxMinutes === 'number' ? meta.maxMinutes : 30;
    var rangeText = minMinutes + '-' + maxMinutes;

    var touchedVisibility = false;
    visibilities.forEach(function (input) {
        input.addEventListener('change', function () { touchedVisibility = true; });
    });

    function selectedKind() {
        var found = 'practice';
        kinds.forEach(function (input) {
            if (input.checked) {
                found = input.value;
            }
        });
        return found;
    }

    function updateMinutesSummary() {
        if (!placementSummary || !placementFields) {
            return;
        }
        var inputs = placementFields.querySelectorAll('.js-placement-minute');
        if (!inputs.length) {
            placementSummary.textContent = 'Profil Custom: tambahkan part dan atur menit di halaman Kelola Soal (disarankan total ' + rangeText + ' menit).';
            placementSummary.className = 'form-text text-muted';
            return;
        }
        var total = 0;
        inputs.forEach(function (el) {
            var val = parseInt(el.value, 10);
            if (!isNaN(val) && val > 0) {
                total += val;
            }
        });
        if (total >= minMinutes && total <= maxMinutes) {
            placementSummary.textContent = 'Total durasi: ' + total + ' menit (sesuai saran ' + rangeText + ' menit).';
            placementSummary.className = 'form-text text-success';
        } else {
            placementSummary.textContent = 'Total durasi: ' + total + ' menit (disarankan ' + rangeText + ' menit; peringatan saja, tidak memblokir).';
            placementSummary.className = 'form-text text-warning';
        }
    }

    function renderPlacementParts() {
        if (!placementFields || !profileSelect) {
            return;
        }
        var currentValues = {};
        placementFields.querySelectorAll('.js-placement-minute').forEach(function (el) {
            var match = el.name.match(/^part_minutes\[(.+)\]$/);
            if (match) {
                currentValues[match[1]] = el.value;
            }
        });

        var parts = (meta.profiles && meta.profiles[profileSelect.value]) || [];
        placementFields.innerHTML = '';

        parts.forEach(function (part) {
            var col = document.createElement('div');
            col.className = 'col-md-4 mb-2';

            var label = document.createElement('label');
            label.className = 'small';
            label.setAttribute('for', 'part_minutes_' + part.section);
            label.textContent = part.title;

            var input = document.createElement('input');
            input.type = 'number';
            input.name = 'part_minutes[' + part.section + ']';
            input.id = 'part_minutes_' + part.section;
            input.className = 'form-control form-control-sm js-placement-minute';
            input.min = '1';
            input.max = '600';
            input.placeholder = 'Menit';
            var existing = currentValues[part.section] !== undefined
                ? currentValues[part.section]
                : (meta.minutes && meta.minutes[part.section] != null ? String(meta.minutes[part.section]) : '');
            input.value = existing;
            input.addEventListener('input', updateMinutesSummary);

            col.appendChild(label);
            col.appendChild(input);
            placementFields.appendChild(col);
        });

        updateMinutesSummary();
    }

    function syncKindState(applyVisibilityDefault) {
        var kind = selectedKind();
        var isPlacement = kind === 'placement';

        if (applyVisibilityDefault && !touchedVisibility && visibilities.length) {
            var wanted = kind === 'exam' ? 'after_review' : 'immediate';
            visibilities.forEach(function (v) { v.checked = v.value === wanted; });
        }

        if (maxAttemptsInput) {
            if (isPlacement) {
                maxAttemptsInput.value = '';
                maxAttemptsInput.disabled = true;
            } else {
                maxAttemptsInput.disabled = false;
            }
        }
        if (maxAttemptsNote) {
            maxAttemptsNote.style.display = isPlacement ? '' : 'none';
        }
        if (placementGroup) {
            placementGroup.style.display = isPlacement ? '' : 'none';
            if (isPlacement) {
                updateMinutesSummary();
            }
        }
    }

    kinds.forEach(function (input) {
        input.addEventListener('change', function () {
            if (input.checked) {
                syncKindState(true);
            }
        });
    });

    if (profileSelect) {
        profileSelect.addEventListener('change', renderPlacementParts);
    }

    if (placementFields) {
        placementFields.querySelectorAll('.js-placement-minute').forEach(function (el) {
            el.addEventListener('input', updateMinutesSummary);
        });
    }

    syncKindState(false);
})();
