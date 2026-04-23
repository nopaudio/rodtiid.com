<?php
/**
 * admin/posts.php — จัดการโพส
 * กรองตาม status / category / ค้นหา, อนุมัติ, ลบ, ดูรายงาน
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireAdmin();

// ===== AJAX actions =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $action  = $_POST['action']  ?? '';
    $post_id = (int)($_POST['post_id'] ?? 0);

    if ($post_id < 1) { echo json_encode(['success'=>false,'message'=>'ไม่พบ post_id']); exit; }

    try {
        switch ($action) {
            case 'approve':
                $pdo->prepare("UPDATE posts SET status='active' WHERE id=:id")->execute([':id'=>$post_id]);
                // ล้าง report ที่เคย report ไว้
                $pdo->prepare("DELETE FROM post_reports WHERE post_id=:id")->execute([':id'=>$post_id]);
                echo json_encode(['success'=>true,'message'=>'อนุมัติแล้ว']);
                break;
            case 'delete':
                $pdo->prepare("UPDATE posts SET status='deleted' WHERE id=:id")->execute([':id'=>$post_id]);
                echo json_encode(['success'=>true,'message'=>'ลบแล้ว']);
                break;
            case 'hide':
                $pdo->prepare("UPDATE posts SET status='hidden' WHERE id=:id")->execute([':id'=>$post_id]);
                echo json_encode(['success'=>true,'message'=>'ซ่อนแล้ว']);
                break;
            default:
                echo json_encode(['success'=>false,'message'=>'action ไม่รู้จัก']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาด']);
    }
    exit;
}

// ===== Query =====
$search      = trim($_GET['q']        ?? '');
$filter_cat  = trim($_GET['category'] ?? '');
$filter_stat = trim($_GET['status']   ?? '');
$per_page    = 20;
$page        = max(1,(int)($_GET['page'] ?? 1));
$offset      = ($page-1)*$per_page;

$where  = ['p.status != "deleted"'];
$params = [];

if ($search !== '') {
    $where[] = "(p.title LIKE :q OR u.username LIKE :q)";
    $params[':q'] = "%$search%";
}
if ($filter_cat !== '') {
    $where[] = "c.slug = :cat";
    $params[':cat'] = $filter_cat;
}
if ($filter_stat !== '') {
    if ($filter_stat === 'expired') {
        $where[] = "p.expires_at IS NOT NULL AND p.expires_at < NOW() AND p.status='active'";
    } else {
        $where[] = "p.status = :stat";
        $params[':stat'] = $filter_stat;
    }
}

$where_sql = implode(' AND ', $where);

$cnt = $pdo->prepare("
    SELECT COUNT(*) FROM posts p
    JOIN categories c ON p.category_id=c.id
    JOIN users u ON p.user_id=u.id
    WHERE $where_sql
");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1,ceil($total/$per_page));
$page = min($page,$total_pages);

$stmt = $pdo->prepare("
    SELECT p.id, p.title, p.views, p.created_at, p.expires_at, p.status, p.lat, p.lng,
           c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon,
           u.username, u.id AS uid,
           (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id=p.id) AS img_count,
           (SELECT COUNT(*) FROM post_reports pr WHERE pr.post_id=p.id) AS report_count
    FROM posts p
    JOIN categories c ON p.category_id=c.id
    JOIN users u ON p.user_id=u.id
    WHERE $where_sql
    ORDER BY
        CASE p.status WHEN 'hidden' THEN 0 ELSE 1 END,
        p.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// categories for filter
$categories = $pdo->query("SELECT name,slug,icon FROM categories ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

// count badges
$count_hidden  = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='hidden'")->fetchColumn();
$count_active  = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='active'")->fetchColumn();

$pin_colors = [
    'traffic'=>'#e53935','accident'=>'#6d4c41','roadwork'=>'#f57c00','flood'=>'#1565c0',
];

function buildQuery($extra=[]) {
    $p = array_merge(['q'=>$_GET['q']??'','category'=>$_GET['category']??'','status'=>$_GET['status']??'','page'=>$_GET['page']??1],$extra);
    return '?'.http_build_query(array_filter($p,fn($v)=>$v!==''));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>จัดการโพส — Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; --sidebar:220px; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f0f2f5; margin:0; }
  #sidebar{
    width:var(--sidebar); min-height:100vh; background:#1a1a2e;
    position:fixed; left:0; top:0; z-index:100; display:flex; flex-direction:column;
  }
  .sidebar-brand{ padding:20px 18px; background:#e53935; color:#fff; font-weight:700; font-size:1rem; }
  .sidebar-brand small{ display:block; font-size:.72rem; opacity:.8; font-weight:400; }
  .nav-item-s{
    display:flex; align-items:center; gap:10px; padding:11px 18px;
    color:rgba(255,255,255,.7); text-decoration:none; font-size:.9rem;
    border-left:3px solid transparent; transition:.12s;
  }
  .nav-item-s:hover,.nav-item-s.active{ background:rgba(255,255,255,.07); color:#fff; border-left-color:#e53935; }
  .nav-item-s i{ font-size:1rem; width:20px; text-align:center; }
  .sidebar-section{ padding:10px 18px 4px; font-size:.72rem; color:rgba(255,255,255,.35); text-transform:uppercase; letter-spacing:1px; margin-top:8px; }
  .badge-menu{ background:#e53935; color:#fff; border-radius:999px; padding:1px 8px; font-size:.72rem; margin-left:auto; }
  #main{ margin-left:var(--sidebar); padding:24px; }

  .topbar{ background:#fff; border-radius:12px; padding:12px 20px; display:flex; align-items:center; gap:12px; margin-bottom:20px; box-shadow:0 1px 6px rgba(0,0,0,.06); }

  /* Tabs */
  .stat-tabs{ display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap; }
  .stab{ border:1px solid #ddd; background:#fff; border-radius:999px; padding:5px 16px; font-size:.85rem; text-decoration:none; color:#555; transition:.12s; }
  .stab:hover,.stab.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .stab .cnt{ background:rgba(0,0,0,.12); border-radius:999px; padding:0 7px; font-size:.72rem; margin-left:4px; }
  .stab.active .cnt{ background:rgba(255,255,255,.25); }

  .t-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); overflow:hidden; }
  .t-toolbar{ padding:12px 16px; border-bottom:1px solid #f0f0f0; display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
  .t-table{ width:100%; border-collapse:collapse; font-size:.86rem; }
  .t-table th{ padding:9px 12px; background:#fafafa; color:#666; font-weight:600; font-size:.77rem; text-align:left; border-bottom:1px solid #f0f0f0; }
  .t-table td{ padding:9px 12px; border-bottom:1px solid #f8f8f8; vertical-align:middle; }
  .t-table tr:last-child td{ border-bottom:none; }
  .t-table tr:hover td{ background:#fff8f8; }

  .status-pill{ border-radius:999px; padding:2px 10px; font-size:.73rem; font-weight:600; display:inline-block; }
  .cat-pill{ border-radius:999px; padding:2px 10px; font-size:.73rem; font-weight:600; color:#fff; display:inline-block; }

  .btn-act{ border:none; border-radius:999px; padding:3px 11px; font-size:.77rem; cursor:pointer; font-family:'Sarabun',sans-serif; margin:1px; }
  .btn-approve{ background:#e8f5e9; color:#2e7d32; }
  .btn-approve:hover{ background:#2e7d32; color:#fff; }
  .btn-del{ background:#ffebee; color:#c62828; }
  .btn-del:hover{ background:#c62828; color:#fff; }
  .btn-hide{ background:#fff8e1; color:#f57c00; }
  .btn-hide:hover{ background:#f57c00; color:#fff; }

  .search-input{ border:1px solid #e0e0e0; border-radius:8px; padding:5px 12px; font-family:'Sarabun',sans-serif; font-size:.87rem; }
  .filter-select{ border:1px solid #e0e0e0; border-radius:8px; padding:5px 10px; font-family:'Sarabun',sans-serif; font-size:.84rem; }

  .page-btn{ display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:8px; text-decoration:none; border:1px solid #ddd; color:#555; background:#fff; font-size:.85rem; transition:.12s; }
  .page-btn.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .page-btn.disabled{ opacity:.4; pointer-events:none; }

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
  <a href="/admin/posts.php"    class="nav-item-s active"><i class="bi bi-geo-alt-fill"></i>โพส
    <?php if($count_hidden>0): ?><span class="badge-menu"><?= $count_hidden ?></span><?php endif; ?>
  </a>
  <a href="/admin/banners.php"  class="nav-item-s"><i class="bi bi-image-fill"></i>โฆษณา</a>
  <a href="/admin/redeem.php"   class="nav-item-s"><i class="bi bi-cash-stack"></i>แลกเงิน</a>
  <div class="sidebar-section">ระบบ</div>
  <a href="/admin/settings.php" class="nav-item-s"><i class="bi bi-gear-fill"></i>ตั้งค่า</a>
  <a href="/"                   class="nav-item-s"><i class="bi bi-house-fill"></i>กลับหน้าเว็บ</a>
  <a href="/logout.php"         class="nav-item-s"><i class="bi bi-box-arrow-right"></i>ออกจากระบบ</a>
</div>

<div id="main">
  <div class="topbar">
    <div style="font-size:1.1rem;font-weight:700;"><i class="bi bi-geo-alt-fill me-2 text-danger"></i>จัดการโพส</div>
    <div class="ms-auto" style="font-size:.85rem;color:#888;">ทั้งหมด <?= number_format($total) ?> รายการ</div>
  </div>

  <!-- Status tabs -->
  <div class="stat-tabs">
    <a href="<?= buildQuery(['status'=>'','page'=>1]) ?>" class="stab <?= $filter_stat===''?'active':'' ?>">ทั้งหมด <span class="cnt"><?= $count_active+$count_hidden ?></span></a>
    <a href="<?= buildQuery(['status'=>'active','page'=>1]) ?>" class="stab <?= $filter_stat==='active'?'active':'' ?>">Active <span class="cnt"><?= $count_active ?></span></a>
    <a href="<?= buildQuery(['status'=>'hidden','page'=>1]) ?>" class="stab <?= $filter_stat==='hidden'?'active':'' ?>">รอตรวจ <span class="cnt"><?= $count_hidden ?></span></a>
    <a href="<?= buildQuery(['status'=>'expired','page'=>1]) ?>" class="stab <?= $filter_stat==='expired'?'active':'' ?>">หมดอายุ</a>
  </div>

  <div class="t-card">
    <div class="t-toolbar">
      <form method="GET" style="display:contents;">
        <input type="hidden" name="status" value="<?= htmlspecialchars($filter_stat) ?>">
        <input type="text" name="q" class="search-input" placeholder="🔍 ค้นหาชื่อ/ผู้โพส" value="<?= htmlspecialchars($search) ?>" style="width:180px;">
        <select name="category" class="filter-select">
          <option value="">ประเภททั้งหมด</option>
          <?php foreach($categories as $c): ?>
            <option value="<?= $c['slug'] ?>" <?= $filter_cat===$c['slug']?'selected':'' ?>><?= $c['icon'] ?> <?= $c['name'] ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-danger px-3">ค้นหา</button>
        <?php if($search||$filter_cat): ?><a href="<?= buildQuery(['q'=>'','category'=>'','page'=>1]) ?>" class="btn btn-sm btn-outline-secondary">ล้าง</a><?php endif; ?>
      </form>
    </div>

    <div style="overflow-x:auto;">
    <table class="t-table">
      <thead><tr>
        <th>#</th><th>โพส</th><th>ประเภท</th><th>โดย</th>
        <th>วิว</th><th>รายงาน</th><th>สถานะ</th><th>หมดอายุ</th><th>จัดการ</th>
      </tr></thead>
      <tbody>
      <?php foreach($posts as $p):
        $pc = $pin_colors[$p['cat_slug']] ?? '#999';
        $is_expired = $p['expires_at'] && strtotime($p['expires_at']) < time();
        $status_style = [
          'active' => ['bg'=>'#e8f5e9','color'=>'#2e7d32','label'=>'Active'],
          'hidden' => ['bg'=>'#fff8e1','color'=>'#f57c00','label'=>'รอตรวจ'],
        ][$p['status']] ?? ['bg'=>'#f5f5f5','color'=>'#888','label'=>$p['status']];
      ?>
      <tr id="row-<?= $p['id'] ?>">
        <td style="color:#bbb;font-size:.77rem;"><?= $p['id'] ?></td>
        <td>
          <a href="/post_view.php?id=<?= $p['id'] ?>" target="_blank"
             style="color:#333;text-decoration:none;font-weight:500;">
            <?= htmlspecialchars(mb_substr($p['title'],0,45)) ?>
          </a>
          <div style="font-size:.73rem;color:#bbb;">
            <?= date('d/m/y H:i', strtotime($p['created_at'])) ?>
            <?php if($p['img_count']>0): ?> 📷<?= $p['img_count'] ?><?php endif; ?>
          </div>
        </td>
        <td>
          <span class="cat-pill" style="background:<?= $pc ?>;">
            <?= $p['cat_icon'] ?> <?= $p['cat_name'] ?>
          </span>
        </td>
        <td><?= htmlspecialchars($p['username']) ?></td>
        <td><?= number_format($p['views']) ?></td>
        <td>
          <?php if($p['report_count']>0): ?>
            <span class="badge bg-danger"><?= $p['report_count'] ?></span>
          <?php else: ?>
            <span style="color:#ccc;">—</span>
          <?php endif; ?>
        </td>
        <td>
          <span class="status-pill" style="background:<?= $status_style['bg'] ?>;color:<?= $status_style['color'] ?>;">
            <?= $status_style['label'] ?>
          </span>
        </td>
        <td style="font-size:.78rem;color:<?= $is_expired?'#e53935':'#9e9e9e' ?>;">
          <?php if($p['expires_at']): ?>
            <?= $is_expired ? '⚠ หมดแล้ว' : date('d/m/y H:i', strtotime($p['expires_at'])) ?>
          <?php else: ?>—<?php endif; ?>
        </td>
        <td>
          <?php if($p['status']==='hidden'): ?>
            <button class="btn-act btn-approve" onclick="postAction('approve',<?= $p['id'] ?>)">✓</button>
          <?php endif; ?>
          <?php if($p['status']==='active'): ?>
            <button class="btn-act btn-hide" onclick="postAction('hide',<?= $p['id'] ?>)">ซ่อน</button>
          <?php endif; ?>
          <button class="btn-act btn-del" onclick="postAction('delete',<?= $p['id'] ?>)">ลบ</button>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if(empty($posts)): ?>
        <tr><td colspan="9" class="text-center text-muted py-5">ไม่พบโพส</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>

    <?php if($total_pages > 1): ?>
    <div class="d-flex gap-1 justify-content-center py-3 flex-wrap">
      <a href="<?= buildQuery(['page'=>$page-1]) ?>" class="page-btn <?= $page<=1?'disabled':'' ?>"><i class="bi bi-chevron-left"></i></a>
      <?php for($p=max(1,$page-2);$p<=min($total_pages,$page+2);$p++): ?>
        <a href="<?= buildQuery(['page'=>$p]) ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
      <?php endfor; ?>
      <a href="<?= buildQuery(['page'=>$page+1]) ?>" class="page-btn <?= $page>=$total_pages?'disabled':'' ?>"><i class="bi bi-chevron-right"></i></a>
    </div>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function postAction(action, postId) {
  const labels = { approve:'อนุมัติโพสนี้?', delete:'ลบโพสนี้?', hide:'ซ่อนโพสนี้?' };
  if (!confirm(labels[action]||'ยืนยัน?')) return;
  fetch('/admin/posts.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`action=${action}&post_id=${postId}`,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) {
      const row = document.getElementById('row-'+postId);
      row.style.opacity='0'; row.style.transition='.3s';
      setTimeout(()=>row.remove(), 300);
    } else alert(d.message||'เกิดข้อผิดพลาด');
  });
}
</script>
</body>
</html>
