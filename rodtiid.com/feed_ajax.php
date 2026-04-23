<?php
/**
 * feed_ajax.php — ดึง feed ใหม่แบบ JSON สำหรับ auto-refresh
 */
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$filter_slug = trim($_GET['cat'] ?? '');
$params = [];
$where_cat = '';
if ($filter_slug !== '') {
    $where_cat = " AND c.slug = :slug ";
    $params[':slug'] = $filter_slug;
}

$rank_badge = [
    'beginner' => ['🔵','#5c9bd6'],
    'reporter' => ['🟢','#43a047'],
    'pro'      => ['🟡','#f9a825'],
    'star'     => ['🔴','#e53935'],
];

try {
    $params[':limit']  = 20;
    $params[':offset'] = 0;
    $stmt = $pdo->prepare("
        SELECT p.id, p.title, p.views, p.place_name, p.created_at,
               c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon,
               u.username, u.rank AS user_rank,
               (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id = p.id) AS img_count,
               (SELECT pi2.image_path FROM post_images pi2 WHERE pi2.post_id = p.id ORDER BY pi2.id ASC LIMIT 1) AS thumb
        FROM posts p
        JOIN categories c ON p.category_id = c.id
        JOIN users u      ON p.user_id = u.id
        WHERE p.status = 'active'
          AND (p.expires_at IS NULL OR p.expires_at > NOW())
          $where_cat
        ORDER BY p.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $type = ($k === ':limit' || $k === ':offset') ? PDO::PARAM_INT : PDO::PARAM_STR;
        $stmt->bindValue($k, $v, $type);
    }
    $stmt->execute();
    $feed = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $feed = []; }

try {
    $online = (int)$pdo->query("SELECT COUNT(*) FROM online_log WHERE last_seen > DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->fetchColumn();
} catch (PDOException $e) { $online = 0; }

// สร้าง HTML cards
ob_start();
foreach ($feed as $f) {
    $cat_class = match($f['cat_slug']) {
        'traffic'  => 'cat-traffic',
        'accident' => 'cat-accident',
        'roadwork' => 'cat-roadwork',
        'flood'    => 'cat-flood',
        default    => 'cat-default',
    };
    $rank_info = $rank_badge[$f['user_rank']] ?? ['','#999'];
    $time_ago  = timeAgo($f['created_at']);
    ?>
    <a class="feed-card" href="/post_view.php?id=<?= (int)$f['id'] ?>" data-id="<?= (int)$f['id'] ?>">
      <div class="card-inner">
        <div class="card-thumb">
          <?php if ($f['thumb']): ?>
            <img src="/uploads/<?= ltrim(h($f['thumb']), '/') ?>" alt="<?= h($f['title']) ?>" loading="lazy">
            <?php if ($f['img_count'] > 1): ?>
              <span class="card-img-count"><i class="bi bi-images"></i> <?= (int)$f['img_count'] ?></span>
            <?php endif; ?>
          <?php else: ?>
            <div class="card-thumb-placeholder"><?= $f['cat_icon'] ?></div>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <div>
            <div class="cat-badge <?= $cat_class ?>"><?= $f['cat_icon'] ?> <?= h($f['cat_name']) ?></div>
            <div class="card-title"><?= h($f['title']) ?></div>
            <?php if (!empty($f['place_name'])): ?>
            <div class="card-place"><i class="bi bi-geo-alt-fill"></i> <?= h($f['place_name']) ?></div>
            <?php endif; ?>
          </div>
          <div class="card-meta">
            <span class="meta-user"><span><?= $rank_info[0] ?></span> <?= h($f['username']) ?></span>
            <span><i class="bi bi-clock"></i> <?= $time_ago ?></span>
            <span><i class="bi bi-eye"></i> <?= number_format((int)$f['views']) ?></span>
          </div>
        </div>
      </div>
    </a>
    <?php
}
$html = ob_get_clean();

$ids      = array_column($feed, 'id');
$first_id = $ids[0] ?? 0;

echo json_encode([
    'success'  => true,
    'html'     => $html,
    'ids'      => $ids,
    'first_id' => $first_id,
    'online'   => $online,
    'count'    => count($feed),
], JSON_UNESCAPED_UNICODE);
