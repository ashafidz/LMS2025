@php
    $siteName = ($siteSettings ?? null)?->site_name ?: config('app.name');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') | @endif{{ $siteName }}</title>

    <link href="{{ asset('favicon.svg') }}" rel="icon" type="image/svg+xml">

    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link href="https://fonts.gstatic.com" rel="preconnect" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:ital,opsz,wght@0,6..12,400;0,6..12,500;0,6..12,600;0,6..12,700;0,6..12,800;1,6..12,400&family=Poppins:wght@500;600;700;800&family=JetBrains+Mono:wght@400;700&display=swap" rel="stylesheet">

    {{-- Page content still uses Bootstrap 4 and Guru Able classes until phase D. --}}
    <link href="{{ asset('pages/waves/css/waves.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" integrity="sha384-/o6I2CkkWC//PSjvWC/eYN7l3xM3tJm8ZzVkCOfp//W05QcE3mlGskpoHB6XqI+B" crossorigin="anonymous">
    <link href="{{ asset('icon/font-awesome/css/font-awesome.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/style.css') }}" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26/dist/sweetalert2.min.css" rel="stylesheet" integrity="sha384-dCW5imOdApH6OwpFau8cZNKjqVbJYnCA5q+8YsMYP3XwXKsV6Jfz1u6MZLnXaBsS" crossorigin="anonymous">
    <link href="{{ asset('vendor/select2/select2.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/ruang-studi-dashboard.css') }}" rel="stylesheet">
    @stack('styles')
</head>

<body class="rs-dash">
    @include('partials.impersonation-banner')
    {{-- Apply the saved "menu hidden" choice before the page paints (desktop only), so the sidebar does not flash --}}
    <script>
        try {
            if (localStorage.getItem('rs-dash-side') === 'closed' && window.matchMedia('(min-width: 992px)').matches) {
                document.body.classList.add('is-side-closed');
            }
        } catch (e) {}
    </script>
    @auth
        @php
            $user = Auth::user();
            $activeRole = session('active_role', 'student');
            // Same rule as the old navbars: an applicant (instructor role, any status) also gets the link;
            // RoleSwitchController sends a pending/rejected/deactive applicant to their status page.
            $switchTo = match (true) {
                $activeRole === 'student' && $user->hasRole('instructor') => 'instructor',
                $activeRole === 'instructor' && $user->hasRole('student') => 'student',
                default => null,
            };
            $navRole = match (true) {
                $activeRole === 'instructor' => 'instructor',
                $activeRole === 'student' => 'student',
                $user->hasRole('admin') => 'admin',
                $user->hasRole('superadmin') => 'superadmin',
                default => null,
            };
            $initials = collect(preg_split('/\s+/', trim($user->name)))
                ->filter()
                ->take(2)
                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                ->implode('');
        @endphp

        <a class="rs-dash-skip" href="#main">Langsung ke isi</a>

        <div class="rs-dash-shell">
            <aside id="rs-dash-side" class="rs-dash-side" aria-label="Menu">
                <div class="rs-dash-side__head">
                    <a href="{{ route('home') }}" class="rs-dash-logo">{{ $siteName }}</a>
                    <button type="button" class="rs-dash-side-close" aria-controls="rs-dash-side" title="Sembunyikan menu">
                        <i class="bi bi-chevron-double-left" aria-hidden="true"></i><span class="sr-only">Sembunyikan menu</span>
                    </button>
                </div>

                @if ($switchTo)
                    <div class="rs-dash-role" role="group" aria-label="Ganti peran">
                        @if ($switchTo === 'instructor')
                            <span aria-current="true">Siswa</span>
                            <a href="{{ route('role.switch', 'instructor') }}">Instruktur</a>
                        @else
                            <a href="{{ route('role.switch', 'student') }}">Siswa</a>
                            <span aria-current="true">Instruktur</span>
                        @endif
                    </div>
                @endif

                @hasSection('dash-nav')
                    @yield('dash-nav')
                @elseif ($navRole)
                    @include('layouts.dashboard.nav-' . $navRole)
                @endif

                <nav class="rs-dash-group" aria-labelledby="nav-profil">
                    <h2 id="nav-profil">Profil</h2>
                    <ul class="rs-dash-toc">
                        <x-dash.link icon="user" :href="route('user.profile.index')" :active="['user.profile.*']">Profil saya</x-dash.link>
                        <x-dash.link icon="globe" :href="route('home')">Ke halaman depan</x-dash.link>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"><span class="rs-dash-ic" aria-hidden="true"><i class="fa fa-sign-out"></i></span>Keluar</button>
                            </form>
                        </li>
                    </ul>
                </nav>
                @if ($navRole === 'student')
                    <div class="rs-dash-side-card">
                        <h2>Cari kursus baru?</h2>
                        <p>Lihat kursus yang sedang banyak dipelajari.</p>
                        <a class="rs-dash-btn" href="{{ route('courses') }}">Lihat katalog</a>
                    </div>
                @elseif ($navRole === 'instructor')
                    <div class="rs-dash-side-card">
                        <h2>Tips mengajar</h2>
                        <p>Kursus dengan kuis di tiap modul lebih sering diselesaikan siswa.</p>
                        <a class="rs-dash-btn" href="{{ route('instructor.question-bank.topics.index') }}">Buka Bank Soal Kuis</a>
                    </div>
                @endif
            </aside>

            <div class="rs-dash-main">
                <header class="rs-dash-top">
                    <button type="button" class="rs-dash-menu-btn" aria-controls="rs-dash-side" aria-expanded="false" title="Tampilkan menu">
                        <i class="bi bi-list" aria-hidden="true"></i>Menu
                    </button>
                    <span class="rs-dash-top__sp"></span>
                    @if ($navRole === 'student')
                        <a class="rs-dash-top__link" href="{{ route('student.cart.index') }}"><i class="bi bi-cart3" aria-hidden="true"></i><span class="rs-dash-top__label">Keranjang</span></a>
                    @endif
                    <details class="rs-dash-user">
                        <summary>
                            @if ($user->profile_picture_url)
                                <img class="rs-dash-avatar" src="{{ asset($user->profile_picture_url) }}" alt="">
                            @else
                                <span class="rs-dash-avatar" aria-hidden="true">{{ $initials }}</span>
                            @endif
                            <span>{{ $user->name }}</span>
                            <i class="bi bi-chevron-down" aria-hidden="true"></i>
                        </summary>
                        <div class="rs-dash-user__menu">
                            <a href="{{ route('user.profile.index') }}">Profil saya</a>
                            <a href="{{ route('home') }}">Ke halaman depan</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit">Keluar</button>
                            </form>
                        </div>
                    </details>
                </header>

                <main id="main" class="rs-dash-content">
                    @yield('content')
                </main>
            </div>
        </div>
    @else
        <main id="main">
            @yield('content')
        </main>
    @endauth

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26/dist/sweetalert2.all.min.js" integrity="sha384-YSynQEAHJheMtXcWX0UbcX9moVoO5lqUapIunmQ0nJIYuYW3CdpHh4ckF/Loiasx" crossorigin="anonymous" defer></script>
    <script src="{{ asset('js/jquery/jquery.min.js') }}"></script>
    <script>window.rsDialogImages = {{ \Illuminate\Support\Js::from(['ok' => asset('images/illustrations/rs-16-bayar-berhasil.webp'), 'fail' => asset('images/illustrations/rs-18-bayar-gagal.webp')]) }};</script>
    <script src="{{ asset('js/rs-dialog.js') }}"></script>
    <script src="{{ asset('js/rs-forms.js') }}"></script>
    <script src="{{ asset('js/rs-motion.js') }}"></script>
    <script src="{{ asset('js/jquery-ui/jquery-ui.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/select2.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/id.js') }}"></script>
    <script src="{{ asset('js/popper.js/popper.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap/js/bootstrap.min.js') }}"></script>
    <script src="{{ asset('pages/waves/js/waves.min.js') }}"></script>
    <script src="{{ asset('js/csrf-refresh.js') }}"></script>
    <script src="{{ asset('js/SmoothScroll.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
    <script src="{{ asset('pages/accordion/accordion.js') }}"></script>

    <script>
    // Cek jika timezone belum diatur di session storage browser
    if (!sessionStorage.getItem('timezone_set')) {
        const userTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        // Kirim timezone ke server menggunakan Fetch API
        fetch('/set-timezone', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}' // Penting untuk keamanan
            },
            body: JSON.stringify({ timezone: userTimezone })
        }).then(() => {
            // Tandai bahwa timezone sudah diatur agar tidak dikirim berulang kali
            sessionStorage.setItem('timezone_set', 'true');
        });
    }
</script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('form[data-lesson-submit="true"]').forEach(function (form) {
                form.addEventListener('submit', function () {
                    const button = form.querySelector('.js-lesson-submit-btn');
                    if (!button) {
                        return;
                    }
                    button.disabled = true;
                    const spinner = button.querySelector('.js-lesson-submit-spinner');
                    const text = button.querySelector('.js-lesson-submit-text');
                    if (text) {
                        text.textContent = 'Menyimpan...';
                    }
                    if (spinner) {
                        spinner.classList.remove('d-none');
                    }
                });
            });
        });

        // Hentikan pemutaran video/audio saat modal Bootstrap ditutup
        function stopMediaInModal(modal) {
            if (!modal) return;

            // 1. Pause dan reset tag <video>
            modal.querySelectorAll('video').forEach(function (video) {
                try {
                    video.pause();
                    video.currentTime = 0;
                } catch (e) {}
            });

            // 2. Pause dan reset tag <audio>
            modal.querySelectorAll('audio').forEach(function (audio) {
                try {
                    audio.pause();
                    audio.currentTime = 0;
                } catch (e) {}
            });

            // 3. Hentikan pemutaran <iframe> video (YouTube, Vimeo, embed-responsive)
            modal.querySelectorAll('iframe').forEach(function (iframe) {
                try {
                    iframe.contentWindow.postMessage('{"event":"command","func":"stopVideo","args":""}', '*');
                    iframe.contentWindow.postMessage('{"event":"command","func":"pauseVideo","args":""}', '*');
                } catch (e) {}

                var src = iframe.getAttribute('src');
                if (src && (src.includes('youtube') || src.includes('youtu.be') || src.includes('vimeo') || iframe.closest('.embed-responsive'))) {
                    iframe.setAttribute('src', '');
                    iframe.setAttribute('src', src);
                }
            });
        }

        // Event listener via jQuery jika tersedia
        if (typeof jQuery !== 'undefined') {
            jQuery(document).on('hidden.bs.modal', '.modal', function () {
                stopMediaInModal(this);
            });
        }

        // Event listener native DOM
        document.addEventListener('hidden.bs.modal', function (event) {
            stopMediaInModal(event.target);
        });
    </script>


    <script src="{{ asset('js/ruang-studi-dashboard.js') }}"></script>
    @stack('scripts')
    <script src="{{ asset('js/script.js') }}"></script>
    {{-- Urutan penting: badge-celebrate mengisi window.rsModalGate sebelum antrean toast mulai --}}
    @if (!empty($newBadges) && $newBadges->isNotEmpty())
        <x-rs.badge-celebrate :badges="$newBadges" />
    @endif
    <x-rs.flash-toast />
    <x-rs.points-flash />
</body>

</html>
