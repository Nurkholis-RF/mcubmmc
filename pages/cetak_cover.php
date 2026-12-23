<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    exit('Unauthorized');
}

require_once '../conf/koneksi.php';

if (!isset($_GET['registrasi_mcu_id']) || !ctype_digit($_GET['registrasi_mcu_id'])) {
    exit('Invalid ID');
}

 $id = (int)$_GET['registrasi_mcu_id'];

 $stmt = $koneksi->prepare("
    SELECT r.*, p.*, pr.nama_perusahaan 
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE r.id = ?
");
 $stmt->bind_param("i", $id);
 $stmt->execute();
 $data = $stmt->get_result()->fetch_assoc();

function age($d){ return (new DateTime())->diff(new DateTime($d))->y; }

/* FOTO */
 $foto = '';
if (!empty($data['foto_pasien'])) {
    if (strpos($data['foto_pasien'],'pasien_')===0) {
        $path='../uploads/pasien/'.$data['foto_pasien'];
        if(file_exists($path)){
            $foto = '<img src="'.$path.'" class="foto">';
        }
    } else {
        $foto = '<img src="data:image/jpeg;base64,'.base64_encode($data['foto_pasien']).'" class="foto">';
    }
}

 $nomor = "RM{$data['no_rkm_medis']}/MCU".date('Y',strtotime($data['tanggal']))."/{$id}";
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Cover MCU</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf-lib/1.17.1/pdf-lib.min.js"></script>
<!-- Google Font Premium -->
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
    @page {
        size: A4;
        margin: 0;
    }
    
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }
    
    body {
        margin: 0;
        padding: 0;
        font-family: 'Plus Jakarta Sans', sans-serif; 
        background: white;
        color: #334155;
        -webkit-font-smoothing: antialiased;
    }
    
    .page {
        width: 210mm;
        height: 297mm;
        background: #ffffff;
        position: relative;
        overflow: hidden;
    }
    
    /* --- FULL BACKGROUND IMAGE (A4 SIZE) --- */
    .bg-full {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        z-index: 0; /* Paling belakang */
        object-fit: cover; /* Memastikan gambar memenuhi area tanpa distorsi */
        object-position: center;
    }
    
    /* --- CONTENT --- */
    .content {
        position: relative;
        z-index: 2; /* Konten di atas background */
        padding: 50px;
        width: 100%; /* Lebar penuh agar fleksibel di atas background */
        max-width: 65%; /* Batasi lebar teks agar tidak melebar terlalu ke kanan */
    }
    
    .header-box {
        display: flex;
        align-items: center;
        gap: 20px;
        padding-bottom: 25px;
        border-bottom: 1px solid rgba(0,0,0,0.05);
    }
    
    .logo {
        height: 60px;
    }
    
    .clinic-name {
        font-size: 18px;
        font-weight: 700;
        color: #1e293b;
        letter-spacing: 1px;
        text-transform: uppercase;
    }
    
    .clinic-address {
        font-size: 11px;
        color: #94a3b8;
        margin-top: 4px;
        letter-spacing: 0.2px;
    }
    
    .title-section {
        margin-top: 100px;
    }

    .title {
        font-family: 'Playfair Display', serif;
        font-size: 48px;
        font-weight: 700;
        color: #0f766e;
        line-height: 1.1;
        margin-bottom: 15px;
    }
    
    .confidential {
        font-size: 11px;
        font-weight: 600;
        color: #d4af37;
        letter-spacing: 4px;
        text-transform: uppercase;
        background: rgba(212, 175, 55, 0.05);
        display: inline-block;
        padding: 8px 16px;
        border-radius: 50px;
        border: 1px solid rgba(212, 175, 55, 0.2);
    }
    
    .foto-wrapper {
        position: relative;
        margin-top: 40px;
        width: 140px;
        height: 175px;
    }

    .foto {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 12px;
        position: relative;
        z-index: 2;
        box-shadow: 0 20px 40px rgba(15, 118, 110, 0.15);
    }
    
    .foto-backframe {
        position: absolute;
        top: 10px;
        left: 10px;
        width: 100%;
        height: 100%;
        border: 2px solid rgba(15, 118, 110, 0.1);
        border-radius: 12px;
        z-index: 1;
    }
    
    .info {
        margin-top: 40px;
        background: rgba(255,255,255,0.85); /* Background semi-transparan agar teks terbaca */
        backdrop-filter: blur(5px);
        -webkit-backdrop-filter: blur(5px);
        padding: 25px 30px;
        border-radius: 16px;
        border: 1px solid rgba(255,255,255,0.9);
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
    }
    
    .row {
        display: flex;
        margin-bottom: 18px;
        align-items: center;
    }
    
    .label {
        width: 150px;
        font-weight: 600;
        color: #64748b;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .value {
        flex: 1;
        border-bottom: 1px dotted #cbd5e1;
        padding-bottom: 6px;
        color: #334155;
        font-weight: 600;
        font-size: 14px;
    }
    
    .notice {
        margin-top: 40px;
        padding: 20px;
        border-left: 3px solid #d4af37;
        background: rgba(255,255,255,0.7); /* Sedikit lebih transparan agar menyatu bg */
        backdrop-filter: blur(5px);
        -webkit-backdrop-filter: blur(5px);
        border-radius: 0 8px 8px 0;
        font-size: 11px;
        color: #64748b;
    }
    
    .notice .subtext {
        display: block;
        margin-top: 6px;
        font-size: 10px;
        line-height: 1.5;
    }
    
    .footer {
        position: absolute;
        bottom: 40px;
        left: 50px;
        font-size: 10px;
        color: #cbd5e1;
        letter-spacing: 1px;
        text-transform: uppercase;
    }
    
    .loading {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(255,255,255,0.9);
        z-index: 9999;
        display: none;
        justify-content: center;
        align-items: center;
        color: #0f766e;
        font-size: 18px;
        flex-direction: column;
        backdrop-filter: blur(5px);
    }
    
    .spinner {
        width: 50px;
        height: 50px;
        border: 3px solid rgba(15, 118, 110, 0.1);
        border-top: 3px solid #0f766e;
        border-radius: 50%;
        animation: spin 1s linear infinite;
        margin-bottom: 20px;
    }
    
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
</style>
</head>
<body>

<div class="loading" id="loading">
    <div class="spinner"></div>
    <div>Generating Report...</div>
</div>

<div id="coverContent" class="page">
    <!-- Full Background Image (A4 Size) -->
    <img src="../images/cover/cover.png" class="bg-full" alt="Cover Background">
    
    <div class="content">
        <div class="header-box">
            <img src="../images/logo.png" class="logo" alt="Logo" onerror="this.style.display='none'">
            <div>
                <div class="clinic-name">BHINA MIGAS MEDICAL CENTER</div>
                <div class="clinic-address">Jln. Diponegoro No.9 Cepu | Kabupaten Blora | Jawa Tengah</div>
            </div>
        </div>

        <div class="title-section">
            <div class="title">Medical Check Up Report</div>
            <div class="confidential">★ Rahasia ★</div>
        </div>

        <div class="foto-wrapper">
            <div class="foto-backframe"></div>
            <?= $foto ?>
        </div>

        <div class="info">
            <div class="row">
                <div class="label">No. MCU</div>
                <div class="value"><?= $nomor ?></div>
            </div>
            <div class="row">
                <div class="label">Nama Pasien</div>
                <div class="value"><?= htmlspecialchars($data['nm_pasien']) ?></div>
            </div>
            <div class="row">
                <div class="label">Usia</div>
                <div class="value"><?= age($data['tgl_lahir']) ?> Tahun</div>
            </div>
            <div class="row">
                <div class="label">Perusahaan</div>
                <div class="value"><?= htmlspecialchars($data['nama_perusahaan'] ?? '-') ?></div>
            </div>
        </div>

        <!-- NOTICE ASLI (TIDAK DIUBAH) -->
        <div class="notice">
            Dokumen ini berisi informasi medis rahasia
            <span class="subtext">Dilarang memperbanyak tanpa izin tertulis dari perusahaan atau nama diatas.</span>
        </div>
    </div>

    <div class="footer">
        © <?= date('Y') ?> Klinik Utama Bhina Migas | All Rights Reserved
    </div>
</div>

<script>
async function saveAndUpload() {
    const loading = document.getElementById('loading');
    const element = document.getElementById('coverContent');
    
    loading.style.display = 'flex';
    
    try {
        const opt = {
            margin: [0, 0, 0, 0],
            filename: 'cover_temp.pdf',
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, logging: false },
            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
        };
        
        const worker = html2pdf().set(opt).from(element);
        const pdfBlob = await worker.outputPdf('blob');
        
        const arrayBuffer = await pdfBlob.arrayBuffer();
        const pdfDoc = await PDFLib.PDFDocument.load(arrayBuffer);
        
        const newPdfDoc = await PDFLib.PDFDocument.create();
        const [firstPage] = await newPdfDoc.copyPages(pdfDoc, [0]);
        newPdfDoc.addPage(firstPage);
        
        const finalPdfBytes = await newPdfDoc.save();
        const finalBlob = new Blob([finalPdfBytes], { type: 'application/pdf' });
        
        const formData = new FormData();
        formData.append('pdf_file', finalBlob, 'cover_<?= $id ?>.pdf');
        formData.append('registrasi_id', '<?= $id ?>');
        formData.append('upload_pdf', '1');
        
        const response = await fetch('cover.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            window.location.href = 'cover.php';
        } else {
            alert('Gagal: ' + (result.error || 'Unknown error'));
            loading.style.display = 'none';
        }
    } catch (error) {
        alert('Error: ' + error.message);
        loading.style.display = 'none';
    }
}

window.onload = function() {
    setTimeout(saveAndUpload, 1000);
};
</script>

</body>
</html>
