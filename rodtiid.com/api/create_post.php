<?php
/**
 * api/create_post.php
 * สร้างโพสใหม่แบบ JSON API (สำหรับ mobile / third-party client)
 * POST: title, description, category_id, lat, lng
 * FILES: images[] (optional, สูงสุด 3 รูป)
 * คืน JSON { success, post_id, points_earned, expires_at }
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

$uid = (int)$_SESSION['user_id'];

// ===== ตรวจสแปม =====
// 1) โควตารายวัน
$user_stmt = $pdo->prepare("SELECT rank, points, is_verified FROM users WHERE id=:id");
$user_stmt->execute([':id'=>$uid]);
$user = $user_stmt->fetch(PDO::FETCH_ASSOC);

$is_verified  = (bool)($user['is_verified'] ?? false);
$daily_limit  = (int)getSetting($pdo, 'daily_post_limit', 3);

if (!$is_verified) {
    $day_cnt = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE user_id=:uid AND DATE(created_at)=CURDATE()");
    $day_cnt->execute([':uid'=>$uid]);
    if ((int)$day_cnt->fetchColumn() >= $daily_limit) {
        http_response_code(429);
        echo json_encode(['success'=>false,'message'=>"โพสเกินโควตาวันนี้ ($daily_limit ครั้ง/วัน)"]);
        exit;
    }
}

// 2) IP limit
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ip_limit = (int)getSetting($pdo, 'ip_post_limit_per_hour', 10);
$ip_stmt  = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE ip_address=:ip AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
$ip_stmt->execute([':ip'=>$ip]);
if ((int)$ip_stmt->fetchColumn() >= $ip_limit) {
    http_response_code(429);
    echo json_encode(['success'=>false,'message'=>'โพสเกินกำหนดต่อชั่วโมง กรุณารอสักครู่']);
    exit;
}

// ===== Validate fields =====
$title       = trim($_POST['title']       ?? '');
$description = trim($_POST['description'] ?? '');
$category_id = (int)($_POST['category_id'] ?? 0);
$lat         = trim($_POST['lat']          ?? '');
$lng         = trim($_POST['lng']          ?? '');
$place_name  = trim($_POST['place_name'] ?? '');

$errors = [];
if (strlen($title) < 5)                       $errors[] = 'ชื่อเรื่องต้องไม่น้อยกว่า 5 ตัวอักษร';
if (strlen($title) > 120)                     $errors[] = 'ชื่อเรื่องยาวเกิน 120 ตัวอักษร';
if ($category_id < 1)                         $errors[] = 'กรุณาระบุ category_id';
if (!is_numeric($lat) || !is_numeric($lng))   $errors[] = 'lat/lng ไม่ถูกต้อง';
if ((float)$lat < -90  || (float)$lat > 90)  $errors[] = 'lat ต้องอยู่ระหว่าง -90 ถึง 90';
if ((float)$lng < -180 || (float)$lng > 180) $errors[] = 'lng ต้องอยู่ระหว่าง -180 ถึง 180';

// ตรวจ category
if (empty($errors)) {
    $cat_stmt = $pdo->prepare("SELECT id, expiry_minutes FROM categories WHERE id=:id");
    $cat_stmt->execute([':id'=>$category_id]);
    $cat = $cat_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cat) $errors[] = 'category_id ไม่ถูกต้อง';
}

if (!empty($errors)) {
    http_response_code(422);
    echo json_encode(['success'=>false,'message'=>implode(', ', $errors), 'errors'=>$errors]);
    exit;
}

// ===== Insert =====
try {
    $expiry_minutes = (int)$cat['expiry_minutes'];
    $expires_at = $expiry_minutes > 0
        ? date('Y-m-d H:i:s', strtotime("+{$expiry_minutes} minutes"))
        : null;

    $ins = $pdo->prepare("
INSERT INTO posts (user_id, category_id, title, description, lat, lng, place_name, ip_address, expires_at, status, created_at)
VALUES (:uid, :cat, :title, :desc, :lat, :lng, :place, :ip, :exp, 'active', NOW())
    ");
    $ins->execute([
        ':uid'   => $uid,
        ':cat'   => $category_id,
        ':title' => $title,
        ':desc'  => $description,
        ':lat'   => (float)$lat,
        ':lng'   => (float)$lng,
        ':place' => $place_name ?: null,
        ':ip'    => $ip,
        ':exp'   => $expires_at,
    ]);
    $post_id = (int)$pdo->lastInsertId();

    // แต้มโพส
    $pts_post  = (int)getSetting($pdo, 'points_post', 10);
    $pts_image = (int)getSetting($pdo, 'points_image', 3);
    addPoints($pdo, $uid, $pts_post, 'post', $post_id);
    $points_earned = $pts_post;

    // อัพโหลดรูป (สูงสุด 3 รูป)
    $uploaded_images = [];
    if (!empty($_FILES['images']['name'][0])) {
        foreach ($_FILES['images']['name'] as $i => $fname) {
            if ($i >= 3) break;
            if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) continue;
            $file = [
                'name'     => $_FILES['images']['name'][$i],
                'type'     => $_FILES['images']['type'][$i],
                'tmp_name' => $_FILES['images']['tmp_name'][$i],
                'error'    => $_FILES['images']['error'][$i],
                'size'     => $_FILES['images']['size'][$i],
            ];
            $path = uploadImage($file, '../uploads/');
            if ($path) {
                $pdo->prepare("INSERT INTO post_images (post_id, image_path) VALUES (:pid,:path)")
                    ->execute([':pid'=>$post_id, ':path'=>$path]);
                $uploaded_images[] = '/uploads/'.$path;
            }
        }
        if (!empty($uploaded_images)) {
            addPoints($pdo, $uid, $pts_image, 'image_bonus', $post_id);
            $points_earned += $pts_image;
        }
    }

    updateRank($pdo, $uid);

    // คืน user points ล่าสุด
    $pts_now = (int)$pdo->prepare("SELECT points FROM users WHERE id=:id")
        ->execute([':id'=>$uid]) ? 0 : 0;
    $ps2 = $pdo->prepare("SELECT points FROM users WHERE id=:id");
    $ps2->execute([':id'=>$uid]);
    $pts_now = (int)$ps2->fetchColumn();

    echo json_encode([
        'success'        => true,
        'post_id'        => $post_id,
        'points_earned'  => $points_earned,
        'points_total'   => $pts_now,
        'expires_at'     => $expires_at,
        'images'         => $uploaded_images,
        'url'            => '/post_view.php?id='.$post_id,
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาดในระบบ']);
}
