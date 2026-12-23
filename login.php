<?php
// --- PANGGIL KONEKSI ---
require_once(__DIR__ . '/conf/koneksi.php');

session_start();

// --- INISIALISASI VARIABEL ---
$error_message = '';
$login_attempted = false;

// --- GENERATE MATH CAPTCHA ---
function generate_math_captcha() {
    $num1 = rand(1, 10);
    $num2 = rand(1, 10);
    $operators = array('+', '-');
    $operator = $operators[array_rand($operators)];
    
    if ($operator == '+') {
        $result = $num1 + $num2;
    } else {
        // Pastikan hasil tidak negatif
        if ($num1 < $num2) {
            $temp = $num1;
            $num1 = $num2;
            $num2 = $temp;
        }
        $result = $num1 - $num2;
    }
    
    $_SESSION['captcha_result'] = $result;
    return "$num1 $operator $num2 = ?";
}

// --- LOGIKA LOGIN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_attempted = true;
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $captcha_answer = isset($_POST['captcha_answer']) ? (int)$_POST['captcha_answer'] : null;

    // VALIDASI INPUT FORM
    if (empty($username)) {
        $error_message = 'Username tidak boleh kosong.';
    } elseif (empty($password)) {
        $error_message = 'Password tidak boleh kosong.';
    } elseif (!isset($_SESSION['captcha_result']) || $captcha_answer !== $_SESSION['captcha_result']) {
        $error_message = 'Jawaban captcha tidak benar.';
    } else {
        // PROSES AUTENTIKASI
        $stmt = $koneksi->prepare("
            SELECT u.*, p.nama_perusahaan, p.kode_perusahaan 
            FROM users u 
            LEFT JOIN perusahaan p ON u.kode_perusahaan = p.kode_perusahaan 
            WHERE u.username = ?
        ");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            if (password_verify($password, $row['password'])) {
                // --- LOGIN BERHASIL ---
                $_SESSION['user'] = $row['username'];
                $_SESSION['role'] = $row['role'];
                
                // Ambil data dokter jika role adalah dokter
                if ($row['role'] === 'dokter') {
                    $_SESSION['nik'] = $row['nik'];
                    $stmt_dokter = $koneksi->prepare("SELECT nama, jabatan FROM dokter WHERE nik = ?");
                    $stmt_dokter->bind_param("s", $row['nik']);
                    $stmt_dokter->execute();
                    $result_dokter = $stmt_dokter->get_result();
                    if ($dokter_data = $result_dokter->fetch_assoc()) {
                        $_SESSION['nama_dokter'] = $dokter_data['nama'];
                        $_SESSION['jabatan_dokter'] = $dokter_data['jabatan'];
                    }
                    $stmt_dokter->close();
                }

                // Simpan data perusahaan jika role adalah perusahaan
                if ($row['role'] === 'perusahaan') {
                    $_SESSION['company_id'] = $row['kode_perusahaan'];
                    $_SESSION['company_name'] = $row['nama_perusahaan'];
                }

                // Arahkan sesuai role
                $redirects = [
                    'admin' => 'pages/dashboard_admin.php',
                    'dokter' => 'dokter/dashboard_dokter.php',
                    'laborat' => 'dashboard_laborat.php',
                    'radiologi' => 'dashboard_radiologi.php',
                    'perusahaan' => 'perusahaan/dashboard_perusahaan.php'
                ];
                $location = $redirects[$row['role']] ?? 'dashboard_user.php';
                header("Location: $location");
                exit;

            } else {
                $error_message = 'Username atau password tidak cocok.';
            }
        } else {
            $error_message = 'Username atau password tidak cocok.';
        }
        $stmt->close();
    }
    $koneksi->close();
}

// Generate captcha untuk ditampilkan
$math_captcha = generate_math_captcha();
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login EMCU | Klinik Utama Bhina Migas</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Full height layout */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
        }
        
        /* Animasi dan efek visual */
        .animate-float { animation: float 6s ease-in-out infinite; }
        @keyframes float { 0% { transform: translateY(0px); } 50% { transform: translateY(-15px); } 100% { transform: translateY(0px); } }
        .input-focus-effect:focus { box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.2); }
        .btn-hover-effect:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); }
        
        /* Captcha styles */
        .captcha-container {
            background-color: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .captcha-question {
            font-size: 18px;
            font-weight: 600;
            color: #374151;
        }
        .captcha-refresh {
            cursor: pointer;
            color: #6b7280;
            transition: color 0.2s;
        }
        .captcha-refresh:hover {
            color: #374151;
        }
        
        /* Error notification */
        .notification {
            position: fixed;
            top: 80px;
            right: 20px;
            width: 400px;
            max-width: calc(100vw - 40px);
            z-index: 1000;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border-radius: 8px;
            padding: 16px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            animation: slideInRight 0.3s ease-out;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        
        .notification.hiding {
            animation: slideOutRight 0.3s ease-out forwards;
        }
        
        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(100%);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        @keyframes slideOutRight {
            from {
                opacity: 1;
                transform: translateX(0);
            }
            to {
                opacity: 0;
                transform: translateX(100%);
            }
        }
        
        .notification-icon {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            flex-shrink: 0;
            font-size: 12px;
            background: rgba(255, 255, 255, 0.2);
        }
        
        .notification-message {
            font-size: 14px;
            line-height: 1.4;
            flex: 1;
        }
        
        .notification-close {
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.7);
            cursor: pointer;
            font-size: 14px;
            padding: 4px;
            border-radius: 4px;
            transition: all 0.2s;
            margin-left: 8px;
        }
        
        .notification-close:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        /* Error field highlighting */
        .input-error {
            border-color: #ef4444 !important;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1) !important;
        }
        
        /* Modal styles */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.5); z-index: 1000; overflow-y: auto; padding: 20px 0; box-sizing: border-box; }
        .modal-content { background: white; margin: 20px auto; padding: 25px; border-radius: 12px; width: 90%; max-width: 800px; min-height: 80vh; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1); position: relative; box-sizing: border-box; }
        .close-modal { position: absolute; top: 15px; right: 20px; font-size: 1.5rem; cursor: pointer; color: #666; transition: all 0.2s; z-index: 1001; }
        .close-modal:hover { color: #333; transform: scale(1.1); }
        .policy-content { padding: 15px; background: white; border-radius: 8px; }
        .policy-section { margin-bottom: 1.5rem; }
        .policy-title { font-size: 1.25rem; font-weight: 600; color: #075985; margin-bottom: 0.75rem; padding-bottom: 0.5rem; border-bottom: 2px solid #bae6fd; }
        .policy-text { margin-bottom: 0.5rem; line-height: 1.6; color: #4b5563; }
        .policy-list { list-style-type: disc; padding-left: 1.5rem; margin-top: 0.5rem; color: #4b5563; }
        .policy-list li { margin-bottom: 0.3rem; }
        
        /* Diagram Alur Styles */
        .flow-diagram {
            background: linear-gradient(135deg, #1e3a8a 0%, #0ea5e9 100%);
            border-radius: 16px;
            padding: 30px;
            height: 100%;
            color: white;
            position: relative;
            overflow: hidden;
        }
        
        .flow-diagram::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        
        .flow-step {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            position: relative;
            z-index: 1;
        }
        
        .step-number {
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: #0ea5e9;
            margin-right: 15px;
            flex-shrink: 0;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }
        
        .step-content {
            flex: 1;
        }
        
        .step-title {
            font-weight: 600;
            font-size: 16px;
            margin-bottom: 4px;
        }
        
        .step-desc {
            font-size: 13px;
            opacity: 0.9;
        }
        
        .step-connector {
            height: 20px;
            width: 2px;
            background: rgba(255, 255, 255, 0.3);
            margin-left: 19px;
            margin-bottom: 5px;
            z-index: 0;
        }
        
        .flow-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 25px;
            text-align: center;
            position: relative;
            z-index: 1;
        }
        
        .flow-icon {
            font-size: 24px;
            margin-right: 10px;
            vertical-align: middle;
        }
        
        @media (max-width: 640px) { 
            .modal-content { width: 95%; padding: 20px 15px; margin: 10px auto; } 
            .policy-section { margin-bottom: 1rem; } 
            .policy-title { font-size: 1.1rem; }
            .notification {
                width: calc(100vw - 40px);
                right: 20px;
                left: 20px;
            }
        }
    </style>
</head>
<body class="h-full font-sans bg-gradient-to-br from-blue-50 to-cyan-50">
    <!-- Hero Section dengan Gambar Bhina Migas - Full Background -->
    <div class="fixed inset-0 z-0">
        <div class="absolute inset-0 bg-gradient-to-r from-blue-600/70 to-cyan-600/70"></div>
        <img src="images/bhina.png" alt="Background Klinik Bhina Migas" 
             class="w-full h-full object-cover">
    </div>

    <!-- Navigation Bar -->
    <nav class="relative z-10 bg-white/10 backdrop-blur-md border-b border-white/20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <div class="flex-shrink-0 flex items-center">
                        <img class="h-8 w-8" src="./images/logo.png" alt="Logo Klinik">
                        <span class="ml-2 text-white font-semibold">Klinik Utama Bhina Migas</span>
                    </div>
                </div>
                <div class="flex items-center">
                    <a href="index.php#tentang" class="text-white hover:text-blue-200 px-3 py-2 rounded-md text-sm font-medium transition-colors">
                        <i class="fas fa-info-circle mr-1"></i> Tentang Kami
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Error Notification -->
    <?php if ($login_attempted && !empty($error_message)): ?>
        <div class="notification" id="error-notification" data-auto-close="2000">
            <div class="notification-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="notification-message">
                <?= htmlspecialchars($error_message) ?>
            </div>
            <button class="notification-close" onclick="closeNotification('error-notification')">
                <i class="fas fa-times"></i>
            </button>
        </div>
    <?php endif; ?>

    <!-- Main Content - Full Height Layout dengan Diagram Alur -->
    <div class="relative z-10 flex items-center justify-center min-h-[calc(100vh-4rem)] px-4 sm:px-6 lg:px-8">
        <div class="max-w-6xl w-full grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Diagram Alur Login - Lebar 2/3 -->
            <div class="flow-diagram hidden lg:block lg:col-span-2">
                <div class="flow-title">
                    <i class="fas fa-project-diagram flow-icon"></i>
                    Alur Proses Login EMCU
                </div>
                
                <div class="flow-step">
                    <div class="step-number">1</div>
                    <div class="step-content">
                        <div class="step-title">Masukkan Kredensial</div>
                        <div class="step-desc">Silakan memasukkan username dan password yang telah diberikan.</div>
                    </div>
                </div>
                
                <div class="step-connector"></div>
                
                <div class="flow-step">
                    <div class="step-number">2</div>
                    <div class="step-content">
                        <div class="step-title">Verifikasi Keamanan</div>
                        <div class="step-desc">Lengkapi verifikasi keamanan dengan menyelesaikan soal matematika sederhana (CAPTCHA).</div>
                    </div>
                </div>
                
                <div class="step-connector"></div>
                
                <div class="flow-step">
                    <div class="step-number">3</div>
                    <div class="step-content">
                        <div class="step-title">Lupa Kata Sandi</div>
                        <div class="step-desc">Apabila Anda mengalami kendala atau lupa kata sandi, silakan menghubungi layanan bantuan di <strong>0823-2270-1286</strong>.</div>
                    </div>
                </div>
                
                <div class="step-connector"></div>
                
                <div class="flow-step">
                    <div class="step-number">4</div>
                    <div class="step-content">
                        <div class="step-title">Hak Akses Login</div>
                        <div class="step-desc">Akses sistem hanya diberikan kepada perusahaan yang telah menjalin kerja sama dengan Bhina Migas Medical Center.</div>
                    </div>
                </div>
                
                <div class="mt-8 p-4 bg-white/10 rounded-lg border border-white/20">
                    <div class="flex items-start">
                        <div class="mr-3 mt-1">
                            <i class="fas fa-exclamation-circle text-yellow-300"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium mb-1">Informasi Penting</p>
                            <p class="text-xs opacity-90">
                                Untuk keamanan data pasien, semua aktivitas login tercatat dan dipantau oleh sistem.
                            </p>
                        </div>
                    </div>
                </div>
                
                <div class="mt-6 text-center text-sm opacity-80">
                    <i class="fas fa-phone-alt mr-2"></i>
                    Layanan Bantuan: <strong>0823-2270-1286</strong>
                </div>
            </div>
            
            <!-- Form Login - Lebar 1/3, lebih ramping -->
            <div class="bg-white/95 backdrop-blur-md p-6 rounded-2xl shadow-2xl border border-white/20 lg:col-span-1">
                <div class="text-center">
                    <div class="mx-auto h-16 w-16 rounded-full bg-white shadow-lg p-2 mb-3 animate-float">
                        <img class="h-full w-full object-contain" src="./images/logo.png" alt="Logo Klinik">
                    </div>
                    <h2 class="text-xl font-bold text-gray-900 tracking-tight">
                        Selamat Datang
                    </h2>
                    <p class="text-sm text-gray-600 font-medium mt-1">
                        Sistem Informasi EMCU
                    </p>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Klinik Utama Bhina Migas
                    </p>
                </div>

                <form class="mt-4 space-y-3" method="POST">
                    <div class="space-y-2">
                        <div>
                            <label for="username" class="block text-xs font-medium text-gray-700 mb-1">Username</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-user text-gray-400 text-sm"></i>
                                </div>
                                <input id="username" name="username" type="text" required 
                                    class="input-focus-effect block w-full pl-9 pr-3 py-2 border border-gray-200 rounded-lg placeholder-gray-400 focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500 transition-all duration-200 text-sm <?= ($login_attempted && !empty($error_message) && strpos($error_message, 'Username') !== false) ? 'input-error' : '' ?>"
                                    placeholder="Masukkan username" value="<?= $login_attempted ? htmlspecialchars($_POST['username'] ?? '') : '' ?>">
                            </div>
                        </div>
                        <div>
                            <label for="password" class="block text-xs font-medium text-gray-700 mb-1">Password</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-lock text-gray-400 text-sm"></i>
                                </div>
                                <input id="password" name="password" type="password" required 
                                    class="input-focus-effect block w-full pl-9 pr-10 py-2 border border-gray-200 rounded-lg placeholder-gray-400 focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500 transition-all duration-200 text-sm <?= ($login_attempted && !empty($error_message) && strpos($error_message, 'Password') !== false) ? 'input-error' : '' ?>"
                                    placeholder="Masukkan password">
                                <button type="button" class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-500" id="togglePassword">
                                    <i class="fas fa-eye-slash text-xs"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Math Captcha -->
                    <div>
                        <label for="captcha_answer" class="block text-xs font-medium text-gray-700 mb-1">Verifikasi Keamanan</label>
                        <div class="captcha-container">
                            <span class="captcha-question text-sm"><?= $math_captcha ?></span>
                            <i class="fas fa-sync-alt captcha-refresh text-sm" id="refreshCaptcha" title="Refresh Captcha"></i>
                        </div>
                        <input id="captcha_answer" name="captcha_answer" type="number" required 
                            class="input-focus-effect block w-full mt-2 pl-9 pr-3 py-2 border border-gray-200 rounded-lg placeholder-gray-400 focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500 transition-all duration-200 text-sm <?= ($login_attempted && !empty($error_message) && strpos($error_message, 'captcha') !== false) ? 'input-error' : '' ?>"
                            placeholder="Jawaban">
                    </div>

                    <div class="pt-1">
                        <button type="submit" class="btn-hover-effect group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-gradient-to-r from-blue-600 to-cyan-600 hover:from-blue-700 hover:to-cyan-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-all duration-200">
                            <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                                <svg class="h-4 w-4 text-blue-300 group-hover:text-blue-200" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            Login
                        </button>
                    </div>
                </form>

                <!-- Mobile Diagram (only shown on mobile) -->
                <div class="mt-4 lg:hidden">
                    <div class="bg-gradient-to-r from-blue-600 to-cyan-600 rounded-xl p-3 text-white">
                        <h3 class="font-bold text-base mb-2 flex items-center">
                            <i class="fas fa-project-diagram mr-2 text-sm"></i>
                            Alur Login EMCU
                        </h3>
                        <div class="space-y-2">
                            <div class="flex items-start">
                                <div class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-bold text-xs mr-2 mt-0.5 flex-shrink-0">1</div>
                                <div>
                                    <p class="font-medium text-xs">Masukkan Kredensial</p>
                                    <p class="text-xs opacity-90">Silakan memasukkan username dan password yang telah diberikan.</p>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <div class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-bold text-xs mr-2 mt-0.5 flex-shrink-0">2</div>
                                <div>
                                    <p class="font-medium text-xs">Verifikasi Keamanan</p>
                                    <p class="text-xs opacity-90">Selesaikan soal matematika sebagai CAPTCHA.</p>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <div class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-bold text-xs mr-2 mt-0.5 flex-shrink-0">3</div>
                                <div>
                                    <p class="font-medium text-xs">Lupa Kata Sandi?</p>
                                    <p class="text-xs opacity-90">Hubungi: <strong>0823-2270-1286</strong></p>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <div class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-bold text-xs mr-2 mt-0.5 flex-shrink-0">4</div>
                                <div>
                                    <p class="font-medium text-xs">Hak Akses</p>
                                    <p class="text-xs opacity-90">Hanya untuk perusahaan mitra Bhina Migas Medical Center.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 text-center text-xs text-gray-500">
                    <div class="flex justify-center space-x-2 mb-1">
                        <a href="index.php#tentang" class="text-primary-600 hover:text-primary-500 font-medium">Tentang Kami</a>
                        <span class="text-gray-300">•</span>
                        <a href="#" onclick="openModal('terms')" class="text-primary-600 hover:text-primary-500 font-medium">Syarat</a>
                        <span class="text-gray-300">•</span>
                        <a href="#" onclick="openModal('privacy')" class="text-primary-600 hover:text-primary-500 font-medium">Privasi</a>
                    </div>
                    <p class="mt-1 text-xs font-medium">
                        Butuh bantuan?
                        <a href="tel:082322701286" class="text-primary-600 hover:text-primary-500 font-semibold ml-1">
                            0823-2270-1286
                        </a>
                    </p>
                    <p class="mt-1 text-[10px] text-gray-400">
                        &copy; <?= date('Y') ?> Klinik Utama Bhina Migas. All rights reserved.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Container -->
    <div id="policyModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal()">&times;</span>
            <div id="modalContent" class="policy-content"></div>
        </div>
    </div>

    <script>
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            } else {
                passwordInput.type = 'password';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            }
        });

        // Refresh captcha
        document.getElementById('refreshCaptcha').addEventListener('click', function() {
            location.reload();
        });

        // Close notification function with animation
        function closeNotification(notificationId) {
            const notification = document.getElementById(notificationId);
            if (notification) {
                notification.classList.add('hiding');
                
                setTimeout(() => {
                    notification.remove();
                }, 300);
            }
        }

        // Auto-close notifications after specified time
        document.addEventListener('DOMContentLoaded', function() {
            const errorNotification = document.getElementById('error-notification');
            if (errorNotification) {
                const delay = parseInt(errorNotification.getAttribute('data-auto-close')) || 2000;
                setTimeout(() => {
                    if (errorNotification.parentNode) {
                        errorNotification.classList.add('hiding');
                        setTimeout(() => {
                            if (errorNotification.parentNode) {
                                errorNotification.remove();
                            }
                        }, 300);
                    }
                }, delay);
            }
        });

        // Modal Functions
        function openModal(type) {
            const modal = document.getElementById('policyModal');
            const modalContent = document.getElementById('modalContent');
            
            if (type === 'terms') {
                modalContent.innerHTML = `
                    <div class="policy-section">
                        <h2 class="policy-title">Syarat dan Ketentuan Layanan</h2>
                        <div class="policy-text">
                            <p>Selamat datang di Sistem Informasi EMCU Klinik Utama Bhina Migas. Dengan mengakses dan menggunakan sistem ini, Anda menyetujui syarat dan ketentuan yang berlaku.</p>
                            
                            <h3 class="font-semibold mt-4 mb-2">1. Penggunaan Sistem</h3>
                            <p>Sistem ini dimaksudkan untuk digunakan oleh pasien, perusahaan, staf medis, dan administrator yang telah terdaftar secara resmi di Klinik Utama Bhina Migas.</p>
                            
                            <h3 class="font-semibold mt-4 mb-2">2. Keamanan Akun</h3>
                            <p>Anda bertanggung jawab untuk menjaga kerahasiaan informasi login Anda dan tidak membagikannya kepada pihak ketiga.</p>
                            
                            <h3 class="font-semibold mt-4 mb-2">3. Privasi Data</h3>
                            <p>Kami berkomitmen untuk melindungi privasi dan keamanan data medis Anda sesuai dengan peraturan yang berlaku.</p>
                        </div>
                    </div>
                `;
            } else if (type === 'privacy') {
                modalContent.innerHTML = `
                    <div class="policy-section">
                        <h2 class="policy-title">Kebijakan Privasi</h2>
                        <div class="policy-text">
                            <p>Kebijakan privasi ini menjelaskan bagaimana Klinik Utama Bhina Migas mengumpulkan, menggunakan, dan melindungi informasi pribadi Anda saat menggunakan Sistem Informasi EMCU.</p>
                            
                            <h3 class="font-semibold mt-4 mb-2">1. Pengumpulan Data</h3>
                            <p>Kami mengumpulkan informasi pribadi yang Anda berikan secara sukarela saat mendaftar atau menggunakan layanan kami.</p>
                            
                            <h3 class="font-semibold mt-4 mb-2">2. Penggunaan Data</h3>
                            <p>Informasi yang kami kumpulkan digunakan untuk menyediakan layanan kesehatan, mengelola janji temu, dan meningkatkan kualitas pelayanan kami.</p>
                            
                            <h3 class="font-semibold mt-4 mb-2">3. Perlindungan Data</h3>
                            <p>Kami menerapkan langkah-langkah keamanan yang sesuai untuk melindungi informasi pribadi Anda dari akses tidak sah.</p>
                        </div>
                    </div>
                `;
            }
            
            modal.style.display = 'block';
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            document.getElementById('policyModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // Close modal when clicking outside content
        window.onclick = function(event) {
            const modal = document.getElementById('policyModal');
            if (event.target == modal) {
                closeModal();
            }
        }

        // Close modal with ESC key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal();
            }
        });
    </script>
</body>
</html>
