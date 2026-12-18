<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email tautan atur ulang password. Tautan selalu mengarah ke domain utama
 * (halaman web), jadi dapat dibuka dari aplikasi mobile maupun browser.
 */
class OspayResetPassword extends ResetPassword
{
    protected function resetUrl($notifiable): string
    {
        return url('/reset-password/' . $this->token)
            . '?email=' . urlencode($notifiable->getEmailForPasswordReset());
    }

    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);

        return (new MailMessage)
            ->subject('Atur ulang password ' . config('app.name'))
            ->greeting('Halo ' . ($notifiable->name ?: '') . ',')
            ->line('Kami menerima permintaan untuk mengatur ulang password akun Anda.')
            ->action('Atur ulang password', $this->resetUrl($notifiable))
            ->line('Tautan ini berlaku ' . $minutes . ' menit dan hanya bisa dipakai sekali.')
            ->line('Jika Anda tidak merasa meminta ini, abaikan email ini. Password Anda tidak berubah.')
            ->salutation(config('app.name'));
    }
}