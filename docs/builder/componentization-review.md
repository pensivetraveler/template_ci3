# 컴포넌트화 검토 (빌더-98)

- 날짜: 2026-12-03, 기준 커밋 v3 `0824a46`
- 범위: **화면 조각** — 폼 칸·목록·상세·필터·탭·모달을 서버 뷰, 화면 스크립트, 설정을 묶은 재사용 단위로 보는 검토(사용자 확인 2026-12-03).
- 이 문서는 검토만 한다. 코드는 바꾸지 않았고, 구현은 방향을 정한 뒤 별도 이슈로 한다.
- 판단 기준: **IA 항목 → 설정 → 화면**으로 가는 길이 짧아지는가. 템플릿 원칙(과한 추상화 없음, 한 파일에 몰지 않음, 설정 키 지우지 않음, 파생 프로젝트 훅 유지, v3.0 감사의 출력 이스케이프·CSP 유지)을 지킨다.

---

## 1. 현재 구조 요약

### 1-1. 칸 하나가 화면까지 가는 길

```
config/extra/admin/admin_form_config.php  (칸 설정: field·type·subtype·attributes·form_attributes·option_attributes·group…)
  └ BuilderColumnsTrait::setFormColumn()        기본값 병합(builder_form_base*), label, 옵션 읽기, 파일 업로드 한도
  └ BuilderWebFormTrait::setFormData()          id·name, group 속성, 예외 규칙(목록 폼 textarea→autosize, quill→custom), view = subtype
  └ addJsVars(FORM_DATA)  ─────────────────────▶ 화면 스크립트 common.FORM_DATA
  └ restructure_form_data_by_type()             (builder_form_helper.php)
       └ get_admin_form_attributes()            type/subtype 별 switch: CSS 클래스·placeholder·data-*·에셋(addFormAssets) — 약 370줄
       └ group 묶기 → reformat (base/grid/tabs 행 나누기)
  └ 레이아웃 뷰 form_base.php / form_side.php / form_tabs.php
       ├ group  → builder_view("{플랫폼}/layout/form_{formType}_group_{view}")
       ├ custom → builder_view("{플랫폼}/layout/form_{formType}_custom_{view}")
       ├ (side) file + dropzone → form_side_file_{view}
       └ 그 밖 → 공통 래퍼 + get_form_input_by_type() (type 별 switch: CI form_* 헬퍼)
화면 스크립트 app-page-form.js
  ├ preparePlugins()            클래스 이름으로 찾아 플러그인 초기화(select2·selectpicker·autosize·repeater·dropzone…)
  ├ applyFrmValues()/applyFrmValuesByCategory()  category·subtype switch 로 값 넣기
  │     custom 은 window[`applyFrmValuesCustom${Field}`] 가 있으면 그것을 먼저 (필드 이름 단위 훅)
  ├ refreshPlugins()            quill 생성·autosize·coloris 값 동기화
  └ resetFrmInputs()            태그 이름·input type switch
저장(API) MY_Builder_API·BuilderApiCrudTrait  subtype 에 따른 저장 의미 (onoff 'N' 채우기, quill HTML 정화, 파일)
```

목록(`LIST_COLUMNS` → app-page-list.js `renderColumn` switch, `window[column.render.callback]`·`window[renderColumn${Field}]` 훅)과 상세(`VIEW_COLUMNS` → view_base/view_grid + app-page-view.js `renderViewValue`)도 같은 모양이다: **설정 → PHP 정규화 → 뷰 파일 이름 규약 → JS switch + 전역 함수 이름 훅**.

### 1-2. 이미 있는 "컴포넌트" 장치

| 장치 | 위치 | 성격 |
|---|---|---|
| 뷰 파일 이름 규약 `form_{formType}_{custom\|group\|file}_{view}.php` | views/builder/layout | 마크업 단위 컴포넌트. 26개 파일 |
| `builder_view()` 플랫폼 폴백 | helpers/builder/builder_base_helper.php:4 | `views/{PLATFORM_NAME}/layout/…` 이 있으면 그것, 없으면 `views/builder/layout/…`. **지금은 쓰는 곳이 없다**(views/admin 폴더 없음) |
| `addFormAssets($name)` | traits/BuilderWebFormTrait.php:276 | 칸이 쓰는 에셋만 붙이기. 이름 → 파일 목록이 switch 에 하드코딩 |
| JS 전역 이름 훅 | `applyFrmValuesCustom{Field}`, `renderColumn{Field}`, `render.callback`, option onload/onchange/render | 필드 이름 단위 재정의. 파생 프로젝트가 화면별 `*_preset.js` 에서 씀 |
| 라이프사이클 이벤트 | app-page-form.js `FORM_LIFECYCLE`·`updateFormLifeCycle` | 폼 단위 훅 |

즉 컴포넌트 개념은 이미 반쯤 있다. 문제는 **한 subtype 의 규칙이 여러 switch 에 흩어져 있고**, 그 목록이 코드에만 있다는 점이다.

### 1-3. 크기

| 파일 | 줄 | 칸 type 관련 분기 |
|---|---|---|
| helpers/builder/builder_form_helper.php | 1136 | `get_admin_form_attributes` type 11종 switch, `get_form_input_by_type` |
| public/assets/builder/js/app-page-form.js | 1638 | preparePlugins·applyFrmValuesByCategory·refreshPlugins·resetFrmInputs |
| public/assets/builder/js/app-page-list.js | 1388 | renderColumn·renderColumnHTML type switch |
| traits/BuilderWebFormTrait.php | 약 330 | setFormData 예외, addFormAssets switch |
| views/builder/layout | 47 파일 | 칸 뷰 26개(base·grid·side 별로 따로) |

---

## 2. 칸 type/subtype 하나 추가 비용 (실제 예)

v3 코드에서 해당 subtype 이름·동작이 나오는 곳을 셌다(문서·시험 포함, 라이브러리 제외).

| 예 | 고친 곳 | 파일 수 | 층 |
|---|---|---|---|
| **dropzone-single** (최근 추가) | 설정 예 `admin_form_config.php`, 뷰 `form_base_custom_dropzone-single.php`·`form_grid_custom_dropzone-single.php`, 에셋 조건 `MY_Builder_WEB::beforeViewApp`(subtype 접두 검사 특례), 값 넣기 `app-page-form.js` applyFrmValuesByCategory, 초기화 `app-page-utils.js` setDropzone, 초기화·정리 `app-page-common.js`·`app-page-list.js`(사이드 폼 드롭존 필터)·`app-page-add/edit.js`(전송), 문서 `form.md` | 약 10 | 설정·PHP·뷰·JS·문서 |
| **quill** | 뷰 2개(base·grid), `BuilderWebFormTrait` setFormData(textarea→custom 바꾸기)·addFormScripts(에셋 상시 로드), `builder_form_helper` (쓰이지 않는 `get_admin_form_textarea` — `sub_type` 오타로 quill 분기가 동작하지 않음), 저장 정화 `MY_Builder_API`·`BuilderApiExcelImportTrait`·`builder_api_helper` sanitize_rich_html, `app-page-preset.js` 툴바, `app-page-form.js` 2곳(값·생성), `custom.css`, `builder_method_config.php`, 문서 2 | 약 13 | 설정·PHP·뷰·JS·CSS·API·문서 |
| **onoff** | `get_admin_form_attributes`(옵션 Y 고정·에셋), `get_form_input_by_type`·`get_admin_form_onoff`, 뷰 `views/builder/custom/onoff.php`, `libs/custom-toggle/style.css`, `app-page-form.js` 값 넣기, 저장 `BuilderApiCrudTrait`('N' 채우기)·`MY_Builder_API`, 시험 `SetDataOnoffTest`, 문서 2 | 약 9 | PHP·뷰·JS·CSS·API·시험·문서 |
| cleave-bizno (단순) | `get_admin_form_attributes` 한 case, `app-page-utils.js` setCleave, 문서 | 3 | PHP·JS·문서 |

관찰:

1. 단순 입력 꾸밈(cleave·flatpickr·coloris)은 3곳이라 지금도 싸다. 비싼 것은 **자기 마크업과 자기 값 넣기/읽기가 있는 칸**(드롭존·에디터·토글·태그·리피터)이다.
2. 비싼 칸은 **formType(base·grid·side) 마다 뷰를 따로** 만든다. dropzone-single 은 side 뷰가 없고, quill 은 side 뷰가 없어 목록 폼에서는 autosize textarea 로 바뀐다 — 빠진 조합이 문서 매트릭스로만 드러난다.
3. 에셋 연결이 세 군데에 나뉘어 있다: `get_admin_form_attributes` 안의 `addFormAssets()` 호출, `addFormScripts()` 상시 로드(quill·tagify), `beforeViewApp()` 특례(dropzone). 새 칸마다 어디에 넣을지 판단해야 한다.
4. JS 쪽 값 넣기·초기화·초기화 해제·읽기가 **네 함수의 switch** 에 흩어져 있어, 한 칸의 동작을 보려면 app-page-form.js 를 위아래로 읽어야 한다.
5. 저장 의미(onoff 'N', quill 정화)는 API 쪽에 있고 이것은 화면 컴포넌트와 나누는 것이 맞다 — 다만 "이 subtype 은 정화 대상"이라는 사실이 설정에 드러나지 않는다.
6. 파생 프로젝트 bizsoft(`3dcd10d`)는 자기 전용 칸 뷰(`form_grid_custom_frame_categories.php` 130줄, `form_grid_custom_match_columns.php` 633줄)를 **템플릿 공용 폴더 `views/builder/layout`** 에 넣었고, 값 넣기는 `frames_preset.js`·`apis_preset.js` 의 `applyFrmValuesCustom{Field}` 훅으로 한다. 템플릿 변경을 받을 때 같은 폴더에서 섞인다. `builder_view()` 플랫폼 폴백이 있으므로 `views/admin/layout/` 에 두면 나뉜다 — 지금 안 쓰이는 장치다. bizsoft 는 app-page-form.js·builder_form_helper.php 도 템플릿과 다른 사본을 갖고 있다. koreadesk(`f83174c`)는 템플릿 칸 뷰 그대로이고 전용 칸 뷰·`applyFrmValuesCustom*` 가 없다.

---

## 3. 방안 비교

세 방안 모두 **화면 조각 = (설정 기본값) + (서버 마크업) + (화면 동작)** 을 한 이름(subtype)으로 묶는 것을 목표로 한다. 저장 의미(API)는 컴포넌트 밖에 둔다.

### 방안 A — 규약 정리 (코드 거의 그대로)

- 지금의 파일 이름 규약과 `builder_view()` 플랫폼 폴백을 "컴포넌트 규약"으로 문서화한다.
  - 파생 프로젝트 전용 칸은 `views/{플랫폼}/layout/form_{formType}_custom_{name}.php` + `public/assets/{플랫폼}/js/…` 에 둔다.
  - 칸을 추가할 때 고칠 곳 체크리스트를 `form.md` 에 둔다(2장 표).
- JS 에 **subtype 단위 훅**을 하나 더한다: `applyFrmValuesCustom{Field}` 가 없으면 `applyFrmValuesSubtype{Subtype}` 을 찾는 식. 기존 switch 는 그대로.
- 바뀌는 파일: 문서 2~3, app-page-form.js 몇 줄.
- 효과: 파생 프로젝트 충돌은 줄지만, 템플릿 칸 하나 추가 비용(약 10곳)은 그대로.

### 방안 B — 칸 종류 등록표 (권장)

한 subtype 의 규칙을 **서버 등록표 한 곳 + 화면 등록표 한 곳 + 뷰 조각 하나**로 모은다. 기존 switch 는 등록표에 없는 subtype 의 폴백으로 남기고 하나씩 옮긴다.

1. **서버 등록표** — `application/config/extra/builder/builder_field_types_config.php` (설정 파일, 코드 아님). 예시:
   ```php
   $config['builder_field_types'] = [
       'text.cleave-bizno'      => ['class' => 'cleave cleave-bizno', 'placeholder' => '123-45-67890', 'assets' => ['cleave']],
       'checkbox.onoff'         => ['options' => ['Y' => 'Y'], 'attributes' => ['data-custom-toggle' => 1], 'assets' => ['custom-toggle'], 'input_view' => 'onoff'],
       'custom.dropzone-single' => ['assets' => ['dropzone'], 'view' => 'dropzone-single', 'form_types' => ['base', 'grid']],
       'textarea.quill'         => ['assets' => ['quill'], 'view' => 'quill', 'form_types' => ['base', 'grid'], 'side_fallback' => 'textarea.autosize'],
   ];
   $config['builder_assets'] = [  // addFormAssets 의 switch 를 데이터로
       'cleave' => ['js' => [/* … */]],
       'dropzone' => ['css' => [/* … */], 'js' => [/* … */]],
   ];
   ```
   - `get_admin_form_attributes()` 의 type/subtype switch 는 등록표를 먼저 보고, 없으면 기존 case 로.
   - `addFormAssets()`·`beforeViewApp()` dropzone 특례·`addFormScripts()` 상시 로드를 등록표의 `assets` 로 모은다(상시 로드는 이행 끝에 "쓰는 화면만"으로 — 열린 질문 4).
   - `form_types` 로 빠진 조합(quill 목록 폼 등)을 코드가 알 수 있다 — 지금은 문서 매트릭스뿐.
   - 저장 의미는 표시만: `'save' => ['sanitize' => 'rich_html']`, `'save' => ['empty' => 'N']`. API 쪽 판정을 이 값으로 바꾸는 것은 다음 단계(위험 대상 — 감사 필요).
2. **뷰 조각 하나** — formType 별 여러 벌 대신 **입력부 조각 하나 + 공통 래퍼**.
   - 래퍼(라벨·아이콘·도움말·목록 항목, base/grid/side 별 칸 배치)는 지금 form_base.php·form_side.php 에 이미 있다. 조각은 `views/builder/fields/{name}.php` 로 입력부만 그린다(폴더 이름은 열린 질문 5).
   - 래퍼 전체를 바꾸는 칸(리피터·주소 그룹)은 지금 규약(`form_{formType}_group_*`) 그대로 둔다. 이름 규약과 기존 파일은 지우지 않는다(폴백).
   - 조각도 `builder_view()` 플랫폼 폴백을 탄다 → 파생 프로젝트 전용 칸은 `views/admin/fields/` 에.
3. **화면 등록표** — `public/assets/builder/js/app-page-field-types.js` (새 파일 하나, 전역 객체 하나). 예시:
   ```js
   const BuilderFieldTypes = {
       'checkbox.onoff': { apply(node, value, field, form) { /* … */ } },
       'custom.dropzone-single': { init(node, form) { /* … */ }, apply(node, value, field, form) { /* … */ }, reset(node) { /* … */ } },
       'textarea.quill': { init(node, form) { /* … */ }, apply(node, value) { /* … */ } },
   };
   ```
   - preparePlugins·applyFrmValuesByCategory·refreshPlugins·resetFrmInputs 가 switch 전에 등록표를 본다. 한 칸의 동작이 한 곳에 모인다.
   - 기존 필드 이름 훅(`applyFrmValuesCustom{Field}`, `renderColumn{Field}`)은 **등록표보다 먼저** 본다 — 파생 프로젝트가 덮어쓴 것이 그대로 이긴다.
   - 파생 프로젝트는 자기 `*_preset.js` 에서 `BuilderFieldTypes['custom.match_columns'] = {…}` 로 더한다.
4. 목록·상세는 같은 등록표에 `list`·`view` 키(렌더 함수 이름)를 더하는 것으로 2단계에 다룬다(renderColumn·renderViewValue switch).

- 바뀌는 파일(전부 옮겼을 때): 새 파일 2(서버·화면 등록표) + 조각 폴더, builder_form_helper.php·BuilderWebFormTrait.php·MY_Builder_WEB.php·app-page-form.js 의 switch 축소, form_base/side/tabs 래퍼 정리, 문서.
- 효과: 꾸밈 칸은 **등록표 PHP 1줄 + (필요하면) JS 1줄**, 자기 마크업 칸은 **등록표 1줄 + 조각 1개 + JS 항목 1개 + 문서**(약 10곳 → 4곳). 칸 목록이 설정에 드러나 IA → 설정 단계에서 에이전트·사람이 쓸 수 있는 칸을 바로 본다.

### 방안 C — 칸 단위 폴더 (완전 컴포넌트)

- `components/{name}/` 아래 `component.php`(PHP 클래스: defaults·attributes·render)·`component.js`(클래스: init/apply/read/reset)·`style.css`·`README.md`. 빌더가 폴더를 훑어 등록한다.
- 화면·목록·상세·필터·탭·모달도 같은 방식으로 클래스화.
- 바뀌는 파일: builder_form_helper.php·app-page-form.js·app-page-list.js 대부분 재작성, 레이아웃 뷰 47개, 자산 로딩 방식(번들 또는 동적 로드).
- 효과: 구조는 가장 깔끔하지만 템플릿 원칙과 부딪친다 — 얇은 추상 층(Component 기반 클래스·로더·등록기)이 여러 개 생기고, 파생 프로젝트가 덮어쓴 함수들이 대부분 사라진다.

### 비교 표

| | A 규약 정리 | **B 칸 종류 등록표** | C 칸 단위 폴더 |
|---|---|---|---|
| 범위 | 문서 + JS 훅 1개 | 폼 칸(1단계) → 목록·상세(2단계) | 화면 조각 전부 |
| 칸 하나 추가 (자기 마크업 칸) | 약 10곳 그대로 | 약 4곳 | 폴더 1개(3~4 파일) |
| 칸 하나 추가 (꾸밈 칸) | 3곳 | 1~2곳(등록표 PHP·JS) | 폴더 1개 |
| IA→설정→화면 길 | 그대로 | **칸 목록이 설정에 보임**, 빠진 조합을 코드가 앎 | 폴더 목록으로 보임 |
| 바뀌는 템플릿 파일 | 3 | 단계마다 3~6 (switch 하나씩) | 60+ |
| bizsoft 영향 | 전용 뷰를 `views/admin/layout` 으로 옮기면 충돌 감소(선택) | 필드 이름 훅이 먼저라 **그대로 동작**. app-page-form.js·builder_form_helper.php 를 사본으로 쓰므로 템플릿 변경 받을 때 두 파일 병합 비용은 있음(지금과 같은 종류) | 훅·공통 함수 대부분 깨짐 → 전용 칸 2개(763줄)와 preset.js 재작성 |
| koreadesk 영향 | 없음 | 템플릿 파일 교체만(전용 칸 없음) | 재작성 |
| 이행 | 한 번 | 칸 하나씩, 기존 switch 를 폴백으로 남겨 언제 멈춰도 동작 | 한꺼번에(중간 상태가 길면 두 방식 공존) |
| 위험 | 낮음 | 중간: 등록표와 switch 가 공존하는 동안 "어디가 이기나" 규칙 필요(필드 이름 훅 > 등록표 > 기존 switch) | 높음: 회귀 범위가 화면 전체, 재감사 필요 |
| 원칙 부합 | 부합(효과 작음) | 부합 — 층 하나(등록표)만 더하고, 데이터라 추상 클래스 없음 | 얇은 추상 층 여러 개 — 원칙과 충돌 |

---

## 4. 출력 이스케이프·CSP 유지 (방안별)

v3.0 감사에서 고친 것: `form_dropdown` 덮어쓰기(옵션 이스케이프), `showAlert` text 이스케이프, `escapeHtml`, CSP nonce·인라인 코드 없음, quill HTML 정화(등록·엑셀 가져오기).

| 항목 | A | B | C |
|---|---|---|---|
| 서버 마크업 | 그대로 | 조각도 CI `form_*` 헬퍼(덮어쓴 `form_dropdown` 포함)와 `html_escape` 로만 값 출력. **등록표 값은 클래스·속성 이름·에셋 이름만** 받고 HTML 조각은 받지 않는다(마크업은 조각 파일에만). 속성 값은 지금처럼 CI 헬퍼의 속성 출력 경로 유지 | 클래스 render() 가 헬퍼를 쓰도록 규칙화 필요 — 새 출력 경로마다 재감사 |
| 화면 스크립트 | 새 훅도 기존과 같이 함수 이름만 | 등록표 함수는 값을 `textContent`/`escapeHtml` 로 넣는 규칙을 등록표 머리 주석과 문서에 적고, 첫 이행(dropzone·quill)에서 지킨 예를 둔다. quill 은 정화된 HTML 만 `innerHTML` 로 넣는 예외임을 그 항목에 적는다 | 동일 규칙 + 동적 로드 때 CSP `script-src` 확인 |
| CSP | 변화 없음 | 변화 없음: 설정은 지금처럼 `addJsVars`(nonce 붙은 head.php 블록)로 내려가고, 등록표 JS 는 외부 파일(`addJS`) — 인라인 없음 | 번들·동적 import 를 쓰면 nonce/`strict-dynamic` 검토 필요 |
| quill 정화 | 그대로 | 저장 의미는 API 에 그대로 두고, 1~4단계에서는 등록표 `save.sanitize` 를 **표시만** 한다. API 판정을 등록표로 바꾸는 단계(5)는 따로 이슈로, 위험 대상 감사 | 재작성 범위에 들어감 |

---

## 5. 권장안과 단계 계획

**권장: 방안 B(칸 종류 등록표)를 폼 칸부터, 방안 A 의 규약 정리를 0단계로 함께.**
이유: 칸 하나 추가 비용이 비싼 칸에서 크게 줄고, 칸 목록이 설정에 드러나 "IA → 설정" 단계가 짧아진다. 기존 switch 를 폴백으로 두므로 아무 단계에서 멈춰도 동작하고, 파생 프로젝트의 필드 이름 훅이 그대로 이긴다. 더하는 층은 등록표 하나(설정 파일 + JS 객체)뿐이다.

단계(각각 이슈 하나 크기):

| 단계 | 할 일 | 바뀌는 곳 | 확인 |
|---|---|---|---|
| 0 | 규약 문서화: 칸 추가 체크리스트(2장 표), 파생 프로젝트 전용 칸은 `views/{플랫폼}/layout` 에(`builder_view` 폴백), `get_admin_form_textarea`(`sub_type` 오타) 처리 결정 | form.md, (bizsoft 에 안내 요청) | 문서 |
| 1 | 서버 등록표 도입 + `builder_assets` 로 `addFormAssets` switch 를 데이터로. 꾸밈 칸(cleave·flatpickr·coloris·select2·selectpicker·autosize)부터 옮김. 기존 case 는 폴백 | builder_field_types_config.php(새), builder_form_helper.php, BuilderWebFormTrait.php | 옮기기 전후 칸 HTML 비교 시험(칸별 렌더 결과가 같음) |
| 2 | 화면 등록표 `app-page-field-types.js` + app-page-form.js 네 함수가 등록표를 먼저 보게. 우선순위(필드 이름 훅 > 등록표 > switch) 시험 | app-page-field-types.js(새), app-page-form.js | 화면 스크립트 시험, 브라우저(add·edit·side) |
| 3 | 자기 마크업 칸 이행: dropzone-single·dropzone-full(에셋 특례 제거), onoff, quill(textarea→custom 예외 제거, `form_types`·`side_fallback`). 뷰는 조각 하나로, 기존 `form_*_custom_*` 파일은 폴백으로 남김 | 칸별 2~4 파일 | 칸별 회귀 시험 + 브라우저 |
| 4 | 목록·상세: 등록표 `list`·`view` 키로 renderColumn·renderViewValue switch 축소 | app-page-list.js, app-page-view.js | 목록·상세 시험 |
| 5 (선택) | 저장 의미를 등록표 `save` 로(onoff 'N', quill 정화) — 위험 대상 감사 | MY_Builder_API, BuilderApiCrudTrait, BuilderApiExcelImportTrait | 감사(`AUDIT_TARGET=risk`) |
| 6 (선택) | 필터·탭·모달 조각: 필터 칸이 같은 등록표를 쓰도록(filter.php 가 폼 칸과 같은 입력 생성 경로를 쓰는지 먼저 확인) | filter.php, app-page-form.js 필터 부분 | 시험 |

코드 diff 가 쌓이므로 `docs/template-audit.md` 기준에 따라 3단계 뒤 또는 5단계 전에 다음 태그 감사를 넣는 것이 맞다.

---

## 6. 열린 질문 (사용자 결정)

1. **방향**: 방안 B(권장)로 갈지, A 만 할지, C 를 원하는지.
2. **범위 순서**: 폼 칸 → 목록·상세 순서가 맞는지, 아니면 목록 열(renderColumn)을 먼저 원하는지.
3. **bizsoft 전용 칸 위치**: bizsoft 의 `form_grid_custom_frame_categories.php`·`form_grid_custom_match_columns.php` 를 `views/admin/layout/` 으로 옮기도록 bizsoft 세션에 요청할지(템플릿 변경 없이 지금도 가능 — `builder_view` 폴백. 옮기기 전에 bizsoft 에서 폴백이 실제로 도는지 브라우저 확인 필요).
4. **에셋 상시 로드**: quill·tagify 를 모든 폼 화면에서 붙이는 지금 방식(addFormScripts)을 이행 때 "쓰는 화면만"으로 바꿔도 되는지(파생 프로젝트가 화면 JS 에서 Quill·Tagify 를 칸 없이 쓰고 있으면 깨짐 — bizsoft 확인 필요).
5. **조각 폴더 이름**: `views/builder/fields/` 로 할지, 기존 `views/builder/custom/`(onoff·group_addr_daum 가 이미 있음)을 넓혀 쓸지.
6. **저장 의미(5단계)** 를 컴포넌트화에 넣을지, API 쪽에 계속 따로 둘지.
7. `get_admin_form_textarea()` — 쓰는 곳이 없고 `sub_type` 오타로 quill 분기가 동작하지 않는다. 지울지, 고쳐서 둘지(보관용 파일 규칙에 해당하지 않음, 판단 필요).

## 7. 확인하지 못한 것

- 브라우저로 화면을 띄워 보지 않았다(코드 읽기만). 2장의 파일 수는 이름 검색과 읽기로 센 것이라 ±1~2 차이가 있을 수 있다.
- filter.php·form_modal.php·view_grid 의 칸 생성 경로는 자세히 읽지 않았다(6단계 전에 확인).
- bizsoft 의 app-page-form.js·builder_form_helper.php 사본이 템플릿과 얼마나 다른지(차이 내용)는 보지 않았다 — 파일이 다르다는 것만 확인.
