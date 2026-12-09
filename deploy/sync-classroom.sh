#!/bin/bash
# +----------------------------------------------------------------------
# | 内网代码同步脚本（运行在内网服务器，以 li 用户执行）
# | 校园网封禁出站 22 端口，使用 HTTP 拉取云端代码包
# | 仅同步 app/route/bin/database/public，保留 runtime、config、vendor、.env
# +----------------------------------------------------------------------

SITE=/var/www/classroom
BASE=http://43.160.248.111/_sync_50dabe1cf7629384
STAMP=$HOME/.classroom_sync_sha

latest=$(curl -fsS --max-time 10 "$BASE/version.txt" 2>/dev/null | tr -d '\r\n ')
[ -n "$latest" ] || exit 0
current=$(cat "$STAMP" 2>/dev/null)
[ "$latest" = "$current" ] && exit 0

TMP=$(mktemp -d /tmp/cls-sync.XXXXXX) || exit 1
trap 'rm -rf "$TMP"' EXIT

curl -fsS --max-time 300 -o "$TMP/code.tar.gz" "$BASE/code.tar.gz" || exit 1
mkdir -p "$TMP/src" || exit 1
tar -xzf "$TMP/code.tar.gz" -C "$TMP/src" || exit 1
[ -d "$TMP/src/app" ] || exit 1

set -e
for d in app route bin database; do
    rsync -r --no-perms --no-times --delete "$TMP/src/$d/" "$SITE/$d/"
done

# assets/uploads/static 属于 www-data，默认保持内网原样
rsync -r --no-perms --no-times --delete \
    --exclude 'assets/' --exclude 'uploads/' --exclude 'static/' \
    "$TMP/src/public/" "$SITE/public/"

# 只有代码包确实包含 static 时才替换，避免把现有静态资源误移走
if [ -d "$TMP/src/public/static" ] && ! diff -rq "$TMP/src/public/static" "$SITE/public/static" >/dev/null 2>&1; then
    OLD="$SITE/public/.static-old-$(date +%s)"
    mv "$SITE/public/static" "$OLD"
    if mv "$TMP/src/public/static" "$SITE/public/static"; then
        echo "$(date '+%F %T') static replaced, old kept at $OLD"
    else
        mv "$OLD" "$SITE/public/static"
        exit 1
    fi
fi

echo "$latest" > "$STAMP"
echo "$(date '+%F %T') synced ${current:-none} -> $latest"
