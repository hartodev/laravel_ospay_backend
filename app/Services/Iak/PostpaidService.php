<?php

namespace App\Services\Iak;

use Illuminate\Http\Client\PendingRequest;
use InvalidArgumentException;
use RuntimeException;

/** IAK pascabayar (tagihan): cek tagihan, bayar, dan cek status. Semua lewat /api/v1/bill/check. */
class PostpaidService extends Iak
{
    protected function http(): PendingRequest
    {
        return parent::http()->timeout(75);
    }

    /** @param array<string, mixed> $body */
    private function kirim(array $body): array
    {
        $response = $this->http()
            ->post($this->postpaidUrl() . '/api/v1/bill/check', $body + ['username' => $this->username]);
        $this->rejectInvalidIp($response);
        $json = $response->throw()->json();

        if (! is_array($json)) {
            throw new RuntimeException('Respons IAK pascabayar tidak valid.');
        }

        return $json;
    }

    /**
     * Cek tagihan. ref_id harus unik dan dipakai lagi saat cek status.
     *
     * @param  array<string, mixed>  $extra  month (BPJS), year (PBB)
     */
    public function inquiry(string $code, string $customerId, string $refId, array $extra = []): array
    {
        $code = trim($code);
        $customerId = trim($customerId);
        $refId = trim($refId);

        if ($code === '' || $customerId === '' || $refId === '') {
            throw new InvalidArgumentException('Kode produk, nomor pelanggan, dan ref ID wajib diisi.');
        }

        return $this->kirim([
            'commands' => 'inq-pasca',
            'code' => $code,
            'hp' => $customerId,
            'ref_id' => $refId,
            'sign' => $this->sign($refId),
        ] + $extra);
    }

    /** Membayar tagihan ke IAK (memotong deposit). tr_id dari cek tagihan. */
    public function pay(string $trId): array
    {
        $trId = trim($trId);

        if ($trId === '') {
            throw new InvalidArgumentException('tr_id wajib diisi.');
        }

        return $this->kirim([
            'commands' => 'pay-pasca',
            'tr_id' => ctype_digit($trId) ? (int) $trId : $trId,
            'sign' => $this->sign($trId),
        ]);
    }

    public function checkStatus(string $refId): array
    {
        $refId = trim($refId);

        if ($refId === '') {
            throw new InvalidArgumentException('Ref ID wajib diisi.');
        }

        return $this->kirim([
            'commands' => 'checkstatus',
            'ref_id' => $refId,
            // Khusus cek status, dokumentasi IAK memakai md5(username + api_key + 'cs').
            'sign' => $this->sign('cs'),
        ]);
    }
}