<?php

namespace App\Services\Iak;

use RuntimeException;

/** IAK menolak atau tidak bisa memproses permintaan server ini. Pesanan pasti belum diterima IAK. */
class IakUnavailable extends RuntimeException {}
