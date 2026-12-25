# 프로젝트 시험

CodeIgniter 본체 시험(`tests/phpunit.xml`)과 별개로, 이 프로젝트 코드를 검사한다.

## 처음 한 번

```bash
COMPOSER_VENDOR_DIR=.dev-vendor composer install --no-scripts
```

시험 도구는 `.dev-vendor`에 따로 둔다. `vendor`는 운영과 같게 `composer install --no-dev --no-scripts`로 설치한다.

## 실행

로컬 Docker(`docker/`)가 떠 있어야 한다.

```bash
scripts/test.sh                                   # 개발 모드와 운영 모드 둘 다
scripts/test.sh development                       # 개발 모드만
scripts/test.sh production --testsuite integration
scripts/test.sh development --filter testCompanyCrud
```

## 하는 일

- 두 환경을 동시에 돌린다. 결과는 개발 모드, 운영 모드 순서로 끝난 뒤에 나온다.
- 환경마다(N = 1·2) 컨테이너 안에 코드 복사본 `/tmp/template_test_N` 과 `template_test_N` DB(`docs/schema/schema.sql`, `seed.sql`)를 새로 만들고 끝나면 지운다. 캐시·로그·업로드도 복사본에 쌓이므로 작업 트리의 파일, 개발 DB, `.env.docker` 는 건드리지 않는다. 시작한 뒤에 고친 코드는 다음 실행에 반영된다.
- 시험 서버(`tests/app/router.php`)는 컨테이너 안 `127.0.0.1:8081`·`8082`, 메일 시험용 수신기는 2526·2527 포트, 커밋 실패를 만드는 DB 중계기(`db_proxy.php`, `CommitFailureTest` 가 띄움)는 그보다 10 큰 포트다. 시험에서는 `ApiClient::base()`·`getenv('TEST_MAIL_PORT')` 로 읽는다.
- 운영 모드는 `CI_ENV=production` 으로 돈다 (`SetEnv` 대신 router 가 정하므로 HTTPS 도 켜진 것으로 처리).

## 시험 추가

- `tests/app/unit/`: CI 없이 도는 함수.
- `tests/app/integration/`: `ApiTestCase` 를 상속해 HTTP 로 확인한다. `makeUser()`, `login()`, `systemAdmin()`, `grant()` 를 쓴다.
- 요청별 환경 변수는 `$client->request(..., $env)` 로 넘긴다 (`['SIGNUP_USER_CD' => 'USR003']`).
- `tests/js/`: 화면 스크립트의 함수만 꺼내 Node 로 확인한다. `npm run test:js` 로 따로 돌린다(`scripts/test.sh` 에는 들어 있지 않다).
- 브라우저 동작(JS)은 검사하지 못한다. 화면 버그는 따로 확인한다.
- 마이그레이션으로 DB 를 바꾸면 `schema.sql` 도 같이 고쳐야 시험에 반영된다.
