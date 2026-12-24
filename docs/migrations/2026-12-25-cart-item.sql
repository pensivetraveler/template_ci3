-- 회원 장바구니 표(빌더-243): tbl_cart_item. 회원과 옵션마다 한 줄이고 번호와 수량만 담는다.
-- 상품 표(2026-12-25-product-tables.sql)도 있어야 열린다. 두 파일의 실행 순서는 상관없다. 새 표를 더할 뿐이라 코드보다 먼저 실행해도 옛 코드는 그대로 돈다.
-- 장바구니를 쓰지 않는 프로젝트는 실행하지 않아도 된다. 표가 없으면 /cart 는 404 이고 상품 상세에 담기가 나오지 않는다.
-- 다시 실행해도 된다. 이미 있으면 건너뛴다(IF NOT EXISTS). 같은 이름의 표를 쓰던 프로젝트는 확인 쿼리로 구조를 먼저 본다.
--
-- 되돌리기(옛 코드로 되돌린 뒤에. 담은 것이 모두 사라진다): DROP TABLE tbl_cart_item;

-- 확인
SHOW TABLES LIKE 'tbl_cart_item';

CREATE TABLE IF NOT EXISTS `tbl_cart_item` (
  `cart_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT '회원 (tbl_user.user_id)',
  `variant_id` bigint(20) unsigned NOT NULL COMMENT '옵션 (tbl_product_variant.variant_id). 가격과 이름은 저장하지 않고 볼 때마다 읽는다',
  `quantity` smallint(5) unsigned NOT NULL COMMENT '수량',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  PRIMARY KEY (`cart_item_id`),
  UNIQUE KEY `uk_cart_item_variant` (`user_id`,`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 확인: 1줄
SHOW TABLES LIKE 'tbl_cart_item';
