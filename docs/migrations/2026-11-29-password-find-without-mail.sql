-- 메일 설정이 없을 때 비밀번호 재설정 토큰을 응답으로 주지 않게 바뀐 동작(2026-11-29)에 맞춰 환경값 설명만 고친다. 값은 그대로.
-- 다시 실행해도 된다.

UPDATE tbl_sys_cfg SET cfg_desc = '비밀번호 표시는 일부를 가려 보여 주며 복호화할 수 있는 저장 방식에서만 고를 수 있습니다. 재설정은 메일 설정이 있으면 링크를 메일로 보냅니다. 메일 설정이 없으면 비밀번호 표시로 대신하고, 회원 표에 아이디 말고 고유 칸(이메일 등)이 없으면 비밀번호 찾기를 닫습니다. 정하지 않으면 비밀번호 표시 또는 문의 안내입니다.' WHERE cmb_cfg = 'SYS_USER_PASSWORD_FIND_MODE';

-- 확인
SELECT cmb_cfg, cfg_val, cfg_desc FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_PASSWORD_FIND_MODE';
