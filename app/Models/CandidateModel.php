<?php

namespace App\Models;

use CodeIgniter\Model;

class CandidateModel extends Model
{
    protected $table          = 'candidates';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'full_name', 'email', 'phone', 'gender', 'birth_date', 'address', 'city',
        'education_level', 'school', 'major', 'years_experience', 'current_position',
        'current_company', 'linkedin_url', 'instagram', 'portfolio_url', 'photo_path',
        'is_blacklisted', 'blacklist_reason',
    ];
    protected $useTimestamps = true;

    protected $validationRules = [
        'full_name' => 'required|max_length[160]',
        'email'     => 'required|valid_email|max_length[160]|is_unique[candidates.email,id,{id}]',
        'phone'     => 'permit_empty|max_length[30]',
    ];
    protected $validationMessages = [
        'full_name' => ['required' => 'Nama lengkap wajib diisi.'],
        'email'     => [
            'required'    => 'Email wajib diisi.',
            'valid_email' => 'Format email tidak valid.',
            'is_unique'   => 'Email ini sudah terdaftar sebagai pelamar.',
        ],
    ];

    public const EDUCATION_LEVELS = ['SMA/SMK', 'D1', 'D2', 'D3', 'D4', 'S1', 'S2', 'S3'];

    /** Kolom yang perubahannya dicatat saat orang yang sama melamar lagi. */
    private const TRACKED = [
        'full_name' => 'Nama', 'phone' => 'Nomor HP', 'birth_date' => 'Tanggal lahir', 'city' => 'Domisili',
        'education_level' => 'Pendidikan', 'school' => 'Sekolah', 'current_position' => 'Posisi sekarang',
        'current_company' => 'Perusahaan sekarang',
    ];

    /** @var string[] perubahan dari findOrCreate() terakhir. */
    public array $changes = [];

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    /**
     * Ambil kandidat yang emailnya sudah ada, atau buat baru. Dipakai form
     * lamaran publik supaya satu orang tidak jadi banyak baris kandidat.
     * Isian baru menggantikan yang lama; yang dikosongkan tidak menghapus. Nilai
     * lama dicatat di $changes supaya HR bisa melihat apa yang berubah.
     *
     * Pencariannya sengaja menyertakan baris yang terhapus lunak: kunci unik
     * email di basis data tidak peduli `deleted_at`, jadi kalau yang terhapus
     * diabaikan, pelamar lama yang datanya pernah dihapus akan selalu gagal
     * disimpan. Baris seperti itu dipulihkan saja ketika ia melamar lagi.
     *
     * @return int|null id kandidat, atau null bila penyimpanan gagal.
     */
    public function findOrCreate(array $data): ?int
    {
        $this->changes = [];
        $existing = $this->withDeleted()->where('email', $data['email'])->first();

        if (! $existing) {
            $id = $this->insert($data, true);

            return $id === false ? null : (int) $id;
        }

        $update = [];
        foreach ($data as $k => $v) {
            $lama = $existing[$k] ?? null;
            if ($k === 'email' || $v === null || $v === '' || (string) $v === (string) $lama
                || (is_numeric($v) && is_numeric($lama) && $k === 'years_experience' && (float) $v === (float) $lama)) {
                continue;
            }
            $update[$k] = $v;
            if ($lama !== null && $lama !== '' && isset(self::TRACKED[$k])) {
                $this->changes[] = self::TRACKED[$k] . ': ' . $lama . ' → ' . $v;
            }
        }

        if (($existing['deleted_at'] ?? null) !== null) {
            $update['deleted_at'] = null;
        }

        if ($update !== []) {
            /* Lewat builder, bukan update() model, supaya baris yang terhapus
               lunak tetap terjangkau dan bisa dipulihkan. */
            $this->builder()->where('id', $existing['id'])->update($update);
        }

        return (int) $existing['id'];
    }

    /**
     * Pencarian bebas untuk daftar kandidat & bank talenta.
     *
     * $unitId null = HR pusat, melihat semua. HR sebuah unit hanya melihat orang
     * yang pernah melamar ke unitnya, dan jumlah lamarannya pun hanya di sana.
     */
    public function search(?string $q, ?int $unitId = null)
    {
        $unit = $unitId === null ? '' : ' AND j.unit_id = ' . $unitId;

        $builder = $this->select('candidates.*,
                (SELECT COUNT(*) FROM applications a JOIN jobs j ON j.id = a.job_id
                  WHERE a.candidate_id = candidates.id AND a.deleted_at IS NULL' . $unit . ') AS application_count', false);

        if ($unitId !== null) {
            $builder->where(self::pernahMelamarKe($unitId), null, false);
        }

        if ($q !== null && trim($q) !== '') {
            $q = trim($q);
            $builder->groupStart()
                ->like('full_name', $q)
                ->orLike('email', $q)
                ->orLike('phone', $q)
                ->orLike('school', $q)
                ->orLike('current_position', $q)
                ->groupEnd();
        }

        return $builder;
    }

    /** Kandidat menurut id, hanya bila boleh dilihat oleh HR unit itu. */
    public function findVisible(int $id, ?int $unitId): ?array
    {
        if ($unitId !== null) {
            $this->where(self::pernahMelamarKe($unitId), null, false);
        }

        return $this->where('candidates.id', $id)->first();
    }

    private static function pernahMelamarKe(int $unitId): string
    {
        return 'EXISTS (SELECT 1 FROM applications au JOIN jobs ju ON ju.id = au.job_id
            WHERE au.candidate_id = candidates.id AND au.deleted_at IS NULL AND ju.unit_id = ' . $unitId . ')';
    }
}
