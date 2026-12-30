<?php

namespace App\Libraries;

use App\Models\ApplicationModel;
use App\Models\EmailOutboxModel;
use App\Models\EmailTemplateModel;
use App\Models\SettingModel;

/**
 * Penyusun & pengantre email ke pelamar.
 *
 * Alurnya sengaja dua langkah: isi template -> masuk antrean (email_outbox),
 * lalu proses antrean mengirimkannya. Dengan begitu SMTP yang sedang bermasalah
 * tidak pernah menggagalkan aksi HR, dan setiap kiriman punya jejak yang bisa
 * ditelusuri serta dikirim ulang.
 */
class EmailQueue
{
    /**
     * Susun template lalu masukkan ke antrean untuk satu lamaran.
     *
     * @param array $extra Placeholder tambahan tanpa kurung kurawal,
     *                     mis. ['tanggal_interview' => '25 Agustus 2026'].
     *
     * @param bool  $review  true: tunggu ditinjau HR, jangan dikirim cron.
     *
     * @return int|null id antrean, atau null bila template tidak ada/nonaktif.
     */
    public function queueForApplication(string $templateCode, int $applicationId, array $extra = [], ?int $userId = null, bool $review = false): ?int
    {
        $template = model(EmailTemplateModel::class)->findByCode($templateCode);
        if (! $template) {
            return null;
        }

        $apps        = model(ApplicationModel::class);
        $application = $apps->findDetailed($applicationId);
        if (! $application) {
            return null;
        }

        $values = array_merge($this->baseValues($application, $userId), $extra);

        /* Tombol jawaban interview wajib sampai ke pelamar, juga bila HR
           menyunting template dan menghapus placeholder-nya. */
        $body = $template['body'];
        if (isset($extra['tombol_jawaban']) && ! str_contains($body, '{{tombol_jawaban}}')) {
            $body .= "\n{{tombol_jawaban}}";
        }

        return model(EmailOutboxModel::class)->queue([
            'application_id' => $applicationId,
            'template_code'  => $templateCode,
            'to_email'       => $application['email'],
            'to_name'        => $application['full_name'],
            'subject'        => $this->fill($template['subject'], $values),
            'body'           => $this->fill($body, $values, true),
            'created_by'     => $userId,
        ] + ($review ? ['status' => 'held'] : []));
    }

    /**
     * Seperti queueForApplication(), tapi penerimanya staf HR (mis. pemberitahuan
     * permintaan jadwal ulang), bukan pelamar. Placeholder lamaran tetap tersedia.
     */
    public function queueForStaff(string $templateCode, int $applicationId, string $toEmail, string $toName, array $extra = []): ?int
    {
        $template    = model(EmailTemplateModel::class)->findByCode($templateCode);
        $application = model(ApplicationModel::class)->findDetailed($applicationId);
        if (! $template || ! $application || $toEmail === '') {
            return null;
        }

        $values = array_merge($this->baseValues($application), ['nama_penerima' => $toName], $extra);

        return model(EmailOutboxModel::class)->queue([
            'application_id' => $applicationId,
            'template_code'  => $templateCode,
            'to_email'       => $toEmail,
            'to_name'        => $toName,
            'subject'        => $this->fill($template['subject'], $values),
            'body'           => $this->fill($template['body'], $values, true),
        ]);
    }

    /** Nilai placeholder standar yang selalu tersedia untuk sebuah lamaran. */
    public function baseValues(array $application, ?int $userId = null): array
    {
        $settings = model(SettingModel::class);

        $senderName = $settings->value('company_name', 'HRD');
        if ($userId) {
            $senderName = model(\App\Models\UserModel::class)->find($userId)['name'] ?? $senderName;
        }

        return [
            'nama_kandidat'     => $application['full_name'],
            'posisi'            => $application['job_title'],
            'unit'              => $application['unit_name'] ?? '-',
            'perusahaan'        => $settings->value('company_name', 'PT. Wulandari Bangun Laksana Tbk'),
            'kode_lamaran'      => model(ApplicationModel::class)
                ->referenceCode((int) $application['id'], $application['applied_at']),
            'nama_hr'           => $senderName,
            'kontak_hr'         => trim((string) $settings->value('hr_email') . ' ' . $settings->value('hr_phone')),
            'tanggal_interview' => '-',
            'jam_interview'     => '-',
            'lokasi'            => '-',
            'link_meeting'      => '-',
            // Terisi hanya untuk email jadwal; kosong agar tak tampil mentah.
            'tombol_jawaban'    => '',
            'pesan_hr'          => '',
        ];
    }

    /** Nilai yang memang berupa HTML buatan sistem; isian orang di dalamnya sudah diamankan. */
    private const HTML_VALUES = ['tombol_jawaban', 'pesan_hr', 'alasan'];

    /**
     * Ganti {{placeholder}} dengan nilainya; yang tak dikenal dibiarkan apa adanya.
     * Di badan email ($html) isian orang diamankan: nama pelamar yang berisi
     * tautan tidak boleh menjadi tautan di email resmi HRD.
     */
    public function fill(string $text, array $values, bool $html = false): string
    {
        foreach ($values as $key => $value) {
            if ($html && ! in_array($key, self::HTML_VALUES, true)) {
                $value = esc((string) $value);
            }
            $text = str_replace('{{' . $key . '}}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * Kirim antrean yang tertunda. Dipanggil dari perintah CLI
     * (`php spark email:send`) supaya bisa dijadwalkan lewat cron.
     *
     * @return array{sent:int, failed:int}
     */
    public function flush(int $limit = 25): array
    {
        $rows   = model(EmailOutboxModel::class)->pending($limit);
        $sent   = 0;
        $failed = 0;

        foreach ($rows as $row) {
            $this->deliver($row) ? $sent++ : $failed++;
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Kirim satu baris antrean SEKARANG dan kembalikan berhasil/tidak. Dipakai
     * saat aksi HR ingin emailnya langsung terkirim begitu disimpan (mis.
     * undangan interview), bukan menunggu proses antrean berkala.
     *
     * Gagal kirim tidak pernah melempar keluar: barisnya ditandai `failed` di
     * antrean sehingga aksi HR tetap berhasil dan emailnya bisa dikirim ulang.
     */
    public function sendNow(int $outboxId): bool
    {
        $row = model(EmailOutboxModel::class)->find($outboxId);

        return $row ? $this->deliver($row) : false;
    }

    /** true bila SMTP belum dikonfigurasi, sehingga pengiriman pasti gagal. */
    public function smtpReady(): bool
    {
        $email = config('Email');

        return $email->protocol !== 'smtp' || ! empty($email->SMTPHost);
    }

    /** Kirim satu baris; catat hasilnya ke antrean. */
    private function deliver(array $row): bool
    {
        $outbox = model(EmailOutboxModel::class);
        $mailer = service('email', null, false);
        $mailer->setTo($row['to_email'], $row['to_name'] ?? '');
        $mailer->setSubject($row['subject']);
        $mailer->setMessage($row['body']);

        try {
            if ($mailer->send(false)) {
                $outbox->markSent((int) $row['id']);
                (new SentFolder())->save($mailer->archive['headerStr'] . $mailer->archive['finalBody']);

                return true;
            }

            $outbox->markFailed((int) $row['id'], strip_tags($mailer->printDebugger(['headers'])), (int) $row['attempts']);
        } catch (\Throwable $e) {
            $outbox->markFailed((int) $row['id'], $e->getMessage(), (int) $row['attempts']);
        }

        return false;
    }
}
