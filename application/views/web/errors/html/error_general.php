<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 사용자 페이지의 오류 화면(404·500 …, get_error_views_path()). 컨트롤러가 없을 때(라우터의 404)도 그리므로 CI 객체에 기대지 않는다.
 * 받은 제목·내용($heading·$message, MY_Exceptions 가 이스케이프)은 개발자용이라 개발 환경에서만 보인다
 */
$isKorean = config_item('language') === 'korean';
if($status_code === 404) {
	$title = $isKorean ? '페이지를 찾을 수 없습니다' : 'Page not found';
	$text = $isKorean ? '주소가 바뀌었거나 없는 페이지입니다. 주소를 다시 확인해 주세요.' : 'The page may have moved or no longer exists. Please check the address.';
}else{
	$title = $isKorean ? '화면을 열지 못했습니다' : 'Something went wrong';
	$text = $isKorean ? '잠시 후 다시 시도해 주세요.' : 'Please try again in a moment.';
}
$siteName = (string)(($isKorean ? APP_NAME_KR : APP_NAME) ?: APP_NAME);
$meta = ['title' => $siteName === '' ? $title : "{$title} - {$siteName}", 'description' => '', 'robots' => 'noindex', 'canonical' => '', 'og' => []];
?>
<!DOCTYPE html>
<?php
include VIEWPATH.'web/includes/head.php';
require_once APPPATH.'helpers/builder/builder_site_helper.php';
echo render_error_site_block('menu', $siteName);
?>
<main id="content" class="container-xxl py-12 text-center">
	<p class="display-1 mb-2"><?=(int)$status_code?></p>
	<h1 class="h4"><?=$title?></h1>
	<p><?=$text?></p>
<?php if(ENVIRONMENT === 'development' && $status_code !== 404): ?>
	<div class="alert alert-danger text-start"><strong><?=$heading?></strong><?=$message?></div>
<?php endif; ?>
	<a href="<?=html_escape(base_url())?>" class="btn btn-primary"><?=$isKorean ? '첫 화면으로' : 'Back to home'?></a>
</main>
<?php
echo render_error_site_block('footer', $siteName);
include VIEWPATH.'web/includes/tail.php'; ?>
