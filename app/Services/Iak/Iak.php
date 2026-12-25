<?php

namespace App\Services\Iak;

use App\Support\IakHealth;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class Iak
{
    protected string $username;

    protected string $apiKey;

    protected bool $isProduction;

    public function __construct()
    {
        $this->username = config('iak.username');

        $this->isProduction = (bool) config(
            'iak.is_production'
        );

        $this->apiKey = $this->isProduction
            ? config('iak.api_key.prod')
            : config('iak.api_key.dev');
    }

    /**
     * ================================================================
     * PREPAID URL
     * ================================================================
     */
    protected function prepaidUrl(): string
    {
        return $this->isProduction
            ? config('iak.prepaid_url.prod')
            : config('iak.prepaid_url.dev');
    }

    /**
     * ================================================================
     * POSTPAID URL
     * ================================================================
     */
    protected function postpaidUrl(): string
    {
        return $this->isProduction
            ? config('iak.postpaid_url.prod')
            : config('iak.postpaid_url.dev');
    }

    /**
     * ================================================================
     * SIGNATURE
     * ================================================================
     *
     * MD5(username + api_key + additional)
     *
     * Additional dapat berupa:
     *
     * - bl
     * - pl
     * - ref_id
     * - customer_id
     */
    protected function sign(string $additional): string
    {
        return md5(
            $this->username
                . $this->apiKey
                . $additional
        );
    }

    /**
     * ================================================================
     * HTTP CLIENT
     * ================================================================
     */
    protected function http(): PendingRequest
    {
        return Http::asJson()
            ->acceptJson()
            // IAK_PROXY di .env: keluar lewat server lain yang IP-nya tetap dan terdaftar di IAK.
            ->withOptions(array_filter(['proxy' => config('iak.proxy')]))
            ->timeout(30);
    }

    /** IAK menolak IP server (jawabannya bukan JSON yang sah). Penjualan langsung ditutup. */
    protected function rejectInvalidIp(Response $response): void
    {
        if ($response->status() === 403 && stripos($response->body(), 'Invalid IP') !== false) {
            IakHealth::markDown(IakHealth::IP_REJECTED);

            throw new IakUnavailable('IAK menolak IP server ini. Daftarkan IP server di IAK Developer.');
        }
    }

    /** @return array<string, mixed> */
    protected function read(Response $response): array
    {
        $this->rejectInvalidIp($response);
        $json = $response->json();

        if (! is_array($json)) {
            throw new RuntimeException('Jawaban IAK tidak bisa dibaca (HTTP ' . $response->status() . ').');
        }

        return $json;
    }
}
