<?php

namespace App\Services\Iak;

class PriceListService extends Iak
{
    public function getAll(string $status = 'all'): array
    {
        $response = $this->http()->retry(3, 3000, null, false)->post($this->prepaidUrl() . '/api/pricelist', [
            'status' => $status,
            'username' => $this->username,
            'sign' => $this->sign('pl'), // price list: additional = 'pl'
        ]);

        return $this->read($response);
    }
}
