<?php
/*  ------------------------------------------------------------------
    pasien_info.php
    Menampilkan tabel identitas pasien untuk setiap halaman cetak
    ------------------------------------------------------------------ */
?>
<div class="patient-info">
    <table class="patient-info">
        <tr>
            <td width="20%"><strong>Nama</strong></td>
            <td width="30%">
                <?= ($pasien['jk'] == 'L' ? 'Tn. ' : 'Ny. ') . htmlspecialchars($pasien['nm_pasien']) ?>
            </td>
            <td width="20%"><strong>Instansi/Perusahaan</strong></td>
            <td width="30%"><?= htmlspecialchars($perusahaan) ?></td>
        </tr>
        <tr>
            <td><strong>No. RM</strong></td>
            <td><?= htmlspecialchars($pasien['no_rkm_medis']) ?></td>
            <td><strong>NIP/Departemen</strong></td>
            <td><?= htmlspecialchars($nip_departemen) ?></td>
        </tr>
        <tr>
            <td><strong>Umur / JK</strong></td>
            <td><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></td>
            <td><strong>Jenis Pekerjaan</strong></td>
            <td><?= htmlspecialchars($jenis_pekerjaan) ?></td>
        </tr>
        <tr>
            <td><strong>Tanggal MCU</strong></td>
            <td><?= date('d-m-Y', strtotime($pasien['tanggal_registrasi'])) ?></td>
            <td><strong>Tanggal Pemeriksaan</strong></td>
            <td><?= date('d-m-Y', strtotime($hasil_info['tanggal_terakhir'])) ?></td>
        </tr>
    </table>
</div>

