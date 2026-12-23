<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

// Query untuk mendapatkan data pedoman NAPFA dari database
$pedoman_napfa = [];
try {
    $result = $koneksi->query("SELECT * FROM pedoman_napfa ORDER BY 
        FIELD(gender, 'MALE', 'FEMALE'), 
        age_group, 
        FIELD(performance_grade, 'A', 'B', 'C', 'D', 'E')");
    
    if ($result) {
        $pedoman_napfa = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $error = 'Error fetching NAPFA guidelines: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedoman NAPFA</title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <style>
        .gender-header {
            background-color: #f8f9fc;
            border-left: 4px solid #4e73df;
            padding: 10px 15px;
            margin: 20px 0 10px 0;
            font-weight: bold;
            font-size: 1.2rem;
        }
        .age-group-header {
            background-color: #e9ecef;
            font-weight: bold;
            padding: 8px 12px;
            margin-top: 15px;
        }
        .performance-A { background-color: #d4edda; }
        .performance-B { background-color: #c3e6cb; }
        .performance-C { background-color: #fff3cd; }
        .performance-D { background-color: #f8d7da; }
        .performance-E { background-color: #f5c6cb; }
        .table-container {
            margin-bottom: 30px;
        }
        .table-napfa {
            font-size: 0.85rem;
        }
        .table-napfa th {
            background-color: #4e73df;
            color: white;
            text-align: center;
            vertical-align: middle;
        }
        .table-napfa td {
            text-align: center;
            vertical-align: middle;
        }
        .page-header {
            border-bottom: 2px solid #4e73df;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="page-header">
            <h1 class="h3 mb-0 text-gray-800">
                <i class="fas fa-calculator mr-2"></i>Pedoman Penilaian Scoring NAPFA
            </h1>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php
        // Kelompokkan data berdasarkan gender dan age_group
        $grouped_data = [];
        foreach ($pedoman_napfa as $row) {
            $gender = $row['gender'];
            $age_group = $row['age_group'];
            $grouped_data[$gender][$age_group][] = $row;
        }

        // Tampilkan data untuk setiap gender
        foreach ($grouped_data as $gender => $age_groups):
        ?>
            <div class="gender-header">
                <?= $gender == 'MALE' ? 'LAKI-LAKI' : 'PEREMPUAN' ?>
            </div>
            
            <?php foreach ($age_groups as $age_group => $rows): ?>
                <div class="table-container">
                    <h5 class="age-group-header"><?= htmlspecialchars($age_group) ?></h5>
                    <div class="table-responsive">
                        <table class="table table-bordered table-napfa">
                            <thead>
                                <tr>
                                    <th>Performance Grade</th>
                                    <th>Points</th>
                                    <th>Sit-ups in 1 min</th>
                                    <th>Standing Broad Jump Distance</th>
                                    <th>Sit & Reach Distance</th>
                                    <th>Pull/Push-ups</th>
                                    <th>4×10 m Shuttle Run Time</th>
                                    <th>2.4 km Run/Walk Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                <tr class="performance-<?= $row['performance_grade'] ?>">
                                    <td><?= htmlspecialchars($row['performance_grade']) ?></td>
                                    <td><?= htmlspecialchars($row['points']) ?></td>
                                    <td><?= htmlspecialchars($row['sit_ups_min']) ?></td>
                                    <td><?= htmlspecialchars($row['standing_broad_jump']) ?></td>
                                    <td><?= htmlspecialchars($row['sit_reach']) ?></td>
                                    <td><?= htmlspecialchars($row['pull_push_ups']) ?></td>
                                    <td><?= htmlspecialchars($row['shuttle_run']) ?></td>
                                    <td><?= htmlspecialchars($row['run_walk']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <div class="alert alert-info mt-4">
            <h6><i class="fas fa-info-circle mr-2"></i>Keterangan:</h6>
            <ul class="mb-0 pl-3">
                <li>Performance Grade A: Sangat Baik</li>
                <li>Performance Grade B: Baik</li>
                <li>Performance Grade C: Cukup</li>
                <li>Performance Grade D: Kurang</li>
                <li>Performance Grade E: Sangat Kurang</li>
            </ul>
        </div>
    </div>

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
