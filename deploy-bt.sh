#!/bin/sh
# Run from the existing Compose directory, after unpacking into watchdog-cn/.
set -eu
root=$(pwd)
src=$(cd "$(dirname "$0")" && pwd)
[ -f "$root/docker-compose.yml" ] && [ -f "$root/.env.local" ] || { echo '请在原宝塔 Compose 目录中执行'; exit 1; }
[ "$root" != "$src" ] || { echo '请将源码解压到独立子目录'; exit 1; }
export WATCHDOG_SOURCE="$src"
current=$(docker compose ps -q domainwatchdog)
[ -n "$current" ] || { echo '请先启动原 domainwatchdog 服务'; exit 1; }
base=$(docker inspect -f '{{.Image}}' "$current")
compose() { docker compose -f docker-compose.yml -f "$src/docker-compose.override.yml" "$@"; }
if [ -f docker-compose.override.yml ]; then
    compose() { docker compose -f docker-compose.yml -f docker-compose.override.yml -f "$src/docker-compose.override.yml" "$@"; }
fi
compose config --quiet
if [ -f "$src/public/build/entrypoints.json" ] && docker exec "$current" cat /app/composer.lock | tr -d '\r' | cmp -s - "$src/composer.lock"; then
    docker tag "$base" watchdog-local:previous
    docker build --pull=false -f "$src/Dockerfile.upgrade" -t watchdog-local:cn "$src"
else
    echo '依赖版本不同或缺少前端产物，使用完整构建'
    compose build domainwatchdog
fi
umask 077
backup="watchdog-$(date +%Y%m%d-%H%M%S).dump"
docker compose exec -T database sh -c 'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$backup"
compose run --rm --no-deps --entrypoint php domainwatchdog bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
compose up -d --no-deps --no-build domainwatchdog php-worker
if [ ! -e docker-compose.override.yml ]; then
    printf '%s\n' 'services:' '    domainwatchdog:' '        image: watchdog-local:cn' '        pull_policy: never' '    php-worker:' '        image: watchdog-local:cn' '        pull_policy: never' > docker-compose.override.yml
fi
compose ps
