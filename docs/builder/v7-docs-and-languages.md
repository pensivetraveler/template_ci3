# v7 개발 문서 양식과 다른 언어로 넓히기 설계 (빌더-263)

- 날짜: 2026-12-25, 기준 커밋 v6 `902ec99`. 문서만 쓴 단계이고 코드는 바꾸지 않았다.
- 이미 정해진 것은 [componentization-review.md](componentization-review.md) 0-1·7-4, [v6-visual-builder.md](v6-visual-builder.md) 7장을 따른다. 뒤집는 결정은 없다. 특히 "정의는 PHP 배열 + JSON 으로 옮길 수 있는 값만, JSON 은 내보내기로"(0-1)를 그대로 쓴다.
- 표시: **[확인]** 코드·명령으로 본 것, **[제안]** 이 문서가 정하는 것(구현 전), **[추정]** 돌려 보지 않은 것. 경로는 `application/` 아래를 줄여 쓴다.

**한 줄 요약**: 설정은 이미 JSON 으로 나간다. 남은 일은 셋이다. ① 문서의 표를 설정에서 만들어 두 번 적지 않기, ② PHP 코드에만 있는 **뜻**(검사 규칙·이름 목록)을 적고 공통 시험으로 고정하기, ③ 다른 언어는 쓸 곳이 정해진 뒤 검사기부터 만들기.

---

## 1. 지금 상태

### 1-1. 모양은 이미 데이터다 [확인]

PHP 토큰으로 상수·함수·변수·연산을 찾고(`Resource_converter::findComputed`), `route_config` 와 `resources/` 의 리소스를 모두 `resource_export` 로 내보내 보았다.

| 대상 | 수 | 계산하는 값 | JSON |
|---|---|---|---|
| 컴포넌트 정의 `builder/components` + `web/components` | 34 + 3 | 0 | 왕복 값이 같음 |
| 설정 schema `builder/schemas` | 10 | 0 | 같음 |
| 통합형 리소스 admin + web | 2 + 11 | 0 | 같음 |
| 리소스 전체(분할형 포함) admin + web | 18 + 13 | 0 | **31개 모두 나감** |
| 토큰·위 메뉴·바닥글(`_site`) | 2 설정 | 0 | 나감 |
| admin 의 분할형 설정 파일 | 8 | 0 | 리소스에 이어진 것만 나감(1-2) |
| web 의 분할형 설정 파일 | 8 | 3곳: `web_base_config.php:9`, `web_form_config.php:531`, `web_route_config.php:80-82` | 그 값은 안 나감 |
| API 기능 설정 `api_method_config.php` | 1 | 5줄: `:58`, `:80`, `:98-100`(`.env` 의 회원 API 여부) | 나가는 명령이 없음 |
| 빌더 기본값 `builder_*_config.php` | 9 | 5개 파일(`array_replace_recursive`, `$config[…]`, `date()`) | 나가는 명령이 없음 |

### 1-2. `resource_export` 에서 빠지는 것 [확인]

| 빠지는 것 | 예 | 받는 쪽에서 생기는 일 |
|---|---|---|
| `resourceConfig`·`formConfig` 가 가리키는 다른 이름의 설정 | `companies` 의 JSON 에는 `route` 만 있다. 칸은 `resource_export admin company` 로 따로 나간다. **알림도 없다** | JSON 하나만 받으면 칸이 없는 화면 |
| 관리자 메뉴 트리 | `admin_nav_menu`(`admin_nav_config.php:10`). `resource_export admin _site` 는 거부된다 | IA 를 다시 만들 수 없다 |
| 리소스에 이어지지 않은 폼·목록 | 엔티티 설정 37개 중 20개. 회원 폼(로그인·가입 등) 8개, 쓰지 않는 옛 설정 7개(works·notices·inquiries·myworks) 등 | 회원 화면의 칸을 모른다 |
| 빌더 기본값 | `list_visitors_config`, `filter_logs_*_config`. 표준 오류로 알린다 | 적지 않은 키의 값을 모른다 |
| API 기능·권한 설정 | `api_method_config` | 누가 부를 수 있는지 모른다 |
| 등급별 메뉴 권한 | 파일이 아니라 `tbl_menu_auth` 의 값. 설정에는 `isAuth`·`isSuper` 뿐 | 관리자 화면의 접근은 설정만으로 다 정해지지 않는다 |
| 모델·표 | `Model_*` 클래스 36개, `docs/schema/schema.sql` | 1-3 |

### 1-3. 값은 글자지만 뜻이 PHP·CI 에 있는 것 [확인]

내보낸 JSON 31개의 글자 값 1,629개에서 셌다. 같은 이름이 여러 번 나오면 나온 횟수다.

| 묶인 것 | 나온 횟수 / 다른 이름 | 근거 | 다른 언어에서 |
|---|---|---|---|
| 언어 키 `lang:…` | 216 / 118 | `language/*/`. PHP 배열 파일 | 글을 JSON 으로 함께 줘야 한다 |
| 검사 규칙 이름 | 152 / 13 | CI `Form_validation` + `libraries/MY_Form_validation.php` | 규칙마다 뜻을 정해야 한다. `is_unique` 는 DB 를 본다 |
| 모델 이름 `Model_…` | 15 / 9 | `form` 의 `option_data.model`, `public.model` | 이름은 그대로 쓰고, 표와 칸을 따로 준다 |
| 모델의 PHP 메서드 | 7 / 1 (`getList`) | `admin_form_config.php:358,441` 등 | `getList` 하나의 `params`(`where`·`whereNot`·`orderBy`)만 정하면 된다 |
| PHP 함수 이름 | 7 / 1 (`get_lang_options`) | `core/MY_Controller.php` `getOptions()` 의 `custom` | 함수 하나의 뜻만 정하면 된다 |
| 화면 JS 함수 이름 | 12 / 5 | `renderMenuAuthCheckbox`·`fillDefaultAuth` 등. 메뉴 권한·가입 승인 화면 | 화면 JS 를 그대로 쓰면 문제없다 |
| CSS 클래스 | 7 / 5 | `partnerAuth` 의 버튼 등 | 같은 테마를 쓸 때만 뜻이 있다 |

**값 밖의 코드**: 업무 규칙은 설정에 없다. API 컨트롤러 29개 4,914줄에 있다(예: `controllers/api/Products.php` 512줄의 옵션·재고). 다른 언어로 옮길 때 가장 큰 비용은 설정이 아니라 이 코드다.

### 1-4. 검사기에서 데이터가 아닌 부분 [확인]

schema 의 모양(타입·`enum`·`pattern`·`required` …)은 데이터지만, 아래는 PHP 를 읽어야 안다.

| 부분 | 근거 |
|---|---|
| 이름만 적힌 참조 검사 8개: `same_config`·`config_ref`·`method_ref`·`route_ref`·`route_method_ref`·`token_ref`·`url_ref`·`component_ref` | `libraries/Resource_checker.php:513-533,579` |
| 화면 블록 규칙(id 겹침, 목록과 검색 폼, 이미지 `alt`, 달력·차트의 키 관계 …) | `traits/ResourceWidgetCheckTrait.php` 482줄 |
| 공개 데이터 규칙(닫힌 칸 이름, `search`·`sort` 는 `fields` 안) | `libraries/Public_reader.php:412` |
| 이름 목록: 스타일 토큰, 구역 값, 블록 종류 | `builder_theme_helper.php:11`, `builder_widget_helper.php:21,29` |
| `pattern` 25개는 모두 단순한 식이라 JS(`u` 플래그)에서도 컴파일된다. 단 PHP 는 `D` 를 붙여 부른다. Python 의 `$` 는 끝의 줄바꿈 앞에서도 맞으므로 `\Z` 로 바꿔야 같다 | `Resource_checker.php` `checkString()` |

### 1-5. 이번에 본 빈틈 세 가지 [확인]

게시판 JSON 의 값 하나를 바꿔 `resource_apply` 의 dry run 을 했다. 셋 다 error·warning·`!! ACCESS` 알림 없이 통과했다. 파일은 바꾸지 않았다.

| 빈틈 | 본 것 | 왜 v7 전에 막나 |
|---|---|---|
| **설정의 PHP 함수 이름을 아무 이름이나 받는다** | `option_data.method` 를 `phpversion` 으로 바꿔도 통과했다. `custom` 은 이 이름을 `call_user_func_array` 로 부른다. schema 는 이름의 모양만 본다(`field._base` 의 `function_name`) | 지금은 개발자가 자기 저장소에 적는 값이라 위험이 작다. PMS 나 다른 사람이 만든 JSON 을 받으면 **서버에서 아무 PHP 함수나 부르는 길**이 된다. git diff 로만 막힌다 |
| **검사 규칙 이름도 PHP 함수를 부른다** | `rules` 를 `trim\|phpversion` 으로 바꿔도 통과했다. CI 는 모르는 규칙 이름과 같은 PHP 함수가 있으면 **사용자가 보낸 값을 넣어** 부른다(`system/libraries/Form_validation.php:756-762`) | 위와 같은 길인데 인자까지 요청이 정하므로 더 위험하다 |
| **없는 검사 규칙이 통과한다** | `trim\|requird` 도 통과했다. `checkRules()` 는 이름의 모양과 `required_mod`·`matches`·`password_matches` 의 인자만 본다(`:688`) | 오타 하나로 빈 값은 통과하고(필수 검사가 빠짐) 채운 값은 늘 거부된다. 언어마다 모르는 규칙을 다르게 다루게 된다 |

**결과(빌더-264, v6)**: 셋 다 `resource_apply` 가 거부한다. 허용 목록과 더하는 방법은 [resources.md](resources.md) 6-1.

---

## 2. 개발 문서 양식 [제안]

### 2-1. 무엇을 어디에 적나

판단 기준은 하나다: **설정이 말할 수 있는 사실은 설정에만 적고, 문서에는 까닭과 설정이 못 말하는 것만 적는다.**

| 문서 | 파일 | 사람이 적는 것 | 설정에서 만드는 표 |
|---|---|---|---|
| **IA** | `docs/spec/ia.md` 하나 | 사용자 종류, 아직 설정이 없는 화면(이름·목적·차수) | 메뉴 트리와 화면 목록: 화면 키, 주소, 제목, 여는 사람 |
| **PRD** | `docs/spec/prd.md` 하나 | 문제와 목표, 범위 밖, 요구 `R1…`(누가·무엇을·왜·끝난 기준) | 없음 |
| **SDD** | `docs/spec/{엔티티}.md` 엔티티마다 하나 | 업무 규칙, 상태 이동, 저장·삭제의 뒷일, 바깥 연동, 데이터 범위, 등급별 메뉴 권한의 기본값 | 칸 표, 화면 표, 공개 데이터 표 |

- **화면 키**는 `{플랫폼}/{클래스}/{메서드}` 다(예: `admin/boards/list`). 요구·화면·설정·시험을 잇는 이름은 이것과 요구 번호 둘뿐이다.
- 표 구조의 원본은 `docs/schema/schema.sql` 이다. SDD 에 다시 적지 않고 링크한다.

### 2-2. 문서의 어느 부분이 설정이 되나

| 문서에서 정하는 것 | 설정 | 나머지 |
|---|---|---|
| IA: 메뉴와 차례 | `admin_nav_menu` 또는 리소스의 `nav`, web 은 `web_nav_config` | – |
| IA: 화면 | `route.methods.{메서드}` | web 의 빈 화면은 `page_create`, 관리자는 컨트롤러 한 파일(18~20줄) |
| IA: 여는 사람(web) | 메서드의 `access` | – |
| IA: 여는 사람(관리자) | `isAuth`·`isSuper` | 등급별 권한은 운영 화면(`tbl_menu_auth`) |
| SDD: 칸(이름·종류·필수·길이·선택지) | `form`·`list`·`filter`·`view` | 표와 모델은 SQL·`Model_*` 를 사람이나 에이전트가 만든다 |
| SDD: 공개하는 칸과 조건 | `public` | – |
| SDD: 화면 구성 | `sections`·`widgets` | – |
| PRD 의 요구, SDD 의 업무 규칙 | 바뀌지 않음 | 컨트롤러 코드와 시험 |

### 2-3. 글과 기계가 읽는 부분을 함께 두는 형식

| 후보 | 판단 |
|---|---|
| **A. Markdown + 표시 자리에 만든 표(추천)** | 글은 그대로 쓰고, 설정에서 온 표만 도구가 채운다. git diff 로 읽힌다. 새 문법은 주석 한 쌍뿐이다 |
| B. Markdown + JSON 코드 블록 | 문서 하나로 끝나지만, 같은 값이 문서와 PHP 파일 두 곳에 남는다. 상품 하나가 JSON 약 19KB 라 사람이 읽을 수 없다 |
| C. Markdown + YAML 머리말 | 짧은 정보에는 좋지만 칸 정의에는 길다. 형식이 하나 더 는다 |
| D. 문서 전체를 JSON 으로, 화면은 만들어 보기 | 사람이 고치기 어렵다. PMS 가 스스로 고를 수는 있다 |

```markdown
<!-- builder:fields admin/boards -->
(명령이 채운다. 손으로 고치지 않는다)
<!-- /builder -->
```

- 자리 종류는 넷이다: `menu {플랫폼}`, `screens {플랫폼}`(또는 `{플랫폼}/{클래스}`), `fields {플랫폼}/{클래스}`, `public {클래스}`. 더하지 않고 시작한다.
- 명령은 하나다: `doc_sync {파일}` 은 바꿀 내용만 보이고 `apply` 를 붙이면 채운다. 어긋나면 dry run 이 종료 코드 1 이라 CI 의 확인에도 쓴다.

### 2-4. 두 곳이 어긋나지 않게

| 사실 | 원본 | 다른 쪽 |
|---|---|---|
| 메뉴·화면·칸·접근·공개 데이터 | **설정 파일** | 문서의 표: `doc_sync` 가 만든다 |
| 표와 칸의 DB 타입 | `schema.sql` | 설정의 칸 이름: `resource_check` 가 견준다(이미 있음) |
| 까닭·요구·업무 규칙 | **문서** | 시험 이름이나 주석에 요구 번호를 적는다 |
| 업무 규칙의 동작 | 코드 | 문서는 규칙의 문장만. 코드 위치를 적는다 |

**설계 단계에도 설정 파일을 먼저 쓴다.** 문서의 표를 설정으로 바꾸는 도구는 만들지 않는다. 컨트롤러와 모델이 없어도 설정만 먼저 둘 수 있고 `resource_check` 는 warning 만 낸다(빌더-131 의 사용자 결정, `projects` 가 그 예). 그 화면의 주소는 만들 때까지 404 다.

```
사용자와 이야기 → PRD 의 요구, IA 의 "아직 설정이 없는 화면"
      → 에이전트가 resources/{클래스}.php 를 씀 (nav 는 아직 적지 않음) → resource_check
      → doc_sync → 사람은 만들어진 표를 읽고 확인. 고칠 것은 설정에서 고침
      → SQL·모델·컨트롤러·업무 규칙 → nav 를 적어 메뉴에 보임
```

### 2-5. 끝까지 보는 보기: 게시판

템플릿의 `boards` 에서 칸 셋만 남겼다. 이 설정은 통합형 파일로 잠깐 두고 `resource_check admin` 이 **error 0** 인 것을 본 뒤 지웠다 [확인]. 같은 설정을 없는 모델·컨트롤러의 새 이름(`notices`)으로 두어도 error 0 이었다.

**① PRD**

```markdown
### R3. 운영자가 게시판마다 공개 여부를 정한다
- 누가·왜: 운영자. 공지는 누구나, 자료실은 회원만 보게 한다.
- 끝난 기준: 새 게시판은 닫힌 채로 만들어진다. 닫힌 게시판의 주소는 404 다. 글이 있는 게시판은 지울 수 없다.
- 화면: admin/boards/list, web/board/index
```

**② 설정** `config/extra/admin/resources/boards.php`

```php
return [
    'model' => 'Model_Board',
    'route' => [
        'category' => 'page', 'type' => 'page', 'subtype' => 'base',
        'properties' => ['baseMethod' => 'list'],
        'methods' => [
            'list' => [
                'category' => 'list', 'type' => 'table', 'subtype' => 'datatable',
                'actions' => ['view' => true, 'excel' => false],
                'properties' => ['formExist' => true, 'viewConfig' => true],
            ],
        ],
    ],
    'form' => [
        ['field' => 'board_id', 'label' => 'lang:board.board_id', 'type' => 'hidden', 'subtype' => 'identifier', 'rules' => 'trim|required_mod[update]'],
        ['field' => 'board_name', 'label' => 'lang:board.board_name', 'type' => 'text', 'rules' => 'trim|required|max_length[100]'],
        [
            'field' => 'read_access', 'label' => 'lang:board.read_access', 'type' => 'select', 'subtype' => 'selectpicker', 'rules' => 'trim', 'default' => 'none',
            'option_attributes' => [
                'option_type' => 'custom',
                'option_data' => ['method' => 'get_lang_options', 'params' => ['board.access', ['none', 'public', 'member']]],
            ],
        ],
    ],
    'list' => [
        ['field' => 'board_id', 'label' => 'lang:board.board_id', 'type' => 'hidden', 'subtype' => 'identifier'],
        ['field' => 'board_name', 'label' => 'lang:board.board_name'],
        ['field' => 'read_access', 'label' => 'lang:board.read_access'],
    ],
];
```

**③ SDD** `docs/spec/boards.md`. 표는 만든 것, 그 아래는 사람이 적은 것이다.

```markdown
# 게시판 (R3)
표: tbl_board (docs/schema/schema.sql)

<!-- builder:screens admin/boards -->
| 화면 | 주소 | 종류 | 할 수 있는 것 |
|---|---|---|---|
| admin/boards/list | /admin/boards | 목록 + 옆 폼 | 등록·수정·삭제·상세 |
<!-- /builder -->

<!-- builder:fields admin/boards -->
| 칸 | 종류 | 필수 | 규칙 | 선택지 | 기본값 | 폼 | 목록 |
|---|---|---|---|---|---|---|---|
| board_id | hidden/identifier | 수정 | | | | ○ | 숨김 |
| board_name | text | ○ | 100자까지 | | | ○ | ○ |
| read_access | select | | | none, public, member | none | ○ | ○ |
<!-- /builder -->

## 업무 규칙
- 글이 남아 있는 게시판은 지우지 않는다(409). api/Boards::beforeDelete
- 비워 보낸 공개 여부는 none 으로 저장한다. api/Boards::closeEmptyAccess
- 등급별 메뉴 권한의 기본값: USR001 모두, USR002 없음
```

(마지막 줄의 권한은 양식을 보이는 예이고 템플릿의 값이 아니다.)

**④ 다른 플랫폼으로**: 사용자 페이지에 여는 것은 `web/resources/boards.php` 의 `public`(칸 `board_id`·`board_name`, `access.column: read_access`)이 정한다. R3 의 "닫힌 게시판은 404"는 이 한 줄에서 나온다. SDD 에는 `<!-- builder:public boards -->` 자리 하나를 더한다.

보기에서 보이는 경계: 화면·칸·공개 조건은 설정으로 끝났고, "글이 있으면 못 지운다"는 문서 문장 → 코드 → 시험으로만 이어진다. 이것까지 설정으로 옮기지 않는다.

---

## 3. 언어 사이의 계약 [제안]

### 3-1. 고정할 것

| 묶음 | 정본 | 지금 | 모자란 것 |
|---|---|---|---|
| 정의(블록·칸)와 schema | PHP 배열 47개 파일 | JSON 으로 옮겨진다 | 한 파일로 내보내는 명령 |
| 이름 목록(토큰·구역·블록 종류·플랫폼) | PHP 상수 | 코드에만 | 같은 파일에 함께 |
| 리소스 | 설정 파일 → `resource_export`(`format: 1`) | 있음 | 이어진 설정 알림(1-2) |
| 검사 규칙 | `Resource_checker` 등 | 코드에만 | 규칙마다 이름과 뜻, 시험 |
| 값의 규칙(`rules`) | CI | 코드에만 | 쓰는 17개(내보낸 리소스 13 + 나가지 않는 폼의 `valid_email`·`strong_password`·`dropzone_required`·`exact_length`)의 뜻, 허용 목록 |
| 접근: web | `get_route_access()`(`builder_route_helper.php:142`) | 문서 있음(v5 2-4) | 시험 자료 |
| 접근: 관리자 | `checkApiPermission()` 의 차례표 | 문서 있음([api-hooks.md](api-hooks.md) 8-1) | 관리자 API 까지 만들 때만 |
| API 모양 | `core/MY_Controller.php:58` | 문서가 흩어져 있음 | 아래 표 |
| 해시 `base_hash` | `Page_draft::hashValue` | 규칙과 예제 있음([resources.md](resources.md) 10장) | – |

**API 모양**(관리자 화면의 JS 가 기대하는 것) [확인]

| 항목 | 내용 |
|---|---|
| 응답 | `{status: bool, code: int, msg, data: [], errors: []}`. `data` 는 한 건이어도 목록이다. 없는 주소·모르는 메서드의 오류에는 `status` 가 없다([contract.md](contract.md) 7-2) |
| 목록 | 위에 `draw`·`recordsTotal`·`recordsFiltered` 가 같은 단에 붙는다 |
| 오류 | `errors[]` 는 `{location, param, value, type, msg}` |
| 메서드 | GET 목록·단건, POST 등록(번호가 있으면 수정), PUT, PATCH 일부 수정, DELETE |
| HTTP 상태 | `code` 를 10 으로 나눈 값. 검사 실패 422, 겹침 409, 권한 403 |

### 3-2. 정본의 형식

| 후보 | 판단 |
|---|---|
| **A. 지금 schema 를 JSON 으로 내보낸 것(추천)** | 바꿀 것이 없고 0-1 의 결정과 같다. 다른 언어는 키 40개의 뜻을 구현해야 한다. PHP 구현의 모양 검사 부분이 약 400줄이다 |
| B. 표준 JSON Schema(2020-12)로 바꿔 정본으로 | 도구가 많지만 우리 검사의 핵심(다른 설정을 가리키는 값, 모드별 warning, 예전 값)을 표준 키로 적을 수 없다. 사용자 키로 넣으면 표준 검사기는 모르는 키를 [주석으로만 다루므로](https://json-schema.org/draft/2020-12/json-schema-core) **조용히 통과한다**. `extends` 도 다시 짜야 한다(`additionalProperties` 는 [같은 subschema 의 키만 본다](https://json-schema.org/understanding-json-schema/reference/object)) |
| C. A 를 정본으로 두고 JSON Schema 를 만들어 냄 | 편집기 자동 완성에 쓸모가 있다. 모양만 보는 보조로, 요구가 생기면 |
| D. OpenAPI 를 정본으로 | OpenAPI 는 [HTTP API 를 적는 형식](https://spec.openapis.org/oas/v3.1.1.html)이다. 화면·메뉴·블록은 자리가 없다. API 모양을 밖에 줄 때 만들어 낸다 |

```bash
php index.php module/cli contract_export > builder-contract.json
```

```jsonc
{"contract": 1, "hash": "…",
 "schemas": {…10}, "components": {"builder": {…34}, "web": {…3}},
 "names": {"platforms": ["admin", "web"], "tokens": {…}, "sections": {…}, "block_kinds": […], "regexp": {…},
           "rules": […], "option_functions": ["get_lang_options"], "model_methods": […], "controller_methods": […], "option_tables": […], "screen_functions": […], …},
 "project": {"rules": [], "option_functions": [], "model_methods": [], "controller_methods": [], …}}
```

**결과(D1, 빌더-271)**: `libraries/Builder_contract.php`. 약 160KB 다.
- `names` 는 코드의 상수를 그대로 낸다. 위에 적은 것 말고 검사기의 블록 규칙이 쓰는 이름(`access_platforms`·`entity_schemas`·`breakpoints`·`site_blocks`·`data_fields`·`denied_data_fields`)도 있다.
- `hash` 는 `hash` 를 뺀 나머지 전체의 값이다. 계산은 `base_hash` 와 같다([resources.md](resources.md) 10장). JS 로 다시 계산해 같은 값인 것을 보았다.
- 정의 파일·상수·`custom_callables.php`·`regexp_config.php` 만 읽는다. `.env`·DB·시각을 보지 않으므로 같은 커밋이면 같은 바이트다.
- **프로젝트가 더한 이름도 넣는다.** 빼면 PHP 검사기가 받는 그 프로젝트의 설정을 다른 언어의 검사기가 거부한다. `custom_callables.php` 의 이름은 `project` 에 따로 두고, 검사기는 `names` 와 합쳐서 본다. `regexp_config.php` 는 템플릿과 프로젝트가 한 배열에 적으므로 `names.regexp` 하나다. 둘 다 이름과 정규식뿐이고 비밀 값을 적는 파일이 아니다.

- PHP 파일이 원본이고 이 JSON 은 만든 것이다. 저장소에 커밋하지 않는다. 다른 언어 구현이 템플릿 커밋과 함께 받아 간다.
- 다른 언어 구현은 이 파일을 **읽어서** 검사한다. 정의를 그 언어로 옮겨 적지 않는다.

### 3-3. 판 번호와 호환

번호는 셋이고 뜻이 겹치지 않는다. 새 번호는 `contract` 하나다.

| 번호 | 언제 올리나 | 읽는 쪽 |
|---|---|---|
| `contract` | schema 의 **키나 그 뜻**이 바뀜(예: 새 참조 검사). 블록이나 prop 을 더하는 것은 올리지 않는다. 정의가 데이터로 따라가기 때문이다 | 모르는 번호면 멈춘다. 모르는 schema 키를 만나도 멈춘다. 건너뛰면 검사가 조용히 빠진다 |
| `format`(있음) | 주고받는 JSON 의 겉모양이 바뀜 | 다르면 거부(지금과 같음) |
| 컴포넌트 `version`(있음) | prop 의 뜻이 바뀜 | v6 문서 3-8 그대로. 이행은 `migrations` 데이터로 |

- 호환은 "더하기만 한다"가 기본이다. 지우거나 뜻을 바꾸면 번호를 올리고, 바로 앞 번호의 시험 자료를 함께 고친다. 여러 번호를 동시에 지원하지 않는다.

### 3-4. 같은 결과인지 보는 공통 시험

방법은 이미 있는 것을 넓힌다. v6 의 초안 예제(좋은 것 3, 나쁜 것 34, 해시 3)를 `tests/contract/draft.json` 으로 옮기고 나머지 셋을 더했다. JSON 자료를 언어마다 자기 시험 도구로 읽는 방식은 [JSON Schema 의 공통 시험](https://github.com/json-schema-org/JSON-Schema-Test-Suite)과 같다.

```jsonc
// tests/contract/check.json
{"name": "formConfig points to a missing config", "rule": "config_ref", "platform": "admin",
 "config": {"route_config": {"demo": {"methods": {"list": {"category": "list", "properties": {"formConfig": "none"}}}}}},
 "expect": [["error", "route_config", "demo.methods.list.properties.formConfig"]]}
```

| 자료 | 입력 → 기대 | 견주는 것 |
|---|---|---|
| `check.json` | 설정 → 문제 목록 | `[수준, 설정, 위치]` 의 집합이 **정확히** 같음. 문장은 견주지 않는다 |
| `draft.json`(있는 것을 옮김) | 화면 JSON → 통과·문제·해시 | 있는 기준 그대로 |
| `access.json` | `access` 값 × 방문자 → 열림·닫힘 | 같음 |
| `rules.json` | 규칙 × 값 → 통과·실패 | 같음. DB 를 보는 `is_unique` 는 뺀다 |
| 템플릿 리소스 31개 | `resource_export` 의 JSON → error 0 | 같음 |

- 규칙마다 좋은 예와 나쁜 예가 하나 이상 있어야 한다. **나쁜 예가 없는 규칙은 계약이 아니다.**
- HTML 은 견주지 않는다. 뷰는 언어별 구현이다(0-1). `sanitize_rich_html` 만은 보안 규칙이므로 화면을 그리는 언어가 생기면 입력 → 출력 자료를 더한다.

**자료를 읽는 방법**(D2, 빌더-271). 모두 `tests/contract/` 의 JSON 이고 PHP 없이 읽는다.

| 파일 | 항목 | 읽는 방법 |
|---|---|---|
| `check.json` | 273 (규칙 115) | `contract_export` 의 `components.builder` + `components[platform]` 에 항목의 `components` 를 더해 검사기를 만들고 `config` 를 본다. `resource` 가 있는 항목은 리소스 하나(`class`)를 본다. `expect` 가 비면 좋은 예다 |
| `draft.json` | 좋은 것 3, 나쁜 것 34, 해시 5 | `good` 은 문제가 없고, `bad` 는 `errors` 의 자리를 꼭 알린다(더 있어도 된다). `hash` 는 화면의 `base_hash` |
| `access.json` | 16 | `route` 의 `method` 화면이 방문자마다 열리는지. `anonymous` 는 비로그인, 나머지는 등급 코드 |
| `rules.json` | 62 (규칙 18) | 칸 `a` 에 `rules` 를 건다. `data` 의 다른 키는 규칙이 없는 같은 폼의 칸이다. `value` 는 규칙이 바꾼 뒤의 값 |

- `rule` 은 규칙의 이름이다. 한 규칙에 예가 여럿이면 이름이 같다. 이름의 뜻은 [contract.md](contract.md).
- `check.json` 의 `models` 는 있는 모델, `server_functions` 는 서버의 언어가 규칙 이름으로 부를 수 있는 함수다. 목록에 없는 규칙 이름이 이 함수나 `callback_…`, 그 언어의 검사 클래스에 있는 메서드(대소문자까지 같을 때)면 warning, 아니면 error 다([resources.md](resources.md) 6-1).
- `rules.json` 에 없는 규칙은 허용 목록에 있어도 계약이 아니다. 템플릿이 쓰지만 뺀 것은 `not_covered` 에 까닭과 함께 있다.
- 뷰 파일이 있는지는 보지 않는다. 뷰는 언어별 구현이다.
- PHP 실행기: `unit/ContractTest`(check·access), `unit/PageDraftTest`(draft), `integration/ContractCliTest`(rules, 실제 `Form_validation`). 검사기의 `addIssue` 를 부르는 줄과 함께 쓰는 함수의 문구 가운데 자료가 한 번도 지나지 않은 것이 있으면 실패한다. **검사기에 규칙을 더하면 자료에도 더해야 통과한다.**

**언어 차이로 틀리기 쉬운 곳** [확인: 숫자 키는 [resources.md](resources.md) 10장, 나머지는 node·python 으로 봄]

| 곳 | 규칙 |
|---|---|
| 숫자 키를 가진 객체 | JS 는 작은 수부터 늘어놓는다. 차례가 뜻인 선택지는 목록으로 적는다. 해시의 키는 글자로 정렬한다(`10` 이 `9` 앞). 키가 0, 1, … 차례인 객체는 목록으로 본다 |
| 빈 배열 | `[]` 와 `{}` 를 같게 본다 |
| `1.0` | JS 는 `1` 로 쓴다. 계약에는 정수만 쓴다(schema 에 소수 타입이 없다). 자료에는 `1.5` 가 error 인 예만 있다. `1.0` 은 언어마다 결과가 달라 적지 않는다 |
| 정규식 | 3-1 의 `pattern` 은 ASCII 와 단순한 식만. 끝은 문자열의 진짜 끝 |

### 3-5. 첫 언어의 후보

고르는 것은 사용자다(7장 1·2).

| 후보 | 좋은 점 | 나쁜 점 |
|---|---|---|
| **TypeScript(Node)** | 편집기·화면 JS 가 이미 JS 다(편집기 11개 파일 약 4,000줄, 화면 클래스 13개). 검사기를 브라우저에서도 쓸 수 있다. 정규식·JSON 이 바로 맞는다 | 지금 화면 JS 는 전역 스크립트라 그대로 가져다 쓰지는 못한다 |
| Python | 자료·AI 쪽 도구와 붙이기 쉽다 | 화면 쪽에서 다시 쓸 것이 없다. 정규식 끝 처리가 다르다 |
| Java·Kotlin | 그 언어를 요구하는 고객 환경이 있으면 유일한 답 [추정] | 코드가 가장 많고 빨리 고치기 어렵다 [추정] |

**어디까지 만드나**: ① 검사기(DB·화면 없음) → ② 사용자 페이지 그리기(`static` 블록과 공개 데이터) → ③ 관리자 목록·폼·API. 뒤로 갈수록 크다. ③ 은 메뉴 권한·데이터 범위·업로드·엑셀까지 따라오므로 사실상 새 템플릿이다.

---

## 4. v8 과 만나는 자리

PMS 안의 설계는 하지 않는다. 템플릿이 주고받는 것만 적는다.

| 주고받는 것 | 방향 | 지금 | 모자란 것 |
|---|---|---|---|
| 리소스 전체 JSON | 양쪽 | `resource_export`·`resource_apply` [확인]. 이어진 설정은 표준 오류의 `linked:` 와 `_list` 로 안다 | – |
| 새 리소스 | PMS → | `resource_create` ([resources.md](resources.md) 16장). `base_hash` 없는 JSON | 표·모델·API 는 사람이 만든다 |
| 화면 JSON, 초안 | 양쪽 | `resource_apply`, `page_apply`, 편집기의 JSON 받기 | 관리자 화면의 초안(v6 7장) |
| 토큰·위 메뉴·바닥글 | 양쪽 | `_site` | – |
| 리소스 목록, 메뉴 | → PMS | `resource_export {플랫폼} _list`·`_menu` ([resources.md](resources.md) 10장) | 메뉴를 JSON 으로 적용하는 길은 없다 |
| 정의와 계약 | → PMS | `contract_export` 와 [contract.md](contract.md) | – |
| 검사 결과 | → PMS | `resource_check {플랫폼} json` ([resources.md](resources.md) 6장) | – |
| 문서 | 양쪽 | `docs/spec/` 의 양식, `doc_sync` ([resources.md](resources.md) 15장) | – |

- 연결 방법은 v6 의 결정대로다: **편집기는 새 창, 자료는 JSON.** 헤더를 넓히지 않고, 운영 서버에서 파일을 쓰지 않는다.
- PMS 는 템플릿 서버의 API 를 부르지 않는다. 초안 API 는 로그인한 편집자의 브라우저만 쓰는 것이다(세션·Origin 검사). 저장소를 가진 쪽(개발자나 에이전트)이 CLI 를 돌린다. 원격으로 부르는 길은 v8 에서 필요가 확인된 뒤 따로 설계하고 감사한다.
- **PMS 가 준 JSON 은 믿지 않는 자료다.** 1-5 의 함수 호출을 막기 전에는 사람이 diff 를 보지 않고 적용하지 않는다.

---

## 5. 이슈 나누기 [제안]

크기: S = 파일 몇 개, M = 한 세션, L = 한 세션을 꽉 채움. 공통 확인은 `resource_check` error 0, `npm run lint`, `scripts/test.sh all`.

| # | 내용 | 먼저 | 크기 | 끝난 기준 | 감사 |
|---|---|---|---|---|---|
| **결정·v6 태그 없이 시작** | | | | | |
| D1 (끝, 빌더-271) | `contract_export`: 정의·schema·이름 목록을 JSON 하나로 | – | S | 다시 읽은 값이 원본과 같음. 같은 커밋이면 같은 바이트 | – |
| D2 (끝, 빌더-271) | 공통 시험 자료와 PHP 실행기. 있는 초안 예제도 여기로 | – | M | 참조 검사 8개와 블록 규칙마다 좋은 예·나쁜 예. 규칙 하나를 끄면 시험이 실패 | – |
| D3 (끝, 빌더-264) | 이름 허용 목록: 선택지의 PHP 함수(`custom`·`method`)와 검사 규칙. 파생 프로젝트가 더하는 자리 포함 | – | M | 1-5 의 세 JSON 이 error. 실행할 때는 막지 않음(바깥 값이 닿는 길이 없다, [resources.md](resources.md) 6-1). 템플릿 설정은 error 0 | **예** |
| D4 (끝, 빌더-272) | 내보내기의 빈틈: 이어진 설정 알림, 리소스 목록·관리자 메뉴 트리의 JSON, `resource_check` 의 JSON 출력 | – | M | `companies` 를 내보내면 `company` 를 알림. 메뉴 트리를 다시 읽은 값이 같음 | – |
| D5 (끝, 빌더-265) | 문서 양식 셋(`docs/spec/` 견본)과 게시판 보기, [new-project.md](../new-project.md) 에 순서 | – | S | 양식만 보고 새 엔티티 하나의 문서를 채울 수 있음 | – |
| D6 (끝, 빌더-265) | `doc_sync`: 표시 자리 네 종류를 채우고 견줌 | D5 | M | 설정의 칸을 바꾸면 종료 코드 1. 자리 밖의 글은 바이트까지 그대로 | – |
| D7 (끝, 빌더-274) | 계약 문서 [contract.md](contract.md): schema 키 40개, 검사 규칙 103개와 초안·접근, 칸의 규칙 18개, API 모양의 뜻 | D1, D2 | M | D2 의 자료와 이름이 하나씩 맞음(`ContractTest` 가 이름과 수준을 견줌) | – |
| **결정이나 앞 일이 있어야 시작** | | | | | |
| D8 (끝, 빌더-291) | `resource_create`: 새 리소스의 JSON → 통합형 파일(+ 컨트롤러 뼈대). 표·모델은 만들지 않음 | D3, 7장 4 | M | 있는 이름·틀린 이름 거부, 처음에는 닫힌 접근, 중간 실패 뒤 파일 없음 | **예** |
| D9 | 모델 정의 내보내기(표·식별자·칸 분류)와 언어 파일의 JSON | 7장 2 에서 B 이상 | M | `Model_*` 이 `schema.sql` 과 맞음 | – |
| D10 | 첫 언어의 검사기 | D1, D2, D7, 7장 1 | L | D2 의 자료 전부 같은 결과 | – |
| D11 | 첫 언어의 화면이나 API | D9, D10, 7장 2 | L 여러 개 | 그때 따로 설계 | **예** |
| D12 | 전체 감사와 v7 태그 | v6 태그, 위에서 하기로 한 것 | M | [template-audit.md](../template-audit.md) 절차 | **예** |

- **먼저 할 것은 D3** 이다. v7 과 관계없이 지금 코드의 빈틈이고, 뒤의 모든 JSON 받기가 여기 기댄다.
- D1·D2 와 D5·D6 은 서로 기다리지 않는다. 겹치는 파일은 `controllers/module/Cli.php` 다.
- D1~D7 만으로도 쓸모가 있다: 문서가 설정과 어긋나지 않고, 에이전트가 문서 표로 확인을 받을 수 있다. 다른 언어를 미뤄도 버리는 일이 없다.
- 코드가 들어가는 D 이슈를 어느 브랜치에 둘지는 7장 3 이다. 답이 없으면 추천대로 한다.

---

### 5-1. D5·D6 의 결과 (빌더-265, 2026-12-25)

- **D5**: [docs/spec/](../spec/README.md) 에 `prd.md`·`ia.md`·`_entity.md`, 게시판으로 채운 `boards.md`. 순서는 [new-project.md](../new-project.md) 7장.
- **D6**: `doc_sync`([resources.md](resources.md) 15장), `libraries/Doc_sync.php` 하나. 자리 종류는 정한 넷 그대로다. `boards.md` 가 설정과 어긋나면 `DocSyncCliTest` 가 실패한다.
- 2-5 의 보기와 다른 것: 화면 표에 제목과 여는 사람을, 칸 표에 이름을 더했다. "폼"·"목록" 두 칸은 "나오는 곳" 하나로 합쳐 상세·검색까지 적는다. 선택지는 값과 이름을 함께 적는다.
- 관리자의 여는 사람은 순수한 함수가 없어, 화면의 메뉴 함수(`setupPlatformMenuAuth`·`setupPlatformMenuWithoutAuth`)에 권한 행이 없을 때와 다 있을 때를 넣어 정한다.
- 하지 않은 것: `widgets` 화면의 블록 안에 있는 칸, 모든 문서를 한 번에 보는 명령(문서마다 부른다).

### 5-2. D4 의 결과 (빌더-272, 2026-12-25)

- 새 명령은 없다. `resource_export` 에 `_list`·`_menu`, `resource_check` 에 `json` 을 더했다. 이름을 찾는 곳은 `libraries/Resource_catalog.php` 다.
- **이어진 설정은 JSON 이 아니라 표준 오류로 알린다.** `resource_apply` 는 모르는 키를 거부하므로 칸을 더하면 형식이 갈리고, 그 칸은 `base_hash` 밖이라 낡아도 모른다. 기계가 읽을 이름은 `_list` 의 `configs` 에 있다.
- 메뉴는 파일에 적힌 `menu` 와 통합형의 `nav` 를 넣은 `tree` 를 함께 낸다. 상품·주문 메뉴는 통합형 파일에만 있어 `menu` 만으로는 빠진다.
- 하지 않은 것: 컨트롤러가 코드에서 바로 읽는 설정(web 의 로그인·가입 폼 등)과 API 가 쓰는 설정(`api_method_config` 의 `resource`)은 `_list` 에 나오지 않는다.

### 5-3. D8 의 결과 (빌더-291, 2026-12-25)

- `resource_create`([resources.md](resources.md) 16장), `libraries/Resource_creator.php` 하나. 이름은 `Page_creator`, 값의 검사와 쓰기는 `Resource_applier` 의 것을 쓴다. 검사 규칙은 더하지 않았다.
- **`base_hash` 가 없는 JSON 만 받는다.** `resource_apply` 는 반대로 꼭 있어야 한다. 한쪽 제안을 다른 명령에 넣으면 거부된다.
- **접근은 JSON 을 따르지 않는다.** web 은 `access`, 관리자는 메뉴의 `isSuper` 로 닫고 바꾼 것을 알린다. 그래서 다시 내보낸 값은 접근만 다를 수 있다.
- **D12 가 볼 것**: 새 화면을 여는 다른 길이 남았는지(`closeAccess`), 새 이름이 있던 화면·메뉴·설정을 바꾸는지(`findUse`·`findSettingProblem`), `findPlace` 가 컨트롤러를 쓰게 하는 폴더.
- **v8 이 볼 것**: PMS 는 새 리소스면 `base_hash` 를 빼고, 접근은 적어도 닫힌다는 것을 화면에 알린다. 이름이 비었는지는 명령이 정한다(`_list` 와 `_menu` 만으로는 예약된 이름을 모른다). 출력은 사람이 읽는 글이고 JSON 출력은 없다.
- 하지 않은 것: 화면 없이 `public` 만 있는 리소스, 하위 메뉴가 있는 `nav`, API 컨트롤러의 뼈대.

---

## 6. 위험

| 위험 | 막는 방법 |
|---|---|
| 바깥에서 온 JSON 이 PHP 함수를 부름 | D3 의 허용 목록. 그 전에는 사람이 diff 를 본다 |
| 쓸 곳 없는 두 번째 구현이 남아 유지비만 듦 | 쓸 프로젝트가 정해지기 전에는 D7 까지만 |
| 두 구현이 조금씩 달라짐 | 새 규칙은 공통 시험 자료와 함께만 넣는다. 자료 없이 규칙을 더하지 않는다 |
| 문서가 다시 손으로 고쳐짐 | 만든 표는 `doc_sync` 가 견준다. 나머지 문서에는 설정 값을 적지 않는다 |
| 문서 양식이 무거워 MVP 가 늦어짐 | PRD 와 IA 는 하나씩, SDD 는 업무 규칙이 있는 엔티티만 |
| 접근을 문서만 보고 믿음 | 관리자의 등급별 권한은 DB 값이다. 표에 "운영 화면에서 정함"이라고 적는다 |
| 브랜치가 하나 더 늘어 합치는 일이 커짐 | v7 은 새 파일 위주로. 있는 파일은 `Cli.php`·`Resource_checker.php` 정도만 |

---

## 7. 사용자가 정할 것

**결정(사용자 2026-12-25)**: 1 은 **D**(쓸 프로젝트가 생길 때 언어를 정함), 2 는 **공통 형식과 시험 자료(D1~D7)까지**가 v7 이다. 그래서 D9·D10·D11 은 하지 않고, 남은 것은 D12 다(D8 은 5-3). 4 는 **A**(원본은 프로젝트 저장소, PMS 는 읽고 제안 JSON 을 냄).

| # | 질문 | 선택지 | 추천과 까닭 | 언제까지 |
|---|---|---|---|---|
| 1 | 첫 번째 다른 언어는 무엇이고 어느 프로젝트에 쓰나 | A: TypeScript / B: Python / C: Java·Kotlin / D: 쓸 프로젝트가 생길 때 정함 | **D, 그래도 지금 고른다면 A**. 계약과 공통 시험(D1~D7)은 언어와 상관없이 쓸모가 있다. A 는 편집기와 언어가 같다 | D10 전 |
| 2 | 다른 언어로 어디까지 되면 v7 이 끝인가 | A: 검사기까지 / B: A + 사용자 페이지 그리기 / C: B + 관리자 목록·폼·API | **A**. C 는 사실상 새 템플릿이라 비용이 전혀 다르다. A 로 계약이 맞는지 먼저 본다 | D9 전 |
| 3 | v7 브랜치를 언제 만드나 | A: 지금 v6 에서 / B: v6 태그 뒤 | **A**. v6 의 감사 범위를 늘리지 않고 시작할 수 있다. 합치는 일이 한 단 는다. D3 만은 고침이므로 A 와 상관없이 v6 이하에 넣을지 부모 세션이 정한다 | D1 의 코드 전 |
| 4 | PMS 가 생기면 문서와 설정의 원본은 어디인가 | A: 프로젝트 저장소, PMS 는 읽고 제안 JSON 을 냄 / B: PMS, 저장소는 받아 씀 | **A**. 지금 도구·git 이력·감사가 그대로 산다. B 는 저장소에서 고친 것을 PMS 로 되돌리는 길을 새로 만들어야 한다 | D8 전, v8 설계 전 |
| 5 | PRD·SDD 를 고객에게 산출물로 내나 | A: 안에서만 쓰는 Markdown / B: 고객 제출용(표지·승인란·Word 나 PDF)도 | **A 로 시작**. 내용의 양식은 같다. B 는 만들어 내는 도구와 고객별 서식이 더 든다 | 첫 제출 전 |

이 문서가 정한 것 중 바꾸고 싶을 수 있는 것: 설계 단계에도 설정 파일을 먼저 씀(2-4), 업무 규칙은 설정으로 옮기지 않음(2-5), SDD 는 엔티티마다 한 파일(2-1).

---

## 8. 하지 않을 것

- 문서(Markdown 표)를 읽어 설정을 만드는 변환기. 방향은 설정 → 문서 하나다.
- 업무 규칙을 적는 새 설정 문법이나 식 언어.
- 표·모델·마이그레이션의 자동 생성.
- PHP 원본을 JSON·YAML 원본으로 옮기기. 결정(0-1)을 유지한다.
- 뷰·화면 JS 를 언어 사이에 공유하는 틀, 언어별 SDK 패키지, 여러 계약 번호의 동시 지원.
- 쓰는 곳이 없는 JSON Schema·OpenAPI 내보내기.
- PMS 의 화면·저장 구조·권한 설계.

---

## 9. 확인하지 못한 것

- 다른 언어 구현은 만들어 보지 않았다. 크기와 어려움은 PHP 코드의 줄 수로 짐작한 것이다. 정규식은 node 에서 컴파일되는 것만 보았고 값마다 견주지는 않았다.
- 1-5 의 세 가지는 검사를 통과하는 것과 부르는 코드(`core/MY_Controller.php` `getOptions()`, CI `Form_validation::_execute`)까지 보았다. 실제로 적용해 화면이나 API 로 불러 보지는 않았다.
- `resource_check web` 은 개발 DB 에서 error 2 다. `tbl_board.read_access` 의 migration 을 그 DB 에 하지 않은 것이고 설정의 문제는 아니다. DB 는 바꾸지 않았다.
- 파생 프로젝트의 설정은 세지 않았다. D3 의 허용 목록은 그쪽에서 쓰는 함수 이름을 모은 뒤 정한다.
- JSON Schema·OpenAPI 는 2026-12-25 에 위 링크의 공식 문서로 보았다. 두 규격 모두 앞부분만 읽었다.
