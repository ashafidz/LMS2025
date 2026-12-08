/*
 * Editor bundle Bank Soal Assessment (Run 4).
 * Butir dibuat ulang dari state setiap kali struktur berubah (tambah/hapus butir atau opsi, ubah pool),
 * supaya nama input items[i][...] selalu berurutan. Teks bacaan memakai Jodit dengan uploader gambar bank soal.
 * Pratinjau normalisasi kunci isian mengikuti App\Services\Assessment\AnswerNormalizer.
 */
(function () {
    'use strict';

    var form = document.getElementById('assessment-bundle-form');
    var stateEl = document.getElementById('assessment-bundle-state');
    if (!form || !stateEl) {
        return;
    }

    var state = JSON.parse(stateEl.textContent || '{}');
    var mechanism = state.mechanism;
    var hasBuilder = !!state.builder;
    var locked = form.getAttribute('data-locked') === '1';
    var itemsEl = document.getElementById('bundle-items');
    var poolEl = document.getElementById('bundle-pool');
    var reusableEl = document.getElementById('options_reusable');
    var warningEl = document.getElementById('bundle-match-warning');

    var LIMITS = {
        choice: { min: 2, max: 5 },
        multi_pick: { min: 3, max: 10 },
        pool: { min: 2, max: 26 },
        items: 50
    };

    function letter(i) {
        return String.fromCharCode(65 + i);
    }

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            if (key === 'text') {
                node.textContent = attrs[key];
            } else if (key === 'className') {
                node.className = attrs[key];
            } else if (attrs[key] !== null && attrs[key] !== undefined && attrs[key] !== false) {
                node.setAttribute(key, attrs[key] === true ? '' : attrs[key]);
            }
        });
        (children || []).forEach(function (child) {
            if (child) {
                node.appendChild(child);
            }
        });
        return node;
    }

    function asArray(value) {
        if (Array.isArray(value)) {
            return value;
        }
        if (value && typeof value === 'object') {
            return Object.keys(value).map(function (k) { return value[k]; });
        }
        return [];
    }

    // Sama dengan AnswerNormalizer::normalize.
    function normalize(value) {
        return String(value || '')
            .replace(/[\u2018\u2019\u201B\u2032]/g, "'")
            .toLowerCase()
            .replace(/\s+/g, ' ')
            .trim()
            .replace(/[\s.,;:!?]+$/, '')
            .trim();
    }

    function newItem() {
        var item = { prompt: '', explanation: '', options: [], correct: null, choose: 2, keys: '' };
        if (mechanism === 'choice' && !state.preset) {
            item.options = ['', '', '', ''];
        }
        if (mechanism === 'multi_pick') {
            item.options = ['', '', '', '', ''];
            item.correct = [];
        }
        return item;
    }

    // ---------- baca DOM ke state ----------

    function collect() {
        if (poolEl) {
            state.pool = Array.prototype.map.call(poolEl.querySelectorAll('[data-pool-text]'), function (input) {
                return input.value;
            });
        }
        if (!itemsEl) {
            return;
        }
        state.items = Array.prototype.map.call(itemsEl.querySelectorAll('[data-item]'), function (card) {
            var item = {
                prompt: card.querySelector('[data-field="prompt"]').value,
                explanation: card.querySelector('[data-field="explanation"]').value,
                options: Array.prototype.map.call(card.querySelectorAll('[data-option-text]'), function (input) {
                    return input.value;
                }),
                correct: null,
                choose: 2,
                keys: ''
            };
            var keys = card.querySelector('[data-field="keys"]');
            if (keys) {
                item.keys = keys.value;
            }
            var choose = card.querySelector('[data-field="choose"]');
            if (choose) {
                item.choose = choose.value;
            }
            if (mechanism === 'multi_pick') {
                item.correct = Array.prototype.filter.call(card.querySelectorAll('[data-correct]'), function (c) {
                    return c.checked;
                }).map(function (c) { return c.value; });
            } else if (mechanism === 'match') {
                item.correct = card.querySelector('[data-correct]').value || null;
            } else if (mechanism === 'choice') {
                var checked = card.querySelector('[data-correct]:checked');
                item.correct = checked ? checked.value : null;
            }
            return item;
        });
    }

    // ---------- tampilkan state ----------

    function button(text, className, onClick, disabled) {
        var b = el('button', { type: 'button', className: className, text: text, disabled: disabled || locked });
        b.addEventListener('click', function () {
            collect();
            onClick();
            render();
        });
        return b;
    }

    function textarea(name, value, rows, field, label, placeholder) {
        var id = name.replace(/[\[\]]+/g, '_');
        var input = el('textarea', {
            name: name, id: id, rows: rows, className: 'form-control', 'data-field': field,
            placeholder: placeholder || null, disabled: locked
        });
        input.value = value || '';
        return el('div', { className: 'form-group' }, [
            el('label', { 'for': id, text: label }),
            input
        ]);
    }

    function optionRows(item, i) {
        var multi = mechanism === 'multi_pick';
        var limits = LIMITS[mechanism];
        var options = asArray(item.options);
        var correct = multi ? asArray(item.correct) : item.correct;
        var list = el('div', { className: 'rs-bundle-options' });

        options.forEach(function (text, j) {
            var mark = el('input', {
                type: multi ? 'checkbox' : 'radio',
                name: 'items[' + i + '][correct]' + (multi ? '[]' : ''),
                value: letter(j),
                'data-correct': true,
                'aria-label': 'Jawaban benar ' + letter(j),
                disabled: locked
            });
            mark.checked = multi ? correct.indexOf(letter(j)) !== -1 : correct === letter(j);
            var input = el('input', {
                type: 'text', name: 'items[' + i + '][options][]', className: 'form-control',
                'data-option-text': true, maxlength: 500, 'aria-label': 'Pilihan ' + letter(j), disabled: locked
            });
            input.value = text || '';
            list.appendChild(el('div', { className: 'd-flex align-items-center mb-2', style: 'gap: .5rem' }, [
                mark,
                el('strong', { text: letter(j) + '.' }),
                input,
                button('Hapus', 'btn btn-outline-danger btn-sm', function () {
                    state.items[i].options.splice(j, 1);
                    state.items[i].correct = multi ? [] : null;
                }, options.length <= limits.min)
            ]));
        });

        list.appendChild(button('Tambah pilihan', 'btn btn-outline-primary btn-sm', function () {
            state.items[i].options.push('');
        }, options.length >= limits.max));

        return el('div', { className: 'form-group' }, [
            el('label', { text: multi ? 'Pilihan (centang semua jawaban benar)' : 'Pilihan (tandai satu jawaban benar)' }),
            list
        ]);
    }

    function presetRows(item, i) {
        var list = el('div', { className: 'rs-bundle-options' });
        asArray(state.presetOptions).forEach(function (text, j) {
            var id = 'items_' + i + '_correct_' + letter(j);
            var mark = el('input', {
                type: 'radio', name: 'items[' + i + '][correct]', value: letter(j), id: id,
                'data-correct': true, disabled: locked
            });
            mark.checked = item.correct === letter(j);
            list.appendChild(el('div', { className: 'form-check' }, [
                mark,
                el('label', { 'for': id, className: 'form-check-label ml-1', text: text })
            ]));
        });
        return el('div', { className: 'form-group' }, [
            el('label', { text: 'Jawaban benar (pilihan tetap, tidak bisa diubah)' }),
            list
        ]);
    }

    function keyPreview(textareaEl, target) {
        var seen = {};
        var rows = String(textareaEl.value || '').split(/\r?\n/).map(normalize).filter(function (key) {
            if (key === '' || seen[key]) {
                return false;
            }
            seen[key] = true;
            return true;
        });
        target.textContent = rows.length
            ? 'Dinilai sebagai: ' + rows.map(function (k) { return '"' + k + '"'; }).join(', ')
            : 'Belum ada kunci.';
    }

    function fillFields(item, i) {
        var group = textarea('items[' + i + '][keys]', item.keys, 3, 'keys',
            'Kunci jawaban (satu per baris; baris kedua dan seterusnya = kunci alternatif)', 'contoh: colour');
        var preview = el('small', { className: 'form-text text-muted', 'data-key-preview': true });
        var input = group.querySelector('textarea');
        input.addEventListener('input', function () { keyPreview(input, preview); });
        keyPreview(input, preview);
        group.appendChild(preview);
        return group;
    }

    function chooseField(item, i) {
        var id = 'items_' + i + '_choose';
        var input = el('input', {
            type: 'number', name: 'items[' + i + '][choose]', id: id, min: 2, max: 9,
            className: 'form-control', style: 'max-width: 8rem', 'data-field': 'choose', disabled: locked
        });
        input.value = item.choose || 2;
        return el('div', { className: 'form-group' }, [
            el('label', { 'for': id, text: 'Jumlah jawaban yang harus dipilih (juga jumlah poin)' }),
            input
        ]);
    }

    function matchField(item, i) {
        var id = 'items_' + i + '_correct';
        var select = el('select', {
            name: 'items[' + i + '][correct]', id: id, className: 'form-control no-select2',
            style: 'max-width: 10rem', 'data-correct': true, disabled: locked
        });
        select.appendChild(el('option', { value: '', text: '- pilih huruf -' }));
        asArray(state.pool).forEach(function (text, j) {
            var option = el('option', { value: letter(j), text: letter(j) });
            option.selected = item.correct === letter(j);
            select.appendChild(option);
        });
        return el('div', { className: 'form-group' }, [
            el('label', { 'for': id, text: 'Huruf jawaban benar (dari daftar pilihan bersama)' }),
            select
        ]);
    }

    function itemCard(item, i) {
        var body = [
            textarea('items[' + i + '][prompt]', item.prompt, 2, 'prompt',
                mechanism === 'fill' ? 'Teks soal (tandai celah dengan ___ )' : 'Teks soal')
        ];

        if (mechanism === 'choice') {
            body.push(state.preset ? presetRows(item, i) : optionRows(item, i));
        } else if (mechanism === 'multi_pick') {
            body.push(chooseField(item, i));
            body.push(optionRows(item, i));
        } else if (mechanism === 'fill') {
            body.push(fillFields(item, i));
        } else if (mechanism === 'match') {
            body.push(matchField(item, i));
        }

        body.push(textarea('items[' + i + '][explanation]', item.explanation, 2, 'explanation', 'Pembahasan (opsional)'));

        return el('div', { className: 'card mb-3', 'data-item': true }, [
            el('div', { className: 'card-header d-flex justify-content-between align-items-center' }, [
                el('h6', { className: 'mb-0', text: 'Butir ' + (i + 1) }),
                button('Hapus butir', 'btn btn-outline-danger btn-sm', function () {
                    state.items.splice(i, 1);
                }, state.items.length <= 1)
            ]),
            el('div', { className: 'card-block' }, body)
        ]);
    }

    function renderPool() {
        if (!poolEl) {
            return;
        }
        poolEl.innerHTML = '';
        var pool = asArray(state.pool);
        pool.forEach(function (text, j) {
            var input = el('input', {
                type: 'text', name: 'pool[]', className: 'form-control', 'data-pool-text': true,
                maxlength: 500, 'aria-label': 'Pilihan bersama ' + letter(j), disabled: locked
            });
            input.value = text || '';
            input.addEventListener('input', updateWarning);
            poolEl.appendChild(el('div', { className: 'd-flex align-items-center mb-2', style: 'gap: .5rem' }, [
                el('strong', { text: letter(j) + '.' }),
                input,
                button('Hapus', 'btn btn-outline-danger btn-sm', function () {
                    state.pool.splice(j, 1);
                }, pool.length <= LIMITS.pool.min)
            ]));
        });
        poolEl.appendChild(button('Tambah pilihan bersama', 'btn btn-outline-primary btn-sm', function () {
            state.pool.push('');
        }, pool.length >= LIMITS.pool.max));
        form.dispatchEvent(new CustomEvent('bundle:pool-change', { detail: { pool: asArray(state.pool) } }));
    }

    function updateWarning() {
        if (!warningEl) {
            return;
        }
        var poolCount = poolEl ? poolEl.querySelectorAll('[data-pool-text]').length : 0;
        var itemCount = itemsEl
            ? itemsEl.querySelectorAll('[data-item]').length
            : form.querySelectorAll('[data-pin-row], [data-gap-row]').length;
        var reusable = reusableEl && reusableEl.checked;
        warningEl.hidden = reusable || poolCount >= itemCount;
    }

    function render() {
        if (mechanism === 'match' && asArray(state.pool).length === 0) {
            state.pool = ['', '', ''];
        }
        renderPool();
        if (itemsEl) {
            state.items = asArray(state.items);
            if (state.items.length === 0) {
                state.items = [newItem()];
            }
            itemsEl.innerHTML = '';
            state.items.forEach(function (item, i) {
                itemsEl.appendChild(itemCard(item, i));
            });
            var add = document.getElementById('bundle-add-item');
            if (add) {
                add.disabled = locked || state.items.length >= LIMITS.items;
            }
        }
        updateWarning();
    }

    var addButton = document.getElementById('bundle-add-item');
    if (!hasBuilder && itemsEl) {
        if (addButton) {
            addButton.addEventListener('click', function () {
                collect();
                state.items.push(newItem());
                render();
            });
        }
        if (reusableEl) {
            reusableEl.addEventListener('change', updateWarning);
        }

        render();
    } else if (hasBuilder && poolEl) {
        if (reusableEl) {
            reusableEl.addEventListener('change', updateWarning);
        }
        form.addEventListener('bundle:items-count-change', updateWarning);
        render();
    }

    // ---------- teks bacaan (Jodit) ----------

    var passage = form.querySelector('textarea[data-assessment-rich]');
    var passageEditor = null;

    if (passage && typeof Jodit !== 'undefined') {
        var uploadUrl = form.getAttribute('data-image-upload-url');
        var csrf = form.getAttribute('data-csrf');
        var MAX_UPLOAD_BYTES = 2 * 1024 * 1024;
        var TOO_BIG = 'Ukuran gambar maksimal 2 MB. Perkecil gambar itu, lalu unggah lagi.';

        var failure = function (message) {
            return { success: false, data: { messages: [message] } };
        };

        var shrink = function (data) {
            if (typeof FormData === 'undefined' || !(data instanceof FormData) || typeof RsImageShrink === 'undefined' || typeof createImageBitmap === 'undefined') {
                return Promise.resolve(data);
            }
            var entries = [];
            data.forEach(function (value, key) { entries.push([key, value]); });
            return Promise.all(entries.map(function (entry) {
                return entry[1] instanceof File
                    ? RsImageShrink.shrink(entry[1], { maxBytes: MAX_UPLOAD_BYTES, maxSide: 1600, alphaType: 'image/png', accept: ['image/jpeg', 'image/png', 'image/gif'] })
                        .then(function (f) { return [entry[0], f]; })
                    : entry;
            })).then(function (done) {
                var out = new FormData();
                var tooBig = false;
                done.forEach(function (entry) {
                    if (entry[1] instanceof File) {
                        tooBig = tooBig || entry[1].size > MAX_UPLOAD_BYTES;
                        out.append(entry[0], entry[1], entry[1].name);
                    } else {
                        out.append(entry[0], entry[1]);
                    }
                });
                return tooBig ? { rsError: TOO_BIG } : out;
            });
        };

        passageEditor = Jodit.make(passage, {
            language: 'id',
            height: 380,
            toolbarAdaptive: false,
            showCharsCounter: false,
            showWordsCounter: false,
            showXPathInStatusbar: false,
            askBeforePasteHTML: false,
            askBeforePasteFromWord: false,
            defaultActionOnPaste: 'insert_clear_html',
            placeholder: passage.getAttribute('placeholder') || 'Ketik atau tempel teks bacaan di sini...',
            readonly: locked,
            buttons: ['undo', 'redo', '|', 'bold', 'italic', 'underline', 'subscript', 'superscript', '|',
                'left', 'center', 'right', '|', 'ul', 'ol', '|', 'table', 'image', 'link'],
            uploader: {
                url: uploadUrl,
                insertImageAsBase64URI: false,
                imagesExtensions: ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                filesVariableName: function (i) { return 'files[' + i + ']'; },
                customUploadFunction: function (data) {
                    return shrink(data).then(function (body) {
                        if (body && body.rsError) {
                            return failure(body.rsError);
                        }
                        return fetch(uploadUrl, {
                            method: 'POST',
                            body: body,
                            credentials: 'same-origin',
                            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                        }).then(function (response) {
                            if (response.status === 413) {
                                return failure(TOO_BIG);
                            }
                            if (response.status === 419) {
                                return failure('Sesi sudah berakhir. Muat ulang halaman, lalu unggah gambar lagi.');
                            }
                            return response.json().catch(function () { return failure('Gambar gagal diunggah. Coba lagi.'); });
                        });
                    }).catch(function () {
                        return failure('Gambar gagal diunggah. Periksa koneksi internet, lalu coba lagi.');
                    });
                },
                isSuccess: function (resp) { return !!(resp && resp.success); },
                getMessage: function (resp) {
                    return resp && resp.data && Array.isArray(resp.data.messages) && resp.data.messages.length
                        ? resp.data.messages[0]
                        : 'Gambar gagal diunggah. Coba lagi.';
                }
            }
        });
    }

    function blockSubmit(e, message) {
        e.preventDefault();
        if (window.rsAlert) {
            window.rsAlert({ icon: 'warning', title: 'Periksa lagi', text: message });
        }
        form.dispatchEvent(new CustomEvent('question:blocked'));
    }

    // Pratinjau (assessment-preview.js) meminta isi Jodit terbaru sebelum membaca form.
    form.addEventListener('bundle:sync', function () {
        if (passageEditor) {
            passage.value = passageEditor.getEditorValue();
        }
    });

    form.addEventListener('submit', function (e) {
        if (passageEditor) {
            // Jodit menyalin isi ke textarea setelah debounce; salin sekarang agar ketikan terakhir ikut tersimpan.
            passage.value = passageEditor.getEditorValue();
            if (passageEditor.editor.querySelector('img[src^="data:"]') !== null) {
                blockSubmit(e, 'Gambar harus diunggah lewat tombol gambar di editor, bukan ditempel langsung.');
            }
        }
    });
})();
