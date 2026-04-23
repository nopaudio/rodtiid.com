<?php
// =============================================
// ThaiRoadReport — db.php
// เชื่อมต่อฐานข้อมูล MySQL
// =============================================


date_default_timezone_set('Asia/Bangkok');

define('DB_HOST', 'localhost');
define('DB_USER', 'xxvdoxxc_rodtiid');       // ← เปลี่ยนตรงนี้
define('DB_PASS', '0804441958');   // ← เปลี่ยนตรงนี้
define('DB_NAME', 'xxvdoxxc_rodtiid');     // ← เปลี่ยนตรงนี้
define('DB_CHARSET', 'utf8mb4');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    // ตั้ง MySQL timezone ให้ตรงกับไทย — ทำให้ NOW() และ created_at ถูกต้อง
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    // Production: ซ่อน error จากผู้ใช้
    error_log("DB Connection Error: " . $e->getMessage());
    die(json_encode(['success' => false, 'message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้']));
}
