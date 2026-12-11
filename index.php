<?php
/**
 * index.php · 首页
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/card.php';

$pdo = qm_db();
$me  = qm_user();

$cats = [];
$new  = [];
$hot  = [];
$total = 0;

try {
    $total = (int)$pdo->query('SELECT COUNT(*) FROM resources')->fetchColumn();

    $cats = $pdo->query(
        'SELECT category, COUNT(*) AS n FROM resources GROUP BY category ORDER BY n DESC LIMIT 8'
    )->fetchAll();

    $new = $pdo->query(
        'SELECT * FROM resources ORDER BY id DESC LIMIT 8'
    )->fetchAll();

    $hot = $pdo->query(
        'SELECT * FROM resources ORDER BY (views + downloads * 3) DESC, id DESC LIMIT 4'
    )->fetchAll();
} catch (Throwable $e) {
    // 未升级时兜底
}

qm_head('千墨知识库 · PPT 模板与设计资源', '整理好的 PPT 模板、简历、答辩素材，搜索即取。', 'home');
?>
<div class="wrap">

  <section class="hero">
    <h1>把散落的模板，<br>整理成<em>随手可用</em>的样子</h1>

    <form class="searchbar" action="browse.php" method="get" style="margin-top:26px">
      <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
      <input type="search" name="q" placeholder="搜关键词，比如：答辩、国潮、简历" autocomplete="off">
      <button class="go" type="submit">搜索</button>
    </form>

    <div class="quick">
      <?php foreach (array_slice($cats, 0, 5) as $c): ?>
        <a class="pill" href="browse.php?cat=<?= urlencode((string)$c['category']) ?>">
          <?= h((string)$c['category']) ?><small><?= (int)$c['n'] ?></small>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($hot): ?>
  <section>
    <div class="sec-head">
      <div>
        <h2>最近热门</h2>
        <div class="sub">按浏览和下载算出来的</div>
      </div>
      <a href="browse.php?sort=hot">查看全部 →</a>
    </div>
    <div class="cards">
      <?php foreach ($hot as $r) { qm_card($r); } ?>
    </div>
  </section>
  <?php endif; ?>

  <section>
    <div class="sec-head">
      <div>
        <h2>最新上架</h2>
        <div class="sub">持续更新中</div>
      </div>
      <a href="browse.php">进入资源库 →</a>
    </div>

    <?php if ($new): ?>
      <div class="cards">
        <?php foreach ($new as $r) { qm_card($r); } ?>
      </div>
    <?php else: ?>
      <div class="glass empty">
        <div class="big">🗂</div>
        还没有资源，先去<a href="admin.php">后台</a>添加几条
      </div>
    <?php endif; ?>
  </section>

  <?php if (!$me): ?>
  <section style="margin-top:46px">
    <div class="glass" style="padding:28px;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
      <div style="flex:1;min-width:240px">
        <h2 style="margin:0 0 6px;font-size:20px;font-weight:800">登录后可直接拿链接</h2>
        <p class="muted small" style="margin:0">游客能浏览全部目录，注册后可以看到网盘地址和提取码，还能收藏。</p>
      </div>
      <a class="btn primary" href="auth.php?act=register">免费注册</a>
      <a class="btn" href="auth.php?act=login">已有账号</a>
    </div>
  </section>
  <?php endif; ?>

</div>
<?php qm_foot(); ?>
