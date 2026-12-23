<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        // Get treadmill record with patient and company information
        $query = "SELECT t.*, p.nm_pasien, p.no_ktp, p.jk, p.tmp_lahir, p.tgl_lahir,
                         IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                         r.tanggal as tanggal_registrasi
                  FROM treadmill t 
                  JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
                  JOIN registrasi_mcu r ON t.registrasi_mcu_id = r.id
                  LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                  WHERE t.id = ?";
        
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row) {
            // Calculate age from birth date
            $age = '';
            if (!empty($row['tgl_lahir'])) {
                $birthDate = new DateTime($row['tgl_lahir']);
                $today = new DateTime();
                $age = $today->diff($birthDate)->y;
            }
            
            echo '
            <input type="hidden" id="detailRegistrasiId" value="' . $row['registrasi_mcu_id'] . '">
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h6 class="m-0 font-weight-bold">Data Pasien</h6>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm">
                                <tr>
                                    <th width="40%">No. Rekam Medis</th>
                                    <td>' . htmlspecialchars($row['no_rkm_medis']) . '</td>
                                </tr>
                                <tr>
                                    <th>Nama Pasien</th>
                                    <td>' . htmlspecialchars($row['nm_pasien']) . '</td>
                                </tr>
                                <tr>
                                    <th>No. KTP</th>
                                    <td>' . htmlspecialchars($row['no_ktp'] ?? '-') . '</td>
                                </tr>
                                <tr>
                                    <th>Jenis Kelamin</th>
                                    <td>' . ($row['jk'] == 'L' ? 'Laki-laki' : 'Perempuan') . '</td>
                                </tr>
                                <tr>
                                    <th>Usia</th>
                                    <td>' . $age . ' tahun</td>
                                </tr>
                                <tr>
                                    <th>Tempat/Tgl Lahir</th>
                                    <td>' . htmlspecialchars($row['tmp_lahir'] ?? '-') . ' / ' . 
                                        (!empty($row['tgl_lahir']) ? date('d-m-Y', strtotime($row['tgl_lahir'])) : '-') . '</td>
                                </tr>
                                <tr>
                                    <th>Perusahaan</th>
                                    <td>' . htmlspecialchars($row['perusahaan']) . '</td>
                                </tr>
                                <tr>
                                    <th>Tanggal Registrasi</th>
                                    <td>' . (!empty($row['tanggal_registrasi']) ? date('d-m-Y', strtotime($row['tanggal_registrasi'])) : '-') . '</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h6 class="m-0 font-weight-bold">Data Pemeriksaan</h6>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm">
                                <tr>
                                    <th width="40%">Tanggal Pemeriksaan</th>
                                    <td>' . date('d-m-Y', strtotime($row['tanggal_periksa'])) . '</td>
                                </tr>
                                <tr>
                                    <th>Total Duration</th>
                                    <td>' . htmlspecialchars($row['total_duration']) . '</td>
                                </tr>
                                <tr>
                                    <th>METS</th>
                                    <td>' . number_format($row['mets'], 2) . '</td>
                                </tr>
                                <tr>
                                    <th>HR Peak</th>
                                    <td>' . htmlspecialchars($row['hr_peak']) . ' bpm</td>
                                </tr>
                                <tr>
                                    <th>Reference ECG</th>
                                    <td>' . htmlspecialchars($row['reference_ecg']) . '</td>
                                </tr>
                                <tr>
                                    <th>Fitness Classification</th>
                                    <td>' . htmlspecialchars($row['fitness_classification']) . '</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-info text-white">
                            <h6 class="m-0 font-weight-bold">Response Parameters</h6>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm">
                                <tr>
                                    <th width="40%">Functional Capacity</th>
                                    <td>' . htmlspecialchars($row['functional_capacity']) . '</td>
                                </tr>
                                <tr>
                                    <th>HR Response</th>
                                    <td>' . htmlspecialchars($row['hr_response']) . '</td>
                                </tr>
                                <tr>
                                    <th>BP Response</th>
                                    <td>' . htmlspecialchars($row['bp_response']) . '</td>
                                </tr>
                                <tr>
                                    <th>HR Recovery</th>
                                    <td>' . htmlspecialchars($row['hr_recovery']) . '</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-info text-white">
                            <h6 class="m-0 font-weight-bold">Exercise Findings</h6>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm">
                                <tr>
                                    <th width="40%">Chest Pain</th>
                                    <td>';
            
            // Display chest pain with proper label
            $chest_pain_labels = [
                'none' => 'None',
                'non-anginal' => 'Non-anginal',
                'typical angina' => 'Typical angina',
                'atypical angina' => 'Atypical angina'
            ];
            echo $chest_pain_labels[$row['chest_pain']] ?? htmlspecialchars($row['chest_pain']);
            
            echo '</td>
                                </tr>
                                <tr>
                                    <th>Arrhythmia</th>
                                    <td>';
            
            // Display arrhythmia with proper label
            $arrhythmia_labels = [
                'none' => 'None',
                'PVC' => 'PVC',
                'PAC' => 'PAC',
                'AF' => 'Atrial Fibrillation',
                'other' => 'Other'
            ];
            echo $arrhythmia_labels[$row['arrhythmia']] ?? htmlspecialchars($row['arrhythmia']);
            
            echo '</td>
                                </tr>
                                <tr>
                                    <th>ST Changes</th>
                                    <td>';
            
            // Display ST changes with proper label
            $st_changes_labels = [
                'none' => 'None',
                'depression' => 'ST Depression',
                'elevation' => 'ST Elevation'
            ];
            echo $st_changes_labels[$row['st_changes']] ?? htmlspecialchars($row['st_changes']);
            
            echo '</td>
                                </tr>';
            
            // Show ST Changes description if it exists
            if (!empty($row['st_changes_description'])) {
                echo '<tr>
                                    <th>Keterangan ST Changes</th>
                                    <td>' . htmlspecialchars($row['st_changes_description']) . '</td>
                                </tr>';
            }
            
            echo '
                                <tr>
                                    <th>Duke Score</th>
                                    <td>' . htmlspecialchars($row['duke_score']) . '</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h6 class="m-0 font-weight-bold">Impression & Conclusion</h6>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="font-weight-bold">Overall Impression:</label>
                        <p class="border p-3 rounded bg-light">' . nl2br(htmlspecialchars($row['impression'])) . '</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="font-weight-bold">Recommendation:</label>
                        <p class="border p-3 rounded bg-light">' . nl2br(htmlspecialchars($row['recommendation'] ?? '')) . '</p>
                    </div>
                </div>
            </div>';
        } else {
            echo '<div class="alert alert-danger">Data treadmill tidak ditemukan</div>';
        }
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
