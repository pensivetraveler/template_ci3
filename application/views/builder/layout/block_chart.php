<?php
/** 차트 블록(block.chart). 요소는 data-chart 로만 찾는다 (class/BuilderChart.js). 표는 화면 낭독기용으로 같은 값을 담는다 */
?>
		<div class="card" data-widget="<?=$dataWidgetId?>">
<?php if(!empty($blockTitle)): ?>
			<h5 class="card-header"><?=html_escape(lang(preg_replace('/^lang:/', '', $blockTitle)))?></h5>
<?php endif; ?>
			<div class="card-body">
				<p class="text-body-secondary mb-2 d-none" role="status" data-chart="message"></p>
				<div data-chart="body" aria-hidden="true"></div>
				<table class="visually-hidden">
					<caption><?=html_escape(lang(preg_replace('/^lang:/', '', $blockTitle ?: 'lang:Chart')))?></caption>
					<tbody data-chart="table"></tbody>
				</table>
			</div>
		</div>
