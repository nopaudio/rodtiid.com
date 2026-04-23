<?php
/**
 * admin/ajax/moderate_post.php
 * AJAX endpoint สำหรับอนุมัติ / ลบโพสจาก Admin Dashboard
 * POST: post_id, status ('active' | 'deleted')
 * คืน JSON { success, message }
 */

require_once '../../includes/db.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

// ต้องเป็น Admin เท่านั้น
if (!isLoggedIn() || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success'=>false,'message'=>'ไม่มีสิทธิ์']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success'=>false,'message'=>'Method not allowed']);
    exit;
}

$post_id   = (int)($_POST['post_id'] ?? 0);
$new_status = trim($_POST['status']   ?? '');

$allowed_statuses = ['active', 'deleted', 'hidden'];

if ($post_id < 1) {
    echo json_encode(['success'=>false,'message'=>'post_id ไม่ถูกต้อง']);
    exit;
}

if (!in_array($new_status, $allowed_statuses)) {
    echo json_encode(['success'=>false,'message'=>'status ไม่ถูกต้อง']);
    exit;
}

try {
    // ตรวจโพสมีอยู่จริง
    $chk = $pdo->prepare("SELECT id, status FROM posts WHERE id=:id");
    $chk->execute([':id'=>$post_id]);
    $post = $chk->fetch(PDO::FETCH_ASSOC);

    if (!$post) {
        echo json_encode(['success'=>false,'message'=>'ไม่พบโพสนี้']);
        exit;
    }

    // อัปเดต status
    $pdo->prepare("UPDATE posts SET status=:s WHERE id=:id")
        ->execute([':s'=>$new_status, ':id'=>$post_id]);

    // ถ้าอนุมัติ (active) → ล้าง report ทั้งหมดของโพสนี้
    if ($new_status === 'active') {
        $pdo->prepare("DELETE FROM post_reports WHERE post_id=:id")
            ->execute([':id'=>$post_id]);
    }

    $labels = [
        'active'  => 'อนุมัติโพสแล้ว',
        'deleted' => 'ลบโพสแล้ว',
        'hidden'  => 'ซ่อนโพสแล้ว',
    ];

    echo json_encode([
        'success'    => true,
        'message'    => $labels[$new_status] ?? 'ดำเนินการแล้ว',
        'post_id'    => $post_id,
        'new_status' => $new_status,
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาดในระบบ']);
}
