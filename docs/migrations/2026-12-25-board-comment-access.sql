-- 게시판의 사용자 페이지 댓글 (빌더-235): tbl_board 에 comment_access(댓글을 보이나, 누가 쓰나).
-- 2026-12-24-board-access.sql 다음에, 코드를 올리기 전에 실행한다. 새 코드는 글 화면과 관리자 게시판 화면에서 이 칸을 읽으므로 칸이 없으면 두 화면이 실패한다.
-- 먼저 실행해도 옛 코드는 그대로 돈다(기본값이 있는 칸을 더할 뿐이다).
-- 기본값이 none 이라 이미 열려 있는 게시판에도 댓글이 나오지 않는다. 관리자 화면에서 쓴 댓글이 업그레이드만으로 공개되지 않게 하려는 것이다.
-- 다시 실행해도 된다(이미 정한 값은 그대로). IF NOT EXISTS 는 MariaDB 문법이다. MySQL 이면 확인 쿼리로 칸이 없는 것을 보고 IF NOT EXISTS 를 빼고 실행한다.
--
-- 되돌리기(옛 코드로 되돌린 뒤에): ALTER TABLE tbl_board DROP COLUMN comment_access;

-- 확인
SHOW COLUMNS FROM tbl_board LIKE '%\_access';

ALTER TABLE tbl_board
  ADD COLUMN IF NOT EXISTS `comment_access` enum('none','read','member') NOT NULL DEFAULT 'none' COMMENT '사용자 페이지 댓글 (none 보이지 않음, read 보이기만, member 로그인한 회원이 씀)' AFTER `write_access`;

-- 확인: 처음 실행했으면 모두 none
SELECT comment_access, COUNT(*) FROM tbl_board GROUP BY comment_access;
