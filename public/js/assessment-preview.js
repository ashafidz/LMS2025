/**
 * Pratinjau soal Assessment untuk instructor (Run 9b). Panel dirender server
 * (instructor/assessments/preview/_panel.blade.php, memakai partial soal siswa) lalu diberi perilaku di sini:
 * - mode Ujian/Latihan (hanya keterangan audio; di pratinjau audio selalu bisa diputar ulang);
 * - "Nilai jawaban coba": jawaban dikirim ke endpoint pratinjau, dinilai Grader, tidak disimpan;
 * - "Tampilkan kunci".
 * Modal: tombol [data-preview-open="<url GET>"] membuka <dialog> berisi panel dari server.
 * Editor bundle: tab Pratinjau mengirim data form yang belum disimpan (lihat mountEditor).
 * Jawaban instructor hanya dibaca dari input (value/checked), tidak pernah ditulis sebagai HTML.
 */
(function () {
    'use strict';

    var MODE_HINTS = {
        exam: 'Mode Ujian: siswa memutar audio satu kali tanpa jeda. Di pratinjau audio selalu bisa diputar ulang.',
        practice: 'Mode Latihan: siswa bisa menjeda dan memutar ulang audio.'
    };

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function send(method, url, body) {
        var headers = { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'X-Requested-With': 'XMLHttpRequest' };
        if (body && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }
        return fetch(url, { method: method, credentials: 'same-origin', headers: headers, body: body })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (json) {
                    return { status: res.status, body: json || {} };
                });
            });
    }

    function errorText(res) {
        if (res.status === 422 && res.body.errors) {
            var list = [];
            Object.keys(res.body.errors).forEach(function (k) {
                (res.body.errors[k] || []).forEach(function (msg) {
                    if (list.indexOf(msg) === -1) {
                        list.push(msg);
                    }
                });
            });
            return 'Periksa lagi isian bundle: ' + list.join(' ');
        }
        if (res.status === 403) {
            return 'Anda tidak punya akses ke pratinjau ini.';
        }
        if (res.status === 419) {
            return 'Sesi sudah berakhir. Muat ulang halaman.';
        }
        if (res.status === 429) {
            return 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.';
        }
        return 'Pratinjau gagal dimuat (' + res.status + '). Coba lagi.';
    }

    function fmt(n) {
        return String(Math.round(n * 100) / 100).replace('.', ',');
    }

    // ---------- jawaban coba ----------

    function answerOf(itemEl) {
        var mechanism = itemEl.getAttribute('data-mechanism');
        var inputs = itemEl.querySelectorAll('[data-answer]');
        if (mechanism === 'choice') {
            var picked = itemEl.querySelector('[data-answer]:checked');
            return picked ? picked.value : null;
        }
        if (mechanism === 'multi_pick') {
            var values = [];
            Array.prototype.forEach.call(inputs, function (el) {
                if (el.checked) {
                    values.push(el.value);
                }
            });
            return values.length ? values : null;
        }
        if (mechanism === 'letters' && window.RsAssessmentMechanisms) {
            return window.RsAssessmentMechanisms.readLettersValue(itemEl);
        }
        if (mechanism === 'order' && window.RsAssessmentMechanisms) {
            return window.RsAssessmentMechanisms.readOrderValue(itemEl);
        }
        var value = inputs.length ? inputs[0].value : '';
        return value === '' ? null : value;
    }

    function collect(root) {
        var answers = {};
        Array.prototype.forEach.call(root.querySelectorAll('[data-item-id]'), function (itemEl) {
            var value = answerOf(itemEl);
            if (value !== null) {
                answers[itemEl.getAttribute('data-item-id')] = value;
            }
        });
        return answers;
    }

    function showResults(root, body) {
        var results = body.results || {};
        Array.prototype.forEach.call(root.querySelectorAll('[data-item-id]'), function (itemEl) {
            var itemId = itemEl.getAttribute('data-item-id');
            var slot = itemEl.querySelector('[data-preview-result]') || root.querySelector('[data-preview-result-for="' + itemId + '"]');
            var pin = root.querySelector('[data-pin-for="' + itemId + '"]');
            var r = results[itemId];
            itemEl.classList.remove('is-correct', 'is-partial', 'is-wrong');
            if (pin) {
                pin.classList.remove('is-correct', 'is-partial', 'is-wrong');
            }
            if (!slot) {
                return;
            }
            slot.className = 'rs-pv__result small mt-1';
            if (!r) {
                slot.hidden = true;
                return;
            }
            var prefix = slot.hasAttribute('data-preview-result-for') && slot.getAttribute('data-preview-num')
                ? 'No. ' + slot.getAttribute('data-preview-num') + ': '
                : '';
            if (r.points === null) {
                slot.textContent = prefix + 'Tidak dinilai otomatis (dinilai pengajar).';
            } else if (r.is_correct) {
                slot.textContent = prefix + 'Benar (' + fmt(r.points) + '/' + fmt(r.max) + ')';
                slot.classList.add('is-correct');
                itemEl.classList.add('is-correct');
                if (pin) {
                    pin.classList.add('is-correct');
                }
            } else if (r.points > 0) {
                slot.textContent = prefix + 'Sebagian (' + fmt(r.points) + '/' + fmt(r.max) + ')';
                slot.classList.add('is-partial');
                itemEl.classList.add('is-partial');
                if (pin) {
                    pin.classList.add('is-partial');
                }
            } else {
                slot.textContent = prefix + 'Salah (0/' + fmt(r.max) + ')';
                slot.classList.add('is-wrong');
                itemEl.classList.add('is-wrong');
                if (pin) {
                    pin.classList.add('is-wrong');
                }
            }
            slot.hidden = false;
        });
        var score = root.querySelector('[data-preview-score]');
        if (score) {
            score.textContent = 'Skor coba: ' + fmt(body.score || 0) + '/' + fmt(body.max || 0);
        }
    }

    function setError(root, text) {
        var el = root.querySelector('[data-preview-error]');
        if (el) {
            el.textContent = text || '';
            el.hidden = !text;
        }
    }

    // ---------- panel ----------

    /**
     * @param {Element} root  elemen [data-preview]
     * @param {function(): FormData} [draftForm]  data form editor (pratinjau draf)
     */
    function mount(root, draftForm) {
        if (!root || root.getAttribute('data-preview-mounted') === '1') {
            return;
        }
        root.setAttribute('data-preview-mounted', '1');

        if (window.RsAssessmentMechanisms) {
            window.RsAssessmentMechanisms.bindLetters(root);
            window.RsAssessmentMechanisms.initOrder(root);
        }

        root.addEventListener('click', function (e) {
            var modeBtn = e.target.closest('[data-preview-mode]');
            if (modeBtn) {
                var mode = modeBtn.getAttribute('data-preview-mode');
                root.setAttribute('data-mode', mode);
                Array.prototype.forEach.call(root.querySelectorAll('[data-preview-mode]'), function (b) {
                    b.setAttribute('aria-pressed', b === modeBtn ? 'true' : 'false');
                });
                var hint = root.querySelector('[data-preview-mode-hint]');
                if (hint) {
                    hint.textContent = MODE_HINTS[mode] || '';
                }
                return;
            }

            var keysBtn = e.target.closest('[data-preview-keys]');
            if (keysBtn) {
                var show = keysBtn.getAttribute('aria-pressed') !== 'true';
                keysBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
                keysBtn.textContent = show ? 'Sembunyikan kunci' : 'Tampilkan kunci';
                Array.prototype.forEach.call(root.querySelectorAll('[data-preview-key]'), function (el) {
                    el.hidden = !show;
                });
                return;
            }

            var gradeBtn = e.target.closest('[data-preview-grade]');
            if (gradeBtn) {
                grade(root, gradeBtn, draftForm);
                return;
            }

            var pinBtn = e.target.closest('[data-pin-for]');
            if (pinBtn) {
                var targetItem = root.querySelector('[data-item-id="' + pinBtn.getAttribute('data-pin-for') + '"]');
                if (targetItem) {
                    targetItem.scrollIntoView({ block: 'center' });
                    var firstAnswer = targetItem.querySelector('[data-answer]');
                    if (firstAnswer && !firstAnswer.disabled) {
                        firstAnswer.focus({ preventScroll: true });
                    }
                }
            }
        });

        var syncPinAnswered = function (itemEl) {
            if (!itemEl) {
                return;
            }
            var pin = root.querySelector('[data-pin-for="' + itemEl.getAttribute('data-item-id') + '"]');
            if (pin) {
                pin.classList.toggle('is-answered', answerOf(itemEl) !== null);
            }
        };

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

        root.addEventListener('input', function (e) {
            syncPinAnswered(e.target.closest('[data-item-id]'));
        });

        // Batas pilihan multi_pick sama dengan halaman siswa.
        root.addEventListener('change', function (e) {
            var itemEl = e.target.closest('[data-item-id]');
            var choose = itemEl ? parseInt(itemEl.getAttribute('data-choose') || '0', 10) : 0;
            if (choose && e.target.type === 'checkbox' && e.target.checked
                && itemEl.querySelectorAll('[data-answer]:checked').length > choose) {
                e.target.checked = false;
            }
            syncPinAnswered(itemEl);
        });
    }

    function grade(root, button, draftForm) {
        var url = root.getAttribute('data-grade-url');
        var answers = collect(root);
        var body;

        if (root.getAttribute('data-draft') === '1' && draftForm) {
            body = draftForm();
            body.append('responses[_]', '');
            Object.keys(answers).forEach(function (id) {
                var v = answers[id];
                if (Array.isArray(v)) {
                    v.forEach(function (x) { body.append('responses[' + id + '][]', x); });
                } else {
                    body.append('responses[' + id + ']', v);
                }
            });
        } else {
            body = { responses: answers };
        }

        button.disabled = true;
        setError(root, '');
        send('POST', url, body).then(function (res) {
            if (res.status === 200) {
                showResults(root, res.body);
            } else {
                setError(root, errorText(res));
            }
        }).catch(function () {
            setError(root, 'Koneksi terputus. Coba lagi.');
        }).then(function () {
            button.disabled = false;
        });
    }

    // ---------- modal ----------

    var dialog = null;

    function ensureDialog() {
        if (dialog) {
            return dialog;
        }
        dialog = document.createElement('dialog');
        dialog.className = 'rs-pv-dialog';
        dialog.setAttribute('aria-labelledby', 'rs-pv-dialog-title');

        var head = document.createElement('div');
        head.className = 'rs-pv-dialog__head';
        var title = document.createElement('h5');
        title.className = 'mb-0';
        title.id = 'rs-pv-dialog-title';
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn btn-outline-secondary btn-sm';
        close.textContent = 'Tutup';
        close.addEventListener('click', function () { dialog.close(); });
        head.appendChild(title);
        head.appendChild(close);

        var body = document.createElement('div');
        body.className = 'rs-pv-dialog__body';

        dialog.appendChild(head);
        dialog.appendChild(body);
        document.body.appendChild(dialog);
        dialog.addEventListener('close', function () {
            // Hentikan audio yang masih berputar.
            body.textContent = '';
        });
        return dialog;
    }

    function openModal(url, label) {
        var d = ensureDialog();
        var title = d.querySelector('#rs-pv-dialog-title');
        var body = d.querySelector('.rs-pv-dialog__body');
        title.textContent = 'Pratinjau: ' + (label || '');
        body.textContent = 'Memuat pratinjau...';
        if (typeof d.showModal === 'function') {
            d.showModal();
        } else {
            d.setAttribute('open', '');
        }
        send('GET', url).then(function (res) {
            if (res.status !== 200) {
                body.textContent = errorText(res);
                return;
            }
            if (res.body.title) {
                title.textContent = 'Pratinjau: ' + res.body.title;
            }
            // HTML panel dari server (soal sudah disanitasi saat disimpan), bukan input pengguna.
            body.innerHTML = res.body.html || '';
            mount(body.querySelector('[data-preview]'));
        }).catch(function () {
            body.textContent = 'Koneksi terputus. Coba lagi.';
        });
    }

    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-preview-open]');
        if (opener) {
            e.preventDefault();
            openModal(opener.getAttribute('data-preview-open'), opener.getAttribute('data-preview-label'));
        }
    });

    // ---------- editor bundle: tab Pratinjau ----------

    function mountEditor() {
        var form = document.getElementById('assessment-bundle-form');
        var pane = document.getElementById('bundle-preview-pane');
        var tabs = document.querySelectorAll('[data-editor-tab]');
        if (!form || !pane || !tabs.length) {
            return;
        }

        function draftForm() {
            // Editor menyalin isi Jodit ke textarea saat event ini.
            form.dispatchEvent(new CustomEvent('bundle:sync'));
            var data = new FormData(form);
            data.delete('_method');
            var file = form.querySelector('input[type="file"][name="image"]');
            data.delete('image');
            if (file && file.files && file.files.length) {
                data.append('image_selected', '1');
            }
            ['exam', 'section', 'catalog_key'].forEach(function (name) {
                var attr = form.getAttribute('data-' + name.replace('_', '-'));
                if (attr && !data.has(name)) {
                    data.append(name, attr);
                }
            });
            if (form.getAttribute('data-bundle-id')) {
                data.append('preview_bundle', form.getAttribute('data-bundle-id'));
            }
            return data;
        }

        function showTab(name) {
            Array.prototype.forEach.call(tabs, function (t) {
                var active = t.getAttribute('data-editor-tab') === name;
                t.classList.toggle('active', active);
                t.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            form.hidden = name !== 'edit';
            pane.hidden = name !== 'preview';
            if (name === 'preview') {
                load();
            }
        }

        var previewImageUrl = null;

        function injectLocalDiagramImage() {
            if (previewImageUrl) {
                URL.revokeObjectURL(previewImageUrl);
                previewImageUrl = null;
            }
            var fileInput = form.querySelector('input[type="file"][name="image"]');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                return;
            }
            var imgs = pane.querySelectorAll('[data-diagram-img]');
            if (!imgs.length) {
                return;
            }
            previewImageUrl = URL.createObjectURL(fileInput.files[0]);
            Array.prototype.forEach.call(imgs, function (img) {
                img.src = previewImageUrl;
                img.hidden = false;
            });
            Array.prototype.forEach.call(pane.querySelectorAll('[data-diagram-image-note]'), function (note) {
                note.hidden = true;
            });
        }

        window.addEventListener('beforeunload', function () {
            if (previewImageUrl) {
                URL.revokeObjectURL(previewImageUrl);
            }
        });

        function load() {
            pane.textContent = 'Memuat pratinjau...';
            var locked = form.getAttribute('data-locked') === '1';
            // Bundle terkunci: input nonaktif tidak ikut FormData, jadi pakai versi tersimpan.
            var req = locked
                ? send('GET', form.getAttribute('data-preview-show-url'))
                : send('POST', form.getAttribute('data-preview-url'), draftForm());
            req.then(function (res) {
                if (res.status !== 200) {
                    pane.textContent = '';
                    var alert = document.createElement('div');
                    alert.className = 'alert alert-warning';
                    alert.textContent = errorText(res);
                    pane.appendChild(alert);
                    return;
                }
                // HTML panel dari server: isi form sudah divalidasi dan disanitasi di sana.
                pane.innerHTML = res.body.html || '';
                injectLocalDiagramImage();
                mount(pane.querySelector('[data-preview]'), locked ? null : draftForm);
            }).catch(function () {
                pane.textContent = 'Koneksi terputus. Coba lagi.';
            });
        }

        Array.prototype.forEach.call(tabs, function (t) {
            t.addEventListener('click', function (e) {
                e.preventDefault();
                showTab(t.getAttribute('data-editor-tab'));
            });
        });
    }

    function init() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-preview]'), function (root) {
            mount(root);
        });
        mountEditor();
    }

    window.RsAssessmentPreview = { mount: mount, open: openModal };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
