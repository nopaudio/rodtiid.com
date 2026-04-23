<?php
/**
 * member/history.php
 * ประวัติโพสทั้งหมดของสมาชิก + filter + pagination
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
$uid = $_SESSION['user_id'];

$per_page = 15;
$page     = max(1, (int)($_GET['page'] ?? 1));
$offset   = ($page - 1) * $per_page;

// Filter
$filter = $_GET['filter'] ?? 'all';
$allowed = ['all', 'active', 'expired', 'hidden'];

$where = "p.user_id = :uid AND p.status != 'deleted'";
$params = [':uid' => $uid];

if ($filter === 'active') {
    $where .= " AND p.status = 'active' AND (p.expires_at IS NULL OR p.expires_at > NOW())";
} elseif ($filter === 'expired') {
    $where .= " AND p.expires_at IS NOT NULL AND p.expires_at < NOW() AND p.status = 'active'";
} elseif ($filter === 'hidden') {
    $where .= " AND p.status = 'hidden'";
}

// Count
$cnt = $pdo->prepare("SELECT COUNT(*) FROM posts p WHERE $where");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));
$page = min($page, $total_pages);

// Posts
$stmt = $pdo->prepare("
    SELECT p.id, p.title, p.description, p.views, p.created_at, p.expires_at, p.status, p.lat, p.lng,
           c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon,
           (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id = p.id) AS img_count,
           (SELECT COUNT(*) FROM post_reports pr WHERE pr.post_id = p.id) AS report_count
    FROM posts p
    JOIN categories c ON p.category_id = c.id
    WHERE $where
    ORDER BY p.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count per tab
$count_all = (int)$pdo->prepare("SELECT COUNT(*) FROM posts WHERE user_id=:uid AND status!='deleted'")->execute([':uid'=>$uid]) ? 0 : 0;
$tabs_count = [];
foreach (['all'=>"status!='deleted'", 'active'=>"status='active' AND (expires_at IS NULL OR expires_at>NOW())", 'expired'=>"expires_at IS NOT NULL AND expires_at<NOW() AND status='active'", 'hidden'=>"status='hidden'"] as $k=>$cond) {
    $s = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE user_id=:uid AND $cond");
    $s->execute([':uid'=>$uid]);
    $tabs_count[$k] = (int)$s->fetchColumn();
}

$pin_colors = ['traffic'=>'#e53935','accident'=>'#6d4c41','roadwork'=>'#f57c00','flood'=>'#1565c0'];
$points_extend = (int)getSetting($pdo, 'points_extend', 3);

function buildQuery($extra=[]) {
    $p = array_merge(['filter'=>$_GET['filter']??'all','page'=>$_GET['page']??1], $extra);
    return '?'.http_build_query(array_filter($p, fn($v)=>$v!==''));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ประวัติโพส — ThaiRoadReport</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f5f5f5; }
  .navbar{ background:var(--brand); }
  .navbar-brand,.nav-link{ color:#fff!important; }

  /* Filter tabs */
  .filter-tabs{ display:flex; gap:6px; margin-bottom:14px; flex-wrap:wrap; }
  .ftab{ border:1px solid #ddd; background:#fff; border-radius:999px; padding:5px 16px; font-size:.86rem; text-decoration:none; color:#555; transition:.12s; }
  .ftab:hover,.ftab.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .ftab .cnt{ background:rgba(0,0,0,.1); border-radius:999px; padding:0 7px; font-size:.72rem; margin-left:3px; }
  .ftab.active .cnt{ background:rgba(255,255,255,.25); }

  /* Post card */
  .post-card{
    background:#fff; border-radius:14px;
    box-shadow:0 1px 8px rgba(0,0,0,.07);
    margin-bottom:10px; overflow:hidden;
    display:flex; transition:.15s;
  }
  .post-card:hover{ box-shadow:0 3px 14px rgba(0,0,0,.1); }
  .post-side{
    width:6px; flex-shrink:0;
  }
  .post-body{ padding:14px 16px; flex:1; min-width:0; }
  .post-title{
    font-weight:600; font-size:.95rem; color:#222;
    text-decoration:none; display:block; margin-bottom:4px;
  }
  .post-title:hover{ color:var(--brand); }
  .post-meta{ font-size:.78rem; color:#9e9e9e; display:flex; gap:12px; flex-wrap:wrap; }
  .post-actions{ padding:10px 14px; display:flex; align-items:center; gap:6px; border-top:1px solid #f5f5f5; }
  .btn-sm-act{
    border-radius:999px; padding:4px 14px; font-size:.8rem;
    border:1px solid #ddd; background:#fff; cursor:pointer;
    font-family:'Sarabun',sans-serif; text-decoration:none; color:#555;
    transition:.12s; display:inline-flex; align-items:center; gap:4px;
  }
  .btn-sm-act:hover{ border-color:var(--brand); color:var(--brand); }
  .btn-extend{ border-color:#43a047; color:#43a047; }
  .btn-extend:hover{ background:#43a047; color:#fff; border-color:#43a047; }
  .btn-del{ border-color:#ef9a9a; color:#c62828; }
  .btn-del:hover{ background:#c62828; color:#fff; border-color:#c62828; }

  /* Status badges */
  .s-badge{ border-radius:999px; padding:2px 10px; font-size:.73rem; font-weight:600; }
  .s-active{ background:#e8f5e9; color:#2e7d32; }
  .s-expired{ background:#fff8e1; color:#f57c00; }
  .s-hidden{ background:#ffebee; color:#c62828; }

  /* Empty */
  .empty-box{ background:#fff; border-radius:14px; padding:40px; text-align:center; color:#9e9e9e; }

  /* Pagination */
  .page-btn{ display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:8px; text-decoration:none; border:1px solid #ddd; color:#555; background:#fff; font-size:.87rem; transition:.12s; }
  .page-btn.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .page-btn.disabled{ opacity:.4; pointer-events:none; }
</style>
</head>
<body>

<nav class="navbar px-3 py-2 d-flex align-items-center">
  <a class="navbar-brand fw-bold" href="/"><i class="bi bi-signpost-split-fill me-1"></i>ThaiRoadReport</a>
  <div class="ms-auto d-flex gap-2">
    <a href="/member/post_create.php" class="btn btn-sm" style="background:#fff;color:var(--brand);font-weight:600;">
      <i class="bi bi-plus-circle me-1"></i>รายงาน
    </a>
    <a href="/member/dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i></a>
    <a href="/logout.php" class="nav-link"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</nav>

<div class="container py-3" style="max-width:680px;">

  <div class="mb-3 d-flex align-items-center gap-2">
    <a href="/member/dashboard.php" class="text-muted text-decoration-none">
      <i class="bi bi-arrow-left-circle-fill fs-5"></i>
    </a>
    <h5 class="mb-0 fw-bold">ประวัติโพสของฉัน</h5>
    <span class="ms-auto text-muted" style="font-size:.83rem;">ทั้งหมด <?= number_format($tabs_count['all']) ?> โพส</span>
  </div>

  <!-- Filter tabs -->
  <div class="filter-tabs">
    <a href="<?= buildQuery(['filter'=>'all','page'=>1]) ?>"     class="ftab <?= $filter==='all'    ?'active':'' ?>">ทั้งหมด     <span class="cnt"><?= $tabs_count['all'] ?></span></a>
    <a href="<?= buildQuery(['filter'=>'active','page'=>1]) ?>"  class="ftab <?= $filter==='active' ?'active':'' ?>">Active      <span class="cnt"><?= $tabs_count['active'] ?></span></a>
    <a href="<?= buildQuery(['filter'=>'expired','page'=>1]) ?>" class="ftab <?= $filter==='expired'?'active':'' ?>">หมดอายุ    <span class="cnt"><?= $tabs_count['expired'] ?></span></a>
    <a href="<?= buildQuery(['filter'=>'hidden','page'=>1]) ?>"  class="ftab <?= $filter==='hidden' ?'active':'' ?>">รอตรวจ     <span class="cnt"><?= $tabs_count['hidden'] ?></span></a>
  </div>

  <!-- Post list -->
  <?php if (empty($posts)): ?>
    <div class="empty-box">
      <div style="font-size:2.5rem;">📭</div>
      <div class="mt-2 fw-semibold">ไม่มีโพสในหมวดนี้</div>
      <?php if ($filter==='all'): ?>
        <a href="/member/post_create.php" class="btn btn-sm mt-3" style="background:var(--brand);color:#fff;border-radius:999px;">
          <i class="bi bi-plus-circle me-1"></i>รายงานโพสแรก
        </a>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php foreach ($posts as $p):
    $color   = $pin_colors[$p['cat_slug']] ?? '#999';
    $expired = $p['expires_at'] && strtotime($p['expires_at']) < time();
    $is_hidden = $p['status'] === 'hidden';
    if ($is_hidden)     $badge_class = 's-hidden';
    elseif ($expired)   $badge_class = 's-expired';
    else                $badge_class = 's-active';
    $badge_label = $is_hidden ? '⚠ รอตรวจ' : ($expired ? '⏰ หมดอายุ' : '● Active');
  ?>
  <div class="post-card" id="pcard-<?= $p['id'] ?>">
    <div class="post-side" style="background:<?= $color ?>;"></div>
    <div style="flex:1;min-width:0;">
      <div class="post-body">
        <a class="post-title" href="/post_view.php?id=<?= $p['id'] ?>">
          <?= $p['cat_icon'] ?> <?= htmlspecialchars($p['title']) ?>
        </a>
        <div class="post-meta">
          <span><i class="bi bi-eye-fill me-1"></i><?= number_format($p['views']) ?> วิว</span>
          <span><i class="bi bi-clock me-1"></i><?= timeAgo($p['created_at']) ?></span>
          <?php if ($p['img_count'] > 0): ?>
            <span><i class="bi bi-image-fill me-1"></i><?= $p['img_count'] ?> รูป</span>
          <?php endif; ?>
          <?php if ($p['report_count'] > 0): ?>
            <span class="text-danger"><i class="bi bi-flag-fill me-1"></i><?= $p['report_count'] ?> รายงาน</span>
          <?php endif; ?>
          <span class="s-badge <?= $badge_class ?>"><?= $badge_label ?></span>
        </div>
        <?php if ($p['expires_at']): ?>
        <div style="font-size:.75rem;color:#bbb;margin-top:4px;">
          <?= $expired ? 'หมดอายุแล้ว: ' : 'หมดอายุ: ' ?>
          <?= date('d/m/Y H:i', strtotime($p['expires_at'])) ?>
        </div>
        <?php endif; ?>
      </div>
      <div class="post-actions">
        <a href="/post_view.php?id=<?= $p['id'] ?>" class="btn-sm-act">
          <i class="bi bi-eye-fill"></i> ดู
        </a>
        <?php if ($expired || $is_hidden): ?>
          <button class="btn-sm-act btn-extend" onclick="extendPost(<?= $p['id'] ?>)">
            <i class="bi bi-arrow-clockwise"></i> ต่ออายุ (<?= $points_extend ?> แต้ม)
          </button>
        <?php endif; ?>
        <button class="btn-sm-act btn-del ms-auto" onclick="deletePost(<?= $p['id'] ?>)">
          <i class="bi bi-trash-fill"></i> ลบ
        </button>
      </div>
    </div>
  </div>
  <?php endforeach; ?>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="d-flex gap-1 justify-content-center mt-3 flex-wrap">
    <a href="<?= buildQuery(['page'=>$page-1]) ?>" class="page-btn <?= $page<=1?'disabled':'' ?>"><i class="bi bi-chevron-left"></i></a>
    <?php for($p=max(1,$page-2); $p<=min($total_pages,$page+2); $p++): ?>
      <a href="<?= buildQuery(['page'=>$p]) ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <a href="<?= buildQuery(['page'=>$page+1]) ?>" class="page-btn <?= $page>=$total_pages?'disabled':'' ?>"><i class="bi bi-chevron-right"></i></a>
  </div>
  <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function extendPost(id) {
  if (!confirm('ต่ออายุโพสนี้ (<?= $points_extend ?> แต้ม)?')) return;
  fetch('/api/extend_post.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'post_id='+id,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) { alert('ต่ออายุสำเร็จ! หมดอายุใหม่: '+d.expires_at); location.reload(); }
    else alert(d.message||'เกิดข้อผิดพลาด');
  });
}
function deletePost(id) {
  if (!confirm('ลบโพสนี้? ไม่สามารถกู้คืนได้')) return;
  fetch('/api/delete_post.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'post_id='+id,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) {
      const c = document.getElementById('pcard-'+id);
      c.style.opacity='0'; c.style.transition='.3s';
      setTimeout(()=>c.remove(), 300);
    } else alert(d.message||'เกิดข้อผิดพลาด');
  });
}
</script>
</body>
</html>
