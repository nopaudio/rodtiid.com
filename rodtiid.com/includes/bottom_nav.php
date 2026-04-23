<?php
/**
 * includes/bottom_nav.php
 * Bottom navigation — 4 tabs: แผนที่ | ฟิด | + | คลังภาพ
 */
$current   = basename($_SERVER['PHP_SELF'], '.php');
$activeTab = match(true) {
    $current === 'index'   => 'map',
    $current === 'feed'    => 'feed',
    $current === 'gallery' => 'gallery',
    default                => '',
};
?>
<style>
/* ===== Bottom Nav ===== */
#bottom-nav {
  position: fixed;
  bottom: 0; left: 0; right: 0;
  height: 58px;
  background: #1a1a1a;
  display: flex;
  align-items: stretch;
  z-index: 2000;
  box-shadow: 0 -1px 0 rgba(255,255,255,.07), 0 -4px 20px rgba(0,0,0,.4);
  padding-bottom: env(safe-area-inset-bottom, 0px);
}

/* ปุ่มทั่วไป */
.bnav-item {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  text-decoration: none;
  color: #777;
  font-size: .62rem;
  font-family: 'Sarabun', sans-serif;
  font-weight: 500;
  transition: color .15s;
  position: relative;
  -webkit-tap-highlight-color: transparent;
  cursor: pointer;
}
.bnav-item i { font-size: 1.3rem; line-height: 1; }
.bnav-item:hover,
.bnav-item.active { color: #e53935; }
.bnav-item.active::after {
  content: '';
  position: absolute;
  top: 0; left: 22%; right: 22%;
  height: 2px;
  background: #e53935;
  border-radius: 0 0 3px 3px;
}

/* ปุ่ม + กลาง */
.bnav-center {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
}
.bnav-plus {
  width: 48px; height: 48px;
  border-radius: 50%;
  background: #e53935;
  color: #fff;
  font-size: 1.7rem;
  line-height: 1;
  display: flex; align-items: center; justify-content: center;
  text-decoration: none;
  box-shadow: 0 3px 14px rgba(229,57,53,.55);
  transition: transform .15s, background .15s, box-shadow .15s;
  margin-bottom: 6px;
  -webkit-tap-highlight-color: transparent;
}
.bnav-plus:hover, .bnav-plus:active {
  background: #c62828;
  transform: scale(1.1);
  box-shadow: 0 4px 18px rgba(229,57,53,.65);
}
</style>

<nav id="bottom-nav">

  <!-- แผนที่ -->
  <a href="/" class="bnav-item <?= $activeTab === 'map' ? 'active' : '' ?>">
    <i class="bi bi-map-fill"></i>
    <span>แผนที่</span>
  </a>

  <!-- ฟิด -->
  <a href="/feed.php" class="bnav-item <?= $activeTab === 'feed' ? 'active' : '' ?>">
    <i class="bi bi-newspaper"></i>
    <span>ฟิด</span>
  </a>

  <!-- + รายงาน (ปุ่มกลาง) -->
  <div class="bnav-center">
    <a href="/member/post_create.php" class="bnav-plus" title="รายงาน">
      <i class="bi bi-plus-lg"></i>
    </a>
  </div>

  <!-- คลังภาพ -->
  <a href="/gallery.php" class="bnav-item <?= $activeTab === 'gallery' ? 'active' : '' ?>">
    <i class="bi bi-images"></i>
    <span>คลังภาพ</span>
  </a>

  <!-- โปรไฟล์ / เข้าสู่ระบบ -->
  <?php if (isLoggedIn()): ?>
  <a href="/member/dashboard.php" class="bnav-item">
    <i class="bi bi-person-circle"></i>
    <span>โปรไฟล์</span>
  </a>
  <?php else: ?>
  <a href="/login.php" class="bnav-item">
    <i class="bi bi-person-circle"></i>
    <span>เข้าสู่ระบบ</span>
  </a>
  <?php endif; ?>

</nav>
