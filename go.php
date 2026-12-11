<?php
/**
 * go.php · 下载跳转
 * 只有登录用户能拿到真实链接，同时记录下载。
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';

$me = qm_user();
$id = (int)($_GET['id'] ?? 0);

if (!$me) {
    header('Location: auth.php?act=login');
    exit;
}

try {
    $pdo = qm_db();
    $st = $pdo->prepare('SELECT id, url FROM resources WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $r = $st->fetch();

    if (!$r || trim((string)$r['url']) === '') {
        http_response_code(404);
        echo '资源不存在';
        exit;
    }

    $pdo->prepare('INSERT INTO downloads (user_id, resource_id) VALUES (?, ?)')
        ->execute([(int)$me['id'], $id]);
    $pdo->prepare('UPDATE resources SET downloads = downloads + 1 WHERE id = ?')
        ->execute([$id]);

    header('Location: ' . (string)$r['url']);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo '跳转失败，请稍后再试';
}
