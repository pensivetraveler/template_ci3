# 컴포넌트 규약 (v4)

v4 컴포넌트화([componentization-review.md](componentization-review.md) 방향 B+)의 0단계 규약과 1단계 형식이다. 칸·블록을 **설정 배열(schema) + 뷰 조각 + JS 항목**으로 묶고, 정의는 데이터로 둔다. 이 문서는 v4 브랜치 기준이다(빌더-122, 2026-12-04. 3단계 빌더-138, 2026-12-24).

**목차**

1. [이름 규칙](#1-이름-규칙)
2. [정의 파일](#2-정의-파일)
3. [props schema 형식](#3-props-schema-형식)
4. [칸 컴포넌트와 variants](#4-칸-컴포넌트와-variants)
5. [화면 JS 등록표와 파생 프로젝트 전용 칸](#5-화면-js-등록표와-파생-프로젝트-전용-칸)
6. [칸 추가 체크리스트](#6-칸-추가-체크리스트)
7. [블록 인스턴스 (widget)](#7-블록-인스턴스-widget)
8. [지금 상태](#8-지금-상태)

---

## 1. 이름 규칙

| 층 | 이름 | 예 |
|---|---|---|
| 칸 컴포넌트 | `field.{이름}` | `field.cleave`, `field.select2`, `field.textarea` |
| 블록 컴포넌트 | `block.{이름}` | `block.list`, `block.form` |
| 공통 props (직접 쓰지 않음) | `{층}._base` | `field._base`, `block._base` |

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
- **HTML 조각을 넣지 않는다.** 클래스·속성 이름·에셋 이름·enum 만. `controls.sample` 의 글(`block.text` 의 `html`)만 예외다. 마크업은 뷰 조각 파일에만 있고, 값 출력은 CI `form_*` 헬퍼(덮어쓴 `form_dropdown`)·`html_escape` 로만 한다([componentization-review.md](componentization-review.md) 6장).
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
| `save` | ○ | 저장 의미 **표시**: onoff `{on: 'Y', off: 'N'}`, quill `{sanitize: 'rich_html'}`, dropzone `{file: true}`, 그 밖은 빈 값. 읽는 코드는 없다 — 판정은 API(`MY_Builder_API`·`BuilderApiCrudTrait`)에 그대로 있고, 옮기는 것은 버전 미정·위험 대상 감사 |
| `variants` | 칸 | type.subtype 별로 더하는 것(4장) |
| `assets` | | 에셋 이름 목록 — `addFormAssets()` 의 이름. variant 가 `assets` 를 적으면 그것이 이긴다 |
| `render` | | 그리는 길(4-1). `{path: 'input'}` = 일반 경로(`get_form_input_by_type()`), `view` 를 더하면 입력 자리만 뷰 조각으로. `{path: 'view', view, form_types}` = 라벨까지 칸 전체를 뷰 조각으로 |
| `js` | | 화면 JS 등록표(`BuilderFieldTypes`) 항목 이름(5장). 없으면 `null` — 값 넣기는 `app-page-form.js` 의 switch |
| `controls` | | 시각 빌더에서 넣고 고치는 방법: 묶음·보일 조건·입력 종류·견본 값([v6-visual-builder.md](v6-visual-builder.md) 3-7). 이것이 있는 블록만 편집 화면에서 새로 넣을 수 있다. 화면을 그릴 때는 읽지 않는다 |
| `children` | | 블록에 딸린 블록의 역할. `{id}-{역할}` 이 그 id 가 되므로 다른 블록에 쓰지 못한다(`block.list` 의 `side`·`modal`) |
| `kind` | 블록 | 준비 코드의 종류. 리소스 없이 뷰만 그리면 `static`, 나머지는 `BLOCK_KINDS`(`builder_widget_helper.php`)에 있는 이름. 없거나 모르는 값이면 그리지 않는다(7-13) |
| `platforms` | | 쓸 수 있는 플랫폼 목록(예 `['admin']`). 없으면 모두, 모양이 틀리면 아무 데서도 못 쓴다(7-13) |
| `prepare` | | `static` 블록의 준비 함수 이름. 컨트롤러의 `prepareBlock{이름}()`(7-13) |
| `screen` | | 리소스를 고르지 않는 전용 관리 화면의 블록(7-6): `{id, resource, method, api, params}` — 그 화면의 고정 id·클래스·메서드·API 와 처음 조회 조건 |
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
| 참조 검사 | `same_config`(같은 설정의 칸 이름), `config_ref`(`{kind}_{값}_config` 가 있어야 함), `method_ref`(route methods), `route_ref`(route_config 키), `route_method_ref`(메뉴 method), `component_ref`(등록된 컴포넌트), `token_ref`(그 묶음의 스타일 토큰 이름, 7-14), `url_ref`(`link`·`image` 로 쓸 수 있는 주소, 7-15), `max_depth`(메뉴 깊이) |
| `overridable` | `true` = 덮어쓰기 층이 바꿀 수 있는 블록 prop([resources.md](resources.md) 8장). 적지 않으면 막힌다. 단순 값(글·수·켜고 끄기, 주소 `url_ref`)과 그런 칸으로만 된 목록에 적고, 권한·데이터 출처를 바꾸는 값(구조 값, `url_ref` 말고 `ref`·`*_ref`, `checkOwner`·`key` 등)에는 적지 않는다 |
| `allow_blank` | `true` = `required` 인 글을 덮어쓰기 층이 빈 글자로 바꿔도 된다(꾸밈 이미지의 `alt`). 적지 않은 `required` 칸은 비울 수 없다 |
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
| `assets`·`render`·`js` | 이 variant 의 값(적지 않으면 컴포넌트 값). `js: null` 은 "등록표를 쓰지 않음" |
| `options` | 고정 선택지(onoff 의 `{Y: 'Y'}`) |

`get_admin_form_attributes()` 가 처리하는 순서:

1. 공통: placeholder·aria·`form_attributes` → `data-*`·옵션 속성, 클래스 `form-input_{type}-{subtype}`.
2. `get_field_component_variant(type, subtype)` 가 있으면 그 variant 를 적용한다. **없으면 type/subtype switch(폴백)** — 아직 옮기지 않은 칸.
3. 공통: 그룹 리피터 클래스, rules → `required`·길이 속성, `data-default-value`, 설정 `attributes.class`.

### 4-1. 자기 마크업 칸의 뷰 조각

칸 하나의 마크업은 **조각 파일 하나**(`views/builder/fields/{view}.php`)에 있다. 폼 위치별 차이는 그 안에서 `$fieldPosition` 으로 가른다.

- 받는 변수: `$item`(칸 설정), `$fieldPosition`(`base`·`grid` 페이지 폼, `side` 목록 사이드 폼. `path: input` 의 조각은 입력 자리만 그리므로 `$item` 만 쓴다).
- `path: view` 의 `form_types` 는 조각이 그릴 수 있는 폼 위치다. 없는 위치에서는 조각을 쓰지 않는다.
- 그리는 순서(`builder_field_view()`): **플랫폼 `layout/form_{위치}_{custom|file}_{subtype}.php` > 뷰 조각(플랫폼 `fields/` > 템플릿 `fields/`) > 템플릿 `layout/`**. 앞의 것은 컴포넌트 이전 방식의 덮어쓰기라 그대로 이긴다.
- 인라인 이벤트 핸들러(`onclick` 등)를 쓰지 않는다(CSP nonce). 값은 `form_*` 헬퍼·`html_escape` 로 출력한다.

## 5. 화면 JS 등록표와 파생 프로젝트 전용 칸

칸의 화면 동작은 `public/assets/builder/js/app-page-field-types.js` 의 `BuilderFieldTypes` 에 칸마다 한 항목으로 둔다. 서버가 `common.FIELD_JS = {'{type}.{subtype}': 이름}` 을 내려 주고, 화면은 거기 있는 이름만 쓴다.

```js
BuilderFieldTypes.register('field.rating', {
    selector: '.rating',                 // init·refresh·reset 이 폼 안에서 찾을 요소
    init(node, form) {},                 // preparePlugins: 플러그인 걸기
    apply(form, value, field, data) {},  // 값 넣기. false 를 돌려주면 그 칸의 뒤 처리(목록·show_if)를 건너뛴다
    refresh(node, form) {},              // refreshPlugins: 값이 들어간 뒤
    reset(node, form) {},                // resetFrmInputs: 일반 입력 초기화 뒤
    read(form, formData) {},             // getFormData: 일반 입력에 없는 값을 더함. 폼마다 한 번 (그 폼 안의 것만)
});
```

항목은 모두 선택이다. 값 넣기에서 이기는 순서는 **필드 이름 훅(`applyFrmValuesCustom{Field}`) > 등록표 > 기존 switch** 다(훅은 `custom` 칸과 등록표에 `apply` 가 있는 칸에서만 부른다). 등록표 안에서는 플랫폼 정의가 템플릿 정의를 통째로 바꾸므로 그 정의의 `js` 가 쓰이고, 같은 이름을 다시 `register` 하면 나중 것이 이긴다. 등록표는 head 에서 읽으므로 `*_preset.js` 에서도 등록할 수 있다.

파생 프로젝트 전용 칸:

- 정의: `config/extra/{플랫폼}/components/field.{이름}.php`.
- 뷰: 조각을 `views/{플랫폼}/fields/{이름}.php` 에(예전 방식 `views/{플랫폼}/layout/form_{위치}_custom_{이름}.php` 도 된다) — **플랫폼 폴더**에 둔다. `builder_view()` 가 `views/{플랫폼}/…` 을 먼저 찾고 없으면 `views/builder/…` 를 쓴다 — 템플릿 공용 폴더 `views/builder/` 에 넣지 않는다(템플릿 변경을 받을 때 섞이지 않게). 같은 이름을 플랫폼 폴더에 두면 템플릿 뷰를 덮어쓴다.
- 화면 스크립트: `public/assets/{플랫폼}/js/…` 의 화면별 `*_preset.js` 에서 `BuilderFieldTypes.register('{이름}', …)`, 정의의 `js` 에 그 이름. 필드 하나만 다르면 필드 이름 훅으로 충분하다.
- 기존 파생 프로젝트(bizsoft·koreadesk·histable-erp)는 v3 에 남는다. 이 규칙은 v4 로 시작하는 프로젝트부터다.

## 6. 칸 추가 체크리스트

**꾸밈 칸**(마크업은 일반 input, 클래스·속성·플러그인만 다름 — cleave·flatpickr 류):

1. `components/field.{이름}.php` 에 variant 한 줄(같은 플러그인 묶음이 있으면 그 파일에 variant 를 더함). type.subtype 이 다른 컴포넌트에 없는지 확인.
2. 에셋이 필요하면 `assets` — 이름이 새로우면 `BuilderWebFormTrait::addFormAssets()` 에 파일을 적는다.
3. 플러그인 초기화: `app-page-utils.js`·`app-page-form.js` `preparePlugins()` 가 클래스 이름으로 찾는 곳.
4. 문서: [form.md](form.md) 4-2 매트릭스 한 줄.
5. 시험: `FieldComponentHtmlTest` 의 `pairs()` 에 type.subtype 을 더하고 고정 파일을 다시 만든 뒤(`FIELD_HTML_WRITE=1`) **바뀐 줄이 새 칸뿐인지** `git diff` 로 본다.

**자기 마크업 칸**(드롭존·에디터·토글·태그 류):

1. `components/field.{이름}.php` — `variants`, `render`(`form_types` 는 조각이 실제로 그리는 위치만), `js`, `assets`, `save`(표시).
2. 뷰 조각 `views/builder/fields/{이름}.php` 하나(4-1).
3. 화면 동작: `app-page-field-types.js` 에 `BuilderFieldTypes.register('field.{이름}', …)`(5장).
4. 에셋 파일은 `addFormAssets()` 의 case 로만. 화면 공통 로드(`BuilderWebFormTrait`)에 더하지 않는다 — 칸이 있는 화면에서만 읽는다.
5. 저장 의미가 다르면 API(`MY_Builder_API`·`BuilderApiCrudTrait`)를 고친다. `save` 만 적어서는 아무 일도 일어나지 않는다.
6. 문서: [form.md](form.md) 4-2 한 줄.
7. 시험: 꾸밈 칸 5번에 더해 `FieldComponentHtmlTest` 의 단위 HTML(`field_unit_html.json`), 에셋을 새로 넣었으면 `FieldAssetTest`. 브라우저 없이 볼 수 있는 화면 동작은 `tests/js/`(`npm run test:js`)에, 나머지 등록·수정·저장은 브라우저로 본다.

빠뜨리기 쉬운 것: 목록 사이드 폼(`side`)에서의 모양(textarea 는 autosize 로 바뀜), 그룹 리피터 안, 저장 의미(API), 출력 이스케이프.

## 7. 블록 인스턴스 (widget)

화면의 목록·필터·폼·상세는 각각 **widget 하나**다. 서버가 요소에 `data-widget="{id}"` 를 붙이고 설정을 `common.WIDGETS[{id}]` 로 내려 주면, `BuilderWidgets`(`public/assets/builder/js/class/BuilderWidgets.js`)가 화면이 준비됐을 때 컴포넌트 이름으로 인스턴스를 만든다. 메서드 설정에 `widgets` 를 적지 않은 화면은 역할마다 하나이고 id 는 아래 표처럼 고정이다. 여러 개를 놓는 방법은 7-1.

| 역할 | 고정 id | component · 클래스 | 설정 키 |
|---|---|---|---|
| 목록 표 | `list-table` | `block.list` · `BuilderList` | `LIST_*`, `form`·`filter`·`view`(함께 쓰는 widget id) |
| 필터 폼 | `list-filter` | `block.filter` · `BuilderForm` | `FILTER_COLUMNS` |
| 목록 옆 폼 | `list-form` | `block.form` · `BuilderForm` | `FORM_*` |
| 로그 목록(`type: log`) | `list-log` | `block.log-list` · `BuilderLogList` | `LOG_*`, `filter`(검색 폼 `list-filter`) — 7-5 |
| 목록 모달 상세 | `list-view` | `block.view` · `BuilderView` | `VIEW_*` |
| 폼 화면 | `{메서드}-form` — `add-form`·`edit-form`·`sys-cfg-form`·`menu-list-form`·`login-form` | `block.form` · `BuilderForm` | `FORM_*` |
| 상세 화면 | `view-detail` | `block.view` · `BuilderView` | `VIEW_*`, `READ_API_URI` |
| 상세의 댓글(`isComments`) | `view-detail-comments` | `block.comments` · `BuilderComments` | `COMMENT_*`, `owner`(상세 `view-detail`) — 7-7 |
| 엑셀 가져오기 화면 | `excel-import` | `block.excel-import` · `BuilderExcelImport` | `EXCEL_HEADERS` — 7-9 |
| 메뉴 관리 | `menu-list` (옆 폼은 `menu-list-form`) | `block.menu-list` · `BuilderMenuList` | `form`(옆 폼 widget id) |
| 시스템 설정 | `sys-cfg` (폼은 `sys-cfg-form`·`big-cfg-form`) | `block.system-config` · `BuilderSystemConfig` | `form`·`big`(폼 widget id), `DISABLED_OPTIONS` — 7-8 |
| 시스템 코드 | `sys-code` (목록·폼은 `list-table`·`list-form`·`big-cd-form`) | `block.system-code` · `BuilderSystemCode` | `list`·`big`(widget id) — 7-8 |
| 달력·차트·통계 카드 | 없음(`widgets` 로만 놓는다) | `block.calendar` · `BuilderCalendar`, `block.chart` · `BuilderChart`, `block.stat` · `BuilderStat` | `DATA_URI`·`SOURCE`, `CALENDAR_VIEW`·`STACK`, `CHART_*` — 7-10·7-11 |

메뉴 권한 화면의 표는 `list-table` 그대로이고 component 만 `block.menu-auth` 다(7-6).

고정 id 는 `BuilderWebWidgetTrait::presetWidgetId()` 가 정한다. 시스템 코드·시스템 설정 화면의 둘째 폼은 `big-cd-form`·`big-cfg-form` 이다.

- **id 형식**은 `^[a-z0-9][a-z0-9-]*$` 이고 서버(`addWidgetVars()`)와 화면(`BuilderWidgets.isValidId()`)이 검사한다.
- **DOM id 는 widget id 를 접두로** 쓴다: 폼 `{id}-form`, 칸 `{id}-{필드}`(필드의 `.` 은 `_`), 옆 폼 틀 `{id}-offcanvas`·`{id}-offcanvas-label`, 모달 상세 `{id}-modal`. 옛 id(`formRecord`·`formFilter`·`offcanvasRecord`·`form_side-…`·`form_page-…`)는 없다.
- **화면에 하나인 값**(`LOCALE`·`API_URI`·`API_PARAMS`·`IDENTIFIER`·`KEY`·`PAGE_*_URI`·`FIELD_JS`)은 `common.*` 그대로다. 블록 코드는 이 값을 `common` 에서 바로 읽지 않고 `BuilderWidgets.context(id)`(요소에서는 `contextOf(node)`)로 읽는다 — 7-1 의 화면에서는 블록마다 다르다.

컨트롤러에서 블록 설정을 더하거나 바꿀 때:

```php
$this->addWidgetVars('list-table', ['LIST_PAGING' => false]);   // 같은 키는 나중 값이 이긴다
$this->setFormData($columns, 'big-cd-form');                    // 둘째 폼의 칸 id 접두
```

화면 스크립트에서:

```js
$(function () {                                      // 마운트 뒤에 돈다. DOMContentLoaded 는 마운트보다 빠르므로 쓰지 않는다
    const list = BuilderWidgets.get('list-table');   // BuilderList: table, form, getFilters(), reload(), openAdd(), openView()
    const form = BuilderWidgets.get('list-form');    // BuilderForm: form(요소), fv, record, mode, ready(), save()
    form.form.addEventListener('applyFrmValues', (e) => { /* e.detail.record */ });
});
```

- 생애주기 이벤트는 **widget 요소의 `CustomEvent`** 다([form.md](form.md) 11장). 폼 요소에서 인스턴스를 꺼낼 때는 `BuilderForm.of(form)`.
- 필드 이름 훅은 마지막 인자로 인스턴스를 받는다: `applyFrmValuesCustom{Field}(form, value, instance)`, `applyFrmValues{Group}(…, instance)`, `renderColumn{Field}(data, type, full, meta, column, list)`, `appPlugins.view[필드](element, value, data, column, view)`.
- 클래스에는 상태와 생애주기만 둔다. 상태 없는 함수(`initSelect2`·`preparePlugins`·`escapeHtml` 등)는 함수로 남긴다.
- 새 블록은 `BuilderWidgets.register('block.{이름}', (element, id, config) => new …)` 로 등록한다. 만든 뒤 `init()` 이 불린다. `init()` 에서 예외가 나면 콘솔에 남기고 그 블록만 치운다(`destroy()` 뒤 `BuilderWidgets.get(id)` 는 `null`) — 나머지 블록은 그대로 만든다.
- **행 버튼**(`.view-record`·`.edit-record`·`.delete-record` 등)은 문서에서 받는다. 목록이 하나인 화면에서는 블록 밖(전용 뷰)과 그 목록에 딸린 블록(옆 폼·검색 폼·모달 상세) 안의 버튼도 받고, 상관없는 블록 안의 것은 받지 않는다. 목록이 둘 이상이면 자기 표와 모달 상세 안만 받는다.

### 7-1. 한 화면에 여러 블록 (`widgets`)

메서드 설정에 `widgets` 를 적으면 그 화면의 기본 구성(목록·폼·상세) 대신 적은 블록을 칸 배치로 그린다(`BuilderWebBlockTrait`, 뷰 `layout/widgets.php`). 적지 않은 화면은 이 코드를 지나지 않아 전과 같다. 전용 뷰 파일(`{flag}/{class}/{method}.php`)이 있어도 `widgets` 가 이긴다.

```php
'view' => [
    'category' => 'blank',           // 화면이 리소스·레코드를 주지 않음 (대시보드)
    'widgets' => [
        ['id' => 'r4m8t2q', 'component' => 'block.list', 'colspan' => 8, 'settings' => [
            'resource' => 'articles', 'limit' => 5, 'filter' => 'f7k2m9x', 'buttons' => false,
        ]],
        ['id' => 'f7k2m9x', 'component' => 'block.filter', 'colspan' => 4],
    ],
],
```

| 항목 키 | 뜻 |
|---|---|
| `id` | 화면 안에서 하나뿐인 이름. 새로 적을 때는 영소문자·숫자 7자. 없으면 로더가 위치 id(`list-1`)를 붙이고 검사기가 경고한다 — 순서를 바꾸면 id 도 바뀌므로 적어 두는 것이 좋다 |
| `component` | `block.list`·`block.filter`·`block.form`·`block.tabs`·`block.view`·`block.modal-trigger`(7-3)·`block.log-list`(7-5)·`block.menu-list`·`block.menu-auth`(7-6)·`block.comments`(7-7)·`block.system-config`·`block.system-code`(7-8)·`block.calendar`·`block.chart`(7-10)·`block.stat`(7-11)·`block.excel-import`(7-9) |
| `colspan` | 1~12, 기본 12 (`col-md-*`). 폭마다 다르면 `{base, md, lg}`(7-12) |
| `section` | 놓일 구역의 id. 없으면 첫 구역(7-12) |
| `hide` | 보이지 않을 폭 `['base'\|'md'\|'lg']`(7-12). 권한이 아니다 |
| `lock` | `true` 면 덮어쓰기 층이 이 블록에 아무것도 덮지 않는다. 시각 빌더의 고객사 단계에서 고칠 수 없고, 전에 게시한 값도 나오지 않는다(법적 문구 등). 화면의 모양과 개발자 단계의 편집에는 영향이 없다 |
| `settings` | 컴포넌트의 props. 아래 공통 + `components/block.{이름}.php` |

공통 settings (`block._base`): `resource`(route 클래스. 없으면 이 화면의 리소스), `method`(바탕으로 삼을 그 리소스의 메서드. 없으면 종류가 맞는 첫 메서드), `title`, `config`(`resourceConfig` 대신), `api`(API 이름이 클래스 이름과 다를 때).

정의 파일의 `props`(와 `extends` 한 `block._base`)에 없는 settings 는 검사기가 `unknown key` 로 알리고 화면도 쓰지 않는다. 같은 class 의 다른 화면(`method`)을 가리키는 블록은 그 화면을 가리키는 메뉴(없으면 기준 화면의 메뉴)의 권한으로 보고, 둘 다 없으면 지금 화면을 연 메뉴의 권한으로 본다.

- **바탕 설정**: 블록은 그 리소스 메서드의 설정을 그대로 쓰고 `settings` 가 덮는다. 폼·상세 메서드가 없는 리소스(목록 옆 폼만 있음)는 그 목록의 `formConfig`·`viewConfig` 로 만든다.
- **이동 버튼**: `actions`·`buttons` 는 블록의 settings 다. 화면 설정의 같은 키는 자기 리소스 블록의 바탕값으로 읽는다(호환용).
- **목록**: `limit` 은 한 쪽의 행 수이고, `paging: false` 와 같이 쓰면 앞의 그만큼만 보여 준다. 옆 폼·모달 상세는 목록에 딸려 `{id}-side`·`{id}-modal` 이 된다(이 이름은 다른 블록에 쓰지 않는다).
- **보일 열**: `'fields' => ['subject', 'created_dt']` 면 그 리소스 `list` 설정의 열 가운데 그것만, **적은 차례대로** 보인다. 적지 않거나 비우면 지금처럼 모두다. 행 번호와 행의 버튼은 그대로 나온다. 없는 칸은 `resource_check` 가 error 로 알리고, 화면에서는 그 칸만 빼고 error 로그를 남긴다(하나도 맞지 않으면 모든 열). 칸을 4칸처럼 좁게 놓으면 아래의 건수 글과 쪽 번호가 겹치므로 `paging: false` 와 함께 쓴다. **보이는 열만 줄이는 것이지 자료를 숨기는 장치가 아니다** — 목록 API 의 응답에는 나머지 칸도 있고 검색도 전과 같다. 숨기려면 API 의 `hiddenListFields` 를 쓴다. 내보내기는 인쇄·PDF·복사가 고른 열만, 서버가 만드는 엑셀·CSV 는 설정의 모든 열이다.
- **검색 폼**: 목록의 `filter` 에 검색 폼의 id 를 적어 잇는다. 하나는 한 목록에만 잇는다. 검색 폼에 `resource` 를 적지 않으면 그 목록의 리소스를 쓴다.
- **폼**: 레코드가 있으면 수정, 없으면 등록이다. 자기 리소스 폼은 화면이 연 레코드, 다른 리소스 폼은 `key` 의 레코드. `block.view` 도 같고, 레코드가 없으면 그리지 않는다. 저장 뒤에는 그 리소스의 목록 화면으로 가고, `actions.list: false` 면 화면에 남는다.
- **권한**: 다른 리소스의 블록은 그 메뉴의 권한을 서버가 따로 본다 — 목록·검색 폼·상세·달력·차트·통계 카드 `read`, 폼 `create`/`update`, 엑셀 가져오기 `import`. 없으면 HTML 도 `common.WIDGETS` 도 만들지 않는다. 기준(시스템 관리자, `isSuper`, 숨긴 메뉴, 메뉴 없는 리소스는 관리자만)은 API 권한 검사와 같고, API 는 요청마다 다시 본다. 한 가지가 다르다: API 는 목록 조회에 메뉴 표시만 보지만 다른 화면에 놓은 목록 블록은 `read` 가 있어야 보인다. 같은 class 의 다른 화면을 가리키는 메뉴만 있으면(이 화면도 기준 화면도 아님) 어느 메뉴의 권한인지 정할 수 없어 시스템 관리자에게만 그린다. 사용자 페이지(web)에는 메뉴 권한이 없으므로 그 화면의 `access` 로 본다([v5-web-pages.md](v5-web-pages.md) 2-4).
- **틀린 설정**(겹치는 id, 모르는 블록, 리소스 없음)은 그 블록만 빼고 error 로그를 남긴다. `resource_check` 가 미리 잡는다([resources.md](resources.md) 6장).
- **남는 블록이 없으면**(권한이 없거나 설정이 틀림) 안내 한 줄(`data-widgets-empty`)을 보인다.
- **화면 값**: 블록 설정의 `CONTEXT` 에 자기 `API_URI`·`API_PARAMS`·`IDENTIFIER`·`KEY`·`PAGE_*_URI`·`CURRENT_URI` 가 있다. 자기 리소스 블록은 `IDENTIFIER`·`PAGE_*_URI` 만 갖고 나머지는 `common` 의 지금 값을 읽는다. 셀을 그리는 화면별 함수에서는 `getListColumnContext(column)`.
- 다른 리소스의 블록에는 그 리소스 화면에만 싣는 스크립트(`renderColumn{Field}`·`appPlugins` 훅 등)가 없다. 필요하면 이 화면의 컨트롤러에서 `addJS` 로 싣는다.
- 아직 없는 것: 화면 레코드의 키가 아닌 값을 조건으로 넘기는 하위 목록(레코드 값은 브라우저가 API 로 받아 서버가 화면을 그릴 때 모른다).

첫 사용처는 관리자 대시보드(`admin_route_config.php` 의 `dashboard`, 7-11)다.

### 7-2. 블록 하나만 그리기 (fragment 와 틀)

`BuilderWebFragmentTrait` 가 화면의 블록 하나를 따로 그려 JSON 으로 준다. 모달 안 블록(7-3)이 쓰고, v6 시각 빌더의 미리보기도 이 응답을 쓴다 — 블록 하나를 단독으로 그리는 길은 여기 하나다.

```
GET /{플랫폼}/{class}/fragment/{method}[/{widget id}]?layout=&mode=&key=&m=
→ {main, title, html, widgets: {id: 설정}, assets: [주소]}       실패 {msg} + 400·401·403·404·503
```

| 값 | 뜻 |
|---|---|
| `{method}/{widget id}` | 서버 설정에 있는 화면과 블록. id 를 빼면 첫 블록. `widgets` 가 없는 화면은 고정 id(`list-table`·`list-filter`·`list-form`·`list-view`·`{메서드}-form`·`view-detail`·`excel-import`), 목록에 딸린 옆 폼·상세는 `{id}-side`·`{id}-modal` |
| `layout` | 틀. `fragment`(기본, 틀 없음)·`modal`·`offcanvas`. 메서드 설정 `layout.allowed` 에 없으면 403 |
| `mode` | 목록의 동작. `pick`(고르기만)·`browse`(상세 보기만)·`manage`(등록·수정·삭제까지). 틀이 있으면 기본 `browse`, 없으면 화면에 놓은 그대로 |
| `key` | 수정·상세의 레코드. 복합키는 `key[필드]=값`. 화면 주소의 키와 같은 글자만 |
| `m` | id 접미 번호. `m=2` 면 모든 id 가 `{id}--m2` — 같은 블록을 여러 번 띄워도 겹치지 않는다 |

- **권한은 화면과 같은 코드**로 본다: 로그인·토큰(`checkLoggedIn`) → 메뉴 표시·화면 mode(`setupPlatformPage`) → 블록 리소스(`resolveBlock`). 하나라도 막히면 HTML 도 설정도 없이 `{msg}` 만 준다. 화면을 돌려보내는 자리는 `denyScreen()` 이 화면이면 이동, fragment 면 오류로 답한다 — 플랫폼 컨트롤러에서 접근을 막을 때도 `redirect()` 대신 이것을 쓴다.
- 요청으로 고르는 것은 위 값뿐이다. 컴포넌트·설정·뷰 이름은 받지 않는다.
- **컨트롤러가 그 화면의 함수를 직접 만들었으면 404** 다(함수 안에서 하는 검사·준비를 지나지 않으므로). 그 함수가 하는 일이 블록에 필요 없으면 컨트롤러에 `protected array $fragmentMethods = ['view'];` 로 허용한다. 생성자에서 하는 검사는 fragment 에서도 돈다.
- `fragment` 는 메서드 이름으로 쓰지 않는다. 컨트롤러에 `fragment()` 가 있으면 그쪽이 이긴다.
- 틀 뷰는 `layout/frame_modal.php`·`frame_offcanvas.php` 이고 목록의 옆 폼·모달 상세도 같은 것을 쓴다. 틀 안의 폼·상세에는 화면을 옮기는 버튼(목록·삭제 등)을 그리지 않는다.
- 블록의 `CONTEXT` 에는 화면 값이 모두 들어 있어 여는 화면의 `common` 을 읽지 않는다.

브라우저 쪽은 `class/BuilderFragment.js` 다. `load(source, {layout, mode, key, number})` → `insert(부모, 응답)` → `mount(요소)` → `remove(요소)`. `mount()` 는 만들지 못한 블록이 있으면 나머지를 연 뒤 예외를 낸다. HTML 은 `<template>` 으로 넣고 `<script>` 를 지운다. 자원은 이 사이트의 `public/assets/` 아래 `.js`·`.css` 만, 아직 없는 것만 싣는다. **화면별 스크립트**(`public/assets/{플랫폼}/js/{class}_*.js` 의 `renderColumn{Field}` 등)는 응답에 없으므로 여는 화면의 컨트롤러가 `addJS` 로 싣는다. 반대로 여는 화면의 전역 훅은 띄운 블록에도 걸린다.

### 7-3. 모달로 띄우기 (`BuilderModal`, `block.modal-trigger`)

```js
const picked = await BuilderModal.open({ source: 'companies/list', mode: 'pick', text: 'company_name' });
// pick: {id, text} (id 는 그 목록의 첫 식별자), 고르지 않고 닫으면 null
// browse·manage·폼·상세: {changed: true|false}     열지 못하면(권한·한도·오류) 알림 뒤 null
```

- `source` 는 `{class}/{method}` 또는 `{class}/{method}/{widget id}`. 모달 안에 놓을 것을 새로 정의하지 않고 이미 있는 화면의 블록을 가리킨다. 그 밖의 옵션: `params.filter`(목록 조회에 늘 붙는 조건), `key`, `layout: 'offcanvas'`.
- **쌓기**: 틀 안 목록의 등록·수정·상세는 모달을 하나 더 쌓고(응답의 `STACK`), 저장하면 닫히면서 아래 목록을 새로 그린다. 깊이 한도는 `platform_config.modalMaxDepth`(기본 3). 아래 것을 닫으면 위의 것도 닫힌다.
- **저장 중에 닫으면** 창은 바로 닫히고, `open()` 의 결과는 저장 응답이 온 뒤에 나온다(성공이면 `changed: true`). 닫힌 폼의 응답은 화면을 옮기지 않고, 저장에 실패했을 때만 알림창을 띄운다.
- **정리**: 닫으면 `BuilderWidgets.unmount()` 가 인스턴스의 `destroy()` 를 부르고 설정·요소를 지운다. 요소 밖에 이벤트나 요소를 두는 블록 클래스를 새로 만들면 `destroy()` 도 만든다.
- 겹치는 순서는 문서 순서다(모달·알림창의 z-index 가 같다). 띄운 창에 z-index 를 따로 주면 알림창이 뒤로 숨는다.
- `params.filter` 는 **권한 경계가 아니다**. 볼 수 있는 행은 API 가 정하고, 모르는 필드는 API 가 뺀다.
- 외부 주소는 `openPopupModal`(iframe), 화면에 늘 있는 작은 모달은 미리 그린 모달을 그대로 쓴다.

화면에 버튼으로 놓을 때:

```php
['id' => 'b2n8x4q', 'component' => 'block.modal-trigger', 'colspan' => 3, 'settings' => [
    'label' => 'lang:Select', 'source' => 'articles/list', 'mode' => 'manage',
    'params' => ['filter' => ['board_id' => '{key}']],   // 고정값, 또는 {key} = 화면이 연 레코드의 키
    'reload' => 'r4m8t2q',                                // 바뀐 것이 있으면 새로 그릴 목록
]],
```

- 그 화면을 열 권한이 없으면 버튼을 그리지 않는다. `{key}` 를 채울 수 없는 화면이거나 모르는 `{…}` 이면 조건 없이 전체를 보여 주지 않도록 역시 그리지 않고 error 로그를 남긴다.
- 닫히면 버튼에서 `modalClosed` 이벤트가 난다(`e.detail` 은 `open()` 의 결과).

### 7-4. 레코드 고르기 칸 (`field.record-picker`)

```php
['field' => 'company_id', 'label' => 'lang:company.company_name', 'rules' => 'trim|required', 'type' => 'text', 'subtype' => 'record-picker',
 'picker' => ['source' => 'companies/list', 'model' => 'Model_Company', 'text' => 'company_name', 'where' => ['company_type' => 'A']]],
```

- 저장되는 값은 고른 행의 식별자뿐이다. 글자(`text`)는 보여 주기만 하고, 수정 화면에서는 `source` 의 API 에서 단건을 읽는다(볼 수 없거나 지운 행이면 식별자가 보인다).
- **저장 때 서버가 다시 본다**: `picker.model` 에 그 식별자의 행이 `where` 까지 맞게 있어야 한다. 아니면 422 `in_list`([form.md](form.md) 6-3). 이미 저장된 값은 통과한다. `model` 이 없으면 어떤 값도 받지 않는다.
- `where` 는 목록의 조건으로도 쓰여 브라우저에 보인다. 비밀 값을 적지 않는다.
- 고를 목록을 열 권한이 없으면 고르기 버튼이 없다. 값은 그대로 보인다.
- 기본 그룹의 칸 하나, 값 하나만 된다. 그룹(리피터)·검색 폼·여러 개 고르기는 아직 없다. 목록·상세 화면에서 이 칸은 식별자로 보이므로 글자가 필요하면 API 가 이름을 함께 준다.

### 7-5. 로그 목록 (`block.log-list`)

`category: list`·`type: log` 메서드의 화면(오류 로그·사용자 접근 로그)은 이 블록 하나다. 검색 폼·새로고침·자동 갱신(Play/Stop)·쪽 번호까지 한 블록이고, 검색 폼은 블록 안에 딸려 `{id}-filter`(로그 화면에서는 `list-filter`)가 된다.

| settings | 뜻 | 기본 |
|---|---|---|
| `resource`·`method` | **어느 로그인지.** API 는 늘 `{class}/{method}` 다. 비우면 이 화면의 로그, 없으면 그 리소스의 첫 로그 메서드 | |
| `display` | `list`(왼쪽 선)·`timeline`(점) | `list` |
| `badge` | 색 배지로 보일 필드. `message`·`time`·`flag`(색)는 정해져 있다 | `level` |
| `details` | 아래 칸으로 보일 필드들(항목의 `display` 가 `d-none` 이면 숨김) | `[]` |
| `limit`·`interval` | 한 쪽의 행 수(10·25·50·100), 자동 갱신 간격(ms) | 10 · 5000 |
| `filterConfig`·`title` | 검색 폼 설정 이름(없으면 `filter_{class}_{method}_config`), 카드 제목 | |

- 같은 이름(`resource`·`method`·`title` 빼고)을 로그 메서드의 `properties` 에 적으면 그 화면의 값이 된다. 두 화면의 차이는 `method_list_log_error_config`·`method_list_log_access_config` 의 이 값뿐이다.
- **권한**: 다른 화면에 놓으면 **그 로그 화면을 가리키는 메뉴**의 `read` 로 본다. 같은 class 의 다른 로그도 따로 보고, 메뉴가 없는 로그는 시스템 관리자만이다. `isSuper` 인 오류 로그는 시스템 관리자에게만 나간다.
- API 주소·파일 이름·경로를 적는 설정은 없다(적으면 검사기가 `unknown key`). 읽을 파일은 API 가 날짜로만 정한다.
- 로그 내용은 외부에서 들어온 글자다. 항목 템플릿의 `{필드}` 는 이스케이프한 값으로 바뀐다(`flag`·`display` 는 클래스 글자만).
- 새 로그 화면: API 컨트롤러에 `{method}_get`, route 에 `type: log` 메서드, `filter_{class}_{method}_config`, 메뉴. 화면 컨트롤러 함수는 제목·`API_URI` 를 정하고 `$this->list()` 를 부른다. fragment 로 내주려면 `$fragmentMethods` 에 적는다(7-2).
- `new CommonLogList({...})` 를 직접 부르는 화면은 그대로 된다. `BuilderLogList` 는 그것을 이어받아 블록 설정과 요소(`data-log="…"`)를 잇는다. 옛 화면의 요소 id(`#log-list`·`#btn-play` 등)와 `window.errorLogList` 는 없다 → `BuilderWidgets.get('list-log')`.

### 7-6. 전용 관리 화면의 블록 (`block.menu-list`, `block.menu-auth`)

```php
['id' => 'h3v9c1s', 'component' => 'block.menu-list'],
['id' => 'd6p2w8n', 'component' => 'block.menu-auth', 'settings' => ['title' => 'lang:Menu Auth', 'buttons' => ['resetDB' => false]]],
```

| 컴포넌트 | 원래 화면 | 딸린 블록 | settings |
|---|---|---|---|
| `block.menu-list` | `system/menuList` | 옆 폼 `{id}-form` | `title` |
| `block.menu-auth` | `system/menuAuth` | 등급 검색 폼 `{id}-filter` | `title`, `buttons`(화면의 `fillDefault`·`resetDB` 를 `false` 로 끔) |

- **화면이 정해져 있다**: 정의의 `screen` 이 리소스·메서드·API 를 정하고, 설정에 `resource`·`method`·`api` 를 적어도 쓰지 않는다(검사기는 모르는 키로 error). 그 화면이 `route_config` 에 없어도 error 다.
- **권한은 원래 화면을 여는 것과 같다**(`canSeeScreen()`): 메뉴 관리는 시스템 관리자(`isSuper` 메뉴)만, 메뉴 권한은 그 메뉴가 보이는 사람만. 7-1 의 `read` 기준이 아니다 — 이 메뉴의 기본 권한에는 `read` 자리가 없다. 가리키는 메뉴가 없으면 시스템 관리자만이고, 같은 `system` 클래스의 다른 화면에 놓아도 그 화면의 권한을 빌리지 않는다. 막히면 HTML·설정·스크립트가 모두 없다.
- **fragment**: `system/menuList`·`system/menuAuth` 로 부른다(`System::$fragmentMethods`). 메뉴 관리는 안에 옆 폼(오프캔버스)이 있어 `layout.allowed` 가 `page`·`fragment` 뿐이다. 메뉴 권한은 `mode` 를 보지 않고, 식별자가 둘이라 `pick` 은 400 이다.
- **메뉴 관리 화면의 DOM**: 버튼은 `[data-menu-action]`, 트리는 `[data-menu-tree="edit|config|cached|db"]` 로 블록 안에서만 찾는다. 옛 id(`menuContainer`·`saveMenuBtn` 등)는 없다. 스타일은 `body[data-class][data-method]` 대신 `.builder-menu-list` 에 건다.
- 메뉴를 바꾸는 버튼(순서 저장·초기화·캐싱 등)은 옆 메뉴도 바뀌므로 지금처럼 화면 전체를 다시 연다.
- 권한 목록의 버튼 함수(`fillDefaultAuth`·`resetMenuAuthDB`)는 누른 목록을 인자로 받는다. 파트너 권한 화면(`block.list`)도 같은 함수를 쓴다.
- 화면을 준비하는 코드는 `BuilderWebMenuBlockTrait` 하나이고 원래 화면과 블록이 함께 쓴다.

### 7-7. 댓글 (`block.comments`)과 글 상세

레코드 하나의 댓글·답글 목록과 입력 폼이다. 글 상세는 따로 블록을 두지 않고 `block.view` 의 틀 `subtype: article` 이다 — 레코드 하나를 읽어 보여 주는 일이 다른 상세와 같고, 게시글만의 일은 아래 props 로 나타난다.

상세 화면에 딸려 그리기 (메서드 `properties`, `widgets` 의 `block.view` 는 `settings`):

| 키 | 뜻 | 기본 |
|---|---|---|
| `isComments` | 상세 아래에 댓글 블록을 붙인다. id 는 `{상세 id}-comments` | `false` |
| `commentApi` | 댓글 API 이름. 비우면 `comments`(게시글 댓글) | `''` |
| `readApi` | 상세를 열 때 `{식별자: 키}` 를 PUT 할 API (게시글은 `articleRead` — 조회수·읽음. 다른 API 는 `read_apis` 목록에 더한다, resources.md 6-1) | `''` |

혼자 놓기: `['id' => 'c5m2t8n', 'component' => 'block.comments', 'settings' => ['resource' => 'articles', 'key' => 7]]`. `key` 를 비우면 그 화면이 연 레코드다. 공통 settings 와 `commentApi` 를 쓰고, `title` 은 "댓글" 글자를 대신한다.

- **물려받지 않는 것**: `widgets` 에 놓은 상세와 목록의 모달 상세는 화면 메서드의 `isComments`·`readApi` 를 물려받지 않는다. 댓글이나 열람 기록이 필요하면 그 블록의 settings 에 적는다. 화면 자체의 fragment(`articles/fragment/view`)는 화면과 같다.
- **권한**: 댓글이 달린 레코드의 상세를 볼 수 있어야 한다 — `block.view` 와 같은 검사(다른 리소스면 그 메뉴의 `read`). 볼 수 없으면 HTML 도 설정도 없다. **댓글 API 의 권한은 따로다**: `api/Comments` 는 글 메뉴의 `read` 를 본다([api-hooks.md](api-hooks.md)). 블록을 숨기는 것이 API 를 막지는 않는다.
- **다른 리소스에 붙이기**: 댓글 API 는 `{식별자}={키}` 로 조회하고 같은 이름의 칸으로 저장한다(예: `products` 는 `product_id`). 그래서 식별자가 하나인 리소스만 되고, 기본 `comments` 는 식별자가 `article_id` 일 때만 쓴다. 아니면 댓글을 그리지 않고 error 로그를 남긴다(검사기도 error). 새 댓글 API 의 목록은 그 조건이 없으면 거절하게 만든다 — 목록 API 는 모르는 조건을 버리고 전체를 준다.
- 응답 모양은 `api/Comments` 와 같아야 한다: `comment_id`·`content`·`created_dt`·`creater{name, id}`·`mine_yn`·`is_admin`·`reply_list`. `editable_yn`(고칠 수 있는지)·`removable_yn`(지울 수 있는지)은 없으면 `mine_yn` 으로 본다.
- **수정과 삭제**(`api/Comments`): 자기 댓글은 누구나. 관리자 화면 등급이 아닌 사람(회원, 지운 계정)이 쓴 댓글·답글은 **관리자(`USR001`)가 글 메뉴의 `read` 만으로 고치고 지운다**. 파트너(`USR002`)와 프로젝트가 더한 등급은 글 메뉴의 `delete` 가 있을 때 지우기만 한다(2026-12-28 결정). 관리자끼리는 서로 고치거나 지울 수 없고 시스템 관리자는 모두 된다. 고쳐도 글쓴이는 그대로이고, 사용자 페이지에 관리자가 고쳤다는 표시는 없다. 화면은 `editable_yn`·`removable_yn` 이 참인 댓글에만 버튼을 둔다.
- 댓글 내용·작성자는 사용자가 쓴 글자라 이스케이프해 넣는다. 글 본문은 틀이 `article` 이고 form 설정의 `subtype` 이 `quill` 인 칸(저장 때 서버가 정화)만 HTML 로 넣고(`VIEW_HTML`), 나머지는 글자다.
- 요소는 `data-comment="…"` 로 찾는다. 옛 id(`#formComment`·`#comment-container`·`#comment-list` 등)와 전역 함수(`getCommentList()`·`setCommentList()` 등)는 없다 → `BuilderWidgets.get('view-detail-comments').reload()`.

### 7-8. 시스템 설정·시스템 코드 (`block.system-config`, `block.system-code`)

```php
['id' => 'n5t8r2k', 'component' => 'block.system-config'],
['id' => 'v1x7b4m', 'component' => 'block.system-code', 'settings' => ['title' => 'lang:SysCode']],
```

| 컴포넌트 | 원래 화면 | 딸린 블록 | settings |
|---|---|---|---|
| `block.system-config` | `system/sysCfg` | 환경값 폼 `{id}-form`, 카테고리 폼 `{id}-big` | `title` |
| `block.system-code` | `system/sysCode` | 코드 목록 `{id}-list`와 그 옆 폼 `{id}-side`, 대분류 폼 `{id}-big` | `title` |

- 화면 고정·권한·fragment 규칙은 7-6 과 같다: 정의의 `screen` 이 리소스를 정하고, `canSeeScreen()` 으로 원래 화면의 메뉴를 본다. 두 메뉴는 `isSuper` 라 시스템 관리자만이고, 메뉴 권한 행이 DB 에 있어도 블록·fragment 로는 나가지 않는다. 안에 옆 폼이 있어 `layout.allowed` 는 `page`·`fragment` 뿐이고 `pick` 은 400 이다. 딸린 블록은 따로 부를 수 없다(404).
- `isSuper` 를 푼 프로젝트에서 메뉴가 보이는 다른 등급에는 지금 화면처럼 환경값·카테고리와 대분류의 등록·수정·삭제 버튼이 없다. 코드 목록의 등록·행 버튼은 그 메뉴의 권한을 따른다.
- **가려 보이는 환경값**(`cfg_type` 이 `password`)은 원래 화면과 같이 `type="password"` 칸의 값으로 HTML 에 한 번 나간다 — 눈에만 가려지고 소스에는 보인다. `common.WIDGETS` 에는 환경값을 넣지 않는다. 이 화면을 볼 수 있는 사람은 값을 알 수 있다고 보고 메뉴를 열어 준다.
- **DOM**: 시스템 설정의 버튼은 `[data-config-action="add|edit|delete|addBig|editBig|deleteBig"]` 다. 목록의 버튼 클래스(`edit-record` 등)를 쓰면 같은 화면에 놓인 목록이 자기 행 버튼으로 받으므로 쓰지 않는다. 시스템 코드의 대분류 버튼은 route 설정 `buttons` 의 `classes`(`edit-big-cd`·`delete-big-cd`)로 찾는다. 탭 id 는 `{id}-tab-…`, 환경값 칸 id 는 `{id}-{키}`, 값 선택 상자는 `{폼 id}-cfg_val-select`(옛 `navs-justified-…`·`cfgValSelect` 는 없다).
- 고른 대분류는 블록의 `API_PARAMS.big_cd` 이고 목록·폼이 같은 값을 읽는다(`owner` 를 따라감). 다른 화면에서는 `common.API_PARAMS` 를 바꾸지 않는다.
- 탭과 환경값은 서버가 그리므로 저장·삭제 뒤에는 지금처럼 화면 전체를 다시 연다. 시스템 설정은 보던 탭을 블록마다 기억한다(`sessionStorage` 의 `{id}-tab`).
- 화면을 준비하는 코드는 `BuilderWebSystemBlockTrait` 하나이고 원래 화면과 블록이 함께 쓴다.

### 7-9. 엑셀 가져오기 (`block.excel-import`)

```php
['id' => 'x7k2p9d', 'component' => 'block.excel-import', 'settings' => ['resource' => 'products', 'title' => 'lang:Import products']],
```

샘플 내려받기·파일 고르기·미리보기(칸 수정)·검증·저장이 한 블록이다. 엑셀 화면(`{class}/excel`)도 이 블록 하나이고, 헤더 설정과 흐름은 [view-excel.md](view-excel.md) Part 2.

| settings | 뜻 |
|---|---|
| `resource`·`method` | 어느 리소스의 엑셀 화면인지. `method` 를 비우면 그 리소스의 첫 엑셀 메서드(이름이 `excel` 이거나 `category: excel`). 없으면 그리지 않는다 |
| `title` | 카드 제목. 비우면 "{메뉴 이름} 엑셀 업로드" |
| `api` | API 이름이 클래스 이름과 다를 때 |

- **헤더 설정(`config`)은 고를 수 없다.** 받을 필드는 API 가 `excel_{class}_config`(없으면 form 설정)로 정하고 샘플 파일도 class 마다 하나라, 블록만 다른 헤더를 쓰면 그 열이 말없이 버려진다.
- **권한**: 그 리소스 메뉴의 `import` 자리가 있어야 한다. 자기 리소스의 다른 화면에 놓아도, fragment 로 불러도 같고, 없으면 HTML·설정·스크립트·샘플 주소가 모두 없다. 엑셀 화면을 가리키는 메뉴가 따로 있으면 그 메뉴로 본다. 그 화면이나 기준 화면을 가리키는 메뉴 없이 같은 class 의 다른 메뉴만 있으면 시스템 관리자만이다. 저장·검증·샘플 지우기 API 는 요청마다 `import` 를 다시 본다.
- **fragment**: `{class}/fragment/excel`. 엑셀 메서드의 `layout.allowed` 기본값은 `page`·`fragment` 뿐이다(모달 403) — 저장하면 화면을 다시 열고, 파일을 읽는 SheetJS(`XLSX`, cdnjs)는 외부 주소라 fragment 의 `assets` 에 실리지 않는다. 끼울 화면이 SheetJS 를 싣고 있어야 하고, 없으면 파일을 고를 때 오류로 알린다. `widgets` 로 놓은 화면은 저절로 싣는다.
- **파일 내용은 사용자가 쓴 글자다**: 표는 `textContent`·`value` 로만 만들고, 오류 알림은 이스케이프한다. 값이 맞는지와 에디터 칸의 HTML 정화는 저장할 때 API 가 한다.
- 칸 수정은 `jquery.tabledit` 대신 블록이 직접 한다(누르면 입력 칸, Enter·Tab 확정, Esc·바깥 누르기 되돌리기 — 전과 같음). 그 라이브러리는 칸의 글자를 HTML 로 다시 넣고, 확정할 때마다 표 내용을 지금 화면 주소로 POST 하고, 문서에 건 이벤트를 지울 수 없었다. 파일은 남아 있다.
- 요소는 `data-excel="…"` 로 찾는다. 옛 id(`#inline-editable`·`#excelFile`·`#excelFormSubmit` 등), 전역 `excelHeaders`·`resetExcelFile()`·`validateData()` 등은 없다 → `BuilderWidgets.get('excel-import')`. 스타일은 `[data-method="excel"]` 대신 `.builder-excel-import` 에 건다.

### 7-10. 달력·차트 (`block.calendar`, `block.chart`)

```php
['id' => 'k8d3m1z', 'component' => 'block.calendar', 'settings' => [
    'resource' => 'articles', 'start' => 'created_dt', 'title_field' => 'subject',
    'color' => 'open_yn', 'colors' => ['N' => 'secondary'],
]],
['id' => 'q4w7c2h', 'component' => 'block.chart', 'colspan' => 6, 'settings' => [
    'resource' => 'articles', 'title' => 'lang:Recent Articles', 'type' => 'line', 'group' => 'created_dt', 'unit' => 'day', 'period' => 14,
]],
```

공통 settings(7-1)에 더해:

| 달력 | 뜻 |
|---|---|
| `start` (필수) | 시작 칸. 메인 표의 date·datetime·timestamp |
| `end` | 종료 칸. 날짜 칸이면 그날까지 포함. 비었거나 시작보다 앞인 행은 시작만 |
| `title_field` (필수) | 일정에 보일 칸. 목록 API 응답의 값(`transformView` 를 거친 것)이라 계산한 칸도 된다. `title` 은 카드 제목이다 |
| `color`, `colors` | 색을 정할 칸과 `[값 => 색]`. 색은 `primary`·`secondary`·`success`·`info`·`warning`·`danger`, 없는 값은 `primary` |
| `view` | 처음 보일 모양 `month`(기본)·`list` |
| `viewConfig` | 누르면 띄울 모달 상세의 설정. 비우면 그 목록 화면의 것 |

| 차트 | 뜻 |
|---|---|
| `type` (필수) | `line`(날짜만)·`bar`(날짜면 세로, 아니면 가로)·`donut`(전체에서 차지하는 몫) |
| `group` (필수) | 묶을 칸. 메인 표의 칸 |
| `unit`, `period` | `day`·`month` 면 날짜 칸을 그 단위로 묶어 오늘까지 최근 `period` 개(기본 30일·12달, 최대 92·36). 행이 없는 날도 0 으로 나온다 |
| `limit` | `unit` 이 없을 때 큰 것부터 몇 묶음(기본 10, 도넛 7, 최대 30·도넛 8). `count`·`sum` 은 나머지를 "그 밖"으로 더한다 |
| `aggregate`, `field` | `count`(기본)·`sum`·`avg` 와 그 숫자 칸. 도넛에는 `avg` 를 쓸 수 없다 |
| `where` | 세는 행의 조건 `[칸 => 값 하나나 목록]`. 통계 카드와 같다(7-11) |

- **데이터 API** 는 가리키는 리소스 API 의 `GET {api}/widgetData?source={class}/{method}/{widget id}` 하나다(`BuilderApiWidgetTrait`). 브라우저는 블록 이름과 달력의 기간(`start`·`end`, 최대 62일)만 보내고, 칸·집계 방식·행 수는 API 가 **서버 설정에서 다시 읽는다**. 다른 이름의 값이 있으면 400, 설정에 없는 블록이나 다른 리소스의 블록이면 404. 컨트롤러가 실행 중에 `widgets` 를 바꾼 블록은 찾지 못한다.
- **어떤 행인가**: 목록 API 와 같은 조건이다 — 데이터 범위(`getDataScope`) → `beforeList` → 데이터 범위, 삭제·미사용 행 제외는 모델의 `where()`. 집계도 같은 조건의 행만 센다(`MY_Model::getAggregateList()` 가 모델의 `getList()` 를 그대로 지나 조인·조건을 함께 쓴다).
  - `getDataScope()` 의 기본은 제한 없음이고, 메뉴 권한의 `scope_cd` 는 템플릿 코드가 읽지 않는다. 범위를 `getDataScope()`·`beforeList()` 로 구현한 프로젝트에서만 목록과 함께 달력·차트도 좁아진다.
  - 행마다 가리는 일(`transformView` 의 마스킹)은 **차트의 묶음 이름에는 걸리지 않는다**. 가려 보이는 칸을 `group` 에 쓰지 않는다. 달력의 제목·색에는 걸린다.
  - `list`·`executeList`·`afterList` 를 다시 만든 엔티티(메뉴 권한 등)는 목록의 행이 모델 조회와 달라 400 이다. 같은 행을 준다고 확인했으면 API 컨트롤러에 `protected bool $allowWidgetData = true;`.
- **권한**: 두 블록은 자기 리소스에서도 그 메뉴의 `read` 가 있어야 하고, API 도 `read` 를 본다(목록 GET 은 메뉴 표시만 봄). 없으면 HTML 도 설정도 없고 API 는 403. 목록을 끈 리소스(`disabledEndpoints` 의 `index_get`)는 404.
- **쓸 수 없는 칸**: 비밀번호·API 키 등(`deniedRequestFields`·`hiddenResponseFields`·`hiddenListFields`, form 의 `type password`)과 메인 표에 없는 칸, 종류가 안 맞는 칸(합계인데 글자 칸 등)은 400 과 error 로그. 이름과 키끼리의 관계는 `get_widget_data_errors()` 하나를 검사기·화면·API 가 함께 쓰고, 표가 있어야 아는 것(칸의 유무·종류)은 API 만 본다 — 검사기는 그 리소스의 form·list·view 설정에 없는 칸을 warning 으로 알린다.
- **달력의 상세**는 `{id}-modal` 이고 7-2 의 fragment 를 `BuilderModal` 로 띄운다. 상세를 줄 수 없으면(상세 설정 없음, `layout.allowed` 에 `modal` 없음, 컨트롤러가 화면 함수를 직접 만듦) 일정을 누를 수 없다. 등록·끌어 옮기기는 없다. 한 번에 500건까지 보이고 넘치면 알린다(`$calendarLimit`).
- **응답**: `data[0]` 이 달력 `{events: [{key, title, color, start, end, allDay}], truncated}`, 차트 `{points: [{label, value}], others, truncated}`. 이름은 글자 그대로다. ApexCharts 는 범례와 풍선 도움말을 HTML 로 넣으므로 `BuilderChart` 가 그 두 곳에서 이스케이프한다 — 차트 옵션을 더할 때도 지킨다.
- 라이브러리(`vendor/libs` 의 fullcalendar 6.1.11, apex-charts 3.28.3)는 블록이 있는 화면에서만 읽는다. 다시 부르기는 `BuilderWidgets.get(id).reload()`.

### 7-11. 통계 숫자 카드 (`block.stat`)와 관리자 대시보드

```php
['id' => 'n5d8v1x', 'component' => 'block.stat', 'colspan' => 3, 'settings' => [
    'resource' => 'articles', 'title' => 'lang:New Articles', 'icon' => 'ri-quill-pen-line',
    'date' => 'created_dt', 'unit' => 'day', 'period' => 30,      // 빼면 전체
]],
['id' => 'v3k9p2r', 'component' => 'block.stat', 'colspan' => 3, 'settings' => [
    'resource' => 'articles', 'title' => 'lang:Sum', 'aggregate' => 'sum', 'field' => 'view_count',
]],
```

공통 settings(7-1)에 더해:

| 키 | 뜻 |
|---|---|
| `aggregate`, `field` | `count`(기본)·`sum`·`avg` 와 그 숫자 칸. 차트와 같다 |
| `unit`, `period` | `day`·`month` 면 오늘까지 최근 `period` 개만 센다(기본 30일·12달, 최대 92·36). 차트와 같다. 카드에 "최근 30일" 이 붙는다 |
| `date` | 그때 볼 날짜 칸(메인 표의 date·datetime·timestamp). `unit` 과 함께만 적는다 |
| `icon` | Remix 아이콘 클래스 하나(`ri-…`) |
| `where` | 세는 행의 조건 `[칸 => 값 하나나 목록]`. 모양은 `public.where`([resources.md](resources.md) 9장)와 같다. 여러 칸은 모두 맞아야 한다 |

```php
['id' => 'w2t6h9c', 'component' => 'block.stat', 'colspan' => 3, 'settings' => [
    'resource' => 'enrollments', 'title' => '접수 대기', 'where' => ['status' => 'wait'],
]],
['id' => 'p7b3n5k', 'component' => 'block.stat', 'colspan' => 3, 'settings' => [
    'resource' => 'enrollments', 'title' => '인원(취소 제외)', 'aggregate' => 'sum', 'field' => 'people', 'where' => ['status' => ['wait', 'done']],
]],
```

- 데이터 주소·행 조건·권한·쓸 수 없는 칸·로그를 남기지 않는 것은 **차트와 같다**(7-10). 응답은 `{value}` 이고, 행이 없으면 건수·합계는 0, 평균은 `null`(화면에는 `-`). 틀린 설정은 `get_widget_data_errors()` 가 검사기·화면·API 에서 함께 막는다.
- **링크**: 카드를 누르면 그 리소스의 목록 화면으로 간다. 화면을 열 때와 같은 기준으로 열 수 있을 때만 붙고(메뉴 없는 리소스는 시스템 관리자만), 지금 화면 자신을 가리키면 붙지 않는다. 기간을 정한 카드도 목록은 거르지 않은 채로 연다.
- **조건 `where` 는 좁히기만 한다.** 데이터 범위·`beforeList`·삭제 제외를 지난 행을 바깥에서 한 번 더 거르므로(`MY_Model::getAggregatePDO()`), 모델에 `or` 조건이 있어도 행이 늘지 않는다. 값은 서버 설정에서만 읽고 브라우저로 보내지도, 요청에서 받지도 않는다.
  - 칸은 그 리소스 메인 표의 칸만. 없는 칸은 표가 있으면 `resource_check`·`resource_apply`·`resource_create` 가 error 로, 화면에서는 400 으로 막는다. 비밀번호·이메일·전화처럼 감추는 칸은 쓸 수 없다. 숫자만 보여도 값을 알아낼 수 있기 때문이다.
  - 숫자 칸의 값은 숫자만 받는다. DB 가 `''` 나 `'abc'` 를 0 으로 읽어 값이 0 인 행을 세기 때문이다. 글자 칸은 빈 글자도 된다.
  - "아닌 것"·범위·`or` 는 없다. "취소를 뺀" 은 남길 값을 모두 적는다. 새 상태가 생기면 여기에도 더한다. 빈 값(`NULL`)은 고를 수 없다. 그보다 복잡하면 그 조건을 `beforeList()` 에 둔 API 를 `resource`(또는 `api`)로 가리킨다.
  - 카드의 링크는 조건을 넘기지 않는다. 목록은 거르지 않은 채로 열린다.
- 엔드포인트를 스스로 좁힌 API(`checkApiPermission()` 에서 목록만 여는 `userApprovals` 등)는 `widgetData` 도 403 이라 카드에 오류가 보인다. 쓰려면 그 API 에서 `widgetData` GET 을 연다. 승인 대기 수는 머리글 알림에 이미 있어 대시보드에 넣지 않았다.

**대시보드**(`dashboard/view`): 새 게시글(최근 30일)·전체 게시글·업체·관리자 카드 → 날짜별 게시글 차트 → 최근 게시글·최근 업체 목록. 권한이 없는 블록은 빠지고, 하나도 남지 않으면 안내가 보인다. 파생 프로젝트가 리소스를 `route_config` 에서 빼면 그 블록만 빠지지만 열 때마다 error 로그가 남고 `resource_check` 가 error 로 알리므로, 대시보드의 그 항목도 지운다.

### 7-12. 구역과 반응형 (`sections`, `colspan`, `hide`)

```php
'sections' => [
    ['id' => 'q7m2kd1', 'width' => 'full', 'background' => 'primary-soft', 'space' => 'lg'],
    ['id' => 'b3x8p0a', 'hide' => ['base']],
],
'widgets' => [
    ['id' => 'k3f9a2x', 'component' => 'block.list', 'section' => 'b3x8p0a', 'colspan' => ['base' => 12, 'lg' => 7], 'settings' => [...]],
],
```

- `widgets` 는 평평한 목록 그대로이고 구역은 `section` 으로 가리키기만 한다. fragment·`widgetData`·덮어쓰기 층은 지금처럼 widget id 로 찾고 구역을 보지 않는다.
- `sections` 를 적지 않은 화면은 전과 같은 HTML 이다. 적으면 구역마다 `<section class="builder-section …" data-section="{id}">` 안에 12칸 한 줄을 둔다. 구역 안의 순서는 `widgets` 의 순서다.
- `section` 을 적지 않으면 첫 구역. **없는 구역을 가리키면** 그 블록을 화면에 그리지 않고 error 로그(검사기 error). 남은 블록이 없는 구역은 그리지 않는다.

| 구역 키 | 값(첫째가 기본) |
|---|---|
| `id` (필수) | 화면 안에서 하나뿐인 이름. widget id 와 같은 모양이고 서로 겹쳐도 된다 |
| `width` | `base`·`narrow`·`full` |
| `background` | `none`·`primary`·`primary-soft`·`muted`·`dark` |
| `space` | `base`·`none`·`sm`·`lg` |
| `hide` | 아래와 같음 |

이름은 `builder-section-width-full` 같은 클래스로만 나간다. 실제 색·여백·폭은 web 에서 `public/assets/web/css/theme.css` 가 토큰(7-14)으로 정한다. 관리자 화면에는 모양이 없다. 색 코드·길이·`style` 은 받지 않는다. 이름을 더할 때는 `SECTION_OPTIONS`(`builder_widget_helper.php`), `schemas/route.php` 의 `section`, `theme.css` 를 함께 고친다(시험이 견준다).

| 폭 이름 | 구간 |
|---|---|
| `base` | 768px 미만 |
| `md` | 768~991px |
| `lg` | 992px 이상 |

- `colspan` 정수는 지금 뜻 그대로다: 768px 부터 그 칸수, 그 아래는 한 줄. `{base, md, lg}` 에서 적지 않은 폭은 더 좁은 폭의 값을 잇고, `base` 가 없으면 12 다.
- `hide` 는 적은 구간에서만 숨긴다(이어지지 않는다).
- **`hide` 는 권한이 아니다.** CSS 로 숨길 뿐 HTML·설정·데이터 요청은 그대로 나가 소스에서 보인다. 볼 수 없어야 하는 것은 메뉴 권한이나 `access` 로 막는다.

### 7-13. 블록 정의: `kind`·`platforms`·새 블록 더하기

**리소스가 없는 블록은 정의 파일과 뷰만 더한다.** 빌더 코드는 고치지 않는다.

```php
// config/extra/{플랫폼}/components/block.notice.php   (템플릿 공용은 config/extra/builder/components/)
return [
    'name' => 'block.notice', 'title' => 'Notice', 'description' => 'One line of text.', 'category' => 'text', 'version' => 1,
    'kind' => 'static',
    'platforms' => ['web'],                                  // 없으면 모든 플랫폼
    'props' => ['text' => ['type' => 'lang', 'required' => true]],
    'render' => ['path' => 'block', 'view' => 'block_notice'],
    'save' => [],
];
```
```php
// views/{플랫폼}/layout/block_notice.php   (공용은 views/builder/layout/)
<p data-widget="<?=$blockId?>"><?=html_escape($settings['text'] ?? '')?></p>
```

- 뷰가 받는 값: `$blockId`(요소의 `data-widget` 에 넣는다), `$settings`(정의의 `props` 에 있는 키만), `$blockTitle`, `$platformName`. **값의 모양은 화면을 그릴 때 검사하지 않는다**(검사기만 본다) — 뷰가 이스케이프하고, 주소·HTML 처럼 위험한 값은 뷰나 준비 함수가 다시 본다.
- **PHP 준비가 필요하면** 정의에 `'prepare' => 'recent_news'` 를 적고 컨트롤러(보통 그 플랫폼의 `Common` 이나 거기에 붙인 trait)에 `protected function prepareBlockRecentNews(array $settings, string $id): ?array` 를 만든다. 돌려준 배열이 뷰의 변수가 된다(위의 이름은 바꿀 수 없다). `null` 이면 HTML 도 설정도 만들지 않는다. 화면·fragment 가 같은 함수를 지난다. `addWidgetVars($id, …)`·`$this->addJS` 도 여기서 한다.
- 블록의 JS 가 필요하면 `BuilderWidgets.register('block.notice', …)`. 스크립트는 화면이나 준비 함수가 싣는다.
- **`static` 블록은 화면을 연 사람 모두에게 보인다.** 다른 리소스의 자료를 보이는 블록은 준비 함수가 공개 여부를 본다.
- 다른 `kind`(`list`·`form`·`calendar` 등)는 `BuilderWebBlockTrait` 에 준비·권한 코드가 있는 종류다. 정의의 `kind` 로 그 종류를 골라 뷰만 다른 블록을 만들 수 있다. 새 `kind` 를 더하는 것은 빌더 코드를 고치는 일이다.
- **시각 빌더에서 넣게 하려면**(web) 정의에 `controls` 를 더하고 `resource_check web` 으로 본다. 이름은 새 파일 `language/{언어}/builder/component_web_lang.php` 에 적는다. 템플릿의 `component_lang.php` 와 같은 모양이고, 템플릿 블록의 이름도 칸마다 덮는다. 템플릿 파일을 고치지 않으므로 동기화할 때 부딪히지 않는다. 이름이 없으면 정의의 `title` 과 prop 이름으로 보인다.
  ```php
  // 정의에 더함
  'controls' => ['groups' => ['content' => ['text']], 'sample' => ['text' => 'Notice']],
  // language/korean/builder/component_web_lang.php
  $lang['component'] = [
      'block.notice' => ['title' => '알림', 'description' => '한 줄 안내', 'props' => ['text' => ['label' => '알릴 글']], 'sample' => ['text' => '알릴 글을 적습니다.']],
  ];
  ```
- 플랫폼 폴더에서 `block.*` 정의를 통째로 바꾼 v4 프로젝트는 그 파일에 `kind` 를 더해야 한다. 없으면 권한 검사를 고를 수 없으므로 그리지 않고 error 로그를 남긴다.

**어떤 뷰를 그리는지는 정의만 정한다.** 화면 설정의 `component` 는 읽어 둔 정의의 이름과 같아야 하고, 뷰 이름은 그 정의의 `render.view`(`block_` 로 시작하는 영소문자·숫자·`_`)다. 뷰 파일 이름의 일부가 되는 `settings.subtype`·`formSubType` 은 정의의 enum(없으면 영소문자·숫자·`_`·`-`)이 아니면 그 블록을 그리지 않는다.

**`platforms`** 밖에서 쓰면 검사기 error 이고, 화면은 그 블록을 빼고, fragment 는 403, `widgetData` 는 404 다. `widgets` 없이 그 블록으로 그리는 화면(`type: log` 목록, `excel`, 메뉴·시스템 관리)도 404 다. 관리자에게도 같다. 템플릿에서 `['admin']` 인 것은 `block.menu-list`·`menu-auth`·`system-config`·`system-code`·`log-list`·`excel-import` 다. 이 검사는 화면을 막는 것이고, 로그·엑셀 API 자체는 전처럼 각자의 권한으로 막는다.

### 7-14. 스타일 토큰 (web)

사용자 페이지의 색·글꼴·여백·둥글기는 `config/extra/web/web_theme_config.php` 한 곳에서 바꾼다.

| 묶음 | 이름 | 받는 값 |
|---|---|---|
| `color` | `primary`·`primary-soft`·`background`·`muted`·`dark`·`heading`·`text`·`border` | `#rgb`·`#rrggbb` |
| `font` | `family` | 글꼴 이름을 쉼표로 |
| | `base`·`h1`·`h2`·`h3` | 길이(0 제외) |
| `space` | `gutter`(화면 좌우), `sm`·`base`·`lg`(구역 `space`) | 길이 |
| `radius` | `base`(카드)·`button` | 길이 |

- 길이는 `0` 또는 `px`·`rem` 이고, `['base' => …, 'lg' => …]` 로 992px 부터 다른 값을 줄 수 있다(`base` 필수). 색과 글꼴 이름은 폭마다 나누지 않는다.
- 화면에는 head 의 `<style>` 한 곳에 `--b-{묶음}-{이름}` 과 이어진 Bootstrap 변수(`--bs-primary` 등)로 나간다. 그 변수를 쓰는 모양은 `public/assets/web/css/theme.css`, 프로젝트가 더하는 CSS 는 그 뒤의 `web/css/style.css` 다.
- **검사는 그릴 때가 마지막이다.** `get_theme_css()`(`builder_theme_helper.php`)는 형식에 맞는 값만 다시 만들어 적고, 틀리거나 없는 값은 기본값(`THEME_TOKENS`)으로 낸다. 설정 검사기·개발 화면 경고는 같은 함수로 error 를 알린다. 값이 다른 곳에서 와도 이 함수에 넘기면 된다.
- 버튼 글자색(`--b-color-on-primary`)·`dark` 위의 글자색·마우스를 올린 색은 계산한다. 어떤 색을 골라도 대비 4.5 를 넘는다. `text`·`heading`·`primary`(링크 글자)가 밝은 배경 셋 위에서 4.5 보다 낮으면 검사기가 warning 을 낸다.
- 이름을 더하려면 `THEME_TOKENS` 에 넣고 `theme.css` 에서 쓴다. 편집기에 보일 이름은 `language/*/builder/editor_lang.php` 의 `site.tokens` 다(빠지면 시험이 알린다).
- **편집기에서 고치기**: `/admin/pageEditor` 의 "사이트 모양". 초안으로 저장되고, 파일에는 [resources.md](resources.md) 11장의 `resource_apply web _site` 로만 들어간다. 편집기의 "기준값으로" 는 `THEME_TOKENS` 의 값이다. 이 파일도 값만 적어야 고칠 수 있다(7-16 과 같다).

**블록 props 는 토큰 이름만 받는다.** `ref: token` 은 `color` 의 이름이고, 다른 묶음은 `token_ref` 를 함께 적는다.

```php
'props' => ['background' => ['ref' => 'token'], 'gap' => ['ref' => 'token', 'token_ref' => 'space']],
```

`static` 블록의 값은 그릴 때 schema 로 보지 않으므로 뷰가 `is_theme_token('color', $value)` 로 다시 보고 `builder-…-{이름}` 같은 클래스로 낸다. `style` 속성에 넣지 않는다.

진한 구역(`primary`·`dark`) 안에서는 `theme.css` 가 글자·링크·버튼 색을 뒤집고, 그 안의 `.card` 는 원래 색으로 되돌린다. 새 블록의 CSS 는 `--b-color-primary` 대신 자리에 따라 바뀌는 `--b-accent`(링크·강조)·`--b-button-*` 와 `--bs-body-color`·`--bs-heading-color` 를 쓴다.

### 7-15. 정적 블록 (`block.text`·`image`·`button`·`repeat`)

설정에 적은 것만 그린다. 스크립트가 없어서 이 블록만 있는 사용자 페이지에는 빌더 스크립트가 붙지 않는다.

```php
'sections' => [['id' => 'hero', 'background' => 'primary-soft', 'space' => 'lg'], ['id' => 'items']],
'widgets' => [
    ['id' => 'h3k9d2a', 'component' => 'block.text', 'section' => 'hero', 'settings' => ['title' => '회사 소개', 'level' => 'h1', 'html' => '<p>…</p>', 'align' => 'center']],
    ['id' => 'b7w1x0q', 'component' => 'block.button', 'section' => 'hero', 'colspan' => 6, 'settings' => ['text' => '문의하기', 'url' => '/contact', 'align' => 'end']],
    ['id' => 'b2m8r5t', 'component' => 'block.button', 'section' => 'hero', 'colspan' => 6, 'settings' => ['text' => '전화', 'url' => 'tel:02-123-4567', 'style' => 'outline-primary']],
    ['id' => 'r5n2c8e', 'component' => 'block.repeat', 'section' => 'items', 'settings' => ['columns' => 3, 'items' => [
        ['title' => '빠른 제작', 'text' => "첫 줄\n둘째 줄", 'image' => '/public/uploads/a.jpg', 'alt' => '작업 화면', 'url' => '/works'],
    ]]],
    ['id' => 'i4f6z1u', 'component' => 'block.image', 'section' => 'items', 'settings' => ['src' => '/public/uploads/map.png', 'alt' => '오시는 길 지도', 'width' => 1200, 'height' => 600]],
],
```

| 블록 | props (굵은 것은 필수, 첫 값이 기본) |
|---|---|
| `block.text` | `title`(글자), `level` `h2`·`h1`·`h3`, `html`, `align` `start`·`center`·`end` |
| `block.image` | **`src`**, **`alt`**, `ratio` 없음·`1x1`·`4x3`·`16x9`·`21x9`, `width`+`height`(파일의 px), `link`, `new_tab` |
| `block.button` | **`text`**, **`url`**, `style` `primary`·`outline-primary`·`label-primary`, `align`, `new_tab` |
| `block.repeat` | `items` 또는 `resource`(공개 데이터, 7-17) 중 하나. `items` `[{`**`title`**`, text, image, alt, url, new_tab}]`, `columns` `3`·`1`·`2`·`4`, `card` `card`·`plain`, `level` `h3`·`h2`, `ratio` `16x9`·`1x1`·`4x3` |

- 글자 props 는 모두 이스케이프한다. `lang:` 접두를 받는다. HTML 은 `block.text` 의 `html` 만 받고, 그릴 때마다 `sanitize_rich_html()`(에디터 저장 때와 같은 허용 목록)을 거친다. 그 안의 `tel:` 링크는 지워지므로 `block.button` 을 쓴다. 글 안의 링크·이미지 주소는 아래 규칙이 아니라 그 허용 목록을 따른다: `javascript:` 등은 지워지고, `//호스트` 와 PNG·JPEG·GIF 의 `data:` 는 남는다. 에디터의 정렬 클래스(`ql-align-*`)는 사용자 페이지에 모양이 없다 → `align`.
- **주소**(`src`·`link`·`url`·`image`)는 `is_block_url()` 이 본다: `http(s)://`, `/` 로 시작하는 사이트 안 경로, 링크는 `mailto:`·`tel:`·`#이름` 도. 그 밖(`javascript:`, `data:`, `//호스트`, `아이디@호스트`, 공백·제어 문자·역슬래시·HTML 엔티티가 든 것)은 검사기 error 이고 화면에는 나가지 않는다. `about`·`www.example.com` 처럼 뜻이 둘인 것도 받지 않는다. 바깥 이미지는 `https` 만 보인다(`http` 는 CSP 의 `img-src` 가 막는다).
- 그릴 수 없는 것: 주소가 틀린 이미지·버튼과 글자가 없는 버튼은 HTML 이 없다. 링크만 틀리면 링크 없이 그린다.
- **`alt`**: 장식용이면 `'alt' => ''` 라고 적는다. 빠뜨리면 검사기 error. 링크가 있는 이미지는 비울 수 없다(링크의 이름이 된다).
- 크기: `ratio` 는 칸 폭에 맞춰 자르고, `width`+`height` 는 원본 비율대로 줄인다. 둘 다 이미지를 받기 전에 자리를 잡는다. 아무것도 적지 않으면 밀린다.
- 카드에 `url` 이 있으면 카드 전체가 링크다. `new_tab` 링크에는 `rel="noopener"` 가 붙는다.
- 관리자 화면에서도 그려지지만 이미지 자르기 같은 모양은 `web/css/theme.css` 에만 있다.

**새 정적 블록의 뷰**도 같은 함수(`builder_widget_helper.php`)를 쓴다: `get_block_text($값)` 뒤 `html_escape`, 클래스·태그가 되는 값은 `get_block_option('block.이름', 'prop', $settings)`(정의의 `enum` 에 없으면 `default` — 둘 다 적어야 한다), 주소는 `get_block_url($값[, 'image'])`, 링크는 `get_block_link_attributes($주소, $new_tab)`. 정의에는 `'url_ref' => 'link'|'image'` 를 적어 검사기도 같은 규칙으로 보게 한다.

### 7-16. 위 메뉴와 바닥글 (`block.site-menu`·`block.footer`)

모든 사용자 페이지의 `<main>` 앞뒤에 나온다. 값은 `config/extra/web/web_nav_config.php` 한 곳에 적고, 화면마다 적지 않는다. 관리자 메뉴(`tbl_menu`, `admin_nav_config.php`)와 메뉴 캐시는 읽지도 바꾸지도 않는다.

```php
$config['web_nav_config'] = [
    'menu' => ['logo' => '/public/assets/web/img/logo.svg', 'align' => 'end', 'links' => [
        ['text' => '소개', 'url' => '/about'],
        ['text' => '내 정보', 'url' => '/myinfo'],                          // 화면이 access: member → 회원에게만 보인다
        ['text' => '가입 안내', 'url' => '/about#join', 'access' => 'guest'],  // 누구나 여는 화면이지만 비로그인에게만 보인다
        ['text' => '블로그', 'url' => 'https://example.com', 'new_tab' => true],
    ]],
    'footer' => ['html' => '<p>상호명 · 주소</p>', 'links' => [['text' => '소개', 'url' => '/about']]],
];
```

| 블록 | props (첫 값이 기본) |
|---|---|
| `block.site-menu` | `logo`(이미지 주소, 비우면 사이트 이름), `align` `end`·`start`·`center`(992px 부터), `links` |
| `block.footer` | `html`(`block.text` 처럼 그릴 때마다 정화), `links` |
| `links` 의 항목 | **`text`**, **`url`**(7-15 의 주소 규칙), `new_tab`, `access` |

- **열 수 없는 화면의 링크는 그 방문자에게 나가지 않는다.** 주소가 가리키는 화면을 `route_config` 에서 찾아 그 화면의 `access` 로 본다(화면을 여는 검사와 같은 함수). 그래서 로그인 화면은 `access: guest`, 내 정보는 `member` 라고 화면에만 적으면 메뉴도 따라온다. 링크의 `access` 는 더 좁힐 때만 적고, 넓힐 수는 없다. `methods` 에 없는 화면의 링크도 빠진다.
- **이 프로젝트가 쓰지 않는 화면의 링크도 숨는다.** `web_route_config.php` 의 `$config['web_closed_screens']` 에 `'class'` 나 `'class/method'` 로 적는다. 템플릿은 `.env` 를 보고 로그인·내 정보(`WEB_AUTH_API`)와 가입(`SIGNUP_USER_CD`)을 넣는다. 그래서 `web_nav_config.php` 에는 조건이 없다: 로그인 링크는 늘 적혀 있고 그릴 때 숨는다. 이 값이 없으면 아무것도 더 숨기지 않는다.
- **`web_nav_config.php` 에는 값만 적는다.** 상수·함수·`.env` 로 계산해도 화면은 그대로 나오지만 편집기의 "사이트 모양"에서는 까닭과 함께 보기만 되고 `resource_apply` 가 받지 않는다. 값만 있으면 로고·정렬·링크·바닥글 글을 편집기에서 고친다. 링크의 `access` 는 편집기와 `resource_apply web _site` 로는 바꿀 수 없고 파일에서만 바꾼다.
- 다른 사이트, 파일, `/admin` 같은 주소는 화면이 아니므로 `access` 를 적지 않으면 늘 보인다.
- 지금 화면의 링크에는 `aria-current="page"` 가 붙는다. `?`·`#` 이 있는 링크에는 붙지 않는다.
- 하위 메뉴는 없다.
- **스크립트가 없다.** 992px 아래에서는 `<details>` 라 Tab·Enter·Space 로 열고 닫는다. 목록을 두 번 그리고 폭에 따라 하나만 보인다. `<body>` 의 첫 요소는 `#content` 로 가는 "본문으로 건너뛰기" 링크다.
- 한 화면에서 끄기: 메서드 설정에 `'layout' => ['menu' => false, 'footer' => false]`(둘 중 하나만도 된다).
- **오류 화면(404·500)**에도 나온다. 컨트롤러·세션 없이 설정 파일만 읽으므로 누가 보는지 모른다 → `public` 화면만 보이고, `access` 가 `guest`·`member` 인 링크는 빠진다. 컨트롤러가 없는 404 에서는 `lang:` 글자의 링크도 빠진다. 설정을 읽다 오류가 나면 메뉴 없이 그리고 error 로그를 남긴다.
- 검사기는 props 와 함께 링크가 가리키는 화면이 있는지도 본다(없으면 error).
- 정의는 `config/extra/web/components/`, 뷰는 `views/web/layout/block_site_menu.php`·`block_footer.php`, 모양은 `web/css/theme.css` 의 `builder-site-*`.

**예시 페이지**: 첫 화면 `config/extra/web/resources/home.php` 와 소개 `resources/about.php`. 정적 블록(7-15)만 썼으니 글자만 바꿔 쓴다. 새 화면은 `about.php` 를 복사하고 `controllers/web/{이름}.php` 에 빈 클래스(`class 이름 extends Common {}`)를 둔 뒤 메뉴에 링크를 더한다. 두 화면에는 경로 표시가 없다.

### 7-17. 공개 데이터 블록 (`block.repeat` 의 `resource`, `block.record`)

리소스의 `public` 섹션([resources.md](resources.md) 9장)이 연 행을 서버에서 그린다. web 만. 스크립트가 없다. 목록 화면과 상세 화면은 이렇게 만든다.

```php
// config/extra/web/resources/notices.php   (+ controllers/web/Notices.php 에 빈 클래스 class Notices extends Common {})
return [
    'public' => [
        'model' => 'Model_Notice', 'where' => ['open_yn' => 'Y'],
        'fields' => ['notice_id', 'subject', 'summary', 'content', 'thumbnail', 'created_dt'],
        'sort' => ['created_dt' => 'desc'], 'search' => ['subject'], 'limit' => 12,
    ],
    'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
        // /notices, /notices?page=2, /notices?search=…
        'index' => ['category' => 'blank', 'access' => 'public', 'seo' => ['title' => '공지'], 'widgets' => [
            ['id' => 'n1k4d8s', 'component' => 'block.text', 'settings' => ['title' => '공지', 'level' => 'h1']],
            ['id' => 'n5w2p7x', 'component' => 'block.repeat', 'settings' => [
                'resource' => 'notices', 'paging' => true,
                'bind' => ['title' => 'subject', 'text' => 'summary', 'image' => 'thumbnail', 'key' => 'notice_id'],
                'link' => '/notices/item',
            ]],
        ]],
        // /notices/item/12
        'item' => ['category' => 'blank', 'access' => 'public', 'seo' => ['title' => '공지', 'bind' => ['title' => 'subject', 'description' => 'summary', 'image' => 'thumbnail']], 'widgets' => [
            ['id' => 'n8c3r6m', 'component' => 'block.record', 'settings' => [
                'resource' => 'notices',
                'bind' => ['title' => 'subject', 'image' => 'thumbnail', 'text' => ['field' => 'content', 'format' => 'html']],
            ]],
            ['id' => 'n2t9v5b', 'component' => 'block.button', 'settings' => ['text' => '목록', 'url' => '/notices', 'style' => 'outline-primary']],
        ]],
    ]],
];
```

| 블록 | props (굵은 것은 필수, 첫 값이 기본) |
|---|---|
| `block.repeat` | **`resource`**, **`bind`** `{`**`title`**`, text, image, alt, key}`, `link`, `filter`, `limit`(1~100, `public.limit` 이 상한), `paging` `false`·`true`, 그리고 7-15 의 `card`·`columns`·`level`·`ratio`. `items` 와 함께 적지 못한다 |
| `block.record` | **`resource`**, **`bind`** `{title, text, image, alt}`, `files`(첨부를 받는 화면 경로), `back` `{link, key}`(목록 링크), `level` `h1`·`h2`·`h3` |

**`bind`** 는 `{자리: 칸 이름}` 이다. 식이나 `{subject}` 같은 틀은 받지 않는다.
- **날짜·금액 꾸미기나 다른 표의 이름은** 화면 컨트롤러가 `prepareBlockRepeat()`·`prepareBlockRecord()` 를 덮어써 더한다. 부모가 돌려준 값을 고쳐 돌려준다. 본: `controllers/web/Shop.php`, `controllers/web/Board.php`.
- `public.fields` 에 있는 칸만. 밖의 칸을 가리키면 검사기 error 이고, 목록은 그 블록을 그리지 않고 상세는 404 다(error 로그).
- 값은 모두 이스케이프한다. HTML 을 저장하는 칸은 `block.record` 의 `text` 에 `['field' => 'content', 'format' => 'html']` 로 적는다(그릴 때마다 `sanitize_rich_html()`). 카드에는 HTML 자리가 없으니 요약 칸을 쓴다.
- 레코드의 글이 `lang:` 으로 시작해도 번역하지 않는다. 날짜·숫자도 저장된 글자 그대로 나간다.
- `alt` 를 잇지 않은 이미지는 장식용(`alt=""`)이다. 카드에서 제목이 빈 행은 그리지 않는다.
- 한 레코드를 여러 칸에 나눠 놓으려면 같은 `resource` 의 `block.record` 를 여러 개 두고 `bind` 를 나눈다.

**카드 → 상세 링크**: `link`(사이트 안 경로 `/class/method`) 뒤에 `bind.key` 칸의 값을 인코딩해 붙인다. `/`·`\` 가 든 키는 주소 한 마디로 보낼 수 없어 링크가 없다. 글자로 된 키는 `/class` 만 적은 링크로 열리지 않는다(메서드 이름으로 읽힌다).

**주소의 값으로 거르는 목록**: `filter` 에 `public.fields` 의 칸을 적으면 메서드 다음 값과 같은 행만 나온다(`/board/3`). 값이 없거나 모양이 틀리면 404, 맞는 행이 없으면 빈 목록이다. 없는 분류도 404 로 하려면 그 분류를 그리는 `block.record` 를 함께 둔다(7-19). `block.record` 없이 `filter` 만 있는 화면은 어떤 값이 있는지 몰라 사이트맵에 나오지 않는다.

**목록의 쪽 넘김과 검색** (`paging: true`)
- 쪽 번호는 GET 링크, 검색칸은 GET 폼이다. 검색칸은 `public.search` 가 있을 때만 나온다. 요청에서 `page`·`search`·`sort` 만 읽고, 링크에는 검사를 거친 이 셋만 옮긴다.
- **한 화면에서 하나만.** 둘째부터는 검사기 error 이고 `paging` 이 없는 목록처럼 첫 줄들만 보인다. `paging` 이 없는 목록은 요청을 보지 않으므로 "최근 글 3개" 같은 목록은 여러 개 놓아도 된다.
- **끝을 넘은 쪽은 404** (검색 중에도). 첫 쪽은 비어 있어도 200 이고 "표시할 데이터가 없습니다" 또는 "검색 결과가 없습니다"가 나온다. 틀린 쪽 번호(`0`·`abc`)는 첫 쪽이다.
- 정렬은 고르는 화면이 없다. 필요하면 `/notices?sort=title` 로 가는 `block.button` 을 놓는다.
- 검색 엔진: 2쪽부터 canonical 은 자기 쪽(`?page=2`)이다. 검색 결과와 기본이 아닌 정렬은 `noindex` 이고 canonical 이 없다.

**상세** (`block.record`)
- 주소에서 메서드 다음 값이 키다. 없는 행, 닫힌 행, 틀린 키, 공개하지 않은 리소스는 모두 같은 404 다. 회원 화면이면 로그인을 먼저 본다.
- 한 화면의 `block.record` 는 모두 같은 리소스여야 하고, 화면의 `category` 는 `blank` 다(다른 category 는 키가 틀리면 400 으로 답한다). 메서드 이름을 `view` 로 하면 경로 표시가 붙는다.
- `seo.bind`(`title`·`description`·`image`)는 레코드의 값으로 `seo` 를 덮는다. 값이 비면 `seo` 에 적은 값이 남는다. HTML 칸을 잇지 않는다(태그가 글자로 나간다). canonical 에는 키가 들어간다.

fragment 로 받으면 목록은 쪽·검색 없이 첫 줄들만, 상세는 `?key=` 로 찾고 없으면 404 JSON 이다.

규칙은 `traits/BuilderWebPublicBlockTrait.php`, 무엇이 공개되는지는 `Public_reader` 에만 있다. 시험은 `PublicBlockTest`·`PublicBlockRuleTest`.

### 7-18. 사이트맵과 robots.txt (web)

`/sitemap.xml` 과 `/robots.txt` 는 `controllers/Crawler_files.php` 가 만든다. 적을 설정은 없다. 화면 설정과 `.env` 의 `APP_URL` 만 맞으면 된다.

**사이트맵에 나오는 것**: 로그인하지 않고 열리고 검색에 나오는 주소. 주소는 그 화면의 canonical 과 글자까지 같다.
- `access` 가 `public` 이고 `seo.noindex` 가 아닌 화면. 목록은 첫 쪽만.
- `block.record` 가 있는 공개 화면은 화면 주소 대신 공개 레코드마다 하나씩. 행은 `Public_reader::getKeys()` 가 목록·상세와 같은 조건으로 찾는다. **모델의 식별자가 `public.fields` 에 있어야 한다.** 없으면 그 화면의 레코드는 나오지 않는다.

**나오지 않는 것**: `guest`·`member`·등급 화면, 컨트롤러나 함수가 없어 404 인 화면, `redirectUri`·`perform` 만 적은 화면, 키 없는 상세 주소, 닫힌 행·지운 행, 키에 `/`·`\` 가 있는 행.
- 컨트롤러를 만들지 않고 정하므로 **화면 함수 안에서 하는 일은 모른다.** 함수가 `show_404()` 나 `setSeo(['noindex' => true])` 를 부르는 화면은 설정에 `seo.noindex` 를 적는다.
- `.env` 값에 따라 컨트롤러 전체를 닫으려면 생성자에서 `show_404()` 를 부르지 말고 `public static function isEnabled(): bool` 을 적는다(`controllers/web/Auth.php`). 화면은 404 가 되고 사이트맵에서도 빠진다.
- 주소의 값을 받는 화면 함수(`function item($id)`)는 어떤 값이 있는지 알 수 없어 나오지 않는다. 값이 레코드의 키면 `block.record` 를 쓴다.

**주소의 기준은 `APP_URL`** 이다. 요청의 Host 는 쓰지 않는다. 비었거나 주소 모양이 아니면 canonical 이 나가지 않는 것과 같이 `/sitemap.xml` 은 404 이고 robots.txt 에 사이트맵 줄이 없다.

**캐시 10분**(`application/cache/sitemap_xml`): 글을 닫거나 지우면 그 주소가 사이트맵에 **길면 10분** 남는다. 주소(키)만 남고 제목·내용은 없으며, 그 주소를 열면 바로 404 다. 새 글도 10분 안에 나온다. 바로 바꾸려면 파일을 지운다.

**한도**: 규격대로 주소 5만 개, 50MB 까지다. 넘으면 화면을 모두 낸 뒤 레코드를 설정 순서대로, 리소스마다 키가 큰 것부터 채우고 나머지는 뺀다(error 로그 `sitemap.xml is full …`). 파일을 여러 개로 나누지 않는다.

**robots.txt**
- 운영(`CI_ENV=production`)이 아니면 `Disallow: /` 로 전부 막는다. 운영 모드로 띄운 시험 서버는 막히지 않으므로 서버에서 접근을 막는다.
- 운영은 `/admin`·`/api/` 를 막고 사이트맵 주소를 알린다. 이 이름은 템플릿의 기본값이라 적어도 새로 알려 주는 것이 없고, 관리자 화면을 지키는 것은 로그인이다. 관리자 주소를 다른 이름으로 바꾼 프로젝트는 **그 이름을 여기에 더하지 않는다**(누구나 읽는 파일이다). 그래서 폴더 설정(`except_folders`)을 읽지 않고 두 이름만 적었다.
- 웹 루트에 `robots.txt` 파일을 두면 웹 서버가 그 파일을 준다(개발 서버에서도 그대로 나간다).
- 막는 것은 부탁일 뿐이다. 보여서는 안 되는 것은 `access` 와 로그인으로 막는다.

두 주소는 세션 행과 쿠키를 만들지 않는다. 시험은 `CrawlerFilesTest`.

### 7-19. 게시판 (web)

관리자가 게시판 화면에서 "사용자 페이지 읽기"를 바꾸면 그 게시판이 사용자 페이지에 열린다. **기본은 닫힘**이라 그 전에는 아래 주소가 모두 404 다.

| 주소 | 보이는 것 |
|---|---|
| `/board/{게시판}` | 게시판 이름, 글 목록(쪽·제목 검색) |
| `/board/article/{글}` | 글, 첨부 목록, 목록 링크, 댓글(`?comments=2` 쪽, `?comment={번호}` 그 댓글이 있는 쪽) |
| `/board/file/{글}/{파일}` | 첨부 받기 |
| `/board/write/{게시판}` | 글쓰기 (회원) |
| `/board/modify/{글}` | 자기 글 수정 (회원). 삭제는 글 화면의 버튼 |

| `tbl_board` | 값 |
|---|---|
| `read_access` | `none` 닫힘(기본) · `public` 누구나 · `member` 로그인한 회원 |
| `write_access` | `none` 닫힘(기본) · `member` 로그인한 회원. 읽기가 닫힌 게시판에는 쓸 수 없다 |
| `comment_access` | `none` 보이지 않음(기본) · `read` 보이기만 · `member` 로그인한 회원이 쓴다. `write_access` 와 따로다 |

- **열기 전에 볼 것**: 글의 공유여부(`open_yn`)는 기본이 `Y` 다. 게시판을 열면 이미 쓴 글도 공유여부가 `Y` 면 첨부까지 모두 보인다.
- 없는 글, 닫힌 글, 지운 글, 닫힌 게시판, 비로그인으로 연 회원 게시판은 모두 같은 404 다. 회원 게시판이 있다는 것도 알리지 않으므로 로그인 화면으로 보내지 않는다. 회원 게시판만 두는 프로젝트는 `resources/board.php` 의 세 화면(`index`·`article`·`file`)을 모두 `access: 'member'` 로 바꾸면 로그인 화면으로 간다.
- **화면을 등급으로 좁힐 때**: `resources/board.php` 의 `access` 를 등급 목록(`['USR010']`)으로 바꿔도 쓰기 API 는 따라가지 않는다. 화면에 들어갈 수 없는 등급의 회원도 `POST /api/memberArticles/*`·`/api/memberComments/*` 는 부를 수 있다. 두 컨트롤러의 생성자에서 `if($this->flag !== 'web') show_404();` 다음 줄에 같은 등급을 적는다: `if(!is_route_access_allowed(['USR010'], $this->getMemberGrade())) show_404();`. `api_method_config` 의 `permission.web` 은 `'member'` 만 받으므로 거기에 등급을 적지 않는다. `write`·`modify` 만 좁히면 글·목록 화면의 버튼은 그대로 보인다.
- "로그인한 회원"은 등급을 가리지 않는다. 회원에는 사용자 페이지에 로그인한 관리자도 든다.
- 메뉴에는 넣지 않았다. `web_nav_config.php` 의 `links` 에 더한다. 회원 게시판의 링크에는 `'access' => 'member'` 를 적는다. 안 적으면 비로그인 방문자에게 게시판 이름이 보인다.
- **작성자**는 글 화면에만 보인다(목록에는 없다). 관리자 등급은 "운영자", 회원은 가린 이름(`홍*동`, 두 글자는 `홍*`, 한 글자는 `*`), 탈퇴·삭제한 회원은 "탈퇴한 회원". 이름은 `Member_article::getUserLabel()` 하나로 만든다. `public.fields` 에는 넣지 않는다. 로그인 id·이메일·전화·회원 번호는 HTML·JSON·헤더 어디에도 내지 않는다.
- **첨부**는 글을 거쳐서만 받는다. 받을 때마다 글과 게시판이 열려 있는지, 그 글의 파일인지 본다. 형식은 늘 `application/octet-stream` + `attachment` + `nosniff`, 캐시는 `private, no-store` 다. 다른 화면에서 쓰려면 컨트롤러 함수에서 `$this->sendRecordFile('리소스', $key, $fileId)` 를 부르고 화면을 `block.record` 의 `files` 에 적는다.
- **첨부의 원래 주소**: 게시글 첨부는 기본으로 `public/uploads/articles/` 에 암호화한 이름으로 저장된다. 사용자 페이지는 그 주소를 내지 않지만, 주소를 아는 사람(관리자 화면에서 본 사람)은 게시판을 닫아도 연다. 완전히 닫으려면 `custom_upload_config.php` 의 article `uploads` 에 `'private' => true` 를 적는다. 새로 올리는 파일부터 적용된다.
- **본문 안 이미지·링크**: 본문은 그릴 때 정화하지만 가리키는 곳이 열려 있는지는 보지 않는다. 공개 업로드 폴더의 이미지는 게시판을 닫아도 그 주소로 열린다. 관리자 첨부 받기(`/admin/…/downloader`)를 가리키면 관리자 로그인이 없는 방문자에게는 깨진 이미지다. 닫힌 글로 가는 링크는 404 다.

**회원의 글쓰기·수정·삭제** — 화면은 `controllers/web/Board.php`, 저장은 `POST /api/memberArticles/{add/{게시판}|edit/{글}|remove/{글}}`. 둘 다 `libraries/Member_article.php` 의 같은 함수(`getWritableBoard`·`getEditableArticle`·`getOwnArticle`)로 판정한다.

- 읽기와 쓰기가 **둘 다** 열린 게시판에만 쓰고 고친다. 지우는 것은 쓰기를 닫은 뒤에도 된다. 고치고 지우는 것은 본인 글이 지금 보일 때만. 없는 것·남의 것·닫힌 것은 같은 404, 비로그인은 어느 번호든 같은 401 이다. 관리자가 닫은 글은 글쓴이가 다시 열거나 지울 수 없다. API 는 판정부터 저장까지 글과 게시판의 행을 잠근다.
- 받는 것은 `subject`(300자)·`content`(서식 포함 10만 자)·`uploads[]`·`delete_files[]` 뿐이다. 나머지는 보내도 쓰지 않는다. 응답은 `article_id` 하나다.
- **본문**은 `sanitize_member_html()` 로 저장할 때와 그릴 때 정화한다. class 는 quill 의 서식 이름만, `style`·이미지는 없고, 링크에는 모두 `rel="nofollow ugc noopener"` 가 붙는다. 글쓴이가 관리자 등급이면 전처럼 `sanitize_rich_html()` 만 쓴다(색·이미지가 남는다). 관리자가 **회원의 글**에 넣은 색·이미지는 사용자 페이지에 나오지 않는다.
- **관리자 등급의 글 고치기**: 본문에 회원 편집기가 담지 못하는 것(색·이미지·정렬·들여쓰기·목록 안의 목록·글꼴·코드·h1 등)이 있으면 사용자 페이지에서는 수정 버튼이 없고 수정 화면과 API 도 404 다. 열어서 저장하면 알림 없이 사라지기 때문이다. 관리자 화면에서 고친다. 삭제는 된다. 회원의 글은 이 검사를 받지 않는다(`Member_article::fitsMemberEditor`). 편집기의 서식(`board.js` 의 `formats`)을 바꾸면 이 함수도 함께 바꾼다.
- **첨부**의 형식·크기는 관리자와 같은 `uploads_upload_config` 다. svg·html·php 처럼 실행되는 형식은 설정에 있어도 받지 않는다. 늘 `application/uploads/articles/` (비공개)에 둔다. 웹 서버가 이 폴더에 쓸 수 있어야 한다. 게시판에 한도(`attach_max`)가 없으면 회원은 10개까지다. 수정할 때 뺀 파일은 커밋한 뒤 저장소에서도 지운다. 저장이 실패하면 올린 파일을 지운다. 삭제한 글의 첨부와 댓글은 관리자 삭제와 같이 남는다(받을 수는 없다).
- **도배**: 회원별 300초에 글쓰기 10, 수정·삭제 30(`api_method_config` 의 `memberArticles`). 틀린 입력도 센다. 60초 안에 같은 게시판에 제목·본문·첨부 이름이 같은 글을 다시 보내면 새로 만들지 않고 앞의 번호를 준다.
- **편집기**는 `public/assets/builder/vendor/libs/quill/quill.js`(라이브러리)만 읽는다. 테마 css 는 읽지 않고 `theme.css` 의 `.web-post-*` 가 그린다. Tab 은 다음 칸으로 간다.
- 로그인 화면이 필요하므로 `.env WEB_AUTH_API` 를 켠다. 글쓰기를 쓰지 않는 프로젝트는 `write_access` 를 `none`(기본)으로 두면 된다.

**댓글** — 읽기는 글 화면이 서버에서 그리고(`views/web/board/comments.php`), 쓰기는 `POST /api/memberComments/{add/{글}|edit/{댓글}|remove/{댓글}}`. 둘 다 `libraries/Member_comment.php` 로 판정한다.

- 글이 보이고 `comment_access` 가 `none` 이 아닐 때만 보인다. 쓰기·수정은 `member` 일 때만, 자기 댓글 삭제는 `read` 에서도 된다. 글쓰기를 닫은 게시판(공지)도 댓글은 받을 수 있다. 없는 것·남의 것·닫힌 것은 같은 404, 비로그인은 같은 401 이다.
- **열기 전에 볼 것**: `read`·`member` 로 바꾸면 관리자 화면에서 이미 쓴 댓글도 모두 보인다.
- 받는 것은 `content`(1,000자, 글자만)와 쓸 때의 `parent_id` 뿐이다. 나머지는 보내도 쓰지 않는다. 응답은 `comment_id` 하나다. HTML 은 글자 그대로 보이고 주소는 링크로 바꾸지 않는다.
- 답글은 한 단계다. 부모는 같은 글의 지워지지 않은 댓글이어야 한다. 답글이 있는 댓글을 지우면 "지운 댓글입니다."만 남고 이름·내용은 나가지 않는다.
- 쓴 차례로 댓글과 답글을 합쳐 50줄씩 나눈다. 답글로 시작하는 쪽에는 그 댓글을 한 번 더 보인다. 저장하면 그 댓글이 있는 쪽을 연다.
- 도배: 회원별 300초에 쓰기 20, 수정·삭제 30. 60초 안에 같은 자리에 같은 내용을 다시 보내면 앞의 번호를 준다.
- 댓글은 `web/Board` 의 글 화면에만 붙는다. `block.record` 를 쓰는 다른 화면에는 나오지 않는다. 회원의 댓글은 `tbl_message` 알림을 만들지 않는다.
- 관리자가 답글이 있는 댓글을 지우면 관리자 화면에서는 답글도 함께 사라지지만, 사용자 페이지에는 답글이 남는다. 답글까지 없애려면 답글을 먼저 지운다.

**업그레이드**: 코드를 올리기 **전에** `docs/migrations/2026-12-24-board-access.sql`, `2026-12-25-board-comment-access.sql` 을 차례로 실행한다. `comment_access` 가 없으면 글 화면과 관리자 게시판 화면이 실패한다. 이 칸은 `resource_check admin` 만 warning(`is not a column of Model_Board`)으로 알린다. 읽기·쓰기 칸이 없는 DB 에서는 관리자 게시판 화면과 게시글 저장이 실패한다. `resource_check web` 이 `run docs/migrations` 로 알린다. 게시판 화면이 필요 없는 프로젝트는 `resources/board.php`·`boards.php`·`articles.php` 와 `controllers/web/Board.php`·`controllers/api/MemberArticles.php`·`MemberComments.php` 를 지운다.

시험은 `BoardPageTest`·`BoardWriteTest`·`BoardCommentTest`·`MemberArticleRuleTest`·`MemberCommentRuleTest`, `tests/js/member-board.test.js`·`member-comments.test.js`.

### 7-20. 상품 (web)

관리자가 판매 상태를 "판매 중"으로 둔 상품이 바로 보인다. 메뉴에는 넣지 않았다 → `web_nav_config.php` 의 `links` 에 `['text' => '상품', 'url' => '/shop']` 을 더한다.

| 주소 | 보이는 것 |
|---|---|
| `/shop` | 분류 링크, 모든 상품(`?page=2`) |
| `/shop/category/{분류}` | 그 분류의 상품. 하위 분류의 상품은 넣지 않는다 |
| `/shop/product/{상품}` | 이미지, 가격, 옵션마다 가격과 품절, 설명 |

- **보이는 상품**은 `resources/products.php` 의 `public` 한 곳이 정한다: `sale_status = 'sale'` 이고 지우지 않은 것. 준비 중·판매 중지·지운 상품·없는 번호·틀린 번호는 모두 같은 404 다. 목록·분류·상세·블록 요청·사이트맵이 같은 조건을 쓴다.
- **보이는 분류**는 사용 중이고 판매 중인 상품이 있는 것뿐이다(`resources/categories.php` 의 `has`). 나머지는 404 이고 이름도 나가지 않는다. 그런 분류의 상품은 보이고 분류 이름만 빠진다. 링크는 100개까지.
- **내보내지 않는 것**: 원가, 메모, 재고 수량, SKU, 만든 사람. 재고는 품절 여부만. `public.fields` 에는 가격도 없다. 기본 가격만 보이면 옵션의 차이가 빠지기 때문이다.
- **가격**은 `libraries/Shop_product.php` 가 `price + price_add` 로 만든다. 살 수 있는 옵션의 값이 서로 다르면 가장 싼 것에 "부터"를 붙인다. 품절인 옵션은 모두 품절일 때만 센다.
- **옵션**은 표로 모두 보인다(스크립트 없음). 9개부터는 표 안에서 넘긴다. 옵션이 없는 상품은 표가 없다.
- **이미지**: 목록은 정사각형으로 자르고, 상세는 자르지 않는다. 작은 이미지는 원본으로 가는 링크다. 대체 글이 없으면 상세에서는 상품 이름을 쓴다.
- **검색 엔진**: 설명은 상품 설명의 앞 150자. 상세에 JSON-LD(`Product`)를 넣는다. 실행하는 스크립트가 아니라 CSP 가 막지 않는다. `APP_URL` 이 비면 넣지 않는다. 통화는 KRW 로 적혀 있다.
- 가격은 `web/Shop` 의 화면에서만 붙는다. 첫 화면 등에 `block.repeat` 로 상품을 놓으면 이름과 이미지만 나온다.

**장바구니** (`/cart`, 회원만): 로그인한 회원은 상세에서 옵션과 수량을 골라 담고, `/cart` 에서 보고 고치고 지운다. 비로그인 방문자에게는 상세에 로그인 링크가 나오고, 로그인하면 그 상품으로 돌아온다. 메뉴에는 넣지 않았다 → `links` 에 `['text' => '장바구니', 'url' => '/cart']` 를 더하면 회원에게만 보인다.

- **저장하는 것**은 회원·옵션 번호·수량뿐이다(`tbl_cart_item`). 가격·이름·품절은 볼 때마다 상품에서 다시 읽는다. 재고를 줄이거나 예약하지 않는다.
- **쓰기**는 `/api/memberCart/add`(`variant_id`·`quantity`), `edit/{줄}`(`quantity`), `remove/{줄}` 이고 모두 POST 다. 다른 값은 읽지 않는다. 회원은 세션에서 정한다. 응답은 줄 번호(`cart_item_id`)뿐이다.
- 같은 옵션을 또 담으면 수량을 더한다. 수량은 1~99, 줄은 회원마다 100개까지(`Member_cart::MAX_QUANTITY`·`MAX_ITEMS`). 회원별 300초에 담기 60번, 나머지 120번씩.
- 준비 중·판매 중지·지운 상품의 옵션, 지운 옵션, 남의 줄은 없는 번호와 같은 404 다. 품절이거나 재고가 합한 수량보다 적으면 담을 수 없다(422).
- **살 수 없게 된 줄**은 까닭을 보이고 합계에서 뺀다. 지울 수는 있다. 팔지 않는 상품은 이름도 보이지 않는다(상세가 404 인 것과 같게). 재고는 "담은 수량보다 적다"만 알린다.
- 탈퇴하면 그 회원의 장바구니를 지운다. 관리자가 계정을 지우거나 막은 때는 남는다.
- **업그레이드**: `docs/migrations/2026-12-25-cart-item.sql` 을 실행한다. 상품 표도 있어야 하고 실행 순서는 상관없다. 실행하지 않으면 `/cart` 가 404 이고 상세에 담기가 나오지 않을 뿐 다른 화면은 그대로다. 장바구니를 쓰지 않는 프로젝트는 실행하지 않으면 된다. `views/web/shop/offer.php` 를 고쳐 쓰던 프로젝트는 폼 부분을 옮겨 적는다. 로그인 화면(`.env` 의 `WEB_AUTH_API`)을 켜야 방문자가 담을 수 있다.

**팔지 않는 프로젝트**: 상품 표가 없으면(`2026-12-25-product-tables.sql` 을 실행하지 않음) 세 주소와 `/cart` 가 404 이고 사이트맵에도 없다. 그대로 두어도 되지만 `resource_check web` 에 warning 이 하나 남는다. 없애려면 `config/extra/web/resources/` 의 `shop.php`·`products.php`·`categories.php`·`cart.php`, `controllers/web/` 의 `Shop.php`·`Cart.php`, `controllers/api/MemberCart.php`, `libraries/` 의 `Shop_product.php`·`Member_cart.php`, `views/web/` 의 `shop/`·`cart/`, `web/js/cart.js`, `language/*/web/` 의 `shop_lang.php`·`cart_lang.php` 를 지운다. 관리자 쪽은 [v5-web-pages.md](v5-web-pages.md) 의 W17.

시험은 `ShopPageTest`·`ShopProductTest`, 장바구니는 `MemberCartTest`·`tests/js/member-cart.test.js`.

### 7-21. 주문 (web)

회원이 장바구니에서 주문서를 열어 배송지를 적고 주문을 만든다. 지금은 "결제 대기"까지다. 결제는 W22 가 더한다. 관리자 화면은 7-22. **기본은 꺼짐**이다. 끄면 주문서와 주문 만들기가 404 이고 장바구니에 버튼이 없다. 이미 만든 주문은 끈 뒤에도 회원이 보고 취소할 수 있다(주문한 적이 없는 회원에게는 404). 주문 표가 없으면 아래 주소가 모두 404 다.

| 주소 | 하는 일 |
|---|---|
| `/order` | 주문서. 장바구니의 상품, 합계, 배송비, 배송지 칸 |
| `POST /api/memberOrders/add` | 주문 만들기. 응답은 주문 번호(`order_no`)뿐이다 |
| `/order/complete/{주문 번호}` | 주문한 뒤의 화면. 아래 상세와 같은 뷰(`views/web/order/detail.php`)를 쓴다 |
| `/orders`, `/orders?page=2` | 내 주문. 최근 것부터 10개씩. 내 정보 화면에 링크가 있다 |
| `/orders/detail/{주문 번호}` | 자기 주문의 내용과 취소 버튼(결제 대기일 때만). 남의 번호·없는 번호·틀린 번호는 모두 같은 404 |
| `POST /api/memberOrders/cancel` | 결제 대기 주문의 취소. 받는 것은 `order_no` 뿐이다. 이미 결제했거나 끝난 주문이면 409 |

**켜는 차례**

1. 상품과 장바구니의 migration 을 먼저, 그다음 `docs/migrations/2026-12-25-order-tables.sql` 을 실행한다.
2. cron 에 만료를 넣는다. 넣지 않으면 결제하지 않은 주문이 재고를 계속 잡는다.
   `*/5 * * * * cd /프로젝트/경로 && CI_ENV=production php index.php module/cli order_expire`
   **CLI 와 웹 PHP 의 `date.timezone` 이 같아야 한다.** 만료 시각은 웹이 적고 cron 이 견준다. 다르면 그 차이만큼 일찍 또는 늦게 만료된다(`php -i | grep date.timezone` 과 웹 쪽 php.ini 를 본다).
   하나라도 처리하지 못하면 종료 코드가 1 이고 까닭은 오류 로그에 남는다. 두 번 겹쳐 돌아도 된다.
3. `.env` 에 `WEB_ORDER=TRUE` 를 적는다. 로그인 화면(`WEB_AUTH_API`)도 켜져 있어야 한다.

| `.env` | 비우면 | 뜻 |
|---|---|---|
| `ORDER_SHIPPING_FEE` | 0 | 배송비(원) |
| `ORDER_FREE_SHIPPING_OVER` | 조건 없음 | 상품 합계가 이 금액 이상이면 배송비 무료 |
| `ORDER_EXPIRE_MINUTES` | 30 | 결제를 기다리는 시간(분). 이미 만든 주문은 만들 때의 시간을 따른다 |
| `ORDER_PENDING_MAX` | 3 | 회원 한 명의 결제 대기 주문 수 |

**알아 둘 한계**: 막는 것은 주문의 수뿐이다. 주문 하나의 수량(줄마다 99개, 100줄)이나 만료된 뒤 다시 주문하는 것은 막지 않으므로, 가입이 열려 있으면 회원이 결제하지 않고 재고를 오래 잡아 둘 수 있다. 재고가 적은 상품을 팔면 `ORDER_EXPIRE_MINUTES` 를 줄이고 관리자 주문 화면에서 살핀다.

값은 숫자만 적는다. `3,000` 처럼 틀린 값이면 0원으로 넘기지 않고 주문이 실패한다(오류 로그에 이름이 남는다).

- **금액**은 서버가 회원·상품·옵션을 잠근 뒤 다시 계산한다. 요청에서 읽는 것은 배송지, `request_key`, `quote` 뿐이다. `quote` 는 주문서에 보인 상품·수량·가격·배송비의 요약값이다. 다르면 409 로 알리고 화면이 상품 부분만 새로 보인다.
- **재고**는 주문을 만들 때 빼고, 취소하거나 만료되면 뺀 만큼 되돌린다. 재고를 세지 않는 옵션은 빼지 않았으므로 되돌리지 않는다(`stock_taken_yn`).
- 한 줄이라도 살 수 없으면 아무것도 저장하지 않는다. 일부만 주문하지 않는다.
- **두 번 보내기**: 주문서마다 `request_key` 가 하나다. 같은 값이 다시 오면 새로 만들지 않고 먼저 만든 주문 번호를 답한다.
- 상품 이름·옵션 이름·SKU·단가는 주문할 때 베껴 적는다. 관리자가 상품을 고치거나 지워도 주문은 그대로다.
- **상태**는 `Shop_order::move($orderId, $from, $to, $by, $userId)` 로만 바꾼다. 지금 상태가 `$from` 이 아니면 바꾸지 않고 `false` 다. 상태와 재고와 기록(`tbl_order_log`)은 한 트랜잭션으로 저장된다.
  - `Shop_order::MOVES` 는 상태가 갈 수 있는 길이고, `Shop_order::ALLOWED` 는 그중 지금 회원·관리자·시스템에게 열어 둔 것이다. 버튼과 API 가 모두 `ALLOWED` 를 본다. 다른 이동은 예외다.
  - `tbl_order_log` 에는 바꾼 쪽(`member`·`admin`·`system`), 바꾼 사람의 번호, 전후 상태, 때가 남는다. 만료 CLI 는 `system`, 탈퇴로 취소된 것은 `member` 다.
- **탈퇴**하면 결제 대기 주문을 취소하고 재고를 되돌린다. 주문 행과 배송지는 남는다.
- **배송지**는 로그(`tbl_rest_logs`, 오류 로그)와 주소에 남지 않는다. 화면은 `no-store`·`noindex` 다. 우편번호 찾기 같은 외부 스크립트는 넣지 않았다.
- 전화번호는 0 으로 시작하는 9~12자리다. 1588 같은 대표 번호는 받지 않는다.

**주문을 받지 않는 프로젝트**는 할 일이 없다. 파일을 지우려면 `controllers/web/Order.php`·`Orders.php`, `controllers/api/MemberOrders.php`, `config/extra/web/resources/order.php`·`orders.php`, `views/web/order/`, `web/js/order.js`·`orders.js` 를 지우고, 7-22 의 관리자 파일도 함께 지운다. `libraries/Shop_order.php`·`Member_order.php` 와 `language/*/web/order_lang.php` 는 장바구니·내 정보·탈퇴·CLI 가 읽으므로 둔다.

시험은 `MemberOrderTest`·`OrderManageTest`·`ShopOrderTest`·`tests/js/member-order.test.js`·`orders.test.js`.

### 7-22. 주문 관리 (admin)

`/admin/orders` 에서 주문을 찾아 보고 상태를 바꾼다. 목록·검색·상세는 빌더의 것이고, 주문 줄·기록·상태 버튼만 `admin/js/orders_view_preset.js` 가 그린다. `.env WEB_ORDER` 와 상관없이 주문 표가 있으면 열린다. 표가 없으면 화면에 안내가 나오고 API 는 404 다.

| 주소 | 하는 일 | 메뉴 권한 |
|---|---|---|
| `GET /admin/api/orders` | 목록. 주문 번호·상태·기간·받는 사람으로 찾기. 전화와 주소는 나가지 않는다 | R(다른 목록과 달리 메뉴 표시만으로는 안 됨) |
| `GET /admin/api/orders/{id}` | 상세, 주문 줄, 상태를 바꾼 기록, 지금 옮길 수 있는 상태 | R |
| `PATCH /admin/api/orders/move/{id}` | 상태 바꾸기 `{from: 화면이 본 상태, to: 옮길 상태}`. 열어 두지 않은 이동은 422, 그 사이에 바뀌었으면 409 | U |

- **관리자가 할 수 있는 이동**: 결제 대기 → 취소, 결제 완료 → 준비 → 배송 중 → 완료. 결제 완료로 옮기기와 결제한 주문의 취소는 열려 있지 않다(결제 승인과 환불이 함께 있어야 한다).
- **고칠 수 없다**: 금액·주문 줄·회원·주문 번호·배송지를 고치는 곳과 주문을 지우는 곳이 없다. `api/Orders` 는 닫을 것이 아니라 열 것(`ENDPOINTS`)을 적으므로, 공통 엔드포인트가 늘어도 열리지 않는다.
- **받는 사람 찾기**: 이름의 앞부분으로 찾는다(색인을 쓰려고). 이름은 주소가 아니라 요청 머리글 `X-Order-Receiver`(UTF-8 을 `encodeURIComponent` 한 것)로 보낸다. 목록은 GET 이라 주소에 넣으면 접근 로그와 `tbl_rest_logs` 에 남기 때문이다. 머리글도 `tbl_rest_logs` 에는 `***` 로 남는다(`is_sensitive_field`).
- 탈퇴한 회원의 주문과 지운 상품의 주문도 주문할 때 베껴 둔 값으로 보인다.
- 엑셀 내려받기는 없다. 배송지가 파일로 나가기 때문이다.

**업그레이드하는 프로젝트**: 7-21 의 표를 만든 다음 `docs/migrations/2026-12-25-order-menu.sql` 을 실행하고 `application/cache/menu_done` 을 지운다. 메뉴는 맨 끝에 붙는다. 그다음 "메뉴 권한" 화면에서 등급마다 읽기(R)와 수정(U)을 준다. 주지 않았거나 메뉴 migration 을 실행하지 않았으면 시스템 관리자만 쓴다. 메뉴를 DB 에 넣지 않은 프로젝트(`tbl_menu` 가 빔)는 설정에서 메뉴가 만들어지므로 실행해도 바뀌는 것이 없다.

**주문을 받지 않는 프로젝트**: 메뉴 migration 을 실행하지 않는다. 새로 설치했다면 메뉴 관리에서 주문 관리를 숨기거나 아래 파일을 지운다. `config/extra/admin/resources/orders.php`, `controllers/admin/Orders.php`, `controllers/api/Orders.php`, `models/Model_Order.php`, `views/admin/orders/`, `admin/js/orders_preset.js`·`orders_view_preset.js`, `language/*/admin/order_lang.php`.

## 8. 지금 상태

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

- switch 에 남은 것(폴백): `text/number.readonly`, `select` 의 `form-select`(base 등), textarea·`file`·`custom` 의 컴포넌트가 없는 subtype. onoff·dropzone·quill·tag 는 3단계에서 옮겼다(아래).
- 옮기기 전후 칸 HTML 이 같다: `tests/app/unit/FieldComponentHtmlTest.php` — 고정 파일 `tests/app/fixtures/field_html.json` 은 옮기기 전 코드로 만들었다(type.subtype 54쌍 × side·page·common × 설정 2~3벌).
- 옮기면서 찾은 옛 결함(모두 v3 에서 고쳐 v3 → v4 merge 로 받음, 고정 파일은 그 줄만 갱신):
  - (고침) `text.cleave-version` 의 placeholder `1.0.0` 이 붙은 적이 없던 것 — v3 `734a029`, 여기서는 `default_attributes`.
  - (고침) `year_month.flatpickr` 가 에셋을 붙이지 않던 것 — v3 `734a029`.
  - (고침) 그룹 리피터 안 `select2` 클래스가 `{위치 번호}-repeater`(예 `5-repeater`)가 되던 결함은 v3 `d0f122d` 에서 고쳐 `select2-repeater` 가 된다(빌더-122 에서 발견, 고정 파일 3줄 갱신).
- 에셋 이름 중 `addFormAssets()` switch 에 파일이 적힌 것은 `select2`·`coloris`·`custom-toggle`·`custom-carousel-simple`·`domain-register`·`ip-register` 와 3단계의 `quill`·`tagify`·`dropzone` 뿐이다. `cleave`·`flatpickr`·`selectpicker` 등은 이름만 기록된다(파일은 화면 공통 로드).

2단계(빌더-131) — schema 검사:

- `php index.php module/cli resource_check {flag}` 가 모든 엔티티 설정을 이 schema(`field._base`)와 설정 schema(`config/extra/builder/schemas/`)로 본다. 무엇을 error·warning 으로 보는지는 [resources.md](resources.md) 6장.
- `field._base` 에 form.md 5-2·6·7장 키를 모두 더했다(`form_attributes` 의 미구현 키 포함, `option_attributes`·`group_attributes` props). `list_delete` 는 문자열(파일 종류)도 받는다(템플릿 설정이 그렇게 씀 — 문서의 bool 이 틀렸음).
- 개발 환경에서는 화면마다 그 화면 설정의 검사 결과를 내용 위에 보인다.

3단계(빌더-138) — 화면 JS 등록표와 자기 마크업 칸:

| 컴포넌트 | variants | 뷰 조각(폼 위치) | 등록표 항목 |
|---|---|---|---|
| `field.onoff` | `checkbox.onoff` | `onoff`(입력 자리만) | `apply` |
| `field.quill` | `custom.quill`, `textarea.quill`(사이드 폼 등 — 일반 textarea) | `quill`(base·grid) | `apply`·`refresh` |
| `field.dropzone` | `custom.dropzone-single`·`custom.dropzone-full`, `file.dropzone`, `file.dropzone-full`(부분 구현 그대로) | `dropzone`(single base·grid, full base, file side) | `init`·`apply`·`read` |
| `field.tag` | `custom.tag-base` | `tag`(side) | `init` |

- 옮기기 전후 칸 전체 HTML 이 같다: `FieldComponentHtmlTest::testFieldUnitHtmlUnchangedByFragments` — 고정 파일 `field_unit_html.json` 은 옮기기 전 코드로 만들었다(공백은 정규화해 비교). `field_html.json` 은 에셋 이름 줄만 바뀌었다(quill·dropzone).
- quill·tagify 파일은 폼이 있는 모든 화면에서 읽던 것을 그 칸이 있는 화면에서만 읽는다(`FieldAssetTest`). 칸 설정 없이 화면 스크립트에서 `Quill`·`Tagify` 를 직접 쓰는 파생 프로젝트 화면은 `addFormAssets('quill')`·`addFormAssets('tagify')` 를 불러야 한다.
- 동작을 같게 두려고 고치지 않은 옛 문제: quill 의 기본값은 숨은 입력에 두 번 이스케이프된다. (드롭존 두 건은 4단계에서 고침)

4단계(빌더-154) — 화면 스크립트 클래스화와 widget id(7장):

- `class/BuilderWidgets.js`·`BuilderForm.js`·`BuilderList.js`·`BuilderView.js`. 전역 `fv`·`record`·`editors`·`offCanvasEl`·`isFirstDraw` 와 `common.FORM_DATA`·`LIST_*`·`FILTER_COLUMNS`·`VIEW_*`·`FORM_LIFECYCLE` 을 없앴다. 메뉴 관리·시스템 코드·시스템 설정 스크립트도 같은 인스턴스를 쓴다(블록 등록은 7단계).
- 없어진 전역 함수: `openViewModal(id, modalId)` → `BuilderList` 의 `openView(id, modalId)`, `applyViewData(id)` → `BuilderView` 의 `load(id)`, `setButtonsDisplay()` → `BuilderView` 의 `bindPage()`(버튼 이벤트까지 건다), `bindListCellEvents()` → `BuilderList` 의 `bindCellEvents()`(둘 다 인스턴스가 스스로 부른다). 화면별 js 에서 부르던 것은 `BuilderWidgets.get('list-table')`·`get('view-detail')` 로 꺼내 쓴다.
- 고친 옛 문제: 옆 폼 드롭존이 닫아도 고른 파일을 남기던 것, `getFormData()` 가 다른 폼의 드롭존까지 읽던 것(`tests/js/field-dropzone.test.js`).
- 폼이 보낸 mode 와 서버의 등록·수정 판단이 다르면 422([form.md](form.md) 9-2).
- 시험: `WidgetIdTest`(화면별 widget·겹치는 id·옛 id), `WidgetVarsTest`(id 형식), `RequestConditionTest::testFormModeMustMatchServerDecision`. 칸 고정 파일은 id 와 id 를 가리키는 속성만 바뀌었다.

6단계(빌더-161) — 틀·fragment(7-2), 모달 쌓기(7-3), 레코드 고르기(7-4):

- 목록의 옆 폼·모달 상세를 틀 뷰로 옮겼고 화면 HTML 은 전과 같다. 메서드 설정 `layout.allowed` 를 읽기 시작했다(`default` 는 아직 읽지 않음).
- 칸 컴포넌트가 처음으로 자기 props(`picker`)를 더했다. 검사기는 그 칸에서만 받는다.
- 시험: `FragmentTest`(권한 거부·고정된 값만·id 접미), `RecordPickerTest`(저장·엑셀 검증), `ResourceCheckerTest`, `tests/js/modal-stack.test.js`(허용 경로·깊이·정리).

7단계 — 전용 관리 화면:

- 로그 화면(빌더-169, 7-5): 두 화면의 뷰(`views/builder/logs/`)와 화면별 스크립트(`logs_*_onload.js`)를 `block.log-list` 하나로. 화면 HTML 은 요소 id 가 `data-log` 로 바뀐 것 말고 같다. 시험: `LogBlockTest`(권한·fragment·읽는 파일), `ResourceCheckerTest`, `tests/js/log-list.test.js`(이스케이프·정리).
- (빌더-168) 메뉴 관리·메뉴 권한(7-6). 화면 HTML 은 메뉴 관리의 id·`data-*` 와 메뉴 권한의 component 이름만 바뀌었다. `system_menu_list_onload.js`(하위 메뉴가 있는 메뉴의 주소 칸 잠금)는 `BuilderMenuList` 로 옮기고 지웠다. 다시 조회할 때마다 끌기(Sortable)를 하나씩 더 걸던 것이 한 번만 걸린다. 시험: `MenuBlockTest`(권한 거부·다른 화면·fragment), `ResourceCheckerTest::testScreenBlocks`, `tests/js/menu-list.test.js`·`menu-auth.test.js`.
- 글 상세와 댓글(빌더-172, 7-7): `app-page-comment.js` → `block.comments`(`BuilderComments`), `app-page-article.js` 의 조회수 기록 → `block.view` 의 `readApi`, `articles_view_onload.js` 의 본문 표시 → `VIEW_HTML`. `Articles::view()` 는 할 일이 없어져 지웠고, 그래서 글 상세도 fragment 로 띄울 수 있다. 화면 HTML 은 댓글 요소의 id 가 widget id·`data-comment` 로 바뀐 것 말고 같다. 시험: `CommentBlockTest`(권한·fragment·다른 리소스), `WidgetIdTest`, `ResourceCheckerTest`, `tests/js/comments.test.js`(이스케이프·정리).
- (빌더-170) 시스템 설정·시스템 코드(7-8). 화면 HTML 은 블록 요소의 `data-widget`·클래스, 탭·환경값 칸의 id, 시스템 설정 버튼의 `data-config-action` 만 바뀌었다. `common.CFG_DISABLED_OPTIONS` 는 블록 설정 `DISABLED_OPTIONS` 로 옮겼다. 시험: `SystemBlockTest`(권한 거부·가려 보이는 값·다른 화면·fragment), `ResourceCheckerTest::testScreenBlocks`, `tests/js/system-blocks.test.js`.
- 엑셀 가져오기(빌더-173, 7-9): `app-page-excel.js` → `block.excel-import`(`BuilderExcelImport`). 화면 HTML 은 id 가 `data-excel` 로 바뀐 것과 설정이 `common.WIDGETS` 로 옮겨진 것 말고 같다. 고친 옛 문제: 파일의 글자가 미리보기에서 HTML 로 실행되던 것, 칸을 고칠 때마다 표 내용을 화면 주소로 POST 하던 것, 파일을 다시 고를 때마다 문서 이벤트가 쌓이던 것. 시험: `ExcelBlockTest`(권한·fragment·API), `ResourceCheckerTest::testExcelImport`, `tests/js/excel-import.test.js`(이스케이프·칸 수정·정리).
- (빌더-171) 달력·차트(7-10). 새 블록이고 차트는 8단계에서 대시보드에 놓았다. 테마 예제 `app-calendar.js`·`app-calendar-events.js` 와 방문자 차트 `app-charts.js` 는 부르는 화면이 없고, 새 블록은 이 파일들을 쓰지 않는다(지우지 않음). 시험: `DataWidgetTest`(권한 거부·데이터 범위·삭제 행·고정된 값만), `ResourceCheckerTest::testCalendarAndChart`, `tests/js/data-widgets.test.js`(이스케이프·정리).

8단계(빌더-181) — 통계 숫자 카드와 관리자 대시보드(7-11):

- `block.stat`(`BuilderStat`)은 7단계의 `widgetData`·`getAggregateList()` 를 그대로 쓴다. 대시보드의 옛 목록 두 개는 id 와 설정이 전과 같다. `widgets` 화면에 블록이 하나도 없을 때의 안내를 더했다(전에는 빈 화면).
- 시험: `DataWidgetTest`(범위 밖·삭제 행·틀린 설정·권한), `WidgetScreenTest`(대시보드의 권한·없는 리소스·안내·링크), `ResourceCheckerTest::testCalendarAndChart`, `tests/js/data-widgets.test.js`.
