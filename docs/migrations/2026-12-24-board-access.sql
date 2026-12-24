-- 게시판의 사용자 페이지 접근 (빌더-222): tbl_board 에 read_access(누가 읽나), write_access(누가 쓰나).
-- 코드를 올리기 전에 실행한다. 새 코드는 게시판을 조회할 때 두 칸을 읽으므로 칸이 없으면 관리자 게시판 화면과 첨부가 있는 게시글 저장이 실패한다.
-- 먼저 실행해도 옛 코드는 그대로 돈다(기본값이 있는 칸을 더할 뿐이다).
-- 기본값이 none 이라 이미 있던 게시판과 글은 사용자 페이지에 열리지 않는다. 관리자가 게시판마다 바꿔야 열린다.
-- 다시 실행해도 된다(이미 정한 값은 그대로). IF NOT EXISTS 는 MariaDB 문법이다. MySQL 이면 확인 쿼리로 칸이 없는 것을 보고 IF NOT EXISTS 를 빼고 실행한다.
--
-- 되돌리기(옛 코드로 되돌린 뒤에): ALTER TABLE tbl_board DROP COLUMN read_access, DROP COLUMN write_access;

-- 확인
SHOW COLUMNS FROM tbl_board LIKE '%\_access';

ALTER TABLE tbl_board
  ADD COLUMN IF NOT EXISTS `read_access` enum('none','public','member') NOT NULL DEFAULT 'none' COMMENT '사용자 페이지 읽기 (none 닫힘, public 누구나, member 로그인한 회원)' AFTER `attach_max`,
  ADD COLUMN IF NOT EXISTS `write_access` enum('none','member') NOT NULL DEFAULT 'none' COMMENT '사용자 페이지 쓰기 (none 닫힘, member 로그인한 회원)' AFTER `read_access`;

-- 확인: 처음 실행했으면 모두 none
SELECT read_access, write_access, COUNT(*) FROM tbl_board GROUP BY read_access, write_access;
