<x-mail::message>
# Tugas Anda Memerlukan Revisi

Halo, {{ $submission->user->name }}!

Instruktur telah meninjau tugas Anda untuk pelajaran **"{{ $submission->assignment->lesson->title }}"** pada kursus **"{{ $submission->assignment->lesson->module->course->title }}"**.

Nilai Anda saat ini belum mencapai standar kelulusan dan tugas Anda memerlukan revisi.

**Nilai Anda:** {{ $submission->grade }} / 100

**Umpan Balik dari Instruktur:**
<x-mail::panel>
{!! nl2br(e($submission->feedback)) !!}
</x-mail::panel>

Silakan perbaiki tugas Anda sesuai umpan balik di atas lalu unggah kembali berkas revisi Anda.

@php($courseUrl = route('student.courses.show', $submission->assignment->lesson->module->course->slug))
<x-mail::button :url="$courseUrl">
Lihat Tugas Sekarang
</x-mail::button>

Salam hangat,<br>
Tim Ruang Studi

<x-slot:subcopy>
Jika tombol "Lihat Tugas Sekarang" tidak berfungsi, salin dan tempel tautan berikut ke peramban Anda:
<span class="break-all">[{{ $courseUrl }}]({{ $courseUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
