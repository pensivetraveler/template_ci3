<?php /* 폼 블록(block.form·block.tabs), widgets 화면 */ ?>
<div class="card">
<?php if(!empty($blockTitle)): ?>
	<h5 class="card-header"><?=html_escape(lang($blockTitle))?></h5>
<?php endif; ?>
	<div class="card-body">
		<?php builder_view("{$platformName}/layout/form_{$formType}") ?>
	</div>
</div>
