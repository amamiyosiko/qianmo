# 千墨 PPT 知识库 · MySQL 版部署说明

> **v2 已上线（第一期）**：新设计系统 + 首页/资源库/详情 + 登录注册。
> 升级步骤见文末「v2 升级」，只需上传新文件并访问一次 `install2.php`。

```
公众号关键词 ──┐
               ├─→ wechat.php ─→ MySQL ─→ 回复链接
网页目录页 ────┘        ↑
                 admin.php（你维护资源）
```

一份数据，两个入口。你只在一个后台维护，公众号和网站自动同步。

## 文件

| 文件 | 作用 | 要不要改 |
|---|---|---|
| `config.php` | 数据库、Token、后台密码 | **必须改** |
| `install.php` | 一次性建表 + 导入 | 装完删除 |
| `admin.php` | 资源管理后台 | 不用 |
| `wechat.php` | 公众号自动回复 | 不用 |
| `api.php` | 目录页数据接口 | 不用 |
| `index.html` | 前台目录页 | 可选改 `SHOW_LINKS` |
| `lib.php` / `db.php` | 公共逻辑 | 不用 |
| `schema.sql` | 表结构 | 不用 |
| `data.csv` | 初始数据（导入用） | 可替换 |
| `.htaccess` | 保护配置和数据文件 | 不用 |

## 一、建数据库

serv00 面板 → **MySQL** → 新建数据库。

记下三样东西：

- 数据库名，一般形如 `akiknewa_qianmo`
- 用户名，一般就是 `akiknewa`
- 密码（自己设）

## 二、改 config.php

```php
'db' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'akiknewa_qianmo',   // 你建的库名
    'user' => 'akiknewa',          // 数据库用户名
    'pass' => '你的数据库密码',
],
'token'          => '自己定一串字符',   // 公众号后台要填一样的
'catalog'        => 'https://akiknewa.serv00.net/qianmo/',
'admin_password' => '你的后台密码',
'setup_key'      => '一串随机字符',
```

如果 `localhost` 连不上，把 `host` 换成 `127.0.0.1` 再试。

## 三、上传

全部文件传到：

```
/usr/home/你的用户名/domains/akiknewa.serv00.net/public_html/qianmo/
```

文件权限 644，目录 755。

## 四、安装

浏览器打开：

```
https://akiknewa.serv00.net/qianmo/install.php?key=你的setup_key
```

它会自动建表，并在表为空时导入 `data.csv`。页面上会显示导入了多少条、还有哪些配置没改。

装完 **删除 install.php**，并改掉 `setup_key`。

## 五、检查

| 地址 | 期望 |
|---|---|
| `.../qianmo/api.php` | 一段 JSON，`total` 是资源数 |
| `.../qianmo/` | 目录页，能看到卡片 |
| `.../qianmo/admin.php` | 登录页 |
| `.../qianmo/wechat.php?ping=1` | `pong ... \| resources=N` |

`wechat.php?ping=1` 那一行同时验证了 PHP 和数据库，出问题时先看它。

## 六、配置公众号

公众号后台 → 设置与开发 → 基本配置 → 服务器配置：

| 项 | 填什么 |
|---|---|
| URL | `https://akiknewa.serv00.net/qianmo/wechat.php` |
| Token | 与 `config.php` 的 `token` 完全一致 |
| EncodingAESKey | 随机生成或留空 |
| 消息加解密方式 | **明文模式** |

提交后微信会发一次 GET 验证，通过后点「启用」。

> 如果「服务器配置」是灰的，说明订阅号没有这个权限，需要先认证。

## 七、日常维护

打开 `admin.php` 登录，你能做四件事：

**新增**：填关键词、链接、提取码，分类留空会自动归类。保存后公众号立即可用。

**编辑 / 删除**：列表里直接操作。

**导入**：把新 CSV 覆盖 `data.csv`，点「从 data.csv 导入」。同名关键词会更新，不会重复。

**统计**：
- 最常被搜的关键词 → 知道该多做哪类
- 搜了但没命中的词 → 直接就是下一篇选题

## 八、前台目录页

`index.html` 是给用户自己翻的，支持搜索、分类、分页。

顶部有个开关：

```js
var SHOW_LINKS = true;
```

- `true`：卡片直接给链接，用户一步拿到
- `false`：只显示关键词，引导回公众号回复，更适合涨粉

## 九、常见问题

**install.php 报「数据库连接失败」**
用户名、库名、密码三者之一不对。注意 serv00 的库名通常带用户名前缀。

**api.php 返回 `DB_CONNECT_FAILED`**
同上，或数据库还没建。

**公众号回复「系统正在维护」**
`wechat.php` 里数据库或查询抛异常了。访问 `wechat.php?ping=1` 看 `db=FAIL` 还是正常，再看服务器 error_log。

**config.php 改了不生效**
PHP 有 opcache，等一下或重启一下 PHP 进程。多数情况下一分钟内自动生效。

**回复空白**
微信要求 5 秒内响应。如果数据库很慢或网络抖动会超时。看 `wechat.php?ping=1` 的耗时。

**中文乱码**
库和表都必须是 `utf8mb4`。`schema.sql` 里已经指定，手动建表时注意。

## 十、安全

- `config.php` 里有数据库密码和后台密码，`.htaccess` 已经禁止外部访问。如果服务器不认这个规则，把 `config.php` 移到 web 目录之外再改引用路径。
- 后台密码别用弱密码，也别和数据库密码一样。
- 装完删 `install.php`。
- `data.csv` 也已被禁止访问，但里面本来就是公开链接，风险不大。

## 十一、边界

- 这套系统只发**链接**，不发文件。公众号本身不支持发文件。
- 文件仍在百度网盘，下载速度这套系统解决不了，只能靠微云/123 做热数据分流。
- serv00 是免费共享主机，MySQL 有连接数限制，只适合这种轻量场景。

---

# v2 升级（第一期）

## 新增了什么

| 类型 | 文件 |
|---|---|
| 设计系统 | `assets/theme.css`（玻璃拟态 / 暗色模式） |
| 公共脚本 | `assets/app.js`（主题切换、复制、收藏） |
| 布局 | `inc/layout.php`、`inc/card.php` |
| 页面 | `index.php`、`browse.php`、`resource.php`、`me.php` |
| 账号 | `auth.php`（登录 / 注册 / 退出 / 找回 / 重置） |
| 下载跳转 | `go.php`（登录才给真实链接，并记录下载） |
| 数据 | `schema_v2.sql`、`install2.php` |

## 升级步骤

1. **上传**这些新文件（保持目录结构）：

```
index.php  browse.php  resource.php  me.php  auth.php  go.php  api.php
inc/layout.php  inc/card.php
assets/theme.css  assets/app.js
schema_v2.sql  install2.php  .htaccess
```

2. **删除旧的 `index.html`**（否则个别环境仍会优先展示旧页）

3. 访问 `install2.php?key=你的setup_key`，它会建 v2 表并给 `resources` 补字段

4. 打开 `index.php` 看新首页，注册一个账号试流程

5. 确认无误后 **删除 `install2.php`**

## v2 的规则

- **游客**：能看首页、资源库、详情页的标题分类，看不到网盘链接
- **登录用户**：详情页显示链接和提取码，可复制、可跳转、可收藏
- **下载链接**统一走 `go.php?id=`，不直接暴露在 HTML 里，方便统计

## 第二期 / 第三期

- 第二期：投稿、收藏页增强、标签管理
- 第三期：后台仪表盘改版、用户管理、图表

## 找回密码的说明

找回密码依赖 `mail()` 发信。serv00 的发信不保证成功：

- 发成功 → 用户收到重置链接（30 分钟有效）
- 发失败 → 页面提示“请联系管理员”，你在 phpMyAdmin 里改 `users.pass_hash` 或让用户重新注册

如果长期要做，建议后接一个 SMTP 服务（QQ 邮箱 / 阿里云邮件推送）。

