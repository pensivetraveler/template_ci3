<?php
/**
 * 다른 화면의 블록을 모달로 띄우는 버튼(block.modal-trigger). 열기는 class/BuilderModal.js.
 * $triggerFilter 는 서버가 채운 조회 조건. 채우지 못했으면(null) 그리지 않는다
 */
if($triggerFilter === null) return;
?>
<button type="button" class="btn btn-outline-primary waves-effect" data-widget="<?=$triggerWidgetId?>" data-filter="<?=html_escape(json_encode((object)$triggerFilter))?>"><?=html_escape(lang(preg_replace('/^lang:/', '', $triggerLabel)))?></button>
