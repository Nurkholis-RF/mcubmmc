<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';
require_once __DIR__ . '/../includes/napfa_scoring.php';

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    try {
        $sql = "SELECT n.*, p.nm_pasien, p.tgl_lahir, p.umur, p.jk,
                       IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                       d.nik as dokter_nik, d.nama as nama_dokter, d.sip
                FROM napfa_results n
                JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
                LEFT JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
                LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                LEFT JOIN dokter d ON n.dokter_pemeriksa = d.nik
                WHERE n.id = $id";
        
        $result = $koneksi->query($sql);
        
        if ($result && $result->num_rows > 0) {
            $data = $result->fetch_assoc();
            $napfa_report = napfaBuildReportResults($data);
            $napfa_scores = $napfa_report['scores'];
            $napfa_labels = $napfa_report['labels'];
            
            // Fungsi untuk menghitung umur
            function hitungUmur($tanggal_lahir) {
                $birthDate = new DateTime($tanggal_lahir);
                $today = new DateTime("today");
                $y = $today->diff($birthDate)->y;
                $m = $today->diff($birthDate)->m;
                $d = $today->diff($birthDate)->d;
                return $y . " tahun " . $m . " bulan " . $d . " hari";
            }
            
            $umur = hitungUmur($data['tgl_lahir']);
            
            echo '
            <div class="row">
                <div class="col-md-6">
                    <table class="table table-bordered table-sm">
                        <tr>
                            <th width="40%">No. Rekam Medis</th>
                            <td>' . htmlspecialchars($data['no_rkm_medis']) . '</td>
                        </tr>
                        <tr>
                            <th>Nama Pasien</th>
                            <td>' . htmlspecialchars($data['nm_pasien']) . '</td>
                        </tr>
                        <tr>
                            <th>Jenis Kelamin</th>
                            <td>' . ($data['jk'] == 'L' ? 'Laki-laki' : 'Perempuan') . '</td>
                        </tr>
                        <tr>
                            <th>Umur</th>
                            <td>' . $umur . '</td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <table class="table table-bordered table-sm">
                        <tr>
                            <th width="40%">Perusahaan</th>
                            <td>' . htmlspecialchars($data['perusahaan']) . '</td>
                        </tr>
                        <tr>
                            <th>Tanggal Tes</th>
                            <td>' . date('d-m-Y', strtotime($data['tanggal_test'])) . '</td>
                        </tr>
                        <tr>
                            <th>Dokter Pemeriksa</th>
                            <td>' . htmlspecialchars($data['nama_dokter'] ?? '-') . '</td>
                        </tr>
                        <tr>
                            <th>SIP Dokter</th>
                            <td>' . ($data['sip'] ?? '-') . '</td>
                        </tr>
                        <tr>
                            <th>NIK Dokter</th>
                            <td>' . ($data['dokter_nik'] ?? '-') . '</td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-md-12">
                    <h6 class="font-weight-bold text-primary">Data Antropometri</h6>
                    <table class="table table-bordered table-sm">
                        <thead class="thead-light">
                            <tr>
                                <th>Tinggi Badan (cm)</th>
                                <th>Berat Badan (kg)</th>
                                <th>IMT</th>
                                <th>Lingkar Perut (cm)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>' . number_format($data['tinggi_badan'], 1) . '</td>
                                <td>' . number_format($data['berat_badan'], 1) . '</td>
                                <td>' . number_format($data['imt'], 2) . '</td>
                                <td>' . ($data['lingkar_perut'] ? number_format($data['lingkar_perut'], 1) : '-') . '</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-md-12">
                    <h6 class="font-weight-bold text-primary">Hasil Tes NAPFA</h6>
                    <table class="table table-bordered table-sm">
                        <thead class="thead-light">
                            <tr>
                                <th>Jenis Test</th>
                                <th>Hasil Test</th>
                                <th>Score</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Sit-up</td>
                                <td>' . ($napfa_scores['sit_up'] > 0 ? $data['sit_up'] . ' kali' : 'Tidak dinilai') . '</td>
                                <td>' . ($napfa_scores['sit_up'] ?: '—') . '</td>
                                <td>' . htmlspecialchars($napfa_labels['sit_up']) . '</td>
                            </tr>
                            <tr>
                                <td>Sit & Reach</td>
                                <td>' . ($napfa_scores['sit_reach'] > 0 ? number_format((float)$data['sit_reach'] / 2.54, 1) . ' inchi' : 'Tidak dinilai') . '</td>
                                <td>' . ($napfa_scores['sit_reach'] ?: '—') . '</td>
                                <td>' . htmlspecialchars($napfa_labels['sit_reach']) . '</td>
                            </tr>
                            <tr>
                                <td>Push-up</td>
                                <td>' . ($napfa_scores['push_up'] > 0 ? $data['push_up'] . ' kali' : 'Tidak dinilai') . '</td>
                                <td>' . ($napfa_scores['push_up'] ?: '—') . '</td>
                                <td>' . htmlspecialchars($napfa_labels['push_up']) . '</td>
                            </tr>
                            <tr>
                                <td>Standing Broad Jump</td>
                                <td>' . ($napfa_scores['broad_jump'] > 0 ? number_format($data['broad_jump'], 1) . ' cm' : 'Tidak dinilai') . '</td>
                                <td>' . ($napfa_scores['broad_jump'] ?: '—') . '</td>
                                <td>' . htmlspecialchars($napfa_labels['broad_jump']) . '</td>
                            </tr>
                            <tr>
                                <td>4x10m Shuttle Run</td>
                                <td>' . ($napfa_scores['shuttle_run'] > 0 ? number_format($data['shuttle_run'], 1) . ' detik' : 'Tidak dinilai') . '</td>
                                <td>' . ($napfa_scores['shuttle_run'] ?: '—') . '</td>
                                <td>' . htmlspecialchars($napfa_labels['shuttle_run']) . '</td>
                            </tr>
                            <tr>
                                <td>Rockport 1.609 meter</td>
                                <td>' . ($napfa_scores['rockport'] > 0 ? napfaFormatTime($data['run_walk_time']) . ' (menit:detik)' : 'Tidak dinilai') . '</td>
                                <td>' . ($napfa_scores['rockport'] ?: '—') . '</td>
                                <td>' . htmlspecialchars($napfa_labels['rockport']) . '</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-md-12">
                    <table class="table table-bordered table-sm">
                        <tr class="table-warning">
                            <th width="20%">Total Score</th>
                            <td width="30%"><strong>' . ($napfa_report['complete'] ? $napfa_report['total'] : '—') . '</strong></td>
                            <th width="20%">Kategori</th>
                            <td width="30%">
                                <span class="badge badge-' . 
                                    ($napfa_report['complete'] ? 'success' : 'secondary') . ' font-weight-bold">
                                    ' . htmlspecialchars($napfa_report['category']) . '
                                </span>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-md-12">
                    <small class="text-muted">
                        <i class="fas fa-info-circle mr-1"></i>
                        Data terakhir diupdate: ' . date('d-m-Y H:i:s', strtotime($data['updated_at'])) . '
                    </small>
                </div>
            </div>';
        } else {
            echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
        }
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
