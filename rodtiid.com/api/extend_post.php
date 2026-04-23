<?php
/**
 * api/extend_post.php
 * ต่ออายุโพส — หักแต้ม points_extend จาก settings
 * POST: post_id
 * คืน JSON { success, expires_at, points_left }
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

$uid     = (int)$_SESSION['user_id'];
$post_id = (int)($_POST['post_id'] ?? 0);

if ($post_id < 1) {
    echo json_encode(['success'=>false,'message'=>'post_id ไม่ถูกต้อง']);
    exit;
}

try {
    // ดึงโพส + category expiry
    $post_stmt = $pdo->prepare("
        SELECT p.id, p.user_id, p.expires_at, p.status,
               c.expiry_minutes
        FROM posts p
        JOIN categories c ON p.category_id = c.id
        WHERE p.id = :id
    ");
    $post_stmt->execute([':id'=>$post_id]);
    $post = $post_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$post) {
        echo json_encode(['success'=>false,'message'=>'ไม่พบโพส']);
        exit;
    }

    // เฉพาะเจ้าของเท่านั้น
    if ((int)$post['user_id'] !== $uid) {
        http_response_code(403);
        echo json_encode(['success'=>false,'message'=>'ไม่มีสิทธิ์ต่ออายุโพสนี้']);
        exit;
    }

    if ($post['status'] === 'deleted') {
        echo json_encode(['success'=>false,'message'=>'โพสนี้ถูกลบแล้ว']);
        exit;
    }

    // ดึงแต้มที่ต้องใช้ + แต้มของ user
    $pts_extend = (int)getSetting($pdo, 'points_extend', 3);
    $user_stmt  = $pdo->prepare("SELECT points FROM users WHERE id = :id");
    $user_stmt->execute([':id'=>$uid]);
    $user_pts = (int)$user_stmt->fetchColumn();

    if ($user_pts < $pts_extend) {
        echo json_encode([
            'success' => false,
            'message' => "แต้มไม่พอ (มี $user_pts แต้ม ต้องการ $pts_extend แต้ม)",
        ]);
        exit;
    }

    // คำนวณ expires_at ใหม่
    // ถ้าหมดอายุแล้ว → นับจาก NOW(), ถ้ายังไม่หมด → ต่อจาก expires_at เดิม
    $expiry_minutes = (int)$post['expiry_minutes'];
    if ($expiry_minutes < 1) {
        echo json_encode(['success'=>false,'message'=>'ประเภทโพสนี้ไม่มีอายุ ไม่ต้องต่ออายุ']);
        exit;
    }

    $base = ($post['expires_at'] && strtotime($post['expires_at']) > time())
        ? $post['expires_at']
        : date('Y-m-d H:i:s');

    $new_expires = date('Y-m-d H:i:s', strtotime($base . " +{$expiry_minutes} minutes"));

    // อัปเดต DB ทั้งหมดใน transaction
    $pdo->beginTransaction();

    // หักแต้ม
    $pdo->prepare("UPDATE users SET points = points - :pts WHERE id = :id")
        ->execute([':pts'=>$pts_extend, ':id'=>$uid]);

    // บันทึก log
    addPoints($pdo, $uid, -$pts_extend, 'extend', $post_id);

    // อัปเดต expires_at + คืน status เป็น active ถ้าเคย hidden เพราะหมดอายุ
    $pdo->prepare("
        UPDATE posts
        SET expires_at = :exp,
            status = CASE WHEN status = 'hidden' THEN 'active' ELSE status END
        WHERE id = :id
    ")->execute([':exp'=>$new_expires, ':id'=>$post_id]);

    $pdo->commit();

    // แต้มคงเหลือ
    $left_stmt = $pdo->prepare("SELECT points FROM users WHERE id = :id");
    $left_stmt->execute([':id'=>$uid]);
    $pts_left = (int)$left_stmt->fetchColumn();

    echo json_encode([
        'success'     => true,
        'message'     => 'ต่ออายุสำเร็จ',
        'expires_at'  => date('d/m/Y H:i', strtotime($new_expires)),
        'points_used' => $pts_extend,
        'points_left' => $pts_left,
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาดในระบบ']);
}
