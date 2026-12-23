<?php
session_start();
header('Content-Type: application/json');

function generate_math_captcha() {
    $num1 = rand(1, 10);
    $num2 = rand(1, 10);
    $operators = ['+', '-'];
    $operator = $operators[array_rand($operators)];
    
    if ($operator == '+') {
        $result = $num1 + $num2;
    } else {
        if ($num1 < $num2) {
            list($num1, $num2) = [$num2, $num1];
        }
        $result = $num1 - $num2;
    }
    
    $_SESSION['captcha_result'] = $result;
    return "$num1 $operator $num2 = ?";
}

echo json_encode([
    'success' => true,
    'captcha' => generate_math_captcha()
]);
