<?php
/**
 * api/report_post.php
 * รายงานโพสว่าสแปม / ข้อมูลผิด
 * POST: post_id, reason (optional)
 * ถูกรายงาน 3 ครั้ง → ซ่อนอัตโนมัติ รอ Admin ตรวจ
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';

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

$reporter_id = (int)$_SESSION['user_id'];
$post_id     = (int)($_POST['post_id'] ?? 0);
$reason      = trim($_POST['reason'] ?? 'spam');

$allowed_reasons = ['spam','wrong_info','duplicate','inappropriate','other'];
if (!in_array($reason, $allowed_reasons)) $reason = 'spam';

if ($post_id < 1) {
    echo json_encode(['success'=>false,'message'=>'ไม่พบโพส']);
    exit;
}

try {
    // ตรวจโพสมีอยู่จริงและไม่ใช่ของตัวเอง
    $post_stmt = $pdo->prepare("SELECT user_id, status FROM posts WHERE id = :id");
    $post_stmt->execute([':id'=>$post_id]);
    $post = $post_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$post) {
        echo json_encode(['success'=>false,'message'=>'ไม่พบโพส']);
        exit;
    }
    if ($post['user_id'] == $reporter_id) {
        echo json_encode(['success'=>false,'message'=>'ไม่สามารถรายงานโพสของตัวเองได้']);
        exit;
    }
    if ($post['status'] === 'deleted') {
        echo json_encode(['success'=>false,'message'=>'โพสนี้ถูกลบแล้ว']);
        exit;
    }

    // ตรวจว่า user นี้รายงานโพสนี้ไปแล้วหรือยัง
    $dup = $pdo->prepare("SELECT id FROM post_reports WHERE post_id = :pid AND reporter_id = :rid");
    $dup->execute([':pid'=>$post_id, ':rid'=>$reporter_id]);
    if ($dup->fetchColumn()) {
        echo json_encode(['success'=>false,'message'=>'คุณรายงานโพสนี้ไปแล้ว']);
        exit;
    }

    // บันทึก report
    $pdo->prepare("
        INSERT INTO post_reports (post_id, reporter_id, reason, created_at)
        VALUES (:pid, :rid, :reason, NOW())
    ")->execute([':pid'=>$post_id, ':rid'=>$reporter_id, ':reason'=>$reason]);

    // นับรายงานทั้งหมดของโพสนี้
    $report_count_stmt = $pdo->prepare("SELECT COUNT(*) FROM post_reports WHERE post_id = :pid");
    $report_count_stmt->execute([':pid'=>$post_id]);
    $report_count = (int)$report_count_stmt->fetchColumn();

    // ถึง threshold → ซ่อนอัตโนมัติ
    $auto_hide_threshold = 3;
    $hidden = false;
    if ($report_count >= $auto_hide_threshold && $post['status'] === 'active') {
        $pdo->prepare("UPDATE posts SET status = 'hidden' WHERE id = :id")
            ->execute([':id'=>$post_id]);
        $hidden = true;
    }

    echo json_encode([
        'success'      => true,
        'message'      => 'รายงานสำเร็จ ขอบคุณที่ช่วยดูแลคุณภาพ',
        'report_count' => $report_count,
        'auto_hidden'  => $hidden,
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาด']);
}
