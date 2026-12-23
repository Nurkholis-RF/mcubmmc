<?php
require_once '../conf/koneksi.php';

/**
 * Mengecek status pemeriksaan di tabel masing-masing.
 * @param mysqli $koneksi Koneksi database
 * @param int $registrasi_id ID registrasi MCU
 * @param string $kategori Kategori pemeriksaan (contoh: 'Pemeriksaan Fisik')
 * @return bool True jika sudah ada data, false jika belum
 */
function cekStatusPemeriksaan($koneksi, $registrasi_id, $kategori) {
    // **PENTING: Sesuaikan mapping kategori ke nama tabel hasil di sini**
    $tabel_hasil = '';
    switch (strtolower($kategori)) {
        case 'pemeriksaan fisik': $tabel_hasil = 'pemeriksaan_fisik'; break;
        case 'laboratorium':      $tabel_hasil = 'hasil_laboratorium'; break;
        case 'radiologi':         $tabel_hasil = 'hasil_radiologi'; break;
        case 'ekg':               $tabel_hasil = 'hasil_ekg'; break;
        case 'audiometri':        $tabel_hasil = 'hasil_audiometri'; break;
        case 'treadmill':         $tabel_hasil = 'hasil_treadmill'; break;
        case 'spirometri':        $tabel_hasil = 'hasil_spirometri'; break;
        case 'napfa test':        $tabel_hasil = 'hasil_napfa'; break;
    }

    if (empty($tabel_hasil)) {
        return false; // Tidak ada tabel yang cocok
    }

    // Asumsi semua tabel hasil memiliki kolom 'reg_mcu_id'
    $sql = "SELECT id FROM $tabel_hasil WHERE reg_mcu_id = ? LIMIT 1";
    $stmt = $koneksi->prepare($sql);
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0;
}

header('Content-Type: text/html; charset=utf-8');

if (isset($_GET['registrasi_id']) && is_numeric($_GET['registrasi_id'])) {
    $registrasi_id = $_GET['registrasi_id'];

    // 1. Ambil data registrasi
    $sql_reg = "SELECT paket_id, tindakan_ids FROM registrasi_mcu WHERE id = ?";
    $stmt_reg = $koneksi->prepare($sql_reg);
    $stmt_reg->bind_param("i", $registrasi_id);
    $stmt_reg->execute();
    $result_reg = $stmt_reg->get_result();
    $registrasi = $result_reg->fetch_assoc();

    if (!$registrasi) {
        echo '<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle"></i> Data registrasi tidak ditemukan.</div>';
        exit;
    }

    // 2. Tentukan tindakan_ids
    $tindakan_ids = [];
    if ($registrasi['paket_id']) {
        $sql_paket = "SELECT tindakan_id FROM paket_detail WHERE paket_id = ?";
        $stmt_paket = $koneksi->prepare($sql_paket);
        $stmt_paket->bind_param("i", $registrasi['paket_id']);
        $stmt_paket->execute();
        $result_paket = $stmt_paket->get_result();
        while ($row = $result_paket->fetch_assoc()) {
            $tindakan_ids[] = $row['tindakan_id'];
        }
    } else {
        if (!empty($registrasi['tindakan_ids'])) {
            $tindakan_ids = explode(',', $registrasi['tindakan_ids']);
        }
    }

    if (empty($tindakan_ids)) {
        echo '<div class="alert alert-info m-3"><i class="fas fa-info-circle"></i> Tidak ada pemeriksaan yang dipesan untuk pasien ini.</div>';
        exit;
    }

    // 3. Ambil detail tindakan
    $placeholders = implode(',', array_fill(0, count($tindakan_ids), '?'));
    $types = str_repeat('i', count($tindakan_ids));
    
    $sql_tindakan = "SELECT id, nama_tindakan, kategori FROM tindakan WHERE id IN ($placeholders) ORDER BY kategori";
    $stmt_tindakan = $koneksi->prepare($sql_tindakan);
    $stmt_tindakan->bind_param($types, ...$tindakan_ids);
    $stmt_tindakan->execute();
    $result_tindakan = $stmt_tindakan->get_result();
    
    // 4. Tampilkan hasil dengan desain yang menarik
    echo '<div class="list-group-flush">';
    while ($tindakan = $result_tindakan->fetch_assoc()) {
        $status_sudah = cekStatusPemeriksaan($koneksi, $registrasi_id, $tindakan['kategori']);
        
        // Tentukan kelas, ikon, dan teks berdasarkan status
        $list_item_class = $status_sudah ? 'list-group-item-success' : 'list-group-item-warning';
        $icon = $status_sudah ? 'fas fa-check-circle' : 'fas fa-clock';
        $status_text = $status_sudah ? 'Sudah Diinput' : 'Menunggu Input';
        $btn_class = $status_sudah ? 'btn-success' : 'btn-outline-primary';
        $btn_text = $status_sudah ? 'Lihat Hasil' : 'Input Hasil';
        
        // Tentukan link untuk aksi
        $detail_link = '#';
        $kategori_lower = strtolower($tindakan['kategori']);
        if (strpos($kategori_lower, 'fisik') !== false) $detail_link = 'get_soap.php?registrasi_id=' . $registrasi_id;
        elseif (strpos($kategori_lower, 'laborat') !== false) $detail_link = 'get_laboratorium.php?registrasi_id=' . $registrasi_id;
        // ... tambahkan else if untuk lainnya ...

        echo '<div class="list-group-item ' . $list_item_class . ' d-flex justify-content-between align-items-center">';
        echo '<div>';
        echo '<h6 class="mb-1">' . htmlspecialchars($tindakan['nama_tindakan']) . '</h6>';
        echo '<small><i class="' . $icon . ' mr-1"></i>' . $status_text . '</small>';
        echo '</div>';
        echo '<a href="' . $detail_link . '" class="btn btn-sm ' . $btn_class . ' view-detail-btn" data-toggle="modal" data-target="#detailModal" data-href="' . $detail_link . '" data-title="' . htmlspecialchars($tindakan['nama_tindakan']) . '">' . $btn_text . '</a>';
        echo '</div>';
    }
    echo '</div>';

} else {
    echo '<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle"></i> Parameter tidak valid.</div>';
}
?>
