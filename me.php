<?php
/**
 * me.php · 个人中心：收藏 / 下载记录 / 我的投稿
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/card.php';

$me = qm_user();

if (!$me) {
    header('Location: auth.php?act=login');
    exit;
}

$pdo = qm_db();
$tab = (string)($_GET['tab'] ?? 'fav');
$tab = in_array($tab, ['fav', 'down', 'sub'], true) ? $tab : 'fav';

$rows = [];
$subs = [];

try {
    if ($tab === 'down') {
        $st = $pdo->prepare(
            'SELECT r.*, MAX(d.created_at) AS last_at
               FROM downloads d JOIN resources r ON r.id = d.resource_id
              WHERE d.user_id = ?
              GROUP BY r.id
              ORDER BY last_at DESC
              LIMIT 60'
        );
        $st->execute([(int)$me['id']]);
        $rows = $st->fetchAll();
    } elseif ($tab === 'fav') {
        $st = $pdo->prepare(
            'SELECT r.*, f.created_at AS last_at
               FROM favorites f JOIN resources r ON r.id = f.resource_id
              WHERE f.user_id = ?
              ORDER BY f.created_at DESC
              LIMIT 60'
        );
        $st->execute([(int)$me['id']]);
        $rows = $st->fetchAll();
    } else {
        $st = $pdo->prepare('SELECT * FROM submissions WHERE user_id = ? ORDER BY id DESC LIMIT 60');
        $st->execute([(int)$me['id']]);
        $subs = $st->fetchAll();
    }
} catch (Throwable $e) {
}

qm_head('我的 · 千墨知识库');
?>
<div class="wrap">

  <div class="glass" style="padding:22px;margin:26px 0 18px;display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <div class="logo" style="width:52px;height:52px;border-radius:16px;font-size:20px">
      <?= h(mb_substr((string)$me['username'], 0, 1, 'UTF-8')) ?>
    </div>
    <div style="flex:1;min-width:180px">
      <div style="font-size:19px;font-weight:800"><?= h((string)$me['username']) ?></div>
      <div class="muted small">
        <?= h((string)$me['email']) ?> ·
        加入于 <?= h(substr((string)$me['created_at'], 0, 10)) ?>
      </div>
    </div>
    <a class="btn sm" href="browse.php">去资源库</a>
    <a class="btn sm primary" href="submit.php">投稿</a>
  </div>

  <div class="wraply" style="margin-bottom:16px">
    <a class="pill <?= $tab === 'fav' ? 'on' : '' ?>" href="me.php?tab=fav">我的收藏</a>
    <a class="pill <?= $tab === 'down' ? 'on' : '' ?>" href="me.php?tab=down">下载记录</a>
    <a class="pill <?= $tab === 'sub' ? 'on' : '' ?>" href="me.php?tab=sub">我的投稿</a>
  </div>

  <?php if ($tab === 'sub'): ?>

    <div class="glass" style="padding:8px 16px">
      <?php if (!$subs): ?>
        <div class="empty">
          <div class="big">✍️</div>
          还没有投稿，去<a href="submit.php" style="color:var(--brand)">提交一个</a>
        </div>
      <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13.5px">
          <thead>
            <tr>
              <th style="text-align:left;padding:10px 8px;color:var(--muted);font-size:12px">标题</th>
              <th style="text-align:left;padding:10px 8px;color:var(--muted);font-size:12px">提交时间</th>
              <th style="text-align:left;padding:10px 8px;color:var(--muted);font-size:12px">状态</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($subs as $s): ?>
            <tr style="border-top:1px solid var(--line)">
              <td style="padding:11px 8px;font-weight:650"><?= h((string)$s['title']) ?></td>
              <td style="padding:11px 8px" class="muted small"><?= h(substr((string)$s['created_at'], 0, 16)) ?></td>
              <td style="padding:11px 8px">
                <?php if ((int)$s['status'] === 0): ?>
                  <span class="tag vip">待审</span>
                <?php elseif ((int)$s['status'] === 1): ?>
                  <span class="tag">已采纳</span>
                <?php else: ?>
                  <span class="muted">未通过</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

  <?php elseif ($rows): ?>
    <div class="cards">
      <?php foreach ($rows as $r) { qm_card($r); } ?>
    </div>
  <?php else: ?>
    <div class="glass empty">
      <div class="big"><?= $tab === 'fav' ? '☆' : '⬇' ?></div>
      <?= $tab === 'fav' ? '还没有收藏，去资源库逛逛' : '还没有下载记录' ?><br>
      <a href="browse.php" style="color:var(--brand)">去资源库</a>
    </div>
  <?php endif; ?>

</div>
<?php qm_foot(); ?>
