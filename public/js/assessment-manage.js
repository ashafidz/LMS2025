/**
 * Kelola Soal Assessment: seret bundle dari Bank Soal ke part, urutkan, lepas; urutkan part (profil custom);
 * tambah/hapus baris tabel konversi. Setiap perubahan susunan dikirim ke server lalu halaman dimuat ulang,
 * agar nomor soal dan label "sudah dipakai" selalu dari server. Butuh SortableJS dan rs-dialog.js.
 */
(function () {
    var root = document.getElementById('assessment-manage');
    if (!root) {
        return;
    }

    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var busy = false;

    function send(url, method, body) {
        return fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var errors = data.errors ? Object.values(data.errors).flat() : [];
                    throw new Error(errors[0] || data.message || 'Gagal menyimpan perubahan.');
                }
                return data;
            });
        });
    }

    function idsOf(list) {
        return Array.from(list.querySelectorAll(':scope > [data-id]')).map(function (el) {
            return parseInt(el.dataset.id, 10);
        });
    }

    function syncPart(list) {
        return send(list.dataset.syncUrl, 'PUT', { bundle_ids: idsOf(list) });
    }

    function run(task) {
        if (busy) {
            return;
        }
        busy = true;
        task().then(function () {
            window.location.reload();
        }).catch(function (error) {
            var done = function () { window.location.reload(); };
            if (window.rsAlert) {
                window.rsAlert({ text: error.message, icon: 'error' }).then(done, done);
            } else {
                done();
            }
        });
    }

    var partLists = Array.from(root.querySelectorAll('.js-part-bundles'));
    var bank = document.getElementById('assessment-bank-list');

    if (window.Sortable) {
        partLists.forEach(function (list) {
            new Sortable(list, {
                group: 'assessment-bundles',
                handle: '.js-bundle-drag',
                animation: 150,
                forceFallback: true,
                fallbackTolerance: 3,
                ghostClass: 'sortable-ghost',
                onAdd: function (evt) {
                    var from = evt.from;
                    run(function () {
                        // Pindah antar part: lepas dari part asal dulu, karena satu bundle hanya sekali per assessment.
                        var first = from.classList.contains('js-part-bundles') ? syncPart(from) : Promise.resolve();
                        return first.then(function () { return syncPart(list); });
                    });
                },
                onUpdate: function () {
                    run(function () { return syncPart(list); });
                }
            });
        });

        if (bank) {
            new Sortable(bank, {
                group: { name: 'assessment-bundles', pull: 'clone', put: false },
                sort: false,
                handle: '.js-bundle-drag',
                filter: '.is-used',
                forceFallback: true,
                fallbackTolerance: 3,
                ghostClass: 'sortable-ghost'
            });
        }

        var partContainer = document.getElementById('assessment-part-list');
        if (partContainer && root.dataset.reorderUrl) {
            new Sortable(partContainer, {
                handle: '.js-part-drag',
                animation: 150,
                forceFallback: true,
                fallbackTolerance: 3,
                ghostClass: 'sortable-ghost',
                onUpdate: function () {
                    var ids = Array.from(partContainer.querySelectorAll(':scope > [data-part-id]')).map(function (el) {
                        return parseInt(el.dataset.partId, 10);
                    });
                    run(function () { return send(root.dataset.reorderUrl, 'POST', { part_ids: ids }); });
                }
            });
        }
    }

    root.addEventListener('click', function (event) {
        var remove = event.target.closest('.js-remove-bundle');
        if (remove) {
            var list = remove.closest('.js-part-bundles');
            remove.closest('[data-id]').remove();
            run(function () { return syncPart(list); });
            return;
        }

        var attach = event.target.closest('.js-attach-bundle');
        if (attach && bank) {
            var target = root.querySelector('.js-part-bundles[data-part-id="' + bank.dataset.targetPart + '"]');
            if (!target) {
                return;
            }
            var item = document.createElement('li');
            item.dataset.id = attach.closest('[data-id]').dataset.id;
            target.appendChild(item);
            run(function () { return syncPart(target); });
            return;
        }

        var addRow = event.target.closest('.js-add-conversion-row');
        if (addRow) {
            var body = root.querySelector('.js-conversion-rows[data-section="' + addRow.dataset.section + '"]');
            var last = body.querySelector('tr:last-child');
            var index = parseInt(body.dataset.next, 10);
            var row = last.cloneNode(true);
            row.querySelectorAll('input').forEach(function (input) {
                input.value = '';
                input.name = input.name.replace(/\]\[\d+\]\[/, '][' + index + '][');
            });
            body.dataset.next = String(index + 1);
            body.appendChild(row);
            return;
        }

        var removeRow = event.target.closest('.js-remove-conversion-row');
        if (removeRow) {
            var tr = removeRow.closest('tr');
            if (tr.parentNode.children.length > 1) {
                tr.remove();
            } else {
                tr.querySelectorAll('input').forEach(function (input) { input.value = ''; });
            }
        }
    });
})();
