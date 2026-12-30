<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$isEdit  = ! empty($interview);
$action  = $isEdit ? site_url('interview/' . $interview['id'] . '/ubah') : site_url('interview/baru/' . $app['id']);
$chosen  = $chosen ?? [];
$usulan  = ! empty($pakaiUsulan);
$waktu   = $isEdit ? ($usulan ? $interview['reschedule_proposed_at'] : $interview['scheduled_at']) : null;
$vTgl    = old('tanggal', $isEdit ? date('Y-m-d', strtotime($waktu)) : '');
$vJam    = old('jam', $isEdit ? date('H:i', strtotime($waktu)) : '10:00');
?>

<div class="page-head">
    <div>
        <a href="<?= site_url('pelamar/' . $app['id']) ?>#interview" style="font-size:13px; color:var(--ink-soft);">← Kembali ke pelamar</a>
        <h1 class="page-title" style="margin-top:8px;">
            <span class="chip"><?= icon('calendar') ?></span>
            <?= $isEdit ? 'Ubah Jadwal Interview' : 'Jadwalkan Interview' ?>
        </h1>
        <p class="page-sub"><?= esc($app['full_name']) ?> · <?= esc($app['job_title']) ?> (<?= esc($app['unit_name']) ?>)</p>
    </div>
</div>

<?php if ($isEdit && $interview['response_status'] === 'reschedule_requested'): ?>
    <div class="alert alert-info" style="margin-bottom:18px;"><?= icon('clock') ?><span>
        Pelamar minta jadwal ulang ke <b><?= hari($interview['reschedule_proposed_at']) ?>, <?= tgl($interview['reschedule_proposed_at'], true) ?> WITA</b>.
        Alasan: <?= esc($interview['response_reason']) ?>
        <?= $usulan ? '<br>Tanggal & jam di bawah sudah diisi usulan pelamar — ubah bila perlu.' : '' ?>
    </span></div>
<?php endif; ?>

<form method="post" action="<?= $action ?>">
    <?= csrf_field() ?>

    <style>
        .jadwal-kolom { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); align-items: start; }
        @media (max-width: 820px) { .jadwal-kolom { grid-template-columns: minmax(0, 1fr); } }
    </style>
    <div class="grid jadwal-kolom">
        <div class="card">
            <div class="section-title" style="margin-top:0;">Waktu & Tempat</div>

            <div class="grid grid-2">
                <div class="form-row">
                    <label for="round">Putaran</label>
                    <input type="number" id="round" name="round" class="form-control" min="1" value="<?= (int) ($isEdit ? $interview['round'] : $nextRound) ?>">
                </div>
                <div class="form-row">
                    <label for="title">Judul (opsional)</label>
                    <input type="text" id="title" name="title" class="form-control" value="<?= esc(old('title', $isEdit ? $interview['title'] : '')) ?>" placeholder="mis. Wawancara HRD">
                </div>
                <div class="form-row">
                    <label for="tanggal">Tanggal <span class="req">*</span></label>
                    <input type="date" id="tanggal" name="tanggal" class="form-control" required
                           value="<?= esc($vTgl) ?>">
                </div>
                <div class="form-row">
                    <label for="jam">Jam <span class="req">*</span></label>
                    <input type="time" id="jam" name="jam" class="form-control" required value="<?= esc($vJam) ?>">
                </div>
                <div class="form-row">
                    <label for="duration_min">Durasi (menit)</label>
                    <input type="number" id="duration_min" name="duration_min" class="form-control" min="15" step="15" value="<?= esc(old('duration_min', $isEdit ? $interview['duration_min'] : 60)) ?>">
                </div>
                <div class="form-row">
                    <label for="mode">Mode</label>
                    <select id="mode" name="mode" class="form-control" data-mode>
                        <?php foreach (\App\Models\InterviewModel::MODES as $key => $label): ?>
                            <option value="<?= $key ?>" <?= old('mode', $isEdit ? $interview['mode'] : '') === $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row" data-when="onsite,phone">
                <label for="location">Lokasi</label>
                <input type="text" id="location" name="location" class="form-control" value="<?= esc(old('location', $isEdit ? $interview['location'] : '')) ?>" placeholder="mis. Ruang Rapat HRD, Lantai 3">
            </div>
            <div class="form-row" data-when="online">
                <label for="meeting_link">Tautan Meeting</label>
                <input type="url" id="meeting_link" name="meeting_link" class="form-control" value="<?= esc(old('meeting_link', $isEdit ? $interview['meeting_link'] : '')) ?>" placeholder="https://meet.google.com/...">
            </div>
        </div>

        <div>
            <div class="card">
                <div class="section-title" style="margin-top:0;">Pewawancara</div>
                <?php if ($interviewers === []): ?>
                    <p style="color:var(--ink-soft); font-size:13px;">Belum ada pengguna yang bisa ditugaskan di unit ini.</p>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <?php foreach ($interviewers as $uid => $nama): ?>
                            <label style="display:flex; gap:9px; align-items:center; font-size:13.5px;">
                                <input type="checkbox" name="participants[]" value="<?= $uid ?>" <?= in_array((int) $uid, array_map('intval', (array) old('participants', $chosen)), true) ? 'checked' : '' ?>>
                                <?= esc($nama) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card" style="margin-top:18px;">
                <label style="display:flex; gap:9px; align-items:flex-start; font-size:13px;">
                    <input type="checkbox" name="kirim_undangan" value="1" style="margin-top:3px;" <?= ! $isEdit || $usulan ? 'checked' : '' ?>>
                    <span><?= $isEdit
                        ? 'Kirim undangan baru ke pelamar. Bila tanggal/jam berubah, tombol di email lama otomatis tidak berlaku dan pelamar diminta konfirmasi lagi.'
                        : 'Kirim email undangan ke pelamar begitu jadwal disimpan.' ?></span>
                </label>
                <p style="font-size:11.5px; color:var(--ink-faint); margin:8px 0 0;">
                    Undangan tercatat di riwayat email pelamar. Bila server email belum diatur,
                    undangan menunggu di antrean untuk dikirim ulang.
                </p>
            </div>

            <?php if (str_starts_with((string) session()->getFlashdata('error'), 'Jadwal bentrok')): ?>
                <div class="card" style="margin-top:18px;">
                    <label style="display:flex; gap:9px; align-items:center; font-size:13px;">
                        <input type="checkbox" name="tetap_bentrok" value="1"> Tetap simpan walau bentrok
                    </label>
                </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center; margin-top:18px;">
                <?= icon('check') ?> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Jadwal' ?>
            </button>
        </div>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
/* Tampilkan lokasi atau tautan sesuai mode interview. */
(function () {
    var mode = document.querySelector('[data-mode]');
    if (!mode) return;
    function sync() {
        document.querySelectorAll('[data-when]').forEach(function (el) {
            el.style.display = el.getAttribute('data-when').split(',').indexOf(mode.value) >= 0 ? '' : 'none';
        });
    }
    mode.addEventListener('change', sync);
    sync();
})();
</script>
<?= $this->endSection() ?>
