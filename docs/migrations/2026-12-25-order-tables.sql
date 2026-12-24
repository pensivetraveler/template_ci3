-- 주문 표 3개(빌더-248, 252): tbl_order(주문과 배송지), tbl_order_item(주문한 상품. 이름과 가격은 주문할 때의 값),
-- tbl_order_log(상태를 바꾼 기록). 셋이 다 있어야 주문이 열린다. 기록 없이 상태가 바뀌는 일이 없게 한 파일로 둔다.
-- 코드를 올리기 전에 실행한다. 새 표를 더할 뿐이라 먼저 실행해도 옛 코드는 그대로 돈다.
-- 상품 표(product-tables)와 장바구니 표(cart-item)도 있어야 주문이 열린다. 세 파일의 실행 순서는 상관없다.
-- 표가 있어도 .env 의 WEB_ORDER 를 켜기 전에는 주문 화면과 API 가 404 다. 주문을 받지 않는 프로젝트는 실행하지 않아도 된다.
-- 다시 실행해도 된다. 이미 있으면 건너뛴다(IF NOT EXISTS). 같은 이름의 표를 쓰던 프로젝트는 확인 쿼리로 구조를 먼저 본다.
--
-- 되돌리기(옛 코드로 되돌린 뒤에. 주문 기록이 모두 사라진다): DROP TABLE tbl_order_log, tbl_order_item, tbl_order;

-- 확인
SHOW TABLES LIKE 'tbl_order%';

CREATE TABLE IF NOT EXISTS `tbl_order` (
  `order_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment. 회원에게 보이지 않는다',
  `order_no` varchar(30) NOT NULL COMMENT '밖에 보이는 주문 번호 (날짜 6자리-짐작할 수 없는 12자리)',
  `request_key` char(32) NOT NULL COMMENT '주문서를 열 때마다 새로 만든 값. 같은 주문서로 두 번 주문되지 않게 한다',
  `user_id` bigint(20) unsigned DEFAULT NULL COMMENT '회원 (tbl_user.user_id). NULL 은 비회원 주문 자리',
  `status` varchar(20) NOT NULL COMMENT '상태. 이름과 허용된 이동은 libraries/Shop_order.php',
  `item_amount` bigint(20) unsigned NOT NULL COMMENT '상품 합계 (원)',
  `shipping_fee` int(10) unsigned NOT NULL COMMENT '배송비 (원)',
  `total_amount` bigint(20) unsigned NOT NULL COMMENT '총액 (원, 상품 합계 + 배송비)',
  `receiver_name` varchar(50) NOT NULL COMMENT '받는 사람',
  `receiver_tel` varchar(20) NOT NULL COMMENT '받는 사람 전화 (숫자만)',
  `zipcode` char(5) NOT NULL COMMENT '우편번호',
  `address` varchar(200) NOT NULL COMMENT '주소',
  `address_detail` varchar(100) NOT NULL DEFAULT '' COMMENT '상세 주소',
  `order_memo` varchar(200) NOT NULL DEFAULT '' COMMENT '배송 요청 사항',
  `expires_dt` datetime NOT NULL COMMENT '이때까지 결제하지 않으면 만료',
  `status_dt` datetime NOT NULL COMMENT '지금 상태가 된 일시',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '주문일시',
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  UNIQUE KEY `uk_order_request_key` (`request_key`),
  KEY `idx_order_user` (`user_id`,`status`),
  KEY `idx_order_expires` (`status`,`expires_dt`),
  KEY `idx_order_receiver` (`receiver_name`),
  KEY `idx_order_created` (`created_dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_order_item` (
  `order_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `order_id` bigint(20) unsigned NOT NULL COMMENT '주문 (tbl_order.order_id)',
  `product_id` bigint(20) unsigned NOT NULL COMMENT '상품 (tbl_product.product_id)',
  `variant_id` bigint(20) unsigned NOT NULL COMMENT '옵션 (tbl_product_variant.variant_id)',
  `product_name` varchar(200) NOT NULL COMMENT '주문할 때의 상품명',
  `option_name` varchar(100) NOT NULL DEFAULT '' COMMENT '주문할 때의 옵션 이름',
  `sku` varchar(50) DEFAULT NULL COMMENT '주문할 때의 상품 코드 (내부용)',
  `unit_price` int(10) unsigned NOT NULL COMMENT '주문할 때의 단가 (원)',
  `quantity` smallint(5) unsigned NOT NULL COMMENT '수량',
  `amount` bigint(20) unsigned NOT NULL COMMENT '금액 (원, 단가 x 수량)',
  `stock_taken_yn` enum('Y','N') NOT NULL COMMENT '재고에서 뺐는지. Y 인 줄만 취소·만료 때 되돌린다',
  PRIMARY KEY (`order_item_id`),
  KEY `idx_order_item_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_order_log` (
  `order_log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `order_id` bigint(20) unsigned NOT NULL COMMENT '주문 (tbl_order.order_id)',
  `from_status` varchar(20) NOT NULL COMMENT '바꾸기 전 상태',
  `to_status` varchar(20) NOT NULL COMMENT '바꾼 상태',
  `actor` varchar(10) NOT NULL COMMENT '바꾼 쪽: member, admin, system (libraries/Shop_order.php 의 BY_*)',
  `user_id` bigint(20) unsigned DEFAULT NULL COMMENT '바꾼 사람 (tbl_user.user_id). system 이면 NULL',
  `created_dt` datetime NOT NULL COMMENT '바꾼 일시',
  PRIMARY KEY (`order_log_id`),
  KEY `idx_order_log_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 확인: 3줄
SHOW TABLES LIKE 'tbl_order%';
