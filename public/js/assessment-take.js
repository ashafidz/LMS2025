/*
 * Pengerjaan Assessment siswa (Run 8b). Data dari <script id="assessment-data"> (tanpa kunci jawaban).
 *
 * - Server penentu waktu: deadline part dari state server, jam lokal dikoreksi dengan selisih server_now.
 * - Simpan otomatis: debounce 1,5 detik, tiap 20 detik, dan sendBeacon (CSRF di body) saat halaman disembunyikan.
 *   Jawaban yang belum dikonfirmasi server disimpan di localStorage `rs-assess-{attemptId}` dan dikirim ulang saat
 *   halaman dimuat; dihapus setelah submit.
 * - Waktu part habis: simpan, lalu part.finish (ujian: lanjut ke part berikutnya); semua waktu habis: submit.
 * - Jawaban siswa hanya ditulis lewat value/checked/textContent, tidak pernah lewat innerHTML.
 */
(function () {
    'use strict';

    function setSplitTab(bundleEl, tab) {
        if (!bundleEl) {
            return;
        }
        var active = tab === 'questions' ? 'questions' : 'passage';
        bundleEl.setAttribute('data-active-tab', active);
        var tabs = bundleEl.querySelectorAll('[data-split-tab]');
        tabs.forEach(function (btn) {
            var isCurrent = btn.getAttribute('data-split-tab') === active;
            btn.classList.toggle('is-active', isCurrent);
            btn.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
        });
    }

    function setDrawerOpen(navWrap, backdrop, toggleBtn, open) {
        if (navWrap) {
            navWrap.classList.toggle('is-open', !!open);
        }
        if (backdrop) {
            backdrop.hidden = !open;
        }
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    var SILENT_WAV_URI = 'data:audio/wav;base64,UklGRiQAAABXQVZFZm10IBAAAAABAAEARKwAAIhYAQACABAAZGF0YQAAAAA=';

    function primeAudioForIos(audio) {
        if (!audio) {
            return;
        }
        // Sinkron di dalam klik pengguna (tanpa autoplay): putar WAV hening singkat agar iOS Safari
        // mengaktifkan elemen <audio> untuk play() asinkron setelah fetch URL bertanda tangan selesai.
        try {
            audio.src = SILENT_WAV_URI;
            if (typeof audio.play === 'function') {
                var p = audio.play();
                if (p && typeof p.catch === 'function') {
                    p.catch(function () {});
                }
            }
        } catch (err) {
            // Abaikan jika peramban membatasi priming.
        }
    }

    window.RsAssessmentTakeMobile = {
        setSplitTab: setSplitTab,
        setDrawerOpen: setDrawerOpen,
        primeAudioForIos: primeAudioForIos
    };

    var root = document.getElementById('assessment-take');
    var dataEl = document.getElementById('assessment-data');
    if (!root || !dataEl) {
        return;
    }

    var data = JSON.parse(dataEl.textContent);
    var isExam = data.kind === 'exam';
    var storageKey = 'rs-assess-' + data.attempt_id;
    var DEBOUNCE_MS = 1500;
    var INTERVAL_MS = 20000;
    var LOW_TIME_MS = 5 * 60 * 1000;
    var REJECT_TEXT = {
        locked: 'part sudah ditutup',
        expired: 'waktu part sudah habis',
        not_entered: 'part belum dibuka'
    };

    var ui = {
        timer: document.getElementById('rs-at-timer'),
        save: document.getElementById('rs-at-save'),
        message: document.getElementById('rs-at-message'),
        navWrap: document.getElementById('rs-at-nav-wrap'),
        nav: document.getElementById('rs-at-nav'),
        navMobileBar: document.getElementById('rs-at-nav-mobile-bar'),
        navToggle: document.getElementById('rs-at-nav-toggle'),
        navClose: document.getElementById('rs-at-nav-close'),
        navBackdrop: document.getElementById('rs-at-nav-backdrop'),
        navProgress: document.getElementById('rs-at-nav-progress'),
        overview: document.getElementById('rs-at-overview'),
        partTitle: document.getElementById('rs-at-part-title'),
        finishBtn: document.getElementById('rs-at-finish-part'),
        submitBtn: document.getElementById('rs-at-submit'),
        overviewBtn: document.getElementById('rs-at-overview-btn')
    };

    var state = data.state;
    var offset = 0;
    var partById = {};
    var partOrder = [];
    var itemPart = {};
    var itemEls = {};
    var responses = data.responses || {};
    var visiblePartId = null;
    var finished = false;
    var busy = false;
    var timeUpDone = {};
    var debounceTimer = null;
    var inflight = null;

    data.parts.forEach(function (part) {
        partById[part.id] = part;
        partOrder.push(part.id);
        part.bundles.forEach(function (bundle) {
            bundle.items.forEach(function (item) {
                itemPart[item.id] = part.id;
            });
        });
    });
    root.querySelectorAll('[data-item-id]').forEach(function (el) {
        itemEls[el.getAttribute('data-item-id')] = el;
    });

    // ---------- Jam server ----------

    function syncClock(serverMs) {
        if (typeof serverMs === 'number' && !isNaN(serverMs)) {
            offset = serverMs - Date.now();
        }
    }

    function serverNow() {
        return Date.now() + offset;
    }

    syncClock(state.server_now_ms);

    // ---------- Cadangan lokal ----------

    function readLocal() {
        try {
            return JSON.parse(window.localStorage.getItem(storageKey)) || {};
        } catch (e) {
            return {};
        }
    }

    var local = readLocal();
    var pending = {};
    var flags = local.flags || {};
    Object.keys(local.pending || {}).forEach(function (id) {
        // Butir yang tidak ada lagi di assessment ini akan membuat server menolak seluruh request (422).
        if (itemEls[id]) {
            pending[id] = local.pending[id];
        }
    });

    function writeLocal() {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify({ pending: pending, flags: flags }));
        } catch (e) {
            // Penyimpanan lokal tidak tersedia (mode privat): simpan server tetap jalan.
        }
    }

    function clearLocal() {
        try {
            window.localStorage.removeItem(storageKey);
        } catch (e) {
            // abaikan
        }
    }

    // ---------- Permintaan ----------

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function request(method, url, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body === undefined ? undefined : JSON.stringify(body)
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                return { status: res.status, body: json || {} };
            });
        });
    }

    function goTo(url) {
        finished = true;
        clearLocal();
        window.location.assign(url);
    }

    // ---------- Pesan ----------

    function showMessage(text, kind) {
        ui.message.className = 'alert alert-' + (kind || 'warning');
        ui.message.textContent = text;
        ui.message.hidden = !text;
    }

    function setSave(text, isError) {
        ui.save.textContent = text;
        ui.save.classList.toggle('is-error', !!isError);
    }

    function clockText(date) {
        var d = new Date(date);
        return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    }

    // ---------- Nilai jawaban ----------

    function inputsOf(itemEl) {
        return itemEl.querySelectorAll('[data-answer]');
    }

    function getValue(itemEl) {
        var mechanism = itemEl.getAttribute('data-mechanism');
        var inputs = inputsOf(itemEl);
        if (mechanism === 'choice') {
            var picked = itemEl.querySelector('[data-answer]:checked');
            return picked ? picked.value : null;
        }
        if (mechanism === 'multi_pick') {
            var values = [];
            inputs.forEach(function (input) {
                if (input.checked) {
                    values.push(input.value);
                }
            });
            return values.length ? values.sort() : null;
        }
        if (mechanism === 'letters' && window.RsAssessmentMechanisms) {
            return window.RsAssessmentMechanisms.readLettersValue(itemEl);
        }
        if (mechanism === 'order' && window.RsAssessmentMechanisms) {
            return window.RsAssessmentMechanisms.readOrderValue(itemEl);
        }
        var value = inputs.length ? inputs[0].value : '';
        return value.trim() === '' ? null : value;
    }

    function setValue(itemEl, value) {
        var mechanism = itemEl.getAttribute('data-mechanism');
        var inputs = inputsOf(itemEl);
        if (mechanism === 'choice' || mechanism === 'multi_pick') {
            var chosen = Array.isArray(value) ? value : (value === null || value === undefined ? [] : [value]);
            inputs.forEach(function (input) {
                input.checked = chosen.indexOf(input.value) !== -1;
            });
            return;
        }
        if (mechanism === 'letters' && window.RsAssessmentMechanisms) {
            window.RsAssessmentMechanisms.writeLettersValue(itemEl, value);
            return;
        }
        if (mechanism === 'order' && window.RsAssessmentMechanisms) {
            window.RsAssessmentMechanisms.writeOrderValue(itemEl, value);
            return;
        }
        if (inputs.length) {
            inputs[0].value = value === null || value === undefined ? '' : String(value);
        }
    }

    function isAnswered(value) {
        return value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && value.length === 0);
    }

    function sameValue(a, b) {
        return JSON.stringify(a === undefined ? null : a) === JSON.stringify(b === undefined ? null : b);
    }

    function wordCount(text) {
        var clean = String(text || '').replace(/[\s.,;:!?]+$/, '').trim();
        return clean === '' ? 0 : clean.split(/\s+/).length;
    }

    // Sama dengan App\Services\Writing\RuleChecker::countWords: pisah spasi, kata strip = 1 kata.
    function writingWordCount(text) {
        var clean = String(text || '').trim();
        return clean === '' ? 0 : clean.split(/\s+/).length;
    }

    function updateWordCount(itemEl) {
        var writingCounter = itemEl.querySelector('[data-writing-word-count]');
        if (writingCounter) {
            var input = inputsOf(itemEl)[0];
            var wCount = writingWordCount(input ? input.value : '');
            var minWords = parseInt(itemEl.getAttribute('data-min-words'), 10);
            if (minWords && !isNaN(minWords)) {
                writingCounter.textContent = wCount + ' / ' + minWords + ' kata (minimal ' + minWords + ' kata)';
                writingCounter.classList.toggle('text-success', wCount >= minWords);
                writingCounter.classList.toggle('text-muted', wCount < minWords);
            } else {
                writingCounter.textContent = wCount + ' kata';
            }
            return;
        }
        var counter = itemEl.querySelector('[data-word-count]');
        if (!counter) {
            return;
        }
        var max = parseInt(itemEl.getAttribute('data-max-words'), 10);
        if (!max || isNaN(max)) {
            counter.hidden = true;
            return;
        }
        var count = wordCount(inputsOf(itemEl)[0].value);
        counter.textContent = count + '/' + max + ' kata';
        if (itemEl.classList.contains('rs-at__gap')) {
            counter.hidden = count <= max;
            counter.classList.add('text-danger');
            counter.classList.remove('text-muted');
        } else {
            counter.classList.toggle('text-danger', count > max);
            counter.classList.toggle('text-muted', count <= max);
        }
    }

    // ---------- Navigasi nomor ----------

    function navButton(id) {
        return ui.nav.querySelector('[data-nav-item="' + id + '"]');
    }

    function updatePin(id) {
        var pin = root.querySelector('[data-pin-for="' + id + '"]');
        if (!pin || !itemEls[id]) {
            return;
        }
        pin.classList.toggle('is-answered', isAnswered(getValue(itemEls[id])));
    }

    function updateNavProgress() {
        if (!ui.navProgress) {
            return;
        }
        var buttons = ui.nav.querySelectorAll('[data-nav-item]');
        var answered = 0;
        buttons.forEach(function (btn) {
            if (btn.classList.contains('is-answered')) {
                answered += 1;
            }
        });
        ui.navProgress.textContent = answered + '/' + buttons.length;
    }

    function updateNav(id) {
        updatePin(id);
        var button = navButton(id);
        if (!button) {
            return;
        }
        var answered = isAnswered(getValue(itemEls[id]));
        button.classList.toggle('is-answered', answered);
        button.classList.toggle('is-flagged', !!flags[id]);
        var status = (answered ? 'terjawab' : 'belum dijawab') + (flags[id] ? ', ditandai' : '');
        button.setAttribute('aria-label', 'Nomor ' + itemEls[id].getAttribute('data-number') + ', ' + status);
        updateNavProgress();
    }

    function buildNav(partId) {
        ui.nav.textContent = '';
        partById[partId].bundles.forEach(function (bundle) {
            bundle.items.forEach(function (item) {
                var button = document.createElement('button');
                button.type = 'button';
                button.setAttribute('data-nav-item', item.id);
                button.textContent = itemEls[item.id].getAttribute('data-number');
                ui.nav.appendChild(button);
                updateNav(item.id);
            });
        });
        ui.navWrap.hidden = false;
        if (ui.navMobileBar) {
            ui.navMobileBar.hidden = false;
        }
        updateNavProgress();
    }

    function toggleDrawer(open) {
        setDrawerOpen(ui.navWrap, ui.navBackdrop, ui.navToggle, open);
    }

    ui.nav.addEventListener('click', function (e) {
        var button = e.target.closest('[data-nav-item]');
        if (!button) {
            return;
        }
        var itemEl = itemEls[button.getAttribute('data-nav-item')];
        var splitBundle = itemEl.closest('.rs-at__bundle--split');
        if (splitBundle) {
            setSplitTab(splitBundle, 'questions');
        }
        toggleDrawer(false);
        itemEl.scrollIntoView({ block: 'center' });
        var first = itemEl.querySelector('[data-answer]');
        if (first && !first.disabled) {
            first.focus({ preventScroll: true });
        }
    });

    if (ui.navToggle) {
        ui.navToggle.addEventListener('click', function () {
            var isOpen = ui.navWrap.classList.contains('is-open');
            toggleDrawer(!isOpen);
        });
    }
    if (ui.navClose) {
        ui.navClose.addEventListener('click', function () {
            toggleDrawer(false);
        });
    }
    if (ui.navBackdrop) {
        ui.navBackdrop.addEventListener('click', function () {
            toggleDrawer(false);
        });
    }

    root.addEventListener('click', function (e) {
        var tabBtn = e.target.closest('[data-split-tab]');
        if (!tabBtn) {
            return;
        }
        setSplitTab(tabBtn.closest('.rs-at__bundle--split'), tabBtn.getAttribute('data-split-tab'));
    });

    root.addEventListener('click', function (e) {
        var pin = e.target.closest('[data-pin-for]');
        if (!pin) {
            return;
        }
        var itemEl = itemEls[pin.getAttribute('data-pin-for')];
        if (!itemEl) {
            return;
        }
        itemEl.scrollIntoView({ block: 'center' });
        var first = itemEl.querySelector('[data-answer]');
        if (first && !first.disabled) {
            first.focus({ preventScroll: true });
        }
    });

    root.addEventListener('focusin', function (e) {
        var itemEl = e.target.closest('[data-item-id]');
        if (!itemEl) {
            return;
        }
        var pin = root.querySelector('[data-pin-for="' + itemEl.getAttribute('data-item-id') + '"]');
        if (pin) {
            pin.classList.add('is-active');
        }
    });

    root.addEventListener('focusout', function (e) {
        var itemEl = e.target.closest('[data-item-id]');
        if (!itemEl) {
            return;
        }
        var pin = root.querySelector('[data-pin-for="' + itemEl.getAttribute('data-item-id') + '"]');
        if (pin) {
            pin.classList.remove('is-active');
        }
    });

    function setFlag(id, on) {
        if (on) {
            flags[id] = true;
        } else {
            delete flags[id];
        }
        var button = itemEls[id].querySelector('[data-flag]');
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
        if (button.getAttribute('data-flag-compact') === '1') {
            button.setAttribute('title', on ? 'Ditandai' : 'Tandai');
            button.classList.toggle('is-flagged', !!on);
        } else {
            button.textContent = on ? 'Ditandai' : 'Tandai';
        }
        updateNav(id);
    }

    // ---------- Simpan otomatis ----------

    function scheduleSave() {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(flush, DEBOUNCE_MS);
    }

    function hasPending() {
        return Object.keys(pending).length > 0;
    }

    function flush() {
        window.clearTimeout(debounceTimer);
        if (finished) {
            return Promise.resolve();
        }
        if (inflight) {
            return inflight.then(function () {
                return hasPending() ? flush() : null;
            });
        }
        var ids = Object.keys(pending).slice(0, 200);
        if (!ids.length) {
            return Promise.resolve();
        }

        var batch = {};
        ids.forEach(function (id) {
            batch[id] = pending[id];
        });
        setSave('Menyimpan...');

        inflight = request('PATCH', data.answers_url, { answers: batch })
            .then(function (res) {
                handleSaved(res, batch);
            }, function () {
                setSave('Gagal menyimpan, koneksi terputus. Mencoba lagi...', true);
            })
            .then(function () {
                inflight = null;
            });

        return inflight;
    }

    function handleSaved(res, batch) {
        var body = res.body;
        if (body.server_now) {
            syncClock(Date.parse(body.server_now));
        }

        if (res.status === 409 && body.redirect) {
            showMessage('Assessment ini sudah dikirim. Membuka hasil...', 'info');
            goTo(body.redirect);
            return;
        }

        if (res.status === 200 || (res.status === 409 && body.rejected)) {
            (body.saved || []).forEach(function (id) {
                id = String(id);
                responses[id] = batch[id];
                if (sameValue(pending[id], batch[id])) {
                    delete pending[id];
                }
            });

            var rejected = Object.keys(body.rejected || {});
            if (rejected.length) {
                var numbers = [];
                var reasons = {};
                rejected.forEach(function (id) {
                    delete pending[id];
                    markRejected(id);
                    numbers.push(itemEls[id] ? itemEls[id].getAttribute('data-number') : id);
                    reasons[REJECT_TEXT[body.rejected[id]] || 'ditolak server'] = true;
                });
                showMessage('Jawaban nomor ' + numbers.join(', ') + ' tidak tersimpan: ' + Object.keys(reasons).join(', ') + '.');
                setSave('Sebagian jawaban tidak tersimpan.', true);
            } else {
                setSave('Tersimpan ' + clockText(serverNow()));
            }
            writeLocal();
            return;
        }

        if (res.status === 422) {
            // Format salah atau butir asing: kirim ulang hanya akan ditolak lagi.
            Object.keys(batch).forEach(function (id) {
                delete pending[id];
            });
            writeLocal();
            showMessage((body.message || 'Jawaban tidak valid.') + ' Muat ulang halaman lalu periksa jawaban Anda.', 'danger');
            setSave('Jawaban ditolak server.', true);
            return;
        }

        if (res.status === 419) {
            setSave('Sesi berakhir. Muat ulang halaman; jawaban Anda tersimpan di perangkat ini.', true);
            return;
        }

        if (res.status === 401 || res.status === 403) {
            setSave('Akses ditolak. Muat ulang halaman.', true);
            return;
        }

        setSave('Gagal menyimpan (' + res.status + '). Mencoba lagi...', true);
    }

    function markRejected(id) {
        var itemEl = itemEls[id];
        if (!itemEl) {
            return;
        }
        itemEl.classList.add('is-rejected');
        inputsOf(itemEl).forEach(function (input) {
            input.disabled = true;
        });
        if (window.RsAssessmentMechanisms && window.RsAssessmentMechanisms.disableOrder) {
            window.RsAssessmentMechanisms.disableOrder(itemEl);
        }
        if (Object.prototype.hasOwnProperty.call(responses, id)) {
            setValue(itemEl, responses[id]);
            updateNav(id);
        }
    }

    function sendBeacon() {
        if (finished || !hasPending() || !navigator.sendBeacon) {
            return;
        }
        var form = new FormData();
        form.append('_token', csrfToken());
        form.append('_method', 'PATCH');
        Object.keys(pending).slice(0, 200).forEach(function (id) {
            var value = pending[id];
            if (Array.isArray(value) && value.length) {
                value.forEach(function (v) {
                    form.append('answers[' + id + '][]', v);
                });
            } else {
                // Kosong dikirim '' dan menjadi null di server.
                form.append('answers[' + id + ']', Array.isArray(value) || value === null ? '' : value);
            }
        });
        // Jawaban tetap di localStorage sampai server mengonfirmasi lewat simpan biasa.
        navigator.sendBeacon(data.answers_url, form);
    }

    // Deteksi pindah tab (hanya bila assessment.tab_detection: server mengirim tab_violation_url).
    // Beacon karena halaman sedang disembunyikan; server mengabaikan attempt yang sudah dikirim.
    var tabLeft = false;

    function reportTabLeave() {
        if (!data.tab_violation_url || finished || !navigator.sendBeacon) {
            return;
        }
        var form = new FormData();
        form.append('_token', csrfToken());
        navigator.sendBeacon(data.tab_violation_url, form);
        tabLeft = true;
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            sendBeacon();
            reportTabLeave();
        } else if (tabLeft && !finished) {
            tabLeft = false;
            showMessage('Anda meninggalkan halaman Assessment. Perpindahan tab ini dicatat.', 'warning');
        }
    });
    window.addEventListener('pagehide', sendBeacon);
    window.setInterval(function () {
        if (hasPending()) {
            flush();
        }
    }, INTERVAL_MS);

    // ---------- Input ----------

    function recordItemChange(itemEl) {
        if (!itemEl || finished) {
            return;
        }
        var id = itemEl.getAttribute('data-item-id');
        var value = getValue(itemEl);
        if (sameValue(value, pending.hasOwnProperty(id) ? pending[id] : responses[id]) && !pending.hasOwnProperty(id)) {
            updateWordCount(itemEl);
            return;
        }
        pending[id] = value;
        writeLocal();
        updateWordCount(itemEl);
        updateNav(id);
        setSave('Belum tersimpan...');
        scheduleSave();
    }

    function onAnswer(e) {
        var itemEl = e.target.closest('[data-item-id]');
        if (!itemEl || !e.target.hasAttribute('data-answer') || finished) {
            return;
        }

        if (itemEl.getAttribute('data-mechanism') === 'multi_pick' && e.target.checked) {
            var choose = parseInt(itemEl.getAttribute('data-choose'), 10) || 1;
            if (itemEl.querySelectorAll('[data-answer]:checked').length > choose) {
                e.target.checked = false;
                showMessage('Nomor ' + itemEl.getAttribute('data-number') + ': pilih paling banyak ' + choose + ' jawaban.');
                return;
            }
        }

        recordItemChange(itemEl);
    }

    if (window.RsAssessmentMechanisms) {
        window.RsAssessmentMechanisms.bindLetters(root, recordItemChange);
        window.RsAssessmentMechanisms.initOrder(root, recordItemChange);
    }

    root.addEventListener('input', onAnswer);
    root.addEventListener('change', function (e) {
        // Radio, checkbox, dan select hanya memicu change di sebagian browser.
        if (e.target.type === 'radio' || e.target.type === 'checkbox' || e.target.tagName === 'SELECT') {
            onAnswer(e);
        }
    });

    root.addEventListener('click', function (e) {
        var flag = e.target.closest('[data-flag]');
        if (flag) {
            var id = flag.closest('[data-item-id]').getAttribute('data-item-id');
            setFlag(id, !flags[id]);
            writeLocal();
            return;
        }
        var enter = e.target.closest('[data-enter-part]');
        if (enter) {
            enterPart(parseInt(enter.getAttribute('data-enter-part'), 10), true);
            return;
        }
        if (e.target.closest('[data-finish-part-bottom]')) {
            finishPart();
        }
    });

    // ---------- State dan part ----------

    function deadlineOf(partId) {
        var map = state.part_deadlines || {};
        return Object.prototype.hasOwnProperty.call(map, partId) ? map[partId] : undefined;
    }

    function effectiveDeadlineOf(partId) {
        var map = state.effective_deadlines || state.part_deadlines || {};
        return Object.prototype.hasOwnProperty.call(map, partId) ? map[partId] : undefined;
    }

    function isLocked(partId) {
        return (state.locked_part_ids || []).indexOf(partId) !== -1;
    }

    function isPast(deadline) {
        return deadline !== null && deadline !== undefined && Date.parse(deadline) <= serverNow();
    }

    function partSection(partId) {
        return root.querySelector('[data-part-id="' + partId + '"]');
    }

    function disablePart(partId) {
        var section = partSection(partId);
        section.querySelectorAll('[data-answer], [data-audio-play]').forEach(function (el) {
            el.disabled = true;
        });
        if (window.RsAssessmentMechanisms && window.RsAssessmentMechanisms.disableOrder) {
            window.RsAssessmentMechanisms.disableOrder(section);
        }
        section.querySelectorAll('audio').forEach(function (audio) {
            audio.pause();
        });
        var bottom = section.querySelector('[data-finish-part-bottom]');
        if (bottom) {
            bottom.hidden = true;
        }
    }

    function applyState(next) {
        state = next;
        syncClock(next.server_now_ms);
        (state.locked_part_ids || []).forEach(disablePart);
    }

    /** Semua part ditutup atau lewat waktu (deadline berlaku). Part tanpa batas yang masih terbuka = belum habis. */
    function allTimeOver() {
        return partOrder.every(function (partId) {
            return isLocked(partId) || isPast(effectiveDeadlineOf(partId));
        });
    }

    function handleError(res, fallback) {
        if (res.body.redirect) {
            goTo(res.body.redirect);
            return;
        }
        showMessage(res.body.message || fallback, 'danger');
    }

    function showOverview() {
        visiblePartId = null;
        partOrder.forEach(function (partId) {
            partSection(partId).hidden = true;
        });
        ui.navWrap.hidden = true;
        toggleDrawer(false);
        if (ui.navMobileBar) {
            ui.navMobileBar.hidden = true;
        }
        ui.finishBtn.hidden = true;
        if (ui.overviewBtn) {
            ui.overviewBtn.hidden = true;
        }
        ui.partTitle.textContent = 'Daftar part';
        ui.overview.hidden = false;

        var nextExamPart = partOrder.filter(function (partId) { return !isLocked(partId); })[0];
        partOrder.forEach(function (partId) {
            var row = ui.overview.querySelector('[data-overview-part="' + partId + '"]');
            var status = row.querySelector('[data-part-status]');
            var button = row.querySelector('[data-enter-part]');
            var entered = deadlineOf(partId) !== undefined;
            var deadline = effectiveDeadlineOf(partId);
            var text;
            var canEnter = true;

            if (isLocked(partId)) {
                text = 'Ditutup';
                canEnter = false;
            } else if (isPast(deadline)) {
                text = 'Waktu habis';
                canEnter = false;
            } else if (entered) {
                text = deadline ? 'Berjalan, berakhir ' + clockText(Date.parse(deadline)) : 'Berjalan';
            } else if (isExam && partId !== nextExamPart) {
                text = 'Menunggu part sebelumnya';
                canEnter = false;
            } else {
                text = deadline ? 'Paling lambat berakhir ' + clockText(Date.parse(deadline)) : 'Belum dimulai';
            }

            status.textContent = text;
            button.hidden = !canEnter;
            button.textContent = entered ? 'Lanjutkan' : 'Mulai';
        });
        tick();
    }

    function showPart(partId) {
        visiblePartId = partId;
        ui.overview.hidden = true;
        partOrder.forEach(function (id) {
            partSection(id).hidden = id !== partId;
        });
        ui.partTitle.textContent = partSection(partId).getAttribute('data-part-title');
        ui.finishBtn.hidden = false;
        if (ui.overviewBtn) {
            ui.overviewBtn.hidden = false;
        }
        buildNav(partId);
        tick();
        window.scrollTo(0, 0);
    }

    /** Dialog situs (public/js/rs-dialog.js, dimuat layout); tanpa dialog bawaan browser. */
    function confirmDialog(opts) {
        return window.rsConfirm(opts);
    }

    function enterPart(partId, ask) {
        if (busy || finished) {
            return Promise.resolve();
        }
        var closesOthers = isExam && partOrder.some(function (id) {
            return id !== partId && partOrder.indexOf(id) < partOrder.indexOf(partId) && !isLocked(id);
        });
        var question = ask && isExam && deadlineOf(partId) === undefined
            ? confirmDialog({
                title: 'Mulai part ini?',
                text: (closesOthers ? 'Part sebelumnya akan ditutup. ' : '') + 'Waktu part langsung berjalan dan part yang sudah selesai tidak bisa dibuka lagi.',
                confirmText: 'Ya, mulai'
            })
            : Promise.resolve(true);

        return question.then(function (ok) {
            if (!ok) {
                return null;
            }
            busy = true;
            return flush()
                .then(function () { return request('POST', partById[partId].enter_url); })
                .then(function (res) {
                    if (res.status !== 200) {
                        handleError(res, 'Part tidak bisa dibuka.');
                        return;
                    }
                    applyState(res.body);
                    showMessage('');
                    showPart(partId);
                }, function () {
                    showMessage('Gagal membuka part. Periksa koneksi lalu coba lagi.', 'danger');
                })
                .then(function () { busy = false; });
        });
    }

    function finishPart() {
        var partId = visiblePartId;
        if (partId === null || busy || finished) {
            return;
        }
        var question = isExam
            ? confirmDialog({
                title: 'Selesai part ini?',
                text: 'Part yang sudah selesai ditutup dan tidak bisa dibuka lagi.',
                confirmText: 'Ya, selesai',
                danger: true
            })
            : Promise.resolve(true);

        question.then(function (ok) {
            if (ok) {
                closePart(partId, false);
            }
        });
    }

    /** Simpan, lalu part.finish. Ujian: lanjut ke part berikutnya; tanpa part berikutnya = kirim. */
    function closePart(partId, timeUp) {
        busy = true;
        return flush()
            .then(function () { return request('POST', partById[partId].finish_url); })
            .then(function (res) {
                busy = false;
                if (res.status !== 200) {
                    handleError(res, 'Part tidak bisa diselesaikan.');
                    return null;
                }
                applyState(res.body);

                if (timeUp) {
                    disablePart(partId);
                }
                if (allTimeOver() || (isExam && !res.body.next_part_id)) {
                    return submit(timeUp ? 'Waktu habis. Jawaban dikirim otomatis...' : 'Mengirim jawaban...');
                }
                if (isExam && timeUp) {
                    // Tanpa jeda antar part: part berikutnya langsung dibuka.
                    return enterPart(res.body.next_part_id, false);
                }
                showOverview();
                return null;
            }, function () {
                busy = false;
                showMessage('Gagal menutup part. Periksa koneksi; server tetap menutup part saat waktunya habis.', 'danger');
            });
    }

    // ---------- Kirim ----------

    function unansweredCount() {
        return Object.keys(itemEls).filter(function (id) {
            return !isAnswered(getValue(itemEls[id]));
        }).length;
    }

    function flaggedCount() {
        return Object.keys(itemEls).filter(function (id) {
            return !!flags[id];
        }).length;
    }

    function submit(note) {
        if (finished) {
            return Promise.resolve();
        }
        busy = true;
        ui.submitBtn.disabled = true;
        showMessage(note, 'info');
        return flush()
            .then(function () { return request('POST', data.submit_url); })
            .then(function (res) {
                if (res.status === 200 && res.body.redirect) {
                    goTo(res.body.redirect);
                    return;
                }
                busy = false;
                ui.submitBtn.disabled = false;
                handleError(res, 'Jawaban gagal dikirim. Coba lagi.');
            }, function () {
                busy = false;
                ui.submitBtn.disabled = false;
                showMessage('Jawaban gagal dikirim karena koneksi terputus. Coba lagi.', 'danger');
            });
    }

    ui.submitBtn.addEventListener('click', function () {
        if (busy || finished) {
            return;
        }
        var left = unansweredCount();
        var flagged = flaggedCount();
        var notes = [];
        if (left) {
            notes.push('Masih ada ' + left + ' soal belum dijawab.');
        }
        if (flagged) {
            notes.push('Ada ' + flagged + ' soal yang masih ditandai.');
        }
        notes.push('Setelah dikirim, jawaban tidak bisa diubah. Yakin ingin melanjutkan?');
        confirmDialog({
            title: 'Kirim jawaban?',
            text: notes.join(' '),
            confirmText: 'Ya, kirim',
            danger: flagged > 0 || left > 0
        }).then(function (ok) {
            if (ok) {
                submit('Mengirim jawaban...');
            }
        });
    });
    ui.finishBtn.addEventListener('click', finishPart);
    if (ui.overviewBtn) {
        ui.overviewBtn.addEventListener('click', function () {
            flush();
            showOverview();
        });
    }

    // ---------- Timer ----------

    function formatRemaining(ms) {
        var total = Math.max(0, Math.ceil(ms / 1000));
        var h = Math.floor(total / 3600);
        var m = Math.floor((total % 3600) / 60);
        var s = total % 60;
        var mm = (h ? ('0' + m).slice(-2) : String(m));
        return (h ? h + ':' : '') + mm + ':' + ('0' + s).slice(-2);
    }

    function tick() {
        if (finished) {
            return;
        }

        var deadline = visiblePartId !== null ? deadlineOf(visiblePartId) : null;
        if (visiblePartId === null && isExam) {
            // Ujian tanpa jeda: tampilkan waktu part berikutnya yang sudah berjalan.
            var next = partOrder.filter(function (id) { return !isLocked(id); })[0];
            deadline = next !== undefined ? effectiveDeadlineOf(next) : null;
        }

        if (deadline) {
            var remaining = Date.parse(deadline) - serverNow();
            ui.timer.hidden = false;
            ui.timer.textContent = formatRemaining(remaining);
            ui.timer.classList.toggle('is-low', remaining < LOW_TIME_MS);
        } else {
            ui.timer.hidden = visiblePartId === null;
            ui.timer.textContent = 'Tanpa batas waktu';
            ui.timer.classList.remove('is-low');
        }

        if (busy) {
            return;
        }
        if (allTimeOver()) {
            submit('Waktu habis. Jawaban dikirim otomatis...');
            return;
        }
        if (visiblePartId !== null && isPast(deadlineOf(visiblePartId)) && !timeUpDone[visiblePartId]) {
            timeUpDone[visiblePartId] = true;
            disablePart(visiblePartId);
            showMessage('Waktu part ini habis. Jawaban terakhir disimpan.', 'warning');
            closePart(visiblePartId, true);
        }
    }

    // ---------- Audio ----------

    function setupAudio(box) {
        var button = box.querySelector('[data-audio-play]');
        var audio = box.querySelector('[data-audio-el]');
        var status = box.querySelector('[data-audio-status]');
        var url = null;
        var expiresAt = 0;
        var lastTime = 0;
        var ended = false;
        var retried = false;

        if (isExam && box.getAttribute('data-played') === '1') {
            button.disabled = true;
            status.textContent = 'Audio sudah diputar.';
            return;
        }

        function play() {
            return audio.play().then(function () {
                button.hidden = !isExam ? true : button.hidden;
                button.disabled = true;
                status.textContent = isExam ? 'Audio sedang diputar. Audio hanya diputar satu kali.' : '';
            }, function () {
                // Peramban menolak memutar (mis. izin autoplay). URL masih berlaku, jadi siswa cukup klik lagi.
                button.disabled = false;
                button.textContent = 'Lanjutkan audio';
                status.textContent = 'Klik untuk memutar audio.';
            });
        }

        button.addEventListener('click', function () {
            if (ended) {
                return;
            }
            if (url && serverNow() < expiresAt) {
                play();
                return;
            }
            primeAudioForIos(audio);
            button.disabled = true;
            status.textContent = 'Memuat audio...';
            request('POST', box.getAttribute('data-start-url')).then(function (res) {
                if (res.status !== 200) {
                    if (res.body.redirect) {
                        goTo(res.body.redirect);
                        return;
                    }
                    status.textContent = res.body.message || 'Audio tidak bisa diputar.';
                    button.disabled = isExam;
                    return;
                }
                url = res.body.url;
                expiresAt = Date.parse(res.body.expires_at);
                audio.src = url;
                if (!isExam) {
                    audio.controls = true;
                }
                play();
            }, function () {
                status.textContent = 'Gagal memuat audio. Periksa koneksi lalu coba lagi.';
                button.disabled = false;
            });
        });

        audio.addEventListener('timeupdate', function () {
            lastTime = audio.currentTime;
        });
        audio.addEventListener('ended', function () {
            if (!url) {
                return;
            }
            if (isExam) {
                ended = true;
                button.disabled = true;
                status.textContent = 'Audio selesai.';
            }
        });
        audio.addEventListener('error', function () {
            if (!url) {
                return;
            }
            if (!retried && serverNow() < expiresAt) {
                // Koneksi putus di tengah: muat ulang URL yang sama dan lanjut dari posisi terakhir.
                retried = true;
                audio.src = url;
                audio.addEventListener('loadedmetadata', function resume() {
                    audio.removeEventListener('loadedmetadata', resume);
                    audio.currentTime = lastTime;
                    play();
                });
                return;
            }
            if (isExam) {
                status.textContent = 'Audio terputus dan tidak bisa diputar ulang.';
                return;
            }
            // Latihan: minta URL baru.
            url = null;
            retried = false;
            audio.controls = false;
            button.hidden = false;
            button.disabled = false;
            button.textContent = 'Putar audio';
            status.textContent = 'Audio terputus. Klik Putar audio untuk memuat ulang.';
        });
    }

    root.querySelectorAll('[data-audio-bundle], [data-audio-part]').forEach(setupAudio);

    // ---------- Mulai ----------

    Object.keys(itemEls).forEach(function (id) {
        var itemEl = itemEls[id];
        var value = pending.hasOwnProperty(id) ? pending[id] : responses[id];
        if (value !== undefined) {
            setValue(itemEl, value);
        }
        updateWordCount(itemEl);
        updatePin(id);
        if (flags[id]) {
            setFlag(id, true);
        }
    });
    (state.locked_part_ids || []).forEach(disablePart);

    if (hasPending()) {
        // Jawaban lokal yang belum dikonfirmasi server (lebih baru dari server) dikirim ulang.
        setSave('Mengirim ulang jawaban yang belum tersimpan...');
        flush();
    }

    var current = state.current_part_id;
    if (current !== null && partById[current] && !isLocked(current)) {
        showPart(current);
    } else {
        showOverview();
    }
    window.setInterval(tick, 1000);
})();
