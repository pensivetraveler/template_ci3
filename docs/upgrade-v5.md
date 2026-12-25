# v4.0 에서 v5 로 올리기

사용자 페이지(`web`)가 생긴 판이다. 관리자 화면만 쓰는 프로젝트도 1·2·3장은 지난다.
v3 프로젝트는 먼저 v4.0 까지 올린다. 새로 시작하는 프로젝트는 이 문서가 아니라 [new-project.md](new-project.md) 를 본다.

순서: DB 백업 → 2장의 "코드보다 먼저" SQL → 코드 → "코드 다음" SQL → 3장 확인 → 4장에서 쓸 기능만 켜기.

## 1. 코드를 합칠 때

- **`.htaccess` 도 받는다.** 받지 않으면 `/robots.txt` 가 404 다. nginx 는 해당 없다.
- **`controllers/web/Common.php` 를 쓰던 화면**: 이제 `MY_Builder_WEB` 을 상속한다. 화면마다 컨트롤러와 설정(`route_config` 의 `methods`·`access`)이 **둘 다** 있어야 열린다. 없으면 404 다. `access` 는 `public`·`guest`·`member`·등급 목록 중 하나다([builder/v5-web-pages.md](builder/v5-web-pages.md) 2-1).
- **`config/extra/builder/components/block.*.php` 를 덮어쓴 프로젝트**: 정의에 `kind` 를 적는다.
- **`password_reset_path`(`config/extra/api/api_method_config.php`)**: 배열(`admin`·`web`)이 되었다. 문자열을 두면 전처럼 모든 링크가 그 화면으로 간다. 사용자 페이지의 찾기를 쓰면 배열로 바꾼다.
- **`web_route_config`·`web_form_config`·`language/*/web/` 를 고쳐 쓰던 프로젝트**: 새 항목을 옮겨 적는다.
- **공통 함수를 재정의했다면**
  - `finishRequestTransaction()` 은 `bool` 을 돌려준다(커밋이 실패하면 `false`). 반환형을 맞추지 않으면 PHP 오류가 난다.
  - `checkHuman($action)` 에 사용자 페이지의 `resetPassword` 가 새로 들어온다.
- `views/web/page/home.php` 는 없어졌다. 첫 화면은 `config/extra/web/resources/home.php` 의 블록이다.

합친 뒤 `scripts/test.sh all` 과 `php index.php module/cli resource_check web`, `resource_check admin` 을 돌린다.

## 2. DB (`docs/migrations/`)

모두 다시 실행해도 된다. 파일 머리에 확인 쿼리와 되돌리는 법이 있다. `IF NOT EXISTS` 는 MariaDB 문법이라 MySQL 이면 머리의 안내대로 고친다.

**코드보다 먼저** (먼저 실행해도 옛 코드는 그대로 돈다)

| 파일 | 누가 | 실행하지 않으면 |
|---|---|---|
| `2026-12-24-board-access.sql` | 게시판이 있는 모든 프로젝트 | 관리자 게시판 화면과 첨부가 있는 글의 저장이 실패한다 |
| `2026-12-25-board-comment-access.sql` | 위와 같다. 위 파일 다음에 | 관리자 게시판 화면과 사용자 페이지의 글 화면이 실패한다 |
| `2026-12-24-member-grade.sql` | 회원가입을 받을 프로젝트 | 회원 등급 `USR010` 이 없다 |
| `2026-12-25-product-tables.sql` | 상품을 쓸 프로젝트 | 관리자 상품 화면이 자료를 읽지 못한다. `/shop` 은 닫혀 있다 |
| `2026-12-25-cart-item.sql` | 장바구니를 쓸 프로젝트 | `/cart` 가 404 이고 담기 버튼이 없다 |
| `2026-12-25-order-tables.sql` | 주문을 받을 프로젝트 | 주문 화면과 API 가 404 다 |

**코드 다음**

| 파일 | 누가 |
|---|---|
| `2026-12-25-order-menu.sql` | 주문을 받고, `tbl_menu` 에 메뉴가 이미 저장된 프로젝트. 실행한 뒤 `application/cache/menu_done` 을 지운다 |

상품 메뉴는 메뉴 관리의 "설정에서 빠진 메뉴 가져오기"로 넣는다. 그런 다음 "메뉴 권한"에서 등급마다 권한을 준다. 주기 전에는 시스템 관리자만 본다.

## 3. 아무것도 켜지 않아도 달라지는 것

- **v3.4 까지의 수정이 함께 온다**: 쓰기 API 는 쿼리가 하나라도 실패하면 모두 되돌리고 500 이다. 그 밖에 자체 뷰·재정의한 함수에서 볼 것은 [template-audit.md](template-audit.md) 의 "v3.3 → v3.4 로 받는 프로젝트가 볼 것"을 본다.
- **열린 로그인**: 로그인한 뒤 등급이 바뀌거나 삭제·탈퇴된 계정은 다음 요청에서 로그인이 끝난다(v3 `b254f19` 와 같다).
- **로그인·가입·찾기 API**: 다른 사이트에서 보낸 요청을 403 으로 거절한다. 프록시가 `Host` 를 바꾸는 서버는 `.env` 의 `APP_URL` 이 맞아야 로그인된다.
- **관리자 API 의 등급**: `admin_base_config` 의 `allowedUserCds`(기본 USR000~USR002)에 없는 등급은 메뉴 권한을 주었어도 관리자 API 가 403(`reason=grade`)이다. 로그인·찾기 같은 공개 API 와 `/admin/api/users` 의 자기 정보 조회는 된다. 자기 정보를 `/admin/api/users/{번호}` 로 고치는 것도 같다. 업무 등급이나 외부 프로그램용 계정이 쓰고 있으면 그 등급을 `allowedUserCds` 에 더한다.
- **첫 화면**: `/` 가 예시 메인 화면이고 `/about` 이 열린다. 쓰지 않으면 자기 화면으로 바꾼다. 쓴다면 예시 글과 바닥글(`web_nav_config.php`)의 상호명·주소·`contact@example.com` 을 실제 값으로 바꾼다.
- **게시판**: 이미 있던 게시판·글·댓글은 공개되지 않는다. 게시판마다 읽기·쓰기·댓글을 고쳐야 열린다.
- **상품**: 상품 표를 만든 프로젝트는 **판매 중인 상품이 곧바로 `/shop` 에 보인다.** 스위치가 따로 없다.
- **검색 엔진**: `/robots.txt` 가 열린다. `CI_ENV` 가 `production` 이 아니면 모두 막는다. `APP_URL` 이 비면 `/sitemap.xml` 은 404 이고 canonical 태그가 나가지 않는다.

## 4. 쓸 기능 켜기 (`.env`)

| 기능 | 할 일 |
|---|---|
| 로그인 | `WEB_AUTH_API=TRUE` |
| 회원가입 | 위에 더해 `SIGNUP_USER_CD=USR010`. 관리자 등급을 적으면 가입이 닫힌다 |
| 아이디·비밀번호 찾기 | 로그인에 더해 `MAIL_*`, `APP_URL`, `tbl_password_reset` 표, 가입 항목에 이메일. 하나라도 없으면 링크가 숨고 404 다. 계정이 있는지는 화면에 알려 주지 않는다. 재설정 화면의 주소(토큰이 들어 있다)는 웹 서버 접근 로그에 남는다 |
| 회원 글쓰기·댓글·첨부 | 관리자 게시판 화면에서 게시판마다 정한다. 첨부는 비공개 폴더 `application/uploads/` 에 쓸 수 있어야 한다. 글쓴이 이름이 공개된다 |
| 장바구니 | 로그인과 상품·장바구니 표 |
| 주문 | `WEB_ORDER=TRUE` 와 주문 표. 아래 cron 도 넣는다. **결제는 아직 없어** "결제 대기" 주문만 만들어진다 |

주문의 만료(잡아 둔 재고를 되돌린다). 배송비·만료 시간은 `.env.example` 의 `ORDER_*` 를 본다.

```
*/5 * * * * cd /프로젝트/경로 && CI_ENV=production php index.php module/cli order_expire
```

CLI 와 웹 PHP 의 `date.timezone` 이 같아야 한다. 다르면 그 차이만큼 일찍 또는 늦게 만료된다.

## 5. 올린 뒤 볼 것

1. 관리자: 로그인, 게시판 목록과 저장, 첨부가 있는 글 저장.
2. 로그아웃한 채 `/`, `/robots.txt`, `/sitemap.xml` 을 연다. 공개하지 않은 것이 보이면 안 된다.
3. 켠 기능마다: 가입 → 로그인 → 비밀번호 찾기 메일의 링크 → 글쓰기 → 주문.
4. 그 밖의 운영 확인은 [new-project.md](new-project.md) 의 "운영 배포 확인 목록".
