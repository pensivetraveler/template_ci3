# v6 시각 빌더(비주얼 에디터) 설계 (빌더-210)

- 날짜: 2026-12-24, 기준 커밋 v5 `3226595`. 문서만 쓴 단계이고 코드는 바꾸지 않았다.
- 이미 정해진 것은 [componentization-review.md](componentization-review.md) 0-1·7-3·7-4·8장과 [v5-web-pages.md](v5-web-pages.md) 를 따른다. 여기서는 그 아래 결정만 한다.
- 표시: **[확인]** 코드·명령·브라우저로 본 것, **[제안]** 이 문서가 정하는 것(구현 전), **[미확인]** 추정이거나 돌려 보지 않은 것. 경로는 `application/` 아래를 줄여 쓴다.

**한 줄 요약**: 편집기는 화면 설정의 `seo`·`sections`·`widgets` 를 JSON 초안으로 고친다. 미리보기는 **실제 화면을 iframe 으로** 띄우고 서버가 초안을 덮어 그린다. 개발자 단계의 적용은 CLI 만, 고객사 단계의 게시는 DB 덮어쓰기로 한다.

---

## 1. 지금 있는 것과 없는 것

### 1-1. 편집기가 그대로 쓰는 것 [확인]

| 있는 것 | 편집기에서 하는 일 | 근거 |
|---|---|---|
| 블록 정의의 `props`(타입·`enum`·`default`·`description`) | 속성 패널의 입력을 만든다 | `config/extra/builder/components/block.*.php`, web 전용은 `config/extra/web/components/` |
| 검사기 `Resource_checker` | 초안을 저장할 때 검사. CI 에 기대지 않고 설정 배열만 받으므로 초안을 끼운 배열도 그대로 본다 | `libraries/Resource_checker.php:18,126` |
| fragment | 블록 하나를 다시 그려 받는다. web 의 `/about/fragment/index/{id}` 도 200 이다(v5 문서 1-2 의 미확인 항목) | `traits/BuilderWebFragmentTrait.php`, 1-3 |
| 평평한 `widgets` + `sections` | 옮기기가 배열 순서와 `section` 값 바꾸기로 끝난다. 트리는 "구역 → 블록" 두 단뿐 | `resources/about.php` |
| 토큰 | 색·글꼴은 이름으로만 고른다 | `builder_theme_helper.php` |
| SortableJS 1.15.2(MIT) | 끌어 옮기기. 메뉴 관리와 첨부 순서가 이미 쓴다 | `public/assets/builder/vendor/libs/sortablejs/`, `app-page-menu-list.js:225` |
| quill 편집기, 업로드 API, `tbl_file` | 글·이미지 입력 | `traits/BuilderApiFileTrait.php` |

### 1-2. 없거나 막히는 곳

| 막히는 곳 | 내용 | 맡을 이슈 |
|---|---|---|
| 초안을 그리는 길 | 화면·fragment 는 파일 설정만 그린다. 파일에 없는 블록의 fragment 는 404 [확인] | V2 |
| 편집용 표시 | 요소에 `data-widget` 은 있지만 그릴 것이 없는 블록(주소가 빈 이미지)은 HTML 이 없어 고를 자리도 없다 [확인: `block_image.php`] | V2 |
| `controls` | 정의에 적은 파일이 없고 읽는 코드도 없다. 블록·prop 이름도 영문뿐이다 [확인] | V4 (끝남) |
| `version` | 모두 1 이다. 초안과 게시 값에 적지만 견주는 코드는 없다 [확인] | V11, 3-8 |
| 덮어쓰기 층이 너무 좁다 | `isOverridable()` 이 이름이 `ref` 로 끝나는 키를 모두 막아 `url_ref` 인 **이미지 `src`·버튼 `url`** 을 못 바꾼다. 목록 타입인 **카드 `items`** 도 막힌다. 고객사가 "이미지만 바꾸기"도 지금은 안 된다 [확인: `Resource_checker.php:220-226`] | V10 |
| 새 화면 | 설정과 컨트롤러 파일이 둘 다 있어야 열린다(v5 W2). 브라우저에서 만든 초안만으로는 주소가 없다 [확인] | V8 (끝남) |
| 파일 다시 쓰기 | `Resource_converter::exportValue()` 는 배열 전체를 새로 쓴다. 파일의 주석·빈 줄·한 줄 배치가 사라진다. 요소 위치를 찾는 `findArrayElement()` 는 `$config['…'] = …;` 문장용이라 `return [...]` 에는 그대로 못 쓴다 [확인] | W25 |
| 계산하는 설정 파일 | `web_nav_config.php` 는 `.env` 를 보고 링크를 넣는다. 값으로 내보내 다시 쓰면 그 조건이 굳는다 [확인] | W25(거부), V7b(끝남: 템플릿의 파일은 값만 있다) |
| 업로드한 이미지 | `public/uploads/` 는 git 에 없다. 개발 서버에서 고른 이미지를 설정 파일에 적으면 운영에서 깨진다 [확인: `.gitignore:215`] | V5, V8 (끝남) |
| 달력·차트·통계의 데이터 | `widgetData` 도 파일 설정에서 블록을 찾는다. 초안에만 있는 블록은 404 가 된다 [확인: 코드] | 자리 표시로 두고 v8 |

### 1-3. 작은 시험 [확인]

`scripts/preview.sh` 서버(복사한 DB)에서 시험용 컨트롤러와 초안 층을 잠깐 만들어 보고 지웠다. 데스크톱 앱의 Chromium 브라우저 하나로만 봤다. 미리보기 서버는 `CSP_ENFORCE` 가 꺼져 있어 CSP 헤더가 없었으므로 시험 코드로 켜고 봤다.

| 본 것 | 결과 |
|---|---|
| 응답 헤더 | `X-Frame-Options: SAMEORIGIN`, CSP `frame-ancestors 'self'`·`frame-src 'self' …`·`connect-src 'self'`. **같은 사이트의 iframe 과 fragment 요청은 막히지 않는다.** 편집 화면에서 CSP 위반 이벤트 0건. 다른 도메인에서는 막힐 값이다 |
| `/about` 을 iframe 으로 | 부모가 안쪽 문서를 읽고 고칠 수 있다 |
| 블록 바꿔 끼우기 | fragment 를 받아 `[data-widget]` 요소를 갈아 끼웠다. 요청 하나에 0.25~0.3초(개발 환경) |
| 기기 폭 | iframe 폭 375·768·991 에서는 한 줄, 1280 에서는 두 칸. 미디어 쿼리가 iframe 폭을 따른다 |
| 저장하지 않은 초안 | 구역 순서·글·새 블록을 바꾼 JSON 을 검사기에 통과시켜 두고 `/about?draft=1` 로 그렸다. 화면과 새 블록의 fragment 가 모두 나왔고, 로그인하지 않은 요청에는 파일 값만 나왔다. 덮은 자리는 `web/Common::loadConfigs()` 끝 한 곳이다 |
| 나쁜 초안 | 모르는 키, web 금지 블록, `javascript:` 주소, 없는 구역을 검사기가 모두 error 로 막았다. `html` 안의 `onclick`·`<script>`·`onerror` 는 검사기를 통과하고 **그릴 때** 지워졌다 |
| 끌기 | 트리 안, iframe 안, **트리 → iframe** 모두 SortableJS 로 됐다. `sandbox="allow-same-origin"`(스크립트 금지)인 iframe 에서는 시작만 되고 옮겨지지 않았다 |
| 링크 누르기 | 부모가 iframe 문서의 click 을 가로채 이동을 막을 수 있다(스크립트를 막은 iframe 에서 확인) |

Safari·Firefox, 터치, 큰 화면에서의 속도는 보지 않았다.

---

## 2. 화면과 흐름 [제안]

### 2-1. 편집 화면

```
┌───────────────────────────────────────────────────────────────────────────┐
│ ← 목록   소개 (/about)     [↶][↷]   [휴대폰|태블릿|PC]    저장됨 12:03  [적용]│
├──────────────┬──────────────────────────────────────────────┬─────────────┤
│ 구조 │ 블록   │                                              │ 글          │
│              │        ┌──────────────────────────┐          │─────────────│
│ ▾ 구역 intro │        │   실제 화면 (iframe)      │          │ 내용        │
│   · 글: 소개 │        │   /about?draft=12         │          │ 제목 [소개 ]│
│ ▾ 구역 story │        │   ┏━━━━━━━━━━━━━━━━━━┓    │          │ 본문 [ …   ]│
│   · 글: 길   │        │   ┃ 고른 블록 테두리  ┃    │          │ 모양        │
│   · 글: 연혁 │        │   ┗━━━━━━━━━━━━━━━━━━┛    │          │ 정렬 ◧ ◫ ◨  │
│ [+ 구역]     │        └──────────────────────────┘          │ 폭 PC[6]    │
│              │                                              │ [복제][삭제]│
└──────────────┴──────────────────────────────────────────────┴─────────────┘
```

| 자리 | 하는 일 |
|---|---|
| 왼쪽 "구조" | 구역과 블록의 순서. 고르기·옮기기·지우기의 기준이 되는 곳 |
| 왼쪽 "블록" | 넣을 수 있는 블록. 누르면 고른 블록 뒤(없으면 고른 구역 끝)에 들어간다 |
| 가운데 | 실제 화면. 누르면 그 블록을 고르고, 링크와 폼은 동작하지 않는다 |
| 오른쪽 | 고른 것의 속성. 아무것도 고르지 않으면 화면의 제목·설명(`seo`) |
| 위 | 되돌리기, 기기 폭(375·768·1280), 저장 상태, 개발자 단계는 "적용", 고객사 단계는 "게시" |

### 2-2. 대표 흐름

| 흐름 | 개발자 단계 | 고객사 단계 |
|---|---|---|
| 새 페이지 | CLI 로 빈 화면을 만든 뒤(3-5) 편집기에서 연다. 처음에는 시스템 관리자만 열 수 있다 | 없음(개발자에게 요청) |
| 블록 넣기·옮기기·지우기 | 됨 | 6장 2 의 답까지 |
| 글·이미지 고치기 | 속성 패널. 글은 멈춘 뒤 0.5초에 저장하고 그 블록만 다시 그린다 | 같음 |
| 데이터 연결 | `public` 섹션이 있는 리소스와 그 `fields` 에서 고른다. 섹션 자체는 파일에서 만든다 | 없음 |
| 초안 확인 | 저장하면 `?draft=` 화면. 권한이 있는 사람만 본다 | 같음 |
| 끝내기 | 적용: JSON → CLI → 파일 → git diff 확인 → 커밋 | 게시: DB 에 새 판을 더함 |
| 되돌리기 | 편집 중 ↶, 적용 뒤에는 git | 이력에서 옛 판을 고르거나 "처음 디자인으로" |

### 2-3. 끌기 없이 하기

SortableJS 에는 키보드 조작이 없다(README 에 언급이 없고, 요청한 [이슈 1951](https://github.com/SortableJS/Sortable/issues/1951) 이 열려 있다). 그래서 **버튼과 키보드를 먼저 만들고 끌기는 그 위에 더한다.** 둘은 같은 함수(`move(id, 구역, 위치)`)를 부른다.

| 하는 일 | 키보드 | 버튼 |
|---|---|---|
| 고르기 | 트리에서 ↑ ↓ | 누르기 |
| 옮기기 | Alt+↑ ↓. 구역 끝에서 더 가면 다음 구역으로 | 위로·아래로·구역 고르기 |
| 넣기 | 블록 목록에서 Enter | `+` |
| 지우기·되돌리기 | Delete, Ctrl/⌘+Z | 삭제, ↶ ↷ |

- 옮긴 뒤 초점은 옮긴 항목에 남고, 결과("story 의 2번째로 옮김")를 `aria-live` 로 알린다. 입력 칸 안에서는 이 단축키를 받지 않는다.

---

## 3. 구조 결정 [제안]

### 3-1. 편집기 기술

| 선택지 | 판단 |
|---|---|
| **A. 번들러 없이 일반 스크립트(권장)** | 지금 화면 스크립트와 같은 방식이다. 초안이 단순한 배열 둘이고 화면은 서버가 그리므로 프레임워크가 맡을 일이 적다. 배포·시험(`node --test`)·CSP 가 그대로다 |
| B. 편집기만 빌드 도구 | 부품이 많은 편집기에는 편하지만, 파생 프로젝트마다 빌드가 생기고 PHP 만 배포하는 지금 흐름이 바뀐다 |
| C. 기성 편집기를 들여옴 | 저장 모양을 우리 schema 로 바꾸는 층이 따로 필요하다. 제품별 조사는 하지 않았다 [미확인] |

- 파일은 `public/assets/builder/js/editor/` 에 역할마다 하나: `EditorDraft`(값·되돌리기·저장), `EditorTree`, `EditorPreview`(iframe·fragment), `EditorPanel`(입력). `EditorDraft` 는 DOM 을 쓰지 않게 해 node 로 시험한다.
- 다시 볼 때: 입력 종류가 20개를 넘거나 블록 안에 블록을 넣게 되면 B 를 다시 검토한다.

### 3-2. 미리보기

| 선택지 | 판단 |
|---|---|
| **A. 실제 화면을 iframe 으로(권장)** | 1-3 에서 됐다. 폭이 진짜로 바뀌고, 편집기 CSS 와 섞이지 않고, 메뉴·바닥글까지 보인다 |
| B. 한 문서에 끼움 | `col-lg-*` 가 창 폭을 보므로 기기 폭을 흉내 낼 수 없다. 관리자 테마와 `theme.css` 가 같은 클래스를 다르게 칠한다 |

- **다시 그리기**: `settings` 만 바뀌면 그 블록의 fragment 로 갈아 끼운다. 순서·구역·폭·숨김·추가·삭제는 iframe 을 다시 읽고 스크롤 자리를 되돌린다. fragment 를 못 받는 화면(컨트롤러가 화면 함수를 직접 만든 곳)도 다시 읽기로 된다.
- **편집용 표시**: 초안으로 그릴 때만 블록의 칸에 `data-block-id` 를 붙이고, 그릴 것이 없는 블록은 자리 표시를 낸다. 방문자 HTML 은 바뀌지 않는다.
- iframe 에 `sandbox` 는 쓰지 않는다: 스크립트를 막으면 끌기가 안 되고, 같은 사이트의 스크립트를 허용하면 막는 뜻이 없다. 초안에는 스크립트를 넣을 자리가 없는 것이 방어선이다(4장). click·submit 은 부모가 가로챈다.

### 3-3. 초안을 서버가 그리는 규칙

초안은 **믿지 않는 자료**다. 서버의 초안 층 한 곳이 설정을 읽은 직후(V2 가 `setRouteConfig()` 로 정함, 9장)에 바꿔 끼우고, 화면과 fragment 가 같은 길을 지난다.

| 규칙 | 까닭 |
|---|---|
| 요청은 초안 번호만 준다(`?draft=12`). JSON 을 주소나 폼으로 받아 바로 그리지 않는다 | 저장할 때 검사한 것만 그린다. 다른 사이트가 보낸 내용을 우리 화면으로 그려 주지 않는다 |
| 초안에서 읽는 것은 `seo`·`sections`·`widgets` 뿐. `access`·`category`·`public`·`route` 는 파일 값 | 초안으로 권한이나 데이터 범위가 바뀌지 않는다 |
| 초안의 class·method 가 연 화면과 같아야 한다 | 다른 화면의 권한으로 보는 일을 막는다 |
| 편집 권한이 없거나, 없는 번호이거나, 화면이 다르면 모두 같은 404 | 초안이 있는지 알리지 않고, 파일 화면을 초안으로 오해하지 않는다 |
| 편집 권한이 있으면 그 화면의 `access` 대신 편집 권한으로 연다 | 비로그인 전용(`guest`) 화면은 로그인한 편집자가 열 수 없다. 블록이 읽는 데이터의 검사는 그대로 둔다 |
| 늘 `noindex`·`no-store`, canonical 없음 | 검색·캐시에 남지 않게 |
| 그릴 때 정의의 `platforms`·주소·HTML 검사가 다시 돈다 | 지금 있는 마지막 검사다. 초안이라고 건너뛰지 않는다 |

### 3-4. 저장 자리와 표 (`tbl_page_draft` 는 V1 에서 만듦, `tbl_page_publish` 는 V9)

```sql
-- 편집 중인 것. 화면 하나에 하나 (개발자·고객사 단계가 함께 쓴다)
CREATE TABLE `tbl_page_draft` (
  `draft_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `platform` varchar(20) NOT NULL, `class` varchar(64) NOT NULL, `method` varchar(64) NOT NULL,
  `doc` mediumtext NOT NULL,             -- JSON {seo, sections, widgets, versions}
  `base_hash` char(64) NOT NULL,         -- 편집을 시작할 때 원본 값의 해시
  `row_version` int unsigned NOT NULL DEFAULT 1,
  -- created_dt, created_id, updated_dt, updated_id
  PRIMARY KEY (`draft_id`), UNIQUE KEY (`platform`, `class`, `method`));

-- 게시한 것. 더하기만 하고 고치지 않는다. 화면마다 마지막 행이 지금 값 (고객사 단계)
CREATE TABLE `tbl_page_publish` (
  `publish_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `platform` varchar(20) NOT NULL, `class` varchar(64) NOT NULL, `method` varchar(64) NOT NULL,
  `doc` mediumtext DEFAULT NULL,         -- 덮어쓰기 JSON (3-6). NULL 이면 파일 그대로
  `memo` varchar(255) DEFAULT NULL,
  -- created_dt, created_id
  PRIMARY KEY (`publish_id`), KEY (`platform`, `class`, `method`, `publish_id`));
```

| 항목 | 결정 | 까닭 |
|---|---|---|
| 초안을 두는 곳 | DB. 브라우저에만 두거나 `cache/` 파일로 두지 않음 | 미리보기를 서버가 그리려면 서버에 있어야 하고, 고객사 단계에서 다시 만들지 않는다 |
| 사람마다 초안 | 만들지 않음. 화면 하나에 하나 | 합치기 화면이 필요 없다 |
| 동시 편집 | 저장할 때 `row_version` 이 다르면 409. "다른 사람이 고쳤습니다: 새로 읽기 / 내 것 JSON 받기" | 잠금은 풀리지 않는 일이 생긴다. 조용히 덮는 일만 막는다 |
| 저장 시점 | 멈춘 뒤 0.5초, 쉬지 않고 치면 3초마다 저절로(9장 V3). 틀린 입력은 칸 옆에 오류를 보이고 보내지 않는다 | 초안은 늘 검사를 통과한 상태가 된다. 새 블록은 필수 칸에 견본 값을 넣어 시작한다 |
| 편집 중 되돌리기 | 브라우저에서 초안 전체의 사본을 50개까지 | 예시 화면의 초안이 약 2KB 였다 |
| 게시 되돌리기 | 옛 행을 복사해 새 행으로 더함. "처음 디자인으로"는 `doc` NULL 행 | 이력이 지워지지 않는다 |
| 크기 한도 | 초안 256KB, 블록 100개 | 큰 요청으로 서버를 붙잡는 것을 막는다 |

### 3-5. 개발자 단계: 브라우저의 JSON 이 파일이 되는 길

```
편집기 ─저장→ tbl_page_draft ─[적용] 화면이 명령을 보여 줌
                    │
                    ├ 같은 서버:  php index.php module/cli page_apply 12          (먼저 dry run)
                    └ 다른 서버:  JSON 내려받기 → php index.php module/cli resource_apply web about < 파일.json
                                             │ 검사 → 원본 해시 대조 → 임시 파일 php -l → 바꾸기
                                             ▼
                          config/extra/web/resources/about.php → git diff → 커밋
```

- "적용" 버튼은 파일을 쓰지 않는다. 복사할 명령을 보여 줄 뿐이다. 웹 요청이 셸 명령을 부르는 길도 만들지 않는다.
- **W24·W25 에 더할 조건** (v5 문서 3장의 두 이슈가 이 모양을 받아야 편집기가 붙는다):
  1. 화면 하나의 JSON `{format: 1, platform, class, method, base_hash, screen: {seo, sections, widgets}}` 도 내보내고 받는다. 리소스 전체 JSON 과 나란히 둔다.
  2. 받은 키만 바꾼다. 나머지 키와 주석은 그대로 둔다. 바꾸는 배열 안의 주석은 사라지므로 dry run 이 알린다.
  3. 지금 파일의 해시가 `base_hash` 와 다르면 멈추고 차이를 보인다. 이어서 하려면 편집기에서 새 원본으로 다시 연다.
  4. 값이 상수·함수·변수로 된 파일은 거부한다. PHP 토큰으로 보아 글자·숫자·`true`·`false`·`null`·배열뿐일 때만 쓴다.
  5. `ENVIRONMENT` 가 `production` 이면 거부한다.
- **운영 서버**: `.env` 의 `PAGE_EDITOR` 가 편집기를 연다: 비움(기본, 닫힘)·`file`(개발자 단계)·`publish`(고객사 단계). 운영에서는 `file` 을 쓰지 않는다. 화면은 지금처럼 git 배포로 바뀐다. 운영에서 고치는 것은 고객사 단계의 덮어쓰기뿐이다.
- **새 화면**: `page_create web services 서비스` 가 설정 파일과 빈 컨트롤러를 만든다(이름은 허용 형식만, 이미 있으면 거부, `access` 는 `['USR000']`). 공개는 개발자가 파일의 `access` 를 고칠 때 된다.
- **이미지**: 개발자 단계에서 고른 업로드는 `page_apply` 가 `public/assets/web/img/pages/` 로 복사하고 주소를 바꿔 적는다. 복사하지 않으면 운영에서 깨진다(1-2). 다른 서버의 JSON 이면 파일이 없으므로 error 로 알린다.

### 3-6. 고객사 단계: 덮어쓰기

**어디까지 바꾸나** (6장 2)

| 단계 | 바꿀 수 있는 것 | 필요한 것 |
|---|---|---|
| **1. 글·이미지(먼저)** | `overridable` 인 값: 글, 이미지, 링크, 카드 항목, 정렬·단계 같은 모양 | 1-2 의 좁은 규칙을 푼다. 값마다 검사하므로 가장 안전하다 |
| 2. 순서·숨기기 | 블록·구역의 순서, 숨기기 | 순서 목록을 합치는 규칙(아래) |
| 3. 블록 추가 | 허용한 정적 블록을 구역에 더함 | 추가한 블록을 DB 에만 두는 규칙. 요구가 있을 때 |

- 권한·데이터 출처(`access`·`public`·`resource`·`bind`)는 어느 단계에서도 고객사가 못 바꾼다.
- `url_ref` 는 다른 설정을 가리키는 값이 아니라 주소의 모양 검사다. `isOverridable()` 이 이것만 예외로 받게 하고 `src`·`url`·`link`·`items` 에 `overridable` 을 적는다. `items` 는 목록을 통째로 한 값으로 본다.
- **게시한 값의 모양**: `{widgets: {"a5k1t9w": {"title": {"value": "우리 회사", "base": "소개"}}}}`. `base` 는 고칠 때의 파일 값이다. 공급자(`Resource_override_provider`)가 `value` 만 꺼내 지금 층에 준다. 층의 모양은 바뀌지 않는다.
- 덮어쓰기는 요청마다 읽히므로 그 화면 하나의 행만 읽는다. 화면을 안 뒤에 그 화면의 값만 가진 공급자를 층에 준다(9장 V9). 다른 화면의 블록을 가리키는 설정은 파일 값을 본다.

**파일이 바뀌었을 때** (6장 1). 값 하나하나로 본다.

| 상황 | 화면에 나오는 것 | 편집기의 알림 |
|---|---|---|
| 개발자가 다른 값을 고침 | 둘 다 반영 | 없음 |
| 고객사가 고친 **같은 값**을 개발자도 고침(지금 파일 값 ≠ `base`) | **고객사 값** | "디자인 원본이 바뀌었습니다: 내 값 유지 / 새 원본 쓰기" |
| 고객사가 고친 블록을 개발자가 지움 | 나오지 않음 | 고친 값을 보여 주고 버릴지 묻는다. 저절로 지우지 않는다 |
| 칸이 없어졌거나 고객사가 바꿀 수 없는 칸이 됨 | 파일 값 | 고친 값을 보여 주고 버릴지 묻는다 |
| 파일에서 `id` 를 지워, 순서로 붙은 id 가 고친 값의 id 와 같아짐 | 고객사 값(다음 배포에서 다른 블록에 덮일 수 있음) | 개발자에게 알리거나 버리라고 알린다 |
| 고친 값이 새 schema 에 맞지 않음 | 파일 값(지금 층의 동작) | 그 칸을 고치라고 알린다 |
| (2단계) 새 블록이 파일에 생김 | 파일에서 바로 앞에 있던 블록 뒤 | 없음 |

- 배포할 때 알 수 있게 `page_overrides web` CLI 가 어긋난 값을 보여 준다([resources.md](resources.md) 14장). 법적 문구처럼 고객사가 바꾸면 안 되는 값은 블록에 `lock: true` 를 적는다(9장 V10).

### 3-7. 속성 패널: schema → 입력

`controls` 는 **묶음·보일 조건·입력 종류·견본 값만** 적는다. 타입·허용 값·필수는 `props` 에 이미 있으므로 다시 적지 않는다. 모양은 `schemas/controls.php` 가 정하고 `Resource_checker::checkControls()` 가 본다.

```php
// block.image.php
'controls' => [
    'groups' => ['content' => ['src', 'alt', 'link', 'new_tab'], 'style' => ['ratio'], 'advanced' => ['width', 'height']],
    'show_if' => ['new_tab' => 'link'],          // link 에 값이 있을 때만 보인다
    'sample' => ['src' => '/public/assets/web/img/sample.svg', 'alt' => 'Sample image'],   // 새로 넣을 때의 값
],
```

| 키 | 규칙 |
|---|---|
| `groups` (필수) | `content`·`data`·`style`·`advanced` 넷뿐이고 적은 차례로 보인다. `advanced` 는 접힌다. 적지 않은 prop 은 `advanced` 끝에 붙는다 |
| `show_if` | `{칸: 다른 칸}`. 빈 글자·`false`·빈 목록은 값이 없는 것이다. 자기 조건이 있는 칸은 가리킬 수 없다. 숨긴 값은 지우지 않는다 |
| `inputs` | 타입만으로 알 수 없을 때만: `textarea`·`rich_text`. 글 prop 에만 |
| `items` | `{목록 칸: {show_if, inputs}}`. 목록의 항목 하나 안의 칸에 같은 규칙을 쓴다. 항목 안에서는 `textarea` 만 된다(HTML 은 `block.text` 의 `html` 만 저장할 때 정화한다) |
| `sample` | 그대로 저장되는 settings. 글은 영어로 적고, 언어마다의 글은 이름 파일의 `sample` 이 칸마다 덮는다 |

| schema | 입력 |
|---|---|
| `lang`·`string` | 한 줄 글. `inputs: {memo: 'textarea'}` 로 여러 줄. `lang:` 로 시작하는 값은 번역 이름임을 보여 준다 |
| `block.text` 의 `html` | `inputs: {html: 'rich_text'}` → 있는 quill. 저장 때도 정화해 보이는 것과 나가는 것을 맞춘다 |
| `enum` / `bool` / `int` | 버튼 묶음(넷 이하) 또는 선택 / 스위치 / 숫자(`min`·`max`) |
| `url_ref: image` | 올리기·최근 이미지·주소. 고르면 `alt` 로 초점을 옮긴다. 장식용이면 빈 값을 고르게 한다 |
| `url_ref: link` | 사이트 화면 목록(`route_config`), 바깥 주소, 메일·전화 |
| `ref: token` | 토큰 색 견본. 색 코드 입력은 없다 |
| `list` of `object` | 접히는 항목 목록. 추가·복제·옮기기·삭제 |
| `resource`·`bind`(`public_field`) | `public` 섹션이 있는 리소스 목록 → 그 `fields`. `items` 와 `resource` 는 "직접 적기 / 데이터" 중 하나 |
| 모르는 모양 | 고칠 수 없는 값으로 보이고 그대로 보존한다 |

- **`controls` 가 있는 블록만 블록 패널에 나온다.** 준비되지 않은 블록이 저절로 열리지 않고, v8 에서 관리자 블록도 같은 방법으로 켠다. 메뉴·바닥글 블록은 화면마다 놓지 않으므로 뺀다.
- 이름·설명·고르는 값의 이름은 `language/{언어}/builder/component_lang.php` 에 둔다. 파생 프로젝트의 이름은 `component_web_lang.php` 에 따로 적는다([components.md](components.md) 7-13). 없으면 영문 `title`·prop 이름. 정의 파일은 언어에 묶이지 않는다.
- 블록마다 공통: 폭(`colspan`, 기기별), 숨기기(`hide`, "권한이 아님" 안내), 구역. 구역은 `width`·`background`·`space`·`hide`.

### 3-8. 컴포넌트 `version` 이 오를 때

- 규칙은 그대로다: prop 을 지우거나 바꾸지 않고 더한다. 더하기만 하면 `version` 을 올리지 않는다.
- 초안과 게시 값에 쓴 블록의 버전을 적는다(`versions: {"block.text": 1}`). 정의가 더 높으면 편집기가 "확인 필요"로 알리고, 틀린 값은 층이 버린다. **견주는 코드는 아직 없다**(9장 V11): 지금 정의의 버전은 모두 1 이고, 없어진 칸과 받지 않게 된 값은 버전 없이도 값마다의 검사가 찾는다. 버전으로만 알 수 있는 것은 값은 그대로인데 뜻이 바뀐 경우뿐이라, 처음으로 올릴 때 이행과 함께 만든다.
- 자동 이행은 **처음으로 `version` 이 오를 때** 만든다. 모양은 `migrations: {2: {rename: {옛: 새}, values: {prop: {옛: 새}}}}` 같은 데이터로 한다. PHP 함수로 하면 v7 의 다른 언어 구현이 쓸 수 없다. 파일의 값은 CLI 가 고치고 요청 때 고치지 않는다.

### 3-9. 어디에 두나

편집기 틀은 관리자 화면(`/admin/pageEditor`)이고, 자료는 **고치는 화면이 속한 플랫폼의 주소**에서 온다. 설정·블록 정의·검사가 그 요청의 플랫폼(`PLATFORM_NAME`)을 따르기 때문이다.

| 자리 | 주소 |
|---|---|
| 틀 | `/admin/pageEditor` (`PAGE_EDITOR` 가 비면 404. `file` 이면 시스템 관리자만, `publish` 면 메뉴 권한) |
| 초안 API | web 화면은 `/api/pageDrafts`, 관리자 화면(v8)은 `/admin/api/pageDrafts`. 컨트롤러는 하나 |
| 게시 API | `/api/pagePublishes` (`publish` 에서만, V9) |
| 미리보기 | `/{화면}?draft={번호}`, `/{class}/fragment/{method}/{id}?draft={번호}` |

`/api/*` 는 보통 `public` 이나 `member` 로 열지만, `member` 는 비로그인에 401 을 준다. 편집 권한이 없으면 모두 같은 404 여야 하므로 초안 API 는 `auth none` 으로 두고 컨트롤러가 가장 먼저 `canEditPage()` 를 본다(V1). 미리보기·API·게시가 모두 이 함수 하나를 쓴다.

---

## 4. 보안

| 위험 | 막는 방법 | 이슈 |
|---|---|---|
| 편집 권한이 없는 사람 | `canEditPage($platform, $class, $method)` 한 곳. `file` 에서는 시스템 관리자(`USR000`)만. `publish` 에서는 관리자 메뉴 "페이지 편집"의 권한. 회원 등급은 늘 거부 | V1, V9 |
| 남의 초안이 보임 | 3-3 의 규칙. 모든 거부가 같은 404 | V2 |
| 초안으로 권한·데이터를 넓힘 | 읽는 키 셋만. `resource` 는 `public` 섹션이 있는 것만, 칸은 `public.fields` 만(그리는 쪽이 이미 막는다) | V1, V2 |
| HTML 을 받는 블록 | `block.text` 의 `html` 뿐이다. 저장·그리기 두 번 정화. **임의 HTML·스크립트·CSS 블록은 만들지 않는다.** 지도·동영상은 번호만 받는 전용 블록으로 | V6 |
| 편집기 화면의 XSS | 초안의 글자는 편집기에서 `textContent`·`value` 로만 넣는다. 서버가 정화한 fragment 와 quill 만 예외 | V3, V6 |
| 구조 값(블록·뷰·클래스 이름) | 검사기의 등록 목록·`pattern`. 뷰 이름은 정의에서만 온다(지금 구조) | V1 |
| 업로드 | 편집 권한 필요. gif·jpg·png 만, **SVG 는 받지 않음**(지금 업로드 설정과 같다), 크기 한도, 이름은 서버가 정함. 사진의 위치 같은 메타데이터는 없앤다. 지우기는 만들지 않는다(다른 화면이 쓰는지 알 수 없음) | V5 (끝남) |
| CSRF | 바꾸는 요청은 모두 API 의 POST·PUT·DELETE 로 보내 지금의 Origin 검사를 지난다(`core/MY_Controller_API.php:152`). Origin 과 Referer 가 모두 없는 요청은 그 검사가 통과시키므로 편집 API 는 거부한다. GET 은 아무것도 바꾸지 않는다 | V1 |
| 클릭재킹 | 지금의 `frame-ancestors 'self'` 유지 | – |
| 편집기 화면 CSP | 지금 정책 그대로. 더할 출처가 없다(1-3) | V3 |
| 파일 쓰기 | CLI 만. 이름은 허용 형식, 값은 데이터로만, `php -l`, 실패하면 되돌림 | W25, V8 |
| 누가 바꿨나 | 초안·게시 행의 `created_id`·`updated_id`. 게시 이력은 고치거나 지우지 않는다 | V9 |

감사 대상: **W25, V1, V2, V5, V8, V9, V10** 과 끝의 전체 감사(V13).

---

## 5. 이슈 나누기 [제안]

번호 V 는 이 문서 안의 이름이다. 크기: S = 파일 몇 개, M = 한 세션, L = 한 세션을 꽉 채움. 공통 확인은 `resource_check web`·`admin` error 0, `npm run lint`, `npm run test:js`, `scripts/test.sh all`, 방문자 화면의 HTML 이 전과 같음이다.

| # | 이슈 | 먼저 | 크기 | 따로 확인할 것 | 감사 |
|---|---|---|---|---|---|
| **지금 v5 에서** | | | | | |
| W24 | `resource_export` (v5 문서 3장 + 3-5 의 화면 JSON) | 끝남(W4, W8) | M | 내보내고 다시 읽은 값이 같음 | – |
| W25 | `resource_apply` (v5 문서 3장 + 3-5 의 조건 2~5) | W24 | L | 주석·다른 키 보존, 해시가 다르면 멈춤, 계산하는 파일 거부 (끝남, 9장) | **예** |
| **첫 편집기** | | | | | |
| V1 | `tbl_page_draft`(migration), 초안 API(열기·저장·버리기), `canEditPage()`, `PAGE_EDITOR` | – | M | 회원·관리자·비로그인 거부, 나쁜 초안 422, 버전이 다르면 409, `access` 를 넣으면 422 (끝남, 9장) | **예** |
| V2 | 초안으로 그리기: 화면·fragment 의 `?draft=`, 편집용 표시 | V1 | M | 3-3 의 표 전부. `draft` 없는 요청은 표를 읽지 않음 (끝남, 9장) | **예** |
| V3 | **편집 화면 첫 판**: 트리(버튼·키보드로 옮기기·넣기·지우기), 미리보기, 기본 입력(글·선택·스위치·숫자), 저절로 저장, 되돌리기, 기기 폭, JSON 받기 | V2 | L | 정적 블록 네 개로 `/about` 을 키보드만으로 고침. 실제 브라우저 (끝남, 9장) | – |
| **쓸 만하게** | | | | | |
| V4 | `controls`·한국어 이름·견본 값, 검사기 규칙. 블록 패널 | V3 | M | `controls` 가 없는 prop 을 가리키면 error. JSON 왕복 (끝남, 9장) | – |
| V5 | 이미지 올리기·고르기 | V3 | M | SVG·가짜 확장자·권한 없는 업로드 거부 (끝남, 9장) | **예** |
| V6 | 글 편집(quill), 카드 항목 목록, 링크 고르기, 데이터 연결 | V4 | L | 공개하지 않은 리소스·칸이 목록에 없음. 붙여 넣은 HTML 정화 (끝남, 9장) | – |
| V7 | 끌어 놓기(트리·블록 패널 → 트리·미리보기). 토큰·메뉴·바닥글 편집 화면 | V4 | L | 끌기와 키보드의 결과가 같음. 계산하는 `web_nav_config` 는 보기만 (끝남, 9장 V7a·V7b) | – |
| V8 | `page_apply {초안}`(이미지 복사 포함), `page_create` | W25, V3 | M | 이름·경로 거부, 중간 실패 뒤 원래 파일, 운영에서 거부 (끝남, 9장) | **예** |
| **고객사 (v5 태그 뒤)** | | | | | |
| V9 | `tbl_page_publish`, 덮어쓰기 공급자, 게시·이력·되돌리기, 편집 메뉴 권한 | V6 | L | 게시 전에는 방문자 화면이 그대로. 게시 표가 비면 지금과 같은 HTML. 권한 없는 게시 거부 (끝남, 9장) | **예** |
| V10 | `overridable` 넓히기(이미지·링크·카드 항목), `lock`, 고객사용 간단한 패널 | V9 | M | 막힌 키를 API 로 직접 보내도 거부 (끝남, 9장) | **예** |
| V11 | 파일이 바뀌었을 때의 알림과 고르기, `page_overrides` | V9 | M | 3-6 의 표 전부 (끝남, 9장) | – |
| V12 | 순서·숨기기 덮어쓰기 (6장 2 에서 B 를 고르면) | V11 | M | 파일에 블록이 늘고 줄 때의 순서 | – |
| **끝** | | | | | |
| V13 | 사용 안내, 전체 감사, 태그 | 전부 | M | `docs/template-audit.md` 절차. Safari·Firefox·화면 낭독기 | **예** |

- **가장 먼저 써 볼 수 있는 편집기는 V3, 세 번째 이슈다**(V1 → V2 → V3). 예시 화면을 열어 글을 고치고 블록을 옮기고 초안을 볼 수 있다. W24·W25 를 나란히 하면 JSON 을 받아 바로 파일에 적용할 수 있다. `controls`·이미지 올리기·끌어 놓기는 일부러 뒤로 뺐다. V3 의 입력은 `props` 만으로 만든다.
- **지금 바로 열 수 있는 것**: W24 와 V1. 서로 기다리지 않는다. V1~V8 은 끝난 W1~W9 만 쓰고 게시판·쇼핑·결제(W12~W23)를 쓰지 않는다. 겹칠 파일은 `controllers/web/Common.php`, `schema.sql`, 언어 파일이다.
- 브랜치는 6장 3 의 답에 따른다. 고객사 단계는 운영 DB 를 바꾸므로 v5 태그 뒤에 한다.
- V4 뒤에는 V5·V6·V7 을, V9 뒤에는 V10·V11 을 나란히 할 수 있다.

---

## 6. 사용자가 정할 것

**결정(사용자 2026-12-25)**: 1 은 **A**(고객사 값을 보이고 "원본이 바뀜"을 알림), 2 는 **A**(글·이미지·링크만). 그래서 V12(순서·숨기기)는 하지 않는다. 고객 요청이 생기면 다시 연다.

| # | 질문 | 선택지 | 추천 | 언제까지 |
|---|---|---|---|---|
| 1 | 고객사가 고친 문구를 개발자도 파일에서 고쳤다면 무엇을 보여 주나 | A: 고객사 값, 편집기에 "원본이 바뀜" 알림 / B: 개발자 값, 고객사 값은 이력에만 / C: 사람이 고를 때까지 옛 화면 | **A**. 고객이 직접 바꾼 문구가 배포 때문에 말없이 사라지는 일이 가장 나쁘다. 같은 값을 둘 다 고쳤을 때만 해당하고 나머지는 둘 다 반영된다. 꼭 개발자 값이어야 하는 곳은 잠근다 | V9 전 |
| 2 | 고객사 담당자가 어디까지 바꾸나 | A: 글·이미지·링크만 / B: A + 블록 순서와 숨기기 / C: B + 블록 추가 | **A 로 시작하고 요청이 있으면 B**. A 는 화면이 깨질 일이 거의 없고 배포와도 잘 합쳐진다. C 는 고객사 화면이 원본과 멀어져 유지보수가 어렵다 | V9 전 |
| 3 | 편집기 개발을 언제 시작하나 | A: 지금 v6 브랜치를 만들어 V1 부터(v5 의 변경은 v5 → v6 로 계속 가져옴) / B: v5 를 모두 끝내고 태그를 단 뒤 | **A**. 편집기의 첫 부분은 쇼핑·결제를 쓰지 않아 기다릴 까닭이 없다. 대신 브랜치가 하나 늘어 합치는 일이 생긴다 | V1 전 |

이 문서가 정한 것 중 바꾸고 싶을 수 있는 것: 새 페이지는 개발자만 CLI 로 만듦(3-5), 임의 HTML 블록 없음(4장), 화면마다 초안 하나를 함께 씀(3-4), 고객사가 게시할 때 승인 절차 없음(이력으로 되돌림).

---

## 7. v7·v8 이 볼 것

- **v7 다른 언어**: 초안·화면 JSON, `props`, `controls`, `migrations` 가 모두 데이터다. 다른 언어 구현이 맞출 것은 셋이다: 검사 규칙(특히 `url_ref`·`token_ref`·`public_field` 처럼 이름만 있고 뜻은 PHP 에 있는 것), fragment 응답 `{html, widgets, assets}`, `?draft=` 의 규칙(3-3). 검사 결과를 견줄 공통 예제(좋은 JSON·나쁜 JSON)를 V1 의 시험 자료로 두면 그대로 쓴다. `pattern` 은 PCRE 다. JS 로도 검사하려면 두 쪽에서 같은 뜻인 식만 써야 한다.
- **v8 관리자 화면**: 초안 표와 API 에 `platform` 이 있고 블록 패널은 `controls` 로 켠다. 더할 일은 관리자 블록의 `controls`, `widgets` 를 적지 않은 기본 화면을 `widgets` 로 풀어 여는 것, `widgetData` 가 초안을 읽는 길, 스크립트가 있는 블록을 갈아 끼울 때 `BuilderFragment` 의 정리(`remove`)·`mount` 를 쓰는 것이다.
- **PMS 연결**: PMS 가 다른 도메인이면 지금 헤더(`X-Frame-Options`, `frame-ancestors 'self'`)와 `SameSite=Lax` 쿠키 때문에 편집기를 PMS 화면 안에 끼울 수 없다. **새 창으로 열고 JSON 을 주고받는 것**을 기본으로 한다. 헤더를 넓히지 않는다. PMS 가 만든 설정도 같은 화면 JSON 과 같은 검사·적용 명령을 지난다.
- 리소스 만들기(표·모델·폼 설정)는 이 편집기의 범위가 아니다. 화면 JSON 에 `form`·`public` 을 섞지 않고 W24 의 리소스 전체 JSON 으로 따로 다룬다.

---

## 8. 확인하지 못한 것

- Safari·Firefox·터치 화면에서의 iframe 끌기와 click 가로채기. 끌기는 자동 조작으로 몇 번 해 본 것이다.
- S3 에 실제로 올려 보지 않았다. 주소의 모양과 CSP 는 정했다(9장 V5): CDN 의 `https` 전체 주소를 그대로 저장하고 `img-src https:` 를 지난다. 버킷·CDN 에서 그 주소가 로그인 없이 열리는지는 S3 를 쓰는 프로젝트에서 본다.
- 블록이 많은 화면(50개 이상)에서 iframe 을 다시 읽는 시간.
- SortableJS 의 기능·라이선스는 2026-12-24 에 Context7(`/sortablejs/sortable`)과 [공식 README](https://github.com/SortableJS/Sortable/blob/master/README.md) 로 봤다. iframe 사이의 끌기는 공식 문서에 없다.

---

## 9. 구현 기록

쓰는 법(고객사 담당자용·개발자용)은 [page-editor-guide.md](page-editor-guide.md).

### V1 초안 저장·초안 API·편집 권한 (빌더-213)

**한 것**

| 자리 | 내용 |
|---|---|
| `tbl_page_draft` | 3-4 의 모양. `docs/schema/schema.sql`, `docs/migrations/2026-12-24-page-draft.sql` |
| `page_editor_mode()` (`common_helper.php`) | `.env` 의 `PAGE_EDITOR` 가 `file` 이고 운영이 아니면 `'file'`, 나머지는 모두 `''`. `publish` 는 V9 에서 열었다 |
| `canEditPage($platform, $class, $method)` (`BuilderCommonTrait`) | 화면과 API 가 함께 쓴다. `file` 에서는 `web` 만, 지금 토큰인 세션의 `USR000` 만. 등급·삭제·탈퇴는 DB 에서 다시 본다 |
| `libraries/Page_draft.php` | 초안의 거절·정리·검사·해시·JSON. DB 와 권한은 모른다 |
| `controllers/api/PageDrafts.php`, `Model_Page_Draft` | 아래 API |
| `tests/contract/draft.json` | 좋은 JSON·나쁜 JSON(알려야 할 칸)·해시 예제. v7 의 다른 언어 구현도 쓴다 |

**API** `/api/pageDrafts?class=about&method=index`. 화면은 번호가 아니라 이름으로 가리킨다. 첫 저장 전에는 번호가 없고, 권한을 볼 때 화면을 먼저 알아야 하기 때문이다.

| 요청 | 하는 일 |
|---|---|
| GET | 초안. 없으면 파일 값(`draft_id: null`, `row_version: 0`). 아무것도 저장하지 않는다 |
| PUT, JSON `{draft_id, row_version, base_hash, screen: {seo, sections, widgets}}` | 저장. 연 값에서 `screen` 만 바꿔 그대로 돌려준다. 응답은 정화하고 id 를 준 `screen` 과 새 `row_version`, `warnings` |
| DELETE `&draft_id=&row_version=` | 버리기. 파일에서 사라진 화면의 초안도 버릴 수 있다 |

- **`save_id`(선택)**: PUT 에 요청마다 새로 만든 글자(영문 소문자·숫자 8~40자)를 넣으면 그 초안의 답에 그대로 있다. 저장됐는데 답만 잃은 편집기가 409 를 받았을 때 서버의 초안이 자기가 보낸 것인지 안다. 화면의 내용으로 견주면 정화한 HTML 이 보낸 것과 달라 남의 저장으로 본다.
- 응답의 `data[0]`: `platform`·`class`·`method`·`draft_id`·`row_version`·`save_id`·`base_hash`·`file_hash`·`saved_dt`·`screen`·`warnings`.
- 틀린 칸은 `errors[].param`(`widgets[0].settings.url`), 까닭은 `errors[].type` 으로 나눈다.

| 상태 | `type` | 언제 |
|---|---|---|
| 404 | `API_NOT_EXIST` | 편집 권한 없음(비로그인·끊긴 세션 포함), 편집기 닫힘, 없는 화면, 컨트롤러가 없는 화면, `web` 이 아닌 플랫폼, 버릴 초안이 없음 |
| 403 | `origin` | 편집자의 쓰기인데 Origin 과 Referer 가 모두 없음. 다른 사이트면 공통 검사의 403 |
| 422 | `invalid` | 모양·모르는 키·검사기 error |
| 422 | `no_widgets` | `widgets` 를 적지 않은 화면(목록·폼·컨트롤러가 그리는 화면). 있는 화면이라 404 로 숨기지 않는다. `'widgets' => []` 는 열린다 |
| 409 | `conflict` | 다른 사람이 먼저 저장했거나 버림. 동시에 처음 저장한 경우도 같다 |
| 409 | `file_changed` | 연 뒤 첫 저장 전에 파일이 바뀜. 다시 열어야 한다 |
| 413 | `too_large` | 요청 본문이나 저장할 JSON 이 256KB 를 넘음 |

**정한 것**

- **세 키 밖의 키는 무시하지 않고 422.** 처음 제안은 "무시"였다. 조용히 버리면 `access` 를 보낸 쪽이 바뀐 줄 안다. 파일 설정의 모르는 키도 검사기가 error 로 본다.
- **세 키는 모두 있어야 한다.** 빠진 `widgets` 를 빈 목록으로 읽으면 블록이 모두 지워진다.
- **저장과 버리기는 `draft_id` 와 `row_version` 을 함께 본다.** 버리고 새로 만든 초안의 `row_version` 은 다시 1 이라, 버전만 보면 옛 화면이 새 초안을 덮는다.
- **`base_hash` 는 서버가 파일에서 계산한 값만 저장한다.** 요청의 값은 첫 저장 때 견주는 데만 쓰고 그 뒤에는 읽지 않는다.
- **해시**: `Page_draft::hash(메서드 설정)`. 세 키만, 없는 키는 `[]`, 없는 블록 id 는 위치 id, 객체의 키는 바이트 순서로 정렬, 공백 없는 JSON 의 SHA-256. 로더가 정리하기 전의 파일 값으로 계산해도 같다.
- **막는 문제는 초안 안의 것뿐이다.** 화면의 다른 키·다른 화면·토큰·메뉴의 문제는 돌려주지 않는다. 다른 화면의 모달 버튼이 가리키던 블록을 초안에서 지운 경우도 여기서는 알리지 않는다. 적용할 때 `resource_check` 가 잡는다.
- 구역도 100개까지. 256KB 안에 구역을 수만 개 넣는 요청을 막는다.
- 이미 위치 id(`text-1`)로 열린 블록은 그 id 를 그대로 저장한다. 7자 id 는 id 없이 온 블록에만 준다(첫 글자는 영문자).
- 검사기가 빈 글자 `component`·`id`·구역 `id` 를 놓치던 것과, 블록의 `component` 가 글자가 아닐 때 PHP 오류가 나던 것을 고쳤다.

**V2 가 볼 것**

- 권한은 `canEditPage()`, 거부는 `show_404()`. 초안은 `draft_id` 로 읽고 `class`·`method` 가 연 화면과 같은지 본다. `method` 는 `index` 주소가 아니라 `methods` 의 이름이다.
- `Page_draft::decode($row->doc)` 는 세 키만 돌려준다. 그대로 메서드 설정에 `array_merge` 하면 다른 키는 파일 값으로 남는다.
- `widgets` 가 빈 초안도 저장된다. 지금 `hasWidgets()` 가 거짓이면 화면이 없는 것으로 보므로, 초안에서는 빈 화면을 그려야 한다.
- 저장한 뒤 정의나 다른 설정이 바뀌어 지금은 틀린 초안이 있을 수 있다. 그릴 때의 검사를 건너뛰지 않는다.

**V3 가 볼 것**

- 요청은 `Content-Type: application/json`, `X-Requested-With: XMLHttpRequest`. 토큰 헤더는 필요 없다. 브라우저의 `fetch` 는 PUT·DELETE 에 Origin 을 붙인다.
- 저장한 뒤에는 응답의 `screen`(id·정화한 HTML)과 `row_version`·`draft_id` 로 바꾼다. 응답 전에 다음 저장을 보내면 자기 자신과 409 가 난다. 저장은 한 번에 하나씩 보낸다.
- `file_hash` 가 `base_hash` 와 다르면 편집을 시작한 뒤 파일이 바뀐 것이다. 저장은 되지만 파일에 적용할 때 멈춘다(3-5).
- 빈 `seo`·`settings` 는 `{}` 로 온다. 그 안쪽의 빈 객체(`params` 등)는 `[]` 로 올 수 있으므로 이름 있는 값을 넣기 전에 객체로 바꾼다.

**W25 가 볼 것**

- 지금 파일의 해시는 `Page_draft::hash($data['route']['methods'][$method])` 로 계산해 `base_hash` 와 견준다. 따로 만들지 않는다.
- 화면 JSON 의 `screen` 은 `refuse()` → `clean()` → `check()` 를 그대로 지나게 한다. `sanitize_rich_html()` 이 필요하므로 `builder/builder_api` helper 를 올린다.
- `[]` 와 없는 키의 해시가 같다. 파일에 없던 `seo`·`sections` 가 빈 값으로 오면 적지 않아도 된다.

**V9 가 볼 것**: `canEditPage()` 에 `publish` 와 화면별 권한을 더한다. 덮어쓰기 공급자가 켜지면 API 가 읽는 설정에 덮은 값이 섞이므로 `base_hash` 는 덮기 전 값으로 계산해야 한다.

### V2 초안으로 그리기 (빌더-216)

**한 것**

| 자리 | 내용 |
|---|---|
| `traits/BuilderWebDraftTrait.php` (`web/Common` 이 씀) | `?draft=` 를 보고 초안을 끼우는 한 곳(`applyDraft`)과 자리 표시. `draft` 가 없으면 바탕 함수를 부르기만 한다 |
| `web/Common.php` | 초안은 `access` 대신 편집 권한으로 연다. 링크·버튼이 열리는지는 편집자가 아니라 방문자로 본다(`isOpenToViewer`). canonical·공유 정보 없음 |
| `BuilderWebPublicBlockTrait.php`, `block_repeat.php` | 초안에서 없는 레코드·끝을 넘은 쪽은 404 대신 자리 표시. 쪽 링크와 검색 폼이 `draft` 를 이어 간다 |
| `widgets.php` | 초안 화면만 칸에 `data-block-id` |
| `Model_Page_Draft::findDraft()` | 번호와 화면이 모두 맞는 초안만 |
| `tests/app/integration/PageDraftViewTest.php` | 아래 규칙 전부 |

**정한 것**

- **끼우는 자리는 `loadConfigs()` 끝이 아니라 `setRouteConfig()` 다.** `loadConfigs()` 때는 fragment 요청이 가리키는 메서드를 아직 모른다. 화면과 fragment 가 여기서 만난다.
- **404 가 먼저다.** `draft` 가 붙은 요청은 로그인 화면으로 옮기지 않고(회원 화면도) 그 자리에서 404 로 끝난다. 본문은 없는 화면·없는 블록의 404 와 같다. 빈 값(`?draft=`)도 404 다. 운영과 편집기를 닫은 곳에서도 같다. 그래서 **사용자 페이지는 `draft` 를 다른 뜻의 쿼리 이름으로 쓸 수 없다.** `/` 만은 전처럼 쿼리를 붙여 첫 화면으로 옮긴다.
- **초안이라도 열리지 않는 화면**: 지금 파일에 `widgets` 가 없는 화면. 초안 API 의 422 `no_widgets` 와 같은 기준이다.
- **그릴 때 저장 때와 같은 검사(`Page_draft::check`)를 다시 한다.** 막는 문제가 있는 블록은 그리지 않고 그 자리에 까닭을 적는다. 예외·PHP 경고·DB 오류도 그 블록에서 멈추고 내용은 로그에만 남긴다.
- **자료를 브라우저가 읽는 블록(목록·검색 폼·폼·상세·댓글·달력·차트·통계 카드)은 자리만 보인다.** API 가 편집자의 로그인으로 답해 방문자는 못 볼 행이 나오기 때문이다. 정의의 `kind` 가 `static`·`trigger` 인 것만 그린다. `block.repeat`·`block.record` 는 누가 보든 같은 `public` 섹션만 읽으므로 그대로 그린다.
- **모달 버튼과 메뉴 링크는 그 화면의 방문자 모두가 열 수 있을 때만 그린다.** `public`·`guest` 화면은 비로그인, `member` 화면은 등급을 모르는 회원, 등급을 적은 화면은 그 등급 전부로 본다. 위 메뉴·바닥글도 방문자의 것으로 나온다.
- **헤더**: `X-Frame-Options: SAMEORIGIN` 과 `frame-ancestors 'self'` 가 이미 같은 출처의 iframe 을 허용해 바꾸지 않았다. 초안 요청에만 `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow` 를 더한다(404 포함). 초안을 넣는 서버 캐시는 없다(사이트맵은 파일 설정만 읽는다).
- `noIndex` 화면의 클래스 주소는 기준 메서드로 옮기지 않고 그 자리에서 그린다. 옮기면 `draft` 가 떨어져 파일 화면이 나온다.

**자리 표시** `<div data-draft-notice="종류">`

| 종류 | 언제 |
|---|---|
| `error` | 검사 error, 없는 구역, 공개하지 않은 리소스, 레코드를 못 찾음, 그리다가 오류. 까닭을 괄호에 적는다 |
| `data` | 방문자의 권한으로 읽는 블록 |
| `hidden` | 방문자 모두에게 열리지는 않는 화면을 가리키는 버튼 |
| `empty` | 보일 글자·이미지가 없음 |

**V3 가 볼 것**

- 미리보기 주소는 `/{class}/{method}?draft={draft_id}`, 블록은 `/{class}/fragment/{method}/{id}?draft={draft_id}`. 응답은 전과 같은 `{main, title, html, widgets, assets}` 이다. 저장해야 `draft_id` 가 생기므로 첫 저장 전에는 `draft` 없는 화면을 띄운다. 그 화면에는 `data-block-id` 가 없다.
- 갈아 끼울 곳은 `[data-block-id="{id}"]` **의 안쪽**이다. `data-widget` 은 자리 표시에 없다. 칸의 폭·숨김·구역은 이 요소와 구역에 있으므로 바뀌면 다시 읽는다. 겹치거나 쓸 수 없는 id 는 `unusable-{순서}` 로 나오는데 API 로 저장한 초안에서는 생기지 않는다.
- 자리 표시도 200 이다. 404 는 초안을 못 보거나, 초안에 없는 블록이거나, 컨트롤러가 화면 함수를 직접 만든 화면이다. 마지막은 다시 읽기로 된다.
- `BuilderFragment` 는 이미 화면에 있는 id 를 겹친 것으로 보고 거절한다. 갈아 끼우기에는 `fetch` 로 받아 직접 넣는다. V3 의 정적 블록은 스크립트가 없다.
- 블록이 없는 구역은 방문자 화면처럼 그리지 않는다. 구역은 트리에서 고른다. 블록이 하나도 없으면 `[data-widgets-empty]` 가 나온다.
- 레코드 화면은 주소에 키가 있어야 한다(`/products/item/12?draft=`, fragment 는 `?key=12&draft=`). 없으면 그 블록만 `error` 다.
- 화면 안의 링크와 모달 버튼은 `draft` 를 이어 가지 않는다. 부모가 click·submit 을 막는다(3-2).
- `seo`·`sections` 자체의 문제는 자리 표시로 알리지 않는다. 개발 환경의 설정 검사 표시(화면 위)와 저장 응답의 `warnings`·`errors` 로 본다.

**V9 가 볼 것**: 고객사 단계의 편집자도 같은 길을 지난다. 권한은 `canEditPage()` 만 넓히면 된다. 새 정적 블록의 `prepareBlock…()` 이 로그인한 사람에 따라 다른 값을 만들면 미리보기에도 편집자의 값이 나오므로, 그런 블록은 `isOpenToViewer()` 처럼 방문자로 보게 만든다.

### W25 JSON 적용 `resource_apply` (빌더-219)

쓰는 법과 규칙은 [resources.md](resources.md) 11장. `libraries/Resource_applier.php`(바뀔 내용 `plan()`, 쓰기 `write()`), `Resource_converter::findEdits()`(고칠 자리), `Cli::resource_apply()`(입출력). 시험은 `ResourceEditTest`·`ResourceApplyCliTest`·`ResourceApplyWriteTest`.

**정한 것**

- **JSON 은 표준 입력으로 받는다.** CodeIgniter 는 CLI 인자를 주소처럼 `/` 로 나누고 글자를 거르므로 파일 경로를 인자로 받을 수 없다.
- **명령에도 플랫폼·클래스를 적는다.** 받은 JSON 이 뜻하지 않은 리소스를 고치지 않게 한다.
- **바뀐 가장 안쪽 값만 고친다.** 키 하나(`widgets`)를 통째로 새로 적으면 글자 하나를 고쳐도 그 안의 주석과 줄 모양이 모두 사라진다. 목록의 항목이 바뀌거나 옮겨지면 주석이 다른 항목에 붙으므로 목록을 새로 적는다.
- **접근이 넓어져도 거부하지 않고 알린다**(까닭은 resources.md 11장).

**V8 이 볼 것**

- 초안으로 `{format: 1, platform, class, method, base_hash, screen}` 을 만들어 `plan()` → `write($plan['files'])` 를 부른다. `base_hash` 는 초안 행의 값이다. `readDoc()` 을 지나게 하려면 JSON 글로 넘긴다.
- 부르기 전: `loadBuilderPlatform($flag, false)`(통합형을 넣지 않음), `builder/builder_api` helper. `plan()` 은 설정을 되돌려 놓고, 실패는 `RuntimeException` 이다. `is_cli()` 와 운영 거부는 라이브러리가 본다.
- 이미지 주소는 `plan()` 전에 `screen` 에서 바꾼다. `write()` 는 `config/extra/` 아래 설정 파일만 받으므로 이미지 복사와 그 되돌림은 V8 이 한다. `page_create` 의 새 파일도 `before: null` 로 쓸 수 있지만 `config/extra/` 밖의 컨트롤러는 안 된다.
- 초안의 `widgets` 는 언제나 id 가 있다. 파일의 블록에 id 가 없었으면 `widgets` 를 고칠 때 위치 id 가 파일에 적힌다.

### V3 편집 화면 첫 판 (빌더-220)

**열어 보기**: 작업 트리에서 `scripts/preview.sh up --editor` → http://127.0.0.1:8090/preview-login → 왼쪽 메뉴의 "페이지 편집"(`/admin/pageEditor`). 끝나면 `scripts/preview.sh down`. `--editor` 는 미리보기 컨테이너에만 `PAGE_EDITOR=file` 을 넣고, 초안 표가 없으면 DB 복사본에만 만든다. 개발 DB 와 `.env*` 는 바뀌지 않는다.

**한 것**

| 자리 | 내용 |
|---|---|
| `controllers/admin/PageEditor.php`, `views/builder/editor/` | 주소 하나. 쿼리가 없으면 고칠 수 있는 페이지 목록, `?class=&method=` 면 편집 화면 |
| `js/editor/EditorDraft.js` | 값·되돌리기·저장 순서. DOM 없음(`tests/js/editor-draft.test.js`) |
| `EditorTree.js`, `EditorPreview.js`, `EditorPanel.js` | 구조, iframe, 입력. 네 파일을 잇는 시작 함수(위 막대·알림·단축키·요청)는 `EditorPanel.js` 끝에 있다 |
| `language/*/builder/editor_lang.php` | 편집 화면의 글 |
| `admin/Common.php` | 편집할 수 있는 사람에게만 메뉴 "페이지 편집"을 더한다. 메뉴 설정·`tbl_menu`·캐시에는 넣지 않는다 |
| `tests/app/integration/PageEditorTest.php` | 404, 메뉴, 목록·편집 화면, 새 블록의 처음 값 |

**정한 것**

- **저장과 다시 그리기는 같은 때다.** 미리보기는 저장된 초안만 그리므로 0.5초(그리기)와 1초(저장)를 따로 둘 수 없다. 멈춘 뒤 0.5초, 이어서 치면 3초마다 저장한다.
- **첫 저장은 처음 고칠 때다.** 열기만 하면 초안이 생기지 않는다. 그 전에는 지금 공개된 화면을 보인다. `access` 가 `public` 이 아닌 화면은 편집자에게 다르게 보이거나 로그인으로 넘어가므로 안내만 보인다.
- **404 는 관리자 설정을 읽기 전에 낸다.** 뒤에서 내면 관리자 모양의 404 가 되어 없는 주소와 구별된다. 처음 온 사람의 응답은 헤더까지 같다. 쿠키가 있으면 세션을 읽어야 권한을 알므로 본문만 같다.
- **저장 중에 친 글**: 답이 오면 서버가 바꾼 값(정화한 HTML)만 받고, 보낸 뒤에 고친 칸은 그대로 둔다. 초점이 있는 칸의 글자는 다시 쓰지 않는다.
- **실패**: 끊김·서버 오류는 3·10·30초 뒤 저절로 다시 보낸다. 413·422·404 는 고치거나 "다시 저장"을 누를 때만 보낸다. 409 는 새로 읽을 때까지 멈춘다. 어느 경우에도 고친 것은 화면과 "JSON 받기"에 남는다.
- **답만 잃은 저장**: 저장은 됐는데 답을 못 받으면 다음 저장이 자기 자신과 409 가 난다. 409 가 오면 한 번 읽어 보고, 서버의 초안이 보냈던 것과 같을 때만 이어서 저장한다.
- **왼쪽은 탭 대신 구조와 넣기를 위아래로 둔다.** 넣을 블록이 넷뿐이다. V4 에서 늘면 탭으로 나눈다. 넣을 수 있는 블록과 처음 값은 V4 에서 정의의 `controls` 로 옮겼다.
- **구역도 넣고·옮기고·지운다.** 2-1 의 `[+ 구역]` 이다. 구역을 지우면 안의 블록도 지워지고, 되돌리기로 함께 살아난다. 구역을 적지 않은 블록은 첫 구역의 것이라, 구역의 차례를 바꾸기 전에 `section` 을 적어 둔다.
- **목록(`items`)·`resource`·`bind`·`ref`·구조 값은 보이기만 하고 그대로 둔다.** 블록과 칸의 이름은 정의의 영어다(V4).
- **확인 창은 `<dialog>` 다.** 공용 확인 창(SweetAlert)은 Esc 가 "확인"으로 동작해 버리기에 쓸 수 없다.
- **"적용"은 파일을 바꾸지 않는다.** JSON 을 받게 하고, 개발자가 쓸 `resource_apply` 명령을 보여 준다.

**V4 이후가 볼 것**

- V4: 입력은 `EditorPanel.makeField()` 한 곳에서 정의의 `type` 으로 고른다. `controls` 의 이름·종류·견본은 여기와 `NEW_BLOCKS` 를 바꾼다. 필수 칸을 비우면 빈 글자를 남긴다(키가 없으면 422).
- V6: `items` 를 고치는 입력은 `draft.setSetting(id, 'items', 새 배열)` 로 통째로 넣는다. 422 의 칸은 지금 첫 이름(`items`)까지만 찾는다.
- V7: 끌기는 `draft.moveWidget(id, 구역, 자리)` 를 부른다. 자리는 그 블록을 뺀 구역 안의 번호다. iframe 의 click·submit·dragstart 는 `EditorPreview.block()` 이 막고 있다.
- V9: 메뉴는 지금 설정에 없다. 권한을 주는 메뉴로 바꿀 때 `Common::setupPlatformMenu()` 의 것을 옮기고, `getClassList()` 에서 `PageEditor` 를 빼는 것도 다시 본다. `canEditPage()` 가 화면마다 달라지면 목록도 화면마다 걸러야 한다(지금은 첫 화면으로 본다).
- 조각을 갈아 끼울 때 `<script>` 는 넣지 않는다. 스크립트가 있는 블록을 미리보기에 그리게 되면 그 블록은 다시 읽기로 보낸다.

### V4 이름·`controls`·블록 패널 (빌더-223)

**한 것**

| 자리 | 내용 |
|---|---|
| `schemas/controls.php`, `Resource_checker::checkControls()` | `controls` 의 모양, 없는 prop, 견본 값. `resource_check` 만 본다(화면을 그릴 때는 보지 않는다) |
| `block.text`·`image`·`button`·`repeat` 의 `controls` | 넣을 수 있는 네 블록. `PageEditor::NEW_BLOCKS` 는 없앴다 |
| `language/*/builder/component_lang.php` | 블록·칸·고르는 값의 이름, 견본의 글. 블록 패널의 차례는 이 파일의 차례다 |
| `EditorPanel.js` | 묶음, 보일 조건, 버튼 묶음(넷 이하), 접힌 묶음 |
| `EditorTree.js` | 이름과 설명이 있는 블록 버튼, 구역의 이름 |
| `tests/js/editor-panel.test.js`, `ResourceCheckerTest::testControls`, `PageEditorTest` | |

**정한 것**

- **묶음은 넷으로 고정했다.** 이름을 마음대로 받으면 언어 파일마다 묶음 이름이 필요하다.
- **숨긴 칸이 저장을 막으면 보인다.** 그 칸은 다른 것을 고를 때까지 다시 숨기지 않는다(고치는 동안 사라지지 않게). 접힌 묶음은 오류가 새로 생길 때 한 번 편다.
- **초점이 있는 칸은 떠난 뒤에 숨는다.** 되돌리기도 고른 것이 그대로면 칸을 새로 만들지 않고 값만 넣는다. V3 는 이때 초점을 잃었다.
- **스위치를 기본값으로 돌리면 키를 지운다.** `paging: false` 처럼 다른 값이 없으면 있기만 해도 거절되는 칸을 고칠 수 있어야 한다.
- **구역의 이름은 저장하지 않는다.** 차례와 처음 나오는 글로 부른다("구역 1 · 소개"). 옮긴 자리를 읽어 줄 때는 "구역 2의 1번째"로 짧게 한다. 저장된 id 는 JSON 에만 있다.
- **`controls` 가 없는 블록**이 페이지에 있으면 이름은 언어 파일의 것으로, 칸은 모두 접힌 묶음에 보인다. V3 에서 고칠 수 있던 칸은 그대로 고칠 수 있다.
- **설명은 언어 파일에만 있다.** 정의의 영어 `description` 은 개발자용이라 칸 아래에 보이지 않는다. 서버가 거절할 때의 안내는 칸의 `error` 로 적고, 없으면 검사기의 영어 문구를 함께 보인다.
- **블록 패널은 아직 구조 아래에 있다.** 블록이 넷뿐이다.

**V5 이후가 볼 것**

- V5·V6: 이미지·링크·토큰·목록 입력은 schema(`url_ref`·`token_ref`·`type: list`)로 고른다. `inputs` 에 적지 않는다. 고르는 곳은 `EditorPanel.makeField()`·`makeInput()` 이고, 칸은 `addField(name, box, refresh)` 로 만든다. `refresh` 는 초점이 있는 칸에는 부르지 않는다(되돌리기만 예외).
- V6: `block.text` 의 `html` 에 `inputs: rich_text` 를 적어 두었다. 지금은 HTML 을 그대로 적는 여러 줄 칸이다. `items` 는 보이기만 하므로 새 카드 목록의 글은 아직 고칠 수 없다.
- V6: 데이터를 고르는 블록(`block.record` 등)은 그대로 저장되는 견본을 적을 수 없다. 켜기 전에 "넣을 때 리소스를 먼저 고른다" 같은 흐름과 `sample` 규칙을 정한다. `block.repeat` 의 `resource` 는 지금 읽기만 하므로 `data` 묶음은 파일에서 연결한 블록에만 보인다.
- V7: 블록 버튼은 `EditorTree` 의 생성자가 `sample` 이 있는 블록으로 만든다.
- V8: `controls`·이름은 저장된 초안과 JSON 에 들어가지 않는다.
- v8 관리자 화면: 이름 파일은 `component_{플랫폼}_lang.php` 라 플랫폼마다 둘 수 있다.

### V5 이미지 올리기·고르기 (빌더-224)

**한 것**

| 자리 | 내용 |
|---|---|
| `controllers/api/PageImages.php` | 아래 API. 표는 `tbl_file` 을 그대로 쓴다(DB 변경 없음) |
| `traits/PageEditorApiTrait.php` | 편집 권한·Origin 검사. 초안 API 와 함께 쓴다 |
| `libraries/Page_image.php` | 내용 검사와 정리, 한도, 주소 ↔ 저장소 키 |
| `custom_upload_config.php` 의 `page_image_upload_config` | 크기(5MB)와 확장자. gif·jpg·png 말고는 적어도 받지 않는다 |
| `js/editor/EditorImage.js`, `EditorDraft.setSettings()` | 올리기, 고르기 창, 넣기 |
| `PageImageTest`·`PageImageApiTest`, `tests/js/editor-image.test.js` | |

**API** `/api/pageImages?class=about&method=index`. 권한 없음·편집기 닫힘은 초안 API 와 같은 404, 다른 사이트이거나 온 곳을 모르는 올리기는 403.

| 요청 | 응답 `data[0]` |
|---|---|
| GET `&before=` | `{images: [{url, name, width, height}], next}`. 새것부터 24개, `next` 가 `null` 이면 끝 |
| POST multipart, 칸 `image` 하나 | `{url, name, width, height}`. 거절은 422 `type`(형식이 아니거나 확장자와 내용이 다름)·`pixels`·`broken`·`invalid`, 413 `too_large`, 저장 실패는 500 `save`·`storage` |

**정한 것**

- **편집기에서 올린 것은 폴더로 구별한다.** `public/uploads/pageImages/{연도}/` 에만 두고, 목록은 `tbl_file.file_link` 가 이 폴더로 시작하는 행만 읽는다. 값은 서버만 적으므로 새 칸이 필요 없다. 이 폴더를 다른 업로드에 쓰지 않는다.
- **다시 그리지 않고 파일의 조각만 골라 남긴다.** 위치·기기·메모·작은 그림과 파일 뒤에 붙인 내용이 사라진다. GD 로 다시 그리면 움직이는 GIF 와 색 프로필을 잃고 화질이 떨어지며, 픽셀이 많은 이미지가 서버의 메모리를 쓴다. 사진의 방향(EXIF 1~8)은 그것만 담아 다시 적고, `width`·`height` 는 보이는 방향으로 준다. 원본은 남기지 않는다.
- **한도**: 5MB, 한 변 10000(블록의 `width`·`height` 와 같음), 모두 5000만 픽셀(48MP 사진까지). 서버는 그림을 풀지 않으므로 픽셀 한도는 방문자의 브라우저를 위한 것이다. 끊긴 파일은 거절한다.
- **webp 는 받지 않는다.** 지금 업로드 설정에 없다. 더하려면 `Page_image` 에 정리하는 함수가 필요하다.
- **저장되는 주소**: 로컬은 `/public/uploads/pageImages/…`(도메인이 바뀌어도 열림), S3 는 CDN 의 `https` 전체 주소. `STORAGE_URL` 이 `https` 가 아니면 방문자에게 보이지 않으므로 올리지 않는다(500 `storage`).
- **설명(`alt`)**: 견본의 글("예시 이미지")은 이미지를 넣을 때 비운다. 남아 있으면 틀린 설명이 읽힌다. 링크가 있으면 빈 설명은 저장되지 않으므로 남기고 고르게 한다. 사용자가 적은 글은 두고 "새 이미지에도 맞는지" 알린다. 초점은 설명 칸으로 가고 글이 골라져 있다. 그 칸을 이미 떠났으면 초점을 옮기지 않는다.
- **원본 크기**: 비어 있거나 앞 이미지의 실제 크기와 같으면 새 크기로 바꾼다. 다른 값은 사용자가 정한 것이라 두고 알린다. 앞 이미지의 크기는 브라우저가 그 이미지를 열어 잰다.
- 주소·설명·크기는 한 번에 들어가 되돌리기 한 번으로 돌아간다. 초안을 새로 읽거나 버리면 올리던 것은 멈춘다. 서버에 이미 닿은 파일은 고르기 목록에 남는다.
- 올린 이미지는 저장하기 전에도 공개 주소로 열린다(이름은 짐작할 수 없는 32자). "적용" 안내에 이미지가 JSON 에 들어 있지 않다고 적었다.
- 페이지 정보의 "공유 이미지 주소"(`seo.image`)는 `url_ref` 가 아니라 그대로 글로 적는다.

**V6 이 볼 것**: 카드 항목의 이미지 칸은 `images.makeField(panel, 'image', schema, option)` 를 부르면 칸 `{name, box, refresh, error}` 를 돌려주고 `panel.fields` 에도 넣는다.

```js
// option: makeText 와 같은 label·help·get·set 에 image 를 더한다. EditorPanel 에서는 this.images
image: {
    key: `${id}.items.${index}.image`,    // 화면에서 하나뿐인 이름. 올리는 중·안내를 칸을 다시 만든 뒤에도 잇는다
    read: () => item(),                   // 주소가 든 객체(카드 하나). 사라졌으면 undefined
    write: (values) => …,                 // {image, alt} 를 한 번에. draft.setSetting(id, 'items', 새 배열)
    props: schema.items.props,            // alt·width·height 가 있으면 함께 맞춘다
    focusAlt: () => …,                    // 그 카드의 설명 칸으로
}
```

- 카드에는 id 가 없다. 올리는 동안 카드를 옮기면 `read`·`write` 가 번호로 찾아서는 다른 카드에 들어간다. 편집 화면 안에서만 쓰는 이름을 카드마다 두거나, 올리는 중(`images.job`)에는 옮기지 못하게 한다.
- `images` 가 있는 칸에서만 `url_ref: image` 가 올리는 칸이 된다. `image` 를 주지 않으면 지금처럼 주소만 적는다.

**V8 이 볼 것**

- `Page_image::findKey($storage, $주소)` 가 편집기에서 올린 이미지면 저장소 키, 아니면 `null` 을 준다. 로컬 경로와 S3 주소를 모두 안다. 내용은 `$storage->read($key)`. `null` 인 주소는 바꾸지 않는다.
- 주소가 있는 곳은 정의의 `url_ref: image` 인 칸(카드 `items[].image` 포함)과 `seo.image` 다. 뒤의 것은 전체 주소로 적었을 수 있다.
- 키는 있는데 `read()` 가 `null` 이면 다른 서버에서 만든 초안이다. error 로 알린다.

**V9 가 볼 것**: 고르기 목록은 화면을 가리지 않고 모두 보인다. 화면마다 권한이 달라지면 이것으로 되는지 정한다. 누가 올렸는지는 `tbl_file.created_id` 에 있다. 고객이 올리면 쓰지 않는 파일이 쌓이므로 정리하는 방법이 필요하다.

---

### V6 카드·글·링크·자료 (빌더-225)

**한 것**

| 자리 | 내용 |
|---|---|
| `EditorList.js` | 접히는 항목 목록. 추가·복제·옮기기·지우기, 422 의 칸(`items[2].title`)까지 찾아 편다 |
| `EditorRichText.js` | quill 1.3.7(관리자 폼의 것). HTML 읽기·적기, 붙여 넣기, 버튼 |
| `EditorLink.js` | 이 사이트의 페이지·다른 사이트·메일·전화·직접 적기 |
| `EditorData.js` | 직접 적기 / 등록된 자료, 자료의 항목, 열 페이지 |
| `traits/PageEditorChoiceTrait.php` | 고를 페이지와 공개 자료를 서버가 만든다(`EDITOR.choices`) |
| `controls.items` | 목록 항목 안의 `show_if`·`inputs` (3-7) |
| `tests/js/editor-{list,rich-text,link,data}.test.js`, `PageEditorTest`, `ResourceCheckerTest::testControls` | quill 이 정말 움직이는 것과 한글 조합은 브라우저로만 보았다 |

**정한 것**

- **quill 에 HTML 을 넘기지 않는다.** quill 의 `clipboard` 는 받은 HTML 을 화면의 요소에 넣어 `<img onerror>` 가 실행된다. `DOMParser` 의 문서(실행되지 않는다)를 `read()` 가 Delta 로 바꾸고, `toHtml()` 이 다시 HTML 로 적는다. 모르는 태그·속성·주소는 이 사이에서 없어진다. 한글 도메인·경로는 `xn--`·`%EA…` 로 바꿔 적는다(그대로 두면 서버의 정화가 링크를 지운다). 서버의 정화는 그대로다.
- **담지 못하는 글은 HTML 칸으로 연다.** 문단 안 `<br>`, 정렬 class, 겹친 목록처럼 다시 적으면 달라지는 것이 있으면 알리고, 사람이 "글 편집기로 바꾸기"를 누른 때만 편집기에 넣는다. 바꾸기만 해서는 저장하지 않고, 고친 뒤 되돌리면 HTML 칸으로 돌아온다.
- **버튼은 저장되고 방문자 화면에 모양이 있는 것만 있다**: 굵게·기울임·밑줄·취소선·제목(h2~h4)·목록·인용·링크. 정렬·들여쓰기·글자 크기는 서버가 class 를 남기지만 방문자 화면에 그 CSS 가 없다. 색은 새로 고를 수 없고 있던 것은 남는다. 글 안의 전화 링크는 서버가 지우므로 고를 수 없다(버튼·카드의 링크는 된다).
- **글자를 치는 칸의 Ctrl/⌘+Z 는 quill, 그 밖에서는 블록의 되돌리기다.** 블록의 되돌리기로 글이 바뀌면 quill 의 기록은 비운다. Tab 은 다음 칸으로 간다.
- **번호가 있어야 열리는 페이지(`/board/article/12`)는 링크 목록에 넣지 않는다.** 화면만 알고 어느 글인지는 모른다. "직접 적기"로 주소를 적는다. 로그인·등급이 필요한 페이지는 표시하고, 관리자 등급만 여는 화면·함수가 없는 화면·닫힌 로그인 화면은 뺀다. 화면이 있는지는 컨트롤러 파일의 글로 본다(관리자와 클래스 이름이 겹쳐 불러올 수 없다).
- **자료는 `public` 섹션이 방문자 화면의 검사를 모두 지난 것만 보낸다.** 이름·칸·번호 칸·한 건을 보이는 페이지만 보내고 모델·조건·접근 칸은 보내지 않는다. 자료로 바꾸면 제목 칸을 짐작해 넣어 바로 저장된다. 바꾸기는 되돌리기 한 번이다.
- **카드의 이미지는 V5 의 칸을 그대로 쓴다.** 카드에 id 를 저장하지 않으므로 편집 화면 안에서만 쓰는 이름을 줄마다 두고(`EditorList` 의 `row.id`), 다른 블록에 다녀와도 잇는다(`panel.lists`). 올리는 동안 옮기거나 고쳐도 그 카드에 들어가고, 지워졌으면 넣지 않고 알린다. 카드를 지웠다가 되살리면 새 카드로 본다: 이미지는 "올린 이미지에서 고르기"에 남는다.
- **`filter` 는 이미 적힌 것만 고친다.** 주소에 번호가 없는 페이지에 적으면 페이지가 404 가 된다.
- **`block.record` 는 새로 넣지 못한다.** 번호가 붙는 주소와 메서드 설정이 함께 있어야 해 그대로 저장되는 견본이 없다. 화면을 만드는 일(v8)과 함께 연다. 페이지에 있는 것은 보이기만 한다.

**V7·V8 이 볼 것**

- 새 입력은 `EditorPanel.findMaker()` 에 한 줄로 잇는다. 카드 안의 칸도 같은 곳을 지난다. 여러 칸이 있는 입력은 `isComposite`·`target`·`focus()` 를 칸에 적는다(`EditorLink` 참고).
- V7: 메뉴·바닥글의 링크도 `EditorLink.make()` 를 쓸 수 있다. 바닥글의 기본 글은 문단 안에 `<br>` 이 있어 HTML 칸으로 열린다.
- 관리자 화면에서 `addEventListener(type, run, true)` 는 capture 가 되지 않는다. `base/js/common.js` 가 바꾼 함수가 `true` 를 버린다. `{ capture: true }` 로 적는다.

### V7a 끌어 옮기기·번호가 필요한 화면의 미리보기 (빌더-230)

**한 것**

| 자리 | 내용 |
|---|---|
| `EditorDrag.js` | 구조의 블록·구역, "넣기"의 버튼, 미리보기에서 고른 블록을 구조나 미리보기로 끈다. 자리 찾기(`findRowSlot`·`findBoxSlot`·`toPlace`)는 DOM 을 쓰지 않는다 |
| `EditorTree.drop()`, `EditorDraft.moveSection()`, `addWidget()`·`addSection()` 의 자리 | 끌기도 버튼·키보드와 같은 함수로 끝난다 |
| `EditorPreview` | 배율까지 바꾼 좌표(`toScreen`·`getLayout`), 끄는 동안 다시 읽기를 미룸(`hold`·`release`), 견본 번호가 붙은 주소 |
| `PageEditorChoiceTrait::getPreviewSample()`, `Public_reader::setSections()` | 미리보기에 쓸 번호 |
| `PageEditor::getScreenTitle()` | 목록과 위 막대의 이름: 번역한 제목, 없으면 메뉴의 이름, 그것도 없으면 "제목 없음" |
| `tests/js/editor-{drag,preview}.test.js`, `PageEditorTest`, `PageDraftViewTest` | |

**정한 것: 끌기**

- **SortableJS 를 쓰지 않고 pointer 이벤트로 직접 한다.** Sortable 은 끄는 동안 요소를 옮겨 미리보기의 HTML 을 바꾸고, 줄여 보이는 iframe 의 배율을 모른다.
- **마우스로만 끈다.** 터치와 펜은 화면을 미는 동작과 겹치므로 버튼("위로"·"아래로"·구역 고르기)으로 옮긴다. 손잡이는 만들지 않았다.
- **6px 을 넘게 움직여야 끌기다.** 미리보기에서는 이미 고른 블록만 끌린다. 고르지 않은 블록의 글은 전처럼 고를 수 있다. 구역은 구조에서만 집을 수 있고, 미리보기에 놓을 수는 있다.
- **놓을 자리는 "어느 블록의 앞·뒤"로 찾고 놓을 때의 초안에서 번호로 바꾼다.** 미리보기는 저장한 뒤에 따라오므로 번호로 찾으면 어긋난다. 나란한 블록은 왼쪽·오른쪽, 나머지는 위·아래로 가른다. 빈 구역은 미리보기에 그려지지 않아 구조에서만 놓을 수 있다.
- **선이 보일 때만 옮겨진다.** 제자리, 다른 곳, 창 밖에서는 선이 없고 놓아도 아무 일이 없다. Esc·창 전환·`pointercancel` 은 취소다. 선과 이름표에는 움직이는 효과가 없다.
- **끄는 동안 미리보기를 다시 읽지 않는다.** 미리보기에서 누르고 있는 화면이 바뀌면 손을 뗀 것을 알 수 없다. 저장은 그대로 되고 놓은 뒤에 한 번 읽는다. 끄는 동안의 단축키(되돌리기 등)는 받지 않는다. 끄던 블록이 사라지면 취소한다.
- 구역의 블록이 `widgets` 배열에서 떨어져 있어도 제자리로 옮긴 것은 바뀐 것으로 보지 않는다(`moveWidget`).

**정한 것: 견본**

- **번호가 필요한지와 어느 자료인지는 화면의 블록(`block.record` 의 `resource`, `block.repeat` 의 `filter`)에서 안다.** 화면 이름은 코드에 없다. 블록이 여럿이면 한 번호로 모두 열리는 것을 찾고, 목록이 비지 않는 번호를 먼저 쓴다.
- **늘 비로그인 방문자에게 열리는 자료만 쓴다. 회원 화면도 같다.** 회원에게만 여는 자료뿐이면 "공개된 자료가 없음"이다. 조건은 `Public_reader` 의 것 그대로다.
- **서버가 편집 화면을 열 때마다 고른다.** 저장하지 않고, 편집자가 보낸 번호는 읽지 않는다. 자료가 지워지면 다음에 열 때 바뀐다.
- **초안의 공개 자료 블록도 그 화면의 방문자로 읽는다.** 전에는 편집자가 로그인해 있어 누구나 여는 화면의 초안에 회원 게시판의 글이 나왔다. 방문자 화면은 그대로다.
- 조회가 실패하면(표에 칸이 없음 등) 로그를 남기고 견본이 없는 것으로 본다.

**V7b·V8 이 볼 것**

- V7b: 새로 끌 것은 `EditorDrag.findSource()` 에 더한다. 토큰·메뉴처럼 블록이 아닌 화면을 만들면 `drag` 를 만들지 않아도 된다. 미리보기를 다시 읽는 일은 모두 `EditorPreview.reload()` 를 지나야 끄는 동안 미뤄진다.
- V8: 새 화면(`page_create`)에 제목이 없으면 목록에 "제목 없음"으로 보인다. `seo.title` 을 받는다.
- 블록이 아니라 컨트롤러의 함수가 번호를 받는 화면(`function item($id)`)은 어느 자료인지 몰라 번호 없이 연다. `public` 섹션의 `fields` 에 번호 칸이 없어도 견본을 고르지 못한다.

### V7b 사이트 공통 모양: 토큰·위 메뉴·바닥글 (빌더-232)

**한 것**

| 자리 | 내용 |
|---|---|
| `/admin/pageEditor?class=_site` (`traits/PageEditorSiteTrait.php`) | 목록 맨 위의 "사이트 모양". 색·글꼴·여백·모서리·위 메뉴·바닥글을 고르고, 미리볼 페이지를 고른다 |
| `js/editor/EditorSite.js` | 화면 편집의 네 부분(`Draft`·`Tree`·`Preview`·`Panel`)에서 다른 것만. 끌기(`Drag`)는 없다. `startPageEditor()` 가 `common.EDITOR_PARTS` 로 바꿔 끼운다. 저장·409·되돌리기·알림·위 막대와 V5·V6 의 입력은 그대로 쓴다 |
| `/api/siteDrafts` (`controllers/api/SiteDrafts.php`) | `PageDrafts` 를 잇고 읽는 값과 검사만 다르다 |
| `libraries/Site_draft.php` | 값의 모양·정화·검사, 고칠 수 있는 설정 고르기. API·미리보기·CLI 가 함께 쓴다 |
| `?site_draft={번호}` (`BuilderWebDraftTrait`) | 파일의 페이지를 초안의 토큰·메뉴로 그린다 |
| `resource_export`·`resource_apply web _site` | [resources.md](resources.md) 10·11장 |
| `web_closed_screens` (`web_route_config.php`) | `.env` 로 닫은 로그인·가입 화면. 링크는 그릴 때 숨긴다(components.md 7-16) |
| `SiteDraftTest`·`SiteDraftApiTest`·`SiteMenuTest`·`ResourceApplyCliTest`, `tests/js/editor-site.test.js` | 폭·색 고르는 창·초점은 브라우저로 보았다 |

**정한 것**

- **초안은 한 행이다**: `tbl_page_draft` 의 `web`·`_site`·`_site`, 값은 `{theme, nav}`. 토큰과 메뉴를 나누면 되돌리기·저장·버리기가 둘이 된다. 화면 이름은 글자로 시작해야 하므로 `_site` 와 겹치지 않고, 번호를 찾을 때 늘 자리(플랫폼·class·method)를 함께 보므로 화면 초안과 번호를 바꿔 열 수 없다. `draft` 와 `site_draft` 를 함께 적으면 404 다.
- **기본 메뉴 파일을 값만 있는 파일로 바꿨다.** `.env` 를 보는 일은 화면 쪽(`web_closed_screens`)으로 옮겼다. 방문자의 메뉴는 `.env` 35 조합에서 전과 같다(`SiteMenuTest::testTemplateMenuFollowsEnv`). 편집기에는 닫힌 화면의 링크도 보인다.
- **계산하는 설정은 초안에 없다.** 까닭(파일과 줄)과 지금 값을 보이기만 한다. 저장한 뒤 계산하는 파일로 바뀌면 그 부분은 초안에 있어도 쓰지 않는다. 둘 중 하나만 계산하면 다른 하나는 고칠 수 있다.
- **파일에 있는 토큰·칸이 빠진 값은 422 다.** 받아 주면 적용할 때 파일의 값이 지워진다. 그래서 비운 칸은 `''`, 기준값으로 돌린 칸은 기준값을 그대로 보낸다. 토큰의 모르는 이름도 422 다.
- **토큰 값은 검사기(저장)와 `get_theme_css()`(그릴 때)가 두 번 본다.** 틀린 값은 저장되지 않고, 표에 바로 들어간 값도 CSS 에 나가지 않고 기본값이 된다.
- **링크의 `access` 는 보기만 한다.** 서버는 그 목록에 파일부터 있던 `access` 값만 받고, 글자와 주소가 파일의 링크와 같으면 `access` 도 같아야 받는다. 글자나 주소를 고친 링크는 어느 링크였는지 알 수 없어 첫 규칙만 본다. 편집을 시작한 뒤 파일에서 `access` 를 바꾸면 그 링크 때문에 저장이 거부된다. 초안을 버리고 다시 시작한다. 어느 쪽이든 화면 자신의 `access` 가 늘 함께 걸리므로 못 여는 화면의 링크가 보이지는 않는다.
- **대비는 서버만 계산한다.** 검사기의 warning 을 API 가 돌려주면 그 색의 칸과 위 알림에 우리말로 적는다. 저장은 막지 않는다. 그래서 저장된 뒤에 나온다. 초안의 미리보기에는 개발 환경의 검사 표시를 넣지 않는다.
- **메뉴·바닥글의 `controls` 는 정의에 적지 않는다.** 적으면 페이지에 넣는 블록이 된다. `PageEditorSiteTrait::$siteControls` 에 둔다.
- 바뀌면 미리보기 전체를 다시 읽는다. 토큰은 head 에 있어 조각으로 바꿀 수 없다.

**V8·V9 가 볼 것**

- V8: 여기서 올린 로고도 `public/uploads/pageImages/` 에 있어 git 에 없다. `page_apply` 의 이미지 복사는 `nav.menu.logo` 와 바닥글 HTML 의 이미지도 보아야 한다.
- V9: 게시할 때는 초안의 두 설정을 `Site_draft::refuse()` → `clean()` → `check()` 로 다시 보고, 그릴 때는 `applySiteDraft()` 처럼 `web_theme_config`·`web_nav_config` 에 넣으면 된다. 컨트롤러가 없는 404 는 설정 파일만 읽으므로(`render_error_site_block`) 게시한 값을 따로 읽게 해야 한다. 고객사가 고칠 때 계산하는 파일은 여전히 보기만이다.
- 화면 초안과 사이트 초안을 함께 보는 미리보기는 없다.

### V8 초안을 파일에 적용하기와 새 페이지 (빌더-236)

**한 것**

| 자리 | 내용 |
|---|---|
| `module/cli page_apply`, `libraries/Page_applier.php` | 초안 한 행을 `resource_apply` 의 JSON 으로 바꾸고, 복사할 이미지를 모아 주소를 바꾼다. 검사와 쓰기는 `Resource_applier` ([resources.md](resources.md) 12장) |
| `module/cli page_create`, `libraries/Page_creator.php`, `core/MY_URI.php` | 이름 검사, 설정과 컨트롤러 만들기 (13장). `MY_URI` 는 한글 제목이 주소의 글자 검사에 걸리지 않게 한다 |
| `Resource_applier::write()` | 설정 말고도 web 컨트롤러와 페이지 이미지를 **새 파일로만** 받는다. 한 번의 쓰기라 되돌림이 하나다 |
| 초안 API 의 `is_applied`(`Page_applier::isApplied`: 적용할 때와 같은 함수로 만든 값과 파일을 견준다), 편집기 | "적용"이 명령을 보여 준다. 적용된 초안은 그렇게 알리고 이어 고칠 수 있다 |
| `PageApplyCliTest`·`PageCreateCliTest`·`ResourceApplyWriteTest`·`PageDraftApiTest` | |

**정한 것**

- **초안은 적용한 뒤에도 남긴다.** 지우면 편집 중인 사람이 409 를 본다.
- **적용된 초안을 다시 저장하면 `base_hash` 를 지금 파일의 것으로 바꾼다.** 바꾸지 않으면 한 번 적용한 초안은 고쳐도 다시 적용할 수 없어 버려야 한다. 파일의 값이 저장된 초안과 같을 때(올린 이미지와 복사본은 같은 것으로 본다)만 바꾸므로 남이 고친 것을 덮지 않는다.
- **이미지도 `write()` 로 쓴다.** 복사와 되돌림을 따로 만들지 않는다. 이미지, 설정 차례로 놓는다.
- **`page_create` 는 글 블록 하나를 넣는다.** 블록이 없는 화면은 404 이고 편집기 목록에도 없다.
- **시스템 관리자만 여는 화면은 첫 저장 전에도 미리보기를 띄운다.** 편집자가 곧 그 화면의 방문자다.
- 컨트롤러가 있어야 주소가 열리는 규칙(v5 W2)은 그대로 두었다.

**V9 가 볼 것**

- 게시한 값은 `/public/uploads/pageImages/` 의 주소를 그대로 써도 된다(그 서버에 있다). 다만 게시한 값을 개발 쪽 파일로 가져오면 다른 서버의 이미지라 `page_apply` 가 멈춘다.
- 올린 이미지를 치우는 일을 만들면 초안과 게시한 값이 쓰는 것을 남겨야 한다. `page_apply` 도 원본을 읽는다.
- 설정 파일이 바뀌면 게시한 값의 바탕도 바뀐다. "파일이 이미 같은 값인가"는 `Page_draft::isApplied()` 로 본다.

### V9 고객사 단계: 게시·이력·되돌리기 (빌더-290)

**켜는 차례**

1. DB: `docs/migrations/2026-12-24-page-draft.sql`(아직이면), `2026-12-25-page-publish.sql`. 모두 다시 실행해도 된다.
2. 코드를 올린다. 여기까지는 방문자 화면도 관리자 메뉴도 그대로다.
3. 메뉴가 저장된 DB 면 `2026-12-25-page-editor-menu.sql` 을 실행하고 `application/cache/menu_done` 을 지운다.
4. `.env` 에 `PAGE_EDITOR=publish`. 이때부터 시스템 관리자가 고치고 게시할 수 있다.
5. 메뉴 권한에서 고객사 담당자의 등급에 "페이지 편집"의 노출을 켠다. 기본 권한이 수정(U)이라 **노출을 켜면 수정도 함께 켜진다.** "기본 권한으로 채우기"도 행이 없는 등급에 이 권한을 준다. 볼 수만 있는 권한은 없다. `CACHING_MENU=true` 여야 한다(아니면 시스템 관리자만). 파트너별 권한(`tbl_partner_auth`)은 보지 않으므로, 쓰는 프로젝트는 `hasPageEditorAuth()` 를 바꾼다.

멈추기: 고치는 것만 막으려면 메뉴 권한을 끈다. `PAGE_EDITOR` 를 비우면 **게시한 값도 화면에서 사라지고** 파일 값이 나온다(행은 남아 다시 켜면 돌아온다). 게시한 뒤에는 `.env` 를 옮기거나 새로 만들 때 이 값을 빠뜨리지 않는다.

**한 것**

| 자리 | 내용 |
|---|---|
| `page_editor_mode()` | `publish` 를 모든 환경에서 받는다. `file` 은 그대로 운영에서 닫힌다 |
| `canEditPage()` → `hasPageEditorAuth()` (`BuilderCommonTrait`), `Model_Menu_Auth::canUpdate()` | 관리자 화면에 들어갈 수 있는 등급 + 지금 토큰인 세션 + 메뉴 "페이지 편집"이 보이고 U 가 켜짐. 표를 바로 읽으므로 권한을 끄면 다음 요청부터 듣는다 |
| `canEditScreen()` | `access` 에 등급을 적은 화면은 그 등급과 시스템 관리자만. 목록·API(초안 버리기까지)·미리보기가 함께 본다. 설정에서 사라진 화면의 초안은 시스템 관리자만 버린다 |
| `tbl_page_publish`, `Model_Page_Publish` | 3-4 의 모양. 더하는 함수만 있다 |
| `libraries/Page_publish.php` | 화면 ↔ 덮어쓰기: 파일과 다른 값만 뽑기, 바꿀 수 없는 것 거절, 덮기, `doc` 읽고 쓰기 |
| `Resource_loader::overrideWidget()` | 층이 블록 하나에 덮는 규칙. 그리기·저장·미리보기가 같은 것을 쓴다 |
| `BuilderWebDraftTrait::applyPublished()` | 방문자 화면과 fragment. 블록이 있는 화면마다 쿼리 하나 |
| `/api/pageDrafts` | 저장하는 값이 `{화면 세 키, versions, overrides}`. 응답에 `published_id`·`published_dt`·`is_other_stage` |
| `/api/pagePublishes` (`PagePublishes`) | GET 이력(20개씩, `before`), POST 게시, PUT 되돌리기 |
| 관리자 메뉴 "페이지 편집" | `publish` 에서만 설정(`admin_nav_config`)에 있다. `admin/Common::setupPlatformMenu()` 가 편집할 수 없는 사람에게서 뺀다 |
| `js/editor/EditorPublish.js` | `EditorSite.js` 와 같은 방식으로 `Draft`·`Tree`·`Panel` 을 바꾸고 게시·이력을 더한다. 문구는 `editor_lang` 의 `publish` 묶음 |
| `PagePublishRuleTest`·`PagePublishTest`, `tests/js/editor-publish.test.js` | 권한 시험은 두 환경에서 모두 돈다 |

**API** (`published_id` 는 편집 화면이 아는 지금 게시의 번호, 없으면 0)

| 요청 | 409 | 422 |
|---|---|---|
| `PUT /api/pageDrafts` `{draft_id, row_version, base_hash, published_id, screen}` | `conflict` 남이 초안을 고침, `file_changed` 배포로 파일이 바뀜, `published` 첫 저장 전에 남이 게시함, `other_stage` 개발자 단계의 초안이 있음 | 바꿀 수 없는 것이 다름, 틀린 값 |
| `POST /api/pagePublishes` `{draft_id, row_version, base_hash, published_id, memo}` | 위와 같음 | 지금 정의로 다시 본 화면의 오류, `same` 지금 게시와 같음 |
| `PUT /api/pagePublishes` `{publish_id 또는 null, published_id, memo}` | `published` | 이 화면의 번호가 아님, `same` |

**정한 것**

- **브라우저는 화면을 통째로 보내고 서버가 파일과 견준다.** 무엇을 바꿨는지를 브라우저의 말로 받지 않는다. `seo`·구역·블록의 수와 차례·`settings` 밖의 키가 파일과 다르면 조용히 버리지 않고 422 다.
- **화면은 언제나 지금 파일에서 다시 만든다.** 그래서 `base_hash` 는 덮기 전 파일의 해시이고, 배포한 뒤 열면 초안이 새 파일 위에서 이어진다. 열어 둔 창만 409 로 새로 읽는다.
- **`base` 는 그 칸을 처음 고칠 때의 파일 값**이다. 파일에 없던 칸이면 `null`. 파일 값으로 돌려 적으면 덮은 것이 없어진다.
- **파일에서 사라진 블록의 값, 지금 정의에 맞지 않는 값은 그리지 않되 다음 게시에도 그대로 옮긴다.** V11 이 고를 수 있게 지우지 않는다.
- **비운 칸**은 정의의 `default`, 글이면 `''` 로 적는다. 층은 키를 뺄 수 없다.
- **파일에 `id` 가 없는 블록은 고칠 수 없다**(422). 순서로 붙인 id(`text-1`)는 개발자가 블록을 옮기면 다른 블록을 가리킨다. 로더가 붙인 id 는 `Resource_loader::$positionIds` 에 따로 적는다. 글자 모양으로는 사람이 적은 `text-10` 과 구별할 수 없고, 설정 값에 표시하면 초안·해시·내보내기에 섞인다.
- **게시하면 초안은 지운다.** 남기면 되돌린 뒤에 옛 초안에서 이어 고치게 된다. 되돌릴 때 고치던 초안은 남긴다.
- **사이트 공통 모양은 고객사 단계에서 닫혀 있다.** 이미지·링크·카드 항목은 V10 이 열었다.
- 개발자 단계의 초안은 `overrides` 가 없어 이어 쓰지 않는다. 버려야 시작할 수 있다. 고객사 단계의 초안은 화면 세 키도 있어 개발자 단계에서 읽힌다.

**열어 보기**: `PREVIEW_PORT=8093 scripts/preview.sh up --editor=publish` → `/preview-login` → `/admin/pageEditor`.

**V10 이 볼 것**

- `overridable` 을 넓히면 패널과 저장이 저절로 따른다(`Resource_checker::isOverridable()` 하나가 정한다). 링크·이미지를 열 때는 `PageEditor` 의 `choices` 와 `PageImages::canEditRequest()` 도 함께 연다. 견본 목록에는 다른 화면의 이름이 보인다.
- `url` 처럼 비운 값의 뜻이 있는 칸은 `Page_publish::emptyValue()` 를 다시 본다. `items` 는 목록 전체가 값 하나로 덮인다.
- `lock` 은 `Page_publish::fromScreen()` 의 거절과 `overrideWidget()` 의 그리기 두 곳에 있어야 한다.

**V11 이 볼 것**

- 어긋난 값은 `base` 와 지금 파일 값을 견주면 나온다. 이미 옮겨지고 있는 "그리지 않는 값"은 `Page_publish::decode()` 에는 있고 `merge()` 결과에는 없다. 버리는 길은 아직 없다(처음 디자인으로 되돌리기는 모두 버린다).
- `versions` 는 적기만 하고 견주지 않는다.
- 파일에 적었던 `id` 를 개발자가 지웠는데 순서로 붙은 id 와 글자가 같으면 게시한 값이 계속 덮인다. 어긋난 값을 볼 때 `$positionIds` 도 본다.

**V13(전체 감사)이 볼 것**: `hasPageEditorAuth()` 와 메뉴 표의 조건, `fromScreen()` 이 놓치는 차이, `applyPublished()` 가 실패할 때 파일 값으로 가는지, 게시 표를 지우거나 고치는 길이 없는지.

### V10 고객사 단계의 이미지·링크·카드와 `lock` (빌더-300, 2026-12-25)

**한 것**

| 자리 | 내용 |
|---|---|
| `Resource_checker::isOverridable()` | `url_ref` 만 ref 가운데 예외다. 목록은 항목이 `object` 이고 그 안의 모든 칸이 단순 값일 때만 연다. 이름이 `ref` 로 끝나는 새 검사는 적어도 막힌다 |
| `block.button`·`block.image`·`block.repeat` | `url`·`new_tab`, `src`·`link`·`new_tab`·`width`·`height`, `items` 에 `overridable` |
| widget 의 `lock` | schema(bool)와 `Resource_loader::overrideWidget()`. 그리기·미리보기·게시가 모두 이 함수를 지난다. 저장은 `Page_publish::fromScreen()` 이 거절한다 |
| `Page_publish::findClosed()` | `/api/pageDrafts` 답의 `closed` `{블록 id: lock \| no_id}`. 패널이 못 고치는 까닭을 보인다 |
| `/api/pageImages` | 고객사 단계에서도 열린다. 화면 설정이 있고 `canEditScreen()` 을 지나야 한다(모든 단계). 없으면 404 |
| `PageEditor` 의 `choices.pages` | 링크로 고를 페이지. 방문자가 여는 것만이고(개발자 단계 `file` 에서는 닫힌 화면도 "(닫힘)"을 붙여 보낸다 — 빌더-307) 자료(`resources`)는 여전히 보내지 않는다 |
| `EditorPublish.js` | 잠긴 블록·id 없는 블록은 까닭만, 자료로 채우는 카드는 모양만. 좁은 창에서 블록을 누르면 "내용"으로 간다 |

**정한 것**

- **비운 값**: 버튼 `url`, 이미지 `src` 는 비울 수 없다(키를 빼도 `''` 여도 422, 표에 있어도 버린다). 비우면 블록이 말없이 사라지기 때문이다. 이미지 `link` 는 `''` = 링크 없음, `items` 는 `[]` = 카드 없음. `width`·`height` 는 기본값이 없어 파일에 적힌 것을 비울 수 없고, 이미지를 바꾸면 편집기가 함께 맞춘다.
- **`items` 는 목록 전체가 값 하나다.** 고객사가 카드 하나만 고쳐도 그 뒤 개발자가 파일에 더한 카드는 나오지 않는다(V11 의 "원본이 바뀜"으로 보인다).
- **자료로 채우는 카드(`resource`)에는 `items` 를 넣지 못한다.** 둘을 함께 적은 것이 되어 `findBlockProblems()` 가 거절하고, 표에 있으면 덮지 않는다.
- **`lock` 은 게시한 값을 지우지 않는다.** 그리지 않을 뿐 다음 게시에도 옮기고, `lock` 을 빼면 다시 나온다. `true` 가 아닌 값을 잘못 적어도 비어 있지 않으면 잠긴다(검사기는 error).
- **오류는 고칠 칸을 가리킨다.** 목록 안은 `items[1].url` 까지, 링크를 넣어 이미지 설명이 필요해지면 `alt` 다.
- **관리자에게는 자기가 올린 이미지만 보인다.** 파일 표에 어느 화면의 이미지인지가 없어, 권한 밖 화면의 이미지를 가려낼 수 없다. 시스템 관리자는 모두 본다. 동료가 올린 것을 쓰려면 다시 올린다.
- **게시한 이미지는 올린 자리(`public/uploads/pageImages/`)에 그대로 둔다.** 파일로 복사하는 과정(`page_apply`)이 없다. 로컬이면 웹 서버가, S3 면 `STORAGE_URL`(https)이 로그인 없이 준다. 앱에는 이 폴더를 지우거나 정리하는 길이 없다: 첨부 지우기는 그 자료가 가진 `file_id` 만, 파일 관리자는 `file_editor_roots` 안만 지운다.

**운영에서 지킬 것**

- 로컬 저장소면 `public/uploads/` 를 배포 때 지우거나 새 서버로 바꾸며 빠뜨리지 않는다. git 에 없고 게시 표에는 주소만 있다. DB 와 함께 백업한다.
- S3 면 이 폴더(`uploads/pageImages/`)에 만료 규칙을 걸지 않는다. `file_editor_roots` 에 `public/uploads/` 를 넣지 않는다.
- `STORAGE_DRIVER` 를 로컬에서 S3 로 바꾸면 게시한 값의 `/public/uploads/…` 주소는 저절로 바뀌지 않는다. 웹 서버의 옛 파일을 남겨 둔다.

**V13(전체 감사)이 볼 것**: `isOverridable()` 의 목록 규칙을 지나는 다른 정의가 없는지, 이미지 주소로 이 사이트의 GET 주소를 적는 것(`/` 로 시작하면 받는다. 개발자 단계와 같다), 쓰지 않는 이미지가 쌓이는 것(지우는 화면이 없다).

### V11 원본이 바뀐 값 알리기와 고르기 (빌더-301)

DB 와 설정은 바뀌지 않는다. 배포한 뒤의 명령은 [resources.md](resources.md) 14장.

| 자리 | 내용 |
|---|---|
| `Page_publish::findDrift()` | 3-6 의 표를 값마다 판정한다. 편집기·화면 목록·명령이 함께 쓴다. `gone` 블록이 없음, `closed` 바꿀 수 없는 칸이 됐거나 블록에 `lock` 을 적음, `position` 순서로 붙은 id 가 됨, `invalid` 정의에 맞지 않음, `changed` 개발자도 고침. 까닭이 여럿이면 앞의 것 하나 |
| `Page_publish::resolve()` | 고른 것 하나를 옮긴다. `keep` 은 `base` 를 지금 파일 값으로, `discard` 는 그 값만 버린다 |
| `/api/pageDrafts` | 답에 `drift`. `PUT` 이 `screen` 대신 `choice {id, name, action: keep 또는 discard}` 를 받는다. 나머지 키와 권한·409 는 저장과 같다. 둘을 함께 보내거나 `choice` 에 다른 키가 있으면 422 |
| `EditorPublish.js` | 알림 "확인하기" → 값마다 내 값·지금 원본과 버튼 |
| 화면 목록 | "확인할 값 n개". 초안이 있으면 초안에서 센다(편집 화면을 열면 보일 것과 같다) |
| `module/cli page_overrides` | 게시한 값에서 센다. 초안에서 골랐어도 게시하기 전이면 나온다 |

**정한 것**

- **유지할 수 있는 것은 `changed` 뿐이다.** 나머지는 지금 나오지 않거나 다음 배포에서 어디에 나올지 모르는 값이라, 유지로 알림만 끄면 잊힌다. `invalid` 는 칸을 다시 고쳐도 된다.
- **개발자가 고객사 값과 같은 값을 파일에 적었으면 알리지 않는다.** 고를 것이 없다. `base` 는 그대로라, 파일이 또 바뀌면 그때 알린다.
- 링크가 있는 이미지의 빈 설명처럼 값끼리 맞지 않으면 그 블록에 덮은 값이 모두 `invalid` 다. 층이 모두 버리기 때문이다. 원인이 된 값을 고치거나 버리면 나머지는 다시 나온다.
- 새 원본을 고른 것은 편집기의 되돌리기로 돌아간다. 화면에 나오지 않던 값을 버린 것은 게시 전의 "초안 버리기"나 이력으로 돌아온다. `position` 을 버리면 앞의 되돌리기 목록을 비운다. 그 값은 다시 저장할 수 없다.
- **방문자 화면은 견주지 않는다.** 쿼리도 그대로 화면의 한 행이다.
- 블록의 `version` 은 견주지 않는다(3-8).

**V13(전체 감사)이 볼 것**: `choice` 로 값이나 `base` 를 넣을 길이 없는지, 명령의 출력에 표의 글자가 그대로 나가는 곳이 없는지.
