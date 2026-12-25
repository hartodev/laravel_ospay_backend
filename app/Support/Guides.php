<?php

namespace App\Support;

use App\Models\ContentPage;
use App\Models\User;

/**
 * Panduan pemakaian. Isi bawaannya di resources/panduan/*.txt.
 * Kalau superadmin menyimpannya dari Konten Aplikasi, yang dipakai adalah isi di database.
 */
class Guides
{
    /** slug => [nama, penjelasan singkat, file bawaan] */
    public const ALL = [
        'panduan-tamu' => ['Panduan Tamu', 'Beli tanpa daftar dan lacak pesanan', 'tamu'],
        'panduan-user' => ['Panduan Pelanggan', 'Daftar, beli produk, bayar tagihan, refund', 'user'],
        'panduan-agen' => ['Panduan Agen', 'Topup, PIN, berjualan, struk, dan komisi', 'agen'],
        'panduan-keamanan' => ['Keamanan dan Bantuan', 'Menjaga akun dan ciri penipuan', 'keamanan'],
        self::ADMIN => ['Panduan Superadmin', 'Pekerjaan harian dan pengaturan', 'superadmin'],
    ];

    /** Hanya untuk admin, tidak pernah dikirim ke publik. */
    public const ADMIN = 'panduan-superadmin';

    /** @return array<string, string> slug => nama */
    public static function names(): array
    {
        return array_map(fn (array $g) => $g[0], self::ALL);
    }

    /** @return list<string> slug yang boleh dibaca, yang paling cocok lebih dulu */
    public static function slugsFor(?User $user): array
    {
        return match (true) {
            $user === null => ['panduan-tamu', 'panduan-user', 'panduan-agen', 'panduan-keamanan'],
            $user->isSuperAdmin() => [self::ADMIN, 'panduan-agen', 'panduan-user', 'panduan-tamu', 'panduan-keamanan'],
            $user->isAgent() => ['panduan-agen', 'panduan-keamanan', 'panduan-user'],
            default => ['panduan-user', 'panduan-keamanan', 'panduan-agen'],
        };
    }

    /** Isi panduan, atau null kalau tidak ada atau disembunyikan superadmin. */
    public static function find(string $slug): ?ContentPage
    {
        if (! isset(self::ALL[$slug])) {
            return null;
        }

        $page = ContentPage::query()->where('slug', $slug)->first() ?? self::original($slug);

        return $page->is_active ? $page : null;
    }

    /** Isi bawaan. Belum tersimpan di database. */
    public static function original(string $slug): ContentPage
    {
        $text = str_replace("\r\n", "\n", (string) file_get_contents(resource_path('panduan/' . self::ALL[$slug][2] . '.txt')));
        $parts = preg_split('/^## +/m', $text) ?: [];
        [$title, $intro] = array_pad(explode("\n", trim((string) array_shift($parts)), 2), 2, '');

        return new ContentPage([
            'slug' => $slug,
            'title' => ltrim($title, '# '),
            'intro' => trim($intro),
            'sections' => array_map(function (string $part) {
                [$name, $body] = array_pad(explode("\n", $part, 2), 2, '');

                return ['title' => trim($name), 'paragraphs' => preg_split('/\n\s*\n/', trim($body)) ?: []];
            }, $parts),
            'is_active' => true,
        ]);
    }
}
