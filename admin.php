<?php
/**
 * admin.php · 管理后台 v2
 * 概览 / 资源 / 用户 / 投稿 / 统计
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/lib.php';

$CFG = qm_config();

session_name('qm_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

/* ==================== 工具 ==================== */

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_ok(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}

function go(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $m): void
{
    $_SESSION['flash'] = $m;
}

function take_flash(): string
{
    $m = (string)($_SESSION['flash'] ?? '');
    unset($_SESSION['flash']);
    return $m;
}

/* ==================== 登录 ==================== */

$loginError = '';

if (($_POST['act'] ?? '') === 'login') {
    if (!csrf_ok()) {
        $loginError = '会话过期，请重试';
    } elseif (hash_equals((string)$CFG['admin_password'], (string)($_POST['password'] ?? ''))) {
        $_SESSION['qm_admin'] = true;
        session_regenerate_id(true);
        go('admin.php');
    } else {
        usleep(400000);
        $loginError = '密码不正确';
    }
}

if (($_GET['act'] ?? '') === 'logout') {
    $_SESSION = [];
    session_destroy();
    go('admin.php');
}

if (empty($_SESSION['qm_admin'])) {
    ?>
<!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>登录 · 千墨后台</title>
<link rel="stylesheet" href="assets/theme.css">
<script>
(function(){try{var t=localStorage.getItem('qm-theme')||'auto';var d=t==='dark'||(t==='auto'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.setAttribute('data-theme',d?'dark':'light');}catch(e){}})();
</script>
</head>
<body>
<div class="wrap">
  <form class="glass" method="post" action="admin.php" style="max-width:380px;margin:80px auto;padding:28px 24px">
    <div class="logo" style="width:44px;height:44px;border-radius:13px;font-size:18px;margin-bottom:16px">千</div>
    <h1 style="margin:0 0 4px;font-size:20px;font-weight:800">管理后台</h1>
    <p class="muted small" style="margin:0 0 20px">千墨知识库</p>
    <?php if ($loginError !== ''): ?><div class="alert err"><?= h($loginError) ?></div><?php endif; ?>
    <input type="hidden" name="act" value="login">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <div class="field">
      <label>管理密码</label>
      <input type="password" name="password" required autofocus>
    </div>
    <button class="btn primary block" type="submit">进入后台</button>
  </form>
</div>
</body>
</html>
    <?php
    exit;
}

/* ==================== 数据库 ==================== */

try {
    $pdo = qm_db();
} catch (Throwable $e) {
    echo '<meta charset="utf-8"><h2>数据库连接失败</h2><p>' . h($e->getMessage()) . '</p>';
    exit;
}

/* ==================== POST ==================== */

$postAct = (string)($_POST['act'] ?? '');

if ($postAct === 'save') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=resources');
    }

    $id      = (int)($_POST['id'] ?? 0);
    $kw      = qm_clean((string)($_POST['keyword'] ?? ''));
    $cat     = qm_clean((string)($_POST['category'] ?? ''));
    $type    = qm_clean((string)($_POST['type'] ?? 'PPT'));
    $url     = qm_clean((string)($_POST['url'] ?? ''));
    $code    = qm_clean((string)($_POST['code'] ?? ''));
    $intro   = qm_clean((string)($_POST['intro'] ?? ''));
    $outro   = qm_clean((string)($_POST['outro'] ?? ''));
    $summary = qm_clean((string)($_POST['summary'] ?? ''));
    $isVip   = (int)($_POST['is_vip'] ?? 0) ? 1 : 0;
    $tagsIn  = trim((string)($_POST['tags'] ?? ''));

    $errors = [];
    if ($kw === '') {
        $errors[] = '关键词不能为空';
    }
    if ($url === '' || !preg_match('~^https?://~i', $url)) {
        $errors[] = '链接必须以 http(s):// 开头';
    }
    if ($code !== '' && !preg_match('~^[A-Za-z0-9]{1,16}$~', $code)) {
        $errors[] = '提取码只能是字母数字';
    }
    if ($cat === '') {
        $cat = qm_classify($kw);
    }

    // 按字段长度截断，避免超长直接报错
    $kw      = mb_substr($kw, 0, 60, 'UTF-8');
    $summary = mb_substr($summary, 0, 240, 'UTF-8');
    $intro   = mb_substr($intro, 0, 120, 'UTF-8');
    $outro   = mb_substr($outro, 0, 120, 'UTF-8');
    $type    = mb_substr($type, 0, 20, 'UTF-8');
    $cat     = mb_substr($cat, 0, 30, 'UTF-8');

    if ($errors) {
        $_SESSION['form'] = $_POST;
        flash(implode('；', $errors));
        go($id > 0 ? 'admin.php?p=edit&id=' . $id : 'admin.php?p=edit');
    }

    $isNew = ($id <= 0);

    // 资源本体
    try {
        if ($id > 0) {
            $pdo->prepare(
                'UPDATE resources SET keyword=?, category=?, type=?, url=?, code=?, intro=?, outro=?, summary=?, is_vip=?
                  WHERE id=?'
            )->execute([$kw, $cat, $type, $url, $code, $intro, $outro, $summary, $isVip, $id]);
        } else {
            $pdo->prepare(
                'INSERT INTO resources (keyword, category, type, url, code, intro, outro, summary, is_vip)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute([$kw, $cat, $type, $url, $code, $intro, $outro, $summary, $isVip]);
            $id = (int)$pdo->lastInsertId();
        }
    } catch (PDOException $e) {
        $_SESSION['form'] = $_POST;
        $errCode = (int)$e->getCode();
        flash($errCode === 23000
            ? '关键词「' . $kw . '」已经存在，换一个'
            : '保存失败：' . mb_substr($e->getMessage(), 0, 200, 'UTF-8'));
        go($isNew ? 'admin.php?p=edit' : 'admin.php?p=edit&id=' . $id);
    }

    // 标签：失败不影响资源本身
    try {
        $names = preg_split('/[,，\s]+/u', $tagsIn) ?: [];
        $names = array_values(array_unique(array_filter(array_map('trim', $names))));

        $pdo->prepare('DELETE FROM resource_tags WHERE resource_id = ?')->execute([$id]);
        foreach ($names as $name) {
            if ($name === '') {
                continue;
            }
            $st = $pdo->prepare('INSERT INTO tags (name) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
            $st->execute([mb_substr($name, 0, 30, 'UTF-8')]);
            $tid = (int)$pdo->lastInsertId();
            if ($tid > 0) {
                $pdo->prepare('INSERT IGNORE INTO resource_tags (resource_id, tag_id) VALUES (?, ?)')
                    ->execute([$id, $tid]);
            }
        }
    } catch (Throwable $e) {
        flash('资源已保存，但标签没写进去：' . mb_substr($e->getMessage(), 0, 160, 'UTF-8'));
        go('admin.php?p=edit&id=' . $id);
    }

    flash($isNew ? '已新增：' . $kw : '已保存：' . $kw);
    go('admin.php?p=resources');
}

if ($postAct === 'delete') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=resources');
    }
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare('DELETE FROM resource_tags WHERE resource_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM favorites WHERE resource_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM resources WHERE id = ?')->execute([$id]);
        flash('已删除');
    }
    go('admin.php?p=resources');
}

if ($postAct === 'batch') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=resources');
    }

    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    $ids = array_values(array_filter($ids, static function ($v) {
        return $v > 0;
    }));

    if (!$ids) {
        flash('没有选中任何资源');
        go('admin.php?p=resources');
    }

    $in = implode(',', $ids);
    $op = (string)($_POST['op'] ?? '');

    try {
        if ($op === 'delete') {
            $pdo->exec('DELETE FROM resource_tags WHERE resource_id IN (' . $in . ')');
            $pdo->exec('DELETE FROM favorites WHERE resource_id IN (' . $in . ')');
            $n = $pdo->exec('DELETE FROM resources WHERE id IN (' . $in . ')');
            flash('已删除 ' . (int)$n . ' 条资源');
        } elseif ($op === 'category') {
            $cat = qm_clean((string)($_POST['category'] ?? ''));
            if ($cat === '') {
                flash('请选择目标分类');
            } else {
                $st = $pdo->prepare('UPDATE resources SET category = ? WHERE id IN (' . $in . ')');
                $st->execute([$cat]);
                flash('已把 ' . $st->rowCount() . ' 条改成「' . $cat . '」');
            }
        } else {
            flash('未知的批量操作');
        }
    } catch (Throwable $e) {
        flash('批量操作失败：' . mb_substr($e->getMessage(), 0, 160, 'UTF-8'));
    }

    go('admin.php?p=resources');
}

if ($postAct === 'import') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=resources');
    }
    $csv = __DIR__ . '/data.csv';
    if (!is_file($csv)) {
        flash('没找到 data.csv。请先把 CSV 上传到网站根目录（和 admin.php 同级），再点导入。');
        go('admin.php?p=resources');
    }
    $r = qm_import_csv($pdo, $csv);
    if ($r['rows'] === 0) {
        flash('CSV 读取失败：文件存在但没有解析出有效行，检查表头是否是「提示词 / 资源」。');
    } else {
        flash(sprintf('导入完成：%d 行，新增 %d，更新 %d，跳过 %d', $r['rows'], $r['inserted'], $r['updated'], $r['skipped']));
    }
    go('admin.php?p=resources');
}

if ($postAct === 'user_toggle') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=users');
    }
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare('UPDATE users SET status = 1 - status WHERE id = ?')->execute([$id]);
        flash('用户状态已切换');
    }
    go('admin.php?p=users');
}

if ($postAct === 'user_pass') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=users');
    }
    $id = (int)($_POST['id'] ?? 0);
    $pw = (string)($_POST['password'] ?? '');
    if ($id > 0 && mb_strlen($pw, 'UTF-8') >= 6) {
        $pdo->prepare('UPDATE users SET pass_hash = ? WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
        flash('密码已重置');
    } else {
        flash('密码至少 6 位');
    }
    go('admin.php?p=users');
}

if ($postAct === 'tax_add' || $postAct === 'tax_rename' || $postAct === 'tax_delete') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=taxonomy');
    }

    $kind  = (string)($_POST['kind'] ?? '') === 'type' ? 'type' : 'category';
    $table = $kind === 'type' ? 'types' : 'categories';
    $field = $kind === 'type' ? 'type' : 'category';
    $name  = qm_clean((string)($_POST['name'] ?? ''));
    $name  = mb_substr($name, 0, 30, 'UTF-8');
    $id    = (int)($_POST['id'] ?? 0);

    try {
        if ($postAct === 'tax_add') {
            if ($name === '') {
                flash('名称不能为空');
            } else {
                $pdo->prepare('INSERT IGNORE INTO `' . $table . '` (name) VALUES (?)')->execute([$name]);
                flash('已添加：' . $name);
            }
        } elseif ($postAct === 'tax_rename') {
            $st = $pdo->prepare('SELECT name FROM `' . $table . '` WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $old = (string)($st->fetchColumn() ?: '');

            if ($old === '' || $name === '') {
                flash('参数不对');
            } elseif ($old === $name) {
                flash('名称没有变化');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE `' . $table . '` SET name = ? WHERE id = ?')->execute([$name, $id]);
                $pdo->prepare('UPDATE resources SET `' . $field . '` = ? WHERE `' . $field . '` = ?')
                    ->execute([$name, $old]);
                $pdo->commit();
                flash('已改名：' . $old . ' → ' . $name);
            }
        } else {
            $st = $pdo->prepare('SELECT name FROM `' . $table . '` WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $nm = (string)($st->fetchColumn() ?: '');

            $used = 0;
            if ($nm !== '') {
                $c = $pdo->prepare('SELECT COUNT(*) FROM resources WHERE `' . $field . '` = ?');
                $c->execute([$nm]);
                $used = (int)$c->fetchColumn();
            }

            if ($used > 0) {
                flash('还有 ' . $used . ' 条资源在用「' . $nm . '」，先把它们改到别的分类');
            } else {
                $pdo->prepare('DELETE FROM `' . $table . '` WHERE id = ?')->execute([$id]);
                flash('已删除：' . $nm);
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('操作失败：' . mb_substr($e->getMessage(), 0, 160, 'UTF-8'));
    }

    go('admin.php?p=taxonomy');
}

if ($postAct === 'sub_approve' || $postAct === 'sub_reject') {
    if (!csrf_ok()) {
        flash('会话过期');
        go('admin.php?p=subs');
    }
    $id = (int)($_POST['id'] ?? 0);

    if ($postAct === 'sub_reject') {
        $pdo->prepare('UPDATE submissions SET status = 2 WHERE id = ?')->execute([$id]);
        flash('已拒绝');
        go('admin.php?p=subs');
    }

    $st = $pdo->prepare('SELECT * FROM submissions WHERE id = ? AND status = 0 LIMIT 1');
    $st->execute([$id]);
    $s = $st->fetch();

    if ($s) {
        $kw  = qm_clean((string)$s['title']);
        $cat = qm_classify($kw);
        try {
            $pdo->prepare(
                'INSERT INTO resources (keyword, category, type, url, code, summary)
                 VALUES (?,?,?,?,?,?)'
            )->execute([$kw, $cat, 'PPT', (string)$s['url'], (string)$s['code'], (string)$s['note']]);
            $pdo->prepare('UPDATE submissions SET status = 1 WHERE id = ?')->execute([$id]);
            flash('已采纳，可在资源列表里继续编辑');
        } catch (Throwable $e) {
            flash('采纳失败，可能关键词已存在');
        }
    }
    go('admin.php?p=subs');
}

/* ==================== 页面数据 ==================== */

$p   = (string)($_GET['p'] ?? 'dash');
$navKey = $p === 'edit' ? 'resources' : $p;
$msg = take_flash();
$old = $_SESSION['form'] ?? null;
unset($_SESSION['form']);

$nav = [
    ['dash',      '概览', 'M3 12l9-8 9 8v8a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1z'],
    ['resources', '资源', 'M4 6h16M4 12h16M4 18h10'],
    ['taxonomy',  '分类', 'M4 4h7l9 9-7 7-9-9z'],
    ['users',     '用户', 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0'],
    ['subs',      '投稿', 'M12 3v12M7 10l5 5 5-5M4 21h16'],
    ['stats',     '统计', 'M5 20V10M12 20V4M19 20v-7'],
];

$counts = [];
foreach ([
    'resources' => 'resources',
    'users'     => 'users',
    'downloads' => 'downloads',
    'queries'   => 'queries',
] as $k => $t) {
    try {
        $counts[$k] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $t . '`')->fetchColumn();
    } catch (Throwable $e) {
        $counts[$k] = 0;
    }
}

$pendingSubs = 0;
try {
    $pendingSubs = (int)$pdo->query('SELECT COUNT(*) FROM submissions WHERE status = 0')->fetchColumn();
} catch (Throwable $e) {
}
?>
<!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>后台 · 千墨知识库</title>
<link rel="stylesheet" href="assets/theme.css">
<script>
(function(){try{var t=localStorage.getItem('qm-theme')||'auto';var d=t==='dark'||(t==='auto'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.setAttribute('data-theme',d?'dark':'light');}catch(e){}})();
</script>
<style>
.adm{display:grid;grid-template-columns:230px 1fr;min-height:100vh}
.side{position:sticky;top:0;height:100vh;padding:18px 14px;border-right:1px solid var(--line);
 background:var(--card);backdrop-filter:blur(20px);display:flex;flex-direction:column;gap:6px}
.side .brand{display:flex;align-items:center;gap:10px;padding:6px 8px 18px;font-weight:800}
.side a.item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:11px;
 color:var(--muted);font-size:14px;font-weight:600;transition:.16s}
.side a.item:hover{background:var(--card-strong);color:var(--ink)}
.side a.item.on{background:linear-gradient(135deg,rgba(91,91,245,.16),rgba(139,92,246,.12));color:var(--brand)}
.side a.item svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:1.9}
.side .grow{flex:1}
.side .badge{margin-left:auto;background:#ef4444;color:#fff;font-size:11px;font-weight:700;
 padding:1px 7px;border-radius:999px}
.main{padding:22px 26px 60px;min-width:0;max-width:1280px;margin:0 auto;width:100%}
.topbar{display:flex;align-items:center;gap:14px;margin-bottom:20px;flex-wrap:wrap}
.topbar h1{margin:0;font-size:22px;font-weight:800;letter-spacing:-.3px;flex:1}
.grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
@media(max-width:1100px){.grid4{grid-template-columns:repeat(2,1fr)}}
.stat{padding:18px}
.stat .k{font-size:12.5px;color:var(--muted);font-weight:600}
.stat .v{font-size:28px;font-weight:800;letter-spacing:-.5px;margin-top:4px}
.stat .d{font-size:12px;color:var(--muted);margin-top:2px}
.charts{display:grid;grid-template-columns:1.5fr 1fr;gap:14px;margin-top:14px}
@media(max-width:980px){.charts{grid-template-columns:1fr}}
.panel{padding:18px}
.panel h3{margin:0 0 14px;font-size:15px;font-weight:800}
table{width:100%;border-collapse:collapse;font-size:13.5px}
th,td{text-align:left;padding:10px 8px;border-bottom:1px solid var(--line);vertical-align:middle}
th{color:var(--muted);font-size:12px;font-weight:700;white-space:nowrap}
td.kw{font-weight:700}
.tbl-wrap{overflow-x:auto}
.pager{display:flex;gap:8px;justify-content:center;padding:18px 0 0;flex-wrap:wrap}
.pager a,.pager span{min-width:34px;height:34px;padding:0 10px;border-radius:10px;display:inline-flex;
 align-items:center;justify-content:center;border:1px solid var(--line);background:var(--card-strong);font-size:13px}
.pager .on{background:linear-gradient(135deg,var(--brand),var(--brand-2));color:#fff;border-color:transparent;font-weight:700}
.legend{display:flex;flex-direction:column;gap:9px;font-size:13px;max-width:320px}
.legend i{width:10px;height:10px;border-radius:3px;display:inline-block;margin-right:8px}
.legend .r{display:flex;align-items:center;justify-content:space-between;gap:8px}
.chart-empty{color:var(--muted);font-size:13px;text-align:center;padding:34px 0}
@media(max-width:900px){
  .adm{grid-template-columns:1fr}
  .side{position:static;height:auto;flex-direction:row;overflow-x:auto;border-right:0;
    border-bottom:1px solid var(--line);padding:10px;gap:4px}
  .side .brand{display:none}
  .side a.item{white-space:nowrap;padding:8px 12px}
  .side .grow{display:none}
  .main{padding:16px}
}
</style>
</head>
<body>
<div class="adm">
  <aside class="side">
    <div class="brand"><span class="logo">千</span> 千墨后台</div>
    <?php foreach ($nav as $n): ?>
      <a class="item <?= $navKey === $n[0] ? 'on' : '' ?>" href="admin.php?p=<?= h($n[0]) ?>">
        <svg viewBox="0 0 24 24"><path d="<?= h($n[2]) ?>"/></svg>
        <?= h($n[1]) ?>
        <?php if ($n[0] === 'subs' && $pendingSubs > 0): ?><span class="badge"><?= $pendingSubs ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <div class="grow"></div>
    <a class="item" href="index.php" target="_blank">
      <svg viewBox="0 0 24 24"><path d="M14 3h7v7M21 3l-9 9M10 5H5a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2v-5"/></svg>
      前台
    </a>
    <a class="item" href="admin.php?act=logout">
      <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
      退出
    </a>
  </aside>

  <main class="main">
    <?php
    if ($msg !== ''):
        $msgBad = (strpos($msg, '失败') !== false || strpos($msg, '存在') !== false || strpos($msg, '过期') !== false);
    ?>
      <div class="alert <?= $msgBad ? 'warn' : 'ok' ?>"><?= h($msg) ?></div>
    <?php endif; ?>
    <?php require __DIR__ . '/inc/admin_pages.php'; ?>
  </main>
</div>
<div class="toast" id="toast"></div>
<script src="assets/app.js"></script>
</body>
</html>
