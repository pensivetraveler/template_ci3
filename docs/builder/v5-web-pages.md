# v5 사용자 페이지(`web` 플랫폼) 설계 (빌더-183)

- 날짜: 2026-12-24, 기준 커밋 v4 `f4aefe5`. 문서만 쓴 단계이고 코드는 바꾸지 않았다.
- 이미 정해진 것은 [componentization-review.md](componentization-review.md) 0-1·7-2~7-5·8장을 따른다. 여기서는 그 아래 결정만 한다.
- 표시: **[확인]** 코드·명령으로 본 것, **[제안]** 이 문서가 정하는 것(구현 전), **[미확인]** 추정이거나 돌려 보지 않은 것. 경로는 `application/` 아래를 줄여 쓴다.

**한 줄 요약**: 관리자와 같은 `route_config` + `widgets` 를 쓰되, 화면은 **서버에서 그리고**, 접근과 데이터는 **적은 것만 열린다**(메서드·칸 허용 목록). 익명 방문자용 JSON API 는 만들지 않는다.

---

## 1. 지금 상태

설계할 때(v4 `f4aefe5`)의 상태다. 그 뒤 바뀐 것은 3장 표의 "한 것"에 적는다.

### 1-1. 되는 것과 안 되는 것 [확인]

| 항목 | 상태 | 근거 |
|---|---|---|
| 주소 | `/` → `/home`, `/x/y` → `web/x/y`, `/api/*` 는 web 플랫폼의 API | `config/extra/custom_routes.php:4-6,20-28,60-69` |
| 화면 | `home` 하나. CI 환영 화면이고 doctype 이 두 번 나온다 | `controllers/web/Home.php:13-18`, `views/web/page/home.php`, `views/web/layout/index.php:2-5` |
| 빌더 연결 | **없음**. `web/Common` 이 `MY_Controller_WEB` 을 상속해 route·widgets·fragment·메뉴를 타지 않는다 | `controllers/web/Common.php:4` |
| `web_route_config` | 옛 형식. auth·myinfo 두 항목에 `methods` 가 없고 컨트롤러도 없다 | `config/extra/web/web_route_config.php:4-27` |
| `resource_check web` | **error 5, warning 2** (요청에 적힌 8건과 다르다. 위 기준 커밋에서 잰 값) | auth·myinfo 의 `methods` 없음 2, `baseMethod` 2, `formProperties` 1. warning 은 컨트롤러 없음 2 |
| `web_page_config` | 읽는 코드가 없는 옛 파일 | `config/extra/web/web_page_config.php` |
| `web_form_config` | 로그인·가입·비밀번호 폼은 `/api/auth/*` 가 쓴다. 나머지(works·notices·inquiries)에는 옛 프로젝트 값이 남아 있다(`student_id`, 등급 `USR002`, 고정 `board_id`) | `config/extra/web/web_form_config.php:511-517` 등 |
| 회원 API | 로그인·가입·아이디/비밀번호 찾기·재설정·탈퇴가 구현됨. `.env` 의 `WEB_AUTH_API` 를 켜야 열린다. 찾기·재설정은 메일을 보낼 수 있어야 한다(W12) | `controllers/api/Auth.php` |
| 그 밖의 `/api/*` | `permission.public` 을 켠 것만 열리고 나머지는 404(로그인 전에는 401). W8 부터 `permission.web: 'member'` 로 회원에게 열 수 있다 | `core/MY_Builder_API.php:112-123` |
| 메타 정보 | 관리자 head 는 설명·canonical·OG 가 없고, 제목도 늘 앱 이름만 나온다(로그인 화면에서 확인) | `views/builder/includes/head.php:3` |
| 쇼핑 | 상품·주문·결제 표 없음. `.env.example` 에 KCP·아임포트·네이버페이 자리만 있고 읽는 코드는 없다 | `docs/schema/schema.sql`, `.env.example` |

### 1-2. 관리자 것 중 web 에서 쓸 수 있는 것

`web/Common` 을 `MY_Builder_WEB` 에 붙인다고 보고 코드를 읽은 결과다. 실제로 붙여 돌려 보지는 않았다.

| 대상 | 판단 | 이유 |
|---|---|---|
| 정의 파일·schema·검사기 | 그대로 | `config/extra/{플랫폼}/components/` 자리도 이미 있다(`helpers/builder/builder_form_helper.php:13-16`) |
| 뷰 폴백 `builder_view()` | 그대로 | `views/web/…` 가 없으면 `views/builder/…` 를 쓴다 |
| 칸(`field.*`)·`block.form` | 회원 화면에서 사용 | 저장 주소는 `/api/*`. 관리자 CSS·JS 를 함께 읽어야 한다 |
| `block.list`·`block.view`·`block.comments` | **공개 화면에는 쓰지 않음** | 내용을 브라우저가 API 로 받아 그린다 → 서버 HTML 이 비어 SEO 가 안 되고, 익명 API 를 열어야 한다 |
| `block.menu-*`·`system-*`·`log-list`·`excel-import` | **금지** | 시스템 관리자·메뉴 권한 전제 |
| fragment | 조건부 | 권한 검사를 화면과 같이 쓴다. `/x/fragment/y` 주소가 web 에서 되는지는 [미확인] |
| 덮어쓰기 층 | 그대로 | 화면·widget id 로 찾으므로 플랫폼과 무관하다 |

### 1-3. 그대로 붙이면 막히는 곳 [확인: 코드]

| 문제 | 근거 | 맡을 이슈 |
|---|---|---|
| 메뉴 캐시와 `tbl_menu` 에 플랫폼 구분이 없다. `CACHING_MENU=true` 에서 web 이 먼저 열리면 web 메뉴가 관리자 메뉴 자리에 들어간다 | `traits/BuilderCommonTrait.php:143-151,218-246` | W2 |
| 로그인한 일반 회원은 메뉴에 없는 화면에서 `loggedInRedirect` 로 돌려보내진다. web 의 그 주소(`dashboard`)는 없는 화면이다 | `traits/BuilderWebPlatformTrait.php:122-125`, `config/extra/web/web_base_config.php:6-9` | W2 |
| 비로그인이면 다른 리소스 블록을 그리지 않고, 메뉴에 없으면 관리자만 통과한다 | `traits/BuilderWebBlockTrait.php:338,353` | W2 |
| 블록 종류가 코드에 고정된 목록이다. 새 블록은 여기에도 더해야 한다 | `traits/BuilderWebBlockTrait.php:22-31` | W4 |
| head 에 확대 금지, 우클릭 막기, 관리자 CSS·JS 전부가 있다 | `views/builder/includes/head.php:14,110-114` | W3 |
| 배치가 `col-md-{colspan}` 한 가지다 | `views/builder/layout/widgets.php:13` | W4 |
| `permission.public` 은 관리자 주소의 권한 검사까지 건너뛴다. 관리자 API 를 web 에 열려고 켜면 `/admin/api/*` 도 풀린다 | `traits/BuilderApiPermissionTrait.php:40` | W8 |

---

## 2. 정할 구조 [제안]

### 2-1. 페이지 설정

페이지 하나 = 컨트롤러 메서드 하나 = 설정 파일의 `methods` 항목 하나. 관리자와 같은 모양에 키 세 개(`access`·`seo`·`sections`)만 더한다.

```php
// config/extra/web/resources/about.php
return [
    'route' => [
        'methods' => [
            'index' => [
                'category' => 'blank',
                'access'   => 'public',
                'seo'      => ['title' => '회사 소개', 'description' => '…'],
                'sections' => [
                    ['id' => 'q7m2kd1', 'width' => 'full', 'background' => 'primary-soft', 'space' => 'lg'],
                    ['id' => 'b3x8p0a', 'width' => 'base'],
                ],
                'widgets'  => [
                    ['id' => 'k3f9a2x', 'component' => 'block.text', 'section' => 'q7m2kd1',
                     'colspan' => ['base' => 12, 'lg' => 7], 'settings' => ['html' => '<h1>…</h1>']],
                ],
            ],
        ],
    ],
];
```

| 정한 것 | 이유 |
|---|---|
| `widgets` 는 **평평한 목록** 그대로 두고, 구역은 `sections` 에 따로 적어 widget 이 `section` 으로 가리킨다 | 덮어쓰기(`Resource_loader::findWidgetIndex`)·fragment·`widgetData` 가 모두 평평한 목록에서 id 로 찾는다. 중첩하면 셋을 다 고쳐야 한다. v6 에서도 구역 옮기기가 값 하나 바꾸기가 된다 |
| 구역 안에 구역은 두지 않는다 | 랜딩·목록·상세는 "구역 → 12칸" 한 단으로 된다. 부족한 화면은 그 플랫폼의 블록을 하나 만든다 |
| `section` 을 적지 않으면 첫 구역, `sections` 가 없으면 기본 구역 하나 | 관리자 화면 설정이 그대로 동작한다 |
| 반응형은 `colspan` 에 정수 또는 `{base, md, lg}` | 정수는 지금 뜻(md 이상) 그대로. 기기 이름은 Bootstrap 것을 쓰고 셋으로 제한한다 |
| 그 밖의 반응형 값은 `sections`·widget 의 `hide: ['base'|'md'|'lg']` 하나만 | 글자 크기·여백은 토큰이 기기별 값을 가진다 |
| 페이지마다 통합형 파일 하나 | 한 파일에 모이지 않고, v6 가 파일 하나만 바꾸면 된다. 분리형도 계속 읽는다 |

### 2-2. 스타일 토큰

| 항목 | 결정 |
|---|---|
| 두는 곳 | `config/extra/web/web_theme_config.php` — `color`·`font`·`space`·`radius` 네 묶음. 값은 문자열과 `{base, lg}` 뿐 |
| 화면에 나가는 모양 | head 의 `<style>` 한 곳에 CSS 변수(`--b-color-primary` …). Bootstrap 변수에도 이어 준다(`--bs-primary` 등) |
| 덮는 방법 | 파생 프로젝트는 이 파일의 키만 바꾼다. v6 고객사 편집은 DB 덮어쓰기 층에 같은 키로 넣는다 |
| 블록이 쓰는 방법 | props 에는 **토큰 이름만** 적는다(schema `ref: token`). 색 코드·임의 CSS·`style` 문자열은 받지 않는다 |
| 검사 | 토큰 값은 색·길이·글꼴 이름 형식만 통과. `;`·`{`·`<`·`url(` 이 있으면 error |

색이 CSS 변수로 나오지 않는 부분은 이 테마에 많다 [확인, W5]: primary 계열 색을 값으로 적은 규칙이 `core.css` 41개·`theme-default.css` 207개이고, `theme-default.css` 에는 `--bs-primary` 를 읽는 규칙이 없다. 버튼·링크·`bg-primary`·쪽 번호가 모두 값이다. 그래서 공개 화면에 쓰는 것만 web 용 `public/assets/web/css/theme.css` 에서 다시 적는다. 쓰는 법은 [components.md](components.md) 7-14.

### 2-3. 블록 (처음 만드는 것)

| 블록 | 하는 일 | 주요 props |
|---|---|---|
| `block.text` | 글(제목 포함). 저장된 설정도 그릴 때 `sanitize_rich_html` 을 거친다 | `html`, `align` |
| `block.image` | 이미지. `alt` 필수, 크기를 적어 밀림 방지 | `src`, `alt`, `ratio`, `link` |
| `block.button` | 링크 버튼 | `text`, `url`, `style`(토큰) |
| `block.repeat` | 카드 반복. 직접 적은 항목 또는 공개 리소스의 행 | `items` 또는 `resource`, `limit`, `paging`, `card`(정해진 카드 모양), `bind`, `link` |
| `block.record` | 공개 레코드 하나를 서버에서 그림 | `resource`, `bind`, `level` |
| `block.site-menu` | 상단 메뉴. `web_nav_config` 를 읽는다(DB 메뉴 아님) | `logo`, `align` |
| `block.footer` | 바닥글 | `html`, `links` |

- 히어로·가격표·FAQ 는 새 블록이 아니라 위 블록을 놓은 **예시 페이지 설정**으로 준다. 블록 종류를 늘리지 않기 위해서다.
- `bind` 는 `{카드 자리: 칸 이름}` 이다(예: `{title: 'subject', image: 'thumbnail'}`). 식·템플릿 문자열은 받지 않는다. 값은 이스케이프하고, `format: 'html'` 로 적은 칸만 정화해서 HTML 로 낸다.
- 메뉴·바닥글은 페이지마다 적지 않고 플랫폼 레이아웃 설정 한 곳에 둔다. 페이지는 `layout` 값으로 끌 수만 있다.
- 정의 파일에 `platforms` 키를 더한다(예: `['admin']`, 없으면 모두 허용). 허용하지 않는 플랫폼에서 쓰면 검사기는 error, 화면은 그리지 않고, fragment·데이터 요청도 거부한다.

### 2-4. 접근: 누가 화면을 여나

| 정한 것 | 이유 |
|---|---|
| 메서드의 `access`: `public` · `guest`(비로그인만) · `member` · 등급 목록(`['USR010']`). **적지 않으면 `member`**, 모르는 값이면 아무도 못 연다 | 빠뜨렸을 때 닫히는 쪽이 안전하다. 틀린 값을 `member` 로 읽으면 등급을 좁히려던 화면이 모든 회원에게 열린다 |
| 등급 목록은 **적은 등급만**. 시스템 관리자도 목록에 없으면 403 | 적은 것만 열린다. 관리자도 볼 화면이면 `USR000` 을 함께 적는다 |
| `access` 는 web 에서만 읽는다. 관리자 설정에 적으면 검사기 error | 관리자 화면은 메뉴 권한이 정한다. 읽지 않는 값을 적고 막혔다고 믿는 일을 막는다 |
| 옛 `allowNoLogin: true` 는 `access` 가 없는 메서드에서만 `public` 으로 읽고, 검사기가 warning 으로 알린다. `subtype: auth` 기본값의 `allowNoLogin` 은 세지 않는다 | 호환. 설정 파일에 직접 적은 것만 본다 |
| 거부할 때 상태 코드도 준다: 비로그인 401, 등급이 다르면 403(둘 다 안내 뒤 redirect 기본값으로), `guest` 화면에 온 회원은 안내 없이 옮김 | 관리자 화면은 안내만 띄우고 200 을 준다. 공개 화면은 검색 엔진과 캐시가 보므로 나눈다. 옮길 곳이 지금 화면이면 옮기지 않는다(되풀이됨) |
| 다른 곳에서 로그인해 끊긴 회원에게 `public`·`guest` 화면은 비로그인으로 보여 준다 | 공개 화면이 안내 창에 막히지 않게 |
| 화면 위 블록이 다른 화면의 것이면 그 화면의 `access` 로 본다. `methods` 에 없는 화면(목록에 딸린 폼 등)은 `member` | 관리자의 "그 메뉴의 권한"과 같은 규칙 |
| 목록에 저절로 붙는 것도 그 화면의 `access` 를 따른다: 등록 버튼·옆 폼은 `add`, 수정·삭제 버튼은 `edit`, 모달 상세는 `view`. 그 화면을 `methods` 에 적지 않았으면 회원만 | 옆 폼·상세의 칸 설정이 목록 HTML 에 함께 나간다. 비로그인에게 연 목록에서 모달 상세를 쓰려면 `view` 도 `public` 으로 적는다 |
| `web/Common` 의 `_remap` 이 **route 의 `methods` 에 있는 이름만** 실행하고 나머지는 404 | 물려받은 도우미는 `methods` 에 적어도 404 다. 열리는 것은 화면 컨트롤러에 적은 함수, 빌더의 화면 함수(`blank`·`list`·`view`·`add`·`edit`), `widgets`·`perform`·`redirectUri` 를 적은 메서드다. 첨부 받기(`downloader`)는 화면이 스스로 열어야 한다(W14) |
| 메뉴는 `web_nav_config` 만 읽고 `tbl_menu`·메뉴 권한은 쓰지 않는다 | 사용자 화면에는 등급별 메뉴 권한표가 필요 없고, 관리자 메뉴와 섞이지 않는다 |
| 회원은 관리자와 같은 `tbl_user`·세션을 쓰되 **새 등급 `USR010` 회원**을 둔다 | 회원 API·토큰 검사를 그대로 쓴다. `USR002`(파트너)는 관리자 화면에 들어갈 수 있는 등급이라 가입 등급으로 쓰면 안 된다(`config/extra/admin/admin_base_config.php:17`) |

### 2-5. 공개 데이터: 무엇이 나가나

관리자 API 는 "빼는 칸"(거부 목록) 방식이다. `open_yn` 도 보지 않고, 작성자 로그인 id 를 함께 준다(`controllers/api/Common.php:65-71`, `api/Comments.php:62-70`). 그래서 **관리자 API 컨트롤러는 익명에게 열지 않는다.**

```php
// config/extra/web/resources/articles.php 의 새 섹션
'public' => [
    'model'  => 'Model_Article',
    'where'  => ['open_yn' => 'Y', 'del_yn' => 'N'],
    'fields' => ['article_id', 'subject', 'content', 'thumbnail', 'created_dt'],
    'sort'   => ['created_dt' => 'desc'],
    'search' => ['subject'],
    'limit'  => 20,
],
```

| 기준 | 내용 |
|---|---|
| 읽는 길은 하나 | 새 라이브러리 `Public_reader` 가 이 섹션만 보고 조회한다. `block.repeat`·`block.record`·사이트맵이 모두 이것을 쓴다 |
| 허용 목록 | `fields` 에 적은 칸만 `SELECT` 한다. 섹션이 없으면 그 리소스는 공개되지 않는다 |
| 고정 조건 | `where` 는 요청으로 바꾸거나 뺄 수 없다. 상세도 같은 조건으로 찾고, 없으면 404 |
| 요청이 고르는 것 | 쪽 번호, `search` 칸의 검색어, 적어 둔 정렬 이름뿐. `limit` 은 서버 값이 상한 |
| 검사기 | 비밀번호·토큰·전화·이메일 이름의 칸이 `fields` 에 있으면 error. `where` 가 비면 warning. `search`·`sort` 의 칸이 `fields` 밖이면 error(닫힌 칸의 값을 검색 결과나 순서로 알아낼 수 있다) |
| 익명 JSON API | **만들지 않는다.** 목록 쪽 넘김은 주소(`?page=2`)로 서버가 그린다. 나중에 필요하면 같은 `Public_reader` 를 쓰는 별도 컨트롤러로만 연다 |
| 회원의 쓰기 | web 전용 API 컨트롤러를 따로 둔다. `api_method_config` 의 `permission.web` 에 `'member'` 값을 더해 **`/api/*` 에서 로그인 회원에게만** 연다. 관리자 주소의 검사는 그대로 남는다 |
| 회원 쓰기의 칸 | 저장할 칸도 허용 목록. 소유자는 세션에서 넣고, 수정·삭제는 본인 행만(`checkOwner`) |
| 첨부 | 글이 공개일 때만 글을 거쳐 받는다. 파일 번호만으로 받는 주소는 web 에서 닫는다 |

### 2-6. SEO

| 항목 | 결정 |
|---|---|
| 본문 | 공개 화면은 서버 HTML 에 내용이 있어야 한다. 스크립트는 보조로만 |
| 메서드 `seo` | `title`·`description`·`image`·`noindex`. 상세 화면은 `bind` 로 레코드 칸에 연결. 이름이 같은 기존 `properties.seo`(불, 읽는 코드 없음)는 건드리지 않는다 |
| 자동 처리 | canonical·OG 는 `seo` 값으로 만든다. `member`·`guest` 화면과 검색 결과는 `noindex` |
| 주소의 기준 | canonical·사이트맵은 설정에 적은 사이트 주소(`.env` 의 `APP_URL`)로 만든다. `base_url` 이 비어 있으면 요청의 Host 를 따를 수 있다(`config/config.php:26`). `APP_URL` 이 비었거나 주소 모양이 아니면 canonical·`og:url` 을 내지 않는다 |
| 상태 코드 | 없는 레코드·닫힌 글은 404. 메인으로 돌려보내지 않는다 |
| 사이트맵·robots | `public` 이고 `noindex` 가 아닌 화면 + `Public_reader` 의 행. `robots.txt` 는 운영이 아니면 전부 막는다. 쓰는 법은 [components.md](components.md) 7-18 |

---

## 3. 이슈 나누기 [제안]

번호 W 는 이 문서 안의 이름이다. 실제 `빌더-N` 은 시작할 때 붙인다. 크기: S = 파일 몇 개, M = 한 세션, L = 한 세션을 꽉 채움. 모든 이슈의 공통 확인은 `resource_check web`·`admin` error 0, `npm run lint`, `scripts/test.sh all` 이다.

| # | 이슈 | 먼저 | 크기 | 따로 확인할 것 | 감사 |
|---|---|---|---|---|---|
| **바탕** | | | | | |
| W1 | `web_route_config` 를 `methods` 형식으로. redirect 기본값을 있는 화면으로. 옛 파일은 지우지 않음 | – | S | `resource_check web` error 5 → 0 | – |
| W2 | web 바탕 클래스: `MY_Builder_WEB` 상속, 메뉴 DB 안 씀, `access`, `_remap` 허용 목록 | W1 | L | 비로그인·회원·관리자 × `access` 값마다 상태 코드. 도우미 주소 404. `CACHING_MENU=true` 에서 `tbl_menu` 가 안 바뀜 | **예** |
| W3 | web 레이아웃·head, 제목·`seo`·canonical·404 | W2 | M | curl 로 받은 HTML 의 제목·설명·상태 코드 | – |
| W4 | `sections`·반응형 `colspan`·`hide`, 정의의 `platforms`, 블록 목록 고정 풀기 | W2 | M | 관리자 화면 HTML 이 전과 같음. web 에서 금지 블록 거부. 375·768·1280 폭 화면 | – |
| W5 | 스타일 토큰 | W3 | M | 토큰을 바꾸면 버튼·배경이 바뀜. 나쁜 값은 검사기 error | – |
| **소개·랜딩** | | | | | |
| W6 | `block.text`·`image`·`button`, `block.repeat`(직접 적은 항목만) | W4, W5 | M | 스크립트·`javascript:` 주소를 넣은 설정이 그대로 나가지 않음 | – |
| W7 | `block.site-menu`·`block.footer`, 예시 페이지(메인·소개), 환영 화면 교체 | W6 | M | 모바일 메뉴, 키보드 이동, 실제 화면 | – |
| **공개 데이터** | | | | | |
| W8 | `public` 섹션 schema, `Public_reader`, `permission.web: 'member'`, 검사기 규칙 | W2 | L | 적지 않은 칸·닫힌 행이 어떤 요청으로도 안 나감. 관리자 API 권한 시험이 그대로 통과 | **예** |
| W9 | `block.repeat` 데이터 연결, `block.record`, 쪽 넘김·검색 | W6, W8 | M | 서버 HTML 에 내용이 있음. 상세 404 | – |
| W10 | 사이트맵·robots | W3, W8 | S | 닫힌 글과 회원 화면이 빠짐 | – |
| **회원** | | | | | |
| W11 | 로그인·로그아웃·가입 화면, 등급 `USR010` | W3, W4 | M | 가입 등급을 요청으로 못 바꿈. 로그인 뒤 돌아갈 주소는 사이트 안만. 회원이 `/admin` 에 못 들어감 | **예** |
| W12 | 아이디·비밀번호 찾기, 재설정 화면. `password_reset_path` 기본값을 플랫폼별로 | W11 | M | 메일 링크가 web 화면으로 감. 관리자 재설정도 그대로 됨 | **예** |
| W13 | 내 정보·비밀번호 변경·탈퇴 | W11 | M | 남의 번호로 조회·수정 불가. 회원 목록 GET 이 안 열림 | **예** |
| **게시판** | | | | | |
| W14 | `tbl_board` 에 읽기·쓰기 접근 칸(기본 닫힘) + migration, 게시판 목록·상세, 첨부 받기 | W9 | L | 닫힌 게시판·닫힌 글의 상세와 첨부 404. 작성자 로그인 id 가 안 나감 | **예** |
| W15 | 회원 글쓰기·수정·삭제 | W11, W14 | M | 본인 글만. 닫힌 게시판에 쓰기 거부. 본문 정화 | **예** |
| W16 | 댓글(서버에서 그리고 쓰기만 API) | W15 | M | 표시 이름만 나감. 닫힌 글에 댓글 거부 | – |
| **쇼핑** | | | | | |
| W17 | 상품·옵션·재고 표, 관리자 상품 관리(v4 블록) | W8 | M | `schema.sql` 과 migration 이 같음 | – |
| W18 | 상품 목록·상세 | W9, W17 | S | 판매 중지 상품 404. 원가 같은 내부 칸이 안 나감 | – |
| W19 | 장바구니 | W11, W18 | M | 가격은 보여 줄 때마다 상품에서 다시 읽음 | – |
| W20 | 주문 만들기(결제 전까지), 주문 상태표 | W19 | L | 요청에 금액을 넣어도 무시. 재고가 음수가 안 됨(동시 요청) | **예** |
| W21 | 내 주문, 관리자 주문 관리 | W20 | M | 남의 주문 번호 404. 허용된 상태 이동만 | **예** |
| **결제** | | | | | |
| W22 | 결제 어댑터 하나 + 승인 | W20, 5장 결정 | L | 4장 결제 항목 전부를 시험으로. 시험 키로 실제 한 번 | **예** |
| W23 | 웹훅, 취소·환불, 승인 결과가 모호할 때 맞추기 | W22 | L | 같은 웹훅 두 번, 순서가 바뀐 웹훅, 위조 웹훅 | **예** |
| **끝** | | | | | |
| W24 | `resource_export`(JSON). 화면 하나의 JSON 포함([v6-visual-builder.md](v6-visual-builder.md) 3-5) | W4, W8 | M | 내보내고 다시 읽은 값이 같음(admin·web 모두) | – |
| W25 (v6 에서 진행, 빌더-219) | `resource_apply`: schema 검사 → 임시 파일 `php -l` → 바꾸기 → 실패하면 되돌림 | W24 | L | 나쁜 이름·경로·값 거부. 중간 실패 뒤 원래 파일. CLI 에서만 실행. [v6-visual-builder.md](v6-visual-builder.md) 3-5 의 조건 2~5 | **예** |
| W26 | 새 프로젝트 안내, 전체 감사, 태그 | 전부 | M | `docs/template-audit.md` 절차 | **예** |

- **한 것**
  - W1 (2026-12-24, 빌더-190): `web_route_config` 에 `home` 을 더하고 `auth`·`myinfo` 를 `methods` 형식으로 바꿨다(admin 과 같은 메서드 이름). 두 화면은 컨트롤러가 아직 없어 `resource_check web` 의 warning 2건이 남는다. redirect 기본값은 둘 다 `home` 이다. 로그인 화면을 만들면(W11) `noLoginRedirect` 를 `auth` 로 바꾼다.
  - W2 (2026-12-24, 빌더-190): `controllers/web/Common.php` 가 `MY_Builder_WEB` 을 상속한다. 2-4 의 규칙은 모두 여기와 `get_route_access()`·`is_route_access_allowed()`(`helpers/builder/builder_route_helper.php`)에 있고, 관리자 코드는 바꾸지 않았다. 시험은 `WebAccessTest`·`RouteAccessTest`. 1-3 의 앞 세 줄은 메뉴를 만드는 함수(`setupPlatformMenu`)와 메뉴 권한을 보는 함수를 web 에서만 바꿔 풀었다.
    - 웹 화면은 컨트롤러 파일과 `route_config` 항목이 **둘 다** 있어야 열린다. `web/Common` 을 쓰던 파생 프로젝트는 화면마다 `methods` 와 `access` 를 적어야 한다(없으면 404).
    - 기준 메서드 이름이 `index` 여도 된다(2-1 예시). 바탕 클래스의 `index()` 는 기준 메서드를 부르므로 그대로면 자기를 끝없이 부른다 → web 은 `widgets` 나 뷰 파일(`views/web/{class}/index.php`)이 있으면 바로 그리고, 둘 다 없으면 404 다. 관리자 화면에서는 여전히 `index` 를 기준 메서드로 쓰지 않는다.
    - `API_BASE_URI` 는 `/api/` 다(`/web/api/` 아님).
    - W3 이 볼 것: 바깥 틀은 아직 `views/web/layout/index.php`(빈 head·tail)라 블록의 HTML 만 나오고 CSS·JS 와 `common` 변수가 없다. web 화면 안에서 난 404 는 `views/builder/errors/html` 을 써서 "Back to home" 이 `/admin` 을 가리킨다. `views/web/errors/html/` 을 만들면 그것을 쓴다(`get_error_views_path()`). 라우터에서 난 404 는 CI 기본 화면이다. 개발 환경의 설정 경고(`configIssues`)도 이 틀에는 안 나온다.
    - W4 가 볼 것: 블록 종류(`$blockKinds`)와 `renderBlock()` 의 분기가 그대로다. `block.menu-*`·`system-*` 는 `web_route_config` 에 `system` 항목이 없어 지금도 그려지지 않는다(로그에만 남음). `platforms` 로 이유를 분명히 하고 검사기가 알리게 한다.
    - W8 이 볼 것: `permission.web: 'member'` 의 판단은 `is_route_access_allowed('member', …)` 를 그대로 쓸 수 있다. 화면의 `access` 는 `/api/*` 를 열지 않는다.
    - W11 이 볼 것: 회원 화면을 거부할 때 돌아올 주소는 아직 넘기지 않는다.
    - 주소: `app`·`adm`·`admin`·`module`·`api` 로 시작하는 이름(`/apply`, `/application` 등)의 번호 주소가 404 이던 것은 고쳤다(빌더-194). 폴더 이름과 **똑같은** 주소만 web 규칙에서 빠진다. `application` 처럼 프로젝트의 폴더와 같은 이름은 지금도 웹 서버가 막는다.
  - W3 (2026-12-24, 빌더-192): 바깥 틀은 `views/web/layout/index.php`·`includes/head.php`·`tail.php`, 값은 `web/Common::afterViewApp()` 과 `helpers/builder/builder_page_helper.php` 가 만든다. 시험은 `WebPageTest`·`PageMetaTest`·`ResourceCheckerTest::testScreenAccess`.
    - 제목은 `{seo.title} - {사이트 이름}`(한국어면 `APP_NAME_KR`, 아니면 `APP_NAME`). 화면 함수에서 `setSeo(['title' => …])` 로 덮는다. **`bind` 는 schema 에 아직 없다**(적으면 모르는 키 error) — W9 가 더하고 `setSeo()` 로 넣는다.
    - canonical 은 화면마다 하나다: `/home`·`/home/index`·`/home/index/아무거나`·`?utm=…` 은 모두 `/home`. 화면 함수가 받는 값만 뒤에 붙고 쿼리는 버린다. `getCanonicalPath()` 로 바꿀 수 있다. noindex 화면에는 canonical 이 없고, `member`·`guest` 화면은 `seo.noindex: false` 를 적어도 noindex 이며 설명·OG 를 내지 않는다.
    - 화면 스크립트(jQuery·Bootstrap·BuilderWidgets …)는 그것이 필요한 블록이 있을 때만 붙는다(`needsBuilderScripts()`: 블록 정의의 `js`). 없으면 스크립트 0개다.
    - `common` 변수는 훅이 넣은 값(언어 파일 전체, `MODULE_URI`)을 버리고 `getPageVars()` 가 적은 것만 낸다. 문구는 스크립트가 찾는 것(`PAGE_SCRIPT_LOCALE`)과 이 화면 블록 설정이 쓰는 칸 이름만. 스크립트에 새 문구를 넣고 목록에 빠뜨리면 `testScriptLocaleIsComplete` 가 실패한다. **화면이 `addJsVars()` 로 더하는 값은 익명에게 나간다.**
    - 칸 이름은 관리자와 같은 `language/{언어}/admin/form_lang.php` 를 먼저 읽고 `language/{언어}/web/` 이 묶음째 덮는다. 경로 표시 이름은 `web/nav_lang.php` 에 적는다.
    - 404 는 `views/web/errors/html/`. 라우터에서 난 것(컨트롤러 없음)도 `MY_Exceptions::show_error` 가 이 폴더를 찾아 쓴다. 폴더가 없는 플랫폼(admin·module)과 API 는 전과 같다. 이 화면은 컨트롤러 없이 그려지므로 `$this`·DB 에 기대지 않는다. 500 의 자세한 내용은 개발 환경에서만 보인다.
    - 설정 경고(`configIssues`)는 web 에도 보이게 했다: 관리자와 같은 이유로 고칠 사람이 바로 본다. 넘기는 쪽과 그리는 쪽(틀·뷰)이 모두 `ENVIRONMENT === 'development'` 를 본다. **공개 서버를 development 로 띄우면 보인다.**
    - `app-page-*` 가 쓰는 `errorModal` 은 web 에 없다. 스크립트 오류는 콘솔에만 남는다(`builder-common.js`).
    - W5 가 볼 것: 토큰 `<style>` 자리는 `web/includes/head.php` 의 테마 CSS 뒤, `web/css/style.css` 앞이다. 404 화면도 같은 head 를 쓰므로 토큰은 `$this` 없이 읽을 수 있어야 한다.
    - W4·W7 이 볼 것: 틀은 본문을 `container-xxl` 에 넣는다. 구역이 폭을 정하는 화면은 `viewApp(['isFullWidth' => true])` 로 끈다. 메뉴·바닥글은 `layout/index.php` 의 `<main>` 앞뒤가 자리다. 모바일 메뉴에 Bootstrap JS 가 필요하면 스크립트 없는 화면에서도 붙도록 따로 넣는다.
  - W4 (2026-12-24, 빌더-193): `sections`·`section`·반응형 `colspan`·`hide`, 정의의 `kind`·`platforms`·`prepare`. 쓰는 법은 [components.md](components.md) 7-12·7-13, 시험은 `SectionBlockTest`·`ResourceCheckerTest`.
    - 고정된 블록 목록은 정의의 `kind` 로 옮겼다. 새 블록은 정의 파일과 뷰만 더한다(`kind: static`). PHP 준비가 필요하면 정의의 `prepare` 가 컨트롤러의 `prepareBlock{이름}()` 을 부른다. 종류마다 `switch` 를 늘리는 대신 이렇게 한 까닭은 W9 의 `block.repeat`·`block.record` 와 파생 프로젝트의 블록이 빌더 코드를 고치지 않고 붙게 하려는 것이다.
    - 1-2 의 금지 블록에 `platforms: ['admin']` 을 적었다. `block.list`·`view`·`comments` 는 "공개 화면에는 쓰지 않음"일 뿐 회원 화면에서는 쓸 수 있어 막지 않았다.
    - `hide` 는 모양일 뿐 권한이 아니다. HTML 은 그대로 나간다.
    - W5 가 볼 것: 구역은 `builder-section-width-*`·`-background-*`·`-space-*` 클래스만 있고 CSS 가 없다. 이름을 더하면 `SECTION_OPTIONS` 와 schema 를 함께 고친다. 바깥 틀에 폭을 정하는 `container` 가 없으면 `row` 의 음수 여백 때문에 가로로 넘치므로 `width` 의 CSS 가 좌우 여백도 맡는다.
    - W6 이 볼 것: `static` 블록의 `settings` 는 그릴 때 schema 로 다시 보지 않는다. 주소·HTML 정화는 뷰나 준비 함수가 한다.
    - W7 이 볼 것: `layout/widgets.php` 는 web 에서도 맨 위에 경로 표시(breadcrumb)를 그린다. 첫 화면·소개 화면에서 뺄지 정한다.
  - W5 (2026-12-24, 빌더-196): 토큰 설정 `web_theme_config.php`, 검사와 CSS 변수 `helpers/builder/builder_theme_helper.php`, 모양 `public/assets/web/css/theme.css`. 쓰는 법은 [components.md](components.md) 7-14, 시험은 `ThemeTest`·`WebPageTest::testThemeStyle`·`SectionBlockTest`.
    - 정한 것(2-2 를 좁힌 것): 색은 `#rgb`·`#rrggbb` 만 받는다(글자색·대비를 계산하려고). `{base, lg}` 는 길이만. 토큰 이름은 정해진 목록이다(오타를 찾고, 블록이 고를 이름이 화면마다 같게).
    - 기본 primary 는 관리자 테마의 `#666cff` 가 아니라 `#5055d8` 이다. 테마 색은 흰 배경에서 대비가 4.07 이라 WCAG AA(4.5)에 못 미친다. 공개 화면의 바탕도 회색(`#f7f7f9`)에서 흰색으로 바꿨다(`muted` 구역과 구별되게).
    - 구역의 배경은 늘 화면 끝까지 가고 `width` 는 안의 내용 폭만 정한다: `base` 는 가운데 폭 화면과 같은 1440px, `narrow` 는 내용 720px, `full` 은 제한 없음. 구역 안의 `row` 는 음수 여백을 쓰지 않아 `gutter` 가 0 이어도 넘치지 않는다.
    - 구역이 그려진 화면은 `web/Common::afterViewApp()` 이 `isFullWidth` 를 켠다. 화면이 스스로 정한 값이 이긴다.
    - 경로 표시가 비면(화면 제목을 더하지 않은 web 화면) `layout/widgets.php` 가 빈 줄을 그리지 않는다. 관리자 화면은 늘 이름이 있어 그대로다.
    - 다시 적지 않은 테마 색: select2·flatpickr·달력·quill 같은 화면 스크립트의 부품, 툴팁, 물결 효과. 공개 화면에 쓰게 되면 `theme.css` 에 더한다. `secondary`·`success`·`danger` 등도 토큰이 아니다.
    - W6 이 볼 것: 버튼의 모양은 `btn-primary`(채움)·`btn-outline-primary`(외곽)·`btn-label-primary`(연함) 클래스가 토큰을 따른다. `btn-label-primary` 는 `primary-soft` 구역에서 배경과 같은 색이라 글자만 보인다. `ref: token` 은 덮어쓰기 층이 받지 않는다(`isOverridable()` 은 `ref` 가 있는 prop 을 막는다).
    - W7 이 볼 것: 메뉴·바닥글을 `<main>` 밖에 두면 구역의 규칙이 닿지 않는다. `builder-section` 클래스와 `row` 를 쓰면 같은 폭·여백·색 뒤집기를 얻는다.
    - v6 이 볼 것: 고객사 값은 `get_site_theme()` 이 돌려주는 배열에 같은 키로 덮어 `get_theme_css()` 로 보낸다. 라우터에서 난 404 는 컨트롤러 없이 그려지므로 그 화면에서도 DB 값을 쓰려면 파일 캐시 같은 길이 필요하다. 편집 화면의 저장 검사는 `get_theme_issues()` 를 쓴다.
  - W8 (2026-12-24, 빌더-197): `libraries/Public_reader.php`, schema `schemas/public.php`, `permission.web: 'member'`. 쓰는 법은 [resources.md](resources.md) 9장·[api-hooks.md](api-hooks.md) 8-3, 시험은 `PublicReaderTest`·`PublicDataTest`·`MemberApiTest`.
    - 틀린 섹션은 고쳐 읽지 않고 리소스 전체를 닫는다(error 로그). 검사기와 조회가 같은 함수(`getSectionErrors()`)를 써서, 검사를 돌리지 않은 서버에서도 전화·이메일 칸이 나가지 않는다.
    - 모델의 조회 함수를 부르지 않는다. 조인·훅이 칸을 더할 수 없는 대신, 모델이 조회 함수에서 더하던 조건도 붙지 않는다 → 필요한 조건은 `where` 에 적는다. 삭제·미사용 행은 적지 않아도 빠진다.
    - 관리자 주소의 우회 두 곳을 막았다. ① `CACHING_MENU=false` 나 메뉴 `isAuth: false` 이면 로그인한 회원 누구나 메뉴에 있는 관리자 API 를 쓸 수 있었다 → `allowedUserCds` 등급만. ② `/admin/api/users` 의 목록이 모든 회원에게 전체 회원을 보여 주었다 → 그 밖의 등급은 자기 행만.
    - 게시글 예시는 붙이지 않았다. `open_yn` 기본값이 `Y` 이고 게시판에 접근 칸이 없어, 내부 게시판의 글까지 공개된다. W14 가 접근 칸을 만든 뒤 붙인다.
    - W9 가 볼 것: `prepareBlock{이름}()` 에서 `getList($resource, $this->input->get() ?: [], $settings['limit'] ?? null)` 을 부른다. `null` 은 공개하지 않은 리소스, `getRecord()` 의 `null` 은 404 다. 값은 정화하지 않은 원문이라 글은 이스케이프, HTML 은 정화한다. 상세 링크를 만들려면 식별자를 `fields` 에 적는다. `page` 가 `pages` 보다 크면 `rows` 가 비므로 404 로 할지 정한다.
    - W10 이 볼 것: 한 번에 100행까지다. 사이트맵은 `pages` 만큼 되풀이한다.
    - W13·W15 가 볼 것: 회원용 컨트롤러는 따로 만들고 엔드포인트마다 `'member'` 를 적는다. 폼 설정이 없는 엔티티는 본문의 칸을 거르지 않으므로 저장할 칸을 직접 고른다.
    - W14 가 볼 것: `where` 는 한 표의 칸만 본다. 게시판의 접근 칸으로 글을 거르려면 글 표에 칸을 두거나 `Public_reader` 에 조건 방식을 더해야 한다.
  - W6 (2026-12-24, 빌더-199): `block.text`·`image`·`button`·`repeat`. 쓰는 법은 [components.md](components.md) 7-15, 시험은 `StaticBlockTest`·`StaticBlockRuleTest`.
    - 정의와 뷰만 더했다(`kind: static`, `prepare` 없음, `js` 없음). 뷰가 쓰는 검사 함수는 `builder_widget_helper.php` 에 있고, 주소 규칙은 검사기(`url_ref`)와 화면이 같은 함수를 쓴다. 메뉴의 `get_menu_href()` 는 `//호스트` 를 받고 `mailto:`·`tel:` 을 막아 쓰지 않았다.
    - 2-3 과 다른 것: `block.text` 에 `title`·`level` 을 더했다(HTML 을 쓰지 않고 제목 단계를 고르고 `lang:` 을 쓰려고). `block.image` 에 `width`·`height`·`new_tab` 을 더했다(자르지 않는 이미지도 자리를 잡으려고). 버튼의 `style` 은 색 토큰 이름이 아니라 W5 의 버튼 클래스 이름 셋이다(대비를 확인한 조합만).
    - `primary-soft` 구역의 `label-primary` 버튼은 배경을 화면 배경색으로 바꿔 보이게 했다.
    - 저장된 HTML 은 화면을 열 때마다 정화한다(결과를 캐시하지 않는다).
    - W7 이 볼 것: 히어로의 버튼 둘은 `colspan` 6 두 칸에 `align` `end`·`start` 로 놓는다. 가격표·FAQ 는 `block.repeat`(FAQ 는 `columns: 1`, `card: plain`). 카드마다 따로 있는 버튼은 없고 카드 전체가 링크다. 메뉴·바닥글의 주소도 `get_block_url()`·`get_block_link_attributes()` 를 쓴다. 첫 화면의 `h1` 은 `level: h1` 로 하나만 적는다.
    - W9 가 볼 것: `block.repeat` 의 `items` 는 지금 필수다. `resource` 를 더하면 둘 중 하나로 바꾸고, 행을 `items` 와 같은 모양(`title`·`text`·`image`·`alt`·`url`)으로 만들어 같은 뷰에 넘기면 이스케이프·주소 검사를 그대로 탄다. `format: 'html'` 칸은 뷰에 자리가 없다. 이미지의 `alt` 는 데이터에서 올 때도 정해야 한다.
  - W7 (2026-12-24, 빌더-202): `block.site-menu`·`block.footer`, 설정 `web_nav_config.php`, 예시 페이지 `/home`·`/about`. 쓰는 법은 [components.md](components.md) 7-16, 시험은 `SiteMenuTest`·`ResourceCheckerTest::testSiteNav`.
    - 메뉴·바닥글은 바깥 틀(`layout/index.php`)이 그리고 값은 `web/Common::afterViewApp()` 이 만든다. 규칙은 `helpers/builder/builder_site_helper.php` 에 있다. 보일 링크는 화면을 여는 것과 같은 `get_route_access()`·`is_route_access_allowed()` 로 고른다.
    - 2-3 과 다른 것: `block.site-menu` 에도 `links` 가 있다(`web_nav_config` 의 `menu` 가 곧 그 블록의 settings). 링크에 `access` 를 더했다(누구나 여는 화면의 링크를 비로그인·회원에게만 보이려고). 끄는 값은 메서드 설정 `layout.menu`·`layout.footer` 다.
    - 두 블록의 정의는 플랫폼 폴더(`config/extra/web/components/`)에 있다. 공용 폴더의 정의는 관리자에서도 그릴 수 있어야 한다(시험이 본다).
    - 첫 화면의 설정은 `web_route_config.php` 에서 `resources/home.php` 로 옮겼다. 환영 화면 `views/web/page/home.php` 는 지웠다.
    - 404·500 화면에도 메뉴·바닥글이 나온다. 라우터에서 난 404 는 세션을 모르므로 `public` 화면의 링크만 나오고, 로그인해도 같다.
    - 바닥글이 화면 아래에 있도록 web 의 `body` 는 세로 flex 다.
    - W11 이 볼 것: 로그인·가입·로그아웃 화면을 만들면 `web_nav_config.php` 의 `menu.links` 에 한 줄씩 더한다(`['text' => '로그인', 'url' => '/auth/login']`). 화면의 `access`(`guest`·`member`)대로 보인다. 로그아웃이 링크가 아니라 POST 여야 하면 이 블록에는 폼 자리가 없다.
    - W9·W14 가 볼 것: 목록 화면의 링크는 상세 화면에서 `aria-current` 가 붙지 않는다(같은 화면일 때만).
    - W10 이 볼 것: 컨트롤러 없이 읽은 route 설정은 `render_error_site_block()` 처럼 `web_route_config.php` 와 `resources/*.php` 를 함께 봐야 한다.
    - W26 이 볼 것: 예시 글의 자리 표시(상호명, `contact@example.com`)를 바꾸라는 안내가 필요하다.
  - W11 (2026-12-24, 빌더-201): 로그인·가입·로그아웃 화면(`controllers/web/Auth.php`), 등급 `USR010`. 쓰는 법은 [api-hooks.md](api-hooks.md) 8-4, 시험은 `MemberAuthTest`·`ReturnPathTest`·`tests/js/member-auth.test.js`.
    - `noLoginRedirect` 는 `WEB_AUTH_API` 를 켰을 때만 `auth` 다. 끈 프로젝트는 로그인 화면이 404 라 전처럼 첫 화면으로 보낸다.
    - 폼은 블록이 아니라 뷰다(`category: blank`). 빌더 스크립트를 싣지 않으려고 작은 스크립트 하나(`web/js/auth.js`)를 따로 두었다. 칸은 API 가 검사하는 폼 설정을 그대로 그린다.
    - 4장의 `limit_always` 는 로그인·가입·찾기에 필요 없었다. auth `none` 이면 RestController 가 토큰을 읽지 않아 늘 IP 별로 센다(시험 `testMemberTokenDoesNotSkipLimits`).
    - 가입 칸에 표의 길이(`max_length`)와 이메일 형식 검사를 넣었다. 없을 때는 넘친 아이디가 잘려 저장되어 그 아이디로 로그인할 수 없었다.
    - 메뉴의 로그아웃은 폼이 아니라 확인 화면(`/auth/logout`)으로 가는 링크다. 버튼이 그 화면에 있어 메뉴 블록에 폼 자리를 만들지 않아도 된다. 로그인·가입·로그아웃 링크는 `web_nav_config.php` 에서 `.env` 값을 보고 넣는다.
    - W12 가 볼 것: 찾기·재설정은 `web_route_config` 에 항목만 있고 컨트롤러에 함수가 없어 404 다. `controllers/web/Auth.php` 에 함수를 더하고 `views/web/auth/fields.php`·`message.php`·`auth.js` 를 다시 쓴다(칸이 있는 오류·한도·완료 안내가 이미 된다). Origin 검사·IP 한도·CAPTCHA 자리는 찾기에도 걸려 있고, 재설정(`resetPassword`)에는 CAPTCHA 자리가 없다. 찾기 API 는 계정이 없으면 없다고 답한다(기존 동작). 공개 화면에 열 때 그대로 둘지 정한다. `web_form_config` 의 찾기·재설정 폼은 `autocomplete` 를 아직 고치지 않았다.
    - W13 이 볼 것: 로그인한 회원의 화면은 `access: 'member'` 만 적으면 로그인 뒤 돌아오기까지 된다. 탈퇴 뒤에는 `/auth/logout` 처럼 세션을 끝낸다. 컨트롤러 파일 이름은 `Myinfo.php` 다.
    - W15·W20 이 볼 것: 회원이 쓰는 엔드포인트(auth `none` 아님)의 `limit` 은 토큰이 있으면 건너뛴다. `limit_always` 를 적으면 회원 번호로 센다(W13 에서 바꿈).
  - W9 (2026-12-24, 빌더-203): `block.repeat` 의 `resource`·`bind`·`link`·`limit`·`paging`, `block.record`, `seo.bind`. 쓰는 법은 [components.md](components.md) 7-17, 시험은 `PublicBlockTest`·`PublicBlockRuleTest`.
    - 조회는 `traits/BuilderWebPublicBlockTrait.php`(web/Common 만 쓴다)가 `Public_reader` 를 부르는 것뿐이고, `Public_reader` 는 바꾸지 않았다. 행을 `items` 와 같은 모양으로 만들어 같은 뷰로 그린다. `lang:` 번역은 뷰에서 준비 함수로 옮겼다: 설정에 적은 글자만 번역하고 레코드의 글은 번역하지 않는다.
    - 2-3 과 다른 것: `block.record` 의 `layout` 은 만들지 않았다. 같은 레코드의 블록을 여러 칸에 나눠 놓으면 된다. 상세 링크는 `link` + `bind.key` 다.
    - 정한 것: 쪽·검색을 받는 목록은 한 화면에 하나(주소가 2-5 의 `?page=2` 그대로다). 끝을 넘은 쪽은 404. 2쪽부터 canonical 은 자기 쪽, 검색 결과와 기본이 아닌 정렬은 noindex.
    - `getCanonicalPath()`: `block.record` 가 있는 화면은 함수가 키를 받지 않아도 키가 들어간다. 주소의 인코딩된 값을 두 번 인코딩하던 것을 고쳤다. 기준 메서드 `index` 의 글자 키는 `/class/index/글자` 다(`/class/글자` 는 메서드 이름으로 읽혀 404).
    - W10 이 볼 것: 사이트맵에 넣을 상세 주소는 `block.record` 가 있는 화면 + 그 리소스의 `Public_reader` 행 + `get_record_path('/class/method', 키)`. 키 칸은 `block.record` 에 적혀 있지 않으므로 그 화면을 가리키는 목록의 `bind.key` 에서 찾거나 모델의 식별자를 쓴다(`fields` 에 있어야 한다). 목록의 2쪽부터는 넣지 않아도 된다. 뒤에 값이 없는 상세 화면(`/notices/item`)은 404 이므로 빼야 한다.
    - W14 가 볼 것: 게시판처럼 주소의 값으로 목록을 거르는 것(`/board/3`)은 없다. `public.where` 는 고정값이다. 날짜 표시 형식과 이전·다음 글도 없다. 상세에 첨부·댓글을 붙이는 블록은 같은 404 규칙을 쓰도록 레코드를 먼저 찾는다.
    - W18 이 볼 것: 가격·날짜는 저장된 글자 그대로 나온다(`12000`, `2026-01-01 00:00:00`). 상품 화면에는 표시 형식이 필요하다. 카드의 자리는 `title`·`text`·`image` 뿐이라 가격 자리도 정해야 한다. 원가 같은 칸은 `public.fields` 에 적지 않으면 `bind` 로도 나가지 않는다.
  - W13 (2026-12-24, 빌더-206): 내 정보·비밀번호 변경·탈퇴(`controllers/web/Myinfo.php`). 쓰는 법은 [api-hooks.md](api-hooks.md) 8-5, 시험은 `MyinfoTest`.
    - 컨트롤러를 따로 만들지 않고 `api/Auth` 에 `profile`·`changePassword` 를 더하고 `withdraw` 를 고쳤다. 탈퇴·자동 로그인·세션 처리가 거기 있고, 비밀번호 없이 탈퇴되는 옛 길을 남기지 않으려고다. `/admin/api/auth/withdraw` 는 이제 404 다(쓰는 화면이 없었다).
    - 화면을 셋으로 나눴다. 한 화면에 폼이 하나라 `fields.php`·`message.php`·`auth.js` 를 그대로 쓴다.
    - `limit_always` 를 회원 번호로 세게 바꿨다. 토큰별일 때는 토큰을 빼고 보내면(IP 별) 따로 세었다. `passwordCheck` 도 함께 바뀌었다.
    - `web_form_config` 의 `form_myinfo_config` 는 다른 프로젝트의 칸(`student.*`)이 남은 예시라 바꿨다. `web_route_config` 의 `myinfo/edit` 는 `myinfo` 로 옮겼다.
    - W12 가 볼 것: 비밀번호를 바꾸면 남은 재설정 링크도 지운다. 새 비밀번호의 규칙은 `form_reset_password_config` 하나를 함께 쓴다. 이메일은 회원이 바꿀 수 없으므로 재설정 메일은 가입할 때의 주소로 간다.
    - W15·W20·W21 이 볼 것: 회원별 한도는 `limit`·`limit_always` 로 건다. 본인 행은 `api/Auth::getMember()` 처럼 세션의 번호로만 찾고, `getMemberForm()` 처럼 폼 설정의 칸만 저장한다. 탈퇴한 회원의 글·주문은 행이 그대로 남는다. 작성자 이름을 어떻게 보일지 정한다.
  - W10 (2026-12-24, 빌더-212): `/sitemap.xml`·`/robots.txt`(`controllers/Crawler_files.php`). 쓰는 법은 [components.md](components.md) 7-18, 시험은 `CrawlerFilesTest`.
    - 화면을 여는 규칙을 다시 적지 않았다. `web/Common` 의 화면 함수 찾기와 canonical 의 앞부분을 정적 함수(`findScreenFunction()`·`getScreenLink()`)로 바꿔 화면과 사이트맵이 함께 쓴다. noindex 와 `APP_URL` 은 `get_page_meta()` 의 canonical 로 본다.
    - `Public_reader` 에 `getKeys()` 를 더했다. `getList()` 를 `pages` 만큼 되풀이하면 `public.limit` 이 12인 글 5만 개에 조회가 8천 번을 넘는다. 이제 리소스마다 한 번이다.
    - 컨트롤러는 `controllers/` 바로 아래에 있다. `web/Common` 을 거치면 자동 로그인·토큰 검사가 돌고, `web/` 에 두면 `/crawler_files` 로도 열린다.
    - 세션은 autoload 가 이미 연 뒤라 저장하지 않고 닫는다(`session_abort()` + 쿠키 헤더 지우기). autoload 를 바꾸면 훅(`checkPermission`)이 다시 연다.
    - `.htaccess` 가 `/robots.txt` 를 index.php 로 넘기지 않던 것을 고쳤다. **파생 프로젝트는 `.htaccess` 도 받아야** `/robots.txt` 가 열린다.
    - `lastmod` 는 넣지 않았다. 수정일 칸을 공개(`fields`)할지 프로젝트마다 다르다.
    - W14 가 볼 것: 게시글 상세를 `block.record` 로 만들면 사이트맵에 저절로 들어간다. 게시판의 접근 칸을 `Public_reader` 의 조건으로 넣어야 `getKeys()` 에도 붙는다(조건은 `getConditions()` 한 곳). 화면 함수에서 따로 거르면 닫힌 게시판의 글 주소가 사이트맵에 남는다. `/board/3` 처럼 주소의 값으로 거르는 목록은 나오지 않는다.
    - W18 이 볼 것: 판매 중지 상품을 404 로 할 것이면 `public.where` 에 적는다. 상품 번호를 `public.fields` 에 넣는다. 상품과 글을 합해 5만 개를 넘으면 설정 순서가 뒤인 리소스가 빠진다.
  - W25 (2026-12-24, 빌더-219, v6 에서): `module/cli resource_apply {flag} {class} [apply] < 파일.json`. [resources.md](resources.md) 11장, [v6-visual-builder.md](v6-visual-builder.md) 9장.
  - W24 (2026-12-24, 빌더-214): `module/cli resource_export {flag} {class} [method]`. 쓰는 법과 JSON 모양, 해시 규칙은 [resources.md](resources.md) 10장, 시험은 `ResourceExportCliTest`·`ResourceExportTest`.
    - 정한 것: 계산하는 값은 표시만 하고 넘기지 않고 **멈춘다**. 빠진 값을 모르고 다시 적용하면 그 설정이 지워지기 때문이다. 판정 범위는 파일 전체가 아니라 내보내는 값이다. 분할형은 파일 하나에 여러 리소스가 있어 파일로 막으면 관계없는 리소스까지 막힌다.
    - 정한 것: 값이 적힌 파일은 JSON 에 넣지 않는다. 두 형식의 JSON 이 같아야 하고, 받은 JSON 의 경로를 믿고 파일을 쓰면 안 된다. 표준 오류에 보이고, 코드는 `Resource_exporter::findSettings()` 로 다시 찾는다.
    - `libraries/Page_draft.php` 는 v6(빌더-213)에 먼저 생긴 파일의 해시 부분이다. **v5 를 v6 에 합치면 이 파일이 충돌한다**: v6 쪽을 남기고 `hashValue()` 를 더한 뒤 `hash()` 가 그것을 부르게 한다.
    - W25 가 볼 것
      - 자리: `Resource_exporter::findSettings()` 의 `file`·`code`·`range` 와 `Resource_converter::findValue()`(값의 토큰 범위). 계산하는 값 판정은 `findComputed()` 하나를 함께 쓴다. `range` 가 null 이거나 `findComputed()` 가 비지 않으면 거부한다. 적힌 값과 읽은 값을 견주는 것은 `requireWritten()`(private)에 있다.
      - 화면 하나를 적용할 때 파일에 없던 `seo`·`sections`·`widgets` 가 빈 값으로 오면 적지 않는다. 해시도 없는 키와 빈 값을 같게 본다.
      - 리소스 전체의 해시는 키 순서를 보지 않는다. 선택지(`options`) 순서만 바뀐 파일은 해시로 알 수 없다. 이것까지 막으려면 다시 내보낸 JSON 을 견준다.
      - `resourceConfig` 로 가리키는 설정과 메뉴 트리는 JSON 에 없다. 없다고 지우지 않는다.
    - V1·V3 이 볼 것: 화면 JSON 의 `screen` 은 초안 API 의 `screen` 과 모양이 같다. 다른 점은 id 없는 블록에 id 를 넣지 않는 것뿐이고, `base_hash` 는 같다.
  - W14 (2026-12-24, 빌더-222): 게시판 `/board/{게시판}`·`/board/article/{글}`·`/board/file/{글}/{파일}`. 쓰는 법과 정한 것은 [components.md](components.md) 7-19, 시험은 `BoardPageTest`.
    - 접근 조건은 `Public_reader::getConditions()` 의 `access` 하나다. 글 표에 칸을 두지 않고 게시판의 칸을 하위 조회로 본다. 게시판을 바꾸면 글을 고치지 않고 바로 열리고 닫힌다.
    - 새 블록을 만들지 않았다. `block.repeat` 에 `filter`, `block.record` 에 `files`·`back`, `public` 섹션에 `access`·`files` 를 더했다.
    - 로그인·내 정보 화면과 달리 `.env` 로 켜지 않는다. 게시판이 모두 닫혀 있으면 모든 주소가 404 다.
    - 받은 횟수(`download_cnt`)는 올리지 않는다. 보이는 화면이 없다. 날짜는 표시 형식이 정해지지 않아 넣지 않았다(`public.fields` 에는 있다).
    - W15 가 볼 것
      - 쓰기는 읽기와 쓰기 접근이 **둘 다** 열린 게시판만. `Public_reader` 의 `boards` 로 읽기를 확인하고 `write_access` 는 서버에서 따로 읽는다(`fields` 에 넣으면 화면에 나갈 수 있다).
      - 회원의 글은 `open_yn` 기본값 `Y` 로 바로 열린다. 승인 뒤 열지 정한다.
      - `sanitize_rich_html()` 은 `class` 를 거르지 않는다. 회원이 `position-fixed`·`stretched-link` 를 적으면 화면을 덮을 수 있다. 회원이 쓰게 하기 전에 `ql-*` 만 남긴다.
      - 회원 첨부는 `'private' => true` 로 저장하는 것이 좋다. 이름은 `Public_reader::cleanFileName()` 을 거쳐 나간다.
    - W16 이 볼 것: 댓글은 글을 `getRecord('articles', $key)` 로 먼저 찾아 없으면 같은 404. 작성자 이름은 7-19 의 규칙을 함수 하나로 만들어 글과 함께 쓴다. 관리자 댓글 API 는 로그인 id 를 주므로 쓰지 않는다.
  - W15 (2026-12-25, 빌더-226): 회원 글쓰기·수정·삭제 `/board/write/{게시판}`·`/board/modify/{글}`·`/api/memberArticles/*`. 쓰는 법과 규칙은 [components.md](components.md) 7-19, 시험은 `BoardWriteTest`. DB 는 바꾸지 않았다.
    - 정한 것
      - 회원의 글은 바로 열린다(`open_yn = Y`). 승인 뒤 공개는 넣지 않았다.
      - 관리자 글의 정화는 그대로 두고 회원 글에만 좁은 정화를 쓴다. 같이 좁히면 관리자가 넣은 색과 이미지가 사라진다. 저장 뒤 회원이 관리자가 되거나 그 반대면 그때의 등급으로 그린다.
      - 외부 이미지는 막는다. 보는 사람의 IP·시각이 이미지 주인에게 간다. 본문 이미지가 필요하면 올린 파일을 글을 거쳐 주는 길을 먼저 만든다.
      - 수정·삭제도 POST 다. PHP 는 PUT 의 multipart 를 읽지 않는다.
      - 로그인이 풀린 채 저장하면 화면을 옮기지 않고 알린다. 쓰던 글이 사라지지 않게.
    - W16 이 볼 것
      - 판정은 `Public_reader::getRecord('articles', $key)`. 댓글을 쓰는 게시판을 따로 둘지(`write_access` 를 함께 볼지) 정한다.
      - 이름은 `Member_article::getUserLabel($user)`. `$user` 는 `user_cd·name·withdraw_yn·del_yn`. 댓글마다 조회하지 않게 한 번에 조인해서 넘긴다.
      - 잠금은 `Member_article::lock($userId, $articleId)` 를 요청의 첫 조회로 부른다. 제한은 `memberArticles` 처럼 `limit_always`.
      - 글을 지워도 댓글 행은 남는다. 댓글 화면은 글을 거쳐서만 그린다.
      - 댓글은 글자로만 받으면 정화가 필요 없다. 보이는 글자가 있는지는 `hasVisibleText()`.
  - W16 (2026-12-25, 빌더-235): 글 화면의 댓글과 답글, `/api/memberComments/*`. 쓰는 법과 규칙은 [components.md](components.md) 7-19, 시험은 `BoardCommentTest`. DB 는 `tbl_board.comment_access` 하나를 더했다.
    - 정한 것
      - 댓글은 `write_access` 와 다른 칸으로 연다. 공지는 글을 닫고 댓글만 받을 수 있다. 기본 `none` 은 **보이지도** 않는다. 관리자끼리 쓴 댓글이 업그레이드만으로 공개되지 않게.
      - 답글은 관리자 화면처럼 한 단계. 쪽은 댓글과 답글을 합쳐 나눈다. 댓글만 세면 답글이 수천 개인 댓글 하나로 화면이 느려진다.
      - 저장한 뒤 화면을 다시 연다. 목록을 그리는 곳이 서버 하나다.
      - 잠그는 차례는 회원 → 댓글(공유) → 글 → 게시판(`Member_comment::lockComment`). 답글 쓰기는 글 다음에 부모 댓글을 공유로 잠근다.
    - W17 이 볼 것: 상품 화면을 `block.record` 로 그려도 댓글은 붙지 않는다. 상품평이 필요하면 이 표를 같이 쓰지 말고(`article_id` 만 있다) 따로 정한다. 쪽 번호 줄은 `views/builder/layout/page_links.php` 를 쓴다.
  - W17 (2026-12-25, 빌더-237): 관리자 상품 관리 `/admin/products`. 설정은 `config/extra/admin/resources/products.php`, 규칙은 `controllers/api/Products.php`, 시험은 `ProductTest`. DB 는 `docs/migrations/2026-12-25-product-tables.sql`(코드보다 먼저). 사용자 페이지에는 아무것도 나오지 않는다.
    - 표: `tbl_product`(이름·설명·기본 가격·원가·메모·대표 이미지·판매 상태·분류) → `tbl_product_variant`(팔리는 단위: 옵션 이름·SKU·가격 차이·재고) · `tbl_product_image`(추가 이미지와 대체 글)
    - 정한 것
      - 옵션은 조합마다 이름 하나("빨강 / L"). 색·크기 축 표는 두지 않는다. 옵션 없는 상품도 이름이 빈 한 줄로 팔아 장바구니·주문이 한 길이다. 둘 이상이면 이름은 모두 있고 서로 달라야 한다.
      - 돈은 부가세를 포함한 원 단위 정수. 기본 가격도, 기본 + 차이도 1원 이상 999,999,999원 이하(0원 상품은 받지 않음). 다른 통화는 상품에 통화 칸을 더하고 그 통화의 최소 단위 정수로 적는다.
      - 재고는 부호 없는 정수. 세지 않는 옵션은 `stock_yn = 'N'`(빈칸을 무제한으로 읽으면 실수로 무제한이 된다). 품절은 상태가 아니라 재고에서 계산한다.
      - 폼은 읽은 재고(`stock_read`)를 함께 보낸다. 재고를 고쳤는데 그 사이 바뀌었으면 409, 재고를 만지지 않은 저장은 재고를 쓰지 않는다.
      - 재고 변동 기록 표는 아직 없다. 주문이 뺀 수량은 주문 행에 남지만 **관리자가 고친 수량은 어디에도 남지 않는다**. 필요하면 표 하나를 더하고 `saveChildren` 에서 쓴다.
      - 상품·옵션 삭제는 `del_yn`. 폼에서 뺀 옵션도 행이 남고, 마지막 한 줄은 뺄 수 없다. SKU 는 비워도 되고, 지운 것의 SKU 도 다시 쓸 수 없다(대소문자 같음).
      - 분류는 `tbl_category`. 지운 분류의 번호는 상품에 남고 이름만 빈칸이다. 판매 상태의 기본은 `ready`(준비 중).
      - 엑셀 올리기와 복제는 옵션·재고 규칙을 지나지 않으므로 닫았다.
    - 메뉴: 새 프로젝트는 기본 메뉴에 들어 있다. `tbl_menu` 가 이미 있는 프로젝트는 메뉴 관리의 "설정에서 빠진 메뉴 가져오기" 뒤에 등급마다 권한을 준다. 팔지 않는 프로젝트는 설정 파일과 컨트롤러 둘(`admin/`·`api/Products.php`)을 지우고 메뉴 관리에서 메뉴를 지운다. 표가 없어도 다른 화면은 그대로 돈다.
    - W18 이 볼 것: `public.where` 는 `sale_status = 'sale'`. `cost_price`·`memo` 는 `public.fields` 에 적지 않는다. 재고 수량 대신 품절 여부만 내보낸다. 보이는 가격은 `price + price_add`. 옵션·이미지는 `del_yn = 'N'`(이미지는 칸 없음), `sort_order` 다음 번호 차례. 분류는 LEFT JOIN 이고 분류의 `use_yn` 도 본다.
    - W19 가 볼 것: 장바구니는 `variant_id` 와 수량만 담는다. 볼 때마다 상품 `sale_status`·`del_yn`, 옵션 `del_yn`, 재고, 가격을 다시 읽는다.
    - W20 이 볼 것
      - 차감: `UPDATE tbl_product_variant SET stock_qty = IF(stock_yn = 'Y', stock_qty - n, stock_qty) WHERE variant_id = ? AND del_yn = 'N' AND (stock_yn = 'N' OR stock_qty >= n)`. 무제한은 행이 바뀌지 않아 `affected_rows` 가 0 이다. 먼저 `FOR UPDATE` 로 읽어 판정한다.
      - 잠그는 차례는 상품 → 옵션이고, 각각 번호가 작은 것부터(관리자 저장과 같게). 판매 상태도 잠근 뒤에 본다.
      - 상품명·옵션 이름·SKU·가격은 주문에 베껴 적는다. 나중에 상품이 바뀐다. 취소는 `stock_yn = 'Y'` 인 옵션에만 되돌린다.
  - W18 (2026-12-25, 빌더-240): 상품 목록·분류·상세 `/shop`·`/shop/category/{분류}`·`/shop/product/{상품}`. 쓰는 법과 규칙은 [components.md](components.md) 7-20, 시험은 `ShopPageTest`·`ShopProductTest`. DB 는 바꾸지 않았다.
    - 한 것: 새 블록은 없다. `block.repeat`·`block.record` 로 그리고, 가격·품절·옵션·여러 이미지만 `web/Shop` 이 `prepareBlockRepeat()`·`prepareBlockRecord()` 에서 더한다. 뷰에는 빈 자리만 더했다(`block_repeat` 의 `before`·`no_image`, `block_record` 의 `images`).
    - 정한 것
      - 판매 중인 상품이 없는 분류는 404. `tbl_category` 는 상품만 쓰는 표가 아니라, 다 열면 다른 분류의 이름이 화면과 사이트맵에 나온다. `public` 섹션에 `has` 를 더했다.
      - 품절인 옵션의 값으로 "부터"를 만들지 않는다. 살 수 없는 값을 내세우게 된다.
      - 표가 없으면 그 리소스만 닫는다(`Public_reader::getModelErrors` 의 `table`). 사이트맵·다른 화면·편집기의 자료 목록이 함께 실패하지 않게.
      - 가격 칸은 `public.fields` 에 넣지 않았다. 편집기에서 이으면 `12000` 이 그대로 나오고 옵션의 차이도 빠진다.
    - 속도(상품 1만, 옵션 1만): 목록에 쓰는 조회는 하나에 4ms 이하(마지막 쪽 포함). 상품마다 조회하지 않는다. `idx_product_status` 로 충분하다.
    - W19 가 볼 것
      - 자리는 `views/web/shop/offer.php` 의 `.web-shop-offer` 안이다. `<form>` 으로 감싸고, 표의 첫 칸에 라디오, 표 아래에 수량과 버튼을 넣는다. `$variants` 에 `variant_id` 와 `isSoldOut` 이 이미 있다(지금은 번호를 HTML 에 내지 않는다). 표를 바꾸면 `theme.css` 의 `nth-child(2)` 도 본다.
      - 장바구니의 가격은 `Shop_product` 에 `variant_id` 여러 개로 읽는 함수를 더해 만든다. 상품이 보이는지는 `Public_reader` 로 먼저 본다. `Shop_product` 는 보지 않는다.
    - W20 이 볼 것: 품절 판정은 `Shop_product::IS_OPEN` 한 곳이다. 화면을 보일 때의 값이므로 주문은 잠근 뒤 수량으로 다시 본다.
  - W19 (2026-12-25, 빌더-243): 회원 장바구니 `/cart`, `/api/memberCart/*`, 상품 상세의 담기. 쓰는 법과 규칙은 [components.md](components.md) 7-20, 시험은 `MemberCartTest`. DB 는 `docs/migrations/2026-12-25-cart-item.sql`(표 `tbl_cart_item` 하나).
    - 정한 것
      - 담을 때와 보일 때의 판정은 `Member_cart::findLines()` 한 곳이다. 상품이 보이는지는 `Public_reader::getRecords()`(번호 여럿을 한 번에), 가격과 재고는 `Shop_product::getVariantStates()` 가 본다. 줄이 몇이든 조회 수는 같다.
      - 팔지 않는 상품의 줄에는 이름도 이미지도 내지 않는다. 담은 뒤 관리자가 준비 중으로 돌리고 이름을 바꾸면 공개 전의 이름이 나간다.
      - 재고가 모자라면 담기는 거절하고, `/cart` 에서 수량을 바꾸는 것은 저장한 뒤 그 줄에 까닭을 보인다. 상세에는 까닭을 보일 줄이 없고, `/cart` 에서는 거절하면 "5를 4로" 줄이는 것도 막힌다.
      - 수량 한도는 상수다. 관리자 설정으로 두면 상품마다 다른 한도를 바라게 되는데 그것은 상품의 칸이다. 필요해지면 `tbl_product` 에 더한다.
      - 쓰기는 회원 행을 먼저 잠근다. 같은 회원의 담기가 차례로 처리되어 줄이 하나이고, 탈퇴한 뒤 다시 담기지 않는다. 상품과 옵션은 잠그지 않는다. 볼 때마다 다시 읽으므로 관리자의 저장을 기다리게 할 까닭이 없다.
      - 옵션 번호는 로그인한 회원에게만 HTML 에 나간다.
    - 비회원 장바구니와 로그인할 때 합치기는 만들지 않았다(사용자가 정할 일, 빌더-186). 더한다면 쿠키에 옵션 번호와 수량만 담고, 로그인한 뒤 줄마다 `Member_cart::add()` 를 부르는 자리다.
    - W20 이 볼 것
      - 화면의 가격·합계·까닭은 보일 때의 값이다. 주문은 회원 → 상품 → 옵션 차례로(각각 번호가 작은 것부터) 잠근 뒤 다시 읽는다. `getVariantStates()`·`getRecords()` 는 잠그지 않는 조회다. 잠그는 조회가 그 트랜잭션의 첫 조회여야 잠근 뒤의 값이 보인다.
      - 보여 준 합계와 주문할 때의 합계가 다르면 그대로 받지 말고 알린다. 비교하려고 받은 금액을 주문 금액으로 쓰지 않는다.
      - 주문한 줄만 지운다. `tbl_cart_item` 은 회원 행을 잠근 채 고친다(`lockMember()` 는 지금 private).
      - "주문하기" 버튼의 자리는 `views/web/cart/index.php` 의 합계 아래다. 살 수 없는 줄이 섞여 있을 때 나머지만 주문하게 할지 정한다.
  - W20 (2026-12-25, 빌더-248): 주문서 `/order`, `/api/memberOrders/add`, 주문한 뒤의 화면, 상태표, 만료 CLI. 쓰는 법은 [components.md](components.md) 7-21, 시험은 `MemberOrderTest`·`ShopOrderTest`. DB 는 `docs/migrations/2026-12-25-order-tables.sql`(`tbl_order`·`tbl_order_item`).
    - 정한 것
      - 잠그는 차례는 회원 → 상품 → 옵션, 각각 번호가 작은 것부터. 무엇을 잠글지는 트랜잭션을 열기 전에 읽는다. 안에서 먼저 읽으면 그때의 값이 고정되어, 기다리는 동안 바뀐 가격과 재고를 보지 못한다. 만료와 취소는 주문 → 옵션 차례다.
      - 만료 시각을 주문에 적는다. 설정을 바꿔도 이미 만든 주문의 약속은 그대로다.
      - `user_id` 는 NULL 을 허용한다. 비회원 주문(사용자가 정할 일)을 더할 때 큰 표를 고치지 않는다. 지금은 늘 채운다.
      - `request_key` 의 UNIQUE 는 회원별로 나누지 않는다(감사 지적, 고치지 않음). 나누면 `user_id` 가 NULL 인 비회원 주문의 중복을 막지 못한다. 128비트 무작위 값이라 남의 것을 먼저 쓸 수 없고, 겹쳐도 주문서를 다시 열면 된다.
      - 옵션을 지웠거나 재고를 세지 않게 바꿨어도 뺀 재고는 되돌린다. W17 에는 "`stock_yn='Y'` 인 옵션에만"으로 적었지만, 그러면 다시 세기 시작할 때 수량이 빈다. 뺐는지는 주문 줄의 `stock_taken_yn` 이 안다.
      - 견주는 것은 총액이 아니라 보인 내용 전체다. 총액이 같아도 상품이나 이름이 바뀌었으면 다시 보게 한다.
      - 탈퇴는 먼저 저장하고 그 뒤에 주문을 취소한다. 한 트랜잭션에 넣으면 잠그는 차례가 만료와 어긋난다.
      - 배송지 INSERT 는 `simple_query()` 로 보낸다. `query()` 는 실패한 문장을 값째로 오류 로그에 남긴다. 배송지를 다루는 문장을 더할 때도 이렇게 한다.
    - W21 이 볼 것: 상태는 `Shop_order::move()` 로만 바꾼다(재고가 함께 움직인다). 회원에게는 내부 주문 번호와 SKU 를 내지 않는다(`Member_order::getOwn`). 메일·문자 알림을 넣는다면 `move()` 를 부른 쪽에서 커밋한 뒤다.
    - W22 가 볼 것: 결제 버튼 자리는 `views/web/order/detail.php`(W21 에서 이름을 바꿈)의 기한 안내 아래다. 승인할 금액은 `tbl_order.total_amount` 만 쓴다. `move(PENDING, PAID)` 는 기한을 보지 않으므로, 결제가 만료와 겹쳐 `false` 를 받으면 승인한 결제를 취소해야 한다. 결제 완료 주문을 취소하면 `move()` 가 재고도 되돌린다.
    - 사용자가 정할 것: 취소·만료되거나 탈퇴한 회원의 주문에 남은 배송지를 언제 지울지. 지금은 지우지 않는다.
- **나란히 할 수 있는 것**: W2 뒤에 W3·W4·W8. W9 와 W11 뒤에는 게시판(W14~16)과 쇼핑(W17~21). 두 쪽 다 `schema.sql` 을 고치므로 표 추가는 한 번에 하나씩 합친다.
  - W21 (2026-12-25, 빌더-252): 내 주문 `/orders`, 회원의 취소, 관리자 주문 관리 `/admin/orders`, 상태를 바꾼 기록 `tbl_order_log`. 쓰는 법은 [components.md](components.md) 7-21·7-22, 시험은 `OrderManageTest`·`MemberOrderTest`·`ShopOrderTest`·`tests/js/orders.test.js`. DB 는 `order-tables`(기록 표와 색인을 더함)와 `2026-12-25-order-menu.sql`.
    - 기록 표는 새 migration 이 아니라 `order-tables` 에 더했다. 아직 실행한 프로젝트가 없고, 표가 하나라도 없으면 주문을 닫아 두는 편이 상태를 기록 없이 바꾸거나 주문 도중에 실패하는 것보다 낫다.
    - 갈 수 있는 길(`MOVES`)과 지금 열어 둔 것(`ALLOWED`)을 나눴다. `move()` 가 `ALLOWED` 를 보므로 화면이나 API 를 잘못 만들어도 닫힌 이동은 되지 않는다.
    - 배송지 수정은 닫았다. 열면 고치기 전후의 배송지를 남겨야 하고 배송 시작과 겹칠 때를 정해야 한다. 엑셀 내려받기와 주문 삭제도 없다.
    - `WEB_ORDER` 를 꺼도 이미 만든 주문은 보고 취소할 수 있다. 새 주문만 막힌다.
    - 상태의 `UPDATE` 에 `FORCE INDEX (PRIMARY)` 를 적었다. 없으면 상태의 색인을 먼저 잠그는 때가 있어 겹친 취소와 만료가 교착으로 실패했다(`testCancelsAtTheSameTime`).
    - `Model_Common` 의 `getList()`·`getCnt()`·`checkDuplicate()` 가 모델의 `getListPDO()`·`getCntPDO()` 를 부르게 했다. 전에는 `parent::` 로 불러 모델에서 다시 정해도 쓰이지 않았다. 주문 모델은 찾는 이름이 오류 로그에 남지 않게 이 둘을 다시 정한다.
    - W22 가 볼 것: 결제 완료는 `ALLOWED[BY_SYSTEM][PENDING]` 에 `PAID` 를 더해 연다. 결제하는 동안 회원·관리자의 취소가 먼저 되면 `move()` 가 `false` 다. 그러면 승인한 결제를 취소해야 한다.
    - W23 이 볼 것: 결제한 주문의 취소는 환불이 된 뒤에 `move()` 로 옮긴다. `ALLOWED` 의 `PAID` 에 `CANCELLED` 를 더하면 버튼도 함께 나오므로, 환불을 거치지 않는 지금의 `move_patch`·`cancel_post` 로는 되지 않게 먼저 나눈다.
  - W12 (2026-12-25, 빌더-207): 아이디·비밀번호 찾기와 재설정 화면. 쓰는 법과 규칙은 [api-hooks.md](api-hooks.md) 8-6, 시험은 `MemberFindTest`·`EmailDebugTest`. DB 변경은 없다.
    - 사용자 페이지는 계정이 있는지 알려 주지 않는다. **추천안으로 진행, 결정 대기(대시보드 208).** 정책은 `api/Auth::findByMail()`·`findMember()` 두 함수에 모았다. 관리자 쪽 찾기의 응답은 바꾸지 않았다.
    - 메일만 응답 뒤로 미루지 않고 계정을 찾는 것부터 응답 뒤에 한다. 찾는 조회와 토큰 저장의 시간도 드러나지 않고, 응답이 한 줄뿐이라 갈래마다 문구가 달라질 일이 없다. Apache mod_php 에서 연결이 닫히는 때는 여전히 다르다(8-6).
    - 응답 전에 세션을 닫는다. 열어 두면 같은 방문자의 다음 요청이 세션 잠금을 기다려 메일을 보냈는지 드러난다.
    - 관리자 등급에는 메일을 보내지 않는다. 다만 관리자 쪽에서 받은 링크의 토큰은 `/api/auth/resetPassword` 도 받는다. `password_reset_path` 를 사용자 페이지로 바꿔 쓰는 프로젝트의 관리자 재설정이 그 길이다.
    - 아이디 안내의 60초는 `tbl_user_limits` 에 적는다. `tbl_log_email` 은 없는 프로젝트가 있고 보낸 뒤에야 적혀 겹친 요청을 못 막는다.
    - `Referrer-Policy: no-referrer` 여도 화면의 `fetch` 는 `Origin` 을 보내 Origin 검사를 지난다(Chromium 에서 확인. Safari·Firefox 는 확인하지 않음).
    - 메일을 보내다 끊기면 CI 가 본문을 오류 문구에 넣어 재설정 링크가 `tbl_log_email` 에 남을 수 있었다. `MY_Email` 에서 뺐다(관리자 메일도 같다).
    - 두 찾기 화면은 뷰 하나(`views/web/auth/find.php`)다. `auth.js` 는 바꾸지 않았다.
- **쇼핑·결제 나누기(8장 10 의 답)**: 주문까지(W20)는 결제사 없이 끝낼 수 있게 자른다. 결제사가 정해지지 않아도 W1~W21 과 W24·W25 를 진행할 수 있다.
- `scripts/worktree-setup.sh:13` 이 대상 브랜치를 v3·v4 만 받는다. v5 브랜치를 만들 때 한 줄 고친다.

---

## 4. 위험과 막을 자리

| 위험 | 어디서 생기나 | 막는 방법 | 이슈 |
|---|---|---|---|
| XSS | 글 블록, 게시글 본문, `bind` 값, 링크 주소 | 기본 이스케이프. HTML 은 정화한 것만. 주소는 `http(s)`·`mailto`·`tel`·사이트 안 경로만. CSP 는 지금 정책 유지 | W6, W9, W15 |
| CSS 주입 | 토큰 값 | 값 형식 검사, 임의 CSS 없음 | W5 |
| 권한 없는 데이터 | 관리자 API 를 web 에 열기, 칸 추가 때 자동 노출 | `Public_reader` 허용 목록. 관리자 API 는 열지 않음 | W8 |
| 닫힌 글의 첨부 | 파일 번호만으로 받는 주소 | `_remap` 으로 닫고, 글을 거친 받기만 | W2, W14 |
| 남의 정보(번호 바꾸기) | 내 정보, 주문, 글 수정 | 서버가 세션의 회원으로 조건을 건다. 없으면 404 | W13, W15, W21 |
| 관리자 메뉴 오염 | `tbl_menu`·메뉴 캐시 공유 | web 은 DB 메뉴를 쓰지 않음 | W2 |
| 자동 요청 | 로그인 대입, 대량 가입, 글 도배, 긁어 가기 | 기존 IP 별 `limit` 을 쓰기 전부에 적용. 로그인 회원은 한도를 건너뛰므로(`libraries/RestController.php:1164-1165`) `limit_always` 를 켠다. CAPTCHA 는 넣지 않고 붙일 훅만 둔다 | W11, W15, W20 |
| CSRF | 비로그인 POST 는 Origin 검사를 안 한다(`core/MY_Controller_API.php:145-167`) | 로그인·가입·찾기 요청에도 Origin 검사 | W11 |
| 캐시로 남의 화면이 보임 | 회원 이름이 든 화면을 공유 캐시가 저장 | 지금의 `no-store` 를 유지한다. v5 에서는 공개 화면도 캐시하지 않는다(세션 쿠키가 모든 방문자에게 나가므로 먼저 그것을 나눠야 함) | W3 |
| **결제 금액 위조** | 브라우저가 보낸 금액으로 승인 | 금액은 주문을 만들 때 서버가 상품 표로 계산해 저장. 승인 전 저장 금액과 대조. 승인 응답의 금액·주문 번호·상태도 다시 대조. 다르면 확정하지 않고 취소 | W20, W22 |
| 두 번 결제·두 번 확정 | 새로고침, 웹훅과 화면이 동시에 도착 | 주문 행을 잠그고 상태 이동을 조건부 `UPDATE` 로. 승인 요청에 멱등 키 | W22 |
| 위조 웹훅 | 누구나 웹훅 주소를 부를 수 있음 | 서명이 있으면 검증하고, **본문 값을 믿지 않고** 결제사에 다시 조회한 결과로만 상태를 바꾼다 | W23 |
| 돈은 나갔는데 주문이 미결제 | 승인 응답이 끊김, 요청 트랜잭션이 되돌아감 | 결제사 호출은 DB 트랜잭션 밖에서 하고, 호출 전에 시도 기록을 커밋한다. 모호하면 "확인 중"으로 두고 다시 조회. 이 엔드포인트는 `noTransactionEndpoints` 에 넣는다(`core/MY_Builder_API.php:937`) | W22, W23 |
| 비밀 키 노출 | 화면 설정·로그·JSON 내보내기 | 키는 `.env` 에만. 카드 정보는 저장하지 않고, 로그에서 키를 지움 | W22, W24 |
| 설정으로 코드 실행 | `resource_apply` 가 PHP 파일을 씀 | 값은 데이터로만 받아 `Resource_converter::exportValue` 로 쓴다. 파일 이름은 허용 형식만 | W25 |

결제 쪽 사실은 2026-12-24 에 Context7 로 찾은 공식 문서 내용이다.
- 토스페이먼츠: 브라우저에서 금액을 바꿔 인증할 수 있으므로 승인 전에 서버의 주문 금액과 대조하라고 안내한다. POST 는 멱등 키 헤더를 받는다. 웹훅의 서명 방식은 [미확인].
- 포트원 V2: 웹훅 서명을 검증한 뒤 결제 단건 조회로 금액을 대조하는 예시를 준다. 구형 PHP 에서 서버 SDK 를 쓸 수 있는지는 [미확인]. REST 로 부르면 SDK 는 필요 없다.

---

## 5. 사용자가 정할 것

| # | 질문 | 선택지 | 추천 | 언제까지 |
|---|---|---|---|---|
| 1 | v5 브랜치를 언제 만드나 | A: v4 감사·태그 뒤 / B: 지금 v4 에서 바로 | **A**. v4 도 같은 방식이었고, W2·W4 가 v4 의 블록 코드를 고친다 | W1 전 |
| 2 | 첫 결제사와 시험 계정 | A: 토스페이먼츠 직접 / B: 포트원 V2(여러 결제사를 묶음) / C: KCP 직접 | **A**. 결제사 하나를 REST 로 붙이는 가장 작은 범위다. 고객사마다 결제사가 다를 것 같으면 B. 시험 키는 사용자가 발급해 `.env` 에 직접 넣는다 | W22 전 |
| 3 | 쇼핑의 첫 범위 | A: 회원 주문만, 배송지 1개, 전체 취소만 / B: A + 비회원 주문 / C: B + 부분 환불·배송 조회 | **A**. 비회원 주문은 주문 조회 인증이 따로 필요해 뒤에 더하는 편이 낫다 | W19 전 |

이 문서가 정한 것 중 바꾸고 싶을 수 있는 것: 회원과 관리자가 같은 계정 표를 씀(2-4), 익명 JSON API 를 만들지 않음(2-5), 공개 화면도 캐시하지 않음(4장).

### 읽다가 찾은 결함 (고치지 않음)

| # | 내용 | 위치 | 확인 정도 |
|---|---|---|---|
| 1 | 로그인하지 않아도 `/home/downloader/{번호}` 가 실행된다. 코드로는 비공개 폴더가 아닌 업로드를 번호만으로 받을 수 있고, 닫힌 글의 첨부도 포함된다 | `core/MY_Controller.php:211` | 주소가 실행되는 것까지 확인(없는 번호에 200). 실제 파일을 받아 보지는 않음 |
| 2 | 상속받은 public 도우미가 web 주소로 불린다: `logging`(500), `response`(200), `getAttachCd`(200), `web_sendmail`, `switchLang` | `core/MY_Controller.php:78,91,517,583` | 앞의 셋은 호출로 확인. `web_sendmail` 은 부르지 않음. `SMTP_HOST` 기본값은 비어 있고, SMTP 를 설정한 프로젝트에서 외부인이 메일을 보낼 수 있는지는 미확인 |
| 3 | `permission.public` 이 관리자 주소의 권한 검사도 건너뛴다 | `traits/BuilderApiPermissionTrait.php:40` | 코드 |
| 4 | 메뉴 캐시·`tbl_menu` 에 플랫폼 구분이 없다. 지금은 web 이 빌더를 타지 않아 드러나지 않는다 | `traits/BuilderCommonTrait.php:143-151,218-246` | 코드 |
| 5 | 화면 제목이 늘 앱 이름만 나온다. 레이아웃은 `$data['title']` 을 보는데 값은 `$title` 로 온다 | `views/builder/includes/head.php:3` | 관리자 로그인 화면에서 확인 |
| 6 | 관리자 레이아웃 끝에 디버그용 숨은 `div` 가 남아 있다 | `views/builder/includes/tail.php:70-82` | 코드 |

1·2 는 v3 `4fa20d2` 에서 고쳐 v4 에 합쳤다(2026-12-24). 실제 파일이 로그인 없이 받아지는 것을 시험으로 확인했고, 관리자 로그인 화면의 주소(`/admin/auth/downloader/{번호}`)도 같았다. 지금은 `MY_Controller::_remap` 이 `controllers/` 에 적은 함수와 `index` 만 열고, 관리자 화면의 받기는 로그인이 있어야 한다. W2 의 `_remap` 은 그 위에 route `methods` 허용 목록을 더한다.
