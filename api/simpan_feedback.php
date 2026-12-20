<?php

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../koneksi.php";

try {

    $input = json_decode(file_get_contents("php://input"), true);

    $idResep = (int)($input["id_resep"] ?? 0);
    $penilaian = (string)($input["penilaian"] ?? "");

    if ($idResep < 1) {
        throw new Exception("ID resep tidak valid.");
    }

    if (!in_array($penilaian, ["suka", "kurang_cocok"], true)) {
        throw new Exception("Penilaian tidak valid.");
    }

    $check = $conn->prepare("
        SELECT id_resep FROM resep WHERE id_resep = ?
    ");

    $check->bind_param("i", $idResep);
    $check->execute();

    if (!$check->get_result()->fetch_assoc()) {
        throw new Exception("Resep tidak ditemukan.");
    }

    $check->close();

    $stmt = $conn->prepare("
        INSERT INTO feedback (id_resep, penilaian)
        VALUES (?, ?)
    ");

    $stmt->bind_param("is", $idResep, $penilaian);
    $stmt->execute();
    $stmt->close();

    echo json_encode([
        "status" => "berhasil",
        "pesan" => "Feedback berhasil disimpan."
    ]);

} catch (Throwable $e) {

    http_response_code(400);

    echo json_encode([
        "status" => "gagal",
        "pesan" => $e->getMessage()
    ]);
}
?>
