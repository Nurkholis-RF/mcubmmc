<?php
session_start();
include '../conf/koneksi.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$gateway_host = $_GET['gateway_host'] ?? '192.168.1.141';
$gateway_port = $_GET['gateway_port'] ?? '3000';
$gateway_url = 'http://' . $gateway_host . ':' . $gateway_port;

function testGatewayServer($url) {
    $endpoints = ['/', '/status', '/health', '/api/status', '/whatsapp/status'];
    
    foreach ($endpoints as $endpoint) {
        $test_url = $url . $endpoint;
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $test_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        
        curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code >= 200 && $http_code < 400) {
            return [
                'success' => true,
                'endpoint' => $endpoint,
                'http_code' => $http_code,
                'message' => 'Gateway merespon di ' . $endpoint
            ];
        }
    }
    
    return ['success' => false, 'message' => 'Gateway tidak merespon'];
}

function checkWhatsAppStatus($url) {
    $endpoints = ['/status', '/api/status', '/whatsapp/status', '/'];
    
    foreach ($endpoints as $endpoint) {
        $status_url = $url . $endpoint;
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $status_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($response !== false && $http_code === 200) {
            $data = json_decode($response, true);
            
            // Cek berbagai format response
            if (isset($data['connected']) && $data['connected'] === true) {
                return [
                    'connected' => true,
                    'endpoint' => $endpoint,
                    'data' => $data,
                    'message' => 'WhatsApp terhubung'
                ];
            } elseif (isset($data['status']) && $data['status'] === 'connected') {
                return [
                    'connected' => true,
                    'endpoint' => $endpoint,
                    'data' => $data,
                    'message' => 'WhatsApp terhubung'
                ];
            }
            
            return [
                'connected' => false,
                'endpoint' => $endpoint,
                'data' => $data,
                'message' => 'WhatsApp belum terhubung'
            ];
        }
    }
    
    return ['connected' => false, 'message' => 'Tidak dapat membaca status'];
}

$gateway_test = testGatewayServer($gateway_url);
$whatsapp_test = checkWhatsAppStatus($gateway_url);

echo json_encode([
    'success' => true,
    'gateway_online' => $gateway_test['success'],
    'whatsapp_connected' => $whatsapp_test['connected'] ?? false,
    'endpoint' => $whatsapp_test['endpoint'] ?? $gateway_test['endpoint'] ?? null,
    'http_code' => $gateway_test['http_code'] ?? 0,
    'message' => $gateway_test['message'] . ' | ' . ($whatsapp_test['message'] ?? ''),
    'gateway_url' => $gateway_url
]);
?>
