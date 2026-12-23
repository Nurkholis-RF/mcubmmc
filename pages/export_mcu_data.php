<?php
// =============================================================================
// EXPORT DATA MCU PASIEN KE EXCEL (.xlsx)
// =============================================================================

session_start();

// Cek login dan role admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// =============================================================================
// KONEKSI DATABASE
// =============================================================================
require_once '../conf/koneksi.php';
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

// =============================================================================
// GET PARAMETER
// =============================================================================
$no_rkm_medis = isset($_GET['no_rkm_medis']) ? $_GET['no_rkm_medis'] : '';

if (empty($no_rkm_medis)) {
    die("No RM tidak ditemukan");
}

// =============================================================================
// FUNGSI GET NAMA DOKTER
// =============================================================================

/**
 * Fungsi untuk mendapatkan nama dokter berdasarkan NIK
 */
function getNamaDokter($koneksi, $nik_dokter) {
    if (empty($nik_dokter)) {
        return '';
    }
    
    $query = "SELECT nama FROM dokter WHERE nik = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return $nik_dokter;
    }
    
    $stmt->bind_param("s", $nik_dokter);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['nama'] ?? $nik_dokter;
}

// =============================================================================
// FUNGSI GET DATA LABORATORIUM
// =============================================================================

/**
 * Fungsi untuk mendapatkan data laboratorium detail
 */
function getLaboratoriumDetail($koneksi, $registrasi_id) {
    $query = "
        SELECT 
            hj.jenis_pemeriksaan,
            hd.parameter,
            hd.nilai
        FROM hasil_laboratorium h
        JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
        JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
        WHERE h.registrasi_mcu_id = ?
    ";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return [];
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mapping data laboratorium
 */
function mapLaboratoriumValues($lab_details) {
    $values = [];
    foreach ($lab_details as $detail) {
        $key = strtolower(trim($detail['jenis_pemeriksaan'] . '_' . $detail['parameter']));
        $values[$key] = $detail['nilai'];
        $param_key = strtolower(trim($detail['parameter']));
        if (!isset($values[$param_key])) {
            $values[$param_key] = $detail['nilai'];
        }
    }
    return $values;
}

// =============================================================================
// GET DATA PASIEN
// =============================================================================

// Query data pasien dan registrasi
$query_pasien = "
    SELECT 
        p.*,
        r.id AS registrasi_id,
        r.tanggal AS mcu_date,
        r.kode_perusahaan,
        r.dokter_nik,
        pr.nama_perusahaan
    FROM pasien p
    JOIN registrasi_mcu r ON p.no_rkm_medis = r.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE p.no_rkm_medis = ?
    ORDER BY r.tanggal DESC
    LIMIT 1
";

$stmt = $koneksi->prepare($query_pasien);
$stmt->bind_param("s", $no_rkm_medis);
$stmt->execute();
$pasien = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pasien) {
    die("Data pasien tidak ditemukan");
}

$registrasi_id = $pasien['registrasi_id'];

// Ambil semua data terkait
function getData($koneksi, $table, $registrasi_id) {
    $query = "SELECT * FROM $table WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

function getDataMulti($koneksi, $table, $registrasi_id) {
    $query = "SELECT * FROM $table WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return [];
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();
    return $data;
}

$resume = getData($koneksi, 'resume_medis', $registrasi_id);
$soap = getData($koneksi, 'soap', $registrasi_id);
$ekg = getData($koneksi, 'ekg', $registrasi_id);
$treadmill = getData($koneksi, 'treadmill', $registrasi_id);
$napfa = getData($koneksi, 'napfa_results', $registrasi_id);
$spirometri = getData($koneksi, 'spirometri', $registrasi_id);
$audiometri = getData($koneksi, 'audiometri', $registrasi_id);
$mata = getData($koneksi, 'pemeriksaan_mata', $registrasi_id);
$cardiovascular = getData($koneksi, 'cardiovascular_scores', $registrasi_id);
$srq29 = getData($koneksi, 'srq29', $registrasi_id);
$sdsk = getData($koneksi, 'sdsk', $registrasi_id);
$radiologi = getDataMulti($koneksi, 'radiologi', $registrasi_id);

// Ambil data laboratorium
$lab_details = getLaboratoriumDetail($koneksi, $registrasi_id);
$lab = mapLaboratoriumValues($lab_details);

// =============================================================================
// GET NAMA DOKTER
// =============================================================================

// Dari resume_medis
$nik_dokter_resume = $resume['dokter_nik'] ?? '';
$nama_dokter_resume = getNamaDokter($koneksi, $nik_dokter_resume);

// Dari registrasi_mcu
$nik_dokter_registrasi = $pasien['dokter_nik'] ?? '';
$nama_dokter_registrasi = getNamaDokter($koneksi, $nik_dokter_registrasi);

// Prioritas: resume_medis > registrasi_mcu
$nama_dokter = !empty($nama_dokter_resume) ? $nama_dokter_resume : $nama_dokter_registrasi;

// =============================================================================
// CREATE EXCEL
// =============================================================================

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Data MCU');

// Style header
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => '4e73df']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'borders' => [
        'allBorders' => ['borderStyle' => Border::BORDER_THIN]
    ]
];

// Style data
$dataStyle = [
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'borders' => [
        'allBorders' => ['borderStyle' => Border::BORDER_THIN]
    ]
];

// =============================================================================
// HEADER EXCEL SESUAI URUTAN (187 KOLOM)
// =============================================================================

$headers = [
    'Employee Name',
    'Employee ID',
    'No RM',
    'Tempat Lahir',
    'Date Of Birth',
    'MCU Location Hospital Code',
    'Tahun MCU',
    'MCU Date',
    'Gender',
    'Marital Status',
    'Alamat',
    'Aktivitas Fisik',
    'Hazard/RisikoLingkunganKerja',
    'Keluhan Umum',
    'Kesadaran',
    'Status Mentalis',
    'Status Psikologis(SRQ29)',
    'Keluhan berhubungan dengan Pekerjaan',
    'Riwayat Penyakit Dahulu',
    'Riwayat Penyakit Keluarga',
    'Riwayat Kecelakaan',
    'Alergi Lain',
    'Riwayat Vaksinasi',
    'Kesimpulan Obsgin',
    'Riwayat Operasi',
    'Diet',
    'Konsumsi Buah dan Sayur',
    'Olahraga',
    'Merokok',
    'Kopi',
    'Alkohol',
    'Obat rutin',
    'Tekanan Darah Sistolik',
    'Tekanan Darah Diastolik',
    'Nadi',
    'Irama Nadi',
    'Napas',
    'Suhu',
    'Tinggi Badan',
    'Berat Badan',
    'Lingkar Pinggang',
    'Body Mass Index',
    'Status Gizi',
    'AVOD',
    'AVOS',
    'ADD',
    'Tekanan Bola Mata',
    'Funduscopy',
    'TES ISHIHARA',
    'Kepala',
    'Leher',
    'Mulut',
    'Tonsil',
    'Pharynx',
    'Jantung',
    'Paru Paru',
    'Abdomen',
    'Hepar',
    'Limpa',
    'Ginjal',
    'Extremitas',
    'Reflek Fisiologis',
    'Reflek Patologis',
    'Kulit',
    'Haemariod',
    'Tulang Belakang',
    'Lain-Lain',
    'Kesimpulan',
    'EKG',
    'PapSmear',
    'Treadmil Test',
    'Status Kebugaran',
    'Target Nadi Olahraga',
    'Rockport',
    'Napfa',
    'Spirometri',
    'Audiometri',
    'Mammografi',
    'USG Abdomen',
    'Biological Monitoring',
    'Toraks Foto',
    'Mata',
    'THT',
    'D',
    'M',
    'F',
    'Advice Gimul',
    'Hemaglobin',
    'Leukosit',
    'Eritrosit',
    'Hematokrit',
    'Trombosit',
    'LED',
    'Basofil',
    'Eosinofil',
    'Batang',
    'Segmen',
    'Limfosit',
    'Monosit',
    'Hapusan Darah',
    'Ku Warna Urin',
    'Berat Jenis Urin',
    'pH Urin',
    'Protein',
    'Nitrit Urin',
    'Reduksi N',
    'Reduksi PP',
    'Aseton Urin',
    'Bilirubin Urin',
    'Urobilinogen Urin',
    'Leukosit Esterase',
    'Sel Epithel',
    'Leukosit Urin',
    'Eritrosit Urin',
    'Silinder',
    'Bakteri',
    'Jamur',
    'Kristal',
    'KONSISTENSI',
    'WARNA TINJA',
    'LENDIR TINJA',
    'Darah Nanah',
    'Eritrosit Faeces',
    'Leukosit Faeces',
    'Amuba Protozoa',
    'Kista',
    'Sisa Pencernaan',
    'Telor Cacing',
    'Kultur Faeces',
    'Gula Darah Puasa',
    'Gula Darah 2 Jam PP',
    'HBA1C',
    'Kolesterol Total',
    'Trigliserida',
    'HDL',
    'LDL',
    'Rasio TC/HDL',
    'Ureum',
    'Kreatinin',
    'Asam Urat',
    'SGOT',
    'SGPT',
    'Bilirubin Total',
    'BIL. DIREK',
    'BIL. INDIREK',
    'Alkali Fosfatase',
    'Kolinesterase',
    'Hbsag',
    'ANTI HBS',
    'HBeAg',
    'ANTI HCV',
    'TPHA',
    'VDRL',
    'BTA Sputum',
    'Drug Test',
    'Alcohol Test',
    'Derajat Kesehatan',
    'Kesimpulan Kelaikan Kerja',
    'Risiko Cardiovascular(SKJ)',
    'Risiko Cardiovascular(SF)',
    'Saran Dokter',
    'Rekomendasi',
    'Dokter',
    'Anamnesa Mata',
    'Penglihatan',
    'Test Ishihara',
    'Kesimpulan Mata',
    'Saran Mata',
    'Anamnesa THT',
    'Telinga',
    'Hidung',
    'Tenggorokan',
    'KesimpulanTHT',
    'SaranTHT',
    'MCU Finish Date',
    'Kesimpulan 1',
    'Kesimpulan 2',
    'Kesimpulan 3',
    'Nasehat 1',
    'Nasehat 2',
    'Diet 1',
    'Diet 2',
    'Diet 3',
    'Nasehat Lain',
    'Saran 1',
    'Saran 2',
    'Saran 3'
];

// =============================================================================
// MAPPING DATA
// =============================================================================

// MCU Location Hospital Code (konstan)
$mcu_location = "Bhina Migas Medical Center-58312";

// Split tekanan darah
$tekanan_darah = $soap['tekanan_darah'] ?? '';
$td_sistolik = '';
$td_diastolik = '';
if (!empty($tekanan_darah)) {
    $parts = explode('/', $tekanan_darah);
    $td_sistolik = trim($parts[0] ?? '');
    $td_diastolik = trim($parts[1] ?? '');
}

// Ambil data radiologi
$mammografi = '';
$usg_abdomen = '';
$toraks_foto = '';
foreach ($radiologi as $rad) {
    $jenis = strtolower($rad['jenis_pemeriksaan'] ?? '');
    if (strpos($jenis, 'mammografi') !== false) {
        $mammografi = $rad['hasil_diagnosa'] ?? '';
    } elseif (strpos($jenis, 'usg') !== false) {
        $usg_abdomen = $rad['hasil_diagnosa'] ?? '';
    } elseif (strpos($jenis, 'toraks') !== false || strpos($jenis, 'foto') !== false) {
        $toraks_foto = $rad['hasil_diagnosa'] ?? '';
    }
}

// Data values sesuai urutan header
$dataValues = [
    // 1. Employee Name
    $pasien['nm_pasien'] ?? '',
    // 2. Employee ID (NIK)
    $pasien['no_ktp'] ?? '',
    // 3. No RM
    $pasien['no_rkm_medis'] ?? '',
    // 4. Tempat Lahir
    $pasien['tmp_lahir'] ?? '',
    // 5. Date Of Birth
    isset($pasien['tgl_lahir']) ? date('Y-m-d', strtotime($pasien['tgl_lahir'])) : '',
    // 6. MCU Location Hospital Code
    $mcu_location,
    // 7. Tahun MCU
    isset($pasien['mcu_date']) ? date('Y', strtotime($pasien['mcu_date'])) : '',
    // 8. MCU Date
    isset($pasien['mcu_date']) ? date('Y-m-d', strtotime($pasien['mcu_date'])) : '',
    // 9. Gender
    $pasien['jk'] == 'L' ? 'Male' : ($pasien['jk'] == 'P' ? 'Female' : ''),
    // 10. Marital Status
    $pasien['stts_nikah'] ?? '',
    // 11. Alamat
    $pasien['alamat'] ?? '',
    // 12. Aktivitas Fisik
    $resume['aktivitas_fisik'] ?? '',
    // 13. Hazard/RisikoLingkunganKerja
    $resume['hazard_risiko_lingkungan'] ?? '',
    // 14. Keluhan Umum
    $resume['keluhan_umum'] ?? '',
    // 15. Kesadaran
    $soap['kesadaran'] ?? '',
    // 16. Status Mentalis
    $soap['status_mentalis'] ?? '',
    // 17. Status Psikologis(SRQ29)
    isset($srq29['total_score']) ? $srq29['total_score'] . ' - ' . ($srq29['interpretasi'] ?? '') : '',
    // 18. Keluhan berhubungan dengan Pekerjaan
    $resume['keluhan_pekerjaan'] ?? '',
    // 19. Riwayat Penyakit Dahulu
    $soap['riwayat_penyakit_terdahulu'] ?? '',
    // 20. Riwayat Penyakit Keluarga
    $soap['riwayat_keluarga'] ?? '',
    // 21. Riwayat Kecelakaan
    $resume['riwayat_kecelakaan'] ?? '',
    // 22. Alergi Lain
    $resume['alergi'] ?? '',
    // 23. Riwayat Vaksinasi
    $resume['riwayat_vaksinasi'] ?? '',
    // 24. Kesimpulan Obsgin
    $resume['kesimpulan_obsgin'] ?? '',
    // 25. Riwayat Operasi
    $resume['riwayat_operasi'] ?? '',
    // 26. Diet
    $resume['diet'] ?? '',
    // 27. Konsumsi Buah dan Sayur
    $resume['konsumsi_buah_sayur'] ?? '',
    // 28. Olahraga
    $resume['olahraga'] ?? '',
    // 29. Merokok
    $resume['merokok'] ?? '',
    // 30. Kopi
    $resume['kopi'] ?? '',
    // 31. Alkohol
    $resume['alkohol'] ?? '',
    // 32. Obat rutin
    $resume['obat_rutin'] ?? '',
    // 33. Tekanan Darah Sistolik
    $td_sistolik,
    // 34. Tekanan Darah Diastolik
    $td_diastolik,
    // 35. Nadi
    $soap['nadi'] ?? '',
    // 36. Irama Nadi
    '',
    // 37. Napas
    $soap['respirasi'] ?? '',
    // 38. Suhu
    $soap['suhu'] ?? '',
    // 39. Tinggi Badan
    $soap['tinggi_badan'] ?? '',
    // 40. Berat Badan
    $soap['berat_badan'] ?? '',
    // 41. Lingkar Pinggang
    $soap['lingkar_perut'] ?? '',
    // 42. Body Mass Index
    $soap['imt_nilai'] ?? '',
    // 43. Status Gizi
    $soap['imt_kategori'] ?? '',
    // 44. AVOD
    $soap['avod'] ?? '',
    // 45. AVOS
    $soap['avos'] ?? '',
    // 46. ADD
    $soap['add'] ?? '',
    // 47. Tekanan Bola Mata
    $soap['tekanan_bola_mata'] ?? '',
    // 48. Funduscopy
    $soap['funduscopy'] ?? '',
    // 49. TES ISHIHARA
    $soap['tes_ishihara'] ?? '',
    // 50. Kepala
    $soap['bentuk_kepala'] ?? '',
    // 51. Leher
    $soap['nyeri_tekan_leher'] ?? '',
    // 52. Mulut
    trim(($soap['bibir'] ?? '') . ' ' . ($soap['gigi'] ?? '') . ' ' . ($soap['gusi'] ?? '')),
    // 53. Tonsil
    $soap['peradangan_tonsil'] ?? '',
    // 54. Pharynx
    '',
    // 55. Jantung
    $soap['jantung'] ?? '',
    // 56. Paru Paru
    $soap['pulmo'] ?? '',
    // 57. Abdomen
    $soap['bentuk_abdomen'] ?? '',
    // 58. Hepar
    $soap['pembesaran_hepar'] ?? '',
    // 59. Limpa
    $soap['pembesaran_lien'] ?? '',
    // 60. Ginjal
    '',
    // 61. Extremitas
    $soap['keterbatasan_gerak'] ?? '',
    // 62. Reflek Fisiologis
    $soap['refleks_fisiologis'] ?? '',
    // 63. Reflek Patologis
    $soap['refleks_patologis'] ?? '',
    // 64. Kulit
    trim(($soap['warna_kulit'] ?? '') . ' ' . ($soap['lesi_kulit'] ?? '')),
    // 65. Haemariod
    $soap['haemariod'] ?? '',
    // 66. Tulang Belakang
    '',
    // 67. Lain-Lain
    $soap['lain_lain'] ?? '',
    // 68. Kesimpulan
    $soap['kesimpulan'] ?? '',
    // 69. EKG
    $ekg['conclusion'] ?? '',
    // 70. PapSmear
    $resume['pap_smear'] ?? '',
    // 71. Treadmil Test
    $treadmill['impression'] ?? '',
    // 72. Status Kebugaran
    $treadmill['fitness_classification'] ?? '',
    // 73. Target Nadi Olahraga
    $treadmill['hr_peak'] ?? '',
    // 74. Rockport
    '',
    // 75. Napfa
    $napfa['total_score'] ?? '',
    // 76. Spirometri
    $spirometri['hasil_diagnosa'] ?? '',
    // 77. Audiometri
    $audiometri['hasil_diagnosa'] ?? '',
    // 78. Mammografi
    $mammografi,
    // 79. USG Abdomen
    $usg_abdomen,
    // 80. Biological Monitoring
    $resume['biological_monitoring'] ?? '',
    // 81. Toraks Foto
    $toraks_foto,
    // 82. Mata
    $mata['kesimpulan'] ?? '',
    // 83. THT
    '',
    // 84. D
    '',
    // 85. M
    '',
    // 86. F
    '',
    // 87. Advice Gimul
    $resume['advice_gimul'] ?? '',
    // 88. Hemaglobin
    $lab['hemoglobin'] ?? '',
    // 89. Leukosit
    $lab['lekosit'] ?? '',
    // 90. Eritrosit
    $lab['eritrosit'] ?? '',
    // 91. Hematokrit
    $lab['hematokrit'] ?? '',
    // 92. Trombosit
    $lab['trombosit'] ?? '',
    // 93. LED
    '',
    // 94. Basofil
    $lab['basofil'] ?? '',
    // 95. Eosinofil
    $lab['eosinofil'] ?? '',
    // 96. Batang
    '',
    // 97. Segmen
    $lab['netrofil'] ?? '',
    // 98. Limfosit
    $lab['limfosit'] ?? '',
    // 99. Monosit
    $lab['monosit'] ?? '',
    // 100. Hapusan Darah
    '',
    // 101. Ku Warna Urin
    $lab['makroskopis_warna'] ?? '',
    // 102. Berat Jenis Urin
    $lab['makroskopis_berat jenis'] ?? '',
    // 103. pH Urin
    $lab['makroskopis_ph'] ?? '',
    // 104. Protein
    $lab['makroskopis_protein'] ?? '',
    // 105. Nitrit Urin
    $lab['makroskopis_nitrit'] ?? '',
    // 106. Reduksi N
    $lab['makroskopis_glukosa'] ?? '',
    // 107. Reduksi PP
    '',
    // 108. Aseton Urin
    $lab['makroskopis_keton'] ?? '',
    // 109. Bilirubin Urin
    $lab['makroskopis_bilirubin'] ?? '',
    // 110. Urobilinogen Urin
    $lab['makroskopis_urobilinogen'] ?? '',
    // 111. Leukosit Esterase
    $lab['makroskopis_lekosit'] ?? '',
    // 112. Sel Epithel
    $lab['mikroskopis_epitel'] ?? '',
    // 113. Leukosit Urin
    $lab['mikroskopis_leukosit'] ?? '',
    // 114. Eritrosit Urin
    $lab['mikroskopis_eritrosit'] ?? '',
    // 115. Silinder
    $lab['mikroskopis_silinder'] ?? '',
    // 116. Bakteri
    $lab['mikroskopis_bakteri'] ?? '',
    // 117. Jamur
    $lab['mikroskopis_jamur'] ?? '',
    // 118. Kristal
    $lab['mikroskopis_kristal'] ?? '',
    // 119. KONSISTENSI
    '',
    // 120. WARNA TINJA
    '',
    // 121. LENDIR TINJA
    '',
    // 122. Darah Nanah
    '',
    // 123. Eritrosit Faeces
    '',
    // 124. Leukosit Faeces
    '',
    // 125. Amuba Protozoa
    '',
    // 126. Kista
    '',
    // 127. Sisa Pencernaan
    '',
    // 128. Telor Cacing
    '',
    // 129. Kultur Faeces
    '',
    // 130. Gula Darah Puasa
    $lab['glukosa darah puasa'] ?? '',
    // 131. Gula Darah 2 Jam PP
    $lab['glukosa 2 jam pp'] ?? '',
    // 132. HBA1C
    $lab['hba1c'] ?? '',
    // 133. Kolesterol Total
    $lab['kolesterol total'] ?? '',
    // 134. Trigliserida
    $lab['trigliserida'] ?? '',
    // 135. HDL
    $lab['hdl'] ?? '',
    // 136. LDL
    $lab['ldl'] ?? '',
    // 137. Rasio TC/HDL
    '',
    // 138. Ureum
    $lab['bun'] ?? '',
    // 139. Kreatinin
    $lab['kreatinin'] ?? '',
    // 140. Asam Urat
    $lab['asam urat'] ?? '',
    // 141. SGOT
    $lab['ast (sgot)'] ?? '',
    // 142. SGPT
    $lab['alt (sgpt)'] ?? '',
    // 143. Bilirubin Total
    $lab['bilirubin total'] ?? '',
    // 144. BIL. DIREK
    '',
    // 145. BIL. INDIREK
    '',
    // 146. Alkali Fosfatase
    $lab['alkali fosfatase (alp)'] ?? '',
    // 147. Kolinesterase
    $lab['cholinesterase (che)'] ?? '',
    // 148. Hbsag
    $lab['hbsag'] ?? '',
    // 149. ANTI HBS
    $lab['anti-hbs'] ?? '',
    // 150. HBeAg
    '',
    // 151. ANTI HCV
    $lab['anti-hcv'] ?? '',
    // 152. TPHA
    '',
    // 153. VDRL
    '',
    // 154. BTA Sputum
    '',
    // 155. Drug Test
    $lab['amphetamine'] ?? $lab['marijuana'] ?? $lab['cocaine'] ?? '',
    // 156. Alcohol Test
    '',
    // 157. Derajat Kesehatan
    $resume['derajad_kesehatan'] ?? '',
    // 158. Kesimpulan Kelaikan Kerja
    $resume['kesimpulan_kelaikan_kerja'] ?? '',
    // 159. Risiko Cardiovascular(SKJ)
    isset($cardiovascular['total_jcs']) ? $cardiovascular['total_jcs'] . ' - ' . ($cardiovascular['kategori_jcs'] ?? '') : '',
    // 160. Risiko Cardiovascular(SF)
    isset($cardiovascular['total_frs']) ? $cardiovascular['total_frs'] . ' - ' . ($cardiovascular['kategori_frs'] ?? '') : '',
    // 161. Saran Dokter
    $resume['saran_dokter'] ?? '',
    // 162. Rekomendasi
    $resume['rekomendasi'] ?? '',
    // 163. Dokter (NAMA DOKTER)
    $nama_dokter,
    // 164. Anamnesa Mata
    $mata['anamnesa'] ?? '',
    // 165. Penglihatan
    trim(($mata['tajam_penglihatan_kanan'] ?? '') . ' / ' . ($mata['tajam_penglihatan_kiri'] ?? '')),
    // 166. Test Ishihara
    $mata['persepsi_warna'] ?? '',
    // 167. Kesimpulan Mata
    $mata['kesimpulan'] ?? '',
    // 168. Saran Mata
    $mata['keperluan'] ?? '',
    // 169. Anamnesa THT
    '',
    // 170. Telinga
    '',
    // 171. Hidung
    '',
    // 172. Tenggorokan
    '',
    // 173. KesimpulanTHT
    '',
    // 174. SaranTHT
    '',
    // 175. MCU Finish Date
    '',
    // 176. Kesimpulan 1
    $resume['kesimpulan_1'] ?? '',
    // 177. Kesimpulan 2
    $resume['kesimpulan_2'] ?? '',
    // 178. Kesimpulan 3
    $resume['kesimpulan_3'] ?? '',
    // 179. Nasehat 1
    $resume['nasehat_1'] ?? '',
    // 180. Nasehat 2
    $resume['nasehat_2'] ?? '',
    // 181. Diet 1
    $resume['diet_1'] ?? '',
    // 182. Diet 2
    $resume['diet_2'] ?? '',
    // 183. Diet 3
    $resume['diet_3'] ?? '',
    // 184. Nasehat Lain
    $resume['nasehat_lain'] ?? '',
    // 185. Saran 1
    $resume['saran_1'] ?? '',
    // 186. Saran 2
    $resume['saran_2'] ?? '',
    // 187. Saran 3
    $resume['saran_3'] ?? ''
];

// =============================================================================
// TULIS KE EXCEL
// =============================================================================

// Tulis header
$row = 1;
$col = 1;
foreach ($headers as $header) {
    $cell = $sheet->getCellByColumnAndRow($col, $row);
    $cell->setValue($header);
    $col++;
}

// Apply style header
$sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

// Tulis data dengan perlakuan khusus untuk NIK dan No RM
$row = 2;
$col = 1;
foreach ($dataValues as $index => $value) {
    // Kolom 2 (Employee ID / NIK) dan Kolom 3 (No RM) - format sebagai teks
    if ($index == 1 || $index == 2) {
        $sheet->setCellValueExplicitByColumnAndRow($col, $row, $value, DataType::TYPE_STRING);
    } else {
        $sheet->setCellValueByColumnAndRow($col, $row, $value);
    }
    $col++;
}

// Apply style data
$sheet->getStyle('A2:' . $sheet->getHighestColumn() . '2')->applyFromArray($dataStyle);

// Auto size columns
foreach (range('A', $sheet->getHighestColumn()) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
    if ($sheet->getColumnDimension($col)->getWidth() < 10) {
        $sheet->getColumnDimension($col)->setWidth(10);
    }
    if ($sheet->getColumnDimension($col)->getWidth() > 35) {
        $sheet->getColumnDimension($col)->setWidth(35);
    }
}

// Freeze pane header
$sheet->freezePane('A2');

// Set zoom
$sheet->getSheetView()->setZoomScale(85);

// =============================================================================
// DOWNLOAD FILE
// =============================================================================

$filename = 'Rekap_MCU_' . $no_rkm_medis . '_' . date('Y-m-d') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>
