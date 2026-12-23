<?php
// =============================================================================
// File: api_get_status_pemeriksaan.php
// Deskripsi: API untuk mengambil status berbagai pemeriksaan pasien MCU
// =============================================================================

header('Content-Type: application/json');
session_start();

// Validasi session - hanya untuk dokter
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    http_response_code(401); // Unauthorized
    echo json_encode(['error' => 'Akses tidak diizinkan']);
    exit;
}

// Include koneksi database
require_once '../conf/koneksi.php';

// Ambil parameter dari request GET
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// --- LANGKAH KRUSIAL: VALIDASI PARAMETER ---
// Pastikan kedua parameter terkirim
if (!$registrasi_mcu_id || !$no_rkm_medis) {
    http_response_code(400); // Bad Request
    echo json_encode([
        'error' => 'Parameter tidak lengkap. Diperlukan registrasi_mcu_id dan no_rkm_medis.'
    ]);
    exit;
}

// Pastikan parameter adalah angka untuk registrasi_mcu_id
if (!is_numeric($registrasi_mcu_id)) {
    http_response_code(400); // Bad Request
    echo json_encode([
        'error' => 'Parameter registrasi_mcu_id tidak valid. Harus berupa angka.'
    ]);
    exit;
}

// --- LANGKAH KRUSIAL: VERIFIKASI KEABSAHAN DATA DI DATABASE ---
// Validasi bahwa registrasi_mcu_id dan no_rkm_medis cocok di tabel registrasi_mcu
$stmt_check = $koneksi->prepare("SELECT id, no_rkm_medis, paket_id, tindakan_ids FROM registrasi_mcu WHERE id = ? AND no_rkm_medis = ? LIMIT 1");
if ($stmt_check === false) {
    http_response_code(500); // Internal Server Error
    echo json_encode(['error' => 'Kesalahan pada server: Gagal mempersiapkan query validasi.']);
    exit;
}

$stmt_check->bind_param("is", $registrasi_mcu_id, $no_rkm_medis);
$stmt_check->execute();
$result_check = $stmt_check->get_result();

if ($result_check->num_rows === 0) {
    // Jika tidak ada yang cocok, data tidak valid atau tidak ditemukan
    http_response_code(404); // Not Found
    echo json_encode([
        'error' => 'Data registrasi tidak ditemukan atau nomor RM tidak cocok dengan ID registrasi.'
    ]);
    $stmt_check->close();
    exit;
}

// Ambil data registrasi
$registrasi_data = $result_check->fetch_assoc();
$paket_id = $registrasi_data['paket_id'];
$tindakan_ids = $registrasi_data['tindakan_ids'];
$stmt_check->close();

// --- DETERMINASI TINDAKAN YANG DIPESAN ---
$tindakan_terpilih = [];

if ($paket_id) {
    // Pasien paket: ambil semua tindakan dari paket
    $sql_paket = "SELECT tindakan_id FROM paket_detail WHERE paket_id = ?";
    $stmt_paket = $koneksi->prepare($sql_paket);
    if ($stmt_paket) {
        $stmt_paket->bind_param("i", $paket_id);
        $stmt_paket->execute();
        $result_paket = $stmt_paket->get_result();
        while ($row = $result_paket->fetch_assoc()) {
            $tindakan_terpilih[] = $row['tindakan_id'];
        }
        $stmt_paket->close();
    }
} else {
    // Pasien non-paket: ambil dari field tindakan_ids (format CSV)
    if (!empty($tindakan_ids)) {
        $tindakan_terpilih = explode(',', $tindakan_ids);
    }
}

// Jika tidak ada tindakan yang dipesan
if (empty($tindakan_terpilih)) {
    echo json_encode(['message' => 'Tidak ada pemeriksaan yang dipesan']);
    $koneksi->close();
    exit;
}

// --- AMBIL DATA TINDAKAN ---
$placeholders = implode(',', array_fill(0, count($tindakan_terpilih), '?'));
$types = str_repeat('i', count($tindakan_terpilih));

$sql_tindakan = "SELECT id, nama_tindakan, kategori FROM tindakan 
                 WHERE id IN ($placeholders) AND status = 'Aktif'
                 ORDER BY kategori";

$stmt_tindakan = $koneksi->prepare($sql_tindakan);
if (!$stmt_tindakan) {
    echo json_encode(['error' => 'Error preparing query tindakan']);
    $koneksi->close();
    exit;
}

$stmt_tindakan->bind_param($types, ...$tindakan_terpilih);
$stmt_tindakan->execute();
$result_tindakan = $stmt_tindakan->get_result();

// --- KELOMPOKKAN BERDASARKAN KATEGORI ---
$grouped_pemeriksaan = [];

while ($tindakan = $result_tindakan->fetch_assoc()) {
    // Skip informed consent
    if (stripos($tindakan['kategori'], 'informed consent') !== false) {
        continue;
    }
    
    $kategori_normal = strtolower(trim($tindakan['kategori']));
    $kategori_akhir = '';
    
    // Mapping kategori
    if (strpos($kategori_normal, 'fisik') !== false) {
        $kategori_akhir = 'Pemeriksaan fisik';
    } elseif (strpos($kategori_normal, 'laborat') !== false) {
        $kategori_akhir = 'Laboratorium';
    } elseif (strpos($kategori_normal, 'radiologi') !== false || strpos($kategori_normal, 'usg') !== false) {
        $kategori_akhir = 'Radiologi';
    } elseif (strpos($kategori_normal, 'ekg') !== false) {
        $kategori_akhir = 'EKG';
    } elseif (strpos($kategori_normal, 'spirometri') !== false) {
        $kategori_akhir = 'Spirometri';
    } elseif (strpos($kategori_normal, 'treadmil') !== false) {
        $kategori_akhir = 'Treadmill';
    } elseif (strpos($kategori_normal, 'audiometri') !== false) {
        $kategori_akhir = 'Audiometri';
    } elseif (strpos($kategori_normal, 'napfa') !== false) {
        $kategori_akhir = 'Napfa';
    } elseif (strpos($kategori_normal, 'srq 20') !== false || strpos($kategori_normal, 'srq20') !== false) {
        $kategori_akhir = 'Screening SRQ 20';
    } elseif (strpos($kategori_normal, 'srq 29') !== false || strpos($kategori_normal, 'srq29') !== false) {
        $kategori_akhir = 'Screening SRQ 29';
    } elseif (strpos($kategori_normal, 'kardiovaskular') !== false) {
        $kategori_akhir = 'Kardiovaskular';
    } elseif (strpos($kategori_normal, 'stress kerja') !== false || strpos($kategori_normal, 'screening stress') !== false) {
        $kategori_akhir = 'Screening Stress Kerja';
    } elseif (strpos($kategori_normal, 'gigi') !== false) {
        $kategori_akhir = 'Pemeriksaan gigi';
    }
    
    if ($kategori_akhir) {
        if (!isset($grouped_pemeriksaan[$kategori_akhir])) {
            $grouped_pemeriksaan[$kategori_akhir] = [
                'nama' => $kategori_akhir,
                'kategori' => $kategori_akhir,
                'is_done' => false
            ];
        }
    }
}

$stmt_tindakan->close();

// --- CEK STATUS UNTUK SETIAP KATEGORI ---
foreach ($grouped_pemeriksaan as $kategori => &$item) {
    $is_done = false;
    
    switch ($item['kategori']) {
        case 'Pemeriksaan fisik':
            $sql = "SELECT id FROM soap WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Laboratorium':
            $sql = "SELECT id FROM hasil_laboratorium WHERE no_rekam_medis = ?";
            $param = $no_rkm_medis;
            break;
        case 'Radiologi':
            $sql = "SELECT id FROM radiologi WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'EKG':
            $sql = "SELECT id FROM ekg WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Spirometri':
            $sql = "SELECT id FROM spirometri WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Audiometri':
            $sql = "SELECT id FROM audiometri WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Treadmill':
            $sql = "SELECT id FROM treadmill WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Napfa':
            $sql = "SELECT id FROM napfa_results WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Screening SRQ 20':
            $sql = "SELECT id FROM srq20 WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Screening SRQ 29':
            $sql = "SELECT id FROM srq29 WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Kardiovaskular':
            $sql = "SELECT id FROM kardiovaskular WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Screening Stress Kerja':
            $sql = "SELECT id FROM screening_stress WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        case 'Pemeriksaan gigi':
            $sql = "SELECT id FROM pemeriksaan_gigi WHERE registrasi_mcu_id = ?";
            $param = $registrasi_mcu_id;
            break;
        default:
            $sql = null;
            $param = null;
    }
    
    if ($sql && $param) {
        $stmt = $koneksi->prepare($sql);
        if ($stmt) {
            if ($item['kategori'] === 'Laboratorium') {
                $stmt->bind_param("s", $param);
            } else {
                $stmt->bind_param("i", $param);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $is_done = ($result->num_rows > 0);
            $item['is_done'] = $is_done;
            $item['status'] = $is_done ? 'Tersedia' : 'Belum Tersedia';
            $stmt->close();
        }
    }
}

// --- UBAH ARRAY ASSOCIATIVE MENJADI INDEXED ARRAY ---
$pemeriksaan_list = array_values($grouped_pemeriksaan);

// --- URUTKAN SESUAI URUTAN YANG DIINGINKAN ---
$desired_order = [
    'Pemeriksaan fisik',
    'Laboratorium',
    'Radiologi',
    'Spirometri',
    'EKG',
    'Audiometri',
    'Treadmill',
    'Napfa',
    'Screening SRQ 20',
    'Screening SRQ 29',
    'Kardiovaskular',
    'Screening Stress Kerja',
    'Pemeriksaan gigi'
];

usort($pemeriksaan_list, function($a, $b) use ($desired_order) {
    $aIndex = array_search($a['nama'], $desired_order);
    $bIndex = array_search($b['nama'], $desired_order);
    
    if ($aIndex === false && $bIndex === false) return 0;
    if ($aIndex === false) return 1;
    if ($bIndex === false) return -1;
    
    return $aIndex - $bIndex;
});

// Tutup koneksi database
$koneksi->close();

// Kembalikan hasil dalam format JSON
echo json_encode($pemeriksaan_list);
?>
