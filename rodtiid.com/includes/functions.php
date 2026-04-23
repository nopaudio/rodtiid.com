<?php
// includes/functions.php

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

function e(string $str): string {
    return h($str);
}

/**
 * ดึงค่า setting จากตาราง settings
 */
function getSetting(PDO $pdo, string $key, $default = null) {
    static $cache = [];
    if (isset($cache[$key])) return $cache[$key];

    $stmt = $pdo->prepare("SELECT value FROM settings WHERE `key` = ? LIMIT 1");
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $cache[$key] = $row ? $row['value'] : $default;
    return $cache[$key];
}

/**
 * เพิ่ม/ลดแต้มสมาชิก พร้อมบันทึก points_log
 * $delta = จำนวนแต้ม (บวก = ได้, ลบ = เสีย)
 * $type  = ประเภท เช่น 'post_create', 'extend_post', 'redeem' ฯลฯ
 */
function addPoints(PDO $pdo, int $userId, int $delta, string $type, string $note = ''): bool {
    try {
        $pdo->beginTransaction();

        // อัปเดตแต้มใน users
        $stmt = $pdo->prepare(
            "UPDATE users SET points = GREATEST(0, points + ?) WHERE id = ?"
        );
        $stmt->execute([$delta, $userId]);

        // บันทึก log (คอลัมน์จริงใน DB: points, reason, note)
        $stmt2 = $pdo->prepare(
            "INSERT INTO points_log (user_id, points, reason, note, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        );
        $stmt2->execute([$userId, $delta, $type, $note]);

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('addPoints error: ' . $e->getMessage());
        return false;
    }
}

/**
 * อัปเดตยศสมาชิกตามเงื่อนไข
 * 🔵 Beginner  → เริ่มต้น
 * 🟢 Reporter  → 10+ แต้ม
 * 🟡 Pro       → 20+ แต้ม
 * 🔴 Star      → 50+ แต้ม + 50 followers + verified
 */
function updateRank(PDO $pdo, int $userId): void {
    $stmt = $pdo->prepare(
        "SELECT u.points, u.is_verified,
                (SELECT COUNT(*) FROM follows WHERE following_id = u.id) AS follower_count
         FROM users u WHERE u.id = ? LIMIT 1"
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) return;

    $points   = (int)$user['points'];
    $verified = (bool)$user['is_verified'];
    $followers = (int)$user['follower_count'];

    if ($points >= 50 && $followers >= 50 && $verified) {
        $rank = 'star';
    } elseif ($points >= 20) {
        $rank = 'pro';
    } elseif ($points >= 10) {
        $rank = 'reporter';
    } else {
        $rank = 'beginner';
    }

    $pdo->prepare("UPDATE users SET rank = ? WHERE id = ?")->execute([$rank, $userId]);
}

/**
 * อัปโหลดรูปภาพ (รองรับ jpg/png/webp/gif) ขนาดไม่เกิน 5 MB
 * คืนค่า path ที่บันทึก หรือ false ถ้าล้มเหลว
 */
function uploadImage(array $file, string $subDir = 'posts'): string|false {
    $subDir = trim($subDir, './\\ ');   //
    $uploadDir = BASE_PATH . '/uploads/' . $subDir . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $maxSize      = 5 * 1024 * 1024; // 5 MB

    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > $maxSize) return false;

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, $allowedTypes, true)) return false;

    $ext      = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        default      => 'jpg'
    };
    $filename = uniqid('img_', true) . '.' . $ext;
    $dest     = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) return false;

    return 'uploads/' . $subDir . '/' . $filename;
}

/**
 * แสดงเวลาแบบ "เมื่อกี้ / 5 นาทีที่แล้ว / 2 ชั่วโมงที่แล้ว ฯลฯ"
 */
function timeAgo(string $datetime): string {
    $tz   = new DateTimeZone('Asia/Bangkok');
    $now  = new DateTime('now', $tz);
    $past = new DateTime($datetime, $tz);
    $diff = $now->getTimestamp() - $past->getTimestamp();

    if ($diff < 60)          return 'เมื่อกี้';
    if ($diff < 3600)        return (int)($diff / 60) . ' นาทีที่แล้ว (' . $past->format('H:i') . ' น.)';
    if ($diff < 86400)       return (int)($diff / 3600) . ' ชั่วโมงที่แล้ว (' . $past->format('H:i') . ' น.)';
    if ($diff < 86400 * 7)   return (int)($diff / 86400) . ' วันที่แล้ว';
    if ($diff < 86400 * 30)  return (int)($diff / (86400 * 7)) . ' สัปดาห์ที่แล้ว';
    if ($diff < 86400 * 365) return (int)($diff / (86400 * 30)) . ' เดือนที่แล้ว';
    return (int)($diff / (86400 * 365)) . ' ปีที่แล้ว';
}

/**
 * ตรวจสอบว่า user ถูกแบนอยู่หรือเปล่า ถ้าใช่ → destroy session แล้ว redirect
 */
function checkBanned(PDO $pdo, int $userId): void {
    $stmt = $pdo->prepare("SELECT status FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['status'] === 'banned') {
        session_destroy();
        header('Location: /login.php?err=banned');
        exit;
    }
}

/**
 * ส่ง JSON response แล้วจบ script
 */
function jsonResponse(array $data, int $httpCode = 200): never {
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Sanitize string สำหรับแสดงผล HTML
 */
function h(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}