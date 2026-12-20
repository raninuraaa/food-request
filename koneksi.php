<?php
$host = "aws-1-ap-northeast-1.pooler.supabase.com";
$port = "5432";
$user = "postgres.tgemasutlygboskbczjh";
$password = "Howdiarn8.123";
$database = "postgres";

$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
?>
