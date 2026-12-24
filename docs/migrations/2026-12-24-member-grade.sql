-- 회원 등급 USR010 (빌더-201): 사용자 페이지에서 가입하는 회원. 새 DB 는 docs/schema/seed.sql 에 들어 있다.
-- 표 구조와 이미 있는 회원의 등급은 바꾸지 않는다. 다시 실행해도 된다(같은 코드가 있으면 건너뛴다).
--
-- 프로젝트 확인: USR010 을 다른 뜻으로 쓰고 있으면 그 행이 그대로 남는다. 그때는 비어 있는 다른 코드를 회원 등급으로 넣고 .env SIGNUP_USER_CD 에 그 코드를 적는다.
-- 관리자 화면에 들어갈 수 있는 등급(admin_base_config 의 allowedUserCds)에는 넣지 않는다.
-- 이 코드만으로 가입이 열리지는 않는다: .env 의 WEB_AUTH_API=TRUE, SIGNUP_USER_CD=USR010 을 함께 정한다.
--
-- 되돌리기(이 등급의 회원이 없을 때만): DELETE FROM tbl_sys_code WHERE cmb_cd = 'USR010' AND NOT EXISTS (SELECT 1 FROM tbl_user WHERE user_cd = 'USR010');

-- 확인
SELECT cmb_cd, cd_name, use_yn FROM tbl_sys_code WHERE big_cd = 'USR' ORDER BY cmb_cd;

INSERT IGNORE INTO `tbl_sys_code` (`cmb_cd`, `big_cd`, `sml_cd`, `cd_name`, `cd_val`, `cd_desc`, `cd_nick`, `cd_srt`, `use_yn`, `created_dt`) VALUES
('USR010', 'USR', '010', '회원', NULL, '사용자 페이지에서 가입한 회원. 관리자 화면에는 들어갈 수 없음', NULL, 10, 'Y', NOW());

-- 확인: USR010 의 이름이 '회원'
SELECT cmb_cd, cd_name, use_yn FROM tbl_sys_code WHERE cmb_cd = 'USR010';
