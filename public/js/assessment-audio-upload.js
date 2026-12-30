/*
 * Unggah audio Assessment bertahap: file dipotong 2 MB (File.slice), dikirim berurutan,
 * tiap potongan diulang sampai 3x bila gagal, lalu server menggabung dan memeriksa isinya.
 * Hasilnya token di input tersembunyi `audio_token`; bundle atau part menyimpan audio saat form disimpan.
 */
(function () {
    'use strict';

    var boxes = document.querySelectorAll('[data-audio-upload]');
    if (!boxes.length) {
        return;
    }

    var ZERO_ID = '00000000-0000-0000-0000-000000000000';
    var MAX_BYTES = 50 * 1024 * 1024;
    var RETRIES = 3;

    function resolveCsrf(form) {
        var fromAttr = form.getAttribute('data-csrf');
        if (fromAttr) {
            return fromAttr;
        }
        var tokenField = form.querySelector('input[name="_token"]');
        if (tokenField && tokenField.value) {
            return tokenField.value;
        }
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function initBox(box) {
        var form = box.closest('form');
        if (!form) {
            return;
        }

        var csrf = resolveCsrf(form);
        var input = box.querySelector('[data-audio-file]') || box.querySelector('input[type="file"]');
        var tokenInput = box.querySelector('[data-audio-token]');
        var durationInput = box.querySelector('[data-audio-duration]');
        var progress = box.querySelector('[data-audio-progress]');
        var bar = progress ? progress.querySelector('.progress-bar') : null;
        var statusEl = box.querySelector('[data-audio-status]');
        var cancelBtn = box.querySelector('[data-audio-cancel]');
        var preview = box.querySelector('[data-audio-preview]');
        if (!input || !tokenInput || !durationInput || !progress || !bar || !statusEl || !cancelBtn || !preview) {
            return;
        }

        var doneText = box.getAttribute('data-audio-done-text') || 'Audio selesai diunggah. Simpan bundle untuk memakainya.';
        var uploading = false;
        var controller = null;
        var previewUrl = null;

        function setStatus(text, kind) {
            statusEl.textContent = text;
            statusEl.className = 'small mt-1' + (kind === 'error' ? ' text-danger' : kind === 'ok' ? ' text-success' : '');
        }

        function setProgress(percent) {
            var p = Math.max(0, Math.min(100, Math.round(percent)));
            bar.style.width = p + '%';
            bar.setAttribute('aria-valuenow', String(p));
            bar.textContent = p + '%';
        }

        function alertUser(text) {
            if (window.rsAlert) {
                window.rsAlert({ icon: 'warning', title: 'Audio', text: text });
            }
        }

        function chunkUrl(id, index) {
            return box.getAttribute('data-chunk-url').replace(ZERO_ID, id).replace(/\/0$/, '/' + index);
        }

        function completeUrl(id) {
            return box.getAttribute('data-complete-url').replace(ZERO_ID, id);
        }

        function messageFrom(res, body) {
            if (body && typeof body.message === 'string' && body.message !== '') {
                if (body.errors) {
                    var first = Object.keys(body.errors)[0];
                    if (first && body.errors[first][0]) {
                        return body.errors[first][0];
                    }
                }
                if (res.status !== 404 && res.status !== 403) {
                    return body.message;
                }
            }
            if (res.status === 404) { return 'Unggahan tidak ditemukan atau sudah kedaluwarsa. Pilih file lagi.'; }
            if (res.status === 403) { return 'Anda tidak berhak melanjutkan unggahan ini.'; }
            if (res.status === 413) { return 'Potongan file ditolak server karena terlalu besar.'; }
            if (res.status === 419) { return 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.'; }
            if (res.status === 429) { return 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.'; }
            return 'Audio gagal diunggah. Coba lagi.';
        }

        function UploadError(message, retry) {
            this.message = message;
            this.retry = retry;
        }

        function post(url, body) {
            return fetch(url, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                signal: controller.signal,
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            }).then(function (res) {
                return res.json().catch(function () { return null; }).then(function (data) {
                    if (!res.ok) {
                        // Galat validasi atau hak akses tidak berubah bila diulang; galat server dan 429 boleh diulang.
                        throw new UploadError(messageFrom(res, data), res.status >= 500 || res.status === 429);
                    }
                    return data || {};
                });
            }, function (err) {
                if (err && err.name === 'AbortError') {
                    throw err;
                }
                throw new UploadError('Koneksi terputus saat mengunggah audio.', true);
            });
        }

        function wait(ms) {
            return new Promise(function (resolve) { setTimeout(resolve, ms); });
        }

        function sendChunk(id, file, index, chunkBytes, attempt) {
            var data = new FormData();
            data.append('chunk', file.slice(index * chunkBytes, Math.min(file.size, (index + 1) * chunkBytes)), 'chunk');
            return post(chunkUrl(id, index), data).catch(function (err) {
                if (err instanceof UploadError && err.retry && attempt < RETRIES) {
                    setStatus('Potongan ' + (index + 1) + ' gagal, mencoba lagi (' + (attempt + 1) + '/' + RETRIES + ')...');
                    return wait(1000 * (attempt + 1)).then(function () {
                        return sendChunk(id, file, index, chunkBytes, attempt + 1);
                    });
                }
                throw err;
            });
        }

        function readDuration(file) {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
            previewUrl = URL.createObjectURL(file);
            durationInput.value = '';
            preview.onloadedmetadata = function () {
                if (isFinite(preview.duration) && preview.duration > 0) {
                    durationInput.value = String(Math.round(preview.duration));
                }
            };
            preview.src = previewUrl;
        }

        function finish(ok) {
            uploading = false;
            controller = null;
            cancelBtn.hidden = true;
            input.disabled = false;
            if (!ok) {
                progress.hidden = true;
                preview.hidden = true;
                tokenInput.value = '';
                durationInput.value = '';
                input.value = '';
            }
        }

        function upload(file) {
            uploading = true;
            controller = new AbortController();
            tokenInput.value = '';
            input.disabled = true;
            cancelBtn.hidden = false;
            progress.hidden = false;
            setProgress(0);
            setStatus('Menyiapkan unggahan...');
            readDuration(file);

            var start = new FormData();
            start.append('name', file.name);
            start.append('size', String(file.size));

            post(box.getAttribute('data-start-url'), start).then(function (data) {
                var id = data.upload_id;
                var chunkBytes = data.chunk_bytes;
                var total = Math.max(1, Math.ceil(file.size / chunkBytes));
                var index = 0;

                function next() {
                    if (index >= total) {
                        setStatus('Memeriksa file audio...');
                        return post(completeUrl(id), new FormData());
                    }
                    setStatus('Mengunggah potongan ' + (index + 1) + ' dari ' + total + '...');
                    return sendChunk(id, file, index, chunkBytes, 0).then(function () {
                        index++;
                        setProgress(index / total * 100);
                        return next();
                    });
                }

                return next();
            }).then(function (data) {
                tokenInput.value = data.path_token;
                setProgress(100);
                preview.hidden = false;
                setStatus(doneText, 'ok');
                var remove = box.querySelector('[data-audio-remove]') || box.querySelector('input[name="remove_audio"]');
                if (remove) {
                    remove.checked = false;
                }
                finish(true);
            }).catch(function (err) {
                if (err && err.name === 'AbortError') {
                    setStatus('Unggahan dibatalkan.');
                } else {
                    setStatus(err && err.message ? err.message : 'Audio gagal diunggah. Coba lagi.', 'error');
                }
                finish(false);
            });
        }

        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            if (!file) {
                return;
            }
            if (!/\.(mp3|m4a)$/i.test(file.name)) {
                input.value = '';
                alertUser('Format audio harus MP3 atau M4A.');
                return;
            }
            if (file.size > MAX_BYTES) {
                input.value = '';
                alertUser('Ukuran audio maksimal 50 MB.');
                return;
            }
            upload(file);
        });

        cancelBtn.addEventListener('click', function () {
            if (controller) {
                controller.abort();
            }
        });

        form.addEventListener('submit', function (e) {
            if (uploading) {
                e.preventDefault();
                alertUser('Audio masih diunggah. Tunggu sampai selesai atau batalkan unggahan dulu.');
                form.dispatchEvent(new CustomEvent('question:blocked'));
            }
        });
    }

    boxes.forEach(initBox);
})();
