/*
 * Builder visual untuk bundle Bank Soal Assessment (K-19).
 * Run 9c: inline_gaps (Form/Note/Summary Completion).
 * Run 9d: table (Table Completion) & flowchart (Flow-chart Completion).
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
    if (builder !== 'inline_gaps' && builder !== 'table' && builder !== 'flowchart') {
        return;
    }

    var MAX_ITEMS = 50;
    var MAX_TABLE_ROWS = 15;
    var MAX_TABLE_COLS = 8;
    var MAX_FLOW_STEPS = 15;
    var locked = form.getAttribute('data-locked') === '1';
    var keysEl = document.getElementById('builder-gap-keys');
    if (!keysEl) {
        return;
    }

    var nextSlotId = 1;
    var slotMap = {};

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
                return '<span class="rs-gap-chip" data-gap-slot="' + slotId + '" contenteditable="false">[' + (idx + 1) + ']</span>';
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
                var label = '[' + (idx + 1) + ']';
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

        var activeTableSlots = [];
        var displayToSlot = {};
        var slotToDisplay = {};
        var lastFocus = { r: rows.length > 1 ? 1 : 0, c: 0 };

        var recomputeTableSlots = function () {
            var seen = {};
            var order = [];
            rows = rows.map(function (row) {
                return row.map(function (cell) {
                    return dedupeSlotsInText(cell, seen, order);
                });
            });
            displayToSlot = {};
            slotToDisplay = {};
            order.forEach(function (slotId, idx) {
                var num = String(idx + 1);
                displayToSlot[num] = slotId;
                slotToDisplay[slotId] = num;
            });
            return order;
        };

        var collectTableCells = function () {
            Array.prototype.forEach.call(gridEl.querySelectorAll('textarea[data-cell-r]'), function (ta) {
                var r = parseInt(ta.getAttribute('data-cell-r'), 10);
                var c = parseInt(ta.getAttribute('data-cell-c'), 10);
                if (rows[r] && rows[r][c] !== undefined) {
                    rows[r][c] = displayToInternal(ta.value, displayToSlot);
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
                insertGapBtn.disabled = locked || activeTableSlots.length >= MAX_ITEMS;
            }
        };

        var removeTableGap = function (slotId) {
            if (locked) {
                return;
            }
            collectKeys();
            collectTableCells();
            var pattern = new RegExp('\\{\\{' + slotId + '\\}\\}', 'g');
            rows = rows.map(function (row) {
                return row.map(function (cell) {
                    return cell.replace(pattern, '');
                });
            });
            renderTableGrid(true);
        };

        var syncTableKeys = function (forceRender) {
            var nextSlots = recomputeTableSlots();
            var changed = forceRender || nextSlots.join(',') !== activeTableSlots.join(',');
            if (changed) {
                collectKeys();
                activeTableSlots = nextSlots;
                renderKeyRows(
                    activeTableSlots,
                    removeTableGap,
                    'Belum ada kotak kosong. Klik sel tabel lalu tekan "+ Sisip Kotak Kosong".'
                );
            }
            updateTableButtons();
            return changed;
        };

        var renderTableGrid = function (forceKeys) {
            syncTableKeys(forceKeys);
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
                var upBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-secondary btn-sm py-0 px-1',
                    text: 'Naik',
                    disabled: locked || rIdx === 0
                });
                upBtn.addEventListener('click', function () {
                    collectKeys();
                    collectTableCells();
                    var tmp = rows[rIdx - 1];
                    rows[rIdx - 1] = rows[rIdx];
                    rows[rIdx] = tmp;
                    renderTableGrid(true);
                });

                var downBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-secondary btn-sm py-0 px-1',
                    text: 'Turun',
                    disabled: locked || rIdx === rows.length - 1
                });
                downBtn.addEventListener('click', function () {
                    collectKeys();
                    collectTableCells();
                    var tmp = rows[rIdx + 1];
                    rows[rIdx + 1] = rows[rIdx];
                    rows[rIdx] = tmp;
                    renderTableGrid(true);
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
                    el('div', { className: 'd-flex flex-wrap', style: 'gap: 3px' }, [upBtn, downBtn, delRowBtn])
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
                    ta.value = internalToDisplay(cell, slotToDisplay);

                    ta.addEventListener('focus', function () {
                        lastFocus = { r: rIdx, c: cIdx };
                    });
                    ta.addEventListener('input', function () {
                        var cursorPos = ta.selectionStart;
                        rows[rIdx][cIdx] = displayToInternal(ta.value, displayToSlot);
                        if (syncTableKeys(false)) {
                            Array.prototype.forEach.call(gridEl.querySelectorAll('textarea[data-cell-r]'), function (other) {
                                var or = parseInt(other.getAttribute('data-cell-r'), 10);
                                var oc = parseInt(other.getAttribute('data-cell-c'), 10);
                                var expected = internalToDisplay(rows[or][oc], slotToDisplay);
                                if (other.value !== expected) {
                                    other.value = expected;
                                    if (other === ta && typeof cursorPos === 'number') {
                                        var pos = Math.min(cursorPos, other.value.length);
                                        other.setSelectionRange(pos, pos);
                                    }
                                }
                            });
                        }
                    });

                    tr.appendChild(el('td', {}, [ta]));
                });

                tbody.appendChild(tr);
            });

            table.appendChild(tbody);
            gridEl.appendChild(table);
        };

        var serializeTable = function () {
            collectKeys();
            collectTableCells();
            syncTableKeys(true);

            var slotToIndex = {};
            activeTableSlots.forEach(function (slotId, idx) {
                slotToIndex[slotId] = idx;
            });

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
                if (activeTableSlots.length >= MAX_ITEMS) {
                    return;
                }
                collectKeys();
                collectTableCells();
                var targetR = Math.min(Math.max(lastFocus.r, 0), rows.length - 1);
                var targetC = Math.min(Math.max(lastFocus.c, 0), rows[targetR].length - 1);
                var ta = gridEl.querySelector('textarea[data-cell-r="' + targetR + '"][data-cell-c="' + targetC + '"]');
                if (!ta) {
                    return;
                }
                var inserted = insertTokenAtCursor(ta, displayToSlot);
                rows[targetR][targetC] = inserted.internal;
                renderTableGrid(true);

                var nextTa = gridEl.querySelector('textarea[data-cell-r="' + targetR + '"][data-cell-c="' + targetC + '"]');
                if (nextTa) {
                    nextTa.focus();
                    var marker = '[' + slotToDisplay[inserted.slotId] + ']';
                    var idx = nextTa.value.indexOf(marker);
                    if (idx !== -1) {
                        var pos = idx + marker.length;
                        nextTa.setSelectionRange(pos, pos);
                    }
                }
            });
        }

        renderTableGrid(true);

        form.addEventListener('bundle:sync', function () {
            serializeTable();
        });

        form.addEventListener('submit', function (e) {
            serializeTable();
            if (activeTableSlots.length === 0) {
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

        var activeFlowSlots = [];
        var flowDisplayToSlot = {};
        var flowSlotToDisplay = {};

        var recomputeFlowSlots = function () {
            var seen = {};
            var order = [];
            steps = steps.map(function (step) {
                return {
                    heading: step.heading,
                    body: dedupeSlotsInText(step.body, seen, order)
                };
            });
            flowDisplayToSlot = {};
            flowSlotToDisplay = {};
            order.forEach(function (slotId, idx) {
                var num = String(idx + 1);
                flowDisplayToSlot[num] = slotId;
                flowSlotToDisplay[slotId] = num;
            });
            return order;
        };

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
                    body: bodyInput ? displayToInternal(bodyInput.value, flowDisplayToSlot) : ''
                };
            });
        };

        var updateFlowButtons = function () {
            if (addStepBtn) {
                addStepBtn.disabled = locked || steps.length >= MAX_FLOW_STEPS;
            }
            Array.prototype.forEach.call(stepsEl.querySelectorAll('[data-flow-insert-gap]'), function (btn) {
                btn.disabled = locked || activeFlowSlots.length >= MAX_ITEMS;
            });
        };

        var removeFlowGap = function (slotId) {
            if (locked) {
                return;
            }
            collectKeys();
            collectFlowSteps();
            var pattern = new RegExp('\\{\\{' + slotId + '\\}\\}', 'g');
            steps.forEach(function (step) {
                step.body = step.body.replace(pattern, '');
            });
            renderFlowSteps(true);
        };

        var syncFlowKeys = function (forceRender) {
            var nextSlots = recomputeFlowSlots();
            var changed = forceRender || nextSlots.join(',') !== activeFlowSlots.join(',');
            if (changed) {
                collectKeys();
                activeFlowSlots = nextSlots;
                renderKeyRows(
                    activeFlowSlots,
                    removeFlowGap,
                    'Belum ada kotak kosong. Klik "+ Sisip Kotak Kosong" pada salah satu langkah di atas.'
                );
            }
            updateFlowButtons();
            return changed;
        };

        var renderFlowSteps = function (forceKeys) {
            syncFlowKeys(forceKeys);
            stepsEl.innerHTML = '';

            steps.forEach(function (step, sIdx) {
                if (sIdx > 0) {
                    var arrowWrap = el('div', { className: 'rs-builder-flow-arrow', 'aria-hidden': 'true' });
                    arrowWrap.innerHTML = '<svg width="20" height="24" viewBox="0 0 20 24" fill="none" xmlns="http://www.w3.org/2000/svg">'
                        + '<path d="M10 2V19M10 19L4 13M10 19L16 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                    stepsEl.appendChild(arrowWrap);
                }

                var upBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-secondary btn-sm',
                    text: 'Naik',
                    disabled: locked || sIdx === 0
                });
                upBtn.addEventListener('click', function () {
                    collectKeys();
                    collectFlowSteps();
                    var tmp = steps[sIdx - 1];
                    steps[sIdx - 1] = steps[sIdx];
                    steps[sIdx] = tmp;
                    renderFlowSteps(true);
                });

                var downBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-secondary btn-sm',
                    text: 'Turun',
                    disabled: locked || sIdx === steps.length - 1
                });
                downBtn.addEventListener('click', function () {
                    collectKeys();
                    collectFlowSteps();
                    var tmp = steps[sIdx + 1];
                    steps[sIdx + 1] = steps[sIdx];
                    steps[sIdx] = tmp;
                    renderFlowSteps(true);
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
                bodyInput.value = internalToDisplay(step.body, flowSlotToDisplay);

                bodyInput.addEventListener('input', function () {
                    var cursorPos = bodyInput.selectionStart;
                    steps[sIdx].body = displayToInternal(bodyInput.value, flowDisplayToSlot);
                    if (syncFlowKeys(false)) {
                        Array.prototype.forEach.call(stepsEl.querySelectorAll('[data-flow-step]'), function (otherCard) {
                            var oi = parseInt(otherCard.getAttribute('data-flow-step'), 10);
                            var otherTa = otherCard.querySelector('[data-flow-field="body"]');
                            if (!otherTa || !steps[oi]) {
                                return;
                            }
                            var expected = internalToDisplay(steps[oi].body, flowSlotToDisplay);
                            if (otherTa.value !== expected) {
                                otherTa.value = expected;
                                if (otherTa === bodyInput && typeof cursorPos === 'number') {
                                    var pos = Math.min(cursorPos, otherTa.value.length);
                                    otherTa.setSelectionRange(pos, pos);
                                }
                            }
                        });
                    }
                });

                var insertStepGapBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-outline-primary btn-sm',
                    text: '+ Sisip Kotak Kosong',
                    'data-flow-insert-gap': true,
                    disabled: locked || activeFlowSlots.length >= MAX_ITEMS
                });
                insertStepGapBtn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                });
                insertStepGapBtn.addEventListener('click', function () {
                    if (locked || activeFlowSlots.length >= MAX_ITEMS) {
                        return;
                    }
                    collectKeys();
                    collectFlowSteps();
                    var inserted = insertTokenAtCursor(bodyInput, flowDisplayToSlot);
                    steps[sIdx].body = inserted.internal;
                    renderFlowSteps(true);

                    var nextCard = stepsEl.querySelector('[data-flow-step="' + sIdx + '"]');
                    var nextTa = nextCard ? nextCard.querySelector('[data-flow-field="body"]') : null;
                    if (nextTa) {
                        nextTa.focus();
                        var marker = '[' + flowSlotToDisplay[inserted.slotId] + ']';
                        var idx = nextTa.value.indexOf(marker);
                        if (idx !== -1) {
                            var pos = idx + marker.length;
                            nextTa.setSelectionRange(pos, pos);
                        }
                    }
                });

                var card = el('div', { className: 'card mb-1', 'data-flow-step': String(sIdx) }, [
                    el('div', { className: 'card-header py-2 d-flex flex-wrap justify-content-between align-items-center', style: 'gap: .5rem' }, [
                        el('strong', { text: 'Langkah ' + (sIdx + 1) }),
                        el('div', { className: 'd-flex', style: 'gap: 4px' }, [upBtn, downBtn, delBtn])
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
            collectKeys();
            collectFlowSteps();
            syncFlowKeys(true);

            var slotToIndex = {};
            activeFlowSlots.forEach(function (slotId, idx) {
                slotToIndex[slotId] = idx;
            });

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
            if (activeFlowSlots.length === 0) {
                blockSubmit(e, 'Sisipkan minimal satu kotak kosong (celah) di dalam langkah diagram alur.');
            }
        });
    }
})();
