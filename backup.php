<?php
/**
 * backup.php · 数据库备份
 *
 * 手动：   backup.php?key=你的setup_key
 * 定时：   backup.php?key=你的setup_key&run=1
 *
 * 备份文件写在网站根目录之外（public_html 的上级），保留最近 10 份。
 * 如果那层不可写，会退回 public_html/_qm_backup，并由 .htaccess 禁止访问。
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');
@set_time_limit(120);

require __DIR__ . '/lib.php';

$cfg = qm_config();
$key = (string)($_GET['key'] ?? '');

if (!hash_equals((string)$cfg['setup_key'], $key)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 forbidden';
    exit;
}

/* ---------- 备份目录 ---------- */

function qm_backup_dir(): string
{
    $outside = dirname(dirname(__DIR__)) . '/_qm_backup';
    if (is_dir($outside) && is_writable($outside)) {
        return $outside;
    }
    if (@mkdir($outside, 0700, true) || is_dir($outside)) {
        return $outside;
    }

    $inside = __DIR__ . '/_backup';
    if (!is_dir($inside)) {
        @mkdir($inside, 0700, true);
    }
    return $inside;
}

/* ---------- 导出 SQL ---------- */

function qm_dump(PDO $pdo): string
{
    $sql = "-- 千墨知识库备份\n-- " . date('Y-m-d H:i:s') . "\n\n";
    $sql .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        $name = (string)$table;

        $create = $pdo->query('SHOW CREATE TABLE `' . $name . '`')->fetch();
        if (!$create) {
            continue;
        }
        $ddl = (string)($create['Create Table'] ?? '');

        $sql .= "DROP TABLE IF EXISTS `" . $name . "`;\n" . $ddl . ";\n\n";

        $rows = $pdo->query('SELECT * FROM `' . $name . '`');
        foreach ($rows as $row) {
            $vals = [];
            foreach ($row as $v) {
                $vals[] = ($v === null) ? 'NULL' : $pdo->quote((string)$v);
            }
            $sql .= 'INSERT INTO `' . $name . '` VALUES (' . implode(',', $vals) . ");\n";
        }
        $sql .= "\n";
    }

    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $sql;
}

/* ---------- 执行 ---------- */

$run = isset($_GET['run']);
$get = (string)($_GET['get'] ?? '');
$dir = qm_backup_dir();

/* 下载 */
if ($get !== '') {
    $file = $dir . '/' . basename($get);
    if (!is_file($file)) {
        http_response_code(404);
        echo 'not found';
        exit;
    }
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Content-Length: ' . (string)filesize($file));
    readfile($file);
    exit;
}

$message = '';
$error   = '';

if ($run) {
    try {
        $pdo = qm_db();
        $sql = qm_dump($pdo);
        $file = $dir . '/qianmo-' . date('Ymd-His') . '.sql';
        if (@file_put_contents($file, $sql) === false) {
            throw new RuntimeException('写入备份文件失败：' . $dir);
        }

        // 只保留最近 10 份
        $all = glob($dir . '/qianmo-*.sql') ?: [];
        rsort($all);
        foreach (array_slice($all, 10) as $old) {
            @unlink($old);
        }

        $message = '备份成功：' . basename($file) . '（' . round(strlen($sql) / 1024, 1) . ' KB）';
    } catch (Throwable $e) {
        $error = '备份失败：' . $e->getMessage();
    }
}

if ($run && !isset($_GET['html'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo $error !== '' ? $error : $message;
    exit;
}

/* ---------- 列表页 ---------- */

$files = glob($dir . '/qianmo-*.sql') ?: [];
rsort($files);

?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>备份 · 千墨</title>
<style>
body{margin:0;background:#f4f5f8;color:#16181d;padding:34px 16px;line-height:1.8;
 font-family:-apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif}
.wrap{max-width:680px;margin:0 auto}
.card{background:#fff;border:1px solid #e8eaef;border-radius:14px;padding:22px;margin-bottom:14px}
h1{font-size:19px;margin:0 0 6px}
h2{font-size:15px;margin:0 0 10px}
.muted{color:#8a9099;font-size:13px}
.ok{color:#146c38}.err{color:#a33b22}
a{color:#4f46e5}
table{width:100%;border-collapse:collapse;font-size:13.5px}
td,th{text-align:left;padding:8px 6px;border-bottom:1px solid #f0f1f5}
th{color:#8a9099;font-size:12px}
.btn{display:inline-block;padding:9px 16px;border-radius:10px;background:#4f46e5;color:#fff;
 text-decoration:none;font-size:14px;font-weight:600}
code{background:#f2f3f7;padding:2px 6px;border-radius:5px;font-size:12.5px}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h1>数据库备份</h1>
    <p class="muted">目录：<code><?= htmlspecialchars($dir, ENT_QUOTES, 'UTF-8') ?></code></p>
    <?php if ($error !== ''): ?><p class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($message !== ''): ?><p class="ok"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <p><a class="btn" href="backup.php?key=<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>&run=1&html=1">立即备份一次</a></p>
  </div>

  <div class="card">
    <h2>已有备份（最近 10 份）</h2>
    <?php if (!$files): ?>
      <p class="muted">还没有备份</p>
    <?php else: ?>
      <table>
        <thead><tr><th>文件</th><th>大小</th><th>时间</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($files as $f): ?>
          <tr>
            <td><?= htmlspecialchars(basename($f), ENT_QUOTES, 'UTF-8') ?></td>
            <td class="muted"><?= round(filesize($f) / 1024, 1) ?> KB</td>
            <td class="muted"><?= date('Y-m-d H:i', filemtime($f)) ?></td>
            <td><a href="backup.php?key=<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>&get=<?= urlencode(basename($f)) ?>">下载</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>定时备份（可选）</h2>
    <p class="muted small">
      在 serv00 面板 → Cron jobs 里加一条，每天凌晨 3 点跑：<br>
      <code>curl -s "https://akiknewa.serv00.net/qianmo/backup.php?key=你的setup_key&amp;run=1"</code>
    </p>
  </div>
</div>
</body>
</html>
