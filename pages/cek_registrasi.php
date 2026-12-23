<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Akses ditolak.");
}

include '../conf/koneksi.php';

// Query untuk mendapatkan data registrasi terbaru (diperbaiki sesuai struktur tabel)
$query = "
    SELECT 
        r.id,
        r.tanggal AS tgl_registrasi,
        r.created_at,
        p.no_rkm_medis,
        p.nm_pasien,
        d.nama AS nama_dokter,
        r.jenis_pembiayaan,
        pr.nama_perusahaan,
        r.total_harga,
        CASE 
            WHEN r.tagihan_perusahaan_id IS NOT NULL OR r.tagihan_mandiri_id IS NOT NULL 
            THEN 'Lunas' 
            ELSE 'Belum Lunas' 
        END AS status_pembayaran,
        pk.nama_paket,
        r.tindakan_ids
    FROM registrasi_mcu r
    LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN dokter d ON r.dokter_nik = d.nik
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    LEFT JOIN paket pk ON r.paket_id = pk.id
    ORDER BY r.created_at DESC
    LIMIT 50
";

$result = $koneksi->query($query);

// Cek jika query gagal
if (!$result) {
    die("<div class='alert alert-danger'>Error dalam mengambil data registrasi: " . $koneksi->error . "</div>");
}
?>

<div class="table-responsive">
    <table class="table table-bordered table-hover" id="tabelRegistrasi">
        <thead class="thead-dark">
            <tr>
                <th>#</th>
                <th>Tanggal Registrasi</th>
                <th>No RM</th>
                <th>Nama Pasien</th>
                <th>Dokter</th>
                <th>Pembiayaan</th>
                <th>Perusahaan</th>
                <th>Paket/Tindakan</th>
                <th>Total</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php
            if ($result->num_rows > 0) {
                $no = 1;
                while ($row = $result->fetch_assoc()):
                    // Format tanggal (gunakan created_at sebagai fallback jika tanggal kosong)
                    $tgl_registrasi = !empty($row['tgl_registrasi']) 
                        ? date('d/m/Y', strtotime($row['tgl_registrasi']))
                        : date('d/m/Y H:i', strtotime($row['created_at']));
                    
                    // Format total harga
                    $total_harga = 'Rp ' . number_format($row['total_harga'], 0, ',', '.');
                    
                    // Tampilkan paket atau tindakan
                    $detail_layanan = '';
                    if (!empty($row['nama_paket'])) {
                        $detail_layanan = '<span class="badge badge-info">Paket: ' . htmlspecialchars($row['nama_paket']) . '</span>';
                    } elseif (!empty($row['tindakan_ids'])) {
                        $tindakan_ids = explode(',', $row['tindakan_ids']);
                        $tindakan_names = [];
                        
                        if (!empty($tindakan_ids)) {
                            // Gunakan prepared statement untuk query tindakan
                            $placeholders = implode(',', array_fill(0, count($tindakan_ids), '?'));
                            $query_tindakan = "SELECT nama_tindakan FROM tindakan WHERE id IN ($placeholders)";
                            $stmt = $koneksi->prepare($query_tindakan);
                            
                            // Bind parameter
                            $types = str_repeat('i', count($tindakan_ids));
                            $stmt->bind_param($types, ...$tindakan_ids);
                            $stmt->execute();
                            $result_tindakan = $stmt->get_result();
                            
                            while ($tindakan = $result_tindakan->fetch_assoc()) {
                                $tindakan_names[] = htmlspecialchars($tindakan['nama_tindakan']);
                            }
                            
                            $stmt->close();
                            
                            $detail_layanan = '<span class="badge badge-primary">Tindakan: ' . implode(', ', $tindakan_names) . '</span>';
                        }
                    }
                    
                    // Status pembayaran
                    $status_badge = $row['status_pembayaran'] === 'Lunas' 
                        ? '<span class="badge badge-success">Lunas</span>'
                        : '<span class="badge badge-warning">Belum Lunas</span>';
                ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><?= $tgl_registrasi ?></td>
                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                    <td><?= htmlspecialchars($row['nama_dokter']) ?></td>
                    <td><?= htmlspecialchars($row['jenis_pembiayaan']) ?></td>
                    <td><?= !empty($row['nama_perusahaan']) ? htmlspecialchars($row['nama_perusahaan']) : '-' ?></td>
                    <td><?= $detail_layanan ?></td>
                    <td><?= $total_harga ?></td>
                    <td><?= $status_badge ?></td>
                </tr>
                <?php endwhile;
            } else {
                echo '<tr><td colspan="10" class="text-center">Tidak ada data registrasi ditemukan</td></tr>';
            }
            ?>
        </tbody>
    </table>
</div>

<?php if ($result->num_rows > 0): ?>
<script>
$(document).ready(function() {
    // Inisialisasi DataTable
    $('#tabelRegistrasi').DataTable({
        "order": [[1, "desc"]],
        "language": {
            "lengthMenu": "Tampilkan _MENU_ data per halaman",
            "zeroRecords": "Tidak ada data yang ditemukan",
            "info": "Menampilkan halaman _PAGE_ dari _PAGES_",
            "infoEmpty": "Tidak ada data tersedia",
            "infoFiltered": "(disaring dari _MAX_ total data)",
            "search": "Cari:",
            "paginate": {
                "first": "Pertama",
                "last": "Terakhir",
                "next": "Selanjutnya",
                "previous": "Sebelumnya"
            }
        }
    });
});
</script>
<?php endif; ?>
