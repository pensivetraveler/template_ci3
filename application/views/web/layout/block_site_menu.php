<?php
/**
 * 위 메뉴(block.site-menu). 스크립트 없이 접는다: 992px 부터는 늘 보이는 목록, 그 아래는 <details>.
 * <details> 의 내용을 넓은 폭에서 늘 펼치는 CSS(::details-content)는 아직 못 쓰는 브라우저가 있어 목록을 두 번 그린다. 보이지 않는 쪽은 display:none 이라 읽히지도 않는다
 */
$isKorean = config_item('language') === 'korean';
$logo = get_block_url($settings['logo'] ?? '', 'image');
$name = $siteName === '' ? ($isKorean ? '첫 화면' : 'Home') : $siteName;
?>
<header class="builder-section builder-section-space-none builder-site-menu"<?=$blockId === '' ? '' : " data-widget=\"{$blockId}\""?>>
	<div class="row">
		<div class="col-12 builder-site-bar">
			<a class="builder-site-logo" href="<?=html_escape(base_url())?>"><?php if($logo !== ''): ?><img src="<?=html_escape($logo)?>" alt="<?=html_escape($name)?>"><?php else: ?><?=html_escape($name)?><?php endif; ?></a>
<?php if(count($links)): ?>
			<nav aria-label="<?=$isKorean ? '주 메뉴' : 'Main menu'?>">
				<div class="d-none d-lg-block"><?php $linksClass = 'justify-content-'.get_block_option('block.site-menu', 'align', $settings); include __DIR__.'/site_links.php'; ?></div>
				<details class="d-lg-none">
					<summary><?=$isKorean ? '메뉴' : 'Menu'?></summary>
<?php $linksClass = 'flex-column'; include __DIR__.'/site_links.php'; ?>
				</details>
			</nav>
<?php endif; ?>
		</div>
	</div>
</header>
