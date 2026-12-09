@extends('layouts.app-layout')

@section('content')
<div class="pcoded-content">
    <x-dash.page-head :crumbs="[['__home', route('instructor.dashboard')], ['Kursus Saya', route('instructor.courses.index')], [\Illuminate\Support\Str::limit($module->course->title, 30), route('instructor.courses.modules.index', $module->course)], [(Str::limit($module->title, 20)), null]]">
        <x-slot:context>Kursus: {{ $module->course->title }} &gt; Modul: {{ $module->title }}</x-slot:context>
        <x-slot:title>Kelola Pelajaran</x-slot:title>
        <x-slot:subtitle>Atur semua pelajaran untuk modul ini.</x-slot:subtitle>
    </x-dash.page-head>
    <div class="pcoded-inner-content">
        <div class="main-body">
            <div class="page-wrapper">
                <div class="page-body">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card">
                                <div class="card-header">
                                    <h5>Daftar Pelajaran</h5>
                                    <span>Seret dan lepas pelajaran untuk mengubah urutan.</span>
                                    <div class="card-header-right d-none d-md-block">
                                        <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#selectLessonTypeModal">
                                            <i class="bi bi-plus-lg text-white"></i> Buat Pelajaran Baru
                                        </button>
                                    </div>
                                </div>
                                <div class="card-block">
                                    <div class="d-block d-md-none mb-3">
                                        <button type="button" class="btn btn-primary w-100" data-toggle="modal" data-target="#selectLessonTypeModal">
                                            <i class="bi bi-plus-lg text-white me-1"></i> Buat Pelajaran Baru
                                        </button>
                                    </div>

                                    <div id="lesson-list">
                                        @forelse ($lessons as $lesson)
                                            <div class="card" data-id="{{ $lesson->id }}">
                                                <div class="card-body rs-row-card d-flex justify-content-between align-items-center p-3">
                                                    <div class="d-flex align-items-center overflow-hidden me-2 flex-grow-1" style="min-width: 0;">
                                                        <span class="rs-drag mr-3 flex-shrink-0" title="Tahan dan geser untuk mengubah urutan"><i class="fa fa-bars handle text-muted"></i></span>
                                                        <div class="text-truncate">
                                                            <strong class="d-block mb-1 text-truncate">{{ $lesson->title }}</strong>
                                                            @php
                                                                $typeChip = \App\Models\Lesson::typeLabel($lesson->lessonable_type);
                                                            @endphp
                                                            <span class="rs-chip">{{ $typeChip }}</span>
                                                        </div>
                                                    </div>
                                                    
                                                    @php $lessonType = strtolower(class_basename($lesson->lessonable_type)); @endphp
                                                    
                                                    <div class="d-flex align-items-center flex-shrink-0" style="gap: 5px;">
                                                        <!-- TOMBOL UTAMA (DI LUAR) - Muncul di Desktop -->
                                                        @if ($lessonType === 'quiz')
                                                            <a href="{{ route('student.quiz.start', ['quiz' => $lesson->lessonable, 'preview' => 'true']) }}" target="_blank" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Pratinjau Kuis">
                                                                <i class="bi bi-eye"></i> <span class="d-none d-xl-inline ms-1">Pratinjau</span>
                                                            </a>
                                                            <a href="{{ route('instructor.quiz.results', $lesson->lessonable) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Lihat Nilai Siswa">
                                                                <i class="fa fa-calculator"></i> <span class="d-none d-xl-inline ms-1">Nilai</span>
                                                            </a>
                                                            <a href="{{ route('instructor.quiz.security.edit', $lesson->lessonable) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Opsi Keamanan">
                                                                <i class="fa fa-shield"></i> <span class="d-none d-xl-inline ms-1">Keamanan</span>
                                                            </a>
                                                            <a href="{{ route('instructor.quiz.monitoring.review', $lesson->lessonable) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Hasil Pelanggaran">
                                                                <i class="fa fa-eye"></i> <span class="d-none d-xl-inline ms-1">Pelanggaran</span>
                                                            </a>
                                                            <a href="{{ route('instructor.quizzes.manage_questions', $lesson->lessonable) }}" class="btn btn-primary btn-sm" title="Kelola Soal">
                                                                <i class="fa fa-pencil-square"></i> <span class="d-none d-md-inline ms-1">Kelola Soal</span>
                                                            </a>
                                                        @else
                                                            <button class="btn btn-secondary btn-sm d-none d-lg-inline-block" type="button" data-toggle="modal" data-target="#previewModal-{{ $lesson->id }}" title="Pratinjau">
                                                                <i class="bi bi-eye"></i> <span class="d-none d-xl-inline ms-1">Pratinjau</span>
                                                            </button>
                                                            @if ($lessonType === 'assessment')
                                                                <a href="{{ route('instructor.assessments.results.index', $lesson->lessonable) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Lihat Hasil Siswa">
                                                                    <i class="fa fa-calculator"></i> <span class="d-none d-xl-inline ms-1">Hasil</span>
                                                                </a>
                                                                <a href="{{ route('instructor.assessments.writing.index', $lesson->lessonable) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Koreksi Writing">
                                                                    <i class="fa fa-check-square-o"></i> <span class="d-none d-xl-inline ms-1">Koreksi Writing</span>
                                                                </a>
                                                                <a href="{{ route('instructor.assessments.manage', $lesson->lessonable) }}" class="btn btn-primary btn-sm" title="Kelola Soal">
                                                                    <i class="fa fa-pencil-square"></i> <span class="d-none d-md-inline ms-1">Kelola Soal</span>
                                                                </a>
                                                            @elseif ($lessonType === 'lessonassignment')
                                                                <a href="{{ route('instructor.assignment.submissions', $lesson->lessonable) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Lihat Pengumpulan">
                                                                    <i class="fas fa-file-alt"></i> <span class="d-none d-xl-inline ms-1">Pengumpulan</span>
                                                                </a>
                                                            @elseif ($lessonType === 'lessonpoint')
                                                                <a href="{{ route('instructor.lesson_points.manage', $lesson) }}" class="btn btn-primary btn-sm d-none d-lg-inline-block" title="Kelola LessonPoin">
                                                                    <i class="bi bi-gear-fill"></i> <span class="d-none d-xl-inline ms-1">Poin</span>
                                                                </a>
                                                            @elseif ($lessonType === 'lessonpolling')
                                                                <a href="{{ route('instructor.lessons.polling.results', $lesson) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Lihat Hasil Polling">
                                                                    <i class="fa fa-bar-chart"></i> <span class="d-none d-xl-inline ms-1">Hasil Polling</span>
                                                                </a>
                                                            @elseif ($lessonType === 'lessonwordcloud')
                                                                <a href="{{ route('instructor.lessons.wordcloud.results', $lesson) }}" class="btn btn-secondary btn-sm d-none d-lg-inline-block" title="Lihat Hasil Word Cloud">
                                                                    <i class="fa fa-cloud"></i> <span class="d-none d-xl-inline ms-1">Hasil WordCloud</span>
                                                                </a>
                                                            @endif
                                                        @endif
                                                        
                                                        <div class="dropdown">
                                                            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-toggle="dropdown" aria-expanded="false" title="Aksi Lainnya" data-boundary="window">
                                                                <i class="fa fa-cog"></i>
                                                            </button>
                                                            <div class="dropdown-menu dropdown-menu-right shadow">
                                                                <!-- EDIT SELALU DI DALAM DROPDOWN -->
                                                                <a class="dropdown-item" href="{{ route('instructor.lessons.edit', $lesson) }}">
                                                                    <i class="fa fa-pencil text-primary me-2"></i> Edit Pelajaran
                                                                </a>
                                                                <div class="dropdown-divider"></div>
                                                                
                                                                <!-- MENU MOBILE (Disembunyikan di Desktop krn sdh ada di luar) -->
                                                                @if ($lessonType === 'quiz')
                                                                    <a class="dropdown-item d-lg-none" href="{{ route('student.quiz.start', ['quiz' => $lesson->lessonable, 'preview' => 'true']) }}" target="_blank"><i class="bi bi-eye text-primary me-2"></i> Pratinjau Kuis</a>
                                                                    <h6 class="dropdown-header d-lg-none">Laporan & Pengaturan</h6>
                                                                    <a class="dropdown-item d-lg-none" href="{{ route('instructor.quiz.results', $lesson->lessonable) }}"><i class="fa fa-calculator text-success me-2"></i> Lihat Nilai Siswa</a>
                                                                    <a class="dropdown-item d-lg-none" href="{{ route('instructor.quiz.security.edit', $lesson->lessonable) }}"><i class="fa fa-shield text-info me-2"></i> Opsi Keamanan Kuis</a>
                                                                    <a class="dropdown-item d-lg-none" href="{{ route('instructor.quiz.monitoring.review', $lesson->lessonable) }}"><i class="fa fa-eye text-warning me-2"></i> Hasil Pelanggaran</a>
                                                                @else
                                                                    <button class="dropdown-item d-lg-none" type="button" data-toggle="modal" data-target="#previewModal-{{ $lesson->id }}">
                                                                        <i class="bi bi-eye text-primary me-2"></i> Pratinjau
                                                                    </button>
                                                                    @if ($lessonType === 'assessment')
                                                                        <a class="dropdown-item d-lg-none" href="{{ route('instructor.assessments.results.index', $lesson->lessonable) }}"><i class="fa fa-calculator text-success me-2"></i> Lihat Hasil Siswa</a>
                                                                        <a class="dropdown-item d-lg-none" href="{{ route('instructor.assessments.writing.index', $lesson->lessonable) }}"><i class="fa fa-check-square-o text-info me-2"></i> Koreksi Writing</a>
                                                                    @endif
                                                                    @if ($lessonType === 'lessonassignment')
                                                                        <a class="dropdown-item d-lg-none" href="{{ route('instructor.assignment.submissions', $lesson->lessonable) }}"><i class="fas fa-file-alt text-success me-2"></i> Lihat Pengumpulan</a>
                                                                    @endif
                                                                    @if ($lessonType === 'lessonpoint')
                                                                        <a class="dropdown-item d-lg-none" href="{{ route('instructor.lesson_points.manage', $lesson) }}"><i class="bi bi-gear-fill text-info me-2"></i> Kelola LessonPoin</a>
                                                                    @endif
                                                                    @if ($lessonType === 'lessonpolling')
                                                                        <a class="dropdown-item d-lg-none" href="{{ route('instructor.lessons.polling.results', $lesson) }}"><i class="fa fa-bar-chart text-success me-2"></i> Lihat Hasil Polling</a>
                                                                    @endif
                                                                    @if ($lessonType === 'lessonwordcloud')
                                                                        <a class="dropdown-item d-lg-none" href="{{ route('instructor.lessons.wordcloud.results', $lesson) }}"><i class="fa fa-cloud text-info me-2"></i> Lihat Hasil Word Cloud</a>
                                                                    @endif
                                                                @endif
                                                                
                                                                <!-- DELETE SELALU DI DALAM DROPDOWN -->
                                                                <div class="dropdown-divider d-lg-none"></div>
                                                                <form action="{{ route('instructor.lessons.destroy', $lesson) }}" method="POST" data-confirm="Apakah Anda yakin ingin menghapus pelajaran ini? Poin siswa dari materi ini ikut terhapus." data-confirm-danger data-confirm-ok="Ya, hapus">
                                                                    @csrf @method('DELETE')
                                                                    <button type="submit" class="dropdown-item text-danger">
                                                                        <i class="fa fa-trash text-danger me-2"></i> Hapus Pelajaran
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @empty
                                            <div class="text-center">
                                                <p>Belum ada pelajaran di modul ini. Silakan buat yang pertama!</p>
                                            </div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="selectLessonTypeModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Pilih Tipe Pelajaran</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p>Silakan pilih tipe konten yang ingin Anda buat untuk pelajaran ini.</p>
                    <div class="list-group">
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'article']) }}" class="list-group-item list-group-item-action"><i class="bi bi-file-text"></i> <strong>Pelajaran Artikel</strong><br><small>Pelajaran berbasis teks dengan gambar.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'video']) }}" class="list-group-item list-group-item-action"><i class="bi bi-collection-play"></i> <strong>Pelajaran Video</strong><br><small>Unggah file video atau tautkan dari YouTube.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'document']) }}" class="list-group-item list-group-item-action"><i class="bi bi-file-earmark-pdf"></i> <strong>Pelajaran Dokumen (PDF)</strong><br><small>Unggah file PDF sebagai materi pelajaran.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'link']) }}" class="list-group-item list-group-item-action"><i class="bi bi-folder2-open"></i> <strong>Pelajaran Kumpulan Link</strong><br><small>Bagikan beberapa tautan/referensi eksternal.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'quiz']) }}" class="list-group-item list-group-item-action"><i class="bi bi-pencil-square"></i> <strong>Kuis</strong><br><small>Buat kuis untuk menguji pemahaman siswa.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'assessment']) }}" class="list-group-item list-group-item-action"><i class="bi bi-journal-check"></i> <strong>Assessment</strong><br><small>Tes bergaya IELTS dengan part, batas waktu, dan perkiraan band.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'assignment']) }}" class="list-group-item list-group-item-action"><i class="bi bi-clipboard2"></i> <strong>Tugas (Assignment)</strong><br><small>Berikan tugas yang memerlukan pengumpulan file.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'lessonpoin']) }}" class="list-group-item list-group-item-action"><i class="bi bi-chat-left-quote"></i> <strong>LessonPoint</strong><br><small>Buat sesi LessonPoin baru.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'polling']) }}" class="list-group-item list-group-item-action"><i class="bi bi-bar-chart-fill"></i> <strong>Polling</strong><br><small>Buat polling interaktif untuk siswa.</small></a>
                        <a href="{{ route('instructor.modules.lessons.create', ['module' => $module, 'type' => 'wordcloud']) }}" class="list-group-item list-group-item-action"><i class="bi bi-cloud-fill"></i> <strong>Word Cloud</strong><br><small>Kumpulkan kata-kata interaktif ke dalam Word Cloud.</small></a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @foreach ($lessons as $lesson)
        @if (strtolower(class_basename($lesson->lessonable_type)) !== 'quiz')
            @php $lessonType = strtolower(class_basename($lesson->lessonable_type)); @endphp
            <div class="modal fade" id="previewModal-{{ $lesson->id }}" tabindex="-1" role="dialog">
                <div class="modal-dialog modal-lg modal-dialog-centered {{ $lessonType === 'lessondocument' ? 'modal-preview-wide' : '' }}" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Pratinjau: {{ $lesson->title }}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">
                            @if (view()->exists('instructor.lessons.previews._' . $lessonType))
                                @include('instructor.lessons.previews._' . $lessonType, ['lesson' => $lesson, 'is_preview' => true])
                            @else
                                <p class="text-muted text-center">Pratinjau untuk tipe pelajaran '{{ $lessonType }}' belum tersedia.</p>
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
@endsection

@push('scripts')
    <style>
        /* Bootstrap 4.0 has no modal-xl; widen the document (PDF) preview */
        @media (min-width: 992px) {
            .modal-dialog.modal-preview-wide {
                max-width: 90vw;
            }
        }
        .sortable-ghost {
            opacity: 0.4;
            background-color: #f8f9fa;
            border: 2px dashed var(--rs-accent) !important;
        }
        .sortable-chosen {
            background-color: #e9ecef;
            box-shadow: 0 8px 20px rgba(0,0,0,0.15) !important;
        }
        .handle {
            cursor: grab !important;
        }
        .handle:active {
            cursor: grabbing !important;
        }
        #lesson-list .card {
            position: relative;
            z-index: 1;
        }
        #lesson-list .card:has(.dropdown.show),
        #lesson-list .card:has(.dropdown-menu.show),
        #lesson-list .card.is-dropdown-open {
            z-index: 1050 !important;
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" integrity="sha384-eeLEhtwdMwD3X9y+8P3Cn7Idl/M+w8H4uZqkgD/2eJVkWIN1yKzEj6XegJ9dL3q0" crossorigin="anonymous"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Pastikan z-index card yang membuka dropdown lebih tinggi agar menu tidak tertutup card di bawahnya
            if (typeof jQuery !== 'undefined') {
                $('#lesson-list').on('show.bs.dropdown', function (e) {
                    $(e.target).closest('.card').addClass('is-dropdown-open').css('z-index', 1050);
                });
                $('#lesson-list').on('hidden.bs.dropdown', function (e) {
                    $(e.target).closest('.card').removeClass('is-dropdown-open').css('z-index', '');
                });
            }

            document.addEventListener('show.bs.dropdown', function (e) {
                const card = e.target.closest('#lesson-list .card');
                if (card) {
                    card.classList.add('is-dropdown-open');
                    card.style.zIndex = '1050';
                }
            });
            document.addEventListener('hidden.bs.dropdown', function (e) {
                const card = e.target.closest('#lesson-list .card');
                if (card) {
                    card.classList.remove('is-dropdown-open');
                    card.style.zIndex = '';
                }
            });

            const el = document.getElementById('lesson-list');
            if (el) {
                const sortable = new Sortable(el, {
                    handle: '.rs-drag',
                    animation: 150,
                    delay: 120,
                    delayOnTouchOnly: true,
                    // Pointer-based dragging instead of the browser's native drag and drop, which is unreliable in
                    // Chrome on Linux (Wayland) and does not work with touch.
                    forceFallback: true,
                    fallbackClass: 'sortable-fallback',
                    fallbackTolerance: 3,
                    ghostClass: 'sortable-ghost',
                    chosenClass: 'sortable-chosen',
                    onEnd: function (evt) {
                        const lessonIds = Array.from(el.children).map(child => child.dataset.id);
                        fetch('{{ route("instructor.modules.lessons.reorder", $module) }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ lesson_ids: lessonIds })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if(data.status === 'success') { console.log(data.message); } 
                            else { rsAlert({ text: 'Gagal memperbarui urutan.', icon: 'error' }); }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            rsAlert({ text: 'Terjadi kesalahan.', icon: 'error' });
                        });
                    }
                });
            }
        });
    </script>
@endpush