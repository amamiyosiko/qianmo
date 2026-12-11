<?php
/**
 * lib.php · 公共逻辑
 * 清洗、自动分类、回复拼接、关键词匹配、CSV 导入
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

date_default_timezone_set('Asia/Shanghai');

/** 自动分类规则：从上往下匹配，命中即停 */
const QM_CATEGORY_RULES = [
    ['节日时令', ['愚人节', '清明', '劳动节', '春节', '元旦', '中秋', '端午', '国庆',
                  '圣诞', '万圣', '感恩', '母亲节', '父亲节', '儿童节', '情人节',
                  '七夕', '教师节', '一月', '二月', '三月', '四月', '五月', '六月',
                  '七月', '八月', '九月', '十月', '十一月', '十二月', '你好']],
    ['字体',     ['字体']],
    ['行业场景', ['答辩', '简历', '医学', '护理', '法律', '教育', '金融', '科技',
                  '商务', '汇报', '教学', '总结', '述职']],
    ['设计风格', ['国潮', '古风', '渐变', 'mbe', '复古', '高级感', '小确幸', '民国',
                  '极简', '孟菲斯', '蒸汽波', '赛博', '波普', '杂志', '油画', '水墨',
                  '手绘', '插画', '3d', '弥散', '酸性', '撞色', '卡通', '文艺', '仙气']],
    ['主题合集', ['宫崎骏', '美食', '旅行', '音乐', '电影', '动漫', '游戏', '运动',
                  '大合集']],
];

/** 目录类关键词 */
const QM_CATALOG_WORDS = ['目录', '全部', '资源', '资源目录', '合集', '总目录'];

function qm_clean(?string $s): string
{
    if ($s === null) {
        return '';
    }
    $s = str_replace(["\u{200B}", "\u{FEFF}", "\u{00A0}", "\u{3000}"], ' ', $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim((string)$s);
}

function qm_classify(string $keyword): string
{
    $low = mb_strtolower($keyword, 'UTF-8');
    foreach (QM_CATEGORY_RULES as $rule) {
        $name = $rule[0];
        foreach ($rule[1] as $k) {
            if (mb_strpos($low, $k) !== false) {
                return $name;
            }
        }
    }
    return '其他';
}

/** 把一条资源记录拼成回复文本 */
function qm_reply(array $row): string
{
    $reply = (string)($row['intro'] ?? '');
    $reply .= (string)($row['url'] ?? '');

    $code = (string)($row['code'] ?? '');
    if ($code !== '') {
        $reply .= ' 提取码：' . $code;
    }

    $outro = (string)($row['outro'] ?? '');
    if ($outro !== '') {
        $reply .= ' ' . $outro;
    }

    return $reply;
}

/**
 * 关键词匹配：先精确，再双向包含，取最长命中。
 * 「求个答辩PPT」能命中「答辩」，「PPT」能命中「答辩PPT」。
 */
function qm_find_by_keyword(PDO $pdo, string $q): ?array
{
    $q = trim($q);
    if ($q === '') {
        return null;
    }

    $st = $pdo->prepare('SELECT * FROM resources WHERE keyword = ? LIMIT 1');
    $st->execute([$q]);
    $row = $st->fetch();
    if ($row) {
        return $row;
    }

    $st = $pdo->prepare(
        'SELECT *, CHAR_LENGTH(keyword) AS klen
           FROM resources
          WHERE LOCATE(keyword, ?) > 0 OR LOCATE(?, keyword) > 0
          ORDER BY klen DESC
          LIMIT 1'
    );
    $st->execute([$q, $q]);
    $row = $st->fetch();

    return $row ?: null;
}

/**
 * 从 CSV 导入 / 更新资源。
 * 返回 ['rows'=>总行数,'inserted'=>新增,'updated'=>更新,'skipped'=>跳过]
 */
function qm_import_csv(PDO $pdo, string $path): array
{
    $res = ['rows' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];

    if (!is_file($path)) {
        return $res;
    }

    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return $res;
    }

    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $raw = (string)$raw;
    if (!mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'GB18030');
    }

    $fh = fopen('php://temp', 'r+');
    if ($fh === false) {
        return $res;
    }
    fwrite($fh, $raw);
    rewind($fh);

    $header = fgetcsv($fh);
    if (!is_array($header)) {
        fclose($fh);
        return $res;
    }

    $alias = [
        'keyword' => ['提示词', '关键词', '关键字', '回复词'],
        'intro'   => ['序言', '开头', '前缀', '引导语'],
        'res'     => ['资源', '链接', '下载链接', '网盘'],
        'outro'   => ['结语', '结尾', '后缀'],
        'cat'     => ['分类', '类别', '分组'],
    ];

    $col = [];
    foreach ($header as $i => $h) {
        $h = qm_clean((string)$h);
        foreach ($alias as $key => $names) {
            if (in_array($h, $names, true)) {
                $col[$key] = $i;
                break;
            }
        }
    }

    if (!isset($col['keyword'], $col['res'])) {
        fclose($fh);
        return $res;
    }

    $get = function (array $row, string $key) use ($col): string {
        if (!isset($col[$key]) || !isset($row[$col[$key]])) {
            return '';
        }
        return qm_clean((string)$row[$col[$key]]);
    };

    $stmt = $pdo->prepare(
        'INSERT INTO resources (keyword, category, url, code, intro, outro)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           category = VALUES(category),
           url      = VALUES(url),
           code     = VALUES(code),
           intro    = VALUES(intro),
           outro    = VALUES(outro)'
    );

    $seen = [];
    while (($row = fgetcsv($fh)) !== false) {
        $res['rows']++;

        $kw   = $get($row, 'keyword');
        $link = $get($row, 'res');

        if ($kw === '' || $link === '' || isset($seen[$kw])) {
            $res['skipped']++;
            continue;
        }

        if (!preg_match('~https?://\S+~u', $link, $m)) {
            $res['skipped']++;
            continue;
        }

        $url = rtrim($m[0], '，,、');
        $seen[$kw] = true;

        $code = preg_match('~提取码\s*[:：]?\s*([A-Za-z0-9]{4,8})~u', $link, $c) ? $c[1] : '';

        $cat = $get($row, 'cat');
        if ($cat === '') {
            $cat = qm_classify($kw);
        }

        $stmt->execute([
            $kw,
            $cat,
            $url,
            $code,
            $get($row, 'intro'),
            $get($row, 'outro'),
        ]);

        $n = $stmt->rowCount();
        if ($n === 1) {
            $res['inserted']++;
        } elseif ($n === 2) {
            $res['updated']++;
        }
    }

    fclose($fh);
    return $res;
}

/**
 * 把用户搜索串拆成多关键词，每个词都要命中（AND）。
 * 匹配范围：关键词 / 分类 / 简介 / 标签名。
 * 返回 [SQL 片段数组, 参数数组]
 */
function qm_search_parts(string $q): array
{
    $tokens = preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY);
    if (!$tokens) {
        return [[], []];
    }

    $sql  = [];
    $args = [];

    foreach ($tokens as $t) {
        $t = mb_substr((string)$t, 0, 40, 'UTF-8');
        if ($t === '') {
            continue;
        }
        $sql[] = '(LOCATE(?, keyword) > 0'
               . ' OR LOCATE(?, category) > 0'
               . ' OR LOCATE(?, summary) > 0'
               . ' OR id IN (SELECT rt.resource_id FROM resource_tags rt'
               . '             JOIN tags tg ON tg.id = rt.tag_id'
               . '            WHERE LOCATE(?, tg.name) > 0))';
        array_push($args, $t, $t, $t, $t);
    }

    return [$sql, $args];
}
