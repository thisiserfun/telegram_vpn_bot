<?php
// فایل test_sanayi_api.php

// اطلاعات پنل خود را اینجا وارد کنید
$base_url = "https://dk4.mokhtal.xyz:24610"; // مثال: http://1.1.1.1:8080
$username = "admin";
$password = "P@ssW0rd!@##@!";

// مرحله 1: لاگین برای گرفتن session
echo "========== STEP 1: LOGIN ==========\n";
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $base_url . '/login',
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['username' => $username, 'password' => $password]),
    CURLOPT_COOKIEJAR => 'test_cookie.txt',
    CURLOPT_COOKIEFILE => 'test_cookie.txt',
    CURLOPT_VERBOSE => true
]);

$login_response = curl_exec($ch);
$login_info = curl_getinfo($ch);
curl_close($ch);

echo "Login HTTP Code: " . $login_info['http_code'] . "\n";
echo "Login Response: " . substr($login_response, 0, 200) . "...\n";

// خواندن session از فایل کوکی
$session = '';
if (file_exists('test_cookie.txt')) {
    $lines = file('test_cookie.txt');
    foreach ($lines as $line) {
        if (strpos($line, 'session') !== false) {
            $parts = preg_split('/\s+/', trim($line));
            $session = end($parts);
            break;
        }
    }
}

echo "Extracted Session: " . $session . "\n\n";

// مرحله 2: تست API لیست اینباندها
echo "========== STEP 2: GET INBOUND LIST ==========\n";

$headers = [
    "Cookie: session=" . $session,
    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
    "Accept: application/json, text/javascript, */*; q=0.01",
    "Content-Type: application/x-www-form-urlencoded; charset=UTF-8",
    "X-Requested-With: XMLHttpRequest",
    "Referer: " . $base_url . "/panel/inbounds",
    "Origin: " . $base_url
];

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $base_url . '/panel/inbound/list',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_COOKIEFILE => 'test_cookie.txt',
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false
]);

$response = curl_exec($ch);
$info = curl_getinfo($ch);
$error = curl_error($ch);
curl_close($ch);

echo "Inbound List HTTP Code: " . $info['http_code'] . "\n";
if ($error) {
    echo "cURL Error: " . $error . "\n";
}

// نمایش پاسخ
$decoded = json_decode($response, true);
if ($decoded) {
    echo "Response (JSON):\n";
    echo json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    
    // نمایش اینباندها
    if (isset($decoded['obj']) && is_array($decoded['obj'])) {
        echo "\n========== INBOUNDS FOUND ==========\n";
        foreach ($decoded['obj'] as $inbound) {
            echo "ID: " . $inbound['id'] . " | ";
            echo "Port: " . $inbound['port'] . " | ";
            echo "Protocol: " . $inbound['protocol'] . " | ";
            echo "Remark: " . ($inbound['remark'] ?? 'N/A') . "\n";
        }
    }
} else {
    echo "Response (Raw):\n";
    echo $response . "\n";
}

// پاک کردن فایل کوکی
if (file_exists('test_cookie.txt')) {
    unlink('test_cookie.txt');
}
?>
