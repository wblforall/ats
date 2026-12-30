<?php

namespace App\Database\Seeds;

/**
 * Template pemberitahuan interview: pembatalan oleh HR (ke pelamar) dan
 * penugasan pewawancara. Dipakai migrasi dan EmailTemplateSeeder.
 */
class InterviewNoticeTemplates
{
    public static function all(): array
    {
        return [
            [
                'interview_canceled',
                'Interview Dibatalkan HRD',
                'Interview posisi {{posisi}} pada {{tanggal_interview}} dibatalkan',
                "<p>Halo {{nama_kandidat}},</p>\n<p>Mohon maaf, interview Anda untuk posisi <b>{{posisi}}</b> yang dijadwalkan pada <b>{{tanggal_interview}}, {{jam_interview}} WITA</b> kami batalkan. Anda tidak perlu datang pada waktu tersebut.</p>\n<p>Bila ada jadwal pengganti, kami akan mengirim undangan baru. Pertanyaan dapat disampaikan ke {{kontak_hr}}.</p>\n<p>Salam,<br>{{nama_hr}}<br>HRD {{perusahaan}}</p>",
                'Dikirim ke pelamar saat HRD membatalkan jadwal yang undangannya sudah dikirim.',
            ],
            [
                'interview_panel_hr',
                'Penugasan Pewawancara',
                '{{keterangan}}: {{nama_kandidat}} ({{posisi}}), {{tanggal_interview}}',
                "<p>Halo {{nama_penerima}},</p>\n<p><b>{{keterangan}}</b></p>\n<p><b>Pelamar:</b> {{nama_kandidat}}<br><b>Posisi:</b> {{posisi}} ({{unit}})<br><b>Waktu:</b> {{tanggal_interview}}, {{jam_interview}} WITA<br><b>Tempat:</b> {{lokasi}}<br><b>Tautan daring:</b> {{link_meeting}}</p>\n<p>Agenda dan formulir penilaian:<br><a href=\"{{link_agenda}}\">{{link_agenda}}</a></p>\n<p>— WBL ATS</p>",
                'Dikirim ke pewawancara saat ditugaskan, jadwal berubah, atau dibatalkan.',
            ],
        ];
    }
}
