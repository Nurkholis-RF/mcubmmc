<?php
header('Content-Type: application/json');

// Koneksi ke database sik_migas
$koneksi_sik_migas = new mysqli('localhost', 'resepsionis', 'adminbmmc', 'sik_migas');

if ($koneksi_sik_migas->connect_error) {
    die(json_encode(['status' => 'error', 'message' => 'Koneksi ke SIK Migas gagal']));
}

$nik = $koneksi_sik_migas->real_escape_string($_POST['nik']);

// Query data pasien dari sik_migas
$query = "SELECT * FROM pasien WHERE no_ktp = '$nik' LIMIT 1";
$result = $koneksi_sik_migas->query($query);

if ($result->num_rows > 0) {
    $data = $result->fetch_assoc();
    
    // Format data sesuai kebutuhan
    $response = [
        'status' => 'success',
        'data' => [
            'nm_pasien' => $data['nm_pasien'] ?? '',
            'jk' => $data['jk'] ?? 'L',
            'tmp_lahir' => $data['tmp_lahir'] ?? '',
            'tgl_lahir' => $data['tgl_lahir'] ?? '',
            'nm_ibu' => $data['nm_ibu'] ?? '-',
            'alamat' => $data['alamat'] ?? '',
            'kelurahan' => $data['kelurahanpj'] ?? '',
            'kecamatan' => $data['kecamatanpj'] ?? '',
            'kabupaten' => $data['kabupatenpj'] ?? '',
            'gol_darah' => $data['gol_darah'] ?? '-',
            'pekerjaan' => $data['pekerjaan'] ?? '',
            'stts_nikah' => $data['stts_nikah'] ?? 'BELUM MENIKAH',
            'agama' => $data['agama'] ?? '',
            'no_tlp' => $data['no_tlp'] ?? '',
            'pnd' => $data['pnd'] ?? '-',
            'email' => $data['email'] ?? '',
            'nip' => $data['nip'] ?? ''
        ]
    ];
} else {
    $response = ['status' => 'error', 'message' => 'Data pasien tidak ditemukan di SIK Migas'];
}

echo json_encode($response);
$koneksi_sik_migas->close();
?>
