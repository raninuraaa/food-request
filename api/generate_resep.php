<?php
header("Content-Type: application/json; charset=UTF-8");

// Cegah error PHP tampil sebagai HTML
ini_set('display_errors', '0');
error_reporting(E_ALL);

function ambilDurasi($text)
{
    return preg_match('/\d+/', (string)$text, $m) ? (int)$m[0] : 0;
}

try {
    require_once __DIR__ . "/../koneksi.php";
    require_once __DIR__ . "/../lib/groq.php";

    $input = json_decode(file_get_contents("php://input"), true);

    if (!is_array($input)) {
        throw new Exception("Data permintaan tidak valid.");
    }

    $bahan = $input["bahan"] ?? [];
    $alergi = $input["alergi"] ?? [];

    if (!is_array($bahan) || count($bahan) === 0) {
        throw new Exception("Tambahkan minimal satu bahan.");
    }

    $clean = [];

    foreach ($bahan as $item) {

        $nama = is_array($item)
            ? trim((string)($item["name"] ?? ""))
            : trim((string)$item);

        $confidence = is_array($item)
            ? (float)($item["confidence"] ?? 0)
            : 100;

        if ($nama !== "") {
            $clean[] = [
                "name" => $nama,
                "confidence" => max(0, min(100, $confidence))
            ];
        }
    }

    if (!$clean) {
        throw new Exception("Nama bahan tidak valid.");
    }

    $manis = max(0, min(100, (int)($input["manis"] ?? 50)));
    $asin = max(0, min(100, (int)($input["asin"] ?? 60)));
    $pedas = max(0, min(100, (int)($input["pedas"] ?? 70)));
    $asam = max(0, min(100, (int)($input["asam"] ?? 30)));
    $gurih = max(0, min(100, (int)($input["gurih"] ?? 80)));

    $waktu = trim((string)($input["waktu"] ?? "Cepat"));

    $prompt = "
    Kamu adalah asisten dapur Indonesia.

    Bahan tersedia:
    " . implode(", ", array_column($clean, "name")) . "

    Preferensi rasa:
    Manis: $manis
    Asin: $asin
    Pedas: $pedas
    Asam: $asam
    Gurih: $gurih

    Waktu memasak: $waktu

    Alergi yang harus dihindari:
    " . (count($alergi) ? implode(", ", $alergi) : "Tidak ada") . "

    Buat tepat 3 rekomendasi resep praktis.

    Jangan gunakan bahan yang termasuk alergi pengguna.

    Kembalikan HANYA JSON array valid dengan struktur:

    [
        {
            \"nama\": \"Nama masakan\",
            \"emoji\": \"🍲\",
            \"kecocokan\": 90,
            \"waktu\": \"15 menit\",
            \"deskripsi\": \"Deskripsi resep\",
            \"peringatan_alergi\": \"Informasi alergi\",
            \"bahan_lengkap\": [\"2 butir telur\"],
            \"bahan_kurang_belanja\": [\"Daun bawang\"],
            \"langkah\": [\"Panaskan minyak\", \"Masak bahan\"]
        }
    ]

    Bahan lengkap berisi semua bahan resep.
    Bahan kurang berisi bahan yang belum tersedia.
    ";

    $answer = askGroq([
        [
            "role" => "system",
            "content" => "Jawab hanya JSON array valid tanpa markdown."
        ],
        [
            "role" => "user",
            "content" => $prompt
        ]
    ]);

    $recipes = extractJsonArray($answer);

    if (!$recipes) {
        throw new Exception("AI tidak menghasilkan resep.");
    }

    $conn->beginTransaction();

    // 1. Simpan permintaan resep
    $stmt = $conn->prepare("
        INSERT INTO permintaan_resep (manis, asin, pedas, asam, gurih, waktu_target)
        VALUES (?, ?, ?, ?, ?, ?)
        RETURNING id_permintaan
    ");
    $stmt->execute([$manis, $asin, $pedas, $asam, $gurih, $waktu]);
    $idPermintaan = (int)$stmt->fetchColumn();

    // 2. Simpan bahan permintaan
    $stmt = $conn->prepare("
        INSERT INTO bahan_permintaan (id_permintaan, nama_bahan, confidence)
        VALUES (?, ?, ?)
    ");
    foreach ($clean as $item) {
        $stmt->execute([$idPermintaan, $item["name"], $item["confidence"]]);
    }

    // 3. Simpan alergi
    $find = $conn->prepare("
        SELECT id_alergi FROM alergi
        WHERE LOWER(nama_alergi) = LOWER(?) LIMIT 1
    ");
    $insert = $conn->prepare("
        INSERT INTO permintaan_alergi (id_permintaan, id_alergi)
        VALUES (?, ?)
        ON CONFLICT DO NOTHING
    ");
    foreach ($alergi as $namaAlergi) {
        $find->execute([trim((string)$namaAlergi)]);
        $found = $find->fetch();
        if ($found) {
            $insert->execute([$idPermintaan, (int)$found["id_alergi"]]);
        }
    }

    // 4. Simpan resep
    $stmtResep = $conn->prepare("
        INSERT INTO resep
        (id_permintaan, urutan_rekomendasi, nama_resep, emoji, kecocokan,
         durasi_menit, kurang_berapa, deskripsi, peringatan_alergi)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        RETURNING id_resep
    ");
    $stmtBahan = $conn->prepare("
        INSERT INTO resep_bahan (id_resep, nama_bahan, status_bahan)
        VALUES (?, ?, ?)
    ");
    $stmtLangkah = $conn->prepare("
        INSERT INTO langkah_resep (id_resep, nomor_langkah, instruksi)
        VALUES (?, ?, ?)
    ");

    $saved = [];

    foreach ($recipes as $i => $r) {
        $nama   = (string)($r["nama"] ?? "Resep");
        $emoji  = (string)($r["emoji"] ?? "🍲");
        $cocok  = max(0, min(100, (int)($r["kecocokan"] ?? 0)));
        $durasi = ambilDurasi($r["waktu"] ?? "");

        $kurang  = is_array($r["bahan_kurang_belanja"] ?? null) ? $r["bahan_kurang_belanja"] : [];
        $lengkap = is_array($r["bahan_lengkap"] ?? null) ? $r["bahan_lengkap"] : [];
        $langkah = is_array($r["langkah"] ?? null) ? $r["langkah"] : [];

        $jumlahKurang = count($kurang);
        $deskripsi = (string)($r["deskripsi"] ?? "");
        $warning   = (string)($r["peringatan_alergi"] ?? "Periksa komposisi bahan.");

        $stmtResep->execute([
            $idPermintaan,
            $i + 1,
            $nama,
            $emoji,
            $cocok,
            $durasi,
            $jumlahKurang,
            $deskripsi,
            $warning
        ]);
        $idResep = (int)$stmtResep->fetchColumn();

        foreach ($lengkap as $detail) {
            $detail = trim((string)$detail);
            if ($detail === "") continue;

            $status = "tersedia";
            foreach ($kurang as $missing) {
                $missing = trim((string)$missing);
                if ($missing !== "" && (
                    stripos($detail, $missing) !== false ||
                    stripos($missing, $detail) !== false
                )) {
                    $status = "kurang";
                    break;
                }
            }
            $stmtBahan->execute([$idResep, $detail, $status]);
        }

        foreach ($langkah as $j => $instruction) {
            $instruction = trim((string)$instruction);
            if ($instruction === "") continue;
            $stmtLangkah->execute([$idResep, $j + 1, $instruction]);
        }

        $r["id_resep"] = $idResep;
        $r["kurang_berapa"] = $jumlahKurang;
        $saved[] = $r;
    }

    $conn->commit();

    echo json_encode([
        "status" => "berhasil",
        "id_permintaan" => $idPermintaan,
        "jawaban" => json_encode(
            $saved,
            JSON_UNESCAPED_UNICODE
        )
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {

    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        "status" => "gagal",
        "pesan" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
