<?php
$host = "aws-1-ap-northeast-1.pooler.supabase.com";
$port = "5432";
$user = "postgres.tgemasutlygboskbczjh";
$password = "Howdiarn8.123";
$database = "postgres";


$conn = new PDO(
    "pgsql:host=$host;port=$port;dbname=$database;sslmode=require",
    $user,
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);
