(function ($) {
    'use strict';

    var labels = window.NAPFA_SCORE_RULES.labels;
    var tests = {
        sit_up: 'sit_up',
        sit_reach: 'sit_reach',
        push_up: 'push_up',
        broad_jump: 'broad_jump',
        shuttle_run: 'shuttle_run',
        rockport: 'run_walk_time'
    };

    function ageBand(test, age) {
        var groups = window.NAPFA_SCORE_RULES.age_groups[test];
        for (var i = 0; i < groups.length; i++) {
            var group = groups[i];
            if (group.indexOf('+') !== -1) {
                if (age >= parseInt(group, 10)) return i;
            } else {
                var range = group.split('-').map(Number);
                if (age >= range[0] && age <= range[1]) return i;
            }
        }
        return age < 20 ? 0 : -1;
    }

    function ageAtDate(birthDate, testDate, fallbackAge) {
        var birth = new Date(String(birthDate) + 'T00:00:00');
        var reference = new Date(String(testDate) + 'T00:00:00');
        if (isNaN(birth.getTime()) || isNaN(reference.getTime()) || birth > reference) {
            return Number(fallbackAge) || 0;
        }
        var age = reference.getFullYear() - birth.getFullYear();
        if (reference.getMonth() < birth.getMonth() ||
            (reference.getMonth() === birth.getMonth() && reference.getDate() < birth.getDate())) {
            age--;
        }
        return age;
    }

    function parseTime(value) {
        var parts = String(value).trim().replace(/[,.]/g, ':').split(':');
        if (parts.length === 2) {
            parts.unshift('0');
        }
        if (parts.length !== 3 || parts.some(function (part) { return !/^\d+$/.test(part); })) {
            return null;
        }
        var hours = Number(parts[0]);
        var minutes = Number(parts[1]);
        var seconds = Number(parts[2]);
        if (minutes > 59 || seconds > 59) return null;
        var totalSeconds = hours * 3600 + minutes * 60 + seconds;
        return totalSeconds > 0 ? totalSeconds : null;
    }

    function rockportVo2(value) {
        var seconds = parseTime(value);
        if (seconds === null) return null;
        var limits = window.NAPFA_SCORE_RULES.rockport_vo2_time_limits;
        for (var i = 0; i < limits.length; i++) {
            if (seconds <= limits[i][0]) return limits[i][1];
        }
        return 20;
    }

    function getScore(test, value, age, sex) {
        if ((test === 'broad_jump' || test === 'shuttle_run') && Number(value) <= 0) return null;
        var band = ageBand(test, age);
        if (band < 0 || !window.NAPFA_SCORE_RULES[test] && test !== 'rockport') return null;
        var rules;
        var index;

        if (test === 'rockport') {
            var vo2 = rockportVo2(value);
            if (vo2 === null) return null;
            rules = window.NAPFA_SCORE_RULES.rockport_vo2_thresholds[sex][band];
            for (index = 0; index < rules.length; index++) {
                if (vo2 >= rules[index]) return 5 - index;
            }
            return 1;
        }

        rules = window.NAPFA_SCORE_RULES[test][sex][band];
        if (test === 'shuttle_run') {
            value = Number(value);
            if (value < rules[0]) return 5;
            for (index = 1; index < 4; index++) {
                if (value <= rules[index]) return 5 - index;
            }
            return 1;
        }

        value = Number(value);
        for (index = 0; index < rules.length; index++) {
            if (test === 'broad_jump' && index === 0 ? value > rules[index] : value >= rules[index]) {
                return (test === 'sit_reach' ? 4 : 5) - index;
            }
        }
        return 1;
    }

    function overallCategory(scores) {
        var total = scores.reduce(function (sum, score) { return sum + score; }, 0);
        var minimum = Math.min.apply(Math, scores);
        if (total <= 8) return 'Buruk';
        if (total <= 14) return 'Kurang';
        if (total <= 20) return minimum === 1 ? 'Kurang' : 'Rata-rata';
        if (total <= 26) return minimum <= 2 ? 'Rata-rata' : 'Baik';
        return minimum <= 3 ? 'Baik' : 'Sangat Baik';
    }

    function updateNapfaScores(source) {
        var $source = source && source.nodeType ? $(source) : $();
        var $root = $source.closest('.napfa-form-context');
        if (!$root.length) $root = $source.closest('#editModalContent');
        if (!$root.length) $root = $('.napfa-form-context').first();
        var age = Number($root.find('input[name="napfa_age"]').val());
        var sex = $root.find('input[name="napfa_sex"]').val();
        var scores = [];
        var allComplete = true;

        $.each(tests, function (test, inputName) {
            var $input = $root.find('input[name="' + inputName + '"]').first();
            var $score = $root.find('input[name="' + (test === 'rockport' ? 'run_walk' : test) + '_score"]').first();
            var $label = $root.find('input[name="' + (test === 'rockport' ? 'run_walk' : test) + '_keterangan"]').first();
            var $skip = $root.find('input[name="not_assessed[' + test + ']"]').first();
            var $reason = $root.find('input[name="not_assessed_reason[' + test + ']"]').first();

            if ($skip.is(':checked')) {
                var reason = $.trim($reason.val());
                $input.prop('disabled', true);
                $reason.prop('disabled', false).prop('required', true);
                $score.val('');
                $label.val(reason ? 'Tidak dinilai: ' + reason : 'Tidak dinilai');
                allComplete = false;
                return;
            }

            $input.prop('disabled', false);
            $reason.prop('disabled', true).prop('required', false);
            var value = $.trim($input.val());
            if (value === '') {
                $score.val('');
                $label.val('');
                allComplete = false;
                return;
            }

            var score = getScore(test, value, age, sex);
            if (score === null) {
                $score.val('');
                var invalidLabel = test === 'rockport'
                    ? 'Waktu tidak valid (MM:SS)'
                    : ((test === 'broad_jump' || test === 'shuttle_run') && Number(value) <= 0
                        ? 'Hasil harus lebih dari nol atau ditandai tidak dinilai'
                        : 'Umur atau jenis kelamin tidak didukung');
                $label.val(invalidLabel);
                allComplete = false;
                return;
            }

            $score.val(score);
            $label.val(labels[score]);
            scores.push(score);
        });

        if (allComplete && scores.length === 6) {
            $root.find('#total_score').val(scores.reduce(function (sum, score) { return sum + score; }, 0));
            $root.find('#kategori').val(overallCategory(scores));
        } else {
            $root.find('#total_score').val('');
            $root.find('#kategori').val('Belum lengkap');
        }
    }

    window.calculateSitUpScore = updateNapfaScores;
    window.calculateSitReachScore = updateNapfaScores;
    window.calculatePushUpScore = updateNapfaScores;
    window.calculateBroadJumpScore = updateNapfaScores;
    window.calculateShuttleRunScore = updateNapfaScores;
    window.calculateRunWalkScore = updateNapfaScores;
    window.calculateTotalScore = updateNapfaScores;

    $(function () {
        $(document).on('input change', '.napfa-test, .napfa-not-assessed, .napfa-not-assessed-reason', function () {
            updateNapfaScores(this);
        });
        $(document).on('change', 'input[name="no_rkm_medis"]:checked', function () {
            var $root = $(this).closest('.napfa-form-context');
            var birthDate = $(this).data('birth');
            $root.find('input[name="napfa_birth"]').val(birthDate);
            $root.find('input[name="napfa_sex"]').val($(this).data('sex'));
            $root.find('input[name="registrasi_mcu_id"]').val($(this).data('registrasi-id'));
            $root.find('input[name="napfa_age"]').val(ageAtDate(
                birthDate,
                $root.find('input[name="tanggal_test"]').val(),
                $(this).data('age')
            ));
            updateNapfaScores(this);
        });
        $(document).on('change', 'input[name="tanggal_test"]', function () {
            var $root = $(this).closest('.napfa-form-context');
            var $selected = $root.find('input[name="no_rkm_medis"]:checked');
            var birthDate = $root.find('input[name="napfa_birth"]').val();
            if (birthDate) {
                $root.find('input[name="napfa_age"]').val(ageAtDate(
                    birthDate,
                    this.value,
                    $selected.length ? $selected.data('age') : $root.find('input[name="napfa_age"]').val()
                ));
            }
            updateNapfaScores(this);
        });
        $(document).on('change', 'input[name="not_assessed[rockport]"]', function () {
            if (this.checked) {
                $(this).closest('.napfa-form-context').find('input[name="run_walk_time"]').val('');
            }
            updateNapfaScores(this);
        });
        updateNapfaScores();
    });
})(jQuery);
