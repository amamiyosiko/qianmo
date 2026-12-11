<?php
/**
 * config.example.php · 配置模板
 *
 * 复制成 config.php 再填真实值：
 *   cp config.example.php config.php
 *
 * config.php 已在 .gitignore 里，不会被提交。
 */

return [
    'db' => [
        'host' => 'mysql7.serv00.com',
        'port' => 3306,
        'name' => 'your_db_name',
        'user' => 'your_db_user',
        'pass' => 'your_db_password',
    ],

    // 公众号服务器配置里的 Token
    'token' => 'your_wechat_token',

    // 站点目录地址
    'catalog' => 'https://your-domain.example/qianmo/',

    // 后台登录密码
    'admin_password' => 'change_me',

    // 安装 / 备份口令
    'setup_key' => 'change_me',
];
