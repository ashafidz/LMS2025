@extends('layouts.app-layout')

@section('content')
<div class="pcoded-content">
    <x-dash.page-head title-id="quiz-title">
        <x-slot:title>{{ $attempt->quiz->title }}</x-slot:title>
        @unless ($is_preview)
            {{-- Preview has no timer: no empty pill --}}
            <x-slot:actions>
                <div class="rs-quiz-timer is-ok" id="quiz-timer"><i class="fa fa-clock-o" aria-hidden="true"></i> <span id="quiz-timer-text"></span></div>
            </x-slot:actions>
        @endunless
    </x-dash.page-head>
    <div class="pcoded-inner-content">
        <div class="main-body">
            <div class="page-wrapper">
                <div class="page-body">
                    @if($is_preview)
                        <div class="alert alert-warning rs-preview-note" role="status">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                            <strong>Mode Pratinjau</strong>
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-lg-9">
                            <form id="quiz-form" action="{{ route('student.quiz.submit', $is_preview ? 0 : $attempt->id) }}" method="POST">
                                @csrf
                                @if($is_preview)
                                    <input type="hidden" name="is_preview" value="true">
                                    <input type="hidden" name="quiz_id_preview" value="{{ $attempt->quiz->id }}">
                                @endif
                                <input type="hidden" name="expelled_by_violation" id="expelled-flag" value="0">
                                
                                <div class="card">
                                    <div class="card-header">
                                        <div class="progress">
                                            <div id="progress-bar" class="progress-bar" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                    </div>
                                    <div class="card-block">
                                        {{-- Render semua soal di sini, tapi disembunyikan --}}
                                        @foreach($attempt->quiz->questions as $index => $question)
                                            <div class="question-slide" id="question-{{ $index }}" data-question-id="{{ $question->id }}" style="{{ $index > 0 ? 'display: none;' : '' }}; min-height: 300px;">
                                                <h5>Soal {{ $index + 1 }} dari {{ $attempt->quiz->questions->count() }}</h5>
                                                <div class="lead rs-rich">{!! $question->displayText() !!}</div>
                                                <hr>
                                                <div class="options-list">
                                                    @if($question->question_type === 'multiple_choice_single' || $question->question_type === 'true_false')
                                                        @foreach($question->options as $option)
                                                        <div class="form-check ml-5"><input class="form-check-input" type="radio" name="answers[{{ $question->id }}]" id="opt-{{ $option->id }}" value="{{ $option->id }}"><label class="form-check-label rs-rich" for="opt-{{ $option->id }}">{!! $question->displayOption($option) !!}</label></div>
                                                        @endforeach
                                                    @elseif($question->question_type === 'multiple_choice_multiple')
                                                        @foreach($question->options as $option)
                                                        <div class="form-check ml-5">
                                                            <input class="form-check-input" type="checkbox" name="answers[{{ $question->id }}][]" id="opt-{{ $option->id }}" value="{{ $option->id }}">
                                                            <label class="form-check-label rs-rich" for="opt-{{ $option->id }}">{!! $question->displayOption($option) !!}</label>
                                                        </div>
                                                        @endforeach
                                                    @elseif($question->question_type === 'drag_and_drop')
                                                        <div class="drag-and-drop-container" style="line-height: 2.5;">{!! $question->displayTextWithBlanks(function ($blankId) use ($question) { $optionsHtml = '<option value="">-- Pilih Jawaban --</option>'; foreach ($question->options as $option) { $optionsHtml .= '<option value="' . $option->id . '">' . e($option->option_text) . '</option>'; } return '<select name="answers[' . $question->id . '][' . $blankId . ']" class="form-control d-inline-block" style="width: auto;">' . $optionsHtml . '</select>'; }) !!}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="card-footer d-flex justify-content-between">
                                        <button type="button" id="prev-btn" class="btn btn-secondary" style="display: none;">Sebelumnya</button>
                                        <button type="button" id="next-btn" class="btn btn-primary">Selanjutnya</button>
                                        {{-- DIUBAH: type dari "submit" menjadi "button" --}}
                                        <button type="button" id="finish-btn" class="btn btn-success" style="display: none;">Selesaikan Kuis</button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <div class="col-lg-3">
                            @if(!$is_preview && $attempt->quiz->securitySetting && $attempt->quiz->securitySetting->enable_camera_detection)
                            {{-- Camera Monitoring Preview --}}
                            <div class="card mb-3">
                                <div class="card-header bg-info text-white">
                                    <h6 class="mb-0"><i class="fa fa-video-camera"></i> Monitoring Kamera</h6>
                                </div>
                                <div class="card-block p-2">
                                    <div class="position-relative">
                                        <video id="camera-preview" autoplay playsinline style="width: 100%; border-radius: 5px; background: #000;"></video>
                                        <canvas id="camera-canvas" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; display: none;"></canvas>
                                        
                                        {{-- Calibration Overlay --}}
                                        <div id="camera-calibration-overlay" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); border-radius: 5px; display: flex; flex-direction: column; align-items: center; justify-content: center; z-index: 10;">
                                            <div style="color: #fff; text-align: center; padding: 10px;">
                                                <i class="fa fa-spinner fa-spin" style="font-size: 1.5rem; margin-bottom: 8px;"></i>
                                                <div style="font-size: 0.85rem; font-weight: 600;">Kalibrasi Kamera</div>
                                                <div style="font-size: 0.75rem; margin-top: 4px; opacity: 0.85;">Posisikan wajah Anda di depan kamera</div>
                                                <div id="calibration-countdown" style="font-size: 1.2rem; font-weight: 700; margin-top: 6px; color: #5bc0de;"></div>
                                            </div>
                                        </div>
                                        
                                        {{-- Status Indicator --}}
                                        <div id="camera-status" class="mt-2">
                                            <small class="text-muted">
                                                <span id="camera-status-icon" class="badge badge-secondary">
                                                    <i class="fa fa-circle"></i> Memuat...
                                                </span>
                                            </small>
                                        </div>

                                        {{-- Violation Counter --}}
                                        <div id="violation-stats" class="mt-2 p-2 bg-light rounded" style="font-size: 0.85rem;">
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Wajah tidak terdeteksi:</span>
                                                <strong id="face-not-detected-count">0</strong>
                                            </div>
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Pandangan ke kiri:</span>
                                                <strong id="look-left-count">0</strong>
                                            </div>
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Pandangan ke kanan:</span>
                                                <strong id="look-right-count">0</strong>
                                            </div>
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Pandangan ke bawah:</span>
                                                <strong id="look-down-count">0</strong>
                                            </div>
                                            <div class="d-flex justify-content-between">
                                                <span>Pandangan ke atas:</span>
                                                <strong id="look-up-count">0</strong>
                                            </div>
                                            <hr class="my-2">
                                            <div class="d-flex justify-content-between">
                                                <span><strong>Total Pelanggaran:</strong></span>
                                                <strong class="text-danger" id="total-camera-violations">0</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endif

                            <div class="card">
                                <div class="card-header">
                                    <h5>Navigasi Soal</h5>
                                </div>
                                <div class="card-block">
                                    <div id="question-navigation" class="d-flex flex-wrap">
                                        {{-- Tombol navigasi akan dibuat oleh JavaScript di sini --}}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- BARU: Tambahkan HTML untuk Modal Konfirmasi dan Modal Waktu Habis di sini --}}
<div class="modal fade" id="confirmSubmitModal" tabindex="-1" role="dialog" aria-labelledby="confirmSubmitModalLabel" aria-hidden="true">
    {{-- DIUBAH: Tambahkan kelas 'modal-dialog-centered' di sini --}}
    <div class="modal-dialog modal-dialog-centered" role="document"> 
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmSubmitModalLabel">Konfirmasi Penyelesaian Kuis</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                Apakah Anda yakin ingin menyelesaikan kuis ini? Jawaban tidak dapat diubah lagi setelahnya.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <button type="button" id="confirm-submit-btn" class="btn btn-success">Ya, Selesaikan</button>
            </div>
        </div>
    </div>
</div>
@endsection


@push('scripts')
{{-- MediaPipe Face Mesh CDN for Real Face Detection --}}
<script src="https://cdn.jsdelivr.net/npm/@mediapipe/face_mesh@0.4.1633559619/face_mesh.js" integrity="sha384-nKiz5QrpRlMQLw5nrZcprT7N9vmmAcIgV8TuGuep4x91V4JIPsXa+D44Wxj0guoa" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@mediapipe/camera_utils@0.3.1675466862/camera_utils.js" integrity="sha384-q1KhAZhJcJXr3zfC3Tz07pBqQSabwFIZhXlmlUAB8s0zk4ETWERkIKGBCFQ5Jc3e" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@mediapipe/drawing_utils@0.3.1675466124/drawing_utils.js" integrity="sha384-W/7NVG2tfN12ld8faSFVOZ/W4UHFHze98GqEUPTl8EjY9QDwCKQIzoCHp8/IlIIr" crossorigin="anonymous"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const questions = document.querySelectorAll('.question-slide');
    let currentQuestionIndex = 0;
    const progressBar = document.getElementById('progress-bar');
    const prevBtn = document.getElementById('prev-btn');
    const nextBtn = document.getElementById('next-btn');
    const finishBtn = document.getElementById('finish-btn');
    const questionNavContainer = document.getElementById('question-navigation');
    const form = document.getElementById('quiz-form');
    const isPreview = @json($is_preview);
    
    // BARU: Ambil elemen tombol dari modal
    const confirmSubmitBtn = document.getElementById('confirm-submit-btn');

    if (!isPreview) {
        const timerEl = document.getElementById('quiz-timer');
        const timerText = document.getElementById('quiz-timer-text');
        // Batas waktu dari server. clockOffset = selisih jam server dan jam perangkat saat halaman dimuat, sehingga
        // jam perangkat yang salah tidak berpengaruh. Date.now() tetap berjalan saat perangkat sleep (beda dengan
        // performance.now() di sebagian perangkat), jadi sisa waktu tetap benar setelah layar dikunci.
        const endTimeMs = @json($endTimeMs ?? null);
        const clockOffset = endTimeMs === null ? 0 : @json($serverNowMs ?? 0) - Date.now();
        const allowExceedTime = {{ $attempt->quiz->allow_exceed_time_limit ? 'true' : 'false' }};
        let timerInterval;

        // Warning levels (visual only): yellow at 5 minutes, red at 1 minute. Each toast shows once per attempt.
        const warnSeen = (n) => { try { return sessionStorage.getItem('rs-quiz-warn:{{ $attempt->id }}:' + n) === '1'; } catch (e) { return false; } };
        const warnMark = (n) => { try { sessionStorage.setItem('rs-quiz-warn:{{ $attempt->id }}:' + n, '1'); } catch (e) {} };
        const applyTimerLevel = (t) => {
            timerEl.classList.toggle('is-ok', t > 300);
            timerEl.classList.toggle('is-warn', t <= 300 && t > 60);
            timerEl.classList.toggle('is-danger', t <= 60);
            timerEl.classList.toggle('is-pulse', t <= 60 && t > 0);
            if (t <= 0 || typeof rsToast !== 'function') { return; }
            if (t <= 60) {
                if (!warnSeen(1)) {
                    warnMark(1); warnMark(5);
                    rsToast(allowExceedTime ? 'Sisa 1 menit.' : 'Sisa 1 menit. Jawaban terkirim otomatis saat waktu habis.', 'warning');
                }
            } else if (t <= 300 && !warnSeen(5)) {
                warnMark(5);
                rsToast('Sisa 5 menit. Periksa lagi jawabanmu.', 'warning');
            }
        };

        function startPersistentTimer() {
            if (endTimeMs === null) {
                timerText.innerText = "Tanpa Batas Waktu";
                return;
            }

            const updateTimer = () => {
                const serverNow = Date.now() + clockOffset;
                const timeRemaining = Math.round((endTimeMs - serverNow) / 1000);

                if (timeRemaining <= 0) {
                    if (!allowExceedTime) {
                        clearInterval(timerInterval);
                        timerText.innerText = "00:00";
                        applyTimerLevel(0);

                        // Kirim langsung tanpa alert(): alert menahan pengiriman sampai siswa menekan OK,
                        // sehingga jawaban bisa terlambat sampai di server.
                        timerText.innerText = "Waktu habis, mengirim jawaban...";
                        form.submit();
                        return;
                    }
                }
                
                const minutes = Math.floor(Math.abs(timeRemaining) / 60);
                const seconds = Math.abs(timeRemaining) % 60;
                const displayTime = `${timeRemaining < 0 ? '-' : ''}${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                
                timerText.innerText = displayTime;
                applyTimerLevel(timeRemaining);
            };
            
            updateTimer(); 
            timerInterval = setInterval(updateTimer, 1000);
        }
    }

    function createNavigation() {
        questions.forEach((question, index) => {
            const navBtn = document.createElement('button');
            navBtn.type = 'button';
            navBtn.className = 'btn btn-outline-secondary m-1';
            navBtn.innerText = index + 1;
            navBtn.dataset.index = index;
            navBtn.id = `nav-btn-${index}`;
            navBtn.addEventListener('click', () => {
                currentQuestionIndex = index;
                showQuestion(currentQuestionIndex);
            });
            questionNavContainer.appendChild(navBtn);
        });
    }

    function showQuestion(index) {
        questions.forEach((question, i) => {
            question.style.display = i === index ? 'block' : 'none';
        });
        updateUI();
    }
    
    function updateUI() {
        prevBtn.style.display = currentQuestionIndex > 0 ? 'inline-block' : 'none';
        nextBtn.style.display = currentQuestionIndex < questions.length - 1 ? 'inline-block' : 'none';
        finishBtn.style.display = currentQuestionIndex === questions.length - 1 ? 'inline-block' : 'none';
        updateNavigationStatus();
        updateProgressBar(); 
    }

    function updateNavigationStatus() {
        const navButtons = questionNavContainer.querySelectorAll('button');
        navButtons.forEach((btn, index) => {
            const questionSlide = document.getElementById(`question-${index}`);
            const inputs = questionSlide.querySelectorAll('input[type="radio"], input[type="checkbox"], select');
            let isAnswered = false;
            for (const input of inputs) {
                if (((input.type === 'radio' || input.type === 'checkbox') && input.checked) || (input.tagName === 'SELECT' && input.value !== '')) {
                    isAnswered = true;
                    break;
                }
            }
            if (index === currentQuestionIndex) {
                btn.className = 'btn btn-primary m-1';
            } else if (isAnswered) {
                btn.className = 'btn btn-success m-1';
            } else {
                btn.className = 'btn btn-outline-secondary m-1';
            }
        });
    }

    function updateProgressBar() {
        let answeredCount = 0;
        const totalQuestions = questions.length;
        questions.forEach((questionSlide) => {
            const inputs = questionSlide.querySelectorAll('input[type="radio"], input[type="checkbox"], select');
            let isAnswered = false;
            for (const input of inputs) {
                if (((input.type === 'radio' || input.type === 'checkbox') && input.checked) || (input.tagName === 'SELECT' && input.value !== '')) {
                    isAnswered = true;
                    break; 
                }
            }
            if (isAnswered) {
                answeredCount++;
            }
        });
        const progress = totalQuestions > 0 ? (answeredCount / totalQuestions) * 100 : 0;
        progressBar.style.width = `${progress}%`;
        progressBar.innerText = `${Math.round(progress)}%`;
        progressBar.setAttribute('aria-valuenow', progress);
    }

    nextBtn.addEventListener('click', () => {
        if (currentQuestionIndex < questions.length - 1) {
            currentQuestionIndex++;
            showQuestion(currentQuestionIndex);
        }
    });

    prevBtn.addEventListener('click', () => {
        if (currentQuestionIndex > 0) {
            currentQuestionIndex--;
            showQuestion(currentQuestionIndex);
        }
    });
    
    form.addEventListener('change', function() {
        updateNavigationStatus();
        updateProgressBar();
    });

    // --- BARU: Event Listeners untuk Modal ---

    // 1. Saat tombol "Selesaikan Kuis" diklik, tampilkan modal konfirmasi
    finishBtn.addEventListener('click', function() {
        $('#confirmSubmitModal').modal('show');
    });

    // 2. Saat tombol "Ya, Selesaikan" di dalam modal diklik, kirim form
    confirmSubmitBtn.addEventListener('click', function() {
        form.submit();
    });

    // --- INISIALISASI ---
    createNavigation();
    showQuestion(0);
    if (!isPreview) {
        startPersistentTimer(); 
    }

    // =====================================================================
    // TAB DETECTION - Page Visibility API
    // =====================================================================
    @php
        $hasTabDetection = !$is_preview 
            && $attempt->quiz->securitySetting 
            && $attempt->quiz->securitySetting->enable_tab_detection;
    @endphp
    
    console.log('🔍 Tab Detection Check:');
    console.log('  - Is Preview: {{ $is_preview ? "true" : "false" }}');
    console.log('  - Has Security Setting: {{ $attempt->quiz->securitySetting ? "true" : "false" }}');
    console.log('  - Tab Detection Enabled: {{ $hasTabDetection ? "true" : "false" }}');
    
    @if($hasTabDetection)
    
    console.log('✅ Tab Detection ACTIVE');
    
    let tabViolationCount = 0;
    const tabThreshold = {{ $attempt->quiz->securitySetting->tab_violation_threshold ?? 5 }};
    let isQuizBlocked = false;
    let isAutoSubmitting = false; // Flag untuk auto-submit

    console.log('  - Threshold: ' + tabThreshold);

    // Deteksi perpindahan tab/window
    document.addEventListener('visibilitychange', function() {
        console.log('👁️ Visibility changed. Document hidden:', document.hidden);
        
        if (document.hidden) {
            // User pindah tab atau minimize window
            console.log('⚠️ Tab switched or window minimized - Sending log to server...');
            
            // Kirim log ke server
            fetch('{{ route('student.quiz.log_tab_violation', $attempt) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    timestamp: new Date().toISOString()
                })
            })
            .then(response => {
                console.log('📡 Server response status:', response.status);
                return response.json();
            })
            .then(data => {
                console.log('📦 Server response data:', data);
                
                if (data.success) {
                    tabViolationCount = data.violation_count;
                    
                    // Jika melebihi threshold, blokir quiz
                    if (data.should_block) {
                        isQuizBlocked = true;
                        
                        // Tandai kuis dikeluarkan karena pelanggaran
                        document.getElementById('expelled-flag').value = '1';
                        document.querySelectorAll('input[type="radio"], input[type="checkbox"], textarea, input[type="text"]').forEach(input => {
                            input.disabled = true;
                        });

                        // Disable tombol navigasi
                        prevBtn.disabled = true;
                        nextBtn.disabled = true;
                        finishBtn.disabled = true;

                        // Tampilkan alert dengan countdown timer 5 detik
                        let timerInterval;
                        Swal.fire({
                            icon: 'error',
                            title: 'Kuis Diblokir!',
                            html: data.message + '<br><br><strong>Jawaban Anda akan otomatis dikirim dalam <span id="timer-countdown">5</span> detik...</strong>',
                            timer: 5000,
                            timerProgressBar: true,
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            showConfirmButton: false,
                            didOpen: () => {
                                const timerElement = document.getElementById('timer-countdown');
                                timerInterval = setInterval(() => {
                                    const timeLeft = Math.ceil(Swal.getTimerLeft() / 1000);
                                    if (timerElement) {
                                        timerElement.textContent = timeLeft;
                                    }
                                }, 100);
                            },
                            willClose: () => {
                                clearInterval(timerInterval);
                            }
                        }).then((result) => {
                            // Setelah timer habis, submit form otomatis
                            console.log('⏰ Timer habis - Auto submitting quiz...');
                            
                            // Set flag auto-submit
                            isAutoSubmitting = true;
                            
                            // Tampilkan loading
                            Swal.fire({
                                title: 'Mengirim Jawaban...',
                                text: 'Mohon tunggu, jawaban Anda sedang diproses.',
                                allowOutsideClick: false,
                                allowEscapeKey: false,
                                showConfirmButton: false,
                                didOpen: () => {
                                    Swal.showLoading();
                                }
                            });
                            
                            // Submit form
                            setTimeout(() => {
                                form.submit();
                            }, 500);
                        });

                        // Update tampilan tombol submit
                        finishBtn.innerHTML = '<i class="fa fa-lock"></i> Kuis Diblokir';
                        finishBtn.classList.remove('btn-success');
                        finishBtn.classList.add('btn-danger');

                        // Tampilkan pesan permanen di halaman
                        const alertDiv = document.createElement('div');
                        alertDiv.className = 'alert alert-danger text-center mt-3';
                        alertDiv.innerHTML = '<strong><i class="fa fa-exclamation-triangle"></i> Kuis telah diblokir karena terlalu banyak pelanggaran! Jawaban akan otomatis dikirim.</strong>';
                        document.querySelector('.card-block').prepend(alertDiv);
                        
                    } else {
                        // Tampilkan peringatan biasa (belum diblokir)
                        Swal.fire({
                            icon: 'warning',
                            title: 'Peringatan!',
                            text: data.message,
                            confirmButtonText: 'Mengerti',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                        });
                    }
                }
            })
            .catch(error => {
                console.error('❌ Error logging tab violation:', error);
            });
        } else {
            console.log('✅ Tab is now visible again');
        }
    });

    // Blokir submit jika quiz sudah diblokir (kecuali auto-submit)
    form.addEventListener('submit', function(e) {
        if (isQuizBlocked && !isAutoSubmitting) {
            e.preventDefault();
            Swal.fire({
                icon: 'error',
                title: 'Kuis Diblokir',
                text: 'Kuis telah diblokir! Silakan tunggu jawaban otomatis dikirim.',
                confirmButtonText: 'Tutup'
            });
        }
    });

    @endif
    // =====================================================================
    // END TAB DETECTION
    // =====================================================================
    
    @if(!$hasTabDetection)
    console.log('⚠️ Tab Detection NOT active');
    @endif

    // =====================================================================
    // CAMERA DETECTION - MediaPipe Face Detection
    // =====================================================================
    @php
        $hasCameraDetection = !$is_preview 
            && $attempt->quiz->securitySetting 
            && $attempt->quiz->securitySetting->enable_camera_detection;
    @endphp
    
    console.log('🎥 Camera Detection Check:');
    console.log('  - Has Camera Detection Setting: {{ $hasCameraDetection ? "true" : "false" }}');
    
    @if($hasCameraDetection)
    
    console.log('✅ Camera Detection ACTIVE');
    
    // Camera elements
    const cameraPreview = document.getElementById('camera-preview');
    const cameraStatusIcon = document.getElementById('camera-status-icon');
    
    // Violation counters
    const violationElements = {
        face_not_detected: document.getElementById('face-not-detected-count'),
        look_left: document.getElementById('look-left-count'),
        look_right: document.getElementById('look-right-count'),
        look_down: document.getElementById('look-down-count'),
        look_up: document.getElementById('look-up-count'),
        total: document.getElementById('total-camera-violations')
    };

    const cameraThreshold = {{ $attempt->quiz->securitySetting->camera_violation_threshold ?? 10 }};
    const detectionInterval = {{ $attempt->quiz->securitySetting->face_detection_interval_seconds ?? 5 }} * 1000;

    // Flag tipe pelanggaran yang aktif (dikonfigurasi instruktur)
    const detectFaceNotDetected = {{ ($attempt->quiz->securitySetting->detect_face_not_detected ?? true) ? 'true' : 'false' }};
    const detectLookLeft = {{ ($attempt->quiz->securitySetting->detect_look_left ?? true) ? 'true' : 'false' }};
    const detectLookRight = {{ ($attempt->quiz->securitySetting->detect_look_right ?? true) ? 'true' : 'false' }};
    const detectLookUp = {{ ($attempt->quiz->securitySetting->detect_look_up ?? true) ? 'true' : 'false' }};
    const detectLookDown = {{ ($attempt->quiz->securitySetting->detect_look_down ?? true) ? 'true' : 'false' }};
    const violationDuration = {{ $attempt->quiz->securitySetting->violation_duration_seconds ?? 3 }} * 1000;
    
    let isCameraBlocked = false;
    let violationCounts = {
        face_not_detected: 0,
        look_left: 0,
        look_right: 0,
        look_down: 0,
        look_up: 0,
        total: 0
    };

    console.log('  - Threshold:', cameraThreshold);
    console.log('  - Detection Interval:', detectionInterval / 1000, 'seconds');

    // MediaPipe Face Mesh variables
    let faceMesh = null;
    let camera = null;
    let lastViolationTime = 0;

    // Sustained violation tracking (durasi pelanggaran harus berlangsung sebelum dihitung)
    let sustainedViolationType = null;
    let sustainedViolationStart = 0;

    // === GRACE PERIOD / WARM-UP PHASE ===
    // Mencegah false-positive violation saat model MediaPipe masih loading & kalibrasi.
    // Warm-up baru selesai jika KEDUA syarat terpenuhi:
    //   1. Grace period timer sudah habis (minimum wait time)
    //   2. Minimal N frame deteksi wajah berhasil diterima (model benar-benar siap)
    const GRACE_PERIOD_MS = 10000; // 10 detik grace period setelah kamera aktif
    const WARMUP_FRAMES_REQUIRED = 5; // Minimal 5 frame deteksi wajah berhasil sebelum enforce
    let isWarmingUp = true; // Flag: apakah masih dalam fase kalibrasi
    let gracePeriodTimerExpired = false; // Flag: apakah timer sudah habis
    let cameraStartTime = 0; // Timestamp saat kamera mulai aktif
    let warmupSuccessFrames = 0; // Counter frame yang berhasil deteksi wajah saat warm-up
    let gracePeriodTimer = null; // Interval untuk countdown overlay

    // Calibration overlay elements
    const calibrationOverlay = document.getElementById('camera-calibration-overlay');
    const calibrationCountdown = document.getElementById('calibration-countdown');

    // Canvas untuk drawing
    const canvas = document.getElementById('camera-canvas');
    const canvasCtx = canvas ? canvas.getContext('2d') : null;

    // Real Face Detection dengan MediaPipe Face Mesh
    async function initializeCamera() {
        try {
            console.log('📷 Initializing MediaPipe Face Mesh...');
            
            // Initialize Face Mesh
            faceMesh = new FaceMesh({
                locateFile: (file) => {
                    return `https://cdn.jsdelivr.net/npm/@mediapipe/face_mesh@0.4.1633559619/${file}`;
                }
            });

            faceMesh.setOptions({
                maxNumFaces: 1,
                refineLandmarks: true,
                minDetectionConfidence: 0.5,
                minTrackingConfidence: 0.5
            });

            faceMesh.onResults(onFaceMeshResults);

            console.log('📷 Requesting camera access...');
            
            // Initialize camera
            camera = new Camera(cameraPreview, {
                onFrame: async () => {
                    await faceMesh.send({image: cameraPreview});
                },
                width: 320,
                height: 240
            });

            await camera.start();
            
            // Kamera aktif - mulai grace period
            cameraStartTime = Date.now();
            cameraStatusIcon.className = 'badge badge-warning';
            cameraStatusIcon.innerHTML = '<i class="fa fa-hourglass-half"></i> Kalibrasi...';
            
            console.log('✅ MediaPipe Face Mesh initialized - entering grace period (' + (GRACE_PERIOD_MS/1000) + 's)...');

            // Jalankan countdown visual pada overlay kalibrasi
            let remainingSec = Math.ceil(GRACE_PERIOD_MS / 1000);
            if (calibrationCountdown) calibrationCountdown.textContent = remainingSec + 's';

            gracePeriodTimer = setInterval(() => {
                remainingSec--;
                if (calibrationCountdown) calibrationCountdown.textContent = remainingSec > 0 ? remainingSec + 's' : '';
                if (remainingSec <= 0) {
                    clearInterval(gracePeriodTimer);
                }
            }, 1000);

            // Setelah grace period timer habis, set flag dan coba akhiri warm-up
            setTimeout(() => {
                gracePeriodTimerExpired = true;
                console.log('⏱️ Grace period timer expired. Warm-up frames so far:', warmupSuccessFrames + '/' + WARMUP_FRAMES_REQUIRED);
                tryEndWarmupPhase(); // Coba akhiri - akan berhasil hanya jika frame sudah cukup
            }, GRACE_PERIOD_MS);
            
        } catch (error) {
            console.error('❌ Camera/MediaPipe initialization failed:', error);
            cameraStatusIcon.className = 'badge badge-danger';
            cameraStatusIcon.innerHTML = '<i class="fa fa-times-circle"></i> Gagal';
            
            Swal.fire({
                icon: 'warning',
                title: 'Akses Kamera Diperlukan',
                text: 'Mohon izinkan akses kamera untuk melanjutkan kuis ini.',
                confirmButtonText: 'Coba Lagi'
            }).then(() => {
                initializeCamera();
            });
        }
    }

    /**
     * Mencoba mengakhiri fase warm-up / kalibrasi.
     * Hanya berhasil jika KEDUA syarat terpenuhi:
     *   1. Grace period timer sudah expired
     *   2. Sudah menerima cukup warm-up frames (model stabil)
     * 
     * Dipanggil dari 2 tempat:
     *   - setTimeout (saat timer habis)
     *   - onFaceMeshResults (saat frame baru masuk dan frame cukup)
     */
    function tryEndWarmupPhase() {
        if (!isWarmingUp) return; // Sudah selesai sebelumnya

        // Cek kedua syarat harus terpenuhi
        if (!gracePeriodTimerExpired) {
            console.log('⏳ Warm-up frames cukup tapi timer belum habis, tunggu...');
            return;
        }
        if (warmupSuccessFrames < WARMUP_FRAMES_REQUIRED) {
            console.log(`⏳ Timer sudah habis tapi frame belum cukup (${warmupSuccessFrames}/${WARMUP_FRAMES_REQUIRED}), tunggu...`);
            // Update overlay: beri tahu user model masih loading
            if (calibrationCountdown) calibrationCountdown.textContent = 'Mendeteksi wajah...';
            return;
        }

        // === Kedua syarat terpenuhi - akhiri warm-up ===
        isWarmingUp = false;
        console.log(`✅ Warm-up selesai! Timer: expired, Frames: ${warmupSuccessFrames}/${WARMUP_FRAMES_REQUIRED}`);

        // Sembunyikan overlay kalibrasi dengan fade-out
        if (calibrationOverlay) {
            calibrationOverlay.style.transition = 'opacity 0.5s ease';
            calibrationOverlay.style.opacity = '0';
            setTimeout(() => {
                calibrationOverlay.style.display = 'none';
            }, 500);
        }

        // Update badge status
        cameraStatusIcon.className = 'badge badge-success';
        cameraStatusIcon.innerHTML = '<i class="fa fa-circle"></i> Aktif';

        // Reset semua tracking state agar bersih setelah warm-up
        sustainedViolationType = null;
        sustainedViolationStart = 0;
        lastViolationTime = Date.now(); // Reset agar interval dimulai fresh

        console.log('🟢 Deteksi pelanggaran kamera sekarang AKTIF');
    }

    // Callback saat AI Face Mesh berhasil mendeteksi wajah di frame video
    function onFaceMeshResults(results) {
        // Jika kuis sudah diblokir, tidak perlu cek lagi
        if (isCameraBlocked) return;

        // Sesuaikan ukuran canvas dengan ukuran video kamera
        if (canvas && cameraPreview.videoWidth > 0) {
            canvas.width = cameraPreview.videoWidth;
            canvas.height = cameraPreview.videoHeight;
        }

        // === WARM-UP PHASE: hitung frame sukses, jangan catat pelanggaran ===
        if (isWarmingUp) {
            if (results.multiFaceLandmarks && results.multiFaceLandmarks.length > 0) {
                warmupSuccessFrames++;
                console.log(`🔄 Warm-up frame ${warmupSuccessFrames}/${WARMUP_FRAMES_REQUIRED}`);
                
                // Coba akhiri warm-up jika frame sudah cukup DAN timer sudah habis
                if (warmupSuccessFrames >= WARMUP_FRAMES_REQUIRED) {
                    tryEndWarmupPhase();
                }
            }
            // Selama warm-up, JANGAN proses violation apapun
            return;
        }

        const now = Date.now();
        
        // Hanya cek setiap beberapa detik sesuai 'detectionInterval' (agar tidak membebani browser)
        if (now - lastViolationTime < detectionInterval) {
            return;
        }

        // Update timestamp agar check berikutnya menunggu interval penuh.
        // Tanpa ini, setelah 1x interval lewat, SEMUA frame berikutnya lolos check
        // dan counter seperti noFaceDetectedCount naik instant (bukan per-interval).
        lastViolationTime = now;

        // Tentukan jenis pelanggaran (jika ada)
        let violation = null;

        // Jika tidak ada wajah yang terlihat di kamera
        if (!results.multiFaceLandmarks || results.multiFaceLandmarks.length === 0) {
            if (detectFaceNotDetected) {
                violation = 'face_not_detected';
            }
            console.log('⚠️ Wajah tidak terlihat');
        } else {
            // Jika wajah terlihat - ambil data koordinat titik-titik wajah (Landmarks)
            const landmarks = results.multiFaceLandmarks[0];
            
            // Hitung arah kepala (menoleh atau menunduk) berdasarkan titik koordinat wajah
            const headPose = calculateHeadPose(landmarks);
            
            console.log('👤 Wajah Terdeteksi - Pose Kepalanya:', headPose);

            // Periksa apakah arah kepala melanggar aturan (terlalu jauh ke kiri/kanan/atas/bawah)
            violation = checkPoseViolation(headPose);
        }
        
        // === UNIFIED SUSTAINED VIOLATION TRACKING ===
        // Semua tipe pelanggaran (termasuk face_not_detected) menggunakan mekanisme yang sama.
        // Pelanggaran harus berlangsung selama 'violationDuration' detik sebelum dicatat.
        if (violation) {
            if (violationDuration <= 0) {
                // Durasi 0 = langsung dihitung sebagai pelanggaran
                console.log(`🚨 Pelanggaran Terdeteksi: ${violation}`);
                logCameraViolation(violation);
            } else if (sustainedViolationType === violation) {
                // Pelanggaran yang sama masih berlangsung - cek apakah sudah cukup lama
                const elapsed = now - sustainedViolationStart;
                if (elapsed >= violationDuration) {
                    console.log(`🚨 Pelanggaran Terdeteksi: ${violation} (berlangsung ${(elapsed/1000).toFixed(1)}s)`);
                    logCameraViolation(violation);
                    sustainedViolationType = null;
                    sustainedViolationStart = 0;
                } else {
                    console.log(`⏳ Pelanggaran ${violation} terdeteksi (${(elapsed/1000).toFixed(1)}s/${(violationDuration/1000)}s)`);
                }
            } else {
                // Pelanggaran baru terdeteksi - mulai hitung durasi
                sustainedViolationType = violation;
                sustainedViolationStart = now;
                console.log(`⏳ Mulai tracking pelanggaran: ${violation}`);
            }
        } else {
            // Tidak ada pelanggaran - reset tracking
            if (sustainedViolationType) {
                console.log(`✅ Pelanggaran ${sustainedViolationType} berhenti sebelum durasi tercapai`);
                sustainedViolationType = null;
                sustainedViolationStart = 0;
            }
        }
    }

    /**
     * Menghitung arah kepala (Head Pose) menggunakan rumus matematika sederhana
     * Berdasarkan posisi titik Hidung, Mata, Dagu, dan Mulut.
     */
    function calculateHeadPose(landmarks) {
        // Titik-titik referensi wajah dari MediaPipe
        const nose = landmarks[1];      // Ujung hidung
        const chin = landmarks[152];    // Dagu
        const leftEye = landmarks[33];  // Mata kiri (dari sisi kamera)
        const rightEye = landmarks[263]; // Mata kanan

        // Hitung Yaw (Gerakan horizontal: Kiri - Kanan)
        // Dihitung dari jarak hidung ke mata kiri vs jarak hidung ke mata kanan
        const eyeDistance = Math.abs(rightEye.x - leftEye.x);
        const noseToLeftEye = Math.abs(nose.x - leftEye.x);
        const noseToRightEye = Math.abs(nose.x - rightEye.x);
        
        let yaw = 0;
        if (eyeDistance > 0) {
            // Jika hidung lebih dekat ke salah satu mata, berarti kepala sedang menoleh
            yaw = (noseToRightEye - noseToLeftEye) / eyeDistance;
        }

        // Hitung Pitch (Gerakan vertikal: Atas - Bawah)
        // Dihitung dari perbandingan tinggi wajah dengan posisi mata vs hidung
        const faceHeight = Math.abs(chin.y - nose.y);
        const eyeToNose = Math.abs(nose.y - ((leftEye.y + rightEye.y) / 2));
        
        let pitch = 0;
        if (faceHeight > 0) {
            // Jika mata dan hidung terlalu dekat/jauh secara vertikal, berarti kepala menunduk/mendongak
            pitch = (eyeToNose / faceHeight) - 0.5; // Normalisasi dasar
        }

        return {
            yaw: yaw,   // Minus = Menoleh Kiri, Plus = Menoleh Kanan
            pitch: pitch // Minus = Melihat Atas, Plus = Melihat Bawah
        };
    }

    /**
     * Membandingkan hasil hitungan pose dengan batas toleransi (Threshold)
     */
    function checkPoseViolation(pose) {
        // BATAS TOLERANSI (Semakin kecil angkanya, semakin sensitif deteksinya)
        const YAW_THRESHOLD = 0.45;        // Ambang batas menoleh kiri/kanan (sebelumnya 0.3)
        const PITCH_UP_THRESHOLD = -0.3;   // Ambang batas melihat ke atas (sebelumnya -0.15)
        const PITCH_DOWN_THRESHOLD = 0.40; // Ambang batas melihat ke bawah/menunduk (sebelumnya 0.50)

        // Cek apakah menoleh ke kanan melewati batas
        if (detectLookRight && pose.yaw > YAW_THRESHOLD) {
            return 'look_right';
        }
        
        // Cek apakah menoleh ke kiri melewati batas
        if (detectLookLeft && pose.yaw < -YAW_THRESHOLD) {
            return 'look_left';
        }
        
        // Cek apakah melihat ke atas melewati batas
        if (detectLookUp && pose.pitch < PITCH_UP_THRESHOLD) {
            return 'look_up';
        }
        
        // Cek apakah menunduk melewati batas
        if (detectLookDown && pose.pitch > PITCH_DOWN_THRESHOLD) {
            return 'look_down';
        }

        return null; // Tidak ada pelanggaran yang signifikan
    }

    // Optional: Draw landmarks for debugging
    function drawFaceLandmarks(results) {
        if (!canvas || !canvasCtx) return;
        
        canvasCtx.save();
        canvasCtx.clearRect(0, 0, canvas.width, canvas.height);
        canvasCtx.drawImage(results.image, 0, 0, canvas.width, canvas.height);
        
        if (results.multiFaceLandmarks) {
            for (const landmarks of results.multiFaceLandmarks) {
                drawConnectors(canvasCtx, landmarks, FACEMESH_TESSELATION, {color: '#C0C0C070', lineWidth: 1});
                drawConnectors(canvasCtx, landmarks, FACEMESH_RIGHT_EYE, {color: '#FF3030'});
                drawConnectors(canvasCtx, landmarks, FACEMESH_LEFT_EYE, {color: '#30FF30'});
            }
        }
        
        canvasCtx.restore();
    }

    // Capture screenshot from video
    function captureScreenshot() {
        return new Promise((resolve, reject) => {
            try {
                // Create temporary canvas
                const tempCanvas = document.createElement('canvas');
                const tempCtx = tempCanvas.getContext('2d');
                
                // Set canvas size to the video, scaled down so the longest side is at most 480px (smaller upload)
                const maxSide = 480;
                const scale = Math.min(1, maxSide / Math.max(cameraPreview.videoWidth, cameraPreview.videoHeight));
                tempCanvas.width = Math.round(cameraPreview.videoWidth * scale);
                tempCanvas.height = Math.round(cameraPreview.videoHeight * scale);
                
                // Draw current video frame
                tempCtx.drawImage(cameraPreview, 0, 0, tempCanvas.width, tempCanvas.height);
                
                // Convert to blob (JPEG format, 0.6 quality)
                tempCanvas.toBlob((blob) => {
                    if (blob) {
                        console.log('📸 Screenshot captured:', blob.size, 'bytes');
                        resolve(blob);
                    } else {
                        reject(new Error('Failed to create blob'));
                    }
                }, 'image/jpeg', 0.6);
                
            } catch (error) {
                console.error('❌ Screenshot capture failed:', error);
                reject(error);
            }
        });
    }

    // Log camera violation ke server dengan screenshot
    async function logCameraViolation(violationType) {
        console.log(`⚠️ Camera violation detected: ${violationType}`);
        
        // === OPTIMISTIC UI UPDATE ===
        // Update counter langsung di client agar responsif, tanpa menunggu server.
        violationCounts[violationType] = (violationCounts[violationType] || 0) + 1;
        violationCounts.total = (violationCounts.total || 0) + 1;

        // Update tampilan UI secara instan
        if (violationElements[violationType]) {
            violationElements[violationType].textContent = violationCounts[violationType];
        }
        if (violationElements.total) {
            violationElements.total.textContent = violationCounts.total;
        }

        // Capture screenshot
        let screenshot = null;
        try {
            screenshot = await captureScreenshot();
            console.log('✅ Screenshot ready for upload');
        } catch (error) {
            console.warn('⚠️ Could not capture screenshot, continuing without it:', error);
        }

        // Prepare FormData untuk kirim file
        const formData = new FormData();
        formData.append('violation_type', violationType);
        formData.append('timestamp', new Date().toISOString());
        
        if (screenshot) {
            formData.append('screenshot', screenshot, `violation_${Date.now()}.jpg`);
        }
        
        fetch('{{ route('student.quiz.log_camera_violation', $attempt) }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            console.log('📦 Camera violation response:', data);
            
            if (data.success) {
                // Sync counter dari server (source of truth) untuk memastikan akurasi
                violationCounts = {
                    face_not_detected: data.violation_breakdown.face_not_detected,
                    look_left: data.violation_breakdown.look_left,
                    look_right: data.violation_breakdown.look_right,
                    look_down: data.violation_breakdown.look_down,
                    look_up: data.violation_breakdown.look_up,
                    total: data.violation_count
                };

                // Sync UI dari data server
                Object.keys(violationElements).forEach(key => {
                    if (violationElements[key]) {
                        violationElements[key].textContent = violationCounts[key] || 0;
                    }
                });

                // Check if should block
                if (data.should_block && !isCameraBlocked) {
                    handleCameraBlock();
                }
            }
        })
        .catch(error => {
            console.error('❌ Error logging camera violation:', error);
        });
    }

    // Handle camera block (similar to tab block)
    function handleCameraBlock() {
        isCameraBlocked = true;
        isQuizBlocked = true;
        
        // Tandai kuis dikeluarkan karena pelanggaran kamera
        document.getElementById('expelled-flag').value = '1';
        document.querySelectorAll('input[type="radio"], input[type="checkbox"], textarea, input[type="text"]').forEach(input => {
            input.disabled = true;
        });

        prevBtn.disabled = true;
        nextBtn.disabled = true;
        finishBtn.disabled = true;

        // Show countdown alert
        let timerInterval;
        Swal.fire({
            icon: 'error',
            title: 'Kuis Diblokir - Pelanggaran Kamera!',
            html: 'Terlalu banyak pelanggaran terdeteksi pada kamera monitoring.<br><br><strong>Jawaban akan otomatis dikirim dalam <span id="camera-timer-countdown">5</span> detik...</strong>',
            timer: 5000,
            timerProgressBar: true,
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                const timerElement = document.getElementById('camera-timer-countdown');
                timerInterval = setInterval(() => {
                    const timeLeft = Math.ceil(Swal.getTimerLeft() / 1000);
                    if (timerElement) {
                        timerElement.textContent = timeLeft;
                    }
                }, 100);
            },
            willClose: () => {
                clearInterval(timerInterval);
            }
        }).then(() => {
            console.log('⏰ Camera block timer expired - Auto submitting...');
            
            isAutoSubmitting = true;
            
            Swal.fire({
                title: 'Mengirim Jawaban...',
                text: 'Mohon tunggu, jawaban Anda sedang diproses.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            setTimeout(() => {
                form.submit();
            }, 500);
        });
    }

    // Initialize camera when page loads
    console.log('🎬 Initializing camera system...');
    console.log('   Threshold:', cameraThreshold, 'violations');
    console.log('   Interval:', detectionInterval / 1000, 'seconds');
    
    // Wait a bit for page to fully load
    setTimeout(() => {
        console.log('⏰ Starting camera initialization...');
        initializeCamera();
    }, 1000);

    @endif
    // =====================================================================
    // END CAMERA DETECTION
    // =====================================================================
    
    @if(!$hasCameraDetection)
    console.log('⚠️ Camera Detection NOT active');
    @endif
});
</script>
@endpush