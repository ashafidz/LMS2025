/*
 * Builder visual untuk bundle Bank Soal Assessment (K-19).
 * Run 9c: inline_gaps (Form/Note/Summary Completion).
 * Run 9d: table (Table Completion) & flowchart (Flow-chart Completion).
 * Run 9e: diagram_pins (Diagram Label Completion & Plan/Map/Diagram Labelling).
 * Memegang ID slot lokal yang stabil (g1, g2, ...) per celah agar menyisipkan atau menghapus celah/baris/langkah
 * di tengah tidak pernah menggeser kunci jawaban celah lain; token dinormalisasi menjadi {{0}}..{{N-1}} saat sync/submit.
 */
(function () {
    'use strict';

    var form = document.getElementById('assessment-bundle-form');
    var stateEl = document.getElementById('assessment-bundle-state');
    if (!form || !stateEl) {
        return;
    }

    var state = JSON.parse(stateEl.textContent || '{}');
    var builder = state.builder;
    if (builder !== 'inline_gaps' && builder !== 'table' && builder !== 'flowchart' && builder !== 'diagram_pins') {
        return;
    }

    var MAX_ITEMS = 50;
    var MAX_TABLE_ROWS = 15;
    var MAX_TABLE_COLS = 8;
    var MAX_FLOW_STEPS = 15;
    var locked = form.getAttribute('data-locked') === '1';
    var keysEl = document.getElementById('builder-gap-keys');
    if (!keysEl && builder !== 'diagram_pins') {
        return;
    }

    var nextSlotId = 1;
    var slotMap = {};
    var startNumberInput = form.querySelector('input[name="settings[start_number]"]');

    function getStartNumber() {
        if (!startNumberInput) {
            return 1;
        }
        var raw = String(startNumberInput.value || '').trim();
        if (!/^\d+$/.test(raw)) {
            return 1;
        }
        var parsed = parseInt(raw, 10);
        return parsed >= 1 && parsed <= 999 ? parsed : 1;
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
        if (!keysEl) {
            return;
        }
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

    function renderKeyRows(slots, onRemoveGap, emptyText) {
        keysEl.innerHTML = '';
        if (!slots.length) {
            keysEl.appendChild(el('p', {
                className: 'text-muted small mb-0',
                text: emptyText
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
                onRemoveGap(slotId);
            });

            var row = el('div', {
                className: 'card mb-2',
                'data-gap-row': true,
                'data-gap-slot': slotId
            }, [
                el('div', { className: 'card-header py-2 d-flex justify-content-between align-items-center' }, [
                    el('strong', { text: 'Celah #' + (getStartNumber() + i) }),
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

    function blockSubmit(e, message) {
        e.preventDefault();
        if (window.rsAlert) {
            window.rsAlert({ icon: 'warning', title: 'Periksa lagi', text: message });
        }
        form.dispatchEvent(new CustomEvent('question:blocked'));
    }

    function initTextTokensToSlots(text, itemsList) {
        return String(text || '').replace(/\{\{(\d+)\}\}/g, function (_, idxStr) {
            var idx = parseInt(idxStr, 10);
            var item = itemsList[idx] || {};
            var slotId = 'g' + (nextSlotId++);
            slotMap[slotId] = {
                keys: item.keys || '',
                explanation: item.explanation || ''
            };
            return '{{' + slotId + '}}';
        });
    }

    function displayToInternal(text, displayToSlot) {
        return String(text || '').replace(/\[(\d+)\]/g, function (full, num) {
            return displayToSlot[num] ? '{{' + displayToSlot[num] + '}}' : full;
        });
    }

    function internalToDisplay(text, slotToDisplay) {
        return String(text || '').replace(/\{\{(g\d+)\}\}/g, function (_, slotId) {
            return slotToDisplay[slotId] ? '[' + slotToDisplay[slotId] + ']' : '';
        });
    }

    function internalToNumeric(text, slotToIndex) {
        return String(text || '').replace(/\{\{(g\d+)\}\}/g, function (_, slotId) {
            return slotToIndex[slotId] !== undefined ? '{{' + slotToIndex[slotId] + '}}' : '';
        });
    }

    function dedupeSlotsInText(text, seen, order) {
        return String(text || '').replace(/\{\{(g\d+)\}\}/g, function (_, slotId) {
            var id = slotId;
            if (seen[id]) {
                id = 'g' + (nextSlotId++);
            }
            seen[id] = true;
            if (!slotMap[id]) {
                slotMap[id] = { keys: '', explanation: '' };
            }
            order.push(id);
            return '{{' + id + '}}';
        });
    }

    function insertTokenAtCursor(textarea, displayToSlot) {
        var val = textarea.value || '';
        var start = typeof textarea.selectionStart === 'number' ? textarea.selectionStart : val.length;
        var end = typeof textarea.selectionEnd === 'number' ? textarea.selectionEnd : val.length;
        var slotId = 'g' + (nextSlotId++);
        slotMap[slotId] = { keys: '', explanation: '' };

        var before = displayToInternal(val.slice(0, start), displayToSlot);
        var after = displayToInternal(val.slice(end), displayToSlot);
        return {
            slotId: slotId,
            internal: before + '{{' + slotId + '}}' + after
        };
    }

    function swapListItem(list, index, delta) {
        var target = index + delta;
        if (index < 0 || index >= list.length || target < 0 || target >= list.length) {
            return false;
        }
        var tmp = list[target];
        list[target] = list[index];
        list[index] = tmp;
        return true;
    }

    function createMoveButtons(config) {
        var list = config.getList();
        var index = config.index;
        var btnClass = 'btn btn-outline-secondary btn-sm' + (config.extraClass ? ' ' + config.extraClass : '');

        function move(delta) {
            if (locked) {
                return;
            }
            collectKeys();
            config.collect();
            if (!swapListItem(config.getList(), index, delta)) {
                return;
            }
            config.render(true);
        }

        var upBtn = el('button', {
            type: 'button',
            className: btnClass,
            text: 'Naik',
            disabled: locked || index === 0
        });
        upBtn.addEventListener('click', function () {
            move(-1);
        });

        var downBtn = el('button', {
            type: 'button',
            className: btnClass,
            text: 'Turun',
            disabled: locked || index === list.length - 1
        });
        downBtn.addEventListener('click', function () {
            move(1);
        });

        return { up: upBtn, down: downBtn };
    }

    function createGapSlotEditor(options) {
        var activeSlots = [];
        var displayToSlot = {};
        var slotToDisplay = {};

        function recomputeSlots() {
            var seen = {};
            var order = [];
            options.mapTexts(function (text) {
                return dedupeSlotsInText(text, seen, order);
            });
            displayToSlot = {};
            slotToDisplay = {};
            var startAt = getStartNumber();
            order.forEach(function (slotId, idx) {
                var num = String(startAt + idx);
                displayToSlot[num] = slotId;
                slotToDisplay[slotId] = num;
            });
            return order;
        }

        function removeGap(slotId) {
            if (locked) {
                return;
            }
            collectKeys();
            options.collect();
            var pattern = new RegExp('\\{\\{' + slotId + '\\}\\}', 'g');
            options.mapTexts(function (text) {
                return text.replace(pattern, '');
            });
            options.render(true);
        }

        function syncKeys(forceRender) {
            var nextSlots = recomputeSlots();
            var changed = forceRender || nextSlots.join(',') !== activeSlots.join(',');
            if (changed) {
                collectKeys();
                activeSlots = nextSlots;
                renderKeyRows(activeSlots, removeGap, options.emptyMessage);
            }
            options.onUpdateButtons();
            return changed;
        }

        function handleTextareaInput(textarea, writeInternal) {
            var cursorPos = textarea.selectionStart;
            writeInternal(displayToInternal(textarea.value, displayToSlot));
            if (syncKeys(false)) {
                options.eachTextarea(function (otherTa, internalText) {
                    var expected = internalToDisplay(internalText, slotToDisplay);
                    if (otherTa.value !== expected) {
                        otherTa.value = expected;
                        if (otherTa === textarea && typeof cursorPos === 'number') {
                            var pos = Math.min(cursorPos, otherTa.value.length);
                            otherTa.setSelectionRange(pos, pos);
                        }
                    }
                });
            }
        }

        function insertGapAtCursor(textarea, writeInternal, findAfterRender) {
            if (locked || activeSlots.length >= MAX_ITEMS || !textarea) {
                return;
            }
            collectKeys();
            options.collect();
            var inserted = insertTokenAtCursor(textarea, displayToSlot);
            writeInternal(inserted.internal);
            options.render(true);

            var nextTa = findAfterRender();
            if (nextTa) {
                nextTa.focus();
                var marker = '[' + slotToDisplay[inserted.slotId] + ']';
                var idx = nextTa.value.indexOf(marker);
                if (idx !== -1) {
                    var pos = idx + marker.length;
                    nextTa.setSelectionRange(pos, pos);
                }
            }
        }

        function prepareSerialize() {
            collectKeys();
            options.collect();
            syncKeys(true);
            var slotToIndex = {};
            activeSlots.forEach(function (slotId, idx) {
                slotToIndex[slotId] = idx;
            });
            return slotToIndex;
        }

        if (startNumberInput) {
            var onStartNumberChange = function () {
                collectKeys();
                options.collect();
                options.render(true);
            };
            startNumberInput.addEventListener('input', onStartNumberChange);
            startNumberInput.addEventListener('change', onStartNumberChange);
        }

        return {
            syncKeys: syncKeys,
            handleTextareaInput: handleTextareaInput,
            insertGapAtCursor: insertGapAtCursor,
            prepareSerialize: prepareSerialize,
            toDisplay: function (text) {
                return internalToDisplay(text, slotToDisplay);
            },
            toInternal: function (text) {
                return displayToInternal(text, displayToSlot);
            },
            slotCount: function () {
                return activeSlots.length;
            }
        };
    }

    // -----------------------------------------------------------------
    // 1. Builder inline_gaps (Run 9c)
    // -----------------------------------------------------------------
    if (builder === 'inline_gaps') {
        var bodyTextarea = document.getElementById('layout_body');
        var insertBtn = document.getElementById('builder-insert-gap');
        if (!bodyTextarea) {
            return;
        }

        var activeSlots = [];
        var editor = null;

        var tokensToChips = function (html, items) {
            var list = asArray(items);
            return String(html || '').replace(/\{\{(\d+)\}\}/g, function (_, idxStr) {
                var idx = parseInt(idxStr, 10);
                var item = list[idx] || {};
                var slotId = 'g' + (nextSlotId++);
                slotMap[slotId] = {
                    keys: item.keys || '',
                    explanation: item.explanation || ''
                };
                return '<span class="rs-gap-chip" data-gap-slot="' + slotId + '" contenteditable="false">[' + (getStartNumber() + idx) + ']</span>';
            });
        };

        var scanSlots = function () {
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
                var label = '[' + (getStartNumber() + idx) + ']';
                if (chip.textContent !== label) {
                    chip.textContent = label;
                }
                order.push(slotId);
            });

            return order;
        };

        var removeGap = function (slotId) {
            if (locked || !editor || !editor.editor) {
                return;
            }
            collectKeys();
            var chip = editor.editor.querySelector('[data-gap-slot="' + slotId + '"]');
            if (chip && chip.parentNode) {
                chip.parentNode.removeChild(chip);
            }
            sync(true);
        };

        var sync = function (forceRender) {
            var nextSlots = scanSlots();
            var changed = forceRender || nextSlots.join(',') !== activeSlots.join(',');
            if (changed) {
                collectKeys();
                activeSlots = nextSlots;
                renderKeyRows(
                    activeSlots,
                    removeGap,
                    'Belum ada kotak kosong. Letakkan kursor di teks lalu klik "+ Sisip Kotak Kosong".'
                );
            }
            if (insertBtn) {
                insertBtn.disabled = locked || activeSlots.length >= MAX_ITEMS;
            }
        };

        var serializeLayoutBody = function () {
            var raw = editor ? editor.getEditorValue() : bodyTextarea.value;
            var container = document.createElement('div');
            container.innerHTML = raw;
            var chips = container.querySelectorAll('[data-gap-slot]');
            Array.prototype.forEach.call(chips, function (chip, idx) {
                chip.parentNode.replaceChild(document.createTextNode('{{' + idx + '}}'), chip);
            });
            return container.innerHTML;
        };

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

        if (startNumberInput) {
            var onStartNumberChange = function () {
                sync(true);
            };
            startNumberInput.addEventListener('input', onStartNumberChange);
            startNumberInput.addEventListener('change', onStartNumberChange);
        }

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
        return;
    }

    // -----------------------------------------------------------------
    // 2. Builder table (Run 9d)
    // -----------------------------------------------------------------
    if (builder === 'table') {
        var gridEl = document.getElementById('builder-table-grid');
        var serializedEl = document.getElementById('builder-serialized-inputs');
        var addRowBtn = document.getElementById('builder-table-add-row');
        var addColBtn = document.getElementById('builder-table-add-col');
        var insertGapBtn = document.getElementById('builder-table-insert-gap');
        var hasHeaderEl = document.getElementById('layout_has_header');
        if (!gridEl || !serializedEl) {
            return;
        }

        var itemsList = asArray(state.items);
        var rawRows = state.layout && Array.isArray(state.layout.rows) ? state.layout.rows : [];
        var rows = [];
        if (rawRows.length > 0) {
            var maxCols = 1;
            rawRows.forEach(function (r) {
                var arr = asArray(r);
                if (arr.length > maxCols) {
                    maxCols = arr.length;
                }
            });
            maxCols = Math.min(Math.max(maxCols, 1), MAX_TABLE_COLS);
            rawRows.slice(0, MAX_TABLE_ROWS).forEach(function (r) {
                var arr = asArray(r);
                var row = [];
                for (var c = 0; c < maxCols; c++) {
                    row.push(initTextTokensToSlots(arr[c] !== undefined ? arr[c] : '', itemsList));
                }
                rows.push(row);
            });
        } else {
            rows = [
                ['', '', ''],
                ['', '', ''],
                ['', '', '']
            ];
        }

        var lastFocus = { r: rows.length > 1 ? 1 : 0, c: 0 };

        var collectTableCells = function () {
            Array.prototype.forEach.call(gridEl.querySelectorAll('textarea[data-cell-r]'), function (ta) {
                var r = parseInt(ta.getAttribute('data-cell-r'), 10);
                var c = parseInt(ta.getAttribute('data-cell-c'), 10);
                if (rows[r] && rows[r][c] !== undefined) {
                    rows[r][c] = tableSlots.toInternal(ta.value);
                }
            });
        };

        var updateTableButtons = function () {
            var colCount = rows[0] ? rows[0].length : 0;
            if (addRowBtn) {
                addRowBtn.disabled = locked || rows.length >= MAX_TABLE_ROWS;
            }
            if (addColBtn) {
                addColBtn.disabled = locked || colCount >= MAX_TABLE_COLS;
            }
            if (insertGapBtn) {
                insertGapBtn.disabled = locked || tableSlots.slotCount() >= MAX_ITEMS;
            }
        };

        var tableSlots = createGapSlotEditor({
            emptyMessage: 'Belum ada kotak kosong. Klik sel tabel lalu tekan "+ Sisip Kotak Kosong".',
            mapTexts: function (fn) {
                rows = rows.map(function (row) {
                    return row.map(fn);
                });
            },
            collect: collectTableCells,
            render: function (forceKeys) {
                renderTableGrid(forceKeys);
            },
            onUpdateButtons: updateTableButtons,
            eachTextarea: function (fn) {
                Array.prototype.forEach.call(gridEl.querySelectorAll('textarea[data-cell-r]'), function (other) {
                    var or = parseInt(other.getAttribute('data-cell-r'), 10);
                    var oc = parseInt(other.getAttribute('data-cell-c'), 10);
                    if (rows[or] && rows[or][oc] !== undefined) {
                        fn(other, rows[or][oc]);
                    }
                });
            }
        });

        var renderTableGrid = function (forceKeys) {
            tableSlots.syncKeys(forceKeys);
            gridEl.innerHTML = '';

            var colCount = rows[0] ? rows[0].length : 1;
            var hasHeader = hasHeaderEl ? hasHeaderEl.checked : false;
            var table = el('table', { className: 'table table-bordered table-sm rs-builder-table mb-2' });

            // Column headers & remove column buttons
            var theadRow = el('tr', {}, [
                el('th', { className: 'rs-builder-row-ctrl text-muted small', text: 'Baris / Kolom' })
            ]);
            for (var c = 0; c < colCount; c++) {
                (function (colIdx) {
                    var delColBtn = el('button', {
                        type: 'button',
                        className: 'btn btn-outline-danger btn-sm py-0 px-1',
                        text: 'Hapus',
                        title: 'Hapus kolom ' + (colIdx + 1),
                        disabled: locked || colCount <= 1
                    });
                    delColBtn.addEventListener('click', function () {
                        collectKeys();
                        collectTableCells();
                        if (rows[0].length <= 1) {
                            return;
                        }
                        rows.forEach(function (r) { r.splice(colIdx, 1); });
                        if (lastFocus.c >= rows[0].length) {
                            lastFocus.c = rows[0].length - 1;
                        }
                        renderTableGrid(true);
                    });
                    theadRow.appendChild(el('th', {}, [
                        el('div', { className: 'd-flex justify-content-between align-items-center', style: 'gap: 4px' }, [
                            el('span', { className: 'small font-weight-bold', text: 'Kolom ' + (colIdx + 1) }),
                            delColBtn
                        ])
                    ]));
                })(c);
            }
            table.appendChild(el('thead', {}, [theadRow]));

            var tbody = el('tbody');
            rows.forEach(function (row, rIdx) {
                var tr = el('tr', { className: (rIdx === 0 && hasHeader) ? 'rs-builder-header-row' : '' });
                var moveBtns = createMoveButtons({
                    getList: function () { return rows; },
                    index: rIdx,
                    collect: collectTableCells,
                    render: renderTableGrid,
                    extraClass: 'py-0 px-1'
                });

                var delRowBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-danger btn-sm py-0 px-1',
                    text: 'Hapus',
                    disabled: locked || rows.length <= 1
                });
                delRowBtn.addEventListener('click', function () {
                    collectKeys();
                    collectTableCells();
                    if (rows.length <= 1) {
                        return;
                    }
                    rows.splice(rIdx, 1);
                    if (lastFocus.r >= rows.length) {
                        lastFocus.r = rows.length - 1;
                    }
                    renderTableGrid(true);
                });

                var rowLabel = (rIdx === 0 && hasHeader) ? 'Header' : ('Baris ' + (rIdx + 1));
                tr.appendChild(el('td', { className: 'rs-builder-row-ctrl' }, [
                    el('div', { className: 'small font-weight-bold mb-1', text: rowLabel }),
                    el('div', { className: 'd-flex flex-wrap', style: 'gap: 3px' }, [moveBtns.up, moveBtns.down, delRowBtn])
                ]));

                row.forEach(function (cell, cIdx) {
                    var ta = el('textarea', {
                        className: 'form-control form-control-sm rs-builder-cell',
                        rows: 2,
                        maxlength: 1000,
                        'data-cell-r': String(rIdx),
                        'data-cell-c': String(cIdx),
                        'aria-label': rowLabel + ', Kolom ' + (cIdx + 1),
                        disabled: locked
                    });
                    ta.value = tableSlots.toDisplay(cell);

                    ta.addEventListener('focus', function () {
                        lastFocus = { r: rIdx, c: cIdx };
                    });
                    ta.addEventListener('input', function () {
                        tableSlots.handleTextareaInput(ta, function (internal) {
                            rows[rIdx][cIdx] = internal;
                        });
                    });

                    tr.appendChild(el('td', {}, [ta]));
                });

                tbody.appendChild(tr);
            });

            table.appendChild(tbody);
            gridEl.appendChild(table);
        };

        var serializeTable = function () {
            var slotToIndex = tableSlots.prepareSerialize();

            serializedEl.innerHTML = '';
            rows.forEach(function (row, rIdx) {
                row.forEach(function (cell, cIdx) {
                    serializedEl.appendChild(el('input', {
                        type: 'hidden',
                        name: 'layout[rows][' + rIdx + '][' + cIdx + ']',
                        value: internalToNumeric(cell, slotToIndex)
                    }));
                });
            });
        };

        if (addRowBtn && !locked) {
            addRowBtn.addEventListener('click', function () {
                collectKeys();
                collectTableCells();
                if (rows.length >= MAX_TABLE_ROWS) {
                    return;
                }
                var colCount = rows[0] ? rows[0].length : 1;
                var newRow = [];
                for (var c = 0; c < colCount; c++) {
                    newRow.push('');
                }
                rows.push(newRow);
                renderTableGrid(true);
            });
        }

        if (addColBtn && !locked) {
            addColBtn.addEventListener('click', function () {
                collectKeys();
                collectTableCells();
                if (!rows[0] || rows[0].length >= MAX_TABLE_COLS) {
                    return;
                }
                rows.forEach(function (r) { r.push(''); });
                renderTableGrid(true);
            });
        }

        if (hasHeaderEl && !locked) {
            hasHeaderEl.addEventListener('change', function () {
                collectKeys();
                collectTableCells();
                renderTableGrid(false);
            });
        }

        if (insertGapBtn && !locked) {
            insertGapBtn.addEventListener('mousedown', function (e) {
                e.preventDefault();
            });
            insertGapBtn.addEventListener('click', function () {
                var targetR = Math.min(Math.max(lastFocus.r, 0), rows.length - 1);
                var targetC = Math.min(Math.max(lastFocus.c, 0), rows[targetR].length - 1);
                var selector = 'textarea[data-cell-r="' + targetR + '"][data-cell-c="' + targetC + '"]';
                tableSlots.insertGapAtCursor(
                    gridEl.querySelector(selector),
                    function (internal) {
                        rows[targetR][targetC] = internal;
                    },
                    function () {
                        return gridEl.querySelector(selector);
                    }
                );
            });
        }

        renderTableGrid(true);

        form.addEventListener('bundle:sync', function () {
            serializeTable();
        });

        form.addEventListener('submit', function (e) {
            serializeTable();
            if (tableSlots.slotCount() === 0) {
                blockSubmit(e, 'Sisipkan minimal satu kotak kosong (celah) di dalam sel tabel.');
            }
        });
        return;
    }

    // -----------------------------------------------------------------
    // 3. Builder flowchart (Run 9d)
    // -----------------------------------------------------------------
    if (builder === 'flowchart') {
        var stepsEl = document.getElementById('builder-flowchart-steps');
        var serializedFlowEl = document.getElementById('builder-serialized-inputs');
        var addStepBtn = document.getElementById('builder-flow-add-step');
        if (!stepsEl || !serializedFlowEl) {
            return;
        }

        var flowItems = asArray(state.items);
        var rawSteps = state.layout && Array.isArray(state.layout.steps) ? state.layout.steps : [];
        var steps = [];
        if (rawSteps.length > 0) {
            rawSteps.slice(0, MAX_FLOW_STEPS).forEach(function (step) {
                steps.push({
                    heading: step && step.heading ? String(step.heading) : '',
                    body: initTextTokensToSlots(step && step.body ? step.body : '', flowItems)
                });
            });
        } else {
            steps = [
                { heading: '', body: '' },
                { heading: '', body: '' }
            ];
        }

        var collectFlowSteps = function () {
            Array.prototype.forEach.call(stepsEl.querySelectorAll('[data-flow-step]'), function (card) {
                var idx = parseInt(card.getAttribute('data-flow-step'), 10);
                if (!steps[idx]) {
                    return;
                }
                var headingInput = card.querySelector('[data-flow-field="heading"]');
                var bodyInput = card.querySelector('[data-flow-field="body"]');
                steps[idx] = {
                    heading: headingInput ? headingInput.value : '',
                    body: bodyInput ? flowSlots.toInternal(bodyInput.value) : ''
                };
            });
        };

        var updateFlowButtons = function () {
            if (addStepBtn) {
                addStepBtn.disabled = locked || steps.length >= MAX_FLOW_STEPS;
            }
            Array.prototype.forEach.call(stepsEl.querySelectorAll('[data-flow-insert-gap]'), function (btn) {
                btn.disabled = locked || flowSlots.slotCount() >= MAX_ITEMS;
            });
        };

        var flowSlots = createGapSlotEditor({
            emptyMessage: 'Belum ada kotak kosong. Klik "+ Sisip Kotak Kosong" pada salah satu langkah di atas.',
            mapTexts: function (fn) {
                steps = steps.map(function (step) {
                    return {
                        heading: step.heading,
                        body: fn(step.body)
                    };
                });
            },
            collect: collectFlowSteps,
            render: function (forceKeys) {
                renderFlowSteps(forceKeys);
            },
            onUpdateButtons: updateFlowButtons,
            eachTextarea: function (fn) {
                Array.prototype.forEach.call(stepsEl.querySelectorAll('[data-flow-step]'), function (otherCard) {
                    var oi = parseInt(otherCard.getAttribute('data-flow-step'), 10);
                    var otherTa = otherCard.querySelector('[data-flow-field="body"]');
                    if (otherTa && steps[oi]) {
                        fn(otherTa, steps[oi].body);
                    }
                });
            }
        });

        var renderFlowSteps = function (forceKeys) {
            flowSlots.syncKeys(forceKeys);
            stepsEl.innerHTML = '';

            steps.forEach(function (step, sIdx) {
                if (sIdx > 0) {
                    var arrowWrap = el('div', { className: 'rs-builder-flow-arrow', 'aria-hidden': 'true' });
                    arrowWrap.innerHTML = '<svg width="20" height="24" viewBox="0 0 20 24" fill="none" xmlns="http://www.w3.org/2000/svg">'
                        + '<path d="M10 2V19M10 19L4 13M10 19L16 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                    stepsEl.appendChild(arrowWrap);
                }

                var moveBtns = createMoveButtons({
                    getList: function () { return steps; },
                    index: sIdx,
                    collect: collectFlowSteps,
                    render: renderFlowSteps
                });

                var delBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-danger btn-sm',
                    text: 'Hapus',
                    disabled: locked || steps.length <= 1
                });
                delBtn.addEventListener('click', function () {
                    collectKeys();
                    collectFlowSteps();
                    if (steps.length <= 1) {
                        return;
                    }
                    steps.splice(sIdx, 1);
                    renderFlowSteps(true);
                });

                var headingId = 'flow_step_' + sIdx + '_heading';
                var bodyId = 'flow_step_' + sIdx + '_body';

                var headingInput = el('input', {
                    type: 'text',
                    id: headingId,
                    className: 'form-control',
                    maxlength: 150,
                    placeholder: 'contoh: Stage ' + (sIdx + 1),
                    'data-flow-field': 'heading',
                    disabled: locked
                });
                headingInput.value = step.heading || '';
                headingInput.addEventListener('input', function () {
                    steps[sIdx].heading = headingInput.value;
                });

                var bodyInput = el('textarea', {
                    id: bodyId,
                    rows: 3,
                    className: 'form-control',
                    maxlength: 1000,
                    placeholder: 'Tulis isi langkah di sini...',
                    'data-flow-field': 'body',
                    disabled: locked
                });
                bodyInput.value = flowSlots.toDisplay(step.body);

                bodyInput.addEventListener('input', function () {
                    flowSlots.handleTextareaInput(bodyInput, function (internal) {
                        steps[sIdx].body = internal;
                    });
                });

                var insertStepGapBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-primary btn-sm',
                    text: '+ Sisip Kotak Kosong',
                    'data-flow-insert-gap': true,
                    disabled: locked || flowSlots.slotCount() >= MAX_ITEMS
                });
                insertStepGapBtn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                });
                insertStepGapBtn.addEventListener('click', function () {
                    flowSlots.insertGapAtCursor(
                        bodyInput,
                        function (internal) {
                            steps[sIdx].body = internal;
                        },
                        function () {
                            var nextCard = stepsEl.querySelector('[data-flow-step="' + sIdx + '"]');
                            return nextCard ? nextCard.querySelector('[data-flow-field="body"]') : null;
                        }
                    );
                });

                var card = el('div', { className: 'card mb-1', 'data-flow-step': String(sIdx) }, [
                    el('div', { className: 'card-header py-2 d-flex flex-wrap justify-content-between align-items-center', style: 'gap: .5rem' }, [
                        el('strong', { text: 'Langkah ' + (sIdx + 1) }),
                        el('div', { className: 'd-flex', style: 'gap: 4px' }, [moveBtns.up, moveBtns.down, delBtn])
                    ]),
                    el('div', { className: 'card-block py-2' }, [
                        el('div', { className: 'form-group mb-2' }, [
                            el('label', { 'for': headingId, text: 'Label tahap (opsional)' }),
                            headingInput
                        ]),
                        el('div', { className: 'form-group mb-0' }, [
                            el('div', { className: 'd-flex flex-wrap justify-content-between align-items-center mb-1', style: 'gap: .5rem' }, [
                                el('label', { 'for': bodyId, className: 'mb-0', text: 'Isi langkah' }),
                                insertStepGapBtn
                            ]),
                            bodyInput
                        ])
                    ])
                ]);

                stepsEl.appendChild(card);
            });
        };

        var serializeFlowchart = function () {
            var slotToIndex = flowSlots.prepareSerialize();

            serializedFlowEl.innerHTML = '';
            steps.forEach(function (step, sIdx) {
                serializedFlowEl.appendChild(el('input', {
                    type: 'hidden',
                    name: 'layout[steps][' + sIdx + '][heading]',
                    value: step.heading || ''
                }));
                serializedFlowEl.appendChild(el('input', {
                    type: 'hidden',
                    name: 'layout[steps][' + sIdx + '][body]',
                    value: internalToNumeric(step.body, slotToIndex)
                }));
            });
        };

        if (addStepBtn && !locked) {
            addStepBtn.addEventListener('click', function () {
                collectKeys();
                collectFlowSteps();
                if (steps.length >= MAX_FLOW_STEPS) {
                    return;
                }
                steps.push({ heading: '', body: '' });
                renderFlowSteps(true);
            });
        }

        renderFlowSteps(true);

        form.addEventListener('bundle:sync', function () {
            serializeFlowchart();
        });

        form.addEventListener('submit', function (e) {
            serializeFlowchart();
            var hasEmptyBody = steps.some(function (s) { return String(s.body || '').trim() === ''; });
            if (hasEmptyBody) {
                blockSubmit(e, 'Isi setiap langkah diagram alur wajib diisi.');
                return;
            }
            if (flowSlots.slotCount() === 0) {
                blockSubmit(e, 'Sisipkan minimal satu kotak kosong (celah) di dalam langkah diagram alur.');
            }
        });
    }

    // ==================== Builder 4: diagram_pins (Run 9e) ====================

    if (builder === 'diagram_pins') {
        var canvasEl = document.getElementById('builder-pin-canvas');
        var emptyEl = document.getElementById('builder-pin-empty');
        var imgEl = document.getElementById('builder-pin-img');
        var layerEl = document.getElementById('builder-pin-layer');
        var listEl = document.getElementById('builder-pin-list');
        var serializedPinEl = document.getElementById('builder-serialized-inputs');
        var fileInput = form.querySelector('input[type="file"][name="image"]');
        var removeImageCheckbox = document.getElementById('remove_image');
        if (!canvasEl || !imgEl || !layerEl || !listEl || !serializedPinEl) {
            return;
        }

        var isMatch = state.mechanism === 'match';
        var objectUrl = null;
        var justDragged = false;

        var round2 = function (n) {
            return Math.round(n * 100) / 100;
        };

        var clampPct = function (n) {
            var v = Number(n);
            if (isNaN(v)) {
                return 0;
            }
            return round2(Math.max(0, Math.min(100, v)));
        };

        var letterOf = function (idx) {
            return String.fromCharCode(65 + idx);
        };

        var currentPoolCount = function () {
            var inputs = form.querySelectorAll('#bundle-pool [data-pool-text]');
            if (inputs.length > 0) {
                return inputs.length;
            }
            var rawPool = asArray(state.pool);
            return rawPool.length > 0 ? rawPool.length : 3;
        };

        var pins = [];
        var rawLayout = state.layout && typeof state.layout === 'object' ? state.layout : {};
        var rawPins = asArray(rawLayout.pins);
        var rawItems = asArray(state.items);
        rawPins.forEach(function (p, idx) {
            if (!p || typeof p !== 'object') {
                return;
            }
            var item = rawItems[idx] || {};
            pins.push({
                x: clampPct(p.x),
                y: clampPct(p.y),
                prompt: item.prompt || '',
                keys: item.keys || '',
                correct: item.correct || '',
                explanation: item.explanation || ''
            });
        });

        var hasActiveImage = function () {
            if (fileInput && fileInput.files && fileInput.files.length > 0) {
                return true;
            }
            return !!state.imageUrl && !(removeImageCheckbox && removeImageCheckbox.checked);
        };

        var syncCanvasImage = function () {
            if (fileInput && fileInput.files && fileInput.files.length > 0) {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                }
                objectUrl = URL.createObjectURL(fileInput.files[0]);
                imgEl.src = objectUrl;
                canvasEl.hidden = false;
                if (emptyEl) {
                    emptyEl.hidden = true;
                }
                return;
            }

            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }

            if (state.imageUrl && !(removeImageCheckbox && removeImageCheckbox.checked)) {
                imgEl.src = state.imageUrl;
                canvasEl.hidden = false;
                if (emptyEl) {
                    emptyEl.hidden = true;
                }
            } else {
                imgEl.removeAttribute('src');
                canvasEl.hidden = true;
                if (emptyEl) {
                    emptyEl.hidden = false;
                }
            }
        };

        var collectPinRows = function () {
            Array.prototype.forEach.call(listEl.querySelectorAll('[data-pin-row]'), function (row) {
                var idx = parseInt(row.getAttribute('data-pin-row'), 10);
                if (!pins[idx]) {
                    return;
                }
                var promptIn = row.querySelector('[data-pin-field="prompt"]');
                var keysIn = row.querySelector('[data-pin-field="keys"]');
                var correctIn = row.querySelector('[data-pin-field="correct"]');
                var expIn = row.querySelector('[data-pin-field="explanation"]');
                if (promptIn) {
                    pins[idx].prompt = promptIn.value;
                }
                if (keysIn) {
                    pins[idx].keys = keysIn.value;
                }
                if (correctIn) {
                    pins[idx].correct = correctIn.value;
                }
                if (expIn) {
                    pins[idx].explanation = expIn.value;
                }
            });
        };

        var serializePins = function () {
            collectPinRows();
            serializedPinEl.innerHTML = '';
            pins.forEach(function (pin, idx) {
                serializedPinEl.appendChild(el('input', {
                    type: 'hidden',
                    name: 'layout[pins][' + idx + '][x]',
                    value: String(clampPct(pin.x))
                }));
                serializedPinEl.appendChild(el('input', {
                    type: 'hidden',
                    name: 'layout[pins][' + idx + '][y]',
                    value: String(clampPct(pin.y))
                }));
            });
        };

        var coordsFromClient = function (clientX, clientY) {
            var rect = imgEl.getBoundingClientRect();
            if (!rect.width || !rect.height) {
                return null;
            }
            return {
                x: clampPct(((clientX - rect.left) / rect.width) * 100),
                y: clampPct(((clientY - rect.top) / rect.height) * 100)
            };
        };

        var renderMarkers = function () {
            layerEl.innerHTML = '';
            pins.forEach(function (pin, idx) {
                var num = getStartNumber() + idx;
                var marker = el('button', {
                    type: 'button',
                    className: 'rs-pin-marker',
                    text: String(num),
                    style: 'left: ' + pin.x + '%; top: ' + pin.y + '%;',
                    'data-pin-idx': String(idx),
                    'aria-label': 'Pin nomor ' + num + ' (' + pin.x + '%, ' + pin.y + '%)'
                });

                if (!locked) {
                    var startDrag = function (startX, startY, moveEventName, upEventName, getPoint, pointerId) {
                        var moved = false;
                        marker.classList.add('is-dragging');

                        var onMove = function (ev) {
                            var pt = getPoint(ev);
                            if (!pt) {
                                return;
                            }
                            if (Math.abs(pt.x - startX) > 3 || Math.abs(pt.y - startY) > 3) {
                                moved = true;
                            }
                            var coords = coordsFromClient(pt.x, pt.y);
                            if (!coords) {
                                return;
                            }
                            pins[idx].x = coords.x;
                            pins[idx].y = coords.y;
                            marker.style.left = coords.x + '%';
                            marker.style.top = coords.y + '%';
                            var badge = listEl.querySelector('[data-pin-coord="' + idx + '"]');
                            if (badge) {
                                badge.textContent = '(' + coords.x + '%, ' + coords.y + '%)';
                            }
                        };

                        var onUp = function () {
                            marker.classList.remove('is-dragging');
                            window.removeEventListener(moveEventName, onMove);
                            window.removeEventListener(upEventName, onUp);
                            if (pointerId !== null && marker.releasePointerCapture) {
                                try {
                                    marker.releasePointerCapture(pointerId);
                                } catch (_) {
                                    // ignore
                                }
                            }
                            if (moved) {
                                justDragged = true;
                                window.setTimeout(function () { justDragged = false; }, 50);
                                serializePins();
                            }
                        };

                        window.addEventListener(moveEventName, onMove);
                        window.addEventListener(upEventName, onUp);
                    };

                    if (window.PointerEvent) {
                        marker.addEventListener('pointerdown', function (ev) {
                            ev.preventDefault();
                            ev.stopPropagation();
                            if (marker.setPointerCapture) {
                                try {
                                    marker.setPointerCapture(ev.pointerId);
                                } catch (_) {
                                    // ignore
                                }
                            }
                            startDrag(ev.clientX, ev.clientY, 'pointermove', 'pointerup', function (e) {
                                return { x: e.clientX, y: e.clientY };
                            }, ev.pointerId);
                        });
                    } else {
                        marker.addEventListener('mousedown', function (ev) {
                            ev.preventDefault();
                            ev.stopPropagation();
                            startDrag(ev.clientX, ev.clientY, 'mousemove', 'mouseup', function (e) {
                                return { x: e.clientX, y: e.clientY };
                            }, null);
                        });
                    }
                }

                marker.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    if (justDragged) {
                        return;
                    }
                    var row = listEl.querySelector('[data-pin-row="' + idx + '"]');
                    if (row) {
                        row.scrollIntoView({ block: 'nearest' });
                        var focusable = row.querySelector('[data-pin-field="keys"], [data-pin-field="correct"]');
                        if (focusable && !focusable.disabled) {
                            focusable.focus();
                        }
                    }
                });

                layerEl.appendChild(marker);
            });
        };

        var renderPinList = function () {
            listEl.innerHTML = '';
            if (pins.length === 0) {
                listEl.appendChild(el('p', {
                    className: 'text-muted mb-0',
                    text: 'Belum ada pin. Klik pada gambar di atas untuk menambahkan pin soal pertama.'
                }));
                serializePins();
                form.dispatchEvent(new CustomEvent('bundle:items-count-change'));
                return;
            }

            var poolCount = currentPoolCount();

            pins.forEach(function (pin, idx) {
                var num = getStartNumber() + idx;
                var moveBtns = createMoveButtons({
                    getList: function () { return pins; },
                    index: idx,
                    collect: collectPinRows,
                    render: function () { renderAll(); }
                });

                var delBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-danger btn-sm',
                    text: 'Hapus',
                    disabled: locked
                });
                delBtn.addEventListener('click', function () {
                    collectPinRows();
                    pins.splice(idx, 1);
                    renderAll();
                });

                var promptId = 'pin_' + idx + '_prompt';
                var promptInput = el('input', {
                    type: 'text',
                    id: promptId,
                    name: 'items[' + idx + '][prompt]',
                    className: 'form-control',
                    maxlength: 255,
                    placeholder: 'contoh: Area dekat pintu utara (opsional)',
                    'data-pin-field': 'prompt',
                    disabled: locked
                });
                promptInput.value = pin.prompt || '';

                var answerGroup;
                if (isMatch) {
                    var selectId = 'pin_' + idx + '_correct';
                    var selectEl = el('select', {
                        id: selectId,
                        name: 'items[' + idx + '][correct]',
                        className: 'form-control no-select2',
                        style: 'max-width: 10rem',
                        'data-pin-field': 'correct',
                        disabled: locked
                    });
                    selectEl.appendChild(el('option', { value: '', text: '- pilih huruf -' }));
                    for (var j = 0; j < poolCount; j++) {
                        var ltr = letterOf(j);
                        var opt = el('option', { value: ltr, text: ltr });
                        opt.selected = pin.correct === ltr;
                        selectEl.appendChild(opt);
                    }
                    answerGroup = el('div', { className: 'form-group mb-2' }, [
                        el('label', { 'for': selectId, text: 'Huruf jawaban benar (dari daftar pilihan bersama)' }),
                        selectEl
                    ]);
                } else {
                    var keysId = 'pin_' + idx + '_keys';
                    var keysInput = el('textarea', {
                        id: keysId,
                        name: 'items[' + idx + '][keys]',
                        rows: 2,
                        className: 'form-control',
                        placeholder: 'contoh: library',
                        'data-pin-field': 'keys',
                        disabled: locked
                    });
                    keysInput.value = pin.keys || '';
                    var previewEl = el('small', { className: 'form-text text-muted', 'data-key-preview': true });
                    keysInput.addEventListener('input', function () {
                        pins[idx].keys = keysInput.value;
                        keyPreview(keysInput, previewEl);
                    });
                    keyPreview(keysInput, previewEl);
                    answerGroup = el('div', { className: 'form-group mb-2' }, [
                        el('label', { 'for': keysId, text: 'Kunci jawaban (satu per baris; baris berikutnya = alternatif)' }),
                        keysInput,
                        previewEl
                    ]);
                }

                var expId = 'pin_' + idx + '_explanation';
                var expInput = el('textarea', {
                    id: expId,
                    name: 'items[' + idx + '][explanation]',
                    rows: 2,
                    className: 'form-control',
                    'data-pin-field': 'explanation',
                    disabled: locked
                });
                expInput.value = pin.explanation || '';

                var coordBadge = el('span', {
                    className: 'small text-muted ml-2',
                    'data-pin-coord': String(idx),
                    text: '(' + pin.x + '%, ' + pin.y + '%)'
                });

                var rowCard = el('div', { className: 'card mb-3', 'data-pin-row': String(idx) }, [
                    el('div', { className: 'card-header py-2 d-flex flex-wrap justify-content-between align-items-center', style: 'gap: .5rem' }, [
                        el('div', {}, [el('strong', { text: 'Pin #' + num }), coordBadge]),
                        el('div', { className: 'd-flex', style: 'gap: 4px' }, [moveBtns.up, moveBtns.down, delBtn])
                    ]),
                    el('div', { className: 'card-block py-2' }, [
                        el('div', { className: 'form-group mb-2' }, [
                            el('label', { 'for': promptId, text: 'Label petunjuk singkat (opsional)' }),
                            promptInput
                        ]),
                        answerGroup,
                        el('div', { className: 'form-group mb-0' }, [
                            el('label', { 'for': expId, text: 'Pembahasan (opsional)' }),
                            expInput
                        ])
                    ])
                ]);

                listEl.appendChild(rowCard);
            });

            serializePins();
            form.dispatchEvent(new CustomEvent('bundle:items-count-change'));
        };

        var renderAll = function () {
            renderMarkers();
            renderPinList();
        };

        if (!locked) {
            canvasEl.addEventListener('click', function (ev) {
                if (justDragged || ev.target.closest('.rs-pin-marker')) {
                    return;
                }
                if (pins.length >= MAX_ITEMS) {
                    if (window.rsAlert) {
                        window.rsAlert({ icon: 'warning', title: 'Batas tercapai', text: 'Satu bundle maksimal memiliki ' + MAX_ITEMS + ' pin.' });
                    }
                    return;
                }
                var coords = coordsFromClient(ev.clientX, ev.clientY);
                if (!coords) {
                    return;
                }
                collectPinRows();
                pins.push({ x: coords.x, y: coords.y, prompt: '', keys: '', correct: '', explanation: '' });
                renderAll();
                var addedRow = listEl.querySelector('[data-pin-row="' + (pins.length - 1) + '"]');
                if (addedRow) {
                    var input = addedRow.querySelector('[data-pin-field="keys"], [data-pin-field="correct"]');
                    if (input && !input.disabled) {
                        input.focus();
                    }
                }
            });
        }

        if (fileInput) {
            fileInput.addEventListener('change', syncCanvasImage);
        }
        if (removeImageCheckbox) {
            removeImageCheckbox.addEventListener('change', syncCanvasImage);
        }
        form.addEventListener('bundle:image-staged', function (ev) {
            if (ev && ev.detail && ev.detail.url) {
                state.imageUrl = ev.detail.url;
                syncCanvasImage();
            }
        });
        if (isMatch) {
            form.addEventListener('bundle:pool-change', function () {
                collectPinRows();
                renderPinList();
            });
        }

        if (startNumberInput) {
            var onStartNumberChange = function () {
                collectPinRows();
                renderAll();
            };
            startNumberInput.addEventListener('input', onStartNumberChange);
            startNumberInput.addEventListener('change', onStartNumberChange);
        }

        window.addEventListener('beforeunload', function () {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }
        });

        syncCanvasImage();
        renderAll();

        form.addEventListener('bundle:sync', function () {
            serializePins();
        });

        form.addEventListener('submit', function (e) {
            serializePins();
            if (!locked && !hasActiveImage()) {
                blockSubmit(e, 'Gambar denah/diagram wajib diunggah untuk tipe soal ini.');
                return;
            }
            if (!locked && pins.length === 0) {
                blockSubmit(e, 'Tambahkan minimal satu pin di atas gambar sebelum menyimpan.');
            }
        });
    }
})();
