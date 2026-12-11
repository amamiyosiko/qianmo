#!/bin/sh
# 通用部署脚本
# 用法: ~/deploy.sh <项目名>
#
# 新增项目时，在下面的 case 里加一行目标目录即可。

set -e

APP="$1"
if [ -z "$APP" ]; then
  echo "用法: ~/deploy.sh <项目名>"
  exit 1
fi

case "$APP" in
  qianmo) DST="$HOME/domains/akiknewa.serv00.net/public_html/qianmo" ;;
  # project2) DST="$HOME/domains/xxx.serv00.net/public_html" ;;
  *) echo "未配置的项目: $APP"; exit 1 ;;
esac

SRC="$HOME/apps/$APP"
if [ ! -d "$SRC" ]; then
  echo "仓库不存在: $SRC"
  exit 1
fi

cd "$SRC"
git pull --ff-only

# 复制到网站目录，跳过版本库与本地配置
tar -C "$SRC" \
  --exclude=.git \
  --exclude=tools \
  --exclude=config.php \
  --exclude=data.csv \
  --exclude='*.log' \
  --exclude=.env \
  -cf - . | tar -C "$DST" -xf -

echo "[$APP] deployed $(date '+%F %T')"
