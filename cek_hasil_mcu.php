<?php
// cek_hasil_mcu.php
// Halaman untuk mengecek hasil Medical Check Up
// Klinik Utama Bhina Migas

// Konfigurasi halaman
 $page_title = "Maintenance - Cek Hasil MCU";
 $clinic_name = "Klinik Utama Bhina Migas";
 $page_message = "Layanan Cek Hasil MCU sedang dalam tahap pengembangan.";
 $contact_phone = "0823-2270-1286";
 $contact_whatsapp = "6282322701286";
 $maintenance_message = "Sistem kami sedang dalam pemeliharaan untuk memberikan layanan yang lebih baik.";
 $estimated_time = "Perkiraan waktu pengerjaan: 2-3 hari";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --secondary-color: #1a3a6e;
            --accent-color: #3a7bd5;
            --light-color: #f8f9fa;
            --warning-color: #ffc107;
            --dark-color: #343a40;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f7fa;
            color: #333;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            margin: 0;
        }
        
        .maintenance-container {
            max-width: 1000px;
            width: 100%;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            display: flex;
            flex-direction: row;
            min-height: 500px;
        }
        
        .maintenance-sidebar {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 40px 30px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            width: 35%;
            position: relative;
        }
        
        .maintenance-sidebar::after {
            content: '';
            position: absolute;
            top: 0;
            right: -20px;
            width: 40px;
            height: 100%;
            background: linear-gradient(90deg, var(--secondary-color), transparent);
            z-index: 1;
        }
        
        .maintenance-icon {
            font-size: 5rem;
            margin-bottom: 20px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        .maintenance-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 15px;
        }
        
        .maintenance-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 30px;
        }
        
        .maintenance-content {
            padding: 40px;
            width: 65%;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .clinic-logo {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
        }
        
        .clinic-logo i {
            margin-right: 10px;
            font-size: 1.8rem;
        }
        
        .status-message {
            margin-bottom: 30px;
        }
        
        .status-message h3 {
            color: var(--dark-color);
            font-weight: 600;
            margin-bottom: 15px;
            font-size: 1.5rem;
        }
        
        .status-message p {
            margin-bottom: 15px;
            line-height: 1.6;
        }
        
        .alert-custom {
            background-color: #fff3cd;
            border-left: 5px solid var(--warning-color);
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 30px;
        }
        
        .alert-custom i {
            color: var(--warning-color);
            margin-right: 10px;
        }
        
        .contact-info {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .contact-info h4 {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 15px;
            font-size: 1.2rem;
        }
        
        .contact-item {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .contact-item:last-child {
            margin-bottom: 0;
        }
        
        .contact-icon {
            width: 40px;
            height: 40px;
            background-color: var(--primary-color);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
        }
        
        .contact-details {
            flex-grow: 1;
        }
        
        .contact-details h5 {
            margin-bottom: 5px;
            font-size: 1rem;
            font-weight: 600;
        }
        
        .contact-details p {
            margin-bottom: 0;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }
        
        .btn-custom {
            padding: 10px 20px;
            border-radius: 5px;
            font-weight: 600;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .btn-primary-custom {
            background-color: var(--primary-color);
            color: white;
        }
        
        .btn-primary-custom:hover {
            background-color: var(--secondary-color);
            color: white;
        }
        
        .btn-whatsapp {
            background-color: #25D366;
            color: white;
        }
        
        .btn-whatsapp:hover {
            background-color: #128C7E;
            color: white;
        }
        
        .progress-container {
            margin-top: 30px;
        }
        
        .progress-label {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 0.9rem;
        }
        
        .progress {
            height: 10px;
            background-color: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .progress-bar {
            background-color: var(--accent-color);
            height: 100%;
            border-radius: 5px;
            width: 75%;
            animation: progress-animation 2s ease-in-out;
        }
        
        @keyframes progress-animation {
            0% { width: 0%; }
            100% { width: 75%; }
        }
        
        .footer {
            text-align: center;
            color: #666;
            font-size: 0.9rem;
            margin-top: 30px;
        }
        
        @media (max-width: 992px) {
            .maintenance-container {
                flex-direction: column;
                max-width: 600px;
            }
            
            .maintenance-sidebar {
                width: 100%;
                padding: 30px 20px;
                min-height: auto;
            }
            
            .maintenance-sidebar::after {
                display: none;
            }
            
            .maintenance-content {
                width: 100%;
                padding: 30px 20px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn-custom {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <div class="maintenance-container">
        <!-- Sidebar -->
        <div class="maintenance-sidebar">
            <div class="maintenance-icon">
                <i class="fas fa-tools"></i>
            </div>
            <h2 class="maintenance-title">MAINTENANCE</h2>
            <p class="maintenance-subtitle">Sistem sedang dalam pemeliharaan</p>
            
            <div class="progress-container">
                <div class="progress-label">
                    <span>Progress</span>
                    <span>75%</span>
                </div>
                <div class="progress">
                    <div class="progress-bar"></div>
                </div>
            </div>
        </div>
        
        <!-- Content -->
        <div class="maintenance-content">
            <div class="clinic-logo">
                <i class="fas fa-hospital"></i>
                <span><?php echo htmlspecialchars($clinic_name); ?></span>
            </div>
            
            <div class="status-message">
                <h3>Layanan Cek Hasil MCU Sedang Tidak Tersedia</h3>
                <p><?php echo htmlspecialchars($page_message); ?></p>
                <p><?php echo htmlspecialchars($maintenance_message); ?></p>
            </div>
            
            <div class="alert-custom">
                <i class="fas fa-exclamation-triangle"></i>
                <strong>Informasi:</strong> <?php echo htmlspecialchars($estimated_time); ?>
            </div>
            
            <div class="contact-info">
                <h4>Hubungi Kami</h4>
                
                <div class="contact-item">
                    <div class="contact-icon">
                        <i class="fas fa-phone"></i>
                    </div>
                    <div class="contact-details">
                        <h5>Telepon</h5>
                        <p><?php echo htmlspecialchars($contact_phone); ?></p>
                    </div>
                </div>
                
                <div class="contact-item">
                    <div class="contact-icon">
                        <i class="fab fa-whatsapp"></i>
                    </div>
                    <div class="contact-details">
                        <h5>WhatsApp</h5>
                        <p><?php echo htmlspecialchars($contact_phone); ?></p>
                    </div>
                </div>
            </div>
            
            <div class="action-buttons">
                <a href="https://wa.me/<?php echo htmlspecialchars($contact_whatsapp); ?>?text=Halo%20Klinik%20Bhina%20Migas,%20saya%20ingin%20menanyakan%20hasil%20MCU" 
                   target="_blank" 
                   class="btn-custom btn-whatsapp">
                    <i class="fab fa-whatsapp me-2"></i> Hubungi via WhatsApp
                </a>
                <a href="tel:<?php echo htmlspecialchars(str_replace('-', '', $contact_phone)); ?>" class="btn-custom btn-primary-custom">
                    <i class="fas fa-phone me-2"></i> Telepon Sekarang
                </a>
            </div>
            
            <div class="footer">
                <p>&copy; <?php echo date('Y'); ?> Klinik Utama Bhina Migas. Semua hak dilindungi.</p>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
