/*
 * Builder visual untuk bundle Bank Soal Assessment (K-19).
 * Run 9c: inline_gaps (Form/Note/Summary Completion).
 * Memegang ID slot lokal yang stabil (g1, g2, ...) per celah agar menyisipkan atau menghapus celah di tengah
 * tidak pernah menggeser kunci jawaban celah lain; token dinormalisasi menjadi {{0}}..{{N-1}} saat sync/submit.
 */
(function () {
    'use strict';

    var form = document.getElementById('assessment-bundle-form');
    var stateEl = document.getElementById('assessment-bundle-state');
    if (!form || !stateEl) {
        return;
    }

    var state = JSON.parse(stateEl.textContent || '{}');
    if (state.builder !== 'inline_gaps') {
        return;
    }

    var MAX_ITEMS = 50;
    var locked = form.getAttribute('data-locked') === '1';
    var bodyTextarea = document.getElementById('layout_body');
    var insertBtn = document.getElementById('builder-insert-gap');
    var keysEl = document.getElementById('builder-gap-keys');
    if (!bodyTextarea || !keysEl) {
        return;
    }

    var nextSlotId = 1;
    var slotMap = {};
    var activeSlots = [];
    var editor = null;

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

    function tokensToChips(html, items) {
        var list = asArray(items);
        return String(html || '').replace(/\{\{(\d+)\}\}/g, function (_, idxStr) {
            var idx = parseInt(idxStr, 10);
            var item = list[idx] || {};
            var slotId = 'g' + (nextSlotId++);
            slotMap[slotId] = {
                keys: item.keys || '',
                explanation: item.explanation || ''
            };
            return '<span class="rs-gap-chip" data-gap-slot="' + slotId + '" contenteditable="false">[' + (idx + 1) + ']</span>';
        });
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

    function collectKeys() {
        Array.prototype.forEach.call(keysEl.querySelectorAll('[data-gap-row]'), function (row) {
            var slotId = row.getAttribute('data-gap-slot');
            if (!slotId) {
                return;
            }
            var keysInput = row.querySelector('[data-gap-field="keys"]');
            var expInput = row.querySelector('[data-gap-field="explanation"]');
            slotMap[slotId] = {
                keys: keysInput ? keysInput.value : '',
                explanation: expInput ? expInput.value : ''
            };
        });
    }

    function scanSlots() {
        if (!editor || !editor.editor) {
            return [];
        }
        var chips = editor.editor.querySelectorAll('[data-gap-slot]');
        var seen = {};
        var order = [];

        Array.prototype.forEach.call(chips, function (chip, idx) {
            var slotId = chip.getAttribute('data-gap-slot');
            if (!slotId || seen[slotId]) {
                slotId = 'g' + (nextSlotId++);
                chip.setAttribute('data-gap-slot', slotId);
            }
            seen[slotId] = true;
            if (!slotMap[slotId]) {
                slotMap[slotId] = { keys: '', explanation: '' };
            }
            if (chip.getAttribute('contenteditable') !== 'false') {
                chip.setAttribute('contenteditable', 'false');
            }
            if (chip.className !== 'rs-gap-chip') {
                chip.className = 'rs-gap-chip';
            }
            var label = '[' + (idx + 1) + ']';
            if (chip.textContent !== label) {
                chip.textContent = label;
            }
            order.push(slotId);
        });

        return order;
    }

    function removeGap(slotId) {
        if (locked || !editor || !editor.editor) {
            return;
        }
        collectKeys();
        var chip = editor.editor.querySelector('[data-gap-slot="' + slotId + '"]');
        if (chip && chip.parentNode) {
            chip.parentNode.removeChild(chip);
        }
        sync(true);
    }

    function renderKeyRows(slots) {
        keysEl.innerHTML = '';
        if (!slots.length) {
            keysEl.appendChild(el('p', {
                className: 'text-muted small mb-0',
                text: 'Belum ada kotak kosong. Letakkan kursor di teks lalu klik "+ Sisip Kotak Kosong".'
            }));
            return;
        }

        slots.forEach(function (slotId, i) {
            var data = slotMap[slotId] || { keys: '', explanation: '' };
            var keysId = 'items_' + i + '_keys';
            var expId = 'items_' + i + '_explanation';

            var keysInput = el('textarea', {
                name: 'items[' + i + '][keys]',
                id: keysId,
                rows: 2,
                className: 'form-control',
                'data-gap-field': 'keys',
                placeholder: 'contoh: colour (baris kedua = kunci alternatif)',
                disabled: locked
            });
            keysInput.value = data.keys || '';

            var preview = el('small', { className: 'form-text text-muted' });
            keysInput.addEventListener('input', function () {
                keyPreview(keysInput, preview);
            });
            keyPreview(keysInput, preview);

            var expInput = el('textarea', {
                name: 'items[' + i + '][explanation]',
                id: expId,
                rows: 1,
                className: 'form-control',
                'data-gap-field': 'explanation',
                disabled: locked
            });
            expInput.value = data.explanation || '';

            var removeBtn = el('button', {
                type: 'button',
                className: 'btn btn-outline-danger btn-sm',
                text: 'Hapus celah',
                disabled: locked
            });
            removeBtn.addEventListener('click', function () {
                removeGap(slotId);
            });

            var row = el('div', {
                className: 'card mb-2',
                'data-gap-row': true,
                'data-gap-slot': slotId
            }, [
                el('div', { className: 'card-header py-2 d-flex justify-content-between align-items-center' }, [
                    el('strong', { text: 'Celah #' + (i + 1) }),
                    removeBtn
                ]),
                el('div', { className: 'card-block py-2' }, [
                    el('div', { className: 'form-group mb-2' }, [
                        el('label', { 'for': keysId, text: 'Kunci jawaban (satu per baris)' }),
                        keysInput,
                        preview
                    ]),
                    el('div', { className: 'form-group mb-0' }, [
                        el('label', { 'for': expId, text: 'Pembahasan (opsional)' }),
                        expInput
                    ])
                ])
            ]);

            keysEl.appendChild(row);
        });
    }

    function sync(forceRender) {
        var nextSlots = scanSlots();
        var changed = forceRender || nextSlots.join(',') !== activeSlots.join(',');
        if (changed) {
            collectKeys();
            activeSlots = nextSlots;
            renderKeyRows(activeSlots);
        }
        if (insertBtn) {
            insertBtn.disabled = locked || activeSlots.length >= MAX_ITEMS;
        }
    }

    function serializeLayoutBody() {
        var raw = editor ? editor.getEditorValue() : bodyTextarea.value;
        var container = document.createElement('div');
        container.innerHTML = raw;
        var chips = container.querySelectorAll('[data-gap-slot]');
        Array.prototype.forEach.call(chips, function (chip, idx) {
            chip.parentNode.replaceChild(document.createTextNode('{{' + idx + '}}'), chip);
        });
        return container.innerHTML;
    }

    function blockSubmit(e, message) {
        e.preventDefault();
        if (window.rsAlert) {
            window.rsAlert({ icon: 'warning', title: 'Periksa lagi', text: message });
        }
        form.dispatchEvent(new CustomEvent('question:blocked'));
    }

    var initialHtml = tokensToChips(bodyTextarea.value, state.items);

    if (typeof Jodit !== 'undefined') {
        editor = Jodit.make(bodyTextarea, {
            language: 'id',
            height: 320,
            toolbarAdaptive: false,
            showCharsCounter: false,
            showWordsCounter: false,
            showXPathInStatusbar: false,
            askBeforePasteHTML: false,
            askBeforePasteFromWord: false,
            defaultActionOnPaste: 'insert_clear_html',
            placeholder: 'Ketik catatan atau ringkasan di sini, lalu klik "+ Sisip Kotak Kosong"...',
            readonly: locked,
            buttons: ['undo', 'redo', '|', 'bold', 'italic', 'underline', '|', 'ul', 'ol']
        });
        editor.value = initialHtml;
        editor.events.on('change', function () {
            sync(false);
        });
        if (editor.editor) {
            editor.editor.addEventListener('input', function () {
                sync(false);
            });
            editor.editor.addEventListener('keyup', function () {
                sync(false);
            });
        }
    }

    if (insertBtn && !locked) {
        insertBtn.addEventListener('mousedown', function (e) {
            e.preventDefault();
        });
        insertBtn.addEventListener('click', function () {
            if (!editor || activeSlots.length >= MAX_ITEMS) {
                return;
            }
            var slotId = 'g' + (nextSlotId++);
            slotMap[slotId] = { keys: '', explanation: '' };
            editor.focus();
            editor.s.insertHTML('<span class="rs-gap-chip" data-gap-slot="' + slotId + '" contenteditable="false">[?]</span>&nbsp;');
            if (!editor.editor.querySelector('[data-gap-slot="' + slotId + '"]')) {
                var p = editor.editor.querySelector('p:last-child') || editor.editor;
                var chip = el('span', { className: 'rs-gap-chip', 'data-gap-slot': slotId, contenteditable: 'false', text: '[?]' });
                p.appendChild(chip);
                p.appendChild(document.createTextNode(' '));
            }
            sync(true);
        });
    }

    sync(true);

    form.addEventListener('bundle:sync', function () {
        sync(true);
        bodyTextarea.value = serializeLayoutBody();
    });

    form.addEventListener('submit', function (e) {
        sync(true);
        bodyTextarea.value = serializeLayoutBody();
        if (editor && editor.editor && editor.editor.querySelector('img[src^="data:"]') !== null) {
            blockSubmit(e, 'Gambar tidak diperbolehkan ditempel langsung pada kotak/catatan.');
            return;
        }
        if (activeSlots.length === 0) {
            blockSubmit(e, 'Sisipkan minimal satu kotak kosong (celah) di dalam teks.');
        }
    });
})();
