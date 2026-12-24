<?php
/**
 * 메서드 설정 widgets 로 놓은 블록들. 블록의 HTML 은 BuilderWebBlockTrait::renderBlock() 이 만들어 넘긴다
 */
?>
<div class="row g-6 mb-6">
	<nav aria-label="breadcrumb">
		<ol class="breadcrumb breadcrumb-custom-icon"><?=get_breadcrumbs($titleList)?></ol>
	</nav>
</div>
<div class="row g-6 mb-6">
	<?php if(!count($blocks)): ?>
	<div class="col-12">
		<div class="card"><div class="card-body text-center text-body-secondary" data-widgets-empty><?=html_escape(lang('Nothing to show with your permission'))?></div></div>
	</div>
	<?php endif; ?>
	<?php foreach ($blocks as $block): ?>
	<div class="col-md-<?=(int)$block['colspan']?>">
<?=$block['html']?>
	</div>
	<?php endforeach; ?>
</div>
