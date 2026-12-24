<?php
/**
 * 페이지 폼의 리피터 manual: 왼쪽 이름, 오른쪽에 옆 폼과 같은 리피터.
 * 폭이 넓으므로 한 줄의 칸을 여러 열로 놓는다 (custom.css .form-repeater-columns)
 */
?>
<div class="row mb-3">
	<label class="col-sm-2 col-form-label text-primary fw-bolder"><?=lang($item['label'])?></label>
	<div class="col-sm-10 form-repeater-columns">
		<?php builder_view(get_field_platform().'/layout/form_side_group_repeater_manual', ['item' => $item]); ?>
		<?=get_admin_form_text(['form_text' => $item['form_text']])?>
	</div>
</div>
