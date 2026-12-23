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

        // Get list of doctors
        $dokter_list = [];
        $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
        if ($result_dokter) {
            while ($row = $result_dokter->fetch_assoc()) {
                $dokter_list[] = $row;
            }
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
        .edit-section {
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #ffc107;
        }
        .edit-section h6 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-weight: 600;
        }
        .question-edit {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-bottom: 1px solid #e3e6f0;
            background: white;
            transition: background-color 0.2s;
        }
        .question-edit:hover {
            background-color: #f8f9fa;
        }
        .question-edit:nth-child(odd) {
            background: #fdfdfe;
        }
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #2c3e50;
            margin-right: 20px;
        }
        .radio-options {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .radio-option {
            display: flex;
            flex-direction: column;
            align-items: center;
            min-width: 40px;
        }
        .radio-option input[type="radio"] {
            margin: 0;
        }
        .radio-option label {
            margin: 0;
            font-size: 0.85rem;
            color: #6c757d;
            cursor: pointer;
        }
        .preview-edit {
            margin-top: 20px;
            padding: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 10px;
            color: white;
        }
        .preview-table {
            width: 100%;
            margin-top: 10px;
            background: rgba(255,255,255,0.95);
            border-radius: 8px;
            overflow: hidden;
        }
        .preview-table th {
            background-color: #4a5568;
            color: white;
            font-weight: 600;
            padding: 12px 15px;
        }
        .preview-table td {
            padding: 10px 15px;
            border-bottom: 1px solid #e3e6f0;
        }
        </style>

        <input type="hidden" name="edit_id" value="<?= $data['id'] ?>">

        <div class="edit-section">
            <h6><i class="fas fa-user-edit mr-2"></i>Data Pasien</h6>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="font-weight-bold">No. Rekam Medis</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly style="background-color: #e9ecef;">
                    <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="font-weight-bold">Nama Pasien</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($data['nm_pasien']) ?>" readonly style="background-color: #e9ecef;">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="font-weight-bold">Tanggal Lahir</label>
                    <input type="date" class="form-control" name="tanggal_lahir" value="<?= !empty($data['tgl_lahir']) ? date('Y-m-d', strtotime($data['tgl_lahir'])) : '' ?>" readonly style="background-color: #e9ecef;">
                </div>
            </div>
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="font-weight-bold">Jenis Kelamin</label>
                    <input type="text" class="form-control" name="jenis_kelamin" value="<?= htmlspecialchars($data['jenis_kelamin']) ?>" readonly style="background-color: #e9ecef;">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="font-weight-bold">Tanggal Survei</label>
                    <input type="date" name="tanggal_survei" class="form-control" value="<?= date('Y-m-d', strtotime($data['tanggal_survei'])) ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="font-weight-bold">Dokter Pemeriksa</label>
                    <select name="dokter_pemeriksa" class="form-control" required>
                        <option value="">-- Pilih Dokter --</option>
                        <?php foreach ($dokter_list as $dokter): ?>
                        <option value="<?= htmlspecialchars($dokter['nik']) ?>" <?= $data['dokter_pemeriksa'] == $dokter['nik'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="edit-section">
            <h6><i class="fas fa-edit mr-2"></i>Edit Jawaban Survei</h6>
            <div style="max-height: 400px; overflow-y: auto;">
                <?php foreach ($questions as $i => $question): ?>
                    <div class="question-edit">
                        <div class="question-text">
                            <strong>Q<?= $i ?>:</strong> <?= htmlspecialchars($question) ?>
                        </div>
                        <div class="radio-options">
                            <?php for ($score = 1; $score <= 7; $score++): ?>
                                <div class="radio-option">
                                    <input type="radio" name="q<?= $i ?>" value="<?= $score ?>" required 
                                           <?= $data["q$i"] == $score ? 'checked' : '' ?> id="edit_q<?= $i ?>_<?= $score ?>">
                                    <label for="edit_q<?= $i ?>_<?= $score ?>"><?= $score ?></label>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Preview Section untuk Edit -->
        <div class="preview-edit">
            <h5 class="text-white"><i class="fas fa-chart-bar mr-2"></i>Preview Nilai (Update Real-time)</h5>
            <table class="table table-bordered preview-table">
                <thead>
                    <tr>
                        <th>Kategori Stress</th>
                        <th>Jumlah</th>
                        <th>Kesimpulan</th>
                    </tr>
                </thead>
                <tbody id="editPreviewTableBody">
                    <!-- Data akan diisi oleh JavaScript -->
                </tbody>
                <tfoot>
                    <tr>
                        <th>Total Skor</th>
                        <th colspan="2" id="editPreviewTotalScore" class="text-center font-weight-bold"><?= $data['total_score'] ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <script>
        // Fungsi untuk menghitung kategori
        function hitungKategoriEdit(skor) {
            if (skor <= 9) return "Ringan";
            else if (skor <= 24) return "Sedang";
            else return "Berat";
        }

        // Fungsi untuk menghitung dan menampilkan preview di modal edit
        function hitungDanTampilkanPreviewEdit() {
            // Hitung skor untuk setiap kategori
            const TP = parseInt($('#editModal input[name="q1"]:checked').val()) + 
                      parseInt($('#editModal input[name="q7"]:checked').val()) + 
                      parseInt($('#editModal input[name="q13"]:checked').val()) + 
                      parseInt($('#editModal input[name="q19"]:checked').val()) + 
                      parseInt($('#editModal input[name="q25"]:checked').val());
            
            const KP = parseInt($('#editModal input[name="q2"]:checked').val()) + 
                      parseInt($('#editModal input[name="q8"]:checked').val()) + 
                      parseInt($('#editModal input[name="q14"]:checked').val()) + 
                      parseInt($('#editModal input[name="q20"]:checked').val()) + 
                      parseInt($('#editModal input[name="q26"]:checked').val());
            
            const BBKuan = parseInt($('#editModal input[name="q3"]:checked').val()) + 
                          parseInt($('#editModal input[name="q9"]:checked').val()) + 
                          parseInt($('#editModal input[name="q15"]:checked').val()) + 
                          parseInt($('#editModal input[name="q21"]:checked').val()) + 
                          parseInt($('#editModal input[name="q27"]:checked').val());
            
            const BBKual = parseInt($('#editModal input[name="q4"]:checked').val()) + 
                          parseInt($('#editModal input[name="q10"]:checked').val()) + 
                          parseInt($('#editModal input[name="q16"]:checked').val()) + 
                          parseInt($('#editModal input[name="q22"]:checked').val()) + 
                          parseInt($('#editModal input[name="q28"]:checked').val());
            
            const PK = parseInt($('#editModal input[name="q5"]:checked').val()) + 
                      parseInt($('#editModal input[name="q11"]:checked').val()) + 
                      parseInt($('#editModal input[name="q17"]:checked').val()) + 
                      parseInt($('#editModal input[name="q23"]:checked').val()) + 
                      parseInt($('#editModal input[name="q29"]:checked').val());
            
            const TJO = parseInt($('#editModal input[name="q6"]:checked').val()) + 
                       parseInt($('#editModal input[name="q12"]:checked').val()) + 
                       parseInt($('#editModal input[name="q18"]:checked').val()) + 
                       parseInt($('#editModal input[name="q24"]:checked').val()) + 
                       parseInt($('#editModal input[name="q30"]:checked').val());
            
            const totalScore = TP + KP + BBKuan + BBKual + PK + TJO;
            
            // Update tabel preview
            const previewData = [
                { kategori: 'Ketaksaan Peran (TP)', skor: TP },
                { kategori: 'Konflik Peran (KP)', skor: KP },
                { kategori: 'Beban Berlebihan Kuantitatif (BBKuan)', skor: BBKuan },
                { kategori: 'Beban Berlebihan Kualitatif (BBKual)', skor: BBKual },
                { kategori: 'Pengembangan Karir (PK)', skor: PK },
                { kategori: 'Tanggung jawab terhadap orang lain (TJO)', skor: TJO }
            ];
            
            let tableBody = '';
            previewData.forEach(item => {
                const kategori = hitungKategoriEdit(item.skor);
                const kesimpulan = `Derajat stress ${kategori.toLowerCase()}`;
                tableBody += `
                    <tr>
                        <td>${item.kategori}</td>
                        <td class="text-center font-weight-bold">${item.skor}</td>
                        <td class="text-center">
                            <span class="badge ${kategori === 'Ringan' ? 'badge-success' : kategori === 'Sedang' ? 'badge-warning' : 'badge-danger'}">
                                ${kesimpulan}
                            </span>
                        </td>
                    </tr>
                `;
            });
            
            $('#editPreviewTableBody').html(tableBody);
            $('#editPreviewTotalScore').text(totalScore);
        }

        // Update preview ketika nilai radio button berubah di modal edit
        $(document).on('change', '#editModal input[type="radio"]', function() {
            hitungDanTampilkanPreviewEdit();
        });

        // Hitung preview pertama kali saat modal edit dimuat
        $(document).ready(function() {
            hitungDanTampilkanPreviewEdit();
        });
        </script>

        <?php
        
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
