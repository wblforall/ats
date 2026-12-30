<?php

namespace App\Libraries;

use App\Models\InterviewParticipantModel;

/** Pemberitahuan jadwal interview ke pewawancara yang ditugaskan. */
class InterviewNotice
{
    /** @param int[]|null $only batasi ke id pengguna ini; null = semua yang ditugaskan. */
    public function panel(array $interview, string $keterangan, ?array $only = null): int
    {
        helper('ui');
        $queue  = new EmailQueue();
        $jumlah = 0;

        foreach (model(InterviewParticipantModel::class)->forInterview((int) $interview['id']) as $orang) {
            if ($only !== null && ! in_array((int) $orang['user_id'], $only, true)) {
                continue;
            }
            $id = $queue->queueForStaff('interview_panel_hr', (int) $interview['application_id'], $orang['email'], $orang['user_name'], [
                'keterangan'        => $keterangan,
                'tanggal_interview' => tgl($interview['scheduled_at']),
                'jam_interview'     => date('H:i', strtotime($interview['scheduled_at'])),
                'lokasi'            => $interview['location'] ?: '-',
                'link_meeting'      => $interview['meeting_link'] ?: '-',
                'link_agenda'       => site_url('interview'),
            ]);
            /* Gagal kirim tetap di antrean; cron mencobanya lagi. */
            if ($id !== null) {
                $jumlah++;
                if ($queue->smtpReady()) {
                    $queue->sendNow($id);
                }
            }
        }

        return $jumlah;
    }
}
