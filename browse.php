<?php
/**
 * browse.php · 资源库：搜索、分类、标签、排序、分页
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/card.php';

$pdo  = qm_db();
$me   = qm_user();

$q    = trim((string)($_GET['q'] ?? ''));
$cat  = trim((string)($_GET['cat'] ?? ''));
$tag  = trim((string)($_GET['tag'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'new');
$sort = in_array($sort, ['new', 'hot'], true) ? $sort : 'new';
$page = max(1, (int)($_GET['page'] ?? 1));
$size = 12;

$where = [];
$args  = [];

if ($q !== '') {
    [$sq, $sa] = qm_search_parts($q);
    if ($sq) {
        $where[] = implode(' AND ', $sq);
        foreach ($sa as $a) {
            $args[] = $a;
        }
    }
}
if ($cat !== '') {
    $where[] = 'category = ?';
    $args[] = $cat;
}
if ($tag !== '') {
    $where[] = 'id IN (SELECT rt.resource_id FROM resource_tags rt
                        JOIN tags t ON t.id = rt.tag_id WHERE t.name = ?)';
    $args[] = $tag;
}

$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
$orderSql = $sort === 'hot'
    ? ' ORDER BY (views + downloads * 3) DESC, id DESC'
    : ' ORDER BY id DESC';

$total = 0;
$rows  = [];
$cats  = [];
$tags  = [];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM resources' . $whereSql);
    $st->execute($args);
    $total = (int)$st->fetchColumn();

    $offset = ($page - 1) * $size;
    $st = $pdo->prepare('SELECT * FROM resources' . $whereSql . $orderSql . ' LIMIT ? OFFSET ?');
    $i = 1;
    foreach ($args as $a) {
        $st->bindValue($i++, $a, PDO::PARAM_STR);
    }
    $st->bindValue($i++, $size, PDO::PARAM_INT);
    $st->bindValue($i++, $offset, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll();

    $cats = $pdo->query(
        'SELECT category, COUNT(*) AS n FROM resources GROUP BY category ORDER BY n DESC'
    )->fetchAll();

    $tags = $pdo->query(
        'SELECT t.name, COUNT(*) AS n FROM tags t
           JOIN resource_tags rt ON rt.tag_id = t.id
          GROUP BY t.id ORDER BY n DESC LIMIT 14'
    )->fetchAll();
} catch (Throwable $e) {
    $total = 0;
}

$pageCount = max(1, (int)ceil($total / $size));

function qm_link(array $over): string
{
    $base = [
        'q'    => (string)($_GET['q'] ?? ''),
        'cat'  => (string)($_GET['cat'] ?? ''),
        'tag'  => (string)($_GET['tag'] ?? ''),
        'sort' => (string)($_GET['sort'] ?? 'new'),
        'page' => (string)($_GET['page'] ?? '1'),
    ];
    $p = array_merge($base, $over);
    $p = array_filter($p, static function ($v) { return $v !== '' && $v !== null; });
    return 'browse.php?' . http_build_query($p);
}

qm_head('资源库 · 千墨知识库', '按分类和标签浏览全部 PPT、简历与设计资源。', 'browse');
?>
<div class="wrap">

  <section style="padding:30px 0 8px">
    <h1 style="margin:0 0 14px;font-size:26px;font-weight:800;letter-spacing:-.3px">资源库</h1>
    <form class="searchbar" action="browse.php" method="get">
      <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
      <input type="search" name="q" value="<?= h($q) ?>" placeholder="搜关键词、分类、说明" autocomplete="off">
      <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?= h($cat) ?>"><?php endif; ?>
      <button class="go" type="submit">搜索</button>
    </form>
  </section>

  <div class="wraply" style="margin:14px 0 4px">
    <a class="pill <?= $cat === '' ? 'on' : '' ?>" href="<?= h(qm_link(['cat' => '', 'page' => '1'])) ?>">全部</a>
    <?php foreach ($cats as $c): ?>
      <a class="pill <?= $cat === (string)$c['category'] ? 'on' : '' ?>"
         href="<?= h(qm_link(['cat' => (string)$c['category'], 'page' => '1'])) ?>">
        <?= h((string)$c['category']) ?><small><?= (int)$c['n'] ?></small>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($tags): ?>
  <div class="wraply" style="margin:6px 0 10px">
    <?php foreach ($tags as $t): ?>
      <a class="pill <?= $tag === (string)$t['name'] ? 'on' : '' ?>"
         style="height:27px;font-size:12.5px;padding:0 11px"
         href="<?= h(qm_link(['tag' => $tag === (string)$t['name'] ? '' : (string)$t['name'], 'page' => '1'])) ?>">
        #<?= h((string)$t['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="between" style="margin:16px 0 12px">
    <div class="muted small">
      共 <?= $total ?> 条
      <?php if ($q !== ''): ?> · 搜索 “<?= h($q) ?>”<?php endif; ?>
      <?php if ($cat !== ''): ?> · <?= h($cat) ?><?php endif; ?>
      <?php if ($tag !== ''): ?> · #<?= h($tag) ?><?php endif; ?>
    </div>
    <div class="wraply">
      <a class="pill <?= $sort === 'new' ? 'on' : '' ?>" style="height:28px;font-size:12.5px"
         href="<?= h(qm_link(['sort' => 'new', 'page' => '1'])) ?>">最新</a>
      <a class="pill <?= $sort === 'hot' ? 'on' : '' ?>" style="height:28px;font-size:12.5px"
         href="<?= h(qm_link(['sort' => 'hot', 'page' => '1'])) ?>">最热</a>
    </div>
  </div>

  <?php if ($rows): ?>
    <div class="cards">
      <?php foreach ($rows as $r) { qm_card($r); } ?>
    </div>
  <?php else: ?>
    <div class="glass empty">
      <div class="big">🔍</div>
      没有找到匹配的资源，换个词试试
    </div>
  <?php endif; ?>

  <?php if ($pageCount > 1): ?>
    <div class="pager">
      <a class="<?= $page <= 1 ? 'disabled' : '' ?>" href="<?= h(qm_link(['page' => (string)max(1, $page - 1)])) ?>">上一页</a>
      <?php
      $start = max(1, $page - 2);
      $end   = min($pageCount, $page + 2);
      for ($i = $start; $i <= $end; $i++):
      ?>
        <a class="<?= $i === $page ? 'on' : '' ?>" href="<?= h(qm_link(['page' => (string)$i])) ?>"><?= $i ?></a>
      <?php endfor; ?>
      <a class="<?= $page >= $pageCount ? 'disabled' : '' ?>" href="<?= h(qm_link(['page' => (string)min($pageCount, $page + 1)])) ?>">下一页</a>
    </div>
  <?php endif; ?>

</div>
<?php qm_foot(); ?>
