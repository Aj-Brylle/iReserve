<?php

function get_env($key, $default = null) {
    $env_path = __DIR__ . '/../.env';
    if (!file_exists($env_path)) {
        return $default;
    }
    
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            // Remove optional quotes
            $value = trim($value, '"\'');
            if ($name === $key) {
                return $value;
            }
        }
    }
    return $default;
}

function send_sms($phone, $message) {
    if (empty($phone)) return false;

    // Basic cleaning: remove non-digits
    $phone = preg_replace('/\D/', '', $phone);
    
    // Auto-format for PH if starts with 0 (e.g. 0917 -> 63917)
    if (strpos($phone, '0') === 0) {
        $phone = '63' . substr($phone, 1);
    }

    // Ensure + prefix for international format (UniSMS requirement)
    if (strpos($phone, '+') !== 0) {
        $phone = '+' . $phone;
    }

    $api_key = get_env('SMS_API_KEY');
    $api_url = get_env('SMS_API_URL', 'https://unismsapi.com/api/sms');

    if (!$api_key || !$api_url) {
        error_log("SMS Error: SMS_API_KEY or SMS_API_URL missing.");
        return false;
    }

    $sender_id = get_env('SMS_SENDER_ID', 'iReserve');
$payload = json_encode([
        'recipient' => $phone,
        'content' => $message,
        'sender_id' => $sender_id
    ]);

    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Basic ' . base64_encode($api_key . ':')
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($error) {
        error_log("SMS Send Error (cURL): " . $error);
        return false;
    }
    
    if ($http_code >= 400) {
        error_log("SMS Send Error (HTTP " . $http_code . "): " . $response);
        return false;
    }

    return true;
}
