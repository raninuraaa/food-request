<?php
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../lib/groq.php';

    $input = json_decode(file_get_contents('php://input'), true);
    $image = $input['image'] ?? '';

    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $image)) {
        throw new Exception('Format gambar tidak valid.');
    }

    $visionModel = $env['GROQ_VISION_MODEL'] ?? '';
    if (empty($visionModel)) {
        throw new Exception('Model vision belum dikonfigurasi di .env.');
    }

    $prompt = <<<'PROMPT'
Kamu adalah AI pengenal makanan untuk aplikasi Food Request.

Analisis foto makanan yang diberikan.

TUGAS:
1. Identifikasi nama makanan jadi yang terlihat.
2. Perkirakan bahan-bahan penyusunnya.
3. Masukkan hanya bahan yang masuk akal berdasarkan tampilan makanan.
4. Jangan mengklaim bahan yang tidak dapat dipastikan dari foto.
5. Gunakan nama bahan dalam bahasa Indonesia.
6. Berikan confidence 50 sampai 99.

Kembalikan HANYA JSON dengan format:
{
  "nama_makanan": "Nasi Goreng",
  "confidence": 95,
  "bahan": [
    { "name": "Nasi putih", "confidence": 99 },
    { "name": "Telur", "confidence": 90 },
    { "name": "Bawang putih", "confidence": 75 }
  ]
}

Jika makanan tidak dapat dikenali, gunakan nama_makanan "Tidak diketahui" dan bahan [].
Jangan sertakan markdown atau penjelasan di luar JSON.
PROMPT;

    $messages = [[
        "role" => "user",
        "content" => [
            ["type" => "text", "text" => $prompt],
            ["type" => "image_url", "image_url" => ["url" => $image]]
        ]
    ]];

    $answer = askGroq($messages, $visionModel, 0.2, 2048, [
        "reasoning_effort" => "none"
    ]);

    echo json_encode(["answer" => $answer], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["error" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
