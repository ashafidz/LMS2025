<x-mail::message>
# Balasan untuk Pesan Anda

Halo, {{ $contactMessage->name }}!

Terima kasih telah menghubungi **Ruang Studi**. Menanggapi pesan Anda sebelumnya dengan subjek **"{{ $contactMessage->subject }}"**:

> {{ $contactMessage->message }}

---

Berikut adalah balasan dari tim kami:

<x-mail::panel>
{!! nl2br(e($replyMessage)) !!}
</x-mail::panel>

Jika masih ada hal lain yang ingin ditanyakan, silakan hubungi kami kembali melalui halaman kontak Ruang Studi.

Salam hangat,<br>
Tim Ruang Studi
</x-mail::message>
