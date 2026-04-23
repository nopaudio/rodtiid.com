 
<?php
ob_start();
/**
 * member/post_create.php
 * ฟอร์มสร้างโพสใหม่ + ปักหมุดบนแผนที่ + อัพโหลดรูป
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();   // ต้อง login

$user_id  = $_SESSION['user_id'];
$errors   = [];
$success  = false;

// --- ตรวจ spam: โพสวันนี้ไปแล้วกี่ครั้ง ---
$stmt_rank = $pdo->prepare("SELECT rank, is_verified FROM users WHERE id = :id");
$stmt_rank->execute([':id' => $user_id]);
$user_row = $stmt_rank->fetch(PDO::FETCH_ASSOC);
$current_rank = $user_row['rank'] ?? 'beginner';
$_SESSION['rank'] = $current_rank;
// ✅ เช็คจาก is_verified field โดยตรง (ไม่ใช่ rank) เพราะ updateRank() ไม่ได้ set rank='verified'
$is_verified = (bool)($user_row['is_verified'] ?? false);

$daily_limit = $is_verified ? 9999 : (int)getSetting($pdo, 'daily_post_limit', 3);

$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE user_id = :uid AND DATE(created_at) = CURDATE()");
$stmt_count->execute([':uid' => $user_id]);
$today_count = (int)$stmt_count->fetchColumn();

$limit_reached = !$is_verified && $today_count >= $daily_limit;

// --- ดึง categories ---
$categories = $pdo->query("SELECT id, name, slug, icon FROM categories ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

// --- ดึง settings ที่ต้องใช้ ---
$points_post  = (int)getSetting($pdo, 'points_post',  10);
$points_image = (int)getSetting($pdo, 'points_image',  3);

// ===== POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$limit_reached) {

    $title       = trim($_POST['title']       ?? '');
    $description = trim($_POST['description'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);
    $lat         = trim($_POST['lat']          ?? '');
    $lng         = trim($_POST['lng']          ?? '');
    $place_name  = trim($_POST['place_name']   ?? ''); // ชื่อสถานที่จาก Nominatim

    // Validate
    if (strlen($title) < 5)                       $errors[] = 'ชื่อเรื่องต้องไม่น้อยกว่า 5 ตัวอักษร';
    if ($category_id < 1)                         $errors[] = 'กรุณาเลือกประเภทโพส';
    if (!is_numeric($lat) || !is_numeric($lng))   $errors[] = 'กรุณาปักหมุดบนแผนที่';

    // IP spam check
    $ip       = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ip_limit = (int)getSetting($pdo, 'ip_post_limit_per_hour', 10);
    $stmt_ip  = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE ip_address = :ip AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmt_ip->execute([':ip' => $ip]);
    $ip_count = (int)$stmt_ip->fetchColumn();
    if ($ip_count >= $ip_limit) $errors[] = 'โพสเกินกำหนด กรุณารอสักครู่';

    if (empty($errors)) {
        // คำนวณ expires_at จาก category
        $cat_row = $pdo->prepare("SELECT expiry_minutes FROM categories WHERE id = :id");
        $cat_row->execute([':id' => $category_id]);
        $expiry_minutes = (int)$cat_row->fetchColumn();
        $expires_at = $expiry_minutes > 0
            ? date('Y-m-d H:i:s', strtotime("+{$expiry_minutes} minutes"))
            : null;

        // Insert post
        $ins = $pdo->prepare("
            INSERT INTO posts (user_id, category_id, title, description, lat, lng, place_name, ip_address, expires_at, status, created_at)
            VALUES (:uid, :cat, :title, :desc, :lat, :lng, :place, :ip, :exp, 'active', NOW())
        ");
        $ins->execute([
            ':uid'   => $user_id,
            ':cat'   => $category_id,
            ':title' => $title,
            ':desc'  => $description,
            ':lat'   => $lat,
            ':lng'   => $lng,
            ':place' => $place_name ?: null,
            ':ip'    => $ip,
            ':exp'   => $expires_at,
        ]);
        $post_id = $pdo->lastInsertId();

        // แต้มโพส
        addPoints($pdo, $user_id, $points_post, 'post_create', 'post_id:' . $post_id);

      // อัพโหลดรูป (สูงสุด 3 รูป)
$has_image = false;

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

        // อัปโหลดเข้า /uploads/posts/
        $path = uploadImage($file, 'posts');

        if ($path) {
            // 🔥 บังคับให้ path ถูกเสมอ (กันพลาด)
            if (strpos($path, 'posts/') !== 0) {
                $path = 'posts/' . basename($path);
            }

            $pdo->prepare("
                INSERT INTO post_images (post_id, image_path)
                VALUES (:pid, :path)
            ")->execute([
                ':pid'  => $post_id,
                ':path' => $path
            ]);

            $has_image = true;
        }
    }
}

        // โบนัสมีรูป
        if ($has_image) addPoints($pdo, $user_id, $points_image, 'image_bonus', 'post_id:' . $post_id);

        updateRank($pdo, $user_id);

        // ✅ ป้องกัน "headers already sent" → 500
       echo "<script>window.location.href='/post_view.php?id={$post_id}&new=1';</script>";
exit;
    }
}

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
<title>รายงานรถติด — rodtiid.com</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root { --brand:#e53935; }
  *{ font-family:'Sarabun',sans-serif; }
  body { background:#f5f5f5; }

  .navbar{ background:var(--brand); }
  .navbar-brand,.nav-link{ color:#fff!important; }

  .create-card{
    background:#fff; border-radius:16px;
    box-shadow:0 2px 16px rgba(0,0,0,.08);
    overflow:hidden;
  }
  .card-header-brand{
    background:var(--brand); color:#fff;
    padding:18px 24px; font-size:1.1rem; font-weight:700;
  }
  .card-body-inner{ padding:24px; }

  #map-picker{
    height:320px; border-radius:12px;
    border:2px solid #e0e0e0;
    overflow:hidden;
  }
  #map-picker.has-pin{ border-color:var(--brand); }

  .cat-btn{
    border:2px solid #e0e0e0; background:#fff;
    border-radius:12px; padding:10px 14px;
    cursor:pointer; transition:.15s; text-align:center;
    font-family:'Sarabun',sans-serif; font-size:.9rem;
    display:flex; flex-direction:column; align-items:center; gap:4px;
  }
  .cat-btn .cat-icon{ font-size:1.5rem; }
  .cat-btn:hover{ border-color:var(--brand); background:#fff5f5; }
  .cat-btn.selected{ border-color:var(--brand); background:#fff5f5; color:var(--brand); font-weight:600; }
  input[name="category_id"]{ display:none; }

  .img-preview-wrap{ display:flex; gap:8px; flex-wrap:wrap; margin-top:8px; }
  .img-preview{
    width:90px; height:90px; border-radius:8px;
    object-fit:cover; border:2px solid #e0e0e0;
  }

  #coords-badge{
    font-size:.82rem; color:#555;
    background:#f5f5f5; border-radius:8px;
    padding:6px 12px; margin-top:8px;
    display:none;
  }

  .btn-submit{
    background:var(--brand); color:#fff; border:none;
    padding:12px 32px; border-radius:12px;
    font-size:1rem; font-weight:600;
    transition:.15s; width:100%;
  }
  .btn-submit:hover{ background:#c62828; color:#fff; }
  .btn-submit:disabled{ opacity:.6; cursor:not-allowed; }

  .points-hint{
    background:#e8f5e9; border-radius:10px;
    padding:10px 16px; font-size:.85rem; color:#2e7d32;
  }

  .limit-warn{
    background:#fff8e1; border-left:4px solid #f9a825;
    border-radius:0 10px 10px 0; padding:14px 18px;
  }

  /* Bottom Nav */
  .bottom-nav{
    position:fixed; bottom:0; left:0; right:0;
    background:#1a1a1a; height:64px;
    display:flex; align-items:center; justify-content:space-around;
    z-index:1000; box-shadow:0 -2px 12px rgba(0,0,0,.3);
  }
  .bn-item{
    display:flex; flex-direction:column; align-items:center; gap:3px;
    text-decoration:none; color:#888; font-size:.68rem;
    flex:1; padding:6px 0; transition:.15s;
  }
  .bn-item .bn-icon{ font-size:1.3rem; line-height:1; }
  .bn-item.active{ color:#fff; }
  .bn-item:hover:not(.bn-center){ color:#ccc; }
  .bn-center{
    width:52px; height:52px; border-radius:50%;
    background:var(--brand); display:flex; align-items:center;
    justify-content:center; color:#fff; font-size:1.7rem;
    box-shadow:0 4px 16px rgba(229,57,53,.5);
    margin-bottom:14px; text-decoration:none; flex:none;
    transition:.15s;
  }
  .bn-center:hover{ transform:scale(1.08); color:#fff; }
  body{ padding-bottom:72px; }
</style>
</head>
<body>

<nav class="navbar px-3 py-2 d-flex align-items-center">
  <a class="navbar-brand fw-bold" href="/">
    <i class="bi bi-car-front-fill me-1"></i>รถติด.com
  </a>
  <div class="ms-auto d-flex gap-3">
    <a href="/member/dashboard.php" class="nav-link"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
    <a href="/logout.php" class="nav-link"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</nav>

<div class="container py-4" style="max-width:680px;">

  <div class="mb-3 d-flex align-items-center gap-2">
    <a href="/" class="text-muted text-decoration-none"><i class="bi bi-arrow-left-circle-fill fs-5"></i></a>
    <h5 class="mb-0 fw-bold">รายงานสภาพถนน</h5>
    <span class="text-muted ms-auto" style="font-size:.83rem;">
      วันนี้โพสแล้ว <?= $today_count ?>/<?= $is_verified ? '∞' : $daily_limit ?> ครั้ง
    </span>
  </div>

  <?php if ($limit_reached): ?>
  <div class="limit-warn mb-3">
    <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
    <strong>โพสครบโควตาวันนี้แล้ว</strong> (<?= $daily_limit ?> ครั้ง/วัน สำหรับบัญชีที่ยังไม่ยืนยันตัวตน)<br>
    <small><a href="/member/verify.php">ยืนยันตัวตน</a> เพื่อปลดล็อกโควตา</small>
  </div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-3">
    <?php foreach ($errors as $e): ?>
      <div><i class="bi bi-x-circle-fill me-1"></i><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" id="post-form">

    <div class="create-card mb-3">
      <div class="card-header-brand">
        <i class="bi bi-geo-alt-fill me-2"></i>ปักหมุดตำแหน่ง
      </div>
      <div class="card-body-inner">
        <p class="text-muted mb-2" style="font-size:.88rem;">
          <i class="bi bi-hand-index-fill me-1"></i>คลิกบนแผนที่เพื่อปักหมุด
          &nbsp;|&nbsp; กดปุ่ม 📍 เพื่อใช้ตำแหน่งปัจจุบันของคุณ
        </p>
        <div id="map-picker"></div>
        <div id="coords-badge">
          <i class="bi bi-pin-map-fill text-danger me-1"></i>
          <span id="coords-text"></span>
        </div>
        <input type="hidden" name="lat" id="lat-input">
        <input type="hidden" name="lng" id="lng-input">
        <input type="hidden" name="place_name" id="place-name-input">
      </div>
    </div>

    <div class="create-card mb-3">
      <div class="card-header-brand">
        <i class="bi bi-tags-fill me-2"></i>ประเภทเหตุการณ์
      </div>
      <div class="card-body-inner">
        <input type="hidden" name="category_id" id="cat-input" value="">
        <div class="row g-2">
          <?php foreach ($categories as $cat): ?>
          <div class="col-6 col-md-3">
            <div class="cat-btn" data-id="<?= $cat['id'] ?>" data-slug="<?= $cat['slug'] ?>">
              <span class="cat-icon"><?= $cat['icon'] ?></span>
              <span><?= htmlspecialchars($cat['name']) ?></span>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="create-card mb-3">
      <div class="card-header-brand">
        <i class="bi bi-pencil-fill me-2"></i>รายละเอียด
      </div>
      <div class="card-body-inner">

        <div class="mb-3">
          <label class="form-label fw-semibold">ชื่อเรื่อง <span class="text-danger">*</span></label>
          <input type="text" name="title" class="form-control"
                 placeholder="เช่น รถติดหนักหน้าเซ็นทรัล ลาดพร้าว"
                 value="<?= htmlspecialchars($_POST['title'] ?? '') ?>"
                 maxlength="120" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">รายละเอียดเพิ่มเติม</label>
          <textarea name="description" class="form-control" rows="3"
                    placeholder="ข้อมูลเพิ่มเติม เช่น สาเหตุ จำนวนรถ เส้นทางเลี่ยง..."
                    maxlength="1000"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">รูปภาพ (สูงสุด 3 รูป)</label>
          <input type="file" name="images[]" id="img-input"
                 class="form-control" accept="image/*" multiple>
          <div class="img-preview-wrap" id="preview-wrap"></div>
        </div>

        <div class="points-hint mb-3">
          <i class="bi bi-star-fill me-1"></i>
          รับ <strong><?= $points_post ?> แต้ม</strong> เมื่อโพส
          <?php if ($points_image > 0): ?>
            + <strong><?= $points_image ?> แต้ม</strong> โบนัสมีรูป
          <?php endif; ?>
        </div>

        <button type="submit" class="btn-submit" id="submit-btn" <?= $limit_reached ? 'disabled' : '' ?>>
          <i class="bi bi-send-fill me-2"></i>ส่งรายงาน
        </button>

      </div>
    </div>

  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<!-- Bottom Navigation -->
<nav class="bottom-nav">
  <a href="/" class="bn-item">
    <span class="bn-icon">🗺</span>
    <span>แผนที่</span>
  </a>
  <a href="/feed.php" class="bn-item">
    <span class="bn-icon">📰</span>
    <span>ฟีด</span>
  </a>
  <a href="/member/post_create.php" class="bn-center active" title="รายงาน">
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

<script>
const PIN_COLORS = <?= json_encode($pin_colors) ?>;
let currentSlug = '';
let pinMarker = null;

const map = L.map('map-picker', { center:[13.75, 100.52], zoom:11 });
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution:'&copy; OpenStreetMap', maxZoom:19
}).addTo(map);

const LocateControl = L.Control.extend({
  onAdd: function() {
    const btn = L.DomUtil.create('button', 'leaflet-bar leaflet-control');
    btn.innerHTML = '📍';
    btn.title = 'ไปตำแหน่งของฉัน';
    btn.style.cssText = 'width:34px;height:34px;font-size:1rem;cursor:pointer;background:#fff;border:none;';
    L.DomEvent.on(btn, 'click', L.DomEvent.stopPropagation);
    L.DomEvent.on(btn, 'click', L.DomEvent.preventDefault);
    L.DomEvent.on(btn, 'click', () => flyToUser(true));
    return btn;
  }
});
new LocateControl({ position: 'topleft' }).addTo(map);

function flyToUser(pinOnArrive) {
  if (!navigator.geolocation) return;
  navigator.geolocation.getCurrentPosition(pos => {
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    map.flyTo([lat, lng], 15, { duration: 1 });
    if (pinOnArrive) {
      setTimeout(() => {
        if (pinMarker) pinMarker.remove();
        pinMarker = L.marker([lat, lng], { icon: makeIcon(currentSlug), draggable: true }).addTo(map);
        pinMarker.on('dragend', ev => setPin(ev.target.getLatLng().lat, ev.target.getLatLng().lng));
        setPin(lat, lng);
        document.getElementById('map-picker').classList.add('has-pin');
      }, 1100);
    }
  }, () => alert('กรุณาอนุญาตให้เข้าถึงตำแหน่ง'), { enableHighAccuracy: true });
}

flyToUser(false);

function makeIcon(slug) {
  const color = PIN_COLORS[slug] || '#e53935';
  return L.divIcon({
    html: `<svg xmlns="http://www.w3.org/2000/svg" width="28" height="36" viewBox="0 0 28 36">
      <path d="M14 0C6.268 0 0 6.268 0 14c0 9.625 14 22 14 22S28 23.625 28 14C28 6.268 21.732 0 14 0z"
            fill="${color}" stroke="rgba(0,0,0,.3)" stroke-width="1.5"/>
      <circle cx="14" cy="14" r="5" fill="#fff" opacity=".85"/>
    </svg>`,
    className:'', iconSize:[28,36], iconAnchor:[14,36],
  });
}

map.on('click', e => {
  const { lat, lng } = e.latlng;
  if (pinMarker) pinMarker.remove();
  pinMarker = L.marker([lat, lng], { icon: makeIcon(currentSlug), draggable: true }).addTo(map);
  pinMarker.on('dragend', ev => setPin(ev.target.getLatLng().lat, ev.target.getLatLng().lng));
  setPin(lat, lng);
  document.getElementById('map-picker').classList.add('has-pin');
});

function setPin(lat, lng) {
  document.getElementById('lat-input').value = lat.toFixed(6);
  document.getElementById('lng-input').value = lng.toFixed(6);
  document.getElementById('coords-badge').style.display = 'block';
  document.getElementById('coords-text').textContent = lat.toFixed(5) + ', ' + lng.toFixed(5) + ' — กำลังค้นหาชื่อสถานที่...';

  fetch('https://nominatim.openstreetmap.org/reverse?lat=' + lat + '&lon=' + lng + '&format=json', {
    headers: { 'Accept-Language': 'th' }
  })
  .then(function(r){ return r.json(); })
  .then(function(data) {
    var addr = data.address || {};
    var placeName = addr.road || addr.suburb || addr.neighbourhood || addr.village || addr.town || addr.city_district || addr.county || '';
    var province  = addr.city || addr.state || '';
    var fullPlace = placeName
      ? (province ? placeName + ' ' + province : placeName)
      : (data.display_name ? data.display_name.split(',').slice(0,2).join(',') : lat.toFixed(4) + ', ' + lng.toFixed(4));

    document.getElementById('coords-text').textContent = '\uD83D\uDCCD ' + fullPlace;
    var placeInput = document.getElementById('place-name-input');
    if (placeInput) placeInput.value = fullPlace;

    var titleInput   = document.querySelector('input[name="title"]');
    var selectedCat  = document.querySelector('.cat-btn.selected');
    if (titleInput && titleInput.value.trim() === '' && selectedCat && placeName) {
      var catName = selectedCat.querySelector('span:last-child') ? selectedCat.querySelector('span:last-child').textContent : '';
      titleInput.value = catName + ' ' + fullPlace;
      titleInput.style.background = '#fff9e6';
      setTimeout(function(){ titleInput.style.background = ''; }, 1500);
    }
  })
  .catch(function() {
    document.getElementById('coords-text').textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);
  });
}

document.querySelectorAll('.cat-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.cat-btn').forEach(b => b.classList.remove('selected'));
    btn.classList.add('selected');
    document.getElementById('cat-input').value = btn.dataset.id;
    currentSlug = btn.dataset.slug;
    if (pinMarker) pinMarker.setIcon(makeIcon(currentSlug));
  });
});

document.getElementById('img-input').addEventListener('change', e => {
  const wrap = document.getElementById('preview-wrap');
  wrap.innerHTML = '';
  const files = Array.from(e.target.files).slice(0, 3);
  files.forEach(f => {
    const img = document.createElement('img');
    img.className = 'img-preview';
    img.src = URL.createObjectURL(f);
    wrap.appendChild(img);
  });
});

document.getElementById('post-form').addEventListener('submit', e => {
  const lat = document.getElementById('lat-input').value;
  const cat = document.getElementById('cat-input').value;
  if (!lat || !cat) {
    e.preventDefault();
    if (!lat) alert('กรุณาปักหมุดบนแผนที่');
    else if (!cat) alert('กรุณาเลือกประเภทเหตุการณ์');
    return;
  }
  document.getElementById('submit-btn').disabled = true;
  document.getElementById('submit-btn').innerHTML =
    '<span class="spinner-border spinner-border-sm me-2"></span>กำลังส่ง...';
});
</script>
</body>
</html>