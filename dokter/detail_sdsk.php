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
    $id = intval($_GET['id']);
    
    try {
        $stmt = $koneksi->prepare("
            SELECT s.*, p.nm_pasien, p.no_ktp, p.tgl_lahir,
                   IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                   d.nama as nama_dokter
            FROM sdsk s
            LEFT JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
            LEFT JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
            LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
            LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
            WHERE s.id = ?
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        
        if (!$data) {
            echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
            exit;
        }
        
        // Daftar pertanyaan SDSK
        $questions = [
            1 => "Tujuan tugas-tugas dan pekerjaan saya tidak jelas",
            2 => "Saya mengerjakan tugas/proyek yang tidak perlu",
            3 => "Saya harus membawa pulang pekerjaan agar bisa selesai tepat waktu",
            4 => "Tuntutan mengenai mutu pekerjaan terhadap saya keterlaluan",
            5 => "Saya tidak mempunyai kesempatan memadai untuk maju dalam organisasi",
            6 => "Saya bertanggung jawab untuk pengembangan karyawan lain",
            7 => "Saya tidak jelas kepada siapa harus melapor dan/atau siapa yang melapor ke saya",
            8 => "Saya terjepit di tengah-tengah antara atasan dan bawahan saya",
            9 => "Saya menghabiskan waktu terlalu banyak untuk pertemuan tidak penting",
            10 => "Tugas yang diberikan terlalu sulit/kompleks",
            11 => "Kalau saya ingin naik pangkat, saya harus pindah ke satuan kerja lain",
            12 => "Saya bertanggung jawab membimbing/membantu bawahan menyelesaikan masalahnya",
            13 => "Saya tidak mempunyai wewenang untuk melaksanakan tanggung jawab pekerjaan saya",
            14 => "Jalur perintah formal tidak dipatuhi",
            15 => "Saya bertanggung jawab atas banyak proyek bersamaan yang sulit dikendalikan",
            16 => "Tugas-tugas makin hari makin kompleks",
            17 => "Saya merugikan kemajuan karir saya dengan menetap di organisasi ini",
            18 => "Saya membuat keputusan yang mempengaruhi keselamatan orang lain",
            19 => "Saya tidak sepenuhnya mengerti apa yang diharapkan dari saya",
            20 => "Saya melakukan pekerjaan yang diterima oleh satu orang tapi tidak oleh orang lain",
            21 => "Saya mempunyai pekerjaan lebih banyak daripada yang biasanya bisa dikerjakan sehari",
            22 => "Organisasi mengharapkan saya melebihi kemampuan yang saya miliki",
            23 => "Saya hanya punya sedikit kesempatan untuk berkembang dan belajar hal baru",
            24 => "Tanggung jawab saya lebih mengenai orang daripada barang",
            25 => "Saya tidak mengerti peran pekerjaan saya dalam tujuan organisasi keseluruhan",
            26 => "Saya menerima permintaan yang saling bertentangan dari satu orang/lebih",
            27 => "Saya merasa permintaan yang saling bertentangan dari satu orang/lebih",
            28 => "Saya kurang terlatih/berpengalaman untuk melaksanakan tugas dengan baik",
            29 => "Saya merasa karir saya tidak berkembang",
            30 => "Saya bertanggung jawab atas masa depan (karir) orang lain",
        ];
        
        ?>
        
        <style>
        .detail-section {
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #007bff;
        }
        .detail-section h6 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-weight: 600;
        }
        .detail-row {
            display: flex;
            margin-bottom: 8px;
            padding: 5px 0;
        }
        .detail-label {
            font-weight: 600;
            min-width: 200px;
            color: #495057;
        }
        .detail-value {
            color: #2c3e50;
            flex: 1;
        }
        .question-detail {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            border-bottom: 1px solid #e3e6f0;
            background: white;
        }
        .question-detail:nth-child(odd) {
            background: #fdfdfe;
        }
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #2c3e50;
            margin-right: 20px;
        }
        .answer-value {
            min-width: 60px;
            text-align: center;
            font-weight: 600;
            color: #007bff;
            background: #e3f2fd;
            padding: 5px 10px;
            border-radius: 20px;
        }
        .score-card {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .score-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #f1f1f1;
        }
        .score-row:last-child {
            border-bottom: none;
        }
        .score-category {
            font-weight: 500;
            color: #495057;
        }
        .score-value {
            font-weight: 600;
            color: #2c3e50;
        }
        .score-badge {
            font-size: 0.85rem;
            padding: 4px 8px;
        }
        .total-score {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            margin-top: 15px;
        }
        .total-score-value {
            font-size: 2rem;
            font-weight: 700;
            margin: 10px 0;
        }
        </style>

        <div class="detail-section">
            <h6><i class="fas fa-user mr-2"></i>Data Pasien</h6>
            <div class="detail-row">
                <span class="detail-label">No. Rekam Medis:</span>
                <span class="detail-value"><?= htmlspecialchars($data['no_rkm_medis']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Nama Pasien:</span>
                <span class="detail-value"><?= htmlspecialchars($data['nm_pasien']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Tanggal Lahir:</span>
                <span class="detail-value"><?= !empty($data['tgl_lahir']) ? date('d-m-Y', strtotime($data['tgl_lahir'])) : '-' ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Umur:</span>
                <span class="detail-value"><?= htmlspecialchars($data['umur']) ?> tahun</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Jenis Kelamin:</span>
                <span class="detail-value"><?= htmlspecialchars($data['jenis_kelamin']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Perusahaan:</span>
                <span class="detail-value"><?= htmlspecialchars($data['perusahaan']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Dokter Pemeriksa:</span>
                <span class="detail-value"><?= htmlspecialchars($data['nama_dokter'] ?? '-') ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Tanggal Survei:</span>
                <span class="detail-value"><?= date('d-m-Y', strtotime($data['tanggal_survei'])) ?></span>
            </div>
        </div>

        <div class="detail-section">
            <h6><i class="fas fa-clipboard-list mr-2"></i>Jawaban Survei</h6>
            <div style="max-height: 400px; overflow-y: auto;">
                <?php foreach ($questions as $i => $question): ?>
                    <div class="question-detail">
                        <div class="question-text">
                            <strong>Q<?= $i ?>:</strong> <?= htmlspecialchars($question) ?>
                        </div>
                        <div class="answer-value">
                            <?= $data["q$i"] ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="detail-section">
            <h6><i class="fas fa-chart-bar mr-2"></i>Hasil Analisis</h6>
            
            <div class="score-card">
                <div class="score-row">
                    <span class="score-category">Ketaksaan Peran (TP):</span>
                    <div>
                        <span class="score-value"><?= $data['skor_TP'] ?></span>
                        <span class="badge badge-<?= $data['kategori_TP'] === 'Ringan' ? 'success' : ($data['kategori_TP'] === 'Sedang' ? 'warning' : 'danger') ?> score-badge ml-2">
                            <?= $data['kategori_TP'] ?>
                        </span>
                    </div>
                </div>
                <div class="score-row">
                    <span class="score-category">Konflik Peran (KP):</span>
                    <div>
                        <span class="score-value"><?= $data['skor_KP'] ?></span>
                        <span class="badge badge-<?= $data['kategori_KP'] === 'Ringan' ? 'success' : ($data['kategori_KP'] === 'Sedang' ? 'warning' : 'danger') ?> score-badge ml-2">
                            <?= $data['kategori_KP'] ?>
                        </span>
                    </div>
                </div>
                <div class="score-row">
                    <span class="score-category">Beban Berlebihan Kuantitatif (BBKuan):</span>
                    <div>
                        <span class="score-value"><?= $data['skor_BBKuan'] ?></span>
                        <span class="badge badge-<?= $data['kategori_BBKuan'] === 'Ringan' ? 'success' : ($data['kategori_BBKuan'] === 'Sedang' ? 'warning' : 'danger') ?> score-badge ml-2">
                            <?= $data['kategori_BBKuan'] ?>
                        </span>
                    </div>
                </div>
                <div class="score-row">
                    <span class="score-category">Beban Berlebihan Kualitatif (BBKual):</span>
                    <div>
                        <span class="score-value"><?= $data['skor_BBKual'] ?></span>
                        <span class="badge badge-<?= $data['kategori_BBKual'] === 'Ringan' ? 'success' : ($data['kategori_BBKual'] === 'Sedang' ? 'warning' : 'danger') ?> score-badge ml-2">
                            <?= $data['kategori_BBKual'] ?>
                        </span>
                    </div>
                </div>
                <div class="score-row">
                    <span class="score-category">Pengembangan Karir (PK):</span>
                    <div>
                        <span class="score-value"><?= $data['skor_PK'] ?></span>
                        <span class="badge badge-<?= $data['kategori_PK'] === 'Ringan' ? 'success' : ($data['kategori_PK'] === 'Sedang' ? 'warning' : 'danger') ?> score-badge ml-2">
                            <?= $data['kategori_PK'] ?>
                        </span>
                    </div>
                </div>
                <div class="score-row">
                    <span class="score-category">Tanggung Jawab terhadap Orang Lain (TJO):</span>
                    <div>
                        <span class="score-value"><?= $data['skor_TJO'] ?></span>
                        <span class="badge badge-<?= $data['kategori_TJO'] === 'Ringan' ? 'success' : ($data['kategori_TJO'] === 'Sedang' ? 'warning' : 'danger') ?> score-badge ml-2">
                            <?= $data['kategori_TJO'] ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <div class="total-score">
                <div>Total Skor Keseluruhan</div>
                <div class="total-score-value"><?= $data['total_score'] ?></div>
                <div>dari 210 poin maksimal</div>
            </div>
        </div>

        <?php
        
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
