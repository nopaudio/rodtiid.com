<?php
/**
 * api/get_pins.php
 * ดึงหมุดที่ยังไม่หมดอายุจาก DB ส่งกลับเป็น JSON ให้ Leaflet.js
 */

require_once '../includes/db.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');

// --- รับ optional filter ---
$category = isset($_GET['category']) ? trim($_GET['category']) : '';

// --- bbox filter (Leaflet ส่งมาเพื่อโหลดเฉพาะพื้นที่ที่มองเห็น) ---
$use_bbox = false;
if (
    isset($_GET['south'], $_GET['west'], $_GET['north'], $_GET['east']) &&
    is_numeric($_GET['south']) && is_numeric($_GET['west']) &&
    is_numeric($_GET['north']) && is_numeric($_GET['east'])
) {
    $south = (float)$_GET['south'];
    $west  = (float)$_GET['west'];
    $north = (float)$_GET['north'];
    $east  = (float)$_GET['east'];
    $use_bbox = true;
}

try {
    $sql = "
        SELECT
            p.id,
            p.title,
            p.lat,
            p.lng,
            p.views,
            p.created_at,
            p.expires_at,
            c.name    AS category_name,
            c.slug    AS category_slug,
            c.icon    AS category_icon,
            u.username,
            u.rank    AS user_rank,
            (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id = p.id) AS image_count,
            (SELECT image_path FROM post_images pi2 WHERE pi2.post_id = p.id ORDER BY pi2.id ASC LIMIT 1) AS first_image
        FROM posts p
        JOIN categories c ON p.category_id = c.id
        JOIN users u      ON p.user_id = u.id
        WHERE p.status = 'active'
          AND (p.expires_at IS NULL OR p.expires_at > NOW())
    ";

    $params = [];

    // กรองตาม category slug
    if ($category !== '') {
        $sql .= " AND c.slug = :category";
        $params[':category'] = $category;
    }

    // กรองตาม bounding box
    if ($use_bbox) {
        $sql .= "
          AND p.lat BETWEEN :south AND :north
          AND p.lng BETWEEN :west  AND :east
        ";
        $params[':south'] = $south;
        $params[':north'] = $north;
        $params[':west']  = $west;
        $params[':east']  = $east;
    }

    $sql .= " ORDER BY p.created_at DESC LIMIT 500";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --- แปลงข้อมูลให้ Leaflet ใช้งานง่าย ---
    $pins = [];
    foreach ($rows as $row) {
        // ✅ แก้ไข: เพิ่ม /uploads/ นำหน้า เพื่อให้ path ตรงกับที่ post_view.php ใช้
        $image_url = null;
        if (!empty($row['first_image'])) {
            $image_url = '/uploads/' . ltrim($row['first_image'], '/');
        }

        $pins[] = [
            'id'            => (int)$row['id'],
            'title'         => $row['title'],
            'lat'           => (float)$row['lat'],
            'lng'           => (float)$row['lng'],
            'views'         => (int)$row['views'],
            'created_at'    => $row['created_at'],
            'expires_at'    => $row['expires_at'],
            'time_ago'      => timeAgo($row['created_at']),
            'category'      => [
                'name' => $row['category_name'],
                'slug' => $row['category_slug'],
                'icon' => $row['category_icon'],
            ],
            'user'          => [
                'username' => $row['username'],
                'rank'     => $row['user_rank'],
            ],
            'has_image'     => (int)$row['image_count'] > 0,
            'image_url'     => $image_url,
            'url'           => '/post_view.php?id=' . $row['id'],
        ];
    }

    echo json_encode([
        'success' => true,
        'count'   => count($pins),
        'pins'    => $pins,
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error',
    ], JSON_UNESCAPED_UNICODE);
}
