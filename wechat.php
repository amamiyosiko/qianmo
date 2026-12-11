<?php
/**
 * wechat.php · 公众号被动回复（MySQL 版）
 *
 * 部署：
 *   1. 配好 config.php
 *   2. 访问 install.php?key=你的 setup_key 完成建表和导入
 *   3. 公众号后台 → 设置与开发 → 基本配置 → 服务器配置：
 *        URL   = https://你的域名/qianmo/wechat.php
 *        Token = config.php 里的 token
 *        消息加解密方式 = 明文模式
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require __DIR__ . '/lib.php';

$CFG = qm_config();

const WELCOME = "欢迎来到千墨 PPT 知识库 👋\n\n"
              . "回复关键词获取对应资源，例如：\n【答辩】【简历】【国潮】\n\n"
              . "回复【目录】查看全部资源。";

const FALLBACK = "没有找到这个关键词 😢\n\n"
               . "回复【目录】查看全部资源，或回复【答辩】【简历】试试。";

const BUSY = "系统正在维护，请稍后再试 🙏";

function cdata(string $s): string
{
    return str_replace(']]>', ']]]]><![CDATA[>', $s);
}

function text_reply(string $openid, string $mpId, string $content): string
{
    return '<xml>'
        . '<ToUserName><![CDATA[' . cdata($openid) . ']]></ToUserName>'
        . '<FromUserName><![CDATA[' . cdata($mpId) . ']]></FromUserName>'
        . '<CreateTime>' . time() . '</CreateTime>'
        . '<MsgType><![CDATA[text]]></MsgType>'
        . '<Content><![CDATA[' . cdata($content) . ']]></Content>'
        . '</xml>';
}

if (isset($_GET['ping'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $ok = 'pong ' . date('c');
    try {
        $pdo = qm_db();
        $n = (int)$pdo->query('SELECT COUNT(*) FROM resources')->fetchColumn();
        $ok .= ' | resources=' . $n;
    } catch (Throwable $e) {
        $ok .= ' | db=FAIL';
    }
    echo $ok;
    exit;
}

$signature = (string)($_GET['signature'] ?? '');
$timestamp = (string)($_GET['timestamp'] ?? '');
$nonce     = (string)($_GET['nonce'] ?? '');
$echostr   = (string)($_GET['echostr'] ?? '');

$parts = [(string)$CFG['token'], $timestamp, $nonce];
sort($parts, SORT_STRING);

if ($signature === '' || !hash_equals(sha1(implode('', $parts)), $signature)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'invalid signature';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Content-Type: text/plain; charset=utf-8');
    echo $echostr;
    exit;
}

$raw = file_get_contents('php://input');
if ($raw === false || trim($raw) === '') {
    echo 'success';
    exit;
}

libxml_use_internal_errors(true);
$xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NOCDATA);
if ($xml === false) {
    echo 'success';
    exit;
}

$to      = (string)$xml->ToUserName;
$from    = (string)$xml->FromUserName;
$type    = (string)$xml->MsgType;
$event   = (string)$xml->Event;
$content = trim((string)$xml->Content);

$reply   = null;
$matched = '-';

try {
    $pdo = qm_db();

    if ($type === 'event') {
        if ($event === 'subscribe') {
            $reply = WELCOME;
            $matched = '[关注]';
        }
    } elseif ($type === 'text') {
        $item = qm_find_by_keyword($pdo, $content);

        if ($item !== null) {
            $reply   = qm_reply($item);
            $matched = (string)$item['keyword'];
        } elseif (in_array($content, QM_CATALOG_WORDS, true)) {
            $reply   = "📚 全部资源目录：\n" . (string)$CFG['catalog'];
            $matched = '[目录]';
        } else {
            $reply = FALLBACK;
        }
    } else {
        $reply = FALLBACK;
    }

    if ($from !== '') {
        $st = $pdo->prepare('INSERT INTO queries (openid, content, matched) VALUES (?, ?, ?)');
        $st->execute([
            mb_substr($from, 0, 60, 'UTF-8'),
            mb_substr($content, 0, 200, 'UTF-8'),
            mb_substr($matched, 0, 60, 'UTF-8'),
        ]);
    }
} catch (Throwable $e) {
    error_log('qianmo wechat error: ' . $e->getMessage());
    $reply = BUSY;
}

if ($reply === null) {
    echo 'success';
    exit;
}

header('Content-Type: text/xml; charset=utf-8');
// 注意顺序：第一个参数是用户 openid，第二个是公众号 ID
echo text_reply($from, $to, $reply);
