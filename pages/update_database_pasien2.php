<?php
// ===================================================================
// KODE FINAL SINKRONISASI DATA PASIEN DARI SIK KE MCU
// ===================================================================
// Fitur:
// - Memproses semua data dengan paging (LIMIT/OFFSET)
// - Memperbarui data yang ada (ON DUPLICATE KEY UPDATE)
// - Membersihkan dan memvalidasi NIK (tepat 16 digit angka)
// - Aman untuk kolom bermasalah (mengabaikan perusahaan_pasien)
// - Memberikan nilai default untuk kolom wajib
// - Respons JSON yang jelas dan logging yang detail
// ===================================================================

// Konfigurasi Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 0); // Jangan tampilkan error di browser di production
ini_set('log_errors', 1);
ini_set('error_log', __DIR__.'/sync_errors.log'); // Log error ke file
ini_set('max_execution_time', 0); // Tidak ada batas waktu eksekusi
ini_set('memory_limit', '1024M'); // Tingkatkan limit memori

// Set Header JSON
header('Content-Type: application/json');
session_start();

/**
 * Fungsi untuk mengirim respons JSON dan menghentikan eksekusi
 */
function json_response($success, $message, $data = []) {
    http_response_code($success ? 200 : 500);
    $response = array_merge(['success' => $success, 'message' => $message], $data);
    echo json_encode($response);
    exit;
}

// Validasi session admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    json_response(false, 'Akses ditolak: Hanya admin yang diizinkan');
}

// Konfigurasi Koneksi Database
 $config = [
    'mcu' => ['host' => 'localhost', 'user' => 'resepsionis', 'pass' => 'adminbmmc', 'name' => 'mcubmmc'],
    'sik' => ['host' => 'localhost', 'user' => 'resepsionis', 'pass' => 'adminbmmc', 'name' => 'sik_migas']
];

/**
 * Fungsi untuk membuat koneksi database
 */
function get_db_connection($config) {
    $conn = new mysqli($config['host'], $config['user'], $config['pass'], $config['name']);
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
    return $conn;
}

// Proses Utama
try {
    error_log("=== Sinkronisasi Dimulai: " . date('Y-m-d H:i:s') . " ===");
    
    $mcu_db = get_db_connection($config['mcu']);
    $sik_db = get_db_connection($config['sik']);

    // Konfigurasi Batch
    $batch_size = 500;
    $offset = 0;
    $total_processed = 0;
    $batch_count = 0;

    do {
        // Query utama untuk sinkronisasi data
        $query = "
        INSERT INTO mcubmmc.pasien (
            no_rkm_medis, nm_pasien, no_ktp, jk, tmp_lahir, tgl_lahir, nm_ibu, alamat,
            kelurahanpj, kecamatanpj, kabupatenpj, gol_darah, pekerjaan, stts_nikah, agama,
            no_tlp, umur, pnd, email, nip, tgl_daftar,
            keluarga, namakeluarga, kd_pj, no_peserta, kd_kel, kd_kec, kd_kab,
            pekerjaanpj, alamatpj, suku_bangsa, bahasa_pasien, cacat_fisik, kd_prop, propinsipj
        )
        SELECT
            p.no_rkm_medis, p.nm_pasien,
            -- Validasi dan pembersihan NIK
            CASE
                WHEN p.no_ktp REGEXP '^[0-9]{16}$' THEN p.no_ktp
                WHEN LENGTH(REPLACE(REPLACE(REPLACE(p.no_ktp, '-', ''), ' ', ''), '.', '')) = 16 THEN REPLACE(REPLACE(REPLACE(p.no_ktp, '-', ''), ' ', ''), '.', '')
                ELSE '0000000000000000'
            END AS cleaned_nik,
            p.jk, p.tmp_lahir, p.tgl_lahir, p.nm_ibu, p.alamat,
            p.kelurahanpj, p.kecamatanpj, p.kabupatenpj, p.gol_darah, p.pekerjaan, p.stts_nikah, p.agama,
            p.no_tlp, p.umur, p.pnd,
            IFNULL(p.email, '-'),
            IFNULL(p.nip, '-'),
            p.tgl_daftar,
            -- Nilai default untuk kolom yang tidak ada di SIK atau wajib diisi
            'DIRI SENDIRI', '-', 'BPJ', NULL, 0, 0, 0, '-', '-', 0, 0, 0, 0, '-'
        FROM sik_migas.pasien p
        LIMIT ? OFFSET ?
        ";

        // Logika untuk memperbarui data jika sudah ada
        $query .= "
        ON DUPLICATE KEY UPDATE
            nm_pasien = VALUES(nm_pasien),
            no_ktp = VALUES(no_ktp),
            jk = VALUES(jk),
            tmp_lahir = VALUES(tmp_lahir),
            tgl_lahir = VALUES(tgl_lahir),
            nm_ibu = VALUES(nm_ibu),
            alamat = VALUES(alamat),
            kelurahanpj = VALUES(kelurahanpj),
            kecamatanpj = VALUES(kecamatanpj),
            kabupatenpj = VALUES(kabupatenpj),
            gol_darah = VALUES(gol_darah),
            pekerjaan = VALUES(pekerjaan),
            stts_nikah = VALUES(stts_nikah),
            agama = VALUES(agama),
            no_tlp = VALUES(no_tlp),
            umur = VALUES(umur),
            pnd = VALUES(pnd),
            email = VALUES(email),
            nip = VALUES(nip),
            tgl_daftar = VALUES(tgl_daftar)
        ";

        $stmt = $mcu_db->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare statement gagal: " . $mcu_db->error);
        }

        $stmt->bind_param("ii", $batch_size, $offset);
        $stmt->execute();

        if ($stmt->errno) {
            error_log("Eksekusi batch gagal pada batch " . ($batch_count + 1) . ": " . $stmt->error);
            throw new Exception("Eksekusi batch gagal: " . $stmt->error);
        }

        $affected_rows = $stmt->affected_rows;
        $total_processed += $affected_rows;
        $batch_count++;
        $offset += $batch_size;

        $stmt->close();

        // Beri jeda singkat setiap 5 batch untuk meringankan server
        if ($batch_count % 5 == 0) {
            sleep(1);
        }

    } while ($affected_rows > 0);

    $mcu_db->close();
    $sik_db->close();
    error_log("=== Sinkronisasi Selesai: " . date('Y-m-d H:i:s') . " ===");

    // Kirim respons sukses
    json_response(true, "Sinkronisasi data pasien dari SIK ke MCU berhasil.", [
        'total_processed' => $total_processed,
        'batches_processed' => $batch_count
    ]);

} catch (Exception $e) {
    // Tangkap error dan log
    error_log("FATAL SYNC ERROR: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
    json_response(false, "Terjadi kesalahan fatal saat sinkronisasi: " . $e->getMessage());
}
?>
