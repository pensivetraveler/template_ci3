<?php /* 검색 폼 블록(block.filter), widgets 화면. 잇는 목록은 그 목록의 settings.filter 가 정한다 */ ?>
<div class="card">
<?php if(!empty($blockTitle)): ?>
	<h5 class="card-header"><?=html_escape(lang(preg_replace('/^lang:/', '', $blockTitle)))?></h5>
<?php endif; ?>
	<?php builder_view("{$platformName}/layout/filter") ?>
</div>
