# 계약: 다른 언어로 검사기와 화면을 만들 때 (v7)

PHP 코드를 읽지 않고 같은 결과를 내는 데 필요한 것만 적는다. 규칙의 이름은 공통 시험 자료 [tests/contract/](../../tests/contract/) 의 `rule` 과 하나씩 맞고, `unit/ContractTest` 가 이 문서와 견준다. 보기는 자료에 있으므로 여기에 되풀이하지 않는다.

목차: 1 읽는 차례 · 2 schema 의 키 · 3 설정의 규칙 · 4 화면 초안 · 5 접근 · 6 칸의 검사 규칙 · 7 API

---

## 1. 읽는 차례

| | 무엇 |
|---|---|
| 계약이다 | `contract_export` 의 JSON, `tests/contract/*.json` 의 결과, 이 문서의 2~6장, 관리자 API 의 모양(7장) |
| 계약이 아니다 | 뷰와 HTML, DB 표와 질의, 화면 JS, 문제를 알리는 문장(`message`), 알리는 차례, 자료에 예가 없는 규칙 |

1. `php index.php module/cli contract_export > builder-contract.json`. 겉모양은 [v7-docs-and-languages.md](v7-docs-and-languages.md) 3-2. 정의를 옮겨 적지 않고 이 파일을 읽어 쓴다.
2. `contract` 가 아는 번호가 아니면 멈춘다. 정의에서 2장에 없는 키를 만나도 멈춘다. 건너뛰면 검사가 조용히 빠진다.
3. 플랫폼마다 `components.builder` 에 `components[플랫폼]` 을 더해(같은 이름은 뒤의 것) 컴포넌트 목록을 만들고, 모든 schema 와 컴포넌트의 `definitions` 를 한 목록에 모은다. 허용 이름은 `names` 와 `project` 를 합친 것이다.
4. 2장의 풀기와 값 검사를 만든 뒤 3장의 묶음을 하나씩 더한다. 묶음마다 `check.json` 의 그 규칙으로 확인한다. 읽는 방법과 언어마다 틀리기 쉬운 곳은 [v7-docs-and-languages.md](v7-docs-and-languages.md) 3-4.
5. `draft.json`(4장) → `access.json`(5장) → `rules.json`(6장).

**번호**: schema 의 키나 그 뜻이 바뀌면 `contract` 를 올린다. 블록·prop·이름을 더하는 것은 올리지 않는다(같은 문서 3-3).

**설정의 이름과 schema**

| 설정 | 보는 schema (`schemas`) |
|---|---|
| `route_config` | `route` |
| `{플랫폼}_nav_menu` | `nav` |
| `{종류}_{이름}_config` (`form_article_config`) | `names.entity_schemas[종류]`. 이름은 `[a-z0-9_]+` |
| `{플랫폼}_theme_config` | 없음. 3-4 |
| `{플랫폼}_nav_config` | 없음. `names.site_blocks` 의 키마다 그 블록의 props. `names.access_platforms` 에서만 본다 |
| 컴포넌트의 `controls` | `controls`. 설정 이름은 `components/{블록}` |
| 통합형 파일 하나 | definitions `merged_nav` 와 3-5. 설정 이름은 `resources/{클래스}.php` |

**위치(path)**: 객체는 `a.b`, 목록은 `a[0]`(0부터), 설정 전체는 `''`. 숫자 키를 가진 객체는 `10.label` 처럼 키를 쓴다.

---

## 2. schema 의 키

쓰임새와 보기는 [components.md](components.md) 3장. 여기는 검사기가 할 일만 적는다.

**풀기**(값을 보기 전): ① `ref` 를 따라간다(가리키는 쪽의 키가 이기고 `props` 는 키별로 합친다. 10번까지) → ② `extends` 의 props 를 아래에 깐다 → ③ `component_prop` 의 정의를 아래에 깐다. `items: "form_item"` 의 원소에는 `variants` 에 `{type}.{subtype}`(기본 `text.base`)이 있는 컴포넌트의 props 를 더한다.

**차례**: 모양이 틀리면 `type` 하나만 알리고 그 값은 더 보지 않는다. 맞으면 안을 보고 끝으로 `enum` 을 본다. 문자열의 `pattern` 과 참조 검사는 빈 문자열을 건너뛴다.

| 키 | 뜻 |
|---|---|
| `type` | 받는 모양: `string`·`int`·`bool`·`object`·`list`·`mixed`(무엇이든). `lang`·`field`·`rules` 도 문자열이다. 키가 0, 1, … 차례인 객체는 목록, 빈 `[]`·`{}` 는 객체와 목록 둘 다로 본다 |
| `accepts` | 받는 모양의 목록. 있으면 `type` 대신 이것으로 모양을 본다 |
| `nullable` | `null` 도 받는다 |
| `enum` | 이 가운데 하나. 형까지 같아야 한다(`6` ≠ `"6"`). 객체와 목록에는 보지 않는다 |
| `legacy` | `{예전 값: 새 값}`. `enum` 에 없고 여기 있으면 warning |
| `pattern` | 문자열의 정규식(아래) |
| `min` | 정수의 아래 끝(포함) |
| `max` | 정수의 위 끝(포함) |
| `props` | 객체의 정해진 키와 그 정의. `props`·`values`·`key_ref`·`key_pattern` 이 하나도 없는 객체는 안을 보지 않는다 |
| `required` | 이 prop 의 키가 있어야 한다. 값은 비어도 된다 |
| `not_empty` | 객체가 비면 안 된다 |
| `open` | `props` 에 없는 키도 받는다 |
| `values` | `props` 에 없는 키의 값마다 볼 정의(이름 또는 정의). 있으면 모르는 키를 받는다 |
| `key_pattern` | `props` 에 없는 키의 정규식. 있으면 모르는 키를 받는다 |
| `key_ref` | `key_pattern` 대신 이 definition 의 `pattern` 을 쓴다 |
| `deny_key_pattern` | `props` 에 없는 키가 이 식에 맞으면 error. 대소문자를 가리지 않는다 |
| `items` | 목록의 원소마다 볼 정의(이름 또는 정의) |
| `separator` | `type: list` 가 문자열도 받을 때 나누는 글자. 없으면 `\|`. 나눈 조각의 앞뒤 공백을 떼고 `items` 로 본다. 위치에 번호를 붙이지 않는다 |
| `max_depth` | 이 목록이 겹쳐 들어간 깊이가 이 수에 닿고 비어 있지 않으면 warning |
| `generated` | prop 의 `true`: 빌더가 만드는 키. 설정에 있으면 warning. 컴포넌트 맨 위의 `generated` 는 그런 키의 목록이다 |
| `ref` | `definitions` 의 이름 |
| `extends` | 컴포넌트 이름(그 `props` 와 `generated`) 또는 definition 이름(그 `props`) |
| `component_prop` | `{컴포넌트}.{prop}` 의 정의 |
| `string_ref` | 값이 문자열이면 이 definition 으로 본다 |
| `same_config` | 같은 설정의 칸 `field` 가운데 하나. 검색 설정은 `filters` 안의 칸 |
| `config_ref` | 종류의 목록. `{종류}_{값}_config` 가 하나는 있어야 한다 |
| `method_ref` | 지금 보는 route 클래스의 `methods` 의 키 |
| `route_ref` | `route_config` 의 키. 그대로 또는 소문자로 바꿔 찾는다 |
| `route_method_ref` | 같은 객체의 `class` 가 가리키는 클래스의 `methods` 의 키. `''`·`index` 는 통과, 없는 클래스면 보지 않는다 |
| `component_ref` | 1장 3번에서 만든 컴포넌트 목록의 이름 |
| `token_ref` | `names.tokens[값]` 의 키 |
| `url_ref` | `link`·`image`. 받는 주소는 3-1 |
| `callable` | `names`·`project` 의 이 목록에 있는 이름. 대소문자를 가리지 않는다. 화면 JS 의 이름(`onclick_kinds`·`onchange_functions`·`screen_functions`)은 가린다. 없으면 warning |
| `widget_ref` | 가리키는 블록의 종류를 알리는 표시. 검사는 `widget_filter`·`trigger_reload` |
| `widget_id` | 블록 id 라는 표시. 검사는 `widget_id` 규칙 |
| `source_ref` | `클래스/메서드[/블록 id]` 라는 표시. 검사는 `source_ref` 규칙 |
| `mode_param` | `rules` 의 `required_mod[…]` 가 받는 definition. 검사는 `rule_mode` |
| `structure` | 경로·함수·뷰 이름이 되는 값. 검사 결과는 같다. 덮어쓰기 층이 바꾸지 못한다 |
| `overridable` | 덮어쓰기 층이 바꿀 수 있는 값([resources.md](resources.md) 8장). 블록의 `lock` 이 참이면 그 블록은 덮지 않는다. 설정 검사는 둘 다 모양만 본다 |
| `allow_blank` | `required` 인 글을 덮어쓰기 층이 빈 글자로 바꿔도 된다. 설정 검사는 보지 않는다 |
| `default` | 적지 않았을 때의 값. 검사하지 않는다 |
| `description` | 영문 설명. 검사하지 않는다 |

`type: field` 는 빈 값이 아니면 `^[A-Za-z0-9_.]+$` 다.

**정규식**: PCRE 다. 앞뒤 구분자 없이 식만 적혀 있고, PHP 는 `~{식}~D` 로 부른다. `D` 는 `$` 를 **문자열의 진짜 끝**으로 읽는다. 없으면 마지막 줄바꿈 앞에서도 맞는다.

| 언어 | 할 일 |
|---|---|
| JS | 그대로. `m` 을 붙이지 않는다 |
| Python | `$` 가 마지막 줄바꿈 앞에서도 맞는다. 끝의 `$` 를 `\Z` 로 바꾼다. `\d` 가 다른 글자의 숫자에도 맞으므로 `re.ASCII` 를 붙인다 |
| Ruby | `^`·`$` 가 줄마다 맞는다. `\A`·`\z` 로 바꾼다 |
| Java·C# | `$` 가 Python 과 같다. `\z` 로 바꾼다. C# 의 `\d` 는 `ECMAScript` 를 붙이거나 `[0-9]` 로 바꾼다 |

식의 양 끝에 `^`·`$` 가 없으면(`names.regexp.version_callable`) 어디에서나 맞는지 본다. `names.regexp` 의 `flags` 는 PCRE 의 것이다.

---

## 3. 설정의 규칙 (`check.json`)

`error` 는 화면이나 저장이 틀어지는 것, `warning` 은 동작하지만 고칠 것이다. "위치"가 비면 틀린 값의 자리다. `…` 는 앞의 경로, `W` 는 `{클래스}.methods.{메서드}.widgets[n]` 이다.

### 3-1. 값의 모양

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `type` | error | 받지 않는 모양. `1.5`·`null` 은 `int` 가 아니다 | |
| `empty_value` | error | 빈 문자열은 빈 객체가 아니다 | |
| `numeric_keys` | error | 숫자 키를 가진 객체와 목록을 가른다 | 객체면 키, 목록이면 번호 |
| `range` | error | `min`·`max` 밖 | |
| `enum` | error | 목록에 없다 | |
| `legacy_value` | warning | 예전 값 | |
| `required` | error | 있어야 할 키가 없다 | 없는 키의 자리 |
| `not_empty` | error | 빈 객체 | |
| `generated_key` | warning | 빌더가 만드는 키를 적었다 | |
| `unknown_key` | error | 모르는 키 | |
| `pattern` | error | 정규식에 맞지 않는다 | |
| `key_pattern` | error | 키가 정규식에 맞지 않는다 | |
| `deny_key_pattern` | error | 받지 않는 키 | |
| `builder_attribute` | warning | `deny_key_pattern` 이 있는 객체의 키가 `^data-(?:option-\|change-after$\|onchange$\|cell-click$)` 에 맞는다(대소문자를 가리지 않는다). 빌더가 만드는 속성이고, 화면이 부를 함수 이름이 든다 | 그 키 |
| `address_attribute` | warning | 같은 객체의 키가 `^(?:data-(?:action\|href)\|(?:form)?action\|formmethod\|(?:xlink:)?href\|src\|srcset\|srcdoc\|ping\|poster\|background)$` 에 맞는다(대소문자를 가리지 않는다). 누르면 요청을 보내거나 주소를 연다 | 그 키 |
| `string_list` | error | 목록이나 나눠 적은 문자열의 한 조각이 틀렸다 | 목록은 `…[n]`, 문자열은 번호 없음 |
| `field_name` | error | 칸 이름의 모양 | |
| `string_ref` | error·warning | 문자열로 적은 값이 그 정의에 맞지 않는다. 그 정의에 `callable` 이 있으면 목록도 본다(warning) | |
| `component_prop` | error | 가리킨 prop 의 정의에 맞지 않는다 | |
| `variant` | error | 칸의 종류가 더하는 props: 빠진 것, 다른 종류에 적은 것 | |
| `definition_ref` | error | `ref` 가 없는 definition 을 가리킨다. 정의의 잘못이다 | `''` |
| `url_ref` | error | 받지 않는 주소 | |

`url_ref` 가 받는 주소. 첫 식이 **어디든 맞으면 거부**하고, 둘째에 맞으면 받는다. `link` 는 셋째도 받는다. 유니코드로 보고 둘째·셋째는 대소문자를 가리지 않는다.

```
[\p{C}\p{Z}\\]|&#?\w+;
^(?:https?://[\p{L}\p{N}.-]+(?::\d+)?(?:[/?#].*)?|/(?!/).*)$
^(?:mailto:[^@:/?]+@[^@:/?]+(?:\?.*)?|tel:\+?[0-9().-]+|#.+)$
```

### 3-2. 다른 설정을 가리키는 값

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `same_config` | error | 같은 설정에 없는 칸 | |
| `config_ref` | error | 없는 설정 | |
| `method_ref` | error·warning | 없는 메서드. `properties.allows` 의 항목이면 warning | |
| `route_ref` | error | 없는 클래스 | |
| `route_method_ref` | error | 메뉴의 클래스에 없는 메서드 | 메뉴 항목의 `method` |
| `token_ref` | error | 없는 토큰. 색 코드도 받지 않는다 | |
| `component_ref` | error | 없는 컴포넌트 | |

### 3-3. 폼·메뉴·접근

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `picker_group` | error | 레코드 고르기 칸(`picker`)이 기본 그룹(`''`·`base`)이 아니다 | `[n].group` |
| `tab` | error | 칸의 `tab` 이 `tabs_{같은 이름}_config` 의 키가 아니다. 그 설정이 없으면 보지 않는다 | |
| `max_depth` | warning | 메뉴의 셋째 단 | 셋째 단의 `subMenu` |
| `rule_syntax` | error | `rules` 를 `\|`(`[ ]` 안은 빼고)로 나눈 조각이 `이름` 이나 `이름[값]` 이 아니다. 줄바꿈을 받지 않는다 | |
| `rule_name` | error·warning | `rules` 목록에도 `names.regexp` 에도 없는 이름. `callback_…` 이거나 서버의 언어가 그 이름의 함수를 부를 수 있으면 warning. 대소문자를 가린다 | |
| `rule_mode` | error | `required_mod[…]` 의 값이 definition `mode` 에 맞지 않는다. 예전 값은 `legacy_value` | `…rules:required_mod` |
| `rule_field` | error | `matches[…]`·`password_matches[…]` 의 칸이 같은 설정에 없다 | |
| `option_callable` | warning | 선택지가 부르는 이름이 목록에 없다. `option_type` 이 `method` 면 `controller_methods`, `model` 이면 `model_methods`, `custom` 이면 `option_functions`, `script` 면 `screen_functions` | `….option_data.method`. `script` 에 `method` 가 없으면 `….function` |
| `option_source` | warning | 선택지와 레코드 고르기 칸이 읽는 표·모델이 목록에 없다(아래) | `….option_data.table`, `….option_data.model`, `….picker.model` |
| `option_params` | warning | 선택지의 조건·칸이 SQL 이 되거나 닫힌 칸이다(아래) | `….params`, `….params.{키}`, `….render.{키}`, `….select.{키}` |
| `rule_target` | warning | DB 를 읽는 규칙의 인자가 아래 모양이 아니거나, 그 `표.칸` 이 `rule_columns` 에 없다 | |
| `callable` | warning | schema 의 `callable` 목록에 없는 이름. 목록이 `onclick_kinds`·`onchange_functions` 면 `screen_functions` 에 있어도 된다 | |
| `option_request` | warning | `option_type` 이 `api` 인 선택지의 `method` 가 비어 있지도 `get` 도 아니다(대소문자를 가리지 않는다) | `….option_data.method` |
| `request_address` | warning | 화면이 저절로 부르는 주소가 아래의 모양이 아니다 | `….option_data.url`, `….params.url`, `….params.add_uri` |
| `link_address` | warning | 키 `href`·`sample_file` 의 값이 아래의 링크가 아니다 | |
| `change_after_quote` | warning | `change_after` 안 어디에든 `'` 가 있다. 화면이 `"` 로 바꿔 읽는다 | `….change_after` |
| `html_text` | warning | 이스케이프 없이 그려지는 글자에 받지 않는 태그나 `"` 가 있다(아래) | |
| `access_missing` | warning | `access_platforms` 의 화면에 `access` 가 없다 | `….access` |
| `access_empty` | error | `access` 가 빈 목록이다 | |
| `access_platform` | error | 다른 플랫폼의 화면에 `access`·`seo` 가 있다 | 그 키 |

목록의 이름은 계약의 `project` 에 있고, `rules` 와 화면 JS 의 이름(`onclick_kinds`·`onchange_functions`·`screen_functions`) 말고는 대소문자를 가리지 않는다. 3-3 의 warning 은 개발자가 적은 설정에서는 동작한다. 바깥에서 받은 JSON 을 적용하는 쪽은 `option_callable`·`option_source`·`option_params`·`rule_target`·`callable`·`builder_attribute`·`address_attribute`·`option_request`·`request_address`·`link_address`·`change_after_quote`·`html_text`·`block_api`·`public_model_listed`·`rule_name` 이 하나라도 있으면 거부한다.

**`option_source`**: `option_type` 이 `db` 면 `table` 을 `option_tables` 에서, `model` 이면 `model` 을 `option_models` 에서 찾는다. `access_platforms` 의 화면이면 `option_models` 대신 `web_option_models` 다. 모델 목록의 항목은 세 모양이다: `모델`, `모델::메서드`(그 `method` 로만), `모델::메서드@설정`(그 설정 이름에서만). `picker.model` 은 첫 모양만 맞는다.

**`option_params`**: `option_type` 이 `db`·`model`·`code` 일 때 본다.

- 칸을 적는 자리는 `render`·`option_data.select` 의 `id`·`text`·`add`·`extra`, 조건의 키, `groupBy` 다. `^(?:[A-Za-z_][A-Za-z0-9_]*\.)?([A-Za-z_][A-Za-z0-9_]*)$` 여야 하고, 칸 이름이 `public_closed_field` 에 걸리지 않아야 한다. 빈 문자열은 보지 않는다.
- 조건은 `{칸: 값}` 이나 그 목록이다. 문자열이면 안 된다. 키 끝의 `=`·`!=`·`<`·`>`·`<=`·`>=`·`<>` 는 그 앞의 빈칸까지 떼고 본다.
- `model` 의 `params` 는 `where`·`whereIn`·`whereNot`·`like`·`orderBy` 가 저마다 조건이다. `join`·`period`·`filter`·`orLike` 는 비어 있어야 한다. 나머지 종류의 `params` 는 통째로 조건이다.

**`rule_target`**: 첫 묶음이 `표.칸` 이다.

```
is_unique               ^(\w+\.\w+)(?:\.\w+)?$
edit_unique             ^(\w+\.\w+)\.\w+$
check_conditions        ^(\w+\.\w+)\|[\w.]*\|[^|]*$
required_if_empty_data  ^(\w+\.\w+)\.\w+$
required_if_empty_file  ^[^|]*\|(\w+\.\w+)\.\w+$
max_files               ^[^|]*\|(\w+\.\w+)\.\w+$
```

**`request_address`**: 비어 있으면 받는다. 대소문자를 가리고 문자열 전체가 맞아야 한다. `{플랫폼}` 은 검사하는 플랫폼이다.

```
option_data.url (option_type api)    ^/*api/[A-Za-z][A-Za-z0-9_]*(?:/options)?$
params.add_uri                       ^/*api/[A-Za-z][A-Za-z0-9_]*(?:/options)?$
params.url                           ^/(?:{플랫폼}/)?api/[A-Za-z][A-Za-z0-9_]*(?:/options)?$
```

`params` 는 `option_type` 이 `script` 인 선택지의 `option_data.params` 와, schema 에 `params` 와 함께 `callback`·`kind`·`action` 가운데 하나가 있는 객체의 `params` 다.

**`link_address`**: 비어 있으면 받는다. `"` 가 없고, `url_ref` 의 `link` 가 받는 주소이거나 `:` 이 없고 앞에 `/` 를 붙이면 받는 주소여야 한다.

**`html_text`**: 폼·목록·검색·상세처럼 route·메뉴·공개 데이터·블록이 아닌 설정에서 schema 를 따라 본 문자열(`rules` 는 빼고)과, `action`·`params` 가 있는 객체(버튼)의 `text` 를 본다.

- 아래 식이 맞으면 안 된다(대소문자를 가리지 않는다). 속성 없는 꾸밈 태그만 받는다.
- `"` 도 안 된다. 위치에 `.form_attributes.` 가 있거나 위치가 `.form_text`·`.line`·`.text` 로 끝나면 받는다.

```
<(?!/?(?:br|b|strong|em|i|u|small|p|span|ul|ol|li) ?/?>)[a-z/!?]
```

### 3-4. 테마·사이트 메뉴·편집기 정의

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `theme_key` | error | `names.tokens` 에 없는 묶음이나 이름 | |
| `theme_value` | error | 아래의 값이 아니다 | `묶음.이름`. 묶음이나 전체가 객체가 아니면 그 자리 |
| `theme_contrast` | warning | 글자색 `text`·`heading`·`primary` 와 바탕색 `background`·`muted`·`primary-soft` 의 WCAG 대비가 4.5 보다 작다. 적지 않은 색은 기본값(`names.tokens`)으로 센다 | `color.{글자색}` |
| `site_link` | error | `/` 로 시작하는 링크의 화면이 `route_config` 에 없다. 메서드가 없거나 숫자면 `baseMethod` 다. 클래스가 없어도 첫 마디가 `admin`·`adm`·`app`·`module`·`api`·`public` 이면 보지 않는다 | `{블록}.links[n].url` |
| `controls_prop` | error | 그 블록에 없는 prop | `controls.…` |
| `controls_twice` | error | `groups` 에 두 번 적었다 | 뒤의 자리 |
| `controls_items` | error | 객체의 목록이 아닌 prop | `controls.items.{prop}` |
| `controls_show_if` | error | 가리킨 prop 에도 `show_if` 가 있다 | `controls.show_if.{prop}` |
| `controls_input` | error | `inputs` 는 `enum` 이 없는 `string`·`lang` 에만 | `controls.inputs.{prop}` |
| `controls_sample` | error | 견본이 그 블록의 `settings` 로 저장할 수 없는 값이다 | `controls.sample.…` |

`controls` 의 모양이 틀리면 모양만 알리고 나머지 다섯은 보지 않는다.

테마의 값: 색은 `#rgb`·`#rrggbb`. 길이는 `0`, `px`(정수부 3자리까지), `rem`(정수부 2자리까지)이고 소수는 4자리까지다. `font` 의 길이는 0 보다 크다. 길이는 `{base, lg}` 로 폭마다 적을 수 있고 `base` 가 있어야 한다. `font.family` 는 300자까지의 쉼표 목록이고 하나하나가 `-?[a-z][a-z0-9-]*` 또는 `[\p{L}\p{N}][\p{L}\p{N} _-]*` 다.

### 3-5. 통합형 파일과 공개 데이터

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `resource_model` | error | `model` 이 `^[A-Z][A-Za-z0-9_]*$` 가 아니다 | `model` |
| `resource_nav` | error | `nav` 가 definition `merged_nav` 에 맞지 않는다 | `nav.…` |
| `resource_public` | error | `public` 을 메서드 안에 적었다 | `methods.{메서드}.public` |
| `public_platform` | error | `access_platforms` 가 아닌 곳의 `public_…_config`. 나머지는 보지 않는다 | `''` |
| `public_model` | error | 없는 모델. 자료의 `models` 가 있는 모델이다 | `model`, `files.model` |
| `public_model_listed` | warning | 있는 모델이지만 `public_models` 에 없다 | `model`, `access.model`, `files.model` |
| `public_access_model` | error | `access` 의 `model` 과 `key` 가운데 하나만 있다 | `access` |
| `public_fields` | error | `fields` 가 비었다 | `fields` |
| `public_closed_field` | error | 개인 정보나 비밀 값으로 보이는 이름(아래) | `fields[n]` |
| `public_where` | error | 값이 문자열·정수나 그 목록이 아니다. 빈 목록도 받지 않는다 | `where.{칸}` |
| `public_search` | error | `fields` 에 없는 칸 | `search[n]` |
| `public_sort` | error | `fields` 에 없는 칸, 칸이 없는 이름 | `sort.{이름}` |
| `public_all_rows` | warning | `access`·`has` 가 없고 `where` 에 `del_yn`·`use_yn` 밖의 조건이 없다 | `where` |

`public_closed_field` 는 이름의 소문자·숫자와 대문자 사이에 `_` 를 넣고 소문자로 바꾼 뒤 본다. 하나라도 맞으면 닫힌 칸이다.

```
password|email|passwd|token|secret|api_?key
^x-order-receiver$|(^|[_\[])(authorization|cookie)($|[_\]])
(^|_)(pw|pwd|pass|salt|otp|tel|hp|mail|(cell|tele|hand|mobile)?phone)\d*(_|$)
^mobile\d*$|(^|_)mobile_?(no|num|number)\d*$
```

### 3-6. 화면의 구역과 블록

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `section_id` | error | 겹치거나 빈 구역 id | `….sections[n].id` |
| `section_ref` | error | 블록의 `section` 이 그 화면에 없다 | `W.section` |
| `sections_unused` | warning | `widgets` 가 없는데 `sections` 가 있다 | `….sections` |
| `hide` | warning | `names.breakpoints` 의 모든 폭에서 숨겼다 | `….hide` |
| `screen_platform` | error | `widgets` 를 적지 않은 화면의 블록을 이 플랫폼에서 쓸 수 없다: 로그 목록(`category: list`, `type: log`)·엑셀(`category: excel`)·컴포넌트의 `screen` 이 가리키는 화면 | `{클래스}.methods.{메서드}` |
| `widget_id` | error | 겹치거나, 비었거나, 모양이 틀린 블록 id | `W.id` |
| `widget_id_missing` | warning | id 가 없다. 위치 id `{block. 을 뗀 이름}-{n+1}` 로 보고 나머지를 검사한다 | `W` |
| `child_id` | error | id 가 `{다른 블록 id}-{x}` 이고 `x` 가 그 블록 정의의 `children` 에 있다 | `W.id` |
| `widget_component` | error | 비었거나, 정의에 `render` 가 없는 컴포넌트 | `W.component` |
| `block_definition` | error | 정의가 틀렸거나 이 플랫폼의 것이 아니다(아래). 그 블록의 `settings` 는 보지 않는다 | `W.component` |
| `image_alt` | error | `block.image` 에 `link` 가 있는데 `alt` 가 `''` 다. `block.repeat` 의 항목에 `image` 가 있는데 `alt` 키가 없다 | `….alt` |

`block_definition`: `kind` 는 `names.block_kinds` 의 하나, `platforms` 는 플랫폼의 목록(없으면 모두), `render.view` 는 `^block_[a-z0-9_]+$`, `prepare` 는 `kind: static` 에만 있고 `^[a-z][a-z0-9_]*$`.

### 3-7. 공개 데이터를 보이는 블록

위치는 따로 적지 않으면 `W.settings` 아래다. 리소스의 공개 칸은 `public_{클래스의 snake_case}_config` 의 `fields` 다.

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `repeat_source` | error | `block.repeat` 는 `items` 와 `resource` 가운데 하나만. `resource` 면 `bind` 가 있어야 하고, 없으면 `bind`·`link`·`filter`·`limit`·`paging` 을 쓸 수 없다 | 없거나 남는 키. 둘 다면 `resource` |
| `public_resource` | error | 공개하지 않은 리소스 | `resource` |
| `bind` | error | 공개 칸이 아니다. 값은 칸 이름이나 `{field, format}` | `bind.{자리}` |
| `public_key_field` | error | `filter`·`back.key` 가 공개 칸이 아니다 | 그 키 |
| `repeat_link` | error | `link` 가 있는데 `bind.key` 가 없다 | `bind.key` |
| `record_files` | error | `files` 를 적었는데 리소스의 공개 설정에 `files` 가 없다 | `files` |
| `record_link` | error | `link`·`files`·`back.link` 의 화면이 없다 | 그 키 |
| `one_paging` | error | 한 화면에 `paging: true` 가 둘 | 뒤의 `paging` |
| `record_category` | error | `block.record` 를 `category: blank` 가 아닌 화면에 놓았다 | `W.component` |
| `one_record` | error | 한 화면의 `block.record` 가 다른 리소스를 연다 | 뒤의 `resource` |
| `seo_bind` | error | `seo.bind` 가 비었거나, 첫 `block.record` 리소스의 공개 칸이 아니거나, `block.record` 가 없다 | `….seo.bind` 와 그 아래 |

### 3-8. 관리 블록

위치는 따로 적지 않으면 `W.settings` 아래다. 리소스는 `settings.resource`, 비면 그 화면의 클래스다.

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `widget_resource` | error | `category: blank` 화면인데 `resource` 가 없다. 목록이 가리키는 `block.filter` 는 괜찮다 | `resource` |
| `widget_method` | error | 리소스에 없는 메서드 | `method` |
| `list_fields` | error | `block.list` 의 `fields` 에 그 목록이 보이지 않는 칸이 있다(아래). 보이는 칸이 하나도 없으면 보지 않는다 | `fields[n]` |
| `widget_filter` | error | `filter` 가 그 화면의 `block.filter` 가 아니거나, 앞의 목록이 이미 쓴다 | `filter` |
| `filter_unused` | warning | 어느 `block.list` 도 가리키지 않는 `block.filter` | `W` |
| `widget_key` | error | `block.view`·`block.comments` 에 `key` 가 없는데 리소스가 다르거나 화면이 상세·수정 폼이 아니다 | `key` |
| `screen_block` | error | 정의의 `screen` 이 가리키는 화면이 이 플랫폼에 없다 | `W.component` |
| `log_method` | error | `block.log-list` 의 리소스에 로그 목록이 없거나 `method` 가 로그 목록이 아니다 | `method` |
| `excel_method` | error | `block.excel-import` 도 같다. 엑셀 메서드는 이름이 `excel` 이거나 `category: excel` | `method` |
| `comment_api` | error | 댓글을 보이는데 `commentApi` 가 없거나 `comments` 이고, 리소스의 식별자가 `article_id` 가 아니다. 식별자를 알 수 없거나 리소스의 메서드에 `commentApi` 가 있으면 보지 않는다 | `commentApi` |
| `block_api` | warning | `api` 에 `/` 가 있다. API 이름 하나만 받는다. 데이터 블록은 `data_api` 가 본다 | `api` |
| `source_ref` | error | `클래스/메서드[/블록 id]` 의 클래스·메서드·블록이 없거나 이 플랫폼에서 쓸 수 없다(아래) | `source` |
| `source_list` | error | 고르는 곳(`mode: pick`, 칸의 `picker`)의 블록이 `block.list` 가 아니다 | `source` |
| `trigger_reload` | error | `reload` 가 그 화면의 `block.list` 가 아니다 | `reload` |
| `trigger_filter` | error | `params.filter` 의 값이 비었거나 목록이다. `{…}` 는 `{key}` 만, `form`·`view` 화면에서만 | `params.filter.{칸}` |

`list_fields` 의 칸은 `list_{이름}_config` 에서 `list` 가 `false` 가 아니고 `type` 이 `hidden` 이 아닌 것이다. 이름은 `settings.config`(없으면 메서드의 `resourceConfig`), `{클래스}_{메서드}`, `{클래스}`, `{메서드}` 가운데 처음 있는 것이고, 메서드 `index` 는 `list` 로 읽는다. 메서드는 `settings.method`, 없으면 지금 화면(같은 리소스일 때), `baseMethod`, 나머지 가운데 첫 표 목록이다. 그 설정이 없으면 `form_{이름}_config`(첫 이름은 `formConfig`, `index` 는 `form`)에서 `list` 가 참인 칸이다.

`source_ref` 의 블록 id 는 `widgets` 가 있으면 그 id, 없으면 화면의 종류가 정한다. id 를 적지 않으면 첫째다. `index` 는 `baseMethod` 로 읽는다.

| 화면 | 블록 id |
|---|---|
| 목록 | `list-table`(`block.list`), `list-filter`, `list-form`, `list-view` |
| 로그 목록 · 폼 · 상세 · 엑셀 | `list-log` · `{메서드}-form` · `view-detail` · `excel-import` |
| 컴포넌트의 `screen` 이 가리키는 화면 | `screen.id` |
| `widgets` 의 목록에 딸린 것 | `{id}-side`(`block.form`), `{id}-modal`(`block.view`). 달력은 `-modal` 만 |

딸린 옆 폼은 목록의 `formExist` 가 참이거나 `add`·`edit` 메서드가 있을 때, 상세는 `viewConfig` 가 있거나 `view` 메서드가 있을 때만 있다. 메서드는 `properties.allows` 가 있으면 그 안의 것만 센다.

### 3-9. 데이터 블록 (`block.calendar`·`chart`·`stat`)

위치는 `W.settings` 아래의 그 키다. 칸을 적는 키는 `names.data_fields` 다.

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `data_required` | error | 달력의 `start`·`title_field`, 차트의 `type`·`group` 이 없거나 비었다 | |
| `data_denied_field` | error | `names.denied_data_fields` 의 칸. 대소문자를 가리지 않는다 | |
| `data_api` | error | `api` 가 `^[A-Za-z][A-Za-z0-9_]*$` 가 아니다 | `api` |
| `data_where` | error | 차트·통계 카드의 `where` 가 `public_where` 의 모양이 아니다, 칸이 `public_closed_field` 나 `names.denied_data_fields` 의 것이다. 달력에는 없는 키다 | `where.{칸}` |
| `data_aggregate` | error | `sum`·`avg` 에 `field` 가 없다, `count`(기본값)에 `field` 가 있다, `donut` 에 `avg` | `field`, 끝은 `aggregate` |
| `data_unit` | error | `line` 에 `unit` 이 없다, `donut` 에 있다, `block.stat` 의 `unit` 과 `date` 가운데 하나만 있다 | `unit`, `stat` 은 `date` |
| `data_range` | error | `unit` 이 없으면 `limit` 1~30(`donut` 8), 있으면 `period` 1~92(`day`)·1~36(`month`). 다른 쪽 키는 쓸 수 없다 | `limit`, `period` |
| `data_field` | warning | 리소스의 폼·목록·상세 설정에 없는 칸. `where` 의 칸은 `where.{칸}` 에 알린다. `created_dt`·`updated_dt`·`created_id`·`updated_id`·`use_yn` 과 식별자는 있는 것으로 본다. 세 설정에 칸이 하나도 없으면 보지 않는다 | |

앞의 네 규칙에 걸리면 뒤의 셋(`data_aggregate`·`data_unit`·`data_range`)은 보지 않는다.

---

## 4. 화면 초안 (`draft.json`)

편집기가 저장하는 화면 `{seo, sections, widgets}`. 차례는 거부 → 정리 → 검사다. 정리와 한도는 [v6-visual-builder.md](v6-visual-builder.md) 3-4·3-5. 위치는 화면 안의 자리다(`widgets[0].settings.url`). 검사는 3장과 같은 규칙이고, 거부에만 있는 것이 셋이다.

| 규칙 | 수준 | 보는 것 | 위치 |
|---|---|---|---|
| `draft_key` | error | 세 키 밖의 키 | 그 키 |
| `draft_required` | error | 세 키 가운데 없는 것 | 없는 키 |
| `draft_type` | error | 세 키의 값이 객체·목록이 아니다 | 그 키 |

`hash` 는 화면의 `base_hash` 다. 계산은 [resources.md](resources.md) 10장. `contract_export` 의 `hash` 도 `hash` 를 뺀 나머지를 같은 방법으로 센 값이다.

---

## 5. 접근 (`access.json`)

사용자 페이지(`access_platforms`)의 화면을 누가 여는지. 배경은 [v5-web-pages.md](v5-web-pages.md) 2-4.

| 규칙 | 여는 사람 |
|---|---|
| `public` | 모두 |
| `guest` | 로그인하지 않은 사람만 |
| `member` | 로그인한 사람. 등급을 보지 않는다 |
| `grades` | 목록에 있는 등급만. 문자열이 아닌 원소는 버린다. 빈 목록은 아무도 못 연다 |
| `missing` | `access` 가 없는 메서드와 `methods` 에 없는 메서드는 `member` |
| `unknown_value` | 그 밖의 값(대문자, 목록이 아닌 등급, `null`)은 아무도 못 연다 |
| `legacy_allow_no_login` | `access` 가 없고 route 의 `properties.allowNoLogin` 이 정확히 `true` 면 `public` |

---

## 6. 칸의 검사 규칙 (`rules.json`)

칸의 `rules` 를 서버가 보낸 글자에 거는 것. 나누는 방법은 3-3 의 `rule_syntax`.

- **차례**: `trim` → `required` → 나머지는 적은 차례. `required|trim` 이라고 적어도 같다. 첫 실패에서 멈추고 칸마다 오류는 하나다.
- **빈 값**: `''` 이거나 오지 않은 것. 아래에서 "빈 값도 본다"고 적은 규칙만 본다. 나머지는 통과다. `"0"` 은 빈 값이 아니다.
- **빈칸만 보낸 값**: `trim` 뒤에는 빈 값이다. `trim|required_mod[…]`·`trim|password_matches[…]`·`trim|concat[…]` 도 `trim|required` 처럼 뗀 값으로 본다.
- **값**: `trim` 만 값을 바꾼다. 뒤의 규칙과 저장은 바뀐 값을 쓴다.
- **mode**: 서버가 정한다. 고칠 행의 식별자가 있으면 `update`, 없으면 `create`. `rules.json` 에 `mode` 가 없는 예는 `create` 다.

| 규칙 | 통과 |
|---|---|
| `trim` | 늘. 앞뒤의 빈칸·탭·`\n`·`\r`·`\0`·`\x0B` 를 뗀다. 전각 빈칸 등은 남는다 |
| `required` | 빈칸을 떼고도 남는 값. 빈 값도 본다 |
| `required_mod` | `[…]` 의 mode(`\|` 로 나눔)가 지금 mode 와 같을 때만 `required` 와 같다. `add`·`edit` 는 `create`·`update` 의 예전 말. 빈 값도 본다 |
| `min_length` | 글자 수가 이 수 이상. 유니코드 문자로 센다. 바이트도 UTF-16 단위도 아니다 |
| `max_length` | 글자 수가 이 수 이하 |
| `exact_length` | 글자 수가 이 수 |
| `min` | 숫자이고 `[…]` 이상. 소수도 숫자로 비교한다. `2x`·`1,000` 은 숫자가 아니다 |
| `max` | 숫자이고 `[…]` 이하 |
| `in_list` | 쉼표로 나눈 것 가운데 하나. 공백을 떼지 않고 대소문자를 가린다 |
| `regex_match` | `[…]` 의 정규식. 앞뒤의 `/` 와 flag 까지 적혀 있다 |
| `numeric` | `names.regexp.numeric` |
| `is_natural` | ASCII 숫자만. `007` 도 된다 |
| `is_natural_no_zero` | ASCII 숫자만이고 0 이 아니다 |
| `alpha_uppercase` | `names.regexp.alpha_uppercase` |
| `valid_email` | 주소 모양. PHP 의 `FILTER_VALIDATE_EMAIL` 이라 자료의 예까지만 계약이다 |
| `strong_password` | 영문과 숫자가 하나 이상씩 있고 빈칸이 없다 |
| `password_matches` | `[…]` 칸의 값과 같다. 빈 값도 본다. `update` 에서 `[…]` 칸이 오지 않았으면 통과 |
| `concat` | `[칸,칸\|구분자]` 의 값을 이은 것과 같다. 구분자는 HTML 엔티티로 적을 수 있다. 오지 않은 칸이 있으면 실패. 빈 값도 본다 |

**자료에 없는 규칙은 계약이 아니다.** `names.rules` 에 있는 것은 설정에 적을 수 있다는 뜻일 뿐이다. 템플릿이 쓰지만 자료에서 뺀 것과 까닭은 `rules.json` 의 `not_covered` 에 있다.

---

## 7. API

관리자 화면의 JS 가 기대하는 모양이다. 공통 엔드포인트(`/admin/api/{클래스}`)만 적는다. 컨트롤러가 더하는 것은 [api-hooks.md](api-hooks.md). 경로는 `application/`, 시험은 `tests/app/integration/` 아래다. 공통 시험 자료는 없다.

### 7-1. 주소

`{키}` 는 식별자다. 근거: `config/extra/custom_routes.php:20-28`, `core/MY_Controller_API.php:203-262`.

| 요청 | 하는 일 | 성공 |
|---|---|---|
| `GET /admin/api/{클래스}` | 목록 | 200, `code` 2001 |
| `GET …/{키}` | 한 건 | 200, 2001. `data` 는 한 건짜리 목록 |
| `POST …` | 등록 | 201, 2010. `data` 는 `[{식별자: 값}]` |
| `POST …/{키}` | 수정(폼) | 200, 2005. `data` 는 등록과 같음 |
| `PUT …/{키}` | 모든 칸을 보내는 수정. 키가 없으면 등록 | 수정·등록과 같음 |
| `PATCH …/{키}` | 보낸 칸만 수정 | 200, 2005 |
| `DELETE …/{키}` | 삭제 | 200, 2006. `data` 는 `[]` |

- 자동 증가 식별자는 숫자만 받고 아니면 404(`ApiMethodTest::testNumericIdentifierOnly`). 기본키가 둘 이상이면 주소가 아니라 쿼리로 모두 보낸다(`?a=1&b=2`, `traits/BuilderApiValidationTrait.php:426`).
- 이름의 대소문자가 다르거나 `.json` 을 붙이면 404(`testMethodNameCaseMustMatch`·`testFormatSuffixAndUnknownMethodAreRejected`). `X-HTTP-Method-Override` 와 `_method` 는 보지 않는다(`testMethodOverrideHeaderIsIgnored`).
- `POST`·`PUT` 의 수정은 본문에도 식별자를 넣는다. 폼 설정이 `required_mod[update]` 로 요구하면 없을 때 422, 주소와 다르면 403 이다.
- 본문은 `application/x-www-form-urlencoded`·`multipart/form-data`·`application/json`(`core/MY_Controller_API.php:341`).
- 사용자 페이지의 `/api/{클래스}` 는 따로 연 것만 답하고 나머지는 404 다([api-hooks.md](api-hooks.md) 8-3, `traits/BuilderApiPermissionTrait.php:31`).

### 7-2. 응답

근거: `core/MY_Controller.php:58`, `core/MY_Controller_API.php:383·431`, 번호는 `config/extra/custom_status_constants.php`.

```jsonc
{"status": true, "code": 2001, "msg": "…", "data": [], "errors": []}
```

- `status` 는 HTTP 2xx 인지. `data` 는 한 건이어도 목록이다. 목록 응답에는 7-4 의 키가 같은 단에 붙는다.
- `code` 는 네 자리이고 앞의 세 자리가 HTTP 상태다. 따로 정한 번호가 없으면 상태 × 10 이다(422 → 4220).
- **없는 주소(404, 4044)와 모르는 메서드(405)의 응답에는 `status` 가 없다**(`helpers/exception_helper.php` `response_error()`). 성공은 HTTP 상태로 가린다.
- 값의 형은 정하지 않았다. DB 의 정수 칸은 문자열로 온다(`"board_id": "1"`). 등록 응답의 식별자만 정수다.
- 4xx·5xx 의 `errors` 는 비지 않는다. 자세한 내용이 없으면 `{location: "body", param: null, value: null, type: "server error", msg: "error occurred"}` 하나다. 4xx 에도 이 글자가 오므로 `type` 으로 서버 오류를 가리지 않는다.

| HTTP | 언제 | 근거 |
|---|---|---|
| 400 | 식별자가 없음(`PATCH` 4000, `DELETE` 4001), 모델의 필수 칸이 없음(4002) | `traits/BuilderApiCrudTrait.php:119`, `traits/BuilderApiValidationTrait.php:348` |
| 401 | 로그인하지 않음, 토큰이 세션과 다름, 요청 횟수를 넘음 | `SessionTokenTest`, `RestLimitLogTest::testLimitCannotBeSplitByUrlSuffix` |
| 403 | 메뉴 권한이 없음, 본문의 키가 주소와 다름, 다른 사이트에서 보냄, 토큰이 없음 | `AdminRecordTest::testBodyKeyCannotRetargetRows`, `SecurityDecisionTest::testCrossSiteSessionRequestIsRejected`, `libraries/RestController.php:667` |
| 404 | 없거나 지운 행(4041), 없는 주소, 로그인 실패(4048) | `AdminRecordTest::testMissingAndDeletedRowsAre404` |
| 405 | 모르는 HTTP 메서드 | `core/MY_Controller_API.php:92` |
| 406 | `X-Requested-With` 가 없음 | `libraries/RestController.php:548` |
| 409 | 고유 칸이 겹침(4090) | `AdminRecordTest::testCompanyCrud`·`testDbUniqueViolationAnswersConflict` |
| 422 | 값 검사 실패 | 7-3 |

### 7-3. 검사 오류 (422)

```jsonc
{"location": "BuilderApiValidationTrait::validateFormRules", "param": "email", "value": "a@", "type": "valid_email", "msg": "…"}
```

- 틀린 칸이 모두 한 번에 온다. `POST` 의 `data` 에는 보낸 값이 다시 온다. `param` 은 칸, `type` 은 실패한 규칙의 이름(6장), `value` 는 보낸 값이다. 비밀번호 같은 칸의 `value` 는 `null` 이다. `location` 은 서버 코드의 자리이므로 기대지 않는다(`traits/BuilderApiValidationTrait.php:304`, `core/MY_Controller_API.php:445`).
- 묶음의 칸은 `group[칸]`, 반복 묶음은 `group[0][칸]`. 묶음 이름을 쓰지 않는 반복 묶음은 `칸[0]`.
- 선택지에 없는 값은 `type: "in_list"`(`traits/BuilderApiValidationTrait.php:33`). 수정은 이미 저장된 값이면 받는다.
- 본문의 `_mode`(`create`·`update`)가 서버가 정한 mode 와 다르면 `type: "mode_mismatch"`(`RequestConditionTest::testFormModeMustMatchServerDecision`). 보내지 않아도 된다.
- 등록·수정의 차례: mode → 칸의 규칙(422) → 선택지(422) → 모델의 필수 칸(400) → 고유 칸(409). `PATCH` 는 앞의 셋만, 보낸 칸만 본다(`core/MY_Builder_API.php:508·617`).
- 폼 설정에 없는 칸은 오류 없이 버린다(`RequestConditionTest::testColumnsOutsideFormAreNotSaved`).
- 권한 오류(403)의 `param` 은 문자열이 아니라 `{class, reason}` 이다(`traits/BuilderApiPermissionTrait.php:279`).

### 7-4. 목록의 인자

근거: `controllers/api/Common.php:20`, `core/MY_Builder_API.php:206·296`, `helpers/builder/builder_api_helper.php:4`.

| 인자 | 뜻 |
|---|---|
| `format` | `datatable`(로그는 `log`)일 때만 쪽을 나누고 아래 세 키를 붙인다. 없으면 **모두** 돌려준다 |
| `pageNo`, `limit` | 쪽은 0부터. `limit` 은 기본 10, `-1` 이면 모두 |
| `draw` | 받은 수를 그대로 돌려준다 |
| `orderField`, `orderDir` | 목록 설정에 있고 `orderable` 이 `false` 가 아닌 칸, `asc`·`desc`. 아니면 무시하고 기본 차례 |
| `filters[where][칸]` | 같음. `''`·`*` 는 조건이 아니다 |
| `filters[whereIn][칸][]` | 가운데 하나 |
| `filters[like][0][field]`, `[value]` | 들어 있음. `field` 가 비면 열려 있는 글자 칸 모두(`RequestConditionTest::testFullTextLikeSkipsSecretColumns`) |
| `filters[date][…]` | `start_date`·`end_date`(둘 다 포함), `on_date`, 셋이 없을 때 `date_range`(`today`·`last7days` 등) |
| 그 밖의 `칸=값` | 같음. `recordsTotal` 에도 걸린다 |

- 붙는 키: `draw`, `recordsTotal`(`filters` 를 걸기 전의 수), `recordsFiltered`(건 뒤의 수). 근거 `Common.php:26-36`.
- 받지 않는 칸은 **오류 없이 버린다.** 조건이 빠진 목록이 올 수 있으므로 칸 이름을 확인한다.

### 7-5. 로그인과 토큰

근거: `config/extra/rest_config.php:115·342·398·409·605`, `core/MY_Controller_API.php:124·149`, `SessionTokenTest`.

- `POST /admin/api/auth/login` 에 `id`, `password`, 선택 `autologin`. 성공은 200, 2002. 틀리면 404, 4048 이고 계정이 없는지 비밀번호가 틀린지 가르지 않는다(`SecurityDecisionTest::testLoginDoesNotTellMissingAccountFromWrongPassword`). 60초에 10번까지다.
- 뒤의 요청은 **셋을 함께** 보낸다: 로그인이 준 세션 쿠키, `Authorization: {토큰}`(`Bearer` 를 붙이지 않는다), `X-Requested-With: XMLHttpRequest`. 개발 환경은 뒤의 둘을 보지 않는다. `.env` 의 `REST_STRICT=true` 면 운영과 같다.
- 토큰은 그 세션의 것이어야 한다. 다른 곳에서 로그인하면 앞의 세션은 401 이다. 유효 기간은 [api-hooks.md](api-hooks.md) "인증 토큰 유효기간".
- 쓰기 요청의 `Origin`(없으면 `Referer`)이 다른 사이트면 403. 둘 다 없으면 보지 않는다.

### 7-6. 정하지 않은 것

- **토큰을 받는 API.** 로그인 응답에는 토큰이 없고 PHP 가 그린 화면이 JS 변수로 받는다. 화면을 다른 언어로 만들려면 먼저 정해야 한다.
- 익명으로 읽는 JSON API. 사용자 페이지의 공개 데이터는 서버가 그린다([v5-web-pages.md](v5-web-pages.md) 2-5).
- API 의 판 번호, CORS 로 다른 출처의 화면에서 쓰는 방법, 요청 횟수를 넘었을 때 다시 보낼 시각.
- 엑셀·내보내기·파일·댓글·데이터 블록의 응답. 지금 동작은 있지만 계약으로 고정하지 않았다.
