<?php
// Mengatur header untuk response JSON
header('Content-Type: application/json');
require_once '../conf/koneksi.php';

// Fungsi untuk mengecek status di satu tabel dengan aman
function cekStatusDiTabel($koneksi, $registrasi_id, $nama_tabel) {
    $sql = "SELECT id FROM $nama_tabel WHERE registrasi_mcu_id = ? LIMIT 1";
    $stmt = $koneksi->prepare($sql);
    if ($stmt === false) {
        error_log("Prepare failed for table $nama_tabel: " . $koneksi->error);
        return false;
    }
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0;
}

// Ambil registrasi_id dari request
 $registrasi_id = $_GET['registrasi_id'] ?? null;

if (!$registrasi_id || !is_numeric($registrasi_id)) {
    echo json_encode(['error' => 'Parameter registrasi_id tidak valid.']);
    exit;
}

// 1. Ambil data registrasi
 $sql_reg = "SELECT paket_id, tindakan_ids FROM registrasi_mcu WHERE id = ?";
 $stmt_reg = $koneksi->prepare($sql_reg);
 $stmt_reg->bind_param("i", $registrasi_id);
 $stmt_reg->execute();
 $result_reg = $stmt_reg->get_result();
 $registrasi = $result_reg->fetch_assoc();

if (!$registrasi) {
    echo json_encode(['error' => 'Data registrasi tidak ditemukan.']);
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
    echo json_encode(['message' => 'Tidak ada pemeriksaan yang dipesan.']);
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

// **LOGIKA GROUPING BARU**
 $grouped_pemeriksaan = [];
while ($tindakan = $result_tindakan->fetch_assoc()) {
    // Normalisasi nama kategori agar konsisten
    $kategori_normal = strtolower(trim($tindakan['kategori']));
    $kategori_akhir = '';

    // **MAPPING KATEGORI DARI TABEL TINDAKAN KE 7 KATEGORI UTAMA**
    if (strpos($kategori_normal, 'fisik') !== false || strpos($kategori_normal, 'gigi') !== false) {
        $kategori_akhir = 'Pemeriksaan Fisik';
    } elseif (strpos($kategori_normal, 'laborat') !== false) {
        $kategori_akhir = 'Laboratorium';
    } elseif (strpos($kategori_normal, 'radiologi') !== false || strpos($kategori_normal, 'usg') !== false) {
        $kategori_akhir = 'Radiologi';
    } elseif (strpos($kategori_normal, 'ekg') !== false) {
        $kategori_akhir = 'EKG';
    } elseif (strpos($kategori_normal, 'spirometri') !== false) {
        $kategori_akhir = 'Spirometri';
    } elseif (strpos($kategori_normal, 'treadmil') !== false) {
        $kategori_akhir = 'Treadmill'; // Sesuaikan ke 'Treadmill'
    } elseif (strpos($kategori_normal, 'audiometri') !== false) {
        $kategori_akhir = 'Audiometri';
    } elseif (strpos($kategori_normal, 'napfa') !== false) {
        $kategori_akhir = 'Napfa Test'; // Sesuaikan ke 'Napfa Test'
    }
    
    // Jika kategori cocok dengan salah satu dari 7 utama, tambahkan ke array
    if ($kategori_akhir) {
        // Hindari duplikasi kategori
        if (!isset($grouped_pemeriksaan[$kategori_akhir])) {
            $grouped_pemeriksaan[$kategori_akhir] = [
                'nama' => $kategori_akhir,
                'kategori' => $kategori_akhir,
                'is_done' => false // Default belum selesai
            ];
        }
    }
}

// 4. Cek status untuk setiap kategori yang sudah dikelompokkan
foreach ($grouped_pemeriksaan as $kategori => &$item) {
    $kategori_lower = strtolower(str_replace(' ', '_', $kategori));
    $nama_tabel_hasil = '';

    // **MAPPING KATEGORI KE TABEL HASIL**
    if ($kategori_lower === 'pemeriksaan_fisik') $nama_tabel_hasil = 'soap';
    elseif ($kategori_lower === 'laboratorium') $nama_tabel_hasil = 'hasil_laboratorium';
    elseif ($kategori_lower === 'radiologi') $nama_tabel_hasil = 'radiologi';
    elseif ($kategori_lower === 'ekg') $nama_tabel_hasil = 'ekg';
    elseif ($kategori_lower === 'spirometri') $nama_tabel_hasil = 'spirometri';
    elseif ($kategori_lower === 'treadmill') $nama_tabel_hasil = 'treadmill';
    elseif ($kategori_lower === 'audiometri') $nama_tabel_hasil = 'audiometri';
    elseif ($kategori_lower === 'napfa_test') $nama_tabel_hasil = 'napfa_results';

    if (!empty($nama_tabel_hasil)) {
        $item['is_done'] = cekStatusDiTabel($koneksi, $registrasi_id, $nama_tabel_hasil);
    }
    
    // Tambahkan teks status
    $item['status'] = $item['is_done'] ? 'Sudah Diinput' : 'Menunggu Input';
}

// 5. Kembalikan data yang sudah dikelompokkan (hanya nilai-nilainya)
echo json_encode(array_values($grouped_pemeriksaan));

?>
