<?php

namespace App\Jobs;

use App\Services\Fcm\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Notifikasi umum ke semua HP milik satu pengguna. */
class SendUserPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @param array<string, mixed> $data */
    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public array $data = []
    ) {}

    public function handle(FcmService $fcm): void
    {
        try {
            $fcm->sendToUser($this->userId, $this->title, $this->body, $this->data);
        } catch (Throwable $e) {
            Log::error('Notifikasi gagal dikirim', ['user_id' => $this->userId, 'error' => $e->getMessage()]);
        }
    }
}
