<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user']) || empty($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

require_once '../conf/config.php';
include '../conf/koneksi.php';

$jenis_pemeriksaan = [
    'fisik' => 'Pemeriksaan Fisik',
    'radiologi' => 'Radiologi',
    'laboratorium' => 'Laboratorium',
    'spirometri' => 'Spirometri',
    'audiometri' => 'Audiometri',
    'treadmill' => 'Treadmill',
    'ekg' => 'EKG'
];

function getPasienByPemeriksaan($koneksi, $tanggal_mulai, $tanggal_selesai, $perusahaan_filter, $kategori_pemeriksaan) {
    $query = "SELECT DISTINCT p.no_rkm_medis, p.nm_pasien, p.no_ktp, p.jk, r.tanggal, pr.nama_perusahaan
              FROM registrasi_mcu r
              JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
              JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
              WHERE r.tanggal BETWEEN ? AND ?
              AND r.kode_perusahaan = ?
              AND (
                  EXISTS (
                      SELECT 1 FROM paket_detail pd
                      JOIN tindakan t ON pd.tindakan_id = t.id
                      WHERE pd.paket_id = r.paket_id
                      AND t.kategori = ?
                  )
                  OR
                  EXISTS (
                      SELECT 1 FROM tindakan t
                      WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                      AND t.kategori = ?
                  )
              )
              ORDER BY p.nm_pasien";

    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        error_log("Error preparing statement: " . $koneksi->error);
        return false;
    }
    
    $stmt->bind_param("sssss", $tanggal_mulai, $tanggal_selesai, $perusahaan_filter, $kategori_pemeriksaan, $kategori_pemeriksaan);
    
    if (!$stmt->execute()) {
        error_log("Error executing statement: " . $stmt->error);
        return false;
    }
    
    return $stmt->get_result();
}

function tanggal_indo($tanggal, $cetak_hari = false) {
    $hari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];

    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];

    $tanggal = date('Y-m-d', strtotime($tanggal));
    $tgl = date('d', strtotime($tanggal));
    $bln = $bulan[(int)date('m', strtotime($tanggal))];
    $thn = date('Y', strtotime($tanggal));

    $text = $tgl . ' ' . $bln . ' ' . $thn;

    if ($cetak_hari) {
        $hari_ini = date('l', strtotime($tanggal));
        return $hari[$hari_ini] . ', ' . $text;
    }

    return $text;
}

$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01');
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan_filter'] ?? '';
$pemeriksaan_filter = $_GET['pemeriksaan_filter'] ?? 'fisik';
$nama_perusahaan = '';
$tanggal_registrasi = null;

$result = null;
if (!empty($perusahaan_filter)) {
    $stmt = $koneksi->prepare("SELECT nama_perusahaan FROM perusahaan WHERE kode_perusahaan = ?");
    if ($stmt) {
        $stmt->bind_param("s", $perusahaan_filter);
        if (!$stmt->execute()) {
            error_log("Error executing perusahaan query: " . $stmt->error);
        } else {
            $stmt->bind_result($nama_perusahaan);
            $stmt->fetch();
        }
        $stmt->close();
    } else {
        error_log("Error preparing perusahaan query: " . $koneksi->error);
    }

    $result = getPasienByPemeriksaan($koneksi, $tanggal_mulai, $tanggal_selesai, $perusahaan_filter, $pemeriksaan_filter);
    
    // Get the actual registration date from the first record
    if ($result && $result->num_rows > 0) {
        $result->data_seek(0);
        $first_row = $result->fetch_assoc();
        $tanggal_registrasi = $first_row['tanggal'];
        $result->data_seek(0); // Reset pointer
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Hadir</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 20mm;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
        }

        .form-header table {
            width: 100%;
            border: 2px solid black;
            border-collapse: collapse;
        }

        .form-header td {
            vertical-align: top;
            padding: 4px;
        }

        .form-header img {
            height: 50px;
        }

        .form-header .header-right table {
            font-size: 11px;
            border-collapse: collapse;
            width: 100%;
        }

        .form-header .header-right td {
            border: 1px solid black;
            padding: 3px;
        }

        .info-kegiatan {
            margin-top: 10px;
            font-size: 13px;
        }

        .info-kegiatan td {
            padding: 4px 0;
        }

        table.daftar-hadir {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            font-size: 12px;
        }

        table.daftar-hadir th {
            background-color: #b0b0b0 !important;
            color: white !important;
            text-align: center;
            border: 1px solid #000;
            padding: 8px;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        table.daftar-hadir td {
            border: 1px solid #000;
            padding: 6px;
        }

        .signature-cell {
            height: 30px;
        }

        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            a[href]:after {
                content: none !important;
            }

            @page {
                margin: 20mm;
            }
        }
    </style>
</head>
<body>
    <div class="form-header">
        <table>
            <tr>
                <td style="width: 20%; text-align: center; border-right: 2px solid black;">
                    <img src="../images/bmmc.png" alt="Logo"><br>
                    <strong style="font-size: 12px;">Bhina Migas<br>Medical Center</strong>
                </td>
                <td style="width: 40%; text-align: center; border-right: 2px solid black;">
                    <div style="padding: 10px 0;">
                        <strong style="font-size: 16px;">FORM</strong><br>
                        <strong style="font-size: 16px;">DAFTAR HADIR</strong>
                    </div>
                </td>
                <td class="header-right" style="width: 40%;">
                    <table>
                        <tr><td>Nomor</td><td>: BMMC/FORM-01/MCU/01/7/2025</td></tr>
                        <tr><td>Revisi</td><td>: 00</td></tr>
                        <tr><td>Tgl Efektif</td><td>: 1 Juli 2025</td></tr>
                        <tr><td>Hal</td><td>: 1 / 1</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-kegiatan">
        <tr>
            <td style="width: 25%;">Hari, Tanggal</td>
            <td>: <?= $tanggal_registrasi ? tanggal_indo($tanggal_registrasi, true) : tanggal_indo($tanggal_mulai, true) ?></td>
        </tr>
        <tr>
            <td>Kegiatan</td>
            <td>: Medical Check Up - <?= isset($jenis_pemeriksaan[$pemeriksaan_filter]) ? strtoupper($jenis_pemeriksaan[$pemeriksaan_filter]) : strtoupper($pemeriksaan_filter) ?></td>
        </tr>
        <tr>
            <td>Ruang/Tempat</td>
            <td>: Gedung MCU Bhina Migas</td>
        </tr>
    </table>

    <table class="daftar-hadir">
        <thead>
            <tr>
                <th width="5%">No</th>
                <th width="15%">No. RM</th>
                <th width="30%">Nama</th>
                <th width="10%">JK</th>
                <th width="20%">Departemen</th>
                <th width="20%">Tanda Tangan</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result && $result->num_rows > 0): ?>
                <?php $no = 1; ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td style="text-align: center;"><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                        <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                        <td style="text-align: center;"><?= $row['jk'] == 'L' ? 'L' : 'P' ?></td>
                        <td><?= htmlspecialchars($nama_perusahaan) ?></td>
                        <td class="signature-cell"></td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="6" style="text-align:center; padding:20px;">Tidak ada data</td></tr>
            <?php endif; ?>

            <?php for ($i = 0; $i < 5; $i++): ?>
                <tr>
                    <td>&nbsp;</td><td></td><td></td><td></td><td></td><td class="signature-cell"></td>
                </tr>
            <?php endfor; ?>
        </tbody>
    </table>

    <script>
        window.onload = function () {
            window.print();
        };
        
        window.onafterprint = function() {
            setTimeout(function() {
                window.close();
            }, 500);
        };
    </script>
</body>
</html>
<?php 
if ($koneksi) {
    $koneksi->close();
}
?>
