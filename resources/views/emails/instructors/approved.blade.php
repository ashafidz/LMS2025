<x-mail::message>
# Pengajuan Instruktur Anda Disetujui

Halo, {{ $user->name }}!

Selamat! Pengajuan Anda untuk bergabung sebagai instruktur di **Ruang Studi** telah disetujui.

Anda kini dapat masuk ke dasbor instruktur untuk melengkapi profil dan mulai membuat kursus pertama Anda.

<x-mail::button :url="route('login')">
Masuk ke Dasbor Instruktur
</x-mail::button>

Selamat bergabung bersama kami!

Salam hangat,<br>
Tim Ruang Studi

<x-slot:subcopy>
Jika tombol "Masuk ke Dasbor Instruktur" tidak berfungsi, salin dan tempel tautan berikut ke peramban Anda:
<span class="break-all">[{{ route('login') }}]({{ route('login') }})</span>
</x-slot:subcopy>
</x-mail::message>
