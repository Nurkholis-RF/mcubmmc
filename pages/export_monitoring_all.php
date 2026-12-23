<?php
// =============================================================================
// EXPORT DATA MONITORING MCU - SEMUA PASIEN (187 KOLOM)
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
// GET PARAMETER FILTER
// =============================================================================
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_company = isset($_GET['filter_company']) ? $_GET['filter_company'] : '';
$filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : '';
$filter_bulan = isset($_GET['filter_bulan']) ? (int)$_GET['filter_bulan'] : 0;
$filter_tahun = isset($_GET['filter_tahun']) ? (int)$_GET['filter_tahun'] : 0;
$filter_resume = isset($_GET['filter_resume']) ? $_GET['filter_resume'] : '';

// =============================================================================
// BUILD WHERE CLAUSE
// =============================================================================
$where_clauses = ["1=1"];
$params = [];
$types = "";

if (!empty($search)) {
    $where_clauses[] = "(r.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $searchParam = "%" . $search . "%";
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $types .= "ssss";
}

if (!empty($filter_company)) {
    $where_clauses[] = "r.kode_perusahaan = ?";
    $params[] = $filter_company;
    $types .= "s";
}

if (!empty($filter_tanggal)) {
    $where_clauses[] = "DATE(r.tanggal) = ?";
    $params[] = $filter_tanggal;
    $types .= "s";
}
if ($filter_bulan > 0 && $filter_bulan <= 12) {
    $where_clauses[] = "MONTH(r.tanggal) = ?";
    $params[] = $filter_bulan;
    $types .= "i";
}
if ($filter_tahun > 0) {
    $where_clauses[] = "YEAR(r.tanggal) = ?";
    $params[] = $filter_tahun;
    $types .= "i";
}

$where_sql = implode(" AND ", $where_clauses);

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
// GET DATA SEMUA PASIEN
// =============================================================================

/**
 * Fungsi untuk mendapatkan daftar tindakan yang diikuti pasien
 */
function getPatientProcedures($koneksi, $registrasiId, $paketId, $tindakanIds) {
    $procedures = [];
    
    if (!empty($paketId)) {
        $query = "SELECT t.id, t.nama_tindakan, t.kategori
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ? AND t.status = 'Aktif'
                  ORDER BY t.kategori, t.nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $paketId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $procedures[] = $row;
            }
            $stmt->close();
        }
    }
    
    if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        $valid_ids = array_filter($idsArray, 'is_numeric');
        
        if (!empty($valid_ids)) {
            $placeholders = implode(',', array_fill(0, count($valid_ids), '?'));
            $query = "SELECT id, nama_tindakan, kategori
                      FROM tindakan 
                      WHERE id IN ($placeholders) AND status = 'Aktif'
                      ORDER BY kategori, nama_tindakan";
            
            $stmt = $koneksi->prepare($query);
            if ($stmt) {
                $types = str_repeat('i', count($valid_ids));
                $stmt->bind_param($types, ...$valid_ids);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $exists = false;
                    foreach ($procedures as $proc) {
                        if ($proc['id'] == $row['id']) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $procedures[] = $row;
                    }
                }
                $stmt->close();
            }
        }
    }
    
    return $procedures;
}

/**
 * Fungsi untuk mendapatkan data resume medis
 */
function getResumeMedis($koneksi, $registrasi_id) {
    $query = "SELECT * FROM resume_medis WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data SOAP
 */
function getSoapData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM soap WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data EKG
 */
function getEKGData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM ekg WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Treadmill
 */
function getTreadmillData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM treadmill WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Napfa
 */
function getNapfaData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM napfa_results WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Spirometri
 */
function getSpirometriData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM spirometri WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Audiometri
 */
function getAudiometriData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM audiometri WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Radiologi
 */
function getRadiologiData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM radiologi WHERE registrasi_mcu_id = ?";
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
 * Fungsi untuk mendapatkan data Pemeriksaan Mata
 */
function getMataData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM pemeriksaan_mata WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Cardiovascular Scores
 */
function getCardiovascularData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM cardiovascular_scores WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mendapatkan data SRQ29
 */
function getSRQ29Data($koneksi, $registrasi_id) {
    $query = "SELECT * FROM srq29 WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    return $data;
}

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

/**
 * Fungsi untuk cek status resume
 */
function checkResumeStatus($koneksi, $registrasiId) {
    $registrasiId_int = intval($registrasiId);
    $query = "SELECT anjuran FROM resume_medis WHERE registrasi_mcu_id = {$registrasiId_int}";
    $result = $koneksi->query($query);
    
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $anjuran = $row['anjuran'];
        if (is_null($anjuran) || trim($anjuran) === '') {
            return 'verifikasi';
        } else {
            return 'sudah';
        }
    } else {
        return 'belum';
    }
}

/**
 * Fungsi untuk memfilter data berdasarkan status resume
 */
function filterByResumeStatus($koneksi, $employees, $filter_resume) {
    if (empty($filter_resume) || $filter_resume === 'all' || empty($employees)) {
        return $employees;
    }
    $filtered = [];
    foreach ($employees as $employee) {
        $resume_status = checkResumeStatus($koneksi, $employee['registrasi_id']);
        if ($filter_resume === 'belum' && $resume_status === 'belum') {
            $filtered[] = $employee;
        } elseif ($filter_resume === 'verifikasi' && $resume_status === 'verifikasi') {
            $filtered[] = $employee;
        } elseif ($filter_resume === 'sudah' && $resume_status === 'sudah') {
            $filtered[] = $employee;
        }
    }
    return $filtered;
}

// =============================================================================
// AMBIL SEMUA DATA PASIEN
// =============================================================================

$query = "SELECT 
            r.id as registrasi_id,
            r.no_rkm_medis,
            r.tanggal,
            r.paket_id,
            r.tindakan_ids,
            r.kode_perusahaan,
            r.dokter_nik,
            p.nm_pasien,
            p.no_ktp AS nik,
            p.jk,
            p.tgl_lahir,
            p.tmp_lahir,
            p.alamat,
            p.stts_nikah,
            p.pekerjaan,
            p.no_tlp,
            pr.nama_perusahaan
          FROM registrasi_mcu r
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
          WHERE {$where_sql}
          GROUP BY r.no_rkm_medis, r.id
          ORDER BY r.tanggal DESC, p.nm_pasien ASC";

$stmt = $koneksi->prepare($query);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $row['tindakan_diikuti'] = getPatientProcedures($koneksi, $row['registrasi_id'], $row['paket_id'], $row['tindakan_ids']);
            $employees[] = $row;
        }
    }
    $stmt->close();
}

// Filter berdasarkan status resume
if (!empty($filter_resume) && $filter_resume !== 'all') {
    $employees = filterByResumeStatus($koneksi, $employees, $filter_resume);
}

if (empty($employees)) {
    die("Tidak ada data untuk diekspor.");
}

// =============================================================================
// CREATE EXCEL
// =============================================================================

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Data Monitoring MCU');

// Style header
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 8],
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
// HEADER EXCEL (187 KOLOM)
// =============================================================================

$headers = [
    'A' => 'Employee Name',
    'B' => 'Employee ID',
    'C' => 'No RM',
    'D' => 'Tempat Lahir',
    'E' => 'Date Of Birth',
    'F' => 'MCU Location Hospital Code',
    'G' => 'Tahun MCU',
    'H' => 'MCU Date',
    'I' => 'Gender',
    'J' => 'Marital Status',
    'K' => 'Alamat',
    'L' => 'Aktivitas Fisik',
    'M' => 'Hazard/RisikoLingkunganKerja',
    'N' => 'Keluhan Umum',
    'O' => 'Kesadaran',
    'P' => 'Status Mentalis',
    'Q' => 'Status Psikologis(SRQ29)',
    'R' => 'Keluhan berhubungan dengan Pekerjaan',
    'S' => 'Riwayat Penyakit Dahulu',
    'T' => 'Riwayat Penyakit Keluarga',
    'U' => 'Riwayat Kecelakaan',
    'V' => 'Alergi Lain',
    'W' => 'Riwayat Vaksinasi',
    'X' => 'Kesimpulan Obsgin',
    'Y' => 'Riwayat Operasi',
    'Z' => 'Diet',
    'AA' => 'Konsumsi Buah dan Sayur',
    'AB' => 'Olahraga',
    'AC' => 'Merokok',
    'AD' => 'Kopi',
    'AE' => 'Alkohol',
    'AF' => 'Obat rutin',
    'AG' => 'Tekanan Darah Sistolik',
    'AH' => 'Tekanan Darah Diastolik',
    'AI' => 'Nadi',
    'AJ' => 'Irama Nadi',
    'AK' => 'Napas',
    'AL' => 'Suhu',
    'AM' => 'Tinggi Badan',
    'AN' => 'Berat Badan',
    'AO' => 'Lingkar Pinggang',
    'AP' => 'Body Mass Index',
    'AQ' => 'Status Gizi',
    'AR' => 'AVOD',
    'AS' => 'AVOS',
    'AT' => 'ADD',
    'AU' => 'Tekanan Bola Mata',
    'AV' => 'Funduscopy',
    'AW' => 'TES ISHIHARA',
    'AX' => 'Kepala',
    'AY' => 'Leher',
    'AZ' => 'Mulut',
    'BA' => 'Tonsil',
    'BB' => 'Pharynx',
    'BC' => 'Jantung',
    'BD' => 'Paru Paru',
    'BE' => 'Abdomen',
    'BF' => 'Hepar',
    'BG' => 'Limpa',
    'BH' => 'Ginjal',
    'BI' => 'Extremitas',
    'BJ' => 'Reflek Fisiologis',
    'BK' => 'Reflek Patologis',
    'BL' => 'Kulit',
    'BM' => 'Haemariod',
    'BN' => 'Tulang Belakang',
    'BO' => 'Lain-Lain',
    'BP' => 'Kesimpulan',
    'BQ' => 'EKG',
    'BR' => 'PapSmear',
    'BS' => 'Treadmil Test',
    'BT' => 'Status Kebugaran',
    'BU' => 'Target Nadi Olahraga',
    'BV' => 'Rockport',
    'BW' => 'Napfa',
    'BX' => 'Spirometri',
    'BY' => 'Audiometri',
    'BZ' => 'Mammografi',
    'CA' => 'USG Abdomen',
    'CB' => 'Biological Monitoring',
    'CC' => 'Toraks Foto',
    'CD' => 'Mata',
    'CE' => 'THT',
    'CF' => 'D',
    'CG' => 'M',
    'CH' => 'F',
    'CI' => 'Advice Gimul',
    'CJ' => 'Hemaglobin',
    'CK' => 'Leukosit',
    'CL' => 'Eritrosit',
    'CM' => 'Hematokrit',
    'CN' => 'Trombosit',
    'CO' => 'LED',
    'CP' => 'Basofil',
    'CQ' => 'Eosinofil',
    'CR' => 'Batang',
    'CS' => 'Segmen',
    'CT' => 'Limfosit',
    'CU' => 'Monosit',
    'CV' => 'Hapusan Darah',
    'CW' => 'Ku Warna Urin',
    'CX' => 'Berat Jenis Urin',
    'CY' => 'pH Urin',
    'CZ' => 'Protein',
    'DA' => 'Nitrit Urin',
    'DB' => 'Reduksi N',
    'DC' => 'Reduksi PP',
    'DD' => 'Aseton Urin',
    'DE' => 'Bilirubin Urin',
    'DF' => 'Urobilinogen Urin',
    'DG' => 'Leukosit Esterase',
    'DH' => 'Sel Epithel',
    'DI' => 'Leukosit Urin',
    'DJ' => 'Eritrosit Urin',
    'DK' => 'Silinder',
    'DL' => 'Bakteri',
    'DM' => 'Jamur',
    'DN' => 'Kristal',
    'DO' => 'KONSISTENSI',
    'DP' => 'WARNA TINJA',
    'DQ' => 'LENDIR TINJA',
    'DR' => 'Darah Nanah',
    'DS' => 'Eritrosit Faeces',
    'DT' => 'Leukosit Faeces',
    'DU' => 'Amuba Protozoa',
    'DV' => 'Kista',
    'DW' => 'Sisa Pencernaan',
    'DX' => 'Telor Cacing',
    'DY' => 'Kultur Faeces',
    'DZ' => 'Gula Darah Puasa',
    'EA' => 'Gula Darah 2 Jam PP',
    'EB' => 'HBA1C',
    'EC' => 'Kolesterol Total',
    'ED' => 'Trigliserida',
    'EE' => 'HDL',
    'EF' => 'LDL',
    'EG' => 'Rasio TC/HDL',
    'EH' => 'Ureum',
    'EI' => 'Kreatinin',
    'EJ' => 'Asam Urat',
    'EK' => 'SGOT',
    'EL' => 'SGPT',
    'EM' => 'Bilirubin Total',
    'EN' => 'BIL. DIREK',
    'EO' => 'BIL. INDIREK',
    'EP' => 'Alkali Fosfatase',
    'EQ' => 'Kolinesterase',
    'ER' => 'Hbsag',
    'ES' => 'ANTI HBS',
    'ET' => 'HBeAg',
    'EU' => 'ANTI HCV',
    'EV' => 'TPHA',
    'EW' => 'VDRL',
    'EX' => 'BTA Sputum',
    'EY' => 'Drug Test',
    'EZ' => 'Alcohol Test',
    'FA' => 'Derajat Kesehatan',
    'FB' => 'Kesimpulan Kelaikan Kerja',
    'FC' => 'Risiko Cardiovascular(SKJ)',
    'FD' => 'Risiko Cardiovascular(SF)',
    'FE' => 'Saran Dokter',
    'FF' => 'Rekomendasi',
    'FG' => 'Dokter',
    'FH' => 'Anamnesa Mata',
    'FI' => 'Penglihatan',
    'FJ' => 'Test Ishihara',
    'FK' => 'Kesimpulan Mata',
    'FL' => 'Saran Mata',
    'FM' => 'Anamnesa THT',
    'FN' => 'Telinga',
    'FO' => 'Hidung',
    'FP' => 'Tenggorokan',
    'FQ' => 'KesimpulanTHT',
    'FR' => 'SaranTHT',
    'FS' => 'MCU Finish Date',
    'FT' => 'Kesimpulan 1',
    'FU' => 'Kesimpulan 2',
    'FV' => 'Kesimpulan 3',
    'FW' => 'Nasehat 1',
    'FX' => 'Nasehat 2',
    'FY' => 'Diet 1',
    'FZ' => 'Diet 2',
    'GA' => 'Diet 3',
    'GB' => 'Nasehat Lain',
    'GC' => 'Saran 1',
    'GD' => 'Saran 2',
    'GE' => 'Saran 3'
];

// Tulis header
$row = 1;
foreach ($headers as $col => $header) {
    $sheet->setCellValue($col . $row, $header);
}
$sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

// =============================================================================
// PROSES DATA DAN TULIS KE EXCEL
// =============================================================================

$dataRow = 2;

// MCU Location Hospital Code (konstan)
$mcu_location = "Bhina Migas Medical Center-58312";

foreach ($employees as $reg) {
    // Ambil data pendukung
    $resume = getResumeMedis($koneksi, $reg['registrasi_id']);
    $soap = getSoapData($koneksi, $reg['registrasi_id']);
    $ekg = getEKGData($koneksi, $reg['registrasi_id']);
    $treadmill = getTreadmillData($koneksi, $reg['registrasi_id']);
    $napfa = getNapfaData($koneksi, $reg['registrasi_id']);
    $spirometri = getSpirometriData($koneksi, $reg['registrasi_id']);
    $audiometri = getAudiometriData($koneksi, $reg['registrasi_id']);
    $mata = getMataData($koneksi, $reg['registrasi_id']);
    $cardiovascular = getCardiovascularData($koneksi, $reg['registrasi_id']);
    $srq29 = getSRQ29Data($koneksi, $reg['registrasi_id']);
    $radiologi = getRadiologiData($koneksi, $reg['registrasi_id']);
    
    // Ambil data laboratorium
    $lab_details = getLaboratoriumDetail($koneksi, $reg['registrasi_id']);
    $lab = mapLaboratoriumValues($lab_details);
    
    // ==================== GET NAMA DOKTER ====================
    // Dari resume_medis
    $nik_dokter_resume = $resume['dokter_nik'] ?? '';
    $nama_dokter_resume = getNamaDokter($koneksi, $nik_dokter_resume);
    
    // Dari registrasi_mcu
    $nik_dokter_registrasi = $reg['dokter_nik'] ?? '';
    $nama_dokter_registrasi = getNamaDokter($koneksi, $nik_dokter_registrasi);
    
    // Prioritas: resume_medis > registrasi_mcu
    $nama_dokter = !empty($nama_dokter_resume) ? $nama_dokter_resume : $nama_dokter_registrasi;
    
    // Split tekanan darah
    $td = $soap['tekanan_darah'] ?? '';
    $td_sistolik = '';
    $td_diastolik = '';
    if (!empty($td)) {
        $parts = explode('/', $td);
        $td_sistolik = trim($parts[0] ?? '');
        $td_diastolik = trim($parts[1] ?? '');
    }
    
    // Cari radiologi tertentu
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
    
    // Buat data array sesuai urutan kolom (187 kolom)
    $data = [
        // 1. Employee Name
        $reg['nm_pasien'] ?? '',
        // 2. Employee ID (NIK)
        $reg['nik'] ?? '',
        // 3. No RM
        $reg['no_rkm_medis'] ?? '',
        // 4. Tempat Lahir
        $reg['tmp_lahir'] ?? '',
        // 5. Date Of Birth
        isset($reg['tgl_lahir']) ? date('Y-m-d', strtotime($reg['tgl_lahir'])) : '',
        // 6. MCU Location Hospital Code
        $mcu_location,
        // 7. Tahun MCU
        isset($reg['tanggal']) ? date('Y', strtotime($reg['tanggal'])) : '',
        // 8. MCU Date
        isset($reg['tanggal']) ? date('Y-m-d', strtotime($reg['tanggal'])) : '',
        // 9. Gender
        $reg['jk'] == 'L' ? 'Male' : ($reg['jk'] == 'P' ? 'Female' : ''),
        // 10. Marital Status
        $reg['stts_nikah'] ?? '',
        // 11. Alamat
        $reg['alamat'] ?? '',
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
    
    // Tulis data ke Excel
    // Kolom B (index 1) adalah Employee ID (NIK) - format sebagai teks
    // Kolom C (index 2) adalah No RM - format sebagai teks
    $col = 'A';
    foreach ($data as $index => $value) {
        if ($index == 1 || $index == 2) {
            // Employee ID (NIK) dan No RM - format sebagai teks
            $sheet->setCellValueExplicit($col . $dataRow, $value, DataType::TYPE_STRING);
        } else {
            $sheet->setCellValue($col . $dataRow, $value);
        }
        $col++;
    }
    
    // Apply style data
    $sheet->getStyle('A' . $dataRow . ':' . $col . $dataRow)->applyFromArray($dataStyle);
    
    $dataRow++;
}

// Auto size columns
foreach (range('A', $sheet->getHighestColumn()) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
    if ($sheet->getColumnDimension($col)->getWidth() < 8) {
        $sheet->getColumnDimension($col)->setWidth(8);
    }
    if ($sheet->getColumnDimension($col)->getWidth() > 35) {
        $sheet->getColumnDimension($col)->setWidth(35);
    }
}

// Freeze pane
$sheet->freezePane('A2');

// Set zoom
$sheet->getSheetView()->setZoomScale(85);

// =============================================================================
// DOWNLOAD FILE
// =============================================================================

$filename = 'Data_Monitoring_MCU_' . date('Y-m-d') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>
