<?php
/** 바닥글(block.footer). 글도 링크도 없으면 그리지 않는다 */
$html = is_string($settings['html'] ?? null) ? sanitize_rich_html($settings['html']) : '';
if($html === '' && !count($links)) return;
?>
<footer class="builder-section builder-section-space-sm builder-site-footer"<?=$blockId === '' ? '' : " data-widget=\"{$blockId}\""?>>
	<div class="row">
<?php if(count($links)): ?>
		<nav class="col-12" aria-label="<?=config_item('language') === 'korean' ? '바닥글 메뉴' : 'Footer menu'?>">
<?php $linksClass = ''; include __DIR__.'/site_links.php'; ?>
		</nav>
<?php endif; ?>
<?php if($html !== ''): ?>
		<div class="col-12 builder-text"><?=$html?></div>
<?php endif; ?>
	</div>
</footer>
