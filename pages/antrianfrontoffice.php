<?php
// TAMBAHKAN INI DI AWAL UNTUK DEBUG
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('../conf/conf_antrian.php');

date_default_timezone_set("Asia/Jakarta");
$tanggal = date("Y-m-d");
$jamNow = date("H:i:s");

// Sesuaikan dengan jenis loket dari kode Java - Pendaftaran di posisi pertama
$typeMap = [
    'Loket' => 'A',
    'CS' => 'B',
    'Kasir' => 'C'
];

// AJAX handler for real-time updates
if (isset($_GET['ajax']) && $_GET['ajax'] == 'getQueueStatus') {
    header('Content-Type: application/json');
    $queueStatus = [];

    foreach ($typeMap as $type => $prefix) {
        // Get current called number - menggunakan status 'Dipanggil' atau 'Panggilan Ulang' atau end_time != '00:00:00'
        $currentQuery = "SELECT noantrian, start_time, status FROM antrian_loket
        WHERE type='$type' AND postdate='$tanggal' AND (status='Dipanggil' OR status='Panggilan Ulang' OR end_time != '00:00:00')
        ORDER BY start_time DESC LIMIT 1";
        $currentResult = mysqli_fetch_array(bukaquery_antrian($currentQuery));
        $currentNumber = $currentResult ? $currentResult['noantrian'] : null;
        $currentStatus = $currentResult ? $currentResult['status'] : null;

        // Get next number - menggunakan status 'Menunggu' dan end_time = '00:00:00'
        $nextQuery = "SELECT noantrian FROM antrian_loket
        WHERE type='$type' AND postdate='$tanggal' AND status='Menunggu' AND end_time='00:00:00'
        ORDER BY start_time ASC LIMIT 1";
        $nextResult = mysqli_fetch_array(bukaquery_antrian($nextQuery));
        $nextNumber = $nextResult ? $nextResult['noantrian'] : null;

        // Get remaining queue count (status='Menunggu' dan end_time='00:00:00')
        $remainingQuery = "SELECT COUNT(*) as count FROM antrian_loket
        WHERE type='$type' AND postdate='$tanggal' AND status='Menunggu' AND end_time='00:00:00'";
        $remainingResult = mysqli_fetch_array(bukaquery_antrian($remainingQuery));
        $remainingCount = $remainingResult ? $remainingResult['count'] : 0;

        $queueStatus[$type] = [
            'current' => $currentNumber,
            'currentStatus' => $currentStatus,
            'next' => $nextNumber,
            'prefix' => $prefix,
            'remaining' => $remainingCount
        ];
    }

    echo json_encode($queueStatus);
    exit;
}

// Update call status - tombol panggil pertama
if (isset($_GET['play']) && isset($_GET['type']) && isset($_GET['no'])) {
    $type = $_GET['type'];
    $no = $_GET['no'];

    // Update status menjadi 'Dipanggil' dan set end_time
    bukaquery_antrian("UPDATE antrian_loket SET status='Dipanggil', end_time='$jamNow' WHERE type='$type' AND noantrian='$no' AND postdate='$tanggal'");

    // Return JSON for AJAX requests
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'action' => 'play', 'type' => $type, 'no' => $no]);
        exit;
    }

    echo "<script>
    window.onload = function() {
    panggilAntrianFO('$type', '$no');
    };
    </script>";
}

// Update recall status - tombol ulangi
if (isset($_GET['recall']) && isset($_GET['type']) && isset($_GET['no'])) {
    $type = $_GET['type'];
    $no = $_GET['no'];

    // Update status menjadi 'Panggilan Ulang' dan update end_time
    bukaquery_antrian("UPDATE antrian_loket SET status='Panggilan Ulang', end_time='$jamNow' WHERE type='$type' AND noantrian='$no' AND postdate='$tanggal'");

    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'action' => 'recall',
            'type' => $type,
            'no' => $no
        ]);
        exit;
    }

    header("Location: antrianfrontoffice.php");
    exit;
}

// Move to next queue
if (isset($_GET['next']) && isset($_GET['type'])) {
    $type = $_GET['type'];
    $kd = getOne_antrian("SELECT kd FROM antrian_loket WHERE type='$type' AND postdate='$tanggal' AND status='Menunggu' AND end_time='00:00:00' ORDER BY start_time ASC LIMIT 1");
    if (!empty($kd)) {
        // Update status menjadi 'Dipanggil' dan set end_time
        bukaquery_antrian("UPDATE antrian_loket SET status='Dipanggil', end_time='$jamNow' WHERE kd='$kd'");
    }

    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'action' => 'next', 'type' => $type]);
        exit;
    }

    header("Location: antrianfrontoffice.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<?php 
// AMBIL DATA SETTING DARI DATABASE ANTRIAN
$setting = mysqli_fetch_array(bukaquery_antrian("SELECT nama_instansi, alamat_instansi, kabupaten, propinsi, kontak, email, logo FROM setting LIMIT 1")); 
?>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemanggil Antrian Front Office</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056a6;
            --light-blue: #0078d4;
            --primary-green: #00a651;
            --light-green: #00c853;
            --white: #ffffff;
            --light-gray: #f5f5f5;
            --gray: #e0e0e0;
            --dark-gray: #757575;
            --text: #212121;
            --card-shadow: 0 4px 12px rgba(0, 86, 166, 0.1);
            --hover-shadow: 0 6px 18px rgba(0, 86, 166, 0.15);
            --transition: all 0.3s ease;
            --info-blue: #e3f2fd;
            --info-blue-border: #2196f3;
            --recall-orange: #ff9800;
            --recall-dark: #f57c00;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', 'Poppins', sans-serif;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-green));
            min-height: 100vh;
            padding: clamp(10px, 2vh, 15px);
            color: var(--text);
            overflow-x: hidden;
        }

        .container {
            max-width: 100%;
            margin: 0 auto;
            height: calc(100vh - clamp(20px, 4vh, 30px));
            display: flex;
            flex-direction: column;
        }

        .header {
            background: var(--white);
            padding: clamp(15px, 3vh, 20px);
            border-radius: 12px;
            margin-bottom: clamp(15px, 3vh, 20px);
            box-shadow: var(--card-shadow);
            text-align: center;
            border: 1px solid var(--gray);
            position: relative;
        }

        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, var(--primary-blue), var(--primary-green));
        }

        .header h1 {
            color: var(--primary-blue);
            font-size: clamp(1.5rem, 4vw, 2.2rem);
            font-weight: 700;
            margin-bottom: clamp(6px, 1.5vh, 8px);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(8px, 2vw, 12px);
            flex-wrap: wrap;
        }

        .header .hospital-name {
            color: var(--primary-green);
            font-size: clamp(1rem, 3vw, 1.3rem);
            font-weight: 600;
            margin-bottom: clamp(8px, 2vh, 12px);
        }

        .header .date {
            color: var(--dark-gray);
            font-size: clamp(0.9rem, 2.5vw, 1.1rem);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(6px, 1.5vw, 8px);
        }

        .main-content {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: clamp(15px, 3vw, 20px);
            flex: 1;
            overflow: hidden;
        }

        .queue-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: clamp(15px, 3vw, 20px);
            overflow-y: auto;
            padding-right: 5px;
        }

        .queue-section::-webkit-scrollbar {
            width: 6px;
        }

        .queue-section::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 3px;
        }

        .queue-section::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 3px;
        }

        .queue-card {
            background: var(--white);
            border-radius: 12px;
            padding: clamp(15px, 3vh, 20px);
            box-shadow: var(--card-shadow);
            border: 1px solid var(--gray);
            transition: var(--transition);
            position: relative;
            display: flex;
            flex-direction: column;
            min-height: clamp(280px, 40vh, 320px);
        }

        .queue-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--primary-green));
        }

        .queue-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--hover-shadow);
        }

        .queue-header {
            display: flex;
            align-items: center;
            margin-bottom: clamp(15px, 3vh, 20px);
            padding-bottom: clamp(10px, 2vh, 12px);
            border-bottom: 2px solid var(--light-gray);
        }

        .queue-header h3 {
            color: var(--primary-blue);
            font-size: clamp(1.1rem, 3vw, 1.4rem);
            font-weight: 600;
            margin-left: clamp(8px, 2vw, 12px);
        }

        .queue-icon {
            width: clamp(40px, 8vw, 50px);
            height: clamp(40px, 8vw, 50px);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: clamp(1.2rem, 3vw, 1.6rem);
            color: white;
            box-shadow: 0 3px 8px rgba(0, 0, 0, 0.1);
        }

        .queue-icon.loket {
            background: linear-gradient(45deg, var(--primary-green), var(--light-green));
        }

        .queue-icon.cs {
            background: linear-gradient(45deg, var(--primary-blue), var(--light-blue));
        }

        .queue-icon.kasir {
            background: linear-gradient(45deg, #ff9800, #ff5722);
        }

        .queue-numbers {
            margin-bottom: clamp(15px, 3vh, 20px);
            flex: 1;
        }

        .number-display {
            display: flex;
            justify-content: space-between;
            margin-bottom: clamp(12px, 2vh, 15px);
            gap: clamp(8px, 2vw, 12px);
        }

        .number-item {
            text-align: center;
            flex: 1;
            padding: clamp(12px, 2vh, 18px) clamp(8px, 2vw, 12px);
            border-radius: 10px;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .current-number {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: white;
        }

        .current-number.recall {
            background: linear-gradient(135deg, var(--recall-orange), var(--recall-dark));
        }

        .next-number {
            background: linear-gradient(135deg, var(--primary-green), var(--light-green));
            color: white;
        }

        .number-item h4 {
            font-size: clamp(0.75rem, 2vw, 0.85rem);
            margin-bottom: clamp(4px, 1vh, 6px);
            opacity: 0.9;
            font-weight: 500;
        }

        .number-item .number {
            font-size: clamp(1.5rem, 4vw, 2em);
            font-weight: bold;
            position: relative;
            z-index: 1;
        }

        .status-badge {
            position: absolute;
            top: 5px;
            right: 5px;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            font-size: clamp(0.6rem, 1.5vw, 0.7rem);
            padding: 2px 6px;
            border-radius: 10px;
            font-weight: 600;
        }

        .control-buttons {
            display: flex;
            justify-content: space-between;
            gap: clamp(8px, 2vw, 10px);
            margin-top: auto;
        }

        .btn {
            flex: 1;
            padding: clamp(10px, 2vh, 12px) clamp(8px, 2vw, 14px);
            border: none;
            border-radius: 8px;
            font-size: clamp(0.75rem, 2vw, 13px);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(4px, 1vw, 6px);
            color: white;
            position: relative;
            overflow: hidden;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .btn:active {
            transform: translateY(0);
        }

        .btn-recall {
            background: linear-gradient(45deg, #ff9800, #ff5722);
        }

        .btn-play {
            background: linear-gradient(45deg, var(--primary-blue), var(--light-blue));
        }

        .btn-next {
            background: linear-gradient(45deg, var(--primary-green), var(--light-green));
        }

        /* Updated Control Panel Styles - PERBAIKAN UTAMA */
        .control-panel {
            background: var(--white);
            border-radius: 12px;
            padding: clamp(15px, 3vh, 20px);
            box-shadow: var(--card-shadow);
            border: 1px solid var(--gray);
            position: relative;
            display: flex;
            flex-direction: column;
            /* PERBAIKAN: Mengatur tinggi minimum untuk memastikan konten terlihat */
            min-height: 300px;
            /* PERBAIKAN: Menggunakan overflow visible untuk memastikan konten tidak terpotong */
            overflow: visible;
        }

        .control-panel::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--primary-green));
        }

        .panel-header {
            color: var(--primary-blue);
            margin-bottom: clamp(12px, 2vh, 15px);
            display: flex;
            align-items: center;
            gap: clamp(8px, 2vw, 10px);
            font-weight: 600;
            font-size: clamp(1.1rem, 3vw, 1.3rem);
        }

        .instruction-box {
            background: var(--info-blue);
            border: 1px solid var(--info-blue-border);
            border-radius: 8px;
            padding: clamp(12px, 2vh, 15px);
            margin-bottom: clamp(12px, 2vh, 15px);
            position: relative;
            /* PERBAIKAN: Memastikan instruction box tidak terpotong */
            overflow: visible;
        }

        .instruction-box::before {
            content: '💡';
            position: absolute;
            left: clamp(12px, 2vw, 15px);
            top: clamp(12px, 2vw, 15px);
            font-size: clamp(1rem, 2.5vw, 1.2rem);
        }

        .instruction-content {
            margin-left: clamp(25px, 5vw, 30px);
        }

        .instruction-title {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: clamp(6px, 1.5vh, 8px);
            font-size: clamp(0.9rem, 2.5vw, 1em);
        }

        .instruction-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .instruction-list li {
            padding: clamp(3px, 1vh, 4px) 0;
            font-size: clamp(0.8rem, 2vw, 0.9rem);
            color: var(--text);
            position: relative;
            padding-left: clamp(12px, 3vw, 15px);
        }

        .instruction-list li::before {
            content: '•';
            color: var(--primary-blue);
            font-weight: bold;
            position: absolute;
            left: 0;
        }

        .text-announcement {
            margin-bottom: clamp(15px, 3vh, 20px);
            /* PERBAIKAN: Menggunakan flex-grow untuk memastikan textarea mengambil ruang yang cukup */
            flex: 1;
            /* PERBAIKAN: Menambahkan min-height untuk memastikan textarea terlihat */
            min-height: 120px;
            /* PERBAIKAN: Mengatur overflow visible */
            overflow: visible;
        }

        .text-announcement textarea {
            width: 100%;
            height: 100%;
            /* PERBAIKAN: Menggunakan min-height yang lebih besar untuk mobile */
            min-height: clamp(120px, 25vh, 150px);
            padding: clamp(12px, 2vh, 15px);
            border: 2px solid var(--gray);
            border-radius: 8px;
            font-size: clamp(0.8rem, 2vw, 14px);
            font-family: inherit;
            resize: none;
            transition: var(--transition);
            background: var(--light-gray);
            /* PERBAIKAN: Memastikan textarea tidak terpotong */
            overflow-y: auto;
        }

        .text-announcement textarea:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(0, 86, 166, 0.1);
            background: var(--white);
        }

        .btn-announce {
            width: 100%;
            background: linear-gradient(45deg, var(--primary-blue), var(--primary-green));
            color: white;
            padding: clamp(12px, 2.5vh, 14px);
            border: none;
            border-radius: 8px;
            font-size: clamp(0.85rem, 2.5vw, 15px);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(8px, 2vw, 10px);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: relative;
            overflow: hidden;
        }

        .btn-announce:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(0, 86, 166, 0.2);
        }

        .status-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-left: clamp(6px, 1.5vw, 8px);
            background: var(--primary-green);
        }

        .loading {
            opacity: 0.6;
            pointer-events: none;
        }

        .remaining-counter {
            text-align: center;
            margin-top: clamp(10px, 2vh, 12px);
            font-size: clamp(0.8rem, 2vw, 0.9rem);
            color: var(--dark-gray);
            padding: clamp(6px, 1.5vh, 8px);
            background: var(--light-gray);
            border-radius: 8px;
            border: 1px dashed var(--gray);
            transition: var(--transition);
        }

        .remaining-counter:hover {
            background: var(--gray);
        }

        .remaining-counter .count {
            font-weight: bold;
            color: var(--primary-blue);
            font-size: clamp(0.9rem, 2.5vw, 1.1em);
        }

        .hospital-logo {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--primary-blue);
            color: white;
            width: clamp(35px, 7vw, 45px);
            height: clamp(35px, 7vw, 45px);
            border-radius: 50%;
            font-weight: bold;
            margin-right: clamp(6px, 1.5vw, 8px);
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .main-content {
                grid-template-columns: 1fr;
            }

            .queue-section {
                order: 2;
            }

            .control-panel {
                order: 1;
                /* PERBAIKAN: Mengatur tinggi maksimum untuk mobile */
                max-height: none;
                /* PERBAIKAN: Mengatur tinggi minimum yang lebih besar untuk mobile */
                min-height: 350px;
            }
        }

        @media (max-width: 768px) {
            .queue-section {
                grid-template-columns: 1fr;
            }

            .control-buttons {
                flex-direction: column;
                gap: clamp(6px, 2vw, 8px);
            }

            .btn {
                min-height: clamp(40px, 8vh, 44px);
            }

            .header h1 {
                flex-direction: column;
                gap: clamp(4px, 1vw, 6px);
            }

            .number-display {
                flex-direction: column;
                gap: clamp(6px, 2vw, 8px);
            }

            .instruction-box {
                padding: clamp(10px, 2vh, 12px);
            }

            .instruction-content {
                margin-left: clamp(20px, 4vw, 25px);
            }
            
            /* PERBAIKAN: Menyesuaikan tinggi control panel untuk mobile */
            .control-panel {
                min-height: 400px;
            }
            
            /* PERBAIKAN: Menyesuaikan tinggi textarea untuk mobile */
            .text-announcement {
                min-height: 150px;
            }
            
            .text-announcement textarea {
                min-height: 150px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: clamp(5px, 1vh, 10px);
            }

            .container {
                height: auto;
                min-height: 100vh;
            }

            .queue-card {
                min-height: clamp(250px, 35vh, 280px);
                padding: clamp(12px, 2.5vh, 15px);
            }

            .control-panel {
                padding: clamp(12px, 2.5vh, 15px);
                /* PERBAIKAN: Menyesuaikan tinggi minimum untuk small mobile */
                min-height: 450px;
            }

            .instruction-box {
                padding: clamp(8px, 1.5vh, 10px);
            }

            .instruction-content {
                margin-left: clamp(18px, 4vw, 20px);
            }
            
            /* PERBAIKAN: Menyesuaikan tinggi textarea untuk small mobile */
            .text-announcement {
                min-height: 180px;
            }
            
            .text-announcement textarea {
                min-height: 180px;
            }
        }

        /* Tablet-specific adjustments */
        @media (min-width: 769px) and (max-width: 1024px) {
            .queue-section {
                grid-template-columns: repeat(2, 1fr);
            }
            
            /* PERBAIKAN: Menyesuaikan tinggi control panel untuk tablet */
            .control-panel {
                min-height: 320px;
            }
        }

        /* Large screen adjustments */
        @media (min-width: 1400px) {
            .container {
                max-width: 1400px;
                margin: 0 auto;
            }
        }

        .fit-screen {
            max-height: 100%;
            overflow: hidden;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1><span class="hospital-logo">RS</span> Sistem Pemanggil Antrian Pendaftaran</h1>
            <div class="hospital-name"><?php echo $setting["nama_instansi"] ?></div>
            <div class="date"><?= date("l, d F Y") ?> <span class="status-indicator" id="connectionStatus"></span></div>
        </div>

        <div class="main-content">
            <div class="queue-section" id="queueSection">
                <!-- Queue cards will be populated by JavaScript -->
                <div class="queue-card">
                    <div class="queue-header">
                        <div class="queue-icon loket">
                            <i class="fas fa-window-maximize"></i>
                        </div>
                        <h3>Pendaftaran (A)</h3>
                    </div>
                    <div class="queue-numbers">
                        <div class="number-display">
                            <div class="number-item current-number">
                                <h4>Sedang Dipanggil</h4>
                                <div class="number">--</div>
                            </div>
                            <div class="number-item next-number">
                                <h4>Selanjutnya</h4>
                                <div class="number">--</div>
                            </div>
                        </div>
                        <div class="remaining-counter">Memuat data...</div>
                    </div>
                    <div class="control-buttons">
                        <p style="text-align: center; color: var(--dark-gray); font-style: italic; padding: 10px;">Memuat data antrian...</p>
                    </div>
                </div>
            </div>

            <!-- Updated Control Panel with Better Instructions -->
            <div class="control-panel">
                <div class="panel-header">
                    <i class="fas fa-microphone"></i> Pengumuman Teks
                </div>

                <div class="instruction-box">
                    <div class="instruction-content">
                        <div class="instruction-title">Petunjuk Penggunaan Text-to-Speech</div>
                        <ul class="instruction-list">
                            <li>Ketik teks pengumuman yang ingin diumumkan</li>
                            <li>Teks akan otomatis dikonversi ke huruf kecil</li>
                            <li>Gunakan koma (,) untuk memberikan jeda dalam pengucapan</li>
                            <li>Pengumuman akan diawali dan diakhiri dengan suara bel</li>
                        </ul>
                    </div>
                </div>

                <div class="text-announcement">
                    <textarea id="announcementText" placeholder="Contoh: Selamat pagi, perhatian bagi pengunjung, harap menjaga kebersihan ruang tunggu..."></textarea>
                </div>

                <button class="btn-announce" onclick="announceText()">
                    <i class="fas fa-volume-up"></i> Putar Pengumuman
                </button>
            </div>
        </div>
    </div>

    <!-- Audio elements - PERBAIK PATH INI -->
    <audio id="suarabelawal" src="../suara/open.wav" preload="auto"></audio>
    <audio id="suarabelakhir" src="../suara/close.wav" preload="auto"></audio>

    <script src="https://cdn.socket.io/4.6.0/socket.io.min.js"></script>
    <script>
        // Sesuaikan dengan jenis loket dari kode Java - Pendaftaran di posisi pertama
        const typeConfig = {
            'Loket': {
                icon: 'fas fa-window-maximize',
                class: 'loket',
                displayName: 'Pendaftaran'
            },
            'CS': {
                icon: 'fas fa-headset',
                class: 'cs',
                displayName: 'Customer Service'
            },
            'Kasir': {
                icon: 'fas fa-cash-register',
                class: 'kasir',
                displayName: 'Kasir'
            }
        };

        let currentQueueData = {};
        let isLoading = false;

        // Load queue data
        async function loadQueueData() {
            if (isLoading) return;

            try {
                isLoading = true;
                const response = await fetch('?ajax=getQueueStatus');
                const data = await response.json();
                currentQueueData = data;
                updateQueueDisplay();
            } catch (error) {
                console.error('Error loading queue data:', error);
            } finally {
                isLoading = false;
            }
        }

        // Update queue display
        function updateQueueDisplay() {
            const queueSection = document.getElementById('queueSection');
            queueSection.innerHTML = '';

            Object.entries(currentQueueData).forEach(([type, data]) => {
                const config = typeConfig[type];
                const card = createQueueCard(type, data, config);
                queueSection.appendChild(card);
            });
        }

        // Create queue card
        function createQueueCard(type, data, config) {
            const card = document.createElement('div');
            const remainingHtml = data.remaining > 0 ?
                `<div class="remaining-counter">Antrian tersisa: <span class="count">${data.remaining}</span></div>` :
                '';

            // Check if current status is 'Panggilan Ulang' to add special styling
            const isRecall = data.currentStatus === 'Panggilan Ulang';
            const currentNumberClass = isRecall ? 'current-number recall' : 'current-number';
            const statusBadge = isRecall ? '<span class="status-badge">Panggilan Ulang</span>' : '';

            card.className = 'queue-card';
            card.innerHTML = `
                <div class="queue-header">
                    <div class="queue-icon ${config.class}">
                        <i class="${config.icon}"></i>
                    </div>
                    <h3>${config.displayName} (${data.prefix})</h3>
                </div>
                <div class="queue-numbers">
                    <div class="number-display">
                        <div class="number-item ${currentNumberClass}">
                            <h4>Sedang Dipanggil</h4>
                            <div class="number">${data.current ? data.prefix + String(data.current).padStart(3, '0') : '--'}</div>
                            ${statusBadge}
                        </div>
                        <div class="number-item next-number">
                            <h4>Selanjutnya</h4>
                            <div class="number">${data.next ? data.prefix + String(data.next).padStart(3, '0') : '--'}</div>
                        </div>
                    </div>
                    ${remainingHtml}
                </div>
                <div class="control-buttons">
                    ${data.current ? `
                        <button class="btn btn-recall" onclick="performAction('recall', '${type}', '${data.current}')">
                            <i class="fas fa-redo"></i> Ulangi
                        </button>
                        <button class="btn btn-next" onclick="performAction('next', '${type}')">
                            <i class="fas fa-forward"></i> Berikutnya
                        </button>
                    ` : ''}
                    ${data.next ? `
                        <button class="btn btn-play" onclick="performAction('play', '${type}', '${data.next}')">
                            <i class="fas fa-play"></i> Panggil
                        </button>
                        <button class="btn btn-next" onclick="performAction('next', '${type}')">
                            <i class="fas fa-forward"></i> Berikutnya
                        </button>
                    ` : data.current ? '' : `<p style="text-align: center; color: var(--dark-gray); font-style: italic; padding: 10px;">Tidak ada antrian tersedia</p>`}
                </div>
            `;
            return card;
        }

        // Perform queue actions
        async function performAction(action, type, no = '') {
            if (isLoading) return;

            try {
                isLoading = true;
                document.body.classList.add('loading');

                let url = `?ajax=1&${action}=1&type=${encodeURIComponent(type)}`;
                if (no) url += `&no=${encodeURIComponent(no)}`;

                const response = await fetch(url);
                const result = await response.json();

                if (result.status === 'success') {
                    if (action === 'play' || action === 'recall') {
                        panggilAntrianFO(type, no);
                    }
                    setTimeout(loadQueueData, 500);
                }
            } catch (error) {
                console.error('Error performing action:', error);
            } finally {
                isLoading = false;
                document.body.classList.remove('loading');
            }
        }

        /**
         * Mengubah angka menjadi kata-kata dalam bahasa Indonesia.
         * @param {number} num Angka yang akan dikonversi.
         * @returns {string} Representasi kata dari angka tersebut.
         */
        function numberToWords(num) {
            if (num === 0) return 'nol';
            if (num < 0) return 'minus ' + numberToWords(Math.abs(num));

            const units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
            const teens = ['sepuluh', 'sebelas', 'dua belas', 'tiga belas', 'empat belas', 'lima belas', 'enam belas', 'tujuh belas', 'delapan belas', 'sembilan belas'];
            const tens = ['', '', 'dua puluh', 'tiga puluh', 'empat puluh', 'lima puluh', 'enam puluh', 'tujuh puluh', 'delapan puluh', 'sembilan puluh'];
            const thousands = ['', 'ribu', 'juta', 'miliar', 'triliun'];

            if (num < 10) return units[num];
            if (num < 20) return teens[num - 10];
            if (num < 100) {
                const ten = Math.floor(num / 10);
                const unit = num % 10;
                return tens[ten] + (unit ? ' ' + units[unit] : '');
            }
            if (num < 200) return 'seratus' + (num % 100 ? ' ' + numberToWords(num % 100) : '');
            if (num < 1000) {
                const hundred = Math.floor(num / 100);
                const remainder = num % 100;
                return units[hundred] + ' ratus' + (remainder ? ' ' + numberToWords(remainder) : '');
            }

            let words = '';
            let thousandIndex = 0;
            while (num > 0) {
                const chunk = num % 1000;
                if (chunk > 0) {
                    let chunkWords = '';
                    if (chunk < 200 && chunk >= 100) {
                        chunkWords = 'seratus' + (chunk % 100 ? ' ' + numberToWords(chunk % 100) : '');
                    } else if (chunk < 100) {
                        chunkWords = numberToWords(chunk);
                    } else {
                        const hundred = Math.floor(chunk / 100);
                        const remainder = chunk % 100;
                        chunkWords = units[hundred] + ' ratus' + (remainder ? ' ' + numberToWords(remainder) : '');
                    }
                    // Penanganan khusus untuk "seribu"
                    if (chunk === 1 && thousandIndex === 1) {
                        words = 'seribu' + (words ? ' ' + words : '');
                    } else {
                        words = chunkWords + (thousands[thousandIndex] ? ' ' + thousands[thousandIndex] : '') + (words ? ' ' + words : '');
                    }
                }
                num = Math.floor(num / 1000);
                thousandIndex++;
            }
            return words.trim();
        }

        // Call queue function with audio - MODIFIKASI UNTUK SELALU PAKAI 'A'
        function panggilAntrianFO(type, no) {
            console.log('Memanggil antrian:', type, no);
            
            // MODIFIKASI: SELALU GUNAKAN PREFIX 'A' UNTUK SEMUA PANGGILAN MANUAL
            const prefix = "A"; // Selalu gunakan 'A' untuk panggilan manual
            const nomorDisplay = "A" + String(no).padStart(3, '0'); // Format: A002, A003, dst.
            
            // Tetap pertahankan mapping untuk speech berdasarkan loket asli
            const speechMap = {
                "Loket": "Loket Pendaftaran",
                "CS": "Customer Service", 
                "Kasir": "Kasir"
            };

            const audio1 = document.getElementById("suarabelawal");
            const audio2 = document.getElementById("suarabelakhir");

            console.log('Nomor display:', nomorDisplay);
            console.log('Ucakan akan menuju:', speechMap[type]);

            // Cek jika file audio ada
            audio1.onerror = function() {
                console.error('Error loading audio 1:', audio1.src);
            };
            
            audio2.onerror = function() {
                console.error('Error loading audio 2:', audio2.src);
            };

            // Test audio dulu
            audio1.play().then(() => {
                console.log('Audio 1 playing successfully');
            }).catch(error => {
                console.error('Audio 1 play error:', error);
                // Coba path alternatif
                audio1.src = 'suara/open.wav';
                audio2.src = 'suara/close.wav';
                console.log('Trying alternative paths...');
            });

            audio1.onended = () => {
                console.log('Audio 1 ended, starting speech...');
                
                DisplayNomorAntrian(nomorDisplay, prefix);

                // Gunakan fungsi numberToWords untuk mengubah angka menjadi kata
                const nomorUcapan = numberToWords(parseInt(no, 10));
                const utterance = new SpeechSynthesisUtterance(
                    `Antrian ${speechMap[type]}, nomor urut, ${nomorUcapan}, silakan menuju ${speechMap[type]}`
                );
                
                utterance.lang = 'id-ID';
                utterance.rate = 1.0;
                utterance.volume = 1;
                utterance.onstart = () => {
                    console.log('Speech started');
                };
                utterance.onend = () => {
                    console.log('Speech ended, playing closing sound');
                    audio2.play().then(() => {
                        console.log('Audio 2 playing successfully');
                    }).catch(error => {
                        console.error('Audio 2 play error:', error);
                    });
                };
                utterance.onerror = (event) => {
                    console.error('Speech error:', event);
                };

                window.speechSynthesis.speak(utterance);
            };
        }

        function DisplayNomorAntrian(NoPanggil, Loket) {
            console.log('Displaying to WebSocket:', NoPanggil, Loket);
            
            try {
                const socket = io('http://192.168.15.115:3000', {
                    transports: ['websocket', 'polling', 'flashsocket']
                });

                socket.on('connect', () => {
                    console.log('WebSocket connected');
                    document.getElementById('connectionStatus').style.background = 'var(--primary-green)';
                    socket.emit('DisplayAdmisi', {
                        NoAntrianAdmisi: NoPanggil,
                        LoketAdmisi: Loket
                    });
                });
                
                socket.on('error', (error) => {
                    console.error('WebSocket error:', error);
                });
            } catch (e) {
                console.log('WebSocket not available:', e);
            }
        }

        // Announce custom text
        function announceText() {
            const textarea = document.getElementById('announcementText');
            const text = textarea.value.trim();

            if (!text) {
                alert('Mohon masukkan teks untuk diumumkan');
                return;
            }

            const audio1 = document.getElementById("suarabelawal");
            const audio2 = document.getElementById("suarabelakhir");

            audio1.play();

            audio1.onended = () => {
                const utter = new SpeechSynthesisUtterance(text.toLowerCase());
                utter.lang = 'id-ID';
                utter.rate = 1.0;
                utter.volume = 1;

                window.speechSynthesis.speak(utter);

                utter.onend = () => {
                    audio2.play();
                };
            };
        }

        // Test audio dan speech synthesis
        function testAudioSystem() {
            console.log('Testing audio system...');
            
            // Test audio files
            const audio1 = document.getElementById("suarabelawal");
            const audio2 = document.getElementById("suarabelakhir");
            
            audio1.play().then(() => {
                console.log('Test: Audio 1 OK');
                setTimeout(() => {
                    audio2.play().then(() => {
                        console.log('Test: Audio 2 OK');
                    }).catch(e => console.error('Test: Audio 2 failed', e));
                }, 1000);
            }).catch(e => console.error('Test: Audio 1 failed', e));
            
            // Test speech synthesis
            if ('speechSynthesis' in window) {
                const utterance = new SpeechSynthesisUtterance('Test suara sistem antrian');
                utterance.lang = 'id-ID';
                utterance.rate = 1.0;
                utterance.volume = 1;
                window.speechSynthesis.speak(utterance);
                console.log('Test: Speech synthesis OK');
            } else {
                console.error('Test: Speech synthesis not supported');
            }
        }

        // Auto-refresh every 3 seconds
        setInterval(loadQueueData, 3000);

        // Initial load
        loadQueueData();

        // Load when page becomes visible
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                loadQueueData();
            }
        });

        // Test audio saat halaman load (opsional)
        // setTimeout(testAudioSystem, 2000);
    </script>
</body>
</html>
