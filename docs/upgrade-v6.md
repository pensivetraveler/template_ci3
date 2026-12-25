# v5.0 에서 v6 로 올리기

시각 빌더(화면 편집기)가 생긴 판이다. **`.env` 의 `PAGE_EDITOR` 를 비워 두면 편집기는 없는 것과 같고 새 표도 읽지 않는다.** 그래도 1장과 3장은 모든 프로젝트가 지난다.
v4 이하에서는 먼저 [upgrade-v5.md](upgrade-v5.md) 를 따른다.

순서: DB 백업 → 코드 합치기 → 1·3장 확인. 편집기를 쓸 때만 2장.

## 1. 코드를 합칠 때

프로젝트가 고쳐 쓰는 설정 파일에도 새 항목이 있다. 자기 파일을 지키면서 옮겨 적는다.

| 파일 (`application/config/extra/`) | 새 항목 | 빠뜨리면 |
|---|---|---|
| `web/web_route_config.php` | 끝의 `web_closed_screens` | 로그인·가입을 쓰지 않는데 메뉴에 그 링크가 보이고, 누르면 404 다 |
| `web/web_nav_config.php` | 로그인·가입 링크를 `.env` 로 가르던 계산이 없어지고 값만 남았다. **위 항목과 함께 옮긴다.** 예전 파일을 그대로 두어도 화면은 같지만 편집기의 "사이트 모양"에서 보기만 된다 | – |
| `admin/admin_route_config.php` | `pageEditor` | 편집기를 켜도 화면이 열리지 않는다 |
| `admin/admin_nav_config.php` | 끝의 `pageEditor` 메뉴 한 줄 | 고객사 단계에서 등급에 권한을 줄 메뉴가 없다 |
| `api/api_method_config.php` | `pageDrafts`·`pagePublishes`·`siteDrafts`·`pageImages` | 초안이 요청 로그에 남을 수 있고, 권한 없는 요청의 답이 달라진다 |
| `custom_upload_config.php` | `page_image_upload_config` | 편집기에서 이미지를 올릴 수 없다 |
| `custom_callables.php` | 새 파일 | 프로젝트가 만든 함수·규칙 이름을 적는 곳이다. 3장 |

`config/extra/builder/` 를 고쳤다면 `block.button`·`block.image`·`block.repeat`·`block.text` 의 새 `controls`·`overridable` 도 받는다.

## 2. 편집기를 쓸 때

켜는 차례와 멈추는 법은 [builder/v6-visual-builder.md](builder/v6-visual-builder.md) 9장 V9 의 "켜는 차례"다. 요약하면:

| 단계 | `.env` | 먼저 실행할 SQL (`docs/migrations/`) |
|---|---|---|
| 개발자가 개발 서버에서 만든다 | `PAGE_EDITOR=file` (운영에서는 닫힌다) | `2026-12-24-page-draft.sql` |
| 고객사가 운영에서 고친다 | `PAGE_EDITOR=publish` | 위에 더해 `2026-12-25-page-publish.sql`. 코드를 올린 뒤 `2026-12-25-page-editor-menu.sql` |

- 표를 만들기 전에 켜면 편집 화면과 API 가 500 이다(까닭은 로그). 방문자 화면은 파일 값으로 그대로 나온다.
- 고객사 단계에서는 배포할 때마다 `php index.php module/cli page_overrides web` 을 부른다([builder/resources.md](builder/resources.md) 14장).
- 올린 이미지는 `public/uploads/pageImages/` 에 있고 git 에 없다. DB 와 함께 백업한다.

## 3. 아무것도 켜지 않아도 달라지는 것

- **`resource_check` 의 warning 이 늘 수 있다.** 설정에 적은 PHP 함수·모델·표·검사 규칙·화면 함수의 이름을 허용 목록과 견준다. 맞는 이름이면 `custom_callables.php` 에 더한다([builder/resources.md](builder/resources.md) 6-1장). 화면은 그대로 동작한다. 없는 검사 규칙(오타)은 error 다.
- `?draft=`·`?site_draft=` 는 편집기가 쓰는 주소다. 편집 권한이 없으면 404 다. 같은 이름의 요청 값을 쓰던 사용자 페이지는 이름을 바꾼다.

## 4. 올린 뒤 볼 것

1. `php index.php module/cli resource_check web`, `resource_check admin`, `scripts/test.sh all`.
2. 로그아웃한 채 `/` 를 열어 위 메뉴의 링크를 본다. 쓰지 않는 로그인·가입이 보이면 1장의 첫째 줄이다.
3. 편집기를 켰으면: 글 하나를 고쳐 저장 → 로그아웃한 창에서 그대로인지 → 게시 → 바뀌었는지 → 이력에서 되돌리기.
