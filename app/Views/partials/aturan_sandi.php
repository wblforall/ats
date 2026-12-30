<ul class="aturan-sandi" data-untuk="<?= esc($untuk ?? 'password', 'attr') ?>" style="list-style:none; margin:8px 0 0; padding:0; font-size:12px; line-height:1.7;">
    <?php foreach (\App\Libraries\AturanSandi::SYARAT as $pola => $nama): ?>
        <li data-pola="<?= esc($pola, 'attr') ?>" style="color:var(--red);"><b aria-hidden="true" style="display:inline-block; width:16px;">✕</b><?= esc($nama) ?></li>
    <?php endforeach; ?>
</ul>
<script>
(function () {
    var daftar = document.currentScript.previousElementSibling;
    var isian = document.getElementById(daftar.getAttribute('data-untuk'));
    if (!isian) return;
    function cek() {
        var lengkap = true;
        daftar.querySelectorAll('li').forEach(function (li) {
            var ok = new RegExp(li.getAttribute('data-pola'), 'su').test(isian.value);
            lengkap = lengkap && ok;
            li.style.color = ok ? '#15803D' : 'var(--red)';
            li.firstElementChild.textContent = ok ? '✓' : '✕';
        });
        /* Kosong dibiarkan: di halaman ubah akun artinya sandi tidak diganti. */
        isian.setCustomValidity(isian.value === '' || lengkap ? '' : 'Kata sandi belum memenuhi semua syarat.');
        daftar.style.display = isian.value === '' && !isian.required ? 'none' : '';
    }
    isian.addEventListener('input', cek);
    cek();
})();
</script>
