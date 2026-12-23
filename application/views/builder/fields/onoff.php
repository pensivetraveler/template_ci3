<?php
	// 켜고 끄는 스위치 (field.onoff). 입력 자리만 그리고 라벨·감싼 div 는 폼 뷰가 그린다.
	// 켜져 있으면 변경 여부와 관계없이 항상 Y 전송 (미전송 시 setData 가 N 으로 저장)
	$attributes = $item['attributes'] ?? [];
	$attributes['data-detect-changed'] = 0;
?>
<div class="custom-toggle-wrapper" id="<?=$item['id']?>">
    <input type="checkbox" id="<?=$item['field']?>_toggle" name="<?=$item['name'] ?? $item['field']?>" value="Y"<?=_attributes_to_string($attributes)?>>
    <label for="<?=$item['field']?>_toggle" class="custom-toggle-label">
        <span class="toggle-txt checked-txt">On</span>
        <span class="toggle-txt unchecked-txt">Off</span>
        <span class="custom-toggle-btn"></span>
    </label>
</div>
