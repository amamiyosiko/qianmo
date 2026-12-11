<?php
/**
 * submit.php · 用户投稿
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';

$me  = qm_user();
$err = '';
$ok  = '';

function sub_csrf(): string
{
    if (empty($_SESSION['sub_csrf'])) {
        $_SESSION['sub_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['sub_csrf'];
}

function sub_csrf_ok(): bool
{
    return isset($_POST['csrf'], $_SESSION['sub_csrf'])
        && hash_equals((string)$_SESSION['sub_csrf'], (string)$_POST['csrf']);
}

if ($me && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!sub_csrf_ok()) {
        $err = '页面过期，请重新提交';
    } else {
        $title = qm_clean((string)($_POST['title'] ?? ''));
        $url   = qm_clean((string)($_POST['url'] ?? ''));
        $code  = qm_clean((string)($_POST['code'] ?? ''));
        $note  = qm_clean((string)($_POST['note'] ?? ''));

        if (mb_strlen($title, 'UTF-8') < 2 || mb_strlen($title, 'UTF-8') > 60) {
            $err = '标题 2–60 个字';
        } elseif ($url === '' || !preg_match('~^https?://~i', $url)) {
            $err = '链接要以 http:// 或 https:// 开头';
        } elseif ($code !== '' && !preg_match('~^[A-Za-z0-9]{1,16}$~', $code)) {
            $err = '提取码只能是字母或数字';
        } elseif (mb_strlen($note, 'UTF-8') > 300) {
            $err = '说明最多 300 字';
        } else {
            try {
                $pdo = qm_db();

                $st = $pdo->prepare(
                    'SELECT COUNT(*) FROM submissions WHERE user_id = ? AND created_at >= CURDATE()'
                );
                $st->execute([(int)$me['id']]);
                $today = (int)$st->fetchColumn();

                if ($today >= 5) {
                    $err = '今天已经提交 5 条了，明天再来吧';
                } else {
                    $pdo->prepare(
                        'INSERT INTO submissions (user_id, title, url, code, note) VALUES (?,?,?,?,?)'
                    )->execute([(int)$me['id'], $title, $url, $code, $note]);
                    header('Location: submit.php?ok=1');
                    exit;
                }
            } catch (Throwable $e) {
                $err = '提交失败，请稍后再试';
            }
        }
    }
}

if (($_GET['ok'] ?? '') === '1') {
    $ok = '已提交，审核通过后会出现在资源库里';
}

$mine = [];
if ($me) {
    try {
        $st = qm_db()->prepare(
            'SELECT * FROM submissions WHERE user_id = ? ORDER BY id DESC LIMIT 5'
        );
        $st->execute([(int)$me['id']]);
        $mine = $st->fetchAll();
    } catch (Throwable $e) {
    }
}

qm_head('投稿 · 千墨知识库', '把你收藏的好资源分享出来', 'submit');
?>
<div class="wrap">

  <section style="padding:34px 0 6px">
    <h1 style="margin:0 0 8px;font-size:26px;font-weight:800;letter-spacing:-.3px">投稿</h1>
    <p class="muted" style="margin:0 0 22px;font-size:14px">
      有好用的模板或素材？提交上来，审核通过后会出现在资源库，并标注来源。
    </p>
  </section>

  <?php if (!$me): ?>
    <div class="glass empty">
      <div class="big">🔒</div>
      投稿需要先登录<br>
      <div style="margin-top:16px;display:flex;gap:10px;justify-content:center">
        <a class="btn primary" href="auth.php?act=login">登录</a>
        <a class="btn" href="auth.php?act=register">注册</a>
      </div>
    </div>
  <?php else: ?>

    <?php if ($err !== ''): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
    <?php if ($ok !== ''): ?><div class="alert ok"><?= h($ok) ?></div><?php endif; ?>

    <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:16px;align-items:start" class="sub-grid">
      <form class="glass" method="post" action="submit.php" style="padding:22px">
        <input type="hidden" name="csrf" value="<?= h(sub_csrf()) ?>">

        <div class="field">
          <label>标题 <span style="color:#ef4444">*</span></label>
          <input type="text" name="title" required maxlength="60"
                 value="<?= h($_POST['title'] ?? '') ?>" placeholder="例如：极简蓝色答辩 PPT 20 套">
          <div class="hint">会作为资源名显示，尽量写清楚类型和风格</div>
        </div>

        <div class="field">
          <label>网盘链接 <span style="color:#ef4444">*</span></label>
          <input type="url" name="url" required
                 value="<?= h($_POST['url'] ?? '') ?>" placeholder="https://pan.baidu.com/s/...">
        </div>

        <div class="field">
          <label>提取码</label>
          <input type="text" name="code" maxlength="16"
                 value="<?= h($_POST['code'] ?? '') ?>" placeholder="没有就留空">
        </div>

        <div class="field">
          <label>说明</label>
          <textarea name="note" maxlength="300" placeholder="适合什么场景、多少套、有没有版权限制"><?= h($_POST['note'] ?? '') ?></textarea>
        </div>

        <button class="btn primary" type="submit">提交审核</button>
      </form>

      <aside>
        <div class="glass" style="padding:20px">
          <h3 style="margin:0 0 12px;font-size:15px;font-weight:800">投稿须知</h3>
          <ul class="muted small" style="margin:0;padding-left:18px;line-height:2">
            <li>只收能公开分享的资源</li>
            <li>不要带破解、激活、付费课程</li>
            <li>提交前先确认链接有效</li>
            <li>每天最多 5 条</li>
            <li>审核通过后标注投稿人</li>
          </ul>
        </div>

        <?php if ($mine): ?>
          <div class="glass" style="padding:18px;margin-top:14px">
            <h3 style="margin:0 0 10px;font-size:14px;font-weight:800">我最近提交的</h3>
            <?php foreach ($mine as $s): ?>
              <div class="between" style="padding:7px 0;border-bottom:1px solid var(--line);font-size:13px">
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:60%"><?= h((string)$s['title']) ?></span>
                <?php if ((int)$s['status'] === 0): ?>
                  <span class="tag vip">待审</span>
                <?php elseif ((int)$s['status'] === 1): ?>
                  <span class="tag">已采纳</span>
                <?php else: ?>
                  <span class="muted">未通过</span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </aside>
    </div>

    <style>
      @media(max-width:820px){.sub-grid{grid-template-columns:1fr!important}}
    </style>

  <?php endif; ?>

</div>
<?php qm_foot(); ?>
