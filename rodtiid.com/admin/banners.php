<?php
/**
 * admin/banners.php — จัดการโฆษณาบนแผนที่
 * เพิ่ม / แก้ไข / ลบ / toggle active banner
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireAdmin();

$errors  = [];
$success = '';

// ===== AJAX toggle / delete =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action    = $_POST['action']    ?? '';
    $banner_id = (int)($_POST['banner_id'] ?? 0);
    try {
        if ($action === 'toggle') {
            $cur = (int)$pdo->prepare("SELECT is_active FROM banners WHERE id=:id")->execute([':id'=>$banner_id]) ? 0 : 0;
            $cs  = $pdo->prepare("SELECT is_active FROM banners WHERE id=:id");
            $cs->execute([':id'=>$banner_id]); $cur = (int)$cs->fetchColumn();
            $pdo->prepare("UPDATE banners SET is_active=:v WHERE id=:id")->execute([':v'=>$cur?0:1,':id'=>$banner_id]);
            echo json_encode(['success'=>true,'is_active'=>$cur?0:1]);
        } elseif ($action === 'delete') {
            // ลบรูป
            $img = $pdo->prepare("SELECT image_path FROM banners WHERE id=:id");
            $img->execute([':id'=>$banner_id]);
            $imgp = $img->fetchColumn();
            if ($imgp && file_exists('../uploads/banners/'.$imgp)) unlink('../uploads/banners/'.$imgp);
            $pdo->prepare("DELETE FROM banners WHERE id=:id")->execute([':id'=>$banner_id]);
            echo json_encode(['success'=>true]);
        } else {
            echo json_encode(['success'=>false,'message'=>'action ไม่รู้จัก']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาด']);
    }
    exit;
}

// ===== Add / Edit banner =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $banner_id   = (int)($_POST['banner_id'] ?? 0); // 0 = ใหม่
    $title       = trim($_POST['title']       ?? '');
    $url         = trim($_POST['url']         ?? '');
    $lat         = trim($_POST['lat']         ?? '');
    $lng         = trim($_POST['lng']         ?? '');
    $radius      = (int)($_POST['radius']     ?? 500);
    $starts_at   = $_POST['starts_at']        ?? '';
    $ends_at     = $_POST['ends_at']          ?? '';
    $is_active   = isset($_POST['is_active']) ? 1 : 0;

    if (strlen($title) < 2)            $errors[] = 'กรุณากรอกชื่อโฆษณา';
    if (!is_numeric($lat)||!is_numeric($lng)) $errors[] = 'กรุณากรอก lat/lng ให้ถูกต้อง';

    if (empty($errors)) {
        $image_path = null;

        // อัพโหลดรูป (ถ้ามี)
        if (!empty($_FILES['image']['name'])) {
            $dir = '../uploads/banners/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $ext  = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowed_ext = ['jpg','jpeg','png','gif','webp'];
            if (!in_array($ext, $allowed_ext)) {
                $errors[] = 'ไฟล์รูปต้องเป็น jpg/jpeg/png/gif/webp';
            } else {
                $fname = uniqid('banner_').'.'.$ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $dir.$fname)) {
                    $image_path = $fname;
                } else {
                    $errors[] = 'อัพโหลดรูปไม่สำเร็จ';
                }
            }
        }

        if (empty($errors)) {
            if ($banner_id > 0) {
                // Edit
                $sql = "UPDATE banners SET title=:t, url=:u, lat=:lat, lng=:lng,
                        radius=:r, starts_at=:s, ends_at=:e, is_active=:a";
                $params = [':t'=>$title,':u'=>$url,':lat'=>$lat,':lng'=>$lng,
                           ':r'=>$radius,':s'=>$starts_at?:null,':e'=>$ends_at?:null,
                           ':a'=>$is_active,':id'=>$banner_id];
                if ($image_path) { $sql .= ", image_path=:img"; $params[':img']=$image_path; }
                $sql .= " WHERE id=:id";
                $pdo->prepare($sql)->execute($params);
                $success = 'แก้ไขโฆษณาสำเร็จ';
            } else {
                // Insert
                $pdo->prepare("
                    INSERT INTO banners (title,url,image_path,lat,lng,radius,starts_at,ends_at,is_active,created_at)
                    VALUES (:t,:u,:img,:lat,:lng,:r,:s,:e,:a,NOW())
                ")->execute([':t'=>$title,':u'=>$url,':img'=>$image_path,
                             ':lat'=>$lat,':lng'=>$lng,':r'=>$radius,
                             ':s'=>$starts_at?:null,':e'=>$ends_at?:null,':a'=>$is_active]);
                $success = 'เพิ่มโฆษณาสำเร็จ';
            }
        }
    }
}

// ===== Fetch for edit =====
$edit_banner = null;
if (isset($_GET['edit'])) {
    $eb = $pdo->prepare("SELECT * FROM banners WHERE id=:id");
    $eb->execute([':id'=>(int)$_GET['edit']]);
    $edit_banner = $eb->fetch(PDO::FETCH_ASSOC);
}

// ===== List =====
$banners = $pdo->query("SELECT * FROM banners ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>จัดการโฆษณา — Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; --sidebar:220px; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f0f2f5; margin:0; }
  #sidebar{ width:var(--sidebar); min-height:100vh; background:#1a1a2e; position:fixed; left:0; top:0; z-index:100; display:flex; flex-direction:column; }
  .sidebar-brand{ padding:20px 18px; background:#e53935; color:#fff; font-weight:700; font-size:1rem; }
  .sidebar-brand small{ display:block; font-size:.72rem; opacity:.8; font-weight:400; }
  .nav-item-s{ display:flex; align-items:center; gap:10px; padding:11px 18px; color:rgba(255,255,255,.7); text-decoration:none; font-size:.9rem; border-left:3px solid transparent; transition:.12s; }
  .nav-item-s:hover,.nav-item-s.active{ background:rgba(255,255,255,.07); color:#fff; border-left-color:#e53935; }
  .nav-item-s i{ font-size:1rem; width:20px; text-align:center; }
  .sidebar-section{ padding:10px 18px 4px; font-size:.72rem; color:rgba(255,255,255,.35); text-transform:uppercase; letter-spacing:1px; margin-top:8px; }
  #main{ margin-left:var(--sidebar); padding:24px; }
  .topbar{ background:#fff; border-radius:12px; padding:12px 20px; display:flex; align-items:center; gap:12px; margin-bottom:20px; box-shadow:0 1px 6px rgba(0,0,0,.06); }

  .s-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); overflow:hidden; margin-bottom:20px; }
  .s-header{ padding:13px 20px; font-weight:600; border-bottom:1px solid #f0f0f0; }

  #banner-map{ height:220px; border-radius:10px; border:2px solid #e0e0e0; margin-bottom:8px; }
  #banner-map.has-pin{ border-color:var(--brand); }

  .banner-row{ display:flex; align-items:center; gap:12px; padding:12px 18px; border-bottom:1px solid #f5f5f5; }
  .banner-row:last-child{ border-bottom:none; }
  .banner-thumb{ width:70px; height:48px; object-fit:cover; border-radius:8px; flex-shrink:0; background:#f0f0f0; }
  .banner-no-img{ width:70px; height:48px; border-radius:8px; background:#f0f0f0; display:flex; align-items:center; justify-content:center; font-size:1.3rem; flex-shrink:0; }

  .toggle-btn{ border:none; border-radius:999px; padding:3px 14px; font-size:.78rem; cursor:pointer; font-family:'Sarabun',sans-serif; }
  .toggle-on{ background:#e8f5e9; color:#2e7d32; }
  .toggle-off{ background:#f5f5f5; color:#888; }
  .btn-xs{ border:none; border-radius:999px; padding:3px 12px; font-size:.78rem; cursor:pointer; font-family:'Sarabun',sans-serif; margin:1px; }
  .btn-edit{ background:#e3f2fd; color:#1565c0; }
  .btn-edit:hover{ background:#1565c0; color:#fff; }
  .btn-del{ background:#ffebee; color:#c62828; }
  .btn-del:hover{ background:#c62828; color:#fff; }

  @media(max-width:900px){ #sidebar{ transform:translateX(-100%); } #main{ margin-left:0; padding:16px; } }
</style>
</head>
<body>

<div id="sidebar">
  <div class="sidebar-brand"><i class="bi bi-signpost-split-fill me-2"></i>ThaiRoadReport<small>Admin Panel</small></div>
  <div class="sidebar-section">ภาพรวม</div>
  <a href="/admin/index.php"    class="nav-item-s"><i class="bi bi-speedometer2"></i>Dashboard</a>
  <div class="sidebar-section">จัดการ</div>
  <a href="/admin/members.php"  class="nav-item-s"><i class="bi bi-people-fill"></i>สมาชิก</a>
  <a href="/admin/posts.php"    class="nav-item-s"><i class="bi bi-geo-alt-fill"></i>โพส</a>
  <a href="/admin/banners.php"  class="nav-item-s active"><i class="bi bi-image-fill"></i>โฆษณา</a>
  <a href="/admin/redeem.php"   class="nav-item-s"><i class="bi bi-cash-stack"></i>แลกเงิน</a>
  <div class="sidebar-section">ระบบ</div>
  <a href="/admin/settings.php" class="nav-item-s"><i class="bi bi-gear-fill"></i>ตั้งค่า</a>
  <a href="/"                   class="nav-item-s"><i class="bi bi-house-fill"></i>กลับหน้าเว็บ</a>
  <a href="/logout.php"         class="nav-item-s"><i class="bi bi-box-arrow-right"></i>ออกจากระบบ</a>
</div>

<div id="main">
  <div class="topbar">
    <div style="font-size:1.1rem;font-weight:700;"><i class="bi bi-image-fill me-2 text-danger"></i>จัดการโฆษณา</div>
    <div class="ms-auto" style="font-size:.85rem;color:#888;"><?= count($banners) ?> รายการ</div>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-3"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>

  <div class="row g-3">
    <!-- Form -->
    <div class="col-12 col-lg-5">
      <div class="s-card">
        <div class="s-header">
          <i class="bi bi-plus-circle-fill text-danger me-2"></i>
          <?= $edit_banner ? 'แก้ไขโฆษณา' : 'เพิ่มโฆษณาใหม่' ?>
        </div>
        <div style="padding:18px;">
          <form method="POST" enctype="multipart/form-data">
            <?php if ($edit_banner): ?>
              <input type="hidden" name="banner_id" value="<?= $edit_banner['id'] ?>">
            <?php endif; ?>

            <div class="mb-3">
              <label class="form-label fw-semibold">ชื่อโฆษณา <span class="text-danger">*</span></label>
              <input type="text" name="title" class="form-control"
                     value="<?= htmlspecialchars($edit_banner['title'] ?? '') ?>" required>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold">URL เมื่อคลิก</label>
              <input type="url" name="url" class="form-control" placeholder="https://"
                     value="<?= htmlspecialchars($edit_banner['url'] ?? '') ?>">
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold">รูปภาพ</label>
              <input type="file" name="image" class="form-control" accept="image/*">
              <?php if (!empty($edit_banner['image_path'])): ?>
                <div class="mt-1"><small class="text-muted">ปัจจุบัน: <?= $edit_banner['image_path'] ?></small></div>
              <?php endif; ?>
            </div>

            <!-- Map picker -->
            <div class="mb-1">
              <label class="form-label fw-semibold">ตำแหน่งแสดงผล (คลิกบนแผนที่)</label>
            </div>
            <div id="banner-map"></div>
            <div class="row g-2 mb-3">
              <div class="col-5">
                <input type="number" name="lat" id="b-lat" class="form-control form-control-sm"
                       placeholder="Latitude" step="any"
                       value="<?= $edit_banner['lat'] ?? '' ?>" required>
              </div>
              <div class="col-5">
                <input type="number" name="lng" id="b-lng" class="form-control form-control-sm"
                       placeholder="Longitude" step="any"
                       value="<?= $edit_banner['lng'] ?? '' ?>" required>
              </div>
              <div class="col-2">
                <input type="number" name="radius" class="form-control form-control-sm"
                       placeholder="m" value="<?= $edit_banner['radius'] ?? 500 ?>">
              </div>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label fw-semibold" style="font-size:.83rem;">วันเริ่ม</label>
                <input type="date" name="starts_at" class="form-control form-control-sm"
                       value="<?= $edit_banner['starts_at'] ?? '' ?>">
              </div>
              <div class="col-6">
                <label class="form-label fw-semibold" style="font-size:.83rem;">วันสิ้นสุด</label>
                <input type="date" name="ends_at" class="form-control form-control-sm"
                       value="<?= $edit_banner['ends_at'] ?? '' ?>">
              </div>
            </div>

            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" name="is_active" id="is_active"
                     <?= (!$edit_banner || $edit_banner['is_active']) ? 'checked' : '' ?>>
              <label class="form-check-label" for="is_active">เปิดใช้งานทันที</label>
            </div>

            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-danger flex-fill">
                <i class="bi bi-save-fill me-1"></i><?= $edit_banner ? 'บันทึก' : 'เพิ่มโฆษณา' ?>
              </button>
              <?php if ($edit_banner): ?>
                <a href="/admin/banners.php" class="btn btn-outline-secondary">ยกเลิก</a>
              <?php endif; ?>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- List -->
    <div class="col-12 col-lg-7">
      <div class="s-card">
        <div class="s-header"><i class="bi bi-list-ul me-2"></i>โฆษณาทั้งหมด</div>
        <?php if (empty($banners)): ?>
          <div class="text-center text-muted py-5">ยังไม่มีโฆษณา</div>
        <?php endif; ?>
        <?php foreach ($banners as $b): ?>
        <div class="banner-row" id="banner-row-<?= $b['id'] ?>">
          <?php if (!empty($b['image_path'])): ?>
            <img src="/uploads/banners/<?= htmlspecialchars($b['image_path']) ?>"
                 class="banner-thumb" alt="">
          <?php else: ?>
            <div class="banner-no-img">🖼</div>
          <?php endif; ?>
          <div style="flex:1;min-width:0;">
            <div style="font-weight:500;font-size:.9rem;"><?= htmlspecialchars($b['title']) ?></div>
            <div style="font-size:.75rem;color:#9e9e9e;">
              📍 <?= $b['lat'] ?>, <?= $b['lng'] ?> (<?= $b['radius'] ?>m)
              <?php if ($b['ends_at']): ?>
                &nbsp;·&nbsp; ถึง <?= date('d/m/y', strtotime($b['ends_at'])) ?>
              <?php endif; ?>
            </div>
          </div>
          <button class="toggle-btn <?= $b['is_active']?'toggle-on':'toggle-off' ?>"
                  id="tgl-<?= $b['id'] ?>" onclick="toggleBanner(<?= $b['id'] ?>)">
            <?= $b['is_active']?'เปิด':'ปิด' ?>
          </button>
          <a href="/admin/banners.php?edit=<?= $b['id'] ?>" class="btn-xs btn-edit">แก้ไข</a>
          <button class="btn-xs btn-del" onclick="deleteBanner(<?= $b['id'] ?>)">ลบ</button>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// --- Map picker ---
const initLat = <?= ($edit_banner['lat'] ?? 13.75) ?>;
const initLng = <?= ($edit_banner['lng'] ?? 100.52) ?>;

const bmap = L.map('banner-map', { center:[initLat, initLng], zoom:12 });
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{ maxZoom:19 }).addTo(bmap);

let bMarker = null, bCircle = null;

function placePin(lat, lng) {
  if (bMarker) bMarker.remove();
  if (bCircle) bCircle.remove();
  const radius = parseInt(document.querySelector('[name=radius]').value) || 500;
  bMarker = L.marker([lat,lng],{draggable:true}).addTo(bmap);
  bCircle = L.circle([lat,lng],{radius, color:'#e53935', fillOpacity:.1}).addTo(bmap);
  document.getElementById('b-lat').value = lat.toFixed(6);
  document.getElementById('b-lng').value = lng.toFixed(6);
  document.getElementById('banner-map').classList.add('has-pin');
  bMarker.on('dragend', ev=>{
    placePin(ev.target.getLatLng().lat, ev.target.getLatLng().lng);
  });
}

if (initLat !== 13.75) placePin(initLat, initLng);
bmap.on('click', e => placePin(e.latlng.lat, e.latlng.lng));
document.querySelector('[name=radius]').addEventListener('input', ()=>{
  const lat = parseFloat(document.getElementById('b-lat').value);
  const lng = parseFloat(document.getElementById('b-lng').value);
  if (!isNaN(lat)) placePin(lat, lng);
});

// --- Toggle banner ---
function toggleBanner(id) {
  fetch('/admin/banners.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`ajax=1&action=toggle&banner_id=${id}`,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) {
      const btn = document.getElementById('tgl-'+id);
      btn.textContent = d.is_active ? 'เปิด' : 'ปิด';
      btn.className = 'toggle-btn ' + (d.is_active ? 'toggle-on' : 'toggle-off');
    }
  });
}

// --- Delete banner ---
function deleteBanner(id) {
  if (!confirm('ลบโฆษณานี้?')) return;
  fetch('/admin/banners.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`ajax=1&action=delete&banner_id=${id}`,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) {
      const row = document.getElementById('banner-row-'+id);
      row.style.opacity='0'; row.style.transition='.3s';
      setTimeout(()=>row.remove(), 300);
    }
  });
}
</script>
</body>
</html>
