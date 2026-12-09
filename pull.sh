#!/usr/bin/env bash
#
# D 日记 · 服务器一键更新脚本
#
# 用途：在服务器上的项目目录执行，拉取 GitHub 主分支的最新文件并覆盖更新。
#
# 用法：
#   chmod +x pull.sh
#   ./pull.sh
#
# 可选环境变量：
#   REPO_URL    仓库地址，默认 https://github.com/HCl50/D.git
#   BRANCH      分支，默认 main
#   REMOTE      远程名，默认 origin
#   KEEP_CONFIG 默认 1：保留服务器上的 config.local.php（数据库/AI/登录密钥配置）
#   KEEP_PROMPT 默认 1：保留服务器上通过界面编辑过的 system_prompt.txt
#   SKIP_LINT   默认 0：设为 1 可跳过 php -l 语法检查
#
# 示例：完全按仓库覆盖（不保留 config.local.php / system_prompt.txt）
#   KEEP_CONFIG=0 KEEP_PROMPT=0 ./pull.sh
#
# 说明：
#   - upload/ 为用户图片目录，始终保留，不会被覆盖或删除。
#   - 更新后会自动删除统计缓存，使其按新数据重新生成。
#   - 若 PHP 语法检查失败，会自动回滚到更新前的版本。

set -Eeuo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_URL="${REPO_URL:-https://github.com/HCl50/D.git}"
BRANCH="${BRANCH:-main}"
REMOTE="${REMOTE:-origin}"
KEEP_CONFIG="${KEEP_CONFIG:-1}"
KEEP_PROMPT="${KEEP_PROMPT:-1}"
SKIP_LINT="${SKIP_LINT:-0}"

log() {
    printf '[pull] %s\n' "$*"
}

fail() {
    printf '[pull] 错误：%s\n' "$*" >&2
    exit 1
}

gitd() {
    git -c safe.directory="$APP_DIR" "$@"
}

command -v git >/dev/null 2>&1 || fail "未安装 git"

cd "$APP_DIR"
log "项目目录：$APP_DIR"

if [ ! -d .git ]; then
    log "未检测到 .git，初始化仓库"
    gitd init -q
fi

if ! gitd remote get-url "$REMOTE" >/dev/null 2>&1; then
    log "添加远程 $REMOTE -> $REPO_URL"
    gitd remote add "$REMOTE" "$REPO_URL"
fi

BACKUP_DIR="$(mktemp -d)"
restore_backups() {
    if [ "$KEEP_CONFIG" = "1" ] && [ -f "$BACKUP_DIR/config.local.php" ]; then
        cp -p "$BACKUP_DIR/config.local.php" "$APP_DIR/config.local.php"
        log "已保留服务器 config.local.php"
    fi
    if [ "$KEEP_PROMPT" = "1" ] && [ -f "$BACKUP_DIR/system_prompt.txt" ]; then
        cp -p "$BACKUP_DIR/system_prompt.txt" "$APP_DIR/system_prompt.txt"
        log "已保留服务器 system_prompt.txt"
    fi
}

cleanup() {
    rm -rf "$BACKUP_DIR"
}
trap cleanup EXIT

if [ -f "$APP_DIR/config.local.php" ]; then
    cp -p "$APP_DIR/config.local.php" "$BACKUP_DIR/config.local.php"
fi
if [ -f "$APP_DIR/system_prompt.txt" ]; then
    cp -p "$APP_DIR/system_prompt.txt" "$BACKUP_DIR/system_prompt.txt"
fi

BEFORE="$(gitd rev-parse --short HEAD 2>/dev/null || echo none)"
log "当前版本：$BEFORE"

log "拉取 $REMOTE/$BRANCH"
gitd fetch --prune "$REMOTE" "+refs/heads/$BRANCH:refs/remotes/$REMOTE/$BRANCH" \
    || fail "拉取失败，请检查网络或仓库地址"
TARGET="$REMOTE/$BRANCH"
gitd rev-parse --verify "$TARGET" >/dev/null 2>&1 || fail "找不到远程分支 $TARGET"

# 强制同步到远端最新版本；-f 可覆盖服务器上被直接修改过的同名文件
gitd checkout -q -f -B "$BRANCH" "$TARGET"
gitd reset --hard "$TARGET" >/dev/null

# 清理运行时缓存，确保统计按新数据重建
rm -f "$APP_DIR/diary_analysis_cache.json"
mkdir -p "$APP_DIR/upload"

restore_backups

# 语法检查，失败自动回滚
if [ "$SKIP_LINT" != "1" ] && command -v php >/dev/null 2>&1; then
    log "检查 PHP 语法"
    lint_failed=0
    while IFS= read -r -d '' file; do
        if ! php -l "$file" >/dev/null 2>&1; then
            printf '[pull] 语法错误：%s\n' "$file" >&2
            lint_failed=1
        fi
    done < <(find "$APP_DIR" -path "$APP_DIR/.git" -prune -o -name '*.php' -print0)

    if [ "$lint_failed" -ne 0 ]; then
        if [ "$BEFORE" != "none" ]; then
            log "检测到语法错误，回滚到 $BEFORE"
            gitd reset --hard "$BEFORE"
            restore_backups
        fi
        fail "更新失败，已回滚"
    fi
else
    log "跳过 PHP 语法检查"
fi

AFTER="$(gitd rev-parse --short HEAD)"
log "更新完成：$BEFORE -> $AFTER"
gitd log --oneline -1

if [ "$BEFORE" != "none" ] && [ "$BEFORE" != "$AFTER" ]; then
    log "本次变更文件："
    gitd diff --stat "$BEFORE" "$AFTER" | tail -30
fi
