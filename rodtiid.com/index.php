<?php
/**
 * index.php — rodtiid.com
 * รถติด วันนี้ — แผนที่เรียลไทม์ รายงานโดยผู้ใช้ถนนทั่วไทย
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
    } catch (PDOException $e) { /* ไม่ต้อง crash */ }
}

// --- Feed โพสล่าสุด (20 รายการ) ---
try {
    $feed = $pdo->query("
        SELECT p.id, p.title, p.views, p.created_at,
               c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon,
               u.username,
               (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id = p.id) AS img_count
        FROM posts p
        JOIN categories c ON p.category_id = c.id
        JOIN users u      ON p.user_id = u.id
        WHERE p.status = 'active'
          AND (p.expires_at IS NULL OR p.expires_at > NOW())
        ORDER BY p.created_at DESC
        LIMIT 20
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $feed = [];
}

// --- จำนวน online (5 นาทีล่าสุด) ---
try {
    $online_count = $pdo->query("
        SELECT COUNT(*) FROM online_log WHERE last_seen > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ")->fetchColumn();
} catch (PDOException $e) {
    $online_count = 0;
}

// --- ประเภทโพส ---
try {
    $categories = $pdo->query("SELECT id, name, slug, icon FROM categories ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $categories = [];
}

// --- total posts วันนี้ ---
try {
    $today_posts = (int)$pdo->query("
        SELECT COUNT(*) FROM posts
        WHERE status='active' AND DATE(created_at)=CURDATE()
    ")->fetchColumn();
} catch (PDOException $e) { $today_posts = 0; }

// --- SEO dynamic date ---
$month_th  = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
$today_str = date('j') . ' ' . $month_th[(int)date('n')];
$seo_title = "รถติด วันนี้ {$today_str} — แผนที่รถติดเรียลไทม์ รายงานสดทั่วไทย | rodtiid.com";
$seo_desc  = "ดูรถติดสด วันนี้ {$today_str} อัปเดตเรียลไทม์โดยผู้ใช้ถนนทั่วไทย"
           . ($today_posts > 0 ? " มีรายงานใหม่ {$today_posts} จุดวันนี้" : "")
           . " รายงานรถติดกรุงเทพ รถติดทางด่วน อุบัติเหตุ น้ำท่วม ซ่อมถนน ปิดถนน ดูแผนที่ได้เลย";

// --- สีหมุดตาม slug ---
$pin_colors = [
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

<!-- ===== SEO Core ===== -->
<title><?= $seo_title ?></title>
<meta name="description" content="<?= htmlspecialchars($seo_desc) ?>">
<meta name="keywords"    content="รถติด,รถติดวันนี้,รถติดกรุงเทพ,แผนที่รถติด,รายงานรถติด,รถติดทางด่วน,รถติดสุขุมวิท,รถติดลาดพร้าว,รถติดพระราม9,รถติดรัชดา,อุบัติเหตุวันนี้,น้ำท่วมวันนี้,ซ่อมถนน,ปิดถนน,รถติดเรียลไทม์,traffic thailand,rodtiid">
<meta name="robots"      content="index, follow">
<meta name="author"      content="rodtiid.com">
<link rel="canonical"    href="https://rodtiid.com/">

<!-- ===== Open Graph (Line / Facebook) ===== -->
<meta property="og:type"        content="website">
<meta property="og:url"         content="https://rodtiid.com/">
<meta property="og:title"       content="<?= htmlspecialchars($seo_title) ?>">
<meta property="og:description" content="<?= htmlspecialchars($seo_desc) ?>">
<meta property="og:image"       content="https://rodtiid.com/og-image.jpg">
<meta property="og:locale"      content="th_TH">
<meta property="og:site_name"   content="รถติด — rodtiid.com">

<!-- ===== Twitter Card ===== -->
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="<?= htmlspecialchars($seo_title) ?>">
<meta name="twitter:description" content="<?= htmlspecialchars($seo_desc) ?>">
<meta name="twitter:image"       content="https://rodtiid.com/og-image.jpg">

<!-- ===== Structured Data — WebSite ===== -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "WebSite",
  "name": "รถติด — rodtiid.com",
  "alternateName": ["รถติด","rodtiid","รถติดดอทคอม","แผนที่รถติด"],
  "url": "https://rodtiid.com",
  "description": "รายงานรถติดแบบเรียลไทม์ อัปเดตโดยผู้ใช้ถนนทั่วไทย รถติดกรุงเทพ ทางด่วน อุบัติเหตุ น้ำท่วม ซ่อมถนน",
  "inLanguage": "th",
  "potentialAction": {
    "@type": "SearchAction",
    "target": {
      "@type": "EntryPoint",
      "urlTemplate": "https://rodtiid.com/?q={search_term_string}"
    },
    "query-input": "required name=search_term_string"
  }
}
</script>

<!-- ===== Structured Data — WebPage ===== -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "WebPage",
  "name": "<?= addslashes($seo_title) ?>",
  "description": "<?= addslashes($seo_desc) ?>",
  "url": "https://rodtiid.com/",
  "inLanguage": "th",
  "dateModified": "<?= date('Y-m-d') ?>",
  "isPartOf": { "@type": "WebSite", "url": "https://rodtiid.com" },
  "about": {
    "@type": "Thing",
    "name": "รถติดกรุงเทพและทั่วไทย",
    "description": "รายงานสภาพการจราจร รถติด อุบัติเหตุ น้ำท่วม ซ่อมถนน แบบเรียลไทม์"
  },
  "breadcrumb": {
    "@type": "BreadcrumbList",
    "itemListElement": [
      { "@type": "ListItem", "position": 1, "name": "หน้าหลัก", "item": "https://rodtiid.com/" }
    ]
  }
}
</script>

<!-- ===== Structured Data — ItemList โพสล่าสุด ===== -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "ItemList",
  "name": "รายงานรถติดล่าสุด",
  "itemListElement": [
    <?php
    $ld_items = array_slice($feed, 0, 5);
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

<!-- ===== Favicon ===== -->
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16.png">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<meta name="theme-color" content="#0a0a0f">

<!-- ===== Fonts & CSS ===== -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root {
    --brand:      #ff2d55;
    --brand-glow: rgba(255,45,85,.5);
    --neon-blue:  #00d4ff;
    --neon-green: #00ff88;
  }
  * { font-family: 'Sarabun', sans-serif; }

  /* ===== Layout ===== */
  html, body { margin:0; padding:0; height:100%; overflow:hidden; background:#0a0a0f; }
  #map {
    position: fixed;
    top: 0; left: 0; right: 0;
    bottom: 58px;
    z-index: 0;
    filter: brightness(.92) saturate(.85);
  }

  /* ===== Top bar ===== */
  #top-bar {
    position: fixed;
    top: 10px; left: 10px; right: 10px;
    z-index: 900;
    display: flex;
    align-items: center;
    gap: 8px;
    pointer-events: none;
  }
  #top-bar > * { pointer-events: auto; }

  /* โลโก้ */
  .top-logo {
    display: inline-flex; align-items: center; gap: 6px;
    color: #fff;
    font-weight: 800;
    font-size: 1rem;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    letter-spacing: -.01em;
  }
  .top-logo .logo-icon {
    width: 30px; height: 30px;
    background: var(--brand);
    border-radius: 8px;
    display: flex; align-items: center; justify-content: center;
    font-size: .9rem;
    box-shadow: 0 0 14px var(--brand-glow);
    flex-shrink: 0;
  }
  .top-logo .logo-txt {
    text-shadow: 0 0 10px var(--brand-glow);
    color: #fff;
  }
  .top-logo:hover { opacity: .88; }

  /* live badge */
  .live-badge {
    display: flex; align-items: center; gap: 5px;
    background: rgba(0,255,136,.12);
    border: 1px solid rgba(0,255,136,.35);
    border-radius: 20px; padding: 3px 10px;
    font-size: .7rem; font-weight: 700; color: var(--neon-green);
    flex-shrink: 0; backdrop-filter: blur(8px);
  }
  .live-dot {
    width: 6px; height: 6px; border-radius: 50%;
    background: var(--neon-green);
    box-shadow: 0 0 6px var(--neon-green);
    animation: pulse-dot 1.4s infinite;
  }
  @keyframes pulse-dot {
    0%,100%{opacity:1;transform:scale(1);}
    50%{opacity:.4;transform:scale(.7);}
  }

  /* Divider */
  .top-divider {
    width: 1px; height: 20px;
    background: rgba(255,255,255,.2);
    flex-shrink: 0;
  }

  /* ===== Filter buttons ===== */
  #filter-bar {
    display: flex;
    align-items: center;
    gap: 5px;
    flex: 1;
    flex-wrap: wrap;
    pointer-events: auto;
  }

  .filter-btn {
    flex-shrink: 1;
    background: rgba(10,10,15,.75);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 999px;
    padding: 5px 12px;
    font-size: .76rem;
    font-family: 'Sarabun', sans-serif;
    font-weight: 700;
    color: #ccc;
    cursor: pointer;
    white-space: nowrap;
    transition: all .15s;
  }
  .filter-btn.active {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
    box-shadow: 0 0 14px var(--brand-glow);
  }
  .filter-btn:hover:not(.active) {
    border-color: rgba(255,255,255,.35);
    color: #fff;
  }

  /* ซ่อนปุ่ม +/- zoom ของ Leaflet */
  .leaflet-control-zoom { display: none !important; }

  /* popup นีออน */
  .leaflet-popup-content-wrapper {
    background: rgba(13,13,20,.95) !important;
    border: 1px solid rgba(255,45,85,.3) !important;
    border-radius: 12px !important;
    backdrop-filter: blur(10px);
    box-shadow: 0 0 20px rgba(255,45,85,.2) !important;
  }
  .leaflet-popup-tip { background: rgba(13,13,20,.95) !important; }
  .leaflet-popup-content { color: #eee !important; }

  /* ===== GPS button ===== */
  #btn-locate {
    position: fixed; bottom: 74px; right: 14px; z-index: 900;
    width: 44px; height: 44px; border-radius: 50%;
    background: rgba(10,10,15,.85);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(0,212,255,.3);
    box-shadow: 0 0 12px rgba(0,212,255,.2);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.2rem; cursor: pointer; transition: .15s;
    color: var(--neon-blue);
  }
  #btn-locate:hover {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
    box-shadow: 0 0 16px var(--brand-glow);
  }
  #btn-locate.locating { animation: pulse-btn 1s infinite; }
  @keyframes pulse-btn { 0%,100%{transform:scale(1)} 50%{transform:scale(1.12)} }

  /* ซ่อน element เดิม */
  #online-badge, #sidebar, #app { display: none !important; }

  /* ===== Bottom Nav ===== */
  .bottom-nav{
    position:fixed; bottom:0; left:0; right:0;
    background:rgba(10,10,15,.97);
    border-top: 1px solid rgba(255,255,255,.08);
    height:58px;
    display:flex; align-items:center; justify-content:space-around;
    z-index:1000; backdrop-filter:blur(12px);
  }
  .bn-item{
    display:flex; flex-direction:column; align-items:center; gap:2px;
    text-decoration:none; color:#555; font-size:.66rem;
    flex:1; padding:6px 0; transition:.15s;
  }
  .bn-item .bn-icon{ font-size:1.25rem; line-height:1; }
  .bn-item.active{ color:#fff; }
  .bn-item:hover{ color:#999; }
  .bn-center{
    width:50px; height:50px; border-radius:50%;
    background:var(--brand); display:flex; align-items:center;
    justify-content:center; color:#fff; font-size:1.6rem;
    box-shadow:0 0 18px var(--brand-glow);
    margin-bottom:12px; text-decoration:none; flex:none;
    transition:.15s;
  }
  .bn-center:hover{ transform:scale(1.08); color:#fff; }
</style>
</head>
<body>

<!-- ===== Top Bar: โลโก้ + filter แถวเดียว ===== -->
<div id="top-bar">
  <a class="top-logo" href="/">
    <span class="logo-icon"><i class="bi bi-car-front-fill"></i></span>
    <span class="logo-txt">รถติด.com</span>
  </a>
  <div class="live-badge">
    <div class="live-dot"></div>
    <span id="online-num"><?= (int)$online_count ?></span>
  </div>
  <div class="top-divider"></div>
  <div id="filter-bar">
    <?php foreach ($categories as $cat): ?>
      <button class="filter-btn" data-slug="<?= $cat['slug'] ?>">
        <?= $cat['icon'] ?> <?= htmlspecialchars($cat['name']) ?>
      </button>
    <?php endforeach; ?>
  </div>
</div>

<!-- ===== GPS Button ===== -->
<button id="btn-locate" title="ไปตำแหน่งของฉัน" onclick="locateMe()">
  <i class="bi bi-crosshair2" id="locate-icon"></i>
</button>

<!-- ===== Map (เต็มจอ) ===== -->
<div id="map"></div>

<!-- ซ่อน element เดิม (sidebar / app wrapper) — ยังเก็บ PHP ไว้เพื่อ SEO structured data -->
<div id="app" aria-hidden="true">
  <div id="sidebar">
    <div id="feed-list">
      <?php foreach ($feed as $f): ?>
      <a class="feed-card" href="/post_view.php?id=<?= $f['id'] ?>"
         data-id="<?= $f['id'] ?>"></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Online counter (hidden — JS อัปเดต) -->
<span id="online-num" style="display:none"><?= (int)$online_count ?></span>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// --- ข้อมูล PHP → JS ---
const PIN_COLORS = <?= json_encode($pin_colors) ?>;

// --- สร้างแผนที่ ---
const map = L.map('map', {
  center: [13.75, 100.52],
  zoom: 11,
  zoomControl: true,
});

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
  maxZoom: 19,
}).addTo(map);

// === GPS: จับตำแหน่งผู้ใช้อัตโนมัติตอนโหลด ===
let userMarker = null;

function locateMe() {
  const btn  = document.getElementById('btn-locate');
  const icon = document.getElementById('locate-icon');
  if (!navigator.geolocation) {
    alert('เบราว์เซอร์นี้ไม่รองรับ GPS');
    return;
  }
  btn.classList.add('locating');
  icon.className = 'bi bi-arrow-repeat';

  navigator.geolocation.getCurrentPosition(
    pos => {
      const lat = pos.coords.latitude;
      const lng = pos.coords.longitude;

      // วาง marker ตำแหน่งผู้ใช้
      if (userMarker) userMarker.remove();
      userMarker = L.circleMarker([lat, lng], {
        radius: 10,
        color: '#1976d2',
        fillColor: '#42a5f5',
        fillOpacity: 0.85,
        weight: 3,
      }).addTo(map).bindPopup('📍 ตำแหน่งของคุณ');

      // fly ไปตำแหน่ง
      map.flyTo([lat, lng], 14, { duration: 1.2 });

      btn.classList.remove('locating');
      icon.className = 'bi bi-crosshair2';
      btn.style.color = '#1976d2';
    },
    err => {
      btn.classList.remove('locating');
      icon.className = 'bi bi-crosshair2';
      if (err.code === 1) {
        alert('กรุณาอนุญาตให้เข้าถึงตำแหน่งในเบราว์เซอร์');
      }
    },
    { enableHighAccuracy: true, timeout: 10000 }
  );
}

// จับ GPS อัตโนมัติตอนโหลด (ไม่บังคับ — ถ้าปฏิเสธก็ใช้ default ได้)
if (navigator.geolocation) {
  navigator.geolocation.getCurrentPosition(
    pos => {
      const lat = pos.coords.latitude;
      const lng = pos.coords.longitude;
      map.setView([lat, lng], 13);
      if (userMarker) userMarker.remove();
      userMarker = L.circleMarker([lat, lng], {
        radius: 10,
        color: '#1976d2',
        fillColor: '#42a5f5',
        fillOpacity: 0.85,
        weight: 3,
      }).addTo(map).bindPopup('📍 ตำแหน่งของคุณ');
    },
    () => { /* user ปฏิเสธ หรือไม่มี GPS — ใช้ default กรุงเทพ */ },
    { enableHighAccuracy: true, timeout: 8000 }
  );
}

// --- Layer group สำหรับหมุด ---
const pinsLayer = L.layerGroup().addTo(map);
let allPins = [];       // เก็บข้อมูลทั้งหมดไว้ filter
let currentSlug = '';   // slug ที่เลือก

// --- สร้าง icon หมุด ---
// ถ้ามีรูป → แสดงรูปในกรอบวงกลม + ขอบสีตามประเภท
// ถ้าไม่มีรูป → แสดง emoji ตามประเภท
const CAT_EMOJI = {
  'traffic':  '🚗',
  'accident': '🚨',
  'roadwork': '🚧',
  'flood':    '💧',
};

function makeIcon(slug, imageUrl) {
  const color = PIN_COLORS[slug] || '#999';

  let html;
  if (imageUrl) {
    // หมุดรูปภาพ — วงกลม + ขอบสีประเภท + หางสามเหลี่ยม
    html = `
      <div style="
        position:relative;
        width:48px; height:56px;
        display:flex; flex-direction:column; align-items:center;
        filter: drop-shadow(0 3px 6px rgba(0,0,0,.35));
      ">
        <div style="
          width:48px; height:48px;
          border-radius:50%;
          border:3px solid ${color};
          overflow:hidden;
          background:#fff;
          box-shadow: 0 2px 8px rgba(0,0,0,.25);
        ">
          <img src="${imageUrl}" 
               style="width:100%;height:100%;object-fit:cover;"
               onerror="this.parentElement.innerHTML='<div style=\'width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:1.4rem;background:${color};\'>${CAT_EMOJI[slug]||'📍'}</div>'">
        </div>
        <div style="
          width:0; height:0;
          border-left:6px solid transparent;
          border-right:6px solid transparent;
          border-top:8px solid ${color};
          margin-top:-1px;
        "></div>
      </div>`;
  } else {
    // หมุด emoji — ไม่มีรูป
    html = `
      <div style="
        position:relative;
        width:42px; height:50px;
        display:flex; flex-direction:column; align-items:center;
        filter: drop-shadow(0 3px 5px rgba(0,0,0,.3));
      ">
        <div style="
          width:42px; height:42px;
          border-radius:50%;
          background:${color};
          display:flex; align-items:center; justify-content:center;
          font-size:1.3rem;
          box-shadow: 0 2px 6px rgba(0,0,0,.2);
          border: 2px solid rgba(255,255,255,.7);
        ">${CAT_EMOJI[slug] || '📍'}</div>
        <div style="
          width:0; height:0;
          border-left:5px solid transparent;
          border-right:5px solid transparent;
          border-top:7px solid ${color};
          margin-top:-1px;
        "></div>
      </div>`;
  }

  const size = imageUrl ? [48, 56] : [42, 50];
  return L.divIcon({
    html,
    className: '',
    iconSize: size,
    iconAnchor: [size[0]/2, size[1]],
    popupAnchor: [0, -size[1]+4],
  });
}

// --- วาดหมุด ---
function renderPins(pins) {
  pinsLayer.clearLayers();
  pins.forEach(p => {
    const icon = makeIcon(p.category.slug, p.image_url || null);
    const marker = L.marker([p.lat, p.lng], { icon })
      .bindPopup(`
        <div style="font-family:'Sarabun',sans-serif;min-width:200px;">
          <div style="font-weight:700;font-size:.95rem;margin-bottom:4px;color:#fff;">
            ${p.category.icon} ${p.title}
          </div>
          <div style="font-size:.8rem;color:#888;">
            👤 ${p.user.username} &nbsp;·&nbsp; 👁 ${p.views} &nbsp;·&nbsp; ${p.time_ago}
          </div>
          <a href="${p.url}" style="display:block;margin-top:8px;font-size:.85rem;
             color:#ff2d55;font-weight:600;text-shadow:0 0 8px rgba(255,45,85,.5);">ดูรายละเอียด →</a>
        </div>
      `, { maxWidth: 280 });
    pinsLayer.addLayer(marker);
  });
}

// --- โหลดหมุดจาก API ---
function loadPins(slug = '') {
  const bounds = map.getBounds();
  const params = new URLSearchParams({
    south: bounds.getSouth(),
    west:  bounds.getWest(),
    north: bounds.getNorth(),
    east:  bounds.getEast(),
  });
  if (slug) params.set('category', slug);

  fetch(`/api/get_pins.php?${params}`)
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        allPins = data.pins;
        renderPins(allPins);
        document.getElementById('feed-count').textContent = data.count + ' รายการ';
      }
    })
    .catch(() => {});
}

// โหลดครั้งแรก
loadPins();

// โหลดใหม่เมื่อเลื่อนแผนที่ (debounce 500ms)
let moveTimer;
map.on('moveend', () => {
  clearTimeout(moveTimer);
  moveTimer = setTimeout(() => loadPins(currentSlug), 500);
});

// --- Filter buttons ---
document.querySelectorAll('.filter-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    currentSlug = btn.dataset.slug;
    loadPins(currentSlug);
  });
});

// --- อัปเดต online ทุก 60 วินาที ---
setInterval(() => {
  fetch('/api/get_online.php')
    .then(r => r.json())
    .then(d => {
      if (d.count !== undefined) {
        document.querySelectorAll('#online-num').forEach(el => el.textContent = d.count);
      }
    }).catch(() => {});
}, 60_000);

// --- กด Feed → เลื่อนแผนที่ไปหาหมุด ---
document.querySelectorAll('.feed-card').forEach(card => {
  card.addEventListener('click', e => {
    const postId = parseInt(card.dataset.id);
    const pin = allPins.find(p => p.id === postId);
    if (pin) {
      e.preventDefault();
      map.setView([pin.lat, pin.lng], 15);
      // เปิด popup หมุดนั้น
      pinsLayer.eachLayer(layer => {
        const ll = layer.getLatLng();
        if (ll.lat === pin.lat && ll.lng === pin.lng) layer.openPopup();
      });
    }
  });
});

// --- Auto-refresh หมุดทุก 2 นาที ---
setInterval(() => loadPins(currentSlug), 120_000);
</script>

<!-- SEO H1 Banner — มองเห็นได้จริง (Google ลงโทษ hidden/clipped text) -->
<div id="seo-banner" style="
  position: fixed;
  bottom: 58px;
  left: 0; right: 0;
  z-index: 800;
  pointer-events: none;
">
  <div style="
    background: rgba(10,10,15,.88);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-top: 1px solid rgba(255,45,85,.2);
    color: #fff;
    font-size: .71rem;
    padding: 5px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    overflow: hidden;
    white-space: nowrap;
  ">
    <h1 style="font-size:.71rem;font-weight:700;margin:0;color:#ffcdd2;flex-shrink:0;">
      🗺 รถติด วันนี้ <?= $today_str ?>
    </h1>
    <span style="opacity:.5;">·</span>
    <span style="opacity:.8;">รายงานรถติดสด เรียลไทม์ · รถติดกรุงเทพ ทางด่วน สุขุมวิท ลาดพร้าว อุบัติเหตุ น้ำท่วม ซ่อมถนน ปิดถนน</span>
  </div>
</div>



<?php require_once 'includes/bottom_nav.php'; ?>

<!-- Bottom Navigation -->
<nav class="bottom-nav">
  <a href="/" class="bn-item active">
    <span class="bn-icon">🗺</span>
    <span>แผนที่</span>
  </a>
  <a href="/feed.php" class="bn-item">
    <span class="bn-icon">📰</span>
    <span>ฟีด</span>
  </a>
  <a href="/member/post_create.php" class="bn-center" title="รายงาน">
    <i class="bi bi-plus-lg"></i>
  </a>
  <a href="/gallery.php" class="bn-item">
    <span class="bn-icon">🖼</span>
    <span>คลังภาพ</span>
  </a>
  <a href="/member/dashboard.php" class="bn-item">
    <span class="bn-icon">👤</span>
    <span>โปรไฟล์</span>
  </a>
</nav>




 <!-- Histats.com  START  (aync)-->
<script type="text/javascript">var _Hasync= _Hasync|| [];
_Hasync.push(['Histats.start', '1,5017020,4,0,0,0,00010000']);
_Hasync.push(['Histats.fasi', '1']);
_Hasync.push(['Histats.track_hits', '']);
(function() {
var hs = document.createElement('script'); hs.type = 'text/javascript'; hs.async = true;
hs.src = ('//s10.histats.com/js15_as.js');
(document.getElementsByTagName('head')[0] || document.getElementsByTagName('body')[0]).appendChild(hs);
})();</script>
<noscript><a href="/" target="_blank"><img  src="//sstatic1.histats.com/0.gif?5017020&101" alt="" border="0"></a></noscript>
<!-- Histats.com  END  -->
</body>
</html>