<?php
// includes/header_cetak.php
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil EMCU</title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <script src="../assets/sb-admin-2/vendor/chart.js/Chart.min.js"></script>
    <style>
        @page {
            size: A4;
            margin: 10mm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 11pt;
            background-color: #fff;
            color: #000;
            padding: 20px;
        }
        .header-container {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        .header-logo {
            width: 150px;
            height: 50px;
            margin-right: 15px;
        }
        .header-text {
            text-align: center;
            flex: 1;
        }
        .header-text h3 {
            margin: 0;
            font-size: 22px;
            font-weight: bold;
        }
        .header-text p {
            margin: 2px 0;
            font-size: 13px;
        }
        .audiogram-container {
            height: 300px;
            margin-bottom: 30px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 11pt;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 8px;
            text-align: center;
            font-size: 11pt;
        }
        th {
            background-color: #f2f2f2;
        }
        .card {
            border: none;
            margin-bottom: 20px;
            page-break-inside: avoid;
        }
        .card-header {
            background-color: #f8f9fa !important;
            color: #000 !important;
            border-bottom: 1px solid #ddd;
            font-size: 11pt;
        }
        .text-primary {
            color: #000 !important;
        }
        @media print {
            .no-print {
                display: none;
            }
            body {
                padding: 0;
                font-size: 11pt !important;
            }
            .card {
                border: none;
                box-shadow: none;
            }
            table, th, td {
                font-size: 11pt !important;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="header-container">
            <img src="../images/bmmc.png" alt="Logo" class="header-logo">
            <div class="header-text">
                <h3>BHINA MIGAS MEDICAL CENTER</h3>
                <p>Jl. Diponegoro No.9 Cepu, Jawa Tengah, 58312</p>
                <p>0811 471 0108 | bhinamigasmedicalcenter@gmail.com</p>
            </div>
        </div>
        <hr style="border: 1px solid #000;">
