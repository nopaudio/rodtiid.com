<?php
/**
 * sitemap.php — rodtiid.com
 * Dynamic XML Sitemap — Google ใช้ไฟล์นี้ index เว็บ
 * เพิ่มใน Google Search Console: https://rodtiid.com/sitemap.php
 */
require_once 'includes/db.php';

header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex');

// ดึง post ล่าสุด 500 รายการ (active เท่านั้น)
try {
    $posts = $pdo->query("
        SELECT id, created_at, updated_at
        FROM posts
        WHERE status = 'active'
          AND (expires_at IS NULL OR expires_at > NOW())
        ORDER BY created_at DESC
        LIMIT 500
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $posts = [];
}

$today = date('Y-m-d');
echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">

  <!-- หน้าหลัก — priority สูงสุด -->
  <url>
    <loc>https://rodtiid.com/</loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>always</changefreq>
    <priority>1.0</priority>
  </url>

  <!-- ฟีด -->
  <url>
    <loc>https://rodtiid.com/feed.php</loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>always</changefreq>
    <priority>0.9</priority>
  </url>

  <!-- ฟีดแยก category -->
  <?php
  $cats = ['traffic','accident','roadwork','flood'];
  foreach ($cats as $slug):
  ?>
  <url>
    <loc>https://rodtiid.com/feed.php?cat=<?= $slug ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>always</changefreq>
    <priority>0.8</priority>
  </url>
  <?php endforeach; ?>

  <!-- หน้าสมัครสมาชิก / login -->
  <url>
    <loc>https://rodtiid.com/register.php</loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.5</priority>
  </url>

  <!-- โพสล่าสุด -->
  <?php foreach ($posts as $p): ?>
  <url>
    <loc>https://rodtiid.com/post_view.php?id=<?= (int)$p['id'] ?></loc>
    <lastmod><?= date('Y-m-d', strtotime($p['updated_at'] ?? $p['created_at'])) ?></lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.7</priority>
  </url>
  <?php endforeach; ?>

</urlset>
