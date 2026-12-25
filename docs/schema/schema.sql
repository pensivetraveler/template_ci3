-- template_ci3 DB 구조 (데이터 없음). 빈 DB에 그대로 실행하면 된다. dbprefix tbl_, utf8mb4.
-- 출처: bizsoft-mig 개발 DB(MariaDB 10.4.34) 2026-10-28 구조 덤프에서 템플릿 표만 골라 AUTO_INCREMENT 값·bizsoft 전용 컬럼(tbl_partner.company_ids)을 뺐다.
-- tbl_user_session 은 production 의 DB 세션(sess_driver=database), tbl_user_refresh_token 은 app/Common.php(앱 로그인, 아직 쓰는 화면 없음)용. bizsoft 에는 접두어 없는 user_refresh_token 으로 있지만 코드는 dbprefix 가 붙은 이름으로 넣는다.
-- 기본 행은 seed.sql. 시스템 관리자(USR000)는 설치 화면(Setup addSystemUser)에서 만든다.
-- 규칙: DB 구조를 바꾸면 이 파일과 docs/migrations/<날짜>-<주제>.sql 을 같이 고친다 (docs/schema/README.md).
-- 게시판 표(board·article·article_attachment·article_read·comment)는 playtalktalk 구조와 템플릿 모델·API 를 맞춰 2026-10-29 설계.
-- 아직 없는 표(모델은 있음, 기준 DB에 없음): reply, message, language_code, sys_version, sys_version_current, uuid_token
-- 문장 안에 세미콜론을 쓰지 않는다 (설치 화면 addTables 가 ; 로 나눠 실행)

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `tbl_user` (
  `user_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_cd` char(6) NOT NULL COMMENT '사용자구분 코드 (tbl_sys_code.big_cd = USR)',
  `user_api_key` char(32) DEFAULT NULL COMMENT 'API용 사용자 식별키',
  `id` varchar(20) NOT NULL COMMENT '아이디',
  `password` varchar(1000) NOT NULL COMMENT '비밀번호 (복호화 가능해야함)',
  `name` varchar(30) NOT NULL COMMENT '이름',
  `birth` date DEFAULT NULL COMMENT '생년월일',
  `gender` char(1) DEFAULT NULL COMMENT '성별',
  `email` varchar(100) DEFAULT NULL COMMENT '이메일',
  `tel` varchar(20) DEFAULT NULL COMMENT '휴대전화',
  `zipcode` char(5) DEFAULT NULL COMMENT '우편번호',
  `addr1` varchar(300) DEFAULT NULL COMMENT '주소1',
  `addr2` varchar(300) DEFAULT NULL COMMENT '주소2',
  `addr3` varchar(300) DEFAULT NULL COMMENT '주소3',
  `withdraw_yn` enum('Y','N') DEFAULT 'N' COMMENT '탈퇴여부',
  `withdraw_dt` date DEFAULT NULL COMMENT '탈퇴일시 (Y-m-d)',
  `approve_yn` enum('Y','N') NOT NULL DEFAULT 'Y' COMMENT '가입 승인여부 (환경값 SYS_USER_APPROVE_YN 이 Y 일 때 N 이면 로그인 불가)',
  `memo` text DEFAULT NULL COMMENT '비고',
  `del_yn` enum('Y','N') NOT NULL DEFAULT 'N' COMMENT '삭제여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  `active_id` varchar(20) GENERATED ALWAYS AS (if(`del_yn` = 'N',`id`,NULL)) VIRTUAL COMMENT '삭제되지 않은 행의 아이디 (중복 방지용)',
  `active_email` varchar(100) GENERATED ALWAYS AS (if(`del_yn` = 'N' and `email` <> '',`email`,NULL)) VIRTUAL COMMENT '삭제되지 않은 행의 이메일 (중복 방지용)',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uk_user_active_id` (`active_id`),
  UNIQUE KEY `uk_user_active_email` (`active_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_administrator` (
  `administrator_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT 'User Key (tbl_user.user_id)',
  PRIMARY KEY (`administrator_id`,`user_id`),
  KEY `FK_tbl_user_TO_tbl_administrator_1` (`user_id`),
  CONSTRAINT `FK_tbl_user_TO_tbl_administrator_1` FOREIGN KEY (`user_id`) REFERENCES `tbl_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_partner` (
  `partner_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT 'User Key (tbl_user.user_id)',
  `company_ids` varchar(255) DEFAULT NULL COMMENT '소속 업체 (쉼표로 구분한 tbl_company.company_id)',
  PRIMARY KEY (`partner_id`,`user_id`),
  KEY `FK_tbl_user_TO_tbl_partner_1` (`user_id`),
  CONSTRAINT `FK_tbl_user_TO_tbl_partner_1` FOREIGN KEY (`user_id`) REFERENCES `tbl_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_company` (
  `company_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `company_name` varchar(255) NOT NULL COMMENT '회사명',
  `company_cd` char(6) NOT NULL COMMENT '회사 구분',
  `company_code` char(6) DEFAULT NULL COMMENT '회사고유코드',
  `company_bizno` varchar(10) DEFAULT NULL COMMENT '사업자등록번호',
  `company_ceo` varchar(30) DEFAULT NULL COMMENT '대표자명',
  `company_zipcode` char(5) DEFAULT NULL COMMENT '우편번호',
  `company_addr1` varchar(300) DEFAULT NULL COMMENT '주소1',
  `company_addr2` varchar(300) DEFAULT NULL COMMENT '주소2',
  `company_type` varchar(255) DEFAULT NULL COMMENT '업태',
  `company_item` varchar(255) DEFAULT NULL COMMENT '업종',
  `memo` text DEFAULT NULL COMMENT '비고',
  `del_yn` enum('Y','N') NOT NULL DEFAULT 'N' COMMENT '삭제여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_category` (
  `category_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `parent_id` bigint(20) NOT NULL DEFAULT 0,
  `depth` smallint(6) DEFAULT 1,
  `category_name` varchar(255) NOT NULL COMMENT '카테고리명',
  `category_nick` varchar(255) DEFAULT NULL COMMENT '카테고리 닉네임',
  `category_alias` varchar(255) DEFAULT NULL,
  `category_extra` varchar(255) DEFAULT NULL COMMENT '카테고리 비고',
  `category_icon` bigint(20) unsigned DEFAULT NULL COMMENT '카테고리 아이콘 (tbl_file.file_id)',
  `category_srt` tinyint(4) DEFAULT 0 COMMENT '카테고리 나열순서',
  `use_yn` enum('Y','N') DEFAULT NULL COMMENT '사용 여부',
  PRIMARY KEY (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_file` (
  `file_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'File Key',
  `file_name` varchar(255) NOT NULL COMMENT 'Name of the file that was uploaded, including the filename extension',
  `file_type` varchar(20) NOT NULL COMMENT 'File MIME type identifier',
  `file_link` varchar(3000) DEFAULT NULL COMMENT 'File link',
  `file_path` varchar(255) NOT NULL COMMENT 'Absolute server path to the file',
  `full_path` varchar(255) NOT NULL COMMENT 'Absolute server path, including the file name',
  `raw_name` longtext NOT NULL COMMENT 'File name, without the extension',
  `orig_name` longtext NOT NULL COMMENT 'Original file name. This is only useful if you use the encrypted name option.',
  `client_name` longtext NOT NULL COMMENT 'File name supplied by the client user agent, but possibly sanitized',
  `file_ext` varchar(20) NOT NULL COMMENT 'Filename extension, period included',
  `file_size` float NOT NULL COMMENT 'File size in kilobytes',
  `is_image` tinyint(1) DEFAULT NULL COMMENT 'Whether the file is an image or not. 1 = image. 0 = not.',
  `image_width` smallint(6) DEFAULT 0 COMMENT 'Image width',
  `image_height` smallint(6) DEFAULT 0 COMMENT 'Image height',
  `image_type` varchar(20) DEFAULT NULL COMMENT 'Image type (usually the file name extension without the period)',
  `image_size_str` varchar(255) DEFAULT NULL COMMENT 'A string containing the width and height (useful to put into an image tag)',
  `download_cnt` smallint(6) DEFAULT 0 COMMENT '다운로드 횟수',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_menu` (
  `menu_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `code` char(20) NOT NULL,
  `title` varchar(255) NOT NULL,
  `icon` varchar(60) DEFAULT NULL,
  `class` varchar(60) NOT NULL,
  `method` varchar(60) NOT NULL,
  `attr` varchar(3000) DEFAULT NULL,
  `depth` tinyint(4) DEFAULT 0,
  `srt` smallint(6) DEFAULT 0,
  `params` varchar(3000) DEFAULT NULL,
  `auth_params` varchar(255) DEFAULT NULL,
  `is_sub_menu` tinyint(4) DEFAULT 0,
  `is_login` tinyint(4) DEFAULT 0,
  `is_auth` tinyint(4) NOT NULL DEFAULT 0,
  `is_super` tinyint(4) DEFAULT 0,
  `is_use` tinyint(4) DEFAULT 0,
  `base_auth` char(6) DEFAULT NULL COMMENT '메뉴 기본 권한 (CRUD,Export,Import)',
  PRIMARY KEY (`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_menu_auth` (
  `menu_id` bigint(20) unsigned NOT NULL,
  `grade_cd` char(6) NOT NULL COMMENT '권한 등급',
  `is_show` tinyint(4) DEFAULT 0 COMMENT '메뉴 노출 여부 (1:노출,0:미노출)',
  `menu_auth` char(6) DEFAULT NULL COMMENT 'CRUD 적용 권한 (CRUD,Export,Import)',
  `scope_cd` char(6) DEFAULT NULL COMMENT '데이터 범위 권한',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`menu_id`,`grade_cd`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_partner_auth` (
  `menu_id` bigint(20) unsigned NOT NULL,
  `partner_id` bigint(20) unsigned NOT NULL COMMENT '파트너 ID (tbl_partner.partner_id)',
  `is_show` tinyint(4) DEFAULT 0 COMMENT '메뉴 노출 여부 (1:노출,0:미노출)',
  `menu_auth` char(6) DEFAULT NULL COMMENT 'CRUD 적용 권한 (CRUD,Export,Import)',
  `scope_cd` char(6) DEFAULT NULL COMMENT '데이터 범위 권한',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`menu_id`,`partner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_sys_cfg` (
  `cmb_cfg` varchar(255) NOT NULL COMMENT 'Sys Cfg Key',
  `big_cfg` varchar(255) NOT NULL COMMENT '환경설정 대구분',
  `sml_cfg` varchar(255) NOT NULL COMMENT '환경설정 소구분',
  `cfg_name` varchar(300) NOT NULL COMMENT '환경설정 명',
  `cfg_val` longtext DEFAULT NULL COMMENT '환경설정 값',
  `cfg_desc` longtext DEFAULT NULL COMMENT '환경설정 설명',
  `cfg_type` varchar(20) NOT NULL DEFAULT 'text' COMMENT '환경설정 타입 (text, password, dropdown)',
  `cfg_options` text DEFAULT NULL COMMENT '드롭다운 선택지 (한 줄에 하나, 값|표시명)',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`cmb_cfg`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_sys_code` (
  `cmb_cd` char(6) NOT NULL COMMENT 'Code Key',
  `big_cd` char(3) NOT NULL COMMENT '코드 대구분',
  `sml_cd` char(3) NOT NULL COMMENT '코드 소구분',
  `cd_name` varchar(30) NOT NULL COMMENT '코드 명',
  `cd_val` varchar(255) DEFAULT NULL COMMENT '코드 값',
  `cd_desc` varchar(255) DEFAULT NULL COMMENT '코드 설명',
  `cd_nick` varchar(255) DEFAULT NULL COMMENT '코드 별명',
  `cd_srt` smallint(5) unsigned DEFAULT 1 COMMENT '코드 순서',
  `use_yn` enum('Y','N') DEFAULT 'Y' COMMENT '사용여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned DEFAULT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`cmb_cd`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_autologin` (
  `aul_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT 'User Key',
  `aul_key` varchar(255) NOT NULL COMMENT '자동로그인 토큰. 쿠키로 저장됨.',
  `aul_ip` char(45) NOT NULL DEFAULT '' COMMENT '자동로그인 설정한 회원의 IP',
  `aul_datetime` datetime DEFAULT NULL COMMENT '자동로그인 시각',
  PRIMARY KEY (`aul_id`,`user_id`),
  KEY `FK_tbl_user_TO_tbl_user_autologin_1` (`user_id`),
  CONSTRAINT `FK_tbl_user_TO_tbl_user_autologin_1` FOREIGN KEY (`user_id`) REFERENCES `tbl_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_token` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT 'User Key',
  `token` varchar(40) NOT NULL DEFAULT '' COMMENT 'Token',
  `level` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Level',
  `ignore_limits` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Ignore Limits',
  `is_private_key` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'IsPrivateKey',
  `ip_addresses` char(45) DEFAULT '' COMMENT 'IpAddresses',
  `created_dt` datetime DEFAULT current_timestamp() COMMENT '생성일시',
  PRIMARY KEY (`id`,`user_id`),
  KEY `FK_tbl_user_TO_tbl_user_token_1` (`user_id`),
  CONSTRAINT `FK_tbl_user_TO_tbl_user_token_1` FOREIGN KEY (`user_id`) REFERENCES `tbl_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `log_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `class` varchar(60) NOT NULL,
  `method` varchar(60) NOT NULL,
  `type` varchar(20) NOT NULL,
  `subtype` varchar(20) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `message` varchar(255) DEFAULT NULL,
  `params` longtext DEFAULT NULL,
  `datetime` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_logs_datetime` (`datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_limits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `uri` varchar(255) NOT NULL DEFAULT '',
  `count` int(11) NOT NULL DEFAULT 0,
  `hour_started` int(10) unsigned NOT NULL DEFAULT 0,
  `api_key` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_user_limits_uri_key` (`uri`,`api_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_access` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `key` varchar(3000) NOT NULL DEFAULT '',
  `all_access` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'all_access',
  `controller` varchar(50) NOT NULL DEFAULT '' COMMENT 'controller',
  `date_created` datetime DEFAULT NULL COMMENT '생성일시',
  `date_modified` timestamp NOT NULL DEFAULT current_timestamp() COMMENT '수정일시',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_rest_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `uri` longtext NOT NULL DEFAULT '' COMMENT '요청 URI',
  `method` varchar(6) NOT NULL COMMENT 'GET,POST,PUT,PATCH,OPTION,DELETE',
  `params` longtext DEFAULT NULL COMMENT 'params (json format)',
  `api_key` varchar(40) NOT NULL,
  `ip_address` char(45) NOT NULL DEFAULT '' COMMENT 'ip_address',
  `time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'time',
  `rtime` float DEFAULT NULL COMMENT 'rtime',
  `authorized` varchar(1) NOT NULL DEFAULT '' COMMENT 'authorized',
  `response_code` smallint(3) DEFAULT 0 COMMENT 'response_code',
  `kind` enum('api','page','system') NOT NULL DEFAULT 'api',
  `created_dt` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rest_logs_time` (`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_visitor` (
  `vi_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `vi_visit_key` char(64) DEFAULT NULL COMMENT '방문 중복 방지 키',
  `vi_hit_count` int(10) unsigned NOT NULL DEFAULT 1 COMMENT '동일 방문 반복 호출 수',
  `vi_first_at` datetime DEFAULT NULL COMMENT '최초 방문 시간',
  `vi_last_at` datetime DEFAULT NULL COMMENT '마지막 호출 시간',
  `vi_ip` char(45) NOT NULL DEFAULT '' COMMENT '접속자 IP',
  `vi_date` date NOT NULL COMMENT '접속 날짜',
  `vi_time` time NOT NULL COMMENT '접속 시각',
  `vi_referrer` longtext DEFAULT '' COMMENT '접속 경로',
  `vi_agent` varchar(3000) DEFAULT NULL COMMENT '에이전트',
  `vi_browser` varchar(255) DEFAULT NULL COMMENT '브라우저',
  `vi_os` varchar(255) DEFAULT NULL COMMENT 'OS',
  `vi_device` varchar(255) DEFAULT NULL COMMENT '디바이스',
  `vi_location` varchar(255) DEFAULT NULL COMMENT '접속위치',
  `created_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`vi_id`),
  UNIQUE KEY `uk_tbl_visitor_visit_key` (`vi_visit_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_geoip_cache` (
  `geoip_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL COMMENT 'IPv4/IPv6',
  `provider` varchar(30) NOT NULL COMMENT 'ipwhois, freeipapi, ipapi, ip_api',
  `location_json` longtext DEFAULT NULL COMMENT '정규화된 위치 정보 JSON',
  `raw_json` longtext DEFAULT NULL COMMENT 'provider 원본 응답 JSON',
  `country_code` varchar(10) DEFAULT NULL,
  `country_name` varchar(100) DEFAULT NULL,
  `region_name` varchar(100) DEFAULT NULL,
  `city_name` varchar(100) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `timezone` varchar(100) DEFAULT NULL,
  `hit_count` int(10) unsigned NOT NULL DEFAULT 0,
  `last_hit_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`geoip_id`),
  UNIQUE KEY `uk_geoip_cache_ip_provider` (`ip`,`provider`),
  KEY `idx_geoip_cache_ip` (`ip`),
  KEY `idx_geoip_cache_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_board` (
  `board_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `board_name` varchar(100) NOT NULL COMMENT '게시판명',
  `board_cd` char(6) NOT NULL COMMENT '게시판 구분 (tbl_sys_code.big_cd = BRD)',
  `attach_max` smallint(5) unsigned DEFAULT NULL COMMENT '첨부 최대 개수 (비우면 제한 없음)',
  `read_access` enum('none','public','member') NOT NULL DEFAULT 'none' COMMENT '사용자 페이지 읽기 (none 닫힘, public 누구나, member 로그인한 회원)',
  `write_access` enum('none','member') NOT NULL DEFAULT 'none' COMMENT '사용자 페이지 쓰기 (none 닫힘, member 로그인한 회원)',
  `comment_access` enum('none','read','member') NOT NULL DEFAULT 'none' COMMENT '사용자 페이지 댓글 (none 보이지 않음, read 보이기만, member 로그인한 회원이 씀)',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`board_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_article` (
  `article_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `board_id` bigint(20) unsigned NOT NULL COMMENT '게시판 (tbl_board.board_id)',
  `parent_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '원글 (tbl_article.article_id, 0 이면 원글)',
  `subject` varchar(300) NOT NULL COMMENT '제목',
  `content` longtext DEFAULT NULL COMMENT '내용',
  `thumbnail` bigint(20) unsigned DEFAULT NULL COMMENT '썸네일 (tbl_file.file_id)',
  `link` varchar(255) DEFAULT NULL COMMENT '컨텐트 URL',
  `view_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '조회수',
  `open_yn` enum('Y','N') NOT NULL DEFAULT 'Y' COMMENT '공개 여부',
  `del_yn` enum('Y','N') NOT NULL DEFAULT 'N' COMMENT '삭제여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`article_id`),
  KEY `idx_article_board` (`board_id`,`del_yn`,`created_dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_article_attachment` (
  `article_id` bigint(20) unsigned NOT NULL COMMENT '게시글 (tbl_article.article_id)',
  `file_id` bigint(20) unsigned NOT NULL COMMENT '파일 (tbl_file.file_id)',
  `attach_cd` char(6) DEFAULT NULL COMMENT '첨부 구분',
  `sort_order` smallint(6) DEFAULT NULL COMMENT '순서',
  PRIMARY KEY (`article_id`,`file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_article_read` (
  `article_id` bigint(20) unsigned NOT NULL COMMENT '게시글 (tbl_article.article_id)',
  `user_id` bigint(20) unsigned NOT NULL COMMENT '읽은 사용자 (tbl_user.user_id)',
  `read_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '마지막으로 읽은 시각',
  PRIMARY KEY (`article_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_comment` (
  `comment_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `article_id` bigint(20) unsigned NOT NULL COMMENT '게시글 (tbl_article.article_id)',
  `parent_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '부모 댓글 (tbl_comment.comment_id, 0 이면 최상위)',
  `depth` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '깊이 (0: 댓글, 1: 답글)',
  `content` text NOT NULL COMMENT '내용',
  `del_yn` enum('Y','N') NOT NULL DEFAULT 'N' COMMENT '삭제여부',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `created_id` bigint(20) unsigned NOT NULL COMMENT '생성자 (tbl_user.user_id)',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  `updated_id` bigint(20) unsigned DEFAULT NULL COMMENT '수정자 (tbl_user.user_id)',
  PRIMARY KEY (`comment_id`),
  KEY `idx_comment_article` (`article_id`,`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_session` (
  `id` varchar(128) NOT NULL COMMENT '세션 ID',
  `ip_address` char(45) DEFAULT '',
  `timestamp` int(10) unsigned DEFAULT 0,
  `data` blob DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_user_refresh_token` (
  `refresh_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'refresh token id',
  `user_id` bigint(20) unsigned NOT NULL COMMENT 'user id',
  `token_hash` char(64) NOT NULL COMMENT 'sha256 hashed refresh token',
  `token_family` char(36) DEFAULT NULL COMMENT 'refresh token rotation family uuid',
  `device_id` varchar(100) DEFAULT NULL COMMENT 'client device id',
  `device_name` varchar(100) DEFAULT NULL COMMENT 'device name',
  `platform` varchar(30) DEFAULT NULL COMMENT 'web, ios, android, desktop',
  `user_agent` text DEFAULT NULL COMMENT 'user agent',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'issued ip address',
  `expires_at` datetime NOT NULL COMMENT 'token expiry datetime',
  `last_used_at` datetime DEFAULT NULL COMMENT 'last used datetime',
  `revoked_at` datetime DEFAULT NULL COMMENT 'revoked datetime',
  `replaced_by` bigint(20) unsigned DEFAULT NULL COMMENT 'new refresh_id after rotation',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'created datetime',
  `updated_dt` datetime DEFAULT NULL ON UPDATE current_timestamp() COMMENT 'updated datetime',
  PRIMARY KEY (`refresh_id`),
  UNIQUE KEY `uq_user_refresh_token_hash` (`token_hash`),
  KEY `idx_user_refresh_token_user_id` (`user_id`),
  KEY `idx_user_refresh_token_expires_at` (`expires_at`),
  KEY `idx_user_refresh_token_revoked_at` (`revoked_at`),
  KEY `idx_user_refresh_token_family` (`token_family`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='user refresh token';

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `tbl_password_reset` (
  `reset_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT 'User Key',
  `token_hash` char(64) NOT NULL COMMENT '재설정 토큰의 SHA-256',
  `expires_dt` datetime NOT NULL COMMENT '만료 일시',
  `request_ip` char(45) NOT NULL DEFAULT '' COMMENT '요청 IP',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  PRIMARY KEY (`reset_id`),
  UNIQUE KEY `uk_password_reset_token` (`token_hash`),
  KEY `idx_password_reset_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_log_email` (
  `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `email_type` varchar(100) NOT NULL COMMENT '메일 종류 (뷰 이름)',
  `doc_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '관련 행 Key',
  `email_address` varchar(100) NOT NULL COMMENT '받는 주소',
  `success_yn` enum('Y','N') NOT NULL COMMENT '성공 여부',
  `debug_message` longtext DEFAULT NULL COMMENT '실패 내용',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  PRIMARY KEY (`log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_page_draft` (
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

CREATE TABLE `tbl_page_publish` (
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

CREATE TABLE `tbl_product` (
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

CREATE TABLE `tbl_product_variant` (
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

CREATE TABLE `tbl_product_image` (
  `product_id` bigint(20) unsigned NOT NULL COMMENT '상품 (tbl_product.product_id)',
  `file_id` bigint(20) unsigned NOT NULL COMMENT '추가 이미지 (tbl_file.file_id)',
  `alt_text` varchar(255) DEFAULT NULL COMMENT '대체 글',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0 COMMENT '순서',
  PRIMARY KEY (`product_id`,`file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_cart_item` (
  `cart_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'auto_increment',
  `user_id` bigint(20) unsigned NOT NULL COMMENT '회원 (tbl_user.user_id)',
  `variant_id` bigint(20) unsigned NOT NULL COMMENT '옵션 (tbl_product_variant.variant_id). 가격과 이름은 저장하지 않고 볼 때마다 읽는다',
  `quantity` smallint(5) unsigned NOT NULL COMMENT '수량',
  `created_dt` datetime NOT NULL DEFAULT current_timestamp() COMMENT '생성일시',
  `updated_dt` datetime DEFAULT NULL COMMENT '수정일시',
  PRIMARY KEY (`cart_item_id`),
  UNIQUE KEY `uk_cart_item_variant` (`user_id`,`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_order` (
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

CREATE TABLE `tbl_order_item` (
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

CREATE TABLE `tbl_order_log` (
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
