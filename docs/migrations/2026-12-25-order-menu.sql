-- 관리자 "주문 관리"(orders) 메뉴(빌더-252). 메뉴가 이미 저장된(tbl_menu 에 행이 있는) 프로젝트만 실행한다.
-- 새로 설치하는 프로젝트는 첫 관리자 화면이 설정(config/extra/admin/resources/orders.php 의 nav)에서 넣으므로 실행하지 않는다. 비어 있으면 아무것도 넣지 않는다.
-- 코드를 올린 **뒤에** 실행한다. 먼저 넣으면 없는 화면으로 가는 메뉴가 보인다.
-- 메뉴 관리의 "설정에서 빠진 메뉴 가져오기"를 눌러도 같다. 둘 다 해도 한 줄이다. 다시 실행해도 된다.
-- 실행한 뒤 application/cache/menu_done 을 지우고(메뉴 캐시), 주문을 다룰 등급에 메뉴 권한을 준다. 읽기(R)는 목록·상세, 수정(U)은 상태 바꾸기다. 주기 전에는 시스템 관리자만 본다.
--
-- 되돌리기: DELETE a FROM tbl_menu_auth a JOIN tbl_menu m ON m.menu_id = a.menu_id WHERE m.class = 'orders'; DELETE FROM tbl_menu WHERE class = 'orders';

INSERT INTO tbl_menu (parent_id, code, title, icon, class, method, attr, depth, srt, params, auth_params, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth)
SELECT 0, CONCAT('M', LPAD(m.srt + 1, 2, '0'), '0000'), 'Orders Management', 'ri-file-list-3-line', 'orders', 'index',
       'a:3:{s:9:"className";a:0:{}s:6:"target";s:5:"_self";s:4:"href";s:0:"";}', 1, m.srt + 1, 'a:1:{s:6:"layout";s:9:"side-menu";}', 'a:0:{}', 0, 1, 1, 0, 1, '011000'
FROM (SELECT MAX(srt) AS srt FROM tbl_menu WHERE depth = 1) m
WHERE m.srt IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM (SELECT menu_id FROM tbl_menu WHERE class = 'orders') t);

-- 확인: 1줄
SELECT menu_id, title, class, method, srt, base_auth FROM tbl_menu WHERE class = 'orders';
