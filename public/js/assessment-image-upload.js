/*
 * Unggah gambar sementara untuk bundle Assessment agar tidak hilang saat validasi form gagal.
 * Hasilnya token di input tersembunyi `image_token`; bundle memindahkan gambar ke disk public saat form disimpan.
 */
(function () {
    'use strict';

    var box = document.querySelector('[data-image-upload]');
    var form = document.getElementById('assessment-bundle-form');
    if (!box || !form) {
        return;
    }

    var MAX_BYTES = 2 * 1024 * 1024;
    var csrf = form.getAttribute('data-csrf');
    var uploadUrl = box.getAttribute('data-upload-url');

    var input = document.getElementById('image');
    var tokenInput = box.querySelector('[data-image-token]');
    var statusEl = box.querySelector('[data-image-status]');
    var previewWrap = box.querySelector('[data-image-preview-wrap]');
    var previewImg = box.querySelector('[data-image-preview]');

    if (!input || !tokenInput || !statusEl || !uploadUrl) {
        return;
    }

    var uploading = false;

    function setStatus(text, kind) {
        statusEl.textContent = text;
        statusEl.className = 'small mt-1' + (kind === 'error' ? ' text-danger' : kind === 'ok' ? ' text-success' : '');
    }

    function alertUser(text) {
        if (window.rsAlert) {
            window.rsAlert({ icon: 'warning', title: 'Gambar', text: text });
        }
    }

    function messageFrom(res, body) {
        if (body && body.errors) {
            var first = Object.keys(body.errors)[0];
            if (first && body.errors[first][0]) {
                return body.errors[first][0];
            }
        }
        if (body && typeof body.message === 'string' && body.message !== '' && res.status !== 403 && res.status !== 404) {
            return body.message;
        }
        if (res.status === 413) { return 'Ukuran gambar maksimal 2 MB.'; }
        if (res.status === 419) { return 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.'; }
        if (res.status === 429) { return 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.'; }
        return 'Gambar gagal diunggah. Coba lagi.';
    }

    function upload(file) {
        uploading = true;
        input.disabled = true;
        setStatus('Mengunggah gambar...');

        var data = new FormData();
        data.append('image', file);

        fetch(uploadUrl, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
        }).then(function (res) {
            return res.json().catch(function () { return null; }).then(function (json) {
                if (!res.ok) {
                    throw new Error(messageFrom(res, json));
                }
                return json || {};
            });
        }).then(function (json) {
            tokenInput.value = json.path_token || '';
            if (previewImg && previewWrap && json.preview_url) {
                previewImg.src = json.preview_url;
                previewWrap.hidden = false;
            }
            var label = json.name ? ' (' + json.name + ')' : '';
            setStatus('Gambar baru sudah diunggah' + label + ' dan tetap tersimpan. Simpan bundle untuk memakainya.', 'ok');
            var remove = document.getElementById('remove_image');
            if (remove) {
                remove.checked = false;
            }
            input.value = '';
            form.dispatchEvent(new CustomEvent('bundle:image-staged', { detail: { url: json.preview_url || '' } }));
        }).catch(function (err) {
            setStatus(err && err.message ? err.message : 'Gambar gagal diunggah. Coba lagi.', 'error');
            input.value = '';
        }).then(function () {
            uploading = false;
            input.disabled = false;
        });
    }

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) {
            return;
        }
        if (!/\.(jpe?g|png|gif)$/i.test(file.name)) {
            input.value = '';
            alertUser('Format gambar harus JPG, PNG, atau GIF.');
            return;
        }
        if (file.size > MAX_BYTES) {
            input.value = '';
            alertUser('Ukuran gambar maksimal 2 MB.');
            return;
        }
        upload(file);
    });

    form.addEventListener('submit', function (e) {
        if (uploading) {
            e.preventDefault();
            alertUser('Gambar masih diunggah. Tunggu sampai selesai dulu.');
            form.dispatchEvent(new CustomEvent('question:blocked'));
        }
    });
})();
