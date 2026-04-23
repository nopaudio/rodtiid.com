<?php
/**
 * feed.php — rodtiid.com
 * ฟิดรายงานรถติด — แสดงโพสล่าสุดแบบ card list
 */

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// อัปเดต online_log ถ้า login อยู่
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
$filter_slug = trim($_GET['cat'] ?? '');
$page        = max(1, (int)($_GET['page'] ?? 1));
$per_page    = 20;
$offset      = ($page - 1) * $per_page;

// --- Categories ---
try {
    $categories = $pdo->query("SELECT id, name, slug, icon FROM categories ORDER BY id")
                      ->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $categories = []; }

// --- Build query with optional category filter ---
$where_cat = '';
$params    = [];
if ($filter_slug !== '') {
    $where_cat = " AND c.slug = :slug ";
    $params[':slug'] = $filter_slug;
}

// --- Total count for pagination ---
try {
    $count_sql = "
        SELECT COUNT(*) FROM posts p
        JOIN categories c ON p.category_id = c.id
        WHERE p.status = 'active'
          AND (p.expires_at IS NULL OR p.expires_at > NOW())
          $where_cat
    ";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
} catch (PDOException $e) { $total = 0; }

$total_pages = max(1, (int)ceil($total / $per_page));

// --- Feed query ---
try {
    $params[':limit']  = $per_page;
    $params[':offset'] = $offset;

    $feed_sql = "
        SELECT p.id, p.title, p.description, p.views, p.lat, p.lng, p.place_name, p.created_at,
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
    ";
    $stmt = $pdo->prepare($feed_sql);
    foreach ($params as $k => $v) {
        if ($k === ':limit' || $k === ':offset') {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($k, $v);
        }
    }
    $stmt->execute();
    $feed = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $feed = []; }

// --- Online count ---
try {
    $online_count = (int)$pdo->query("SELECT COUNT(*) FROM online_log WHERE last_seen > DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->fetchColumn();
} catch (PDOException $e) { $online_count = 0; }

// --- SEO ---
$month_th  = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
$today_str = date('j') . ' ' . $month_th[(int)date('n')];
$cat_label = '';
foreach ($categories as $c) {
    if ($c['slug'] === $filter_slug) { $cat_label = $c['icon'] . ' ' . $c['name']; break; }
}

$cat_seo_names = [
    'traffic'  => 'รถติด',
    'accident' => 'อุบัติเหตุ',
    'roadwork' => 'ซ่อมถนน',
    'flood'    => 'น้ำท่วม',
];
$cat_seo_label = $cat_seo_names[$filter_slug] ?? '';

if ($cat_seo_label) {
    $seo_title = "รายงาน{$cat_seo_label} วันนี้ {$today_str} — อัปเดตสดทั่วไทย | rodtiid.com";
    $seo_desc  = "ดูรายงาน{$cat_seo_label}สด วันนี้ {$today_str} อัปเดตเรียลไทม์โดยผู้ใช้ถนนทั่วไทย พบ {$total} รายการ ที่ rodtiid.com";
} else {
    $seo_title = "ฟีดรายงานรถติด วันนี้ {$today_str} — รถติด อุบัติเหตุ น้ำท่วม ซ่อมถนน | rodtiid.com";
    $seo_desc  = "ฟีดรายงานรถติด อุบัติเหตุ น้ำท่วม ซ่อมถนน อัปเดตเรียลไทม์โดยผู้ใช้ถนนทั่วไทย วันนี้ {$today_str} พบรายงานล่าสุด {$total} รายการ ที่ rodtiid.com";
}

$rank_badge = [
    'beginner' => ['🔵','#5c9bd6'],
    'reporter' => ['🟢','#43a047'],
    'pro'      => ['🟡','#f9a825'],
    'star'     => ['🔴','#e53935'],
];

function filterUrl(string $slug, int $page = 1): string {
    $p = [];
    if ($slug !== '') $p['cat'] = $slug;
    if ($page > 1)    $p['page'] = $page;
    return '/feed.php' . ($p ? '?' . http_build_query($p) : '');
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($seo_title) ?></title>
<meta name="description" content="<?= h($seo_desc) ?>">
<meta name="keywords" content="รถติด,รถติดวันนี้,<?= $cat_seo_label ? h($cat_seo_label).'วันนี้,' : '' ?>รายงานรถติด,อุบัติเหตุ,น้ำท่วม,ซ่อมถนน,ปิดถนน,รถติดกรุงเทพ,รถติดทางด่วน,rodtiid">
<meta name="robots" content="index, follow">
<link rel="canonical" href="https://rodtiid.com/feed.php<?= $filter_slug ? '?cat='.h($filter_slug) : '' ?>">
<meta property="og:type"        content="website">
<meta property="og:url"         content="https://rodtiid.com/feed.php<?= $filter_slug ? '?cat='.h($filter_slug) : '' ?>">
<meta property="og:title"       content="<?= h($seo_title) ?>">
<meta property="og:description" content="<?= h($seo_desc) ?>">
<meta property="og:image"       content="https://rodtiid.com/og-image.jpg">
<meta property="og:locale"      content="th_TH">
<meta property="og:site_name"   content="รถติด — rodtiid.com">
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="<?= h($seo_title) ?>">
<meta name="twitter:description" content="<?= h($seo_desc) ?>">
<meta name="twitter:image"       content="https://rodtiid.com/og-image.jpg">

<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "CollectionPage",
  "name": "<?= addslashes($seo_title) ?>",
  "description": "<?= addslashes($seo_desc) ?>",
  "url": "https://rodtiid.com/feed.php<?= $filter_slug ? '?cat='.$filter_slug : '' ?>",
  "inLanguage": "th",
  "dateModified": "<?= date('Y-m-d') ?>",
  "isPartOf": { "@type": "WebSite", "url": "https://rodtiid.com" },
  "breadcrumb": {
    "@type": "BreadcrumbList",
    "itemListElement": [
      { "@type": "ListItem", "position": 1, "name": "หน้าหลัก", "item": "https://rodtiid.com/" },
      { "@type": "ListItem", "position": 2, "name": "ฟีดรายงาน", "item": "https://rodtiid.com/feed.php" }
      <?php if ($filter_slug && $cat_seo_label): ?>
      ,{ "@type": "ListItem", "position": 3, "name": "<?= addslashes($cat_seo_label) ?>", "item": "https://rodtiid.com/feed.php?cat=<?= $filter_slug ?>" }
      <?php endif; ?>
    ]
  }
}
</script>

<?php if (!empty($feed)): ?>
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "ItemList",
  "name": "<?= addslashes($seo_title) ?>",
  "numberOfItems": <?= count($feed) ?>,
  "itemListElement": [
    <?php
    $ld_items = array_slice($feed, 0, 10);
    $ld_out   = [];
    foreach ($ld_items as $i => $f) {
        $ld_out[] = json_encode([
            '@type'    => 'ListItem',
            'position' => $i + 1,
            'name'     => $f['cat_icon'] . ' ' . $f['title'],
            'url'      => 'https://rodtiid.com/post_view.php?id=' . $f['id'],
        ], JSON_UNESCAPED_UNICODE);
    }
    echo implode(",\n    ", $ld_out);
    ?>
  ]
}
</script>
<?php endif; ?>

<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
<meta name="theme-color" content="#0a0a0f">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
:root {
  --brand:      #ff2d55;
  --brand-glow: rgba(255,45,85,.45);
  --neon-blue:  #00d4ff;
  --neon-green: #00ff88;
  --neon-amber: #ffaa00;
  --neon-red:   #ff2d55;
  --bg:         #0a0a0f;
  --bg2:        #111118;
  --bg3:        #16161f;
  --card-bg:    #13131c;
  --border:     rgba(255,255,255,.08);
  --border-glow:rgba(255,45,85,.3);
  --text:       #f0f0f0;
  --muted:      #666;
  --radius:     14px;
}
* { font-family:'Sarabun',sans-serif; box-sizing:border-box; }
html,body { margin:0; padding:0; background:var(--bg); color:var(--text); }

/* ===== Top bar ===== */
#top-bar {
  position:sticky; top:0; z-index:500;
  background:rgba(10,10,15,.92);
  backdrop-filter:blur(12px);
  border-bottom:1px solid var(--border);
  padding:0 14px;
  display:flex; align-items:center; gap:10px;
  height:54px;
}
.top-logo {
  display:inline-flex; align-items:center; gap:7px;
  text-decoration:none; flex-shrink:0;
}
.top-logo .logo-icon {
  width:30px; height:30px;
  background:var(--brand);
  border-radius:8px;
  display:flex; align-items:center; justify-content:center;
  color:#fff; font-size:.85rem;
  box-shadow:0 0 12px var(--brand-glow);
}
.top-logo .logo-text {
  font-size:.95rem; font-weight:700; color:#fff; letter-spacing:.3px;
}
.top-title {
  font-size:.95rem; font-weight:700; color:#fff;
  flex:1; text-align:center;
}

/* live badge */
.live-badge {
  display:flex; align-items:center; gap:5px;
  background:rgba(0,255,136,.1);
  border:1px solid rgba(0,255,136,.3);
  border-radius:20px; padding:3px 10px;
  font-size:.72rem; font-weight:700; color:var(--neon-green);
  flex-shrink:0;
}
.live-dot {
  width:6px; height:6px; border-radius:50%;
  background:var(--neon-green);
  box-shadow:0 0 6px var(--neon-green);
  animation:pulse-dot 1.4s infinite;
}
@keyframes pulse-dot {
  0%,100%{opacity:1; transform:scale(1);}
  50%{opacity:.4; transform:scale(.7);}
}

/* ===== Stats bar ===== */
#stats-bar {
  background:var(--bg2);
  border-bottom:1px solid var(--border);
  padding:8px 14px;
  display:flex; gap:0;
  overflow-x:auto; scrollbar-width:none;
}
#stats-bar::-webkit-scrollbar{display:none;}
.stat-item {
  flex:1; min-width:70px;
  text-align:center; padding:4px 10px;
}
.stat-item+.stat-item { border-left:1px solid var(--border); }
.stat-num {
  font-size:1.1rem; font-weight:700;
  line-height:1.2;
}
.stat-lbl { font-size:.65rem; color:var(--muted); margin-top:1px; }
.s-red   { color:var(--neon-red);   text-shadow:0 0 8px var(--brand-glow); }
.s-amber { color:var(--neon-amber); text-shadow:0 0 8px rgba(255,170,0,.4); }
.s-green { color:var(--neon-green); text-shadow:0 0 8px rgba(0,255,136,.4); }
.s-blue  { color:var(--neon-blue);  text-shadow:0 0 8px rgba(0,212,255,.4); }

/* ===== Refresh bar ===== */
#refresh-bar {
  background:var(--bg3);
  border-bottom:1px solid var(--border);
  padding:6px 14px;
  display:flex; align-items:center; justify-content:space-between;
  font-size:.72rem; color:var(--muted);
}
#refresh-bar .rb-left { display:flex; align-items:center; gap:6px; }
#countdown-ring {
  width:16px; height:16px; flex-shrink:0;
}
#countdown-text { color:var(--neon-blue); font-weight:700; }
.btn-refresh-now {
  background:rgba(0,212,255,.1);
  border:1px solid rgba(0,212,255,.3);
  color:var(--neon-blue);
  border-radius:6px; padding:2px 10px;
  font-size:.7rem; font-weight:700;
  cursor:pointer; font-family:'Sarabun',sans-serif;
  transition:.15s;
}
.btn-refresh-now:hover { background:rgba(0,212,255,.2); }

/* ===== Ticker ===== */
#ticker-wrap {
  background:#0d0d14;
  border-bottom:1px solid var(--border);
  padding:7px 14px;
  display:flex; align-items:center; gap:8px;
  overflow:hidden;
}
.ticker-label {
  background:var(--brand);
  color:#fff; font-size:.68rem; font-weight:700;
  padding:2px 8px; border-radius:4px;
  flex-shrink:0;
  box-shadow:0 0 8px var(--brand-glow);
}
.ticker-text {
  font-size:.75rem; color:#ccc;
  white-space:nowrap;
  animation:ticker-scroll 20s linear infinite;
}
@keyframes ticker-scroll {
  0%   { transform:translateX(100vw); }
  100% { transform:translateX(-100%); }
}

/* ===== Filter bar ===== */
#filter-bar {
  background:var(--bg2);
  border-bottom:1px solid var(--border);
  padding:8px 12px;
  display:flex; gap:6px;
  overflow-x:auto; scrollbar-width:none;
  position:sticky; top:54px; z-index:490;
}
#filter-bar::-webkit-scrollbar{display:none;}
.filter-chip {
  flex-shrink:0;
  border:1.5px solid var(--border);
  border-radius:999px; padding:5px 13px;
  font-size:.75rem; font-weight:700;
  color:#999; background:transparent;
  cursor:pointer; text-decoration:none;
  white-space:nowrap; transition:all .15s;
  display:inline-block; font-family:'Sarabun',sans-serif;
}
.filter-chip:hover { border-color:var(--brand); color:var(--brand); }
.filter-chip.active {
  background:var(--brand); border-color:var(--brand);
  color:#fff; box-shadow:0 0 12px var(--brand-glow);
}

/* ===== Feed wrap ===== */
#feed-wrap {
  max-width:640px; margin:0 auto;
  padding:12px 10px 90px;
}

/* ===== H1 SEO ===== */
.feed-h1 {
  font-size:.8rem; font-weight:700;
  color:var(--brand);
  text-shadow:0 0 8px var(--brand-glow);
  margin:0 0 6px; padding:0;
}

/* ===== Summary bar ===== */
.summary-bar {
  display:flex; align-items:center; justify-content:space-between;
  padding:4px 2px 10px;
  font-size:.75rem; color:var(--muted);
}
.summary-bar strong { color:var(--brand); }

/* ===== Feed Card ===== */
.feed-card {
  background:var(--card-bg);
  border-radius:var(--radius);
  overflow:hidden;
  margin-bottom:10px;
  border:1px solid var(--border);
  text-decoration:none; color:inherit;
  display:block;
  transition:transform .15s, border-color .15s, box-shadow .15s;
}
.feed-card:hover {
  transform:translateY(-2px);
  border-color:var(--border-glow);
  box-shadow:0 0 20px rgba(255,45,85,.12);
  color:inherit;
}
.feed-card.new-flash {
  animation:card-flash .6s ease;
}
@keyframes card-flash {
  0%  { border-color:var(--neon-green); box-shadow:0 0 16px rgba(0,255,136,.4); }
  100%{ border-color:var(--border); box-shadow:none; }
}

.card-inner { display:flex; align-items:stretch; }

.card-thumb {
  width:92px; min-height:88px; flex-shrink:0;
  overflow:hidden; position:relative;
  background:var(--bg3);
}
.card-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
.card-thumb-placeholder {
  width:100%; height:100%; min-height:88px;
  display:flex; align-items:center; justify-content:center;
  font-size:2rem;
  background:linear-gradient(135deg,var(--bg3) 0%,var(--bg2) 100%);
}
.card-img-count {
  position:absolute; bottom:4px; right:4px;
  background:rgba(0,0,0,.7); color:#fff;
  font-size:.62rem; font-weight:700;
  padding:2px 5px; border-radius:999px;
}

.card-body {
  flex:1; padding:10px 12px;
  display:flex; flex-direction:column; justify-content:space-between;
  min-width:0;
}

/* Category badge */
.cat-badge {
  display:inline-flex; align-items:center; gap:4px;
  font-size:.68rem; font-weight:700;
  padding:2px 8px; border-radius:999px;
  margin-bottom:5px; width:fit-content;
}
.cat-traffic  { background:rgba(255,45,85,.15);  color:#ff6b8a;  border:1px solid rgba(255,45,85,.3); }
.cat-accident { background:rgba(255,100,0,.15);  color:#ff8c42;  border:1px solid rgba(255,100,0,.3); }
.cat-roadwork { background:rgba(255,170,0,.12);  color:#ffcc44;  border:1px solid rgba(255,170,0,.3); }
.cat-flood    { background:rgba(0,212,255,.12);  color:#00d4ff;  border:1px solid rgba(0,212,255,.3); }
.cat-default  { background:rgba(255,255,255,.06);color:#999;     border:1px solid rgba(255,255,255,.1); }

/* Place name */
.card-place {
  font-size:.7rem; color:rgba(255,45,85,.8);
  margin:-2px 0 4px;
  display:flex; align-items:center; gap:3px;
  white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
}
.card-place i { font-size:.68rem; flex-shrink:0; }

/* Title */
.card-title {
  font-size:.9rem; font-weight:700; line-height:1.4;
  margin:0 0 5px; color:var(--text);
  display:-webkit-box; -webkit-line-clamp:2;
  -webkit-box-orient:vertical; overflow:hidden;
}

/* Meta row */
.card-meta {
  display:flex; align-items:center; gap:8px;
  font-size:.7rem; color:var(--muted); flex-wrap:wrap;
}
.card-meta i { font-size:.72rem; }
.meta-user {
  display:flex; align-items:center; gap:3px;
  font-weight:600; color:#888;
}

/* ===== Empty state ===== */
.empty-state {
  text-align:center; padding:60px 20px; color:var(--muted);
}
.empty-state .empty-icon { font-size:3rem; margin-bottom:12px; }
.empty-state p { font-size:.9rem; }

/* ===== Pagination ===== */
.pagination-wrap {
  display:flex; justify-content:center; gap:6px;
  padding:16px 0 8px; flex-wrap:wrap;
}
.page-btn {
  min-width:36px; height:36px;
  display:inline-flex; align-items:center; justify-content:center;
  border-radius:8px; font-size:.82rem; font-weight:700;
  text-decoration:none;
  border:1.5px solid var(--border);
  color:#666; background:var(--card-bg);
  transition:all .15s; padding:0 10px;
}
.page-btn:hover { border-color:var(--brand); color:var(--brand); }
.page-btn.active {
  background:var(--brand); border-color:var(--brand);
  color:#fff; box-shadow:0 0 12px var(--brand-glow);
}
.page-btn.disabled { opacity:.3; pointer-events:none; }
</style>
</head>
<body>

<!-- ===== Top Bar ===== -->
<div id="top-bar">
  <a class="top-logo" href="/">
    <span class="logo-icon"><i class="bi bi-car-front-fill"></i></span>
    <span class="logo-text">rodtiid</span>
  </a>
  <span class="top-title">ฟีดรายงาน</span>
  <div class="live-badge">
    <div class="live-dot"></div>
    <span id="online-count"><?= $online_count ?></span>
  </div>
</div>

<!-- ===== Stats Bar ===== -->
<div id="stats-bar">
  <div class="stat-item">
    <div class="stat-num s-red"><?= number_format($total) ?></div>
    <div class="stat-lbl">รายงานทั้งหมด</div>
  </div>
  <?php
  try {
    $today_total = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='active' AND DATE(created_at)=CURDATE()")->fetchColumn();
    $acc_today   = (int)$pdo->query("SELECT COUNT(*) FROM posts p JOIN categories c ON p.category_id=c.id WHERE p.status='active' AND c.slug='accident' AND DATE(p.created_at)=CURDATE()")->fetchColumn();
    $road_today  = (int)$pdo->query("SELECT COUNT(*) FROM posts p JOIN categories c ON p.category_id=c.id WHERE p.status='active' AND c.slug='roadwork' AND DATE(p.created_at)=CURDATE()")->fetchColumn();
  } catch(PDOException $e){ $today_total=$acc_today=$road_today=0; }
  ?>
  <div class="stat-item">
    <div class="stat-num s-amber"><?= $today_total ?></div>
    <div class="stat-lbl">วันนี้</div>
  </div>
  <div class="stat-item">
    <div class="stat-num s-amber"><?= $acc_today ?></div>
    <div class="stat-lbl">อุบัติเหตุ</div>
  </div>
  <div class="stat-item">
    <div class="stat-num s-blue"><?= $road_today ?></div>
    <div class="stat-lbl">ซ่อมถนน</div>
  </div>
  <div class="stat-item">
    <div class="stat-num s-green"><?= $online_count ?></div>
    <div class="stat-lbl">ออนไลน์</div>
  </div>
</div>

<!-- ===== Auto-refresh bar ===== -->
<div id="refresh-bar">
  <div class="rb-left">
    <svg id="countdown-ring" viewBox="0 0 16 16" fill="none">
      <circle cx="8" cy="8" r="6" stroke="#333" stroke-width="2"/>
      <circle id="ring-progress" cx="8" cy="8" r="6"
        stroke="#00d4ff" stroke-width="2"
        stroke-dasharray="37.7" stroke-dashoffset="0"
        stroke-linecap="round"
        transform="rotate(-90 8 8)"
        style="transition:stroke-dashoffset .5s linear;"/>
    </svg>
    <span>รีเฟรชใน <span id="countdown-text">60</span> วิ</span>
    <span style="color:#444;">|</span>
    <span>อัปเดตล่าสุด <span id="last-update"><?= date('H:i:s') ?></span> น.</span>
  </div>
  <button class="btn-refresh-now" onclick="refreshNow()">รีเฟรชเดี๋ยวนี้</button>
</div>

<!-- ===== Ticker ===== -->
<?php if (!empty($feed)): ?>
<div id="ticker-wrap">
  <span class="ticker-label">ล่าสุด</span>
  <span class="ticker-text">
    <?php
    $ticker_items = array_slice($feed, 0, 5);
    $ticker_parts = [];
    foreach($ticker_items as $t) {
        $ticker_parts[] = $t['cat_icon'] . ' ' . h($t['title']) . ($t['place_name'] ? ' · '.h($t['place_name']) : '');
    }
    echo implode('　　⚡　　', $ticker_parts);
    ?>
  </span>
</div>
<?php endif; ?>

<!-- ===== Filter chips ===== -->
<div id="filter-bar">
  <a href="<?= filterUrl('') ?>" class="filter-chip <?= $filter_slug === '' ? 'active' : '' ?>">
    🗺 ทั้งหมด
  </a>
  <?php foreach ($categories as $cat): ?>
    <a href="<?= filterUrl($cat['slug']) ?>" class="filter-chip <?= $filter_slug === $cat['slug'] ? 'active' : '' ?>">
      <?= $cat['icon'] ?> <?= h($cat['name']) ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- ===== Feed ===== -->
<div id="feed-wrap">

  <h1 class="feed-h1">
    <?php if ($cat_seo_label): ?>
      รายงาน<?= h($cat_seo_label) ?>วันนี้ <?= $today_str ?>
    <?php else: ?>
      ฟีดรายงานรถติด — อุบัติเหตุ น้ำท่วม ซ่อมถนน วันนี้ <?= $today_str ?>
    <?php endif; ?>
  </h1>

  <div class="summary-bar">
    <span>
      <?php if ($filter_slug && $cat_label): ?>
        <?= h($cat_label) ?> &nbsp;·&nbsp;
      <?php endif; ?>
      พบ <strong><?= number_format($total) ?></strong> รายการ
    </span>
    <span>หน้า <?= $page ?> / <?= $total_pages ?></span>
  </div>

  <div id="cards-container">
  <?php if (empty($feed)): ?>
    <div class="empty-state">
      <div class="empty-icon">🚗</div>
      <p>ยังไม่มีรายงานในขณะนี้<br>เป็นคนแรกที่รายงาน!</p>
      <a href="/member/post_create.php" style="
        display:inline-block; margin-top:14px;
        background:var(--brand); color:#fff;
        border-radius:999px; padding:9px 22px;
        font-weight:700; text-decoration:none; font-size:.9rem;
        box-shadow:0 0 14px var(--brand-glow);
      ">+ รายงานเลย</a>
    </div>
  <?php else: ?>
    <?php foreach ($feed as $f):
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
    <?php endforeach; ?>
  <?php endif; ?>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination-wrap">
    <a href="<?= filterUrl($filter_slug, $page - 1) ?>" class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>">
      <i class="bi bi-chevron-left"></i>
    </a>
    <?php
    $start = max(1, $page - 2);
    $end   = min($total_pages, $page + 2);
    if ($start > 1): ?>
      <a href="<?= filterUrl($filter_slug, 1) ?>" class="page-btn">1</a>
      <?php if ($start > 2): ?><span class="page-btn disabled">…</span><?php endif; ?>
    <?php endif; ?>
    <?php for ($i = $start; $i <= $end; $i++): ?>
      <a href="<?= filterUrl($filter_slug, $i) ?>" class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($end < $total_pages): ?>
      <?php if ($end < $total_pages - 1): ?><span class="page-btn disabled">…</span><?php endif; ?>
      <a href="<?= filterUrl($filter_slug, $total_pages) ?>" class="page-btn"><?= $total_pages ?></a>
    <?php endif; ?>
    <a href="<?= filterUrl($filter_slug, $page + 1) ?>" class="page-btn <?= $page >= $total_pages ? 'disabled' : '' ?>">
      <i class="bi bi-chevron-right"></i>
    </a>
  </div>
  <?php endif; ?>

</div>

<?php require_once 'includes/bottom_nav.php'; ?>

<!-- Histats.com START (async) -->
<script type="text/javascript">var _Hasync= _Hasync|| [];
_Hasync.push(['Histats.start', '1,5017020,4,0,0,0,00010000']);
_Hasync.push(['Histats.fasi', '1']);
_Hasync.push(['Histats.track_hits', '']);
(function() {
var hs = document.createElement('script'); hs.type = 'text/javascript'; hs.async = true;
hs.src = ('//s10.histats.com/js15_as.js');
(document.getElementsByTagName('head')[0] || document.getElementsByTagName('body')[0]).appendChild(hs);
})();</script>
<noscript><a href="/" target="_blank"><img src="//sstatic1.histats.com/0.gif?5017020&101" alt="" border="0"></a></noscript>
<!-- Histats.com END -->

<script>
// ===== Auto-refresh 60 วินาที =====
var REFRESH_SEC = 60;
var countdown   = REFRESH_SEC;
var firstIds    = <?= json_encode(array_column(array_slice($feed,0,5),'id')) ?>;
var ring        = document.getElementById('ring-progress');
var ringTotal   = 37.7;

function updateRing() {
  var offset = ringTotal - (ringTotal * (countdown / REFRESH_SEC));
  ring.setAttribute('stroke-dashoffset', offset.toFixed(1));
}

var timer = setInterval(function() {
  countdown--;
  document.getElementById('countdown-text').textContent = countdown;
  updateRing();
  if (countdown <= 0) {
    clearInterval(timer);
    refreshNow();
  }
}, 1000);

function refreshNow() {
  clearInterval(timer);
  // ดึง feed ใหม่แบบ AJAX เฉพาะหน้า 1
  var cat = '<?= h($filter_slug) ?>';
  var url = '/feed_ajax.php?cat=' + cat + '&t=' + Date.now();
  fetch(url)
    .then(function(r){ return r.json(); })
    .then(function(data) {
      if (data.html) {
        var container = document.getElementById('cards-container');
        // เช็คว่ามีโพสใหม่ไหม
        var newFirstId = data.first_id || 0;
        if (newFirstId && firstIds.indexOf(newFirstId) === -1) {
          container.innerHTML = data.html;
          // flash การ์ดแรก
          var first = container.querySelector('.feed-card');
          if (first) first.classList.add('new-flash');
          firstIds = data.ids || firstIds;
        }
        // อัปเดต online count
        if (data.online) {
          document.getElementById('online-count').textContent = data.online;
        }
      }
      // reset countdown
      document.getElementById('last-update').textContent = new Date().toLocaleTimeString('th-TH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
      countdown = REFRESH_SEC;
      updateRing();
      timer = setInterval(function() {
        countdown--;
        document.getElementById('countdown-text').textContent = countdown;
        updateRing();
        if (countdown <= 0) { clearInterval(timer); refreshNow(); }
      }, 1000);
    })
    .catch(function() {
      // ถ้า AJAX ไม่มี ให้ reload หน้า
      location.reload();
    });
}
</script>
</body>
</html>
