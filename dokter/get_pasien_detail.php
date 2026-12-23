<?php
// File: get_pasien_detail.php
include '../conf/koneksi.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $norm = isset($_POST['norm']) ? $koneksi->real_escape_string($_POST['norm']) : '';
    
    if ($id > 0 && !empty($norm)) {
        // Get patient registration data
        $query = "SELECT r.*, p.nm_pasien, p.no_ktp, p.no_tlp, p.jk, p.perusahaan_pasien, p.foto_pasien, p.alamat,
                 p.kelurahanpj, p.kecamatanpj, p.kabupatenpj, p.gol_darah, p.pekerjaan, p.stts_nikah, p.agama,
                 p.pnd, p.email, p.nip, p.tgl_lahir, p.tmp_lahir, p.umur, p.nm_ibu, p.keluarga, p.namakeluarga,
                 p.no_peserta, pr.nama_perusahaan, d.nama AS nm_dokter, pk.nama_paket, pk.harga AS harga_paket
                 FROM registrasi_mcu r
                 LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                 LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                 LEFT JOIN dokter d ON r.dokter_nik = d.nik
                 LEFT JOIN paket pk ON r.paket_id = pk.id
                 WHERE r.id = $id AND r.no_rkm_medis = '$norm'";
        
        $result = $koneksi->query($query);
        
        if ($result && $result->num_rows > 0) {
            $data = $result->fetch_assoc();
            
            echo json_encode([
                'status' => 'success',
                'data' => $data
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Data pasien tidak ditemukan'
            ]);
        }
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Parameter tidak valid'
        ]);
    }
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Metode request tidak valid'
    ]);
}
?>
