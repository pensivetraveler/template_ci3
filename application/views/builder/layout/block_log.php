<?php
/**
 * 로그 목록 블록(block.log-list): 검색 폼·새로고침·자동 갱신·항목·쪽 번호. 로그 화면(log.php)과 widgets 화면이 함께 쓴다.
 * 요소는 data-log 로만 찾는다 (class/BuilderLogList.js). $logBadge·$logDetails 는 prepareLogData() 가 필드 이름만 남긴 값
 */
?>
		<div class="card" data-widget="<?=$logWidgetId?>">
<?php if(!empty($blockTitle)): ?>
			<h5 class="card-header"><?=html_escape(lang(preg_replace('/^lang:/', '', $blockTitle)))?></h5>
<?php endif; ?>
			<?php builder_view("{$platformName}/layout/filter") ?>

			<div class="card-header border-bottom">
				<div class="row">
					<div class="col-sm-12 d-flex justify-content-between align-items-center">
						<div>
							<button type="button" class="btn rounded-pill btn-info btn-fab demo waves-effect waves-light w-px-100" data-log="refresh">
								Refresh
							</button>

							<button type="button" class="btn rounded-pill btn-primary btn-fab demo waves-effect waves-light w-px-100" data-log="play">
								<span class="icon-base ri ri-play-fill icon-22px me-2"></span>
								Play
							</button>
							<button type="button" class="btn rounded-pill btn-secondary btn-fab demo waves-effect waves-light w-px-100 d-none" data-log="stop">
								<span class="icon-base ri ri-stop-fill icon-22px me-2"></span>
								Stop
							</button>
						</div>

						<div class="w-auto">
							<select name="" aria-controls="" class="form-select form-select-sm" data-log="length">
								<option value="10">10</option>
								<option value="25">25</option>
								<option value="50">50</option>
								<option value="100">100</option>
							</select>
						</div>
					</div>
				</div>
			</div>

			<div class="card-body h-100 h-px-400">
				<div class="row">
					<div class="col-sm-12">
						<div class="pt-6 h-px-200 d-flex justify-content-center align-items-center" data-log="empty">
							<p class="mb-0 text-center" data-log="empty-message"><?=lang('No logs found')?></p>
						</div>

						<ul class="<?=$logDisplay === 'timeline' ? 'timeline mb-0 pt-8' : 'list-group list-group-timeline pt-6'?> d-none" data-log="list"></ul>
					</div>
				</div>
			</div>

			<div class="card-footer border-top">
				<div class="row pt-4">
					<div class="col-sm-12 col-md-6">
						<p class="mb-0" data-log="info">검색결과 총 0 개 데이터 중 0 ~ 0 표시</p>
					</div>
					<div class="col-sm-12 col-md-6">
						<nav aria-label="Page navigation">
							<ul class="pagination mb-2 float-end">
								<li class="page-item first disabled">
									<a class="page-link waves-effect" href="#"><i class="icon-base ri ri-skip-back-mini-line icon-22px"></i></a>
								</li>
								<li class="page-item prev disabled">
									<a class="page-link waves-effect" href="#"><i class="icon-base ri ri-arrow-left-s-line icon-22px"></i></a>
								</li>
								<li class="page-item active">
									<a class="page-link waves-effect" href="#">1</a>
								</li>
								<li class="page-item next disabled">
									<a class="page-link waves-effect" href="#"><i class="icon-base ri ri-arrow-right-s-line icon-22px"></i></a>
								</li>
								<li class="page-item last disabled">
									<a class="page-link waves-effect" href="#"><i class="icon-base ri ri-skip-forward-mini-line icon-22px"></i></a>
								</li>
							</ul>
						</nav>
					</div>
				</div>
			</div>

			<?php /* 항목 하나. {필드} 는 BuilderLogList 가 이스케이프한 값으로 바꾼다 */ ?>
			<template data-log="item">
<?php if($logDisplay === 'timeline'): ?>
				<li class="timeline-item timeline-item-transparent">
					<span class="timeline-point timeline-point-{flag}"></span>
					<div class="timeline-event">
						<div class="timeline-header mb-3">
<?php else: ?>
				<li class="list-group-item list-group-timeline-{flag} mb-4">
						<div class="item-header d-flex justify-content-between mb-2">
<?php endif; ?>
							<h6 class="mb-0">
								<a class="me-2" href="#">
									<span class="badge bg-label-{flag} rounded-pill text-uppercase">{<?=$logBadge?>}</span>
								</a>
								{message}
							</h6>
							<small class="text-body-secondary">{time}</small>
						</div>
<?php if(count($logDetails)): ?>
						<div class="item-contents {display}">
							<div class="row border border-1 rounded-4 mx-0">
<?php foreach ($logDetails as $field): ?>
								<div class="col-sm-3 py-2 px-4 border-right">
									<p class="fs-tiny mb-1 text-capitalize"><?=$field?></p>
									<p class="mb-0">{<?=$field?>}</p>
								</div>
<?php endforeach; ?>
							</div>
						</div>
<?php endif; ?>
<?php if($logDisplay === 'timeline'): ?>
					</div>
<?php endif; ?>
				</li>
			</template>

			<div class="h-100 position-absolute w-100 d-flex justify-content-center align-items-center z-5 rounded-4 overflow-hidden" data-log="spinner">
				<div class="sk-grid">
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
					<div class="sk-grid-cube"></div>
				</div>
				<div class="position-absolute w-100 h-100 bg-black opacity-25"></div>
			</div>

		</div>
