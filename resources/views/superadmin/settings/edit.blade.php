@extends('layouts.app-layout')

@section('content')
    <div class="pcoded-content rs-page-form">
        <!-- Page-header start -->
        <x-dash.page-head :crumbs="[['__home', auth()->user()->hasRole('superadmin') ? route('superadmin.dashboard') : route('admin.dashboard')], ['Pengaturan', null]]">
            <x-slot:title>Pengaturan Situs</x-slot:title>
            <x-slot:subtitle>Kelola informasi umum, logo, pajak, dan biaya transaksi untuk situs Anda.</x-slot:subtitle>
        </x-dash.page-head>
        <!-- Page-header end -->

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div class="row">
                            <div class="col-sm-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Form Pengaturan Situs</h5>
                                    </div>
                                    <div class="card-block">
                                        @if ($errors->any())
                                            <div class="alert alert-danger">
                                                <ul>
                                                    @foreach ($errors->all() as $error)
                                                        <li>{{ $error }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif

                                        <form action="{{ auth()->user()->hasRole('superadmin') ? route('superadmin.settings.update') : route('admin.settings.update') }}" method="POST"
                                            enctype="multipart/form-data" class="rs-form">
                                            @csrf
                                            @method('PUT')

                                            {{-- ... (semua form-group tetap sama) ... --}}
                                            <h6 class="font-weight-bold">Informasi Umum & Perusahaan</h6>
                                            <hr>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Nama Website</label>
                                                <div class="col-sm-9">
                                                    <input type="text" name="site_name" class="form-control"
                                                        value="{{ old('site_name', $settings->site_name) }}" required>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Logo Saat Ini</label>
                                                <div class="col-sm-9">
                                                    @if ($settings->logo_path)
                                                        <img src="{{ Storage::url($settings->logo_path) }}" alt="Logo"
                                                            style="max-height: 50px; background-color: #f2f2f2; padding: 5px; border-radius: 5px;">
                                                    @else
                                                        <p class="text-muted">Belum ada logo.</p>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Unggah Logo Baru (Opsional)</label>
                                                <div class="col-sm-9">
                                                    <input type="file" name="logo" class="form-control"
                                                        accept="image/*">
                                                    <small class="form-text text-muted">Kosongkan jika tidak ingin mengubah
                                                        logo.</small>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Nama Perusahaan</label>
                                                <div class="col-sm-9">
                                                    <input type="text" name="company_name" class="form-control"
                                                        value="{{ old('company_name', $settings->company_name) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Alamat</label>
                                                <div class="col-sm-9">
                                                    <textarea name="address" class="form-control" rows="3">{{ old('address', $settings->address) }}</textarea>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">No. Telepon</label>
                                                <div class="col-sm-9">
                                                    <input type="text" name="phone" class="form-control"
                                                        value="{{ old('phone', $settings->phone) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">NPWP</label>
                                                <div class="col-sm-9">
                                                    <input type="text" name="npwp" class="form-control"
                                                        value="{{ old('npwp', $settings->npwp) }}">
                                                </div>
                                            </div>
                                            <h6 class="font-weight-bold mt-5">Kontak & Media Sosial</h6>
                                            <p>Kosongkan untuk menonaktifkan media sosial.</p>
                                            <hr>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Email Publik</label>
                                                <div class="col-sm-9">
                                                    <input type="email" name="email" class="form-control"
                                                        value="{{ old('email', $settings->email) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Link Facebook</label>
                                                <div class="col-sm-9">
                                                    <input type="url" name="facebook_url" class="form-control" placeholder="https://www.facebook.com/"
                                                        value="{{ old('facebook_url', $settings->facebook_url) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Link Twitter</label>
                                                <div class="col-sm-9">
                                                    <input type="url" name="twitter_url" class="form-control" placeholder="https://twitter.com/"
                                                        value="{{ old('twitter_url', $settings->twitter_url) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Link Instagram</label>
                                                <div class="col-sm-9">
                                                    <input type="url" name="instagram_url" class="form-control" placeholder="https://www.instagram.com/"
                                                        value="{{ old('instagram_url', $settings->instagram_url) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Link YouTube</label>
                                                <div class="col-sm-9">
                                                    <input type="url" name="youtube_url" class="form-control" placeholder="https://www.youtube.com/"
                                                        value="{{ old('youtube_url', $settings->youtube_url) }}">
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Link Video Beranda (Lihat Video)</label>
                                                <div class="col-sm-9">
                                                    <input type="url" name="hero_video_url" class="form-control" placeholder="https://www.youtube.com/watch?v=..."
                                                        value="{{ old('hero_video_url', $settings->hero_video_url) }}">
                                                    <small class="form-text text-muted">Tautan video untuk tombol "Lihat video" pada hero beranda publik. Kosongkan jika tidak ingin menampilkan tombol.</small>
                                                </div>
                                            </div>

                                            <h6 class="font-weight-bold mt-5">Pengaturan Keuangan</h6>
                                            <hr>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">PPN / VAT (%)</label>
                                                <div class="col-sm-9">
                                                    <input type="number" name="vat_percentage" class="form-control"
                                                        value="{{ old('vat_percentage', $settings->vat_percentage) }}"
                                                        required step="0.01">
                                                    <small class="form-text text-muted">Masukkan nilai persentase. Contoh:
                                                        11 untuk 11%.</small>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Biaya Transaksi Tetap (Rp)</label>
                                                <div class="col-sm-9">
                                                    <input type="number" name="transaction_fee_fixed"
                                                        class="form-control"
                                                        value="{{ old('transaction_fee_fixed', $settings->transaction_fee_fixed) }}"
                                                        required>
                                                    <small class="form-text text-muted">Biaya tetap yang ditambahkan ke
                                                        setiap transaksi. Masukkan 0 jika tidak ada.</small>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Biaya Transaksi Persen (%)</label>
                                                <div class="col-sm-9">
                                                    <input type="number" name="transaction_fee_percentage"
                                                        class="form-control"
                                                        value="{{ old('transaction_fee_percentage', $settings->transaction_fee_percentage) }}"
                                                        required step="0.01">
                                                    <small class="form-text text-muted">Biaya persentase yang ditambahkan
                                                        ke setiap transaksi. Masukkan 0 jika tidak ada.</small>
                                                </div>
                                            </div>

                                            {{-- BAGIAN BARU: PENGATURAN POIN --}}
                                            <h6 class="font-weight-bold mt-5">Pengaturan Gamifikasi Poin</h6>
                                            <hr>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Selesai Pelajaran
                                                    (Artikel)</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_article"
                                                        class="form-control"
                                                        value="{{ old('points_for_article', $settings->points_for_article) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Selesai Pelajaran
                                                    (Video)</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_video"
                                                        class="form-control"
                                                        value="{{ old('points_for_video', $settings->points_for_video) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Selesai Pelajaran
                                                    (Dokumen)</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_document"
                                                        class="form-control"
                                                        value="{{ old('points_for_document', $settings->points_for_document) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Lulus Kuis</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_quiz"
                                                        class="form-control"
                                                        value="{{ old('points_for_quiz', $settings->points_for_quiz) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Lulus Tugas</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_assignment"
                                                        class="form-control"
                                                        value="{{ old('points_for_assignment', $settings->points_for_assignment) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Menyelesaikan Polling</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_polling"
                                                        class="form-control"
                                                        value="{{ old('points_for_polling', $settings->points_for_polling) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Menyelesaikan Word Cloud</label>
                                                <div class="col-sm-9"><input type="number" name="points_for_wordcloud"
                                                        class="form-control"
                                                        value="{{ old('points_for_wordcloud', $settings->points_for_wordcloud) }}"
                                                        required></div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Poin Menyelesaikan Assessment</label>
                                                <div class="col-sm-9">
                                                    <input type="number" name="points_for_assessment"
                                                        class="form-control" min="0"
                                                        value="{{ old('points_for_assessment', $settings->points_for_assessment ?? 0) }}"
                                                        required>
                                                    <small class="form-text text-muted">Diberikan sekali per lesson saat siswa mengirim assessment, tanpa syarat nilai.</small>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Rasio Konversi Poin ke
                                                    Diamond</label>
                                                <div class="col-sm-9">
                                                    <input type="number" name="point_to_diamond_rate"
                                                        class="form-control"
                                                        value="{{ old('point_to_diamond_rate', $settings->point_to_diamond_rate) }}"
                                                        required step="0.01">
                                                    <small class="form-text text-muted">Masukkan nilai rasio. Contoh: 1.0
                                                        untuk 1:1, atau 0.7 untuk 70%.</small>
                                                </div>
                                            </div>
                                            <div class="form-group row">
                                                <label class="col-sm-3 col-form-label">Diamond Saat Membeli Kursus</label>
                                                <div class="col-sm-9">
                                                    <input type="number" name="diamonds_for_purchase"
                                                        class="form-control" min="0"
                                                        value="{{ old('diamonds_for_purchase', $settings->diamonds_for_purchase) }}"
                                                        required>
                                                    <small class="form-text text-muted">Hanya untuk pembelian yang dibayar. Pendaftaran gratis atau kupon 100% tidak mendapat diamond.</small>
                                                </div>
                                            </div>

                                            @if (auth()->user()->hasRole('superadmin'))
                                                <div class="form-group row">
                                                    <label class="col-sm-3 col-form-label" for="impersonation_minutes">Durasi masuk sebagai user (menit)</label>
                                                    <div class="col-sm-9">
                                                        <input type="number" name="impersonation_minutes" id="impersonation_minutes"
                                                            class="form-control @error('impersonation_minutes') is-invalid @enderror" min="5" max="240"
                                                            value="{{ old('impersonation_minutes', $settings->impersonation_minutes ?? 30) }}"
                                                            required>
                                                        @error('impersonation_minutes')
                                                            <div class="invalid-feedback">{{ $message }}</div>
                                                        @enderror
                                                        <small class="form-text text-muted">Antara 5 dan 240 menit. Setelah itu sesi "Masuk sebagai" berakhir dan Anda kembali ke akun sendiri.</small>
                                                    </div>
                                                </div>
                                            @endif

                                                                                        <div class="rs-form-actions">
                                                <button type="submit" class="btn btn-primary">Simpan
                                                Pengaturan</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endsection
