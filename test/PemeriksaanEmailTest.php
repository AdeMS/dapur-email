<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Email\Test;

use AdeMS\Dapur\Database\Periksa\Hasil;
use AdeMS\Dapur\Database\Periksa\KonteksPeriksa;
use AdeMS\Dapur\Email\PemeriksaanEmail;
use AdeMS\Dapur\Email\Pengaturan;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/** `php dapur periksa`: email mati, pengaturan belum lengkap atau tidak sah, SMTP tanpa enkripsi, dan cara file. */
final class PemeriksaanEmailTest extends TestCase
{
    /**
     * @param array<string, mixed>|null $config null = Pengaturan gagal dibuat
     * @return array<string, string> uraian => status
     */
    private function periksa(?array $config): array
    {
        $c = new class ($config) implements ContainerInterface {
            /** @param array<string, mixed>|null $config */
            public function __construct(private ?array $config)
            {
            }

            public function get(string $id): mixed
            {
                return $this->config === null ? throw new RuntimeException("Pengaturan 'cara' email harus 'smtp', 'file', atau 'mati'.") : new Pengaturan($this->config);
            }

            public function has(string $id): bool
            {
                return $id === Pengaturan::class;
            }
        };
        $folder = sys_get_temp_dir();
        $k      = new KonteksPeriksa($folder, null, [], $folder, (int) filegroup($folder), 'uji', 'uji', [], $c);
        $hasil  = [];
        foreach ((new PemeriksaanEmail())->periksa($k) as $h) {
            $hasil[$h->uraian] = $h->status;
        }

        return $hasil;
    }

    public function testCaraDanKelengkapan(): void
    {
        self::assertSame([Hasil::OK], array_values($this->periksa([])), 'email mati bukan kesalahan');
        self::assertSame([Hasil::GAGAL], array_values($this->periksa(null)));
        self::assertSame(Hasil::GAGAL, $this->periksa(['cara' => 'smtp', 'pengirim' => ['alamat' => 'noreply@contoh.test']])["Server SMTP belum diatur: 'email' => ['smtp' => ['host' => ...]]."]);

        $smtp = ['cara' => 'smtp', 'pengirim' => ['alamat' => 'noreply@contoh.test'], 'smtp' => ['host' => 'mail.contoh.test', 'user' => 'noreply', 'sandi' => 'rahasia', 'enkripsi' => 'tidak', 'port' => 25]];
        $hasil = $this->periksa($smtp);
        self::assertSame(Hasil::PERINGATAN, $hasil['Kata sandi SMTP dikirim tanpa enkripsi ke mail.contoh.test.']);
        foreach (array_keys($hasil) as $uraian) {
            self::assertStringNotContainsString('rahasia', $uraian, 'kata sandi tidak ditampilkan');
        }

        $smtp['smtp']['enkripsi'] = 'tls';
        $smtp['smtp']['port']     = 587;
        self::assertSame(
            ['SMTP mail.contoh.test:587 (tls), pengirim noreply@contoh.test; uji kirim: php vendor/bin/dapur-email uji <alamat>' => Hasil::OK],
            $this->periksa($smtp),
        );

        $file = $this->periksa(['cara' => 'file', 'pengirim' => ['alamat' => 'noreply@contoh.test'], 'folder' => sys_get_temp_dir() . '/email-uji-' . bin2hex(random_bytes(3))]);
        self::assertContains(Hasil::PERINGATAN, $file, 'cara file hanya untuk uji');
    }
}
