<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Models\DeviceToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Membagi pengumuman menjadi satu notifikasi per pengguna. */
class SendAnnouncement implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Tidak diulang: pengumuman yang sama jangan sampai masuk dua kali. */
    public int $tries = 1;

    public function __construct(public int $announcementId) {}

    public function handle(): void
    {
        $a = Announcement::find($this->announcementId);

        if (! $a) {
            return;
        }

        self::recipients($a->audience)->each(fn ($id) => SendUserPush::dispatch((int) $id, $a->title, $a->body, [
            'type' => 'announcement',
            'announcement_id' => $a->id,
        ]));
    }

    public static function recipients(string $audience)
    {
        return DeviceToken::query()
            ->join('users', 'users.id', '=', 'device_tokens.user_id')
            ->where('users.status', 'active')
            ->whereIn('users.role', $audience === 'all' ? ['agen', 'user'] : [$audience])
            ->distinct()->pluck('users.id');
    }
}
