<?php
/**
 * inc/card.php · 资源卡片
 */

declare(strict_types=1);

function qm_card(array $r): void
{
    $id  = (int)$r['id'];
    $hue = qm_hue($id);
    ?>
<a class="glass res" href="resource.php?id=<?= $id ?>">
  <div class="thumb" style="--h:<?= $hue ?>">
    <span class="type"><?= h((string)($r['type'] ?? 'PPT')) ?></span>
    <?php if (!empty($r['is_vip'])): ?><span class="vip">会员</span><?php endif; ?>
  </div>
  <div class="body">
    <h3 class="kw"><?= h((string)$r['keyword']) ?></h3>
    <div class="meta">
      <span class="tag"><?= h((string)$r['category']) ?></span>
      <?php if (!empty($r['code']) && qm_user()): ?>
        <span>提取码 <?= h((string)$r['code']) ?></span>
      <?php endif; ?>
    </div>
    <div class="foot">
      <div class="stat">
        <span><?= (int)($r['views'] ?? 0) ?> 浏览</span>
        <span><?= (int)($r['downloads'] ?? 0) ?> 下载</span>
      </div>
    </div>
  </div>
</a>
    <?php
}
