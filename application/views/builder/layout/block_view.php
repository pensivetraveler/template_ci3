<?php /* 상세 블록(block.view). 상세 화면(view.php)과 widgets 화면이 함께 쓴다 */ ?>
<div class="row g-6 position-relative" id="<?=$viewWidgetId?>" data-widget="<?=$viewWidgetId?>">
<?php if(!empty($blockTitle)): ?>
	<h5 class="col-12 mb-0"><?=html_escape(lang(preg_replace('/^lang:/', '', $blockTitle)))?></h5>
<?php endif; ?>
	<?php builder_view("{$platformName}/layout/view_{$viewType}"); ?>
	<div class="view-loader loading w-100 position-absolute top-0">
		<div class="opacity-50 h-100 position-relative bg-lighter"></div>
		<div class="position-absolute translate-middle" style="top:50%;left:50%">
			<div class="sk-chase sk-primary">
				<div class="sk-chase-dot"></div>
				<div class="sk-chase-dot"></div>
				<div class="sk-chase-dot"></div>
				<div class="sk-chase-dot"></div>
				<div class="sk-chase-dot"></div>
				<div class="sk-chase-dot"></div>
			</div>
		</div>
	</div>
</div>
