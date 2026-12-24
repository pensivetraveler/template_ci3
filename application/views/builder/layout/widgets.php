<?php
/**
 * 메서드 설정 widgets 로 놓은 블록들. 블록의 HTML 은 BuilderWebBlockTrait::renderBlock() 이 만들어 넘긴다.
 * sections 를 적지 않은 화면은 구역 요소 없이 한 줄(row)이다. 구역 클래스의 모양은 플랫폼 CSS 가 정한다
 */
?>
<?php if(count($titleList)): ?>
<div class="row g-6 mb-6">
	<nav aria-label="breadcrumb">
		<ol class="breadcrumb breadcrumb-custom-icon"><?=get_breadcrumbs($titleList)?></ol>
	</nav>
</div>
<?php endif; ?>
<?php foreach ($sections as $section): ?>
<?php if($section['id'] !== ''): ?>
<section class="<?=$section['class']?>" data-section="<?=$section['id']?>">
<?php endif; ?>
<div class="row g-6 mb-6">
	<?php if(!count($section['blocks'])): ?>
	<div class="col-12">
		<div class="card"><div class="card-body text-center text-body-secondary" data-widgets-empty><?=html_escape(lang('Nothing to show with your permission'))?></div></div>
	</div>
	<?php endif; ?>
	<?php foreach ($section['blocks'] as $block): ?>
	<div class="<?=$block['class']?>">
<?=$block['html']?>
	</div>
	<?php endforeach; ?>
</div>
<?php if($section['id'] !== ''): ?>
</section>
<?php endif; ?>
<?php endforeach; ?>
