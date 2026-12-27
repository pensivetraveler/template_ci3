# 템플릿 감사 단계

template_ci3 는 수정할 때마다가 아니라 **정해진 단계에서** 외부 감사(ai-collab ② 감사 채널)를 받는다(2026-11-09 사용자 결정). 이 문서가 그 단계를 정한다. ai-collab `ai-collab-structure.md` §8 "빌더 경로" 2단계가 이 문서를 가리킨다.

## 1. 단계 = 태그 `v3.N`

- 한 단계는 **감사를 통과한 커밋에 붙인 태그** `v3.N` 이다. 첫 단계는 `v3.0`(템플릿 전체), 그 뒤는 `v3.1`, `v3.2` … (앞 태그 이후의 변경).
- 태그는 감사가 끝난 뒤(재감사 종료 기준을 채운 뒤) 그 마지막 커밋에 단다. 감사 전에는 태그를 달지 않는다 — 태그가 있으면 통과한 단계다.
- 파생 프로젝트의 **기반 커밋이 감사를 통과한 단계 안**이라는 것은 기반 커밋이 어떤 `v3.N` 태그 커밋이거나, 그 태그 뒤에 문서(`docs/`, `README.md`)만 바뀐 커밋이라는 뜻이다. 태그 뒤 코드 변경을 받은 프로젝트는 그 변경에 기대는 부분을 설계 공격에서 줄이지 않는다.

### 1-1. 브랜치와 버전 (2026-12-03 사용자 결정)

- 버전 로드맵(추정, 순서만): v3.0 지금 템플릿 → v4.0 관리자 페이지 컴포넌트화 → v5.0 사용자 페이지 → v6.0 시각 빌더 → v7.0 PMS 문서 양식·다른 언어 → v8.0 PMS 에서 시각 빌더로 페이지 개발. 자세히는 [builder/componentization-review.md](builder/componentization-review.md) 0장.
- `v3` 는 v3.0 감사 태그 뒤 **유지 브랜치**가 된다: 결함·보안 수정만 넣는다(새 기능·구조 변경은 넣지 않음). 수정은 감사 단계 `v3.N` 으로 이어진다.
- v4.0 은 새 `v4` 브랜치로 시작한다 — 2026-12-04 **v3.1 태그**(당시 최신 감사 태그)에서 만들었다(사용자 결정, 컴포넌트화 방향 B+ 확정). v3 의 수정은 v4 로 merge 해 가져간다(v3 → v4 한 방향, [session-workflow.md](session-workflow.md) 4장 "v4 통합").
- 기존 파생 프로젝트(bizsoft·koreadesk·histable-erp)는 v3 에 남는다.
- 새 프로젝트는 v4 가 생긴 뒤에도 **v3** 에서 시작한다(가장 최근 `v3.N` 태그, [new-project.md](new-project.md) 1).
- v4 의 감사 단계는 태그 `v4.N` 이다(`v4.0` 이 첫 단계). 기준·종료 기준은 v3 와 같다(2~4장).

## 2. 언제 감사하나

아래 중 하나가 되면 "안녕 빌더 프로젝트" 세션이 다음 단계 감사를 시작한다.

| 계기 | 이유 |
|---|---|
| 새 빌더 프로젝트를 만들기 전, 마지막 태그 뒤에 코드 변경이 있을 때 | 새 프로젝트가 감사 받은 기반에서 시작하게 |
| 파생 프로젝트가 템플릿 변경을 받아 **운영에 배포하기 전** | 고객 서버로 가는 템플릿 코드는 감사를 거치게 |
| 마지막 태그 뒤 코드 변경이 한 번에 검토할 수 있는 크기에 가까워졌을 때(대략 코드 diff 1,500줄, 라이브러리·생성 파일 제외) | 큰 diff 하나를 감사한 것으로 치지 않는다(ai-collab §4 "검토할 수 있는 크기") |

단계 사이에도 인증·권한·업로드·보안 헤더처럼 위험이 큰 변경은 묻지 않고 감사를 더 받을 수 있다(ai-collab §4 "추가 감사"). 그 감사는 단계를 만들지 않는다 — 다음 태그 감사의 범위에 그대로 들어간다.

## 3. 무엇을 감사하나

- 대상: 앞 태그 이후의 diff(`git diff v3.<N-1>..<후보 커밋>`). 첫 단계 `v3.0`은 템플릿 전체라 한 번에 볼 수 없으므로 아래 영역으로 나눠 따로 감사하고, 모두 끝나면 태그를 단다.
  1. 인증·세션·권한(로그인, 설치 화면, 메뉴 권한, API 인증)
  2. 입력 처리·검증·DB(빌더 API CRUD, Form_validation, 모델)
  3. 파일 업로드·다운로드·저장소(S3, 비공개 파일)
  4. 보안 헤더·CSP·출력(XSS, 뷰)
  5. 빌더 화면 스크립트(`public/assets/builder/js`)
- 종류: 의도 불일치 점검(`docs/builder/` 와 다르게 동작하는 곳) + 보안 검토. 템플릿은 인증·권한·입력 처리를 담고 모든 파생 프로젝트로 퍼지므로 **위험이 큰 대상**으로 보고 Astra 와 Fable 둘 다 쓴다.
- 재감사·종료 기준, 남은 지적 처리는 ai-collab §4 를 그대로 따른다.

## 4. 기록과 알림

- 감사마다 아래 표에 한 줄을 적는다. 남은 high 는 `해결`·`차단`·`위험 수용`(사용자 결정) 중 실제 상태로 적는다.
- 태그를 달면 ai-collab("Collab 기능 보강")에 `[안내]`로 알린다: 태그, 커밋, 범위, 남은 high 상태. ai-collab 은 `docs/projects.md` 와 빌더 프로젝트 2단계 판단에 쓴다.
- 새 프로젝트는 가장 최근 태그에서 시작하는 것을 기본으로 한다(`docs/new-project.md` 1).

| 태그 | 커밋 | 범위 | 감사(종류·감사자) | 남은 high | 날짜 |
|---|---|---|---|---|---|
| `v3.0` | 태그가 붙은 커밋(`git rev-list -n1 v3.0`) | 템플릿 전체(감사 시작 cddd975 기준, 영역 1~5 + 사용자 결정 4건 + 빌더-9 수정) | 의도 불일치+보안, 위험 대상, Codex(codex-subscription)+Fable 병행, 영역별 재감사 종료 기준 충족 | 0 (모두 해결) | 2026-12-03 |
| `v3.1` | 태그가 붙은 커밋(`git rev-list -n1 v3.1`) | v3.0 뒤 수정(1fc09ec → 태그): 옛 주소 검색 CDN 제거, Model_Child 소유 FK 삭제, .env 읽기 실패 503·ALLOWED_IPS, 웹 루트 차단(.htaccess·nginx 예시), 운영 첫 관리자 `scripts/create-admin.php` | 의도 불일치+보안, 위험 대상, Codex(codex-subscription)+Fable 병행, 1차+재감사 1회. 재감사에서 둘 다 새 high 없음 → 종료 | 0 (모두 해결) | 2026-12-03 |
| `v3.2` | 태그가 붙은 커밋(`git rev-list -n1 v3.2`) | v3.1 뒤 유지 수정(ac772b9 → 태그): 그룹 리피터 select2 클래스·행 추가 초기화, asset 빈 파일 자동 생성 중단, cleave-version placeholder·year_month 에셋, worktree-setup.sh 대상 브랜치 | 의도 불일치+보안, 위험 대상, **Codex(codex-subscription) 만** — 병행 Fable 이 한도(12-10 까지)로 빠짐, 사용자 결정 2026-12-08. 1차+재감사 2회, 2회차에 새 high·medium 없음 → 종료 | 0 (모두 해결) | 2026-12-08 |
| `v3.3` | 태그가 붙은 커밋(`git rev-list -n1 v3.3`) | v3.2 뒤 유지 수정(8c54eb6 → 태그): 리피터 폼 초기화·select2-repeater·다중 select 값·기본값 되돌리기, 개발 환경 쿠키 Secure(https 일 때만), CI 프로파일러 onclick → nonce, 샘플 설정 group_attributes.key, test.sh 정리 | 의도 불일치+보안, 위험 대상, Codex(codex-subscription)+Fable 병행 1차. 둘 다 high·medium 0 → 종료 | 0 | 2026-12-10 |
| `v3.4` | 태그가 붙은 커밋(`git rev-list -n1 v3.4`) | v3.3 뒤 유지 수정(8907bbb → 태그, 커밋 약 30개): 열린 세션의 등급·탈퇴 반영, 가입·재설정·Origin, 댓글·메뉴·내려받기 권한, 저장 실패를 성공으로 답하던 것, 반복 묶음·min·max·빈칸 검사, 메뉴 이름 XSS 와 폼 속성 이스케이프, deleteRepeater | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1차, 재감사 3회(Codex). 3회차 지적 0 → 종료 | 0 (재감사에서 나온 1건 해결) | 2026-12-25 |
| `v3.5` | 태그가 붙은 커밋(`git rev-list -n1 v3.5`) | v3.4 뒤 유지 수정(46fe4fe → 태그): 댓글 권한, 비밀번호 유형 환경값 가리기, 폼 결함, 오류 안내 글, 그리고 감사에서 찾은 비밀번호 해시 노출 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1차·재감사 1회차, 재감사 2회차(Codex). 2회차 지적 0 → 종료 | 0 (1차 2건·재감사 1건 해결) | 2026-12-28 |
| `v4.0` | 태그가 붙은 커밋(`git rev-list -n1 v4.0`) | v4 첫 단계(8907bbb `v3.3` → 태그): 관리자 화면 컴포넌트화 0~8단계(정의 파일·블록·fragment·모달·데이터 API·대시보드), 가입 승인, v3 유지 수정 합침 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행, 3영역 1차+재감사 3회. 1차 high 1(가입 승인 API 가 회원 단건을 줌), 재감사 2회차 high 1(메뉴 캐시를 쓰지 않을 때 시스템 관리자 화면 블록) 모두 해결. 3회차에 둘 다 새 high·medium 없음 → 종료. 그 뒤 브라우저 확인에서 나온 화면 수정 3건(04c60d4)은 Codex 만 확인, 지적 없음 | 0 (모두 해결) | 2026-12-24 |
| `v4.1` | 태그가 붙은 커밋(`git rev-list -n1 v4.1`) | `v4.0` 뒤 v3.4·v3.5 유지 수정 합침(비밀번호 해시·환경값 노출, 댓글 권한, 로그의 비밀값, 폼 결함). 새 기능 없음 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1회(v4.1~v8.1 함께). Codex 지적 0, Fable high·medium 0·low 2 → 종료 | 0 | 2026-12-28 |
| `v5.0` | 태그가 붙은 커밋(`git rev-list -n1 v5.0`) | v5 첫 단계(dce88fd `v4.0` → 태그): 사용자 페이지(`web`)의 화면·블록·SEO, 회원 가입·로그인·찾기, 게시판·댓글·첨부, 상품·장바구니·주문(결제 전까지), 리소스 JSON 내보내기, v3.4 까지의 유지 수정. **결제·환불은 없다**(v5.1, 사용자 결정 2026-12-25) | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 3영역 1차+재감사 2회, 그 뒤 차이(b9bd1ce → 74a29b9)는 Codex 1회 지적 0 → 종료 | 0 (1차의 1건 해결) | 2026-12-25 |
| `v5.0` | 태그가 붙은 커밋(`git rev-list -n1 v5.0`) | v5 첫 단계(dce88fd `v4.0` → 태그): 사용자 페이지(`web`)의 화면·블록·SEO, 회원 가입·로그인·찾기, 게시판·댓글·첨부, 상품·장바구니·주문(결제 전까지), 리소스 JSON 내보내기, v3.4 까지의 유지 수정. **결제·환불은 없다**(v5.2, 사용자 결정 2026-12-25) | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 3영역 1차+재감사 2회, 그 뒤 차이(b9bd1ce → 74a29b9)는 Codex 1회 지적 0 → 종료 | 0 (1차의 1건 해결) | 2026-12-25 |
| `v5.1` | 태그가 붙은 커밋(`git rev-list -n1 v5.1`) | `v5.0` 뒤 v3.5 유지 수정 합침(비밀번호 해시·환경값 노출, 댓글 권한, 로그의 비밀값, 폼 결함). 새 기능 없음 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1회(v4.1~v8.1 함께). Codex 지적 0, Fable high·medium 0·low 2 → 종료 | 0 | 2026-12-28 |
| `v6.0` | 태그가 붙은 커밋(`git rev-list -n1 v6.0`) | v6 첫 단계(ffb15d5 `v5.0` → 태그): 시각 빌더 — 화면·사이트 모양의 초안과 적용 명령, 고객사가 정해진 칸만 고쳐 게시하는 단계(`PAGE_EDITOR=publish`), 이력·되돌리기·원본이 바뀐 값, 이미지, 사용 안내 | 의도 불일치+보안, 위험 대상, 이슈마다 Codex 감사 + 끝에 Codex(codex-third-account)+Fable 병행 전체 감사(Codex 는 3영역) 1차+재감사 1회. 재감사에서 둘 다 새 high 없음 → 종료 | 0 (1차의 2건 해결) | 2026-12-25 |
| `v6.1` | 태그가 붙은 커밋(`git rev-list -n1 v6.1`) | `v6.0` 뒤 v3.5 유지 수정 합침(비밀번호 해시·환경값 노출, 댓글 권한, 로그의 비밀값, 폼 결함). 새 기능 없음 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1회(v4.1~v8.1 함께). Codex 지적 0, Fable high·medium 0·low 2 → 종료 | 0 | 2026-12-28 |
| `v7.0` | 태그가 붙은 커밋(`git rev-list -n1 v7.0`) | v7(258cbfc1 `v6.0` → 태그): 바깥이 쓰는 계약 JSON 과 시험 자료(`contract_export`, `tests/contract`), 문서의 표를 설정에서 채우는 `doc_sync`, JSON 으로 새 리소스를 만드는 `resource_create`, 검사·메뉴 JSON. 모두 개발용 명령이고 웹 요청의 코드는 바뀌지 않는다 | 의도 불일치+보안, Codex(codex-third-account)+Fable 병행 전체 감사(1영역) 1차. 둘 다 high 없음 → 종료 | 0 | 2026-12-25 |
| `v7.1` | 태그가 붙은 커밋(`git rev-list -n1 v7.1`) | `v7.0` 뒤 v3.5 유지 수정 합침(비밀번호 해시·환경값 노출, 댓글 권한, 로그의 비밀값, 폼 결함). 새 기능 없음 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1회(v4.1~v8.1 함께). Codex 지적 0, Fable high·medium 0·low 2 → 종료 | 0 | 2026-12-28 |
| `v8.0` | 태그가 붙은 커밋(`git rev-list -n1 v8.0`) | v8(51d16bae `v7.0` → 태그): 통계 카드·차트의 조건(`where`), 목록의 보일 열(`fields`), 만든 화면의 제목을 메뉴 이름으로, 편집기의 화면 이름, `resource_create` 의 접근 알림 줄이기, 실제로 사이트 하나를 만들어 본 기록([builder/v8-trial.md](builder/v8-trial.md)). PMS 안의 화면과 관리자 화면의 시각 편집은 넣지 않았다 | 의도 불일치+보안, Codex(codex-third-account)+Fable 병행 전체 감사(1영역) 1차. 둘 다 high 없음 → 종료 | 0 | 2026-12-25 |
| `v8.1` | 태그가 붙은 커밋(`git rev-list -n1 v8.1`) | `v8.0` 뒤 v3.5 유지 수정 합침(비밀번호 해시·환경값 노출, 댓글 권한, 로그의 비밀값, 폼 결함). 새 기능 없음 | 의도 불일치+보안, 위험 대상, Codex(codex-third-account)+Fable 병행 1회(v4.1~v8.1 함께). Codex 지적 0, Fable high·medium 0·low 2 → 종료 | 0 | 2026-12-28 |

### v3.0 진행 (영역별, 모두 끝나면 위 표에 태그 줄)

| 영역 | 기준 → 마지막 커밋 | 감사(종류·감사자·회차) | 결과 | 날짜 |
|---|---|---|---|---|
| 1 인증·세션·권한, 2 입력·검증·DB | cddd975 → 4368c93 (수정 15커밋, 1236273..4368c93) | 의도 불일치+보안, Codex(codex-subscription 등)+Fable 병행, 1차+재감사 4회. 4회차에 둘 다 새 high 없음 → 종료 | 아래 "남은 것" | 2026-11-29~30 |
| 3 파일 업로드·다운로드·저장소 | e4f61c2 → (이 기록 커밋) (수정 7f2b682·4008502·8923476·788ee3d·이 커밋) | 의도 불일치+보안, Codex+Fable 병행, 1차+재감사 2회. 2회차에 둘 다 새 high 없음 → 종료 | 아래 "영역 3·4·5 결과" | 2026-11-30 |
| 4 보안 헤더·CSP·출력 | (영역 3 과 함께) | (영역 3 과 함께) | 아래 | 2026-11-30 |
| 5 빌더 화면 스크립트 | (영역 3 과 함께) | (영역 3 과 함께) | 아래 | 2026-11-30 |
| 사용자 결정 4건(영역 1·2 남은 것) | c0fe5ed → a173eee (빌더-94) | 위험 대상, Codex+Fable 병행 1회. 둘 다 high 0 → 종료 | 영역 1·2 결과 마지막 항목 | 2026-12-03 |
| 미검증 확인 중 찾은 결함(CSP 404·주소 검색·편집기) | a173eee → 43939d5 (빌더-9) | 위험 대상, Codex+Fable 병행 1회. Codex 지적 0, Fable high 0·medium 0·low 4 → 종료 | 아래 "빌더-9 결과" | 2026-12-03 |

v8 태그 감사 결과 (2026-12-25, 대시보드 309, 기준 b20c316d):
- high 0. medium 3: 옆 폼을 끈 목록(설정으로 껐거나 등록·수정 권한이 없는 사람)이 list 설정 없이 다른 이름의 폼 설정에서 열을 읽으면 열이 달라짐(둘 다 지적), 숫자 칸의 조건에 `''`·`'abc'` 를 적으면 값이 0 인 행을 셈(둘 다, Fable 은 low), 문서는 내보내기에 고른 열만 나간다고 했으나 엑셀·CSV 는 모든 열 → 앞의 둘은 코드를, 셋째는 문서를 고침.
- Fable low 3 → 고침: 설정이 틀린 카드에 칸 이름과 DB 타입이 적힌 개발자용 글이 보임, 같은 class 에 메뉴가 둘이면 제목에 볼 수 없는 메뉴의 이름이 나올 수 있음, 화면 이름이 `layout`·`noIndex` 면 `!! ACCESS` 에서 빠짐.
- 고친 뒤에는 다시 감사하지 않았다. 시험으로만 보았고 새 시험은 고치기 전 코드에서 실패한다. `public.where` 의 숫자 칸 검사(`resource_check`)는 시험이 없다.
- 확인하지 못한 것: 자체 조인·별칭으로 `getList()` 를 다시 만든 모델에서의 조건, 시험 사이트의 배포와 등급별 권한.

v7 태그 감사 결과 (2026-12-25, 대시보드 278):
- high 0. Codex medium 2: `doc_sync` 의 표가 `option_type` 을 적지 않은 선택지를 비워 둠, 칸의 글이 링크·강조로 읽힘 → 고침.
- Fable low 7(하나는 위와 같음) → 고침: `nav.parent` 와 이름이 같은 화면 메뉴가 앞에 있으면 그 메뉴가 묶음이 됨, 이미 있는 같은 이름의 API 는 닫히지 않는데 `next` 로만 알림(→ `!! ACCESS`), DB 를 못 읽어 저장된 메뉴를 보지 못한 것도 `!! ACCESS`, `resource_check … json` 이 설정 이름까지 가림, `doc_sync` 가 문서의 소유자를 바꿈, `rules.json` 의 기본 mode 가 문서에 없음.
- 고친 뒤에는 다시 감사하지 않았다. 시험으로만 보았고 새 시험은 고치기 전 코드에서 실패한다. 문서의 소유자를 지키는 것은 시험이 없다(root 로 실행해야 보인다).
- 남은 것: 저장된 메뉴는 명령을 부른 곳의 DB 에서만 본다. 운영에 같은 이름의 메뉴가 있는지는 배포 전에 사람이 본다(resources.md 16장). 다른 언어의 실제 구현으로 계약을 돌려 본 적은 없다.

v6 태그 감사 결과 (2026-12-25, 대시보드 304):
- 범위: v5.0 태그 뒤 v6 전체(ffb15d5 → 0c9edbf)를 서버·명령과 설정 파일·편집기 JS 로 나눠 Codex, 같은 범위를 Fable. 재감사는 고친 부분(0c9edbf → 66ae1b4)을 둘 다.
- 1차 high 2(Codex): 적용 명령 둘을 함께 부르면 실패한 쪽의 되돌리기가 다른 쪽의 결과를 지움 → 명령 잠금과 되돌리기 전 내용 비교. 게시 응답을 기다리는 동안 친 글이 사라짐 → 남겨서 다음 초안으로.
- 1차 medium 4: 사이트 초안의 쪽·검색 링크 404, 다시 고치면 원본이 바뀐 알림이 저절로 끝남, 화면 JS 함수 이름의 대소문자를 가리지 않음, 정화된 HTML 을 저장한 답을 잃으면 남의 저장으로 봄 → 모두 고침. low 5 는 고치거나 [upgrade-v6.md](upgrade-v6.md) 에 적음.
- 재감사: Codex medium 1(답을 잃은 고르기의 되돌리기 이력), Fable low 6 → 하나를 빼고 고침. 이 수정(태그 직전 커밋)은 시험으로만 확인했고 다시 감사하지 않았다.
- 보류(low): 게시하는 동안 글을 치면 완료 알림이 곧 지워지고 미리보기가 다음 저장까지 옛 초안을 가리킨다(글은 남는다). 게시 표 없이 `PAGE_EDITOR=publish` 를 켜면 편집자에게 500.
- 확인하지 못한 것: 담당자 등급(USR001) 계정으로 본 화면, Safari·Firefox·실제 휴대폰·화면 낭독기, 실제 S3.

v5 태그 감사 결과 (2026-12-25, 결제 없이 태그함: 사용자 결정, 대시보드 259):
- 범위: v4.0 태그 뒤 v5 전체(dce88fd → b9bd1ce)를 3영역(접근·인증·회원 / 게시판·댓글·블록 / 상품·장바구니·주문)으로. Codex(codex-third-account)+Fable 병행, 1차 + 재감사 2회. 결제(W22·W23)는 없어서 범위 밖이다. 넣은 뒤 다시 감사한다.
- 1차 high 1: 로그인한 회원이 `/admin/api/users/{자기 번호}` 로 현재 비밀번호 없이 비밀번호를 바꿈(Codex high, Fable medium) → 관리자 화면에 못 들어가는 등급의 쓰기를 막음. medium: 메뉴 권한 행이 있으면 회원 등급이 관리자 API 통과, 상품 표가 일부만 있을 때 오류, 운영자가 회원 댓글을 못 지움, 주문 만료가 웹·CLI 의 시간대가 같다고 전제(문서로).
- 재감사 1회차 high 0, medium 2(중첩 목록이 든 관리자 글, `default_platform=admin` 에서 무한 이동) → 고침. 2회차 high 0, 새 결함 없음 → 종료 기준 충족.
- 보류: 자동 로그인 쿠키를 가진 비허용 등급의 무한 이동(medium, v3 부터 있던 코드. 태그 전에 v3 에서 해결, `AutologinGradeTest`), 결제 없이 재고를 오래 잡을 수 있음(문서의 한계), 회원 글에 관리자가 넣은 정렬이 회원 수정 때 사라짐(low), 상품 표를 지운 DB 에서 옛 주문의 취소·만료 오류(low).

v4.1~v8.1 결과 (2026-12-28):
- 범위: 각 `vN.0` 태그 뒤 합친 유지 수정. 병합이 수정을 빠뜨린 곳, v4~v8 에만 있는 코드의 같은 노출, 수정이 그 코드를 깨는 곳을 보았다. 받는 프로젝트가 볼 것은 아래 "v3.4 → v3.5" 와 같다. 이전 `vN.0` 태그에는 비밀번호 해시 노출이 남아 있으므로 `vN.1` 을 쓴다.
- 감사: Codex 지적 0. Fable high·medium 0, low 2. 병합 누락 없음.
- 보류(low):
  - 글 메뉴의 update 만 있고 read 가 없는 등급은 댓글 블록이 보이지만 댓글 API 가 403 이다(`BuilderWebBlockTrait::isBlockAllowed`).
  - v5 부터 글 메뉴의 read 만 있는 관리자 등급이 회원의 댓글을 지울 수 있다(`Comments::canRemoveOthers`). 전에는 글 권한이 없어도 됐다. 그대로 둘지 delete 권한을 볼지는 사용자 결정(대시보드).
- 시험: `scripts/test.sh all` 두 환경 실패 0 — v4 384개, v5 686개, v6 892개, v7 928개, v8 937개.

v3.5 결과 (2026-12-28):
- 범위: v3.4 태그 뒤 수정 전체(`git log v3.4..v3.5`).
- 회차별: 1차 high 2(Fable: 열 이름을 대문자로 보내면 감추는 처리를 비켜 가 비밀번호 유형 환경값이 나옴 — 확인해 보니 회원 비밀번호 해시도 나왔고 v3.4 이전부터 있던 틈. Codex: 환경값 원문이 요청 로그에 남음)·medium 1·low 1 → 0d40437 → 재감사 1회차 1건(실패한 쿼리의 값이 로그 파일에 남음. Codex high, Fable low) → 0928313 → 2회차 지적 0 → 종료.
- 시험: `scripts/test.sh all` 두 환경 247개 실패 0(건너뜀 개발 3·운영 2). 해시·환경값 노출 시험은 수정을 되돌리면 실패하는 것을 확인했다.
- 확인 못 한 것: 환경값 화면의 비밀번호 유형 입력 칸과 상세 화면의 켬·끔 칸은 브라우저로 보지 않았다.

v3.4 → v3.5 로 받는 프로젝트가 볼 것(DB 변경 없음):
- **먼저 옮긴다**: `core/MY_Builder_API.php` 의 `getListSelect()`·`unsetFields()`·`transformList()`·`transformView()`. v3.4 이하에서는 회원 메뉴의 읽기 권한이 있는 관리자가 `GET /admin/api/users?select=PASSWORD` 로 회원 비밀번호 해시를 볼 수 있다. `getListSelect()` 를 재정의했으면 `parent` 를 부르는지 본다. 노출이 의심되면 비밀번호를 다시 정하게 한다.
- 이미 쌓인 기록은 고쳐지지 않는다: `tbl_rest_logs.params` 에 든 `cfg_val` 과, `application/logs` 의 `Query error`·`query failed`·`query :` 줄에 비밀번호 유형 환경값·해시가 있을 수 있다. 백업 뒤 지울지 프로젝트가 정하고, 비밀번호 유형 환경값을 저장한 적이 있으면 그 값을 새로 발급한다.
- 댓글 API 는 글 메뉴(`articles`)의 read 권한을 본다. 댓글을 관리하는 등급에 글 읽기 권한이 있는지 본다. 글 메뉴의 이름이 다르면 `api_method_config.php` 의 `comments` 를 맞춘다.
- 비밀번호 유형 환경값은 화면·응답에 나오지 않고 `cfg_val_set` 만 나온다. 비워 저장하면 그대로 두고, 유형을 바꾸려면 값을 다시 넣는다. `Model_Sys_Cfg.php`·`api/SysCfg.php`·`admin/System.php`·`system_config.php`·`app-page-system-config.js`·언어 파일을 함께 옮긴다.
- 실패한 쿼리는 로그에 값이 `?` 로 남는다(`core/MY_Log.php`).

v3.4 결과 (2026-12-25):
- 범위: v3.3 태그 뒤 유지 수정 전체(`git log v3.3..v3.4`). 커밋 대부분은 그때그때 따로 감사했고, 이번에는 수정끼리 부딪히는 곳과 빠진 자리를 보았다. 빌더-283(b30b857)은 이번이 첫 감사다.
- 회차별: 1차 high 0(Codex medium 1, Fable medium 1·low 2 — medium 은 같은 것: 쿼리가 실패해도 2xx 로 답하며 나머지만 커밋) → 41b45a2 → 재감사 1회차 medium 1(그 수정 때문에 로그인의 선택적인 해시 갱신 실패가 로그인 전체를 500 으로 만듦) → bb82c77 → 2회차 high 1(해시 갱신이 그사이 재설정된 비밀번호를 옛 것으로 덮을 수 있음, 전부터 있던 틈) → 5173e9b → 3회차 지적 0 → 종료. 재감사는 Codex 만 했다.
- 시험: `scripts/test.sh all` 두 환경 231개 실패 0. 감사 지적을 고친 시험은 수정을 되돌리면 실패하는 것을 확인했다.
- 확인 못 한 것: 빌더-283 의 화면(selectpicker 두 번째 변경, 상세 화면의 입력 칸)과 282 의 change_after·샘플 파일 링크는 브라우저로 보지 않았다.

v3.3 → v3.4 로 받는 프로젝트가 볼 것(DB 변경 없음):
- `actions.js`·`main.js`·`app-page-utils.js`·`app-page-form.js`·`app-page-list.js` 는 함께 옮긴다. 메뉴 이름이 HTML 로 실행되던 것이 고쳐졌다.
- 프로젝트가 만든 뷰: `form_input()` 같은 폼 함수에 넣는 `set_admin_form_value()` 는 넷째 인자 `false`, 값을 그대로 출력하는 자리는 지금처럼 둔다. data-* 값의 `"` 가 이제 `'` 로 바뀌지 않는다.
- 쓰기 API 는 쿼리가 하나라도 실패하면 모두 되돌리고 500 이다(사용자 로그·로그아웃의 쿼리도 같다). 조용히 실패하던 쿼리가 있으면 드러난다 — 올리기 전에 로그에서 DB 오류를 본다. 실패해도 되는 저장은 `afterCommit()` 으로 뺀다.
- `finishRequestTransaction()` 을 재정의했으면 bool 을 돌려준다. `destroyUserData()` 의 세션 정리는 커밋한 뒤라, 부르고 나서 4xx 로 답하면 세션이 남는다.
- `deleteRepeater_patch()` 의 기본은 400 이고, 재정의한 것은 이제 화면에서 실제로 불린다. 본문의 줄이 주소의 행에 속하는지 확인한다.
- `/app` 로그인 예시는 `app_login_example` 을 켜지 않으면 404. `SIGNUP_USER_CD` 에 관리자 등급을 적으면 가입이 닫힌다. Origin 은 포트까지 비교하므로 기본 포트가 아닌 주소로 여는 곳은 `APP_URL` 을 맞춘다.
- 앞뒤에 공백이 든 새 비밀번호는 422. 반복 묶음은 일부만 채운 행도 검사하고, 빈 행은 요청 값에 남는다. `min`·`max` 를 서버도 본다.
- `resource_check` 는 없는 플랫폼에 실패로 답한다.

v3.3 결과 (2026-12-10):
- 범위: v3.2 태그 뒤 유지 수정(63db5b3·3928064·eb0f08d·91ea06e·d29bf27·ba9d9cb). 리피터·select 수정은 하위 세션 #빌더-111 이 임시 리피터 칸으로 브라우저 확인(통과).
- 감사: Codex high·medium 0. Fable high·medium 0, low 6.
- 보류(low) → 6건 모두 v3 에서 고침(사용자 결정 2026-12-11, 시험 `SessionCookieTest::testSessionCookieSecureOnNonLocalHost`, JS 는 로그인 화면에서 함수 단위로 확인 — 다중 select ajax 값·unwrap·리피터 초기화 행 수):
  - CI_ENV 없이(기본 development) TLS 종료 프록시 뒤에 배포하고 프록시가 X-Forwarded-Proto 를 넘기지 않으면 세션 쿠키에 Secure 가 빠진다(운영은 production 설정으로 늘 TRUE). 문서 안내 또는 localhost 일 때만 is_https() 로 좁히기.
  - setHeaderSecure(post_controller)의 cookie_secure 는 세션 쿠키에 닿지 않는다 — 실제 기준은 환경별 config.php(전부터 있던 구조). testing 환경은 기본 config.php 의 FALSE.
  - app-page-menu-list.js·app-page-system-code.js·app-page-system-config.js 가 offcanvas 를 닫을 때 화면 전체 리피터 행을 지우는 블록을 다시 돈다(91ea06e 와 같은 원인, 리피터가 둘 이상인 화면에서만).
  - 폼 초기화가 리피터를 1행으로 줄여 manual 의 repeater_count 가 무시된다(회귀 아님).
  - 옵션을 ajax 로 받는 다중 select 는 옵션 도착 뒤 'a,b' 값 비교가 맞지 않아 비워진다(ba9d9cb 와 같은 증상의 다른 경로).
  - addRepeaterItem 의 unwrap 조건(.position-relative)이 넓다 — 템플릿 뷰에는 해당 없음.

v3.2 결과 (2026-12-08):
- 범위: v3.1 태그 뒤 유지 수정(d0f122d·3f53510·734a029·a71fa99, 문서 9376c80).
- 감사자: Codex 만(병행 Fable 한도, 사용자 결정 "Codex 만으로 재감사 후 태그").
- 회차별: 1차 high 0·medium 1(d0f122d 로 리피터 클래스가 바로 붙자 addRepeaterItem 이 화면 전체 select2 를 지우던 경로가 살아남) → ea21825 → 재감사 1회차 high 0·medium 2(다중 select2 리피터 행 추가가 플러그인 검색 input 에서 멈춤, manual 리피터 새 행 selectpicker 미초기화) → db4eb4c → 재감사 2회차 high·medium 0 → 종료.
- 확인 못 한 것: 리피터 행 추가 세 수정은 템플릿에 그룹 리피터를 쓰는 화면이 없어 브라우저로 보지 않았다(소스 추적·구문 검사·Codex 단위 재현만). 파생 프로젝트 화면에서 확인한다.

v3.1 결과 (2026-12-03):
- 범위: v3.0 태그 뒤 수정 5개(6010150·bf94565·7561cf2·64205b1·8d44ae7, 사용자 결정·histable 요청 #histable-1).
- 회차별: 1차 high 0(Codex medium 2: 복합 참조 일부 값으로 자식 삭제 축소, stty 실패 시 비밀번호 표시 / Fable medium 2: Apache 가 .git·vendor·점 파일을 막지 않음, 메인을 가리키는 FK 를 모두 소유로 봄 + low 7) → a9f2f48 → 재감사 1회차 high 0(Codex medium 2: owner 가 복합 PK 일부만 덮음, AI 자식의 이름 다른 단일 FK 를 소유로 봄 / Fable low 6) → 고친 뒤 종료.
- 소유 FK 규칙(`makeChildDeleteIdData`, docs/builder/api-hooks.md 5-7): 메인 PK 를 가리키는 FK 중 `'owner' => true`, 표시가 없으면 AI 자식에서 메인 키와 같은 이름의 FK. 소유 FK 가 메인 PK 를 모두 덮고 값이 다 있어야 FK 로 지우고, 아니면 자식 식별자로.
- 보류(low): 비 AI 자식의 FK 이름이 메인 PK 와 다르면 자식 행이 조용히 남음(`owner` 로 해결), 식별자 폴백에서 자식 identifier 이름이 메인 컬럼과 겹치면 엉뚱한 행(템플릿 관례 `{table}_id` 에서는 생기지 않음), create-admin 의 환경 변수 우선이 mod_php 앱(Dotenv 가 `$_SERVER` 만 봄)과 다를 수 있음(대상 DB 를 출력), 숨김 입력 중 Ctrl-C 때 echo 복구 없음(`stty sane` 안내), 디렉터리·Files 차단은 Apache 설정 읽기와 로컬 Apache 요청으로만 확인(nginx 실측 없음).

빌더-9 결과 (2026-12-03):
- 고친 것: CSP(보고·차단)를 켜면 라우터 404 가 빈 500(CSP 함수를 csp_helper.php 로 분리), 다음 주소 검색 iframe(postcode.map.kakao.com)이 frame-src 에 막힘·CDN t1.kakaocdn.net 이전(2026-12-20 공지), 파일 편집기 이미지 교체가 늘 실패·저장 실패 뒤 성공 알림.
- 보류(low): 스킴 없는 `postcode.map.kakao.com` 이 http 화면에서 http 프레임 허용(운영은 https 전제), script-src `https://t1.kakaocdn.net` 호스트 전체(경로로 좁힐 수 있는지 확인 필요), 편집기 다른 `.then`(이미지 교체·트리·읽기)에 실패 가드 없음(알림 두 번), new-project.md nginx 예시가 `.htaccess` 보다 덜 막음(scripts·logs·graphify-out, md·lock·bak 등). 파생 프로젝트는 `MY_Hooks.php` 와 `common_helper.php`·`csp_helper.php` 를 같이 받아야 404 결함이 고쳐진다.

영역 3·4·5 결과 (2026-11-30):
- 해결한 high: 파일 칸에 본문으로 남의 file_id 를 넣고 deleteFile 로 그 파일 삭제(영역 3, 엑셀 가져오기 경로 포함), form_dropdown·checkbox·radio 선택지 글자 미이스케이프 — DB 이름 저장형 XSS(영역 4), showAlert 가 text 를 HTML 로 넣어 서버 msg DOM XSS(영역 5), 재감사 1회차 \$checkOwner 가 실제 모델(isCreatedId)에서 건너뜀·첨부 삭제/순서 경로 누락.
- 회차별: 1차 high 3(Codex·Fable 모두 같은 3건) → 재감사 1회차 high 2(Codex, 이번에 넣은 작성자 검사의 빈틈) → 2회차 high 0(Codex medium 1: reorder 데이터 범위, Fable low 5) → 종료.
- 함께 고친 것: CSV 수식, 첨부 한도(저장 전·작은 한도), 편집기 js·html 시스템 관리자 전용·create 형식, module beacon 기본 끔, 로그 날짜, 내려받기 이름, tmp_name 응답, 메뉴 미리보기·href 스킴, 보안 헤더 pre_system 전송(API·redirect·alert·오류·라우터 404), CSP frame-ancestors·cspExtra 검사, X-XSS-Protection 0, FormValidation·차트·댓글 이스케이프, 엑셀 정화·중복 저장·열 찾기, data-full-item, 식별자 인코딩, js_string(alert 류), PHPtoJS UTF-8, .env.example CSP_REPORT_ONLY=true, 서버 작성자 검사(\$checkOwner, 기본 꺼짐), bizsoft-1(생성자 전 exit 500).
- 보류(medium 이하): 비공개 파일 downloader 의 행 단위·데이터 범위 확인(canDownloadFile 기본 true — 문서상 재정의 지점, 빠뜨리면 그 화면 읽기 권한자 모두 받음), 파일 교체·행 삭제·업로드 실패 때 남는 파일, nginx·S3/CDN 의 application/uploads 차단(서버 설정), CSP cdnjs 전체·img-src https:·style unsafe-inline, 기본 ENVIRONMENT=development, base_url 의 Host 헤더, data-cell-click 전역 함수 허용 목록, popup iframe sandbox, 부모·자식 모델 파일 칸 업로드 미지원, 편집기 css·json 은 메뉴 권한자도 씀, cspExtra 는 post_controller 에서만.
- 로그인한 실제 화면(알림창·선택지·엑셀 저장·파일 삭제)은 아직 브라우저로 확인하지 않았다(JS 시험 도구 없음, Node 로 함수만 확인).

영역 1·2 결과 (2026-11-30):
- 해결한 high: 중복 확인 API 조건 주입(로그인 없이), 메일 없는 재설정 토큰 응답, 메서드 덮어쓰기·대소문자·형식 접미사·지수 표기 식별자로 권한·noIndexMethod 우회(`/auth/7.json`·`/auth/7e0` 로 남의 비밀번호 변경), 세션·토큰 미결합, 대량 할당, 전체 검색 비밀 칸, options 단건, 권한 표 자기 등급 상향(등록 경로·대소문자 등급 코드 포함), noIndexMethod 컨트롤러의 물려받은 엔드포인트, 등급 코드 소문자.
- 회차별: 1차 high 10여 건(Codex 5, Fable 6, 겹침 있음) → 2차 high 4(권한 표 3·`.json`) → 3차 high 2(`7e0`, 등급 코드 대소문자) → 4차 high 0(medium 2: 문자열 키 공백, 물려받은 엔드포인트·등급 코드 소문자). 2~3차 high 는 모두 "요청 값과 실행·DB 비교 값이 다르다"는 같은 원인의 다른 경로였다 — 4차 수정에서 식별자·등급 코드를 저장값으로 맞추는 쪽으로 묶었다.
- 의도(사용자 2026-11-29, 위험 수용): 회원 목록이 모든 로그인 등급에 열림, login 이 approve_yn 을 보지 않음(v4 는 빌더-107 에서 환경값 `SYS_USER_APPROVE_YN` 을 켰을 때만 봄), CACHING_MENU=false 때 메뉴 연결 API 등급 검사 없음(오픈 베타·운영 전 켬), 메일 없을 때 비밀번호 앞 2자 표시.
- 보류(medium 이하): 그룹 반복 검증 행 생략, 스칼라 칸 배열 값(500), 정규식 사용자 규칙 연쇄, PATCH 고유키(is_unique 없는 칸), 자동 증가 식별자 숫자 검사가 options·목록 쿼리 식별자에도 걸림(화면 사용 확인 필요), 수정 화면 readonly·editable=false 칸(id·email)을 수정 권한자가 API 로 바꿈.
- 사용자 결정 필요였던 네 가지 → 결정·반영 (사용자 2026-12-03, 빌더-94, 시험 `SecurityDecisionTest`):
  - 설치 API: 설치 토큰 대신 **운영에서 막음** — `api/Setup` 은 development 가 아니면(production·testing 등) USR000 이 없어도 403(addSystemUser·addTables 모두), 웹은 설치 화면 대신 503. 운영 DB·USR000 은 개발에서 설치한 DB 를 옮기거나 SQL 로 준비. 개발은 그대로 열림(빈 DB·USR000 없을 때).
  - 토큰 원문 저장: **자동 로그인 키만 해시** — `aul_key` 에 sha256 저장·조회(쿠키는 원문). 배포하면 원문으로 저장된 예전 자동 로그인은 한 번 풀린다. `user_token` 은 원문 유지(수명 12시간, 운영 세션 표에도 세션 ID 가 원문이라 해시 이득이 작음 — 위험 수용).
  - CSRF: **Origin/Referer 검사** — 로그인 세션이 있는 /api 의 GET·HEAD·OPTIONS 외 요청은 Origin(없으면 Referer) 호스트가 요청 Host·APP_URL·CORS_ALLOWED_ORIGINS 중 하나가 아니면 403(`Origin: null` 포함). 둘 다 없는 요청·세션 없는 요청은 보지 않는다. 세션 쿠키 SameSite=Lax 는 그대로. CSRF 토큰은 넣지 않음.
  - 계정 열거: **로그인 응답 통일 + 중복 확인 횟수 제한** — 없는 계정·비밀번호 틀림 모두 `LOGIN_FAILED`(4048, "아이디 또는 비밀번호를 확인해주세요."), 없는 계정도 비밀번호 검증 한 번(시간 차 줄임), 탈퇴 안내(4032)는 비밀번호가 맞은 뒤에만. dupCheck·idCheck·emailCheck 는 IP 별 60초 30회. 남은 경로(위험 수용): 중복 확인 API 자체(가입에 필요), findId·findPassword 의 USER_NOT_EXIST(횟수 제한 있음).
  - 감사(위험 대상, 1회차): Codex high 0(medium 2), Fable high 0(medium 1·low 5) → 반영: 설치 차단을 'development 만 열림'으로 뒤집음(testing·빈 CI_ENV 이름에서 열린 채 남던 것), 없는 계정 더미 검증을 실행 중인 PHP 의 기본 비용 password_hash 로(8.4+ 비용 12 와 시간 차), `menuList/generateMenuCode` GET→POST(GET 은 Origin 검사 밖 — 개발 모드 CSRF), .env.example APP_URL 에 프록시 안내. 보류(medium 이하): 해시 모드에서 예전 암호화 비밀번호가 남은 계정·빈 비밀번호 계정의 응답 시간 차, Origin 비교가 scheme 을 보지 않음(같은 호스트의 http 출처), 중복 확인 횟수가 엔드포인트별(IP 당 합계 90/60초), 프록시가 Host 를 바꾸고 APP_URL 이 비면 세션 저장 요청 403(설정 안내로 대신).
