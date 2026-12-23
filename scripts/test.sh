#!/bin/bash
# 프로젝트 시험 실행. 사용: scripts/test.sh [development|production|all] [phpunit 옵션...]
# all 은 두 환경을 동시에 돌린다. 환경마다 컨테이너 안에 코드 복사본(/tmp/template_test_N)·시험 DB(template_test_N)·포트를 따로 두어
# 캐시·업로드·데이터가 섞이지 않는다. 개발 DB·.env.docker 와 작업 트리의 파일은 건드리지 않는다. 시작한 뒤에 고친 코드는 다음 실행에 반영된다.
set -u
cd "$(dirname "$0")/.."
[ -x .dev-vendor/bin/phpunit ] || { echo '먼저 실행: COMPOSER_VENDOR_DIR=.dev-vendor composer install --no-scripts (작업 트리에서는 scripts/worktree-setup.sh)'; exit 2; }
WEB=template-ci3-web-1; DB=template-ci3-db-1
MODE=${1:-all}; [ $# -gt 0 ] && shift
case "$MODE" in development|production|all) ;; *) echo "사용: scripts/test.sh [development|production|all] [phpunit 옵션...]"; exit 2 ;; esac
for name in "$WEB" "$DB"; do
    [ "$(docker inspect -f '{{.State.Running}}' "$name" 2>/dev/null)" = true ] || { echo "컨테이너가 꺼져 있습니다: docker start $DB $WEB"; exit 2; }
done

# 여러 작업 트리의 시험이 한꺼번에 돌아 컴퓨터에 무리를 주지 않게 한 번에 하나만 실행한다 (끝나면 풂, 죽은 잠금은 pid 로 확인)
LOCK=/tmp/template_ci3_test.lock
while ! mkdir "$LOCK" 2>/dev/null; do
    pid=$(cat "$LOCK/pid" 2>/dev/null)
    if [ -n "$pid" ] && ! kill -0 "$pid" 2>/dev/null; then rm -rf "$LOCK"; continue; fi
    echo "다른 시험이 도는 중 ($(cat "$LOCK/who" 2>/dev/null)) — 기다림"; sleep 10
done
echo $$ > "$LOCK/pid"; echo "$PWD" > "$LOCK/who"
OUT=$(mktemp -d)

dbroot() { docker exec -i "$DB" sh -c "mariadb -uroot -p\"\$MARIADB_ROOT_PASSWORD\" $1"; }

# 시험 서버를 멈추고 복사본·시험 DB 를 지운다. [t] 는 pkill 이 자기 명령줄에 걸리지 않게 하는 것
cleanup() {
    docker exec "$WEB" sh -c 'pkill -f "/tmp/[t]emplate_test_"; cd /tmp && rm -rf template_test_*' >/dev/null 2>&1
    echo 'DROP DATABASE IF EXISTS template_test_1; DROP DATABASE IF EXISTS template_test_2;' | dbroot "" >/dev/null 2>&1
}
finish() {
    trap - EXIT INT TERM
    kill $(jobs -p) 2>/dev/null; wait 2>/dev/null
    cleanup; rm -rf "$LOCK" "$OUT"
}
trap finish EXIT
trap 'exit 130' INT TERM

# 커밋하지 않은 파일도 넣고, 무시되는 파일(캐시·로그·업로드)은 넣지 않는다. vendor 는 읽기만 하므로 한 벌을 같이 쓴다
copy_code() {
    export COPYFILE_DISABLE=1
    { git ls-files -coz --exclude-standard -- ':!graphify-out' | while IFS= read -r -d '' f; do [ -e "$f" ] || [ -L "$f" ] && printf '%s\0' "$f"; done; } > "$OUT/files"
    docker exec "$WEB" mkdir -p /tmp/template_test_vendor /tmp/template_test_1 || return
    tar --no-xattrs -cf - --null -T "$OUT/files" | docker exec -i "$WEB" tar -xf - -C /tmp/template_test_1 || return
    tar --no-xattrs -chf - vendor .dev-vendor | docker exec -i "$WEB" tar -xf - -C /tmp/template_test_vendor || return
    docker exec "$WEB" sh -c 'cd /tmp/template_test_1 && ln -sfn /tmp/template_test_vendor/vendor vendor && ln -sfn /tmp/template_test_vendor/.dev-vendor .dev-vendor \
        && ln -sfn /var/www/html/.env.development .env.development && cp -a /tmp/template_test_1 /tmp/template_test_2'
}

run() {
    local env=$1 n=$2; shift 2
    local name=template_test_$n dir=/tmp/template_test_$n port=$((8080 + n)) mail=$((2525 + n))
    local vars=(-e LC_ALL=C.UTF-8 -e TEST_CI_ENV="$env" -e TEST_DB_NAME="$name" -e TEST_PORT="$port" -e TEST_MAIL_PORT="$mail" -e TEST_MAIL_FILE="$dir/mail.txt" -w "$dir")
    echo "=== $env ==="
    { echo "DROP DATABASE IF EXISTS $name; CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci; GRANT ALL ON $name.* TO '$USER_NAME'@'%';"; } | dbroot "" || return 2
    dbroot "$name" < docs/schema/schema.sql || return 2
    dbroot "$name" < docs/schema/seed.sql || return 2

    docker exec -d "${vars[@]}" "$WEB" php -S "127.0.0.1:$port" "$dir/tests/app/router.php" >/dev/null
    docker exec -d "$WEB" php "$dir/tests/app/smtp_sink.php" "$mail" "$dir/mail.txt" >/dev/null
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        docker exec "$WEB" php -r 'exit(@file_get_contents("http://127.0.0.1:'"$port"'/admin/auth")===false && !isset($http_response_header) ? 1 : 0);' && break
        sleep 0.5
    done

    docker exec "${vars[@]}" "$WEB" php tests/app/seed_menu.php || return 2
    docker exec "${vars[@]}" "$WEB" "$dir/.dev-vendor/bin/phpunit" "$@"
}

cleanup
copy_code || { echo '시험할 코드를 컨테이너로 복사하지 못했습니다'; exit 2; }
USER_NAME=$(docker exec "$WEB" sh -c "sed -n 's/^DB_USERNAME=//p' .env.development" | tr -d '\r"')

status=0
if [ "$MODE" = all ]; then
    run development 1 "$@" > "$OUT/1.log" 2>&1 & first=$!
    run production 2 "$@" > "$OUT/2.log" 2>&1 & second=$!
    wait "$first" || status=$?
    cat "$OUT/1.log"
    wait "$second" || status=$?
    cat "$OUT/2.log"
else
    run "$MODE" 1 "$@"; status=$?
fi
exit $status
