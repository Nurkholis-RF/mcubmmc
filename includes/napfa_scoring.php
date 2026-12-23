<?php

$NAPFA_SCORE_RULES = [
    'labels' => [
        1 => 'Buruk',
        2 => 'Kurang',
        3 => 'Rata-rata',
        4 => 'Baik',
        5 => 'Sangat Baik'
    ],
    'age_groups' => [
        'sit_up' => ['15-19', '20-29', '30-39', '40-49', '50-59', '60-69'],
        'push_up' => ['15-19', '20-29', '30-39', '40-49', '50-59', '60-69'],
        'sit_reach' => ['20-29', '30-39', '40-49', '50-59', '60+'],
        'broad_jump' => ['20-24', '25-34', '35-44', '45-54', '55+'],
        'shuttle_run' => ['20-24', '25-34', '35-44', '45-54', '55+'],
        'rockport' => ['20-29', '30-39', '40-49', '50-59', '60-69']
    ],
    'sit_up' => [
        'L' => [[48, 42, 38, 33], [43, 37, 33, 29], [36, 31, 27, 22], [31, 26, 22, 17], [26, 22, 18, 13], [23, 17, 12, 7]],
        'P' => [[42, 36, 32, 27], [36, 31, 25, 21], [29, 24, 20, 15], [25, 20, 15, 7], [19, 12, 5, 3], [16, 12, 4, 2]]
    ],
    'push_up' => [
        'L' => [[39, 29, 23, 18], [36, 29, 22, 17], [30, 22, 17, 12], [22, 17, 13, 10], [21, 13, 10, 7], [18, 11, 8, 5]],
        'P' => [[33, 25, 18, 12], [30, 21, 15, 10], [27, 20, 13, 8], [24, 15, 11, 7], [21, 11, 7, 2], [17, 12, 5, 2]]
    ],
    'sit_reach' => [
        'L' => [[19, 13, 10], [18, 12, 9], [17, 11, 8], [16, 10, 7], [15, 9, 6]],
        'P' => [[22, 16, 13], [21, 15, 12], [20, 14, 11], [19, 13, 10], [18, 12, 9]]
    ],
    'broad_jump' => [
        'L' => [[242, 234, 225, 216], [233, 225, 216, 207], [224, 216, 207, 196], [206, 196, 189, 180], [197, 189, 180, 171]],
        'P' => [[197, 186, 174, 162], [185, 174, 162, 150], [173, 162, 150, 138], [149, 135, 126, 114], [137, 126, 114, 102]]
    ],
    'shuttle_run' => [
        'L' => [[10.4, 10.5, 10.7, 10.9], [10.6, 10.7, 10.9, 11.1], [10.8, 10.9, 11.1, 11.3], [11.2, 11.3, 11.5, 11.7], [11.4, 11.5, 11.7, 11.9]],
        'P' => [[11.6, 11.8, 12.1, 12.4], [11.9, 12.1, 12.4, 12.7], [12.2, 12.4, 12.7, 13.0], [12.8, 13.0, 13.3, 13.6], [13.1, 13.3, 13.6, 13.9]]
    ],
    'rockport_vo2_thresholds' => [
        'L' => [[53, 43, 34, 25], [49, 39, 31, 23], [45, 36, 27, 20], [43, 34, 25, 18], [41, 31, 23, 16]],
        'P' => [[49, 38, 31, 24], [45, 34, 28, 20], [42, 31, 24, 17], [38, 28, 21, 15], [35, 24, 18, 13]]
    ],
    'rockport_vo2_time_limits' => [
        [323, 62], [329, 61], [335, 60], [342, 59], [349, 58], [356, 57],
        [364, 56], [372, 55], [380, 54], [389, 53], [398, 52], [408, 51],
        [417, 50], [428, 49], [439, 48], [451, 47], [463, 46], [476, 45],
        [490, 44], [504, 43], [520, 42], [536, 41], [555, 40], [572, 39],
        [592, 38], [614, 37], [636, 36], [661, 35], [688, 34], [717, 33],
        [748, 32], [783, 31], [821, 30], [863, 29], [908, 28], [960, 27],
        [1017, 26], [1082, 25], [1155, 24], [1239, 23], [1337, 22], [1451, 21]
    ]
];

function napfaAgeBand($test, $age)
{
    $age = (int)$age;
    $groups = $GLOBALS['NAPFA_SCORE_RULES']['age_groups'][$test] ?? [];
    foreach ($groups as $index => $group) {
        if (strpos($group, '+') !== false) {
            if ($age >= (int)$group) {
                return $index;
            }
            continue;
        }

        list($minAge, $maxAge) = array_map('intval', explode('-', $group));
        if ($age >= $minAge && $age <= $maxAge) {
            return $index;
        }
    }

    if ($age < 20 && count($groups) > 0) {
        return 0;
    }

    throw new InvalidArgumentException('Umur pasien di luar rentang pedoman NAPFA untuk tes ' . $test . '.');
}

function napfaParseTimeSeconds($time)
{
    $time = trim((string)$time);
    $time = str_replace([',', '.'], ':', $time);
    if (!preg_match('/^(?:(\d{1,2}):)?(\d{1,2}):(\d{1,2})$/', $time, $matches)) {
        throw new InvalidArgumentException('Waktu Rockport harus dalam format menit:detik.');
    }

    $hours = isset($matches[1]) && $matches[1] !== '' ? (int)$matches[1] : 0;
    $minutes = (int)$matches[2];
    if ($minutes > 59) {
        throw new InvalidArgumentException('Menit pada waktu Rockport tidak valid.');
    }

    $seconds = (int)$matches[3];
    if ($seconds > 59) {
        throw new InvalidArgumentException('Detik pada waktu Rockport tidak valid.');
    }

    $totalSeconds = ($hours * 3600) + ($minutes * 60) + $seconds;
    if ($totalSeconds <= 0) {
        throw new InvalidArgumentException('Waktu Rockport harus lebih dari nol.');
    }

    return $totalSeconds;
}

function napfaParseRockportInputTime($time)
{
    $time = trim((string)$time);
    if (!preg_match('/^(\d{1,2}):([0-5]\d)$/', $time, $matches)) {
        throw new InvalidArgumentException('Waktu Rockport harus menggunakan format MM:SS, contoh 10:49.');
    }

    $totalSeconds = ((int)$matches[1] * 60) + (int)$matches[2];
    if ($totalSeconds <= 0) {
        throw new InvalidArgumentException('Waktu Rockport harus lebih dari nol.');
    }

    return $totalSeconds;
}

function napfaFormatTime($time)
{
    $seconds = napfaParseTimeSeconds($time);
    return sprintf('%02d:%02d', (int)floor($seconds / 60), $seconds % 60);
}

function napfaAgeAtDate($birthDate, $referenceDate, $fallbackAge = 0)
{
    $birth = DateTime::createFromFormat('!Y-m-d', (string)$birthDate);
    $reference = DateTime::createFromFormat('!Y-m-d', (string)$referenceDate);
    if ($birth && $reference && $birth <= $reference) {
        return $birth->diff($reference)->y;
    }

    return (int)$fallbackAge;
}

function napfaRockportVo2($time)
{
    $seconds = napfaParseTimeSeconds($time);
    foreach ($GLOBALS['NAPFA_SCORE_RULES']['rockport_vo2_time_limits'] as $limit) {
        if ($seconds <= $limit[0]) {
            return $limit[1];
        }
    }

    return 20;
}

function napfaGetScore($test, $value, $age, $sex)
{
    $sex = strtoupper((string)$sex);
    if ($sex !== 'L' && $sex !== 'P') {
        throw new InvalidArgumentException('Jenis kelamin pasien belum valid untuk penilaian NAPFA.');
    }
    if (in_array($test, ['broad_jump', 'shuttle_run'], true) && (float)$value <= 0) {
        throw new InvalidArgumentException('Hasil ' . str_replace('_', ' ', $test) . ' harus lebih dari nol.');
    }
    $band = napfaAgeBand($test, $age);

    if ($test === 'rockport') {
        $vo2 = napfaRockportVo2($value);
        $thresholds = $GLOBALS['NAPFA_SCORE_RULES']['rockport_vo2_thresholds'][$sex][$band];
        foreach ($thresholds as $index => $threshold) {
            if ($vo2 >= $threshold) {
                return 5 - $index;
            }
        }
        return 1;
    }

    $thresholds = $GLOBALS['NAPFA_SCORE_RULES'][$test][$sex][$band];
    if ($test === 'shuttle_run') {
        if ((float)$value < $thresholds[0]) {
            return 5;
        }
        foreach ([1, 2, 3] as $index) {
            if ((float)$value <= $thresholds[$index]) {
                return 5 - $index;
            }
        }
        return 1;
    }

    foreach ($thresholds as $index => $threshold) {
        $passes = $test === 'broad_jump' && $index === 0
            ? (float)$value > $threshold
            : (float)$value >= $threshold;
        if ($passes) {
            return ($test === 'sit_reach' ? 4 : 5) - $index;
        }
    }

    return 1;
}

function napfaScoreLabel($score)
{
    return $GLOBALS['NAPFA_SCORE_RULES']['labels'][(int)$score] ?? 'Tidak dinilai';
}

function napfaOverallCategory($scores)
{
    $scores = array_map('intval', $scores);
    if (count($scores) !== 6 || min($scores) < 0 || max($scores) > 5) {
        throw new InvalidArgumentException('Enam komponen NAPFA harus memiliki skor valid.');
    }
    if (in_array(0, $scores, true)) {
        return 'Tidak lengkap';
    }

    $total = array_sum($scores);
    if ($total <= 8) {
        return 'Buruk';
    }
    if ($total <= 14) {
        return 'Kurang';
    }
    if ($total <= 20) {
        return min($scores) === 1 ? 'Kurang' : 'Rata-rata';
    }
    if ($total <= 26) {
        return min($scores) <= 2 ? 'Rata-rata' : 'Baik';
    }

    return min($scores) <= 3 ? 'Baik' : 'Sangat Baik';
}

function napfaCalculateScores($measurements, $age, $sex, $notAssessed = [])
{
    $scores = [];
    $labels = [];
    foreach (['sit_up', 'sit_reach', 'push_up', 'broad_jump', 'shuttle_run', 'rockport'] as $test) {
        if (isset($notAssessed[$test])) {
            $reason = trim((string)$notAssessed[$test]);
            if ($reason === '') {
                throw new InvalidArgumentException('Alasan tes yang tidak dinilai wajib diisi.');
            }
            $scores[$test] = 0;
            $labels[$test] = 'Tidak dinilai: ' . $reason;
            continue;
        }
        if (!isset($measurements[$test]) || $measurements[$test] === '') {
            throw new InvalidArgumentException('Semua hasil tes NAPFA wajib diisi.');
        }
        $scores[$test] = napfaGetScore($test, $measurements[$test], $age, $sex);
        $labels[$test] = napfaScoreLabel($scores[$test]);
    }

    return [
        'scores' => $scores,
        'labels' => $labels,
        'total' => array_sum($scores),
        'category' => napfaOverallCategory($scores),
        'complete' => !in_array(0, $scores, true),
        'rockport_vo2' => isset($scores['rockport']) && $scores['rockport'] > 0 ? napfaRockportVo2($measurements['rockport']) : null
    ];
}

function napfaBuildSubmission($connection, $post)
{
    $noRkmMedis = trim((string)($post['no_rkm_medis'] ?? ''));
    if ($noRkmMedis === '') {
        throw new InvalidArgumentException('Pilih pasien terlebih dahulu.');
    }

    $stmt = $connection->prepare('SELECT umur, tgl_lahir, jk FROM pasien WHERE no_rkm_medis = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pencarian data pasien: ' . $connection->error);
    }
    $stmt->bind_param('s', $noRkmMedis);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal membaca data pasien: ' . $stmt->error);
    }
    $patient = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$patient) {
        throw new InvalidArgumentException('Data pasien tidak ditemukan.');
    }

    $testDate = trim((string)($post['tanggal_test'] ?? date('Y-m-d')));
    $age = napfaAgeAtDate($patient['tgl_lahir'], $testDate, $patient['umur']);
    if ($age < 1) {
        throw new InvalidArgumentException('Umur pasien belum tersedia untuk penilaian NAPFA.');
    }
    $sex = $patient['jk'];
    $registrationId = (int)($post['registrasi_mcu_id'] ?? 0);
    if ($registrationId > 0) {
        $registrationStmt = $connection->prepare('SELECT id FROM registrasi_mcu WHERE id = ? AND no_rkm_medis = ? LIMIT 1');
        if (!$registrationStmt) {
            throw new RuntimeException('Gagal menyiapkan validasi registrasi: ' . $connection->error);
        }
        $registrationStmt->bind_param('is', $registrationId, $noRkmMedis);
        if (!$registrationStmt->execute() || !$registrationStmt->get_result()->fetch_assoc()) {
            $registrationStmt->close();
            throw new InvalidArgumentException('Registrasi MCU pasien tidak valid.');
        }
        $registrationStmt->close();
    } else {
        $registrationStmt = $connection->prepare('SELECT id FROM registrasi_mcu WHERE no_rkm_medis = ? ORDER BY tanggal DESC LIMIT 1');
        if (!$registrationStmt) {
            throw new RuntimeException('Gagal menyiapkan pencarian registrasi: ' . $connection->error);
        }
        $registrationStmt->bind_param('s', $noRkmMedis);
        if (!$registrationStmt->execute()) {
            throw new RuntimeException('Gagal membaca registrasi MCU: ' . $registrationStmt->error);
        }
        $registration = $registrationStmt->get_result()->fetch_assoc();
        $registrationStmt->close();
        $registrationId = (int)($registration['id'] ?? 0);
    }
    $notAssessed = [];
    $unchecked = $post['not_assessed'] ?? [];
    $reasons = $post['not_assessed_reason'] ?? [];
    $resultFieldNames = [
        'sit_up' => 'sit_up_keterangan',
        'sit_reach' => 'sit_reach_keterangan',
        'push_up' => 'push_up_keterangan',
        'broad_jump' => 'broad_jump_keterangan',
        'shuttle_run' => 'shuttle_run_keterangan',
        'rockport' => 'run_walk_keterangan'
    ];
    foreach (['sit_up', 'sit_reach', 'push_up', 'broad_jump', 'shuttle_run', 'rockport'] as $test) {
        if (isset($unchecked[$test])) {
            $notAssessed[$test] = trim((string)($reasons[$test] ?? ''));
        } elseif (preg_match('/^Tidak dinilai(?::\s*(.*))?$/i', trim((string)($post[$resultFieldNames[$test]] ?? '')), $match)) {
            $notAssessed[$test] = trim($match[1] ?? '');
        }
    }

    $measurements = [];
    $fields = [];
    foreach (['sit_up', 'push_up', 'broad_jump', 'shuttle_run'] as $test) {
        $rawValue = trim((string)($post[$test] ?? ''));
        if (!isset($notAssessed[$test]) && ($rawValue === '' || !is_numeric($rawValue))) {
            throw new InvalidArgumentException('Masukkan hasil yang valid untuk ' . str_replace('_', ' ', $test) . '.');
        }
        if (!isset($notAssessed[$test]) && in_array($test, ['broad_jump', 'shuttle_run'], true) && (float)$rawValue <= 0) {
            throw new InvalidArgumentException('Hasil ' . str_replace('_', ' ', $test) . ' harus lebih dari nol atau ditandai tidak dinilai.');
        }
        $measurements[$test] = isset($notAssessed[$test]) ? '' : (float)$rawValue;
        $fields[$test] = isset($notAssessed[$test]) ? 0 : (float)$rawValue;
    }

    $sitReach = trim((string)($post['sit_reach'] ?? ''));
    if (!isset($notAssessed['sit_reach']) && ($sitReach === '' || !is_numeric($sitReach))) {
        throw new InvalidArgumentException('Masukkan hasil Sit & Reach dalam inci.');
    }
    $measurements['sit_reach'] = isset($notAssessed['sit_reach']) ? '' : (float)$sitReach;
    $fields['sit_reach'] = isset($notAssessed['sit_reach']) ? 0 : round((float)$sitReach * 2.54, 2);

    $rockportTime = trim((string)($post['run_walk_time'] ?? ''));
    if (!isset($notAssessed['rockport']) && $rockportTime === '') {
        throw new InvalidArgumentException('Masukkan waktu Rockport dengan format MM:SS, contoh 10:49.');
    }
    if (!isset($notAssessed['rockport'])) {
        napfaParseRockportInputTime($rockportTime);
    }
    $measurements['rockport'] = isset($notAssessed['rockport']) ? '' : $rockportTime;
    $fields['run_walk_time'] = isset($notAssessed['rockport']) ? '' : napfaFormatTime($rockportTime);

    $result = napfaCalculateScores($measurements, $age, $sex, $notAssessed);
    $fieldNames = [
        'sit_up' => 'sit_up',
        'sit_reach' => 'sit_reach',
        'push_up' => 'push_up',
        'broad_jump' => 'broad_jump',
        'shuttle_run' => 'shuttle_run',
        'rockport' => 'run_walk'
    ];
    foreach ($fieldNames as $test => $fieldName) {
        $fields[$fieldName . '_score'] = $result['scores'][$test];
        $fields[$fieldName . '_keterangan'] = $result['labels'][$test];
    }

    $fields['no_rkm_medis'] = $noRkmMedis;
    $fields['registrasi_mcu_id'] = $registrationId;
    $fields['tanggal_test'] = $testDate;
    $fields['tinggi_badan'] = (float)($post['tinggi_badan'] ?? 0);
    $fields['berat_badan'] = (float)($post['berat_badan'] ?? 0);
    $fields['imt'] = (float)($post['imt'] ?? 0);
    $fields['lingkar_perut'] = (float)($post['lingkar_perut'] ?? 0);
    $fields['dokter_pemeriksa'] = trim((string)($post['dokter_pemeriksa'] ?? ''));
    $fields['total_score'] = $result['complete'] ? $result['total'] : 0;
    $fields['kategori'] = $result['category'];
    $fields['rekomendasi'] = trim((string)($post['rekomendasi'] ?? ''));

    return $fields;
}

function napfaHasRecordedMeasurements($data)
{
    foreach (['sit_up', 'sit_reach', 'push_up', 'broad_jump', 'shuttle_run'] as $field) {
        $value = $data[$field] ?? '';
        if (is_numeric($value) && (float)$value > 0) {
            return true;
        }
    }

    return trim((string)($data['run_walk_time'] ?? '')) !== '';
}

function napfaHasTestEntries($data)
{
    if (napfaHasRecordedMeasurements($data)) {
        return true;
    }

    foreach ([
        'sit_up_keterangan',
        'sit_reach_keterangan',
        'push_up_keterangan',
        'broad_jump_keterangan',
        'shuttle_run_keterangan',
        'run_walk_keterangan'
    ] as $field) {
        if (trim((string)($data[$field] ?? '')) !== '') {
            return true;
        }
    }

    return false;
}

function napfaBuildReportResults($data)
{
    $age = napfaAgeAtDate($data['tgl_lahir'] ?? '', $data['tanggal_test'] ?? date('Y-m-d'), $data['umur'] ?? 0);
    $measurementFields = [
        'sit_up' => ['value' => 'sit_up', 'score' => 'sit_up_score', 'label' => 'sit_up_keterangan'],
        'sit_reach' => ['value' => 'sit_reach', 'score' => 'sit_reach_score', 'label' => 'sit_reach_keterangan'],
        'push_up' => ['value' => 'push_up', 'score' => 'push_up_score', 'label' => 'push_up_keterangan'],
        'broad_jump' => ['value' => 'broad_jump', 'score' => 'broad_jump_score', 'label' => 'broad_jump_keterangan'],
        'shuttle_run' => ['value' => 'shuttle_run', 'score' => 'shuttle_run_score', 'label' => 'shuttle_run_keterangan'],
        'rockport' => ['value' => 'run_walk_time', 'score' => 'run_walk_score', 'label' => 'run_walk_keterangan']
    ];
    $measurements = [];
    $notAssessed = [];
    $hasMeasurements = napfaHasRecordedMeasurements($data);

    foreach ($measurementFields as $test => $field) {
        $storedLabel = trim((string)($data[$field['label']] ?? ''));
        $storedValue = $data[$field['value']] ?? '';
        $storedScore = (int)($data[$field['score']] ?? 0);
        if (preg_match('/^Tidak dinilai(?::\s*(.*))?$/i', $storedLabel, $match)) {
            $notAssessed[$test] = trim($match[1] ?? '') ?: 'Alasan tidak tercatat';
        } elseif (!$hasMeasurements) {
            $notAssessed[$test] = 'Data hasil tidak tersedia';
        } elseif (in_array($test, ['broad_jump', 'shuttle_run'], true) &&
                  is_numeric($storedValue) && (float)$storedValue <= 0) {
            $notAssessed[$test] = 'Data hasil tidak tersedia';
        } elseif ($test === 'rockport' && trim((string)$storedValue) !== '') {
            try {
                napfaParseTimeSeconds($storedValue);
            } catch (InvalidArgumentException $exception) {
                $notAssessed[$test] = 'Waktu Rockport tidak valid';
            }
        } elseif ($storedLabel === '' &&
                  (trim((string)$storedValue) === '' || ($storedScore === 0 && is_numeric($storedValue) && (float)$storedValue == 0))) {
            $notAssessed[$test] = 'Data hasil tidak tersedia';
        }

        if ($test === 'sit_reach') {
            $measurements[$test] = (float)($data[$field['value']] ?? 0) / 2.54;
        } else {
            $measurements[$test] = $data[$field['value']] ?? '';
        }
    }

    return napfaCalculateScores($measurements, $age, $data['jk'] ?? '', $notAssessed);
}

function napfaCategoryExplanation($result)
{
    if (!$result['complete']) {
        return 'Skor keseluruhan belum dapat ditentukan karena belum semua enam tes dinilai.';
    }

    $scores = array_values($result['scores']);
    $total = $result['total'];
    $minimum = min($scores);
    if ($total <= 8) {
        return 'Total skor ' . $total . ': kategori umum buruk.';
    }
    if ($total <= 14) {
        return 'Total skor ' . $total . ': kategori umum kurang.';
    }
    if ($total <= 20 && $minimum === 1) {
        return 'Total skor ' . $total . ': kategori umum rata-rata, namun ada hasil tes buruk/sangat kurang sehingga kategori umum menjadi kurang.';
    }
    if ($total <= 26 && $minimum <= 2) {
        return 'Total skor ' . $total . ': kategori umum baik, namun ada hasil tes kurang/buruk sehingga kategori umum menjadi rata-rata.';
    }
    if ($total >= 27 && $minimum <= 3) {
        return 'Total skor ' . $total . ': kategori umum sangat baik, namun ada hasil tes rata-rata/kurang sehingga kategori umum menjadi baik.';
    }

    return 'Total skor ' . $total . ': kategori umum ' . strtolower($result['category']) . '.';
}
