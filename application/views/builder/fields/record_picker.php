<?php
	// 레코드 고르기 (field.record-picker). 입력 자리만 그리고 라벨·감싼 div 는 폼 뷰가 그린다.
	// 저장되는 값은 숨은 입력이고, 글자 칸은 이름이 없어 전송되지 않는다. picker 는 서버가 준비한 값(BuilderWebFormTrait::preparePicker)
	$attributes = $item['attributes'] ?? [];
	$picker = $item['picker'] ?? [];
	$textAttributes = array_intersect_key($attributes, array_flip(['class', 'placeholder', 'aria-label', 'aria-describedby']));
	// 뒤에 버튼 묶음이 있어 테마가 오른쪽 테두리를 지운다
	$textAttributes['class'] = trim(($textAttributes['class'] ?? '').' border-end rounded-end');
	unset($attributes['class']);
	// 숨은 입력은 바꾼 표시(data-input-changed)를 하지 않으므로 늘 보낸다
	$attributes['data-detect-changed'] = 0;
?>
<input type="hidden" name="<?=$item['name'] ?? $item['field']?>" value="<?=set_admin_form_value($item['field'], $item['default'] ?? '', null)?>" id="<?=$item['id']?>"<?=_attributes_to_string($attributes)?>>
<input type="text" id="<?=$item['id']?>-text" readonly data-reset-value="1"<?=_attributes_to_string($textAttributes)?>>
<span class="record-picker position-absolute end-0 top-50 translate-middle-y pe-2 z-3" data-field-id="<?=$item['id']?>" data-picker="<?=html_escape(json_encode($picker, JSON_UNESCAPED_UNICODE))?>">
    <button type="button" class="border-0 bg-transparent text-secondary d-none" data-picker-action="clear" aria-label="<?=lang('Clear')?>"><i class="ri-close-line ri-18px"></i></button>
<?php if(!empty($picker['allowed'])): ?>
    <button type="button" class="btn btn-sm btn-outline-primary" data-picker-action="open"><?=lang('Select')?></button>
<?php endif; ?>
</span>
