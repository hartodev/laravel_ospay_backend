<?php

/*
| Backup database otomatis: php artisan ospay:backup
| Hasil disimpan di storage/app/cadangan (tidak bisa dibuka dari web).
*/
return [
    // Isi hanya kalau mysqldump / mysql tidak ditemukan otomatis.
    'mysqldump' => env('OSPAY_MYSQLDUMP', ''),
    'mysql' => env('OSPAY_MYSQL', ''),

    // Backup yang lebih tua dari ini dihapus. Tiga backup terbaru selalu disimpan.
    'simpan_hari' => (int) env('OSPAY_BACKUP_HARI', 14),
];
