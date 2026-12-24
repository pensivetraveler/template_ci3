<?php
/** 통계 숫자 카드(block.stat). 요소는 data-stat 로만 찾는다 (class/BuilderStat.js). 링크는 그 목록 화면을 열 수 있을 때만 온다 */
$statTitle = html_escape(lang(preg_replace('/^lang:/', '', $blockTitle ?: $statName)));
?>
		<div class="card h-100" data-widget="<?=$dataWidgetId?>">
			<div class="card-body d-flex align-items-start justify-content-between gap-3">
				<div>
					<p class="mb-1"><?php if($statLink !== ''): ?><a class="stretched-link text-body" href="<?=html_escape($statLink)?>"><?=$statTitle?></a><?php else: ?><?=$statTitle?><?php endif; ?></p>
					<p class="h4 mb-0" data-stat="value">-</p>
<?php if($statPeriod !== ''): ?>
					<small class="text-body-secondary"><?=html_escape($statPeriod)?></small>
<?php endif; ?>
					<p class="small text-danger mb-0 d-none" role="status" data-stat="message"></p>
				</div>
<?php if($statIcon !== ''): ?>
				<div class="avatar flex-shrink-0" aria-hidden="true">
					<span class="avatar-initial rounded bg-label-primary"><i class="<?=html_escape($statIcon)?> ri-24px"></i></span>
				</div>
<?php endif; ?>
			</div>
		</div>
