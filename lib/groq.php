<?php

// Lokal: baca file .env. Di Vercel: file tidak ada, pakai environment variable.
$envPath = dirname(__DIR__) . '/.env';

$env = [];
if (file_exists($envPath)) {
    $env = parse_ini_file($envPath, false, INI_SCANNER_RAW) ?: [];
}

foreach (['GROQ_API_KEY', 'GROQ_URL', 'GROQ_TEXT_MODEL', 'GROQ_VISION_MODEL'] as $k) {
    $v = getenv($k);
    if ($v !== false && $v !== '') {
        $env[$k] = $v;
    }
}

// Konfigurasi Groq
$GROQ_API_KEY = $env['GROQ_API_KEY'] ?? '';
$GROQ_URL = $env['GROQ_URL'] ?? 'https://api.groq.com/openai/v1/chat/completions';
$GROQ_TEXT_MODEL = $env['GROQ_TEXT_MODEL'] ?? '';

if (empty($GROQ_API_KEY)) {
    throw new Exception('Groq API Key belum dikonfigurasi.');
}

if (empty($GROQ_TEXT_MODEL)) {
    throw new Exception('Model Groq belum dikonfigurasi.');
}


// Fungsi meminta jawaban dari Groq
function askGroq($messages, $model = null, $temperature = 0.4, $maxTokens = 2500, $extra = [])
{

    global $GROQ_API_KEY, $GROQ_URL, $GROQ_TEXT_MODEL;

    $data = array_merge([
        "model" => $model ?: $GROQ_TEXT_MODEL,
        "messages" => $messages,
        "temperature" => $temperature,
        "max_tokens" => $maxTokens
    ], $extra);

    $ch = curl_init($GROQ_URL);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            "Content-Type: application/json",
            "Authorization: Bearer " . $GROQ_API_KEY
        ],
        CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => 55
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($error) {
        throw new Exception("Koneksi Groq gagal: " . $error);
    }

    $result = json_decode($response, true);

    if ($status < 200 || $status >= 300) {
        throw new Exception($result["error"]["message"] ?? "Groq API gagal.");
    }

    $answer = $result["choices"][0]["message"]["content"] ?? "";

    if (!$answer) {
        throw new Exception("Jawaban AI kosong.");
    }

    return $answer;
}


// Mengambil JSON Array dari jawaban AI
function extractJsonArray($text)
{

    $text = preg_replace('/```(?:json)?|```/i', '', trim($text));

    $start = strpos($text, '[');
    $end = strrpos($text, ']');

    if ($start === false || $end === false) {
        throw new Exception("Format jawaban AI tidak valid.");
    }

    $data = json_decode(substr($text, $start, $end - $start + 1), true);

    if (!is_array($data)) {
        throw new Exception("JSON dari AI tidak valid.");
    }

    return $data;
}
