# 从 GitHub 部署

## 红线

1. **`config.php` 不进仓库**。它含数据库密码、后台密码、公众号 Token。
2. **`.git` 目录不能落在 `public_html` 里**。否则 `https://你的域名/.git/config` 可能被直接下载。
3. 仓库放在 `~/qianmo-src`，部署时**复制文件**到 `public_html/qianmo`。

## 第一次设置

在服务器上：

```sh
cd ~
git clone https://github.com/你的用户名/qianmo.git qianmo-src
```

仓库里没有 `config.php`，服务器上原本那份继续用，部署时会被跳过。

建部署脚本：

```sh
cat > ~/deploy-qianmo.sh <<'EOF'
#!/bin/sh
set -e

SRC="$HOME/qianmo-src"
DST="$HOME/domains/akiknewa.serv00.net/public_html/qianmo"

cd "$SRC"
git pull --ff-only

tar -C "$SRC" --exclude=.git --exclude=config.php --exclude=data.csv -cf - . \
  | tar -C "$DST" -xf -

echo "deployed $(date '+%F %T')"
EOF

chmod +x ~/deploy-qianmo.sh
```

## 日常更新

本地改完 → 提交 → 推送：

```sh
git add -A
git commit -m "改了什么"
git push
```

服务器上：

```sh
~/deploy-qianmo.sh
```

## 回滚

服务器上查看历史：

```sh
cd ~/qianmo-src && git log --oneline -10
```

退回某个版本：

```sh
cd ~/qianmo-src
git checkout <commit-id>
~/deploy-qianmo.sh
```

回到最新：

```sh
git checkout main
~/deploy-qianmo.sh
```

## 注意

- **`install*.php` 不在仓库里**。它们能建表、能导数据，留在服务器上是后门。新环境建库直接用 phpMyAdmin 依次导入 `schema.sql`、`schema_v2.sql`、`schema_v3.sql`。
- 部署脚本**不会删除**服务器上多余的文件，只会覆盖同名文件。删文件要手动。
- `config.php` 和 `data.csv` 永远以服务器上的为准，不会被仓库覆盖。
- 部署后如果页面异常，先在服务器上 `php -l` 检查语法：

```sh
cd ~/domains/akiknewa.serv00.net/public_html/qianmo
for f in *.php inc/*.php; do php -l "$f"; done
```

## 目录结构

```
qianmo/
├── index.php / browse.php / resource.php   前台
├── auth.php / me.php / submit.php          账号与投稿
├── admin.php + inc/admin_pages.php         后台
├── wechat.php                              公众号回调
├── go.php                                  下载跳转
├── api.php                                 收藏接口
├── backup.php                              数据库备份
├── lib.php / db.php                        公共库
├── inc/layout.php / inc/card.php           布局与卡片
├── assets/theme.css / assets/app.js        设计系统
├── schema*.sql                             表结构
├── config.example.php                      配置模板
├── .htaccess                               访问控制
└── OPERATIONS.md / DEPLOY.md               运维与部署
```
