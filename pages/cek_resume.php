<?php
include '../conf/koneksi.php';

$query = "SELECT r.*, p.nama, p.no_rm 
          FROM resume_medis r
          JOIN pasien p ON r.id_pasien = p.id
          ORDER BY r.created_at DESC";
$result = $koneksi->query($query);
?>

<div class="table-responsive">
    <table class="table table-bordered" width="100%" cellspacing="0">
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal</th>
                <th>No. RM</th>
                <th>Nama Pasien</th>
                <th>Kategori</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no = 1;
            while ($row = $result->fetch_assoc()): ?>
            <tr>
                <td><?= $no++; ?></td>
                <td><?= date('d-m-Y', strtotime($row['created_at'])); ?></td>
                <td><?= htmlspecialchars($row['no_rm']); ?></td>
                <td><?= htmlspecialchars($row['nama']); ?></td>
                <td><?= htmlspecialchars($row['kategori']); ?></td>
                <td>
                    <a href="cetak_resume.php?id=<?= $row['id']; ?>" target="_blank" class="btn btn-sm btn-info">
                        <i class="fas fa-print"></i> Cetak
                    </a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
