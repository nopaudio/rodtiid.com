<?php
/**
 * api/follow.php
 * Toggle follow / unfollow — POST: user_id
 * คืน JSON { success, action: 'follow'|'unfollow', followers }
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success'=>false,'message'=>'กรุณาเข้าสู่ระบบ']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success'=>false,'message'=>'Method not allowed']);
    exit;
}

$follower_id  = (int)$_SESSION['user_id'];
$following_id = (int)($_POST['user_id'] ?? 0);

// ห้าม follow ตัวเอง
if ($following_id < 1 || $following_id === $follower_id) {
    echo json_encode(['success'=>false,'message'=>'ไม่สามารถ follow ได้']);
    exit;
}

// ตรวจว่า target มีอยู่จริง
$target = $pdo->prepare("SELECT id FROM users WHERE id = :id");
$target->execute([':id' => $following_id]);
if (!$target->fetchColumn()) {
    echo json_encode(['success'=>false,'message'=>'ไม่พบผู้ใช้']);
    exit;
}

try {
    // ตรวจสถานะปัจจุบัน
    $check = $pdo->prepare("SELECT id FROM follows WHERE follower_id = :fid AND following_id = :tid");
    $check->execute([':fid'=>$follower_id, ':tid'=>$following_id]);
    $already = $check->fetchColumn();

    if ($already) {
        // === Unfollow ===
        $pdo->prepare("DELETE FROM follows WHERE follower_id = :fid AND following_id = :tid")
            ->execute([':fid'=>$follower_id, ':tid'=>$following_id]);

        // ลด follower_count (ไม่ต่ำกว่า 0)
        $pdo->prepare("UPDATE users SET follower_count = GREATEST(0, follower_count - 1) WHERE id = :id")
            ->execute([':id'=>$following_id]);

        $action = 'unfollow';
    } else {
        // === Follow ===
        $pdo->prepare("INSERT IGNORE INTO follows (follower_id, following_id, created_at) VALUES (:fid, :tid, NOW())")
            ->execute([':fid'=>$follower_id, ':tid'=>$following_id]);

        // เพิ่ม follower_count
        $pdo->prepare("UPDATE users SET follower_count = follower_count + 1 WHERE id = :id")
            ->execute([':id'=>$following_id]);

        // แต้ม follow ให้เจ้าของ
        $pts_follow = (int)getSetting($pdo, 'points_follow', 2);
        addPoints($pdo, $following_id, $pts_follow, 'follow');
        updateRank($pdo, $following_id);

        $action = 'follow';
    }

    // ดึง follower_count ล่าสุด
    $new_count = (int)$pdo->prepare("SELECT follower_count FROM users WHERE id = :id")
        ->execute([':id'=>$following_id]) ? 0 : 0;
    $cnt_stmt = $pdo->prepare("SELECT follower_count FROM users WHERE id = :id");
    $cnt_stmt->execute([':id'=>$following_id]);
    $new_count = (int)$cnt_stmt->fetchColumn();

    echo json_encode([
        'success'   => true,
        'action'    => $action,
        'followers' => $new_count,
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาด']);
}
