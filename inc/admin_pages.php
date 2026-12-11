<?php
/**
 * inc/admin_pages.php · 后台各页面
 * 在 admin.php 的 <main> 里被 require，可直接用 $pdo / $p / $old / $CFG / $counts
 */

/* ============================================================
   概览
   ============================================================ */
if ($p === 'dash'):
    $daily = [];
    for ($i = 13; $i >= 0; $i--) {
        $daily[date('Y-m-d', strtotime('-' . $i . ' day'))] = 0;
    }
    try {
        $rows = $pdo->query(
            "SELECT DATE(created_at) d, COUNT(*) c FROM downloads
              WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
              GROUP BY d"
        )->fetchAll();
        foreach ($rows as $r) {
            if (isset($daily[(string)$r['d']])) {
                $daily[(string)$r['d']] = (int)$r['c'];
            }
        }
    } catch (Throwable $e) {
    }

    $maxDay = max(1, max($daily));
    $barW   = 600 / max(1, count($daily));

    $cats = [];
    try {
        $cats = $pdo->query(
            'SELECT category, COUNT(*) n FROM resources GROUP BY category ORDER BY n DESC LIMIT 7'
        )->fetchAll();
    } catch (Throwable $e) {
    }
    $catTotal = 0;
    foreach ($cats as $c) {
        $catTotal += (int)$c['n'];
    }

    $recent = [];
    try {
        $recent = $pdo->query('SELECT * FROM resources ORDER BY id DESC LIMIT 6')->fetchAll();
    } catch (Throwable $e) {
    }

    $palette = ['#5b5bf5', '#8b5cf6', '#22d3ee', '#14b8a6', '#f59e0b', '#ef4444', '#ec4899'];
    $circ    = 2 * M_PI * 56;
    ?>
    <div class="topbar">
      <h1>概览</h1>
      <a class="btn primary" href="admin.php?p=edit">＋ 新增资源</a>
    </div>

    <div class="grid4">
      <div class="glass stat">
        <div class="k">资源总数</div>
        <div class="v"><?= (int)$counts['resources'] ?></div>
        <div class="d">公众号关键词同步</div>
      </div>
      <div class="glass stat">
        <div class="k">注册用户</div>
        <div class="v"><?= (int)$counts['users'] ?></div>
        <div class="d">网站账号</div>
      </div>
      <div class="glass stat">
        <div class="k">下载次数</div>
        <div class="v"><?= (int)$counts['downloads'] ?></div>
        <div class="d">经 go.php 统计</div>
      </div>
      <div class="glass stat">
        <div class="k">搜索消息</div>
        <div class="v"><?= (int)$counts['queries'] ?></div>
        <div class="d">公众号关键词请求</div>
      </div>
    </div>

    <div class="charts">
      <div class="glass panel">
        <h3>近 14 天下载</h3>
        <?php if (array_sum($daily) === 0): ?>
          <div class="chart-empty">还没有下载数据，等用户开始用就会出现</div>
        <?php else: ?>
          <svg viewBox="0 0 600 170" style="width:100%;height:auto;overflow:visible">
            <defs>
              <linearGradient id="gbar" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#8b5cf6"/>
                <stop offset="100%" stop-color="#5b5bf5" stop-opacity=".55"/>
              </linearGradient>
            </defs>
            <?php
            $i = 0;
            foreach ($daily as $d => $c):
                $hgt = (int)round(($c / $maxDay) * 120);
                $x   = $i * $barW + 8;
                $y   = 140 - $hgt;
            ?>
              <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= max(3, $barW - 16) ?>" height="<?= max(2, $hgt) ?>"
                    rx="6" fill="url(#gbar)" opacity="<?= $c > 0 ? '1' : '.25' ?>"></rect>
            <?php $i++; endforeach; ?>
            <line x1="0" y1="140" x2="600" y2="140" stroke="rgba(127,127,127,.25)"/>
          </svg>
          <div class="muted small" style="display:flex;justify-content:space-between;margin-top:6px">
            <span><?= h((string)array_key_first($daily)) ?></span>
            <span>今天</span>
          </div>
        <?php endif; ?>
      </div>

      <div class="glass panel">
        <h3>分类占比</h3>
        <?php if ($catTotal === 0): ?>
          <div class="chart-empty">还没有资源</div>
        <?php else: ?>
          <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
            <svg viewBox="0 0 140 140" style="width:140px;height:140px;flex:0 0 auto">
              <circle cx="70" cy="70" r="56" fill="none" stroke="rgba(127,127,127,.14)" stroke-width="16"/>
              <?php
              $off = 0;
              foreach ($cats as $idx => $c):
                  $len = ((int)$c['n'] / $catTotal) * $circ;
                  $col = $palette[$idx % count($palette)];
              ?>
                <circle cx="70" cy="70" r="56" fill="none" stroke="<?= h($col) ?>" stroke-width="16"
                        stroke-dasharray="<?= round($len, 2) ?> <?= round($circ, 2) ?>"
                        stroke-dashoffset="<?= round(-$off, 2) ?>"
                        transform="rotate(-90 70 70)" stroke-linecap="butt"></circle>
              <?php
                  $off += $len;
              endforeach;
              ?>
            </svg>
            <div class="legend" style="flex:1;min-width:140px">
              <?php foreach ($cats as $idx => $c): ?>
                <div class="r">
                  <span><i style="background:<?= h($palette[$idx % count($palette)]) ?>"></i><?= h((string)$c['category']) ?></span>
                  <b><?= (int)$c['n'] ?></b>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="glass panel" style="margin-top:14px">
      <div class="between" style="margin-bottom:12px">
        <h3 style="margin:0">最近添加</h3>
        <a class="small" style="color:var(--brand)" href="admin.php?p=resources">全部资源 →</a>
      </div>
      <?php if (!$recent): ?>
        <div class="chart-empty">还没有资源</div>
      <?php else: ?>
        <div class="tbl-wrap">
          <table>
            <thead><tr><th>关键词</th><th>分类</th><th>浏览</th><th>下载</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
              <tr>
                <td class="kw"><?= h((string)$r['keyword']) ?></td>
                <td><span class="tag"><?= h((string)$r['category']) ?></span></td>
                <td><?= (int)$r['views'] ?></td>
                <td><?= (int)$r['downloads'] ?></td>
                <td><a href="admin.php?p=edit&id=<?= (int)$r['id'] ?>">编辑</a></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

<?php
/* ============================================================
   资源列表
   ============================================================ */
elseif ($p === 'resources'):
    $rq   = trim((string)($_GET['q'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per  = 20;
    $off  = ($page - 1) * $per;

    $where = '';
    $args  = [];
    if ($rq !== '') {
        [$sq, $sa] = qm_search_parts($rq);
        if ($sq) {
            $where = ' WHERE ' . implode(' AND ', $sq);
            $args  = $sa;
        }
    }

    $total = 0;
    $rows  = [];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM resources' . $where);
        $st->execute($args);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare('SELECT * FROM resources' . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?');
        $i = 1;
        foreach ($args as $a) {
            $st->bindValue($i++, $a, PDO::PARAM_STR);
        }
        $st->bindValue($i++, $per, PDO::PARAM_INT);
        $st->bindValue($i++, $off, PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
    }

    $pages = max(1, (int)ceil($total / $per));

    // 当前页的标签，一次查出来
    $tagMap = [];
    if ($rows) {
        try {
            $ids = [];
            foreach ($rows as $r) {
                $ids[] = (int)$r['id'];
            }
            $rs = $pdo->query(
                'SELECT rt.resource_id, t.name
                   FROM resource_tags rt JOIN tags t ON t.id = rt.tag_id
                  WHERE rt.resource_id IN (' . implode(',', $ids) . ')
                  ORDER BY t.name'
            )->fetchAll();
            foreach ($rs as $x) {
                $tagMap[(int)$x['resource_id']][] = (string)$x['name'];
            }
        } catch (Throwable $e) {
        }
    }
    $catOpts = [];
    try {
        $catOpts = array_column($pdo->query('SELECT name FROM categories ORDER BY sort, id')->fetchAll(), 'name');
    } catch (Throwable $e) {
    }
    ?>
    <div class="topbar">
      <h1>资源</h1>
      <form method="get" action="admin.php" class="flex" style="gap:8px">
        <input type="hidden" name="p" value="resources">
        <input type="text" name="q" value="<?= h($rq) ?>" placeholder="搜索关键词或分类"
               style="height:38px;border:1px solid var(--line);border-radius:10px;background:var(--card-strong);padding:0 12px">
        <button class="btn sm" type="submit">搜索</button>
      </form>
      <form method="post" action="admin.php" onsubmit="return confirm('从 data.csv 导入？同名关键词会被覆盖')">
        <input type="hidden" name="act" value="import">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <button class="btn sm" type="submit">导入 CSV</button>
      </form>
      <a class="btn sm primary" href="admin.php?p=edit">＋ 新增</a>
    </div>

    <form id="batchForm" method="post" action="admin.php"
          style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:0 2px 12px">
      <input type="hidden" name="act" value="batch">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <span class="muted small">批量操作</span>
      <select name="op" style="height:34px;border:1px solid var(--line);border-radius:9px;
              background:var(--card-strong);padding:0 10px;font-size:13px">
        <option value="category">改分类</option>
        <option value="delete">删除</option>
      </select>
      <select name="category" style="height:34px;border:1px solid var(--line);border-radius:9px;
              background:var(--card-strong);padding:0 10px;font-size:13px">
        <?php foreach ($catOpts as $co): ?>
          <option value="<?= h($co) ?>"><?= h($co) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn sm" type="submit"
              onclick="return confirm('对选中的资源执行这个操作？')">执行</button>
      <span class="muted small" style="margin-left:4px">先勾选左侧复选框</span>
    </form>

    <div class="glass panel">
      <div class="tbl-wrap">
        <table>
          <thead>
            <tr><th style="width:34px"><input type="checkbox" id="checkAll" title="全选"></th><th>ID</th><th>关键词</th><th>分类</th><th>类型</th><th>标签</th><th>浏览</th><th>下载</th><th style="width:120px">操作</th></tr>
          </thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="9"><div class="chart-empty">没有资源</div></td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" form="batchForm"></td>
              <td><?= (int)$r['id'] ?></td>
              <td class="kw"><?= h((string)$r['keyword']) ?></td>
              <td><span class="tag"><?= h((string)$r['category']) ?></span></td>
              <td><?= h((string)($r['type'] ?? 'PPT')) ?></td>
              <td>
                <?php foreach (($tagMap[(int)$r['id']] ?? []) as $tg): ?>
                  <span class="tag" style="background:rgba(20,184,166,.12);color:#0f766e"><?= h($tg) ?></span>
                <?php endforeach; ?>
              </td>
              <td><?= (int)$r['views'] ?></td>
              <td><?= (int)$r['downloads'] ?></td>
              <td>
                <a href="admin.php?p=edit&id=<?= (int)$r['id'] ?>">编辑</a>
                <form method="post" action="admin.php" style="display:inline"
                      onsubmit="return confirm('确定删除这条资源？')">
                  <input type="hidden" name="act" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <button type="submit" style="border:0;background:none;color:#ef4444;cursor:pointer;
                    font-size:13px;padding:0 0 0 8px;font-family:inherit">删除</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <script>
      (function () {
        var all = document.getElementById('checkAll');
        if (!all) { return; }
        all.addEventListener('change', function () {
          var boxes = document.querySelectorAll('input[name="ids[]"]');
          for (var i = 0; i < boxes.length; i++) { boxes[i].checked = all.checked; }
        });
      })();
      </script>

      <?php if ($pages > 1): ?>
        <div class="pager">
          <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a class="<?= $i === $page ? 'on' : '' ?>"
               href="admin.php?p=resources&q=<?= urlencode($rq) ?>&page=<?= $i ?>"><?= $i ?></a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
      <div class="muted small center" style="padding-top:12px">共 <?= $total ?> 条</div>
    </div>

<?php
/* ============================================================
   新增 / 编辑资源
   ============================================================ */
elseif ($p === 'edit'):
    $rid = (int)($_GET['id'] ?? 0);
    $row = null;

    if ($rid > 0) {
        try {
            $st = $pdo->prepare('SELECT * FROM resources WHERE id = ? LIMIT 1');
            $st->execute([$rid]);
            $row = $st->fetch();
        } catch (Throwable $e) {
        }
        if (!$row) {
            echo '<div class="alert err">记录不存在</div>';
            return;
        }
    }

    $val = function (string $key, string $def = '') use ($old, $row): string {
        if (is_array($old) && array_key_exists($key, $old)) {
            return (string)$old[$key];
        }
        if (is_array($row) && array_key_exists($key, $row)) {
            return (string)$row[$key];
        }
        return $def;
    };

    $tagStr = '';
    if ($rid > 0) {
        try {
            $st = $pdo->prepare(
                'SELECT t.name FROM tags t JOIN resource_tags rt ON rt.tag_id = t.id
                  WHERE rt.resource_id = ? ORDER BY t.name'
            );
            $st->execute([$rid]);
            $tagStr = implode(', ', array_column($st->fetchAll(), 'name'));
        } catch (Throwable $e) {
        }
    }
    if (is_array($old) && isset($old['tags'])) {
        $tagStr = (string)$old['tags'];
    }

    // 分类 / 类型 的选项
    $catNames  = [];
    $typeNames = [];
    try {
        $catNames  = array_column($pdo->query('SELECT name FROM categories ORDER BY sort, id')->fetchAll(), 'name');
        $typeNames = array_column($pdo->query('SELECT name FROM types ORDER BY sort, id')->fetchAll(), 'name');
    } catch (Throwable $e) {
    }
    if (!$catNames) {
        try {
            $catNames = array_column(
                $pdo->query('SELECT DISTINCT category AS name FROM resources ORDER BY name')->fetchAll(),
                'name'
            );
        } catch (Throwable $e) {
        }
    }
    if (!$typeNames) {
        $typeNames = ['PPT', 'Word', 'Excel', '简历', '答辩', '素材', '其他'];
    }

    $curCat  = $val('category');
    $curType = $val('type', 'PPT');
    if ($curCat !== '' && !in_array($curCat, $catNames, true)) {
        $catNames[] = $curCat;
    }
    if ($curType !== '' && !in_array($curType, $typeNames, true)) {
        $typeNames[] = $curType;
    }
    ?>
    <div class="topbar">
      <h1><?= $rid > 0 ? '编辑资源' : '新增资源' ?></h1>
      <a class="btn sm" href="admin.php?p=resources">返回列表</a>
    </div>

    <form class="glass panel" method="post" action="admin.php" style="max-width:720px">
      <input type="hidden" name="act" value="save">
      <input type="hidden" name="id" value="<?= $rid ?>">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">

      <div class="field">
        <label>关键词 <span style="color:#ef4444">*</span></label>
        <input type="text" name="keyword" required maxlength="60" value="<?= h($val('keyword')) ?>"
               placeholder="用户在公众号里发的词，也是站点标题">
        <div class="hint">唯一，不能重复。建议和推文末尾写的词一致。</div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
        <div class="field">
          <label>分类</label>
          <select name="category">
            <option value="">自动归类</option>
            <?php foreach ($catNames as $c): ?>
              <option value="<?= h($c) ?>" <?= $curCat === $c ? 'selected' : '' ?>><?= h($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>类型</label>
          <select name="type">
            <?php foreach ($typeNames as $t): ?>
              <option value="<?= h($t) ?>" <?= $curType === $t ? 'selected' : '' ?>><?= h($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="hint" style="margin:-6px 0 14px">
        分类和类型在 <a href="admin.php?p=taxonomy" style="color:var(--brand)">后台 → 分类</a> 里维护
      </div>

      <div class="field">
        <label>网盘链接 <span style="color:#ef4444">*</span></label>
        <input type="url" name="url" required value="<?= h($val('url')) ?>" placeholder="https://pan.baidu.com/s/...">
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
        <div class="field">
          <label>提取码</label>
          <input type="text" name="code" maxlength="16" value="<?= h($val('code')) ?>" placeholder="如 jEp1">
        </div>
        <div class="field">
          <label>会员专属</label>
          <select name="is_vip">
            <option value="0" <?= (int)$val('is_vip', '0') === 0 ? 'selected' : '' ?>>否（所有人可看）</option>
            <option value="1" <?= (int)$val('is_vip', '0') === 1 ? 'selected' : '' ?>>是（标记会员）</option>
          </select>
        </div>
      </div>

      <div class="field">
        <label>标签</label>
        <input type="text" name="tags" value="<?= h($tagStr) ?>" placeholder="国潮, 蓝色, 答辩">
        <div class="hint">用逗号或空格分隔，会自动建标签，用于筛选</div>
      </div>

      <div class="field">
        <label>简介</label>
        <textarea name="summary" placeholder="一两句话说明这份资源适合什么场景"><?= h($val('summary')) ?></textarea>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
        <div class="field">
          <label>回复前缀</label>
          <input type="text" name="intro" value="<?= h($val('intro', 'hi，这是本期资源链接：')) ?>">
        </div>
        <div class="field">
          <label>回复后缀</label>
          <input type="text" name="outro" value="<?= h($val('outro')) ?>" placeholder="可留空">
        </div>
      </div>

      <div class="flex" style="gap:10px">
        <button class="btn primary" type="submit">保存</button>
        <a class="btn" href="admin.php?p=resources">取消</a>
      </div>
    </form>

<?php
/* ============================================================
   用户
   ============================================================ */
elseif ($p === 'users'):
    $uq   = trim((string)($_GET['q'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per  = 20;
    $off  = ($page - 1) * $per;

    $where = '';
    $args  = [];
    if ($uq !== '') {
        $where = ' WHERE (LOCATE(?, username) > 0 OR LOCATE(?, email) > 0)';
        $args  = [$uq, $uq];
    }

    $total = 0;
    $rows  = [];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM users' . $where);
        $st->execute($args);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare('SELECT * FROM users' . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?');
        $i = 1;
        foreach ($args as $a) {
            $st->bindValue($i++, $a, PDO::PARAM_STR);
        }
        $st->bindValue($i++, $per, PDO::PARAM_INT);
        $st->bindValue($i++, $off, PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
    }

    $pages = max(1, (int)ceil($total / $per));
    ?>
    <div class="topbar">
      <h1>用户</h1>
      <form method="get" action="admin.php" class="flex" style="gap:8px">
        <input type="hidden" name="p" value="users">
        <input type="text" name="q" value="<?= h($uq) ?>" placeholder="搜索用户名或邮箱"
               style="height:38px;border:1px solid var(--line);border-radius:10px;background:var(--card-strong);padding:0 12px">
        <button class="btn sm" type="submit">搜索</button>
      </form>
    </div>

    <div class="glass panel">
      <div class="tbl-wrap">
        <table>
          <thead>
            <tr><th>ID</th><th>用户名</th><th>邮箱</th><th>状态</th><th>注册时间</th><th>最近登录</th><th style="width:200px">操作</th></tr>
          </thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="7"><div class="chart-empty">还没有用户</div></td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $u): ?>
            <tr>
              <td><?= (int)$u['id'] ?></td>
              <td class="kw"><?= h((string)$u['username']) ?></td>
              <td class="muted"><?= h((string)$u['email']) ?></td>
              <td>
                <?php if ((int)$u['status'] === 1): ?>
                  <span class="tag">正常</span>
                <?php else: ?>
                  <span class="tag vip">已禁用</span>
                <?php endif; ?>
              </td>
              <td class="muted small"><?= h(substr((string)$u['created_at'], 0, 16)) ?></td>
              <td class="muted small"><?= h((string)($u['last_login'] ?? '—')) ?></td>
              <td>
                <form method="post" action="admin.php" style="display:inline">
                  <input type="hidden" name="act" value="user_toggle">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <button class="btn sm" type="submit" style="height:28px;padding:0 10px;font-size:12.5px">
                    <?= (int)$u['status'] === 1 ? '禁用' : '启用' ?>
                  </button>
                </form>
                <form method="post" action="admin.php" style="display:inline-flex;gap:4px;margin-left:6px"
                      onsubmit="return confirm('重置这个用户的密码？')">
                  <input type="hidden" name="act" value="user_pass">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <input type="text" name="password" placeholder="新密码" minlength="6"
                         style="width:96px;height:28px;font-size:12.5px;border:1px solid var(--line);
                         border-radius:8px;background:var(--card-strong);padding:0 8px">
                  <button class="btn sm" type="submit" style="height:28px;padding:0 10px;font-size:12.5px">重置</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($pages > 1): ?>
        <div class="pager">
          <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a class="<?= $i === $page ? 'on' : '' ?>"
               href="admin.php?p=users&q=<?= urlencode($uq) ?>&page=<?= $i ?>"><?= $i ?></a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
      <div class="muted small center" style="padding-top:12px">共 <?= $total ?> 个用户</div>
    </div>

<?php
/* ============================================================
   投稿
   ============================================================ */
elseif ($p === 'subs'):
    $rows = [];
    $total = 0;
    try {
        $rows = $pdo->query(
            'SELECT s.*, u.username FROM submissions s
               LEFT JOIN users u ON u.id = s.user_id
              ORDER BY (s.status = 0) DESC, s.id DESC LIMIT 100'
        )->fetchAll();
        $total = count($rows);
    } catch (Throwable $e) {
    }
    ?>
    <div class="topbar">
      <h1>投稿 <span class="muted" style="font-size:14px;font-weight:600">待审 <?= (int)$pendingSubs ?></span></h1>
    </div>

    <div class="glass panel">
      <div class="tbl-wrap">
        <table>
          <thead>
            <tr><th>标题</th><th>提交人</th><th>链接</th><th>说明</th><th>状态</th><th style="width:140px">操作</th></tr>
          </thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6"><div class="chart-empty">还没有投稿</div></td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $s): ?>
            <tr>
              <td class="kw"><?= h((string)$s['title']) ?></td>
              <td class="muted small"><?= h((string)($s['username'] ?? '—')) ?></td>
              <td class="muted small" style="max-width:220px;word-break:break-all"><?= h((string)$s['url']) ?></td>
              <td class="muted small" style="max-width:200px"><?= h((string)$s['note']) ?></td>
              <td>
                <?php if ((int)$s['status'] === 0): ?><span class="tag vip">待审</span>
                <?php elseif ((int)$s['status'] === 1): ?><span class="tag">已采纳</span>
                <?php else: ?><span class="tag" style="background:rgba(127,127,127,.15);color:var(--muted)">已拒绝</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ((int)$s['status'] === 0): ?>
                  <form method="post" action="admin.php" style="display:inline">
                    <input type="hidden" name="act" value="sub_approve">
                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <button class="btn sm primary" type="submit" style="height:28px;padding:0 10px;font-size:12.5px">采纳</button>
                  </form>
                  <form method="post" action="admin.php" style="display:inline">
                    <input type="hidden" name="act" value="sub_reject">
                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <button class="btn sm" type="submit" style="height:28px;padding:0 10px;font-size:12.5px">拒绝</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

<?php
/* ============================================================
   统计
   ============================================================ */
elseif ($p === 'stats'):
    $top = [];
    $miss = [];
    $totalMsg = (int)$counts['queries'];
    try {
        $top = $pdo->query(
            "SELECT matched, COUNT(*) c FROM queries
              WHERE matched <> '' AND matched NOT IN ('-','[目录]','[关注]')
              GROUP BY matched ORDER BY c DESC LIMIT 25"
        )->fetchAll();
        $miss = $pdo->query(
            "SELECT content, COUNT(*) c FROM queries
              WHERE matched = '-' GROUP BY content ORDER BY c DESC LIMIT 25"
        )->fetchAll();
    } catch (Throwable $e) {
    }
    ?>
    <div class="topbar"><h1>统计</h1></div>

    <div class="grid4" style="grid-template-columns:repeat(3,1fr)">
      <div class="glass stat"><div class="k">累计消息</div><div class="v"><?= $totalMsg ?></div></div>
      <div class="glass stat"><div class="k">命中关键词</div><div class="v"><?= count($top) ?></div></div>
      <div class="glass stat"><div class="k">未命中</div><div class="v"><?= count($miss) ?></div></div>
    </div>

    <div class="charts" style="margin-top:14px">
      <div class="glass panel">
        <h3>最常被搜的关键词</h3>
        <?php if (!$top): ?>
          <div class="chart-empty">还没有数据</div>
        <?php else: ?>
          <div class="tbl-wrap">
            <table>
              <thead><tr><th>关键词</th><th style="width:80px">次数</th></tr></thead>
              <tbody>
              <?php foreach ($top as $t): ?>
                <tr><td class="kw"><?= h((string)$t['matched']) ?></td><td><?= (int)$t['c'] ?></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="glass panel">
        <h3>搜了但没命中 · 选题参考</h3>
        <?php if (!$miss): ?>
          <div class="chart-empty">没有未命中的记录</div>
        <?php else: ?>
          <div class="tbl-wrap">
            <table>
              <thead><tr><th>用户发的词</th><th style="width:80px">次数</th></tr></thead>
              <tbody>
              <?php foreach ($miss as $m): ?>
                <tr><td><?= h((string)$m['content']) ?></td><td><?= (int)$m['c'] ?></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

<?php
/* ============================================================
   分类 / 类型
   ============================================================ */
elseif ($p === 'taxonomy'):
    $cats  = [];
    $types = [];
    try {
        $cats = $pdo->query(
            'SELECT c.*, (SELECT COUNT(*) FROM resources r WHERE r.category = c.name) AS n
               FROM categories c ORDER BY c.sort, c.id'
        )->fetchAll();
        $types = $pdo->query(
            'SELECT t.*, (SELECT COUNT(*) FROM resources r WHERE r.type = t.name) AS n
               FROM types t ORDER BY t.sort, t.id'
        )->fetchAll();
    } catch (Throwable $e) {
    }

    $inp = 'height:32px;border:1px solid var(--line);border-radius:8px;'
         . 'background:var(--card-strong);padding:0 9px;font-size:13px;width:100%;min-width:70px';
    ?>
    <div class="topbar"><h1>分类与类型</h1></div>

    <p class="muted small" style="margin:-8px 0 16px">
      这里维护的选项会直接出现在资源编辑页的下拉框里。改名会同步更新已有资源。
    </p>

    <div class="charts" style="grid-template-columns:1fr 1fr">

      <div class="glass panel">
        <h3>资源分类 <span class="muted" style="font-weight:600;font-size:12.5px"><?= count($cats) ?> 个</span></h3>
        <?php if (!$cats): ?>
          <div class="chart-empty">还没有分类，先访问 install3.php 初始化</div>
        <?php else: ?>
          <div class="tbl-wrap">
            <table>
              <thead><tr><th>名称</th><th style="width:56px">资源</th><th style="width:130px"></th></tr></thead>
              <tbody>
              <?php foreach ($cats as $c): ?>
                <tr>
                  <td>
                    <form method="post" action="admin.php" class="flex" style="gap:6px">
                      <input type="hidden" name="act" value="tax_rename">
                      <input type="hidden" name="kind" value="category">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="text" name="name" value="<?= h((string)$c['name']) ?>" style="<?= h($inp) ?>">
                      <button class="btn sm" type="submit" style="height:32px;padding:0 10px;font-size:12.5px">存</button>
                    </form>
                  </td>
                  <td><?= (int)$c['n'] ?></td>
                  <td>
                    <form method="post" action="admin.php"
                          onsubmit="return confirm('确定删除这个分类？')">
                      <input type="hidden" name="act" value="tax_delete">
                      <input type="hidden" name="kind" value="category">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <button type="submit" style="border:0;background:none;color:#ef4444;cursor:pointer;
                        font-size:12.5px;padding:0;font-family:inherit">删除</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <form method="post" action="admin.php" class="flex" style="gap:8px;margin-top:14px">
          <input type="hidden" name="act" value="tax_add">
          <input type="hidden" name="kind" value="category">
          <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
          <input type="text" name="name" placeholder="新增分类，如：商务汇报" style="<?= h($inp) ?>">
          <button class="btn sm primary" type="submit" style="height:32px;padding:0 12px;font-size:12.5px">添加</button>
        </form>
      </div>

      <div class="glass panel">
        <h3>资源类型 <span class="muted" style="font-weight:600;font-size:12.5px"><?= count($types) ?> 个</span></h3>
        <?php if (!$types): ?>
          <div class="chart-empty">还没有类型，先访问 install3.php 初始化</div>
        <?php else: ?>
          <div class="tbl-wrap">
            <table>
              <thead><tr><th>名称</th><th style="width:56px">资源</th><th style="width:130px"></th></tr></thead>
              <tbody>
              <?php foreach ($types as $t): ?>
                <tr>
                  <td>
                    <form method="post" action="admin.php" class="flex" style="gap:6px">
                      <input type="hidden" name="act" value="tax_rename">
                      <input type="hidden" name="kind" value="type">
                      <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="text" name="name" value="<?= h((string)$t['name']) ?>" style="<?= h($inp) ?>">
                      <button class="btn sm" type="submit" style="height:32px;padding:0 10px;font-size:12.5px">存</button>
                    </form>
                  </td>
                  <td><?= (int)$t['n'] ?></td>
                  <td>
                    <form method="post" action="admin.php"
                          onsubmit="return confirm('确定删除这个类型？')">
                      <input type="hidden" name="act" value="tax_delete">
                      <input type="hidden" name="kind" value="type">
                      <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <button type="submit" style="border:0;background:none;color:#ef4444;cursor:pointer;
                        font-size:12.5px;padding:0;font-family:inherit">删除</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <form method="post" action="admin.php" class="flex" style="gap:8px;margin-top:14px">
          <input type="hidden" name="act" value="tax_add">
          <input type="hidden" name="kind" value="type">
          <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
          <input type="text" name="name" placeholder="新增类型，如：海报" style="<?= h($inp) ?>">
          <button class="btn sm primary" type="submit" style="height:32px;padding:0 12px;font-size:12.5px">添加</button>
        </form>
      </div>

    </div>

<?php
else:
    echo '<div class="alert warn">页面不存在</div>';
endif;
