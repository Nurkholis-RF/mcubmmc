<?php
include '../conf/koneksi.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode request tidak valid.']);
    exit;
}

 $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? null;
 $no_rkm_medis = $_POST['no_rkm_medis'] ?? null;
 $tanggal_periksa = $_POST['tanggal_periksa'] ?? null;
 $catatan = $_POST['catatan'] ?? null;
 $hasil_data = $_POST['hasil'] ?? [];

if (empty($registrasi_mcu_id) || empty($no_rkm_medis) || empty($tanggal_periksa)) {
    echo json_encode(['status' => 'error', 'message' => 'Data wajib tidak lengkap.']);
    exit;
}

try {
    $koneksi->begin_transaction();

    // Cek apakah ini update atau input baru
    $is_edit = isset($_POST['hasil_lab_id']);
    $hasil_lab_id = $_POST['hasil_lab_id'] ?? null;

    if ($is_edit) {
        // Mode Update
        $sql_update = "UPDATE hasil_laboratorium SET tanggal_periksa = ?, catatan = ? WHERE id = ?";
        $stmt_update = $koneksi->prepare($sql_update);
        $stmt_update->bind_param("ssi", $tanggal_periksa, $catatan, $hasil_lab_id);
        $stmt_update->execute();
        
        // Hapus detail lama
        $sql_delete_detail = "DELETE hd FROM hasil_laboratorium_detail hd 
                              JOIN hasil_laboratorium_jenis hj ON hd.hasil_jenis_id = hj.id 
                              WHERE hj.hasil_id = ?";
        $stmt_delete_detail = $koneksi->prepare($sql_delete_detail);
        $stmt_delete_detail->bind_param("i", $hasil_lab_id);
        $stmt_delete_detail->execute();
        
        $lab_id = $hasil_lab_id;

    } else {
        // Mode Input Baru
        $sql_insert = "INSERT INTO hasil_laboratorium (registrasi_mcu_id, no_rekam_medis, tanggal_periksa, catatan) VALUES (?, ?, ?, ?)";
        $stmt_insert = $koneksi->prepare($sql_insert);
        $stmt_insert->bind_param("isss", $registrasi_mcu_id, $no_rkm_medis, $tanggal_periksa, $catatan);
        $stmt_insert->execute();
        $lab_id = $koneksi->insert_id;
    }

    // Insert detail baru
    $sql_insert_jenis = "INSERT INTO hasil_laboratorium_jenis (hasil_id, jenis_pemeriksaan) VALUES (?, 'Laboratorium')";
    $stmt_insert_jenis = $koneksi->prepare($sql_insert_jenis);
    $stmt_insert_jenis->bind_param("i", $lab_id);
    $stmt_insert_jenis->execute();
    $jenis_id = $koneksi->insert_id;

    $sql_insert_detail = "INSERT INTO hasil_laboratorium_detail (hasil_jenis_id, parameter, nilai, nilai_rujukan, satuan) VALUES (?, ?, ?, ?, ?)";
    $stmt_insert_detail = $koneksi->prepare($sql_insert_detail);

    // Ambil template untuk mendapatkan nilai rujukan dan satuan
    $template_query = $koneksi->query("SELECT parameter, nilai_rujukan, satuan FROM template_laboratorium ORDER BY no_urut");
    $templates = $template_query->fetch_all(MYSQLI_ASSOC);

    foreach ($hasil_data as $index => $nilai) {
        if (isset($templates[$index])) {
            $template = $templates[$index];
            $stmt_insert_detail->bind_param("issss", $jenis_id, $template['parameter'], $nilai, $template['nilai_rujukan'], $template['satuan']);
            $stmt_insert_detail->execute();
        }
    }

    $koneksi->commit();
    echo json_encode(['status' => 'success', 'message' => 'Data laboratorium berhasil disimpan!']);

} catch (Exception $e) {
    $koneksi->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data: ' . $e->getMessage()]);
}
