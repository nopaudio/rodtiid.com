<?php
/**
 * gallery.php — rodtiid.com
 * คลังภาพรายงานจากผู้ใช้ทั่วไทย
 */

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// อัปเดต online_log
if (isLoggedIn()) {
    try {
        $pdo->prepare("
            INSERT INTO online_log (user_id, last_seen)
            VALUES (:uid, NOW())
            ON DUPLICATE KEY UPDATE last_seen = NOW()
        ")->execute([':uid' => $_SESSION['user_id']]);
    } catch (PDOException $e) {}
}

// --- Filter ---
$cat_slug = trim($_GET['cat'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$per_page = 24;
$offset   = ($page - 1) * $per_page;

// --- ประเภทโพส ---
try {
    $categories = $pdo->query("SELECT id, name, slug, icon FROM categories ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $categories = []; }

// --- สร้าง WHERE clause ---
$where  = "p.status = 'active' AND (p.expires_at IS NULL OR p.expires_at > NOW()) AND pi.id IS NOT NULL";
$params = [];
if ($cat_slug) {
    $where   .= " AND c.slug = :slug";
    $params[':slug'] = $cat_slug;
}

// --- นับทั้งหมด ---
try {
    $count_sql = "
        SELECT COUNT(DISTINCT pi.id)
        FROM post_images pi
        JOIN posts p      ON pi.post_id = p.id
        JOIN categories c ON p.category_id = c.id
        WHERE $where
    ";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_imgs = (int)$stmt->fetchColumn();
} catch (PDOException $e) { $total_imgs = 0; }

$total_pages = max(1, (int)ceil($total_imgs / $per_page));
$page = min($page, $total_pages);

// --- ดึงรูป ---
try {
    $sql = "
        SELECT pi.id AS img_id, pi.image_path,
               p.id AS post_id, p.title, p.created_at, p.views,
               c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon,
               u.username
        FROM post_images pi
        JOIN posts p      ON pi.post_id = p.id
        JOIN categories c ON p.category_id = c.id
        JOIN users u      ON p.user_id = u.id
        WHERE $where
        ORDER BY pi.id DESC
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit',  $per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset,   PDO::PARAM_INT);
    $stmt->execute();
    $images = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $images = []; }

// --- SEO ---
$month_th  = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
$today_str = date('j') . ' ' . $month_th[(int)date('n')];
$seo_title = "คลังภาพรายงาน {$today_str} — rodtiid.com";
$seo_desc  = "ภาพถ่ายรายงานจราจร อุบัติเหตุ น้ำท่วม ซ่อมถนน จากผู้ใช้ถนนทั่วไทย อัปเดตเรียลไทม์";

// สีตาม slug
$cat_colors = [
    'traffic'  => '#e53935',
    'accident' => '#6d4c41',
    'roadwork' => '#f57c00',
    'flood'    => '#1565c0',
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($seo_title) ?></title>
<meta name="description" content="<?= h($seo_desc) ?>">
<meta name="robots" content="index, follow">
<link rel="canonical" href="https://rodtiid.com/gallery.php">
<meta property="og:type"        content="website">
<meta property="og:url"         content="https://rodtiid.com/gallery.php">
<meta property="og:title"       content="<?= h($seo_title) ?>">
<meta property="og:description" content="<?= h($seo_desc) ?>">
<meta property="og:image"       content="https://rodtiid.com/og-image.jpg">
<meta name="theme-color" content="#e53935">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
:root {
  --brand: #e53935;
  --brand-dim: rgba(229,57,53,.12);
  --bg: #f4f4f6;
  --card-bg: #fff;
  --text: #1a1a1a;
  --muted: #888;
  --nav-h: 58px;
}
* { font-family: 'Sarabun', sans-serif; box-sizing: border-box; }
html, body { margin:0; padding:0; background: var(--bg); color: var(--text); }
body { padding-bottom: calc(var(--nav-h) + 16px); }

/* ===== Header ===== */
.gallery-header {
  position: sticky;
  top: 0;
  z-index: 500;
  background: #fff;
  border-bottom: 1.5px solid #f0f0f0;
  padding: 10px 14px 0;
  box-shadow: 0 2px 12px rgba(0,0,0,.06);
}
.header-top {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 10px;
}
.top-logo {
  display: inline-flex; align-items: center; gap: 6px;
  color: var(--text);
  font-weight: 800;
  font-size: 1.05rem;
  text-decoration: none;
  flex-shrink: 0;
}
.top-logo .logo-icon {
  width: 30px; height: 30px;
  background: var(--brand);
  border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  color: #fff;
  font-size: .95rem;
  box-shadow: 0 2px 8px rgba(229,57,53,.4);
}
.header-title {
  font-weight: 700;
  font-size: 1rem;
  color: var(--text);
  flex: 1;
}
.img-count {
  font-size: .78rem;
  color: var(--muted);
  white-space: nowrap;
}

/* ===== Filter tabs ===== */
.filter-scroll {
  display: flex;
  gap: 6px;
  overflow-x: auto;
  padding-bottom: 10px;
  scrollbar-width: none;
}
.filter-scroll::-webkit-scrollbar { display: none; }
.filter-tab {
  flex-shrink: 0;
  padding: 5px 14px;
  border-radius: 999px;
  border: 1.5px solid #e8e8e8;
  background: #fff;
  font-size: .78rem;
  font-weight: 700;
  color: #555;
  text-decoration: none;
  white-space: nowrap;
  transition: all .15s;
}
.filter-tab:hover { border-color: var(--brand); color: var(--brand); }
.filter-tab.active {
  background: var(--brand);
  border-color: var(--brand);
  color: #fff;
  box-shadow: 0 2px 8px rgba(229,57,53,.35);
}

/* ===== Masonry Grid ===== */
.gallery-grid {
  columns: 2;
  column-gap: 8px;
  padding: 10px 8px;
}
@media (min-width: 480px) { .gallery-grid { columns: 3; } }
@media (min-width: 768px) { .gallery-grid { columns: 4; column-gap: 10px; padding: 14px; } }
@media (min-width: 1024px) { .gallery-grid { columns: 5; } }

/* ===== Card ===== */
.gal-card {
  display: inline-block;
  width: 100%;
  margin-bottom: 8px;
  border-radius: 12px;
  overflow: hidden;
  background: var(--card-bg);
  box-shadow: 0 1px 6px rgba(0,0,0,.08);
  cursor: pointer;
  break-inside: avoid;
  text-decoration: none;
  color: inherit;
  transition: transform .18s, box-shadow .18s;
  position: relative;
}
.gal-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 6px 20px rgba(0,0,0,.14);
}
.gal-img-wrap {
  position: relative;
  overflow: hidden;
  background: #eee;
}
.gal-img-wrap img {
  width: 100%;
  display: block;
  object-fit: cover;
  transition: transform .3s;
}
.gal-card:hover .gal-img-wrap img { transform: scale(1.04); }

/* Badge ประเภท */
.cat-badge {
  position: absolute;
  top: 7px; left: 7px;
  padding: 3px 8px;
  border-radius: 999px;
  font-size: .68rem;
  font-weight: 700;
  color: #fff;
  backdrop-filter: blur(6px);
  line-height: 1.4;
}

/* Info strip */
.gal-info {
  padding: 7px 9px 8px;
}
.gal-title {
  font-size: .78rem;
  font-weight: 600;
  color: var(--text);
  line-height: 1.35;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 4px;
}
.gal-meta {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: .68rem;
  color: var(--muted);
}
.gal-meta i { font-size: .72rem; }

/* ===== Empty State ===== */
.empty-state {
  text-align: center;
  padding: 60px 20px;
  color: var(--muted);
}
.empty-state i { font-size: 3rem; opacity: .3; margin-bottom: 12px; display: block; }
.empty-state p { font-size: .9rem; }

/* ===== Pagination ===== */
.pagination-wrap {
  display: flex;
  justify-content: center;
  gap: 6px;
  padding: 10px 16px 4px;
  flex-wrap: wrap;
}
.pg-btn {
  padding: 6px 14px;
  border-radius: 999px;
  border: 1.5px solid #e0e0e0;
  background: #fff;
  font-size: .82rem;
  font-weight: 600;
  color: #555;
  text-decoration: none;
  transition: all .15s;
}
.pg-btn:hover { border-color: var(--brand); color: var(--brand); }
.pg-btn.active {
  background: var(--brand);
  border-color: var(--brand);
  color: #fff;
}
.pg-btn.disabled { opacity: .35; pointer-events: none; }

/* ===== Lightbox ===== */
#lightbox {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 9999;
  background: rgba(0,0,0,.92);
  align-items: center;
  justify-content: center;
  flex-direction: column;
  padding: 0;
}
#lightbox.open { display: flex; }
#lb-img {
  max-width: 96vw;
  max-height: 72vh;
  border-radius: 10px;
  object-fit: contain;
  box-shadow: 0 8px 40px rgba(0,0,0,.6);
}
#lb-info {
  margin-top: 14px;
  color: #fff;
  text-align: center;
  padding: 0 20px;
}
#lb-info .lb-title {
  font-size: 1rem;
  font-weight: 700;
  margin-bottom: 4px;
}
#lb-info .lb-meta {
  font-size: .82rem;
  color: rgba(255,255,255,.6);
  display: flex;
  gap: 12px;
  justify-content: center;
  align-items: center;
  flex-wrap: wrap;
}
#lb-link {
  display: inline-block;
  margin-top: 10px;
  padding: 7px 20px;
  background: var(--brand);
  color: #fff;
  border-radius: 999px;
  font-size: .85rem;
  font-weight: 700;
  text-decoration: none;
  transition: background .15s;
}
#lb-link:hover { background: #c62828; }
#lb-close {
  position: fixed;
  top: 14px; right: 14px;
  width: 38px; height: 38px;
  border-radius: 50%;
  background: rgba(255,255,255,.15);
  border: none;
  color: #fff;
  font-size: 1.2rem;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer;
  transition: background .15s;
}
#lb-close:hover { background: rgba(255,255,255,.28); }
#lb-prev, #lb-next {
  position: fixed;
  top: 50%; transform: translateY(-50%);
  width: 42px; height: 42px;
  border-radius: 50%;
  background: rgba(255,255,255,.15);
  border: none;
  color: #fff;
  font-size: 1.25rem;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer;
  transition: background .15s;
}
#lb-prev { left: 10px; }
#lb-next { right: 10px; }
#lb-prev:hover, #lb-next:hover { background: rgba(255,255,255,.28); }

/* ===== Skeleton loading ===== */
.skeleton {
  background: linear-gradient(90deg, #eee 25%, #f5f5f5 50%, #eee 75%);
  background-size: 200% 100%;
  animation: shimmer 1.2s infinite;
  border-radius: 10px;
}
@keyframes shimmer { 0%{background-position:200% 0} 100%{background-position:-200% 0} }
</style>
</head>
<body>

<!-- ===== Header ===== -->
<div class="gallery-header">
  <div class="header-top">
    <a class="top-logo" href="/">
      <span class="logo-icon"><i class="bi bi-car-front-fill"></i></span>รถติด.com
    </a>
    <span class="header-title">📷 คลังภาพ</span>
    <span class="img-count"><?= number_format($total_imgs) ?> ภาพ</span>
  </div>

  <!-- Filter -->
  <div class="filter-scroll">
    <a href="/gallery.php"
       class="filter-tab <?= $cat_slug === '' ? 'active' : '' ?>">
      🗺 ทั้งหมด
    </a>
    <?php foreach ($categories as $cat): ?>
    <a href="/gallery.php?cat=<?= urlencode($cat['slug']) ?>"
       class="filter-tab <?= $cat_slug === $cat['slug'] ? 'active' : '' ?>">
      <?= $cat['icon'] ?> <?= h($cat['name']) ?>
    </a>
    <?php endforeach; ?>
  </div>
</div>

<!-- ===== Gallery Grid ===== -->
<?php if (empty($images)): ?>
<div class="empty-state">
  <i class="bi bi-images"></i>
  <p>ยังไม่มีภาพในหมวดนี้<br>เป็นคนแรกที่รายงานพร้อมภาพ!</p>
  <a href="/member/post_create.php" style="display:inline-block;margin-top:14px;padding:9px 22px;background:var(--brand);color:#fff;border-radius:999px;font-weight:700;text-decoration:none;font-size:.9rem;">
    + รายงานพร้อมภาพ
  </a>
</div>
<?php else: ?>
<div class="gallery-grid" id="gallery-grid">
  <?php foreach ($images as $i => $img):
    $color = $cat_colors[$img['cat_slug']] ?? '#888';
    $img_url = '/uploads/' . ltrim(h($img['image_path']), '/');
    $time_str = timeAgo($img['created_at']);
  ?>
  <a class="gal-card"
     href="/post_view.php?id=<?= $img['post_id'] ?>"
     data-index="<?= $i ?>"
     data-img="<?= $img_url ?>"
     data-title="<?= h($img['title']) ?>"
     data-cat="<?= h($img['cat_icon'] . ' ' . $img['cat_name']) ?>"
     data-user="<?= h($img['username']) ?>"
     data-views="<?= (int)$img['views'] ?>"
     data-time="<?= $time_str ?>"
     data-posturl="/post_view.php?id=<?= $img['post_id'] ?>"
     onclick="openLightbox(event, this)">
    <div class="gal-img-wrap">
      <img src="<?= $img_url ?>"
           alt="<?= h($img['title']) ?>"
           loading="lazy"
           onerror="this.parentElement.style.display='none'">
      <span class="cat-badge" style="background:<?= $color ?>cc;">
        <?= h($img['cat_icon'] . ' ' . $img['cat_name']) ?>
      </span>
    </div>
    <div class="gal-info">
      <div class="gal-title"><?= h($img['title']) ?></div>
      <div class="gal-meta">
        <span><i class="bi bi-person"></i> <?= h($img['username']) ?></span>
        <span><i class="bi bi-eye"></i> <?= (int)$img['views'] ?></span>
        <span><?= $time_str ?></span>
      </div>
    </div>
  </a>
  <?php endforeach; ?>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="pagination-wrap">
  <?php
  $q_base = $cat_slug ? "cat={$cat_slug}&" : '';
  ?>
  <a href="?<?= $q_base ?>page=<?= $page - 1 ?>"
     class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>">
    <i class="bi bi-chevron-left"></i>
  </a>
  <?php
  $start = max(1, $page - 2);
  $end   = min($total_pages, $page + 2);
  if ($start > 1): ?>
    <a href="?<?= $q_base ?>page=1" class="pg-btn">1</a>
    <?php if ($start > 2): ?><span style="padding:6px 4px;color:#aaa">…</span><?php endif; ?>
  <?php endif;
  for ($p = $start; $p <= $end; $p++): ?>
    <a href="?<?= $q_base ?>page=<?= $p ?>"
       class="pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
  <?php endfor;
  if ($end < $total_pages): ?>
    <?php if ($end < $total_pages - 1): ?><span style="padding:6px 4px;color:#aaa">…</span><?php endif; ?>
    <a href="?<?= $q_base ?>page=<?= $total_pages ?>" class="pg-btn"><?= $total_pages ?></a>
  <?php endif; ?>
  <a href="?<?= $q_base ?>page=<?= $page + 1 ?>"
     class="pg-btn <?= $page >= $total_pages ? 'disabled' : '' ?>">
    <i class="bi bi-chevron-right"></i>
  </a>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- ===== Lightbox ===== -->
<div id="lightbox" role="dialog" aria-modal="true">
  <button id="lb-close" onclick="closeLightbox()" title="ปิด"><i class="bi bi-x-lg"></i></button>
  <button id="lb-prev"  onclick="lbNav(-1)"><i class="bi bi-chevron-left"></i></button>
  <button id="lb-next"  onclick="lbNav(+1)"><i class="bi bi-chevron-right"></i></button>
  <img id="lb-img" src="" alt="">
  <div id="lb-info">
    <div class="lb-title" id="lb-title"></div>
    <div class="lb-meta">
      <span id="lb-cat"></span>
      <span>👤 <span id="lb-user"></span></span>
      <span>👁 <span id="lb-views"></span></span>
      <span id="lb-time"></span>
    </div>
    <a id="lb-link" href="#">ดูรายละเอียดโพส →</a>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// --- Lightbox ---
const cards = Array.from(document.querySelectorAll('.gal-card'));
let currentIdx = 0;

function openLightbox(e, el) {
  e.preventDefault();
  currentIdx = parseInt(el.dataset.index);
  showLightbox(currentIdx);
}

function showLightbox(idx) {
  const el = cards[idx];
  if (!el) return;
  document.getElementById('lb-img').src     = el.dataset.img;
  document.getElementById('lb-title').textContent = el.dataset.title;
  document.getElementById('lb-cat').textContent   = el.dataset.cat;
  document.getElementById('lb-user').textContent  = el.dataset.user;
  document.getElementById('lb-views').textContent = el.dataset.views;
  document.getElementById('lb-time').textContent  = el.dataset.time;
  document.getElementById('lb-link').href         = el.dataset.posturl;
  document.getElementById('lightbox').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeLightbox() {
  document.getElementById('lightbox').classList.remove('open');
  document.getElementById('lb-img').src = '';
  document.body.style.overflow = '';
}

function lbNav(dir) {
  currentIdx = (currentIdx + dir + cards.length) % cards.length;
  showLightbox(currentIdx);
}

// คีย์บอร์ด
document.addEventListener('keydown', e => {
  const lb = document.getElementById('lightbox');
  if (!lb.classList.contains('open')) return;
  if (e.key === 'Escape')      closeLightbox();
  if (e.key === 'ArrowLeft')   lbNav(-1);
  if (e.key === 'ArrowRight')  lbNav(+1);
});

// คลิกพื้นหลัง Lightbox ปิด
document.getElementById('lightbox').addEventListener('click', e => {
  if (e.target.id === 'lightbox') closeLightbox();
});

// Swipe mobile
let tsX = 0;
document.getElementById('lightbox').addEventListener('touchstart', e => { tsX = e.touches[0].clientX; }, { passive:true });
document.getElementById('lightbox').addEventListener('touchend',   e => {
  const dx = e.changedTouches[0].clientX - tsX;
  if (Math.abs(dx) > 50) lbNav(dx < 0 ? 1 : -1);
});
</script>

<?php require_once 'includes/bottom_nav.php'; ?>
</body>
</html>
