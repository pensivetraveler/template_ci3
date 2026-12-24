<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 사용자 페이지 head. 라우터에서 난 404(views/web/errors/html/error_404.php)도 쓰므로 $this 에 기대는 것은 $hasScripts 안에만 둔다.
 * 확대 금지·우클릭 막기·외부 글꼴은 넣지 않는다. 값은 get_page_meta() 가 만든다
 */
require_once APPPATH.'helpers/csp_helper.php';
require_once APPPATH.'helpers/builder/builder_theme_helper.php';
$assets = base_url('public/assets/');
$hasBuilderScripts = $hasBuilderScripts ?? false;
$hasScripts = $hasBuilderScripts || !empty($addJS['head']) || !empty($addJS['tail']);
?>
<html <?=$htmlAttrs ?? 'lang="'.(config_item('language') === 'korean' ? 'ko' : 'en').'" class="light-style"'?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?=html_escape($meta['title'])?></title>
<?php if($meta['description'] !== ''): ?>
	<meta name="description" content="<?=html_escape($meta['description'])?>">
<?php endif; ?>
<?php if($meta['robots'] !== ''): ?>
	<meta name="robots" content="<?=html_escape($meta['robots'])?>">
<?php endif; ?>
<?php if($meta['canonical'] !== ''): ?>
	<link rel="canonical" href="<?=html_escape($meta['canonical'])?>">
<?php endif; ?>
<?php foreach ($meta['og'] as $property => $content): ?>
	<meta property="<?=$property?>" content="<?=html_escape($content)?>">
<?php endforeach; ?>
	<link rel="icon" href="<?=is_file(FCPATH.'public/assets/web/favicon.ico') ? $assets.'web/favicon.ico' : $assets.'builder/img/favicon/favicon.ico'?>">

	<link rel="stylesheet" href="<?=$assets?>builder/vendor/css/rtl/core.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/css/rtl/theme-default.css">
<?php if($hasBuilderScripts): ?>
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/fonts/remixicon/remixicon.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/libs/perfect-scrollbar/perfect-scrollbar.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/libs/sweetalert2/sweetalert2.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/libs/flatpickr/flatpickr.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/libs/flatpickr-month-select/style.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/libs/bootstrap-select/bootstrap-select.css">
	<link rel="stylesheet" href="<?=$assets?>builder/vendor/libs/spinkit/spinkit.css">
	<link rel="stylesheet" href="<?=$assets?>builder/css/custom.css">
<?php endif; ?>
<?php /* 스타일 토큰: 테마 뒤, 프로젝트 CSS(web/css/style.css) 앞. 글자는 get_theme_css() 가 확인한 것뿐이다. $draftTheme 은 ?site_draft= 미리보기에만 있다 */ ?>
	<style<?=csp_nonce_attr()?>><?=get_theme_css($draftTheme ?? get_site_theme())?></style>
	<link rel="stylesheet" href="<?=$assets?>web/css/theme.css">
<?php if(!empty($addCSS)) add_stylesheet($addCSS); ?>
<?php if($hasScripts): ?>
	<script<?=csp_nonce_attr()?>>
		const appName = '<?=$this->config->config['phptojs']['namespace']?>';
		window[appName] = window[appName] || {};
	</script>
	<?=$this->phptojs->getJsVars()."\n"?>
<?php endif; ?>
<?php if($hasBuilderScripts): ?>
<?php foreach (['actions', 'utils', 'josa', 'pattern', 'inflector', 'clipboard'] as $name): ?>
	<script src="<?=$assets?>base/js/<?=$name?>.js"></script>
<?php endforeach; ?>
	<script src="<?=$assets?>builder/vendor/libs/jquery/jquery.js"></script>
	<script src="<?=$assets?>builder/vendor/js/bootstrap.js"></script>
	<script src="<?=$assets?>builder/js/config.js"></script>
<?php foreach (['app-page-utils', 'app-page-errors', 'builder-common', 'app-page-field-types'] as $name): ?>
	<script src="<?=$assets?>builder/js/<?=$name?>.js"></script>
<?php endforeach; ?>
<?php endif; ?>
<?php if(!empty($addJS['head'])) add_javascript($addJS['head']); ?>
</head>
<body>
<a class="btn btn-primary visually-hidden-focusable builder-skip-link" href="#content"><?=config_item('language') === 'korean' ? '본문으로 건너뛰기' : 'Skip to content'?></a>
