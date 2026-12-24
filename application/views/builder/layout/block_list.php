<?php
/**
 * 목록 블록(block.list): 검색 폼·표·옆 폼·모달 상세. 목록 화면(list.php)과 widgets 화면이 함께 쓴다.
 * widgets 화면의 검색 폼은 따로 놓는 블록(block.filter)이라 여기서는 비어 있다
 */
?>
		<div class="card">
<?php if(!empty($blockTitle)): ?>
			<h5 class="card-header"><?=html_escape(lang($blockTitle))?></h5>
<?php endif; ?>
			<?php builder_view("{$platformName}/layout/filter") ?>

			<div class="card-datatable table-responsive" data-widget="<?=$listWidgetId?>">
				<table class="datatables-records table">
					<thead>
						<tr>
							<th></th>
							<?php if($isCheckbox): ?>
							<th></th>
							<?php endif; ?>
							<?php foreach ($columns as $column): ?>
							<th><?=lang($column['label'])?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
				</table>
			</div>

			<?php if($formExist): ?>
			<!-- Modal to add new record -->
			<div
					class="offcanvas offcanvas-end"
					tabindex="-1"
					id="<?=$formWidgetId?>-offcanvas"
					data-form-style="<?=$formStyle?>"
					data-bs-scroll="true"
					data-bs-backdrop="true"
					data-bs-keyboard="false"
					aria-labelledby="<?=$formWidgetId?>-offcanvas-label">
				<div class="offcanvas-header border-bottom">
					<h5 class="offcanvas-title" id="<?=$formWidgetId?>-offcanvas-label"><?=lang('Add Record')?></h5>
					<button
							inert
							type="button"
							class="btn-close text-reset"
							data-bs-dismiss="offcanvas"
							aria-label="Close"></button>
				</div>
				<div class="offcanvas-body flex-grow-1">
					<?php builder_view("{$platformName}/layout/form_side", ['formData' => $formData, 'formType' => 'side', 'formSubType' => $formSubType]); ?>
				</div>
			</div>
			<!--/ Modal to add new record -->
			<?php endif; ?>

			<?php if($viewExist ?? false) builder_view("{$platformName}/layout/view_modal"); ?>

		</div>
