-- 상품 표 3개(빌더-237): tbl_product(상품), tbl_product_variant(옵션 조합 = 팔리는 단위, 재고), tbl_product_image(추가 이미지).
-- 코드를 올리기 전에 실행한다. 새 표를 더할 뿐이라 먼저 실행해도 옛 코드는 그대로 돈다.
-- 상품을 쓰지 않는 프로젝트는 실행하지 않아도 된다. 표가 없으면 관리자 상품 화면만 자료를 읽지 못한다. 메뉴를 빼는 법은 docs/builder/v5-web-pages.md 의 W17.
-- 다시 실행해도 된다. 이미 있는 표는 건너뛰므로(IF NOT EXISTS) 같은 이름의 표를 쓰던 프로젝트는 확인 쿼리로 구조를 먼저 본다.
-- 메뉴는 SQL 로 넣지 않는다. 코드를 올린 뒤 메뉴 관리의 "설정에서 빠진 메뉴 가져오기"를 누르고 메뉴 권한을 준다.
--
-- 되돌리기(옛 코드로 되돌린 뒤에. 상품 자료가 모두 사라진다): DROP TABLE tbl_product_image, tbl_product_variant, tbl_product;

-- 확인
SHOW TABLES LIKE 'tbl_product%';

CREATE TABLE IF NOT EXISTS `tbl_product` (
  `product_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `category_id` bigint(20) unsigned DEFAULT NULL COMMENT '분류 (tbl_category.category_id)',
  `product_name` varchar(200) NOT NULL COMMENT '상품명',
  `content` longtext DEFAULT NULL COMMENT '상품 설명 (정화한 HTML)',
  `price` int(10) unsigned NOT NULL COMMENT '판매 가격 (원, 부가세 포함)',
  `cost_price` int(10) unsigned DEFAULT NULL COMMENT '원가 (원, 내부용)',
  `thumbnail` bigint(20) unsigned DEFAULT NULL COMMENT '대표 이미지 (tbl_file.file_id)',
  `thumbnail_alt` varchar(255) DEFAULT NULL COMMENT '대표 이미지 대체 글',
  `sale_status` enum('ready','sale','stop') NOT NULL DEFAULT 'ready' COMMENT '판매 상태 (ready 준비 중, sale 판매 중, stop 판매 중지)',
  `memo` text DEFAULT NULL COMMENT '관리 메모 (내부용)',
  `del_yn` enum('Y','N') NOT NULL DEFAULT 'N' COMMENT '삭제여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`product_id`),
  KEY `idx_product_status` (`del_yn`,`sale_status`,`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_product_variant` (
  `variant_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `product_id` bigint(20) unsigned NOT NULL COMMENT '상품 (tbl_product.product_id)',
  `option_name` varchar(100) NOT NULL DEFAULT '' COMMENT '옵션 조합 이름 (예: 빨강 / L, 옵션 없는 상품은 빈 값)',
  `sku` varchar(50) DEFAULT NULL COMMENT '상품 코드 (지운 옵션의 코드도 다시 쓰지 않음)',
  `price_add` int(11) NOT NULL DEFAULT 0 COMMENT '가격 차이 (원, 판매 가격에 더함)',
  `stock_yn` enum('Y','N') NOT NULL DEFAULT 'Y' COMMENT '재고 관리 (N 이면 수량을 세지 않음)',
  `stock_qty` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '재고 수량',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0 COMMENT '순서',
  `del_yn` enum('Y','N') NOT NULL DEFAULT 'N' COMMENT '삭제여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`variant_id`),
  UNIQUE KEY `uk_product_variant_sku` (`sku`),
  KEY `idx_product_variant_product` (`product_id`,`del_yn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_product_image` (
  `product_id` bigint(20) unsigned NOT NULL COMMENT '상품 (tbl_product.product_id)',
  `file_id` bigint(20) unsigned NOT NULL COMMENT '추가 이미지 (tbl_file.file_id)',
  `alt_text` varchar(255) DEFAULT NULL COMMENT '대체 글',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0 COMMENT '순서',
  PRIMARY KEY (`product_id`,`file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 확인: 3줄
SHOW TABLES LIKE 'tbl_product%';
