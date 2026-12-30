<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email verifikasi alamat email Ruang Studi.
 * Dikirim langsung (sync) agar instan dan tidak tertahan cron queue di shared hosting.
 */
class QueuedVerifyEmail extends VerifyEmail
{
    /**
     * Build the mail representation of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);
        $name = trim((string) ($notifiable->name ?? ''));
        $greeting = $name !== '' ? 'Halo, '.$name.'!' : 'Halo!';

        return (new MailMessage)
            ->subject('Verifikasi Alamat Email - Ruang Studi')
            ->greeting($greeting)
            ->line('Terima kasih telah mendaftar di Ruang Studi. Klik tombol di bawah ini untuk memverifikasi alamat email Anda.')
            ->action('Verifikasi Alamat Email', $url)
            ->line('Jika Anda tidak membuat akun di Ruang Studi, Anda dapat mengabaikan email ini.');
    }
}
