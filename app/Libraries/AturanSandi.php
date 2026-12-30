<?php

namespace App\Libraries;

/** Aturan kata sandi. Berlaku di semua pintu: akun baru, profil, dan reset. */
class AturanSandi
{
    /** Pola => keterangan. Dipakai server dan daftar centang di layar. */
    public const SYARAT = [
        '.{8,}'        => 'Minimal 8 karakter',
        '[A-Z]'        => 'Huruf besar',
        '[a-z]'        => 'Huruf kecil',
        '[0-9]'        => 'Angka',
        '[^A-Za-z0-9]' => 'Tanda, mis. ! @ #',
    ];

    /** Pesan kesalahan, atau null bila semua syarat terpenuhi. */
    public static function periksa(string $sandi): ?string
    {
        $kurang = [];
        foreach (self::SYARAT as $pola => $nama) {
            if (! preg_match('/' . $pola . '/su', $sandi)) {
                $kurang[] = lcfirst($nama);
            }
        }

        return $kurang === [] ? null : 'Kata sandi belum memenuhi syarat: ' . implode(', ', $kurang) . '.';
    }
}
