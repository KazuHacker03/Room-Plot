<?php
$host   = 'localhost';
$dbname = 'class_scheduler';
$dbuser = 'root';
$dbpass = '';   // sa XAMPP, blangko ang password ng root

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}