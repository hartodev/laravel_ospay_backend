<?php

return [
    // Biaya Midtrans per Virtual Account yang dibayar, sudah termasuk PPN.
    // Ditagih ke agen lewat "Biaya admin" + "Biaya layanan" di menu Pengaturan Topup.
    'va_gateway_fee' => (int) env('MIDTRANS_VA_FEE', 4400),
];
