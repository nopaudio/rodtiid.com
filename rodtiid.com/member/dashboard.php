<?php
/**
 * member/dashboard.php
 * ภาพรวม: แต้ม, ยศ, โพสล่าสุด, สถิติ, ลิงก์ด่วน
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
$uid = $_SESSION['user_id'];

// ดึงข้อมูล user เต็ม
$stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt_user->execute([':id' => $uid]);
$user = $stmt_user->fetch(PDO::FETCH_ASSOC);

// โพสล่าสุด 5 รายการ
$posts = $pdo->prepare("
    SELECT p.id, p.title, p.views, p.created_at, p.expires_at, p.status,
           c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon
    FROM posts p JOIN categories c ON p.category_id = c.id
    WHERE p.user_id = :uid AND p.status != 'deleted'
    ORDER BY p.created_at DESC LIMIT 5
");
$posts->execute([':uid' => $uid]);
$posts = $posts->fetchAll(PDO::FETCH_ASSOC);

// สถิติรวม
$stats = $pdo->prepare("
    SELECT
        COUNT(*) AS total_posts,
        SUM(views) AS total_views,
        SUM(CASE WHEN status='active' AND (expires_at IS NULL OR expires_at > NOW()) THEN 1 ELSE 0 END) AS active_posts
    FROM posts WHERE user_id = :uid AND status != 'deleted'
");
$stats->execute([':uid' => $uid]);
$stats = $stats->fetch(PDO::FETCH_ASSOC);

// แต้มล่าสุด 5 รายการ
$logs = $pdo->prepare("
    SELECT points, reason, created_at FROM points_log
    WHERE user_id = :uid ORDER BY created_at DESC LIMIT 5
");
$logs->execute([':uid' => $uid]);
$logs = $logs->fetchAll(PDO::FETCH_ASSOC);

// ค่า settings
$redeem_min  = (int)getSetting($pdo, 'redeem_min_points', 500);
$follow_min  = (int)getSetting($pdo, 'redeem_min_followers', 100);
$pts_to_baht = (float)getSetting($pdo, 'points_to_baht', 0.01);

// ยศถัดไป
$rank_map = [
    'beginner' => ['label'=>'🔵 Beginner', 'next'=>'reporter', 'need'=>10,  'field'=>'points'],
    'reporter' => ['label'=>'🟢 Reporter', 'next'=>'pro',      'need'=>20,  'field'=>'points'],
    'pro'      => ['label'=>'🟡 Pro',      'next'=>'star',     'need'=>50,  'field'=>'points'],
    'star'     => ['label'=>'🔴 Star',     'next'=>null,       'need'=>null,'field'=>null],
    'verified' => ['label'=>'⭐ Verified', 'next'=>null,       'need'=>null,'field'=>null],
];
$cur_rank  = $rank_map[$user['rank']] ?? $rank_map['beginner'];
$can_redeem = $user['points'] >= $redeem_min && ($user['follower_count'] ?? 0) >= $follow_min;

$pin_colors = [
    'traffic'=>'#e53935','accident'=>'#6d4c41','roadwork'=>'#f57c00','flood'=>'#1565c0',
];
$reason_labels = [
    'post'        => '📍 โพสใหม่',
    'image_bonus' => '🖼 โบนัสรูป',
    'view_bonus'  => '👁 แต้มจาก views',
    'follow'      => '👤 มีคนติดตาม',
    'verify'      => '✅ ยืนยันตัวตน',
    'extend'      => '🔄 ต่ออายุโพส',
    'redeem'      => '💸 แลกเงิน',
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard — ThaiRoadReport</title>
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

  /* Hero card */
  .hero-card{
    background:linear-gradient(135deg,#e53935 0%,#b71c1c 100%);
    color:#fff; border-radius:20px; padding:28px 24px;
    position:relative; overflow:hidden; margin-bottom:16px;
  }
  .hero-card::after{
    content:''; position:absolute; right:-30px; top:-30px;
    width:160px; height:160px; border-radius:50%;
    background:rgba(255,255,255,.07);
  }
  .hero-pts{ font-size:2.8rem; font-weight:700; line-height:1; }
  .hero-baht{ font-size:1rem; opacity:.8; margin-top:4px; }
  .rank-badge{
    display:inline-block; background:rgba(255,255,255,.2);
    border-radius:999px; padding:4px 14px; font-size:.85rem; margin-top:10px;
  }

  /* Progress bar */
  .rank-progress{ margin-top:14px; }
  .progress{ height:6px; border-radius:999px; background:rgba(255,255,255,.25); }
  .progress-bar{ background:#fff; border-radius:999px; }
  .rank-hint{ font-size:.78rem; opacity:.8; margin-top:4px; }

  /* Stat cards */
  .stat-card{
    background:#fff; border-radius:14px;
    box-shadow:0 1px 8px rgba(0,0,0,.07);
    padding:18px; text-align:center;
  }
  .stat-num{ font-size:1.8rem; font-weight:700; color:var(--brand); }
  .stat-label{ font-size:.8rem; color:#888; margin-top:2px; }

  /* Section card */
  .section-card{
    background:#fff; border-radius:14px;
    box-shadow:0 1px 8px rgba(0,0,0,.07);
    overflow:hidden; margin-bottom:16px;
  }
  .section-header{
    padding:12px 18px; font-weight:600; font-size:.93rem;
    border-bottom:1px solid #f0f0f0; display:flex; align-items:center; gap:8px;
  }

  /* Post row */
  .post-row{
    display:flex; align-items:center; gap:10px;
    padding:10px 18px; border-bottom:1px solid #f5f5f5;
    text-decoration:none; color:inherit; transition:.12s;
  }
  .post-row:hover{ background:#fff5f5; }
  .post-row:last-child{ border-bottom:none; }
  .post-dot{ width:10px; height:10px; border-radius:50%; flex-shrink:0; }
  .post-title{ font-weight:500; font-size:.9rem; flex:1; min-width:0;
    overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .post-meta{ font-size:.78rem; color:#9e9e9e; flex-shrink:0; }

  /* Points log */
  .log-row{
    display:flex; justify-content:space-between; align-items:center;
    padding:9px 18px; border-bottom:1px solid #f5f5f5; font-size:.88rem;
  }
  .log-row:last-child{ border-bottom:none; }
  .pts-plus{ color:#43a047; font-weight:700; }
  .pts-minus{ color:#e53935; font-weight:700; }

  /* Quick links */
  .quick-link{
    display:flex; flex-direction:column; align-items:center; gap:6px;
    padding:14px 10px; background:#fff;
    border-radius:14px; text-decoration:none; color:#333;
    box-shadow:0 1px 8px rgba(0,0,0,.07); transition:.15s;
    font-size:.82rem; text-align:center;
  }
  .quick-link:hover{ background:#fff5f5; color:var(--brand); transform:translateY(-2px); }
  .quick-link .ql-icon{ font-size:1.5rem; }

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

  /* Redeem hint */
  .redeem-card{
    background:#e8f5e9; border-radius:14px; padding:16px 18px;
    display:flex; align-items:center; gap:14px; margin-bottom:16px;
  }
  .redeem-locked{ background:#fff8e1; }
</style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar px-3 py-2 d-flex align-items-center">
  <a class="navbar-brand fw-bold" href="/"><i class="bi bi-signpost-split-fill me-1"></i>ThaiRoadReport</a>
  <div class="ms-auto d-flex gap-2">
    <a href="/member/post_create.php" class="btn btn-sm" style="background:#fff;color:var(--brand);font-weight:600;">
      <i class="bi bi-plus-circle me-1"></i>รายงาน
    </a>
    <a href="/logout.php" class="nav-link"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</nav>

<div class="container py-3" style="max-width:680px;">

  <!-- Hero -->
  <div class="hero-card">
    <div style="font-size:.9rem; opacity:.85; margin-bottom:4px;">สวัสดี, <?= htmlspecialchars($user['username']) ?> 👋</div>
    <div class="hero-pts"><?= number_format($user['points']) ?> <span style="font-size:1.2rem;">แต้ม</span></div>
    <div class="hero-baht">≈ ฿<?= number_format($user['points'] * $pts_to_baht, 2) ?></div>
    <div class="rank-badge"><?= $cur_rank['label'] ?></div>

    <?php if ($cur_rank['next'] && $cur_rank['need']): ?>
      <?php
        $cur_pts   = (int)$user['points'];
        $need_pts  = (int)$cur_rank['need'];
        $progress  = min(100, round($cur_pts / $need_pts * 100));
      ?>
      <div class="rank-progress">
        <div class="progress">
          <div class="progress-bar" style="width:<?= $progress ?>%"></div>
        </div>
        <div class="rank-hint">
          <?= $cur_pts ?>/<?= $need_pts ?> แต้ม → ยศถัดไป <?= $rank_map[$cur_rank['next']]['label'] ?? '' ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- Stats -->
  <div class="row g-2 mb-3">
    <div class="col-4">
      <div class="stat-card">
        <div class="stat-num"><?= number_format($stats['total_posts'] ?? 0) ?></div>
        <div class="stat-label">โพสทั้งหมด</div>
      </div>
    </div>
    <div class="col-4">
      <div class="stat-card">
        <div class="stat-num"><?= number_format($stats['total_views'] ?? 0) ?></div>
        <div class="stat-label">ยอดวิว</div>
      </div>
    </div>
    <div class="col-4">
      <div class="stat-card">
        <div class="stat-num"><?= number_format($user['follower_count'] ?? 0) ?></div>
        <div class="stat-label">ผู้ติดตาม</div>
      </div>
    </div>
  </div>

  <!-- Redeem status -->
  <div class="redeem-card <?= $can_redeem ? '' : 'redeem-locked' ?>">
    <div style="font-size:1.8rem;"><?= $can_redeem ? '💰' : '🔒' ?></div>
    <div style="flex:1;">
      <?php if ($can_redeem): ?>
        <div class="fw-semibold" style="color:#2e7d32;">คุณสามารถแลกเงินได้แล้ว!</div>
        <div style="font-size:.83rem;color:#555;">แต้มของคุณมีมูลค่า ฿<?= number_format($user['points'] * $pts_to_baht, 2) ?></div>
      <?php else: ?>
        <div class="fw-semibold" style="color:#f57c00;">ยังแลกเงินไม่ได้</div>
        <div style="font-size:.82rem;color:#777;">
          ต้องการ <?= $redeem_min ?> แต้ม (มี <?= $user['points'] ?>)
          + <?= $follow_min ?> followers (มี <?= $user['follower_count'] ?? 0 ?>)
        </div>
      <?php endif; ?>
    </div>
    <?php if ($can_redeem): ?>
      <a href="/member/redeem.php" class="btn btn-sm" style="background:#2e7d32;color:#fff;border-radius:999px;">แลกเงิน</a>
    <?php endif; ?>
  </div>

  <!-- Quick links -->
  <div class="row g-2 mb-3">
    <div class="col-3">
      <a href="/member/post_create.php" class="quick-link">
        <span class="ql-icon">📍</span>รายงาน
      </a>
    </div>
    <div class="col-3">
      <a href="/member/history.php" class="quick-link">
        <span class="ql-icon">📋</span>ประวัติโพส
      </a>
    </div>
    <div class="col-3">
      <a href="/member/points.php" class="quick-link">
        <span class="ql-icon">⭐</span>แต้มทั้งหมด
      </a>
    </div>
    <div class="col-3">
      <a href="/member/verify.php" class="quick-link">
        <span class="ql-icon">✅</span>ยืนยันตัวตน
      </a>
    </div>
  </div>

  <!-- Latest posts -->
  <div class="section-card mb-3">
    <div class="section-header">
      <i class="bi bi-geo-alt-fill text-danger"></i>โพสล่าสุดของฉัน
      <a href="/member/history.php" class="ms-auto text-muted text-decoration-none" style="font-size:.8rem;font-weight:400;">ดูทั้งหมด →</a>
    </div>
    <?php if (empty($posts)): ?>
      <div class="text-center text-muted py-4" style="font-size:.9rem;">ยังไม่มีโพส</div>
    <?php endif; ?>
    <?php foreach ($posts as $p):
      $color = $pin_colors[$p['cat_slug']] ?? '#999';
      $is_expired = $p['expires_at'] && strtotime($p['expires_at']) < time();
    ?>
    <a class="post-row" href="/post_view.php?id=<?= $p['id'] ?>">
      <div class="post-dot" style="background:<?= $color ?>"></div>
      <div class="post-title">
        <?= $p['cat_icon'] ?> <?= htmlspecialchars($p['title']) ?>
        <?php if ($is_expired): ?>
          <span class="badge bg-warning text-dark" style="font-size:.65rem;">หมดอายุ</span>
        <?php endif; ?>
      </div>
      <div class="post-meta">
        <i class="bi bi-eye-fill"></i> <?= number_format($p['views']) ?>
        &nbsp;·&nbsp; <?= timeAgo($p['created_at']) ?>
      </div>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Points log -->
  <div class="section-card">
    <div class="section-header">
      <i class="bi bi-star-fill text-warning"></i>แต้มล่าสุด
      <a href="/member/points.php" class="ms-auto text-muted text-decoration-none" style="font-size:.8rem;font-weight:400;">ดูทั้งหมด →</a>
    </div>
    <?php if (empty($logs)): ?>
      <div class="text-center text-muted py-4" style="font-size:.9rem;">ยังไม่มีประวัติแต้ม</div>
    <?php endif; ?>
    <?php foreach ($logs as $l): ?>
    <div class="log-row">
      <span><?= $reason_labels[$l['reason']] ?? $l['reason'] ?></span>
      <span>
        <span class="<?= $l['points'] > 0 ? 'pts-plus' : 'pts-minus' ?>">
          <?= $l['points'] > 0 ? '+' : '' ?><?= $l['points'] ?>
        </span>
        <span class="text-muted ms-2" style="font-size:.75rem;"><?= timeAgo($l['created_at']) ?></span>
      </span>
    </div>
    <?php endforeach; ?>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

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
  <a href="/member/dashboard.php" class="bn-item active">
    <span class="bn-icon">👤</span>
    <span>โปรไฟล์</span>
  </a>
</nav>

</body>
</html>
