<?php
// Aktifkan semua error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__.'/sync_errors.log');
ini_set('max_execution_time', 0);
ini_set('memory_limit', '1024M');

header('Content-Type: application/json');
session_start();

function json_response($success, $message, $data = []) {
    $response = array_merge(['success' => $success, 'message' => $message], $data);
    echo json_encode($response);
    exit;
}

// Validasi session admin (opsional: bisa di-nonaktifkan untuk cron job)
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    json_response(false, 'Akses ditolak: Hanya admin yang diizinkan');
}

// Konfigurasi database
$config = [
    'mcu' => [
        'host' => 'localhost',
        'user' => 'resepsionis',
        'pass' => 'adminbmmc',
        'name' => 'mcubmmc',
        'port' => 3306,
        'socket' => null
    ],
    'sik' => [
        'host' => 'localhost',
        'user' => 'resepsionis',
        'pass' => 'adminbmmc',
        'name' => 'sik_migas',
        'port' => 3306,
        'socket' => null
    ]
];

function get_db_connection($config) {
    $conn = new mysqli(
        $config['host'],
        $config['user'],
        $config['pass'],
        $config['name'],
        $config['port'],
        $config['socket']
    );
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
    return $conn;
}

try {
    $mcu_db = get_db_connection($config['mcu']);
    $sik_db = get_db_connection($config['sik']);

    // Pastikan tabel perusahaan dan pasien tersedia
    $check = $mcu_db->query("SELECT 1 FROM perusahaan LIMIT 1");
    if ($check === false) throw new Exception("Tabel perusahaan tidak ditemukan di mcubmmc");

    $check = $sik_db->query("SELECT 1 FROM pasien LIMIT 1");
    if ($check === false) throw new Exception("Tabel pasien tidak ditemukan di sik_migas");

    // Tambahkan perusahaan default jika belum ada
    $query = "INSERT IGNORE INTO perusahaan (kode_perusahaan, nama_perusahaan) VALUES ('-', 'Tidak Diketahui')";
    if (!$mcu_db->query($query)) throw new Exception("Gagal menambahkan perusahaan default: " . $mcu_db->error);

    // Sinkronisasi batch
    $batch_size = 500;
    $total_affected = 0;
    $batch_count = 0;

    do {
        $query = "
        INSERT IGNORE INTO pasien (
            no_rkm_medis, nm_pasien, no_ktp, jk, tmp_lahir, tgl_lahir, nm_ibu, alamat,
            kelurahanpj, kecamatanpj, kabupatenpj, gol_darah, pekerjaan, stts_nikah, agama,
            no_tlp, umur, pnd, email, nip, tgl_daftar, perusahaan_pasien, keluarga, namakeluarga,
            kd_pj, no_peserta, kd_kel, kd_kec, kd_kab, pekerjaanpj, alamatpj,
            suku_bangsa, bahasa_pasien, cacat_fisik, kd_prop, propinsipj
        )
        SELECT
            p.no_rkm_medis, p.nm_pasien, p.no_ktp, p.jk, p.tmp_lahir, p.tgl_lahir, p.nm_ibu, p.alamat,
            p.kelurahanpj, p.kecamatanpj, p.kabupatenpj, p.gol_darah, p.pekerjaan, p.stts_nikah, p.agama,
            p.no_tlp, p.umur, p.pnd,
            IFNULL(p.email, '-'),
            IFNULL(p.nip, '-'),
            p.tgl_daftar,
            IFNULL((SELECT kode_perusahaan FROM perusahaan WHERE kode_perusahaan = p.perusahaan_pasien LIMIT 1), '-'),
            p.keluarga, p.namakeluarga, p.kd_pj, p.no_peserta,
            p.kd_kel, p.kd_kec, p.kd_kab, p.pekerjaanpj, p.alamatpj,
            p.suku_bangsa, p.bahasa_pasien, p.cacat_fisik, p.kd_prop, p.propinsipj
        FROM sik_migas.pasien p
        WHERE NOT EXISTS (
            SELECT 1 FROM mcubmmc.pasien pm WHERE pm.no_rkm_medis = p.no_rkm_medis
        )
        LIMIT ?
        ";

        $stmt = $mcu_db->prepare($query);
        if (!$stmt) throw new Exception("Prepare statement gagal: " . $mcu_db->error);

        $stmt->bind_param("i", $batch_size);
        $stmt->execute();

        if ($stmt->errno) throw new Exception("Eksekusi batch gagal: " . $stmt->error);

        $affected = $stmt->affected_rows;
        $total_affected += $affected;
        $batch_count++;

        $stmt->close();

        if ($batch_count % 5 == 0) sleep(1); // jeda tiap 5 batch

    } while ($affected > 0);

    json_response(true, "Sinkronisasi berhasil", [
        'total_affected' => $total_affected,
        'batches' => $batch_count
    ]);

} catch (Exception $e) {
    http_response_code(500);
    error_log("SYNC ERROR: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
    json_response(false, "Internal Server Error: " . $e->getMessage());
}
?>




