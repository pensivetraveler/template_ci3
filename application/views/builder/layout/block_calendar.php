<?php
/** 달력 블록(block.calendar). 요소는 data-calendar 로만 찾는다 (class/BuilderCalendar.js) */
?>
		<div class="card" data-widget="<?=$dataWidgetId?>">
<?php if(!empty($blockTitle)): ?>
			<h5 class="card-header"><?=html_escape(lang(preg_replace('/^lang:/', '', $blockTitle)))?></h5>
<?php endif; ?>
			<div class="card-body">
				<p class="text-body-secondary mb-2 d-none" role="status" data-calendar="message"></p>
				<div data-calendar="body"></div>
			</div>
		</div>
