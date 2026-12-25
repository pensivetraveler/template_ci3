<?php
// 에디터 (field.quill). $fieldPosition: base·grid
// 숨은 입력이 저장되는 값이고, app-page-field-types.js 의 field.quill 이 #{id}-quill 에 편집기를 만들어 내용을 숨은 입력에 옮긴다
$isGrid = $fieldPosition === 'grid';
?>
<?php if($isGrid): ?>
<div class="col-md-<?=$item['colspan']?> mb-6 form-validation-unit" data-field-name="<?=$item['field']??''?>">
	<?=get_builder_form_label($item, ['class' => 'd-block col-form-label fs-6 text-primary py-0 mb-2 fw-bolder'])?>
<?php else: ?>
<div class="row mb-3 form-validation-unit">
	<?=get_builder_form_label($item, ['class' => 'col-sm-2 col-form-label text-primary fw-bolder'])?>
	<div class="col-sm-10">
<?php endif; ?>
		<?=form_input(
			[
				'type' => 'hidden',
				'name' => $item['field'],
				'id'   => $item['id'],
			],
			set_admin_form_value($item['field'], $item['default'], null, false),
			[
				'data-textarea-id' => "{$item['id']}-quill",
			]
		);?>
		<div id="<?=$item['id']?>-quill" class="textarea-quill ms-0">
			<?=set_admin_form_value($item['field'], $item['default'], null)?>
		</div>
		<?=get_admin_form_text($item)?>
<?php if(!$isGrid): ?>
	</div>
<?php endif; ?>
</div>
