<?php // 태그 입력 (field.tag). 목록 사이드 폼 전용 ?>
<div class="input-group input-group-merge">
    <div class="form-floating form-floating-outline">
		<?=get_side_form_input_by_type($item, 'side')?>
    </div>
</div>
<?=get_admin_form_text($item)?>
<?=get_admin_form_list_item($item, 'side')?>
