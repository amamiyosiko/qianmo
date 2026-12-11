<?php
/**
 * inc/layout.php · 公共布局
 */

declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

function qm_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('qm_site');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function qm_user(): ?array
{
    qm_session();
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $cached = null;

    if (!empty($_SESSION['uid'])) {
        try {
            $st = qm_db()->prepare(
                'SELECT id, username, email, role, created_at FROM users WHERE id = ? AND status = 1 LIMIT 1'
            );
            $st->execute([(int)$_SESSION['uid']]);
            $row = $st->fetch();
            if ($row) {
                $cached = $row;
            }
        } catch (Throwable $e) {
            // 未升级数据库时静默失败
        }
    }
    return $cached;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** 给资源算一个稳定的渐变色相 */
function qm_hue(int $id): int
{
    return (int)(($id * 47) % 360);
}

function qm_head(string $title, string $desc = '', string $active = ''): void
{
    ?>
<!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#eef1f9">
<title><?= h($title) ?></title>
<?php if ($desc !== ''): ?><meta name="description" content="<?= h($desc) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/theme.css">
<script>
(function () {
  try {
    var t = localStorage.getItem('qm-theme') || 'auto';
    var dark = t === 'dark' || (t === 'auto' && window.matchMedia &&
      window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
  } catch (e) {}
})();
</script>
</head>
<body>
    <?php
    qm_nav($active);
}

function qm_nav(string $active = ''): void
{
    $u = qm_user();
    $links = [
        ['index.php', '首页', 'home'],
        ['browse.php', '资源库', 'browse'],
        ['submit.php', '投稿', 'submit'],
    ];
    ?>
<nav class="nav">
  <a class="brand" href="index.php">
    <span class="logo">千</span>
    <span>千墨知识库</span>
  </a>
  <div class="links">
    <?php foreach ($links as $l): ?>
      <a class="<?= $active === $l[2] ? 'on' : '' ?>" href="<?= h($l[0]) ?>"><?= h($l[1]) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="right">
    <button class="icon-btn" id="themeToggle" title="切换主题" aria-label="切换主题">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
    </button>
    <?php if ($u): ?>
      <a class="btn sm" href="me.php">
        <span class="logo" style="width:22px;height:22px;font-size:11px;border-radius:7px"><?= h(mb_substr($u['username'], 0, 1, 'UTF-8')) ?></span>
        <?= h($u['username']) ?>
      </a>
      <a class="btn sm ghost" href="auth.php?act=logout">退出</a>
    <?php else: ?>
      <a class="btn sm ghost" href="auth.php?act=login">登录</a>
      <a class="btn sm primary" href="auth.php?act=register">注册</a>
    <?php endif; ?>
  </div>
</nav>
    <?php
}

function qm_foot(): void
{
    ?>
<footer class="foot">
  <div class="wrap">
    千墨知识库 · 整理自用，持续更新<br>
    <a href="browse.php">资源库</a> · <a href="auth.php?act=login">登录</a> · <a href="admin.php">管理</a>
  </div>
</footer>
<div class="toast" id="toast"></div>
<script src="assets/app.js"></script>
</body>
</html>
    <?php
}
