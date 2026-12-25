-- 시각 빌더에서 고객사가 게시한 값의 표 tbl_page_publish (빌더-290, docs/builder/v6-visual-builder.md 3-4). 더하기만 하고, 화면마다 마지막 행이 지금 값이다.
-- docs/schema/schema.sql 과 같은 구조. 다시 실행해도 된다(이미 있으면 건너뛴다). 다른 표와 자료는 바꾸지 않는다.
-- 고객사 단계(.env 의 PAGE_EDITOR=publish)를 켜기 전에 실행한다. 초안 표(2026-12-24-page-draft.sql)도 있어야 한다. 켜지 않는 프로젝트는 표가 없어도 그대로 동작한다.
-- 편집 권한을 등급에 나누어 주려면 코드를 올린 뒤 2026-12-25-page-editor-menu.sql 도 실행한다.
--
-- 되돌리기: .env 의 PAGE_EDITOR 를 비우면 방문자 화면이 파일 값으로 돌아간다(행은 남아 다시 켜면 게시한 값이 나온다).
--           표까지 없애려면 그 뒤에 DROP TABLE IF EXISTS tbl_page_publish; (게시한 값과 이력이 모두 지워진다. 먼저 백업한다)

-- 확인
SHOW TABLES LIKE 'tbl_page_publish';

CREATE TABLE IF NOT EXISTS `tbl_page_publish` (
  `publish_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `platform` varchar(20) NOT NULL COMMENT '화면이 속한 플랫폼 (web)',
  `class` varchar(64) NOT NULL COMMENT 'route_config 의 클래스',
  `method` varchar(64) NOT NULL COMMENT 'route_config 의 메서드',
  `doc` mediumtext DEFAULT NULL COMMENT '덮어쓴 값 JSON (widgets, versions). NULL 이면 파일 그대로',
  `memo` varchar(255) DEFAULT NULL COMMENT '게시할 때 적은 메모',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  PRIMARY KEY (`publish_id`),
  KEY `idx_page_publish_screen` (`platform`,`class`,`method`,`publish_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 확인: 표가 있고 idx_page_publish_screen 이 platform, class, method, publish_id 네 칸
SHOW INDEX FROM `tbl_page_publish`;
