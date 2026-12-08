# 컴포넌트 규약 (v4)

v4 컴포넌트화([componentization-review.md](componentization-review.md) 방향 B+)의 0단계 규약과 1단계 형식이다. 칸·블록을 **설정 배열(schema) + 뷰 조각 + JS 항목**으로 묶고, 정의는 데이터로 둔다. 이 문서는 v4 브랜치 기준이다(빌더-122, 2026-12-04).

**목차**

1. [이름 규칙](#1-이름-규칙)
2. [정의 파일](#2-정의-파일)
3. [props schema 형식](#3-props-schema-형식)
4. [칸 컴포넌트와 variants](#4-칸-컴포넌트와-variants)
5. [파생 프로젝트 전용 칸](#5-파생-프로젝트-전용-칸)
6. [칸 추가 체크리스트](#6-칸-추가-체크리스트)
7. [지금 상태](#7-지금-상태)

---

## 1. 이름 규칙

| 층 | 이름 | 예 |
|---|---|---|
| 칸 컴포넌트 | `field.{이름}` | `field.cleave`, `field.select2`, `field.textarea` |
| 블록 컴포넌트 | `block.{이름}` | `block.list`, `block.form` (5단계부터) |
| 공통 props (직접 쓰지 않음) | `{층}._base` | `field._base` |

- 이름은 `^(field|block)\.[a-z0-9_][a-z0-9_-]*$`. 밑줄로 시작하는 이름은 공통 정의다.
- **한 번 정한 이름은 바꾸지 않는다.** 이름은 저장 id 다 — 화면 설정의 `widgets`·시각 빌더(v6)·PMS(v8)가 이 이름으로 가리킨다. 다른 동작이 필요하면 새 이름을 더하고 옛 이름은 남긴다(Elementor 의 "id 를 바꾸지 말고 더한다"와 같은 관례).
- prop 이름도 같다 — 지우거나 바꾸지 않고 더한다(쓰이지 않는 빌더 설정 키를 지우지 않는 원칙과 같음). 의미가 바뀌면 `version` 을 올린다.
- 칸 type·subtype 이름(`text`·`cleave-bizno`)은 지금처럼 칸 설정에 쓴다. 칸 컴포넌트는 그 type.subtype 조합을 `variants` 로 맡는다(4장). 컴포넌트 이름은 묶음 이름이고(cleave 꾸밈 10가지 → `field.cleave` 하나), 칸 설정을 컴포넌트 이름으로 바꿔 쓰게 하지 않는다.

## 2. 정의 파일

| | 위치 |
|---|---|
| 템플릿 | `application/config/extra/builder/components/{이름}.php` |
| 파생 프로젝트 전용 | `application/config/extra/{플랫폼}/components/{이름}.php` (`{플랫폼}` = `PLATFORM_NAME`, 예 `admin`) |

- 컴포넌트 하나에 파일 하나. 파일은 `return [...];` 로 배열을 돌려주고, `name` 이 파일 이름과 같아야 한다. 아니면 개발 환경에서는 에러, 그 밖에는 error 로그 후 건너뛴다.
- 같은 이름이 둘 다 있으면 **플랫폼 것이 이긴다**(통째로 바꿈).
- 읽는 곳: `builder_form_helper.php` `get_builder_components()`(요청마다 한 번).
- **값은 JSON 으로 옮길 수 있는 것만**: 문자열·숫자·불·null·배열. PHP 상수·함수·클래스 이름, 닫힘 함수를 넣지 않는다(v7 다른 언어 구현, v6 JSON 저장 경로). 시험 `FieldComponentSchemaTest` 가 JSON 왕복으로 본다.
- **HTML 조각을 넣지 않는다.** 클래스·속성 이름·에셋 이름·enum 만. 마크업은 뷰 조각 파일에만 있고, 값 출력은 CI `form_*` 헬퍼(덮어쓴 `form_dropdown`)·`html_escape` 로만 한다([componentization-review.md](componentization-review.md) 6장).
- **구조 값**(경로·함수·뷰 이름이 되는 값 — type·subtype, 뷰 이름, 콜백 이름)은 schema 에 `structure: true` 와 `pattern`·`enum` 을 적는다. 2단계 검사기가 허용 목록으로 본다.

정의의 최상위 키:

| 키 | 필수 | 뜻 |
|---|---|---|
| `name` | ○ | 1장 이름. 파일 이름과 같음 |
| `title` | ○ | 짧은 이름(영문). 시각 빌더 패널·문서 인용 |
| `description` | ○ | 한 줄 설명(영문). v7 PRD·SDD 양식이 인용 |
| `category` | ○ | 패널 묶음: `base`·`input`·`choice`·`text`·`file`·… |
| `version` | ○ | 정수. props 의미가 바뀌면 올린다 |
| `props` | ○ | 데이터 schema(3장). 칸 컴포넌트는 `field._base` 에 **더하는 것만** |
| `save` | ○ | 저장 의미 표시 자리(onoff 'N', quill 정화 등). 지금은 비움 — 판정은 API(`MY_Builder_API`·`BuilderApiCrudTrait`)에 그대로 있고, 옮기는 것은 버전 미정·위험 대상 감사 |
| `variants` | 칸 | type.subtype 별로 더하는 것(4장) |
| `assets` | | 에셋 이름 목록 — `addFormAssets()` 의 이름. variant 가 `assets` 를 적으면 그것이 이긴다 |
| `render` | | 그리는 길. `{"path": "input"}` = 일반 경로(`get_form_input_by_type()`). 자기 마크업 칸(3단계)은 뷰 조각 이름 |
| `js` | | 화면 JS 등록표 항목 이름(3단계). 없으면 `null` |
| `controls` | | 속성 패널 묶음·표시 조건(시각 빌더 단계). 지금은 쓰지 않음 |
| `definitions` | | 여러 prop 이 같이 쓰는 값 모양(`field._base` 의 `mode`·`function_name`·`html_attributes` 등). 이름은 컴포넌트·설정 schema 파일 전체에서 하나 — `ref` 가 어느 파일의 것이든 가리킨다 |
| `generated` | | 설정에 쓰지 않는 자동 생성 키(`id`·`name`·`view`·`options`) |

## 3. props schema 형식

`props` 는 `{prop 이름: 정의}`. 같은 형식을 칸 밖의 설정(route·method·nav·list·filter·view·tabs·excel)에도 쓴다 — `config/extra/builder/schemas/{이름}.php` 가 `{name: "schema.{이름}", description, definitions, root}` 를 돌려주고, `root` 가 그 설정 값 전체의 정의다. 읽는 곳은 검사기 `Resource_checker` 뿐이다(2단계, [resources.md](resources.md) 6장). 정의의 키:

| 키 | 뜻 |
|---|---|
| `type` | `string`·`int`·`bool`·`object`(키-값)·`list`(값 배열)·`mixed`, 그리고 뜻이 있는 타입 `field`(엔티티 필드 이름)·`rules`(CI 규칙 문자열)·`lang`(`lang:` 접두를 받는 문자열) |
| `default` | 기본값. `field._base` 의 기본값은 `builder_form_config.php` `builder_form_base`·`builder_form_base_form_attributes` 와 같다(시험으로 확인). **런타임 병합은 지금처럼 `builder_form_base` 가 한다** — schema 는 검사·문서·속성 패널의 원천 |
| `enum` | 허용 값 목록 |
| `pattern` | 정규식(구조 값) |
| `structure` | `true` = 구조 값(2장) |
| `ref` | `definitions` 의 이름 |
| `items` | `list` 의 원소 모양(`definitions` 이름 또는 정의). `accepts` 에 string 이 있으면 문자열을 `separator`(기본 `\|`)로 나눠 원소마다 본다(`view_mod` `"create\|update"`, 버튼 `classes` `"btn btn-primary"`) |
| `accepts` | 여러 모양을 받을 때 그 목록(`form_text` 는 문자열·객체) |
| `nullable` | null 허용 |
| `props` | `object` 안의 키 schema(`form_attributes`·`option_attributes`) |
| `description` | 한 줄 설명(영문) |
| `open` | `object` 에 정해지지 않은 키도 받음(`attributes`·`params` 등). `key_pattern`·`key_ref`(키 모양)·`deny_key_pattern`(받지 않는 키, `on*`)·`values`(값마다의 정의) |
| `extends` | 이 정의 아래에 깔 컴포넌트(`field._base`, 그 `generated` 포함) 또는 `definitions` 의 props |
| `string_ref` | 문자열도 받는 값(`{callback, params}` 또는 함수 이름)에서 문자열일 때 쓸 정의 |
| `required`·`not_empty` | 키가 꼭 있어야 함 / 비면 안 됨(route `methods`) |
| `generated` | `true` = 자동 생성 키. 설정에 쓰면 경고 |
| 참조 검사 | `same_config`(같은 설정의 칸 이름), `config_ref`(`{kind}_{값}_config` 가 있어야 함), `method_ref`(route methods), `route_ref`(route_config 키), `route_method_ref`(메뉴 method), `component_ref`(등록된 컴포넌트), `max_depth`(메뉴 깊이) |
| `legacy` | `enum` 밖의 예전 값 → 새 값. 검사기는 경고, 로더가 바꿔 넣음 |

**칸 규칙 mode** (`field._base` `definitions.mode`): `create|read|update|filter` — 데이터 동작 말([componentization-review.md](componentization-review.md) 5-5). `view_mod`·`required_mod[…]` 처럼 mode 를 받는 값이 이 enum 을 쓴다. 예전 값 `add`·`edit` 는 `legacy` 에 대응(`add→create`, `edit→update`)을 적었다. 2단계(빌더-131)부터 리소스 로더(`Resource_loader::normalizeConfigs()`)가 읽은 값을 바꿔 넣고 검사기는 경고한다. 템플릿 설정 파일의 값도 이때 `create`·`update` 로 바꿨다(사용자 결정). 화면 스크립트는 아직 `readyFrmInputs(…, 'add'|'edit')` 처럼 예전 말로 mode 를 넘기므로, 견주는 곳(화면 `formModeIncludes()`, 서버 `form_mode_name()`·`Resource_loader::modeName()`)이 양쪽을 같은 말로 맞춘다. 화면 스크립트의 말을 바꾸는 것은 4단계(`BuilderForm`).

## 4. 칸 컴포넌트와 variants

`variants` 는 `{"{type}.{subtype}": 더하는 것}`. 한 type.subtype 은 컴포넌트 하나만 맡는다(시험으로 확인).

| variant 키 | 뜻 |
|---|---|
| `class` | 붙일 CSS 클래스 목록(자동 클래스 뒤, 설정 `attributes.class` 앞) |
| `remove_class` | 뺄 클래스 목록(`form-control` 등) |
| `attributes` | 넣을 HTML 속성. 자동 속성(placeholder 등)을 덮어씀 |
| `default_attributes` | 칸 설정 `attributes` 에 같은 키가 없을 때만 넣는 속성(예: cleave-version placeholder `1.0.0`) |
| `form_types` | 폼 위치(`side`·`page`·`common`)별 `attributes` 덮어쓰기. 다른 키는 받지 않음 |
| `input_type` | 그릴 때의 input type(coloris 는 `text`) |
| `assets` | 이 variant 의 에셋(없으면 컴포넌트 `assets`) |

`get_admin_form_attributes()` 가 처리하는 순서:

1. 공통: placeholder·aria·`form_attributes` → `data-*`·옵션 속성, 클래스 `form-input_{type}-{subtype}`.
2. `get_field_component_variant(type, subtype)` 가 있으면 그 variant 를 적용한다. **없으면 type/subtype switch(폴백)** — 아직 옮기지 않은 칸.
3. 공통: 그룹 리피터 클래스, rules → `required`·길이 속성, `data-default-value`, 설정 `attributes.class`.

화면 쪽 이기는 순서는 **필드 이름 훅(`applyFrmValuesCustom{Field}` 등) > 컴포넌트(플랫폼 > 템플릿) > 기존 switch** 다(필드 이름 훅·JS 등록표는 3단계).

## 5. 파생 프로젝트 전용 칸

- 정의: `config/extra/{플랫폼}/components/field.{이름}.php`.
- 뷰: `views/{플랫폼}/layout/form_{formType}_custom_{이름}.php` 처럼 **플랫폼 폴더**에 둔다. `builder_view()` 가 `views/{플랫폼}/…` 을 먼저 찾고 없으면 `views/builder/…` 를 쓴다 — 템플릿 공용 폴더 `views/builder/layout` 에 넣지 않는다(템플릿 변경을 받을 때 섞이지 않게). 같은 이름을 플랫폼 폴더에 두면 템플릿 뷰를 덮어쓴다.
- 화면 스크립트: `public/assets/{플랫폼}/js/…` 의 화면별 `*_preset.js` 에서 필드 이름 훅으로(3단계 뒤에는 JS 등록표 항목으로).
- 기존 파생 프로젝트(bizsoft·koreadesk·histable-erp)는 v3 에 남는다. 이 규칙은 v4 로 시작하는 프로젝트부터다.

## 6. 칸 추가 체크리스트

**꾸밈 칸**(마크업은 일반 input, 클래스·속성·플러그인만 다름 — cleave·flatpickr 류):

1. `components/field.{이름}.php` 에 variant 한 줄(같은 플러그인 묶음이 있으면 그 파일에 variant 를 더함). type.subtype 이 다른 컴포넌트에 없는지 확인.
2. 에셋이 필요하면 `assets` — 이름이 새로우면 `BuilderWebFormTrait::addFormAssets()` 에 파일을 적는다.
3. 플러그인 초기화: `app-page-utils.js`·`app-page-form.js` `preparePlugins()` 가 클래스 이름으로 찾는 곳.
4. 문서: [form.md](form.md) 4-2 매트릭스 한 줄.
5. 시험: `FieldComponentHtmlTest` 의 `pairs()` 에 type.subtype 을 더하고 고정 파일을 다시 만든 뒤(`FIELD_HTML_WRITE=1`) **바뀐 줄이 새 칸뿐인지** `git diff` 로 본다.

**자기 마크업 칸**(드롭존·에디터·토글·태그 — 3단계에서 형식을 정함): 지금은 [componentization-review.md](componentization-review.md) 2장 표의 곳(뷰 formType 별, 값 넣기·초기화 JS, 에셋, 저장 의미, 문서)을 고친다. 정의 파일에는 `render`·`js`·`save` 자리를 채운다.

빠뜨리기 쉬운 것: 목록 사이드 폼(`side`)에서의 모양(textarea 는 autosize 로 바뀜), 그룹 리피터 안, 저장 의미(API), 출력 이스케이프.

## 7. 지금 상태

1단계(빌더-122)에서 옮긴 것:

| 컴포넌트 | variants |
|---|---|
| `field._base` | form.md 3장 키 전부 + `form_attributes` 기본값·mode 키, `option_attributes.option_field`·`validate` |
| `field.cleave` | `text.cleave-bizno`·`text.cleave-version`·`tel.cleave-hp`·`tel.cleave-fulldate`·`date.cleave-year/month/date`·`time.cleave-time/hour/minute` |
| `field.flatpickr` | `date.flatpickr`·`time.flatpickr`·`year_month.flatpickr` |
| `field.coloris` | `color.coloris` |
| `field.select2` | `select.select2`·`select.select2-repeater` |
| `field.selectpicker` | `select.selectpicker` |
| `field.autosize` | `textarea.autosize` |
| `field.textarea` | `textarea.base` (쓰이지 않던 `get_admin_form_textarea()` 는 지움) |

- switch 에 남은 것(폴백): `text/number.readonly`, `select` 의 `form-select`(base 등), textarea 의 다른 subtype(quill), `file`·`checkbox.onoff`·`custom` 전부. onoff·dropzone·quill·tag 는 3단계.
- 옮기기 전후 칸 HTML 이 같다: `tests/app/unit/FieldComponentHtmlTest.php` — 고정 파일 `tests/app/fixtures/field_html.json` 은 옮기기 전 코드로 만들었다(type.subtype 54쌍 × side·page·common × 설정 2~3벌).
- 옮기면서 찾은 옛 결함(모두 v3 에서 고쳐 v3 → v4 merge 로 받음, 고정 파일은 그 줄만 갱신):
  - (고침) `text.cleave-version` 의 placeholder `1.0.0` 이 붙은 적이 없던 것 — v3 `734a029`, 여기서는 `default_attributes`.
  - (고침) `year_month.flatpickr` 가 에셋을 붙이지 않던 것 — v3 `734a029`.
  - (고침) 그룹 리피터 안 `select2` 클래스가 `{위치 번호}-repeater`(예 `5-repeater`)가 되던 결함은 v3 `d0f122d` 에서 고쳐 `select2-repeater` 가 된다(빌더-122 에서 발견, 고정 파일 3줄 갱신).
- 에셋 이름 중 `addFormAssets()` switch 에 파일이 적힌 것은 `select2`·`coloris`·`custom-toggle`·`custom-carousel-simple`·`domain-register`·`ip-register` 뿐이다. `cleave`·`flatpickr`·`selectpicker` 등은 이름만 기록된다(파일은 화면 공통 로드).

2단계(빌더-131) — schema 검사:

- `php index.php module/cli resource_check {flag}` 가 모든 엔티티 설정을 이 schema(`field._base`)와 설정 schema(`config/extra/builder/schemas/`)로 본다. 무엇을 error·warning 으로 보는지는 [resources.md](resources.md) 6장.
- `field._base` 에 form.md 5-2·6·7장 키를 모두 더했다(`form_attributes` 의 미구현 키 포함, `option_attributes`·`group_attributes` props). `list_delete` 는 문자열(파일 종류)도 받는다(템플릿 설정이 그렇게 씀 — 문서의 bool 이 틀렸음).
- 개발 환경에서는 화면마다 그 화면 설정의 검사 결과를 내용 위에 보인다.
