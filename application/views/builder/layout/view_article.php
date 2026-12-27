<?php
// 화면에 둘 영역(썸네일·첨부)은 view 항목(VIEW_COLUMNS, 없으면 form 설정)에 그 필드가 있을 때만 그린다.
// $viewData 는 {hiddens, fields}(reformat_form_data_by_type) 라서 필드 이름만 모은다 (예전 trans_formdata_dit_type 는 평평한 목록용이라 실패)
$viewFields = [];
array_walk_recursive($viewData, function ($value, $key) use (&$viewFields) {
	if($key === 'field' && is_string($value)) $viewFields[$value] = true;
});
$thumbnail = isset($viewFields['thumbnail']);
$uploads = isset($viewFields['uploads']);
?>
<div class="col-12 mb-lg-0 mb-6 builder-view-article">
	<div class="card">
		<?php
		echo form_open('', [
				'id' => $viewWidgetId.'-form',
				'class' => "view-record",
				'data-no-submit' => 'true',
		], [
				'_mode' => 'view',
				'_event' => '',
		]);

		foreach ($identifier as $item) {
			echo form_input(
				[
					'type' => $item['type'],
					'name' => $item['field'],
					'id' => $item['id'],
				],
				set_admin_form_value($item['field'], $item['default'] ?? '', null, false),
				$item['attributes'],
			);
		}
		?>
		<div class="card-header">
			<div class="d-flex align-items-center justify-content-between">
				<h5 class="mb-0 w-100"><span id="<?=$viewWidgetId?>-subject" class="view-data"></span></h5>
				<div class="dropdown">
					<button
							class="btn btn-text-secondary rounded-pill text-muted border-0 p-1"
							type="button"
							id="<?=$viewWidgetId?>-actions"
							data-bs-toggle="dropdown"
							aria-haspopup="true"
							aria-expanded="false">
						<i class="ri-more-2-line ri-20px"></i>
					</button>
					<div class="dropdown-menu dropdown-menu-end" aria-labelledby="<?=$viewWidgetId?>-actions">
						<?php foreach ($actions as $action): ?>
							<a class="dropdown-item text-center btn-view-<?=$action?>" href="#"><?=lang(ucfirst($action))?></a>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<div class="d-flex justify-content-between align-items-center">
				<div class="d-flex align-items-center text-muted">
					<i class="ri-account-circle-line me-1"></i>
					<span id="<?=$viewWidgetId?>-created_id" class="fw-medium text-heading view-data"></span>
				</div>
				<div class="d-flex align-items-center text-muted">
					<i class="ri-time-line me-1"></i>
					<span id="<?=$viewWidgetId?>-created_dt" class="fw-medium me-2 view-data"><?=date('Y-m-d')?></span>
					<i class="ri-eye-line me-1"></i>
					<span id="<?=$viewWidgetId?>-view_count" class="fw-medium view-data">00</span>
				</div>
			</div>
		</div>
		<div class="card-body">
			<div class="row">
				<?php if(!empty($thumbnail)): ?>
					<div class="col-lg-4 col-sm-12">
						<div class="position-relative border rounded-2 h-px-400">
							<div id="<?=$viewWidgetId?>-thumbnail" class="w-100 h-100 overflow-hidden"></div>
							<p class="no-thumbnail-text">
								<span><?=lang('No Registered Thumbnail')?></span>
							</p>
						</div>
					</div>
					<div class="col-lg-8 col-sm-12">
						<div class="mt-4 mt-lg-0 border rounded-4 p-4">
							<div id="<?=$viewWidgetId?>-content" class="view-data"></div>
							<?php if(!empty($uploads)): ?>
								<hr>
								<ul id="<?=$viewWidgetId?>-uploads" class="view-data mb-0 rounded-3 mw-100 list-group list-group-flush bg-lighter p-2 mt-4 d-none"></ul>
							<?php endif; ?>
						</div>
					</div>
				<?php else: ?>
					<div class="col-lg-12 col-sm-12">
						<div class="mt-4 mt-lg-0 border rounded-4 p-4">
							<div id="<?=$viewWidgetId?>-content" class="view-data"></div>
							<?php if(!empty($uploads)): ?>
								<hr>
								<ul id="<?=$viewWidgetId?>-uploads" class="view-data mb-0 rounded-3 mw-100 list-group list-group-flush bg-lighter p-2 mt-4 d-none"></ul>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
		echo form_close();
		?>
	</div>
	<?php if($isComments) builder_view("{$platformName}/layout/block_comments"); ?>
</div>
