# 새 프로젝트 골격 (template_ci3 기반)

template_ci3 v3 로 새 프로젝트를 시작할 때의 골격 체크리스트다. ai-collab `ai-collab-structure.md` §8 "빌더 경로"에서 이 문서를 가리킨다.
"안녕 빌더 프로젝트" 세션이 이 체크리스트(1~8)까지 하고 프로젝트를 담당 세션에 넘긴다. 엔티티 설계·화면·운영 배포는 담당 세션이 한다.

실제 예: koreadesk(`~/Programming/Projects/koreadesk`, `docs/koreadesk-setup.md`), bizsoft-mig.

## 0. 받을 것

- 프로젝트 이름(저장소·DB·도커 이름에 씀), 원격 저장소 주소, 고객 프로젝트 여부
- ai-collab("Collab 기능 보강")에 `[요청] 새 빌더 프로젝트 등록`을 보낸다: 경로, 원격, 고객 프로젝트 여부, 기반 커밋(아래 1)

## 1. 저장소 만들기

템플릿을 복제해 원격만 바꾼다. 템플릿 이력을 그대로 가져가야 나중에 merge 로 템플릿 변경을 받을 수 있다.

감사를 통과한 가장 최근 태그(`v3.N`, [template-audit.md](template-audit.md))에서 시작하는 것이 기본이다. v4 브랜치가 생긴 뒤에도 새 프로젝트는 v3 에서 시작한다(2026-12-03 사용자 결정, [template-audit.md](template-audit.md) 1-1). 태그 뒤 코드 변경이 필요하면 그 변경은 감사 전이라는 것을 `docs/<프로젝트>-setup.md` 에 적는다(설계 공격에서 그 부분을 줄이지 않는다). 아직 태그가 없으면 v3 최신에서 시작한다.

```bash
git clone -b v3 https://github.com/pensivetraveler/template_ci3.git <프로젝트>
cd <프로젝트>
git remote rename origin upstream
git remote set-url --push upstream DISABLED      # 템플릿으로 잘못 push 하지 않게
git remote add origin <새 원격 주소>
git push -u origin v3                             # 기본 브랜치 이름은 프로젝트가 정한다(main 등)
```

### 기반 커밋 적기

`docs/<프로젝트>-setup.md`(프로젝트 메모) 맨 위에 적는다. 템플릿 변경을 받을 때마다 고친다.

```markdown
- 템플릿: template_ci3 v3 `<커밋>` (감사 단계 `v3.N` 또는 "감사 전", YYYY-MM-DD 기준). 받는 법: `git fetch upstream && git merge upstream/v3`
```

커밋은 `git rev-parse --short upstream/v3` 로 확인한다.

## 2. CLAUDE.md

새 저장소 루트의 `CLAUDE.md` 에 다음 줄을 넣는다(없으면 만든다).

```markdown
## 템플릿에서 온 코드
- 이 저장소는 template_ci3 v3 기반이다(기반 커밋: docs/<프로젝트>-setup.md).
- 템플릿에서 온 코드(application/core·libraries·helpers·traits·hooks, views/builder, public/assets/builder, config/extra/builder 등)에서
  템플릿에도 고쳐야 할 문제를 찾으면, 여기서 우회하더라도 "안녕 빌더 프로젝트" 세션에 `[요청 #<세션 약칭>-<번호>]` 로 알린다.
  템플릿에 반영되면 merge 로 받고 우회를 지운다.
```

## 3. 의존성

```bash
composer install --no-dev --no-scripts
npm ci            # 화면 스크립트 lint 용 (npm run lint)
```

## 4. 로컬 서버 (docker)

템플릿의 `docker/docker-compose.yml` 은 이름 `template-ci3`, 포트 8080·3307 을 쓴다. **그대로 띄우면 템플릿 검증 서버와 컨테이너가 겹친다**(같은 이름이면 다른 저장소의 컨테이너를 바꿔 버린다). 프로젝트마다 다음을 바꾼다.

| 파일 | 바꿀 것 |
|---|---|
| `docker/docker-compose.yml` | `name:` 을 프로젝트 이름으로, web 포트(8080→ 다른 번호), db 포트(3307→ 다른 번호), DB 이름·계정 |
| `docker/init-env.sh` | `APP_NAME`, `APP_URL`(바꾼 포트), `DB_DATABASE`·`DB_USERNAME`·`DB_PASSWORD` |
| `scripts/test.sh` | `WEB=`·`DB=` 컨테이너 이름(`<name>-web-1`, `<name>-db-1`) |
| `docker/php/Dockerfile` | 운영 PHP 와 다르면 버전 (템플릿은 PHP 7.4) |
| `docker/docker-compose.yml` db 이미지 | 운영 DB 와 같은 계열·버전 (템플릿은 MariaDB 10.11) |

koreadesk 는 compose 파일을 따로(`docker/koreadesk-compose.yml`, 8081·3308) 두었다. 어느 쪽이든 템플릿 서버와 이름·포트가 겹치지 않으면 된다. **따로 둔 경우 템플릿 `docker/docker-compose.yml` 로는 띄우지 않는다** — 템플릿을 merge 하면 이 파일이 템플릿 값(name `template-ci3`)으로 남아 있어, 그대로 `up` 하면 템플릿 검증 서버 컨테이너를 바꿔 쓴다(2026-12-11 koreadesk 에서 있었음).

```bash
docker/init-env.sh                                # docker/.env.docker 생성 (키 새로 만듦, 커밋하지 않음)
docker compose -f docker/docker-compose.yml up -d --build
```

## 5. 환경 설정 (.env)

- `.env.example` 을 복사해 `.env.development` / `.env.production` 을 만든다. `.env.*` 는 커밋하지 않는다. 로컬 docker 는 `docker/.env.docker` 가 `.env.development` 자리에 겹쳐진다.
- 필수: `ENCRYPTION_KEY`(`hex:` + 64자리), `JWT_KEY`, `DB_*`, `APP_URL`, `IS_ADMIN=1`(관리자 화면을 쓰면. 없으면 /admin 이 404)
- 거의 항상 켜는 것: `CACHING_MENU=true` — 시스템 관리자가 아닌 계정(USR001·USR002)을 쓰려면 필요하다. false 면 메뉴 권한이 없어 무한 redirect 가 난다
- 프로젝트가 정할 것: `PASSWORD_DECRYPTABLE`, `MAIL_*`, `AWS_*`(S3), `WEB_AUTH_API`·`SIGNUP_USER_CD`(사용자 페이지에 로그인·회원가입이 있을 때만. 가입 등급은 `USR010`, [api-hooks.md](builder/api-hooks.md) 8-4), `CSP_REPORT_ONLY`/`CSP_ENFORCE`(아래 CSP)
- 시각 빌더: `PAGE_EDITOR` 는 비워 둔다(닫힘). 개발 서버에서 쓸 때만 `file` 로 켜고, 기존 DB 면 먼저 `docs/migrations/2026-12-24-page-draft.sql` 을 실행한다. `file` 은 운영에서 켜지지 않는다. 고객사가 운영에서 글을 직접 고치게 하려면 `publish` 로 켠다: 표와 메뉴 migration, 등급에 권한 주기, 끄는 법은 [v6-visual-builder.md](builder/v6-visual-builder.md) 9장 V9. 순서와 고객사에 줄 사용 안내는 [page-editor-guide.md](builder/page-editor-guide.md)
- CSP(Content-Security-Policy): 템플릿 기본은 `CSP_REPORT_ONLY=true`(보고 모드 — 막지 않고 위반을 **브라우저 콘솔에만** 보인다. 서버로 모으는 report-uri 는 없다). `CSP_ENFORCE=true` 면 실제로 막는다. 정책은 `common_helper` `csp_policy()`, 한 화면에만 출처를 더하려면 컨트롤러 메서드에서 `$this->cspExtra`(`.env.example` 주석).
  - 운영에서 차단 모드를 켤지는 파생 프로젝트가 정한다(2026-12-03 사용자 결정: 템플릿은 보고 모드 기본 유지, bizsoft 운영은 끈 채로 둠). 켜려면: ① 개발 서버에서 `CSP_ENFORCE=true` 로 로그인·목록·등록/수정·편집기와 프로젝트가 더한 화면(외부 CDN·동영상·지도·iframe)을 열어 콘솔 위반 0 을 확인 → ② 위반은 정책을 넓히지 말고 그 화면의 `cspExtra` 로 → ③ 운영 환경값에 `CSP_ENFORCE=true` 를 넣고 배포, 문제가 나면 값을 지워 되돌린다.
  - 켜도 남는 약점(v3.0 감사 영역 4 에서 medium 이하로 보류, `docs/template-audit.md`): script/style/font 의 `https://cdnjs.cloudflare.com` 전체 허용, `img-src https:` 전체, `style-src 'unsafe-inline'`. 즉 스크립트 nonce 로 인라인 주입은 막지만 cdnjs 의 다른 라이브러리 경로, 외부 이미지, 인라인 스타일은 막지 못한다. 출력 이스케이프가 1차 방어다.
- 각 키 설명은 `.env.example` 주석과 README "환경 설정"

## 6. DB와 설치 화면

1. docker 는 빈 볼륨으로 처음 뜰 때 `docs/schema/schema.sql` → `seed.sql` 을 실행한다. 다른 서버는 직접 같은 순서로 실행한다.
2. `http://localhost:<포트>/admin/auth` 를 열면 설치 화면이 나온다. 시스템 관리자(USR000)를 만든다. 설치 화면은 개발 환경에서만 열린다 — 운영 서버는 표를 만든 뒤 `php scripts/create-admin.php`(docker 면 `docker exec -it <웹 컨테이너> php scripts/create-admin.php`)로 USR000 을 만든다 — `.env.production` 을 읽고 아이디·이름·메일·비밀번호를 묻는다(비밀번호는 화면에 안 보임, 이미 있으면 만들지 않음). 개발에서 설치한 DB 를 옮겨도 된다. 관리자 없는 DB 로 띄우면 503. `PASSWORD_DECRYPTABLE=true` 설치는 이 스크립트를 쓰지 않는다.
3. 테스트 계정은 `docker/.env.docker` 의 `TEST_ADMIN_ID`·`TEST_ADMIN_PASSWORD` 에 적어 둔다(커밋하지 않음).
4. 프로젝트 전용 표·컬럼은 `docs/migrations/<YYYY-MM-DD>-<프로젝트>-<주제>.sql` 로 만든다. 템플릿의 `schema.sql` 은 고치지 않는다(템플릿 merge 때 충돌). 규칙은 `docs/schema/README.md`

## 7. 첫 엔티티

순서는 **문서(규칙) → 설정 → 문서(표) → 화면**이다. 엔티티 문서에 규칙만 먼저 적고, `resource_create` 로 설정을 만든 뒤 `doc_sync` 로 표를 채운다. 양식은 [docs/spec/](spec/README.md) 에 있다.

1. **문서**: `docs/spec/prd.md`(요구)와 `ia.md`(사용자 종류, 만들 화면)를 채운다. 게시판을 쓰지 않으면 보기 `boards.md` 는 지운다.
   엔티티마다 `_entity.md` 를 복사해 업무 규칙을 적는다. 표 자리는 비워 둔다.
2. **설정**: 고를 모델이 있으면 `custom_callables.php` 에 먼저 적고, 리소스 JSON 을 `resource_create`([resources.md](builder/resources.md) 16장)로 미리 본 뒤 `apply` 한다. 설정과 컨트롤러 뼈대가 생기고 시스템 관리자에게만 열린다. `resource_check admin` 이 error 0 이면 `doc_sync` 로 표를 채우고 사용자가 그 표로 칸과 화면을 확인한다. 고칠 것은 설정에서 고친다. 설정을 손으로 써도 된다. 그때는 컨트롤러를 만들 때까지 `nav` 를 적지 않는다.
3. **화면**: 아래 표의 나머지(표의 migration(6장)·모델·API·업로드 설정·업무 규칙·시험)를 만들고, 확인한 뒤 연다(16장의 "여는 법").
4. **사용자 페이지**: `page_create web` 으로 만들고 편집기로 채운다([page-editor-guide.md](builder/page-editor-guide.md) 2부). `web/…` 자리가 있는 엔티티 문서는 페이지가 생긴 뒤에 `doc_sync` 를 다시 돌린다.

README "엔티티 추가하기"의 표(모델·관리자 컨트롤러·API 컨트롤러·route·form·list·nav·언어·고를 모델·업로드)를 따른다. 이 순서로 작은 사이트를 끝까지 만들어 본 기록은 [v8-trial.md](builder/v8-trial.md) 다. 설정 상세는 `docs/builder/`.

- 엔티티 설정은 나눠 쓰기(`config/extra/admin/admin_*_config.php`)와 엔티티 한 파일(`config/extra/admin/resources/<entity>.php`) 둘 다 된다. 새 프로젝트 엔티티는 한 파일이 merge 충돌이 적다. `docs/builder/resources.md`
- 쓰지 않는 템플릿 메뉴(게시판·업체·Projects 등)는 `admin_nav_config.php` 에서 빼고, 메뉴 관리에서 초기화한다(초기화하면 메뉴 권한 행이 지워지므로 권한을 다시 준다)
- 로그인 뒤 첫 화면은 `admin_base_config` 의 `loggedInRedirect`
- `/app`(`controllers/app/Common.php`)은 앱 로그인 예시이고 404 로 닫혀 있다. 인증 없이 요청의 `userId` 로 토큰을 만들기 때문이다. 쓰려면 `index()` 에 아이디·비밀번호 확인을 넣은 뒤 `config/extra/custom_config.php` 의 `$config['app_login_example'] = true;` 로 연다. `controllers/app/` 에 따로 만든 컨트롤러(예: `/app/member`)는 이 값과 관계없이 열린다
- 관리자 화면에 로그인할 수 있는 등급은 `admin_base_config` 의 `allowedUserCds`(기본 USR000~USR002). 업무 등급(영업·출고 등)을 새로 만들어 메뉴 권한으로 쓰면 그 코드를 더한다 — 없으면 로그인 직후 로그아웃되고(`WEB_AUTH_API` 를 켰으면 첫 화면 `/` 로 간다. 첫 주소가 관리자 화면(`default_platform`)이면 그대로 로그아웃) 관리자 API 도 403 이다. 이 등급은 `is_admin` 이 아니라서, 메뉴와 연결되지 않은 API 는 403 이다(메뉴 권한 검사 3번)

## 8. 확인하고 넘기기

```bash
npm run lint
scripts/test.sh all          # 시험 DB 를 새로 만들어 단위·통합 시험 (개발·운영 모드)
```

- 설치 화면 → 로그인 → 첫 엔티티 목록·등록·수정 화면이 브라우저에서 열리는지 본다
- 첫 커밋(4~7 의 변경)을 push 하고, 기반 커밋과 담당 세션 이름을 ai-collab 에 알린다. 여기까지가 골격이다

## 템플릿 변경 받기 (core 동기화)

v4.0 에서 v5 로 올릴 때는 [upgrade-v5.md](upgrade-v5.md) 의 순서를 따른다(DB 변경과 켜는 법). v5.0 에서 v6 는 [upgrade-v6.md](upgrade-v6.md). v6.0 에서 v7, v7.0 에서 v8 은 코드만 합치면 된다. DB·`.env`·설정에서 바꿀 것이 없다. v8 의 `resource_check` 는 `public.where` 의 숫자 칸에 숫자가 아닌 값을 적은 것도 error 로 알린다.

```bash
git fetch upstream
git merge upstream/v3        # 충돌은 프로젝트 쪽 변경을 살려 푼다
scripts/test.sh all
```

- merge 뒤 `docs/<프로젝트>-setup.md` 의 기반 커밋을 고친다. merge 커밋 메시지에 템플릿 커밋 범위와 요약을 적는다(예: `Merge upstream/v3: 템플릿 5169d41 (WEB 업로드 오류 500 수정)`)
- 템플릿 이력이 없는 저장소(복제하지 않고 파일만 가져온 경우)는 `git diff <이전 기반>..<새 기반>` 을 템플릿에서 만들어 적용하고, 커밋 메시지를 `core: <이전>..<새>(요약)` 로 적는다(bizsoft 방식)
- 서버별로 갈라진 파일(서버에만 있는 코드가 든 `MY_Hooks.php` 등)은 merge 로 덮지 말고 차이만 손으로 옮긴다

## 배포할 때 알아 둘 것

- `docs/`·`docker/`·`tests/` 는 서버에 올리지 않는다(`docs/` 의 SQL 이 웹으로 보일 수 있다)
- 쓰기 권한: `application/cache/`, `application/logs/`, `application/uploads/`, `public/temps/`
- nginx 면 `application/` 차단을 서버 설정으로 한다(Apache 는 `.htaccess` 가 막음)
- 운영은 `CI_ENV=production` 을 서버 설정으로 준다(저장소의 `.htaccess` 는 development)
- `PAGE_EDITOR=publish` 인 서버는 배포할 때마다 `php index.php module/cli page_overrides web` 으로 고객사가 고친 값의 원본이 바뀌었는지 본다. 종료 코드 0 없음, 2 있음(고객사에 알림), 그 밖은 확인 못 함([builder/resources.md](builder/resources.md) 14장)

nginx 예시(Apache 의 `.htaccess` 가 하던 차단과 index.php 로 넘기기). 경로·PHP-FPM 주소는 서버에 맞춘다.

```nginx
root /var/www/app;
index index.php;
# 코드·설정·비공개 업로드(application/uploads)·CI 본체는 웹으로 열지 않는다
location ~* ^/(application|system|docs|docker|tests|scripts|logs|graphify-out|vendor|node_modules)(/|$) { return 404; }
location ~ /\.(?!well-known) { return 404; }          # .env·.git 등
location ~* \.(md|lock|bak|sql|sh|dist)$ { return 404; } # composer.lock·README·phpunit.xml.dist 등
location ~* ^/(composer|package|package-lock)\.json$|^/phpunit\.xml$ { return 404; }
location ~* ^/public/.*\.(php[0-9]*|phtml|phar|pht)$ { return 404; } # public 아래 PHP 류는 실행하지 않는다 — 아래 \.php$ 보다 먼저
location / { try_files $uri $uri/ /index.php$is_args$args; }
location ~ \.php$ {
    try_files $uri =404;
    fastcgi_pass unix:/run/php/php-fpm.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_param CI_ENV production;
    fastcgi_param HTTP_AUTHORIZATION $http_authorization;   # REST API 키·토큰 (Apache 의 SetEnvIf 와 같은 일)
}
```

### 운영 배포 확인 목록

템플릿에서 로컬로는 확인했지만 운영 서버에서만 볼 수 있는 것들이다(빌더-9, 2026-12-03). 첫 운영 배포 때 이 순서로 보고 결과를 `docs/<프로젝트>-setup.md` 에 적는다.

로컬에서 확인한 것: `scripts/test.sh all`(개발·운영 모드), 운영 모드 + `CSP_ENFORCE` 로 관리자 화면 전체, 다음 주소 검색(검색·결과 선택), 파일 편집기(표시·저장·이미지 교체, Chrome)를 브라우저로 열어 CSP 위반 없음, 비공개 업로드 직접 접근 차단(Apache), 메뉴 마이그레이션(`2026-11-01-user-cfg-*`) 두 번 실행해도 한 번만 반영.

1. **운영 모드**: 없는 주소(`/admin/없는화면`)가 404 화면이고 경로·SQL·스택이 보이지 않는다. 응답 헤더에 `Strict-Transport-Security`·`X-Frame-Options`·`X-Content-Type-Options`·`Referrer-Policy` 가 있다(`curl -I https://<도메인>/admin/auth`). 화면 아래에 CI 프로파일러가 없다.
2. **CSP**: 처음에는 `CSP_REPORT_ONLY=true` 로 배포해 브라우저 개발자 도구 콘솔의 위반을 며칠 본다. 프로젝트가 더한 외부 스크립트·iframe(지도, 결제, 분석 도구 등)은 컨트롤러 `$this->cspExtra` 로 더한다. 위반이 없으면 `CSP_ENFORCE=true`.
3. **주소 검색(다음 우편번호)**: 주소 칸이 있는 화면에서 검색 → 결과 선택 → 우편번호·주소가 채워지고 상세주소로 커서가 간다. 스크립트는 `t1.kakaocdn.net`, 검색 창 iframe 은 `postcode.map.kakao.com` 이다(CSP 에 둘 다 있음). 옛 `t1.daumcdn.net` 은 CSP 에서 뺐다(2026-12-20 종료 예정) — 그 주소를 쓰는 화면이 있으면 CSP 를 켰을 때 막히므로 바꾼다.
4. **메일(SMTP)**: 운영 `MAIL_*` 로 비밀번호 재설정 메일이 실제로 온다(`MAIL_PORT` 465 는 `MAIL_ENCRYPTION=ssl`, 587 은 `tls` 짝 확인). 링크가 `https://<도메인>` 이고 한 번 쓰면 다시 쓸 수 없다. 사용자 페이지에 로그인이 있으면 `/auth/findId`·`/auth/findPassword` 의 메일도 본다. 실패하면 `tbl_log_email` 의 `debug_message` 를 본다.
5. **마이그레이션**: 운영 DB 에 `docs/migrations` 를 날짜 순으로, 메뉴 행이 이미 있는 DB 에서 실행한다. 메뉴 SQL 뒤에는 `application/cache/menu_done` 을 지운다.
6. **비공개 업로드**: `'private' => true` 칸에 올린 파일을 로그아웃 상태로 `https://<도메인>/application/uploads/...` 로 열면 404/403, 화면의 내려받기 링크(`.../downloader/{file_id}`)는 로그인·권한이 있을 때만 받아진다.
7. **S3·CDN**(`AWS_*` 를 쓸 때): 공개 업로드 URL 이 CDN 주소로 열리고, 버킷·CDN 에서 `application/uploads/` 경로는 막혀 있다(버킷 정책 또는 CDN 경로 차단). 버킷 목록 보기(ListBucket)가 익명으로 열리지 않는다.
8. **파일 편집기**(`file_editor_roots` 를 쓰는 프로젝트만): `CSP_ENFORCE=true` 인 화면에서 Chrome·Safari 로 편집기가 뜨고(Monaco, cdnjs), JSON·CSS 저장, 이미지 교체가 된다. JSON 문법 오류는 오류만 뜨고 파일이 바뀌지 않는다.
9. **웹 루트**: 저장소 루트를 웹 루트로 쓰면 `docs`·`tests`·`scripts`·`docker`·`logs` 와 `public` 아래 PHP 가 웹으로 열리지 않는지 본다(Apache 는 `.htaccess`, nginx 는 위 예시). 예: `curl -I https://<도메인>/docs/schema/seed.sql` 이 403·404. 운영 이미지에서 이 폴더들을 빼면 가장 확실하다.
10. **검색 엔진**: `https://<도메인>/robots.txt` 에 `Disallow: /` 한 줄만 있으면 `CI_ENV` 가 `production` 이 아니다(검색에서 모두 빠진다). `Sitemap:` 줄이 없으면 `.env` 의 `APP_URL` 이 비었다. `/sitemap.xml` 의 주소 몇 개를 로그아웃한 채 열어 본다([builder/components.md](builder/components.md) 7-18).

## 파생 프로젝트 (core 동기화 기준점)

템플릿 변경을 보낼 때, 감사 계기(파생 프로젝트 운영 배포 전, [template-audit.md](template-audit.md) 2)를 판단할 때 본다. 프로젝트가 템플릿 변경을 받으면 담당 세션이 알려 주고 이 표를 고친다. 전체 장부는 ai-collab `docs/projects.md`.

| 프로젝트 | 저장소 | 담당 세션 | 받는 방식 | 기반 커밋 (받은 날) |
|---|---|---|---|---|
| koreadesk (외주개발) | `~/Programming/Projects/koreadesk` | "koreadesk 외주 개발" | upstream merge | `10117b5` (2026-12-25, koreadesk `a12c619`, 운영 배포). 앞: `69a657e` (2026-12-25, `f9f8f42`), `4fa20d2` (2026-12-24, `1d443bb`), `v3.3` (2026-12-11, `9a054bc`) |
| bizsoft | bizsoft-mig | "프레임 관리 다운로드 버튼" 등 | diff 적용(`core: <이전>..<새>`) | `e467804` (2026-11-04, bizsoft-mig `158598a2` = `1f90a21..e467804`). 먼저 가져온 것: `8bffbd3` 중 common_helper·MY_Hooks·MY_Controller(bizsoft `0ce52cb8`), `a947d75` 와 같은 수정(bizsoft `30dba5b9`), `b254f19`(bizsoft-mig `1ee67159`), `b254f19..69a657e` 의 application(bizsoft-mig `792adc13`, 빌더-282 중 메뉴 이름 XSS 한 줄 `da2806ae`, 2026-12-25 개발 서버) |
| histable-erp (판매 흐름 ERP, 자체 제품) | `~/Programming/Projects/histable-erp` (github pensivetraveler/histable-erp, 비공개) | "ecount 분석 ERP 구축 프로젝트 시작"(erp-bench) | upstream merge | `v3.3` = `8907bbb` (2026-12-10, histable-erp `6ca5c01`). 처음: `35827d3` (2026-12-03, 골격 `aab0151`·이름 바꿈 `a30db56`) |
