<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EMCU - Klinik Utama Bhina Migas | Medical Check Up Profesional</title>

<!-- Favicon untuk browser modern -->
<link rel="icon" type="image/png" sizes="32x32" href="images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="images/favicon-16x16.png">

<!-- Apple Touch Icon (untuk iOS) -->
<link rel="apple-touch-icon" sizes="180x180" href="images/apple-touch-icon.png">

<!-- Android Chrome -->
<link rel="manifest" href="site.webmanifest">
<link rel="mask-icon" href="images/safari-pinned-tab.svg" color="#0b3d91">

<!-- Microsoft Tiles -->
<meta name="msapplication-TileColor" content="#0b3d91">
<meta name="theme-color" content="#0b3d91">
  <meta name="description" content="Layanan Medical Check Up profesional dengan peralatan medis terkini dan tim dokter spesialis berpengalaman di Klinik Utama Bhina Migas">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/aos@2.3.1/dist/aos.css">
  <style>
    :root {
      --primary: #0B3D91;
      --primary-dark: #062561;
      --primary-light: #1E5BA8;
      --secondary: #4A90E2;
      --accent: #00A8E8;
      --light: #F0F4F8;
      --white: #FFFFFF;
      --dark: #1A1A2E;
      --gray: #64748B;
      --gray-light: #E2E8F0;
      --gradient-primary: linear-gradient(135deg, #0B3D91 0%, #4A90E2 100%);
      --gradient-secondary: linear-gradient(135deg, #4A90E2 0%, #00A8E8 100%);
      --shadow-sm: 0 2px 4px rgba(0, 0, 0, 0.05);
      --shadow-md: 0 4px 8px rgba(0, 0, 0, 0.08);
      --shadow-lg: 0 10px 20px rgba(0, 0, 0, 0.1);
      --shadow-xl: 0 20px 30px rgba(0, 0, 0, 0.12);
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Inter', 'Plus Jakarta Sans', sans-serif;
      background-color: var(--white);
      color: var(--dark);
      line-height: 1.6;
      padding-top: 80px;
      overflow-x: hidden;
      font-weight: 400;
    }
    
    h1, h2, h3, h4, h5, h6 {
      font-weight: 700;
      line-height: 1.3;
    }
    
    /* Custom Scrollbar */
    ::-webkit-scrollbar {
      width: 8px;
    }
    
    ::-webkit-scrollbar-track {
      background: var(--light);
    }
    
    ::-webkit-scrollbar-thumb {
      background: var(--secondary);
      border-radius: 4px;
    }
    
    ::-webkit-scrollbar-thumb:hover {
      background: var(--primary);
    }
    
    /* Professional Navbar */
    .navbar {
      background-color: var(--white);
      padding: 15px 0;
      box-shadow: var(--shadow-sm);
      position: fixed;
      top: 0;
      width: 100%;
      z-index: 1000;
      transition: all 0.3s ease;
    }
    
    .navbar.scrolled {
      padding: 10px 0;
      box-shadow: var(--shadow-md);
    }
    
    .navbar-brand {
      font-weight: 700;
      font-size: 1.6rem;
      color: var(--primary) !important;
      letter-spacing: -0.5px;
      display: flex;
      align-items: center;
      transition: all 0.3s ease;
    }
    
    .navbar-brand img {
      height: 36px;
      margin-right: 10px;
    }
    
    .navbar-brand span {
      color: var(--secondary);
    }
    
    .nav-link {
      color: var(--dark) !important;
      font-weight: 500;
      margin: 0 8px;
      padding: 10px 16px !important;
      border-radius: 6px;
      transition: all 0.3s ease;
      position: relative;
    }
    
    .nav-link:not(.primary-btn):after {
      content: '';
      position: absolute;
      width: 0;
      height: 2px;
      bottom: 8px;
      left: 16px;
      background: var(--secondary);
      transition: width 0.3s ease;
    }
    
    .nav-link:hover:not(.primary-btn):after, 
    .nav-link.active:not(.primary-btn):after {
      width: calc(100% - 32px);
    }
    
    .nav-link:hover, .nav-link.active {
      color: var(--secondary) !important;
      background-color: rgba(74, 144, 226, 0.05);
    }
    
    .nav-link.primary-btn {
      background: var(--gradient-primary);
      color: var(--white) !important;
      padding: 10px 24px !important;
      box-shadow: var(--shadow-sm);
      transition: all 0.3s ease;
      border: none;
      border-radius: 6px;
      font-weight: 600;
    }
    
    .nav-link.primary-btn:hover {
      transform: translateY(-2px);
      box-shadow: var(--shadow-md);
      background: var(--gradient-secondary);
      color: var(--white) !important;
    }
    
    .navbar-toggler {
      border: none;
      padding: 0.5rem;
      background-color: transparent;
    }
    
    .navbar-toggler:focus {
      box-shadow: none;
    }
    
    .navbar-toggler-icon {
      background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba%2811, 61, 145, 1%29' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
    }
    
    /* HERO SECTION dengan background gambar */
    .hero-section {
      background-color: var(--primary);
      background-image: url('images/bhina.png');
      background-size: cover;
      background-position: center right;
      background-repeat: no-repeat;
      padding: 80px 0;
      color: var(--white);
      position: relative;
      overflow: hidden;
    }
    
    .hero-section::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: linear-gradient(135deg, rgba(11, 61, 145, 0.95) 0%, rgba(74, 144, 226, 0.9) 100%);
      z-index: 1;
    }
    
    .hero-content {
      position: relative;
      z-index: 2;
    }
    
    .hero-title {
      font-size: 3.2rem;
      font-weight: 700;
      line-height: 1.2;
      margin-bottom: 24px;
    }
    
    .hero-subtitle {
      font-size: 1.2rem;
      font-weight: 400;
      margin-bottom: 32px;
      max-width: 600px;
      opacity: 0.9;
    }
    
    .btn-hero {
      background-color: var(--white);
      color: var(--primary) !important;
      padding: 14px 32px;
      border-radius: 6px;
      font-weight: 600;
      font-size: 1rem;
      border: none;
      transition: all 0.3s ease;
      display: inline-block;
      text-decoration: none;
      box-shadow: var(--shadow-md);
    }
    
    .btn-hero:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow-lg);
      color: var(--primary) !important;
    }
    
    .btn-outline-hero {
      background-color: transparent;
      color: var(--white) !important;
      border: 2px solid var(--white);
      padding: 14px 32px;
      border-radius: 6px;
      font-weight: 600;
      font-size: 1rem;
      transition: all 0.3s ease;
      display: inline-block;
      text-decoration: none;
      margin-left: 12px;
    }
    
    .btn-outline-hero:hover {
      background-color: var(--white);
      color: var(--primary) !important;
      transform: translateY(-3px);
      box-shadow: var(--shadow-lg);
    }
    
    .badge-primary {
      background-color: rgba(255, 255, 255, 0.2);
      color: var(--white);
      padding: 8px 16px;
      border-radius: 50px;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      border: 1px solid rgba(255, 255, 255, 0.3);
      font-size: 0.9rem;
      backdrop-filter: blur(5px);
    }
    
    .badge-primary i {
      margin-right: 8px;
      font-size: 0.9rem;
    }
    
    /* Layanan Slider Styles */
    .layanan-slider-container {
      border-radius: 12px;
      overflow: hidden;
      box-shadow: var(--shadow-xl);
      height: 520px;
      position: relative;
      z-index: 10;
    }
    
    .layanan-slide {
      background: white;
      height: 100%;
      border-radius: 12px;
      overflow: hidden;
      display: flex;
      flex-direction: column;
    }
    
    .slide-img-container {
      height: 240px;
      overflow: hidden;
      flex-shrink: 0;
    }
    
    .slide-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.5s ease;
    }
    
    .carousel-item:hover .slide-img {
      transform: scale(1.05);
    }
    
    .slide-content {
      background: white;
      display: flex;
      flex-direction: column;
      padding: 25px;
      flex-grow: 1;
    }
    
    .slide-title {
      font-size: 1.4rem;
      font-weight: 700;
      margin-bottom: 12px;
      color: var(--primary) !important;
    }
    
    .slide-desc {
      color: var(--gray);
      line-height: 1.6;
      margin-bottom: 16px;
      flex-grow: 1;
    }
    
    .slide-features {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: auto;
    }
    
    .carousel-indicators {
      bottom: 10px;
    }
    
    .carousel-indicators button {
      width: 10px;
      height: 10px;
      border-radius: 50%;
      background-color: rgba(255, 255, 255, 0.5);
      border: 2px solid transparent;
      margin: 0 4px;
    }
    
    .carousel-indicators button.active {
      background-color: var(--white);
      border-color: var(--secondary);
    }
    
    .carousel-control-prev,
    .carousel-control-next {
      width: 45px;
      height: 45px;
      background-color: rgba(11, 61, 145, 0.9);
      border-radius: 50%;
      top: 50%;
      transform: translateY(-50%);
      opacity: 0.9;
      transition: all 0.3s ease;
    }
    
    .carousel-control-prev:hover,
    .carousel-control-next:hover {
      background-color: var(--primary);
      opacity: 1;
    }
    
    .carousel-control-prev {
      left: 15px;
    }
    
    .carousel-control-next {
      right: 15px;
    }
    
    .carousel-control-prev-icon,
    .carousel-control-next-icon {
      width: 22px;
      height: 22px;
    }
    
    .slide-counter {
      color: var(--white);
      font-size: 0.9rem;
      text-align: center;
      margin-top: 15px;
      background-color: rgba(0,0,0,0.2);
      padding: 5px 10px;
      border-radius: 20px;
      display: inline-block;
    }
    
    /* PARTNER SECTION */
    .partner-section {
      padding: 50px 0;
      background-color: var(--light);
      position: relative;
      overflow: hidden;
      margin-top: 0;
      border-bottom: none;
    }
    
    .partner-section::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: var(--gradient-primary);
    }
    
    .partner-section .container {
      max-width: 1200px;
      position: relative;
      z-index: 2;
    }
    
    .partner-title {
      text-align: center;
      color: var(--primary);
      font-size: 1.8rem;
      font-weight: 700;
      margin-bottom: 40px;
      text-transform: none;
      letter-spacing: 0;
      position: relative;
      display: inline-block;
      left: 50%;
      transform: translateX(-50%);
    }
    
    .partner-title::after {
      content: '';
      position: absolute;
      bottom: -10px;
      left: 50%;
      transform: translateX(-50%);
      width: 60px;
      height: 3px;
      background: var(--gradient-primary);
      border-radius: 2px;
    }
    
    .partner-logos {
      display: flex;
      justify-content: center;
      align-items: center;
      flex-wrap: wrap;
      gap: 40px;
      padding: 20px 0;
    }
    
    .partner-logo-item {
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
      transition: all 0.4s ease;
      padding: 20px;
      border-radius: 12px;
      width: 200px;
      height: 180px;
      justify-content: center;
      background-color: var(--white);
      box-shadow: var(--shadow-sm);
      border: 1px solid rgba(11, 61, 145, 0.1);
      position: relative;
      overflow: hidden;
    }
    
    .partner-logo-item::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: var(--gradient-primary);
      transform: scaleX(0);
      transition: transform 0.3s ease;
    }
    
    .partner-logo-item:hover {
      transform: translateY(-8px);
      box-shadow: var(--shadow-lg);
      border-color: var(--primary-light);
      background-color: var(--white);
    }
    
    .partner-logo-item:hover::before {
      transform: scaleX(1);
    }
    
    .partner-logo-img {
      height: 80px;
      width: auto;
      margin-bottom: 15px;
      object-fit: contain;
      transition: all 0.4s ease;
      filter: grayscale(0%);
      opacity: 1;
    }
    
    .partner-logo-item:hover .partner-logo-img {
      transform: scale(1.05);
    }
    
    .partner-logo-name {
      font-size: 1rem;
      color: var(--dark);
      font-weight: 600;
      margin-top: 10px;
      transition: color 0.3s ease;
    }
    
    .partner-logo-item:hover .partner-logo-name {
      color: var(--primary);
    }
    
    .partner-description {
      text-align: center;
      color: var(--gray);
      max-width: 800px;
      margin: 0 auto 40px;
      font-size: 1.1rem;
      line-height: 1.6;
    }
    
    /* Sections */
    .section {
      padding: 80px 0;
      position: relative;
    }
    
    .section-title {
      font-size: 2.4rem;
      font-weight: 700;
      margin-bottom: 20px;
      color: var(--dark);
      position: relative;
      display: inline-block;
    }
    
    .section-title:after {
      content: '';
      position: absolute;
      bottom: -10px;
      left: 0;
      width: 60px;
      height: 3px;
      background: var(--gradient-primary);
      border-radius: 2px;
    }
    
    .section-title.center:after {
      left: 50%;
      transform: translateX(-50%);
    }
    
    .section-subtitle {
      color: var(--gray);
      margin-bottom: 50px;
      max-width: 700px;
      margin-left: auto;
      margin-right: auto;
      font-size: 1.1rem;
      line-height: 1.7;
    }
    
    /* Cards */
    .card {
      border: none;
      border-radius: 12px;
      box-shadow: var(--shadow-sm);
      transition: all 0.3s ease;
      overflow: hidden;
      margin-bottom: 30px;
      border: 1px solid rgba(0,0,0,0.05);
      position: relative;
      background-color: var(--white);
    }
    
    .card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
    }
    
    .card-header {
      background-color: var(--white);
      color: var(--dark);
      font-weight: 600;
      font-size: 1.3rem;
      padding: 20px;
      text-align: center;
      border-bottom: 1px solid rgba(0,0,0,0.05);
    }
    
    .card-body {
      padding: 24px;
    }
    
    /* Layanan Medical Checkup Cards */
    .layanan-card {
      border: none;
      border-radius: 12px;
      box-shadow: var(--shadow-sm);
      transition: all 0.3s ease;
      overflow: hidden;
      margin-bottom: 30px;
      background: white;
      height: 100%;
    }
    
    .layanan-card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
    }
    
    .layanan-card img {
      height: 180px;
      object-fit: cover;
      width: 100%;
    }
    
    .layanan-card .card-body {
      padding: 20px;
    }
    
    .layanan-card .card-title {
      font-family: 'Poppins', 'Inter', sans-serif;
      font-weight: 700;
      color: var(--dark);
      margin-bottom: 12px;
    }
    
    .layanan-card .card-text {
      font-family: 'Roboto', 'Open Sans', sans-serif;
      font-weight: 400;
      color: var(--gray);
      line-height: 1.6;
    }
    
    /* Tentang Kami Section */
    .about-section {
      position: relative;
      overflow: hidden;
      background-color: #f8f9fa;
      padding: 80px 0;
    }
    
    .about-content {
      position: relative;
      z-index: 2;
    }
    
    .about-content p {
      margin-bottom: 1.5rem;
      color: var(--gray);
      line-height: 1.7;
      font-size: 1.1rem;
    }
    
    /* Legal Card */
    .legal-card {
      border-left: 4px solid var(--primary);
      border-radius: 12px;
      box-shadow: var(--shadow-md);
      transition: all 0.3s ease;
      margin-bottom: 40px;
      background-color: var(--white);
      overflow: hidden;
      position: relative;
    }
    
    .legal-card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
    }
    
    .legal-logo-container {
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 15px;
      height: 100%;
    }
    
    .legal-content {
      padding: 20px;
    }
    
    .legal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
      flex-wrap: wrap;
    }
    
    .legal-number {
      margin-left: 15px;
    }
    
    .legal-number .badge {
      font-size: 0.9rem;
      padding: 8px 12px;
      border-radius: 20px;
      background-color: var(--primary);
      font-weight: 500;
    }
    
    .legal-body {
      line-height: 1.7;
    }
    
    /* About Content */
    .about-header {
      margin-bottom: 25px;
      position: relative;
    }
    
    .about-header h3 {
      color: var(--primary);
      font-weight: 700;
      position: relative;
      display: inline-block;
      padding-bottom: 10px;
    }
    
    .about-header h3:after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      width: 60px;
      height: 3px;
      background: var(--gradient-primary);
      border-radius: 2px;
    }
    
    .about-body {
      padding: 20px 0;
    }
    
    .about-body p:last-child strong {
      color: var(--primary);
      font-weight: 600;
    }
    
    /* Feature List */
    .feature-list {
      list-style: none;
      padding: 0;
    }
    
    .feature-list li {
      display: flex;
      align-items: flex-start;
      margin-bottom: 1.5rem;
      background: rgba(255,255,255,0.9);
      padding: 1.5rem;
      border-radius: 12px;
      transition: all 0.3s ease;
      box-shadow: var(--shadow-sm);
      border: 1px solid rgba(0,0,0,0.05);
    }
    
    .feature-list li:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
      border-color: var(--secondary);
    }
    
    .feature-icon {
      font-size: 1.5rem;
      color: var(--secondary);
      margin-right: 1.5rem;
      min-width: 40px;
      padding-top: 5px;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 50px;
      height: 50px;
      border-radius: 50%;
      background-color: rgba(74, 144, 226, 0.1);
      transition: all 0.3s ease;
    }
    
    .feature-list li:hover .feature-icon {
      background-color: var(--gradient-primary);
      color: white;
    }
    
    .feature-list h5 {
      color: var(--primary);
      margin-bottom: 0.5rem;
      font-weight: 600;
      font-size: 1.2rem;
    }
    
    .feature-list p {
      color: var(--gray);
      margin-bottom: 0;
      line-height: 1.6;
    }
    
    /* Card Customization */
    .card-header-custom {
      padding-bottom: 15px;
      margin-bottom: 20px;
      border-bottom: 1px solid rgba(0,0,0,0.05);
      position: relative;
    }
    
    .card-header-custom h5 {
      color: var(--primary);
      font-weight: 700;
      position: relative;
      display: inline-block;
    }
    
    .card-header-custom h5:after {
      content: '';
      position: absolute;
      bottom: -15px;
      left: 50%;
      transform: translateX(-50%);
      width: 60px;
      height: 3px;
      background: var(--gradient-primary);
      border-radius: 2px;
    }
    
    .card-content-custom {
      padding-top: 10px;
    }
    
    /* Package Cards */
    .package-card {
      border: none;
      border-radius: 12px;
      overflow: hidden;
      transition: all 0.3s ease;
      height: 100%;
      position: relative;
      background-color: var(--white);
      box-shadow: var(--shadow-sm);
    }
    
    .package-card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
    }
    
    .package-card.popular {
      border: 2px solid var(--primary);
      position: relative;
      transform: scale(1.02);
    }
    
    .popular-badge {
      position: absolute;
      top: -10px;
      right: 20px;
      background: var(--gradient-primary);
      color: white;
      padding: 5px 16px;
      border-radius: 50px;
      font-weight: 600;
      font-size: 0.8rem;
      box-shadow: var(--shadow-md);
      z-index: 10;
    }
    
    .package-header {
      background-color: var(--primary);
      color: white;
      padding: 20px;
      text-align: center;
    }
    
    .package-price {
      color: var(--primary);
      font-weight: 700;
      font-size: 2.4rem;
      margin: 16px 0;
      text-align: center;
    }
    
    .package-price span {
      font-size: 1rem;
      color: var(--gray);
      font-weight: 500;
    }
    
    .package-features {
      list-style: none;
      padding: 0;
      margin: 0;
    }
    
    .package-features li {
      padding: 12px 0;
      position: relative;
      padding-left: 32px;
      color: var(--gray);
      border-bottom: 1px dashed rgba(0,0,0,0.1);
    }
    
    .package-features li:last-child {
      border-bottom: none;
    }
    
    .package-features li:before {
      content: '\f00c';
      font-family: 'Font Awesome 6 Free';
      font-weight: 900;
      color: var(--secondary);
      position: absolute;
      left: 0;
      top: 12px;
      font-size: 1.1rem;
    }
    
    .btn-package {
      background: var(--gradient-primary);
      color: white;
      width: 100%;
      padding: 14px;
      font-weight: 600;
      border-radius: 6px;
      margin-top: 20px;
      transition: all 0.3s ease;
      border: none;
      box-shadow: var(--shadow-sm);
    }
    
    .btn-package:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
      background: var(--gradient-secondary);
    }
    
    /* Equipment Section */
    .equipment-section {
      background-color: var(--light);
      position: relative;
      overflow: hidden;
    }
    
    .equipment-card {
      background: var(--white);
      border-radius: 12px;
      overflow: hidden;
      box-shadow: var(--shadow-sm);
      transition: all 0.3s ease;
      height: 100%;
      border: 1px solid rgba(0,0,0,0.05);
      position: relative;
    }
    
    .equipment-card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
    }
    
    .equipment-img {
      height: 200px;
      object-fit: cover;
      width: 100%;
      transition: all 0.5s ease;
    }
    
    .equipment-card:hover .equipment-img {
      transform: scale(1.03);
    }
    
    .equipment-title {
      font-weight: 600;
      color: var(--dark);
      margin: 16px 0 8px;
      font-size: 1.4rem;
    }
    
    .equipment-content {
      padding: 20px;
    }
    
    /* Why Us Section */
    .why-us-item {
      background: var(--white);
      padding: 30px 25px;
      border-radius: 12px;
      box-shadow: var(--shadow-sm);
      margin-bottom: 30px;
      height: 100%;
      transition: all 0.3s ease;
      border: 1px solid rgba(0,0,0,0.05);
      text-align: center;
    }
    
    .why-us-item:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-lg);
      border-color: var(--secondary);
    }
    
    .why-us-icon {
      font-size: 2.4rem;
      color: var(--secondary);
      margin-bottom: 24px;
      width: 80px;
      height: 80px;
      background-color: rgba(74, 144, 226, 0.05);
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.3s ease;
    }
    
    .why-us-item:hover .why-us-icon {
      background-color: var(--gradient-primary);
      color: white;
    }
    
    .why-us-title {
      font-weight: 600;
      color: var(--dark);
      margin-bottom: 16px;
      font-size: 1.4rem;
    }
    
    /* FAQ Section */
    .faq-section {
      background-color: var(--light);
    }
    
    .faq-category {
      margin-bottom: 30px;
    }
    
    .faq-category-title {
      font-size: 1.5rem;
      font-weight: 600;
      color: var(--primary);
      margin-bottom: 20px;
      padding-bottom: 10px;
      border-bottom: 2px solid var(--secondary);
    }
    
    .accordion-item {
      border: none;
      border-radius: 8px;
      margin-bottom: 15px;
      box-shadow: var(--shadow-sm);
      overflow: hidden;
      transition: all 0.3s ease;
    }
    
    .accordion-item:hover {
      box-shadow: var(--shadow-md);
    }
    
    .accordion-button {
      background-color: var(--white);
      color: var(--dark);
      font-weight: 600;
      padding: 18px 24px;
      box-shadow: none;
      transition: all 0.3s ease;
    }
    
    .accordion-button:not(.collapsed) {
      background-color: var(--primary);
      color: var(--white);
    }
    
    .accordion-button:focus {
      box-shadow: none;
      border: none;
    }
    
    .accordion-button::after {
      background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%230B3D91'%3e%3cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3e%3c/svg%3e");
      transition: transform 0.3s ease;
    }
    
    .accordion-button:not(.collapsed)::after {
      background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23FFFFFF'%3e%3cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3e%3c/svg%3e");
    }
    
    .accordion-body {
      padding: 20px 24px;
      color: var(--gray);
      line-height: 1.7;
    }
    
    /* CTA Section */
    .cta-section {
      background: var(--gradient-primary);
      color: white;
      padding: 80px 0;
      text-align: center;
      border-radius: 12px;
      overflow: hidden;
      position: relative;
      box-shadow: var(--shadow-lg);
    }
    
    .cta-section::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: radial-gradient(circle at 20% 50%, rgba(0, 168, 232, 0.2) 0%, transparent 50%);
      z-index: 1;
    }
    
    .cta-title {
      font-size: 2.4rem;
      font-weight: 700;
      margin-bottom: 24px;
      position: relative;
      z-index: 2;
    }
    
    .cta-subtitle {
      font-size: 1.2rem;
      opacity: 0.9;
      margin-bottom: 40px;
      max-width: 700px;
      margin-left: auto;
      margin-right: auto;
      position: relative;
      z-index: 2;
      line-height: 1.7;
    }
    
    .btn-cta {
      background-color: var(--white);
      color: var(--primary) !important;
      padding: 16px 40px;
      border-radius: 6px;
      font-weight: 600;
      font-size: 1.1rem;
      letter-spacing: -0.5px;
      transition: all 0.3s ease;
      box-shadow: var(--shadow-md);
      position: relative;
      overflow: hidden;
      border: none;
      z-index: 2;
    }
    
    .btn-cta:hover {
      color: var(--primary) !important;
      transform: translateY(-3px);
      box-shadow: var(--shadow-lg);
    }
    
    /* Form Styles */
    .form-check-mcu {
      background: rgba(255,255,255,0.95);
      padding: 40px;
      border-radius: 12px;
      box-shadow: var(--shadow-lg);
      max-width: 650px;
      margin: 0 auto;
    }
    
    .form-control-mcu {
      height: 50px;
      border-radius: 8px;
      border: 1px solid rgba(0,0,0,0.1);
      padding: 12px 16px;
      font-size: 1rem;
      transition: all 0.3s ease;
    }
    
    .form-control-mcu:focus {
      border-color: var(--secondary);
      box-shadow: 0 0 0 3px rgba(74, 144, 226, 0.2);
    }
    
    .btn-check-mcu {
      background: var(--gradient-primary);
      color: white;
      padding: 14px 30px;
      border-radius: 6px;
      font-weight: 600;
      font-size: 1rem;
      border: none;
      transition: all 0.3s ease;
      width: 100%;
    }
    
    .btn-check-mcu:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
      background: var(--gradient-secondary);
    }
    
    /* Footer */
    footer {
      background-color: var(--dark);
      color: white;
      padding: 80px 0 40px;
      position: relative;
    }
    
    footer::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 1px;
      background: linear-gradient(90deg, transparent, rgba(74, 144, 226, 0.5), transparent);
    }
    
    .footer-content {
      position: relative;
      z-index: 2;
    }
    
    .footer-logo {
      font-weight: 700;
      font-size: 1.6rem;
      margin-bottom: 24px;
      display: inline-block;
      color: white;
    }
    
    .footer-logo span {
      color: var(--secondary);
    }
    
    .footer-about {
      color: rgba(255,255,255,0.7);
      margin-bottom: 24px;
      line-height: 1.7;
    }
    
    .footer-links h5 {
      font-weight: 600;
      margin-bottom: 24px;
      color: white;
      font-size: 1.2rem;
      position: relative;
      padding-bottom: 12px;
    }
    
    .footer-links h5:after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      width: 40px;
      height: 2px;
      background: var(--gradient-secondary);
    }
    
    .footer-links ul {
      list-style: none;
      padding: 0;
    }
    
    .footer-links li {
      margin-bottom: 12px;
    }
    
    .footer-links a {
      color: rgba(255,255,255,0.7);
      text-decoration: none;
      transition: all 0.3s ease;
      display: inline-block;
    }
    
    .footer-links a:hover {
      color: white;
      transform: translateX(3px);
    }
    
    .footer-links a i {
      margin-right: 8px;
      width: 20px;
      text-align: center;
    }
    
    .social-icons a {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 40px;
      height: 40px;
      background: rgba(255,255,255,0.1);
      color: white;
      border-radius: 50%;
      margin-right: 12px;
      transition: all 0.3s ease;
    }
    
    .social-icons a:hover {
      background: var(--gradient-secondary);
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
    }
    
    .copyright {
      border-top: 1px solid rgba(255,255,255,0.1);
      padding-top: 24px;
      margin-top: 60px;
      color: rgba(255,255,255,0.5);
      position: relative;
      z-index: 2;
    }
    
    /* Utility Classes */
    .rounded-lg {
      border-radius: 12px;
    }
    
    .text-primary {
      color: var(--primary) !important;
    }
    
    .bg-light {
      background-color: var(--light) !important;
    }
    
    .bg-primary-gradient {
      background: var(--gradient-primary);
    }
    
    .text-gradient {
      background: var(--gradient-primary);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    
    .shadow-primary {
      box-shadow: var(--shadow-md);
    }
    
    /* Responsive */
    @media (max-width: 1200px) {
      .hero-title {
        font-size: 2.8rem;
      }
      
      .layanan-slider-container {
        height: 480px;
      }
      
      .slide-img-container {
        height: 220px;
      }
      
      .partner-logos {
        gap: 30px;
      }
      
      .partner-logo-item {
        width: 180px;
        height: 160px;
        padding: 15px;
      }
      
      .partner-logo-img {
        height: 70px;
      }
    }
    
    @media (max-width: 992px) {
      .hero-section {
        background-position: center;
      }
      
      .hero-img-container {
        margin-top: 40px;
      }
      
      .section-title {
        font-size: 2.2rem;
      }
      
      .layanan-slider-container {
        height: 450px;
      }
      
      .slide-img-container {
        height: 200px;
      }
      
      .slide-content {
        padding: 20px;
      }
      
      .slide-title {
        font-size: 1.2rem;
      }
    }
    
    @media (max-width: 768px) {
      body {
        padding-top: 70px;
      }
      
      .hero-section {
        background-position: center;
        padding: 60px 0;
      }
      
      .hero-title {
        font-size: 2.4rem;
      }
      
      .hero-subtitle {
        font-size: 1.1rem;
      }
      
      .section {
        padding: 60px 0;
      }
      
      .section-title {
        font-size: 2rem;
      }
      
      .cta-title {
        font-size: 2rem;
      }
      
      .form-check-mcu {
        padding: 30px 20px;
      }
      
      .layanan-slider-container {
        height: 420px;
        margin-top: 40px;
      }
      
      .slide-img-container {
        height: 180px;
      }
      
      .slide-desc {
        font-size: 0.95rem;
      }
      
      /* Partner logos responsive */
      .partner-section {
        padding: 40px 0;
      }
      
      .partner-title {
        font-size: 1.6rem;
        margin-bottom: 30px;
      }
      
      .partner-logos {
        gap: 20px;
      }
      
      .partner-logo-item {
        width: 150px;
        height: 140px;
        padding: 15px;
      }
      
      .partner-logo-img {
        height: 60px;
      }
      
      .partner-logo-name {
        font-size: 0.9rem;
      }
    }
    
    @media (max-width: 576px) {
      .hero-section {
        background-position: center;
      }
      
      .hero-title {
        font-size: 2rem;
      }
      
      .btn-hero, .btn-outline-hero {
        width: 100%;
        margin-bottom: 10px;
      }
      
      .section-title {
        font-size: 1.8rem;
      }
      
      .cta-title {
        font-size: 1.8rem;
      }
      
      .cta-subtitle {
        font-size: 1.1rem;
      }
      
      .layanan-slider-container {
        height: 380px;
      }
      
      .slide-img-container {
        height: 160px;
      }
      
      .slide-content {
        padding: 15px;
      }
      
      .carousel-control-prev,
      .carousel-control-next {
        width: 35px;
        height: 35px;
      }
      
      /* Partner logos mobile */
      .partner-logos {
        gap: 15px;
      }
      
      .partner-logo-item {
        width: 130px;
        height: 130px;
        padding: 12px;
      }
      
      .partner-logo-img {
        height: 50px;
      }
      
      .partner-logo-name {
        font-size: 0.85rem;
      }
    }
    
    @media (max-width: 480px) {
      .partner-logos {
        gap: 12px;
      }
      
      .partner-logo-item {
        width: 45%;
        height: auto;
        min-height: 120px;
        padding: 10px;
      }
    }
  </style>
</head>
<body>
<!-- Professional Navigation -->
<nav class="navbar navbar-expand-lg navbar-light">
  <div class="container">
    <a class="navbar-brand" href="#">
      <img src="images/logo.png" alt="Logo" class="img-fluid">
      EMCU<span>Bhinamigas</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item"><a class="nav-link active" href="#home">Beranda</a></li>
        <li class="nav-item"><a class="nav-link" href="#tentang-kami">Tentang Kami</a></li>
        <li class="nav-item"><a class="nav-link" href="#paket">Paket MCU</a></li>
        <li class="nav-item"><a class="nav-link" href="#peralatan">Peralatan</a></li>
        <li class="nav-item"><a class="nav-link" href="#layanan-mcu">Layanan MCU</a></li>
        <li class="nav-item"><a class="nav-link" href="#keunggulan">Keunggulan</a></li>
        <li class="nav-item"><a class="nav-link" href="#faq">FAQ</a></li>
        <li class="nav-item ms-lg-3 mt-2 mt-lg-0"><a class="nav-link primary-btn rounded-lg" href="login.php">Login</a></li>
      </ul>
    </div>
  </div>
</nav>

<!-- Hero Section dengan background gambar dan slider MCU -->
<section id="home" class="hero-section">
  <div class="container">
    <div class="row align-items-center">
      <div class="col-lg-6">
        <div class="hero-content" data-aos="fade-up" data-aos-duration="1000">
          <span class="badge badge-primary mb-4"><i class="fas fa-check-circle"></i> PJK3 Resmi Kemnaker RI</span>
          <h1 class="hero-title">Medical Check Up <span>Profesional</span></h1>
          <p class="hero-subtitle">Klinik Utama Bhina Migas menyediakan layanan pemeriksaan kesehatan menyeluruh dengan peralatan medis terkini dan tim dokter spesialis berpengalaman untuk kebutuhan individu dan perusahaan.</p>
          <div class="d-flex flex-wrap gap-3 mt-4">
            <a href="index.php?page=login" class="btn btn-hero">Mulai Sekarang</a>
            <a href="#paket" class="btn btn-outline-hero">Lihat Paket</a>
          </div>
        </div>
      </div>
      
      <!-- Slider Layanan MCU - 13 Slide -->
      <div class="col-lg-6">
        <div class="layanan-slider-container" data-aos="fade-left" data-aos-duration="1000" data-aos-delay="200">
          <div id="layananCarousel" class="carousel slide" data-bs-ride="carousel">
            <!-- Indicators -->
            <div class="carousel-indicators">
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="0" class="active"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="1"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="2"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="3"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="4"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="5"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="6"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="7"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="8"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="9"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="10"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="11"></button>
              <button type="button" data-bs-target="#layananCarousel" data-bs-slide-to="12"></button>
            </div>
            
            <!-- Slides -->
            <div class="carousel-inner rounded-lg">
              
              <!-- Slide 1: Pemeriksaan Fisik -->
              <div class="carousel-item active">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/pemfis.jpeg" class="slide-img" alt="Pemeriksaan Fisik">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Pemeriksaan Fisik</h3>
                    <p class="slide-desc">Evaluasi menyeluruh kondisi fisik oleh dokter spesialis, mencakup pemeriksaan tanda vital, antropometri, dan pemeriksaan sistem organ untuk mendeteksi kelainan fisik dini.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Tinggi/Berat</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Tanda Vital</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Sistem Organ</span>
                      <span class="badge bg-light text-dark mb-2">Status Gizi</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 2: Napfa Test -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/napfa.png" class="slide-img" alt="Napfa Test">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Napfa Test</h3>
                    <p class="slide-desc">Tes kebugaran jasmani komprehensif yang mengukur kemampuan fisik melalui serangkaian ujian standar seperti lari, sit-up, push-up, dan komponen kebugaran lainnya.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Ketahanan</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Kekuatan</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Kelenturan</span>
                      <span class="badge bg-light text-dark mb-2">Koordinasi</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 3: Harvard Step Test -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/harvard.png" class="slide-img" alt="Harvard Step Test">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Harvard Step Test</h3>
                    <p class="slide-desc">Tes kebugaran kardiovaskular dengan naik-turun step dalam durasi tertentu untuk mengukur kemampuan pemulihan denyut jantung setelah aktivitas fisik.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Kebugaran Jantung</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Pemulihan</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Ketahanan</span>
                      <span class="badge bg-light text-dark mb-2">Kapasitas Aerobik</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 4: Jakarta Cardiovascular Score -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/jakarta.png" class="slide-img" alt="Jakarta Cardiovascular Score">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Jakarta Cardiovascular Score</h3>
                    <p class="slide-desc">Sistem penilaian risiko penyakit kardiovaskular berdasarkan faktor risiko seperti usia, tekanan darah, kolesterol, dan kebiasaan merokok untuk pencegahan dini.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Risiko Jantung</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Skrining</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Pencegahan</span>
                      <span class="badge bg-light text-dark mb-2">Faktor Risiko</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 5: Survey Diagnostik Stress Kerja -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/stress.png" class="slide-img" alt="Survey Diagnostik Stress Kerja">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Survey Diagnostik Stress Kerja</h3>
                    <p class="slide-desc">Alat diagnostik untuk mengidentifikasi tingkat stres kerja berdasarkan faktor lingkungan kerja, tuntutan pekerjaan, dan dukungan sosial di tempat kerja.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Stres Kerja</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Kesehatan Mental</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Lingkungan Kerja</span>
                      <span class="badge bg-light text-dark mb-2">Kesejahteraan</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 6: SRQ-20 -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/dokter.png" class="slide-img" alt="SRQ-20">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">SRQ-20</h3>
                    <p class="slide-desc">Self-Reporting Questionnaire dengan 20 item untuk skrining gangguan mental umum seperti depresi, kecemasan, dan gejala somatik yang berhubungan dengan stres.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Kesehatan Mental</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Skrining</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Depresi</span>
                      <span class="badge bg-light text-dark mb-2">Kecemasan</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 7: SRQ-29 -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/srq29.png" class="slide-img" alt="SRQ-29">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">SRQ-29</h3>
                    <p class="slide-desc">Versi lengkap SRQ dengan 29 item untuk deteksi lebih komprehensif terhadap gangguan mental dan psikososial termasuk masalah emosional dan perilaku.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Psikososial</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Skrining Lengkap</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Gangguan Emosi</span>
                      <span class="badge bg-light text-dark mb-2">Evaluasi Psikis</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 8: Treadmill Test -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/treadmil.png" class="slide-img" alt="Treadmill Test">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Tes Treadmill</h3>
                    <p class="slide-desc">Tes kebugaran kardiovaskular untuk menilai kapasitas jantung dan paru-paru dalam menanggapi aktivitas fisik bertahap dengan monitoring EKG secara real-time.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Kebugaran Jantung</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Monitoring EKG</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Kapasitas Aerobik</span>
                      <span class="badge bg-light text-dark mb-2">Deteksi Iskemia</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 9: Audiometri -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/audiometri.png" class="slide-img" alt="Audiometri">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Audiometri</h3>
                    <p class="slide-desc">Pemeriksaan fungsi pendengaran untuk mendeteksi gangguan pendengaran dan menentukan ambang dengar pada berbagai frekuensi, penting untuk pekerja terpapar bising.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Fungsi Pendengaran</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Frekuensi</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Konduksi Udara</span>
                      <span class="badge bg-light text-dark mb-2">Konduksi Tulang</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 10: Laboratorium -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/lab.jpeg" class="slide-img" alt="Laboratorium">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Pemeriksaan Laboratorium</h3>
                    <p class="slide-desc">Analisis darah lengkap untuk menilai fungsi organ, deteksi penyakit metabolik, infeksi, dan kelainan sistemik melalui parameter hematologi dan kimia klinik.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Darah Lengkap</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Fungsi Hati</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Fungsi Ginjal</span>
                      <span class="badge bg-light text-dark mb-2">Profil Lipid</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 11: Radiologi -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/radiologi.jpeg" class="slide-img" alt="Radiologi">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Pemeriksaan Radiologi</h3>
                    <p class="slide-desc">Pencitraan diagnostik menggunakan sinar-X untuk mengevaluasi kondisi tulang, paru-paru, jantung, dan organ dalam lainnya dengan hasil yang akurat dan cepat.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Foto Thorax</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Tulang Belakang</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Organ Dada</span>
                      <span class="badge bg-light text-dark mb-2">Skrining Paru</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 12: USG -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/usg.png" class="slide-img" alt="USG">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Ultrasonografi (USG)</h3>
                    <p class="slide-desc">Pemeriksaan organ dalam menggunakan gelombang ultrasonik untuk mengevaluasi hati, ginjal, kantung empedu, limpa, dan organ reproduksi tanpa radiasi.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Organ Dalam</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Real-time</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Non-invasif</span>
                      <span class="badge bg-light text-dark mb-2">Diagnostik Akurat</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <!-- Slide 13: Spirometri -->
              <div class="carousel-item">
                <div class="layanan-slide">
                  <div class="slide-img-container">
                    <img src="assets/img/spirometri.png" class="slide-img" alt="Spirometri">
                  </div>
                  <div class="slide-content">
                    <h3 class="slide-title">Spirometri</h3>
                    <p class="slide-desc">Tes fungsi paru untuk mengukur kapasitas dan volume paru-paru, mendeteksi gangguan pernapasan seperti asma, PPOK, dan restriksi paru.</p>
                    <div class="slide-features">
                      <span class="badge bg-light text-dark me-2 mb-2">Fungsi Paru</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Kapasitas Vital</span>
                      <span class="badge bg-light text-dark me-2 mb-2">Volume Paru</span>
                      <span class="badge bg-light text-dark mb-2">Gangguan Pernapasan</span>
                    </div>
                  </div>
                </div>
              </div>
              
            </div>
            
            <!-- Controls -->
            <button class="carousel-control-prev" type="button" data-bs-target="#layananCarousel" data-bs-slide="prev">
              <span class="carousel-control-prev-icon" aria-hidden="true"></span>
              <span class="visually-hidden">Previous</span>
            </button>
            <button class="carousel-control-next" type="button" data-bs-target="#layananCarousel" data-bs-slide="next">
              <span class="carousel-control-next-icon" aria-hidden="true"></span>
              <span class="visually-hidden">Next</span>
            </button>
          </div>
          
          <!-- Slide Counter -->
          <div class="text-center mt-3">
            <div class="slide-counter">
              Slide <span id="currentSlide">1</span> dari <span id="totalSlides">13</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- PARTNER SECTION -->
<section class="partner-section">
  <div class="container">
    <h2 class="partner-title" data-aos="fade-up" data-aos-duration="800">Partner Terpercaya Kami</h2>
    
    <p class="partner-description" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">
      Kami bangga bekerja sama dengan perusahaan-perusahaan ternama dalam menyediakan layanan Medical Check Up berkualitas tinggi
    </p>
    
    <div class="partner-logos" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200">
      <!-- PPSDM Migas -->
      <div class="partner-logo-item">
        <img src="assets/img/ppsdm.jpeg" 
             alt="PPSDM Migas" 
             class="partner-logo-img"
             oncontextmenu="return false;"
             ondragstart="return false;">
        <span class="partner-logo-name">PPSDM Migas</span>
      </div>
      
      <!-- Pertamina -->
      <div class="partner-logo-item">
        <img src="assets/img/pertamina.png" 
             alt="Pertamina" 
             class="partner-logo-img"
             oncontextmenu="return false;"
             ondragstart="return false;">
        <span class="partner-logo-name">Pertamina</span>
      </div>
      
      <!-- PT Titis Sampoerna -->
      <div class="partner-logo-item">
        <img src="assets/img/titis.png" 
             alt="PT Titis Sampoerna" 
             class="partner-logo-img"
             oncontextmenu="return false;"
             ondragstart="return false;">
        <span class="partner-logo-name">PT Titis Sampoerna</span>
      </div>
      
      <!-- PT Pupuk Kujang -->
      <div class="partner-logo-item">
        <img src="assets/img/kujang.png" 
             alt="PT Pupuk Kujang" 
             class="partner-logo-img"
             oncontextmenu="return false;"
             ondragstart="return false;">
        <span class="partner-logo-name">PT Pupuk Kujang</span>
      </div>
      
      <!-- PEM Akamigas -->
      <div class="partner-logo-item">
        <img src="assets/img/pem.png" 
             alt="PEM Akamigas" 
             class="partner-logo-img"
             oncontextmenu="return false;"
             ondragstart="return false;">
        <span class="partner-logo-name">PEM Akamigas</span>
      </div>
    </div>
  </div>
</section>

<!-- Tentang Kami Section -->
<section id="tentang-kami" class="section about-section">
  <div class="container">
    <div class="row justify-content-center mb-5">
      <div class="col-lg-8 text-center">
        <h2 class="section-title center" data-aos="fade-up" data-aos-duration="800">Tentang MCU Bhina Migas</h2>
        <p class="section-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">Layanan pemeriksaan kesehatan profesional dengan standar tinggi untuk kebutuhan perusahaan dan individu</p>
      </div>
    </div>
    
    <!-- Legal Section -->
    <div class="legal-card px-4 py-4 mb-5" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200">
      <div class="row align-items-center">
        <div class="col-lg-2 text-center mb-4 mb-lg-0">
          <div class="legal-logo-container">
            <img src="images/pjk3.jpg" alt="Logo" class="img-fluid"
                 style="max-height: 220px;"
                 oncontextmenu="return false;"
                 ondragstart="return false;"
                 onselectstart="return false;">
          </div>
        </div>
        <div class="col-lg-10">
          <div class="legal-content">
            <div class="legal-header">
              <h5 class="text-primary font-weight-bold mb-3">Pengesahan PJK3 Bhina Migas Medical Center</h5>
              <div class="legal-number">
                <span class="badge bg-primary">No. 51.804/IAS.01.05/VI/2025</span>
              </div>
            </div>
            <div class="legal-body">
              <p class="mb-2">
                Berdasarkan <strong>Keputusan Direktur Jenderal Pembinaan Pengawasan Ketenagakerjaan dan Keselamatan dan Kesehatan Kerja, Kementerian Ketenagakerjaan Republik Indonesia</strong>, Bhina Migas Medical Center telah dinyatakan <strong>memenuhi persyaratan sebagai Perusahaan Jasa Keselamatan dan Kesehatan Kerja (PJK3)</strong>.
              </p>
              <p class="mb-0">
                Penetapan ini memberikan legalitas resmi kepada Bhina Migas Medical Center untuk menyelenggarakan layanan pemeriksaan kesehatan tenaga kerja, sesuai standar nasional dalam rangka mendukung implementasi K3 di lingkungan industri, perusahaan, dan instansi.
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <div class="row align-items-center mb-5">
      <div class="col-lg-6 mb-5 mb-lg-0">
        <div class="about-content" data-aos="fade-right" data-aos-duration="800" data-aos-delay="300">
          <div class="about-header">
            <h3 class="mb-4" style="color: var(--primary);">Tentang Kami</h3>
          </div>
          <div class="about-body">
            <p>
              Berdasarkan Peraturan Menteri Tenaga Kerja Nomor 4 Tahun 1995, PJK3 merupakan perusahaan yang mendapatkan izin dari Kemnaker untuk mendukung penerapan syarat-syarat Keselamatan dan Kesehatan Kerja (K3). Bhina Migas Medical Center telah memenuhi seluruh persyaratan tersebut secara resmi.
            </p>
            <p>
              Layanan PJK3 kami meliputi pemeriksaan kesehatan menyeluruh (Medical Check Up) bagi para pekerja dari berbagai sektor industri, guna mendeteksi dini penyakit akibat kerja dan memastikan kesiapan tenaga kerja secara medis.
            </p>
            <p class="mb-0">
              Melalui layanan pemeriksaan ini, <strong>Bhina Migas Medical Center</strong> berkomitmen untuk mendukung perusahaan dan industri dalam mengurangi risiko kecelakaan kerja, menciptakan lingkungan kerja yang sehat dan aman, serta meningkatkan efisiensi dan produktivitas kerja secara menyeluruh.
            </p>
          </div>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card border-0 shadow-primary" data-aos="fade-left" data-aos-duration="800" data-aos-delay="400">
          <div class="card-body p-4">
            <div class="card-header-custom">
              <h5 class="text-primary font-weight-bold mb-4 text-center">Layanan PJK3 Unggulan</h5>
            </div>
            <div class="card-content-custom">
              <ul class="feature-list">
                <li>
                  <div class="feature-icon">
                    <i class="fas fa-user-md"></i>
                  </div>
                  <div>
                    <h5>MCU Pre Employee</h5>
                    <p>Pemeriksaan kesehatan menyeluruh bagi calon tenaga kerja sebelum penempatan untuk memastikan kesiapan fisik dan mental.</p>
                  </div>
                </li>
                <li>
                  <div class="feature-icon">
                    <i class="fas fa-clinic-medical"></i>
                  </div>
                  <div>
                    <h5>MCU On Site</h5>
                    <p>Pemeriksaan dilakukan langsung di tempat kerja atas permintaan perusahaan dengan peralatan mobile kami.</p>
                  </div>
                </li>
                <li>
                  <div class="feature-icon">
                    <i class="fas fa-hard-hat"></i>
                  </div>
                  <div>
                    <h5>MCU Spesifik Pekerjaan</h5>
                    <p>Pemeriksaan khusus berdasarkan jenis pekerjaan untuk mendeteksi penyakit akibat kerja secara dini.</p>
                  </div>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Paket Section akan dimasukkan di sini -->
<?php include 'paket_web.php'; ?>

<!-- Equipment Section -->
<section id="peralatan" class="section equipment-section">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="section-title center" data-aos="fade-up" data-aos-duration="800">Peralatan Modern Kami</h2>
      <p class="section-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">Didukung dengan peralatan medis terkini untuk hasil pemeriksaan yang akurat</p>
    </div>
    <div class="row g-4">
      <div class="col-md-3 col-sm-6" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200">
        <div class="equipment-card">
          <img src="images/audio.jpeg" alt="Audiometri" class="equipment-img">
          <div class="equipment-content">
            <h3 class="equipment-title">Audiometri</h3>
            <p class="text-muted">Pemeriksaan untuk mengevaluasi ambang pendengaran seseorang terhadap berbagai frekuensi suara, mendeteksi gangguan pendengaran baik konduktif, sensorineural, maupun campuran.</p>
          </div>
        </div>
      </div>
      <div class="col-md-3 col-sm-6" data-aos="fade-up" data-aos-duration="800" data-aos-delay="300">
        <div class="equipment-card">
          <img src="images/treadmill.jpeg" alt="Treadmill" class="equipment-img">
          <div class="equipment-content">
            <h3 class="equipment-title">Treadmill</h3>
            <p class="text-muted">Pemeriksaan untuk menilai kemampuan fisik dan kapasitas fungsional jantung melalui aktivitas berjalan dengan tingkat kecepatan dan kemiringan yang meningkat secara bertahap.</p>
          </div>
        </div>
      </div>
      <div class="col-md-3 col-sm-6" data-aos="fade-up" data-aos-duration="800" data-aos-delay="400">
        <div class="equipment-card">
          <img src="images/ekg.jpeg" alt="EKG" class="equipment-img">
          <div class="equipment-content">
            <h3 class="equipment-title">EKG</h3>
            <p class="text-muted">Prosedur pemeriksaan non-invasif untuk merekam aktivitas listrik jantung, membantu mendeteksi berbagai gangguan kardiovaskular seperti aritmia, iskemia miokard, dan infark miokard.</p>
          </div>
        </div>
      </div>
      <div class="col-md-3 col-sm-6" data-aos="fade-up" data-aos-duration="800" data-aos-delay="500">
        <div class="equipment-card">
          <img src="images/rontgen.jpeg" alt="Rontgen" class="equipment-img">
          <div class="equipment-content">
            <h3 class="equipment-title">Rontgen</h3>
            <p class="text-muted">Pemeriksaan pencitraan untuk membantu mendiagnosis berbagai masalah kesehatan dalam tubuh seperti infeksi paru-paru, tumor, patah tulang dan masalah pada organ dalam lainnya.</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Layanan Medical Checkup Section -->
<section id="layanan-mcu" class="section bg-light">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="section-title center" data-aos="fade-up" data-aos-duration="800" style="font-family: 'Poppins', 'Inter', sans-serif; font-weight: 700;">Layanan Medical Checkup</h2>
      <p class="section-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100" style="font-family: 'Roboto', 'Open Sans', sans-serif; font-weight: 400;">Pemeriksaan lengkap untuk kebutuhan kesehatan Anda</p>
    </div>

    <div class="row g-4">
   <!-- Pemeriksaan Fisik -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/pemfis.jpeg"
         class="card-img-top"
         alt="Pemeriksaan Fisik"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Pemeriksaan Fisik</h5>
      <p class="card-text">Pemeriksaan menyeluruh kondisi fisik pasien oleh dokter, meliputi pengukuran tanda vital, pemeriksaan organ tubuh, dan evaluasi kesehatan umum.</p>
    </div>
  </div>
</div>

<!-- Napfa Test -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="150">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/napfa.png"
         class="card-img-top"
         alt="Napfa Test"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Napfa Test</h5>
      <p class="card-text">Tes kebugaran jasmani yang mengukur kemampuan fisik melalui serangkaian ujian seperti lari, sit-up, push-up, dan komponen kebugaran lainnya.</p>
    </div>
  </div>
</div>

<!-- Harvard Step Test -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/harvard.png"
         class="card-img-top"
         alt="Harvard Step Test"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Harvard Step Test</h5>
      <p class="card-text">Tes kebugaran kardiovaskular dengan naik-turun step dalam durasi tertentu untuk mengukur kemampuan pemulihan denyut jantung setelah aktivitas.</p>
    </div>
  </div>
</div>


      <!-- Jakarta Cardiovascular Score -->
      <div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="250">
        <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
          <img src="assets/img/jakarta.png"
               class="card-img-top" alt="Jakarta Cardiovascular Score">
          <div class="card-body">
            <h5 class="card-title">Jakarta Cardiovascular Score</h5>
            <p class="card-text">Sistem penilaian risiko penyakit kardiovaskular berdasarkan faktor risiko seperti usia, tekanan darah, kolesterol, dan kebiasaan merokok.</p>
          </div>
        </div>
      </div>

  <!-- Survey Diagnostik Stress Kerja -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="300">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/stress.png"
         class="card-img-top"
         alt="Survey Diagnostik Stress Kerja"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Survey Diagnostik Stress Kerja</h5>
      <p class="card-text">Alat diagnostik untuk mengidentifikasi tingkat stres kerja berdasarkan faktor lingkungan kerja, tuntutan pekerjaan, dan dukungan sosial.</p>
    </div>
  </div>
</div>

<!-- SRQ-20 -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="350">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/dokter.png"
         class="card-img-top"
         alt="SRQ-20"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">SRQ-20</h5>
      <p class="card-text">Self-Reporting Questionnaire dengan 20 item untuk skrining gangguan mental umum seperti depresi, kecemasan, dan gejala somatik.</p>
    </div>
  </div>
</div>

<!-- SRQ-29 -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="400">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/srq29.png"
         class="card-img-top"
         alt="SRQ-29"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">SRQ-29</h5>
      <p class="card-text">Versi lengkap SRQ dengan 29 item untuk deteksi lebih komprehensif terhadap gangguan mental dan psikososial.</p>
    </div>
  </div>
</div>


     <!-- Treadmill / Tes Kardio -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="450">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/treadmil.png"
         class="card-img-top"
         alt="Treadmill Test"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Treadmill</h5>
      <p class="card-text">Tes treadmill untuk menilai kapasitas kardiovaskular dan toleransi latihan, penting untuk evaluasi kesehatan jantung.</p>
    </div>
  </div>
</div>

<!-- Audiometri -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="500">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/audiometri.png"
         class="card-img-top"
         alt="Audiometri"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Audiometri</h5>
      <p class="card-text">Pemeriksaan fungsi pendengaran untuk mendeteksi gangguan pendengaran akibat paparan bising atau faktor usia.</p>
    </div>
  </div>
</div>


     <!-- Laboratorium -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="550">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/lab.jpeg"
         class="card-img-top"
         alt="Laboratorium"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Laboratorium</h5>
      <p class="card-text">Pemeriksaan darah lengkap, urine, dan tes biokimia untuk menilai fungsi organ dan mendeteksi penyakit sistemik.</p>
    </div>
  </div>
</div>


<!-- Rontgen / Radiologi -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="600">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/radiologi.jpeg"
         class="card-img-top"
         alt="Rontgen / Radiologi"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Rontgen</h5>
      <p class="card-text">Pencitraan radiologi untuk mendeteksi kelainan pada tulang, paru-paru, dan organ dalam lainnya.</p>
    </div>
  </div>
</div>


     <!-- USG -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="650">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/usg.png"
         class="card-img-top"
         alt="USG"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">USG</h5>
      <p class="card-text">Ultrasonografi untuk pemeriksaan organ dalam seperti hati, ginjal, kantung empedu, dan organ reproduksi.</p>
    </div>
  </div>
</div>


   <!-- Spirometri -->
<div class="col-12 col-md-6 col-xl-3" data-aos="fade-up" data-aos-duration="800" data-aos-delay="700">
  <div class="card border-0 rounded-3 shadow-sm h-100 layanan-card">
    <img src="assets/img/spirometri.png"
         class="card-img-top"
         alt="Spirometri"
         style="height: 180px; object-fit: cover;">
    <div class="card-body">
      <h5 class="card-title">Spirometri</h5>
      <p class="card-text">Tes fungsi paru untuk mengukur kapasitas dan volume paru — penting untuk deteksi gangguan pernapasan.</p>
    </div>
  </div>
</div>
    </div>
  </div>
</section>

<!-- Why Us Section -->
<section id="keunggulan" class="section">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="section-title center" data-aos="fade-up" data-aos-duration="800">Keunggulan Kami</h2>
      <p class="section-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">Alasan mengapa Anda harus memilih layanan Medical Check Up kami</p>
    </div>
    <div class="row g-4">
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200">
        <div class="why-us-item">
          <div class="why-us-icon">
            <i class="fas fa-bolt"></i>
          </div>
          <h3 class="why-us-title">Proses Cepat</h3>
          <p class="text-muted">Dengan sistem digital terintegrasi, pemeriksaan MCU dapat diselesaikan dalam waktu singkat tanpa mengorbankan kualitas.</p>
        </div>
      </div>
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="300">
        <div class="why-us-item">
          <div class="why-us-icon">
            <i class="fas fa-user-md"></i>
          </div>
          <h3 class="why-us-title">Tim Profesional</h3>
          <p class="text-muted">Dokter dan tenaga medis berpengalaman dengan sertifikasi resmi siap memberikan pelayanan terbaik untuk Anda.</p>
        </div>
      </div>
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="400">
        <div class="why-us-item">
          <div class="why-us-icon">
            <i class="fas fa-laptop-medical"></i>
          </div>
          <h3 class="why-us-title">Hasil Digital</h3>
          <p class="text-muted">Akses hasil pemeriksaan secara online melalui portal pasien kami yang aman dan mudah digunakan kapan saja.</p>
        </div>
      </div>
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="500">
        <div class="why-us-item">
          <div class="why-us-icon">
            <i class="fas fa-microscope"></i>
          </div>
          <h3 class="why-us-title">Peralatan Modern</h3>
          <p class="text-muted">Didukung dengan peralatan medis terkini dari produsen terkemuka dunia untuk akurasi hasil pemeriksaan yang optimal.</p>
        </div>
      </div>
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="600">
        <div class="why-us-item">
          <div class="why-us-icon">
            <i class="fas fa-hand-holding-medical"></i>
          </div>
          <h3 class="why-us-title">Pelayanan Ramah</h3>
          <p class="text-muted">Staf kami yang ramah dan profesional akan memandu Anda melalui seluruh proses pemeriksaan dengan penuh perhatian.</p>
        </div>
      </div>
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="700">
        <div class="why-us-item">
          <div class="why-us-icon">
            <i class="fas fa-shield-alt"></i>
          </div>
          <h3 class="why-us-title">Standar Kesehatan</h3>
          <p class="text-muted">Menerapkan protokol kesehatan ketat sesuai standar internasional untuk keamanan dan kenyamanan pasien.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- FAQ Section -->
<section id="faq" class="section faq-section">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="section-title center" data-aos="fade-up" data-aos-duration="800">Frequently Asked Questions</h2>
      <p class="section-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">Pertanyaan yang sering diajukan tentang layanan Medical Check Up kami</p>
    </div>
    
    <div class="row">
      <div class="col-lg-12">
        <div class="faq-category" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200">
          <h3 class="faq-category-title">Umum</h3>
          <div class="accordion" id="faqAccordion">
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading1">
                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapse1" aria-expanded="true" aria-controls="collapse1">
                  Apa itu Medical Check Up?
                </button>
              </h2>
              <div id="collapse1" class="accordion-collapse collapse show" aria-labelledby="heading1" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Medical Check Up adalah serangkaian pemeriksaan medis yang dilakukan untuk mengevaluasi kondisi kesehatan secara menyeluruh. Tujuannya adalah untuk mendeteksi penyakit atau kondisi yang mungkin tidak terlihat secara fisik dan memberikan informasi tentang kesehatan seseorang.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading2">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse2" aria-expanded="false" aria-controls="collapse2">
                  Berapa lama waktu yang dibutuhkan untuk menjalani Medical Check Up?
                </button>
              </h2>
              <div id="collapse2" class="accordion-collapse collapse" aria-labelledby="heading2" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Durasi Medical Check Up dapat bervariasi tergantung pada jenis paket yang Anda pilih dan pemeriksaan yang harus dilakukan. Secara umum, waktu yang dibutuhkan berkisar antara beberapa jam hingga satu hari.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading3">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse3" aria-expanded="false" aria-controls="collapse3">
                  Apakah saya perlu janji temu sebelum melakukan Medical Check Up?
                </button>
              </h2>
              <div id="collapse3" class="accordion-collapse collapse" aria-labelledby="heading3" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Ya, disarankan untuk membuat janji temu sebelumnya untuk Medical Check Up. Dengan membuat janji temu, kami dapat mengatur waktu dan tanggal yang sesuai bagi Anda serta memastikan bahwa staf medis yang diperlukan tersedia untuk melayani Anda.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading4">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse4" aria-expanded="false" aria-controls="collapse4">
                  Apakah hasil Medical Check Up akan langsung tersedia?
                </button>
              </h2>
              <div id="collapse4" class="accordion-collapse collapse" aria-labelledby="heading4" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Hasil Medical Check Up biasanya akan tersedia dalam beberapa hari setelah pemeriksaan selesai. Anda akan mendapatkan laporan hasil lengkap yang dapat Anda diskusikan dengan dokter kami untuk mendapatkan penjelasan lebih lanjut dan rekomendasi jika diperlukan.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading5">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse5" aria-expanded="false" aria-controls="collapse5">
                  Mengapa saya perlu melakukan Medical Check Up?
                </button>
              </h2>
              <div id="collapse5" class="accordion-collapse collapse" aria-labelledby="heading5" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Medical Check Up penting untuk mendiagnosis dini penyakit atau kondisi yang tidak terlihat. Ini membantu dalam pencegahan, pengelolaan, dan pengobatan penyakit sejak dini. Dengan melakukan Medical Check Up secara teratur, Anda dapat menjaga kesehatan Anda dan mengambil tindakan yang tepat jika ada masalah kesehatan yang ditemukan.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading6">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse6" aria-expanded="false" aria-controls="collapse6">
                  Bagaimana cara mendapatkan janji temu untuk Medical Check Up?
                </button>
              </h2>
              <div id="collapse6" class="accordion-collapse collapse" aria-labelledby="heading6" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Anda dapat membuat janji temu untuk Medical Check Up dengan menghubungi pusat pelayanan pelanggan kami melalui nomor telepon yang tercantum di situs web kami atau melalui formulir janji temu online. Tim kami akan dengan senang hati membantu Anda.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading7">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse7" aria-expanded="false" aria-controls="collapse7">
                  Apa yang harus saya persiapkan sebelum Medical Check Up?
                </button>
              </h2>
              <div id="collapse7" class="accordion-collapse collapse" aria-labelledby="heading7" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Sebagai persiapan, Anda mungkin perlu berpuasa sebelum tes tertentu. Kami akan memberikan instruksi yang jelas mengenai persiapan yang diperlukan sebelum Medical Check Up Anda. Jika ada persyaratan khusus, kami akan memberitahu Anda sebelumnya.
                </div>
              </div>
            </div>
            
            <div class="accordion-item">
              <h2 class="accordion-header" id="heading8">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse8" aria-expanded="false" aria-controls="collapse8">
                  Apa saja jenis Medical Check Up yang tersedia di rumah sakit ini?
                </button>
              </h2>
              <div id="collapse8" class="accordion-collapse collapse" aria-labelledby="heading8" data-bs-parent="#faqAccordion">
                <div class="accordion-body">
                  Kami menawarkan berbagai paket Medical Check Up yang dirancang sesuai dengan kebutuhan dan preferensi Anda. Paket-paket tersebut mencakup pemeriksaan fisik, tes darah, tes urin, tes pencitraan seperti radiologi dan ultrasonografi, dan tes fungsi organ khusus seperti tes jantung atau paru-paru. Silakan hubungi kami untuk informasi lebih lanjut mengenai paket-paket yang tersedia.
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Cek Hasil MCU Section -->
<section class="section position-relative" style="overflow: hidden;">
  <div class="container position-relative" style="z-index: 2;">
    <div class="row justify-content-center">
      <div class="col-lg-10">
        <div class="card border-0 rounded-3 overflow-hidden shadow-lg" data-aos="fade-up" data-aos-duration="800">
          <div class="row g-0">
            <!-- Left Column - Illustration -->
            <div class="col-md-5 d-none d-md-flex bg-primary-gradient align-items-center justify-content-center p-5">
              <div class="text-center text-white">
                <i class="fas fa-file-medical-alt mb-4" style="font-size: 3.5rem; opacity: 0.9;"></i>
                <h3 class="text-white mb-3">Hasil Pemeriksaan Digital</h3>
                <p class="mb-0" style="opacity: 0.8;">Akses hasil MCU Anda kapan saja, di mana saja</p>
              </div>
            </div>
            
            <!-- Right Column - Content -->
            <div class="col-md-7">
              <div class="card-body p-4 p-lg-5">
                <div class="text-center text-md-start mb-4">
                  <h3 class="section-title mb-3" style="font-size: 1.7rem;">Tata Cara Cek Hasil MCU</h3>
                  <div class="divider mx-auto mx-md-0" style="width: 50px; height: 3px; background: var(--secondary);"></div>
                </div>
                
                <div class="mb-4">
                  <!-- Pasien Mandiri -->
                  <div class="d-flex mb-4">
                    <div class="me-3 flex-shrink-0">
                      <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" 
                           style="width: 44px; height: 44px; font-size: 1.1rem;">
                        <i class="fas fa-user"></i>
                      </div>
                    </div>
                    <div>
                      <h5 class="mb-2" style="color: var(--primary);">Pasien Mandiri</h5>
                      <p class="text-muted mb-0">Masukkan Nomor Induk Kependudukan (NIK) sesuai Kartu Tanda Penduduk (KTP) dan Nama Ibu Kandung pada kolom yang tersedia, kemudian menekan tombol "Lihat Hasil". Hasil pemeriksaan akan langsung ditampilkan pada halaman tersebut.</p>
                    </div>
                  </div>
                  
                  <!-- Pasien Perusahaan -->
                  <div class="d-flex mb-4">
                    <div class="me-3 flex-shrink-0">
                      <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" 
                           style="width: 44px; height: 44px; font-size: 1.1rem;">
                        <i class="fas fa-building"></i>
                      </div>
                    </div>
                    <div>
                      <h5 class="mb-2" style="color: var(--primary);">Pasien Perusahaan</h5>
                      <p class="text-muted mb-0">Proses pengecekan diawali dengan memasukkan NIK dan Nama Ibu Kandung pada kolom yang tersedia, lalu menekan tombol "Lihat Hasil". Sistem akan menampilkan formulir Permohonan Akses Hasil MCU yang akan diajukan kepada pihak perusahaan terkait. Anda wajib menunggu persetujuan (approval) dari perusahaan sebelum dapat mengakses hasil pemeriksaan.</p>
                    </div>
                  </div>
                  
                  <!-- Important Note -->
                  <div class="alert alert-primary bg-opacity-10 border-primary border-opacity-25 mt-4">
                    <div class="d-flex">
                      <i class="fas fa-info-circle text-primary mt-1 me-3"></i>
                      <div>
                        <strong class="d-block mb-1" style="color: var(--primary);">Informasi Penting</strong>
                        <p class="mb-0" style="color: var(--dark);">Pastikan data yang dimasukkan sesuai dengan informasi yang terdaftar pada saat pendaftaran MCU. Waktu persetujuan dari pihak perusahaan dapat berbeda-beda sesuai dengan kebijakan masing-masing perusahaan.</p>
                      </div>
                    </div>
                  </div>
                </div>
                
                <div class="text-center text-md-start mt-5">
                  <a href="https://bhinamigas.ppsdmmigas.id/emcu/cek_hasil_mcu.php" 
                     class="btn btn-primary btn-lg px-5 py-3 rounded-pill shadow-sm"
                     style="background: var(--gradient-primary); border: none; transition: all 0.3s ease;">
                    <i class="fas fa-search me-2"></i> Cek Hasil MCU Sekarang
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- CTA Section dengan tombol alternatif -->
<section class="section">
  <div class="container">
    <div class="cta-section" style="position: relative; overflow: visible;">
      <div class="container" style="position: relative;">
        <!-- Hapus background gradient dari cta-section dan pindahkan ke div lain -->
        <div style="background: var(--gradient-primary); position: absolute; top: 0; left: 0; right: 0; bottom: 0; z-index: 1; border-radius: 12px;"></div>
        
        <div style="position: relative; z-index: 100;">
          <h2 class="cta-title" data-aos="fade-up" data-aos-duration="800">
            Siap Memulai Pemeriksaan Kesehatan Anda?
          </h2>
          <p class="cta-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">
            Jadwalkan Medical Check Up Anda sekarang juga dan dapatkan layanan kesehatan terbaik dari tim profesional kami
          </p>
          <div class="d-flex justify-content-center" data-aos="fade-up" data-aos-duration="800" data-aos-delay="200" style="position: relative; z-index: 1000;">
            <button onclick="window.open('https://wa.me/6282322701286?text=Halo%20Admin,%20saya%20ingin%20menanyakan%20lebih%20lanjut%20mengenai%20jadwal%20dan%20tarif%20MCU%20di%20Bhina%20Migas.', '_blank')"
               class="btn-cta"
               style="text-decoration: none; cursor: pointer; border: none; background-color: var(--white); color: var(--primary) !important; padding: 16px 40px; border-radius: 6px; font-weight: 600; font-size: 1.1rem; letter-spacing: -0.5px; transition: all 0.3s ease; box-shadow: var(--shadow-md); display: inline-flex; align-items: center;">
              <i class="fab fa-whatsapp me-2"></i> Hubungi via WhatsApp
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
<!-- Footer -->
<footer>
  <div class="container">
    <div class="row footer-content">
      <div class="col-lg-4 mb-5">
        <div class="footer-logo">EMCU<span>Bhinamigas</span></div>
        <p class="footer-about">Klinik Utama Bhina Migas memberikan layanan Medical Check Up profesional dengan standar internasional untuk individu dan perusahaan sejak 2025.</p>
        <div class="social-icons mt-4">
          <a href="https://www.facebook.com/bhinamigascepu/" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-facebook-f"></i>
          </a>
          <a href="https://www.instagram.com/klinikbhinamigas/" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-instagram"></i>
          </a>
          <a href="https://www.youtube.com/@bhinamigas" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-youtube"></i>
          </a>
        </div>
      </div>
      <div class="col-lg-2 col-md-6 mb-5">
        <div class="footer-links">
          <h5>Menu</h5>
          <ul>
            <li><a href="#home"><i class="fas fa-chevron-right"></i> Beranda</a></li>
            <li><a href="#tentang-kami"><i class="fas fa-chevron-right"></i> Tentang Kami</a></li>
            <li><a href="#paket"><i class="fas fa-chevron-right"></i> Paket MCU</a></li>
            <li><a href="#peralatan"><i class="fas fa-chevron-right"></i> Peralatan</a></li>
            <li><a href="#layanan-mcu"><i class="fas fa-chevron-right"></i> Layanan MCU</a></li>
            <li><a href="#keunggulan"><i class="fas fa-chevron-right"></i> Keunggulan</a></li>
            <li><a href="#faq"><i class="fas fa-chevron-right"></i> FAQ</a></li>
          </ul>
        </div>
      </div>
      <div class="col-lg-3 col-md-6 mb-5">
        <div class="footer-links">
          <h5>Kontak Kami</h5>
          <ul>
            <li><a href="#"><i class="fas fa-map-marker-alt"></i> Jl. Diponegoro No.9 Cepu</a></li>
            <li><a href="tel:082322701286"><i class="fas fa-phone"></i> 082322701286</a></li>
            <li><a href="mailto:bhinamigasmedicalcenter@gmail.com"><i class="fas fa-envelope"></i> bhinamigasmedicalcenter@gmail.com</a></li>
            <li><i class="fas fa-clock"></i> Senin-Jumat: 08.00-14.00</li>
          </ul>
        </div>
      </div>
      <div class="col-lg-3 col-md-6 mb-5">
        <div class="footer-links">
          <h5>Layanan</h5>
          <ul>
            <li><a href="#"><i class="fas fa-chevron-right"></i> MCU Perusahaan</a></li>
            <li><a href="#"><i class="fas fa-chevron-right"></i> MCU Individu</a></li>
            <li><a href="#"><i class="fas fa-chevron-right"></i> MCU Pra Kerja</a></li>
            <li><a href="#"><i class="fas fa-chevron-right"></i> Konsultasi Dokter</a></li>
            <li><a href="#"><i class="fas fa-chevron-right"></i> Pemeriksaan Lanjutan</a></li>
          </ul>
        </div>
      </div>
    </div>
    <div class="copyright text-center">
      <p>&copy; 2025 Klinik Utama Bhina Migas - EMCU. All rights reserved.</p>
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
  // Initialize AOS
  AOS.init({
    once: true,
    disable: 'mobile'
  });
  
  // Navbar effect on scroll
  window.addEventListener('scroll', function() {
    const navbar = document.querySelector('.navbar');
    if (window.scrollY > 50) {
      navbar.classList.add('scrolled');
    } else {
      navbar.classList.remove('scrolled');
    }
  });

  // Close mobile menu when clicking a link
  const navLinks = document.querySelectorAll('.nav-link');
  const menuToggle = document.getElementById('navbarNav');
  const bsCollapse = new bootstrap.Collapse(menuToggle, {toggle: false});
  
  navLinks.forEach((navLink) => {
    navLink.addEventListener('click', () => {
      if (menuToggle.classList.contains('show')) {
        bsCollapse.hide();
      }
    });
  });

  // Smooth scrolling for anchor links
  document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function(e) {
      e.preventDefault();
      
      const targetId = this.getAttribute('href');
      const targetElement = document.querySelector(targetId);
      
      if (targetElement) {
        window.scrollTo({
          top: targetElement.offsetTop - 80,
          behavior: 'smooth'
        });
      }
    });
  });

  // Add active class to current section in navigation
  const sections = document.querySelectorAll('section');
  window.addEventListener('scroll', function() {
    let current = '';
    
    sections.forEach(section => {
      const sectionTop = section.offsetTop;
      const sectionHeight = section.clientHeight;
      
      if (pageYOffset >= (sectionTop - 100)) {
        current = section.getAttribute('id');
      }
    });
    
    navLinks.forEach(link => {
      link.classList.remove('active');
      if (link.getAttribute('href') === `#${current}`) {
        link.classList.add('active');
      }
    });
  });

  // Slide counter untuk carousel
  document.addEventListener('DOMContentLoaded', function() {
    const layananCarousel = document.getElementById('layananCarousel');
    const totalSlidesElement = document.getElementById('totalSlides');
    const currentSlideElement = document.getElementById('currentSlide');
    
    if (layananCarousel && totalSlidesElement && currentSlideElement) {
      const carousel = new bootstrap.Carousel(layananCarousel);
      const slides = layananCarousel.querySelectorAll('.carousel-item');
      
      // Set total slides
      totalSlidesElement.textContent = slides.length;
      
      // Update current slide on slide event
      layananCarousel.addEventListener('slide.bs.carousel', function(event) {
        currentSlideElement.textContent = event.to + 1;
      });
      
      // Auto slide setiap 5 detik
      let slideInterval = setInterval(function() {
        carousel.next();
      }, 5000);
      
      // Pause auto slide on hover
      layananCarousel.addEventListener('mouseenter', function() {
        clearInterval(slideInterval);
      });
      
      layananCarousel.addEventListener('mouseleave', function() {
        slideInterval = setInterval(function() {
          carousel.next();
        }, 5000);
      });
    }
  });
</script>
</body>
</html>

