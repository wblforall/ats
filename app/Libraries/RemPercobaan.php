<?php

namespace App\Libraries;

/**
 * Rem untuk halaman tanpa login: masuk, lupa sandi, lacak lamaran.
 *
 * Yang dihitung hanya percobaan yang GAGAL. Satu kantor berbagi satu alamat IP;
 * kalau login yang berhasil ikut dihitung, tim HR saling mengunci di pagi hari.
 *
 * Jatahnya terisi kembali sedikit demi sedikit, jadi tidak ada akun yang
 * terkunci permanen dan tidak ada yang perlu dibuka manual oleh admin.
 */
class RemPercobaan
{
    /** @param array<string, array{0: string, 1: int, 2: int}> $jatah nama => [kunci, kali, detik] */
    public function __construct(private array $jatah)
    {
    }

    public static function masuk(string $ip, string $email): self
    {
        $email = mb_strtolower(trim($email));

        return new self([
            // Satu alamat yang mencoba banyak akun. Diperiksa paling dulu.
            'ip'    => ['masuk-ip|' . $ip, 30, 10 * MINUTE],
            // Satu orang yang salah ketik: 5 kali, lalu satu kesempatan tiap menit.
            'orang' => ['masuk|' . $ip . '|' . $email, 5, 5 * MINUTE],
            // Satu akun yang diserang dari banyak alamat. Longgar, supaya orang
            // luar tidak mudah mengunci akun HR dengan sengaja.
            'akun'  => ['masuk-akun|' . $email, 60, HOUR],
        ]);
    }

    public static function lupaSandi(string $ip, string $email): self
    {
        return new self([
            'ip'   => ['lupa-ip|' . $ip, 10, HOUR],
            'akun' => ['lupa-akun|' . mb_strtolower(trim($email)), 3, HOUR],
        ]);
    }

    public static function lacak(string $ip): self
    {
        return new self(['ip' => ['lacak-ip|' . $ip, 20, 10 * MINUTE]]);
    }

    /** Masih boleh mencoba? Hanya melihat, tidak mengurangi jatah. */
    public function boleh(): bool
    {
        foreach ($this->jatah as [$kunci, $kali, $detik]) {
            if (! service('throttler')->check($this->sandi($kunci), $kali, $detik, 0)) {
                return false;
            }
        }

        return true;
    }

    /** Catat satu percobaan. */
    public function catat(): void
    {
        foreach ($this->jatah as [$kunci, $kali, $detik]) {
            service('throttler')->check($this->sandi($kunci), $kali, $detik);
        }
    }

    /** Berhasil masuk: salah ketik sebelumnya dilupakan. */
    public function lupakan(): void
    {
        if (isset($this->jatah['orang'])) {
            service('throttler')->remove($this->sandi($this->jatah['orang'][0]));
        }
    }

    private function sandi(string $kunci): string
    {
        return 'rem_' . hash('sha256', $kunci);
    }
}
