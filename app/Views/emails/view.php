<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="page-head">
    <div>
        <a href="<?= site_url('email') ?>" style="font-size:13px; color:var(--ink-soft);">← Semua email</a>
        <h1 class="page-title" style="margin-top:8px;"><span class="chip"><?= icon('mail') ?></span> Email</h1>
    </div>
</div>
<div class="card" style="max-width:760px;">
    <table style="width:100%; font-size:13px; margin-bottom:16px;">
        <tr><td style="color:var(--ink-soft); padding:4px 0; width:110px;">Kepada</td><td><?= esc($mail['to_name']) ?> &lt;<?= esc($mail['to_email']) ?>&gt;</td></tr>
        <tr><td style="color:var(--ink-soft); padding:4px 0;">Subjek</td><td><b><?= esc($mail['subject']) ?></b></td></tr>
        <tr><td style="color:var(--ink-soft); padding:4px 0;">Status</td><td>
            <span class="badge <?= \App\Models\EmailOutboxModel::BADGES[$mail['status']] ?>"><?= \App\Models\EmailOutboxModel::LABELS[$mail['status']] ?></span>
            <?= $mail['sent_at'] ? ' pada ' . tgl($mail['sent_at'], true) : '' ?>
        </td></tr>
        <tr><td style="color:var(--ink-soft); padding:4px 0;">Dibuat oleh</td><td><?= esc($mail['sender_name'] ?: 'sistem') ?> · <?= tgl($mail['created_at'], true) ?></td></tr>
        <?php if ($mail['last_error']): ?>
            <tr><td style="color:var(--ink-soft); padding:4px 0;">Galat</td><td style="color:var(--red);"><?= esc($mail['last_error']) ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="section-title" style="margin-top:0;">Isi</div>
    <div style="border:1px solid var(--line); border-radius:10px; padding:16px; font-size:13.5px; line-height:1.6;">
        <?= $mail['body'] ?>
    </div>
    <?php if ($mail['status'] !== 'sent'): ?>
        <div style="display:flex; gap:8px; margin-top:16px; flex-wrap:wrap;">
            <form method="post" action="<?= site_url('email/' . $mail['id'] . '/kirim') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary"><?= icon('mail') ?> Kirim ke <?= esc($mail['to_name'] ?: $mail['to_email']) ?></button>
            </form>
            <form method="post" action="<?= site_url('email/' . $mail['id'] . '/buang') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost" data-confirm="Buang email ini? Email tidak akan dikirim."><?= icon('trash') ?> Buang</button>
            </form>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
