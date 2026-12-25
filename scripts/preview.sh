#!/bin/bash
# 작업 트리(v4·이슈 브랜치)의 화면을 브라우저로 보는 임시 서버. 사용: scripts/preview.sh [up [--editor[=publish]]|down]   주소: http://127.0.0.1:8090/admin
# localhost:8080 은 원래 체크아웃(v3)만 보여 주므로, 실행한 작업 트리를 다른 포트에 띄운다.
#  - DB: 개발 DB(template)를 복사한 template_preview. 업로드 파일도 복사본이라 저장·삭제해 봐도 개발 자료는 바뀌지 않는다. 로그인 계정은 개발 DB 와 같다.
#    원래 체크아웃에 없는 docs/migrations/*.sql 은 이 복사본에만 적용한다(이미 개발 DB 에 적용했어도 다시 실행할 수 있게 쓴다)
#  - 8090 을 다른 세션이 쓰고 있으면 PREVIEW_PORT=8091 scripts/preview.sh up 처럼 띄운다(DB 복사본도 따로). 내릴 때도 같은 값을 준다
#  - up 을 다시 하면 복사부터 새로 한다(전에 입력한 것은 사라짐). down 은 컨테이너와 복사본을 지운다
#  - 주소는 127.0.0.1 로 연다: localhost 로 열면 8080 과 쿠키를 같이 써서 서로 로그아웃된다
#  - 메일·문자·S3·결제 등 바깥 서비스 값은 비운다. 여기 없는 이름의 키를 더 쓰는 프로젝트는 아래 sed 에 더한다
#  - 시각 빌더(화면 편집기)는 up --editor 로 켠다: 이 컨테이너에만 PAGE_EDITOR=file 을 넣고, 초안 표가 없으면 복사본에 만든다. 주소는 /admin/pageEditor
#    up --editor=publish 는 고객사 단계(블록의 값만 고치고 게시)다. 게시 표도 만든다. 개발자 초안이 남아 있으면 그 화면은 버린 뒤에 고친다
#  - 비밀번호 없이 보기: http://127.0.0.1:8090/preview-login 을 열면 시스템 관리자로 로그인된다. 이 컨테이너에만 있는 주소다(preview-login.php)
set -eu
cd "$(dirname "$0")/.."
WEB=template-ci3-web-1; DB=template-ci3-db-1; PORT=${PREVIEW_PORT:-8090}
case "$PORT" in
    8090) NAME=template-ci3-preview; DBNAME=template_preview ;;
    809[1-9]) NAME=template-ci3-preview-$PORT; DBNAME=template_preview_$PORT ;;
    *) echo 'PREVIEW_PORT 는 8090~8099 입니다'; exit 2 ;;
esac
MAIN=$(git worktree list --porcelain | sed -n '1s/^worktree //p')

dbroot() { docker exec -i "$DB" sh -c "$1"; }
down() {
    docker rm -fv "$NAME" >/dev/null 2>&1 || true
    dbroot 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS '"$DBNAME"'"'
}

EDITOR_MODE=
case "$*" in
    down) down; echo '내렸습니다'; exit 0 ;;
    ''|up) ;;
    'up --editor') EDITOR_MODE=file ;;
    'up --editor=publish') EDITOR_MODE=publish ;;
    *) echo '사용: scripts/preview.sh [up [--editor[=publish]]|down]'; exit 2 ;;
esac

case "${PWD#"$MAIN"}" in
    /.claude/worktrees/*) ;;
    *) echo "작업 트리 안에서 실행합니다(원래 체크아웃은 http://localhost:8080/admin): $PWD"; exit 2 ;;
esac
[ "$(docker inspect -f '{{.State.Running}}' "$WEB" "$DB" 2>/dev/null | sort -u)" = true ] || { echo '먼저 실행(원래 체크아웃에서): docker compose -f docker/docker-compose.yml up -d'; exit 2; }
# 파생 프로젝트가 템플릿 compose 를 잘못 띄운 상태면 남의 DB 를 복사하게 된다
SRC=$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}' "$WEB")
[ "$SRC" = "$MAIN" ] || { echo "$WEB 가 다른 폴더를 마운트하고 있습니다: $SRC"; exit 2; }

down
dbroot 'set -e; trap "rm -f /tmp/preview.sql" EXIT; export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    mariadb -uroot -e "CREATE DATABASE '"$DBNAME"' CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci; GRANT ALL ON '"$DBNAME"'.* TO \"$MARIADB_USER\"@\"%\""
    mariadb-dump -uroot --single-transaction "$MARIADB_DATABASE" > /tmp/preview.sql
    mariadb -uroot '"$DBNAME"' < /tmp/preview.sql'
for file in docs/migrations/*.sql; do
    [ -e "$MAIN/$file" ] && continue
    echo "복사본에 적용: $file"
    dbroot 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot '"$DBNAME" < "$file" >/dev/null
done

# 원래 체크아웃에 파일만 있고 개발 DB 에는 아직 실행하지 않은 경우
if [ -n "$EDITOR_MODE" ] && [ -z "$(dbroot 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -N '"$DBNAME"' -e "SHOW TABLES LIKE '"'tbl_page_draft'"'"')" ]; then
    echo '복사본에 적용: docs/migrations/2026-12-24-page-draft.sql'
    dbroot 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot '"$DBNAME" < docs/migrations/2026-12-24-page-draft.sql >/dev/null
fi
if [ "$EDITOR_MODE" = publish ]; then
    # 둘 다 다시 실행해도 된다
    for file in docs/migrations/2026-12-25-page-publish.sql docs/migrations/2026-12-25-page-editor-menu.sql; do
        dbroot 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot '"$DBNAME" < "$file" >/dev/null
    done
fi

# vendor·.env.development 는 작업 트리에서 ../../../ 링크라 컨테이너 안에서는 /vendor·/.env.development 를 가리킨다
mkdir -p public/uploads
UPLOADS=(); [ -d "$MAIN/public/uploads" ] && UPLOADS=(-v "$MAIN/public/uploads:/src/uploads:ro")
docker run -d --name "$NAME" --network "$(docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}' "$WEB")" -p "127.0.0.1:$PORT:80" \
    -v "$PWD:/var/www/html" -v "$MAIN/vendor:/vendor:ro" -v "$MAIN/docker/.env.docker:/src/env:ro" -v "$PWD/scripts/preview-login.php:/src/preview-login.php:ro" ${UPLOADS[@]+"${UPLOADS[@]}"} \
    -e EDITOR_MODE="$EDITOR_MODE" -v /var/www/html/public/uploads -v /var/www/html/application/cache \
    "$(docker inspect -f '{{.Config.Image}}' "$WEB")" sh -c '
        sed "s/^DB_DATABASE=.*/DB_DATABASE='"$DBNAME"'/; s/^\(MAIL_\|AWS_\|NCLOUD_\|SMS_\|KCP_\|IMPORT_\|NAVER_PAY_\|CHANNELTALK_\|MIX_PUSHER_\)\([A-Z0-9_]*\)=.*/\1\2=/" /src/env > /.env.development
        grep -q "^DB_DATABASE='"$DBNAME"'\$" /.env.development || { echo "env 에 DB_DATABASE 줄이 없습니다 - 개발 DB 를 쓰지 않도록 멈춥니다"; exit 1; }
        sed -i "/^PAGE_EDITOR=/d" /.env.development && printf "\nPAGE_EDITOR=%s\n" "$EDITOR_MODE" >> /.env.development
        printf "Alias /preview-login /src/preview-login.php\n<Files preview-login.php>\nRequire all granted\n</Files>\n" > /etc/apache2/conf-enabled/preview-login.conf
        [ -d /src/uploads ] && cp -R /src/uploads/. /var/www/html/public/uploads/
        chown -R www-data:www-data /var/www/html/public/uploads /var/www/html/application/cache
        exec apache2-foreground' >/dev/null

for _ in $(seq 20); do
    code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/admin/auth" || true)
    [ "$code" = 200 ] && { [ -z "$EDITOR_MODE" ] || echo "화면 편집기: /preview-login 을 연 뒤 http://127.0.0.1:$PORT/admin/pageEditor"; echo "떴습니다: http://127.0.0.1:$PORT/preview-login (비밀번호 없이 관리자로) 또는 /admin  ($(git rev-parse --abbrev-ref HEAD) $(git rev-parse --short HEAD)). 끝나면: scripts/preview.sh down"; exit 0; }
    sleep 1
done
echo "화면이 열리지 않습니다(응답 $code). docker logs $NAME 을 보세요"; exit 1
