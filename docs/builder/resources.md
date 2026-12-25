# 리소스 설정 형식 (분할형 · 통합형)

엔티티(리소스) 하나의 빌더 설정은 두 가지 형식 중 하나로 쓴다. 사람이 여러 엔티티를 비교하며 편집할 때는 **분할형**, 에이전트가 엔티티 하나를 한 번에 읽고 쓸 때는 **통합형**이 편하다. 두 형식 모두 `libraries/Resource_loader.php`가 같은 설정 키로 바꿔 주므로 WEB·API 코드는 형식을 구분하지 않는다.

**목차**

1. [두 형식](#1-두-형식)
2. [통합형 파일](#2-통합형-파일)
3. [통합형 → 설정 키 대응](#3-통합형--설정-키-대응)
4. [메뉴(nav)](#4-메뉴nav)
5. [규칙](#5-규칙)
6. [확인 명령](#6-확인-명령)
7. [형식 변환 명령](#7-형식-변환-명령)
8. [덮어쓰기 층 (꺼져 있음)](#8-덮어쓰기-층-꺼져-있음)
9. [공개 데이터](#9-공개-데이터-public-web-만)
10. [JSON 으로 내보내기](#10-json-으로-내보내기)
11. [JSON 을 설정 파일에 적용하기](#11-json-을-설정-파일에-적용하기)
12. [편집기의 초안을 적용하기](#12-편집기의-초안을-적용하기)
13. [새 사용자 페이지 만들기](#13-새-사용자-페이지-만들기)
14. [배포한 뒤 고객사 값 확인하기](#14-배포한-뒤-고객사-값-확인하기)
15. [개발 문서의 표 채우기](#15-개발-문서의-표-채우기)
16. [JSON 으로 새 리소스 만들기](#16-json-으로-새-리소스-만들기)

---

## 1. 두 형식

| | 분할형 | 통합형 |
|---|---|---|
| 위치 | `config/extra/{flag}/{flag}_{종류}_config.php` (종류별 파일에 여러 엔티티) | `config/extra/{flag}/resources/{클래스}.php` (엔티티당 파일 하나) |
| 쓰는 사람 | 사람 (엔티티 간 비교·일괄 수정) | 에이전트 (엔티티 단위 생성·수정) |
| 읽는 곳 | CI `config->load` | `Resource_loader::loadMergedResources()`가 분할형과 같은 키로 넣음 |

`{flag}`는 플랫폼(`admin` 등), `{클래스}`는 컨트롤러 클래스의 URL 이름(`projects`, `partnerAuth`)이다.

## 2. 통합형 파일

파일은 `return [...]`로 배열을 돌려준다. 최상위 키는 아래만 쓸 수 있고, 모두 생략할 수 있다.

```php
<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// config/extra/admin/resources/projects.php
return [
    'model' => 'Model_Project',          // 참고용 (로더는 읽지 않음, 생성·검사 도구용)

    'route' => [                         // = route_config['projects']
        'category' => 'page', 'type' => 'page', 'subtype' => 'base',
        'properties' => ['baseMethod' => 'list'],
        'methods' => [
            'list' => [
                'category' => 'list', 'type' => 'table', 'subtype' => 'datatable',
                'properties' => ['formExist' => true],
            ],
        ],
    ],

    'nav' => [                           // 메뉴 항목 (4장)
        'icon' => 'ri-code-box-line',
        'title' => 'Projects Management',
    ],

    'form'   => [ /* = form_projects_config   */ ],
    'list'   => [ /* = list_projects_config   */ ],
    'filter' => [ /* = filter_projects_config */ ],
    'view'   => [ /* = view_projects_config   */ ],
    'excel'  => [ /* = excel_projects_config  */ ],
    'tabs'   => [ /* = tabs_projects_config (폼 탭 정의, form.md 8-4) */ ],

    'public' => [ /* = public_projects_config (web 만, 9장) */ ],

    'methods' => [                       // 메서드별 설정 (public 은 적을 수 없다)
        'add' => ['form' => [ /* = form_projects_add_config */ ]],
    ],
];
```

각 섹션의 내용은 분할형과 똑같다. 키 의미는 [route-method-nav.md](route-method-nav.md), [form.md](form.md), [list-filter.md](list-filter.md), [view-excel.md](view-excel.md)를 따른다.

## 3. 통합형 → 설정 키 대응

| 통합형 | 들어가는 설정 키 |
|---|---|
| `route` | `route_config[{클래스}]` |
| `form` / `list` / `filter` / `view` / `excel` / `tabs` / `public` | `{종류}_{builder_config_name(클래스)}_config` |
| `methods[{메서드}][{종류}]` | `{종류}_{클래스}_{builder_config_name(메서드)}_config` |
| `nav` | `{flag}_nav_menu` 안의 해당 클래스 항목 |

로더가 넣은 뒤에는 분할형과 구분되지 않으므로, 설정 이름 찾는 순서(README "설정 이름 찾기")도 똑같이 적용된다.

## 4. 메뉴(nav)

메뉴 **트리와 순서는 `{flag}_nav_config.php`의 `{flag}_nav_menu`가 정한다.** 통합형의 `nav`는 그 트리에 들어갈 항목 값만 준다.

- 트리에 `['class' => 'projects']`처럼 같은 class 항목이 있으면, 트리에 적힌 값은 그대로 두고 빈 키(`icon`, `title` 등)만 `nav` 값으로 채운다.
- 트리에 없으면 `nav.parent` 아래, `nav.order` 위치에 넣는다.
  - `parent`: 상위 메뉴의 `class` 또는 `title`. 없거나 못 찾으면 최상위.
  - `order`: 같은 단계에서 0부터 센 위치. 없으면 맨 끝. **그 파일을 넣을 때**의 위치라, 여러 파일이 `order` 를 적으면 뒤의 것이 앞의 것을 밀어낸다. 순서를 정하려면 `{flag}_nav_config.php` 의 트리에 `['class' => 'lessons']` 만 적는다.
- `parent`, `order`는 메뉴 항목 키가 아니라서 넣기 전에 빠진다. 그 밖의 키는 `builder_nav_menu_base`와 같다.
- `CACHING_MENU=true`면 메뉴가 파일 캐시(`menu_done`)·DB에 저장되므로, 메뉴를 바꾼 뒤에는 캐시를 지워야 반영된다.

## 5. 규칙

- **엔티티 단위로 한 형식만 쓴다.** 통합형 파일이 넣으려는 키(route, 엔티티 설정)가 분할형에 이미 있으면, 개발 환경(`ENVIRONMENT=development`)에서는 에러로 멈추고 그 밖에서는 error 로그를 남기고 통합형 파일을 건너뛴다. 섹션 일부만 나눠 쓰는 것은 허용하지 않는다.
- 메뉴 트리에서 클래스를 참조하는 것(`['class' => 'projects']`)은 중복이 아니다.
- 최상위 키는 `route`, `nav`, `form`, `list`, `filter`, `view`, `excel`, `tabs`, `public`, `methods`, `model`만 쓴다. 다른 키가 있으면 에러.
- 파일 이름이 클래스 이름이다(`projects.php` → `projects`).

## 6. 확인 명령

DB 연결이 되는 환경에서 실행한다.

```bash
php index.php module/cli resource_dump admin projects
```

리소스가 어느 형식에 있는지(`split`/`merged`), route 메서드별로 form·list·filter·view·excel·tabs를 어떤 키로 읽는지, API가 읽는 키, 메뉴 항목을 출력한다.

```bash
php index.php module/cli resource_check admin
```

플랫폼의 모든 엔티티 설정(분할형·통합형)을 schema 로 검사한다(v4 2단계, 빌더-131). 줄마다 `error`·`warning`, 마지막 줄 `OK|FAIL: n errors, m warnings`. **error 가 있으면 종료 코드 1**, warning 만 있으면 0. 읽다가 오류가 나는 통합형 파일(문법 오류·예외)은 그 파일만 알리고 나머지를 계속 검사한다. 없는 플랫폼 이름(`controllers/{flag}`·`config/extra/{flag}` 폴더가 없음)도 종료 코드 1이다.

| 보는 것 | 무엇으로 | 수준 |
|---|---|---|
| `route_config`(route·methods), `{flag}_nav_menu`, `form_*`·`list_*`·`filter_*`·`view_*`·`tabs_*`·`excel_*`·`public_*_config` 의 **모르는 키·타입·enum** | 칸은 컴포넌트 schema `components/field._base.php`, 나머지는 `config/extra/builder/schemas/{route,nav,form,list,filter,view,tabs,excel,public}.php` | error |
| **구조 값** — 뷰·경로 이름(type·subtype·group 뷰·list_type), 함수 이름(`render.callback`·`onclick.kind`·`onchange`·`change_after.callback`·option `method`·`script`·`perform`·버튼 `action`), 태그 이름(`help_block.tag`), HTML 속성 이름(`on*` 이벤트 속성은 거부) | schema 의 `pattern`·`enum` (`structure: true`) | error |
| **서버와 화면이 부르는 이름, 읽는 표, 부르거나 여는 주소** — 칸의 `rules`, 선택지의 `method`·`table`·`model`·`params`·`url`, `perform`, 화면 JS 함수와 그 `params`, 공개 데이터의 모델, `readApi`, 링크, HTML 이 되는 글자 | 허용 목록과 모양 (6-1) | 부를 것이 없는 규칙 이름(오타)은 error, 나머지는 warning. `resource_apply` 는 모두 거부 |
| 없는 설정·필드 참조 — `formConfig`·`filterConfig`·`viewConfig`·`tabsConfig`·`resourceConfig` 가 가리키는 설정, `baseMethod`, `show_if_field`·`matches[x]`, 칸의 `tab`(탭 정의가 있을 때), 메뉴의 `class`·`method` | 같은 플랫폼 설정 | error (`allows` 에 없는 메서드는 warning) |
| 예전 칸 mode `add`·`edit` (`required_mod[…]`·`view_mod`) | `field._base` `definitions.mode.legacy` | warning — 로더가 `create`·`update` 로 바꿔 넣으므로 동작은 같다 |
| 메서드의 `access`(web): 모르는 값·빈 목록 / 관리자 설정에 적음 | schema, `ACCESS_PLATFORMS` | error |
| 메서드의 `seo`(web): 모르는 키, 이미지 주소 형식 / 관리자 설정에 적음 | 같음 | error |
| web 메서드에 `access` 없음(회원만 열 수 있음), 예전 `allowNoLogin` 으로 열림 | 같음 | warning |
| 자동 생성 키(`id`·`name`·`view`·`options`, `form_attributes.form_field`·`group_*`)를 설정에 씀 | schema `generated` | warning |
| 화면 블록(메서드 `widgets`): 겹치는 id, id 모양, 등록 안 된 컴포넌트, `colspan`, 모르는 `settings`, 없는 리소스·메서드, 빈 화면인데 `resource` 없음, 레코드 없는 상세, 목록과 검색 폼의 연결. 모달 버튼(`block.modal-trigger`)·레코드 고르기 칸(`picker`)이 가리키는 화면·블록이 없거나 고를 수 없는 블록일 때, 로그 목록(`block.log-list`)이 `type: log` 가 아닌 메서드를 가리킬 때, 댓글(`block.comments`·`isComments`)이 `article_id` 가 아닌 리소스인데 `commentApi` 가 없을 때, 달력·차트·통계 카드(`block.calendar`·`block.chart`·`block.stat`)의 키 관계가 틀리거나 보일 수 없는 칸(비밀번호 등)을 가리킬 때, 엑셀 가져오기(`block.excel-import`)가 엑셀 메서드가 없는 리소스나 엑셀이 아닌 메서드를 가리킬 때 | 컴포넌트 props, 같은 화면의 다른 블록 ([components.md](components.md) 7-1) | error |
| 구역(메서드 `sections`): 겹치는 id, 정해진 이름이 아닌 `width`·`background`·`space`, 블록의 `section` 이 가리키는 구역이 없음, `colspan`·`hide` 의 폭 이름. 이 플랫폼에서 쓸 수 없는 블록(정의의 `platforms`), `kind`·`render.view`·뷰 파일이 없는 정의 | 같은 화면의 `sections`, 컴포넌트 정의 ([components.md](components.md) 7-12·7-13) | error |
| 블록 정의의 `controls`(편집 화면의 입력): 모르는 키, 없는 prop 을 가리킴, 두 묶음에 적음, 조건이 있는 칸을 가리키는 `show_if`, 글이 아닌 칸의 `inputs`, 그대로 저장할 수 없는 `sample` | `schemas/controls.php`, 그 블록의 props ([v6-visual-builder.md](v6-visual-builder.md) 3-7) | error |
| 공개 데이터(`public_*_config`, 9장): 비밀번호·토큰·전화·이메일 이름의 칸, `fields` 밖의 `search`·`sort` 칸, 없는 모델, 모델·표에 없는 칸(DB 가 있을 때만), web 이 아닌 플랫폼·`methods` 안에 적음 | `Public_reader` 와 같은 규칙 | error |
| 공개 데이터의 `where` 가 비었거나 `del_yn`·`use_yn` 뿐 | 이 두 칸은 적지 않아도 걸러진다 | warning |
| `widgets` 없는 `sections` / 모든 폭에서 숨긴 구역·블록 | | warning |
| 화면 블록에 id 없음 / 어느 목록도 가리키지 않는 검색 폼 / 달력·차트·통계 카드의 칸이 그 리소스의 form·list·view 설정에 없음 | id 가 없으면 로더가 위치 id(`list-1`)를 붙인다 | warning |
| 통합형 파일: 최상위 키, 분할형과 중복, `model`·`nav`(`parent`·`order`) | `Resource_loader::MERGED_KEYS`, schema `merged_nav` | error |
| route 에 컨트롤러 파일(`controllers/{flag}/{Class}.php`)이 없음 | 파일 | warning — 계획된 엔티티를 설정에 먼저 적어 둘 수 있다(사용자 결정) |
| 엔티티 설정의 `field` 가 모델 테이블에 없음 | 통합형 `model`, 없으면 API 컨트롤러의 `validateModel('Model_…')` 모델과 외래 키 테이블의 컬럼(DB) | warning — 조인·화면 전용 칸이 있으므로. 확인 칸(`matches[…]`)·필터 `like`·`date` 는 보지 않음. DB 가 없으면 건너뜀 |

```bash
php index.php module/cli resource_check admin json > check.json
```

같은 결과를 JSON 으로 낸다. 차례와 종료 코드의 뜻은 글 출력과 같다.

```jsonc
{"format": 1, "platform": "admin", "errors": 0, "warnings": 10,
 "issues": [{"level": "warning", "config": "form_boards_config", "path": "[4].field", "message": "'read_access' is not a column of Model_Board"}]}
```

- 허용 목록(6-1)에 없는 이름에는 `"unlisted": true` 가 더 있다.
- 표준 출력에는 JSON 만 나온다. PHP 경고와 안내는 표준 오류로 나온다. 검사하지 못하면 표준 출력이 비고 종료 코드가 0 이 아니다. error 가 있을 때도 1 이므로 JSON 이 읽히는지로 가른다. DB 에 연결할 수 없으면 명령이 시작하기 전에 멈추고, 그 오류 글은 표준 출력에 나온다.
- 메시지에 든 `.env`(환경 변수)의 값은 `***` 로, 이 컴퓨터의 경로는 저장소에서 본 경로로 바꾼다. 8자보다 짧은 값은 이름에 `PASS`·`SECRET`·`TOKEN`·`KEY` 가 있을 때만(4자부터) 바꾼다. 글 출력은 바꾸지 않는다.

- 검사는 로더가 값을 고치기 **전**의 설정을 본다. 화면·API 는 `BuilderCommonTrait::loadConfigs()` 끝에서 `Resource_loader::normalizeConfigs()` 가 고친 값을 쓴다(예전 mode → 새 mode, id 없는 widget → 위치 id). **PHP 설정 파일은 고쳐 쓰지 않는다.**
- **개발 환경 화면 경고**: `ENVIRONMENT=development` 이면 화면마다 그 화면이 읽는 route·엔티티 설정을 검사해 내용 위에 알림으로 보여 준다(`MY_Builder_WEB::checkScreenConfig()`, 뷰 `layout/config_issues.php`, 20개까지). 운영·시험 환경에서는 검사하지 않는다. 화면은 고친 뒤의 값을 보므로 예전 mode 경고는 이 명령에서만 나온다. 허용 목록 밖의 값(6-1장)의 warning 도 이 명령에서만 나온다 — 개발자가 적은 것은 그대로 동작하고, `resource_apply` 에만 문제다.
- 검사기는 `libraries/Resource_checker.php`(CI 에 기대지 않음 — 단위 시험 `ResourceCheckerTest`가 설정 배열만 넣어 부름). 쓰이지 않는 빌더 키(문서의 "미구현")도 schema 에 **알려진 키**로 적혀 있다 — 지우지 않는 확장 지점이다. 새 키를 코드에 더하면 schema 에도 더한다(아니면 이 명령이 "unknown key").
- 템플릿 자체 설정은 통과해야 한다(통합 시험 `ResourceCheckCliTest`).

### 6-1. 부르는 이름과 읽는 표, 주소의 허용 목록

설정에는 서버와 화면이 그대로 부르는 이름, SQL 에 그대로 들어가는 이름, 화면이 요청을 보내는 주소가 있다. 바깥에서 만든 JSON 이 아무 함수나 부르거나, 회원·토큰·주문 표를 읽거나, 화면을 여는 사람의 권한으로 저장하지 못하게 쓸 수 있는 값을 정해 둔다(빌더-264·270·281).

**서버가 부르는 이름**

| 자리 | 부르는 곳 | 목록 | 템플릿의 이름 |
|---|---|---|---|
| 칸의 `rules` | CI `Form_validation::_execute()`. 모르는 규칙과 같은 이름의 PHP 함수가 있으면 **요청 값을 넣어** 부른다. `callback_x` 는 컨트롤러의 `x()` | `rules` | CI·`MY_Form_validation` 의 규칙, `trim`, 화면 JS 에만 있는 파일 칸 규칙 둘 |
| `option_type: custom` 의 `option_data.method`·`params` | `getOptions()` 의 `call_user_func_array` | `functions` | `get_lang_options` |
| `option_type: model` 의 `method`·`params` | `getOptions()`. 모델의 메서드 | `model_methods` | `getList`·`getBigCfgList`·`getBigCodeList`·`getParentList` |
| `option_type: method` 의 `method`·`params` | `getOptions()`. 컨트롤러의 메서드(`protected` 도) | `controller_methods` | `getClassList` |
| 메서드 설정의 `properties.perform` | `MY_Builder_WEB::_remap()` | `controller_methods` | `logoutUser` |

- 템플릿의 이름은 `Resource_checker::CALLABLES` 에 있다. `config/extra/regexp_config.php` 에 더한 정규식 규칙은 따로 적지 않아도 된다(PHP 함수와 이름이 같으면 안 된다).
- 함수·메서드 이름은 PHP 처럼 대소문자를 가리지 않는다. 규칙 이름과 화면 JS 의 함수·`onclick.kind` 는 가린다. `\이름`, `클래스::메서드`, 배열, 닫힘 함수, 줄바꿈이 든 규칙은 모양 검사에서 error 다.

**읽는 표와 모델**

| 자리 | 읽는 곳 | 목록 | 템플릿의 이름 |
|---|---|---|---|
| `option_type: db` 의 `table` | `getOptions()` | `tables` | `program`(견본 설정) |
| `option_type: model` 의 `model`, 레코드 고르기 칸의 `picker.model` | `getOptions()`, `isPickable()` | `models` | `Model_Board`·`Category`·`Company`·`Partner`·`Sys_Code`·`User`, `Model_Sys_Cfg::getBigCfgList`, `Model_Menu::getParentList` |
| 위와 같은 자리를 사용자 페이지(web)에 적은 것 | 같음 | `web_models` | 모든 플랫폼이 함께 읽는 builder 설정이 쓰는 것만 |
| 공개 데이터의 `model`·`access.model`·`files.model` | `Public_reader` | `public_models` | `Model_Article`·`Article_Attachment`·`Board`·`Category`·`Product` |
| 규칙 `is_unique`·`edit_unique`·`check_conditions`·`required_if_empty_data`·`required_if_empty_file`·`max_files` 의 인자 | `MY_Form_validation` | `rule_columns`(`표.칸`) | `user.id`·`user.email`·`category.category_icon` |

- `모델` 은 그 모델 전부, `모델::메서드` 는 그 메서드로 읽을 때만, `모델::메서드@설정 이름` 은 그 설정에서만 맞는다. 설정 값이 든 `sys_cfg` 를 `getList` 로 읽지 못하게 하려는 것이다. 고르기 칸은 `모델` 만 본다.
- web 의 선택지에는 공개 데이터의 조건(`where`·`access`)이 붙지 않는다. 그래서 `public_models` 에 있는 모델도 선택지에는 따로 적어야 한다.

**SQL 이 되는 값**: 선택지의 값은 이스케이프되지만 칸 이름은 괄호나 따옴표가 있으면 그대로 SQL 이 된다. 목록으로 정할 수 없으므로 모양을 본다. 이름을 더해 푸는 길은 없고, 필요하면 함수나 모델 메서드로 만들어 `functions`·`model_methods` 에 적는다.
- `params` 의 `where`·`whereIn`·`whereNot`·`like`·`orderBy`·`groupBy`, `db`·`code` 의 `params`, `render`·`option_data.select` 의 `id`·`text`·`add`·`extra`: `칸` 이나 `표.칸` 만 된다. 조건의 칸 뒤에는 `=`·`!=`·`<>`·`<`·`<=`·`>`·`>=` 를 붙일 수 있다. 글자로 적은 조건(`'a = 1'`)은 안 된다.
- 비밀번호·토큰·전화·이메일 이름의 칸(9장과 같은 기준)은 안 된다.
- `params` 의 `join`·`period`·`filter`·`orLike` 는 안 된다.

**화면이 부르는 함수**: 화면 JS 는 `window[이름]` 을 부른다. 모양만 보면 `eval`·`fetch`·`open` 도 불린다.

| 자리 | 목록 |
|---|---|
| 목록의 `render.callback`, 선택지의 `render.callback`·`onload`·`onchange`, `option_type: script` 의 `method`(또는 `function`), `change_after`, 버튼 `action` | `screen_functions` |
| 목록의 `onchange` | `onchange_functions`(`afterSelectColumnChange`·`afterCheckboxColumnChange`) 또는 `screen_functions`. 앞의 둘은 부르면 바로 저장하므로 다른 자리에는 적지 못한다 |
| 목록의 `onclick.kind` | `onclick_kinds`(`view`·`popup`·`redirect`·`download`·`bs`) 또는 `screen_functions` |

- 템플릿의 이름은 `onChangeTrigger`·`onChangeTriggerSelect`·`onChangeTriggerAPIParams`, `renderMenuAuthCheckbox`·`fillDefaultAuth`·`resetMenuAuthDB`, `approveSignup`, 견본 설정의 `articleListRender` 다.
- 칸의 `attributes` 에 `data-option-*`·`data-change-after`·`data-onchange`·`data-cell-click` 을 직접 적는 것도 안 된다. 빌더가 위의 자리에서 만드는 속성이라, 적으면 이름이 목록을 지나지 않는다.
- 이름을 설정에 적지 않고 부르는 화면별 함수(`renderColumn{칸}`, `after{그룹}RepeaterShow`, `applyFrmValues{그룹}`)는 앞부분이 정해져 있어 보지 않는다.

**화면이 부르거나 여는 주소**: 목록이 아니라 모양으로 본다. `readApi` 만 이름을 더할 수 있다.

| 자리 | 언제 | 받는 것 |
|---|---|---|
| `option_type: api` 의 `url`·`method` | 폼을 열 때 | `api/{클래스}`, `api/{클래스}/options`(앞의 `/` 는 있어도 된다). 비우면 화면 API 의 `/options`. `method` 는 `get` 만 |
| 화면 함수에 넘기는 `params` 의 `add_uri` — `change_after`·`onload`·`onchange`·`render`·`script`·`onclick`·버튼 | 폼을 열거나 값을 바꿀 때 | 위와 같다 |
| 같은 `params` 의 `url` | 같음 | `/{플랫폼}/api/…`, `/api/…` 로 시작하는 같은 모양 |
| `readApi` | 상세를 열 때 PUT | `read_apis` 목록. 템플릿은 `articleRead` |
| 블록의 `api` | 블록을 열 때 GET, 저장할 때 POST·PUT·DELETE | API 이름 하나. `/` 가 있으면 `menuList/caching`·`userApprovals/approve` 같은 다른 함수가 된다 |
| 메뉴의 `attr.href`, `onclick` 의 `attrs.href`, `sample_file` | 누를 때 | `url_ref` 의 `link` 와 같다. `/` 없이 시작하는 사이트 안 경로도 된다. `javascript:`·`//호스트` 는 안 된다 |
| 칸의 `attributes` | 누를 때 | `data-action`·`data-href`·`formaction`·`action`·`formmethod`·`href`·`src`·`srcset`·`srcdoc`·`ping`·`poster`·`background` 는 안 된다 |

- 다른 API 함수가 필요하면 그 API 의 `options_get()` 을 만들거나, 화면 함수(`option_type: script`)로 부르고 `screen_functions` 에 적는다.
- `change_after` 안의 글자에 `'` 를 쓰지 않는다. 화면 JS 가 `'` 를 `"` 로 바꿔 읽어 다른 함수 이름이나 주소가 될 수 있다.
- **HTML 이 되는 글자**: 폼·목록·검색·상세 설정의 글자(`label`·`form_text`·`errors`·`attributes` 의 값 등)와 버튼의 `text` 는 이스케이프 없이 그려진다. 태그를 적으면 `data-option-*` 가 붙은 칸을 만들어 위의 검사를 피할 수 있다. 그래서 속성 없는 꾸밈 태그(`br`·`b`·`strong`·`em`·`i`·`u`·`small`·`p`·`span`·`ul`·`ol`·`li`)만 받는다. `form_text`·버튼의 `text`·`form_attributes` 밖에서는 `"` 도 안 된다. 링크가 든 도움말은 언어 파일에 두고 `lang:` 이름으로 적는다. 언어 파일은 JSON 으로 바꿀 수 없다.
- 폼은 그 리소스(`resource`)나 블록의 `api` 로 보낸다. 어느 리소스의 폼을 만드는지는 막지 않으므로 dry run 에서 `resource`·`api`·`commentApi` 를 본다. 권한은 그 API 가 다시 본다.

**이름 더하기**: `config/extra/custom_callables.php` 에 적는다. 이 파일은 검사기가 직접 읽는다. JSON 으로는 바꿀 수 없다.

```php
return [
    'rules' => ['zip_code', 'callback_checkName'],
    'functions' => ['get_shop_options'],
    'model_methods' => [],
    'controller_methods' => [],
    'tables' => [],
    'models' => ['Model_Project'],
    'web_models' => [],
    'public_models' => ['Model_Notice'],
    'rule_columns' => ['project.code'],
    'read_apis' => ['noticeRead'],
    'screen_functions' => ['renderProjectStatus'],
];
```

적은 이름은 바깥에서 만든 JSON 도 **인자를 정해** 부르거나 읽을 수 있다. 파일·명령·메일·저장을 하는 함수와 개인 정보·토큰·결제의 표는 적지 않는다. 예전 파일에 없는 목록은 빈 것으로 본다.

**수준**
- `resource_check`: 개발자가 적은 이름은 지금도 동작하므로 warning 이다. 부를 것이 없는 규칙 이름(`requird`, 빈 이름, `isset`)은 칸에 값을 채우면 늘 거부되므로 error 다. 화면 JS 에만 있는 규칙을 프로젝트가 더했다면 `rules` 에 적어야 error 가 없어진다.
- `resource_apply`·`page_apply`: 목록에 없으면 거부하고 파일을 쓰지 않는다. 리소스 전체의 JSON 은 파일에 있던 이름도 거부한다. 이름이 그대로여도 `params` 가 바뀔 수 있기 때문이다. 화면 하나의 JSON 은 `rules`·`option_data` 를 바꿀 수 없으므로 파일에 있던 warning 에는 막히지 않는다. 블록의 버튼 `action` 은 바꿀 수 있고, 새 이름이면 거부한다.
- 화면과 API 가 실행될 때는 막지 않는다. 설정은 파일에서만 오고, 요청·초안(12장)·덮어쓰기 층(8장)의 값은 이 자리에 닿지 않는다.

**파생 프로젝트를 올릴 때**: 두 플랫폼을 검사해 아래의 줄을 본다. `is not in the allowed` 는 맞는 이름이면 위 파일에 더하고, 오타면 고친다. 나머지는 SQL 이나 HTML 이 되는 값, 받지 않는 주소, 빌더가 만드는 속성이다. 화면은 그대로 동작하지만 그 리소스에는 `resource_apply` 를 쓸 수 없다.

```bash
php index.php module/cli resource_check admin | grep -E 'not in the allowed|not allowed in params|plain column|secret data|becomes (SQL|HTML)|must name a table|written by the builder|not allowed (as a|- it)|only get|must not contain|one API name'
```

```bash
php index.php module/cli resource_check web | grep -E 'not in the allowed|not allowed in params|plain column|secret data|becomes (SQL|HTML)|must name a table|written by the builder|not allowed (as a|- it)|only get|must not contain|one API name'
```

## 7. 형식 변환 명령

엔티티 하나를 한 형식에서 다른 형식으로 옮긴다. 마지막 인자에 `apply`가 없으면 바꿀 내용만 출력한다(dry run).

```bash
php index.php module/cli resource_to_merged admin administrators
```

```bash
php index.php module/cli resource_to_merged admin administrators apply
```

**분할형 → 통합형 (`resource_to_merged`)**
- 실행 중인 설정 값으로 `route`, `form`·`list`·`filter`·`view`·`excel`, 메서드별 설정(`{종류}_{클래스}_{메서드}_config`)을 모아 `resources/{클래스}.php`를 만든다.
- 분할형 파일(`config/extra/{flag}/*_config.php`)에서 해당 `$config['키'] = …;` 문장과 `route_config` 안의 클래스 항목을 지운다. PHP 토큰 단위로 찾으므로 다른 엔티티와 주석·들여쓰기는 그대로다.
- 설정이 `builder/builder_*_config.php`(기본값 파일)에 있거나 찾을 수 없는 형태면 아무것도 바꾸지 않고 멈춘다.
- 메뉴 트리는 옮기지 않는다(트리 값이 우선하므로 화면은 같다).

**통합형 → 분할형 (`resource_to_split`)**

```bash
php index.php module/cli resource_to_split admin administrators apply
```

- 통합형 섹션을 `{flag}_{종류}_config.php` 끝에 설정 문장(`$config['route_config']['{클래스}'] = …;`, `$config['form_{클래스}_config'] = …;`)으로 붙인다. 종류 파일이 없으면 만든다. `tabs` 는 `{flag}_form_config.php` 에 붙인다.
- 붙인 문장 위에 `// {클래스}: resource_to_split 로 통합형에서 옮김` 주석을 단다. 다시 통합형으로 옮길 때 이 주석도 함께 지운다.
- `nav`는 분할형에 자리가 없으므로 통합형 파일에 `nav`(와 `model`)만 남긴다. 둘 다 없으면 통합형 파일을 지운다.
- 이미 같은 키가 분할형에 있으면 멈춘다.

**안전장치**
- 쓴 파일마다 `php -l`로 문법을 확인하고, 하나라도 실패하면 이번에 바꾼 파일을 모두 원래대로 되돌린다.
- 변환 결과는 git diff로 확인한 뒤 커밋한다.

## 8. 덮어쓰기 층

v6 의 "개발자 화면은 파일(git), 고객사가 고친 것은 DB 에 따로 저장해 파일 위에 덮는다"를 위한 **읽는 자리**다(v4 8단계, 빌더-180). 시각 빌더의 고객사 단계(`.env` 의 `PAGE_EDITOR=publish`)가 사용자 페이지에 쓴다(빌더-290, [v6-visual-builder.md](v6-visual-builder.md) 3-6·9장 V9). 켜지 않으면 아무것도 덮지 않는다. 사용 순서는 [page-editor-guide.md](page-editor-guide.md).

- **게시한 값**: `BuilderWebDraftTrait::applyPublished()` 가 연 화면의 마지막 게시 한 행(`tbl_page_publish`)만 읽어 `Page_publish` 를 공급자로 `applyOverrides()` 를 부른다. 표가 없거나 읽을 수 없으면 파일 값으로 그린다. 그래서 다른 화면의 블록을 가리키는 설정은 파일 값을 본다.

- **자리**: `BuilderCommonTrait::loadConfigs()` 끝의 `Resource_loader::applyOverrides()`. 플랫폼 전체를 요청마다 덮는 프로젝트의 자리이고, 게시한 값과는 따로다. 컨트롤러의 `resourceOverrideProvider()` 가 `Resource_override_provider`(메서드 하나)를 돌려주면 켜진다. 기본은 `null`.
- **모양**: `overrides($flag)` 는 `[클래스 => [메서드 => [widget id => [settings 키 => 값]]]]`. 요청마다 한 번 부른다. 예: `['dashboard' => ['view' => ['r4m8t2q' => ['title' => '새 글', 'limit' => 10]]]]`.
- **찾기**: 메서드 설정에 `widgets` 를 적은 화면만 된다. 메서드는 `index` 가 아니라 `methods` 의 이름으로 적는다. 위치 id(`list-1`)는 순서가 바뀌면 다른 블록을 가리키므로, 덮을 블록에는 파일에 `id` 를 적어 둔다.
- **바꿀 수 있는 키**: 컴포넌트 props 에 `overridable` 로 적힌 것만 — `title`·`label`·`layout`(모달 버튼)·`limit`·`paging`·`isRowNumber`·`display`·`interval`, 정적 블록의 글과 모양(`html`·`text`·`alt`·`level`·`align`·`style`·`card`·`columns`·`ratio`), 이미지와 링크(`src`·`width`·`height`·`url`·`link`·`new_tab`), 직접 적은 카드(`items`, 목록 전체가 값 하나). 구조 값과 다른 설정을 가리키는 값(`resource`·`api`·`method`·`config` 등)은 `overridable` 을 적어도 막힌다. 이름이 `ref` 로 끝나는 검사 가운데 `url_ref`(주소의 모양)만 예외다. 목록은 항목의 모든 칸이 단순 값일 때만 열린다. 위젯 추가·삭제·순서와 `colspan` 은 다루지 않는다.
- **잠금**: 블록에 `lock: true` 를 적으면 그 블록에는 아무것도 덮지 않는다. 덮을 값은 지우지 않으므로 `lock` 을 빼면 다시 덮인다.
- **검사**: 값은 props schema 를 통과해야 한다. 꼭 있어야 하는 주소(버튼 `url`, 이미지 `src`)는 파일과 달리 빈 글자도 틀린 값이다(블록이 사라진다). 막힌 키·틀린 값은 **그 키만** 버리고, 값 하나씩은 맞아도 합쳤을 때 블록이 틀리게 되면(링크가 있는 이미지의 빈 설명) 그 블록에 덮을 것을 모두 버린다. 없는 화면·widget id 는 통째로 무시한다. 모두 error 로그(`Resource override skipped - …`)를 남기고 파일 값으로 그린다.
- `resource_check`·`resource_dump`·`resource_export`·형식 변환 명령은 파일 값만 본다.
- 파일 원본과 부딪히면 덮은 값이 이긴다. 되돌리기는 옛 게시를 새 행으로 더한다([v6-visual-builder.md](v6-visual-builder.md) 3-4·3-6).

## 9. 공개 데이터 (`public`, web 만)

사용자 페이지에 보여 줄 행과 칸. **적은 것만 나가고, 섹션이 없으면 그 리소스는 공개되지 않는다.** 분할형은 `config/extra/web/web_public_config.php` 의 `$config['public_{이름}_config']`.

```php
// config/extra/web/resources/articles.php
'public' => [
    'model'  => 'Model_Article',
    'where'  => ['open_yn' => 'Y', 'board_id' => [3, 5]],   // 요청으로 바꿀 수 없다. 목록은 IN
    'access' => ['model' => 'Model_Board', 'key' => 'board_id', 'column' => 'read_access'],   // 없어도 된다. 아래
    'files'  => ['model' => 'Model_Article_Attachment', 'key' => 'article_id'],               // 없어도 된다. 아래
    'fields' => ['article_id', 'subject', 'thumbnail', 'created_dt'],
    'sort'   => ['created_dt' => 'desc', 'title' => ['subject' => 'asc']],   // 첫 줄이 기본. 요청은 이름만 고른다(?sort=title)
    'search' => ['subject'],
    'limit'  => 20,                                          // 1~100, 없으면 20
],
```

읽는 길은 `Public_reader` 하나다. 이것을 여는 JSON API 는 없다. 화면에 보이는 것은 블록으로 한다([components.md](components.md) 7-17). PHP 에서 직접 부를 때는 이렇게 쓴다.

```php
$this->load->library('public_reader', null, 'publicReader');
$list = $this->publicReader->getList('articles', $this->input->get() ?: []);   // rows, total, page, pages, limit, search, sort
$row  = $this->publicReader->getRecord('articles', $id);                        // 없거나 닫힌 행이면 null → show_404()
$keys = $this->publicReader->getKeys('articles', 100);                          // 공개 행의 키만, 큰 키부터. 사이트맵이 쓴다(components.md 7-18)
```

- 요청에서 읽는 것은 `page`·`search`·`sort` 뿐이다. 틀린 값은 1쪽·검색 없음·기본 정렬로 읽는다. 셋째 인자로 줄 수를 줄일 수 있고 `limit` 을 넘지 못한다.
- `del_yn`·`use_yn` 이 있는 모델은 삭제·미사용 행이 늘 빠진다. 그 밖의 조건은 모두 `where` 에 적는다. **모델의 조회 함수·조인·훅은 쓰지 않으므로 거기서 더하던 조건도 붙지 않는다.**
- **`access`**: 그 칸의 값이 `public` 인 행은 누구나, `member` 인 행은 로그인한 회원만 읽는다. 그 밖의 값(`none`, 빈 값)은 닫힌 것이다. `model`·`key` 를 적으면 다른 표의 칸을 본다(글 → 게시판). 그 행이 없거나 지워졌어도 닫힌다. 회원 행은 `setMember(true)` 를 부른 때만 나온다: 화면은 `web/Common` 이 부르고 사이트맵은 부르지 않는다. PHP 에서 직접 부르는 코드는 스스로 불러야 한다.
- **`has`**: `['resource' => 'products', 'key' => 'category_id']` 처럼 적으면 그 리소스의 **공개 행이 하나라도 딸린** 행만 나온다(판매 중인 상품이 있는 분류). 딸린 행의 조건은 그 리소스의 `public` 을 그대로(그쪽의 `has` 까지) 쓴다. 그 리소스가 닫혀 있거나 서로를 가리키면 여기도 닫힌다.
- **`files`**: 행에 달린 파일의 연결 표(`key` 는 행의 번호, `file_id` 는 파일). `getFiles(리소스, 키)` 는 번호와 이름만, `getFile(리소스, 키, 파일)` 은 그 행이 지금 공개이고 그 파일이 거기 달려 있을 때만 저장 위치를 준다(서버가 읽는 데만 쓴다).
- 조건은 `getConditions()` 한 곳이 만들고 목록·검색·쪽 수·상세·파일·사이트맵이 함께 쓴다. 화면 함수에서 따로 거르지 않는다.
- `search`·`sort` 는 `fields` 의 칸만 쓴다. 보이지 않는 칸을 검색하게 두면 결과가 있고 없음으로 그 값을 한 글자씩 알아낼 수 있다.
- 모델 `fileList` 의 칸은 파일 번호 대신 주소로 나간다. 비공개 파일은 `''`.
- 값은 이스케이프·정화하지 않은 원문이다.
- 섹션이 틀리면 일부만 읽지 않고 리소스 전체를 닫는다(error 로그 `public_{이름}_config is closed - …`). DB 조회가 실패하면 없는 것으로 답하지 않고 500 이다. 단, 모델의 **표가 아예 없으면**(그 기능의 migration 을 하지 않은 프로젝트) 그 리소스만 닫힌다. `resource_check web` 은 이것을 warning 으로 알린다.

## 10. JSON 으로 내보내기

```bash
php index.php module/cli resource_export web home > home.json
```

```bash
php index.php module/cli resource_export web home index > home.index.json
```

첫째는 리소스 전체, 둘째는 화면 하나다. 파일을 바꾸지 않는다. 표준 출력에는 JSON 만 나온다. 값이 적힌 파일과 줄, 오류, PHP 경고는 표준 오류로 나온다. 내보내지 못하면 표준 출력은 비고 **종료 코드 1**.

```jsonc
// 리소스 전체. resource 는 통합형 파일(2장)이 돌려주는 배열과 같은 모양
{"format": 1, "platform": "web", "class": "home", "base_hash": "7343…", "resource": {"route": {…}, "form": […]}}

// 화면 하나. 파일에 없는 키는 빈 값
{"format": 1, "platform": "web", "class": "home", "method": "index", "base_hash": "a0d7…",
 "screen": {"seo": {…}, "sections": […], "widgets": […]}}
```

```bash
php index.php module/cli resource_export web _site > web-site.json
```

셋째는 사이트 공통 모양이다: `{"format": 1, "platform": "web", "base_hash": "a95d…", "site": {"theme": {…}, "nav": {…}}}`. `theme` 은 `web_theme_config`(components.md 7-14), `nav` 는 `web_nav_config`(7-16)다. 계산하는 값이 든 설정은 빼고 표준 오류에 자리와 함께 알린다. 둘 다 그러면 멈춘다. `base_hash` 는 나간 값의 `Page_draft::hashValue()`.

```bash
php index.php module/cli resource_export admin _list > admin-list.json
php index.php module/cli resource_export admin _menu > admin-menu.json
```

넷째는 플랫폼의 리소스·화면·설정의 **이름**, 다섯째는 메뉴다. 읽기만 하는 자료라 `base_hash` 가 없고 `resource_apply` 는 받지 않는다.

```jsonc
{"format": 1, "platform": "admin", "resources": [
  {"class": "companies", "source": "split", "configs": [],
   "screens": [{"method": "list", "category": "list", "configs": ["list_company_config", "form_company_config"], "resources": []}]}, …]}

{"format": 1, "platform": "admin", "config": "admin_nav_menu", "menu": […], "tree": […]}
```

- `source` 는 `split`·`merged`. 리소스의 `configs` 는 자기 이름의 설정, 화면의 `configs` 는 화면이 찾는 차례대로 찾은 설정이다(빌더 기본값 포함). 화면의 `resources` 는 블록이 가리키는 다른 리소스이고, 그 설정은 그 리소스의 항목에서 본다. 컨트롤러가 코드에서 바로 읽는 설정은 나오지 않는다.
- `menu` 는 파일에 적힌 값 그대로다. `tree` 는 거기에 통합형의 `nav`(4장)를 넣은, 화면이 읽는 트리다. 운영 화면에서 바꾼 메뉴(DB)는 들어 있지 않다.
- web 의 `_menu` 는 `web_nav_config`(위 메뉴·바닥글)이고 `tree` 가 없다. 고쳐서 적용할 때는 `_site` 를 쓴다.

**나가는 값**
- 파일에 적힌 값 그대로다. 기본값 채우기, 예전 mode 바꾸기, 블록의 위치 id, 덮어쓰기 층(8장)이 들어가기 전이다.
- 분할형과 통합형의 JSON 은 글자까지 같다. 맨 위 키(`route`·`nav`·`form` …)와 `methods` 의 순서만 정해져 있고 그 안은 파일에 적힌 순서다.
- 메뉴 트리(`{flag}_nav_menu`)는 리소스의 값이 아니므로 나가지 않는다. `nav`·`model` 은 통합형 파일에 적었을 때만 있다.
- `resourceConfig`·`formConfig` 로 가리키는 다른 이름의 설정(`companies` 의 `form_company_config`)도 나가지 않는다. 형식 변환 명령과 같다. 그 이름과 쓰는 화면, 블록이 가리키는 다른 리소스를 표준 오류에 알린다: `linked: company (list_company_config, form_company_config) - used by list, not in this JSON`. 그 값은 알린 이름으로 내보낸다(`resource_export admin company`). 빌더 기본값에만 있는 설정은 내보낼 수 없다.
- 빌더 기본값 파일(`builder/`)에만 있는 설정과, `route` 에 없는 메서드의 분할형 설정은 빼고 표준 오류에 `not exported: …` 로 알린다.

**내보내지 않는 값**: 글자·숫자·`true`·`false`·`null`·배열로만 적힌 값이 아니면 멈춘다. 상수·함수·변수·연산(`'a'.'b'` 도)·닫힘 함수가 여기 든다. `.env` 값이 JSON 에 굳거나 새는 것을 막는다. 오류에는 값 없이 위치만 나온다.

```
ERROR: cannot export values that are not written in the file
  application/config/extra/web/resources/home.php:14: route.methods.index.seo has a computed value: getenv
```

- 보는 범위는 내보내는 값뿐이다. 다른 메서드에 계산하는 값이 있어도 그 화면은 나간다.
- 같은 설정이 두 번 적혔거나, `if` 안에 있거나, 뒤의 코드나 환경별 설정 파일이 바꾼 값도 멈춘다. 적힌 값과 실제로 읽은 값을 견준다.

**JSON 을 읽을 때**
- PHP 는 `json_decode($json, true)` 로 읽는다. 그러면 PHP 값과 글자·숫자·키 순서까지 같다(내보낼 때 다시 읽어 확인한다).
- PHP 의 빈 배열은 목록인지 객체인지 알 수 없다. 화면 하나의 JSON 은 빈 `seo`·`seo.bind`·`settings` 를 `{}` 로 쓴다. 나머지와 리소스 전체의 빈 배열은 모두 `[]` 다.
- 숫자 키(`[2 => '둘', 1 => '하나']`)는 `{"2": …, "1": …}` 로 나간다. JS 의 객체는 숫자 키를 작은 것부터 늘어놓으므로 순서가 바뀐다.

**`base_hash`**: 내보낼 때의 값의 SHA-256. 뒤에 파일이 바뀌었는지 본다. 계산은 `Page_draft` 한 곳이다: 화면은 `Page_draft::hash(메서드 설정)`, 리소스 전체는 `Page_draft::hashValue(resource)`.
1. 화면은 `seo`·`sections`·`widgets` 만 본다. 없는 키는 `[]`, id 없는 블록은 위치 id(`text-1`)를 넣는다. 로더가 정리하기 전이든 뒤든 같다. 리소스 전체는 이 단계가 없다.
2. 객체의 키를 바이트 순서로 정렬한다. 목록의 순서는 그대로 둔다. **키 순서만 바꾸면 해시가 같다.**
3. 공백 없는 JSON 으로 쓴다. 유니코드와 `/` 는 바꾸지 않는다. 빈 배열과 빈 객체는 모두 `[]`. 숫자 `1` 과 글자 `"1"` 은 다르다.

## 11. JSON 을 설정 파일에 적용하기

```bash
php index.php module/cli resource_apply web home < home.json
```

```bash
php index.php module/cli resource_apply web home apply < home.json
```

10장의 JSON(리소스 전체나 화면 하나)을 표준 입력으로 받는다. 첫째는 바꿀 내용만 출력하고(dry run), 둘째가 파일을 쓴다. 컨테이너에서는 `docker exec -i` 로 부른다. 명령에 적은 플랫폼·클래스가 JSON 과 다르면 멈춘다. 화면 이름은 JSON 의 `method` 다. 못 하면 **종료 코드 1**이고 파일은 그대로다. `ENVIRONMENT` 가 `production` 이면 dry run 도 거부한다.

**무엇이 바뀌나**
- 바뀐 값만 고친다. 나머지 키·주석·빈 줄은 바이트까지 그대로다. 내보낸 JSON 을 그대로 적용하면 파일을 쓰지 않는다.
- 이름 있는 배열은 바뀐 키만 고친다. 목록은 항목 수와 항목의 `id`·`field` 가 그대로면 바뀐 항목 안만 고친다. 블록을 넣고 빼고 옮기면 그 목록을 통째로 새로 적는다. 이때 사라지는 주석을 `comment lost : 파일:줄: …` 로 알린다.
- 화면 하나의 JSON 은 `seo`·`sections`·`widgets` 만 바꾼다. 초안 저장과 같은 정리를 지난다: 모르는 키는 거부, id 없는 블록에 id 를 줌, `block.text` 의 HTML 정화. 파일에 이미 있던 HTML 은 고치지 않는다.
- 리소스 전체의 HTML 은 받은 그대로 적는다. 화면을 그릴 때 정화한다.
- 파일에 없던 설정이 빈 값이면 적지 않는다. 파일에 있던 화면 키가 빈 값으로 오면 `[]` 로 적는다.
- JSON 에 없는 설정(맨 위 키와 `methods.{메서드}.{종류}`)은 지우지 않고 `not in the JSON - left as it is` 로 알린다. 받은 설정 **안**에서 빠진 키는 지운다. 예: `route` 를 보내며 `methods.edit` 를 빼면 그 화면이 지워진다.

**사이트 공통 모양** (`resource_apply web _site < web-site.json`, 편집기의 "사이트 모양"이 내려 주는 JSON)
- `web_theme_config.php` 와 `web_nav_config.php` 에서 바뀐 값만 고친다. `theme` 이나 `nav` 하나만 있는 JSON 도 받는다. `base_hash` 는 두 설정을 함께 본 값이다.
- 파일에 있는 토큰·칸이 JSON 에서 빠지면 거부한다. 링크 목록 안에서 링크를 빼는 것은 된다.
- 링크의 `access` 는 바꿀 수 없다. 파일에 있던 값이 붙은 링크를 옮기고 지우는 것만 된다.
- 바닥글 HTML 은 정화해 적고 달라지면 알린다. 흐린 글자색은 `new warning` 으로 알리기만 한다.
- 링크를 옮기면 그 자리의 값만 바뀐다. 링크 옆에 적은 주석은 원래 줄에 남으므로 git diff 에서 본다.

**없던 설정을 적는 자리**

| 형식 | 자리 |
|---|---|
| 화면의 키, 받은 설정 안의 키 | JSON 에서 바로 앞에 있는 키의 뒤. 화면의 세 키는 그 메서드 배열의 끝 |
| 통합형(파일이 있고 `route` 가 분할형에 없음) | `resources/{클래스}.php` 배열의 끝 |
| 분할형 | `{flag}_{종류}_config.php` 의 끝에 문장으로(7장과 같은 파일, 없으면 만든다). `nav`·`model` 은 자리가 없어 거부 |

**멈추는 때**
- `base_hash` 가 없거나 파일의 지금 해시와 다르다. 파일과 JSON 의 다른 곳을 보인다(내보낸 뒤 파일에서 바뀐 것과 JSON 에서 고친 것이 함께 나온다). 다시 내보내 고친다.
- 바꿀 곳에 계산하는 값이 있거나, 한 번만 적힌 배열이 아니거나, 다른 코드가 바꾼 값이다(10장과 같은 판정).
- 적용한 결과를 `resource_check` 의 schema 검사로 보아 이 리소스에 error 가 있거나 다른 설정에 새 error 가 생긴다. 전부터 있던 다른 리소스의 error 는 막지 않는다. DB 의 칸은 보지 않으므로 적용한 뒤 `resource_check` 를 돌린다.
- 검사 규칙, 서버와 화면이 부르는 함수, 읽는 표·모델의 이름이 허용 목록에 없거나, 선택지의 조건이 SQL 이 될 수 있는 값이거나, 화면이 부르거나 여는 주소를 받지 않는다(6-1).
- 심볼릭 링크 너머의 파일, 쓸 수 없는 파일, 소유자·권한을 지킬 수 없는 파일.

**같은 JSON 을 다시 적용하면** 파일이 이미 그 값이므로 `nothing to change`(종료 코드 0). 그 뒤 파일이 바뀌었으면 해시가 달라 멈춘다. id 없는 새 블록이 든 JSON 도 다시 적용하면 멈춘다(처음에 준 id 가 JSON 에 없다).

**접근이 달라질 때**: 리소스 전체의 JSON 이 화면을 여는 대상, 새 화면, 공개 데이터, 모델, 메뉴 권한 표시, 탭의 등급 제한(`user_cd`) 등을 바꾸면 dry run 과 apply 모두 맨 위에 `!! ACCESS : …` 로 알린다. 거부하지는 않는다. 접근을 정하는 것도 리소스 전체 JSON 의 쓰임이고, 운영에는 git 배포로만 나가므로 dry run 과 git diff 에서 사람이 본다. 화면 하나의 JSON 은 접근을 바꿀 수 없다.

**쓰는 순서**: 모든 파일을 같은 폴더의 임시 파일로 만들어 `php -l` 과 다시 읽은 값을 확인한 뒤 차례로 바꾼다. 하나라도 실패하면 모두 원래대로 돌린다. 바꾸는 도중에 프로세스가 강제로 죽으면 일부만 바뀌거나 `.resource_apply.*.php` 가 남을 수 있다. 이때는 git diff 로 본다.

해시는 키 순서를 보지 않는다. 내보낸 뒤 파일에서 선택지(`options`) 순서만 바뀐 것은 막지 못하고, dry run 에 `order changed` 로 나온다.

## 12. 편집기의 초안을 적용하기

```bash
php index.php module/cli page_apply 12
```

```bash
php index.php module/cli page_apply 12 apply
```

시각 빌더가 이 서버에 저장한 초안(`tbl_page_draft`)을 설정 파일에 적용한다. 번호는 편집기의 "적용"이 보여 준다. 화면 초안과 사이트 모양 초안을 모두 받는다. 첫째는 바꿀 내용과 복사할 이미지만 출력하고, 둘째가 쓴다. 컨테이너에서는 `docker exec` 로 부른다. 검사·`base_hash` 대조·쓰는 순서·종료 코드·운영 거부는 11장과 같다. 다른 서버의 초안은 JSON 을 받아 `resource_apply` 로 적용한다.

**이미지**: 올린 이미지는 git 에 없는 `public/uploads/pageImages/`(또는 S3)에 있다. `public/assets/web/img/pages/` 로 복사하고 설정에는 그 주소를 적는다. 설정과 함께 커밋한다.
- 보는 자리: `url_ref: image` 인 칸(목록 안 포함), `seo.image`(이 사이트의 전체 주소도), 로고, `block.text` 와 바닥글 HTML 의 `<img src>`. 올린 이미지가 아닌 주소는 그대로 둔다.
- 링크처럼 이미지 칸이 아닌 곳의 `/public/uploads/` 주소는 바꾸지 않고 알린다.
- 올릴 때의 검사(형식·크기·정리)를 다시 지난다. 이 서버에 없는 이미지, 읽을 수 없는 이미지가 하나라도 있으면 멈춘다.
- 이름은 저장소의 파일 이름이다. 내용이 같은 파일이 있으면 그것을 쓴다. 다른 파일이 그 이름이면 뒤에 내용의 해시를 붙인다. 있는 파일은 덮지 않는다.
- 원본은 지우지 않는다. 페이지에서 뺀 이미지의 복사본도 지우지 않으므로 필요하면 git 에서 지운다.

**적용한 뒤의 초안**: 그대로 남는다. 편집기는 "이 초안은 파일에 적용되었습니다"를 보이고, 이어 고치면 지금 파일에서 시작한 초안이 된다. 파일이 초안과 다르게 바뀌었으면 11장처럼 `base_hash` 로 멈춘다.

**함께 부르거나 도중에 죽으면**
- 파일마다 바꾸기 바로 앞에서 처음 읽은 내용인지 다시 본다. 그 사이 다른 사람이 고쳤으면 멈추고 자기가 쓴 것만 되돌린다. 자기가 쓴 뒤에 고쳐진 파일은 그대로 두고 원래 내용의 자리를 알린다.
- 설정 파일을 쓰는 명령(`resource_apply`·`page_apply`·`page_create`·`resource_create`·형식 변환)은 같은 컨테이너에서 한 번에 하나만 돈다. 다른 것이 돌고 있으면 10초까지 기다리다 종료 코드 1 로 끝난다. 편집기로 파일을 고치는 사람은 막지 못하므로 git diff 를 본다.
- 이미지를 먼저, 설정을 나중에 놓는다. 강제로 죽으면 쓰이지 않는 이미지나 `.resource_apply.*` 가 남을 수 있지만, 없는 이미지를 가리키는 페이지는 생기지 않는다. 다시 적용하면 남은 이미지를 쓴다.
- 새 파일의 소유자는 폴더의 소유자, 권한은 0644 다. 컨테이너의 root 로 불러도 호스트에서 고칠 수 있다. root 가 아니면 소유자를 바꾸지 못하고 부른 사람의 파일이 된다. `public/assets/web/img/pages/` 폴더가 없으면 멈춘다.

## 13. 새 사용자 페이지 만들기

```bash
php index.php module/cli page_create web services '회사 서비스'
```

`/services` 의 통합형 설정(`config/extra/web/resources/services.php`)과 빈 컨트롤러(`controllers/web/Services.php`)를 만든다. 있는 파일은 바꾸지 않으므로 dry run 은 없다. 못 만들면 까닭을 보이고 종료 코드 1이며 둘 다 남지 않는다. 운영에서는 거부한다.

- **시스템 관리자(`USR000`)만 열 수 있다.** 편집기(`/admin/pageEditor?class=services&method=index`)에서 바로 고치고 미리본다. 공개하려면 설정 파일의 `access` 를 `'public'` 으로 고친다. 메뉴에는 넣지 않는다.
- **제목**은 `seo.title` 과 첫 글 블록(h1)이 된다. 글자로만 쓰인다. 빈칸이 있으면 따옴표로 묶는다. 100자까지, `lang:` 으로 시작할 수 없다.
- **이름**은 영문 소문자로 시작하고 영문·숫자·`_` 만, 64자까지다. 다음은 거부한다(대소문자만 다른 것도).
  - 이미 있는 web 컨트롤러와 설정, PHP 예약어와 이미 있는 클래스, CodeIgniter 가 쓰는 이름(`index`·`default`)
  - `custom_routes.php` 때문에 web 으로 오지 않는 이름: `app`·`adm`·`admin`·`module`·`api` (`apply`·`administrators` 처럼 이것으로 시작하는 이름은 쓸 수 있다)
  - `.htaccess` 가 넘기지 않는 이름: `images`·`css`·`docs`·`js`·`system`·`public` 으로 시작하는 것, 프로젝트의 폴더 이름. `.htaccess` 를 고치면 `Page_creator` 의 목록도 고친다(시험이 견준다)
- 강제로 죽어 하나만 남으면 그 주소는 404 이고, 다시 부르면 이미 있다며 거부한다. 남은 파일을 지우고 다시 부른다.
- 화면을 지운 뒤 같은 이름으로 다시 만들면 예전 초안이 열릴 수 있다. 편집기에서 "초안 버리기"를 누른다.

## 14. 배포한 뒤 고객사 값 확인하기

```bash
php index.php module/cli page_overrides web
```

고객사 단계(`PAGE_EDITOR=publish`)에서 게시한 값 가운데 이번 배포로 원본이 바뀐 것을 화면·블록·칸·까닭으로 보인다. 판정은 편집기의 알림과 같다([v6-visual-builder.md](v6-visual-builder.md) 3-6·9장 V11). 읽기만 하고 운영에서도 돈다. 컨테이너에서는 `docker exec` 로, 운영은 웹과 같은 `CI_ENV`·`.env` 로 부른다.

**언제**: 코드와 migration 을 올린 바로 뒤, 배포마다. 웹 서버의 새 코드와 같은 폴더에서 부른다. 올리기 전에 알고 싶으면 운영 DB 를 복사한 검수 서버에서 새 코드로 부른다.

| 종료 코드 | 뜻 | 배포하는 사람이 할 일 |
|---|---|---|
| 0 | 확인할 것이 없음 | – |
| 2 | 있음. 방문자 화면은 그대로 열리므로 배포를 되돌릴 일은 아니다 | 고객사 담당자에게 "페이지 편집"을 열어 고르라고 알린다. `[position]` 은 다음 배포 전에 파일에 `id` 를 다시 적는다. `[closed]`·`[invalid]`·`[gone]` 이 뜻한 것이 아니면 파일이나 정의를 고친다 |
| 그 밖(1 등) | 확인하지 못함: 표가 없음, DB 에 연결하지 못함, 분할형과 겹쳐 읽지 않은 설정이 있음, 틀린 인자 | 없는 것으로 보지 않는다. 고치고 다시 부른다 |

```bash
php index.php module/cli page_overrides web || code=$?
case "${code:-0}" in 0) ;; 2) echo '고객사가 고를 값이 있습니다' ;; *) echo '게시한 값을 확인하지 못했습니다'; exit 1 ;; esac
```

- 고객사가 고르고 **게시**해야 0 이 된다.
- 설정에서 없어진 화면의 게시 값은 편집기로 열 수 없어 `note` 로만 알리고 세지 않는다. 화면 이름을 바꾼 배포라면 고객사 값이 따라가지 않았다는 뜻이다.
- `[unreadable]` 은 게시한 행을 읽을 수 없는 것이다. 방문자에게는 파일 값이 나온다. 편집기의 이력에서 앞의 것이나 처음 디자인으로 되돌린다.

## 15. 개발 문서의 표 채우기

```bash
php index.php module/cli doc_sync docs/spec/boards.md          # 달라지는 줄만 보인다. 다르면 종료 코드 1
php index.php module/cli doc_sync docs/spec/boards.md apply    # 채운다
```

문서의 `<!-- builder:종류 대상 -->` 와 `<!-- /builder -->` 사이를 지금 설정에서 만든 표로 바꾼다(`libraries/Doc_sync.php`). 방향은 설정 → 문서 하나이고 표를 읽어 설정을 만드는 길은 없다. 양식과 쓰는 순서는 [docs/spec/README.md](../spec/README.md).

| 자리 | 읽는 것 |
|---|---|
| `menu {플랫폼}` | 관리자는 `{플랫폼}_nav_menu` 와 통합형의 `nav`, web 은 `web_nav_config` |
| `screens {플랫폼}`, `screens {플랫폼}/{클래스}` | route 의 `methods` |
| `fields {플랫폼}/{클래스}` | 화면이 찾는 차례대로 찾은 form·list·filter·view. 다른 이름의 설정(`companies` → `company`)도 나온다. 화면마다 다른 폼을 쓰면 표가 나뉜다 |
| `public {클래스}` | web 의 `public`(9장) |

- **표시**는 한 줄에 그대로 적는다(앞뒤 글자·빈칸 없이). 코드 블록 안의 표시는 보기로 보고 지나친다. 짝이 맞지 않는 표시, 모르는 종류, 없는 리소스, 틀린 설정이 하나라도 있으면 줄 번호와 까닭을 모두 보이고 아무것도 쓰지 않는다.
- **자리 밖의 글**은 바이트까지 그대로다. 자리 안은 통째로 바뀐다. 문서는 한 번에 바뀌므로 중간에 실패해도 반쯤 바뀌지 않는다.
- **여는 사람**: web 은 `get_route_access()` 의 값이다. 관리자는 화면이 메뉴를 거르는 함수로 본다. 등급별 권한은 DB 값이라 "등급별 (운영 화면에서 정함)"이라고만 나온다. 메뉴 없는 관리자 화면은 컨트롤러가 따로 정할 수 있다(가입 승인은 USR001 도 연다).
- **표에 나오지 않는 것**: 컨트롤러가 여닫는 조건(`.env`, 표가 없을 때의 404, 행마다의 접근), 컨트롤러가 아직 없는지, `widgets` 화면의 블록 안에 있는 칸, 운영 화면에서 바꾼 메뉴. DB 를 읽지 않으므로 DB 에서 오는 선택지는 어디서 오는지만 나온다.
- 규칙은 필수와 길이만 우리말로 바꾸고 나머지는 설정의 이름 그대로 둔다. 이름은 늘 한국어 언어 파일로 바꾼다.
- 쓸 수 있는 문서는 이 저장소의 `docs/` 아래 `.md` 뿐이고(`..`·심볼릭 링크 거부), 개발 환경의 명령줄에서만 된다.

## 16. JSON 으로 새 리소스 만들기

```bash
php index.php module/cli resource_create admin contracts < contracts.json         # 만들 내용만 보인다
php index.php module/cli resource_create admin contracts apply < contracts.json   # 만든다
```

아직 없는 리소스의 JSON 을 받아 통합형 설정(`config/extra/{플랫폼}/resources/contracts.php`)과 컨트롤러 뼈대(`controllers/{플랫폼}/Contracts.php`)를 만든다(`libraries/Resource_creator.php`). 표·모델·API 는 만들지 않고 `next` 줄로 알린다. 있는 리소스를 고치는 것은 `resource_apply`(11장), 빈 사용자 페이지는 `page_create`(13장)다. 컨테이너에서는 `docker exec -i` 로 부른다.

```json
{
    "format": 1,
    "platform": "admin",
    "class": "contracts",
    "resource": {
        "route": {"category": "page", "type": "page", "subtype": "base", "properties": {"baseMethod": "list"}, "methods": {
            "list": {"category": "list", "type": "table", "subtype": "datatable", "properties": {"formExist": false}},
            "add": {"category": "form", "type": "base", "subtype": "base", "mode": "create"}
        }},
        "nav": {"icon": "ri-file-line", "title": "계약 관리"},
        "form": [{"field": "title", "label": "제목", "rules": "trim|required|max_length[50]", "type": "text", "subtype": "base"}],
        "list": [{"field": "title", "label": "제목", "type": "text"}],
        "model": "Model_Contract"
    }
}
```

`resource` 는 2장의 통합형과 같고 10장에서 내보낸 것과도 같다. **`base_hash` 는 없다.** 견줄 파일이 없기 때문이고, 있으면 거부한다. 그래서 고치자는 제안과 새로 만들자는 제안이 섞이지 않는다. 화면(`route.methods`)이 하나는 있어야 한다. `admin`·`web` 처럼 화면이 있는 플랫폼만 된다.

**접근은 닫고 시작한다.** JSON 에 더 넓게 적혀 있어도 따르지 않고, 바꾼 것을 `!! ACCESS : …: the JSON asks for "public" - written as ["USR000"]` 로 알린다. 여는 것은 사람이 파일에서 한다.

| 플랫폼 | 쓰는 값 | 여는 법 |
|---|---|---|
| web | 모든 화면의 `access` 를 `['USR000']` 으로 | `access` 를 고친다 |
| admin, `nav` 있음 | `nav.isSuper` 를 `true`, `isAuth: false` 는 `true` 로 | `isSuper` 를 지우고, 메뉴 관리에서 메뉴를 맞춘 뒤 권한을 준다 |
| admin, `nav` 없음 | 없음(메뉴가 없는 화면은 시스템 관리자만 연다) | `nav` 를 적고 위와 같이 |
| 둘 다 | `properties.allowNoLogin: true` 는 `false` 로. 관리자 화면의 `subtype: 'auth'` 는 적지 않아도 기본값이 열려 있으므로 `false` 를 적는다 | |

web 의 `public`(9장)은 받은 그대로 적고 `!! ACCESS` 로 알린다. 이것만으로 열리는 주소는 없고 화면의 블록이 읽는다. 화면을 열기 전에 칸과 조건을 본다.

**`!! ACCESS` 에 남는 것**: 닫은 것, 받은 `public`·`model`, 화면의 `actions`·`allows`·`checkOwner`·`perform`·`allowNoLogin`, 화면의 종류와 다른 `mode`, 메뉴의 `is…`, 이미 있는 API, 확인하지 못한 메뉴. 화면이 새로 생긴다는 것과 적지 않아도 같은 `mode`(등록 화면의 `create` 등)는 접근을 바꾸지 않으므로 적지 않는다. `resource_apply`(11장)는 전과 같이 모두 알린다.

닫는 것은 화면뿐이다. 다음은 사람이 본다.

- **같은 이름의 API 컨트롤러가 이미 있으면** 새 설정의 `form`·`list` 를 바로 읽는다. 그 API 의 권한은 바뀌지 않는다. `!! ACCESS` 로 알린다.
- **저장된 메뉴는 명령을 부른 곳의 DB 에서만 본다.** 배포하기 전에 운영의 메뉴 관리에 이 이름의 메뉴가 없는지 확인한다. 권한이 남아 있으면 그 등급에게 새 화면이 열린다. DB 에 연결하지 못했으면 `!! ACCESS` 로 알린다.

**거부하는 것** (까닭을 보이고 종료 코드 1, 파일은 하나도 남지 않는다)

- **이름**: 13장과 같은 규칙이다(관리자 화면은 주소가 `/admin/…` 이라 `.htaccess` 의 이름은 보지 않는다). 더해서 메뉴 설정·저장된 메뉴(`tbl_menu`)·위 메뉴와 바닥글의 링크·다른 화면의 블록이 이미 가리키는 이름, 설정 이름이 다른 리소스와 겹치는 것(`board` 의 `list` 화면과 `board_list`)도 거부한다. 메뉴에만 있는 `projects` 도 여기 든다.
- **메뉴**: `nav.class`·`nav.subMenu`. 다른 화면의 메뉴와 권한이 바뀐다. `nav.parent` 는 이미 하위 메뉴가 있는 묶음만 된다. 같은 이름이 여럿이면 앞의 항목으로 본다.
- **값**: 11장과 같다. `resource_check` 의 error 와 허용 목록(6-1장)에 없는 이름이 있으면 쓰지 않는다. 표가 있으면 `public` 의 칸도 본다.
- 운영 환경, 명령줄이 아닌 곳. dry run 도 같다.

JSON 의 글자는 설정 파일의 값으로만 쓰인다. 컨트롤러에 들어가는 것은 검사를 지난 클래스 이름뿐이다. 화면의 제목(경로 표시, 폼 카드, 엑셀 올리기)은 그릴 때 그 화면의 메뉴 이름(`nav.title`)을 읽는다. 뼈대의 `protected bool $isMenuTitle = true;` 가 그 뜻이고, 메뉴가 없으면 클래스 이름이다. 다른 제목을 쓰려면 이 줄을 지우고 생성자에서 `$this->titleList[] = '제목';` 을 적는다. 만든 뒤 내보내면 접근만 빼고 넣은 값과 같다. 강제로 죽어 하나만 남으면 13장처럼 지우고 다시 부른다.
