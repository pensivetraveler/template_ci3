-- 가입 승인 (빌더-107): 회원 표에 approve_yn, 환경값 SYS_USER_APPROVE_YN(기본 N = 사용 안 함).
-- 코드를 올리기 전에 실행한다. 새 코드는 회원을 저장할 때 approve_yn 을 쓰므로 칸이 없으면 가입·관리자 등록이 실패한다.
-- 칸 기본값이 Y 라 이미 있던 회원은 모두 승인된 것이 되고, 승인을 켜도 로그인이 막히지 않는다.
-- 다시 실행해도 된다. IF NOT EXISTS 는 MariaDB 문법이다. MySQL 이면 확인 쿼리로 칸이 없는 것을 보고 IF NOT EXISTS 를 빼고 실행한다.
--
-- 프로젝트 확인: tbl_user 에 approve_yn 이 이미 있으면 칸은 바뀌지 않는다. 옛 코드가 N 으로 넣은 회원이 있으면
-- 승인을 켜는 순간 로그인이 막히므로, 켜기 전에 한 번만 아래를 실행한다 (승인을 쓰기 시작한 뒤에는 대기 회원까지 승인되므로 실행하지 않는다).
--   UPDATE tbl_user SET approve_yn = 'Y' WHERE approve_yn IS NULL OR approve_yn <> 'Y';
--
-- 되돌리기: DELETE FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN'; ALTER TABLE tbl_user DROP COLUMN approve_yn;

-- 확인
SHOW COLUMNS FROM tbl_user LIKE 'approve_yn';

ALTER TABLE tbl_user ADD COLUMN IF NOT EXISTS approve_yn enum('Y','N') NOT NULL DEFAULT 'Y' COMMENT '가입 승인여부 (환경값 SYS_USER_APPROVE_YN 이 Y 일 때 N 이면 로그인 불가)' AFTER withdraw_dt;

INSERT IGNORE INTO tbl_sys_cfg (cmb_cfg, big_cfg, sml_cfg, cfg_name, cfg_type, cfg_options, cfg_val, cfg_desc, created_dt, created_id)
VALUES ('SYS_USER_APPROVE_YN', 'SYS_USER', 'APPROVE_YN', '가입 승인 사용', 'dropdown', 'N|사용 안 함\nY|사용', 'N', '사용이면 새로 가입한 회원은 시스템 관리자나 관리자가 승인해야 로그인할 수 있습니다. 이미 있던 회원과 관리자가 만든 계정은 승인된 것으로 봅니다. 사용 안 함으로 바꾸면 승인 대기 회원도 로그인할 수 있습니다.', NOW(), 0);

-- 확인: 이미 있던 회원은 모두 Y, 환경값은 N
SELECT approve_yn, COUNT(*) FROM tbl_user GROUP BY approve_yn;
SELECT cmb_cfg, cfg_type, cfg_options, cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN';
