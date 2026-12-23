<?php
// 끌어놓기 파일 칸 (field.dropzone). $fieldPosition: base·grid(페이지 폼)·side(목록 사이드 폼)
// - .dropzone-wrapper 에 app-page-field-types.js 의 field.dropzone 이 Dropzone 을 건다. data-field 가 저장 때 보낼 이름이다
// - 고른 파일은 저장 때 getFormData() 가 Dropzone 인스턴스에서 넣는다(자동 업로드 안 함)
// - custom 은 수정 화면에서 기존 파일을 미리보기로 보여 주고, 지우면 deleteFile/{행 id}?type={field} 로 지운다 (setDropzoneExistingFile)
$field = $item['field'];
$isFull = $item['subtype'] === 'dropzone-full';
if($item['subtype'] === 'dropzone-single') $item['attributes']['max'] = 1;
?>
<?php if($fieldPosition === 'side'): ?>
<div class="col-sm-12 form-validation-unit dropzone-wrapper" id="<?=$item['id']?>-dropzone-wrapper" data-field="<?=$field?>" <?=set_dropzone_attributes($item['attributes'])?>>
	<input type="hidden" name="<?=$field?>" value="">
	<div class="input-group input-group-merge">
		<div class="form-floating form-floating-outline">
			<div class="w-100 border border-input rounded-3 p-4 dropzone-file-container" data-field="<?=$field?>">
				<div class="dz-message needsclick"><?=get_admin_form_text($item)?></div>
				<div class="fallback"><?=get_side_form_input_by_type($item, 'side')?></div>
			</div>
			<?=form_label(lang($item['label']), "{$item['id']}-dropzone-wrapper")?>
		</div>
	</div>
</div>
<?php return; endif; ?>
<?php if($isFull): ?>
<div class="row form-validation-unit mb-4" id="<?=$item['id']?>-dropzone-wrapper">
	<div class="col-sm-12">
		<div class="input-group">
<?php elseif($fieldPosition === 'grid'): ?>
<div class="col-md-<?=$item['colspan']?> mb-6 form-validation-unit" data-field-name="<?=$field?>" id="<?=$item['id']?>-dropzone-wrapper">
	<?=get_builder_form_label($item, ['class' => 'd-block col-form-label fs-6 text-primary py-0 mb-2 fw-bolder'])?>
<?php else: ?>
<div class="row mb-3 form-validation-unit" id="<?=$item['id']?>-dropzone-wrapper">
	<?=get_builder_form_label($item, ['class' => 'col-sm-2 col-form-label text-primary fw-bolder'])?>
	<div class="col-sm-10">
<?php endif; ?>
			<div class="<?=$isFull ? 'w-100 h-px-800' : 'w-px-400 mw-100'?> border border-input rounded-3 p-4 dropzone-wrapper" id="<?=$item['id']?>-dropzone" data-field="<?=$field?>" <?=set_dropzone_attributes($item['attributes'])?>>
<?php if($isFull): ?>
				<div class="dz-message needsclick d-flex justify-content-center align-items-center h-100 m-0">
					<span class="text-primary">파일을 이곳에 드래그하거나<br>클릭하여 업로드하세요</span>
				</div>
<?php else: ?>
				<div class="dz-message needsclick m-0">
					<span class="text-primary"><?=lang('Drop file here or click to upload')?></span>
				</div>
<?php endif; ?>
				<div class="dropzone-file-container"></div>
				<div class="fallback">
					<?=form_upload(['name' => $field, 'id' => $item['id']], $item['attributes'])?>
				</div>
			</div>
<?php if($isFull): ?>
		</div>
	</div>
<?php elseif($fieldPosition === 'grid'): ?>
	<?=get_admin_form_text($item)?>
<?php else: ?>
		<?=get_admin_form_text($item)?>
	</div>
<?php endif; ?>
</div>
