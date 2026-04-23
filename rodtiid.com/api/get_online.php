<?php
/**
 * api/get_online.php
 * คืนจำนวนคนออนไลน์ในช่วง 5 นาทีล่าสุด
 * ถ้า login อยู่จะ update last_seen ด้วย
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// อัปเดต last_seen ถ้า login อยู่
if (isLoggedIn()) {
    try {
        $pdo->prepare("
            INSERT INTO online_log (user_id, last_seen)
            VALUES (:uid, NOW())
            ON DUPLICATE KEY UPDATE last_seen = NOW()
        ")->execute([':uid' => $_SESSION['user_id']]);
    } catch (PDOException $e) { /* silent */ }
}

// นับคนออนไลน์ (5 นาทีล่าสุด)
try {
    $count = (int)$pdo->query("
        SELECT COUNT(*) FROM online_log
        WHERE last_seen > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ")->fetchColumn();

    echo json_encode([
        'success' => true,
        'count'   => $count,
        'ts'      => time(),
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'count' => 0]);
}
