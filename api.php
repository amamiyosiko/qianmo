<?php
/**
 * api.php · 前端小接口（收藏等）
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/inc/layout.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$me  = qm_user();
$act = (string)($_GET['act'] ?? '');

function out(array $d): void
{
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($act === 'fav') {
    if (!$me) {
        out(['need_login' => true]);
    }

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        out(['error' => '参数不对']);
    }

    try {
        $pdo = qm_db();

        $st = $pdo->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND resource_id = ? LIMIT 1');
        $st->execute([(int)$me['id'], $id]);
        $exists = (bool)$st->fetch();

        if ($exists) {
            $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND resource_id = ?')
                ->execute([(int)$me['id'], $id]);
            out(['ok' => true, 'on' => false]);
        }

        $pdo->prepare('INSERT INTO favorites (user_id, resource_id) VALUES (?, ?)')
            ->execute([(int)$me['id'], $id]);
        out(['ok' => true, 'on' => true]);
    } catch (Throwable $e) {
        out(['error' => '操作失败']);
    }
}

out(['error' => 'unknown action']);
