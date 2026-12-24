<?php
/**
 * 사용자 페이지의 바깥 틀 (controllers/web/Common.php). 관리자 틀(builder/layout/index)과 달리 모달·오류 창이 없다.
 * $siteMenu·$siteFooter: 위 메뉴와 바닥글의 HTML (web_nav_config)
 * $isFullWidth: 구역을 쓰는 화면은 true(Common::afterViewApp) — 구역이 폭을 정한다. 아니면 가운데 폭에 넣는다
 */
echo doctype('html5');
$this->load->view('web/includes/head');
echo $siteMenu;
// 개발 환경에서만 넘어오고, 뷰도 한 번 더 확인한다
if(ENVIRONMENT === 'development' && !empty($configIssues)) builder_view('web/layout/config_issues');
?>
<main id="content" class="<?=empty($isFullWidth) ? 'container-xxl py-6' : 'builder-full-width'?>">
<?php $this->load->view($subPage); ?>
</main>
<?php
echo $siteFooter;
$this->load->view('web/includes/tail');
