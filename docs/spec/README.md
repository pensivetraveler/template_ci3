# 개발 문서 (IA · PRD · SDD)

설정이 말할 수 있는 것(메뉴·화면·칸·공개 데이터)은 **설정에만** 적고, 문서의 표는 명령이 만든다. 사람은 까닭과 설정이 못 말하는 것만 적는다. 정한 까닭은 [v7-docs-and-languages.md](../builder/v7-docs-and-languages.md) 2장.

| 파일 | 무엇 | 쓰는 법 |
|---|---|---|
| [prd.md](prd.md) | 문제·목표·요구 `R1…` | 프로젝트에 하나. 이 파일을 그대로 채운다 |
| [ia.md](ia.md) | 사용자 종류, 메뉴, 화면 | 프로젝트에 하나. 이 파일을 그대로 채운다 |
| [_entity.md](_entity.md) | 엔티티 하나의 설계(SDD) 견본 | `{엔티티}.md` 로 복사해 채운다. 업무 규칙이 있는 엔티티만 만든다 |
| [boards.md](boards.md) | 템플릿의 게시판으로 채운 보기 | 읽고 따라 한다. 게시판을 쓰지 않는 프로젝트는 지운다 |

`> 적을 것:` 으로 시작하는 줄은 안내다. 채운 뒤 지운다. 적을 것이 없는 장은 "없음"이라고 적는다.

## 순서

1. 사용자와 이야기해 `prd.md` 의 요구와 `ia.md` 의 "아직 설정이 없는 화면"을 적는다.
2. `_entity.md` 를 복사하고 `{…}` 를 바꾼 뒤 **규칙만** 적는다. 표 자리는 비워 둔다.
3. `resource_create {플랫폼} {클래스}` 로 설정과 컨트롤러를 만든다([resources.md](../builder/resources.md) 16장). 시스템 관리자에게만 열린다. 설정을 손으로 쓰면(`config/extra/{플랫폼}/resources/{클래스}.php`) `nav` 는 아직 적지 않는다 — 컨트롤러가 없다는 warning 은 이 단계에서는 정상이고, 그 화면은 만들 때까지 404 다. `resource_check {플랫폼}` 이 error 0 인지 본다.
4. `doc_sync` 로 표를 채운다. `web/…` 자리가 있으면 사용자 페이지를 만든 뒤에 채운다. 자리 하나가 틀리면 그 문서는 하나도 채우지 않는다. 사람은 **만들어진 표를 읽고** 확인한다. 고칠 것은 표가 아니라 설정에서 고치고 다시 채운다.
5. SQL(migration)·모델·API·업무 규칙·시험을 만들고, 메뉴를 연다.

## 표 채우기

```bash
php index.php module/cli doc_sync docs/spec/boards.md          # 무엇이 달라지는지만. 다르면 종료 코드 1
php index.php module/cli doc_sync docs/spec/boards.md apply    # 채운다
```

문서에 아래 두 줄을 적으면 그 사이를 명령이 채운다. **사이에 손으로 적은 글은 지워진다.** 자리 밖은 바뀌지 않는다.

```markdown
<!-- builder:fields admin/boards -->
<!-- /builder -->
```

| 자리 | 표 |
|---|---|
| `builder:menu {플랫폼}` | 메뉴의 차례와 가리키는 화면. web 은 위 메뉴와 바닥글 |
| `builder:screens {플랫폼}` 또는 `{플랫폼}/{클래스}` | 화면, 주소, 할 수 있는 것, 여는 사람 |
| `builder:fields {플랫폼}/{클래스}` | 칸의 이름·종류·필수·규칙·선택지, 나오는 곳 |
| `builder:public {클래스}` | 사용자 페이지에 여는 칸과 조건 |

표를 읽는 법과 할 수 없는 것은 [resources.md](../builder/resources.md) 15장.
