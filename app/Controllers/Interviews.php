<?php

namespace App\Controllers;

use App\Libraries\EmailQueue;
use App\Libraries\InterviewLink;
use App\Models\ApplicationNoteModel;
use App\Models\ApplicationModel;
use App\Models\InterviewModel;
use App\Models\EvaluationModel;
use App\Models\InterviewParticipantModel;
use App\Models\UserModel;

/**
 * Jadwal interview. Setiap jadwal mencatat SIAPA yang menjadwalkan (created_by),
 * KAPAN diproses (created_at, otomatis), dan UNTUK KAPAN (scheduled_at) — tiga
 * hal yang diminta agar penjadwalan bisa ditelusuri.
 */
class Interviews extends BaseController
{
    /** Agenda semua interview dalam rentang, untuk halaman daftar/kalender. */
    public function index()
    {
        $unitId = $this->scopeUnitId();
        $from   = $this->request->getGet('from') ?: date('Y-m-d');
        $to     = $this->request->getGet('to') ?: date('Y-m-d', strtotime($from . ' +30 days'));

        /* Interviewer hanya melihat jadwal yang menugaskan dirinya. */
        $onlyUser = $this->isRole('interviewer') ? $this->auth['id'] : null;

        return $this->render('interviews/index', [
            'title'   => 'Interview',
            'active'  => 'interviews',
            'rows'    => model(InterviewModel::class)->between($from . ' 00:00:00', $to . ' 23:59:59', $unitId, $onlyUser),
            'filters' => ['from' => $from, 'to' => $to],
        ]);
    }

    /** Formulir jadwal baru untuk satu lamaran. */
    public function create(int $applicationId)
    {
        $application = $this->scopedApplication($applicationId);
        if (! $application) {
            return redirect()->to(site_url('pelamar'))->with('error', 'Pelamar tidak ditemukan.');
        }

        if (! $this->isRole('superadmin', 'hr_admin', 'hr_staff')) {
            return redirect()->to(site_url('pelamar/' . $applicationId))->with('error', 'Anda tidak berhak menjadwalkan interview.');
        }

        return $this->render('interviews/form', [
            'title'         => 'Jadwalkan Interview',
            'active'        => 'interviews',
            'app'           => $application,
            'nextRound'     => model(InterviewModel::class)->nextRound($applicationId),
            'interviewers'  => model(UserModel::class)->interviewerOptions($application['unit_id']),
        ]);
    }

    public function store(int $applicationId)
    {
        $application = $this->scopedApplication($applicationId);
        if (! $application) {
            return redirect()->to(site_url('pelamar'))->with('error', 'Pelamar tidak ditemukan.');
        }

        if (! $this->isRole('superadmin', 'hr_admin', 'hr_staff')) {
            return redirect()->to(site_url('pelamar/' . $applicationId))->with('error', 'Anda tidak berhak menjadwalkan interview.');
        }

        $tanggal = trim((string) $this->request->getPost('tanggal'));
        $jam     = trim((string) $this->request->getPost('jam'));
        $scheduledAt = $tanggal && $jam ? $tanggal . ' ' . $jam . ':00' : null;

        $dipilih = $this->chosenParticipants($application['unit_id']);
        if ($scheduledAt && $masalah = $this->scheduleProblem($applicationId, $scheduledAt, $dipilih)) {
            return redirect()->back()->withInput()->with('error', $masalah);
        }

        $interviews = model(InterviewModel::class);
        $data = [
            'application_id' => $applicationId,
            'round'          => (int) $this->request->getPost('round') ?: 1,
            'title'          => $this->request->getPost('title') ?: null,
            'mode'           => $this->request->getPost('mode') ?: 'onsite',
            'scheduled_at'   => $scheduledAt,
            'duration_min'   => (int) $this->request->getPost('duration_min') ?: 60,
            'location'       => $this->request->getPost('location') ?: null,
            'meeting_link'   => $this->request->getPost('meeting_link') ?: null,
            'status'         => 'scheduled',
            'created_by'     => $this->auth['id'],   // siapa yang menjadwalkan
        ] + InterviewModel::freshResponse();

        if (! $interviews->insert($data)) {
            return redirect()->back()->withInput()->with('errors', $interviews->errors());
        }

        $interviewId = $interviews->getInsertID();

        model(InterviewParticipantModel::class)->sync($interviewId, $dipilih);
        $diberitahu = (new \App\Libraries\InterviewNotice())->panel($interviews->find($interviewId), 'Anda ditugaskan mewawancarai');

        /* Undangan ke pelamar. Diminta: langsung dikirim begitu jadwal
           disimpan, bukan sekadar diantrekan. */
        $pesanEmail = $this->request->getPost('kirim_undangan')
            ? $this->sendInvitation((int) $interviewId)
            : '';

        return redirect()->to(site_url('pelamar/' . $applicationId) . '#interview')
            ->with('success', 'Interview dijadwalkan.' . $pesanEmail . ($diberitahu ? ' Pewawancara diberi tahu lewat email.' : ''));
    }

    /** Form ubah jadwal interview yang sudah ada. */
    public function edit(int $id)
    {
        $interview = model(InterviewModel::class)->detailed()->where('interviews.id', $id)->first();
        if (! $interview || ! $this->reachable($interview)) {
            return redirect()->to(site_url('interview'))->with('error', 'Jadwal tidak ditemukan.');
        }
        if (! $this->isRole('superadmin', 'hr_admin', 'hr_staff')) {
            return redirect()->to(site_url('pelamar/' . $interview['application_id']))->with('error', 'Anda tidak berhak mengubah jadwal.');
        }

        return $this->render('interviews/form', [
            'title'        => 'Ubah Jadwal Interview',
            'active'       => 'interviews',
            'app'          => $this->scopedApplication((int) $interview['application_id']),
            'interview'    => $interview,
            'nextRound'    => (int) $interview['round'],
            'interviewers' => model(UserModel::class)->interviewerOptions($interview['unit_id']),
            'chosen'       => model(InterviewParticipantModel::class)->idsFor($id),
            /* Dari tombol "Atur waktu lain" pada permintaan jadwal ulang:
               form terisi usulan pelamar dan undangan baru dicentang. */
            'pakaiUsulan'  => $this->request->getGet('usulan') && $interview['reschedule_proposed_at'],
        ]);
    }

    public function updateInterview(int $id)
    {
        $interview = model(InterviewModel::class)->detailed()->where('interviews.id', $id)->first();
        if (! $interview || ! $this->reachable($interview)) {
            return redirect()->to(site_url('interview'))->with('error', 'Jadwal tidak ditemukan.');
        }
        if (! $this->isRole('superadmin', 'hr_admin', 'hr_staff')) {
            return redirect()->to(site_url('pelamar/' . $interview['application_id']))->with('error', 'Anda tidak berhak mengubah jadwal.');
        }

        $tanggal = trim((string) $this->request->getPost('tanggal'));
        $jam     = trim((string) $this->request->getPost('jam'));
        $scheduledAt = $tanggal && $jam ? $tanggal . ' ' . $jam . ':00' : $interview['scheduled_at'];

        $data = [
            'round'        => (int) $this->request->getPost('round') ?: (int) $interview['round'],
            'title'        => $this->request->getPost('title') ?: null,
            'mode'         => $this->request->getPost('mode') ?: 'onsite',
            'scheduled_at' => $scheduledAt,
            'duration_min' => (int) $this->request->getPost('duration_min') ?: 60,
            'location'     => $this->request->getPost('location') ?: null,
            'meeting_link' => $this->request->getPost('meeting_link') ?: null,
        ];

        $dipilih = $this->chosenParticipants($interview['unit_id']);
        $semula  = model(InterviewParticipantModel::class)->idsFor($id);
        $geser   = $scheduledAt !== $interview['scheduled_at'];
        if (($geser || array_diff($dipilih, $semula) || $data['duration_min'] !== (int) $interview['duration_min'])
            && $masalah = $this->scheduleProblem((int) $interview['application_id'], $scheduledAt, $dipilih, $id, $geser)) {
            return redirect()->back()->withInput()->with('error', $masalah);
        }

        /* Waktu berubah: jawaban pelamar atas jadwal lama tak berlaku lagi dan
           tombol di email lama dimatikan. */
        if ($geser) {
            $data += InterviewModel::freshResponse();
        }

        $interviews = model(InterviewModel::class);
        if (! $interviews->update($id, $data)) {
            return redirect()->back()->withInput()->with('errors', $interviews->errors());
        }

        /* Yang dilepas diberi tahu sebelum daftarnya diganti. */
        $notice = new \App\Libraries\InterviewNotice();
        if ($lepas = array_values(array_diff($semula, $dipilih))) {
            $notice->panel($interview, 'Anda tidak lagi ditugaskan pada interview ini', $lepas);
        }
        model(InterviewParticipantModel::class)->sync($id, $dipilih);
        $kini = $interviews->find($id);
        if ($baru = array_values(array_diff($dipilih, $semula))) {
            $notice->panel($kini, 'Anda ditugaskan mewawancarai', $baru);
        }
        $pindahTempat = $kini['location'] !== $interview['location'] || $kini['meeting_link'] !== $interview['meeting_link'];
        if (($geser || $pindahTempat) && $tetap = array_values(array_intersect($dipilih, $semula))) {
            $notice->panel($kini, 'Jadwal interview berubah', $tetap);
        }

        $pesanEmail = $this->request->getPost('kirim_undangan') ? $this->sendInvitation($id) : '';

        return redirect()->to(site_url('pelamar/' . $interview['application_id']) . '#interview')
            ->with('success', 'Jadwal interview diperbarui.' . $pesanEmail);
    }

    /** Setujui usulan pelamar apa adanya: jadwal dipindah dan undangan baru dikirim. */
    public function approveReschedule(int $id)
    {
        $interview = $this->rescheduleRequest($id);
        if (is_string($interview)) {
            return redirect()->back()->with('error', $interview);
        }

        $usulan = $interview['reschedule_proposed_at'];
        if (strtotime($usulan) <= time()) {
            return redirect()->to(site_url('interview/' . $id . '/ubah?usulan=1'))
                ->with('error', 'Waktu usulan pelamar sudah lewat. Tentukan waktu lain.');
        }
        $bentrok = model(InterviewModel::class)->clashes((int) $interview['application_id'], $usulan, (int) $interview['duration_min'],
            model(InterviewParticipantModel::class)->idsFor($id), $id);
        if ($bentrok !== []) {
            return redirect()->to(site_url('interview/' . $id . '/ubah?usulan=1'))
                ->with('error', 'Waktu usulan bentrok: ' . implode('; ', $bentrok) . '. Tentukan waktu lain.');
        }
        model(InterviewModel::class)->update($id, ['scheduled_at' => $usulan] + InterviewModel::freshResponse());
        (new \App\Libraries\InterviewNotice())->panel(model(InterviewModel::class)->find($id), 'Jadwal interview berubah');
        $this->note($interview, 'Permintaan jadwal ulang disetujui. Jadwal dipindah ke '
            . hari($usulan) . ', ' . tgl($usulan, true) . ' WITA.');

        return redirect()->to(site_url('pelamar/' . $interview['application_id']) . '#interview')
            ->with('success', 'Jadwal dipindah sesuai usulan pelamar.' . $this->sendInvitation($id));
    }

    /** Tolak usulan: jadwal tetap, pelamar diberi tahu dan diminta konfirmasi lagi. */
    public function declineReschedule(int $id)
    {
        $interview = $this->rescheduleRequest($id);
        if (is_string($interview)) {
            return redirect()->back()->with('error', $interview);
        }

        $pesan = trim((string) $this->request->getPost('pesan'));
        model(InterviewModel::class)->update($id, InterviewModel::freshResponse(false));
        $this->note($interview, 'Permintaan jadwal ulang ditolak; jadwal tetap.' . ($pesan !== '' ? ' Pesan ke pelamar: ' . $pesan : ''));

        $fresh = model(InterviewModel::class)->find($id);
        $hasil = $this->queueAndSend('interview_reschedule_declined', $fresh, [
            'pesan_hr' => $pesan !== '' ? '<p>' . nl2br(esc($pesan)) . '</p>' : '',
        ]);

        return redirect()->to(site_url('pelamar/' . $interview['application_id']) . '#interview')
            ->with('success', 'Permintaan jadwal ulang ditolak, jadwal tetap.' . $hasil);
    }

    /** Ubah status jadwal (selesai / batal / tidak hadir). */
    public function setStatus(int $id)
    {
        $interview = model(InterviewModel::class)->detailed()->where('interviews.id', $id)->first();
        if (! $interview || ! $this->reachable($interview)) {
            return redirect()->to(site_url('interview'))->with('error', 'Jadwal tidak ditemukan.');
        }

        $status = (string) $this->request->getPost('status');
        if (! isset(InterviewModel::STATUSES[$status])) {
            return redirect()->back()->with('error', 'Status tidak dikenal.');
        }

        model(InterviewModel::class)->update($id, ['status' => $status]);

        /* Jadwal yang belum lewat dibatalkan HR: pewawancara diberi tahu, dan
           pelamar juga bila undangannya sudah pernah dikirim. */
        $pesan = '';
        if ($status === 'canceled' && $interview['status'] === 'scheduled' && strtotime($interview['scheduled_at']) > time()) {
            (new \App\Libraries\InterviewNotice())->panel($interview, 'Interview dibatalkan');
            $pesan = $interview['invited_at']
                ? $this->queueAndSend('interview_canceled', $interview, ['tombol_jawaban' => ''])
                : ' Undangan belum pernah dikirim, jadi pelamar tidak diberi tahu.';
        }

        return redirect()->to(site_url('pelamar/' . $interview['application_id']) . '#interview')
            ->with('success', 'Status interview diperbarui.' . $pesan);
    }

    /** Pewawancara dari form, disaring ke yang benar-benar boleh menilai di unit ini. */
    private function chosenParticipants($unitId): array
    {
        $sah = array_keys(model(UserModel::class)->interviewerOptions($unitId));

        return array_values(array_unique(array_intersect(
            array_map('intval', (array) $this->request->getPost('participants')),
            $sah
        )));
    }

    /** Alasan jadwal tidak bisa disimpan, atau null. Bentrok boleh diteruskan bila dicentang. */
    private function scheduleProblem(int $applicationId, string $at, array $userIds, ?int $exceptId = null, bool $cekLampau = true): ?string
    {
        $waktu = strtotime($at);
        if ($waktu === false) {
            return null; // format dinilai model
        }
        if ($cekLampau && $waktu <= time()) {
            return 'Waktu interview sudah lewat. Pilih tanggal dan jam yang akan datang.';
        }
        if ($this->request->getPost('tetap_bentrok')) {
            return null;
        }
        $menit   = (int) $this->request->getPost('duration_min') ?: 60;
        $bentrok = model(InterviewModel::class)->clashes($applicationId, $at, $menit, $userIds, $exceptId);

        return $bentrok === [] ? null : 'Jadwal bentrok: ' . implode('; ', $bentrok)
            . '. Ubah waktunya, atau centang "Tetap simpan walau bentrok".';
    }

    /**
     * Form penilaian untuk satu jadwal. Boleh diisi oleh pewawancara yang
     * ditugaskan pada jadwal itu, atau manajer HR. Nilai lama (bila sudah
     * pernah mengisi) ditampilkan untuk diperbarui.
     */
    public function evaluate(int $interviewId)
    {
        $interview = model(InterviewModel::class)->detailed()->where('interviews.id', $interviewId)->first();
        if (! $interview || ! $this->reachable($interview)) {
            return redirect()->to(site_url('interview'))->with('error', 'Jadwal tidak ditemukan.');
        }

        if (! $this->canEvaluate($interviewId)) {
            return redirect()->to($this->afterEvaluation($interview))
                ->with('error', 'Anda tidak ditugaskan menilai interview ini.');
        }

        return $this->render('interviews/evaluate', [
            'title'     => 'Penilaian Interview',
            'active'    => 'interviews',
            'interview' => $interview,
            'app'       => model(ApplicationModel::class)->findDetailed((int) $interview['application_id']),
            'mine'      => model(EvaluationModel::class)->findMine($interviewId, $this->auth['id']),
        ]);
    }

    public function saveEvaluation(int $interviewId)
    {
        $interview = model(InterviewModel::class)->detailed()->where('interviews.id', $interviewId)->first();
        if (! $interview || ! $this->reachable($interview) || ! $this->canEvaluate($interviewId)) {
            return redirect()->to(site_url('interview'))->with('error', 'Anda tidak berhak menilai interview ini.');
        }

        $data = [
            'score_technical'     => $this->score('score_technical'),
            'score_communication' => $this->score('score_communication'),
            'score_attitude'      => $this->score('score_attitude'),
            'score_experience'    => $this->score('score_experience'),
            'score_culture'       => $this->score('score_culture'),
            'recommendation'      => $this->request->getPost('recommendation') ?: 'neutral',
            'strengths'           => $this->request->getPost('strengths') ?: null,
            'weaknesses'          => $this->request->getPost('weaknesses') ?: null,
            'notes'               => $this->request->getPost('notes') ?: null,
        ];

        /* submit() menghitung overall & menyegarkan rata-rata kandidat, lalu
           menandai jadwal ini selesai bila belum. */
        $evaluations = model(EvaluationModel::class);
        if (! $evaluations->submit($interviewId, $this->auth['id'], $data, (int) $interview['application_id'])) {
            return redirect()->back()->withInput()->with('errors', $evaluations->errors() ?: ['Penilaian gagal disimpan.']);
        }
        if ($interview['status'] === 'scheduled') {
            model(InterviewModel::class)->update($interviewId, ['status' => 'completed']);
        }

        return redirect()->to($this->afterEvaluation($interview))
            ->with('success', 'Penilaian disimpan.');
    }

    /** Pewawancara kembali ke agenda (halaman pelamar khusus HR); HR ke kartu interview pelamar. */
    private function afterEvaluation(array $interview): string
    {
        return $this->isRole('interviewer')
            ? site_url('interview')
            : site_url('pelamar/' . $interview['application_id']) . '#interview';
    }

    /** Skala 1–5; kosong berarti aspek tak dinilai. */
    private function score(string $field): ?int
    {
        $v = $this->request->getPost($field);

        return ($v === null || $v === '') ? null : max(1, min(5, (int) $v));
    }

    /** Boleh menilai bila ditugaskan pada jadwal, atau manajer HR. */
    private function canEvaluate(int $interviewId): bool
    {
        return $this->isRole('superadmin', 'hr_admin')
            || model(InterviewParticipantModel::class)->isAssigned($interviewId, (int) $this->auth['id']);
    }

    /** Kirim undangan (dengan tombol jawaban) untuk jadwal ini; kembalikan kalimat hasil untuk flash. */
    private function sendInvitation(int $interviewId): string
    {
        $interview = model(InterviewModel::class)->find($interviewId);
        $hasil     = $this->queueAndSend('interview_invitation', $interview);
        model(InterviewModel::class)->update($interviewId, ['invited_at' => date('Y-m-d H:i:s')]);

        return $hasil;
    }

    /**
     * Susun email jadwal ke pelamar, catat di antrean, lalu kirim seketika.
     * Tetap lewat antrean lebih dulu supaya ada jejak & bisa dikirim ulang.
     */
    private function queueAndSend(string $template, array $interview, array $extra = []): string
    {
        $interview = model(InterviewModel::class)->withNonce($interview);
        $queue     = new EmailQueue();
        $outboxId  = $queue->queueForApplication($template, (int) $interview['application_id'],
            $extra + InterviewLink::placeholders($interview), $this->auth['id']);

        if ($outboxId === null) {
            return ' Namun template email tidak aktif, jadi email tidak dibuat.';
        }
        if (! $queue->smtpReady()) {
            return ' Email tersimpan di antrean, tapi SMTP belum diatur — belum terkirim.';
        }

        return $queue->sendNow($outboxId)
            ? ' Email langsung dikirim ke pelamar.'
            : ' Email gagal terkirim dan menunggu di antrean untuk dikirim ulang.';
    }

    /** Jadwal dengan permintaan jadwal ulang yang masih menunggu, atau pesan kesalahan. */
    private function rescheduleRequest(int $id): array|string
    {
        $interview = model(InterviewModel::class)->detailed()->where('interviews.id', $id)->first();
        if (! $interview || ! $this->reachable($interview)) {
            return 'Jadwal tidak ditemukan.';
        }
        if (! $this->isRole('superadmin', 'hr_admin', 'hr_staff')) {
            return 'Anda tidak berhak mengubah jadwal.';
        }
        if ($interview['status'] !== 'scheduled' || $interview['response_status'] !== 'reschedule_requested') {
            return 'Tidak ada permintaan jadwal ulang yang menunggu untuk jadwal ini.';
        }

        return $interview;
    }

    private function note(array $interview, string $text): void
    {
        model(ApplicationNoteModel::class)->insert([
            'application_id' => (int) $interview['application_id'],
            'user_id'        => $this->auth['id'],
            'note'           => 'Interview putaran ' . (int) $interview['round'] . ': ' . $text,
        ]);
    }

    private function scopedApplication(int $id): ?array
    {
        $builder = model(ApplicationModel::class)->detailed()->where('applications.id', $id);
        $builder = model(ApplicationModel::class)->scopeUnit($builder, $this->scopeUnitId());

        return $builder->first();
    }

    /** Apakah jadwal ini boleh disentuh user (dalam unitnya). */
    private function reachable(array $interview): bool
    {
        $unitId = $this->scopeUnitId();

        return $unitId === null || (int) $interview['unit_id'] === $unitId;
    }
}
