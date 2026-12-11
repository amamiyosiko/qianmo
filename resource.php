<?php
/**
 * resource.php · 资源详情
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/card.php';

$pdo = qm_db();
$me  = qm_user();
$id  = (int)($_GET['id'] ?? 0);

$r = null;
try {
    $st = $pdo->prepare('SELECT * FROM resources WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $r = $st->fetch();
} catch (Throwable $e) {
    $r = null;
}

if (!$r) {
    qm_head('资源不存在 · 千墨知识库');
    ?>
    <div class="wrap">
      <div class="glass empty" style="margin-top:60px">
        <div class="big">🫥</div>
        这条资源不存在，可能已经被删掉了<br>
        <a href="browse.php" style="color:var(--brand)">返回资源库</a>
      </div>
    </div>
    <?php
    qm_foot();
    exit;
}

/* 浏览数：一个会话里同一资源只记一次 */
if (empty($_SESSION['seen'][$id])) {
    try {
        $pdo->prepare('UPDATE resources SET views = views + 1 WHERE id = ?')->execute([$id]);
        $_SESSION['seen'][$id] = 1;
    } catch (Throwable $e) {
    }
}

$tags = [];
try {
    $st = $pdo->prepare(
        'SELECT t.name FROM tags t JOIN resource_tags rt ON rt.tag_id = t.id
          WHERE rt.resource_id = ? ORDER BY t.name'
    );
    $st->execute([$id]);
    $tags = $st->fetchAll();
} catch (Throwable $e) {
}

$related = [];
try {
    $st = $pdo->prepare(
        'SELECT * FROM resources WHERE category = ? AND id <> ?
          ORDER BY (views + downloads * 3) DESC, id DESC LIMIT 4'
    );
    $st->execute([(string)$r['category'], $id]);
    $related = $st->fetchAll();
} catch (Throwable $e) {
}

$isFav = false;
if ($me) {
    try {
        $st = $pdo->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND resource_id = ? LIMIT 1');
        $st->execute([(int)$me['id'], $id]);
        $isFav = (bool)$st->fetch();
    } catch (Throwable $e) {
    }
}

$hue = qm_hue($id);

qm_head($r['keyword'] . ' · 千墨知识库', (string)($r['summary'] ?? ''));
?>
<div class="wrap">

  <div style="padding:18px 0 6px" class="small muted">
    <a href="browse.php">资源库</a> /
    <a href="browse.php?cat=<?= urlencode((string)$r['category']) ?>"><?= h((string)$r['category']) ?></a>
    / <?= h((string)$r['keyword']) ?>
  </div>

  <div class="detail-grid" style="margin-top:10px">

    <div>
      <div class="detail-cover" style="--h:<?= $hue ?>">
        <span class="type"><?= h((string)($r['type'] ?? 'PPT')) ?></span>
      </div>

      <div style="margin-top:18px">
        <h1 style="margin:0 0 10px;font-size:26px;font-weight:800;letter-spacing:-.3px">
          <?= h((string)$r['keyword']) ?>
          <?php if (!empty($r['is_vip'])): ?><span class="tag vip" style="vertical-align:middle">会员</span><?php endif; ?>
        </h1>

        <div class="wraply" style="margin-bottom:14px">
          <span class="tag"><?= h((string)$r['category']) ?></span>
          <?php foreach ($tags as $t): ?>
            <a class="tag" style="background:transparent;border:1px solid var(--line);color:var(--muted)"
               href="browse.php?tag=<?= urlencode((string)$t['name']) ?>">#<?= h((string)$t['name']) ?></a>
          <?php endforeach; ?>
        </div>

        <?php if (trim((string)($r['summary'] ?? '')) !== ''): ?>
          <p style="margin:0 0 18px;color:var(--muted);font-size:14.5px;line-height:1.8">
            <?= nl2br(h((string)$r['summary'])) ?>
          </p>
        <?php endif; ?>

        <div class="muted small">
          <?= (int)$r['views'] ?> 次浏览 · <?= (int)$r['downloads'] ?> 次下载
        </div>
      </div>
    </div>

    <aside>
      <?php if ($me): ?>
        <div class="dl-box">
          <div class="muted small">网盘地址</div>
          <div style="font-size:13px;word-break:break-all;margin:6px 0 10px"><?= h((string)$r['url']) ?></div>
          <?php if (trim((string)$r['code']) !== ''): ?>
            <div class="muted small">提取码</div>
            <div class="code"><?= h((string)$r['code']) ?></div>
          <?php endif; ?>
          <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin-top:6px">
            <a class="btn primary" href="go.php?id=<?= $id ?>" target="_blank" rel="noopener">打开网盘</a>
            <button class="btn" data-copy="<?= h((string)$r['url']) ?>">复制链接</button>
            <?php if (trim((string)$r['code']) !== ''): ?>
              <button class="btn" data-copy="<?= h((string)$r['code']) ?>">复制提取码</button>
            <?php endif; ?>
          </div>
        </div>

        <div style="margin-top:12px">
          <button class="btn block <?= $isFav ? 'primary' : '' ?>" data-fav="<?= $id ?>">
            <?= $isFav ? '★ 已收藏' : '☆ 收藏' ?>
          </button>
        </div>
      <?php else: ?>
        <div class="dl-box locked">
          <div style="font-size:30px;margin-bottom:6px">🔒</div>
          <div style="color:var(--ink);font-weight:700;margin-bottom:4px">登录后查看网盘地址</div>
          <div class="small">注册免费，还能收藏、保存下载记录、投稿</div>
          <div style="display:flex;gap:8px;justify-content:center;margin-top:14px">
            <a class="btn primary" href="auth.php?act=login">登录</a>
            <a class="btn" href="auth.php?act=register">注册</a>
          </div>
        </div>
      <?php endif; ?>

      <div class="glass" style="padding:14px;margin-top:14px;font-size:12.5px;color:var(--muted);line-height:1.8">
        资源整理自网络，仅供学习交流。下载后请自行确认版权，不要商用。
      </div>
    </aside>
  </div>

  <?php if ($related): ?>
    <section>
      <div class="sec-head">
        <div><h2>同类资源</h2><div class="sub"><?= h((string)$r['category']) ?></div></div>
        <a href="browse.php?cat=<?= urlencode((string)$r['category']) ?>">查看全部 →</a>
      </div>
      <div class="cards">
        <?php foreach ($related as $rr) { qm_card($rr); } ?>
      </div>
    </section>
  <?php endif; ?>

</div>
<?php qm_foot(); ?>
