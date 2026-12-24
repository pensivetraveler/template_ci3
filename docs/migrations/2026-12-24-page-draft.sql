-- 시각 빌더의 화면 초안 표 tbl_page_draft (빌더-213, docs/builder/v6-visual-builder.md 3-4). 화면 하나에 행 하나.
-- docs/schema/schema.sql 과 같은 구조. 다시 실행해도 된다(이미 있으면 건너뛴다). 다른 표와 자료는 바꾸지 않는다.
-- .env 의 PAGE_EDITOR 를 켜기 전에 실행한다. 켜지 않는 프로젝트는 표가 없어도 화면과 API 가 그대로 동작한다.
--
-- 되돌리기: .env 의 PAGE_EDITOR 를 비운 뒤 DROP TABLE IF EXISTS tbl_page_draft; (저장한 초안이 지워진다. 파일에 적용한 화면은 그대로다)

-- 확인
SHOW TABLES LIKE 'tbl_page_draft';

CREATE TABLE IF NOT EXISTS `tbl_page_draft` (
  `draft_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `platform` varchar(20) NOT NULL COMMENT '화면이 속한 플랫폼 (web)',
  `class` varchar(64) NOT NULL COMMENT 'route_config 의 클래스',
  `method` varchar(64) NOT NULL COMMENT 'route_config 의 메서드',
  `doc` mediumtext NOT NULL COMMENT '초안 JSON (seo, sections, widgets, versions)',
  `base_hash` char(64) NOT NULL COMMENT '편집을 시작할 때 파일 값의 해시 (Page_draft hash)',
  `row_version` int(10) unsigned NOT NULL DEFAULT 1 COMMENT '저장할 때마다 1 증가. 다르면 저장하지 않음',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`draft_id`),
  UNIQUE KEY `uk_page_draft_screen` (`platform`,`class`,`method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 확인: 표가 있고 uk_page_draft_screen 이 platform, class, method 세 칸
SHOW INDEX FROM `tbl_page_draft`;
