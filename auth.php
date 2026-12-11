<?php
/**
 * auth.php · 登录 / 注册 / 退出 / 找回密码
 * ?act=login|register|forgot|reset|logout
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';

$act = (string)($_GET['act'] ?? 'login');
$err = '';
$ok  = '';
$u   = qm_user();

function qm_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['csrf'];
}

function qm_csrf_ok(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}

function qm_abs_url(string $path): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir  = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . ltrim($path, '/');
}

/* ---------------- 退出 ---------------- */
if ($act === 'logout') {
    qm_session();
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

/* ---------------- 已登录 ---------------- */
if ($u !== null && in_array($act, ['login', 'register'], true)) {
    header('Location: index.php');
    exit;
}

/* ---------------- 注册 ---------------- */
if ($act === 'register' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!qm_csrf_ok()) {
        $err = '页面过期，请重新提交';
    } else {
        $name = trim((string)($_POST['username'] ?? ''));
        $mail = trim((string)($_POST['email'] ?? ''));
        $p1   = (string)($_POST['password'] ?? '');
        $p2   = (string)($_POST['password2'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{3,20}$/u', $name)) {
            $err = '用户名 3–20 位，只能用字母、数字、下划线或中文';
        } elseif (!filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $err = '邮箱格式不对（找回密码要用到）';
        } elseif (mb_strlen($p1, 'UTF-8') < 6) {
            $err = '密码至少 6 位';
        } elseif ($p1 !== $p2) {
            $err = '两次输入的密码不一致';
        } else {
            try {
                $st = qm_db()->prepare(
                    'INSERT INTO users (username, email, pass_hash) VALUES (?, ?, ?)'
                );
                $st->execute([$name, $mail, password_hash($p1, PASSWORD_DEFAULT)]);
                $_SESSION['uid'] = (int)qm_db()->lastInsertId();
                header('Location: index.php');
                exit;
            } catch (PDOException $e) {
                $err = ((int)$e->getCode() === 23000) ? '这个用户名已经被注册了' : '注册失败，请稍后再试';
            } catch (Throwable $e) {
                $err = '注册失败，请稍后再试';
            }
        }
    }
}

/* ---------------- 登录 ---------------- */
if ($act === 'login' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!qm_csrf_ok()) {
        $err = '页面过期，请重新提交';
    } else {
        $login = trim((string)($_POST['login'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');

        if ($login === '' || $pass === '') {
            $err = '请填写账号和密码';
        } elseif ((int)($_SESSION['fail'] ?? 0) >= 5) {
            $err = '尝试次数过多，请 10 分钟后再试';
        } else {
            try {
                $st = qm_db()->prepare(
                    'SELECT * FROM users WHERE (username = ? OR email = ?) LIMIT 1'
                );
                $st->execute([$login, $login]);
                $row = $st->fetch();

                if ($row && (int)$row['status'] === 1 && password_verify($pass, (string)$row['pass_hash'])) {
                    $_SESSION['uid'] = (int)$row['id'];
                    $_SESSION['fail'] = 0;
                    session_regenerate_id(true);
                    qm_db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')
                        ->execute([(int)$row['id']]);
                    header('Location: index.php');
                    exit;
                }

                $_SESSION['fail'] = (int)($_SESSION['fail'] ?? 0) + 1;
                usleep(400000);
                $err = '账号或密码不正确';
            } catch (Throwable $e) {
                $err = '登录失败，请稍后再试';
            }
        }
    }
}

/* ---------------- 忘记密码 ---------------- */
if ($act === 'forgot' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!qm_csrf_ok()) {
        $err = '页面过期，请重新提交';
    } else {
        $key = trim((string)($_POST['account'] ?? ''));
        if ($key === '') {
            $err = '请填写用户名或邮箱';
        } else {
            try {
                $st = qm_db()->prepare(
                    'SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1'
                );
                $st->execute([$key, $key]);
                $row = $st->fetch();

                if (!$row) {
                    $err = '没有找到这个账号';
                } elseif (trim((string)$row['email']) === '') {
                    $err = '这个账号没有留邮箱，请联系管理员重置';
                } else {
                    $token = bin2hex(random_bytes(32));
                    $hash  = hash('sha256', $token);

                    qm_db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([(int)$row['id']]);
                    qm_db()->prepare(
                        'INSERT INTO password_resets (user_id, token_hash, expires_at)
                         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
                    )->execute([(int)$row['id'], $hash]);

                    $link = qm_abs_url('auth.php?act=reset&token=' . $token);
                    $body = "你好，{$row['username']}：\n\n"
                          . "点击下面的链接重置密码（30 分钟内有效）：\n{$link}\n\n"
                          . "如果不是你本人操作，忽略这封邮件即可。";
                    $subject = '=?UTF-8?B?' . base64_encode('【千墨知识库】重置密码') . '?=';
                    $headers = "From: no-reply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n"
                             . "Content-Type: text/plain; charset=UTF-8\r\n";

                    $sent = @mail((string)$row['email'], $subject, $body, $headers);
                    if ($sent) {
                        $ok = '重置邮件已发送，请查收（含垃圾箱）';
                    } else {
                        $err = '邮件发送失败，请联系管理员手动重置';
                    }
                }
            } catch (Throwable $e) {
                $err = '操作失败，请稍后再试';
            }
        }
    }
}

/* ---------------- 重置密码 ---------------- */
$resetRow = null;
if ($act === 'reset') {
    $token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
    if ($token === '') {
        $err = '链接无效';
    } else {
        try {
            $hash = hash('sha256', $token);
            $st = qm_db()->prepare(
                'SELECT * FROM password_resets
                  WHERE token_hash = ? AND used = 0 AND expires_at > NOW() LIMIT 1'
            );
            $st->execute([$hash]);
            $resetRow = $st->fetch();
            if (!$resetRow) {
                $err = '链接已失效，请重新申请';
            }
        } catch (Throwable $e) {
            $err = '操作失败，请稍后再试';
        }
    }

    if ($resetRow && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!qm_csrf_ok()) {
            $err = '页面过期，请重新提交';
        } else {
            $p1 = (string)($_POST['password'] ?? '');
            $p2 = (string)($_POST['password2'] ?? '');
            if (mb_strlen($p1, 'UTF-8') < 6) {
                $err = '密码至少 6 位';
            } elseif ($p1 !== $p2) {
                $err = '两次输入的密码不一致';
            } else {
                try {
                    qm_db()->prepare('UPDATE users SET pass_hash = ? WHERE id = ?')
                        ->execute([password_hash($p1, PASSWORD_DEFAULT), (int)$resetRow['user_id']]);
                    qm_db()->prepare('UPDATE password_resets SET used = 1 WHERE id = ?')
                        ->execute([(int)$resetRow['id']]);
                    $_SESSION['fail'] = 0;
                    $ok = '密码已重置，请用新密码登录';
                    $act = 'login';
                } catch (Throwable $e) {
                    $err = '重置失败，请稍后再试';
                }
            }
        }
    }
}

$titles = [
    'login'    => '登录',
    'register' => '注册',
    'forgot'   => '找回密码',
    'reset'    => '重置密码',
];
$pageTitle = $titles[$act] ?? '账号';

qm_head($pageTitle . ' · 千墨知识库');
?>
<div class="wrap">
  <div class="glass" style="max-width:440px;margin:52px auto;padding:30px 26px">

    <h1 style="margin:0 0 6px;font-size:22px;font-weight:800"><?= h($pageTitle) ?></h1>
    <p class="muted small" style="margin:0 0 22px">
      <?php if ($act === 'login'): ?>登录后可以查看下载链接、收藏资源
      <?php elseif ($act === 'register'): ?>注册后即可查看全部资源的下载链接
      <?php elseif ($act === 'forgot'): ?>填写注册时用的邮箱，我们会发一封重置邮件
      <?php else: ?>设置一个新密码<?php endif; ?>
    </p>

    <?php if ($err !== ''): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
    <?php if ($ok !== ''): ?><div class="alert ok"><?= h($ok) ?></div><?php endif; ?>

    <?php if ($act === 'login'): ?>
      <form method="post" action="auth.php?act=login">
        <input type="hidden" name="csrf" value="<?= h(qm_csrf()) ?>">
        <div class="field">
          <label>用户名或邮箱</label>
          <input type="text" name="login" required autofocus autocomplete="username">
        </div>
        <div class="field">
          <label>密码</label>
          <input type="password" name="password" required autocomplete="current-password">
        </div>
        <button class="btn primary block" type="submit">登录</button>
      </form>
      <div class="between" style="margin-top:16px;font-size:13px">
        <a class="muted" href="auth.php?act=forgot">忘记密码？</a>
        <a href="auth.php?act=register">没有账号，去注册</a>
      </div>

    <?php elseif ($act === 'register'): ?>
      <form method="post" action="auth.php?act=register">
        <input type="hidden" name="csrf" value="<?= h(qm_csrf()) ?>">
        <div class="field">
          <label>用户名</label>
          <input type="text" name="username" required autofocus maxlength="20"
                 value="<?= h($_POST['username'] ?? '') ?>" autocomplete="username">
          <div class="hint">3–20 位，字母、数字、下划线或中文</div>
        </div>
        <div class="field">
          <label>邮箱</label>
          <input type="email" name="email" required maxlength="128"
                 value="<?= h($_POST['email'] ?? '') ?>" autocomplete="email">
          <div class="hint">用于找回密码，不会公开</div>
        </div>
        <div class="field">
          <label>密码</label>
          <input type="password" name="password" required minlength="6" autocomplete="new-password">
        </div>
        <div class="field">
          <label>再输一次</label>
          <input type="password" name="password2" required minlength="6" autocomplete="new-password">
        </div>
        <button class="btn primary block" type="submit">注册并登录</button>
      </form>
      <div class="between" style="margin-top:16px;font-size:13px">
        <span class="muted">注册即表示同意合理使用资源</span>
        <a href="auth.php?act=login">已有账号，去登录</a>
      </div>

    <?php elseif ($act === 'forgot'): ?>
      <form method="post" action="auth.php?act=forgot">
        <input type="hidden" name="csrf" value="<?= h(qm_csrf()) ?>">
        <div class="field">
          <label>用户名或邮箱</label>
          <input type="text" name="account" required autofocus>
        </div>
        <button class="btn primary block" type="submit">发送重置邮件</button>
      </form>
      <div class="center" style="margin-top:16px;font-size:13px">
        <a href="auth.php?act=login">返回登录</a>
      </div>

    <?php elseif ($act === 'reset'): ?>
      <?php if ($resetRow): ?>
        <form method="post" action="auth.php?act=reset&token=<?= h((string)($_GET['token'] ?? '')) ?>">
          <input type="hidden" name="csrf" value="<?= h(qm_csrf()) ?>">
          <input type="hidden" name="token" value="<?= h((string)($_GET['token'] ?? '')) ?>">
          <div class="field">
            <label>新密码</label>
            <input type="password" name="password" required minlength="6" autofocus autocomplete="new-password">
          </div>
          <div class="field">
            <label>再输一次</label>
            <input type="password" name="password2" required minlength="6" autocomplete="new-password">
          </div>
          <button class="btn primary block" type="submit">确认重置</button>
        </form>
      <?php endif; ?>
      <div class="center" style="margin-top:16px;font-size:13px">
        <a href="auth.php?act=login">返回登录</a>
      </div>
    <?php endif; ?>

  </div>
</div>
<?php qm_foot(); ?>
