<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<div class="page-head">
    <div>
        <h1 class="page-title"><span class="chip"><?= icon('mail') ?></span> Email</h1>
        <p class="page-sub">Antrean kiriman ke pelamar</p>
    </div>
    <div class="spacer"></div>
    <a href="<?= site_url('email/template') ?>" class="btn btn-ghost"><?= icon('edit') ?> Template</a>
    <?php if ($counts['queued'] + $counts['failed'] > 0): ?>
        <form method="post" action="<?= site_url('email/kirim-semua') ?>" style="display:inline;">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" data-confirm="Kirim semua email yang tertunda sekarang?">
                <?= icon('mail') ?> Kirim Semua Tertunda
            </button>
        </form>
    <?php endif; ?>
</div>

<?php if ($counts['held'] > 0): ?>
    <div class="alert alert-info">
        <?= icon('info') ?>
        <span><b><?= (int) $counts['held'] ?> email perlu ditinjau.</b> Buka isinya, lalu kirim atau buang. Email ini tidak terkirim sendiri.</span>
    </div>
<?php endif; ?>
<?php if (! $smtpReady): ?>
    <div class="alert alert-info">
        <?= icon('info') ?>
        <span>Server email (SMTP) belum diatur di <b>.env</b>. Email tetap tercatat di antrean dan bisa dikirim setelah SMTP dikonfigurasi.</span>
    </div>
<?php endif; ?>

<div style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
    <?php
    $tabs = [
        ''       => 'Semua (' . $counts['all'] . ')',
        'held'   => 'Perlu Ditinjau (' . $counts['held'] . ')',
        'queued' => 'Antre (' . $counts['queued'] . ')',
        'sent'   => 'Terkirim (' . $counts['sent'] . ')',
        'failed' => 'Gagal (' . $counts['failed'] . ')',
    ];
    foreach ($tabs as $key => $label): ?>
        <a href="<?= site_url('email') . ($key ? '?status=' . $key : '') ?>"
           class="btn <?= $filter === $key ? 'btn-primary' : 'btn-ghost' ?> btn-sm"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<div class="table-wrap">
    <?php if ($rows === []): ?>
        <?= empty_state('mail', 'Belum ada email', 'Email otomatis & manual ke pelamar tercatat di sini.') ?>
    <?php else: ?>
        <table class="data roomy">
            <thead>
                <tr><th>Penerima</th><th>Subjek</th><th>Status</th><th>Dibuat</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $mail): ?>
                    <tr>
                        <td>
                            <b><?= esc($mail['to_name'] ?: $mail['to_email']) ?></b><br>
                            <small><?= esc($mail['to_email']) ?></small>
                        </td>
                        <td>
                            <a href="<?= site_url('email/' . $mail['id']) ?>"><?= esc($mail['subject']) ?></a>
                            <?php if ($mail['last_error']): ?>
                                <br><small style="color:var(--red);"><?= esc(mb_substr($mail['last_error'], 0, 60)) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= \App\Models\EmailOutboxModel::BADGES[$mail['status']] ?>"><?= \App\Models\EmailOutboxModel::LABELS[$mail['status']] ?></span>
                            <?php if ((int) $mail['attempts'] > 0): ?><small style="color:var(--ink-faint);"> · <?= (int) $mail['attempts'] ?>x</small><?php endif; ?>
                        </td>
                        <td><small><?= sejak($mail['created_at']) ?></small></td>
                        <td style="text-align:right; white-space:nowrap;">
                            <?php if ($mail['status'] !== 'sent'): ?>
                                <form method="post" action="<?= site_url('email/' . $mail['id'] . '/kirim') ?>" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm"><?= icon('mail') ?> Kirim</button>
                                </form>
                                <form method="post" action="<?= site_url('email/' . $mail['id'] . '/buang') ?>" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm" aria-label="Buang email" title="Buang" data-confirm="Buang email ini? Email tidak akan dikirim."><?= icon('trash') ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?= $this->endSection() ?>
