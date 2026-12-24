# 템플릿 개발: 상위 세션과 이슈별 하위 세션

template_ci3 개발은 **상위 세션 "안녕 빌더 프로젝트"**가 통합·형상 관리를 맡고, 이슈마다 **하위 세션**이 개발한다(2026-11-13 사용자 결정).
- 하위 세션은 자기 브랜치에만 커밋한다.
- 상위 세션만 v3 에 합치고 push 한다.

## 1. 역할

| | 상위 세션 ("안녕 빌더 프로젝트") | 하위 세션 (이슈 하나) |
|---|---|---|
| 작업 위치 | 원래 체크아웃 `~/Programming/Projects/template_ci3` (v3) | 작업 트리 `.claude/worktrees/<이슈>` (브랜치 `issue/<이슈>`) |
| 하는 일 | 요청 접수·이슈 나누기, 하위 브랜치 검토·합치기, 시험, push, 요청 세션 회신, 대시보드, 감사 단계 | 이슈 하나 구현, lint·시험, 자기 브랜치에 커밋, 상위 세션에 통합 요청 |
| 하지 않는 일 | — | v3·main 에 커밋·merge·push, 원래 체크아웃 수정, 다른 이슈 브랜치 수정, 요청한 세션에 최종 회신(커밋 해시는 합친 뒤 정해짐) |

다른 세션의 `[요청]` 은 지금처럼 상위 세션이 받는다. 상위 세션은 요청마다 둘 중 하나로 정한다.
- 작은 것은 직접 처리한다.
- 나머지는 이슈로 나눠, 사용자가 만든 하위 세션에 맡긴다.

v4 브랜치가 있다(2026-12-04, v3.1 태그에서, [template-audit.md](template-audit.md) 1-1). 상위 세션은 이슈마다 대상 브랜치를 정해 하위 세션에 알린다.
- **v3**: 결함·보안 수정. 파생 프로젝트가 받는다.
- **v4**: 컴포넌트화 개발([builder/componentization-review.md](builder/componentization-review.md) 7-1).
- **v5**(2026-12-24, v4.0 태그 뒤 v4 에서): 사용자 페이지 개발([builder/v5-web-pages.md](builder/v5-web-pages.md)). v4 는 이때부터 수정만 받는다.
- **v6**(2026-12-24, v5 태그 전에 v5 에서 — 편집기의 첫 부분은 쇼핑·결제를 쓰지 않는다): 시각 빌더 개발([builder/v6-visual-builder.md](builder/v6-visual-builder.md)). v5 의 변경을 계속 가져온다.
- **v7**(2026-12-25, v6 태그 전에 v6 에서 — v6 의 감사 범위를 늘리지 않고 시작한다): 개발 문서 양식과 다른 언어([builder/v7-docs-and-languages.md](builder/v7-docs-and-languages.md)). v6 의 변경을 계속 가져온다.
- 작업 트리는 `scripts/worktree-setup.sh 빌더-N v5` 처럼 대상 브랜치를 둘째 인자로 준다(없으면 v3).
- 상위 세션의 v4 합치기·v3 → v4 merge 는 4장 "v4 통합".

## 2. 이슈 이름

- 이슈 번호는 대시보드 항목 번호를 쓴다: `template-ci3-N` → 이슈 `빌더-N`.
- 하위 세션 이름은 `#빌더-N <요약>`, 작업 트리는 `.claude/worktrees/빌더-N`, 브랜치는 `issue/빌더-N`.

## 3. 하위 세션 절차

1. **작업 트리 만들기**: 원래 체크아웃에서 `scripts/worktree-setup.sh 빌더-N [v3|v4|v5|v6|v7]`을 실행한다(대상 브랜치는 상위 세션이 정한다, 기본 v3).
   - 대상 브랜치 최신에서 브랜치를 만들고 의존 파일을 잇는다.
   - 이미 만든 작업 트리 안에서는 인자 없이 실행한다.
   - 그 뒤 모든 명령은 작업 트리 안에서 한다.
2. **구현**: 요청으로 거슬러 올라가는 줄만 바꾼다. 결함 수정에는 회귀 시험을 넣고, 수정을 되돌리면 그 시험이 실패하는 것까지 본다.
3. **확인**: `npm run lint`, `npm run test:js`, `scripts/test.sh all`.
   - 전체 시험은 2분쯤 걸린다(두 환경 동시). 여러 작업 트리의 시험은 차례로 돈다. 기다림 메시지가 나오면 그대로 둔다.
   - 브라우저 확인: localhost:8080 은 원래 체크아웃만 보여 주므로 작업 트리에서 `scripts/preview.sh` 를 실행해 http://127.0.0.1:8090/admin 으로 본다(5장). 로그인한 화면은 `/preview-login` 으로 들어가 본다. 그래도 못 본 것은 통합 요청에 "브라우저 확인 필요"로 적는다.
4. **커밋**: 자기 브랜치에, 파일을 하나씩 지정해서(`git add <파일>`) 커밋한다. 커밋 메시지 끝에 요청 번호(`bizsoft 요청 #bizsoft-N` 등)와 Co-Authored-By 줄을 적는다.
5. **통합 요청**: 상위 세션에 아래 양식으로 보낸다. 상위 세션이 합칠 때까지 브랜치를 그대로 둔다(고칠 것이 있으면 상위 세션이 알린다).

```
[통합 요청 #빌더-N] <한 줄 요약>
- 브랜치: issue/빌더-N (커밋 <해시> …, v3 또는 v4 <기준 커밋> 기준)
- 바꾼 것: <파일·이유>
- 확인: lint / test.sh all 결과, 되돌려 실패를 본 시험
- 확인 못 한 것: <브라우저·운영 등>
- 회신할 곳: <요청한 세션 이름과 요청 번호, 없으면 없음>
```

stash 는 작업 트리끼리 같이 쓰므로 맨 `git stash`/`git stash pop`을 쓰지 않는다. 잠깐 치울 때는 임시 커밋을 쓴다.

## 4. 상위 세션 절차 (통합)

1. **검토**: `git log v3..issue/빌더-N`, `git diff v3...issue/빌더-N`. 요청과 상관없는 변경, 빠진 시험, 템플릿 원칙(설정 키 지우지 않기 등)을 본다. 고칠 것이 있으면 하위 세션에 돌려보낸다.
2. **기준 맞추기**: v3 가 그 사이 앞서 갔으면 하위 세션의 작업 트리에서 `git -C .claude/worktrees/빌더-N rebase v3` 를 실행한다(충돌은 하위 세션에 맡겨도 된다).
3. **합치기**: 원래 체크아웃에서 `git merge --ff-only issue/빌더-N` 한다. 이력은 일자로 유지한다.
4. **시험**: `npm run lint`, `npm run test:js`, `scripts/test.sh all`. 필요하면 브라우저로 확인한다.
5. **push**: `git push origin v3`.
6. **회신**:
   - 하위 세션에 합친 커밋을 알린다.
   - 요청한 세션에 `[회신 #…]`(합친 커밋, 받는 쪽 할 일, 확인 못 한 것)을 보낸다.
   - 대시보드 항목을 닫는다.
7. **정리**: 하위 세션이 끝났다고 하면 `git worktree remove .claude/worktrees/빌더-N` 과 `git branch -d issue/빌더-N` 을 한다.

### v4 통합

원래 체크아웃은 v3 에 둔다(시험 컨테이너가 이 체크아웃을 마운트한다). v4 는 상위 세션 전용 작업 트리 `.claude/worktrees/v4` 에서 합친다.
1. **v4 이슈 합치기**: 검토(`git log v4..issue/빌더-N`), 기준 맞추기(`git -C .claude/worktrees/빌더-N rebase v4`), v4 작업 트리 `.claude/worktrees/v4` 에서 `git merge --ff-only issue/빌더-N`(그 작업 트리가 v4 를 체크아웃하고 있어 `git fetch . issue/빌더-N:v4` 는 거부된다), 하위 세션 작업 트리에서 `npm run lint`·`scripts/test.sh all`(합친 커밋과 같다), `git push origin v4`.
2. **v3 → v4 merge**: v3 에 수정을 합치고 push 한 뒤 v4 에도 가져간다. 충돌이 날 수 있으므로 상위 세션 전용 작업 트리 `.claude/worktrees/v4`(브랜치 v4, 없으면 `git worktree add .claude/worktrees/v4 v4` 뒤 `scripts/worktree-setup.sh`)에서 `git merge v3` → lint·시험 → `git push origin v4`. 한 방향만(v4 → v3 merge 금지).
3. **감사 단계**: v4 는 태그 `v4.N`([template-audit.md](template-audit.md) 1-1).
4. **v5**: 같은 방식으로 작업 트리 `.claude/worktrees/v5` 에서 합친다. 수정은 v3 → v4 → v5 → v6 순서로 merge 해 가져간다(거꾸로는 금지). 태그는 `v5.N`.
5. **v6**: 같은 방식으로 작업 트리 `.claude/worktrees/v6` 에서 합친다. v5 에 합칠 때마다 `git merge v5` 로 가져온다.
6. **v7**: 같은 방식으로 작업 트리 `.claude/worktrees/v7` 에서 합친다. v6 에 합칠 때마다 `git merge v6` 로 가져온다.

## 5. 작업 트리와 시험 서버

- 컨테이너(`template-ci3-web-1`)는 원래 체크아웃을 `/var/www/html` 로 마운트한다. 작업 트리는 그 아래 `.claude/worktrees/<이슈>` 로 보인다. 그래서 작업 트리는 반드시 원래 체크아웃의 `.claude/worktrees/` 아래에 만든다.
- `scripts/test.sh` 는 실행한 작업 트리의 코드로 시험한다(코드를 컨테이너 안에 복사해 개발·운영 환경을 동시에 돌린다, [tests/app/README.md](../tests/app/README.md)). 작업 트리끼리는 잠금(`/tmp/template_ci3_test.lock`)으로 한 번에 하나만 돈다.
- `scripts/preview.sh`(v4 에 있음)는 실행한 작업 트리를 http://127.0.0.1:8090/admin 에 띄운다. 개발 DB 와 업로드 파일의 복사본을 써서 저장·삭제해 봐도 개발 자료는 그대로다. 로그인 계정은 개발 DB 와 같고, http://127.0.0.1:8090/preview-login 을 열면 비밀번호 없이 시스템 관리자로 들어간다(미리보기 컨테이너에만 있는 주소, `scripts/preview-login.php`). 이 주소는 주소창에 직접 열 때만 동작하고 다른 사이트에서 넘어오면 404 다. 메일·문자·S3·결제 등 바깥 서비스 값은 비워 둔다. 다시 실행하면 복사부터 새로 한다. 8090 을 다른 세션이 쓰고 있으면 내리지 말고 `PREVIEW_PORT=8091 scripts/preview.sh up`(8091~8099)으로 따로 띄우고, 내릴 때도 같은 값을 준다. 같은 브라우저에서 두 포트를 함께 열면 쿠키를 같이 써서 서로 로그아웃된다. 끝나면 `scripts/preview.sh down`. 시각 빌더를 볼 때는 `scripts/preview.sh up --editor`(주소 `/admin/pageEditor`, [v6-visual-builder.md](builder/v6-visual-builder.md) 9장 V3).
- `scripts/worktree-setup.sh` 는 커밋하지 않는 `vendor`·`.dev-vendor`·`node_modules`·`.env.development` 를 원래 체크아웃에 상대 경로 링크로 잇는다. 호스트와 컨테이너 양쪽에서 같은 곳을 가리킨다. 의존성을 바꾸는 이슈(composer·npm)는 상위 세션과 먼저 정한다.
