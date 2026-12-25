<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Backup database ke storage/app/cadangan/*.sql.gz.
 *
 *   php artisan ospay:backup         backup biasa (dijadwalkan tiap hari 02:00 WIB)
 *   php artisan ospay:backup --uji   backup, lalu dipulihkan ke database sementara
 *                                    dan isinya dicocokkan. Database asli tidak diubah.
 */
class BackupDatabase extends Command
{
    protected $signature = 'ospay:backup {--uji : Uji pemulihan ke database sementara}';

    protected $description = 'Backup database ke file .sql.gz dan periksa hasilnya.';

    private const TABEL_PENTING = ['users', 'transactions', 'wallets', 'deposits', 'products'];

    private ?string $berkasAkses = null;

    public function handle(): int
    {
        try {
            $db = $this->koneksi();
            $file = $this->buat($db);
            $this->periksa($file);
            $this->info('Backup berhasil: ' . basename($file) . ' (' . number_format(filesize($file) / 1024, 0, ',', '.') . ' KB)');

            if ($this->option('uji')) {
                $this->ujiPemulihan($db, $file);
            }

            $this->hapusLama();

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('Backup database GAGAL.', ['error' => $e->getMessage()]);
            $this->error('Backup GAGAL: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            if ($this->berkasAkses !== null) {
                @unlink($this->berkasAkses);
            }
        }
    }

    /** @return array<string, mixed> */
    private function koneksi(): array
    {
        $db = DB::connection()->getConfig();

        if (! in_array($db['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup hanya untuk MySQL/MariaDB.');
        }

        // Password lewat file sementara, supaya tidak terlihat di daftar proses.
        $isi = "[client]\n";
        $data = ['user' => $db['username'] ?? '', 'password' => $db['password'] ?? ''];
        if (! empty($db['unix_socket'])) {
            $data['socket'] = $db['unix_socket'];
        } else {
            $data['host'] = $db['host'] ?? '127.0.0.1';
            $data['port'] = $db['port'] ?? 3306;
        }
        foreach ($data as $kunci => $nilai) {
            $isi .= $kunci . '="' . addcslashes((string) $nilai, '\\"') . "\"\n";
        }

        $this->berkasAkses = tempnam(sys_get_temp_dir(), 'osp');
        chmod($this->berkasAkses, 0600);
        file_put_contents($this->berkasAkses, $isi);

        return $db;
    }

    private function program(string $nama): string
    {
        $manual = (string) config('cadangan.' . $nama, '');
        if ($manual !== '') {
            return $manual;
        }

        $ada = (new ExecutableFinder)->find($nama);
        if ($ada !== null) {
            return $ada;
        }

        // Laptop Windows: Laragon, XAMPP, atau MySQL Installer.
        $pola = [
            'C:/laragon/bin/mysql/*/bin/', 'D:/laragon/bin/mysql/*/bin/',
            'C:/xampp/mysql/bin/', 'D:/xampp/mysql/bin/',
            'C:/Program Files/MySQL/*/bin/', 'C:/Program Files/MariaDB*/bin/',
        ];
        foreach ($pola as $folder) {
            $cocok = glob($folder . $nama . '.exe') ?: [];
            if ($cocok !== []) {
                return (string) end($cocok);
            }
        }

        throw new RuntimeException($nama . ' tidak ditemukan. Isi OSPAY_' . strtoupper($nama) . ' di .env dengan lokasi programnya.');
    }

    private function folder(): string
    {
        $folder = storage_path('app/cadangan');
        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException('Folder backup tidak bisa dibuat.');
        }
        if (! is_file($folder . '/.gitignore')) {
            file_put_contents($folder . '/.gitignore', "*\n!.gitignore\n");
        }

        return $folder;
    }

    /** @param array<string, mixed> $db */
    private function buat(array $db): string
    {
        $program = $this->program('mysqldump');
        $tujuan = $this->folder() . '/ospay_' . now('Asia/Jakarta')->format('Ymd_His') . '.sql.gz';
        $sementara = $tujuan . '.tmp';
        $gz = gzopen($sementara, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('File backup tidak bisa ditulis.');
        }
        @chmod($sementara, 0600);

        $proses = new Process([
            $program,
            '--defaults-extra-file=' . $this->berkasAkses,
            '--single-transaction', '--quick', '--no-tablespaces',
            '--default-character-set=utf8mb4', (string) $db['database'],
        ]);
        $proses->setTimeout(1800);

        $tulisGagal = false;
        $galat = '';
        try {
            $proses->run(function ($jenis, $potongan) use ($gz, &$tulisGagal, &$galat, $proses) {
                if ($jenis === Process::ERR) {
                    $galat .= $potongan;

                    return;
                }
                if (gzwrite($gz, $potongan) !== strlen($potongan)) {
                    $tulisGagal = true;
                }
                $proses->clearOutput();
            });
        } finally {
            gzclose($gz);
        }

        if (! $proses->isSuccessful() || $tulisGagal) {
            @unlink($sementara);
            throw new RuntimeException($tulisGagal ? 'Disk penuh atau file tidak bisa ditulis.' : trim($galat));
        }

        rename($sementara, $tujuan);

        return $tujuan;
    }

    /** File harus utuh sampai baris penutup dan memuat tabel-tabel penting. */
    private function periksa(string $file): void
    {
        $gz = gzopen($file, 'rb');
        $kurang = array_flip(self::TABEL_PENTING);
        $akhir = '';
        while (! gzeof($gz)) {
            $baris = gzgets($gz, 65536);
            if ($baris === false) {
                break;
            }
            if (preg_match('/^CREATE TABLE `(\w+)`/', $baris, $m) === 1) {
                unset($kurang[$m[1]]);
            }
            $akhir = substr($akhir . $baris, -300);
        }
        gzclose($gz);

        if ($kurang !== [] || ! str_contains($akhir, 'Dump completed')) {
            rename($file, $file . '.rusak');
            throw new RuntimeException('File backup tidak lengkap' . ($kurang === [] ? '.' : ', tabel tidak ada: ' . implode(', ', array_keys($kurang)) . '.'));
        }
    }

    /** @param array<string, mixed> $db */
    private function ujiPemulihan(array $db, string $file): void
    {
        $uji = 'ospay_uji_' . now('Asia/Jakarta')->format('YmdHis');

        try {
            DB::statement("CREATE DATABASE `{$uji}`");
        } catch (Throwable $e) {
            throw new RuntimeException('Backup sudah jadi, tetapi uji pemulihan butuh akun MySQL yang boleh membuat database.');
        }

        try {
            $proses = new Process([
                $this->program('mysql'), '--defaults-extra-file=' . $this->berkasAkses,
                '--default-character-set=utf8mb4', $uji,
            ]);
            $proses->setTimeout(1800);
            $proses->setInput((function () use ($file) {
                $gz = gzopen($file, 'rb');
                while (! gzeof($gz)) {
                    yield gzread($gz, 65536);
                }
                gzclose($gz);
            })());
            $proses->mustRun();

            $asli = (string) $db['database'];
            $beda = false;
            foreach (self::TABEL_PENTING as $tabel) {
                $a = DB::selectOne("SELECT COUNT(*) AS n FROM `{$asli}`.`{$tabel}`")->n;
                $b = DB::selectOne("SELECT COUNT(*) AS n FROM `{$uji}`.`{$tabel}`")->n;
                $this->line("  {$tabel}: asli {$a}, hasil pemulihan {$b}");
                $beda = $beda || (int) $a !== (int) $b;
            }

            $beda
                ? $this->warn('Jumlah baris berbeda. Wajar kalau ada transaksi masuk saat uji; kalau tidak ada, ulangi.')
                : $this->info('Uji pemulihan BERHASIL.');
        } finally {
            DB::statement("DROP DATABASE `{$uji}`");
        }
    }

    private function hapusLama(): void
    {
        $semua = glob($this->folder() . '/ospay_*.sql.gz') ?: [];
        rsort($semua);
        $batas = now()->subDays(max(1, (int) config('cadangan.simpan_hari', 14)))->timestamp;
        foreach (array_slice($semua, 3) as $lama) {
            if (filemtime($lama) < $batas) {
                @unlink($lama);
            }
        }
    }
}
