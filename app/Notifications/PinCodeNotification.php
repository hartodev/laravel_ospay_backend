<?php

namespace App\Notifications;

use App\Services\PinService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PinCodeNotification extends Notification
{
    public function __construct(public string $code) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode ganti PIN ' . config('app.name'))
            ->greeting('Halo ' . ($notifiable->name ?: '') . ',')
            ->line('Kode untuk mengganti PIN transaksi kamu:')
            ->line('**' . $this->code . '**')
            ->line('Berlaku ' . PinService::CODE_MINUTES . ' menit. Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku admin.')
            ->line('Kalau kamu tidak merasa meminta kode ini, segera ganti password akunmu.')
            ->salutation(config('app.name'));
    }
}
