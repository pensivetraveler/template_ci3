# 게시판 (보기)

템플릿의 실제 게시판으로 채운 보기다. [_entity.md](_entity.md) 를 복사해 적은 것이고, 표시 자리의 표는 `doc_sync` 가 만들었다. 게시판의 설정을 바꾸면 다시 만든다(`DocSyncCliTest` 가 견준다).

- 무엇: 글을 담는 게시판. 운영자가 게시판마다 누가 읽고 쓰는지 정한다. 공지는 누구나, 자료실은 회원만 보게 하려는 것이다.
- 표: `tbl_board` ([schema.sql](../schema/schema.sql)) · 설정: `config/extra/admin/admin_{route,form,list}_config.php` 의 `boards`, `config/extra/web/resources/{boards,board}.php`

## 1. 화면

관리자

<!-- builder:screens admin/boards -->
| 화면 | 주소 | 제목 | 종류 | 할 수 있는 것 | 여는 사람 |
|---|---|---|---|---|---|
| admin/boards/list | /admin/boards | 게시판 관리 | 목록 + 옆 폼 | 등록·상세·수정·삭제 | 등급별 (운영 화면에서 정함) |
<!-- /builder -->

사용자 페이지

<!-- builder:screens web/board -->
| 화면 | 주소 | 제목 | 종류 | 할 수 있는 것 | 여는 사람 |
|---|---|---|---|---|---|
| web/board/index | /board | 게시판 | 블록 |  | 누구나 |
| web/board/article | /board/article | 게시글 | 블록 |  | 누구나 |
| web/board/file | /board/file |  | 전용 화면 |  | 누구나 |
| web/board/write | /board/write | 글쓰기 | 전용 화면 |  | 로그인한 회원 |
| web/board/modify | /board/modify | 글 수정 | 전용 화면 |  | 로그인한 회원 |
<!-- /builder -->

`web/board` 의 "누구나"는 화면을 열 수 있다는 뜻이다. 게시판이 닫혀 있으면 그 주소는 404 다(3장, 5장).

## 2. 칸

<!-- builder:fields admin/boards -->
| 칸 | 이름 | 종류 | 필수 | 규칙 | 선택지 | 기본값 | 나오는 곳 |
|---|---|---|---|---|---|---|---|
| board_id | 게시판 | hidden/identifier | 수정 |  |  |  | 폼(숨김) |
| board_name | 게시판 명 | text | ○ | 100자까지 |  |  | 폼·상세·목록 |
| board_cd | 게시판 구분 | select/select2 | ○ |  | DB Model_Sys_Code (big_cd = BRD, use_yn = Y) |  | 폼·상세·목록 |
| attach_max | 첨부 최대 개수 | number |  | is_natural |  |  | 폼·상세·목록 |
| read_access | 사용자 페이지 읽기 | select/selectpicker |  |  | none 닫힘, public 누구나, member 로그인한 회원 | none | 폼·상세·목록 |
| write_access | 사용자 페이지 쓰기 | select/selectpicker |  |  | none 닫힘, member 로그인한 회원 | none | 폼·상세·목록 |
| comment_access | 사용자 페이지 댓글 | select/selectpicker |  |  | none 보이지 않음, read 보이기만, member 로그인한 회원이 쓰기 | none | 폼·상세·목록 |
| created_dt | 등록일자 |  |  |  |  |  | 목록 |
<!-- /builder -->

- `attach_max`: 글 하나에 붙이는 파일의 수. 비우면 관리자는 제한이 없고 회원은 10개까지다.
- `write_access`·`comment_access` 는 서로 따로다. 글쓰기를 닫은 공지에도 댓글은 받을 수 있다.

## 3. 사용자 페이지에 여는 것

이름만 연다. 구분·첨부 한도는 방문자에게 쓸모가 없다.

<!-- builder:public boards -->
| 항목 | 내용 |
|---|---|
| 나가는 칸 | board_id, board_name |
| 읽는 사람 | Model_Board 의 read_access 값대로: public 누구나, member 로그인한 회원, 그 밖은 닫힘 |
| 정렬 | board_id asc |
| 한 쪽의 줄 수 | 20 |
<!-- /builder -->

## 4. 상태

없음. 열고 닫는 것은 `read_access` 하나로 하고 어느 값에서 어느 값으로든 바꿀 수 있다.

## 5. 업무 규칙

| 규칙 | 어기면 | 코드 | 시험 |
|---|---|---|---|
| 새 게시판은 닫힌 채로 만들어진다. 비워 보낸 접근 값도 닫힘으로 저장한다 | – | `api/Boards::closeEmptyAccess`, 표의 기본값 | `BoardPageTest::testAdminSetsAccess` |
| 닫힌 게시판과 그 글·첨부는 없는 것과 같다. 회원 게시판을 비로그인으로 열어도 같다 | 404 | `web/Board`, `Public_reader` | `BoardPageTest::testEverythingClosedIsTheSame404` |
| 읽기가 닫힌 게시판에는 쓰기를 열어도 쓸 수 없다 | 404 | `Member_article::getWritableBoard` | `BoardWriteTest::testClosedBoardsAreTheSame404` |
| 글이 남아 있는 게시판은 지우지 않는다. 지운 글은 세지 않는다 | 409 | `api/Boards::beforeDelete` | 없음 |
| 구분은 사용 중인 시스템 코드 BRD 에서만 고른다 | 400 | `api/Boards::checkBoardCode` | 없음 |

## 6. 저장·삭제의 뒷일

- 게시판을 열면 이미 쓴 글도 공유여부(`open_yn`)가 `Y` 면 첨부까지 모두 보인다. 관리자 폼의 칸 아래에 안내가 있다.
- `tbl_board` 에는 `del_yn` 이 없어 지우면 행이 없어진다.

## 7. 권한과 데이터 범위

등급별 메뉴 권한은 템플릿이 정하지 않는다. 메뉴 권한 화면에서 준다. 데이터 범위는 없다(메뉴 권한이 있으면 모든 게시판을 본다).

## 8. 바깥 연동

없음.

## 9. 정하지 않은 것

없음.
