<?php
/**
 * 목록 화면의 모달 상세 보기 (list method properties.viewConfig)
 * 값 넣기·버튼 표시는 BuilderView 가, 열기는 BuilderList.openView 가 맡는다.
 * 수정·삭제 버튼은 목록의 .edit-record·.delete-record 처리(옆 폼·수정 페이지·삭제)를 그대로 쓴다.
 */
ob_start();
	echo form_open_multipart('', [
		'id' => $viewWidgetId.'-form',
		'class' => "view-form view-type-{$viewType}",
		'data-no-submit' => 'true',
	], [
		'_mode' => 'view',
		'_event' => '',
	]);

	foreach ($viewData['hiddens'] as $item) :
		echo form_input(
			[
				'type' => $item['type'],
				'name' => $item['field'],
				'id' => $item['id'],
			],
			'',
			$item['attributes'],
		);
	endforeach;

	foreach ($viewData['fields'] as $item) :
?>
<div class="row mb-3" data-field-name="<?=$item['field']?>">
	<?=form_label(lang($item['label']), $item['id'], ['class' => 'col-sm-3 col-form-label fs-6 text-primary fw-bolder py-3'])?>
	<div class="col-sm-9">
		<?php if($item['type'] === 'view'): ?>
		<div class="w-100 d-flex align-items-center border-bottom text-sm-left py-3">
			<span id="<?=$item['id']?>"></span>
		</div>
		<?php else: ?>
		<div class="input-group input-group-merge">
			<?php
				echo get_admin_form_ico($item);
				echo get_page_form_input_by_type($item, 'page');
			?>
		</div>
		<?php endif; ?>
		<?php if(!empty($item['help_block'])) echo get_help_block_html($item['help_block']); ?>
	</div>
</div>
<?php
	endforeach;
	echo form_close();
$frameBody = ob_get_clean();
ob_start();
?>
<button type="button" class="btn btn-primary waves-effect edit-record d-none"><?=lang('Edit')?></button>
<button type="button" class="btn btn-outline-danger waves-effect delete-record d-none"><?=lang('Delete')?></button>
<button type="button" class="btn btn-outline-secondary waves-effect" data-bs-dismiss="modal"><?=lang('Close')?></button>
<?php
builder_view("{$platformName}/layout/frame_modal", [
	'frameId' => $viewWidgetId.'-modal',
	'frameLabelId' => $viewWidgetId.'-modal-label',
	'frameClass' => 'view-modal',
	'frameAttributes' => ['data-widget' => $viewWidgetId],
	'frameDialogClass' => 'modal-lg modal-dialog-centered modal-dialog-scrollable',
	'frameTitle' => lang('View Record'),
	'frameBody' => $frameBody,
	'frameFooter' => ob_get_clean(),
]);
