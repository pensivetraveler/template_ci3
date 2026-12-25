# 컴포넌트화 검토 (빌더-98)

- 날짜: 2026-12-03, 기준 커밋 v3 `0824a46`(1차), `888b544`(2차 개정), `180dbcf`(3차 개정), `a84524c`(4차 개정), `c751886`(5차 개정 — 로드맵 확인 답 0-1), `160af51`(6차 개정 — 화면 문맥·프리셋 5-2), `dadf969`(7차 개정 — 인스턴스 id·클래스화 5-3), `43939d5`(8차 개정 — 모달 안 목록 5-4), `b850fae`(9차 개정 — 8장 질문 답), `cf06f5d`(10차 개정 — 폼 mode 를 CRUD 말로 5-5), `a71fa99`(11차 개정 — B+ 확정·v4 시작)
- 범위: **화면 조각** — 폼 칸·목록·상세·필터·탭·모달을 서버 뷰, 화면 스크립트, 설정을 묶은 재사용 단위로 보는 검토(사용자 확인 2026-12-03).
- **2차 개정(같은 날)**: 사용자 방향 — "컴포넌트화는 결국 WordPress Elementor 같은 빌더 형태로 연결돼야 한다. v3.0 에서 이 논의를 진행한다." 그래서 1차의 방안 비교(칸 하나 추가 비용 줄이기)를 **시각 빌더가 다룰 수 있는 컴포넌트 모델**이라는 기준으로 다시 봤다(3~4장 새로 씀, 5장 이후 개정).
- **3차 개정(같은 날)**: 사용자가 용어와 버전 로드맵을 정했다(아래 0장). Elementor 같은 빌더는 **시각 빌더**라 부르고, 시각 빌더 개발은 **v6.0** 에서 한다. 그래서 7장 단계를 버전별로 다시 나누고, 8장 질문 중 답이 나온 것을 정리했다.
- **11차 개정(2026-12-04)**: 사용자가 **방향 B+ 를 확정하고 v4 를 시작**했다 — v4 브랜치는 **v3.1 태그**에서 만들었다(v3 `a71fa99` 와 맞춤). 8장 6(bizsoft 칸 뷰 이동)·7(quill·tagify 쓰는 화면만 로드)은 둘 다 v4 안에서 한다(6 은 칸 컴포넌트 단계). 0-1·7장·8장에 반영. v4 작업은 `scripts/worktree-setup.sh 빌더-N v4`(docs/session-workflow.md), 이 문서의 개정은 계속 v3 대상이다(v3→v4 merge 로 따라감).
- **10차 개정(2026-12-04)**: 네 번째 지점 — add/edit 와 create/update 두 벌의 말. **폼 mode 와 칸 규칙을 데이터 동작(`create`·`read`·`update`, 검색 폼은 `filter`)으로 통일**하고, add·edit 는 화면(주소·메서드·프리셋) 이름으로만 남긴다 — 사용자 제안, 보탬(read·filter)과 이어지는 규칙(화면 밖 폼 블록 mode, 저장 요청 대조, 복제)은 제안대로(5-5, 8장 11).
- **9차 개정(2026-12-04)**: 8장의 v4.0 착수 전 질문에 사용자가 답했다 — 작업 순서·저장 의미·`get_admin_form_textarea`·문맥 밖 권한·문맥 이름·id 모양·모달 깊이·모달 안 사이드 폼·`pick` 결과는 권장안대로, 화면 간 이동 버튼(actions·buttons)은 **v4 에서 블록 props 로 옮긴다**(권장안과 다름). add/edit·create/update 는 질문 하나로 답하지 않고 **네 번째 지점으로 따로 정리**한다(8장 11). 5-2·5-4·7-1·8장에 반영.
- **8차 개정(같은 날)**: 모달 안에 목록 같은 블록을 띄우는 방법 — 모달을 블록의 **틀(layout)** 하나로 보고, **열 때 서버에서 fragment 를 받아 끼우는 방식**을 표준으로 정했다. 모달 안 내용은 다른 화면의 블록을 가리키고(`source`), v4.0 에서는 `pick`(레코드 고르기)을 먼저 한다 — 사용자 고민, 권장안대로 결정(5-4).
- **7차 개정(같은 날)**: 한 화면에 폼·목록이 여러 개 놓일 수 있으므로 지금의 단일 id(`formRecord` 등)를 widget 마다 고유한 id 로 바꾸고, 그것을 받도록 화면 스크립트를 클래스화한다 — 사용자 지적, 권장안대로 결정(5-3, 7-1 새 4단계).
- **6차 개정(같은 날)**: 컴포넌트 정의 위치를 `config/extra/builder/components` 로 정했다(사용자). 화면 기본값을 "빈 화면(blank) + widgets" 로 둘 때 list·add·edit·view 를 어떻게 정의하나 — **화면 = 문맥, 내용 = widgets, list 같은 이름 = 프리셋** 으로 정했다(사용자 동의, 5-2).
- **4차 개정(같은 날)**: 사용자가 로드맵 버전을 **하나씩 올렸다**(컴포넌트화 v3.0 → **v4.0**, … PMS 연결 v7.0 → **v8.0**). 이 문서의 로드맵 번호는 모두 새 번호다. 2차 개정 줄의 "v3.0 에서 이 논의를 진행" 은 당시 말 그대로 둔다. "v3.0 감사"·"v3 코드"·"기준 커밋 v3" 는 지금 템플릿(브랜치 v3, 감사 태그 `v3.0`)을 말한다.
- 이 문서는 검토만 한다. 코드는 바꾸지 않았고, 구현은 방향을 정한 뒤 별도 이슈로 한다.
- 판단 기준
  1. **IA 항목 → 설정 → 화면**으로 가는 길이 짧아지는가(템플릿 목적: 빠른 MVP).
  2. 나중에 **시각 빌더(v6)·PMS(v8)가 같은 컴포넌트·같은 데이터를 다룰 수 있는가**(2차 기준).
  3. 템플릿 원칙(과한 추상화 없음, 한 파일에 몰지 않음, 설정 키 지우지 않음, 파생 프로젝트 훅 유지, v3.0 감사의 출력 이스케이프·CSP 유지)을 지키는가.

**목차**: 0 용어와 버전 로드맵 · 1 현재 구조 · 2 칸 하나 추가 비용 · 3 Elementor 구조 요약 · 4 Elementor ↔ 템플릿 대응과 간극 · 5 방안 비교(개정) · 6 보안·CSP · 7 권장안과 버전별 단계 · 8 열린 질문 · 9 확인 못 한 것 · 부록 1차 방안 원문

---

## 0. 용어와 버전 로드맵 (사용자, 2026-12-03 — 추정, 같은 날 번호를 하나씩 올림)

- **v3.0** 은 지금 템플릿 그대로다 — 감사(docs/template-audit.md)를 통과하면 태그 `v3.0` 을 다는 단계이고, 파생 프로젝트 koreadesk(v3 에서 시작)·bizsoft(v2 에서 시작해 v3 로 옮김)가 쓰는 기준이다. 컴포넌트화는 그 다음 **v4.0** 부터다.

- **시각 빌더**: WordPress Elementor 같은 끌어 놓기·속성 패널·미리보기 방식의 화면 편집기. 이 문서의 "편집기"는 모두 시각 빌더의 편집 화면을 말한다.
- **컴포넌트**: 시각 빌더가 고르고 배치하는 단위. 칸 컴포넌트(`field.*`)와 블록 컴포넌트(`block.*`) 두 층(5-1).

| 버전 | 내용 | 이 문서에서 |
|---|---|---|
| **v4.0** | 지금 있는 **관리자 페이지** 코드의 컴포넌트화 | 7장 v4.0 단계 — 이 문서의 직접 범위 |
| v5.0 | 관리자 페이지가 아닌 **사용자 페이지**(`web` 플랫폼)에 설정·컴포넌트 적용 | 같은 컴포넌트 모델을 사용자 페이지로 넓힘. 내용 중심 블록·스타일 토큰·반응형 |
| v6.0 | 사용자 페이지 개발용 **시각 빌더** 개발 | 편집기, 미리보기, 저장소·권한·편집기 CSP 결정 |
| v7.0 | PMS 쪽 개발 문서(PRD, SDD 등) 양식 확정, 다른 언어로 확장 | 컴포넌트·리소스 정의가 **특정 언어(PHP)에 묶이지 않은 데이터**여야 함. 설계와 이슈 나누기: [v7-docs-and-languages.md](v7-docs-and-languages.md) (빌더-263) |
| v8.0 | PMS 에서 시각 빌더로 관리자·사용자 페이지를 만드는 기능 연결 | v4 에서 만든 **관리자 컴포넌트도 시각 빌더가 다룰 수 있어야** 함. 설계와 이슈 나누기: [v8-pms-pages.md](v8-pms-pages.md) (빌더-294) |

이 로드맵이 v4.0 설계에 주는 요구(7장 "v4.0 에서 미리 정할 것"으로 이어짐):

1. v4.0 의 컴포넌트 정의는 v5(사용자 페이지)·v6(시각 빌더)·v8(PMS)이 **그대로 읽는 형식**이어야 한다 → schema 를 데이터로, 이름은 한 번 정하면 바꾸지 않음, `version` 키.
2. v7 의 "다른 언어로 확장"을 생각하면 정의 파일은 **JSON 으로 옮길 수 있는 값만**(문자열·숫자·불·배열·객체) 쓴다. PHP 상수·함수·클래스 이름을 값에 넣지 않는다.
3. 관리자 페이지와 사용자 페이지가 **같은 컴포넌트 모델·같은 등록표**를 쓴다(v5 에서 따로 만들지 않음).
4. 시각 빌더(v6) 전에 반드시 있어야 하는 안전장치 — 구조 값 허용 목록, schema 검사 — 는 v4.0 에 넣는다. 편집기 자체는 v4 에 넣지 않는다.

### 0-1. 로드맵 확인 (사용자 답, 2026-12-03)

| 질문 | 답 | 이 문서에 주는 뜻 |
|---|---|---|
| v4.0 브랜치 | **새 v4 브랜치**. ~~v3.0 태그 시점에서~~ → **v3.1 태그에서** 만들었다(사용자 2026-12-04, 11차).  v3 는 수정·보안 패치만 받는 유지 브랜치 | 컴포넌트화 이슈는 v4 브랜치에서. v3 에 컴포넌트화 변경을 넣지 않는다 |
| v4.0 착수 시점 | **v3.0 감사 태그를 단 뒤** | 이 검토 문서는 기록으로 두고, 0단계부터 태그 뒤에 시작 |
| 파생 프로젝트 | **기존(bizsoft·koreadesk·histable-erp)은 v3 유지** | v3 를 유지 브랜치로 오래 둔다. v4 설계는 기존 프로젝트 이행 비용에 덜 묶인다 — 다만 훅 지점·공통 메서드는 새 프로젝트를 위해 그대로 유지 |
| 컴포넌트 정의 형식 | **PHP 배열 + JSON 으로 옮길 수 있는 값만** | 0장 요구 2 를 검사기(2단계)가 강제. JSON 은 내보내기 명령으로 |
| PMS | **새로 만들 제품**(아직 저장소 없음) | v7·v8 에서 PMS 가 읽을 형식 = 컴포넌트 schema + 리소스 JSON. 템플릿 쪽에서 미리 할 것은 형식 고정뿐 |
| v7 "타 언어로의 확장" | **다른 프로그래밍 언어**(CI3/PHP 밖으로 같은 빌더) | schema 가 **언어 사이의 계약**. 뷰 조각·JS 항목은 언어별 구현, 정의·리소스는 공통 데이터 |
| v6 시각 빌더 사용자 | **개발자·에이전트 → 고객사 담당자, 단계적으로** | v6 첫 단계는 개발용(파일 적용). 고객사 편집은 그 뒤 단계 — 권한·저장·감사 요구가 그때 커짐 |
| v5 사용자 페이지 종류 | 소개·랜딩, 회원 기능, 게시판·목록·상세, **쇼핑·결제 모두** | v5 블록 범위가 넓다. 결제는 위험 대상(감사)이고 외부 결제사 연동이 들어옴 — v5 안에서도 나눠야 함 |
| PHP·프레임워크 | **v4 도 CI3·구형 PHP 유지** | 컴포넌트 코드는 구형 PHP 문법으로. 화면 쪽도 번들러 없이 지금 방식 유지 |
| v4.0 범위 | 빌더 CRUD 화면 + **전용 관리 화면**(메뉴 관리·시스템 설정·로그·달력·차트 등) + **관리자 대시보드**. 테마 정리는 제외 | 7-1 에 전용 화면 단계를 더함(아래) |
| v6 설정 원본 | **파일 원본 + DB 덮어쓰기** — 개발자가 만든 화면은 파일(git), 고객사가 고친 것은 DB 에 따로 저장해 파일 위에 덮음 | 리소스 로더에 "덮어쓰기 층" 자리를 남겨 둘 것(v4 에서는 자리만). 덮어쓰기도 schema 검사를 통과해야 함 |
| 일정 | **일정 없음, 순서만** | — |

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


---

## 3. Elementor 구조 요약 (비교 기준)

공식 개발자 문서(developers.elementor.com, elementor/elementor 저장소 docs)와 대조용으로 Gutenberg·Budibase 문서를 봤다. 확인 못 한 것은 [미확인]으로 적는다.

| 개념 | Elementor 에서 | 출처 |
|---|---|---|
| 위젯 | PHP 클래스 하나: `get_name()`(저장 id), `get_title/icon/categories`, `register_controls()`(설정 schema), `render()`(PHP 출력), `content_template()`(편집기 미리보기용 JS 템플릿) | developers.elementor.com/docs/widgets/ |
| 컨트롤(설정 schema) | `add_control(id, [type, label, default, condition, dynamic, global, selectors])`. 타입 TEXT·SELECT·SWITCHER·MEDIA·REPEATER·COLOR… 섹션·탭(Content/Style/Advanced)으로 묶음. 반응형 값은 키 접미사(`_tablet`, `_mobile`) | …/docs/editor-controls/ |
| 저장 | 페이지 = **요소 트리 JSON** `{id, elType(container/section/column/widget), widgetType, settings, elements[]}` 를 게시물 메타에 저장(키 이름 `_elementor_data` 는 [미확인: 문서 직접 확인 못 함]) | …/docs/data-structure/ |
| 렌더 | 프론트: 서버가 트리를 재귀로 `render()`. 편집기(V3): `content_template()` 으로 즉시 다시 그림 → **PHP·JS 이중 구현**. 신형 Atomic(V4)은 twig 템플릿 하나를 PHP Twig·JS Twing 이 같이 씀 | …/docs/widgets/widget-rendering/, 저장소 docs/atomic-builder/atomic-widgets/rendering.md |
| V4 의 교훈 | **데이터 schema(`define_props_schema`)와 편집 UI(`define_atomic_controls`, `bind_to`)를 나눔**. 값에 타입 태그 `{ $$type, value }` | docs/atomic-builder/ |
| 데이터 바인딩 | Dynamic Tag: 컨트롤 값 자리에 "데이터 출처 + 인자" 참조. 출처의 반환 범주(TEXT·URL·IMAGE…)가 컨트롤의 `dynamic.categories` 와 맞을 때만 선택 가능. Loop Grid: 항목 템플릿 하나 + 질의(WP_Query) → 반복, 항목 안의 태그는 현재 레코드를 문맥으로 | …/docs/dynamic-tags/, elementor.com/help/loop-grid/ |
| 전역 스타일 | Kit: 전역 색·글꼴 토큰. 값 대신 참조(`__globals__: {title_color: "globals/colors?id=primary"}`) 저장. 인스턴스 스타일은 `{{WRAPPER}}` 로 위젯 범위 한정, 게시물별 CSS 파일 생성 | …/docs/editor-controls/global-style/, selectors/ |
| 등록·자산 | `elementor/widgets/register` 훅에 위젯 등록. `get_script_depends()/get_style_depends()` — **그 위젯이 페이지에 있을 때만 자산 로드** | …/docs/managers/registering-widgets/, scripts-styles/widget-scripts/ |
| 버전·이행 | 일반 이행 틀은 문서에서 못 찾음. 관례는 "**컨트롤 id 를 바꾸지 말고 새 id 를 더한다**"(아이콘 전환 사례). Gutenberg 는 `deprecated[]`(attributes·migrate)로 명시적 이행 | developers.elementor.com/new-control-icons/, Gutenberg block-deprecation |
| 보안 | 반복된 저장형 XSS(CVE-2025-4566·11220·14732, CVE-2026-6127): 위젯 설정 값이 이스케이프 없이 속성·DOM 으로 출력. 서드파티 "HTML tag" 설정 — **태그 이름 같은 구조 값은 허용 목록으로 검사해야 한다**. raw HTML 은 별도 권한(unfiltered_html) | Wordfence·WPScan 공지 |
| CSP | 공식 CSP 지원 문서 없음 [미확인]. 편집기는 iframe·인라인 설정 스크립트에 기대고, Underscore 템플릿 컴파일은 `new Function`(= unsafe-eval)일 가능성이 큼 [추론] | — |

대조:

- **Gutenberg**: `block.json` 의 `attributes` 가 타입 선언. 동적 블록은 속성만 저장하고 서버 `render.php` 로 그림(편집기는 React `edit()`). Block Bindings 가 Dynamic Tag 에 해당.
- **Budibase(데이터 앱 빌더)**: 컴포넌트 정의 `schema.json` 의 `settings[]` 에 `dataProvider`(데이터 출처)·`field`(필드 고르기)·`event`(동작) 같은 **데이터 앱용 설정 타입**이 있고, `context[]` 로 자식에게 레코드를 넘긴다. 화면은 컴포넌트 트리 JSON.

**핵심 관찰**: Elementor 는 "내용(게시물) 중심" 빌더라 데이터 바인딩이 WordPress 게시물·WP_Query 에 묶여 있다. 템플릿은 반대로 "엔티티 CRUD 중심"이다. 따라서 목표 모양은 **Elementor 의 편집 경험(위젯 패널·트리·속성 패널·미리보기) + Budibase 의 데이터 모델(엔티티·필드·질의 바인딩)** 이다.

---

## 4. Elementor ↔ 템플릿 대응과 간극

### 4-1. 대응표

| Elementor | 템플릿에 지금 있는 것 | 상태 |
|---|---|---|
| 위젯(widget) | 칸 종류(type/subtype), 화면 블록(list·form·view·filter·tabs·excel) | 개념은 있음. 목록이 코드 switch 에만 있음(2장) |
| 컨트롤 schema | 칸 항목 키(form.md 3장 표), 기본값 `builder_form_base*`, 메서드 키(route-method-nav.md 표) | **사람이 읽는 문서로만 있음**. 기계가 읽는 schema 없음 |
| 요소 트리 JSON | 통합형 리소스 파일 `config/extra/{flag}/resources/{클래스}.php`(엔티티 하나 = 배열 하나) | 있음. 함수 없는 순수 배열이라 JSON 으로 바꿀 수 있음. 단 **트리가 아니라 평평함**(아래) |
| container/section/column | 폼 grid 의 `colspan`, `tab_index`/탭 정의, 그룹(`group_attributes`) | 평평한 칸 목록에 배치 정보를 섞어 둠 |
| 페이지에 위젯 여러 개 | 메서드 설정 `widgets => []`, 화면 종류 `type => 'widgetGroup'` | **자리만 있음 — 읽는 코드 없음**(route-method-nav.md "미구현") |
| 같은 위젯을 다른 틀에 | 메서드 설정 `layout => {default, allowed: [base, page, modal, offcanvas, fragment]}` | **자리만 있음 — 읽는 코드 없음**. 지금은 목록 사이드 폼(offcanvas)·목록 모달 상세가 각자 특례 |
| render() | 레이아웃 뷰 + `builder_form_helper` 함수 + `builder_view()` | 있음. 하지만 화면 블록을 **하나만 따로** 그리는 길은 없음(화면 전체 단위) |
| content_template()(편집기 미리보기) | 없음 | 4-2 참고 |
| Dynamic Tag | `option_attributes`(option_type db·api·script), 목록 열 = 모델 필드, `identifier`, 화면 JS 의 `render.callback` | 데이터 바인딩이 **기본**이라 오히려 Elementor 보다 앞섬. 다만 "출처 범주 ↔ 칸 타입" 검사가 없음 |
| Loop Grid | 목록(datatable) + `renderColumn{Field}`·`render.callback` | 있음(표 형태만). 카드형 반복 등 다른 모양 없음 |
| Kit(전역 토큰) | 테마(관리자 템플릿) CSS 와 `custom.css` | 토큰 참조 개념 없음 [자세히 안 봄] |
| 반응형 | `col-md-{colspan}` 하나 | 기기별 값 없음 |
| 위젯 등록 훅 | 없음(switch). `addFormAssets()` 가 `get_script_depends` 와 비슷 | 2장 참고 |
| 버전·이행 | 없음. 대신 원칙 "쓰이지 않는 빌더 설정 키는 지우지 않는다" | Elementor 관례("id 를 바꾸지 말고 더한다")와 같은 방향 |

### 4-2. 간극 — 시각 빌더로 가려면 없는 것

1. **기계가 읽는 컴포넌트 schema**: 칸·블록마다 "어떤 설정을 받는지(타입·기본값·허용 값·바인딩 가능 여부)"를 데이터로 갖고 있어야 속성 패널을 그리고 값을 검사할 수 있다. 지금은 문서 표와 switch 뿐이다.
2. **트리 모양의 화면 데이터**: 화면 = 블록 트리(행·칸·탭·블록). 지금은 메서드 하나 = 블록 하나(category/type)이고, 폼 안 배치는 칸 항목에 섞인 `colspan`·`tab_index` 다. `widgets`·`layout` 자리를 살리는 것이 가장 자연스럽다.
3. **블록 단독 렌더**: 편집기 미리보기의 바탕. 템플릿 CSP(스크립트는 nonce 만, eval 계열 금지)에서는 Elementor V3 식 JS 템플릿 미리보기가 맞지 않으므로 **서버 렌더 결과를 받아 끼우는 방식**이 맞다. 이를 위해 "블록 하나를 `fragment` 틀로 그리는 주소"가 필요하다 — `layout.allowed` 에 `fragment` 가 이미 적혀 있다.
4. **설정 저장소**: 지금 설정의 원본은 PHP 파일이고, 바꾸는 길은 사람·에이전트의 편집과 CLI 변환(`resource_to_merged` 등)뿐이다. 편집기가 쓰려면 "JSON 으로 내보내기·검사·적용" 길과, 원본을 파일로 둘지 DB 로 둘지의 결정이 필요하다(8장 질문). 웹 요청이 PHP 파일을 직접 쓰는 것은 피한다(실행 코드 쓰기).
5. **설정 값의 신뢰 경계**: 지금 설정은 개발자만 쓰므로 믿고 쓴다. 그런데 설정 값이 **파일 경로·함수 이름**으로 쓰이는 곳이 있다 — `builder_view("…custom_".$item['view'])`, `window[column.render.callback]`, option `script` 의 함수 이름, 메서드 `properties.perform`(PHP 메서드 이름). 편집기로 설정을 바꿀 수 있게 되는 순간 이것들은 공격 면이 된다(Elementor CVE 들의 교훈). schema 의 허용 목록 검사가 먼저 있어야 한다.
6. **스타일 토큰·반응형**: 관리자 CRUD 화면에는 급하지 않다. 사용자 앞 화면(`web` 플랫폼, 지금 `views/web/page/home.php` 하나)을 빌더로 만들 계획이면 필요하다(8장 질문).

---

## 5. 방안 비교 (2차 개정)

1차의 A·B·C(부록)를 "시각 빌더로 이어지는가"로 다시 보면:

| | A 규약 정리 | B 칸 종류 등록표 (1차 권장) | **B+ schema 있는 컴포넌트 등록표 (2차 권장)** | C 칸 단위 폴더·클래스 |
|---|---|---|---|---|
| 시각 빌더 연결 | 안 됨 | 부분 — 등록표가 위젯 목록이 되지만 설정 schema·트리가 없음 | **됨** — 등록표 = 위젯 패널, schema = 속성 패널·검사, `widgets` 트리 = 캔버스, fragment 렌더 = 미리보기 | 됨(Elementor V3 와 가장 닮음) |
| IA→설정→화면 | 그대로 | 짧아짐 | 짧아짐 + **schema 검사기**로 설정 실수를 바로 잡음(에이전트에 특히 유리) | 짧아짐 |
| 바뀌는 것 | 문서 | switch → 등록표 | B + schema 형식, 검사 CLI, `widgets`·`layout` 구현, fragment 렌더 | 거의 전부 재작성 |
| 원칙 부합 | 부합 | 부합 | 부합 — 더하는 층은 "등록표(데이터)" 하나. 컴포넌트는 클래스가 아니라 **설정 배열 + 뷰 조각 + JS 항목** | 얇은 추상 층 여러 개(기반 클래스·로더·등록기) — 충돌 |
| 파생 프로젝트 | 영향 없음 | 필드 이름 훅 우선이라 그대로 | 같음. 설정이 schema 검사를 통과하지 않으면 개발 환경에서만 경고(처음엔 막지 않음) | 훅·공통 함수 대부분 깨짐 |
| 위험 | 낮음 | 중간 | 중간 — 단계별로 멈출 수 있음. 편집기(설정을 웹에서 쓰기)는 맨 뒤·별도 감사 | 높음 |

**왜 C 가 아니라 B+ 인가**: Elementor V3 의 "위젯 = PHP 클래스 + JS 템플릿" 은 이중 구현 비용 때문에 Elementor 스스로 V4 에서 "schema(데이터)와 UI 분리, 템플릿 하나"로 옮겼다. 템플릿은 이미 "설정 배열이 원본" 인 구조라 V4 쪽 모델에 더 가깝다. 클래스 계층 없이 **schema 를 데이터로** 두면 Elementor V4 의 장점을 얻으면서 템플릿 원칙을 지킨다.

### 5-1. B+ 의 모양

**컴포넌트 두 층**

| 층 | 예 | 지금 이름 |
|---|---|---|
| 칸 컴포넌트 | text·select·onoff·dropzone-single·quill·tag… | 칸 type/subtype |
| 블록 컴포넌트 | list(표)·form·view·filter·tabs·excel·(새) 카드 반복·통계·HTML 글 | 메서드 category/type |

**컴포넌트 정의 = 설정 배열 하나** — 위치는 `config/extra/builder/components/{name}.php`(사용자 결정 2026-12-03), 컴포넌트당 파일 하나(사람이 찾기 쉽고 한 파일에 몰리지 않게). 파생 프로젝트 전용은 `config/extra/{플랫폼}/components/`:

```php
// config/extra/builder/components/field.dropzone-single.php (예시)
return [
    'name' => 'field.dropzone-single',       // 저장 id. 한 번 정하면 바꾸지 않는다
    'title' => 'File (single, dropzone)',
    'category' => 'file',
    'version' => 1,
    'props' => [                             // 데이터 schema (편집 UI 와 분리)
        'field'    => ['type' => 'field', 'required' => true],            // 엔티티 필드 고르기 (Budibase field)
        'label'    => ['type' => 'text', 'default' => ''],
        'rules'    => ['type' => 'rules', 'default' => ''],
        'colspan'  => ['type' => 'int', 'enum' => [1,2,3,4,5,6,7,8,9,10,11,12], 'default' => 12],
        'max_size' => ['type' => 'int', 'bindable' => false],
    ],
    'controls' => [ /* 선택: 속성 패널 묶음·표시 조건 — 편집기 단계에서 */ ],
    'render' => ['view' => 'fields/dropzone-single', 'form_types' => ['base', 'grid']],
    'assets' => ['dropzone'],
    'js' => 'field.dropzone-single',         // 화면 등록표 항목 이름
    'save' => [],                            // 저장 의미 표시(onoff 'N', quill 정화) — 판정은 API 에 그대로
];
```

- 지금 칸 항목 키(`field`, `label`, `rules`, `attributes`, `form_attributes`, `option_attributes`, `group`…)는 **모든 칸 컴포넌트의 공통 props** 로 한 번만 적는다(`components/field._base.php`). 컴포넌트별 파일은 더하는 것만.
- 블록 컴포넌트의 props 는 지금 메서드 키(`actions`, `buttons`, `exports`, `properties.*`)와 리소스 섹션(`form`·`list`·`view`…) 참조다. 예: `block.list` 의 props `{resource: {type: 'resource-config', kind: 'list'}, actions: {…}, filter: {…}}`.
- 화면 JS 등록표(1차 B 의 `BuilderFieldTypes`)는 그대로 쓰고, 이름을 컴포넌트 `name` 과 맞춘다.

**화면 트리 = 메서드의 `widgets`**(지금 자리만 있는 키를 구현):

```php
'methods' => [
    'list' => [
        'category' => 'list', 'type' => 'table', 'subtype' => 'datatable',   // widgets 가 없으면 지금처럼 블록 하나
    ],
    'dashboard' => [
        'category' => 'blank',                                                 // 문맥: 빈 화면 (5-2)
        'type' => 'widgetGroup',
        'widgets' => [
            ['id' => 'w1', 'component' => 'block.stat',  'settings' => ['resource' => 'projects', 'metric' => 'count'], 'colspan' => 4],
            ['id' => 'w2', 'component' => 'block.list',  'settings' => ['resource' => 'projects', 'limit' => 5],     'colspan' => 8],
        ],
    ],
],
```

- `widgets` 가 비면 그 화면 프리셋의 기본 구성(5-2)을 쓴다 — 지금의 category/type 으로 블록 하나를 만든 것과 같다 → **기존 화면은 그대로**.
- 폼 안 칸 배치(`colspan`·`tab_index`·group)도 같은 트리 표현으로 읽을 수 있게 **변환 함수**를 둔다(원본 형식은 바꾸지 않음). 편집기는 트리로 보여 주고, 저장은 지금 형식으로 되돌린다.
- `layout`(page·modal·offcanvas·fragment) 를 구현하면 목록 사이드 폼·모달 상세 특례를 "같은 블록, 다른 틀" 로 정리할 수 있고, `fragment` 가 미리보기 렌더가 된다.

**데이터 바인딩**: 템플릿은 이미 엔티티 바인딩이 기본이다. schema 의 prop 타입에 `field`·`resource-config`·`options-source`(지금 `option_attributes`)를 두고, 검사기가 "그 필드가 모델·설정에 있는지, 칸 타입과 맞는지"를 본다(Elementor 의 범주 맞추기, Budibase 의 field 타입). 카드형 반복(Loop Grid)은 블록 컴포넌트 하나(`block.repeat`: 질의 = list 설정 재사용, 항목 = 칸 컴포넌트 트리)로 나중에 더한다.

### 5-2. 화면 = 문맥 + 프리셋 + widgets (6차, 사용자 동의)

컴포넌트로 화면을 조립하면 **화면의 기본 상태는 빈 화면(blank)에 widgets 를 조합하는 형태**가 된다. 그러면 지금 빌더 설정의 list·add·edit·view 를 무엇으로 정의하나가 문제다. 답: **화면 종류가 아니라 "화면 문맥 + 기본 widgets 프리셋"** 이다.

**지금 list·add·edit·view 가 한 이름에 묶어 둔 네 가지**

| 역할 | 예 | 갈 곳 |
|---|---|---|
| ① 주소·권한 | `/admin/projects/edit/3`, mode `update` → 메뉴 권한 비트, 식별자 필요 여부 | **화면(메서드)에 남음** |
| ② 데이터 문맥 | list = 목록 질의, add = 새 레코드, edit·view = 식별자로 찾은 레코드 하나 | **화면이 제공**, widget 이 받아 씀 |
| ③ 기본 구성 | list = 필터 + 표 + 사이드 폼, add·edit = 폼, view = 상세 | **widgets** |
| ④ 화면 간 연결 | 목록 행 수정 → edit, 폼 저장 뒤 → list | **블록 props(버튼·동작)로 옮김** — v4 5단계(9차, 사용자 결정) |

지금은 ③이 화면 종류에 고정돼 있어 빈 화면을 표현할 수 없다. 그래서 대시보드는 (5단계 전까지) `view` 메서드에 `category => 'view', type => 'dashboard'` 를 빌려 쓰고(`admin_route_config.php`), 로그인처럼 엔티티 없는 화면은 `form/auth` 특례로 그린다.

**1. 화면 문맥(context)** — 화면이 무엇을 제공하는지만 정한다. 지금의 `category` + `mode` 가 이 역할을 한다.

| 문맥 | 지금 이름 | 식별자 | 권한(mode) | widget 에 넘기는 것 |
|---|---|---|---|---|
| `blank` (**기본값**) | (새로) | 없음 | `read` 또는 `''` | 없음 — 각 widget 이 스스로 리소스를 고름 |
| `collection` | list | 없음 | `read` | 리소스 + 필터 상태 |
| `record.new` | add | 없음 | `create` | 리소스 + 빈 레코드 |
| `record.edit` | edit | 필요 | `update` | 리소스 + 레코드 |
| `record.read` | view | 필요 | `read` | 리소스 + 레코드 |
| `action` | action | 상관없음 | 지정 | 화면 없음 |

(문맥 이름은 설명용이다. 설정 키로는 지금 `category` 값 — `list`·`form`·`view`·`action` — 을 그대로 쓰고 `blank` 하나만 더한다 — 9차, 사용자 결정. `collection`·`record.*` 는 문서의 설명용 이름으로만 남는다.)

**2. 프리셋** — `list`·`add`·`edit`·`view` 는 "문맥 + 기본 widgets" 에 붙인 이름이다. 이미 있는 겹쳐 쌓기(`method_{category}_{type}_{subtype}_config`, route-method-nav.md)가 사실상 프리셋 구조라, 기본값 파일에 `widgets` 기본값만 더하면 된다.

```php
// builder_method_config.php (예시)
$config['method_list_base_config'] = [
    'category' => 'list', 'mode' => 'read',             // 문맥
    'widgets' => [                                       // 프리셋 기본 구성
        ['id' => 'filter', 'component' => 'block.filter'],
        ['id' => 'table',  'component' => 'block.list', 'settings' => ['sideForm' => true]],
    ],
    // actions·buttons 는 v4 5단계에서 블록 props 로 옮긴다(9차) — 화면 키는 호환용으로 읽어 기본 블록에 넘긴다
];
$config['method_blank_base_config'] = [
    'category' => 'blank', 'mode' => 'read',
    'widgets' => [],                                     // 빈 화면
];
```

**3. 규칙**

- `widgets` 를 적지 않으면 **프리셋 기본 구성**을 쓴다 → 지금 설정·화면은 그대로 동작한다.
- `widgets` 를 적으면 프리셋 기본 구성을 **대신**한다. 문맥(주소·권한·레코드)은 그대로다. 예: edit 화면에 폼 + 관련 하위 목록 + 변경 이력.
- 블록은 데이터를 **화면 문맥에서 받는 것이 기본**이고, props 로 다른 리소스를 지정할 수 있다(Elementor 의 "현재 게시물" 문맥, Budibase 의 data provider 와 같은 방식).
  - 빈 화면 대시보드: `block.list {resource: 'projects', limit: 5}`
  - view 화면의 하위 목록: `block.list {resource: 'tasks', filter: {project_id: '{record.id}'}}` — 문맥 값 참조 형식(`{record.id}`)은 구현 때 schema 의 바인딩 타입으로 정한다.
- 권한·메뉴·식별자 검사는 지금처럼 **화면 단위**로 남는다(보안 경계 그대로). 문맥 밖 리소스를 쓰는 widget 은 **그 리소스 메뉴의 권한을 따로 검사**한다(목록·상세는 read, 폼은 create/update). 권한이 없으면 그 블록만 그리지 않는다 — 9차, 사용자 결정(8장 12).

**4. 결과**

- 화면의 기본값은 `blank`, `list` 등은 자주 쓰는 조합의 줄임말. 시각 빌더(v6)의 흐름은 "새 화면 → 문맥 고르기 → 프리셋으로 시작하거나 빈 화면에서 시작".
- 대시보드의 `view` 빌려 쓰기, 엔티티 없는 폼(`form/auth`) 같은 특례를 `blank` + widgets 로 정리할 수 있다.
- 쓰이지 않던 `type => 'widgetGroup'`·`widgets` 키(확장 지점)가 이 구조의 자리다 — 키를 지우지 않고 의미를 채운다.
- 7-1 의 5단계(블록 컴포넌트 + `widgets` 트리)가 이 프리셋 구조를 구현하는 단계다. 한 화면에 같은 블록을 여러 개 두려면 그 앞 4단계(5-3, 클래스화·인스턴스 id)가 먼저다.

### 5-3. 인스턴스 id 와 화면 스크립트 클래스화 (7차, 사용자 결정)

5-2 로 한 화면에 블록이 여러 개 놓이면, 지금 코드의 "화면에 폼·목록이 하나" 가정이 깨진다. 사용자 지적: form·list 가 모두 단일 id 를 쓰므로 widget 마다 고유한 id 가 생기게 하고, 그것을 받을 수 있게 app-page-list.js·app-page-form.js 를 클래스화해야 한다.

**지금 "하나" 를 가정하는 곳** (v3 `dadf969` 기준으로 셈)

| 층 | 예 | 규모 |
|---|---|---|
| DOM id 고정 | 폼 `formRecord`(레이아웃 뷰 5곳), 필터 `formFilter`, 사이드 폼 `offcanvasRecord`·`offcanvasLabel`, 상세 `view-container`·`viewModal`. 표는 클래스 `.datatables-records` 로 찾음 | `formRecord` 를 화면 스크립트 8개 파일에서 106번 참조 |
| 칸 id | `form_page-{필드}`·`form_side-{필드}`(`get_form_item_id`, 접두는 `builder_form_config.php`), `filter-{필드}` | 같은 엔티티 폼이 둘이면 칸 id 가 겹침 |
| JS 전역 상태 | app-page-list.js `fv`·`offCanvasEl`·`isFirstDraw`, app-page-form.js `record`·`editors`, add·edit 의 `fv` | `fv` 를 11개 파일에서 74번 |
| 화면당 하나인 설정 | `common.FORM_DATA`(31번)·`LIST_COLUMNS`·`FILTER_COLUMNS`·`VIEW_COLUMNS`·`LIST_*`·`PAGE_*_URI` | 블록이 둘이면 설정 자리가 하나뿐 |

이미 있는 바탕: app-page-form.js 함수 상당수가 `form` 을 인자로 받는다(`applyFrmValues(form, …)`, `preparePlugins(form)`). 폼 뷰는 `$formName ?? 'formRecord'` 로 이름을 바꿀 자리가 반쯤 있다. `class/CommonLogList.js` 가 `new CommonLogList({root, …선택자})` 로 인스턴스를 만드는 선례다 — 이 모양을 따른다.

**1. id 규칙 — 처음 만들 때 무작위, 저장해서 계속 씀** (Elementor 와 같은 방식)

- widget 을 추가할 때(v6 시각 빌더, 그 전에는 CLI·사람) 짧은 무작위 id 를 만들어 `widgets` 트리에 **저장**한다. 화면을 그릴 때마다 새로 만들지 않는다. 이유:
  1. 미리보기(fragment)를 다시 그려도 id 가 같아야 화면 상태가 이어진다.
  2. v6 의 고객사 DB 덮어쓰기가 "어느 widget 을 고쳤나"를 id 로 찾는다.
  3. 화면별 스크립트·시험·스타일 범위 한정이 id 에 기댄다.
- `widgets` 를 적지 않은 프리셋 화면(5-2)은 **고정 id** — 예 `list-table`, `list-filter`, `edit-form`.
- DOM id 는 widget id 를 접두로: `{id}-form`, `{id}-{필드}`, `{id}-offcanvas` 등. 칸 id 접두(`form_page-`·`form_side-`)는 widget id 접두로 바뀐다.
- id 는 HTML 속성·`querySelector` 선택자에 들어가므로 `^[a-z0-9][a-z0-9-]*$` 로 검사한다(6장 구조 값 허용 목록, 2단계 검사기).
- 기존 파생 프로젝트는 v3 에 남으므로(0-1) v4 에서 `formRecord` 같은 옛 id 를 남기지 않는다.

**2. 설정 전달 — 화면 문맥은 화면에, 블록 설정은 widget 마다**

- 화면 문맥(5-2)에 속하는 값은 지금처럼 화면에 하나: `LOCALE`, `API_BASE_URI`, `IDENTIFIER`, `KEY`, 권한, `CURRENT_URI`.
- 블록 설정은 `common.WIDGETS[{id}] = {component, FORM_DATA, LIST_COLUMNS, FILTER_COLUMNS, …}` 로 widget 마다. 지금처럼 `addJsVars`(nonce 붙은 head.php 블록)로 내려가므로 CSP 그대로. (요소의 data 속성에 JSON 을 넣는 방식은 쓰지 않는다 — 설정이 크고, 이스케이프 경로가 하나 더 생김.)

**3. 클래스화 — 상태와 생애주기만 클래스로**

| 파일 | 맡는 것 |
|---|---|
| `class/BuilderForm.js` | `fv`(검증), 레코드, 에디터, 생애주기 이벤트, 값 넣기·초기화·읽기·전송. add·edit 화면은 이 클래스의 mode `create`·`update`(5-5) — `app-page-add.js`·`app-page-edit.js` 는 인스턴스를 만드는 얇은 파일 |
| `class/BuilderList.js` | DataTable, 필터, 첫 그리기 여부, 행 동작. 사이드 폼은 `BuilderForm` 인스턴스 하나를 품음 |
| `class/BuilderView.js` | 상세 값 그리기, 모달 상세 |
| `BuilderWidgets`(등록·마운트) | 화면이 `[data-widget]` 요소를 훑어 컴포넌트 이름으로 인스턴스를 만듦(칸 JS 등록표와 같은 구조). `BuilderWidgets.get(id)` 로 꺼냄 |

- 상태 없는 도구 함수(`initSelect2`, `prepareSelectOptions`, `escapeHtml`, `setDropzone` 등)는 지금처럼 함수로 남긴다 — 큰 클래스 하나에 몰지 않는다(템플릿 원칙).
- 생애주기 이벤트(`FORM_LIFECYCLE`)는 전역이 아니라 **그 widget 요소에 `CustomEvent`** 로 보낸다. 화면별 스크립트는 자기 widget 만 구독한다.
- 필드 이름 단위 훅(`applyFrmValuesCustom{Field}`, `renderColumn{Field}`)은 유지하고, 인자로 인스턴스를 하나 더 넘긴다(같은 필드가 두 블록에 있으면 훅 안에서 인스턴스로 구분).
- ES 클래스는 `CommonLogList.js` 가 이미 쓰므로 번들러 없이 지금 방식(일반 스크립트 파일) 그대로.

**4. 이행 순서** — 7-1 새 4단계에서 **인스턴스 하나로 지금과 똑같이** 동작하게 바꾸고(화면별 회귀 확인), 5단계(블록 + `widgets` 트리)에서 한 화면에 여러 개를 놓는다. 전용 관리 화면(7단계)의 스크립트도 같은 클래스 모양으로 옮긴다.

### 5-4. 모달 안에 목록 같은 블록 띄우기 (8차, 사용자 결정)

사용자 고민: 모달 안에서 list 같은 레이아웃을 보여 줄 때 어떻게 구현하나. 답: **모달은 블록의 틀(layout) 하나**이고, 모달을 **열 때 서버에서 그 블록의 fragment 를 받아 끼운다**.

**지금 모달 — 세 방식이 섞여 있음**

| 방식 | 어디서 | 특징 |
|---|---|---|
| ① 미리 그려 둔 껍데기 + API 값 | 목록의 모달 상세 `view_modal.php` + app-page-list.js `openViewModal()` | 목록 화면을 그릴 때 모달도 그려 두고, 열 때 값만 채움. id 고정(`viewModal`·`viewRecord`) |
| ② iframe | 목록 셀 클릭 → `openPopupModal()`(전체 화면 모달 안 iframe, 화면에서 만든 `listPopupModal`) | 주소를 통째로 띄움. 완전히 분리됨 |
| ③ 자리만 있음 | `route_modal_base_config`(머리글·바닥글을 끈 페이지, builder_route_config.php), 메서드 `layout.allowed` 의 `modal`·`offcanvas`·`fragment` | 읽는 코드 없음(확장 지점) |

**방안 비교**

| | A. iframe | B. 미리 그려 두기 | **C. 열 때 fragment 받기 (결정)** |
|---|---|---|---|
| 방식 | 목록 화면 주소를 모달 틀로 iframe 에 | 화면을 그릴 때 모달 안 widget 도 그리고, 열 때 인스턴스 생성 | 열 때 fragment(HTML + widget 설정 JSON)를 받아 끼우고 인스턴스 생성, 닫으면 정리 |
| id·전역 충돌 | 없음 | 5-3 필요 | 5-3 필요 |
| 부모와 주고받기 | postMessage 로 어렵게 | 쉬움 | 쉬움(Promise·이벤트) |
| 열 때 값 넘기기(부모 레코드로 거르기 등) | 주소 파라미터 | 어려움 | 쉬움 |
| 무게 | 화면 자원 한 벌 더 | 안 열어도 항상 그림 | 열 때만 |
| 모달 안의 모달 | iframe 안에서 따로 놀아 어긋남 | 어려움 | 쌓기 관리자 하나로 |
| 시각 빌더(v6) | 무관 | 무관 | **미리보기와 같은 길**(7-1 6단계 fragment 렌더) |

- **C 를 표준**으로 한다. A 는 **외부 주소 띄우기**(지금의 `openPopupModal`)에만, B 는 **지금의 모달 상세처럼 작고 고정된 모달**에만 남긴다.

**1. 모달 안 내용 — 다른 화면의 블록을 가리킴(`source`)**

```php
// 수정 화면 widgets 안 (예시)
['id' => 'k3f9a2x', 'component' => 'block.modal-trigger', 'settings' => [
    'label'  => 'Select customer',
    'source' => 'customers/list',                          // 띄울 화면(route/메서드)의 블록
    'params' => ['filter' => ['company_id' => '{record.company_id}']],
    'mode'   => 'pick',                                     // browse | pick | manage
]],
```

- 모달 안 목록을 그 자리에서 새로 정의하지 않고 **이미 있는 화면의 블록을 가리키는 것이 기본**이다. 권한은 그 화면의 메뉴 권한을 그대로 따른다 — 8장 12(문맥 밖 리소스 권한은 따로 검사, 9차 결정)와 같은 규칙이다.
- 모달 전용 widget 을 그 자리에서 정의하는 것은 기본으로 열지 않는다(열면 권한을 따로 정해야 함).

**2. 쓰임새(`mode`)**

| mode | 예 | 돌려주는 것 | v4.0 |
|---|---|---|---|
| `pick` | 레코드 고르기 → 부모 폼 칸 채우기(고객 선택, 담당자 선택) | 고른 행(하나·여럿) | **먼저** — 칸 컴포넌트 `field.record-picker` 로도 감쌈(지금 select2 + API 보다 검색·필터가 강함) |
| `browse` | 관련 목록 보기(이 고객의 주문들) | 없음 | `pick` 과 같은 길이라 이어서 |
| `manage` | 하위 레코드 등록·수정·삭제(수정 화면 안 옵션 관리) | 닫힐 때 "바뀜" → 부모 블록 새로 그림 | 그 뒤(범위는 구현 이슈에서) |

**3. 화면 스크립트**

- `BuilderModal.open({source, params, mode})` → Promise. `pick` 이면 고른 행으로 resolve.
- 모달 **쌓기 관리자** 하나가 열기·닫기·포커스·깊이 제한을 맡는다.
- 같은 widget 이 동시에 두 번 열릴 수 있으므로(모달 안에서 같은 고르기 창) 끼운 사본의 id 에는 **`{id}--m{n}` 접미**를 붙인다(5-3 id 규칙에 더함).
- 닫을 때 인스턴스를 **정리**한다(DataTable·검증 해제, 이벤트 해제) — 안 하면 메모리 누수.
- **틀 안의 틀**: 모달 안 목록의 사이드 폼(offcanvas)은 모달 위에서 겹쳐 어긋나므로, 모달 안에서는 **모달을 하나 더 쌓는다**(쌓기 관리자에 올리고 깊이 한도에 포함) — 9차, 사용자 결정(8장 17). 모달 깊이는 **3단**까지(한도는 설정값), `pick` 결과는 **`{id, text}`**(저장은 id 만) — 8장 16·18.

**4. 서버·보안**

- fragment 주소(예: `{화면}/fragment/{widget id}?…`) 응답은 `{html, widgets: {id: 설정}, assets: [...]}` JSON.
- CSP: innerHTML 로 끼운 HTML 의 `<script>` 는 실행되지 않으므로 설정은 JSON 으로 받아 `common.WIDGETS` 에 넣고, 필요한 자원은 작은 로더가 `<script src>` 로 붙인다(같은 출처 파일 → 지금 `script-src 'self'` 로 충분, 인라인 없음).
- fragment 주소도 원래 화면과 같은 **로그인·메뉴 권한·식별자 검사**를 거친다. 새 주소라 감사 대상(7-1 6단계 "감사").
- `params` 의 문맥 참조(`{record.company_id}`)는 **서버가 화면 문맥에서 채운다** — 브라우저가 보낸 값을 그대로 믿지 않는다. 사용자가 고른 행을 부모 폼에 넣은 뒤 저장할 때는 지금처럼 서버 검증(선택지 값 검사 `validateOptionValues` 와 같은 방식)이 그 값을 다시 본다.

### 5-5. 폼 mode 를 데이터 동작 말로 통일 (10차, 사용자 결정)

**문제** — 같은 일을 두 벌의 말로 부르고, 대응을 여러 곳에서 따로 정한다.

| 어디서 | 쓰는 말 | 무엇으로 정하나 |
|---|---|---|
| 화면 주소·메서드 | `add`·`edit`(`MY_Builder_WEB::add/edit`) | 주소 |
| 화면 권한 | `create`·`update`(`pageAuthMethodModes`: add→create, edit→update, view→read\|update) | 메서드 이름 |
| 폼 칸 규칙 | `add`·`edit`(`view_mod`·`editable`·`required_mod`·`required_if_empty_*`·`password_matches`·`max_files`) | 폼의 `_mode` |
| 저장 API 권한·검증 | `create`·`update` / `validationMode` add·edit | 식별자 유무(서버) |
| 목록 버튼 | `add`→create, `edit`→update, `duplicate`→create(`BuilderWebListTrait`) | 버튼 이름 |
| 화면 스크립트 | `app-page-add.js`·`app-page-edit.js`(약 200줄 중 거의 같음) | 파일 |

프런트는 add·edit 모두 POST 로 보내고 서버가 식별자 유무로 등록·수정을 정한다. 그래서 등록 폼에 식별자가 섞이면 조용히 수정이 된다(권한은 update 로 검사되므로 권한 우회는 아님).

**결정**

1. **폼 mode·칸 규칙의 값 = 데이터 동작**: `create`·`read`·`update`, 그리고 폼 용도인 `filter`(검색 폼). 칸 공통 props schema(7-1 1단계)에 enum 으로 둔다. 권한 비트·저장 API·사용자 로그(`BuilderApiUserLogTrait`)와 같은 말이 되어 **add→create 같은 대응표가 없어진다**.
2. **add·edit 는 화면 이름**: 주소(`/admin/projects/add`·`/edit/3`)·메서드·프리셋 이름으로만 남는다(5-2 "list 같은 이름 = 프리셋"). 화면 문맥이 폼 mode 를 정한다 — add 화면 → `create`, edit 화면 → `update`, view 화면 → `read`.
3. **화면 밖 폼 블록의 mode**(빈 화면 대시보드·모달·상세의 하위 폼): 블록에 레코드 키가 연결돼 있으면 `update`, 없으면 `create`. 저장 API 와 같은 기준이고, 권한도 그 mode 로 검사한다(8장 12).
4. **저장 요청 대조**: `BuilderForm` 이 폼 mode 를 함께 보내고, 서버 판단(식별자 유무)과 다르면 **422 로 거절**한다(`create` 인데 식별자가 있음 등). 서버 판단 자체는 그대로다. 빌더 API 밖(설치·인증 화면 등)의 `_mode` 는 그대로 둔다.
5. **복제**: 새 mode 를 만들지 않는다. 원본 레코드 값을 채운 `create` 로 열고 식별자·고유값·파일은 비운다. 권한은 create.
6. **키 이름은 그대로**: `editable`·`writable`·`view_mod`·`required_mod` 같은 키는 지우거나 바꾸지 않는다(설정 키 보존). 값만 바뀐다. `editable` 은 "update 에서 고칠 수 있음"으로 설명을 고친다.

**이행**

- v4 리소스 로더가 예전 값 `add`·`edit` 를 읽으면 `create`·`update` 로 바꿔 넣고, schema 검사기(7-1 2단계)는 **경고**한다 — 손으로 쓴 설정이 바로 깨지지 않는다.
- 템플릿 안에서 바꿀 곳(검색으로 센 수): 설정의 `required_mod[add|edit]` 37곳·`view_mod` 6곳, 화면 스크립트의 `readyFrmInputs(…, 'add'|'edit')` 약 16곳, 등록 여부를 가르는 검증 규칙(`MY_Form_validation` `requestMode()` 를 쓰는 것)과 `checkUniqueExist()`·`validationMode`.
- 파생 프로젝트는 v3 에 남으므로(0-1) 이 비용은 템플릿 안쪽뿐이다. v4 로 새로 시작하는 프로젝트부터 새 말을 쓴다.
- `required_mod[create|update]` 처럼 두 값을 함께 쓰는 규칙은 지금도 동작한다(JS 정규식 `(.*?)`·서버는 `|` 로 나눔 — form.md 의 옛 "주의" 문구는 `28b3bab` 에서 고침). 이행 때 값만 바꾸면 된다.
- 확인 못 한 것: `_mode` 를 쓰는 설치·인증 화면(`views/builder/setup/add_system_user.php` 등)이 빌더 API 밖인지 — v4 구현 이슈에서 본다.

**결과**: 권한·저장·폼·칸 규칙이 CRUD 한 벌의 말을 쓴다. v5 사용자 화면과 v7 PMS 문서(PRD·SDD), 다른 언어 구현이 같은 계약을 쓰기 쉬워진다.

---

## 6. 보안·CSP (방안별 + 빌더 단계)

v3.0 감사에서 고친 것: `form_dropdown` 덮어쓰기(옵션 이스케이프), `showAlert` text 이스케이프, `escapeHtml`, CSP nonce·인라인 코드 없음, quill HTML 정화(등록·엑셀 가져오기).

| 항목 | 지켜야 할 것 | B+ 에서 어떻게 |
|---|---|---|
| 서버 출력 | 값은 CI `form_*` 헬퍼(덮어쓴 `form_dropdown`)·`html_escape` 로만 | 뷰 조각 규칙. **컴포넌트 정의에는 HTML 조각을 넣지 않는다**(클래스·속성 이름·에셋 이름·enum 만). 마크업은 뷰 조각 파일에만 |
| 구조 값 | 경로·함수 이름·태그 이름이 되는 설정 값 | schema 에서 `enum`(등록된 이름만) 또는 패턴(`^[a-z0-9_-]+$`)으로 검사. 대상: `view`, `render.callback`, option `script` 함수 이름, `perform`, `html_tag` 류. 1단계에서는 개발 환경 경고, 편집기 단계 전에는 **거부** |
| 화면 스크립트 | 값은 `textContent`/`escapeHtml` | 등록표 머리 주석·문서 규칙. quill 은 정화된 HTML 만 `innerHTML` (예외를 그 항목에 적음) |
| 템플릿 CSP | 스크립트 nonce 만, eval 계열 없음, 인라인 코드 없음 | 설정은 지금처럼 `addJsVars`(nonce 블록), 등록표 JS 는 외부 파일. 미리보기는 **서버 fragment 렌더를 받아 끼움** — JS 템플릿 컴파일 없음 |
| 편집기 화면 | (아직 없음) | 편집기 화면만 CSP 를 따로 정할 수 있게 하되, 기본은 같은 정책으로 시작(번들러가 없으므로 eval 이 필요 없는 방식 선택). 편집기는 **설정을 직접 실행하지 않고 JSON 초안 → 서버 검사 → 적용** |
| 저장 의미 | quill 정화, onoff 'N' | API 판정 그대로. 컴포넌트 `save` 는 표시만. 판정을 옮기는 것은 별도 단계·위험 대상 감사 |
| 편집 권한 | (아직 없음) | 편집기는 별도 권한(예: 개발 모드·최고 관리자). raw HTML 을 받는 컴포넌트는 그보다 높은 권한(Elementor unfiltered_html 에 해당) |

---

## 7. 권장안과 버전별 단계 (3차 개정)

**권장: B+ (schema 있는 컴포넌트 등록표)** — **사용자 확정(2026-12-04, 11차)**, v4 시작. 1차의 B 단계(등록표로 switch 줄이기)를 그대로 포함하되, 처음부터 컴포넌트 정의를 "schema 를 가진 설정 배열"로 만든다. 시각 빌더는 v6.0 이다 — v4.0 단계들만으로도 칸 추가 비용과 설정 실수가 줄어 템플릿 목적(빠른 MVP)에 바로 도움이 된다.

v3.0 직후(v4.0)에 하는 이유: v3.0 감사로 출력·CSP 를 정리한 직후라 "컴포넌트 정의에 HTML 을 넣지 않는다", "구조 값은 허용 목록" 같은 규칙을 기준선으로 박기 좋다. 또 파생 프로젝트가 아직 셋(bizsoft·koreadesk·histable-erp)이고 전용 칸이 bizsoft 의 두 개뿐이라 형식을 정하는 비용이 가장 싸다. v3.0 태그는 컴포넌트화 전의 기준점으로 남아, 파생 프로젝트가 컴포넌트화를 받기 전과 후를 나눠 볼 수 있다.

### 7-1. v4.0 — 관리자 페이지 컴포넌트화 (이 문서의 범위)

| 단계 | 할 일 | 바뀌는 곳 | 확인 | 감사 |
|---|---|---|---|---|
| 0 | 규약: 컴포넌트 이름 규칙(`field.*`·`block.*`, 한 번 정하면 안 바꿈), 정의 값은 JSON 으로 옮길 수 있는 것만(0장 요구 2), 파생 프로젝트 전용 칸은 `views/{플랫폼}/…`(`builder_view` 폴백), 칸 추가 체크리스트 | 문서 | — | — |
| 1 | **schema 형식 + 칸 공통 props**: `components/field._base.php` 에 form.md 3장 표를 데이터로 옮김. 꾸밈 칸(cleave·flatpickr·coloris·select2·selectpicker·autosize)을 컴포넌트 파일로, `get_admin_form_attributes` switch 는 폴백. 쓰이지 않는 `get_admin_form_textarea()`(`sub_type` 오타)는 `field.textarea` 로 옮기며 정리(v3 는 그대로 — 8장 5). 저장 의미(onoff 'N', quill 정화)는 API 에 그대로 두고 정의에 `save` 키 자리만(8장 4) | builder 설정(새), builder_form_helper.php | 옮기기 전후 칸 HTML 같음(시험) | — |
| 2 | **schema 검사 CLI**: `resource_check` 를 넓혀 모든 엔티티 설정을 schema 로 검사(모르는 키·타입·enum·없는 필드·**구조 값 허용 목록**). 개발 환경에서는 화면에도 경고 | Resource_loader/cli | 일부러 틀린 설정 시험 | — |
| 3 | (구현 2026-12-24, 빌더-138 — [components.md](components.md) 8장) 화면 JS 등록표 + 자기 마크업 칸 이행(dropzone·onoff·quill, tag 도 함께), 뷰 조각 하나로. quill·tagify 는 쓰는 화면만 읽음 | app-page-form.js, 새 JS, 뷰 조각 | 화면 시험·브라우저 | 다음 태그 감사 범위 |
| 4 | (구현 2026-12-24, 빌더-154 — [components.md](components.md) 7장) **화면 스크립트 클래스화 + 인스턴스 id**(5-3): `class/BuilderForm.js`·`BuilderList.js`·`BuilderView.js`, `common.WIDGETS[id]` 로 widget 별 설정, DOM·칸 id 에 widget id 접두, `[data-widget]` 마운트·`BuilderWidgets.get(id)`, 생애주기 이벤트를 widget 요소로. **먼저 인스턴스 하나로 지금과 똑같이** 동작하게(한 화면 여러 개는 5단계). 템플릿 자체 화면 스크립트(`formRecord` 를 쓰는 8개 파일)를 같이 옮김 | app-page-form/list/add/edit/view.js, class/ 새 파일, 레이아웃 뷰(id), MY_Builder_WEB(addJsVars) | 화면 시험·브라우저(목록·사이드 폼·등록·수정·상세) | 다음 태그 감사 범위 |
| 5 | (구현 2026-12-24, 빌더-158 — [components.md](components.md) 7-1) **블록 컴포넌트 + `widgets` 트리 구현**: 기존 list·form·view·filter·tabs 를 `block.*` 로 등록, `widgets` 가 있으면 여러 블록을 칸 배치로 그림(없으면 지금과 같음). 첫 사용처는 비어 있는 대시보드(`dashboard.php` 1줄) | MY_Builder_WEB, BuilderWebFormTrait/ListTrait, 레이아웃 뷰 | 기존 화면 회귀 + 대시보드 | 감사 |
| 6 | (구현 2026-12-24, 빌더-161 — [components.md](components.md) 7-2~7-4) **`layout` 구현 + fragment 렌더**: 블록 하나를 page·modal·offcanvas·fragment 로. 사이드 폼·모달 상세 특례를 이것으로 정리. **모달 안 블록(5-4)**: fragment 응답 JSON·자원 로더·`BuilderModal` 쌓기 관리자·`block.modal-trigger`, `pick` 과 `field.record-picker` 먼저 | MY_Builder_WEB, 레이아웃 | 시험·브라우저 | 감사(새 주소) |
| 7 | (로그 구현 2026-12-24, 빌더-169 — `block.log-list`, [components.md](components.md) 7-5. 메뉴 관리·메뉴 권한 구현 같은 날, 빌더-168 — `block.menu-list`·`block.menu-auth`, 7-6. 글 상세·댓글 구현 같은 날, 빌더-172 — `block.view` 의 `article` 틀 + `block.comments`, 7-7. 시스템 설정·코드 구현 같은 날, 빌더-170 — `block.system-config`·`block.system-code`, 7-8. 달력·차트 구현 같은 날, 빌더-171 — `block.calendar`·`block.chart`, 7-10. 테마 예제 `app-calendar*.js`·`app-charts.js` 는 쓰는 화면이 없어 새로 만듦. 엑셀 가져오기 구현 같은 날, 빌더-173 — `block.excel-import`, 7-9) **전용 관리 화면 컴포넌트화**(사용자 답 0-1): 메뉴 관리(`app-page-menu-list.js`·`menu-auth`), 시스템 설정·코드(`system-config`·`system-code`), 로그(`class/CommonLogList.js`), 달력(`app-calendar*.js`), 차트(`app-charts.js`), 글·댓글(`article`·`comment`), 엑셀 가져오기(`excel`)를 `block.*` 로 등록. 화면 하나씩 이슈로, 각자 props schema 를 갖게 | 해당 화면 JS·뷰·컨트롤러 | 화면별 회귀 시험·브라우저 | 감사 |
| 8 | (덮어쓰기 층 자리 구현 2026-12-24, 빌더-180 — [resources.md](resources.md) 8장. 대시보드 구현 같은 날, 빌더-181 — `block.stat` 과 `dashboard` 의 `widgets`, [components.md](components.md) 7-11) **관리자 대시보드**: `widgets` 트리로 통계·최근 목록·차트 블록 배치(5단계 첫 사용처를 넓힘). 리소스 로더에 **덮어쓰기 층 자리**(v6 "파일 원본 + DB 덮어쓰기" 대비, v4 에서는 읽는 자리만·비활성) | 대시보드 설정·뷰, Resource_loader | 시험 | — |

단계 보충(9차, 사용자 답):
- 순서는 칸(1~3) → 블록(4~6) → 전용 관리 화면(7) → 대시보드(8) 그대로(8장 3).
- 2단계: widget id 는 영소문자·숫자 7자. 사람이 손으로 쓴 설정에 id 가 없으면 리소스 로더가 읽을 때 위치로 정해지는 id(예: `list-1`)를 붙이고 검사기는 **경고만** 한다 — PHP 설정 파일을 자동으로 고쳐 쓰지 않는다(8장 15).
- 5단계: 화면 간 이동 버튼(`actions`·`buttons`)을 **블록 props 로 옮긴다**. 화면 설정의 같은 키는 호환용으로 읽어 프리셋 기본 블록에 넘긴다(8장 13). 문맥 밖 리소스를 쓰는 블록은 그 리소스 메뉴 권한을 따로 검사(8장 12).
- 1·2·4단계(10차, 5-5): 칸 규칙 mode enum 은 `create|read|update|filter`(1단계), 로더가 예전 `add`·`edit` 를 바꿔 넣고 검사기는 경고(2단계), `BuilderForm` 이 폼 mode 를 보내 서버가 대조·다르면 422(4단계).
- 6단계: 모달 깊이 3단(설정값), 모달 안 목록의 사이드 폼은 모달 쌓기, `pick` 결과는 `{id, text}`(8장 16~18).

v4.0 의 끝 상태: 관리자 화면(빌더 CRUD·전용 관리 화면·대시보드)의 칸·블록이 모두 등록표에 있고, 설정은 schema 로 검사되며, 화면은 `widgets` 트리와 `layout` 틀로 조립된다. 편집기는 없다. 4~6단계는 관리자 화면 컴포넌트화이면서 v6·v8 시각 빌더의 뼈대(트리·미리보기 렌더)다.

### 7-2. v5.0 — 사용자 페이지에 설정·컴포넌트 적용

- 설계와 이슈 나누기: [v5-web-pages.md](v5-web-pages.md) (빌더-183).
- 같은 등록표에 **내용 중심 블록**을 더한다: 글(HTML 정화)·이미지·버튼·카드 반복(`block.repeat` — 질의는 list 설정 재사용)·메뉴·바닥글 등. `web` 플랫폼의 route·page 설정이 v4 의 `widgets`·`layout` 을 그대로 쓴다.
- 사용자 페이지에 필요한 것: **스타일 토큰**(전역 색·글꼴 참조, Elementor Kit 에 해당)과 **반응형 값**(기기별 colspan 등), 사용자 쪽 데이터 바인딩(게시판 글·엔티티 레코드를 블록에 연결).
- 2차 문서의 6단계 **JSON 내보내기·검사·적용**(`resource_export`/`resource_apply`, schema 검사 + `php -l` + 되돌리기)을 v5 끝에 둔다 — v6 시각 빌더의 저장 경로가 된다.

### 7-3. v6.0 — 사용자 페이지 개발용 시각 빌더

- 설계와 이슈 나누기: [v6-visual-builder.md](v6-visual-builder.md) (빌더-210).
- 위젯 패널(등록표), 트리, 속성 패널(schema → 입력, 정의의 `controls`), 미리보기(v4 의 fragment 렌더), 저장(JSON 초안 → v5 의 적용 경로).
- 이때 정할 것: 설정 원본(파일 / DB), 편집 권한, 편집기 화면 CSP, 편집기 빌드 방식, 컴포넌트 `version` 에 따른 설정 이행(`migrate`). **위험 대상 감사**.
- "개발 용도" 이므로 첫 사용자는 개발자·에이전트(운영 중 고객사 편집은 범위 밖 — 8장 1).

### 7-4. v7.0·v8.0 에 대비해 v4.0 에서 미리 정할 것

| 나중 요구 | v4.0 에서 지킬 것 |
|---|---|
| v7 다른 언어로 확장 | 컴포넌트 정의·리소스 설정에 JSON 으로 옮길 수 있는 값만. 뷰 조각·JS 항목은 언어별 구현이고, **schema 가 언어 사이의 계약**이 된다 |
| v7 PRD·SDD 양식 | 컴포넌트 `title`·`category`·props 설명이 문서 양식에서 그대로 인용될 수 있게 짧은 설명 키(`description`)를 둔다 |
| v8 PMS 가 관리자 페이지도 시각 빌더로 | 관리자 컴포넌트(v4)와 사용자 컴포넌트(v5)가 **같은 schema 형식·같은 등록표**. 관리자 전용 블록에도 `controls` 를 둘 자리를 남긴다 |
| v8 IA → 설정 자동화 | 메뉴(nav)·route·리소스 섹션 이름을 schema 로 검사할 수 있게(2단계 검사기가 PMS 가 만든 설정의 첫 관문이 됨) |

(선택, 버전 미정) 저장 의미를 컴포넌트 `save` 로 옮기기(위험 대상 감사).

---

## 8. 열린 질문 (사용자 결정)

답이 나온 것: 0-1 표(시각 빌더 대상·사용자, 정의 형식, "타 언어"의 뜻, 설정 원본, 브랜치·착수 시점·파생 프로젝트, 범위).

v4.0 착수 전에(v3.0 태그 뒤) 정할 것:

1. ~~컴포넌트 정의 위치~~ → `config/extra/builder/components/{name}.php` 로 결정(사용자 2026-12-03).
2. ~~v3 유지 기간·범위~~ → docs/template-audit.md 1-1 "브랜치와 버전"(v3 는 태그 뒤 수정·보안만, v3 → v4 한 방향 merge).
3. ~~범위 순서~~ → 칸 → 블록 → 전용 화면 → 대시보드 그대로(사용자 2026-12-04).
4. ~~저장 의미~~ → v4 에서는 API 에 그대로 두고, 컴포넌트 정의에 `save` 키 자리만 남긴다. 옮기는 것은 버전 미정·위험 대상 감사(사용자 2026-12-04).
5. ~~`get_admin_form_textarea()`~~ → 부르는 곳이 없어 실제 결함이 아니므로 v3 는 그대로, v4 1단계에서 `field.textarea` 로 옮기며 정리(사용자 2026-12-04).

화면 문맥·프리셋(5-2)에서 이어지는 것(v4.0):

11. **add 와 edit 를 하나로 합칠지**: 같은 폼 설정을 쓰고 mode·식별자 여부만 다르다. 하나의 문맥으로 합쳐도 되지만 권한 비트(create/update)가 다르므로 화면은 둘로 두는 것을 권장했다. → 사용자: 네 번째 지점으로 따로 정리(2026-12-04) → **화면은 add·edit 둘로 두고, 폼 mode·칸 규칙은 `create`·`read`·`update`·`filter` 로 통일**(10차, 5-5).
12. ~~문맥 밖 리소스를 쓰는 widget 의 권한~~ → 그 리소스 메뉴의 권한(목록·상세 read, 폼 create/update)을 따로 검사하고, 없으면 그 블록만 그리지 않는다(사용자 2026-12-04).
13. ~~화면 간 연결(④)~~ → **v4 에서 블록 props 로 옮긴다**(5단계). 화면 설정 키는 호환용으로 읽는다(사용자 2026-12-04 — 권장안은 "화면에 두고 넘기기"였음).
14. ~~문맥 이름~~ → 지금 `category` 값 + `blank`(사용자 2026-12-04).

인스턴스 id·클래스화(5-3)에서 답이 나온 것: id 는 처음 만들 때 무작위로 만들어 저장(화면마다 새로 만들지 않음), widget 별 설정은 `common.WIDGETS[id]`(사용자 2026-12-03, 권장안대로).

15. ~~무작위 id 모양~~ → 영소문자·숫자 7자. id 없는 손 설정은 읽을 때 위치 id 를 붙이고 검사기는 경고만(사용자 2026-12-04).

모달 안 블록(5-4)에서 답이 나온 것: C(열 때 fragment)를 표준, A 는 외부 주소용·B 는 작은 고정 모달용, 내용은 다른 화면의 블록을 가리킴(`source`), v4.0 은 `pick` 먼저(사용자 2026-12-03, 권장안대로).

16. ~~모달 깊이 제한~~ → 3단, 한도는 설정값(사용자 2026-12-04).
17. ~~틀 안의 틀 규칙~~ → 모달 안 목록의 사이드 폼은 모달을 하나 더 쌓는다(사용자 2026-12-04).
18. ~~`pick` 결과 형식~~ → `{id, text}`(select2 `option_data.render` 와 같은 모양), 저장은 id 만(사용자 2026-12-04).

기존 프로젝트가 v3 에 남으므로 덜 급해진 것:

6. ~~bizsoft 전용 칸 뷰 2개를 `views/admin/layout/` 으로 옮기는 요청~~ → **v4 안에서, 칸 컴포넌트 단계(7-1 1·3단계)** 에 한다(사용자 2026-12-04). 3단계에서는 그 뷰를 템플릿에 넣지 않고 플랫폼 덮어쓰기 자리가 동작하는지만 확인했다(components.md 4-1).
7. ~~quill·tagify 상시 로드를 "쓰는 화면만"으로 바꾸기~~ → **v4 안에서** 한다(사용자 2026-12-04). 3단계에서 함(빌더-138).

v6.0 에서 정할 것(지금은 기록만):

8. **편집기 기술**: 템플릿에는 번들러가 없다(일반 스크립트 파일). 편집기도 그 방식으로 갈지, 편집기만 빌드 도구를 들일지.
9. **덮어쓰기 규칙**: 파일 원본이 바뀌었을 때 고객사 DB 덮어쓰기와 충돌하면 어느 쪽이 이기나, 덮어쓰기를 되돌리는 방법.

v5.0 에서 정할 것:

10. 쇼핑·결제를 v5 안에서 어떻게 나눌지(결제사 연동은 위험 대상 감사).

---

## 9. 확인하지 못한 것

- 브라우저로 화면을 띄워 보지 않았다(코드 읽기만). 2장 파일 수는 이름 검색과 읽기로 센 것이라 ±1~2 차이가 있을 수 있다.
- filter.php·form_modal.php·view_grid 의 칸 생성 경로, 관리자 테마의 CSS 변수(토큰으로 쓸 수 있는지)는 자세히 보지 않았다.
- bizsoft 의 app-page-form.js·builder_form_helper.php 사본이 템플릿과 어떻게 다른지(차이 내용)는 보지 않았다.
- Elementor: 메타 키 이름, content_template 이 없을 때 서버 렌더 대체 여부, CSP 대응은 공식 문서로 확인하지 못했다(3장 [미확인]). Appsmith·Retool 은 조사하지 않았다.

---

## 부록. 1차 방안 원문 (A·B·C)

2차 개정 전의 비교. B+ 는 아래 B 를 포함한다.

### 부록-1. 방안 비교 (1차)

세 방안 모두 **화면 조각 = (설정 기본값) + (서버 마크업) + (화면 동작)** 을 한 이름(subtype)으로 묶는 것을 목표로 한다. 저장 의미(API)는 컴포넌트 밖에 둔다.

#### 방안 A — 규약 정리 (코드 거의 그대로)

- 지금의 파일 이름 규약과 `builder_view()` 플랫폼 폴백을 "컴포넌트 규약"으로 문서화한다.
  - 파생 프로젝트 전용 칸은 `views/{플랫폼}/layout/form_{formType}_custom_{name}.php` + `public/assets/{플랫폼}/js/…` 에 둔다.
  - 칸을 추가할 때 고칠 곳 체크리스트를 `form.md` 에 둔다(2장 표).
- JS 에 **subtype 단위 훅**을 하나 더한다: `applyFrmValuesCustom{Field}` 가 없으면 `applyFrmValuesSubtype{Subtype}` 을 찾는 식. 기존 switch 는 그대로.
- 바뀌는 파일: 문서 2~3, app-page-form.js 몇 줄.
- 효과: 파생 프로젝트 충돌은 줄지만, 템플릿 칸 하나 추가 비용(약 10곳)은 그대로.

#### 방안 B — 칸 종류 등록표 (1차 권장)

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

#### 방안 C — 칸 단위 폴더 (완전 컴포넌트)

- `components/{name}/` 아래 `component.php`(PHP 클래스: defaults·attributes·render)·`component.js`(클래스: init/apply/read/reset)·`style.css`·`README.md`. 빌더가 폴더를 훑어 등록한다.
- 화면·목록·상세·필터·탭·모달도 같은 방식으로 클래스화.
- 바뀌는 파일: builder_form_helper.php·app-page-form.js·app-page-list.js 대부분 재작성, 레이아웃 뷰 47개, 자산 로딩 방식(번들 또는 동적 로드).
- 효과: 구조는 가장 깔끔하지만 템플릿 원칙과 부딪친다 — 얇은 추상 층(Component 기반 클래스·로더·등록기)이 여러 개 생기고, 파생 프로젝트가 덮어쓴 함수들이 대부분 사라진다.

#### 비교 표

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


### 부록-2. 출력 이스케이프·CSP 유지 (1차)

v3.0 감사에서 고친 것: `form_dropdown` 덮어쓰기(옵션 이스케이프), `showAlert` text 이스케이프, `escapeHtml`, CSP nonce·인라인 코드 없음, quill HTML 정화(등록·엑셀 가져오기).

| 항목 | A | B | C |
|---|---|---|---|
| 서버 마크업 | 그대로 | 조각도 CI `form_*` 헬퍼(덮어쓴 `form_dropdown` 포함)와 `html_escape` 로만 값 출력. **등록표 값은 클래스·속성 이름·에셋 이름만** 받고 HTML 조각은 받지 않는다(마크업은 조각 파일에만). 속성 값은 지금처럼 CI 헬퍼의 속성 출력 경로 유지 | 클래스 render() 가 헬퍼를 쓰도록 규칙화 필요 — 새 출력 경로마다 재감사 |
| 화면 스크립트 | 새 훅도 기존과 같이 함수 이름만 | 등록표 함수는 값을 `textContent`/`escapeHtml` 로 넣는 규칙을 등록표 머리 주석과 문서에 적고, 첫 이행(dropzone·quill)에서 지킨 예를 둔다. quill 은 정화된 HTML 만 `innerHTML` 로 넣는 예외임을 그 항목에 적는다 | 동일 규칙 + 동적 로드 때 CSP `script-src` 확인 |
| CSP | 변화 없음 | 변화 없음: 설정은 지금처럼 `addJsVars`(nonce 붙은 head.php 블록)로 내려가고, 등록표 JS 는 외부 파일(`addJS`) — 인라인 없음 | 번들·동적 import 를 쓰면 nonce/`strict-dynamic` 검토 필요 |
| quill 정화 | 그대로 | 저장 의미는 API 에 그대로 두고, 1~4단계에서는 등록표 `save.sanitize` 를 **표시만** 한다. API 판정을 등록표로 바꾸는 단계(5)는 따로 이슈로, 위험 대상 감사 | 재작성 범위에 들어감 |


