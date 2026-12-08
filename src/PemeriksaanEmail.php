<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Email;

use AdeMS\Dapur\Database\Periksa\FolderData;
use AdeMS\Dapur\Database\Periksa\Hasil;
use AdeMS\Dapur\Database\Periksa\KonteksPeriksa;
use AdeMS\Dapur\Database\Periksa\Pemeriksaan;
use Throwable;

/**
 * Pemeriksaan Email untuk `php dapur periksa` (adems/dapur-database 1.3): pengaturan 'email' sah dan lengkap untuk
 * caranya, kata sandi SMTP tidak dikirim tanpa enkripsi ke server lain, dan folder cara `file` bisa ditulis web server.
 * Tidak menghubungi server SMTP (untuk itu: `vendor/bin/dapur-email uji <alamat>`). Hanya membaca.
 */
final class PemeriksaanEmail implements Pemeriksaan
{
    public const BAGIAN = 'Email';

    public function periksa(KonteksPeriksa $k): iterable
    {
        $c = $k->container;
        if ($c === null || ! $c->has(Pengaturan::class)) {
            return;
        }
        try {
            $atur = $c->get(Pengaturan::class);
        } catch (Throwable $e) {
            yield Hasil::gagal(self::BAGIAN, 'Pengaturan email tidak sah: ' . self::satuBaris($e), "periksa 'email' => [...] di config/autoload/email.local.php");

            return;
        }

        if ($atur->cara === Pengaturan::MATI) {
            yield Hasil::ok(self::BAGIAN, "email mati ('cara' => 'mati'); undangan dan lupa kata sandi lewat email tidak tersedia");

            return;
        }

        $kurang = $atur->kekurangan();
        if ($kurang !== null) {
            yield Hasil::gagal(self::BAGIAN, $kurang, 'cp vendor/adems/dapur-email/config/email.local.php.dist config/autoload/email.local.php  # lalu isi dan chmod 640');

            return;
        }

        if ($atur->cara === Pengaturan::FILE) {
            yield FolderData::periksa($k, self::BAGIAN, $atur->folder, false, "email cara 'file'");
            yield Hasil::peringatan(self::BAGIAN, "Email ditulis ke berkas ('cara' => 'file'), tidak dikirim; cocok untuk uji saja.");

            return;
        }

        $lokal = in_array(strtolower($atur->host), ['localhost', '127.0.0.1', '::1'], true);
        if ($atur->enkripsi === 'tidak' && $atur->user !== '' && ! $lokal) {
            yield Hasil::peringatan(
                self::BAGIAN,
                "Kata sandi SMTP dikirim tanpa enkripsi ke {$atur->host}.",
                "pakai 'smtp' => ['enkripsi' => 'tls'] (port 587) atau 'ssl' (port 465)",
            );
        }
        if ($atur->user !== '' && $atur->sandi === '') {
            yield Hasil::peringatan(self::BAGIAN, "User SMTP diisi tetapi kata sandinya kosong.", "isi 'smtp' => ['sandi' => ...] di config/autoload/email.local.php");
        }

        yield Hasil::ok(self::BAGIAN, sprintf(
            'SMTP %s:%d (%s), pengirim %s; uji kirim: php vendor/bin/dapur-email uji <alamat>%s',
            $atur->host,
            $atur->port,
            $atur->enkripsi,
            $atur->alamatPengirim,
            $k->opsiWebsite(),
        ));
    }

    private static function satuBaris(Throwable $e): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $e->getMessage()));
    }
}
