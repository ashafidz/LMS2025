<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email atur ulang kata sandi Ruang Studi.
 * Dikirim langsung (sync) agar instan dan tidak tertahan cron queue di shared hosting.
 */
class QueuedResetPassword extends ResetPassword
{
    /**
     * Build the mail representation of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        $name = trim((string) ($notifiable->name ?? ''));
        $greeting = $name !== '' ? 'Halo, '.$name.'!' : 'Halo!';

        return (new MailMessage)
            ->subject('Atur Ulang Kata Sandi - Ruang Studi')
            ->greeting($greeting)
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Ruang Studi Anda.')
            ->action('Atur Ulang Kata Sandi', $url)
            ->line('Tautan ini berlaku selama '.$expireMinutes.' menit demi keamanan akun Anda.')
            ->line('Jika Anda tidak mengajukan permintaan ini, abaikan email ini. Kata sandi Anda tidak akan berubah.');
    }
}
