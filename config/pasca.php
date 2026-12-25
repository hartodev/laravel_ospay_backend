<?php

return [
    // Untung minimal per tagihan (rupiah) di atas modal IAK, setelah biaya QRIS (pembeli) atau langsung (agen).
    'margin_user' => (int) env('PASCA_MARGIN_USER', 1000),
    'margin_agent' => (int) env('PASCA_MARGIN_AGENT', 300),
    'gateway_fee_percent' => (float) env('PASCA_FEE_PERCENT', 0.78),
    'round' => 100,
    // Hasil cek tagihan hanya berlaku sebentar; sesudah itu pelanggan harus cek ulang.
    'inquiry_ttl_minutes' => 5,
    'groups' => [
        'pln' => 'PLN Pascabayar',
        'pdam' => 'PDAM / Air',
        'bpjs' => 'BPJS',
        'pbb' => 'PBB',
        'pajak' => 'Pajak / Samsat',
        'gas' => 'Gas',
        'internet' => 'Internet & Telepon',
        'tv' => 'TV Berlangganan',
        'hp' => 'HP Pascabayar',
        'finance' => 'Cicilan / Finance',
        'asuransi' => 'Asuransi',
        'lainnya' => 'Lainnya',
    ],
];