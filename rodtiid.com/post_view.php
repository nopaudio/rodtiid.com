<?php
/**
 * post_view.php — rodtiid.com
 * ดูรายงานรถติดเดี่ยว + SEO เต็มรูปแบบ + แผนที่ + รูปภาพ + follow/report/extend
 */

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

$post_id = (int)($_GET['id'] ?? 0);
$is_new  = isset($_GET['new']);

if ($post_id < 1) { header('Location: /'); exit; }

// --- ดึงโพส ---
$stmt = $pdo->prepare("
    SELECT p.*, p.place_name, c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon,
           u.username, u.rank AS user_rank, u.id AS user_id_db, u.follower_count
    FROM posts p
    JOIN categories c ON p.category_id = c.id
    JOIN users u      ON p.user_id = u.id
    WHERE p.id = :id AND p.status != 'deleted'
");
$stmt->execute([':id' => $post_id]);
$post = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$post) { header('Location: /'); exit; }

// เพิ่ม view (ไม่นับตัวเอง)
if (!isLoggedIn() || $_SESSION['user_id'] != $post['user_id_db']) {
    $pdo->prepare("UPDATE posts SET views = views + 1 WHERE id = :id")->execute([':id' => $post_id]);
    $post['views']++;
    if ($post['views'] % 10 === 0) {
        addPoints($pdo, $post['user_id_db'], (int)getSetting($pdo,'points_per_10views',1), 'view_bonus', $post_id);
    }
}

// รูปภาพ
$img_stmt = $pdo->prepare("SELECT image_path FROM post_images WHERE post_id=:id ORDER BY id");
$img_stmt->execute([':id'=>$post_id]);
$images = $img_stmt->fetchAll(PDO::FETCH_COLUMN);

// สถานะ
$expired      = $post['expires_at'] && strtotime($post['expires_at']) < time();
$is_following = false;
if (isLoggedIn()) {
    $fq = $pdo->prepare("SELECT id FROM follows WHERE follower_id=:fid AND following_id=:tid");
    $fq->execute([':fid'=>$_SESSION['user_id'],':tid'=>$post['user_id_db']]);
    $is_following = (bool)$fq->fetchColumn();
}
$is_owner      = isLoggedIn() && $_SESSION['user_id'] == $post['user_id_db'];
$points_extend = (int)getSetting($pdo, 'points_extend', 3);

$pin_colors = ['traffic'=>'#e53935','accident'=>'#6d4c41','roadwork'=>'#f57c00','flood'=>'#1565c0'];
$pin_color  = $pin_colors[$post['cat_slug']] ?? '#e53935';

// ===== SEO =====
$month_th  = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
$date_str  = date('j') . ' ' . $month_th[(int)date('n', strtotime($post['created_at']))];
$cat_label = ['traffic'=>'รถติด','accident'=>'อุบัติเหตุ','roadwork'=>'ซ่อมถนน','flood'=>'น้ำท่วม'];
$seo_prefix = $cat_label[$post['cat_slug']] ?? 'รายงาน';
$place_part = !empty($post['place_name']) ? ' บริเวณ'.$post['place_name'] : '';
$seo_title  = $seo_prefix . $place_part . ' — ' . $post['title'] . ' | rodtiid.com';
$desc_raw   = $post['description'] ?? '';
$seo_desc   = $seo_prefix . $place_part . ' ' . $post['title'];
if ($desc_raw) $seo_desc .= ' — ' . mb_substr(strip_tags($desc_raw), 0, 100);
$seo_desc  .= " รายงานโดย {$post['username']} บน rodtiid.com รถติดวันนี้ {$date_str} อัปเดตเรียลไทม์";
$canonical  = "https://rodtiid.com/post_view.php?id={$post_id}";
$og_image   = !empty($images) ? "https://rodtiid.com/uploads/".$images[0] : "https://rodtiid.com/og-image.jpg";
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- SEO Core -->
<title><?= htmlspecialchars($seo_title) ?></title>
<meta name="description" content="<?= htmlspecialchars($seo_desc) ?>">
<meta name="robots"      content="index, follow">
<meta name="author"      content="<?= htmlspecialchars($post['username']) ?>">
<link rel="canonical"    href="<?= $canonical ?>">

<!-- Open Graph -->
<meta property="og:type"        content="article">
<meta property="og:url"         content="<?= $canonical ?>">
<meta property="og:title"       content="<?= htmlspecialchars($seo_prefix.' — '.$post['title']) ?>">
<meta property="og:description" content="<?= htmlspecialchars($seo_desc) ?>">
<meta property="og:image"       content="<?= $og_image ?>">
<meta property="og:locale"      content="th_TH">
<meta property="og:site_name"   content="รถติด — rodtiid.com">
<meta property="article:published_time" content="<?= date('c', strtotime($post['created_at'])) ?>">
<meta property="article:section"        content="<?= htmlspecialchars($post['cat_name']) ?>">

<!-- Twitter Card -->
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="<?= htmlspecialchars($seo_prefix.' — '.$post['title']) ?>">
<meta name="twitter:description" content="<?= htmlspecialchars($seo_desc) ?>">
<meta name="twitter:image"       content="<?= $og_image ?>">

<!-- Structured Data: NewsArticle -->
<script type="application/ld+json">
{
  "@context":"https://schema.org",
  "@type":"NewsArticle",
  "headline":<?= json_encode($seo_prefix.' — '.$post['title'],JSON_UNESCAPED_UNICODE) ?>,
  "description":<?= json_encode(mb_substr(strip_tags($desc_raw?:$post['title']),0,200),JSON_UNESCAPED_UNICODE) ?>,
  "url":"<?= $canonical ?>",
  "datePublished":"<?= date('c',strtotime($post['created_at'])) ?>",
  "dateModified":"<?= date('c',strtotime($post['created_at'])) ?>",
  "author":{"@type":"Person","name":<?= json_encode($post['username'],JSON_UNESCAPED_UNICODE) ?>},
  "publisher":{"@type":"Organization","name":"rodtiid.com","url":"https://rodtiid.com","logo":{"@type":"ImageObject","url":"https://rodtiid.com/logo.png"}},
  "image":"<?= $og_image ?>",
  "articleSection":<?= json_encode($post['cat_name'],JSON_UNESCAPED_UNICODE) ?>,
  "keywords":<?= json_encode("รถติด,{$post['cat_name']},{$post['title']}".(!empty($post['place_name'])?','.$post['place_name']:'').",rodtiid.com",JSON_UNESCAPED_UNICODE) ?>,
  "locationCreated":{"@type":"Place","name":<?= json_encode($post['place_name']??''  ,JSON_UNESCAPED_UNICODE) ?>,"geo":{"@type":"GeoCoordinates","latitude":<?= (float)$post['lat'] ?>,"longitude":<?= (float)$post['lng'] ?>}}
}
</script>

<!-- Structured Data: BreadcrumbList -->
<script type="application/ld+json">
{
  "@context":"https://schema.org",
  "@type":"BreadcrumbList",
  "itemListElement":[
    {"@type":"ListItem","position":1,"name":"รถติด","item":"https://rodtiid.com/"},
    {"@type":"ListItem","position":2,"name":<?= json_encode($post['cat_name'],JSON_UNESCAPED_UNICODE) ?>,"item":"https://rodtiid.com/?category=<?= $post['cat_slug'] ?>"},
    {"@type":"ListItem","position":3,"name":<?= json_encode($post['title'],JSON_UNESCAPED_UNICODE) ?>,"item":"<?= $canonical ?>"}
  ]
}
</script>

<meta name="theme-color" content="<?= $pin_color ?>">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; --pin:<?= $pin_color ?>; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f5f5f5; }
  .navbar{ background:var(--brand); }
  .navbar-brand,.nav-link{ color:#fff!important; }
  .breadcrumb-bar{ background:#fff; border-bottom:1px solid #f0f0f0; padding:6px 16px; font-size:.78rem; color:#9e9e9e; }
  .breadcrumb-bar a{ color:#9e9e9e; text-decoration:none; }
  .breadcrumb-bar a:hover{ color:var(--brand); }
  .cat-strip{ background:var(--pin); color:#fff; padding:10px 20px; font-size:.95rem; font-weight:600; display:flex; align-items:center; gap:8px; }
  .view-card{ background:#fff; border-radius:16px; box-shadow:0 2px 16px rgba(0,0,0,.07); overflow:hidden; margin-bottom:16px; }
  #mini-map{ height:240px; }
  .gallery{ display:flex; gap:8px; flex-wrap:wrap; padding:16px; }
  .gallery img{ width:120px; height:100px; object-fit:cover; border-radius:10px; cursor:pointer; transition:transform .15s; }
  .gallery img:hover{ transform:scale(1.04); }
  .stats-row{ display:flex; gap:20px; padding:14px 20px; border-top:1px solid #f0f0f0; font-size:.85rem; color:#757575; flex-wrap:wrap; }
  .action-bar{ display:flex; gap:8px; padding:14px 20px; flex-wrap:wrap; border-top:1px solid #f0f0f0; }
  .btn-action{ border-radius:999px; padding:7px 20px; font-family:'Sarabun',sans-serif; font-size:.88rem; cursor:pointer; border:1px solid #ddd; background:#fff; transition:.15s; display:flex; align-items:center; gap:6px; }
  .btn-action.btn-follow{ border-color:var(--brand); color:var(--brand); }
  .btn-action.btn-follow:hover,.btn-action.btn-follow.active{ background:var(--brand); color:#fff; }
  .btn-action.btn-extend{ border-color:#43a047; color:#43a047; }
  .btn-action.btn-extend:hover{ background:#43a047; color:#fff; }
  .btn-action.btn-report{ border-color:#bbb; color:#999; }
  .btn-action.btn-report:hover{ border-color:#e53935; color:#e53935; }
  .btn-action.btn-manage{ border-color:#1565c0; color:#1565c0; text-decoration:none; }
  .btn-action.btn-manage:hover{ background:#1565c0; color:#fff; }
  .btn-action.btn-directions{ border-color:#2e7d32; color:#2e7d32; }
  .btn-action.btn-directions:hover{ background:#2e7d32; color:#fff; }
  .expired-badge{ background:#fff3e0; border-left:4px solid #f57c00; border-radius:0 10px 10px 0; padding:12px 16px; margin:0 16px 16px; font-size:.88rem; }

  /* ===== Bottom Nav ===== */
  .bottom-nav{
    position:fixed; bottom:0; left:0; right:0;
    background:#1a1a1a; height:58px;
    display:flex; align-items:center; justify-content:space-around;
    z-index:1000; box-shadow:0 -2px 12px rgba(0,0,0,.4);
  }
  .bn-item{
    display:flex; flex-direction:column; align-items:center; gap:2px;
    text-decoration:none; color:#888; font-size:.66rem;
    flex:1; padding:6px 0; transition:.15s;
  }
  .bn-item .bn-icon{ font-size:1.25rem; line-height:1; }
  .bn-item.active{ color:#fff; }
  .bn-item:hover{ color:#ccc; }
  .bn-center{
    width:50px; height:50px; border-radius:50%;
    background:var(--brand); display:flex; align-items:center;
    justify-content:center; color:#fff; font-size:1.6rem;
    box-shadow:0 4px 14px rgba(229,57,53,.5);
    margin-bottom:12px; text-decoration:none; flex:none;
    transition:.15s;
  }
  .bn-center:hover{ transform:scale(1.08); color:#fff; }
  body{ padding-bottom:72px; }
  .toast-new{ position:fixed; top:70px; right:20px; z-index:9999; background:#43a047; color:#fff; border-radius:12px; padding:14px 22px; font-size:.93rem; box-shadow:0 4px 16px rgba(0,0,0,.2); animation:slideIn .3s ease; }
  @keyframes slideIn{ from{transform:translateX(60px);opacity:0} to{transform:none;opacity:1} }
  .user-card{ padding:16px 20px; display:flex; align-items:center; gap:12px; }
  .avatar{ width:44px; height:44px; border-radius:50%; background:var(--brand); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.2rem; font-weight:700; flex-shrink:0; }
  #lightbox{ display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,.88); align-items:center; justify-content:center; }
  #lightbox.show{ display:flex; }
  #lightbox img{ max-width:90vw; max-height:90vh; border-radius:8px; }
  #lightbox-close{ position:absolute; top:20px; right:24px; color:#fff; font-size:2rem; cursor:pointer; line-height:1; }
</style>
</head>
<body>

<?php if ($is_new): ?>
<div class="toast-new" id="toast-new">
  <i class="bi bi-check-circle-fill me-2"></i>รายงานสำเร็จ! ขอบคุณที่ช่วยรายงานรถติด 🎉
</div>
<script>setTimeout(()=>document.getElementById('toast-new').remove(),4000);</script>
<?php endif; ?>

<!-- Navbar -->
<nav class="navbar px-3 py-2 d-flex align-items-center">
  <a class="navbar-brand fw-bold lh-1" href="/" style="display:flex;flex-direction:column;">
    <span><i class="bi bi-car-front-fill me-1"></i>รถติด.com</span>
    <span style="font-size:.7rem;opacity:.8;font-weight:400;">rodtiid.com</span>
  </a>
  <div class="ms-auto d-flex gap-2">
    <?php if (isLoggedIn()): ?>
      <a href="/member/post_create.php" class="btn btn-sm" style="background:#fff;color:var(--brand);font-weight:600;">
        <i class="bi bi-plus-circle me-1"></i>รายงาน
      </a>
      <a href="/member/dashboard.php" class="nav-link"><?= htmlspecialchars($_SESSION['username']) ?></a>
    <?php else: ?>
      <a href="/login.php" class="nav-link">เข้าสู่ระบบ</a>
    <?php endif; ?>
  </div>
</nav>

<!-- Breadcrumb -->
<div class="breadcrumb-bar">
  <a href="/">รถติด</a> &rsaquo;
  <a href="/?category=<?= $post['cat_slug'] ?>"><?= htmlspecialchars($post['cat_name']) ?></a> &rsaquo;
  <span><?= htmlspecialchars(mb_substr($post['title'],0,40)) ?></span>
</div>

<div class="container py-3" style="max-width:680px;">

  <div class="view-card">
    <div class="cat-strip">
      <span style="font-size:1.4rem;"><?= $post['cat_icon'] ?></span>
      <?= htmlspecialchars($post['cat_name']) ?>
      <?php if ($expired): ?>
        <span class="ms-auto badge bg-warning text-dark">หมดอายุแล้ว</span>
      <?php endif; ?>
    </div>

    <div style="padding:16px 20px 0;">
      <h1 class="fw-bold mb-1" style="font-size:1.15rem;"><?= htmlspecialchars($post['title']) ?></h1>
      <div style="font-size:.83rem;color:#9e9e9e;">
        <i class="bi bi-clock me-1"></i><?= timeAgo($post['created_at']) ?>
        &nbsp;·&nbsp; <?= $date_str ?>
        <?php if ($post['expires_at'] && !$expired): ?>
          &nbsp;·&nbsp; หมดอายุ <?= timeAgo($post['expires_at']) ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!empty($post['description'])): ?>
    <div style="padding:12px 20px;font-size:.95rem;color:#333;line-height:1.7;">
      <?= nl2br(htmlspecialchars($post['description'])) ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($images)): ?>
    <div class="gallery">
      <?php foreach ($images as $img): ?>
        <img src="/uploads/<?= htmlspecialchars($img) ?>"
             alt="รูปรายงาน<?= htmlspecialchars($post['cat_name']) ?> <?= htmlspecialchars(mb_substr($post['title'],0,30)) ?>"
             onclick="openLightbox(this.src)" loading="lazy">
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div id="mini-map" role="img" aria-label="แผนที่ตำแหน่ง<?= htmlspecialchars($post['title']) ?>"></div>

    <div class="stats-row">
      <span><i class="bi bi-eye-fill me-1"></i><?= number_format($post['views']) ?> ครั้ง</span>
      <span>
        <i class="bi bi-geo-alt-fill me-1" style="color:var(--pin)"></i>
        <?php if (!empty($post['place_name'])): ?>
          <?= htmlspecialchars($post['place_name']) ?>
        <?php else: ?>
          <?= number_format((float)$post['lat'],5) ?>, <?= number_format((float)$post['lng'],5) ?>
        <?php endif; ?>
      </span>
      <span><i class="bi bi-person-fill me-1"></i><?= htmlspecialchars($post['username']) ?></span>
    </div>

    <?php if ($expired && $is_owner): ?>
    <div class="expired-badge">
      <i class="bi bi-hourglass-split me-1 text-warning"></i>
      โพสหมดอายุแล้ว — ไปที่ <a href="/member/history.php" style="color:var(--brand);">ประวัติโพส</a> เพื่อต่ออายุ
    </div>
    <?php endif; ?>

    <div class="action-bar">
      <?php if (isLoggedIn() && !$is_owner): ?>
        <button class="btn-action btn-follow <?= $is_following?'active':'' ?>" id="btn-follow" data-uid="<?= $post['user_id_db'] ?>">
          <i class="bi bi-person-plus-fill"></i>
          <span id="follow-label"><?= $is_following?'ติดตามอยู่':'ติดตาม' ?></span>
          <?= htmlspecialchars($post['username']) ?>
        </button>
        <button class="btn-action btn-report" id="btn-report" data-pid="<?= $post_id ?>">
          <i class="bi bi-flag-fill"></i> รายงาน
        </button>
      <?php endif; ?>
      <?php if ($is_owner): ?>
        <a href="/member/history.php" class="btn-action btn-manage">
          <i class="bi bi-pencil-fill"></i> จัดการโพส
        </a>
      <?php endif; ?>
      <button class="btn-action btn-directions" onclick="openDirections()">
        <i class="bi bi-signpost-fill"></i> นำทาง
      </button>
      <button class="btn-action" onclick="share()">
        <i class="bi bi-share-fill"></i> แชร์
      </button>
    </div>
  </div>

  <!-- User card -->
  <div class="view-card">
    <div class="user-card">
      <div class="avatar"><?= strtoupper(mb_substr($post['username'],0,1)) ?></div>
      <div>
        <div class="fw-semibold"><?= htmlspecialchars($post['username']) ?></div>
        <div style="font-size:.8rem;color:#757575;">
          ยศ: <?= $post['user_rank'] ?> &nbsp;·&nbsp; ผู้ติดตาม <?= number_format($post['follower_count']??0) ?> คน
        </div>
      </div>
      <?php if (!isLoggedIn()): ?>
        <a href="/login.php" class="btn btn-sm ms-auto" style="background:var(--brand);color:#fff;">เข้าสู่ระบบเพื่อติดตาม</a>
      <?php endif; ?>
    </div>
  </div>

  <div style="font-size:.8rem;color:#bbb;text-align:center;padding:6px 0;">
    รายงาน<?= htmlspecialchars($post['cat_name']) ?>สด &nbsp;·&nbsp; rodtiid.com &nbsp;·&nbsp;
    <a href="/" style="color:#bbb;">ดูรถติดทั้งหมด</a>
  </div>

</div>

<!-- Lightbox -->
<div id="lightbox" onclick="closeLightbox()">
  <span id="lightbox-close">&times;</span>
  <img id="lightbox-img" src="" alt="">
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const lat=<?= (float)$post['lat'] ?>, lng=<?= (float)$post['lng'] ?>, pinColor='<?= $pin_color ?>';
const miniMap=L.map('mini-map',{center:[lat,lng],zoom:15,zoomControl:true,dragging:true});
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',maxZoom:19}).addTo(miniMap);
L.marker([lat,lng],{icon:L.divIcon({html:`<svg xmlns="http://www.w3.org/2000/svg" width="28" height="36" viewBox="0 0 28 36"><path d="M14 0C6.268 0 0 6.268 0 14c0 9.625 14 22 14 22S28 23.625 28 14C28 6.268 21.732 0 14 0z" fill="${pinColor}" stroke="rgba(0,0,0,.3)" stroke-width="1.5"/><circle cx="14" cy="14" r="5" fill="#fff" opacity=".85"/></svg>`,className:'',iconSize:[28,36],iconAnchor:[14,36]})}).addTo(miniMap);

const btnFollow=document.getElementById('btn-follow');
if(btnFollow){btnFollow.addEventListener('click',()=>{fetch('/api/follow.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'user_id='+btnFollow.dataset.uid}).then(r=>r.json()).then(d=>{if(d.success){const on=d.action==='follow';btnFollow.classList.toggle('active',on);document.getElementById('follow-label').textContent=on?'ติดตามอยู่':'ติดตาม';}});});}

const btnReport=document.getElementById('btn-report');
if(btnReport){btnReport.addEventListener('click',()=>{if(!confirm('รายงานโพสนี้ว่าเป็นสแปมหรือข้อมูลผิด?'))return;fetch('/api/report_post.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'post_id='+btnReport.dataset.pid}).then(r=>r.json()).then(d=>{if(d.success){btnReport.textContent='✓ รายงานแล้ว';btnReport.disabled=true;}else alert(d.message||'เกิดข้อผิดพลาด');});});}

const btnExtend=document.getElementById('btn-extend');
if(btnExtend){btnExtend.addEventListener('click',()=>{if(!confirm('ต่ออายุโพสนี้?'))return;fetch('/api/extend_post.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'post_id='+btnExtend.dataset.pid}).then(r=>r.json()).then(d=>{if(d.success){alert('ต่ออายุสำเร็จ! หมดอายุใหม่: '+d.expires_at);location.reload();}else alert(d.message||'แต้มไม่พอหรือเกิดข้อผิดพลาด');});});}

function share(){const d={title:document.title,text:<?= json_encode($seo_prefix.' — '.$post['title'].' — rodtiid.com', JSON_UNESCAPED_UNICODE) ?>,url:location.href};if(navigator.share)navigator.share(d);else{navigator.clipboard.writeText(location.href);alert('คัดลอกลิงก์แล้ว!');}}
function openLightbox(src){document.getElementById('lightbox-img').src=src;document.getElementById('lightbox').classList.add('show');}
function closeLightbox(){document.getElementById('lightbox').classList.remove('show');}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeLightbox();});
</script>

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

<script>
function openDirections(){
  const lat=<?= (float)$post['lat'] ?>, lng=<?= (float)$post['lng'] ?>;
  const ua=navigator.userAgent;
  // iOS → Apple Maps, Android/Desktop → Google Maps
  if(/iPhone|iPad|iPod/.test(ua)){
    window.open(`maps://maps.apple.com/?daddr=${lat},${lng}&dirflg=d`,'_blank');
  } else {
    window.open(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}&travelmode=driving`,'_blank');
  }
}
</script>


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
